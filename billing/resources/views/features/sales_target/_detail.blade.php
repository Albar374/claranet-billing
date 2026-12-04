{{-- Detail capaian satu sales (dipakai halaman admin sales-targets.show & portal sales "Target Saya"). Butuh $detail, $areas (opsional). --}}
@php
    $r = $detail['row'];
    $f = $r['funnel'];
    $areas = $areas ?? [];
    $bar = fn ($pct) => $pct === null ? 'bg-gray-200' : ($pct >= 100 ? 'bg-green-500' : ($pct >= 70 ? 'bg-blue-500' : ($pct >= 40 ? 'bg-yellow-500' : 'bg-red-500')));
    $P = \App\Support\Features\SalesTarget\SalesPerformance::class;
    $maxTrend = max(1, collect($detail['trend'])->max(fn ($t) => max($t['customers'], $t['target_customers'])));
@endphp
<div class="space-y-4">
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
        @foreach([
            ['Pelanggan Baru', number_format($r['customers']) . ($r['target_customers'] ? ' / ' . number_format($r['target_customers']) : ''), $r['pct_customers'], $r['target_customers'] > 0],
            ['MRC Baru', $P::rp($r['mrc']), $r['pct_mrc'], $r['target_mrc'] > 0],
            ['Lead', number_format($f['leads']) . ($r['target_leads'] ? ' / ' . number_format($r['target_leads']) : ''), $r['pct_leads'], $r['target_leads'] > 0],
            ['Skor Capaian', $r['score'] !== null ? $P::pct($r['score']) : 'Tanpa target', $r['score'], $r['score'] !== null],
        ] as [$label, $val, $pct, $show])
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm px-4 py-3">
            <p class="text-xs text-gray-500">{{ $label }}</p>
            <p class="text-lg font-bold text-gray-800">{{ $val }}</p>
            @if($show)
            <div class="h-1.5 bg-gray-100 rounded-full mt-1"><div class="h-1.5 rounded-full {{ $bar($pct) }}" style="width: {{ min(100, (float) $pct) }}%"></div></div>
            <p class="text-[11px] text-gray-400 mt-0.5">{{ $P::pct($pct) }}{{ $label === 'MRC Baru' ? ' dari ' . $P::rp($r['target_mrc']) : '' }}</p>
            @endif
        </div>
        @endforeach
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
        {{-- Funnel --}}
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5">
            <h3 class="font-semibold text-gray-800 mb-3"><i class="fas fa-filter text-blue-500 mr-1"></i> Funnel Lead</h3>
            @php $top = max(1, $f['leads'], $f['closed']); @endphp
            @foreach([
                ['Lead masuk', $f['leads'], 'bg-blue-200'],
                ['Ditindaklanjuti', $f['followed'], 'bg-blue-300'],
                ['Request / Survei', $f['requests'], 'bg-blue-500'],
                ['Terpasang', $f['closed'], 'bg-green-500'],
            ] as [$label, $n, $cls])
            <div class="mb-2">
                <div class="flex justify-between text-xs text-gray-600"><span>{{ $label }}</span><span class="font-semibold">{{ number_format($n) }}</span></div>
                <div class="h-3 bg-gray-100 rounded mt-0.5"><div class="h-3 rounded {{ $cls }}" style="width: {{ round($n / $top * 100) }}%"></div></div>
            </div>
            @endforeach
            <p class="text-xs text-gray-500 mt-2">Konversi lead → terpasang: <b>{{ $P::pct($f['conversion']) }}</b>{{ $f['cancelled'] ? ' · ' . $f['cancelled'] . ' lead batal' : '' }}</p>
            <p class="text-[11px] text-gray-400 mt-1">Terpasang = pelanggan baru bulan ini (bisa berasal dari lead bulan sebelumnya).</p>
        </div>

        {{-- Tren --}}
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5">
            <h3 class="font-semibold text-gray-800 mb-3"><i class="fas fa-chart-column text-blue-500 mr-1"></i> 6 Bulan Terakhir</h3>
            <div class="flex items-end gap-2 h-32">
                @foreach($detail['trend'] as $t)
                <div class="flex-1 flex flex-col items-center justify-end h-full" title="{{ $t['label'] }}: {{ $t['customers'] }} pelanggan{{ $t['target_customers'] ? ' / target ' . $t['target_customers'] : '' }} · {{ $P::rp($t['mrc']) }}">
                    <span class="text-[10px] text-gray-600 font-semibold">{{ $t['customers'] }}</span>
                    <div class="w-full relative flex items-end justify-center" style="height: 80%">
                        @if($t['target_customers'])
                        <div class="absolute w-full border-t-2 border-dashed border-red-300" style="bottom: {{ round($t['target_customers'] / $maxTrend * 100) }}%"></div>
                        @endif
                        <div class="w-3/4 rounded-t {{ $t['target_customers'] && $t['customers'] >= $t['target_customers'] ? 'bg-green-500' : 'bg-blue-500' }}" style="height: {{ max(2, round($t['customers'] / $maxTrend * 100)) }}%"></div>
                    </div>
                    <span class="text-[10px] text-gray-400 mt-1">{{ $t['label'] }}</span>
                </div>
                @endforeach
            </div>
            <p class="text-[11px] text-gray-400 mt-2">Garis putus-putus merah = target pelanggan baru bulan itu.</p>
        </div>
    </div>

    {{-- Pelanggan baru --}}
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm">
        <div class="px-5 py-3 border-b border-gray-100 flex items-center justify-between">
            <h3 class="font-semibold text-gray-800"><i class="fas fa-user-plus text-green-500 mr-1"></i> Pelanggan Baru {{ $P::periodLabel($detail['period']) }}</h3>
            <span class="text-sm text-gray-500">{{ $detail['customers']->count() }} pelanggan</span>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                    <tr>
                        <th class="px-4 py-2 text-left">Tgl Gabung</th>
                        <th class="px-4 py-2 text-left">Pelanggan</th>
                        <th class="px-4 py-2 text-left">Paket</th>
                        <th class="px-4 py-2 text-right">MRC</th>
                        <th class="px-4 py-2 text-left">Area</th>
                        <th class="px-4 py-2 text-center">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($detail['customers'] as $c)
                    <tr>
                        <td class="px-4 py-2 text-gray-600 whitespace-nowrap">{{ $c->join_date ? \Carbon\Carbon::parse($c->join_date)->format('d/m/Y') : '—' }}</td>
                        <td class="px-4 py-2"><span class="font-medium text-gray-800">{{ $c->name }}</span> <span class="text-xs text-gray-400">{{ $c->customer_id }}</span></td>
                        <td class="px-4 py-2 text-gray-600">{{ $c->package_name ?? '—' }}</td>
                        <td class="px-4 py-2 text-right">{{ $P::rp($c->price) }}</td>
                        <td class="px-4 py-2 text-gray-600">{{ $c->zone_id ? ($areas[$c->zone_id] ?? '—') : '—' }}</td>
                        <td class="px-4 py-2 text-center">
                            <span class="px-2 py-0.5 rounded-full text-xs {{ $c->status === 'active' ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-500' }}">{{ $c->status === 'active' ? 'Aktif' : ($c->status ?: '—') }}</span>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="6" class="px-5 py-6 text-center text-gray-400">Belum ada pelanggan baru di bulan ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
