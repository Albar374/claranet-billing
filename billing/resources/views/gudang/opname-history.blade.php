@extends('layouts.staff-portal', ['portal' => 'gudang'])
@section('title', 'Riwayat Stok Opname')
@section('header', 'Riwayat Stok Opname')

@section('content')
<div class="bg-white rounded-xl border border-gray-200 shadow-sm">
    <div class="px-5 py-3 border-b border-gray-100 flex items-center justify-between flex-wrap gap-2">
        <div>
            <h2 class="font-semibold flex items-center gap-2"><i class="fas fa-clock-rotate-left text-blue-600"></i> Riwayat Stok Opname</h2>
            <p class="text-xs text-gray-500 mt-0.5">{{ number_format($opnames->total()) }} sesi opname.</p>
        </div>
        <a href="{{ route('gudang.opname') }}" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-blue-600 text-white text-sm hover:bg-blue-700">
            <i class="fas fa-plus"></i> Opname Baru
        </a>
    </div>

    <form method="GET" class="p-4 flex flex-wrap gap-2">
        <input type="text" name="q" value="{{ request('q') }}" placeholder="Cari kode / lokasi…"
               class="border border-gray-300 rounded-lg px-3 py-1.5 text-sm flex-1 min-w-[220px]">
        <button class="px-3 py-1.5 rounded-lg bg-gray-700 text-white text-sm hover:bg-gray-800"><i class="fas fa-filter"></i> Filter</button>
        @if (request('q'))
            <a href="{{ route('gudang.opname.history') }}" class="px-3 py-1.5 rounded-lg border border-gray-300 text-sm hover:bg-gray-50">Reset</a>
        @endif
    </form>

    <div class="overflow-x-auto">
        <table class="w-full text-xs whitespace-nowrap">
            <thead class="bg-gray-50 text-[10px] uppercase text-gray-500">
                <tr>
                    <th class="text-left px-3 py-2">Kode</th>
                    <th class="text-left px-3 py-2">Tanggal</th>
                    <th class="text-left px-3 py-2">Lokasi</th>
                    <th class="text-right px-3 py-2">Barang Dihitung</th>
                    <th class="text-right px-3 py-2">Disesuaikan</th>
                    <th class="text-left px-3 py-2">Catatan</th>
                    <th class="text-left px-3 py-2">Oleh</th>
                    <th class="text-right px-3 py-2 w-20">Aksi</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($opnames as $op)
                    <tr class="hover:bg-gray-50 border-t border-gray-50">
                        <td class="px-3 py-1.5 font-mono">{{ $op->code }}</td>
                        <td class="px-3 py-1.5 text-gray-500">{{ $op->created_at->format('d M Y H:i') }}</td>
                        <td class="px-3 py-1.5 text-gray-500">{{ $op->location ?: 'Semua' }}</td>
                        <td class="px-3 py-1.5 text-right font-semibold">{{ number_format($op->total_items) }}</td>
                        <td class="px-3 py-1.5 text-right">
                            @if ($op->adjusted_items > 0)
                                <span class="inline-block px-2 py-0.5 rounded bg-amber-100 text-amber-700">{{ $op->adjusted_items }}</span>
                            @else
                                <span class="text-gray-400">0</span>
                            @endif
                        </td>
                        <td class="px-3 py-1.5 text-gray-500 max-w-[200px] truncate whitespace-normal">{{ $op->note ?: '-' }}</td>
                        <td class="px-3 py-1.5 text-gray-500">{{ $op->creator?->name ?? '—' }}</td>
                        <td class="px-3 py-1.5 text-right">
                            <a href="{{ route('gudang.opname.show', $op->id) }}"
                               class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-blue-50 text-blue-700 border border-blue-200 hover:bg-blue-100">
                                <i class="fas fa-eye"></i> Detail
                            </a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="text-center py-8 text-gray-400">Belum ada riwayat opname.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="p-4 border-t border-gray-200">{{ $opnames->links() }}</div>
</div>
@endsection
