{{-- Status "Sinkron Isolir" realtime (polling). Badge progress + auto-refresh tiap 3 dtk
     selama status queued/running. Dipakai di /customers & /kemitraan/pelanggan. --}}
<div id="iso-sync-status" class="hidden bg-white border border-amber-200 rounded-xl px-4 py-3 shadow-sm flex items-center gap-3">
    <div id="iso-sync-icon" class="w-9 h-9 rounded-full bg-amber-50 flex items-center justify-center shrink-0">
        <i id="iso-sync-icon-i" class="fas fa-power-off text-amber-500 fa-spin"></i>
    </div>
    <div class="flex-1 min-w-0">
        <div class="flex items-center gap-2">
            <p id="iso-sync-title" class="text-sm font-semibold text-gray-800">Sinkron Isolir berjalan...</p>
            <span id="iso-sync-pill" class="text-[10px] font-medium px-2 py-0.5 rounded-full bg-amber-100 text-amber-700">Antri</span>
        </div>
        <div class="mt-1.5 h-1.5 bg-gray-100 rounded-full overflow-hidden">
            <div id="iso-sync-bar" class="h-full bg-amber-500 transition-all" style="width:0%"></div>
        </div>
        <div class="mt-1 flex items-center gap-3 text-[11px] flex-wrap">
            <span class="text-emerald-600"><i class="fas fa-check-circle"></i> <span id="iso-sync-ok">0</span> diproses</span>
            <span class="text-blue-600"><i class="fas fa-bolt"></i> <span id="iso-sync-kicked">0</span> sesi di-kick</span>
            <span class="text-rose-600"><i class="fas fa-circle-exclamation"></i> <span id="iso-sync-failed">0</span> gagal</span>
            <span class="text-gray-400 ml-auto"><span id="iso-sync-done">0</span>/<span id="iso-sync-total">0</span></span>
        </div>
    </div>
    <button type="button" id="iso-sync-close" onclick="isoSyncDismiss()"
            class="text-gray-300 hover:text-gray-600 p-1 shrink-0" title="Sembunyikan">
        <i class="fas fa-times"></i>
    </button>
</div>

@once
@push('scripts')
<script>
(function () {
    const STATUS_URL = @json(route('customers.sync-isolir.status'));
    const wrap = document.getElementById('iso-sync-status');
    if (!wrap) return;
    const pill = document.getElementById('iso-sync-pill');
    const title = document.getElementById('iso-sync-title');
    const bar = document.getElementById('iso-sync-bar');
    const eOk = document.getElementById('iso-sync-ok');
    const eKick = document.getElementById('iso-sync-kicked');
    const eFail = document.getElementById('iso-sync-failed');
    const eTotal = document.getElementById('iso-sync-total');
    const eDone = document.getElementById('iso-sync-done');
    const iconI = document.getElementById('iso-sync-icon-i');
    const iconWrap = document.getElementById('iso-sync-icon');

    let pollTimer = null, lastStatus = null, lastSig = null;
    const DISMISS_KEY = 'isoSyncDismissedSig';
    const sigOf = p => [p.status, p.total||0, p.ok||0, p.kicked||0, p.failed||0].join('|');

    window.isoSyncDismiss = function () {
        wrap.classList.add('hidden');
        if (lastSig && (lastStatus === 'completed' || lastStatus === 'failed')) {
            try { localStorage.setItem(DISMISS_KEY, lastSig); } catch (e) {}
        }
        if (pollTimer) { clearInterval(pollTimer); pollTimer = null; }
    };

    function render(p) {
        if (!p || p.status === 'idle') { wrap.classList.add('hidden'); return; }
        lastSig = sigOf(p);
        if (p.status === 'completed' || p.status === 'failed') {
            let dismissed = null;
            try { dismissed = localStorage.getItem(DISMISS_KEY); } catch (e) {}
            if (dismissed === lastSig) {
                wrap.classList.add('hidden');
                if (pollTimer) { clearInterval(pollTimer); pollTimer = null; }
                lastStatus = p.status; return;
            }
        }
        wrap.classList.remove('hidden');

        const total = +p.total || 0, ok = +p.ok || 0, kicked = +p.kicked || 0, failed = +p.failed || 0;
        const done = ok + failed;
        const pct = total > 0 ? Math.min(100, Math.round((done / total) * 100)) : 0;
        eOk.textContent = ok; eKick.textContent = kicked; eFail.textContent = failed;
        eTotal.textContent = total; eDone.textContent = done; bar.style.width = pct + '%';

        const states = {
            queued:    { label: 'Antri',    pill: 'bg-amber-100 text-amber-700',     bar: 'bg-amber-500',   icon: 'fa-clock',        spin: true,  title: 'Menunggu queue worker...' },
            running:   { label: 'Berjalan', pill: 'bg-blue-100 text-blue-700',       bar: 'bg-blue-500',    icon: 'fa-power-off',    spin: true,  title: 'Sinkron Isolir berjalan...' },
            completed: { label: 'Selesai',  pill: 'bg-emerald-100 text-emerald-700', bar: 'bg-emerald-500', icon: 'fa-check-circle', spin: false, title: 'Sinkron Isolir selesai' },
            failed:    { label: 'Gagal',    pill: 'bg-rose-100 text-rose-700',       bar: 'bg-rose-500',    icon: 'fa-circle-xmark', spin: false, title: 'Sinkron Isolir gagal' },
        };
        const st = states[p.status] || states.running;
        pill.className = 'text-[10px] font-medium px-2 py-0.5 rounded-full ' + st.pill;
        pill.textContent = st.label;
        bar.className = 'h-full transition-all ' + st.bar;
        title.textContent = st.title;
        iconI.className = 'fas ' + st.icon + (st.spin ? ' fa-spin' : '') + ' ' + (
            p.status === 'completed' ? 'text-emerald-500' :
            p.status === 'failed'    ? 'text-rose-500' :
            p.status === 'queued'    ? 'text-amber-500' : 'text-blue-500');
        iconWrap.className = 'w-9 h-9 rounded-full flex items-center justify-center shrink-0 ' + (
            p.status === 'completed' ? 'bg-emerald-50' :
            p.status === 'failed'    ? 'bg-rose-50' :
            p.status === 'queued'    ? 'bg-amber-50' : 'bg-blue-50');

        if (p.status === 'completed' || p.status === 'failed') {
            if (pollTimer) { clearInterval(pollTimer); pollTimer = null; }
            if (lastStatus !== p.status) setTimeout(() => wrap.classList.add('hidden'), 30000);
        }
        lastStatus = p.status;
    }

    async function fetchStatus() {
        try { const r = await fetch(STATUS_URL, { headers: { 'Accept': 'application/json' } }); if (r.ok) render(await r.json()); } catch (e) {}
    }
    function startPolling() { if (!pollTimer) pollTimer = setInterval(fetchStatus, 3000); }

    fetchStatus().then(() => { if (lastStatus === 'queued' || lastStatus === 'running') startPolling(); });
    document.addEventListener('submit', (e) => {
        if (e.target?.id === 'form-sync-isolir') setTimeout(() => { fetchStatus(); startPolling(); }, 1500);
    });
})();
</script>
@endpush
@endonce
