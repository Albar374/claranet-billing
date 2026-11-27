@php
    $badge = [
        'draft'     => ['bg-gray-100 text-gray-600', 'Draft'],
        'ordered'   => ['bg-blue-100 text-blue-700', 'Dipesan'],
        'received'  => ['bg-green-100 text-green-700', 'Diterima'],
        'cancelled' => ['bg-red-100 text-red-600', 'Dibatalkan'],
    ];
    [$bc, $bl] = $badge[$d->status] ?? $badge['draft'];
    $total = $rows->sum(fn ($r) => (int) $r->qty * (float) $r->unit_price);
    $open = in_array($d->status, ['draft', 'ordered'], true);
    $fmt = fn ($v) => $v ? \Illuminate\Support\Carbon::parse($v)->format('d M Y, H:i') : null;
@endphp
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $d->number }}</title>
    <style>
        body { font-family: Arial, sans-serif; font-size: 12px; color: #111; margin: 24px; background: #fff; }
        h1 { font-size: 18px; margin: 0 0 4px; }
        table { width: 100%; border-collapse: collapse; margin-top: 12px; }
        th, td { border: 1px solid #ccc; padding: 6px 8px; text-align: left; }
        th { background: #f3f4f6; }
        .r { text-align: right; }
        .muted { color: #555; }
        @media print { .noprint { display: none; } }
    </style>
</head>
<body>
    <button class="noprint" onclick="window.print()">Cetak</button>
    <h1>Draft Pembelian {{ $d->number }}</h1>
    <div class="muted">{{ setting('app_name', config('app.name')) }} · Dibuat {{ $fmt($d->created_at) }}@if($creator) oleh {{ $creator }}@endif · Status: {{ $bl }}</div>
    @if($d->supplier_name)<div>Supplier: <b>{{ $d->supplier_name }}</b></div>@endif
    @if($d->notes)<div>Catatan: {{ $d->notes }}</div>@endif
    <table>
        <thead><tr><th>#</th><th>Kode</th><th>Barang</th><th class="r">Jumlah</th><th>Satuan</th><th class="r">Harga</th><th class="r">Subtotal</th></tr></thead>
        <tbody>
        @foreach($rows as $i => $r)
            <tr><td>{{ $i + 1 }}</td><td>{{ $r->item_code }}</td><td>{{ $r->item_name }}</td><td class="r">{{ $r->qty }}</td><td>{{ $r->unit }}</td>
                <td class="r">{{ number_format((float) $r->unit_price, 0, ',', '.') }}</td><td class="r">{{ number_format((int) $r->qty * (float) $r->unit_price, 0, ',', '.') }}</td></tr>
        @endforeach
        <tr><th colspan="6" class="r">Total perkiraan</th><th class="r">Rp {{ number_format($total, 0, ',', '.') }}</th></tr>
        </tbody>
    </table>
</body>
</html>
