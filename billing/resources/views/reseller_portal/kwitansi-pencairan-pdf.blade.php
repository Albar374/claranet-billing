<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>Kwitansi Pencairan #{{ $withdrawal->id }}</title>
@php
    $companyName    = 'PT. Pandawa Global Telamatika';
    $companyAddress = setting('company_address', '');
    $companyPhone   = setting('company_phone', '');
    $companyLogo    = setting('company_logo');
    $pphPct         = 2.5;
    $pphAmount      = round($withdrawal->amount * $pphPct / 100);
    $netAmount      = $withdrawal->amount - $pphAmount;
    $tglApprove     = $withdrawal->approved_at
                        ? \Carbon\Carbon::parse($withdrawal->approved_at)->translatedFormat('d F Y')
                        : $withdrawal->updated_at->translatedFormat('d F Y');
    $noKwitansi     = 'KWT/' . str_pad($withdrawal->id, 4, '0', STR_PAD_LEFT) . '/' . ($withdrawal->approved_at ? \Carbon\Carbon::parse($withdrawal->approved_at)->format('m/Y') : $withdrawal->updated_at->format('m/Y'));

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

/* Border kwitansi */
.kwitansi { border: 2pt solid #111; border-radius: 3pt; padding: 18pt 22pt; }

/* Kop */
.kop { display: table; width: 100%; border-bottom: 2pt solid #111; padding-bottom: 10pt; margin-bottom: 12pt; }
.kop-logo { display: table-cell; vertical-align: middle; width: 68pt; }
.kop-logo img { width: 56pt; height: 56pt; object-fit: contain; }
.kop-text { display: table-cell; vertical-align: middle; padding-left: 10pt; }
.kop-text h1 { font-size: 14pt; font-weight: bold; text-transform: uppercase; }
.kop-text p  { font-size: 9pt; color: #444; line-height: 1.5; margin-top: 2pt; }

/* No kwitansi */
.no-kwit { font-size: 9.5pt; color: #555; margin-bottom: 6pt; }

/* Judul */
h2 { text-align: center; font-size: 17pt; font-weight: bold; text-transform: uppercase; letter-spacing: 2pt; margin: 8pt 0 3pt; }
.sub-title { text-align: center; font-size: 9.5pt; color: #555; margin-bottom: 14pt; }

/* Nominal box */
.nominal-box { border: 2pt solid #111; border-radius: 3pt; text-align: center; padding: 10pt 14pt; margin-bottom: 14pt; }
.nb-label  { font-size: 9pt; color: #555; margin-bottom: 4pt; }
.nb-amount { font-size: 20pt; font-weight: bold; }
.nb-net    { font-size: 10pt; color: #444; border-top: 1pt dashed #aaa; margin-top: 8pt; padding-top: 7pt; line-height: 1.7; }

/* Info tabel */
table.info { width: 100%; border-collapse: collapse; margin-bottom: 14pt; font-size: 10.5pt; }
table.info td { padding: 2.5pt 5pt; vertical-align: top; }
table.info td.label { width: 40%; color: #333; }
table.info td.sep   { width: 4%; text-align: center; }

/* Tanda tangan */
.sign-table { width: 100%; margin-top: 26pt; border-top: 1pt dashed #aaa; padding-top: 14pt; }
.sign-table td { width: 33.3%; vertical-align: top; text-align: center; font-size: 10pt; }
.sign-label { margin-bottom: 50pt; line-height: 1.6; }
.sign-name  { border-top: 1pt solid #111; padding-top: 3pt; font-weight: bold; display: inline-block; min-width: 120pt; font-size: 10.5pt; }
.sign-role  { font-size: 9.5pt; color: #555; margin-top: 2pt; }
.sign-mid   { vertical-align: middle; font-size: 10pt; color: #555; }

/* Footer */
.footer { margin-top: 18pt; text-align: center; font-size: 8.5pt; color: #888; }
</style>
</head>
<body>
<div class="page">
<div class="kwitansi">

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

    <p class="no-kwit">No. Kwitansi : <strong>{{ $noKwitansi }}</strong></p>

    <h2>Kwitansi</h2>
    <div class="sub-title">Bukti Pencairan Dana Komisi Reseller</div>

    <div class="nominal-box">
        <div class="nb-label">Jumlah Pencairan</div>
        <div class="nb-amount">Rp {{ number_format($withdrawal->amount, 0, ',', '.') }}</div>
        <div class="nb-net">
            Potongan PPH 21 ({{ $pphPct }}%) : <strong>Rp {{ number_format($pphAmount, 0, ',', '.') }}</strong>
            &nbsp;&nbsp;|&nbsp;&nbsp;
            Diterima bersih : <strong>Rp {{ number_format($netAmount, 0, ',', '.') }}</strong>
        </div>
    </div>

    <table class="info">
        <tr><td class="label">Nama Reseller</td><td class="sep">:</td><td><strong>{{ $r->name }}</strong></td></tr>
        <tr><td class="label">Nama Pemilik</td><td class="sep">:</td><td>{{ $r->owner_name ?: '—' }}</td></tr>
        <tr><td class="label">NIK</td><td class="sep">:</td><td>{{ $r->nik ?: '—' }}</td></tr>
        <tr><td class="label">Nomor Rekening</td><td class="sep">:</td><td>{{ $r->bank_account ?: '—' }}</td></tr>
        <tr><td class="label">Tanggal Pencairan</td><td class="sep">:</td><td>{{ $tglApprove }}</td></tr>
        @if($withdrawal->notes)
        <tr><td class="label">Keterangan</td><td class="sep">:</td><td>{{ $withdrawal->notes }}</td></tr>
        @endif
    </table>

    <table class="sign-table">
        <tr>
            <td>
                <div class="sign-label">Menyetujui,<br><strong>{{ $companyName }}</strong></div>
                <div class="sign-name">&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;</div>
                <div class="sign-role">Pimpinan</div>
            </td>
            <td class="sign-mid">Diterima dengan baik oleh:</td>
            <td>
                <div class="sign-label">{{ $tglApprove }},<br>Penerima Dana</div>
                <div class="sign-name">{{ $r->owner_name ?: $r->name }}</div>
                <div class="sign-role">Reseller</div>
            </td>
        </tr>
    </table>

</div>
<div class="footer">Dokumen ini digenerate secara otomatis oleh sistem &middot; {{ $companyName }}</div>
</div>
</body>
</html>
