@extends('layouts.staff-portal')
@section('title', ($action === 'create' ? 'Request Tambah' : 'Request Edit') . ' ' . strtoupper($type))
@section('header', ($action === 'create' ? 'Request Tambah' : 'Request Edit') . ' ' . strtoupper($type))

@section('content')
<div class="max-w-2xl mx-auto space-y-4">

    <div class="flex items-center gap-2 text-sm text-gray-500">
        <a href="{{ $type === 'odp' ? route('teknisi.infra.odp') : route('teknisi.infra.odc') }}"
           class="hover:text-blue-600 transition-colors">
            <i class="fas fa-arrow-left mr-1"></i> Kembali ke {{ strtoupper($type) }}
        </a>
    </div>

    <div class="bg-amber-50 border border-amber-200 rounded-xl px-4 py-3 flex items-start gap-3 text-sm">
        <i class="fas fa-info-circle text-amber-500 mt-0.5 flex-shrink-0"></i>
        <div class="text-amber-800">
            Data yang Anda kirim akan masuk sebagai <strong>request</strong> dan perlu disetujui oleh admin sebelum disimpan ke sistem.
        </div>
    </div>

    <div class="bg-white rounded-xl border border-gray-100 shadow-sm">
        <div class="px-5 py-4 border-b border-gray-100">
            <h2 class="font-semibold text-gray-800">
                {{ $action === 'create' ? 'Data ' . strtoupper($type) . ' Baru' : 'Perubahan Data ' . strtoupper($type) }}
            </h2>
            @if($record)
            <p class="text-sm text-gray-500 mt-0.5">Memperbarui: <span class="font-medium text-gray-700">{{ $record->name }}</span></p>
            @endif
        </div>

        <form method="POST" action="{{ route('teknisi.infra.request.store') }}" enctype="multipart/form-data" class="px-5 py-4 space-y-4">
            @csrf
            <input type="hidden" name="type"      value="{{ $type }}">
            <input type="hidden" name="action"    value="{{ $action }}">
            @if($record)
            <input type="hidden" name="record_id" value="{{ $record->id }}">
            @endif

            {{-- Nama --}}
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Nama {{ strtoupper($type) }} <span class="text-red-500">*</span></label>
                <input type="text" name="name" value="{{ old('name', $record?->name) }}" required
                       class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                       placeholder="Contoh: ODP-BLK-001">
                @error('name')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
            </div>

            {{-- Alamat --}}
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Alamat</label>
                <textarea name="address" rows="2"
                          class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                          placeholder="Alamat lokasi">{{ old('address', $record?->address) }}</textarea>
            </div>

            {{-- ODP: ODC & Zona --}}
            @if($type === 'odp')
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">ODC Induk</label>
                    <select name="odc_id" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                        <option value="">— Tidak ada —</option>
                        @foreach($odcs as $odc)
                        <option value="{{ $odc->id }}" @selected(old('odc_id', $record?->odc_id) == $odc->id)>{{ $odc->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Zona</label>
                    <select name="zone_id" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                        <option value="">— Tidak ada —</option>
                        @foreach($zones as $zone)
                        <option value="{{ $zone->id }}" @selected(old('zone_id', $record?->zone_id) == $zone->id)>{{ $zone->name }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            @endif

            {{-- ODC: OLT Device & Zona --}}
            @if($type === 'odc')
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">OLT Device</label>
                    <select name="olt_device_id" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                        <option value="">— Tidak ada —</option>
                        @foreach($oltDevices as $olt)
                        <option value="{{ $olt->id }}" @selected(old('olt_device_id', $record?->olt_device_id) == $olt->id)>{{ $olt->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Zona</label>
                    <select name="zone_id" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                        <option value="">— Tidak ada —</option>
                        @foreach($zones as $zone)
                        <option value="{{ $zone->id }}" @selected(old('zone_id', $record?->zone_id) == $zone->id)>{{ $zone->name }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            @endif

            {{-- Kapasitas --}}
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Kapasitas (port)</label>
                <input type="number" name="capacity" value="{{ old('capacity', $record?->capacity ?? 8) }}" min="1"
                       class="w-32 border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>

            {{-- Koordinat --}}
            <div x-data="{}" class="space-y-2">
                <label class="block text-sm font-medium text-gray-700">Koordinat (opsional)</label>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs text-gray-500 mb-1">Latitude</label>
                        <input type="text" name="latitude" id="req-lat"
                               value="{{ old('latitude', $record?->latitude) }}"
                               class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 font-mono"
                               placeholder="-6.2000000"
                               oninput="reqMapSync()">
                    </div>
                    <div>
                        <label class="block text-xs text-gray-500 mb-1">Longitude</label>
                        <input type="text" name="longitude" id="req-lng"
                               value="{{ old('longitude', $record?->longitude) }}"
                               class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 font-mono"
                               placeholder="106.8000000"
                               oninput="reqMapSync()">
                    </div>
                </div>
                {{-- Ambil koordinat dari link Google Maps, atau pakai lokasi GPS perangkat --}}
                <div class="flex flex-col sm:flex-row gap-2">
                    <div class="flex-1 flex gap-2 min-w-0">
                        <input type="text" id="req-maps-link" placeholder="Tempel link Google Maps di sini…"
                               class="flex-1 min-w-0 border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                        <button type="button" onclick="reqApplyMapsLink()"
                                class="px-3 py-2 text-sm bg-indigo-50 text-indigo-700 border border-indigo-200 rounded-lg hover:bg-indigo-100 whitespace-nowrap">
                            <i class="fas fa-link mr-1"></i> Ambil Koordinat
                        </button>
                    </div>
                    <button type="button" onclick="reqLokasiSaya()"
                            class="px-3 py-2 text-sm bg-emerald-50 text-emerald-700 border border-emerald-200 rounded-lg hover:bg-emerald-100 whitespace-nowrap">
                        <i class="fas fa-location-crosshairs mr-1"></i> Lokasi Saya
                    </button>
                </div>
                <div id="req-map" style="height:220px" class="rounded-lg overflow-hidden border border-gray-200"></div>
            </div>

            {{-- Catatan --}}
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Catatan</label>
                <textarea name="notes" rows="2"
                          class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                          placeholder="Catatan tambahan">{{ old('notes', $record?->notes) }}</textarea>
            </div>

            {{-- Foto --}}
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">
                    <i class="fas fa-camera text-gray-400 mr-1"></i> Foto {{ strtoupper($type) }}
                    <span class="text-xs font-normal text-gray-400">— opsional, maks. 2 MB</span>
                </label>
                @if($record?->photo)
                <div class="mb-2 flex items-center gap-3 text-sm text-gray-600">
                    <img src="{{ asset('storage/' . $record->photo) }}" alt="Foto saat ini"
                         class="w-20 h-14 object-cover rounded-lg border border-gray-200">
                    <span class="text-xs text-gray-400">Foto saat ini (upload baru untuk mengganti)</span>
                </div>
                @endif
                <div id="req-photo-preview" class="hidden mb-2 relative w-full max-h-40 overflow-hidden rounded-xl border border-gray-200 bg-gray-50">
                    <img id="req-photo-img" src="" alt="Preview" class="w-full max-h-40 object-cover rounded-xl">
                    <button type="button" onclick="clearReqPhoto()"
                            class="absolute top-1.5 right-1.5 w-6 h-6 bg-black/50 hover:bg-black/70 text-white rounded-full flex items-center justify-center text-xs">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
                <label class="flex items-center gap-2 cursor-pointer px-3 py-2.5 border border-dashed border-gray-300 rounded-xl hover:border-blue-400 hover:bg-blue-50 transition-colors">
                    <i class="fas fa-image text-gray-400"></i>
                    <span id="req-photo-label" class="text-sm text-gray-500">Pilih foto...</span>
                    <input type="file" name="photo" id="req-photo-input" accept="image/*" class="hidden"
                           onchange="previewReqPhoto(this)">
                </label>
            </div>

            <div class="flex justify-end gap-2 pt-2">
                <a href="{{ $type === 'odp' ? route('teknisi.infra.odp') : route('teknisi.infra.odc') }}"
                   class="px-4 py-2 text-sm text-gray-600 border border-gray-200 rounded-xl hover:bg-gray-50 transition-colors">
                    Batal
                </a>
                <button type="submit"
                        class="px-5 py-2 text-sm bg-blue-600 text-white rounded-xl hover:bg-blue-700 transition-colors font-medium">
                    <i class="fas fa-paper-plane mr-1"></i> Kirim Request
                </button>
            </div>
        </form>
    </div>
</div>

<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"/>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
@push('scripts')
<script>
(function () {
    const latInput = document.getElementById('req-lat');
    const lngInput = document.getElementById('req-lng');
    const map = L.map('req-map').setView(
        (latInput.value && lngInput.value) ? [parseFloat(latInput.value), parseFloat(lngInput.value)] : [-2.5, 118.0],
        (latInput.value && lngInput.value) ? 15 : 5
    );
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { attribution: '© OpenStreetMap' }).addTo(map);

    let marker = null;

    function setPoint(lat, lng) {
        if (marker) marker.remove();
        marker = L.marker([lat, lng], { draggable: true }).addTo(map);
        marker.on('dragend', e => {
            const p = e.target.getLatLng();
            latInput.value = p.lat.toFixed(7);
            lngInput.value = p.lng.toFixed(7);
        });
        latInput.value = parseFloat(lat).toFixed(7);
        lngInput.value = parseFloat(lng).toFixed(7);
        map.setView([lat, lng], map.getZoom() < 12 ? 15 : map.getZoom());
    }

    map.on('click', e => setPoint(e.latlng.lat, e.latlng.lng));

    if (latInput.value && lngInput.value) {
        setPoint(parseFloat(latInput.value), parseFloat(lngInput.value));
    }

    window.reqMapSync = function () {
        const lat = parseFloat(latInput.value);
        const lng = parseFloat(lngInput.value);
        if (!isNaN(lat) && !isNaN(lng)) setPoint(lat, lng);
    };
    // Ekspos setPoint agar tombol "Ambil Koordinat" & "Lokasi Saya" bisa memakainya.
    window._reqSetPoint = setPoint;
})();

// Ekstrak lat,lng dari link Google Maps / teks. Prioritas titik pin (!3d!4d) di atas
// viewport (@lat,lng). Mendukung juga "q=lat,lng" dan format polos "lat,lng".
function reqExtractCoords(s) {
    s = String(s || '');
    let m;
    // Titik pin Google: !3d<lat> & !4d<lng> — cari terpisah (urutan bisa !3d..!4d atau !4d..!3d).
    const lat3d = s.match(/!3d(-?\d+\.\d+)/);
    const lng4d = s.match(/!4d(-?\d+\.\d+)/);
    if (lat3d && lng4d) return [parseFloat(lat3d[1]), parseFloat(lng4d[1])];
    m = s.match(/[?&](?:q|query|ll|destination|center)=(-?\d+\.\d+),\s*(-?\d+\.\d+)/); if (m) return [parseFloat(m[1]), parseFloat(m[2])];
    m = s.match(/@(-?\d+\.\d+),(-?\d+\.\d+)/);                                  if (m) return [parseFloat(m[1]), parseFloat(m[2])];
    m = s.match(/(-?\d{1,2}\.\d{3,}),\s*(-?\d{1,3}\.\d{3,})/);                  if (m) return [parseFloat(m[1]), parseFloat(m[2])];
    return null;
}
function reqApplyMapsLink() {
    const val = (document.getElementById('req-maps-link').value || '').trim();
    if (!val) { alert('Tempel link Google Maps atau koordinat dulu.'); return; }
    const c = reqExtractCoords(val);
    if (c && window._reqSetPoint) {
        window._reqSetPoint(c[0], c[1]);
    } else {
        alert('Koordinat tidak ditemukan di link.\nUntuk link pendek (maps.app.goo.gl / goo.gl), buka dulu di browser lalu salin link lengkap, atau salin langsung "lat,lng".');
    }
}
function reqLokasiSaya() {
    if (!navigator.geolocation) { alert('Browser tidak mendukung geolokasi.'); return; }
    navigator.geolocation.getCurrentPosition(
        pos => { if (window._reqSetPoint) window._reqSetPoint(pos.coords.latitude, pos.coords.longitude); },
        err => alert('Gagal mengambil lokasi: ' + err.message + '.\nPastikan izin lokasi & GPS aktif (situs harus HTTPS).'),
        { enableHighAccuracy: true, timeout: 10000, maximumAge: 0 }
    );
}

function previewReqPhoto(input) {
    if (!input.files || !input.files[0]) return;
    const reader = new FileReader();
    reader.onload = e => {
        document.getElementById('req-photo-img').src = e.target.result;
        document.getElementById('req-photo-preview').classList.remove('hidden');
        document.getElementById('req-photo-label').textContent = input.files[0].name;
    };
    reader.readAsDataURL(input.files[0]);
}
function clearReqPhoto() {
    document.getElementById('req-photo-input').value = '';
    document.getElementById('req-photo-img').src = '';
    document.getElementById('req-photo-preview').classList.add('hidden');
    document.getElementById('req-photo-label').textContent = 'Pilih foto...';
}
</script>
@endpush

{{-- Dropdown ODC Induk, Zona (& OLT) jadi bisa dicari. --}}
@include('partials.searchable-select')
@endsection
