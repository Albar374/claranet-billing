@extends('layouts.app')
@section('title', 'Detail Paket: ' . $package->name)
@section('breadcrumb')
<a href="{{ route('kemitraan.paket.package.index') }}" class="text-gray-400 hover:text-gray-600">Kemitraan / Paket / Paket Internet</a>
<span class="text-gray-400">/</span>
<span class="text-gray-700">{{ $package->name }}</span>
@endsection
@section('content')
<div class="space-y-4">

    {{-- Header --}}
    <div class="flex items-start justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-xl font-bold text-gray-800 flex items-center gap-2">
                <i class="fas fa-box text-blue-500"></i> {{ $package->name }}
                @if($package->is_active)
                <span class="text-xs px-2 py-0.5 rounded-full bg-green-100 text-green-700">Aktif</span>
                @else
                <span class="text-xs px-2 py-0.5 rounded-full bg-gray-100 text-gray-600">Nonaktif</span>
                @endif
            </h1>
            <p class="text-sm text-gray-500 mt-1">
                Reseller: <a href="{{ route('kemitraan.paket.package.index', ['reseller_id' => $package->reseller_id]) }}" class="text-blue-600 hover:underline">{{ $package->reseller?->name ?? '—' }}</a>
            </p>
        </div>
        <div class="flex items-center gap-2">
            <a href="{{ route('kemitraan.paket.package.index') }}" class="px-3 py-2 text-sm text-gray-600 border border-gray-200 rounded-lg hover:bg-gray-50">
                <i class="fas fa-arrow-left"></i> Kembali
            </a>
        </div>
    </div>

    {{-- Stats --}}
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-5 gap-3">
        <div class="bg-white rounded-xl border border-gray-100 p-4">
            <p class="text-xs text-gray-400 uppercase font-semibold">Total Pelanggan</p>
            <p class="text-2xl font-bold text-blue-600 mt-1">{{ $stats['customers'] }}</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 p-4">
            <p class="text-xs text-gray-400 uppercase font-semibold">Aktif</p>
            <p class="text-2xl font-bold text-green-600 mt-1">{{ $stats['active'] }}</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 p-4">
            <p class="text-xs text-gray-400 uppercase font-semibold">Isolir</p>
            <p class="text-2xl font-bold text-red-600 mt-1">{{ $stats['isolir'] }}</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 p-4">
            <p class="text-xs text-gray-400 uppercase font-semibold">Total Invoice</p>
            <p class="text-2xl font-bold text-purple-600 mt-1">{{ $stats['invoices'] }}</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 p-4">
            <p class="text-xs text-gray-400 uppercase font-semibold">Revenue (Paid)</p>
            <p class="text-lg font-bold text-emerald-600 mt-1 font-mono">Rp {{ number_format($stats['revenue'], 0, ',', '.') }}</p>
        </div>
    </div>

    {{-- Detail Info --}}
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm">
        <div class="px-5 py-3 border-b border-gray-100">
            <h3 class="font-semibold text-gray-800 flex items-center gap-2"><i class="fas fa-info-circle text-blue-500"></i> Informasi Paket</h3>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-x-8 gap-y-3 p-5 text-sm">
            <div><span class="text-gray-500">Nama Paket:</span> <span class="font-medium text-gray-800">{{ $package->name }}</span></div>
            <div><span class="text-gray-500">Tipe Koneksi:</span> <span class="font-mono uppercase">{{ $package->type ?? '—' }}</span></div>
            <div><span class="text-gray-500">Harga:</span> <span class="font-bold text-blue-700 font-mono">Rp {{ number_format($package->price, 0, ',', '.') }}</span> <span class="text-xs text-gray-400">/ {{ $package->billing_cycle }} bulan</span></div>
            <div><span class="text-gray-500">Speed Limit:</span> <span class="font-mono">{{ $package->speed_limit ?? '—' }}</span></div>
            <div><span class="text-gray-500">MikroTik Profile:</span> <span class="font-mono">{{ $package->mikrotik_profile ?? '—' }}</span></div>
            <div><span class="text-gray-500">Dibuat:</span> {{ $package->created_at?->isoFormat('D MMMM YYYY, HH:mm') ?? '—' }}</div>
            @if($package->description)
            <div class="md:col-span-2"><span class="text-gray-500">Deskripsi:</span> <span class="text-gray-700">{{ $package->description }}</span></div>
            @endif
        </div>
    </div>

    {{-- Daftar Pelanggan --}}
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
        <div class="px-5 py-3 border-b border-gray-100 flex items-center justify-between">
            <h3 class="font-semibold text-gray-800 flex items-center gap-2"><i class="fas fa-users text-blue-500"></i> Pelanggan yang Menggunakan Paket Ini</h3>
            <span class="text-xs text-gray-400">{{ $customers->total() }} pelanggan</span>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-gray-500 text-xs uppercase">
                    <tr>
                        <th class="px-4 py-2 text-left">ID</th>
                        <th class="px-4 py-2 text-left">Nama</th>
                        <th class="px-4 py-2 text-left">Zona</th>
                        <th class="px-4 py-2 text-left">MikroTik</th>
                        <th class="px-4 py-2 text-center">Status</th>
                        <th class="px-4 py-2 text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($customers as $c)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-2 font-mono text-xs">{{ $c->customer_id }}</td>
                        <td class="px-4 py-2 font-medium">{{ $c->name }}</td>
                        <td class="px-4 py-2 text-xs">{{ $c->zone?->name ?? '—' }}</td>
                        <td class="px-4 py-2 text-xs">{{ $c->mikrotikDevice?->name ?? '—' }}</td>
                        <td class="px-4 py-2 text-center">
                            @if($c->status === 'active' && $c->service_status === 'aktif')
                            <span class="px-2 py-0.5 text-[10px] rounded-full bg-green-100 text-green-700">Aktif</span>
                            @elseif($c->service_status === 'isolir')
                            <span class="px-2 py-0.5 text-[10px] rounded-full bg-red-100 text-red-700">Isolir</span>
                            @else
                            <span class="px-2 py-0.5 text-[10px] rounded-full bg-gray-100 text-gray-600">{{ $c->status }}</span>
                            @endif
                        </td>
                        <td class="px-4 py-2 text-center">
                            <a href="{{ route('customers_reseller.show', $c) }}" class="px-2 py-1 text-xs bg-blue-50 text-blue-700 rounded hover:bg-blue-100"><i class="fas fa-eye"></i> Detail</a>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="6" class="px-4 py-8 text-center text-gray-400 text-sm">Belum ada pelanggan yang pakai paket ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($customers->hasPages())
        <div class="px-4 py-3 border-t border-gray-100">
            {{ $customers->links() }}
        </div>
        @endif
    </div>
</div>
@endsection
