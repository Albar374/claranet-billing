@extends('layouts.app')
@section('title', 'Draft Pembelian ' . $d->number)
@section('breadcrumb')
<a href="{{ route('inventory.low-stock') }}" class="text-gray-400 hover:text-gray-600"><i class="fas fa-boxes-stacked mr-1"></i> Stok Menipis</a>
<span class="text-gray-300 mx-1">/</span>
<span class="text-gray-500">{{ $d->number }}</span>
@endsection
@section('content')
@php
    $badge = [
        'draft'     => ['bg-gray-100 text-gray-600', 'Draft'],
        'ordered'   => ['bg-blue-100 text-blue-700', 'Dipesan'],
        'received'  => ['bg-green-100 text-green-700', 'Diterima'],
        'cancelled' => ['bg-red-100 text-red-600', 'Dibatalkan'],
    ];
    [$bc, $bl] = $badge[$d->status] ?? $badge['draft'];
    $total = $rows->sum(fn ($r) => (int) $r->qty * (float) $r->unit_price);
    $open = in_array($d->status, ['draft', 'ordered'], true);
    $fmt = fn ($v) => $v ? \Illuminate\Support\Carbon::parse($v)->format('d M Y, H:i') : null;
@endphp
<div class="space-y-4 max-w-5xl">
    @if(session('success'))
    <div class="bg-green-50 border border-green-200 text-green-700 text-sm px-4 py-3 rounded-xl flex items-center gap-2"><i class="fas fa-circle-check"></i> {{ session('success') }}</div>
    @endif
    @if(session('error'))
    <div class="bg-red-50 border border-red-200 text-red-700 text-sm px-4 py-3 rounded-xl flex items-center gap-2"><i class="fas fa-circle-exclamation"></i> {{ session('error') }}</div>
    @endif

    <div class="flex items-start justify-between flex-wrap gap-3">
        <div>
            <div class="flex items-center gap-2">
                <span class="font-mono text-sm font-bold text-gray-700 bg-gray-100 px-2.5 py-1 rounded-lg">{{ $d->number }}</span>
                <span class="inline-flex px-2.5 py-0.5 rounded-full text-xs font-semibold {{ $bc }}">{{ $bl }}</span>
            </div>
            <p class="text-xs text-gray-400 mt-1.5">
                Dibuat {{ $fmt($d->created_at) }}@if($creator) oleh {{ $creator }}@endif
                @if($d->ordered_at) · Dipesan {{ $fmt($d->ordered_at) }}@endif
                @if($d->received_at) · Diterima {{ $fmt($d->received_at) }}@endif
                @if($d->cancelled_at) · Dibatalkan {{ $fmt($d->cancelled_at) }}@endif
            </p>
            @if($d->supplier_name)<p class="text-sm text-gray-700 mt-1">Supplier: <span class="font-medium">{{ $d->supplier_name }}</span></p>@endif
            @if($d->notes)<p class="text-sm text-gray-500 mt-1 whitespace-pre-line">{{ $d->notes }}</p>@endif
        </div>
        <div class="flex items-center gap-2 flex-wrap">
            <a href="{{ route('inventory.low-stock.drafts.show', ['draft' => $d->id, 'print' => 1]) }}" target="_blank" class="inline-flex items-center gap-1.5 px-3 py-2 border border-gray-200 text-gray-600 text-sm rounded-xl hover:bg-gray-50"><i class="fas fa-print"></i> Cetak</a>
            @if($canEdit && $d->status === 'draft')
            <form method="POST" action="{{ route('inventory.low-stock.drafts.update', $d->id) }}">@csrf @method('PUT')
                <input type="hidden" name="status" value="ordered">
                <button class="inline-flex items-center gap-1.5 px-3 py-2 bg-blue-600 text-white text-sm rounded-xl hover:bg-blue-700"><i class="fas fa-cart-shopping"></i> Tandai Dipesan</button>
            </form>
            @endif
            @if($canEdit && $open)
            <form method="POST" action="{{ route('inventory.low-stock.drafts.update', $d->id) }}" onsubmit="return confirm('Batalkan draft ini?')">@csrf @method('PUT')
                <input type="hidden" name="status" value="cancelled">
                <button class="inline-flex items-center gap-1.5 px-3 py-2 border border-red-200 text-red-600 text-sm rounded-xl hover:bg-red-50"><i class="fas fa-xmark"></i> Batalkan</button>
            </form>
            @endif
        </div>
    </div>

    <form method="POST" action="{{ route('inventory.low-stock.drafts.update', $d->id) }}" class="bg-white rounded-xl border border-gray-100 shadow-sm"
          onsubmit="return confirm('Tandai diterima? Stok barang tanpa SN akan otomatis ditambah.')">
        @csrf @method('PUT')
        <input type="hidden" name="status" value="received">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs text-gray-500 uppercase">
                    <tr><th class="px-4 py-2 text-left">Barang</th><th class="px-4 py-2 text-right">Stok saat draft</th><th class="px-4 py-2 text-right">Jumlah</th><th class="px-4 py-2 text-right">Harga</th><th class="px-4 py-2 text-right">Subtotal</th><th class="px-4 py-2 text-right">Diterima</th><th class="px-4 py-2 text-left">Catatan</th></tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach($rows as $r)
                    <tr>
                        <td class="px-4 py-2"><span class="font-medium text-gray-800">{{ $r->item_name }}</span> <span class="text-xs text-gray-400 font-mono">{{ $r->item_code }}</span></td>
                        <td class="px-4 py-2 text-right text-gray-600">{{ $r->stock_current }}/{{ $r->stock_minimum }}</td>
                        <td class="px-4 py-2 text-right">{{ $r->qty }} {{ $r->unit }}</td>
                        <td class="px-4 py-2 text-right">{{ number_format((float) $r->unit_price, 0, ',', '.') }}</td>
                        <td class="px-4 py-2 text-right">{{ number_format((int) $r->qty * (float) $r->unit_price, 0, ',', '.') }}</td>
                        <td class="px-4 py-2 text-right">
                            @if($canEdit && $open)
                            <input type="number" min="0" name="received[{{ $r->id }}]" value="{{ $r->qty }}" class="w-20 px-2 py-1 border border-gray-300 rounded text-right text-sm">
                            @else
                            {{ $r->received_qty }} @if($r->stock_added)<i class="fas fa-circle-check text-green-500" title="Stok sudah ditambah"></i>@endif
                            @endif
                        </td>
                        <td class="px-4 py-2 text-xs text-gray-500">
                            {{ $r->receive_note }}
                            @if(!$r->stock_added && $r->receive_note && $r->inventory_item_id)
                            <a href="{{ route('inventory.show', $r->inventory_item_id) }}" class="text-blue-600 hover:underline ml-1">Barang Masuk</a>
                            @endif
                        </td>
                    </tr>
                    @endforeach
                    <tr class="bg-gray-50"><td colspan="4" class="px-4 py-2 text-right font-semibold">Total perkiraan</td><td class="px-4 py-2 text-right font-semibold">Rp {{ number_format($total, 0, ',', '.') }}</td><td colspan="2"></td></tr>
                </tbody>
            </table>
        </div>
        @if($canEdit && $open)
        <div class="px-5 py-4 border-t border-gray-100 flex items-center justify-between gap-3 flex-wrap">
            <p class="text-xs text-gray-500">Barang ber-SN (mis. ONT) tidak ditambah otomatis — input lewat form Barang Masuk di detail barang.</p>
            <button type="submit" class="inline-flex items-center gap-1.5 px-4 py-2 bg-green-600 text-white text-sm font-medium rounded-lg hover:bg-green-700"><i class="fas fa-box-open"></i> Tandai Diterima</button>
        </div>
        @endif
    </form>
</div>
@endsection
