@extends('layouts.app')
@section('title', 'Jadwal Pemasangan')
@section('breadcrumb')
<span class="text-gray-400"><i class="fas fa-calendar-plus mr-1"></i> Jadwal Pemasangan</span>
@endsection

@use('App\Support\Features\Booking\InstallBooking')
@section('content')
@php
    $inp = 'px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500';
    $statusOptions = ['' => 'Semua (tanpa dibatalkan)', 'active' => 'Belum dikunjungi', 'done' => 'Selesai', 'no_show' => 'Tidak hadir', 'cancelled' => 'Dibatalkan', 'all' => 'Semua termasuk dibatalkan'];
    $step = $view === 'week' ? 7 : 1;
    $baseQ = request()->except('date');
    $todayStr = now()->toDateString();
@endphp
<div class="space-y-5">

    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Jadwal Pemasangan</h1>
            <p class="text-gray-500 text-sm mt-1">Booking slot pemasangan dari pendaftaran online & admin. Kuota per slot mengikuti template mingguan; tanggal tutup dan batas H+{{ $settings['booking_lead_days'] }} berlaku untuk pelanggan.</p>
        </div>
        @if(\Illuminate\Support\Facades\Route::has('booking.export') && !auth()->user()?->hidesNominal())
        {{-- Ekspor: filter area/teknisi/status halaman + rentang tanggal (bawaan = rentang kalender yang tampil, maks 366 hari). --}}
        <form method="GET" action="{{ route('booking.export') }}" class="flex flex-wrap items-center gap-2">
            @foreach(['zone_id' => $zoneId, 'user_id' => $uid, 'status' => $status] as $k => $v)
            @if($v !== null && $v !== '')<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif
            @endforeach
            <input type="date" name="from" value="{{ $from->toDateString() }}" title="Dari tanggal" class="{{ $inp }}">
            <span class="text-gray-400 text-sm">s/d</span>
            <input type="date" name="to" value="{{ $to->toDateString() }}" title="Sampai tanggal" class="{{ $inp }}">
            <button type="submit" class="inline-flex items-center gap-2 px-4 py-2 bg-green-600 text-white text-sm font-medium rounded-xl hover:bg-green-700"><i class="fas fa-file-excel"></i> Ekspor Excel</button>
        </form>
        @endif
    </div>

    @include('features.booking.admin._nav', ['current' => $view])

    @unless($settings['booking_enabled'])
    <div class="px-4 py-2.5 bg-yellow-50 border border-yellow-200 text-yellow-800 text-sm rounded-xl">
        <i class="fas fa-circle-info mr-1"></i> Fitur Jadwal Pemasangan sedang <b>nonaktif</b> — pelanggan belum bisa memilih slot dan booking manual dimatikan. Siapkan slot di <a href="{{ route('booking.slots') }}" class="underline">Slot &amp; Pengaturan</a> lalu aktifkan.
    </div>
    @endunless
    @if($slotCount === 0)
    <div class="px-4 py-2.5 bg-blue-50 border border-blue-200 text-blue-800 text-sm rounded-xl">
        <i class="fas fa-lightbulb mr-1"></i> Belum ada template slot aktif. <a href="{{ route('booking.slots') }}" class="underline">Tambah slot mingguan</a> (mis. Senin–Sabtu 08:00–10:00, kuota 3).
    </div>
    @endif

    @if($view === 'day')
    <div class="grid grid-cols-2 lg:grid-cols-5 gap-3">
        @foreach([
            ['Belum Dikunjungi', $summary['active'], 'text-blue-600'],
            ['Belum Ditugaskan', $summary['unassigned'], $summary['unassigned'] > 0 ? 'text-amber-600' : 'text-gray-800'],
            ['Selesai', $summary['done'], 'text-green-600'],
            ['Tidak Hadir', $summary['no_show'], $summary['no_show'] > 0 ? 'text-red-600' : 'text-gray-800'],
            ['Dibatalkan', $summary['cancelled'], 'text-gray-500'],
        ] as [$label, $val, $cls])
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm px-4 py-3">
            <p class="text-xs text-gray-500">{{ $label }}</p>
            <p class="text-lg font-bold {{ $cls }}">{{ number_format($val) }}</p>
        </div>
        @endforeach
    </div>
    @endif

    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <form method="GET" class="px-5 py-3 border-b border-gray-100 flex flex-wrap items-end gap-2">
            <input type="hidden" name="view" value="{{ $view }}">
            <input type="date" name="date" value="{{ $date->toDateString() }}" class="{{ $inp }}">
            <select name="zone_id" class="{{ $inp }} bg-white">
                <option value="">Semua area</option>
                @foreach($zones as $zid => $zname)
                <option value="{{ $zid }}" @selected($zoneId === (int) $zid)>{{ $zname }}</option>
                @endforeach
            </select>
            <select name="user_id" class="{{ $inp }} bg-white">
                <option value="">Semua teknisi</option>
                @foreach($users as $u)
                <option value="{{ $u->id }}" @selected($uid === (int) $u->id)>{{ $u->name }}</option>
                @endforeach
            </select>
            <select name="status" class="{{ $inp }} bg-white">
                @foreach($statusOptions as $k => $v)
                <option value="{{ $k }}" @selected($status === $k)>{{ $v }}</option>
                @endforeach
            </select>
            <button type="submit" class="px-3 py-2 bg-gray-800 text-white text-sm rounded-lg hover:bg-gray-700"><i class="fas fa-filter"></i></button>
        </form>

        <div class="px-5 py-3 flex items-center justify-between gap-2 border-b border-gray-100">
            <a href="{{ route('booking.index', $baseQ + ['date' => $date->copy()->subDays($step)->toDateString()]) }}" class="px-3 py-1.5 text-sm rounded-lg border border-gray-200 hover:bg-gray-50"><i class="fas fa-chevron-left"></i></a>
            <div class="text-center">
                <p class="font-semibold text-gray-800">
                    @if($view === 'week')
                        {{ InstallBooking::dateLabel($from->toDateString()) }} — {{ InstallBooking::dateLabel($to->toDateString()) }}
                    @else
                        {{ InstallBooking::dateLabel($date->toDateString()) }}
                    @endif
                </p>
                @if($date->toDateString() !== $todayStr)
                <a href="{{ route('booking.index', $baseQ + ['date' => $todayStr]) }}" class="text-xs text-blue-600 hover:underline">Kembali ke hari ini</a>
                @endif
            </div>
            <a href="{{ route('booking.index', $baseQ + ['date' => $date->copy()->addDays($step)->toDateString()]) }}" class="px-3 py-1.5 text-sm rounded-lg border border-gray-200 hover:bg-gray-50"><i class="fas fa-chevron-right"></i></a>
        </div>

        @if($view === 'week')
        <div class="grid grid-cols-1 md:grid-cols-7 divide-y md:divide-y-0 md:divide-x divide-gray-100">
            @for($d = $from->copy(); $d->lte($to); $d->addDay())
            @php $ds = $d->toDateString(); $items = $byDate[$ds] ?? collect(); @endphp
            <div class="p-2 min-h-[140px] {{ $ds === $todayStr ? 'bg-blue-50/40' : '' }}">
                <a href="{{ route('booking.index', ['date' => $ds] + request()->except(['date', 'view'])) }}" class="block text-xs font-semibold text-gray-600 mb-1 hover:text-blue-600">
                    {{ InstallBooking::WEEKDAYS[$d->dayOfWeekIso] }} {{ $d->format('d/m') }}
                    @if($items->isNotEmpty())<span class="ml-1 text-gray-400">({{ $items->count() }})</span>@endif
                </a>
                @foreach($closed[$ds] ?? [] as $c)
                <p class="text-[11px] px-1.5 py-0.5 mb-1 rounded bg-red-50 text-red-600"><i class="fas fa-ban"></i> Tutup{{ $c->zone_id ? ' (' . $c->areaLabel() . ')' : '' }}{{ $c->reason ? ': ' . $c->reason : '' }}</p>
                @endforeach
                @foreach($items as $b)
                <a href="{{ route('booking.show', $b->id) }}" class="block mb-1 px-1.5 py-1 rounded border border-gray-100 hover:border-blue-300 text-[11px] leading-tight {{ $b->status === 'cancelled' ? 'opacity-50 line-through' : '' }}">
                    <span class="font-semibold text-gray-700">{{ $b->start_time }}</span>
                    <span class="text-gray-700">{{ \Illuminate\Support\Str::limit($b->customer_name ?: ($b->installationRequest?->name ?? '-'), 18) }}</span>
                    <span class="block text-gray-400">{{ $b->assigneeLabel() }} · {{ $b->statusLabel() }}</span>
                </a>
                @endforeach
            </div>
            @endfor
        </div>
        @else
        @php $dayItems = $byDate[$date->toDateString()] ?? collect(); @endphp
        @foreach($closed[$date->toDateString()] ?? [] as $c)
        <div class="mx-5 mt-3 px-3 py-2 rounded-lg bg-red-50 text-red-700 text-sm"><i class="fas fa-ban mr-1"></i> Tanggal tutup — {{ $c->areaLabel() }}{{ $c->reason ? ': ' . $c->reason : '' }}</div>
        @endforeach
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                    <tr>
                        <th class="px-4 py-3 text-left">Jam</th>
                        <th class="px-4 py-3 text-left">Calon Pelanggan</th>
                        <th class="px-4 py-3 text-left">Area</th>
                        <th class="px-4 py-3 text-left">Teknisi / Tim</th>
                        <th class="px-4 py-3 text-left">Status</th>
                        <th class="px-4 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($dayItems as $b)
                    <tr class="hover:bg-gray-50 align-top">
                        <td class="px-4 py-3 whitespace-nowrap font-semibold text-gray-700">{{ $b->timeLabel() }}</td>
                        <td class="px-4 py-3">
                            <a href="{{ route('booking.show', $b->id) }}" class="font-medium text-blue-600 hover:underline">{{ $b->customer_name ?: ($b->installationRequest?->name ?? '-') }}</a>
                            <p class="text-xs text-gray-500">{{ $b->customer_phone }} · {{ \Illuminate\Support\Str::limit($b->installationRequest?->address ?? '', 60) }}</p>
                            <p class="text-xs text-gray-400">Request #{{ $b->installation_request_id }} · {{ $b->sourceLabel() }}@if($b->reschedule_count) · diubah {{ $b->reschedule_count }}x @endif</p>
                        </td>
                        <td class="px-4 py-3 text-gray-600">{{ $b->zone_id ? ($zones[$b->zone_id] ?? '#' . $b->zone_id) : '-' }}</td>
                        <td class="px-4 py-3 {{ !$b->assigned_user_id && !$b->assigned_role ? 'text-amber-600' : 'text-gray-700' }}">{{ $b->assigneeLabel() }}</td>
                        <td class="px-4 py-3">@include('features.booking.admin._status', ['booking' => $b])</td>
                        <td class="px-4 py-3 text-right whitespace-nowrap">
                            @if($canManage && $b->isActive())
                            <form method="POST" action="{{ route('booking.done.update', $b->id) }}" class="inline" onsubmit="return confirm('Tandai pemasangan ini selesai?')">
                                @csrf
                                <button class="px-2 py-1 text-xs rounded-lg bg-green-600 text-white hover:bg-green-700" title="Selesai"><i class="fas fa-check"></i></button>
                            </form>
                            <form method="POST" action="{{ route('booking.no-show.update', $b->id) }}" class="inline" onsubmit="return confirm('Tandai pelanggan tidak hadir / tidak di tempat?')">
                                @csrf
                                <button class="px-2 py-1 text-xs rounded-lg bg-red-50 text-red-600 border border-red-200 hover:bg-red-100" title="Tidak hadir"><i class="fas fa-user-xmark"></i></button>
                            </form>
                            @endif
                            <a href="{{ route('booking.show', $b->id) }}" class="px-2 py-1 text-xs rounded-lg border border-gray-200 hover:bg-gray-50"><i class="fas fa-eye"></i></a>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="6" class="px-4 py-8 text-center text-gray-400">Belum ada jadwal pemasangan di tanggal ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @endif
    </div>
</div>
@endsection
