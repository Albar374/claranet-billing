<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
@php
    $data = is_array($data ?? null) ? $data : [];
    $tc = setting('invoice_theme_color', '#1e40af') ?: '#1e40af';

    $rp = function ($v) { return 'Rp ' . number_format((float) ($v ?? 0), 0, ',', '.'); };
    $num = function ($v) { return number_format((float) ($v ?? 0), 0, ',', '.'); };
    $pct = function ($v) { return $v === null || $v === '' ? '-' : number_format((float) $v, 1, ',', '.') . '%'; };
    $dt = function ($v, $f = 'd/m/Y') {
        try { $c = \Carbon\Carbon::make($v); return $c ? $c->format($f) : '-'; } catch (\Throwable $e) { return '-'; }
    };

    $period      = ($data['period'] ?? 'weekly') === 'monthly' ? 'monthly' : 'weekly';
    $title       = $period === 'monthly' ? 'Laporan Owner Bulanan' : 'Laporan Owner Mingguan';
    $companyName = $data['company_name'] ?? config('app.name');
    $periodLabel = $data['period_label'] ?? '';
    $prevLabel   = $data['prev_label'] ?? 'periode lalu';

    $logoSrc = null;
    $logoPath = $data['logo_path'] ?? null;
    if ($logoPath && is_string($logoPath) && is_file($logoPath)) {
        try {
            $mime = function_exists('mime_content_type') ? (mime_content_type($logoPath) ?: 'image/png') : 'image/png';
            $logoSrc = 'data:' . $mime . ';base64,' . base64_encode((string) file_get_contents($logoPath));
        } catch (\Throwable $e) { $logoSrc = null; }
    }

    $revenue   = (array) ($data['revenue'] ?? []);
    $invoices  = (array) ($data['invoices'] ?? []);
    $arrears   = (array) ($data['arrears'] ?? []);
    $customers = (array) ($data['customers'] ?? []);
    $tickets   = (array) ($data['tickets'] ?? []);
    $incidents = (array) ($data['incidents'] ?? []);
    $network   = $data['network'] ?? null;
    $churn     = $data['churn'] ?? null; // RETENSI: null = fitur nonaktif → bagian disembunyikan
    $highlights = array_values(array_filter((array) ($data['highlights'] ?? []), fn ($h) => is_string($h) && trim($h) !== ''));

    $change = $revenue['change_pct'] ?? null;
    if ($change === null) { $chgTxt = 'Tidak ada pembanding'; $chgColor = '#6b7280'; }
    elseif ((float) $change > 0) { $chgTxt = '▲ ' . $pct(abs((float) $change)) . ' vs ' . $prevLabel; $chgColor = '#15803d'; }
    elseif ((float) $change < 0) { $chgTxt = '▼ ' . $pct(abs((float) $change)) . ' vs ' . $prevLabel; $chgColor = '#b91c1c'; }
    else { $chgTxt = '= sama dengan ' . $prevLabel; $chgColor = '#6b7280'; }

    $net = (int) ($customers['net_change'] ?? 0);
    $netTxt = ($net > 0 ? '+' : '') . $num($net) . ' bersih';
    $netColor = $net > 0 ? '#15803d' : ($net < 0 ? '#b91c1c' : '#6b7280');

    $byMethod = array_values((array) ($revenue['by_method'] ?? []));
    $methodTotal = array_sum(array_map(fn ($m) => (float) ($m['amount'] ?? 0), $byMethod));

    $daily = array_values((array) ($revenue['daily'] ?? []));
    $dailyMax = 0.0;
    foreach ($daily as $dRow) { $dailyMax = max($dailyMax, (float) ($dRow['amount'] ?? 0)); }
    $barMaxH = 110;
    $barCellW = count($daily) ? round(100 / count($daily), 2) : 100;

    $aging = array_values((array) ($arrears['aging'] ?? []));
    $agingMax = 0.0;
    foreach ($aging as $a) { $agingMax = max($agingMax, (float) ($a['amount'] ?? 0)); }
    $topArrears = array_values((array) ($arrears['top'] ?? []));

    $newList = array_values((array) ($customers['new_list'] ?? []));
    $stoppedList = array_values((array) ($customers['stopped_list'] ?? []));
    $byType = array_values((array) ($tickets['by_type'] ?? []));
    $incList = array_values((array) ($incidents['list'] ?? []));
    $listLimit = 15;
@endphp
<title>{{ $title }} - {{ $periodLabel }}</title>
<style>
    @page { margin: 28px 32px 44px; }
    * { box-sizing: border-box; }
    body { font-family: 'DejaVu Sans', Arial, sans-serif; font-size: 9.5px; color: #1f2937; line-height: 1.45; }
    table { border-collapse: collapse; }
    .header { width: 100%; border-bottom: 2px solid {{ $tc }}; padding-bottom: 8px; margin-bottom: 12px; }
    .header td { vertical-align: middle; }
    .company { font-size: 14px; font-weight: bold; color: {{ $tc }}; }
    .doc-title { font-size: 13px; font-weight: bold; color: #111827; text-align: right; }
    .doc-sub { font-size: 9px; color: #4b5563; text-align: right; }
    .hl { border: 1px solid #fcd34d; background: #fffbeb; padding: 8px 10px; margin-bottom: 12px; page-break-inside: avoid; }
    .hl-title { font-weight: bold; color: #92400e; font-size: 10px; margin-bottom: 3px; }
    .hl ul { margin: 0; padding-left: 14px; }
    .hl li { margin: 1px 0; }
    .kpi { width: 100%; margin-bottom: 12px; page-break-inside: avoid; }
    .kpi td.box { width: 25%; border: 1px solid #e5e7eb; background: #f9fafb; padding: 7px 8px; vertical-align: top; }
    .kpi td.gap { width: 6px; border: none; padding: 0; }
    .kpi-label { font-size: 8px; color: #6b7280; text-transform: uppercase; }
    .kpi-val { font-size: 12.5px; font-weight: bold; color: #111827; margin: 2px 0; }
    .kpi-sub { font-size: 8px; }
    h2 { font-size: 11px; color: {{ $tc }}; margin: 14px 0 5px; padding-bottom: 2px; border-bottom: 1px solid #e5e7eb; }
    .section { page-break-inside: avoid; }
    .grid { width: 100%; font-size: 9px; }
    .grid th { background: #f3f4f6; color: #374151; text-align: left; padding: 4px 6px; border: 1px solid #e5e7eb; font-size: 8.5px; }
    .grid td { padding: 3px 6px; border: 1px solid #e5e7eb; vertical-align: top; }
    .r { text-align: right; }
    .c { text-align: center; }
    .muted { color: #6b7280; }
    .empty { color: #9ca3af; font-style: italic; padding: 4px 0; }
    .two { width: 100%; }
    .two td.col { width: 49%; vertical-align: top; }
    .two td.sp { width: 2%; }
    .bar-h { height: 8px; background: {{ $tc }}; }
    .chart { width: 100%; table-layout: fixed; }
    .chart td { vertical-align: bottom; padding: 0 1px; }
    .chart td.lbl { vertical-align: top; text-align: center; font-size: 6.5px; color: #6b7280; padding-top: 2px; }
    .stat { width: 100%; }
    .stat td { padding: 3px 6px; border: 1px solid #e5e7eb; }
    .stat td.l { color: #4b5563; width: 60%; }
    .stat td.v { text-align: right; font-weight: bold; }
    .footer { position: fixed; bottom: -28px; left: 0; right: 0; font-size: 7.5px; color: #9ca3af; }
    .footer table { width: 100%; }
    .pagenum:before { content: counter(page); }
    .ok { color: #15803d; } .bad { color: #b91c1c; }
</style>
</head>
<body>

<div class="footer">
    <table>
        <tr>
            <td>{{ $companyName }} · {{ $title }} · {{ $periodLabel }}</td>
            <td style="text-align:right;">Halaman <span class="pagenum"></span></td>
        </tr>
    </table>
</div>

{{-- Header --}}
<table class="header">
    <tr>
        @if($logoSrc)
        <td style="width:56px;"><img src="{{ $logoSrc }}" style="height:44px;max-width:54px;"></td>
        @endif
        <td>
            <div class="company">{{ $companyName }}</div>
            <div class="muted" style="font-size:8.5px;">Laporan ringkasan bisnis untuk owner</div>
        </td>
        <td>
            <div class="doc-title">{{ $title }}</div>
            <div class="doc-sub">Periode: <b>{{ $periodLabel }}</b> ({{ $dt($data['start'] ?? null) }} – {{ $dt($data['end'] ?? null) }})</div>
            <div class="doc-sub">Dibuat: {{ $dt($data['generated_at'] ?? now(), 'd/m/Y H:i') }}</div>
        </td>
    </tr>
</table>

{{-- Highlight --}}
@if(count($highlights))
<div class="hl">
    <div class="hl-title">Sorotan periode ini</div>
    <ul>
        @foreach($highlights as $h)
        <li>{{ $h }}</li>
        @endforeach
    </ul>
</div>
@endif

{{-- KPI --}}
<table class="kpi">
    <tr>
        <td class="box">
            <div class="kpi-label">Pendapatan</div>
            <div class="kpi-val">{{ $rp($revenue['total'] ?? 0) }}</div>
            <div class="kpi-sub" style="color:{{ $chgColor }};">{{ $chgTxt }}</div>
            <div class="kpi-sub muted">Lalu: {{ $rp($revenue['prev'] ?? 0) }}</div>
        </td>
        <td class="gap"></td>
        <td class="box">
            <div class="kpi-label">Tingkat koleksi</div>
            <div class="kpi-val">{{ $pct($invoices['collection_rate'] ?? null) }}</div>
            <div class="kpi-sub muted">{{ $num($invoices['paid_count'] ?? 0) }} dari {{ $num($invoices['issued_count'] ?? 0) }} tagihan lunas</div>
        </td>
        <td class="gap"></td>
        <td class="box">
            <div class="kpi-label">Tunggakan</div>
            <div class="kpi-val" style="color:#b91c1c;">{{ $rp($arrears['total_amount'] ?? 0) }}</div>
            <div class="kpi-sub muted">{{ $num($arrears['customer_count'] ?? 0) }} pelanggan</div>
        </td>
        <td class="gap"></td>
        <td class="box">
            <div class="kpi-label">Pelanggan aktif</div>
            <div class="kpi-val">{{ $num($customers['active'] ?? 0) }}</div>
            <div class="kpi-sub" style="color:{{ $netColor }};">{{ $netTxt }}</div>
            <div class="kpi-sub muted">+{{ $num($customers['new'] ?? 0) }} baru · -{{ $num($customers['stopped'] ?? 0) }} berhenti</div>
        </td>
    </tr>
</table>

{{-- Pendapatan --}}
<div class="section">
    <h2>Pendapatan</h2>
    <table class="two">
        <tr>
            <td class="col">
                <table class="grid" style="width:100%;">
                    <tr><th>Metode pembayaran</th><th class="r">Jumlah</th><th class="r" style="width:50px;">%</th></tr>
                    @forelse($byMethod as $m)
                    @php $amt = (float) ($m['amount'] ?? 0); @endphp
                    <tr>
                        <td>{{ $m['label'] ?? '-' }}</td>
                        <td class="r">{{ $rp($amt) }}</td>
                        <td class="r">{{ $methodTotal > 0 ? $pct($amt / $methodTotal * 100) : '-' }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="3" class="empty">Tidak ada pembayaran pada periode ini.</td></tr>
                    @endforelse
                    @if(count($byMethod))
                    <tr>
                        <td><b>Total</b></td>
                        <td class="r"><b>{{ $rp($revenue['total'] ?? $methodTotal) }}</b></td>
                        <td></td>
                    </tr>
                    @endif
                </table>
            </td>
            <td class="sp"></td>
            <td class="col">
                <table class="stat">
                    <tr><td class="l">Pendapatan periode ini</td><td class="v">{{ $rp($revenue['total'] ?? 0) }}</td></tr>
                    <tr><td class="l">Pendapatan {{ $prevLabel }}</td><td class="v">{{ $rp($revenue['prev'] ?? 0) }}</td></tr>
                    <tr><td class="l">Perubahan</td><td class="v" style="color:{{ $chgColor }};">{{ $change === null ? '-' : (((float) $change > 0 ? '▲ ' : ((float) $change < 0 ? '▼ ' : '')) . $pct(abs((float) $change))) }}</td></tr>
                </table>
            </td>
        </tr>
    </table>
</div>

{{-- Grafik harian --}}
@if(count($daily))
<div class="section">
    <h2>Pendapatan harian</h2>
    <table class="chart">
        <tr>
            @foreach($daily as $dRow)
            @php
                $amt = (float) ($dRow['amount'] ?? 0);
                $h = $dailyMax > 0 ? (int) round($amt / $dailyMax * $barMaxH) : 0;
                if ($amt > 0 && $h < 2) { $h = 2; }
            @endphp
            <td style="width:{{ $barCellW }}%; height:{{ $barMaxH }}px;">
                @if($h > 0)
                <div style="height:{{ $h }}px; background:{{ $tc }};"></div>
                @else
                <div style="height:1px; background:#e5e7eb;"></div>
                @endif
            </td>
            @endforeach
        </tr>
        <tr>
            @foreach($daily as $dRow)
            <td class="lbl">{{ $dt($dRow['date'] ?? null, count($daily) > 10 ? 'd' : 'd/m') }}</td>
            @endforeach
        </tr>
    </table>
    <div class="muted" style="font-size:8px; margin-top:3px;">
        Tertinggi: {{ $rp($dailyMax) }} per hari ·
        Rata-rata: {{ $rp(count($daily) ? array_sum(array_map(fn ($x) => (float) ($x['amount'] ?? 0), $daily)) / count($daily) : 0) }} per hari
    </div>
</div>
@endif

{{-- Tagihan --}}
<div class="section">
    <h2>Tagihan</h2>
    <table class="stat">
        <tr><td class="l">Tagihan terbit</td><td class="v">{{ $num($invoices['issued_count'] ?? 0) }} tagihan · {{ $rp($invoices['issued_amount'] ?? 0) }}</td></tr>
        <tr><td class="l">Tagihan terbayar</td><td class="v">{{ $num($invoices['paid_count'] ?? 0) }} tagihan · {{ $rp($invoices['paid_amount'] ?? 0) }}</td></tr>
        <tr><td class="l">Tingkat koleksi</td><td class="v">{{ $pct($invoices['collection_rate'] ?? null) }}</td></tr>
    </table>
</div>

{{-- Tunggakan --}}
<div class="section">
    <h2>Tunggakan</h2>
    <p style="margin:0 0 5px;">Total tunggakan <b>{{ $rp($arrears['total_amount'] ?? 0) }}</b> dari <b>{{ $num($arrears['customer_count'] ?? 0) }}</b> pelanggan.</p>
    <table class="two">
        <tr>
            <td class="col">
                <table class="grid" style="width:100%;">
                    <tr><th>Umur tunggakan</th><th class="r">Tagihan</th><th class="r">Jumlah</th><th style="width:60px;"></th></tr>
                    @forelse($aging as $a)
                    @php $aw = $agingMax > 0 ? (int) round((float) ($a['amount'] ?? 0) / $agingMax * 100) : 0; @endphp
                    <tr>
                        <td>{{ $a['label'] ?? '-' }}</td>
                        <td class="r">{{ $num($a['count'] ?? 0) }}</td>
                        <td class="r">{{ $rp($a['amount'] ?? 0) }}</td>
                        <td>@if($aw > 0)<div class="bar-h" style="width:{{ max($aw, 2) }}%; background:#dc2626;"></div>@endif</td>
                    </tr>
                    @empty
                    <tr><td colspan="4" class="empty">Tidak ada tunggakan.</td></tr>
                    @endforelse
                </table>
            </td>
            <td class="sp"></td>
            <td class="col">
                <table class="grid" style="width:100%;">
                    <tr><th>Penunggak terbesar</th><th class="c">Inv</th><th class="r">Jumlah</th></tr>
                    @forelse(array_slice($topArrears, 0, 10) as $t)
                    <tr>
                        <td>{{ $t['name'] ?? '-' }}@if(!empty($t['code']))<br><span class="muted" style="font-size:7.5px;">{{ $t['code'] }}</span>@endif</td>
                        <td class="c">{{ $num($t['invoices'] ?? 0) }}</td>
                        <td class="r">{{ $rp($t['amount'] ?? 0) }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="3" class="empty">Tidak ada penunggak.</td></tr>
                    @endforelse
                </table>
            </td>
        </tr>
    </table>
</div>

{{-- Pelanggan --}}
<div class="section">
    <h2>Pelanggan</h2>
    <table class="stat" style="margin-bottom:6px;">
        <tr>
            <td class="l" style="width:25%;">Aktif: <b>{{ $num($customers['active'] ?? 0) }}</b></td>
            <td class="l" style="width:25%;">Baru: <b class="ok">+{{ $num($customers['new'] ?? 0) }}</b></td>
            <td class="l" style="width:25%;">Berhenti: <b class="bad">-{{ $num($customers['stopped'] ?? 0) }}</b></td>
            <td class="l" style="width:25%;">Isolir: <b>{{ $num($customers['isolir'] ?? 0) }}</b></td>
        </tr>
    </table>
</div>
<table class="two">
    <tr>
        <td class="col">
            <table class="grid" style="width:100%;">
                <tr><th>Pelanggan baru</th><th>Paket</th><th style="width:55px;">Tanggal</th></tr>
                @forelse(array_slice($newList, 0, $listLimit) as $c)
                <tr><td>{{ $c['name'] ?? '-' }}</td><td>{{ $c['package'] ?? '-' }}</td><td>{{ $dt($c['date'] ?? null) }}</td></tr>
                @empty
                <tr><td colspan="3" class="empty">Tidak ada pelanggan baru.</td></tr>
                @endforelse
                @if(count($newList) > $listLimit)
                <tr><td colspan="3" class="muted">… dan {{ count($newList) - $listLimit }} lainnya</td></tr>
                @endif
            </table>
        </td>
        <td class="sp"></td>
        <td class="col">
            <table class="grid" style="width:100%;">
                <tr><th>Pelanggan berhenti</th><th>Paket</th><th style="width:55px;">Tanggal</th></tr>
                @forelse(array_slice($stoppedList, 0, $listLimit) as $c)
                <tr><td>{{ $c['name'] ?? '-' }}</td><td>{{ $c['package'] ?? '-' }}</td><td>{{ $dt($c['date'] ?? null) }}</td></tr>
                @empty
                <tr><td colspan="3" class="empty">Tidak ada pelanggan berhenti.</td></tr>
                @endforelse
                @if(count($stoppedList) > $listLimit)
                <tr><td colspan="3" class="muted">… dan {{ count($stoppedList) - $listLimit }} lainnya</td></tr>
                @endif
            </table>
        </td>
    </tr>
</table>

{{-- Tiket --}}
<div class="section">
    <h2>Tiket</h2>
    <table class="two">
        <tr>
            <td class="col">
                <table class="stat">
                    <tr><td class="l">Tiket dibuka</td><td class="v">{{ $num($tickets['opened'] ?? 0) }}</td></tr>
                    <tr><td class="l">Tiket selesai</td><td class="v">{{ $num($tickets['closed'] ?? 0) }}</td></tr>
                    <tr><td class="l">Masih terbuka saat ini</td><td class="v">{{ $num($tickets['open_now'] ?? 0) }}</td></tr>
                    <tr><td class="l">Rata-rata waktu penyelesaian</td><td class="v">{{ isset($tickets['avg_resolution_hours']) && $tickets['avg_resolution_hours'] !== null ? number_format((float) $tickets['avg_resolution_hours'], 1, ',', '.') . ' jam' : '-' }}</td></tr>
                </table>
            </td>
            <td class="sp"></td>
            <td class="col">
                <table class="grid" style="width:100%;">
                    <tr><th>Jenis tiket</th><th class="r">Jumlah</th></tr>
                    @forelse($byType as $bt)
                    <tr><td>{{ $bt['label'] ?? '-' }}</td><td class="r">{{ $num($bt['count'] ?? 0) }}</td></tr>
                    @empty
                    <tr><td colspan="2" class="empty">Tidak ada tiket.</td></tr>
                    @endforelse
                </table>
            </td>
        </tr>
    </table>
</div>

{{-- Insiden --}}
<div class="section">
    <h2>Insiden gangguan massal</h2>
    @if(count($incList))
    <table class="grid" style="width:100%;">
        <tr><th>Insiden</th><th style="width:90px;">Mulai</th><th class="r" style="width:70px;">Durasi</th><th style="width:120px;">Area</th></tr>
        @foreach(array_slice($incList, 0, $listLimit) as $inc)
        @php
            $dm = $inc['duration_minutes'] ?? null;
            $durTxt = $dm === null ? 'Berlangsung' : (((int) $dm >= 60) ? intdiv((int) $dm, 60) . ' j ' . ((int) $dm % 60) . ' m' : (int) $dm . ' m');
        @endphp
        <tr>
            <td>{{ $inc['title'] ?? '-' }}</td>
            <td>{{ $dt($inc['started_at'] ?? null, 'd/m/Y H:i') }}</td>
            <td class="r">{{ $durTxt }}</td>
            <td>{{ $inc['area'] ?? '-' }}</td>
        </tr>
        @endforeach
        @if(count($incList) > $listLimit)
        <tr><td colspan="4" class="muted">… dan {{ count($incList) - $listLimit }} insiden lainnya</td></tr>
        @endif
    </table>
    @else
    <p class="empty">{{ (int) ($incidents['count'] ?? 0) > 0 ? $num($incidents['count']) . ' insiden tercatat.' : 'Tidak ada insiden pada periode ini.' }}</p>
    @endif
</div>

{{-- RETENSI: pelanggan berisiko tinggi (snapshot skor churn) --}}
@if(is_array($churn))
<div class="section">
    <h2>Pelanggan berisiko tinggi</h2>
    <p class="muted" style="margin:0 0 4px;">{{ $num($churn['count'] ?? 0) }} pelanggan aktif berisiko tinggi berhenti berlangganan (saat laporan dibuat).</p>
    @if(!empty($churn['top']))
    <table class="grid" style="width:100%;">
        <tr><th>Pelanggan</th><th class="r" style="width:45px;">Skor</th><th>Alasan utama</th></tr>
        @foreach(array_slice((array) $churn['top'], 0, 10) as $ch)
        <tr><td>{{ $ch['name'] ?? '-' }}</td><td class="r">{{ (int) ($ch['score'] ?? 0) }}</td><td>{{ $ch['reason'] ?? '-' }}</td></tr>
        @endforeach
    </table>
    @else
    <p class="empty">Tidak ada pelanggan berisiko tinggi.</p>
    @endif
</div>
@endif

{{-- Jaringan --}}
@if(is_array($network))
<div class="section">
    <h2>Kondisi jaringan (saat laporan dibuat)</h2>
    <table class="stat">
        <tr>
            <td class="l" style="width:25%;">Online: <b class="ok">{{ $num($network['online'] ?? 0) }}</b></td>
            <td class="l" style="width:25%;">Offline: <b class="bad">{{ $num($network['offline'] ?? 0) }}</b></td>
            <td class="l" style="width:25%;">Tidak diketahui: <b>{{ $num($network['unknown'] ?? 0) }}</b></td>
            <td class="l" style="width:25%;">ODP dicurigai: <b>{{ $num($network['suspect_odps'] ?? 0) }}</b></td>
        </tr>
    </table>
</div>
@endif

<p class="muted" style="font-size:7.5px; margin-top:14px;">Laporan ini dibuat otomatis oleh sistem billing {{ $companyName }}. Angka pendapatan berdasarkan pembayaran yang tercatat pada periode {{ $periodLabel }}.</p>

</body>
</html>
