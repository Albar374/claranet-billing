{{-- Notification Bell — partial reusable di semua portal (admin, reseller, teknisi, gudang).
     Dependensi: Tailwind CSS, FontAwesome, CSRF meta tag.
     Routes:
       - GET  /staff-notif-api      → list notif user yang login
       - POST /staff-notif-read/{id}→ tandai dibaca
       - GET  /notifikasi            → halaman riwayat (route name `notifications.index`)
--}}
<div class="relative" id="np-notif-wrapper">
    <button onclick="npToggleNotif()" type="button"
            class="relative p-2 rounded-lg text-gray-500 hover:bg-gray-100 hover:text-blue-600 transition-colors"
            title="Notifikasi">
        <i class="fas fa-bell text-base"></i>
        {{-- Badge: kecil, disamping lonceng (bukan tepat di atas) --}}
        <span id="np-notif-badge"
              class="hidden absolute"
              style="top:2px;right:-2px;min-width:10px;height:10px;font-size:7px;line-height:10px;padding:0 2px;background:#ef4444;color:#fff;font-weight:700;border-radius:999px;border:1px solid #fff;text-align:center;white-space:nowrap">0</span>
    </button>
    <div id="np-notif-dropdown"
         class="hidden bg-white rounded-xl shadow-xl border border-gray-100 overflow-hidden"
         style="position:fixed;z-index:99999;width:min(1100px,calc(100vw - 24px))">
        <div class="flex items-center justify-between px-4 py-3 border-b border-gray-100" style="background:linear-gradient(90deg,#eff6ff 0%,#ffffff 100%)">
            <div class="flex items-center gap-2">
                <i class="fas fa-bell text-blue-500 text-sm"></i>
                <span class="text-sm font-semibold text-gray-800">Notifikasi</span>
                <span id="np-notif-count-pill" class="hidden text-white bg-red-500 px-1.5 py-0.5 rounded-full font-bold leading-none" style="font-size:10px">0</span>
            </div>
            <button onclick="npReadAll()" type="button" class="text-xs text-blue-600 hover:text-blue-700 hover:underline font-medium">
                <i class="fas fa-check-double mr-1"></i> Tandai semua
            </button>
        </div>
        <div id="np-notif-list" class="overflow-y-auto divide-y divide-gray-100" style="max-height:440px">
            <div class="px-4 py-8 text-center text-sm text-gray-400"><i class="fas fa-spinner fa-spin mr-1"></i> Memuat...</div>
        </div>
        @if(\Illuminate\Support\Facades\Route::has('notifications.index'))
        <a href="{{ route('notifications.index') }}" class="block px-4 py-3 text-xs font-medium text-blue-600 hover:bg-blue-50 text-center border-t border-gray-100">
            <i class="fas fa-clock-rotate-left mr-1"></i> Lihat Riwayat Notifikasi
        </a>
        @endif
    </div>
</div>

@once
@push('scripts')
<script>
(function() {
    const NOTIF_API      = '{{ route('staff.notif-api') }}';
    const NOTIF_READ     = '{{ url('staff-notif-read') }}';
    const NOTIF_READ_ALL = '{{ route('staff.notif-read-all') }}';
    const CSRF           = document.querySelector('meta[name="csrf-token"]')?.content ?? '';

    // Custom MP3 dari setting (kalau kosong → synth beep)
    const NOTIF_SOUND_URL = @json(setting('notif_sound') ? storage_url(setting('notif_sound')) : null);
    const NOTIF_ICON      = @json(storage_url(brand_favicon_path()));
    const SOUND_REMINDER_MS  = 5 * 60 * 1000; // 5 menit (suara)
    const TOAST_REMINDER_MS  = 60 * 1000;      // 60 detik (toast pojok kanan bawah)
    const SEEN_KEY           = 'np_first_seen_v1';

    let prevUnread      = null;
    let panelOpened     = false;      // apakah popup sudah pernah dibuka
    let lastToastTime   = Date.now(); // mulai hitung dari load page, toast pertama setelah 60s
    let lastUnreadCache = 0;
    let lastItemsCache  = [];
    let audioCtx        = null;
    let notifAudio      = null;

    if (NOTIF_SOUND_URL) {
        notifAudio = new Audio(NOTIF_SOUND_URL);
        notifAudio.preload = 'auto';
        notifAudio.volume = 0.7;
    }

    function playSound() {
        if (notifAudio) {
            try { notifAudio.currentTime = 0; notifAudio.play().catch(() => {}); return; } catch (e) {}
        }
        try {
            if (!audioCtx) audioCtx = new (window.AudioContext || window.webkitAudioContext)();
            const osc = audioCtx.createOscillator();
            const g = audioCtx.createGain();
            osc.connect(g); g.connect(audioCtx.destination);
            osc.type = 'sine'; osc.frequency.value = 780;
            g.gain.setValueAtTime(0.25, audioCtx.currentTime);
            g.gain.exponentialRampToValueAtTime(0.001, audioCtx.currentTime + 0.45);
            osc.start(audioCtx.currentTime); osc.stop(audioCtx.currentTime + 0.45);
        } catch (e) {}
    }
    window.playNotifSound = playSound;

    // ── Toast pojok kanan bawah ──
    function showReminderToast(unreadCount, firstItem) {
        const existing = document.getElementById('np-reminder-toast');
        if (existing) existing.remove();

        const toast = document.createElement('div');
        toast.id = 'np-reminder-toast';
        toast.style.cssText = 'position:fixed;bottom:24px;right:24px;z-index:999999;width:300px;max-width:calc(100vw - 48px);border-radius:14px;overflow:hidden;box-shadow:0 8px 32px rgba(0,0,0,0.18);border:1px solid #dbeafe;animation:npToastIn 0.35s ease;cursor:pointer';
        toast.innerHTML = `
            <style>@keyframes npToastIn{from{opacity:0;transform:translateY(16px)}to{opacity:1;transform:translateY(0)}}</style>
            <div style="background:#eff6ff;border-bottom:1px solid #bfdbfe;padding:10px 14px;display:flex;align-items:center;gap:8px">
                <i class="fas fa-bell" style="color:#3b82f6;font-size:13px"></i>
                <span style="font-size:13px;font-weight:700;color:#1e40af;flex:1">Notifikasi Belum Dibaca</span>
                <span style="background:#ef4444;color:#fff;font-size:10px;font-weight:700;border-radius:999px;padding:1px 7px">${unreadCount}</span>
                <button onclick="event.stopPropagation();document.getElementById('np-reminder-toast')?.remove()" style="background:none;border:none;cursor:pointer;color:#9ca3af;padding:0 2px;font-size:12px;line-height:1"><i class="fas fa-times"></i></button>
            </div>
            <div style="background:#fff;padding:10px 14px">
                <p style="font-size:13px;font-weight:600;color:#1f2937;margin:0;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">${escapeHtml(firstItem?.title || 'Ada notifikasi baru')}</p>
                <p style="font-size:11px;color:#6b7280;margin:3px 0 0">Klik untuk melihat notifikasi</p>
            </div>`;
        toast.onclick = () => {
            toast.remove();
            panelOpened = true;
            const dd = document.getElementById('np-notif-dropdown');
            if (dd) { dd.classList.remove('hidden'); fetchNotif(); }
        };
        document.body.appendChild(toast);
        setTimeout(() => { document.getElementById('np-reminder-toast')?.remove(); }, 8000);
    }

    function getSeenMap() { try { return JSON.parse(localStorage.getItem(SEEN_KEY) || '{}'); } catch { return {}; } }
    function saveSeenMap(m) { try { localStorage.setItem(SEEN_KEY, JSON.stringify(m)); } catch {} }

    function browserNotif(item) {
        if (!('Notification' in window) || Notification.permission !== 'granted') return;
        if (document.visibilityState === 'visible' && document.hasFocus()) return;
        try {
            const n = new Notification(item.title || 'Notifikasi Baru', {
                body: item.body || '',
                icon: NOTIF_ICON,
                tag:  'np-notif-' + item.id,
                silent: true,
            });
            if (item.url) n.onclick = () => { window.focus(); window.location.href = item.url; n.close(); };
            setTimeout(() => n.close(), 8000);
        } catch (e) {}
    }

    if ('Notification' in window && Notification.permission === 'default') {
        const askedKey = 'np_perm_asked_v1';
        if (!sessionStorage.getItem(askedKey)) {
            const ask = () => {
                sessionStorage.setItem(askedKey, '1');
                Notification.requestPermission().catch(() => {});
                document.removeEventListener('click', ask);
                document.removeEventListener('keydown', ask);
            };
            document.addEventListener('click', ask, { once: true });
            document.addEventListener('keydown', ask, { once: true });
        }
    }

    function relativeTime(iso) {
        const d = Math.floor((Date.now() - new Date(iso)) / 1000);
        if (d < 60)    return 'Baru saja';
        if (d < 3600)  return Math.floor(d / 60) + ' mnt lalu';
        if (d < 86400) return Math.floor(d / 3600) + ' jam lalu';
        return Math.floor(d / 86400) + ' hari lalu';
    }

    const escapeHtml = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));

    function typeIcon(type) {
        const map = {
            ticket_created:           '<i class="fas fa-ticket text-purple-500 text-xs"></i>',
            ticket_assigned:          '<i class="fas fa-user-check text-blue-500 text-xs"></i>',
            new_ticket:               '<i class="fas fa-ticket text-rose-500 text-xs"></i>',
            progress_added:           '<i class="fas fa-comment-dots text-orange-500 text-xs"></i>',
            reseller_ticket_progress: '<i class="fas fa-screwdriver-wrench text-amber-500 text-xs"></i>',
            reseller_ticket_resolved: '<i class="fas fa-circle-check text-emerald-500 text-xs"></i>',
            installation_request:     '<i class="fas fa-file-signature text-amber-500 text-xs"></i>',
            withdrawal_request:       '<i class="fas fa-money-bill-transfer text-emerald-500 text-xs"></i>',
            withdrawal_cancelled:     '<i class="fas fa-ban text-red-500 text-xs"></i>',
            withdrawal_approved:      '<i class="fas fa-check-circle text-emerald-500 text-xs"></i>',
            withdrawal_rejected:      '<i class="fas fa-times-circle text-red-500 text-xs"></i>',
            change_request:           '<i class="fas fa-pen-to-square text-violet-500 text-xs"></i>',
            change_request_approved:  '<i class="fas fa-check-circle text-emerald-500 text-xs"></i>',
            change_request_rejected:  '<i class="fas fa-times-circle text-red-500 text-xs"></i>',
            infra_request:            '<i class="fas fa-code-branch text-amber-500 text-xs"></i>',
            infra_request_approved:   '<i class="fas fa-check-circle text-emerald-500 text-xs"></i>',
            infra_request_rejected:   '<i class="fas fa-times-circle text-red-500 text-xs"></i>',
            item_request:             '<i class="fas fa-boxes-stacked text-indigo-500 text-xs"></i>',
            item_request_approved:    '<i class="fas fa-check-circle text-emerald-500 text-xs"></i>',
            item_request_rejected:    '<i class="fas fa-times-circle text-red-500 text-xs"></i>',
        };
        return '<div class="w-7 h-7 bg-gray-100 rounded-full flex items-center justify-center shrink-0">' + (map[type] ?? '<i class="fas fa-bell text-xs text-gray-400"></i>') + '</div>';
    }

    async function fetchNotif() {
        try {
            const res  = await fetch(NOTIF_API, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' });
            if (!res.ok) return;
            const data = await res.json();

            const badge = document.getElementById('np-notif-badge');
            const pill  = document.getElementById('np-notif-count-pill');
            const txt   = data.unread > 99 ? '99+' : String(data.unread);
            if (data.unread > 0) {
                badge.textContent = txt;
                badge.classList.remove('hidden');
                if (pill) { pill.textContent = txt; pill.classList.remove('hidden'); }
            } else {
                badge.classList.add('hidden');
                if (pill) pill.classList.add('hidden');
            }

            const unreadItems = (data.items || []).filter(i => !i.read_at);
            lastUnreadCache   = data.unread;
            lastItemsCache    = unreadItems;

            // ── Suara saat ada notif baru ──
            if (prevUnread !== null && data.unread > prevUnread) {
                playSound();
                unreadItems.slice(0, data.unread - prevUnread).forEach(browserNotif);
            }
            prevUnread = data.unread;

            // ── Suara reminder 5 menit (audio) ──
            const seenMap = getSeenMap();
            const now     = Date.now();
            const stillUnreadIds = unreadItems.map(i => String(i.id));
            Object.keys(seenMap).forEach(id => { if (!stillUnreadIds.includes(id)) delete seenMap[id]; });
            unreadItems.forEach(item => {
                const id = String(item.id);
                const firstSeen = seenMap[id]?.firstSeen || now;
                const lastBeep  = seenMap[id]?.lastBeep || firstSeen;
                if (!seenMap[id]) seenMap[id] = { firstSeen, lastBeep };
                if (now - lastBeep >= SOUND_REMINDER_MS) {
                    playSound();
                    seenMap[id].lastBeep = now;
                    browserNotif(item);
                }
            });
            saveSeenMap(seenMap);

            // ── Toast reminder 60 detik jika panel belum dibuka ──
            if (!panelOpened && data.unread > 0 && now - lastToastTime >= TOAST_REMINDER_MS) {
                lastToastTime = now;
                showReminderToast(data.unread, unreadItems[0]);
            }

            // ── Render dropdown ──
            const list = document.getElementById('np-notif-list');
            if (unreadItems.length === 0) {
                list.innerHTML = '<div class="px-4 py-10 text-center text-sm text-gray-400"><i class="fas fa-bell-slash text-3xl mb-2 block opacity-30"></i>Tidak ada notifikasi baru</div>';
                return;
            }
            list.innerHTML = unreadItems.map(item => {
                const url      = item.url || '#';
                const hasUrl   = url !== '#';
                const titleAttr = hasUrl ? 'Klik untuk buka detail' : 'Notifikasi (tidak ada link detail)';
                return `<a href="${escapeHtml(url)}" onclick="npMarkRead(${item.id}, event)"
                           title="${titleAttr}"
                           class="flex items-start gap-3 px-4 py-3 bg-white hover:bg-blue-50 transition-colors cursor-pointer group">
                    ${typeIcon(item.type)}
                    <div class="flex-1 min-w-0">
                        <p class="text-sm font-semibold text-gray-800 leading-snug group-hover:text-blue-700">${escapeHtml(item.title)}</p>
                        <p class="text-xs text-gray-600 mt-0.5 leading-relaxed" style="display:-webkit-box;-webkit-line-clamp:3;-webkit-box-orient:vertical;overflow:hidden">${escapeHtml(item.body)}</p>
                        <p class="text-gray-400 mt-1 flex items-center gap-2" style="font-size:10px">
                            <span><i class="far fa-clock mr-1"></i>${relativeTime(item.created_at)}</span>
                            ${hasUrl ? '<span class="text-blue-500 font-medium opacity-0 group-hover:opacity-100 transition-opacity"><i class="fas fa-arrow-right text-[9px] mr-0.5"></i> Buka detail</span>' : ''}
                        </p>
                    </div>
                    <span class="w-2 h-2 bg-blue-500 rounded-full shrink-0 mt-2" title="Belum dibaca"></span>
                </a>`;
            }).join('');
        } catch (e) {}
    }

    window.npMarkRead = function(id, e) {
        e.preventDefault();
        const el   = e.currentTarget;
        const href = el.getAttribute('href');

        // Bersihkan local seen map agar reminder tidak retrigger
        const m = getSeenMap();
        delete m[String(id)];
        saveSeenMap(m);

        // Fire-and-forget mark-as-read agar navigation snappy.
        // Pakai keepalive supaya request tetap selesai meski browser sudah navigate.
        try {
            fetch(`${NOTIF_READ}/${id}`, {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': CSRF },
                keepalive: true,
            }).catch(() => {});
        } catch {}

        if (href && href !== '#') {
            window.location.href = href;
        } else {
            // Tidak ada URL detail → refresh list saja
            fetchNotif();
        }
    };

    window.npReadAll = async function() {
        try { await fetch(NOTIF_READ_ALL, { method: 'POST', headers: { 'X-CSRF-TOKEN': CSRF } }); } catch {}
        localStorage.removeItem(SEEN_KEY);
        await fetchNotif();
    };

    window.npToggleNotif = function() {
        const dd  = document.getElementById('np-notif-dropdown');
        const btn = document.querySelector('#np-notif-wrapper button');
        if (!dd.classList.contains('hidden')) {
            dd.classList.add('hidden');
            return;
        }
        // Hitung posisi fixed berdasarkan posisi tombol lonceng
        const rect  = btn.getBoundingClientRect();
        const w     = Math.min(1100, window.innerWidth - 24);
        const left  = Math.max(12, rect.right - w);
        dd.style.top  = (rect.bottom + 8) + 'px';
        dd.style.left = left + 'px';
        dd.style.width = w + 'px';
        dd.classList.remove('hidden');
        panelOpened = true;
        document.getElementById('np-reminder-toast')?.remove();
        fetchNotif();
    };

    // Click outside to close
    document.addEventListener('click', function(e) {
        const wrap = document.getElementById('np-notif-wrapper');
        const dd   = document.getElementById('np-notif-dropdown');
        if (wrap && dd && !wrap.contains(e.target)) dd.classList.add('hidden');
    });

    fetchNotif();
    setInterval(fetchNotif, 30000);
})();
</script>
@endpush
@endonce
