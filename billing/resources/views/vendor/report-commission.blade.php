@extends('layouts.app')
@section('title', 'Laporan Bagi Hasil Vendor')
@section('breadcrumb')
<a href="{{ route('vendor.index') }}" class="text-gray-400 hover:text-gray-600"><i class="fas fa-screwdriver-wrench mr-1"></i> Vendor</a>
<span class="mx-1 text-gray-300">/</span>
<span class="text-gray-700">Laporan Bagi Hasil</span>
@endsection

@php
    $rp = fn ($n) => 'Rp ' . number_format((float) $n, 0, ',', '.');
    $pct = fn ($n) => rtrim(rtrim(number_format((float) $n, 2, ',', '.'), '0'), ',') . '%';
    $periodLabel = \Carbon\Carbon::createFromFormat('Y-m', $month)->locale('id')->isoFormat('MMMM YYYY');
@endphp

@section('content')
<div class="space-y-4">
    <div class="flex items-end justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Laporan Bagi Hasil Vendor</h1>
            <p class="text-gray-500 text-sm mt-1">Bagi hasil per vendor dari invoice pelanggan yang terbayar pada {{ $periodLabel }}.</p>
        </div>
        <form method="GET" class="flex items-center gap-2">
            <input type="month" name="month" value="{{ $month }}" onchange="this.form.submit()"
                   class="px-3 py-1.5 border border-gray-300 rounded-lg text-sm bg-white">
            <button type="submit" class="px-3 py-1.5 rounded-lg bg-blue-600 text-white text-sm hover:bg-blue-700"><i class="fas fa-filter"></i></button>
        </form>
    </div>

    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-4">
            <p class="text-xs text-gray-500 uppercase font-semibold">Vendor</p>
            <p class="text-2xl font-bold text-gray-800 mt-1">{{ number_format($summary['vendor_count'], 0, ',', '.') }}</p>
            <p class="text-[11px] text-gray-400">{{ number_format($summary['customer_count'], 0, ',', '.') }} pelanggan</p>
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
            <p class="text-xs text-gray-500 uppercase font-semibold">Total Bagi Hasil</p>
            <p class="text-xl font-bold text-green-700 mt-1">{{ $rp($summary['profit_share']) }}</p>
        </div>
    </div>

    <div class="bg-white rounded-xl border border-gray-200 shadow-sm">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 border-b border-gray-200">
                    <tr>
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase w-12">No</th>
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Vendor</th>
                        <th class="px-4 py-1.5 text-right text-xs font-semibold text-gray-500 uppercase">Pelanggan</th>
                        <th class="px-4 py-1.5 text-right text-xs font-semibold text-gray-500 uppercase">Invoice Terbayar</th>
                        <th class="px-4 py-1.5 text-right text-xs font-semibold text-gray-500 uppercase">Total Terbayar</th>
                        <th class="px-4 py-1.5 text-right text-xs font-semibold text-gray-500 uppercase">Persen</th>
                        <th class="px-4 py-1.5 text-right text-xs font-semibold text-gray-500 uppercase">Bagi Hasil</th>
                        <th class="px-4 py-1.5 text-center text-xs font-semibold text-gray-500 uppercase w-20">Rincian</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @forelse($rows as $i => $r)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-1.5 text-gray-400">{{ $i + 1 }}</td>
                        <td class="px-4 py-1.5">
                            <a href="{{ route('vendor.show', ['vendor' => $r['vendor'], 'month' => $month]) }}" class="font-medium text-gray-800 hover:text-blue-600">{{ $r['vendor']->name }}</a>
                            @unless($r['vendor']->is_active)<span class="ml-1 text-[10px] px-1.5 py-0.5 rounded bg-gray-100 text-gray-500">Nonaktif</span>@endunless
                        </td>
                        <td class="px-4 py-1.5 text-right">{{ number_format($r['customer_count'], 0, ',', '.') }}</td>
                        <td class="px-4 py-1.5 text-right">{{ number_format($r['paid_count'], 0, ',', '.') }}</td>
                        <td class="px-4 py-1.5 text-right font-mono">{{ $rp($r['paid_total']) }}</td>
                        <td class="px-4 py-1.5 text-right">{{ $pct($r['percent']) }}</td>
                        <td class="px-4 py-1.5 text-right font-mono font-semibold text-green-700">{{ $rp($r['profit_share']) }}</td>
                        <td class="px-4 py-1.5 text-center">
                            <a href="{{ route('vendor.report.commission.detail', ['vendor' => $r['vendor'], 'month' => $month]) }}" title="Rincian per pelanggan"
                               class="px-2 py-1 text-xs rounded-lg bg-gray-100 text-gray-700 hover:bg-blue-50 hover:text-blue-600"><i class="fas fa-list"></i></a>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="8" class="text-center py-12 text-gray-400">
                        <i class="fas fa-percent text-4xl mb-2 block"></i>Belum ada vendor.
                    </td></tr>
                    @endforelse
                </tbody>
                @if($rows->count())
                <tfoot class="bg-gray-50 border-t border-gray-200 font-semibold">
                    <tr>
                        <td colspan="2" class="px-4 py-2 text-right text-gray-600">Total</td>
                        <td class="px-4 py-2 text-right">{{ number_format($summary['customer_count'], 0, ',', '.') }}</td>
                        <td class="px-4 py-2 text-right">{{ number_format($summary['paid_count'], 0, ',', '.') }}</td>
                        <td class="px-4 py-2 text-right font-mono">{{ $rp($summary['paid_total']) }}</td>
                        <td></td>
                        <td class="px-4 py-2 text-right font-mono text-green-700">{{ $rp($summary['profit_share']) }}</td>
                        <td></td>
                    </tr>
                </tfoot>
                @endif
            </table>
        </div>
    </div>
</div>
@endsection
