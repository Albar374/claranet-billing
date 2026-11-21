@extends('layouts.app')
@section('title', 'Edit Gateway WA')
@section('breadcrumb')
<a href="{{ route('whatsapp.index') }}" class="text-gray-400 hover:text-gray-600">WhatsApp</a>
<span class="mx-2 text-gray-300">/</span>
<span class="text-gray-600">Edit Gateway</span>
@endsection

@section('content')
<div class="max-w-2xl mx-auto space-y-5">

    <div>
        <h1 class="text-2xl font-bold text-gray-800">Edit Gateway WhatsApp</h1>
        <p class="text-gray-500 text-sm mt-1">{{ $gateway->name }}</p>
    </div>

    <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-6">
        <form method="POST" action="{{ route('whatsapp.update', $gateway) }}" class="space-y-5">
            @csrf
            @method('PUT')

            <div class="grid grid-cols-2 gap-4">
                <div class="col-span-2">
                    <label class="block text-sm font-medium text-gray-700 mb-1.5">Nama Gateway <span class="text-red-500">*</span></label>
                    <input type="text" name="name" value="{{ old('name', $gateway->name) }}" required
                           class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-green-500">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1.5">Provider <span class="text-red-500">*</span></label>
                    <select name="provider" class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-green-500 bg-white">
                        @foreach(['fonnte', 'wablas', 'whacenter', 'zenziva', 'pgtwa', 'custom'] as $p)
                        <option value="{{ $p }}" {{ old('provider', $gateway->provider) === $p ? 'selected' : '' }}>{{ $p === 'pgtwa' ? 'PGTWA' : ucfirst($p) }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1.5">Nomor Pengirim</label>
                    <input type="text" name="sender_number" value="{{ old('sender_number', $gateway->sender_number) }}"
                           class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-green-500">
                </div>
                <div class="col-span-2">
                    <label class="block text-sm font-medium text-gray-700 mb-1.5">API URL <span class="text-red-500">*</span></label>
                    <input type="url" name="api_url" value="{{ old('api_url', $gateway->api_url) }}" required
                           class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-green-500">
                </div>
                <div class="col-span-2">
                    <label class="block text-sm font-medium text-gray-700 mb-1.5">API Key / Token <span class="text-red-500">*</span></label>
                    <input type="text" name="api_key" value="{{ old('api_key', $gateway->api_key) }}" required
                           class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-green-500">
                </div>
                <div class="flex items-center gap-3">
                    <input type="checkbox" name="is_active" id="is_active" value="1" {{ old('is_active', $gateway->is_active) ? 'checked' : '' }}
                           class="w-4 h-4 text-green-600 border-gray-300 rounded">
                    <label for="is_active" class="text-sm text-gray-700">Aktif</label>
                </div>
                <div class="flex items-center gap-3">
                    <input type="checkbox" name="is_default" id="is_default" value="1" {{ old('is_default', $gateway->is_default) ? 'checked' : '' }}
                           class="w-4 h-4 text-green-600 border-gray-300 rounded">
                    <label for="is_default" class="text-sm text-gray-700">Jadikan Default</label>
                </div>
            </div>

            <div class="flex items-center justify-end gap-3 pt-2">
                <a href="{{ route('whatsapp.index') }}" class="px-4 py-2.5 bg-gray-100 text-gray-700 text-sm font-medium rounded-xl hover:bg-gray-200 transition-colors">Batal</a>
                <button type="submit" class="px-6 py-2.5 bg-green-600 text-white text-sm font-medium rounded-xl hover:bg-green-700 transition-colors">
                    <i class="fas fa-save mr-1.5"></i> Simpan Perubahan
                </button>
            </div>
        </form>
    </div>

</div>
@endsection
