@extends('layouts.app')
@section('title', 'Monitor OLT HSGQ — ' . $device->name)
@section('breadcrumb')
<a href="{{ route('olt.index') }}" class="text-gray-400 hover:text-gray-600"><i class="fas fa-server mr-1"></i> OLT Device</a>
<span class="mx-2 text-gray-300">/</span>
<span class="text-gray-600">{{ $device->name }}</span>
@endsection

@section('content')
<div class="max-w-7xl mx-auto space-y-5">

    {{-- Header --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5 flex items-start justify-between flex-wrap gap-3">
        <div class="flex items-center gap-4">
            <div class="w-12 h-12 bg-orange-100 rounded-2xl flex items-center justify-center">
                <i class="fas fa-microchip text-orange-600 text-xl"></i>
            </div>
            <div>
                <h1 class="text-xl font-bold text-gray-800">{{ $device->name }}</h1>
                <div class="text-xs text-gray-500 mt-0.5 space-x-2">
                    <span><i class="fas fa-tag mr-1"></i><b class="text-orange-600">{{ $device->brand }}</b></span>
                    <span>·</span>
                    <span>{{ strtoupper($device->device_type === 'olt' ? 'GPON' : 'EPON') }}</span>
                    <span>·</span>
                    <span class="font-mono">{{ $device->host }}:{{ $device->port ?? 23 }}</span>
                    <span>·</span>
                    <span class="text-blue-600">Telnet</span>
                </div>
            </div>
        </div>
        <div class="flex items-center gap-2">
            <span id="cache-badge" class="hidden text-[10px] px-2 py-1 rounded font-mono"></span>
            <button id="btn-refresh" onclick="syncHsgq()"
                    class="inline-flex items-center gap-1.5 px-3 py-2 bg-blue-50 text-blue-700 text-xs font-medium rounded-lg hover:bg-blue-100 transition-colors">
                <i class="fas fa-rotate-right" id="icon-refresh"></i> Refresh Data
            </button>
            <a href="{{ route('olt.edit', $device) }}"
               class="inline-flex items-center gap-1.5 px-3 py-2 bg-gray-100 text-gray-700 text-xs font-medium rounded-lg hover:bg-gray-200 transition-colors">
                <i class="fas fa-edit"></i> Edit
            </a>
        </div>
    </div>

    {{-- Alert area --}}
    <div id="alert-area" class="hidden"></div>

    {{-- Stats bar --}}
    <div id="stats-bar" class="hidden grid grid-cols-3 gap-3">
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4 text-center">
            <p class="text-2xl font-bold text-gray-800" id="stat-total">-</p>
            <p class="text-xs text-gray-500 mt-0.5">Total ONU</p>
        </div>
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4 text-center">
            <p class="text-2xl font-bold text-green-600" id="stat-online">-</p>
            <p class="text-xs text-gray-500 mt-0.5">Online</p>
        </div>
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4 text-center">
            <p class="text-2xl font-bold text-red-500" id="stat-offline">-</p>
            <p class="text-xs text-gray-500 mt-0.5">Offline</p>
        </div>
    </div>

    {{-- Tabel ONU --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
        <div class="px-5 py-3 border-b border-gray-100 flex items-center justify-between flex-wrap gap-2">
            <h3 class="font-semibold text-gray-800 text-sm flex items-center gap-2">
                <i class="fas fa-network-wired text-blue-500"></i>
                Daftar ONU
                <span id="row-count-badge" class="text-xs text-gray-400 font-normal hidden">(0 entry)</span>
            </h3>
            <div class="flex items-center gap-2">
                <input type="text" id="search-input" placeholder="Cari ONU, MAC, status…"
                       class="text-xs border border-gray-200 rounded-lg px-3 py-1.5 focus:outline-none focus:ring-2 focus:ring-blue-400 w-48"
                       oninput="applyFilter()">
                <select id="per-page-select" onchange="applyFilter()"
                        class="text-xs border border-gray-200 rounded-lg px-2 py-1.5 focus:outline-none focus:ring-2 focus:ring-blue-400">
                    <option value="20" selected>20 / hal</option>
                    <option value="50">50 / hal</option>
                    <option value="100">100 / hal</option>
                </select>
            </div>
        </div>

        {{-- Loading state --}}
        <div id="table-loading" class="px-5 py-16 text-center text-gray-400">
                <i class="fas fa-spinner fa-spin text-3xl mb-3 block text-blue-400"></i>
            <p class="text-sm">{{ $hasCache ? 'Memuat data dari cache…' : 'Menghubungi OLT via Telnet…' }}</p>
            <p class="text-xs mt-1 text-gray-400">{{ $hasCache ? '' : 'Pertama kali memuat, harap tunggu sebentar.' }}</p>
        </div>

        {{-- Error state --}}
        <div id="table-error" class="hidden px-5 py-8">
            <div class="flex items-start gap-3 bg-red-50 border border-red-200 rounded-xl p-4 text-sm text-red-700">
                <i class="fas fa-circle-exclamation mt-0.5 flex-shrink-0"></i>
                <div>
                    <p class="font-semibold">Gagal mengambil data</p>
                    <p class="mt-1 text-xs" id="error-msg">Tidak ada respons dari OLT.</p>
                </div>
            </div>
        </div>

        {{-- Table --}}
        <div id="table-wrap" class="hidden overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-gray-500 text-xs uppercase tracking-wide" id="table-head"></thead>
                <tbody class="divide-y divide-gray-100" id="table-body"></tbody>
            </table>
        </div>

        {{-- Pagination --}}
        <div id="pagination-wrap" class="hidden px-5 py-3 border-t border-gray-100 flex items-center justify-between flex-wrap gap-2 text-xs text-gray-500">
            <span id="pagination-info"></span>
            <div class="flex items-center gap-1" id="pagination-buttons"></div>
        </div>
    </div>

    {{-- Raw Output --}}
    <details id="raw-details" class="hidden bg-gray-900 text-gray-200 rounded-xl overflow-hidden">
        <summary class="px-5 py-2.5 cursor-pointer text-xs font-mono select-none hover:bg-gray-800">
            <i class="fas fa-terminal mr-1.5"></i> Raw Telnet Output (debug)
        </summary>
        <pre id="raw-output" class="px-5 py-3 text-[11px] font-mono whitespace-pre-wrap overflow-x-auto max-h-96"></pre>
    </details>

</div>

<script>
const DATA_URL  = '{{ route('olt.hsgq-data', $device) }}';
const SYNC_URL  = '{{ route('olt.hsgq-sync', $device) }}';
const CSRF      = '{{ csrf_token() }}';
const HAS_CACHE = {{ $hasCache ? 'true' : 'false' }};

let allRows    = [];
let headers    = [];
let filtered   = [];
let currentPage = 1;

// ── Status detection ──────────────────────────────────────────────────────
const ONLINE_VALS  = new Set(['online','up','working','normal','ok','enable','enabled','active']);
const OFFLINE_VALS = new Set(['offline','down','los','dying-gasp','lost','disable','disabled','inactive','shutdown','fail']);
const STATUS_HDRS  = /^(status|state|onu[\s\-]?state|link[\s\-]?state)$/i;

function isStatusHeader(h) { return STATUS_HDRS.test(h.trim()); }
function isOnlineVal(v)    { return ONLINE_VALS.has(v.toLowerCase().trim()); }
function isOfflineVal(v)   { return OFFLINE_VALS.has(v.toLowerCase().trim()); }

// ── Cell renderer ─────────────────────────────────────────────────────────
function renderCell(val, colIdx, header) {
    const v    = (val ?? '').trim();
    const hLo  = header.toLowerCase().trim();

    if (v === '' || v === '-') {
        return '<span class="text-gray-300">—</span>';
    }
    if (colIdx === 0) {
        return `<span class="font-mono font-medium text-gray-800">${esc(v)}</span>`;
    }

    const online  = isOnlineVal(v);
    const offline = isOfflineVal(v);

    // Kolom Status/State → selalu badge
    if (isStatusHeader(header)) {
        if (online)  return `<span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs font-semibold bg-green-100 text-green-700"><span class="w-1.5 h-1.5 rounded-full bg-green-500 inline-block"></span>${esc(v)}</span>`;
        if (offline) return `<span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs font-semibold bg-red-100 text-red-700"><span class="w-1.5 h-1.5 rounded-full bg-red-400 inline-block"></span>${esc(v)}</span>`;
        return `<span class="px-2 py-0.5 rounded-full text-xs font-medium bg-gray-100 text-gray-600">${esc(v)}</span>`;
    }

    // Nilai online/offline di kolom lain → badge juga
    if (online)  return `<span class="px-2 py-0.5 rounded-full text-xs font-semibold bg-green-100 text-green-700">${esc(v)}</span>`;
    if (offline) return `<span class="px-2 py-0.5 rounded-full text-xs font-semibold bg-red-100 text-red-700">${esc(v)}</span>`;

    // MAC address
    if (/^([0-9A-Fa-f]{2}[:\-]){5}[0-9A-Fa-f]{2}$/.test(v) || /^([0-9A-Fa-f]{4}\.){2}[0-9A-Fa-f]{4}$/.test(v)) {
        return `<span class="font-mono text-gray-700">${esc(v)}</span>`;
    }

    // Angka / sinyal
    if (/power|rssi|distance|rx|tx|signal|dbm/i.test(hLo) || /^-?\d+(\.\d+)?$/.test(v)) {
        return `<span class="font-mono text-gray-700">${esc(v)}</span>`;
    }

    return `<span class="text-gray-600">${esc(v)}</span>`;
}

function esc(s) {
    return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

// ── Render table ──────────────────────────────────────────────────────────
function renderTable() {
    const perPage = parseInt(document.getElementById('per-page-select').value);
    const total   = filtered.length;
    const pages   = Math.max(1, Math.ceil(total / perPage));
    currentPage   = Math.min(currentPage, pages);

    const start = (currentPage - 1) * perPage;
    const slice = filtered.slice(start, start + perPage);

    // Head
    const head = document.getElementById('table-head');
    head.innerHTML = '<tr>' + headers.map(h =>
        `<th class="px-4 py-2.5 text-left whitespace-nowrap ${isStatusHeader(h) ? 'text-center' : ''}">${esc(h)}</th>`
    ).join('') + '</tr>';

    // Body
    const body = document.getElementById('table-body');
    body.innerHTML = slice.map(row =>
        '<tr class="hover:bg-gray-50">' +
        headers.map((h, i) =>
            `<td class="px-4 py-2 text-xs whitespace-nowrap ${isStatusHeader(h) ? 'text-center' : ''}">${renderCell(row[i], i, h)}</td>`
        ).join('') +
        '</tr>'
    ).join('') || '<tr><td colspan="' + headers.length + '" class="px-4 py-8 text-center text-xs text-gray-400">Tidak ada data ditemukan.</td></tr>';

    // Pagination info
    const info = document.getElementById('pagination-info');
    const from = total === 0 ? 0 : start + 1;
    const to   = Math.min(start + perPage, total);
    info.textContent = `${from}–${to} dari ${total} ONU`;

    // Pagination buttons
    const btns = document.getElementById('pagination-buttons');
    let html = '';
    const cls = (active) => active
        ? 'px-2.5 py-1 rounded-lg bg-blue-600 text-white font-medium'
        : 'px-2.5 py-1 rounded-lg bg-gray-100 text-gray-600 hover:bg-gray-200';

    if (pages <= 7) {
        for (let p = 1; p <= pages; p++) {
            html += `<button onclick="goPage(${p})" class="${cls(p===currentPage)}">${p}</button>`;
        }
    } else {
        const show = new Set([1, pages, currentPage, currentPage-1, currentPage+1].filter(p => p>=1 && p<=pages));
        [...show].sort((a,b)=>a-b).forEach((p, idx, arr) => {
            if (idx > 0 && p - arr[idx-1] > 1) html += '<span class="px-1 text-gray-300">…</span>';
            html += `<button onclick="goPage(${p})" class="${cls(p===currentPage)}">${p}</button>`;
        });
    }
    btns.innerHTML = html;

    document.getElementById('pagination-wrap').classList.toggle('hidden', total === 0);
}

function goPage(p) { currentPage = p; renderTable(); }

// ── Filter ────────────────────────────────────────────────────────────────
function applyFilter() {
    const q = document.getElementById('search-input').value.toLowerCase().trim();
    filtered = q
        ? allRows.filter(row => row.some(v => String(v).toLowerCase().includes(q)))
        : [...allRows];
    currentPage = 1;
    renderTable();
}

// ── Load data from cache API ──────────────────────────────────────────────
async function loadData() {
    try {
        const res  = await fetch(DATA_URL, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
        const data = await res.json();

        if (!data.ready) {
            document.getElementById('table-loading').innerHTML =
                '<i class="fas fa-satellite-dish text-4xl mb-3 block text-gray-300"></i>' +
                '<p class="text-sm font-medium text-gray-500">Belum ada data</p>' +
                '<p class="text-xs mt-1 text-gray-400">Klik <b class="text-blue-600">Refresh Data</b> untuk mengambil data dari OLT.</p>';
            return;
        }

        showData(data);
    } catch (e) {
        document.getElementById('table-loading').classList.add('hidden');
        showAlert('error', 'Gagal memuat data: ' + e.message);
    }
}

function showData(data) {
    document.getElementById('table-loading').classList.add('hidden');
    document.getElementById('table-error').classList.add('hidden');

    if (!data.ok) {
        document.getElementById('table-error').classList.remove('hidden');
        document.getElementById('error-msg').textContent = data.error || 'Tidak ada respons dari OLT. Periksa IP, port, user/password.';
        updateCacheBadge(data.cachedAt, false);
        return;
    }

    headers = data.headers || [];
    allRows = data.rows    || [];
    filtered = [...allRows];

    // Stats
    const statusIdx = headers.findIndex(h => isStatusHeader(h));
    let online = 0, offline = 0;
    if (statusIdx >= 0) {
        allRows.forEach(r => {
            const v = (r[statusIdx] ?? '').toLowerCase().trim();
            if (isOnlineVal(v))  online++;
            if (isOfflineVal(v)) offline++;
        });
    }
    document.getElementById('stat-total').textContent   = allRows.length;
    document.getElementById('stat-online').textContent  = online || '-';
    document.getElementById('stat-offline').textContent = offline || '-';
    document.getElementById('stats-bar').classList.remove('hidden');

    document.getElementById('row-count-badge').textContent = `(${allRows.length} entry)`;
    document.getElementById('row-count-badge').classList.remove('hidden');

    document.getElementById('table-wrap').classList.remove('hidden');
    renderTable();
    updateCacheBadge(data.cachedAt, true);

    // Raw output
    if (data.raw) {
        document.getElementById('raw-output').textContent = data.raw;
        document.getElementById('raw-details').classList.remove('hidden');
    }
}

function updateCacheBadge(cachedAt, fromCache) {
    const badge = document.getElementById('cache-badge');
    if (!cachedAt) { badge.classList.add('hidden'); return; }
    const d = new Date(cachedAt.replace(' ', 'T'));
    const diff = Math.round((Date.now() - d.getTime()) / 1000);
    const ago  = diff < 60 ? diff + 's lalu' : Math.round(diff/60) + ' mnt lalu';
    badge.className = 'text-[10px] px-2 py-1 rounded font-mono ' +
        (fromCache ? 'bg-green-50 text-green-700' : 'bg-blue-50 text-blue-700');
    badge.innerHTML = (fromCache ? '<i class="fas fa-bolt"></i> cache · ' : '<i class="fas fa-rotate"></i> live · ') + ago;
    badge.classList.remove('hidden');
}

// ── Sync (Refresh) ────────────────────────────────────────────────────────
function showLoadingError(msg) {
    document.getElementById('table-loading').classList.add('hidden');
    document.getElementById('table-error').classList.remove('hidden');
    document.getElementById('error-msg').textContent = msg;
}

async function syncHsgq() {
    const btn  = document.getElementById('btn-refresh');
    const icon = document.getElementById('icon-refresh');
    btn.disabled = true;
    icon.className = 'fas fa-spinner animate-spin';

    // Pastikan loading spinner terlihat
    document.getElementById('table-loading').classList.remove('hidden');
    document.getElementById('table-error').classList.add('hidden');
    document.getElementById('table-wrap').classList.add('hidden');
    document.getElementById('stats-bar').classList.add('hidden');
    document.getElementById('table-loading').innerHTML =
        '<i class="fas fa-spinner fa-spin text-3xl mb-3 block text-blue-400"></i>' +
        '<p class="text-sm font-medium text-gray-600">Menghubungi OLT via Telnet…</p>' +
        '<p class="text-xs mt-1 text-gray-400">Harap tunggu, proses ini memerlukan beberapa detik.</p>';

    try {
        const res = await fetch(SYNC_URL, {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': CSRF, Accept: 'application/json' },
            credentials: 'same-origin',
        });

        // Tangani response non-OK (500, 419, dll)
        if (!res.ok) {
            const txt = await res.text();
            showLoadingError(`Server error (HTTP ${res.status}). Periksa log Laravel.`);
            console.error('hsgq-sync error response:', txt);
            return;
        }

        const data = await res.json();

        if (data.queued) {
            // Background job — poll sampai cache tersedia
            document.getElementById('table-loading').innerHTML =
                '<i class="fas fa-spinner fa-spin text-3xl mb-3 block text-blue-400"></i>' +
                '<p class="text-sm font-medium text-gray-600">Sinkronisasi berjalan di background…</p>' +
                '<p class="text-xs mt-1 text-gray-400">Halaman akan otomatis diperbarui.</p>';

            let attempts = 0;
            const poll = setInterval(async () => {
                attempts++;
                try {
                    const r2 = await fetch(DATA_URL, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                    const d2 = await r2.json();
                    if (d2.ready) {
                        clearInterval(poll);
                        hideAlert();
                        showData(d2);
                    } else if (attempts >= 40) {
                        clearInterval(poll);
                        showLoadingError('Timeout menunggu data dari background job. Coba klik Refresh Data.');
                    }
                } catch (_) {}
            }, 3000);

        } else if (data.ok) {
            // Data langsung tersedia dari response sync
            hideAlert();
            showData(data);
        } else {
            showLoadingError(data.error || 'Gagal terhubung ke OLT. Periksa IP, port, user/password.');
        }

    } catch (e) {
        // Network error atau response bukan JSON (PHP timeout, dll)
        showLoadingError('Tidak dapat menghubungi server: ' + e.message + '. Coba klik Refresh Data.');
    } finally {
        btn.disabled = false;
        icon.className = 'fas fa-rotate-right';
    }
}

function showAlert(type, msg) {
    const colors = {
        info:    'bg-blue-50 border-blue-200 text-blue-700',
        success: 'bg-green-50 border-green-200 text-green-700',
        error:   'bg-red-50 border-red-200 text-red-700',
    };
    const icons = { info: 'fa-info-circle', success: 'fa-check-circle', error: 'fa-exclamation-circle' };
    const el = document.getElementById('alert-area');
    el.className = `border rounded-xl px-4 py-3 text-sm flex items-center gap-2 ${colors[type] || colors.info}`;
    el.innerHTML = `<i class="fas ${icons[type] || icons.info}"></i><span>${msg}</span>`;
    el.classList.remove('hidden');
}
function hideAlert() { document.getElementById('alert-area').classList.add('hidden'); }

// ── Init ──────────────────────────────────────────────────────────────────
document.addEventListener('DOMContentLoaded', () => {
    if (HAS_CACHE) {
        loadData();
    } else {
        syncHsgq();
    }
});
</script>
@endsection
