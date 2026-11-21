@extends('layouts.reseller-portal')
@section('title', 'Peta Jaringan')
@section('header', 'Infrastruktur — Peta Jaringan')

@push('styles')
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"/>
<style>
#network-map { height: 620px; width: 100%; z-index: 1; }
.leaflet-container { font-family: inherit; }

.line-odc-odp  { stroke-dasharray: 16 6; animation: flow-odc 2s linear infinite; }
.line-cust     { stroke-dasharray: 12 7; animation: flow-cust 1.4s linear infinite; }
.line-cust-sel { stroke-dasharray: 12 5; animation: flow-cust 0.7s linear infinite; }

@keyframes flow-odc  { from{stroke-dashoffset:0} to{stroke-dashoffset:-22} }
@keyframes flow-cust { from{stroke-dashoffset:0} to{stroke-dashoffset:-19} }

.leaflet-interactive:hover { stroke-opacity: 1 !important; }

#map-fullscreen-wrapper:fullscreen,
#map-fullscreen-wrapper:-webkit-full-screen,
#map-fullscreen-wrapper:-moz-full-screen {
    width: 100vw !important; height: 100vh !important; overflow: hidden !important;
}
#map-fullscreen-wrapper:fullscreen #network-map,
#map-fullscreen-wrapper:-webkit-full-screen #network-map,
#map-fullscreen-wrapper:-moz-full-screen #network-map {
    width: 100% !important; height: 100vh !important;
}
</style>
@endpush

@section('content')
<div class="space-y-4">

    {{-- Header --}}
    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Peta Jaringan</h1>
            <p class="text-gray-500 text-sm mt-1">Topologi ODC → ODP → Pelanggan</p>
        </div>
        <div class="flex gap-2 flex-wrap">
            <button id="btn-toggle-side" onclick="toggleSidePanel()"
                    class="inline-flex items-center gap-1.5 px-3 py-2 bg-white text-gray-700 text-sm font-medium rounded-xl border border-gray-200 hover:bg-gray-50">
                <i class="fas fa-list-ul"></i>
                <span class="text-xs">Legenda</span>
                <i id="chevron-side" class="fas fa-chevron-left text-xs text-gray-400" style="transition:transform .2s"></i>
            </button>
            <div class="relative" x-data="{open:false}">
                <button @click="open=!open" class="inline-flex items-center gap-2 px-3 py-2 bg-white text-gray-700 text-sm font-medium rounded-xl border border-gray-200 hover:bg-gray-50">
                    <i class="fas fa-plus"></i> Tambah ke Peta <i class="fas fa-chevron-down text-xs"></i>
                </button>
                <div x-show="open" @click.away="open=false" class="absolute right-0 mt-1 bg-white border border-gray-200 rounded-xl shadow-lg py-1 w-40 z-50">
                    <button onclick="setAddMode('odc')" class="w-full text-left px-4 py-2 text-sm text-gray-700 hover:bg-blue-50 hover:text-blue-700 flex items-center gap-2"><i class="fas fa-box-open w-4"></i> ODC</button>
                    <button onclick="setAddMode('odp')" class="w-full text-left px-4 py-2 text-sm text-gray-700 hover:bg-amber-50 hover:text-amber-700 flex items-center gap-2"><i class="fas fa-code-branch w-4"></i> ODP</button>
                </div>
            </div>
            <button id="btn-move" onclick="toggleMoveMode()"
                    class="inline-flex items-center gap-2 px-3 py-2 text-sm font-medium rounded-xl border border-gray-200 bg-white text-gray-700 hover:bg-purple-600 hover:text-white transition-colors">
                <i class="fas fa-up-down-left-right"></i> <span id="btn-move-label">Mode Geser</span>
            </button>
            <div id="pppoe-status-badge" onclick="fetchPppoe()"
                 class="inline-flex items-center gap-1.5 px-3 py-2 bg-white text-gray-400 text-xs font-medium rounded-xl border border-gray-200 cursor-pointer hover:bg-gray-50 select-none"
                 title="Klik untuk cek status PPPoE — auto refresh setiap 10 detik">
                <span id="pppoe-dot" class="w-2 h-2 rounded-full bg-gray-300 flex-shrink-0"></span>
                <span id="pppoe-label">PPPoE —</span>
                <span id="pppoe-countdown" class="text-gray-300 tabular-nums w-5 text-right">10s</span>
            </div>
            <button onclick="loadData()" class="inline-flex items-center gap-2 px-3 py-2 bg-white text-gray-700 text-sm font-medium rounded-xl border border-gray-200 hover:bg-gray-50">
                <i class="fas fa-rotate-right" id="icon-refresh"></i> Refresh
            </button>
            <button onclick="toggleFullscreen()" id="btn-fullscreen" class="inline-flex items-center gap-2 px-3 py-2 bg-white text-gray-700 text-sm font-medium rounded-xl border border-gray-200 hover:bg-gray-50">
                <i class="fas fa-expand" id="icon-fullscreen"></i>
            </button>
        </div>
    </div>

    {{-- Mode banner --}}
    <div id="banner-mode" class="hidden bg-blue-50 border border-blue-200 rounded-xl px-4 py-2.5 flex items-center justify-between">
        <p class="text-sm text-blue-700" id="banner-text"></p>
        <button onclick="cancelMode()" class="text-blue-500 hover:text-blue-700 text-sm font-medium">Batal</button>
    </div>
    <div id="banner-connect" class="hidden bg-green-50 border border-green-200 rounded-xl px-4 py-2.5 flex items-center justify-between">
        <p class="text-sm text-green-700" id="connect-text"></p>
        <button onclick="stopConnect()" class="text-green-600 hover:text-green-800 text-sm font-medium">Selesai</button>
    </div>

    <div class="flex gap-4">

        {{-- Side panel --}}
        <div id="side-panel" class="w-64 flex-shrink-0 space-y-3">

            {{-- Legend --}}
            <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
                <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide mb-3">Legenda</p>
                <div class="space-y-2 text-sm">
                    <div class="flex items-center gap-2">
                        <span class="w-5 h-5 rounded-lg flex-shrink-0 flex items-center justify-center text-white" style="background:#3b82f6;font-size:9px"><i class="fas fa-box-open"></i></span>
                        <span class="text-gray-700">ODC</span>
                    </div>
                    <div class="flex items-center gap-2">
                        <span class="w-5 h-5 rounded-lg flex-shrink-0 flex items-center justify-center text-white" style="background:#ef4444;font-size:9px"><i class="fas fa-box-open"></i></span>
                        <span class="text-gray-600 text-xs">ODC (semua ODP mati)</span>
                    </div>
                    <div class="flex items-center gap-2">
                        <span class="w-5 h-5 rounded-full flex-shrink-0 flex items-center justify-center text-white" style="background:#f59e0b;font-size:9px"><i class="fas fa-code-branch"></i></span>
                        <span class="text-gray-700">ODP</span>
                    </div>
                    <div class="flex items-center gap-2">
                        <span class="w-5 h-5 rounded-full flex-shrink-0 flex items-center justify-center text-white" style="background:#ef4444;font-size:9px"><i class="fas fa-code-branch"></i></span>
                        <span class="text-gray-600 text-xs">ODP (semua pelanggan offline)</span>
                    </div>
                    <hr class="border-gray-100 my-1">
                    <div class="flex items-center gap-2">
                        <span class="w-4 h-4 rounded-full" style="background:#22c55e"></span> <span class="text-gray-600">Aktif</span>
                    </div>
                    <div class="flex items-center gap-2">
                        <span class="w-4 h-4 rounded-full" style="background:#f97316"></span> <span class="text-gray-600">Suspended</span>
                    </div>
                    <div class="flex items-center gap-2">
                        <span class="w-4 h-4 rounded-full" style="background:#6b7280"></span> <span class="text-gray-600">Lainnya</span>
                    </div>
                    <hr class="border-gray-100 my-1">
                    <div class="flex items-center gap-2">
                        <span style="display:inline-block;width:20px;height:3px;background:#3b82f6;border-radius:2px"></span>
                        <span class="text-gray-600 text-xs">Garis ODC → ODP</span>
                    </div>
                    <div class="flex items-center gap-2">
                        <span style="display:inline-block;width:20px;height:3px;background:#94a3b8;border-radius:2px"></span>
                        <span class="text-gray-600 text-xs">Garis ODP → Pelanggan</span>
                    </div>
                    <hr class="border-gray-100 my-1">
                    <p class="text-xs font-semibold text-gray-400 uppercase tracking-wide">PPPoE</p>
                    <div class="flex items-center gap-2">
                        <span class="w-4 h-4 rounded-full border-2" style="background:#22c55e;border-color:#15803d"></span> <span class="text-gray-600 text-xs">Online</span>
                    </div>
                    <div class="flex items-center gap-2">
                        <span class="w-4 h-4 rounded-full border-2" style="background:#ef4444;border-color:#991b1b"></span> <span class="text-gray-600 text-xs">Offline</span>
                    </div>
                </div>
            </div>

            {{-- Stats --}}
            <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4 space-y-2">
                <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide mb-2">Statistik</p>
                <div class="flex justify-between text-sm"><span class="text-gray-500">ODC</span><span class="font-semibold" id="stat-odc">—</span></div>
                <div class="flex justify-between text-sm"><span class="text-gray-500">ODP</span><span class="font-semibold" id="stat-odp">—</span></div>
                <div class="flex justify-between text-sm"><span class="text-gray-500">Pelanggan di peta</span><span class="font-semibold" id="stat-cust">—</span></div>
                <div class="flex justify-between text-sm"><span class="text-gray-500">Terhubung ODP</span><span class="font-semibold text-green-600" id="stat-conn">—</span></div>
                <hr class="border-gray-100">
                <div class="flex justify-between text-sm"><span class="text-gray-500">PPPoE Online</span><span class="font-semibold text-green-600" id="stat-pppoe-on">—</span></div>
                <div class="flex justify-between text-sm"><span class="text-gray-500">PPPoE Offline</span><span class="font-semibold text-red-500" id="stat-pppoe-off">—</span></div>
            </div>

            {{-- ODP detail panel --}}
            <div id="odp-panel" class="hidden bg-white rounded-xl border border-amber-200 shadow-sm p-4 space-y-3">
                <div class="flex items-center justify-between">
                    <p class="text-sm font-bold text-amber-700"><i class="fas fa-code-branch mr-1"></i> <span id="odp-panel-name"></span></p>
                    <button onclick="deselectOdp()" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times text-xs"></i></button>
                </div>
                <div class="text-xs text-gray-500 space-y-1" id="odp-panel-info"></div>
                <button onclick="startConnect()"
                        class="w-full py-1.5 text-xs font-semibold bg-green-600 text-white rounded-lg hover:bg-green-700">
                    <i class="fas fa-link mr-1"></i> Hubungkan Pelanggan
                </button>
                <div>
                    <p class="text-xs font-semibold text-gray-500 mb-1">Pelanggan terhubung:</p>
                    <div id="odp-cust-list" class="space-y-1 max-h-48 overflow-y-auto"></div>
                </div>
            </div>
        </div>

        {{-- Map --}}
        <div class="flex-1">
            <div id="map-fullscreen-wrapper" class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
                <div id="network-map"></div>
            </div>
        </div>
    </div>
</div>

{{-- Modal tambah ODC/ODP di peta --}}
<div id="modal-place" class="hidden fixed inset-0 flex items-center justify-center p-4" style="z-index:9999;background:rgba(0,0,0,0.5)">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-md">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100">
            <h3 class="font-bold text-gray-800" id="modal-place-title">Tambah</h3>
            <button onclick="closePlaceModal()" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
        </div>
        <form id="form-place" method="POST" action="" class="p-6 space-y-3">
            @csrf
            <input type="hidden" name="latitude"  id="place_lat">
            <input type="hidden" name="longitude" id="place_lng">
            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Nama <span class="text-red-500">*</span></label>
                <input type="text" name="name" id="place_name" required
                       class="w-full px-3 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>
            {{-- ODP: pilih ODC induk --}}
            <div id="place_odc_wrap" class="hidden">
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">ODC Induk</label>
                <select name="odc_id" id="place_odc_id"
                        class="w-full px-3 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                    <option value="">— Tidak ada —</option>
                </select>
            </div>
            {{-- Kapasitas untuk ODC/ODP --}}
            <div id="place_cap_wrap" class="hidden">
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Kapasitas Port</label>
                <input type="number" name="capacity" value="8" min="1" id="place_capacity"
                       class="w-full px-3 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>
            <p class="text-xs font-mono text-gray-400" id="place_coords_display"></p>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="closePlaceModal()"
                        class="px-4 py-2 text-sm text-gray-600 border border-gray-200 rounded-xl hover:bg-gray-50">Batal</button>
                <button type="submit" class="px-4 py-2 text-sm bg-blue-600 text-white rounded-xl hover:bg-blue-700 font-medium">Simpan</button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
const CSRF          = document.querySelector('meta[name="csrf-token"]').content;
const URL_DATA      = '{{ route('reseller.infra.map.data') }}';
const URL_ASSIGN    = '{{ route('reseller.infra.map.assign') }}';
const URL_POS       = '{{ route('reseller.infra.map.position') }}';
const URL_ODC_STORE = '{{ route('reseller.infra.odc.store') }}';
const URL_ODP_STORE = '{{ route('reseller.infra.odp.store') }}';
const URL_PPPOE     = '{{ route('reseller.infra.map.pppoe') }}';

let map;
let odcLineLayer, lineLayer;
let odcLayer, odpLayer, custLayer, handleLayer;

let odpMarkers = {}, custMarkers = {}, odcMarkers = {};
let allData    = { odcs:[], odps:[], customers:[] };
let allLines   = [];
let selectedOdp     = null;
let addMode         = null;
let connectMode     = false;
let moveMode        = false;
let initialLoadDone = false;

// PPPoE state
let pppoeOnlineSet  = new Set();
let pppoeSessionData= {};
let pppoeFetching   = false;
let pppoeCountdown  = 10;
let countdownTimer  = null;

// ─── Init ─────────────────────────────────────────────────────────────────────
document.addEventListener('DOMContentLoaded', function() {
    map = L.map('network-map').setView([-2.5, 118.0], 5);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        attribution: '© OpenStreetMap', maxZoom: 19
    }).addTo(map);

    odcLineLayer = L.layerGroup().addTo(map);
    lineLayer    = L.layerGroup().addTo(map);
    odcLayer     = L.layerGroup().addTo(map);
    odpLayer     = L.layerGroup().addTo(map);
    custLayer    = L.layerGroup().addTo(map);
    handleLayer  = L.layerGroup().addTo(map);

    map.on('click', function(e) {
        if (!addMode) return;
        L.DomEvent.stopPropagation(e);
        openPlaceModal(addMode, e.latlng.lat, e.latlng.lng);
        cancelMode();
    });

    loadData();
});

// ─── Data loading ─────────────────────────────────────────────────────────────
async function loadData() {
    initialLoadDone = false;
    document.getElementById('icon-refresh').classList.add('animate-spin');
    try {
        const r = await fetch(URL_DATA);
        allData = await r.json();
        renderAll();
        updateStats();
        fetchPppoe();
    } catch(e) { console.error(e); }
    finally { document.getElementById('icon-refresh').classList.remove('animate-spin'); }
}

function updateStats() {
    document.getElementById('stat-odc').textContent  = (allData.odcs||[]).length;
    document.getElementById('stat-odp').textContent  = (allData.odps||[]).length;
    document.getElementById('stat-cust').textContent = (allData.customers||[]).length;
    document.getElementById('stat-conn').textContent = (allData.customers||[]).filter(c=>c.odp_id).length;
}

// ─── PPPoE ────────────────────────────────────────────────────────────────────
function setPppoeDot(state) {
    const cls = { loading:'bg-yellow-400 animate-pulse', ok:'bg-green-500', error:'bg-red-500' };
    document.getElementById('pppoe-dot').className = 'w-2 h-2 rounded-full flex-shrink-0 ' + (cls[state] || 'bg-gray-300');
}

function resetCountdown() {
    pppoeCountdown = 10;
    clearInterval(countdownTimer);
    countdownTimer = setInterval(() => {
        pppoeCountdown--;
        const el = document.getElementById('pppoe-countdown');
        if (el) el.textContent = pppoeCountdown + 's';
        if (pppoeCountdown <= 0) { clearInterval(countdownTimer); fetchPppoe(); }
    }, 1000);
}

async function fetchPppoe() {
    if (pppoeFetching) return;
    pppoeFetching = true;
    setPppoeDot('loading');
    document.getElementById('pppoe-countdown').textContent = '…';
    try {
        const res  = await fetch(URL_PPPOE);
        const data = await res.json();
        pppoeOnlineSet   = new Set(data.online || []);
        pppoeSessionData = data.sessions || {};
        applyPppoeColors();

        const mapCusts = (allData.customers||[]).filter(c => c.pppoe_username && c.lat && c.lng);
        const on  = mapCusts.filter(c => pppoeOnlineSet.has(c.pppoe_username)).length;
        const off = mapCusts.filter(c => !pppoeOnlineSet.has(c.pppoe_username)).length;

        document.getElementById('pppoe-label').innerHTML =
            `<span style="color:#16a34a;font-weight:700">${on} on</span> / <span style="color:#ef4444;font-weight:700">${off} off</span>`;
        document.getElementById('stat-pppoe-on').textContent  = on;
        document.getElementById('stat-pppoe-off').textContent = off;
        setPppoeDot('ok');
    } catch(e) {
        document.getElementById('pppoe-label').textContent = 'Gagal';
        setPppoeDot('error');
    } finally {
        pppoeFetching = false;
        resetCountdown();
    }
}

// helper: true jika semua pelanggan PPPoE di ODP ini offline
function isOdpAllOffline(odpId) {
    const custs = (allData.customers||[]).filter(c => c.odp_id === odpId && c.pppoe_username);
    if (!custs.length) return false;
    return custs.every(c => !pppoeOnlineSet.has(c.pppoe_username));
}

// helper: true jika semua ODP (yang punya pelanggan PPPoE) di ODC ini all-offline
function isOdcAllOffline(odcId) {
    const odps = (allData.odps||[]).filter(o => o.odc_id === odcId);
    const odpsWithPppoe = odps.filter(o =>
        (allData.customers||[]).some(c => c.odp_id === o.id && c.pppoe_username)
    );
    if (!odpsWithPppoe.length) return false;
    return odpsWithPppoe.every(o => isOdpAllOffline(o.id));
}

function applyPppoeColors() {
    // 1. Warna pin pelanggan berdasarkan PPPoE status
    (allData.customers||[]).forEach(c => {
        if (!custMarkers[c.id]) return;
        const online = c.pppoe_username ? pppoeOnlineSet.has(c.pppoe_username) : null;
        custMarkers[c.id].setIcon(custPinIcon(c, false, online));
    });

    // 2. Warna garis ODP → Pelanggan
    allLines.forEach(({key, line}) => {
        if (!key.startsWith('odp-') || !key.includes('-cust-')) return;
        const custId = parseInt(key.split('-cust-')[1]);
        const c = (allData.customers||[]).find(x => x.id === custId);
        if (!c || !c.pppoe_username) return;
        const isOnline = pppoeOnlineSet.has(c.pppoe_username);
        const isSel = selectedOdp && c.odp_id === selectedOdp.id;
        line.setStyle({
            color:     isOnline ? '#22c55e' : '#ef4444',
            weight:    isSel ? 5 : 3,
            opacity:   isOnline ? 0.75 : 0.85,
            dashArray: isOnline ? null : '6 3',
        });
    });

    // 3. Warna icon ODP — merah jika semua pelanggan PPPoE offline
    (allData.odps||[]).forEach(odp => {
        if (!odpMarkers[odp.id]) return;
        const isSelected  = selectedOdp && selectedOdp.id === odp.id;
        const allOffline  = isOdpAllOffline(odp.id);
        odpMarkers[odp.id].setIcon(odpIcon(isSelected, !isSelected && allOffline));
    });

    // 4. Warna icon ODC — merah jika semua ODP-nya (yang punya PPPoE) all-offline
    (allData.odcs||[]).forEach(odc => {
        if (!odcMarkers[odc.id]) return;
        odcMarkers[odc.id].setIcon(odcIcon(isOdcAllOffline(odc.id)));
    });
}

document.addEventListener('visibilitychange', () => {
    if (document.hidden) { clearInterval(countdownTimer); }
    else { fetchPppoe(); }
});

// ─── Render ───────────────────────────────────────────────────────────────────
function renderAll() {
    [odcLineLayer,lineLayer,odcLayer,odpLayer,custLayer,handleLayer].forEach(l=>l.clearLayers());
    odpMarkers={}; custMarkers={}; odcMarkers={};
    allLines=[];

    const bounds = [];

    (allData.odcs||[]).forEach(odc => {
        if (!odc.lat || !odc.lng) return;
        bounds.push([odc.lat, odc.lng]);
        const m = L.marker([odc.lat, odc.lng], {icon: odcIcon(false), draggable:false}).addTo(odcLayer);
        m.on('click', () => { if (!moveMode) openOdcPopup(odc, m); });
        m.on('dragend', e => savePosition('odc', odc.id, e.target.getLatLng()));
        odcMarkers[odc.id] = m;
    });

    (allData.odps||[]).forEach(odp => {
        if (!odp.lat || !odp.lng) return;
        bounds.push([odp.lat, odp.lng]);
        const m = L.marker([odp.lat, odp.lng], {icon: odpIcon(false), draggable:false}).addTo(odpLayer);
        m.on('click', () => { if (!moveMode) openOdpPopup(odp, m); });
        m.on('dragend', e => savePosition('odp', odp.id, e.target.getLatLng()));
        odpMarkers[odp.id] = m;
    });

    (allData.customers||[]).forEach(c => {
        if (!c.lat || !c.lng) return;
        bounds.push([c.lat, c.lng]);
        const m = L.marker([c.lat, c.lng], {icon: custPinIcon(c, false)}).addTo(custLayer);
        m.on('click', () => {
            if (connectMode && selectedOdp) { doConnect(c); return; }
            openCustPopup(c, m);
        });
        custMarkers[c.id] = m;
    });

    if (bounds.length > 1 && !initialLoadDone) map.fitBounds(bounds, {padding:[40,40]});
    initialLoadDone = true;
    drawAllLines();
}

// ─── Icon builders ────────────────────────────────────────────────────────────
function mkIcon(color, faClass, size, iconSize) {
    return L.divIcon({
        html: `<div style="width:${size}px;height:${size}px;background:${color};border-radius:50%;display:flex;align-items:center;justify-content:center;color:#fff;font-size:${iconSize};box-shadow:0 2px 8px rgba(0,0,0,.35)"><i class="fas ${faClass}"></i></div>`,
        iconSize:[size,size], iconAnchor:[size/2,size/2], className:''
    });
}

function odpIcon(selected, allOffline = false) {
    const bg   = selected ? '#dc2626' : (allOffline ? '#ef4444' : '#f59e0b');
    const ring = selected
        ? ';box-shadow:0 0 0 5px rgba(220,38,38,.3)'
        : (allOffline ? ';box-shadow:0 0 0 4px rgba(239,68,68,.35)' : ';box-shadow:0 2px 6px rgba(0,0,0,.3)');
    return L.divIcon({
        html:`<div style="width:22px;height:22px;background:${bg};border-radius:50%;display:flex;align-items:center;justify-content:center;color:#fff;font-size:10px${ring}"><i class="fas fa-code-branch"></i></div>`,
        iconSize:[22,22], iconAnchor:[11,11], className:''
    });
}

function odcIcon(allOffline = false) {
    return mkIcon(allOffline ? '#ef4444' : '#3b82f6', 'fa-box-open', 28, '9px');
}

function custPinIcon(c, highlight, pppoeOnline = null) {
    const colors = {active:'#22c55e',suspended:'#f97316',disconnected:'#6b7280',pending:'#eab308'};
    let bg     = colors[c.status] || '#6b7280';
    let border = '2px solid rgba(255,255,255,.5)';

    // Jika ada data PPPoE: online → border hijau terang, offline → warna merah
    if (pppoeOnline === false && c.pppoe_username) {
        bg     = '#ef4444';
        border = '2px solid #991b1b';
    } else if (pppoeOnline === true && c.pppoe_username) {
        border = '2.5px solid #15803d';
    }

    const scale = highlight ? 'transform:scale(1.5);transform-origin:bottom center;' : '';
    return L.divIcon({
        html: `<div style="position:relative;width:22px;height:28px;${scale}">
            <div style="width:20px;height:20px;background:${bg};border-radius:50% 50% 50% 0;transform:rotate(-45deg);display:flex;align-items:center;justify-content:center;box-shadow:0 2px 6px rgba(0,0,0,.35);${border}">
                <i class="fas fa-user" style="transform:rotate(45deg);font-size:8px;color:#fff;opacity:0.9"></i>
            </div>
        </div>`,
        iconSize:[22,28], iconAnchor:[11,28], className:''
    });
}

// ─── Lines ────────────────────────────────────────────────────────────────────
function drawAllLines() {
    odcLineLayer.clearLayers();
    lineLayer.clearLayers();
    handleLayer.clearLayers();
    allLines = [];

    const odcMap={}, odpMap={};
    (allData.odcs||[]).forEach(o => { if(o.lat&&o.lng) odcMap[o.id]=o; });
    (allData.odps||[]).forEach(o => { if(o.lat&&o.lng) odpMap[o.id]=o; });

    // ODC → ODP (blue)
    (allData.odps||[]).forEach(odp => {
        if (!odp.odc_id || !odpMap[odp.id]) return;
        const odc = odcMap[odp.odc_id]; if (!odc) return;
        addLine(odcLineLayer, `odc-${odc.id}-odp-${odp.id}`, [odc.lat,odc.lng], [odp.lat,odp.lng],
                '#3b82f6', 4, 0.75, 'line-odc-odp');
    });

    // ODP → Customer
    (allData.customers||[]).forEach(c => {
        if (!c.odp_id || !c.lat || !c.lng) return;
        const odp = odpMap[c.odp_id]; if (!odp) return;
        const isSel = selectedOdp && selectedOdp.id === odp.id;
        addLine(lineLayer, `odp-${odp.id}-cust-${c.id}`, [odp.lat,odp.lng], [c.lat,c.lng],
                isSel ? '#f59e0b' : '#94a3b8', isSel ? 5 : 3, isSel ? 0.9 : 0.45,
                isSel ? 'line-cust-sel' : 'line-cust');
    });

    if (moveMode) renderHandles();
}

function addLine(layer, key, a, b, color, weight, opacity, cls) {
    const pts  = getWaypoints(key, a, b);
    const line = L.polyline(pts, {color, weight: weight+1, opacity, className: cls}).addTo(layer);
    line.on('click', e => {
        L.DomEvent.stopPropagation(e);
        if (!moveMode || addMode || connectMode) return;
        const lls = line.getLatLngs();
        let bestIdx = 1, bestDist = Infinity;
        for (let i = 0; i < lls.length - 1; i++) {
            const d = ptSegDist(e.latlng, lls[i], lls[i+1]);
            if (d < bestDist) { bestDist = d; bestIdx = i + 1; }
        }
        lls.splice(bestIdx, 0, L.latLng(e.latlng.lat, e.latlng.lng));
        line.setLatLngs(lls);
        saveWaypoints(key, lls);
        renderHandles();
    });
    allLines.push({key, line, a, b});
}

function ptSegDist(p, a, b) {
    const dLat = b.lat - a.lat, dLng = b.lng - a.lng;
    if (!dLat && !dLng) return Math.hypot(p.lat - a.lat, p.lng - a.lng);
    const t = Math.max(0, Math.min(1, ((p.lat-a.lat)*dLat + (p.lng-a.lng)*dLng) / (dLat*dLat + dLng*dLng)));
    return Math.hypot(p.lat - a.lat - t*dLat, p.lng - a.lng - t*dLng);
}

function getWaypoints(key, a, b) {
    const saved = localStorage.getItem('rs_wp_' + key);
    if (saved) { try { return JSON.parse(saved); } catch {} }
    return [a, [(a[0]+b[0])/2, (a[1]+b[1])/2], b];
}

function saveWaypoints(key, latlngs) {
    localStorage.setItem('rs_wp_'+key, JSON.stringify(
        latlngs.map(ll => Array.isArray(ll) ? ll : [ll.lat, ll.lng])
    ));
}

function renderHandles() {
    handleLayer.clearLayers();
    const hIcon = L.divIcon({
        html:`<div style="width:11px;height:11px;background:#fff;border:2.5px solid #7c3aed;border-radius:50%;cursor:move;box-shadow:0 1px 5px rgba(0,0,0,.45)"></div>`,
        iconSize:[11,11], iconAnchor:[5,5], className:''
    });
    allLines.forEach(({key, line}) => {
        let lls = line.getLatLngs();
        lls.forEach((pt, idx) => {
            if (idx === 0 || idx === lls.length - 1) return;
            const h = L.marker(pt, {icon: hIcon, draggable: true, zIndexOffset: 2000}).addTo(handleLayer);
            h.on('drag', e => {
                const cur = line.getLatLngs();
                cur[idx] = e.target.getLatLng();
                line.setLatLngs(cur);
            });
            h.on('dragend', () => saveWaypoints(key, line.getLatLngs()));
            h.on('contextmenu', e => {
                L.DomEvent.stopPropagation(e);
                const cur = line.getLatLngs();
                if (cur.length <= 2) return;
                cur.splice(idx, 1);
                line.setLatLngs(cur);
                saveWaypoints(key, cur);
                renderHandles();
            });
        });
    });
}

// ─── Popup helpers ────────────────────────────────────────────────────────────
function statusBadge(status) {
    const m = {
        active:      ['#22c55e','#dcfce7','Aktif'],
        pending:     ['#f59e0b','#fef3c7','Pending'],
        suspended:   ['#f97316','#ffedd5','Suspended'],
        disconnected:['#6b7280','#f3f4f6','Putus'],
    };
    const [color, bg, label] = m[status] || ['#6b7280','#f3f4f6', status];
    return `<span style="display:inline-block;padding:1px 8px;border-radius:99px;background:${bg};color:${color};font-size:10px;font-weight:700">${label}</span>`;
}

function openOdcPopup(odc, marker) {
    const odps = (allData.odps||[]).filter(o => o.odc_id === odc.id);
    const odpRows = odps.length
        ? odps.map(o => {
            const pct = o.capacity > 0 ? Math.round(o.customers_count / o.capacity * 100) : 0;
            const barColor = pct >= 100 ? '#ef4444' : pct >= 75 ? '#f59e0b' : '#22c55e';
            return `<div style="display:flex;align-items:center;gap:6px;padding:4px 0;border-bottom:1px solid #f3f4f6">
                <span style="font-size:11px;color:#374151;flex:1;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">${o.name}</span>
                <span style="font-size:10px;color:#6b7280;white-space:nowrap">${o.customers_count||0}/${o.capacity||'?'}</span>
                <div style="width:36px;height:4px;background:#e5e7eb;border-radius:2px;overflow:hidden;flex-shrink:0">
                    <div style="height:100%;width:${Math.min(100,pct)}%;background:${barColor};border-radius:2px"></div>
                </div>
            </div>`;
        }).join('')
        : `<p style="color:#9ca3af;font-size:11px;text-align:center;padding:6px 0">Belum ada ODP</p>`;

    const odcPhoto = odc.photo_url
        ? `<img src="${odc.photo_url}" alt="${odc.name}" style="width:100%;max-height:110px;object-fit:cover;border-radius:8px;margin-bottom:8px;display:block">`
        : '';

    marker.bindPopup(`
        <div style="min-width:220px;font-size:12px">
            ${odcPhoto}
            <div style="font-weight:700;font-size:13px;margin-bottom:2px">${odc.name}</div>
            <div style="color:#6b7280;font-size:11px;margin-bottom:8px">ODC${odc.zone ? ' — ' + odc.zone : ''} — kapasitas ${odc.capacity||'-'} port</div>
            <div style="font-weight:600;font-size:11px;color:#374151;margin-bottom:4px">ODP Terhubung (${odps.length})</div>
            ${odpRows}
        </div>
    `, {maxWidth: 260}).openPopup();
}

function openOdpPopup(odp, marker) {
    selectOdp(odp, marker);
    const customers = (allData.customers||[]).filter(c => c.odp_id === odp.id);
    const custRows = customers.length
        ? customers.map(c => `<div style="display:flex;align-items:center;gap:4px;padding:4px 0;border-bottom:1px solid #f3f4f6">
                <span style="flex:1;font-size:11px;color:#374151;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">${c.name}</span>
                ${statusBadge(c.status)}
            </div>`).join('')
        : `<p style="color:#9ca3af;font-size:11px;text-align:center;padding:6px 0">Belum ada pelanggan</p>`;

    const odpPhoto = odp.photo_url
        ? `<img src="${odp.photo_url}" alt="${odp.name}" style="width:100%;max-height:110px;object-fit:cover;border-radius:8px;margin-bottom:8px;display:block">`
        : '';

    marker.bindPopup(`
        <div style="min-width:230px;font-size:12px">
            ${odpPhoto}
            <div style="font-weight:700;font-size:13px;margin-bottom:2px">${odp.name}</div>
            <div style="color:#6b7280;font-size:11px;margin-bottom:8px">ODP${odp.odc_name ? ' — ' + odp.odc_name : ''} — ${odp.customers_count||0}/${odp.capacity||'?'} port</div>
            <div style="font-weight:600;font-size:11px;color:#374151;margin-bottom:4px">Pelanggan (${customers.length})</div>
            ${custRows}
        </div>
    `, {maxWidth: 280}).openPopup();
}

function openCustPopup(c, marker) {
    const waNum     = (c.whatsapp || '').replace(/\D/g,'');
    const waLink    = waNum ? `<a href="https://wa.me/${waNum}" target="_blank" style="color:#16a34a;text-decoration:none">💬 ${c.whatsapp}</a>` : '';
    const isOnline  = c.pppoe_username && pppoeOnlineSet.has(c.pppoe_username);
    const sess      = c.pppoe_username ? pppoeSessionData[c.pppoe_username] : null;
    const pppoeRow  = c.pppoe_username ? `
        <div style="display:flex;align-items:center;gap:5px;margin-top:4px">
            <span style="display:inline-block;width:8px;height:8px;border-radius:50%;background:${isOnline?'#22c55e':'#ef4444'};flex-shrink:0"></span>
            <span style="font-family:monospace;font-size:11px;color:#7c3aed">${c.pppoe_username}</span>
            <span style="font-size:10px;font-weight:700;color:${isOnline?'#16a34a':'#dc2626'}">${isOnline?'Online':'Offline'}</span>
        </div>
        ${sess&&sess.address ? `<div style="font-size:10px;color:#6b7280;margin-top:1px;padding-left:13px">IP: <span style="font-family:monospace;color:#374151">${sess.address}</span></div>` : ''}
        ${sess&&sess.uptime  ? `<div style="font-size:10px;color:#6b7280;margin-top:1px;padding-left:13px">Uptime: ${sess.uptime}</div>` : ''}
    ` : '';

    marker.bindPopup(`
        <div style="min-width:200px;max-width:260px;font-size:12px">
            <div style="display:flex;align-items:flex-start;justify-content:space-between;gap:6px;margin-bottom:4px">
                <div style="font-weight:700;font-size:13px;line-height:1.3">${c.name}</div>
                ${statusBadge(c.status)}
            </div>
            ${c.address ? `<div style="color:#6b7280;font-size:11px;margin-bottom:3px">${c.address}</div>` : ''}
            ${waLink ? `<div style="margin-bottom:3px">${waLink}</div>` : ''}
            ${c.package ? `<div style="font-size:11px;color:#6b7280">Paket: <b style="color:#374151">${c.package}</b></div>` : ''}
            ${c.odp_name ? `<div style="font-size:11px;color:#6b7280">ODP: <b style="color:#374151">${c.odp_name}</b></div>` : ''}
            ${pppoeRow}
            <div style="margin-top:8px">
                <a href="${c.url}" style="display:block;padding:4px 0;background:#2563eb;color:white;border-radius:6px;font-size:11px;font-weight:600;text-decoration:none;text-align:center">
                    <i class="fas fa-external-link-alt" style="font-size:9px"></i> Lihat Detail
                </a>
            </div>
        </div>
    `, {maxWidth: 270}).openPopup();
}

// ─── ODP select / connect ─────────────────────────────────────────────────────
function selectOdp(odp, marker) {
    if (selectedOdp && odpMarkers[selectedOdp.id])
        odpMarkers[selectedOdp.id].setIcon(odpIcon(false, isOdpAllOffline(selectedOdp.id)));
    selectedOdp = odp;
    marker.setIcon(odpIcon(true));
    drawAllLines();
    showOdpPanel(odp);
    connectMode = false;
    document.getElementById('banner-connect').classList.add('hidden');
}

function deselectOdp() {
    if (selectedOdp && odpMarkers[selectedOdp.id])
        odpMarkers[selectedOdp.id].setIcon(odpIcon(false, isOdpAllOffline(selectedOdp.id)));
    selectedOdp = null;
    drawAllLines();
    document.getElementById('odp-panel').classList.add('hidden');
    stopConnect();
}

function showOdpPanel(odp) {
    document.getElementById('odp-panel').classList.remove('hidden');
    document.getElementById('odp-panel-name').textContent = odp.name;
    document.getElementById('odp-panel-info').innerHTML =
        (odp.odc_name ? `<div>ODC: <b>${odp.odc_name}</b></div>` : '') +
        `<div>Kapasitas: <b>${odp.customers_count||0} / ${odp.capacity||'-'}</b></div>`;
    renderOdpCustList(odp);
}

function renderOdpCustList(odp) {
    const el   = document.getElementById('odp-cust-list');
    const list = (allData.customers||[]).filter(c => c.odp_id === odp.id);
    if (!list.length) { el.innerHTML='<p class="text-xs text-gray-400 py-2 text-center">Belum ada pelanggan</p>'; return; }
    el.innerHTML = list.map(c=>`
        <div class="flex items-center justify-between bg-gray-50 rounded-lg px-2 py-1.5">
            <span class="text-xs text-gray-700 truncate">${c.name}</span>
            <button onclick="doDisconnect(${c.id})" class="text-red-400 hover:text-red-600 ml-1 flex-shrink-0" title="Putuskan"><i class="fas fa-unlink text-xs"></i></button>
        </div>`).join('');
}

function startConnect() {
    connectMode = true;
    (allData.customers||[]).forEach(c => { if(custMarkers[c.id]) custMarkers[c.id].setIcon(custPinIcon(c, !c.odp_id)); });
    document.getElementById('banner-connect').classList.remove('hidden');
    document.getElementById('connect-text').textContent = 'Klik marker pelanggan → hubungkan ke ODP: ' + selectedOdp.name;
}

function stopConnect() {
    connectMode = false;
    document.getElementById('banner-connect').classList.add('hidden');
    (allData.customers||[]).forEach(c => { if(custMarkers[c.id]) custMarkers[c.id].setIcon(custPinIcon(c,false)); });
}

async function doConnect(c) {
    if (!selectedOdp) return;
    if (!await postAssign(c.id, selectedOdp.id)) return;
    const obj = (allData.customers||[]).find(x=>x.id===c.id);
    if (obj) { obj.odp_id=selectedOdp.id; obj.odp_name=selectedOdp.name; }
    if (custMarkers[c.id]) custMarkers[c.id].setIcon(custPinIcon({...c,odp_id:selectedOdp.id},false));
    selectedOdp.customers_count = (selectedOdp.customers_count||0)+1;
    drawAllLines(); showOdpPanel(selectedOdp); updateStats();
}

async function doDisconnect(customerId) {
    if (!await postAssign(customerId, null)) return;
    const obj = (allData.customers||[]).find(x=>x.id===customerId);
    if (obj) { obj.odp_id=null; obj.odp_name=null; }
    if (custMarkers[customerId]) custMarkers[customerId].setIcon(custPinIcon(obj||{},false));
    if (selectedOdp) { selectedOdp.customers_count=Math.max(0,(selectedOdp.customers_count||1)-1); showOdpPanel(selectedOdp); }
    drawAllLines(); updateStats();
}

async function postAssign(customerId, odpId) {
    try {
        const r = await fetch(URL_ASSIGN,{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-TOKEN':CSRF},body:JSON.stringify({customer_id:customerId,odp_id:odpId})});
        return (await r.json()).success;
    } catch { return false; }
}

async function savePosition(type, id, latlng) {
    await fetch(URL_POS,{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-TOKEN':CSRF},body:JSON.stringify({type,id,lat:latlng.lat,lng:latlng.lng})});
}

// ─── Add mode ─────────────────────────────────────────────────────────────────
const ADD_LABELS = {
    odc:'Klik peta untuk menentukan lokasi ODC baru.',
    odp:'Klik peta untuk menentukan lokasi ODP baru.',
};
function setAddMode(mode) {
    addMode = mode;
    document.getElementById('banner-mode').classList.remove('hidden');
    document.getElementById('banner-text').textContent = ADD_LABELS[mode] || '';
    map.getContainer().style.cursor = 'crosshair';
}
function cancelMode() {
    addMode = null;
    document.getElementById('banner-mode').classList.add('hidden');
    if (map) map.getContainer().style.cursor = '';
}

function openPlaceModal(type, lat, lng) {
    document.getElementById('place_lat').value  = lat;
    document.getElementById('place_lng').value  = lng;
    document.getElementById('place_coords_display').textContent = lat.toFixed(6)+', '+lng.toFixed(6);
    document.getElementById('place_name').value = '';

    const titles = {odc:'Tambah ODC', odp:'Tambah ODP'};
    document.getElementById('modal-place-title').textContent = titles[type] || 'Tambah';

    document.getElementById('form-place').action = type === 'odc' ? URL_ODC_STORE : URL_ODP_STORE;

    // Populate ODC dropdown for ODP
    if (type === 'odp') {
        const sel = document.getElementById('place_odc_id');
        sel.innerHTML = '<option value="">— Tidak ada —</option>' +
            (allData.odcs||[]).map(o => `<option value="${o.id}">${o.name}</option>`).join('');
    }

    document.getElementById('place_odc_wrap').classList.toggle('hidden', type !== 'odp');
    document.getElementById('place_cap_wrap').classList.remove('hidden');

    document.getElementById('modal-place').classList.remove('hidden');
}
function closePlaceModal() {
    document.getElementById('modal-place').classList.add('hidden');
}

// ─── Move mode ────────────────────────────────────────────────────────────────
function toggleMoveMode() {
    moveMode = !moveMode;
    const btn   = document.getElementById('btn-move');
    const label = document.getElementById('btn-move-label');
    if (moveMode) {
        btn.style.cssText = 'background:#7c3aed;color:#fff;border-color:#7c3aed';
        label.textContent = 'Geser Aktif';
    } else {
        btn.style.cssText = '';
        label.textContent = 'Mode Geser';
    }
    const allMarkers = [...Object.values(odcMarkers), ...Object.values(odpMarkers)];
    allMarkers.forEach(m => moveMode ? m.dragging.enable() : m.dragging.disable());
    moveMode ? renderHandles() : handleLayer.clearLayers();
    if (map) map.getContainer().style.cursor = moveMode ? 'grab' : '';
}

// ─── Side panel ───────────────────────────────────────────────────────────────
let sidePanelVisible = true;
function toggleSidePanel() {
    sidePanelVisible = !sidePanelVisible;
    const panel   = document.getElementById('side-panel');
    const chevron = document.getElementById('chevron-side');
    panel.style.display = sidePanelVisible ? '' : 'none';
    chevron.style.transform = sidePanelVisible ? '' : 'rotate(180deg)';
    setTimeout(() => { if (map) map.invalidateSize(); }, 50);
}

// ─── Fullscreen ───────────────────────────────────────────────────────────────
function toggleFullscreen() {
    const wrapper = document.getElementById('map-fullscreen-wrapper');
    if (!document.fullscreenElement) {
        (wrapper.requestFullscreen || wrapper.webkitRequestFullscreen || wrapper.mozRequestFullScreen).call(wrapper);
    } else {
        (document.exitFullscreen || document.webkitExitFullscreen || document.mozCancelFullScreen).call(document);
    }
}

document.addEventListener('fullscreenchange', onFsChange);
document.addEventListener('webkitfullscreenchange', onFsChange);
function onFsChange() {
    const isFs  = !!document.fullscreenElement;
    document.getElementById('icon-fullscreen').className = isFs ? 'fas fa-compress' : 'fas fa-expand';
    document.getElementById('network-map').style.height  = isFs ? '100vh' : '620px';
    setTimeout(() => { if (map) map.invalidateSize(); }, 50);
}
</script>
@endpush
