@extends('layouts.app')
@section('title', 'Aturan FUP Paket')
@section('breadcrumb')
<a href="{{ route('fup.index') }}" class="text-gray-400 hover:text-gray-600"><i class="fas fa-gauge-simple mr-1"></i> FUP & Night Boost</a>
<span class="text-gray-300 mx-1">/</span><span class="text-gray-500">Aturan {{ $package->name }}</span>
@endsection

@use('App\Support\Features\Fup\Fup')
@section('content')
@php $inp = 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500'; @endphp
<div class="max-w-2xl space-y-5">
    <div>
        <h1 class="text-2xl font-bold text-gray-800">Aturan FUP: {{ $package->name }}</h1>
        <p class="text-sm text-gray-500 mt-1">Kecepatan paket: {{ Fup::kbpsLabel((int) $package->speed_download) }}. Format kecepatan seperti MikroTik, mis. <code>5M</code>, <code>512k</code>.</p>
    </div>

    @if($errors->any())
    <div class="px-4 py-2.5 bg-red-50 border border-red-200 text-red-700 text-sm rounded-xl">
        @foreach($errors->all() as $err)<p>{{ $err }}</p>@endforeach
    </div>
    @endif

    <form method="POST" action="{{ route('fup.rules.update', $package->id) }}" class="bg-white rounded-xl border border-gray-100 shadow-sm p-5 space-y-5">
        @csrf @method('PUT')
        <label class="flex items-center gap-2 text-sm text-gray-700">
            <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $rule->is_active ?? true)) class="rounded"> Aturan aktif
        </label>

        <div class="space-y-3">
            <h2 class="font-semibold text-gray-800"><i class="fas fa-database text-blue-500 mr-1"></i> Kuota Bulanan</h2>
            <div class="grid grid-cols-3 gap-3">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Kuota (GB)</label>
                    <input type="number" name="quota_gb" min="0" step="0.01" value="{{ old('quota_gb', $rule->quota_gb !== null ? (float) $rule->quota_gb : '') }}" placeholder="kosong = tanpa kuota" class="{{ $inp }}">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Throttle upload</label>
                    <input type="text" name="throttle_rate_up" maxlength="20" value="{{ old('throttle_rate_up', $rule->throttle_rate_up) }}" placeholder="mis. 2M" class="{{ $inp }}">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Throttle download</label>
                    <input type="text" name="throttle_rate_down" maxlength="20" value="{{ old('throttle_rate_down', $rule->throttle_rate_down) }}" placeholder="mis. 5M" class="{{ $inp }}">
                </div>
            </div>
            <p class="text-xs text-gray-400">Kuota dihitung per periode tagihan pelanggan (mulai tanggal tagihan). Setelah habis, kecepatan diturunkan sampai periode berikutnya atau sampai pelanggan membeli tambahan kuota.</p>
        </div>

        <div class="space-y-3 border-t border-gray-100 pt-4">
            <h2 class="font-semibold text-gray-800"><i class="fas fa-moon text-indigo-500 mr-1"></i> Night Boost</h2>
            <label class="flex items-center gap-2 text-sm text-gray-700">
                <input type="checkbox" name="night_enabled" value="1" @checked(old('night_enabled', $rule->night_enabled)) class="rounded"> Aktifkan jendela malam
            </label>
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Mulai</label>
                    <input type="time" name="night_start" value="{{ old('night_start', $rule->night_start) }}" class="{{ $inp }}">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Selesai</label>
                    <input type="time" name="night_end" value="{{ old('night_end', $rule->night_end) }}" class="{{ $inp }}">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Upload malam</label>
                    <input type="text" name="night_rate_up" maxlength="20" value="{{ old('night_rate_up', $rule->night_rate_up) }}" placeholder="mis. 40M" class="{{ $inp }}">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Download malam</label>
                    <input type="text" name="night_rate_down" maxlength="20" value="{{ old('night_rate_down', $rule->night_rate_down) }}" placeholder="mis. 40M" class="{{ $inp }}">
                </div>
            </div>
            <label class="flex items-start gap-2 text-sm text-gray-700">
                <input type="checkbox" name="night_uncounted" value="1" @checked(old('night_uncounted', $rule->night_uncounted)) class="rounded mt-0.5"> Pemakaian di jendela malam tidak dihitung ke kuota
            </label>
            <label class="flex items-start gap-2 text-sm text-gray-700">
                <input type="checkbox" name="night_for_throttled" value="1" @checked(old('night_for_throttled', $rule->night_for_throttled ?? true)) class="rounded mt-0.5"> Kecepatan malam tetap berlaku walau kuota habis (tidak dicentang = pelanggan yang di-throttle tetap lambat di malam hari)
            </label>
            <p class="text-xs text-gray-400">Boleh melewati tengah malam (mis. 23:00–06:00). Kosongkan kecepatan malam bila hanya ingin pemakaian malam tidak dihitung. Pergantian kecepatan memutus sesi PPPoE sekali di awal &amp; akhir jendela.</p>
        </div>

        <div class="flex gap-2">
            <a href="{{ route('fup.index') }}" class="px-4 py-2 bg-gray-100 text-gray-700 text-sm rounded-xl hover:bg-gray-200">Batal</a>
            <button type="submit" class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700"><i class="fas fa-save"></i> Simpan</button>
        </div>
    </form>
</div>
@endsection
