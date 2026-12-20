<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Invoice;
use App\Models\Package;
use App\Models\Payment;
use App\Models\PaymentProvider;
use App\Models\Pilgrim;
use App\Models\PromoCode;
use App\Http\Requests\BookingStoreRequest;
use App\Services\PaymentGatewayService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;

class BookingController extends Controller
{
    public function create(string $slug)
    {
        $package = Package::where('slug', $slug)->where('is_active', true)->firstOrFail();

        if ($package->available_count <= 0) {
            return back()->with('error', 'Maaf, kuota paket ini sudah penuh.');
        }

        $providers = app(PaymentGatewayService::class)->getAvailableProviders();

        return view('booking.create', compact('package', 'providers'));
    }

    public function store(BookingStoreRequest $request, string $slug)
    {
        $validated = $request->validated();

        try {
            /** @var array{booking: Booking, invoice: Invoice, package: Package} $result */
            $result = DB::transaction(function () use ($validated, $slug) {
                $package = Package::where('slug', $slug)->where('is_active', true)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($package->available_count <= 0) {
                    abort(422, 'Maaf, kuota paket ini sudah penuh.');
                }

                // Create or find pilgrim
                $pilgrim = Pilgrim::where('nik', $validated['nik'])->first()
                    ?? Pilgrim::where('phone', $validated['phone'])
                        ->where('full_name', $validated['full_name'])
                        ->first();

                if (! $pilgrim) {
                    $pilgrim = Pilgrim::create([
                        'registration_number' => Pilgrim::generateRegistrationNumberSafe(),
                        'full_name' => $validated['full_name'],
                        'title' => $validated['title'] ?? null,
                        'gender' => $validated['gender'] ?? 'male',
                        'birth_place' => $validated['birth_place'] ?? null,
                        'birth_date' => $validated['birth_date'] ?? null,
                        'marital_status' => $validated['marital_status'] ?? null,
                        'phone' => $validated['phone'],
                        'email' => $validated['email'] ?? null,
                        'address' => $validated['address'] ?? null,
                        'city' => $validated['city'] ?? null,
                        'province' => $validated['province'] ?? null,
                        'postal_code' => $validated['postal_code'] ?? null,
                        'nik' => $validated['nik'],
                        'passport_number' => $validated['passport_number'] ?? null,
                        'source' => 'website',
                        'is_active' => true,
                    ]);
                }

                $roomType = $validated['room_type'];
                $priceField = 'price_' . $roomType;
                $packagePrice = (float) ($package->$priceField ?? $package->price_quad);

                $promo = null;
                $discount = 0.0;
                if (! empty($validated['promo_code'])) {
                    $promo = PromoCode::whereRaw('UPPER(code) = ?', [strtoupper(trim($validated['promo_code']))])
                        ->lockForUpdate()
                        ->first();

                    if (! $promo || ! $promo->isValid($packagePrice)) {
                        throw ValidationException::withMessages([
                            'promo_code' => 'Kode promo tidak valid, sudah kedaluwarsa, atau tidak memenuhi syarat.',
                        ]);
                    }

                    if ($promo->package_id && (int) $promo->package_id !== (int) $package->id) {
                        throw ValidationException::withMessages([
                            'promo_code' => 'Kode promo tidak berlaku untuk paket ini.',
                        ]);
                    }

                    $discount = min($packagePrice, (float) $promo->calculateDiscount($packagePrice));
                }

                $totalPrice = max(0, $packagePrice - $discount);

                $booking = Booking::create([
                    'booking_number' => Booking::generateBookingNumberSafe(),
                    'package_id' => $package->id,
                    'pilgrim_id' => $pilgrim->id,
                    'room_type' => $roomType,
                    'package_price' => $packagePrice,
                    'additional_cost' => 0,
                    'discount' => $discount,
                    'total_price' => $totalPrice,
                    'paid_amount' => 0,
                    'remaining_amount' => $totalPrice,
                    'status' => 'pending',
                ]);

                if ($promo) {
                    $booking->promoCodes()->attach($promo->id, ['discount_amount' => $discount]);
                    $promo->increment('used_count');
                }

                $invoice = Invoice::create([
                    'invoice_number' => Invoice::generateInvoiceNumberSafe(),
                    'booking_id' => $booking->id,
                    'pilgrim_id' => $pilgrim->id,
                    'total_amount' => $totalPrice,
                    'paid_amount' => 0,
                    'remaining_amount' => $totalPrice,
                    'status' => 'unpaid',
                    'due_date' => now()->addDays(7),
                ]);

                // Decrement bersyarat: cegah oversell saat race
                $affected = Package::whereKey($package->id)
                    ->where('available_count', '>', 0)
                    ->decrement('available_count');
                if (! $affected) {
                    throw new \RuntimeException('Kuota paket habis.');
                }
                Package::whereKey($package->id)->increment('booked_count');

                return compact('booking', 'invoice', 'package');
            });
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::warning('Booking store failed', ['slug' => $slug, 'error' => $e->getMessage()]);
            return back()->with('error', 'Maaf, kuota paket ini sudah penuh atau booking gagal. Silakan coba lagi.');
        }

        $booking = $result['booking'];
        $invoice = $result['invoice'];
        $request->session()->put('booking_access.' . $booking->id, true);

        // Konfirmasi booking via WhatsApp (queue).
        $booking->loadMissing(['pilgrim', 'package']);
        if ($booking->pilgrim?->phone) {
            \App\Jobs\SendWhatsAppJob::dispatch(
                $booking->pilgrim->phone,
                "Assalamualaikum {$booking->pilgrim->full_name}, booking {$booking->booking_number} untuk paket {$booking->package?->name} berhasil dibuat. "
                . "Total: Rp " . number_format((float) $booking->total_price, 0, ',', '.')
                . ". Silakan cek portal jamaah untuk detail & pembayaran."
            )->afterResponse();
        }

        // Payment gateway redirect
        if ($validated['payment_method'] === 'gateway') {
            $provider = PaymentProvider::active()->findOrFail($validated['payment_provider_id']);
            $gateway = app(PaymentGatewayService::class)->setProvider($provider);

            try {
                $gatewayResult = $gateway->createTransaction($invoice, [
                    'payment_channel' => $validated['payment_channel'] ?? null,
                ]);

                if (!empty($gatewayResult['error'])) {
                    return $this->successRedirect($booking)
                        ->with('gateway_error', $gatewayResult['message'] ?? 'Pembayaran gagal.');
                }

                if (! empty($gatewayResult['redirect_url'])) {
                    return redirect()->away($gatewayResult['redirect_url']);
                }
                if (! empty($gatewayResult['token'])) {
                    $request->session()->put('snap_token', $gatewayResult['token']);
                    return redirect()->route('booking.pay', $invoice->id);
                }

                return $this->successRedirect($booking);
            } catch (\Exception $e) {
                Log::error('Payment gateway error', [
                    'provider_id' => $validated['payment_provider_id'] ?? null,
                    'error' => $e->getMessage(),
                ]);
                return $this->successRedirect($booking)
                    ->with('gateway_error', 'Pembayaran gateway gagal: ' . $e->getMessage());
            }
        }

        return $this->successRedirect($booking);
    }

    public function pay(Request $request, Invoice $invoice)
    {
        $booking = $invoice->booking;
        $snapToken = $request->session()->get('snap_token');
        $gateway = app(PaymentGatewayService::class);
        $provider = $gateway->resolveProviderForInvoice($invoice) ?? $gateway->getProvider();

        if (! $snapToken || ! $provider) {
            return $this->successRedirect($booking);
        }

        $clientKey = $provider->getDecryptedClientKey();
        $isProduction = ! str_contains($provider->base_url ?? '', 'sandbox');

        return view('booking.pay', compact('booking', 'invoice', 'snapToken', 'clientKey', 'isProduction'));
    }

    public function finish(Request $request, Invoice $invoice)
    {
        // JANGAN pernah mark-paid dari query param. Verifikasi server-side ke gateway.
        $booking = $invoice->booking;
        $gateway = app(PaymentGatewayService::class);
        $provider = $gateway->resolveProviderForInvoice($invoice);
        if ($provider) {
            $gateway->setProvider($provider);
        }

        $ref = $request->query('order_id') ?? $request->query('merchant_ref') ?? $request->query('external_id') ?? $request->query('ref');
        $serverStatus = $gateway->verifyServerStatus($invoice, $ref ? (string) $ref : null);

        if ($serverStatus === 'confirmed' && $invoice->status !== 'paid') {
            $gateway->markInvoicePaid($invoice->fresh());
        }

        $request->session()->put('booking_access.' . $booking->id, true);

        return $this->successRedirect($booking);
    }

    public function callback(Request $request, ?Invoice $invoice = null)
    {
        $gateway = app(PaymentGatewayService::class);
        $payment = $gateway->handleCallback($request->all(), $request, $invoice);

        if (! $payment) {
            return response()->json(['status' => 'invalid_signature_or_not_found'], 400);
        }

        return response()->json(['status' => 'ok']);
    }

    public function simulator(Request $request, Invoice $invoice)
    {
        if (! app()->environment(['local', 'testing'])) {
            abort(404);
        }

        $hasPendingSimulator = Payment::where('invoice_id', $invoice->id)
            ->where('status', 'pending')
            ->where('payment_method', 'simulator')
            ->exists();
        if (! $hasPendingSimulator && $invoice->status !== 'paid') {
            abort(404);
        }

        $invoice->load(['booking.package', 'booking.pilgrim']);

        return view('booking.simulator', [
            'invoice' => $invoice,
            'ref' => $request->get('ref', ''),
        ]);
    }

    public function simulatorConfirm(Request $request, Invoice $invoice)
    {
        if (! app()->environment(['local', 'testing'])) {
            abort(404);
        }
        $invoice->load('booking');

        if ($invoice->status === 'paid') {
            $request->session()->put('booking_access.' . $invoice->booking->id, true);
            return $this->successRedirect($invoice->booking)->with('simulator', true);
        }

        $pendingPayment = Payment::where('invoice_id', $invoice->id)
            ->where('status', 'pending')
            ->where('payment_method', 'simulator')
            ->latest()
            ->first();

        if (! $pendingPayment) {
            abort(404);
        }

        DB::transaction(function () use ($pendingPayment) {
            $freshPayment = Payment::whereKey($pendingPayment->id)->lockForUpdate()->first();
            if (! $freshPayment || $freshPayment->status !== 'pending') {
                return;
            }
            $freshPayment->update([
                'status' => 'confirmed',
                'confirmed_at' => now(),
            ]);
            $freshPayment->syncInvoiceAndBooking();
        });

        $request->session()->put('booking_access.' . $invoice->booking->id, true);

        return $this->successRedirect($invoice->booking)->with('simulator', true);
    }

    public function success(Request $request, string $bookingNumber)
    {
        $booking = Booking::where('booking_number', $bookingNumber)
            ->with(['package', 'pilgrim', 'invoices'])
            ->firstOrFail();

        $allowed = $request->session()->get('booking_access.' . $booking->id)
            || $request->hasValidSignature()
            || (auth()->check() && auth()->user()->canAccessFilament());

        if (! $allowed) {
            abort(403, 'Link booking tidak valid atau sudah kedaluwarsa. Silakan login ke portal jamaah.');
        }

        $invoice = $booking->invoices->first();
        $branch = $booking->branch
            ?? \App\Models\Branch::where('type', 'main')->first()
            ?? \App\Models\Branch::first();

        return view('booking.success', compact('booking', 'invoice', 'branch'));
    }

    protected function successRedirect(Booking $booking)
    {
        return redirect()->to(URL::temporarySignedRoute(
            'booking.success',
            now()->addDays(30),
            ['bookingNumber' => $booking->booking_number]
        ));
    }
}
