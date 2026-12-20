<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Broadcast;
use App\Models\Invoice;
use App\Models\Pilgrim;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class NotificationService
{
    public function __construct(private WhatsAppService $whatsApp) {}

    /**
     * Kirim broadcast massal sesuai channel (whatsapp/email/all/internal).
     */
    public function send(Broadcast $broadcast): void
    {
        try {
            $recipients = $this->resolveRecipients($broadcast);
            $broadcast->update(['recipient_count' => $recipients->count()]);

            $sent = 0;
            foreach ($recipients as $pilgrim) {
                $delivered = false;

                if (in_array($broadcast->channel, ['whatsapp', 'all'], true) && $pilgrim->phone) {
                    $delivered = $this->whatsApp->send($pilgrim->phone, $broadcast->message) || $delivered;
                }

                if (in_array($broadcast->channel, ['email', 'all'], true) && $pilgrim->email) {
                    try {
                        Mail::raw($broadcast->message, function ($message) use ($pilgrim, $broadcast) {
                            $message->to($pilgrim->email)->subject($broadcast->title);
                        });
                        $delivered = true;
                    } catch (\Throwable $e) {
                        Log::warning('Broadcast email failed: ' . $e->getMessage(), [
                            'broadcast_id' => $broadcast->id,
                            'pilgrim_id' => $pilgrim->id,
                        ]);
                    }
                }

                if (in_array($broadcast->channel, ['push_notification', 'internal'], true)) {
                    Log::info('Broadcast internal: ' . $broadcast->title, [
                        'broadcast_id' => $broadcast->id,
                        'pilgrim_id' => $pilgrim->id,
                    ]);
                    $delivered = true;
                }

                if ($delivered) {
                    $sent++;
                }
            }

            $broadcast->update([
                'status' => 'sent',
                'sent_count' => $sent,
            ]);
        } catch (\Throwable $e) {
            $broadcast->update(['status' => 'failed']);
            Log::error('Broadcast failed: ' . $e->getMessage(), ['broadcast_id' => $broadcast->id]);
            throw $e;
        }
    }

    protected function resolveRecipients(Broadcast $broadcast): Collection
    {
        if ($broadcast->cluster_id) {
            $cluster = $broadcast->cluster()->with('bookings.pilgrim')->first();
            return $cluster
                ? $cluster->bookings->pluck('pilgrim')->filter()->unique('id')->values()
                : collect();
        }

        if (! empty($broadcast->recipient_ids)) {
            return Pilgrim::whereIn('id', $broadcast->recipient_ids)->where('is_active', true)->get();
        }

        return Pilgrim::where('is_active', true)
            ->where(function ($q) {
                $q->whereNotNull('phone')->orWhereNotNull('email');
            })
            ->get();
    }

    protected function sendEmail(?string $email, string $subject, string $body): void
    {
        if (! $email) {
            return;
        }

        try {
            Mail::raw($body, function ($message) use ($email, $subject) {
                $message->to($email)->subject($subject);
            });
        } catch (\Throwable $e) {
            Log::warning('Email notification failed: ' . $e->getMessage());
        }
    }

    public function sendInvoiceEmail(Invoice $invoice): void
    {
        $invoice->loadMissing('booking.pilgrim');
        $pilgrim = $invoice->booking?->pilgrim;
        if (! $pilgrim) {
            return;
        }

        $body = "Halo {$pilgrim->full_name},\n\nInvoice {$invoice->invoice_number} sebesar Rp "
            . number_format((float) $invoice->total_amount, 0, ',', '.')
            . " telah dibuat. Sisa tagihan: Rp " . number_format((float) $invoice->remaining_amount, 0, ',', '.') . ".";

        $this->sendEmail($pilgrim->email, "Invoice {$invoice->invoice_number}", $body);
        if ($pilgrim->phone) {
            $this->whatsApp->send($pilgrim->phone, $body);
        }
    }

    public function sendVisaStatusUpdate($visa, string $status): void
    {
        $visa->loadMissing('pilgrim');
        $pilgrim = $visa->pilgrim;
        if (! $pilgrim) {
            return;
        }

        $statusLabels = [
            'submitted' => 'Diajukan ke Kedutaan',
            'approved' => 'Disetujui',
            'rejected' => 'Ditolak',
            'issued' => 'Visa Diterbitkan',
        ];

        $label = $statusLabels[$status] ?? $status;
        $body = "Status visa {$visa->visa_number}: {$label}.";

        $this->sendEmail($pilgrim->email, "Update Visa {$visa->visa_number}", $body);
        if ($pilgrim->phone) {
            $this->whatsApp->send($pilgrim->phone, $body);
        }
    }

    public function sendDepartureReminder(Booking $booking): void
    {
        $booking->loadMissing(['pilgrim', 'package']);
        $pilgrim = $booking->pilgrim;
        if (! $pilgrim) {
            return;
        }

        $departure = $booking->package?->departure_date?->format('d M Y') ?? '-';
        $body = "Pengingat keberangkatan: Booking {$booking->booking_number}, keberangkatan {$departure}.";

        $this->sendEmail($pilgrim->email, 'Pengingat Keberangkatan', $body);
        if ($pilgrim->phone) {
            $this->whatsApp->sendDepartureReminder(
                $pilgrim->phone,
                $pilgrim->full_name,
                $departure,
                $booking->package?->departure_airport ?? '-'
            );
        }
    }

    public function sendReturnReminder(Booking $booking): void
    {
        $booking->loadMissing(['pilgrim', 'package']);
        $pilgrim = $booking->pilgrim;
        if (! $pilgrim) {
            return;
        }

        $returnDate = $booking->package?->return_date?->format('d M Y') ?? '-';
        $body = "Pengingat kepulangan: Booking {$booking->booking_number}, dijadwalkan kembali ke Tanah Air pada {$returnDate}. "
            . "Mohon siapkan dokumen dan barang bawaan Anda.";

        $this->sendEmail($pilgrim->email, 'Pengingat Kepulangan', $body);
        if ($pilgrim->phone) {
            $this->whatsApp->send($pilgrim->phone, $body);
        }
    }

    public function sendPaymentReminder(Invoice $invoice): void
    {
        $invoice->loadMissing('booking.pilgrim');
        $pilgrim = $invoice->booking?->pilgrim;
        if (! $pilgrim) {
            return;
        }

        $body = "Pengingat pembayaran invoice {$invoice->invoice_number}. Sisa tagihan Rp "
            . number_format((float) $invoice->remaining_amount, 0, ',', '.') . '.';

        $this->sendEmail($pilgrim->email, 'Pengingat Pembayaran', $body);
        if ($pilgrim->phone) {
            $this->whatsApp->sendPaymentReminder(
                $pilgrim->phone,
                $pilgrim->full_name,
                $invoice->invoice_number,
                (float) $invoice->remaining_amount
            );
        }
    }
}
