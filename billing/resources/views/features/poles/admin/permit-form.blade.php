@extends('layouts.app')
@section('title', $permit->exists ? 'Ubah Izin' : 'Izin Baru')
@section('breadcrumb')
<a href="{{ route('poles.permits') }}" class="text-gray-400 hover:text-gray-600"><i class="fas fa-stamp mr-1"></i> Izin Jaringan</a>
<span class="text-gray-300 mx-1">/</span><span class="text-gray-600">{{ $permit->exists ? 'Ubah' : 'Baru' }}</span>
@endsection

@use('App\Support\Features\Poles\Poles')
@section('content')
@php
    $inp = 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500';
    $v = fn ($k) => old($k, $permit->{$k});
    $d = fn ($k) => old($k, $permit->{$k} instanceof \Carbon\CarbonInterface ? $permit->{$k}->format('Y-m-d') : $permit->{$k});
    $sel = array_map('intval', (array) old('pole_ids', $selected));
    $scope = (string) $v('scope_type');
@endphp
<div class="max-w-4xl space-y-5">
    <h1 class="text-2xl font-bold text-gray-800">{{ $permit->exists ? 'Ubah Izin' : 'Izin Baru' }}</h1>

    @include('features.poles.admin._flash')

    <form method="POST" action="{{ $permit->exists ? route('poles.permits.update', $permit->id) : route('poles.permits.store') }}" enctype="multipart/form-data"
          class="bg-white rounded-xl border border-gray-100 shadow-sm p-5 space-y-4">
        @csrf
        @if($permit->exists) @method('PUT') @endif
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Jenis Izin <span class="text-red-500">*</span></label>
                <select name="permit_type" class="{{ $inp }} bg-white">
                    @foreach(Poles::PERMIT_TYPES as $k => $lbl)<option value="{{ $k }}" @selected($v('permit_type') === $k)>{{ $lbl }}</option>@endforeach
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Nama Izin <span class="text-red-500">*</span></label>
                <input type="text" name="title" value="{{ $v('title') }}" required maxlength="150" class="{{ $inp }}" placeholder="mis. Izin Tiang Jl. Merdeka">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Penerbit <span class="text-red-500">*</span></label>
                <input type="text" name="issuer" value="{{ $v('issuer') }}" required maxlength="150" class="{{ $inp }}" placeholder="mis. Dinas PUPR Kabupaten">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Nomor Izin</label>
                <input type="text" name="permit_number" value="{{ $v('permit_number') }}" maxlength="120" class="{{ $inp }}">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Berlaku Dari</label>
                <input type="date" name="valid_from" value="{{ $d('valid_from') }}" class="{{ $inp }}">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Berlaku Sampai</label>
                <input type="date" name="valid_until" value="{{ $d('valid_until') }}" class="{{ $inp }}">
                <p class="text-xs text-gray-500 mt-1">Kosong = tanpa batas (tidak diingatkan).</p>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Cakupan <span class="text-red-500">*</span></label>
                <select name="scope_type" id="permit-scope" class="{{ $inp }} bg-white">
                    @foreach(Poles::PERMIT_SCOPES as $k => $lbl)<option value="{{ $k }}" @selected($scope === $k)>{{ $lbl }}</option>@endforeach
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Status</label>
                <select name="status" class="{{ $inp }} bg-white">
                    <option value="active" @selected($v('status') !== 'revoked')>Aktif</option>
                    <option value="revoked" @selected($v('status') === 'revoked')>Dicabut / tidak dipakai</option>
                </select>
            </div>
            <div data-scope="area" class="{{ $scope === 'area' ? '' : 'hidden' }}">
                <label class="block text-sm font-medium text-gray-700 mb-1">Regional</label>
                <select name="regional_id" class="{{ $inp }} bg-white">
                    <option value="">—</option>
                    @foreach($regionals as $id => $name)<option value="{{ $id }}" @selected((string) $v('regional_id') === (string) $id)>{{ $name }}</option>@endforeach
                </select>
            </div>
            <div data-scope="area" class="{{ $scope === 'area' ? '' : 'hidden' }}">
                <label class="block text-sm font-medium text-gray-700 mb-1">Zona</label>
                <select name="zone_id" class="{{ $inp }} bg-white">
                    <option value="">—</option>
                    @foreach($zones as $id => $name)<option value="{{ $id }}" @selected((string) $v('zone_id') === (string) $id)>{{ $name }}</option>@endforeach
                </select>
            </div>
            <div data-scope="poles" class="md:col-span-2 {{ $scope === 'poles' ? '' : 'hidden' }}">
                <label class="block text-sm font-medium text-gray-700 mb-1">Tiang yang Tercakup</label>
                <input type="text" id="permit-pole-filter" placeholder="Saring daftar..." class="{{ $inp }} mb-2">
                <select name="pole_ids[]" id="permit-poles" multiple size="10" class="{{ $inp }} bg-white">
                    @foreach($poleOpts as $id => $label)<option value="{{ $id }}" @selected(in_array((int) $id, $sel, true))>{{ $label }}</option>@endforeach
                </select>
                <p class="text-xs text-gray-500 mt-1">Tahan Ctrl / Cmd untuk memilih beberapa.</p>
            </div>
            <div class="md:col-span-2">
                <label class="block text-sm font-medium text-gray-700 mb-1">Keterangan Cakupan</label>
                <input type="text" name="scope_note" value="{{ $v('scope_note') }}" maxlength="255" class="{{ $inp }}" placeholder="mis. Ruas Jl. Merdeka km 1–3">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Dokumen Izin (pdf/jpg/png, maks 10 MB)</label>
                <input type="file" name="document" accept=".pdf,.jpg,.jpeg,.png,.webp" class="text-sm">
                <p class="text-xs text-gray-500 mt-1">Disimpan privat — diunduh hanya oleh pengguna berizin.</p>
            </div>
            @if($permit->exists && $permit->document_path)
            <div class="text-sm">
                <a href="{{ route('poles.files.show', ['kind' => 'dokumen', 'id' => $permit->id]) }}" target="_blank" rel="noopener" class="text-blue-600 hover:underline"><i class="fas fa-paperclip"></i> Dokumen saat ini</a>
                <label class="flex items-center gap-2 text-xs text-gray-600 mt-1"><input type="checkbox" name="remove_document" value="1" class="rounded"> Hapus dokumen</label>
            </div>
            @endif
            <div class="md:col-span-2">
                <label class="block text-sm font-medium text-gray-700 mb-1">Catatan</label>
                <textarea name="notes" rows="2" maxlength="2000" class="{{ $inp }}">{{ $v('notes') }}</textarea>
            </div>
        </div>
        <div class="flex gap-2">
            <button type="submit" class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700"><i class="fas fa-floppy-disk"></i> Simpan</button>
            <a href="{{ route('poles.permits') }}" class="px-4 py-2 text-sm text-gray-600 hover:bg-gray-100 rounded-xl">Batal</a>
        </div>
    </form>
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const scope = document.getElementById('permit-scope');
    const sync = () => document.querySelectorAll('[data-scope]').forEach(el => el.classList.toggle('hidden', el.dataset.scope !== scope.value));
    scope.addEventListener('change', sync);
    const sel = document.getElementById('permit-poles'), f = document.getElementById('permit-pole-filter');
    if (sel && f) f.addEventListener('input', () => {
        const q = f.value.toLowerCase();
        Array.from(sel.options).forEach(o => { o.hidden = q !== '' && !o.text.toLowerCase().includes(q) && !o.selected; });
    });
});
</script>
@endpush
