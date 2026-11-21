@extends('layouts.app')

@section('title', 'Dashboard Absensi')

@section('content')
@php
    $maxTrend = max(1, collect($trend)->max('present'));
    // Widget → halaman tujuan yang sudah terfilter (hanya bila user punya akses menu tujuannya).
    $hrUser   = auth()->user();
    $canHr    = fn (string $perm) => \App\Http\Controllers\Api\StaffApiController::canMenu($hrUser, $perm);
    $canRec   = $canHr('absensi.records.index');
    $canEmp   = $canHr('absensi.employees.index');
    $canLeave = $canHr('absensi.leaves.index');
    $todayStr = today()->toDateString();
    $todayRec = ['from' => $todayStr, 'to' => $todayStr];
    $kpiLinks = [
        'total'       => $canEmp   ? route('absensi.employees.index', ['status' => 'active']) : null,
        'present'     => $canRec   ? route('absensi.records.index', $todayRec + ['type' => 'CHECK_IN']) : null,
        'late'        => $canRec   ? route('absensi.records.index', $todayRec + ['type' => 'CHECK_IN', 'status' => 'LATE']) : null,
        'on_leave'    => $canLeave ? route('absensi.leaves.index', ['status' => 'APPROVED', 'date' => $todayStr]) : null,
        'absent'      => $canEmp   ? route('absensi.employees.index', ['status' => 'active', 'today' => 'absent']) : null,
        'checked_out' => $canRec   ? route('absensi.records.index', $todayRec + ['type' => 'CHECK_OUT']) : null,
    ];
@endphp
<div class="space-y-6" x-data="absensiLive(@js($summary), @js($live))" x-init="start()">

    {{-- Header --}}
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Dashboard Absensi</h1>
            <p class="text-sm text-gray-500 mt-1">Kehadiran karyawan hari ini · {{ now()->translatedFormat('l, d F Y') }}</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            @if(\App\Services\AbsensiService::isEligible(auth()->user()))
            <a href="{{ route('absen.dashboard') }}" class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-sm font-medium border border-gray-300 text-gray-700 bg-white hover:bg-gray-50">
                <i class="fas fa-face-smile"></i> Absensi Saya
            </a>
            @endif
            <a href="{{ route('absensi.records.index') }}" class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-sm font-medium text-white" style="background:#1d4ed8">
                <i class="fas fa-clock-rotate-left"></i> Riwayat
            </a>
        </div>
    </div>

    {{-- KPI --}}
    <div class="grid grid-cols-2 lg:grid-cols-3 xl:grid-cols-6 gap-4">
        @foreach([
            ['total', 'Karyawan Aktif', 'fa-users', 'bg-indigo-50 text-indigo-600'],
            ['present', 'Hadir', 'fa-circle-check', 'bg-green-50 text-green-600'],
            ['late', 'Terlambat', 'fa-clock', 'bg-amber-50 text-amber-600'],
            ['on_leave', 'Izin / Cuti', 'fa-calendar-minus', 'bg-blue-50 text-blue-600'],
            ['absent', 'Belum Absen', 'fa-user-xmark', 'bg-red-50 text-red-600'],
            ['checked_out', 'Sudah Pulang', 'fa-right-from-bracket', 'bg-gray-100 text-gray-600'],
        ] as [$key, $label, $icon, $color])
        @php $kpiHref = $kpiLinks[$key] ?? null; @endphp
        <{{ $kpiHref ? 'a' : 'div' }} @if($kpiHref) href="{{ $kpiHref }}" title="Lihat {{ $label }}" @endif
            class="{{ $kpiHref ? 'block hover:shadow-md hover:-translate-y-0.5 transition cursor-pointer ' : '' }}bg-white rounded-xl border border-gray-100 shadow-sm p-5">
            <div class="flex items-center justify-between">
                <p class="text-xs font-semibold text-gray-500 uppercase">{{ $label }}</p>
                <span class="w-9 h-9 rounded-lg {{ $color }} flex items-center justify-center"><i class="fas {{ $icon }}"></i></span>
            </div>
            <p class="text-2xl font-bold text-gray-800 mt-2" x-text="summary.{{ $key }}">{{ $summary[$key] }}</p>
        </{{ $kpiHref ? 'a' : 'div' }}>
        @endforeach
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-3 gap-6">
        {{-- Live feed --}}
        <div class="xl:col-span-2 bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
            <div class="px-5 py-3 border-b border-gray-100 flex items-center justify-between">
                <h2 class="text-sm font-semibold text-gray-700 flex items-center gap-2">
                    <span class="relative flex h-2.5 w-2.5"><span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-green-400 opacity-75"></span><span class="relative inline-flex rounded-full h-2.5 w-2.5 bg-green-500"></span></span>
                    Live Absensi Hari Ini
                </h2>
                <span class="text-xs text-gray-400">diperbarui <span x-text="updatedAt">{{ now()->format('H:i:s') }}</span></span>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 text-xs text-gray-500 uppercase">
                        <tr>
                            <th class="px-4 py-2.5 text-left">Jam</th>
                            <th class="px-4 py-2.5 text-left">Karyawan</th>
                            <th class="px-4 py-2.5 text-left">Tipe</th>
                            <th class="px-4 py-2.5 text-left">Status</th>
                            <th class="px-4 py-2.5 text-left">Lokasi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        <template x-for="row in items" :key="row.id">
                            <tr class="hover:bg-gray-50" :class="row.id > lastSeenId && seeded ? 'bg-blue-50/60' : ''">
                                <td class="px-4 py-2.5 font-medium text-gray-800 tabular-nums" x-text="row.time"></td>
                                <td class="px-4 py-2.5"><p class="font-medium text-gray-800" x-text="row.name"></p><p class="text-xs text-gray-400" x-text="row.code"></p></td>
                                <td class="px-4 py-2.5">
                                    <span class="inline-flex items-center gap-1 text-xs font-medium" :class="row.is_in ? 'text-blue-700' : 'text-indigo-700'">
                                        <i class="fas" :class="row.is_in ? 'fa-right-to-bracket' : 'fa-right-from-bracket'"></i> <span x-text="row.type"></span>
                                    </span>
                                </td>
                                <td class="px-4 py-2.5"><span class="px-2 py-0.5 rounded-full text-[11px] font-semibold" :class="row.badge" x-text="row.status"></span></td>
                                <td class="px-4 py-2.5 text-gray-600"><span x-text="row.office"></span> <span class="text-xs text-gray-400" x-text="'· ' + row.distance + ' m'"></span></td>
                            </tr>
                        </template>
                        <tr x-show="items.length === 0"><td colspan="5" class="px-4 py-10 text-center text-gray-400">Belum ada absensi hari ini.</td></tr>
                    </tbody>
                </table>
            </div>
        </div>

        {{-- Izin menunggu --}}
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
            <div class="px-5 py-3 border-b border-gray-100 flex items-center justify-between">
                <h2 class="text-sm font-semibold text-gray-700">Izin Menunggu Persetujuan</h2>
                @if($canLeave)
                <a href="{{ route('absensi.leaves.index', ['status' => 'PENDING']) }}" class="text-xs text-blue-600 hover:underline" title="Lihat izin menunggu persetujuan">{{ $pendingCount }} pengajuan</a>
                @else
                <span class="text-xs text-gray-400">{{ $pendingCount }} pengajuan</span>
                @endif
            </div>
            <ul class="divide-y divide-gray-100">
                @forelse($pendingLeaves as $l)
                <li class="px-5 py-3">
                    @if($canLeave)<a href="{{ route('absensi.leaves.index', ['status' => 'PENDING', 'employee_id' => $l->employee_id]) }}" class="block hover:opacity-80" title="Lihat pengajuan {{ $l->employee?->full_name }}">@endif
                    <div class="flex items-center justify-between gap-2">
                        <p class="text-sm font-medium text-gray-800 truncate">{{ $l->employee?->full_name }}</p>
                        <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-amber-100 text-amber-700 shrink-0">{{ $l->type_label }}</span>
                    </div>
                    <p class="text-xs text-gray-400 mt-0.5">{{ $l->date_start->format('d/m') }} – {{ $l->date_end->format('d/m/Y') }} · {{ $l->total_days }} hari</p>
                    @if($canLeave)</a>@endif
                </li>
                @empty
                <li class="px-5 py-8 text-center text-sm text-gray-400">Tidak ada pengajuan menunggu.</li>
                @endforelse
            </ul>
        </div>
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-3 gap-6">
        {{-- Tren 7 hari --}}
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5">
            <h2 class="text-sm font-semibold text-gray-700 mb-4">Kehadiran 7 Hari Terakhir</h2>
            <div class="flex items-end gap-2 h-40">
                @foreach($trend as $t)
                <{{ $canRec ? 'a' : 'div' }} @if($canRec) href="{{ route('absensi.records.index', ['from' => $t['date'], 'to' => $t['date'], 'type' => 'CHECK_IN']) }}" @endif
                    class="flex-1 flex flex-col items-center gap-1 h-full justify-end{{ $canRec ? ' hover:opacity-80 transition cursor-pointer' : '' }}" title="{{ $t['label'] }}: {{ $t['present'] }} hadir, {{ $t['late'] }} terlambat">
                    <span class="text-[10px] text-gray-500">{{ $t['present'] }}</span>
                    <div class="w-full rounded-t-md bg-blue-500 relative overflow-hidden" style="height: {{ max(2, $t['present'] / $maxTrend * 100) }}%">
                        <div class="absolute bottom-0 inset-x-0 bg-amber-400" style="height: {{ $t['present'] ? $t['late'] / $t['present'] * 100 : 0 }}%"></div>
                    </div>
                    <span class="text-[10px] text-gray-400 whitespace-nowrap">{{ $t['label'] }}</span>
                </{{ $canRec ? 'a' : 'div' }}>
                @endforeach
            </div>
            <div class="flex gap-4 mt-3 text-xs text-gray-500">
                <span><i class="fas fa-square text-blue-500"></i> Hadir</span>
                <span><i class="fas fa-square text-amber-400"></i> Terlambat</span>
            </div>
        </div>

        {{-- Belum absen --}}
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
            <div class="px-5 py-3 border-b border-gray-100 flex items-center justify-between">
                <h2 class="text-sm font-semibold text-gray-700">Belum Check-in Hari Ini</h2>
                @if($canEmp)<a href="{{ $kpiLinks['absent'] }}" class="text-xs text-blue-600 hover:underline" title="Lihat semua karyawan yang belum absen">Semua</a>@endif
            </div>
            <ul class="divide-y divide-gray-100 max-h-72 overflow-y-auto">
                @forelse($notYet as $e)
                <li class="px-5 py-2.5 flex items-center gap-3">
                    <div class="w-8 h-8 rounded-full bg-gray-100 text-gray-600 flex items-center justify-center text-xs font-bold">{{ $e->initials }}</div>
                    <div class="flex-1 min-w-0">
                        <p class="text-sm font-medium text-gray-800 truncate">{{ $e->full_name }}</p>
                        <p class="text-xs text-gray-400">{{ $e->shift ? $e->shift->name . ' · mulai ' . $e->shift->start_time : 'Tanpa shift' }}</p>
                    </div>
                    @if($e->phone)
                    <a href="https://wa.me/{{ preg_replace('/^0/', '62', preg_replace('/\D/', '', $e->phone)) }}" target="_blank" class="p-1.5 text-gray-400 hover:text-green-600 rounded-lg hover:bg-green-50" title="WhatsApp"><i class="fab fa-whatsapp"></i></a>
                    @endif
                </li>
                @empty
                <li class="px-5 py-8 text-center text-sm text-gray-400">Semua karyawan sudah check-in. 🎉</li>
                @endforelse
            </ul>
        </div>

        {{-- Per lokasi --}}
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
            <div class="px-5 py-3 border-b border-gray-100 flex items-center justify-between">
                <h2 class="text-sm font-semibold text-gray-700">Check-in per Lokasi</h2>
                <a href="{{ route('absensi.monitoring') }}" class="text-xs text-blue-600 hover:underline">Peta</a>
            </div>
            <ul class="divide-y divide-gray-100">
                @forelse($byLocation as $loc)
                <li>
                    <{{ $canRec ? 'a' : 'div' }} @if($canRec) href="{{ route('absensi.records.index', $todayRec + ['type' => 'CHECK_IN', 'office_location_id' => $loc->id]) }}" title="Lihat check-in hari ini di {{ $loc->name }}" @endif
                        class="px-5 py-2.5 flex items-center justify-between{{ $canRec ? ' hover:bg-gray-50 transition cursor-pointer' : '' }}">
                    <span class="text-sm text-gray-700"><i class="fas fa-location-dot text-gray-400 mr-1"></i> {{ $loc->name }} <span class="text-xs text-gray-400">({{ $loc->branch_code }})</span></span>
                    <span class="text-sm font-semibold text-gray-800">{{ $loc->today_count }}</span>
                    </{{ $canRec ? 'a' : 'div' }}>
                </li>
                @empty
                <li class="px-5 py-8 text-center text-sm text-gray-400">Belum ada lokasi kantor. <a href="{{ route('absensi.locations.index') }}" class="text-blue-600 hover:underline">Tambah lokasi</a></li>
                @endforelse
            </ul>
        </div>
    </div>
</div>

@push('scripts')
<script>
function absensiLive(summary, items) {
    return {
        summary, items, seeded: false, lastSeenId: 0, updatedAt: '{{ now()->format('H:i:s') }}',
        start() {
            this.lastSeenId = items.length ? Math.max(...items.map(i => i.id)) : 0;
            setInterval(() => this.refresh(), 15000);
        },
        async refresh() {
            if (document.hidden) return;
            try {
                const res = await fetch('{{ route('absensi.live') }}', { headers: { 'Accept': 'application/json' } });
                if (!res.ok) return;
                const data = await res.json();
                this.seeded = true;
                this.summary = data.summary;
                this.items = data.items;
                this.updatedAt = new Date().toLocaleTimeString('id-ID');
                setTimeout(() => { this.lastSeenId = this.items.length ? Math.max(...this.items.map(i => i.id)) : this.lastSeenId; }, 8000);
            } catch (_) {}
        },
    };
}
</script>
@endpush
@endsection
