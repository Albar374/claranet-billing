@extends('layouts.app')
@section('title', 'Ubah Produk Tambahan Kuota')
@section('breadcrumb')
<a href="{{ route('fup.index') }}" class="text-gray-400 hover:text-gray-600"><i class="fas fa-gauge-simple mr-1"></i> FUP & Night Boost</a>
<span class="text-gray-300 mx-1">/</span><span class="text-gray-500">Ubah Produk</span>
@endsection

@section('content')
@php $inp = 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500'; @endphp
<div class="max-w-2xl space-y-5">
    <h1 class="text-2xl font-bold text-gray-800">Ubah Produk: {{ $product->name }}</h1>

    @if($errors->any())
    <div class="px-4 py-2.5 bg-red-50 border border-red-200 text-red-700 text-sm rounded-xl">
        @foreach($errors->all() as $err)<p>{{ $err }}</p>@endforeach
    </div>
    @endif

    <form method="POST" action="{{ route('fup.topups.update', $product->id) }}" class="bg-white rounded-xl border border-gray-100 shadow-sm p-5 space-y-4">
        @csrf @method('PUT')
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Nama produk</label>
            <input type="text" name="name" required maxlength="120" value="{{ old('name', $product->name) }}" class="{{ $inp }}">
        </div>
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Deskripsi (opsional, tampil di portal)</label>
            <textarea name="description" rows="2" maxlength="1000" class="{{ $inp }}">{{ old('description', $product->description) }}</textarea>
        </div>
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Paket</label>
            <select name="package_id" class="{{ $inp }} bg-white">
                <option value="">Semua paket ber-FUP</option>
                @foreach($packages as $pkg)
                <option value="{{ $pkg->id }}" @selected((int) old('package_id', $product->package_id) === $pkg->id)>{{ $pkg->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Kuota (GB)</label>
                <input type="number" name="gb" required min="0.1" step="0.1" value="{{ old('gb', (float) $product->gb) }}" class="{{ $inp }}">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Berlaku (hari)</label>
                <input type="number" name="days" min="0" max="366" value="{{ old('days', $product->days) }}" class="{{ $inp }}">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Harga (Rp)</label>
                <input type="number" name="price" required min="0" step="1" value="{{ old('price', (int) $product->price) }}" class="{{ $inp }}">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Urutan</label>
                <input type="number" name="sort" min="-1000" max="1000" value="{{ old('sort', $product->sort) }}" class="{{ $inp }}">
            </div>
        </div>
        <p class="text-xs text-gray-400">Berlaku 0 hari = sampai akhir periode tagihan berjalan. Tambahan kuota tidak pernah melewati akhir periode.</p>
        <label class="flex items-center gap-2 text-sm text-gray-700">
            <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $product->is_active)) class="rounded"> Aktif (ditawarkan ke pelanggan)
        </label>
        <div class="flex gap-2">
            <a href="{{ route('fup.index') }}" class="px-4 py-2 bg-gray-100 text-gray-700 text-sm rounded-xl hover:bg-gray-200">Batal</a>
            <button type="submit" class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700"><i class="fas fa-save"></i> Simpan</button>
        </div>
    </form>
</div>
@endsection
