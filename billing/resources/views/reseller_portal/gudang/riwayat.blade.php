@extends('layouts.reseller-portal')
@section('title', 'Riwayat Pergerakan')
@section('header', 'Gudang — Riwayat')

@section('content')
<div class="space-y-5">

    <div>
        <h1 class="text-2xl font-bold text-gray-800">Riwayat Pergerakan</h1>
        <p class="text-gray-500 text-sm mt-1">Semua transaksi masuk, keluar, dan penyesuaian stok gudang.</p>
    </div>

    {{-- Filter --}}
    <form method="GET" action="{{ route('reseller.gudang.riwayat') }}"
          class="bg-white rounded-xl border border-gray-200 p-3 flex flex-wrap gap-2 items-center">
        <input type="text" name="q" value="{{ request('q') }}" placeholder="Cari nama / kode barang…"
               class="flex-1 min-w-48 px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
        <select name="type" class="px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            <option value="">— Semua Tipe —</option>
            <option value="in"         @selected(request('type')==='in')>Masuk</option>
            <option value="out"        @selected(request('type')==='out')>Keluar</option>
            <option value="adjustment" @selected(request('type')==='adjustment')>Penyesuaian</option>
            <option value="damaged"    @selected(request('type')==='damaged')>Rusak</option>
        </select>
        <button class="px-4 py-2 bg-blue-600 text-white text-sm rounded-lg hover:bg-blue-700"><i class="fas fa-filter mr-1"></i>Filter</button>
        @if(request()->hasAny(['q','type']))
        <a href="{{ route('reseller.gudang.riwayat') }}" class="px-3 py-2 text-gray-500 text-sm hover:text-gray-700"><i class="fas fa-times mr-1"></i>Reset</a>
        @endif
        <div class="ml-auto text-xs text-gray-400">{{ $transactions->total() }} transaksi</div>
    </form>

    <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
        @if($transactions->isEmpty())
        <div class="py-16 text-center text-gray-400">
            <i class="fas fa-clock-rotate-left text-4xl mb-3 block opacity-30"></i>
            <p class="text-sm">Belum ada riwayat transaksi.</p>
        </div>
        @else
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-gray-500 text-xs uppercase tracking-wide border-b border-gray-100">
                    <tr>
                        <th class="px-4 py-3 text-left">No. Ref</th>
                        <th class="px-4 py-3 text-left">Barang</th>
                        <th class="px-4 py-3 text-left">Tipe</th>
                        <th class="px-4 py-3 text-center w-16">Qty</th>
                        <th class="px-4 py-3 text-center w-20">Sebelum</th>
                        <th class="px-4 py-3 text-center w-20">Sesudah</th>
                        <th class="px-4 py-3 text-left">Keterangan</th>
                        <th class="px-4 py-3 text-left">Oleh</th>
                        <th class="px-4 py-3 text-left">Tanggal</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                    @foreach($transactions as $trx)
                    @php
                        $tcls = match($trx->type) {
                            'in'         => 'bg-emerald-100 text-emerald-700',
                            'out'        => 'bg-blue-100 text-blue-700',
                            'adjustment' => 'bg-purple-100 text-purple-700',
                            'damaged'    => 'bg-red-100 text-red-700',
                            default      => 'bg-gray-100 text-gray-600',
                        };
                        $tlabel = match($trx->type) {
                            'in'         => 'Masuk',
                            'out'        => 'Keluar',
                            'adjustment' => 'Adj.',
                            'damaged'    => 'Rusak',
                            default      => ucfirst($trx->type),
                        };
                    @endphp
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-2.5 font-mono text-xs text-blue-700">{{ $trx->reference_number }}</td>
                        <td class="px-4 py-2.5">
                            <p class="font-medium text-gray-800">{{ $trx->item?->name ?? '—' }}</p>
                            <p class="text-[11px] text-gray-400 font-mono">{{ $trx->item?->code ?? '' }}</p>
                        </td>
                        <td class="px-4 py-2.5"><span class="inline-flex px-2 py-0.5 rounded text-xs font-semibold {{ $tcls }}">{{ $tlabel }}</span></td>
                        <td class="px-4 py-2.5 text-center font-bold {{ $trx->type === 'in' ? 'text-emerald-600' : 'text-gray-700' }}">{{ $trx->quantity }}</td>
                        <td class="px-4 py-2.5 text-center text-gray-500">{{ $trx->stock_before }}</td>
                        <td class="px-4 py-2.5 text-center font-semibold text-gray-800">{{ $trx->stock_after }}</td>
                        <td class="px-4 py-2.5 text-gray-500 text-xs max-w-[180px] truncate">{{ $trx->reason }}</td>
                        <td class="px-4 py-2.5 text-xs text-gray-500">{{ $trx->creator?->name ?? '—' }}</td>
                        <td class="px-4 py-2.5 text-xs text-gray-500 whitespace-nowrap">{{ $trx->created_at->format('d M Y H:i') }}</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @if($transactions->hasPages())
        <div class="px-4 py-3 border-t border-gray-100">{{ $transactions->links() }}</div>
        @endif
        @endif
    </div>

</div>
@endsection
