<?php

namespace App\Observers;

use App\Models\Booking;
use App\Models\LoyaltyPoint;
use App\Models\Setting;

class BookingObserver
{
    public function created(Booking $booking): void
    {
        // Komisi referral otomatis mengikuti persentase cabang.
        if ($booking->referral_by && (float) $booking->referral_commission <= 0) {
            $branch = $booking->branch
                ?? \App\Models\Branch::find($booking->branch_id)
                ?? \App\Models\Branch::where('type', 'main')->first();
            $pct = (float) ($branch?->referral_commission_pct
                ?? Setting::getValue('referral_commission_pct', 0));
            if ($pct > 0) {
                $booking->updateQuietly([
                    'referral_commission' => round((float) $booking->total_price * $pct / 100, 2),
                ]);
            }
        }
    }

    public function updated(Booking $booking): void
    {
        if ($booking->wasChanged('status') && in_array($booking->status, ['confirmed', 'returned'], true)) {
            $this->awardBookingPoints($booking);
            $this->awardReferralPoints($booking);
        }

        // Guard transisi status ilegal: paid booking tidak boleh kembali ke pending
        if ($booking->wasChanged('status')) {
            $old = $booking->getOriginal('status');
            $paidStates = ['dp_paid', 'confirmed', 'documents_complete', 'visa_processing', 'visa_approved', 'ready_to_depart', 'departed', 'returned'];
            if (in_array($old, $paidStates, true) && $booking->status === 'pending' && $booking->paid_amount > 0) {
                \Illuminate\Support\Facades\Log::warning('Illegal booking status regression', [
                    'booking_id' => $booking->id,
                    'from' => $old,
                    'to' => $booking->status,
                ]);
            }
        }
    }

    protected function awardBookingPoints(Booking $booking): void
    {
        // 1 point per Rp 1.000.000 nilai booking.
        $points = (int) floor(((float) $booking->total_price) / 1_000_000);
        if ($points <= 0) {
            return;
        }

        $description = "Poin booking {$booking->booking_number}";
        $exists = LoyaltyPoint::where('booking_id', $booking->id)
            ->where('pilgrim_id', $booking->pilgrim_id)
            ->where('description', $description)
            ->exists();
        if ($exists) {
            return;
        }

        LoyaltyPoint::create([
            'pilgrim_id' => $booking->pilgrim_id,
            'booking_id' => $booking->id,
            'points' => $points,
            'transaction_type' => 'earned',
            'description' => $description,
            'value_rupiah' => $points * 1000,
        ]);
    }

    protected function awardReferralPoints(Booking $booking): void
    {
        if (! $booking->referral_by) {
            return;
        }

        $description = "Referral booking {$booking->booking_number}";
        $exists = LoyaltyPoint::where('booking_id', $booking->id)
            ->where('pilgrim_id', $booking->referral_by)
            ->where('description', $description)
            ->exists();
        if ($exists) {
            return;
        }

        $points = (int) Setting::getValue('referral_loyalty_points', 500);

        LoyaltyPoint::create([
            'pilgrim_id' => $booking->referral_by,
            'booking_id' => $booking->id,
            'points' => $points,
            'transaction_type' => 'earned',
            'description' => $description,
            'value_rupiah' => $booking->referral_commission,
        ]);
    }
}
