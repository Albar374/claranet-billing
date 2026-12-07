@extends('layouts.app')
@section('title', 'Perangkat IoT: ' . $device->name)
@section('breadcrumb')
<span class="text-gray-400">IoT</span>
<i class="fas fa-chevron-right text-gray-300 text-xs"></i>
<a href="{{ route('iot.devices.index') }}" class="text-gray-400 hover:text-gray-600">Perangkat</a>
<i class="fas fa-chevron-right text-gray-300 text-xs"></i>
<span class="text-gray-600">{{ $device->name }}</span>
@endsection

@section('content')
@php
    $V = \App\Support\Features\Iot\IotAdminView::class;
    $evTone = ['online' => 'bg-green-500', 'offline' => 'bg-red-500', 'command' => 'bg-blue-500', 'alert' => 'bg-amber-500', 'value' => 'bg-gray-400'];
@endphp
<div class="space-y-5">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800 flex items-center gap-2">
                <span class="inline-block w-3 h-3 rounded-full {{ $device->online ? 'bg-green-500' : 'bg-red-500' }}"></span>
                {{ $device->name }}
                @unless($device->is_active)<span class="px-2 py-0.5 rounded-full text-xs bg-gray-100 text-gray-600">Nonaktif</span>@endunless
            </h1>
            <p class="text-gray-500 text-sm mt-1">
                {{ $device->typeLabel() }} · {{ $device->account?->name ?? '-' }} ({{ $device->account?->driverLabel() ?? '-' }}) ·
                {{ $V::locationText($device, $names) }} · {{ $V::seenText($device) }}
            </p>
            <p class="text-xs text-gray-400 font-mono mt-0.5">{{ $device->external_id }}</p>
        </div>
        <div class="flex flex-wrap gap-2">
            @if($canControl && $device->controllable())
                @php
                    $cmdButtons = [
                        'on'     => ['Nyalakan', 'fa-power-off', 'bg-green-600 hover:bg-green-700 text-white'],
                        'off'    => ['Matikan', 'fa-power-off', 'bg-red-600 hover:bg-red-700 text-white'],
                        'reboot' => ['Reboot', 'fa-rotate', 'bg-white border border-gray-200 hover:bg-gray-50 text-gray-700'],
                    ];
                @endphp
                @foreach($cmdButtons as $act => [$lbl, $ic, $cls])
                <form method="POST" action="{{ route('iot.control.command', $device->id) }}"
                      onsubmit="return confirm(@js($lbl . ' perangkat ' . $device->name . '? Perangkat yang terhubung ke relay ini akan terpengaruh.'))">
                    @csrf
                    <input type="hidden" name="action" value="{{ $act }}">
                    <button @disabled(!$enabled || !$device->is_active) class="inline-flex items-center gap-2 px-4 py-2.5 text-sm font-semibold rounded-xl disabled:opacity-50 {{ $cls }}"><i class="fas {{ $ic }}"></i> {{ $lbl }}</button>
                </form>
                @endforeach
            @endif
            @if($canEdit)
            <a href="{{ route('iot.devices.edit', $device->id) }}" class="inline-flex items-center gap-2 px-4 py-2.5 bg-white border border-gray-200 hover:bg-gray-50 text-gray-700 text-sm font-semibold rounded-xl"><i class="fas fa-pen"></i> Ubah</a>
            @endif
        </div>
    </div>

    @include('features.iot._tabs')

    {{-- Nilai terkini --}}
    <div class="grid grid-cols-2 md:grid-cols-4 lg:grid-cols-6 gap-3">
        @forelse($metrics as $m)
        @php $val = $device->value($m); $tone = $V::tone($m, $val); @endphp
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4">
            <div class="text-xs text-gray-500 flex items-center gap-1"><i class="fas {{ $V::icon($m) }}"></i> {{ $V::label($m) }}</div>
            <div class="text-xl font-bold mt-1 {{ ['green' => 'text-green-600', 'red' => 'text-red-600', 'amber' => 'text-amber-600', 'blue' => 'text-gray-800', 'gray' => 'text-gray-400'][$tone] ?? 'text-gray-800' }}">{{ $V::format($m, $val) }}</div>
        </div>
        @empty
        <div class="col-span-full bg-white rounded-xl shadow-sm border border-gray-100 p-5 text-sm text-gray-400">Belum ada nilai dari perangkat ini.</div>
        @endforelse
    </div>

    {{-- Grafik --}}
    @if(count($metrics))
    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <div class="px-5 py-3 border-b border-gray-100 flex flex-wrap items-center justify-between gap-2">
            <h3 class="font-semibold text-gray-800"><i class="fas fa-chart-line text-blue-500 mr-1"></i> Grafik</h3>
            <div class="flex gap-1 text-xs">
                @foreach($V::RANGES as $rk => $rl)
                <a href="{{ route('iot.devices.show', ['device' => $device->id, 'range' => $rk]) }}" class="px-3 py-1.5 rounded-lg border {{ $range === $rk ? 'bg-blue-600 text-white border-blue-600' : 'bg-white border-gray-200 text-gray-600' }}">{{ $rl }}</a>
                @endforeach
            </div>
        </div>
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-4 p-4">
            @foreach($metrics as $m)
            <div class="border border-gray-100 rounded-lg">
                <div class="px-3 pt-2 text-xs font-semibold text-gray-600">{{ $V::label($m) }} @if($V::unit($m))<span class="text-gray-400">({{ $V::unit($m) }})</span>@endif</div>
                <div class="p-2" style="height: 200px"><canvas id="iotChart_{{ $m }}"></canvas></div>
                @if(!count($charts[$m] ?? []))<p class="px-3 pb-2 -mt-1 text-xs text-gray-400">Belum ada data pada rentang ini.</p>@endif
            </div>
            @endforeach
        </div>
    </div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
        {{-- Timeline --}}
        <div class="bg-white rounded-xl shadow-sm border border-gray-100">
            <div class="px-5 py-3 border-b border-gray-100"><h3 class="font-semibold text-gray-800"><i class="fas fa-timeline text-blue-500 mr-1"></i> Timeline</h3></div>
            <ul class="divide-y divide-gray-50 max-h-96 overflow-y-auto">
                @forelse($events as $e)
                <li class="px-5 py-2.5 text-sm flex gap-3">
                    <span class="mt-1.5 inline-block w-2 h-2 rounded-full flex-shrink-0 {{ $evTone[$e->type] ?? 'bg-gray-400' }}"></span>
                    <div class="min-w-0">
                        <div class="text-gray-700">{{ $e->message ?: (\App\Models\IotEvent::TYPES[$e->type] ?? $e->type) }}</div>
                        <div class="text-xs text-gray-400">{{ \App\Models\IotEvent::TYPES[$e->type] ?? $e->type }} · {{ $e->created_at?->format('d/m/Y H:i:s') }}</div>
                    </div>
                </li>
                @empty
                <li class="px-5 py-6 text-center text-sm text-gray-400">Belum ada kejadian.</li>
                @endforelse
            </ul>
        </div>

        <div class="space-y-4">
            {{-- Riwayat perintah --}}
            <div class="bg-white rounded-xl shadow-sm border border-gray-100">
                <div class="px-5 py-3 border-b border-gray-100"><h3 class="font-semibold text-gray-800"><i class="fas fa-terminal text-blue-500 mr-1"></i> Riwayat Perintah</h3></div>
                <ul class="divide-y divide-gray-50 max-h-64 overflow-y-auto">
                    @forelse($commands as $c)
                    <li class="px-5 py-2.5 text-sm flex items-center justify-between gap-2">
                        <div>
                            <span class="font-medium text-gray-700">{{ \App\Models\IotCommand::ACTIONS[$c->action] ?? $c->action }}</span>
                            <span class="text-xs text-gray-400">· {{ $c->user?->name ?? 'Sistem' }} · {{ $c->created_at?->format('d/m/Y H:i') }}</span>
                            @if($c->response)<div class="text-xs text-gray-400">{{ \Illuminate\Support\Str::limit($c->response, 120) }}</div>@endif
                        </div>
                        <span class="px-2 py-0.5 rounded-full text-xs {{ $c->status === 'ok' ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700' }}">{{ $c->status === 'ok' ? 'Berhasil' : 'Gagal' }}</span>
                    </li>
                    @empty
                    <li class="px-5 py-6 text-center text-sm text-gray-400">Belum ada perintah.</li>
                    @endforelse
                </ul>
            </div>

            @if(count($alerts))
            <div class="bg-white rounded-xl shadow-sm border border-gray-100">
                <div class="px-5 py-3 border-b border-gray-100"><h3 class="font-semibold text-gray-800"><i class="fas fa-bell text-amber-500 mr-1"></i> Peringatan Terakhir</h3></div>
                <ul class="divide-y divide-gray-50">
                    @foreach($alerts as $a)
                    <li class="px-5 py-2.5 text-sm flex items-center justify-between gap-2">
                        <div>
                            <div class="text-gray-700">{{ $a->message ?? ('Aturan #' . $a->rule_id) }}</div>
                            <div class="text-xs text-gray-400">{{ $a->started_at ? \Illuminate\Support\Carbon::parse($a->started_at)->format('d/m/Y H:i') : '-' }}</div>
                        </div>
                        <span class="px-2 py-0.5 rounded-full text-xs {{ $a->status === 'open' ? 'bg-red-100 text-red-700' : ($a->status === 'acknowledged' ? 'bg-amber-100 text-amber-700' : 'bg-green-100 text-green-700') }}">
                            {{ ['open' => 'Aktif', 'acknowledged' => 'Ditangani', 'resolved' => 'Pulih'][$a->status] ?? $a->status }}
                        </span>
                    </li>
                    @endforeach
                </ul>
            </div>
            @endif

            @if($device->notes)
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5 text-sm text-gray-600"><i class="fas fa-note-sticky text-gray-400 mr-1"></i> {{ $device->notes }}</div>
            @endif
        </div>
    </div>
</div>

@if(count($metrics))
@php
    $__binary = array_values(array_filter($metrics, fn ($m) => $V::isBinary($m)));
    $__units = collect($metrics)->mapWithKeys(fn ($m) => [$m => $V::unit($m)])->all();
@endphp
@push('scripts')
<script>
(function () {
    if (typeof Chart === 'undefined') return;
    const charts = @json($charts);
    const binary = @json($__binary);
    const units = @json((object) $__units);
    const longRange = @json($range !== '24h');
    const fmtT = t => {
        const d = new Date(t);
        if (isNaN(d)) return t;
        const p = n => String(n).padStart(2, '0');
        const day = p(d.getDate()) + '/' + p(d.getMonth() + 1);
        return longRange ? day + ' ' + p(d.getHours()) + ':00' : p(d.getHours()) + ':' + p(d.getMinutes());
    };
    Object.keys(charts).forEach(function (m) {
        const el = document.getElementById('iotChart_' + m);
        if (!el) return;
        const pts = charts[m] || [];
        const isBin = binary.includes(m);
        new Chart(el, {
            type: 'line',
            data: { labels: pts.map(p => fmtT(p.t)), datasets: [{
                label: m, data: pts.map(p => p.v), borderColor: '#3b82f6', backgroundColor: 'rgba(59,130,246,0.12)',
                fill: true, pointRadius: 0, borderWidth: 1.5, tension: isBin ? 0 : 0.2, stepped: isBin,
            }] },
            options: {
                responsive: true, maintainAspectRatio: false, animation: false,
                interaction: { mode: 'index', intersect: false },
                plugins: { legend: { display: false }, tooltip: { callbacks: { label: c => c.parsed.y.toLocaleString('id-ID', { maximumFractionDigits: 2 }) + (units[m] ? ' ' + units[m] : '') } } },
                scales: { x: { ticks: { maxTicksLimit: 8, autoSkip: true } }, y: isBin ? { min: 0, max: 1, ticks: { stepSize: 1 } } : { beginAtZero: false } },
            },
        });
    });
})();
</script>
@endpush
@endif
@endsection
