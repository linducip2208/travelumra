<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Cluster;
use App\Models\Expense;
use App\Models\Invoice;
use Barryvdh\DomPDF\Facade\Pdf;

class ReportPdfService
{
    protected function renderPdf(string $view, array $data, string $subDir, string $filename, string $orientation = 'portrait'): string
    {
        $html = view($view, $data)->render();
        $pdf = Pdf::loadHTML($html)->setPaper('a4', $orientation);

        $dir = storage_path('app/private/' . trim($subDir, '/'));
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        $path = $dir . DIRECTORY_SEPARATOR . $filename;
        file_put_contents($path, $pdf->output());

        return $path;
    }

    public function generateSalesReport(array $filters): string
    {
        $dateFrom = $filters['date_from'] ?? now()->startOfMonth()->toDateString();
        $dateTo = $filters['date_to'] ?? now()->endOfMonth()->toDateString();

        $bookings = Booking::whereBetween('created_at', [$dateFrom, $dateTo])
            ->with(['package', 'pilgrim'])->get();
        $totalBooking = $bookings->count();
        $totalRevenue = $bookings->sum('total_price');
        $payments = \App\Models\Payment::where('status', 'confirmed')
            ->whereBetween('payment_date', [$dateFrom, $dateTo])->sum('amount');
        $avgPerBooking = $totalBooking > 0 ? $totalRevenue / $totalBooking : 0;

        return $this->renderPdf(
            'pdf.laporan-penjualan',
            compact('bookings', 'payments', 'totalBooking', 'totalRevenue', 'avgPerBooking', 'dateFrom', 'dateTo'),
            'reports',
            'laporan-penjualan-' . date('Ymd-His') . '.pdf',
            'landscape'
        );
    }

    public function generateInvoice(Invoice $invoice): string
    {
        $invoice->load(['booking.package', 'booking.pilgrim', 'payments']);

        return $this->renderPdf(
            'pdf.invoice',
            compact('invoice'),
            'invoices',
            'invoice-' . $invoice->invoice_number . '.pdf'
        );
    }

    public function generateManifest(Cluster $cluster): string
    {
        $cluster->load(['bookings.pilgrim', 'package']);

        return $this->renderPdf(
            'pdf.manifest',
            compact('cluster'),
            'manifests',
            'manifest-' . $cluster->code . '.pdf',
            'landscape'
        );
    }

    public function generateRoomingList(Cluster $cluster): string
    {
        $cluster->load(['package', 'bookings.pilgrim']);

        $rooms = $cluster->bookings
            ->groupBy(fn ($b) => $b->pivot->room_number ?: 'Belum Ditentukan')
            ->sortKeys()
            ->map(fn ($rows, $room) => ['room' => $room, 'bookings' => $rows])
            ->values()
            ->toArray();

        return $this->renderPdf(
            'pdf.rooming-list',
            compact('cluster', 'rooms'),
            'manifests',
            'rooming-list-' . $cluster->code . '.pdf',
            'landscape'
        );
    }

    public function generateOperationalReport(array $filters): string
    {
        $dateFrom = $filters['date_from'] ?? now()->startOfMonth()->toDateString();
        $dateTo = $filters['date_to'] ?? now()->endOfMonth()->toDateString();

        $totalDepartures = Booking::whereIn('status', ['departed', 'returned'])
            ->whereDate('created_at', '>=', $dateFrom)
            ->whereDate('created_at', '<=', $dateTo)
            ->count();

        $activeClusters = Cluster::whereNotIn('status', ['completed', 'cancelled'])
            ->whereDate('created_at', '>=', $dateFrom)
            ->whereDate('created_at', '<=', $dateTo)
            ->count();

        $visaApproved = \App\Models\Visa::where('status', 'approved')
            ->whereDate('approval_date', '>=', $dateFrom)
            ->whereDate('approval_date', '<=', $dateTo)
            ->count();

        $equipmentDistributed = (int) \Illuminate\Support\Facades\DB::table('equipment_pilgrim')
            ->whereIn('status', ['allocated', 'picked_up'])
            ->sum('quantity');

        $upcomingDepartures = \App\Models\Package::query()
            ->where('is_active', true)
            ->whereDate('departure_date', '>=', $dateFrom)
            ->whereDate('departure_date', '<=', $dateTo)
            ->withCount('bookings')
            ->orderBy('departure_date')
            ->limit(20)
            ->get()
            ->map(fn ($p) => [
                'package_name' => $p->name,
                'departure_date' => $p->departure_date?->format('d/m/Y') ?? '-',
                'pilgrims_count' => $p->bookings_count,
                'quota' => $p->quota,
                'status' => $p->bookings_count >= $p->quota ? 'Penuh' : 'Tersedia',
            ])
            ->toArray();

        return $this->renderPdf(
            'pdf.laporan-operasional',
            compact('dateFrom', 'dateTo', 'totalDepartures', 'activeClusters', 'visaApproved', 'equipmentDistributed', 'upcomingDepartures'),
            'reports',
            'laporan-operasional-' . date('Ymd-His') . '.pdf',
            'landscape'
        );
    }

    public function generateFinanceReport(array $filters): string
    {
        $dateFrom = $filters['date_from'] ?? now()->startOfMonth()->toDateString();
        $dateTo = $filters['date_to'] ?? now()->endOfMonth()->toDateString();

        $payments = \App\Models\Payment::where('status', 'confirmed')
            ->whereBetween('payment_date', [$dateFrom, $dateTo])->sum('amount');
        $expenses = Expense::where('status', 'approved')
            ->whereBetween('expense_date', [$dateFrom, $dateTo])->sum('amount');
        $outstanding = Invoice::where('status', '!=', 'paid')->sum('remaining_amount');

        return $this->renderPdf(
            'pdf.laporan-keuangan',
            compact('payments', 'expenses', 'outstanding', 'dateFrom', 'dateTo'),
            'reports',
            'laporan-keuangan-' . date('Ymd-His') . '.pdf',
            'landscape'
        );
    }
}
