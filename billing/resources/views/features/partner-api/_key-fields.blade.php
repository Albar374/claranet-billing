{{-- Field form kunci API. $k = ApiKey (ubah) atau null (baru). --}}
@php
    $fi = 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500';
    $isNew = $k === null;
    $selScopes = $isNew ? (array) old('scopes', ['customers.read']) : (array) $k->scopes;
@endphp
<div>
    <label class="text-xs text-gray-500">Nama mitra</label>
    <input type="text" name="name" required maxlength="120" value="{{ $isNew ? old('name') : $k->name }}" class="{{ $fi }}" placeholder="mis. Aplikasi Akuntansi XYZ">
</div>
<div>
    <label class="text-xs text-gray-500">Kedaluwarsa (opsional)</label>
    <input type="date" name="expires_at" value="{{ $isNew ? old('expires_at') : $k->expires_at?->format('Y-m-d') }}" class="{{ $fi }}">
</div>
<div class="{{ $isNew ? 'md:col-span-2' : '' }}">
    <label class="text-xs text-gray-500">Scope</label>
    <div class="grid grid-cols-1 {{ $isNew ? 'sm:grid-cols-3' : '' }} gap-1 mt-1">
        @foreach(\App\Support\Features\PartnerApi\PartnerApi::SCOPES as $s => $label)
        <label class="text-xs text-gray-700"><input type="checkbox" name="scopes[]" value="{{ $s }}" @checked(in_array($s, $selScopes, true))> <span class="font-mono">{{ $s }}</span> — {{ $label }}</label>
        @endforeach
    </div>
</div>
<div>
    <label class="text-xs text-gray-500">Batas permintaan/menit (0 = default)</label>
    <input type="number" name="rate_limit" min="0" max="6000" value="{{ $isNew ? old('rate_limit', 0) : (int) $k->rate_limit }}" class="{{ $fi }}">
</div>
<div>
    <label class="text-xs text-gray-500">IP yang diizinkan (opsional, satu per baris, boleh CIDR)</label>
    <textarea name="ip_allowlist" rows="2" class="{{ $fi }} font-mono" placeholder="203.0.113.10&#10;198.51.100.0/24">{{ $isNew ? old('ip_allowlist') : $k->ip_allowlist }}</textarea>
</div>
<div class="{{ $isNew ? 'md:col-span-2' : '' }}">
    <label class="text-xs text-gray-500">Catatan (opsional)</label>
    <input type="text" name="note" maxlength="255" value="{{ $isNew ? old('note') : $k->note }}" class="{{ $fi }}">
</div>
