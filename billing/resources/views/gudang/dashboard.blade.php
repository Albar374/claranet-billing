@extends('layouts.staff-portal', ['portal' => 'gudang'])
@section('title', 'Dashboard Gudang')
@section('header', 'Dashboard Gudang')

@section('content')
<div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-5">
    <a href="{{ route('gudang.items', ['status' => 'active']) }}" title="Lihat barang aktif" class="block bg-white rounded-xl p-4 border border-slate-200 hover:shadow-md hover:-translate-y-0.5 transition cursor-pointer">
        <div class="text-xs text-slate-500">Total Barang</div>
        <div class="text-2xl font-bold text-indigo-600 mt-1">{{ $stats['total_items'] }}</div>
    </a>
    <a href="{{ route('gudang.items', ['stock' => 'low']) }}" title="Lihat barang stok menipis" class="block bg-white rounded-xl p-4 border border-slate-200 hover:shadow-md hover:-translate-y-0.5 transition cursor-pointer">
        <div class="text-xs text-slate-500">Stok Menipis</div>
        <div class="text-2xl font-bold text-red-600 mt-1">{{ $stats['low_stock'] }}</div>
    </a>
    <a href="{{ route('gudang.requests.index', ['status' => 'pending']) }}" title="Lihat permintaan pending" class="block bg-white rounded-xl p-4 border border-slate-200 hover:shadow-md hover:-translate-y-0.5 transition cursor-pointer">
        <div class="text-xs text-slate-500">Request Pending</div>
        <div class="text-2xl font-bold text-amber-600 mt-1">{{ $stats['pending_requests'] }}</div>
    </a>
    <a href="{{ route('gudang.holdings') }}" title="Lihat stok di teknisi" class="block bg-white rounded-xl p-4 border border-slate-200 hover:shadow-md hover:-translate-y-0.5 transition cursor-pointer">
        <div class="text-xs text-slate-500">Barang di Teknisi</div>
        <div class="text-2xl font-bold text-sky-600 mt-1">{{ $stats['teknisi_holdings'] }}</div>
    </a>
</div>

<div class="grid grid-cols-1 md:grid-cols-2 gap-5">
    <div class="bg-white rounded-xl border border-slate-200">
        <div class="px-5 py-3 flex items-center justify-between">
            <h2 class="font-semibold">Permintaan Menunggu Approval</h2>
            <a href="{{ route('gudang.requests.index', ['status' => 'pending']) }}" class="text-xs text-indigo-600 hover:underline">Lihat semua →</a>
        </div>
        <div class="">
            @forelse ($pendingRequests as $r)
            @php $rCParam = ($r->_company ?? 1) == 2 ? '?c=b' : ''; @endphp
                <a href="{{ route('gudang.requests.show', $r->id) . $rCParam }}" class="block px-5 py-3 hover:bg-slate-50">
                    <div class="text-sm font-semibold flex items-center gap-1.5">
                        @if (($r->_company ?? 1) == 2)
                            <span class="inline-flex items-center px-1 py-0.5 bg-amber-50 text-amber-700 rounded text-[10px] font-medium border border-amber-200">B</span>
                        @endif
                        {{ $r->reference_number }}
                    </div>
                    <div class="text-xs text-slate-500">{{ $r->requester->name }} · {{ $r->items->count() }} item · {{ $r->created_at->diffForHumans() }}</div>
                </a>
            @empty
                <div class="px-5 py-6 text-center text-sm text-slate-400">Tidak ada permintaan menunggu.</div>
            @endforelse
        </div>
    </div>

    <div class="bg-white rounded-xl border border-slate-200">
        <div class="px-5 py-3 flex items-center justify-between">
            <h2 class="font-semibold">Stok Menipis</h2>
            <a href="{{ route('gudang.items', ['stock' => 'low']) }}" class="text-xs text-indigo-600 hover:underline">Lihat semua →</a>
        </div>
        <div class="">
            @forelse ($lowStock as $it)
                <a href="{{ route('gudang.items.detail', $it->id) }}" class="px-5 py-3 flex items-center justify-between hover:bg-slate-50">
                    <div>
                        <div class="text-sm font-semibold">{{ $it->name }}</div>
                        <div class="text-xs text-slate-500">{{ $it->code }} · {{ $it->location ?: '-' }}</div>
                    </div>
                    <div class="text-right">
                        <div class="text-sm font-bold text-red-600">{{ $it->stock_current }}</div>
                        <div class="text-[10px] text-slate-400">min {{ $it->stock_minimum }}</div>
                    </div>
                </a>
            @empty
                <div class="px-5 py-6 text-center text-sm text-slate-400">Semua stok aman.</div>
            @endforelse
        </div>
    </div>
</div>
@endsection
