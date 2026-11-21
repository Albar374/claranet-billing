@extends('layouts.staff-portal', ['portal' => 'gudang'])
@section('title', 'Rekap Barang')
@section('header', 'Rekap Barang')

@section('content')
@php
    $months = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
               'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    $cards = [
        ['label' => 'Barang Masuk',       'val' => $stats['in'],      'icon' => 'fa-circle-down',           'color' => 'emerald'],
        ['label' => 'Barang Keluar',      'val' => $stats['out'],     'icon' => 'fa-circle-up',             'color' => 'blue'],
        ['label' => 'Barang Rusak',       'val' => $stats['damaged'], 'icon' => 'fa-triangle-exclamation',  'color' => 'red'],
        ['label' => 'Barang Perlu Dicek', 'val' => $stats['check'],   'icon' => 'fa-magnifying-glass',      'color' => 'amber'],
    ];
    $cmap = [
        'emerald' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
        'blue'    => 'bg-blue-50 text-blue-700 border-blue-200',
        'red'     => 'bg-red-50 text-red-700 border-red-200',
        'amber'   => 'bg-amber-50 text-amber-700 border-amber-200',
    ];
@endphp

<div class="bg-white rounded-xl border border-gray-200 shadow-sm mb-4">
    <div class="px-5 py-3 border-b border-gray-100">
        <h2 class="font-semibold flex items-center gap-2">
            <i class="fas fa-chart-pie text-blue-600"></i> Rekap Pergerakan Barang
        </h2>
        <p class="text-xs text-gray-500 mt-0.5">Periode: <span class="font-semibold text-gray-700">{{ $periodLabel }}</span></p>
    </div>

    {{-- Filter periode --}}
    <form method="GET" x-data="{ period: '{{ $mode }}' }" class="p-4 flex flex-wrap items-end gap-2">
        <div>
            <label class="block text-xs text-gray-500 mb-1">Filter</label>
            <select name="period" x-model="period" data-no-search
                    class="border border-gray-300 rounded-lg px-3 py-1.5 text-sm">
                <option value="date">Per Tanggal</option>
                <option value="month">Per Bulan</option>
                <option value="year">Per Tahun</option>
                <option value="range">Rentang Tanggal</option>
            </select>
        </div>

        {{-- Per tanggal --}}
        <div x-show="period === 'date'" x-cloak>
            <label class="block text-xs text-gray-500 mb-1">Tanggal</label>
            <input type="date" name="date" :disabled="period !== 'date'"
                   value="{{ request('date', date('Y-m-d')) }}"
                   class="border border-gray-300 rounded-lg px-3 py-1.5 text-sm">
        </div>

        {{-- Per bulan (bulan + tahun) --}}
        <div x-show="period === 'month'" x-cloak>
            <label class="block text-xs text-gray-500 mb-1">Bulan</label>
            <select name="month" :disabled="period !== 'month'" data-no-search
                    class="border border-gray-300 rounded-lg px-3 py-1.5 text-sm">
                @foreach ($months as $num => $name)
                    <option value="{{ $num }}" @selected((int) request('month', date('n')) === $num)>{{ $name }}</option>
                @endforeach
            </select>
        </div>

        {{-- Tahun (dipakai mode bulan & tahun) --}}
        <div x-show="period === 'month' || period === 'year'" x-cloak>
            <label class="block text-xs text-gray-500 mb-1">Tahun</label>
            <select name="year" :disabled="period !== 'month' && period !== 'year'" data-no-search
                    class="border border-gray-300 rounded-lg px-3 py-1.5 text-sm">
                @foreach ($years as $y)
                    <option value="{{ $y }}" @selected((int) request('year', date('Y')) === $y)>{{ $y }}</option>
                @endforeach
            </select>
        </div>

        {{-- Rentang tanggal --}}
        <div x-show="period === 'range'" x-cloak class="flex items-end gap-2">
            <div>
                <label class="block text-xs text-gray-500 mb-1">Dari</label>
                <input type="date" name="date_from" :disabled="period !== 'range'"
                       value="{{ request('date_from') }}"
                       class="border border-gray-300 rounded-lg px-3 py-1.5 text-sm">
            </div>
            <div>
                <label class="block text-xs text-gray-500 mb-1">Sampai</label>
                <input type="date" name="date_to" :disabled="period !== 'range'"
                       value="{{ request('date_to') }}"
                       class="border border-gray-300 rounded-lg px-3 py-1.5 text-sm">
            </div>
        </div>

        <div class="flex-1 min-w-[160px]">
            <label class="block text-xs text-gray-500 mb-1">Cari barang</label>
            <input type="text" name="q" value="{{ request('q') }}" placeholder="Nama / kode…"
                   class="w-full border border-gray-300 rounded-lg px-3 py-1.5 text-sm">
        </div>

        <button class="px-3 py-1.5 rounded-lg bg-gray-700 text-white text-sm hover:bg-gray-800">
            <i class="fas fa-filter"></i> Terapkan
        </button>
        <a href="{{ url()->current() }}" class="px-3 py-1.5 rounded-lg border border-gray-300 text-sm hover:bg-gray-50">Reset</a>
    </form>
</div>

{{-- Kartu total --}}
<div class="grid grid-cols-2 lg:grid-cols-4 gap-3 mb-4">
    @foreach ($cards as $c)
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-4">
            <div class="flex items-center justify-between">
                <span class="text-xs font-medium text-gray-500">{{ $c['label'] }}</span>
                <span class="w-8 h-8 rounded-lg border flex items-center justify-center {{ $cmap[$c['color']] }}">
                    <i class="fas {{ $c['icon'] }} text-sm"></i>
                </span>
            </div>
            <div class="mt-2 text-2xl font-bold text-gray-800">{{ number_format($c['val']) }}</div>
            <div class="text-[11px] text-gray-400">total qty pada periode</div>
        </div>
    @endforeach
</div>

<div class="flex flex-wrap gap-2 mb-4 text-xs">
    <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-white border border-gray-200 text-gray-600">
        <i class="fas fa-screwdriver-wrench text-gray-400"></i> Keluar ke Teknisi:
        <span class="font-semibold text-gray-800">{{ number_format($outTeknisi) }}</span>
    </span>
    <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-white border border-gray-200 text-gray-600">
        <i class="fas fa-user text-gray-400"></i> Keluar ke Pelanggan:
        <span class="font-semibold text-gray-800">{{ number_format($outCustomer) }}</span>
    </span>
</div>

{{-- Rincian per barang --}}
<div class="bg-white rounded-xl border border-gray-200 shadow-sm">
    <div class="px-5 py-3 border-b border-gray-100">
        <h2 class="font-semibold text-sm">Rincian per Barang</h2>
        <p class="text-xs text-gray-500 mt-0.5">{{ number_format($items->total()) }} barang bergerak pada periode ini.</p>
    </div>
    <div class="overflow-x-auto">
        <table class="w-full text-xs whitespace-nowrap">
            <thead class="bg-gray-50 text-[10px] uppercase text-gray-500">
                <tr>
                    <th class="text-left px-3 py-2">Kode</th>
                    <th class="text-left px-3 py-2">Nama Barang</th>
                    <th class="text-left px-3 py-2">Kategori</th>
                    <th class="text-right px-3 py-2">Masuk</th>
                    <th class="text-right px-3 py-2">Keluar</th>
                    <th class="text-right px-3 py-2">Rusak</th>
                    <th class="text-right px-3 py-2">Dicek</th>
                    <th class="text-right px-3 py-2">Stok Kini</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($items as $it)
                    <tr class="hover:bg-gray-50 border-t border-gray-50">
                        <td class="px-3 py-2 font-mono text-xs">{{ $it->code }}</td>
                        <td class="px-3 py-2 font-medium text-gray-800">{{ $it->name }}</td>
                        <td class="px-3 py-2 text-xs text-gray-500">{{ $it->category?->name ?? '-' }}</td>
                        <td class="px-3 py-2 text-right font-semibold text-emerald-600">{{ number_format($it->masuk) }}</td>
                        <td class="px-3 py-2 text-right font-semibold text-blue-600">{{ number_format($it->keluar) }}</td>
                        <td class="px-3 py-2 text-right text-red-600">{{ number_format($it->rusak) }}</td>
                        <td class="px-3 py-2 text-right text-amber-600">{{ number_format($it->dicek) }}</td>
                        <td class="px-3 py-2 text-right font-semibold text-gray-800">{{ number_format($it->stock_current) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="text-center py-8 text-gray-400">Tidak ada pergerakan barang pada periode ini.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="p-4 border-t border-gray-200">{{ $items->links() }}</div>
</div>
@endsection
