@extends('layouts.reseller-portal')
@section('title', 'Stok Teknisi')
@section('header', 'Gudang — Stok Teknisi')

@section('content')
<div class="space-y-5">

    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Stok Teknisi</h1>
            <p class="text-gray-500 text-sm mt-1">Barang yang sedang dipegang oleh teknisi Anda.</p>
        </div>
        <button type="button" onclick="document.getElementById('modal-serahkan').classList.remove('hidden')"
                class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700">
            <i class="fas fa-hand-holding-box"></i> Serahkan ke Teknisi
        </button>
    </div>

    @if(session('success'))<div class="bg-green-50 border border-green-200 text-green-700 px-4 py-2.5 rounded-xl text-sm">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="bg-red-50 border border-red-200 text-red-700 px-4 py-2.5 rounded-xl text-sm">{{ session('error') }}</div>@endif

    @if($teknisi->isEmpty())
    <div class="bg-white rounded-xl border border-gray-200 py-16 text-center text-gray-400">
        <i class="fas fa-user-slash text-4xl mb-3 block opacity-30"></i>
        <p class="text-sm">Belum ada teknisi. Tambahkan teknisi terlebih dahulu.</p>
    </div>
    @else
    <div class="space-y-4">
        @foreach($teknisi as $tek)
        @php $tekHoldings = $holdings->get($tek->id, collect()); @endphp
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
            <div class="px-5 py-3.5 border-b border-gray-100 flex items-center justify-between">
                <div class="flex items-center gap-3">
                    <div class="w-8 h-8 rounded-full bg-purple-100 flex items-center justify-center text-purple-700 font-bold text-sm">
                        {{ strtoupper(substr($tek->name, 0, 1)) }}
                    </div>
                    <span class="font-semibold text-gray-800 text-sm">{{ $tek->name }}</span>
                </div>
                <span class="text-xs text-gray-400">{{ $tekHoldings->sum('qty') }} total item</span>
            </div>
            @if($tekHoldings->isEmpty())
            <div class="px-5 py-5 text-sm text-gray-400 text-center">Tidak ada barang yang dipegang.</div>
            @else
            <div class="divide-y divide-gray-50">
                @foreach($tekHoldings as $h)
                <div class="px-5 py-3 flex items-center justify-between gap-3">
                    <div class="min-w-0">
                        <p class="text-sm font-medium text-gray-800 truncate">{{ $h->item?->name ?? '—' }}</p>
                        <p class="text-xs text-gray-400">{{ $h->item?->code ?? '' }} @if($h->item?->category) · {{ $h->item->category->name }} @endif</p>
                    </div>
                    <div class="flex items-center gap-3 shrink-0">
                        <span class="font-bold text-purple-700 text-sm">{{ $h->qty }} {{ $h->item?->unit }}</span>
                        <form method="POST" action="{{ route('reseller.gudang.teknisi.tarik') }}" class="inline-flex items-center gap-1.5">
                            @csrf
                            <input type="hidden" name="inventory_item_id" value="{{ $h->inventory_item_id }}">
                            <input type="hidden" name="user_id" value="{{ $tek->id }}">
                            <input type="number" name="quantity" value="1" min="1" max="{{ $h->qty }}"
                                   class="w-14 px-2 py-1 border border-gray-300 rounded text-xs text-center focus:outline-none focus:ring-1 focus:ring-blue-500">
                            <button type="submit" onclick="return confirm('Tarik {{ $h->qty }} {{ $h->item?->unit }} {{ $h->item?->name }} dari {{ $tek->name }}?')"
                                    class="px-2 py-1 bg-amber-50 text-amber-700 border border-amber-200 rounded text-xs hover:bg-amber-100">
                                <i class="fas fa-arrow-left mr-1"></i> Tarik
                            </button>
                        </form>
                    </div>
                </div>
                @endforeach
            </div>
            @endif
        </div>
        @endforeach
    </div>
    @endif

</div>

{{-- Modal Serahkan --}}
@php
$allItems = \App\Models\InventoryItem::where('reseller_id', $r->id)->where('is_active', true)->where('stock_current', '>', 0)->orderBy('name')->get();
@endphp
<div id="modal-serahkan" class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-xl w-full max-w-sm p-6">
        <div class="flex items-center justify-between mb-4">
            <h3 class="font-semibold text-gray-800"><i class="fas fa-hand-holding-box text-blue-500 mr-2"></i>Serahkan ke Teknisi</h3>
            <button type="button" onclick="document.getElementById('modal-serahkan').classList.add('hidden')" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
        </div>
        <form method="POST" action="{{ route('reseller.gudang.teknisi.serahkan') }}" class="space-y-3">
            @csrf
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Teknisi <span class="text-red-500">*</span></label>
                <select name="user_id" required class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                    <option value="">— Pilih Teknisi —</option>
                    @foreach($teknisi as $tek)<option value="{{ $tek->id }}">{{ $tek->name }}</option>@endforeach
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Barang <span class="text-red-500">*</span></label>
                <select name="inventory_item_id" required class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                    <option value="">— Pilih Barang —</option>
                    @foreach($allItems as $it)<option value="{{ $it->id }}">{{ $it->name }} (stok: {{ $it->stock_current }} {{ $it->unit }})</option>@endforeach
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Jumlah <span class="text-red-500">*</span></label>
                <input type="number" name="quantity" min="1" required class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Serial Number (opsional)</label>
                <input type="text" name="sn" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Catatan (opsional)</label>
                <input type="text" name="notes" maxlength="255" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="document.getElementById('modal-serahkan').classList.add('hidden')" class="px-4 py-2 border border-gray-200 rounded-xl text-sm hover:bg-gray-50">Batal</button>
                <button type="submit" class="px-4 py-2 bg-blue-600 text-white rounded-xl text-sm hover:bg-blue-700"><i class="fas fa-check mr-1"></i> Serahkan</button>
            </div>
        </form>
    </div>
</div>
@endsection
