@extends('layouts.app')
@section('title', 'Data ODC')
@section('breadcrumb')
<span class="text-gray-600">ODC</span>
@endsection

@section('content')
<div class="space-y-5">

    {{-- Header --}}
    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Data ODC</h1>
            <p class="text-gray-500 text-sm mt-1">Optical Distribution Cabinet — titik distribusi utama fiber optik</p>
        </div>
        <div class="flex gap-2">
            <a href="{{ route('network-map.index') }}" class="inline-flex items-center gap-2 px-4 py-2.5 bg-white text-gray-700 text-sm font-medium rounded-xl border border-gray-200 hover:bg-gray-50 transition-colors">
                <i class="fas fa-map-location-dot"></i> Buka Peta Jaringan
            </a>
            @canedit('odcs.index')
            <button onclick="document.getElementById('modal-odc-import').classList.remove('hidden')"
                    class="inline-flex items-center gap-2 px-4 py-2.5 bg-white text-gray-700 text-sm font-medium rounded-xl border border-gray-200 hover:bg-gray-50 transition-colors">
                <i class="fas fa-file-import text-emerald-600"></i> Import KMZ
            </button>
            <button onclick="openOdcAdd()"
                    class="inline-flex items-center gap-2 px-4 py-2.5 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700 transition-colors">
                <i class="fas fa-plus"></i> Tambah ODC
            </button>
            @endcanedit
        </div>
    </div>

    {{-- Modal Import KMZ/KML --}}
    <div id="modal-odc-import" class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-2xl shadow-xl w-full max-w-md">
            <div class="flex items-center justify-between p-5 border-b">
                <h3 class="font-bold text-gray-800">Import ODC dari KMZ/KML</h3>
                <button onclick="document.getElementById('modal-odc-import').classList.add('hidden')" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
            </div>
            <form method="POST" action="{{ route('odcs.import') }}" enctype="multipart/form-data" class="p-5 space-y-4">
                @csrf
                <div class="text-[12px] text-emerald-700 bg-emerald-50 border border-emerald-100 rounded-lg p-3">
                    <i class="fas fa-circle-info mr-1"></i> <strong>Nama & koordinat</strong> tiap ODC diambil otomatis dari placemark file. Setelah import, Anda tinggal mengatur <strong>jumlah port</strong> &amp; <strong>master OLT</strong> per ODC. Placemark yang namanya sudah ada dilewati.
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1.5">File KMZ / KML <span class="text-red-500">*</span></label>
                    <input type="file" name="kml_file" accept=".kmz,.kml,.xml" required
                           class="w-full text-sm border border-gray-300 rounded-xl px-3 py-2 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:bg-blue-50 file:text-blue-700">
                    <p class="text-xs text-gray-400 mt-1">Maks 20 MB. Hanya placemark bertitik (Point) yang diimpor.</p>
                </div>
                <div class="flex justify-end gap-2 pt-1">
                    <button type="button" onclick="document.getElementById('modal-odc-import').classList.add('hidden')"
                            class="px-4 py-2 text-sm border border-gray-300 rounded-xl">Batal</button>
                    <button type="submit" class="px-4 py-2 text-sm bg-emerald-600 text-white rounded-xl hover:bg-emerald-700">
                        <i class="fas fa-file-import mr-1"></i> Import
                    </button>
                </div>
            </form>
        </div>
    </div>

    @if(session('success'))
    <div class="bg-green-50 border border-green-200 text-green-700 px-4 py-3 rounded-xl text-sm">{{ session('success') }}</div>
    @endif
    @if(session('error'))
    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-sm">{{ session('error') }}</div>
    @endif

    {{-- Search & Filter (server-side + pagination) --}}
    <form method="GET" action="{{ route('odcs.index') }}" class="bg-white rounded-xl shadow-sm border border-gray-100 px-4 py-3 flex flex-wrap items-center gap-3">
        <div class="flex-1 min-w-48 relative">
            <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-xs"></i>
            <input type="text" name="search" value="{{ request('search') }}" placeholder="Cari nama ODC atau alamat..."
                   class="w-full pl-8 pr-3 py-2 text-sm border border-gray-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
        </div>
        <select name="status" onchange="this.form.submit()"
                class="px-3 py-2 text-sm border border-gray-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
            <option value="">Semua Status</option>
            <option value="aktif" @selected(request('status')==='aktif')>Aktif</option>
            <option value="nonaktif" @selected(request('status')==='nonaktif')>Nonaktif</option>
        </select>
        <select name="per_page" onchange="this.form.submit()"
                class="px-3 py-2 text-sm border border-gray-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
            @foreach([10,25,50,100] as $n)
            <option value="{{ $n }}" @selected((int)request('per_page',10)===$n)>{{ $n }}/hal</option>
            @endforeach
        </select>
        <button type="submit" class="px-4 py-2 text-sm bg-gray-800 text-white rounded-lg hover:bg-gray-700"><i class="fas fa-search mr-1"></i>Cari</button>
        @if(request('search') || request('status'))
        <a href="{{ route('odcs.index') }}" class="px-3 py-2 text-sm text-gray-500 hover:text-gray-700">Reset</a>
        @endif
        <span class="text-sm text-gray-500 ml-auto">Total: <span class="font-semibold text-gray-800">{{ $odcs->total() }}</span></span>
    </form>

    {{-- Table --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">

        {{-- Bulk toolbar --}}
        <div class="flex items-center justify-between px-4 py-3 border-b border-gray-100 gap-3 flex-wrap">
            <div class="flex items-center gap-3">
                <p class="text-sm text-gray-500">Total <span class="font-semibold text-gray-800">{{ $odcs->total() }}</span> ODC</p>
                @canedit('odcs.index')
                <div id="odc-bulk-bar" class="hidden items-center gap-2">
                    <span class="text-xs text-gray-500 font-medium"><span id="odc-selected-count">0</span> dipilih</span>
                    <select id="odc-bulk-select" class="px-2.5 py-1.5 border border-gray-200 rounded-lg text-xs focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                        <option value="">Pilih Aksi</option>
                        <option value="enable">Aktifkan</option>
                        <option value="disable">Nonaktifkan</option>
                        <option value="delete">Hapus</option>
                    </select>
                    <button id="odc-bulk-apply" type="button"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-gray-800 text-white text-xs font-medium rounded-lg hover:bg-gray-700">
                        Terapkan
                    </button>
                </div>
                @endcanedit
            </div>
        </div>

        <table class="w-full text-sm">
            <thead class="bg-gray-50 border-b border-gray-100">
                <tr>
                    @canedit('odcs.index')
                    <th class="px-4 py-3 w-10">
                        <input type="checkbox" id="odc-check-all" class="w-4 h-4 text-blue-600 rounded border-gray-300">
                    </th>
                    @endcanedit
                    <th class="text-left px-4 py-3 font-semibold text-gray-600">Nama ODC</th>
                    <th class="text-left px-4 py-3 font-semibold text-gray-600">Alamat</th>
                    <th class="text-center px-4 py-3 font-semibold text-gray-600">Kapasitas</th>
                    <th class="text-center px-4 py-3 font-semibold text-gray-600">ODP</th>
                    <th class="text-center px-4 py-3 font-semibold text-gray-600">Koordinat</th>
                    <th class="text-center px-4 py-3 font-semibold text-gray-600">Status</th>
                    <th class="text-left px-4 py-3 font-semibold text-gray-600">Terakhir Diperbarui</th>
                    <th class="text-center px-4 py-3 font-semibold text-gray-600">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-50">
                @forelse($odcs as $odc)
                <tr class="hover:bg-gray-50 transition-colors odc-row" id="row-odc-{{ $odc->id }}"
                    data-name="{{ strtolower($odc->name . ' ' . $odc->address) }}"
                    data-status="{{ $odc->is_active ? 'aktif' : 'nonaktif' }}">
                    @canedit('odcs.index')
                    <td class="px-4 py-3">
                        <input type="checkbox" name="ids[]" value="{{ $odc->id }}" class="odc-row-check w-4 h-4 text-blue-600 rounded border-gray-300">
                    </td>
                    @endcanedit
                    <td class="px-4 py-3 font-semibold text-gray-800">{{ $odc->name }}</td>
                    <td class="px-4 py-3 text-gray-600 max-w-xs truncate">{{ $odc->address ?: '-' }}</td>
                    <td class="px-4 py-3 text-center text-gray-600">{{ $odc->capacity }} port</td>
                    <td class="px-4 py-3 text-center">
                        <span class="font-semibold {{ $odc->odps->count() >= $odc->capacity ? 'text-red-600' : 'text-gray-800' }}">
                            {{ $odc->odps->count() }}
                        </span>
                        <span class="text-gray-400">/ {{ $odc->capacity }}</span>
                    </td>
                    <td class="px-4 py-3 text-center text-xs font-mono text-gray-500">
                        @if($odc->latitude && $odc->longitude)
                        {{ number_format($odc->latitude, 5) }}, {{ number_format($odc->longitude, 5) }}
                        @else
                        <span class="text-gray-300">—</span>
                        @endif
                    </td>
                    <td class="px-4 py-3 text-center">
                        @if($odc->is_active)
                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs bg-green-100 text-green-700"><span class="w-1.5 h-1.5 rounded-full bg-green-500"></span>Aktif</span>
                        @else
                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs bg-gray-100 text-gray-500">Nonaktif</span>
                        @endif
                    </td>
                    <td class="px-4 py-3 text-xs text-gray-500">{{ $odc->updated_at->format('d M Y H:i') }}</td>
                    <td class="px-4 py-3 text-center">
                        <div class="flex items-center justify-center gap-1">
                            <button onclick='openOdcDetail(@json($odc))'
                                    class="p-1.5 text-gray-500 hover:bg-gray-100 rounded-lg transition-colors" title="Detail">
                                <i class="fas fa-eye text-xs"></i>
                            </button>
                            @canedit('odcs.index')
                            <button onclick='openEditOdc(@json($odc))'
                                    class="p-1.5 text-blue-600 hover:bg-blue-50 rounded-lg transition-colors" title="Edit">
                                <i class="fas fa-edit text-xs"></i>
                            </button>
                            <form method="POST" action="{{ route('odcs.destroy', $odc) }}" onsubmit="return confirm('Hapus ODC {{ $odc->name }}?')">
                                @csrf @method('DELETE')
                                <button type="submit" class="p-1.5 text-red-500 hover:bg-red-50 rounded-lg transition-colors" title="Hapus">
                                    <i class="fas fa-trash text-xs"></i>
                                </button>
                            </form>
                            @endcanedit
                        </div>
                    </td>
                </tr>
                @empty
                <tr><td colspan="{{ auth()->user()->canEditMenu('odcs.index') ? 9 : 8 }}" class="px-4 py-10 text-center text-gray-400">Belum ada data ODC</td></tr>
                @endforelse
            </tbody>
        </table>
        @if($odcs->hasPages())
        <div class="px-5 py-4 border-t border-gray-100">{{ $odcs->withQueryString()->links() }}</div>
        @endif
    </div>
</div>

{{-- Modal Detail ODC --}}
<div id="modal-odc-detail" class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4"
     onclick="if(event.target===this) document.getElementById('modal-odc-detail').classList.add('hidden')">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-lg overflow-hidden">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100">
            <h3 id="odc-detail-name" class="font-bold text-gray-800"></h3>
            <button onclick="document.getElementById('modal-odc-detail').classList.add('hidden')" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
        </div>
        <div class="px-6 py-4 space-y-3 text-sm">
            <div id="odc-detail-photo-wrap" class="hidden">
                <img id="odc-detail-photo" src="" alt="Foto ODC" class="w-full max-h-48 object-cover rounded-xl border border-gray-200">
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <p class="text-xs text-gray-400 mb-0.5">Status</p>
                    <p id="odc-detail-status"></p>
                </div>
                <div>
                    <p class="text-xs text-gray-400 mb-0.5">Kapasitas</p>
                    <p id="odc-detail-capacity" class="font-medium text-gray-700"></p>
                </div>
                <div>
                    <p class="text-xs text-gray-400 mb-0.5">Koordinat</p>
                    <p id="odc-detail-coord" class="font-mono text-xs text-gray-600"></p>
                </div>
                <div>
                    <p class="text-xs text-gray-400 mb-0.5">OLT Device</p>
                    <p id="odc-detail-olt" class="text-gray-700"></p>
                </div>
            </div>
            <div>
                <p class="text-xs text-gray-400 mb-0.5">Alamat</p>
                <p id="odc-detail-address" class="text-gray-700"></p>
            </div>
            <div id="odc-detail-notes-wrap" class="hidden">
                <p class="text-xs text-gray-400 mb-0.5">Catatan</p>
                <p id="odc-detail-notes" class="text-gray-700"></p>
            </div>
            <div>
                <p class="text-xs text-gray-400 mb-0.5">Terakhir Diperbarui</p>
                <p id="odc-detail-updated" class="text-gray-600"></p>
            </div>
        </div>
    </div>
</div>

{{-- Modal Tambah --}}
<div id="modal-add" class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-xl flex flex-col" style="max-height:90vh">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100 flex-shrink-0">
            <h3 class="font-bold text-gray-800">Tambah ODC</h3>
            <button onclick="closeOdcModal('add')" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
        </div>
        <form method="POST" action="{{ route('odcs.store') }}" enctype="multipart/form-data" class="flex flex-col flex-1 min-h-0">
            @csrf
            <div class="flex-1 overflow-y-auto px-6 py-4 space-y-4">
                @include('odcs._form', ['resellers' => $resellers])
            </div>
            <div class="flex justify-end gap-2 px-6 py-4 border-t border-gray-100 flex-shrink-0">
                <button type="button" onclick="closeOdcModal('add')"
                        class="px-4 py-2 text-sm text-gray-600 border border-gray-200 rounded-xl hover:bg-gray-50">Batal</button>
                <button type="submit" class="px-4 py-2 text-sm bg-blue-600 text-white rounded-xl hover:bg-blue-700">Simpan</button>
            </div>
        </form>
    </div>
</div>

{{-- Modal Edit --}}
<div id="modal-edit" class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-xl flex flex-col" style="max-height:90vh">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100 flex-shrink-0">
            <h3 class="font-bold text-gray-800">Edit ODC</h3>
            <button onclick="closeOdcModal('edit')" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
        </div>
        <form id="form-edit" method="POST" action="" enctype="multipart/form-data" class="flex flex-col flex-1 min-h-0">
            @csrf @method('PUT')
            <div class="flex-1 overflow-y-auto px-6 py-4 space-y-4">
                @include('odcs._form', ['resellers' => $resellers, 'edit' => true])
            </div>
            <div class="flex items-center justify-between px-6 py-4 border-t border-gray-100 flex-shrink-0">
                <label class="flex items-center gap-2 text-sm text-gray-600 cursor-pointer">
                    <input type="checkbox" name="is_active" id="edit_is_active" value="1" class="rounded">
                    Aktif
                </label>
                <div class="flex gap-2">
                    <button type="button" onclick="closeOdcModal('edit')"
                            class="px-4 py-2 text-sm text-gray-600 border border-gray-200 rounded-xl hover:bg-gray-50">Batal</button>
                    <button type="submit" class="px-4 py-2 text-sm bg-blue-600 text-white rounded-xl hover:bg-blue-700">Perbarui</button>
                </div>
            </div>
        </form>
    </div>
</div>

<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"/>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
// ── Detail modal ──────────────────────────────────────────────────────────────
function openOdcDetail(odc) {
    document.getElementById('odc-detail-name').textContent     = odc.name;
    document.getElementById('odc-detail-capacity').textContent = (odc.odps_count ?? 0) + ' ODP / ' + odc.capacity + ' port';
    document.getElementById('odc-detail-address').textContent  = odc.address || '—';
    document.getElementById('odc-detail-coord').textContent    = (odc.latitude && odc.longitude)
        ? parseFloat(odc.latitude).toFixed(6) + ', ' + parseFloat(odc.longitude).toFixed(6) : '—';
    document.getElementById('odc-detail-olt').textContent = odc.olt_device ? odc.olt_device.name : '—';
    const statusEl = document.getElementById('odc-detail-status');
    statusEl.innerHTML = odc.is_active
        ? '<span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs bg-green-100 text-green-700"><span class="w-1.5 h-1.5 rounded-full bg-green-500"></span>Aktif</span>'
        : '<span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs bg-gray-100 text-gray-500">Nonaktif</span>';
    const notesWrap = document.getElementById('odc-detail-notes-wrap');
    notesWrap.classList.toggle('hidden', !odc.notes);
    document.getElementById('odc-detail-notes').textContent   = odc.notes || '';
    document.getElementById('odc-detail-updated').textContent = odc.updated_at ? new Date(odc.updated_at).toLocaleString('id-ID') : '—';
    const photoWrap = document.getElementById('odc-detail-photo-wrap');
    if (odc.photo_url) {
        document.getElementById('odc-detail-photo').src = odc.photo_url;
        photoWrap.classList.remove('hidden');
    } else {
        photoWrap.classList.add('hidden');
    }
    document.getElementById('modal-odc-detail').classList.remove('hidden');
}

// ── Map helpers ───────────────────────────────────────────────────────────────
const odcMaps    = {};
const odcMarkers = {};

function initOdcMap(ctx, lat, lng) {
    if (!odcMaps[ctx]) {
        const m = L.map('map-odc-' + ctx).setView(
            (lat && lng) ? [lat, lng] : [-2.5, 118.0],
            (lat && lng) ? 15 : 5
        );
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: '© OpenStreetMap'
        }).addTo(m);
        m.on('click', e => setOdcPoint(ctx, e.latlng.lat, e.latlng.lng));
        odcMaps[ctx] = m;
    }
    setTimeout(() => {
        odcMaps[ctx].invalidateSize();
        if (lat && lng) setOdcPoint(ctx, lat, lng);
    }, 120);
}

function setOdcPoint(ctx, lat, lng) {
    const m = odcMaps[ctx];
    if (!m) return;
    if (odcMarkers[ctx]) odcMarkers[ctx].remove();
    const mk = L.marker([lat, lng], { draggable: true }).addTo(m);
    mk.on('dragend', e => {
        const p = e.target.getLatLng();
        document.getElementById('odc-lat-' + ctx).value = p.lat.toFixed(7);
        document.getElementById('odc-lng-' + ctx).value = p.lng.toFixed(7);
    });
    odcMarkers[ctx] = mk;
    document.getElementById('odc-lat-' + ctx).value = parseFloat(lat).toFixed(7);
    document.getElementById('odc-lng-' + ctx).value = parseFloat(lng).toFixed(7);
    m.setView([lat, lng], m.getZoom() < 12 ? 15 : m.getZoom());
}

function odcMapSync(ctx) {
    const lat = parseFloat(document.getElementById('odc-lat-' + ctx).value);
    const lng = parseFloat(document.getElementById('odc-lng-' + ctx).value);
    if (!isNaN(lat) && !isNaN(lng)) setOdcPoint(ctx, lat, lng);
}

// ── Ambil koordinat dari link Google Maps ────────────────────────────────────
function applyOdcGmaps(ctx, lat, lng, status) {
    setOdcPoint(ctx, lat, lng);
    status.textContent = 'Koordinat ditemukan: ' + lat.toFixed(6) + ', ' + lng.toFixed(6);
    status.className = 'text-xs mb-2 text-green-600';
}

function parseOdcGmaps(ctx) {
    const url    = document.getElementById('odc-gmaps-' + ctx).value.trim();
    const status = document.getElementById('odc-gmaps-status-' + ctx);
    status.classList.remove('hidden');
    if (!url) {
        status.textContent = 'Masukkan link Google Maps terlebih dahulu.';
        status.className = 'text-xs mb-2 text-red-500';
        return;
    }
    status.className = 'text-xs mb-2 text-gray-500';
    status.textContent = 'Memproses…';

    // Pin lokasi asli (!3d!4d / q= / ll=) didahulukan; @lat,lng = pusat viewport (fallback).
    const patterns = [
        /!3d(-?\d+\.\d+)!4d(-?\d+\.\d+)/,
        /[?&]q=(-?\d+\.\d+),(-?\d+\.\d+)/,
        /[?&]ll=(-?\d+\.\d+),(-?\d+\.\d+)/,
        /\/search\/(-?\d+\.\d+),\+?(-?\d+\.\d+)/,
        /@(-?\d+\.\d+),(-?\d+\.\d+)/,
    ];
    for (const re of patterns) {
        const m = url.match(re);
        if (m) { applyOdcGmaps(ctx, parseFloat(m[1]), parseFloat(m[2]), status); return; }
    }

    status.textContent = 'Mengikuti link pendek…';
    fetch('/util/resolve-gmaps?url=' + encodeURIComponent(url))
        .then(r => r.json())
        .then(data => {
            if (data.lat && data.lng) {
                applyOdcGmaps(ctx, data.lat, data.lng, status);
            } else {
                status.textContent = data.error || 'Koordinat tidak ditemukan dalam link tersebut.';
                status.className = 'text-xs mb-2 text-red-500';
            }
        })
        .catch(() => {
            status.textContent = 'Gagal memproses link. Coba salin URL lengkap dari address bar.';
            status.className = 'text-xs mb-2 text-red-500';
        });
}

function openOdcAdd() {
    document.getElementById('modal-add').classList.remove('hidden');
    initOdcMap('add', null, null);
}

function closeOdcModal(ctx) {
    document.getElementById('modal-' + ctx).classList.add('hidden');
}

function openEditOdc(odc) {
    const f = document.getElementById('form-edit');
    f.action = '/odcs/' + odc.id;
    f.querySelector('[name=name]').value       = odc.name;
    f.querySelector('[name=address]').value    = odc.address || '';
    f.querySelector('[name=capacity]').value   = odc.capacity;
    f.querySelector('[name=notes]').value      = odc.notes || '';
    f.querySelector('#edit_is_active').checked = !!odc.is_active;
    const oltSel = f.querySelector('[name=olt_device_id]');
    if (oltSel) oltSel.value = odc.olt_device_id || '';

    // Reset input link Google Maps saat buka edit
    const gmapsInput = document.getElementById('odc-gmaps-edit');
    if (gmapsInput) gmapsInput.value = '';
    const gmapsStatus = document.getElementById('odc-gmaps-status-edit');
    if (gmapsStatus) gmapsStatus.classList.add('hidden');

    clearOdcPhoto('edit');
    if (odc.photo_url) {
        document.getElementById('odc-photo-img-edit').src = odc.photo_url;
        document.getElementById('odc-photo-preview-edit').classList.remove('hidden');
        document.getElementById('odc-photo-label-edit').textContent = 'Ganti foto...';
    }

    document.getElementById('modal-edit').classList.remove('hidden');
    initOdcMap('edit', odc.latitude || null, odc.longitude || null);
}

function previewOdcPhoto(ctx, input) {
    if (!input.files || !input.files[0]) return;
    const reader = new FileReader();
    reader.onload = e => {
        document.getElementById('odc-photo-img-' + ctx).src = e.target.result;
        document.getElementById('odc-photo-preview-' + ctx).classList.remove('hidden');
        document.getElementById('odc-photo-label-' + ctx).textContent = input.files[0].name;
        document.getElementById('odc-remove-photo-' + ctx).value = '0';
    };
    reader.readAsDataURL(input.files[0]);
}

function clearOdcPhoto(ctx) {
    document.getElementById('odc-photo-input-' + ctx).value = '';
    document.getElementById('odc-photo-img-' + ctx).src = '';
    document.getElementById('odc-photo-preview-' + ctx).classList.add('hidden');
    document.getElementById('odc-photo-label-' + ctx).textContent = 'Pilih foto...';
    document.getElementById('odc-remove-photo-' + ctx).value = '1';
}

// ── Bulk action ───────────────────────────────────────────────────────────────
const odcCheckAll    = document.getElementById('odc-check-all');
const odcBulkBar     = document.getElementById('odc-bulk-bar');
const odcCountEl     = document.getElementById('odc-selected-count');
const odcBulkSelect  = document.getElementById('odc-bulk-select');

// Elemen bulk hanya ada untuk role dengan akses Edit — hentikan bila read-only.
if (odcCheckAll && odcBulkBar) {

function odcUpdateBulkBar() {
    const n = document.querySelectorAll('.odc-row-check:checked').length;
    odcCountEl.textContent = n;
    odcBulkBar.classList.toggle('hidden', n === 0);
    odcBulkBar.classList.toggle('inline-flex', n > 0);
}

odcCheckAll.addEventListener('change', function () {
    document.querySelectorAll('.odc-row-check').forEach(c => c.checked = this.checked);
    odcUpdateBulkBar();
});
document.querySelectorAll('.odc-row-check').forEach(c =>
    c.addEventListener('change', function () {
        const all = document.querySelectorAll('.odc-row-check');
        odcCheckAll.checked = [...all].every(c => c.checked);
        odcUpdateBulkBar();
    })
);

document.getElementById('odc-bulk-apply').addEventListener('click', function () {
    const action = odcBulkSelect.value;
    if (!action) { alertDialog('Pilih aksi terlebih dahulu.'); return; }
    const checked = [...document.querySelectorAll('.odc-row-check:checked')];
    if (!checked.length) { alertDialog('Pilih minimal satu ODC.'); return; }
    const labels = { enable: 'Aktifkan', disable: 'Nonaktifkan', delete: 'Hapus' };
    confirmDialog((labels[action] || action) + ' ' + checked.length + ' ODC yang dipilih?', function () {
        const f = document.createElement('form');
        f.method = 'POST';
        f.action = '{{ route("odcs.bulk-action") }}';

        const csrf = document.createElement('input');
        csrf.type = 'hidden'; csrf.name = '_token'; csrf.value = '{{ csrf_token() }}';
        f.appendChild(csrf);

        const act = document.createElement('input');
        act.type = 'hidden'; act.name = 'action'; act.value = action;
        f.appendChild(act);

        checked.forEach(cb => {
            const inp = document.createElement('input');
            inp.type = 'hidden'; inp.name = 'ids[]'; inp.value = cb.value;
            f.appendChild(inp);
        });

        document.body.appendChild(f);
        f.submit();
    }, action === 'delete' ? 'Ya, Hapus' : 'Ya, Lanjutkan');
});

} // end if (odcCheckAll && odcBulkBar)
</script>
@endsection
