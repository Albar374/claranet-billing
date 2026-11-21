@extends('incidents.public._layout')
@section('title', 'Status Layanan')

@section('content')
    {{-- Status keseluruhan --}}
    <div class="{{ $overall[1] }} rounded-2xl p-5 text-white flex items-center gap-4 shadow-sm">
        <i class="fas {{ $overall[2] }} text-3xl"></i>
        <div>
            <p class="text-lg font-bold">{{ $overall[0] }}</p>
            <p class="text-xs opacity-90">Diperbarui {{ $generated->isoFormat('D MMM YYYY, HH:mm') }}</p>
        </div>
    </div>

    {{-- Insiden aktif --}}
    @foreach($active as $inc)
    <a href="{{ route('status.incident', $inc) }}" class="block bg-white rounded-2xl border border-gray-100 shadow-sm p-5 hover:shadow-md transition">
        <div class="flex flex-wrap items-center gap-2">
            <span class="text-xs font-semibold px-2 py-0.5 rounded-full {{ $inc->severityBadge() }}">{{ $inc->severityLabel() }}</span>
            <span class="text-xs font-semibold px-2 py-0.5 rounded-full {{ $inc->statusBadge() }}">{{ $inc->statusLabel() }}</span>
        </div>
        <p class="font-semibold text-gray-800 mt-2">{{ $inc->title }}</p>
        <p class="text-xs text-gray-500 mt-1"><i class="fas fa-map-location-dot mr-1"></i>{{ $inc->areaSummary(5) }}</p>
        <p class="text-xs text-gray-400 mt-1">
            Sejak {{ ($inc->started_at ?? $inc->created_at)?->isoFormat('D MMM, HH:mm') }}
            @if($inc->eta_at) · Estimasi selesai {{ $inc->eta_at->isoFormat('D MMM, HH:mm') }} @endif
        </p>
    </a>
    @endforeach

    {{-- Komponen per area --}}
    <div class="bg-white rounded-2xl border border-gray-100 shadow-sm">
        <div class="px-5 py-4 border-b border-gray-100 flex items-center justify-between">
            <h2 class="font-semibold text-gray-800">Layanan Internet per Area</h2>
            <span class="text-xs text-gray-400">{{ $days }} hari terakhir</span>
        </div>
        <div class="divide-y divide-gray-100">
            @forelse($components as $c)
            <div class="px-5 py-4">
                <div class="flex items-center justify-between gap-2 mb-2">
                    <p class="font-medium text-gray-800 text-sm">{{ $c['name'] }}</p>
                    @php
                        $cur = match ($c['current']) {
                            'critical' => ['Gangguan besar', 'text-red-600'], 'major' => ['Gangguan sebagian', 'text-orange-600'],
                            'minor' => ['Kinerja menurun', 'text-yellow-600'], 'maintenance' => ['Pemeliharaan', 'text-blue-600'],
                            default => ['Normal', 'text-green-600'],
                        };
                    @endphp
                    <span class="text-xs font-semibold {{ $cur[1] }}">{{ $cur[0] }}</span>
                </div>
                <div class="flex gap-px items-end">
                    @foreach($c['days'] as $d)
                        <div class="bar {{ $d['level'] ? 'bar-' . $d['level'] : 'bar-ok' }}"
                             title="{{ $d['date'] }}{{ $d['titles'] ? ' — ' . implode('; ', $d['titles']) : ' — tidak ada gangguan' }}"></div>
                    @endforeach
                </div>
                <div class="flex items-center justify-between text-[11px] text-gray-400 mt-1">
                    <span>{{ $days }} hari lalu</span>
                    <span class="font-semibold text-gray-600">Uptime {{ number_format($c['uptime'], 2, ',', '.') }}%</span>
                    <span>Hari ini</span>
                </div>
            </div>
            @empty
            <p class="px-5 py-6 text-sm text-gray-400 text-center">Belum ada data area.</p>
            @endforelse
        </div>
    </div>

    <div class="flex flex-wrap gap-3 text-[11px] text-gray-500">
        <span class="inline-flex items-center gap-1"><span class="w-3 h-3 rounded-sm bar-ok inline-block"></span>Normal</span>
        <span class="inline-flex items-center gap-1"><span class="w-3 h-3 rounded-sm bar-minor inline-block"></span>Minor</span>
        <span class="inline-flex items-center gap-1"><span class="w-3 h-3 rounded-sm bar-major inline-block"></span>Mayor</span>
        <span class="inline-flex items-center gap-1"><span class="w-3 h-3 rounded-sm bar-critical inline-block"></span>Kritis</span>
        <span class="inline-flex items-center gap-1"><span class="w-3 h-3 rounded-sm bar-maintenance inline-block"></span>Pemeliharaan</span>
    </div>

    {{-- Riwayat --}}
    <div class="bg-white rounded-2xl border border-gray-100 shadow-sm">
        <div class="px-5 py-4 border-b border-gray-100"><h2 class="font-semibold text-gray-800">Riwayat Insiden</h2></div>
        <div class="divide-y divide-gray-100">
            @forelse($history as $date => $items)
            <div class="px-5 py-4">
                <p class="text-xs font-semibold text-gray-500 mb-2">{{ \Illuminate\Support\Carbon::parse($date)->isoFormat('dddd, D MMMM YYYY') }}</p>
                @foreach($items as $inc)
                <a href="{{ route('status.incident', $inc) }}" class="block py-1 group">
                    <p class="text-sm font-medium text-gray-800 group-hover:text-blue-600">{{ $inc->title }}</p>
                    <p class="text-xs text-gray-400">{{ $inc->severityLabel() }} · {{ $inc->areaSummary(3) }} · selesai {{ $inc->resolved_at?->isoFormat('D MMM, HH:mm') }}</p>
                </a>
                @endforeach
            </div>
            @empty
            <p class="px-5 py-6 text-sm text-gray-400 text-center">Tidak ada insiden dalam {{ $days }} hari terakhir.</p>
            @endforelse
        </div>
    </div>
@endsection
