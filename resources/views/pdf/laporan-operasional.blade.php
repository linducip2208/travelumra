<!DOCTYPE html>
<html lang="id">
<head><meta charset="utf-8"><title>Laporan Operasional</title>
<style>body{font-family:sans-serif;font-size:12px;margin:20px}h1{font-size:18px;text-align:center;margin-bottom:5px}.sub{text-align:center;color:#666;margin-bottom:20px}.card{padding:12px;border:1px solid #ddd;text-align:center}.card .label{font-size:10px;color:#888;text-transform:uppercase}.card .value{font-size:18px;font-weight:bold;margin-top:4px}table{width:100%;border-collapse:collapse;margin-top:10px}th{background:#4f46e5;color:#fff;padding:8px;text-align:left;font-size:11px}td{padding:6px 8px;border-bottom:1px solid #eee;font-size:11px}tr:nth-child(even){background:#f9fafb}.footer{text-align:center;margin-top:30px;font-size:10px;color:#999}</style></head>
<body>
<h1>Laporan Operasional</h1>
<div class="sub">Periode: {{ \Carbon\Carbon::parse($dateFrom)->format('d M Y') }} - {{ \Carbon\Carbon::parse($dateTo)->format('d M Y') }}</div>
<table width="100%" style="margin-bottom:20px"><tr>
    <td class="card"><div class="label">Jemaah Berangkat</div><div class="value">{{ $totalDepartures }}</div></td>
    <td class="card"><div class="label">Kloter Aktif</div><div class="value">{{ $activeClusters }}</div></td>
    <td class="card"><div class="label">Visa Disetujui</div><div class="value">{{ $visaApproved }}</div></td>
    <td class="card"><div class="label">Perlengkapan Dibagikan</div><div class="value">{{ $equipmentDistributed }}</div></td>
</tr></table>
<table>
    <thead><tr><th>Nama Paket</th><th>Tanggal Berangkat</th><th>Jemaah</th><th>Kuota</th><th>Status</th></tr></thead>
    <tbody>
    @forelse($upcomingDepartures as $dep)
    <tr>
        <td>{{ $dep['package_name'] }}</td>
        <td>{{ $dep['departure_date'] }}</td>
        <td>{{ $dep['pilgrims_count'] }}</td>
        <td>{{ $dep['quota'] }}</td>
        <td>{{ $dep['status'] }}</td>
    </tr>
    @empty
    <tr><td colspan="5" style="text-align:center;color:#888">Belum ada jadwal keberangkatan.</td></tr>
    @endforelse
    </tbody>
</table>
<div class="footer">Dicetak pada {{ now()->format('d M Y H:i') }}</div>
</body>
</html>
