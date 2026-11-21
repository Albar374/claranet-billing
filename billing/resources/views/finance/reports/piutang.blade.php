@extends('layouts.app')

@section('title', 'Piutang & Umur Piutang')

@section('content')
@php
    $buckets = \App\Http\Controllers\FinancePiutangController::BUCKETS;
    $bucketColor = ['b0' => 'text-gray-800', 'b1' => 'text-yellow-600', 'b2' => 'text-orange-600', 'b3' => 'text-red-600', 'b4' => 'text-red-800'];
@endphp
<div class="max-w-7xl mx-auto space-y-6">

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Piutang &amp; Umur Piutang</h1>
            <p class="text-sm text-gray-500 mt-1">Sisa tagihan invoice belum lunas per {{ $asOf->translatedFormat('d M Y') }} · {{ number_format($totals['customers']) }} pelanggan · {{ number_format($totals['cnt']) }} invoice</p>
        </div>
        <div class="flex items-center gap-2 print:hidden">
            @include('finance.reports._export')
            <button onclick="window.print()" class="px-3 py-2 rounded-lg text-sm border border-gray-300 text-gray-600"><i class="fas fa-print"></i></button>
        </div>
    </div>

    {{-- Filter --}}
    <form method="GET" action="{{ url()->current() }}" class="flex flex-wrap items-center gap-2 print:hidden">
        <label class="text-sm text-gray-500">Per tanggal</label>
        <input type="date" name="date" value="{{ $asOf->toDateString() }}" class="border border-gray-300 rounded-lg px-2 py-2 text-sm">
        <select name="zone_id" class="border border-gray-300 rounded-lg px-2 py-2 text-sm">
            <option value="">Semua Area</option>
            @foreach($zones as $z)
            <option value="{{ $z->id }}" @selected((string) request('zone_id') === (string) $z->id)>{{ $z->name }}</option>
            @endforeach
        </select>
        <select name="segment" class="border border-gray-300 rounded-lg px-2 py-2 text-sm">
            <option value="">Semua Pelanggan</option>
            @foreach(\App\Http\Controllers\FinancePiutangController::SEGMENTS as $k => $label)
            <option value="{{ $k }}" @selected(request('segment') === $k)>{{ $label }}</option>
            @endforeach
        </select>
        <select name="sort" class="border border-gray-300 rounded-lg px-2 py-2 text-sm">
            @foreach(\App\Http\Controllers\FinancePiutangController::SORTS as $k => $label)
            <option value="{{ $k }}" @selected($sort === $k)>{{ $label }}</option>
            @endforeach
        </select>
        <input type="text" name="search" value="{{ request('search') }}" placeholder="Cari nama / ID pelanggan" class="border border-gray-300 rounded-lg px-3 py-2 text-sm w-56">
        <button class="px-3 py-2 rounded-lg text-sm text-white" style="background:#1d4ed8"><i class="fas fa-filter"></i></button>
        @if(request()->hasAny(['date', 'zone_id', 'segment', 'search', 'sort']))
        <a href="{{ url()->current() }}" class="px-3 py-2 rounded-lg text-sm border border-gray-300 text-gray-600">Reset</a>
        @endif
    </form>

    {{-- Ringkasan umur piutang --}}
    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-4">
        @foreach($buckets as $k => $label)
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
            <p class="text-xs text-gray-500">{{ $label }}</p>
            <p class="text-lg font-bold {{ $bucketColor[$k] }}">{{ format_currency($totals[$k]) }}</p>
            <p class="text-xs text-gray-400">{{ $totals['total'] > 0 ? number_format($totals[$k] / $totals['total'] * 100, 1, ',', '.') : '0' }}%</p>
        </div>
        @endforeach
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
            <p class="text-xs text-gray-500">Total Piutang</p>
            <p class="text-lg font-bold text-blue-700">{{ format_currency($totals['total']) }}</p>
            <p class="text-xs text-gray-400">{{ number_format($totals['cnt']) }} invoice</p>
        </div>
    </div>

    {{-- Rincian per pelanggan --}}
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
        <h2 class="px-5 py-3 border-b border-gray-100 text-sm font-semibold text-gray-700">Rincian per Pelanggan</h2>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="border-b border-gray-200 bg-gray-50">
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Pelanggan</th>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Area</th>
                        <th class="px-4 py-2 text-right text-xs font-semibold text-gray-500 uppercase">Invoice</th>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">JT Tertua</th>
                        @foreach($buckets as $label)
                        <th class="px-4 py-2 text-right text-xs font-semibold text-gray-500 uppercase whitespace-nowrap">{{ $label }}</th>
                        @endforeach
                        <th class="px-4 py-2 text-right text-xs font-semibold text-gray-500 uppercase">Total</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($paged as $r)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-2">
                            <div class="font-medium text-gray-800">{{ $r->name }}</div>
                            <div class="text-xs text-gray-400">{{ $r->code }}{{ $r->reseller ? ' · Reseller' : '' }}</div>
                        </td>
                        <td class="px-4 py-2 text-gray-600">{{ $r->zone ?? '-' }}</td>
                        <td class="px-4 py-2 text-right text-gray-600">{{ $r->cnt }}</td>
                        <td class="px-4 py-2 text-gray-600 whitespace-nowrap">
                            {{ $r->oldest_due?->format('d/m/Y') ?? '-' }}
                            @if($r->days > 0)<div class="text-xs text-red-500">{{ $r->days }} hari</div>@endif
                        </td>
                        @foreach($buckets as $k => $label)
                        <td class="px-4 py-2 text-right whitespace-nowrap {{ $r->$k > 0 ? $bucketColor[$k] : 'text-gray-300' }}">{{ $r->$k > 0 ? format_currency($r->$k) : '-' }}</td>
                        @endforeach
                        <td class="px-4 py-2 text-right font-semibold text-gray-800 whitespace-nowrap">{{ format_currency($r->total) }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="{{ 5 + count($buckets) }}" class="px-5 py-8 text-center text-gray-400">Tidak ada piutang.</td></tr>
                    @endforelse
                </tbody>
                <tfoot>
                    <tr class="border-t-2 border-gray-200 bg-gray-50 font-semibold">
                        <td class="px-4 py-2 text-gray-700" colspan="2">Total ({{ number_format($totals['customers']) }} pelanggan)</td>
                        <td class="px-4 py-2 text-right text-gray-700">{{ number_format($totals['cnt']) }}</td>
                        <td></td>
                        @foreach($buckets as $k => $label)
                        <td class="px-4 py-2 text-right whitespace-nowrap {{ $bucketColor[$k] }}">{{ format_currency($totals[$k]) }}</td>
                        @endforeach
                        <td class="px-4 py-2 text-right text-blue-700 whitespace-nowrap">{{ format_currency($totals['total']) }}</td>
                    </tr>
                </tfoot>
            </table>
        </div>
        @if($paged->hasPages())
        <div class="px-4 py-3 border-t border-gray-100 print:hidden">{{ $paged->links() }}</div>
        @endif
    </div>
    <p class="text-xs text-gray-400">Catatan: piutang = sisa tagihan (total − terbayar) invoice berstatus Unpaid / Partial / Overdue, termasuk invoice manual. Umur dihitung dari tanggal jatuh tempo terhadap tanggal acuan; invoice yang terbit setelah tanggal acuan tidak dihitung. Sisa tagihan memakai status pembayaran saat ini.</p>
</div>
@endsection
