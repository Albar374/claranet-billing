{{-- ═══════════════════════════════════════════════════════════════════════
     Notifikasi request pemasangan baru → modal pop-up di portal admin.
     Polling ringan ke installation-requests.latest-notif; bila ada request
     PENDING dgn id lebih baru dari yang terakhir dilihat → tampilkan modal
     dengan tombol "Lihat Detail" & "Tutup". Hanya untuk admin yang punya akses
     halaman Request Pemasangan (endpoint permission-gated; 403 → diabaikan).
     ═══════════════════════════════════════════════════════════════════════ --}}
<div id="ir-notif-modal" class="hidden fixed inset-0 z-[2147483600] flex items-center justify-center p-4" style="background:rgba(0,0,0,.5)">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-md overflow-hidden">
        <div class="flex items-center gap-3 px-5 py-4 bg-blue-600 text-white">
            <div class="w-10 h-10 rounded-full bg-white/20 flex items-center justify-center flex-shrink-0">
                <i class="fas fa-file-signature"></i>
            </div>
            <div class="min-w-0">
                <h3 class="font-semibold text-sm">Request Pemasangan Baru</h3>
                <p class="text-[11px] text-blue-100" id="ir-notif-count"></p>
            </div>
        </div>
        <div class="px-5 py-4 space-y-2">
            <div class="flex items-start gap-2">
                <i class="fas fa-user text-gray-400 w-4 mt-0.5"></i>
                <p class="text-sm font-semibold text-gray-800" id="ir-notif-name">—</p>
            </div>
            <div class="flex items-start gap-2" id="ir-notif-wa-row">
                <i class="fab fa-whatsapp text-green-500 w-4 mt-0.5"></i>
                <p class="text-sm text-gray-600" id="ir-notif-wa">—</p>
            </div>
            <div class="flex items-start gap-2">
                <i class="fas fa-location-dot text-gray-400 w-4 mt-0.5"></i>
                <p class="text-sm text-gray-600" id="ir-notif-address">—</p>
            </div>
            <p class="text-[11px] text-gray-400 pt-1"><i class="fas fa-clock mr-1"></i><span id="ir-notif-time"></span></p>
        </div>
        <div class="flex gap-2 px-5 py-4 border-t border-gray-100">
            <button type="button" onclick="irNotifClose()"
                    class="flex-1 px-4 py-2 border border-gray-300 rounded-lg text-sm font-medium text-gray-600 hover:bg-gray-50">Tutup</button>
            <a href="#" id="ir-notif-detail"
               class="flex-1 text-center bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-lg text-sm font-medium">
                <i class="fas fa-eye mr-1"></i> Lihat Detail
            </a>
        </div>
    </div>
</div>

<script>
(function () {
    'use strict';
    const API = "{{ route('installation-requests.latest-notif') }}";
    const KEY = 'ir_notif_last_id_v1';
    const POLL = 30000; // 30 detik

    let lastSeen = parseInt(localStorage.getItem(KEY) || '0', 10) || 0;
    let initialized = lastSeen > 0;

    function show(data) {
        document.getElementById('ir-notif-name').textContent    = data.name || '—';
        document.getElementById('ir-notif-address').textContent = data.address || '—';
        document.getElementById('ir-notif-time').textContent    = data.created_human || '';
        const waRow = document.getElementById('ir-notif-wa-row');
        if (data.whatsapp) { document.getElementById('ir-notif-wa').textContent = data.whatsapp; waRow.classList.remove('hidden'); }
        else waRow.classList.add('hidden');
        const cnt = document.getElementById('ir-notif-count');
        cnt.textContent = (data.pending_count > 1) ? (data.pending_count + ' request menunggu diproses') : 'Baru masuk';
        document.getElementById('ir-notif-detail').href = data.url || '#';
        document.getElementById('ir-notif-modal').classList.remove('hidden');
        // Suara notifikasi bila tersedia (fungsi global dari sistem notif staff).
        try { if (typeof window.playNotifSound === 'function') window.playNotifSound(); } catch (e) {}
    }
    window.irNotifClose = function () {
        document.getElementById('ir-notif-modal').classList.add('hidden');
    };

    async function poll() {
        try {
            const res = await fetch(API, { headers: { 'Accept': 'application/json' } });
            if (!res.ok) return; // 403/error → diamkan
            const data = await res.json();
            if (!data || !data.id) return;
            if (!initialized) {
                // Kunjungan pertama → set baseline, jangan munculkan modal utk request lama.
                lastSeen = data.id; initialized = true;
                localStorage.setItem(KEY, String(lastSeen));
                return;
            }
            if (data.id > lastSeen) {
                lastSeen = data.id;
                localStorage.setItem(KEY, String(lastSeen));
                // Jangan tumpuk modal bila sudah terbuka.
                if (document.getElementById('ir-notif-modal').classList.contains('hidden')) show(data);
            }
        } catch (e) { /* offline / error → abaikan */ }
    }

    poll();
    setInterval(poll, POLL);
})();
</script>
