<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow">
    <title>Laporan Bagi Hasil — {{ $companyName }}</title>
    @include('partials.favicon')
    @php
        $tc = setting('invoice_theme_color', '#1e40af');
        try { $logoUrl = storage_url(brand_logo_path()); } catch (\Throwable $e) { $logoUrl = null; }
        $rp = fn ($v) => \App\Support\Features\Investor\InvestorService::rp($v);
        $pct = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, ',', ''), '0'), ',');
    @endphp
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; font-family: system-ui, -apple-system, 'Segoe UI', Roboto, Arial, sans-serif; color: #1f2937; background: #f3f4f6; font-size: 14px; line-height: 1.5; }
        .wrap { max-width: 820px; margin: 0 auto; padding: 16px 12px 40px; }
        .card { background: #fff; border-radius: 16px; box-shadow: 0 2px 12px rgba(0,0,0,.07); overflow: hidden; margin-bottom: 14px; }
        .head { display: flex; align-items: center; gap: 12px; padding: 16px 18px; border-bottom: 3px solid {{ $tc }}; }
        .head img { width: 44px; height: 44px; object-fit: contain; border-radius: 10px; }
        .head .name { font-weight: 700; font-size: 17px; color: {{ $tc }}; }
        .head .sub { font-size: 12px; color: #6b7280; }
        .pad { padding: 14px 18px; }
        h2 { font-size: 15px; margin: 0 0 8px; }
        .muted { color: #6b7280; font-size: 12px; }
        .bar { background: #e5e7eb; border-radius: 99px; height: 8px; overflow: hidden; margin: 6px 0 2px; }
        .bar > div { background: #16a34a; height: 8px; }
        table { width: 100%; border-collapse: collapse; }
        th { text-align: left; font-size: 11px; text-transform: uppercase; color: #6b7280; padding: 8px 10px; background: #f9fafb; }
        td { padding: 8px 10px; border-top: 1px solid #f1f5f9; vertical-align: top; }
        .r { text-align: right; }
        .badge { display: inline-block; padding: 2px 10px; border-radius: 999px; font-size: 11px; font-weight: 700; }
        .b-approved { background: #fef9c3; color: #854d0e; } .b-paid { background: #dcfce7; color: #15803d; }
        a { color: {{ $tc }}; }
        .active-row { background: #eff6ff; }
        .scroll { overflow-x: auto; -webkit-overflow-scrolling: touch; }
    </style>
</head>
<body>
<div class="wrap">
    <div class="card">
        <div class="head">
            @if($logoUrl)<img src="{{ $logoUrl }}" alt="">@endif
            <div>
                <div class="name">{{ $companyName }}</div>
                <div class="sub">Laporan Bagi Hasil Investor · {{ $investor->name }}</div>
            </div>
        </div>
        @foreach($contracts as $k)
        @php $pb = $paybacks[$k->id]; @endphp
        <div class="pad" style="border-top: 1px solid #f1f5f9;">
            <b>{{ $k->name }}</b> <span class="muted">· {{ $k->statusLabel() }} · {{ $pct($k->share_percent) }}% {{ strtolower($k->basisLabel()) }}</span>
            <div class="muted">Cakupan: {{ $k->areaLabel() }}</div>
            @if($pb['capital'] > 0)
            <div class="bar"><div style="width: {{ min(100, $pb['percent']) }}%"></div></div>
            <div class="muted">Balik modal {{ $pb['percent'] }}% · dibayar {{ $rp($pb['paid']) }} dari modal {{ $rp($pb['capital']) }}</div>
            @endif
        </div>
        @endforeach
    </div>

    <div class="card">
        <div class="pad"><h2>Laporan Bulanan</h2></div>
        <div class="scroll">
            <table>
                <thead><tr><th>Periode</th><th>Kontrak</th><th class="r">Dasar</th><th class="r">Diterima</th><th>Status</th><th></th></tr></thead>
                <tbody>
                    @forelse($statements as $s)
                    <tr class="{{ $open && $open->id === $s->id ? 'active-row' : '' }}">
                        <td><a href="?laporan={{ $s->id }}">{{ $s->periodLabel() }}</a></td>
                        <td>{{ $s->contract?->name ?? '-' }}</td>
                        <td class="r">{{ $rp($s->base_amount) }}</td>
                        <td class="r"><b>{{ $rp($s->net_amount) }}</b></td>
                        <td><span class="badge b-{{ $s->status }}">{{ $s->statusLabel() }}</span>@if($s->paid_at)<div class="muted">{{ $s->paid_at->format('d/m/Y') }}</div>@endif</td>
                        <td><a href="{{ route('investor.share.pdf', ['token' => $token, 'statement' => $s->id]) }}">PDF</a></td>
                    </tr>
                    @empty
                    <tr><td colspan="6" class="muted">Belum ada laporan yang disetujui.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @if($open)
    <div class="card">
        <div class="pad">
            <h2>Rincian {{ $open->periodLabel() }} — {{ $open->contract?->name }}</h2>
            <div class="muted">
                Nominal {{ $rp($open->gross_amount) }}@if((float) $open->tax_amount > 0) · PPN dikeluarkan {{ $rp($open->tax_amount) }}@endif
                · dasar {{ $rp($open->base_amount) }} · bagi hasil {{ $pct($open->share_percent) }}% {{ $rp($open->share_amount) }}
                @if((float) $open->cost_amount > 0) · potongan {{ $rp($open->cost_amount) }}@endif
                · <b>diterima {{ $rp($open->net_amount) }}</b>
            </div>
        </div>
        <div class="scroll">
            <table>
                <thead><tr><th>Pelanggan</th><th>Area</th><th>Tanggal</th><th class="r">Dasar</th><th class="r">Bagi Hasil</th></tr></thead>
                <tbody>
                    @forelse($lines as $l)
                    <tr>
                        <td>{{ $l->customer_name ?? '-' }}</td>
                        <td>{{ $l->area_name ?? '-' }}</td>
                        <td>{{ $l->ref_date?->format('d/m/Y') }}</td>
                        <td class="r">{{ $rp($l->base_amount) }}</td>
                        <td class="r">{{ $rp($l->share_amount) }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="5" class="muted">Tidak ada pembayaran / tagihan pada periode ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    @endif

    <p class="muted" style="text-align:center;">Halaman ini khusus untuk {{ $investor->name }}. Jangan bagikan link ini ke pihak lain.</p>
</div>
</body>
</html>
