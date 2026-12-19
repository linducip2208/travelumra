<?php

namespace App\Services;

use App\Models\ApprovalThreshold;
use App\Models\Booking;
use App\Models\Payment;

class ApprovalService
{
    protected function findThreshold(string $entityType, float $amount): ?ApprovalThreshold
    {
        return ApprovalThreshold::where('entity_type', $entityType)
            ->where('is_active', true)
            ->where('min_amount', '<=', $amount)
            ->where(function ($q) use ($amount) {
                $q->whereNull('max_amount')->orWhere('max_amount', '>=', $amount);
            })
            ->first();
    }

    public function needsApproval(Booking $booking): bool
    {
        return $this->findThreshold('booking', (float) $booking->total_price) !== null;
    }

    public function getApproverRole(Booking $booking): ?string
    {
        return $this->findThreshold('booking', (float) $booking->total_price)?->approver_role;
    }

    public function paymentApproverRole(Payment $payment): ?string
    {
        return $this->findThreshold('payment', (float) $payment->amount)?->approver_role;
    }

    public function canConfirmPayment(Payment $payment, $user): bool
    {
        if (! $user) {
            return false;
        }
        if ($user->role === 'super_admin') {
            return true;
        }
        $requiredRole = $this->paymentApproverRole($payment);

        return $requiredRole === null || $requiredRole === $user->role;
    }

    public function autoFlagForApproval(Booking $booking): void
    {
        if ($this->needsApproval($booking)) {
            $booking->update(['status' => 'pending_approval']);
        }
    }

    public function approve(Booking $booking, $approvedBy, ?string $notes = null): void
    {
        $old = $booking->status;
        $booking->update([
            'status' => 'confirmed',
            'confirmed_date' => now(),
            'notes' => trim(($booking->notes ? $booking->notes . "\n" : '') . 'Approved by ' . (is_object($approvedBy) ? ($approvedBy->id ?? '') : $approvedBy) . ($notes ? ": {$notes}" : '')),
        ]);
        $this->audit($approvedBy, 'approve_booking', $booking, $old);
    }

    public function reject(Booking $booking, $rejectedBy, string $reason): void
    {
        $old = $booking->status;
        $booking->update([
            'status' => 'cancelled',
            'cancelled_date' => now(),
            'cancellation_reason' => 'Ditolak: ' . $reason,
        ]);
        $this->audit($rejectedBy, 'reject_booking', $booking, $old);
    }

    public function getPendingApprovals()
    {
        return Booking::where('status', 'pending_approval')
            ->with(['package', 'pilgrim'])
            ->latest()
            ->paginate(20);
    }

    protected function audit($actor, string $action, Booking $booking, string $oldStatus): void
    {
        try {
            \App\Models\AuditLog::create([
                'user_id' => is_object($actor) ? ($actor->id ?? null) : (is_numeric($actor) ? (int) $actor : null),
                'action' => $action,
                'entity_type' => 'booking',
                'entity_id' => $booking->id,
                'old_values' => ['status' => $oldStatus],
                'new_values' => ['status' => $booking->status],
                'ip_address' => request()->ip(),
                'user_agent' => substr((string) request()->userAgent(), 0, 500),
            ]);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Audit log failed: ' . $e->getMessage());
        }
    }
}
