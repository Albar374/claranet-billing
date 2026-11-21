@extends('layouts.staff-portal', ['portal' => 'sales'])
@section('title', 'Cek Coverage')
@section('header', 'Cek Coverage')

@push('styles')
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"/>
<style>
    /* Peta rata dengan halaman: jangan menutupi dropdown/sidebar. */
    #cov-map { position: relative; z-index: 0; }
    .leaflet-pane, .leaflet-top, .leaflet-bottom { z-index: 1; }
    .cov-odp-icon { background:#2563eb; color:#fff; border:2px solid #fff; border-radius:6px;
                    box-shadow:0 1px 4px rgba(0,0,0,.35); font-size:10px; font-weight:700;
                    display:flex; align-items:center; justify-content:center; }
</style>
@endpush

@section('content')
<div class="space-y-4 max-w-6xl">

    {{-- ── Input lokasi ─────────────────────────────────────────────── --}}
    <div class="bg-white rounded-xl border border-slate-200 p-4 space-y-3">
        <p class="text-sm text-gray-600">
            Tentukan lokasi calon pelanggan: pakai <strong>GPS</strong>, <strong>klik/geser pin</strong> di peta,
            tempel <strong>link Google Maps</strong>, atau ketik <strong>koordinat</strong>. Hasil cek muncul otomatis.
        </p>
        <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
            <div>
                <label class="block text-xs font-semibold text-gray-500 mb-1">Lokasi saat ini</label>
                <button type="button" onclick="covGps()" id="cov-gps-btn"
                        class="w-full inline-flex items-center justify-center gap-2 px-3 py-2 bg-blue-600 text-white text-sm font-medium rounded-lg hover:bg-blue-700">
                    <i class="fas fa-location-crosshairs"></i> Pakai GPS Saya
                </button>
            </div>
            <div>
                <label for="cov-gmaps" class="block text-xs font-semibold text-gray-500 mb-1">Link Google Maps</label>
                <div class="flex gap-2">
                    <input type="text" id="cov-gmaps" placeholder="https://maps.app.goo.gl/…" autocomplete="off"
                           class="flex-1 min-w-0 px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                    <button type="button" onclick="covFromLink()"
                            class="shrink-0 px-3 py-2 bg-gray-100 text-gray-700 text-sm rounded-lg border border-gray-200 hover:bg-gray-200">Cek</button>
                </div>
            </div>
            <div>
                <label for="cov-coord" class="block text-xs font-semibold text-gray-500 mb-1">Koordinat (lat, lng)</label>
                <div class="flex gap-2">
                    <input type="text" id="cov-coord" placeholder="-7.123456, 110.654321" autocomplete="off" inputmode="decimal"
                           class="flex-1 min-w-0 px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-500">
                    <button type="button" onclick="covFromCoord()"
                            class="shrink-0 px-3 py-2 bg-gray-100 text-gray-700 text-sm rounded-lg border border-gray-200 hover:bg-gray-200">Cek</button>
                </div>
            </div>
        </div>
        <p id="cov-msg" class="hidden text-xs"></p>
    </div>

    {{-- ── Peta ─────────────────────────────────────────────────────── --}}
    <div class="bg-white rounded-xl border border-slate-200 overflow-hidden">
        <div id="cov-map" style="height: 420px"></div>
        <div class="px-4 py-2 border-t border-slate-100 flex flex-wrap gap-x-4 gap-y-1 text-[11px] text-gray-500">
            <span><i class="fas fa-location-dot text-red-500"></i> Titik dicek</span>
            <span><span class="inline-block w-3 h-3 rounded bg-blue-600 align-middle"></span> ODP</span>
            <span><span class="inline-block w-3 h-3 rounded-full bg-green-500 align-middle"></span> Pelanggan redaman baik</span>
            <span><span class="inline-block w-3 h-3 rounded-full bg-amber-500 align-middle"></span> cukup</span>
            <span><span class="inline-block w-3 h-3 rounded-full bg-red-500 align-middle"></span> lemah/buruk</span>
            <span><span class="inline-block w-3 h-3 rounded-full bg-gray-400 align-middle"></span> tanpa data</span>
            <span>Lingkaran: {{ $coveredMeters }} m &amp; {{ $nearbyMeters }} m</span>
        </div>
    </div>

    {{-- ── Hasil ────────────────────────────────────────────────────── --}}
    <div id="cov-empty" class="bg-white rounded-xl border border-dashed border-slate-300 p-6 text-center text-sm text-gray-400">
        <i class="fas fa-map-location-dot text-2xl mb-2 block"></i>
        Belum ada lokasi yang dicek.
    </div>

    <div id="cov-result" class="hidden space-y-4">
        <div id="cov-verdict" class="rounded-xl border px-4 py-3 flex items-start gap-3"></div>

        <div class="bg-white rounded-xl border border-slate-200">
            <div class="px-4 py-3 border-b border-slate-100">
                <h3 class="text-sm font-semibold text-gray-800"><i class="fas fa-box-archive text-blue-500 mr-1.5"></i>5 ODP Terdekat</h3>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 text-xs text-gray-500 uppercase">
                        <tr>
                            <th class="px-4 py-2 text-left">ODP</th>
                            <th class="px-4 py-2 text-right">Jarak</th>
                            <th class="px-4 py-2 text-center">Port</th>
                            <th class="px-4 py-2 text-center">Redaman rata-rata</th>
                            <th class="px-4 py-2 text-center">Rute</th>
                        </tr>
                    </thead>
                    <tbody id="cov-odps" class="divide-y divide-gray-50"></tbody>
                </table>
            </div>
        </div>

        <div class="bg-white rounded-xl border border-slate-200">
            <div class="px-4 py-3 border-b border-slate-100">
                <h3 class="text-sm font-semibold text-gray-800"><i class="fas fa-users text-emerald-500 mr-1.5"></i>10 Pelanggan Terdekat</h3>
                <p class="text-[11px] text-gray-400 mt-0.5">Nama disensor untuk menjaga privasi pelanggan. Redaman = hasil baca ONU terakhir.</p>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 text-xs text-gray-500 uppercase">
                        <tr>
                            <th class="px-4 py-2 text-left">#</th>
                            <th class="px-4 py-2 text-left">Nama</th>
                            <th class="px-4 py-2 text-right">Jarak</th>
                            <th class="px-4 py-2 text-center">Redaman</th>
                            <th class="px-4 py-2 text-left">ODP</th>
                            <th class="px-4 py-2 text-left">Status</th>
                        </tr>
                    </thead>
                    <tbody id="cov-customers" class="divide-y divide-gray-50"></tbody>
                </table>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
(function () {
    const CHECK_URL = @json(route('salesportal.coverage.check'));
    const RADII     = [@json($coveredMeters), @json($nearbyMeters)];
    const RX_COLOR  = { baik: '#22c55e', cukup: '#f59e0b', lemah: '#ef4444', buruk: '#b91c1c' };
    const RX_BADGE  = { baik: 'bg-green-100 text-green-700', cukup: 'bg-amber-100 text-amber-700',
                        lemah: 'bg-orange-100 text-orange-700', buruk: 'bg-red-100 text-red-700' };
    const VERDICT   = {
        tercover: ['bg-green-50 border-green-200 text-green-800', 'fa-circle-check text-green-600'],
        survei:   ['bg-amber-50 border-amber-200 text-amber-800', 'fa-triangle-exclamation text-amber-600'],
        penuh:    ['bg-orange-50 border-orange-200 text-orange-800', 'fa-ban text-orange-600'],
        tidak:    ['bg-red-50 border-red-200 text-red-800', 'fa-circle-xmark text-red-600'],
    };

    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    const fmtDist = m => m >= 1000 ? (m / 1000).toFixed(2).replace('.', ',') + ' km' : m + ' m';
    const fmtRx = rx => rx === null ? '—' : rx.toFixed(2) + ' dBm';
    const rxBadge = (rx, level) => rx === null
        ? '<span class="text-xs text-gray-400">—</span>'
        : `<span class="px-2 py-0.5 rounded text-xs font-mono font-semibold ${RX_BADGE[level] || ''}">${fmtRx(rx)}</span>`;

    const map = L.map('cov-map').setView([-2.5, 118.0], 5);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { attribution: '© OpenStreetMap', maxZoom: 19 }).addTo(map);
    const layer = L.layerGroup().addTo(map);
    let pin = null, seq = 0;

    function msg(text, cls) {
        const el = document.getElementById('cov-msg');
        el.textContent = text || '';
        el.className = 'text-xs ' + (cls || 'text-gray-500') + (text ? '' : ' hidden');
    }

    function setPin(lat, lng) {
        if (pin) pin.setLatLng([lat, lng]);
        else {
            pin = L.marker([lat, lng], { draggable: true, zIndexOffset: 1000 }).addTo(map);
            pin.on('dragend', e => { const p = e.target.getLatLng(); check(p.lat, p.lng); });
        }
        document.getElementById('cov-coord').value = lat.toFixed(7) + ', ' + lng.toFixed(7);
    }

    async function check(lat, lng) {
        if (!isFinite(lat) || !isFinite(lng) || Math.abs(lat) > 90 || Math.abs(lng) > 180) {
            return msg('Koordinat tidak valid.', 'text-red-500');
        }
        setPin(lat, lng);
        const mySeq = ++seq;
        msg('Mengecek coverage…');
        try {
            const r = await fetch(CHECK_URL + '?lat=' + encodeURIComponent(lat) + '&lng=' + encodeURIComponent(lng),
                { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
            const data = await r.json();
            if (mySeq !== seq) return; // ada pengecekan yang lebih baru
            if (!r.ok) {
                const first = data.errors ? Object.values(data.errors)[0][0] : null;
                return msg(first || data.message || 'Gagal mengecek coverage.', 'text-red-500');
            }
            msg('');
            render(data);
        } catch (e) {
            if (mySeq === seq) msg('Gagal mengecek coverage. Periksa koneksi internet.', 'text-red-500');
        }
    }

    function render(data) {
        const { lat, lng } = data.titik;
        layer.clearLayers();
        RADII.forEach((rad, i) => L.circle([lat, lng], { radius: rad, color: i ? '#f59e0b' : '#22c55e',
            weight: 1, fillOpacity: i ? 0.03 : 0.06, dashArray: i ? '4 4' : null, interactive: false }).addTo(layer));

        const bounds = L.latLngBounds([[lat, lng]]);
        data.odps.forEach((o, i) => {
            const icon = L.divIcon({ className: '', html: `<div class="cov-odp-icon" style="width:22px;height:22px">${i + 1}</div>`, iconSize: [22, 22], iconAnchor: [11, 11] });
            L.marker([o.lat, o.lng], { icon }).addTo(layer)
                .bindPopup(`<b>${esc(o.nama)}</b><br>${fmtDist(o.jarak)} · port ${o.sisa === null ? '?' : o.sisa + ' kosong'}`);
            L.polyline([[lat, lng], [o.lat, o.lng]], { color: '#2563eb', weight: 1.5, opacity: i ? 0.35 : 0.8, dashArray: '3 5', interactive: false }).addTo(layer);
            bounds.extend([o.lat, o.lng]);
        });
        data.customers.forEach(c => {
            L.circleMarker([c.lat, c.lng], { radius: 6, weight: 1.5, color: '#fff', fillOpacity: 0.95,
                fillColor: RX_COLOR[c.rx_level] || '#9ca3af' }).addTo(layer)
                .bindPopup(`<b>${esc(c.nama)}</b><br>${fmtDist(c.jarak)} · ${fmtRx(c.rx)}`);
            bounds.extend([c.lat, c.lng]);
        });
        map.fitBounds(bounds.pad(0.15), { maxZoom: 17 });

        const v = data.status, vc = VERDICT[v.kode] || VERDICT.tidak;
        const box = document.getElementById('cov-verdict');
        box.className = 'rounded-xl border px-4 py-3 flex items-start gap-3 ' + vc[0];
        box.innerHTML = `<i class="fas ${vc[1]} text-xl mt-0.5"></i><div><p class="font-semibold">${esc(v.label)}</p>`
            + `<p class="text-sm opacity-90">${esc(v.pesan)}</p>`
            + `<p class="text-[11px] opacity-70 mt-1">Titik: ${lat}, ${lng} · Perkiraan dari jarak garis lurus — kepastian tetap dari survei teknisi.</p></div>`;

        document.getElementById('cov-odps').innerHTML = data.odps.length ? data.odps.map((o, i) => {
            const port = o.kapasitas === null ? `<span class="text-xs text-gray-400">${o.terpakai} terpakai</span>`
                : `<span class="px-2 py-0.5 rounded text-xs font-semibold ${o.sisa > 0 ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700'}">${o.sisa}/${o.kapasitas} kosong</span>`;
            const route = `https://www.google.com/maps/dir/?api=1&origin=${lat},${lng}&destination=${o.lat},${o.lng}`;
            return `<tr><td class="px-4 py-2"><span class="inline-flex w-5 h-5 mr-1.5 rounded bg-blue-600 text-white text-[10px] font-bold items-center justify-center">${i + 1}</span>`
                + `<span class="font-medium text-gray-800">${esc(o.nama)}</span>`
                + (o.alamat ? `<div class="text-[11px] text-gray-400 ml-7">${esc(o.alamat)}</div>` : '') + `</td>`
                + `<td class="px-4 py-2 text-right font-mono text-xs">${fmtDist(o.jarak)}</td>`
                + `<td class="px-4 py-2 text-center">${port}</td>`
                + `<td class="px-4 py-2 text-center">${rxBadge(o.rx_rata, o.rx_level)}</td>`
                + `<td class="px-4 py-2 text-center"><a href="${route}" target="_blank" rel="noopener" class="text-blue-600 hover:underline text-xs"><i class="fas fa-route"></i> Rute</a></td></tr>`;
        }).join('') : '<tr><td colspan="5" class="px-4 py-6 text-center text-gray-400 text-sm">Belum ada ODP berkoordinat.</td></tr>';

        document.getElementById('cov-customers').innerHTML = data.customers.length ? data.customers.map((c, i) =>
            `<tr><td class="px-4 py-2 text-xs text-gray-400">${i + 1}</td>`
            + `<td class="px-4 py-2 font-medium text-gray-800">${esc(c.nama)}</td>`
            + `<td class="px-4 py-2 text-right font-mono text-xs">${fmtDist(c.jarak)}</td>`
            + `<td class="px-4 py-2 text-center">${rxBadge(c.rx, c.rx_level)}</td>`
            + `<td class="px-4 py-2 text-xs text-gray-600">${esc(c.odp || '—')}</td>`
            + `<td class="px-4 py-2 text-xs text-gray-600">${esc(c.status)}</td></tr>`
        ).join('') : '<tr><td colspan="6" class="px-4 py-6 text-center text-gray-400 text-sm">Belum ada pelanggan berkoordinat.</td></tr>';

        document.getElementById('cov-empty').classList.add('hidden');
        document.getElementById('cov-result').classList.remove('hidden');
    }

    // ── Sumber lokasi ────────────────────────────────────────────────
    map.on('click', e => check(e.latlng.lat, e.latlng.lng));

    window.covGps = function () {
        if (!navigator.geolocation) return msg('GPS tidak didukung browser ini.', 'text-red-500');
        const btn = document.getElementById('cov-gps-btn');
        btn.disabled = true;
        msg('Mengambil lokasi GPS…');
        navigator.geolocation.getCurrentPosition(pos => {
            btn.disabled = false;
            check(pos.coords.latitude, pos.coords.longitude);
            if (pos.coords.accuracy > 100) msg('Akurasi GPS rendah (±' + Math.round(pos.coords.accuracy) + ' m). Geser pin bila perlu.', 'text-amber-600');
        }, err => {
            btn.disabled = false;
            msg(err.code === 1 ? 'Izin lokasi ditolak. Aktifkan izin lokasi di browser.' : 'Gagal mendapatkan lokasi GPS.', 'text-red-500');
        }, { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 });
    };

    window.covFromCoord = function () {
        const m = document.getElementById('cov-coord').value.trim().match(/^(-?\d+(?:[.,]\d+)?)\s*[,;\s]\s*(-?\d+(?:[.,]\d+)?)$/);
        if (!m) return msg('Format koordinat: lat, lng — contoh -7.123456, 110.654321', 'text-red-500');
        check(parseFloat(m[1].replace(',', '.')), parseFloat(m[2].replace(',', '.')));
    };

    window.covFromLink = function () {
        const url = document.getElementById('cov-gmaps').value.trim();
        if (!url) return msg('Tempel link Google Maps terlebih dahulu.', 'text-red-500');
        // Pin asli (!3d!4d / q= / ll=) didahulukan; "@lat,lng" = pusat tampilan peta, jadi terakhir.
        const patterns = [
            /!3d(-?\d+\.\d+)!4d(-?\d+\.\d+)/,
            /[?&]q=(-?\d+\.\d+),\s*(-?\d+\.\d+)/,
            /[?&]ll=(-?\d+\.\d+),(-?\d+\.\d+)/,
            /\/search\/(-?\d+\.\d+),\+?(-?\d+\.\d+)/,
            /@(-?\d+\.\d+),(-?\d+\.\d+)/,
        ];
        for (const re of patterns) {
            const m = url.match(re);
            if (m) return check(parseFloat(m[1]), parseFloat(m[2]));
        }
        msg('Membaca link pendek…');
        fetch('/util/resolve-gmaps?url=' + encodeURIComponent(url), { headers: { 'Accept': 'application/json' } })
            .then(r => r.json())
            .then(d => (d.lat && d.lng) ? check(parseFloat(d.lat), parseFloat(d.lng)) : msg(d.error || 'Koordinat tidak ditemukan di link.', 'text-red-500'))
            .catch(() => msg('Gagal membaca link Google Maps.', 'text-red-500'));
    };

    document.getElementById('cov-coord').addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); covFromCoord(); } });
    document.getElementById('cov-gmaps').addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); covFromLink(); } });
})();
</script>
@endpush
@endsection
