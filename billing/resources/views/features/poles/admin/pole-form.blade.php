@extends('layouts.app')
@section('title', $pole->exists ? 'Tiang ' . $pole->code : 'Tiang Baru')
@section('breadcrumb')
<a href="{{ route('poles.poles') }}" class="text-gray-400 hover:text-gray-600"><i class="fas fa-tower-broadcast mr-1"></i> Data Tiang</a>
<span class="text-gray-300 mx-1">/</span><span class="text-gray-600">{{ $pole->exists ? $pole->code : 'Baru' }}</span>
@endsection

@push('styles')
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"/>
<style>#pole-pick-map { height: 280px; width: 100%; z-index: 1; }</style>
@endpush

@use('App\Support\Features\Poles\Poles')
@section('content')
@php
    $inp = 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500';
    $v = fn ($k) => old($k, $pole->{$k});
@endphp
<div class="max-w-4xl space-y-5">
    <div>
        <h1 class="text-2xl font-bold text-gray-800">{{ $pole->exists ? 'Tiang ' . $pole->code : 'Tiang Baru' }}</h1>
        @if($pole->exists)
        <p class="text-gray-500 text-sm mt-1">Dibuat {{ $pole->created_at?->format('d/m/Y H:i') }}{{ $pole->creator ? ' oleh ' . $pole->creator->name : '' }} · diperbarui {{ $pole->updated_at?->format('d/m/Y H:i') }}{{ $pole->updater ? ' oleh ' . $pole->updater->name : '' }}</p>
        @endif
    </div>

    @include('features.poles.admin._flash')

    <form method="POST" action="{{ $pole->exists ? route('poles.poles.update', $pole->id) : route('poles.poles.store') }}" enctype="multipart/form-data"
          class="bg-white rounded-xl border border-gray-100 shadow-sm p-5 space-y-4">
        @csrf
        @if($pole->exists) @method('PUT') @endif
        <fieldset @disabled(!$canManage) class="space-y-4">
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Kode Tiang <span class="text-red-500">*</span></label>
                <input type="text" name="code" value="{{ $v('code') }}" maxlength="60" required class="{{ $inp }} uppercase" placeholder="mis. TG-0001">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Pemilik <span class="text-red-500">*</span></label>
                <select name="owner_type" class="{{ $inp }} bg-white">
                    @foreach(Poles::OWNER_TYPES as $k => $lbl)<option value="{{ $k }}" @selected($v('owner_type') === $k)>{{ $lbl }}</option>@endforeach
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Nama Pemilik / Unit</label>
                <input type="text" name="owner_name" value="{{ $v('owner_name') }}" maxlength="150" class="{{ $inp }}" placeholder="mis. PLN ULP Kota">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Status <span class="text-red-500">*</span></label>
                <select name="status" class="{{ $inp }} bg-white">
                    @foreach(Poles::POLE_STATUSES as $k => $lbl)<option value="{{ $k }}" @selected($v('status') === $k)>{{ $lbl }}</option>@endforeach
                </select>
            </div>
            <div class="md:col-span-2">
                <label class="block text-sm font-medium text-gray-700 mb-1">Alamat</label>
                <input type="text" name="address" value="{{ $v('address') }}" maxlength="255" class="{{ $inp }}">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Latitude</label>
                <input type="text" name="latitude" id="pole-lat" value="{{ $v('latitude') }}" class="{{ $inp }}" placeholder="-6.2000000">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Longitude</label>
                <input type="text" name="longitude" id="pole-lng" value="{{ $v('longitude') }}" class="{{ $inp }}" placeholder="106.8166667">
            </div>
            <div class="flex items-end">
                <button type="button" id="pole-gps" class="px-3 py-2 text-sm bg-gray-100 text-gray-700 rounded-lg hover:bg-gray-200"><i class="fas fa-location-crosshairs mr-1"></i> Lokasi saya</button>
            </div>
        </div>
        <div id="pole-pick-map" class="rounded-lg border border-gray-200"></div>
        <p class="text-xs text-gray-500 -mt-2">Klik peta untuk menaruh titik tiang.</p>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Zona</label>
                <select name="zone_id" class="{{ $inp }} bg-white">
                    <option value="">—</option>
                    @foreach($zones as $id => $name)<option value="{{ $id }}" @selected((string) $v('zone_id') === (string) $id)>{{ $name }}</option>@endforeach
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Regional <span class="text-xs text-gray-400">(kosong = ikut zona)</span></label>
                <select name="regional_id" class="{{ $inp }} bg-white">
                    <option value="">—</option>
                    @foreach($regionals as $id => $name)<option value="{{ $id }}" @selected((string) $v('regional_id') === (string) $id)>{{ $name }}</option>@endforeach
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">ODP terkait (opsional)</label>
                <select name="odp_id" class="{{ $inp }} bg-white">
                    <option value="">—</option>
                    @foreach($odps as $id => $name)<option value="{{ $id }}" @selected((string) $v('odp_id') === (string) $id)>{{ $name }}</option>@endforeach
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">ODC terkait (opsional)</label>
                <select name="odc_id" class="{{ $inp }} bg-white">
                    <option value="">—</option>
                    @foreach($odcs as $id => $name)<option value="{{ $id }}" @selected((string) $v('odc_id') === (string) $id)>{{ $name }}</option>@endforeach
                </select>
            </div>
            <div class="md:col-span-2">
                <label class="block text-sm font-medium text-gray-700 mb-1">Catatan</label>
                <textarea name="notes" rows="2" maxlength="2000" class="{{ $inp }}">{{ $v('notes') }}</textarea>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Foto Tiang</label>
                <input type="file" name="photo" accept="image/*" class="text-sm">
                <p class="text-xs text-gray-500 mt-1">Maks 5 MB. Disimpan privat (hanya pengguna berizin).</p>
            </div>
            @if($pole->exists && $pole->photo)
            <div>
                <a href="{{ route('poles.files.show', ['kind' => 'tiang', 'id' => $pole->id]) }}" target="_blank" rel="noopener">
                    <img src="{{ route('poles.files.show', ['kind' => 'tiang', 'id' => $pole->id]) }}" alt="Foto tiang" class="h-32 rounded-lg border border-gray-200 object-cover">
                </a>
                @if($canManage)
                <label class="inline-flex items-center gap-2 text-xs text-gray-600 mt-1"><input type="checkbox" name="remove_photo" value="1" class="rounded"> Hapus foto</label>
                @endif
            </div>
            @endif
        </div>
        </fieldset>
        @if($canManage)
        <div class="flex gap-2">
            <button type="submit" class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700"><i class="fas fa-floppy-disk"></i> Simpan</button>
            <a href="{{ route('poles.poles') }}" class="px-4 py-2 text-sm text-gray-600 hover:bg-gray-100 rounded-xl">Batal</a>
        </div>
        @endif
    </form>

    @if($pole->exists)
    <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm">
            <h2 class="px-5 py-3 border-b border-gray-100 font-semibold text-gray-800 text-sm">Kontrak Sewa</h2>
            <div class="divide-y divide-gray-100">
                @forelse($pole->leases as $l)
                <a href="{{ route('poles.leases.show', $l->id) }}" class="block px-5 py-2.5 text-sm text-blue-600 hover:bg-gray-50">{{ $l->name }} <span class="text-xs text-gray-500">({{ $l->statusLabel() }})</span></a>
                @empty
                <p class="px-5 py-4 text-sm text-gray-400">Tidak tercantum di kontrak sewa mana pun.</p>
                @endforelse
            </div>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm">
            <h2 class="px-5 py-3 border-b border-gray-100 font-semibold text-gray-800 text-sm">Izin (cakupan per tiang)</h2>
            <div class="divide-y divide-gray-100">
                @forelse($pole->permits as $pm)
                <div class="flex items-center justify-between px-5 py-2.5 text-sm"><span>{{ $pm->title }}</span>@include('features.poles.admin._state', ['state' => $pm->validityState()])</div>
                @empty
                <p class="px-5 py-4 text-sm text-gray-400">Tidak ada izin khusus untuk tiang ini.</p>
                @endforelse
            </div>
        </div>
    </div>
    @endif
</div>
@endsection

@push('scripts')
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const latEl = document.getElementById('pole-lat'), lngEl = document.getElementById('pole-lng');
    const editable = {{ $canManage ? 'true' : 'false' }};
    const lat0 = parseFloat(latEl.value), lng0 = parseFloat(lngEl.value);
    const has = !isNaN(lat0) && !isNaN(lng0);
    const map = L.map('pole-pick-map').setView(has ? [lat0, lng0] : [-2.5, 118.0], has ? 17 : 5);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { attribution: '© OpenStreetMap', maxZoom: 19 }).addTo(map);
    let marker = has ? L.marker([lat0, lng0]).addTo(map) : null;
    function setPoint(lat, lng, zoom) {
        latEl.value = lat.toFixed(7); lngEl.value = lng.toFixed(7);
        if (marker) marker.setLatLng([lat, lng]); else marker = L.marker([lat, lng]).addTo(map);
        if (zoom) map.setView([lat, lng], 17);
    }
    if (editable) {
        map.on('click', e => setPoint(e.latlng.lat, e.latlng.lng, false));
        document.getElementById('pole-gps').addEventListener('click', function () {
            if (!navigator.geolocation) return alert('Browser tidak mendukung GPS.');
            navigator.geolocation.getCurrentPosition(p => setPoint(p.coords.latitude, p.coords.longitude, true),
                () => alert('Lokasi tidak bisa diambil. Izinkan akses lokasi di browser.'), { enableHighAccuracy: true, timeout: 15000 });
        });
    }
});
</script>
@endpush
