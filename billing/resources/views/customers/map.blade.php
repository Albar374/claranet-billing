@extends('layouts.app')
@section('title', 'Peta Pelanggan')
@section('breadcrumb')
<a href="{{ route('customers.index') }}" class="text-gray-400 hover:text-gray-600"><i class="fas fa-users mr-1"></i> Pelanggan</a>
<span class="mx-2 text-gray-300">/</span>
<span class="text-gray-600">Peta</span>
@endsection

@section('content')
<div class="space-y-4">

    <div class="flex items-center justify-between">
        <div>
            <h1 class="text-xl font-bold text-gray-800">Peta Jaringan</h1>
            <p class="text-xs text-gray-400 mt-0.5">{{ $customers->count() }} pelanggan &bull; {{ $odps->count() }} ODP</p>
        </div>
        <div class="flex items-center gap-2">
            <button id="btn-refresh-pppoe" onclick="fetchPppoeStatus()"
                    class="inline-flex items-center gap-1.5 px-3 py-2 bg-white border border-gray-200 text-gray-600 text-xs font-medium rounded-lg hover:bg-gray-50">
                <i id="icon-refresh" class="fas fa-wifi"></i>
                <span id="label-refresh">Cek PPPoE</span>
            </button>
            <button id="btn-toggle-legend" onclick="toggleLegend()"
                    class="inline-flex items-center gap-1.5 px-3 py-2 bg-white border border-gray-200 text-gray-600 text-xs font-medium rounded-lg hover:bg-gray-50">
                <i class="fas fa-layer-group"></i>
                <span>Legenda</span>
                <i id="legend-chevron" class="fas fa-chevron-up text-gray-400 text-xs transition-transform duration-200"></i>
            </button>
            <a href="{{ route('customers.index') }}" class="inline-flex items-center gap-1.5 px-3 py-2 bg-white border border-gray-200 text-gray-600 text-xs font-medium rounded-lg hover:bg-gray-50">
                <i class="fas fa-list"></i> Daftar Pelanggan
            </a>
        </div>
    </div>

    <!-- Legend -->
    <div id="map-legend" class="flex flex-wrap gap-x-4 gap-y-2 text-xs bg-white rounded-xl border border-gray-100 shadow-sm px-4 py-3">
        <span class="flex items-center gap-1.5 font-medium text-gray-500">Status:</span>
        <span class="flex items-center gap-1.5"><span class="w-3 h-3 rounded-full bg-green-500 inline-block"></span> Aktif</span>
        <span class="flex items-center gap-1.5"><span class="w-3 h-3 rounded-full bg-yellow-400 inline-block"></span> Pending</span>
        <span class="flex items-center gap-1.5"><span class="w-3 h-3 rounded-full bg-orange-500 inline-block"></span> Suspended</span>
        <span class="flex items-center gap-1.5"><span class="w-3 h-3 rounded-full bg-gray-400 inline-block"></span> Disconnected</span>
        <span class="mx-1 text-gray-200">|</span>
        <span class="flex items-center gap-1.5 font-medium text-gray-500">PPPoE:</span>
        <span class="flex items-center gap-1.5"><span class="w-3 h-3 rounded-full bg-green-400 border-2 border-green-700 inline-block"></span> Online</span>
        <span class="flex items-center gap-1.5"><span class="w-3 h-3 rounded-full bg-red-500 border-2 border-red-800 inline-block"></span> Offline</span>
        <span class="mx-1 text-gray-200">|</span>
        <span class="flex items-center gap-1.5 font-medium text-gray-500">Garis:</span>
        <span class="flex items-center gap-1.5">
            <span style="display:inline-block;width:18px;height:2px;background:#22c55e;border-radius:2px"></span> Online
        </span>
        <span class="flex items-center gap-1.5">
            <span style="display:inline-block;width:18px;height:2px;background:#ef4444;border-radius:2px"></span> Offline
        </span>
        <span class="flex items-center gap-1.5">
            <span style="width:10px;height:10px;background:#f59e0b;border:2px solid #b45309;border-radius:3px;display:inline-block"></span> ODP
        </span>
        <span class="flex items-center gap-1.5">
            <span style="width:10px;height:10px;background:#8b5cf6;border:2px solid #6d28d9;border-radius:3px;display:inline-block"></span> ODC
        </span>
        <span class="flex items-center gap-1.5">
            <span style="display:inline-block;width:18px;height:2px;background:#a78bfa;border-radius:2px"></span> ODP–ODC
        </span>
    </div>

    <!-- Map -->
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
        <div id="map" style="height: calc(100vh - 270px); min-height: 500px;"></div>
    </div>

</div>

@push('scripts')
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"/>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<style>
@keyframes spin { to { transform: rotate(360deg); } }
</style>
<script>
const PPPOE_URL    = '{{ route('customers.active-pppoe') }}';
const TR069_BASE   = '{{ url('genieacs/customer-device') }}';

const map = L.map('map').setView([-2.5, 118.0], 5);
L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
    attribution: '© OpenStreetMap contributors'
}).addTo(map);

const statusColors = {
    active:       '#22c55e',
    pending:      '#facc15',
    suspended:    '#f97316',
    disconnected: '#9ca3af'
};

const customers = @json($customers);
const odps      = @json($odps);
const odcs      = @json($odcs);

// Indexed lookup
const odpMap = {};
odps.forEach(o => { odpMap[o.id] = o; });
const odcMap = {};
odcs.forEach(o => { odcMap[o.id] = o; });

// Simpan marker & polyline per pppoe_username
const markerMap  = {};  // pppoe → { marker, statusColor }
const linesMap   = {};  // pppoe → [ polyline, ... ]

// ─── Icon helpers ────────────────────────────────────────────────────────────
function makeCustomerIcon(fillColor, borderColor, size = 14) {
    const fs = Math.round(size * 0.85);
    return L.divIcon({
        className: '',
        html: `<div style="width:${size+6}px;height:${size+6}px;border-radius:50%;background:${fillColor};border:2.5px solid ${borderColor};box-shadow:0 1px 5px rgba(0,0,0,.4);display:flex;align-items:center;justify-content:center">
                 <i class="fas fa-wifi" style="color:white;font-size:${fs}px;line-height:1"></i>
               </div>`,
        iconSize:   [size+6, size+6],
        iconAnchor: [(size+6)/2, (size+6)/2],
        popupAnchor:[0, -(size+6)/2 - 2]
    });
}

function makeOdcIcon(label) {
    return L.divIcon({
        className: '',
        html: `<div style="display:flex;flex-direction:column;align-items:center">
                 <div style="width:13px;height:13px;background:#8b5cf6;border:2px solid #6d28d9;border-radius:3px;box-shadow:0 1px 4px rgba(0,0,0,.4)"></div>
                 <div style="font-size:8px;font-weight:700;color:#6d28d9;white-space:nowrap;margin-top:1px;text-shadow:0 0 3px white">${label}</div>
               </div>`,
        iconSize:   [13, 24],
        iconAnchor: [6.5, 6.5],
        popupAnchor:[0, -14]
    });
}

function makeOdpIcon(label) {
    return L.divIcon({
        className: '',
        html: `<div style="display:flex;flex-direction:column;align-items:center">
                 <div style="width:11px;height:11px;background:#f59e0b;border:2px solid #b45309;border-radius:3px;box-shadow:0 1px 4px rgba(0,0,0,.4)"></div>
                 <div style="font-size:8px;font-weight:700;color:#92400e;white-space:nowrap;margin-top:1px;text-shadow:0 0 3px white">${label}</div>
               </div>`,
        iconSize:   [11, 22],
        iconAnchor: [5.5, 5.5],
        popupAnchor:[0, -12]
    });
}

function nodePopupHtml(name, type, address, photoUrl) {
    const color = type === 'ODC' ? '#8b5cf6' : '#f59e0b';
    const photo = photoUrl
        ? `<img src="${photoUrl}" alt="Foto ${name}" style="width:100%;max-height:120px;object-fit:cover;border-radius:8px;margin-top:6px;display:block">`
        : '';
    return `<div style="min-width:180px;font-size:12px">
        <div style="display:flex;align-items:center;gap:5px;margin-bottom:2px">
            <span style="display:inline-block;width:8px;height:8px;background:${color};border-radius:2px;flex-shrink:0"></span>
            <span style="font-weight:700;font-size:13px">${name}</span>
        </div>
        ${address ? `<div style="color:#6b7280;font-size:11px;margin-bottom:2px">${address}</div>` : ''}
        <div style="font-size:10px;color:#9ca3af">${type}</div>
        ${photo}
    </div>`;
}

// ─── Gambar ODC markers ──────────────────────────────────────────────────────
odcs.forEach(o => {
    const m = L.marker([o.lat, o.lng], { icon: makeOdcIcon(o.name), zIndexOffset: 400 }).addTo(map);
    m.bindTooltip(o.name, { permanent: false, direction: 'top' });
    m.bindPopup(nodePopupHtml(o.name, 'ODC', o.address, o.photo_url), { maxWidth: 220 });
});

// ─── Gambar ODP markers & garis ODP→ODC ──────────────────────────────────────
odps.forEach(o => {
    const m = L.marker([o.lat, o.lng], { icon: makeOdpIcon(o.name), zIndexOffset: 500 }).addTo(map);
    m.bindTooltip(o.name, { permanent: false, direction: 'top' });
    m.bindPopup(nodePopupHtml(o.name, 'ODP', o.address, o.photo_url), { maxWidth: 220 });

    const odc = odcMap[o.odc_id];
    if (odc) {
        L.polyline([[o.lat, o.lng], [odc.lat, odc.lng]], {
            color: '#a78bfa', weight: 1.5, opacity: 0.7, dashArray: '5 4'
        }).addTo(map);
    }
});

// ─── Gambar customer markers & polylines ─────────────────────────────────────
const bounds = [];

customers.forEach(c => {
    const statusColor = statusColors[c.status] || '#9ca3af';
    const marker = L.marker([c.lat, c.lng], {
        icon: makeCustomerIcon(statusColor, '#fff')
    }).addTo(map);

    const popupId   = `popup-tr069-${c.id}`;
    const hasTr069  = !!c.genieacs_device_id;

    marker.bindPopup(`
        <div style="min-width:220px;max-width:260px;font-size:12px">
            <div style="font-weight:700;font-size:13px;margin-bottom:2px">${c.name}</div>
            <div style="color:#6b7280;font-size:10px;margin-bottom:3px">${c.package} &bull; ${c.zone}</div>
            ${c.pppoe_username ? `<div style="font-size:10px;font-family:monospace;color:#7c3aed;margin-bottom:4px">${c.pppoe_username}</div>` : ''}
            ${c.phone ? `<div style="font-size:10px;margin-bottom:4px;color:#374151">💬 ${c.phone}</div>` : ''}

            ${hasTr069 ? `
            <div style="border-top:1px solid #e5e7eb;margin:6px 0 5px"></div>
            <div style="font-size:10px;font-weight:600;color:#4f46e5;margin-bottom:4px;display:flex;align-items:center;justify-content:space-between">
                <span>📡 TR-069</span>
                <span id="${popupId}-badge" style="font-weight:400;color:#9ca3af;font-family:monospace"></span>
            </div>
            <div id="${popupId}" style="font-size:10px;color:#6b7280;min-height:18px">
                <i class="fas fa-spinner" style="animation:spin 1s linear infinite"></i> Memuat…
            </div>
            ` : ''}

            <div style="margin-top:8px;display:flex;gap:6px;align-items:center">
                <a href="${c.url}" style="flex:1;display:block;padding:5px 0;background:#2563eb;color:white;border-radius:6px;font-size:11px;text-decoration:none;text-align:center;font-weight:600">
                    Lihat Detail
                </a>
                ${hasTr069 ? `<button onclick="refreshTr069(${c.id},'${popupId}')" style="padding:5px 8px;background:#eef2ff;color:#4f46e5;border:none;border-radius:6px;font-size:11px;cursor:pointer" title="Refresh TR-069">⚡</button>` : ''}
            </div>
        </div>
    `, { maxWidth: 280 });

    if (hasTr069) {
        marker.on('popupopen', () => fetchTr069(c.id, popupId));
    }

    bounds.push([c.lat, c.lng]);

    if (!c.pppoe_username) return;

    markerMap[c.pppoe_username] = { marker, statusColor };
    linesMap[c.pppoe_username]  = [];

    // Garis: ODP → pelanggan
    const odp = odpMap[c.odp_id];
    if (odp) {
        const line = L.polyline([[odp.lat, odp.lng], [c.lat, c.lng]], {
            color: '#9ca3af', weight: 1.5, opacity: 0.6, dashArray: '3 3'
        }).addTo(map);
        linesMap[c.pppoe_username].push(line);
    }
});

if (bounds.length > 0) map.fitBounds(bounds, { padding: [40, 40] });

// ─── Terapkan warna PPPoE ────────────────────────────────────────────────────
function applyPppoeColors(onlineSet) {
    let onlineCount = 0, offlineCount = 0;

    Object.entries(markerMap).forEach(([username, { marker, statusColor }]) => {
        const isOnline = onlineSet.has(username);
        isOnline ? onlineCount++ : offlineCount++;

        marker.setIcon(isOnline
            ? makeCustomerIcon(statusColor, '#16a34a', 16)
            : makeCustomerIcon('#ef4444',   '#991b1b', 16)
        );

        (linesMap[username] || []).forEach(line => {
            line.setStyle(isOnline
                ? { color: '#22c55e', weight: 2,   opacity: 0.75, dashArray: null }
                : { color: '#ef4444', weight: 2,   opacity: 0.85, dashArray: '6 3' }
            );
        });
    });

    document.getElementById('label-refresh').innerHTML =
        `<span style="color:#16a34a;font-weight:600">${onlineCount} on</span>`
        + ` / <span style="color:#ef4444;font-weight:600">${offlineCount} off</span>`;
    document.getElementById('icon-refresh').className = 'fas fa-wifi text-green-600';
}

// ─── TR-069 data di popup ────────────────────────────────────────────────────
function rxColor(v) {
    if (v == null) return '#9ca3af';
    return v >= -25 ? '#16a34a' : v >= -28 ? '#d97706' : '#dc2626';
}
function tempColor(v) {
    if (v == null) return '#9ca3af';
    const n = parseInt(v);
    return n > 70 ? '#dc2626' : n > 55 ? '#d97706' : '#374151';
}
function ponColor(p) {
    return p === 'GPON' ? '#7c3aed' : p === 'EPON' ? '#2563eb' : p === 'Ethernet' ? '#16a34a' : '#6b7280';
}

async function fetchTr069(customerId, elId, forceRefresh = false) {
    const el    = document.getElementById(elId);
    const badge = document.getElementById(elId + '-badge');
    if (!el) return;

    el.innerHTML = '<span style="color:#9ca3af"><i class="fas fa-spinner" style="animation:spin 1s linear infinite"></i> Memuat…</span>';

    const url = `${TR069_BASE}/${customerId}` + (forceRefresh ? '?refresh=1' : '');
    try {
        const res  = await fetch(url);
        const json = await res.json();

        if (!res.ok || json.error) {
            el.innerHTML = `<span style="color:#f87171">${json.error === 'no_device' ? 'Belum dikonfigurasi' : 'Tidak ditemukan'}</span>`;
            return;
        }

        const d = json.device;

        // Badge cache
        if (badge) {
            badge.textContent = json.cached ? '⚡cache' : '🔄live';
            badge.style.color = json.cached ? '#16a34a' : '#2563eb';
        }

        const rxVal  = d.rx_power && d.rx_power !== '-' ? parseFloat(d.rx_power) : null;
        const rows   = [
            d.serial    && d.serial    !== '-' ? `<div style="display:flex;justify-content:space-between;margin-bottom:2px"><span style="color:#9ca3af">SN</span><span style="font-family:monospace;font-weight:600;color:#374151">${d.serial}</span></div>` : '',
            d.model_class && d.model_class !== '-' ? `<div style="display:flex;justify-content:space-between;margin-bottom:2px"><span style="color:#9ca3af">Model</span><span style="font-weight:600;color:#374151">${d.model_class}</span></div>` : '',
            d.pon_type  && d.pon_type  !== '-' ? `<div style="display:flex;justify-content:space-between;margin-bottom:2px"><span style="color:#9ca3af">PON</span><span style="font-weight:600;color:${ponColor(d.pon_type)}">${d.pon_type}</span></div>` : '',
            rxVal != null ? `<div style="display:flex;justify-content:space-between;margin-bottom:2px"><span style="color:#9ca3af">RX Power</span><span style="font-family:monospace;font-weight:700;color:${rxColor(rxVal)}">${d.rx_power}</span></div>` : '',
            d.temperature && d.temperature !== '-' ? `<div style="display:flex;justify-content:space-between;margin-bottom:2px"><span style="color:#9ca3af">Suhu</span><span style="font-family:monospace;color:${tempColor(d.temperature)}">${d.temperature}</span></div>` : '',
            d.ssid      && d.ssid      !== '-' ? `<div style="display:flex;justify-content:space-between;margin-bottom:2px"><span style="color:#9ca3af">SSID</span><span style="color:#374151;max-width:140px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">${d.ssid}</span></div>` : '',
            d.pppoe_ip  && d.pppoe_ip  !== '-' ? `<div style="display:flex;justify-content:space-between"><span style="color:#9ca3af">IP PPPoE</span><span style="font-family:monospace;color:#374151">${d.pppoe_ip}</span></div>` : '',
        ].filter(Boolean).join('');

        el.innerHTML = rows || '<span style="color:#9ca3af">Tidak ada data</span>';
    } catch(e) {
        el.innerHTML = '<span style="color:#f87171">Gagal memuat</span>';
    }
}

function refreshTr069(customerId, elId) {
    fetchTr069(customerId, elId, true);
}

// ─── Toggle Legenda ──────────────────────────────────────────────────────────
function toggleLegend() {
    const legend  = document.getElementById('map-legend');
    const chevron = document.getElementById('legend-chevron');
    const hidden  = legend.style.display === 'none';
    legend.style.display = hidden ? '' : 'none';
    chevron.style.transform = hidden ? '' : 'rotate(180deg)';
}

// ─── Fetch PPPoE aktif ───────────────────────────────────────────────────────
async function fetchPppoeStatus() {
    const btn  = document.getElementById('btn-refresh-pppoe');
    const icon = document.getElementById('icon-refresh');
    btn.disabled = true;
    icon.className = 'fas fa-spinner animate-spin';
    document.getElementById('label-refresh').textContent = 'Memuat…';

    try {
        const res  = await fetch(PPPOE_URL);
        const data = await res.json();
        applyPppoeColors(new Set(data.online || []));
    } catch (e) {
        icon.className = 'fas fa-exclamation-triangle text-red-500';
        document.getElementById('label-refresh').textContent = 'Gagal';
    } finally {
        btn.disabled = false;
    }
}

fetchPppoeStatus();
</script>
@endpush
@endsection
