@extends('layouts.app')

@section('title', 'Laporan BPJS')

@section('content')
<div class="max-w-7xl mx-auto space-y-6">

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Laporan BPJS</h1>
            <p class="text-sm text-gray-500 mt-1">Iuran BPJS Kesehatan & Ketenagakerjaan {{ $rangeLabel }}{{ $deptName ? ' · Departemen ' . $deptName : '' }} · {{ number_format($totals['employees']) }} peserta</p>
        </div>
        <div class="flex items-center gap-2 print:hidden">
            @include('finance.reports._export')
            <button onclick="window.print()" class="px-3 py-2 rounded-lg text-sm border border-gray-300 text-gray-600"><i class="fas fa-print"></i></button>
        </div>
    </div>

    @include('finance.reports._payroll-filter')

    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4"><p class="text-xs text-gray-500">Iuran Karyawan (dipotong gaji)</p><p class="text-lg font-bold text-red-600">{{ format_currency($totals['employee']) }}</p></div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4"><p class="text-xs text-gray-500">Iuran Perusahaan</p><p class="text-lg font-bold text-indigo-700">{{ format_currency($totals['employer']) }}</p></div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4"><p class="text-xs text-gray-500">Total Iuran Disetor</p><p class="text-lg font-bold text-blue-700">{{ format_currency($totals['total']) }}</p></div>
    </div>
    <p class="text-xs text-gray-500 -mt-3"><i class="fas fa-circle-info text-blue-500"></i> Iuran BPJS disetor paling lambat tanggal 10 bulan berikutnya. Iuran karyawan sudah dipotong dari slip; iuran perusahaan adalah biaya perusahaan di luar gaji bersih.</p>

    {{-- Per program --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
        <div class="px-5 py-4 border-b border-gray-100"><h2 class="text-sm font-semibold text-gray-700">Rekap per Program</h2></div>
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead>
                    <tr class="border-b border-gray-200 bg-gray-50">
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Program</th>
                        <th class="px-4 py-2 text-right text-xs font-semibold text-gray-500 uppercase">Peserta</th>
                        <th class="px-4 py-2 text-right text-xs font-semibold text-gray-500 uppercase">Iuran Karyawan</th>
                        <th class="px-4 py-2 text-right text-xs font-semibold text-gray-500 uppercase">Iuran Perusahaan</th>
                        <th class="px-4 py-2 text-right text-xs font-semibold text-gray-500 uppercase">Total</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @foreach($programRows as $r)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-2 text-sm text-gray-700 font-medium">{{ $r->label }}</td>
                        <td class="px-4 py-2 text-sm text-right text-gray-600">{{ number_format($r->employees) }}</td>
                        <td class="px-4 py-2 text-sm text-right text-red-600 whitespace-nowrap">{{ format_currency($r->employee) }}</td>
                        <td class="px-4 py-2 text-sm text-right text-indigo-700 whitespace-nowrap">{{ format_currency($r->employer) }}</td>
                        <td class="px-4 py-2 text-sm text-right font-semibold text-gray-800 whitespace-nowrap">{{ format_currency($r->total) }}</td>
                    </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr class="border-t-2 border-gray-200 bg-gray-50 font-semibold text-sm">
                        <td class="px-4 py-2 text-gray-700">Total</td>
                        <td class="px-4 py-2 text-right text-gray-700">{{ number_format($totals['employees']) }}</td>
                        <td class="px-4 py-2 text-right text-red-600 whitespace-nowrap">{{ format_currency($totals['employee']) }}</td>
                        <td class="px-4 py-2 text-right text-indigo-700 whitespace-nowrap">{{ format_currency($totals['employer']) }}</td>
                        <td class="px-4 py-2 text-right text-blue-700 whitespace-nowrap">{{ format_currency($totals['total']) }}</td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>

    {{-- Per bulan --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
        <div class="px-5 py-4 border-b border-gray-100"><h2 class="text-sm font-semibold text-gray-700">Rekap per Bulan</h2></div>
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead>
                    <tr class="border-b border-gray-200 bg-gray-50">
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Bulan</th>
                        <th class="px-4 py-2 text-right text-xs font-semibold text-gray-500 uppercase">Peserta</th>
                        <th class="px-4 py-2 text-right text-xs font-semibold text-gray-500 uppercase">Iuran Karyawan</th>
                        <th class="px-4 py-2 text-right text-xs font-semibold text-gray-500 uppercase">Iuran Perusahaan</th>
                        <th class="px-4 py-2 text-right text-xs font-semibold text-gray-500 uppercase">Total</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @forelse($monthRows as $r)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-2 text-sm text-gray-700 font-medium whitespace-nowrap">{{ $r->label }}</td>
                        <td class="px-4 py-2 text-sm text-right text-gray-600">{{ number_format($r->employees) }}</td>
                        <td class="px-4 py-2 text-sm text-right text-red-600 whitespace-nowrap">{{ format_currency($r->employee) }}</td>
                        <td class="px-4 py-2 text-sm text-right text-indigo-700 whitespace-nowrap">{{ format_currency($r->employer) }}</td>
                        <td class="px-4 py-2 text-sm text-right font-semibold text-gray-800 whitespace-nowrap">{{ format_currency($r->total) }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="5" class="px-4 py-8 text-center text-gray-400">Tidak ada iuran BPJS pada rentang ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Per karyawan --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
        <div class="px-5 py-4 border-b border-gray-100"><h2 class="text-sm font-semibold text-gray-700">Rekap per Karyawan <span class="text-gray-400 font-normal">(karyawan + perusahaan per program)</span></h2></div>
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead>
                    <tr class="border-b border-gray-200 bg-gray-50">
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Karyawan</th>
                        @foreach($programs as $label)
                        <th class="px-3 py-2 text-right text-xs font-semibold text-gray-500 uppercase whitespace-nowrap">{{ \Illuminate\Support\Str::before($label, ' (') }}</th>
                        @endforeach
                        <th class="px-3 py-2 text-right text-xs font-semibold text-gray-500 uppercase">Karyawan</th>
                        <th class="px-3 py-2 text-right text-xs font-semibold text-gray-500 uppercase">Perusahaan</th>
                        <th class="px-4 py-2 text-right text-xs font-semibold text-gray-500 uppercase">Total</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @forelse($empRows as $r)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-2 text-sm text-gray-700">{{ $r->name }} @if($r->code)<span class="text-[11px] font-mono text-gray-400">{{ $r->code }}</span>@endif<span class="block text-[11px] text-gray-400">{{ $r->department }}</span></td>
                        @foreach($programs as $key => $label)
                        <td class="px-3 py-2 text-sm text-right text-gray-700 whitespace-nowrap">{{ format_currency($r->programs[$key] ?? 0) }}</td>
                        @endforeach
                        <td class="px-3 py-2 text-sm text-right text-red-600 whitespace-nowrap">{{ format_currency($r->employee) }}</td>
                        <td class="px-3 py-2 text-sm text-right text-indigo-700 whitespace-nowrap">{{ format_currency($r->employer) }}</td>
                        <td class="px-4 py-2 text-sm text-right font-semibold text-gray-800 whitespace-nowrap">{{ format_currency($r->total) }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="{{ $programs->count() + 4 }}" class="px-4 py-8 text-center text-gray-400">Tidak ada data.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
