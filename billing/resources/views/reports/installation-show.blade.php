@extends('layouts.app')
@section('title', 'Detail Laporan Pemasangan')
@section('breadcrumb')
<a href="{{ route('reports.index') }}" class="text-gray-400 hover:text-gray-600">Laporan</a>
<span class="mx-2 text-gray-300">/</span>
<a href="{{ route('reports.installation') }}" class="text-gray-400 hover:text-gray-600">Laporan Pemasangan</a>
<span class="mx-2 text-gray-300">/</span>
<span class="text-gray-600">{{ $ticket->ticket_number }}</span>
@endsection

@section('content')
@php $p = $ticket->prospect; @endphp
<div class="space-y-4 max-w-4xl">

    {{-- Header --}}
    <div class="flex items-center justify-between flex-wrap gap-3">
        <h1 class="text-xl font-bold text-gray-800">Detail Laporan Pemasangan</h1>
        <a href="{{ route('reports.installation') }}"
           class="inline-flex items-center gap-1.5 px-3 py-2 bg-white border border-gray-200 text-gray-600 text-xs font-medium rounded-lg hover:bg-gray-50 transition-colors">
            <i class="fas fa-arrow-left"></i> Kembali
        </a>
    </div>

    {{-- Info bar --}}
    <div class="flex items-center gap-3 flex-wrap">
        <span class="font-mono text-xs font-bold text-gray-700 bg-gray-100 px-2.5 py-1 rounded-lg">{{ $ticket->ticket_number }}</span>
        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-700">
            <i class="fas fa-flag-checkered mr-1.5" style="font-size:9px"></i> Closed
        </span>
        <span class="text-xs text-gray-400">Dibuat {{ $ticket->created_at->format('d M Y, H:i') }} oleh {{ $ticket->createdBy->name ?? '—' }}</span>
        @if($ticket->closed_at)
        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-medium bg-green-50 text-green-700 border border-green-200">
            <i class="fas fa-check-circle" style="font-size:9px"></i> Ditutup {{ $ticket->closed_at->format('d M Y, H:i') }}
        </span>
        @endif
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">

        {{-- Informasi Pribadi --}}
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm">
            <div class="px-5 py-3.5 border-b border-gray-100">
                <h3 class="text-sm font-semibold text-gray-800"><i class="fas fa-user mr-2 text-blue-500"></i>Informasi Pelanggan</h3>
            </div>
            <div class="px-5 py-4 space-y-3 text-sm">
                <div class="flex justify-between">
                    <span class="text-gray-500">Nama</span>
                    <span class="font-medium text-gray-800">{{ $p->name ?? '—' }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-gray-500">WhatsApp</span>
                    <span class="text-gray-700">{{ $p->whatsapp ?? '—' }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-gray-500">Email</span>
                    <span class="text-gray-700">{{ $p->email ?? '—' }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-gray-500">No. KTP</span>
                    <span class="text-gray-700">{{ $p->id_card ?? '—' }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-gray-500">Zona</span>
                    <span class="text-gray-700">{{ $p->zone->name ?? '—' }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-gray-500">Paket</span>
                    @if($p?->package)
                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-blue-50 text-blue-700">{{ $p->package->name }}</span>
                    @else
                    <span class="text-gray-400">—</span>
                    @endif
                </div>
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
                    <span class="text-gray-700">{{ $p->address ?? '—' }}</span>
                </div>
                @if($p?->latitude && $p?->longitude)
                <div class="flex justify-between">
                    <span class="text-gray-500">Koordinat</span>
                    <a href="https://maps.google.com/?q={{ $p->latitude }},{{ $p->longitude }}" target="_blank"
                       class="text-blue-600 hover:underline text-xs">
                        <i class="fas fa-map-pin mr-1"></i>{{ number_format($p->latitude,5) }}, {{ number_format($p->longitude,5) }}
                    </a>
                </div>
                @endif
                <div class="flex justify-between">
                    <span class="text-gray-500">ODP</span>
                    <span class="text-gray-700">{{ $p?->odp->name ?? '—' }}</span>
                </div>
                @if($p?->notes)
                <div>
                    <span class="text-gray-500 block mb-1">Catatan</span>
                    <span class="text-gray-700 text-xs">{{ $p->notes }}</span>
                </div>
                @endif
            </div>
        </div>

        {{-- Penugasan --}}
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm">
            <div class="px-5 py-3.5 border-b border-gray-100">
                <h3 class="text-sm font-semibold text-gray-800"><i class="fas fa-users mr-2 text-purple-500"></i>Penugasan</h3>
            </div>
            <div class="px-5 py-4 space-y-3 text-sm">
                <div class="flex justify-between">
                    <span class="text-gray-500">Sales</span>
                    <span class="text-gray-700">{{ $p?->sales_display ?? '—' }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-gray-500">Disetujui oleh</span>
                    <span class="text-gray-700">{{ $p?->approvedBy->name ?? '—' }}</span>
                </div>
                @if($p?->approved_at)
                <div class="flex justify-between">
                    <span class="text-gray-500">Tanggal Approve</span>
                    <span class="text-gray-700">{{ $p->approved_at->format('d M Y, H:i') }}</span>
                </div>
                @endif
                <div>
                    <span class="text-gray-500 block mb-2">Teknisi Pemasangan</span>
                    <div class="flex flex-wrap gap-1.5">
                        @forelse($ticket->technicians as $tech)
                        <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-medium bg-purple-50 text-purple-700 border border-purple-200">
                            <i class="fas fa-user-cog" style="font-size:9px"></i> {{ $tech->name }}
                        </span>
                        @empty
                        <span class="text-gray-400 text-xs">—</span>
                        @endforelse
                    </div>
                </div>
            </div>
        </div>

        {{-- Foto Dokumen --}}
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm">
            <div class="px-5 py-3.5 border-b border-gray-100">
                <h3 class="text-sm font-semibold text-gray-800"><i class="fas fa-images mr-2 text-orange-500"></i>Foto Dokumen</h3>
            </div>
            <div class="px-5 py-4 space-y-3">
                @if($p?->id_card_photo)
                <button type="button" onclick="openLightbox('{{ $p->id_card_photo_url }}', 'Foto KTP')"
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

                @if($p?->house_photo)
                <button type="button" onclick="openLightbox('{{ $p->house_photo_url }}', 'Foto Rumah')"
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

    {{-- Data Teknis --}}
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm">
        <div class="px-5 py-3.5 border-b border-gray-100">
            <h3 class="text-sm font-semibold text-gray-800"><i class="fas fa-network-wired mr-2 text-teal-500"></i>Data Teknis</h3>
        </div>
        <div class="px-5 py-4 grid grid-cols-1 sm:grid-cols-2 gap-x-8 gap-y-3 text-sm">
            <div class="flex justify-between">
                <span class="text-gray-500">PPPoE Username</span>
                <span class="font-mono text-gray-700 text-xs">{{ $p?->pppoe_username ?? '—' }}</span>
            </div>
            <div class="flex justify-between">
                <span class="text-gray-500">PPPoE Password</span>
                <span class="font-mono text-gray-700 text-xs">{{ $p?->pppoe_password ?? '—' }}</span>
            </div>
            <div class="flex justify-between">
                <span class="text-gray-500">IP Address</span>
                <span class="font-mono text-gray-700 text-xs">{{ $p?->ip_address ?? '—' }}</span>
            </div>
            <div class="flex justify-between">
                <span class="text-gray-500">Modem SN</span>
                <span class="font-mono text-gray-700 text-xs">{{ $p?->modem_sn ?? '—' }}</span>
            </div>
            <div class="flex justify-between">
                <span class="text-gray-500">MikroTik Device</span>
                <span class="text-gray-700">{{ $p?->mikrotikDevice->name ?? '—' }}</span>
            </div>
            <div class="flex justify-between">
                <span class="text-gray-500">OLT Device</span>
                <span class="text-gray-700">{{ $p?->oltDevice->name ?? '—' }}</span>
            </div>
            <div class="flex justify-between">
                <span class="text-gray-500">OLT Type / Port</span>
                <span class="text-gray-700">{{ $p?->olt_type ? $p->olt_type . ' / ' . ($p->olt_port ?? '—') : '—' }}</span>
            </div>
            <div class="flex justify-between">
                <span class="text-gray-500">OLT ONT ID</span>
                <span class="font-mono text-gray-700 text-xs">{{ $p?->olt_ont_id ?? '—' }}</span>
            </div>
            <div class="flex justify-between">
                <span class="text-gray-500">Tanggal Bergabung</span>
                <span class="text-gray-700">{{ $p?->join_date ? $p->join_date->format('d M Y') : '—' }}</span>
            </div>
            <div class="flex justify-between">
                <span class="text-gray-500">Tanggal Tagihan</span>
                <span class="text-gray-700">{{ $p?->billing_date ?? '—' }}</span>
            </div>
        </div>
    </div>

    {{-- Data Lapangan --}}
    @include('tickets.partials.field-photos')
    @include('tickets.partials.technician-rx')

    {{-- Barang Terpasang (dari input teknisi) --}}
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm">
        <div class="px-5 py-3.5 border-b border-gray-100 flex items-center justify-between">
            <h3 class="text-sm font-semibold text-gray-800"><i class="fas fa-box mr-2 text-blue-500"></i>Barang Terpasang</h3>
            <span class="text-xs text-gray-400">{{ $installedItems->count() }} item · {{ $installedItems->sum('quantity') }} unit</span>
        </div>
        <div class="px-5 py-4">
            @forelse($installedItems as $ti)
            <div class="flex items-start justify-between gap-2 py-2 {{ !$loop->last ? 'border-b border-gray-50' : '' }}">
                <div class="min-w-0">
                    <p class="text-sm font-medium text-gray-800">
                        {{ $ti->item?->name ?? '—' }}
                        <span class="text-xs text-gray-500 font-normal">× {{ $ti->quantity }}</span>
                        @if($ti->item?->category?->name)
                        <span class="ml-1 inline-block px-1.5 py-0.5 text-[10px] rounded bg-gray-100 text-gray-500">{{ $ti->item->category->name }}</span>
                        @endif
                    </p>
                    @if($ti->sn)<p class="text-[11px] text-gray-500 font-mono mt-0.5">SN: {{ $ti->sn }}</p>@endif
                    <p class="text-[11px] text-gray-400 mt-0.5">@if($ti->creator?->name){{ $ti->creator->name }} · @endif{{ $ti->created_at?->format('d M Y H:i') }}</p>
                </div>
            </div>
            @empty
            <div class="flex items-center gap-3 px-1 py-3 text-sm text-gray-400">
                <i class="fas fa-box-open text-gray-300"></i> Belum ada barang terpasang yang diinput teknisi.
            </div>
            @endforelse
        </div>
    </div>

    {{-- Catatan Teknisi --}}
    @if($ticket->technician_notes)
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm">
        <div class="px-5 py-3.5 border-b border-gray-100">
            <h3 class="text-sm font-semibold text-gray-800"><i class="fas fa-note-sticky mr-2 text-yellow-500"></i>Catatan Teknisi</h3>
        </div>
        <div class="px-5 py-4">
            <p class="text-sm text-gray-700">{{ $ticket->technician_notes }}</p>
        </div>
    </div>
    @endif

    {{-- Timeline Tiket --}}
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm">
        <div class="px-5 py-3.5 border-b border-gray-100">
            <h3 class="text-sm font-semibold text-gray-800"><i class="fas fa-clock-rotate-left mr-2 text-indigo-500"></i>Timeline Tiket</h3>
        </div>
        <div class="px-5 py-4 space-y-3 text-sm">
            <div class="flex items-center gap-3">
                <div class="w-7 h-7 rounded-full bg-blue-100 flex items-center justify-center shrink-0">
                    <i class="fas fa-plus text-blue-600" style="font-size:10px"></i>
                </div>
                <div>
                    <p class="text-gray-700 font-medium">Tiket Dibuat</p>
                    <p class="text-xs text-gray-400">{{ $ticket->created_at->format('d M Y, H:i') }} &mdash; {{ $ticket->createdBy->name ?? '—' }}</p>
                </div>
            </div>
            @if($ticket->activated_at)
            <div class="flex items-center gap-3">
                <div class="w-7 h-7 rounded-full bg-teal-100 flex items-center justify-center shrink-0">
                    <i class="fas fa-bolt text-teal-600" style="font-size:10px"></i>
                </div>
                <div>
                    <p class="text-gray-700 font-medium">Layanan Diaktifkan</p>
                    <p class="text-xs text-gray-400">{{ $ticket->activated_at->format('d M Y, H:i') }}</p>
                </div>
            </div>
            @endif
            @if($ticket->closed_at)
            <div class="flex items-center gap-3">
                <div class="w-7 h-7 rounded-full bg-green-100 flex items-center justify-center shrink-0">
                    <i class="fas fa-flag-checkered text-green-600" style="font-size:10px"></i>
                </div>
                <div>
                    <p class="text-gray-700 font-medium">Tiket Ditutup</p>
                    <p class="text-xs text-gray-400">{{ $ticket->closed_at->format('d M Y, H:i') }}</p>
                </div>
            </div>
            @endif
        </div>
    </div>

    {{-- Preview Map --}}
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm" style="position:relative;z-index:0;overflow:hidden">
        <div class="px-5 py-3.5 border-b border-gray-100 flex items-center justify-between flex-wrap gap-2">
            <div class="flex items-center gap-3">
                <h3 class="text-sm font-semibold text-gray-800"><i class="fas fa-map-marked-alt mr-2 text-red-500"></i>Lokasi di Peta</h3>
                @if($p?->latitude && $p?->longitude)
                <span id="nearest-odp-badge" class="hidden inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-medium bg-green-50 text-green-700 border border-green-200">
                    <i class="fas fa-circle-dot text-green-500" style="font-size:8px"></i>
                    <span id="nearest-odp-name"></span> &mdash; <span id="nearest-odp-dist"></span>
                </span>
                @endif
            </div>
            <div class="flex items-center gap-2">
                @if($p?->latitude && $p?->longitude)
                <button onclick="showNearestOdp()" id="btn-nearest-odp"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-blue-50 text-blue-700 text-xs font-medium rounded-lg hover:bg-blue-100 transition-colors border border-blue-200">
                    <i class="fas fa-location-crosshairs"></i> Cari ODP Terdekat
                </button>
                <a href="https://maps.google.com/?q={{ $p->latitude }},{{ $p->longitude }}" target="_blank"
                   class="inline-flex items-center gap-1 text-xs text-gray-500 hover:text-gray-700">
                    <i class="fas fa-external-link-alt"></i> Google Maps
                </a>
                @else
                <span class="text-xs text-gray-400"><i class="fas fa-info-circle mr-1"></i>Koordinat belum diatur</span>
                @endif
            </div>
        </div>
        <div id="ticket-map" class="w-full" style="height:360px"></div>
    </div>

    {{-- Lightbox --}}
    <div id="lightbox" onclick="closeLightbox()"
         class="hidden fixed inset-0 bg-black/75 flex items-center justify-center"
         style="padding:2rem;z-index:99999;">
        <div onclick="event.stopPropagation()"
             style="background:#1f2937;border-radius:12px;overflow:hidden;max-width:560px;width:100%;box-shadow:0 25px 50px rgba(0,0,0,.5)">
            <div style="display:flex;align-items:center;justify-content:space-between;padding:12px 16px;border-bottom:1px solid #374151">
                <span id="lightbox-title" style="color:#f9fafb;font-size:13px;font-weight:600"></span>
                <button onclick="closeLightbox()" style="color:#9ca3af;background:none;border:none;font-size:20px;cursor:pointer;line-height:1;padding:0 4px">&times;</button>
            </div>
            <div style="padding:12px;display:flex;align-items:center;justify-content:center;background:#111827">
                <img id="lightbox-img" src="" alt="" style="max-width:100%;max-height:65vh;object-fit:contain;border-radius:6px;display:block">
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
}
function closeLightbox() {
    document.getElementById('lightbox').classList.add('hidden');
    document.body.style.overflow = '';
}
document.addEventListener('keydown', e => { if (e.key === 'Escape') closeLightbox(); });
</script>

<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"/>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
const defaultLat = {{ $p?->latitude ?: -2.5 }};
const defaultLng = {{ $p?->longitude ?: 118.0 }};
const hasCoord   = {{ ($p?->latitude && $p?->longitude) ? 'true' : 'false' }};
const odps = @json($odps);

const map = L.map('ticket-map', { scrollWheelZoom: false })
    .setView([defaultLat, defaultLng], hasCoord ? 16 : 5);

L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
    attribution: '© OpenStreetMap'
}).addTo(map);

const prospectIcon = L.divIcon({
    className: '',
    html: '<div style="width:14px;height:14px;background:#ef4444;border:2px solid #fff;border-radius:50%;box-shadow:0 0 0 2px #ef4444"></div>',
    iconSize: [14,14], iconAnchor: [7,7]
});
const odpIcon = L.divIcon({
    className: '',
    html: '<div style="width:12px;height:12px;background:#3b82f6;border:2px solid #fff;border-radius:50%;box-shadow:0 0 0 2px #3b82f6"></div>',
    iconSize: [12,12], iconAnchor: [6,6]
});
const odpNearIcon = L.divIcon({
    className: '',
    html: '<div style="width:16px;height:16px;background:#16a34a;border:2px solid #fff;border-radius:50%;box-shadow:0 0 0 3px #16a34a"></div>',
    iconSize: [16,16], iconAnchor: [8,8]
});

if (hasCoord) {
    L.marker([defaultLat, defaultLng], { icon: prospectIcon })
        .addTo(map)
        .bindPopup('<strong>{{ addslashes($p?->name ?? '') }}</strong><br><span style="font-size:11px;color:#6b7280">{{ addslashes(Str::limit($p?->address ?? '', 60)) }}</span>')
        .openPopup();
}

const odpMarkers = {};
odps.forEach(odp => {
    const marker = L.marker([odp.lat, odp.lng], { icon: odpIcon })
        .addTo(map)
        .bindPopup(`<strong style="font-size:12px">${odp.name}</strong><br><span style="font-size:11px;color:#6b7280">Kapasitas: ${odp.used}/${odp.capacity}</span>`);
    odpMarkers[odp.id] = marker;
});

function haversine(lat1, lng1, lat2, lng2) {
    const R = 6371, dLat = (lat2-lat1)*Math.PI/180, dLng = (lng2-lng1)*Math.PI/180;
    const a = Math.sin(dLat/2)**2 + Math.cos(lat1*Math.PI/180)*Math.cos(lat2*Math.PI/180)*Math.sin(dLng/2)**2;
    return R * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1-a));
}

let nearestLine = null;
function showNearestOdp() {
    if (!hasCoord || odps.length === 0) return;
    odps.forEach(o => odpMarkers[o.id]?.setIcon(odpIcon));
    if (nearestLine) { map.removeLayer(nearestLine); nearestLine = null; }
    let nearest = null, minDist = Infinity;
    odps.forEach(odp => {
        const d = haversine(defaultLat, defaultLng, odp.lat, odp.lng);
        if (d < minDist) { minDist = d; nearest = odp; }
    });
    if (!nearest) return;
    odpMarkers[nearest.id].setIcon(odpNearIcon).openPopup();
    nearestLine = L.polyline([[defaultLat, defaultLng], [nearest.lat, nearest.lng]], {
        color: '#16a34a', weight: 2, dashArray: '6,6', opacity: 0.8
    }).addTo(map);
    map.fitBounds([[defaultLat, defaultLng], [nearest.lat, nearest.lng]], { padding: [50,50] });
    const dist = minDist < 1 ? (minDist*1000).toFixed(0)+' m' : minDist.toFixed(2)+' km';
    document.getElementById('nearest-odp-name').textContent = nearest.name;
    document.getElementById('nearest-odp-dist').textContent = dist;
    document.getElementById('nearest-odp-badge').classList.remove('hidden');
}
</script>
@endsection
