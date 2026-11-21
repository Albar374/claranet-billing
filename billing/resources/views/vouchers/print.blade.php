<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Cetak Voucher ({{ $vouchers->count() }})</title>
@php
    $rp = fn ($n) => 'Rp ' . number_format((float) $n, 0, ',', '.');
@endphp
<style>
    * { box-sizing: border-box; }
    body { margin: 0; font-family: Arial, Helvetica, sans-serif; color: #111; background: #f3f4f6; }
    .toolbar { position: sticky; top: 0; background: #1f2937; color: #fff; padding: 8px 12px; display: flex; gap: 8px; align-items: center; flex-wrap: wrap; font-size: 13px; z-index: 5; }
    .toolbar a, .toolbar button { color: #fff; background: #374151; border: 0; padding: 6px 10px; border-radius: 6px; text-decoration: none; cursor: pointer; font-size: 13px; }
    .toolbar .on { background: #2563eb; }
    .sheet { margin: 12px auto; background: #fff; }
    /* ── A4 grid ── */
    .a4 .sheet { width: 210mm; padding: 6mm; display: grid; grid-template-columns: repeat({{ $perRow }}, 1fr); gap: 2.5mm; }
    .a4 .card { border: 1px dashed #9ca3af; border-radius: 3mm; padding: 2.2mm; break-inside: avoid; page-break-inside: avoid; display: flex; gap: 2mm; align-items: center; min-height: 27mm; position: relative; overflow: hidden; }
    .a4 .card .bar { position: absolute; left: 0; top: 0; bottom: 0; width: 1.6mm; }
    .a4 .card .body { flex: 1; min-width: 0; padding-left: 1.4mm; }
    .a4 .isp { font-size: 7.5pt; font-weight: bold; text-transform: uppercase; color: #374151; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .a4 .pname { font-size: 7pt; color: #6b7280; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .a4 .code { font-family: 'Courier New', monospace; font-weight: bold; font-size: 12.5pt; letter-spacing: .5px; margin: 1mm 0; word-break: break-all; }
    .a4 .up { font-family: 'Courier New', monospace; font-size: 8pt; line-height: 1.35; margin: 1mm 0; }
    .a4 .meta { font-size: 6.8pt; color: #374151; }
    .a4 .price { font-weight: bold; font-size: 9pt; }
    .a4 .qr img { width: 17mm; height: 17mm; display: block; }
    .a4 .num { position: absolute; right: 1.5mm; top: 1mm; font-size: 6pt; color: #9ca3af; }
    /* ── Thermal 58mm ── */
    .thermal .sheet { width: 58mm; padding: 2mm 3mm; }
    .thermal .card { text-align: center; padding: 2.5mm 0 3mm; border-bottom: 1px dashed #000; page-break-inside: avoid; break-inside: avoid; }
    .thermal .isp { font-size: 10pt; font-weight: bold; text-transform: uppercase; }
    .thermal .pname { font-size: 8.5pt; }
    .thermal .code { font-family: 'Courier New', monospace; font-weight: bold; font-size: 15pt; margin: 1.5mm 0; word-break: break-all; }
    .thermal .up { font-family: 'Courier New', monospace; font-size: 10pt; margin: 1.5mm 0; text-align: left; display: inline-block; }
    .thermal .meta { font-size: 8pt; }
    .thermal .price { font-weight: bold; font-size: 11pt; }
    .thermal .qr img { width: 26mm; height: 26mm; margin: 1.5mm auto 0; display: block; }
    .thermal .bar, .thermal .num { display: none; }
    @media print {
        body { background: #fff; }
        .toolbar { display: none; }
        .sheet { margin: 0; }
        @if($layout === 'thermal')
        @page { size: 58mm auto; margin: 0; }
        @else
        @page { size: A4 portrait; margin: 0; }
        @endif
    }
</style>
</head>
<body class="{{ $layout }}">
@php
    $q = request()->query();
    $link = fn (array $over) => request()->url() . '?' . http_build_query(array_merge($q, $over));
@endphp
<div class="toolbar">
    <b>{{ $vouchers->count() }} voucher</b>
    <a href="{{ $link(['layout' => 'a4']) }}" class="{{ $layout === 'a4' ? 'on' : '' }}">A4 Grid</a>
    <a href="{{ $link(['layout' => 'thermal']) }}" class="{{ $layout === 'thermal' ? 'on' : '' }}">Thermal 58mm</a>
    @if($layout === 'a4')
        @foreach([3, 4, 5] as $c)<a href="{{ $link(['cols' => $c]) }}" class="{{ $perRow === $c ? 'on' : '' }}">{{ $c }} kolom</a>@endforeach
    @endif
    <a href="{{ $link(['qr' => $withQr ? 0 : 1]) }}">{{ $withQr ? 'Sembunyikan QR' : 'Tampilkan QR' }}</a>
    <a href="{{ $link(['price' => $showPrice ? 0 : 1]) }}">{{ $showPrice ? 'Sembunyikan harga' : 'Tampilkan harga' }}</a>
    <button onclick="window.print()" style="background:#16a34a">🖨 Cetak</button>
</div>
<div class="sheet">
    @foreach($vouchers as $i => $v)
    @php
        $p = $v->profile;
        $qr = null;
        if ($withQr && $p && ($url = \App\Support\Features\Voucher\VoucherService::loginUrl($p, $v))) {
            $qr = \App\Support\Features\Voucher\VoucherService::qrDataUri($url);
        }
        $price = (float) $v->price > 0 ? $v->price : $p?->price;
    @endphp
    <div class="card">
        <div class="bar" style="background: {{ $p?->color ?: '#2563eb' }}"></div>
        <span class="num">{{ $i + 1 }}</span>
        <div class="body">
            <div class="isp">{{ $ispName }}</div>
            <div class="pname">{{ $p?->name }}</div>
            @if($p && $p->user_mode === 'userpass')
                <div class="up">User: <b>{{ $v->username }}</b><br>Pass: <b>{{ $v->password }}</b></div>
            @else
                <div class="code">{{ $v->username }}</div>
            @endif
            <div class="meta">
                {{ $p?->durationLabel() }}@if($p?->quotaLabel()) · {{ $p->quotaLabel() }}@endif
                @if($p?->validityLabel()) · aktif {{ $p->validityLabel() }}@endif
            </div>
            @if($showPrice)<div class="price">{{ $rp($price) }}</div>@endif
        </div>
        @if($qr)<div class="qr"><img src="{{ $qr }}" alt="QR"></div>@endif
    </div>
    @endforeach
</div>
</body>
</html>
