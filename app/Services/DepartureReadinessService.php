<?php

namespace App\Services;

use App\Models\Cluster;

class DepartureReadinessService
{
    public function forUpcoming(int $limit = 20): array
    {
        return Cluster::query()
            ->with([
                'package', 'muthawif', 'tourLeader', 'checklists', 'flights', 'busAssignments',
                'bookings.pilgrim.documents', 'bookings.visas', 'bookings.invoices',
            ])
            ->where('status', '!=', 'completed')
            ->whereHas('package', fn ($q) => $q->whereDate('departure_date', '>=', today()))
            ->get()
            ->sortBy(fn (Cluster $c) => $c->package?->departure_date?->timestamp ?? PHP_INT_MAX)
            ->take($limit)
            ->map(fn (Cluster $c) => array_merge(['cluster' => $c], $this->evaluate($c)))
            ->values()
            ->all();
    }

    public function evaluate(Cluster $cluster): array
    {
        $cluster->loadMissing([
            'package', 'muthawif', 'tourLeader', 'checklists', 'flights', 'busAssignments',
            'bookings.pilgrim.documents', 'bookings.visas',
        ]);

        $bookings = $cluster->bookings;
        $hasBookings = $bookings->isNotEmpty();

        $checks = [
            'Muthawif' => (bool) $cluster->muthawif_id,
            'Tour Leader' => (bool) $cluster->tour_leader_id,
            'Jamaah Terdaftar' => $hasBookings,
            'Visa Approved' => $hasBookings && $bookings->every(
                fn ($b) => $b->visas->contains(fn ($v) => in_array($v->status, ['approved', 'issued'], true))
            ),
            'Pembayaran Lunas' => $hasBookings && $bookings->every(
                fn ($b) => (float) $b->remaining_amount <= 0.01
            ),
            'Dokumen Terverifikasi' => $hasBookings && $bookings->every(
                fn ($b) => $b->pilgrim && $b->pilgrim->documents->where('status', 'verified')->isNotEmpty()
            ),
            'Checklist Operasional' => $cluster->checklists->isNotEmpty() && $cluster->checklists->every(fn ($c) => $c->is_done),
            'Penerbangan' => $cluster->flights->isNotEmpty(),
            'Armada Bus' => $cluster->busAssignments->isNotEmpty(),
        ];

        $missing = array_keys(array_filter($checks, fn ($ok) => ! $ok));
        $passed = count($checks) - count($missing);
        $score = (int) round(($passed / max(1, count($checks))) * 100);

        return [
            'score' => $score,
            'status' => $score >= 100 ? 'Siap Berangkat' : ($score >= 75 ? 'Hampir Siap' : 'Perlu Perhatian'),
            'missing' => $missing,
            'checks' => $checks,
        ];
    }
}
