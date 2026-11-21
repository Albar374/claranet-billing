@php
    $rp = fn ($n) => 'Rp ' . number_format((float) $n, 0, ',', '.');
    $pct = rtrim(rtrim(number_format((float) $summary['percent'], 2, ',', '.'), '0'), ',');
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Bagi Hasil {{ $vendor->name }} - {{ $periodLabel }}</title>
<style>
    * { font-family: DejaVu Sans, sans-serif; }
    body { font-size: 10px; color: #1f2937; margin: 0; }
    h1 { font-size: 15px; margin: 0 0 2px; }
    .muted { color: #6b7280; }
    .head { border-bottom: 2px solid #1d4ed8; padding-bottom: 8px; margin-bottom: 10px; }
    table { width: 100%; border-collapse: collapse; }
    .info td { padding: 2px 0; vertical-align: top; }
    .grid th { background: #f3f4f6; text-align: left; font-size: 9px; text-transform: uppercase; color: #4b5563; }
    .grid th, .grid td { border: 1px solid #e5e7eb; padding: 4px 6px; }
    .r { text-align: right; }
    .c { text-align: center; }
    .total td { font-weight: bold; background: #f9fafb; }
    .sum { margin: 10px 0; }
    .sum td { border: 1px solid #e5e7eb; padding: 6px; width: 25%; }
    .sum .lbl { font-size: 8px; color: #6b7280; text-transform: uppercase; }
    .sum .val { font-size: 12px; font-weight: bold; }
</style>
</head>
<body>
<div class="head">
    <h1>Laporan Bagi Hasil Vendor</h1>
    <div class="muted">{{ setting('company_name', config('app.name')) }} · Periode {{ $periodLabel }}</div>
</div>

<table class="info">
    <tr><td style="width:18%" class="muted">Vendor</td><td><strong>{{ $vendor->name }}</strong>@if($vendor->owner_name) ({{ $vendor->owner_name }})@endif</td></tr>
    <tr><td class="muted">Bagi Hasil</td><td>{{ $pct }}% dari invoice terbayar</td></tr>
    @if($vendor->bank_name || $vendor->bank_account)
    <tr><td class="muted">Rekening</td><td>{{ $vendor->bank_name }} {{ $vendor->bank_account }}@if($vendor->bank_holder) a.n. {{ $vendor->bank_holder }}@endif</td></tr>
    @endif
</table>

<table class="sum">
    <tr>
        <td><div class="lbl">Pelanggan Bayar</div><div class="val">{{ number_format($summary['customer_count'], 0, ',', '.') }}</div></td>
        <td><div class="lbl">Invoice Terbayar</div><div class="val">{{ number_format($summary['paid_count'], 0, ',', '.') }}</div></td>
        <td><div class="lbl">Total Terbayar</div><div class="val">{{ $rp($summary['paid_total']) }}</div></td>
        <td><div class="lbl">Bagi Hasil</div><div class="val">{{ $rp($summary['profit_share']) }}</div></td>
    </tr>
</table>

<table class="grid">
    <thead>
        <tr>
            <th class="c" style="width:5%">No</th>
            <th>ID Pelanggan</th>
            <th>Nama</th>
            <th>Paket</th>
            <th>Zona</th>
            <th class="r">Invoice</th>
            <th class="r">Total Terbayar</th>
            <th class="r">Bagi Hasil</th>
        </tr>
    </thead>
    <tbody>
        @forelse($rows as $i => $r)
        <tr>
            <td class="c">{{ $i + 1 }}</td>
            <td>{{ $r['customer']->customer_id }}</td>
            <td>{{ $r['customer']->name }}</td>
            <td>{{ $r['customer']->package?->name ?? '-' }}</td>
            <td>{{ $r['customer']->zone?->name ?? '-' }}</td>
            <td class="r">{{ $r['paid_count'] }}</td>
            <td class="r">{{ $rp($r['paid_total']) }}</td>
            <td class="r">{{ $rp($r['profit_share']) }}</td>
        </tr>
        @empty
        <tr><td colspan="8" class="c muted">Tidak ada pelanggan vendor yang membayar pada periode ini.</td></tr>
        @endforelse
        @if(count($rows))
        <tr class="total">
            <td colspan="5" class="r">Total</td>
            <td class="r">{{ $summary['paid_count'] }}</td>
            <td class="r">{{ $rp($summary['paid_total']) }}</td>
            <td class="r">{{ $rp($summary['profit_share']) }}</td>
        </tr>
        @endif
    </tbody>
</table>

<p class="muted" style="margin-top:12px">Dicetak {{ $generatedAt->format('d/m/Y H:i') }}</p>
</body>
</html>
