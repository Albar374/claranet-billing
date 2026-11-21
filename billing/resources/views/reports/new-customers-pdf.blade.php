<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>Invoice Pelanggan Baru {{ $periodLabel }}</title>
<style>
    * { margin: 0; padding: 0; box-sizing: border-box; }
    body { font-family: Arial, sans-serif; font-size: 11px; color: #1f2937; background: #fff; }
    .page { max-width: 960px; margin: 0 auto; padding: 28px 24px; }
    .header { text-align: center; margin-bottom: 20px; border-bottom: 2px solid #4f46e5; padding-bottom: 14px; }
    .header h1 { font-size: 17px; font-weight: 700; color: #312e81; }
    .header p { font-size: 11px; color: #6b7280; margin-top: 3px; }
    .meta { display: flex; justify-content: space-between; font-size: 10px; color: #6b7280; margin-bottom: 16px; }
    .summary { display: flex; gap: 10px; margin-bottom: 16px; }
    .summary-card { flex: 1; border: 1px solid #e5e7eb; border-radius: 6px; padding: 10px 12px; }
    .summary-card .label { font-size: 9px; color: #6b7280; text-transform: uppercase; letter-spacing: 0.04em; }
    .summary-card .value { font-size: 14px; font-weight: 700; margin-top: 2px; }
    .c-indigo { color: #4f46e5; } .c-green { color: #059669; } .c-red { color: #dc2626; } .c-gray { color: #374151; }
    table { width: 100%; border-collapse: collapse; }
    thead tr { background: #312e81; color: #fff; }
    thead th { padding: 7px 10px; text-align: left; font-size: 10px; font-weight: 600; letter-spacing: 0.04em; text-transform: uppercase; }
    thead th.right { text-align: right; }
    thead th.center { text-align: center; }
    tbody tr:nth-child(even) { background: #f9fafb; }
    tbody td { padding: 6px 10px; border-bottom: 1px solid #f3f4f6; font-size: 11px; vertical-align: middle; }
    tbody td.right { text-align: right; font-family: monospace; }
    tbody td.center { text-align: center; }
    .badge { display: inline-block; padding: 1px 7px; border-radius: 99px; font-size: 9px; font-weight: 600; }
    .badge-paid     { background: #d1fae5; color: #065f46; }
    .badge-unpaid   { background: #fef3c7; color: #92400e; }
    .badge-overdue  { background: #fee2e2; color: #991b1b; }
    .badge-partial  { background: #dbeafe; color: #1e40af; }
    .badge-cancelled{ background: #f3f4f6; color: #6b7280; }
    tfoot tr { background: #312e81; color: #fff; font-weight: 700; }
    tfoot td { padding: 7px 10px; font-size: 11px; }
    tfoot td.right { text-align: right; font-family: monospace; }
    .footer { text-align: center; font-size: 9px; color: #9ca3af; margin-top: 20px; border-top: 1px solid #e5e7eb; padding-top: 10px; }
    @media print {
        body { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    }
</style>
</head>
<body>
<div class="page">

    <div class="header">
        <h1>Laporan Invoice Pelanggan Baru</h1>
        <p>Periode: {{ $periodLabel }}</p>
    </div>

    <div class="meta">
        <span>Dicetak: {{ now()->locale('id')->isoFormat('D MMMM YYYY, HH:mm') }}</span>
        <span>Total {{ $invoices->count() }} invoice</span>
    </div>

    <div class="summary">
        <div class="summary-card">
            <div class="label">Total Invoice</div>
            <div class="value c-indigo">{{ number_format($summary['total']) }}</div>
        </div>
        <div class="summary-card">
            <div class="label">Lunas</div>
            <div class="value c-green">{{ number_format($summary['paid']) }}</div>
        </div>
        <div class="summary-card">
            <div class="label">Belum Bayar</div>
            <div class="value c-red">{{ number_format($summary['unpaid']) }}</div>
        </div>
        <div class="summary-card">
            <div class="label">Total Nominal</div>
            <div class="value c-gray" style="font-size:12px">Rp {{ number_format($summary['total_amount'], 0, ',', '.') }}</div>
        </div>
        <div class="summary-card">
            <div class="label">Terbayar</div>
            <div class="value c-green" style="font-size:12px">Rp {{ number_format($summary['paid_amount'], 0, ',', '.') }}</div>
        </div>
    </div>

    <table>
        <thead>
            <tr>
                <th>No. Invoice</th>
                <th>Pelanggan</th>
                <th>Paket</th>
                <th>Zona</th>
                <th>Periode</th>
                <th class="right">Nominal</th>
                <th class="center">Status</th>
            </tr>
        </thead>
        <tbody>
            @forelse($invoices as $inv)
            @php
                $statusMap = ['paid'=>['badge-paid','Lunas'],'unpaid'=>['badge-unpaid','Belum Bayar'],'overdue'=>['badge-overdue','Jatuh Tempo'],'partial'=>['badge-partial','Sebagian'],'cancelled'=>['badge-cancelled','Dibatalkan']];
                [$bc, $bl] = $statusMap[$inv->status] ?? ['badge-cancelled', ucfirst($inv->status)];
            @endphp
            <tr>
                <td><span style="font-family:monospace;color:#2563eb;font-size:10px">{{ $inv->invoice_number }}</span></td>
                <td>
                    <div style="font-weight:600">{{ $inv->customer->name ?? '-' }}</div>
                    <div style="font-size:9px;color:#9ca3af">{{ $inv->customer->customer_id ?? '' }}</div>
                </td>
                <td>{{ $inv->customer->package->name ?? '-' }}</td>
                <td>{{ $inv->customer->zone->name ?? '-' }}</td>
                <td style="white-space:nowrap">{{ $inv->period_start?->format('d/m/Y') }} &ndash; {{ $inv->period_end?->format('d/m/Y') }}</td>
                <td class="right">Rp {{ number_format($inv->total_amount, 0, ',', '.') }}</td>
                <td class="center"><span class="badge {{ $bc }}">{{ $bl }}</span></td>
            </tr>
            @empty
            <tr>
                <td colspan="7" style="text-align:center;padding:24px;color:#9ca3af">Tidak ada data</td>
            </tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr>
                <td colspan="5">TOTAL</td>
                <td class="right">Rp {{ number_format($summary['total_amount'], 0, ',', '.') }}</td>
                <td class="center">{{ $summary['total'] }} invoice</td>
            </tr>
        </tfoot>
    </table>

    <div class="footer">Laporan ini digenerate otomatis oleh sistem billing.</div>
</div>
<script>window.onload = function() { window.print(); };</script>
</body>
</html>
