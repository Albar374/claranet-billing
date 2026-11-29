@extends('layouts.app')
@section('title', $investor->exists ? 'Edit Investor' : 'Tambah Investor')
@section('breadcrumb')
<a href="{{ route('investor.index') }}" class="text-gray-400 hover:text-gray-600"><i class="fas fa-handshake-angle mr-1"></i> Bagi Hasil Investor</a>
<span class="text-gray-300 mx-1">/</span>
<span class="text-gray-600">{{ $investor->exists ? 'Edit Investor' : 'Tambah Investor' }}</span>
@endsection

@section('content')
@php $inp = 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500'; @endphp
<div class="max-w-2xl">
    <form method="POST" action="{{ $investor->exists ? route('investor.investors.update', $investor->id) : route('investor.investors.store') }}"
          class="bg-white rounded-xl border border-gray-100 shadow-sm p-5 space-y-4">
        @csrf
        @if($investor->exists) @method('PUT') @endif
        <h1 class="text-lg font-bold text-gray-800">{{ $investor->exists ? 'Edit Investor' : 'Tambah Investor' }}</h1>

        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Nama <span class="text-red-500">*</span></label>
            <input type="text" name="name" value="{{ old('name', $investor->name) }}" required maxlength="150" class="{{ $inp }}">
            @error('name')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">No. WhatsApp</label>
            <input type="text" name="phone" value="{{ old('phone', $investor->phone) }}" maxlength="30" placeholder="08xxxxxxxxxx" class="{{ $inp }}">
            @error('phone')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Bank</label>
                <input type="text" name="bank_name" value="{{ old('bank_name', $investor->bank_name) }}" maxlength="100" class="{{ $inp }}">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">No. Rekening</label>
                <input type="text" name="bank_account" value="{{ old('bank_account', $investor->bank_account) }}" maxlength="60" class="{{ $inp }}">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Atas Nama</label>
                <input type="text" name="bank_holder" value="{{ old('bank_holder', $investor->bank_holder) }}" maxlength="150" class="{{ $inp }}">
            </div>
        </div>
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Catatan</label>
            <textarea name="notes" rows="3" maxlength="2000" class="{{ $inp }}">{{ old('notes', $investor->notes) }}</textarea>
        </div>
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $investor->is_active ?? true)) class="rounded"> Aktif</label>

        <div class="flex items-center gap-2 pt-2">
            <button type="submit" class="px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700"><i class="fas fa-save mr-1"></i> Simpan</button>
            <a href="{{ route('investor.index') }}" class="px-4 py-2 text-sm text-gray-600 hover:text-gray-800">Batal</a>
        </div>
    </form>

    @if($investor->exists)
    <form method="POST" action="{{ route('investor.investors.destroy', $investor->id) }}" class="mt-3" onsubmit="return confirm('Hapus investor ini? Investor yang sudah punya kontrak hanya dinonaktifkan.')">
        @csrf @method('DELETE')
        <button class="text-sm text-red-600 hover:underline"><i class="fas fa-trash mr-1"></i> Hapus / nonaktifkan investor</button>
    </form>
    @endif
</div>
@endsection
