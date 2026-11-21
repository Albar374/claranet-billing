<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>Laporan Pelanggan Baru</title>
<style>
    @page { size: A4 landscape; margin: 1cm; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 9px; color: #333; }
    h1 { font-size: 16px; margin: 0 0 4px; color: #1f2937; }
    .subtitle { font-size: 10px; color: #6b7280; margin: 0 0 10px; }
    /* Kartu KPI pakai tabel — inline-block + persen di DomPDF bisa melimpah ke baris baru. */
    table.kpis { width: 100%; border-collapse: separate; border-spacing: 6px 0; margin: 0 -6px; }
    table.kpis td { width: 20%; padding: 7px; border: 1px solid #e5e7eb; border-radius: 6px; }
    .kpi-label { font-size: 8px; color: #6b7280; text-transform: uppercase; }
    .kpi-val { font-size: 13px; font-weight: bold; color: #1f2937; margin-top: 2px; }
    table.data { width: 100%; border-collapse: collapse; margin-top: 12px; }
    table.data th, table.data td { padding: 3px 5px; border: 1px solid #e5e7eb; vertical-align: top; }
    /* font-weight: bold (bukan 600) — DomPDF hanya punya DejaVu regular/bold, 600 jatuh ke serif. */
    table.data th { background: #1e40af; color: #fff; text-align: left; font-weight: bold; font-size: 8px; }
    table.data tr:nth-child(even) td { background: #f9fafb; }
    td.num { text-align: right; white-space: nowrap; }
    td.mono { font-family: 'DejaVu Sans Mono', monospace; white-space: nowrap; }
    .co-a { color: #1d4ed8; font-weight: bold; } .co-b { color: #b45309; font-weight: bold; }
    .rx-g { color: #15803d; } .rx-y { color: #b45309; } .rx-o { color: #c2410c; } .rx-r { color: #b91c1c; font-weight: bold; }
    .muted { color: #9ca3af; }
    .footer { font-size: 8px; color: #9ca3af; text-align: center; margin-top: 10px; border-top: 1px solid #e5e7eb; padding-top: 5px; }
</style>
</head>
<body>
<h1>Laporan Pelanggan Baru</h1>
<p class="subtitle">
    Pelanggan aktif pada {{ $periodLabel }} — gabungan Perusahaan A &amp; B
    · Jenis: {{ ['isp' => 'Pelanggan ISP', 'reseller' => 'Pelanggan Reseller', 'all' => 'Semua'][$scope] }}
    @if($company !== 'all') · Perusahaan {{ strtoupper($company) }} saja @endif
    @if($kind !== 'all') · Kategori: {{ ['free' => 'Pelanggan Free', 'paid' => 'Pelanggan Berlangganan', 'active' => 'Aktif', 'off' => 'Off'][$kind] }} @endif
    @if($search !== '') · Pencarian: "{{ $search }}" @endif
</p>

<table class="kpis"><tr>
    <td><div class="kpi-label">Pelanggan Baru</div><div class="kpi-val">{{ number_format($stats['total']) }}</div></td>
    <td><div class="kpi-label">Perusahaan A / B</div><div class="kpi-val">{{ number_format($stats['a']) }} / {{ number_format($stats['b']) }}</div></td>
    <td><div class="kpi-label">Masih Aktif</div><div class="kpi-val">{{ number_format($stats['active']) }}</div></td>
    <td><div class="kpi-label">Free / Berlangganan</div><div class="kpi-val">{{ number_format($stats['free']) }} / {{ number_format($stats['paid']) }}</div></td>
    <td><div class="kpi-label">Total Nominal Bulanan</div><div class="kpi-val">Rp {{ number_format($stats['nominal'], 0, ',', '.') }}</div></td>
</tr></table>

<table class="data">
    <thead>
        <tr>
            <th>#</th><th>Prsh</th><th>Nama</th><th>ID</th><th>Alamat</th><th>Teknisi</th>
            <th>Rx Awal</th><th>Rx Teknisi</th><th>Rx Terakhir</th><th>Paket</th><th>Nominal Bulanan</th><th>Tgl Aktif</th><th>Sales</th>
        </tr>
    </thead>
    <tbody>
    @forelse($rows as $i => $r)
        @php
            $rxc = fn ($v) => $v === null ? 'muted' : ($v >= -24 ? 'rx-g' : ($v >= -26 ? 'rx-y' : ($v >= -28 ? 'rx-o' : 'rx-r')));
        @endphp
        <tr>
            <td>{{ $i + 1 }}</td>
            <td class="{{ $r['company'] === 2 ? 'co-b' : 'co-a' }}">{{ $r['company'] === 2 ? 'B' : 'A' }}</td>
            <td>{{ $r['name'] }}@if($r['status'] !== 'active') <span class="muted">({{ $r['status'] }})</span>@endif</td>
            <td class="mono">{{ $r['customer_id'] }}</td>
            <td>{{ $r['address'] ?: '—' }}</td>
            <td>{{ $r['technicians'] ? implode(', ', $r['technicians']) : '—' }}</td>
            @foreach(['rx_initial', 'rx_tech', 'rx_last'] as $k)
            <td class="mono {{ $rxc($r[$k]) }}">{{ $r[$k] === null ? '—' : number_format($r[$k], 2) }}</td>
            @endforeach
            <td>{{ $r['package'] ?: '—' }}</td>
            <td class="num">Rp {{ number_format($r['monthly'], 0, ',', '.') }}</td>
            <td class="mono">{{ $r['join_date']?->format('d/m/Y') ?? '—' }}</td>
            <td>{{ $r['sales'] ?: '—' }}</td>
        </tr>
    @empty
        <tr><td colspan="13" style="text-align:center;padding:14px" class="muted">Tidak ada pelanggan yang aktif pada {{ $periodLabel }}.</td></tr>
    @endforelse
    </tbody>
</table>

<div class="footer">
    Nominal bulanan = paket + addon (+ PPN bila kena pajak), tanpa diskon &amp; biaya admin · Redaman (dBm): Awal = pertama kali terbaca dari OLT, Teknisi = input tiket pemasangan, Terakhir = sinkron harian 03:00
    · Dicetak {{ now()->locale('id')->isoFormat('D MMMM YYYY, HH:mm') }}
</div>
</body>
</html>
