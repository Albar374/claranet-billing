@extends('layouts.app')
@section('title', 'Laporan Invoice Reseller')
@section('breadcrumb')
<a href="#" class="text-gray-400 hover:text-gray-600"><i class="fas fa-handshake mr-1"></i> Kemitraan</a>
<span class="mx-1 text-gray-300">/</span>
<span class="text-gray-700">Laporan Invoice Reseller</span>
@endsection

@push('styles')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
@endpush

@section('content')
<div class="space-y-5">

    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800"><i class="fas fa-chart-line text-blue-500 mr-2"></i>Laporan Invoice Reseller</h1>
            <p class="text-gray-500 text-sm mt-1">Ringkasan invoice per reseller — total, lunas, belum lunas, & grafik 12 bulan terakhir.</p>
        </div>
        <form method="GET" class="flex items-end gap-2 flex-wrap">
            <div>
                <label class="block text-[10px] uppercase tracking-wide text-gray-500 font-semibold mb-1">Dari</label>
                <input type="month" name="month_from" value="{{ $monthFrom }}"
                       class="px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>
            <div>
                <label class="block text-[10px] uppercase tracking-wide text-gray-500 font-semibold mb-1">Sampai</label>
                <input type="month" name="month_to" value="{{ $monthTo }}"
                       class="px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>
            <div>
                <label class="block text-[10px] uppercase tracking-wide text-gray-500 font-semibold mb-1">Reseller</label>
                <select name="reseller_id"
                        class="px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                    <option value="">— Semua Reseller —</option>
                    @foreach($resellers as $rs)
                    <option value="{{ $rs->id }}" @selected((int)$resellerId === (int)$rs->id)>{{ $rs->name }}</option>
                    @endforeach
                </select>
            </div>
            <button class="px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-lg hover:bg-blue-700">
                <i class="fas fa-filter mr-1"></i> Filter
            </button>
            @if($resellerId)
            <a href="{{ route('kemitraan.invoice-report', ['month_from'=>$monthFrom, 'month_to'=>$monthTo]) }}" class="px-3 py-2 text-sm text-gray-500 hover:text-gray-700">
                <i class="fas fa-times"></i> Reset
            </a>
            @endif
        </form>
    </div>

    {{-- Stats Cards --}}
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5">
            <div class="flex items-center justify-between mb-1">
                <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide">Total Invoice</p>
                <div class="w-9 h-9 rounded-lg bg-blue-50 flex items-center justify-center"><i class="fas fa-file-invoice text-blue-500"></i></div>
            </div>
            <p class="text-2xl font-bold text-gray-800">{{ number_format($stats['total'], 0, ',', '.') }}</p>
            <p class="text-xs text-gray-500 mt-1">@if($canSeeRevenue)Rp {{ number_format($stats['total_amount'], 0, ',', '.') }}@else @include('kemitraan._hidden-revenue') @endif</p>
        </div>
        <div class="bg-white rounded-xl border border-emerald-200 shadow-sm p-5">
            <div class="flex items-center justify-between mb-1">
                <p class="text-xs font-semibold text-emerald-700 uppercase tracking-wide">Lunas</p>
                <div class="w-9 h-9 rounded-lg bg-emerald-50 flex items-center justify-center"><i class="fas fa-circle-check text-emerald-500"></i></div>
            </div>
            <p class="text-2xl font-bold text-emerald-700">{{ number_format($stats['paid'], 0, ',', '.') }} <span class="text-sm font-medium text-emerald-500">/ {{ $stats['paid_pct'] }}%</span></p>
            <p class="text-xs text-emerald-600 mt-1 font-semibold">@if($canSeeRevenue)Rp {{ number_format($stats['paid_amount'], 0, ',', '.') }}@else @include('kemitraan._hidden-revenue') @endif</p>
        </div>
        <div class="bg-white rounded-xl border border-amber-200 shadow-sm p-5">
            <div class="flex items-center justify-between mb-1">
                <p class="text-xs font-semibold text-amber-700 uppercase tracking-wide">Belum Lunas</p>
                <div class="w-9 h-9 rounded-lg bg-amber-50 flex items-center justify-center"><i class="fas fa-clock text-amber-500"></i></div>
            </div>
            <p class="text-2xl font-bold text-amber-700">{{ number_format($stats['unpaid'], 0, ',', '.') }}</p>
            <p class="text-xs text-amber-600 mt-1 font-semibold">Rp {{ number_format($stats['unpaid_amount'], 0, ',', '.') }}</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5">
            <div class="flex items-center justify-between mb-1">
                <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide">Jumlah Reseller</p>
                <div class="w-9 h-9 rounded-lg bg-purple-50 flex items-center justify-center"><i class="fas fa-handshake text-purple-500"></i></div>
            </div>
            <p class="text-2xl font-bold text-gray-800">{{ $resellers->count() }}</p>
            <p class="text-xs text-gray-500 mt-1">Aktif di sistem</p>
        </div>
    </div>

    {{-- Breakdown Jenis Pembayaran --}}
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="px-5 py-3 border-b border-gray-100 flex items-center justify-between flex-wrap gap-2">
            <div>
                <h3 class="text-sm font-semibold text-gray-800"><i class="fas fa-credit-card text-emerald-500 mr-1.5"></i>Jenis Pembayaran Diterima</h3>
                <p class="text-xs text-gray-500 mt-0.5">Periode {{ \Carbon\Carbon::parse($monthFrom)->isoFormat('MMMM YYYY') }} — {{ \Carbon\Carbon::parse($monthTo)->isoFormat('MMMM YYYY') }} · {{ $resellerId ? 'Reseller terpilih' : 'Semua reseller' }}</p>
            </div>
            <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-emerald-50 text-emerald-700 text-xs font-semibold">
                @if($canSeeRevenue) Total: Rp {{ number_format($paymentsTotal, 0, ',', '.') }} @else <i class="fas fa-lock text-[9px]"></i> {{ number_format(array_sum(array_column($paymentsByMethod, 'count')), 0, ',', '.') }} transaksi @endif
            </span>
        </div>
        @if(empty($paymentsByMethod))
        <div class="px-5 py-10 text-center text-sm text-gray-400">
            <i class="fas fa-credit-card text-3xl text-gray-200 mb-2 block"></i>
            Belum ada pembayaran diterima di periode ini.
        </div>
        @else
        <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-5 gap-3 p-5">
            @php
                // Pakai static class map (Tailwind tidak parse class dinamis)
                $methodStyle = [
                    'cash'     => ['icon' => 'fa-money-bill-wave',  'card' => 'border-emerald-200 bg-emerald-50/40', 'badge' => 'bg-emerald-100 text-emerald-600', 'text' => 'text-emerald-700', 'bar_bg' => 'bg-emerald-100', 'bar' => 'bg-emerald-500'],
                    'transfer' => ['icon' => 'fa-building-columns', 'card' => 'border-blue-200 bg-blue-50/40',       'badge' => 'bg-blue-100 text-blue-600',       'text' => 'text-blue-700',       'bar_bg' => 'bg-blue-100',       'bar' => 'bg-blue-500'],
                    'doku'     => ['icon' => 'fa-wallet',           'card' => 'border-red-200 bg-red-50/40',         'badge' => 'bg-red-100 text-red-600',         'text' => 'text-red-700',         'bar_bg' => 'bg-red-100',         'bar' => 'bg-red-500'],
                    'midtrans' => ['icon' => 'fa-wallet',           'card' => 'border-cyan-200 bg-cyan-50/40',       'badge' => 'bg-cyan-100 text-cyan-600',       'text' => 'text-cyan-700',       'bar_bg' => 'bg-cyan-100',       'bar' => 'bg-cyan-500'],
                    'xendit'   => ['icon' => 'fa-wallet',           'card' => 'border-indigo-200 bg-indigo-50/40',   'badge' => 'bg-indigo-100 text-indigo-600',   'text' => 'text-indigo-700',   'bar_bg' => 'bg-indigo-100',   'bar' => 'bg-indigo-500'],
                ];
                $defaultStyle = ['icon' => 'fa-receipt', 'card' => 'border-gray-200 bg-gray-50/40', 'badge' => 'bg-gray-100 text-gray-600', 'text' => 'text-gray-700', 'bar_bg' => 'bg-gray-100', 'bar' => 'bg-gray-400'];
            @endphp
            @foreach($paymentsByMethod as $pm)
                @php
                    $s = $methodStyle[$pm['method']] ?? $defaultStyle;
                    if ($canSeeRevenue) {
                        $pct = $paymentsTotal > 0 ? round(($pm['total'] / $paymentsTotal) * 100, 1) : 0;
                    } else {
                        $cntAll = array_sum(array_column($paymentsByMethod, 'count'));
                        $pct = $cntAll > 0 ? round(($pm['count'] / $cntAll) * 100, 1) : 0;
                    }
                @endphp
                <div class="rounded-xl border p-4 hover:shadow-sm transition-shadow {{ $s['card'] }}">
                    <div class="flex items-center gap-2 mb-2">
                        <div class="w-8 h-8 rounded-lg flex items-center justify-center {{ $s['badge'] }}">
                            <i class="fas {{ $s['icon'] }} text-sm"></i>
                        </div>
                        <p class="text-xs font-semibold text-gray-700 uppercase tracking-wide">{{ $pm['label'] }}</p>
                    </div>
                    <p class="text-base font-bold text-gray-800">@if($canSeeRevenue)Rp {{ number_format($pm['total'], 0, ',', '.') }}@else @include('kemitraan._hidden-revenue') @endif</p>
                    <div class="flex items-center justify-between mt-1">
                        <span class="text-[11px] text-gray-500">{{ $pm['count'] }} transaksi</span>
                        <span class="text-[11px] font-semibold {{ $s['text'] }}">{{ $pct }}%</span>
                    </div>
                    <div class="mt-1.5 h-1 rounded-full overflow-hidden {{ $s['bar_bg'] }}">
                        <div class="h-full {{ $s['bar'] }}" style="width:{{ $pct }}%"></div>
                    </div>
                </div>
            @endforeach
        </div>
        @endif
    </div>

    {{-- Grafik --}}
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
        <div class="lg:col-span-2 bg-white rounded-xl border border-gray-200 shadow-sm p-5">
            <div class="flex items-center justify-between mb-4">
                <div>
                    <h3 class="text-sm font-semibold text-gray-800"><i class="fas fa-chart-area text-indigo-500 mr-1.5"></i>Grafik Invoice 12 Bulan Terakhir</h3>
                    <p class="text-xs text-gray-500 mt-0.5">Lunas vs belum lunas per bulan{{ $canSeeRevenue ? '' : ' (jumlah invoice)' }}{{ $resellerId ? ' — reseller terpilih' : '' }}.</p>
                </div>
            </div>
            <div style="height:320px"><canvas id="invoiceChart"></canvas></div>
        </div>
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5">
            <div class="mb-4">
                <h3 class="text-sm font-semibold text-gray-800"><i class="fas fa-chart-pie text-purple-500 mr-1.5"></i>Komposisi Pembayaran</h3>
                <p class="text-xs text-gray-500 mt-0.5">Distribusi per metode di periode{{ $canSeeRevenue ? '' : ' (jumlah transaksi)' }}.</p>
            </div>
            <div style="height:280px">
                @if(empty($paymentsByMethod))
                <div class="h-full flex items-center justify-center text-xs text-gray-400">
                    <i class="fas fa-chart-pie text-2xl mr-2 opacity-40"></i> Belum ada data
                </div>
                @else
                <canvas id="methodChart"></canvas>
                @endif
            </div>
        </div>
    </div>

    {{-- Table per Reseller --}}
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="px-5 py-3 border-b border-gray-100 flex items-center justify-between">
            <div>
                <h3 class="text-sm font-semibold text-gray-800"><i class="fas fa-list text-blue-500 mr-1.5"></i>Detail per Reseller</h3>
                <p class="text-xs text-gray-500 mt-0.5">Periode {{ \Carbon\Carbon::parse($monthFrom)->isoFormat('MMMM YYYY') }} — {{ \Carbon\Carbon::parse($monthTo)->isoFormat('MMMM YYYY') }}</p>
            </div>
            <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-blue-50 text-blue-700 text-xs font-semibold">
                <i class="fas fa-arrow-down-1-9 text-[10px]"></i> Diurutkan: Lunas {{ $canSeeRevenue ? 'terbesar' : 'terbanyak' }}
            </span>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-4 py-2.5 text-left text-xs font-semibold text-gray-500 uppercase">Reseller</th>
                        <th class="px-4 py-2.5 text-right text-xs font-semibold text-gray-500 uppercase">Total Invoice</th>
                        <th class="px-4 py-2.5 text-right text-xs font-semibold text-emerald-700 uppercase">Lunas</th>
                        <th class="px-4 py-2.5 text-right text-xs font-semibold text-amber-700 uppercase">Belum Lunas</th>
                        <th class="px-4 py-2.5 text-left text-xs font-semibold text-gray-500 uppercase w-40">% Lunas</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($rows as $row)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-2.5">
                            <a href="{{ route('kemitraan.invoices', ['reseller_id' => $row['id']]) }}" class="text-sm font-medium text-gray-800 hover:text-blue-600">
                                <i class="fas fa-handshake text-purple-400 text-xs mr-1"></i>{{ $row['name'] }}
                            </a>
                        </td>
                        <td class="px-4 py-2.5 text-right">
                            <div class="text-sm font-medium text-gray-800">{{ number_format($row['total'], 0, ',', '.') }}</div>
                            <div class="text-xs text-gray-400">@if($canSeeRevenue)Rp {{ number_format($row['total_amount'], 0, ',', '.') }}@else @include('kemitraan._hidden-revenue') @endif</div>
                        </td>
                        <td class="px-4 py-2.5 text-right">
                            <div class="text-sm font-semibold text-emerald-700">{{ number_format($row['paid'], 0, ',', '.') }}</div>
                            <div class="text-xs text-emerald-600 font-medium">@if($canSeeRevenue)Rp {{ number_format($row['paid_amount'], 0, ',', '.') }}@else @include('kemitraan._hidden-revenue') @endif</div>
                        </td>
                        <td class="px-4 py-2.5 text-right">
                            <div class="text-sm font-semibold text-amber-700">{{ number_format($row['unpaid'], 0, ',', '.') }}</div>
                            <div class="text-xs text-amber-600 font-medium">Rp {{ number_format($row['unpaid_amount'], 0, ',', '.') }}</div>
                        </td>
                        <td class="px-4 py-2.5">
                            <div class="flex items-center gap-2">
                                <div class="flex-1 h-2 rounded-full bg-gray-100 overflow-hidden">
                                    <div class="h-full bg-emerald-500 transition-all" style="width:{{ $row['paid_pct'] }}%"></div>
                                </div>
                                <span class="text-xs font-semibold text-gray-700 min-w-[40px] text-right">{{ $row['paid_pct'] }}%</span>
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="5" class="text-center py-12 text-gray-400">
                        <i class="fas fa-handshake text-4xl text-gray-200 mb-2 block"></i>Belum ada data reseller.
                    </td></tr>
                    @endforelse
                </tbody>
                @if(count($rows) > 0)
                <tfoot class="bg-gray-50 border-t-2 border-gray-200">
                    <tr>
                        <td class="px-4 py-2.5 text-sm font-bold text-gray-700">TOTAL</td>
                        <td class="px-4 py-2.5 text-right">
                            <div class="text-sm font-bold text-gray-800">{{ number_format($stats['total'], 0, ',', '.') }}</div>
                            <div class="text-xs text-gray-500 font-medium">@if($canSeeRevenue)Rp {{ number_format($stats['total_amount'], 0, ',', '.') }}@else @include('kemitraan._hidden-revenue') @endif</div>
                        </td>
                        <td class="px-4 py-2.5 text-right">
                            <div class="text-sm font-bold text-emerald-700">{{ number_format($stats['paid'], 0, ',', '.') }}</div>
                            <div class="text-xs text-emerald-600 font-bold">@if($canSeeRevenue)Rp {{ number_format($stats['paid_amount'], 0, ',', '.') }}@else @include('kemitraan._hidden-revenue') @endif</div>
                        </td>
                        <td class="px-4 py-2.5 text-right">
                            <div class="text-sm font-bold text-amber-700">{{ number_format($stats['unpaid'], 0, ',', '.') }}</div>
                            <div class="text-xs text-amber-600 font-bold">Rp {{ number_format($stats['unpaid_amount'], 0, ',', '.') }}</div>
                        </td>
                        <td class="px-4 py-2.5 text-xs font-bold text-gray-700">{{ $stats['paid_pct'] }}% lunas</td>
                    </tr>
                </tfoot>
                @endif
            </table>
        </div>
    </div>

</div>

@push('scripts')
<script>
(function () {
    const ctx = document.getElementById('invoiceChart');
    if (!ctx) return;

    const data = @json($monthlyData);
    const asMoney = @json((bool) $canSeeRevenue);
    const fmtVal = v => asMoney ? 'Rp ' + new Intl.NumberFormat('id-ID').format(v) : new Intl.NumberFormat('id-ID').format(v) + ' invoice';
    new Chart(ctx, {
        type: 'bar',
        data: {
            labels: data.map(d => d.label),
            datasets: [
                {
                    label: 'Lunas',
                    data: data.map(d => d.paid_amount),
                    backgroundColor: 'rgba(16, 185, 129, 0.85)',
                    borderColor: 'rgb(5, 150, 105)',
                    borderWidth: 1,
                    borderRadius: 6,
                },
                {
                    label: 'Belum Lunas',
                    data: data.map(d => d.unpaid_amount),
                    backgroundColor: 'rgba(245, 158, 11, 0.85)',
                    borderColor: 'rgb(217, 119, 6)',
                    borderWidth: 1,
                    borderRadius: 6,
                },
            ],
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            interaction: { mode: 'index', intersect: false },
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: {
                        callback: v => fmtVal(v),
                        font: { size: 11 },
                    },
                    grid: { color: 'rgba(229, 231, 235, 0.6)' },
                },
                x: {
                    grid: { display: false },
                    ticks: { font: { size: 11 } },
                },
            },
            plugins: {
                legend: { position: 'top', labels: { font: { size: 12 }, usePointStyle: true } },
                tooltip: {
                    callbacks: {
                        label: c => c.dataset.label + ': ' + fmtVal(c.parsed.y),
                    },
                },
            },
        },
    });

    // Pie chart komposisi pembayaran
    const pieCtx = document.getElementById('methodChart');
    if (pieCtx) {
        const methodData = @json($paymentsByMethod);
        if (methodData.length) {
            const colorMap = {
                cash: 'rgb(16, 185, 129)',
                transfer: 'rgb(59, 130, 246)',
                doku: 'rgb(239, 68, 68)',
                midtrans: 'rgb(6, 182, 212)',
                xendit: 'rgb(99, 102, 241)',
            };
            new Chart(pieCtx, {
                type: 'doughnut',
                data: {
                    labels: methodData.map(m => m.label),
                    datasets: [{
                        data: methodData.map(m => asMoney ? m.total : m.count),
                        backgroundColor: methodData.map(m => colorMap[m.method] || 'rgb(156, 163, 175)'),
                        borderWidth: 2,
                        borderColor: '#fff',
                    }],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    cutout: '60%',
                    plugins: {
                        legend: {
                            position: 'bottom',
                            labels: { font: { size: 11 }, padding: 10, usePointStyle: true, boxWidth: 8 },
                        },
                        tooltip: {
                            callbacks: {
                                label: c => c.label + ': ' + (asMoney ? 'Rp ' + new Intl.NumberFormat('id-ID').format(c.parsed) : new Intl.NumberFormat('id-ID').format(c.parsed) + ' transaksi'),
                            },
                        },
                    },
                },
            });
        }
    }
})();
</script>
@endpush
@endsection
