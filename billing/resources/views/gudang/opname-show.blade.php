@extends('layouts.staff-portal', ['portal' => 'gudang'])
@section('title', 'Detail Opname ' . $opname->code)
@section('header', 'Detail Opname')

@section('content')
<div class="mb-3">
    <a href="{{ route('gudang.opname') }}" class="inline-flex items-center gap-1 px-3 py-1.5 text-xs font-medium rounded-lg bg-gray-100 text-gray-700 border border-gray-200 hover:bg-gray-200">
        <i class="fas fa-arrow-left"></i> Kembali ke Stok Opname
    </a>
</div>

<div class="bg-white rounded-xl border border-gray-200 shadow-sm mb-4">
    <div class="px-5 py-4 grid grid-cols-2 md:grid-cols-4 gap-4">
        <div>
            <div class="text-xs text-gray-500">Kode Opname</div>
            <div class="font-mono font-semibold text-gray-800">{{ $opname->code }}</div>
        </div>
        <div>
            <div class="text-xs text-gray-500">Tanggal</div>
            <div class="font-medium text-gray-800">{{ $opname->created_at->format('d M Y H:i') }}</div>
        </div>
        <div>
            <div class="text-xs text-gray-500">Lokasi</div>
            <div class="font-medium text-gray-800">{{ $opname->location ?: 'Semua' }}</div>
        </div>
        <div>
            <div class="text-xs text-gray-500">Oleh</div>
            <div class="font-medium text-gray-800">{{ $opname->creator?->name ?? '—' }}</div>
        </div>
        <div>
            <div class="text-xs text-gray-500">Barang Dihitung</div>
            <div class="font-semibold text-gray-800">{{ number_format($opname->total_items) }}</div>
        </div>
        <div>
            <div class="text-xs text-gray-500">Barang Disesuaikan</div>
            <div class="font-semibold {{ $opname->adjusted_items > 0 ? 'text-amber-600' : 'text-gray-800' }}">{{ number_format($opname->adjusted_items) }}</div>
        </div>
        @if ($opname->note)
            <div class="col-span-2 md:col-span-4">
                <div class="text-xs text-gray-500">Catatan</div>
                <div class="text-sm text-gray-700">{{ $opname->note }}</div>
            </div>
        @endif
    </div>
</div>

<div class="bg-white rounded-xl border border-gray-200 shadow-sm">
    <div class="px-5 py-3 border-b border-gray-100">
        <h2 class="font-semibold text-sm">Rincian Barang</h2>
    </div>
    <div class="overflow-x-auto">
        <table class="w-full text-xs whitespace-nowrap">
            <thead class="bg-gray-50 text-[10px] uppercase text-gray-500">
                <tr>
                    <th class="text-left px-3 py-2">Kode</th>
                    <th class="text-left px-3 py-2">Nama Barang</th>
                    <th class="text-left px-3 py-2">Lokasi</th>
                    <th class="text-right px-3 py-2">Stok Sistem</th>
                    <th class="text-right px-3 py-2">Stok Fisik</th>
                    <th class="text-left px-3 py-2">SN Fisik</th>
                    <th class="text-right px-3 py-2">Selisih</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($opname->items as $row)
                    <tr class="hover:bg-gray-50 border-t border-gray-50">
                        <td class="px-3 py-1.5 font-mono">{{ $row->item->code ?? '-' }}</td>
                        <td class="px-3 py-1.5 font-medium text-gray-800">{{ $row->item->name ?? '-' }}</td>
                        <td class="px-3 py-1.5 text-gray-500">{{ $row->item->location ?? '-' }}</td>
                        <td class="px-3 py-1.5 text-right">{{ number_format($row->system_stock) }}</td>
                        <td class="px-3 py-1.5 text-right font-semibold">{{ number_format($row->physical_stock) }}</td>
                        <td class="px-3 py-1.5">@include('gudang.partials.sn-cell', ['sn' => $row->physical_sn])</td>
                        <td class="px-3 py-1.5 text-right font-semibold {{ $row->difference > 0 ? 'text-emerald-600' : ($row->difference < 0 ? 'text-red-600' : 'text-gray-400') }}">
                            {{ $row->difference > 0 ? '+' : '' }}{{ number_format($row->difference) }}
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center py-6 text-gray-400">Tidak ada rincian.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
