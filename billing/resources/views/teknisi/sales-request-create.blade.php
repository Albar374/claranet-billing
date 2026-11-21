@if(($layoutPortal ?? null) === 'teknisi')
    @extends('layouts.staff-portal', ['portal' => 'teknisi'])
@else
    @extends('layouts.app')
@endif
@section('title', 'Buat Request Pelanggan')
@section('header', 'Buat Request Pelanggan Baru')
@section('breadcrumb')<span class="text-gray-600">Sales — Buat Request Pelanggan</span>@endsection
@php $sr = $salesRoute ?? 'teknisi.sales.requests'; @endphp

@push('styles')
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"/>
@endpush

@section('content')
<div class="mb-3">
    <a href="{{ route($sr . '.index') }}"
       class="inline-flex items-center gap-1 px-3 py-1.5 text-xs font-medium rounded-lg bg-gray-100 text-gray-700 border border-gray-200 hover:bg-gray-200">
        <i class="fas fa-arrow-left"></i> Kembali
    </a>
</div>

<form method="POST" action="{{ route($sr . '.store') }}" enctype="multipart/form-data"
      class="bg-white rounded-xl border border-slate-200 p-5 max-w-3xl space-y-5">
    @csrf

    {{-- Data Pribadi --}}
    <div>
        <h3 class="text-sm font-semibold text-gray-800 mb-3 flex items-center gap-2">
            <i class="fas fa-user text-blue-500"></i> Data Pribadi
        </h3>
        <div class="space-y-3">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Nama Lengkap <span class="text-red-500">*</span></label>
                <input type="text" name="name" value="{{ old('name') }}" required maxlength="150"
                       class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                @error('name')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
            </div>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">WhatsApp <span class="text-red-500">*</span></label>
                    <input type="text" name="whatsapp" value="{{ old('whatsapp') }}" required maxlength="30"
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                           placeholder="0812xxxxxxxx">
                    @error('whatsapp')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">NIK <span class="text-red-500">*</span></label>
                    <input type="text" name="nik" value="{{ old('nik') }}" required maxlength="20"
                           inputmode="numeric" pattern="[0-9]{6,20}"
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-500"
                           placeholder="16 digit NIK">
                    @error('nik')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
                </div>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Email <span class="text-red-500">*</span></label>
                <input type="email" name="email" value="{{ old('email') }}" required maxlength="150"
                       class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                       placeholder="alamat@email.com">
                @error('email')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
            </div>
        </div>
    </div>

    {{-- Foto --}}
    <div>
        <h3 class="text-sm font-semibold text-gray-800 mb-3 flex items-center gap-2">
            <i class="fas fa-camera text-blue-500"></i> Foto Pendukung
        </h3>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Foto KTP <span class="text-gray-400 font-normal">(opsional)</span></label>
                <label class="block w-full h-36 border-2 border-dashed border-gray-300 rounded-xl cursor-pointer hover:border-blue-400 hover:bg-blue-50 transition-colors overflow-hidden relative">
                    <img id="ktp-preview" class="hidden absolute inset-0 w-full h-full object-cover">
                    <div id="ktp-placeholder" class="flex flex-col items-center justify-center h-full text-gray-400">
                        <i class="fas fa-id-card text-3xl mb-1"></i>
                        <span class="text-xs">Pilih foto KTP</span>
                    </div>
                    <input type="file" name="id_card_photo" accept="image/*" class="hidden"
                           onchange="previewPhoto(this, 'ktp-preview', 'ktp-placeholder')">
                </label>
                @error('id_card_photo')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Foto Rumah <span class="text-gray-400 font-normal">(opsional)</span></label>
                <label class="block w-full h-36 border-2 border-dashed border-gray-300 rounded-xl cursor-pointer hover:border-blue-400 hover:bg-blue-50 transition-colors overflow-hidden relative">
                    <img id="house-preview" class="hidden absolute inset-0 w-full h-full object-cover">
                    <div id="house-placeholder" class="flex flex-col items-center justify-center h-full text-gray-400">
                        <i class="fas fa-house text-3xl mb-1"></i>
                        <span class="text-xs">Pilih foto rumah</span>
                    </div>
                    <input type="file" name="house_photo" accept="image/*" class="hidden"
                           onchange="previewPhoto(this, 'house-preview', 'house-placeholder')">
                </label>
                @error('house_photo')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
            </div>
        </div>
    </div>

    {{-- Alamat --}}
    <div>
        <h3 class="text-sm font-semibold text-gray-800 mb-3 flex items-center gap-2">
            <i class="fas fa-map-marker-alt text-red-500"></i> Alamat & Lokasi
        </h3>
        <div class="space-y-3">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Alamat Lengkap <span class="text-red-500">*</span></label>
                <textarea name="address" rows="3" required maxlength="500"
                          class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                          placeholder="Jalan, RT/RW, kelurahan, kecamatan, kota">{{ old('address') }}</textarea>
            </div>

            {{-- Map picker --}}
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Pin Lokasi di Peta <span class="text-red-500">*</span></label>

                {{-- Tempel link Google Maps → auto-resolve koordinat --}}
                <div class="flex gap-2 mb-2">
                    <input type="text" id="gmaps-url"
                           placeholder="Tempel link Google Maps di sini… (https://maps.app.goo.gl/… atau https://www.google.com/maps/…)"
                           class="flex-1 px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                    <button type="button" onclick="parseGmapsUrl()"
                            class="px-3 py-2 bg-red-600 text-white text-sm rounded-lg hover:bg-red-700 whitespace-nowrap">
                        <i class="fab fa-google mr-1"></i> Gunakan
                    </button>
                </div>
                <p id="gmaps-status" class="text-xs mb-2 hidden"></p>

                <div class="flex gap-2 mb-2">
                    <input type="text" id="search-location" placeholder="Cari nama tempat…"
                           class="flex-1 px-3 py-2 border border-gray-300 rounded-lg text-sm">
                    <button type="button" onclick="searchLocation()"
                            class="px-3 py-2 bg-blue-500 text-white text-sm rounded-lg hover:bg-blue-600">
                        <i class="fas fa-search"></i>
                    </button>
                    <button type="button" onclick="geoLocate()"
                            class="px-3 py-2 bg-white border border-gray-300 text-sm rounded-lg hover:bg-gray-50 flex items-center gap-1">
                        <i class="fas fa-crosshairs text-blue-500"></i> Lokasi Saya
                    </button>
                </div>
                <div id="map" class="w-full rounded-xl border border-gray-200" style="height:280px"></div>
                <div class="grid grid-cols-2 gap-3 mt-2">
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Latitude <span class="text-red-500">*</span></label>
                        <input type="text" name="latitude" id="latitude" value="{{ old('latitude') }}" required
                               oninput="syncMapFromInput()"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono"
                               placeholder="-6.200000">
                        @error('latitude')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Longitude <span class="text-red-500">*</span></label>
                        <input type="text" name="longitude" id="longitude" value="{{ old('longitude') }}" required
                               oninput="syncMapFromInput()"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono"
                               placeholder="106.816666">
                        @error('longitude')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Paket + Catatan --}}
    <div>
        <h3 class="text-sm font-semibold text-gray-800 mb-3 flex items-center gap-2">
            <i class="fas fa-box text-purple-500"></i> Paket & Catatan
        </h3>
        <div class="space-y-3">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Paket yang Diminati <span class="text-red-500">*</span></label>
                <select name="package_id" required class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white">
                    <option value="">— Pilih Paket —</option>
                    @foreach ($packages as $p)
                    <option value="{{ $p->id }}" @selected(old('package_id') == $p->id)>
                        {{ $p->name }} · Rp {{ number_format($p->price, 0, ',', '.') }}/bln
                    </option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Catatan</label>
                <textarea name="notes" rows="2" maxlength="500"
                          class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm"
                          placeholder="Info tambahan, preferensi pasang, dll.">{{ old('notes') }}</textarea>
            </div>
        </div>
    </div>

    <div class="flex justify-end gap-2 pt-2 border-t border-gray-100">
        <a href="{{ route($sr . '.index') }}"
           class="px-4 py-2 text-sm text-gray-700 border border-gray-300 rounded-lg hover:bg-gray-50">Batal</a>
        <button type="submit" class="px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-lg hover:bg-blue-700">
            <i class="fas fa-paper-plane mr-1"></i> Kirim Request
        </button>
    </div>
</form>

@push('scripts')
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
function previewPhoto(input, previewId, placeholderId) {
    const file = input.files?.[0];
    if (!file) return;
    const reader = new FileReader();
    reader.onload = e => {
        const img = document.getElementById(previewId);
        img.src = e.target.result;
        img.classList.remove('hidden');
        document.getElementById(placeholderId).classList.add('hidden');
    };
    reader.readAsDataURL(file);
}

const latInput = document.getElementById('latitude');
const lngInput = document.getElementById('longitude');
const initLat  = parseFloat(latInput.value) || null;
const initLng  = parseFloat(lngInput.value) || null;
const map = L.map('map').setView(initLat ? [initLat, initLng] : [-2.5, 118.0], initLat ? 15 : 5);
L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { attribution: '© OpenStreetMap' }).addTo(map);
let marker = null;
function setMarker(lat, lng, updateInputs = true) {
    if (marker) marker.setLatLng([lat, lng]);
    else {
        marker = L.marker([lat, lng], { draggable: true }).addTo(map);
        marker.on('dragend', e => { const p = e.target.getLatLng(); setMarker(p.lat, p.lng); });
    }
    if (updateInputs) {
        latInput.value = lat.toFixed(7);
        lngInput.value = lng.toFixed(7);
    }
}
function syncMapFromInput() {
    const lat = parseFloat(latInput.value);
    const lng = parseFloat(lngInput.value);
    if (!isNaN(lat) && !isNaN(lng) && Math.abs(lat) <= 90 && Math.abs(lng) <= 180) {
        setMarker(lat, lng, false);
        map.setView([lat, lng], Math.max(map.getZoom(), 14));
    }
}
map.on('click', e => { setMarker(e.latlng.lat, e.latlng.lng); map.setView(e.latlng, map.getZoom()); });
if (initLat) setMarker(initLat, initLng, false);
function geoLocate() {
    if (!navigator.geolocation) return alert('Geolokasi tidak didukung browser ini.');
    navigator.geolocation.getCurrentPosition(pos => {
        setMarker(pos.coords.latitude, pos.coords.longitude);
        map.setView([pos.coords.latitude, pos.coords.longitude], 16);
    }, () => alert('Gagal mendapatkan lokasi.'));
}
function searchLocation() {
    const q = document.getElementById('search-location').value.trim();
    if (!q) return;
    fetch('https://nominatim.openstreetmap.org/search?format=json&q=' + encodeURIComponent(q) + '&limit=1')
        .then(r => r.json()).then(data => {
            if (!data.length) return alert('Lokasi tidak ditemukan');
            const lat = parseFloat(data[0].lat), lng = parseFloat(data[0].lon);
            setMarker(lat, lng);
            map.setView([lat, lng], 16);
        });
}
document.getElementById('search-location').addEventListener('keydown', e => {
    if (e.key === 'Enter') { e.preventDefault(); searchLocation(); }
});

// ── Tempel link Google Maps → auto-resolve koordinat ─────────────────────────
function parseGmapsUrl() {
    const url    = document.getElementById('gmaps-url').value.trim();
    const status = document.getElementById('gmaps-status');
    status.classList.remove('hidden');
    if (!url) {
        status.textContent = 'Masukkan link Google Maps terlebih dahulu.';
        status.className = 'text-xs mb-2 text-red-500';
        return;
    }
    status.className = 'text-xs mb-2 text-gray-500';
    status.textContent = 'Memproses…';

    const patterns = [
        /@(-?\d+\.\d+),(-?\d+\.\d+)/,
        /[?&]q=(-?\d+\.\d+),(-?\d+\.\d+)/,
        /[?&]ll=(-?\d+\.\d+),(-?\d+\.\d+)/,
        /!3d(-?\d+\.\d+)!4d(-?\d+\.\d+)/,
        /\/search\/(-?\d+\.\d+),\+?(-?\d+\.\d+)/,
    ];
    function apply(lat, lng) {
        latInput.value = lat;
        lngInput.value = lng;
        setMarker(lat, lng, false);
        map.setView([lat, lng], 17);
        status.textContent = '✓ Koordinat berhasil diambil: ' + lat + ', ' + lng;
        status.className = 'text-xs mb-2 text-green-600';
    }

    for (const re of patterns) {
        const m = url.match(re);
        if (m) { apply(parseFloat(m[1]), parseFloat(m[2])); return; }
    }

    status.textContent = 'Mengikuti link pendek…';
    fetch('/util/resolve-gmaps?url=' + encodeURIComponent(url))
        .then(r => r.json())
        .then(data => {
            if (data.lat && data.lng) apply(data.lat, data.lng);
            else {
                status.textContent = data.error || 'Koordinat tidak ditemukan.';
                status.className = 'text-xs mb-2 text-red-500';
            }
        })
        .catch(() => {
            status.textContent = 'Gagal memproses link.';
            status.className = 'text-xs mb-2 text-red-500';
        });
}
document.getElementById('gmaps-url').addEventListener('keydown', function(e) {
    if (e.key === 'Enter') { e.preventDefault(); parseGmapsUrl(); }
});
</script>
@endpush
@endsection
