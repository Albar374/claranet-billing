@extends('layouts.app')
@section('title', 'Trafik POP ' . $pop->name)
@section('breadcrumb')
<a href="{{ route('traffic.index') }}" class="text-gray-400 hover:text-gray-600"><i class="fas fa-gauge-high mr-1"></i> Trafik Uplink</a>
<span class="text-gray-300 mx-1">/</span><span class="text-gray-600">POP {{ $pop->name }}</span>
@endsection

@use('App\Http\Controllers\Features\TrafficDashboardController', 'TD')
@section('content')
@php $rangeLabel = TD::RANGES[$range][1]; @endphp
<div class="space-y-5">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">POP {{ $pop->name }}</h1>
            <p class="text-gray-500 text-sm mt-1">
                {{ count($rows) }} uplink · total kapasitas {{ $capacity > 0 ? TD::mbps($capacity) : '-' }}
                @if($profitUrl) · <a href="{{ $profitUrl }}" class="text-blue-600 hover:underline"><i class="fas fa-chart-column"></i> Laba POP</a>@endif
            </p>
        </div>
        <div class="flex flex-wrap gap-2">
            <div class="inline-flex rounded-xl border border-gray-200 bg-white overflow-hidden text-sm">
                @foreach(TD::RANGES as $k => $def)
                <a href="{{ route('traffic.pop', ['pop' => $pop->id, 'range' => $k]) }}" class="px-3 py-2 {{ $range === $k ? 'bg-gray-800 text-white' : 'text-gray-600 hover:bg-gray-50' }}">{{ $def[1] }}</a>
                @endforeach
            </div>
            <a href="{{ route('traffic.export', ['pop' => $pop->id]) }}" class="inline-flex items-center gap-2 px-4 py-2 bg-green-600 hover:bg-green-700 text-white text-sm font-semibold rounded-xl"><i class="fas fa-file-excel"></i> Ekspor</a>
        </div>
    </div>

    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <div class="px-5 py-3 border-b border-gray-100"><h2 class="font-semibold text-gray-800"><i class="fas fa-chart-area text-blue-500 mr-1"></i> Trafik Gabungan {{ $rangeLabel }} Terakhir</h2></div>
        @include('features.traffic.dashboard._chart', ['chartId' => 'trafficPopChart', 'series' => $series, 'capacityMbps' => $capacity > 0 ? $capacity : null, 'range' => $range])
    </div>

    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <div class="px-5 py-3 border-b border-gray-100"><h2 class="font-semibold text-gray-800"><i class="fas fa-list text-blue-500 mr-1"></i> Uplink POP Ini <span class="text-xs font-normal text-gray-400">(ringkasan {{ $rangeLabel }})</span></h2></div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                    <tr><th class="px-4 py-2 text-left">Uplink</th><th class="px-4 py-2 text-right">Kapasitas</th><th class="px-4 py-2 text-right">Saat Ini (RX / TX)</th><th class="px-4 py-2 text-right">p95</th><th class="px-4 py-2 text-right">Puncak</th><th class="px-4 py-2 text-right">Utilisasi p95</th><th class="px-4 py-2 text-right">Penuh</th><th class="px-4 py-2 text-left">Saran</th><th class="px-4 py-2 text-left">Status</th></tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($rows as $r)
                    @php $i = $r['iface']; $s = $r['summary']; $c = $r['current']; $a = $r['advice']; $st = TD::status($s['status']); @endphp
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-2"><a href="{{ route('traffic.show', ['interface' => $i->id, 'range' => $range]) }}" class="text-blue-600 hover:underline font-medium">{{ $i->label ?: $i->interface_name }}</a>
                            <span class="block text-xs text-gray-400">{{ $i->router->name ?? '-' }} · {{ $i->interface_name }}</span></td>
                        <td class="px-4 py-2 text-right">{{ TD::mbps($s['capacity_mbps']) }}</td>
                        <td class="px-4 py-2 text-right whitespace-nowrap">{{ $c ? TD::mbps($c['rx_mbps']) . ' / ' . TD::mbps($c['tx_mbps']) : '-' }}</td>
                        <td class="px-4 py-2 text-right">{{ TD::mbps($s['p95_mbps']) }}</td>
                        <td class="px-4 py-2 text-right">{{ TD::mbps($s['peak_mbps']) }}</td>
                        <td class="px-4 py-2 text-right">{{ TD::pct($s['utilization_p95_pct']) }}</td>
                        <td class="px-4 py-2 text-right">{{ $s['days_to_full'] === null ? '-' : '±' . $s['days_to_full'] . ' hari' }}</td>
                        <td class="px-4 py-2 text-xs">{{ $a === null ? 'Kapasitas belum diisi' : ($a['needed'] ? 'Upgrade ke ' . TD::mbps($a['recommended_mbps']) : 'Belum perlu') }}</td>
                        <td class="px-4 py-2"><span class="px-2 py-0.5 rounded-full text-xs font-semibold {{ $st['cls'] }}">{{ $st['label'] }}</span></td>
                    </tr>
                    @empty
                    <tr><td colspan="9" class="px-4 py-8 text-center text-gray-400">Belum ada uplink terdaftar untuk POP ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
