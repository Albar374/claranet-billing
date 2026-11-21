@extends('layouts.app')
@section('title', 'Bagi Hasil ' . $vendor->name)
@section('breadcrumb')
<a href="{{ route('vendor.index') }}" class="text-gray-400 hover:text-gray-600"><i class="fas fa-screwdriver-wrench mr-1"></i> Vendor</a>
<span class="mx-1 text-gray-300">/</span>
<a href="{{ route('vendor.report.commission', ['month' => $month]) }}" class="text-gray-400 hover:text-gray-600">Laporan Bagi Hasil</a>
<span class="mx-1 text-gray-300">/</span>
<span class="text-gray-700">{{ $vendor->name }}</span>
@endsection

@php
    $rp = fn ($n) => 'Rp ' . number_format((float) $n, 0, ',', '.');
    $pct = rtrim(rtrim(number_format((float) $summary['percent'], 2, ',', '.'), '0'), ',');
    $periodLabel = \Carbon\Carbon::createFromFormat('Y-m', $month)->locale('id')->isoFormat('MMMM YYYY');
@endphp

@section('content')
<div class="space-y-4">
    <div class="flex items-end justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Bagi Hasil — {{ $vendor->name }}</h1>
            <p class="text-gray-500 text-sm mt-1">Pelanggan vendor yang membayar pada {{ $periodLabel }} · bagi hasil {{ $pct }}%.</p>
        </div>
        <div class="flex items-center gap-2 flex-wrap">
            <form method="GET" class="flex items-center gap-2">
                <input type="month" name="month" value="{{ $month }}" onchange="this.form.submit()"
                       class="px-3 py-1.5 border border-gray-300 rounded-lg text-sm bg-white">
            </form>
            <a href="{{ route('vendor.report.commission.detail.excel', ['vendor' => $vendor, 'month' => $month]) }}"
               class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-green-600 text-white text-sm rounded-lg hover:bg-green-700"><i class="fas fa-file-excel"></i> Excel</a>
            <a href="{{ route('vendor.report.commission.detail.pdf', ['vendor' => $vendor, 'month' => $month]) }}"
               class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-red-600 text-white text-sm rounded-lg hover:bg-red-700"><i class="fas fa-file-pdf"></i> PDF</a>
        </div>
    </div>

    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-4">
            <p class="text-xs text-gray-500 uppercase font-semibold">Pelanggan Bayar</p>
            <p class="text-2xl font-bold text-gray-800 mt-1">{{ number_format($summary['customer_count'], 0, ',', '.') }}</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-4">
            <p class="text-xs text-gray-500 uppercase font-semibold">Invoice Terbayar</p>
            <p class="text-2xl font-bold text-gray-800 mt-1">{{ number_format($summary['paid_count'], 0, ',', '.') }}</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-4">
            <p class="text-xs text-gray-500 uppercase font-semibold">Total Terbayar</p>
            <p class="text-xl font-bold text-blue-700 mt-1">{{ $rp($summary['paid_total']) }}</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-4">
            <p class="text-xs text-gray-500 uppercase font-semibold">Bagi Hasil ({{ $pct }}%)</p>
            <p class="text-xl font-bold text-green-700 mt-1">{{ $rp($summary['profit_share']) }}</p>
        </div>
    </div>

    <div class="bg-white rounded-xl border border-gray-200 shadow-sm">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 border-b border-gray-200">
                    <tr>
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase w-12">No</th>
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Pelanggan</th>
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Paket</th>
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Zona</th>
                        <th class="px-4 py-1.5 text-right text-xs font-semibold text-gray-500 uppercase">Invoice</th>
                        <th class="px-4 py-1.5 text-right text-xs font-semibold text-gray-500 uppercase">Total Terbayar</th>
                        <th class="px-4 py-1.5 text-right text-xs font-semibold text-gray-500 uppercase">Bagi Hasil</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @forelse($rows as $i => $r)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-1.5 text-gray-400">{{ $i + 1 }}</td>
                        <td class="px-4 py-1.5">
                            <a href="{{ route('vendor.customer.show', $r['customer']) }}" class="font-medium text-gray-800 hover:text-blue-600">{{ $r['customer']->name }}</a>
                            <div class="text-[11px] text-gray-400 font-mono">{{ $r['customer']->customer_id }}</div>
                        </td>
                        <td class="px-4 py-1.5 text-xs text-gray-700">{{ $r['customer']->package?->name ?? '—' }}</td>
                        <td class="px-4 py-1.5 text-xs text-gray-700">{{ $r['customer']->zone?->name ?? '—' }}</td>
                        <td class="px-4 py-1.5 text-right">{{ $r['paid_count'] }}</td>
                        <td class="px-4 py-1.5 text-right font-mono">{{ $rp($r['paid_total']) }}</td>
                        <td class="px-4 py-1.5 text-right font-mono font-semibold text-green-700">{{ $rp($r['profit_share']) }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="7" class="text-center py-12 text-gray-400">
                        <i class="fas fa-receipt text-4xl mb-2 block"></i>Tidak ada pelanggan vendor yang membayar pada {{ $periodLabel }}.
                    </td></tr>
                    @endforelse
                </tbody>
                @if($rows->count())
                <tfoot class="bg-gray-50 border-t border-gray-200 font-semibold">
                    <tr>
                        <td colspan="4" class="px-4 py-2 text-right text-gray-600">Total</td>
                        <td class="px-4 py-2 text-right">{{ $summary['paid_count'] }}</td>
                        <td class="px-4 py-2 text-right font-mono">{{ $rp($summary['paid_total']) }}</td>
                        <td class="px-4 py-2 text-right font-mono text-green-700">{{ $rp($summary['profit_share']) }}</td>
                    </tr>
                </tfoot>
                @endif
            </table>
        </div>
    </div>
</div>
@endsection
