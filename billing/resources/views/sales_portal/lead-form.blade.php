@extends('layouts.staff-portal', ['portal' => 'sales'])
@php $isEdit = $lead->exists; @endphp
@section('title', $isEdit ? 'Edit Lead' : 'Tambah Lead')
@section('header', $isEdit ? 'Edit Lead' : 'Tambah Lead Baru')

@push('styles')
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"/>
<style>
    /* Peta dibuat "rata dengan halaman": stacking context rendah agar tidak
       menutupi dropdown (mis. Paket Diminati) yang muncul di atasnya. */
    #map { position: relative; z-index: 0; }
    .leaflet-pane, .leaflet-top, .leaflet-bottom { z-index: 1; }
</style>
@endpush

@section('content')
@php
    $leadLat = $leadLng = null;
    if ($lead->maps_pin && str_contains($lead->maps_pin, ',')) {
        [$leadLat, $leadLng] = array_map('trim', explode(',', $lead->maps_pin, 2));
        if (!is_numeric($leadLat) || !is_numeric($leadLng)) { $leadLat = $leadLng = null; }
    }
@endphp
<div class="mb-3">
    <a href="{{ route('salesportal.leads.index') }}"
       class="inline-flex items-center gap-1 px-3 py-1.5 text-xs font-medium rounded-lg bg-gray-100 text-gray-700 border border-gray-200 hover:bg-gray-200">
        <i class="fas fa-arrow-left"></i> Kembali
    </a>
</div>

@if(session('error'))
<div class="mb-4 bg-red-50 border border-red-200 text-red-700 text-sm px-4 py-3 rounded-xl flex items-center gap-2">
    <i class="fas fa-circle-exclamation"></i> {{ session('error') }}
</div>
@endif

@include('sales_portal.partials.dup-modal')

<form method="POST" enctype="multipart/form-data"
      action="{{ $isEdit ? route('salesportal.leads.update', $lead) : route('salesportal.leads.store') }}"
      x-data="{ leadType: '{{ old('lead_type', $lead->lead_type ?: 'home') }}' }"
      class="bg-white rounded-xl border border-slate-200 p-5 max-w-2xl space-y-4">
    @csrf
    @if($isEdit) @method('PUT') @endif

    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Nama <span class="text-red-500">*</span></label>
            <input type="text" name="name" value="{{ old('name', $lead->name) }}" required maxlength="150"
                   class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            @error('name')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">WhatsApp <span class="text-red-500">*</span></label>
            <input type="text" name="whatsapp" value="{{ old('whatsapp', $lead->whatsapp) }}" required maxlength="30"
                   placeholder="0812xxxxxxxx"
                   class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            @error('whatsapp')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Email</label>
            <input type="email" name="email" value="{{ old('email', $lead->email) }}" maxlength="150"
                   class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            @error('email')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">NIK</label>
            <input type="text" name="nik" value="{{ old('nik', $lead->nik) }}" maxlength="30" inputmode="numeric"
                   class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-500">
            @error('nik')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
        </div>
    </div>

    <div>
        <label class="block text-sm font-medium text-gray-700 mb-1">Alamat</label>
        <textarea name="address" rows="2" maxlength="500"
                  class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">{{ old('address', $lead->address) }}</textarea>
        @error('address')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
    </div>

    {{-- Langganan existing --}}
    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Internet Existing</label>
            <input type="text" name="existing_isp" value="{{ old('existing_isp', $lead->existing_isp) }}" maxlength="150"
                   placeholder="mis. IndiHome / MyRepublic / belum ada"
                   class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            @error('existing_isp')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Nominal Langganan Existing</label>
            <div class="relative">
                <span class="absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-sm">Rp</span>
                <input type="number" name="existing_fee" value="{{ old('existing_fee', $lead->existing_fee) }}" min="0" step="1000"
                       placeholder="0"
                       class="w-full pl-9 pr-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>
            @error('existing_fee')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
        </div>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Tipe Layanan <span class="text-red-500">*</span></label>
            <select name="lead_type" x-model="leadType" data-no-search
                    class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white">
                <option value="home">Home (Rumahan)</option>
                <option value="dedicated">Dedicated</option>
            </select>
        </div>
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Status Lead</label>
            <select name="status" data-no-search class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white">
                @foreach(['baru' => 'Baru', 'dihubungi' => 'Sudah Dihubungi', 'tertarik' => 'Tertarik', 'batal' => 'Batal'] as $val => $lbl)
                <option value="{{ $val }}" @selected(old('status', $lead->status ?: 'baru') === $val)>{{ $lbl }}</option>
                @endforeach
            </select>
        </div>

        {{-- Home → paket internet --}}
        <div x-show="leadType === 'home'" class="md:col-span-2">
            <label class="block text-sm font-medium text-gray-700 mb-1">Paket Internet</label>
            <select name="package_id" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white">
                <option value="">— Belum ditentukan —</option>
                @foreach ($packages as $p)
                <option value="{{ $p->id }}" @selected(old('package_id', $lead->package_id) == $p->id)>
                    {{ $p->name }} · Rp {{ number_format($p->price, 0, ',', '.') }}/bln
                </option>
                @endforeach
            </select>
            @error('package_id')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
        </div>

        {{-- Dedicated → layanan --}}
        <div x-show="leadType === 'dedicated'" x-cloak class="md:col-span-2">
            <label class="block text-sm font-medium text-gray-700 mb-1">Layanan</label>
            <input type="text" name="service" value="{{ old('service', $lead->service) }}" maxlength="200"
                   placeholder="mis. Dedicated 1:1 100 Mbps, IP publik, dll."
                   class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            @error('service')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
        </div>
    </div>

    {{-- Lokasi peta (klik peta / lokasi saya / paste link Google Maps) --}}
    <div>
        <label class="block text-sm font-medium text-gray-700 mb-1">Lokasi (Pin di Peta)</label>
        <div class="flex gap-2 mb-2">
            <input type="text" id="gmaps-url" placeholder="Tempel link Google Maps di sini…"
                   class="flex-1 px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            <button type="button" onclick="parseGmapsUrl()" class="px-3 py-2 bg-red-600 text-white text-sm rounded-lg hover:bg-red-700 whitespace-nowrap">
                <i class="fab fa-google mr-1"></i> Gunakan
            </button>
        </div>
        <p id="gmaps-status" class="text-xs mb-2 hidden"></p>
        <div class="flex gap-2 mb-2">
            <input type="text" id="search-location" placeholder="Cari nama tempat…"
                   class="flex-1 px-3 py-2 border border-gray-300 rounded-lg text-sm">
            <button type="button" onclick="searchLocation()" class="px-3 py-2 bg-blue-500 text-white text-sm rounded-lg hover:bg-blue-600"><i class="fas fa-search"></i></button>
            <button type="button" onclick="geoLocate()" class="px-3 py-2 bg-white border border-gray-300 text-sm rounded-lg hover:bg-gray-50 flex items-center gap-1"><i class="fas fa-crosshairs text-blue-500"></i> Lokasi Saya</button>
        </div>
        <div id="map" class="w-full rounded-xl border border-gray-200" style="height:240px"></div>
        <div class="grid grid-cols-2 gap-3 mt-2">
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Latitude</label>
                <input type="text" name="latitude" id="latitude" value="{{ old('latitude', $leadLat) }}"
                       oninput="syncMapFromInput()" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono" placeholder="-6.200000">
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Longitude</label>
                <input type="text" name="longitude" id="longitude" value="{{ old('longitude', $leadLng) }}"
                       oninput="syncMapFromInput()" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono" placeholder="106.816666">
            </div>
        </div>
    </div>

    <div>
        <label class="block text-sm font-medium text-gray-700 mb-1">Catatan</label>
        <textarea name="notes" rows="2" maxlength="500"
                  class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm"
                  placeholder="Hasil follow-up, preferensi, dll.">{{ old('notes', $lead->notes) }}</textarea>
        @error('notes')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
    </div>

    {{-- Foto Dokumentasi (opsional, maksimal 5) --}}
    <div>
        <label class="block text-sm font-medium text-gray-700 mb-1">Foto Dokumentasi <span class="text-gray-400 font-normal text-xs">(opsional, maks 5)</span></label>

        @if($isEdit && !empty($lead->photos))
        {{-- Foto tersimpan: klik × untuk hapus (masuk remove_photos[] saat submit) --}}
        <div class="flex flex-wrap gap-2 mb-2" id="lead-existing-photos">
            @foreach($lead->photos as $i => $p)
            <div class="relative w-20 h-20 rounded-lg overflow-hidden border border-gray-200" id="lead-exist-{{ $i }}">
                <img src="{{ \Illuminate\Support\Facades\Storage::url($p) }}" class="w-full h-full object-cover">
                <button type="button" onclick="removeLeadPhoto('{{ $p }}', 'lead-exist-{{ $i }}')"
                        class="absolute top-0.5 right-0.5 w-5 h-5 flex items-center justify-center rounded-full bg-red-600 text-white text-[10px] hover:bg-red-700" title="Hapus foto">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            @endforeach
        </div>
        <div id="lead-remove-photos"></div>
        @endif

        <div class="grid grid-cols-3 sm:grid-cols-5 gap-2">
            @for($i = 0; $i < 5; $i++)
            <div>
                <label class="block w-full h-20 border-2 border-dashed border-gray-300 rounded-lg cursor-pointer hover:border-blue-400 hover:bg-blue-50 transition-colors overflow-hidden relative">
                    <img id="lead-photo-preview-{{ $i }}" class="hidden absolute inset-0 w-full h-full object-cover">
                    <div id="lead-photo-placeholder-{{ $i }}" class="flex flex-col items-center justify-center h-full text-gray-400">
                        <i class="fas fa-camera text-lg"></i>
                        <span class="text-[10px] mt-0.5">Foto {{ $i + 1 }}</span>
                    </div>
                    <input type="file" id="lead-photo-input-{{ $i }}" name="photos[]" accept="image/*" class="hidden"
                           onchange="previewPhoto(this, 'lead-photo-preview-{{ $i }}', 'lead-photo-placeholder-{{ $i }}')">
                </label>
                <button type="button" onclick="pastePhoto('lead-photo-input-{{ $i }}', 'lead-photo-preview-{{ $i }}', 'lead-photo-placeholder-{{ $i }}')"
                        class="mt-1 w-full inline-flex items-center justify-center gap-1 px-1.5 py-0.5 text-[10px] font-medium text-blue-600 bg-blue-50 border border-blue-200 rounded hover:bg-blue-100">
                    <i class="fas fa-paste text-[9px]"></i> Paste
                </button>
            </div>
            @endfor
        </div>
        @error('photos')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
        @error('photos.*')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
        <p class="text-[11px] text-gray-400 mt-1">Bisa upload atau tempel (paste) hasil screenshot. Total maksimal 5 foto.</p>
    </div>

    <div class="flex justify-end gap-2 pt-2 border-t border-gray-100">
        <a href="{{ route('salesportal.leads.index') }}"
           class="px-4 py-2 text-sm text-gray-700 border border-gray-300 rounded-lg hover:bg-gray-50">Batal</a>
        <button type="submit" class="px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-lg hover:bg-blue-700">
            <i class="fas fa-save mr-1"></i> {{ $isEdit ? 'Simpan Perubahan' : 'Simpan Lead' }}
        </button>
    </div>
</form>

@push('scripts')
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
// ── Foto dokumentasi: kompres + preview + paste clipboard ─────────────
async function compressImage(file, maxDim = 1280, quality = 0.82) {
    if (!file.type.startsWith('image/')) return file;
    return new Promise((resolve, reject) => {
        const reader = new FileReader();
        reader.onload = e => {
            const img = new Image();
            img.onload = () => {
                let { width, height } = img;
                if (width > maxDim || height > maxDim) {
                    const ratio = Math.min(maxDim / width, maxDim / height);
                    width = Math.round(width * ratio); height = Math.round(height * ratio);
                }
                const canvas = document.createElement('canvas');
                canvas.width = width; canvas.height = height;
                canvas.getContext('2d').drawImage(img, 0, 0, width, height);
                canvas.toBlob(blob => {
                    if (!blob) { resolve(file); return; }
                    resolve(new File([blob], (file.name || 'foto').replace(/\.\w+$/, '.jpg'), { type: 'image/jpeg', lastModified: Date.now() }));
                }, 'image/jpeg', quality);
            };
            img.onerror = reject; img.src = e.target.result;
        };
        reader.onerror = reject; reader.readAsDataURL(file);
    });
}
async function previewPhoto(input, previewId, placeholderId) {
    let file = input.files?.[0];
    if (!file) return;
    if (file.size > 1.5 * 1024 * 1024) {
        try { const c = await compressImage(file); const dt = new DataTransfer(); dt.items.add(c); input.files = dt.files; file = c; }
        catch (e) { console.warn('Compress gagal:', e); }
    }
    const reader = new FileReader();
    reader.onload = e => {
        const img = document.getElementById(previewId);
        img.src = e.target.result; img.classList.remove('hidden');
        document.getElementById(placeholderId).classList.add('hidden');
    };
    reader.readAsDataURL(file);
}
async function pastePhoto(inputId, previewId, placeholderId) {
    const input = document.getElementById(inputId);
    if (!input) return;
    if (!navigator.clipboard || !navigator.clipboard.read) {
        alert('Browser tidak mendukung paste gambar. Gunakan tombol pilih foto.');
        return;
    }
    try {
        const items = await navigator.clipboard.read();
        for (const item of items) {
            const type = item.types.find(t => t.startsWith('image/'));
            if (!type) continue;
            const blob = await item.getType(type);
            const ext  = (type.split('/')[1] || 'png').replace('jpeg', 'jpg');
            const file = new File([blob], 'paste-' + Date.now() + '.' + ext, { type: blob.type });
            const dt = new DataTransfer(); dt.items.add(file); input.files = dt.files;
            await previewPhoto(input, previewId, placeholderId);
            return;
        }
        alert('Tidak ada gambar di clipboard. Salin/skreenshot gambar dulu, lalu klik Paste.');
    } catch (e) {
        alert('Gagal paste gambar. Pastikan izin akses clipboard diberikan di browser.');
        console.warn('pastePhoto:', e);
    }
}
// Tandai foto tersimpan untuk dihapus saat submit (remove_photos[]).
function removeLeadPhoto(path, elId) {
    const el = document.getElementById(elId);
    if (el) el.remove();
    const box = document.getElementById('lead-remove-photos');
    if (box) {
        const inp = document.createElement('input');
        inp.type = 'hidden'; inp.name = 'remove_photos[]'; inp.value = path;
        box.appendChild(inp);
    }
}

const latInput = document.getElementById('latitude');
const lngInput = document.getElementById('longitude');
const initLat = parseFloat(latInput.value) || null;
const initLng = parseFloat(lngInput.value) || null;
const map = L.map('map').setView(initLat ? [initLat, initLng] : [-2.5, 118.0], initLat ? 15 : 5);
L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { attribution: '© OpenStreetMap' }).addTo(map);
let marker = null;
function setMarker(lat, lng, updateInputs = true) {
    if (marker) marker.setLatLng([lat, lng]);
    else { marker = L.marker([lat, lng], { draggable: true }).addTo(map); marker.on('dragend', e => { const p = e.target.getLatLng(); setMarker(p.lat, p.lng); }); }
    if (updateInputs) { latInput.value = lat.toFixed(7); lngInput.value = lng.toFixed(7); }
}
function syncMapFromInput() {
    const lat = parseFloat(latInput.value), lng = parseFloat(lngInput.value);
    if (!isNaN(lat) && !isNaN(lng) && Math.abs(lat) <= 90 && Math.abs(lng) <= 180) { setMarker(lat, lng, false); map.setView([lat, lng], Math.max(map.getZoom(), 14)); }
}
map.on('click', e => { setMarker(e.latlng.lat, e.latlng.lng); map.setView(e.latlng, map.getZoom()); });
if (initLat) setMarker(initLat, initLng, false);
function geoLocate() {
    if (!navigator.geolocation) return alert('Geolokasi tidak didukung browser ini.');
    navigator.geolocation.getCurrentPosition(pos => { setMarker(pos.coords.latitude, pos.coords.longitude); map.setView([pos.coords.latitude, pos.coords.longitude], 16); }, () => alert('Gagal mendapatkan lokasi.'));
}
function searchLocation() {
    const q = document.getElementById('search-location').value.trim();
    if (!q) return;
    fetch('https://nominatim.openstreetmap.org/search?format=json&q=' + encodeURIComponent(q) + '&limit=1')
        .then(r => r.json()).then(data => { if (!data.length) return alert('Lokasi tidak ditemukan'); const lat = parseFloat(data[0].lat), lng = parseFloat(data[0].lon); setMarker(lat, lng); map.setView([lat, lng], 16); });
}
document.getElementById('search-location').addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); searchLocation(); } });
function parseGmapsUrl() {
    const url = document.getElementById('gmaps-url').value.trim();
    const status = document.getElementById('gmaps-status');
    status.classList.remove('hidden');
    if (!url) { status.textContent = 'Masukkan link Google Maps terlebih dahulu.'; status.className = 'text-xs mb-2 text-red-500'; return; }
    status.className = 'text-xs mb-2 text-gray-500'; status.textContent = 'Memproses…';
    const patterns = [/@(-?\d+\.\d+),(-?\d+\.\d+)/, /[?&]q=(-?\d+\.\d+),(-?\d+\.\d+)/, /[?&]ll=(-?\d+\.\d+),(-?\d+\.\d+)/, /!3d(-?\d+\.\d+)!4d(-?\d+\.\d+)/, /\/search\/(-?\d+\.\d+),\+?(-?\d+\.\d+)/];
    function apply(lat, lng) { latInput.value = lat; lngInput.value = lng; setMarker(lat, lng, false); map.setView([lat, lng], 17); status.textContent = '✓ Koordinat: ' + lat + ', ' + lng; status.className = 'text-xs mb-2 text-green-600'; }
    for (const re of patterns) { const m = url.match(re); if (m) { apply(parseFloat(m[1]), parseFloat(m[2])); return; } }
    status.textContent = 'Mengikuti link pendek…';
    fetch('/util/resolve-gmaps?url=' + encodeURIComponent(url)).then(r => r.json()).then(data => {
        if (data.lat && data.lng) apply(data.lat, data.lng);
        else { status.textContent = data.error || 'Koordinat tidak ditemukan.'; status.className = 'text-xs mb-2 text-red-500'; }
    }).catch(() => { status.textContent = 'Gagal memproses link.'; status.className = 'text-xs mb-2 text-red-500'; });
}
document.getElementById('gmaps-url').addEventListener('keydown', function(e) { if (e.key === 'Enter') { e.preventDefault(); parseGmapsUrl(); } });
</script>
@endpush
@endsection
