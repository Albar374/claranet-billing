<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>Kontrak {{ $contract->number }}</title>
@php
    $tc = setting('invoice_theme_color', '#1e40af');
    $customer = $contract->customer;
@endphp
<style>
    @page { margin: 28px 34px 40px; }
    * { box-sizing: border-box; }
    body { font-family: 'DejaVu Sans', Arial, sans-serif; font-size: 10.5px; color: #222; line-height: 1.5; }
    .header { border-bottom: 2px solid {{ $tc }}; padding-bottom: 8px; margin-bottom: 14px; }
    .header table { width: 100%; border-collapse: collapse; }
    .company { font-size: 15px; font-weight: bold; color: {{ $tc }}; }
    .addr { font-size: 9px; color: #666; }
    .num { text-align: right; font-size: 9.5px; color: #444; }
    .doc h2 { font-size: 13px; text-align: center; margin: 4px 0 8px; }
    .doc h3 { font-size: 11px; margin: 12px 0 4px; }
    .doc p { margin: 0 0 7px; }
    .sign { margin-top: 22px; width: 100%; border-collapse: collapse; page-break-inside: avoid; }
    .sign td { width: 50%; vertical-align: top; text-align: center; padding: 4px; }
    .sigimg { height: 80px; max-width: 220px; }
    .sigspace { height: 80px; }
    .meta { margin-top: 18px; border: 1px solid #ddd; border-radius: 4px; padding: 8px 10px; background: #f8f9fb; page-break-inside: avoid; }
    .meta table { width: 100%; border-collapse: collapse; font-size: 9px; }
    .meta td { padding: 2px 4px; vertical-align: top; }
    .meta td.l { width: 130px; color: #666; }
    .mono { font-family: 'DejaVu Sans Mono', monospace; font-size: 8.5px; word-wrap: break-word; }
    .footer { position: fixed; bottom: -24px; left: 0; right: 0; font-size: 8px; color: #999; text-align: center; }
</style>
</head>
<body>
<div class="footer">{{ $contract->number }} · Dokumen ditandatangani secara elektronik · Kode verifikasi: {{ $contract->document_hash }}</div>

<div class="header">
    <table>
        <tr>
            @if($logoSrc)
            <td style="width:52px;"><img src="{{ $logoSrc }}" style="height:44px;max-width:52px;"></td>
            @endif
            <td>
                <div class="company">{{ $companyName }}</div>
                @if($companyAddr)<div class="addr">{{ $companyAddr }}</div>@endif
            </td>
            <td class="num">
                <b>PERJANJIAN BERLANGGANAN</b><br>
                No. {{ $contract->number }}
            </td>
        </tr>
    </table>
</div>

<div class="doc">{!! $contract->body_snapshot !!}</div>

<table class="sign">
    <tr>
        <td>
            {{ $companyName }}<br>
            <div class="sigspace"></div>
            <b>Penyedia Layanan</b>
        </td>
        <td>
            Pelanggan<br>
            @if($signatureSrc)
            <img src="{{ $signatureSrc }}" class="sigimg">
            @else
            <div class="sigspace"></div>
            @endif
            <br><b>{{ $contract->signer_name ?: $contract->customerName() }}</b>
        </td>
    </tr>
</table>

<div class="meta">
    <b style="font-size:9.5px;">Bukti Tanda Tangan Elektronik</b>
    <table>
        <tr><td class="l">Nomor Kontrak</td><td>{{ $contract->number }}</td></tr>
        <tr><td class="l">Pelanggan</td><td>{{ $contract->customerName() }} ({{ $contract->customerCode() }})</td></tr>
        <tr><td class="l">Ditandatangani oleh</td><td>{{ $contract->signer_name ?? '-' }}</td></tr>
        <tr><td class="l">Tanggal &amp; Waktu</td><td>{{ $contract->signed_at?->format('d/m/Y H:i:s') ?? '-' }} ({{ config('app.timezone') }})</td></tr>
        <tr><td class="l">Alamat IP</td><td>{{ $contract->signed_ip ?? '-' }}</td></tr>
        <tr><td class="l">Perangkat</td><td>{{ \Illuminate\Support\Str::limit((string) $contract->signed_user_agent, 160) ?: '-' }}</td></tr>
        <tr><td class="l">Hash Dokumen (SHA-256)</td><td class="mono">{{ $contract->document_hash ?? '-' }}</td></tr>
    </table>
</div>
</body>
</html>
