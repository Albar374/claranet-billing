@extends('layouts.staff-portal', ['portal' => 'gudang'])
@section('title', 'Detail Stok Teknisi')
@section('header', 'Stok Teknisi: ' . $teknisi->name)

@section('content')
<div class="mb-4">
    <a href="{{ route('gudang.holdings') }}" class="inline-flex items-center gap-1 px-3 py-1.5 text-xs font-medium rounded-lg bg-gray-100 text-gray-700 border border-gray-200 hover:bg-gray-200">
        <i class="fas fa-arrow-left"></i> Kembali
    </a>
</div>

<div class="grid grid-cols-1 md:grid-cols-3 gap-5">
    {{-- Info Teknisi + Barang --}}
    <div class="md:col-span-1 space-y-5">
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 text-sm space-y-2">
            <div class="flex items-center gap-3">
                <div class="w-12 h-12 rounded-full bg-blue-500 text-white flex items-center justify-center font-bold text-lg">
                    {{ strtoupper(substr($teknisi->name, 0, 1)) }}
                </div>
                <div>
                    <div class="font-semibold">{{ $teknisi->name }}</div>
                    <div class="text-xs text-gray-500">{{ $teknisi->phone ?: '—' }}</div>
                </div>
            </div>
            <div class="pt-2 border-t border-gray-100">
                <div class="text-xs text-gray-500">Email</div>
                <div>{{ $teknisi->email ?: '—' }}</div>
            </div>
        </div>

        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 text-sm space-y-2">
            <div class="flex items-center justify-between">
                <h3 class="font-semibold">Barang</h3>
                @if ($isOnt) <span class="px-2 py-0.5 text-xs font-semibold rounded bg-indigo-100 text-indigo-700">ONT</span> @endif
            </div>
            <div>
                <div class="text-xs text-gray-500">Nama</div>
                <div class="font-medium">{{ $item->name }}</div>
            </div>
            <div>
                <div class="text-xs text-gray-500">Kode</div>
                <div class="font-mono">{{ $item->code }}</div>
            </div>
            <div>
                <div class="text-xs text-gray-500">Kategori</div>
                <div>{{ $item->category?->name ?? '—' }}</div>
            </div>
            <div class="pt-2 border-t border-gray-100">
                <div class="text-xs text-gray-500">Qty Dipegang</div>
                <div class="text-2xl font-bold text-blue-600">{{ $holding?->qty ?? 0 }} <span class="text-sm text-gray-500 font-normal">{{ $item->unit }}</span></div>
            </div>
            <a href="{{ route('gudang.items.detail', $item->id) }}" class="inline-flex items-center gap-1 px-3 py-1.5 text-xs font-medium rounded-lg bg-gray-100 text-gray-700 border border-gray-200 hover:bg-gray-200">
                <i class="fas fa-eye"></i> Detail Barang
            </a>
        </div>
    </div>

    {{-- SN + Riwayat --}}
    <div class="md:col-span-2 space-y-5">
        @if ($isOnt)
            <div class="bg-white rounded-xl border border-gray-200 shadow-sm">
                <div class="px-5 py-3">
                    <h3 class="font-semibold">SN yang Dipegang Teknisi</h3>
                    <p class="text-xs text-gray-500 mt-0.5">{{ $snsHeld->total() }} SN sedang dipegang.</p>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-xs whitespace-nowrap">
                        <thead class="bg-gray-50 text-[10px] uppercase text-gray-500">
                            <tr>
                                <th class="text-left px-3 py-1 w-10">#</th>
                                <th class="text-left px-3 py-1">Serial Number</th>
                                <th class="text-left px-3 py-1">Diterima</th>
                                <th class="text-left px-3 py-1">Ref Transaksi</th>
                            </tr>
                        </thead>
                        <tbody class="">
                            @forelse ($snsHeld as $i => $s)
                                <tr class="hover:bg-gray-50">
                                    <td class="px-3 py-1 text-xs text-gray-400">{{ $snsHeld->firstItem() + $i }}</td>
                                    <td class="px-3 py-1 font-mono text-xs">{{ $s['sn'] }}</td>
                                    <td class="px-3 py-1 text-xs text-gray-500">{{ $s['trx']?->created_at?->format('d M Y H:i') ?? '—' }}</td>
                                    <td class="px-3 py-1 font-mono text-xs text-gray-500">{{ $s['trx']?->reference_number ?? '—' }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="text-center py-8 text-gray-400">Tidak ada SN yang sedang dipegang.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if ($snsHeld->hasPages())
                    <div class="p-4 border-t border-gray-200">{{ $snsHeld->links() }}</div>
                @endif
            </div>
        @endif

        <div class="bg-white rounded-xl border border-gray-200 shadow-sm">
            <div class="px-5 py-3">
                <h3 class="font-semibold">Riwayat Penyerahan</h3>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-xs whitespace-nowrap">
                    <thead class="bg-gray-50 text-[10px] uppercase text-gray-500">
                        <tr>
                            <th class="text-left px-3 py-1">Tanggal</th>
                            <th class="text-left px-3 py-1">Ref</th>
                            <th class="text-right px-3 py-1">Qty</th>
                            <th class="text-left px-3 py-1">SN</th>
                            <th class="text-left px-3 py-1">Catatan</th>
                        </tr>
                    </thead>
                    <tbody class="">
                        @forelse ($history as $trx)
                            <tr>
                                <td class="px-3 py-1 text-xs text-gray-500">{{ $trx->created_at->format('d M Y H:i') }}</td>
                                <td class="px-3 py-1 font-mono text-xs">{{ $trx->reference_number }}</td>
                                <td class="px-3 py-1 text-right font-semibold">{{ $trx->quantity }}</td>
                                <td class="px-3 py-1">@include('gudang.partials.sn-cell', ['sn' => $trx->sn])</td>
                                <td class="px-3 py-1 text-xs">{{ $trx->notes ?: '-' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-center py-6 text-gray-400">Belum ada riwayat.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($history->hasPages())
                <div class="p-4 border-t border-gray-200">{{ $history->links() }}</div>
            @endif
        </div>
    </div>
</div>
@endsection
