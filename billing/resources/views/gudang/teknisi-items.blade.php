@extends('layouts.staff-portal', ['portal' => 'gudang'])
@section('title', 'Barang Teknisi — ' . $teknisi->name)
@section('header', 'Barang yang Dipegang · ' . $teknisi->name)

@section('content')
<div class="mb-3 flex items-center gap-2">
    <a href="{{ route('gudang.holdings') }}"
       class="inline-flex items-center gap-1 px-3 py-1.5 text-xs font-medium rounded-lg bg-gray-100 text-gray-700 border border-gray-200 hover:bg-gray-200">
        <i class="fas fa-arrow-left"></i> Kembali ke Daftar Teknisi
    </a>
</div>

{{-- Profil teknisi --}}
<div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 mb-4">
    <div class="flex items-center gap-4">
        <div class="w-14 h-14 rounded-full bg-blue-100 text-blue-700 flex items-center justify-center font-bold text-xl shrink-0">
            {{ strtoupper(substr($teknisi->name, 0, 1)) }}
        </div>
        <div class="flex-1 min-w-0">
            <div class="font-semibold text-gray-800">{{ $teknisi->name }}</div>
            <div class="text-xs text-gray-500 mt-0.5">
                <span><i class="fas fa-phone mr-1"></i>{{ $teknisi->phone ?: '-' }}</span>
                <span class="mx-2">·</span>
                <span><i class="fas fa-envelope mr-1"></i>{{ $teknisi->email }}</span>
            </div>
        </div>
        <div class="text-right">
            <div class="text-xs text-gray-500">Total Barang Dipegang</div>
            <div class="text-2xl font-bold text-gray-800">{{ number_format($totalQty) }}</div>
            <div class="text-[11px] text-gray-400">{{ $totalJenis }} jenis barang</div>
        </div>
    </div>
</div>

{{-- Tabel barang --}}
<div class="bg-white rounded-xl border border-gray-200 shadow-sm">
    <div class="px-5 py-3">
        <h2 class="font-semibold">Daftar Barang</h2>
        <p class="text-xs text-gray-500 mt-0.5">Untuk barang ONT, klik detail untuk melihat daftar SN.</p>
    </div>

    <div class="overflow-x-auto">
        <table class="w-full text-xs whitespace-nowrap">
            <thead class="bg-gray-50 text-[10px] uppercase text-gray-500">
                <tr>
                    <th class="text-left px-3 py-1">Kode</th>
                    <th class="text-left px-3 py-1">Nama Barang</th>
                    <th class="text-left px-3 py-1">Kategori</th>
                    <th class="text-left px-3 py-1">Satuan</th>
                    <th class="text-right px-3 py-1">Qty</th>
                    <th class="text-left px-3 py-1">Diterima</th>
                    <th class="text-right px-3 py-1 w-28">Aksi</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($holdings as $h)
                    @php
                        $isOnt = strtoupper($h->item->category?->name ?? '') === 'ONT';
                        $isCompanyB = ($h->_company ?? 1) == 2;
                        $detailUrl  = route('gudang.holdings.detail', [$teknisi->id, $h->inventory_item_id]) . ($isCompanyB ? '?c=b' : '');
                    @endphp
                    <tr class="hover:bg-gray-50">
                        <td class="px-3 py-1 font-mono text-xs text-gray-700">
                            @if ($isCompanyB)
                                <span class="inline-flex items-center px-1 py-0.5 bg-amber-50 text-amber-700 rounded text-[10px] font-medium border border-amber-200 mr-0.5">B</span>
                            @endif
                            {{ $h->item->code }}
                        </td>
                        <td class="px-3 py-1">
                            <div class="text-xs font-medium text-gray-800">{{ $h->item->name }}</div>
                        </td>
                        <td class="px-3 py-1">
                            @if ($h->item->category)
                                <span class="inline-flex items-center px-2 py-0.5 text-[11px] font-medium rounded-full {{ $isOnt ? 'bg-indigo-50 text-indigo-700' : 'bg-gray-100 text-gray-600' }}">
                                    {{ $h->item->category->name }}
                                </span>
                            @else
                                <span class="text-xs text-gray-400">—</span>
                            @endif
                        </td>
                        <td class="px-3 py-1 text-xs text-gray-500">{{ $h->item->unit }}</td>
                        <td class="px-3 py-1 text-right font-semibold text-gray-800">{{ $h->qty }}</td>
                        <td class="px-3 py-1 text-xs text-gray-500">{{ $h->created_at->format('d M Y H:i') }}</td>
                        <td class="px-3 py-1 text-right">
                            <a href="{{ $detailUrl }}"
                               class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-medium rounded-lg {{ $isOnt ? 'bg-indigo-50 text-indigo-700 border border-indigo-200 hover:bg-indigo-100' : 'bg-gray-100 text-gray-700 border border-gray-200 hover:bg-gray-200' }}">
                                <i class="fas {{ $isOnt ? 'fa-list' : 'fa-eye' }}"></i>
                                {{ $isOnt ? 'Detail SN' : 'Detail' }}
                            </a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center py-8 text-gray-400">Teknisi ini tidak memegang barang apa pun.</td></tr>
                @endforelse
            </tbody>
            @if ($holdings->total())
                <tfoot class="bg-gray-50 text-xs font-semibold text-gray-700">
                    <tr>
                        <td colspan="4" class="px-3 py-1 text-right">Total keseluruhan:</td>
                        <td class="px-3 py-1 text-right">{{ number_format($totalQty) }}</td>
                        <td colspan="2"></td>
                    </tr>
                </tfoot>
            @endif
        </table>
    </div>
    <div class="p-4 border-t border-gray-200">{{ $holdings->links() }}</div>
</div>
@endsection
