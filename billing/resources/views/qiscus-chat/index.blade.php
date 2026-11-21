@extends('layouts.app')

@section('title', 'Chat WhatsApp')

@section('content')
{{--
    Tinggi chat container dihitung supaya FIT viewport — bukan halaman.
    Pakai negative margin untuk cancel padding <main> di layout (p-3/sm:p-5/lg:p-6).
    Tinggi pakai 100dvh - 4rem (header layout) - 4rem (mobile bottom nav). dvh = dynamic viewport,
    auto-adjust saat mobile address bar muncul/hilang.
    min-h-0 di flex children = penting untuk overflow-y-auto bekerja di dalam flex.
--}}
<div class="-mx-3 sm:-mx-5 lg:-mx-6 -my-3 sm:-my-5 lg:-my-6 flex flex-col bg-white dark:bg-gray-900"
     style="height: calc(100dvh - 4rem);">

    <div class="px-4 py-3 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between bg-white dark:bg-gray-800 flex-shrink-0">
        <h1 class="text-lg font-bold flex items-center gap-2">
            <svg class="w-6 h-6 text-green-500" fill="currentColor" viewBox="0 0 24 24"><path d="M.057 24l1.687-6.163c-1.041-1.804-1.588-3.849-1.587-5.946.003-6.556 5.338-11.891 11.893-11.891 3.181.001 6.167 1.24 8.413 3.488 2.245 2.248 3.481 5.236 3.48 8.414-.003 6.557-5.338 11.892-11.893 11.892-1.99-.001-3.951-.5-5.688-1.448l-6.305 1.654zm6.597-3.807c1.676.995 3.276 1.591 5.392 1.592 5.448 0 9.886-4.434 9.889-9.885.002-5.462-4.415-9.89-9.881-9.892-5.452 0-9.887 4.434-9.889 9.884-.001 2.225.651 3.891 1.746 5.634l-.999 3.648 3.742-.981z"/></svg>
            Chat WhatsApp <span class="text-xs font-normal text-gray-500">via Qiscus Omnichannel</span>
        </h1>
        @if(!$configured)
            <span class="text-sm text-red-500">⚠ Qiscus belum dikonfigurasi. <a href="{{ route('qiscus.index') }}" class="underline">Konfigurasi</a></span>
        @endif
    </div>

    <div class="flex-1 flex overflow-hidden min-h-0">
        {{-- Left: Room list — scroll INDEPENDEN --}}
        <aside class="w-80 border-r border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 flex flex-col flex-shrink-0 min-h-0">
            <div class="p-3 border-b border-gray-200 dark:border-gray-700 flex-shrink-0">
                <input type="text" id="search" placeholder="Cari nama/nomor..."
                       class="w-full rounded px-3 py-2 border border-gray-300 dark:border-gray-600 dark:bg-gray-900 text-sm">
            </div>
            <div id="room-error" class="hidden px-3 py-2 text-xs text-red-600 dark:text-red-300 bg-red-50 dark:bg-red-900/30 border-b border-red-200 dark:border-red-700 flex-shrink-0"></div>
            <div id="room-list" class="flex-1 overflow-y-auto overscroll-contain min-h-0">
                <div class="p-6 text-center text-sm text-gray-400">Memuat...</div>
            </div>
        </aside>

        {{-- Right: Chat window — scroll INDEPENDEN --}}
        <main class="flex-1 flex flex-col bg-gray-50 dark:bg-gray-900 min-h-0">
            <div id="chat-empty" class="flex-1 flex items-center justify-center text-gray-400">
                <div class="text-center">
                    <svg class="w-20 h-20 mx-auto mb-4 text-gray-300" fill="currentColor" viewBox="0 0 24 24"><path d="M12 2C6.486 2 2 6.486 2 12c0 1.96.585 3.799 1.598 5.351L2 22l4.793-1.561C8.292 21.42 10.097 22 12 22c5.514 0 10-4.486 10-10S17.514 2 12 2z"/></svg>
                    <p>Pilih percakapan untuk mulai chat</p>
                </div>
            </div>

            <div id="chat-window" class="flex-1 flex flex-col hidden min-h-0">
                <div class="px-4 py-3 border-b border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 flex-shrink-0 flex items-center justify-between gap-3">
                    <div class="min-w-0">
                        <div id="chat-title" class="font-semibold text-base truncate"></div>
                        <div id="chat-subtitle" class="text-xs text-gray-500 truncate"></div>
                    </div>
                    <button type="button" id="btn-close-room"
                            class="flex-shrink-0 inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md text-sm bg-gray-100 hover:bg-gray-200 dark:bg-gray-700 dark:hover:bg-gray-600 dark:text-gray-200"
                            title="Tutup percakapan">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        Keluar
                    </button>
                </div>

                <div id="messages" class="flex-1 overflow-y-auto overscroll-contain p-4 space-y-2 min-h-0"></div>

                <div class="p-3 border-t border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 flex-shrink-0">
                    <form id="send-form" class="flex gap-2">
                        <input type="text" id="msg-input" placeholder="Ketik pesan..."
                               class="flex-1 rounded-lg px-4 py-2 border border-gray-300 dark:border-gray-600 dark:bg-gray-900 text-sm" autocomplete="off">
                        <button type="submit" class="px-4 py-2 bg-green-500 hover:bg-green-600 text-white rounded-lg text-sm font-medium">Kirim</button>
                    </form>
                    <div id="send-error" class="text-xs text-red-500 mt-1 hidden"></div>
                </div>
            </div>
        </main>
    </div>
</div>

<script>
(function () {
    const CSRF      = '{{ csrf_token() }}';
    const URL_ROOMS = '{{ route('qiscus.chat.rooms') }}';
    const URL_MSGS  = '{{ route('qiscus.chat.messages') }}';
    const URL_SEND  = '{{ route('qiscus.chat.send') }}';

    // ── Polling config (Qiscus rate limit ketat, jadi interval longgar) ──
    const POLL_ROOMS_MS = 30000;  // 30 detik (rooms refresh)
    const POLL_MSGS_MS  = 10000;  // 10 detik (chat window aktif)

    let currentRoomId = null;
    let currentPhone  = '';       // nomor WA tujuan saat send
    let lastMsgId     = 0;
    let pollListTimer = null;
    let pollMsgTimer  = null;
    let loadingRooms  = false;    // guard: cegah request paralel kalau yg sebelumnya belum balik
    let loadingMsgs   = false;

    const $ = (id) => document.getElementById(id);
    const escapeHtml = (s) => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));

    function fmtTime(iso) {
        if (!iso) return '';
        const d = new Date(iso);
        if (isNaN(d.getTime())) return '';
        return d.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' });
    }

    function fmtRelative(iso) {
        if (!iso) return '';
        const d = new Date(iso);
        if (isNaN(d.getTime())) return '';
        const diff = (Date.now() - d.getTime()) / 1000;
        if (diff < 60) return 'baru saja';
        if (diff < 3600) return Math.floor(diff / 60) + ' mnt';
        if (diff < 86400) return d.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' });
        return d.toLocaleDateString('id-ID', { day: '2-digit', month: 'short' });
    }

    async function loadRooms() {
        if (loadingRooms) return;    // skip kalau request sebelumnya masih jalan
        loadingRooms = true;
        const q = $('search').value.trim();
        const errEl = $('room-error');
        try {
            const r = await fetch(URL_ROOMS + (q ? '?q=' + encodeURIComponent(q) : ''), { headers: { 'Accept': 'application/json' } });
            const j = await r.json();
            if (j.error) {
                errEl.textContent = j.error;
                errEl.classList.remove('hidden');
            } else {
                errEl.classList.add('hidden');
            }
            renderRoomList(j.data || []);
        } catch (e) {
            errEl.textContent = 'Gagal load: ' + e.message;
            errEl.classList.remove('hidden');
        } finally {
            loadingRooms = false;
        }
    }

    function renderRoomList(items) {
        const wrap = $('room-list');
        if (!items.length) {
            wrap.innerHTML = '<div class="p-6 text-center text-sm text-gray-400">Belum ada percakapan</div>';
            return;
        }
        wrap.innerHTML = items.map(c => {
            const preview = (c.last_message || '(belum ada pesan)').trim();
            const previewShort = preview.length > 60 ? preview.slice(0, 60) + '…' : preview;
            const subtitle = [c.wa_number, c.channel].filter(Boolean).join(' • ');

            return `
            <div data-id="${escapeHtml(c.room_id)}"
                 data-name="${escapeHtml(c.name)}"
                 data-wa="${escapeHtml(c.wa_number || '')}"
                 data-channel="${escapeHtml(c.channel || '')}"
                 class="room-item cursor-pointer px-4 py-3 border-b border-gray-100 dark:border-gray-700 hover:bg-gray-50 dark:hover:bg-gray-700 ${currentRoomId === c.room_id ? 'bg-green-50 dark:bg-green-900/40 border-l-4 border-l-green-500' : ''}">
                <div class="flex justify-between items-start gap-2 mb-1">
                    <div class="font-medium text-sm truncate flex-1">${escapeHtml(c.name)}</div>
                    <div class="text-xs text-gray-400 flex-shrink-0">${fmtRelative(c.last_message_at)}</div>
                </div>
                <div class="text-xs text-gray-600 dark:text-gray-300 truncate mb-1" title="${escapeHtml(preview)}">
                    ${escapeHtml(previewShort)}
                </div>
                <div class="flex justify-between items-center">
                    <span class="text-[10px] text-gray-400 truncate flex-1">${escapeHtml(subtitle || '-')}</span>
                    ${c.unread_count > 0 ? `<span class="flex-shrink-0 inline-block bg-green-500 text-white text-xs rounded-full px-2 py-0.5 min-w-[20px] text-center">${c.unread_count}</span>` : ''}
                </div>
            </div>
        `;
        }).join('');

        wrap.querySelectorAll('.room-item').forEach(el => {
            el.addEventListener('click', () => openRoom(el.dataset.id, el.dataset.name, el.dataset.wa, el.dataset.channel));
        });
    }

    function closeRoom() {
        currentRoomId = null;
        lastMsgId = 0;
        stopMsgPolling();
        $('chat-window').classList.add('hidden');
        $('chat-empty').classList.remove('hidden');
        // Hilangkan highlight active di list
        document.querySelectorAll('.room-item').forEach(el => {
            el.classList.remove('bg-green-50', 'dark:bg-green-900/40', 'border-l-4', 'border-l-green-500');
        });
    }

    async function openRoom(id, name, wa, channel) {
        if (!id || id.trim() === '') {
            alert('Room ID tidak valid (kosong dari Qiscus response).');
            return;
        }
        currentRoomId = id;
        currentPhone  = wa || '';   // simpan phone untuk send
        lastMsgId = 0;
        $('chat-empty').classList.add('hidden');
        $('chat-window').classList.remove('hidden');
        $('chat-title').textContent = name || id;
        const subtitle = [wa, channel].filter(Boolean).join(' • ');
        $('chat-subtitle').textContent = subtitle;
        $('messages').innerHTML = '<div class="text-center text-gray-400 text-sm py-8">Memuat pesan...</div>';
        $('msg-input').focus();

        await loadMessages(true);

        startMsgPolling();
    }

    function startMsgPolling() {
        stopMsgPolling();
        pollMsgTimer = setInterval(() => loadMessages(false), POLL_MSGS_MS);
    }
    function stopMsgPolling() {
        if (pollMsgTimer) { clearInterval(pollMsgTimer); pollMsgTimer = null; }
    }
    function startRoomPolling() {
        stopRoomPolling();
        pollListTimer = setInterval(loadRooms, POLL_ROOMS_MS);
    }
    function stopRoomPolling() {
        if (pollListTimer) { clearInterval(pollListTimer); pollListTimer = null; }
    }

    async function loadMessages(isInitial) {
        if (!currentRoomId) return;
        if (loadingMsgs && !isInitial) return;   // skip polling kalau yg sebelumnya masih jalan
        loadingMsgs = true;
        try {
            // Pakai URLSearchParams agar encoding aman utk room_id apapun
            const params = new URLSearchParams({ room: currentRoomId });
            if (!isInitial && lastMsgId > 0) params.set('after_id', String(lastMsgId));
            const url = URL_MSGS + '?' + params.toString();

            const r = await fetch(url, { headers: { 'Accept': 'application/json' } });

            // Tampilkan info HTTP yang lebih jelas — terutama saat 404
            if (!r.ok) {
                if (isInitial) {
                    $('messages').innerHTML = `<div class="text-center text-sm py-8">
                        <div class="text-red-500 font-medium">HTTP ${r.status} ${escapeHtml(r.statusText || '')}</div>
                        <div class="text-xs text-gray-400 mt-2 break-all">${escapeHtml(url)}</div>
                        <div class="text-xs text-gray-500 mt-2">Room ID: <code>${escapeHtml(currentRoomId)}</code></div>
                    </div>`;
                }
                return;
            }

            const j = await r.json();
            if (j.error && isInitial) {
                $('messages').innerHTML = '<div class="text-center text-red-500 text-sm py-8">' + escapeHtml(j.error) + '</div>';
                return;
            }
            const msgs = j.data || [];
            if (isInitial) {
                $('messages').innerHTML = msgs.length
                    ? ''
                    : '<div class="text-center text-gray-400 text-sm py-8">Belum ada pesan di percakapan ini</div>';
            }
            msgs.forEach(appendMessage);
            if (msgs.length || isInitial) scrollChatToBottom();
        } catch (e) {
            if (isInitial) {
                $('messages').innerHTML = '<div class="text-center text-red-500 text-sm py-8">Error: ' + escapeHtml(e.message) + '</div>';
            }
        } finally {
            loadingMsgs = false;
        }
    }

    function appendMessage(m) {
        if (m.id > lastMsgId) lastMsgId = m.id;
        const isOut = m.direction === 'out';
        const sender = isOut ? '' : `<div class="text-xs font-medium text-gray-500 mb-1">${escapeHtml(m.sender || '')}</div>`;
        const bubble = `
            <div class="flex ${isOut ? 'justify-end' : 'justify-start'}">
                <div class="max-w-md ${isOut ? 'bg-green-500 text-white' : 'bg-white dark:bg-gray-800 dark:text-gray-100'} rounded-lg px-3 py-2 shadow-sm">
                    ${sender}
                    <div class="text-sm whitespace-pre-wrap break-words">${escapeHtml(m.content || '')}</div>
                    <div class="text-xs ${isOut ? 'text-green-100' : 'text-gray-400'} mt-1 text-right">
                        ${fmtTime(m.sent_at)}
                    </div>
                </div>
            </div>
        `;
        $('messages').insertAdjacentHTML('beforeend', bubble);
    }

    function scrollChatToBottom() {
        const w = $('messages');
        w.scrollTop = w.scrollHeight;
    }

    // ── EVENT DELEGATION (lebih robust dari direct listener) ──
    // Cegah masalah timing: handler attached ke document, bukan element specific.
    // Bekerja walau ada re-render dynamic.

    // Submit form kirim pesan
    document.addEventListener('submit', async (e) => {
        if (!(e.target && e.target.id === 'send-form')) return;
        e.preventDefault();
        if (!currentRoomId) return;

        const input = $('msg-input');
        const text  = input.value.trim();
        if (!text) return;

        const err = $('send-error');
        err.classList.add('hidden');
        input.disabled = true;

        if (!currentPhone) {
            err.textContent = 'Nomor WhatsApp tujuan tidak diketahui (last_comment_sender kosong). Tidak bisa kirim.';
            err.classList.remove('hidden');
            input.disabled = false;
            return;
        }

        try {
            const r = await fetch(URL_SEND, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF, 'Accept': 'application/json' },
                body: JSON.stringify({ room: currentRoomId, phone: currentPhone, text }),
            });
            // Coba parse JSON; kalau 404 HTML, akan throw — tangkap dan tampilkan error jelas
            let j;
            try { j = await r.json(); } catch (_) { j = {}; }
            if (!r.ok || !j.success) {
                throw new Error(j.message || ('HTTP ' + r.status + ' ' + (r.statusText || '')));
            }
            input.value = '';
            appendMessage(j.data);
            scrollChatToBottom();
            loadRooms();
        } catch (err2) {
            err.textContent = err2.message;
            err.classList.remove('hidden');
        } finally {
            input.disabled = false;
            input.focus();
        }
    });

    // Input search — debounce 300ms
    document.addEventListener('input', (e) => {
        if (!(e.target && e.target.id === 'search')) return;
        clearTimeout(window.__searchTo);
        window.__searchTo = setTimeout(loadRooms, 300);
    });

    // Klik tombol keluar room
    document.addEventListener('click', (e) => {
        const btn = e.target.closest && e.target.closest('#btn-close-room');
        if (btn) {
            e.preventDefault();
            closeRoom();
        }
    });

    // ESC keyboard untuk keluar room
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && currentRoomId) closeRoom();
    });

    // Initial load + polling list
    loadRooms();
    startRoomPolling();

    // Pause polling saat tab tidak aktif (hemat resource & bantu hindari rate-limit).
    // Resume + immediate refresh saat tab aktif lagi.
    document.addEventListener('visibilitychange', () => {
        if (document.hidden) {
            stopRoomPolling();
            stopMsgPolling();
        } else {
            loadRooms();
            startRoomPolling();
            if (currentRoomId) {
                loadMessages(false);
                startMsgPolling();
            }
        }
    });
})();
</script>
@endsection
