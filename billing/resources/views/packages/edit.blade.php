@extends('layouts.app')
@section('title', 'Edit Paket')
@section('breadcrumb')
<a href="{{ route('packages.index') }}" class="text-gray-400 hover:text-gray-600">Paket</a>
<span class="mx-2 text-gray-300">/</span>
<span class="text-gray-600">Edit {{ $package->name }}</span>
@endsection

@section('content')
<div class="max-w-2xl mx-auto">
    <div class="flex items-center justify-between mb-6">
        <h1 class="text-2xl font-bold text-gray-800">Edit Paket</h1>
        <a href="{{ route('packages.index') }}" class="inline-flex items-center gap-2 px-4 py-2 bg-white text-gray-700 text-sm font-medium rounded-xl border border-gray-200 hover:bg-gray-50">
            <i class="fas fa-arrow-left"></i> Kembali
        </a>
    </div>

    <form method="POST" action="{{ route('packages.update', $package) }}" class="space-y-5">
        @csrf
        @method('PUT')

        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-6 space-y-5">

            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Nama Paket <span class="text-red-500">*</span></label>
                <input type="text" name="name" value="{{ old('name', $package->name) }}" required
                       class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>

            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Deskripsi</label>
                <textarea name="description" rows="2"
                          class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">{{ old('description', $package->description) }}</textarea>
            </div>

            <div class="grid grid-cols-2 gap-5">
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1.5">Tipe Koneksi <span class="text-red-500">*</span></label>
                    <select name="type" required class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                        @foreach(['pppoe' => 'PPPoE', 'static' => 'Static IP', 'hotspot' => 'Hotspot'] as $val => $label)
                        <option value="{{ $val }}" {{ old('type', $package->type) === $val ? 'selected' : '' }}>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1.5">Siklus Billing (bulan)</label>
                    <input type="number" name="billing_cycle" value="{{ old('billing_cycle', $package->billing_cycle) }}" min="1"
                           class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
            </div>

            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Harga (Rp) <span class="text-red-500">*</span></label>
                <div class="relative">
                    <span class="absolute left-4 top-1/2 -translate-y-1/2 text-gray-400 text-sm font-medium">Rp</span>
                    <input type="number" name="price" value="{{ old('price', $package->price) }}" min="0" step="1000" required
                           class="w-full pl-10 pr-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
            </div>

            @php
                $pkgRgData = $regionals->map(fn($r) => [
                    'value' => $r->id,
                    'label' => $r->name . ($r->code ? ' (' . $r->code . ')' : ''),
                ])->values();
                $pkgPfData = $pppoeProfiles->map(fn($p) => [
                    'value' => $p->name,
                    'label' => $p->name . ' — ↑' . $p->rate_limit_up . ' / ↓' . $p->rate_limit_down,
                ])->values();
                // Profile lama yang tak ada di daftar tetap bisa tampil sebagai pilihan.
                $curProfile = old('mikrotik_profile', $package->mikrotik_profile);
                if ($curProfile && !$pppoeProfiles->contains('name', $curProfile)) {
                    $pkgPfData->prepend(['value' => $curProfile, 'label' => $curProfile . ' (tidak ditemukan di daftar)']);
                }
            @endphp

            <div id="regional-field">
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Regional <span class="text-red-500">*</span></label>
                @include('partials.combobox', ['prefix' => 'pkg_rg', 'name' => 'regional_id', 'placeholder' => '-- Pilih Regional --', 'searchPlaceholder' => 'Cari regional…', 'value' => old('regional_id', $package->regional_id), 'invalid' => $errors->has('regional_id')])
            </div>

            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Mikrotik Profile PPPoE <span class="text-red-500">*</span></label>
                @include('partials.combobox', ['prefix' => 'pkg_pf', 'name' => 'mikrotik_profile', 'placeholder' => '-- Pilih Profile --', 'searchPlaceholder' => 'Cari profile…', 'value' => $curProfile, 'invalid' => $errors->has('mikrotik_profile')])
                @if($pppoeProfiles->isEmpty())
                <p class="text-xs text-gray-400 mt-1">Belum ada profile. <a href="{{ route('pppoe-profiles.index') }}" class="text-blue-500 hover:underline">Tambah di menu Profile PPPoE</a>.</p>
                @endif
                @if($package->mikrotik_profile && !$pppoeProfiles->contains('name', $package->mikrotik_profile))
                <p class="text-xs text-orange-500 mt-1"><i class="fas fa-exclamation-triangle mr-1"></i>Profile saat ini "<span class="font-mono">{{ $package->mikrotik_profile }}</span>" tidak ditemukan di daftar Profile PPPoE.</p>
                @endif
            </div>

            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">
                    Limit / Keterangan Kecepatan
                    <span class="text-gray-400 font-normal text-xs ml-1">(ditampilkan di landing page)</span>
                </label>
                <input type="text" name="speed_limit" value="{{ old('speed_limit', $package->speed_limit) }}"
                       placeholder="Contoh: Up to 50 Mbps / Unlimited"
                       class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>

            <div class="space-y-2">
                <div class="flex items-center gap-3 p-3 bg-gray-50 rounded-xl">
                    <input type="checkbox" name="is_active" id="is_active" value="1" class="w-4 h-4 text-blue-600 rounded" {{ old('is_active', $package->is_active) ? 'checked' : '' }}>
                    <label for="is_active" class="text-sm font-medium text-gray-700">Paket Aktif</label>
                </div>
                <div class="flex items-start gap-3 p-3 bg-emerald-50 border border-emerald-200 rounded-xl">
                    <input type="checkbox" name="is_official" id="is_official" value="1" class="mt-0.5 w-4 h-4 text-emerald-600 rounded" {{ old('is_official', $package->is_official) ? 'checked' : '' }}
                           onchange="toggleRegionalField()">
                    <label for="is_official" class="text-sm text-gray-700 flex-1">
                        <span class="font-medium flex items-center gap-2">
                            <i class="fas fa-certificate text-emerald-600 text-xs"></i> Paket Official (untuk semua reseller)
                        </span>
                        <span class="block text-[11px] text-gray-500 mt-0.5">
                            Saat dicentang, paket berlaku untuk SEMUA reseller & regional — <strong>tanpa perlu memilih Regional</strong> (kolom Regional disembunyikan). Profile MikroTik-nya langsung di-sync ke MikroTik reseller.
                        </span>
                    </label>
                </div>
                <div class="flex items-center gap-3 p-3 bg-purple-50 rounded-xl">
                    <input type="checkbox" name="show_on_landing" id="show_on_landing" value="1" class="w-4 h-4 text-purple-600 rounded" {{ old('show_on_landing', $package->show_on_landing) ? 'checked' : '' }}>
                    <label for="show_on_landing" class="text-sm font-medium text-gray-700 flex items-center gap-2">
                        <i class="fas fa-globe text-purple-500 text-xs"></i>
                        Tampilkan di Landing Page
                    </label>
                </div>
            </div>

        </div>

        <div class="flex items-center justify-between">
            <button type="button"
                    onclick="document.getElementById('form-delete-pkg').submit()"
                    class="inline-flex items-center gap-2 px-4 py-2.5 bg-red-50 text-red-600 text-sm font-medium rounded-xl hover:bg-red-100">
                <i class="fas fa-trash"></i> Hapus Paket
            </button>
            <div class="flex gap-3">
                <a href="{{ route('packages.index') }}" class="px-6 py-2.5 bg-white text-gray-700 text-sm font-medium rounded-xl border border-gray-200 hover:bg-gray-50">Batal</a>
                <button type="submit" class="inline-flex items-center gap-2 px-6 py-2.5 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700 transition-colors">
                    <i class="fas fa-save"></i> Simpan
                </button>
            </div>
        </div>
    </form>

    {{-- Form hapus diletakkan di luar form utama agar tidak nested --}}
    <form id="form-delete-pkg" method="POST" action="{{ route('packages.destroy', $package) }}"
          onsubmit="return confirm('Hapus paket {{ addslashes($package->name) }}?')">
        @csrf
        @method('DELETE')
    </form>
</div>
@endsection

@push('scripts')
@include('partials.combobox-core')
<script>
document.addEventListener('DOMContentLoaded', () => {
    makeCombobox({ prefix: 'pkg_rg', placeholder: '-- Pilih Regional --', data: @json($pkgRgData) });
    makeCombobox({ prefix: 'pkg_pf', placeholder: '-- Pilih Profile --', data: @json($pkgPfData) });
    toggleRegionalField();
});

// Paket Official → sembunyikan kolom Regional (paket official berlaku semua regional;
// controller meng-NULL-kan regional_id saat official, jadi cukup hide di sini).
function toggleRegionalField() {
    const official = document.getElementById('is_official')?.checked;
    const field    = document.getElementById('regional-field');
    if (field) field.classList.toggle('hidden', !!official);
}
</script>
@endpush
