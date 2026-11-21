@extends('layouts.app')
@section('title', 'Laporan Pendapatan')
@section('breadcrumb')
<span class="text-gray-400"><i class="fas fa-coins mr-1"></i> Laporan Pendapatan</span>
@endsection

@section('content')
<div class="space-y-5 w-full min-w-0 overflow-x-hidden">

    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Laporan Pendapatan</h1>
            <p class="text-gray-500 text-sm mt-1">Rekap pendapatan dan statistik pembayaran</p>
        </div>
        <div class="flex gap-2">
            <a href="{{ route('reports.invoices') }}" class="inline-flex items-center gap-2 px-4 py-2.5 bg-white text-gray-700 text-sm font-medium rounded-xl border border-gray-200 hover:bg-gray-50 transition-colors">
                <i class="fas fa-receipt"></i> Laporan Invoice
            </a>
            <a href="{{ route('reports.titip-bayar') }}" class="inline-flex items-center gap-2 px-4 py-2.5 bg-white text-gray-700 text-sm font-medium rounded-xl border border-gray-200 hover:bg-gray-50 transition-colors">
                <i class="fas fa-hand-holding-dollar text-amber-500"></i> Titip Bayar
            </a>
            <a href="{{ route('reports.new-customers') }}" class="inline-flex items-center gap-2 px-4 py-2.5 bg-white text-gray-700 text-sm font-medium rounded-xl border border-gray-200 hover:bg-gray-50 transition-colors">
                <i class="fas fa-user-plus"></i> Pelanggan Baru
            </a>
            <a href="{{ route('reports.customers') }}" class="inline-flex items-center gap-2 px-4 py-2.5 bg-white text-gray-700 text-sm font-medium rounded-xl border border-gray-200 hover:bg-gray-50 transition-colors">
                <i class="fas fa-users"></i> Laporan Pelanggan
            </a>
        </div>
    </div>

    <!-- Filter -->
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5">
        <form method="GET" id="rev-filter-form">
            <input type="hidden" name="range"      id="rf_range">
            <input type="hidden" name="month"      id="rf_month">
            <input type="hidden" name="year"       id="rf_year">

            <div class="flex flex-wrap gap-3 items-end">
                {{-- Pilih Periode --}}
                <div>
                    <label class="block text-xs font-medium text-gray-500 mb-1">Periode</label>
                    <select id="rf_periode" onchange="rfOnChange(this.value)"
                            class="px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                        <optgroup label="Cepat">
                            <option value="range:month"   {{ $range==='month'   && !$month ? 'selected':'' }}>Bulan Ini</option>
                            <option value="range:3months" {{ $range==='3months' ? 'selected':'' }}>3 Bulan Terakhir</option>
                            <option value="range:6months" {{ $range==='6months' ? 'selected':'' }}>6 Bulan Terakhir</option>
                            <option value="range:1year"   {{ $range==='1year'   ? 'selected':'' }}>1 Tahun Terakhir</option>
                        </optgroup>
                        <optgroup label="Kuartal">
                            <option value="quarter:q1" {{ $range==='q1' ? 'selected':'' }}>Q1 (Jan – Mar)</option>
                            <option value="quarter:q2" {{ $range==='q2' ? 'selected':'' }}>Q2 (Apr – Jun)</option>
                            <option value="quarter:q3" {{ $range==='q3' ? 'selected':'' }}>Q3 (Jul – Sep)</option>
                            <option value="quarter:q4" {{ $range==='q4' ? 'selected':'' }}>Q4 (Okt – Des)</option>
                        </optgroup>
                        <optgroup label="Pilih Bulan">
                            @foreach(range(1, 12) as $m)
                            <option value="month:{{ $m }}" {{ ($range==='month' && $month==$m) ? 'selected':'' }}>
                                {{ \Carbon\Carbon::create(null, $m)->isoFormat('MMMM') }}
                            </option>
                            @endforeach
                        </optgroup>
                        <optgroup label="Rentang">
                            <option value="range:custom" {{ $range==='custom' ? 'selected':'' }}>Range Bulan...</option>
                        </optgroup>
                    </select>
                </div>

                {{-- Tahun (untuk bulan & kuartal) --}}
                <div id="rf_year_wrap">
                    <label class="block text-xs font-medium text-gray-500 mb-1">Tahun</label>
                    <select id="rf_year_sel" class="px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                        @for($y = now()->year; $y >= now()->year - 4; $y--)
                        <option value="{{ $y }}" {{ ($year ?? now()->year) == $y ? 'selected' : '' }}>{{ $y }}</option>
                        @endfor
                    </select>
                </div>

                {{-- Range Bulan (dari – s/d) --}}
                <div id="rf_custom_wrap" class="flex items-end gap-2" style="display:none">
                    <div>
                        <label class="block text-xs font-medium text-gray-500 mb-1">Dari</label>
                        <div class="flex gap-1">
                            <select name="from_month" id="rf_from_month"
                                    class="px-3 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                                @foreach(range(1,12) as $m)
                                <option value="{{ $m }}" {{ $fromMonth==$m ? 'selected':'' }}>
                                    {{ \Carbon\Carbon::create(null,$m)->isoFormat('MMM') }}
                                </option>
                                @endforeach
                            </select>
                            <select name="from_year" id="rf_from_year"
                                    class="px-3 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                                @for($y = now()->year; $y >= now()->year - 4; $y--)
                                <option value="{{ $y }}" {{ $fromYear==$y ? 'selected':'' }}>{{ $y }}</option>
                                @endfor
                            </select>
                        </div>
                    </div>
                    <span class="text-gray-400 pb-2.5 text-sm">–</span>
                    <div>
                        <label class="block text-xs font-medium text-gray-500 mb-1">Sampai</label>
                        <div class="flex gap-1">
                            <select name="to_month" id="rf_to_month"
                                    class="px-3 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                                @foreach(range(1,12) as $m)
                                <option value="{{ $m }}" {{ $toMonth==$m ? 'selected':'' }}>
                                    {{ \Carbon\Carbon::create(null,$m)->isoFormat('MMM') }}
                                </option>
                                @endforeach
                            </select>
                            <select name="to_year" id="rf_to_year"
                                    class="px-3 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                                @for($y = now()->year; $y >= now()->year - 4; $y--)
                                <option value="{{ $y }}" {{ $toYear==$y ? 'selected':'' }}>{{ $y }}</option>
                                @endfor
                            </select>
                        </div>
                    </div>
                </div>

                {{-- Zona --}}
                <div>
                    <label class="block text-xs font-medium text-gray-500 mb-1">Zona</label>
                    <select name="zone_id" class="px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                        <option value="">Semua Zona</option>
                        @foreach($zones as $zone)
                        <option value="{{ $zone->id }}" {{ $zoneId == $zone->id ? 'selected' : '' }}>{{ $zone->name }}</option>
                        @endforeach
                    </select>
                </div>

                <button type="submit" class="px-4 py-2.5 bg-gray-800 text-white text-sm font-medium rounded-xl hover:bg-gray-700 transition-colors">
                    <i class="fas fa-search mr-1"></i> Tampilkan
                </button>
                <a href="{{ route('reports.export', ['from' => $dateFrom->toDateString(), 'to' => $dateTo->toDateString()]) }}"
                   class="px-4 py-2.5 bg-green-600 text-white text-sm font-medium rounded-xl hover:bg-green-700 transition-colors">
                    <i class="fas fa-download mr-1"></i> Export CSV
                </a>
                <a href="{{ route('reports.export-pdf', ['from' => $dateFrom->toDateString(), 'to' => $dateTo->toDateString()]) }}" target="_blank"
                   class="px-4 py-2.5 bg-red-600 text-white text-sm font-medium rounded-xl hover:bg-red-700 transition-colors">
                    <i class="fas fa-file-pdf mr-1"></i> Export PDF
                </a>
            </div>
        </form>
    </div>
    <script>
    function rfOnChange(val) {
        const isMonth   = val.startsWith('month:');
        const isQuarter = val.startsWith('quarter:');
        const isCustom  = val === 'range:custom';
        document.getElementById('rf_year_wrap').style.display   = (isMonth || isQuarter) ? '' : 'none';
        document.getElementById('rf_custom_wrap').style.display = isCustom ? '' : 'none';
    }
    document.getElementById('rev-filter-form').addEventListener('submit', function () {
        const val = document.getElementById('rf_periode').value;
        if (val.startsWith('range:') && val !== 'range:custom') {
            document.getElementById('rf_range').value = val.replace('range:', '');
            document.getElementById('rf_month').value = '';
            document.getElementById('rf_year').value  = '';
        } else if (val.startsWith('quarter:')) {
            document.getElementById('rf_range').value = val.replace('quarter:', '');
            document.getElementById('rf_month').value = '';
            document.getElementById('rf_year').value  = document.getElementById('rf_year_sel').value;
        } else if (val.startsWith('month:')) {
            document.getElementById('rf_range').value = 'month';
            document.getElementById('rf_month').value = val.replace('month:', '');
            document.getElementById('rf_year').value  = document.getElementById('rf_year_sel').value;
        } else if (val === 'range:custom') {
            document.getElementById('rf_range').value = 'custom';
            document.getElementById('rf_month').value = '';
            document.getElementById('rf_year').value  = '';
        }
    });
    rfOnChange(document.getElementById('rf_periode').value);
    </script>

    <!-- Month Stats -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="stat-card">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm text-gray-500 mb-1">Total Pendapatan</p>
                    <p class="text-xl font-bold text-indigo-600">Rp {{ number_format($monthStats['revenue'], 0, ',', '.') }}</p>
                    <p class="text-xs text-gray-400 mt-1">{{ $periodLabel }}</p>
                </div>
                <div class="w-11 h-11 bg-indigo-100 rounded-xl flex items-center justify-center">
                    <i class="fas fa-coins text-indigo-600"></i>
                </div>
            </div>
        </div>
        <div class="stat-card">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm text-gray-500 mb-1">Cash</p>
                    <p class="text-xl font-bold text-green-600">Rp {{ number_format($monthStats['cash'], 0, ',', '.') }}</p>
                    <p class="text-xs text-gray-400 mt-1">{{ $periodLabel }}</p>
                </div>
                <div class="w-11 h-11 bg-green-100 rounded-xl flex items-center justify-center">
                    <i class="fas fa-money-bill-wave text-green-600"></i>
                </div>
            </div>
        </div>
        <div class="stat-card">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm text-gray-500 mb-1">Transfer</p>
                    <p class="text-xl font-bold text-blue-600">Rp {{ number_format($monthStats['transfer'], 0, ',', '.') }}</p>
                    <p class="text-xs text-gray-400 mt-1">{{ $periodLabel }}</p>
                </div>
                <div class="w-11 h-11 bg-blue-100 rounded-xl flex items-center justify-center">
                    <i class="fas fa-building-columns text-blue-600"></i>
                </div>
            </div>
        </div>
        <div class="stat-card">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm text-gray-500 mb-1">Doku</p>
                    <p class="text-xl font-bold text-amber-600">Rp {{ number_format($monthStats['doku'], 0, ',', '.') }}</p>
                    <p class="text-xs text-gray-400 mt-1">{{ $periodLabel }}</p>
                </div>
                <div class="w-11 h-11 bg-amber-100 rounded-xl flex items-center justify-center">
                    <i class="fas fa-credit-card text-amber-600"></i>
                </div>
            </div>
        </div>
    </div>

    @php
        $pieTotal = $monthStats['cash'] + $monthStats['transfer'] + $monthStats['doku'];
        $piePct   = fn($n) => $pieTotal > 0 ? round($n / $pieTotal * 100, 1) : 0;
        $methods  = [
            ['label' => 'Cash',     'value' => $monthStats['cash'],     'bar' => 'bg-emerald-500', 'text' => 'text-emerald-700', 'pct' => $piePct($monthStats['cash'])],
            ['label' => 'Transfer', 'value' => $monthStats['transfer'], 'bar' => 'bg-blue-500',    'text' => 'text-blue-700',    'pct' => $piePct($monthStats['transfer'])],
            ['label' => 'Doku',     'value' => $monthStats['doku'],     'bar' => 'bg-amber-500',   'text' => 'text-amber-700',   'pct' => $piePct($monthStats['doku'])],
        ];
    @endphp

    {{-- Pendapatan per Jenis Invoice --}}
    @php
        $typeTotal = array_sum($revenueByType);
        $typePct   = fn($n) => $typeTotal > 0 ? round($n / $typeTotal * 100, 1) : 0;
        $typeCards = [
            ['label' => 'Invoice Bulanan', 'sub' => 'Tagihan langganan',  'key' => 'bulanan',    'icon' => 'fa-calendar-alt', 'iconBg' => 'bg-indigo-100', 'iconText' => 'text-indigo-600', 'valText' => 'text-indigo-700', 'color' => '#6366f1'],
            ['label' => 'Pemasangan Baru', 'sub' => 'Invoice manual PSB', 'key' => 'psb',        'icon' => 'fa-plug',         'iconBg' => 'bg-purple-100', 'iconText' => 'text-purple-600', 'valText' => 'text-purple-700', 'color' => '#a855f7'],
            ['label' => 'Aktivasi Ulang',  'sub' => 'Invoice manual',     'key' => 'reaktivasi', 'icon' => 'fa-rotate',       'iconBg' => 'bg-blue-100',   'iconText' => 'text-blue-600',   'valText' => 'text-blue-700',   'color' => '#3b82f6'],
            ['label' => 'Manual Lainnya',  'sub' => 'Invoice manual',     'key' => 'lainnya',    'icon' => 'fa-ellipsis',     'iconBg' => 'bg-gray-100',   'iconText' => 'text-gray-500',   'valText' => 'text-gray-700',   'color' => '#6b7280'],
        ];
    @endphp
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        @foreach($typeCards as $tc)
        @php $val = $revenueByType[$tc['key']]; $pct = $typePct($val); @endphp
        <div id="type-card-{{ $tc['key'] }}"
             data-active-color="{{ $tc['color'] }}"
             onclick="showTypeChart('{{ $tc['key'] }}', '{{ $tc['label'] }}')"
             class="bg-white rounded-xl border border-gray-100 shadow-sm p-4 cursor-pointer select-none transition-shadow hover:shadow-md">
            <div class="flex items-center justify-between mb-3">
                <div class="w-10 h-10 {{ $tc['iconBg'] }} rounded-xl flex items-center justify-center shrink-0">
                    <i class="fas {{ $tc['icon'] }} {{ $tc['iconText'] }}"></i>
                </div>
                <span class="text-xs font-semibold {{ $tc['valText'] }} bg-gray-50 px-2 py-0.5 rounded-full">{{ $pct }}%</span>
            </div>
            <p class="text-xs text-gray-400 truncate">{{ $tc['sub'] }}</p>
            <p class="text-sm font-semibold text-gray-700 mt-0.5 truncate">{{ $tc['label'] }}</p>
            <p class="text-lg font-bold {{ $tc['valText'] }} mt-1 font-mono leading-tight">Rp {{ number_format($val, 0, ',', '.') }}</p>
            <p class="text-[10px] text-gray-400 mt-1">Klik untuk lihat grafik</p>
        </div>
        @endforeach
    </div>

    {{-- Panel grafik per jenis (hidden by default, muncul saat card diklik) --}}
    <div id="type-chart-panel" class="hidden bg-white rounded-xl shadow-sm border border-gray-100 p-5">
        <div class="flex items-center justify-between mb-4 flex-wrap gap-2">
            <div>
                <h3 class="font-semibold text-gray-800" id="type-chart-title">—</h3>
                <p class="text-xs text-gray-400">{{ $periodLabel }}</p>
            </div>
            <div class="flex items-center gap-5">
                <div class="flex flex-wrap gap-x-4 gap-y-1 text-xs">
                    <span class="flex items-center gap-1.5"><span class="inline-block w-5 h-0.5 rounded" style="background:#6366f1"></span><span class="text-gray-500">Total</span></span>
                    <span class="flex items-center gap-1.5"><span class="inline-block w-5 h-0.5 rounded" style="background:#10b981"></span><span class="text-gray-500">Cash</span></span>
                    <span class="flex items-center gap-1.5"><span class="inline-block w-5 h-0.5 rounded" style="background:#3b82f6"></span><span class="text-gray-500">Transfer</span></span>
                    <span class="flex items-center gap-1.5"><span class="inline-block w-5 h-0.5 rounded" style="background:#f59e0b"></span><span class="text-gray-500">Doku</span></span>
                </div>
                <button onclick="hideTypeChart()" class="text-gray-400 hover:text-gray-600 text-lg leading-none" title="Tutup grafik">&times;</button>
            </div>
        </div>
        <div style="position:relative;height:260px;width:100%">
            <canvas id="typeChart"></canvas>
        </div>
    </div>

    <!-- Pie Metode Pembayaran -->
    <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5">
        <div class="flex flex-col sm:flex-row gap-6">
            <div class="flex flex-col items-center justify-center shrink-0">
                <h3 class="font-semibold text-gray-800 mb-0.5 self-start">Metode Pembayaran</h3>
                <p class="text-xs text-gray-400 mb-3 self-start">{{ $periodLabel }}</p>
                <div style="width:440px;height:440px">
                    <canvas id="methodPieChart"></canvas>
                </div>
            </div>
            <div class="flex-1 flex flex-col justify-center space-y-5">
                @foreach($methods as $m)
                <div>
                    <div class="flex items-center justify-between text-base mb-1.5">
                        <span class="flex items-center gap-2 font-semibold text-gray-700">
                            <span class="w-3 h-3 rounded-full {{ $m['bar'] }} shrink-0"></span>
                            {{ $m['label'] }}
                        </span>
                        <span class="{{ $m['text'] }} font-bold text-lg">{{ $m['pct'] }}%</span>
                    </div>
                    <div class="w-full bg-gray-100 rounded-full h-2.5">
                        <div class="{{ $m['bar'] }} h-2.5 rounded-full" style="width:{{ $m['pct'] }}%"></div>
                    </div>
                    <p class="text-sm text-gray-500 mt-1 text-right font-mono font-semibold">Rp {{ number_format($m['value'], 0, ',', '.') }}</p>
                </div>
                @endforeach
                <p class="text-sm text-gray-400 pt-3 border-t border-gray-100">
                    Total: <span class="font-bold text-gray-800 text-base">Rp {{ number_format($pieTotal, 0, ',', '.') }}</span>
                </p>
            </div>
        </div>
    </div>

    <!-- Baris 2: Grafik Batang per Zona -->
    @if($byZone->count())
    <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5">
        <h3 class="font-semibold text-gray-800 mb-0.5">Pendapatan per Zona</h3>
        <p class="text-xs text-gray-400 mb-4">{{ $periodLabel }}</p>
        <div style="position:relative;height:280px;width:100%">
            <canvas id="zoneBarChart"></canvas>
        </div>
    </div>
    @endif

</div>
@endsection

@push('scripts')
<script>
// Pie chart metode pembayaran
(function () {
    const pieData  = [{{ $monthStats['cash'] }}, {{ $monthStats['transfer'] }}, {{ $monthStats['doku'] }}];
    const pieTotal = pieData.reduce((a, b) => a + b, 0);
    new Chart(document.getElementById('methodPieChart'), {
        type: 'pie',
        data: {
            labels: ['Cash', 'Transfer', 'Doku'],
            datasets: [{
                data: pieData,
                backgroundColor: ['rgba(16,185,129,0.85)', 'rgba(59,130,246,0.85)', 'rgba(245,158,11,0.85)'],
                borderColor:     ['rgba(16,185,129,1)',    'rgba(59,130,246,1)',    'rgba(245,158,11,1)'],
                borderWidth: 2,
            }]
        },
        options: {
            responsive: true,
            plugins: {
                legend: { display: false },
                tooltip: {
                    callbacks: {
                        label: ctx => {
                            const pct = pieTotal > 0 ? (ctx.parsed / pieTotal * 100).toFixed(1) : 0;
                            return ` ${ctx.label}: Rp ${ctx.parsed.toLocaleString('id-ID')} (${pct}%)`;
                        }
                    }
                }
            }
        }
    });
})();

const isSingleMonth = {{ $isSingleMonth ? 'true' : 'false' }};
const chartByType   = {!! json_encode($chartByType) !!};
const typeKeys      = ['bulanan', 'psb', 'reaktivasi', 'lainnya'];
let typeChartInst   = null;
let activeTypeKey   = null;

function lineOpts(color, dashed = false) {
    return {
        borderColor: color, backgroundColor: 'transparent',
        borderWidth: 2, borderDash: dashed ? [4, 3] : [],
        pointRadius: 3, pointBackgroundColor: '#fff',
        pointBorderColor: color, pointBorderWidth: 1.5,
        tension: 0.35, fill: false,
    };
}

function showTypeChart(key, label) {
    if (activeTypeKey === key) { hideTypeChart(); return; }
    activeTypeKey = key;

    typeKeys.forEach(k => {
        const card = document.getElementById('type-card-' + k);
        if (!card) return;
        card.style.boxShadow = k === key
            ? '0 0 0 2px ' + card.dataset.activeColor
            : '';
    });

    const panel = document.getElementById('type-chart-panel');
    panel.classList.remove('hidden');
    document.getElementById('type-chart-title').textContent = label;

    if (typeChartInst) { typeChartInst.destroy(); typeChartInst = null; }

    const data = chartByType[key] || [];
    typeChartInst = new Chart(document.getElementById('typeChart'), {
        type: 'line',
        data: {
            labels: data.map(d => d.label),
            datasets: [
                { ...lineOpts('rgba(99,102,241,0.9)'), label: 'Total',
                  data: data.map(d => d.cash + d.transfer + d.doku),
                  borderWidth: 2.5, backgroundColor: 'rgba(99,102,241,0.06)', fill: true },
                { ...lineOpts('rgba(16,185,129,0.9)'),       label: 'Cash',     data: data.map(d => d.cash) },
                { ...lineOpts('rgba(59,130,246,0.9)'),       label: 'Transfer', data: data.map(d => d.transfer) },
                { ...lineOpts('rgba(245,158,11,0.9)', true), label: 'Doku',     data: data.map(d => d.doku) },
            ]
        },
        options: {
            responsive: true, maintainAspectRatio: false,
            interaction: { mode: 'index', intersect: false },
            plugins: {
                legend: { display: false },
                tooltip: { callbacks: { label: c => c.dataset.label + ': Rp ' + c.raw.toLocaleString('id-ID') } }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    grid: { color: 'rgba(0,0,0,0.04)' },
                    ticks: { font: { size: 11 }, callback: v => isSingleMonth ? 'Rp ' + (v/1000).toFixed(0) + 'rb' : 'Rp ' + (v/1000000).toFixed(0) + 'jt' }
                },
                x: {
                    grid: { display: false },
                    ticks: { font: { size: isSingleMonth ? 9 : 11 }, maxRotation: isSingleMonth ? 45 : 0 }
                }
            }
        }
    });

    panel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
}

function hideTypeChart() {
    activeTypeKey = null;
    document.getElementById('type-chart-panel').classList.add('hidden');
    if (typeChartInst) { typeChartInst.destroy(); typeChartInst = null; }
    typeKeys.forEach(k => {
        const card = document.getElementById('type-card-' + k);
        if (card) card.style.boxShadow = '';
    });
}

// Grafik batang per zona
@if($byZone->count())
(function () {
    const zoneLabels  = {!! json_encode($byZone->pluck('zone_name')) !!};
    const zoneTotals  = {!! json_encode($byZone->pluck('total')->map(fn($v) => (float)$v)) !!};
    const zoneMax     = Math.max(...zoneTotals);

    const colors = zoneLabels.map((_, i) => {
        const palette = [
            'rgba(99,102,241,0.8)','rgba(16,185,129,0.8)','rgba(59,130,246,0.8)',
            'rgba(245,158,11,0.8)','rgba(239,68,68,0.8)', 'rgba(168,85,247,0.8)',
            'rgba(20,184,166,0.8)','rgba(251,146,60,0.8)','rgba(236,72,153,0.8)',
        ];
        return palette[i % palette.length];
    });

    new Chart(document.getElementById('zoneBarChart'), {
        type: 'bar',
        data: {
            labels: zoneLabels,
            datasets: [{
                label: 'Pendapatan',
                data: zoneTotals,
                backgroundColor: colors,
                borderColor: colors.map(c => c.replace('0.8', '1')),
                borderWidth: 1.5,
                borderRadius: 6,
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false },
                tooltip: {
                    callbacks: {
                        label: ctx => ` Rp ${ctx.parsed.y.toLocaleString('id-ID')}`
                    }
                }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    grid: { color: 'rgba(0,0,0,0.04)' },
                    ticks: { font: { size: 11 }, callback: v => 'Rp ' + (v/1000000).toFixed(0) + 'jt' }
                },
                x: { grid: { display: false }, ticks: { font: { size: 11 } } }
            }
        }
    });
})();
@endif
</script>
@endpush
