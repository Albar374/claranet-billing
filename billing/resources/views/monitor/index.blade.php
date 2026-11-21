@extends('layouts.app')
@section('title', 'Monitor Alur Sistem')
@section('breadcrumb')
<span><i class="fas fa-shield-halved mr-1"></i> Developer</span> / <span>Monitor</span>
@endsection

@section('content')
<div class="space-y-4">
    <div class="flex items-start justify-between gap-3 flex-wrap">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Monitor Alur Sistem</h1>
            <p class="text-gray-500 text-sm mt-1">Jaring dinamis aktivitas realtime: chat, pembayaran, sinkronisasi, PPPoE online/offline — per pelanggan.</p>
        </div>
        <div class="flex items-center gap-2">
            <span id="mon-conn" class="text-[11px] px-2.5 py-1 rounded-full bg-gray-100 text-gray-500"><i class="fas fa-circle text-[7px] mr-1"></i> menghubungkan…</span>
            <button id="mon-toggle" class="text-sm px-3 py-1.5 rounded-lg bg-gray-700 text-white hover:bg-gray-800"><i class="fas fa-pause mr-1"></i> Jeda</button>
            <button id="mon-fs" class="text-sm px-3 py-1.5 rounded-lg bg-indigo-600 text-white hover:bg-indigo-700"><i class="fas fa-expand mr-1"></i> Layar Penuh</button>
            <button id="office-open" class="text-sm px-3 py-1.5 rounded-lg bg-amber-500 text-white hover:bg-amber-600"><i class="fas fa-building-user mr-1"></i> Open Office</button>
            <a href="{{ route('monitor.gangguan') }}" class="text-sm px-3 py-1.5 rounded-lg bg-rose-600 text-white hover:bg-rose-700"><i class="fas fa-triangle-exclamation mr-1"></i> Laporan Gangguan</a>
        </div>
    </div>

    {{-- Konfigurasi push PPPoE-offline ke NOC Online --}}
    <details class="bg-white border border-gray-200 rounded-xl px-4 py-3 text-sm" {{ ($noc['enabled'] ?? false) ? '' : '' }}>
        <summary class="cursor-pointer font-semibold text-gray-700 flex items-center gap-2">
            <i class="fas fa-satellite-dish text-teal-500"></i> Integrasi NOC Online
            <span class="text-[11px] px-2 py-0.5 rounded-full {{ ($noc['enabled'] ?? false) ? 'bg-emerald-100 text-emerald-700' : 'bg-gray-100 text-gray-500' }}">
                {{ ($noc['enabled'] ?? false) ? 'Aktif' : 'Nonaktif' }}
            </span>
        </summary>
        <form method="POST" action="{{ route('monitor.noc-push') }}" class="mt-3 grid grid-cols-1 md:grid-cols-4 gap-3 items-end">
            @csrf
            <label class="flex items-center gap-2 text-gray-700 md:col-span-4">
                <input type="checkbox" name="enabled" value="1" @checked($noc['enabled'] ?? false)>
                Saat PPPoE pelanggan aktif OFFLINE, push ke NOC untuk auto-diagnosa (cek tiap menit)
            </label>
            <div class="md:col-span-2">
                <label class="block text-xs text-gray-500 mb-1">Base URL NOC</label>
                <input name="base_url" value="{{ $noc['base_url'] ?? '' }}" placeholder="http://10.1.200.15:3200"
                       class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
            </div>
            <div>
                <label class="block text-xs text-gray-500 mb-1">API Key NOC</label>
                <input name="api_key" placeholder="{{ ($noc['has_key'] ?? false) ? '•••• (tersimpan)' : '(kosong)' }}"
                       class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
            </div>
            <button class="px-4 py-2 rounded-lg bg-teal-600 text-white text-sm font-medium hover:bg-teal-700">Simpan</button>
        </form>
        <p class="text-[11px] text-gray-400 mt-2">Butuh scheduler aktif (<code>php artisan schedule:run</code> / cron). Offline pelanggan isolir diabaikan; ≥5 offline satu OLT ditandai gangguan massal.</p>
    </details>

    {{-- Panggung: kanvas + ticker (dipakai juga untuk fullscreen) --}}
    <div id="mon-stage" class="grid grid-cols-1 lg:grid-cols-2 gap-4" style="height:78vh">
        <div class="rounded-2xl overflow-hidden shadow-sm border border-gray-800 relative" style="background:#0a0f1e;height:100%">
            <canvas id="mon-canvas" style="display:block;width:100%;height:100%"></canvas>
            <button id="mon-fs-exit" class="hidden absolute top-3 right-3 text-sm px-3 py-1.5 rounded-lg bg-black/50 text-white hover:bg-black/70"><i class="fas fa-compress mr-1"></i> Keluar</button>
        </div>
        <div id="mon-logpanel" class="rounded-2xl border border-gray-200 bg-white shadow-sm flex flex-col" style="height:100%;min-height:0">
            <div class="px-4 py-3 border-b border-gray-100 flex items-center justify-between">
                <h3 class="text-sm font-semibold text-gray-700"><i class="fas fa-wave-square text-emerald-500 mr-1.5"></i> Aktivitas Langsung</h3>
                <span id="mon-count" class="text-[11px] text-gray-400">0 event</span>
            </div>
            <ul id="mon-ticker" class="flex-1 overflow-y-auto divide-y divide-gray-50 text-xs"></ul>
        </div>
    </div>

    {{-- Simulasi "Kantor" — ilustrasi kartun para pekerja bereaksi ke event realtime --}}
    <div id="office-stage" class="hidden">
        <canvas id="office-canvas"></canvas>
        <div id="office-logbox">
            <div id="office-logbox-head"><i class="fas fa-list-check"></i> Sedang Dikerjakan</div>
            <ul id="office-loglist"></ul>
        </div>
        <div id="office-bar">
            <span id="office-title"><i class="fas fa-building-user"></i> Pandawa Office — Live</span>
            <span id="office-conn" class="office-chip"><i class="fas fa-circle"></i> realtime</span>
            <span id="office-phase" class="office-chip"><i class="fas fa-clock"></i> —</span>
            <span id="office-hint" class="office-chip" style="color:#fcd34d;background:rgba(251,191,36,.15);border-color:rgba(251,191,36,.4)"><i class="fas fa-hand-pointer" style="color:#fcd34d"></i> klik pekerja untuk memberi perintah</span>
            <span class="office-spacer"></span>
            <button id="office-exit" class="office-btn"><i class="fas fa-compress mr-1"></i> Keluar</button>
        </div>
        {{-- Form perintah ke satu pekerja (muncul saat karakter diklik) --}}
        <div id="office-cmd" class="hidden">
            <div id="office-cmd-head">Perintah untuk <span id="office-cmd-who">—</span></div>
            <textarea id="office-cmd-text" rows="2" placeholder="Contoh: cek ODP pelanggan yang offline, lalu lapor ke NOC…"></textarea>
            <div id="office-cmd-actions">
                <button id="office-cmd-cancel" type="button">Batal</button>
                <button id="office-cmd-send" type="button"><i class="fas fa-paper-plane mr-1"></i> Suruh</button>
            </div>
        </div>
    </div>
</div>

<style>
    #mon-stage.mon-fs { position: fixed; inset: 0; z-index: 9999; height: 100vh !important; background: #060a16; padding: 14px; margin: 0;
        grid-template-columns: 1fr 1fr; gap: 14px; }   /* full size: 50% grafik : 50% log */
    #mon-stage.mon-fs #mon-canvas { height: 100% !important; }
    /* override col-span bawaan: kanvas 1 kolom, log penuh di kanan */
    #mon-stage.mon-fs > div:first-child { height: calc(100vh - 28px) !important; grid-column: span 1 / auto !important; }
    #mon-stage.mon-fs #mon-logpanel { height: calc(100vh - 28px) !important; display: flex !important; }
    /* Desktop fullscreen SELALU 2 kolom (grafik + log kanan). Hanya HP (<=640px) yang ditumpuk. */
    @media (max-width: 640px){ #mon-stage.mon-fs { grid-template-columns: 1fr; grid-template-rows: 2fr 1fr; } }

    /* ── Simulasi Kantor (fullscreen overlay) ── */
    #office-stage { position: fixed; inset: 0; z-index: 10000; background: #0b1020; }
    #office-stage.show { display: block; }
    #office-canvas { display: block; width: 100%; height: 100%; }
    #office-bar { position: absolute; top: 12px; left: 12px; right: 12px; display: flex; align-items: center; gap: 10px;
        font-family: system-ui, sans-serif; pointer-events: none; }
    #office-title { font-weight: 700; font-size: 14px; color: #fde68a; text-shadow: 0 1px 3px rgba(0,0,0,.6);
        background: rgba(0,0,0,.28); padding: 6px 12px; border-radius: 999px; }
    #office-title i { margin-right: 6px; }
    .office-chip { font-size: 11px; color: #a7f3d0; background: rgba(16,185,129,.18); border: 1px solid rgba(16,185,129,.4);
        padding: 4px 10px; border-radius: 999px; }
    .office-chip i { font-size: 7px; margin-right: 5px; color: #34d399; }
    .office-spacer { flex: 1; }
    .office-btn { pointer-events: auto; cursor: pointer; font-size: 13px; color: #fff; background: rgba(0,0,0,.45);
        border: 1px solid rgba(255,255,255,.2); padding: 6px 14px; border-radius: 10px; }
    .office-btn:hover { background: rgba(0,0,0,.7); }
    /* kotak log tengah-atas */
    #office-logbox { position: absolute; top: 54px; left: 50%; transform: translateX(-50%); width: min(460px, 86vw);
        background: rgba(2,6,23,.72); border: 1px solid rgba(148,163,184,.25); border-radius: 14px; backdrop-filter: blur(4px);
        font-family: system-ui, sans-serif; pointer-events: none; overflow: hidden; box-shadow: 0 10px 30px rgba(0,0,0,.4); }
    #office-logbox-head { font-size: 11px; font-weight: 700; letter-spacing: .04em; text-transform: uppercase; color: #fcd34d;
        padding: 8px 14px; border-bottom: 1px solid rgba(148,163,184,.18); }
    #office-logbox-head i { margin-right: 6px; }
    #office-loglist { list-style: none; margin: 0; padding: 6px 0; max-height: 170px; overflow: hidden; }
    #office-loglist li { display: flex; align-items: center; gap: 8px; padding: 4px 14px; font-size: 12.5px; color: #e2e8f0;
        animation: officeLogIn .35s ease; }
    #office-loglist li .dot { width: 8px; height: 8px; border-radius: 50%; flex: 0 0 auto; }
    #office-loglist li .who { font-weight: 600; }
    #office-loglist li .time { margin-left: auto; font-size: 10px; color: #94a3b8; flex: 0 0 auto; }
    #office-loglist li.fade { opacity: .45; }
    @keyframes officeLogIn { from { opacity: 0; transform: translateY(-6px); } to { opacity: 1; transform: none; } }
    /* form perintah ke pekerja */
    #office-cmd { position: absolute; left: 50%; top: 50%; transform: translate(-50%,-50%); width: min(440px, 90vw); z-index: 5;
        background: rgba(15,23,42,.97); border: 1px solid rgba(148,163,184,.3); border-radius: 16px; padding: 16px 18px;
        box-shadow: 0 20px 60px rgba(0,0,0,.55); font-family: system-ui, sans-serif; }
    #office-cmd.hidden { display: none; }
    #office-cmd-head { font-size: 14px; font-weight: 700; color: #e2e8f0; margin-bottom: 10px; }
    #office-cmd-head span { color: #fcd34d; }
    #office-cmd-text { width: 100%; box-sizing: border-box; background: #0b1120; color: #e2e8f0; border: 1px solid rgba(148,163,184,.3);
        border-radius: 10px; padding: 9px 11px; font-size: 13px; resize: vertical; outline: none; }
    #office-cmd-text:focus { border-color: #38bdf8; }
    #office-cmd-actions { display: flex; justify-content: flex-end; gap: 8px; margin-top: 12px; }
    #office-cmd-actions button { cursor: pointer; font-size: 13px; padding: 8px 16px; border-radius: 9px; border: 0; }
    #office-cmd-cancel { background: rgba(148,163,184,.2); color: #cbd5e1; }
    #office-cmd-send { background: #0ea5e9; color: #fff; font-weight: 600; }
    #office-cmd-send:disabled { opacity: .55; cursor: wait; }
</style>

@push('scripts')
<script>
(function () {
    const EVENTS_URL = @json(route('monitor.events'));
    const OFFICE_CHAT_URL = @json(route('monitor.office-chat'));
    const OFFICE_CMD_URL = @json(route('monitor.office-command'));
    const CSRF = document.querySelector('meta[name="csrf-token"]')?.content ?? '';
    const canvas = document.getElementById('mon-canvas');
    const ctx = canvas.getContext('2d');
    const ticker = document.getElementById('mon-ticker');
    const connEl = document.getElementById('mon-conn');
    const countEl = document.getElementById('mon-count');
    const toggleBtn = document.getElementById('mon-toggle');
    const fsBtn = document.getElementById('mon-fs');
    const fsExit = document.getElementById('mon-fs-exit');
    const stage = document.getElementById('mon-stage');

    const NODES = {
        core:      { label: 'Billing Core', emoji: '🧠', color: '#38bdf8', hub: true },
        pelanggan: { label: 'Pelanggan',    emoji: '👤', color: '#22c55e' },
        doku:      { label: 'DOKU / Bayar', emoji: '💳', color: '#f59e0b' },
        invoice:   { label: 'Invoice',      emoji: '🧾', color: '#eab308' },
        mikrotik:  { label: 'MikroTik',     emoji: '📡', color: '#ef4444' },
        radius:    { label: 'RADIUS',       emoji: '🔐', color: '#a855f7' },
        cs:        { label: 'CS Online',    emoji: '💬', color: '#25d366' },
        noc:       { label: 'NOC Online',   emoji: '🛰️', color: '#14b8a6' },
        reseller:  { label: 'Reseller',     emoji: '🤝', color: '#8b5cf6' },
        teknisi:   { label: 'Teknisi',      emoji: '🛠️', color: '#f97316' },
        user:      { label: 'Admin',        emoji: '🧑‍💼', color: '#64748b' },
        olt:       { label: 'OLT / ONU',    emoji: '🌐', color: '#06b6d4' },
    };
    const KIND = {
        payment:    { c: '#f59e0b', l: 'Pembayaran' },
        isolir:     { c: '#ef4444', l: 'Isolir' },
        reactivate: { c: '#22c55e', l: 'Buka Isolir' },
        chat_in:    { c: '#25d366', l: 'Pelanggan Chat' },
        chat_out:   { c: '#0ea5e9', l: 'CS Online Balas' },
        cs:         { c: '#25d366', l: 'CS Online' },
        noc:        { c: '#14b8a6', l: 'NOC Online' },
        sync:       { c: '#a855f7', l: 'Sinkronisasi' },
        pppoe_up:   { c: '#22c55e', l: 'PPPoE Online' },
        pppoe_down: { c: '#ef4444', l: 'PPPoE Offline' },
        auth:       { c: '#64748b', l: 'Login' },
        ticket:     { c: '#f97316', l: 'Tiket' },
        olt:        { c: '#06b6d4', l: 'OLT/ONU' },
        generic:    { c: '#38bdf8', l: 'Aktivitas' },
    };
    const order = ['pelanggan','doku','invoice','mikrotik','radius','cs','noc','reseller','teknisi','user','olt'];
    let W = 0, H = 0, DPR = Math.min(window.devicePixelRatio || 1, 2);
    function layout() {
        const rect = canvas.getBoundingClientRect();
        W = rect.width; H = rect.height || 400;
        canvas.width = W * DPR; canvas.height = H * DPR;
        ctx.setTransform(DPR, 0, 0, DPR, 0, 0);
        const cx = W / 2, cy = H / 2;
        NODES.core.bx = cx; NODES.core.by = cy; NODES.core.x = cx; NODES.core.y = cy; NODES.core.phase = 0;
        const R = Math.min(W, H) * 0.38;
        order.forEach((id, i) => {
            const a = (i / order.length) * Math.PI * 2 - Math.PI / 2;
            NODES[id].bx = cx + Math.cos(a) * R;
            NODES[id].by = cy + Math.sin(a) * R * 0.9;
            NODES[id].x = NODES[id].bx; NODES[id].y = NODES[id].by;
            NODES[id].phase = Math.random() * Math.PI * 2;
        });
    }

    const EDGES = new Set();
    const ekey = (a, b) => a < b ? a + '|' + b : b + '|' + a;
    [['doku','invoice'],['invoice','core'],['core','mikrotik'],['core','radius'],
     ['pelanggan','core'],['core','cs'],['cs','pelanggan'],['core','noc'],['noc','pelanggan'],
     ['noc','mikrotik'],['noc','olt'],['reseller','core'],
     ['teknisi','core'],['user','core'],['olt','core'],['mikrotik','pelanggan'],['pelanggan','mikrotik']
    ].forEach(([a,b]) => EDGES.add(ekey(a,b)));

    // Node transien per-AKTOR (pelanggan/admin/teknisi/reseller) — muncul saat aktif, memudar.
    const ACTOR = {
        pelanggan: { base: 'pelanggan', color: '#22c55e', emoji: '👤' },
        admin:     { base: 'user',      color: '#64748b', emoji: '🧑‍💼' },
        teknisi:   { base: 'teknisi',   color: '#f97316', emoji: '🛠️' },
        reseller:  { base: 'reseller',  color: '#8b5cf6', emoji: '🤝' },
        nas:       { base: 'mikrotik',  color: '#ef4444', emoji: '📡' },   // nama NAS/MikroTik
        channel:   { base: 'doku',      color: '#f59e0b', emoji: '💳' },   // channel DOKU: QRIS/BRI/dll
    };
    const actorNodes = {}; // 'type:Nama' -> { name, type, x, y, ttl }
    const _slot = {};
    function ensureActor(type, name) {
        const def = ACTOR[type] || ACTOR.pelanggan;
        const id = type + ':' + name;
        if (actorNodes[id]) { actorNodes[id].ttl = 1; return id; }
        const p = NODES[def.base] || NODES.pelanggan;
        const s = (_slot[type] = (_slot[type] || 0) + 1) % 8;
        const ang = (s / 8) * Math.PI * 2;
        const rr = 56 + (s % 3) * 20;
        actorNodes[id] = { name, type, color: def.color, emoji: def.emoji, x: p.bx + Math.cos(ang) * rr, y: p.by + Math.sin(ang) * rr, ttl: 1 };
        // Batasi total node transien.
        const ids = Object.keys(actorNodes);
        if (ids.length > 16) { let old = ids[0]; for (const k of ids) if (actorNodes[k].ttl < actorNodes[old].ttl) old = k; delete actorNodes[old]; }
        return id;
    }
    function pos(id) { return NODES[id] || actorNodes[id] || null; }

    const particles = [];
    const glow = {};
    function emitParticle(a, b, color, delay) {
        if (!pos(a) || !pos(b)) return;
        if (NODES[a] && NODES[b]) EDGES.add(ekey(a, b));
        setTimeout(() => { if (!paused) particles.push({ a, b, t: 0, speed: 0.012 + Math.random() * 0.006, color }); }, delay);
    }
    function spawnChain(chain, color, actors, kind) {
        actors = actors || [];
        const custActor = actors.find(a => a.type === 'pelanggan');
        // Ganti token 'pelanggan' di rantai dengan node transien pelanggan tsb.
        let ch = chain.slice();
        if (custActor) {
            const cid = ensureActor('pelanggan', custActor.name);
            // Status koneksi pelanggan → warnai node (merah = offline, hijau = online).
            if (kind === 'pppoe_down') { actorNodes[cid].offline = true; actorNodes[cid].ttl = 1; }
            else if (kind === 'pppoe_up' || kind === 'reactivate' || kind === 'payment') { actorNodes[cid].offline = false; }
            ch = ch.map(n => n === 'pelanggan' ? cid : n);
        }
        for (let i = 0; i < ch.length - 1; i++) emitParticle(ch[i], ch[i + 1], color, i * 240);
        // Aktor non-pelanggan (admin/teknisi/reseller): kilatkan dari base node mereka → core.
        const baseDelay = Math.max(0, ch.length - 1) * 240;
        actors.filter(a => a.type !== 'pelanggan').forEach((a, k) => {
            const def = ACTOR[a.type]; if (!def) return;
            const id = ensureActor(a.type, a.name);
            emitParticle(def.base, id, def.color, baseDelay + k * 160);
            emitParticle(id, 'core', def.color, baseDelay + k * 160 + 120);
        });
    }

    let paused = false, cursor = 0, firstLoad = true, tickCount = 0;
    const seenUids = new Set();
    const openedAt = Date.now() - 1500;  // guard: event dgn ts < ini = lama → tak ditampilkan

    function pushTicker(ev) {
        if (seenUids.has(ev.uid)) return; seenUids.add(ev.uid);
        if (seenUids.size > 3000) seenUids.clear();
        const li = document.createElement('li');
        li.className = 'px-4 py-2 flex items-start gap-2.5';
        const k = KIND[ev.kind] || KIND.generic;
        const warn = ev.level === 'warn' || ev.level === 'error';
        const actorStr = (ev.actors || []).map(a => a.name).filter(Boolean).join(', ');
        const srcTag = ev.source === 'cs' ? ' · <span style="color:#25d366">CS Online</span>'
                     : ev.source === 'noc' ? ' · <span style="color:#14b8a6">NOC</span>' : '';
        const coTag = ev.company ? ` <span style="font-size:9px;padding:0 5px;border-radius:5px;background:${ev.company==='B'?'#ede9fe;color:#7c3aed':'#e0f2fe;color:#0369a1'}">${ev.company}</span>` : '';
        const esc = s => String(s||'').replace(/[<>&]/g, c => ({'<':'&lt;','>':'&gt;','&':'&amp;'}[c]));
        // Teks panjang MEMBUNGKUS ke bawah (bukan dipotong / melebarkan kotak).
        const isNoc = ev.source === 'noc';
        const wrapStyle = 'overflow-wrap:anywhere;word-break:break-word;white-space:normal';
        // Baris deskripsi di bawah log: NOC = analisa; PPPoE = zona + VLAN pelanggan.
        const detailBar = isNoc ? '#14b8a6' : k.c;
        const detailHtml = ev.detail
            ? `<div class="text-[11px] text-gray-500 mt-0.5 whitespace-pre-line" style="border-left:2px solid ${detailBar};padding-left:6px;${wrapStyle}">${esc(ev.detail)}</div>` : '';
        li.innerHTML =
            `<span style="color:${k.c};font-size:8px;margin-top:5px" class="fas fa-circle"></span>
             <div class="min-w-0 flex-1">
                <div class="${warn ? 'text-rose-600 font-medium' : 'text-gray-700'} leading-snug" style="${wrapStyle}" title="${esc(ev.label)}">${esc(ev.label)||'aktivitas'}${coTag}</div>
                ${detailHtml}
                <div class="text-[11px] text-gray-400" style="${wrapStyle}">${ev.at||''}${actorStr ? ' · '+esc(actorStr) : ''} · <span style="color:${k.c}">${k.l}</span>${srcTag}</div>
             </div>`;
        ticker.prepend(li);
        // Simpan sampai 1000 log terakhir (bisa di-scroll di panel).
        while (ticker.children.length > 1000) ticker.removeChild(ticker.lastChild);
        countEl.textContent = (++tickCount) + ' event';
    }

    // Bunyi notifikasi — HANYA saat mode layar penuh (dari Monitor ini saja). WebAudio.
    // Nada berbeda per kategori: OFFLINE, ONLINE, PEMBAYARAN, dan default.
    let _ac = null;
    function playTones(steps, type = 'sine', vol = 0.18) {
        if (!stage.classList.contains('mon-fs')) return; // hanya saat full size
        try {
            _ac = _ac || new (window.AudioContext || window.webkitAudioContext)();
            if (_ac.state === 'suspended') _ac.resume();
            let t = _ac.currentTime;
            for (const [freq, dur] of steps) {
                const o = _ac.createOscillator(), g = _ac.createGain();
                o.connect(g); g.connect(_ac.destination); o.type = type;
                o.frequency.setValueAtTime(freq, t);
                g.gain.setValueAtTime(0.0001, t);
                g.gain.exponentialRampToValueAtTime(vol, t + 0.02);
                g.gain.exponentialRampToValueAtTime(0.0001, t + dur);
                o.start(t); o.stop(t + dur + 0.02);
                t += dur;
            }
        } catch {}
    }
    const SOUND = {
        offline:  () => playTones([[440, 0.18], [300, 0.28]], 'square', 0.22),   // turun kasar = alarm
        online:   () => playTones([[523, 0.12], [784, 0.16]], 'sine', 0.16),     // naik lembut = pulih
        payment:  () => playTones([[988, 0.09], [1319, 0.09], [1047, 0.14]], 'triangle', 0.17), // ceria = kas
        default:  () => playTones([[760, 0.1]], 'sine', 0.12),
    };
    // Pilih 1 suara mewakili batch (prioritas: offline > payment > online > default).
    function playForKinds(kinds) {
        if (kinds.some(k => k === 'pppoe_down')) return SOUND.offline();
        if (kinds.some(k => k === 'payment')) return SOUND.payment();
        if (kinds.some(k => k === 'pppoe_up' || k === 'reactivate')) return SOUND.online();
        return SOUND.default();
    }

    async function poll() {
        try {
            // Poll pertama: init=1 → server HANYA kirim cursor (tanpa event lama) sehingga
            // ticker mulai 100% bersih. Poll berikutnya baru ambil event baru sejak cursor.
            const url = EVENTS_URL + '?after=' + cursor + (firstLoad ? '&init=1' : '');
            const r = await fetch(url, { headers: { 'Accept': 'application/json' } });
            if (!r.ok) throw 0;
            const d = await r.json();
            cursor = d.cursor || cursor;
            connEl.innerHTML = '<i class="fas fa-circle text-[7px] mr-1 text-emerald-500"></i> terhubung';
            connEl.className = 'text-[11px] px-2.5 py-1 rounded-full bg-emerald-50 text-emerald-600';
            if (firstLoad) {
                (d.events || []).forEach(ev => seenUids.add(ev.uid)); // jaga-jaga bila server lama
                firstLoad = false;
                return;
            }
            // Guard ganda: hanya event yang terjadi SEJAK halaman dibuka (ts >= openedAt).
            const fresh = (d.events || []).filter(ev => !seenUids.has(ev.uid) && (ev.ts || 0) >= openedAt);
            // Event lama yang lolos server tetap ditandai seen agar tak diproses lagi.
            (d.events || []).forEach(ev => { if ((ev.ts || 0) < openedAt) seenUids.add(ev.uid); });
            if (fresh.length) playForKinds(fresh.map(e => e.kind));  // bunyi beda per kategori, hanya saat full size
            fresh.forEach((ev, idx) => {
                const color = (KIND[ev.kind] || KIND.generic).c;
                // Event dari NOC → node "noc" berdenyut (menandakan NOC sedang bekerja/diagnosa).
                if (ev.source === 'noc') NODES.noc.busyUntil = Date.now() + 6000;
                setTimeout(() => { spawnChain(ev.chain || [], color, ev.actors || [], ev.kind); pushTicker(ev); if (Office.active) Office.onEvent(ev); }, idx * 110);
            });
        } catch (e) {
            connEl.innerHTML = '<i class="fas fa-circle text-[7px] mr-1 text-rose-500"></i> terputus';
            connEl.className = 'text-[11px] px-2.5 py-1 rounded-full bg-rose-50 text-rose-600';
        }
    }

    function draw(ts) {
        ctx.clearRect(0, 0, W, H);
        const time = ts / 1000;
        for (const id in NODES) {
            const n = NODES[id];
            if (n.hub) { n.x = n.bx; n.y = n.by; continue; }
            n.x = n.bx + Math.sin(time * 0.7 + n.phase) * 4;
            n.y = n.by + Math.cos(time * 0.6 + n.phase) * 4;
        }
        // edge statis
        ctx.lineWidth = 1;
        EDGES.forEach(k => { const [a, b] = k.split('|'); const pa = pos(a), pb = pos(b); if (!pa || !pb) return;
            ctx.strokeStyle = 'rgba(120,150,200,0.10)'; ctx.beginPath(); ctx.moveTo(pa.x, pa.y); ctx.lineTo(pb.x, pb.y); ctx.stroke(); });
        // partikel
        for (let i = particles.length - 1; i >= 0; i--) {
            const p = particles[i]; const pa = pos(p.a), pb = pos(p.b);
            if (!pa || !pb) { particles.splice(i, 1); continue; }
            p.t += p.speed;
            ctx.strokeStyle = p.color + '55'; ctx.lineWidth = 2;
            ctx.beginPath(); ctx.moveTo(pa.x, pa.y); ctx.lineTo(pb.x, pb.y); ctx.stroke();
            const x = pa.x + (pb.x - pa.x) * p.t, y = pa.y + (pb.y - pa.y) * p.t;
            const g = ctx.createRadialGradient(x, y, 0, x, y, 9); g.addColorStop(0, p.color); g.addColorStop(1, p.color + '00');
            ctx.fillStyle = g; ctx.beginPath(); ctx.arc(x, y, 9, 0, Math.PI * 2); ctx.fill();
            ctx.fillStyle = '#fff'; ctx.beginPath(); ctx.arc(x, y, 2.5, 0, Math.PI * 2); ctx.fill();
            if (p.t >= 1) { glow[p.b] = 1; particles.splice(i, 1); }
        }
        // node transien per-aktor. Node OFFLINE (pelanggan) bertahan lebih lama & MERAH penuh.
        for (const id in actorNodes) {
            const n = actorNodes[id];
            n.ttl -= n.offline ? 0.00025 : 0.0011; // offline memudar jauh lebih lambat (sticky)
            if (n.ttl <= 0) { delete actorNodes[id]; continue; }
            const a = Math.min(1, n.ttl * 1.5); const g2 = glow[id] || 0;
            const col = n.offline ? '#ef4444' : (n.color || '#22c55e');
            ctx.globalAlpha = n.offline ? 1 : a;   // offline tetap solid (tak transparan)
            const rad = (n.offline ? 11 : 9) + g2 * 4;
            const halo = ctx.createRadialGradient(n.x, n.y, 0, n.x, n.y, rad + 10);
            halo.addColorStop(0, col + (n.offline ? 'cc' : (g2 > 0 ? 'aa' : '44'))); halo.addColorStop(1, col + '00');
            ctx.fillStyle = halo; ctx.beginPath(); ctx.arc(n.x, n.y, rad + 10, 0, Math.PI * 2); ctx.fill();
            // Isi node: offline → merah pekat; online → gelap dgn tepi warna.
            ctx.fillStyle = n.offline ? '#7f1d1d' : '#0d1424'; ctx.beginPath(); ctx.arc(n.x, n.y, rad, 0, Math.PI * 2); ctx.fill();
            ctx.lineWidth = n.offline ? 2 : 1.25; ctx.strokeStyle = col; ctx.stroke();
            ctx.font = '10px sans-serif'; ctx.textAlign = 'center'; ctx.textBaseline = 'middle';
            ctx.fillText(n.offline ? '⚠️' : (n.emoji || '👤'), n.x, n.y);
            ctx.fillStyle = n.offline ? '#fca5a5' : 'rgba(226,232,240,0.85)'; ctx.font = '9px system-ui, sans-serif';
            ctx.fillText((n.name || '').slice(0, 14) + (n.offline ? ' • OFF' : ''), n.x, n.y + rad + 9);
            if (glow[id] > 0) glow[id] = Math.max(0, glow[id] - 0.02);
            ctx.globalAlpha = 1;
        }
        // node sistem (ikon diperkecil agar tak dominan di layar besar/TV)
        for (const id in NODES) {
            const n = NODES[id]; const g2 = glow[id] || 0;
            const base = n.hub ? 20 : 14; const rad = base + g2 * 5;
            // "Busy" (mis. NOC sedang diagnosa): cincin berputar + denyut.
            const busy = n.busyUntil && Date.now() < n.busyUntil;
            if (busy) {
                const pulse = 4 + Math.sin(time * 6) * 2;          // denyut halo
                const bh = ctx.createRadialGradient(n.x, n.y, 0, n.x, n.y, rad + 14 + pulse);
                bh.addColorStop(0, n.color + 'cc'); bh.addColorStop(1, n.color + '00');
                ctx.fillStyle = bh; ctx.beginPath(); ctx.arc(n.x, n.y, rad + 14 + pulse, 0, Math.PI * 2); ctx.fill();
            } else {
                const halo = ctx.createRadialGradient(n.x, n.y, 0, n.x, n.y, rad + 11);
                halo.addColorStop(0, n.color + (g2 > 0 ? 'aa' : '33')); halo.addColorStop(1, n.color + '00');
                ctx.fillStyle = halo; ctx.beginPath(); ctx.arc(n.x, n.y, rad + 11, 0, Math.PI * 2); ctx.fill();
            }
            ctx.fillStyle = '#0d1424'; ctx.beginPath(); ctx.arc(n.x, n.y, rad, 0, Math.PI * 2); ctx.fill();
            ctx.lineWidth = 1.5; ctx.strokeStyle = n.color; ctx.stroke();
            // Busy → arc berputar di sekeliling node (spinner).
            if (busy) {
                const a0 = (time * 4) % (Math.PI * 2);
                ctx.strokeStyle = n.color; ctx.lineWidth = 2.5;
                ctx.beginPath(); ctx.arc(n.x, n.y, rad + 5, a0, a0 + Math.PI * 1.1); ctx.stroke();
            }
            ctx.font = (n.hub ? '15px' : '12px') + ' sans-serif'; ctx.textAlign = 'center'; ctx.textBaseline = 'middle';
            ctx.fillText(n.emoji, n.x, n.y);
            ctx.fillStyle = 'rgba(226,232,240,0.85)'; ctx.font = (n.hub ? 'bold 10px' : '9px') + ' system-ui, sans-serif';
            ctx.fillText(n.label + (busy ? ' • diagnosa…' : ''), n.x, n.y + rad + 10);
            if (glow[id] > 0) glow[id] = Math.max(0, glow[id] - 0.02);
        }
        requestAnimationFrame(draw);
    }

    layout();
    window.addEventListener('resize', layout);
    requestAnimationFrame(draw);
    poll();
    setInterval(() => { if (!paused) poll(); }, 2500);

    toggleBtn.addEventListener('click', () => {
        paused = !paused;
        toggleBtn.innerHTML = paused ? '<i class="fas fa-play mr-1"></i> Lanjut' : '<i class="fas fa-pause mr-1"></i> Jeda';
        toggleBtn.classList.toggle('bg-emerald-600', paused);
        toggleBtn.classList.toggle('bg-gray-700', !paused);
    });

    // Fullscreen (grafik + log saja)
    function enterFs() { stage.classList.add('mon-fs'); fsExit.classList.remove('hidden'); setTimeout(layout, 60); }
    function exitFs()  { stage.classList.remove('mon-fs'); fsExit.classList.add('hidden'); setTimeout(layout, 60); }
    fsBtn.addEventListener('click', () => {
        if (stage.requestFullscreen) { stage.requestFullscreen().then(() => { enterFs(); }).catch(enterFs); }
        else enterFs();
    });
    fsExit.addEventListener('click', () => { if (document.fullscreenElement) document.exitFullscreen(); else exitFs(); });
    document.addEventListener('fullscreenchange', () => { if (!document.fullscreenElement) exitFs(); });
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && stage.classList.contains('mon-fs') && !document.fullscreenElement) exitFs(); });

    /* ══════════════════════════════════════════════════════════════════════════
       OFFICE — simulasi kartun: para "pekerja" (CS, NOC, Billing, Teknisi) yang
       bereaksi ke event realtime yang sama dengan jaring di atas. Canvas 2D murni,
       tanpa aset eksternal. Dipanggil dari fresh.forEach → Office.onEvent(ev).
    ══════════════════════════════════════════════════════════════════════════ */
    const Office = (function () {
        const stageEl = document.getElementById('office-stage');
        const cv  = document.getElementById('office-canvas');
        const octx = cv.getContext('2d');
        let active = false, raf = 0, lastTs = 0, T = 0;
        let W = 0, H = 0, ground = 0, DPR = Math.min(window.devicePixelRatio || 1, 2);

        // ── Registry karakter (semua bisa bergerak) ──
        function mkPerson(key, name, shortName, shirt, chatColor, cfg) {
            return Object.assign({
                key, name, shortName, shirt, chatColor,
                typing: 0, cheer: 0, alert: 0, idleBlink: Math.random() * 4,
                task: '', taskColor: '', taskHold: 0, follow: null,
                x: 0, homeX: 0, poleX: 0, face: 1, target: null, roaming: false, working: false,
                intentWork: false, workReason: null, workLabel: '', moveLabel: '', workTimer: 0,
                dwell: 0, dwellSet: 2.4, walkPhase: 0, activity: null, doing: null, doingT: 0,
            }, cfg);
        }
        const people = {
            cs:      mkPerson('cs', 'CS Online', 'CS', '#22c55e', '#25d366', { desk: true, skin: '#f1c7a0', hair: '#3b2a20', screen: 'chat', headset: true, always: true }),
            noc:     mkPerson('noc', 'NOC', 'NOC', '#14b8a6', '#14b8a6', { desk: true, skin: '#e9b48c', hair: '#1f2937', screen: 'noc', always: true }),
            billing: mkPerson('billing', 'Billing', 'Billing', '#f59e0b', '#f59e0b', { desk: true, skin: '#f1c7a0', hair: '#4b2e1e', screen: 'rp' }),
        };
        const deskOrder = ['cs', 'noc', 'billing'];
        let fieldKeys = [];  // teknisi dinamis — mengikuti tiket (lihat syncTechs)
        const TECH_SKIN = ['#e9b48c', '#d9a06b', '#f1c7a0', '#c68642', '#e3b98a', '#b07c4f'];
        const TECH_COLOR = ['#f97316', '#fb923c', '#ea580c', '#fdba74', '#c2410c', '#f59e0b'];
        function firstName(n) { return String(n || '').trim().split(/\s+/)[0] || 'Teknisi'; }

        // Sinkronkan jumlah & nama teknisi dengan yang ditugaskan di tiket.
        function syncTechs(names) {
            names = (names || []).filter(Boolean).slice(0, 6);
            const want = names.map((_, i) => 'tek' + i);
            // Buang teknisi lama yang tak lagi ada.
            fieldKeys.filter(k => !want.includes(k)).forEach(k => { delete people[k]; });
            names.forEach((nm, i) => {
                const key = 'tek' + i;
                if (people[key]) { people[key].name = nm; people[key].shortName = firstName(nm); }
                else people[key] = mkPerson(key, nm, firstName(nm), TECH_COLOR[i % 6], TECH_COLOR[i % 6], { field: true, skin: TECH_SKIN[i % 6] });
            });
            const changed = want.join(',') !== fieldKeys.join(',');
            fieldKeys = want;
            if (changed) placeFieldTechs();
        }
        function placeFieldTechs() {
            const n = fieldKeys.length; if (!n) return;
            fieldKeys.forEach((k, i) => {
                const p = people[k]; const t = n === 1 ? 0.5 : i / (n - 1);
                p.homeX = W * (0.64 + 0.14 * t);   // 0.64 → 0.78
                p.poleX = W * (0.86 + 0.11 * t);   // 0.86 → 0.97
                if (p.target == null && !p.working) p.x = p.homeX;
            });
        }
        // Perabot & aktivitas bebas (x diisi di layout). kind dipakai utk gambar.
        const SPOTS = {
            minum:  { fx: 0.045, emoji: '💧', label: 'Ambil minum', kind: 'dispenser' },
            kulkas: { fx: 0.095, emoji: '🧊', label: 'Buka kulkas', kind: 'fridge' },
            makan:  { fx: 0.46,  emoji: '🍽️', label: 'Makan',       kind: 'dining' },
            tv:     { fx: 0.52,  emoji: '📺', label: 'Nonton TV',   kind: 'tv' },
            toilet: { fx: 0.565, emoji: '🚽', label: 'Ke toilet',   kind: 'toilet' },
        };

        const bubbles = [];   // {key|x,y, text, color, ttl}
        const floaters = [];  // {x,y,vy,emoji,ttl}
        const offline = [];   // {name, since}
        let ticketsOpen = { install: 0, trouble: 0 };
        // ── Obrolan AI ──
        let chat = null, chatIdleUntil = 0, chatBusy = false, chatTimer = 0, chatPoweredByAi = false, cmdBusy = false;
        const chatQueue = [], chatHistory = [], recentActs = [];

        function addOffline(name) { if (!name) return; const n = String(name).slice(0, 18); if (offline.find(o => o.name === n)) return; offline.unshift({ name: n, since: Date.now() }); if (offline.length > 12) offline.pop(); }
        function removeOffline(name) { if (!name) return; const n = String(name).slice(0, 18); const i = offline.findIndex(o => o.name === n); if (i >= 0) offline.splice(i, 1); }

        function layout() {
            W = window.innerWidth; H = window.innerHeight;
            cv.width = W * DPR; cv.height = H * DPR;
            octx.setTransform(DPR, 0, 0, DPR, 0, 0);
            ground = H * 0.74;
            deskOrder.forEach((k, i) => { const p = people[k]; p.homeX = W * (0.12 + (0.40 - 0.12) * (i / 2)); if (!p.roaming && p.target == null && !p.working) p.x = p.homeX; });
            placeFieldTechs();
            for (const k in SPOTS) SPOTS[k].x = W * SPOTS[k].fx;
        }

        function rr(x, y, w, h, r) { octx.beginPath(); octx.moveTo(x + r, y); octx.arcTo(x + w, y, x + w, y + h, r); octx.arcTo(x + w, y + h, x, y + h, r); octx.arcTo(x, y + h, x, y, r); octx.arcTo(x, y, x + w, y, r); octx.closePath(); }

        // Pekerja DUDUK di belakang meja.
        function drawSitWorker(p) {
            const cx = p.x, deskTop = ground - 46;
            const bob = p.typing > 0 ? Math.sin(T * 14) * 2.2 : (p.cheer > 0 ? Math.sin(T * 10) * 3 : Math.sin(T * 1.6 + cx) * 0.8);
            octx.fillStyle = '#334155'; rr(cx - 16, deskTop - 10, 32, 42, 7); octx.fill();
            const shirt = p.alert > 0 ? '#ef4444' : p.shirt;
            octx.fillStyle = shirt; rr(cx - 17, deskTop - 26 + bob, 34, 40, 11); octx.fill();
            const typing = p.typing > 0;
            const la = typing ? Math.sin(T * 16) * 3 : 0, raArm = typing ? Math.sin(T * 16 + Math.PI) * 3 : 0;
            octx.strokeStyle = shirt; octx.lineWidth = 7; octx.lineCap = 'round';
            octx.beginPath(); octx.moveTo(cx - 12, deskTop - 14 + bob); octx.lineTo(cx - 16, deskTop - 2 + la); octx.stroke();
            octx.beginPath(); octx.moveTo(cx + 12, deskTop - 14 + bob); octx.lineTo(cx + 16, deskTop - 2 + raArm); octx.stroke();
            octx.fillStyle = p.skin;
            octx.beginPath(); octx.arc(cx - 16, deskTop - 1 + la, 3.6, 0, 7); octx.fill();
            octx.beginPath(); octx.arc(cx + 16, deskTop - 1 + raArm, 3.6, 0, 7); octx.fill();
            const hy = deskTop - 34 + bob;
            octx.fillStyle = p.skin; octx.beginPath(); octx.arc(cx, hy, 11, 0, 7); octx.fill();
            octx.fillStyle = p.hair; octx.beginPath(); octx.arc(cx, hy - 2, 11, Math.PI, 0); octx.fill(); octx.fillRect(cx - 11, hy - 3, 22, 4);
            const blink = p.idleBlink < 0.12;
            octx.fillStyle = '#1f2937';
            if (!blink) { octx.beginPath(); octx.arc(cx - 4, hy + 1, 1.5, 0, 7); octx.arc(cx + 4, hy + 1, 1.5, 0, 7); octx.fill(); }
            else { octx.strokeStyle = '#1f2937'; octx.lineWidth = 1.4; octx.beginPath(); octx.moveTo(cx - 6, hy + 1); octx.lineTo(cx - 2, hy + 1); octx.moveTo(cx + 2, hy + 1); octx.lineTo(cx + 6, hy + 1); octx.stroke(); }
            const talking = chatActive() && chat.key === p.key;
            if (talking) { const open = 1.4 + Math.abs(Math.sin(T * 10)) * 2.6; octx.fillStyle = '#7f1d1d'; octx.beginPath(); octx.ellipse(cx, hy + 4, 2.6, open, 0, 0, 7); octx.fill(); }
            else { octx.strokeStyle = '#9a3412'; octx.lineWidth = 1.6; octx.beginPath(); if (p.cheer > 0) octx.arc(cx, hy + 3, 4, 0.1 * Math.PI, 0.9 * Math.PI); else octx.arc(cx, hy + 4, 2.4, 0.15 * Math.PI, 0.85 * Math.PI); octx.stroke(); }
            if (p.headset) {
                octx.strokeStyle = '#0f172a'; octx.lineWidth = 2.5; octx.beginPath(); octx.arc(cx, hy - 1, 12, Math.PI * 1.08, Math.PI * 1.92); octx.stroke();
                octx.fillStyle = '#0f172a'; octx.beginPath(); octx.arc(cx - 11, hy + 1, 3.2, 0, 7); octx.fill();
                octx.fillStyle = '#22c55e'; octx.beginPath(); octx.arc(cx - 11, hy + 8, 1.8, 0, 7); octx.fill();
                octx.strokeStyle = '#0f172a'; octx.lineWidth = 1.4; octx.beginPath(); octx.moveTo(cx - 11, hy + 1); octx.lineTo(cx - 11, hy + 8); octx.stroke();
            }
        }

        // Meja + monitor + papan nama.
        function drawDesk(p) {
            const cx = p.homeX, deskY = ground - 8, deskW = 78;
            octx.fillStyle = '#8b5e34'; rr(cx - deskW / 2, deskY, deskW, 16, 4); octx.fill();
            octx.fillStyle = '#6b4423'; octx.fillRect(cx - deskW / 2 + 4, deskY + 16, 5, 30); octx.fillRect(cx + deskW / 2 - 9, deskY + 16, 5, 30);
            const mx = cx + 20, my = deskY - 26;
            octx.fillStyle = '#0f172a'; rr(mx - 16, my, 32, 22, 3); octx.fill();
            octx.fillStyle = '#1e293b'; octx.fillRect(mx - 2, my + 22, 4, 5); octx.fillRect(mx - 7, my + 27, 14, 2);
            octx.save(); rr(mx - 14, my + 2, 28, 18, 2); octx.clip();
            if (p.screen === 'chat') { octx.fillStyle = '#052e1a'; octx.fillRect(mx - 14, my + 2, 28, 18); octx.fillStyle = '#22c55e'; rr(mx - 12, my + 5, 14, 4, 2); octx.fill(); octx.fillStyle = '#86efac'; rr(mx - 2, my + 12, 14, 4, 2); octx.fill(); }
            else if (p.screen === 'noc') { octx.fillStyle = '#021726'; octx.fillRect(mx - 14, my + 2, 28, 18); octx.strokeStyle = 'rgba(20,184,166,.5)'; octx.lineWidth = 0.7; for (let gx = mx - 12; gx < mx + 14; gx += 5) { octx.beginPath(); octx.moveTo(gx, my + 2); octx.lineTo(gx, my + 20); octx.stroke(); } for (let gy = my + 4; gy < my + 20; gy += 5) { octx.beginPath(); octx.moveTo(mx - 14, gy); octx.lineTo(mx + 14, gy); octx.stroke(); } const bx = mx - 12 + ((T * 20) % 24); octx.fillStyle = '#5eead4'; octx.beginPath(); octx.arc(bx, my + 11, 1.6, 0, 7); octx.fill(); }
            else { octx.fillStyle = '#1a1205'; octx.fillRect(mx - 14, my + 2, 28, 18); octx.fillStyle = '#fbbf24'; octx.font = 'bold 9px system-ui'; octx.textAlign = 'center'; octx.textBaseline = 'middle'; octx.fillText('Rp', mx, my + 11); }
            octx.restore();
            octx.fillStyle = 'rgba(0,0,0,.35)'; rr(cx - 34, deskY + 2, 50, 11, 5); octx.fill();
            octx.fillStyle = '#e2e8f0'; octx.font = '9px system-ui, sans-serif'; octx.textAlign = 'center'; octx.textBaseline = 'middle'; octx.fillText(p.name, cx - 9, deskY + 8);
        }

        // Tiang ODP.
        function drawPole(px, hot) {
            octx.strokeStyle = '#64748b'; octx.lineWidth = 6; octx.lineCap = 'round';
            octx.beginPath(); octx.moveTo(px, ground); octx.lineTo(px, ground - 92); octx.stroke();
            octx.fillStyle = '#334155'; rr(px - 10, ground - 104, 20, 16, 4); octx.fill();
            octx.fillStyle = hot ? '#ef4444' : '#22c55e'; octx.beginPath(); octx.arc(px + 6, ground - 100, 2.4, 0, 7); octx.fill();
        }

        // Orang BERDIRI / berjalan / bekerja (teknisi, atau pekerja meja yang sedang keliling).
        function drawStandingPerson(p) {
            const x = p.x, moving = p.target != null, working = p.working;
            const sw = moving ? Math.sin(p.walkPhase * 10) : 0;
            const legY = ground, hip = legY - 30;
            octx.fillStyle = 'rgba(0,0,0,.22)'; octx.beginPath(); octx.ellipse(x, legY + 2, 14, 4, 0, 0, 7); octx.fill();
            octx.strokeStyle = p.field ? '#1e3a8a' : '#334155'; octx.lineWidth = 6; octx.lineCap = 'round';
            octx.beginPath(); octx.moveTo(x, hip); octx.lineTo(x + sw * 7, legY); octx.stroke();
            octx.beginPath(); octx.moveTo(x, hip); octx.lineTo(x - sw * 7, legY); octx.stroke();
            const shirt = p.alert > 0 ? '#ef4444' : p.shirt;
            octx.fillStyle = shirt; rr(x - 10, hip - 26, 20, 30, 8); octx.fill();
            if (p.field) { octx.fillStyle = '#92400e'; octx.fillRect(x - 11, hip - 4, 22, 4); }
            octx.strokeStyle = shirt; octx.lineWidth = 6;
            if (working) { const wob = Math.sin(p.walkPhase * 12 + T * 6) * 3; octx.beginPath(); octx.moveTo(x + 6, hip - 20); octx.lineTo(x + 16 + wob, hip - 30); octx.stroke(); octx.beginPath(); octx.moveTo(x - 6, hip - 20); octx.lineTo(x - 10, hip - 8); octx.stroke(); }
            else { octx.beginPath(); octx.moveTo(x + 6, hip - 20); octx.lineTo(x + 6 + sw * 6, hip - 6); octx.stroke(); octx.beginPath(); octx.moveTo(x - 6, hip - 20); octx.lineTo(x - 6 - sw * 6, hip - 6); octx.stroke(); }
            const hy = hip - 34;
            octx.fillStyle = p.skin; octx.beginPath(); octx.arc(x, hy, 10, 0, 7); octx.fill();
            octx.fillStyle = '#1f2937'; octx.beginPath(); octx.arc(x + p.face * 3, hy + 1, 1.5, 0, 7); octx.fill();
            if (chatActive() && chat.key === p.key) { const o = 1.3 + Math.abs(Math.sin(T * 10)) * 2.4; octx.fillStyle = '#7f1d1d'; octx.beginPath(); octx.ellipse(x + p.face * 2, hy + 5, 2.3, o, 0, 0, 7); octx.fill(); }
            if (p.field) { octx.fillStyle = '#fbbf24'; octx.beginPath(); octx.arc(x, hy - 3, 11, Math.PI, 0); octx.fill(); octx.fillRect(x - 12, hy - 4, 24, 4); }
            else { octx.fillStyle = p.hair; octx.beginPath(); octx.arc(x, hy - 2, 10, Math.PI, 0); octx.fill(); octx.fillRect(x - 10, hy - 3, 20, 3.5); }
            if (working && Math.sin(T * 24) > 0.6) { octx.fillStyle = '#fde047'; for (let i = 0; i < 4; i++) { const a = T * 6 + i; octx.beginPath(); octx.arc(x + 16 + Math.cos(a) * 5, hy + Math.sin(a) * 5, 1.4, 0, 7); octx.fill(); } }
            // papan nama berdiri
            octx.fillStyle = 'rgba(0,0,0,.3)'; rr(x - 26, ground + 4, 52, 11, 5); octx.fill();
            octx.fillStyle = p.field ? '#fed7aa' : '#e2e8f0'; octx.font = '9px system-ui'; octx.textAlign = 'center'; octx.textBaseline = 'middle'; octx.fillText(p.shortName, x, ground + 10);
        }

        function drawTaskLabel(cx, y, text, color) {
            if (!text) return;
            if (text.length > 28) text = text.slice(0, 27) + '…';
            octx.font = '11px system-ui, sans-serif'; octx.textAlign = 'center'; octx.textBaseline = 'middle';
            const w = octx.measureText(text).width + 16;
            octx.fillStyle = 'rgba(2,6,23,.80)'; rr(cx - w / 2, y, w, 16, 8); octx.fill();
            octx.strokeStyle = (color || '#64748b') + 'aa'; octx.lineWidth = 1; rr(cx - w / 2, y, w, 16, 8); octx.stroke();
            octx.fillStyle = color || '#cbd5e1'; octx.fillText(text, cx, y + 8.5);
        }

        function drawOfflineBoard() {
            const bw = Math.min(230, W * 0.17), bx = W - bw - 14, by = H * 0.085;
            const rows = offline.length, rowH = 20, headH = 28;
            const bh = headH + 8 + Math.max(1, rows) * rowH + 6;
            octx.fillStyle = rows ? 'rgba(40,10,10,.85)' : 'rgba(6,30,20,.8)'; rr(bx, by, bw, bh, 12); octx.fill();
            octx.strokeStyle = rows ? 'rgba(239,68,68,.65)' : 'rgba(34,197,94,.5)'; octx.lineWidth = 2; rr(bx, by, bw, bh, 12); octx.stroke();
            if (rows && Math.sin(T * 6) > 0) { octx.fillStyle = '#ef4444'; octx.beginPath(); octx.arc(bx + 15, by + headH / 2 + 1, 5, 0, 7); octx.fill(); }
            octx.fillStyle = rows ? '#fecaca' : '#86efac'; octx.font = 'bold 12px system-ui'; octx.textAlign = 'left'; octx.textBaseline = 'middle';
            octx.fillText(rows ? 'PPPoE OFFLINE (' + rows + ')' : '✓ Semua Online', bx + (rows ? 26 : 14), by + headH / 2 + 1);
            if (!rows) return;
            let y = by + headH + 4;
            offline.forEach(o => {
                octx.fillStyle = '#ef4444'; octx.beginPath(); octx.arc(bx + 16, y + rowH / 2, 4, 0, 7); octx.fill();
                octx.fillStyle = '#fca5a5'; octx.font = '12px system-ui'; octx.textAlign = 'left'; octx.textBaseline = 'middle'; octx.fillText(o.name, bx + 28, y + rowH / 2);
                const mins = Math.floor((Date.now() - o.since) / 60000);
                octx.fillStyle = '#f87171'; octx.textAlign = 'right'; octx.font = '10px system-ui'; octx.fillText(mins > 0 ? mins + 'm' : 'baru', bx + bw - 10, y + rowH / 2);
                y += rowH;
            });
        }

        // Papan status tiket (kiri atas) — teknisi sibuk bila ada tiket open.
        function drawTicketBoard() {
            const total = ticketsOpen.install + ticketsOpen.trouble;
            const bw = 212, bx = 14, by = H * 0.085, bh = 56;
            octx.fillStyle = total ? 'rgba(49,30,8,.85)' : 'rgba(10,20,35,.75)'; rr(bx, by, bw, bh, 12); octx.fill();
            octx.strokeStyle = total ? 'rgba(249,115,22,.6)' : 'rgba(100,116,139,.4)'; octx.lineWidth = 2; rr(bx, by, bw, bh, 12); octx.stroke();
            octx.fillStyle = total ? '#fdba74' : '#94a3b8'; octx.font = 'bold 12px system-ui'; octx.textAlign = 'left'; octx.textBaseline = 'top';
            octx.fillText(total ? '🛠️ TIKET AKTIF' : '✓ Tidak ada tiket', bx + 12, by + 9);
            octx.font = '11px system-ui'; octx.fillStyle = '#e2e8f0';
            octx.fillText('Pemasangan: ' + ticketsOpen.install, bx + 12, by + 28);
            octx.fillText('Gangguan: ' + ticketsOpen.trouble, bx + 112, by + 28);
        }

        function headYOf(p) { return (p.desk && !p.roaming) ? ground - 80 : ground - 64; }

        function drawChatBubble() {
            if (!chatActive()) return;
            const p = people[chat.key]; if (!p) return;
            const cx = p.x, headY = headYOf(p);
            octx.font = '12.5px system-ui, sans-serif';
            const maxW = Math.min(240, W * 0.2), words = chat.text.split(' '), lines = [];
            let cur = '';
            for (const w of words) { const test = cur ? cur + ' ' + w : w; if (octx.measureText(test).width > maxW - 20 && cur) { lines.push(cur); cur = w; } else cur = test; }
            if (cur) lines.push(cur);
            const lh = 16, padY = 8, headH = 13;
            let bw = 0; lines.forEach(l => bw = Math.max(bw, octx.measureText(l).width));
            bw = Math.min(maxW, Math.max(60, bw + 20));
            const bh = headH + lines.length * lh + padY;
            let bx = cx - bw / 2; bx = Math.max(8, Math.min(W - bw - 8, bx));
            const by = headY - bh - 8;
            octx.globalAlpha = Math.min(1, chat.ttl * 1.2);
            octx.fillStyle = 'rgba(255,255,255,.97)'; rr(bx, by, bw, bh, 11); octx.fill();
            octx.strokeStyle = p.chatColor; octx.lineWidth = 2; rr(bx, by, bw, bh, 11); octx.stroke();
            octx.fillStyle = 'rgba(255,255,255,.97)'; octx.beginPath();
            const tailX = Math.max(bx + 12, Math.min(bx + bw - 12, cx));
            octx.moveTo(tailX - 6, by + bh); octx.lineTo(tailX + 6, by + bh); octx.lineTo(cx, by + bh + 9); octx.closePath(); octx.fill();
            octx.fillStyle = p.chatColor; octx.font = 'bold 10px system-ui'; octx.textAlign = 'left'; octx.textBaseline = 'top'; octx.fillText(p.name, bx + 10, by + 5);
            octx.fillStyle = '#111827'; octx.font = '12.5px system-ui';
            lines.forEach((l, i) => octx.fillText(l, bx + 10, by + headH + 2 + i * lh));
            octx.globalAlpha = 1;
        }

        function drawBubble(x, y, text, color) {
            octx.font = '13px system-ui, sans-serif'; octx.textAlign = 'center'; octx.textBaseline = 'middle';
            const w = Math.max(26, octx.measureText(text).width + 16), h = 20;
            octx.fillStyle = 'rgba(255,255,255,.96)'; rr(x - w / 2, y - h, w, h, 8); octx.fill();
            octx.fillStyle = 'rgba(255,255,255,.96)'; octx.beginPath(); octx.moveTo(x - 4, y); octx.lineTo(x + 4, y); octx.lineTo(x, y + 6); octx.closePath(); octx.fill();
            octx.strokeStyle = color || '#e2e8f0'; octx.lineWidth = 1.5; rr(x - w / 2, y - h, w, h, 8); octx.stroke();
            octx.fillStyle = '#111827'; octx.fillText(text, x, y - h / 2 + 1);
        }

        // Perabot kantor: dispenser, kulkas, meja makan, TV, pintu toilet.
        function drawFurniture() {
            // dispenser
            let s = SPOTS.minum, x = s.x;
            octx.fillStyle = '#e2e8f0'; rr(x - 9, ground - 38, 18, 38, 3); octx.fill();
            octx.fillStyle = '#60a5fa'; rr(x - 7, ground - 54, 14, 18, 4); octx.fill();  // galon
            octx.fillStyle = '#1e3a5f'; octx.fillRect(x - 5, ground - 22, 10, 3); octx.fillRect(x - 5, ground - 16, 10, 3);
            // kulkas
            s = SPOTS.kulkas; x = s.x;
            octx.fillStyle = '#cbd5e1'; rr(x - 14, ground - 72, 28, 72, 5); octx.fill();
            octx.strokeStyle = '#94a3b8'; octx.lineWidth = 1.5; octx.beginPath(); octx.moveTo(x - 14, ground - 44); octx.lineTo(x + 14, ground - 44); octx.stroke();
            octx.fillStyle = '#64748b'; octx.fillRect(x + 8, ground - 66, 3, 14); octx.fillRect(x + 8, ground - 38, 3, 14);
            // meja makan + piring + bangku
            s = SPOTS.makan; x = s.x;
            octx.fillStyle = '#7c5a3a'; rr(x - 34, ground - 20, 68, 8, 3); octx.fill();
            octx.fillStyle = '#6b4423'; octx.fillRect(x - 30, ground - 12, 5, 12); octx.fillRect(x + 25, ground - 12, 5, 12);
            octx.fillStyle = '#e5e7eb'; octx.beginPath(); octx.arc(x - 14, ground - 23, 6, 0, 7); octx.arc(x + 14, ground - 23, 6, 0, 7); octx.fill();
            octx.fillStyle = '#475569'; rr(x - 50, ground - 14, 12, 6, 2); octx.fill(); rr(x + 38, ground - 14, 12, 6, 2); octx.fill();
            // TV di dinding
            s = SPOTS.tv; x = s.x; const ty = ground - 150;
            octx.fillStyle = '#0f172a'; rr(x - 32, ty, 64, 40, 5); octx.fill();
            octx.save(); rr(x - 29, ty + 3, 58, 34, 3); octx.clip();
            const hue = (T * 40) % 360; octx.fillStyle = 'hsl(' + hue + ',55%,30%)'; octx.fillRect(x - 29, ty + 3, 58, 34);
            octx.fillStyle = 'rgba(255,255,255,.25)'; for (let i = 0; i < 4; i++) { const bx = x - 24 + ((T * 30 + i * 16) % 52); octx.fillRect(bx, ty + 6, 3, 28); }
            octx.restore();
            octx.strokeStyle = '#334155'; octx.lineWidth = 2; octx.beginPath(); octx.moveTo(x, ty + 40); octx.lineTo(x, ty + 50); octx.stroke();
            // pintu toilet
            s = SPOTS.toilet; x = s.x;
            octx.fillStyle = '#334155'; rr(x - 16, ground - 96, 32, 96, 4); octx.fill();
            octx.fillStyle = '#1e293b'; rr(x - 12, ground - 92, 24, 88, 3); octx.fill();
            octx.fillStyle = '#e2e8f0'; octx.font = 'bold 9px system-ui'; octx.textAlign = 'center'; octx.textBaseline = 'middle'; octx.fillText('WC', x, ground - 80);
            octx.fillStyle = '#fbbf24'; octx.beginPath(); octx.arc(x + 7, ground - 48, 2, 0, 7); octx.fill();
        }

        function drawScene() {
            const g = octx.createLinearGradient(0, 0, 0, H);
            g.addColorStop(0, '#1e293b'); g.addColorStop(0.7, '#0f172a'); octx.fillStyle = g; octx.fillRect(0, 0, W, H);
            octx.fillStyle = '#0b2540'; rr(W * 0.06, H * 0.12, W * 0.16, H * 0.26, 10); octx.fill();
            octx.strokeStyle = '#1e3a5f'; octx.lineWidth = 3; rr(W * 0.06, H * 0.12, W * 0.16, H * 0.26, 10); octx.stroke();
            octx.fillStyle = '#fde68a'; octx.beginPath(); octx.arc(W * 0.18, H * 0.2, 12, 0, 7); octx.fill();
            octx.fillStyle = '#052e26'; rr(W * 0.30, H * 0.10, W * 0.22, H * 0.20, 8); octx.fill();
            octx.strokeStyle = '#14b8a6'; octx.lineWidth = 2; rr(W * 0.30, H * 0.10, W * 0.22, H * 0.20, 8); octx.stroke();
            octx.fillStyle = '#5eead4'; octx.font = 'bold 11px system-ui'; octx.textAlign = 'left'; octx.textBaseline = 'top'; octx.fillText('NETWORK MAP', W * 0.315, H * 0.115);
            octx.strokeStyle = 'rgba(94,234,212,.4)'; octx.lineWidth = 1;
            for (let i = 0; i < 5; i++) { const nx = W * (0.33 + i * 0.04), ny = H * (0.17 + (i % 2) * 0.06); octx.beginPath(); octx.arc(nx, ny, 3, 0, 7); octx.stroke(); if (i) { octx.beginPath(); octx.moveTo(W * (0.33 + (i - 1) * 0.04), H * (0.17 + ((i - 1) % 2) * 0.06)); octx.lineTo(nx, ny); octx.stroke(); } }
            octx.fillStyle = '#e2e8f0'; octx.beginPath(); octx.arc(W * 0.60, H * 0.16, 16, 0, 7); octx.fill();
            octx.strokeStyle = '#111827'; octx.lineWidth = 2; octx.beginPath(); octx.arc(W * 0.60, H * 0.16, 16, 0, 7); octx.stroke();
            octx.beginPath(); octx.moveTo(W * 0.60, H * 0.16); octx.lineTo(W * 0.60 + Math.cos(T) * 7, H * 0.16 + Math.sin(T) * 7); octx.stroke();
            octx.fillStyle = '#111a2e'; octx.fillRect(0, ground, W, H - ground);
            octx.strokeStyle = 'rgba(148,163,184,.12)'; octx.lineWidth = 1;
            for (let fx = (T * 10) % 60; fx < W; fx += 60) { octx.beginPath(); octx.moveTo(fx, ground); octx.lineTo(fx - 40, H); octx.stroke(); }
            octx.strokeStyle = 'rgba(148,163,184,.25)'; octx.lineWidth = 2; octx.beginPath(); octx.moveTo(0, ground); octx.lineTo(W, ground); octx.stroke();
            octx.fillStyle = 'rgba(16,185,129,.06)'; octx.fillRect(W * 0.60, ground, W - W * 0.60, H - ground);

            drawFurniture();
            const hotPole = people.noc.alert > 0 || ticketsOpen.install + ticketsOpen.trouble > 0;
            fieldKeys.forEach(k => drawPole(people[k].poleX, hotPole));

            // meja + pekerja duduk (hanya saat di pos & sedang hadir); meja tetap digambar
            deskOrder.forEach(k => { const p = people[k]; if (p.present !== false && !p.roaming) drawSitWorker(p); drawDesk(p); });
            // orang berdiri (teknisi + pekerja meja yang keliling), urut dari kiri agar occlusion wajar
            Object.values(people).filter(p => p.present !== false && (p.field || p.roaming)).sort((a, b) => a.x - b.x).forEach(drawStandingPerson);
            // label tugas
            Object.values(people).forEach(p => {
                if (p.present === false) return;
                const lbl = p.working ? (p.workLabel || 'Bekerja') : (p.target != null ? (p.moveLabel || 'Berjalan') : p.task);
                const col = p.working ? p.chatColor : (p.target != null ? p.chatColor : p.taskColor);
                const y = (p.desk && !p.roaming) ? ground + 18 : ground + 22;
                drawTaskLabel(p.x, y, lbl, col);
            });

            drawTicketBoard();
            drawOfflineBoard();
            drawChatBubble();
            floaters.forEach(f => { octx.globalAlpha = Math.min(1, f.ttl); octx.font = '16px system-ui'; octx.textAlign = 'center'; octx.fillText(f.emoji, f.x, f.y); octx.globalAlpha = 1; });
            bubbles.forEach(b => {
                let bx = b.x, by = b.y; const p = people[b.key];
                if (p) { bx = p.x; by = headYOf(p) - 6; }
                octx.globalAlpha = Math.min(1, b.ttl * 1.4); drawBubble(bx, by, b.text, b.color); octx.globalAlpha = 1;
            });
        }

        // ── Gerak ──
        function sendTo(p, x, opts) {
            opts = opts || {};
            p.target = Math.max(12, Math.min(W - 12, x));
            p.intentWork = !!opts.work;
            if (opts.reason !== undefined) p.workReason = opts.reason;
            if (opts.label) p.moveLabel = opts.label;
            if (opts.workLabel) p.workLabel = opts.workLabel;
            p.dwellSet = opts.dwell || 2.4;
            if (p.desk) p.roaming = true;
        }
        function dispatchWork(p, reason, label) {
            p.workReason = reason; p.workLabel = 'Mengerjakan: ' + (label || 'tiket');
            sendTo(p, (p.poleX || W * 0.82) - 14, { work: true, reason, label: 'Menuju lokasi', workLabel: p.workLabel });
        }
        function releaseWork(p) { p.working = false; p.intentWork = false; p.workReason = null; p.moveLabel = 'Kembali ke kantor'; p.target = p.homeX; }
        function pickIdleTech() { for (const k of fieldKeys) { const p = people[k]; if (!p.working && p.target == null) return p; } return fieldKeys.length ? people[fieldKeys[0]] : null; }
        // Petakan speaker AI 'teknisi'/'teknisi2' → kunci teknisi dinamis yang ada.
        function resolveSpeaker(key) {
            if (people[key]) return key;
            if (key === 'teknisi')  return fieldKeys[0] || null;
            if (key === 'teknisi2') return fieldKeys[1] || fieldKeys[0] || null;
            return null;
        }

        function updatePerson(p, dt) {
            p.typing = Math.max(0, p.typing - dt); p.cheer = Math.max(0, p.cheer - dt); p.alert = Math.max(0, p.alert - dt);
            p.idleBlink -= dt; if (p.idleBlink <= 0) p.idleBlink = 2.5 + Math.random() * 3;
            if (p.desk && !p.roaming && p.typing <= 0 && Math.random() < dt * 0.25) p.typing = 0.6 + Math.random();
            if (p.follow) { p.follow.in -= dt; if (p.follow.in <= 0) { p.task = p.follow.text; p.taskHold = 5; p.follow = null; } }
            else if (p.taskHold > 0) { p.taskHold -= dt; if (p.taskHold <= 0) p.task = ''; }

            const SPEED = W * 0.2;
            if (p.target != null) {
                p.walkPhase += dt;
                const d = p.target - p.x;
                if (Math.abs(d) <= 3) {
                    p.x = p.target; p.target = null;
                    if (Math.abs(p.x - p.homeX) < 5) { p.roaming = false; p.moveLabel = ''; }
                    else if (p.intentWork) { p.working = true; p.moveLabel = ''; if (p.workReason === 'cmd' || p.workReason === 'ticketev') p.workTimer = p.workReason === 'cmd' ? 6 : 7; }
                    else { p.dwell = p.dwellSet; if (p.activity) { p.doing = p.activity; p.doingT = 0; } }
                } else { p.face = d > 0 ? 1 : -1; p.x += Math.sign(d) * Math.min(Math.abs(d), SPEED * dt); }
            } else if (p.working) {
                p.walkPhase += dt;
                if (p.workReason === 'cmd' || p.workReason === 'ticketev') { p.workTimer -= dt; if (p.workTimer <= 0) releaseWork(p); }
            } else if (Math.abs(p.x - p.homeX) > 5) {
                // sedang "nongkrong" di suatu tempat (aktivitas) → sesekali muncul emoji, lalu pulang
                if (p.doing) { p.doingT += dt; p.moveLabel = SPOTS[p.doing].label; if (Math.random() < dt * 1.1) floatAt(p.x, ground - 54, SPOTS[p.doing].emoji); }
                p.dwell -= dt; if (p.dwell <= 0) { p.target = p.homeX; p.moveLabel = 'Kembali ke pos'; p.doing = null; p.activity = null; }
            } else {
                p.roaming = false;
                // BEBAS: bila benar-benar menganggur, kadang jalan-jalan / minum / makan / nonton TV / ke toilet
                const idle = p.task === '' && !(chatActive() && chat.key === p.key) && p.cheer <= 0 && p.alert <= 0;
                const ticketsBusy = p.field && (ticketsOpen.install + ticketsOpen.trouble) > 0;
                if (idle && !ticketsBusy && Math.random() < dt * 0.03) {
                    const acts = ['wander', 'minum', 'kulkas', 'makan', 'tv', 'toilet'];
                    const pick = acts[Math.floor(Math.random() * acts.length)];
                    applyMove(p, pick);
                }
            }
        }

        function enforceTickets() {
            const total = ticketsOpen.install + ticketsOpen.trouble;
            fieldKeys.forEach((k, i) => {
                const p = people[k];
                if (total > 0) { if (!p.working && p.target == null && Math.abs(p.x - p.homeX) < 6 && p.workReason !== 'cmd') { dispatchWork(p, 'ticket', i === 0 ? 'tiket aktif' : 'bantu tim'); } }
                else { if (p.working && p.workReason === 'ticket') releaseWork(p); }
            });
        }

        // ── Alur sesuai jam manusia (waktu lokal browser) ──
        // NOC & CS = shift 24 jam (selalu bekerja). Billing ikut jam kerja (pulang di luar jam).
        // Teknisi hadir mengikuti tiket (sudah dinamis). Istirahat 12.00–13.00.
        const PHASE_LABEL = { work: '🕒 Jam Kerja', lunch: '🍽️ Istirahat', after: '🌙 Di luar jam', night: '🌙 Malam' };
        let _phaseAt = 0, phaseEl = document.getElementById('office-phase');
        function officePhase() {
            const h = new Date().getHours();
            if (h >= 12 && h < 13) return 'lunch';
            if (h >= 7 && h < 17) return 'work';
            if (h >= 17 && h < 22) return 'after';
            return 'night';
        }
        function applyPhase() {
            const ph = officePhase();
            const onDuty = ph === 'work' || ph === 'lunch';
            for (const k in people) {
                const p = people[k];
                // always (NOC & CS) + teknisi (dipanggil sesuai tiket) → selalu hadir.
                const now = (p.always || p.field) ? true : onDuty;
                if (now && p.present === false) { // baru datang kerja → reset ke pos
                    p.x = p.homeX; p.target = null; p.working = false; p.roaming = false; p.doing = null; p.activity = null; p.moveLabel = '';
                }
                p.present = now;
            }
            if (phaseEl) {
                const t = new Date().toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' });
                phaseEl.innerHTML = '<i class="fas fa-clock"></i> ' + (PHASE_LABEL[ph] || ph) + ' · ' + t;
            }
        }

        function update(dt) {
            T += dt;
            if (T - _phaseAt > 2) { _phaseAt = T; applyPhase(); }
            Object.values(people).forEach(p => { if (p.present !== false) updatePerson(p, dt); });
            enforceTickets();
            for (let i = floaters.length - 1; i >= 0; i--) { const f = floaters[i]; f.y += f.vy * dt; f.vy += 8 * dt; f.ttl -= dt; if (f.ttl <= 0) floaters.splice(i, 1); }
            for (let i = bubbles.length - 1; i >= 0; i--) { bubbles[i].ttl -= dt; if (bubbles[i].ttl <= 0) bubbles.splice(i, 1); }
            if (chat) { chat.ttl -= dt; if (chat.ttl <= 0) { chat = null; chatIdleUntil = T + 0.5; } }
            else if (chatQueue.length && T >= chatIdleUntil) playNextTurn();
        }

        function loop(ts) {
            if (!active) return;
            const dt = Math.min(0.05, (ts - lastTs) / 1000 || 0); lastTs = ts;
            octx.clearRect(0, 0, W, H);
            update(dt); drawScene();
            raf = requestAnimationFrame(loop);
        }

        // ── API dalam ──
        function say(key, text, color) { bubbles.push({ key, text, color, ttl: 2.6 }); if (bubbles.length > 8) bubbles.shift(); }
        function poke(key, secs) { const p = people[key]; if (p) p.typing = Math.max(p.typing, secs || 1.6); }
        function floatIcon(key, emoji) { const p = people[key]; const bx = p ? p.x : W / 2; for (let i = 0; i < 4; i++) floaters.push({ x: bx + (Math.random() * 30 - 15), y: ground - 50, vy: -40 - Math.random() * 30, emoji, ttl: 1.3 + Math.random() * 0.6 }); }
        function floatAt(x, y, emoji) { floaters.push({ x: x + (Math.random() * 18 - 9), y, vy: -26 - Math.random() * 20, emoji, ttl: 1.4 }); }
        function setTask(key, text, color, followText, followIn) { const p = people[key]; if (!p) return; p.task = text; p.taskColor = color || '#cbd5e1'; p.taskHold = 6; p.follow = followText ? { text: followText, in: followIn || 1.8 } : null; }
        function dispatchTechEvent(name) { const p = pickIdleTech(); if (p) dispatchWork(p, 'ticketev', name || 'lokasi'); }

        const chatActive = () => chat && chat.ttl > 0;
        function talkDuration(t) { return Math.min(7, Math.max(2.8, (t || '').length * 0.07)); }
        function speakNow(key, text) { const rk = resolveSpeaker(key); const p = people[rk] || people.cs; chat = { key: p.key, text, color: p.chatColor, ttl: talkDuration(text) }; pushLog(p.name, p.chatColor, '💬 "' + text + '"'); }
        function playNextTurn() {
            if (chat) return; const t = chatQueue.shift(); if (!t) return;
            const rk = resolveSpeaker(t.speaker);
            if (!rk) { playNextTurn(); return; } // teknisi tak ada (tak ada tiket) → lewati giliran
            const p = people[rk];
            chat = { key: p.key, text: t.text, color: p.chatColor, ttl: talkDuration(t.text) };
            chatHistory.push({ speaker: t.speaker, text: t.text }); if (chatHistory.length > 14) chatHistory.shift();
            pushLog(p.name, p.chatColor, '💬 "' + t.text + '"');
            if (t.move && t.move !== 'stay') applyMove(p, t.move);
        }
        async function fetchChat() {
            if (!active || chatBusy || chatQueue.length >= 2) return;
            chatBusy = true;
            try {
                const r = await fetch(OFFICE_CHAT_URL, { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF, 'Accept': 'application/json' },
                    body: JSON.stringify({ offline: offline.map(o => o.name), recent: recentActs.slice(0, 8), history: chatHistory.slice(-6) }) });
                if (r.ok) {
                    const d = await r.json();
                    chatPoweredByAi = !!d.ai;
                    if (d.tickets) ticketsOpen = { install: +d.tickets.install || 0, trouble: +d.tickets.trouble || 0 };
                    if (d.technicians) syncTechs(d.technicians);   // jumlah & nama teknisi = sesuai tiket
                    (d.turns || []).forEach(t => { if (t && t.speaker && t.text) chatQueue.push(t); });
                }
            } catch (e) { /* diam */ } finally { chatBusy = false; }
        }

        const logList = document.getElementById('office-loglist');
        function pushLog(who, color, text) {
            if (text && text.indexOf('💬') !== 0) { recentActs.unshift(who + ' ' + text); if (recentActs.length > 12) recentActs.pop(); }
            if (!logList) return;
            const li = document.createElement('li');
            const now = new Date().toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit', second: '2-digit' });
            li.innerHTML = `<span class="dot" style="background:${color}"></span><span><span class="who" style="color:${color}">${who}</span> ${text}</span><span class="time">${now}</span>`;
            logList.prepend(li);
            while (logList.children.length > 6) logList.removeChild(logList.lastChild);
            [...logList.children].forEach((el, i) => el.classList.toggle('fade', i >= 4));
        }

        function onEvent(ev) {
            const k = ev.kind, nm = (ev.actors || []).map(a => a.name).filter(Boolean)[0] || '';
            const to = nm ? ' — ' + nm : '', who = nm ? ': ' + nm : '';
            switch (k) {
                case 'chat_in':  poke('cs', 2); say('cs', '💬' + (nm ? ' ' + nm.slice(0, 8) : ''), '#25d366'); setTask('cs', 'Menerima chat' + who, '#25d366', 'Menyiapkan jawaban' + who, 1.8); pushLog('CS Online', '#25d366', 'menerima chat masuk' + to); break;
                case 'chat_out':
                case 'cs':       poke('cs', 2); say('cs', '✅ balas', '#0ea5e9'); setTask('cs', 'Membalas' + who, '#0ea5e9', 'Menunggu balasan' + who, 2.2); pushLog('CS Online', '#0ea5e9', 'membalas pelanggan' + to); break;
                case 'payment':  people.billing.cheer = 2.2; poke('billing', 1.2); say('billing', '💰 bayar', '#f59e0b'); floatIcon('billing', '🪙'); setTask('billing', 'Memproses pembayaran' + who, '#f59e0b', 'Lunas ✓' + who, 1.6); removeOffline(nm); pushLog('Billing', '#f59e0b', 'menerima pembayaran' + to); break;
                case 'ticket':   dispatchTechEvent(nm); pushLog('Teknisi', '#f97316', 'berangkat ke lokasi/ODP' + to); break;
                case 'pppoe_down': people.noc.alert = 3; poke('noc', 2.5); say('noc', '⚠️ offline', '#ef4444'); setTask('noc', 'Cek koneksi' + who, '#ef4444', 'Diagnosa jalur' + who, 2); addOffline(nm); pushLog('NOC', '#ef4444', 'menangani koneksi OFFLINE' + to); break;
                case 'pppoe_up':
                case 'reactivate': people.noc.alert = 0; poke('noc', 1.2); say('noc', '✅ online', '#22c55e'); floatIcon('noc', '✨'); setTask('noc', 'Memulihkan' + who, '#22c55e', 'Online ✓' + who, 1.4); removeOffline(nm); pushLog('NOC', '#22c55e', 'koneksi kembali ONLINE' + to); break;
                case 'noc':      people.noc.alert = Math.max(people.noc.alert, 1.2); poke('noc', 2.5); say('noc', '🛰️ diagnosa', '#14b8a6'); setTask('noc', 'Diagnosa' + who, '#14b8a6', 'Menyusun solusi' + who, 2.2); pushLog('NOC', '#14b8a6', 'menjalankan diagnosa' + to); break;
                case 'olt':      poke('noc', 2); say('noc', '🌐 OLT', '#06b6d4'); setTask('noc', 'Periksa OLT/ONU' + who, '#06b6d4'); pushLog('NOC', '#06b6d4', 'memeriksa OLT/ONU' + to); break;
                case 'isolir':   poke('billing', 1.5); say('billing', '🔒 isolir', '#ef4444'); setTask('billing', 'Mengisolir' + who, '#ef4444', 'Menunggu pelunasan' + who, 2); addOffline(nm); pushLog('Billing', '#ef4444', 'mengisolir pelanggan' + to); break;
                case 'sync':     poke('noc', 1.2); setTask('noc', 'Sinkronisasi data', '#a855f7'); pushLog('NOC', '#a855f7', 'sinkronisasi data' + to); break;
                default:         poke('cs', 0.9); pushLog('Admin', '#64748b', (ev.label ? String(ev.label).slice(0, 40) : 'aktivitas sistem')); break;
            }
        }

        // ── Klik karakter → form perintah ──
        const cmdBox = document.getElementById('office-cmd'), cmdWho = document.getElementById('office-cmd-who'),
              cmdText = document.getElementById('office-cmd-text'), cmdSend = document.getElementById('office-cmd-send'), cmdCancel = document.getElementById('office-cmd-cancel');
        let cmdTarget = null;
        function hitTest(mx, my) {
            let best = null, bestDx = 28;
            for (const k in people) { const p = people[k]; if (p.present === false) continue; const hy = headYOf(p); if (my >= hy - 24 && my <= ground + 16) { const dx = Math.abs(mx - p.x); if (dx <= 24 && dx < bestDx) { best = p; bestDx = dx; } } }
            return best;
        }
        cv.addEventListener('click', (e) => {
            if (!active) return; const rect = cv.getBoundingClientRect();
            const p = hitTest(e.clientX - rect.left, e.clientY - rect.top);
            if (p) openCmd(p.key);
        });
        function openCmd(key) {
            cmdTarget = key; cmdWho.textContent = people[key].name; cmdBox.classList.remove('hidden');
            cmdText.value = ''; cmdSend.disabled = false; setTimeout(() => cmdText.focus(), 30);
        }
        function closeCmd() { cmdBox.classList.add('hidden'); cmdTarget = null; }
        function goSpot(p, key) { const sp = SPOTS[key]; if (!sp) return; p.working = false; p.activity = key; sendTo(p, sp.x, { dwell: 4 + Math.random() * 3, label: sp.label }); }
        function applyMove(p, move) {
            switch (move) {
                case 'pole': dispatchWork(p, 'cmd', 'perintah admin'); break;
                case 'home': p.working = false; p.intentWork = false; p.workReason = null; p.activity = null; p.doing = null; p.target = p.homeX; p.moveLabel = 'Kembali ke pos'; break;
                case 'cs': case 'noc': case 'billing': { const t = people[move]; if (t && t.key !== p.key) sendTo(p, t.homeX + 36, { dwell: 3, label: 'Menghampiri ' + t.name }); break; }
                case 'wander': { const lo = p.field ? W * 0.62 : W * 0.08, hi = p.field ? W * 0.98 : W * 0.56; sendTo(p, lo + Math.random() * (hi - lo), { dwell: 2.5, label: 'Jalan-jalan' }); break; }
                case 'minum': case 'kulkas': case 'makan': case 'tv': case 'toilet': goSpot(p, move); break;
                default: break;
            }
        }
        async function sendCommand() {
            if (!cmdTarget || cmdBusy) return; const prompt = cmdText.value.trim(); if (!prompt) { cmdText.focus(); return; }
            cmdBusy = true; cmdSend.disabled = true;
            const key = cmdTarget;
            // Backend hanya kenal target cs/noc/billing/teknisi/teknisi2 → petakan teknisi dinamis.
            const apiTarget = key.startsWith('tek') ? (fieldKeys.indexOf(key) === 1 ? 'teknisi2' : 'teknisi') : key;
            try {
                const r = await fetch(OFFICE_CMD_URL, { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF, 'Accept': 'application/json' },
                    body: JSON.stringify({ target: apiTarget, prompt, offline: offline.map(o => o.name) }) });
                const d = await r.json();
                if (d && d.text) { speakNow(key, d.text); applyMove(people[key], d.move || 'stay'); pushLog(people[key].name, people[key].chatColor, 'diperintah admin: ' + prompt.slice(0, 50)); }
            } catch (e) { speakNow(key, 'Maaf, koneksi AI bermasalah.'); }
            finally { cmdBusy = false; closeCmd(); }
        }
        cmdSend.addEventListener('click', sendCommand);
        cmdCancel.addEventListener('click', closeCmd);
        cmdText.addEventListener('keydown', (e) => { if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) sendCommand(); if (e.key === 'Escape') { e.stopPropagation(); closeCmd(); } });

        function open() {
            stageEl.classList.remove('hidden'); stageEl.classList.add('show');
            active = true; layout(); lastTs = performance.now();
            try { if (_ac && _ac.state === 'suspended') _ac.resume(); } catch {}
            raf = requestAnimationFrame(loop);
            setTimeout(fetchChat, 1200);
            clearInterval(chatTimer); chatTimer = setInterval(fetchChat, 15000);
        }
        function close() { active = false; cancelAnimationFrame(raf); clearInterval(chatTimer); chat = null; chatQueue.length = 0; closeCmd(); stageEl.classList.add('hidden'); stageEl.classList.remove('show'); }

        window.addEventListener('resize', () => { if (active) layout(); });
        return { get active() { return active; }, open, close, onEvent };
    })();

    document.getElementById('office-open').addEventListener('click', Office.open);
    document.getElementById('office-exit').addEventListener('click', Office.close);
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && Office.active) Office.close(); });
})();
</script>
@endpush
@endsection
