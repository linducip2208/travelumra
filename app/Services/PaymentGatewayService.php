<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class PaymentGatewayService
{
    public const SUPPORTED_FORMATS = [
        'simulator',
        'redirect_snap',
        'redirect_tripay',
        'redirect_xendit',
        'redirect_va',
    ];

    protected ?PaymentProvider $provider = null;

    public function __construct()
    {
        $this->provider = PaymentProvider::active()->default()->first()
            ?? PaymentProvider::active()->first();
    }

    public function setProvider(PaymentProvider $provider): self
    {
        $this->provider = $provider;
        return $this;
    }

    public function getProvider(): ?PaymentProvider
    {
        return $this->provider;
    }

    public function getAvailableProviders(): array
    {
        return PaymentProvider::active()
            ->orderBy('sort_order')
            ->get()
            ->filter(fn (PaymentProvider $p) => in_array($p->api_format, self::SUPPORTED_FORMATS, true))
            ->values()
            ->all();
    }

    public function resolveProviderFromPayment(?Payment $payment): ?PaymentProvider
    {
        if ($payment && preg_match('/Provider:\s*([a-z0-9\-_]+)/i', (string) $payment->notes, $m)) {
            $found = PaymentProvider::where('code', $m[1])->first();
            if ($found) {
                return $found;
            }
        }

        return null;
    }

    public function resolveProviderForInvoice(Invoice $invoice): ?PaymentProvider
    {
        $payment = $invoice->payments()
            ->where('status', 'pending')
            ->latest()
            ->first() ?? $invoice->payments()->latest()->first();

        return $this->resolveProviderFromPayment($payment) ?? $this->provider;
    }

    public function createTransaction(Invoice $invoice, array $customerData = []): array
    {
        if (! $this->provider) {
            throw new \RuntimeException('No active payment provider configured.');
        }

        return match ($this->provider->api_format) {
            'redirect_snap', 'redirect_va' => $this->createSnapRedirect($invoice, $customerData),
            'redirect_tripay' => $this->createTripayRedirect($invoice, $customerData),
            'redirect_xendit' => $this->createXenditRedirect($invoice, $customerData),
            'simulator' => $this->createSimulatorRedirect($invoice, $customerData),
            default => [
                'error' => true,
                'message' => "Format API '{$this->provider->api_format}' belum didukung. Pilih Midtrans, Tripay, Xendit, atau Simulator.",
            ],
        };
    }

    protected function createSnapRedirect(Invoice $invoice, array $customerData): array
    {
        $serverKey = $this->provider->getDecryptedServerKey();
        $baseUrl = $this->midtransSnapBase();

        $booking = $invoice->booking;
        $pilgrim = $invoice->pilgrim;
        $package = $booking->package;

        $orderId = $invoice->invoice_number . '-' . time();
        $grossAmount = (int) $invoice->remaining_amount;

        $payload = [
            'transaction_details' => [
                'order_id' => $orderId,
                'gross_amount' => $grossAmount,
            ],
            'customer_details' => [
                'first_name' => $pilgrim->full_name,
                'email' => $pilgrim->email ?? 'jemaah@travelumrah.com',
                'phone' => $pilgrim->phone ?? '08123456789',
                'billing_address' => [
                    'address' => $pilgrim->address ?? 'Indonesia',
                    'city' => $pilgrim->city ?? 'Jakarta',
                    'country_code' => 'IDN',
                ],
            ],
            'item_details' => [[
                'id' => (string) $package->id,
                'price' => $grossAmount,
                'quantity' => 1,
                'name' => $package->name . ' - ' . ucfirst($booking->room_type),
            ]],
            'callbacks' => [
                'finish' => route('payment.finish', $invoice->id),
                'notification' => route('payment.callback', $invoice->id),
            ],
        ];

        try {
            $response = Http::withBasicAuth($serverKey, '')
                ->withHeaders(['Content-Type' => 'application/json'])
                ->post("{$baseUrl}/snap/v1/transactions", $payload);
        } catch (\Throwable $e) {
            Log::error('Payment gateway connection error', ['provider' => $this->provider->code, 'error' => $e->getMessage()]);
            return ['error' => true, 'message' => 'Tidak bisa menghubungi payment gateway.'];
        }

        if (! $response->successful()) {
            Log::error('Payment gateway error', [
                'provider' => $this->provider->code,
                'response' => $response->body(),
            ]);
            return ['error' => true, 'message' => 'Gagal membuat transaksi pembayaran.'];
        }

        $data = $response->json();

        DB::transaction(function () use ($invoice, $booking, $grossAmount, $orderId) {
            Payment::create([
                'payment_number' => Payment::generatePaymentNumberSafe(),
                'invoice_id' => $invoice->id,
                'booking_id' => $booking->id,
                'amount' => $grossAmount,
                'payment_method' => 'gateway',
                'payment_date' => now()->format('Y-m-d'),
                'status' => 'pending',
                'notes' => $this->paymentNote("Order ID: {$orderId}"),
            ]);
        });

        return [
            'success' => true,
            'redirect_url' => $data['redirect_url'] ?? null,
            'token' => $data['token'] ?? null,
            'order_id' => $orderId,
        ];
    }

    protected function createTripayRedirect(Invoice $invoice, array $customerData): array
    {
        $apiKey = $this->provider->getDecryptedApiKey() ?: $this->provider->getDecryptedServerKey();
        $privateKey = $this->provider->getDecryptedPrivateKey();
        $merchantCode = $this->provider->getDecryptedMerchantCode();
        $baseUrl = $this->provider->base_url ?: 'https://tripay.co.id/api-sandbox';

        if (! $apiKey || ! $privateKey || ! $merchantCode) {
            return ['error' => true, 'message' => 'Kredensial Tripay belum lengkap (API Key, Private Key, Merchant Code).'];
        }

        $booking = $invoice->booking;
        $pilgrim = $invoice->pilgrim;
        $package = $booking->package;

        $merchantRef = $invoice->invoice_number . '-' . time();
        $amount = (int) $invoice->remaining_amount;

        $payload = [
            'merchant_ref' => $merchantRef,
            'amount' => $amount,
            'customer_name' => $pilgrim->full_name,
            'customer_email' => $pilgrim->email ?? 'jemaah@travelumrah.com',
            'customer_phone' => $pilgrim->phone ?? '08123456789',
            'order_items' => [[
                'name' => $package->name . ' - ' . ucfirst($booking->room_type) . ' (' . $booking->booking_number . ')',
                'price' => $amount,
                'quantity' => 1,
            ]],
            'return_url' => route('payment.finish', $invoice->id),
        ];

        $payload['method'] = !empty($customerData['payment_channel'])
            ? $customerData['payment_channel']
            : 'BRIVA';

        $payload['signature'] = hash_hmac('sha256', $merchantCode . $merchantRef . $amount, $privateKey);

        try {
            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $apiKey,
                'Content-Type' => 'application/json',
            ])->post(rtrim($baseUrl, '/') . '/transaction/create', $payload);
        } catch (\Throwable $e) {
            Log::error('Tripay connection error', ['error' => $e->getMessage()]);
            return ['error' => true, 'message' => 'Tidak bisa menghubungi Tripay.'];
        }

        if (!$response->successful()) {
            Log::error('Tripay payment error', [
                'provider' => $this->provider->code,
                'response' => $response->body(),
            ]);
            return ['error' => true, 'message' => 'Gagal membuat transaksi Tripay: ' . ($response->json('message') ?? 'Unknown error')];
        }

        $data = $response->json();

        if (!($data['success'] ?? false)) {
            return ['error' => true, 'message' => $data['message'] ?? 'Tripay transaction failed'];
        }

        DB::transaction(function () use ($invoice, $booking, $amount, $merchantRef) {
            Payment::create([
                'payment_number' => Payment::generatePaymentNumberSafe(),
                'invoice_id' => $invoice->id,
                'booking_id' => $booking->id,
                'amount' => $amount,
                'payment_method' => 'gateway',
                'payment_date' => now()->format('Y-m-d'),
                'status' => 'pending',
                'notes' => $this->paymentNote("Ref: {$merchantRef}"),
            ]);
        });

        return [
            'success' => true,
            'redirect_url' => $data['data']['checkout_url'] ?? null,
            'reference' => $data['data']['reference'] ?? $merchantRef,
            'order_id' => $merchantRef,
        ];
    }

    protected function createXenditRedirect(Invoice $invoice, array $customerData): array
    {
        $apiKey = $this->provider->getDecryptedApiKey() ?: $this->provider->getDecryptedServerKey();
        $baseUrl = rtrim($this->provider->base_url ?: 'https://api.xendit.co', '/');

        if (! $apiKey) {
            return ['error' => true, 'message' => 'API Key Xendit belum diisi.'];
        }

        $booking = $invoice->booking;
        $pilgrim = $invoice->pilgrim;
        $package = $booking->package;
        $externalId = $invoice->invoice_number . '-' . time();
        $amount = (int) $invoice->remaining_amount;

        $payload = [
            'external_id' => $externalId,
            'amount' => $amount,
            'description' => $package->name . ' - ' . $booking->booking_number,
            'payer_email' => $pilgrim->email ?? 'jemaah@travelumrah.com',
            'customer' => [
                'given_names' => $pilgrim->full_name,
                'mobile_number' => $pilgrim->phone ?? '',
                'addresses' => [[
                    'city' => $pilgrim->city ?? 'Jakarta',
                    'country' => 'Indonesia',
                ]],
            ],
            'success_redirect_url' => route('payment.finish', $invoice->id),
            'failure_redirect_url' => route('payment.finish', $invoice->id),
            'invoice_duration' => 86400,
        ];

        try {
            $response = Http::withBasicAuth($apiKey, '')
                ->acceptJson()
                ->post("{$baseUrl}/v2/invoices", $payload);
        } catch (\Throwable $e) {
            Log::error('Xendit connection error', ['error' => $e->getMessage()]);
            return ['error' => true, 'message' => 'Tidak bisa menghubungi Xendit.'];
        }

        if (! $response->successful()) {
            Log::error('Xendit payment error', [
                'provider' => $this->provider->code,
                'response' => $response->body(),
            ]);
            return ['error' => true, 'message' => 'Gagal membuat transaksi Xendit: ' . ($response->json('message') ?? 'Unknown error')];
        }

        $data = $response->json();

        DB::transaction(function () use ($invoice, $booking, $amount, $externalId, $data) {
            Payment::create([
                'payment_number' => Payment::generatePaymentNumberSafe(),
                'invoice_id' => $invoice->id,
                'booking_id' => $booking->id,
                'amount' => $amount,
                'payment_method' => 'gateway',
                'payment_date' => now()->format('Y-m-d'),
                'status' => 'pending',
                'notes' => $this->paymentNote("External ID: {$externalId}" . (!empty($data['id']) ? " | Xendit ID: {$data['id']}" : '')),
            ]);
        });

        return [
            'success' => true,
            'redirect_url' => $data['invoice_url'] ?? null,
            'reference' => $data['id'] ?? $externalId,
            'order_id' => $externalId,
        ];
    }

    protected function createSimulatorRedirect(Invoice $invoice, array $customerData): array
    {
        if (! app()->environment(['local', 'testing'])) {
            Log::warning('Simulator payment blocked in non-local env', ['invoice_id' => $invoice->id]);
            return ['error' => true, 'message' => 'Metode simulator tidak tersedia di production.'];
        }

        $merchantRef = $invoice->invoice_number . '-' . time();
        $amount = (int) $invoice->remaining_amount;

        DB::transaction(function () use ($invoice, $merchantRef, $amount) {
            Payment::create([
                'payment_number' => Payment::generatePaymentNumberSafe(),
                'invoice_id' => $invoice->id,
                'booking_id' => $invoice->booking->id,
                'amount' => $amount,
                'payment_method' => 'simulator',
                'payment_date' => now()->format('Y-m-d'),
                'status' => 'pending',
                'notes' => $this->paymentNote("Ref: {$merchantRef}"),
            ]);
        });

        return [
            'success' => true,
            'redirect_url' => route('payment.simulator', ['invoice' => $invoice->id, 'ref' => $merchantRef]),
            'token' => null,
            'order_id' => $merchantRef,
        ];
    }

    protected function paymentNote(string $detail): string
    {
        return "Provider: {$this->provider->code} | Gateway: {$this->provider->name} | {$detail}";
    }

    protected function midtransSnapBase(): string
    {
        $base = rtrim($this->provider->base_url ?: 'https://app.midtrans.com', '/');
        return preg_replace('#/snap/v1$#', '', $base) ?: 'https://app.midtrans.com';
    }

    protected function midtransApiBase(): string
    {
        $base = $this->midtransSnapBase();
        $base = str_replace('app.sandbox.midtrans.com', 'api.sandbox.midtrans.com', $base);
        $base = str_replace('app.midtrans.com', 'api.midtrans.com', $base);
        return rtrim($base, '/');
    }

    /**
     * Verifikasi callback Midtrans: signature_key = SHA512(order_id+status_code+gross_amount+serverKey).
     */
    public function verifyMidtransSignature(array $data, ?PaymentProvider $provider = null): bool
    {
        $provider ??= $this->provider;
        $serverKey = $provider?->getDecryptedServerKey();
        if (! $serverKey) {
            return false;
        }
        $orderId = $data['order_id'] ?? '';
        $statusCode = $data['status_code'] ?? '';
        $grossAmount = $data['gross_amount'] ?? '';
        $signature = $data['signature_key'] ?? '';
        if ($orderId === '' || $statusCode === '' || $grossAmount === '' || $signature === '') {
            return false;
        }
        $expected = hash('sha512', $orderId . $statusCode . $grossAmount . $serverKey);

        return hash_equals($expected, (string) $signature);
    }

    /**
     * Verifikasi callback Tripay: X-Callback-Signature = HMAC SHA256(raw JSON, privateKey).
     */
    public function verifyTripaySignature(Request $request, ?PaymentProvider $provider = null): bool
    {
        $provider ??= $this->provider;
        $privateKey = $provider?->getDecryptedPrivateKey();
        if (! $privateKey) {
            return false;
        }
        $headerSig = (string) ($request->header('X-Callback-Signature') ?? '');
        if ($headerSig === '') {
            return false;
        }
        $expected = hash_hmac('sha256', $request->getContent(), $privateKey);

        return hash_equals($expected, $headerSig);
    }

    /**
     * Verifikasi callback Xendit: header x-callback-token harus sama dengan callback token.
     */
    public function verifyXenditSignature(Request $request, ?PaymentProvider $provider = null): bool
    {
        $provider ??= $this->provider;
        $token = $provider?->getDecryptedCallbackToken();
        $header = (string) ($request->header('x-callback-token') ?? '');
        if (! $token || $header === '') {
            return false;
        }

        return hash_equals($token, $header);
    }

    /**
     * Fetch status transaksi langsung dari gateway (server-side, anti-spoof).
     * Return: 'confirmed' | 'failed' | 'pending' | null (unknown/error).
     */
    public function verifyServerStatus(Invoice $invoice, ?string $orderRef = null): ?string
    {
        if (! $this->provider) {
            return null;
        }

        // Order reference harus milik invoice yang sedang diverifikasi.
        if ($orderRef && ! str_starts_with($orderRef, $invoice->invoice_number . '-')) {
            Log::warning('Payment verify order ref mismatch', [
                'invoice' => $invoice->invoice_number,
                'order_ref' => $orderRef,
            ]);
            return null;
        }

        try {
            if ($this->provider->api_format === 'redirect_tripay') {
                $apiKey = $this->provider->getDecryptedApiKey() ?: $this->provider->getDecryptedServerKey();
                if (! $orderRef) {
                    $last = $invoice->payments()->latest()->first();
                    if ($last && preg_match('/Ref:\s*(\S+)/', (string) $last->notes, $m)) {
                        $orderRef = $m[1];
                    }
                }
                if (! $orderRef) {
                    return null;
                }
                if (! str_starts_with($orderRef, $invoice->invoice_number . '-')) {
                    return null;
                }
                $baseUrl = rtrim($this->provider->base_url ?: 'https://tripay.co.id/api-sandbox', '/');
                $resp = Http::withHeaders(['Authorization' => 'Bearer ' . $apiKey])
                    ->get($baseUrl . '/transaction/detail', ['merchant_ref' => $orderRef]);
                if (! $resp->successful()) {
                    return null;
                }
                $status = strtoupper($resp->json('data.status') ?? '');
                return match ($status) {
                    'PAID' => 'confirmed',
                    'EXPIRED', 'FAILED', 'REFUND' => 'failed',
                    'UNPAID' => 'pending',
                    default => null,
                };
            }

            if ($this->provider->api_format === 'redirect_xendit') {
                $apiKey = $this->provider->getDecryptedApiKey() ?: $this->provider->getDecryptedServerKey();
                if (! $orderRef) {
                    $last = $invoice->payments()->latest()->first();
                    if ($last && preg_match('/External ID:\s*(\S+)/', (string) $last->notes, $m)) {
                        $orderRef = $m[1];
                    }
                }
                if (! $orderRef) {
                    return null;
                }
                if (! str_starts_with($orderRef, $invoice->invoice_number . '-')) {
                    return null;
                }
                $baseUrl = rtrim($this->provider->base_url ?: 'https://api.xendit.co', '/');
                $resp = Http::withBasicAuth($apiKey, '')
                    ->acceptJson()
                    ->get("{$baseUrl}/v2/invoices", ['external_id' => $orderRef]);
                if (! $resp->successful()) {
                    return null;
                }
                $items = $resp->json();
                $status = is_array($items) && isset($items[0]['status'])
                    ? strtoupper((string) $items[0]['status'])
                    : strtoupper((string) $resp->json('status', ''));
                return match ($status) {
                    'PAID', 'SETTLED' => 'confirmed',
                    'EXPIRED', 'FAILED' => 'failed',
                    'PENDING' => 'pending',
                    default => null,
                };
            }

            // Midtrans: GET /v2/{order_id}/status
            $serverKey = $this->provider->getDecryptedServerKey();
            $baseUrl = $this->midtransApiBase();
            if (! $orderRef) {
                $last = $invoice->payments()->latest()->first();
                if ($last && preg_match('/Order ID:\s*(\S+)/', (string) $last->notes, $m)) {
                    $orderRef = $m[1];
                }
            }
            if (! $orderRef) {
                return null;
            }
            $resp = Http::withBasicAuth($serverKey, '')
                ->get(rtrim($baseUrl, '/') . "/v2/{$orderRef}/status");
            if (! $resp->successful()) {
                return null;
            }
            $tx = $resp->json('transaction_status');
            $fraud = $resp->json('fraud_status', 'accept');
            return match (true) {
                $tx === 'capture' && $fraud === 'accept' => 'confirmed',
                $tx === 'settlement' => 'confirmed',
                in_array($tx, ['deny', 'cancel', 'expire', 'failure']) => 'failed',
                $tx === 'pending' => 'pending',
                default => null,
            };
        } catch (\Throwable $e) {
            Log::warning('verifyServerStatus failed: ' . $e->getMessage(), ['invoice_id' => $invoice->id]);
            return null;
        }
    }

    public function markInvoicePaid(Invoice $invoice): void
    {
        DB::transaction(function () use ($invoice) {
            $fresh = Invoice::whereKey($invoice->id)->lockForUpdate()->first();
            if (! $fresh || $fresh->status === 'paid') {
                return;
            }

            $pending = Payment::where('invoice_id', $fresh->id)
                ->where('status', 'pending')
                ->latest()
                ->lockForUpdate()
                ->first();

            if ($pending) {
                $pending->update(['status' => 'confirmed', 'confirmed_at' => now()]);
                $pending->syncInvoiceAndBooking();
            } else {
                $payment = Payment::create([
                    'payment_number' => Payment::generatePaymentNumberSafe(),
                    'invoice_id' => $fresh->id,
                    'booking_id' => $fresh->booking_id,
                    'amount' => (float) $fresh->remaining_amount,
                    'payment_method' => 'gateway',
                    'payment_date' => now()->format('Y-m-d'),
                    'status' => 'confirmed',
                    'confirmed_at' => now(),
                    'notes' => 'Gateway: server-side verified',
                ]);
                $payment->syncInvoiceAndBooking();
            }
        });
    }

    /**
     * Handle gateway callback. Provider dideteksi dari jenis signature/header
     * lalu diverifikasi terhadap provider aktif yang sesuai.
     */
    public function handleCallback(array $data, ?Request $request = null, ?Invoice $invoice = null): ?Payment
    {
        $hasTripaySig = $request && (bool) $request->header('X-Callback-Signature');
        $hasXenditToken = $request && (bool) $request->header('x-callback-token');
        $hasMidtransSig = isset($data['signature_key']);

        if (! $hasTripaySig && ! $hasXenditToken && ! $hasMidtransSig) {
            Log::warning('Payment callback missing signature');
            return null;
        }

        $providers = PaymentProvider::active()->orderByDesc('is_default')->orderBy('sort_order')->get();
        $verifiedProvider = null;

        foreach ($providers as $candidate) {
            $valid = match (true) {
                $hasTripaySig => $candidate->api_format === 'redirect_tripay'
                    && $this->verifyTripaySignature($request, $candidate),
                $hasXenditToken => $candidate->api_format === 'redirect_xendit'
                    && $this->verifyXenditSignature($request, $candidate),
                $hasMidtransSig => in_array($candidate->api_format, ['redirect_snap', 'redirect_va'], true)
                    && $this->verifyMidtransSignature($data, $candidate),
                default => false,
            };

            if ($valid) {
                $verifiedProvider = $candidate;
                break;
            }
        }

        if (! $verifiedProvider) {
            Log::warning('Payment callback invalid signature');
            return null;
        }

        $this->provider = $verifiedProvider;

        return match ($verifiedProvider->api_format) {
            'redirect_tripay' => $this->handleTripayCallback($data, $invoice),
            'redirect_xendit' => $this->handleXenditCallback($data, $invoice),
            default => $this->handleMidtransCallback($data, $invoice),
        };
    }

    protected function resolveCallbackInvoice(string $orderRef, ?Invoice $invoice): ?Invoice
    {
        $orderIdParts = explode('-', $orderRef);
        array_pop($orderIdParts); // remove timestamp
        $invoiceNumber = implode('-', $orderIdParts);

        if (! str_starts_with($orderRef, $invoiceNumber . '-')) {
            return null;
        }

        if ($invoice) {
            return $invoice->invoice_number === $invoiceNumber ? $invoice->fresh() : null;
        }

        return Invoice::where('invoice_number', $invoiceNumber)->first();
    }

    protected function applyPaymentStatus(Invoice $invoice, string $newStatus, ?float $expectedAmount = null): ?Payment
    {
        $payment = Payment::where('invoice_id', $invoice->id)
            ->where('status', 'pending')
            ->latest()
            ->first();

        if (! $payment) {
            // Idempotent replay: callback ulang untuk invoice yang sudah lunas.
            $latest = Payment::where('invoice_id', $invoice->id)->latest()->first();
            if ($invoice->fresh()->status === 'paid' && $latest && $latest->status === 'confirmed') {
                return $latest;
            }
            return null;
        }

        // Jangan pernah percaya nominal dari callback tanpa verifikasi terhadap tagihan.
        if ($expectedAmount !== null && abs((float) $payment->amount - $expectedAmount) > 0.01) {
            Log::warning('Payment callback amount mismatch', [
                'invoice' => $invoice->invoice_number,
                'expected' => (float) $payment->amount,
                'received' => $expectedAmount,
            ]);
            return null;
        }

        if ($payment->status !== $newStatus) {
            DB::transaction(function () use ($payment, $newStatus) {
                $freshPayment = Payment::whereKey($payment->id)->lockForUpdate()->first();
                if (! $freshPayment || $freshPayment->status !== 'pending') {
                    return;
                }
                $freshPayment->update([
                    'status' => $newStatus,
                    'confirmed_at' => $newStatus === 'confirmed' ? now() : null,
                ]);
                $freshPayment->syncInvoiceAndBooking();
            });
        }

        return $payment->fresh();
    }

    protected function handleMidtransCallback(array $data, ?Invoice $invoice = null): ?Payment
    {
        $orderId = $data['order_id'] ?? '';
        $transactionStatus = $data['transaction_status'] ?? null;
        $fraudStatus = $data['fraud_status'] ?? 'accept';

        $foundInvoice = $this->resolveCallbackInvoice((string) $orderId, $invoice);
        if (! $foundInvoice) {
            return null;
        }

        $status = match (true) {
            $transactionStatus === 'capture' && $fraudStatus === 'accept' => 'confirmed',
            $transactionStatus === 'settlement' => 'confirmed',
            $transactionStatus === 'refund' => 'refunded',
            in_array($transactionStatus, ['deny', 'cancel', 'expire', 'failure'], true) => 'failed',
            default => null,
        };

        if (! $status) {
            return null;
        }

        if (! empty($data['currency']) && strtoupper((string) $data['currency']) !== 'IDR') {
            Log::warning('Midtrans callback currency mismatch', ['currency' => $data['currency']]);
            return null;
        }

        $expected = isset($data['gross_amount']) && is_numeric($data['gross_amount']) ? (float) $data['gross_amount'] : null;

        return $this->applyPaymentStatus($foundInvoice, $status, $expected);
    }

    protected function handleTripayCallback(array $data, ?Invoice $invoice = null): ?Payment
    {
        $merchantRef = (string) ($data['merchant_ref'] ?? '');
        $status = $data['status'] ?? '';

        $foundInvoice = $this->resolveCallbackInvoice($merchantRef, $invoice);
        if (! $foundInvoice) {
            return null;
        }

        $statusMap = [
            'PAID' => 'confirmed',
            'EXPIRED' => 'failed',
            'FAILED' => 'failed',
            'REFUND' => 'refunded',
        ];

        $newStatus = $statusMap[$status] ?? null;
        if (! $newStatus) {
            return null;
        }

        if (! empty($data['currency']) && strtoupper((string) $data['currency']) !== 'IDR') {
            Log::warning('Tripay callback currency mismatch', ['currency' => $data['currency']]);
            return null;
        }

        $expected = isset($data['amount']) && is_numeric($data['amount']) ? (float) $data['amount'] : null;

        return $this->applyPaymentStatus($foundInvoice, $newStatus, $expected);
    }

    protected function handleXenditCallback(array $data, ?Invoice $invoice = null): ?Payment
    {
        $externalId = (string) ($data['external_id'] ?? '');
        $status = strtoupper((string) ($data['status'] ?? ''));

        $foundInvoice = $this->resolveCallbackInvoice($externalId, $invoice);
        if (! $foundInvoice) {
            return null;
        }

        $newStatus = match ($status) {
            'PAID', 'SETTLED' => 'confirmed',
            'REFUNDED' => 'refunded',
            'EXPIRED', 'FAILED' => 'failed',
            default => null,
        };

        if (! $newStatus) {
            return null;
        }

        if (! empty($data['currency']) && strtoupper((string) $data['currency']) !== 'IDR') {
            Log::warning('Xendit callback currency mismatch', ['currency' => $data['currency']]);
            return null;
        }

        $expected = isset($data['amount']) && is_numeric($data['amount']) ? (float) $data['amount'] : null;

        return $this->applyPaymentStatus($foundInvoice, $newStatus, $expected);
    }
}
