@extends('layouts.staff-portal', ['portal' => 'gudang'])
@section('title', 'Laporan Barang di Teknisi')
@section('header', 'Laporan Barang di Teknisi')

@section('content')
<div class="bg-white rounded-xl border border-gray-200 shadow-sm">
    <div class="px-5 py-3 flex items-center justify-between flex-wrap gap-2 border-b border-gray-100">
        <div>
            <h2 class="font-semibold flex items-center gap-2">
                <i class="fas fa-user-gear text-blue-600"></i> Laporan Barang di Teknisi
            </h2>
            <p class="text-xs text-gray-500 mt-0.5">
                {{ number_format($holdings->total()) }} entri
                &middot; total qty <span class="font-semibold text-gray-700">{{ number_format($totalQty) }}</span>
                <span class="text-gray-400">— barang yang saat ini dipegang teknisi.</span>
            </p>
        </div>
    </div>

    <form method="GET" class="p-4 flex flex-wrap items-end gap-2">
        <div class="min-w-[200px]">
            <label class="block text-xs text-gray-500 mb-1">Teknisi</label>
            <select name="user_id" class="w-full border border-gray-300 rounded-lg px-3 py-1.5 text-sm">
                <option value="">— Semua Teknisi —</option>
                @foreach ($teknisiOptions as $t)
                    <option value="{{ $t->id }}" @selected(request('user_id') == $t->id)>{{ $t->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="flex-1 min-w-[220px]">
            <label class="block text-xs text-gray-500 mb-1">Cari barang</label>
            <input type="text" name="q" value="{{ request('q') }}" placeholder="Nama atau kode barang…"
                   class="w-full border border-gray-300 rounded-lg px-3 py-1.5 text-sm">
        </div>
        <button class="px-3 py-1.5 rounded-lg bg-gray-700 text-white text-sm hover:bg-gray-800">
            <i class="fas fa-filter"></i> Filter
        </button>
        @if (request()->hasAny(['q', 'user_id']))
            <a href="{{ url()->current() }}" class="px-3 py-1.5 rounded-lg border border-gray-300 text-sm hover:bg-gray-50">Reset</a>
        @endif
    </form>

    <div class="overflow-x-auto">
        <table class="w-full text-xs whitespace-nowrap">
            <thead class="bg-gray-50 text-[10px] uppercase text-gray-500">
                <tr>
                    <th class="text-left px-3 py-2">Teknisi</th>
                    <th class="text-left px-3 py-2">Kontak</th>
                    <th class="text-left px-3 py-2">Kode</th>
                    <th class="text-left px-3 py-2">Nama Barang</th>
                    <th class="text-left px-3 py-2">Kategori</th>
                    <th class="text-right px-3 py-2">Qty</th>
                    <th class="text-right px-3 py-2 w-24">Aksi</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($holdings as $h)
                    <tr class="hover:bg-gray-50 border-t border-gray-50">
                        <td class="px-3 py-2">
                            <div class="flex items-center gap-2.5">
                                <div class="w-7 h-7 rounded-full bg-blue-100 text-blue-700 flex items-center justify-center font-semibold text-xs shrink-0">
                                    {{ strtoupper(substr($h->user->name ?? '?', 0, 1)) }}
                                </div>
                                <span class="font-medium text-gray-800">{{ $h->user->name ?? '—' }}</span>
                            </div>
                        </td>
                        <td class="px-3 py-2 text-xs text-gray-500">{{ $h->user->phone ?: '-' }}</td>
                        <td class="px-3 py-2 font-mono text-xs">{{ $h->item->code ?? '-' }}</td>
                        <td class="px-3 py-2 font-medium text-gray-800">{{ $h->item->name ?? '-' }}</td>
                        <td class="px-3 py-2 text-xs text-gray-500">{{ $h->item->category?->name ?? '-' }}</td>
                        <td class="px-3 py-2 text-right font-semibold">{{ number_format($h->qty) }}</td>
                        <td class="px-3 py-2 text-right">
                            @if ($h->user && $h->item)
                                <a href="{{ route('gudang.holdings.detail', [$h->user_id, $h->inventory_item_id]) }}"
                                   class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-medium rounded-lg bg-blue-50 text-blue-700 border border-blue-200 hover:bg-blue-100">
                                    <i class="fas fa-eye"></i> Detail
                                </a>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center py-8 text-gray-400">Tidak ada barang di teknisi untuk filter ini.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="p-4 border-t border-gray-200">{{ $holdings->links() }}</div>
</div>
@endsection
