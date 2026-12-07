<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>{{ $invoice->status === 'paid' ? 'Kwitansi' : 'Invoice' }} {{ $invoice->invoice_number }}</title>
@php
    $tc               = setting('invoice_theme_color', '#1e40af');
    $showLogo         = setting('invoice_show_logo', '1') === '1';
    $showSig          = setting('invoice_show_signature', '1') === '1';
    $headerTxt        = setting('invoice_header_text', '');
    $footerTxt        = setting('invoice_footer_text', '');
    $sigName          = setting('invoice_signature_name', '');
    $iLogo            = setting('invoice_logo') ?: ($showLogo ? setting('company_logo') : null);
    $iSig             = $showSig ? setting('invoice_signature') : null;
    $iStempel         = setting('invoice_show_stempel', '1') === '1' ? setting('invoice_stempel') : null;
    $iStempelLunas    = $invoice->status === 'paid' ? setting('invoice_stempel_lunas') : null;
    $logoFile         = $iLogo         ? \Storage::disk('public')->path($iLogo)         : null;
    $sigFile          = $iSig          ? \Storage::disk('public')->path($iSig)          : null;
    $stempelFile      = $iStempel      ? \Storage::disk('public')->path($iStempel)      : null;
    $stempelLunasFile = $iStempelLunas ? \Storage::disk('public')->path($iStempelLunas) : null;
    $sigLabel         = $sigName ?: setting('company_name', config('app.name'));
    $docTitle         = $invoice->status === 'paid' ? 'KWITANSI' : 'INVOICE';
    $billingLabel     = $invoice->status === 'paid' ? 'Diterima Dari' : 'Tagihan Untuk';

    // Konversi gambar ke base64 agar DomPDF bisa render di hosting
    $toBase64 = function(?string $path): ?string {
        if (!$path || !file_exists($path)) return null;
        $mime = mime_content_type($path) ?: 'image/png';
        return 'data:' . $mime . ';base64,' . base64_encode(file_get_contents($path));
    };
    $logoSrc         = $toBase64($logoFile);
    $sigSrc          = $toBase64($sigFile);
    $stempelSrc      = $toBase64($stempelFile);
    $stempelLunasSrc = $toBase64($stempelLunasFile);
@endphp
<style>
* { margin: 0; padding: 0; box-sizing: border-box; }
body { font-family: 'DejaVu Sans', Arial, sans-serif; font-size: 11px; color: #333; }
.page { padding: 24px 30px 32px; position: relative; overflow: hidden; }

/* Watermark */
.watermark { position: absolute; top: 281px; left: 157px; width: 280px; height: 280px; opacity: 0.15; z-index: 0; transform: rotate(-25deg); }

/* Header */
.header { display: table; width: 100%; margin-bottom: 20px; border-bottom: 2px solid {{ $tc }}; padding-bottom: 14px; }
.hd-left  { display: table-cell; vertical-align: top; width: 55%; max-width: 300px; }
.hd-right { display: table-cell; vertical-align: top; text-align: right; width: 45%; }
.company-name  { font-size: 18px; font-weight: bold; color: {{ $tc }}; }
.company-info  { font-size: 10px; color: #666; line-height: 1.4; margin-top: 4px; max-width: 280px; white-space: normal; word-wrap: break-word; overflow-wrap: break-word; word-break: break-all; }
.doc-title     { font-size: 24px; font-weight: bold; color: {{ $tc }}; }
.doc-number    { font-size: 12px; color: #666; font-family: monospace; margin-top: 4px; }
.status-badge  { display: inline; padding: 3px 10px; border-radius: 12px; font-size: 10px; font-weight: bold; }
.status-paid    { background: #dcfce7; color: #15803d; }
.status-unpaid  { background: #fef9c3; color: #854d0e; }
.status-overdue { background: #fee2e2; color: #b91c1c; }
.status-partial { background: #dbeafe; color: #1d4ed8; }

/* Billing */
.billing-grid { display: table; width: 100%; margin-bottom: 14px; }
.billing-col  { display: table-cell; width: 50%; vertical-align: top; word-wrap: break-word; overflow-wrap: break-word; word-break: break-word; }
.section-label { font-size: 9px; color: #9ca3af; text-transform: uppercase; letter-spacing: 1px; font-weight: 600; margin-bottom: 4px; }
.detail-td-label { color: #6b7280; padding-right: 12px; padding-bottom: 2px; font-size: 11px; }

/* Items */
table.items { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
table.items thead th { background: {{ $tc }}; color: white; padding: 6px 9px; text-align: left; font-size: 10px; text-transform: uppercase; }
table.items thead th.r { text-align: right; }
table.items tbody td { padding: 5px 9px; border-bottom: 1px solid #e5e7eb; font-size: 11px; }
table.items tbody td.r { text-align: right; font-family: monospace; font-weight: 600; }

/* Totals */
.totals-wrap { display: table; width: 100%; }
.totals-spacer { display: table-cell; }
.totals-cell { display: table-cell; width: 250px; vertical-align: top; }
.totals-cell table { width: 100%; }
.totals-cell table td { padding: 2px 0; font-size: 11px; }
.totals-cell table td.r { text-align: right; font-family: monospace; }
.grand-total td { border-top: 2px solid {{ $tc }}; padding-top: 8px !important; font-weight: bold; font-size: 13px; color: {{ $tc }}; }
.paid-row td   { color: #16a34a; }
.remaining-row td { color: #dc2626; font-weight: bold; }

/* Notes */
.notes-box { background: #f9fafb; border-left: 3px solid {{ $tc }}; padding: 5px 10px; font-size: 10px; color: #555; margin-bottom: 3px; }

/* Bottom block */
.bottom-wrap  { display: table; width: 100%; margin-top: 2px; }
.bottom-left  { display: table-cell; vertical-align: top; padding-right: 20px; }
.bottom-right { display: table-cell; vertical-align: top; text-align: right; width: 200px; }
.company-bottom-label { font-size: 9px; color: #999; margin-bottom: 2px; }
.company-bottom { font-size: 18px; font-weight: bold; color: {{ $tc }}; }
.sig-label { font-size: 10px; border-top: 1px solid #aaa; padding-top: 4px; min-width: 130px; display: inline-block; margin-top: 4px; }

/* Footer */
.footer { margin-top: 14px; padding-top: 8px; border-top: 1px solid #e5e7eb; display: table; width: 100%; }
.footer-left  { display: table-cell; font-size: 10px; color: #9ca3af; }
.footer-right { display: table-cell; text-align: right; font-size: 10px; color: #9ca3af; }
</style>
</head>
<body>
<div class="page">

    {{-- Watermark stempel lunas --}}
    @if($stempelLunasSrc)
    <div class="watermark">
        <img src="{{ $stempelLunasSrc }}" style="width:280px;height:280px;">
    </div>
    @endif

    {{-- Header --}}
    <div class="header">
        <div class="hd-left">
            @if($logoSrc)
            <img src="{{ $logoSrc }}" alt="Logo" style="height:44px;margin-bottom:6px;display:block">
            @endif
            <div class="company-info" style="max-width:280px;word-break:break-all;white-space:normal">
                {{ setting('company_address', '') }}<br>
                @if(setting('company_phone'))Telp: {{ setting('company_phone') }}<br>@endif
                @if(setting('company_email')){{ setting('company_email') }}@endif
                @if($headerTxt)<br><em>{{ $headerTxt }}</em>@endif
            </div>
        </div>
        <div class="hd-right">
            <div class="doc-title">{{ $docTitle }}</div>
            <div class="doc-number">{{ $invoice->invoice_number }}</div>
            <div style="margin-top:8px">
                <span class="status-badge status-{{ $invoice->status }}">
                    {{ match($invoice->status) { 'paid'=>'Lunas','unpaid'=>'Belum Dibayar','overdue'=>'Jatuh Tempo','partial'=>'Dibayar Sebagian',default=>$invoice->status } }}
                </span>
            </div>
        </div>
    </div>

    {{-- Billing info --}}
    <div class="billing-grid">
        <div class="billing-col">
            <div class="section-label">{{ $billingLabel }}</div>
            <p><strong>{{ $invoice->customer->name }}</strong></p>
            <p style="color:#6b7280">ID: {{ $invoice->customer->customer_id }}</p>
            @if($invoice->customer->phone)<p style="color:#6b7280">{{ $invoice->customer->phone }}</p>@endif
            @if($invoice->customer->address)<p style="color:#6b7280;word-wrap:break-word;overflow-wrap:break-word;word-break:break-word;max-width:220px">{{ $invoice->customer->address }}</p>@endif
        </div>
        <div class="billing-col" style="padding-left:20px">
            <div class="section-label">Detail Invoice</div>
            <table>
                <tr><td class="detail-td-label">Tanggal</td><td>{{ $invoice->invoice_date->format('d/m/Y') }}</td></tr>
                @if($invoice->status === 'paid')
                <tr><td class="detail-td-label">Tgl Bayar</td><td>{{ $invoice->paid_at ? $invoice->paid_at->format('d/m/Y') : '—' }}</td></tr>
                @else
                <tr><td class="detail-td-label">Jatuh Tempo</td><td>{{ $invoice->due_date->format('d/m/Y') }}</td></tr>
                @endif
                <tr><td class="detail-td-label">Periode</td><td>{{ $invoice->periodLabel() }}</td></tr>
                @if($invoice->status === 'paid' && $invoice->payment_method)
                @php
                    $payLabel = ucfirst($invoice->payment_method);
                    if ($invoice->payment_method === 'doku') {
                        $dokuGateway = $invoice->payments->where('method', 'doku')->first()?->gateway;
                        if ($dokuGateway) $payLabel = 'Doku ' . $dokuGateway;
                    }
                @endphp
                <tr><td class="detail-td-label">Pembayaran</td><td>{{ $payLabel }}</td></tr>
                @endif
            </table>
        </div>
    </div>

    {{-- Items --}}
    <table class="items">
        <thead>
            <tr>
                <th style="width:55%">Deskripsi</th>
                <th style="width:10%;text-align:center">Qty</th>
                <th class="r" style="width:35%">Total</th>
            </tr>
        </thead>
        <tbody>
            @foreach($invoice->items as $item)
            <tr>
                <td>{{ $item->description }}</td>
                <td style="text-align:center">{{ $item->quantity }}</td>
                <td class="r">Rp {{ number_format($item->total_price, 0, ',', '.') }}</td>
            </tr>
            @endforeach
        </tbody>
    </table>

    {{-- Totals --}}
    <div class="totals-wrap">
        <div class="totals-spacer"></div>
        <div class="totals-cell">
            <table>
                {{-- Tagihan digabung (tanpa rincian PPN) — subtotal sudah inklusif PPN. --}}
                <tr><td>Tagihan</td><td class="r">Rp {{ number_format((float) $invoice->subtotal, 0, ',', '.') }}</td></tr>
                @if($invoice->admin_fee > 0)
                <tr><td>Biaya Admin</td><td class="r">Rp {{ number_format($invoice->admin_fee, 0, ',', '.') }}</td></tr>
                @endif
                @if($invoice->discount_amount > 0)
                <tr><td>{{ $invoice->discount_note ?: 'Diskon' }}</td><td class="r" style="color:#16a34a">- Rp {{ number_format($invoice->discount_amount, 0, ',', '.') }}</td></tr>
                @endif
                <tr class="grand-total"><td>TOTAL</td><td class="r">Rp {{ number_format($invoice->total_amount, 0, ',', '.') }}</td></tr>
                @if($invoice->paid_amount > 0)
                <tr class="paid-row"><td>Sudah Dibayar</td><td class="r">Rp {{ number_format($invoice->paid_amount, 0, ',', '.') }}</td></tr>
                @if($invoice->remaining > 0)
                <tr class="remaining-row"><td>Sisa Tagihan</td><td class="r">Rp {{ number_format($invoice->remaining, 0, ',', '.') }}</td></tr>
                @endif
                @endif
            </table>
        </div>
    </div>

    {{-- Bottom: notes (kiri) + tanda tangan/stempel (kanan) --}}
    <div class="bottom-wrap">
        <div class="bottom-left">
            @if($invoice->notes)
            <div class="notes-box"><strong>Catatan:</strong> {{ $invoice->notes }}</div>
            @endif
@include('features.branch.profile.invoice-pdf')
            @if(!empty($qrCode))
            <div style="margin-bottom:6px">
                <img src="{{ $qrCode }}" style="width:72px;height:72px;display:block">
                <div style="font-size:8px;color:#9ca3af;margin-top:2px">Scan untuk verifikasi Invoice</div>
            </div>
            @endif
            <div class="company-bottom-label">Support By :</div>
            <div class="company-bottom">{{ setting('company_name', config('app.name')) }}</div>
        </div>
        @if($sigSrc || $stempelSrc)
        <div class="bottom-right">
            @if($stempelSrc)
            <img src="{{ $stempelSrc }}" style="max-height:115px;max-width:115px;display:block;margin-left:auto;margin-bottom:2px">
            @endif
            @if($sigSrc)
            <img src="{{ $sigSrc }}" style="max-height:101px;max-width:270px;display:block;margin-left:auto;margin-bottom:2px">
            @endif
            <span class="sig-label">{{ $sigLabel }}</span>
        </div>
        @endif
    </div>


</div>
</body>
</html>
