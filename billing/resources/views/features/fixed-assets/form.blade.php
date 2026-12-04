@extends('layouts.app')
@section('title', $asset->exists ? 'Ubah Aset ' . $asset->code : 'Tambah Aset Tetap')
@section('breadcrumb')
<a href="{{ route('fixed-assets.index') }}" class="text-gray-400 hover:text-gray-600"><i class="fas fa-boxes-stacked mr-1"></i> Aset Tetap</a>
<span class="text-gray-300 mx-1">/</span><span class="text-gray-600">{{ $asset->exists ? $asset->code : 'Tambah' }}</span>
@endsection

@use('App\Support\Features\FixedAsset\FixedAsset')
@section('content')
@php
    $inp = 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500';
    $ro = $locked ? ' bg-gray-100 cursor-not-allowed' : '';
    $locType = old('location_type', $asset->location_type);
    $locId = (int) old('location_ids.' . ($locType ?: 'none'), $asset->location_id);
@endphp
<div class="max-w-3xl space-y-5">
    <h1 class="text-2xl font-bold text-gray-800">{{ $asset->exists ? 'Ubah Aset ' . $asset->code : 'Tambah Aset Tetap' }}</h1>

    @if($locked)
    <div class="px-4 py-2.5 bg-yellow-50 border border-yellow-200 text-yellow-800 text-sm rounded-xl">
        <i class="fas fa-lock mr-1"></i> Aset sudah punya penyusutan dibukukan — tanggal &amp; harga perolehan, nilai residu, umur ekonomis dan metode dikunci.
    </div>
    @endif

    <form method="POST" action="{{ $asset->exists ? route('fixed-assets.update', $asset->id) : route('fixed-assets.store') }}" class="bg-white rounded-xl shadow-sm border border-gray-100 p-5 space-y-4">
        @csrf
        @if($asset->exists) @method('PUT') @endif

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div><label class="block text-sm text-gray-600 mb-1">Kode aset</label>
                <input type="text" name="code" value="{{ old('code', $asset->code) }}" maxlength="60" placeholder="Kosongkan → otomatis AT-{{ now()->format('Y') }}-0001" class="{{ $inp }}"></div>
            <div><label class="block text-sm text-gray-600 mb-1">Nama aset <span class="text-red-500">*</span></label>
                <input type="text" name="name" value="{{ old('name', $asset->name) }}" maxlength="150" required class="{{ $inp }}"></div>
            <div><label class="block text-sm text-gray-600 mb-1">Kategori <span class="text-red-500">*</span></label>
                <select name="category" class="{{ $inp }} bg-white">
                    @foreach(FixedAsset::CATEGORIES as $k => $v)<option value="{{ $k }}" @selected(old('category', $asset->category) === $k)>{{ $v }}</option>@endforeach
                </select></div>
            <div><label class="block text-sm text-gray-600 mb-1">Nomor seri</label>
                <input type="text" name="serial_number" value="{{ old('serial_number', $asset->serial_number) }}" maxlength="100" class="{{ $inp }}"></div>
        </div>

        <div class="border-t border-gray-100 pt-4 grid grid-cols-1 md:grid-cols-3 gap-4">
            <div><label class="block text-sm text-gray-600 mb-1">Tanggal perolehan <span class="text-red-500">*</span></label>
                <input type="date" name="acquisition_date" value="{{ old('acquisition_date', $asset->acquisition_date?->format('Y-m-d')) }}" required @readonly($locked) class="{{ $inp . $ro }}"></div>
            <div><label class="block text-sm text-gray-600 mb-1">Harga perolehan (Rp) <span class="text-red-500">*</span></label>
                <input type="number" name="cost" value="{{ old('cost', $asset->cost !== null ? (float) $asset->cost : '') }}" min="1" step="0.01" required @readonly($locked) class="{{ $inp . $ro }}"></div>
            <div><label class="block text-sm text-gray-600 mb-1">Nilai residu (Rp)</label>
                <input type="number" name="residual_value" value="{{ old('residual_value', (float) $asset->residual_value) }}" min="0" step="0.01" @readonly($locked) class="{{ $inp . $ro }}"></div>
            <div><label class="block text-sm text-gray-600 mb-1">Umur ekonomis (bulan) <span class="text-red-500">*</span></label>
                <input type="number" name="useful_life_months" value="{{ old('useful_life_months', $asset->useful_life_months) }}" min="1" max="{{ FixedAsset::MAX_LIFE_MONTHS }}" required @readonly($locked) class="{{ $inp . $ro }}">
                <p class="text-xs text-gray-400 mt-1">Contoh: 48 (4 th) perangkat jaringan, 96 (8 th) kendaraan.</p></div>
            <div class="md:col-span-2"><label class="block text-sm text-gray-600 mb-1">Metode penyusutan</label>
                @if($locked)
                <input type="hidden" name="method" value="{{ $asset->method }}">
                <input type="text" value="{{ $asset->methodLabel() }}" readonly class="{{ $inp . $ro }}">
                @else
                <select name="method" class="{{ $inp }} bg-white">
                    @foreach(FixedAsset::METHODS as $k => $v)<option value="{{ $k }}" @selected(old('method', $asset->method) === $k)>{{ $v }}</option>@endforeach
                </select>
                @endif
                <p class="text-xs text-gray-400 mt-1">Penyusutan mulai bulan perolehan. Saldo menurun ganda: nilai buku × 2 ÷ umur per bulan, beralih ke garis lurus bila lebih besar, tidak di bawah residu.</p></div>
        </div>

        <div class="border-t border-gray-100 pt-4 grid grid-cols-1 md:grid-cols-3 gap-4" x-data="{ t: @js($locType ?? '') }">
            <div><label class="block text-sm text-gray-600 mb-1">Jenis lokasi</label>
                <select name="location_type" x-model="t" class="{{ $inp }} bg-white">
                    <option value="">— tanpa lokasi —</option>
                    @foreach(FixedAsset::LOCATION_TYPES as $k => $v)<option value="{{ $k }}" @selected($locType === $k)>{{ $v }}</option>@endforeach
                </select></div>
            @foreach(['pop' => 'POP', 'zone' => 'Area', 'office' => 'Kantor'] as $type => $label)
            <div x-show="t === '{{ $type }}'" x-cloak><label class="block text-sm text-gray-600 mb-1">{{ $label }}</label>
                <select name="location_ids[{{ $type }}]" class="{{ $inp }} bg-white">
                    <option value="">— pilih {{ $label }} —</option>
                    @foreach($locations[$type] ?? [] as $id => $name)<option value="{{ $id }}" @selected($locType === $type && $locId === (int) $id)>{{ $name }}</option>@endforeach
                </select></div>
            @endforeach
            <div><label class="block text-sm text-gray-600 mb-1">Keterangan lokasi</label>
                <input type="text" name="location_note" value="{{ old('location_note', $asset->location_note) }}" maxlength="150" placeholder="Rak 2 / gudang / plat nomor" class="{{ $inp }}"></div>
        </div>

        <div class="border-t border-gray-100 pt-4 grid grid-cols-1 gap-4">
            <div><label class="block text-sm text-gray-600 mb-1">Tautan item inventaris (opsional)</label>
                <select name="inventory_item_id" class="{{ $inp }} bg-white">
                    <option value="">— tidak ditautkan —</option>
                    @foreach($inventory as $id => $name)<option value="{{ $id }}" @selected((int) old('inventory_item_id', $asset->inventory_item_id) === (int) $id)>{{ $name }}</option>@endforeach
                </select></div>
            <div><label class="block text-sm text-gray-600 mb-1">Catatan</label>
                <textarea name="notes" rows="3" class="{{ $inp }}">{{ old('notes', $asset->notes) }}</textarea></div>
        </div>

        <div class="flex gap-2 pt-2">
            <button type="submit" class="px-4 py-2 bg-blue-600 text-white text-sm rounded-lg hover:bg-blue-700"><i class="fas fa-save mr-1"></i> Simpan</button>
            <a href="{{ $asset->exists ? route('fixed-assets.show', $asset->id) : route('fixed-assets.index') }}" class="px-4 py-2 text-sm text-gray-600 hover:text-gray-800">Batal</a>
        </div>
    </form>
</div>
@endsection
