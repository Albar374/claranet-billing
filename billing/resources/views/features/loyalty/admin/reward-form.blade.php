@extends('layouts.app')
@section('title', 'Ubah Hadiah Poin')
@section('breadcrumb')
<a href="{{ route('loyalty.index') }}" class="text-gray-400 hover:text-gray-600"><i class="fas fa-star mr-1"></i> Poin Loyalitas</a>
<span class="text-gray-300 mx-1">/</span>
<span class="text-gray-400">Ubah Hadiah</span>
@endsection

@use('App\Support\Features\Loyalty\LoyaltyReward')
@section('content')
@php $inp = 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500'; @endphp
<div class="max-w-2xl">
    <form method="POST" action="{{ route('loyalty.rewards.update', $reward->id) }}" class="bg-white rounded-xl border border-gray-100 shadow-sm p-5 space-y-4"
          x-data="{ type: @js(old('type', $reward->type)) }">
        @csrf @method('PUT')
        <h1 class="text-lg font-bold text-gray-800"><i class="fas fa-gift text-blue-500 mr-1"></i> Ubah Hadiah</h1>

        @if($errors->any())
        <div class="px-3 py-2 bg-red-50 border border-red-200 text-red-700 text-sm rounded-lg">{{ $errors->first() }}</div>
        @endif

        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Nama hadiah</label>
            <input type="text" name="name" required maxlength="120" value="{{ old('name', $reward->name) }}" class="{{ $inp }}">
        </div>
        <div class="grid grid-cols-2 gap-3">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Jenis</label>
                <select name="type" x-model="type" class="{{ $inp }} bg-white">
                    @foreach(LoyaltyReward::TYPES as $k => $v)
                    <option value="{{ $k }}">{{ $v }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Biaya poin</label>
                <input type="number" name="points" required min="1" value="{{ old('points', $reward->points) }}" class="{{ $inp }}">
            </div>
            <div x-show="type !== 'boost'">
                <label class="block text-sm font-medium text-gray-700 mb-1">Nilai (Rp)</label>
                <input type="number" name="value" min="0" step="1" value="{{ old('value', $reward->value) }}" class="{{ $inp }}">
            </div>
            <div x-show="type === 'boost'" x-cloak>
                <label class="block text-sm font-medium text-gray-700 mb-1">Produk Speed Boost</label>
                <select name="speed_boost_id" class="{{ $inp }} bg-white">
                    <option value="">— pilih —</option>
                    @foreach($boosts as $b)
                    <option value="{{ $b->id }}" @selected((int) old('speed_boost_id', $reward->speed_boost_id) === (int) $b->id)>{{ $b->name }} ({{ \App\Support\Features\Boost::durationLabel((int) $b->duration_hours) }}){{ $b->is_active ? '' : ' — nonaktif' }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Urutan</label>
                <input type="number" name="sort" min="0" max="9999" value="{{ old('sort', $reward->sort) }}" class="{{ $inp }}">
            </div>
        </div>
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Deskripsi (opsional)</label>
            <input type="text" name="description" maxlength="500" value="{{ old('description', $reward->description) }}" placeholder="Kosong = dibuat otomatis" class="{{ $inp }}">
        </div>
        <label class="flex items-center gap-2 text-sm text-gray-700">
            <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $reward->is_active)) class="rounded"> Aktif (tampil di portal & aplikasi)
        </label>
        <div class="flex gap-2">
            <a href="{{ route('loyalty.index') }}" class="px-4 py-2 text-sm border border-gray-200 rounded-xl text-gray-600 hover:bg-gray-50">Batal</a>
            <button type="submit" class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700">
                <i class="fas fa-save"></i> Simpan
            </button>
        </div>
    </form>
</div>
@endsection
