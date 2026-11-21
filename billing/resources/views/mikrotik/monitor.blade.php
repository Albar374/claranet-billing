<!DOCTYPE html>
<html lang="id" class="h-full">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Monitor Traffic — {{ $mikrotik->name }}</title>
    @include('partials.favicon')
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css"/>
    <style>
        body { background: #0f172a; }
        .card { background: #1e293b; border: 1px solid #334155; }
        .stat-label { color: #94a3b8; font-size: 0.7rem; text-transform: uppercase; letter-spacing: .05em; }
        .stat-val   { color: #f1f5f9; font-size: 1.35rem; font-weight: 700; line-height: 1.2; }
        .stat-sub   { color: #64748b; font-size: 0.72rem; margin-top: 2px; }
        select, button { outline: none; }
        .range-btn {
            padding: .3rem .75rem;
            font-size: .75rem;
            font-weight: 500;
            border-radius: .5rem;
            border: 1px solid #334155;
            background: transparent;
            color: #94a3b8;
            cursor: pointer;
            transition: all .15s;
            white-space: nowrap;
        }
        .range-btn:hover  { background: #334155; color: #f1f5f9; }
        .range-btn.active { background: #2563eb; border-color: #2563eb; color: #fff; }
    </style>
</head>
<body class="h-full flex flex-col overflow-hidden">

    {{-- ── Top bar ───────────────────────────────────────────────────────── --}}
    <div class="flex items-center justify-between px-5 py-2.5 border-b border-slate-700 flex-shrink-0 gap-3 flex-wrap">
        <div class="flex items-center gap-3 min-w-0">
            <i class="fas fa-router text-blue-400 text-sm"></i>
            <div class="min-w-0">
                <span class="font-semibold text-white text-sm">{{ $mikrotik->name }}</span>
                <span class="text-slate-500 text-xs ml-2">{{ $mikrotik->host }}:{{ $mikrotik->port }}</span>
            </div>
            <span id="traffic-status"
                  class="inline-flex items-center gap-1.5 text-xs px-2.5 py-1 rounded-full bg-slate-700 text-slate-400 whitespace-nowrap">
                <span class="w-1.5 h-1.5 rounded-full bg-slate-500"></span><span> Memuat...</span>
            </span>
        </div>
        <div class="flex items-center gap-2 flex-wrap">
            <select id="iface-select"
                    class="px-3 py-1.5 text-sm rounded-lg bg-slate-700 text-white border border-slate-600 focus:ring-2 focus:ring-blue-500">
                <option value="">Memuat...</option>
            </select>
            <button id="traffic-toggle" onclick="toggleTraffic()"
                    class="inline-flex items-center gap-1.5 px-3 py-1.5 text-sm font-medium rounded-lg bg-blue-600 text-white hover:bg-blue-700 transition-colors">
                <i class="fas fa-play" id="toggle-icon"></i>
                <span id="toggle-label">Mulai</span>
            </button>
            <button onclick="window.close()" title="Tutup"
                    class="px-3 py-1.5 text-sm rounded-lg bg-slate-700 text-slate-300 hover:bg-slate-600 transition-colors">
                <i class="fas fa-xmark"></i>
            </button>
        </div>
    </div>

    {{-- ── Range selector ────────────────────────────────────────────────── --}}
    <div class="flex items-center gap-2 px-5 py-2 border-b border-slate-800 flex-shrink-0 flex-wrap">
        <span class="text-slate-500 text-xs mr-1">Jendela:</span>
        <button class="range-btn active" data-range="2m"  onclick="setRange('2m')">2 Menit</button>
        <button class="range-btn"        data-range="10m" onclick="setRange('10m')">10 Menit</button>
        <button class="range-btn"        data-range="30m" onclick="setRange('30m')">30 Menit</button>
        <button class="range-btn"        data-range="1h"  onclick="setRange('1h')">1 Jam</button>
        <button class="range-btn"        data-range="3h"  onclick="setRange('3h')">3 Jam</button>
        <button class="range-btn"        data-range="6h"  onclick="setRange('6h')">6 Jam</button>
        <button class="range-btn"        data-range="12h" onclick="setRange('12h')">12 Jam</button>
        <span id="range-hint" class="text-slate-600 text-xs ml-auto">
            <span id="hint-collected">0</span> titik terkumpul · jendela 2 menit
        </span>
    </div>

    {{-- ── Stats row ─────────────────────────────────────────────────────── --}}
    <div class="grid grid-cols-2 sm:grid-cols-4 gap-2 px-5 py-2 flex-shrink-0">
        <div class="card rounded-xl px-4 py-2.5">
            <p class="stat-label">RX — Download</p>
            <p id="stat-rx" class="stat-val text-green-400">—</p>
            <p id="stat-rx-pps" class="stat-sub">— pps</p>
        </div>
        <div class="card rounded-xl px-4 py-2.5">
            <p class="stat-label">TX — Upload</p>
            <p id="stat-tx" class="stat-val text-blue-400">—</p>
            <p id="stat-tx-pps" class="stat-sub">— pps</p>
        </div>
        <div class="card rounded-xl px-4 py-2.5">
            <p class="stat-label">Total RX Sesi</p>
            <p id="stat-rx-total" class="stat-val">—</p>
            <p class="stat-sub">Akumulasi sesi ini</p>
        </div>
        <div class="card rounded-xl px-4 py-2.5">
            <p class="stat-label">Total TX Sesi</p>
            <p id="stat-tx-total" class="stat-val">—</p>
            <p class="stat-sub">Akumulasi sesi ini</p>
        </div>
    </div>

    {{-- ── Chart ─────────────────────────────────────────────────────────── --}}
    <div class="flex-1 px-5 pb-4 min-h-0">
        <div class="card rounded-xl h-full p-4 flex flex-col">
            <canvas id="traffic-chart" class="flex-1 w-full min-h-0"></canvas>
        </div>
    </div>

<script>
const TRAFFIC_URL    = '{{ route("mikrotik.traffic",    $mikrotik) }}';
const INTERFACES_URL = '{{ route("mikrotik.interfaces", $mikrotik) }}';

// ── Konfigurasi jendela ───────────────────────────────────────────────────────
// points = jumlah titik historis yang ditampilkan (polling selalu 2 detik)
const RANGES = {
    '2m':  { label: '2 Menit',  points: 60,    windowLabel: 'jendela 2 menit'  },
    '10m': { label: '10 Menit', points: 300,   windowLabel: 'jendela 10 menit' },
    '30m': { label: '30 Menit', points: 900,   windowLabel: 'jendela 30 menit' },
    '1h':  { label: '1 Jam',    points: 1800,  windowLabel: 'jendela 1 jam'    },
    '3h':  { label: '3 Jam',    points: 5400,  windowLabel: 'jendela 3 jam'    },
    '6h':  { label: '6 Jam',    points: 10800, windowLabel: 'jendela 6 jam'    },
    '12h': { label: '12 Jam',   points: 21600, windowLabel: 'jendela 12 jam'   },
};
// Buffer maksimal = 12 jam = 21600 titik @ 2 dtk
const HIST_MAX = 21600;

let currentRange = '2m';

// ── helpers ───────────────────────────────────────────────────────────────────
function fmtBps(bps) {
    if (bps >= 1e9) return (bps/1e9).toFixed(2) + ' Gbps';
    if (bps >= 1e6) return (bps/1e6).toFixed(2) + ' Mbps';
    if (bps >= 1e3) return (bps/1e3).toFixed(1) + ' Kbps';
    return bps + ' bps';
}
function fmtBytes(b) {
    if (b >= 1e12) return (b/1e12).toFixed(2) + ' TB';
    if (b >= 1e9)  return (b/1e9).toFixed(2)  + ' GB';
    if (b >= 1e6)  return (b/1e6).toFixed(2)  + ' MB';
    if (b >= 1e3)  return (b/1e3).toFixed(1)  + ' KB';
    return b + ' B';
}

// ── History buffer (semua data sejak monitoring dimulai) ──────────────────────
const histLabels = [], histRx = [], histTx = [];

// ── Chart (datanya adalah slice dari history) ─────────────────────────────────
const chartLabels = [], chartRx = [], chartTx = [];

Chart.defaults.color = '#94a3b8';

const chart = new Chart(document.getElementById('traffic-chart').getContext('2d'), {
    type: 'line',
    data: {
        labels: chartLabels,
        datasets: [
            { label: 'RX (Download)', data: chartRx, borderColor: '#22c55e', backgroundColor: 'rgba(34,197,94,0.07)',  fill: true, tension: 0.35, pointRadius: 0, borderWidth: 2 },
            { label: 'TX (Upload)',   data: chartTx, borderColor: '#3b82f6', backgroundColor: 'rgba(59,130,246,0.07)', fill: true, tension: 0.35, pointRadius: 0, borderWidth: 2 },
        ],
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        animation: false,
        interaction: { mode: 'index', intersect: false },
        plugins: {
            legend: { position: 'top', labels: { boxWidth: 12, font: { size: 12 }, color: '#94a3b8' } },
            tooltip: { callbacks: { label: ctx => ' ' + ctx.dataset.label + ': ' + fmtBps(ctx.parsed.y) } },
        },
        scales: {
            x: { ticks: { maxTicksLimit: 10, font: { size: 11 }, color: '#64748b', maxRotation: 0 }, grid: { color: '#1e3a5f55' } },
            y: { beginAtZero: true, ticks: { font: { size: 11 }, color: '#64748b', callback: v => fmtBps(v) }, grid: { color: '#1e3a5f55' } },
        },
    },
});

// ── Rebuild tampilan chart dari history sesuai jendela ────────────────────────
function rebuildChart() {
    const pts   = RANGES[currentRange].points;
    const start = Math.max(0, histLabels.length - pts);

    // Untuk jendela besar, downsample agar chart tetap responsif (maks 600 titik render)
    const raw  = histLabels.length - start;
    const step = raw > 600 ? Math.ceil(raw / 600) : 1;

    chartLabels.length = 0; chartRx.length = 0; chartTx.length = 0;
    for (let i = start; i < histLabels.length; i += step) {
        chartLabels.push(histLabels[i]);
        chartRx.push(histRx[i]);
        chartTx.push(histTx[i]);
    }
    // Pastikan titik terbaru selalu tampil
    const last = histLabels.length - 1;
    if (last >= 0 && chartLabels[chartLabels.length - 1] !== histLabels[last]) {
        chartLabels.push(histLabels[last]);
        chartRx.push(histRx[last]);
        chartTx.push(histTx[last]);
    }

    chart.update('none');
    updateHint();
}

function updateHint() {
    const cfg = RANGES[currentRange];
    const have = Math.min(histLabels.length, cfg.points);
    document.getElementById('hint-collected').textContent =
        histLabels.length.toLocaleString('id-ID');
    document.querySelector('#range-hint').lastChild.textContent =
        ' titik terkumpul · ' + cfg.windowLabel
        + (histLabels.length < cfg.points
            ? ' (' + have + '/' + cfg.points + ' terisi)'
            : '');
}

// ── Range selector ────────────────────────────────────────────────────────────
function setRange(key) {
    if (key === currentRange) return;
    currentRange = key;
    document.querySelectorAll('.range-btn').forEach(b => {
        b.classList.toggle('active', b.dataset.range === key);
    });
    rebuildChart(); // tidak reset data, hanya ubah jendela
}

// ── State ─────────────────────────────────────────────────────────────────────
let running = false, pollTimer = null, totalRx = 0, totalTx = 0;

function setStatus(text, color) {
    const el  = document.getElementById('traffic-status');
    const dot = el.querySelector('span');
    const map = {
        green: ['bg-green-900/60 text-green-400',  'bg-green-500'],
        gray:  ['bg-slate-700 text-slate-400',      'bg-slate-500'],
        red:   ['bg-red-900/60 text-red-400',        'bg-red-500'],
    };
    const [badge, dotCls] = map[color] ?? map.gray;
    el.className = 'inline-flex items-center gap-1.5 text-xs px-2.5 py-1 rounded-full whitespace-nowrap ' + badge;
    dot.className = 'w-1.5 h-1.5 rounded-full ' + dotCls;
    el.querySelector('span:last-child').textContent = ' ' + text;
}

// ── Poll (selalu 2 detik) ─────────────────────────────────────────────────────
async function poll() {
    const iface = document.getElementById('iface-select').value;
    if (!iface) return;
    // Tab tidak terlihat → jangan bebani MikroTik dengan poll sia-sia.
    if (document.visibilityState !== 'visible') return;
    try {
        const res  = await fetch(TRAFFIC_URL + '?interface=' + encodeURIComponent(iface));
        const data = await res.json();
        const rx = data.rx_bps ?? 0, tx = data.tx_bps ?? 0;
        totalRx += rx * 2; totalTx += tx * 2;

        // Label waktu
        const now = new Date();
        const tLabel = now.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit', second: '2-digit' });

        // Stats UI
        document.getElementById('stat-rx').textContent       = fmtBps(rx);
        document.getElementById('stat-tx').textContent       = fmtBps(tx);
        document.getElementById('stat-rx-pps').textContent   = (data.rx_pps ?? 0) + ' pps';
        document.getElementById('stat-tx-pps').textContent   = (data.tx_pps ?? 0) + ' pps';
        document.getElementById('stat-rx-total').textContent = fmtBytes(totalRx / 8);
        document.getElementById('stat-tx-total').textContent = fmtBytes(totalTx / 8);

        // Simpan ke history (rolling, maks 12 jam)
        histLabels.push(tLabel); histRx.push(rx); histTx.push(tx);
        if (histLabels.length > HIST_MAX) { histLabels.shift(); histRx.shift(); histTx.shift(); }

        // Tambahkan titik baru ke chart (hanya jika dalam jendela aktif)
        const pts  = RANGES[currentRange].points;
        const step = Math.max(1, Math.ceil(Math.min(histLabels.length, pts) / 600));
        if (histLabels.length % step === 0 || histLabels.length === 1) {
            chartLabels.push(tLabel); chartRx.push(rx); chartTx.push(tx);
            // Potong sesuai max display points (600 titik render)
            const maxDisplay = Math.ceil(pts / step);
            if (chartLabels.length > maxDisplay) { chartLabels.shift(); chartRx.shift(); chartTx.shift(); }
        } else {
            // Update titik terakhir dengan nilai terbaru saja
            if (chartLabels.length > 0) {
                chartRx[chartRx.length - 1] = rx;
                chartTx[chartTx.length - 1] = tx;
            }
        }
        chart.update('none');
        updateHint();

        setStatus('Live · ' + iface, 'green');
    } catch (e) { setStatus('Error', 'red'); }
}

// ── Toggle start/pause ────────────────────────────────────────────────────────
function toggleTraffic() {
    if (running) {
        clearInterval(pollTimer); running = false;
        document.getElementById('toggle-icon').className    = 'fas fa-play';
        document.getElementById('toggle-label').textContent = 'Mulai';
        setStatus('Dijeda', 'gray');
    } else {
        const iface = document.getElementById('iface-select').value;
        if (!iface) { alert('Pilih interface terlebih dahulu.'); return; }
        running = true;
        document.getElementById('toggle-icon').className    = 'fas fa-pause';
        document.getElementById('toggle-label').textContent = 'Pause';
        poll();
        pollTimer = setInterval(poll, 2000);
    }
}

// ── Load interfaces ───────────────────────────────────────────────────────────
(async function loadInterfaces() {
    try {
        const res  = await fetch(INTERFACES_URL);
        const data = await res.json();
        const sel  = document.getElementById('iface-select');
        sel.innerHTML = '<option value="">— Pilih Interface —</option>';
        (data.interfaces ?? []).forEach(iface => {
            const opt = document.createElement('option');
            opt.value = iface.name;
            opt.textContent = iface.name + (iface.running === 'true' ? ' ●' : ' ○')
                            + (iface.type ? ' (' + iface.type + ')' : '');
            sel.appendChild(opt);
        });
        setStatus('Pilih interface', 'gray');
    } catch (e) {
        document.getElementById('iface-select').innerHTML = '<option value="">Gagal memuat</option>';
        setStatus('Error', 'red');
    }
})();

document.getElementById('iface-select').addEventListener('change', function () {
    if (!running) return;
    // Reset semua data saat ganti interface
    histLabels.length = 0; histRx.length = 0; histTx.length = 0;
    chartLabels.length = 0; chartRx.length = 0; chartTx.length = 0;
    totalRx = 0; totalTx = 0;
    chart.update('none');
    clearInterval(pollTimer);
    poll();
    pollTimer = setInterval(poll, 2000);
});
</script>
</body>
</html>
