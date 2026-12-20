<?php

namespace App\Filament\Resources\BookingResource\Pages;

use App\Filament\Resources\BookingResource;
use App\Models\Invoice;
use App\Services\ApprovalService;
use Filament\Resources\Pages\CreateRecord;

class CreateBooking extends CreateRecord
{
    protected static string $resource = BookingResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        if (! isset($data['agent_id']) && auth()->user()->role === 'agent') {
            $data['agent_id'] = auth()->id();
        }

        if (empty($data['branch_id']) && auth()->user()?->branch_id) {
            $data['branch_id'] = auth()->user()->branch_id;
        }

        $packagePrice = (float) ($data['package_price'] ?? 0);
        $additional = (float) ($data['additional_cost'] ?? 0);
        $discount = (float) ($data['discount'] ?? 0);
        $total = max(0, $packagePrice + $additional - $discount);
        $paid = (float) ($data['paid_amount'] ?? 0);

        $data['total_price'] = $total;
        $data['paid_amount'] = $paid;
        $data['remaining_amount'] = max(0, $total - $paid);

        return $data;
    }

    protected function afterCreate(): void
    {
        $booking = $this->record;

        if (! $booking->invoices()->exists()) {
            $remaining = max(0, (float) $booking->total_price - (float) $booking->paid_amount);
            Invoice::create([
                'invoice_number' => Invoice::generateInvoiceNumberSafe(),
                'booking_id' => $booking->id,
                'pilgrim_id' => $booking->pilgrim_id,
                'total_amount' => $booking->total_price,
                'paid_amount' => $booking->paid_amount,
                'remaining_amount' => $remaining,
                'status' => $remaining <= 0 ? 'paid' : ($booking->paid_amount > 0 ? 'partial' : 'unpaid'),
                'due_date' => now()->addDays(7),
            ]);
        }

        if ($booking->status === 'pending') {
            app(ApprovalService::class)->autoFlagForApproval($booking);
        }

        // Kurangi kuota paket untuk booking yang dibuat via admin.
        $package = $booking->package;
        if ($package && $package->available_count > 0) {
            $package->decrement('available_count');
            $package->increment('booked_count');
        }

        $booking->loadMissing(['pilgrim', 'package']);
        if ($booking->pilgrim?->phone) {
            \App\Jobs\SendWhatsAppJob::dispatch(
                $booking->pilgrim->phone,
                "Assalamualaikum {$booking->pilgrim->full_name}, booking {$booking->booking_number} untuk paket {$booking->package?->name} telah dibuat oleh tim kami. "
                . "Total: Rp " . number_format((float) $booking->total_price, 0, ',', '.') . "."
            );
        }
    }
}
