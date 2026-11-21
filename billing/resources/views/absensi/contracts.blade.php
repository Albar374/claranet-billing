@extends('layouts.app')

@section('title', 'Kontrak Karyawan')

@section('content')
@php
    $d = fn ($date) => $date ? $date->translatedFormat('d M Y') : '-';
    $input = 'w-full border border-gray-300 rounded-lg px-3 py-2 text-sm';
@endphp
<div class="space-y-6" x-data="{ open: {{ $errors->any() && old('contract_type') ? 'true' : 'false' }}, emp: @js((string) old('employee_id', '')), type: @js(old('contract_type', 'PKWT')) }">

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Kontrak Karyawan</h1>
            <p class="text-sm text-gray-500 mt-1">Kontrak PKWT / PKWTT / percobaan / magang — pengingat otomatis H-30, 14, 7 & 1 sebelum berakhir</p>
        </div>
        @if($canEdit)
        <button @click="open = true" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl text-sm font-medium text-white" style="background:#1d4ed8">
            <i class="fas fa-plus"></i> Tambah Kontrak
        </button>
        @endif
    </div>

    @if(session('success'))<div class="p-4 bg-green-50 border border-green-200 rounded-xl text-green-700 text-sm">&#10004; {{ session('success') }}</div>@endif
    @if(session('error'))<div class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-700 text-sm">&#9888; {{ session('error') }}</div>@endif
    @if($errors->any())<div class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-700 text-sm">&#9888; {{ $errors->first() }}</div>@endif

    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        @foreach([['active', 'Kontrak aktif', $stats['active'], 'fa-file-signature', 'bg-indigo-50 text-indigo-600'], ['expiring', 'Berakhir ≤ 30 hari', $stats['d30'], 'fa-hourglass-half', 'bg-amber-50 text-amber-600'], ['expiring', 'Lewat tapi masih aktif', $stats['expired'], 'fa-triangle-exclamation', 'bg-red-50 text-red-600'], [null, 'Karyawan tanpa kontrak aktif', $stats['no_contract'], 'fa-user-slash', 'bg-gray-50 text-gray-600']] as [$f, $label, $val, $icon, $color])
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5">
            <div class="flex items-center justify-between">
                <p class="text-xs font-semibold text-gray-500 uppercase">{{ $label }}</p>
                <span class="w-9 h-9 rounded-lg {{ $color }} flex items-center justify-center"><i class="fas {{ $icon }}"></i></span>
            </div>
            <p class="text-2xl font-bold text-gray-800 mt-2">{{ $val }}</p>
        </div>
        @endforeach
    </div>

    <form method="GET" class="bg-white rounded-xl border border-gray-100 shadow-sm p-4 grid grid-cols-2 md:grid-cols-5 gap-3 items-end">
        <div class="col-span-2">
            <label class="block text-xs font-medium text-gray-600 mb-1">Cari karyawan</label>
            <input type="text" name="search" value="{{ request('search') }}" placeholder="Nama / kode" class="{{ $input }}">
        </div>
        <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Tampilkan</label>
            <select name="filter" class="{{ $input }}" data-no-search>
                <option value="expiring" @selected($filter === 'expiring')>Akan berakhir ≤ 60 hari</option>
                <option value="active" @selected($filter === 'active')>Semua aktif</option>
                <option value="ended" @selected($filter === 'ended')>Berakhir / diperpanjang</option>
                <option value="all" @selected($filter === 'all')>Semua</option>
            </select>
        </div>
        <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Jenis</label>
            <select name="type" class="{{ $input }}" data-no-search>
                <option value="">Semua</option>
                @foreach(\App\Models\HrEmployeeContract::TYPES as $k => $v)<option value="{{ $k }}" @selected(request('type') === $k)>{{ $v }}</option>@endforeach
            </select>
        </div>
        <div class="flex gap-2">
            <button class="flex-1 px-4 py-2 rounded-lg text-sm text-white" style="background:#1d4ed8"><i class="fas fa-filter"></i></button>
            <a href="{{ route('absensi.contracts.index') }}" class="px-3 py-2 rounded-lg text-sm border border-gray-300 text-gray-600"><i class="fas fa-rotate-left"></i></a>
        </div>
    </form>

    <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs text-gray-500 uppercase">
                    <tr>
                        <th class="px-4 py-3 text-left">Karyawan</th>
                        <th class="px-4 py-3 text-left">Jenis / Nomor</th>
                        <th class="px-4 py-3 text-left">Periode</th>
                        <th class="px-4 py-3 text-left">Sisa</th>
                        <th class="px-4 py-3 text-left">Status</th>
                        <th class="px-4 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($contracts as $c)
                    @php $left = $c->days_left; @endphp
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-3"><p class="font-medium text-gray-800">{{ $c->employee?->full_name ?? '-' }}</p><p class="text-xs text-gray-400">{{ $c->employee?->employee_code ?: '-' }}</p></td>
                        <td class="px-4 py-3"><p class="text-gray-700">{{ $c->type_label }}</p><p class="text-xs text-gray-400">{{ $c->contract_number ?: '-' }}</p></td>
                        <td class="px-4 py-3 text-gray-600">{{ $d($c->start_date) }} – {{ $c->end_date ? $d($c->end_date) : 'tanpa batas' }}</td>
                        <td class="px-4 py-3">
                            @if($c->status !== 'ACTIVE' || $left === null)
                                <span class="text-gray-400">-</span>
                            @elseif($left < 0)
                                <span class="text-red-600 font-semibold">Lewat {{ abs($left) }} hari</span>
                            @else
                                <span class="{{ $left <= 30 ? 'text-amber-600 font-semibold' : 'text-gray-600' }}">{{ $left }} hari</span>
                            @endif
                        </td>
                        <td class="px-4 py-3"><span class="px-2 py-0.5 rounded-full text-[11px] font-semibold {{ $c->status_badge }}">{{ $c->status_label }}</span></td>
                        <td class="px-4 py-3 text-right whitespace-nowrap">
                            @if($c->employee)
                            <a href="{{ route('absensi.employees.profile', ['employee' => $c->employee_id, 'tab' => 'kontrak']) }}" class="inline-flex items-center gap-1 px-2 py-1 text-xs font-medium text-blue-700 bg-blue-50 hover:bg-blue-100 rounded-lg"><i class="fas fa-id-card text-[11px]"></i> Profil</a>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="6" class="px-4 py-10 text-center text-gray-400">Tidak ada kontrak sesuai filter.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($contracts->hasPages())<div class="px-4 py-3 border-t border-gray-100">{{ $contracts->links() }}</div>@endif
    </div>

    {{-- Modal tambah kontrak --}}
    @if($canEdit)
    <div x-show="open" x-cloak class="fixed inset-0 z-[9999] flex items-center justify-center p-4" style="background:rgba(0,0,0,.4)" @click.self="open=false">
        <div class="bg-white rounded-2xl shadow-xl w-full max-w-lg max-h-[92vh] overflow-y-auto">
            <form :action="'{{ url('absensi/karyawan') }}/' + emp + '/kontrak'" method="POST" enctype="multipart/form-data" class="p-6 space-y-4"
                  @submit="if (!emp) { $event.preventDefault(); alert('Pilih karyawan dulu.'); }">
                @csrf
                <input type="hidden" name="employee_id" :value="emp">
                <h3 class="text-lg font-bold text-gray-800">Tambah Kontrak</h3>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Karyawan *</label>
                    <select x-model="emp" class="{{ $input }}">
                        <option value="">— Pilih karyawan —</option>
                        @foreach($employees as $e)<option value="{{ $e->id }}">{{ $e->full_name }}{{ $e->employee_code ? ' (' . $e->employee_code . ')' : '' }}</option>@endforeach
                    </select>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Jenis kontrak *</label>
                        <select name="contract_type" x-model="type" required class="{{ $input }}" data-no-search>
                            @foreach(\App\Models\HrEmployeeContract::TYPES as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Nomor kontrak</label>
                        <input type="text" name="contract_number" maxlength="50" value="{{ old('contract_number') }}" class="{{ $input }}">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Tanggal mulai *</label>
                        <input type="date" name="start_date" required value="{{ old('start_date', today()->toDateString()) }}" class="{{ $input }}">
                    </div>
                    <div x-show="type !== 'PKWTT'">
                        <label class="block text-xs font-medium text-gray-600 mb-1">Tanggal berakhir</label>
                        <input type="date" name="end_date" value="{{ old('end_date') }}" class="{{ $input }}">
                    </div>
                    <div class="sm:col-span-2">
                        <label class="block text-xs font-medium text-gray-600 mb-1">File kontrak (pdf/jpg/png · maks 5 MB)</label>
                        <input type="file" name="file" accept=".pdf,.jpg,.jpeg,.png,.webp" class="w-full text-sm text-gray-600 file:mr-3 file:py-2 file:px-3 file:rounded-lg file:border-0 file:bg-blue-50 file:text-blue-700">
                    </div>
                    <div class="sm:col-span-2">
                        <label class="block text-xs font-medium text-gray-600 mb-1">Catatan</label>
                        <textarea name="notes" rows="2" maxlength="2000" class="{{ $input }}">{{ old('notes') }}</textarea>
                    </div>
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="open=false" class="px-4 py-2 rounded-lg text-sm border border-gray-300 text-gray-600">Batal</button>
                    <button type="submit" class="px-4 py-2 rounded-lg text-sm text-white" style="background:#1d4ed8">Simpan</button>
                </div>
            </form>
        </div>
    </div>
    @endif
</div>
@endsection
