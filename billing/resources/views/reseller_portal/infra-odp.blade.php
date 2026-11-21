@extends('layouts.reseller-portal')
@section('title', 'ODP')
@section('header', 'Infrastruktur — ODP')

@push('styles')
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"/>
<style>
#odp-map { height: 220px; width: 100%; border-radius: 0.75rem; }
</style>
@endpush

@section('content')
<div class="space-y-5">

    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Data ODP</h1>
            <p class="text-gray-500 text-sm mt-1">Optical Distribution Point yang melayani pelanggan Anda.</p>
        </div>
        <div class="flex gap-2">
            <a href="{{ route('reseller.infra.map') }}" class="inline-flex items-center gap-2 px-4 py-2 bg-white text-gray-700 text-sm font-medium rounded-xl border border-gray-200 hover:bg-gray-50 transition-colors">
                <i class="fas fa-map-location-dot text-blue-500"></i> Buka Peta
            </a>
            <a href="{{ route('reseller.infra.odc') }}" class="inline-flex items-center gap-2 px-4 py-2 bg-white text-gray-700 text-sm font-medium rounded-xl border border-gray-200 hover:bg-gray-50 transition-colors">
                <i class="fas fa-box-open text-blue-500"></i> Lihat ODC
            </a>
            <button type="button" onclick="openOdpModal()"
                    class="inline-flex items-center gap-2 px-4 py-2 bg-amber-500 text-white text-sm font-medium rounded-xl hover:bg-amber-600 transition-colors">
                <i class="fas fa-plus"></i> Tambah ODP
            </button>
        </div>
    </div>

    @if(session('success'))<div class="bg-green-50 border border-green-200 text-green-700 px-4 py-2.5 rounded-xl text-sm">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="bg-red-50 border border-red-200 text-red-700 px-4 py-2.5 rounded-xl text-sm">{{ session('error') }}</div>@endif

    {{-- Filter ODC --}}
    @if($odcs->isNotEmpty())
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm px-4 py-3 flex flex-wrap items-center gap-3">
        <div class="flex-1 min-w-48 relative">
            <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-xs"></i>
            <input type="text" id="odp-search" placeholder="Cari nama ODP..."
                   class="w-full pl-8 pr-3 py-2 text-sm border border-gray-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500"
                   oninput="odpFilter()">
        </div>
        <select id="odp-odc-filter" onchange="odpFilter()"
                class="px-3 py-2 text-sm border border-gray-200 rounded-lg focus:outline-none bg-white">
            <option value="">Semua ODC</option>
            @foreach($odcs as $odc)
            <option value="{{ strtolower($odc->name) }}">{{ $odc->name }}</option>
            @endforeach
        </select>
        <span class="text-sm text-gray-500">Tampil: <span id="odp-count" class="font-semibold text-gray-800">{{ $odps->count() }}</span></span>
    </div>
    @endif

    @if($odps->isEmpty())
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm flex flex-col items-center justify-center py-16 text-gray-400">
        <i class="fas fa-code-branch text-4xl mb-3"></i>
        <p class="text-sm">Belum ada ODP. Klik <strong>Tambah ODP</strong> untuk menambahkan.</p>
    </div>
    @else
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="px-5 py-3 border-b border-gray-100">
            <p class="text-sm text-gray-500">Total <span class="font-semibold text-gray-800">{{ $odps->count() }}</span> ODP</p>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm" id="odp-table">
                <thead class="bg-gray-50 border-b border-gray-100">
                    <tr>
                        <th class="text-left px-5 py-3 font-semibold text-gray-500 text-xs uppercase">Nama ODP</th>
                        <th class="text-left px-5 py-3 font-semibold text-gray-500 text-xs uppercase">ODC</th>
                        <th class="text-left px-5 py-3 font-semibold text-gray-500 text-xs uppercase">Zona</th>
                        <th class="text-center px-5 py-3 font-semibold text-gray-500 text-xs uppercase">Kapasitas</th>
                        <th class="text-center px-5 py-3 font-semibold text-gray-500 text-xs uppercase">Pelanggan</th>
                        <th class="text-center px-5 py-3 font-semibold text-gray-500 text-xs uppercase">Status</th>
                        <th class="px-5 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100" id="odp-tbody">
                    @foreach($odps as $odp)
                    @php $pct = $odp->capacity > 0 ? round($odp->customers_count / $odp->capacity * 100) : 0; @endphp
                    <tr class="hover:bg-gray-50 odp-row" data-name="{{ strtolower($odp->name) }}" data-odc="{{ strtolower($odp->odc?->name ?? '') }}">
                        <td class="px-5 py-3 font-medium text-gray-800">
                            <div class="flex items-center gap-2">
                                <span class="w-7 h-7 rounded-lg bg-amber-100 flex items-center justify-center flex-shrink-0">
                                    <i class="fas fa-code-branch text-amber-500 text-xs"></i>
                                </span>
                                {{ $odp->name }}
                            </div>
                        </td>
                        <td class="px-5 py-3 text-gray-600">{{ $odp->odc?->name ?? '—' }}</td>
                        <td class="px-5 py-3 text-gray-500">{{ $odp->zone?->name ?? '—' }}</td>
                        <td class="px-5 py-3 text-center text-gray-700">{{ $odp->capacity ?? '—' }}</td>
                        <td class="px-5 py-3 text-center">
                            <div class="flex flex-col items-center gap-1">
                                <span class="font-semibold {{ $pct >= 100 ? 'text-red-600' : ($pct >= 80 ? 'text-amber-600' : 'text-gray-700') }}">
                                    {{ $odp->customers_count }}
                                </span>
                                @if($odp->capacity)
                                <div class="w-16 h-1.5 bg-gray-100 rounded-full overflow-hidden">
                                    <div class="h-full rounded-full {{ $pct >= 100 ? 'bg-red-500' : ($pct >= 80 ? 'bg-amber-400' : 'bg-emerald-500') }}"
                                         style="width:{{ min($pct, 100) }}%"></div>
                                </div>
                                @endif
                            </div>
                        </td>
                        <td class="px-5 py-3 text-center">
                            @if($odp->is_active)
                            <span class="inline-block px-2 py-0.5 rounded-full text-xs font-semibold bg-emerald-100 text-emerald-700">Aktif</span>
                            @else
                            <span class="inline-block px-2 py-0.5 rounded-full text-xs font-semibold bg-gray-100 text-gray-500">Nonaktif</span>
                            @endif
                        </td>
                        <td class="px-5 py-3 text-right">
                            <div class="flex items-center justify-end gap-1">
                                @if($odp->latitude && $odp->longitude)
                                <a href="https://maps.google.com/?q={{ $odp->latitude }},{{ $odp->longitude }}" target="_blank"
                                   class="inline-flex items-center gap-1 px-2 py-1 text-xs rounded-lg bg-gray-100 text-gray-600 hover:bg-gray-200 transition-colors">
                                    <i class="fas fa-map-pin text-[10px]"></i> Maps
                                </a>
                                @endif
                                <button type="button"
                                        onclick="openOdpModal({{ $odp->id }})"
                                        class="inline-flex items-center gap-1 px-2 py-1 text-xs rounded-lg bg-amber-50 text-amber-600 hover:bg-amber-100 transition-colors">
                                    <i class="fas fa-pen text-[10px]"></i> Edit
                                </button>
                                <form method="POST" action="{{ route('reseller.infra.odp.destroy', $odp) }}"
                                      onsubmit="return confirm('Hapus ODP {{ $odp->name }}?')">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="inline-flex items-center gap-1 px-2 py-1 text-xs rounded-lg bg-red-50 text-red-600 hover:bg-red-100 transition-colors">
                                        <i class="fas fa-trash text-[10px]"></i>
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
    @endif

</div>

{{-- Modal Tambah / Edit ODP --}}
<div id="modal-odp" class="hidden fixed inset-0 z-[9999] flex items-start justify-center p-4 bg-black/40 overflow-y-auto"
     onclick="if(event.target===this)closeOdpModal()">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-2xl my-4" onclick="event.stopPropagation()">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100">
            <div class="flex items-center gap-3">
                <span class="w-9 h-9 rounded-xl bg-amber-50 flex items-center justify-center">
                    <i class="fas fa-code-branch text-amber-500"></i>
                </span>
                <p id="odp-modal-title" class="text-sm font-semibold text-gray-800">Tambah ODP</p>
            </div>
            <button onclick="closeOdpModal()" class="w-7 h-7 flex items-center justify-center rounded-lg text-gray-400 hover:bg-gray-100 hover:text-gray-600">
                <i class="fas fa-times text-sm"></i>
            </button>
        </div>
        <form id="form-odp" method="POST" action="{{ route('reseller.infra.odp.store') }}" enctype="multipart/form-data">
            @csrf
            <input type="hidden" name="_method" id="odp-method" value="POST">
            <input type="hidden" name="remove_photo" id="odp-remove-photo" value="0">
            <div class="px-6 pt-5 grid grid-cols-2 gap-4">
                <div class="col-span-2">
                    <label class="block text-xs font-semibold text-gray-600 mb-1.5">Nama ODP <span class="text-red-500">*</span></label>
                    <input type="text" name="name" id="odp-name" required placeholder="ODP-A01-01"
                           class="w-full px-3 py-2.5 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-amber-400">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1.5">ODC Induk</label>
                    <select name="odc_id" id="odp-odc" class="w-full px-3 py-2.5 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-amber-400 bg-white">
                        <option value="">— Pilih ODC —</option>
                        @foreach($odcs as $odc)
                        <option value="{{ $odc->id }}">{{ $odc->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1.5">Zona</label>
                    <select name="zone_id" id="odp-zone" class="w-full px-3 py-2.5 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-amber-400 bg-white">
                        <option value="">— Pilih Zona —</option>
                        @foreach($zones as $z)
                        <option value="{{ $z->id }}">{{ $z->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1.5">Kapasitas (port)</label>
                    <input type="number" name="capacity" id="odp-capacity" min="1" value="8"
                           class="w-full px-3 py-2.5 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-amber-400">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1.5">Alamat</label>
                    <input type="text" name="address" id="odp-address" placeholder="Jl. Contoh No. 1"
                           class="w-full px-3 py-2.5 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-amber-400">
                </div>
                <div class="col-span-2">
                    <label class="block text-xs font-semibold text-gray-600 mb-1.5">Foto ODP</label>
                    <div id="odp-photo-wrap" class="relative w-full border-2 border-dashed border-gray-200 rounded-xl overflow-hidden bg-gray-50 hover:bg-gray-100 transition-colors cursor-pointer" style="min-height:96px"
                         onclick="document.getElementById('odp-photo-input').click()">
                        <img id="odp-photo-preview" src="" alt="" class="hidden w-full object-cover max-h-48 rounded-xl">
                        <div id="odp-photo-placeholder" class="flex flex-col items-center justify-center py-6 gap-2 text-gray-400">
                            <i class="fas fa-camera text-2xl"></i>
                            <span class="text-xs">Klik untuk pilih foto (maks. 4 MB)</span>
                        </div>
                    </div>
                    <input type="file" name="photo" id="odp-photo-input" accept="image/*" class="hidden"
                           onchange="odpPreviewPhoto(this)">
                    <button type="button" id="odp-photo-remove" onclick="odpRemovePhoto()" class="hidden mt-1.5 text-xs text-red-500 hover:text-red-700">
                        <i class="fas fa-trash-alt mr-1"></i> Hapus foto
                    </button>
                </div>
                <div class="col-span-2 flex items-center gap-2">
                    <input type="checkbox" name="is_active" id="odp-is-active" value="1" checked class="w-4 h-4 text-amber-500 rounded border-gray-300">
                    <label for="odp-is-active" class="text-sm text-gray-600">ODP Aktif</label>
                </div>
                <div class="col-span-2">
                    <label class="block text-xs font-semibold text-gray-600 mb-1.5">Catatan</label>
                    <input type="text" name="notes" id="odp-notes" placeholder="Opsional"
                           class="w-full px-3 py-2.5 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-amber-400">
                </div>
            </div>

            {{-- Lokasi --}}
            <div class="px-6 pt-4 pb-1">
                <p class="text-xs font-semibold text-gray-600 mb-2"><i class="fas fa-map-marker-alt text-amber-500 mr-1"></i> Lokasi ODP</p>

                {{-- Mode toggle --}}
                <div class="flex rounded-lg border border-gray-200 overflow-hidden mb-3 w-fit text-xs">
                    <button type="button" id="odp-btn-search" onclick="odpSetMode('search')"
                            class="px-3 py-1.5 font-medium transition-colors bg-amber-500 text-white">
                        <i class="fas fa-search mr-1"></i> Cari Alamat
                    </button>
                    <button type="button" id="odp-btn-gmaps" onclick="odpSetMode('gmaps')"
                            class="px-3 py-1.5 font-medium transition-colors bg-white text-gray-600 hover:bg-gray-50">
                        <i class="fab fa-google mr-1"></i> Link Google Maps
                    </button>
                </div>

                {{-- Panel cari --}}
                <div id="odp-panel-search" class="flex gap-2 mb-3">
                    <input type="text" id="odp-search-input" placeholder="Ketik nama tempat atau alamat…"
                           class="flex-1 px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-amber-400">
                    <button type="button" onclick="odpSearchLocation()"
                            class="px-3 py-2 bg-amber-500 text-white text-sm rounded-lg hover:bg-amber-600">
                        <i class="fas fa-search"></i>
                    </button>
                </div>

                {{-- Panel gmaps --}}
                <div id="odp-panel-gmaps" class="hidden mb-3">
                    <div class="flex gap-2">
                        <input type="text" id="odp-gmaps-url" placeholder="Tempel link Google Maps di sini…"
                               class="flex-1 px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-amber-400">
                        <button type="button" onclick="odpParseGmaps()"
                                class="px-3 py-2 bg-red-600 text-white text-sm rounded-lg hover:bg-red-700 whitespace-nowrap">
                            <i class="fab fa-google mr-1"></i> Gunakan
                        </button>
                    </div>
                    <p id="odp-gmaps-status" class="text-xs mt-1.5 hidden"></p>
                </div>

                <div id="odp-map" class="w-full border border-gray-200 mb-3"></div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Latitude</label>
                        <input type="text" name="latitude" id="odp-latitude" placeholder="-6.200000"
                               class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-amber-400"
                               oninput="odpLatLngChanged()">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Longitude</label>
                        <input type="text" name="longitude" id="odp-longitude" placeholder="106.816666"
                               class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-amber-400"
                               oninput="odpLatLngChanged()">
                    </div>
                </div>
            </div>

            <div class="flex gap-3 px-6 py-5">
                <button type="button" onclick="closeOdpModal()"
                        class="flex-1 px-4 py-2.5 bg-gray-100 text-gray-700 text-sm font-medium rounded-xl hover:bg-gray-200 transition-colors">
                    Batal
                </button>
                <button type="submit"
                        class="flex-[2] px-4 py-2.5 bg-amber-500 text-white text-sm font-semibold rounded-xl hover:bg-amber-600 transition-colors">
                    <i class="fas fa-save mr-1.5"></i> Simpan
                </button>
            </div>
        </form>
    </div>
</div>
@endsection

@php
$odpsJson = $odps->keyBy('id')->map(fn($o) => ['id'=>$o->id,'name'=>$o->name,'odc_id'=>$o->odc_id,'zone_id'=>$o->zone_id,'capacity'=>$o->capacity,'address'=>$o->address,'latitude'=>$o->latitude,'longitude'=>$o->longitude,'notes'=>$o->notes,'is_active'=>$o->is_active,'photo_url'=>$o->photo_url]);
@endphp
@push('scripts')
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
const ODP_DATA = @json($odpsJson);

let odpMap = null, odpMarker = null;

function initOdpMap(lat, lng) {
    if (!odpMap) {
        odpMap = L.map('odp-map').setView(lat ? [lat, lng] : [-2.5, 118.0], lat ? 16 : 5);
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: '© OpenStreetMap', maxZoom: 19
        }).addTo(odpMap);
        odpMap.on('click', function(e) { odpPlaceMarker(e.latlng.lat, e.latlng.lng); });
    } else {
        odpMap.invalidateSize();
        if (lat) odpMap.setView([lat, lng], 16);
        else odpMap.setView([-2.5, 118.0], 5);
    }
    if (lat) odpPlaceMarker(lat, lng, false);
    else if (odpMarker) { odpMarker.remove(); odpMarker = null; }
}

function odpPlaceMarker(lat, lng, updateInputs = true) {
    if (odpMarker) {
        odpMarker.setLatLng([lat, lng]);
    } else {
        odpMarker = L.marker([lat, lng], { draggable: true,
            icon: L.divIcon({ html:'<div style="width:24px;height:24px;background:#f59e0b;border-radius:50%;border:3px solid #fff;box-shadow:0 2px 6px rgba(0,0,0,.4)"></div>', iconSize:[24,24], iconAnchor:[12,12], className:'' })
        }).addTo(odpMap);
        odpMarker.on('dragend', function(e) {
            const p = e.target.getLatLng();
            document.getElementById('odp-latitude').value  = p.lat.toFixed(7);
            document.getElementById('odp-longitude').value = p.lng.toFixed(7);
        });
    }
    if (updateInputs) {
        document.getElementById('odp-latitude').value  = lat.toFixed(7);
        document.getElementById('odp-longitude').value = lng.toFixed(7);
        odpMap.setView([lat, lng], odpMap.getZoom() < 14 ? 16 : odpMap.getZoom());
    }
}

function odpLatLngChanged() {
    const lat = parseFloat(document.getElementById('odp-latitude').value);
    const lng = parseFloat(document.getElementById('odp-longitude').value);
    if (!isNaN(lat) && !isNaN(lng)) odpPlaceMarker(lat, lng, false);
}

function odpSetMode(mode) {
    const ps = document.getElementById('odp-panel-search');
    const pg = document.getElementById('odp-panel-gmaps');
    const bs = document.getElementById('odp-btn-search');
    const bg = document.getElementById('odp-btn-gmaps');
    if (mode === 'search') {
        ps.classList.remove('hidden'); pg.classList.add('hidden');
        bs.className = 'px-3 py-1.5 font-medium transition-colors bg-amber-500 text-white';
        bg.className = 'px-3 py-1.5 font-medium transition-colors bg-white text-gray-600 hover:bg-gray-50';
    } else {
        ps.classList.add('hidden'); pg.classList.remove('hidden');
        bg.className = 'px-3 py-1.5 font-medium transition-colors bg-red-600 text-white';
        bs.className = 'px-3 py-1.5 font-medium transition-colors bg-white text-gray-600 hover:bg-gray-50';
    }
}

function odpSearchLocation() {
    const q = document.getElementById('odp-search-input').value.trim();
    if (!q) return;
    fetch(`https://nominatim.openstreetmap.org/search?format=json&q=${encodeURIComponent(q)}&limit=1`)
        .then(r => r.json()).then(data => {
            if (!data.length) { alert('Lokasi tidak ditemukan'); return; }
            odpPlaceMarker(parseFloat(data[0].lat), parseFloat(data[0].lon));
        });
}

function odpParseGmaps() {
    const url    = document.getElementById('odp-gmaps-url').value.trim();
    const status = document.getElementById('odp-gmaps-status');
    status.classList.remove('hidden');
    if (!url) { status.textContent = 'Masukkan link Google Maps.'; status.className = 'text-xs mt-1.5 text-red-500'; return; }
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
        if (m) { odpPlaceMarker(parseFloat(m[1]), parseFloat(m[2])); status.textContent = `✓ Koordinat: ${parseFloat(m[1]).toFixed(6)}, ${parseFloat(m[2]).toFixed(6)}`; status.className = 'text-xs mt-1.5 text-green-600'; return; }
    }
    status.textContent = 'Mengikuti link pendek…';
    fetch('/util/resolve-gmaps?url=' + encodeURIComponent(url))
        .then(r => r.json()).then(data => {
            if (data.lat && data.lng) {
                odpPlaceMarker(data.lat, data.lng);
                status.textContent = `✓ Koordinat: ${parseFloat(data.lat).toFixed(6)}, ${parseFloat(data.lng).toFixed(6)}`;
                status.className = 'text-xs mt-1.5 text-green-600';
            } else {
                status.textContent = data.error || 'Koordinat tidak ditemukan.';
                status.className = 'text-xs mt-1.5 text-red-500';
            }
        }).catch(() => { status.textContent = 'Gagal memproses link.'; status.className = 'text-xs mt-1.5 text-red-500'; });
}

document.getElementById('odp-search-input').addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); odpSearchLocation(); } });
document.getElementById('odp-gmaps-url').addEventListener('keydown',    e => { if (e.key === 'Enter') { e.preventDefault(); odpParseGmaps(); } });

function odpPreviewPhoto(input) {
    const file = input.files[0];
    if (!file) return;
    const reader = new FileReader();
    reader.onload = e => {
        document.getElementById('odp-photo-preview').src = e.target.result;
        document.getElementById('odp-photo-preview').classList.remove('hidden');
        document.getElementById('odp-photo-placeholder').classList.add('hidden');
        document.getElementById('odp-photo-remove').classList.remove('hidden');
        document.getElementById('odp-remove-photo').value = '0';
    };
    reader.readAsDataURL(file);
}

function odpRemovePhoto() {
    document.getElementById('odp-photo-input').value = '';
    document.getElementById('odp-photo-preview').src = '';
    document.getElementById('odp-photo-preview').classList.add('hidden');
    document.getElementById('odp-photo-placeholder').classList.remove('hidden');
    document.getElementById('odp-photo-remove').classList.add('hidden');
    document.getElementById('odp-remove-photo').value = '1';
}

function odpResetPhoto() {
    odpRemovePhoto();
    document.getElementById('odp-remove-photo').value = '0';
}

function openOdpModal(odpId) {
    const odp   = odpId ? (ODP_DATA[odpId] || null) : null;
    const form  = document.getElementById('form-odp');
    const title = document.getElementById('odp-modal-title');

    if (odp) {
        title.textContent = 'Edit ODP';
        form.action = '/reseller/infra/odp/' + odp.id;
        document.getElementById('odp-method').value    = 'PUT';
        document.getElementById('odp-name').value      = odp.name     || '';
        document.getElementById('odp-odc').value       = odp.odc_id   || '';
        document.getElementById('odp-zone').value      = odp.zone_id  || '';
        document.getElementById('odp-capacity').value  = odp.capacity || 8;
        document.getElementById('odp-address').value   = odp.address  || '';
        document.getElementById('odp-latitude').value  = odp.latitude || '';
        document.getElementById('odp-longitude').value = odp.longitude || '';
        document.getElementById('odp-notes').value     = odp.notes    || '';
        document.getElementById('odp-is-active').checked = !!odp.is_active;
        if (odp.photo_url) {
            document.getElementById('odp-photo-preview').src = odp.photo_url;
            document.getElementById('odp-photo-preview').classList.remove('hidden');
            document.getElementById('odp-photo-placeholder').classList.add('hidden');
            document.getElementById('odp-photo-remove').classList.remove('hidden');
        } else {
            odpResetPhoto();
        }
    } else {
        title.textContent = 'Tambah ODP';
        form.action = '{{ route('reseller.infra.odp.store') }}';
        document.getElementById('odp-method').value    = 'POST';
        document.getElementById('odp-name').value      = '';
        document.getElementById('odp-odc').value       = '';
        document.getElementById('odp-zone').value      = '';
        document.getElementById('odp-capacity').value  = 8;
        document.getElementById('odp-address').value   = '';
        document.getElementById('odp-latitude').value  = '';
        document.getElementById('odp-longitude').value = '';
        document.getElementById('odp-notes').value     = '';
        document.getElementById('odp-is-active').checked = true;
        odpResetPhoto();
    }

    document.getElementById('modal-odp').classList.remove('hidden');
    document.getElementById('odp-gmaps-status').classList.add('hidden');

    const lat = odp && odp.latitude  ? parseFloat(odp.latitude)  : null;
    const lng = odp && odp.longitude ? parseFloat(odp.longitude) : null;
    setTimeout(() => initOdpMap(lat, lng), 80);
}

function closeOdpModal() { document.getElementById('modal-odp').classList.add('hidden'); }
document.addEventListener('keydown', e => { if (e.key === 'Escape') closeOdpModal(); });

function odpFilter() {
    var search = (document.getElementById('odp-search')?.value || '').toLowerCase();
    var odc    = (document.getElementById('odp-odc-filter')?.value || '').toLowerCase();
    var rows   = document.querySelectorAll('.odp-row');
    var visible = 0;
    rows.forEach(function(row) {
        var name    = row.dataset.name || '';
        var odcName = row.dataset.odc  || '';
        var show = (!search || name.includes(search)) && (!odc || odcName.includes(odc));
        row.style.display = show ? '' : 'none';
        if (show) visible++;
    });
    var cnt = document.getElementById('odp-count');
    if (cnt) cnt.textContent = visible;
}
</script>
@endpush
