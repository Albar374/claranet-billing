@extends('layouts.app')
@section('title', 'Laporan Barang')
@section('breadcrumb')
<span class="text-gray-400"><i class="fas fa-chart-pie mr-1"></i> Inventaris</span>
<span class="text-gray-300 mx-2">/</span>
<span class="text-gray-600">Laporan Barang</span>
@endsection

@section('content')
@php
    $rp = fn($v) => 'Rp ' . number_format((float) $v, 0, ',', '.');
@endphp
<div class="space-y-4">

    @php $expF = request()->only(['search','category','status','stock']); @endphp
    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-xl font-bold text-gray-800">Laporan Aset Barang</h1>
            <span class="text-xs text-gray-400">Nilai dihitung dari stok saat ini × harga</span>
        </div>
        <div class="flex items-center gap-2">
            <a href="{{ route('inventory.report.export', array_merge($expF, ['format' => 'excel'])) }}"
               class="inline-flex items-center gap-1.5 px-3 py-2 bg-emerald-600 text-white text-xs font-medium rounded-lg hover:bg-emerald-700">
                <i class="fas fa-file-excel"></i> Export Excel
            </a>
            <a href="{{ route('inventory.report.export', array_merge($expF, ['format' => 'pdf'])) }}"
               class="inline-flex items-center gap-1.5 px-3 py-2 bg-red-600 text-white text-xs font-medium rounded-lg hover:bg-red-700">
                <i class="fas fa-file-pdf"></i> Export PDF
            </a>
        </div>
    </div>

    {{-- Kartu ringkasan --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4">
            <p class="text-[11px] font-semibold text-gray-400 uppercase tracking-wide mb-1"><i class="fas fa-boxes-stacked mr-1 text-blue-400"></i>Jenis Barang</p>
            <p class="text-2xl font-bold text-gray-800">{{ number_format($totalTypes, 0, ',', '.') }}</p>
        </div>
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4">
            <p class="text-[11px] font-semibold text-gray-400 uppercase tracking-wide mb-1"><i class="fas fa-cubes mr-1 text-indigo-400"></i>Total Stok</p>
            <p class="text-2xl font-bold text-gray-800">{{ number_format($totalStock, 0, ',', '.') }}</p>
        </div>
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4">
            <p class="text-[11px] font-semibold text-gray-400 uppercase tracking-wide mb-1"><i class="fas fa-wallet mr-1 text-emerald-500"></i>Nilai Modal</p>
            <p class="text-xl font-bold text-emerald-600">{{ $rp($totalCost) }}</p>
        </div>
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4">
            <p class="text-[11px] font-semibold text-gray-400 uppercase tracking-wide mb-1"><i class="fas fa-tags mr-1 text-amber-500"></i>Nilai Jual</p>
            <p class="text-xl font-bold text-amber-600">{{ $rp($totalSell) }}</p>
        </div>
    </div>

    {{-- Filter --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-3">
        <form method="GET" action="{{ route('inventory.report') }}" class="flex items-end gap-2 flex-wrap">
            <div class="flex items-center gap-2 px-3 py-1.5 bg-gray-50 rounded-lg border border-gray-200 flex-1 min-w-[200px]">
                <i class="fas fa-search text-gray-400 text-xs"></i>
                <input type="text" name="search" value="{{ request('search') }}" placeholder="Cari nama / kode barang…"
                       class="flex-1 bg-transparent text-sm text-gray-700 placeholder-gray-400 focus:outline-none min-w-0">
            </div>
            <select name="category" onchange="this.form.submit()" class="text-sm border border-gray-200 rounded-lg px-2 py-1.5 bg-white text-gray-600">
                <option value="">Semua Kategori</option>
                @foreach($categories as $cat)
                    <option value="{{ $cat->id }}" @selected((string)request('category')===(string)$cat->id)>{{ $cat->name }}</option>
                @endforeach
            </select>
            <select name="status" onchange="this.form.submit()" class="text-sm border border-gray-200 rounded-lg px-2 py-1.5 bg-white text-gray-600">
                <option value="">Semua Status</option>
                <option value="active"   @selected(request('status')==='active')>Aktif</option>
                <option value="inactive" @selected(request('status')==='inactive')>Nonaktif</option>
            </select>
            <select name="stock" onchange="this.form.submit()" class="text-sm border border-gray-200 rounded-lg px-2 py-1.5 bg-white text-gray-600">
                <option value="">Semua Stok</option>
                <option value="in"  @selected(request('stock')==='in')>Ada Stok</option>
                <option value="low" @selected(request('stock')==='low')>Stok Menipis</option>
                <option value="out" @selected(request('stock')==='out')>Stok Habis</option>
            </select>
            <button type="submit" class="px-3 py-1.5 bg-blue-600 text-white text-xs font-medium rounded-lg hover:bg-blue-700">Filter</button>
            <a href="{{ route('inventory.report') }}" class="text-xs text-gray-500 hover:text-gray-700">Reset</a>
        </form>
    </div>

    {{-- Rekap per kategori --}}
    @if($perCategory->isNotEmpty())
    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
        <div class="px-4 py-2.5 border-b border-gray-100"><h3 class="text-sm font-semibold text-gray-700"><i class="fas fa-layer-group mr-1.5 text-gray-400"></i>Rekap per Kategori</h3></div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-gray-500 text-xs uppercase">
                    <tr>
                        <th class="px-4 py-2 text-left">Kategori</th>
                        <th class="px-4 py-2 text-right">Jenis</th>
                        <th class="px-4 py-2 text-right">Stok</th>
                        <th class="px-4 py-2 text-right">Nilai Modal</th>
                        <th class="px-4 py-2 text-right">Nilai Jual</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach($perCategory as $row)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-2 text-gray-700">{{ $catNames[$row->inventory_category_id] ?? 'Tanpa Kategori' }}</td>
                        <td class="px-4 py-2 text-right text-gray-600">{{ number_format($row->types, 0, ',', '.') }}</td>
                        <td class="px-4 py-2 text-right text-gray-600">{{ number_format($row->stock, 0, ',', '.') }}</td>
                        <td class="px-4 py-2 text-right text-emerald-600">{{ $rp($row->cost_value) }}</td>
                        <td class="px-4 py-2 text-right text-amber-600">{{ $rp($row->sell_value) }}</td>
                    </tr>
                    @endforeach
                </tbody>
                <tfoot class="bg-gray-50 font-semibold text-gray-800">
                    <tr>
                        <td class="px-4 py-2">Total</td>
                        <td class="px-4 py-2 text-right">{{ number_format($totalTypes, 0, ',', '.') }}</td>
                        <td class="px-4 py-2 text-right">{{ number_format($totalStock, 0, ',', '.') }}</td>
                        <td class="px-4 py-2 text-right text-emerald-700">{{ $rp($totalCost) }}</td>
                        <td class="px-4 py-2 text-right text-amber-700">{{ $rp($totalSell) }}</td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
    @endif

    {{-- Detail barang --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
        <div class="px-4 py-2.5 border-b border-gray-100 flex items-center justify-between flex-wrap gap-2">
            <h3 class="text-sm font-semibold text-gray-700"><i class="fas fa-list mr-1.5 text-gray-400"></i>Detail Barang</h3>
            <form method="GET" action="{{ route('inventory.report') }}" class="flex items-center gap-1.5">
                @foreach(['search','category','status','stock'] as $f)
                    @if(request($f))<input type="hidden" name="{{ $f }}" value="{{ request($f) }}">@endif
                @endforeach
                <label class="text-xs text-gray-500">Tampil</label>
                <select name="per_page" onchange="this.form.submit()" class="text-xs border border-gray-200 rounded-lg px-2 py-1 bg-white text-gray-600">
                    @foreach([20,50,100,250,500] as $pp)
                        <option value="{{ $pp }}" @selected((int)request('per_page',50)===$pp)>{{ $pp }}</option>
                    @endforeach
                </select>
            </form>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-gray-500 text-xs uppercase">
                    <tr>
                        <th class="px-4 py-2 text-left">Kode</th>
                        <th class="px-4 py-2 text-left">Nama</th>
                        <th class="px-4 py-2 text-left">Kategori</th>
                        <th class="px-4 py-2 text-right">Stok</th>
                        <th class="px-4 py-2 text-left">Satuan</th>
                        <th class="px-4 py-2 text-right">Harga Modal</th>
                        <th class="px-4 py-2 text-right">Harga Jual</th>
                        <th class="px-4 py-2 text-right">Nilai Modal</th>
                        <th class="px-4 py-2 text-right">Nilai Jual</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($items as $it)
                    <tr class="hover:bg-gray-50 {{ $it->stock_current <= 0 ? 'bg-red-50/40' : '' }}">
                        <td class="px-4 py-2 font-mono text-xs text-gray-500">{{ $it->code ?? '—' }}</td>
                        <td class="px-4 py-2 text-gray-800 font-medium">
                            {{ $it->name }}
                            @unless($it->is_active)<span class="ml-1 text-[10px] px-1.5 py-0.5 bg-gray-100 text-gray-500 rounded">nonaktif</span>@endunless
                        </td>
                        <td class="px-4 py-2 text-gray-600 text-xs">{{ $it->category->name ?? 'Tanpa Kategori' }}</td>
                        <td class="px-4 py-2 text-right {{ $it->stock_current <= $it->stock_minimum ? 'text-red-600 font-semibold' : 'text-gray-700' }}">{{ number_format($it->stock_current, 0, ',', '.') }}</td>
                        <td class="px-4 py-2 text-gray-500 text-xs">{{ $it->unit ?? '—' }}</td>
                        <td class="px-4 py-2 text-right text-gray-500">{{ $rp($it->cost_price) }}</td>
                        <td class="px-4 py-2 text-right text-gray-500">{{ $rp($it->sell_price) }}</td>
                        <td class="px-4 py-2 text-right text-emerald-600 font-medium">{{ $rp($it->stock_current * $it->cost_price) }}</td>
                        <td class="px-4 py-2 text-right text-amber-600 font-medium">{{ $rp($it->stock_current * $it->sell_price) }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="9" class="px-4 py-12 text-center text-gray-400"><i class="fas fa-box-open text-3xl mb-2 block"></i>Tidak ada barang sesuai filter.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="px-4 py-3 border-t border-gray-100">
            {{ $items->links() }}
        </div>
    </div>
</div>
@endsection
