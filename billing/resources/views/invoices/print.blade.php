<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Invoice {{ $invoice->invoice_number }}</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Arial', sans-serif; font-size: 12px; color: #333; background: #f3f4f6; }
        .page { max-width: 760px; margin: 12px auto; padding: 24px 40px 32px; background: #fff; border-radius: 12px; box-shadow: 0 2px 12px rgba(0,0,0,.08); position: relative; overflow: hidden; }
        .watermark-lunas { position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%) rotate(-25deg); opacity: 0.15; pointer-events: none; z-index: 0; width: 280px; }

        /* Header */
        .header { display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 20px; border-bottom: 2px solid {{ $themeColor }}; padding-bottom: 14px; }
        .header > div:first-child { flex: 1; min-width: 0; max-width: 55%; padding-right: 16px; }
        .company-name { font-size: 20px; font-weight: bold; color: {{ $themeColor }}; }
        .company-info { font-size: 11px; color: #666; line-height: 1.4; margin-top: 4px; word-wrap: break-word; overflow-wrap: break-word; word-break: break-word; }
        .invoice-title { text-align: right; }
        .invoice-title h2 { font-size: 26px; font-weight: bold; color: {{ $themeColor }}; }
        .invoice-title .number { font-size: 13px; color: #666; margin-top: 4px; font-family: monospace; }
        .status-badge { display: inline-block; padding: 3px 12px; border-radius: 20px; font-size: 10px; font-weight: bold; text-transform: uppercase; margin-top: 8px; }
        .status-paid    { background:#dcfce7; color:#15803d; }
        .status-unpaid  { background:#fef9c3; color:#854d0e; }
        .status-overdue { background:#fee2e2; color:#b91c1c; }
        .status-partial { background:#dbeafe; color:#1d4ed8; }

        /* Billing info */
        .billing-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; margin-bottom: 18px; }
        .section-label { font-size: 10px; color: #9ca3af; text-transform: uppercase; letter-spacing: 1px; font-weight: 600; margin-bottom: 4px; }
        .billing-to p { font-size: 12px; line-height: 1.5; word-wrap: break-word; overflow-wrap: break-word; word-break: break-word; }
        .detail-table { width: 100%; }
        .detail-table td { font-size: 12px; line-height: 1.5; padding: 0; }
        .detail-table td:first-child { color: #6b7280; padding-right: 12px; }
        .detail-table td:last-child { font-weight: 600; text-align: right; }

        /* Items */
        table.items { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
        table.items thead th { background: {{ $themeColor }}; color: white; padding: 6px 10px; text-align: left; font-size: 10px; text-transform: uppercase; }
        table.items thead th:last-child { text-align: right; }
        table.items tbody td { padding: 6px 10px; border-bottom: 1px solid #e5e7eb; font-size: 12px; }
        table.items tbody td:last-child { text-align: right; font-family: monospace; font-weight: 600; }

        /* Totals */
        .totals { margin-left: auto; width: 260px; }
        .totals table { width: 100%; }
        .totals table td { padding: 3px 0; font-size: 12px; }
        .totals table td:last-child { text-align: right; font-family: monospace; }
        .grand-total td { border-top: 2px solid {{ $themeColor }}; padding-top: 10px !important; font-weight: bold; font-size: 15px; color: {{ $themeColor }}; }
        .paid-row td { color: #16a34a; }
        .remaining-row td { color: #dc2626; font-weight: bold; }

        /* Bottom block */
        .bottom-block { display: flex; justify-content: space-between; align-items: flex-start; margin-top: 2px; }
        .bottom-left { flex: 1; padding-right: 24px; }
        .notes-box { background: #f9fafb; border-left: 3px solid {{ $themeColor }}; padding: 6px 12px; font-size: 11px; color: #555; margin-bottom: 4px; }
        .company-bottom { font-size: 18px; font-weight: bold; color: {{ $themeColor }}; }
        .company-bottom-label { font-size: 9px; color: #999; margin-bottom: 2px; }
        .bottom-right { text-align: right; flex-shrink: 0; }
        .sig-label { font-size: 10px; border-top: 1px solid #aaa; padding-top: 4px; min-width: 130px; display: inline-block; margin-top: 4px; }

        /* Footer */
        .footer { margin-top: 16px; padding-top: 10px; border-top: 1px solid #e5e7eb; display: flex; justify-content: space-between; }
        .footer p { font-size: 10px; color: #9ca3af; }

        /* Print toolbar */
        .print-toolbar { position: fixed; top: 0; left: 0; right: 0; z-index: 9999; background: #1e293b; padding: 8px 20px; display: flex; align-items: center; gap: 8px; justify-content: flex-end; }
        .print-toolbar button { padding: 6px 18px; border: none; border-radius: 8px; cursor: pointer; font-size: 13px; font-weight: 600; }
        .pt-print { background: #2563eb; color: #fff; }
        .pt-close { background: #6b7280; color: #fff; }
        .print-spacer { height: 44px; }

        @page { margin: 0; }
        @media print {
            body { background: #fff; }
            .print-toolbar, .print-spacer { display: none !important; }
            .page { margin: 0; border-radius: 0; box-shadow: none; }
            body { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        }
        @media (max-width: 640px) {
            .billing-grid { grid-template-columns: 1fr; }
            .header { flex-direction: column; gap: 12px; }
            .invoice-title { text-align: left; }
            .totals { width: 100%; }
        }
    </style>
</head>
<body>

<div class="print-toolbar">
    <button class="pt-print" onclick="window.print()">&#128438; Cetak Invoice</button>
    <button class="pt-close" onclick="window.close()">Tutup</button>
</div>
<div class="print-spacer"></div>

<div class="page">

    @php
        $sigLabel = $sigName ?: setting('company_name', config('app.name'));
    @endphp

    {{-- Watermark stempel lunas --}}
    @if($stempelLunasSrc && $invoice->status === 'paid')
    <img src="{{ $stempelLunasSrc }}" class="watermark-lunas">
    @endif

    {{-- Header --}}
    <div class="header">
        <div>
            @if($logoSrc)
            <img src="{{ $logoSrc }}" alt="Logo" style="height:44px;margin-bottom:6px;display:block">
            @endif
            <div class="company-info">
                {{ setting('company_address', '') }}<br>
                @if(setting('company_phone'))Telp: {{ setting('company_phone') }}<br>@endif
                @if(setting('company_email')){{ setting('company_email') }}@endif
                @if($headerText)<br><em>{{ $headerText }}</em>@endif
            </div>
        </div>
        <div class="invoice-title">
            <h2>{{ $invoice->status === 'paid' ? 'KWITANSI' : 'INVOICE' }}</h2>
            <div class="number">{{ $invoice->invoice_number }}</div>
            <span class="status-badge status-{{ $invoice->status }}">
                {{ match($invoice->status) { 'paid'=>'Lunas','unpaid'=>'Belum Dibayar','overdue'=>'Jatuh Tempo','partial'=>'Dibayar Sebagian',default=>$invoice->status } }}
            </span>
        </div>
    </div>

    {{-- Billing info --}}
    <div class="billing-grid">
        <div>
            <div class="section-label">{{ $invoice->status === 'paid' ? 'Diterima Dari' : 'Tagihan Untuk' }}</div>
            <p><strong>{{ $invoice->customer->name }}</strong></p>
            <p style="color:#6b7280">ID: {{ $invoice->customer->customer_id }}</p>
            @if($invoice->customer->phone)<p style="color:#6b7280">{{ $invoice->customer->phone }}</p>@endif
            @if($invoice->customer->address)<p style="color:#6b7280">{{ $invoice->customer->address }}</p>@endif
        </div>
        <div>
            <div class="section-label">Detail Invoice</div>
            <table class="detail-table">
                <tr><td>Tanggal</td><td>{{ $invoice->invoice_date->format('d/m/Y') }}</td></tr>
                @if($invoice->status === 'paid')
                <tr><td>Tgl Bayar</td><td>{{ $invoice->paid_at ? $invoice->paid_at->format('d/m/Y') : '—' }}</td></tr>
                @else
                <tr><td>Jatuh Tempo</td><td>{{ $invoice->due_date->format('d/m/Y') }}</td></tr>
                @endif
                <tr><td>Periode</td><td>{{ $invoice->periodLabel() }}</td></tr>
                @if($invoice->status === 'paid' && $invoice->payment_method)
                @php
                    $payLabel = ucfirst($invoice->payment_method);
                    if ($invoice->payment_method === 'doku') {
                        $dokuGateway = $invoice->payments->where('method', 'doku')->first()?->gateway;
                        if ($dokuGateway) $payLabel = 'Doku ' . $dokuGateway;
                    }
                @endphp
                <tr><td>Pembayaran</td><td>{{ $payLabel }}</td></tr>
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
                <th style="width:35%;text-align:right">Total</th>
            </tr>
        </thead>
        <tbody>
            @foreach($invoice->items as $item)
            <tr>
                <td>{{ $item->description }}</td>
                <td style="text-align:center">{{ $item->quantity }}</td>
                <td>Rp {{ number_format($item->total_price, 0, ',', '.') }}</td>
            </tr>
            @endforeach
        </tbody>
    </table>

    {{-- Totals --}}
    <div class="totals">
        <table>
            {{-- Tagihan digabung (tanpa rincian PPN) — subtotal sudah inklusif PPN. --}}
            <tr><td>Tagihan</td><td>Rp {{ number_format((float) $invoice->subtotal, 0, ',', '.') }}</td></tr>
            @if($invoice->admin_fee > 0)
            <tr><td>Biaya Admin</td><td>Rp {{ number_format($invoice->admin_fee, 0, ',', '.') }}</td></tr>
            @endif
            @if($invoice->discount_amount > 0)
            <tr><td>Diskon</td><td style="color:#16a34a">- Rp {{ number_format($invoice->discount_amount, 0, ',', '.') }}</td></tr>
            @endif
            <tr class="grand-total"><td>TOTAL</td><td>Rp {{ number_format($invoice->total_amount, 0, ',', '.') }}</td></tr>
            @if($invoice->paid_amount > 0)
            <tr class="paid-row"><td>Sudah Dibayar</td><td>Rp {{ number_format($invoice->paid_amount, 0, ',', '.') }}</td></tr>
            @if($invoice->remaining > 0)
            <tr class="remaining-row"><td>Sisa Tagihan</td><td>Rp {{ number_format($invoice->remaining, 0, ',', '.') }}</td></tr>
            @endif
            @endif
        </table>
    </div>

    {{-- Bottom: notes (kiri) + tanda tangan/stempel (kanan) --}}
    <div class="bottom-block" style="margin-top:8px">
        <div class="bottom-left">
            @if($invoice->notes)
            <div class="notes-box"><strong>Catatan:</strong> {{ $invoice->notes }}</div>
            @endif
@include('features.branch.profile.invoice-print')
            <div style="margin-bottom:6px">
                <img src="https://api.qrserver.com/v1/create-qr-code/?size=72x72&data={{ urlencode($invoice->publicUrl()) }}" style="width:72px;height:72px;display:block">
                <div style="font-size:9px;color:#9ca3af;margin-top:2px">Scan untuk verifikasi Invoice</div>
            </div>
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
