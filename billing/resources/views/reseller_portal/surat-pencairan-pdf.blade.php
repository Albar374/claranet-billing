<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>Surat Pengajuan Pencairan #{{ $withdrawal->id }}</title>
@php
    $companyName    = 'PT. Pandawa Global Telamatika';
    $companyAddress = setting('company_address', '');
    $companyPhone   = setting('company_phone', '');
    $companyLogo    = setting('company_logo');
    $pphPct         = 2.5;
    $pphAmount      = round($withdrawal->amount * $pphPct / 100);
    $netAmount      = $withdrawal->amount - $pphAmount;
    $tgl            = $withdrawal->created_at->translatedFormat('d F Y');
    $noSurat        = 'WD/' . str_pad($withdrawal->id, 4, '0', STR_PAD_LEFT) . '/' . $withdrawal->created_at->format('m/Y');

    $logoSrc = null;
    if ($companyLogo) {
        $logoPath = \Storage::disk('public')->path($companyLogo);
        if (file_exists($logoPath)) {
            $mime    = mime_content_type($logoPath) ?: 'image/png';
            $logoSrc = 'data:' . $mime . ';base64,' . base64_encode(file_get_contents($logoPath));
        }
    }
@endphp
<style>
* { margin: 0; padding: 0; box-sizing: border-box; }
body { font-family: 'DejaVu Sans', Arial, sans-serif; font-size: 11pt; color: #111; background: #fff; }
.page { padding: 20mm 22mm; }

/* Kop */
.kop { display: table; width: 100%; border-bottom: 2.5pt solid #111; padding-bottom: 10pt; margin-bottom: 16pt; }
.kop-logo { display: table-cell; vertical-align: middle; width: 72pt; }
.kop-logo img { width: 60pt; height: 60pt; object-fit: contain; }
.kop-text { display: table-cell; vertical-align: middle; padding-left: 10pt; }
.kop-text h1 { font-size: 15pt; font-weight: bold; text-transform: uppercase; }
.kop-text p  { font-size: 9pt; color: #444; line-height: 1.5; margin-top: 2pt; }

/* Judul */
h2 { text-align: center; font-size: 13pt; font-weight: bold; text-transform: uppercase; margin-bottom: 3pt; }
.title-line { border-bottom: 1.5pt solid #111; width: 55%; margin: 0 auto 14pt; }

/* Nomor & tanggal */
.ref-table { width: 100%; margin-bottom: 12pt; }
.ref-table td { font-size: 10pt; }
.ref-table td:first-child { width: 70%; }
.ref-table td:last-child { text-align: right; color: #444; }

/* Info tabel */
table.info { width: 100%; border-collapse: collapse; margin-bottom: 14pt; font-size: 10.5pt; }
table.info td { padding: 2.5pt 5pt; vertical-align: top; }
table.info td.label { width: 40%; color: #333; }
table.info td.sep   { width: 4%; text-align: center; }

/* Nominal box */
.nominal-box { border: 1.5pt solid #111; border-radius: 3pt; padding: 10pt 14pt; margin-bottom: 14pt; }
.nominal-box .nb-label  { font-size: 9pt; color: #555; margin-bottom: 3pt; }
.nominal-box .nb-amount { font-size: 17pt; font-weight: bold; }
.nominal-box .nb-net    { font-size: 10pt; color: #444; border-top: 1pt dashed #aaa; margin-top: 8pt; padding-top: 7pt; line-height: 1.7; }
.nominal-box .nb-note   { font-size: 9.5pt; color: #555; border-top: 1pt dashed #ccc; margin-top: 6pt; padding-top: 5pt; }

/* Body text */
.body-text { font-size: 10.5pt; line-height: 1.7; margin-bottom: 12pt; text-align: justify; }

/* Tanda tangan */
.sign-table { width: 100%; margin-top: 32pt; }
.sign-table td { width: 50%; vertical-align: top; text-align: center; font-size: 10pt; }
.sign-label { margin-bottom: 52pt; }
.sign-name  { border-top: 1pt solid #111; padding-top: 3pt; font-weight: bold; display: inline-block; min-width: 130pt; font-size: 10.5pt; }
.sign-role  { font-size: 9.5pt; color: #555; margin-top: 2pt; }

/* Footer */
.footer { margin-top: 22pt; border-top: 1pt solid #ccc; padding-top: 7pt; text-align: center; font-size: 8.5pt; color: #888; }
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
            <p>{{ $companyAddress }}{{ $companyPhone ? ' &middot; Telp: ' . $companyPhone : '' }}</p>
        </div>
    </div>

    {{-- Judul --}}
    <h2>Surat Pengajuan Pencairan Dana</h2>
    <div class="title-line"></div>

    <table class="ref-table">
        <tr>
            <td></td>
            <td>No. Surat : <strong>{{ $noSurat }}</strong><br>Tanggal &nbsp;&nbsp;: {{ $tgl }}</td>
        </tr>
    </table>

    <p class="body-text">Yang bertanda tangan di bawah ini:</p>

    <table class="info">
        <tr><td class="label">Nama Reseller</td><td class="sep">:</td><td><strong>{{ $r->name }}</strong></td></tr>
        <tr><td class="label">Nama Pemilik</td><td class="sep">:</td><td>{{ $r->owner_name ?: '—' }}</td></tr>
        <tr><td class="label">NIK</td><td class="sep">:</td><td>{{ $r->nik ?: '—' }}</td></tr>
        <tr><td class="label">Alamat</td><td class="sep">:</td><td>{{ $r->address ?: '—' }}</td></tr>
        <tr><td class="label">Nomor Rekening</td><td class="sep">:</td><td>{{ $r->bank_account ?: '—' }}</td></tr>
        <tr><td class="label">WhatsApp</td><td class="sep">:</td><td>{{ $r->whatsapp ?: $r->phone ?: '—' }}</td></tr>
    </table>

    <p class="body-text">Dengan ini mengajukan permohonan pencairan dana saldo komisi kepada <strong>{{ $companyName }}</strong> dengan rincian sebagai berikut:</p>

    <div class="nominal-box">
        <div class="nb-label">Nominal Diajukan</div>
        <div class="nb-amount">Rp {{ number_format($withdrawal->amount, 0, ',', '.') }}</div>
        <div class="nb-net">
            Potongan PPH 21 ({{ $pphPct }}%) &nbsp;: <strong>Rp {{ number_format($pphAmount, 0, ',', '.') }}</strong><br>
            Diterima bersih &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;: <strong>Rp {{ number_format($netAmount, 0, ',', '.') }}</strong>
        </div>
        @if($withdrawal->notes)
        <div class="nb-note">Catatan: {{ $withdrawal->notes }}</div>
        @endif
    </div>

    <p class="body-text">Demikian surat pengajuan ini kami buat dengan sebenarnya dan mohon dapat diproses sesuai prosedur yang berlaku. Atas perhatian dan kerjasamanya kami ucapkan terima kasih.</p>

    <table class="sign-table">
        <tr>
            <td style="width:55%">&nbsp;</td>
            <td style="text-align:center">
                <div class="sign-label">{{ $tgl }},<br>Yang Mengajukan</div>
                <div class="sign-name">{{ $r->owner_name ?: $r->name }}</div>
                <div class="sign-role">Reseller</div>
            </td>
        </tr>
    </table>

    <div class="footer">Dokumen ini digenerate secara otomatis oleh sistem &middot; {{ $companyName }}</div>
</div>
</body>
</html>
