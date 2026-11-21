<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Kwitansi Pencairan #{{ $withdrawal->id }}</title>
<style>
    * { margin: 0; padding: 0; box-sizing: border-box; }
    body { font-family: 'Times New Roman', serif; font-size: 12pt; color: #111; background: #fff; }
    .page { max-width: 210mm; margin: 0 auto; padding: 20mm 25mm; }

    .kwitansi { border: 2px solid #111; border-radius: 4px; padding: 20px 24px; }

    .kop { display: flex; align-items: center; gap: 16px; border-bottom: 2px solid #111; padding-bottom: 10px; margin-bottom: 14px; }
    .kop img { height: 64px; width: 64px; object-fit: contain; }
    .kop-text h1 { font-size: 15pt; font-weight: bold; text-transform: uppercase; }
    .kop-text p  { font-size: 10pt; color: #444; line-height: 1.5; }

    .kwitansi-title { text-align: center; font-size: 18pt; font-weight: bold; text-transform: uppercase; letter-spacing: 3px; margin: 10px 0 4px; }
    .kwitansi-sub   { text-align: center; font-size: 10pt; color: #555; margin-bottom: 16px; }

    .amount-box { border: 2px solid #111; border-radius: 4px; text-align: center; padding: 12px; margin-bottom: 16px; }
    .amount-box .label { font-size: 10pt; color: #555; }
    .amount-box .amount { font-size: 24pt; font-weight: bold; margin: 4px 0; }
    .amount-box .net { font-size: 11pt; color: #444; border-top: 1px dashed #aaa; margin-top: 8px; padding-top: 8px; }

    table.info { width: 100%; border-collapse: collapse; margin-bottom: 16px; font-size: 11pt; }
    table.info td { padding: 3px 6px; vertical-align: top; }
    table.info td:first-child { width: 42%; color: #444; }
    table.info td:nth-child(2) { width: 4%; text-align: center; }

    .stamp-area { display: flex; justify-content: space-between; align-items: flex-end; margin-top: 24px; padding-top: 16px; border-top: 1px dashed #aaa; }
    .stamp-block { text-align: center; }
    .stamp-block .sign-label { font-size: 10pt; margin-bottom: 60px; }
    .stamp-block .sign-name { font-weight: bold; border-top: 1px solid #111; padding-top: 4px; display: inline-block; min-width: 150px; font-size: 11pt; }

    .no-surat { font-size: 10pt; color: #555; margin-bottom: 6px; }

    .footer { margin-top: 20px; text-align: center; font-size: 9pt; color: #888; }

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
    $tglApprove     = $withdrawal->approved_at
                        ? \Carbon\Carbon::parse($withdrawal->approved_at)->translatedFormat('d F Y')
                        : $withdrawal->updated_at->translatedFormat('d F Y');
    $noKwitansi     = 'KWT/' . str_pad($withdrawal->id, 4, '0', STR_PAD_LEFT) . '/' . ($withdrawal->approved_at ? \Carbon\Carbon::parse($withdrawal->approved_at)->format('m/Y') : $withdrawal->updated_at->format('m/Y'));
@endphp

<div class="page">

    {{-- Tombol cetak (hanya di layar) --}}
    <div class="no-print" style="text-align:right;margin-bottom:16px;display:flex;gap:8px;justify-content:flex-end">
        @auth
        @if(request()->routeIs('reseller.*'))
        <a href="{{ route('reseller.saldo.kwitansi.pdf', $withdrawal) }}"
           style="padding:8px 18px;background:#16a34a;color:#fff;border:none;border-radius:8px;font-size:13px;cursor:pointer;font-family:sans-serif;text-decoration:none">
            <i class="fas fa-file-pdf" style="margin-right:6px"></i>Download PDF
        </a>
        @else
        <a href="{{ route('kemitraan.reseller.withdrawal.kwitansi.pdf', [$r, $withdrawal]) }}"
           style="padding:8px 18px;background:#16a34a;color:#fff;border:none;border-radius:8px;font-size:13px;cursor:pointer;font-family:sans-serif;text-decoration:none">
            <i class="fas fa-file-pdf" style="margin-right:6px"></i>Download PDF
        </a>
        @endif
        @endauth
        <button onclick="window.print()"
                style="padding:8px 18px;background:#1d4ed8;color:#fff;border:none;border-radius:8px;font-size:13px;cursor:pointer;font-family:sans-serif">
            <i class="fas fa-print" style="margin-right:6px"></i>Cetak
        </button>
        @auth
        @if(request()->routeIs('reseller.*'))
        <a href="{{ route('reseller.saldo') }}"
           style="padding:8px 18px;background:#e5e7eb;color:#374151;border:none;border-radius:8px;font-size:13px;cursor:pointer;font-family:sans-serif;text-decoration:none">
            Kembali
        </a>
        @else
        <a href="{{ route('kemitraan.reseller.show', $r) }}"
           style="padding:8px 18px;background:#e5e7eb;color:#374151;border:none;border-radius:8px;font-size:13px;cursor:pointer;font-family:sans-serif;text-decoration:none">
            Kembali
        </a>
        @endif
        @endauth
    </div>

    <div class="kwitansi">
        {{-- Kop --}}
        <div class="kop">
            @if($companyLogo)
            <img src="{{ storage_url($companyLogo) }}" alt="Logo">
            @endif
            <div class="kop-text">
                <h1>{{ $companyName }}</h1>
                <p>{{ $companyAddress }}{{ $companyPhone ? ' · Telp: ' . $companyPhone : '' }}</p>
            </div>
        </div>

        <p class="no-surat">No. Kwitansi : <strong>{{ $noKwitansi }}</strong></p>

        <div class="kwitansi-title">Kwitansi</div>
        <div class="kwitansi-sub">Bukti Pencairan Dana Komisi Reseller</div>

        <div class="amount-box">
            <div class="label">Jumlah Pencairan</div>
            <div class="amount">Rp {{ number_format($withdrawal->amount, 0, ',', '.') }}</div>
            <div class="net">
                Potongan PPH 21 ({{ $pphPct }}%) : <strong>Rp {{ number_format($pphAmount, 0, ',', '.') }}</strong>
                &nbsp;&nbsp;|&nbsp;&nbsp;
                Diterima bersih : <strong>Rp {{ number_format($netAmount, 0, ',', '.') }}</strong>
            </div>
        </div>

        <table class="info">
            <tr><td>Nama Reseller</td><td>:</td><td><strong>{{ $r->name }}</strong></td></tr>
            <tr><td>Nama Pemilik</td><td>:</td><td>{{ $r->owner_name ?: '—' }}</td></tr>
            <tr><td>NIK</td><td>:</td><td>{{ $r->nik ?: '—' }}</td></tr>
            <tr><td>Nomor Rekening</td><td>:</td><td>{{ $r->bank_account ?: '—' }}</td></tr>
            <tr><td>Tanggal Pencairan</td><td>:</td><td>{{ $tglApprove }}</td></tr>
            @if($withdrawal->notes)
            <tr><td>Keterangan</td><td>:</td><td>{{ $withdrawal->notes }}</td></tr>
            @endif
        </table>

        @if($withdrawal->proof_image)
        <div style="margin-bottom:12px;font-size:10pt;color:#555;">
            Bukti transfer tersedia — lihat lampiran.
        </div>
        @endif

        <div class="stamp-area">
            <div class="stamp-block">
                <div class="sign-label">Menyetujui,<br><strong>{{ $companyName }}</strong></div>
                <div class="sign-name">&nbsp;</div>
                <div style="font-size:10pt;margin-top:4px;color:#555;">Pimpinan</div>
            </div>
            <div style="text-align:center;font-size:10pt;color:#555;align-self:center;">
                Diterima dengan baik oleh:
            </div>
            <div class="stamp-block">
                <div class="sign-label">{{ $tglApprove }},<br>Penerima Dana</div>
                <div class="sign-name">{{ $r->owner_name ?: $r->name }}</div>
                <div style="font-size:10pt;margin-top:4px;color:#555;">Reseller</div>
            </div>
        </div>
    </div>

    <div class="footer">
        Dokumen ini dicetak secara otomatis oleh sistem · {{ $companyName }}
    </div>
</div>
</body>
</html>
