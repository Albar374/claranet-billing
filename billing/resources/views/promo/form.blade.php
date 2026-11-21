@extends('layouts.app')
@section('title', $coupon->exists ? 'Edit Kode Promo' : 'Buat Kode Promo')
@section('breadcrumb')
<a href="{{ route('promo.index') }}" class="text-gray-400 hover:text-gray-600">Kode Promo</a>
<i class="fas fa-chevron-right text-gray-300 text-xs"></i>
<span class="text-gray-600">{{ $coupon->exists ? 'Edit ' . $coupon->code : 'Buat Baru' }}</span>
@endsection

@section('content')
@php
    $selPk = array_map('intval', (array) old('package_ids', $coupon->package_ids ?? []));
    $inp = 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500';
    $typeVal = old('type', $coupon->type ?? 'percent') === 'nominal' ? 'nominal' : 'percent';
@endphp
<div class="max-w-3xl space-y-5" x-data="{ type: '{{ $typeVal }}' }">
    <div>
        <h1 class="text-2xl font-bold text-gray-800">{{ $coupon->exists ? 'Edit Kode Promo' : 'Buat Kode Promo' }}</h1>
        <p class="text-gray-500 text-sm mt-1">Kode dipakai saat pendaftaran pemasangan (landing / portal sales) atau diterapkan admin ke invoice/pelanggan.</p>
    </div>
    @if($errors->any())
    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-sm">
        <ul class="list-disc pl-5 space-y-0.5">@foreach($errors->all() as $err)<li>{{ $err }}</li>@endforeach</ul>
    </div>
    @endif

    <form method="POST" action="{{ $coupon->exists ? route('promo.update', $coupon) : route('promo.store') }}"
          class="bg-white rounded-xl shadow-sm border border-gray-100 p-5 space-y-5">
        @csrf
        @if($coupon->exists) @method('PUT') @endif

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Kode <span class="text-red-500">*</span></label>
                <input type="text" name="code" value="{{ old('code', $coupon->code) }}" required maxlength="40" class="{{ $inp }} uppercase font-mono" placeholder="HEMAT50">
                <p class="text-xs text-gray-400 mt-1">Huruf, angka, - dan _. Otomatis huruf besar.</p>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Nama Promo <span class="text-red-500">*</span></label>
                <input type="text" name="name" value="{{ old('name', $coupon->name) }}" required maxlength="150" class="{{ $inp }}" placeholder="Promo Kemerdekaan">
            </div>
        </div>
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Deskripsi</label>
            <textarea name="description" rows="2" maxlength="1000" class="{{ $inp }}">{{ old('description', $coupon->description) }}</textarea>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Tipe</label>
                <select name="type" x-model="type" class="{{ $inp }}">
                    <option value="percent" @selected($typeVal === 'percent')>Persen (%)</option>
                    <option value="nominal" @selected($typeVal === 'nominal')>Nominal (Rp)</option>
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Nilai <span class="text-red-500">*</span></label>
                <input type="number" step="0.01" min="0" name="value" value="{{ old('value', $coupon->value !== null ? (float) $coupon->value : '') }}" required class="{{ $inp }}">
            </div>
            <div x-show="type === 'percent'">
                <label class="block text-sm font-medium text-gray-700 mb-1">Maks Potongan (Rp)</label>
                <input type="number" step="1" min="0" name="max_discount" value="{{ old('max_discount', $coupon->max_discount !== null ? (float) $coupon->max_discount : '') }}" class="{{ $inp }}" placeholder="Tanpa batas">
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Berlaku dari</label>
                <input type="date" name="valid_from" value="{{ old('valid_from', $coupon->valid_from?->toDateString()) }}" class="{{ $inp }}">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Berlaku sampai</label>
                <input type="date" name="valid_until" value="{{ old('valid_until', $coupon->valid_until?->toDateString()) }}" class="{{ $inp }}">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Berlaku N bulan tagihan <span class="text-red-500">*</span></label>
                <input type="number" min="1" max="36" name="months" value="{{ old('months', $coupon->months ?? 1) }}" required class="{{ $inp }}">
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Kuota total</label>
                <input type="number" min="1" name="quota_total" value="{{ old('quota_total', $coupon->quota_total) }}" class="{{ $inp }}" placeholder="Tak terbatas">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Kuota per pelanggan <span class="text-red-500">*</span></label>
                <input type="number" min="1" max="100" name="quota_per_customer" value="{{ old('quota_per_customer', $coupon->quota_per_customer ?? 1) }}" required class="{{ $inp }}">
            </div>
        </div>

        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Hanya untuk paket (kosongkan = semua paket)</label>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-1.5 max-h-48 overflow-y-auto border border-gray-200 rounded-lg p-3">
                @forelse($packages as $p)
                <label class="flex items-center gap-2 text-sm text-gray-700">
                    <input type="checkbox" name="package_ids[]" value="{{ $p->id }}" @checked(in_array($p->id, $selPk, true)) class="rounded border-gray-300">
                    {{ $p->name }} <span class="text-xs text-gray-400">Rp {{ number_format((float) $p->price, 0, ',', '.') }}</span>
                </label>
                @empty
                <p class="text-xs text-gray-400">Belum ada paket.</p>
                @endforelse
            </div>
        </div>

        <div class="flex flex-wrap gap-6">
            <label class="inline-flex items-center gap-2 text-sm text-gray-700">
                <input type="hidden" name="new_customer_only" value="0">
                <input type="checkbox" name="new_customer_only" value="1" @checked(old('new_customer_only', $coupon->new_customer_only)) class="rounded border-gray-300">
                Hanya pelanggan baru
            </label>
            <label class="inline-flex items-center gap-2 text-sm text-gray-700">
                <input type="hidden" name="is_active" value="0">
                <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $coupon->is_active)) class="rounded border-gray-300">
                Aktif
            </label>
        </div>

        <div class="flex justify-end gap-2 pt-3 border-t border-gray-100">
            <a href="{{ route('promo.index') }}" class="px-4 py-2 text-sm bg-gray-100 hover:bg-gray-200 rounded-lg">Batal</a>
            <button type="submit" class="px-4 py-2 text-sm bg-blue-600 hover:bg-blue-700 text-white font-semibold rounded-lg"><i class="fas fa-save mr-1"></i> Simpan</button>
        </div>
    </form>
</div>
@endsection
