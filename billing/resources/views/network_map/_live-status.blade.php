{{--
    Status Live Peta Jaringan (rilis 1.0.53).
    Di-@include dari network_map/index.blade.php (di dalam @push('scripts'), SETELAH
    script utama) hanya bila route network-map.status ada. Mengandalkan variabel &
    fungsi global script utama: map, allData, custMarkers, odpMarkers, custLayer,
    lineLayer, allLines, custPinIcon, nmSetIcon, applyPppoeColors, openOdpPopup,
    pppoeOnlineSet, connectMode, selectedOdp, covIsolated.
    Hook yang dipanggil script utama: nmLiveCustIcon, nmLiveCustPopupRow,
    nmLiveOdpPopupRow, nmLiveAfterRender, nmLiveAfterLines, nmLiveLayers.
--}}
<style>
.nm-live-ctrl { width: 270px; max-width: calc(100vw - 70px); background: #fff; color: #1f2937;
    border: 1px solid #e5e7eb; border-radius: 12px; box-shadow: 0 4px 16px rgba(0,0,0,.18);
    font-size: 12px; line-height: 1.35; overflow: hidden; }
.nm-live-ctrl * { box-sizing: border-box; }
.nm-live-head { display: flex; align-items: center; gap: 6px; padding: 8px 10px; border-bottom: 1px solid #f1f5f9; }
.nm-live-ctrl.collapsed .nm-live-head { border-bottom: 0; }
.nm-live-title { font-weight: 700; font-size: 12px; flex: 1; min-width: 0; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.nm-live-dot { width: 8px; height: 8px; border-radius: 50%; background: #16a34a; flex-shrink: 0; }
.nm-live-dot.err { background: #dc2626; } .nm-live-dot.load { background: #eab308; animation: nm-live-blink 1s infinite; }
@keyframes nm-live-blink { 50% { opacity: .3; } }
.nm-live-ibtn { border: 0; background: transparent; color: #6b7280; cursor: pointer; padding: 2px 5px; border-radius: 6px; font-size: 12px; }
.nm-live-ibtn:hover { background: #f3f4f6; color: #111827; }
.nm-live-body { padding: 8px 10px 10px; max-height: min(60vh, 470px); overflow-y: auto; }
.nm-live-ctrl.collapsed .nm-live-body { display: none; }
.nm-live-mini { font-size: 11px; font-weight: 600; white-space: nowrap; }
.nm-live-meta { color: #6b7280; font-size: 10.5px; margin-bottom: 6px; }
.nm-live-note { background: #fefce8; border: 1px solid #fde68a; color: #854d0e; border-radius: 8px; padding: 6px 8px; font-size: 11px; margin-bottom: 6px; }
.nm-live-errmsg { background: #fef2f2; border: 1px solid #fecaca; color: #b91c1c; border-radius: 8px; padding: 5px 8px; font-size: 11px; margin-bottom: 6px; }
.nm-live-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 4px; margin-bottom: 8px; }
.nm-live-stat { display: flex; align-items: center; justify-content: space-between; gap: 4px; border: 1px solid #f1f5f9; background: #f8fafc;
    border-radius: 8px; padding: 4px 7px; cursor: pointer; text-align: left; font: inherit; color: inherit; }
.nm-live-stat:hover { border-color: #cbd5e1; }
.nm-live-stat.active { border-color: #2563eb; box-shadow: 0 0 0 1px #2563eb inset; }
.nm-live-stat span:first-child { font-size: 10.5px; color: #6b7280; display: flex; align-items: center; gap: 4px; }
.nm-live-stat b { font-size: 13px; }
.nm-live-sw { display: inline-block; width: 8px; height: 8px; border-radius: 50%; flex-shrink: 0; }
.nm-live-chips { display: flex; flex-wrap: wrap; gap: 4px; margin-bottom: 8px; }
.nm-live-chip { border: 1px solid #e5e7eb; background: #fff; color: #374151; border-radius: 999px; padding: 2px 9px; font-size: 11px; cursor: pointer; font: inherit; font-size: 11px; }
.nm-live-chip.active { background: #2563eb; border-color: #2563eb; color: #fff; }
.nm-live-sec { font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: .04em; color: #6b7280; margin: 8px 0 4px; }
.nm-live-item { display: flex; align-items: center; gap: 6px; padding: 4px 6px; border-radius: 6px; cursor: pointer; }
.nm-live-item:hover { background: #f3f4f6; }
.nm-live-item .nm-live-name { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.nm-live-inc { border: 1px solid #fee2e2; background: #fff7f7; border-radius: 8px; padding: 5px 7px; margin-bottom: 4px; }
.nm-live-inc a { color: #2563eb; text-decoration: none; font-weight: 600; }
.nm-live-sev { display: inline-block; padding: 0 6px; border-radius: 999px; font-size: 9.5px; font-weight: 700; background: #fee2e2; color: #b91c1c; }
.nm-live-legend { display: grid; grid-template-columns: 1fr 1fr; gap: 3px 8px; font-size: 10.5px; color: #4b5563; }
.nm-live-legend div { display: flex; align-items: center; gap: 5px; }
.nm-live-empty { color: #9ca3af; font-size: 11px; padding: 2px 0; }
/* Badge kecil di pin pelanggan */
.nm-live-badges { position: absolute; top: -7px; right: -9px; display: flex; gap: 1px; }
.nm-live-badge { min-width: 13px; height: 13px; border-radius: 7px; padding: 0 3px; font-size: 8px; font-weight: 700; line-height: 13px; color: #fff;
    text-align: center; border: 1px solid #fff; box-shadow: 0 1px 2px rgba(0,0,0,.3); }
.nm-live-badge.unpaid { background: #d97706; } .nm-live-badge.ticket { background: #2563eb; }
/* Lingkaran berdenyut ODP terduga gangguan */
.nm-live-ring, .nm-live-ring * { pointer-events: none !important; }
.nm-live-ring .r1, .nm-live-ring .r2 { position: absolute; inset: 0; border-radius: 50%; border: 3px solid #dc2626; }
.nm-live-ring .r1 { opacity: .55; }
.nm-live-ring .r2 { animation: nm-live-pulse 1.6s ease-out infinite; }
@keyframes nm-live-pulse { 0% { transform: scale(.6); opacity: 1; } 100% { transform: scale(1.45); opacity: 0; } }
.nm-live-incident-pin { width: 26px; height: 26px; border-radius: 50%; background: #dc2626; color: #fff; display: flex; align-items: center; justify-content: center;
    font-size: 14px; border: 2px solid #fff; box-shadow: 0 2px 8px rgba(0,0,0,.4); }
#btn-live.live-on { background: #16a34a; color: #fff; border-color: #16a34a; }
@media (max-width: 640px) {
    .nm-live-ctrl { width: 230px; }
    .nm-live-body { max-height: 45vh; }
}
html.dark .nm-live-ctrl { background: #1f2937; color: #e5e7eb; border-color: #374151; }
html.dark .nm-live-head { border-color: #374151; }
html.dark .nm-live-stat { background: #111827; border-color: #374151; }
html.dark .nm-live-stat span:first-child, html.dark .nm-live-meta, html.dark .nm-live-sec, html.dark .nm-live-legend { color: #9ca3af; }
html.dark .nm-live-chip { background: #111827; border-color: #374151; color: #d1d5db; }
html.dark .nm-live-chip.active { background: #2563eb; border-color: #2563eb; color: #fff; }
html.dark .nm-live-item:hover, html.dark .nm-live-ibtn:hover { background: #374151; color: #f9fafb; }
html.dark .nm-live-inc { background: #2b1d1d; border-color: #7f1d1d; }
html.dark .nm-live-inc a { color: #93c5fd; }
html.dark .nm-live-note { background: #3a2f0b; border-color: #854d0e; color: #fde68a; }
html.dark .nm-live-errmsg { background: #3b1414; border-color: #7f1d1d; color: #fca5a5; }
</style>
<script>
(function () {
    const URL_LIVE   = @json(route('network-map.status'));
    const REFRESH_MS = 60000;
    const COLORS     = { online: '#16a34a', offline: '#dc2626', unknown: '#9ca3af', isolir: '#9333ea' };
    const CAT_LABEL  = { online: 'Online', offline: 'Offline', unknown: 'Belum diketahui', isolir: 'Isolir' };
    const SOURCE_LABEL = { radius: 'RADIUS', mikrotik: 'MikroTik', mixed: 'RADIUS + MikroTik', none: 'Tidak ada' };
    const CHIPS = [['all', 'Semua'], ['offline', 'Offline'], ['isolir', 'Isolir'], ['unpaid', 'Menunggak'], ['ticket', 'Ada tiket']];

    const S = {
        on: true, enabled: false, data: null, filter: 'all', timer: null, fetching: false,
        error: null, disabled: false, lastFetch: 0, collapsed: false, ctrl: null, box: null,
        ringLayer: null, incidentLayer: null, hidden: new Set(),
    };
    window.nmLive = S;

    // ── util ──────────────────────────────────────────────────────────────
    function esc(v) {
        return String(v ?? '').replace(/[&<>"']/g, ch => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ch]));
    }
    function safeUrl(u) {
        u = String(u || '').trim();
        return /^(https?:\/\/|\/(?!\/))/i.test(u) ? u : null;
    }
    function num(v) { const n = Number(v); return isFinite(n) ? n : 0; }
    function store(k, v) { try { localStorage.setItem(k, v); } catch (e) {} }
    function load(k) { try { return localStorage.getItem(k); } catch (e) { return null; } }
    function fmtTime(iso) {
        if (!iso) return '—';
        const d = new Date(iso);
        if (isNaN(d.getTime())) return esc(iso);
        return d.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit', second: '2-digit' });
    }
    function fmtDateTime(iso) {
        if (!iso) return '';
        const d = new Date(iso);
        if (isNaN(d.getTime())) return esc(iso);
        return d.toLocaleString('id-ID', { day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit' });
    }
    function stOf(id) {
        const cs = S.data && S.data.customers;
        return cs ? (cs[id] || cs[String(id)] || null) : null;
    }
    function catOf(s) {
        if (!s) return 'unknown';
        if (s.isolir) return 'isolir';
        if (s.online === true) return 'online';
        if (s.online === false) return 'offline';
        return 'unknown';
    }
    function odpStOf(id) {
        const os = S.data && S.data.odps;
        return os ? (os[id] || os[String(id)] || null) : null;
    }
    function active() { return S.on && S.enabled && !!S.data; }
    function matches(c) {
        const f = S.filter;
        if (f === 'all') return true;
        const s = stOf(c.id);
        if (f === 'unpaid') return !!s && num(s.unpaid) > 0;
        if (f === 'ticket') return !!s && !!s.ticket;
        return catOf(s) === f;
    }

    // ── hook: ikon pin pelanggan (dipanggil dari custPinIcon) ──────────────
    window.nmLiveCustIcon = function (c, highlight) {
        if (!active() || !c || c.id == null) return null;
        const s   = stOf(c.id);
        const bg  = COLORS[catOf(s)];
        const scale = highlight ? 'transform:scale(1.5);transform-origin:bottom center;' : '';
        let badges = '';
        if (s && num(s.unpaid) > 0) badges += `<span class="nm-live-badge unpaid" title="Menunggak ${num(s.unpaid)} tagihan">${num(s.unpaid) > 9 ? '9+' : num(s.unpaid)}</span>`;
        if (s && s.ticket) badges += `<span class="nm-live-badge ticket" title="Ada tiket terbuka">!</span>`;
        return L.divIcon({
            html: `<div style="position:relative;width:22px;height:28px;${scale}">
                <div style="width:20px;height:20px;background:${bg};border-radius:50% 50% 50% 0;transform:rotate(-45deg);display:flex;align-items:center;justify-content:center;box-shadow:0 2px 6px rgba(0,0,0,.35);border:2px solid rgba(255,255,255,.85)">
                    <i class="fas fa-user" style="transform:rotate(45deg);font-size:8px;color:#fff;opacity:0.95"></i>
                </div>
                ${badges ? `<div class="nm-live-badges">${badges}</div>` : ''}
            </div>`,
            iconSize: [22, 28], iconAnchor: [11, 28], className: ''
        });
    };
    function custSig(c) {
        const s = stOf(c.id);
        return catOf(s) + '|' + (s ? num(s.unpaid) : 0) + '|' + (s && s.ticket ? 1 : 0);
    }

    // ── hook: baris status live di popup pelanggan / ODP ───────────────────
    window.nmLiveCustPopupRow = function (c) {
        if (!active() || !c) return '';
        const s   = stOf(c.id);
        const cat = catOf(s);
        const onTxt = !s || s.online == null ? '—' : (s.online ? 'Online' : 'Offline');
        const onCol = !s || s.online == null ? '#6b7280' : (s.online ? COLORS.online : COLORS.offline);
        const parts = [`<span style="font-weight:700;color:${onCol}">${onTxt}</span>`];
        if (s && s.isolir) parts.push(`<span style="font-weight:700;color:${COLORS.isolir}">Isolir</span>`);
        if (s && num(s.unpaid) > 0) parts.push(`<span style="font-weight:600;color:#d97706">Tunggakan ${num(s.unpaid)} tagihan</span>`);
        if (s && s.ticket) parts.push(`<span style="font-weight:600;color:#2563eb">Tiket terbuka</span>`);
        return `<div style="display:flex;flex-wrap:wrap;align-items:center;gap:4px 6px;margin-top:5px;font-size:11px">
            <span style="display:inline-block;width:8px;height:8px;border-radius:50%;background:${COLORS[cat]};flex-shrink:0"></span>
            <span style="color:#6b7280">Status live:</span> ${parts.join('<span style="color:#d1d5db">·</span>')}
        </div>`;
    };
    window.nmLiveOdpPopupRow = function (odp) {
        if (!active() || !odp) return '';
        const o = odpStOf(odp.id);
        if (!o) return '';
        const col = o.suspect ? COLORS.offline : '#6b7280';
        return `<div style="margin:-4px 0 8px;font-size:11px;color:${col};${o.suspect ? 'font-weight:700' : ''}">
            ${o.suspect ? '⚠ Terduga gangguan — ' : 'Status live: '}${num(o.offline)} dari ${num(o.total)} pelanggan offline
        </div>`;
    };

    // ── terapkan status ke peta ───────────────────────────────────────────
    function refreshCustIcons() {
        (allData.customers || []).forEach(c => {
            const m = custMarkers[c.id];
            if (!m) return;
            const sig = custSig(c);
            if (m._liveSig === sig) return;
            m._liveSig = sig;
            m.setIcon(custPinIcon(c, !!(connectMode && selectedOdp && !c.odp_id)));
        });
    }

    function custIdFromLineKey(key) {
        const i = key.indexOf('-cust-');
        return i < 0 ? null : parseInt(key.slice(i + 6), 10);
    }

    function applyFilter() {
        const on = active();
        S.hidden = new Set();
        (allData.customers || []).forEach(c => {
            const m = custMarkers[c.id];
            if (!m) return;
            const show = !on || matches(c);
            if (!show) S.hidden.add(c.id);
            if (show && !custLayer.hasLayer(m)) custLayer.addLayer(m);
            else if (!show && custLayer.hasLayer(m)) custLayer.removeLayer(m);
        });
        applyLineFilter();
    }
    function applyLineFilter() {
        (allLines || []).forEach(({ key, line }) => {
            const id = custIdFromLineKey(key);
            if (id == null) return;
            const show = !S.hidden.has(id);
            if (show && !lineLayer.hasLayer(line)) lineLayer.addLayer(line);
            else if (!show && lineLayer.hasLayer(line)) lineLayer.removeLayer(line);
        });
    }

    function isolatedByCoverage() { return typeof covIsolated !== 'undefined' && covIsolated; }

    function renderRings() {
        if (!S.ringLayer) S.ringLayer = L.layerGroup();
        S.ringLayer.clearLayers();
        if (!active()) { S.ringLayer.remove(); return; }
        (allData.odps || []).forEach(odp => {
            const o = odpStOf(odp.id);
            if (!o || !o.suspect || !odp.lat || !odp.lng) return;
            L.marker([odp.lat, odp.lng], {
                icon: L.divIcon({ html: '<div class="r1"></div><div class="r2"></div>', className: 'nm-live-ring', iconSize: [46, 46], iconAnchor: [23, 23] }),
                interactive: false, keyboard: false, zIndexOffset: -500,
            }).addTo(S.ringLayer);
        });
        if (!isolatedByCoverage() && !map.hasLayer(S.ringLayer)) S.ringLayer.addTo(map);
    }

    function incidentPopup(inc) {
        const u = safeUrl(inc.url);
        const areas = Array.isArray(inc.areas) ? inc.areas.map(esc).join(', ') : '';
        return `<div style="min-width:200px;font-size:12px">
            <div style="font-weight:700;font-size:13px;margin-bottom:3px">⚠ ${esc(inc.title || 'Insiden')}</div>
            <div style="margin-bottom:3px">${inc.severity ? `<span class="nm-live-sev">${esc(inc.severity)}</span> ` : ''}<span style="color:#6b7280">${esc(inc.status || '')}</span></div>
            ${areas ? `<div style="font-size:11px;color:#374151">Area: ${areas}</div>` : ''}
            ${inc.started_at ? `<div style="font-size:11px;color:#6b7280">Mulai: ${fmtDateTime(inc.started_at)}</div>` : ''}
            ${u ? `<a href="${esc(u)}" style="display:inline-block;margin-top:6px;color:#2563eb;font-weight:600;text-decoration:none">Buka insiden →</a>` : ''}
        </div>`;
    }
    function incidents() { return (S.data && Array.isArray(S.data.incidents)) ? S.data.incidents : []; }
    function incLatLng(inc) {
        const lat = parseFloat(inc.lat), lng = parseFloat(inc.lng);
        return (isFinite(lat) && isFinite(lng) && (lat !== 0 || lng !== 0)) ? [lat, lng] : null;
    }
    function renderIncidents() {
        if (!S.incidentLayer) S.incidentLayer = L.layerGroup();
        S.incidentLayer.clearLayers();
        if (!active()) { S.incidentLayer.remove(); return; }
        incidents().forEach(inc => {
            const ll = incLatLng(inc);
            if (!ll) return;
            L.marker(ll, {
                icon: L.divIcon({ html: '<div class="nm-live-incident-pin">⚠</div>', className: '', iconSize: [26, 26], iconAnchor: [13, 13] }),
                zIndexOffset: 1000,
            }).bindPopup(incidentPopup(inc), { maxWidth: 260 }).addTo(S.incidentLayer);
        });
        if (!isolatedByCoverage() && !map.hasLayer(S.incidentLayer)) S.incidentLayer.addTo(map);
    }

    // ── panel ringkasan (Leaflet control, ikut tampil saat fullscreen) ─────
    function createControl() {
        const Ctrl = L.Control.extend({
            options: { position: 'topright' },
            onAdd: function () {
                const box = L.DomUtil.create('div', 'nm-live-ctrl');
                L.DomEvent.disableClickPropagation(box);
                L.DomEvent.disableScrollPropagation(box);
                box.addEventListener('click', onPanelClick);
                return box;
            },
        });
        S.ctrl = new Ctrl();
    }
    function showControl(show) {
        if (!S.ctrl) createControl();
        if (show && !S.box) { S.ctrl.addTo(map); S.box = S.ctrl.getContainer(); }
        else if (!show && S.box) { S.ctrl.remove(); S.box = null; }
        if (show) renderPanel();
    }

    function statBtn(key, label, value, color) {
        const sw = color ? `<i class="nm-live-sw" style="background:${color}"></i>` : '';
        const act = S.filter === key ? ' active' : '';
        return `<button type="button" class="nm-live-stat${act}" data-act="filter" data-key="${key}"><span>${sw}${label}</span><b>${num(value)}</b></button>`;
    }
    function renderPanel() {
        const box = S.box;
        if (!box) return;
        box.classList.toggle('collapsed', S.collapsed);
        const d   = S.data || {};
        const sum = d.summary || {};
        const src = d.source || 'none';
        const dotCls = S.fetching ? 'load' : (S.error ? 'err' : '');
        const head = `<div class="nm-live-head">
            <span class="nm-live-dot ${dotCls}"></span>
            <span class="nm-live-title">Status Live</span>
            ${S.collapsed && S.data ? `<span class="nm-live-mini"><span style="color:${COLORS.online}">${num(sum.online)}</span> / <span style="color:${COLORS.offline}">${num(sum.offline)}</span></span>` : ''}
            <button type="button" class="nm-live-ibtn" data-act="refresh" title="Refresh sekarang"><i class="fas fa-rotate-right${S.fetching ? ' fa-spin' : ''}"></i></button>
            <button type="button" class="nm-live-ibtn" data-act="collapse" title="${S.collapsed ? 'Buka panel' : 'Ciutkan panel'}"><i class="fas fa-chevron-${S.collapsed ? 'down' : 'up'}"></i></button>
        </div>`;

        if (!S.data) {
            box.innerHTML = head + `<div class="nm-live-body">${S.error ? `<div class="nm-live-errmsg">${esc(S.error)}</div>` : '<div class="nm-live-empty">Memuat status…</div>'}</div>`;
            return;
        }

        const odpsById = {};
        (allData.odps || []).forEach(o => { odpsById[o.id] = o; });
        const suspects = Object.keys(d.odps || {})
            .map(id => ({ id, st: d.odps[id], odp: odpsById[id] }))
            .filter(x => x.st && x.st.suspect)
            .sort((a, b) => num(b.st.offline) - num(a.st.offline));
        const incs = incidents();

        const suspectHtml = suspects.length
            ? suspects.slice(0, 30).map(x => `<div class="nm-live-item" data-act="odp" data-id="${esc(x.id)}" title="Zoom ke ODP">
                    <i class="nm-live-sw" style="background:${COLORS.offline}"></i>
                    <span class="nm-live-name">${esc(x.odp ? x.odp.name : 'ODP #' + x.id)}</span>
                    <span style="color:${COLORS.offline};font-weight:700;white-space:nowrap">${num(x.st.offline)}/${num(x.st.total)}</span>
                </div>`).join('') + (suspects.length > 30 ? `<div class="nm-live-empty">+${suspects.length - 30} ODP lain</div>` : '')
            : '<div class="nm-live-empty">Tidak ada</div>';

        const incHtml = incs.length
            ? incs.map((inc, i) => {
                const u = safeUrl(inc.url);
                const areas = Array.isArray(inc.areas) && inc.areas.length ? inc.areas.map(esc).join(', ') : '';
                const hasLL = !!incLatLng(inc);
                return `<div class="nm-live-inc">
                    <div style="display:flex;gap:6px;align-items:flex-start">
                        <span style="flex:1;min-width:0;font-weight:700">${esc(inc.title || 'Insiden')}</span>
                        ${inc.severity ? `<span class="nm-live-sev">${esc(inc.severity)}</span>` : ''}
                    </div>
                    <div style="color:#6b7280;font-size:10.5px">${esc(inc.status || '')}${inc.started_at ? ' · ' + fmtDateTime(inc.started_at) : ''}${areas ? ' · ' + areas : ''}</div>
                    <div style="display:flex;gap:10px;margin-top:2px">
                        ${u ? `<a href="${esc(u)}">Buka →</a>` : ''}
                        ${hasLL ? `<a href="#" data-act="inc" data-idx="${i}">Lihat di peta</a>` : ''}
                    </div>
                </div>`;
            }).join('')
            : '<div class="nm-live-empty">Tidak ada insiden aktif</div>';

        const body = `<div class="nm-live-body">
            <div class="nm-live-meta">Sumber: <b>${esc(SOURCE_LABEL[src] || src)}</b> · Update ${fmtTime(d.generated_at)}</div>
            ${src === 'none' ? '<div class="nm-live-note">Status online belum tersedia — hubungkan RADIUS/MikroTik.</div>' : ''}
            ${S.error ? `<div class="nm-live-errmsg">${esc(S.error)}</div>` : ''}
            <div class="nm-live-grid">
                ${statBtn('online', 'Online', sum.online, COLORS.online)}
                ${statBtn('offline', 'Offline', sum.offline, COLORS.offline)}
                ${statBtn('unknown', 'Belum diketahui', sum.unknown, COLORS.unknown)}
                ${statBtn('isolir', 'Isolir', sum.isolir, COLORS.isolir)}
                ${statBtn('unpaid', 'Menunggak', sum.unpaid, '#d97706')}
                ${statBtn('ticket', 'Tiket terbuka', sum.open_tickets, '#2563eb')}
                <button type="button" class="nm-live-stat" data-act="fit-odps"><span><i class="nm-live-sw" style="background:#dc2626;box-shadow:0 0 0 2px #fecaca"></i>ODP gangguan</span><b>${num(sum.suspect_odps != null ? sum.suspect_odps : suspects.length)}</b></button>
                <button type="button" class="nm-live-stat" data-act="fit-inc"><span>⚠ Insiden aktif</span><b>${num(sum.incidents != null ? sum.incidents : incs.length)}</b></button>
            </div>
            <div class="nm-live-chips">
                ${CHIPS.map(([k, l]) => `<button type="button" class="nm-live-chip${S.filter === k ? ' active' : ''}" data-act="filter" data-key="${k}">${l}</button>`).join('')}
            </div>
            ${S.filter !== 'all' ? `<div class="nm-live-meta">Menampilkan ${num((allData.customers || []).filter(c => custMarkers[c.id]).length - S.hidden.size)} pelanggan (filter: ${esc(filterLabel(S.filter))})</div>` : ''}
            <div class="nm-live-sec">ODP terduga gangguan</div>
            ${suspectHtml}
            <div class="nm-live-sec">Insiden aktif</div>
            ${incHtml}
            <div class="nm-live-sec">Legenda</div>
            <div class="nm-live-legend">
                <div><i class="nm-live-sw" style="background:${COLORS.online}"></i>Online</div>
                <div><i class="nm-live-sw" style="background:${COLORS.offline}"></i>Offline</div>
                <div><i class="nm-live-sw" style="background:${COLORS.unknown}"></i>Belum diketahui</div>
                <div><i class="nm-live-sw" style="background:${COLORS.isolir}"></i>Isolir</div>
                <div><span class="nm-live-badge unpaid" style="display:inline-block">2</span>Tunggakan</div>
                <div><span class="nm-live-badge ticket" style="display:inline-block">!</span>Tiket terbuka</div>
                <div><i class="nm-live-sw" style="background:transparent;border:2px solid #dc2626;width:10px;height:10px"></i>ODP gangguan</div>
                <div><span style="color:#dc2626">⚠</span>Insiden</div>
            </div>
        </div>`;
        box.innerHTML = head + body;
    }
    function filterLabel(k) {
        const chip = CHIPS.find(x => x[0] === k);
        return chip ? chip[1] : (CAT_LABEL[k] || k);
    }

    function onPanelClick(e) {
        const el = e.target.closest('[data-act]');
        if (!el || !S.box || !S.box.contains(el)) return;
        const act = el.getAttribute('data-act');
        if (act === 'refresh') { fetchLive(true); return; }
        if (act === 'collapse') { S.collapsed = !S.collapsed; store('nm_live_collapsed', S.collapsed ? '1' : '0'); renderPanel(); return; }
        if (act === 'filter') {
            const k = el.getAttribute('data-key');
            S.filter = (S.filter === k && k !== 'all') ? 'all' : k;
            applyFilter(); renderPanel(); return;
        }
        if (act === 'odp') { zoomOdp(el.getAttribute('data-id')); return; }
        if (act === 'fit-odps') {
            const pts = (allData.odps || []).filter(o => { const s = odpStOf(o.id); return s && s.suspect && o.lat && o.lng; }).map(o => [o.lat, o.lng]);
            fitPts(pts); return;
        }
        if (act === 'fit-inc') { fitPts(incidents().map(incLatLng).filter(Boolean)); return; }
        if (act === 'inc') {
            e.preventDefault();
            const inc = incidents()[parseInt(el.getAttribute('data-idx'), 10)];
            const ll = inc && incLatLng(inc);
            if (ll) {
                map.setView(ll, Math.max(map.getZoom(), 16));
                S.incidentLayer && S.incidentLayer.eachLayer(m => { const p = m.getLatLng(); if (p.lat === ll[0] && p.lng === ll[1]) m.openPopup(); });
            }
        }
    }
    function fitPts(pts) {
        if (!pts.length) return;
        if (pts.length === 1) map.setView(pts[0], Math.max(map.getZoom(), 16));
        else map.fitBounds(pts, { padding: [40, 40], maxZoom: 17 });
    }
    function zoomOdp(id) {
        const odp = (allData.odps || []).find(o => String(o.id) === String(id));
        if (!odp || !odp.lat || !odp.lng) return;
        map.setView([odp.lat, odp.lng], Math.max(map.getZoom(), 17));
        const m = odpMarkers[odp.id];
        if (m && typeof openOdpPopup === 'function') setTimeout(() => openOdpPopup(odp, m), 250);
    }

    // ── ambil data ────────────────────────────────────────────────────────
    async function fetchLive(fresh) {
        if (S.fetching) return;
        S.fetching = true;
        renderPanel();
        let ctl = null, to = null;
        try {
            ctl = typeof AbortController !== 'undefined' ? new AbortController() : null;
            if (ctl) to = setTimeout(() => ctl.abort(), 25000);
            const res = await fetch(URL_LIVE + (fresh ? (URL_LIVE.indexOf('?') >= 0 ? '&' : '?') + 'fresh=1' : ''), {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                cache: 'no-store', credentials: 'same-origin', signal: ctl ? ctl.signal : undefined,
            });
            if (!res.ok) throw new Error('HTTP ' + res.status);
            const data = await res.json();
            S.lastFetch = Date.now();
            S.error = null;
            if (!data || data.enabled === false) { disableFeature(); return; }
            S.enabled = true;
            S.disabled = false;
            S.data = data;
            setButtonVisible(true);
            if (S.on) { showControl(true); applyLive(); }
        } catch (e) {
            S.lastFetch = Date.now();
            S.error = 'Gagal memuat status live' + (e && e.name === 'AbortError' ? ' (timeout)' : '') + '. Mencoba lagi otomatis.';
        } finally {
            if (to) clearTimeout(to);
            S.fetching = false;
            renderPanel();
        }
    }

    function applyLive() {
        if (!active()) return;
        refreshCustIcons();
        applyFilter();
        renderRings();
        renderIncidents();
        renderPanel();
    }

    function startTimer() {
        stopTimer();
        S.timer = setInterval(() => {
            if (S.on && document.visibilityState === 'visible') fetchLive(false);
        }, REFRESH_MS);
    }
    function stopTimer() { if (S.timer) { clearInterval(S.timer); S.timer = null; } }

    function restoreOriginal() {
        // Kembalikan ikon semula (sama seperti alur renderAll + polling PPPoE).
        (allData.customers || []).forEach(c => {
            const m = custMarkers[c.id];
            if (!m) return;
            m._liveSig = undefined;
            nmSetIcon(m, custPinIcon(c, !!(connectMode && selectedOdp && !c.odp_id)));
        });
        if (pppoeOnlineSet.size > 0) applyPppoeColors();
        applyFilter();          // active() = false → semua marker & garis tampil lagi
        renderRings();
        renderIncidents();
    }

    function setOn(on) {
        S.on = !!on;
        store('nm_live_on', S.on ? '1' : '0');
        updateButton();
        if (S.on) {
            showControl(true);
            startTimer();
            if (S.data) applyLive();
            fetchLive(false);
        } else {
            stopTimer();
            showControl(false);
            restoreOriginal();
        }
    }
    window.nmLiveToggle = function () { setOn(!S.on); };

    function disableFeature() {
        const wasActive = active();
        S.enabled = false;
        S.disabled = true;
        S.data = null;
        stopTimer();
        setButtonVisible(false);
        showControl(false);
        if (wasActive) restoreOriginal();
    }

    function setButtonVisible(v) {
        const b = document.getElementById('btn-live');
        if (b) b.classList.toggle('hidden', !v);
        updateButton();
    }
    function updateButton() {
        const b = document.getElementById('btn-live');
        if (!b) return;
        b.classList.toggle('live-on', S.on);
        b.setAttribute('aria-pressed', S.on ? 'true' : 'false');
        const l = document.getElementById('btn-live-label');
        if (l) l.textContent = S.on ? 'Status Live: ON' : 'Status Live: OFF';
    }

    // ── hook dari script utama ─────────────────────────────────────────────
    window.nmLiveAfterRender = function () {
        if (!active()) return;
        // renderAll baru saja membuat marker lewat custPinIcon (sudah berwarna live) -
        // cukup catat signature-nya, tanpa setIcon ulang ribuan marker.
        (allData.customers || []).forEach(c => { const m = custMarkers[c.id]; if (m) m._liveSig = custSig(c); });
        applyFilter();
        renderRings();
        renderPanel();
    };
    window.nmLiveAfterLines = function () {
        if (active() && S.hidden.size) applyLineFilter();
    };
    window.nmLiveLayers = function () {
        return active() ? [S.ringLayer, S.incidentLayer].filter(Boolean) : [];
    };

    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'visible' && S.on && S.enabled && Date.now() - S.lastFetch > REFRESH_MS) fetchLive(false);
    });

    document.addEventListener('DOMContentLoaded', function () {
        if (typeof map === 'undefined' || !map) return;
        S.on = load('nm_live_on') !== '0';
        const c = load('nm_live_collapsed');
        S.collapsed = c === null ? window.innerWidth < 640 : c === '1';
        updateButton();
        // Satu fetch awal (juga saat OFF) untuk tahu apakah fitur diaktifkan.
        fetchLive(false).then(() => { if (S.on && !S.disabled) startTimer(); });
    });
})();
</script>
