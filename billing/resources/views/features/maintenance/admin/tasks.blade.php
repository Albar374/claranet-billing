@extends('layouts.app')
@section('title', $view === 'calendar' ? 'Kalender Perawatan' : 'Tugas Perawatan')
@section('breadcrumb')
<a href="{{ route('maintenance.index') }}" class="text-gray-400 hover:text-gray-600"><i class="fas fa-calendar-check mr-1"></i> Perawatan Berkala</a>
<span class="text-gray-300 mx-1">/</span><span class="text-gray-600">{{ $view === 'calendar' ? 'Kalender' : 'Tugas' }}</span>
@endsection

@use('App\Support\Features\Maintenance\Maintenance')
@section('content')
@php
    $inp = 'px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500';
    $statusOptions = ['' => 'Semua status', 'open' => 'Belum selesai', 'pending' => 'Terjadwal', 'overdue' => 'Terlambat', 'done' => 'Selesai', 'cancelled' => 'Dibatalkan'];
@endphp
<div class="space-y-5">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">{{ $view === 'calendar' ? 'Kalender Perawatan' : 'Tugas Perawatan' }}</h1>
            <p class="text-gray-500 text-sm mt-1">Tugas per jatuh tempo — terjadwal, terlambat, selesai.</p>
        </div>
        @if(\Illuminate\Support\Facades\Route::has('maintenance.tasks.export') && !auth()->user()?->hidesNominal())
        {{-- Ekspor mengikuti filter halaman; tampilan daftar boleh dipersempit ke satu bulan jatuh tempo. --}}
        <form method="GET" action="{{ route('maintenance.tasks.export') }}" class="flex flex-wrap items-center gap-2">
            @foreach(request()->only(['status', 'asset_type', 'user_id', 'search']) as $k => $v)
            @if(is_scalar($v) && $v !== '')<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif
            @endforeach
            @if($view === 'calendar')
            <input type="hidden" name="month" value="{{ $month->format('Y-m') }}">
            @else
            <input type="month" name="month" value="{{ request('month') }}" title="Bulan jatuh tempo (kosong = semua)" class="{{ $inp }}">
            @endif
            <button type="submit" class="inline-flex items-center gap-2 px-4 py-2 bg-green-600 text-white text-sm font-medium rounded-xl hover:bg-green-700"><i class="fas fa-file-excel"></i> Ekspor Excel</button>
        </form>
        @endif
    </div>

    @include('features.maintenance.admin._nav', ['current' => $view === 'calendar' ? 'calendar' : 'tasks'])

    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <form method="GET" class="px-5 py-3 border-b border-gray-100 flex flex-wrap items-end gap-2">
            <input type="hidden" name="view" value="{{ $view }}">
            @if($view === 'calendar')
            <input type="month" name="month" value="{{ $month->format('Y-m') }}" class="{{ $inp }}">
            @else
            <input type="text" name="search" value="{{ request('search') }}" placeholder="Cari tugas / aset..." class="{{ $inp }} flex-1 min-w-[160px]">
            @endif
            <select name="status" class="{{ $inp }} bg-white">
                @foreach($statusOptions as $k => $v)
                <option value="{{ $k }}" @selected($status === $k)>{{ $v }}</option>
                @endforeach
            </select>
            <select name="asset_type" class="{{ $inp }} bg-white">
                <option value="">Semua tipe aset</option>
                @foreach(Maintenance::ASSET_TYPES as $k => $v)
                <option value="{{ $k }}" @selected($type === $k)>{{ $v }}</option>
                @endforeach
            </select>
            <select name="user_id" class="{{ $inp }} bg-white">
                <option value="">Semua teknisi</option>
                @foreach($users as $u)
                <option value="{{ $u->id }}" @selected($uid === (int) $u->id)>{{ $u->name }}</option>
                @endforeach
            </select>
            <button type="submit" class="px-3 py-2 bg-gray-800 text-white text-sm rounded-lg hover:bg-gray-700"><i class="fas fa-filter"></i></button>
        </form>

        @if($view === 'calendar')
        @php
            $first = $month->copy()->startOfMonth();
            $gridStart = $first->copy()->startOfWeek(\Carbon\Carbon::MONDAY);
            $gridEnd = $month->copy()->endOfMonth()->endOfWeek(\Carbon\Carbon::SUNDAY);
            $todayStr = now()->toDateString();
            $prev = $month->copy()->subMonth()->format('Y-m');
            $next = $month->copy()->addMonth()->format('Y-m');
            $q = request()->except('month');
        @endphp
        <div class="px-5 py-3 flex items-center justify-between">
            <a href="{{ route('maintenance.tasks', array_merge($q, ['view' => 'calendar', 'month' => $prev])) }}" class="px-3 py-1.5 text-sm rounded-lg hover:bg-gray-100"><i class="fas fa-chevron-left"></i></a>
            <h2 class="font-semibold text-gray-800">{{ $month->locale('id')->translatedFormat('F Y') }}</h2>
            <a href="{{ route('maintenance.tasks', array_merge($q, ['view' => 'calendar', 'month' => $next])) }}" class="px-3 py-1.5 text-sm rounded-lg hover:bg-gray-100"><i class="fas fa-chevron-right"></i></a>
        </div>
        <div class="overflow-x-auto">
            <div class="grid grid-cols-7 min-w-[720px] border-t border-gray-100 text-xs">
                @foreach(['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'] as $d)
                <div class="px-2 py-2 bg-gray-50 text-gray-500 font-semibold text-center">{{ $d }}</div>
                @endforeach
                @for($d = $gridStart->copy(); $d->lte($gridEnd); $d->addDay())
                @php $ds = $d->toDateString(); $dayTasks = $calendar[$ds] ?? collect(); @endphp
                <div class="min-h-[96px] border-t border-r border-gray-100 p-1.5 {{ $d->month !== $month->month ? 'bg-gray-50/60 text-gray-300' : '' }}">
                    <div class="text-right {{ $ds === $todayStr ? 'text-blue-600 font-bold' : 'text-gray-400' }}">{{ $d->day }}</div>
                    <div class="space-y-1 mt-1">
                        @foreach($dayTasks->take(4) as $t)
                        @php $tone = ['pending' => 'bg-blue-50 text-blue-700', 'overdue' => 'bg-red-50 text-red-700', 'done' => 'bg-green-50 text-green-700', 'cancelled' => 'bg-gray-100 text-gray-400 line-through'][$t->statusKey()] ?? 'bg-gray-100'; @endphp
                        <a href="{{ route('maintenance.tasks.show', $t->id) }}" class="block truncate px-1.5 py-0.5 rounded {{ $tone }}" title="{{ $t->title }} — {{ $t->asset_label }}">{{ $t->asset_label ?: $t->title }}</a>
                        @endforeach
                        @if($dayTasks->count() > 4)
                        <p class="text-gray-400 px-1">+{{ $dayTasks->count() - 4 }} lainnya</p>
                        @endif
                    </div>
                </div>
                @endfor
            </div>
        </div>
        @else
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                    <tr>
                        <th class="px-4 py-3 text-left">Jatuh Tempo</th>
                        <th class="px-4 py-3 text-left">Tugas</th>
                        <th class="px-4 py-3 text-left">Aset</th>
                        <th class="px-4 py-3 text-left">Penanggung Jawab</th>
                        <th class="px-4 py-3 text-left">Status</th>
                        <th class="px-4 py-3 text-left">Selesai</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($tasks as $t)
                    <tr class="hover:bg-gray-50 cursor-pointer" onclick="window.location='{{ route('maintenance.tasks.show', $t->id) }}'">
                        <td class="px-4 py-3 {{ $t->isLate() ? 'text-red-600 font-semibold' : 'text-gray-700' }}">{{ $t->due_date->format('d/m/Y') }}</td>
                        <td class="px-4 py-3 font-medium text-gray-800"><a href="{{ route('maintenance.tasks.show', $t->id) }}">{{ $t->title }}</a></td>
                        <td class="px-4 py-3 text-gray-600"><span class="text-xs px-2 py-0.5 bg-gray-100 rounded-full">{{ $t->assetTypeLabel() }}</span> {{ $t->asset_label ?: '-' }}</td>
                        <td class="px-4 py-3 text-gray-600">{{ $t->assigneeLabel() }}</td>
                        <td class="px-4 py-3">@include('features.maintenance.partials.status-badge', ['task' => $t])</td>
                        <td class="px-4 py-3 text-gray-500 text-xs">
                            @if($t->status === 'done')
                            {{ $t->completed_at?->format('d/m/Y H:i') }} · {{ $t->completer?->name ?? '-' }}<br>
                            <span class="text-green-700">{{ $t->items_ok }} OK</span>@if($t->items_not_ok) · <span class="text-red-600">{{ $t->items_not_ok }} tidak OK</span>@endif
                            @else - @endif
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="6" class="px-4 py-6 text-center text-gray-400">Tidak ada tugas.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="px-5 py-3">{{ $tasks->links() }}</div>
        @endif
    </div>
</div>
@endsection
