<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Surat Pengajuan Pencairan #{{ $withdrawal->id }}</title>
<style>
    * { margin: 0; padding: 0; box-sizing: border-box; }
    body { font-family: 'Times New Roman', serif; font-size: 12pt; color: #111; background: #fff; }
    .page { max-width: 210mm; margin: 0 auto; padding: 20mm 25mm; }

    .kop { display: flex; align-items: center; gap: 16px; border-bottom: 3px solid #111; padding-bottom: 10px; margin-bottom: 20px; }
    .kop img { height: 70px; width: 70px; object-fit: contain; }
    .kop-text h1 { font-size: 16pt; font-weight: bold; text-transform: uppercase; }
    .kop-text p  { font-size: 10pt; color: #444; line-height: 1.5; }

    h2 { text-align: center; font-size: 14pt; font-weight: bold; text-transform: uppercase; margin-bottom: 4px; }
    .underline-title { border-bottom: 2px solid #111; width: 60%; margin: 0 auto 20px; }

    .ref-block { text-align: right; font-size: 10pt; margin-bottom: 16px; }

    table.info { width: 100%; border-collapse: collapse; margin-bottom: 20px; font-size: 11pt; }
    table.info td { padding: 3px 6px; vertical-align: top; }
    table.info td:first-child { width: 40%; font-weight: normal; color: #333; }
    table.info td:nth-child(2) { width: 4%; text-align: center; }

    .nominal-box { border: 1.5px solid #111; border-radius: 4px; padding: 12px 16px; margin-bottom: 20px; }
    .nominal-box .label { font-size: 10pt; color: #555; margin-bottom: 4px; }
    .nominal-box .amount { font-size: 18pt; font-weight: bold; }
    .nominal-box .terbilang { font-size: 10pt; font-style: italic; color: #333; margin-top: 4px; }
    .nominal-box .net { font-size: 10pt; color: #555; margin-top: 4px; border-top: 1px dashed #aaa; padding-top: 6px; }

    .body-text { font-size: 11pt; line-height: 1.7; margin-bottom: 16px; text-align: justify; }

    .sign-area { display: flex; justify-content: space-between; margin-top: 40px; }
    .sign-block { text-align: center; width: 45%; }
    .sign-block .sign-label { font-size: 10pt; margin-bottom: 60px; }
    .sign-block .sign-name { font-weight: bold; border-top: 1px solid #111; padding-top: 4px; display: inline-block; min-width: 160px; }

    .footer { margin-top: 30px; border-top: 1px solid #ccc; padding-top: 8px; text-align: center; font-size: 9pt; color: #777; }

    @media print {
        body { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        .no-print { display: none !important; }
    }
</style>
</head>
<body>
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
@endphp

<div class="page">

    {{-- Tombol cetak (hanya di layar) --}}
    <div class="no-print" style="text-align:right;margin-bottom:16px;display:flex;gap:8px;justify-content:flex-end">
        <a href="{{ route('reseller.saldo.surat.pdf', $withdrawal) }}"
           style="padding:8px 18px;background:#16a34a;color:#fff;border:none;border-radius:8px;font-size:13px;cursor:pointer;font-family:sans-serif;text-decoration:none">
            <i class="fas fa-file-pdf" style="margin-right:6px"></i>Download PDF
        </a>
        <button onclick="window.print()"
                style="padding:8px 18px;background:#1d4ed8;color:#fff;border:none;border-radius:8px;font-size:13px;cursor:pointer;font-family:sans-serif">
            <i class="fas fa-print" style="margin-right:6px"></i>Cetak
        </button>
        <a href="{{ route('reseller.saldo') }}"
           style="padding:8px 18px;background:#e5e7eb;color:#374151;border:none;border-radius:8px;font-size:13px;cursor:pointer;font-family:sans-serif;text-decoration:none">
            Kembali
        </a>
    </div>

    {{-- Kop Surat --}}
    <div class="kop">
        @if($companyLogo)
        <img src="{{ storage_url($companyLogo) }}" alt="Logo">
        @endif
        <div class="kop-text">
            <h1>{{ $companyName }}</h1>
            <p>{{ $companyAddress }}{{ $companyPhone ? ' · Telp: ' . $companyPhone : '' }}</p>
        </div>
    </div>

    {{-- Judul --}}
    <h2>Surat Pengajuan Pencairan Dana</h2>
    <div class="underline-title"></div>

    <div class="ref-block">
        No. Surat : {{ $noSurat }}<br>
        Tanggal   : {{ $tgl }}
    </div>

    <p class="body-text">
        Yang bertanda tangan di bawah ini:
    </p>

    <table class="info">
        <tr><td>Nama Reseller</td><td>:</td><td><strong>{{ $r->name }}</strong></td></tr>
        <tr><td>Nama Pemilik</td><td>:</td><td>{{ $r->owner_name ?: '—' }}</td></tr>
        <tr><td>NIK</td><td>:</td><td>{{ $r->nik ?: '—' }}</td></tr>
        <tr><td>Alamat</td><td>:</td><td>{{ $r->address ?: '—' }}</td></tr>
        <tr><td>Nomor Rekening</td><td>:</td><td>{{ $r->bank_account ?: '—' }}</td></tr>
        <tr><td>WhatsApp</td><td>:</td><td>{{ $r->whatsapp ?: $r->phone ?: '—' }}</td></tr>
    </table>

    <p class="body-text">
        Dengan ini mengajukan permohonan pencairan dana saldo komisi kepada <strong>{{ $companyName }}</strong> dengan rincian sebagai berikut:
    </p>

    <div class="nominal-box">
        <div class="label">Nominal Diajukan</div>
        <div class="amount">Rp {{ number_format($withdrawal->amount, 0, ',', '.') }}</div>
        <div class="net">
            Potongan PPH 21 ({{ $pphPct }}%)&nbsp;: <strong>Rp {{ number_format($pphAmount, 0, ',', '.') }}</strong><br>
            Diterima bersih&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;: <strong>Rp {{ number_format($netAmount, 0, ',', '.') }}</strong>
        </div>
        @if($withdrawal->notes)
        <div class="net">Catatan: {{ $withdrawal->notes }}</div>
        @endif
    </div>

    <p class="body-text">
        Demikian surat pengajuan ini kami buat dengan sebenarnya dan mohon dapat diproses sesuai prosedur yang berlaku. Atas perhatian dan kerjasamanya kami ucapkan terima kasih.
    </p>

    <div class="sign-area" style="justify-content:flex-end">
        <div class="sign-block">
            <div class="sign-label">{{ $tgl }},<br>Yang Mengajukan</div>
            <div class="sign-name">{{ $r->owner_name ?: $r->name }}</div>
            <div style="font-size:10pt;margin-top:4px;color:#555;">Reseller</div>
        </div>
    </div>

    <div class="footer">
        Dokumen ini dicetak secara otomatis oleh sistem · {{ $companyName }}
    </div>
</div>
</body>
</html>
