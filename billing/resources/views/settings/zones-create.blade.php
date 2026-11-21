@extends('layouts.app')
@section('title', 'Tambah Zona')
@section('breadcrumb')
<a href="{{ route('settings.index') }}" class="text-gray-400 hover:text-gray-600">Pengaturan</a>
<span class="mx-2 text-gray-300">/</span>
<a href="{{ route('settings.zones') }}" class="text-gray-400 hover:text-gray-600">Zona</a>
<span class="mx-2 text-gray-300">/</span>
<span class="text-gray-600">Tambah</span>
@endsection

@section('content')
<div class="max-w-lg mx-auto space-y-4">

    <div class="flex items-center justify-between">
        <h1 class="text-xl font-bold text-gray-800">Tambah Zona</h1>
        <a href="{{ route('settings.zones') }}" class="text-sm text-gray-500 hover:text-gray-700">
            <i class="fas fa-arrow-left mr-1"></i> Kembali
        </a>
    </div>

    <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-6">
        <form method="POST" action="{{ route('settings.zones.store') }}" class="space-y-4">
            @csrf

            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Nama Zona <span class="text-red-500">*</span></label>
                <input type="text" name="name" value="{{ old('name') }}" required placeholder="cth: Zona Utara"
                    class="w-full px-3 py-2.5 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 @error('name') border-red-500 @enderror">
                @error('name')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
            </div>

            @php
                $zoneRgData = $regionals->map(fn($r) => [
                    'value' => $r->id,
                    'label' => $r->name . ($r->code ? ' (' . $r->code . ')' : ''),
                ])->values();
            @endphp
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Regional</label>
                @include('partials.combobox', ['prefix' => 'zone_rg', 'name' => 'regional_id', 'placeholder' => '-- Tidak Ada / Semua Regional --', 'searchPlaceholder' => 'Cari regional…', 'value' => old('regional_id'), 'invalid' => $errors->has('regional_id')])
                <p class="mt-1 text-xs text-gray-400">Kosongkan jika zona berlaku di semua regional.</p>
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Deskripsi</label>
                <textarea name="description" rows="3" placeholder="Keterangan wilayah zona..."
                    class="w-full px-3 py-2.5 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">{{ old('description') }}</textarea>
            </div>

            <div class="flex items-center gap-2">
                <input type="checkbox" name="is_active" id="is_active" value="1" checked
                    class="w-4 h-4 text-blue-600 border-gray-300 rounded">
                <label for="is_active" class="text-sm text-gray-700">Zona aktif</label>
            </div>

            <div class="flex items-center justify-end gap-2 pt-2 border-t border-gray-100">
                <a href="{{ route('settings.zones') }}" class="px-4 py-2 text-sm bg-gray-100 text-gray-700 rounded-lg hover:bg-gray-200">Batal</a>
                <button type="submit" class="px-4 py-2 text-sm bg-blue-600 text-white rounded-lg hover:bg-blue-700">
                    <i class="fas fa-save mr-1"></i> Simpan
                </button>
            </div>
        </form>
    </div>

</div>
@endsection

@push('scripts')
@include('partials.combobox-core')
<script>
document.addEventListener('DOMContentLoaded', () => {
    makeCombobox({ prefix: 'zone_rg', placeholder: '-- Tidak Ada / Semua Regional --', data: @json($zoneRgData) });
});
</script>
@endpush
