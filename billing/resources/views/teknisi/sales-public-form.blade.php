<!DOCTYPE html>
<html lang="id" class="h-full">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Form Pendaftaran Calon Pelanggan — {{ setting('company_name', config('app.name')) }}</title>
    @php $favicon = setting('company_favicon') ?: setting('company_logo'); @endphp
    @if($favicon)
        @php $faviconUrl = storage_url($favicon); @endphp
        <link rel="icon" href="{{ $faviconUrl }}">
    @else
        <link rel="icon" href="{{ asset('favicon.ico') }}">
    @endif
    @vite(['resources/css/app.css'])
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"/>
</head>
<body class="bg-slate-100 min-h-full font-sans">

<div class="max-w-2xl mx-auto py-8 px-4">
    {{-- Header --}}
    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5 mb-4 flex items-center gap-4">
        @php $logo = setting('company_logo'); @endphp
        @if ($logo)
        <div class="w-14 h-14 rounded-xl overflow-hidden bg-gray-50 shrink-0">
            <img src="{{ storage_url($logo) }}" alt="Logo" class="w-full h-full object-contain">
        </div>
        @else
        <div class="w-14 h-14 rounded-xl bg-blue-100 text-blue-600 flex items-center justify-center shrink-0 text-2xl">
            <i class="fas fa-wifi"></i>
        </div>
        @endif
        <div class="flex-1 min-w-0">
            <h1 class="text-lg font-bold text-gray-800 truncate">{{ setting('company_name', config('app.name')) }}</h1>
            <p class="text-xs text-gray-500 mt-0.5">Form Pendaftaran Calon Pelanggan</p>
        </div>
    </div>

    @if (session('success'))
    <div class="bg-emerald-50 border border-emerald-200 text-emerald-700 px-4 py-3 rounded-xl mb-4 text-sm flex items-start gap-2">
        <i class="fas fa-check-circle mt-0.5"></i>
        <span>{{ session('success') }}</span>
    </div>
    @endif

    @if (session('error'))
    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl mb-4 text-sm flex items-start gap-2">
        <i class="fas fa-circle-exclamation mt-0.5"></i>
        <span>{{ session('error') }}</span>
    </div>
    @endif

    @if ($errors->any())
    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl mb-4 text-sm">
        <p class="font-semibold mb-1"><i class="fas fa-circle-exclamation mr-1"></i>Mohon perbaiki:</p>
        <ul class="list-disc ml-5 text-xs">
            @foreach ($errors->all() as $err)<li>{{ $err }}</li>@endforeach
        </ul>
    </div>
    @endif

    <form method="POST" action="{{ route('public.sales.store', $sales->sales_token) }}" enctype="multipart/form-data"
          class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5 space-y-5">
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
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                           placeholder="Nama sesuai KTP">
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
                        <label class="block text-sm font-medium text-gray-700 mb-1">NIK <span class="text-gray-400 font-normal text-xs">(opsional)</span></label>
                        <input type="text" name="nik" value="{{ old('nik') }}" maxlength="20"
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
                        <input type="file" id="ktp-input" name="id_card_photo" accept="image/*" class="hidden"
                               onchange="previewPhoto(this, 'ktp-preview', 'ktp-placeholder')">
                    </label>
                    <button type="button" onclick="pastePhoto('ktp-input','ktp-preview','ktp-placeholder')"
                            class="mt-1.5 inline-flex items-center gap-1.5 px-2.5 py-1 text-xs font-medium text-blue-600 bg-blue-50 border border-blue-200 rounded-lg hover:bg-blue-100">
                        <i class="fas fa-paste"></i> Paste Gambar
                    </button>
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
                        <input type="file" id="house-input" name="house_photo" accept="image/*" class="hidden"
                               onchange="previewPhoto(this, 'house-preview', 'house-placeholder')">
                    </label>
                    <button type="button" onclick="pastePhoto('house-input','house-preview','house-placeholder')"
                            class="mt-1.5 inline-flex items-center gap-1.5 px-2.5 py-1 text-xs font-medium text-blue-600 bg-blue-50 border border-blue-200 rounded-lg hover:bg-blue-100">
                        <i class="fas fa-paste"></i> Paste Gambar
                    </button>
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
                              class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">{{ old('address') }}</textarea>
                </div>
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
                        <input type="text" id="search-location" placeholder="Cari lokasi (nama tempat)…"
                               class="flex-1 px-3 py-2 border border-gray-300 rounded-lg text-sm">
                        <button type="button" onclick="searchLocation()" class="px-3 py-2 bg-blue-500 text-white text-sm rounded-lg hover:bg-blue-600">
                            <i class="fas fa-search"></i>
                        </button>
                        <button type="button" onclick="geoLocate()" class="px-3 py-2 bg-white border border-gray-300 text-sm rounded-lg hover:bg-gray-50 flex items-center gap-1">
                            <i class="fas fa-crosshairs text-blue-500"></i> Saya
                        </button>
                    </div>
                    <div id="map" class="w-full rounded-xl border border-gray-200" style="height:260px"></div>
                    <div class="grid grid-cols-2 gap-3 mt-2">
                        <input type="text" name="latitude" id="latitude" value="{{ old('latitude') }}" required
                               oninput="syncMapFromInput()" placeholder="Latitude"
                               class="px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono">
                        <input type="text" name="longitude" id="longitude" value="{{ old('longitude') }}" required
                               oninput="syncMapFromInput()" placeholder="Longitude"
                               class="px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono">
                    </div>
                    <p class="text-[11px] text-gray-400 mt-1">Pin lokasi rumah Anda wajib diisi — gunakan tombol di atas.</p>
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
                    <select id="package-select" name="package_id" required class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white">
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
                              class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm">{{ old('notes') }}</textarea>
                </div>
            </div>
        </div>

        <div class="pt-2">
            <button type="submit" class="w-full px-4 py-3 bg-blue-600 text-white text-sm font-semibold rounded-xl hover:bg-blue-700">
                <i class="fas fa-paper-plane mr-1"></i> Kirim Pendaftaran
            </button>
        </div>
    </form>

    <p class="text-center text-xs text-gray-400 mt-4">
        Powered by {{ setting('company_name', config('app.name')) }}
    </p>
</div>

<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
// Kompres foto di client-side sebelum upload supaya tidak hit batas
// upload_max_filesize PHP (biasanya 2MB). HP modern sering hasilkan foto 3-8MB.
async function compressImage(file, maxDim = 1280, quality = 0.82) {
    if (!file.type.startsWith('image/')) return file;
    return new Promise((resolve, reject) => {
        const reader = new FileReader();
        reader.onload = e => {
            const img = new Image();
            img.onload = () => {
                let { width, height } = img;
                // Scale ke maxDim
                if (width > maxDim || height > maxDim) {
                    const ratio = Math.min(maxDim / width, maxDim / height);
                    width  = Math.round(width  * ratio);
                    height = Math.round(height * ratio);
                }
                const canvas = document.createElement('canvas');
                canvas.width = width; canvas.height = height;
                const ctx = canvas.getContext('2d');
                ctx.drawImage(img, 0, 0, width, height);
                canvas.toBlob(blob => {
                    if (!blob) { resolve(file); return; }
                    // Wrap as File supaya backend tetap dapat extension
                    const out = new File([blob], file.name.replace(/\.\w+$/, '.jpg'), {
                        type: 'image/jpeg', lastModified: Date.now()
                    });
                    resolve(out);
                }, 'image/jpeg', quality);
            };
            img.onerror = reject;
            img.src = e.target.result;
        };
        reader.onerror = reject;
        reader.readAsDataURL(file);
    });
}

async function previewPhoto(input, previewId, placeholderId) {
    let file = input.files?.[0];
    if (!file) return;

    // Kalau file > 1.5MB, kompres dulu & replace di input via DataTransfer
    if (file.size > 1.5 * 1024 * 1024) {
        try {
            const compressed = await compressImage(file);
            const dt = new DataTransfer();
            dt.items.add(compressed);
            input.files = dt.files;
            file = compressed;
        } catch (e) {
            console.warn('Compress gagal:', e);
        }
    }

    const reader = new FileReader();
    reader.onload = e => {
        const img = document.getElementById(previewId);
        img.src = e.target.result;
        img.classList.remove('hidden');
        document.getElementById(placeholderId).classList.add('hidden');
    };
    reader.readAsDataURL(file);
}

// Paste gambar dari clipboard → masukkan ke <input type=file> lalu preview.
async function pastePhoto(inputId, previewId, placeholderId) {
    const input = document.getElementById(inputId);
    if (!navigator.clipboard || !navigator.clipboard.read) {
        alert('Browser tidak mendukung paste gambar. Silakan pilih file secara manual.');
        return;
    }
    try {
        const items = await navigator.clipboard.read();
        for (const item of items) {
            const type = item.types.find(t => t.startsWith('image/'));
            if (!type) continue;
            const blob = await item.getType(type);
            const ext  = (type.split('/')[1] || 'png').replace('jpeg', 'jpg');
            const file = new File([blob], 'paste-' + Date.now() + '.' + ext, { type });
            const dt = new DataTransfer();
            dt.items.add(file);
            input.files = dt.files;
            previewPhoto(input, previewId, placeholderId);
            return;
        }
        alert('Tidak ada gambar di clipboard. Salin gambar terlebih dahulu.');
    } catch (e) {
        alert('Gagal membaca clipboard. Pastikan Anda memberi izin akses clipboard.');
    }
}

// Enhancer searchable untuk dropdown Paket (halaman standalone, tanpa partial global).
(function () {
    const sel = document.getElementById('package-select');
    if (!sel) return;
    const esc = s => String(s).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    const cls = sel.className;
    const wrap = document.createElement('div');
    wrap.className = 'relative w-full';
    sel.parentNode.insertBefore(wrap, sel);
    wrap.appendChild(sel);
    sel.style.cssText += ';position:absolute;opacity:0;width:1px;height:1px;pointer-events:none;';
    sel.setAttribute('tabindex', '-1');

    const btn = document.createElement('button');
    btn.type = 'button';
    btn.className = cls + ' w-full flex items-center justify-between gap-2 text-left';
    btn.innerHTML = '<span class="ps-label truncate"></span><i class="fas fa-chevron-down text-gray-400 text-xs flex-shrink-0"></i>';

    const dd = document.createElement('div');
    dd.className = 'hidden absolute z-30 mt-1 left-0 min-w-full bg-white border border-gray-200 rounded-xl shadow-lg overflow-hidden';
    dd.innerHTML = '<div class="p-2 border-b border-gray-100"><input type="text" class="ps-search w-full px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500" placeholder="Cari paket…"></div><div class="ps-list max-h-56 overflow-y-auto"></div>';
    wrap.appendChild(btn); wrap.appendChild(dd);

    const labelEl = btn.querySelector('.ps-label');
    const searchEl = dd.querySelector('.ps-search');
    const listEl = dd.querySelector('.ps-list');

    function syncLabel() {
        const o = sel.options[sel.selectedIndex];
        const ph = !o || o.value === '';
        labelEl.textContent = o ? o.textContent.trim() : '';
        labelEl.className = 'ps-label truncate ' + (ph ? 'text-gray-500' : 'text-gray-800');
    }
    function renderList() {
        const term = (searchEl.value || '').toLowerCase().trim();
        const opts = Array.from(sel.options).filter(o => o.textContent.toLowerCase().includes(term));
        listEl.innerHTML = opts.length ? opts.map(o => {
            const active = String(sel.value) === String(o.value);
            const base = active ? 'bg-blue-50 text-blue-700 font-semibold' : (o.value === '' ? 'text-gray-400 hover:bg-blue-50' : 'text-gray-700 hover:bg-blue-50');
            return '<button type="button" data-v="' + esc(o.value) + '" class="w-full text-left px-4 py-2.5 text-sm ' + base + '">' + esc(o.textContent.trim()) + '</button>';
        }).join('') : '<p class="px-4 py-3 text-sm text-gray-400 italic">Tidak ada data.</p>';
    }
    function openDD() { dd.classList.remove('hidden'); searchEl.value = ''; renderList(); setTimeout(() => searchEl.focus(), 20); }
    function closeDD() { dd.classList.add('hidden'); }
    function pick(v) { sel.value = v; sel.dispatchEvent(new Event('change', { bubbles: true })); syncLabel(); closeDD(); }

    btn.addEventListener('click', e => { e.preventDefault(); dd.classList.contains('hidden') ? openDD() : closeDD(); });
    searchEl.addEventListener('input', renderList);
    searchEl.addEventListener('keydown', e => {
        if (e.key === 'Enter') { e.preventDefault(); const f = listEl.querySelector('button[data-v]'); if (f) pick(f.dataset.v); }
        if (e.key === 'Escape') { closeDD(); btn.focus(); }
    });
    listEl.addEventListener('click', e => { const b = e.target.closest('button[data-v]'); if (b) pick(b.dataset.v); });
    document.addEventListener('click', e => { if (!wrap.contains(e.target)) closeDD(); });
    syncLabel();
})();

const latInput = document.getElementById('latitude');
const lngInput = document.getElementById('longitude');
const initLat = parseFloat(latInput.value) || null;
const initLng = parseFloat(lngInput.value) || null;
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
    const lat = parseFloat(latInput.value), lng = parseFloat(lngInput.value);
    if (!isNaN(lat) && !isNaN(lng)) { setMarker(lat, lng, false); map.setView([lat, lng], Math.max(map.getZoom(), 14)); }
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
            setMarker(lat, lng); map.setView([lat, lng], 16);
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

    // Short URL — resolve server-side (route public, tanpa auth)
    status.textContent = 'Mengikuti link pendek…';
    fetch('/util/resolve-gmaps-public?url=' + encodeURIComponent(url))
        .then(r => r.json())
        .then(data => {
            if (data.lat && data.lng) {
                apply(data.lat, data.lng);
            } else {
                status.textContent = data.error || 'Koordinat tidak ditemukan dalam link tersebut.';
                status.className = 'text-xs mb-2 text-red-500';
            }
        })
        .catch(() => {
            status.textContent = 'Gagal memproses link. Coba salin URL lengkap dari address bar browser.';
            status.className = 'text-xs mb-2 text-red-500';
        });
}
document.getElementById('gmaps-url').addEventListener('keydown', function(e) {
    if (e.key === 'Enter') { e.preventDefault(); parseGmapsUrl(); }
});
</script>
</body>
</html>
