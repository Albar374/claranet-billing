@extends('layouts.reseller-portal')
@section('title', 'Gudang')
@section('header', 'Gudang')

@section('content')
<div class="space-y-5">

    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Gudang {{ $r->name }}</h1>
            <p class="text-gray-500 text-sm mt-1">Manajemen inventaris barang dan stok teknisi.</p>
        </div>
        <a href="{{ route('reseller.gudang.barang') }}"
           class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700">
            <i class="fas fa-box-open"></i> Lihat Semua Barang
        </a>
    </div>

    @if(session('success'))<div class="bg-green-50 border border-green-200 text-green-700 px-4 py-2.5 rounded-xl text-sm">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="bg-red-50 border border-red-200 text-red-700 px-4 py-2.5 rounded-xl text-sm">{{ session('error') }}</div>@endif

    {{-- Stats --}}
    <div class="grid grid-cols-2 md:grid-cols-3 gap-4">
        <a href="{{ route('reseller.gudang.barang') }}" title="Lihat semua barang" class="block bg-white rounded-xl border border-gray-200 p-5 hover:shadow-md hover:-translate-y-0.5 transition cursor-pointer">
            <div class="flex items-center gap-3 mb-2">
                <div class="w-9 h-9 rounded-lg bg-blue-100 flex items-center justify-center"><i class="fas fa-boxes-stacked text-blue-600"></i></div>
                <span class="text-sm text-gray-500">Total Jenis Barang</span>
            </div>
            <p class="text-3xl font-extrabold text-gray-800">{{ $stats['total_items'] }}</p>
        </a>
        <a href="{{ route('reseller.gudang.barang', ['stock' => 'low']) }}" title="Lihat barang stok menipis" class="block bg-white rounded-xl border border-orange-200 p-5 hover:shadow-md hover:-translate-y-0.5 transition cursor-pointer">
            <div class="flex items-center gap-3 mb-2">
                <div class="w-9 h-9 rounded-lg bg-orange-100 flex items-center justify-center"><i class="fas fa-triangle-exclamation text-orange-600"></i></div>
                <span class="text-sm text-gray-500">Stok Menipis</span>
            </div>
            <p class="text-3xl font-extrabold text-orange-700">{{ $stats['low_stock'] }}</p>
        </a>
        <a href="{{ route('reseller.gudang.stok-teknisi') }}" title="Lihat stok di teknisi" class="block bg-white rounded-xl border border-purple-200 p-5 hover:shadow-md hover:-translate-y-0.5 transition cursor-pointer">
            <div class="flex items-center gap-3 mb-2">
                <div class="w-9 h-9 rounded-lg bg-purple-100 flex items-center justify-center"><i class="fas fa-screwdriver-wrench text-purple-600"></i></div>
                <span class="text-sm text-gray-500">Stok di Teknisi</span>
            </div>
            <p class="text-3xl font-extrabold text-purple-700">{{ $stats['holdings'] }}</p>
        </a>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">

        {{-- Stok Menipis --}}
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm">
            <div class="px-5 py-3.5 border-b border-gray-100 flex items-center gap-2">
                <i class="fas fa-triangle-exclamation text-orange-500"></i>
                <h2 class="font-semibold text-gray-800 text-sm">Stok Menipis</h2>
                <a href="{{ route('reseller.gudang.barang', ['stock' => 'low']) }}" class="ml-auto text-xs text-blue-600 hover:underline">Lihat Semua</a>
            </div>
            @if($lowStock->isEmpty())
            <div class="px-5 py-8 text-center text-gray-400 text-sm"><i class="fas fa-check-circle text-emerald-400 text-2xl mb-2 block"></i>Semua stok aman.</div>
            @else
            <ul class="divide-y divide-gray-50">
                @foreach($lowStock as $item)
                <li>
                <a href="{{ route('reseller.gudang.barang.detail', $item) }}" title="Lihat detail barang" class="px-5 py-3 flex items-center justify-between gap-2 hover:bg-gray-50 transition">
                    <div class="min-w-0">
                        <p class="text-sm font-medium text-gray-800 truncate">{{ $item->name }}</p>
                        <p class="text-xs text-gray-400">{{ $item->category?->name ?? '—' }} · {{ $item->code }}</p>
                    </div>
                    <div class="text-right shrink-0">
                        <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-semibold bg-orange-100 text-orange-700">
                            {{ $item->stock_current }} {{ $item->unit }}
                        </span>
                        <p class="text-[10px] text-gray-400 mt-0.5">Min: {{ $item->stock_minimum }}</p>
                    </div>
                </a>
                </li>
                @endforeach
            </ul>
            @endif
        </div>

        {{-- Transaksi Terbaru --}}
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm">
            <div class="px-5 py-3.5 border-b border-gray-100 flex items-center justify-between">
                <div class="flex items-center gap-2">
                    <i class="fas fa-clock-rotate-left text-blue-500"></i>
                    <h2 class="font-semibold text-gray-800 text-sm">Transaksi Terbaru</h2>
                </div>
                <a href="{{ route('reseller.gudang.riwayat') }}" class="text-xs text-blue-600 hover:underline">Lihat Semua</a>
            </div>
            @if($recent->isEmpty())
            <div class="px-5 py-8 text-center text-gray-400 text-sm">Belum ada transaksi.</div>
            @else
            <ul class="divide-y divide-gray-50">
                @foreach($recent as $trx)
                @php
                    $typeCls = match($trx->type) {
                        'in'         => 'bg-emerald-100 text-emerald-700',
                        'out'        => 'bg-blue-100 text-blue-700',
                        'adjustment' => 'bg-purple-100 text-purple-700',
                        'damaged'    => 'bg-red-100 text-red-700',
                        default      => 'bg-gray-100 text-gray-600',
                    };
                    $typeLabel = match($trx->type) {
                        'in'         => 'Masuk',
                        'out'        => 'Keluar',
                        'adjustment' => 'Adj.',
                        'damaged'    => 'Rusak',
                        default      => ucfirst($trx->type),
                    };
                @endphp
                <li class="px-5 py-3 flex items-center gap-3">
                    <span class="inline-flex px-2 py-0.5 rounded text-[10px] font-semibold {{ $typeCls }} shrink-0">{{ $typeLabel }}</span>
                    <div class="flex-1 min-w-0">
                        <p class="text-xs font-medium text-gray-700 truncate">{{ $trx->item?->name ?? '—' }}</p>
                        <p class="text-[10px] text-gray-400 truncate">{{ $trx->reason }}</p>
                    </div>
                    <div class="text-right shrink-0">
                        <span class="text-xs font-semibold {{ $trx->type === 'in' ? 'text-emerald-600' : 'text-gray-700' }}">
                            {{ $trx->type === 'in' ? '+' : '' }}{{ $trx->quantity }}
                        </span>
                        <p class="text-[10px] text-gray-400">{{ $trx->created_at->format('d M H:i') }}</p>
                    </div>
                </li>
                @endforeach
            </ul>
            @endif
        </div>

    </div>

</div>
@endsection
