{{-- Status sinkronisasi MikroTik realtime (polling).
     Render badge progress + auto-refresh tiap 3 detik selama status running/queued.
     Reuse di halaman admin: /customers (ISP) dan /kemitraan/pelanggan (reseller). --}}
<div id="mt-sync-status" class="hidden bg-white border border-blue-200 rounded-xl px-4 py-3 shadow-sm flex items-center gap-3">
    <div id="mt-sync-icon" class="w-9 h-9 rounded-full bg-blue-50 flex items-center justify-center shrink-0">
        <i id="mt-sync-icon-i" class="fas fa-rotate text-blue-500 fa-spin"></i>
    </div>
    <div class="flex-1 min-w-0">
        <div class="flex items-center gap-2">
            <p id="mt-sync-title" class="text-sm font-semibold text-gray-800">Sinkronisasi MikroTik berjalan...</p>
            <span id="mt-sync-pill" class="text-[10px] font-medium px-2 py-0.5 rounded-full bg-blue-100 text-blue-700">Antri</span>
        </div>
        <div class="mt-1 flex items-center gap-2 text-xs text-gray-500">
            <span id="mt-sync-scope" class="truncate"></span>
        </div>
        <div class="mt-1.5 h-1.5 bg-gray-100 rounded-full overflow-hidden">
            <div id="mt-sync-bar" class="h-full bg-blue-500 transition-all" style="width:0%"></div>
        </div>
        <div class="mt-1 flex items-center gap-3 text-[11px] flex-wrap">
            <span class="text-emerald-600"><i class="fas fa-check-circle"></i> <span id="mt-sync-synced">0</span> sukses</span>
            <button type="button" id="mt-sync-skipped-btn" onclick="mtSyncToggleReport('skipped')" class="text-gray-500 hover:text-amber-600 hover:underline">
                <i class="fas fa-forward"></i> <span id="mt-sync-skipped">0</span> dilewati
            </button>
            <button type="button" id="mt-sync-failed-btn" onclick="mtSyncToggleReport('failed')" class="text-rose-600 hover:underline">
                <i class="fas fa-circle-exclamation"></i> <span id="mt-sync-failed">0</span> gagal
            </button>
            <span class="text-gray-400 ml-auto"><span id="mt-sync-done">0</span>/<span id="mt-sync-total">0</span></span>
        </div>
        {{-- Detail list (toggle) --}}
        <div id="mt-sync-report" class="hidden mt-2 pt-2 border-t border-gray-100">
            <p id="mt-sync-report-title" class="text-[11px] font-semibold text-gray-600 mb-1"></p>
            <ul id="mt-sync-report-list" class="text-[11px] text-gray-600 space-y-0.5 max-h-40 overflow-y-auto pl-4 list-disc"></ul>
        </div>
    </div>
    <button type="button" id="mt-sync-close" onclick="mtSyncDismiss()"
            class="text-gray-300 hover:text-gray-600 p-1 shrink-0" title="Sembunyikan">
        <i class="fas fa-times"></i>
    </button>
</div>

@once
@push('scripts')
<script>
(function () {
    const STATUS_URL = @json(route('customers.sync-mikrotik.status'));
    const wrap   = document.getElementById('mt-sync-status');
    if (!wrap) return;
    const pill   = document.getElementById('mt-sync-pill');
    const title  = document.getElementById('mt-sync-title');
    const scope  = document.getElementById('mt-sync-scope');
    const bar    = document.getElementById('mt-sync-bar');
    const sSynced  = document.getElementById('mt-sync-synced');
    const sSkipped = document.getElementById('mt-sync-skipped');
    const sFailed  = document.getElementById('mt-sync-failed');
    const sTotal   = document.getElementById('mt-sync-total');
    const sDone    = document.getElementById('mt-sync-done');
    const iconI    = document.getElementById('mt-sync-icon-i');
    const iconWrap = document.getElementById('mt-sync-icon');

    let pollTimer = null;
    let lastStatus = null;
    let lastReport = { synced: [], skipped: [], failed: [] };
    let lastSig    = null;   // signature sync terkini (untuk cocokkan dismissal)
    const DISMISS_KEY = 'mtSyncDismissedSig';

    // Signature unik per hasil sync (terminal) → supaya dismissal bertahan walau reload.
    function sigOf(p) {
        return [p.status, p.scope || '', p.total || 0, p.synced || 0, p.skipped || 0, p.failed || 0].join('|');
    }

    // Tombol close: sembunyikan + ingat signature kalau sync sudah selesai/gagal,
    // supaya tidak muncul lagi saat halaman di-refresh.
    window.mtSyncDismiss = function () {
        wrap.classList.add('hidden');
        if (lastSig && (lastStatus === 'completed' || lastStatus === 'failed')) {
            try { localStorage.setItem(DISMISS_KEY, lastSig); } catch (e) {}
        }
        if (pollTimer) { clearInterval(pollTimer); pollTimer = null; }
    };

    // Toggle detail list (sukses / dilewati / gagal)
    window.mtSyncToggleReport = function (kind) {
        const reportEl = document.getElementById('mt-sync-report');
        const titleEl  = document.getElementById('mt-sync-report-title');
        const listEl   = document.getElementById('mt-sync-report-list');
        const items    = lastReport[kind] || [];
        const labels   = { synced: 'Berhasil di-sync', skipped: 'Pelanggan dilewati', failed: 'Pelanggan gagal' };

        if (!items.length) {
            reportEl.classList.add('hidden');
            return;
        }
        // Toggle: kalau sudah tampil dengan kind yang sama, sembunyikan
        if (!reportEl.classList.contains('hidden') && reportEl.dataset.kind === kind) {
            reportEl.classList.add('hidden');
            return;
        }
        reportEl.dataset.kind   = kind;
        titleEl.textContent     = `${labels[kind]} (${items.length})${items.length >= 50 ? ' — 50 pertama' : ''}:`;
        listEl.innerHTML        = items.map(t => `<li>${String(t).replace(/[<>&]/g, c => ({'<':'&lt;','>':'&gt;','&':'&amp;'}[c]))}</li>`).join('');
        reportEl.classList.remove('hidden');
    };

    function render(p) {
        if (!p || p.status === 'idle') {
            wrap.classList.add('hidden');
            return;
        }

        // Kalau sync sudah selesai/gagal dan user sudah menutupnya (signature cocok),
        // jangan tampilkan lagi.
        lastSig = sigOf(p);
        if (p.status === 'completed' || p.status === 'failed') {
            let dismissed = null;
            try { dismissed = localStorage.getItem(DISMISS_KEY); } catch (e) {}
            if (dismissed === lastSig) {
                wrap.classList.add('hidden');
                if (pollTimer) { clearInterval(pollTimer); pollTimer = null; }
                lastStatus = p.status;
                return;
            }
        }

        wrap.classList.remove('hidden');

        const total   = +p.total || 0;
        const synced  = +p.synced || 0;
        const skipped = +p.skipped || 0;
        const failed  = +p.failed || 0;
        const done    = synced + skipped + failed;
        const pct     = total > 0 ? Math.min(100, Math.round((done / total) * 100)) : 0;

        sSynced.textContent  = synced;
        sSkipped.textContent = skipped;
        sFailed.textContent  = failed;
        sTotal.textContent   = total;
        sDone.textContent    = done;
        scope.textContent    = p.scope || '';
        bar.style.width      = pct + '%';

        // Simpan report untuk toggle detail
        if (p.report) {
            lastReport = {
                synced:  Array.isArray(p.report.synced)  ? p.report.synced  : [],
                skipped: Array.isArray(p.report.skipped) ? p.report.skipped : [],
                failed:  Array.isArray(p.report.failed)  ? p.report.failed  : [],
            };
        }

        const states = {
            queued:    { label: 'Antri',    pill: 'bg-amber-100 text-amber-700',   bar: 'bg-amber-500', icon: 'fa-clock',          spin: true,  title: 'Menunggu queue worker...' },
            running:   { label: 'Berjalan', pill: 'bg-blue-100 text-blue-700',     bar: 'bg-blue-500',  icon: 'fa-rotate',         spin: true,  title: 'Sinkronisasi MikroTik berjalan...' },
            completed: { label: 'Selesai',  pill: 'bg-emerald-100 text-emerald-700', bar: 'bg-emerald-500', icon: 'fa-check-circle', spin: false, title: 'Sinkronisasi selesai' },
            failed:    { label: 'Gagal',    pill: 'bg-rose-100 text-rose-700',     bar: 'bg-rose-500',  icon: 'fa-circle-xmark',   spin: false, title: 'Sinkronisasi gagal' },
        };
        const st = states[p.status] || states.running;

        pill.className   = 'text-[10px] font-medium px-2 py-0.5 rounded-full ' + st.pill;
        pill.textContent = st.label;
        bar.className    = 'h-full transition-all ' + st.bar;
        title.textContent = st.title;
        iconI.className   = 'fas ' + st.icon + (st.spin ? ' fa-spin' : '') + ' ' + (
            p.status === 'completed' ? 'text-emerald-500' :
            p.status === 'failed'    ? 'text-rose-500'    :
            p.status === 'queued'    ? 'text-amber-500'   : 'text-blue-500'
        );
        iconWrap.className = 'w-9 h-9 rounded-full flex items-center justify-center shrink-0 ' + (
            p.status === 'completed' ? 'bg-emerald-50' :
            p.status === 'failed'    ? 'bg-rose-50'    :
            p.status === 'queued'    ? 'bg-amber-50'   : 'bg-blue-50'
        );

        // Berhenti polling kalau sudah selesai/gagal
        if (p.status === 'completed' || p.status === 'failed') {
            if (pollTimer) { clearInterval(pollTimer); pollTimer = null; }
            // Auto-hide setelah 30 detik (kecuali user manual close)
            if (lastStatus !== p.status) {
                setTimeout(() => wrap.classList.add('hidden'), 30000);
            }
        }
        lastStatus = p.status;
    }

    async function fetchStatus() {
        try {
            const r = await fetch(STATUS_URL, { headers: { 'Accept': 'application/json' }});
            if (!r.ok) return;
            render(await r.json());
        } catch (e) {}
    }

    function startPolling() {
        if (pollTimer) return;
        pollTimer = setInterval(fetchStatus, 3000);
    }

    // Initial fetch — jika ada sync berjalan saat halaman dibuka, langsung tampilkan
    fetchStatus().then(() => {
        if (lastStatus === 'queued' || lastStatus === 'running') startPolling();
    });

    // Saat form sync di-submit, mulai polling
    document.addEventListener('submit', (e) => {
        if (e.target?.id === 'form-sync-mikrotik') {
            setTimeout(() => { fetchStatus(); startPolling(); }, 1500);
        }
    });
})();
</script>
@endpush
@endonce
