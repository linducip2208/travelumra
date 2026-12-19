<?php

namespace App\Console\Commands;

use App\Models\Booking;
use App\Models\Invoice;
use App\Models\Package;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class EscalateOverdueBookings extends Command
{
    protected $signature = 'bookings:escalate-overdue';

    protected $description = 'Tandai invoice overdue, batalkan booking pending yang terlalu lama, dan update booking yang sudah berangkat';

    public function handle(): void
    {
        $today = now()->toDateString();

        $overdueInvoices = Invoice::whereIn('status', ['unpaid', 'partial'])
            ->whereDate('due_date', '<', $today)
            ->update(['status' => 'overdue']);

        $pendingBookings = Booking::where('status', 'pending')
            ->where('created_at', '<', now()->subDays(7))
            ->where('paid_amount', 0)
            ->get();

        $cancelled = 0;
        foreach ($pendingBookings as $booking) {
            DB::transaction(function () use ($booking) {
                $fresh = Booking::whereKey($booking->id)->lockForUpdate()->first();
                if (! $fresh || $fresh->status !== 'pending') {
                    return;
                }

                $fresh->update([
                    'status' => 'cancelled',
                    'cancelled_date' => now()->toDateString(),
                    'cancellation_reason' => 'Auto-cancel: menunggu pembayaran lebih dari 7 hari',
                ]);

                // Kembalikan kuota paket.
                $package = Package::whereKey($fresh->package_id)->lockForUpdate()->first();
                if ($package) {
                    $package->increment('available_count');
                    if ($package->booked_count > 0) {
                        $package->decrement('booked_count');
                    }
                }
            });
            $cancelled++;
        }

        $departed = Booking::whereIn('status', [
            'confirmed', 'documents_complete', 'visa_processing', 'visa_approved', 'ready_to_depart',
        ])->whereHas('package', function ($q) use ($today) {
            $q->whereDate('departure_date', '<', $today);
        })->update(['status' => 'departed']);

        $this->info("Updated: {$overdueInvoices} invoice overdue, {$cancelled} booking dibatalkan, {$departed} booking berangkat.");

        \Log::info('bookings:escalate-overdue', [
            'overdue_invoices' => $overdueInvoices,
            'cancelled_bookings' => $cancelled,
            'departed_bookings' => $departed,
        ]);
    }
}
