@extends('layouts.staff-portal', ['portal' => 'gudang'])
@section('title', $mode === 'create' ? 'Tambah Barang' : 'Edit Barang')
@section('header', $mode === 'create' ? 'Tambah Barang Baru' : 'Edit: ' . $item->name)

@section('content')
<form method="POST"
      action="{{ $mode === 'create' ? route('gudang.items.store') : route('gudang.items.update', $item->id) }}"
      class="bg-white rounded-xl border border-gray-200 shadow-sm p-6 max-w-4xl">
    @csrf
    @if ($mode === 'edit') @method('PUT') @endif

    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Kode Barang <span class="text-red-500">*</span></label>
            <input type="text" name="code" required value="{{ old('code', $item->code) }}"
                   class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm font-mono"
                   {{ $mode === 'edit' ? '' : '' }}>
        </div>

        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Nama Barang <span class="text-red-500">*</span></label>
            <input type="text" name="name" required value="{{ old('name', $item->name) }}"
                   class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
        </div>

        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Kategori</label>
            <select name="inventory_category_id" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                <option value="">— Tanpa Kategori —</option>
                @foreach ($categories as $c)
                    <option value="{{ $c->id }}" @selected(old('inventory_category_id', $item->inventory_category_id) == $c->id)>{{ $c->name }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Satuan <span class="text-red-500">*</span></label>
            <input list="unitList" name="unit" required value="{{ old('unit', $item->unit) }}"
                   class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
            <datalist id="unitList">
                @foreach ($units as $u) <option value="{{ $u }}"> @endforeach
            </datalist>
        </div>

        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Harga Beli</label>
            <input type="number" name="cost_price" min="0" step="0.01" value="{{ old('cost_price', $item->cost_price) }}"
                   class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
        </div>

        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Harga Jual</label>
            <input type="number" name="sell_price" min="0" step="0.01" value="{{ old('sell_price', $item->sell_price) }}"
                   class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
        </div>

        @if ($mode === 'create')
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Stok Awal <span class="text-red-500">*</span></label>
                <input type="number" name="stock_current" min="0" required value="{{ old('stock_current', 0) }}"
                       class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
            </div>
        @else
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Stok Saat Ini</label>
                <input type="number" value="{{ $item->stock_current }}" readonly
                       class="w-full border border-gray-200 bg-gray-50 rounded-lg px-3 py-2 text-sm">
                <p class="text-xs text-gray-500 mt-1">Gunakan tombol "Sesuaikan Stok" di daftar barang untuk merubah stok.</p>
            </div>
        @endif

        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Stok Minimum <span class="text-red-500">*</span></label>
            <input type="number" name="stock_minimum" min="0" required value="{{ old('stock_minimum', $item->stock_minimum) }}"
                   class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
        </div>

        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Lokasi Gudang</label>
            <input type="text" name="location" value="{{ old('location', $item->location) }}"
                   placeholder="Lokasi penyimpanan (opsional)"
                   class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
        </div>

        @if ($mode === 'create')
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Serial Number (opsional)</label>
                <input type="text" name="sn" value="{{ old('sn') }}" placeholder="Pisahkan dengan koma"
                       class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
            </div>
        @endif

        <div class="md:col-span-2">
            <label class="block text-sm font-medium text-gray-700 mb-1">Deskripsi</label>
            <textarea name="description" rows="3" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">{{ old('description', $item->description) }}</textarea>
        </div>

        <div class="md:col-span-2">
            <label class="inline-flex items-center gap-2 text-sm">
                <input type="hidden" name="is_active" value="0">
                <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $item->is_active ?? true))>
                <span>Aktif</span>
            </label>
        </div>
    </div>

    <div class="mt-6 flex justify-end gap-2">
        <a href="{{ route('gudang.items') }}" class="px-4 py-2 rounded-lg border border-gray-300 text-sm hover:bg-gray-50">Batal</a>
        <button type="submit" class="px-4 py-2 rounded-lg bg-blue-600 text-white text-sm hover:bg-blue-700">
            <i class="fas fa-save mr-1"></i> Simpan
        </button>
    </div>
</form>
@endsection
