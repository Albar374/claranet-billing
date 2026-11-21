@extends('layouts.app')
@section('title', 'Laporan Invoice')
@section('breadcrumb')
<span class="text-gray-400"><i class="fas fa-receipt mr-1"></i> Laporan Invoice</span>
@endsection

@section('content')
<div class="space-y-5">

    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Laporan Invoice</h1>
            <p class="text-gray-500 text-sm mt-1">Rekap tagihan per bulan berdasarkan periode</p>
        </div>
        <div class="flex gap-2">
            <a href="{{ route('reports.index') }}" class="inline-flex items-center gap-2 px-4 py-2.5 bg-white text-gray-700 text-sm font-medium rounded-xl border border-gray-200 hover:bg-gray-50 transition-colors">
                <i class="fas fa-coins"></i> Laporan Pendapatan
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
        <form method="GET" id="invoice-filter-form" class="flex items-center gap-2 flex-wrap">
            {{-- Hidden inputs — diisi JS sebelum submit --}}
            <input type="hidden" name="range" id="f_range">
            <input type="hidden" name="month" id="f_month">
            <input type="hidden" name="year"  id="f_year">

            <div class="shrink-0">
                <label class="block text-xs font-medium text-gray-500 mb-1">Bulan</label>
                <select id="f_periode" onchange="onPeriodeChange(this.value)"
                        class="px-3 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                    <optgroup label="Periode Cepat">
                        <option value="range:month"   {{ ($range==='month' && !$inputMonth)  ? 'selected':'' }}>Bulan Ini</option>
                        <option value="range:3months" {{ $range==='3months' ? 'selected':'' }}>3 Bulan Terakhir</option>
                        <option value="range:6months" {{ $range==='6months' ? 'selected':'' }}>6 Bulan Terakhir</option>
                        <option value="range:1year"   {{ $range==='1year'   ? 'selected':'' }}>1 Tahun Terakhir</option>
                    </optgroup>
                    <optgroup label="Pilih Bulan">
                        @foreach(range(1, 12) as $m)
                        <option value="month:{{ $m }}" {{ ($range==='month' && $inputMonth && $inputMonth==$m) ? 'selected':'' }}>
                            {{ \Carbon\Carbon::create(null, $m)->isoFormat('MMMM') }}
                        </option>
                        @endforeach
                    </optgroup>
                </select>
            </div>

            <div class="shrink-0" id="f_year_wrap">
                <label class="block text-xs font-medium text-gray-500 mb-1">Tahun</label>
                <select id="f_year_sel" class="px-3 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                    @for($y = now()->year; $y >= now()->year - 3; $y--)
                    <option value="{{ $y }}" {{ $year == $y ? 'selected' : '' }}>{{ $y }}</option>
                    @endfor
                </select>
            </div>

            <div class="shrink-0">
                <label class="block text-xs font-medium text-gray-500 mb-1">Status</label>
                <select name="status" class="px-3 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                    <option value="">Semua Status</option>
                    <option value="paid"   {{ $status === 'paid'   ? 'selected' : '' }}>Lunas</option>
                    <option value="unpaid" {{ $status === 'unpaid' ? 'selected' : '' }}>Belum Bayar</option>
                </select>
            </div>
            <div class="shrink-0">
                <label class="block text-xs font-medium text-gray-500 mb-1">Zona</label>
                <select name="zone_id" class="px-3 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                    <option value="">Semua Zona</option>
                    @foreach($zones as $zone)
                    <option value="{{ $zone->id }}" {{ $zoneId == $zone->id ? 'selected' : '' }}>{{ $zone->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="shrink-0 pt-5">
                <button type="submit" class="px-4 py-2.5 bg-gray-800 text-white text-sm font-medium rounded-xl hover:bg-gray-700 transition-colors">
                    <i class="fas fa-search mr-1"></i> Tampilkan
                </button>
            </div>
        </form>
    </div>
    <script>
    function onPeriodeChange(val) {
        document.getElementById('f_year_wrap').style.display = val.startsWith('month:') ? '' : 'none';
    }
    document.getElementById('invoice-filter-form').addEventListener('submit', function () {
        const val = document.getElementById('f_periode').value;
        if (val.startsWith('range:')) {
            document.getElementById('f_range').value = val.replace('range:', '');
            document.getElementById('f_month').value = '';
            document.getElementById('f_year').value  = '';
        } else {
            document.getElementById('f_range').value = 'month';
            document.getElementById('f_month').value = val.replace('month:', '');
            document.getElementById('f_year').value  = document.getElementById('f_year_sel').value;
        }
    });
    // Init: sembunyikan tahun jika aktif range, dan pre-fill hidden inputs
    (function () {
        const val = document.getElementById('f_periode').value;
        onPeriodeChange(val);
        // Pre-fill sesuai nilai server agar pagination & reload konsisten
        if (val.startsWith('range:')) {
            document.getElementById('f_range').value = val.replace('range:', '');
            document.getElementById('f_month').value = '';
            document.getElementById('f_year').value  = '';
        } else {
            document.getElementById('f_range').value = 'month';
            document.getElementById('f_month').value = val.replace('month:', '');
            document.getElementById('f_year').value  = document.getElementById('f_year_sel').value;
        }
    })();
    </script>

    <!-- Summary Cards -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="stat-card">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm text-gray-500 mb-1">Total Invoice</p>
                    <p class="text-3xl font-bold text-gray-800">{{ number_format($summary['total']) }}</p>
                    <p class="text-xs text-gray-400 mt-1">{{ $periodLabel }}</p>
                </div>
                <div class="w-11 h-11 bg-blue-100 rounded-xl flex items-center justify-center">
                    <i class="fas fa-receipt text-blue-600"></i>
                </div>
            </div>
        </div>
        <div class="stat-card">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm text-gray-500 mb-1">Lunas</p>
                    <p class="text-3xl font-bold text-green-600">{{ number_format($summary['paid']) }}</p>
                    <p class="text-xs text-gray-400 mt-1">Rp {{ number_format($summary['paid_amount'], 0, ',', '.') }}</p>
                </div>
                <div class="w-11 h-11 bg-green-100 rounded-xl flex items-center justify-center">
                    <i class="fas fa-check-circle text-green-600"></i>
                </div>
            </div>
        </div>
        <div class="stat-card">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm text-gray-500 mb-1">Belum Bayar</p>
                    <p class="text-3xl font-bold text-red-600">{{ number_format($summary['unpaid']) }}</p>
                    <p class="text-xs text-gray-400 mt-1">Rp {{ number_format($summary['unpaid_amount'], 0, ',', '.') }}</p>
                </div>
                <div class="w-11 h-11 bg-red-100 rounded-xl flex items-center justify-center">
                    <i class="fas fa-clock text-red-600"></i>
                </div>
            </div>
        </div>
        <div class="stat-card">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm text-gray-500 mb-1">Total Tagihan</p>
                    <p class="text-xl font-bold text-gray-800">Rp {{ number_format($summary['total_amount'], 0, ',', '.') }}</p>
                    <p class="text-xs text-gray-400 mt-1">Semua invoice</p>
                </div>
                <div class="w-11 h-11 bg-purple-100 rounded-xl flex items-center justify-center">
                    <i class="fas fa-coins text-purple-600"></i>
                </div>
            </div>
        </div>
    </div>

    <!-- Status Invoice + Rincian Invoice (berdampingan) -->
    <div class="grid grid-cols-1 lg:grid-cols-4 gap-5 items-start">

        <!-- Donut: Status Invoice -->
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5">
            <h3 class="font-semibold text-gray-800 mb-4">Status Invoice</h3>
            <div class="relative flex items-center justify-center">
                <canvas id="statusChart" height="220"></canvas>
                <div class="absolute text-center pointer-events-none" id="statusChartCenter">
                    <p class="text-2xl font-bold text-green-600" id="paidPct">—</p>
                    <p class="text-xs text-gray-400">sudah bayar</p>
                </div>
            </div>
            <div class="mt-3 grid grid-cols-2 gap-2 border-t border-gray-100 pt-3">
                @php
                    $totalStatus = $chartStatus['paid'] + $chartStatus['unpaid'];
                    $paidPct     = $totalStatus > 0 ? round($chartStatus['paid']   / $totalStatus * 100, 1) : 0;
                    $unpaidPct   = $totalStatus > 0 ? round($chartStatus['unpaid'] / $totalStatus * 100, 1) : 0;
                @endphp
                <div class="flex items-center gap-2 bg-green-50 rounded-lg px-3 py-2">
                    <span class="w-2.5 h-2.5 rounded-full bg-green-500 shrink-0"></span>
                    <div>
                        <p class="text-sm font-bold text-green-700">{{ $paidPct }}%</p>
                        <p class="text-[10px] text-gray-500">Sudah Bayar ({{ number_format($chartStatus['paid']) }})</p>
                    </div>
                </div>
                <div class="flex items-center gap-2 bg-red-50 rounded-lg px-3 py-2">
                    <span class="w-2.5 h-2.5 rounded-full bg-red-500 shrink-0"></span>
                    <div>
                        <p class="text-sm font-bold text-red-700">{{ $unpaidPct }}%</p>
                        <p class="text-[10px] text-gray-500">Belum Bayar ({{ number_format($chartStatus['unpaid']) }})</p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Rincian Invoice -->
        <div class="lg:col-span-3 bg-white rounded-xl shadow-sm border border-gray-100 p-5">
            <div class="flex items-center justify-between mb-4">
                <div>
                    <h3 class="font-semibold text-gray-800">Rincian Invoice</h3>
                    <p class="text-xs text-gray-400 mt-0.5">{{ $periodLabel }} &mdash; {{ number_format($invoices->total()) }} invoice</p>
                </div>
            </div>
            <div class="overflow-x-auto" x-data>
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b border-gray-100">
                            <th class="text-left text-xs font-semibold text-gray-500 uppercase tracking-wide pb-3 pr-4">No. Invoice</th>
                            <th class="text-left text-xs font-semibold text-gray-500 uppercase tracking-wide pb-3 pr-4">Pelanggan</th>
                            <th class="text-left text-xs font-semibold text-gray-500 uppercase tracking-wide pb-3 pr-4">Zona</th>
                            <th class="text-left text-xs font-semibold text-gray-500 uppercase tracking-wide pb-3 pr-4">Paket</th>
                            <th class="text-left text-xs font-semibold text-gray-500 uppercase tracking-wide pb-3 pr-4">Periode</th>
                            <th class="text-left text-xs font-semibold text-gray-500 uppercase tracking-wide pb-3 pr-4">Status</th>
                            <th x-show="$store.display.showTax" x-cloak class="text-right text-xs font-semibold text-gray-500 uppercase tracking-wide pb-3 pr-4 whitespace-nowrap">Harga Paket</th>
                            <th x-show="$store.display.showTax" x-cloak class="text-right text-xs font-semibold text-gray-500 uppercase tracking-wide pb-3 pr-4 whitespace-nowrap">PPN 11%</th>
                            <th x-show="$store.display.showTax" x-cloak class="text-right text-xs font-semibold text-gray-500 uppercase tracking-wide pb-3 pr-4 whitespace-nowrap">Biaya Admin</th>
                            <th class="text-right text-xs font-semibold text-gray-500 uppercase tracking-wide pb-3">Nominal</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200">
                        @forelse($invoices as $inv)
                        @php $rHargaPaket = ($inv->subtotal ?? 0) / 111 * 100; @endphp
                        <tr class="hover:bg-gray-50 transition-colors">
                            <td class="py-3 pr-4">
                                <a href="{{ $inv->is_manual ? route('invoices.manual.show', $inv) : route('invoices.show', $inv) }}" class="font-mono text-xs text-blue-600 hover:underline">
                                    {{ $inv->invoice_number }}
                                </a>
                            </td>
                            <td class="py-3 pr-4">
                                <p class="font-medium text-gray-800 text-xs">{{ $inv->customer?->name ?? '-' }}</p>
                                <p class="text-[11px] text-gray-400">{{ $inv->customer?->customer_id ?? '' }}</p>
                            </td>
                            <td class="py-3 pr-4 text-xs text-gray-600">{{ $inv->customer?->zone?->name ?? '-' }}</td>
                            <td class="py-3 pr-4 text-xs text-gray-600">{{ $inv->customer?->package?->name ?? '-' }}</td>
                            <td class="py-3 pr-4 text-xs text-gray-600 whitespace-nowrap">
                                {{ $inv->period_start?->isoFormat('MMM YYYY') ?? '-' }}
                            </td>
                            <td class="py-3 pr-4">
                                @php
                                    $badge = match($inv->status) {
                                        'paid'            => 'bg-green-100 text-green-700',
                                        'unpaid'          => 'bg-yellow-100 text-yellow-700',
                                        'overdue'         => 'bg-red-100 text-red-700',
                                        'cancelled'       => 'bg-gray-100 text-gray-500',
                                        'temporarily_off' => 'bg-blue-100 text-blue-700',
                                        default           => 'bg-gray-100 text-gray-600',
                                    };
                                    $label = match($inv->status) {
                                        'paid'            => 'Lunas',
                                        'unpaid'          => 'Belum Bayar',
                                        'overdue'         => 'Jatuh Tempo',
                                        'cancelled'       => 'Dibatalkan',
                                        'temporarily_off' => 'Off Sementara',
                                        default           => ucfirst($inv->status),
                                    };
                                @endphp
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-medium {{ $badge }}">
                                    {{ $label }}
                                </span>
                            </td>
                            <td x-show="$store.display.showTax" x-cloak class="py-3 pr-4 text-right text-xs font-mono text-gray-600 whitespace-nowrap">
                                Rp {{ number_format($rHargaPaket, 0, ',', '.') }}
                            </td>
                            <td x-show="$store.display.showTax" x-cloak class="py-3 pr-4 text-right text-xs font-mono text-orange-600 whitespace-nowrap">
                                Rp {{ number_format($rHargaPaket * 0.11, 0, ',', '.') }}
                            </td>
                            <td x-show="$store.display.showTax" x-cloak class="py-3 pr-4 text-right text-xs font-mono text-blue-600 whitespace-nowrap">
                                Rp {{ number_format($inv->admin_fee ?? 0, 0, ',', '.') }}
                            </td>
                            <td class="py-3 text-right text-xs font-semibold text-gray-800 whitespace-nowrap">
                                Rp {{ number_format($inv->total_amount, 0, ',', '.') }}
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td :colspan="$store.display.showTax ? 10 : 7" class="py-10 text-center text-gray-400 text-sm">Tidak ada invoice untuk periode ini.</td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if($invoices->hasPages())
            <div class="mt-4 flex items-center justify-between border-t border-gray-100 pt-4">
                <p class="text-xs text-gray-500">
                    Menampilkan {{ $invoices->firstItem() }}–{{ $invoices->lastItem() }} dari {{ number_format($invoices->total()) }} invoice
                </p>
                <div class="flex items-center gap-1">
                    @if($invoices->onFirstPage())
                        <span class="px-3 py-1.5 text-xs rounded-lg bg-gray-50 text-gray-300 cursor-not-allowed border border-gray-100">
                            <i class="fas fa-chevron-left"></i>
                        </span>
                    @else
                        <a href="{{ $invoices->previousPageUrl() }}" class="px-3 py-1.5 text-xs rounded-lg bg-white text-gray-600 border border-gray-200 hover:bg-gray-50 transition-colors">
                            <i class="fas fa-chevron-left"></i>
                        </a>
                    @endif

                    @foreach($invoices->getUrlRange(max(1, $invoices->currentPage()-2), min($invoices->lastPage(), $invoices->currentPage()+2)) as $page => $url)
                        @if($page == $invoices->currentPage())
                            <span class="px-3 py-1.5 text-xs rounded-lg bg-gray-800 text-white font-semibold">{{ $page }}</span>
                        @else
                            <a href="{{ $url }}" class="px-3 py-1.5 text-xs rounded-lg bg-white text-gray-600 border border-gray-200 hover:bg-gray-50 transition-colors">{{ $page }}</a>
                        @endif
                    @endforeach

                    @if($invoices->hasMorePages())
                        <a href="{{ $invoices->nextPageUrl() }}" class="px-3 py-1.5 text-xs rounded-lg bg-white text-gray-600 border border-gray-200 hover:bg-gray-50 transition-colors">
                            <i class="fas fa-chevron-right"></i>
                        </a>
                    @else
                        <span class="px-3 py-1.5 text-xs rounded-lg bg-gray-50 text-gray-300 cursor-not-allowed border border-gray-100">
                            <i class="fas fa-chevron-right"></i>
                        </span>
                    @endif
                </div>
            </div>
            @endif
        </div>

    </div>

    <!-- Bar: Invoice per Zona -->
    <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5">
        <h3 class="font-semibold text-gray-800 mb-4">Invoice per Zona</h3>
        <canvas id="zoneChart" height="120"></canvas>
    </div>

</div>
@endsection

@push('scripts')
<script>
// Donut: Status Invoice
(function () {
    const statusData = [{{ $chartStatus['paid'] }}, {{ $chartStatus['unpaid'] }}];
    const statusTotal = statusData.reduce((a, b) => a + b, 0);
    const paidPct = statusTotal > 0 ? (statusData[0] / statusTotal * 100).toFixed(1) : 0;
    document.getElementById('paidPct').textContent = paidPct + '%';

    new Chart(document.getElementById('statusChart'), {
        type: 'doughnut',
        data: {
            labels: ['Lunas', 'Belum Bayar'],
            datasets: [{
                data: statusData,
                backgroundColor: [
                    'rgba(34,197,94,0.8)',
                    'rgba(239,68,68,0.8)'
                ],
                borderColor: [
                    'rgba(34,197,94,1)',
                    'rgba(239,68,68,1)'
                ],
                borderWidth: 2,
            }]
        },
        options: {
            responsive: true,
            cutout: '65%',
            plugins: {
                legend: { position: 'bottom', labels: { padding: 16, font: { size: 12 } } },
                tooltip: {
                    callbacks: {
                        label: ctx => {
                            const pct = statusTotal > 0 ? (ctx.parsed / statusTotal * 100).toFixed(1) : 0;
                            return ` ${ctx.label}: ${ctx.parsed} invoice (${pct}%)`;
                        }
                    }
                }
            }
        }
    });
})();

// Bar: Per Zona
const zoneLabels = {!! json_encode($chartByZone->pluck('zone')) !!};
const zoneCounts = {!! json_encode($chartByZone->pluck('total')) !!};
const zoneAmounts = {!! json_encode($chartByZone->pluck('amount')->map(fn($v) => round($v / 1000000, 2))) !!};

new Chart(document.getElementById('zoneChart'), {
    type: 'bar',
    data: {
        labels: zoneLabels,
        datasets: [
            {
                label: 'Jumlah Invoice',
                data: zoneCounts,
                backgroundColor: zoneLabels.map((_, i) => [
                    'rgba(99,102,241,0.75)',
                    'rgba(16,185,129,0.75)',
                    'rgba(245,158,11,0.75)',
                    'rgba(239,68,68,0.75)',
                    'rgba(20,184,166,0.75)',
                    'rgba(236,72,153,0.75)',
                    'rgba(59,130,246,0.75)',
                    'rgba(251,146,60,0.75)',
                ][i % 8]),
                borderColor: zoneLabels.map((_, i) => [
                    'rgba(99,102,241,1)',
                    'rgba(16,185,129,1)',
                    'rgba(245,158,11,1)',
                    'rgba(239,68,68,1)',
                    'rgba(20,184,166,1)',
                    'rgba(236,72,153,1)',
                    'rgba(59,130,246,1)',
                    'rgba(251,146,60,1)',
                ][i % 8]),
                borderWidth: 2,
                borderRadius: 6,
                yAxisID: 'y',
            },
            {
                label: 'Total Tagihan (jt)',
                data: zoneAmounts,
                backgroundColor: 'rgba(100,116,139,0.15)',
                borderColor: 'rgba(100,116,139,0.9)',
                borderWidth: 2,
                borderRadius: 6,
                type: 'line',
                yAxisID: 'y2',
                tension: 0.3,
                pointRadius: 5,
                pointBackgroundColor: 'rgba(100,116,139,0.9)',
            }
        ]
    },
    options: {
        responsive: true,
        interaction: { mode: 'index', intersect: false },
        plugins: {
            legend: { position: 'bottom', labels: { padding: 16, font: { size: 12 } } },
        },
        scales: {
            y: {
                beginAtZero: true,
                position: 'left',
                ticks: { stepSize: 1, callback: v => v + ' inv' },
                grid: { drawOnChartArea: true },
            },
            y2: {
                beginAtZero: true,
                position: 'right',
                ticks: { callback: v => 'Rp ' + v + 'jt' },
                grid: { drawOnChartArea: false },
            }
        }
    }
});
</script>
@endpush
