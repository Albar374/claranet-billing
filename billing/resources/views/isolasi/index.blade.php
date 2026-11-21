<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Layanan Diisolir — {{ $companyName }}</title>
    @include('partials.favicon')
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }

        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background: #f1f5f9;
            min-height: 100vh;
            color: #1e293b;
        }

        /* ── Header ── */
        .header {
            background: linear-gradient(135deg, {{ $isolirColorFrom }} 0%, {{ $isolirColorTo }} 100%);
            padding: 0;
            position: relative;
            overflow: hidden;
        }
        .header::before {
            content: '';
            position: absolute;
            inset: 0;
            background: url("data:image/svg+xml,%3Csvg width='60' height='60' viewBox='0 0 60 60' xmlns='http://www.w3.org/2000/svg'%3E%3Cg fill='none' fill-rule='evenodd'%3E%3Cg fill='%23ffffff' fill-opacity='0.04'%3E%3Cpath d='M36 34v-4h-2v4h-4v2h4v4h2v-4h4v-2h-4zm0-30V0h-2v4h-4v2h4v4h2V6h4V4h-4zM6 34v-4H4v4H0v2h4v4h2v-4h4v-2H6zM6 4V0H4v4H0v2h4v4h2V6h4V4H6z'/%3E%3C/g%3E%3C/g%3E%3C/svg%3E");
        }
        .header-inner {
            position: relative;
            z-index: 1;
            padding: 28px 20px 24px;
            max-width: 600px;
            margin: 0 auto;
            text-align: center;
        }
        .company-logo {
            width: 64px;
            height: 64px;
            object-fit: contain;
            border-radius: 16px;
            background: white;
            padding: 8px;
            margin: 0 auto 14px;
            display: block;
            box-shadow: 0 4px 16px rgba(0,0,0,0.2);
        }
        .company-name-text {
            font-size: 15px;
            font-weight: 600;
            color: rgba(255,255,255,0.85);
            margin-bottom: 20px;
            letter-spacing: 0.02em;
        }
        .warning-icon {
            width: 72px;
            height: 72px;
            background: rgba(255,255,255,0.15);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 16px;
            border: 2px solid rgba(255,255,255,0.3);
        }
        .warning-icon i { font-size: 32px; color: #fef2f2; }
        .header h1 {
            font-size: 24px;
            font-weight: 800;
            color: white;
            margin-bottom: 8px;
            line-height: 1.3;
        }
        .header p {
            font-size: 14px;
            color: rgba(255,255,255,0.8);
            line-height: 1.6;
        }

        /* ── Content ── */
        .container {
            max-width: 600px;
            margin: 0 auto;
            padding: 24px 16px 48px;
        }

        /* ── Card ── */
        .card {
            background: white;
            border-radius: 20px;
            padding: 24px;
            margin-bottom: 16px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.07), 0 4px 16px rgba(0,0,0,0.04);
            border: 1px solid #f1f5f9;
        }
        .card-title {
            font-size: 13px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            color: #94a3b8;
            margin-bottom: 16px;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .card-title i { font-size: 12px; }

        /* ── Customer Info ── */
        .info-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 10px 0;
            border-bottom: 1px solid #f8fafc;
        }
        .info-row:last-child { border-bottom: none; }
        .info-label {
            font-size: 13px;
            color: #94a3b8;
        }
        .info-value {
            font-size: 13px;
            font-weight: 600;
            color: #1e293b;
            text-align: right;
        }

        /* ── Badge ── */
        .badge {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            padding: 3px 10px;
            border-radius: 99px;
            font-size: 11px;
            font-weight: 700;
        }
        .badge-red { background: #fef2f2; color: #dc2626; }
        .badge-green { background: #f0fdf4; color: #16a34a; }
        .badge-yellow { background: #fffbeb; color: #d97706; }

        /* ── Invoice Item ── */
        .invoice-item {
            border: 1px solid #fee2e2;
            border-radius: 16px;
            padding: 18px;
            margin-bottom: 12px;
            background: #fff5f5;
        }
        .invoice-item:last-child { margin-bottom: 0; }
        .invoice-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 12px;
        }
        .invoice-number {
            font-size: 13px;
            font-weight: 700;
            color: #dc2626;
            font-family: monospace;
        }
        .invoice-period {
            font-size: 12px;
            color: #64748b;
            margin-top: 2px;
        }
        .invoice-amount {
            font-size: 20px;
            font-weight: 800;
            color: #dc2626;
            margin-bottom: 4px;
            text-align: right;
        }
        .invoice-due {
            font-size: 11px;
            color: #ef4444;
            text-align: right;
        }
        .btn-pay {
            display: block;
            width: 100%;
            background: linear-gradient(135deg, #dc2626, #b91c1c);
            color: white;
            text-align: center;
            padding: 13px;
            border-radius: 12px;
            font-size: 14px;
            font-weight: 700;
            text-decoration: none;
            margin-top: 14px;
            transition: opacity 0.15s;
            box-shadow: 0 4px 12px rgba(220,38,38,0.3);
        }
        .btn-pay:hover { opacity: 0.9; }
        .btn-pay i { margin-right: 6px; }

        /* ── No invoice ── */
        .no-invoice {
            text-align: center;
            padding: 24px 0 8px;
            color: #94a3b8;
            font-size: 14px;
        }
        .no-invoice i { font-size: 40px; margin-bottom: 12px; display: block; color: #e2e8f0; }

        /* ── CS Contact ── */
        .btn-wa {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            width: 100%;
            background: linear-gradient(135deg, #16a34a, #15803d);
            color: white;
            padding: 14px;
            border-radius: 14px;
            font-size: 15px;
            font-weight: 700;
            text-decoration: none;
            transition: opacity 0.15s;
            box-shadow: 0 4px 12px rgba(22,163,74,0.3);
        }
        .btn-wa:hover { opacity: 0.9; }
        .btn-wa .wa-icon { font-size: 22px; }

        .contact-info {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 12px 0;
            border-bottom: 1px solid #f1f5f9;
        }
        .contact-info:last-child { border-bottom: none; }
        .contact-icon {
            width: 36px;
            height: 36px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 14px;
            flex-shrink: 0;
        }
        .ci-green { background: #f0fdf4; color: #16a34a; }
        .ci-blue  { background: #eff6ff; color: #2563eb; }
        .ci-gray  { background: #f8fafc; color: #64748b; }
        .contact-text { font-size: 13px; }
        .contact-label { color: #94a3b8; font-size: 11px; }
        .contact-value { font-weight: 600; color: #1e293b; }

        /* ── Steps ── */
        .step {
            display: flex;
            gap: 14px;
            margin-bottom: 16px;
            align-items: flex-start;
        }
        .step:last-child { margin-bottom: 0; }
        .step-num {
            width: 28px;
            height: 28px;
            background: linear-gradient(135deg, {{ $isolirColorFrom }}, {{ $isolirColorTo }});
            color: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 13px;
            font-weight: 800;
            flex-shrink: 0;
            margin-top: 1px;
        }
        .step-text { font-size: 14px; color: #475569; line-height: 1.6; }
        .step-text strong { color: #1e293b; }

        /* ── Footer ── */
        .footer {
            text-align: center;
            padding: 0 20px 32px;
            color: #94a3b8;
            font-size: 12px;
        }
        .footer a { color: #64748b; text-decoration: none; }

        /* ── Not Found ── */
        .not-found-icon {
            text-align: center;
            padding: 12px 0 16px;
        }
        .not-found-icon i { font-size: 56px; color: #e2e8f0; }
        .not-found-title {
            text-align: center;
            font-size: 18px;
            font-weight: 700;
            color: #1e293b;
            margin-bottom: 8px;
        }
        .not-found-sub {
            text-align: center;
            font-size: 13px;
            color: #94a3b8;
            margin-bottom: 20px;
            line-height: 1.6;
        }

        /* ── Responsive tweaks ── */
        @media (min-width: 480px) {
            .header h1 { font-size: 28px; }
            .card { padding: 28px; }
        }
    </style>
</head>
<body>

{{-- Header --}}
<div class="header">
    <div class="header-inner">
        @if($isolirBanner)
        <img src="{{ $isolirBanner }}" alt="Banner" class="company-logo">
        @elseif($companyLogo)
        <img src="{{ $companyLogo }}" alt="{{ $companyName }}" class="company-logo">
        @else
        <p class="company-name-text">{{ $companyName }}</p>
        @endif

        <div class="warning-icon">
            <i class="fas fa-wifi"></i>
        </div>
        <h1>{!! nl2br(e($isolirTitle)) !!}</h1>
        <p style="margin-top:8px">{!! nl2br(e($isolirSubtitle)) !!}</p>
    </div>
</div>

<div class="container">

    @if($customer)

    {{-- Info Pelanggan --}}
    <div class="card">
        <div class="card-title">
            <i class="fas fa-user"></i> Informasi Pelanggan
        </div>
        <div class="info-row">
            <span class="info-label">Nama</span>
            <span class="info-value">{{ $customer->name }}</span>
        </div>
        <div class="info-row">
            <span class="info-label">ID Pelanggan</span>
            <span class="info-value" style="font-family:monospace">{{ $customer->customer_id }}</span>
        </div>
        <div class="info-row">
            <span class="info-label">Paket</span>
            <span class="info-value">{{ $customer->package?->name ?? '-' }}</span>
        </div>
        @if($customer->zone)
        <div class="info-row">
            <span class="info-label">Zona</span>
            <span class="info-value">{{ $customer->zone->name }}</span>
        </div>
        @endif
        <div class="info-row">
            <span class="info-label">Status Layanan</span>
            <span class="info-value">
                <span class="badge badge-red">
                    <i class="fas fa-ban"></i> Diisolir
                </span>
            </span>
        </div>
    </div>

    {{-- Tagihan --}}
    <div class="card">
        <div class="card-title">
            <i class="fas fa-file-invoice-dollar"></i> Tagihan Belum Lunas
        </div>

        @if($invoices->isEmpty())
        <div class="no-invoice">
            <i class="fas fa-check-circle" style="color:#86efac"></i>
            <p>Tidak ada tagihan yang tertunggak.</p>
            <p style="margin-top:6px;font-size:12px">Hubungi CS untuk informasi lebih lanjut.</p>
        </div>
        @else
        @foreach($invoices as $invoice)
        <div class="invoice-item">
            <div class="invoice-header">
                <div>
                    <div class="invoice-number">{{ $invoice->invoice_number }}</div>
                    <div class="invoice-period">
                        @if($invoice->period_start && $invoice->period_end)
                        {{ $invoice->period_start->format('d M Y') }} – {{ $invoice->period_end->format('d M Y') }}
                        @else
                        {{ $invoice->invoice_date?->format('d M Y') }}
                        @endif
                    </div>
                </div>
                <div>
                    <div class="invoice-amount">Rp {{ number_format($invoice->total_amount, 0, ',', '.') }}</div>
                    @if($invoice->due_date)
                    <div class="invoice-due">
                        <i class="fas fa-clock" style="font-size:10px"></i>
                        Jatuh tempo: {{ $invoice->due_date->format('d M Y') }}
                        @if($invoice->due_date->isPast())
                        <span style="font-weight:700"> (TERLAMBAT)</span>
                        @endif
                    </div>
                    @endif
                </div>
            </div>

            @if($invoice->status === 'partial' && $invoice->paid_amount > 0)
            <div style="font-size:12px;color:#64748b;margin-bottom:10px">
                Sudah dibayar: <strong>Rp {{ number_format($invoice->paid_amount, 0, ',', '.') }}</strong>
                &nbsp;|&nbsp; Sisa: <strong style="color:#dc2626">Rp {{ number_format($invoice->total_amount - $invoice->paid_amount, 0, ',', '.') }}</strong>
            </div>
            @endif

            <a href="{{ route('invoices.public.pay', $invoice->public_token) }}" class="btn-pay">
                <i class="fas fa-credit-card"></i> Bayar Sekarang
            </a>
        </div>
        @endforeach
        @endif
    </div>

    @else

    {{-- Customer tidak ditemukan / halaman generik --}}
    <div class="card">
        <div class="not-found-icon"><i class="fas fa-user-slash"></i></div>
        <div class="not-found-title">Layanan Anda Diisolir</div>
        <div class="not-found-sub">
            Akses internet dibatasi karena ada tagihan yang belum dibayar.<br>
            Hubungi Customer Service kami untuk bantuan pembayaran.
        </div>
    </div>

    @endif

    {{-- Cara Memulihkan Layanan --}}
    <div class="card">
        <div class="card-title">
            <i class="fas fa-list-check"></i> Cara Memulihkan Layanan
        </div>
        <div class="step">
            <div class="step-num">1</div>
            <div class="step-text">{!! $isolirStep1 !!}</div>
        </div>
        <div class="step">
            <div class="step-num">2</div>
            <div class="step-text">{!! $isolirStep2 !!}</div>
        </div>
        <div class="step">
            <div class="step-num">3</div>
            <div class="step-text">{!! $isolirStep3 !!}</div>
        </div>
    </div>

    {{-- Hubungi CS --}}
    <div class="card">
        <div class="card-title">
            <i class="fas fa-headset"></i> Hubungi Customer Service
        </div>

        @php
            $waNumber = preg_replace('/\D/', '', $csWhatsapp ?? '');
            $waNumber = $waNumber ? (str_starts_with($waNumber, '0') ? '62' . substr($waNumber, 1) : $waNumber) : null;
            $waMsg    = urlencode("Halo, saya pelanggan {$companyName}" . ($customer ? " atas nama {$customer->name} (ID: {$customer->customer_id})" : '') . ". Layanan saya diisolir, mohon bantuannya.");
        @endphp

        @if($waNumber)
        <a href="https://wa.me/{{ $waNumber }}?text={{ $waMsg }}" target="_blank" class="btn-wa" style="margin-bottom:18px">
            <i class="fab fa-whatsapp wa-icon"></i>
            <span>Chat WhatsApp {{ $csName }}</span>
        </a>
        @endif

        @if($companyPhone)
        <div class="contact-info">
            <div class="contact-icon ci-blue"><i class="fas fa-phone"></i></div>
            <div class="contact-text">
                <div class="contact-label">Telepon</div>
                <div class="contact-value">{{ $companyPhone }}</div>
            </div>
        </div>
        @endif

        @if($companyAddress)
        <div class="contact-info">
            <div class="contact-icon ci-gray"><i class="fas fa-map-marker-alt"></i></div>
            <div class="contact-text">
                <div class="contact-label">Alamat Kantor</div>
                <div class="contact-value">{{ $companyAddress }}</div>
            </div>
        </div>
        @endif
    </div>

</div>

<div class="footer">
    @if($isolirFooterText)
    <p>{{ $isolirFooterText }}</p>
    @else
    <p>&copy; {{ date('Y') }} {{ $companyName }}. Semua hak dilindungi.</p>
    @endif
    @if($customer)
    <p style="margin-top:6px"><a href="{{ url('/isolir/' . $customer->customer_id) }}">Muat ulang halaman ini</a></p>
    @endif
</div>

</body>
</html>
