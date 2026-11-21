@extends('layouts.app')

@section('title', 'Bukti Potong 1721-A1 ' . $year)

@section('content')
@php
    $rp = fn ($v) => 'Rp ' . number_format((float) $v, 0, ',', '.');
    $monthLabel = fn ($p) => \App\Http\Controllers\PayrollController::periodLabel($p);
    $typeLabel = \App\Http\Controllers\PayrollController::TYPES;
@endphp
<div class="space-y-6">

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Bukti Potong PPh 21 (1721-A1) — {{ $year }}</h1>
            <p class="text-sm text-gray-500 mt-1">Rekap penghasilan & PPh 21 setahun per karyawan dari slip gaji yang sudah <b>dibayar</b> (gaji bulanan, THR & bonus). Bukti potong dapat diunduh sebagai PDF.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('absensi.payroll.index') }}" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl text-sm font-medium border border-gray-300 text-gray-700 bg-white hover:bg-gray-50">
                <i class="fas fa-file-invoice-dollar"></i> Penggajian
            </a>
        </div>
    </div>

    <form method="GET" class="bg-white rounded-xl border border-gray-100 shadow-sm p-4 grid grid-cols-2 md:grid-cols-4 gap-3 items-end">
        <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Tahun pajak</label>
            <select name="year" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                @foreach($years->merge([$year])->unique()->sortDesc() as $y)<option value="{{ $y }}" @selected((int) $y === (int) $year)>{{ $y }}</option>@endforeach
            </select>
        </div>
        <div class="col-span-2 md:col-span-2">
            <label class="block text-xs font-medium text-gray-600 mb-1">Karyawan</label>
            <select name="employee_id" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                <option value="">Semua karyawan</option>
                @foreach($employees as $e)<option value="{{ $e->id }}" @selected($employee && (int) $employee->id === (int) $e->id)>{{ $e->full_name }}{{ $e->employee_code ? ' (' . $e->employee_code . ')' : '' }}</option>@endforeach
            </select>
        </div>
        <div class="flex gap-2">
            <button class="flex-1 px-4 py-2 rounded-lg text-sm text-white" style="background:#1d4ed8"><i class="fas fa-filter"></i> Tampilkan</button>
            <a href="{{ route('absensi.payroll.a1') }}" class="px-3 py-2 rounded-lg text-sm border border-gray-300 text-gray-600"><i class="fas fa-rotate-left"></i></a>
        </div>
    </form>

    @if($employee && $summary)
    {{-- ── Detail satu karyawan ── --}}
    @php $emp = $summary['employee'] ?? []; @endphp
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5 flex flex-wrap items-start justify-between gap-4">
        <div class="space-y-1 text-sm">
            <p class="text-lg font-semibold text-gray-800">{{ $emp['name'] ?? $employee->full_name }} <span class="text-sm font-normal text-gray-400">{{ $emp['code'] ?? $employee->employee_code }}</span></p>
            <p class="text-gray-600">NIK: {{ $emp['nik'] ?? '—' }} · NPWP: {{ $emp['npwp'] ?? '—' }} · PTKP: <b>{{ $emp['ptkp'] ?? '—' }}</b></p>
            @if(empty($emp['nik']) && empty($emp['npwp']))<p class="text-xs text-amber-600"><i class="fas fa-triangle-exclamation"></i> NIK/NPWP belum diisi di data kepegawaian karyawan.</p>@endif
        </div>
        <div class="flex gap-2">
            <a href="{{ route('absensi.payroll.a1', ['year' => $year]) }}" class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-sm font-medium border border-gray-300 text-gray-700 bg-white hover:bg-gray-50"><i class="fas fa-arrow-left"></i> Semua</a>
            <a href="{{ route('absensi.payroll.a1', ['year' => $year, 'employee_id' => $employee->id, 'pdf' => 1]) }}" target="_blank" class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-sm font-medium text-white bg-red-600 hover:bg-red-700"><i class="fas fa-file-pdf"></i> PDF 1721-A1</a>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
            <div class="px-4 py-3 border-b border-gray-100 font-semibold text-gray-800">Rincian penghasilan & penghitungan PPh 21</div>
            <table class="w-full text-sm">
                <tbody class="divide-y divide-gray-100">
                    @foreach([
                        ['Gaji / pensiun / THT / JHT', 'gross_salary'],
                        ['Tunjangan PPh (ditanggung perusahaan)', 'tunjangan_pph'],
                        ['Premi asuransi dibayar pemberi kerja', 'premi_asuransi'],
                        ['Tantiem, bonus, gratifikasi, THR', 'bonus_thr'],
                        ['Jumlah penghasilan bruto', 'bruto', true],
                        ['Biaya jabatan', 'biaya_jabatan'],
                        ['Iuran pensiun / JHT / JP', 'iuran_pensiun'],
                        ['Penghasilan neto setahun', 'netto', true],
                        ['PTKP', 'ptkp'],
                        ['PKP setahun (dibulatkan ribuan)', 'pkp'],
                        ['PPh 21 terutang setahun', 'pph_terutang', true],
                        ['PPh 21 telah dipotong', 'pph_dipotong', true],
                    ] as $row)
                    <tr class="{{ !empty($row[2]) ? 'bg-gray-50 font-semibold' : '' }}">
                        <td class="px-4 py-2 text-gray-700">{{ $row[0] }}</td>
                        <td class="px-4 py-2 text-right whitespace-nowrap text-gray-800">{{ $rp($summary[$row[1]] ?? 0) }}</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
            @php $diff = (float) ($summary['pph_terutang'] ?? 0) - (float) ($summary['pph_dipotong'] ?? 0); @endphp
            <div class="px-4 py-3 text-sm {{ !empty($summary['status_lunas']) ? 'text-green-700 bg-green-50' : 'text-amber-700 bg-amber-50' }}">
                @if(!empty($summary['status_lunas']))
                <i class="fas fa-circle-check"></i> PPh 21 setahun sudah terpotong penuh{{ $diff < 0 ? ' (lebih potong ' . $rp(abs($diff)) . ')' : '' }}.
                @else
                <i class="fas fa-triangle-exclamation"></i> Kurang potong {{ $rp($diff) }} — biasanya dipotong di masa pajak terakhir (Desember / bulan terakhir bekerja).
                @endif
            </div>
        </div>

        <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
            <div class="px-4 py-3 border-b border-gray-100 font-semibold text-gray-800">Per masa pajak</div>
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs text-gray-500 uppercase">
                    <tr><th class="px-4 py-2 text-left">Masa</th><th class="px-4 py-2 text-right">Bruto kena pajak</th><th class="px-4 py-2 text-right">PPh 21</th></tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($summary['months'] ?? [] as $m)
                    <tr>
                        <td class="px-4 py-2 text-gray-700">{{ $monthLabel($m['period'] ?? '') }}@if(($m['type'] ?? 'REGULAR') !== 'REGULAR') <span class="text-[11px] text-emerald-700">({{ $typeLabel[$m['type']] ?? $m['type'] }})</span>@endif</td>
                        <td class="px-4 py-2 text-right whitespace-nowrap text-gray-700">{{ $rp($m['taxable_gross'] ?? 0) }}</td>
                        <td class="px-4 py-2 text-right whitespace-nowrap text-gray-800">{{ $rp($m['tax'] ?? 0) }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="3" class="px-4 py-6 text-center text-gray-400">Belum ada slip dibayar pada tahun {{ $year }}.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    @else
    {{-- ── Rekap semua karyawan ── --}}
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs text-gray-500 uppercase">
                    <tr>
                        <th class="px-4 py-3 text-left">Karyawan</th>
                        <th class="px-3 py-3 text-left">PTKP</th>
                        <th class="px-3 py-3 text-right">Masa</th>
                        <th class="px-4 py-3 text-right">Bruto</th>
                        <th class="px-4 py-3 text-right">Neto</th>
                        <th class="px-4 py-3 text-right">PKP</th>
                        <th class="px-4 py-3 text-right">PPh Terutang</th>
                        <th class="px-4 py-3 text-right">PPh Dipotong</th>
                        <th class="px-4 py-3 text-left">Status</th>
                        <th class="px-4 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($rows as $row)
                    @php $e = $row['employee']; $s = $row['summary']; @endphp
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-3">
                            <p class="font-medium text-gray-800">{{ $e->full_name }}</p>
                            <p class="text-xs text-gray-400">{{ $e->employee_code }}@if($e->department) · {{ $e->department->name }}@endif</p>
                        </td>
                        <td class="px-3 py-3 text-gray-600">{{ $s['employee']['ptkp'] ?? '—' }}</td>
                        <td class="px-3 py-3 text-right text-gray-600">{{ count($s['months'] ?? []) }}</td>
                        <td class="px-4 py-3 text-right whitespace-nowrap text-gray-700">{{ $rp($s['bruto'] ?? 0) }}</td>
                        <td class="px-4 py-3 text-right whitespace-nowrap text-gray-700">{{ $rp($s['netto'] ?? 0) }}</td>
                        <td class="px-4 py-3 text-right whitespace-nowrap text-gray-700">{{ $rp($s['pkp'] ?? 0) }}</td>
                        <td class="px-4 py-3 text-right whitespace-nowrap text-gray-800">{{ $rp($s['pph_terutang'] ?? 0) }}</td>
                        <td class="px-4 py-3 text-right whitespace-nowrap font-semibold text-gray-800">{{ $rp($s['pph_dipotong'] ?? 0) }}</td>
                        <td class="px-4 py-3 whitespace-nowrap">
                            @if(empty($s))
                            <span class="text-xs text-red-500">Gagal dihitung</span>
                            @elseif(!empty($s['status_lunas']))
                            <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-green-100 text-green-700">Lunas</span>
                            @else
                            <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-amber-100 text-amber-700">Kurang potong</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-right whitespace-nowrap">
                            <a href="{{ route('absensi.payroll.a1', ['year' => $year, 'employee_id' => $e->id]) }}" class="p-1.5 text-gray-400 hover:text-blue-600 rounded-lg hover:bg-blue-50" title="Detail"><i class="fas fa-eye text-xs"></i></a>
                            <a href="{{ route('absensi.payroll.a1', ['year' => $year, 'employee_id' => $e->id, 'pdf' => 1]) }}" target="_blank" class="p-1.5 text-gray-400 hover:text-red-600 rounded-lg hover:bg-red-50" title="PDF 1721-A1"><i class="fas fa-file-pdf text-xs"></i></a>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="10" class="px-4 py-10 text-center text-gray-400">Belum ada slip gaji dibayar pada tahun {{ $year }}.</td></tr>
                    @endforelse
                </tbody>
                @if($rows->isNotEmpty())
                <tfoot class="bg-gray-50 font-semibold text-gray-800">
                    <tr>
                        <td class="px-4 py-3" colspan="3">Total {{ $rows->count() }} karyawan</td>
                        <td class="px-4 py-3 text-right whitespace-nowrap">{{ $rp($rows->sum(fn ($r) => (float) ($r['summary']['bruto'] ?? 0))) }}</td>
                        <td class="px-4 py-3 text-right whitespace-nowrap">{{ $rp($rows->sum(fn ($r) => (float) ($r['summary']['netto'] ?? 0))) }}</td>
                        <td class="px-4 py-3 text-right whitespace-nowrap">{{ $rp($rows->sum(fn ($r) => (float) ($r['summary']['pkp'] ?? 0))) }}</td>
                        <td class="px-4 py-3 text-right whitespace-nowrap">{{ $rp($rows->sum(fn ($r) => (float) ($r['summary']['pph_terutang'] ?? 0))) }}</td>
                        <td class="px-4 py-3 text-right whitespace-nowrap">{{ $rp($rows->sum(fn ($r) => (float) ($r['summary']['pph_dipotong'] ?? 0))) }}</td>
                        <td colspan="2"></td>
                    </tr>
                </tfoot>
                @endif
            </table>
        </div>
    </div>
    @endif
</div>
@endsection
