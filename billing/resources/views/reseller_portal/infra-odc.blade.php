@extends('layouts.reseller-portal')
@section('title', 'ODC')
@section('header', 'Infrastruktur — ODC')

@push('styles')
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"/>
<style>
#odc-map { height: 220px; width: 100%; border-radius: 0.75rem; }
</style>
@endpush

@section('content')
<div class="space-y-5">

    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Data ODC</h1>
            <p class="text-gray-500 text-sm mt-1">Optical Distribution Cabinet yang melayani pelanggan Anda.</p>
        </div>
        <div class="flex gap-2">
            <a href="{{ route('reseller.infra.map') }}" class="inline-flex items-center gap-2 px-4 py-2 bg-white text-gray-700 text-sm font-medium rounded-xl border border-gray-200 hover:bg-gray-50 transition-colors">
                <i class="fas fa-map-location-dot text-blue-500"></i> Buka Peta
            </a>
            <a href="{{ route('reseller.infra.odp') }}" class="inline-flex items-center gap-2 px-4 py-2 bg-white text-gray-700 text-sm font-medium rounded-xl border border-gray-200 hover:bg-gray-50 transition-colors">
                <i class="fas fa-code-branch text-amber-500"></i> Lihat ODP
            </a>
            <button type="button" onclick="openOdcModal()"
                    class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700 transition-colors">
                <i class="fas fa-plus"></i> Tambah ODC
            </button>
        </div>
    </div>

    @if(session('success'))<div class="bg-green-50 border border-green-200 text-green-700 px-4 py-2.5 rounded-xl text-sm">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="bg-red-50 border border-red-200 text-red-700 px-4 py-2.5 rounded-xl text-sm">{{ session('error') }}</div>@endif

    @if($odcs->isEmpty())
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm flex flex-col items-center justify-center py-16 text-gray-400">
        <i class="fas fa-box-open text-4xl mb-3"></i>
        <p class="text-sm">Belum ada ODC. Klik <strong>Tambah ODC</strong> untuk menambahkan.</p>
    </div>
    @else
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="px-5 py-3 border-b border-gray-100 flex items-center justify-between">
            <p class="text-sm text-gray-500">Total <span class="font-semibold text-gray-800">{{ $odcs->count() }}</span> ODC</p>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 border-b border-gray-100">
                    <tr>
                        <th class="text-left px-5 py-3 font-semibold text-gray-500 text-xs uppercase">Nama ODC</th>
                        <th class="text-left px-5 py-3 font-semibold text-gray-500 text-xs uppercase">Zona</th>
                        <th class="text-left px-5 py-3 font-semibold text-gray-500 text-xs uppercase">Alamat</th>
                        <th class="text-center px-5 py-3 font-semibold text-gray-500 text-xs uppercase">Kapasitas</th>
                        <th class="text-center px-5 py-3 font-semibold text-gray-500 text-xs uppercase">Status</th>
                        <th class="px-5 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach($odcs as $odc)
                    <tr class="hover:bg-gray-50">
                        <td class="px-5 py-3 font-medium text-gray-800">
                            <div class="flex items-center gap-2">
                                <span class="w-7 h-7 rounded-lg bg-blue-100 flex items-center justify-center flex-shrink-0">
                                    <i class="fas fa-box-open text-blue-500 text-xs"></i>
                                </span>
                                {{ $odc->name }}
                            </div>
                        </td>
                        <td class="px-5 py-3 text-gray-600">{{ $odc->zone?->name ?? '—' }}</td>
                        <td class="px-5 py-3 text-gray-500 max-w-xs truncate">{{ $odc->address ?? '—' }}</td>
                        <td class="px-5 py-3 text-center text-gray-700">{{ $odc->capacity ?? '—' }}</td>
                        <td class="px-5 py-3 text-center">
                            @if($odc->is_active)
                            <span class="inline-block px-2 py-0.5 rounded-full text-xs font-semibold bg-emerald-100 text-emerald-700">Aktif</span>
                            @else
                            <span class="inline-block px-2 py-0.5 rounded-full text-xs font-semibold bg-gray-100 text-gray-500">Nonaktif</span>
                            @endif
                        </td>
                        <td class="px-5 py-3 text-right">
                            <div class="flex items-center justify-end gap-1">
                                @if($odc->latitude && $odc->longitude)
                                <a href="https://maps.google.com/?q={{ $odc->latitude }},{{ $odc->longitude }}" target="_blank"
                                   class="inline-flex items-center gap-1 px-2 py-1 text-xs rounded-lg bg-gray-100 text-gray-600 hover:bg-gray-200 transition-colors">
                                    <i class="fas fa-map-pin text-[10px]"></i> Maps
                                </a>
                                @endif
                                <button type="button" onclick="openOdcModal({{ $odc->id }})"
                                        class="inline-flex items-center gap-1 px-2 py-1 text-xs rounded-lg bg-blue-50 text-blue-600 hover:bg-blue-100 transition-colors">
                                    <i class="fas fa-pen text-[10px]"></i> Edit
                                </button>
                                <form method="POST" action="{{ route('reseller.infra.odc.destroy', $odc) }}"
                                      onsubmit="return confirm('Hapus ODC {{ $odc->name }}?')">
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

{{-- Modal Tambah / Edit ODC --}}
<div id="modal-odc" class="hidden fixed inset-0 z-[9999] flex items-start justify-center p-4 bg-black/40 overflow-y-auto"
     onclick="if(event.target===this)closeOdcModal()">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-2xl my-4" onclick="event.stopPropagation()">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100">
            <div class="flex items-center gap-3">
                <span class="w-9 h-9 rounded-xl bg-blue-50 flex items-center justify-center">
                    <i class="fas fa-box-open text-blue-600"></i>
                </span>
                <p id="odc-modal-title" class="text-sm font-semibold text-gray-800">Tambah ODC</p>
            </div>
            <button onclick="closeOdcModal()" class="w-7 h-7 flex items-center justify-center rounded-lg text-gray-400 hover:bg-gray-100 hover:text-gray-600">
                <i class="fas fa-times text-sm"></i>
            </button>
        </div>
        <form id="form-odc" method="POST" action="{{ route('reseller.infra.odc.store') }}" enctype="multipart/form-data">
            @csrf
            <input type="hidden" name="_method" id="odc-method" value="POST">
            <input type="hidden" name="remove_photo" id="odc-remove-photo" value="0">
            <div class="px-6 pt-5 grid grid-cols-2 gap-4">
                <div class="col-span-2">
                    <label class="block text-xs font-semibold text-gray-600 mb-1.5">Nama ODC <span class="text-red-500">*</span></label>
                    <input type="text" name="name" id="odc-name" required placeholder="ODC-A01"
                           class="w-full px-3 py-2.5 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1.5">Zona</label>
                    <select name="zone_id" id="odc-zone" class="w-full px-3 py-2.5 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                        <option value="">— Pilih Zona —</option>
                        @foreach($zones as $z)
                        <option value="{{ $z->id }}">{{ $z->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1.5">Kapasitas (port ODP)</label>
                    <input type="number" name="capacity" id="odc-capacity" min="1" value="8"
                           class="w-full px-3 py-2.5 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div class="col-span-2">
                    <label class="block text-xs font-semibold text-gray-600 mb-1.5">Alamat</label>
                    <input type="text" name="address" id="odc-address" placeholder="Jl. Contoh No. 1"
                           class="w-full px-3 py-2.5 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div class="col-span-2">
                    <label class="block text-xs font-semibold text-gray-600 mb-1.5">Foto ODC</label>
                    <div id="odc-photo-wrap" class="relative w-full border-2 border-dashed border-gray-200 rounded-xl overflow-hidden bg-gray-50 hover:bg-gray-100 transition-colors cursor-pointer" style="min-height:96px"
                         onclick="document.getElementById('odc-photo-input').click()">
                        <img id="odc-photo-preview" src="" alt="" class="hidden w-full object-cover max-h-48 rounded-xl">
                        <div id="odc-photo-placeholder" class="flex flex-col items-center justify-center py-6 gap-2 text-gray-400">
                            <i class="fas fa-camera text-2xl"></i>
                            <span class="text-xs">Klik untuk pilih foto (maks. 4 MB)</span>
                        </div>
                    </div>
                    <input type="file" name="photo" id="odc-photo-input" accept="image/*" class="hidden"
                           onchange="odcPreviewPhoto(this)">
                    <button type="button" id="odc-photo-remove" onclick="odcRemovePhoto()" class="hidden mt-1.5 text-xs text-red-500 hover:text-red-700">
                        <i class="fas fa-trash-alt mr-1"></i> Hapus foto
                    </button>
                </div>
                <div class="col-span-2 flex items-center gap-2">
                    <input type="checkbox" name="is_active" id="odc-is-active" value="1" checked class="w-4 h-4 text-blue-600 rounded border-gray-300">
                    <label for="odc-is-active" class="text-sm text-gray-600">ODC Aktif</label>
                </div>
                <div class="col-span-2">
                    <label class="block text-xs font-semibold text-gray-600 mb-1.5">Catatan</label>
                    <input type="text" name="notes" id="odc-notes" placeholder="Opsional"
                           class="w-full px-3 py-2.5 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
            </div>

            {{-- Lokasi --}}
            <div class="px-6 pt-4 pb-1">
                <p class="text-xs font-semibold text-gray-600 mb-2"><i class="fas fa-map-marker-alt text-blue-500 mr-1"></i> Lokasi ODC</p>

                {{-- Mode toggle --}}
                <div class="flex rounded-lg border border-gray-200 overflow-hidden mb-3 w-fit text-xs">
                    <button type="button" id="odc-btn-search" onclick="odcSetMode('search')"
                            class="px-3 py-1.5 font-medium transition-colors bg-blue-600 text-white">
                        <i class="fas fa-search mr-1"></i> Cari Alamat
                    </button>
                    <button type="button" id="odc-btn-gmaps" onclick="odcSetMode('gmaps')"
                            class="px-3 py-1.5 font-medium transition-colors bg-white text-gray-600 hover:bg-gray-50">
                        <i class="fab fa-google mr-1"></i> Link Google Maps
                    </button>
                </div>

                {{-- Panel cari --}}
                <div id="odc-panel-search" class="flex gap-2 mb-3">
                    <input type="text" id="odc-search-input" placeholder="Ketik nama tempat atau alamat…"
                           class="flex-1 px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                    <button type="button" onclick="odcSearchLocation()"
                            class="px-3 py-2 bg-blue-600 text-white text-sm rounded-lg hover:bg-blue-700">
                        <i class="fas fa-search"></i>
                    </button>
                </div>

                {{-- Panel gmaps --}}
                <div id="odc-panel-gmaps" class="hidden mb-3">
                    <div class="flex gap-2">
                        <input type="text" id="odc-gmaps-url" placeholder="Tempel link Google Maps di sini…"
                               class="flex-1 px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                        <button type="button" onclick="odcParseGmaps()"
                                class="px-3 py-2 bg-red-600 text-white text-sm rounded-lg hover:bg-red-700 whitespace-nowrap">
                            <i class="fab fa-google mr-1"></i> Gunakan
                        </button>
                    </div>
                    <p id="odc-gmaps-status" class="text-xs mt-1.5 hidden"></p>
                </div>

                <div id="odc-map" class="w-full border border-gray-200 mb-3"></div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Latitude</label>
                        <input type="text" name="latitude" id="odc-latitude" placeholder="-6.200000"
                               class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-500"
                               oninput="odcLatLngChanged()">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Longitude</label>
                        <input type="text" name="longitude" id="odc-longitude" placeholder="106.816666"
                               class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-500"
                               oninput="odcLatLngChanged()">
                    </div>
                </div>
            </div>

            <div class="flex gap-3 px-6 py-5">
                <button type="button" onclick="closeOdcModal()"
                        class="flex-1 px-4 py-2.5 bg-gray-100 text-gray-700 text-sm font-medium rounded-xl hover:bg-gray-200 transition-colors">
                    Batal
                </button>
                <button type="submit"
                        class="flex-[2] px-4 py-2.5 bg-blue-600 text-white text-sm font-semibold rounded-xl hover:bg-blue-700 transition-colors">
                    <i class="fas fa-save mr-1.5"></i> Simpan
                </button>
            </div>
        </form>
    </div>
</div>
@endsection

@php
$odcsJson = $odcs->keyBy('id')->map(fn($o) => ['id'=>$o->id,'name'=>$o->name,'zone_id'=>$o->zone_id,'capacity'=>$o->capacity,'address'=>$o->address,'latitude'=>$o->latitude,'longitude'=>$o->longitude,'notes'=>$o->notes,'is_active'=>$o->is_active,'photo_url'=>$o->photo_url]);
@endphp
@push('scripts')
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
const ODC_DATA = @json($odcsJson);

let odcMap = null, odcMarker = null;

function initOdcMap(lat, lng) {
    if (!odcMap) {
        odcMap = L.map('odc-map').setView(lat ? [lat, lng] : [-2.5, 118.0], lat ? 16 : 5);
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: '© OpenStreetMap', maxZoom: 19
        }).addTo(odcMap);
        odcMap.on('click', function(e) { odcPlaceMarker(e.latlng.lat, e.latlng.lng); });
    } else {
        odcMap.invalidateSize();
        if (lat) odcMap.setView([lat, lng], 16);
        else odcMap.setView([-2.5, 118.0], 5);
    }
    if (lat) odcPlaceMarker(lat, lng, false);
    else if (odcMarker) { odcMarker.remove(); odcMarker = null; }
}

function odcPlaceMarker(lat, lng, updateInputs = true) {
    if (odcMarker) {
        odcMarker.setLatLng([lat, lng]);
    } else {
        odcMarker = L.marker([lat, lng], { draggable: true,
            icon: L.divIcon({ html:'<div style="width:24px;height:24px;background:#3b82f6;border-radius:50%;border:3px solid #fff;box-shadow:0 2px 6px rgba(0,0,0,.4)"></div>', iconSize:[24,24], iconAnchor:[12,12], className:'' })
        }).addTo(odcMap);
        odcMarker.on('dragend', function(e) {
            const p = e.target.getLatLng();
            document.getElementById('odc-latitude').value  = p.lat.toFixed(7);
            document.getElementById('odc-longitude').value = p.lng.toFixed(7);
        });
    }
    if (updateInputs) {
        document.getElementById('odc-latitude').value  = lat.toFixed(7);
        document.getElementById('odc-longitude').value = lng.toFixed(7);
        odcMap.setView([lat, lng], odcMap.getZoom() < 14 ? 16 : odcMap.getZoom());
    }
}

function odcLatLngChanged() {
    const lat = parseFloat(document.getElementById('odc-latitude').value);
    const lng = parseFloat(document.getElementById('odc-longitude').value);
    if (!isNaN(lat) && !isNaN(lng)) odcPlaceMarker(lat, lng, false);
}

function odcSetMode(mode) {
    const ps = document.getElementById('odc-panel-search');
    const pg = document.getElementById('odc-panel-gmaps');
    const bs = document.getElementById('odc-btn-search');
    const bg = document.getElementById('odc-btn-gmaps');
    if (mode === 'search') {
        ps.classList.remove('hidden'); pg.classList.add('hidden');
        bs.className = 'px-3 py-1.5 font-medium transition-colors bg-blue-600 text-white';
        bg.className = 'px-3 py-1.5 font-medium transition-colors bg-white text-gray-600 hover:bg-gray-50';
    } else {
        ps.classList.add('hidden'); pg.classList.remove('hidden');
        bg.className = 'px-3 py-1.5 font-medium transition-colors bg-red-600 text-white';
        bs.className = 'px-3 py-1.5 font-medium transition-colors bg-white text-gray-600 hover:bg-gray-50';
    }
}

function odcSearchLocation() {
    const q = document.getElementById('odc-search-input').value.trim();
    if (!q) return;
    fetch(`https://nominatim.openstreetmap.org/search?format=json&q=${encodeURIComponent(q)}&limit=1`)
        .then(r => r.json()).then(data => {
            if (!data.length) { alert('Lokasi tidak ditemukan'); return; }
            odcPlaceMarker(parseFloat(data[0].lat), parseFloat(data[0].lon));
        });
}

function odcParseGmaps() {
    const url    = document.getElementById('odc-gmaps-url').value.trim();
    const status = document.getElementById('odc-gmaps-status');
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
        if (m) { odcPlaceMarker(parseFloat(m[1]), parseFloat(m[2])); status.textContent = `✓ Koordinat: ${parseFloat(m[1]).toFixed(6)}, ${parseFloat(m[2]).toFixed(6)}`; status.className = 'text-xs mt-1.5 text-green-600'; return; }
    }
    status.textContent = 'Mengikuti link pendek…';
    fetch('/util/resolve-gmaps?url=' + encodeURIComponent(url))
        .then(r => r.json()).then(data => {
            if (data.lat && data.lng) {
                odcPlaceMarker(data.lat, data.lng);
                status.textContent = `✓ Koordinat: ${parseFloat(data.lat).toFixed(6)}, ${parseFloat(data.lng).toFixed(6)}`;
                status.className = 'text-xs mt-1.5 text-green-600';
            } else {
                status.textContent = data.error || 'Koordinat tidak ditemukan.';
                status.className = 'text-xs mt-1.5 text-red-500';
            }
        }).catch(() => { status.textContent = 'Gagal memproses link.'; status.className = 'text-xs mt-1.5 text-red-500'; });
}

document.getElementById('odc-search-input').addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); odcSearchLocation(); } });
document.getElementById('odc-gmaps-url').addEventListener('keydown',    e => { if (e.key === 'Enter') { e.preventDefault(); odcParseGmaps(); } });

function odcPreviewPhoto(input) {
    const file = input.files[0];
    if (!file) return;
    const reader = new FileReader();
    reader.onload = e => {
        document.getElementById('odc-photo-preview').src = e.target.result;
        document.getElementById('odc-photo-preview').classList.remove('hidden');
        document.getElementById('odc-photo-placeholder').classList.add('hidden');
        document.getElementById('odc-photo-remove').classList.remove('hidden');
        document.getElementById('odc-remove-photo').value = '0';
    };
    reader.readAsDataURL(file);
}

function odcRemovePhoto() {
    document.getElementById('odc-photo-input').value = '';
    document.getElementById('odc-photo-preview').src = '';
    document.getElementById('odc-photo-preview').classList.add('hidden');
    document.getElementById('odc-photo-placeholder').classList.remove('hidden');
    document.getElementById('odc-photo-remove').classList.add('hidden');
    document.getElementById('odc-remove-photo').value = '1';
}

function odcResetPhoto() {
    odcRemovePhoto();
    document.getElementById('odc-remove-photo').value = '0';
}

function openOdcModal(odcId) {
    const odc   = odcId ? (ODC_DATA[odcId] || null) : null;
    const form  = document.getElementById('form-odc');
    const title = document.getElementById('odc-modal-title');

    if (odc) {
        title.textContent = 'Edit ODC';
        form.action = '/reseller/infra/odc/' + odc.id;
        document.getElementById('odc-method').value    = 'PUT';
        document.getElementById('odc-name').value      = odc.name     || '';
        document.getElementById('odc-zone').value      = odc.zone_id  || '';
        document.getElementById('odc-capacity').value  = odc.capacity || 8;
        document.getElementById('odc-address').value   = odc.address  || '';
        document.getElementById('odc-latitude').value  = odc.latitude || '';
        document.getElementById('odc-longitude').value = odc.longitude || '';
        document.getElementById('odc-notes').value     = odc.notes    || '';
        document.getElementById('odc-is-active').checked = !!odc.is_active;
        if (odc.photo_url) {
            document.getElementById('odc-photo-preview').src = odc.photo_url;
            document.getElementById('odc-photo-preview').classList.remove('hidden');
            document.getElementById('odc-photo-placeholder').classList.add('hidden');
            document.getElementById('odc-photo-remove').classList.remove('hidden');
        } else {
            odcResetPhoto();
        }
    } else {
        title.textContent = 'Tambah ODC';
        form.action = '{{ route('reseller.infra.odc.store') }}';
        document.getElementById('odc-method').value    = 'POST';
        document.getElementById('odc-name').value      = '';
        document.getElementById('odc-zone').value      = '';
        document.getElementById('odc-capacity').value  = 8;
        document.getElementById('odc-address').value   = '';
        document.getElementById('odc-latitude').value  = '';
        document.getElementById('odc-longitude').value = '';
        document.getElementById('odc-notes').value     = '';
        document.getElementById('odc-is-active').checked = true;
        odcResetPhoto();
    }

    document.getElementById('modal-odc').classList.remove('hidden');
    document.getElementById('odc-gmaps-status').classList.add('hidden');

    const lat = odc && odc.latitude  ? parseFloat(odc.latitude)  : null;
    const lng = odc && odc.longitude ? parseFloat(odc.longitude) : null;
    setTimeout(() => initOdcMap(lat, lng), 80);
}

function closeOdcModal() { document.getElementById('modal-odc').classList.add('hidden'); }
document.addEventListener('keydown', e => { if (e.key === 'Escape') closeOdcModal(); });
</script>
@endpush
