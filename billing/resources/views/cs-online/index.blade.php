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
            <p class="text-xs text-gray-500 mt-0.5">Pengaduan pelanggan via WhatsApp — chat awal dijawab AI, bisa diambil alih agen.</p>
        </div>
        <div class="flex items-center gap-2 flex-wrap">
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
                        <div id="cs-chat-name" class="font-semibold text-gray-800 truncate"></div>
                        <div id="cs-chat-number" class="text-xs text-gray-400"></div>
                    </div>
                    <div class="flex items-center gap-1.5">
                        <span id="cs-chat-aibadge" class="hidden inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs"></span>
                        <button id="cs-btn-toggle-ai" onclick="csToggleAi()" class="px-2.5 py-1 text-xs font-medium rounded-lg border border-gray-200 hover:bg-gray-50"></button>
                        <button id="cs-btn-resolve" onclick="csResolve()" class="px-2.5 py-1 text-xs font-medium rounded-lg bg-green-50 text-green-700 border border-green-200 hover:bg-green-100">Selesai</button>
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
let csActiveId = null;
let csLastMsgId = 0;
let csConvTimer = null, csMsgTimer = null;

function csHeaders() { return { 'X-CSRF-TOKEN': CS_TOKEN, 'Accept': 'application/json' }; }
function esc(s){ const d=document.createElement('div'); d.textContent=String(s??''); return d.innerHTML; }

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
    fetch(`{{ route('cs-online.conversations') }}?status=${csStatus}&q=${encodeURIComponent(q)}`, { headers: csHeaders() })
        .then(r => r.json()).then(({data}) => {
            const box = document.getElementById('cs-conv-list');
            if (!data.length) { box.innerHTML = '<p class="p-4 text-center text-sm text-gray-400">Tidak ada percakapan.</p>'; return; }
            box.innerHTML = data.map(c => {
                const active = c.id === csActiveId ? 'bg-blue-50' : '';
                const aiBadge = c.ai_enabled
                    ? '<span class="text-[10px] px-1.5 py-0.5 rounded-full bg-blue-100 text-blue-700"><i class="fas fa-robot"></i> AI</span>'
                    : '<span class="text-[10px] px-1.5 py-0.5 rounded-full bg-amber-100 text-amber-700"><i class="fas fa-user-headset"></i> Agen</span>';
                const unread = c.unread_count > 0 ? `<span class="ml-1 text-[10px] px-1.5 py-0.5 rounded-full bg-red-500 text-white">${c.unread_count}</span>` : '';
                return `<button onclick="csOpen(${c.id})" class="w-full text-left px-3 py-2.5 hover:bg-gray-50 ${active}">
                    <div class="flex items-center justify-between gap-2">
                        <span class="font-medium text-sm text-gray-800 truncate">${esc(c.name)}</span>
                        <span class="flex items-center gap-1 flex-shrink-0">${aiBadge}${unread}</span>
                    </div>
                    <div class="text-[11px] text-gray-400 truncate">${esc(c.wa_number||'')}${c.customer_name ? ' · '+esc(c.customer_name) : ''}</div>
                    <div class="text-xs text-gray-500 truncate mt-0.5">${c.last_direction==='out'?'↩ ':''}${esc(c.last_message||'')}</div>
                </button>`;
            }).join('');
        }).catch(()=>{});
}

function csOpen(id) {
    csActiveId = id; csLastMsgId = 0;
    document.getElementById('cs-chat-empty').classList.add('hidden');
    document.getElementById('cs-chat-active').classList.remove('hidden');
    document.getElementById('cs-messages').innerHTML = '';
    csLoadMessages(true);
    csLoadConversations();
    clearInterval(csMsgTimer);
    csMsgTimer = setInterval(() => csLoadMessages(false), 4000);
}

function csRenderAiState(aiEnabled) {
    const badge = document.getElementById('cs-chat-aibadge');
    const btn = document.getElementById('cs-btn-toggle-ai');
    badge.classList.remove('hidden');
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
            csRenderAiState(res.ai_enabled);
            const rb = document.getElementById('cs-btn-resolve');
            rb.textContent = res.status === 'closed' ? 'Buka Lagi' : 'Selesai';
            rb.dataset.status = res.status;
            if (res.data && res.data.length) box.scrollTop = box.scrollHeight;
        }).catch(()=>{});
}

function csBubble(m) {
    const out = m.direction === 'out';
    const side = out ? 'items-end' : 'items-start';
    const bubble = out ? (m.is_ai ? 'bg-blue-50 border border-blue-200 text-gray-800' : 'bg-blue-600 text-white') : 'bg-white border border-gray-200 text-gray-800';
    const who = out ? (m.is_ai ? '<span class="text-[10px] text-blue-500"><i class="fas fa-robot"></i> AI</span>' : '<span class="text-[10px] text-gray-400">Agen</span>') : '';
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
            csRenderAiState(false);
            csLoadConversations();
        }).catch(()=>alert('Gagal mengirim.'));
}

function csToggleAi() {
    if (!csActiveId) return;
    fetch(`{{ url('cs-online/conversation') }}/${csActiveId}/toggle-ai`, { method:'POST', headers: csHeaders() })
        .then(r => r.json()).then(res => { csRenderAiState(res.ai_enabled); csLoadConversations(); });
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
</script>
@endpush
@endsection
