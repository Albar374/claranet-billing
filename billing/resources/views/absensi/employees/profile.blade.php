@extends('layouts.app')

@section('title', 'Profil ' . $employee->full_name)

@section('content')
@php
    $rp = fn ($v) => 'Rp ' . number_format((float) $v, 0, ',', '.');
    $d  = fn ($date) => $date ? $date->translatedFormat('d M Y') : '-';
    $tabs = \App\Http\Controllers\EmployeeDataController::TABS;
    $active = $contracts->firstWhere('status', 'ACTIVE'); // urut mulai terbaru
    $processOb = $offboardings->firstWhere('status', 'PROCESS');
    $contractJson = $contracts->map(fn ($c) => [
        'id' => $c->id, 'contract_type' => $c->contract_type, 'contract_number' => $c->contract_number,
        'start_date' => $c->start_date?->toDateString(), 'end_date' => $c->end_date?->toDateString(),
        'status' => $c->status, 'notes' => $c->notes,
    ])->values();
    $input = 'w-full border border-gray-300 rounded-lg px-3 py-2 text-sm disabled:bg-gray-50';
@endphp
<div class="space-y-6" x-data="empProfile()">

    {{-- Header --}}
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div class="flex items-center gap-4">
            <div class="w-14 h-14 rounded-full bg-blue-100 text-blue-700 flex items-center justify-center text-lg font-bold shrink-0">{{ $employee->initials }}</div>
            <div>
                <h1 class="text-2xl font-bold text-gray-800">{{ $employee->full_name }}</h1>
                <p class="text-sm text-gray-500 mt-0.5">
                    {{ $employee->employee_code ?: '-' }}
                    · {{ $employee->position?->name ?? ($employee->title ?: 'Tanpa jabatan') }}
                    · {{ $employee->department?->name ?? 'Tanpa departemen' }}
                </p>
                <div class="flex flex-wrap gap-1.5 mt-1.5">
                    <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-indigo-100 text-indigo-700">{{ \App\Models\HrEmployee::EMPLOYMENT_STATUSES[$employee->employment_status] ?? $employee->employment_status }}</span>
                    @if($employee->resigned_at)
                        <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-red-100 text-red-700">Resign {{ $d($employee->resigned_at) }}</span>
                    @endif
                    @if(!$employee->is_active)
                        <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-gray-100 text-gray-600">Nonaktif</span>
                    @endif
                    @if($employee->tenure_label)
                        <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-green-100 text-green-700">Masa kerja {{ $employee->tenure_label }}</span>
                    @endif
                </div>
            </div>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('absensi.employees.index') }}" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl text-sm font-medium border border-gray-300 text-gray-700 bg-white hover:bg-gray-50">
                <i class="fas fa-arrow-left"></i> Daftar Karyawan
            </a>
            <a href="{{ route('absensi.employees.face.edit', $employee) }}" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl text-sm font-medium border border-gray-300 text-gray-700 bg-white hover:bg-gray-50">
                <i class="fas fa-camera"></i> Rekam Wajah
            </a>
        </div>
    </div>

    @if(session('success'))<div class="p-4 bg-green-50 border border-green-200 rounded-xl text-green-700 text-sm">&#10004; {{ session('success') }}</div>@endif
    @if(session('error'))<div class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-700 text-sm">&#9888; {{ session('error') }}</div>@endif
    @if($errors->any())<div class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-700 text-sm">&#9888; {{ $errors->first() }}</div>@endif

    {{-- Tab --}}
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-1.5 flex gap-1 overflow-x-auto">
        @foreach($tabs as $key => [$label, $icon])
        <button type="button" @click="go('{{ $key }}')"
                :class="tab === '{{ $key }}' ? 'bg-blue-600 text-white' : 'text-gray-600 hover:bg-gray-100'"
                class="flex-1 min-w-max inline-flex items-center justify-center gap-2 px-3 py-2 rounded-lg text-sm font-medium transition-colors">
            <i class="fas {{ $icon }} text-xs"></i> {{ $label }}
        </button>
        @endforeach
    </div>

    {{-- ═══ Data Pribadi ═══ --}}
    <div x-show="tab === 'pribadi'" x-cloak class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5 space-y-3 text-sm">
            <h3 class="font-semibold text-gray-800">Kepegawaian</h3>
            @foreach([
                ['Role billing', $employee->role_label],
                ['Jabatan', $employee->position?->name ?? ($employee->title ?: '-')],
                ['Departemen', $employee->department?->name ?? '-'],
                ['Atasan langsung', $employee->manager?->full_name ?? '-'],
                ['Status kerja', \App\Models\HrEmployee::EMPLOYMENT_STATUSES[$employee->employment_status] ?? ($employee->employment_status ?: '-')],
                ['Tanggal masuk', $d($employee->joined_at)],
                ['Masa kerja', $employee->tenure_label ?? '-'],
                ['Akhir kontrak', $d($employee->contract_end_date)],
                ['Kontrak aktif', $active ? $active->type_label . ($active->contract_number ? ' · ' . $active->contract_number : '') : '-'],
                ['Shift', $employee->shift?->name ?? 'Bebas pilih'],
                ['Lokasi kantor', $employee->officeLocation?->name ?? 'Terdekat'],
                ['Jatah cuti / tahun', $employee->leave_balance . ' hari'],
                ['Tanggal resign', $d($employee->resigned_at)],
            ] as [$k, $v])
            <div class="flex justify-between gap-3 border-b border-gray-50 pb-2">
                <span class="text-gray-500">{{ $k }}</span>
                <span class="text-gray-800 font-medium text-right">{{ $v }}</span>
            </div>
            @endforeach
            <p class="text-xs text-gray-400">Jabatan, departemen, status & tanggal masuk diubah lewat tombol Edit di daftar Karyawan.</p>
        </div>

        <form method="POST" action="{{ route('absensi.employees.profile.update', $employee) }}" class="lg:col-span-2 bg-white rounded-xl border border-gray-100 shadow-sm p-5 space-y-4">
            @csrf @method('PUT')
            <h3 class="font-semibold text-gray-800">Data Pribadi</h3>
            <fieldset @disabled(!$can['edit']) class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">NIK (KTP)</label>
                    <input type="text" name="nik" maxlength="20" value="{{ old('nik', $employee->nik) }}" class="{{ $input }}">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">NPWP</label>
                    <input type="text" name="npwp" maxlength="25" value="{{ old('npwp', $employee->npwp) }}" class="{{ $input }}">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Tempat lahir</label>
                    <input type="text" name="birth_place" maxlength="100" value="{{ old('birth_place', $employee->birth_place) }}" class="{{ $input }}">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Tanggal lahir</label>
                    <input type="date" name="birth_date" value="{{ old('birth_date', $employee->birth_date?->toDateString()) }}" class="{{ $input }}">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Jenis kelamin</label>
                    <select name="gender" class="{{ $input }}" data-no-search>
                        <option value="">—</option>
                        @foreach(\App\Models\HrEmployee::GENDERS as $k => $v)<option value="{{ $k }}" @selected(old('gender', $employee->gender) === $k)>{{ $v }}</option>@endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Status perkawinan</label>
                    <select name="marital_status" class="{{ $input }}" data-no-search>
                        <option value="">—</option>
                        @foreach(\App\Models\HrEmployee::MARITAL_STATUSES as $k => $v)<option value="{{ $k }}" @selected(old('marital_status', $employee->marital_status) === $k)>{{ $v }}</option>@endforeach
                    </select>
                </div>
                <div class="sm:col-span-2">
                    <label class="block text-xs font-medium text-gray-600 mb-1">Alamat</label>
                    <textarea name="address" rows="2" maxlength="1000" class="{{ $input }}">{{ old('address', $employee->address) }}</textarea>
                </div>
                <div class="sm:col-span-2">
                    <label class="block text-xs font-medium text-gray-600 mb-1">Kontak darurat (nama · hubungan · no. HP)</label>
                    <input type="text" name="emergency_contact" maxlength="150" value="{{ old('emergency_contact', $employee->emergency_contact) }}" class="{{ $input }}" placeholder="Siti · Istri · 08xxxxxxxxxx">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Bank</label>
                    <input type="text" name="bank_name" maxlength="100" value="{{ old('bank_name', $employee->bank_name) }}" class="{{ $input }}">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">No. rekening</label>
                    <input type="text" name="bank_account_number" maxlength="50" value="{{ old('bank_account_number', $employee->bank_account_number) }}" class="{{ $input }}">
                </div>
                <div class="sm:col-span-2">
                    <label class="block text-xs font-medium text-gray-600 mb-1">Atas nama rekening</label>
                    <input type="text" name="bank_account_holder" maxlength="100" value="{{ old('bank_account_holder', $employee->bank_account_holder) }}" class="{{ $input }}">
                </div>
            </fieldset>
            @if($can['edit'])
            <div class="flex justify-end">
                <button class="px-4 py-2 rounded-lg text-sm text-white" style="background:#1d4ed8"><i class="fas fa-floppy-disk mr-1"></i> Simpan Data Pribadi</button>
            </div>
            @endif
        </form>
    </div>

    {{-- ═══ Kontrak ═══ --}}
    <div x-show="tab === 'kontrak'" x-cloak class="space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <p class="text-sm text-gray-500">Kontrak aktif terbaru menyinkronkan status kerja & tanggal akhir kontrak karyawan. Pengingat dikirim H-30/14/7/1.</p>
            @if($can['contracts'])
            <button type="button" @click="openContract(null)" class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-sm font-medium text-white" style="background:#1d4ed8">
                <i class="fas fa-plus"></i> Tambah Kontrak
            </button>
            @endif
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 text-xs text-gray-500 uppercase">
                        <tr>
                            <th class="px-4 py-3 text-left">Jenis / Nomor</th>
                            <th class="px-4 py-3 text-left">Periode</th>
                            <th class="px-4 py-3 text-left">Sisa</th>
                            <th class="px-4 py-3 text-left">Status</th>
                            <th class="px-4 py-3 text-left">Catatan</th>
                            <th class="px-4 py-3 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse($contracts as $c)
                        @php $left = $c->days_left; @endphp
                        <tr class="hover:bg-gray-50">
                            <td class="px-4 py-3"><p class="font-medium text-gray-800">{{ $c->type_label }}</p><p class="text-xs text-gray-400">{{ $c->contract_number ?: '-' }}</p></td>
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
                            <td class="px-4 py-3 text-xs text-gray-500 max-w-xs">{{ $c->notes ?: '-' }}</td>
                            <td class="px-4 py-3 text-right whitespace-nowrap">
                                <div class="inline-flex items-center gap-1">
                                    @if($c->file_path)
                                    <a href="{{ route('absensi.employees.contract-file', $c) }}" class="p-1.5 text-gray-400 hover:text-blue-600 rounded-lg hover:bg-blue-50" title="Unduh file"><i class="fas fa-download text-xs"></i></a>
                                    @endif
                                    @if($can['contracts'])
                                    <button type="button" @click="openContract({{ $c->id }})" class="p-1.5 text-gray-400 hover:text-blue-600 rounded-lg hover:bg-blue-50" title="Edit"><i class="fas fa-pen text-xs"></i></button>
                                    <form method="POST" action="{{ route('absensi.contracts.destroy', $c) }}" onsubmit="return confirm('Hapus kontrak ini?')">
                                        @csrf @method('DELETE')
                                        <button class="p-1.5 text-gray-400 hover:text-red-600 rounded-lg hover:bg-red-50" title="Hapus"><i class="fas fa-trash text-xs"></i></button>
                                    </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                        @empty
                        <tr><td colspan="6" class="px-4 py-10 text-center text-gray-400">Belum ada kontrak kerja.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    {{-- ═══ Dokumen ═══ --}}
    <div x-show="tab === 'dokumen'" x-cloak class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <div class="lg:col-span-2 bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 text-xs text-gray-500 uppercase">
                        <tr>
                            <th class="px-4 py-3 text-left">Dokumen</th>
                            <th class="px-4 py-3 text-left">Nomor</th>
                            <th class="px-4 py-3 text-left">Berlaku s/d</th>
                            <th class="px-4 py-3 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse($documents as $doc)
                        <tr class="hover:bg-gray-50">
                            <td class="px-4 py-3"><p class="font-medium text-gray-800">{{ $doc->type_label }}</p><p class="text-xs text-gray-400">{{ $doc->notes ?: '' }}</p></td>
                            <td class="px-4 py-3 text-gray-600">{{ $doc->doc_number ?: '-' }}</td>
                            <td class="px-4 py-3">
                                @if($doc->expiry_state === 'expired')
                                    <span class="text-red-600 font-semibold">{{ $d($doc->expires_at) }} (kedaluwarsa)</span>
                                @elseif($doc->expiry_state === 'soon')
                                    <span class="text-amber-600 font-semibold">{{ $d($doc->expires_at) }}</span>
                                @else
                                    <span class="text-gray-600">{{ $d($doc->expires_at) }}</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right whitespace-nowrap">
                                <div class="inline-flex items-center gap-1">
                                    @if($doc->file_path)
                                    <a href="{{ route('absensi.documents.download', $doc) }}" class="p-1.5 text-gray-400 hover:text-blue-600 rounded-lg hover:bg-blue-50" title="Unduh"><i class="fas fa-download text-xs"></i></a>
                                    @endif
                                    @if($can['edit'])
                                    <form method="POST" action="{{ route('absensi.documents.destroy', $doc) }}" onsubmit="return confirm('Hapus dokumen ini?')">
                                        @csrf @method('DELETE')
                                        <button class="p-1.5 text-gray-400 hover:text-red-600 rounded-lg hover:bg-red-50" title="Hapus"><i class="fas fa-trash text-xs"></i></button>
                                    </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                        @empty
                        <tr><td colspan="4" class="px-4 py-10 text-center text-gray-400">Belum ada dokumen.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        @if($can['edit'])
        <form method="POST" action="{{ route('absensi.documents.store', $employee) }}" enctype="multipart/form-data" class="bg-white rounded-xl border border-gray-100 shadow-sm p-5 space-y-3 h-fit">
            @csrf
            <h3 class="font-semibold text-gray-800">Tambah Dokumen</h3>
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Jenis dokumen *</label>
                <select name="doc_type" required class="{{ $input }}" data-no-search>
                    @foreach(\App\Models\HrEmployeeDocument::TYPES as $k => $v)<option value="{{ $k }}" @selected(old('doc_type') === $k)>{{ $v }}</option>@endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Nomor dokumen</label>
                <input type="text" name="doc_number" maxlength="60" value="{{ old('doc_number') }}" class="{{ $input }}">
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Berlaku sampai (opsional)</label>
                <input type="date" name="expires_at" value="{{ old('expires_at') }}" class="{{ $input }}">
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Catatan</label>
                <input type="text" name="notes" maxlength="255" value="{{ old('notes') }}" class="{{ $input }}">
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">File (pdf/jpg/png · maks 5 MB)</label>
                <input type="file" name="file" accept=".pdf,.jpg,.jpeg,.png,.webp" class="w-full text-sm text-gray-600 file:mr-3 file:py-2 file:px-3 file:rounded-lg file:border-0 file:bg-blue-50 file:text-blue-700">
            </div>
            <p class="text-xs text-gray-400"><i class="fas fa-lock mr-1"></i> File disimpan privat; hanya HR & karyawan ybs. yang bisa mengunduh.</p>
            <button class="w-full px-4 py-2 rounded-lg text-sm text-white" style="background:#1d4ed8"><i class="fas fa-upload mr-1"></i> Simpan Dokumen</button>
        </form>
        @endif
    </div>

    {{-- ═══ Riwayat ═══ --}}
    <div x-show="tab === 'riwayat'" x-cloak class="bg-white rounded-xl border border-gray-100 shadow-sm p-5">
        @forelse($histories as $h)
        <div class="flex gap-3 pb-4 {{ $loop->last ? '' : 'border-b border-gray-50 mb-4' }}">
            <div class="w-9 h-9 rounded-full bg-indigo-50 text-indigo-600 flex items-center justify-center shrink-0">
                <i class="fas {{ ['POSITION' => 'fa-briefcase', 'DEPARTMENT' => 'fa-sitemap', 'STATUS' => 'fa-user-tag', 'SALARY' => 'fa-money-bill-wave', 'CONTRACT' => 'fa-file-signature', 'RESIGN' => 'fa-person-walking-arrow-right'][$h->change_type] ?? 'fa-circle' }} text-xs"></i>
            </div>
            <div class="min-w-0">
                <p class="text-sm font-semibold text-gray-800">{{ $h->type_label }}
                    <span class="text-xs font-normal text-gray-400">· {{ $d($h->effective_date) }}</span>
                </p>
                <p class="text-sm text-gray-600">
                    @if($h->old_value)<span class="line-through text-gray-400">{{ $h->old_value }}</span> <i class="fas fa-arrow-right text-[10px] text-gray-400 mx-1"></i>@endif
                    {{ $h->new_value ?? '-' }}
                </p>
                @if($h->notes)<p class="text-xs text-gray-500 mt-0.5">{{ $h->notes }}</p>@endif
                <p class="text-[11px] text-gray-400 mt-0.5">oleh {{ $h->createdBy?->name ?? 'Sistem' }} · {{ $h->created_at?->translatedFormat('d M Y H:i') }}</p>
            </div>
        </div>
        @empty
        <p class="text-center text-sm text-gray-400 py-8">Belum ada riwayat. Perubahan jabatan, departemen, status kerja, gaji, kontrak & resign tercatat otomatis.</p>
        @endforelse
    </div>

    {{-- ═══ Saldo Cuti ═══ --}}
    <div x-show="tab === 'cuti'" x-cloak class="space-y-4">
        <form method="GET" class="flex flex-wrap items-end gap-3">
            <input type="hidden" name="tab" value="cuti">
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Tahun</label>
                <select name="year" onchange="this.form.submit()" class="border border-gray-300 rounded-lg px-3 py-2 text-sm" data-no-search>
                    @foreach(range(now()->year + 1, now()->year - 4) as $y)<option value="{{ $y }}" @selected($year === $y)>{{ $y }}</option>@endforeach
                </select>
            </div>
            @if(\Illuminate\Support\Facades\Route::has('absensi.leave-balances.index'))
            <a href="{{ route('absensi.leave-balances.index', ['year' => $year]) }}" class="text-sm text-blue-600 hover:underline mb-2">Semua saldo cuti <i class="fas fa-arrow-right text-xs"></i></a>
            @endif
        </form>
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
            @foreach([['Hak cuti ' . $balance['year'], $balance['entitlement'], 'fa-umbrella-beach', 'bg-indigo-50 text-indigo-600'], ['Terpakai', $balance['used'], 'fa-circle-check', 'bg-green-50 text-green-600'], ['Menunggu', $balance['pending'], 'fa-hourglass-half', 'bg-amber-50 text-amber-600'], ['Sisa', $balance['remaining'], 'fa-calendar-check', 'bg-blue-50 text-blue-600']] as [$label, $val, $icon, $color])
            <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5">
                <div class="flex items-center justify-between">
                    <p class="text-xs font-semibold text-gray-500 uppercase">{{ $label }}</p>
                    <span class="w-9 h-9 rounded-lg {{ $color }} flex items-center justify-center"><i class="fas {{ $icon }}"></i></span>
                </div>
                <p class="text-2xl font-bold text-gray-800 mt-2">{{ $val }} <span class="text-sm font-normal text-gray-400">hari</span></p>
            </div>
            @endforeach
        </div>
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            <div class="lg:col-span-2 bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
                <div class="px-5 py-3 border-b border-gray-100 font-semibold text-gray-800 text-sm">Cuti Tahunan {{ $year }}</div>
                <table class="w-full text-sm">
                    <tbody class="divide-y divide-gray-100">
                        @forelse($annualLeaves as $l)
                        <tr>
                            <td class="px-5 py-3 text-gray-700">{{ $d($l->date_start) }}@if(!$l->date_start->equalTo($l->date_end)) – {{ $d($l->date_end) }}@endif</td>
                            <td class="px-5 py-3 text-gray-500">{{ \App\Services\LeaveBalanceService::workingDays($employee, $l->date_start, $l->date_end) }} hari kerja</td>
                            <td class="px-5 py-3 text-right"><span class="px-2 py-0.5 rounded-full text-[11px] font-semibold {{ $l->status_badge }}">{{ $l->status_label }}</span></td>
                        </tr>
                        @empty
                        <tr><td class="px-5 py-8 text-center text-gray-400">Belum ada cuti tahunan di {{ $year }}.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <form method="POST" action="{{ route('absensi.leave-balances.update', $employee) }}" class="bg-white rounded-xl border border-gray-100 shadow-sm p-5 space-y-3 h-fit">
                @csrf @method('PUT')
                <input type="hidden" name="year" value="{{ $year }}">
                <h3 class="font-semibold text-gray-800">Atur Saldo {{ $year }}</h3>
                <fieldset @disabled(!$can['leave']) class="space-y-3">
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Jatah cuti (hari)</label>
                        <input type="number" name="quota" min="0" max="365" required value="{{ $balance['quota'] }}" class="{{ $input }}">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Sisa tahun lalu (hari)</label>
                        <input type="number" name="carried_over" min="0" max="365" value="{{ $balance['carried_over'] }}" class="{{ $input }}">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Penyesuaian (boleh negatif)</label>
                        <input type="number" name="adjustment" min="-365" max="365" value="{{ $balance['adjustment'] }}" class="{{ $input }}">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Catatan</label>
                        <input type="text" name="notes" maxlength="255" value="{{ $balanceRow?->notes }}" class="{{ $input }}" placeholder="mis. potong cuti bersama">
                    </div>
                </fieldset>
                @if($can['leave'])
                <button class="w-full px-4 py-2 rounded-lg text-sm text-white" style="background:#1d4ed8">Simpan Saldo</button>
                @else
                <p class="text-xs text-gray-400">Butuh akses Edit menu Saldo Cuti untuk mengubah.</p>
                @endif
            </form>
        </div>
    </div>

    {{-- ═══ Gaji ringkas ═══ --}}
    <div x-show="tab === 'gaji'" x-cloak class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5 space-y-3 text-sm">
            <div class="flex items-center justify-between">
                <h3 class="font-semibold text-gray-800">Profil Gaji</h3>
                @if($can['salary'] && \Illuminate\Support\Facades\Route::has('absensi.salaries.index'))
                <a href="{{ route('absensi.salaries.index', ['search' => $employee->full_name]) }}" class="text-xs text-blue-600 hover:underline">Kelola</a>
                @endif
            </div>
            @php $sp = $employee->salaryProfile; @endphp
            @if($sp && $can['salary'])
                @foreach([
                    ['Tipe', $sp->salary_type_label],
                    [$sp->salary_type === 'DAILY' ? 'Upah harian' : 'Gaji pokok', $rp($sp->salary_type === 'DAILY' ? $sp->daily_rate : $sp->base_salary)],
                    ['Tunjangan tetap', $rp($sp->fixed_allowance)],
                    ['Transport / hari', $rp($sp->transport_per_day)],
                    ['Makan / hari', $rp($sp->meal_per_day)],
                    ['Status', $sp->is_active ? 'Ikut penggajian' : 'Tidak ikut penggajian'],
                ] as [$k, $v])
                <div class="flex justify-between gap-3 border-b border-gray-50 pb-2">
                    <span class="text-gray-500">{{ $k }}</span><span class="text-gray-800 font-medium">{{ $v }}</span>
                </div>
                @endforeach
            @elseif(!$can['salary'])
                <p class="text-gray-400">Butuh akses menu Gaji Karyawan untuk melihat profil gaji.</p>
            @else
                <p class="text-gray-400">Belum ada profil gaji.</p>
            @endif
        </div>
        <div class="lg:col-span-2 bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
            <div class="px-5 py-3 border-b border-gray-100 font-semibold text-gray-800 text-sm">Slip Gaji Terakhir</div>
            <table class="w-full text-sm">
                <tbody class="divide-y divide-gray-100">
                    @forelse($can['payroll'] ? $payslips : collect() as $s)
                    <tr class="hover:bg-gray-50">
                        <td class="px-5 py-3"><p class="font-medium text-gray-800">{{ $s->slip_number }}</p><p class="text-xs text-gray-400">{{ $s->period?->label ?? $s->period?->period }}</p></td>
                        <td class="px-5 py-3 text-gray-600">{{ \App\Models\HrPayrollPeriod::STATUSES[$s->status] ?? $s->status }}</td>
                        <td class="px-5 py-3 text-right font-semibold text-gray-800">{{ $rp($s->net) }}</td>
                        <td class="px-5 py-3 text-right">
                            @if(\Illuminate\Support\Facades\Route::has('absensi.payroll.payslip.show'))
                            <a href="{{ route('absensi.payroll.payslip.show', $s) }}" class="text-xs text-blue-600 hover:underline">Detail</a>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr><td class="px-5 py-8 text-center text-gray-400">{{ $can['payroll'] ? 'Belum ada slip gaji.' : 'Butuh akses menu Penggajian untuk melihat slip.' }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- ═══ Kasbon ringkas ═══ --}}
    <div x-show="tab === 'kasbon'" x-cloak class="space-y-4">
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5 flex flex-wrap items-center justify-between gap-3">
            <div>
                <p class="text-xs font-semibold text-gray-500 uppercase">Sisa kasbon berjalan</p>
                <p class="text-2xl font-bold text-gray-800 mt-1">{{ $rp($loanOutstanding) }}</p>
            </div>
            @if($can['loans'] && \Illuminate\Support\Facades\Route::has('absensi.loans.index'))
            <a href="{{ route('absensi.loans.index') }}" class="text-sm text-blue-600 hover:underline">Menu Kasbon <i class="fas fa-arrow-right text-xs"></i></a>
            @endif
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
            <table class="w-full text-sm">
                <tbody class="divide-y divide-gray-100">
                    @forelse($loans as $loan)
                    <tr class="hover:bg-gray-50">
                        <td class="px-5 py-3"><p class="font-medium text-gray-800">{{ $loan->loan_number }}</p><p class="text-xs text-gray-400">{{ $loan->purpose }}</p></td>
                        <td class="px-5 py-3 text-gray-600">{{ $rp($loan->approved_amount ?? $loan->amount) }} · {{ $loan->installments }}x</td>
                        <td class="px-5 py-3 text-gray-600">Sisa {{ $rp($loan->remaining) }}</td>
                        <td class="px-5 py-3 text-right">
                            <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-gray-100 text-gray-700">{{ $loan->status_label }}</span>
                            @if($can['loans'] && \Illuminate\Support\Facades\Route::has('absensi.loans.show'))
                            <a href="{{ route('absensi.loans.show', $loan) }}" class="ml-2 text-xs text-blue-600 hover:underline">Detail</a>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr><td class="px-5 py-8 text-center text-gray-400">Belum ada kasbon.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- ═══ Offboarding ═══ --}}
    <div x-show="tab === 'offboarding'" x-cloak class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <div class="lg:col-span-2 bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
            <div class="px-5 py-3 border-b border-gray-100 font-semibold text-gray-800 text-sm">Riwayat Offboarding</div>
            <table class="w-full text-sm">
                <tbody class="divide-y divide-gray-100">
                    @forelse($offboardings as $ob)
                    <tr class="hover:bg-gray-50">
                        <td class="px-5 py-3"><p class="font-medium text-gray-800">{{ $ob->type_label }}</p><p class="text-xs text-gray-400">Pemberitahuan {{ $d($ob->notice_date) }} · terakhir {{ $d($ob->last_working_date) }}</p></td>
                        <td class="px-5 py-3 text-gray-600">{{ $ob->progress }}%</td>
                        <td class="px-5 py-3 text-right">
                            <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold {{ $ob->status_badge }}">{{ $ob->status_label }}</span>
                            @if($can['offboarding_view'])
                            <a href="{{ route('absensi.offboarding.show', $ob) }}" class="ml-2 text-xs text-blue-600 hover:underline">Buka</a>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr><td class="px-5 py-8 text-center text-gray-400">Belum pernah offboarding.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($can['offboarding'] && !$processOb)
        <form method="POST" action="{{ route('absensi.offboarding.store', $employee) }}" class="bg-white rounded-xl border border-gray-100 shadow-sm p-5 space-y-3 h-fit"
              onsubmit="return confirm('Mulai offboarding {{ addslashes($employee->full_name) }}? Tanggal resign & akhir kontrak diisi hari kerja terakhir.')">
            @csrf
            <h3 class="font-semibold text-gray-800">Mulai Offboarding</h3>
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Jenis *</label>
                <select name="type" required class="{{ $input }}" data-no-search>
                    @foreach(\App\Models\HrOffboarding::TYPES as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Tanggal pemberitahuan *</label>
                <input type="date" name="notice_date" required value="{{ today()->toDateString() }}" class="{{ $input }}">
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Hari kerja terakhir *</label>
                <input type="date" name="last_working_date" required value="{{ today()->addDays(30)->toDateString() }}" class="{{ $input }}">
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Alasan</label>
                <textarea name="reason" rows="2" maxlength="2000" class="{{ $input }}"></textarea>
            </div>
            <p class="text-xs text-gray-400">Gaji terakhir otomatis diprorata sampai hari kerja terakhir.</p>
            <button class="w-full px-4 py-2 rounded-lg text-sm text-white bg-red-600 hover:bg-red-700"><i class="fas fa-person-walking-arrow-right mr-1"></i> Mulai Offboarding</button>
        </form>
        @elseif($processOb)
        <div class="bg-amber-50 border border-amber-200 rounded-xl p-5 text-sm text-amber-800 h-fit">
            <i class="fas fa-circle-info mr-1"></i> Offboarding sedang diproses ({{ $processOb->progress }}%).
            @if($can['offboarding_view'])<a href="{{ route('absensi.offboarding.show', $processOb) }}" class="font-semibold underline">Lanjutkan</a>@endif
        </div>
        @endif
    </div>

    {{-- Modal kontrak --}}
    @if($can['contracts'])
    <div x-show="cOpen" x-cloak class="fixed inset-0 z-[9999] flex items-center justify-center p-4" style="background:rgba(0,0,0,.4)" @click.self="cOpen=false">
        <div class="bg-white rounded-2xl shadow-xl w-full max-w-lg max-h-[92vh] overflow-y-auto">
            <form :action="cAction" method="POST" enctype="multipart/form-data" class="p-6 space-y-4">
                @csrf
                <template x-if="c.id"><input type="hidden" name="_method" value="PUT"></template>
                <h3 class="text-lg font-bold text-gray-800" x-text="c.id ? 'Edit Kontrak' : 'Tambah Kontrak'"></h3>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Jenis kontrak *</label>
                        <select name="contract_type" x-model="c.contract_type" required class="{{ $input }}" data-no-search>
                            @foreach(\App\Models\HrEmployeeContract::TYPES as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Nomor kontrak</label>
                        <input type="text" name="contract_number" maxlength="50" x-model="c.contract_number" class="{{ $input }}">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Tanggal mulai *</label>
                        <input type="date" name="start_date" required x-model="c.start_date" class="{{ $input }}">
                    </div>
                    <div x-show="c.contract_type !== 'PKWTT'">
                        <label class="block text-xs font-medium text-gray-600 mb-1">Tanggal berakhir</label>
                        <input type="date" name="end_date" x-model="c.end_date" class="{{ $input }}">
                    </div>
                    <div x-show="c.id">
                        <label class="block text-xs font-medium text-gray-600 mb-1">Status</label>
                        <select name="status" x-model="c.status" class="{{ $input }}" data-no-search :disabled="!c.id">
                            @foreach(\App\Models\HrEmployeeContract::STATUSES as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach
                        </select>
                    </div>
                    <div class="sm:col-span-2">
                        <label class="block text-xs font-medium text-gray-600 mb-1">File kontrak (pdf/jpg/png · maks 5 MB)</label>
                        <input type="file" name="file" accept=".pdf,.jpg,.jpeg,.png,.webp" class="w-full text-sm text-gray-600 file:mr-3 file:py-2 file:px-3 file:rounded-lg file:border-0 file:bg-blue-50 file:text-blue-700">
                    </div>
                    <div class="sm:col-span-2">
                        <label class="block text-xs font-medium text-gray-600 mb-1">Catatan</label>
                        <textarea name="notes" rows="2" maxlength="2000" x-model="c.notes" class="{{ $input }}"></textarea>
                    </div>
                </div>
                <p class="text-xs text-gray-400" x-show="!c.id">Kontrak aktif sebelumnya otomatis ditandai "Diperpanjang".</p>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="cOpen=false" class="px-4 py-2 rounded-lg text-sm border border-gray-300 text-gray-600">Batal</button>
                    <button type="submit" class="px-4 py-2 rounded-lg text-sm text-white" style="background:#1d4ed8">Simpan</button>
                </div>
            </form>
        </div>
    </div>
    @endif
</div>

@push('scripts')
<script>
function empProfile() {
    return {
        tab: {{ Js::from($tab) }},
        cOpen: false, cAction: '', c: {},
        contracts: {{ Js::from($contractJson) }},
        go(t) {
            this.tab = t;
            try {
                const u = new URL(window.location.href);
                u.searchParams.set('tab', t);
                window.history.replaceState({}, '', u.toString());
            } catch (e) {}
        },
        openContract(id) {
            const found = id ? this.contracts.find(x => x.id === id) : null;
            if (found) {
                this.c = { ...found, contract_number: found.contract_number || '', end_date: found.end_date || '', notes: found.notes || '' };
                this.cAction = '{{ url('absensi/kontrak') }}/' + found.id;
            } else {
                this.c = { id: null, contract_type: 'PKWT', contract_number: '', start_date: '{{ today()->toDateString() }}', end_date: '', status: 'ACTIVE', notes: '' };
                this.cAction = '{{ route('absensi.contracts.store', $employee) }}';
            }
            this.cOpen = true;
        },
    };
}
</script>
@endpush
@endsection
