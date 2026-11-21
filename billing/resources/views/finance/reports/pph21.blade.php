@extends('layouts.app')

@section('title', 'Laporan PPh 21')

@section('content')
@php
    $methodLabel = \App\Http\Controllers\SalaryProfileController::TAX_METHODS;
@endphp
<div class="max-w-7xl mx-auto space-y-6">

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Laporan PPh 21</h1>
            <p class="text-sm text-gray-500 mt-1">Rekap PPh 21 karyawan {{ $rangeLabel }}{{ $deptName ? ' · Departemen ' . $deptName : '' }} · {{ number_format($totals['employees']) }} karyawan · {{ number_format($totals['slips']) }} slip (gaji, THR & bonus)</p>
        </div>
        <div class="flex items-center gap-2 print:hidden">
            @if(\Illuminate\Support\Facades\Route::has('absensi.payroll.a1'))
            <a href="{{ route('absensi.payroll.a1', ['year' => substr($to, 0, 4)]) }}" class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg text-sm border border-gray-300 text-gray-700 hover:bg-gray-50"><i class="fas fa-file-signature"></i> Bukti Potong A1</a>
            @endif
            @include('finance.reports._export')
            <button onclick="window.print()" class="px-3 py-2 rounded-lg text-sm border border-gray-300 text-gray-600"><i class="fas fa-print"></i></button>
        </div>
    </div>

    @include('finance.reports._payroll-filter')

    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4"><p class="text-xs text-gray-500">Bruto Kena Pajak</p><p class="text-lg font-bold text-gray-800">{{ format_currency($totals['taxable']) }}</p></div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4"><p class="text-xs text-gray-500">PPh 21 Dipotong</p><p class="text-lg font-bold text-red-600">{{ format_currency($totals['withheld']) }}</p></div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4"><p class="text-xs text-gray-500">PPh Ditanggung Perusahaan</p><p class="text-lg font-bold text-indigo-700">{{ format_currency($totals['borne']) }}</p></div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4"><p class="text-xs text-gray-500">Total PPh 21 Disetor</p><p class="text-lg font-bold text-blue-700">{{ format_currency($totals['total']) }}</p></div>
    </div>
    <p class="text-xs text-gray-500 -mt-3"><i class="fas fa-circle-info text-blue-500"></i> PPh 21 disetor paling lambat tanggal 15 bulan berikutnya & dilaporkan lewat SPT Masa PPh 21/26 (e-Bupot). Total disetor = dipotong dari karyawan + ditanggung perusahaan.</p>

    {{-- Per masa pajak --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
        <div class="px-5 py-4 border-b border-gray-100"><h2 class="text-sm font-semibold text-gray-700">Rekap per Masa Pajak</h2></div>
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead>
                    <tr class="border-b border-gray-200 bg-gray-50">
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Masa</th>
                        <th class="px-4 py-2 text-right text-xs font-semibold text-gray-500 uppercase">Karyawan</th>
                        <th class="px-4 py-2 text-right text-xs font-semibold text-gray-500 uppercase">Bruto Kena Pajak</th>
                        <th class="px-4 py-2 text-right text-xs font-semibold text-gray-500 uppercase">PPh 21 Dipotong</th>
                        <th class="px-4 py-2 text-right text-xs font-semibold text-gray-500 uppercase">Ditanggung Perusahaan</th>
                        <th class="px-4 py-2 text-right text-xs font-semibold text-gray-500 uppercase">Total Setor</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @forelse($monthRows as $r)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-2 text-sm text-gray-700 font-medium whitespace-nowrap">{{ $r->label }}</td>
                        <td class="px-4 py-2 text-sm text-right text-gray-600">{{ number_format($r->employees) }}</td>
                        <td class="px-4 py-2 text-sm text-right text-gray-700 whitespace-nowrap">{{ format_currency($r->taxable) }}</td>
                        <td class="px-4 py-2 text-sm text-right text-red-600 whitespace-nowrap">{{ format_currency($r->withheld) }}</td>
                        <td class="px-4 py-2 text-sm text-right text-indigo-700 whitespace-nowrap">{{ format_currency($r->borne) }}</td>
                        <td class="px-4 py-2 text-sm text-right font-semibold text-gray-800 whitespace-nowrap">{{ format_currency($r->withheld + $r->borne) }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="6" class="px-4 py-8 text-center text-gray-400">Tidak ada slip gaji pada rentang ini.</td></tr>
                    @endforelse
                </tbody>
                @if($monthRows->isNotEmpty())
                <tfoot>
                    <tr class="border-t-2 border-gray-200 bg-gray-50 font-semibold text-sm">
                        <td class="px-4 py-2 text-gray-700">Total</td>
                        <td class="px-4 py-2 text-right text-gray-700">{{ number_format($totals['employees']) }}</td>
                        <td class="px-4 py-2 text-right text-gray-800 whitespace-nowrap">{{ format_currency($totals['taxable']) }}</td>
                        <td class="px-4 py-2 text-right text-red-600 whitespace-nowrap">{{ format_currency($totals['withheld']) }}</td>
                        <td class="px-4 py-2 text-right text-indigo-700 whitespace-nowrap">{{ format_currency($totals['borne']) }}</td>
                        <td class="px-4 py-2 text-right text-blue-700 whitespace-nowrap">{{ format_currency($totals['total']) }}</td>
                    </tr>
                </tfoot>
                @endif
            </table>
        </div>
    </div>

    {{-- Per karyawan --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
        <div class="px-5 py-4 border-b border-gray-100"><h2 class="text-sm font-semibold text-gray-700">Rekap per Karyawan <span class="text-gray-400 font-normal">({{ $rangeLabel }})</span></h2></div>
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead>
                    <tr class="border-b border-gray-200 bg-gray-50">
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Karyawan</th>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">NPWP / NIK</th>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">PTKP · Metode</th>
                        <th class="px-4 py-2 text-right text-xs font-semibold text-gray-500 uppercase">Slip</th>
                        <th class="px-4 py-2 text-right text-xs font-semibold text-gray-500 uppercase">Bruto Kena Pajak</th>
                        <th class="px-4 py-2 text-right text-xs font-semibold text-gray-500 uppercase">PPh Dipotong</th>
                        <th class="px-4 py-2 text-right text-xs font-semibold text-gray-500 uppercase">Ditanggung Prsh</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @forelse($empRows as $r)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-2 text-sm text-gray-700">{{ $r->name }} @if($r->code)<span class="text-[11px] font-mono text-gray-400">{{ $r->code }}</span>@endif<span class="block text-[11px] text-gray-400">{{ $r->department }}</span></td>
                        <td class="px-4 py-2 text-xs font-mono text-gray-600">{{ $r->npwp ?: ($r->nik ?: '—') }}</td>
                        <td class="px-4 py-2 text-xs text-gray-600">{{ $r->ptkp }} · {{ $methodLabel[$r->method] ?? $r->method }}</td>
                        <td class="px-4 py-2 text-sm text-right text-gray-600">{{ $r->slips }}</td>
                        <td class="px-4 py-2 text-sm text-right text-gray-700 whitespace-nowrap">{{ format_currency($r->taxable) }}</td>
                        <td class="px-4 py-2 text-sm text-right text-red-600 whitespace-nowrap">{{ format_currency($r->withheld) }}</td>
                        <td class="px-4 py-2 text-sm text-right text-indigo-700 whitespace-nowrap">{{ format_currency($r->borne) }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="7" class="px-4 py-8 text-center text-gray-400">Tidak ada data.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
