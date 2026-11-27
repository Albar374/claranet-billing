@extends('layouts.app')
@section('title', 'CS Online')
@section('breadcrumb')
<span class="text-gray-400"><i class="fas fa-headset mr-1"></i> CS Online</span>
@endsection

@section('content')
@php $csToken = csrf_token(); @endphp
<div class="space-y-4" x-data>
    @if(session('success'))
    <div class="bg-green-50 border border-green-200 rounded-xl px-4 py-3 text-green-700 text-sm"><i class="fas fa-check-circle mr-1"></i> {{ session('success') }}</div>
    @endif

    {{-- Status bar --}}
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-4 flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-lg font-bold text-gray-800 flex items-center gap-2"><i class="fas fa-headset text-blue-500"></i> Customer Service Online</h1>
            <p class="text-xs text-gray-500 mt-0.5">Pengaduan pelanggan via WhatsApp{{ ($appChatReady ?? false) ? ' & Aplikasi Pelanggan' : '' }} — chat awal dijawab AI, bisa diambil alih agen.</p>
        </div>
        <div class="flex items-center gap-2 flex-wrap">
            @if($appChatReady ?? false)
            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-medium {{ ($appChatOn ?? false) ? 'bg-indigo-100 text-indigo-700' : 'bg-gray-100 text-gray-500' }}" title="Chat dari Aplikasi Pelanggan">
                📱 Chat Aplikasi {{ ($appChatOn ?? false) ? 'Aktif' : 'Nonaktif' }}
            </span>
            @endif
            @if(\Illuminate\Support\Facades\Route::has('cs-online.app-chat.settings'))
            <a href="{{ route('cs-online.app-chat.settings') }}"
               class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-indigo-600 text-white text-xs font-medium rounded-lg hover:bg-indigo-700">
                <i class="fas fa-mobile-screen-button"></i> Chat Aplikasi &amp; MyAssistant
            </a>
            @endif
            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-medium {{ $gatewayConnected ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700' }}">
                <span class="w-1.5 h-1.5 rounded-full {{ $gatewayConnected ? 'bg-green-500' : 'bg-red-500' }}"></span>
                Gateway {{ $gatewayConnected ? 'Terhubung' : 'Terputus' }}
            </span>
            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-medium {{ $csAiOn ? 'bg-blue-100 text-blue-700' : 'bg-gray-100 text-gray-500' }}">
                <i class="fas fa-robot"></i> AI {{ $csAiOn ? 'Aktif' : 'Nonaktif' }}
            </span>
            @php $sessLabel = $sessions->firstWhere('id', $currentSession); @endphp
            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-medium bg-gray-100 text-gray-600" title="Gateway lokal pengirim">
                <i class="fas fa-mobile-screen-button"></i> {{ $currentSession === '' ? 'Gateway: Otomatis' : ('Gateway: ' . ($sessLabel['name'] ?? $currentSession)) }}
            </span>
            <button type="button" onclick="csWaOpen()"
                    class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-green-600 text-white text-xs font-medium rounded-lg hover:bg-green-700">
                <i class="fab fa-whatsapp"></i> Scan WhatsApp
            </button>
            <button type="button" onclick="document.getElementById('cs-settings-modal').classList.remove('hidden')"
                    class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-gray-800 text-white text-xs font-medium rounded-lg hover:bg-gray-700">
                <i class="fas fa-cog"></i> Pengaturan AI
            </button>
        </div>
    </div>

    {{-- Modal Scan WhatsApp CS Online (sesi gateway lokal TERPISAH; inbound sesi ini
         saja yang dibaca CS Online) --}}
    <div id="cs-wa-modal" class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-xl shadow-xl w-full max-w-sm">
            <div class="p-5 border-b flex items-center justify-between">
                <h3 class="font-bold text-gray-800 flex items-center gap-2"><i class="fab fa-whatsapp text-green-500"></i> WhatsApp CS Online</h3>
                <button onclick="csWaClose()" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
            </div>
            <div class="p-5 text-center">
                <p class="text-[11px] text-gray-400 mb-3">Sesi khusus CS Online: <span class="font-mono text-gray-600">{{ $csSession }}</span> — terpisah dari gateway lain.</p>
                <div id="cs-wa-body" class="flex flex-col items-center justify-center min-h-[240px] gap-3">
                    <i class="fas fa-spinner fa-spin text-gray-300 text-2xl"></i>
                    <span class="text-sm text-gray-400">Memuat status…</span>
                </div>
                <div class="mt-4 flex justify-center gap-2">
                    <button type="button" id="cs-wa-logout" onclick="csWaLogout()"
                            class="hidden px-3 py-1.5 border border-red-200 text-red-600 text-xs font-medium rounded-lg hover:bg-red-50">
                        <i class="fas fa-right-from-bracket"></i> Putuskan
                    </button>
                </div>
            </div>
        </div>
    </div>

    @unless($aiConfigured)
    <div class="bg-amber-50 border border-amber-200 rounded-xl px-4 py-3 text-amber-700 text-sm">
        <i class="fas fa-triangle-exclamation mr-1"></i> Backend AI belum dikonfigurasi. Atur dulu di menu <a href="{{ route('ai-settings.index') }}" class="underline">AI Assistant</a> (Base URL + API Key + Model).
    </div>
    @endunless

    {{-- Chat master-detail --}}
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden grid grid-cols-1 md:grid-cols-3" style="height:70vh">
        {{-- Daftar percakapan --}}
        <div class="border-r border-gray-100 flex flex-col min-h-0">
            <div class="p-3 border-b border-gray-100 space-y-2">
                <input type="text" id="cs-search" oninput="csLoadConversations()" placeholder="Cari nama / nomor…"
                       class="w-full px-3 py-1.5 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-400">
                <div class="flex gap-1 text-xs">
                    <button onclick="csSetStatus('open', this)" class="cs-fstatus flex-1 py-1 rounded-lg bg-blue-600 text-white" data-s="open">Aktif</button>
                    <button onclick="csSetStatus('closed', this)" class="cs-fstatus flex-1 py-1 rounded-lg bg-gray-100 text-gray-600" data-s="closed">Selesai</button>
                </div>
                @if($appChatReady ?? false)
                <div class="flex gap-1 text-[11px]">
                    <button onclick="csSetChannel('all')" class="cs-fchannel flex-1 py-1 rounded-lg bg-gray-700 text-white" data-c="all">Semua</button>
                    <button onclick="csSetChannel('wa')" class="cs-fchannel flex-1 py-1 rounded-lg bg-gray-100 text-gray-600" data-c="wa"><i class="fab fa-whatsapp"></i> WhatsApp</button>
                    <button onclick="csSetChannel('app')" class="cs-fchannel flex-1 py-1 rounded-lg bg-gray-100 text-gray-600" data-c="app">📱 Aplikasi</button>
                </div>
                @endif
            </div>
            <div id="cs-conv-list" class="flex-1 overflow-y-auto divide-y divide-gray-50">
                <p class="p-4 text-center text-sm text-gray-400">Memuat…</p>
            </div>
        </div>

        {{-- Panel chat --}}
        <div class="md:col-span-2 flex flex-col min-h-0" id="cs-chat-panel">
            <div id="cs-chat-empty" class="flex-1 flex items-center justify-center text-gray-400 text-sm">
                <div class="text-center"><i class="fas fa-comments text-4xl mb-2 block"></i>Pilih percakapan di kiri.</div>
            </div>
            <div id="cs-chat-active" class="hidden flex-1 flex flex-col min-h-0">
                {{-- Header percakapan --}}
                <div class="p-3 border-b border-gray-100 flex items-center justify-between gap-2 flex-wrap">
                    <div class="min-w-0">
                        <div class="flex items-center gap-1.5 min-w-0">
                            <span id="cs-chat-channel" class="hidden flex-shrink-0"></span>
                            <span id="cs-chat-name" class="font-semibold text-gray-800 truncate"></span>
                        </div>
                        <div id="cs-chat-number" class="text-xs text-gray-400"></div>
                        <div id="cs-chat-customer" class="text-xs text-gray-500 hidden"></div>
                        <div id="cs-chat-quality" class="hidden mt-0.5"></div>{{-- KUALITAS KONEKSI --}}
                    </div>
                    <div class="flex items-center gap-1.5 flex-wrap">
                        <span id="cs-chat-aibadge" class="hidden inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs"></span>
                        <button id="cs-btn-toggle-ai" onclick="csToggleAi()" class="px-2.5 py-1 text-xs font-medium rounded-lg border border-gray-200 hover:bg-gray-50"></button>                        <button id="cs-btn-resolve" onclick="csResolve()" class="px-2.5 py-1 text-xs font-medium rounded-lg bg-green-50 text-green-700 border border-green-200 hover:bg-green-100">Selesai</button>
                    </div>
                </div>
                {{-- Bubbles --}}
                <div id="cs-messages" class="flex-1 overflow-y-auto p-4 space-y-2 bg-gray-50"></div>
                {{-- Input --}}
                <form id="cs-reply-form" onsubmit="csSend(event)" class="p-3 border-t border-gray-100 flex items-end gap-2">
                    <textarea id="cs-reply-text" rows="1" placeholder="Ketik balasan agen… (mengirim akan mengambil alih dari AI)"
                              class="flex-1 px-3 py-2 border border-gray-300 rounded-lg text-sm resize-none focus:outline-none focus:ring-2 focus:ring-blue-400"></textarea>
                    <button type="submit" class="px-4 py-2 bg-blue-600 text-white text-sm rounded-lg hover:bg-blue-700"><i class="fas fa-paper-plane"></i></button>
                </form>
            </div>
        </div>
    </div>
</div>

{{-- Modal Pengaturan AI --}}
<div id="cs-settings-modal" class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-xl shadow-xl w-full max-w-lg max-h-[90vh] overflow-y-auto">
        <div class="p-5 border-b flex items-center justify-between">
            <h3 class="font-bold text-gray-800">Pengaturan CS Online (AI)</h3>
            <button onclick="document.getElementById('cs-settings-modal').classList.add('hidden')" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
        </div>
        <form method="POST" action="{{ route('cs-online.settings') }}" class="p-5 space-y-4">
            @csrf
            <label class="flex items-center gap-2 cursor-pointer">
                <input type="checkbox" name="cs_ai_enabled" value="1" {{ $csAiOn ? 'checked' : '' }} class="rounded">
                <span class="text-sm font-medium text-gray-700">Aktifkan balasan otomatis AI untuk chat masuk</span>
            </label>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Gateway WhatsApp Lokal</label>
                <select name="cs_wa_session" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white">
                    <option value="">Otomatis (sesi terhubung pertama)</option>
                    @foreach($sessions as $s)
                    <option value="{{ $s['id'] }}" {{ $currentSession === $s['id'] ? 'selected' : '' }}>
                        {{ $s['name'] }}{{ $s['phone'] ? ' — '.$s['phone'] : '' }}{{ $s['connected'] ? '' : ' (offline)' }}
                    </option>
                    @endforeach
                </select>
                <p class="text-[11px] text-gray-400 mt-1">Pilih perangkat/sesi yang sudah terdaftar & discan di gateway lokal untuk mengirim balasan CS. Kosong = pakai sesi terhubung mana pun.</p>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Model AI</label>
                <select name="cs_ai_model" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white">
                    @forelse($models as $m)
                    <option value="{{ $m }}" {{ $currentModel === $m ? 'selected' : '' }}>{{ $m }}</option>
                    @empty
                    <option value="">(belum ada model — atur di AI Assistant)</option>
                    @endforelse
                </select>
                <p class="text-[11px] text-gray-400 mt-1">Daftar model diambil dari Pengaturan AI Assistant. Bisa integrasi banyak model — tambahkan di sana.</p>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Instruksi Tambahan AI <span class="text-xs text-gray-400">(opsional)</span></label>
                <textarea name="cs_ai_system_prompt" rows="5" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm" placeholder="Mis. Jam operasional CS 08.00–22.00. Untuk gangguan massal arahkan cek info di ...">{{ $systemPrompt }}</textarea>
            </div>
            <div class="flex justify-end gap-2 pt-1">
                <button type="button" onclick="document.getElementById('cs-settings-modal').classList.add('hidden')" class="px-4 py-2 border border-gray-300 rounded-lg text-sm">Batal</button>
                <button type="submit" class="px-4 py-2 bg-blue-600 text-white rounded-lg text-sm font-medium">Simpan</button>
            </div>
        </form>
    </div>
</div>

@push('scripts')
<script>
const CS_TOKEN = '{{ $csToken }}';
let csStatus = 'open';
const CS_APP_ENGINE = @json($appEngine ?? 'billing');
let csChannel = 'all';          // filter kanal: all | wa | app
let csActiveId = null;
let csActiveChannel = 'wa';     // kanal percakapan yang sedang dibuka
let csActiveAi = false;
let csConvCache = {};           // id → data baris daftar (nama, nomor, kanal)
let csLastMsgId = 0;
let csConvTimer = null, csMsgTimer = null;

function csHeaders() { return { 'X-CSRF-TOKEN': CS_TOKEN, 'Accept': 'application/json' }; }
function esc(s){ const d=document.createElement('div'); d.textContent=String(s??''); return d.innerHTML; }

function csChannelBadge(ch) {
    return ch === 'app'
        ? '<span class="text-[10px] px-1.5 py-0.5 rounded-full bg-indigo-100 text-indigo-700 whitespace-nowrap">📱 Aplikasi</span>'
        : '<span class="text-[10px] px-1.5 py-0.5 rounded-full bg-green-100 text-green-700 whitespace-nowrap"><i class="fab fa-whatsapp"></i> WhatsApp</span>';
}
function csModeClass(mode) {
    return mode === 'ai' ? 'bg-blue-100 text-blue-700' : (mode === 'agent' ? 'bg-amber-100 text-amber-700' : 'bg-red-100 text-red-700');
}
function csModeIcon(mode) {
    return mode === 'ai' ? 'fa-robot' : (mode === 'agent' ? 'fa-user-tie' : 'fa-hourglass-half');
}
function csCustomerHtml(c) {
    if (!c || !c.customer_name) return '';
    const label = esc(c.customer_name) + (c.customer_code ? ' <span class="font-mono text-gray-400">(' + esc(c.customer_code) + ')</span>' : '')
        + (c.customer_company ? ' <span class="text-gray-400">· ' + esc(c.customer_company) + '</span>' : '');
    return c.customer_url
        ? `<a href="${esc(c.customer_url)}" target="_blank" rel="noopener" class="text-blue-600 hover:underline" onclick="event.stopPropagation()"><i class="fas fa-user mr-0.5"></i>${label}</a>`
        : `<span><i class="fas fa-user mr-0.5"></i>${label}</span>`;
}
function csSetChannel(ch) {
    csChannel = ch;
    document.querySelectorAll('.cs-fchannel').forEach(b => {
        const on = b.dataset.c === ch;
        b.className = 'cs-fchannel flex-1 py-1 rounded-lg ' + (on ? 'bg-gray-700 text-white' : 'bg-gray-100 text-gray-600');
    });
    csLoadConversations();
}

// ── Scan WhatsApp CS Online ───────────────────────────────────────────────
let csWaTimer = null;
function csWaOpen() {
    document.getElementById('cs-wa-modal').classList.remove('hidden');
    csWaRefresh();
    clearInterval(csWaTimer);
    csWaTimer = setInterval(csWaRefresh, 6000); // poll status/QR
}
function csWaClose() {
    document.getElementById('cs-wa-modal').classList.add('hidden');
    clearInterval(csWaTimer); csWaTimer = null;
}
function csWaBody(html) { document.getElementById('cs-wa-body').innerHTML = html; }
async function csWaRefresh() {
    const logoutBtn = document.getElementById('cs-wa-logout');
    try {
        const st = await fetch(`{{ route('cs-online.wa.status') }}`, { headers: csHeaders() }).then(r => r.json());
        if (st.connected) {
            logoutBtn.classList.remove('hidden');
            csWaBody(`<div class="w-48 h-48 bg-green-50 rounded-xl flex flex-col items-center justify-center gap-2">
                <i class="fas fa-check-circle text-green-500 text-4xl"></i>
                <span class="text-green-600 font-semibold">Terhubung</span>
                ${st.phone ? `<span class="text-xs text-gray-500 font-mono">${esc(st.phone)}</span>` : ''}</div>`);
            return;
        }
        logoutBtn.classList.add('hidden');
        // Belum terhubung → pastikan sesi dibuat, lalu ambil QR.
        if (!st.exists) {
            await fetch(`{{ route('cs-online.wa.connect') }}`, { method: 'POST', headers: csHeaders() });
        }
        const qr = await fetch(`{{ route('cs-online.wa.qr') }}`, { headers: csHeaders() }).then(r => r.json());
        if (qr.qr) {
            csWaBody(`<img src="${qr.qr}" class="w-48 h-48 rounded-xl border-2 border-green-400"/>
                <span class="text-sm text-gray-500">Scan QR dengan WhatsApp</span>`);
        } else if ((qr.msg || '').toLowerCase().includes('terhubung')) {
            csWaBody(`<div class="w-48 h-48 bg-green-50 rounded-xl flex items-center justify-center"><i class="fas fa-check-circle text-green-500 text-4xl"></i></div>`);
        } else {
            csWaBody(`<i class="fas fa-spinner fa-spin text-gray-300 text-2xl"></i>
                <span class="text-sm text-gray-400">Menyiapkan QR…</span>`);
        }
    } catch (e) {
        csWaBody(`<i class="fas fa-triangle-exclamation text-amber-400 text-2xl"></i>
            <span class="text-sm text-gray-400">Gateway lokal tidak terjangkau.</span>`);
    }
}
async function csWaLogout() {
    if (!confirm('Putuskan WhatsApp CS Online dari sesi ini?')) return;
    await fetch(`{{ route('cs-online.wa.logout') }}`, { method: 'POST', headers: csHeaders() });
    csWaRefresh();
}

function csSetStatus(s, btn) {
    csStatus = s;
    document.querySelectorAll('.cs-fstatus').forEach(b => {
        const on = b.dataset.s === s;
        b.className = 'cs-fstatus flex-1 py-1 rounded-lg ' + (on ? 'bg-blue-600 text-white' : 'bg-gray-100 text-gray-600');
    });
    csLoadConversations();
}

function csLoadConversations() {
    const q = document.getElementById('cs-search').value;
    fetch(`{{ route('cs-online.conversations') }}?status=${csStatus}&channel=${csChannel}&q=${encodeURIComponent(q)}`, { headers: csHeaders() })
        .then(r => r.json()).then(({data}) => {
            const box = document.getElementById('cs-conv-list');
            (data || []).forEach(c => { csConvCache[c.id] = c; });
            if (!data.length) { box.innerHTML = '<p class="p-4 text-center text-sm text-gray-400">Tidak ada percakapan.</p>'; return; }
            box.innerHTML = data.map(c => {
                const active = c.id === csActiveId ? 'bg-blue-50' : '';
                const aiBadge = c.channel === 'app' && c.mode
                    ? `<span class="text-[10px] px-1.5 py-0.5 rounded-full ${csModeClass(c.mode)} whitespace-nowrap"><i class="fas ${csModeIcon(c.mode)}"></i> ${esc(c.mode_label)}</span>`
                    : (c.ai_enabled
                        ? '<span class="text-[10px] px-1.5 py-0.5 rounded-full bg-blue-100 text-blue-700"><i class="fas fa-robot"></i> AI</span>'
                        : '<span class="text-[10px] px-1.5 py-0.5 rounded-full bg-amber-100 text-amber-700"><i class="fas fa-user-headset"></i> Agen</span>');
                const unread = c.unread_count > 0 ? `<span class="ml-1 text-[10px] px-1.5 py-0.5 rounded-full bg-red-500 text-white">${c.unread_count}</span>` : '';
                const cust = csCustomerHtml(c);
                return `<div role="button" tabindex="0" onclick="csOpen(${c.id})" class="w-full text-left px-3 py-2.5 hover:bg-gray-50 cursor-pointer ${active}">
                    <div class="flex items-center justify-between gap-2">
                        <span class="font-medium text-sm text-gray-800 truncate">${esc(c.name)}</span>
                        <span class="flex items-center gap-1 flex-shrink-0">${aiBadge}${unread}</span>
                    </div>
                    <div class="flex items-center gap-1 text-[11px] text-gray-400 truncate mt-0.5">${csChannelBadge(c.channel)}<span class="truncate">${/^app-/.test(c.wa_number||'') ? '' : esc(c.wa_number||'')}</span></div>
                    ${cust ? `<div class="text-[11px] truncate">${cust}</div>` : ''}
                    <div class="text-xs text-gray-500 truncate mt-0.5">${c.last_direction==='out'?'↩ ':''}${esc(c.last_message||'')}</div>
                </div>`;
            }).join('');
        }).catch(()=>{});
}

function csRenderHeader(info) {
    const cached = csConvCache[csActiveId] || {};
    const ch = (info && info.channel) || cached.channel || 'wa';
    csActiveChannel = ch;
    document.getElementById('cs-chat-name').textContent = (info && info.name) || cached.name || '';
    const num = (info && info.wa_number) || cached.wa_number || '';
    // Kontak app tanpa nomor memakai penanda "app-a-123" → jangan ditampilkan sebagai nomor.
    document.getElementById('cs-chat-number').textContent = /^app-/.test(num) ? '' : num;
    const chEl = document.getElementById('cs-chat-channel');
    chEl.innerHTML = csChannelBadge(ch); chEl.classList.remove('hidden');
    const custEl = document.getElementById('cs-chat-customer');
    const html = csCustomerHtml(info && info.customer_name !== undefined ? info : cached);
    custEl.innerHTML = html; custEl.classList.toggle('hidden', !html);
    document.getElementById('cs-reply-text').placeholder = ch === 'app'
        ? 'Balas ke Aplikasi Pelanggan… (mengirim akan mengambil alih dari MyAssistant/AI)'
        : 'Ketik balasan agen… (mengirim akan mengambil alih dari AI)';
}

// KUALITAS KONEKSI: chip ringkas pelanggan tertaut (dikirim hanya pada muat awal pesan).
function csRenderQuality(q) {
    const el = document.getElementById('cs-chat-quality');
    if (!el) return;
    if (!q) { el.innerHTML = ''; el.classList.add('hidden'); return; }
    const cls = {green:'bg-green-100 text-green-700', blue:'bg-blue-100 text-blue-700', amber:'bg-amber-100 text-amber-700', red:'bg-red-100 text-red-700'}[q.color] || 'bg-gray-100 text-gray-600';
    const dot = q.status === 'online' ? 'bg-green-500' : (q.status === 'offline' ? 'bg-red-500' : 'bg-gray-300');
    const st = q.status === 'online' ? 'Online' : (q.status === 'offline' ? 'Offline' : 'Status ?');
    const parts = [esc(q.label) + (q.score !== null && q.score !== undefined ? ' ' + esc(q.score) : '')];
    if (q.score !== null && q.score !== undefined) parts.push('putus 7h ' + esc(q.disconnects_7d) + '×');
    el.innerHTML = `<span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] ${cls}" title="Kualitas koneksi pelanggan">`
        + `<span class="inline-block w-1.5 h-1.5 rounded-full ${dot}"></span>${st} · ${parts.join(' · ')}</span>`
        + (q.open_incident ? ` <span class="text-[11px] text-red-600"><i class="fas fa-tower-broadcast"></i> ${esc(q.open_incident.title)}</span>` : '');
    el.classList.remove('hidden');
}

function csOpen(id) {
    csActiveId = id; csLastMsgId = 0;
    csRenderQuality(null);
    csRenderHeader(null);
    document.getElementById('cs-chat-empty').classList.add('hidden');
    document.getElementById('cs-chat-active').classList.remove('hidden');
    document.getElementById('cs-messages').innerHTML = '';
    csLoadMessages(true);
    csLoadConversations();
    clearInterval(csMsgTimer);
    csMsgTimer = setInterval(() => csLoadMessages(false), 4000);
}

// res = respons JSON (messages/send/toggle-ai). Percakapan aplikasi memakai mode
// ai/waiting/agent; WhatsApp tetap tampilan lama (AI / Agen).
function csRenderAiState(aiEnabled, res) {
    const badge = document.getElementById('cs-chat-aibadge');
    const btn = document.getElementById('cs-btn-toggle-ai');
    badge.classList.remove('hidden');
    csActiveAi = !!aiEnabled;
    if (res && res.channel === 'app' && res.mode) {
        badge.className = 'inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs ' + csModeClass(res.mode);
        badge.innerHTML = `<i class="fas ${csModeIcon(res.mode)}"></i> ${esc(res.mode_label)}`;
        btn.textContent = aiEnabled ? 'Ambil alih' : (CS_APP_ENGINE === 'billing' ? 'Serahkan ke AI Billing' : (CS_APP_ENGINE === 'off' ? 'Serahkan ke AI' : 'Serahkan ke MyAssistant'));
        btn.dataset.on = aiEnabled ? '1' : '0';
        return;
    }
    if (res && res.channel === 'app') {
        // respons tanpa mode (mis. kirim gagal) → pertahankan tampilan
        return;
    }
    if (aiEnabled) {
        badge.className = 'inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs bg-blue-100 text-blue-700';
        badge.innerHTML = '<i class="fas fa-robot"></i> Ditangani AI';
        btn.textContent = 'Ambil Alih';
        btn.dataset.on = '1';
    } else {
        badge.className = 'inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs bg-amber-100 text-amber-700';
        badge.innerHTML = '<i class="fas fa-user-headset"></i> Ditangani Agen';
        btn.textContent = 'Kembalikan ke AI';
        btn.dataset.on = '0';
    }
}

function csLoadMessages(initial) {
    if (!csActiveId) return;
    fetch(`{{ url('cs-online/conversation') }}/${csActiveId}/messages?after_id=${csLastMsgId}`, { headers: csHeaders() })
        .then(r => r.json()).then(res => {
            const box = document.getElementById('cs-messages');
            (res.data||[]).forEach(m => {
                csLastMsgId = Math.max(csLastMsgId, m.id);
                box.insertAdjacentHTML('beforeend', csBubble(m));
            });
            csRenderHeader(res);
            if (res.quality !== undefined) csRenderQuality(res.quality);
            csRenderAiState(res.ai_enabled, res);
            const rb = document.getElementById('cs-btn-resolve');
            rb.textContent = res.status === 'closed' ? 'Buka Lagi' : 'Selesai';
            rb.dataset.status = res.status;
            if (res.data && res.data.length) box.scrollTop = box.scrollHeight;
        }).catch(()=>{});
}

function csBubble(m) {
    const out = m.direction === 'out';
    const kind = m.sender_kind || (out ? (m.is_ai ? 'ai' : 'agent') : 'customer');
    if (kind === 'system') {
        return `<div class="flex justify-center"><div class="max-w-[85%] px-3 py-1 rounded-full bg-gray-200 text-gray-600 text-[11px] text-center"><i class="fas fa-circle-info mr-1"></i>${esc(m.content||'')}</div></div>`;
    }
    const side = out ? 'items-end' : 'items-start';
    const bubble = out ? (kind === 'ai' ? 'bg-blue-50 border border-blue-200 text-gray-800' : 'bg-blue-600 text-white') : 'bg-white border border-gray-200 text-gray-800';
    const who = out
        ? (kind === 'ai'
            ? `<span class="text-[10px] text-blue-500"><i class="fas fa-robot"></i> ${esc(m.sender_name || 'AI')}</span>`
            : `<span class="text-[10px] text-gray-400"><i class="fas fa-user-tie"></i> ${esc(m.sender_name || 'Agen')}</span>`)
        : '';
    let media = '';
    if (m.media_url) media = `<img src="${esc(m.media_url)}" class="rounded-lg max-w-[200px] mb-1">`;
    const err = m.status === 'failed' ? '<span class="text-[10px] text-red-500 block">Gagal terkirim</span>' : '';
    const time = m.sent_at ? new Date(m.sent_at).toLocaleString('id-ID', {hour:'2-digit',minute:'2-digit',day:'2-digit',month:'short'}) : '';
    return `<div class="flex flex-col ${side}">
        ${who}
        <div class="max-w-[75%] px-3 py-2 rounded-2xl text-sm ${bubble}">${media}${esc(m.content||'').replace(/\n/g,'<br>')}${err}</div>
        <span class="text-[10px] text-gray-400 mt-0.5">${time}</span>
    </div>`;
}

function csSend(e) {
    e.preventDefault();
    const ta = document.getElementById('cs-reply-text');
    const text = ta.value.trim();
    if (!text || !csActiveId) return;
    const fd = new FormData(); fd.append('text', text);
    fetch(`{{ url('cs-online/conversation') }}/${csActiveId}/send`, { method:'POST', headers: csHeaders(), body: fd })
        .then(r => r.json()).then(res => {
            if (!res.success) { alert(res.message || 'Gagal mengirim.'); return; }
            ta.value = '';
            csLoadMessages(false);
            csRenderAiState(res.ai_enabled ?? false, res);
            csLoadConversations();
        }).catch(()=>alert('Gagal mengirim.'));
}

// Set AI eksplisit (on=true: serahkan ke AI/MyAssistant, false: ambil alih).
function csSetAi(on) {
    if (!csActiveId) return;
    const fd = new FormData(); fd.append('on', on ? '1' : '0');
    fetch(`{{ url('cs-online/conversation') }}/${csActiveId}/toggle-ai`, { method:'POST', headers: csHeaders(), body: fd })
        .then(r => r.json()).then(res => {
            if (res.success === false) { alert(res.message || 'Gagal mengubah mode.'); return; }
            csRenderAiState(res.ai_enabled, res); csLoadConversations();
        }).catch(()=>alert('Gagal mengubah mode.'));
}

function csToggleAi() {
    if (!csActiveId) return;
    csSetAi(!csActiveAi);
}

function csResolve() {
    if (!csActiveId) return;
    const rb = document.getElementById('cs-btn-resolve');
    const url = rb.dataset.status === 'closed' ? 'reopen' : 'resolve';
    fetch(`{{ url('cs-online/conversation') }}/${csActiveId}/${url}`, { method:'POST', headers: csHeaders() })
        .then(r => r.json()).then(() => { csLoadMessages(false); csLoadConversations(); });
}

// Enter untuk kirim (Shift+Enter = baris baru)
document.getElementById('cs-reply-text').addEventListener('keydown', e => {
    if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); csSend(e); }
});

csLoadConversations();
csConvTimer = setInterval(csLoadConversations, 5000);

// Buka langsung percakapan dari link notifikasi (?conversation=ID).
@php $csOpenId = request()->query('conversation'); $csOpenId = is_scalar($csOpenId) ? (int) $csOpenId : 0; @endphp
const CS_OPEN_ID = {{ $csOpenId }};
if (CS_OPEN_ID > 0) csOpen(CS_OPEN_ID);
</script>
@endpush
@endsection
