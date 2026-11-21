<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Laporan Pendapatan {{ $from }} s/d {{ $to }}</title>
<style>
    * { margin: 0; padding: 0; box-sizing: border-box; }
    body { font-family: Arial, sans-serif; font-size: 12px; color: #1f2937; background: #fff; }
    .page { max-width: 800px; margin: 0 auto; padding: 32px 24px; }
    .header { text-align: center; margin-bottom: 24px; border-bottom: 2px solid #1e40af; padding-bottom: 16px; }
    .header h1 { font-size: 18px; font-weight: 700; color: #1e3a8a; }
    .header p { font-size: 12px; color: #6b7280; margin-top: 4px; }
    .meta { display: flex; justify-content: space-between; font-size: 11px; color: #6b7280; margin-bottom: 20px; }
    table { width: 100%; border-collapse: collapse; margin-bottom: 20px; }
    thead tr { background: #1e3a8a; color: #fff; }
    thead th { padding: 8px 12px; text-align: left; font-size: 11px; font-weight: 600; letter-spacing: 0.05em; text-transform: uppercase; }
    thead th:not(:first-child) { text-align: right; }
    tbody tr:nth-child(even) { background: #f8fafc; }
    tbody tr:hover { background: #eff6ff; }
    tbody td { padding: 7px 12px; border-bottom: 1px solid #e5e7eb; font-size: 12px; }
    tbody td:not(:first-child) { text-align: right; font-family: monospace; }
    tfoot tr { background: #1e3a8a; color: #fff; font-weight: 700; }
    tfoot td { padding: 9px 12px; font-size: 12px; }
    tfoot td:not(:first-child) { text-align: right; font-family: monospace; }
    .summary { display: flex; gap: 12px; margin-bottom: 20px; }
    .summary-card { flex: 1; border: 1px solid #e5e7eb; border-radius: 8px; padding: 12px; }
    .summary-card .label { font-size: 10px; color: #6b7280; text-transform: uppercase; letter-spacing: 0.05em; }
    .summary-card .value { font-size: 14px; font-weight: 700; margin-top: 2px; font-family: monospace; }
    .c-indigo { color: #4f46e5; } .c-green { color: #059669; } .c-blue { color: #2563eb; } .c-amber { color: #d97706; }
    .footer { text-align: center; font-size: 10px; color: #9ca3af; margin-top: 24px; border-top: 1px solid #e5e7eb; padding-top: 12px; }
    @media print {
        body { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        .no-print { display: none; }
    }
</style>
</head>
<body>
<div class="page">

    <div class="header">
        <h1>Laporan Pendapatan</h1>
        <p>Periode: {{ \Carbon\Carbon::parse($from)->locale('id')->isoFormat('D MMMM YYYY') }} &ndash; {{ \Carbon\Carbon::parse($to)->locale('id')->isoFormat('D MMMM YYYY') }}</p>
    </div>

    <div class="meta">
        <span>Dicetak: {{ now()->locale('id')->isoFormat('D MMMM YYYY, HH:mm') }}</span>
        <span>Total {{ count($monthlyData) }} bulan</span>
    </div>

    <!-- Summary Cards -->
    <div class="summary">
        <div class="summary-card">
            <div class="label">Total Pendapatan</div>
            <div class="value c-indigo">Rp {{ number_format($sumTotal, 0, ',', '.') }}</div>
        </div>
        <div class="summary-card">
            <div class="label">Cash</div>
            <div class="value c-green">Rp {{ number_format($sumCash, 0, ',', '.') }}</div>
        </div>
        <div class="summary-card">
            <div class="label">Transfer</div>
            <div class="value c-blue">Rp {{ number_format($sumTransfer, 0, ',', '.') }}</div>
        </div>
        <div class="summary-card">
            <div class="label">Doku</div>
            <div class="value c-amber">Rp {{ number_format($sumDoku, 0, ',', '.') }}</div>
        </div>
    </div>

    <!-- Table -->
    <table>
        <thead>
            <tr>
                <th>Bulan</th>
                <th>Cash</th>
                <th>Transfer</th>
                <th>Doku</th>
                <th>Total</th>
            </tr>
        </thead>
        <tbody>
            @foreach($monthlyData as $row)
            <tr>
                <td>{{ $row['label'] }}</td>
                <td>Rp {{ number_format($row['cash'], 0, ',', '.') }}</td>
                <td>Rp {{ number_format($row['transfer'], 0, ',', '.') }}</td>
                <td>Rp {{ number_format($row['doku'], 0, ',', '.') }}</td>
                <td><strong>Rp {{ number_format($row['total'], 0, ',', '.') }}</strong></td>
            </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr>
                <td>TOTAL</td>
                <td>Rp {{ number_format($sumCash, 0, ',', '.') }}</td>
                <td>Rp {{ number_format($sumTransfer, 0, ',', '.') }}</td>
                <td>Rp {{ number_format($sumDoku, 0, ',', '.') }}</td>
                <td>Rp {{ number_format($sumTotal, 0, ',', '.') }}</td>
            </tr>
        </tfoot>
    </table>

    <div class="footer">
        Laporan ini digenerate otomatis oleh sistem billing.
    </div>

</div>

<script>
window.onload = function() { window.print(); };
</script>
</body>
</html>
