<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Payment extends Model
{
    use HasFactory;
    use SoftDeletes;

    public static function generatePaymentNumber(): string
    {
        return static::generatePaymentNumberSafe();
    }

    public static function generatePaymentNumberSafe(): string
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $number = \Illuminate\Support\Facades\DB::transaction(function () {
                $year = date('Y');
                $month = date('m');
                $prefix = "PMT-{$year}{$month}-";

                $last = static::where('payment_number', 'like', "{$prefix}%")
                    ->lockForUpdate()
                    ->orderBy('payment_number', 'desc')
                    ->first();

                $next = $last ? ((int) substr($last->payment_number, -4)) + 1 : 1;

                return $prefix . str_pad($next, 4, '0', STR_PAD_LEFT);
            });

            if (! static::where('payment_number', $number)->exists()) {
                return $number;
            }
            usleep(50000 * ($attempt + 1));
        }

        return 'PMT-' . date('Ym') . '-' . strtoupper(\Illuminate\Support\Str::random(4));
    }

    protected $fillable = [
        'payment_number', 'invoice_id', 'booking_id',
        'amount', 'payment_method', 'bank_name', 'bank_account', 'bank_holder',
        'payment_date', 'proof_file', 'status', 'rejection_reason', 'notes',
        'confirmed_by',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'payment_date' => 'date',
            'confirmed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saved(function (Payment $payment) {
            if ($payment->wasRecentlyCreated || $payment->wasChanged('status') || $payment->wasChanged('amount')) {
                $payment->syncInvoiceAndBooking();
            }
        });

        static::deleted(function (Payment $payment) {
            $payment->syncInvoiceAndBooking();
        });
    }

    /**
     * Recalculate invoice & booking paid/remaining/status from confirmed payments.
     */
    public function syncInvoiceAndBooking(): void
    {
        $invoice = Invoice::find($this->invoice_id);
        if (! $invoice) {
            return;
        }

        $paid = (float) Payment::where('invoice_id', $invoice->id)
            ->where('status', 'confirmed')
            ->sum('amount');
        $total = (float) $invoice->total_amount;
        $remaining = max(0, $total - $paid);

        if ($invoice->status === 'cancelled' && $paid <= 0) {
            $status = 'cancelled';
        } elseif ($paid <= 0) {
            $status = $invoice->status === 'overdue' && $invoice->due_date && $invoice->due_date->isPast()
                ? 'overdue'
                : 'unpaid';
        } elseif ($remaining <= 0) {
            $status = 'paid';
        } else {
            $status = 'partial';
        }

        $invoice->update([
            'paid_amount' => $paid,
            'remaining_amount' => $remaining,
            'status' => $status,
        ]);

        $booking = $invoice->booking;
        if (! $booking) {
            return;
        }

        $bookingPaid = (float) Payment::where('booking_id', $booking->id)
            ->where('status', 'confirmed')
            ->sum('amount');
        $bookingRemaining = max(0, (float) $booking->total_price - $bookingPaid);

        $bookingData = [
            'paid_amount' => $bookingPaid,
            'remaining_amount' => $bookingRemaining,
        ];

        if ($remaining <= 0 && $paid > 0 && in_array($booking->status, ['pending', 'pending_approval', 'dp_paid'], true) && $booking->status !== 'dp_paid') {
            $bookingData['status'] = 'dp_paid';
        }

        $booking->update($bookingData);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function confirmedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }
}
