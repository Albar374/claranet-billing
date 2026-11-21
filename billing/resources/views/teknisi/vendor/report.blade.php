@extends('layouts.staff-portal', ['portal' => 'teknisi'])
@section('title', 'Laporan Bagi Hasil')
@section('header', 'Laporan Bagi Hasil')

@php
    $rp = fn ($n) => 'Rp ' . number_format((float) $n, 0, ',', '.');
    $pct = rtrim(rtrim(number_format((float) $summary['percent'], 2, ',', '.'), '0'), ',');
    $periodLabel = \Carbon\Carbon::createFromFormat('Y-m', $month)->locale('id')->isoFormat('MMMM YYYY');
@endphp

@section('content')
<div class="space-y-4">
    <form method="GET" class="bg-white rounded-xl border border-gray-200 shadow-sm p-3 flex items-center gap-2 flex-wrap">
        <label class="text-sm text-gray-600">Periode</label>
        <input type="month" name="month" value="{{ $month }}" onchange="this.form.submit()" class="px-3 py-1.5 border border-gray-300 rounded-lg text-sm">
        <span class="text-xs text-gray-400 ml-auto">{{ $vendor->name }} · bagi hasil {{ $pct }}%</span>
    </form>

    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-4">
            <p class="text-xs text-gray-500 uppercase font-semibold">Invoice Terbayar</p>
            <p class="text-2xl font-bold text-gray-800 mt-1">{{ number_format($summary['paid_count'], 0, ',', '.') }}</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-4">
            <p class="text-xs text-gray-500 uppercase font-semibold">Total Terbayar</p>
            <p class="text-xl font-bold text-blue-700 mt-1">{{ $rp($summary['paid_total']) }}</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-4">
            <p class="text-xs text-gray-500 uppercase font-semibold">Bagi Hasil {{ $periodLabel }}</p>
            <p class="text-xl font-bold text-green-700 mt-1">{{ $rp($summary['profit_share']) }}</p>
        </div>
    </div>

    <div class="bg-white rounded-xl border border-gray-200 shadow-sm">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                    <tr>
                        <th class="text-left px-4 py-1.5">Pelanggan</th>
                        <th class="text-left px-4 py-1.5 hidden md:table-cell">Paket</th>
                        <th class="text-right px-4 py-1.5 hidden sm:table-cell">Invoice</th>
                        <th class="text-right px-4 py-1.5">Terbayar</th>
                        <th class="text-right px-4 py-1.5">Bagi Hasil</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($rows as $r)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-1.5">
                            <div class="font-medium text-gray-800">{{ $r['customer']->name }}</div>
                            <div class="text-[11px] text-gray-400 font-mono">{{ $r['customer']->customer_id }}</div>
                        </td>
                        <td class="px-4 py-1.5 text-xs text-gray-700 hidden md:table-cell">{{ $r['customer']->package?->name ?? '—' }}</td>
                        <td class="px-4 py-1.5 text-right hidden sm:table-cell">{{ $r['paid_count'] }}</td>
                        <td class="px-4 py-1.5 text-right font-mono">{{ $rp($r['paid_total']) }}</td>
                        <td class="px-4 py-1.5 text-right font-mono font-semibold text-green-700">{{ $rp($r['profit_share']) }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="5" class="text-center py-12 text-gray-400">
                        <i class="fas fa-chart-pie text-4xl mb-2 block"></i>Belum ada pelanggan yang membayar pada {{ $periodLabel }}.
                    </td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
