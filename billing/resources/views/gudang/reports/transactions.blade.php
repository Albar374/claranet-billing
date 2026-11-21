@extends('layouts.staff-portal', ['portal' => 'gudang'])
@section('title', $title)
@section('header', $title)

@section('content')
@php $userClass = \App\Models\User::class; @endphp
<div class="bg-white rounded-xl border border-gray-200 shadow-sm">
    <div class="px-5 py-3 flex items-center justify-between flex-wrap gap-2 border-b border-gray-100">
        <div>
            <h2 class="font-semibold flex items-center gap-2">
                <i class="fas {{ $icon }} text-blue-600"></i> {{ $title }}
            </h2>
            <p class="text-xs text-gray-500 mt-0.5">
                {{ number_format($transactions->total()) }} entri
                &middot; total qty <span class="font-semibold text-gray-700">{{ number_format($totalQty) }}</span>
            </p>
        </div>
    </div>

    <form method="GET" class="p-4 flex flex-wrap items-end gap-2">
        <div class="flex-1 min-w-[220px]">
            <label class="block text-xs text-gray-500 mb-1">Cari barang / SN / no. ref</label>
            <input type="text" name="q" value="{{ request('q') }}" placeholder="Nama, kode, SN, referensi…"
                   class="w-full border border-gray-300 rounded-lg px-3 py-1.5 text-sm">
        </div>
        <div>
            <label class="block text-xs text-gray-500 mb-1">Dari tanggal</label>
            <input type="date" name="date_from" value="{{ request('date_from') }}"
                   class="border border-gray-300 rounded-lg px-3 py-1.5 text-sm">
        </div>
        <div>
            <label class="block text-xs text-gray-500 mb-1">Sampai tanggal</label>
            <input type="date" name="date_to" value="{{ request('date_to') }}"
                   class="border border-gray-300 rounded-lg px-3 py-1.5 text-sm">
        </div>
        <button class="px-3 py-1.5 rounded-lg bg-gray-700 text-white text-sm hover:bg-gray-800">
            <i class="fas fa-filter"></i> Filter
        </button>
        @if (request()->hasAny(['q', 'date_from', 'date_to']))
            <a href="{{ url()->current() }}" class="px-3 py-1.5 rounded-lg border border-gray-300 text-sm hover:bg-gray-50">Reset</a>
        @endif
    </form>

    <div class="overflow-x-auto">
        <table class="w-full text-xs whitespace-nowrap">
            <thead class="bg-gray-50 text-[10px] uppercase text-gray-500">
                <tr>
                    <th class="text-left px-3 py-2">Tanggal</th>
                    <th class="text-left px-3 py-2">No. Ref</th>
                    <th class="text-left px-3 py-2">Kode</th>
                    <th class="text-left px-3 py-2">Nama Barang</th>
                    <th class="text-left px-3 py-2">SN</th>
                    <th class="text-right px-3 py-2">Qty</th>
                    <th class="text-left px-3 py-2">{{ $contextLabel }}</th>
                    <th class="text-left px-3 py-2">Oleh</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($transactions as $trx)
                    <tr class="hover:bg-gray-50 border-t border-gray-50">
                        <td class="px-3 py-2 text-xs text-gray-500 whitespace-nowrap">{{ $trx->created_at->format('d M Y H:i') }}</td>
                        <td class="px-3 py-2 font-mono text-xs">{{ $trx->reference_number }}</td>
                        <td class="px-3 py-2 font-mono text-xs">{{ $trx->item->code ?? '-' }}</td>
                        <td class="px-3 py-2">
                            <div class="font-medium text-gray-800">{{ $trx->item->name ?? '-' }}</div>
                            <div class="text-xs text-gray-400">{{ $trx->item->category?->name ?? '' }}</div>
                        </td>
                        <td class="px-3 py-2">@include('gudang.partials.sn-cell', ['sn' => $trx->sn])</td>
                        <td class="px-3 py-2 text-right font-semibold">{{ number_format($trx->quantity) }}</td>
                        <td class="px-3 py-2 text-xs text-gray-600">
                            @if ($mode === 'out')
                                @if ($trx->relatedCustomer)
                                    <span class="inline-flex items-center gap-1"><i class="fas fa-user text-gray-400"></i> {{ $trx->relatedCustomer->name }}</span>
                                @elseif ($trx->related_type === $userClass && isset($users[$trx->related_id]))
                                    <span class="inline-flex items-center gap-1"><i class="fas fa-screwdriver-wrench text-gray-400"></i> {{ $users[$trx->related_id]->name }}</span>
                                @else
                                    {{ $trx->reason ?: '—' }}
                                @endif
                            @elseif ($mode === 'customer')
                                <span class="inline-flex items-center gap-1"><i class="fas fa-user text-gray-400"></i> {{ $trx->relatedCustomer?->name ?? '—' }}</span>
                            @else
                                {{ $trx->reason ?: ($trx->notes ?: '—') }}
                            @endif
                        </td>
                        <td class="px-3 py-2 text-xs text-gray-500">{{ $trx->creator->name ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="text-center py-8 text-gray-400">Tidak ada data untuk filter ini.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="p-4 border-t border-gray-200">{{ $transactions->links() }}</div>
</div>
@endsection
