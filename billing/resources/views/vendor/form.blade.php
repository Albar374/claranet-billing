@extends('layouts.app')
@section('title', $vendor ? 'Edit Vendor' : 'Tambah Vendor')
@section('breadcrumb')
<a href="{{ route('vendor.index') }}" class="text-gray-400 hover:text-gray-600"><i class="fas fa-screwdriver-wrench mr-1"></i> Vendor</a>
<span class="mx-1 text-gray-300">/</span>
<span class="text-gray-700">{{ $vendor ? 'Edit' : 'Tambah' }}</span>
@endsection

@section('content')
<form method="POST" action="{{ $vendor ? route('vendor.update', $vendor) : route('vendor.store') }}"
      class="bg-white rounded-xl border border-gray-200 p-5 max-w-3xl space-y-5">
    @csrf
    @if($vendor) @method('PUT') @endif

    <div>
        <h2 class="text-lg font-bold text-gray-800">{{ $vendor ? 'Edit Vendor' : 'Tambah Vendor Baru' }}</h2>
        <p class="text-xs text-gray-500 mt-0.5">Data vendor maintenance, rekening pencairan, dan persentase bagi hasil.</p>
    </div>

    @if($errors->any())
    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-2.5 rounded-xl text-sm">
        <ul class="list-disc list-inside">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
    </div>
    @endif

    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
        <div class="md:col-span-2">
            <label class="block text-sm font-medium text-gray-700 mb-1">Nama Vendor <span class="text-red-500">*</span></label>
            <input type="text" name="name" value="{{ old('name', $vendor?->name) }}" required maxlength="150"
                   placeholder="Nama usaha / tim vendor"
                   class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm">
            @error('name')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Nama Pemilik</label>
            <input type="text" name="owner_name" value="{{ old('owner_name', $vendor?->owner_name) }}" maxlength="150"
                   class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm">
        </div>
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Telepon / WA</label>
            <input type="text" name="phone" value="{{ old('phone', $vendor?->phone) }}" maxlength="30"
                   class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm">
            @error('phone')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Email</label>
            <input type="email" name="email" value="{{ old('email', $vendor?->email) }}" maxlength="150"
                   class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm">
            @error('email')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Bagi Hasil (%)</label>
            <input type="number" name="profit_share_percent" value="{{ old('profit_share_percent', $vendor?->profit_share_percent ?? 0) }}" min="0" max="100" step="0.01"
                   class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm">
            <p class="text-[11px] text-gray-400 mt-1">Persentase dari total invoice terbayar pelanggan vendor.</p>
            @error('profit_share_percent')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
        </div>
        <div class="md:col-span-2">
            <label class="block text-sm font-medium text-gray-700 mb-1">Alamat</label>
            <textarea name="address" rows="2" maxlength="500" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm">{{ old('address', $vendor?->address) }}</textarea>
        </div>
    </div>

    <div class="border-t border-gray-100 pt-4">
        <h3 class="text-sm font-semibold text-gray-700 mb-3"><i class="fas fa-building-columns text-gray-400 mr-1"></i> Rekening Pencairan</h3>
        <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Bank</label>
                <input type="text" name="bank_name" value="{{ old('bank_name', $vendor?->bank_name) }}" maxlength="60" placeholder="BCA / BRI / Mandiri…"
                       class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">No. Rekening</label>
                <input type="text" name="bank_account" value="{{ old('bank_account', $vendor?->bank_account) }}" maxlength="60"
                       class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Atas Nama</label>
                <input type="text" name="bank_holder" value="{{ old('bank_holder', $vendor?->bank_holder) }}" maxlength="150"
                       class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm">
            </div>
        </div>
    </div>

    <div>
        <label class="block text-sm font-medium text-gray-700 mb-1">Catatan</label>
        <textarea name="notes" rows="2" maxlength="1000" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm">{{ old('notes', $vendor?->notes) }}</textarea>
    </div>

    <label class="inline-flex items-center gap-2 text-sm text-gray-700">
        <input type="hidden" name="is_active" value="0">
        <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $vendor ? (int) $vendor->is_active : 1))
               class="w-4 h-4 rounded border-gray-300 text-blue-600">
        Vendor aktif
    </label>

    <div class="flex items-center gap-2 pt-2 border-t border-gray-100">
        <button type="submit" class="px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700">
            <i class="fas fa-save mr-1"></i> Simpan
        </button>
        <a href="{{ route('vendor.index') }}" class="px-4 py-2 border border-gray-300 text-sm rounded-xl hover:bg-gray-50">Batal</a>
    </div>
</form>
@endsection
