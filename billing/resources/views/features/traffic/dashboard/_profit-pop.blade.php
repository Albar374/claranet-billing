{{-- MONITORING TRAFIK UPLINK di detail Laba per POP (baca-saja). Variabel: $popId. Tampil hanya bila fitur aktif & user punya traffic.index. --}}
@php
    $__td = \App\Http\Controllers\Features\TrafficDashboardController::class;
    $__show = false;
    $__rows = [];
    try {
        if ((int) ($popId ?? 0) > 0 && class_exists(\App\Support\Features\Traffic\UplinkTraffic::class)
            && \App\Support\Features\Traffic\UplinkTraffic::enabled() && $__td::canView()) {
            $__rows = $__td::rows((int) $popId, 30, false);
            $__show = true;
        }
    } catch (\Throwable $e) {
        $__show = false;
    }
@endphp
@if($__show)
<div class="bg-white rounded-xl shadow-sm border border-gray-100">
    <div class="px-5 py-3 border-b border-gray-100 flex items-center justify-between">
        <h2 class="font-semibold text-gray-800"><i class="fas fa-gauge-high text-blue-500 mr-1"></i> Trafik Uplink POP <span class="text-xs font-normal text-gray-400">(30 hari)</span></h2>
        <a href="{{ route('traffic.pop', (int) $popId) }}" class="text-xs text-blue-600 hover:underline">Lihat grafik <i class="fas fa-arrow-right"></i></a>
    </div>
    @if(count($__rows))
    <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                <tr><th class="px-4 py-2 text-left">Uplink</th><th class="px-4 py-2 text-right">Kapasitas</th><th class="px-4 py-2 text-right">p95</th><th class="px-4 py-2 text-right">Utilisasi p95</th><th class="px-4 py-2 text-right">Penuh</th><th class="px-4 py-2 text-left">Saran</th><th class="px-4 py-2 text-left">Status</th></tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @foreach($__rows as $__r)
                @php $__s = $__r['summary']; $__a = $__r['advice']; $__st = $__td::status($__s['status']); @endphp
                <tr>
                    <td class="px-4 py-2"><a href="{{ route('traffic.show', $__r['iface']->id) }}" class="text-blue-600 hover:underline">{{ $__r['iface']->label ?: $__r['iface']->interface_name }}</a></td>
                    <td class="px-4 py-2 text-right">{{ $__td::mbps($__s['capacity_mbps']) }}</td>
                    <td class="px-4 py-2 text-right">{{ $__td::mbps($__s['p95_mbps']) }}</td>
                    <td class="px-4 py-2 text-right">{{ $__td::pct($__s['utilization_p95_pct']) }}</td>
                    <td class="px-4 py-2 text-right">{{ $__s['days_to_full'] === null ? '-' : '±' . $__s['days_to_full'] . ' hari' }}</td>
                    <td class="px-4 py-2 text-xs">{{ $__a === null ? '-' : ($__a['needed'] ? 'Upgrade ke ' . $__td::mbps($__a['recommended_mbps']) : 'Belum perlu') }}</td>
                    <td class="px-4 py-2"><span class="px-2 py-0.5 rounded-full text-xs font-semibold {{ $__st['cls'] }}">{{ $__st['label'] }}</span></td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @else
    <p class="px-5 py-4 text-sm text-gray-400">Belum ada uplink terdaftar untuk POP ini.</p>
    @endif
</div>
@endif
