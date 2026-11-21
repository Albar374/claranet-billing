@extends('layouts.app')
@section('title', 'Data ODP')
@section('breadcrumb')
<span class="text-gray-600">ODP</span>
@endsection

@section('content')
<div class="space-y-5">

    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Data ODP</h1>
            <p class="text-gray-500 text-sm mt-1">Optical Distribution Point — titik distribusi fiber ke pelanggan</p>
        </div>
        <div class="flex gap-2">
            <a href="{{ route('network-map.index') }}" class="inline-flex items-center gap-2 px-4 py-2.5 bg-white text-gray-700 text-sm font-medium rounded-xl border border-gray-200 hover:bg-gray-50 transition-colors">
                <i class="fas fa-map-location-dot"></i> Buka Peta Jaringan
            </a>
            @canedit('odps.index')
            <button onclick="document.getElementById('modal-odp-import').classList.remove('hidden')"
                    class="inline-flex items-center gap-2 px-4 py-2.5 bg-white text-gray-700 text-sm font-medium rounded-xl border border-gray-200 hover:bg-gray-50 transition-colors">
                <i class="fas fa-file-import text-emerald-600"></i> Import KMZ
            </button>
            <button onclick="openOdpAdd()"
                    class="inline-flex items-center gap-2 px-4 py-2.5 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700 transition-colors">
                <i class="fas fa-plus"></i> Tambah ODP
            </button>
            @endcanedit
        </div>
    </div>

    {{-- Modal Import KMZ/KML --}}
    <div id="modal-odp-import" class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-2xl shadow-xl w-full max-w-md">
            <div class="flex items-center justify-between p-5 border-b">
                <h3 class="font-bold text-gray-800">Import ODP dari KMZ/KML</h3>
                <button onclick="document.getElementById('modal-odp-import').classList.add('hidden')" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
            </div>
            <form method="POST" action="{{ route('odps.import') }}" enctype="multipart/form-data" class="p-5 space-y-4">
                @csrf
                <div class="text-[12px] text-emerald-700 bg-emerald-50 border border-emerald-100 rounded-lg p-3">
                    <i class="fas fa-circle-info mr-1"></i> <strong>Nama & koordinat</strong> tiap ODP diambil otomatis dari placemark file. Setelah import, Anda tinggal mengatur <strong>jumlah port</strong> &amp; <strong>master ODC</strong> per ODP. Placemark yang namanya sudah ada dilewati.
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1.5">File KMZ / KML <span class="text-red-500">*</span></label>
                    <input type="file" name="kml_file" accept=".kmz,.kml,.xml" required
                           class="w-full text-sm border border-gray-300 rounded-xl px-3 py-2 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:bg-blue-50 file:text-blue-700">
                    <p class="text-xs text-gray-400 mt-1">Maks 20 MB. Hanya placemark bertitik (Point) yang diimpor.</p>
                </div>
                <div class="flex justify-end gap-2 pt-1">
                    <button type="button" onclick="document.getElementById('modal-odp-import').classList.add('hidden')"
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
    <form method="GET" action="{{ route('odps.index') }}" class="bg-white rounded-xl shadow-sm border border-gray-100 px-4 py-3 flex flex-wrap items-center gap-3">
        <div class="flex-1 min-w-48 relative">
            <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-xs"></i>
            <input type="text" name="search" value="{{ request('search') }}" placeholder="Cari nama ODP atau alamat..."
                   class="w-full pl-8 pr-3 py-2 text-sm border border-gray-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
        </div>
        <select name="status" onchange="this.form.submit()"
                class="px-3 py-2 text-sm border border-gray-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
            <option value="">Semua Status</option>
            <option value="aktif" @selected(request('status')==='aktif')>Aktif</option>
            <option value="nonaktif" @selected(request('status')==='nonaktif')>Nonaktif</option>
        </select>
        <select name="odc_id" onchange="this.form.submit()"
                class="px-3 py-2 text-sm border border-gray-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
            <option value="">Semua ODC</option>
            @foreach($odcs as $odc)
            <option value="{{ $odc->id }}" @selected((int)request('odc_id')===$odc->id)>{{ $odc->name }}</option>
            @endforeach
        </select>
        <select name="per_page" onchange="this.form.submit()"
                class="px-3 py-2 text-sm border border-gray-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
            @foreach([10,25,50,100] as $n)
            <option value="{{ $n }}" @selected((int)request('per_page',10)===$n)>{{ $n }}/hal</option>
            @endforeach
        </select>
        <button type="submit" class="px-4 py-2 text-sm bg-gray-800 text-white rounded-lg hover:bg-gray-700"><i class="fas fa-search mr-1"></i>Cari</button>
        @if(request('search') || request('status') || request('odc_id'))
        <a href="{{ route('odps.index') }}" class="px-3 py-2 text-sm text-gray-500 hover:text-gray-700">Reset</a>
        @endif
        <span class="text-sm text-gray-500 ml-auto">Total: <span class="font-semibold text-gray-800">{{ $odps->total() }}</span></span>
    </form>

    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">

        {{-- Bulk toolbar --}}
        <div class="flex items-center justify-between px-4 py-3 border-b border-gray-100 gap-3 flex-wrap">
            <div class="flex items-center gap-3">
                <p class="text-sm text-gray-500">Total <span class="font-semibold text-gray-800">{{ $odps->total() }}</span> ODP</p>
                @canedit('odps.index')
                <div id="odp-bulk-bar" class="hidden items-center gap-2">
                    <span class="text-xs text-gray-500 font-medium"><span id="odp-selected-count">0</span> dipilih</span>
                    <select id="odp-bulk-select" class="px-2.5 py-1.5 border border-gray-200 rounded-lg text-xs focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                        <option value="">Pilih Aksi</option>
                        <option value="enable">Aktifkan</option>
                        <option value="disable">Nonaktifkan</option>
                        <option value="delete">Hapus</option>
                    </select>
                    <button id="odp-bulk-apply" type="button"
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
                    @canedit('odps.index')
                    <th class="px-4 py-3 w-10">
                        <input type="checkbox" id="odp-check-all" class="w-4 h-4 text-blue-600 rounded border-gray-300">
                    </th>
                    @endcanedit
                    <th class="text-left px-4 py-3 font-semibold text-gray-600">Nama ODP</th>
                    <th class="text-left px-4 py-3 font-semibold text-gray-600">ODC</th>
                    <th class="text-left px-4 py-3 font-semibold text-gray-600">Alamat</th>
                    <th class="text-center px-4 py-3 font-semibold text-gray-600">Pelanggan</th>
                    <th class="text-center px-4 py-3 font-semibold text-gray-600">Kapasitas</th>
                    <th class="text-center px-4 py-3 font-semibold text-gray-600">Status</th>
                    <th class="text-left px-4 py-3 font-semibold text-gray-600">Terakhir Diperbarui</th>
                    <th class="text-center px-4 py-3 font-semibold text-gray-600">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-50">
                @forelse($odps as $odp)
                <tr class="hover:bg-gray-50 transition-colors odp-row"
                    data-name="{{ strtolower($odp->name . ' ' . $odp->address) }}"
                    data-status="{{ $odp->is_active ? 'aktif' : 'nonaktif' }}"
                    data-odc="{{ strtolower($odp->odc?->name ?? '') }}">
                    @canedit('odps.index')
                    <td class="px-4 py-3">
                        <input type="checkbox" name="ids[]" value="{{ $odp->id }}" class="odp-row-check w-4 h-4 text-blue-600 rounded border-gray-300">
                    </td>
                    @endcanedit
                    <td class="px-4 py-3 font-semibold text-gray-800">{{ $odp->name }}</td>
                    <td class="px-4 py-3 text-gray-600">{{ $odp->odc?->name ?? '—' }}</td>
                    <td class="px-4 py-3 text-gray-600 max-w-xs truncate">{{ $odp->address ?: '-' }}</td>
                    <td class="px-4 py-3 text-center">
                        <span class="font-semibold {{ $odp->customers_count >= $odp->capacity ? 'text-red-600' : 'text-gray-800' }}">
                            {{ $odp->customers_count }}
                        </span>
                        <span class="text-gray-400">/ {{ $odp->capacity }}</span>
                    </td>
                    <td class="px-4 py-3 text-center">
                        @php $pct = $odp->capacity > 0 ? ($odp->customers_count / $odp->capacity * 100) : 0; @endphp
                        <div class="flex items-center gap-2">
                            <div class="flex-1 h-1.5 bg-gray-100 rounded-full overflow-hidden">
                                <div class="h-full rounded-full {{ $pct >= 100 ? 'bg-red-500' : ($pct >= 75 ? 'bg-yellow-400' : 'bg-green-500') }}"
                                     style="width: {{ min(100, $pct) }}%"></div>
                            </div>
                            <span class="text-xs text-gray-500 w-8">{{ (int)$pct }}%</span>
                        </div>
                    </td>
                    <td class="px-4 py-3 text-center">
                        @if($odp->is_active)
                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs bg-green-100 text-green-700"><span class="w-1.5 h-1.5 rounded-full bg-green-500"></span>Aktif</span>
                        @else
                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs bg-gray-100 text-gray-500">Nonaktif</span>
                        @endif
                    </td>
                    <td class="px-4 py-3 text-xs text-gray-500">{{ $odp->updated_at->format('d M Y H:i') }}</td>
                    <td class="px-4 py-3 text-center">
                        <div class="flex items-center justify-center gap-1">
                            <button onclick='openOdpDetail(@json($odp))'
                                    class="p-1.5 text-gray-500 hover:bg-gray-100 rounded-lg transition-colors" title="Detail">
                                <i class="fas fa-eye text-xs"></i>
                            </button>
                            @canedit('odps.index')
                            <button onclick='openEditOdp(@json($odp))'
                                    class="p-1.5 text-blue-600 hover:bg-blue-50 rounded-lg transition-colors" title="Edit">
                                <i class="fas fa-edit text-xs"></i>
                            </button>
                            <form method="POST" action="{{ route('odps.destroy', $odp) }}" onsubmit="return confirm('Hapus ODP {{ $odp->name }}?')">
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
                <tr><td colspan="{{ auth()->user()->canEditMenu('odps.index') ? 9 : 8 }}" class="px-4 py-10 text-center text-gray-400">Belum ada data ODP</td></tr>
                @endforelse
            </tbody>
        </table>
        @if($odps->hasPages())
        <div class="px-5 py-4 border-t border-gray-100">{{ $odps->withQueryString()->links() }}</div>
        @endif
    </div>
</div>

{{-- Modal Detail ODP --}}
<div id="modal-odp-detail" class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4"
     onclick="if(event.target===this) document.getElementById('modal-odp-detail').classList.add('hidden')">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-lg overflow-hidden">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100">
            <h3 id="odp-detail-name" class="font-bold text-gray-800"></h3>
            <button onclick="document.getElementById('modal-odp-detail').classList.add('hidden')" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
        </div>
        <div class="px-6 py-4 space-y-3 text-sm">
            <div id="odp-detail-photo-wrap" class="hidden">
                <img id="odp-detail-photo" src="" alt="Foto ODP" class="w-full max-h-48 object-cover rounded-xl border border-gray-200">
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <p class="text-xs text-gray-400 mb-0.5">ODC Induk</p>
                    <p id="odp-detail-odc" class="font-medium text-gray-700"></p>
                </div>
                <div>
                    <p class="text-xs text-gray-400 mb-0.5">Status</p>
                    <p id="odp-detail-status"></p>
                </div>
                <div>
                    <p class="text-xs text-gray-400 mb-0.5">Kapasitas</p>
                    <p id="odp-detail-capacity" class="font-medium text-gray-700"></p>
                </div>
                <div>
                    <p class="text-xs text-gray-400 mb-0.5">Koordinat</p>
                    <p id="odp-detail-coord" class="font-mono text-xs text-gray-600"></p>
                </div>
            </div>
            <div>
                <p class="text-xs text-gray-400 mb-0.5">Alamat</p>
                <p id="odp-detail-address" class="text-gray-700"></p>
            </div>
            <div id="odp-detail-notes-wrap" class="hidden">
                <p class="text-xs text-gray-400 mb-0.5">Catatan</p>
                <p id="odp-detail-notes" class="text-gray-700"></p>
            </div>
            <div>
                <p class="text-xs text-gray-400 mb-0.5">Terakhir Diperbarui</p>
                <p id="odp-detail-updated" class="text-gray-600"></p>
            </div>
        </div>
    </div>
</div>

{{-- Modal Tambah --}}
<div id="modal-add" class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-xl flex flex-col" style="max-height:90vh">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100 flex-shrink-0">
            <h3 class="font-bold text-gray-800">Tambah ODP</h3>
            <button onclick="closeOdpModal('add')" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
        </div>
        <form method="POST" action="{{ route('odps.store') }}" enctype="multipart/form-data" class="flex flex-col flex-1 min-h-0">
            @csrf
            <div class="flex-1 overflow-y-auto px-6 py-4 space-y-4">
                @include('odps._form', ['odcs' => $odcs, 'resellers' => $resellers])
            </div>
            <div class="flex justify-end gap-2 px-6 py-4 border-t border-gray-100 flex-shrink-0">
                <button type="button" onclick="closeOdpModal('add')"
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
            <h3 class="font-bold text-gray-800">Edit ODP</h3>
            <button onclick="closeOdpModal('edit')" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
        </div>
        <form id="form-edit" method="POST" action="" enctype="multipart/form-data" class="flex flex-col flex-1 min-h-0">
            @csrf @method('PUT')
            <div class="flex-1 overflow-y-auto px-6 py-4 space-y-4">
                @include('odps._form', ['odcs' => $odcs, 'resellers' => $resellers, 'edit' => true])
            </div>
            <div class="flex items-center justify-between px-6 py-4 border-t border-gray-100 flex-shrink-0">
                <label class="flex items-center gap-2 text-sm text-gray-600 cursor-pointer">
                    <input type="checkbox" name="is_active" id="edit_is_active" value="1" class="rounded">
                    Aktif
                </label>
                <div class="flex gap-2">
                    <button type="button" onclick="closeOdpModal('edit')"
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
function openOdpDetail(odp) {
    document.getElementById('odp-detail-name').textContent     = odp.name;
    document.getElementById('odp-detail-odc').textContent      = odp.odc ? odp.odc.name : '—';
    document.getElementById('odp-detail-capacity').textContent = odp.customers_count + ' pelanggan / ' + odp.capacity + ' port';
    document.getElementById('odp-detail-address').textContent  = odp.address || '—';
    document.getElementById('odp-detail-coord').textContent    = (odp.latitude && odp.longitude)
        ? parseFloat(odp.latitude).toFixed(6) + ', ' + parseFloat(odp.longitude).toFixed(6) : '—';
    const statusEl = document.getElementById('odp-detail-status');
    statusEl.innerHTML = odp.is_active
        ? '<span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs bg-green-100 text-green-700"><span class="w-1.5 h-1.5 rounded-full bg-green-500"></span>Aktif</span>'
        : '<span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs bg-gray-100 text-gray-500">Nonaktif</span>';
    const notesWrap = document.getElementById('odp-detail-notes-wrap');
    notesWrap.classList.toggle('hidden', !odp.notes);
    document.getElementById('odp-detail-notes').textContent   = odp.notes || '';
    document.getElementById('odp-detail-updated').textContent = odp.updated_at ? new Date(odp.updated_at).toLocaleString('id-ID') : '—';
    const photoWrap = document.getElementById('odp-detail-photo-wrap');
    if (odp.photo_url) {
        document.getElementById('odp-detail-photo').src = odp.photo_url;
        photoWrap.classList.remove('hidden');
    } else {
        photoWrap.classList.add('hidden');
    }
    document.getElementById('modal-odp-detail').classList.remove('hidden');
}

// ── Map helpers ───────────────────────────────────────────────────────────────
const odpMaps    = {};
const odpMarkers = {};

function initOdpMap(ctx, lat, lng) {
    if (!odpMaps[ctx]) {
        const m = L.map('map-odp-' + ctx).setView(
            (lat && lng) ? [lat, lng] : [-2.5, 118.0],
            (lat && lng) ? 15 : 5
        );
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: '© OpenStreetMap'
        }).addTo(m);
        m.on('click', e => setOdpPoint(ctx, e.latlng.lat, e.latlng.lng));
        odpMaps[ctx] = m;
    }
    setTimeout(() => {
        odpMaps[ctx].invalidateSize();
        if (lat && lng) setOdpPoint(ctx, lat, lng);
    }, 120);
}

function setOdpPoint(ctx, lat, lng) {
    const m = odpMaps[ctx];
    if (!m) return;
    if (odpMarkers[ctx]) odpMarkers[ctx].remove();
    const mk = L.marker([lat, lng], { draggable: true }).addTo(m);
    mk.on('dragend', e => {
        const p = e.target.getLatLng();
        document.getElementById('odp-lat-' + ctx).value = p.lat.toFixed(7);
        document.getElementById('odp-lng-' + ctx).value = p.lng.toFixed(7);
    });
    odpMarkers[ctx] = mk;
    document.getElementById('odp-lat-' + ctx).value = parseFloat(lat).toFixed(7);
    document.getElementById('odp-lng-' + ctx).value = parseFloat(lng).toFixed(7);
    m.setView([lat, lng], m.getZoom() < 12 ? 15 : m.getZoom());
}

function odpMapSync(ctx) {
    const lat = parseFloat(document.getElementById('odp-lat-' + ctx).value);
    const lng = parseFloat(document.getElementById('odp-lng-' + ctx).value);
    if (!isNaN(lat) && !isNaN(lng)) setOdpPoint(ctx, lat, lng);
}

// ── Ambil koordinat dari link Google Maps ────────────────────────────────────
function applyOdpGmaps(ctx, lat, lng, status) {
    setOdpPoint(ctx, lat, lng);
    status.textContent = 'Koordinat ditemukan: ' + lat.toFixed(6) + ', ' + lng.toFixed(6);
    status.className = 'text-xs mb-2 text-green-600';
}

function parseOdpGmaps(ctx) {
    const url    = document.getElementById('odp-gmaps-' + ctx).value.trim();
    const status = document.getElementById('odp-gmaps-status-' + ctx);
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
        if (m) { applyOdpGmaps(ctx, parseFloat(m[1]), parseFloat(m[2]), status); return; }
    }

    status.textContent = 'Mengikuti link pendek…';
    fetch('/util/resolve-gmaps?url=' + encodeURIComponent(url))
        .then(r => r.json())
        .then(data => {
            if (data.lat && data.lng) {
                applyOdpGmaps(ctx, data.lat, data.lng, status);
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

function openOdpAdd() {
    document.getElementById('modal-add').classList.remove('hidden');
    initOdpMap('add', null, null);
}

function closeOdpModal(ctx) {
    document.getElementById('modal-' + ctx).classList.add('hidden');
}

function openEditOdp(odp) {
    const f = document.getElementById('form-edit');
    f.action = '/odps/' + odp.id;
    f.querySelector('[name=name]').value         = odp.name;
    f.querySelector('[name=address]').value      = odp.address || '';
    f.querySelector('[name=capacity]').value     = odp.capacity;
    f.querySelector('[name=odc_id]').value       = odp.odc_id || '';
    f.querySelector('[name=notes]').value        = odp.notes || '';
    f.querySelector('#edit_is_active').checked = !!odp.is_active;

    // Reset input link Google Maps saat buka edit
    const gmapsInput = document.getElementById('odp-gmaps-edit');
    if (gmapsInput) gmapsInput.value = '';
    const gmapsStatus = document.getElementById('odp-gmaps-status-edit');
    if (gmapsStatus) gmapsStatus.classList.add('hidden');

    clearOdpPhoto('edit');
    if (odp.photo_url) {
        document.getElementById('odp-photo-img-edit').src = odp.photo_url;
        document.getElementById('odp-photo-preview-edit').classList.remove('hidden');
        document.getElementById('odp-photo-label-edit').textContent = 'Ganti foto...';
    }

    document.getElementById('modal-edit').classList.remove('hidden');
    initOdpMap('edit', odp.latitude || null, odp.longitude || null);
}

function previewOdpPhoto(ctx, input) {
    if (!input.files || !input.files[0]) return;
    const reader = new FileReader();
    reader.onload = e => {
        document.getElementById('odp-photo-img-' + ctx).src = e.target.result;
        document.getElementById('odp-photo-preview-' + ctx).classList.remove('hidden');
        document.getElementById('odp-photo-label-' + ctx).textContent = input.files[0].name;
        document.getElementById('odp-remove-photo-' + ctx).value = '0';
    };
    reader.readAsDataURL(input.files[0]);
}

function clearOdpPhoto(ctx) {
    document.getElementById('odp-photo-input-' + ctx).value = '';
    document.getElementById('odp-photo-img-' + ctx).src = '';
    document.getElementById('odp-photo-preview-' + ctx).classList.add('hidden');
    document.getElementById('odp-photo-label-' + ctx).textContent = 'Pilih foto...';
    document.getElementById('odp-remove-photo-' + ctx).value = '1';
}

// ── Bulk action ───────────────────────────────────────────────────────────────
const odpCheckAll   = document.getElementById('odp-check-all');
const odpBulkBar    = document.getElementById('odp-bulk-bar');
const odpCountEl    = document.getElementById('odp-selected-count');
const odpBulkSelect = document.getElementById('odp-bulk-select');

// Elemen bulk hanya ada untuk role dengan akses Edit — hentikan bila read-only.
if (odpCheckAll && odpBulkBar) {

function odpUpdateBulkBar() {
    const n = document.querySelectorAll('.odp-row-check:checked').length;
    odpCountEl.textContent = n;
    odpBulkBar.classList.toggle('hidden', n === 0);
    odpBulkBar.classList.toggle('inline-flex', n > 0);
}

odpCheckAll.addEventListener('change', function () {
    document.querySelectorAll('.odp-row-check').forEach(c => c.checked = this.checked);
    odpUpdateBulkBar();
});
document.querySelectorAll('.odp-row-check').forEach(c =>
    c.addEventListener('change', function () {
        const all = document.querySelectorAll('.odp-row-check');
        odpCheckAll.checked = [...all].every(c => c.checked);
        odpUpdateBulkBar();
    })
);

document.getElementById('odp-bulk-apply').addEventListener('click', function () {
    const action = odpBulkSelect.value;
    if (!action) { alertDialog('Pilih aksi terlebih dahulu.'); return; }
    const checked = [...document.querySelectorAll('.odp-row-check:checked')];
    if (!checked.length) { alertDialog('Pilih minimal satu ODP.'); return; }
    const labels = { enable: 'Aktifkan', disable: 'Nonaktifkan', delete: 'Hapus' };
    confirmDialog((labels[action] || action) + ' ' + checked.length + ' ODP yang dipilih?', function () {
        const f = document.createElement('form');
        f.method = 'POST';
        f.action = '{{ route("odps.bulk-action") }}';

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

} // end if (odpCheckAll && odpBulkBar)
</script>
@endsection
