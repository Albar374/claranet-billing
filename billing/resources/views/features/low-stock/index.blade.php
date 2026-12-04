@extends('layouts.app')
@section('title', 'Stok Menipis')
@section('breadcrumb')
<a href="{{ route('inventory.index') }}" class="text-gray-400 hover:text-gray-600"><i class="fas fa-boxes-stacked mr-1"></i> Inventaris</a>
<span class="text-gray-300 mx-1">/</span>
<span class="text-gray-500">Stok Menipis</span>
@endsection

@section('content')
@php
    $inp = 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500';
    $badge = [
        'draft'     => ['bg-gray-100 text-gray-600', 'Draft'],
        'ordered'   => ['bg-blue-100 text-blue-700', 'Dipesan'],
        'received'  => ['bg-green-100 text-green-700', 'Diterima'],
        'cancelled' => ['bg-red-100 text-red-600', 'Dibatalkan'],
    ];
@endphp
<div class="space-y-4">
    @if(session('success'))
    <div class="bg-green-50 border border-green-200 text-green-700 text-sm px-4 py-3 rounded-xl flex items-center gap-2"><i class="fas fa-circle-check"></i> {{ session('success') }}</div>
    @endif
    @if(session('error'))
    <div class="bg-red-50 border border-red-200 text-red-700 text-sm px-4 py-3 rounded-xl flex items-center gap-2"><i class="fas fa-circle-exclamation"></i> {{ session('error') }}</div>
    @endif
    @if($errors->any())
    <div class="bg-red-50 border border-red-200 text-red-700 text-sm px-4 py-3 rounded-xl">{{ $errors->first() }}</div>
    @endif

    <div class="flex items-start justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-xl font-bold text-gray-800">Stok Menipis</h1>
            <p class="text-xs text-gray-500 mt-1">Barang gudang dengan stok sama atau di bawah stok minimum. Saran pesan = {{ rtrim(rtrim(number_format($settings['multiplier'], 1, ',', '.'), '0'), ',') }} × minimum − stok sekarang.</p>
        </div>
        @if(\Illuminate\Support\Facades\Route::has('inventory.low-stock.export') && !auth()->user()?->hidesNominal())
        <a href="{{ route('inventory.low-stock.export') }}" class="inline-flex items-center gap-2 px-4 py-2 bg-green-600 text-white text-sm font-medium rounded-xl hover:bg-green-700" title="Daftar stok menipis + seluruh draft pembelian"><i class="fas fa-file-excel"></i> Ekspor Excel</a>
        @endif
    </div>

    @unless($ready)
    <div class="bg-amber-50 border border-amber-200 text-amber-700 text-sm px-4 py-3 rounded-xl">Tabel draft pembelian belum ada. Jalankan <code>php artisan migrate</code>.</div>
    @endunless

    @if(!$settings['enabled'])
    <div class="bg-gray-50 border border-gray-200 text-gray-600 text-sm px-4 py-3 rounded-xl">Fitur Stok Menipis nonaktif. Aktifkan di pengaturan di bawah.</div>
    @else
    <form method="POST" action="{{ route('inventory.low-stock.drafts.store') }}" class="bg-white rounded-xl border border-gray-100 shadow-sm"
          x-data="{ all: false }">
        @csrf
        <div class="px-5 py-3.5 border-b border-gray-100 flex items-center justify-between gap-2 flex-wrap">
            <h3 class="text-sm font-semibold text-gray-800"><i class="fas fa-triangle-exclamation text-amber-500 mr-2"></i>{{ $items->count() }} barang perlu dipesan</h3>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs text-gray-500 uppercase">
                    <tr>
                        @if($canEdit)<th class="px-4 py-2 w-8"><input type="checkbox" x-model="all" @change="$root.querySelectorAll('.ls-item').forEach(c => c.checked = all)" class="rounded border-gray-300"></th>@endif
                        <th class="px-4 py-2 text-left">Barang</th>
                        <th class="px-4 py-2 text-left">Kategori</th>
                        <th class="px-4 py-2 text-right">Stok</th>
                        <th class="px-4 py-2 text-right">Minimum</th>
                        <th class="px-4 py-2 text-right">Saran Pesan</th>
                        <th class="px-4 py-2"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($items as $it)
                    <tr class="hover:bg-gray-50">
                        @if($canEdit)<td class="px-4 py-2"><input type="checkbox" name="item_ids[]" value="{{ $it->id }}" class="ls-item rounded border-gray-300"></td>@endif
                        <td class="px-4 py-2"><span class="font-medium text-gray-800">{{ $it->name }}</span> <span class="text-xs text-gray-400 font-mono">{{ $it->code }}</span></td>
                        <td class="px-4 py-2 text-gray-600">{{ $it->category?->name ?? '—' }}</td>
                        <td class="px-4 py-2 text-right font-semibold {{ $it->stock_current <= 0 ? 'text-red-600' : 'text-amber-600' }}">{{ $it->stock_current }} {{ $it->unit }}</td>
                        <td class="px-4 py-2 text-right text-gray-600">{{ $it->stock_minimum }}</td>
                        <td class="px-4 py-2 text-right">
                            @if($canEdit)
                            <input type="number" name="qty[{{ $it->id }}]" min="0" value="{{ $it->suggested_qty }}" class="w-24 px-2 py-1 border border-gray-300 rounded text-right text-sm">
                            @else
                            {{ $it->suggested_qty }}
                            @endif
                        </td>
                        <td class="px-4 py-2 text-right"><a href="{{ route('inventory.show', $it->id) }}" class="text-xs text-blue-600 hover:underline">Detail</a></td>
                    </tr>
                    @empty
                    <tr><td colspan="7" class="px-4 py-8 text-center text-gray-400 text-sm"><i class="fas fa-circle-check text-green-500 mr-1"></i>Semua stok aman.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($canEdit && $items->isNotEmpty() && $ready)
        <div class="px-5 py-4 border-t border-gray-100 grid grid-cols-1 md:grid-cols-3 gap-3 items-end">
            <label class="text-xs text-gray-600">Supplier (opsional)<input type="text" name="supplier_name" maxlength="255" class="{{ $inp }} mt-1"></label>
            <label class="text-xs text-gray-600">Catatan (opsional)<input type="text" name="notes" maxlength="2000" class="{{ $inp }} mt-1"></label>
            <button type="submit" class="inline-flex justify-center items-center gap-1.5 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-lg hover:bg-blue-700">
                <i class="fas fa-file-circle-plus"></i> Buat Draft Pembelian
            </button>
        </div>
        @endif
    </form>
    @endif

    {{-- Draft pembelian terbaru --}}
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm">
        <div class="px-5 py-3.5 border-b border-gray-100"><h3 class="text-sm font-semibold text-gray-800"><i class="fas fa-file-invoice text-blue-500 mr-2"></i>Draft Pembelian</h3></div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs text-gray-500 uppercase">
                    <tr><th class="px-4 py-2 text-left">Nomor</th><th class="px-4 py-2 text-left">Tanggal</th><th class="px-4 py-2 text-left">Supplier</th><th class="px-4 py-2 text-right">Barang</th><th class="px-4 py-2 text-right">Perkiraan</th><th class="px-4 py-2 text-left">Status</th></tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($drafts as $d)
                    @php [$bc, $bl] = $badge[$d->status] ?? $badge['draft']; @endphp
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-2"><a href="{{ route('inventory.low-stock.drafts.show', $d->id) }}" class="font-mono text-blue-600 hover:underline">{{ $d->number }}</a></td>
                        <td class="px-4 py-2 text-gray-600">{{ \Illuminate\Support\Carbon::parse($d->created_at)->format('d M Y, H:i') }}</td>
                        <td class="px-4 py-2 text-gray-600">{{ $d->supplier_name ?: '—' }}</td>
                        <td class="px-4 py-2 text-right">{{ $d->items_count }}</td>
                        <td class="px-4 py-2 text-right">Rp {{ number_format((float) $d->total, 0, ',', '.') }}</td>
                        <td class="px-4 py-2"><span class="inline-flex px-2 py-0.5 rounded-full text-[11px] font-medium {{ $bc }}">{{ $bl }}</span></td>
                    </tr>
                    @empty
                    <tr><td colspan="6" class="px-4 py-6 text-center text-gray-400 text-sm">Belum ada draft pembelian.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @if($canEdit)
    <details class="bg-white rounded-xl border border-gray-100 shadow-sm">
        <summary class="px-5 py-3.5 text-sm font-semibold text-gray-800 cursor-pointer select-none"><i class="fas fa-sliders text-gray-400 mr-2"></i>Pengaturan</summary>
        <form method="POST" action="{{ route('inventory.low-stock.settings.update') }}" class="px-5 pb-5 grid grid-cols-1 md:grid-cols-3 gap-3 text-sm">
            @csrf @method('PUT')
            <label class="flex items-center gap-2 md:col-span-3"><input type="checkbox" name="inventory_lowstock_enabled" value="1" class="rounded border-gray-300 text-blue-600" {{ $settings['enabled'] ? 'checked' : '' }}> Aktifkan Stok Menipis & peringatan harian (08:00)</label>
            <label class="text-xs text-gray-600">Pengali saran pesan (× minimum)<input type="number" step="0.5" min="1" max="20" name="inventory_reorder_multiplier" value="{{ $settings['multiplier'] }}" class="{{ $inp }} mt-1"></label>
            <label class="text-xs text-gray-600 md:col-span-2">Nomor WA penerima ringkasan (opsional, pisahkan koma)<input type="text" name="inventory_lowstock_wa" value="{{ $settings['wa'] }}" maxlength="500" placeholder="62812xxxx, 62813xxxx" class="{{ $inp }} mt-1"></label>
            <div class="md:col-span-3"><button type="submit" class="px-4 py-2 bg-gray-800 text-white rounded-lg hover:bg-gray-900">Simpan</button></div>
        </form>
    </details>
    @endif
</div>
@endsection
