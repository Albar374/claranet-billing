@extends('layouts.app')
@section('title', 'Rekap Pelanggan Free')
@section('breadcrumb')
<span class="text-gray-400"><i class="fas fa-chart-bar mr-1"></i> Laporan</span>
<span class="mx-1 text-gray-300">/</span>
<span class="text-gray-700">Rekap Pelanggan Free</span>
@endsection

@section('content')
<div class="space-y-5">

    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800"><i class="fas fa-gift text-pink-500 mr-2"></i>Rekap Pelanggan Free</h1>
            <p class="text-gray-500 text-sm mt-1">Pelanggan milik ISP dengan paket gratis (harga Rp 0).</p>
        </div>
        <form method="GET" class="flex items-end gap-2 flex-wrap">
            <input type="text" name="search" value="{{ $search }}" placeholder="Cari nama/ID/WA..."
                   class="px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            <button class="inline-flex items-center gap-1.5 px-4 py-2 bg-gray-800 text-white text-sm font-medium rounded-lg hover:bg-gray-700">
                <i class="fas fa-filter text-xs"></i> Filter
            </button>
            @if($search !== '')
            <a href="{{ route('reports.free-customers') }}" class="inline-flex items-center px-3 py-2 bg-gray-100 text-gray-600 text-sm rounded-lg hover:bg-gray-200">Reset</a>
            @endif
        </form>
    </div>

    {{-- Ringkasan --}}
    <div class="grid grid-cols-2 sm:grid-cols-3 gap-3">
        <div class="bg-white rounded-xl border border-gray-200 p-4">
            <p class="text-xs text-gray-400 mb-1">Total Pelanggan Free</p>
            <p class="text-2xl font-bold text-pink-600">{{ number_format($stats['total'], 0, ',', '.') }}</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-200 p-4">
            <p class="text-xs text-gray-400 mb-1">Aktif</p>
            <p class="text-2xl font-bold text-emerald-600">{{ number_format($stats['active'], 0, ',', '.') }}</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-200 p-4">
            <p class="text-xs text-gray-400 mb-1">Non-Aktif</p>
            <p class="text-2xl font-bold text-gray-500">{{ number_format($stats['total'] - $stats['active'], 0, ',', '.') }}</p>
        </div>
    </div>

    {{-- Breakdown per paket --}}
    <div class="bg-white rounded-xl border border-gray-200 overflow-hidden">
        <div class="px-4 py-3 border-b border-gray-100">
            <h2 class="text-sm font-semibold text-gray-700">Per Paket Free</h2>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-gray-500 uppercase text-[10px] tracking-wider">
                    <tr>
                        <th class="px-4 py-2 text-left">Paket</th>
                        <th class="px-4 py-2 text-center">Jumlah Pelanggan</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($byPackage as $p)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-2 font-medium text-gray-800">{{ $p->package }}</td>
                        <td class="px-4 py-2 text-center font-semibold">{{ $p->total }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="2" class="px-4 py-6 text-center text-gray-400 text-sm">Belum ada pelanggan free.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Detail pelanggan free --}}
    <div class="bg-white rounded-xl border border-gray-200 overflow-hidden">
        <div class="px-4 py-3 border-b border-gray-100 flex items-center justify-between">
            <h2 class="text-sm font-semibold text-gray-700">Daftar Pelanggan Free</h2>
            <span class="text-xs text-gray-400">{{ $customers->total() }} pelanggan</span>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-gray-500 uppercase text-[10px] tracking-wider">
                    <tr>
                        <th class="px-4 py-2 text-left">ID</th>
                        <th class="px-4 py-2 text-left">Nama</th>
                        <th class="px-4 py-2 text-left">WhatsApp</th>
                        <th class="px-4 py-2 text-left">Paket</th>
                        <th class="px-4 py-2 text-left">Zona</th>
                        <th class="px-4 py-2 text-center">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($customers as $c)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-2 font-mono text-xs">{{ $c->customer_id }}</td>
                        <td class="px-4 py-2 font-medium text-gray-800">{{ $c->name }}</td>
                        <td class="px-4 py-2 text-xs text-gray-600 font-mono">{{ $c->whatsapp }}</td>
                        <td class="px-4 py-2 text-xs">{{ $c->package?->name ?? '-' }}</td>
                        <td class="px-4 py-2 text-xs text-gray-500">{{ $c->zone?->name ?? '-' }}</td>
                        <td class="px-4 py-2 text-center">
                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs font-medium {{ $c->status === 'active' ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-500' }}">
                                {{ $c->status === 'active' ? 'Aktif' : ucfirst($c->status) }}
                            </span>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="6" class="px-4 py-8 text-center text-gray-400 text-sm">
                        <i class="fas fa-gift text-2xl mb-2 block text-gray-300"></i>Tidak ada pelanggan free sesuai filter.
                    </td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($customers->hasPages())
        <div class="px-4 py-3 border-t border-gray-100">{{ $customers->links() }}</div>
        @endif
    </div>

</div>
@endsection
