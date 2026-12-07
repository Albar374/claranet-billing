<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Invoice {{ $invoice->invoice_number }} — {{ setting('company_name', config('app.name')) }}</title>
    @include('partials.favicon')
    @php $tc = setting('invoice_theme_color', '#1e40af'); @endphp
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Arial', sans-serif; font-size: 13px; color: #333; background: #f3f4f6; }
        .wrapper { max-width: 720px; margin: 32px auto; padding: 0 16px 48px; }
        .card { background: white; border-radius: 16px; box-shadow: 0 2px 12px rgba(0,0,0,.08); overflow: hidden; }
        .header { padding: 28px 32px 24px; border-bottom: 2px solid {{ $tc }}; display: flex; justify-content: space-between; align-items: flex-start; }
        .company-name { font-size: 20px; font-weight: bold; color: {{ $tc }}; }
        .company-info { font-size: 11px; color: #6b7280; line-height: 1.7; margin-top: 5px; }
        .invoice-title h2 { font-size: 26px; font-weight: bold; color: {{ $tc }}; text-align: right; }
        .invoice-title .number { font-size: 13px; color: #6b7280; text-align: right; font-family: monospace; margin-top: 4px; }
        .status-badge { display: inline-block; padding: 4px 14px; border-radius: 20px; font-size: 11px; font-weight: bold; text-transform: uppercase; margin-top: 8px; }
        .status-paid    { background:#dcfce7; color:#15803d; }
        .status-unpaid  { background:#fef9c3; color:#854d0e; }
        .status-overdue { background:#fee2e2; color:#b91c1c; }
        .status-partial { background:#dbeafe; color:#1d4ed8; }
        .body { padding: 28px 32px; }
        .billing-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 24px; margin-bottom: 28px; }
        .section-label { font-size: 10px; color: #9ca3af; text-transform: uppercase; letter-spacing: 1px; font-weight: 600; margin-bottom: 8px; }
        .billing-to p, .invoice-details table td { font-size: 13px; line-height: 1.7; word-wrap: break-word; overflow-wrap: break-word; word-break: break-word; }
        .billing-to { min-width: 0; }
        .invoice-details table { width: 100%; }
        .invoice-details table td:first-child { color: #6b7280; padding-right: 12px; }
        .invoice-details table td:last-child { font-weight: 600; text-align: right; }
        table.items { width: 100%; border-collapse: collapse; margin-bottom: 20px; }
        table.items thead th { background: {{ $tc }}; color: white; padding: 10px 12px; text-align: left; font-size: 11px; text-transform: uppercase; }
        table.items thead th:last-child { text-align: right; }
        table.items tbody td { padding: 10px 12px; border-bottom: 1px solid #e5e7eb; font-size: 13px; }
        table.items tbody td:last-child { text-align: right; font-family: monospace; font-weight: 600; }
        .totals { margin-left: auto; width: 260px; }
        .totals table { width: 100%; }
        .totals table td { padding: 5px 0; font-size: 13px; }
        .totals table td:last-child { text-align: right; font-family: monospace; }
        .totals .grand-total td { border-top: 2px solid {{ $tc }}; padding-top: 10px; font-weight: bold; font-size: 16px; color: {{ $tc }}; }
        .remaining td { color: #dc2626 !important; font-weight: bold; }
        .paid-row td { color: #16a34a !important; }
        .notes-box { background: #fffbeb; border-left: 4px solid #f59e0b; padding: 12px 16px; border-radius: 0 8px 8px 0; font-size: 12px; color: #555; margin-top: 20px; }
        .pay-section { margin-top: 24px; padding: 20px 24px; background: #f0fdf4; border: 1px solid #bbf7d0; border-radius: 12px; }
        .pay-section h3 { font-size: 14px; font-weight: 700; color: #15803d; margin-bottom: 12px; }
        .btn-pay { display: inline-flex; align-items: center; gap: 8px; padding: 12px 24px; background: {{ $tc }}; color: white; text-decoration: none; border: none; border-radius: 10px; font-size: 14px; font-weight: 600; cursor: pointer; width: 100%; justify-content: center; }
        .btn-pay:hover { opacity: .9; }
        .bank-info { margin-top: 12px; font-size: 12px; color: #374151; line-height: 1.8; }
        .pay-tabs { display: flex; gap: 8px; margin-bottom: 16px; }
        .pay-tab { flex: 1; padding: 10px 8px; border: 2px solid #e5e7eb; border-radius: 10px; background: #f9fafb; cursor: pointer; text-align: center; font-size: 13px; font-weight: 600; color: #374151; transition: all .15s; }
        .pay-tab.active { border-color: {{ $tc }}; background: {{ $tc }}1a; color: {{ $tc }}; }
        .pay-pane { display: none; }
        .pay-pane.active { display: block; }
        .bank-chips { display: flex; flex-wrap: wrap; gap: 8px; margin: 12px 0; }
        .bank-chip { padding: 6px 16px; border: 2px solid #e5e7eb; border-radius: 8px; cursor: pointer; font-size: 13px; font-weight: 600; color: #374151; background: #fff; transition: all .15s; }
        .bank-chip.selected { border-color: {{ $tc }}; background: {{ $tc }}1a; color: {{ $tc }}; }
        .va-result { background: #f0fdf4; border: 1px solid #86efac; border-radius: 10px; padding: 16px 20px; }
        .va-number { font-size: 22px; font-weight: bold; letter-spacing: 2px; font-family: monospace; color: #1e293b; }
        .qr-wrap { text-align: center; padding: 16px; }
        .footer { padding: 16px 32px; border-top: 1px solid #e5e7eb; display: flex; justify-content: space-between; align-items: center; background: #f9fafb; }
        .footer p { font-size: 11px; color: #9ca3af; }
        .btn-download { display: inline-flex; align-items: center; gap: 6px; padding: 8px 18px; background: #fff; color: {{ $tc }}; border: 1.5px solid {{ $tc }}; border-radius: 8px; font-size: 12px; font-weight: 600; text-decoration: none; transition: background .15s; }
        .btn-download:hover { opacity: .85; }
        .download-bar { padding: 10px 32px; background: #f8faff; border-bottom: 1px solid #e5e7eb; display: flex; justify-content: space-between; align-items: center; gap: 8px; }
        .btn-back { display: inline-flex; align-items: center; gap: 6px; padding: 8px 18px; background: #fff; color: #6b7280; border: 1.5px solid #d1d5db; border-radius: 8px; font-size: 12px; font-weight: 600; text-decoration: none; transition: background .15s; cursor: pointer; }
        .btn-back:hover { background: #f3f4f6; }
        @media (max-width: 600px) {
            .billing-grid { grid-template-columns: 1fr; }
            .header { flex-direction: column; gap: 16px; }
            .invoice-title h2 { text-align: left; }
            .invoice-title .number { text-align: left; }
            .totals { width: 100%; }
            .wrapper { margin: 0; }
            .card { border-radius: 0; }
        }
    </style>
</head>
<body>
<div class="wrapper">
    <div class="card">

        {{-- Download bar --}}
        <div class="download-bar">
            <button onclick="history.back()" class="btn-back">&#8592; Kembali</button>
            <a href="{{ route('invoices.public.download', $invoice->public_token) }}" class="btn-download">
                &#8595; Download PDF
            </a>
        </div>

        {{-- Flash --}}
        @if(session('success'))
        <div style="margin:16px 32px 0;padding:12px 16px;background:#f0fdf4;border:1px solid #86efac;border-radius:10px;color:#15803d;font-size:13px">
            &#10004; {{ session('success') }}
        </div>
        @endif
        @if(session('info'))
        <div style="margin:16px 32px 0;padding:12px 16px;background:#eff6ff;border:1px solid #93c5fd;border-radius:10px;color:#1d4ed8;font-size:13px">
            &#8505; {{ session('info') }}
        </div>
        @endif
        @if(session('error'))
        <div style="margin:16px 32px 0;padding:12px 16px;background:#fef2f2;border:1px solid #fca5a5;border-radius:10px;color:#b91c1c;font-size:13px">
            &#9888; {{ session('error') }}
        </div>
        @endif

        {{-- Header --}}
        @php
            $showPubLogo = setting('invoice_show_logo', '1') === '1';
            $pubLogo     = setting('invoice_logo') ?: ($showPubLogo ? setting('company_logo') : null);
            $pubHeader   = setting('invoice_header_text', '');
        @endphp
        <div class="header">
            <div>
                @if($pubLogo)
                <img src="{{ storage_url($pubLogo) }}" alt="Logo" style="height:40px;margin-bottom:6px;display:block">
                @endif
                <div class="company-name">{{ setting('company_name', config('app.name')) }}</div>
                <div class="company-info">
                    {{ setting('company_address', '') }}<br>
                    @if(setting('company_phone')) Telp: {{ setting('company_phone') }}<br>@endif
                    @if(setting('company_email')) {{ setting('company_email') }}@endif
                    @if($pubHeader)<br><em>{{ $pubHeader }}</em>@endif
                </div>
            </div>
            <div class="invoice-title">
                <h2>INVOICE</h2>
                <div class="number">{{ $invoice->invoice_number }}</div>
                <div style="text-align:right">
                    <span class="status-badge status-{{ $invoice->status }}">
                        {{ match($invoice->status) {
                            'paid'    => 'Lunas',
                            'unpaid'  => 'Belum Dibayar',
                            'overdue' => 'Jatuh Tempo',
                            'partial' => 'Dibayar Sebagian',
                            default   => $invoice->status,
                        } }}
                    </span>
                </div>
            </div>
        </div>

        <div class="body">

            {{-- Billing Info --}}
            <div class="billing-grid">
                <div class="billing-to">
                    <div class="section-label">Tagihan Untuk</div>
                    <p><strong>{{ $invoice->customer->name }}</strong></p>
                    <p style="color:#6b7280">ID: {{ $invoice->customer->customer_id }}</p>
                    @if($invoice->customer->phone)<p style="color:#6b7280">{{ $invoice->customer->phone }}</p>@endif
                    @if($invoice->customer->address)<p style="color:#6b7280">{{ $invoice->customer->address }}</p>@endif
                </div>
                <div class="invoice-details">
                    <div class="section-label">Detail Invoice</div>
                    <table>
                        <tr><td>Tanggal</td><td>{{ $invoice->invoice_date->format('d/m/Y') }}</td></tr>
                        <tr><td>Jatuh Tempo</td><td>{{ $invoice->due_date->format('d/m/Y') }}</td></tr>
                        <tr><td>Periode</td><td>{{ $invoice->periodLabel() }}</td></tr>
                        <tr><td>Paket</td><td>{{ $invoice->package->name ?? '—' }}</td></tr>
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
                    @php
                        $taxPct = (float) ($invoice->tax_percent ?? 0) > 0 ? (float) $invoice->tax_percent : 11.0;
                        if ((float) ($invoice->tax_amount ?? 0) > 0) {
                            $hargaPaket = (float) $invoice->subtotal;
                            $ppnAmount  = (float) $invoice->tax_amount;
                        } else {
                            $ppnAmount  = round(((float) $invoice->subtotal) * $taxPct / (100 + $taxPct), 2);
                            $hargaPaket = (float) $invoice->subtotal - $ppnAmount;
                        }
                    @endphp
                    <tr><td>Harga Paket</td><td>Rp {{ number_format($hargaPaket, 0, ',', '.') }}</td></tr>
                    <tr><td>PPN {{ rtrim(rtrim(number_format($taxPct, 2, '.', ''), '0'), '.') }}%</td><td>Rp {{ number_format($ppnAmount, 0, ',', '.') }}</td></tr>
                    @if($invoice->admin_fee > 0)
                    <tr><td>Biaya Admin</td><td>Rp {{ number_format($invoice->admin_fee, 0, ',', '.') }}</td></tr>
                    @endif
                    @if($invoice->discount_amount > 0)
                    <tr><td>Diskon</td><td style="color:#16a34a">- Rp {{ number_format($invoice->discount_amount, 0, ',', '.') }}</td></tr>
                    @endif
                    <tr class="grand-total"><td>TOTAL</td><td>Rp {{ number_format($invoice->total_amount, 0, ',', '.') }}</td></tr>
                    @if($invoice->status === 'paid')
                    <tr class="paid-row"><td>Sudah Dibayar</td><td>Rp {{ number_format($invoice->paid_amount, 0, ',', '.') }}</td></tr>
                    @elseif($invoice->status === 'partial' && $invoice->remaining > 0)
                    <tr class="paid-row"><td>Sudah Dibayar</td><td>Rp {{ number_format($invoice->paid_amount, 0, ',', '.') }}</td></tr>
                    <tr class="remaining"><td>Sisa Tagihan</td><td>Rp {{ number_format($invoice->remaining, 0, ',', '.') }}</td></tr>
                    @endif
                </table>
            </div>

            @if($invoice->notes)
            <div class="notes-box" style="margin-top:24px">
                <strong>Catatan:</strong> {{ $invoice->notes }}
            </div>
            @endif
@include('features.branch.profile.invoice-public')

            {{-- Pay Section --}}
            @if(in_array($invoice->status, ['unpaid', 'partial', 'overdue']))
            @php
                $dokuEnabled = setting('doku_enabled') && setting('doku_client_id') && setting('doku_secret_key');
                $payAmount   = $invoice->remaining > 0 ? $invoice->remaining : $invoice->total_amount;
                $snapVaNum   = session('snap_va_number');
                $snapBank    = session('snap_bank');
                $snapQris    = session('snap_qris');
                $qrString    = $snapQris ? session("qr_{$invoice->public_token}") : null;
                // Generate QR image if QRIS was requested
                $qrImageB64  = null;
                if ($qrString) {
                    try {
                        $qrImageB64 = (new \chillerlan\QRCode\QRCode(new \chillerlan\QRCode\QROptions([
                            'outputType'    => \chillerlan\QRCode\Output\QRGdImagePNG::class,
                            'outputBase64'  => true,
                            'scale'         => 6,
                            'quietzoneSize' => 2,
                        ])))->render($qrString);
                    } catch (\Throwable) {}
                }
            @endphp

            {{-- VA Result --}}
            @if($snapVaNum)
            <div class="va-result" style="margin-top:20px">
                <div style="font-weight:700;color:#15803d;margin-bottom:10px">&#10004; Virtual Account Berhasil Dibuat</div>
                <div style="font-size:12px;color:#6b7280;margin-bottom:4px">Bank: <strong>{{ $snapBank }}</strong></div>
                <div style="display:flex;align-items:center;gap:10px;margin:8px 0">
                    <span class="va-number" id="va-num">{{ $snapVaNum }}</span>
                    <button onclick="copyVa()" style="padding:6px 12px;background:#fff;border:1.5px solid {{ $tc }};color:{{ $tc }};border-radius:7px;font-size:12px;font-weight:600;cursor:pointer">Salin</button>
                </div>
                <div style="font-size:12px;color:#374151">Total Bayar: <strong>Rp {{ number_format($payAmount, 0, ',', '.') }}</strong></div>
                <div style="margin-top:10px;font-size:11px;color:#6b7280;background:#fffbeb;border-radius:8px;padding:8px 12px">
                    Pastikan nominal yang ditransfer tepat sama. Pembayaran akan otomatis diverifikasi.
                </div>
            </div>
            <script>function copyVa(){ navigator.clipboard.writeText('{{ $snapVaNum }}'); alert('Nomor VA disalin!'); }</script>
            @endif

            {{-- QRIS Result --}}
            @if($snapQris && $qrImageB64)
            <div class="qr-wrap" style="margin-top:20px;background:#fff;border:1px solid #e5e7eb;border-radius:12px;padding:20px">
                <div style="font-weight:700;margin-bottom:12px">&#128243; Scan QRIS untuk Membayar</div>
                <img src="{{ $qrImageB64 }}" alt="QRIS" style="max-width:220px;width:100%">
                <div style="font-size:12px;color:#6b7280;margin-top:10px">Total: <strong>Rp {{ number_format($payAmount, 0, ',', '.') }}</strong></div>
                <div style="font-size:11px;color:#94a3b8;margin-top:6px">Gunakan aplikasi bank atau e-wallet yang mendukung QRIS</div>
            </div>
            @endif

            @include('features.bank-mutation.partials.public-invoice', ['invoice' => $invoice]) {{-- MUTASI BANK --}}

            <div class="pay-section" style="margin-top:20px">
                <h3>&#128176; Pilih Metode Pembayaran</h3>

                @if($dokuEnabled)
                {{-- Payment method tabs --}}
                <div class="pay-tabs">
                    <div class="pay-tab active" onclick="switchTab('va', this)">&#127968; Virtual Account</div>
                    <div class="pay-tab" onclick="switchTab('qris', this)">&#128243; QRIS</div>
                    <div class="pay-tab" onclick="switchTab('checkout', this)">&#128279; DOKU Checkout</div>
                </div>

                {{-- VA Pane --}}
                <div class="pay-pane active" id="pane-va">
                    <div style="font-size:12px;color:#6b7280;margin-bottom:8px">Pilih bank:</div>
                    <div class="bank-chips" id="bank-chips">
                        @foreach(['BCA','BNI','BRI','MANDIRI','CIMB','BSI','PERMATA'] as $b)
                        <div class="bank-chip {{ $b === 'BCA' ? 'selected' : '' }}" onclick="selectBank('{{ $b }}', this)">{{ $b }}</div>
                        @endforeach
                    </div>
                    <form method="POST" action="{{ route('invoices.public.pay-snap', $invoice->public_token) }}" id="form-va">
                        @csrf
                        <input type="hidden" name="method" value="va">
                        <input type="hidden" name="bank_code" id="bank_code_input" value="BCA">
                        <button type="submit" class="btn-pay" style="background:{{ $tc }}">
                            &#9889; Buat Virtual Account
                        </button>
                    </form>
                </div>

                {{-- QRIS Pane --}}
                <div class="pay-pane" id="pane-qris">
                    <div style="font-size:13px;color:#374151;margin-bottom:12px">
                        Generate QR code QRIS untuk dibayar via aplikasi bank atau e-wallet manapun yang mendukung QRIS.
                    </div>
                    <form method="POST" action="{{ route('invoices.public.pay-snap', $invoice->public_token) }}">
                        @csrf
                        <input type="hidden" name="method" value="qris">
                        <button type="submit" class="btn-pay" style="background:#0891b2">
                            &#128243; Buat QR Code QRIS
                        </button>
                    </form>
                </div>

                {{-- Checkout Pane --}}
                <div class="pay-pane" id="pane-checkout">
                    <div style="font-size:13px;color:#374151;margin-bottom:12px">
                        Pilih metode pembayaran di halaman DOKU: kartu kredit, e-wallet, dan lainnya.
                    </div>
                    <form method="POST" action="{{ route('invoices.public.pay-doku', $invoice->public_token) }}">
                        @csrf
                        <button type="submit" class="btn-pay" style="background:#1d4ed8">
                            &#9889; Bayar via DOKU Checkout
                        </button>
                    </form>
                    @if($invoice->gateway_payment_url && $invoice->payment_method === 'doku')
                    <a href="{{ route('invoices.public.doku-callback', $invoice->public_token) }}"
                       style="display:block;margin-top:10px;padding:10px;background:#f0fdf4;border:1px solid #86efac;border-radius:8px;text-align:center;color:#15803d;font-size:12px;font-weight:600;text-decoration:none">
                        &#8635; Sudah Bayar? Klik untuk Verifikasi Status
                    </a>
                    @endif
                </div>
                @else
                {{-- DOKU not configured, show bank transfer only --}}
                @if(setting('bank_name'))
                <div class="bank-info">
                    <strong>Transfer Bank:</strong><br>
                    Bank: <strong>{{ setting('bank_name') }}</strong><br>
                    No. Rekening: <strong>{{ setting('bank_account') }}</strong><br>
                    Atas Nama: <strong>{{ setting('bank_account_name') }}</strong><br>
                    Jumlah: <strong style="color:#1d4ed8">Rp {{ number_format($payAmount, 0, ',', '.') }}</strong>
                </div>
                @endif
                @endif

                {{-- Manual bank transfer (always shown below online payment) --}}
                @if($dokuEnabled && setting('bank_name'))
                <div style="margin-top:16px;border-top:1px dashed #e5e7eb;padding-top:14px">
                    <div style="font-size:11px;color:#9ca3af;text-transform:uppercase;letter-spacing:1px;margin-bottom:8px">— atau transfer manual —</div>
                    <div class="bank-info">
                        Bank: <strong>{{ setting('bank_name') }}</strong> &nbsp;|&nbsp;
                        No. Rek: <strong>{{ setting('bank_account') }}</strong> &nbsp;|&nbsp;
                        A/N: <strong>{{ setting('bank_account_name') }}</strong>
                    </div>
                </div>
                @endif

                <div style="margin-top:12px;font-size:11px;color:#6b7280">
                    Bayar sebelum <strong>{{ $invoice->due_date->isoFormat('D MMMM YYYY') }}</strong> untuk menghindari pemutusan layanan.
                </div>
            </div>

            <script>
            function switchTab(id, el) {
                document.querySelectorAll('.pay-tab').forEach(t => t.classList.remove('active'));
                document.querySelectorAll('.pay-pane').forEach(p => p.classList.remove('active'));
                el.classList.add('active');
                document.getElementById('pane-' + id).classList.add('active');
            }
            function selectBank(code, el) {
                document.querySelectorAll('.bank-chip').forEach(c => c.classList.remove('selected'));
                el.classList.add('selected');
                document.getElementById('bank_code_input').value = code;
            }
            </script>

            @elseif($invoice->status === 'paid')
            <div style="margin-top:24px;padding:16px 20px;background:#f0fdf4;border:1px solid #bbf7d0;border-radius:12px;text-align:center">
                <span style="font-size:24px">&#10004;&#65039;</span>
                <p style="font-size:15px;font-weight:700;color:#15803d;margin-top:6px">Invoice Telah Lunas</p>
                <p style="font-size:12px;color:#6b7280;margin-top:4px">
                    Dibayar pada {{ $invoice->paid_at?->isoFormat('D MMMM YYYY, HH:mm') ?? '—' }}
                    @php $dokuPayment = $invoice->payments->where('method','doku')->first(); @endphp
                    @if($dokuPayment?->gateway)
                    &bull; via <strong>{{ $dokuPayment->gateway }}</strong>
                    @endif
                </p>
            </div>
            @endif

        </div>

        {{-- Footer --}}
        @php $pubFooter = setting('invoice_footer_text', ''); @endphp
        <div class="footer">
            <p>{{ $pubFooter ?: setting('company_name', config('app.name')) . ' · Dikirim otomatis oleh sistem' }}</p>
            <p>{{ now()->isoFormat('D MMM YYYY') }}</p>
        </div>

    </div>
</div>
</body>
</html>
