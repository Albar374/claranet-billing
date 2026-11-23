@php
    $data = is_array($data ?? null) ? $data : [];
    $downloadUrl = $downloadUrl ?? null;
    $tc = setting('invoice_theme_color', '#1e40af') ?: '#1e40af';

    $rp = function ($v) { return 'Rp ' . number_format((float) ($v ?? 0), 0, ',', '.'); };
    $num = function ($v) { return number_format((float) ($v ?? 0), 0, ',', '.'); };
    $pct = function ($v) { return $v === null || $v === '' ? '-' : number_format((float) $v, 1, ',', '.') . '%'; };
    $dt = function ($v, $f = 'd/m/Y') {
        try { $c = \Carbon\Carbon::make($v); return $c ? $c->format($f) : '-'; } catch (\Throwable $e) { return '-'; }
    };

    $period      = ($data['period'] ?? 'weekly') === 'monthly' ? 'monthly' : 'weekly';
    $title       = $period === 'monthly' ? 'Laporan Owner Bulanan' : 'Laporan Owner Mingguan';
    $companyName = $data['company_name'] ?? config('app.name');
    $periodLabel = $data['period_label'] ?? '';
    $prevLabel   = $data['prev_label'] ?? 'periode lalu';

    $revenue   = (array) ($data['revenue'] ?? []);
    $invoices  = (array) ($data['invoices'] ?? []);
    $arrears   = (array) ($data['arrears'] ?? []);
    $customers = (array) ($data['customers'] ?? []);
    $tickets   = (array) ($data['tickets'] ?? []);
    $incidents = (array) ($data['incidents'] ?? []);
    $highlights = array_values(array_filter((array) ($data['highlights'] ?? []), fn ($h) => is_string($h) && trim($h) !== ''));

    $change = $revenue['change_pct'] ?? null;
    if ($change === null) { $chgTxt = 'Tidak ada pembanding'; $chgColor = '#6b7280'; }
    elseif ((float) $change > 0) { $chgTxt = '▲ ' . $pct(abs((float) $change)) . ' vs ' . $prevLabel; $chgColor = '#15803d'; }
    elseif ((float) $change < 0) { $chgTxt = '▼ ' . $pct(abs((float) $change)) . ' vs ' . $prevLabel; $chgColor = '#b91c1c'; }
    else { $chgTxt = 'Sama dengan ' . $prevLabel; $chgColor = '#6b7280'; }

    $net = (int) ($customers['net_change'] ?? 0);
    $netTxt = ($net > 0 ? '+' : '') . $num($net) . ' bersih';
    $netColor = $net > 0 ? '#15803d' : ($net < 0 ? '#b91c1c' : '#6b7280');

    $kpis = [
        ['Pendapatan', $rp($revenue['total'] ?? 0), $chgTxt, $chgColor],
        ['Tingkat koleksi', $pct($invoices['collection_rate'] ?? null), $num($invoices['paid_count'] ?? 0) . ' dari ' . $num($invoices['issued_count'] ?? 0) . ' tagihan lunas', '#6b7280'],
        ['Tunggakan', $rp($arrears['total_amount'] ?? 0), $num($arrears['customer_count'] ?? 0) . ' pelanggan', '#6b7280'],
        ['Pelanggan aktif', $num($customers['active'] ?? 0), $netTxt, $netColor],
    ];
    $font = "font-family:Arial,Helvetica,sans-serif;";
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>{{ $title }} - {{ $periodLabel }}</title>
</head>
<body style="margin:0;padding:0;background:#f3f4f6;{{ $font }}">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#f3f4f6;">
    <tr>
        <td align="center" style="padding:20px 10px;">
            <table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0" style="width:100%;max-width:600px;background:#ffffff;border-radius:8px;overflow:hidden;border:1px solid #e5e7eb;">
                {{-- Header --}}
                <tr>
                    <td style="background:{{ $tc }};padding:18px 22px;{{ $font }}">
                        <div style="font-size:13px;color:#ffffff;opacity:0.85;">{{ $companyName }}</div>
                        <div style="font-size:20px;font-weight:bold;color:#ffffff;margin-top:2px;">{{ $title }}</div>
                        <div style="font-size:13px;color:#ffffff;margin-top:4px;">
                            {{ $periodLabel }} ({{ $dt($data['start'] ?? null) }} – {{ $dt($data['end'] ?? null) }})
                        </div>
                    </td>
                </tr>

                {{-- KPI --}}
                <tr>
                    <td style="padding:18px 16px 6px;">
                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                            @foreach(array_chunk($kpis, 2) as $row)
                            <tr>
                                @foreach($row as [$label, $val, $sub, $subColor])
                                <td width="50%" valign="top" style="padding:6px;">
                                    <div style="border:1px solid #e5e7eb;border-radius:6px;background:#f9fafb;padding:10px 12px;{{ $font }}">
                                        <div style="font-size:11px;color:#6b7280;text-transform:uppercase;">{{ $label }}</div>
                                        <div style="font-size:18px;font-weight:bold;color:#111827;margin:3px 0;">{{ $val }}</div>
                                        <div style="font-size:12px;color:{{ $subColor }};">{{ $sub }}</div>
                                    </div>
                                </td>
                                @endforeach
                            </tr>
                            @endforeach
                        </table>
                    </td>
                </tr>

                {{-- Highlight --}}
                @if(count($highlights))
                <tr>
                    <td style="padding:8px 22px;">
                        <div style="border:1px solid #fcd34d;background:#fffbeb;border-radius:6px;padding:10px 14px;{{ $font }}">
                            <div style="font-size:13px;font-weight:bold;color:#92400e;margin-bottom:4px;">Sorotan periode ini</div>
                            <ul style="margin:0;padding-left:18px;font-size:13px;color:#374151;line-height:1.5;">
                                @foreach($highlights as $h)
                                <li>{{ $h }}</li>
                                @endforeach
                            </ul>
                        </div>
                    </td>
                </tr>
                @endif

                {{-- Ringkasan lain --}}
                <tr>
                    <td style="padding:8px 22px;{{ $font }}">
                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="font-size:13px;color:#374151;">
                            <tr>
                                <td style="padding:5px 0;border-bottom:1px solid #f3f4f6;">Pelanggan baru / berhenti</td>
                                <td align="right" style="padding:5px 0;border-bottom:1px solid #f3f4f6;"><b style="color:#15803d;">+{{ $num($customers['new'] ?? 0) }}</b> / <b style="color:#b91c1c;">-{{ $num($customers['stopped'] ?? 0) }}</b></td>
                            </tr>
                            <tr>
                                <td style="padding:5px 0;border-bottom:1px solid #f3f4f6;">Tagihan terbit</td>
                                <td align="right" style="padding:5px 0;border-bottom:1px solid #f3f4f6;"><b>{{ $num($invoices['issued_count'] ?? 0) }}</b> ({{ $rp($invoices['issued_amount'] ?? 0) }})</td>
                            </tr>
                            <tr>
                                <td style="padding:5px 0;border-bottom:1px solid #f3f4f6;">Tiket dibuka / selesai</td>
                                <td align="right" style="padding:5px 0;border-bottom:1px solid #f3f4f6;"><b>{{ $num($tickets['opened'] ?? 0) }}</b> / <b>{{ $num($tickets['closed'] ?? 0) }}</b></td>
                            </tr>
                            <tr>
                                <td style="padding:5px 0;">Insiden gangguan massal</td>
                                <td align="right" style="padding:5px 0;"><b>{{ $num($incidents['count'] ?? 0) }}</b></td>
                            </tr>
                        </table>
                    </td>
                </tr>

                {{-- Tombol --}}
                <tr>
                    <td align="center" style="padding:16px 22px 6px;{{ $font }}">
                        @if($downloadUrl)
                        <a href="{{ $downloadUrl }}" target="_blank"
                           style="display:inline-block;background:{{ $tc }};color:#ffffff;text-decoration:none;font-size:14px;font-weight:bold;padding:11px 26px;border-radius:6px;">
                            Unduh PDF
                        </a>
                        @endif
                        <p style="font-size:12px;color:#6b7280;margin:10px 0 0;">
                            Laporan lengkap (pendapatan per metode, tunggakan, pelanggan, tiket, insiden) terlampir dalam file PDF.
                        </p>
                    </td>
                </tr>

                {{-- Footer --}}
                <tr>
                    <td style="padding:14px 22px 18px;border-top:1px solid #f3f4f6;{{ $font }}">
                        <p style="font-size:11px;color:#9ca3af;margin:0;">
                            Email ini dikirim otomatis oleh sistem billing {{ $companyName }} pada {{ $dt($data['generated_at'] ?? now(), 'd/m/Y H:i') }}.
                        </p>
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>
