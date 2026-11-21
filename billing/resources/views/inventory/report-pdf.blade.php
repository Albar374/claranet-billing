<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<style>
    * { font-family: DejaVu Sans, sans-serif; }
    body { font-size: 10px; color: #1f2937; margin: 0; }
    h1 { font-size: 15px; margin: 0 0 2px; }
    .muted { color: #6b7280; }
    .sub { font-size: 9px; color: #6b7280; margin-bottom: 10px; }
    table { width: 100%; border-collapse: collapse; }
    th, td { border: 1px solid #cbd5e1; padding: 4px 6px; }
    th { background: #2563eb; color: #fff; font-size: 9px; text-align: left; }
    .r { text-align: right; }
    .c { text-align: center; }
    tfoot td, .total td { background: #f1f5f9; font-weight: bold; }
    .cards { width: 100%; margin: 8px 0 12px; }
    .cards td { border: 1px solid #e5e7eb; padding: 6px 8px; }
    .card-lbl { font-size: 8px; color: #6b7280; text-transform: uppercase; }
    .card-val { font-size: 13px; font-weight: bold; }
    .section { font-size: 11px; font-weight: bold; margin: 12px 0 4px; }
    .green { color: #059669; }
    .amber { color: #d97706; }
</style>
</head>
<body>
    @php $rp = fn($v) => 'Rp ' . number_format((float) $v, 0, ',', '.'); @endphp

    <h1>Laporan Aset Barang</h1>
    <div class="sub">
        Filter: {{ $filterLabel }} &nbsp;·&nbsp; Dicetak: {{ now()->format('d M Y H:i') }}
    </div>

    {{-- Ringkasan --}}
    <table class="cards">
        <tr>
            <td width="25%"><div class="card-lbl">Jenis Barang</div><div class="card-val">{{ number_format($totalTypes, 0, ',', '.') }}</div></td>
            <td width="25%"><div class="card-lbl">Total Stok</div><div class="card-val">{{ number_format($totalStock, 0, ',', '.') }}</div></td>
            <td width="25%"><div class="card-lbl">Nilai Modal</div><div class="card-val green">{{ $rp($totalCost) }}</div></td>
            <td width="25%"><div class="card-lbl">Nilai Jual</div><div class="card-val amber">{{ $rp($totalSell) }}</div></td>
        </tr>
    </table>

    {{-- Rekap per kategori --}}
    @if($perCategory->isNotEmpty())
    <div class="section">Rekap per Kategori</div>
    <table>
        <thead>
            <tr>
                <th>Kategori</th><th class="r">Jenis</th><th class="r">Stok</th>
                <th class="r">Nilai Modal</th><th class="r">Nilai Jual</th>
            </tr>
        </thead>
        <tbody>
            @foreach($perCategory as $row)
            <tr>
                <td>{{ $catNames[$row->inventory_category_id] ?? 'Tanpa Kategori' }}</td>
                <td class="r">{{ number_format($row->types, 0, ',', '.') }}</td>
                <td class="r">{{ number_format($row->stock, 0, ',', '.') }}</td>
                <td class="r">{{ $rp($row->cost_value) }}</td>
                <td class="r">{{ $rp($row->sell_value) }}</td>
            </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr>
                <td>Total</td>
                <td class="r">{{ number_format($totalTypes, 0, ',', '.') }}</td>
                <td class="r">{{ number_format($totalStock, 0, ',', '.') }}</td>
                <td class="r">{{ $rp($totalCost) }}</td>
                <td class="r">{{ $rp($totalSell) }}</td>
            </tr>
        </tfoot>
    </table>
    @endif

    {{-- Detail barang --}}
    <div class="section">Detail Barang</div>
    <table>
        <thead>
            <tr>
                <th>Kode</th><th>Nama</th><th>Kategori</th><th class="r">Stok</th><th>Satuan</th>
                <th class="r">Harga Modal</th><th class="r">Harga Jual</th>
                <th class="r">Nilai Modal</th><th class="r">Nilai Jual</th>
            </tr>
        </thead>
        <tbody>
            @forelse($items as $it)
            <tr>
                <td>{{ $it->code ?? '—' }}</td>
                <td>{{ $it->name }}@unless($it->is_active) <span class="muted">(nonaktif)</span>@endunless</td>
                <td>{{ $it->category->name ?? 'Tanpa Kategori' }}</td>
                <td class="r">{{ number_format($it->stock_current, 0, ',', '.') }}</td>
                <td>{{ $it->unit ?? '—' }}</td>
                <td class="r">{{ $rp($it->cost_price) }}</td>
                <td class="r">{{ $rp($it->sell_price) }}</td>
                <td class="r">{{ $rp($it->stock_current * $it->cost_price) }}</td>
                <td class="r">{{ $rp($it->stock_current * $it->sell_price) }}</td>
            </tr>
            @empty
            <tr><td colspan="9" class="c muted">Tidak ada barang sesuai filter.</td></tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr class="total">
                <td colspan="3">TOTAL</td>
                <td class="r">{{ number_format($totalStock, 0, ',', '.') }}</td>
                <td></td><td></td><td></td>
                <td class="r">{{ $rp($totalCost) }}</td>
                <td class="r">{{ $rp($totalSell) }}</td>
            </tr>
        </tfoot>
    </table>
</body>
</html>
