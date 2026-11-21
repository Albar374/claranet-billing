@extends('layouts.app')
@section('title', 'Buat Tiket Relokasi')
@section('breadcrumb')
<a href="{{ route('relocation-tickets.index') }}" class="text-blue-600 hover:underline">Tiket Relokasi</a>
<span class="mx-2 text-gray-400">/</span>
<span class="text-gray-600">Buat Tiket</span>
@endsection


@section('content')
<div class="max-w-4xl mx-auto space-y-5">

    <div>
        <h1 class="text-2xl font-bold text-gray-800">Buat Tiket Relokasi</h1>
        <p class="text-gray-500 text-sm mt-1">Buat tiket perpindahan lokasi pelanggan</p>
    </div>

    @if($errors->any())
    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-sm">
        <ul class="list-disc list-inside space-y-1">
            @foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach
        </ul>
    </div>
    @endif

    <form method="POST" action="{{ route('relocation-tickets.store') }}" enctype="multipart/form-data" class="space-y-5">
        @csrf

        {{-- ── Pilih Pelanggan ───────────────────────────────────────── --}}
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5 space-y-4">
            <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide">Pilih Pelanggan</p>

            <input type="hidden" name="customer_id" id="customer_id" value="{{ old('customer_id') }}" required>

            {{-- Searchable customer input --}}
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Pelanggan <span class="text-red-500">*</span></label>
                <div class="cs-dropdown">
                    <div class="flex items-center border border-gray-300 rounded-lg overflow-hidden focus-within:ring-2 focus-within:ring-purple-500">
                        <i class="fas fa-search text-gray-400 text-xs px-3"></i>
                        <input type="text" id="cs-input" autocomplete="off"
                               placeholder="Ketik nama / ID pelanggan..."
                               class="flex-1 py-2 pr-3 text-sm focus:outline-none">
                        <span id="cs-clear" class="hidden px-3 cursor-pointer text-gray-400 hover:text-gray-600" onclick="clearCustomer()">
                            <i class="fas fa-times text-xs"></i>
                        </span>
                    </div>
                    <div id="cs-results" class="cs-results hidden"></div>
                </div>
                {{-- Selected customer display --}}
                <div id="cs-selected" class="hidden mt-2 flex items-center gap-2 bg-purple-50 border border-purple-200 rounded-lg px-3 py-2">
                    <i class="fas fa-user-circle text-purple-400"></i>
                    <div class="flex-1 min-w-0">
                        <p class="text-sm font-medium text-gray-800" id="cs-name"></p>
                        <p class="text-xs text-gray-500" id="cs-meta"></p>
                    </div>
                </div>
            </div>

            {{-- Lokasi lama + foto rumah lama (tampil setelah pilih pelanggan) --}}
            <div id="old-location-panel" class="hidden space-y-3">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div class="space-y-2">
                        <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide">Lokasi Saat Ini</p>
                        <div id="map-old" style="height:180px;" class="rounded-lg border border-gray-200 overflow-hidden"></div>
                        <p class="text-xs text-gray-600"><i class="fas fa-map-marker-alt text-red-400 mr-1"></i><span id="old-address-text">—</span></p>
                        <p class="text-xs text-gray-500 font-mono" id="old-coords-text"></p>
                        {{-- Perbarui koordinat lokasi saat ini via link Google Maps (mis. koordinat lama kosong/salah) --}}
                        <div class="flex gap-2 pt-1">
                            <input type="text" id="old_gmaps_url" placeholder="Tempel link Google Maps untuk set/perbarui lokasi..."
                                   class="flex-1 min-w-0 px-3 py-1.5 border border-gray-300 rounded-lg text-xs focus:outline-none focus:ring-2 focus:ring-red-400">
                            <button type="button" onclick="parseOldGmaps()"
                                    class="shrink-0 px-3 py-1.5 bg-red-500 text-white text-xs rounded-lg hover:bg-red-600 whitespace-nowrap"><i class="fab fa-google mr-1"></i> Gunakan</button>
                        </div>
                        <p id="old-gmaps-msg" class="text-xs text-gray-400 hidden"></p>
                        <input type="hidden" name="old_latitude"  id="old_lat" value="{{ old('old_latitude') }}">
                        <input type="hidden" name="old_longitude" id="old_lng" value="{{ old('old_longitude') }}">
                    </div>
                    <div class="space-y-2">
                        <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide">Foto Rumah Saat Ini</p>
                        <div id="old-house-photo-wrap" class="hidden rounded-lg border border-gray-200 overflow-hidden bg-gray-50 flex items-center justify-center" style="min-height:180px;">
                            <img id="old-house-photo" src="" alt="Foto Rumah Lama"
                                 class="w-full h-full object-cover" style="max-height:220px;">
                        </div>
                        <div id="old-house-photo-empty" class="rounded-lg border border-dashed border-gray-200 bg-gray-50 flex flex-col items-center justify-center text-gray-400" style="min-height:180px;">
                            <i class="fas fa-image text-2xl mb-2"></i>
                            <p class="text-xs">Belum ada foto rumah</p>
                        </div>
                        <a id="old-house-photo-link" href="#" target="_blank"
                           class="hidden text-xs text-blue-500 hover:underline inline-flex items-center gap-1">
                            <i class="fas fa-arrow-up-right-from-square"></i> Buka foto
                        </a>
                    </div>
                </div>
            </div>
        </div>

        {{-- ── Lokasi Baru ──────────────────────────────────────────── --}}
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5 space-y-4">
            <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide">Lokasi Baru</p>

            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Alamat Baru <span class="text-red-500">*</span></label>
                <textarea name="new_address" id="new_address" rows="2" required
                          class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-purple-500"
                          placeholder="Alamat lengkap lokasi baru">{{ old('new_address') }}</textarea>
            </div>

            {{-- Map mode --}}
            <div class="flex items-center gap-2">
                <button type="button" onclick="setNewMapMode('search')" id="btn-mode-search"
                        class="px-3 py-1.5 text-xs rounded-lg font-medium border transition-colors bg-purple-600 text-white border-purple-600">
                    <i class="fas fa-search mr-1"></i> Cari Alamat
                </button>
                <button type="button" onclick="setNewMapMode('gmaps')" id="btn-mode-gmaps"
                        class="px-3 py-1.5 text-xs rounded-lg font-medium border transition-colors bg-white text-gray-600 border-gray-300 hover:border-purple-400">
                    <i class="fas fa-link mr-1"></i> Link Google Maps
                </button>
            </div>

            <div id="new-panel-search">
                <div class="relative">
                    <input type="text" id="new_search_input" placeholder="Ketik alamat lalu Enter..."
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-purple-500 pr-10">
                    <button type="button" onclick="searchNewAddress()"
                            class="absolute right-2 top-1/2 -translate-y-1/2 text-gray-400 hover:text-purple-600">
                        <i class="fas fa-search text-xs"></i>
                    </button>
                </div>
            </div>

            <div id="new-panel-gmaps" class="hidden space-y-2">
                <div class="flex gap-2">
                    <input type="text" id="new_gmaps_url" placeholder="Tempel link Google Maps..."
                           class="flex-1 px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-purple-500">
                    <button type="button" onclick="parseNewGmaps()"
                            class="px-3 py-2 text-xs font-medium rounded-lg bg-purple-600 text-white hover:bg-purple-700">
                        <i class="fas fa-map-pin mr-1"></i> Ambil
                    </button>
                </div>
                <p id="new-gmaps-msg" class="text-xs text-gray-400"></p>
            </div>

            <input type="hidden" name="new_latitude"  id="new_lat"  value="{{ old('new_latitude') }}">
            <input type="hidden" name="new_longitude" id="new_lng"  value="{{ old('new_longitude') }}">
            <div class="rounded-lg border border-gray-200 overflow-hidden">
                <div id="new-map" style="height:240px;"></div>
            </div>
            <div class="flex items-center justify-between">
                <span class="text-xs text-gray-500">
                    Koordinat: <span id="new-coords-display" class="font-mono text-gray-400">Klik peta untuk memilih lokasi</span>
                </span>
                <button type="button" onclick="geoLocateNew()" class="text-xs text-purple-600 hover:text-purple-800">
                    <i class="fas fa-crosshairs mr-1"></i> Lokasi Saya
                </button>
            </div>
        </div>

        {{-- ── Foto Rumah Baru ──────────────────────────────────────── --}}
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5 space-y-3">
            <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide">Foto Rumah Baru</p>
            <input type="file" name="new_house_photo" id="house-photo-input"
                   accept="image/*" class="hidden" onchange="previewHousePhoto(this)">
            <div onclick="document.getElementById('house-photo-input').click()"
                 class="cursor-pointer rounded-lg border-2 border-dashed border-gray-300 hover:border-purple-400 hover:bg-purple-50 transition-colors group">
                {{-- Placeholder --}}
                <div id="house-photo-placeholder" class="flex flex-col items-center justify-center py-8 gap-2">
                    <div class="w-12 h-12 rounded-full bg-gray-100 group-hover:bg-purple-100 flex items-center justify-center transition-colors">
                        <i class="fas fa-house text-gray-400 group-hover:text-purple-500 text-lg transition-colors"></i>
                    </div>
                    <p class="text-sm font-medium text-gray-600 group-hover:text-purple-600">Klik untuk upload foto rumah baru</p>
                    <p class="text-xs text-gray-400">JPG, PNG, WebP · maks. 5MB</p>
                </div>
                {{-- Preview --}}
                <div id="house-photo-preview-wrap" class="hidden relative">
                    <img id="house-photo-preview" src="" alt="Preview"
                         class="w-full rounded-lg object-cover" style="max-height:280px;">
                    <div class="absolute inset-0 flex items-center justify-center bg-black bg-opacity-0 group-hover:bg-opacity-20 transition-all rounded-lg">
                        <span class="hidden group-hover:flex items-center gap-2 text-white text-sm font-medium bg-black bg-opacity-50 px-3 py-1.5 rounded-lg">
                            <i class="fas fa-camera"></i> Ganti Foto
                        </span>
                    </div>
                </div>
            </div>
        </div>

        {{-- ── Penugasan & Catatan ──────────────────────────────────── --}}
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5 space-y-4">
            <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide">Penugasan & Catatan</p>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">

                {{-- Multi-select Teknisi --}}
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Teknisi (bisa lebih dari satu)</label>
                    <div class="relative" id="tech-dropdown-wrap">
                        {{-- chips --}}
                        <div id="tech-chips" class="flex flex-wrap gap-1 mb-1.5 empty:hidden"></div>
                        {{-- dropdown trigger --}}
                        <div onclick="toggleTechDropdown()"
                             class="flex items-center gap-2 px-3 py-2 border border-gray-300 rounded-lg text-sm cursor-pointer hover:border-purple-400 select-none">
                            <i class="fas fa-users text-gray-400 text-xs"></i>
                            <span id="tech-trigger-text" class="text-gray-500 flex-1">— Pilih Teknisi —</span>
                            <i class="fas fa-chevron-down text-gray-400 text-xs"></i>
                        </div>
                        <div id="tech-dropdown"
                             class="hidden absolute z-50 left-0 right-0 top-full mt-1 bg-white border border-gray-200 rounded-lg shadow-lg max-h-48 overflow-y-auto">
                            <div class="p-2">
                                <input type="text" id="tech-search" placeholder="Cari teknisi..."
                                       oninput="filterTechs()"
                                       class="w-full px-2 py-1.5 text-xs border border-gray-200 rounded focus:outline-none focus:ring-1 focus:ring-purple-400"
                                       onclick="event.stopPropagation()">
                            </div>
                            <div id="tech-list" class="pb-1">
                                @foreach($technicians as $tech)
                                <label id="tech-item-{{ $tech->id }}"
                                       class="flex items-center gap-2 px-3 py-2 hover:bg-gray-50 cursor-pointer text-sm">
                                    <input type="checkbox" value="{{ $tech->id }}"
                                           onchange="onTechChange(this, {{ $tech->id }}, '{{ addslashes($tech->name) }}')"
                                           class="tech-cb rounded">
                                    {{ $tech->name }}
                                </label>
                                @endforeach
                            </div>
                        </div>
                    </div>
                    {{-- hidden inputs injected by JS --}}
                    <div id="tech-hidden-inputs"></div>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Catatan</label>
                    <textarea name="notes" rows="3"
                              class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-purple-500"
                              placeholder="Catatan tambahan...">{{ old('notes') }}</textarea>
                </div>
            </div>
        </div>

        {{-- ── Data Teknis Tujuan (opsional) ──────────────────────────────── --}}
        <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5 md:p-6">
            <h3 class="text-base font-semibold text-gray-800 mb-1 flex items-center gap-2">
                <i class="fas fa-sliders text-purple-500"></i> Data Teknis Tujuan <span class="text-xs font-normal text-gray-400">(opsional)</span>
            </h3>
            <p class="text-xs text-gray-400 mb-4">Aktifkan jika pindah lokasi mengubah Zona/ODP/OLT/MikroTik. Detail port/ONT OLT dilengkapi teknisi saat aktivasi.</p>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                {{-- Zona --}}
                <div>
                    <label class="flex items-center gap-2 text-sm font-medium text-gray-700 mb-1.5">
                        <input type="checkbox" name="move_zone" value="1" onchange="toggleTechField('mz', this.checked)" {{ old('move_zone') ? 'checked' : '' }} class="w-4 h-4 rounded border-gray-300 text-purple-600">
                        Pindah Zona
                    </label>
                    <select name="new_zone_id" id="mz-field" {{ old('move_zone') ? '' : 'disabled' }}
                            class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white focus:outline-none focus:ring-2 focus:ring-purple-500 disabled:bg-gray-50 disabled:text-gray-400">
                        <option value="">— Pilih Zona —</option>
                        @foreach($zones as $z)
                        <option value="{{ $z->id }}" {{ old('new_zone_id') == $z->id ? 'selected' : '' }}>{{ $z->name }}</option>
                        @endforeach
                    </select>
                </div>
                {{-- ODP --}}
                <div>
                    <label class="flex items-center gap-2 text-sm font-medium text-gray-700 mb-1.5">
                        <input type="checkbox" name="move_odp" value="1" onchange="toggleTechField('mo', this.checked)" {{ old('move_odp') ? 'checked' : '' }} class="w-4 h-4 rounded border-gray-300 text-purple-600">
                        Pindah ODP
                    </label>
                    <select name="new_odp_id" id="mo-field" {{ old('move_odp') ? '' : 'disabled' }}
                            class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white focus:outline-none focus:ring-2 focus:ring-purple-500 disabled:bg-gray-50 disabled:text-gray-400">
                        <option value="">— Pilih ODP —</option>
                        @foreach($odps as $odp)
                        <option value="{{ $odp->id }}" {{ old('new_odp_id') == $odp->id ? 'selected' : '' }}>{{ $odp->name }}</option>
                        @endforeach
                    </select>
                </div>
                {{-- OLT --}}
                <div>
                    <label class="flex items-center gap-2 text-sm font-medium text-gray-700 mb-1.5">
                        <input type="checkbox" name="move_olt" value="1" onchange="toggleTechField('ml', this.checked)" {{ old('move_olt') ? 'checked' : '' }} class="w-4 h-4 rounded border-gray-300 text-purple-600">
                        Pindah OLT
                    </label>
                    <select name="new_olt_device_id" id="ml-field" {{ old('move_olt') ? '' : 'disabled' }}
                            class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white focus:outline-none focus:ring-2 focus:ring-purple-500 disabled:bg-gray-50 disabled:text-gray-400 mb-2">
                        <option value="">— Pilih OLT —</option>
                        @foreach($oltDevices as $olt)
                        <option value="{{ $olt->id }}" data-type="{{ $olt->device_type }}" {{ old('new_olt_device_id') == $olt->id ? 'selected' : '' }}>{{ $olt->name }}</option>
                        @endforeach
                    </select>
                    <select name="new_olt_category" id="ml-cat" data-no-search {{ old('move_olt') ? '' : 'disabled' }}
                            class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white focus:outline-none focus:ring-2 focus:ring-purple-500 disabled:bg-gray-50 disabled:text-gray-400">
                        <option value="">— Jenis OLT —</option>
                        <option value="gpon" {{ old('new_olt_category') === 'gpon' ? 'selected' : '' }}>GPON</option>
                        <option value="epon" {{ old('new_olt_category') === 'epon' ? 'selected' : '' }}>EPON</option>
                    </select>
                    <p class="text-[11px] text-gray-400 mt-1">Port/ONT & konfigurasi service diisi teknisi saat aktivasi.</p>
                </div>
                {{-- MikroTik --}}
                <div>
                    <label class="flex items-center gap-2 text-sm font-medium text-gray-700 mb-1.5">
                        <input type="checkbox" name="move_mikrotik" value="1" onchange="toggleTechField('mm', this.checked)" {{ old('move_mikrotik') ? 'checked' : '' }} class="w-4 h-4 rounded border-gray-300 text-purple-600">
                        Pindah MikroTik
                    </label>
                    <select name="new_mikrotik_device_id" id="mm-field" {{ old('move_mikrotik') ? '' : 'disabled' }}
                            class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white focus:outline-none focus:ring-2 focus:ring-purple-500 disabled:bg-gray-50 disabled:text-gray-400">
                        <option value="">— Pilih MikroTik —</option>
                        @foreach($mikrotikDevices as $mt)
                        <option value="{{ $mt->id }}" {{ old('new_mikrotik_device_id') == $mt->id ? 'selected' : '' }}>{{ $mt->name }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
        </div>

        <div class="flex items-center gap-3 justify-end">
            <a href="{{ route('relocation-tickets.index') }}"
               class="px-5 py-2.5 text-sm font-medium rounded-xl border border-gray-300 text-gray-700 hover:bg-gray-50">
                Batal
            </a>
            <button type="submit" name="send_notification" value="0"
                    class="px-5 py-2.5 text-sm font-semibold rounded-xl text-white hover:opacity-90"
                    style="background-color:#7c3aed">
                <i class="fas fa-paper-plane mr-2"></i> Buat Tiket
            </button>
            <button type="submit" name="send_notification" value="1"
                    class="px-5 py-2.5 text-sm font-semibold rounded-xl text-white bg-green-600 hover:bg-green-700"
                    title="Buat tiket lalu kirim WhatsApp ke teknisi & pelanggan">
                <i class="fab fa-whatsapp mr-2"></i> Buat &amp; Kirim Notifikasi
            </button>
        </div>
    </form>
</div>

{{-- Enhancer searchable untuk dropdown Data Teknis Tujuan (Zona/ODP/OLT/MikroTik) --}}
@include('partials.searchable-select')
@endsection

@push('scripts')
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"/>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<style>
.cs-dropdown{position:relative}
.cs-results{position:absolute;z-index:9999;left:0;right:0;top:100%;margin-top:2px;background:var(--dm-surface,#fff);border:1px solid var(--dm-stroke,#e5e7eb);border-radius:8px;box-shadow:0 4px 16px rgba(0,0,0,.08);max-height:240px;overflow-y:auto}
.cs-results .cs-item{padding:8px 12px;cursor:pointer;font-size:13px;color:var(--dm-text,#111827)}
.cs-results .cs-item:hover{background:var(--dm-surface-2,#f3f4f6)}
.cs-results .cs-empty{padding:10px 12px;font-size:13px;color:var(--dm-text-soft,#9ca3af)}
.tech-chip{display:inline-flex;align-items:center;gap:4px;background:var(--dm-chip-bg,#ede9fe);color:var(--dm-chip-text,#7c3aed);border-radius:999px;padding:2px 10px 2px 8px;font-size:12px;font-weight:500}
.tech-chip button{background:none;border:none;cursor:pointer;color:var(--dm-chip-text,#7c3aed);opacity:.7;padding:0;line-height:1}
.tech-chip button:hover{opacity:1}
</style>
<script>
// ── Data Teknis Tujuan: enable/disable select (+ dropdown searchable) saat toggle ──
function toggleTechField(prefix, checked) {
    ['-field', '-cat'].forEach(sfx => {
        const el = document.getElementById(prefix + sfx);
        if (!el) return;
        el.disabled = !checked;
        if (!checked) { el.value = ''; }
        // Beritahu enhancer searchable-select (label ikut kosong) & redupkan trigger.
        el.dispatchEvent(new Event('change', { bubbles: true }));
        const wrap = el.closest('.sse');
        if (wrap) {
            const trig = wrap.querySelector('.sse-trigger');
            if (trig) { trig.style.opacity = checked ? '' : '0.5'; trig.style.pointerEvents = checked ? '' : 'none'; }
        }
    });
}
// Set kondisi awal (mengikuti status checkbox) setelah enhancer siap.
window.addEventListener('load', () => requestAnimationFrame(() => {
    const map = { mz: 'move_zone', mo: 'move_odp', ml: 'move_olt', mm: 'move_mikrotik' };
    Object.entries(map).forEach(([p, name]) => {
        const cb = document.querySelector(`input[name="${name}"]`);
        if (cb) toggleTechField(p, cb.checked);
    });
}));

// ── Maps ──────────────────────────────────────────────────────
let oldMap = null, newMap = null, newMarker = null, oldMarker = null;

document.addEventListener('DOMContentLoaded', () => {
    // New map init
    newMap = L.map('new-map').setView([-2.5, 118], 5);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {attribution:'© OSM'}).addTo(newMap);
    newMap.on('click', e => setNewCoords(e.latlng.lat, e.latlng.lng));

    const initLat = document.getElementById('new_lat').value;
    const initLng = document.getElementById('new_lng').value;
    if (initLat && initLng) {
        setNewCoords(parseFloat(initLat), parseFloat(initLng), false);
        newMap.setView([parseFloat(initLat), parseFloat(initLng)], 15);
    }

    document.getElementById('new_search_input').addEventListener('keydown', e => {
        if (e.key === 'Enter') { e.preventDefault(); searchNewAddress(); }
    });

    // Close dropdowns when clicking outside
    document.addEventListener('click', e => {
        if (!e.target.closest('#tech-dropdown-wrap')) closeTechDropdown();
        if (!e.target.closest('.cs-dropdown')) closeCustomerResults();
    });

});

// ── Customer Search ───────────────────────────────────────────
let csDebounce = null;
let selectedCustomerId = null;

document.getElementById('cs-input').addEventListener('input', function () {
    clearTimeout(csDebounce);
    const q = this.value.trim();
    if (q.length < 1) { closeCustomerResults(); return; }
    csDebounce = setTimeout(() => fetchCustomers(q), 280);
});

document.getElementById('cs-input').addEventListener('focus', function () {
    if (this.value.trim().length >= 1) fetchCustomers(this.value.trim());
});

function fetchCustomers(q) {
    fetch(`{{ route('relocation-tickets.customer-search') }}?q=${encodeURIComponent(q)}`, {
        headers: {'X-Requested-With': 'XMLHttpRequest'}
    })
    .then(r => r.json())
    .then(data => renderCustomerResults(data));
}

function renderCustomerResults(data) {
    const box = document.getElementById('cs-results');
    if (!data.length) {
        box.innerHTML = '<div class="cs-empty">Pelanggan tidak ditemukan</div>';
    } else {
        box.innerHTML = data.map(c => {
            const args = [
                c.id,
                `'${esc(c.name)}'`, `'${esc(c.customer_id)}'`, `'${esc(c.whatsapp||'')}'`,
                `'${esc(c.address||'')}'`,
                c.latitude||'null', c.longitude||'null',
                `'${esc(c.photo_house_url||'')}'`
            ].join(',');
            return `<div class="cs-item" onclick="selectCustomer(${args})">
                <span class="font-medium">${c.name}</span>
                <span class="text-gray-400 ml-1">(${c.customer_id})</span>
                ${c.whatsapp ? `<span class="text-gray-400 text-xs ml-1">· ${c.whatsapp}</span>` : ''}
            </div>`;
        }).join('');
    }
    box.classList.remove('hidden');
}

function esc(str) { return String(str).replace(/'/g, "\\'").replace(/\n/g, ' '); }

function closeCustomerResults() {
    document.getElementById('cs-results').classList.add('hidden');
}

function selectCustomer(id, name, custId, wa, address, lat, lng, photoUrl) {
    selectedCustomerId = id;
    document.getElementById('customer_id').value = id;
    document.getElementById('cs-input').value = name + ' (' + custId + ')';
    document.getElementById('cs-clear').classList.remove('hidden');
    closeCustomerResults();

    // Show selected badge
    document.getElementById('cs-name').textContent = name;
    document.getElementById('cs-meta').textContent = custId + (wa ? ' · ' + wa : '');
    document.getElementById('cs-selected').classList.remove('hidden');

    // Show old location + photo
    showOldLocation(address, lat, lng, photoUrl);
}

function clearCustomer() {
    selectedCustomerId = null;
    document.getElementById('customer_id').value = '';
    document.getElementById('cs-input').value = '';
    document.getElementById('cs-clear').classList.add('hidden');
    document.getElementById('cs-selected').classList.add('hidden');
    document.getElementById('old-location-panel').classList.add('hidden');
}

function showOldLocation(address, lat, lng, photoUrl) {
    const panel = document.getElementById('old-location-panel');
    panel.classList.remove('hidden');
    document.getElementById('old-address-text').textContent = address || '—';

    // Simpan koordinat lokasi lama ke hidden field (bisa dioverride via link gmaps).
    document.getElementById('old_lat').value = lat || '';
    document.getElementById('old_lng').value = lng || '';

    if (lat && lng) {
        document.getElementById('old-coords-text').textContent = parseFloat(lat).toFixed(6) + ', ' + parseFloat(lng).toFixed(6);
    } else {
        document.getElementById('old-coords-text').textContent = 'Koordinat belum diset';
    }

    // Init or update old map — use setTimeout to wait for panel to be visible
    setTimeout(() => {
        if (!oldMap) {
            oldMap = L.map('map-old').setView(lat ? [lat, lng] : [-2.5, 118], lat ? 15 : 5);
            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {attribution:'© OSM'}).addTo(oldMap);
            // Klik peta → set lokasi lama manual.
            oldMap.on('click', e => setOldCoords(e.latlng.lat, e.latlng.lng));
        } else {
            oldMap.invalidateSize();
        }
        if (lat && lng) {
            if (oldMarker) oldMap.removeLayer(oldMarker);
            oldMarker = L.marker([parseFloat(lat), parseFloat(lng)]).addTo(oldMap).bindPopup('Lokasi Saat Ini').openPopup();
            oldMap.setView([parseFloat(lat), parseFloat(lng)], 15);
        }
    }, 50);

    // Old house photo
    if (photoUrl) {
        document.getElementById('old-house-photo').src = photoUrl;
        document.getElementById('old-house-photo-wrap').classList.remove('hidden');
        document.getElementById('old-house-photo-empty').classList.add('hidden');
        const link = document.getElementById('old-house-photo-link');
        link.href = photoUrl;
        link.classList.remove('hidden');
    } else {
        document.getElementById('old-house-photo-wrap').classList.add('hidden');
        document.getElementById('old-house-photo-empty').classList.remove('hidden');
        document.getElementById('old-house-photo-link').classList.add('hidden');
    }
}

// ── New map helpers ────────────────────────────────────────────
function setNewCoords(lat, lng, pan = true) {
    document.getElementById('new_lat').value = lat;
    document.getElementById('new_lng').value = lng;
    const disp = document.getElementById('new-coords-display');
    disp.textContent = parseFloat(lat).toFixed(6) + ', ' + parseFloat(lng).toFixed(6);
    disp.className = 'font-mono text-blue-600';
    if (newMarker) newMap.removeLayer(newMarker);
    newMarker = L.marker([lat, lng]).addTo(newMap);
    if (pan) newMap.setView([lat, lng], 15);
}

function setNewMapMode(mode) {
    document.getElementById('new-panel-search').classList.toggle('hidden', mode !== 'search');
    document.getElementById('new-panel-gmaps').classList.toggle('hidden', mode !== 'gmaps');
    const base = 'px-3 py-1.5 text-xs rounded-lg font-medium border transition-colors ';
    document.getElementById('btn-mode-search').className = base + (mode==='search' ? 'bg-purple-600 text-white border-purple-600' : 'bg-white text-gray-600 border-gray-300 hover:border-purple-400');
    document.getElementById('btn-mode-gmaps').className  = base + (mode==='gmaps'  ? 'bg-purple-600 text-white border-purple-600' : 'bg-white text-gray-600 border-gray-300 hover:border-purple-400');
}

function searchNewAddress() {
    const q = document.getElementById('new_search_input').value.trim();
    if (!q) return;
    fetch(`https://nominatim.openstreetmap.org/search?q=${encodeURIComponent(q)}&format=json&limit=1`)
        .then(r => r.json()).then(data => {
            if (!data.length) { alert('Alamat tidak ditemukan'); return; }
            setNewCoords(parseFloat(data[0].lat), parseFloat(data[0].lon));
            document.getElementById('new_address').value = data[0].display_name;
        });
}

function parseNewGmaps() {
    const url = document.getElementById('new_gmaps_url').value.trim();
    const msg = document.getElementById('new-gmaps-msg');
    if (!url) return;
    msg.textContent = 'Memproses...'; msg.className = 'text-xs text-gray-400';
    fetch('{{ route('util.resolve-gmaps') }}?url=' + encodeURIComponent(url))
        .then(r => r.json()).then(d => {
            if (d.lat && d.lng) {
                setNewCoords(d.lat, d.lng);
                msg.textContent = 'Koordinat berhasil diambil';
                msg.className = 'text-xs text-green-600';
            } else {
                msg.textContent = d.error || 'URL tidak valid';
                msg.className = 'text-xs text-red-500';
            }
        }).catch(() => {
            msg.textContent = 'Gagal memproses URL';
            msg.className = 'text-xs text-red-500';
        });
}

function geoLocateNew() {
    if (!navigator.geolocation) return alert('Browser tidak mendukung geolokasi');
    navigator.geolocation.getCurrentPosition(pos => setNewCoords(pos.coords.latitude, pos.coords.longitude));
}

// ── Lokasi Saat Ini: set koordinat (hidden + peta) & extract dari link Google Maps ──
function setOldCoords(lat, lng) {
    lat = parseFloat(lat); lng = parseFloat(lng);
    if (isNaN(lat) || isNaN(lng)) return;
    document.getElementById('old_lat').value = lat.toFixed(7);
    document.getElementById('old_lng').value = lng.toFixed(7);
    document.getElementById('old-coords-text').textContent = lat.toFixed(6) + ', ' + lng.toFixed(6);
    if (oldMap) {
        if (oldMarker) oldMap.removeLayer(oldMarker);
        oldMarker = L.marker([lat, lng]).addTo(oldMap).bindPopup('Lokasi Saat Ini').openPopup();
        oldMap.setView([lat, lng], 16);
        oldMap.invalidateSize();
    }
}

function parseOldGmaps() {
    const url = document.getElementById('old_gmaps_url').value.trim();
    const msg = document.getElementById('old-gmaps-msg');
    msg.classList.remove('hidden');
    if (!url) { msg.textContent = 'Tempel link Google Maps dulu.'; msg.className = 'text-xs text-red-500'; return; }
    // Coba pola koordinat langsung (pin !3d!4d didahulukan, @viewport fallback).
    const patterns = [/!3d(-?\d+\.\d+)!4d(-?\d+\.\d+)/, /[?&]q=(-?\d+\.\d+),(-?\d+\.\d+)/, /[?&]ll=(-?\d+\.\d+),(-?\d+\.\d+)/, /\/search\/(-?\d+\.\d+),\+?(-?\d+\.\d+)/, /@(-?\d+\.\d+),(-?\d+\.\d+)/];
    for (const re of patterns) { const m = url.match(re); if (m) { setOldCoords(m[1], m[2]); msg.textContent = 'Koordinat berhasil diambil.'; msg.className = 'text-xs text-green-600'; return; } }
    msg.textContent = 'Memproses...'; msg.className = 'text-xs text-gray-400';
    fetch('{{ route('util.resolve-gmaps') }}?url=' + encodeURIComponent(url))
        .then(r => r.json()).then(d => {
            if (d.lat && d.lng) {
                setOldCoords(d.lat, d.lng);
                msg.textContent = 'Koordinat berhasil diambil.'; msg.className = 'text-xs text-green-600';
            } else {
                msg.textContent = d.error || 'URL tidak valid'; msg.className = 'text-xs text-red-500';
            }
        }).catch(() => { msg.textContent = 'Gagal memproses URL'; msg.className = 'text-xs text-red-500'; });
}

// ── House photo preview ────────────────────────────────────────
function previewHousePhoto(input) {
    if (!input.files || !input.files[0]) return;
    const reader = new FileReader();
    reader.onload = e => {
        document.getElementById('house-photo-preview').src = e.target.result;
        document.getElementById('house-photo-placeholder').classList.add('hidden');
        document.getElementById('house-photo-preview-wrap').classList.remove('hidden');
    };
    reader.readAsDataURL(input.files[0]);
}

// ── Multi-technician ───────────────────────────────────────────
const selectedTechs = {};

function toggleTechDropdown() {
    const dd = document.getElementById('tech-dropdown');
    dd.classList.toggle('hidden');
    if (!dd.classList.contains('hidden')) document.getElementById('tech-search').focus();
}

function closeTechDropdown() {
    document.getElementById('tech-dropdown').classList.add('hidden');
}

function filterTechs() {
    const q = document.getElementById('tech-search').value.toLowerCase();
    document.querySelectorAll('#tech-list label').forEach(lbl => {
        lbl.style.display = lbl.textContent.toLowerCase().includes(q) ? '' : 'none';
    });
}

function onTechChange(cb, id, name) {
    if (cb.checked) {
        selectedTechs[id] = name;
    } else {
        delete selectedTechs[id];
    }
    renderTechChips();
    renderTechHiddenInputs();
}

function removeTech(id) {
    delete selectedTechs[id];
    const cb = document.querySelector(`#tech-item-${id} input`);
    if (cb) cb.checked = false;
    renderTechChips();
    renderTechHiddenInputs();
}

function renderTechChips() {
    const ids = Object.keys(selectedTechs);
    const chips = document.getElementById('tech-chips');
    chips.innerHTML = ids.map(id => `
        <span class="tech-chip">
            ${selectedTechs[id]}
            <button type="button" onclick="removeTech(${id})"><i class="fas fa-times text-[10px]"></i></button>
        </span>`).join('');
    document.getElementById('tech-trigger-text').textContent = ids.length ? ids.length + ' teknisi dipilih' : '— Pilih Teknisi —';
}

function renderTechHiddenInputs() {
    const wrap = document.getElementById('tech-hidden-inputs');
    wrap.innerHTML = Object.keys(selectedTechs).map(id =>
        `<input type="hidden" name="technician_ids[]" value="${id}">`
    ).join('');
}
</script>
@endpush
