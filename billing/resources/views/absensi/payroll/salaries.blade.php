@extends('layouts.app')

@section('title', 'Gaji Karyawan')

@section('content')
@php
    $rp = fn ($v) => 'Rp ' . number_format((float) $v, 0, ',', '.');
    // Data profil per karyawan untuk modal edit (Alpine).
    $payload = $employees->getCollection()->mapWithKeys(function ($e) {
        $p = $e->salaryProfile;
        return [$e->id => [
            'id'        => $e->id,
            'name'      => $e->full_name,
            'code'      => $e->employee_code,
            'action'    => route('absensi.salaries.update', $e),
            'profile'   => [
                'salary_type'                   => $p->salary_type ?? 'MONTHLY',
                'base_salary'                   => (float) ($p->base_salary ?? 0),
                'daily_rate'                    => (float) ($p->daily_rate ?? 0),
                'fixed_allowance'               => (float) ($p->fixed_allowance ?? 0),
                'transport_per_day'             => (float) ($p->transport_per_day ?? 0),
                'meal_per_day'                  => (float) ($p->meal_per_day ?? 0),
                'overtime_rate_per_hour'        => (float) ($p->overtime_rate_per_hour ?? 0),
                'late_deduction_per_occurrence' => (float) ($p->late_deduction_per_occurrence ?? 0),
                'late_deduction_per_minute'     => (float) ($p->late_deduction_per_minute ?? 0),
                'absent_deduction_mode'         => $p->absent_deduction_mode ?? 'PRORATE',
                'absent_deduction_amount'       => (float) ($p->absent_deduction_amount ?? 0),
                'bpjs_percent'                  => (float) ($p->bpjs_percent ?? 0),
                'tax_percent'                   => (float) ($p->tax_percent ?? 0),
                'ptkp_status'                   => $p->ptkp_status ?? 'TK/0',
                'tax_method'                    => $p->tax_method ?? 'PERCENT',
                'tax_borne_by_company'          => (bool) ($p->tax_borne_by_company ?? false),
                'bpjs_mode'                     => $p->bpjs_mode ?? 'PERCENT',
                'bpjs_kesehatan'                => $p ? (bool) ($p->bpjs_kesehatan ?? true) : true,
                'bpjs_jht'                      => $p ? (bool) ($p->bpjs_jht ?? true) : true,
                'bpjs_jp'                       => $p ? (bool) ($p->bpjs_jp ?? true) : true,
                'bpjs_jkk_jkm'                  => $p ? (bool) ($p->bpjs_jkk_jkm ?? true) : true,
                'jkk_rate'                      => (float) ($p->jkk_rate ?? 0.24),
                'bpjs_wage_base'                => ($p && $p->bpjs_wage_base !== null) ? (float) $p->bpjs_wage_base : '',
                'is_active'                     => $p ? (bool) $p->is_active : true,
                'notes'                         => $p->notes ?? '',
            ],
            'components' => $e->salaryComponents->map(fn ($c) => [
                'id' => $c->id, 'name' => $c->name, 'type' => $c->type, 'amount' => (float) $c->amount, 'is_active' => (bool) $c->is_active,
            ])->values()->all(),
        ]];
    });
@endphp
<div class="space-y-6" x-data="salaryAdmin(@js($payload))">

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Gaji Karyawan</h1>
            <p class="text-sm text-gray-500 mt-1">Profil gaji di-set sekali dan berlaku terus sampai diubah. Slip gaji dihitung otomatis dari absensi, izin, lembur & jadwal shift.</p>
        </div>
        <a href="{{ route('absensi.payroll.index') }}" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl text-sm font-medium border border-gray-300 text-gray-700 bg-white hover:bg-gray-50">
            <i class="fas fa-file-invoice-dollar"></i> Penggajian
        </a>
    </div>

    @if(session('success'))<div class="p-4 bg-green-50 border border-green-200 rounded-xl text-green-700 text-sm">&#10004; {{ session('success') }}</div>@endif
    @if(session('error'))<div class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-700 text-sm">&#9888; {{ session('error') }}</div>@endif
    @if($errors->any())<div class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-700 text-sm">&#9888; {{ $errors->first() }}</div>@endif

    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        @foreach([
            ['', 'Karyawan aktif', $stats['employees'], 'fa-users', 'bg-indigo-50 text-indigo-600'],
            ['set', 'Profil gaji aktif', $stats['set'], 'fa-circle-check', 'bg-green-50 text-green-600'],
            ['missing', 'Belum di-set', $stats['missing'], 'fa-triangle-exclamation', 'bg-amber-50 text-amber-600'],
            ['inactive', 'Tidak ikut digaji', $stats['inactive'], 'fa-circle-pause', 'bg-gray-100 text-gray-500'],
        ] as [$key, $label, $val, $icon, $color])
        <a href="{{ route('absensi.salaries.index', array_filter(['profile' => $key ?: null, 'department_id' => request('department_id'), 'search' => request('search')])) }}"
           class="bg-white rounded-xl border shadow-sm p-5 hover:border-blue-300 {{ request('profile', '') === $key ? 'border-blue-400 ring-1 ring-blue-200' : 'border-gray-100' }}">
            <div class="flex items-center justify-between">
                <p class="text-xs font-semibold text-gray-500 uppercase">{{ $label }}</p>
                <span class="w-9 h-9 rounded-lg {{ $color }} flex items-center justify-center"><i class="fas {{ $icon }}"></i></span>
            </div>
            <p class="text-2xl font-bold text-gray-800 mt-2">{{ $val }}</p>
        </a>
        @endforeach
    </div>
    <p class="text-xs text-gray-500 -mt-3"><i class="fas fa-circle-info text-blue-500"></i> Estimasi gaji pokok + tunjangan tetap karyawan bulanan: <b class="text-gray-700">{{ $rp($stats['monthly']) }}</b> / bulan (belum termasuk transport, makan, lembur & potongan).</p>

    <form method="GET" class="bg-white rounded-xl border border-gray-100 shadow-sm p-4 grid grid-cols-2 md:grid-cols-4 gap-3 items-end">
        <div class="col-span-2 md:col-span-1">
            <label class="block text-xs font-medium text-gray-600 mb-1">Cari</label>
            <input type="text" name="search" value="{{ request('search') }}" placeholder="Nama / kode / jabatan" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
        </div>
        <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Departemen</label>
            <select name="department_id" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                <option value="">Semua</option>
                <option value="none" @selected(request('department_id') === 'none')>Tanpa departemen</option>
                @foreach($departments as $d)<option value="{{ $d->id }}" @selected((string) request('department_id') === (string) $d->id)>{{ $d->name }}</option>@endforeach
            </select>
        </div>
        <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Profil gaji</label>
            <select name="profile" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                <option value="">Semua</option>
                <option value="set" @selected(request('profile') === 'set')>Sudah di-set</option>
                <option value="missing" @selected(request('profile') === 'missing')>Belum di-set</option>
                <option value="inactive" @selected(request('profile') === 'inactive')>Tidak ikut digaji</option>
            </select>
        </div>
        <div class="flex gap-2">
            <button class="flex-1 px-4 py-2 rounded-lg text-sm text-white" style="background:#1d4ed8"><i class="fas fa-filter"></i> Filter</button>
            <a href="{{ route('absensi.salaries.index') }}" class="px-3 py-2 rounded-lg text-sm border border-gray-300 text-gray-600"><i class="fas fa-rotate-left"></i></a>
        </div>
    </form>

    <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs text-gray-500 uppercase">
                    <tr>
                        <th class="px-4 py-3 text-left">Karyawan</th>
                        <th class="px-4 py-3 text-left">Departemen</th>
                        <th class="px-4 py-3 text-left">Tipe</th>
                        <th class="px-4 py-3 text-right">Gaji Pokok / Upah</th>
                        <th class="px-4 py-3 text-right">Tunjangan</th>
                        <th class="px-4 py-3 text-right">Per Hari Hadir</th>
                        <th class="px-4 py-3 text-left">Komponen</th>
                        <th class="px-4 py-3 text-left">Status</th>
                        <th class="px-4 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($employees as $e)
                    @php
                        $p = $e->salaryProfile;
                        $earn = $e->salaryComponents->where('is_active', true)->where('type', 'EARNING');
                        $ded  = $e->salaryComponents->where('is_active', true)->where('type', 'DEDUCTION');
                    @endphp
                    <tr class="hover:bg-gray-50 align-top">
                        <td class="px-4 py-3">
                            <p class="font-medium text-gray-800">{{ $e->full_name }}</p>
                            <p class="text-xs text-gray-400">{{ $e->employee_code }}@if($e->position?->name ?? $e->title) · {{ $e->position?->name ?? $e->title }}@endif</p>
                        </td>
                        <td class="px-4 py-3 text-gray-600">{{ $e->department?->name ?? '—' }}</td>
                        <td class="px-4 py-3 whitespace-nowrap">
                            @if($p)
                            <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold {{ $p->salary_type === 'DAILY' ? 'bg-purple-100 text-purple-700' : 'bg-blue-100 text-blue-700' }}">{{ $p->salary_type === 'DAILY' ? 'Harian' : 'Bulanan' }}</span>
                            @else
                            <span class="text-xs text-gray-400">—</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-right whitespace-nowrap text-gray-800 font-medium">
                            @if($p){{ $p->salary_type === 'DAILY' ? $rp($p->daily_rate) . ' /hari' : $rp($p->base_salary) }}@else — @endif
                        </td>
                        <td class="px-4 py-3 text-right whitespace-nowrap text-gray-700">{{ $p ? $rp($p->fixed_allowance) : '—' }}</td>
                        <td class="px-4 py-3 text-right whitespace-nowrap text-xs text-gray-600">
                            @if($p)
                            <p>Transport {{ $rp($p->transport_per_day) }}</p>
                            <p>Makan {{ $rp($p->meal_per_day) }}</p>
                            @else — @endif
                        </td>
                        <td class="px-4 py-3 text-xs text-gray-600">
                            @if($earn->isEmpty() && $ded->isEmpty())
                            <span class="text-gray-400">—</span>
                            @else
                            @if($earn->isNotEmpty())<p class="text-green-700">+ {{ $earn->count() }} tunjangan ({{ $rp($earn->sum('amount')) }})</p>@endif
                            @if($ded->isNotEmpty())<p class="text-red-600">− {{ $ded->count() }} potongan ({{ $rp($ded->sum('amount')) }})</p>@endif
                            @endif
                        </td>
                        <td class="px-4 py-3 whitespace-nowrap">
                            @if(!$p)
                            <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-amber-100 text-amber-700">Belum di-set</span>
                            @elseif($p->is_active)
                            <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-green-100 text-green-700">Aktif</span>
                            @else
                            <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-gray-100 text-gray-600">Tidak digaji</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-right whitespace-nowrap">
                            @if($canEdit)
                            <button type="button" @click="open({{ $e->id }})" class="px-2.5 py-1 rounded-lg text-xs text-white" style="background:#1d4ed8"><i class="fas fa-pen"></i> {{ $p ? 'Ubah' : 'Atur' }}</button>
                            @else
                            <button type="button" @click="open({{ $e->id }})" class="px-2.5 py-1 rounded-lg text-xs border border-gray-300 text-gray-600"><i class="fas fa-eye"></i> Lihat</button>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="9" class="px-4 py-10 text-center text-gray-400">Tidak ada karyawan aktif yang cocok dengan filter.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($employees->hasPages())<div class="px-4 py-3 border-t border-gray-100">{{ $employees->links() }}</div>@endif
    </div>

    {{-- Modal profil gaji --}}
    <div x-show="modal" x-cloak class="fixed inset-0 z-[9999] flex items-center justify-center p-4" style="background:rgba(0,0,0,.4)" @click.self="modal=false">
        <div class="bg-white rounded-2xl shadow-xl w-full max-w-3xl max-h-[92vh] overflow-y-auto">
            <form :action="emp.action" method="POST" class="p-6 space-y-5">
                @csrf
                @method('PUT')
                <div>
                    <h3 class="text-lg font-bold text-gray-800">Profil Gaji</h3>
                    <p class="text-sm text-gray-500" x-text="emp.name + ' (' + emp.code + ')'"></p>
                </div>

                <fieldset class="space-y-5" @disabled(!$canEdit)>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Tipe gaji *</label>
                        <select name="salary_type" x-model="f.salary_type" data-no-search class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                            <option value="MONTHLY">Bulanan</option>
                            <option value="DAILY">Harian (per hari hadir)</option>
                        </select>
                    </div>
                    <div x-show="f.salary_type === 'MONTHLY'">
                        <label class="block text-xs font-medium text-gray-600 mb-1">Gaji pokok / bulan *</label>
                        <input type="number" name="base_salary" x-model="f.base_salary" min="0" step="1" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                    </div>
                    <div x-show="f.salary_type === 'DAILY'">
                        <label class="block text-xs font-medium text-gray-600 mb-1">Upah / hari hadir *</label>
                        <input type="number" name="daily_rate" x-model="f.daily_rate" min="0" step="1" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Tunjangan tetap / bulan</label>
                        <input type="number" name="fixed_allowance" x-model="f.fixed_allowance" min="0" step="1" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                    </div>
                </div>

                <div>
                    <p class="text-xs font-semibold text-gray-500 uppercase mb-2">Per hari hadir & lembur</p>
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                        <div>
                            <label class="block text-xs font-medium text-gray-600 mb-1">Uang transport / hari</label>
                            <input type="number" name="transport_per_day" x-model="f.transport_per_day" min="0" step="1" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-600 mb-1">Uang makan / hari</label>
                            <input type="number" name="meal_per_day" x-model="f.meal_per_day" min="0" step="1" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-600 mb-1">Lembur / jam</label>
                            <input type="number" name="overtime_rate_per_hour" x-model="f.overtime_rate_per_hour" min="0" step="1" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                        </div>
                    </div>
                </div>

                <div>
                    <p class="text-xs font-semibold text-gray-500 uppercase mb-2">Potongan</p>
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                        <div>
                            <label class="block text-xs font-medium text-gray-600 mb-1">Telat / kejadian</label>
                            <input type="number" name="late_deduction_per_occurrence" x-model="f.late_deduction_per_occurrence" min="0" step="1" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-600 mb-1">Telat / menit</label>
                            <input type="number" name="late_deduction_per_minute" x-model="f.late_deduction_per_minute" min="0" step="1" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-600 mb-1">Potongan alpa</label>
                            <select name="absent_deduction_mode" x-model="f.absent_deduction_mode" data-no-search class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                                <option value="PRORATE">Prorata gaji pokok</option>
                                <option value="FIXED">Nominal tetap / hari</option>
                            </select>
                        </div>
                        <div x-show="f.absent_deduction_mode === 'FIXED'">
                            <label class="block text-xs font-medium text-gray-600 mb-1">Nominal alpa / hari</label>
                            <input type="number" name="absent_deduction_amount" x-model="f.absent_deduction_amount" min="0" step="1" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                        </div>
                    </div>
                    <p class="text-xs text-gray-400 mt-2">Alpa = hari kerja terjadwal tanpa hadir & tanpa izin. Potongan alpa hanya untuk gaji bulanan (gaji harian otomatis hanya dibayar per hari hadir).</p>
                </div>

                {{-- PPh 21 --}}
                <div>
                    <p class="text-xs font-semibold text-gray-500 uppercase mb-2">PPh 21</p>
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                        <div>
                            <label class="block text-xs font-medium text-gray-600 mb-1">Metode pajak</label>
                            <select name="tax_method" x-model="f.tax_method" data-no-search class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                                @foreach(\App\Http\Controllers\SalaryProfileController::TAX_METHODS as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-600 mb-1">Status PTKP</label>
                            <select name="ptkp_status" x-model="f.ptkp_status" data-no-search class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                                @foreach(\App\Http\Controllers\SalaryProfileController::PTKP_STATUSES as $k)<option value="{{ $k }}">{{ $k }}</option>@endforeach
                            </select>
                        </div>
                        <div x-show="f.tax_method === 'PERCENT'">
                            <label class="block text-xs font-medium text-gray-600 mb-1">PPh21 (% bruto)</label>
                            <input type="number" name="tax_percent" x-model="f.tax_percent" min="0" max="100" step="0.01" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                        </div>
                        <label x-show="f.tax_method !== 'NONE'" class="sm:col-span-3 inline-flex items-center gap-2 text-sm text-gray-700">
                            <input type="checkbox" name="tax_borne_by_company" value="1" x-model="f.tax_borne_by_company"> PPh 21 ditanggung perusahaan (tidak dipotong dari gaji, tetap dilaporkan)
                        </label>
                    </div>
                    <p x-show="f.tax_method === 'TER'" class="text-xs text-gray-400 mt-2">TER: Januari–November memakai tarif efektif rata-rata bulanan sesuai kategori PTKP (A/B/C); Desember / bulan terakhir karyawan dihitung ulang setahun dengan tarif Pasal 17. Status PTKP juga dipakai untuk bukti potong 1721-A1.</p>
                </div>

                {{-- BPJS --}}
                <div>
                    <p class="text-xs font-semibold text-gray-500 uppercase mb-2">BPJS</p>
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                        <div>
                            <label class="block text-xs font-medium text-gray-600 mb-1">Mode BPJS</label>
                            <select name="bpjs_mode" x-model="f.bpjs_mode" data-no-search class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                                @foreach(\App\Http\Controllers\SalaryProfileController::BPJS_MODES as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach
                            </select>
                        </div>
                        <div x-show="f.bpjs_mode === 'PERCENT'">
                            <label class="block text-xs font-medium text-gray-600 mb-1">BPJS karyawan (% gaji pokok)</label>
                            <input type="number" name="bpjs_percent" x-model="f.bpjs_percent" min="0" max="100" step="0.01" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                        </div>
                        <div x-show="f.bpjs_mode === 'OFFICIAL'">
                            <label class="block text-xs font-medium text-gray-600 mb-1">Dasar upah BPJS</label>
                            <input type="number" name="bpjs_wage_base" x-model="f.bpjs_wage_base" min="0" step="1" placeholder="Kosong = gaji pokok + tunjangan" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                        </div>
                        <div x-show="f.bpjs_mode === 'OFFICIAL'">
                            <label class="block text-xs font-medium text-gray-600 mb-1">Tarif JKK perusahaan</label>
                            <select name="jkk_rate" x-model="f.jkk_rate" data-no-search class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                                @foreach(['0.24' => 'sangat rendah', '0.54' => 'rendah', '0.89' => 'sedang', '1.27' => 'tinggi', '1.74' => 'sangat tinggi'] as $rate => $risk)
                                <option value="{{ $rate }}">{{ str_replace('.', ',', $rate) }}% (risiko {{ $risk }})</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div x-show="f.bpjs_mode === 'OFFICIAL'" class="mt-3 grid grid-cols-1 sm:grid-cols-2 gap-2 text-sm text-gray-700">
                        <label class="inline-flex items-center gap-2"><input type="checkbox" name="bpjs_kesehatan" value="1" x-model="f.bpjs_kesehatan"> BPJS Kesehatan <span class="text-xs text-gray-400">(karyawan 1%, perusahaan 4%)</span></label>
                        <label class="inline-flex items-center gap-2"><input type="checkbox" name="bpjs_jht" value="1" x-model="f.bpjs_jht"> JHT <span class="text-xs text-gray-400">(karyawan 2%, perusahaan 3,7%)</span></label>
                        <label class="inline-flex items-center gap-2"><input type="checkbox" name="bpjs_jp" value="1" x-model="f.bpjs_jp"> Jaminan Pensiun <span class="text-xs text-gray-400">(karyawan 1%, perusahaan 2%)</span></label>
                        <label class="inline-flex items-center gap-2"><input type="checkbox" name="bpjs_jkk_jkm" value="1" x-model="f.bpjs_jkk_jkm"> JKK & JKM <span class="text-xs text-gray-400">(ditanggung perusahaan)</span></label>
                    </div>
                    <p x-show="f.bpjs_mode === 'OFFICIAL'" class="text-xs text-gray-400 mt-2">Iuran perusahaan tidak mengurangi gaji bersih — tampil sebagai informasi di slip & masuk biaya perusahaan. Batas upah BPJS Kesehatan & JP mengikuti ketentuan.</p>
                </div>

                <div>
                    <div class="flex items-center justify-between mb-2">
                        <p class="text-xs font-semibold text-gray-500 uppercase">Komponen tambahan tetap / bulan</p>
                        @if($canEdit)
                        <button type="button" @click="addComponent()" class="px-2.5 py-1 rounded-lg text-xs border border-blue-300 text-blue-700 hover:bg-blue-50"><i class="fas fa-plus"></i> Tambah komponen</button>
                        @endif
                    </div>
                    <div class="space-y-2">
                        <template x-for="(c, i) in components" :key="c.key">
                            <div class="grid grid-cols-12 gap-2 items-center">
                                <input type="hidden" :name="'components[' + i + '][id]'" :value="c.id || ''">
                                <input type="text" :name="'components[' + i + '][name]'" x-model="c.name" maxlength="100" placeholder="Nama (mis. Tunjangan jabatan)" class="col-span-12 sm:col-span-5 border border-gray-300 rounded-lg px-3 py-2 text-sm">
                                <select :name="'components[' + i + '][type]'" x-model="c.type" data-no-search class="col-span-5 sm:col-span-2 border border-gray-300 rounded-lg px-2 py-2 text-sm">
                                    <option value="EARNING">Tunjangan</option>
                                    <option value="DEDUCTION">Potongan</option>
                                </select>
                                <input type="number" :name="'components[' + i + '][amount]'" x-model="c.amount" min="0" step="1" placeholder="Nominal" class="col-span-7 sm:col-span-3 border border-gray-300 rounded-lg px-3 py-2 text-sm">
                                <label class="col-span-8 sm:col-span-1 inline-flex items-center gap-1 text-xs text-gray-600">
                                    <input type="checkbox" :name="'components[' + i + '][is_active]'" value="1" x-model="c.is_active"> Aktif
                                </label>
                                @if($canEdit)
                                <button type="button" @click="components.splice(i, 1)" class="col-span-4 sm:col-span-1 p-2 text-gray-400 hover:text-red-600" title="Hapus"><i class="fas fa-trash"></i></button>
                                @endif
                            </div>
                        </template>
                        <p x-show="!components.length" class="text-xs text-gray-400">Belum ada komponen tambahan.</p>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 items-end">
                    <div class="sm:col-span-2">
                        <label class="block text-xs font-medium text-gray-600 mb-1">Catatan</label>
                        <input type="text" name="notes" x-model="f.notes" maxlength="255" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                    </div>
                    <label class="inline-flex items-center gap-2 text-sm text-gray-700 pb-2">
                        <input type="checkbox" name="is_active" value="1" x-model="f.is_active"> Ikut dihitung penggajian
                    </label>
                </div>
                </fieldset>

                <div class="flex justify-end gap-2 pt-2 border-t border-gray-100">
                    <button type="button" @click="modal=false" class="px-4 py-2 rounded-lg text-sm border border-gray-300 text-gray-600">{{ $canEdit ? 'Batal' : 'Tutup' }}</button>
                    @if($canEdit)
                    <button type="submit" class="px-4 py-2 rounded-lg text-sm text-white" style="background:#1d4ed8">Simpan</button>
                    @endif
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
function salaryAdmin(rows) {
    let seq = 0;
    return {
        rows,
        modal: false,
        emp: { action: '', name: '', code: '' },
        f: {},
        components: [],
        open(id) {
            const row = this.rows[id];
            if (!row) return;
            this.emp = row;
            this.f = Object.assign({}, row.profile);
            // Nilai select JKK berupa string ("0.24") agar cocok dengan opsi.
            this.f.jkk_rate = Number(this.f.jkk_rate || 0.24).toFixed(2);
            this.components = row.components.map(c => Object.assign({ key: ++seq }, c));
            this.modal = true;
        },
        addComponent() {
            this.components.push({ key: ++seq, id: null, name: '', type: 'EARNING', amount: 0, is_active: true });
        },
    };
}
</script>
@endpush
