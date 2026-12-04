@extends('layouts.app')
@section('title', 'Peta Sebaran')
@section('breadcrumb')
<span class="text-gray-400">Infrastruktur</span>
<i class="fas fa-chevron-right text-gray-300 text-xs"></i>
<span class="text-gray-600">Peta Sebaran</span>
@endsection

@section('content')
@php
    $__layers = \App\Support\Features\GeoInsight\GeoInsight::LAYERS;
    $__rp = fn ($v) => $hideMoney ? 'Rp ••••' : \App\Support\Features\GeoInsight\GeoInsight::rp($v);
    $__pct = fn ($v) => $v === null ? '–' : number_format($v, 1, ',', '.') . '%';
    $__num = fn ($v) => number_format((float) $v, 0, ',', '.');
    $__k = \App\Support\Features\GeoInsight\GeoInsight::K_MIN;
@endphp
<div class="space-y-5">

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Peta Sebaran &amp; Heatmap</h1>
            <p class="text-gray-500 text-sm mt-1">
                Sebaran pelanggan, pendapatan, tunggakan, gangguan, dan permintaan belum tercover per kotak grid{{ $company ? ' — ' . $company : '' }}.
            </p>
        </div>
        <a href="{{ route('geo-insight.export', request()->only(['zone_id', 'regional_id', 'package_id', 'period', 'cell'])) }}"
           class="inline-flex items-center gap-2 px-4 py-2.5 bg-white border border-gray-200 hover:bg-gray-50 text-gray-700 text-sm font-semibold rounded-xl transition-colors">
            <i class="fas fa-file-excel text-green-600"></i> Ekspor Excel
        </a>
    </div>

    @if(session('error'))
    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-sm flex items-center gap-2"><i class="fas fa-circle-exclamation"></i> {{ session('error') }}</div>
    @endif

    {{-- Filter --}}
    <form method="GET" action="{{ route('geo-insight.index') }}" class="bg-white rounded-xl shadow-sm border border-gray-100 p-4">
        <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-6 gap-3 text-sm">
            <label class="block">
                <span class="text-gray-500 text-xs">Area / Zona</span>
                <select name="zone_id" class="mt-1 w-full border border-gray-200 rounded-lg px-3 py-2">
                    <option value="">Semua area</option>
                    @foreach($zones as $id => $name)
                    <option value="{{ $id }}" @selected($f['zone_id'] === (int) $id)>{{ $name }}</option>
                    @endforeach
                </select>
            </label>
            @if(!empty($regionals))
            <label class="block">
                <span class="text-gray-500 text-xs">Regional</span>
                <select name="regional_id" class="mt-1 w-full border border-gray-200 rounded-lg px-3 py-2">
                    <option value="">Semua regional</option>
                    @foreach($regionals as $id => $name)
                    <option value="{{ $id }}" @selected($f['regional_id'] === (int) $id)>{{ $name }}</option>
                    @endforeach
                </select>
            </label>
            @endif
            <label class="block">
                <span class="text-gray-500 text-xs">Paket</span>
                <select name="package_id" class="mt-1 w-full border border-gray-200 rounded-lg px-3 py-2">
                    <option value="">Semua paket</option>
                    @foreach($packages as $id => $name)
                    <option value="{{ $id }}" @selected($f['package_id'] === (int) $id)>{{ $name }}</option>
                    @endforeach
                </select>
            </label>
            <label class="block">
                <span class="text-gray-500 text-xs">Periode</span>
                <select name="period" class="mt-1 w-full border border-gray-200 rounded-lg px-3 py-2">
                    @foreach($periods as $p => $label)
                    <option value="{{ $p }}" @selected($f['period'] === $p)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label class="block">
                <span class="text-gray-500 text-xs">Ukuran kotak</span>
                <select name="cell" class="mt-1 w-full border border-gray-200 rounded-lg px-3 py-2">
                    @foreach(\App\Support\Features\GeoInsight\GeoInsight::CELL_SIZES as $m => $label)
                    <option value="{{ $m }}" @selected($f['cell'] === $m)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <div class="flex items-end gap-2">
                <input type="hidden" name="layer" id="gi-layer-input" value="{{ $layer }}">
                <button type="submit" class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white font-semibold rounded-lg w-full"><i class="fas fa-filter mr-1"></i> Terapkan</button>
                <a href="{{ route('geo-insight.index') }}" class="px-3 py-2 border border-gray-200 rounded-lg text-gray-600 hover:bg-gray-50" title="Reset"><i class="fas fa-rotate-left"></i></a>
            </div>
        </div>
    </form>

    {{-- Ringkasan --}}
    <div class="grid grid-cols-2 lg:grid-cols-5 gap-3">
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
            <div class="text-xs text-gray-500">Pelanggan aktif</div>
            <div class="text-2xl font-bold text-gray-800">{{ $__num($totals['customers']) }}</div>
            <div class="text-xs text-gray-400">{{ $__num($totals['with_coords']) }} ber-koordinat · penetrasi port {{ $__pct($totals['penetration_pct']) }}</div>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
            <div class="text-xs text-gray-500">Pendapatan {{ \App\Support\Features\GeoInsight\GeoInsight::periodLabel($f['period']) }}</div>
            <div class="text-2xl font-bold text-gray-800">{{ $__rp($totals['revenue']) }}</div>
            <div class="text-xs text-gray-400">pembayaran diterima di periode</div>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
            <div class="text-xs text-gray-500">Tunggakan</div>
            <div class="text-2xl font-bold text-red-600">{{ $__rp($totals['arrears']) }}</div>
            <div class="text-xs text-gray-400">{{ $__num($totals['arrears_customers']) }} pelanggan · {{ $__pct($totals['arrears_pct']) }}</div>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
            <div class="text-xs text-gray-500">Gangguan {{ \App\Support\Features\GeoInsight\GeoInsight::TICKET_DAYS }} hari</div>
            <div class="text-2xl font-bold text-gray-800">{{ $__num($totals['tickets']) }}</div>
            <div class="text-xs text-gray-400">{{ $totals['tickets_per_100'] !== null ? number_format($totals['tickets_per_100'], 1, ',', '.') : '–' }} per 100 pelanggan · s.d. {{ $ticketWindow[1]->format('d/m/Y') }}</div>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
            <div class="text-xs text-gray-500">Permintaan belum tercover</div>
            <div class="text-2xl font-bold text-purple-700">{{ $__num($totals['demand']) }}</div>
            <div class="text-xs text-gray-400">request pemasangan &amp; calon pelanggan</div>
        </div>
    </div>

    {{-- Peta --}}
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
        <div class="flex flex-wrap items-center gap-2 p-3 border-b border-gray-100 text-sm">
            <span class="text-gray-500 text-xs mr-1">Lapisan:</span>
            @foreach($__layers as $k => $label)
            <button type="button" data-layer="{{ $k }}" class="gi-layer-btn px-3 py-1.5 rounded-lg border text-xs font-semibold {{ $layer === $k ? 'bg-blue-600 border-blue-600 text-white' : 'bg-white border-gray-200 text-gray-700 hover:bg-gray-50' }}">{{ $label }}</button>
            @endforeach
            <span class="mx-2 h-5 w-px bg-gray-200"></span>
            <label class="flex items-center gap-1.5 text-xs text-gray-700"><input type="checkbox" id="gi-odp" class="rounded"> Cakupan ODP ({{ \App\Support\Features\GeoInsight\GeoInsight::coverMeters() }} m)</label>
            @if($canCustomers)
            <label class="flex items-center gap-1.5 text-xs text-gray-700"><input type="checkbox" id="gi-cust" class="rounded"> Titik pelanggan</label>
            <span id="gi-cust-info" class="text-xs text-gray-400"></span>
            @endif
        </div>
        <div id="gi-map" style="height: calc(100vh - 320px); min-height: 480px;"></div>
        <div class="flex flex-wrap items-center gap-3 p-3 border-t border-gray-100 text-xs text-gray-500">
            <span id="gi-legend" class="flex items-center gap-1"></span>
            <span>Kotak {{ $f['cell'] }} m — klik kotak untuk melihat jumlah &amp; total.
                @unless($canCustomers) Kotak berisi &lt; {{ $__k }} pelanggan tidak menampilkan nominal/penunggak.@endunless
            </span>
        </div>
    </div>

    {{-- Tabel per area --}}
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
        <div class="p-4 border-b border-gray-100">
            <h2 class="font-semibold text-gray-800">Per Area</h2>
            <p class="text-xs text-gray-500">Penetrasi = pelanggan aktif ÷ port ODP di area (ODP dicocokkan dengan nama zona). Menunggak % = pelanggan menunggak ÷ pelanggan (selain off permanen).</p>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-gray-500 text-xs uppercase">
                    <tr>
                        <th class="px-4 py-2 text-left">Area</th>
                        <th class="px-4 py-2 text-right">Pelanggan Aktif</th>
                        <th class="px-4 py-2 text-right">Port ODP</th>
                        <th class="px-4 py-2 text-right">Penetrasi</th>
                        <th class="px-4 py-2 text-right">Pendapatan</th>
                        <th class="px-4 py-2 text-right">Tunggakan</th>
                        <th class="px-4 py-2 text-right">Menunggak</th>
                        <th class="px-4 py-2 text-right">Gangguan / 100</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($areas as $a)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-2 font-medium text-gray-800">{{ $a['name'] }}</td>
                        <td class="px-4 py-2 text-right">{{ $__num($a['customers']) }}</td>
                        <td class="px-4 py-2 text-right">{{ $__num($a['ports']) }} <span class="text-xs text-gray-400">({{ $a['odps'] }} ODP)</span></td>
                        <td class="px-4 py-2 text-right">{{ $__pct($a['penetration_pct']) }}</td>
                        <td class="px-4 py-2 text-right">{{ $__rp($a['revenue']) }}</td>
                        <td class="px-4 py-2 text-right text-red-600">{{ $__rp($a['arrears']) }}</td>
                        <td class="px-4 py-2 text-right">{{ $__pct($a['arrears_pct']) }} <span class="text-xs text-gray-400">({{ $a['arrears_customers'] }})</span></td>
                        <td class="px-4 py-2 text-right">{{ $a['tickets_per_100'] !== null ? number_format($a['tickets_per_100'], 1, ',', '.') : '–' }} <span class="text-xs text-gray-400">({{ $a['tickets'] }})</span></td>
                    </tr>
                    @empty
                    <tr><td colspan="8" class="px-4 py-6 text-center text-gray-400">Belum ada data.</td></tr>
                    @endforelse
                </tbody>
                @if(count($areas))
                <tfoot class="bg-gray-50 font-semibold">
                    <tr>
                        <td class="px-4 py-2">Total</td>
                        <td class="px-4 py-2 text-right">{{ $__num($totals['customers']) }}</td>
                        <td class="px-4 py-2 text-right">{{ $__num($totals['ports']) }}</td>
                        <td class="px-4 py-2 text-right">{{ $__pct($totals['penetration_pct']) }}</td>
                        <td class="px-4 py-2 text-right">{{ $__rp($totals['revenue']) }}</td>
                        <td class="px-4 py-2 text-right text-red-600">{{ $__rp($totals['arrears']) }}</td>
                        <td class="px-4 py-2 text-right">{{ $__pct($totals['arrears_pct']) }}</td>
                        <td class="px-4 py-2 text-right">{{ $totals['tickets_per_100'] !== null ? number_format($totals['tickets_per_100'], 1, ',', '.') : '–' }}</td>
                    </tr>
                </tfoot>
                @endif
            </table>
        </div>
    </div>
</div>

@php
    // Dihitung di sini: @json memecah argumen pada koma.
    $__custUrl = $canCustomers ? route('geo-insight.customers', request()->only(['zone_id', 'regional_id', 'package_id'])) : null;
    $__custShow = ($canCustomers && \Illuminate\Support\Facades\Route::has('customers.show')) ? route('customers.show', '__ID__') : null;
@endphp
@push('scripts')
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"/>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
(function () {
    const CELLS = @json($cells);
    const ODPS = @json($odps);
    const COVER_M = {{ (int) \App\Support\Features\GeoInsight\GeoInsight::coverMeters() }};
    const HIDE_MONEY = @json($hideMoney);
    const CUST_URL = @json($__custUrl);
    const CUST_SHOW = @json($__custShow);
    const LAYERS = @json($__layers);
    const RAMPS = {
        customers: ['#dbeafe', '#93c5fd', '#3b82f6', '#1d4ed8', '#1e3a8a'],
        revenue:   ['#dcfce7', '#86efac', '#22c55e', '#15803d', '#14532d'],
        arrears:   ['#fee2e2', '#fca5a5', '#ef4444', '#b91c1c', '#7f1d1d'],
        tickets:   ['#ffedd5', '#fdba74', '#f97316', '#c2410c', '#7c2d12'],
        demand:    ['#f3e8ff', '#d8b4fe', '#a855f7', '#7e22ce', '#581c87'],
    };
    let layer = @json($layer);

    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    const num = v => Number(v || 0).toLocaleString('id-ID');
    const rp = v => HIDE_MONEY ? 'Rp ••••' : (v === null || v === undefined ? '<span class="text-gray-400">disamarkan</span>' : 'Rp ' + Math.round(v).toLocaleString('id-ID'));

    const map = L.map('gi-map').setView([-2.5, 118.0], 5);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { attribution: '© OpenStreetMap contributors', maxZoom: 19 }).addTo(map);

    const cellGroup = L.featureGroup().addTo(map);
    const odpGroup = L.layerGroup();
    const custGroup = L.layerGroup();

    function popup(c) {
        return `<div class="text-xs leading-5" style="min-width:190px">
            <div class="font-semibold mb-1">Kotak ${esc(c.lat.toFixed(4))}, ${esc(c.lng.toFixed(4))}</div>
            <div>Pelanggan aktif: <b>${num(c.customers)}</b></div>
            <div>Pendapatan: <b>${rp(c.revenue)}</b></div>
            <div>Tunggakan: <b>${rp(c.arrears)}</b>${c.arrears_customers !== null ? ' (' + num(c.arrears_customers) + ' pelanggan)' : ''}</div>
            <div>Gangguan 30 hari: <b>${num(c.tickets)}</b></div>
            <div>Permintaan belum tercover: <b>${num(c.demand)}</b></div>
        </div>`;
    }

    function draw() {
        cellGroup.clearLayers();
        const ramp = RAMPS[layer];
        const vals = CELLS.map(c => c[layer]).filter(v => v !== null && v > 0);
        const max = vals.length ? Math.max(...vals) : 0;
        CELLS.forEach(c => {
            const v = c[layer];
            if (v === null || !(v > 0) || max <= 0) return;
            const idx = Math.min(ramp.length - 1, Math.floor(Math.sqrt(v / max) * ramp.length));
            L.rectangle(c.bounds, { color: ramp[Math.min(ramp.length - 1, idx + 1)], weight: 1, fillColor: ramp[idx], fillOpacity: 0.6 })
                .bindPopup(popup(c)).addTo(cellGroup);
        });
        document.getElementById('gi-legend').innerHTML = '<span class="mr-1">' + esc(LAYERS[layer]) + ':</span>'
            + ramp.map(col => `<span style="display:inline-block;width:16px;height:10px;background:${col}"></span>`).join('')
            + `<span class="ml-1">rendah → tinggi${max > 0 && !(HIDE_MONEY && (layer === 'revenue' || layer === 'arrears')) ? ' (maks ' + ((layer === 'revenue' || layer === 'arrears') ? 'Rp ' + Math.round(max).toLocaleString('id-ID') : num(max)) + ')' : ''}</span>`;
        document.querySelectorAll('.gi-layer-btn').forEach(b => {
            const on = b.dataset.layer === layer;
            b.className = 'gi-layer-btn px-3 py-1.5 rounded-lg border text-xs font-semibold ' + (on ? 'bg-blue-600 border-blue-600 text-white' : 'bg-white border-gray-200 text-gray-700 hover:bg-gray-50');
        });
        document.getElementById('gi-layer-input').value = layer;
    }

    document.querySelectorAll('.gi-layer-btn').forEach(b => b.addEventListener('click', () => { layer = b.dataset.layer; draw(); }));
    draw();
    if (cellGroup.getLayers().length) map.fitBounds(cellGroup.getBounds(), { padding: [20, 20], maxZoom: 15 });
    else if (CELLS.length) map.fitBounds(L.latLngBounds(CELLS.map(c => [c.lat, c.lng])), { padding: [20, 20], maxZoom: 15 });

    // Cakupan ODP
    const lvColor = { ok: '#16a34a', warn: '#f59e0b', full: '#dc2626', none: '#6b7280' };
    ODPS.forEach(o => {
        L.circle([o.lat, o.lng], { radius: COVER_M, color: lvColor[o.level] || '#6b7280', weight: 1, fillOpacity: 0.08 })
            .bindPopup(`<div class="text-xs"><b>ODP ${esc(o.name)}</b><br>Port: ${num(o.used)} / ${num(o.capacity)}${o.free !== null ? ' · kosong ' + num(o.free) : ''}</div>`)
            .addTo(odpGroup);
    });
    document.getElementById('gi-odp').addEventListener('change', e => e.target.checked ? odpGroup.addTo(map) : map.removeLayer(odpGroup));

    // Titik pelanggan (hanya user ber-izin Pelanggan)
    const custBox = document.getElementById('gi-cust');
    let custLoaded = false;
    if (custBox && CUST_URL) {
        custBox.addEventListener('change', async e => {
            if (!e.target.checked) { map.removeLayer(custGroup); return; }
            custGroup.addTo(map);
            if (custLoaded) return;
            const info = document.getElementById('gi-cust-info');
            info.textContent = 'memuat…';
            try {
                const res = await fetch(CUST_URL, { headers: { 'Accept': 'application/json' } });
                if (!res.ok) throw new Error(res.status);
                const d = await res.json();
                d.points.forEach(p => {
                    const link = CUST_SHOW ? `<br><a href="${CUST_SHOW.replace('__ID__', p.id)}" class="text-blue-600">Buka pelanggan</a>` : '';
                    L.circleMarker([p.lat, p.lng], { radius: 4, color: '#111827', weight: 1, fillColor: p.status === 'active' ? '#22c55e' : '#9ca3af', fillOpacity: 0.9 })
                        .bindPopup(`<div class="text-xs"><b>${esc(p.name)}</b><br>${esc(p.code)} · ${esc(p.package || '-')} · ${esc(p.status)}${link}</div>`)
                        .addTo(custGroup);
                });
                custLoaded = true;
                info.textContent = num(d.points.length) + (d.limited ? ' dari ' + num(d.total) + ' (batas)' : '') + ' titik';
            } catch (err) {
                info.textContent = 'gagal memuat';
            }
        });
    }
})();
</script>
@endpush
@endsection
