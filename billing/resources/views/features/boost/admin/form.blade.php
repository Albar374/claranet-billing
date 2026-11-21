@extends('layouts.app')
@section('title', $boost->exists ? 'Edit Produk Boost' : 'Tambah Produk Boost')
@section('breadcrumb')
<a href="{{ route('boosts.products.index') }}" class="text-gray-400 hover:text-gray-600"><i class="fas fa-bolt mr-1"></i> Produk Speed Boost</a>
<i class="fas fa-chevron-right text-gray-300 text-xs"></i>
<span class="text-gray-600">{{ $boost->exists ? 'Edit ' . $boost->name : 'Tambah Baru' }}</span>
@endsection

@section('content')
@php
    $inp = 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500';
@endphp
<div class="max-w-3xl space-y-5">
    <div>
        <h1 class="text-2xl font-bold text-gray-800">{{ $boost->exists ? 'Edit Produk Boost' : 'Tambah Produk Boost' }}</h1>
        <p class="text-gray-500 text-sm mt-1">Kecepatan memakai format MikroTik: <code>50M</code>, <code>512k</code>, <code>1G</code>.</p>
    </div>
    @if($errors->any())
    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-sm">
        <ul class="list-disc pl-5 space-y-0.5">@foreach($errors->all() as $err)<li>{{ $err }}</li>@endforeach</ul>
    </div>
    @endif

    <form method="POST" action="{{ $boost->exists ? route('boosts.products.update', $boost) : route('boosts.products.store') }}"
          class="bg-white rounded-xl shadow-sm border border-gray-100 p-5 space-y-5">
        @csrf
        @if($boost->exists) @method('PUT') @endif

        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Nama Produk <span class="text-red-500">*</span></label>
            <input type="text" name="name" value="{{ old('name', $boost->name) }}" required maxlength="120" class="{{ $inp }}" placeholder="Boost 50 Mbps 1 Hari">
        </div>
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Deskripsi</label>
            <textarea name="description" rows="2" maxlength="1000" class="{{ $inp }}" placeholder="Cocok untuk download game / meeting penting">{{ old('description', $boost->description) }}</textarea>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Kecepatan Download</label>
                <input type="text" name="rate_limit_down" value="{{ old('rate_limit_down', $boost->rate_limit_down) }}" maxlength="20" class="{{ $inp }} font-mono" placeholder="50M">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Kecepatan Upload</label>
                <input type="text" name="rate_limit_up" value="{{ old('rate_limit_up', $boost->rate_limit_up) }}" maxlength="20" class="{{ $inp }} font-mono" placeholder="50M">
                <p class="text-xs text-gray-400 mt-1">Kosongkan salah satu = disamakan.</p>
            </div>
        </div>

        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Profil PPPoE MikroTik <span class="text-gray-400 font-normal">(opsional)</span></label>
            <input type="text" name="mikrotik_profile" value="{{ old('mikrotik_profile', $boost->mikrotik_profile) }}" maxlength="100" class="{{ $inp }} font-mono" placeholder="kosong = dibuat otomatis">
            <p class="text-xs text-gray-400 mt-1">Hanya untuk pelanggan PPPoE di MikroTik lokal (bukan RADIUS). Kosongkan agar profil boost dibuat otomatis dari profil paket pelanggan + kecepatan di atas.</p>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Durasi (jam) <span class="text-red-500">*</span></label>
                <input type="number" name="duration_hours" min="1" max="8760" value="{{ old('duration_hours', $boost->duration_hours ?? 24) }}" required class="{{ $inp }}">
                <p class="text-xs text-gray-400 mt-1">24 = 1 hari, 168 = 7 hari.</p>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Harga (Rp) <span class="text-red-500">*</span></label>
                <input type="number" name="price" min="0" step="1" value="{{ old('price', $boost->price !== null ? (float) $boost->price : '') }}" required class="{{ $inp }}">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Urutan</label>
                <input type="number" name="sort_order" min="0" max="9999" value="{{ old('sort_order', $boost->sort_order ?? 0) }}" class="{{ $inp }}">
            </div>
        </div>

        <label class="flex items-center gap-2 text-sm text-gray-700">
            <input type="hidden" name="is_active" value="0">
            <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $boost->is_active ?? true)) class="rounded"> Aktif (ditawarkan ke pelanggan)
        </label>

        <div class="flex items-center gap-3 pt-2">
            <button type="submit" class="inline-flex items-center gap-2 px-5 py-2.5 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700">
                <i class="fas fa-save"></i> Simpan
            </button>
            <a href="{{ route('boosts.products.index') }}" class="px-5 py-2.5 text-sm text-gray-600 hover:text-gray-800">Batal</a>
        </div>
    </form>
</div>
@endsection
