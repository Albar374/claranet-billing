{{-- Grafik trafik (Chart.js global dari layouts.app). Variabel: $chartId, $series [{t,rx,tx}] Mbps, $capacityMbps ?float, $range --}}
<div class="p-4" style="height: 320px"><canvas id="{{ $chartId }}"></canvas></div>
@if(!count($series))
<p class="px-5 pb-4 -mt-2 text-sm text-gray-400">Belum ada sampel trafik pada rentang ini.</p>
@endif
@push('scripts')
<script>
(function () {
    const el = document.getElementById(@json($chartId));
    if (!el || typeof Chart === 'undefined') return;
    const pts = @json($series);
    const cap = @json($capacityMbps);
    const longRange = {{ in_array($range, ['30d', '90d'], true) ? 'true' : 'false' }};
    const fmtT = t => {
        const d = new Date(t);
        if (isNaN(d)) return t;
        const p = n => String(n).padStart(2, '0');
        const day = p(d.getDate()) + '/' + p(d.getMonth() + 1);
        return longRange ? day + ' ' + p(d.getHours()) + ':00' : day + ' ' + p(d.getHours()) + ':' + p(d.getMinutes());
    };
    const mb = v => v >= 1000 ? (v / 1000).toLocaleString('id-ID', { maximumFractionDigits: 2 }) + ' Gbps' : v.toLocaleString('id-ID', { maximumFractionDigits: 1 }) + ' Mbps';
    const ds = [
        { label: 'Masuk (RX)', data: pts.map(p => p.rx), borderColor: '#3b82f6', backgroundColor: 'rgba(59,130,246,0.15)', fill: true, pointRadius: 0, borderWidth: 1.5, tension: 0.2 },
        { label: 'Keluar (TX)', data: pts.map(p => p.tx), borderColor: '#10b981', backgroundColor: 'rgba(16,185,129,0.10)', fill: true, pointRadius: 0, borderWidth: 1.5, tension: 0.2 },
    ];
    if (cap) ds.push({ label: 'Kapasitas', data: pts.map(() => cap), borderColor: '#ef4444', borderDash: [6, 4], pointRadius: 0, borderWidth: 1.5, fill: false });
    new Chart(el, {
        type: 'line',
        data: { labels: pts.map(p => fmtT(p.t)), datasets: ds },
        options: {
            responsive: true, maintainAspectRatio: false, animation: false,
            interaction: { mode: 'index', intersect: false },
            plugins: { tooltip: { callbacks: { label: c => c.dataset.label + ': ' + mb(c.parsed.y) } } },
            scales: { x: { ticks: { maxTicksLimit: 10, autoSkip: true } }, y: { beginAtZero: true, ticks: { callback: v => mb(v) } } },
        },
    });
})();
</script>
@endpush
