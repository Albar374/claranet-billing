@extends('layouts.app')
@section('title', 'Tambah Calon Pelanggan Reseller')

@section('content')
<div class="max-w-4xl mx-auto space-y-5">

    <div class="flex items-center gap-3">
        <a href="{{ route('prospects.index', ['from' => 'kemitraan']) }}"
           class="inline-flex items-center gap-2 px-3 py-1.5 bg-white text-gray-600 text-sm rounded-xl border border-gray-200 hover:bg-gray-50 transition-colors">
            <i class="fas fa-arrow-left text-xs"></i> Kembali
        </a>
        <h2 class="text-lg font-semibold text-gray-800"><i class="fas fa-user-plus text-violet-500 mr-1.5"></i>Calon Pelanggan Reseller</h2>
    </div>

    @if($errors->any())
    <div class="px-4 py-3 bg-red-50 border border-red-200 text-red-700 text-sm rounded-xl">
        <ul class="list-disc list-inside space-y-1">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
    </div>
    @endif

    {{-- Step 1: Pilih Reseller --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-6">
        <h3 class="text-base font-semibold text-gray-800 mb-4 flex items-center gap-2">
            <i class="fas fa-handshake text-violet-500"></i> Pilih Reseller
        </h3>
        <form method="GET" action="{{ route('prospects.create-reseller') }}" class="flex flex-wrap items-end gap-3">
            <div class="flex-1 min-w-[240px]">
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Reseller <span class="text-red-500">*</span></label>
                <select name="reseller_id" onchange="this.form.submit()"
                        class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-violet-500 bg-white">
                    <option value="">— Pilih Reseller —</option>
                    @foreach($resellers as $rs)
                    <option value="{{ $rs->id }}" @selected($reseller && $reseller->id == $rs->id)>{{ $rs->name }}</option>
                    @endforeach
                </select>
            </div>
            <noscript><button class="px-4 py-2.5 bg-violet-600 text-white text-sm rounded-xl">Tampilkan Form</button></noscript>
        </form>
        @if($reseller)
        <p class="text-xs text-gray-500 mt-2"><i class="fas fa-circle-info mr-1"></i>Paket & zona di bawah adalah milik reseller <strong>{{ $reseller->name }}</strong> (termasuk paket official).</p>
        @endif
    </div>

    @if(!$reseller)
    <div class="bg-violet-50 border border-violet-200 text-violet-700 text-sm rounded-xl px-4 py-3">
        <i class="fas fa-arrow-up mr-1"></i> Pilih reseller terlebih dahulu untuk menampilkan form calon pelanggan.
    </div>
    @else

    <form method="POST" action="{{ route('prospects.store-reseller') }}" enctype="multipart/form-data" class="space-y-5">
        @csrf
        <input type="hidden" name="reseller_id" value="{{ $reseller->id }}">

        {{-- Data Pribadi --}}
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-6">
            <h3 class="text-base font-semibold text-gray-800 mb-5 flex items-center gap-2">
                <i class="fas fa-user text-blue-500"></i> Data Pribadi
            </h3>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                <div class="md:col-span-2">
                    <label class="block text-sm font-semibold text-gray-700 mb-1.5">Nama Lengkap <span class="text-red-500">*</span></label>
                    <input type="text" name="name" required maxlength="150" value="{{ old('name') }}"
                           class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                           placeholder="Nama lengkap calon pelanggan">
                </div>
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1.5">No. WhatsApp <span class="text-red-500">*</span></label>
                    <input type="text" name="whatsapp" required maxlength="20" value="{{ old('whatsapp') }}"
                           class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                           placeholder="08xxxxxxxxxx">
                </div>
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1.5">Email <span class="text-gray-400 font-normal text-xs">(opsional)</span></label>
                    <input type="email" name="email" maxlength="100" value="{{ old('email') }}"
                           class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                           placeholder="email@contoh.com">
                </div>
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1.5">No. KTP</label>
                    <input type="text" name="id_card" maxlength="30" value="{{ old('id_card') }}"
                           class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-500"
                           placeholder="16 digit NIK">
                </div>

                {{-- Foto KTP --}}
                <div class="md:col-span-2">
                    <label class="block text-sm font-semibold text-gray-700 mb-1.5">Foto KTP</label>
                    <input type="file" name="id_card_photo" accept="image/*" id="ktp-input" class="hidden" onchange="previewImg('ktp', this)">
                    <div onclick="document.getElementById('ktp-input').click()"
                         class="relative cursor-pointer rounded-xl border-2 border-dashed border-gray-300 hover:border-blue-400 hover:bg-blue-50 transition-colors group flex items-center gap-3 px-4 py-3">
                        <div id="ktp-placeholder" class="flex items-center gap-3">
                            <div class="w-8 h-8 rounded-full bg-gray-100 group-hover:bg-blue-100 flex items-center justify-center flex-shrink-0 transition-colors">
                                <i class="fas fa-id-card text-gray-400 group-hover:text-blue-500 text-sm transition-colors"></i>
                            </div>
                            <div>
                                <p class="text-sm font-medium text-gray-600 group-hover:text-blue-600">Klik untuk upload foto KTP</p>
                                <p class="text-xs text-gray-400">JPG, PNG, WebP &bull; maks. 5MB</p>
                            </div>
                        </div>
                        <div id="ktp-preview-wrap" class="hidden items-center gap-3 w-full">
                            <img id="ktp-preview" src="" alt="Preview KTP" class="h-14 w-auto object-contain rounded-md border border-gray-200 flex-shrink-0">
                            <div class="text-sm text-gray-500 group-hover:text-blue-600 transition-colors"><i class="fas fa-camera mr-1"></i> Klik untuk ganti foto</div>
                        </div>
                    </div>
                </div>

                {{-- Foto Rumah --}}
                <div class="md:col-span-2">
                    <label class="block text-sm font-semibold text-gray-700 mb-1.5">Foto Rumah</label>
                    <input type="file" name="house_photo" accept="image/*" id="house-input" class="hidden" onchange="previewImg('house', this)">
                    <div onclick="document.getElementById('house-input').click()"
                         class="relative cursor-pointer rounded-xl border-2 border-dashed border-gray-300 hover:border-blue-400 hover:bg-blue-50 transition-colors group flex items-center gap-3 px-4 py-3">
                        <div id="house-placeholder" class="flex items-center gap-3">
                            <div class="w-8 h-8 rounded-full bg-gray-100 group-hover:bg-blue-100 flex items-center justify-center flex-shrink-0 transition-colors">
                                <i class="fas fa-house text-gray-400 group-hover:text-blue-500 text-sm transition-colors"></i>
                            </div>
                            <div>
                                <p class="text-sm font-medium text-gray-600 group-hover:text-blue-600">Klik untuk upload foto rumah</p>
                                <p class="text-xs text-gray-400">JPG, PNG, WebP &bull; maks. 5MB</p>
                            </div>
                        </div>
                        <div id="house-preview-wrap" class="hidden items-center gap-3 w-full">
                            <img id="house-preview" src="" alt="Preview Rumah" class="h-14 w-auto object-contain rounded-md border border-gray-200 flex-shrink-0">
                            <div class="text-sm text-gray-500 group-hover:text-blue-600 transition-colors"><i class="fas fa-camera mr-1"></i> Klik untuk ganti foto</div>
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
                          class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 resize-none"
                          placeholder="Alamat lengkap tempat tinggal">{{ old('address') }}</textarea>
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
                            class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                        <option value="">— Pilih Paket —</option>
                        @foreach($packages as $pkg)
                            @php
                                $tag = $pkg->reseller_id ? '[Paket Reseller] ' : '[Official] ';
                                $pkgLabel = $tag . $pkg->name . ' — Rp ' . number_format($pkg->price, 0, ',', '.') . '/bln';
                                if ($pkg->speed_limit) $pkgLabel .= ' · ' . $pkg->speed_limit;
                            @endphp
                            <option value="{{ $pkg->id }}" @selected(old('package_id') == $pkg->id)>{{ $pkgLabel }}</option>
                        @endforeach
                    </select>
                    @if($packages->isEmpty())<p class="text-amber-600 text-xs mt-1">Reseller ini belum punya paket & tak ada paket official aktif.</p>@endif
                </div>
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1.5">Zona <span class="text-red-500">*</span></label>
                    <select name="zone_id" required
                            class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                        <option value="">— Pilih Zona —</option>
                        @foreach($zones as $zone)
                        <option value="{{ $zone->id }}" @selected(old('zone_id') == $zone->id)>{{ $zone->name }}</option>
                        @endforeach
                    </select>
                    @if($zones->isEmpty())<p class="text-amber-600 text-xs mt-1">Reseller ini belum punya zona.</p>@endif
                </div>
                <div class="md:col-span-2">
                    <label class="inline-flex items-center gap-2 cursor-pointer">
                        <input type="hidden" name="tax_enabled" value="0">
                        <input type="checkbox" name="tax_enabled" value="1" {{ old('tax_enabled') ? 'checked' : '' }}
                               class="w-4 h-4 text-blue-600 rounded border-gray-300 focus:ring-blue-500">
                        <span class="text-sm font-medium text-gray-700">Aktifkan PPN <span class="text-xs text-gray-400 font-normal">(aktifkan jika harga paket belum termasuk PPN)</span></span>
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
                      placeholder="Catatan tambahan (opsional)">{{ old('notes') }}</textarea>
        </div>

        {{-- Lokasi Instalasi --}}
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-6">
            <h3 class="text-base font-semibold text-gray-800 mb-4 flex items-center gap-2">
                <i class="fas fa-map-marker-alt text-red-500"></i> Lokasi Instalasi <span class="text-gray-400 font-normal text-xs">(opsional)</span>
            </h3>

            <div class="flex gap-2 mb-3">
                <input type="text" id="search-location" placeholder="Ketik alamat atau nama tempat…"
                       class="flex-1 px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                <button type="button" onclick="searchLocation()" class="px-3 py-2 bg-blue-600 text-white text-sm rounded-lg hover:bg-blue-700"><i class="fas fa-search"></i></button>
            </div>

            <div id="map" class="w-full rounded-xl border border-gray-200 mb-3" style="height:300px"></div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Latitude</label>
                    <input type="text" name="latitude" id="latitude" value="{{ old('latitude') }}"
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-500" placeholder="-6.200000">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Longitude</label>
                    <input type="text" name="longitude" id="longitude" value="{{ old('longitude') }}"
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-500" placeholder="106.816666">
                </div>
            </div>
        </div>

        <div class="flex items-center justify-end gap-3 pb-4">
            <a href="{{ route('prospects.index', ['from' => 'kemitraan']) }}" class="px-6 py-2.5 bg-white text-gray-700 text-sm font-medium rounded-xl border border-gray-200 hover:bg-gray-50 transition-colors">Batal</a>
            <button type="submit" class="inline-flex items-center gap-2 px-6 py-2.5 bg-violet-600 text-white text-sm font-semibold rounded-xl hover:bg-violet-700 transition-colors">
                <i class="fas fa-save"></i> Tambah Calon Pelanggan
            </button>
        </div>
    </form>
    @endif
</div>

@if($reseller)
@push('scripts')
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"/>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
const MAX_FILE_MB = 5;
function previewImg(key, input) {
    const file = input.files[0];
    if (!file) return;
    if (file.size > MAX_FILE_MB * 1024 * 1024) {
        alert('Ukuran file terlalu besar. Maksimum ' + MAX_FILE_MB + ' MB.');
        input.value = ''; return;
    }
    const reader = new FileReader();
    reader.onload = e => {
        document.getElementById(key + '-placeholder').classList.add('hidden');
        const wrap = document.getElementById(key + '-preview-wrap');
        wrap.classList.remove('hidden'); wrap.classList.add('flex');
        document.getElementById(key + '-preview').src = e.target.result;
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
    if (marker) { marker.setLatLng([lat, lng]); }
    else {
        marker = L.marker([lat, lng], { draggable: true }).addTo(map);
        marker.on('dragend', e => { const p = e.target.getLatLng(); setMarker(p.lat, p.lng); });
    }
    if (updateInputs) { latInput.value = lat.toFixed(7); lngInput.value = lng.toFixed(7); }
}
map.on('click', e => { setMarker(e.latlng.lat, e.latlng.lng); map.setView(e.latlng, map.getZoom()); });
if (initLat) setMarker(initLat, initLng, false);

function searchLocation() {
    const q = document.getElementById('search-location').value.trim();
    if (!q) return;
    fetch(`https://nominatim.openstreetmap.org/search?format=json&q=${encodeURIComponent(q)}&limit=1`)
        .then(r => r.json()).then(data => {
            if (!data.length) { alert('Lokasi tidak ditemukan'); return; }
            const lat = parseFloat(data[0].lat), lng = parseFloat(data[0].lon);
            setMarker(lat, lng); map.setView([lat, lng], 16);
        });
}
document.getElementById('search-location').addEventListener('keydown', e => {
    if (e.key === 'Enter') { e.preventDefault(); searchLocation(); }
});
</script>
@endpush
@endif
@endsection
