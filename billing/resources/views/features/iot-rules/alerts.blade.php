@extends('layouts.app')
@section('title', 'Peringatan IoT')
@section('breadcrumb')
<span class="text-gray-400">IoT</span>
<i class="fas fa-chevron-right text-gray-300 text-xs"></i>
<span class="text-gray-600">Peringatan</span>
@endsection

@use('App\Support\Features\Iot\Rules\IotRules')
@section('content')
@php
    $inp = 'px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500';
    $conn = \Illuminate\Support\Facades\DB::getDefaultConnection();
    $locCache = [];
@endphp
<div class="space-y-5">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Peringatan IoT</h1>
            <p class="text-gray-500 text-sm mt-1">Peringatan dari aturan perangkat IoT. Tandai "ditangani" agar tim tahu sedang dikerjakan; peringatan selesai otomatis saat kondisi normal (bila aturannya mengizinkan) atau diselesaikan manual.</p>
        </div>
        @if($ready)
        <a href="{{ route('iot.alerts.export', request()->query()) }}" class="inline-flex items-center gap-2 px-4 py-2.5 bg-white border border-gray-200 hover:bg-gray-50 text-gray-700 text-sm font-semibold rounded-xl">
            <i class="fas fa-file-excel text-green-600"></i> Ekspor Excel
        </a>
        @endif
    </div>

    @include('features.iot-rules._header')

    @if(!$ready)
    <div class="bg-amber-50 border border-amber-200 text-amber-800 px-4 py-3 rounded-xl text-sm"><i class="fas fa-database mr-1"></i> Tabel peringatan IoT belum dibuat. Jalankan migrasi terlebih dahulu.</div>
    @else
    @if(!$enabled)
    <div class="bg-gray-50 border border-gray-200 text-gray-600 px-4 py-3 rounded-xl text-sm"><i class="fas fa-power-off mr-1"></i> Evaluasi aturan sedang tidak berjalan (modul IoT atau aturan nonaktif) — tidak ada peringatan baru.</div>
    @endif

    <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
        @foreach([
            ['Terbuka', $summary['open'] ?? 0, 'text-red-600', 'fa-bell'],
            ['Ditangani', $summary['acknowledged'] ?? 0, 'text-amber-600', 'fa-user-check'],
            ['Kritis aktif', $summary['critical'] ?? 0, 'text-red-700', 'fa-triangle-exclamation'],
            ['Mulai hari ini', $summary['today'] ?? 0, 'text-gray-700', 'fa-calendar-day'],
        ] as [$l, $v, $c, $i])
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4">
            <div class="text-xs text-gray-500"><i class="fas {{ $i }} mr-1"></i> {{ $l }}</div>
            <div class="text-2xl font-bold {{ $c }} mt-1">{{ number_format($v, 0, ',', '.') }}</div>
        </div>
        @endforeach
    </div>

    <form method="GET" class="bg-white rounded-xl shadow-sm border border-gray-100 p-4 flex flex-wrap items-end gap-3">
        <div>
            <label class="text-xs text-gray-500 block">Status</label>
            <select name="status" class="{{ $inp }}">
                <option value="active" @selected($filters['status'] === 'active')>Aktif (terbuka + ditangani)</option>
                @foreach(IotRules::STATUSES as $k => $s)<option value="{{ $k }}" @selected($filters['status'] === $k)>{{ $s['label'] }}</option>@endforeach
                <option value="all" @selected($filters['status'] === 'all')>Semua</option>
            </select>
        </div>
        <div>
            <label class="text-xs text-gray-500 block">Tingkat</label>
            <select name="severity" class="{{ $inp }}">
                <option value="">Semua</option>
                @foreach(IotRules::SEVERITIES as $k => $s)<option value="{{ $k }}" @selected(($filters['severity'] ?? '') === $k)>{{ $s['label'] }}</option>@endforeach
            </select>
        </div>
        <div>
            <label class="text-xs text-gray-500 block">Aturan</label>
            <select name="rule_id" class="{{ $inp }}">
                <option value="">Semua</option>
                @foreach($rules as $id => $name)<option value="{{ $id }}" @selected((int) ($filters['rule_id'] ?? 0) === (int) $id)>{{ $name }}</option>@endforeach
            </select>
        </div>
        <div>
            <label class="text-xs text-gray-500 block">Dari</label>
            <input type="date" name="from" value="{{ $filters['from'] ?? '' }}" class="{{ $inp }}">
        </div>
        <div>
            <label class="text-xs text-gray-500 block">Sampai</label>
            <input type="date" name="to" value="{{ $filters['to'] ?? '' }}" class="{{ $inp }}">
        </div>
        <div class="flex-1 min-w-[160px]">
            <label class="text-xs text-gray-500 block">Cari perangkat / kondisi</label>
            <input type="text" name="q" value="{{ $filters['q'] ?? '' }}" class="{{ $inp }} w-full" placeholder="nama perangkat…">
        </div>
        @if(!empty($filters['device_id']))<input type="hidden" name="device_id" value="{{ $filters['device_id'] }}">@endif
        <button class="px-4 py-2 bg-blue-600 text-white text-sm rounded-lg hover:bg-blue-700"><i class="fas fa-filter mr-1"></i> Terapkan</button>
        <a href="{{ route('iot.alerts.index') }}" class="px-3 py-2 text-sm text-gray-500 hover:underline">Reset</a>
    </form>

    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 text-gray-500 text-xs uppercase">
                <tr>
                    <th class="px-4 py-3 text-left">Status</th>
                    <th class="px-4 py-3 text-left">Perangkat</th>
                    <th class="px-4 py-3 text-left">Aturan &amp; kondisi</th>
                    <th class="px-4 py-3 text-left">Mulai</th>
                    <th class="px-4 py-3 text-left">Selesai</th>
                    <th class="px-4 py-3 text-left">Tindak lanjut</th>
                    @if($canEdit)<th class="px-4 py-3"></th>@endif
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse($alerts as $a)
                @php
                    $st = IotRules::STATUSES[$a->status] ?? IotRules::STATUSES['open'];
                    $sev = IotRules::SEVERITIES[$a->severity] ?? IotRules::SEVERITIES['warning'];
                    $d = $devices[$a->device_id] ?? null;
                    $lk = $d ? $d->location_type . ':' . $d->location_id : '';
                    if ($d && !isset($locCache[$lk])) $locCache[$lk] = IotRules::locationLabel($conn, $d->location_type, $d->location_id ? (int) $d->location_id : null);
                @endphp
                <tr class="hover:bg-gray-50 align-top">
                    <td class="px-4 py-3 whitespace-nowrap">
                        <span class="inline-flex px-2 py-0.5 rounded-full text-xs font-semibold {{ $st['badge'] }}">{{ $st['label'] }}</span>
                        <span class="inline-flex px-2 py-0.5 rounded-full text-xs font-semibold {{ $sev['badge'] }}">{{ $sev['label'] }}</span>
                    </td>
                    <td class="px-4 py-3">
                        @if($d && Route::has('iot.devices.show'))
                        <a href="{{ route('iot.devices.show', $d->id) }}" class="font-medium text-blue-700 hover:underline">{{ $d->name }}</a>
                        @else
                        <span class="font-medium text-gray-800">{{ $d->name ?? '#' . $a->device_id }}</span>
                        @endif
                        <div class="text-xs text-gray-400">{{ $d ? ($locCache[$lk] ?? '-') : 'Perangkat dihapus' }}</div>
                    </td>
                    <td class="px-4 py-3">
                        <div class="text-gray-800">{{ $a->rule?->name ?? 'Aturan #' . $a->rule_id }}</div>
                        <div class="text-xs text-gray-500">{{ $a->message }}</div>
                    </td>
                    <td class="px-4 py-3 text-xs text-gray-600 whitespace-nowrap">{{ $a->started_at?->format('d/m/Y H:i') }}</td>
                    <td class="px-4 py-3 text-xs text-gray-600 whitespace-nowrap">
                        @if($a->resolved_at)
                            {{ $a->resolved_at->format('d/m/Y H:i') }}
                            @if($a->started_at)<div class="text-gray-400">±{{ max(1, (int) round(($a->resolved_at->getTimestamp() - $a->started_at->getTimestamp()) / 60)) }} menit</div>@endif
                        @else — @endif
                    </td>
                    <td class="px-4 py-3 text-xs text-gray-600">
                        @if($a->acknowledged_at)<div><i class="fas fa-user-check text-gray-400"></i> {{ $a->acknowledged_at->format('d/m H:i') }}</div>@endif
                        @if($a->ticket_id)
                            <div><i class="fas fa-ticket text-gray-400"></i>
                            @if(Route::has('tickets.show'))<a href="{{ route('tickets.show', $a->ticket_id) }}" class="text-blue-600 hover:underline">Tiket #{{ $a->ticket_id }}</a>@else Tiket #{{ $a->ticket_id }}@endif
                            </div>
                        @endif
                        @if($a->incident_id)<div><i class="fas fa-triangle-exclamation text-gray-400"></i> Insiden #{{ $a->incident_id }}</div>@endif
                        @if(!$a->notified_at)<div class="text-gray-400" title="Dalam jeda ulang (cooldown) — tanpa notifikasi">Tanpa notifikasi</div>@endif
                    </td>
                    @if($canEdit)
                    <td class="px-4 py-3 text-right whitespace-nowrap">
                        @if($a->status === 'open')
                        <form method="POST" action="{{ route('iot.alerts.acknowledge', $a->id) }}" class="inline">
                            @csrf
                            <button class="text-amber-600 hover:underline text-xs mr-2"><i class="fas fa-user-check"></i> Tangani</button>
                        </form>
                        @endif
                        @if($a->status !== 'resolved')
                        <form method="POST" action="{{ route('iot.alerts.resolve', $a->id) }}" class="inline" onsubmit="return confirm('Selesaikan peringatan ini secara manual?')">
                            @csrf
                            <button class="text-green-600 hover:underline text-xs"><i class="fas fa-circle-check"></i> Selesai</button>
                        </form>
                        @endif
                    </td>
                    @endif
                </tr>
                @empty
                <tr><td colspan="7" class="px-4 py-8 text-center text-gray-400">Tidak ada peringatan.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($alerts && $alerts->hasPages())<div>{{ $alerts->links() }}</div>@endif
    @endif
</div>
@endsection
