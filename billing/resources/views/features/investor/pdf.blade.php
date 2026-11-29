<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>Laporan Bagi Hasil {{ $statement->number }}</title>
@php
    $tc = setting('invoice_theme_color', '#1e40af');
    $s = $statement;
    $rp = fn ($v) => \App\Support\Features\Investor\InvestorService::rp($v);
    $pct = rtrim(rtrim(number_format((float) $s->share_percent, 2, ',', ''), '0'), ',');
    $basis = \App\Support\Features\Investor\InvestorContract::BASIS[$s->basis] ?? $s->basis;
@endphp
<style>
    @page { margin: 28px 34px 40px; }
    * { box-sizing: border-box; }
    body { font-family: 'DejaVu Sans', Arial, sans-serif; font-size: 10px; color: #222; line-height: 1.45; }
    .header { border-bottom: 2px solid {{ $tc }}; padding-bottom: 8px; margin-bottom: 12px; }
    .header table { width: 100%; border-collapse: collapse; }
    .company { font-size: 15px; font-weight: bold; color: {{ $tc }}; }
    .addr { font-size: 9px; color: #666; }
    .num { text-align: right; font-size: 9.5px; color: #444; }
    h2 { font-size: 13px; margin: 0 0 8px; }
    table.info { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
    table.info td { padding: 2px 4px; vertical-align: top; }
    table.info td.l { width: 120px; color: #666; }
    table.sum { width: 100%; border-collapse: collapse; margin: 8px 0 12px; }
    table.sum td { padding: 4px 6px; border-bottom: 1px solid #eee; }
    table.sum td.v { text-align: right; font-weight: bold; }
    table.sum tr.total td { border-top: 2px solid {{ $tc }}; font-size: 11.5px; }
    table.lines { width: 100%; border-collapse: collapse; font-size: 9px; }
    table.lines th { background: #f3f4f6; text-align: left; padding: 4px; border-bottom: 1px solid #ddd; }
    table.lines td { padding: 3px 4px; border-bottom: 1px solid #f0f0f0; }
    .r { text-align: right; }
    .muted { color: #777; }
    .footer { position: fixed; bottom: -24px; left: 0; right: 0; font-size: 8px; color: #999; text-align: center; }
</style>
</head>
<body>
<div class="footer">{{ $s->number }} · {{ $companyName }} · dicetak {{ now()->format('d/m/Y H:i') }}</div>

<div class="header">
    <table>
        <tr>
            @if($logoSrc)<td style="width: 54px;"><img src="{{ $logoSrc }}" style="height: 44px;"></td>@endif
            <td>
                <div class="company">{{ $companyName }}</div>
                @if($companyAddr)<div class="addr">{{ $companyAddr }}</div>@endif
            </td>
            <td class="num">LAPORAN BAGI HASIL<br><b>{{ $s->number }}</b><br>{{ $s->periodLabel() }}</td>
        </tr>
    </table>
</div>

<table class="info">
    <tr><td class="l">Investor</td><td>{{ $s->investor?->name ?? '-' }}</td><td class="l">Status</td><td>{{ $s->statusLabel() }}{{ $s->paid_at ? ' · ' . $s->paid_at->format('d/m/Y') : '' }}</td></tr>
    <tr><td class="l">Kontrak</td><td>{{ $s->contract?->name ?? '-' }}</td><td class="l">Dasar</td><td>{{ $basis }}</td></tr>
    <tr><td class="l">Cakupan</td><td colspan="3">{{ $s->contract ? $s->contract->areaLabel() : '-' }}</td></tr>
    <tr><td class="l">Periode</td><td colspan="3">{{ $s->period_start?->format('d/m/Y') }} – {{ $s->period_end?->format('d/m/Y') }}</td></tr>
</table>

<table class="sum">
    <tr><td>Pelanggan / transaksi</td><td class="v">{{ $s->customers_count }} / {{ $s->items_count }}</td></tr>
    <tr><td>Nominal {{ strtolower($basis) }}</td><td class="v">{{ $rp($s->gross_amount) }}</td></tr>
    @if((float) $s->tax_amount > 0)<tr><td>PPN dikeluarkan</td><td class="v">− {{ $rp($s->tax_amount) }}</td></tr>@endif
    <tr><td>Dasar bagi hasil</td><td class="v">{{ $rp($s->base_amount) }}</td></tr>
    <tr><td>Bagi hasil {{ $pct }}%</td><td class="v">{{ $rp($s->share_amount) }}</td></tr>
    @if((float) $s->cost_amount > 0)<tr><td>Potongan biaya tetap{{ $s->contract?->cost_note ? ' (' . $s->contract->cost_note . ')' : '' }}</td><td class="v">− {{ $rp($s->cost_amount) }}</td></tr>@endif
    <tr class="total"><td>Diterima investor{{ $s->capped ? ' (dibatasi sisa modal)' : '' }}</td><td class="v">{{ $rp($s->net_amount) }}</td></tr>
</table>

@if($payback && $payback['capital'] > 0)
<p class="muted">Modal {{ $rp($payback['capital']) }} · total dibayar {{ $rp($payback['paid']) }} · balik modal {{ $payback['percent'] }}%</p>
@endif

<h2>Rincian</h2>
<table class="lines">
    <thead>
        <tr>
            <th>Pelanggan</th><th>Area</th>@unless($public)<th>Invoice</th>@endunless<th>Tanggal</th><th class="r">Dasar</th><th class="r">Bagi Hasil</th>
        </tr>
    </thead>
    <tbody>
        @forelse($s->lines as $l)
        <tr>
            <td>{{ $l->customer_name ?? '-' }}</td><td>{{ $l->area_name ?? '-' }}</td>@unless($public)<td>{{ $l->invoice_number }}</td>@endunless
            <td>{{ $l->ref_date?->format('d/m/Y') }}</td><td class="r">{{ $rp($l->base_amount) }}</td><td class="r">{{ $rp($l->share_amount) }}</td>
        </tr>
        @empty
        <tr><td colspan="{{ $public ? 5 : 6 }}" class="muted">Tidak ada pembayaran / tagihan pada periode ini.</td></tr>
        @endforelse
    </tbody>
</table>
</body>
</html>
