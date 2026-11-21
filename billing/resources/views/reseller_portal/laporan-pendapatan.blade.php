@extends('layouts.reseller-portal')
@section('title', 'Laporan Pendapatan')
@section('header', 'Laporan Pendapatan')

@push('styles')
<style>
.chart-container { position: relative; }
</style>
@endpush

@section('content')
@php
    $monthOptions = [];
    for ($i = 11; $i >= 0; $i--) {
        $d = now()->subMonths($i);
        $monthOptions[$d->format('Y-m')] = $d->locale('id')->isoFormat('MMMM YYYY');
    }
    $pctNet  = $totalRevenue > 0 ? round($netRevenue / $totalRevenue * 100, 1) : 0;
    $pctPpn  = $totalRevenue > 0 ? round($totalPpn    / $totalRevenue * 100, 1) : 0;
    $pctBeban= $totalRevenue > 0 ? round($totalBeban  / $totalRevenue * 100, 1) : 0;
    $pctWd   = $netRevenueAllTime > 0 ? min(100, round($totalWithdrawnAllTime / $netRevenueAllTime * 100, 1)) : 0;
@endphp

<div class="space-y-5">

    {{-- Hero header dengan filter --}}
    <div class="bg-gradient-to-br from-slate-800 to-slate-900 rounded-2xl p-5 text-white">
        <div class="flex items-start justify-between flex-wrap gap-4">
            <div>
                <h1 class="text-xl font-bold">Laporan Pendapatan</h1>
                <p class="text-slate-400 text-sm mt-0.5">{{ $r->name }}</p>
                @if($preset !== 'semua')
                <span class="inline-block mt-2 px-2.5 py-1 bg-blue-500/20 text-blue-300 border border-blue-500/30 rounded-full text-xs font-medium">
                    <i class="fas fa-filter mr-1"></i>{{ $filterLabel }}
                </span>
                @else
                <span class="inline-block mt-2 px-2.5 py-1 bg-slate-700 text-slate-400 rounded-full text-xs">
                    Semua Waktu
                </span>
                @endif
            </div>

            {{-- Filter --}}
            <div x-data="{ showCustom: {{ $preset === 'custom' ? 'true' : 'false' }} }" class="flex flex-col gap-2 items-end">
                <div class="flex items-center gap-1.5 flex-wrap justify-end">
                    @foreach([
                        'semua'     => 'Semua',
                        'bulan_ini' => 'Bulan Ini',
                        '3_bulan'   => '3 Bulan',
                        'tahun_ini' => 'Tahun Ini',
                    ] as $key => $label)
                    <a href="{{ route('reseller.laporan.pendapatan', ['preset' => $key]) }}"
                       @click="showCustom = false"
                       class="px-3 py-1.5 rounded-lg text-xs font-medium border transition-colors
                              {{ $preset === $key && !in_array($preset, ['custom','bulan'])
                                 ? 'bg-white text-slate-800 border-white'
                                 : 'bg-transparent text-slate-300 border-slate-600 hover:border-slate-400 hover:text-white' }}">
                        {{ $label }}
                    </a>
                    @endforeach
                    <form method="GET" id="form-bulan">
                        <input type="hidden" name="preset" value="bulan">
                        <select name="month" onchange="document.getElementById('form-bulan').submit()"
                                class="px-2 py-1.5 rounded-lg text-xs font-medium border transition-colors cursor-pointer bg-transparent
                                       {{ $preset === 'bulan' ? 'text-white border-white' : 'text-slate-300 border-slate-600' }}">
                            <option value="" disabled {{ $preset !== 'bulan' ? 'selected' : '' }} class="text-gray-700">Pilih Bulan</option>
                            @foreach($monthOptions as $val => $lbl)
                            <option value="{{ $val }}" {{ $preset === 'bulan' && $month === $val ? 'selected' : '' }} class="text-gray-700">{{ $lbl }}</option>
                            @endforeach
                        </select>
                    </form>
                    <button type="button" @click="showCustom = !showCustom"
                            class="px-3 py-1.5 rounded-lg text-xs font-medium border transition-colors
                                   {{ $preset === 'custom' ? 'bg-white text-slate-800 border-white' : 'bg-transparent text-slate-300 border-slate-600 hover:border-slate-400 hover:text-white' }}">
                        <i class="fas fa-calendar-range mr-1"></i> Range
                    </button>
                </div>
                <div x-show="showCustom" x-cloak
                     x-transition:enter="transition ease-out duration-150"
                     x-transition:enter-start="opacity-0 -translate-y-1"
                     x-transition:enter-end="opacity-100 translate-y-0">
                    <form method="GET" class="flex items-center gap-2 bg-slate-700 border border-slate-600 rounded-lg px-3 py-2 shadow-sm">
                        <input type="hidden" name="preset" value="custom">
                        <label class="text-xs text-slate-400">Dari</label>
                        <input type="month" name="from" value="{{ $from ?? now()->format('Y-m') }}"
                               class="text-xs bg-slate-600 border border-slate-500 rounded px-2 py-1 text-white focus:outline-none focus:ring-1 focus:ring-blue-400">
                        <label class="text-xs text-slate-400">s/d</label>
                        <input type="month" name="to" value="{{ $to ?? now()->format('Y-m') }}"
                               class="text-xs bg-slate-600 border border-slate-500 rounded px-2 py-1 text-white focus:outline-none focus:ring-1 focus:ring-blue-400">
                        <button class="px-3 py-1 bg-blue-500 text-white rounded text-xs hover:bg-blue-600 transition-colors">Tampilkan</button>
                    </form>
                </div>
            </div>
        </div>

        {{-- 4 stat baris hero --}}
        <div class="grid grid-cols-2 md:grid-cols-4 gap-3 mt-5">
            <div class="bg-white/10 rounded-xl p-4">
                <p class="text-xs text-slate-400">Invoice Lunas</p>
                <p class="text-2xl font-bold text-white mt-1">{{ number_format($periodInvoiceCount) }}</p>
            </div>
            <div class="bg-white/10 rounded-xl p-4">
                <p class="text-xs text-slate-400">Pendapatan Bruto</p>
                <p class="text-xl font-bold text-green-400 font-mono mt-1">Rp {{ number_format($totalRevenue, 0, ',', '.') }}</p>
            </div>
            <div class="bg-white/10 rounded-xl p-4">
                <p class="text-xs text-slate-400">Pendapatan Bersih</p>
                <p class="text-xl font-bold text-emerald-300 font-mono mt-1">Rp {{ number_format($netRevenue, 0, ',', '.') }}</p>
                <p class="text-[10px] text-slate-500 mt-0.5">{{ $pctNet }}% dari bruto</p>
            </div>
            <div class="bg-white/10 rounded-xl p-4">
                <p class="text-xs text-slate-400">Saldo Tersedia</p>
                <p class="text-xl font-bold text-amber-400 font-mono mt-1">Rp {{ number_format($saldo, 0, ',', '.') }}</p>
                <p class="text-[10px] text-slate-500 mt-0.5">Akumulasi semua waktu</p>
            </div>
        </div>
    </div>

    {{-- Grafik tren bulanan --}}
    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-5">
        <div class="flex items-center justify-between mb-4">
            <div>
                <h2 class="font-semibold text-gray-800">Tren Pendapatan Bulanan</h2>
                <p class="text-xs text-gray-400 mt-0.5">
                    {{ $preset === 'semua' ? '12 bulan terakhir' : $filterLabel }}
                </p>
            </div>
            <div class="flex items-center gap-3 text-xs text-gray-500">
                <span class="flex items-center gap-1"><span class="w-3 h-1 bg-indigo-500 rounded inline-block"></span> Pendapatan</span>
                <span class="flex items-center gap-1"><span class="w-3 h-3 bg-emerald-400 rounded-full inline-block"></span> Invoice</span>
            </div>
        </div>
        <div class="chart-container" style="height: 220px">
            <canvas id="revenueChart"></canvas>
        </div>
    </div>

    {{-- Baris tengah: donut + breakdown + saldo progress --}}
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">

        {{-- Donut breakdown --}}
        <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-5 flex flex-col items-center">
            <h2 class="font-semibold text-gray-800 self-start mb-3">Komposisi Pendapatan</h2>
            <div style="width:180px; height:180px; position:relative">
                <canvas id="donutChart"></canvas>
                <div style="position:absolute;top:50%;left:50%;transform:translate(-50%,-50%);text-align:center;pointer-events:none">
                    <p class="text-[10px] text-gray-400 leading-none">Bersih</p>
                    <p class="text-base font-bold text-emerald-600 leading-tight">{{ $pctNet }}%</p>
                </div>
            </div>
            <div class="mt-4 space-y-1.5 w-full text-xs">
                <div class="flex items-center justify-between">
                    <span class="flex items-center gap-2"><span class="w-2.5 h-2.5 rounded-full bg-emerald-500 inline-block"></span> Bersih</span>
                    <span class="font-mono text-gray-700">{{ $pctNet }}%</span>
                </div>
                <div class="flex items-center justify-between">
                    <span class="flex items-center gap-2"><span class="w-2.5 h-2.5 rounded-full bg-amber-400 inline-block"></span> PPN {{ $ppnPercent }}%</span>
                    <span class="font-mono text-gray-700">{{ $pctPpn }}%</span>
                </div>
                @if($pctBeban > 0)
                <div class="flex items-center justify-between">
                    <span class="flex items-center gap-2"><span class="w-2.5 h-2.5 rounded-full bg-red-400 inline-block"></span> Beban</span>
                    <span class="font-mono text-gray-700">{{ $pctBeban }}%</span>
                </div>
                @endif
            </div>
        </div>

        {{-- Rincian beban (kolom 2 span) --}}
        <div class="lg:col-span-2 bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
            <div class="px-5 py-3 border-b border-gray-100 flex items-center justify-between">
                <h2 class="font-semibold text-gray-800">Rincian Pendapatan & Beban</h2>
                @if($preset !== 'semua')
                <span class="text-[10px] text-blue-600 bg-blue-50 px-2 py-0.5 rounded-full">{{ $filterLabel }}</span>
                @endif
            </div>
            <div class="divide-y divide-gray-50 text-sm">
                <div class="px-5 py-3 flex items-center justify-between">
                    <span class="text-gray-600 font-medium">Pendapatan Bruto</span>
                    <span class="font-mono font-semibold text-gray-800">Rp {{ number_format($totalRevenue, 0, ',', '.') }}</span>
                </div>
                <div class="px-5 py-2.5 flex items-center justify-between bg-amber-50/50">
                    <span class="text-gray-500 text-xs flex items-center gap-2 pl-3">
                        <span class="w-2 h-2 rounded-full bg-amber-400 inline-block"></span>
                        PPN {{ $ppnPercent }}%
                    </span>
                    <span class="font-mono text-amber-600 text-xs">&minus; Rp {{ number_format($totalPpn, 0, ',', '.') }}</span>
                </div>
                <div class="px-5 py-2 flex items-center justify-between bg-gray-50">
                    <span class="text-gray-500 text-xs italic">Setelah PPN</span>
                    <span class="font-mono text-gray-700 text-xs">Rp {{ number_format($afterPpnFull, 0, ',', '.') }}</span>
                </div>
                @foreach($govLines as $g)
                <div class="px-5 py-2.5 flex items-center justify-between">
                    <span class="text-gray-500 text-xs flex items-center gap-2 pl-3">
                        <span class="w-2 h-2 rounded-full bg-rose-400 inline-block"></span>
                        {{ $g['name'] }} ({{ rtrim(rtrim(number_format($g['percent'], 2, ',', '.'), '0'), ',') }}%)
                    </span>
                    <span class="font-mono text-rose-500 text-xs">&minus; Rp {{ number_format($g['amount'], 0, ',', '.') }}</span>
                </div>
                @endforeach
                <div class="px-5 py-2 flex items-center justify-between bg-gray-50">
                    <span class="text-gray-500 text-xs italic">Setelah Beban Pemerintah</span>
                    <span class="font-mono text-gray-700 text-xs">Rp {{ number_format($afterGov, 0, ',', '.') }}</span>
                </div>
                @forelse($deductions as $ded)
                <div class="px-5 py-2.5 flex items-center justify-between">
                    <span class="text-gray-500 text-xs flex items-center gap-2 pl-3">
                        <span class="w-2 h-2 rounded-full bg-red-400 inline-block"></span>
                        {{ $ded['name'] }} ({{ rtrim(rtrim(number_format($ded['percent'], 2, ',', '.'), '0'), ',') }}%)
                    </span>
                    <span class="font-mono text-red-500 text-xs">&minus; Rp {{ number_format($ded['amount'], 0, ',', '.') }}</span>
                </div>
                @empty
                <div class="px-5 py-2.5 text-gray-400 text-xs italic pl-8">Tidak ada beban tambahan</div>
                @endforelse
                @if($pph21Percent > 0)
                <div class="px-5 py-2 text-[11px] text-gray-400 italic text-right">
                    PPh 21 {{ rtrim(rtrim(number_format($pph21Percent, 2, ',', '.'), '0'), ',') }}% dipotong saat pencairan
                </div>
                @endif
                <div class="px-5 py-3 flex items-center justify-between bg-emerald-50">
                    <span class="text-emerald-800 font-semibold">Pendapatan Bersih</span>
                    <span class="font-mono font-bold text-emerald-700">Rp {{ number_format($netRevenue, 0, ',', '.') }}</span>
                </div>
            </div>

            {{-- Saldo progress bar --}}
            <div class="px-5 py-4 border-t border-gray-100 bg-gray-50/50">
                <div class="flex items-center justify-between mb-2">
                    <p class="text-xs font-semibold text-gray-600">Progres Pencairan (All-Time)</p>
                    <p class="text-xs text-gray-500">
                        Rp {{ number_format($totalWithdrawnAllTime, 0, ',', '.') }}
                        / Rp {{ number_format($netRevenueAllTime, 0, ',', '.') }}
                    </p>
                </div>
                <div class="w-full bg-gray-200 rounded-full h-3 overflow-hidden">
                    <div class="h-3 rounded-full bg-gradient-to-r from-emerald-400 to-emerald-600 transition-all"
                         style="width: {{ $pctWd }}%"></div>
                </div>
                <div class="flex justify-between text-[10px] text-gray-400 mt-1">
                    <span>Sudah dicairkan {{ $pctWd }}%</span>
                    <span class="text-amber-600 font-semibold">Sisa Rp {{ number_format($saldo, 0, ',', '.') }}</span>
                </div>
            </div>

            <div class="px-5 py-3 border-t border-gray-100">
                <a href="{{ route('reseller.saldo') }}"
                   class="inline-flex items-center gap-2 px-4 py-2 bg-emerald-600 text-white rounded-lg text-xs font-medium hover:bg-emerald-700 transition-colors">
                    <i class="fas fa-wallet"></i> Ajukan Pencairan
                </a>
            </div>
        </div>
    </div>

    {{-- Riwayat Pencairan --}}
    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="px-5 py-3 border-b border-gray-100 flex items-center justify-between">
            <h2 class="font-semibold text-gray-800 flex items-center gap-2">
                <i class="fas fa-clock-rotate-left text-blue-500"></i> Riwayat Pencairan
            </h2>
            <span class="text-xs text-gray-400">{{ $withdrawals->count() }} transaksi &middot;
                <span class="text-blue-700 font-semibold">Rp {{ number_format($totalWithdrawn, 0, ',', '.') }}</span>
            </span>
        </div>
        @if($withdrawals->isEmpty())
        <div class="flex flex-col items-center justify-center py-12 text-gray-400">
            <i class="fas fa-clock-rotate-left text-3xl mb-2 opacity-30"></i>
            <p class="text-sm">Belum ada riwayat pencairan.</p>
        </div>
        @else
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 border-b border-gray-200">
                    <tr>
                        <th class="px-5 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Tanggal Pengajuan</th>
                        <th class="px-5 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Keterangan</th>
                        <th class="px-5 py-2 text-center text-xs font-semibold text-gray-500 uppercase">Status</th>
                        <th class="px-5 py-2 text-right text-xs font-semibold text-gray-500 uppercase">Jumlah</th>
                        <th class="px-5 py-2 text-center text-xs font-semibold text-gray-500 uppercase">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach($withdrawals as $wd)
                    @php
                        [$stBg, $stText, $stLabel] = match($wd->status) {
                            'completed'  => ['bg-emerald-100', 'text-emerald-700', 'Selesai'],
                            'rejected'   => ['bg-red-100',     'text-red-600',     'Ditolak'],
                            'processing' => ['bg-blue-100',    'text-blue-700',    'Di Proses'],
                            default      => ['bg-amber-100',   'text-amber-700',   'Menunggu'],
                        };
                    @endphp
                    <tr class="hover:bg-gray-50">
                        <td class="px-5 py-3 text-gray-600 whitespace-nowrap text-xs">
                            {{ $wd->created_at->locale('id')->isoFormat('D MMM YYYY') }}
                        </td>
                        <td class="px-5 py-3 text-gray-500 text-xs max-w-xs truncate">{{ $wd->notes ?: '—' }}</td>
                        <td class="px-5 py-3 text-center">
                            <span class="inline-block px-2 py-0.5 rounded-full text-[11px] font-semibold {{ $stBg }} {{ $stText }}">{{ $stLabel }}</span>
                        </td>
                        <td class="px-5 py-3 text-right font-mono font-semibold text-gray-800">
                            Rp {{ number_format($wd->amount, 0, ',', '.') }}
                        </td>
                        <td class="px-5 py-3 text-center">
                            @if($wd->status === 'pending')
                            <a href="{{ route('reseller.saldo.surat', $wd) }}" target="_blank"
                               class="inline-flex items-center gap-1 text-xs px-2.5 py-1 rounded-lg bg-gray-100 text-gray-600 hover:bg-gray-200">
                                <i class="fas fa-file-alt text-[10px]"></i> Surat
                            </a>
                            @elseif($wd->status === 'completed')
                            <a href="{{ route('reseller.saldo.kwitansi', $wd) }}" target="_blank"
                               class="inline-flex items-center gap-1 text-xs px-2.5 py-1 rounded-lg bg-emerald-50 text-emerald-700 hover:bg-emerald-100">
                                <i class="fas fa-receipt text-[10px]"></i> Kwitansi
                            </a>
                            @else
                            <span class="text-xs text-gray-400">—</span>
                            @endif
                        </td>
                    </tr>
                    @endforeach
                </tbody>
                <tfoot class="bg-gray-50 border-t-2 border-gray-300">
                    <tr>
                        <td colspan="3" class="px-5 py-2.5 text-right text-xs font-semibold text-gray-500 uppercase">Total Periode</td>
                        <td class="px-5 py-2.5 text-right font-mono font-bold text-gray-800">
                            Rp {{ number_format($totalWithdrawn, 0, ',', '.') }}
                        </td>
                        <td></td>
                    </tr>
                </tfoot>
            </table>
        </div>
        @endif
    </div>

</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {

    // ── Tren pendapatan bar+line ──────────────────────────────────────────
    var labels   = @json($chartLabels);
    var revData  = @json($chartRevData);
    var cntData  = @json($chartCntData);

    var ctx1 = document.getElementById('revenueChart');
    if (ctx1) {
        new Chart(ctx1, {
            data: {
                labels: labels,
                datasets: [
                    {
                        type: 'bar',
                        label: 'Pendapatan (Rp)',
                        data: revData,
                        backgroundColor: 'rgba(99, 102, 241, 0.15)',
                        borderColor:     'rgba(99, 102, 241, 0.8)',
                        borderWidth: 1.5,
                        borderRadius: 4,
                        yAxisID: 'y',
                    },
                    {
                        type: 'line',
                        label: 'Invoice Lunas',
                        data: cntData,
                        borderColor:     'rgba(52, 211, 153, 0.9)',
                        backgroundColor: 'rgba(52, 211, 153, 0.15)',
                        borderWidth: 2,
                        pointRadius: 3,
                        pointBackgroundColor: 'rgba(52, 211, 153, 1)',
                        tension: 0.3,
                        fill: false,
                        yAxisID: 'y2',
                    },
                ],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        callbacks: {
                            label: function (ctx) {
                                if (ctx.dataset.yAxisID === 'y') {
                                    return ' Rp ' + ctx.raw.toLocaleString('id-ID');
                                }
                                return ' ' + ctx.raw + ' invoice';
                            },
                        },
                    },
                },
                scales: {
                    x: { grid: { display: false }, ticks: { font: { size: 10 } } },
                    y: {
                        position: 'left',
                        grid: { color: 'rgba(0,0,0,0.05)' },
                        ticks: {
                            font: { size: 10 },
                            callback: v => 'Rp ' + (v >= 1000000 ? (v/1000000).toFixed(1) + 'jt' : v.toLocaleString('id-ID')),
                        },
                    },
                    y2: {
                        position: 'right',
                        grid: { drawOnChartArea: false },
                        ticks: { font: { size: 10 }, stepSize: 1 },
                    },
                },
            },
        });
    }

    // ── Donut komposisi ───────────────────────────────────────────────────
    var ctx2 = document.getElementById('donutChart');
    var totalRev = {{ $totalRevenue }};
    var ppnAmt   = {{ $totalPpn }};
    var govAmt   = {{ $govTotal }};
    var bebanAmt = {{ $totalBeban }};
    var netAmt   = Math.max(0, totalRev - ppnAmt - govAmt - bebanAmt);

    if (ctx2 && totalRev > 0) {
        new Chart(ctx2, {
            type: 'doughnut',
            data: {
                labels: ['Bersih', 'PPN', 'Beban Pemerintah', 'Beban Reseller'],
                datasets: [{
                    data: [netAmt, ppnAmt, govAmt, bebanAmt],
                    backgroundColor: [
                        'rgba(52, 211, 153, 0.85)',
                        'rgba(251, 191, 36, 0.85)',
                        'rgba(244, 63, 94, 0.85)',
                        'rgba(248, 113, 113, 0.85)',
                    ],
                    borderWidth: 2,
                    borderColor: '#fff',
                    hoverOffset: 4,
                }],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                cutout: '70%',
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        callbacks: {
                            label: function (ctx) {
                                return ' Rp ' + ctx.raw.toLocaleString('id-ID');
                            },
                        },
                    },
                },
            },
        });
    } else if (ctx2) {
        // placeholder jika tidak ada data
        new Chart(ctx2, {
            type: 'doughnut',
            data: {
                datasets: [{ data: [1], backgroundColor: ['#e5e7eb'], borderWidth: 0 }],
            },
            options: { responsive: true, maintainAspectRatio: false, cutout: '70%', plugins: { legend: { display: false }, tooltip: { enabled: false } } },
        });
    }
});
</script>
@endpush
