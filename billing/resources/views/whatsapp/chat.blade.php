@php $popup = $popup ?? false; @endphp
@extends($popup ? 'layouts.bare' : 'layouts.app')

@section('title', 'Chat WhatsApp')

@section('content')
<div class="{{ $popup ? 'h-screen' : 'h-[calc(100vh-4rem)]' }} flex flex-col">
    <div class="px-4 py-3 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between bg-white dark:bg-gray-800">
        <h1 class="text-lg font-bold flex items-center gap-2">
            <svg class="w-6 h-6 text-green-500" fill="currentColor" viewBox="0 0 24 24"><path d="M.057 24l1.687-6.163c-1.041-1.804-1.588-3.849-1.587-5.946.003-6.556 5.338-11.891 11.893-11.891 3.181.001 6.167 1.24 8.413 3.488 2.245 2.248 3.481 5.236 3.48 8.414-.003 6.557-5.338 11.892-11.893 11.892-1.99-.001-3.951-.5-5.688-1.448l-6.305 1.654zm6.597-3.807c1.676.995 3.276 1.591 5.392 1.592 5.448 0 9.886-4.434 9.889-9.885.002-5.462-4.415-9.89-9.881-9.892-5.452 0-9.887 4.434-9.889 9.884-.001 2.225.651 3.891 1.746 5.634l-.999 3.648 3.742-.981z"/></svg>
            Chat WhatsApp
        </h1>
        <div class="flex items-center gap-3">
            @if(!$enabled)
                <span class="text-sm text-red-500">⚠ Gateway WhatsApp belum terhubung. Scan QR di WA Gateway.</span>
            @endif
            @unless($popup)
                <a href="{{ route('wachat.index', ['popup' => 1]) }}" target="_blank" rel="noopener"
                   title="Buka di tab baru (tanpa menu)"
                   class="inline-flex items-center gap-1 px-3 py-1.5 text-sm rounded-lg border border-gray-300 dark:border-gray-600 hover:bg-gray-100 dark:hover:bg-gray-700">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>
                    Tab Baru
                </a>
            @endunless
        </div>
    </div>

    <div class="flex-1 flex overflow-hidden min-h-0">
        {{-- Left: Conversation list --}}
        <aside class="w-80 border-r border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 flex flex-col min-h-0">
            <div class="p-3 border-b border-gray-200 dark:border-gray-700 space-y-2">
                <input type="text" id="search" placeholder="Cari nomor atau nama..."
                       class="w-full rounded px-3 py-2 border border-gray-300 dark:border-gray-600 dark:bg-gray-900 text-sm">
                <div class="flex gap-1 text-xs" id="status-tabs">
                    <button data-status="open"   class="status-tab flex-1 py-1.5 rounded font-medium bg-green-500 text-white">Belum Resolve</button>
                    <button data-status="closed" class="status-tab flex-1 py-1.5 rounded font-medium bg-gray-100 dark:bg-gray-700">Resolve</button>
                    <button data-status="all"    class="status-tab flex-1 py-1.5 rounded font-medium bg-gray-100 dark:bg-gray-700">Semua</button>
                </div>
            </div>
            <div id="conv-list" class="flex-1 overflow-y-auto">
                <div class="p-6 text-center text-sm text-gray-400">Memuat conversations...</div>
            </div>
        </aside>

        {{-- Right: Chat window --}}
        <main class="flex-1 flex flex-col bg-gray-50 dark:bg-gray-900 min-h-0 min-w-0">
            <div id="chat-empty" class="flex-1 flex items-center justify-center text-gray-400">
                <div class="text-center">
                    <svg class="w-20 h-20 mx-auto mb-4 text-gray-300" fill="currentColor" viewBox="0 0 24 24"><path d="M12 2C6.486 2 2 6.486 2 12c0 1.96.585 3.799 1.598 5.351L2 22l4.793-1.561C8.292 21.42 10.097 22 12 22c5.514 0 10-4.486 10-10S17.514 2 12 2z"/></svg>
                    <p>Pilih conversation untuk mulai chat</p>
                </div>
            </div>

            <div id="chat-window" class="flex-1 flex flex-col hidden min-h-0">
                <div class="px-4 py-3 border-b border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 flex items-center justify-between shrink-0">
                    <div>
                        <div id="chat-title" class="font-semibold text-base"></div>
                        <div id="chat-subtitle" class="text-xs text-gray-500"></div>
                    </div>
                    <div class="flex gap-2">
                        <button id="btn-resolve" class="hidden px-3 py-1.5 bg-emerald-500 hover:bg-emerald-600 text-white rounded-lg text-sm font-medium">✓ Resolve</button>
                        <button id="btn-reopen"  class="hidden px-3 py-1.5 bg-amber-500 hover:bg-amber-600 text-white rounded-lg text-sm font-medium">↺ Buka Lagi</button>
                    </div>
                </div>

                <div id="messages" class="flex-1 min-h-0 overflow-y-auto p-4 space-y-2"></div>

                <div class="shrink-0 p-3 border-t border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800">
                    <div id="reply-bar" class="hidden mb-2 flex items-start gap-2 bg-gray-100 dark:bg-gray-900 border-l-4 border-green-500 rounded px-3 py-2">
                        <div class="flex-1 min-w-0">
                            <div id="reply-who" class="text-xs font-semibold text-green-600 dark:text-green-400"></div>
                            <div id="reply-snippet" class="text-xs text-gray-600 dark:text-gray-300 truncate"></div>
                        </div>
                        <button type="button" id="reply-clear" class="shrink-0 text-gray-400 hover:text-red-500 text-lg leading-none">×</button>
                    </div>
                    <div id="img-preview" class="hidden mb-2 relative inline-block">
                        <img id="img-preview-el" src="" alt="" class="max-h-32 rounded-lg border border-gray-300 dark:border-gray-600">
                        <button type="button" id="img-clear" class="absolute -top-2 -right-2 w-5 h-5 bg-red-500 text-white rounded-full text-xs leading-none">×</button>
                    </div>
                    <form id="send-form" class="flex items-end gap-2">
                        <input type="file" id="img-input" accept="image/*" class="hidden">
                        <button type="button" id="btn-attach" title="Lampirkan gambar"
                                class="shrink-0 px-3 py-2 text-gray-500 hover:text-green-600 rounded-lg text-lg">📎</button>
                        <textarea id="msg-input" rows="1" placeholder="Ketik pesan... (Enter kirim, Shift+Enter baris baru)"
                               class="flex-1 min-w-0 rounded-lg px-4 py-2 border border-gray-300 dark:border-gray-600 dark:bg-gray-900 text-sm resize-none max-h-32" autocomplete="off"></textarea>
                        <button type="submit" class="shrink-0 px-4 py-2 bg-green-500 hover:bg-green-600 text-white rounded-lg text-sm font-medium">Kirim</button>
                    </form>
                    <div id="send-error" class="text-xs text-red-500 mt-1 hidden"></div>
                </div>
            </div>
        </main>
    </div>
</div>

{{-- Lightbox preview gambar --}}
<div id="img-lightbox" class="hidden fixed inset-0 z-50 bg-black/80 flex items-center justify-center p-4" role="dialog" aria-modal="true">
    <button type="button" id="lightbox-close" class="absolute top-4 right-4 text-white text-3xl leading-none hover:text-gray-300" aria-label="Tutup">&times;</button>
    <img id="lightbox-img" src="" alt="Pratinjau gambar" class="max-w-full max-h-full rounded-lg shadow-2xl">
</div>

<script>
(function () {
    const CSRF = '{{ csrf_token() }}';
    const URL_LIST   = '{{ route('wachat.conversations') }}';
    const URL_MSGS   = (id) => '{{ url('chat-wa/conversation') }}/' + id + '/messages';
    const URL_SEND   = (id) => '{{ url('chat-wa/conversation') }}/' + id + '/send';
    const URL_RESOLVE = (id) => '{{ url('chat-wa/conversation') }}/' + id + '/resolve';
    const URL_REOPEN  = (id) => '{{ url('chat-wa/conversation') }}/' + id + '/reopen';
    const URL_CONV_DEL = (id) => '{{ url('chat-wa/conversation') }}/' + id;
    const URL_MSG_DEL  = (cid, mid) => '{{ url('chat-wa/conversation') }}/' + cid + '/message/' + mid;

    let currentConvId = null;
    let currentChatName = '';   // nama kontak yg sedang dibuka (utk label balasan)
    let currentStatus = null;   // status tiket yg sedang dibuka (open/closed)
    let statusFilter  = 'open'; // tab aktif
    let replyTo = null;         // { id, who, snippet } pesan yg sedang dibalas
    let lastMsgId = 0;
    let pollListTimer = null;
    let pollMsgTimer  = null;
    let lastTotalUnread = null; // total unread terakhir (deteksi pesan masuk baru → bunyi)
    let notifPrimed = false;    // AudioContext perlu 1x interaksi user

    // ── Suara notifikasi (WebAudio, tanpa file) ───────────────────────────────
    let audioCtx = null;
    function primeAudio() {
        if (notifPrimed) return;
        try { audioCtx = new (window.AudioContext || window.webkitAudioContext)(); notifPrimed = true; } catch (e) {}
    }
    document.addEventListener('click', primeAudio, { once: true });
    function beep() {
        if (!audioCtx) return;
        try {
            const now = audioCtx.currentTime;
            [880, 1175].forEach((freq, i) => {
                const o = audioCtx.createOscillator();
                const g = audioCtx.createGain();
                o.type = 'sine'; o.frequency.value = freq;
                o.connect(g); g.connect(audioCtx.destination);
                const t = now + i * 0.15;
                g.gain.setValueAtTime(0.0001, t);
                g.gain.exponentialRampToValueAtTime(0.25, t + 0.02);
                g.gain.exponentialRampToValueAtTime(0.0001, t + 0.14);
                o.start(t); o.stop(t + 0.15);
            });
        } catch (e) {}
    }

    function escapeHtml(s) {
        return String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    }

    function fmtTime(iso) {
        if (!iso) return '';
        const d = new Date(iso);
        return d.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' });
    }

    function fmtRelative(iso) {
        if (!iso) return '';
        const d = new Date(iso);
        const diff = (Date.now() - d.getTime()) / 1000;
        if (diff < 60) return 'baru saja';
        if (diff < 3600) return Math.floor(diff / 60) + ' mnt';
        if (diff < 86400) return d.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' });
        return d.toLocaleDateString('id-ID', { day: '2-digit', month: 'short' });
    }

    async function loadList() {
        if (document.visibilityState !== 'visible') return;
        const q = document.getElementById('search').value.trim();
        const params = new URLSearchParams({ status: statusFilter });
        if (q) params.set('q', q);
        try {
            const r = await fetch(URL_LIST + '?' + params.toString(), { headers: { 'Accept': 'application/json' } });
            const j = await r.json();
            const items = j.data || [];
            // Deteksi pesan masuk baru → bunyi notifikasi (jumlah unread naik).
            const totalUnread = items.reduce((s, c) => s + (parseInt(c.unread_count) || 0), 0);
            if (lastTotalUnread !== null && totalUnread > lastTotalUnread) beep();
            lastTotalUnread = totalUnread;
            renderList(items);
        } catch (e) {
            document.getElementById('conv-list').innerHTML = '<div class="p-4 text-sm text-red-500">Gagal memuat: ' + escapeHtml(e.message) + '</div>';
        }
    }

    function renderList(items) {
        const wrap = document.getElementById('conv-list');
        if (!items.length) {
            wrap.innerHTML = '<div class="p-6 text-center text-sm text-gray-400">Belum ada percakapan</div>';
            return;
        }
        wrap.innerHTML = items.map(c => `
            <div data-id="${c.id}" data-name="${escapeHtml(c.name)}" data-wa="${escapeHtml(c.wa_number)}" data-customer="${escapeHtml(c.customer_name || '')}" data-status="${escapeHtml(c.status)}"
                 class="conv-item relative cursor-pointer px-4 py-3 border-b border-gray-100 dark:border-gray-700 hover:bg-gray-50 dark:hover:bg-gray-700 ${currentConvId === c.id ? 'bg-green-50 dark:bg-green-900/40' : ''}">
                <div class="flex justify-between items-start mb-1">
                    <div class="font-medium text-sm flex items-center gap-1 min-w-0">
                        ${c.status === 'closed' ? '<span class="text-emerald-500 shrink-0" title="Resolve">✓</span>' : ''}<span class="truncate">${escapeHtml(c.name)}</span>
                    </div>
                    <div class="flex items-center gap-1 shrink-0">
                        <span class="text-xs text-gray-400">${fmtRelative(c.last_message_at)}</span>
                        <button class="conv-menu-btn p-1 rounded hover:bg-gray-200 dark:hover:bg-gray-600 text-gray-500" title="Opsi">⋮</button>
                    </div>
                </div>
                <div class="text-xs text-gray-500 truncate">
                    ${c.last_direction === 'out' ? '<span class="text-blue-500">↪</span> ' : ''}${escapeHtml(c.last_message || '(tidak ada pesan)')}
                </div>
                ${c.unread_count > 0 ? `<div class="mt-1"><span class="inline-block bg-green-500 text-white text-xs rounded-full px-2 py-0.5">${c.unread_count}</span></div>` : ''}
                <div class="conv-menu hidden absolute right-3 top-9 z-10 w-40 bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-600 rounded-lg shadow-lg text-sm overflow-hidden">
                    <button class="menu-toggle-resolve block w-full text-left px-3 py-2 hover:bg-gray-100 dark:hover:bg-gray-700">${c.status === 'closed' ? '↺ Buka lagi' : '✓ Tandai solve'}</button>
                    <button class="menu-delete-conv block w-full text-left px-3 py-2 text-red-600 hover:bg-red-50 dark:hover:bg-red-900/30">🗑 Hapus pesan</button>
                </div>
            </div>
        `).join('');

        wrap.querySelectorAll('.conv-item').forEach(el => {
            const id = parseInt(el.dataset.id);
            const menu = el.querySelector('.conv-menu');

            el.addEventListener('click', () => openConversation(id, el.dataset.name, el.dataset.wa, el.dataset.customer, el.dataset.status));

            el.querySelector('.conv-menu-btn').addEventListener('click', (e) => {
                e.stopPropagation();
                closeAllConvMenus(menu);
                menu.classList.toggle('hidden');
            });
            el.querySelector('.menu-toggle-resolve').addEventListener('click', async (e) => {
                e.stopPropagation();
                menu.classList.add('hidden');
                await toggleResolveConv(id, el.dataset.status === 'closed');
            });
            el.querySelector('.menu-delete-conv').addEventListener('click', async (e) => {
                e.stopPropagation();
                menu.classList.add('hidden');
                if (!confirm('Hapus seluruh percakapan ini? Semua pesan & gambar ikut terhapus.')) return;
                await deleteConversation(id);
            });
        });
    }

    function closeAllConvMenus(except) {
        document.querySelectorAll('.conv-menu').forEach(m => { if (m !== except) m.classList.add('hidden'); });
    }
    document.addEventListener('click', () => closeAllConvMenus(null));

    async function toggleResolveConv(id, isClosed) {
        try {
            const r = await fetch((isClosed ? URL_REOPEN : URL_RESOLVE)(id), {
                method: 'POST', headers: { 'X-CSRF-TOKEN': CSRF, 'Accept': 'application/json' },
            });
            const j = await r.json();
            if (j.success) { if (id === currentConvId) applyStatusButtons(j.status); loadList(); }
        } catch (e) { /* silent */ }
    }

    async function deleteConversation(id) {
        try {
            const r = await fetch(URL_CONV_DEL(id), {
                method: 'DELETE', headers: { 'X-CSRF-TOKEN': CSRF, 'Accept': 'application/json' },
            });
            const j = await r.json();
            if (j.success) {
                if (id === currentConvId) {
                    currentConvId = null;
                    if (pollMsgTimer) clearInterval(pollMsgTimer);
                    document.getElementById('chat-window').classList.add('hidden');
                    document.getElementById('chat-empty').classList.remove('hidden');
                }
                loadList();
            }
        } catch (e) { alert('Gagal menghapus percakapan'); }
    }

    function applyStatusButtons(status) {
        currentStatus = status;
        document.getElementById('btn-resolve').classList.toggle('hidden', status === 'closed');
        document.getElementById('btn-reopen').classList.toggle('hidden', status !== 'closed');
    }

    async function openConversation(id, name, wa, customer, status) {
        currentConvId = id;
        currentChatName = name;
        lastMsgId = 0;
        clearReply();
        applyStatusButtons(status);
        document.getElementById('chat-empty').classList.add('hidden');
        document.getElementById('chat-window').classList.remove('hidden');
        document.getElementById('chat-title').textContent = name;
        const subtitle = wa + (customer ? ' • ' + customer : '');
        document.getElementById('chat-subtitle').textContent = subtitle;
        document.getElementById('messages').innerHTML = '<div class="text-center text-gray-400 text-sm py-8">Memuat pesan...</div>';
        document.getElementById('msg-input').focus();

        await loadMessages(true);

        // Refresh pesan tiap 3 detik agar pesan masuk cepat tampil.
        if (pollMsgTimer) clearInterval(pollMsgTimer);
        pollMsgTimer = setInterval(() => loadMessages(false), 3000);
    }

    async function setResolved(resolved) {
        if (!currentConvId) return;
        try {
            const r = await fetch((resolved ? URL_RESOLVE : URL_REOPEN)(currentConvId), {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': CSRF, 'Accept': 'application/json' },
            });
            const j = await r.json();
            if (j.success) { applyStatusButtons(j.status); loadList(); }
        } catch (e) { /* silent */ }
    }
    document.getElementById('btn-resolve').addEventListener('click', () => setResolved(true));
    document.getElementById('btn-reopen').addEventListener('click', () => setResolved(false));

    // Tab filter status
    document.querySelectorAll('.status-tab').forEach(tab => {
        tab.addEventListener('click', () => {
            statusFilter = tab.dataset.status;
            document.querySelectorAll('.status-tab').forEach(t => {
                const on = t.dataset.status === statusFilter;
                t.classList.toggle('bg-green-500', on);
                t.classList.toggle('text-white', on);
                t.classList.toggle('bg-gray-100', !on);
                t.classList.toggle('dark:bg-gray-700', !on);
            });
            loadList();
        });
    });

    async function loadMessages(isInitial) {
        if (!currentConvId) return;
        if (!isInitial && document.visibilityState !== 'visible') return;
        try {
            const url = URL_MSGS(currentConvId) + (isInitial ? '' : '?after_id=' + lastMsgId);
            const r = await fetch(url, { headers: { 'Accept': 'application/json' } });
            const j = await r.json();
            const msgs = j.data || [];
            if (isInitial) document.getElementById('messages').innerHTML = '';
            msgs.forEach(appendMessage);
            // Bunyi bila ada pesan masuk baru saat room terbuka (delta polling).
            if (!isInitial && msgs.some(m => m.direction === 'in')) beep();
            if (msgs.length || isInitial) scrollChatToBottom();
        } catch (e) {
            // silent — polling
        }
    }

    function msgSnippet(m) {
        if (m.type === 'image') return '📷 ' + (m.caption || m.content || 'Gambar');
        return (m.content || '').slice(0, 120);
    }

    function appendMessage(m) {
        if (m.id > lastMsgId) lastMsgId = m.id;
        const isOut = m.direction === 'out';
        // Kutipan pesan yang dibalas (bila ada).
        let quote = '';
        if (m.reply_to) {
            quote = `<div class="mb-1 border-l-4 ${isOut ? 'border-green-200' : 'border-green-500'} pl-2 py-0.5 text-xs opacity-80 ${isOut ? 'text-green-50' : 'text-gray-500 dark:text-gray-400'} truncate">
                        ${escapeHtml(m.reply_to.who || '')}: ${escapeHtml(m.reply_to.snippet || '')}
                     </div>`;
        }
        // Gambar: tampilkan inline; caption di bawahnya.
        let media = '';
        if (m.type === 'image' && m.media_url) {
            const cap = m.caption || m.content || '';
            media = `<img src="${escapeHtml(m.media_url)}" alt="gambar" data-lightbox="${escapeHtml(m.media_url)}"
                        class="chat-img rounded-lg max-w-full max-h-64 mb-1 cursor-pointer">` +
                    (cap ? `<div class="text-sm whitespace-pre-wrap break-words">${escapeHtml(cap)}</div>` : '');
        } else {
            media = `<div class="text-sm whitespace-pre-wrap break-words">${escapeHtml(m.content || '')}</div>`;
        }
        const wrap = document.createElement('div');
        wrap.className = `msg-row flex group ${isOut ? 'justify-end' : 'justify-start'}`;
        wrap.dataset.mid = m.id;
        wrap.innerHTML = `
            <div class="relative max-w-md msg-bubble ${isOut ? 'bg-green-500 text-white' : 'bg-white dark:bg-gray-800 dark:text-gray-100'} rounded-lg px-3 py-2 shadow-sm">
                <div class="absolute top-1 ${isOut ? 'left-1' : 'right-1'} opacity-0 group-hover:opacity-100 transition flex gap-1">
                    <button type="button" class="btn-reply text-xs bg-black/20 hover:bg-black/40 text-white rounded px-1.5 py-0.5" title="Balas">↩</button>
                    <button type="button" class="btn-del-msg text-xs bg-black/20 hover:bg-red-600 text-white rounded px-1.5 py-0.5" title="Hapus pesan">🗑</button>
                </div>
                ${quote}
                ${media}
                <div class="text-xs ${isOut ? 'text-green-100' : 'text-gray-400'} mt-1 flex items-center gap-1 justify-end">
                    ${fmtTime(m.sent_at)}
                    ${isOut ? renderStatusIcon(m.status) : ''}
                </div>
                ${m.error ? `<div class="text-xs text-red-300 mt-1">${escapeHtml(m.error)}</div>` : ''}
            </div>
        `;
        // Simpan data untuk fitur balas.
        wrap._msg = { id: m.id, who: isOut ? 'Anda' : (currentChatName || 'Pelanggan'), snippet: msgSnippet(m) };
        document.getElementById('messages').appendChild(wrap);
    }

    function renderStatusIcon(status) {
        const map = { queued: '⌛', sent: '✓', delivered: '✓✓', read: '<span class="text-blue-200">✓✓</span>', failed: '<span class="text-red-300">✗</span>' };
        return ' ' + (map[status] || '');
    }

    function scrollChatToBottom() {
        const w = document.getElementById('messages');
        w.scrollTop = w.scrollHeight;
    }

    // ── Lampiran gambar ──────────────────────────────────────────────────────
    let pendingImage = null;
    const imgInput   = document.getElementById('img-input');
    document.getElementById('btn-attach').addEventListener('click', () => imgInput.click());
    imgInput.addEventListener('change', () => {
        const f = imgInput.files[0];
        if (!f) return;
        pendingImage = f;
        document.getElementById('img-preview-el').src = URL.createObjectURL(f);
        document.getElementById('img-preview').classList.remove('hidden');
    });
    function clearImage() {
        pendingImage = null;
        imgInput.value = '';
        document.getElementById('img-preview').classList.add('hidden');
        document.getElementById('img-preview-el').src = '';
    }
    document.getElementById('img-clear').addEventListener('click', clearImage);

    // ── Balas pesan ──────────────────────────────────────────────────────────
    function startReply(msg) {
        replyTo = msg;
        document.getElementById('reply-who').textContent = msg.who || '';
        document.getElementById('reply-snippet').textContent = msg.snippet || '';
        document.getElementById('reply-bar').classList.remove('hidden');
        document.getElementById('msg-input').focus();
    }
    function clearReply() {
        replyTo = null;
        document.getElementById('reply-bar').classList.add('hidden');
    }
    document.getElementById('reply-clear').addEventListener('click', clearReply);

    // Auto-grow textarea
    const msgInput = document.getElementById('msg-input');
    function autoGrow() { msgInput.style.height = 'auto'; msgInput.style.height = Math.min(msgInput.scrollHeight, 128) + 'px'; }
    msgInput.addEventListener('input', autoGrow);

    // Enter = kirim; Shift+Enter = baris baru
    msgInput.addEventListener('keydown', (e) => {
        if (e.key === 'Enter' && !e.shiftKey) {
            e.preventDefault();
            if (sending) return; // sedang mengirim → jangan kirim lagi
            document.getElementById('send-form').requestSubmit();
        }
    });

    let sending = false; // guard anti double-submit (Enter cepat / klik ganda saat upload)
    const sendBtn = document.querySelector('#send-form button[type="submit"]');
    document.getElementById('send-form').addEventListener('submit', async (e) => {
        e.preventDefault();
        if (sending) return;               // request sebelumnya belum selesai → abaikan
        if (!currentConvId) return;
        const text = msgInput.value.trim();
        if (!text && !pendingImage) return;
        const err = document.getElementById('send-error');
        err.classList.add('hidden');

        // Kunci input + tombol selama proses (kompres+upload gambar bisa lama).
        sending = true;
        msgInput.disabled = true;
        if (sendBtn) { sendBtn.disabled = true; sendBtn.classList.add('opacity-50', 'cursor-not-allowed'); }

        // Ambil snapshot payload, lalu kosongkan UI SEGERA supaya submit kedua tak
        // membawa data yang sama (mencegah pesan/gambar dobel).
        const sendText  = text;
        const sendImage = pendingImage;
        const sendReply = replyTo;
        msgInput.value = '';
        autoGrow();
        clearImage();
        clearReply();

        try {
            const fd = new FormData();
            if (sendText) fd.append('text', sendText);
            if (sendImage) fd.append('image', sendImage);
            if (sendReply) {
                fd.append('reply_to_id', sendReply.id);
                fd.append('reply_to_who', sendReply.who);
                fd.append('reply_to_snippet', sendReply.snippet);
            }

            const r = await fetch(URL_SEND(currentConvId), {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': CSRF, 'Accept': 'application/json' },
                body: fd,
            });
            const j = await r.json();
            if (!r.ok || !j.success) throw new Error(j.message || 'Gagal kirim');
            appendMessage(j.data);
            scrollChatToBottom();
            loadList();
        } catch (e) {
            err.textContent = e.message;
            err.classList.remove('hidden');
            // Gagal → kembalikan teks agar bisa dikirim ulang.
            msgInput.value = sendText;
            autoGrow();
        } finally {
            sending = false;
            msgInput.disabled = false;
            if (sendBtn) { sendBtn.disabled = false; sendBtn.classList.remove('opacity-50', 'cursor-not-allowed'); }
            msgInput.focus();
        }
    });

    // ── Lightbox: klik gambar di chat → buka preview di dalam room ────────────
    const lightbox = document.getElementById('img-lightbox');
    function openLightbox(src) {
        document.getElementById('lightbox-img').src = src;
        lightbox.classList.remove('hidden');
    }
    function closeLightbox() {
        lightbox.classList.add('hidden');
        document.getElementById('lightbox-img').src = '';
    }
    document.getElementById('messages').addEventListener('click', async (e) => {
        // Tombol balas
        const rbtn = e.target.closest('.btn-reply');
        if (rbtn) {
            const row = rbtn.closest('.msg-row');
            if (row && row._msg) startReply(row._msg);
            return;
        }
        // Tombol hapus pesan
        const dbtn = e.target.closest('.btn-del-msg');
        if (dbtn) {
            const row = dbtn.closest('.msg-row');
            const mid = row?.dataset.mid;
            if (!mid) return;
            if (!confirm('Hapus pesan ini?')) return;
            try {
                const r = await fetch(URL_MSG_DEL(currentConvId, mid), {
                    method: 'DELETE', headers: { 'X-CSRF-TOKEN': CSRF, 'Accept': 'application/json' },
                });
                const j = await r.json();
                if (j.success) { row.remove(); loadList(); }
                else alert(j.message || 'Gagal menghapus pesan');
            } catch (err) { alert('Gagal menghapus pesan'); }
            return;
        }
        // Klik gambar → lightbox
        const img = e.target.closest('img.chat-img');
        if (img) openLightbox(img.dataset.lightbox || img.src);
    });
    document.getElementById('lightbox-close').addEventListener('click', closeLightbox);
    lightbox.addEventListener('click', (e) => { if (e.target === lightbox) closeLightbox(); });
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && !lightbox.classList.contains('hidden')) closeLightbox(); });

    document.getElementById('search').addEventListener('input', () => {
        clearTimeout(window.__searchTo);
        window.__searchTo = setTimeout(loadList, 300);
    });

    // Initial load + polling list tiap 5 detik
    loadList();
    pollListTimer = setInterval(loadList, 5000);
})();
</script>
@endsection
