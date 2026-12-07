@extends('layouts.app')
@section('title', 'Pengaturan Perangkat IoT')
@section('breadcrumb')
<span class="text-gray-400">IoT</span>
<i class="fas fa-chevron-right text-gray-300 text-xs"></i>
<span class="text-gray-600">Pengaturan</span>
@endsection

@section('content')
<div class="space-y-5">
    <div>
        <h1 class="text-2xl font-bold text-gray-800">Pengaturan Perangkat IoT</h1>
        <p class="text-gray-500 text-sm mt-1">Saklar utama modul dan retensi data. Pengaturan berlaku untuk semua perusahaan.</p>
    </div>

    @include('features.iot._tabs')

    @if(!$ready)
    <div class="bg-amber-50 border border-amber-200 text-amber-800 px-4 py-3 rounded-xl text-sm">
        <i class="fas fa-database mr-1"></i> Tabel Perangkat IoT belum ada. Jalankan <code>php artisan migrate</code>.
    </div>
    @endif

    <form method="POST" action="{{ route('iot.settings.update') }}" class="bg-white rounded-xl shadow-sm border border-gray-100 p-5 space-y-4 max-w-3xl">
        @csrf @method('PUT')
        <fieldset @disabled(!$canEdit) class="space-y-4 text-sm">
            <label class="flex items-center gap-2">
                <input type="checkbox" name="iot_enabled" value="1" class="rounded" @checked(old('iot_enabled', $settings['iot_enabled']))>
                <span><b>Aktifkan modul Perangkat IoT</b> — pembacaan otomatis tiap menit, cek offline, perintah, dan peringatan.</span>
            </label>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <label class="block">
                    <span class="text-gray-600">Perangkat dianggap offline setelah (menit)</span>
                    <input type="number" name="iot_offline_minutes" min="1" max="1440" value="{{ old('iot_offline_minutes', $settings['iot_offline_minutes']) }}" class="mt-1 w-full border border-gray-200 rounded-lg px-3 py-2">
                    <span class="text-xs text-gray-400">Tanpa data baru selama ini → status offline + catatan di timeline.</span>
                </label>
                <label class="block">
                    <span class="text-gray-600">Simpan pembacaan mentah (hari)</span>
                    <input type="number" name="iot_raw_days" min="1" max="90" value="{{ old('iot_raw_days', $settings['iot_raw_days']) }}" class="mt-1 w-full border border-gray-200 rounded-lg px-3 py-2">
                    <span class="text-xs text-gray-400">Ringkasan per jam disimpan ±400 hari untuk grafik 7/30 hari & laporan.</span>
                </label>
            </div>
        </fieldset>
        @if($canEdit)
        <div class="flex justify-end">
            <button type="submit" class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold rounded-xl">Simpan</button>
        </div>
        @else
        <p class="text-xs text-gray-400">Anda hanya memiliki akses lihat.</p>
        @endif
    </form>
</div>
@endsection
