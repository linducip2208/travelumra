<?php

namespace App\Http\Controllers;

use App\Models\Cluster;
use App\Models\Invoice;
use App\Services\ReportPdfService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Response;

class ReportDownloadController extends Controller
{
    protected function ensureRole(array $roles): void
    {
        $user = auth()->user();
        abort_unless($user && in_array($user->role, $roles, true), 403, 'Anda tidak memiliki akses ke laporan ini.');
    }

    protected function canAccessInvoice(Invoice $invoice): bool
    {
        $user = auth()->user();
        if (! $user) {
            return false;
        }

        if (in_array($user->role, ['super_admin', 'admin', 'finance'], true)) {
            return true;
        }

        $booking = $invoice->booking;
        if (! $booking) {
            return false;
        }

        if ($user->role === 'branch_manager') {
            return $user->branch_id && (int) $booking->branch_id === (int) $user->branch_id;
        }

        return $user->role === 'agent' && (int) $booking->agent_id === (int) $user->id;
    }

    public function salesPdf(Request $request, ReportPdfService $pdfService)
    {
        $this->ensureRole(['super_admin', 'admin', 'finance']);

        $filters = [
            'date_from' => $request->get('date_from', now()->startOfMonth()->toDateString()),
            'date_to' => $request->get('date_to', now()->endOfMonth()->toDateString()),
        ];

        $path = $pdfService->generateSalesReport($filters);
        return Response::download($path, basename($path))->deleteFileAfterSend(true);
    }

    public function financePdf(Request $request, ReportPdfService $pdfService)
    {
        $this->ensureRole(['super_admin', 'admin', 'finance']);

        $filters = [
            'date_from' => $request->get('date_from', now()->startOfMonth()->toDateString()),
            'date_to' => $request->get('date_to', now()->endOfMonth()->toDateString()),
        ];

        $path = $pdfService->generateFinanceReport($filters);
        return Response::download($path, basename($path))->deleteFileAfterSend(true);
    }

    public function operationalPdf(Request $request, ReportPdfService $pdfService)
    {
        $this->ensureRole(['super_admin', 'admin', 'branch_manager']);

        $filters = [
            'date_from' => $request->get('date_from', now()->startOfMonth()->toDateString()),
            'date_to' => $request->get('date_to', now()->endOfMonth()->toDateString()),
        ];

        $path = $pdfService->generateOperationalReport($filters);
        return Response::download($path, basename($path))->deleteFileAfterSend(true);
    }

    public function invoicePdf(Invoice $invoice, ReportPdfService $pdfService)
    {
        abort_unless($this->canAccessInvoice($invoice), 403, 'Anda tidak memiliki akses ke invoice ini.');

        $path = $pdfService->generateInvoice($invoice);
        return Response::download($path, basename($path))->deleteFileAfterSend(true);
    }

    public function manifestPdf(Cluster $cluster, ReportPdfService $pdfService)
    {
        $this->ensureRole(['super_admin', 'admin', 'branch_manager']);

        $path = $pdfService->generateManifest($cluster);
        return Response::download($path, basename($path))->deleteFileAfterSend(true);
    }

    public function roomingListPdf(Cluster $cluster, ReportPdfService $pdfService)
    {
        $this->ensureRole(['super_admin', 'admin', 'branch_manager']);

        $path = $pdfService->generateRoomingList($cluster);
        return Response::download($path, basename($path))->deleteFileAfterSend(true);
    }
}
