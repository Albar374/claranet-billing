@extends('layouts.reseller-portal')
@section('title', 'Detail Antrian — ' . $prospect->name)
@section('header', 'Detail Antrian')

@section('content')
<div class="space-y-5" x-data="{ ticketModal: false }">

    <div class="flex items-center justify-between flex-wrap gap-3">
        <a href="{{ route('reseller.queue.index') }}" class="inline-flex items-center gap-2 px-3 py-1.5 bg-white text-gray-600 text-sm rounded-xl border border-gray-200 hover:bg-gray-50 transition-colors">
            <i class="fas fa-arrow-left text-xs"></i> Kembali ke Antrian
        </a>
        <button type="button" @click="ticketModal=true"
                class="inline-flex items-center gap-2 px-4 py-2 bg-green-600 text-white text-sm font-medium rounded-xl hover:bg-green-700 transition-colors">
            <i class="fas fa-paper-plane text-xs"></i> Ajukan Tiket Pemasangan
        </button>
    </div>

    @if(session('success'))<div class="px-4 py-2.5 bg-green-50 border border-green-200 text-green-700 text-sm rounded-xl">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="px-4 py-2.5 bg-red-50 border border-red-200 text-red-700 text-sm rounded-xl">{{ session('error') }}</div>@endif

    <div class="flex items-center gap-4">
        <div class="w-14 h-14 bg-green-100 rounded-2xl flex items-center justify-center text-green-600 font-bold text-2xl">
            {{ strtoupper(substr($prospect->name, 0, 1)) }}
        </div>
        <div>
            <h1 class="text-xl font-bold text-gray-800">{{ $prospect->name }}</h1>
            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-700">
                <i class="fas fa-check mr-1 text-[10px]"></i> Disetujui — Siap Instalasi
            </span>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">

        {{-- Informasi Pribadi --}}
        <div class="bg-white rounded-xl shadow-sm border border-gray-100">
            <div class="px-5 py-3.5 border-b border-gray-100">
                <h3 class="text-sm font-semibold text-gray-800"><i class="fas fa-user mr-2 text-blue-500"></i>Informasi Pribadi</h3>
            </div>
            <div class="px-5 py-4 space-y-3 text-sm">
                @foreach([
                    ['Nama', $prospect->name],
                    ['WhatsApp', $prospect->whatsapp],
                    ['Email', $prospect->email],
                    ['No. KTP', $prospect->id_card],
                ] as [$lbl, $val])
                <div class="flex justify-between gap-4">
                    <span class="text-gray-500 shrink-0">{{ $lbl }}</span>
                    <span class="text-gray-800 text-right">{{ $val ?? '—' }}</span>
                </div>
                @endforeach
                @if($prospect->pppoe_username)
                <div class="pt-2 border-t border-gray-100">
                    <p class="text-xs text-gray-400 mb-1.5">Koneksi PPPoE</p>
                    <div class="flex justify-between gap-4">
                        <span class="text-gray-500 shrink-0">Username</span>
                        <span class="text-gray-800 font-mono text-right text-xs">{{ $prospect->pppoe_username }}</span>
                    </div>
                    <div class="flex justify-between gap-4 mt-1.5">
                        <span class="text-gray-500 shrink-0">Password</span>
                        <span class="text-gray-800 font-mono text-right text-xs">{{ $prospect->pppoe_password }}</span>
                    </div>
                </div>
                @endif
            </div>
        </div>

        {{-- Paket & Koneksi --}}
        <div class="bg-white rounded-xl shadow-sm border border-gray-100">
            <div class="px-5 py-3.5 border-b border-gray-100">
                <h3 class="text-sm font-semibold text-gray-800"><i class="fas fa-box mr-2 text-green-500"></i>Paket & Koneksi</h3>
            </div>
            <div class="px-5 py-4 space-y-3 text-sm">
                @if($prospect->package)
                <div class="bg-blue-50 rounded-xl p-4">
                    <p class="font-semibold text-blue-800">{{ $prospect->package->name }}</p>
                    <p class="text-blue-700 font-bold text-lg mt-1">Rp {{ number_format($prospect->package->price, 0, ',', '.') }}<span class="text-blue-500 text-sm font-normal">/bln</span></p>
                </div>
                @endif
                @foreach([
                    ['Zona', $prospect->zone?->name],
                    ['Jenis Koneksi', $prospect->connection_type ? strtoupper($prospect->connection_type) : null],
                    ['Tgl Tagihan', 'Tanggal ' . $prospect->billing_date],
                ] as [$lbl, $val])
                <div class="flex justify-between gap-4">
                    <span class="text-gray-500 shrink-0">{{ $lbl }}</span>
                    <span class="text-gray-800 text-right">{{ $val ?? '—' }}</span>
                </div>
                @endforeach
                @if($prospect->suggested_customer_id)
                <div class="flex justify-between gap-4">
                    <span class="text-gray-500 shrink-0">ID Pelanggan</span>
                    <span class="font-mono text-xs text-green-700 bg-green-50 px-1.5 py-0.5 rounded">{{ $prospect->suggested_customer_id }}</span>
                </div>
                @endif
            </div>
        </div>

        {{-- Alamat & Lokasi --}}
        <div class="bg-white rounded-xl shadow-sm border border-gray-100">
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
                    <a href="https://maps.google.com/?q={{ $prospect->latitude }},{{ $prospect->longitude }}" target="_blank" class="text-blue-600 hover:underline text-xs">
                        <i class="fas fa-map-pin mr-1"></i>{{ number_format($prospect->latitude,5) }}, {{ number_format($prospect->longitude,5) }}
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
        <div class="bg-white rounded-xl shadow-sm border border-gray-100">
            <div class="px-5 py-3.5 border-b border-gray-100">
                <h3 class="text-sm font-semibold text-gray-800"><i class="fas fa-users mr-2 text-purple-500"></i>Proses & Penugasan</h3>
            </div>
            <div class="px-5 py-4 space-y-3 text-sm">
                <div class="flex justify-between gap-4">
                    <span class="text-gray-500 shrink-0">Didaftarkan oleh</span>
                    <span class="text-gray-700 text-right">{{ $prospect->createdBy?->name ?? '—' }}</span>
                </div>
                <div class="flex justify-between gap-4">
                    <span class="text-gray-500 shrink-0">Sales</span>
                    <span class="text-gray-700 text-right">{{ $prospect->sales_display ?? '—' }}</span>
                </div>
                <div class="flex justify-between gap-4">
                    <span class="text-gray-500 shrink-0">Teknisi</span>
                    <span class="text-gray-700 text-right">{{ $prospect->technician?->name ?? '—' }}</span>
                </div>
                @if($prospect->approved_at)
                <div class="flex justify-between gap-4">
                    <span class="text-gray-500 shrink-0">Disetujui oleh</span>
                    <span class="text-gray-700 text-right">{{ $prospect->approvedBy?->name ?? '—' }}</span>
                </div>
                <div class="flex justify-between gap-4">
                    <span class="text-gray-500 shrink-0">Tanggal Disetujui</span>
                    <span class="text-gray-700 text-right">{{ $prospect->approved_at->format('d M Y, H:i') }}</span>
                </div>
                @endif
            </div>
        </div>

        {{-- Foto Dokumen --}}
        <div class="bg-white rounded-xl shadow-sm border border-gray-100">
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
                    <div><p class="text-sm font-medium text-gray-800">Foto KTP</p><p class="text-xs text-gray-400">Klik untuk lihat foto</p></div>
                    <i class="fas fa-eye text-gray-400 ml-auto text-sm"></i>
                </button>
                @else
                <div class="w-full flex items-center gap-3 px-4 py-3 bg-gray-50 border border-dashed border-gray-200 rounded-xl">
                    <div class="w-9 h-9 rounded-lg bg-gray-100 flex items-center justify-center shrink-0"><i class="fas fa-id-card text-gray-400 text-sm"></i></div>
                    <p class="text-sm text-gray-400">Foto KTP belum diupload</p>
                </div>
                @endif

                @if($prospect->house_photo)
                <button type="button" onclick="openLightbox('{{ $prospect->house_photo_url }}', 'Foto Rumah')"
                        class="w-full flex items-center gap-3 px-4 py-3 bg-gray-50 hover:bg-orange-50 border border-gray-200 hover:border-orange-300 rounded-xl transition-colors text-left">
                    <div class="w-9 h-9 rounded-lg bg-orange-100 flex items-center justify-center shrink-0">
                        <i class="fas fa-house text-orange-600 text-sm"></i>
                    </div>
                    <div><p class="text-sm font-medium text-gray-800">Foto Rumah</p><p class="text-xs text-gray-400">Klik untuk lihat foto</p></div>
                    <i class="fas fa-eye text-gray-400 ml-auto text-sm"></i>
                </button>
                @else
                <div class="w-full flex items-center gap-3 px-4 py-3 bg-gray-50 border border-dashed border-gray-200 rounded-xl">
                    <div class="w-9 h-9 rounded-lg bg-gray-100 flex items-center justify-center shrink-0"><i class="fas fa-house text-gray-400 text-sm"></i></div>
                    <p class="text-sm text-gray-400">Foto Rumah belum diupload</p>
                </div>
                @endif
            </div>
        </div>

    </div>

    {{-- Peta --}}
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

    {{-- Buat Tiket Modal --}}
    <div x-show="ticketModal" style="display:none" class="fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4" @click.self="ticketModal=false">
        <div class="bg-white rounded-xl shadow-xl w-full max-w-sm" x-data="technicianPicker()" x-init="init()">
            <div class="flex items-center justify-between px-4 py-3 border-b border-gray-100">
                <h3 class="font-semibold text-gray-800 text-sm"><i class="fas fa-paper-plane mr-1.5 text-green-600"></i>Ajukan Tiket Pemasangan</h3>
                <button @click="ticketModal=false" class="text-gray-400 hover:text-gray-600 text-lg leading-none">&times;</button>
            </div>
            <form method="POST" action="{{ route('reseller.queue.ticket', $prospect) }}">
                @csrf
                <div class="px-5 py-4 space-y-3">
                    <div class="rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-800">
                        <i class="fas fa-info-circle mr-1"></i>
                        Permintaan tiket akan dikirim ke admin untuk disetujui. Tiket baru aktif setelah admin menyetujui.
                    </div>
                    @if($prospect->suggested_customer_id)
                    <div class="rounded-lg border border-green-200 bg-green-50 px-3 py-2 text-xs text-green-800">
                        <i class="fas fa-id-badge mr-1"></i>
                        ID: <span class="font-mono font-semibold">{{ $prospect->suggested_customer_id }}</span>
                        @if($prospect->pppoe_username)
                        &rarr; PPPoE: <span class="font-mono">{{ $prospect->pppoe_username }}</span>
                        @endif
                    </div>
                    @endif
                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-1">Judul Tiket <span class="text-red-500">*</span></label>
                        <input type="text" name="title" required maxlength="200" value="Pemasangan - {{ $prospect->name }}"
                               class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-green-400">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-1">Deskripsi</label>
                        <textarea name="description" rows="2" class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-green-400 resize-none"></textarea>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-1">Prioritas</label>
                        <select name="priority" class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-green-400 bg-white">
                            <option value="low">Rendah</option>
                            <option value="medium" selected>Normal</option>
                            <option value="high">Tinggi</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-1">Pilih Teknisi</label>
                        <template x-for="id in selected" :key="id">
                            <input type="hidden" name="teknisi_ids[]" :value="id">
                        </template>
                        <div class="relative">
                            <button type="button" @click="showDropdown = !showDropdown" @click.outside="showDropdown = false"
                                    class="w-full flex items-center justify-between px-3 py-2 border border-gray-200 rounded-lg text-sm bg-white focus:outline-none focus:ring-2 focus:ring-green-400 text-left">
                                <span class="truncate" :class="selected.length ? 'text-gray-800' : 'text-gray-400'" x-text="label()"></span>
                                <i class="fas fa-chevron-down text-gray-400 text-xs ml-2 shrink-0"></i>
                            </button>
                            <div x-show="showDropdown" x-transition
                                 class="absolute left-0 right-0 mt-1 bg-white border border-gray-200 rounded-lg shadow-lg z-20 overflow-hidden max-h-44 overflow-y-auto">
                                @foreach($teknisi as $tek)
                                <label @click="toggle({{ $tek->id }})"
                                       class="flex items-center gap-2.5 px-3 py-2 hover:bg-gray-50 cursor-pointer text-sm text-gray-700 border-b border-gray-100 last:border-0">
                                    <div class="w-4 h-4 rounded border-2 flex items-center justify-center shrink-0"
                                         :class="isSelected({{ $tek->id }}) ? 'bg-green-600 border-green-600' : 'border-gray-300'">
                                        <i class="fas fa-check text-white" style="font-size:9px" x-show="isSelected({{ $tek->id }})"></i>
                                    </div>
                                    {{ $tek->name }}
                                </label>
                                @endforeach
                                @if($teknisi->isEmpty())
                                <p class="px-3 py-2 text-xs text-gray-400">Belum ada teknisi.
                                    <a href="{{ route('reseller.teknisi.index') }}" class="font-semibold hover:underline">Tambah dulu →</a>
                                </p>
                                @endif
                            </div>
                        </div>
                        <div x-show="selected.length > 0" class="flex flex-wrap gap-1.5 mt-2">
                            <template x-for="id in selected" :key="id">
                                <span class="inline-flex items-center gap-1 px-2 py-0.5 bg-green-50 text-green-700 border border-green-200 rounded-full text-xs">
                                    <span x-text="getName(id)"></span>
                                    <button type="button" @click="toggle(id)" class="hover:text-green-900 leading-none">&times;</button>
                                </span>
                            </template>
                        </div>
                    </div>
                </div>
                <div class="flex justify-end gap-2 px-5 pb-5">
                    <button type="button" @click="ticketModal=false" class="px-4 py-2 border border-gray-200 rounded-lg text-xs hover:bg-gray-50">Batal</button>
                    <button type="submit" class="px-4 py-2 bg-green-600 text-white rounded-lg text-xs font-semibold hover:bg-green-700">
                        <i class="fas fa-paper-plane mr-1"></i> Ajukan
                    </button>
                </div>
            </form>
        </div>
    </div>

    {{-- Lightbox --}}
    <div id="lightbox" onclick="closeLightbox()"
         class="hidden fixed inset-0 bg-black/75 flex items-center justify-center"
         style="padding:2rem;z-index:99999;">
        <div onclick="event.stopPropagation()"
             style="background:#1f2937;border-radius:12px;overflow:hidden;max-width:560px;width:100%;box-shadow:0 25px 50px rgba(0,0,0,.5)">
            <div style="display:flex;align-items:center;justify-content:space-between;padding:12px 16px;border-bottom:1px solid #374151">
                <span id="lightbox-title" style="color:#f9fafb;font-size:13px;font-weight:600"></span>
                <button onclick="closeLightbox()" style="color:#9ca3af;background:none;border:none;font-size:20px;cursor:pointer;line-height:1;padding:0 4px"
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
document.addEventListener('keydown', function(e) { if (e.key === 'Escape') closeLightbox(); });
</script>
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"/>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
const defaultLat = {{ $prospect->latitude ?: -2.5 }};
const defaultLng = {{ $prospect->longitude ?: 118.0 }};
const hasCoord   = {{ ($prospect->latitude && $prospect->longitude) ? 'true' : 'false' }};
const odps = @json($odps);

const map = L.map('prospect-map', { scrollWheelZoom: true }).setView([defaultLat, defaultLng], hasCoord ? 16 : 5);
L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { attribution: '© OpenStreetMap' }).addTo(map);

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
    L.marker([defaultLat, defaultLng], { icon: prospectIcon }).addTo(map)
        .bindPopup('<strong>{{ addslashes($prospect->name) }}</strong><br><span style="font-size:11px;color:#6b7280">{{ addslashes(Str::limit($prospect->address, 60)) }}</span>');
}

const odpMarkers = {};
odps.forEach(odp => {
    const free = odp.capacity - odp.used;
    odpMarkers[odp.id] = L.marker([odp.lat, odp.lng], { icon: odpIcon }).addTo(map)
        .bindPopup(`<strong style="font-size:12px">${odp.name}</strong><br><span style="font-size:11px;color:#6b7280">Kapasitas: ${odp.used}/${odp.capacity} &bull; Sisa: ${free}</span>`);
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
    btn.innerHTML = '<i class="fas fa-circle-notch fa-spin"></i> Mencari...';
    odps.forEach(o => odpMarkers[o.id]?.setIcon(odpIcon));
    if (nearestLine) { map.removeLayer(nearestLine); nearestLine = null; }

    let nearest = null, minDist = Infinity;
    odps.forEach(odp => {
        const d = haversine(defaultLat, defaultLng, odp.lat, odp.lng);
        if (d < minDist) { minDist = d; nearest = odp; }
    });
    if (!nearest) { resetBtn(btn); return; }

    odpMarkers[nearest.id].setIcon(odpNearIcon).openPopup();

    const osrmUrl = `https://router.project-osrm.org/route/v1/driving/${defaultLng},${defaultLat};${nearest.lng},${nearest.lat}?overview=full&geometries=geojson`;
    let routeDrawn = false;
    try {
        const res = await fetch(osrmUrl, { signal: AbortSignal.timeout(8000) });
        const data = await res.json();
        if (data.code === 'Ok' && data.routes?.length > 0) {
            const route = data.routes[0];
            const coords = route.geometry.coordinates.map(([lng, lat]) => [lat, lng]);
            const roadDist = route.distance;
            const distStr = roadDist < 1000 ? roadDist.toFixed(0) + ' m' : (roadDist/1000).toFixed(2) + ' km';
            nearestLine = L.polyline(coords, { color: '#16a34a', weight: 4, opacity: 0.85 }).addTo(map);
            map.fitBounds(nearestLine.getBounds(), { padding: [50,50] });
            updateBadge(nearest.name, distStr + ' (via jalan)');
            routeDrawn = true;
        }
    } catch (e) {}

    if (!routeDrawn) {
        nearestLine = L.polyline([[defaultLat,defaultLng],[nearest.lat,nearest.lng]], { color:'#16a34a', weight:2, dashArray:'6,6', opacity:0.8 }).addTo(map);
        map.fitBounds([[defaultLat,defaultLng],[nearest.lat,nearest.lng]], { padding:[50,50] });
        const distStr = minDist < 1 ? (minDist*1000).toFixed(0) + ' m' : minDist.toFixed(2) + ' km';
        updateBadge(nearest.name, distStr + ' (garis lurus)');
    }
    resetBtn(btn);
}
function updateBadge(name, dist) {
    document.getElementById('nearest-odp-name').textContent = name;
    document.getElementById('nearest-odp-dist').textContent = dist;
    document.getElementById('nearest-odp-badge').classList.remove('hidden');
}
function resetBtn(btn) {
    btn.disabled = false;
    btn.innerHTML = '<i class="fas fa-location-crosshairs"></i> Cari ODP Terdekat';
}
</script>
@push('scripts')
<script>
const teknisiOptions = @json($teknisi->map(fn($t) => ['id' => $t->id, 'name' => $t->name])->values());
document.addEventListener('alpine:init', () => {
    Alpine.data('technicianPicker', () => ({
        showDropdown: false,
        selected: [],
        options: teknisiOptions,
        init() {},
        toggle(id) {
            const idx = this.selected.indexOf(id);
            if (idx > -1) this.selected.splice(idx, 1);
            else this.selected.push(id);
        },
        isSelected(id) { return this.selected.indexOf(id) > -1; },
        label() {
            if (!this.selected.length) return '— Pilih Teknisi —';
            return this.options.filter(o => this.selected.includes(o.id)).map(o => o.name).join(', ');
        },
        getName(id) {
            const o = this.options.find(o => o.id === id);
            return o ? o.name : '';
        }
    }));
});
</script>
@endpush
@endsection
