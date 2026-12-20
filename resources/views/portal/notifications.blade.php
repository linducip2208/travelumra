@extends('portal.layout')

@section('title', 'Notifikasi')
@section('content')

<div class="mb-6">
    <h1 class="text-2xl font-bold text-gray-900">Notifikasi</h1>
    <p class="text-gray-500 mt-1">Pemberitahuan terbaru terkait tagihan, booking, visa, dan keberangkatan Anda.</p>
</div>

@forelse ($notifications as $note)
    @php
        $badge = match ($note['type']) {
            'danger' => 'bg-red-50 border-red-200 text-red-700',
            'warning' => 'bg-amber-50 border-amber-200 text-amber-700',
            'success' => 'bg-emerald-50 border-emerald-200 text-emerald-700',
            default => 'bg-blue-50 border-blue-200 text-blue-700',
        };
    @endphp
    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5 mb-3 flex items-start gap-4">
        <span class="mt-1 w-2.5 h-2.5 rounded-full {{ str_contains($badge, 'red') ? 'bg-red-500' : (str_contains($badge, 'amber') ? 'bg-amber-500' : (str_contains($badge, 'emerald') ? 'bg-emerald-500' : 'bg-blue-500')) }}"></span>
        <div class="flex-1">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h3 class="font-semibold text-gray-900">{{ $note['title'] }}</h3>
                <span class="text-xs text-gray-400">{{ $note['date'] ? \Carbon\Carbon::parse($note['date'])->format('d M Y H:i') : '-' }}</span>
            </div>
            <p class="text-sm text-gray-600 mt-1">{{ $note['message'] }}</p>
        </div>
    </div>
@empty
    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-10 text-center text-gray-400">
        Belum ada notifikasi.
    </div>
@endforelse

@endsection
