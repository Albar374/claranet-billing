<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>Berita Acara Pemasangan #{{ $ticket->ticket_number }}</title>
@php
    $p = $ticket->prospect;

    // Kop SURAT WAJIB: PT. Pandawa Global Telematika (sesuai permintaan)
    $companyName    = 'PT. PANDAWA GLOBAL TELEMATIKA';
    $companyAddress = setting('company_address', '');
    $companyPhone   = setting('company_phone', '');

    $logoSrc = null;
    $logoPath = setting('company_logo');
    if ($logoPath) {
        $abs = \Storage::disk('public')->path($logoPath);
        if (file_exists($abs)) {
            $mime    = mime_content_type($abs) ?: 'image/png';
            $logoSrc = 'data:' . $mime . ';base64,' . base64_encode(file_get_contents($abs));
        }
    }

    $noBerita = 'BA/PSG/' . str_pad($ticket->id, 4, '0', STR_PAD_LEFT) . '/' . $ticket->created_at->format('m/Y');
    $tglPsg   = ($ticket->closed_at ?? $ticket->resolved_at ?? $ticket->created_at)->translatedFormat('d F Y');
    $hari     = ($ticket->closed_at ?? $ticket->resolved_at ?? $ticket->created_at)->translatedFormat('l');

    $pkgLabel = $p?->package?->name ?: '—';
    $alamat   = $p?->installation_address ?: ($p?->address ?: '—');
    $pppoeU   = $p?->pppoe_username ?: '—';
    $ip       = $p?->ip_address ?: '—';
@endphp
<style>
@page { size: A4 portrait; margin: 0; }
* { margin: 0; padding: 0; box-sizing: border-box; }
body { font-family: 'DejaVu Sans', Arial, sans-serif; font-size: 9.5pt; color: #111; background: #fff; }
.page { padding: 14mm 16mm; width: 210mm; min-height: 297mm; }

/* Kop */
.kop { display: table; width: 100%; border-bottom: 2pt solid #111; padding-bottom: 6pt; margin-bottom: 10pt; }
.kop-logo { display: table-cell; vertical-align: middle; width: 60pt; }
.kop-logo img { width: 50pt; height: 50pt; object-fit: contain; }
.kop-text { display: table-cell; vertical-align: middle; padding-left: 8pt; }
.kop-text h1 { font-size: 13pt; font-weight: bold; text-transform: uppercase; letter-spacing: 0.3pt; }
.kop-text p  { font-size: 8.5pt; color: #444; line-height: 1.4; margin-top: 1pt; }

/* Judul */
h2 { text-align: center; font-size: 12pt; font-weight: bold; text-transform: uppercase; margin-bottom: 2pt; letter-spacing: 0.5pt; }
.title-line { border-bottom: 1pt solid #111; width: 55%; margin: 0 auto 8pt; }

.ref-table { width: 100%; margin-bottom: 6pt; font-size: 9pt; }
.ref-table td:last-child { text-align: right; color: #444; }

.opening { font-size: 9.5pt; line-height: 1.5; margin-bottom: 8pt; text-align: justify; }

.sec-title { font-size: 9.5pt; font-weight: bold; color: #111; margin-top: 6pt; margin-bottom: 4pt; padding-bottom: 2pt; border-bottom: 0.8pt solid #111; text-transform: uppercase; letter-spacing: 0.3pt; }

table.info { width: 100%; border-collapse: collapse; margin-bottom: 4pt; font-size: 9pt; }
table.info td { padding: 2pt 4pt; vertical-align: top; }
table.info td.label { width: 32%; color: #333; }
table.info td.sep   { width: 2%; }
table.info td.val   { color: #000; }

/* Kolom kosong (signal/upload/download) — diisi manual teknisi */
table.measure { width: 100%; border-collapse: collapse; margin-top: 4pt; font-size: 9pt; }
table.measure td { padding: 5pt 6pt; border: 0.8pt solid #555; vertical-align: middle; }
table.measure td.label { background: #f3f4f6; width: 38%; font-weight: bold; color: #333; }
table.measure td.value { min-height: 18pt; }

.closing { font-size: 9.5pt; line-height: 1.5; margin-top: 8pt; margin-bottom: 6pt; text-align: justify; }

/* Tanda tangan — 2 kolom (Teknisi + Pelanggan) */
.sign-table { width: 100%; margin-top: 16pt; }
.sign-table td { width: 50%; vertical-align: top; text-align: center; font-size: 9pt; padding: 0 18pt; }
.sign-label { margin-bottom: 48pt; }
.sign-name  { border-top: 0.8pt solid #111; padding-top: 3pt; font-weight: bold; display: inline-block; min-width: 130pt; font-size: 9.5pt; }
.sign-role  { font-size: 8.5pt; color: #555; margin-top: 2pt; }

.footer { margin-top: 10pt; border-top: 0.6pt solid #ccc; padding-top: 4pt; text-align: center; font-size: 8pt; color: #888; }
</style>
</head>
<body>
<div class="page">

    {{-- Kop --}}
    <div class="kop">
        @if($logoSrc)
        <div class="kop-logo"><img src="{{ $logoSrc }}" alt="Logo"></div>
        @endif
        <div class="kop-text">
            <h1>{{ $companyName }}</h1>
            <p>{{ $companyAddress }}{{ $companyPhone ? ' · Telp: ' . $companyPhone : '' }}</p>
        </div>
    </div>

    <h2>Berita Acara Pemasangan</h2>
    <div class="title-line"></div>

    <table class="ref-table">
        <tr>
            <td>Nomor: <strong>{{ $noBerita }}</strong></td>
            <td>Tanggal: {{ $tglPsg }}</td>
        </tr>
    </table>

    <p class="opening">
        Pada hari <strong>{{ $hari }}</strong>, tanggal <strong>{{ $tglPsg }}</strong>, telah dilaksanakan
        pemasangan layanan internet kepada pelanggan dengan rincian sebagai berikut:
    </p>

    <div class="sec-title">A. Data Pelanggan</div>
    <table class="info">
        <tr><td class="label">Nama Pelanggan</td><td class="sep">:</td><td class="val"><strong>{{ $p?->name ?? '—' }}</strong></td></tr>
        <tr><td class="label">NIK</td><td class="sep">:</td><td class="val">{{ $p?->id_card ?: '—' }}</td></tr>
        <tr><td class="label">No. WhatsApp</td><td class="sep">:</td><td class="val">{{ $p?->whatsapp ?: '—' }}</td></tr>
        <tr><td class="label">Alamat Pemasangan</td><td class="sep">:</td><td class="val">{{ $alamat }}</td></tr>
        <tr><td class="label">Paket Layanan</td><td class="sep">:</td><td class="val">{{ $pkgLabel }}</td></tr>
    </table>

    <div class="sec-title">B. Data Teknis</div>
    <table class="info">
        <tr><td class="label">Tipe Koneksi</td><td class="sep">:</td><td class="val">{{ strtoupper($p?->connection_type ?: 'PPPOE') }}</td></tr>
        <tr><td class="label">Username PPPoE</td><td class="sep">:</td><td class="val">{{ $pppoeU }}</td></tr>
        <tr><td class="label">IP Address</td><td class="sep">:</td><td class="val">{{ $ip }}</td></tr>
        <tr><td class="label">OLT / Port / ONT</td><td class="sep">:</td><td class="val">{{ $p?->oltDevice?->name ?: '—' }} / {{ $p?->olt_port ?: '—' }} / {{ $p?->olt_ont_id ?: '—' }}</td></tr>
        <tr><td class="label">ODP</td><td class="sep">:</td><td class="val">{{ $p?->odp?->name ?: '—' }}</td></tr>
        <tr><td class="label">Serial Modem</td><td class="sep">:</td><td class="val">{{ $p?->modem_sn ?: '—' }}</td></tr>
        <tr><td class="label">No. Tiket</td><td class="sep">:</td><td class="val">{{ $ticket->ticket_number }}</td></tr>
    </table>

    <div class="sec-title">C. Hasil Pengukuran (Diisi Teknisi)</div>
    <table class="measure">
        <tr>
            <td class="label">Hasil Download (Mbps)</td>
            <td class="value">&nbsp;</td>
        </tr>
        <tr>
            <td class="label">Hasil Upload (Mbps)</td>
            <td class="value">&nbsp;</td>
        </tr>
        <tr>
            <td class="label">Sinyal / Power FO (dBm)</td>
            <td class="value">&nbsp;</td>
        </tr>
    </table>

    <p class="closing">
        Pemasangan layanan internet telah dilaksanakan dengan baik dan layanan dinyatakan <strong>BERFUNGSI NORMAL</strong>.
        Pelanggan telah menerima dan menyetujui hasil pemasangan ini.
    </p>

    {{-- Tanda tangan: hanya Teknisi + Pelanggan (tanpa nama teknisi) --}}
    <table class="sign-table">
        <tr>
            <td>
                <div class="sign-label">Teknisi Pelaksana,</div>
                <div class="sign-name">(……………………………)</div>
                <div class="sign-role">Teknisi</div>
            </td>
            <td>
                <div class="sign-label">Pelanggan,</div>
                <div class="sign-name">{{ $p?->name ?? '(……………………………)' }}</div>
                <div class="sign-role">Penerima Layanan</div>
            </td>
        </tr>
    </table>

    <div class="footer">Dokumen ini diterbitkan secara elektronik oleh sistem billing {{ $companyName }}.</div>
</div>
</body>
</html>
