@extends('layouts.app')

@section('title', 'Jadwal Shift')

@php
    $days = \App\Models\HrShift::DAYS;
    $defaultPick = function ($e, $wd) use ($shifts) {
        // Pilihan awal untuk karyawan yang belum punya pola: shift default di hari kerjanya.
        $s = $e->shift && $e->shift->is_active ? $e->shift : null;
        if ($s) return in_array($wd, array_map('intval', $s->working_days ?? [1, 2, 3, 4, 5]), true) ? $s->id : '';
        return $wd <= 5 ? ($shifts->first()?->id ?? '') : '';
    };
@endphp

@section('content')
<div class="space-y-6" x-data="schedulePage()">

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Jadwal Shift</h1>
            <p class="text-sm text-gray-500 mt-1">Atur sekali — jadwal tetap berlaku setiap minggu sampai Anda ubah lagi. Pengecualian tanggal tidak mengubah jadwal tetap.</p>
        </div>
        <div class="flex gap-2">
            <button @click="tab='pattern'" :class="tab==='pattern' ? 'text-white' : 'bg-white text-gray-600 border border-gray-300'" :style="tab==='pattern' ? 'background:#1d4ed8' : ''" class="px-4 py-2 rounded-xl text-sm font-medium"><i class="fas fa-repeat"></i> Jadwal Tetap</button>
            <button @click="tab='week'" :class="tab==='week' ? 'text-white' : 'bg-white text-gray-600 border border-gray-300'" :style="tab==='week' ? 'background:#1d4ed8' : ''" class="px-4 py-2 rounded-xl text-sm font-medium"><i class="fas fa-calendar-week"></i> Kalender Minggu</button>
        </div>
    </div>

    @if(session('success'))<div class="p-4 bg-green-50 border border-green-200 rounded-xl text-green-700 text-sm">&#10004; {{ session('success') }}</div>@endif
    @if(session('error'))<div class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-700 text-sm">&#9888; {{ session('error') }}</div>@endif
    @if($errors->any())<div class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-700 text-sm">&#9888; {{ $errors->first() }}</div>@endif

    <form method="GET" class="bg-white rounded-xl border border-gray-100 shadow-sm p-4 flex flex-wrap gap-3 items-end">
        <input type="hidden" name="week" value="{{ $weekStart->toDateString() }}">
        <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Cari</label>
            <input type="text" name="search" value="{{ request('search') }}" placeholder="Nama / kode" class="border border-gray-300 rounded-lg px-3 py-2 text-sm">
        </div>
        <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Role</label>
            <select name="role" class="border border-gray-300 rounded-lg px-3 py-2 text-sm" data-no-search>
                <option value="">Semua</option>
                @foreach($roles as $r)<option value="{{ $r }}" @selected(request('role') === $r)>{{ $r }}</option>@endforeach
            </select>
        </div>
        <button class="px-4 py-2 rounded-lg text-sm text-white" style="background:#1d4ed8"><i class="fas fa-filter"></i> Terapkan</button>
    </form>

    @if($shifts->isEmpty())
        <div class="p-4 bg-amber-50 border border-amber-200 rounded-xl text-amber-800 text-sm">Belum ada shift aktif. Tambahkan dulu di menu <a href="{{ route('absensi.shifts.index') }}" class="underline">Shift Kerja</a>.</div>
    @endif

    {{-- ── Jadwal tetap (pola mingguan permanen) ─────────────────────────── --}}
    <div x-show="tab==='pattern'" class="space-y-4">
        @if($canEdit)
        <form id="bulk" method="POST" action="{{ route('absensi.schedules.patterns.update') }}" class="bg-white rounded-xl border border-blue-100 shadow-sm p-4 space-y-3" x-show="selected.length" x-cloak>
            @csrf
            <p class="text-sm font-semibold text-gray-800"><span x-text="selected.length"></span> karyawan dipilih — terapkan jadwal tetap yang sama:</p>
            <div class="grid grid-cols-2 sm:grid-cols-4 lg:grid-cols-7 gap-2">
                @foreach($days as $wd => $label)
                <div>
                    <label class="block text-[11px] font-medium text-gray-500 mb-1">{{ $label }}</label>
                    <select name="days[{{ $wd }}]" class="w-full border border-gray-300 rounded-lg px-2 py-1.5 text-xs" data-no-search>
                        @foreach($shifts as $s)<option value="{{ $s->id }}" @selected($wd <= 5 && $loop->first)>{{ $s->name }}</option>@endforeach
                        <option value="" @selected($wd > 5)>Libur</option>
                    </select>
                </div>
                @endforeach
            </div>
            <div class="flex justify-end gap-2">
                <button type="button" @click="selected=[]" class="px-3 py-1.5 rounded-lg text-sm border border-gray-300 text-gray-600">Batal</button>
                <button class="px-4 py-1.5 rounded-lg text-sm text-white" style="background:#1d4ed8" onclick="return confirm('Simpan sebagai jadwal tetap untuk semua karyawan terpilih?')"><i class="fas fa-floppy-disk"></i> Simpan permanen</button>
            </div>
        </form>
        @endif

        <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 text-xs text-gray-500 uppercase">
                        <tr>
                            @if($canEdit)<th class="px-3 py-3 w-8"><input type="checkbox" @change="toggleAll($event.target.checked)"></th>@endif
                            <th class="px-3 py-3 text-left">Karyawan</th>
                            @foreach($days as $label)<th class="px-2 py-3 text-left">{{ $label }}</th>@endforeach
                            <th class="px-3 py-3 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse($employees as $e)
                        @php $pat = $patterns[$e->id] ?? null; @endphp
                        <tr class="hover:bg-gray-50">
                            @if($canEdit)<td class="px-3 py-2"><input type="checkbox" form="bulk" name="employee_ids[]" value="{{ $e->id }}" x-model="selected" class="row-check"></td>@endif
                            <td class="px-3 py-2 min-w-[180px]">
                                <p class="font-medium text-gray-800">{{ $e->full_name }}</p>
                                <p class="text-[11px] text-gray-400">{{ $e->user?->roles->pluck('name')->first() }} · {{ $e->employee_code }}</p>
                                @if($pat)
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-green-100 text-green-700">Jadwal tetap</span>
                                @else
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-gray-100 text-gray-500">Belum diatur · ikut {{ $e->shift?->name ?? 'pilihan bebas' }}</span>
                                @endif
                            </td>
                            @foreach($days as $wd => $label)
                            @php $val = $pat !== null ? ($pat[$wd] ?? '') : $defaultPick($e, $wd); @endphp
                            <td class="px-1 py-2">
                                <select form="pf-{{ $e->id }}" name="days[{{ $wd }}]" @disabled(!$canEdit) data-no-search
                                    class="border rounded-lg px-1.5 py-1 text-xs w-[110px] {{ $val === '' || $val === null ? 'border-red-200 bg-red-50 text-red-600' : 'border-gray-300' }} {{ $pat ? '' : 'opacity-70' }}">
                                    @foreach($shifts as $s)<option value="{{ $s->id }}" @selected((string) $val === (string) $s->id)>{{ $s->name }}</option>@endforeach
                                    <option value="" @selected($val === '' || $val === null)>Libur</option>
                                </select>
                            </td>
                            @endforeach
                            <td class="px-3 py-2 text-right whitespace-nowrap">
                                @if($canEdit)
                                <form id="pf-{{ $e->id }}" method="POST" action="{{ route('absensi.schedules.patterns.update') }}" class="inline">
                                    @csrf <input type="hidden" name="employee_ids[]" value="{{ $e->id }}">
                                    <button class="px-2.5 py-1 rounded-lg text-xs text-white" style="background:#1d4ed8" title="Simpan sebagai jadwal tetap"><i class="fas fa-floppy-disk"></i> Simpan</button>
                                </form>
                                @if($pat)
                                <form method="POST" action="{{ route('absensi.schedules.patterns.destroy', $e) }}" class="inline" onsubmit="return confirm('Hapus jadwal tetap {{ addslashes($e->full_name) }}? Karyawan kembali memakai shift default.')">
                                    @csrf @method('DELETE')
                                    <button class="p-1.5 text-gray-400 hover:text-red-600 rounded-lg hover:bg-red-50" title="Hapus jadwal tetap"><i class="fas fa-rotate-left text-xs"></i></button>
                                </form>
                                @endif
                                @endif
                            </td>
                        </tr>
                        @empty
                        <tr><td colspan="10" class="px-4 py-10 text-center text-gray-400">Tidak ada karyawan wajib absen.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        <p class="text-xs text-gray-400">Ubah pilihan hari lalu klik <b>Simpan</b> — jadwal langsung berlaku permanen mulai hari ini. Hari "Libur" memblokir absen; untuk lembur / tukar di hari tertentu pakai pengecualian tanggal di tab Kalender Minggu.</p>
    </div>

    {{-- ── Kalender minggu (jadwal efektif) ──────────────────────────────── --}}
    <div x-show="tab==='week'" x-cloak class="space-y-4">
        <div class="flex items-center justify-between">
            <a href="{{ request()->fullUrlWithQuery(['week' => $weekStart->copy()->subWeek()->toDateString()]) }}" class="px-3 py-1.5 rounded-lg text-sm border border-gray-300 text-gray-600 bg-white"><i class="fas fa-chevron-left"></i> Minggu lalu</a>
            <p class="font-semibold text-gray-800">{{ $weekStart->translatedFormat('d M') }} – {{ $weekEnd->translatedFormat('d M Y') }}</p>
            <a href="{{ request()->fullUrlWithQuery(['week' => $weekStart->copy()->addWeek()->toDateString()]) }}" class="px-3 py-1.5 rounded-lg text-sm border border-gray-300 text-gray-600 bg-white">Minggu depan <i class="fas fa-chevron-right"></i></a>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 text-xs text-gray-500 uppercase">
                        <tr>
                            <th class="px-3 py-3 text-left">Karyawan</th>
                            @for($d = $weekStart->copy(); $d->lte($weekEnd); $d->addDay())
                            <th class="px-2 py-3 text-left {{ $d->isToday() ? 'text-blue-700' : '' }}">{{ $days[$d->isoWeekday()] }} {{ $d->format('d/m') }}</th>
                            @endfor
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach($employees as $e)
                        <tr>
                            <td class="px-3 py-2 font-medium text-gray-800 min-w-[160px]">{{ $e->full_name }}</td>
                            @foreach($plans[$e->id] ?? [] as $date => $p)
                            <td class="px-1 py-1.5">
                                <button type="button" @if($canEdit) @click="openDate({{ $e->id }}, '{{ $date }}', '{{ $p['shift']?->id ?? '' }}')" @endif
                                    class="w-full min-w-[96px] text-left rounded-lg px-2 py-1 text-[11px] border {{ $p['source'] === 'date' ? 'border-amber-300' : 'border-transparent' }} {{ $p['off'] ? 'bg-red-50 text-red-600' : ($p['shift'] ? 'bg-blue-50 text-blue-700' : 'bg-gray-50 text-gray-400') }}"
                                    title="{{ ['date' => 'Pengecualian tanggal', 'pattern' => 'Jadwal tetap', 'default' => 'Shift default', 'free' => 'Belum ada shift'][$p['source']] }}{{ $p['note'] ? ': ' . $p['note'] : '' }}">
                                    @if($p['off'])
                                        <b>Libur</b>
                                    @elseif($p['shift'])
                                        <b>{{ $p['shift']->name }}</b><br>{{ substr($p['shift']->start_time, 0, 5) }}–{{ substr($p['shift']->end_time, 0, 5) }}
                                    @else
                                        Bebas
                                    @endif
                                    @if($p['source'] === 'date')<i class="fas fa-thumbtack text-amber-500 ml-0.5"></i>@endif
                                </button>
                            </td>
                            @endforeach
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
        <p class="text-xs text-gray-400"><i class="fas fa-thumbtack text-amber-500"></i> = pengecualian tanggal. @if($canEdit) Klik sel untuk mengubah jadwal tanggal itu saja. @endif</p>

        <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
            <div class="px-4 py-3 border-b border-gray-100"><h2 class="font-semibold text-gray-800">Pengecualian tanggal mendatang</h2></div>
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs text-gray-500 uppercase">
                    <tr><th class="px-4 py-2 text-left">Tanggal</th><th class="px-4 py-2 text-left">Karyawan</th><th class="px-4 py-2 text-left">Jadwal</th><th class="px-4 py-2 text-left">Catatan</th><th class="px-4 py-2 text-right">Aksi</th></tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($overrides as $o)
                    <tr>
                        <td class="px-4 py-2 whitespace-nowrap">{{ $o->date->translatedFormat('D, d M Y') }}</td>
                        <td class="px-4 py-2">{{ $o->employee?->full_name }}</td>
                        <td class="px-4 py-2">{!! $o->shift ? e($o->shift->name) : '<span class="text-red-600 font-semibold">Libur</span>' !!}</td>
                        <td class="px-4 py-2 text-gray-500 text-xs">{{ $o->note }} @if($o->creator)<span class="text-gray-400">· {{ $o->creator->name }}</span>@endif</td>
                        <td class="px-4 py-2 text-right">
                            @if($canEdit)
                            <form method="POST" action="{{ route('absensi.schedules.dates.destroy', $o) }}" onsubmit="return confirm('Hapus pengecualian ini?')">@csrf @method('DELETE')
                                <button class="p-1.5 text-gray-400 hover:text-red-600 rounded-lg hover:bg-red-50"><i class="fas fa-trash text-xs"></i></button>
                            </form>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="5" class="px-4 py-6 text-center text-gray-400">Tidak ada pengecualian.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @if($canEdit)
    <div x-show="dateOpen" x-cloak class="fixed inset-0 z-[9999] flex items-center justify-center p-4" style="background:rgba(0,0,0,.4)" @click.self="dateOpen=false">
        <div class="bg-white rounded-2xl shadow-xl w-full max-w-md">
            <form method="POST" action="{{ route('absensi.schedules.dates.store') }}" class="p-6 space-y-4">
                @csrf
                <h3 class="text-lg font-bold text-gray-800">Pengecualian Jadwal</h3>
                <p class="text-xs text-gray-500">Hanya untuk tanggal ini — jadwal tetap karyawan tidak berubah.</p>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Karyawan</label>
                    <select name="employee_id" x-model="date.employee_id" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm" data-no-search>
                        @foreach($employees as $e)<option value="{{ $e->id }}">{{ $e->full_name }}</option>@endforeach
                    </select>
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Dari tanggal</label>
                        <input type="date" name="date_from" x-model="date.from" required class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Sampai (opsional)</label>
                        <input type="date" name="date_to" x-model="date.to" :min="date.from" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                    </div>
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Jadwal</label>
                    <select name="shift_id" x-model="date.shift_id" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm" data-no-search>
                        @foreach($shifts as $s)<option value="{{ $s->id }}">{{ $s->name }} ({{ substr($s->start_time, 0, 5) }}–{{ substr($s->end_time, 0, 5) }})</option>@endforeach
                        <option value="">Libur</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Catatan</label>
                    <input type="text" name="note" maxlength="255" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm" placeholder="Tukar shift / masuk lembur / cuti bersama">
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="dateOpen=false" class="px-4 py-2 rounded-lg text-sm border border-gray-300 text-gray-600">Batal</button>
                    <button type="submit" class="px-4 py-2 rounded-lg text-sm text-white" style="background:#1d4ed8">Simpan</button>
                </div>
            </form>
        </div>
    </div>
    @endif
</div>

@push('scripts')
<script>
function schedulePage() {
    let tab = 'pattern';
    try { tab = localStorage.getItem('absensi.schedules.tab') || 'pattern'; } catch (e) {}
    return {
        tab, selected: [], dateOpen: false, date: { employee_id: '', from: '', to: '', shift_id: '' },
        init() { this.$watch('tab', v => { try { localStorage.setItem('absensi.schedules.tab', v); } catch (e) {} }); },
        toggleAll(on) { this.selected = on ? [...document.querySelectorAll('.row-check')].map(c => c.value) : []; },
        openDate(emp, d, shift) { this.date = { employee_id: String(emp), from: d, to: '', shift_id: shift }; this.dateOpen = true; },
    };
}
</script>
@endpush
@endsection
