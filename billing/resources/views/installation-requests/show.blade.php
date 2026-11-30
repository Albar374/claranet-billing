@extends('layouts.app')
@section('title', 'Detail Request Pemasangan')
@section('breadcrumb')
<a href="{{ route('installation-requests.index') }}" class="text-blue-600 hover:underline">
    <i class="fas fa-file-signature mr-1"></i> Request Pemasangan
</a>
<span class="mx-2 text-gray-300">/</span>
<span class="text-gray-600">{{ $installationRequest->name }}</span>
@endsection

@push('styles')
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"/>
@endpush

@section('content')
@php
    $req = $installationRequest;
    $hasMaps = (bool) $req->maps_pin;
    $lat = null; $lng = null;
    if ($hasMaps) {
        [$lat, $lng] = array_pad(explode(',', $req->maps_pin, 2), 2, null);
        $lat = is_numeric(trim((string)$lat)) ? (float) trim($lat) : null;
        $lng = is_numeric(trim((string)$lng)) ? (float) trim($lng) : null;
        $hasMaps = $lat !== null && $lng !== null;
    }

    [$bgStatus, $txtStatus, $labelStatus] = match($req->status) {
        'pending'   => ['bg-amber-100',  'text-amber-700',  'Pending'],
        'processed' => ['bg-green-100',  'text-green-700',  'Diproses'],
        'rejected'  => ['bg-red-100',    'text-red-600',    'Ditolak'],
        default     => ['bg-gray-100',   'text-gray-500',   ucfirst($req->status)],
    };
@endphp

<div class="space-y-5 max-w-5xl">

    {{-- Header --}}
    <div class="flex items-center justify-between flex-wrap gap-3">
        <div class="flex items-center gap-3">
            <a href="{{ route('installation-requests.index') }}"
               class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-lg bg-gray-100 text-gray-700 border border-gray-200 hover:bg-gray-200">
                <i class="fas fa-arrow-left"></i> Kembali
            </a>
            <span class="inline-flex items-center px-2.5 py-1 text-xs font-medium rounded-full {{ $bgStatus }} {{ $txtStatus }}">
                {{ $labelStatus }}
            </span>
        </div>
        <div class="flex items-center gap-2 flex-wrap">
            @if($req->status === 'pending')
            <a href="{{ route('prospects.create', ['from_request' => $req->id]) }}"
               class="inline-flex items-center gap-1.5 px-3 py-1.5 text-sm font-medium rounded-lg bg-blue-600 text-white hover:bg-blue-700 transition-colors">
                <i class="fas fa-user-plus"></i> Input ke Calon Pelanggan
            </a>
            <form id="pending-form" method="POST" action="{{ route('installation-requests.to-pending', $req) }}">
                @csrf
                <input type="hidden" name="notes" id="pending-form-notes">
                <button type="button" onclick="openPendingModal()"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 text-sm font-medium rounded-lg bg-amber-600 text-white hover:bg-amber-700 transition-colors">
                    <i class="fas fa-user-clock"></i> Pending
                </button>
            </form>
            @endif
            <form method="POST" action="{{ route('installation-requests.destroy', $req) }}"
                  onsubmit="return confirm('Hapus request {{ addslashes($req->name) }}?')">
                @csrf @method('DELETE')
                <button type="submit"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 text-sm font-medium rounded-lg bg-red-50 text-red-600 border border-red-200 hover:bg-red-100 transition-colors">
                    <i class="fas fa-trash"></i> Hapus
                </button>
            </form>
        </div>
    </div>

    @include('features.booking.admin._request-booking') {{-- BOOKING JADWAL PEMASANGAN --}}

    {{-- Detail + Map --}}
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">

        {{-- Info --}}
        <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-5 space-y-4">
            <h2 class="text-sm font-semibold text-gray-700 flex items-center gap-2">
                <i class="fas fa-file-signature text-blue-500"></i> Informasi Request
            </h2>

            <div class="space-y-3 text-sm">
                <div class="grid grid-cols-2 gap-x-4 gap-y-3">
                    <div>
                        <p class="text-xs text-gray-400 mb-0.5">Nama Lengkap</p>
                        <p class="font-semibold text-gray-800">{{ $req->name }}</p>
                    </div>
                    <div>
                        <p class="text-xs text-gray-400 mb-0.5">WhatsApp</p>
                        <a href="https://wa.me/{{ preg_replace('/\D/', '', $req->whatsapp) }}" target="_blank"
                           class="font-semibold text-green-600 hover:underline flex items-center gap-1">
                            <i class="fab fa-whatsapp text-xs"></i> {{ $req->whatsapp }}
                        </a>
                    </div>
                    @if($req->nik)
                    <div>
                        <p class="text-xs text-gray-400 mb-0.5">NIK</p>
                        <p class="font-mono text-gray-800">{{ $req->nik }}</p>
                    </div>
                    @endif
                    @if($req->email)
                    <div>
                        <p class="text-xs text-gray-400 mb-0.5">Email</p>
                        <p class="text-gray-700">{{ $req->email }}</p>
                    </div>
                    @endif
                    <div class="col-span-2">
                        <p class="text-xs text-gray-400 mb-0.5">Alamat</p>
                        <p class="text-gray-700 leading-relaxed">{{ $req->address ?? '—' }}</p>
                    </div>
                    <div>
                        <p class="text-xs text-gray-400 mb-0.5">Paket Diminati</p>
                        <p class="font-semibold text-gray-800">{{ $req->package?->name ?? '—' }}</p>
                        @if($req->package)
                        <p class="text-xs text-gray-400">Rp {{ number_format($req->package->price, 0, ',', '.') }}/bln</p>
                        @endif
                    </div>
                    <div>
                        <p class="text-xs text-gray-400 mb-0.5">Tanggal Request</p>
                        <p class="text-gray-700">{{ $req->created_at->format('d M Y, H:i') }}</p>
                    </div>
                    {{-- PENDAFTARAN ONLINE: hasil cek area saat mendaftar + link lacak status publik --}}
                    @if(!empty($req->coverage_status))
                    @php
                        $covInfo = \App\Services\Signup\SignupService::coverageInfo($req->coverage_status);
                        $covCls  = ['tercover' => 'bg-green-100 text-green-700', 'dekat' => 'bg-amber-100 text-amber-700'][$covInfo['status']] ?? 'bg-gray-100 text-gray-600';
                    @endphp
                    <div>
                        <p class="text-xs text-gray-400 mb-0.5">Cek Area (otomatis)</p>
                        <span class="inline-flex items-center gap-1 px-2 py-0.5 text-xs font-medium rounded-full {{ $covCls }}">
                            <i class="fas fa-map-location-dot"></i> {{ $covInfo['label'] }}
                        </span>
                    </div>
                    @endif
                    @if(!empty($req->track_token) && \Illuminate\Support\Facades\Route::has('signup.status'))
                    @php $trackLink = route('signup.status', $req->track_token); @endphp
                    <div class="{{ empty($req->coverage_status) ? 'col-span-2' : '' }}">
                        <p class="text-xs text-gray-400 mb-0.5">Link Lacak Status</p>
                        <div class="flex items-center gap-2">
                            <a href="{{ $trackLink }}" target="_blank" rel="noopener" class="text-xs text-blue-600 hover:underline truncate">
                                <i class="fas fa-route mr-0.5"></i> Buka halaman status
                            </a>
                            <button type="button" class="text-xs text-gray-400 hover:text-gray-600" title="Salin link"
                                    onclick="navigator.clipboard && navigator.clipboard.writeText(@js($trackLink)).then(() => { this.innerHTML = '<i class=\'fas fa-check text-green-500\'></i>'; })">
                                <i class="fas fa-copy"></i>
                            </button>
                        </div>
                    </div>
                    @endif
                    @if($req->creator)
                    <div class="col-span-2">
                        <p class="text-xs text-gray-400 mb-0.5">Sales / Pengirim</p>
                        <p class="font-semibold text-gray-800">
                            <i class="fas fa-user-tag text-blue-400 mr-1"></i>{{ $req->creator->name }}
                        </p>
                    </div>
                    @endif
                    @if($req->notes)
                    <div class="col-span-2">
                        <p class="text-xs text-gray-400 mb-0.5">Catatan</p>
                        <p class="text-gray-700 leading-relaxed">{{ $req->notes }}</p>
                    </div>
                    @endif
                </div>

                @if($hasMaps)
                <div class="pt-3 border-t border-gray-100 flex items-center gap-3 flex-wrap">
                    <span class="text-xs text-gray-400"><i class="fas fa-map-pin mr-1"></i>{{ number_format($lat, 6) }}, {{ number_format($lng, 6) }}</span>
                    <a href="https://www.google.com/maps?q={{ $lat }},{{ $lng }}" target="_blank"
                       class="inline-flex items-center gap-1 text-xs text-blue-600 hover:underline">
                        <i class="fab fa-google text-red-500"></i> Google Maps
                    </a>
                    <a href="https://www.openstreetmap.org/?mlat={{ $lat }}&mlon={{ $lng }}&zoom=17" target="_blank"
                       class="inline-flex items-center gap-1 text-xs text-blue-600 hover:underline">
                        <i class="fas fa-map text-blue-500"></i> OpenStreetMap
                    </a>
                </div>
                @endif
            </div>
        </div>

        {{-- Map --}}
        <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-5 flex flex-col">
            <h2 class="text-sm font-semibold text-gray-700 flex items-center gap-2 mb-3">
                <i class="fas fa-map-marker-alt text-red-500"></i> Lokasi Pelanggan
            </h2>
            @if($hasMaps)
            <div id="map" class="flex-1 rounded-xl border border-gray-200 min-h-[280px]"></div>
            @else
            <div class="flex-1 rounded-xl border border-dashed border-gray-200 flex flex-col items-center justify-center min-h-[200px] text-gray-400">
                <i class="fas fa-map-marker-slash text-3xl mb-2"></i>
                <p class="text-sm">Koordinat tidak tersedia</p>
            </div>
            @endif
        </div>
    </div>

    {{-- Foto --}}
    @if($req->id_card_photo || $req->house_photo)
    <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-5">
        <h2 class="text-sm font-semibold text-gray-700 flex items-center gap-2 mb-4">
            <i class="fas fa-camera text-blue-500"></i> Foto Pendukung
        </h2>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            @if($req->id_card_photo)
            <div>
                <p class="text-xs text-gray-400 mb-2"><i class="fas fa-id-card mr-1"></i>Foto KTP</p>
                <a href="{{ secure_file_url($req->id_card_photo) }}" target="_blank"
                   class="block rounded-xl overflow-hidden border border-gray-200 hover:border-blue-400 transition-colors">
                    <img src="{{ secure_file_url($req->id_card_photo) }}" alt="Foto KTP"
                         class="w-full max-h-56 object-cover"
                         onerror="this.parentElement.innerHTML='<div class=\'flex items-center justify-center h-32 text-gray-400 text-sm gap-2\'><i class=\'fas fa-image\'></i> Foto tidak tersedia</div>'">
                </a>
            </div>
            @endif
            @if($req->house_photo)
            <div>
                <p class="text-xs text-gray-400 mb-2"><i class="fas fa-house mr-1"></i>Foto Rumah</p>
                <a href="{{ secure_file_url($req->house_photo) }}" target="_blank"
                   class="block rounded-xl overflow-hidden border border-gray-200 hover:border-blue-400 transition-colors">
                    <img src="{{ secure_file_url($req->house_photo) }}" alt="Foto Rumah"
                         class="w-full max-h-56 object-cover"
                         onerror="this.parentElement.innerHTML='<div class=\'flex items-center justify-center h-32 text-gray-400 text-sm gap-2\'><i class=\'fas fa-image\'></i> Foto tidak tersedia</div>'">
                </a>
            </div>
            @endif
        </div>
    </div>
    @endif

    {{-- ODP Terdekat --}}
    @if($hasMaps)
    <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-5">
        <div class="flex items-center justify-between flex-wrap gap-3 mb-4">
            <h2 class="text-sm font-semibold text-gray-700 flex items-center gap-2">
                <i class="fas fa-tower-broadcast text-indigo-500"></i> ODP Terdekat
            </h2>
            <button id="btn-cek-odp" onclick="cekOdpTerdekat()"
                    class="inline-flex items-center gap-1.5 px-3 py-1.5 text-sm font-medium rounded-lg bg-indigo-600 text-white hover:bg-indigo-700 transition-colors">
                <i class="fas fa-magnifying-glass-location"></i> Cek ODP Terdekat
            </button>
        </div>

        <div id="odp-loading" class="hidden text-center py-8 text-gray-400 text-sm">
            <i class="fas fa-spinner fa-spin text-xl mb-2 block"></i> Mencari ODP terdekat…
        </div>
        <div id="odp-error" class="hidden text-center py-6 text-red-500 text-sm"></div>
        <div id="odp-empty" class="hidden text-center py-6 text-gray-400 text-sm">
            <i class="fas fa-circle-xmark text-2xl mb-2 block"></i> Tidak ada ODP aktif ditemukan.
        </div>

        <div id="odp-results" class="hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b border-gray-100 bg-gray-50">
                            <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Nama ODP</th>
                            <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 uppercase hidden sm:table-cell">Alamat</th>
                            <th class="px-3 py-2 text-center text-xs font-semibold text-gray-500 uppercase">Kapasitas</th>
                            <th class="px-3 py-2 text-center text-xs font-semibold text-gray-500 uppercase">Jarak</th>
                            <th class="px-3 py-2 text-center text-xs font-semibold text-gray-500 uppercase">Peta</th>
                        </tr>
                    </thead>
                    <tbody id="odp-tbody" class="divide-y divide-gray-100"></tbody>
                </table>
            </div>
        </div>
    </div>
    @endif

</div>

{{-- Modal Konfirmasi Pending --}}
<div id="pending-modal" class="hidden fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/50">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-md">
        <div class="flex items-center gap-3 px-6 py-4 border-b border-gray-100">
            <div class="w-9 h-9 rounded-full bg-amber-100 flex items-center justify-center flex-shrink-0">
                <i class="fas fa-user-clock text-amber-600"></i>
            </div>
            <div>
                <h3 class="font-semibold text-gray-800 text-sm">Pindahkan ke Pelanggan Pending</h3>
                <p class="text-xs text-gray-500 mt-0.5">{{ $req->name }}</p>
            </div>
        </div>
        <div class="px-6 py-4 space-y-3">
            <p class="text-sm text-gray-600">Data request akan dipindahkan ke daftar <strong>Pelanggan Pending</strong> untuk ditindaklanjuti nanti.</p>
            <div>
                <label class="block text-xs font-medium text-gray-700 mb-1">Catatan <span class="text-gray-400 font-normal">(opsional)</span></label>
                <textarea id="pending-modal-notes" rows="3" maxlength="500"
                          placeholder="Alasan pending, info tambahan, dll."
                          class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-amber-400 resize-none"></textarea>
                <p class="text-[11px] text-gray-400 mt-1">Catatan akan ditambahkan ke data calon pelanggan.</p>
            </div>
        </div>
        <div class="flex justify-end gap-2 px-6 py-4 border-t border-gray-100">
            <button type="button" onclick="closePendingModal()"
                    class="px-4 py-2 text-sm text-gray-600 border border-gray-200 rounded-lg hover:bg-gray-50">
                Batal
            </button>
            <button type="button" onclick="submitPending()"
                    class="px-4 py-2 text-sm font-medium bg-amber-600 text-white rounded-lg hover:bg-amber-700">
                <i class="fas fa-user-clock mr-1"></i> Ya, Pending
            </button>
        </div>
    </div>
</div>

@endsection

@push('scripts')
<script>
function openPendingModal() {
    document.getElementById('pending-modal-notes').value = '';
    document.getElementById('pending-modal').classList.remove('hidden');
    setTimeout(() => document.getElementById('pending-modal-notes').focus(), 100);
}
function closePendingModal() {
    document.getElementById('pending-modal').classList.add('hidden');
}
function submitPending() {
    document.getElementById('pending-form-notes').value = document.getElementById('pending-modal-notes').value.trim();
    document.getElementById('pending-form').submit();
}
document.addEventListener('keydown', e => { if (e.key === 'Escape') closePendingModal(); });
</script>
@if($hasMaps)
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
const reqLat = {{ $lat }};
const reqLng = {{ $lng }};

// Inisialisasi peta
const map = L.map('map').setView([reqLat, reqLng], 16);
L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
    attribution: '© OpenStreetMap'
}).addTo(map);

// Marker lokasi pelanggan
const reqIcon = L.divIcon({
    className: '',
    html: '<div style="background:#2563eb;width:14px;height:14px;border-radius:50%;border:3px solid #fff;box-shadow:0 2px 6px rgba(0,0,0,.4)"></div>',
    iconSize: [14, 14],
    iconAnchor: [7, 7],
});
L.marker([reqLat, reqLng], { icon: reqIcon })
    .addTo(map)
    .bindPopup('<b>{{ addslashes($req->name) }}</b><br>Lokasi pelanggan')
    .openPopup();

// ODP markers (akan ditambahkan saat cek ODP)
let odpMarkers = [];

function cekOdpTerdekat() {
    document.getElementById('btn-cek-odp').disabled = true;
    document.getElementById('btn-cek-odp').innerHTML = '<i class="fas fa-spinner fa-spin"></i> Mencari…';
    document.getElementById('odp-loading').classList.remove('hidden');
    document.getElementById('odp-error').classList.add('hidden');
    document.getElementById('odp-empty').classList.add('hidden');
    document.getElementById('odp-results').classList.add('hidden');

    fetch('{{ route('installation-requests.nearest-odp', $req) }}')
        .then(r => r.json())
        .then(data => {
            document.getElementById('odp-loading').classList.add('hidden');
            document.getElementById('btn-cek-odp').disabled = false;
            document.getElementById('btn-cek-odp').innerHTML = '<i class="fas fa-magnifying-glass-location"></i> Cek ODP Terdekat';

            if (data.error) {
                document.getElementById('odp-error').textContent = data.error;
                document.getElementById('odp-error').classList.remove('hidden');
                return;
            }
            if (!data.length) {
                document.getElementById('odp-empty').classList.remove('hidden');
                return;
            }

            // Hapus marker ODP lama
            odpMarkers.forEach(m => map.removeLayer(m));
            odpMarkers = [];

            const odpIcon = L.divIcon({
                className: '',
                html: '<div style="background:#7c3aed;width:12px;height:12px;border-radius:50%;border:3px solid #fff;box-shadow:0 2px 6px rgba(0,0,0,.4)"></div>',
                iconSize: [12, 12],
                iconAnchor: [6, 6],
            });

            const bounds = [[reqLat, reqLng]];
            const tbody = document.getElementById('odp-tbody');
            tbody.innerHTML = '';

            data.forEach((odp, i) => {
                const used = odp.customers_count ?? 0;
                const cap  = odp.capacity ?? 0;
                const sisa = cap - used;
                const pct  = cap > 0 ? Math.round(used / cap * 100) : 0;
                const barColor = pct >= 90 ? '#ef4444' : pct >= 70 ? '#f59e0b' : '#22c55e';

                // Row tabel
                tbody.insertAdjacentHTML('beforeend', `
                    <tr class="hover:bg-gray-50">
                        <td class="px-3 py-2">
                            <p class="font-semibold text-gray-800">${odp.name}</p>
                        </td>
                        <td class="px-3 py-2 text-gray-500 hidden sm:table-cell max-w-[200px]">
                            <span class="line-clamp-1 text-xs">${odp.address ?? '—'}</span>
                        </td>
                        <td class="px-3 py-2 text-center">
                            <p class="text-xs font-medium text-gray-700">${used}/${cap}</p>
                            <div style="height:4px;background:#e5e7eb;border-radius:9999px;width:60px;margin:3px auto">
                                <div style="height:4px;background:${barColor};border-radius:9999px;width:${pct}%"></div>
                            </div>
                            <p class="text-[10px] text-gray-400">${sisa} sisa</p>
                        </td>
                        <td class="px-3 py-2 text-center">
                            <span class="inline-flex items-center px-2 py-0.5 text-xs font-medium rounded-full ${odp.distance <= 0.5 ? 'bg-green-100 text-green-700' : odp.distance <= 2 ? 'bg-blue-100 text-blue-700' : 'bg-gray-100 text-gray-600'}">
                                ${odp.distance} km
                            </span>
                        </td>
                        <td class="px-3 py-2 text-center">
                            <button onclick="focusOdp(${odp.latitude},${odp.longitude},'${odp.name.replace(/'/g,"\\'")}',${i})"
                                    class="px-2 py-1 text-xs bg-indigo-50 text-indigo-600 rounded-lg hover:bg-indigo-100">
                                <i class="fas fa-location-dot"></i>
                            </button>
                        </td>
                    </tr>
                `);

                // Marker di peta
                if (odp.latitude && odp.longitude) {
                    bounds.push([odp.latitude, odp.longitude]);
                    const m = L.marker([odp.latitude, odp.longitude], { icon: odpIcon })
                        .addTo(map)
                        .bindPopup(`<b>${odp.name}</b><br>${odp.distance} km dari lokasi<br>${used}/${cap} port terpakai`);
                    odpMarkers.push(m);
                }
            });

            document.getElementById('odp-results').classList.remove('hidden');

            // Fit map ke semua marker
            if (bounds.length > 1) {
                map.fitBounds(bounds, { padding: [40, 40] });
            }
        })
        .catch(() => {
            document.getElementById('odp-loading').classList.add('hidden');
            document.getElementById('btn-cek-odp').disabled = false;
            document.getElementById('btn-cek-odp').innerHTML = '<i class="fas fa-magnifying-glass-location"></i> Cek ODP Terdekat';
            document.getElementById('odp-error').textContent = 'Gagal memuat data ODP. Coba lagi.';
            document.getElementById('odp-error').classList.remove('hidden');
        });
}

function focusOdp(lat, lng, name, idx) {
    map.setView([lat, lng], 17);
    if (odpMarkers[idx]) odpMarkers[idx].openPopup();
}
</script>
@endif
@endpush
