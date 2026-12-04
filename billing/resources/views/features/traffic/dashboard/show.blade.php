@extends('layouts.app')
@php $ifaceName = $iface->label ?: $iface->interface_name; @endphp
@section('title', 'Trafik ' . $ifaceName)
@section('breadcrumb')
<a href="{{ route('traffic.index') }}" class="text-gray-400 hover:text-gray-600"><i class="fas fa-gauge-high mr-1"></i> Trafik Uplink</a>
<span class="text-gray-300 mx-1">/</span><span class="text-gray-600">{{ $ifaceName }}</span>
@endsection

@use('App\Http\Controllers\Features\TrafficDashboardController', 'TD')
@section('content')
@php
    $st = TD::status($summary['status'] ?? null);
    $rangeLabel = TD::RANGES[$range][1];
@endphp
<div class="space-y-5">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">{{ $ifaceName }} <span class="ml-1 align-middle px-2 py-0.5 rounded-full text-xs font-semibold {{ $st['cls'] }}">{{ $st['label'] }}</span></h1>
            <p class="text-gray-500 text-sm mt-1">
                Router {{ $iface->router->name ?? '-' }} · interface <span class="font-mono">{{ $iface->interface_name }}</span>
                @if($iface->pop) · POP <a href="{{ route('traffic.pop', $iface->pop->id) }}" class="text-blue-600 hover:underline">{{ $iface->pop->name }}</a>@endif
                @if($profitUrl) · <a href="{{ $profitUrl }}" class="text-blue-600 hover:underline"><i class="fas fa-chart-column"></i> Laba POP</a>@endif
            </p>
        </div>
        <div class="inline-flex rounded-xl border border-gray-200 bg-white overflow-hidden text-sm">
            @foreach(TD::RANGES as $k => $def)
            <a href="{{ route('traffic.show', ['interface' => $iface->id, 'range' => $k]) }}" class="px-3 py-2 {{ $range === $k ? 'bg-gray-800 text-white' : 'text-gray-600 hover:bg-gray-50' }}">{{ $def[1] }}</a>
            @endforeach
        </div>
    </div>

    <div class="grid grid-cols-2 lg:grid-cols-6 gap-3">
        @foreach([
            ['Kapasitas', TD::mbps($summary['capacity_mbps'] ?? null), 'text-gray-800'],
            ['Saat Ini (RX / TX)', $current ? TD::mbps($current['rx_mbps']) . ' / ' . TD::mbps($current['tx_mbps']) : '-', 'text-blue-600'],
            ['Rata-rata ' . $rangeLabel, TD::mbps($summary['avg_mbps'] ?? null), 'text-gray-800'],
            ['p95 ' . $rangeLabel, TD::mbps($summary['p95_mbps'] ?? null), 'text-gray-800'],
            ['Puncak ' . $rangeLabel, TD::mbps($summary['peak_mbps'] ?? null), 'text-orange-600'],
            ['Utilisasi p95', TD::pct($summary['utilization_p95_pct'] ?? null), 'text-gray-800'],
        ] as [$label, $val, $cls])
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm px-4 py-3">
            <p class="text-xs text-gray-500">{{ $label }}</p>
            <p class="text-lg font-bold {{ $cls }}">{{ $val }}</p>
        </div>
        @endforeach
    </div>

    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <div class="px-5 py-3 border-b border-gray-100"><h2 class="font-semibold text-gray-800"><i class="fas fa-chart-area text-blue-500 mr-1"></i> Trafik {{ $rangeLabel }} Terakhir <span class="text-xs font-normal text-gray-400">({{ in_array($range, ['24h'], true) ? 'per sampel' : 'rata-rata per jam' }})</span></h2></div>
        @include('features.traffic.dashboard._chart', ['chartId' => 'trafficChart', 'series' => $series, 'capacityMbps' => $summary['capacity_mbps'] ?? null, 'range' => $range])
    </div>

    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <div class="px-5 py-3 border-b border-gray-100"><h2 class="font-semibold text-gray-800"><i class="fas fa-arrow-trend-up text-orange-500 mr-1"></i> Saran Upgrade <span class="text-xs font-normal text-gray-400">(30 hari)</span></h2></div>
        <div class="p-5 text-sm space-y-2">
            @if($advice === null)
                <p class="text-gray-500">Kapasitas kontrak uplink belum diisi — isi di Pengaturan Uplink agar utilisasi &amp; perkiraan penuh bisa dihitung.</p>
            @else
                <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
                    <div><p class="text-xs text-gray-500">p95 30 hari</p><p class="font-semibold">{{ TD::mbps($summary30['p95_mbps'] ?? null) }} ({{ TD::pct($summary30['utilization_p95_pct'] ?? null) }})</p></div>
                    <div><p class="text-xs text-gray-500">Tren</p><p class="font-semibold">{{ number_format((float) ($summary30['trend_mbps_per_month'] ?? 0), 1, ',', '.') }} Mbps/bulan</p></div>
                    <div><p class="text-xs text-gray-500">Proyeksi 6 bulan</p><p class="font-semibold">{{ TD::mbps($advice['projected_mbps']) }}</p></div>
                    <div><p class="text-xs text-gray-500">Perkiraan penuh</p><p class="font-semibold">{{ ($summary30['days_to_full'] ?? null) === null ? 'Tidak dalam waktu dekat' : '±' . $summary30['days_to_full'] . ' hari' }}</p></div>
                </div>
                @if($advice['needed'])
                <div class="mt-3 bg-orange-50 border border-orange-200 text-orange-800 rounded-xl px-4 py-3">
                    <p class="font-semibold"><i class="fas fa-triangle-exclamation mr-1"></i> Disarankan upgrade ke {{ TD::mbps($advice['recommended_mbps']) }}</p>
                    <p class="text-xs mt-1">{{ implode(' · ', $advice['reasons']) }}. Target utilisasi p95 setelah upgrade ≤ {{ TD::TARGET_PCT }}%.</p>
                </div>
                @else
                <p class="mt-3 text-green-700"><i class="fas fa-check-circle mr-1"></i> Kapasitas masih memadai.</p>
                @endif
            @endif
        </div>
    </div>
</div>
@endsection
