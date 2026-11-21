<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Pelanggan Tanpa Invoice — {{ $periodLabel }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 9pt; color: #333; }
        h1 { font-size: 14pt; margin: 0 0 4px 0; }
        .meta { font-size: 9pt; color: #666; margin-bottom: 10px; }
        table { width: 100%; border-collapse: collapse; }
        th { background: #1e40af; color: #fff; padding: 6px 5px; text-align: left; font-size: 8pt; }
        td { padding: 5px; border-bottom: 1px solid #e5e7eb; font-size: 8pt; }
        tr:nth-child(even) { background: #f9fafb; }
        .right { text-align: right; }
        .center { text-align: center; }
        .small { font-size: 7pt; color: #666; }
        .footer { margin-top: 10px; font-size: 7pt; color: #888; text-align: right; }
    </style>
</head>
<body>
    <h1>Pelanggan Tanpa Invoice</h1>
    <div class="meta">
        Periode: <strong>{{ $periodLabel }}</strong> · Total: <strong>{{ $customers->count() }} pelanggan</strong>
        @if($filterInfo)
            <br>Filter: {{ $filterInfo }}
        @endif
    </div>

    <table>
        <thead>
            <tr>
                <th width="3%">No</th>
                <th width="11%">ID Pelanggan</th>
                <th width="20%">Nama</th>
                <th width="12%">WhatsApp</th>
                <th width="16%">Paket</th>
                <th width="11%" class="right">Harga</th>
                <th width="18%">Reseller</th>
                <th width="9%" class="center">DB</th>
            </tr>
        </thead>
        <tbody>
            @forelse($customers as $i => $c)
            <tr>
                <td class="center">{{ $i + 1 }}</td>
                <td>{{ $c->customer_id }}</td>
                <td>{{ $c->name }}</td>
                <td class="small">{{ $c->whatsapp }}</td>
                <td>{{ $c->package?->name ?? '-' }}</td>
                <td class="right">Rp {{ number_format((float)($c->package?->price ?? 0), 0, ',', '.') }}</td>
                <td class="small">{{ $c->reseller?->name ?? 'Admin / ISP' }}</td>
                <td class="center small">{{ $c->_db === 'mysql_b' ? 'Co. B' : 'Co. A' }}</td>
            </tr>
            @empty
            <tr><td colspan="8" class="center" style="padding:20px;">Tidak ada data.</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="footer">
        Dicetak: {{ now()->locale('id')->isoFormat('D MMMM YYYY HH:mm') }}
    </div>
</body>
</html>
