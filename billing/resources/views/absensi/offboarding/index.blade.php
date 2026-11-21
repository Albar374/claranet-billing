@extends('layouts.app')

@section('title', 'Offboarding')

@section('content')
@php
    $d = fn ($date) => $date ? $date->translatedFormat('d M Y') : '-';
    $input = 'w-full border border-gray-300 rounded-lg px-3 py-2 text-sm';
    $oldEmp = (string) old('employee_id', '');
@endphp
<div class="space-y-6" x-data="{ open: {{ $errors->any() && old('type') ? 'true' : 'false' }}, emp: @js($oldEmp) }">

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Offboarding</h1>
            <p class="text-sm text-gray-500 mt-1">Resign, PHK, kontrak habis — checklist serah terima, pengembalian aset & settlement akhir (gaji terakhir, kasbon, sisa cuti)</p>
        </div>
        @if($canEdit)
        <button @click="open = true" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl text-sm font-medium text-white bg-red-600 hover:bg-red-700">
            <i class="fas fa-person-walking-arrow-right"></i> Mulai Offboarding
        </button>
        @endif
    </div>

    @if(session('success'))<div class="p-4 bg-green-50 border border-green-200 rounded-xl text-green-700 text-sm">&#10004; {{ session('success') }}</div>@endif
    @if(session('error'))<div class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-700 text-sm">&#9888; {{ session('error') }}</div>@endif
    @if($errors->any())<div class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-700 text-sm">&#9888; {{ $errors->first() }}</div>@endif

    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
        @foreach([['ALL', 'Semua', $counts->sum(), 'text-gray-800'], ['PROCESS', 'Diproses', $counts['PROCESS'] ?? 0, 'text-amber-600'], ['DONE', 'Selesai', $counts['DONE'] ?? 0, 'text-green-600'], ['CANCELLED', 'Dibatalkan', $counts['CANCELLED'] ?? 0, 'text-gray-500']] as [$st, $label, $val, $color])
        <a href="{{ route('absensi.offboarding.index', ['status' => $st]) }}"
           class="bg-white rounded-xl border shadow-sm p-4 hover:border-blue-300 {{ $status === $st ? 'border-blue-400 ring-1 ring-blue-200' : 'border-gray-100' }}">
            <p class="text-xs font-semibold text-gray-500 uppercase">{{ $label }}</p>
            <p class="text-2xl font-bold mt-1 {{ $color }}">{{ $val }}</p>
        </a>
        @endforeach
    </div>

    <form method="GET" class="bg-white rounded-xl border border-gray-100 shadow-sm p-4 flex flex-wrap gap-3 items-end">
        <input type="hidden" name="status" value="{{ $status }}">
        <div class="flex-1 min-w-[200px]">
            <label class="block text-xs font-medium text-gray-600 mb-1">Cari karyawan</label>
            <input type="text" name="search" value="{{ request('search') }}" placeholder="Nama / kode" class="{{ $input }}">
        </div>
        <button class="px-4 py-2 rounded-lg text-sm text-white" style="background:#1d4ed8"><i class="fas fa-filter"></i></button>
    </form>

    <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs text-gray-500 uppercase">
                    <tr>
                        <th class="px-4 py-3 text-left">Karyawan</th>
                        <th class="px-4 py-3 text-left">Jenis</th>
                        <th class="px-4 py-3 text-left">Pemberitahuan</th>
                        <th class="px-4 py-3 text-left">Hari terakhir</th>
                        <th class="px-4 py-3 text-left">Progres</th>
                        <th class="px-4 py-3 text-left">Status</th>
                        <th class="px-4 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($items as $o)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-3"><p class="font-medium text-gray-800">{{ $o->employee?->full_name ?? '-' }}</p><p class="text-xs text-gray-400">{{ $o->employee?->employee_code ?: '-' }}</p></td>
                        <td class="px-4 py-3 text-gray-700">{{ $o->type_label }}</td>
                        <td class="px-4 py-3 text-gray-600">{{ $d($o->notice_date) }}</td>
                        <td class="px-4 py-3 text-gray-600">{{ $d($o->last_working_date) }}</td>
                        <td class="px-4 py-3">
                            <div class="w-28 h-2 rounded-full bg-gray-100 overflow-hidden"><div class="h-2 bg-green-500" style="width: {{ $o->progress }}%"></div></div>
                            <p class="text-[11px] text-gray-400 mt-0.5">{{ $o->progress }}%</p>
                        </td>
                        <td class="px-4 py-3"><span class="px-2 py-0.5 rounded-full text-[11px] font-semibold {{ $o->status_badge }}">{{ $o->status_label }}</span></td>
                        <td class="px-4 py-3 text-right">
                            <a href="{{ route('absensi.offboarding.show', $o) }}" class="inline-flex items-center gap-1 px-2 py-1 text-xs font-medium text-blue-700 bg-blue-50 hover:bg-blue-100 rounded-lg"><i class="fas fa-folder-open text-[11px]"></i> Buka</a>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="7" class="px-4 py-10 text-center text-gray-400">Tidak ada data offboarding.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($items->hasPages())<div class="px-4 py-3 border-t border-gray-100">{{ $items->links() }}</div>@endif
    </div>

    @if($canEdit)
    <div x-show="open" x-cloak class="fixed inset-0 z-[9999] flex items-center justify-center p-4" style="background:rgba(0,0,0,.4)" @click.self="open=false">
        <div class="bg-white rounded-2xl shadow-xl w-full max-w-lg max-h-[92vh] overflow-y-auto">
            <form :action="'{{ url('absensi/karyawan') }}/' + emp + '/offboarding'" method="POST" class="p-6 space-y-4"
                  @submit="if (!emp) { $event.preventDefault(); alert('Pilih karyawan dulu.'); return; } if (!confirm('Mulai offboarding? Tanggal resign & akhir kontrak karyawan diisi hari kerja terakhir.')) $event.preventDefault();">
                @csrf
                <input type="hidden" name="employee_id" :value="emp">
                <h3 class="text-lg font-bold text-gray-800">Mulai Offboarding</h3>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Karyawan *</label>
                    <select x-model="emp" class="{{ $input }}">
                        <option value="">— Pilih karyawan —</option>
                        @foreach($employees as $e)<option value="{{ $e->id }}">{{ $e->full_name }}{{ $e->employee_code ? ' (' . $e->employee_code . ')' : '' }}</option>@endforeach
                    </select>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div class="sm:col-span-2">
                        <label class="block text-xs font-medium text-gray-600 mb-1">Jenis *</label>
                        <select name="type" required class="{{ $input }}" data-no-search>
                            @foreach(\App\Models\HrOffboarding::TYPES as $k => $v)<option value="{{ $k }}" @selected(old('type') === $k)>{{ $v }}</option>@endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Tanggal pemberitahuan *</label>
                        <input type="date" name="notice_date" required value="{{ old('notice_date', today()->toDateString()) }}" class="{{ $input }}">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Hari kerja terakhir *</label>
                        <input type="date" name="last_working_date" required value="{{ old('last_working_date', today()->addDays(30)->toDateString()) }}" class="{{ $input }}">
                    </div>
                    <div class="sm:col-span-2">
                        <label class="block text-xs font-medium text-gray-600 mb-1">Alasan</label>
                        <textarea name="reason" rows="2" maxlength="2000" class="{{ $input }}">{{ old('reason') }}</textarea>
                    </div>
                </div>
                <p class="text-xs text-gray-400">Checklist default & daftar aset inventaris yang dipegang karyawan dibuat otomatis. Gaji terakhir diprorata sampai hari kerja terakhir.</p>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="open=false" class="px-4 py-2 rounded-lg text-sm border border-gray-300 text-gray-600">Batal</button>
                    <button type="submit" class="px-4 py-2 rounded-lg text-sm text-white bg-red-600 hover:bg-red-700">Mulai</button>
                </div>
            </form>
        </div>
    </div>
    @endif
</div>
@endsection
