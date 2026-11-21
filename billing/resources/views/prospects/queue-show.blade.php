@extends('layouts.app')
@section('title', 'Detail Antrian Pelanggan')
@php $queueBack = route('customer-queue.index', $prospect->reseller_id ? ['from' => 'kemitraan'] : []); @endphp
@section('breadcrumb')
<span class="text-gray-400"><a href="{{ $queueBack }}" class="hover:text-gray-600"><i class="fas fa-clock mr-1"></i> Antrian Pelanggan{{ $prospect->reseller_id ? ' Reseller' : ' Baru' }}</a></span>
<span class="text-gray-300 mx-2">/</span>
<span class="text-gray-600">{{ $prospect->name }}</span>
@endsection

@section('content')
<div class="space-y-4 max-w-4xl">

    <div class="flex items-center justify-between flex-wrap gap-3">
        <h1 class="text-xl font-bold text-gray-800">Detail Antrian Pelanggan</h1>
        <div class="flex items-center gap-2">
            <a href="{{ route('customer-queue.edit', $prospect) }}"
               class="inline-flex items-center gap-1.5 px-3 py-2 bg-gray-100 text-gray-700 text-xs font-medium rounded-lg hover:bg-gray-200 transition-colors">
                <i class="fas fa-edit"></i> Edit
            </a>
            <a href="{{ $queueBack }}"
               class="inline-flex items-center gap-1.5 px-3 py-2 bg-white border border-gray-200 text-gray-600 text-xs font-medium rounded-lg hover:bg-gray-50 transition-colors">
                <i class="fas fa-arrow-left"></i> Kembali
            </a>
        </div>
    </div>

    {{-- Status Badge --}}
    <div class="flex items-center gap-2">
        @php
            $statusMap = [
                'pending'   => ['bg-yellow-100 text-yellow-700', 'fa-clock', 'Menunggu Approval'],
                'approved'  => ['bg-blue-100 text-blue-700',   'fa-check-circle', 'Disetujui'],
                'activated' => ['bg-green-100 text-green-700', 'fa-user-check', 'Aktif'],
                'rejected'  => ['bg-red-100 text-red-700',     'fa-times-circle', 'Ditolak'],
            ];
            [$cls, $icon, $label] = $statusMap[$prospect->status] ?? ['bg-gray-100 text-gray-600', 'fa-question', $prospect->status];
        @endphp
        <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold {{ $cls }}">
            <i class="fas {{ $icon }}"></i> {{ $label }}
        </span>
        <span class="text-xs text-gray-400">Terdaftar {{ $prospect->created_at->format('d M Y, H:i') }}</span>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">

        {{-- Informasi Pribadi --}}
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm">
            <div class="px-5 py-3.5 border-b border-gray-100">
                <h3 class="text-sm font-semibold text-gray-800"><i class="fas fa-user mr-2 text-blue-500"></i>Informasi Pribadi</h3>
            </div>
            <div class="px-5 py-4 space-y-3 text-sm">
                <div class="flex justify-between">
                    <span class="text-gray-500">Nama</span>
                    <span class="font-medium text-gray-800">{{ $prospect->name }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-gray-500">WhatsApp</span>
                    <span class="text-gray-700">{{ $prospect->whatsapp ?? '—' }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-gray-500">Email</span>
                    <span class="text-gray-700">{{ $prospect->email ?? '—' }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-gray-500">No. KTP</span>
                    <span class="text-gray-700">{{ $prospect->id_card ?? '—' }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-gray-500">Zona</span>
                    <span class="text-gray-700">{{ $prospect->zone->name ?? '—' }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-gray-500">Paket</span>
                    @if($prospect->package)
                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-blue-50 text-blue-700">{{ $prospect->package->name }}</span>
                    @else
                    <span class="text-gray-400">—</span>
                    @endif
                </div>
                @if($prospect->pppoe_username)
                <div class="flex justify-between">
                    <span class="text-gray-500">PPPoE Username</span>
                    <span class="font-mono text-gray-700 text-xs">{{ $prospect->pppoe_username }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-gray-500">PPPoE Password</span>
                    <span class="font-mono text-gray-700 text-xs">{{ $prospect->pppoe_password }}</span>
                </div>
                @endif
            </div>
        </div>

        {{-- Alamat & Lokasi --}}
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm">
            <div class="px-5 py-3.5 border-b border-gray-100">
                <h3 class="text-sm font-semibold text-gray-800"><i class="fas fa-map-marker-alt mr-2 text-red-500"></i>Alamat & Lokasi</h3>
            </div>
            <div class="px-5 py-4 space-y-3 text-sm">
                <div>
                    <span class="text-gray-500 block mb-1">Alamat</span>
                    <span class="text-gray-700">{{ $prospect->address ?? '—' }}</span>
                </div>
                @if($prospect->latitude && $prospect->longitude)
                <div class="flex justify-between">
                    <span class="text-gray-500">Koordinat</span>
                    <a href="https://maps.google.com/?q={{ $prospect->latitude }},{{ $prospect->longitude }}" target="_blank"
                       class="text-blue-600 hover:underline text-xs">
                        <i class="fas fa-map-pin mr-1"></i>{{ number_format($prospect->latitude, 5) }}, {{ number_format($prospect->longitude, 5) }}
                    </a>
                </div>
                @endif
                @if($prospect->notes)
                <div>
                    <span class="text-gray-500 block mb-1">Catatan</span>
                    <span class="text-gray-700 text-xs">{{ $prospect->notes }}</span>
                </div>
                @endif
            </div>
        </div>

        {{-- Proses & Penugasan --}}
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm">
            <div class="px-5 py-3.5 border-b border-gray-100">
                <h3 class="text-sm font-semibold text-gray-800"><i class="fas fa-users mr-2 text-purple-500"></i>Proses & Penugasan</h3>
            </div>
            <div class="px-5 py-4 space-y-3 text-sm">
                <div class="flex justify-between">
                    <span class="text-gray-500">Didaftarkan oleh</span>
                    <span class="text-gray-700">{{ $prospect->createdBy->name ?? '—' }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-gray-500">Sales</span>
                    <span class="text-gray-700">{{ $prospect->sales_display ?? '—' }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-gray-500">Teknisi</span>
                    <span class="text-gray-700">{{ $prospect->technician->name ?? '—' }}</span>
                </div>
                @if($prospect->approved_at)
                <div class="flex justify-between">
                    <span class="text-gray-500">Disetujui oleh</span>
                    <span class="text-gray-700">{{ $prospect->approvedBy->name ?? '—' }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-gray-500">Tanggal Disetujui</span>
                    <span class="text-gray-700">{{ $prospect->approved_at->format('d M Y, H:i') }}</span>
                </div>
                @endif
            </div>
        </div>

        {{-- Foto Dokumen --}}
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm">
            <div class="px-5 py-3.5 border-b border-gray-100">
                <h3 class="text-sm font-semibold text-gray-800"><i class="fas fa-images mr-2 text-orange-500"></i>Foto Dokumen</h3>
            </div>
            <div class="px-5 py-4 space-y-3">
                @if($prospect->id_card_photo)
                <button type="button" onclick="openLightbox('{{ $prospect->id_card_photo_url }}', 'Foto KTP')"
                        class="w-full flex items-center gap-3 px-4 py-3 bg-gray-50 hover:bg-blue-50 border border-gray-200 hover:border-blue-300 rounded-xl transition-colors text-left">
                    <div class="w-9 h-9 rounded-lg bg-blue-100 flex items-center justify-center shrink-0">
                        <i class="fas fa-id-card text-blue-600 text-sm"></i>
                    </div>
                    <div>
                        <p class="text-sm font-medium text-gray-800">Foto KTP</p>
                        <p class="text-xs text-gray-400">Klik untuk lihat foto</p>
                    </div>
                    <i class="fas fa-eye text-gray-400 ml-auto text-sm"></i>
                </button>
                @else
                <div class="w-full flex items-center gap-3 px-4 py-3 bg-gray-50 border border-dashed border-gray-200 rounded-xl">
                    <div class="w-9 h-9 rounded-lg bg-gray-100 flex items-center justify-center shrink-0">
                        <i class="fas fa-id-card text-gray-400 text-sm"></i>
                    </div>
                    <p class="text-sm text-gray-400">Foto KTP belum diupload</p>
                </div>
                @endif

                @if($prospect->house_photo)
                <button type="button" onclick="openLightbox('{{ $prospect->house_photo_url }}', 'Foto Rumah')"
                        class="w-full flex items-center gap-3 px-4 py-3 bg-gray-50 hover:bg-orange-50 border border-gray-200 hover:border-orange-300 rounded-xl transition-colors text-left">
                    <div class="w-9 h-9 rounded-lg bg-orange-100 flex items-center justify-center shrink-0">
                        <i class="fas fa-house text-orange-600 text-sm"></i>
                    </div>
                    <div>
                        <p class="text-sm font-medium text-gray-800">Foto Rumah</p>
                        <p class="text-xs text-gray-400">Klik untuk lihat foto</p>
                    </div>
                    <i class="fas fa-eye text-gray-400 ml-auto text-sm"></i>
                </button>
                @else
                <div class="w-full flex items-center gap-3 px-4 py-3 bg-gray-50 border border-dashed border-gray-200 rounded-xl">
                    <div class="w-9 h-9 rounded-lg bg-gray-100 flex items-center justify-center shrink-0">
                        <i class="fas fa-house text-gray-400 text-sm"></i>
                    </div>
                    <p class="text-sm text-gray-400">Foto Rumah belum diupload</p>
                </div>
                @endif
            </div>
        </div>

    </div>

    {{-- Preview Map --}}
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm" style="position:relative;z-index:0;overflow:hidden">
        <div class="px-5 py-3.5 border-b border-gray-100 flex items-center justify-between flex-wrap gap-2">
            <div class="flex items-center gap-3">
                <h3 class="text-sm font-semibold text-gray-800"><i class="fas fa-map-marked-alt mr-2 text-red-500"></i>Lokasi di Peta</h3>
                @if($prospect->latitude && $prospect->longitude)
                <span id="nearest-odp-badge" class="hidden inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-medium bg-green-50 text-green-700 border border-green-200">
                    <i class="fas fa-circle-dot text-green-500" style="font-size:8px"></i>
                    <span id="nearest-odp-name"></span> &mdash; <span id="nearest-odp-dist"></span>
                </span>
                @endif
            </div>
            <div class="flex items-center gap-2">
                @if($prospect->latitude && $prospect->longitude)
                <button onclick="showNearestOdp()" id="btn-nearest-odp"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-blue-50 text-blue-700 text-xs font-medium rounded-lg hover:bg-blue-100 transition-colors border border-blue-200">
                    <i class="fas fa-location-crosshairs"></i> Cari ODP Terdekat
                </button>
                <a href="https://maps.google.com/?q={{ $prospect->latitude }},{{ $prospect->longitude }}" target="_blank"
                   class="inline-flex items-center gap-1 text-xs text-gray-500 hover:text-gray-700">
                    <i class="fas fa-external-link-alt"></i> Google Maps
                </a>
                @else
                <span class="text-xs text-gray-400"><i class="fas fa-info-circle mr-1"></i>Koordinat belum diatur</span>
                @endif
            </div>
        </div>
        <div id="prospect-map" class="w-full" style="height:360px"></div>
    </div>

    {{-- Lightbox --}}
    <div id="lightbox" onclick="closeLightbox()"
         class="hidden fixed inset-0 bg-black/75 flex items-center justify-center"
         style="padding:2rem;z-index:99999;">
        <div onclick="event.stopPropagation()"
             style="background:#1f2937;border-radius:12px;overflow:hidden;max-width:560px;width:100%;box-shadow:0 25px 50px rgba(0,0,0,.5)">
            <div style="display:flex;align-items:center;justify-content:space-between;padding:12px 16px;border-bottom:1px solid #374151">
                <span id="lightbox-title" style="color:#f9fafb;font-size:13px;font-weight:600"></span>
                <button onclick="closeLightbox()"
                        style="color:#9ca3af;background:none;border:none;font-size:20px;cursor:pointer;line-height:1;padding:0 4px"
                        onmouseover="this.style.color='#fff'" onmouseout="this.style.color='#9ca3af'">&times;</button>
            </div>
            <div style="padding:12px;display:flex;align-items:center;justify-content:center;background:#111827">
                <img id="lightbox-img" src="" alt=""
                     style="max-width:100%;max-height:65vh;object-fit:contain;border-radius:6px;display:block">
            </div>
        </div>
    </div>

</div>

<script>
function openLightbox(src, title) {
    document.getElementById('lightbox-img').src = src;
    document.getElementById('lightbox-title').textContent = title;
    document.getElementById('lightbox').classList.remove('hidden');
    document.body.style.overflow = 'hidden';
    const mapEl = document.getElementById('prospect-map');
    if (mapEl) mapEl.style.zIndex = '0';
}
function closeLightbox() {
    document.getElementById('lightbox').classList.add('hidden');
    document.body.style.overflow = '';
    const mapEl = document.getElementById('prospect-map');
    if (mapEl) mapEl.style.zIndex = '';
}
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') closeLightbox();
});
</script>
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"/>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
const defaultLat = {{ $prospect->latitude ?: -2.5 }};
const defaultLng = {{ $prospect->longitude ?: 118.0 }};
const hasCoord   = {{ ($prospect->latitude && $prospect->longitude) ? 'true' : 'false' }};

const odps = @json($odps);

const map = L.map('prospect-map', { scrollWheelZoom: true })
    .setView([defaultLat, defaultLng], hasCoord ? 16 : 5);

L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
    attribution: '© OpenStreetMap'
}).addTo(map);

const prospectIcon = L.divIcon({
    className: '',
    html: '<div style="width:14px;height:14px;background:#ef4444;border:2px solid #fff;border-radius:50%;box-shadow:0 0 0 2px #ef4444"></div>',
    iconSize: [14, 14], iconAnchor: [7, 7]
});

const odpIcon = L.divIcon({
    className: '',
    html: '<div style="width:12px;height:12px;background:#3b82f6;border:2px solid #fff;border-radius:50%;box-shadow:0 0 0 2px #3b82f6"></div>',
    iconSize: [12, 12], iconAnchor: [6, 6]
});

const odpNearIcon = L.divIcon({
    className: '',
    html: '<div style="width:16px;height:16px;background:#16a34a;border:2px solid #fff;border-radius:50%;box-shadow:0 0 0 3px #16a34a"></div>',
    iconSize: [16, 16], iconAnchor: [8, 8]
});

let prospectMarker = null;
if (hasCoord) {
    prospectMarker = L.marker([defaultLat, defaultLng], { icon: prospectIcon })
        .addTo(map)
        .bindPopup('<strong>{{ addslashes($prospect->name) }}</strong><br><span style="font-size:11px;color:#6b7280">{{ addslashes(Str::limit($prospect->address, 60)) }}</span>');
}

const odpMarkers = {};
odps.forEach(odp => {
    const free = odp.capacity - odp.used;
    const marker = L.marker([odp.lat, odp.lng], { icon: odpIcon })
        .addTo(map)
        .bindPopup(
            `<strong style="font-size:12px">${odp.name}</strong><br>` +
            `<span style="font-size:11px;color:#6b7280">Kapasitas: ${odp.used}/${odp.capacity} &bull; Sisa: ${free}</span>`
        );
    odpMarkers[odp.id] = marker;
});

function haversine(lat1, lng1, lat2, lng2) {
    const R = 6371, dLat = (lat2-lat1)*Math.PI/180, dLng = (lng2-lng1)*Math.PI/180;
    const a = Math.sin(dLat/2)**2 + Math.cos(lat1*Math.PI/180)*Math.cos(lat2*Math.PI/180)*Math.sin(dLng/2)**2;
    return R * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1-a));
}

let nearestLine = null;
async function showNearestOdp() {
    if (!hasCoord || odps.length === 0) return;

    const btn = document.getElementById('btn-nearest-odp');
    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Mencari...';

    odps.forEach(o => odpMarkers[o.id]?.setIcon(odpIcon));
    if (nearestLine) { map.removeLayer(nearestLine); nearestLine = null; }

    let nearest = null, minDist = Infinity;
    odps.forEach(odp => {
        const d = haversine(defaultLat, defaultLng, odp.lat, odp.lng);
        if (d < minDist) { minDist = d; nearest = odp; }
    });
    if (!nearest) { btn.disabled = false; btn.innerHTML = '<i class="fas fa-location-crosshairs"></i> Cari ODP Terdekat'; return; }

    odpMarkers[nearest.id].setIcon(odpNearIcon).openPopup();

    let distLabel = minDist < 1 ? (minDist * 1000).toFixed(0) + ' m' : minDist.toFixed(2) + ' km';
    distLabel += ' (garis lurus)';

    try {
        const url = `https://router.project-osrm.org/route/v1/driving/${defaultLng},${defaultLat};${nearest.lng},${nearest.lat}?overview=full&geometries=geojson`;
        const res = await fetch(url, { signal: AbortSignal.timeout(8000) });
        const json = await res.json();
        if (json.routes && json.routes[0]) {
            const coords = json.routes[0].geometry.coordinates.map(c => [c[1], c[0]]);
            nearestLine = L.polyline(coords, { color: '#16a34a', weight: 3, opacity: 0.85 }).addTo(map);
            const km = (json.routes[0].distance / 1000).toFixed(2);
            distLabel = km + ' km (via jalan)';
        } else {
            throw new Error('no route');
        }
    } catch {
        nearestLine = L.polyline([[defaultLat, defaultLng], [nearest.lat, nearest.lng]], {
            color: '#16a34a', weight: 2, dashArray: '6,6', opacity: 0.8
        }).addTo(map);
    }

    map.fitBounds(nearestLine.getBounds(), { padding: [50, 50] });

    document.getElementById('nearest-odp-name').textContent = nearest.name;
    document.getElementById('nearest-odp-dist').textContent = distLabel;
    document.getElementById('nearest-odp-badge').classList.remove('hidden');

    btn.disabled = false;
    btn.innerHTML = '<i class="fas fa-location-crosshairs"></i> Cari ODP Terdekat';
}
</script>
@endsection
