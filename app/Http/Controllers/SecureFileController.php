<?php

namespace App\Http\Controllers;

use App\Models\Payment;
use App\Models\PilgrimDocument;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class SecureFileController extends Controller
{
    public function portalPayment(Request $request, Payment $payment)
    {
        $pilgrimId = $request->session()->get('portal_pilgrim_id');
        if (! $pilgrimId || (int) $payment->invoice?->pilgrim_id !== (int) $pilgrimId) {
            abort(404);
        }
        $this->logAccess('portal_payment_proof', $payment->id, ['pilgrim_id' => $pilgrimId]);
        return $this->serve('local', $payment->proof_file);
    }

    public function apiDocument(Request $request, PilgrimDocument $document)
    {
        $user = $request->user();
        if (! $user instanceof \App\Models\Pilgrim || (int) $document->pilgrim_id !== (int) $user->id) {
            abort(404);
        }
        $this->logAccess('api_document', $document->id, ['pilgrim_id' => $user->id]);
        return $this->serve('local', $document->file_path);
    }

    public function apiPayment(Request $request, Payment $payment)
    {
        $user = $request->user();
        if (! $user instanceof \App\Models\Pilgrim || (int) $payment->invoice?->pilgrim_id !== (int) $user->id) {
            abort(404);
        }
        $this->logAccess('api_payment_proof', $payment->id, ['pilgrim_id' => $user->id]);
        return $this->serve('local', $payment->proof_file);
    }

    protected function logAccess(string $type, int $id, array $context = []): void
    {
        try {
            Log::info('Secure file access', array_merge([
                'type' => $type,
                'entity_id' => $id,
                'ip' => request()?->ip(),
            ], $context));
        } catch (\Throwable $e) {
            // jangan gagalkan download karena logging
        }
    }

    protected function serve(string $disk, ?string $path)
    {
        if (! $path || ! Storage::disk($disk)->exists($path)) {
            abort(404);
        }
        // Cegah path traversal
        if (str_contains($path, '..') || str_starts_with($path, '/') || str_contains($path, '\\')) {
            abort(404);
        }
        return Storage::disk($disk)->download($path);
    }
}
