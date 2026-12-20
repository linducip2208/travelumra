<!DOCTYPE html>
<html lang="id">
<head><meta charset="utf-8"><title>Rooming List {{ $cluster->code }}</title>
<style>body{font-family:sans-serif;font-size:11px;margin:20px}h1{font-size:18px;text-align:center}.info{font-size:12px;margin-bottom:15px}.info span{font-weight:bold}h2{font-size:13px;margin:18px 0 6px;color:#047857}table{width:100%;border-collapse:collapse}th{background:#047857;color:#fff;padding:7px 8px;text-align:left;font-size:10px}td{padding:6px 8px;border-bottom:1px solid #eee;font-size:11px}tr:nth-child(even){background:#f9fafb}.footer{text-align:center;margin-top:30px;font-size:10px;color:#999}</style></head>
<body>
<h1>Rooming List — {{ $cluster->code }}</h1>
<table width="100%" class="info" style="margin-bottom:12px"><tr>
    <td><span>Kloter:</span> {{ $cluster->code }} - {{ $cluster->name }}</td>
    <td><span>Paket:</span> {{ $cluster->package?->name ?? '-' }}</td>
    <td><span>Jamaah:</span> {{ $cluster->bookings->count() }}</td>
    <td><span>Berangkat:</span> {{ $cluster->package?->departure_date?->format('d M Y') ?? '-' }}</td>
</tr></table>

@forelse($rooms as $room)
<h2>Kamar: {{ $room['room'] }}</h2>
<table>
    <thead><tr><th>No</th><th>Nama Jamaah</th><th>No. Booking</th><th>No. Paspor</th><th>Kontak</th><th>Kursi</th></tr></thead>
    <tbody>
    @foreach($room['bookings'] as $i => $booking)
    <tr>
        <td>{{ $i + 1 }}</td>
        <td>{{ $booking->pilgrim?->full_name ?? '-' }}</td>
        <td>{{ $booking->booking_number }}</td>
        <td>{{ $booking->pilgrim?->passport_number ?? '-' }}</td>
        <td>{{ $booking->pilgrim?->phone ?? '-' }}</td>
        <td>{{ $booking->pivot->seat_number ?? '-' }}</td>
    </tr>
    @endforeach
    </tbody>
</table>
@empty
<p style="text-align:center;color:#888">Belum ada assignment kamar untuk kloter ini.</p>
@endforelse
<div class="footer">Dicetak pada {{ now()->format('d M Y H:i') }}</div>
</body>
</html>
