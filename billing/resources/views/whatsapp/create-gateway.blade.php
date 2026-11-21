@extends('layouts.app')
@section('title', 'Tambah Gateway WA')
@section('breadcrumb')
<a href="{{ route('whatsapp.index') }}" class="text-gray-400 hover:text-gray-600">WhatsApp</a>
<span class="mx-2 text-gray-300">/</span>
<span class="text-gray-600">Tambah Gateway</span>
@endsection

@section('content')
<div class="max-w-2xl mx-auto space-y-5">

    <div>
        <h1 class="text-2xl font-bold text-gray-800">Tambah Gateway WhatsApp</h1>
        <p class="text-gray-500 text-sm mt-1">Hubungkan layanan WA Business API atau third-party</p>
    </div>

    <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-6">
        <form method="POST" action="{{ route('whatsapp.store') }}" class="space-y-5">
            @csrf

            <div class="grid grid-cols-2 gap-4">
                <div class="col-span-2">
                    <label class="block text-sm font-medium text-gray-700 mb-1.5">Nama Gateway <span class="text-red-500">*</span></label>
                    <input type="text" name="name" value="{{ old('name') }}" required placeholder="cth: WA Business Main"
                           class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-green-500 @error('name') border-red-500 @enderror">
                    @error('name')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1.5">Provider <span class="text-red-500">*</span></label>
                    <select name="provider" id="provider-select" onchange="onProviderChange()"
                        class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-green-500 bg-white @error('provider') border-red-500 @enderror">
                        <option value="">-- Pilih Provider --</option>
                        @foreach(['fonnte', 'wablas', 'whacenter', 'zenziva', 'pgtwa', 'qiscus', 'custom'] as $p)
                        <option value="{{ $p }}" {{ old('provider') === $p ? 'selected' : '' }}>
                            {{ match($p) { 'pgtwa' => 'PGTWA', 'qiscus' => 'Qiscus Omnichannel', default => ucfirst($p) } }}
                        </option>
                        @endforeach
                    </select>
                    @error('provider')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1.5">Nomor Pengirim</label>
                    <input type="text" name="sender_number" value="{{ old('sender_number') }}" placeholder="628xxxx"
                           class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-green-500">
                </div>
                {{-- Field standar (semua provider kecuali Qiscus) --}}
                <div class="col-span-2" id="field-api-url">
                    <label class="block text-sm font-medium text-gray-700 mb-1.5">API URL <span class="text-red-500">*</span></label>
                    <input type="url" name="api_url" value="{{ old('api_url') }}" placeholder="https://api.provider.com/send"
                           class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-green-500 @error('api_url') border-red-500 @enderror">
                    @error('api_url')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                </div>
                <div class="col-span-2">
                    <label class="block text-sm font-medium text-gray-700 mb-1.5" id="label-api-key">API Key / Token <span class="text-red-500">*</span></label>
                    <input type="text" name="api_key" value="{{ old('api_key') }}" required
                           class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-green-500 @error('api_key') border-red-500 @enderror">
                    @error('api_key')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                </div>

                {{-- Field khusus Qiscus --}}
                <div id="qiscus-fields" class="col-span-2 hidden space-y-4">
                    <div class="p-4 bg-blue-50 border border-blue-200 rounded-xl">
                        <p class="text-xs font-semibold text-blue-700 mb-1"><i class="fas fa-info-circle mr-1"></i> Qiscus Omnichannel</p>
                        <p class="text-xs text-blue-600">Dapatkan App ID, Channel ID, dan Secret Key dari dashboard Qiscus → Settings → App Information. Template harus sudah disetujui WhatsApp terlebih dahulu.</p>
                    </div>
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1.5">App ID <span class="text-red-500">*</span></label>
                            <input type="text" name="qiscus_app_id" value="{{ old('qiscus_app_id') }}"
                                placeholder="cth: your-app-id"
                                class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1.5">Channel ID <span class="text-red-500">*</span></label>
                            <input type="text" name="qiscus_channel_id" value="{{ old('qiscus_channel_id') }}"
                                placeholder="cth: 12345"
                                class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1.5">Template Name <span class="text-red-500">*</span></label>
                            <input type="text" name="qiscus_template_name" value="{{ old('qiscus_template_name', 'generic_notification') }}"
                                placeholder="cth: generic_notification"
                                class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                            <p class="text-xs text-gray-400 mt-1">Nama template yang sudah disetujui WhatsApp, harus punya 1 parameter body text</p>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1.5">Template Namespace</label>
                            <input type="text" name="qiscus_template_namespace" value="{{ old('qiscus_template_namespace') }}"
                                placeholder="cth: xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx"
                                class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1.5">Language Code</label>
                            <select name="qiscus_language_code"
                                class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                                <option value="id" {{ old('qiscus_language_code','id') === 'id' ? 'selected' : '' }}>Indonesian (id)</option>
                                <option value="en" {{ old('qiscus_language_code') === 'en' ? 'selected' : '' }}>English (en)</option>
                            </select>
                        </div>
                    </div>
                </div>
                <div class="flex items-center gap-3">
                    <input type="checkbox" name="is_active" id="is_active" value="1" {{ old('is_active', true) ? 'checked' : '' }}
                           class="w-4 h-4 text-green-600 border-gray-300 rounded">
                    <label for="is_active" class="text-sm text-gray-700">Aktif</label>
                </div>
                <div class="flex items-center gap-3">
                    <input type="checkbox" name="is_default" id="is_default" value="1" {{ old('is_default') ? 'checked' : '' }}
                           class="w-4 h-4 text-green-600 border-gray-300 rounded">
                    <label for="is_default" class="text-sm text-gray-700">Jadikan Default</label>
                </div>
            </div>

            <div class="flex items-center justify-end gap-3 pt-2">
                <a href="{{ route('whatsapp.index') }}" class="px-4 py-2.5 bg-gray-100 text-gray-700 text-sm font-medium rounded-xl hover:bg-gray-200 transition-colors">Batal</a>
                <button type="submit" class="px-6 py-2.5 bg-green-600 text-white text-sm font-medium rounded-xl hover:bg-green-700 transition-colors">
                    <i class="fas fa-save mr-1.5"></i> Simpan
                </button>
            </div>
        </form>
    </div>

</div>

@push('scripts')
<script>
function onProviderChange() {
    const provider = document.getElementById('provider-select').value;
    const isQiscus = provider === 'qiscus';

    document.getElementById('field-api-url').style.display = isQiscus ? 'none' : '';
    document.getElementById('qiscus-fields').classList.toggle('hidden', !isQiscus);

    const labelKey = document.getElementById('label-api-key');
    if (labelKey) labelKey.innerHTML = isQiscus
        ? 'Secret Key <span class="text-red-500">*</span>'
        : 'API Key / Token <span class="text-red-500">*</span>';

    const senderInput = document.querySelector('[name="sender_number"]');
    if (senderInput) senderInput.placeholder = isQiscus ? '(tidak dipakai)' : '628xxxx';
}
document.addEventListener('DOMContentLoaded', onProviderChange);
</script>
@endpush
@endsection
