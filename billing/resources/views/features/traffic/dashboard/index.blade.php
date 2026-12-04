@extends('layouts.app')
@section('title', 'Trafik Uplink')
@section('breadcrumb')
<span class="text-gray-400">Monitoring</span>
<i class="fas fa-chevron-right text-gray-300 text-xs"></i>
<span class="text-gray-600">Trafik Uplink</span>
@endsection

@use('App\Http\Controllers\Features\TrafficDashboardController', 'TD')
@section('content')
@php
    $inp = 'px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white focus:outline-none focus:ring-2 focus:ring-blue-500';
@endphp
<div class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Trafik Uplink</h1>
            <p class="text-gray-500 text-sm mt-1">Pemakaian bandwidth uplink (WAN) per router &amp; POP: puncak, p95, tren, dan saran upgrade kapasitas.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            @if($setupUrl)
            <a href="{{ $setupUrl }}" class="inline-flex items-center gap-2 px-4 py-2.5 bg-white border border-gray-200 hover:bg-gray-50 text-gray-700 text-sm font-semibold rounded-xl"><i class="fas fa-gear"></i> Pengaturan Uplink</a>
            @endif
            @if($enabled)
            <a href="{{ route('traffic.export', array_filter(['pop' => $popId, 'status' => $statusFilter])) }}" class="inline-flex items-center gap-2 px-4 py-2.5 bg-green-600 hover:bg-green-700 text-white text-sm font-semibold rounded-xl"><i class="fas fa-file-excel"></i> Ekspor Excel</a>
            @endif
        </div>
    </div>

    @if(session('error'))
    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-sm flex items-center gap-2"><i class="fas fa-circle-exclamation"></i> {{ session('error') }}</div>
    @endif

    @if(!$enabled)
    <div class="bg-amber-50 border border-amber-200 text-amber-800 px-5 py-4 rounded-xl text-sm">
        <p class="font-semibold"><i class="fas fa-circle-info mr-1"></i> Monitoring Trafik Uplink sedang nonaktif.</p>
        <p class="mt-1">Aktifkan fitur dan daftarkan interface uplink di halaman Pengaturan Uplink. Data mulai terkumpul setiap menit setelah aktif.</p>
    </div>
    @else

    <div class="grid grid-cols-2 lg:grid-cols-6 gap-3">
        @foreach([
            ['Uplink Terdaftar', number_format($counts['total'], 0, ',', '.'), 'text-gray-800'],
            ['Kritis', number_format($counts['critical'], 0, ',', '.'), 'text-red-600'],
            ['Waspada', number_format($counts['warn'], 0, ',', '.'), 'text-amber-600'],
            ['Total Kapasitas', TD::mbps($capacity), 'text-gray-800'],
            ['Trafik Masuk Saat Ini', TD::mbps($currentRx), 'text-blue-600'],
            ['Trafik Keluar Saat Ini', TD::mbps($currentTx), 'text-emerald-600'],
        ] as [$label, $val, $cls])
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm px-4 py-3">
            <p class="text-xs text-gray-500">{{ $label }}</p>
            <p class="text-lg font-bold {{ $cls }}">{{ $val }}</p>
        </div>
        @endforeach
    </div>

    {{-- Saran upgrade --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <div class="px-5 py-3 border-b border-gray-100 flex items-center justify-between">
            <h2 class="font-semibold text-gray-800"><i class="fas fa-arrow-trend-up text-orange-500 mr-1"></i> Saran Upgrade</h2>
            <span class="text-xs text-gray-400">Berdasarkan p95 30 hari + tren 6 bulan, target utilisasi ≤ {{ TD::TARGET_PCT }}%</span>
        </div>
        @if(count($upgrades))
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                    <tr><th class="px-4 py-2 text-left">Uplink</th><th class="px-4 py-2 text-right">Kapasitas</th><th class="px-4 py-2 text-right">p95</th><th class="px-4 py-2 text-right">Proyeksi 6 bln</th><th class="px-4 py-2 text-right">Perkiraan Penuh</th><th class="px-4 py-2 text-right">Saran</th><th class="px-4 py-2 text-left">Alasan</th></tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach($upgrades as $r)
                    @php $i = $r['iface']; $s = $r['summary']; $a = $r['advice']; @endphp
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-2"><a href="{{ route('traffic.show', $i->id) }}" class="text-blue-600 hover:underline">{{ $i->label ?: $i->interface_name }}</a>
                            <span class="block text-xs text-gray-400">{{ $i->router->name ?? '-' }}{{ $i->pop ? ' · ' . $i->pop->name : '' }}</span></td>
                        <td class="px-4 py-2 text-right">{{ TD::mbps($s['capacity_mbps']) }}</td>
                        <td class="px-4 py-2 text-right">{{ TD::mbps($s['p95_mbps']) }} <span class="text-xs text-gray-400">({{ TD::pct($s['utilization_p95_pct']) }})</span></td>
                        <td class="px-4 py-2 text-right">{{ TD::mbps($a['projected_mbps']) }}</td>
                        <td class="px-4 py-2 text-right">{{ $s['days_to_full'] === null ? '-' : ($s['days_to_full'] <= 0 ? 'Sudah penuh' : '±' . $s['days_to_full'] . ' hari') }}</td>
                        <td class="px-4 py-2 text-right font-semibold text-orange-600">{{ $a['recommended_mbps'] ? TD::mbps($a['recommended_mbps']) : '-' }}</td>
                        <td class="px-4 py-2 text-xs text-gray-600">{{ implode(' · ', $a['reasons']) }}</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @else
        <p class="px-5 py-4 text-sm text-gray-500"><i class="fas fa-check-circle text-green-500 mr-1"></i> Belum ada uplink yang perlu di-upgrade.</p>
        @endif
    </div>

    {{-- Per POP --}}
    @if(count($pops))
    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <div class="px-5 py-3 border-b border-gray-100"><h2 class="font-semibold text-gray-800"><i class="fas fa-building text-blue-500 mr-1"></i> Per POP</h2></div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                    <tr><th class="px-4 py-2 text-left">POP</th><th class="px-4 py-2 text-right">Uplink</th><th class="px-4 py-2 text-right">Kapasitas</th><th class="px-4 py-2 text-right">Jumlah p95</th><th class="px-4 py-2 text-right">Puncak Tertinggi</th><th class="px-4 py-2 text-right">Penuh Tercepat</th><th class="px-4 py-2 text-left">Status</th></tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach($pops as $g)
                    @php $st = TD::status($g['status']); @endphp
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-2">@if($g['pop_id'])<a href="{{ route('traffic.pop', $g['pop_id']) }}" class="text-blue-600 hover:underline">{{ $g['name'] }}</a>@else{{ $g['name'] }}@endif</td>
                        <td class="px-4 py-2 text-right">{{ $g['count'] }}</td>
                        <td class="px-4 py-2 text-right">{{ $g['capacity'] > 0 ? TD::mbps($g['capacity']) : '-' }}</td>
                        <td class="px-4 py-2 text-right">{{ TD::mbps($g['p95']) }}</td>
                        <td class="px-4 py-2 text-right">{{ TD::mbps($g['peak']) }}</td>
                        <td class="px-4 py-2 text-right">{{ $g['min_days'] === null ? '-' : '±' . $g['min_days'] . ' hari' }}</td>
                        <td class="px-4 py-2"><span class="px-2 py-0.5 rounded-full text-xs font-semibold {{ $st['cls'] }}">{{ $st['label'] }}</span></td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
    @endif

    {{-- Semua uplink --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <div class="px-5 py-3 border-b border-gray-100 flex flex-wrap items-center justify-between gap-3">
            <h2 class="font-semibold text-gray-800"><i class="fas fa-gauge-high text-blue-500 mr-1"></i> Semua Uplink <span class="text-xs font-normal text-gray-400">(ringkasan 30 hari)</span></h2>
            <form method="GET" class="flex flex-wrap items-center gap-2">
                <select name="pop" class="{{ $inp }}">
                    <option value="">Semua POP</option>
                    @foreach($popOptions as $p)<option value="{{ $p->id }}" @selected($popId === (int) $p->id)>{{ $p->name }}</option>@endforeach
                </select>
                <select name="status" class="{{ $inp }}">
                    <option value="">Semua status</option>
                    @foreach(TD::STATUS as $k => $st)<option value="{{ $k }}" @selected($statusFilter === $k)>{{ $st['label'] }}</option>@endforeach
                </select>
                <button type="submit" class="px-3 py-2 bg-gray-800 text-white text-sm rounded-lg hover:bg-gray-700"><i class="fas fa-filter"></i></button>
            </form>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                    <tr>
                        <th class="px-4 py-2 text-left">Uplink</th><th class="px-4 py-2 text-left">POP</th>
                        <th class="px-4 py-2 text-right">Kapasitas</th><th class="px-4 py-2 text-right">Saat Ini (RX / TX)</th>
                        <th class="px-4 py-2 text-right">Rata-rata</th><th class="px-4 py-2 text-right">p95</th><th class="px-4 py-2 text-right">Puncak</th>
                        <th class="px-4 py-2 text-left" style="min-width:140px">Utilisasi p95</th><th class="px-4 py-2 text-right">Tren/bln</th>
                        <th class="px-4 py-2 text-right">Penuh</th><th class="px-4 py-2 text-left">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($rows as $r)
                    @php
                        $i = $r['iface']; $s = $r['summary']; $c = $r['current']; $st = TD::status($s['status']);
                        $u = $s['utilization_p95_pct'];
                        $bar = $s['status'] === 'critical' ? 'bg-red-500' : ($s['status'] === 'warn' ? 'bg-amber-500' : 'bg-green-500');
                    @endphp
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-2"><a href="{{ route('traffic.show', $i->id) }}" class="text-blue-600 hover:underline font-medium">{{ $i->label ?: $i->interface_name }}</a>
                            <span class="block text-xs text-gray-400">{{ $i->router->name ?? '-' }} · {{ $i->interface_name }}@if(isset($i->is_active) && !$i->is_active) · nonaktif @endif</span></td>
                        <td class="px-4 py-2">@if($i->pop)<a href="{{ route('traffic.pop', $i->pop->id) }}" class="hover:underline">{{ $i->pop->name }}</a>@else<span class="text-gray-400">-</span>@endif</td>
                        <td class="px-4 py-2 text-right">{{ TD::mbps($s['capacity_mbps']) }}</td>
                        <td class="px-4 py-2 text-right whitespace-nowrap">{{ $c ? TD::mbps($c['rx_mbps']) . ' / ' . TD::mbps($c['tx_mbps']) : '-' }}</td>
                        <td class="px-4 py-2 text-right">{{ TD::mbps($s['avg_mbps']) }}</td>
                        <td class="px-4 py-2 text-right">{{ TD::mbps($s['p95_mbps']) }}</td>
                        <td class="px-4 py-2 text-right">{{ TD::mbps($s['peak_mbps']) }}</td>
                        <td class="px-4 py-2">
                            @if($u !== null)
                            <div class="flex items-center gap-2"><div class="flex-1 h-2 bg-gray-100 rounded-full overflow-hidden"><div class="h-2 {{ $bar }}" style="width: {{ min(100, max(0, (float) $u)) }}%"></div></div><span class="text-xs w-12 text-right">{{ TD::pct($u) }}</span></div>
                            @else<span class="text-gray-400">-</span>@endif
                        </td>
                        <td class="px-4 py-2 text-right {{ (float) $s['trend_mbps_per_month'] > 0 ? 'text-orange-600' : 'text-gray-500' }}">{{ ((float) $s['trend_mbps_per_month'] > 0 ? '+' : '') . number_format((float) $s['trend_mbps_per_month'], 1, ',', '.') }}</td>
                        <td class="px-4 py-2 text-right">{{ $s['days_to_full'] === null ? '-' : '±' . $s['days_to_full'] . ' hr' }}</td>
                        <td class="px-4 py-2"><span class="px-2 py-0.5 rounded-full text-xs font-semibold {{ $st['cls'] }}">{{ $st['label'] }}</span></td>
                    </tr>
                    @empty
                    <tr><td colspan="11" class="px-4 py-8 text-center text-gray-400">Belum ada interface uplink terdaftar{{ $setupUrl ? ' — daftarkan di Pengaturan Uplink.' : '.' }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    @endif
</div>
@endsection
