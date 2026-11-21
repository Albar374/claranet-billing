@extends('layouts.reseller-portal')
@section('title', 'Laporan Reseller')
@section('header', 'Laporan Reseller')

@section('content')
<div class="space-y-5">

    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Laporan Reseller</h1>
            <p class="text-gray-500 text-sm mt-1">Ringkasan pendapatan dan pelanggan per tahun.</p>
        </div>
        <form method="GET" class="flex items-center gap-2">
            <select name="year" class="px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white">
                @foreach ($years as $y)
                <option value="{{ $y }}" @selected($y == $year)>{{ $y }}</option>
                @endforeach
            </select>
            <button class="px-3 py-2 bg-gray-700 text-white text-sm rounded-lg hover:bg-gray-800">
                <i class="fas fa-filter"></i> Tampilkan
            </button>
        </form>
    </div>

    {{-- Ringkasan Tahun --}}
    <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
            <p class="text-xs text-gray-500">Total Pelanggan</p>
            <p class="text-xl font-bold text-gray-800 mt-0.5">{{ number_format($customerStats['total']) }}</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
            <p class="text-xs text-gray-500">Pelanggan Aktif</p>
            <p class="text-xl font-bold text-green-600 mt-0.5">{{ number_format($customerStats['active']) }}</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
            <p class="text-xs text-gray-500">Invoice Lunas ({{ $year }})</p>
            <p class="text-xl font-bold text-blue-600 mt-0.5">{{ number_format($yearTotals['invoices']) }}</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
            <p class="text-xs text-gray-500">Pendapatan ({{ $year }})</p>
            <p class="text-xl font-bold text-green-600 mt-0.5">Rp {{ number_format($yearTotals['revenue'], 0, ',', '.') }}</p>
        </div>
    </div>

    @if((float)$r->commission_percent > 0)
    <div class="bg-gradient-to-r from-amber-50 to-yellow-50 rounded-xl border border-amber-200 p-4 flex items-center gap-4">
        <div class="w-12 h-12 rounded-xl bg-amber-100 text-amber-600 flex items-center justify-center flex-shrink-0 text-xl">
            <i class="fas fa-percent"></i>
        </div>
        <div class="flex-1">
            <p class="text-sm text-amber-700 font-medium">Total Bagi Hasil Tahun {{ $year }}</p>
            <p class="text-2xl font-bold text-amber-700">Rp {{ number_format($yearTotals['commission'], 0, ',', '.') }}</p>
            <p class="text-xs text-amber-600 mt-0.5">{{ rtrim(rtrim(number_format($r->commission_percent, 2, ',', '.'), '0'), ',') }}% × Rp {{ number_format($yearTotals['revenue'], 0, ',', '.') }}</p>
        </div>
        <a href="{{ route('reseller.commission') }}" class="text-sm text-amber-700 underline hover:text-amber-900 whitespace-nowrap">
            Lihat detail &rarr;
        </a>
    </div>
    @endif

    {{-- Status Pelanggan --}}
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm">
        <div class="px-5 py-3 border-b border-gray-200">
            <h2 class="font-semibold text-gray-800">Status Pelanggan</h2>
        </div>
        <div class="grid grid-cols-2 md:grid-cols-4 divide-x divide-gray-100">
            <div class="p-4 text-center">
                <p class="text-xs text-gray-500 mb-1">Aktif</p>
                <p class="text-2xl font-bold text-green-600">{{ number_format($customerStats['active']) }}</p>
            </div>
            <div class="p-4 text-center">
                <p class="text-xs text-gray-500 mb-1">Isolir</p>
                <p class="text-2xl font-bold text-red-500">{{ number_format($customerStats['suspended']) }}</p>
            </div>
            <div class="p-4 text-center">
                <p class="text-xs text-gray-500 mb-1">Off Sementara</p>
                <p class="text-2xl font-bold text-amber-500">{{ number_format($customerStats['off_sementara']) }}</p>
            </div>
            <div class="p-4 text-center">
                <p class="text-xs text-gray-500 mb-1">Total</p>
                <p class="text-2xl font-bold text-gray-700">{{ number_format($customerStats['total']) }}</p>
            </div>
        </div>
    </div>

    {{-- Tabel Bulanan --}}
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm">
        <div class="px-5 py-3 border-b border-gray-200 flex items-center justify-between">
            <h2 class="font-semibold text-gray-800">Rincian Bulanan — {{ $year }}</h2>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 border-b border-gray-200">
                    <tr>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Bulan</th>
                        <th class="px-4 py-2 text-right text-xs font-semibold text-gray-500 uppercase">Invoice Lunas</th>
                        <th class="px-4 py-2 text-right text-xs font-semibold text-gray-500 uppercase">Pendapatan</th>
                        @if((float)$r->commission_percent > 0)
                        <th class="px-4 py-2 text-right text-xs font-semibold text-gray-500 uppercase">
                            Bagi Hasil ({{ rtrim(rtrim(number_format($r->commission_percent, 2, ',', '.'), '0'), ',') }}%)
                        </th>
                        @endif
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach ($monthly as $m => $row)
                    <tr class="hover:bg-gray-50 {{ $m == now()->month && $year == now()->year ? 'bg-blue-50/40' : '' }}">
                        <td class="px-4 py-2 font-medium text-gray-700">
                            {{ $row['label'] }}
                            @if($m == now()->month && $year == now()->year)
                                <span class="ml-1 text-[10px] text-blue-600 font-semibold">BULAN INI</span>
                            @endif
                        </td>
                        <td class="px-4 py-2 text-right text-gray-600">
                            {{ $row['invoice_count'] > 0 ? number_format($row['invoice_count']) : '—' }}
                        </td>
                        <td class="px-4 py-2 text-right font-mono {{ $row['revenue'] > 0 ? 'text-green-700 font-semibold' : 'text-gray-300' }}">
                            {{ $row['revenue'] > 0 ? 'Rp ' . number_format($row['revenue'], 0, ',', '.') : '—' }}
                        </td>
                        @if((float)$r->commission_percent > 0)
                        <td class="px-4 py-2 text-right font-mono {{ $row['commission'] > 0 ? 'text-amber-700 font-semibold' : 'text-gray-300' }}">
                            {{ $row['commission'] > 0 ? 'Rp ' . number_format($row['commission'], 0, ',', '.') : '—' }}
                        </td>
                        @endif
                    </tr>
                    @endforeach
                </tbody>
                <tfoot class="bg-gray-50 border-t-2 border-gray-200">
                    <tr>
                        <td class="px-4 py-2 text-right text-xs font-bold text-gray-500 uppercase">TOTAL {{ $year }}</td>
                        <td class="px-4 py-2 text-right font-bold text-gray-700">{{ number_format($yearTotals['invoices']) }}</td>
                        <td class="px-4 py-2 text-right font-mono font-bold text-green-700">Rp {{ number_format($yearTotals['revenue'], 0, ',', '.') }}</td>
                        @if((float)$r->commission_percent > 0)
                        <td class="px-4 py-2 text-right font-mono font-bold text-amber-700">Rp {{ number_format($yearTotals['commission'], 0, ',', '.') }}</td>
                        @endif
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>

</div>
@endsection
