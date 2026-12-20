<?php

namespace App\Services;

use App\Models\Pilgrim;

class PilgrimNotificationService
{
    /**
     * Notifikasi operasional turunan dari data nyata (invoice, booking, visa, keberangkatan).
     */
    public function forPilgrim(Pilgrim $pilgrim): array
    {
        $items = [];

        $invoices = $pilgrim->invoices()
            ->whereIn('status', ['unpaid', 'partial', 'overdue'])
            ->with('booking:id,booking_number')
            ->latest()
            ->limit(10)
            ->get();

        foreach ($invoices as $invoice) {
            $items[] = [
                'type' => $invoice->status === 'overdue' ? 'danger' : 'warning',
                'title' => $invoice->status === 'overdue' ? 'Invoice Jatuh Tempo' : 'Tagihan Belum Lunas',
                'message' => "Invoice {$invoice->invoice_number} memiliki sisa tagihan Rp "
                    . number_format((float) $invoice->remaining_amount, 0, ',', '.') . '.',
                'date' => ($invoice->due_date ?? $invoice->created_at)?->toDateTimeString(),
            ];
        }

        $bookings = $pilgrim->bookings()
            ->with(['package:id,name,departure_date'])
            ->latest()
            ->limit(10)
            ->get();

        foreach ($bookings as $booking) {
            if ($booking->status === 'pending') {
                $items[] = [
                    'type' => 'warning',
                    'title' => 'Booking Menunggu Pembayaran',
                    'message' => "Booking {$booking->booking_number} ({$booking->package?->name}) menunggu pembayaran.",
                    'date' => $booking->created_at?->toDateTimeString(),
                ];
            }

            $departure = $booking->package?->departure_date;
            if ($departure && in_array($booking->status, ['confirmed', 'ready_to_depart', 'dp_paid'], true)
                && $departure->isFuture() && $departure->diffInDays(now()) <= 7) {
                $items[] = [
                    'type' => 'info',
                    'title' => 'Keberangkatan Segera',
                    'message' => "Booking {$booking->booking_number} dijadwalkan berangkat pada {$departure->format('d M Y')}.",
                    'date' => $departure->toDateTimeString(),
                ];
            }
        }

        $visas = $pilgrim->visas()->latest()->limit(5)->get();
        $visaLabels = [
            'submitted' => 'Visa diajukan ke kedutaan.',
            'in_review' => 'Visa sedang direview.',
            'approved' => 'Visa disetujui.',
            'issued' => 'Visa diterbitkan.',
            'rejected' => 'Visa ditolak, silakan hubungi admin.',
        ];
        foreach ($visas as $visa) {
            if (isset($visaLabels[$visa->status])) {
                $items[] = [
                    'type' => $visa->status === 'rejected' ? 'danger' : 'success',
                    'title' => 'Update Visa',
                    'message' => "{$visa->visa_number} - " . $visaLabels[$visa->status],
                    'date' => ($visa->updated_at ?? $visa->created_at)?->toDateTimeString(),
                ];
            }
        }

        usort($items, fn ($a, $b) => strcmp((string) $b['date'], (string) $a['date']));

        return array_slice($items, 0, 20);
    }
}
