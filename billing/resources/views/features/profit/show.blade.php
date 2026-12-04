@extends('layouts.app')
@section('title', 'Laba ' . $name)
@section('breadcrumb')
<a href="{{ route('profit.index', ['dimension' => $dimension, 'period' => $period, 'ex_tax' => $exTax ? 1 : 0]) }}" class="text-gray-400 hover:text-gray-600"><i class="fas fa-chart-column mr-1"></i> Laba per POP/Area</a>
<span class="text-gray-300 mx-1">/</span><span class="text-gray-600">{{ $name }}</span>
@endsection

@use('App\Support\Features\Profit\Profit')
@section('content')
@php
    $inp = 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500';
    $dimLabel = Profit::DIMENSIONS[$dimension];
    $profitCls = fn ($v) => $v < 0 ? 'text-red-600' : 'text-green-600';
    $margin = fn ($m) => $m === null ? '-' : number_format($m, 1, ',', '.') . '%';
@endphp
<div class="space-y-5">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">{{ $dimLabel }} {{ $name }}</h1>
            <p class="text-gray-500 text-sm mt-1">Laba-rugi {{ Profit::periodLabel($period) }}{{ $exTax ? ' · pendapatan tanpa PPN' : '' }}</p>
        </div>
        <form method="GET" class="flex flex-wrap items-end gap-2">
            <div><label class="block text-xs text-gray-500">Periode</label>
                <select name="period" class="{{ $inp }} bg-white">
                    @foreach($periods as $k => $v)<option value="{{ $k }}" @selected($period === $k)>{{ $v }}</option>@endforeach
                    @unless(isset($periods[$period]))<option value="{{ $period }}" selected>{{ Profit::periodLabel($period) }}</option>@endunless
                </select>
            </div>
            <input type="hidden" name="ex_tax" value="0">
            <label class="flex items-center gap-2 text-sm pb-2"><input type="checkbox" name="ex_tax" value="1" @checked($exTax) class="rounded"> Tanpa PPN</label>
            <button type="submit" class="px-3 py-2 bg-gray-800 text-white text-sm rounded-lg hover:bg-gray-700"><i class="fas fa-filter"></i></button>
        </form>
    </div>

    <div class="grid grid-cols-2 lg:grid-cols-6 gap-3">
        @foreach([
            ['Pelanggan Aktif', number_format($row['customers'], 0, ',', '.') . ' (' . number_format($row['paying'], 0, ',', '.') . ' bayar)', 'text-gray-800'],
            ['ARPU', Profit::rp($row['arpu']), 'text-gray-800'],
            ['Pendapatan', Profit::rp($row['revenue']), 'text-blue-600'],
            ['Total Biaya', Profit::rp($row['cost_total']), 'text-orange-600'],
            ['Laba', Profit::rp($row['profit']), $profitCls($row['profit'])],
            ['Margin', $margin($row['margin']), $profitCls($row['profit'])],
        ] as [$label, $val, $cls])
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm px-4 py-3">
            <p class="text-xs text-gray-500">{{ $label }}</p>
            <p class="text-lg font-bold {{ $cls }}">{{ $val }}</p>
        </div>
        @endforeach
    </div>

    @includeWhen($dimension === 'pop' && Route::has('traffic.index'), 'features.traffic.dashboard._profit-pop', ['popId' => $entityId]) {{-- MONITORING TRAFIK UPLINK --}}
    @includeWhen(Route::has('fixed-assets.index'), 'features.fixed-assets._profit-pop', ['dimension' => $dimension, 'entityId' => $entityId, 'period' => $period]) {{-- ASET TETAP & PENYUSUTAN --}}
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
        <div class="bg-white rounded-xl shadow-sm border border-gray-100">
            <div class="px-5 py-3 border-b border-gray-100"><h2 class="font-semibold text-gray-800"><i class="fas fa-list text-blue-500 mr-1"></i> Rincian Biaya</h2></div>
            <table class="w-full text-sm">
                <tbody class="divide-y divide-gray-100">
                    @foreach(Profit::COST_COLUMNS as $k => $label)
                    <tr><td class="px-5 py-2">{{ $label }}</td><td class="px-5 py-2 text-right">{{ Profit::rp($row['costs'][$k] ?? 0) }}</td></tr>
                    @endforeach
                    <tr class="bg-gray-50 font-semibold"><td class="px-5 py-2">Total Biaya</td><td class="px-5 py-2 text-right">{{ Profit::rp($row['cost_total']) }}</td></tr>
                </tbody>
            </table>
            <div class="px-5 py-3 border-t border-gray-100">
                <div class="flex items-center justify-between mb-2">
                    <p class="text-xs font-semibold text-gray-500 uppercase">Item biaya {{ $dimLabel }} ini</p>
                    @if($canManage && $entityId !== Profit::UNMAPPED)<a href="{{ route('profit.items.create', ['dimension' => $dimension, 'entity' => $entityId]) }}" class="text-xs text-blue-600 hover:underline"><i class="fas fa-plus mr-1"></i> Tambah</a>@endif
                </div>
                @forelse($items as $x)
                <div class="flex justify-between gap-2 text-sm py-1">
                    <span>@if($canManage)<a href="{{ route('profit.items.edit', $x['item']->id) }}" class="text-blue-600 hover:underline">{{ $x['item']->name }}</a>@else{{ $x['item']->name }}@endif
                        <span class="text-xs text-gray-400">{{ $x['item']->categoryLabel() }} · {{ $x['item']->sourceLabel() }}</span></span>
                    <span class="whitespace-nowrap">{{ Profit::rp($x['amount']) }}</span>
                </div>
                @empty
                <p class="text-sm text-gray-400">Belum ada item biaya.</p>
                @endforelse
            </div>
        </div>

        <div class="bg-white rounded-xl shadow-sm border border-gray-100">
            <div class="px-5 py-3 border-b border-gray-100"><h2 class="font-semibold text-gray-800"><i class="fas fa-chart-line text-blue-500 mr-1"></i> Tren 6 Bulan</h2></div>
            <div class="p-4" style="height: 240px"><canvas id="profitTrend"></canvas></div>
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                    <tr><th class="px-4 py-2 text-left">Bulan</th><th class="px-4 py-2 text-right">Pendapatan</th><th class="px-4 py-2 text-right">Biaya</th><th class="px-4 py-2 text-right">Laba</th><th class="px-4 py-2 text-right">Margin</th></tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach($trend as $tr)
                    <tr>
                        <td class="px-4 py-2">{{ $tr['label'] }}</td>
                        <td class="px-4 py-2 text-right">{{ Profit::rp($tr['revenue']) }}</td>
                        <td class="px-4 py-2 text-right">{{ Profit::rp($tr['cost_total']) }}</td>
                        <td class="px-4 py-2 text-right {{ $profitCls($tr['profit']) }}">{{ Profit::rp($tr['profit']) }}</td>
                        <td class="px-4 py-2 text-right">{{ $margin($tr['margin']) }}</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <div class="px-5 py-3 border-b border-gray-100"><h2 class="font-semibold text-gray-800"><i class="fas fa-users text-blue-500 mr-1"></i> Pembayaran Pelanggan Terbesar · {{ Profit::periodLabel($period) }}</h2></div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs uppercase text-gray-500"><tr><th class="px-4 py-2 text-left">Pelanggan</th><th class="px-4 py-2 text-right">Pembayaran</th></tr></thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($customers as $c)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-2">@if(Route::has('customers.show'))<a href="{{ route('customers.show', $c['id']) }}" class="text-blue-600 hover:underline">{{ $c['name'] }}</a>@else{{ $c['name'] }}@endif</td>
                        <td class="px-4 py-2 text-right">{{ Profit::rp($c['amount']) }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="2" class="px-4 py-6 text-center text-gray-400">Belum ada pembayaran di periode ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    const el = document.getElementById('profitTrend');
    if (!el || typeof Chart === 'undefined') return;
    const trend = @json($trend);
    const rp = v => 'Rp ' + Math.round(v).toLocaleString('id-ID');
    new Chart(el, {
        type: 'bar',
        data: {
            labels: trend.map(t => t.label),
            datasets: [
                { label: 'Pendapatan', data: trend.map(t => t.revenue), backgroundColor: 'rgba(59,130,246,0.6)' },
                { label: 'Biaya', data: trend.map(t => t.cost_total), backgroundColor: 'rgba(249,115,22,0.6)' },
                { label: 'Laba', type: 'line', data: trend.map(t => t.profit), borderColor: '#16a34a', backgroundColor: '#16a34a', tension: 0.3 },
            ],
        },
        options: {
            responsive: true, maintainAspectRatio: false,
            plugins: { tooltip: { callbacks: { label: c => c.dataset.label + ': ' + rp(c.parsed.y) } } },
            scales: { y: { ticks: { callback: v => rp(v) } } },
        },
    });
})();
</script>
@endpush
