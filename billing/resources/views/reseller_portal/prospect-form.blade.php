@extends('layouts.reseller-portal')
@php $isEdit = isset($prospect); @endphp
@section('title', $isEdit ? 'Edit Calon Pelanggan' : 'Tambah Calon Pelanggan')
@section('header', $isEdit ? 'Edit Calon Pelanggan' : 'Tambah Calon Pelanggan')

@section('content')
<div class="max-w-4xl space-y-5">

    <div class="flex items-center gap-3">
        <a href="{{ $isEdit ? route('reseller.prospects.show', $prospect) : route('reseller.prospects.index') }}"
           class="inline-flex items-center gap-2 px-3 py-1.5 bg-white text-gray-600 text-sm rounded-xl border border-gray-200 hover:bg-gray-50 transition-colors">
            <i class="fas fa-arrow-left text-xs"></i> Kembali
        </a>
    </div>

    @if($errors->any())
    <div class="px-4 py-3 bg-red-50 border border-red-200 text-red-700 text-sm rounded-xl">
        <ul class="list-disc list-inside space-y-1">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
    </div>
    @endif

    <form method="POST"
          action="{{ $isEdit ? route('reseller.prospects.update', $prospect) : route('reseller.prospects.store') }}"
          enctype="multipart/form-data"
          class="space-y-5">
        @csrf
        @if($isEdit) @method('PUT') @endif

        {{-- Data Pribadi --}}
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-6">
            <h3 class="text-base font-semibold text-gray-800 mb-5 flex items-center gap-2">
                <i class="fas fa-user text-blue-500"></i> Data Pribadi
            </h3>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                <div class="md:col-span-2">
                    <label class="block text-sm font-semibold text-gray-700 mb-1.5">Nama Lengkap <span class="text-red-500">*</span></label>
                    <input type="text" name="name" required maxlength="150"
                           value="{{ old('name', $prospect->name ?? '') }}"
                           class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 @error('name') border-red-400 @enderror"
                           placeholder="Nama lengkap calon pelanggan">
                    @error('name')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1.5">No. WhatsApp <span class="text-red-500">*</span></label>
                    <input type="text" name="whatsapp" required maxlength="20"
                           value="{{ old('whatsapp', $prospect->whatsapp ?? '') }}"
                           class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 @error('whatsapp') border-red-400 @enderror"
                           placeholder="08xxxxxxxxxx">
                    @error('whatsapp')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1.5">Email</label>
                    <input type="email" name="email" maxlength="100"
                           value="{{ old('email', $prospect->email ?? '') }}"
                           class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 @error('email') border-red-400 @enderror"
                           placeholder="email@contoh.com">
                    @error('email')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1.5">No. KTP</label>
                    <input type="text" name="id_card" maxlength="30"
                           value="{{ old('id_card', $prospect->id_card ?? '') }}"
                           class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-500"
                           placeholder="16 digit NIK">
                </div>

                {{-- Foto KTP --}}
                <div class="md:col-span-2">
                    <label class="block text-sm font-semibold text-gray-700 mb-1.5">Foto KTP</label>
                    <input type="file" name="id_card_photo" accept="image/*" id="ktp-input" class="hidden"
                           onchange="previewImg('ktp', this)">
                    <div onclick="document.getElementById('ktp-input').click()"
                         class="relative cursor-pointer rounded-xl border-2 border-dashed border-gray-300 hover:border-blue-400 hover:bg-blue-50 transition-colors group flex items-center gap-3 px-4 py-3">
                        <div id="ktp-placeholder" class="flex items-center gap-3 {{ ($isEdit && $prospect->id_card_photo) ? 'hidden' : '' }}">
                            <div class="w-8 h-8 rounded-full bg-gray-100 group-hover:bg-blue-100 flex items-center justify-center flex-shrink-0 transition-colors">
                                <i class="fas fa-id-card text-gray-400 group-hover:text-blue-500 text-sm transition-colors"></i>
                            </div>
                            <div>
                                <p class="text-sm font-medium text-gray-600 group-hover:text-blue-600">Klik untuk upload foto KTP</p>
                                <p class="text-xs text-gray-400">JPG, PNG, WebP &bull; maks. 5MB &bull; Dikompres otomatis</p>
                            </div>
                        </div>
                        <div id="ktp-preview-wrap" class="{{ ($isEdit && $prospect->id_card_photo) ? 'flex' : 'hidden' }} items-center gap-3 w-full">
                            <img id="ktp-preview" src="{{ ($isEdit && $prospect->id_card_photo) ? $prospect->id_card_photo_url : '' }}" alt="Preview KTP"
                                 class="h-14 w-auto object-contain rounded-md border border-gray-200 flex-shrink-0">
                            <div class="text-sm text-gray-500 group-hover:text-blue-600 transition-colors">
                                <i class="fas fa-camera mr-1"></i> Klik untuk ganti foto
                            </div>
                        </div>
                    </div>
                </div>

                {{-- Foto Rumah --}}
                <div class="md:col-span-2">
                    <label class="block text-sm font-semibold text-gray-700 mb-1.5">Foto Rumah</label>
                    <input type="file" name="house_photo" accept="image/*" id="house-input" class="hidden"
                           onchange="previewImg('house', this)">
                    <div onclick="document.getElementById('house-input').click()"
                         class="relative cursor-pointer rounded-xl border-2 border-dashed border-gray-300 hover:border-blue-400 hover:bg-blue-50 transition-colors group flex items-center gap-3 px-4 py-3">
                        <div id="house-placeholder" class="flex items-center gap-3 {{ ($isEdit && $prospect->house_photo) ? 'hidden' : '' }}">
                            <div class="w-8 h-8 rounded-full bg-gray-100 group-hover:bg-blue-100 flex items-center justify-center flex-shrink-0 transition-colors">
                                <i class="fas fa-house text-gray-400 group-hover:text-blue-500 text-sm transition-colors"></i>
                            </div>
                            <div>
                                <p class="text-sm font-medium text-gray-600 group-hover:text-blue-600">Klik untuk upload foto rumah</p>
                                <p class="text-xs text-gray-400">JPG, PNG, WebP &bull; maks. 5MB &bull; Dikompres otomatis</p>
                            </div>
                        </div>
                        <div id="house-preview-wrap" class="{{ ($isEdit && $prospect->house_photo) ? 'flex' : 'hidden' }} items-center gap-3 w-full">
                            <img id="house-preview" src="{{ ($isEdit && $prospect->house_photo) ? $prospect->house_photo_url : '' }}" alt="Preview Rumah"
                                 class="h-14 w-auto object-contain rounded-md border border-gray-200 flex-shrink-0">
                            <div class="text-sm text-gray-500 group-hover:text-blue-600 transition-colors">
                                <i class="fas fa-camera mr-1"></i> Klik untuk ganti foto
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- Alamat --}}
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-6">
            <h3 class="text-base font-semibold text-gray-800 mb-5 flex items-center gap-2">
                <i class="fas fa-map-marker-alt text-red-500"></i> Alamat
            </h3>
            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Alamat Domisili <span class="text-red-500">*</span></label>
                <textarea name="address" rows="3" required
                          class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 resize-none @error('address') border-red-400 @enderror"
                          placeholder="Alamat lengkap tempat tinggal">{{ old('address', $prospect->address ?? '') }}</textarea>
                @error('address')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
            </div>
        </div>

        {{-- Data Langganan --}}
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-6">
            <h3 class="text-base font-semibold text-gray-800 mb-5 flex items-center gap-2">
                <i class="fas fa-box text-green-500"></i> Data Langganan
            </h3>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1.5">Paket Internet <span class="text-red-500">*</span></label>
                    <select name="package_id" required
                            class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white @error('package_id') border-red-400 @enderror">
                        <option value="">— Pilih Paket —</option>
                        @foreach($packages as $pkg)
                            @php
                                $tag = $pkg->reseller_id ? '[Paket Saya] ' : ($pkg->is_official ? '[Official] ' : '[Resmi] ');
                                $pkgLabel = $tag . $pkg->name . ' — Rp ' . number_format($pkg->price, 0, ',', '.') . '/bln';
                                if ($pkg->speed_limit) $pkgLabel .= ' · ' . $pkg->speed_limit;
                            @endphp
                            <option value="{{ $pkg->id }}" @selected(old('package_id', $prospect->package_id ?? '') == $pkg->id)>
                                {{ $pkgLabel }}
                            </option>
                        @endforeach
                    </select>
                    @error('package_id')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1.5">Zona</label>
                    <select name="zone_id"
                            class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                        <option value="">— Pilih Zona —</option>
                        @foreach($zones as $zone)
                        <option value="{{ $zone->id }}" @selected(old('zone_id', $prospect->zone_id ?? '') == $zone->id)>{{ $zone->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="md:col-span-2">
                    <label class="inline-flex items-center gap-2 cursor-pointer">
                        <input type="hidden" name="tax_enabled" value="0">
                        <input type="checkbox" name="tax_enabled" value="1" {{ old('tax_enabled', $prospect->tax_enabled ?? false) ? 'checked' : '' }}
                               class="w-4 h-4 text-blue-600 rounded border-gray-300 focus:ring-blue-500">
                        <span class="text-sm font-medium text-gray-700">
                            Aktifkan PPN <span class="text-xs text-gray-400 font-normal">(PPN {{ rtrim(rtrim(number_format((float) setting('tax_percent', 11), 2, '.', ''), '0'), '.') }}% akan ditambahkan ke total invoice, aktifkan jika harga paket belum termasuk PPN)</span>
                        </span>
                    </label>
                </div>
            </div>
        </div>

        {{-- Catatan --}}
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-6">
            <h3 class="text-base font-semibold text-gray-800 mb-4 flex items-center gap-2">
                <i class="fas fa-sticky-note text-yellow-500"></i> Catatan
            </h3>
            <textarea name="notes" rows="3"
                      class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 resize-none"
                      placeholder="Catatan tambahan (opsional)">{{ old('notes', $prospect->notes ?? '') }}</textarea>
        </div>

        {{-- Lokasi Instalasi --}}
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-6">
            <h3 class="text-base font-semibold text-gray-800 mb-4 flex items-center gap-2">
                <i class="fas fa-map-marker-alt text-red-500"></i> Lokasi Instalasi
            </h3>

            @error('latitude')
            <div class="mb-3 px-3 py-2 bg-red-50 border border-red-200 rounded-lg text-xs text-red-600"><i class="fas fa-circle-exclamation mr-1"></i>{{ $message }}</div>
            @enderror
            @error('longitude')
            <div class="mb-3 px-3 py-2 bg-red-50 border border-red-200 rounded-lg text-xs text-red-600"><i class="fas fa-circle-exclamation mr-1"></i>{{ $message }}</div>
            @enderror

            <div class="flex rounded-lg border border-gray-200 overflow-hidden mb-3 w-fit text-sm">
                <button type="button" id="btn-mode-search" onclick="setMapMode('search')"
                        class="px-4 py-1.5 font-medium transition-colors bg-blue-600 text-white">
                    <i class="fas fa-search mr-1"></i> Cari Alamat
                </button>
                <button type="button" id="btn-mode-gmaps" onclick="setMapMode('gmaps')"
                        class="px-4 py-1.5 font-medium transition-colors bg-white text-gray-600 hover:bg-gray-50">
                    <i class="fab fa-google mr-1"></i> Link Google Maps
                </button>
            </div>

            <div id="panel-search" class="flex gap-2 mb-3">
                <input type="text" id="search-location" placeholder="Ketik alamat atau nama tempat…"
                       class="flex-1 px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                <button type="button" onclick="searchLocation()"
                        class="px-3 py-2 bg-blue-600 text-white text-sm rounded-lg hover:bg-blue-700">
                    <i class="fas fa-search"></i>
                </button>
            </div>

            <div id="panel-gmaps" class="hidden mb-3">
                <div class="flex gap-2">
                    <input type="text" id="gmaps-url" name="maps_url" value="{{ old('maps_url', $prospect->maps_url ?? '') }}"
                           placeholder="Tempel link Google Maps di sini…"
                           class="flex-1 px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                    <button type="button" onclick="parseGmapsUrl()"
                            class="px-3 py-2 bg-red-600 text-white text-sm rounded-lg hover:bg-red-700 whitespace-nowrap">
                        <i class="fab fa-google mr-1"></i> Gunakan
                    </button>
                </div>
                <p id="gmaps-status" class="text-xs mt-1.5 hidden"></p>
            </div>

            <div id="map" class="w-full rounded-xl border border-gray-200 mb-3" style="height:300px"></div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Latitude</label>
                    <input type="text" name="latitude" id="latitude"
                           value="{{ old('latitude', $prospect->latitude ?? '') }}"
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-500 @error('latitude') border-red-400 @enderror"
                           placeholder="-6.200000">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Longitude</label>
                    <input type="text" name="longitude" id="longitude"
                           value="{{ old('longitude', $prospect->longitude ?? '') }}"
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-500 @error('longitude') border-red-400 @enderror"
                           placeholder="106.816666">
                </div>
            </div>
        </div>

        {{-- Submit --}}
        <div class="flex items-center justify-end gap-3 pb-4">
            <a href="{{ $isEdit ? route('reseller.prospects.show', $prospect) : route('reseller.prospects.index') }}"
               class="px-6 py-2.5 bg-white text-gray-700 text-sm font-medium rounded-xl border border-gray-200 hover:bg-gray-50 transition-colors">
                Batal
            </a>
            <button type="submit" class="inline-flex items-center gap-2 px-6 py-2.5 bg-blue-600 text-white text-sm font-semibold rounded-xl hover:bg-blue-700 transition-colors">
                <i class="fas fa-save"></i> {{ $isEdit ? 'Simpan Perubahan' : 'Tambah Calon Pelanggan' }}
            </button>
        </div>
    </form>
</div>

@push('scripts')
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"/>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
const MAX_FILE_MB = 5;
function previewImg(key, input) {
    const file = input.files[0];
    if (!file) return;
    if (file.size > MAX_FILE_MB * 1024 * 1024) {
        alert('Ukuran file terlalu besar (' + (file.size / 1024 / 1024).toFixed(1) + ' MB). Maksimum ' + MAX_FILE_MB + ' MB.');
        input.value = '';
        return;
    }
    const reader = new FileReader();
    reader.onload = e => {
        document.getElementById(key + '-placeholder').classList.add('hidden');
        const wrap = document.getElementById(key + '-preview-wrap');
        wrap.classList.remove('hidden');
        wrap.classList.add('flex');
        document.getElementById(key + '-preview').src = e.target.result;
    };
    reader.readAsDataURL(file);
}

// Leaflet map
const latInput = document.getElementById('latitude');
const lngInput = document.getElementById('longitude');
const initLat  = parseFloat(latInput.value) || null;
const initLng  = parseFloat(lngInput.value) || null;
const map = L.map('map').setView(initLat ? [initLat, initLng] : [-2.5, 118.0], initLat ? 15 : 5);
L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
    attribution: '© OpenStreetMap'
}).addTo(map);

let marker = null;

function setMarker(lat, lng, updateInputs = true) {
    if (marker) {
        marker.setLatLng([lat, lng]);
    } else {
        marker = L.marker([lat, lng], { draggable: true }).addTo(map);
        marker.on('dragend', function(e) {
            const pos = e.target.getLatLng();
            setMarker(pos.lat, pos.lng);
        });
    }
    if (updateInputs) {
        latInput.value = lat.toFixed(7);
        lngInput.value = lng.toFixed(7);
    }
}

map.on('click', function(e) {
    setMarker(e.latlng.lat, e.latlng.lng);
    map.setView(e.latlng, map.getZoom());
});

if (initLat) setMarker(initLat, initLng, false);

function searchLocation() {
    const q = document.getElementById('search-location').value.trim();
    if (!q) return;
    fetch(`https://nominatim.openstreetmap.org/search?format=json&q=${encodeURIComponent(q)}&limit=1`)
        .then(r => r.json()).then(data => {
            if (data.length === 0) { alert('Lokasi tidak ditemukan'); return; }
            const lat = parseFloat(data[0].lat), lng = parseFloat(data[0].lon);
            setMarker(lat, lng);
            map.setView([lat, lng], 16);
        });
}

document.getElementById('search-location').addEventListener('keydown', function(e) {
    if (e.key === 'Enter') { e.preventDefault(); searchLocation(); }
});

function setMapMode(mode) {
    const panelSearch = document.getElementById('panel-search');
    const panelGmaps  = document.getElementById('panel-gmaps');
    const btnSearch   = document.getElementById('btn-mode-search');
    const btnGmaps    = document.getElementById('btn-mode-gmaps');
    if (mode === 'search') {
        panelSearch.classList.remove('hidden');
        panelGmaps.classList.add('hidden');
        btnSearch.classList.add('bg-blue-600', 'text-white');
        btnSearch.classList.remove('bg-white', 'text-gray-600', 'hover:bg-gray-50');
        btnGmaps.classList.add('bg-white', 'text-gray-600', 'hover:bg-gray-50');
        btnGmaps.classList.remove('bg-red-600', 'text-white');
    } else {
        panelSearch.classList.add('hidden');
        panelGmaps.classList.remove('hidden');
        btnGmaps.classList.add('bg-red-600', 'text-white');
        btnGmaps.classList.remove('bg-white', 'text-gray-600', 'hover:bg-gray-50');
        btnSearch.classList.add('bg-white', 'text-gray-600', 'hover:bg-gray-50');
        btnSearch.classList.remove('bg-blue-600', 'text-white');
    }
}

function applyCoords(lat, lng, status) {
    setMarker(lat, lng);
    map.setView([lat, lng], 17);
    status.textContent = `Koordinat ditemukan: ${lat.toFixed(6)}, ${lng.toFixed(6)}`;
    status.className = 'text-xs mt-1.5 text-green-600';
}

function parseGmapsUrl() {
    const url    = document.getElementById('gmaps-url').value.trim();
    const status = document.getElementById('gmaps-status');
    status.classList.remove('hidden');
    if (!url) {
        status.textContent = 'Masukkan link Google Maps terlebih dahulu.';
        status.className = 'text-xs mt-1.5 text-red-500';
        return;
    }
    status.className = 'text-xs mt-1.5 text-gray-500';
    status.textContent = 'Memproses…';

    const patterns = [
        /@(-?\d+\.\d+),(-?\d+\.\d+)/,
        /[?&]q=(-?\d+\.\d+),(-?\d+\.\d+)/,
        /[?&]ll=(-?\d+\.\d+),(-?\d+\.\d+)/,
        /!3d(-?\d+\.\d+)!4d(-?\d+\.\d+)/,
        /\/search\/(-?\d+\.\d+),\+?(-?\d+\.\d+)/,
    ];

    for (const re of patterns) {
        const m = url.match(re);
        if (m) { applyCoords(parseFloat(m[1]), parseFloat(m[2]), status); return; }
    }

    status.textContent = 'Mengikuti link pendek…';
    fetch('/util/resolve-gmaps?url=' + encodeURIComponent(url))
        .then(r => r.json())
        .then(data => {
            if (data.lat && data.lng) {
                applyCoords(data.lat, data.lng, status);
            } else {
                status.textContent = data.error || 'Koordinat tidak ditemukan dalam link tersebut.';
                status.className = 'text-xs mt-1.5 text-red-500';
            }
        })
        .catch(() => {
            status.textContent = 'Gagal memproses link. Coba salin URL lengkap dari address bar browser.';
            status.className = 'text-xs mt-1.5 text-red-500';
        });
}

document.getElementById('gmaps-url').addEventListener('keydown', function(e) {
    if (e.key === 'Enter') { e.preventDefault(); parseGmapsUrl(); }
});
</script>
@endpush
@endsection
