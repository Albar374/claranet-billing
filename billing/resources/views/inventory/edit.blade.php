@extends('layouts.app')
@section('title', 'Edit Barang')
@section('breadcrumb')
<a href="{{ route('inventory.index') }}" class="text-gray-400 hover:text-gray-600">Stok Barang</a>
<span class="mx-2 text-gray-300">/</span>
<a href="{{ route('inventory.show', $item) }}" class="text-gray-400 hover:text-gray-600">{{ $item->name }}</a>
<span class="mx-2 text-gray-300">/</span>
<span class="text-gray-600">Edit</span>
@endsection

@section('content')
<div class="max-w-2xl">
    <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-6">
        <h2 class="font-semibold text-gray-800 mb-6">Edit Barang</h2>

        @if($errors->any())
        <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-sm mb-4">
            <ul class="list-disc list-inside space-y-1">
                @foreach($errors->all() as $err)<li>{{ $err }}</li>@endforeach
            </ul>
        </div>
        @endif

        <form method="POST" action="{{ route('inventory.update', $item) }}" class="space-y-5">
            @csrf @method('PUT')

            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Kode Barang <span class="text-red-500">*</span></label>
                    <input type="text" name="code" value="{{ old('code', $item->code) }}" required
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Satuan <span class="text-red-500">*</span></label>
                    <select name="unit" required class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                        <option value="">-- Pilih Satuan --</option>
                        @foreach($units as $u)
                        <option value="{{ $u }}" @selected(old('unit', $item->unit) === $u)>{{ $u }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Nama Barang <span class="text-red-500">*</span></label>
                <input type="text" name="name" value="{{ old('name', $item->name) }}" required
                       class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Kategori</label>
                <select name="inventory_category_id" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                    <option value="">-- Tanpa Kategori --</option>
                    @foreach($categories as $cat)
                    <option value="{{ $cat->id }}" @selected(old('inventory_category_id', $item->inventory_category_id) == $cat->id)>{{ $cat->name }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Deskripsi</label>
                <textarea name="description" rows="2"
                          class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">{{ old('description', $item->description) }}</textarea>
            </div>

            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Harga Modal (Rp)</label>
                    <input type="number" name="cost_price" value="{{ old('cost_price', $item->cost_price) }}" min="0" step="100"
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Harga Jual (Rp)</label>
                    <input type="number" name="sell_price" value="{{ old('sell_price', $item->sell_price) }}" min="0" step="100"
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
            </div>

            <div class="bg-blue-50 border border-blue-200 rounded-lg p-3 text-sm text-blue-700">
                <i class="fas fa-info-circle mr-1"></i>
                Stok saat ini: <strong>{{ $item->stock_current }} {{ $item->unit }}</strong>.
                Untuk mengubah stok, gunakan fitur <a href="{{ route('inventory.show', $item) }}" class="underline">Penyesuaian Stok</a>.
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Stok Minimum <span class="text-red-500">*</span></label>
                <input type="number" name="stock_minimum" value="{{ old('stock_minimum', $item->stock_minimum) }}" min="0" required
                       class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Lokasi Penyimpanan</label>
                <input type="text" name="location" value="{{ old('location', $item->location) }}"
                       class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>

            <div class="flex items-center gap-2">
                <input type="checkbox" name="is_active" value="1" id="is_active" {{ $item->is_active ? 'checked' : '' }} class="rounded border-gray-300">
                <label for="is_active" class="text-sm text-gray-700">Barang Aktif</label>
            </div>

            <div class="flex justify-between pt-2">
                <form method="POST" action="{{ route('inventory.destroy', $item) }}"
                      onsubmit="return confirm('Hapus barang ini? Riwayat transaksi juga akan terhapus.')">
                    @csrf @method('DELETE')
                    <button type="submit" class="px-4 py-2 bg-red-50 text-red-600 rounded-xl text-sm hover:bg-red-100">
                        <i class="fas fa-trash mr-1"></i> Hapus
                    </button>
                </form>
                <div class="flex gap-3">
                    <a href="{{ route('inventory.show', $item) }}"
                       class="px-4 py-2 border border-gray-200 rounded-xl text-sm hover:bg-gray-50">Batal</a>
                    <button type="submit"
                            class="px-4 py-2 bg-blue-600 text-white rounded-xl text-sm hover:bg-blue-700">Simpan</button>
                </div>
            </div>
        </form>
    </div>
</div>
@endsection
