@extends('layouts.app')

@section('title', 'Penggajian')

@section('content')
@php
    $rp = fn ($v) => 'Rp ' . number_format((float) $v, 0, ',', '.');
    $badges = ['DRAFT' => 'bg-amber-100 text-amber-700', 'APPROVED' => 'bg-blue-100 text-blue-700', 'PAID' => 'bg-green-100 text-green-700'];
    $statuses = \App\Models\HrPayrollPeriod::STATUSES;
    $typeBadges = \App\Http\Controllers\PayrollController::TYPE_BADGES;
    $oldType = old('type', 'REGULAR');
@endphp
<div class="space-y-6" x-data="{ modal: {{ $errors->any() && old('period') ? 'true' : 'false' }}, type: @js($oldType) }">

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Penggajian</h1>
            <p class="text-sm text-gray-500 mt-1">Periode gaji bulanan: hitung slip dari absensi → setujui (periode terkunci) → dibayar Finance. Periode THR & Bonus dibuat terpisah.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('absensi.salaries.index') }}" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl text-sm font-medium border border-gray-300 text-gray-700 bg-white hover:bg-gray-50">
                <i class="fas fa-money-bill-wave"></i> Gaji Karyawan
            </a>
            @if(\Illuminate\Support\Facades\Route::has('absensi.commissions.index'))
            <a href="{{ route('absensi.commissions.index') }}" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl text-sm font-medium border border-gray-300 text-gray-700 bg-white hover:bg-gray-50">
                <i class="fas fa-hand-holding-dollar"></i> Komisi
            </a>
            @endif
            @if(\Illuminate\Support\Facades\Route::has('absensi.payroll.a1'))
            <a href="{{ route('absensi.payroll.a1') }}" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl text-sm font-medium border border-gray-300 text-gray-700 bg-white hover:bg-gray-50">
                <i class="fas fa-file-signature"></i> Bukti Potong A1
            </a>
            @endif
            @if($canEdit)
            <button @click="modal = true" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl text-sm font-medium text-white" style="background:#1d4ed8">
                <i class="fas fa-plus"></i> Buat Periode
            </button>
            @endif
        </div>
    </div>

    @if(session('success'))<div class="p-4 bg-green-50 border border-green-200 rounded-xl text-green-700 text-sm">&#10004; {{ session('success') }}</div>@endif
    @if(session('error'))<div class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-700 text-sm">&#9888; {{ session('error') }}</div>@endif
    @if($errors->any())<div class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-700 text-sm">&#9888; {{ $errors->first() }}</div>@endif

    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        @foreach([['', 'Total periode', $counts->sum(), 'fa-calendar', 'bg-indigo-50 text-indigo-600'], ['DRAFT', $statuses['DRAFT'], $counts['DRAFT'] ?? 0, 'fa-pen-ruler', 'bg-amber-50 text-amber-600'], ['APPROVED', $statuses['APPROVED'], $counts['APPROVED'] ?? 0, 'fa-lock', 'bg-blue-50 text-blue-600'], ['PAID', $statuses['PAID'], $counts['PAID'] ?? 0, 'fa-circle-check', 'bg-green-50 text-green-600']] as [$st, $label, $val, $icon, $color])
        <a href="{{ route('absensi.payroll.index', $st ? ['status' => $st] : []) }}"
           class="bg-white rounded-xl border shadow-sm p-5 hover:border-blue-300 {{ request('status', '') === $st ? 'border-blue-400 ring-1 ring-blue-200' : 'border-gray-100' }}">
            <div class="flex items-center justify-between">
                <p class="text-xs font-semibold text-gray-500 uppercase">{{ $label }}</p>
                <span class="w-9 h-9 rounded-lg {{ $color }} flex items-center justify-center"><i class="fas {{ $icon }}"></i></span>
            </div>
            <p class="text-2xl font-bold text-gray-800 mt-2">{{ $val }}</p>
        </a>
        @endforeach
    </div>

    <form method="GET" class="bg-white rounded-xl border border-gray-100 shadow-sm p-4 grid grid-cols-2 md:grid-cols-4 gap-3 items-end">
        <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Tahun</label>
            <select name="year" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                <option value="">Semua</option>
                @foreach($years as $y)<option value="{{ $y }}" @selected((string) request('year') === (string) $y)>{{ $y }}</option>@endforeach
            </select>
        </div>
        <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Status</label>
            <select name="status" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                <option value="">Semua</option>
                @foreach($statuses as $k => $v)<option value="{{ $k }}" @selected(request('status') === $k)>{{ $v }}</option>@endforeach
            </select>
        </div>
        <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Tipe</label>
            <select name="type" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                <option value="">Semua</option>
                @foreach($types as $k => $v)<option value="{{ $k }}" @selected(request('type') === $k)>{{ $v }}</option>@endforeach
            </select>
        </div>
        <div class="flex gap-2 col-span-2 md:col-span-1">
            <button class="flex-1 px-4 py-2 rounded-lg text-sm text-white" style="background:#1d4ed8"><i class="fas fa-filter"></i> Filter</button>
            <a href="{{ route('absensi.payroll.index') }}" class="px-3 py-2 rounded-lg text-sm border border-gray-300 text-gray-600"><i class="fas fa-rotate-left"></i></a>
        </div>
    </form>

    <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs text-gray-500 uppercase">
                    <tr>
                        <th class="px-4 py-3 text-left">Periode</th>
                        <th class="px-4 py-3 text-left">Rentang</th>
                        <th class="px-4 py-3 text-right">Karyawan</th>
                        <th class="px-4 py-3 text-right">Bruto</th>
                        <th class="px-4 py-3 text-right">Potongan</th>
                        <th class="px-4 py-3 text-right">Neto</th>
                        <th class="px-4 py-3 text-left">Status</th>
                        <th class="px-4 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($periods as $p)
                    <tr class="hover:bg-gray-50 align-top">
                        <td class="px-4 py-3">
                            <div class="flex items-center gap-1.5 flex-wrap">
                                <a href="{{ route('absensi.payroll.show', $p) }}" class="font-medium text-gray-800 hover:text-blue-700">{{ \App\Http\Controllers\PayrollController::periodTitle($p) }}</a>
                                <span class="px-1.5 py-0.5 rounded text-[10px] font-semibold {{ $typeBadges[$p->type ?? 'REGULAR'] ?? 'bg-gray-100 text-gray-700' }}">{{ $types[$p->type ?? 'REGULAR'] ?? $p->type }}</span>
                            </div>
                            <p class="text-xs text-gray-400">{{ $p->period }}@if($p->calculated_at) · dihitung {{ \Illuminate\Support\Carbon::parse($p->calculated_at)->format('d/m/Y H:i') }}@endif</p>
                        </td>
                        <td class="px-4 py-3 whitespace-nowrap text-gray-600">{{ \Illuminate\Support\Carbon::parse($p->start_date)->format('d/m/Y') }} – {{ \Illuminate\Support\Carbon::parse($p->end_date)->format('d/m/Y') }}</td>
                        <td class="px-4 py-3 text-right text-gray-700">{{ $p->employee_count }}</td>
                        <td class="px-4 py-3 text-right whitespace-nowrap text-gray-700">{{ $rp($p->total_gross) }}</td>
                        <td class="px-4 py-3 text-right whitespace-nowrap text-red-600">{{ $rp($p->total_deductions) }}</td>
                        <td class="px-4 py-3 text-right whitespace-nowrap font-semibold text-gray-800">{{ $rp($p->total_net) }}</td>
                        <td class="px-4 py-3 whitespace-nowrap">
                            <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold {{ $badges[$p->status] ?? 'bg-gray-100 text-gray-700' }}">
                                @if($p->status !== 'DRAFT')<i class="fas fa-lock text-[9px]"></i>@endif {{ $statuses[$p->status] ?? $p->status }}
                            </span>
                            @if($p->status === 'PAID' && $p->paid_at)<p class="text-[11px] text-gray-400 mt-1">{{ \Illuminate\Support\Carbon::parse($p->paid_at)->format('d/m/Y') }}</p>@endif
                        </td>
                        <td class="px-4 py-3 text-right whitespace-nowrap">
                            <a href="{{ route('absensi.payroll.show', $p) }}" class="px-2.5 py-1 rounded-lg text-xs border border-gray-300 text-gray-700 hover:bg-gray-50"><i class="fas fa-eye"></i> Detail</a>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="8" class="px-4 py-10 text-center text-gray-400">Belum ada periode gaji. @if($canEdit)Klik <b>Buat Periode</b> untuk memulai.@endif</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($periods->hasPages())<div class="px-4 py-3 border-t border-gray-100">{{ $periods->links() }}</div>@endif
    </div>

    {{-- Modal buat periode --}}
    @if($canEdit)
    <div x-show="modal" x-cloak class="fixed inset-0 z-[9999] flex items-center justify-center p-4" style="background:rgba(0,0,0,.4)" @click.self="modal=false">
        <div class="bg-white rounded-2xl shadow-xl w-full max-w-md">
            <form action="{{ route('absensi.payroll.store') }}" method="POST" class="p-6 space-y-4">
                @csrf
                <h3 class="text-lg font-bold text-gray-800">Buat Periode Gaji</h3>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Tipe periode *</label>
                    <div class="grid grid-cols-3 gap-2">
                        @foreach($types as $k => $v)
                        <label class="flex items-center justify-center gap-1.5 px-3 py-2 rounded-lg border text-sm cursor-pointer"
                               :class="type === '{{ $k }}' ? 'border-blue-500 bg-blue-50 text-blue-700 font-medium' : 'border-gray-300 text-gray-600'">
                            <input type="radio" name="type" value="{{ $k }}" x-model="type" class="sr-only"> {{ $v }}
                        </label>
                        @endforeach
                    </div>
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Bulan *</label>
                    <input type="month" name="period" value="{{ old('period', $suggest) }}" required class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                </div>
                <div x-show="type !== 'REGULAR'" x-cloak>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Nama periode</label>
                    <input type="text" name="label" value="{{ old('label') }}" maxlength="100" :placeholder="type === 'THR' ? 'mis. THR Idul Fitri 1448 H' : 'mis. Bonus Akhir Tahun'" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                </div>
                <div x-show="type !== 'REGULAR'" x-cloak>
                    <label class="block text-xs font-medium text-gray-600 mb-1"><span x-text="type === 'THR' ? 'Tanggal acuan (hari raya) *' : 'Tanggal bayar'"></span></label>
                    <input type="date" name="pay_date" value="{{ old('pay_date') }}" :required="type === 'THR'" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                    <p x-show="type === 'THR'" class="text-[11px] text-gray-400 mt-1">Masa kerja dihitung dari tanggal bergabung s/d tanggal ini.</p>
                </div>
                <div x-show="type === 'BONUS'" x-cloak>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Pengali bonus (× gaji pokok)</label>
                    <input type="number" name="bonus_multiplier" value="{{ old('bonus_multiplier', '1') }}" min="0" max="100" step="0.01" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                    <p class="text-[11px] text-gray-400 mt-1">Isi 0 bila nominal bonus akan diisi manual per slip lewat penyesuaian.</p>
                </div>
                <p x-show="type === 'REGULAR'" class="text-xs text-gray-500">Slip semua karyawan aktif yang punya profil gaji aktif langsung dihitung dari absensi, izin, lembur & jadwal shift. Selama berstatus Draf, slip ikut diperbarui otomatis bila ada perubahan absensi.</p>
                <p x-show="type === 'THR'" x-cloak class="text-xs text-gray-500">THR keagamaan (Permenaker 6/2016): masa kerja ≥ 12 bulan mendapat 1× upah (gaji pokok + tunjangan tetap), 1–11 bulan prorata masa kerja/12, &lt; 1 bulan tidak mendapat THR. PPh 21 dihitung dengan TER bila profil memakai TER. Periode THR tidak mengunci absensi.</p>
                <p x-show="type === 'BONUS'" x-cloak class="text-xs text-gray-500">Bonus = pengali × gaji pokok (gaji harian: × upah harian × 25). Tanpa potongan absensi/BPJS/kasbon; PPh 21 dihitung bila profil memakai TER. Periode Bonus tidak mengunci absensi.</p>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="modal=false" class="px-4 py-2 rounded-lg text-sm border border-gray-300 text-gray-600">Batal</button>
                    <button type="submit" class="px-4 py-2 rounded-lg text-sm text-white" style="background:#1d4ed8">Buat & Hitung</button>
                </div>
            </form>
        </div>
    </div>
    @endif
</div>
@endsection
