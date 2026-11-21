@extends('layouts.app')

@section('title', 'Laporan Gaji')

@section('content')
@php
    $statuses  = \App\Models\HrPayrollPeriod::STATUSES;
    // Kelas literal (bukan interpolasi) agar terdeteksi Tailwind saat build.
    $badge     = ['DRAFT' => 'bg-gray-100 text-gray-600', 'APPROVED' => 'bg-amber-100 text-amber-700', 'PAID' => 'bg-green-100 text-green-700'];
    $hasHrShow = \Illuminate\Support\Facades\Route::has('absensi.payroll.show');
    $maxEarn   = max(1, (float) ($earnings->max('amount') ?? 0));
    $maxDed    = max(1, (float) ($deductions->max('amount') ?? 0));
@endphp
<div class="max-w-7xl mx-auto space-y-6">

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Laporan Gaji</h1>
            <p class="text-sm text-gray-500 mt-1">Rekap penggajian {{ $rangeLabel }}{{ $deptName ? ' · Departemen ' . $deptName : '' }} · {{ number_format($totals['employees']) }} karyawan · {{ number_format($totals['slips']) }} slip</p>
        </div>
        <div class="flex items-center gap-2 print:hidden">
            @include('finance.reports._export')
            <button onclick="window.print()" class="px-3 py-2 rounded-lg text-sm border border-gray-300 text-gray-600"><i class="fas fa-print"></i></button>
        </div>
    </div>

    {{-- Filter --}}
    <form method="GET" action="{{ url()->current() }}" class="flex flex-wrap items-center gap-2 print:hidden">
        <label class="text-sm text-gray-500">Periode</label>
        <input type="month" name="from" value="{{ $from }}" class="border border-gray-300 rounded-lg px-2 py-2 text-sm">
        <span class="text-gray-400 text-sm">s/d</span>
        <input type="month" name="to" value="{{ $to }}" class="border border-gray-300 rounded-lg px-2 py-2 text-sm">
        <select name="department_id" class="border border-gray-300 rounded-lg px-2 py-2 text-sm">
            <option value="">Semua Departemen</option>
            @foreach($departments as $dep)
            <option value="{{ $dep->id }}" @selected((int) $deptId === (int) $dep->id)>{{ $dep->name }}</option>
            @endforeach
        </select>
        <select name="status" class="border border-gray-300 rounded-lg px-2 py-2 text-sm">
            <option value="">Semua Status</option>
            @foreach($statuses as $k => $l)
            <option value="{{ $k }}" @selected($status === $k)>{{ $l }}</option>
            @endforeach
        </select>
        <button class="px-3 py-2 rounded-lg text-sm text-white" style="background:#1d4ed8"><i class="fas fa-filter"></i></button>
        @if(request()->hasAny(['from', 'to', 'department_id', 'status']))
        <a href="{{ url()->current() }}" class="px-3 py-2 rounded-lg text-sm border border-gray-300 text-gray-600">Reset</a>
        @endif
    </form>

    {{-- KPI --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4"><p class="text-xs text-gray-500">Total Bruto</p><p class="text-lg font-bold text-gray-800">{{ format_currency($totals['gross']) }}</p></div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4"><p class="text-xs text-gray-500">Total Potongan</p><p class="text-lg font-bold text-red-600">{{ format_currency($totals['deductions']) }}</p></div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4"><p class="text-xs text-gray-500">Total Neto</p><p class="text-lg font-bold text-blue-700">{{ format_currency($totals['net']) }}</p></div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4"><p class="text-xs text-gray-500">Rata-rata Neto / Slip</p><p class="text-lg font-bold text-gray-800">{{ format_currency($totals['slips'] > 0 ? $totals['net'] / $totals['slips'] : 0) }}</p></div>
    </div>

    {{-- Rekonsiliasi kas --}}
    <div class="bg-white rounded-xl border {{ $recon['synced'] ? 'border-green-200' : 'border-red-200' }} shadow-sm px-5 py-3 flex flex-wrap items-center gap-x-6 gap-y-2 text-sm">
        <span class="inline-flex items-center gap-2 font-semibold text-gray-700"><i class="fas fa-scale-balanced text-gray-400"></i> Rekonsiliasi Kas</span>
        <span class="text-gray-600">Neto periode Dibayar: <strong>{{ format_currency($recon['paid_net']) }}</strong></span>
        <span class="text-gray-600">
            Kas keluar bersih (GAJI-/THR-/BONUS-, termasuk reimburse &amp; pelunasan kasbon): <strong>{{ format_currency($recon['trx_total']) }}</strong> ({{ $recon['trx_count'] }})
            @if($recon['trx_count'] > 0)
            <a href="{{ route('finance.transactions.index', ['search' => 'GAJI-']) }}" class="ml-1 text-xs text-blue-600 hover:underline print:hidden">lihat</a>
            @endif
        </span>
        @if($recon['synced'])
        <span class="ml-auto px-2 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-700">Tersinkron &#10003;</span>
        @else
        <span class="ml-auto px-2 py-0.5 rounded-full text-xs font-medium bg-red-100 text-red-700">Selisih {{ format_currency($recon['diff']) }}</span>
        @endif
        @if(!empty($recon['mismatch']))
        <span class="w-full text-[11px] text-red-600"><i class="fas fa-triangle-exclamation"></i> Tidak cocok: {{ implode(', ', $recon['mismatch']) }}</span>
        @endif
        @if($deptName || $status)
        <span class="w-full text-[11px] text-gray-400">Rekonsiliasi selalu dihitung untuk seluruh departemen &amp; semua periode Dibayar dalam rentang (filter departemen/status tidak berlaku).</span>
        @endif
    </div>

    {{-- Per periode --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
        <div class="px-5 py-4 border-b border-gray-100"><h2 class="text-sm font-semibold text-gray-700">Rekap per Periode</h2></div>
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead>
                    <tr class="border-b border-gray-200 bg-gray-50">
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Periode</th>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Status</th>
                        <th class="px-4 py-2 text-right text-xs font-semibold text-gray-500 uppercase">Karyawan</th>
                        <th class="px-4 py-2 text-right text-xs font-semibold text-gray-500 uppercase">Bruto</th>
                        <th class="px-4 py-2 text-right text-xs font-semibold text-gray-500 uppercase">Potongan</th>
                        <th class="px-4 py-2 text-right text-xs font-semibold text-gray-500 uppercase">Neto</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @forelse($periodRows as $r)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-2 text-sm text-gray-700 font-medium whitespace-nowrap">
                            @if($hasHrShow)
                            <a href="{{ route('absensi.payroll.show', $r->period) }}" class="hover:text-blue-600">{{ $r->label }}</a>
                            @else
                            {{ $r->label }}
                            @endif
                        </td>
                        <td class="px-4 py-2"><span class="px-2 py-0.5 rounded-full text-xs font-medium {{ $badge[$r->period->status] ?? 'bg-gray-100 text-gray-500' }}">{{ $statuses[$r->period->status] ?? $r->period->status }}</span></td>
                        <td class="px-4 py-2 text-sm text-right text-gray-600">{{ number_format($r->employees) }}</td>
                        <td class="px-4 py-2 text-sm text-right text-gray-700 whitespace-nowrap">{{ format_currency($r->gross) }}</td>
                        <td class="px-4 py-2 text-sm text-right text-red-600 whitespace-nowrap">{{ format_currency($r->deductions) }}</td>
                        <td class="px-4 py-2 text-sm text-right font-semibold text-gray-800 whitespace-nowrap">{{ format_currency($r->net) }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="6" class="px-4 py-8 text-center text-gray-400">Tidak ada periode gaji pada rentang ini.</td></tr>
                    @endforelse
                </tbody>
                @if($periodRows->isNotEmpty())
                <tfoot>
                    <tr class="border-t-2 border-gray-200 bg-gray-50 font-semibold text-sm">
                        <td class="px-4 py-2 text-gray-700" colspan="2">Total</td>
                        <td class="px-4 py-2 text-right text-gray-700">{{ number_format($totals['slips']) }}</td>
                        <td class="px-4 py-2 text-right text-gray-800 whitespace-nowrap">{{ format_currency($totals['gross']) }}</td>
                        <td class="px-4 py-2 text-right text-red-600 whitespace-nowrap">{{ format_currency($totals['deductions']) }}</td>
                        <td class="px-4 py-2 text-right text-blue-700 whitespace-nowrap">{{ format_currency($totals['net']) }}</td>
                    </tr>
                </tfoot>
                @endif
            </table>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        {{-- Per departemen --}}
        <div class="lg:col-span-1 bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
            <div class="px-5 py-4 border-b border-gray-100"><h2 class="text-sm font-semibold text-gray-700">Per Departemen</h2></div>
            <table class="w-full">
                <thead>
                    <tr class="border-b border-gray-200 bg-gray-50">
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Departemen</th>
                        <th class="px-4 py-2 text-right text-xs font-semibold text-gray-500 uppercase">Kary.</th>
                        <th class="px-4 py-2 text-right text-xs font-semibold text-gray-500 uppercase">Neto</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @forelse($deptRows as $r)
                    <tr>
                        <td class="px-4 py-2 text-sm text-gray-700">
                            {{ $r->name }}
                            <span class="block text-[11px] text-gray-400">Bruto {{ format_currency($r->gross) }} · Pot. {{ format_currency($r->deductions) }}</span>
                        </td>
                        <td class="px-4 py-2 text-sm text-right text-gray-600">{{ number_format($r->employees) }}</td>
                        <td class="px-4 py-2 text-sm text-right font-semibold text-gray-800 whitespace-nowrap">{{ format_currency($r->net) }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="3" class="px-4 py-6 text-center text-gray-400 text-sm">Tidak ada data.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{-- Komponen pendapatan --}}
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5">
            <h2 class="text-sm font-semibold text-gray-700 mb-4">Komponen Pendapatan</h2>
            <div class="space-y-3">
                @forelse($earnings as $c)
                <div>
                    <div class="flex items-center justify-between text-sm">
                        <span class="text-gray-700">{{ $c->label }} <span class="text-[11px] text-gray-400">({{ $c->count }} slip)</span></span>
                        <span class="font-semibold text-gray-800 whitespace-nowrap">{{ format_currency($c->amount) }}</span>
                    </div>
                    <div class="h-1.5 bg-gray-100 rounded mt-1"><div class="h-1.5 rounded bg-green-400" style="width: {{ max(2, $c->amount / $maxEarn * 100) }}%"></div></div>
                </div>
                @empty
                <p class="text-sm text-gray-400">Tidak ada data.</p>
                @endforelse
            </div>
        </div>

        {{-- Komponen potongan --}}
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5">
            <h2 class="text-sm font-semibold text-gray-700 mb-4">Komponen Potongan</h2>
            <div class="space-y-3">
                @forelse($deductions as $c)
                <div>
                    <div class="flex items-center justify-between text-sm">
                        <span class="text-gray-700">{{ $c->label }} <span class="text-[11px] text-gray-400">({{ $c->count }} slip)</span></span>
                        <span class="font-semibold text-red-600 whitespace-nowrap">{{ format_currency($c->amount) }}</span>
                    </div>
                    <div class="h-1.5 bg-gray-100 rounded mt-1"><div class="h-1.5 rounded bg-red-400" style="width: {{ max(2, $c->amount / $maxDed * 100) }}%"></div></div>
                </div>
                @empty
                <p class="text-sm text-gray-400">Tidak ada data.</p>
                @endforelse
            </div>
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
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Departemen</th>
                        <th class="px-4 py-2 text-right text-xs font-semibold text-gray-500 uppercase">Slip</th>
                        <th class="px-4 py-2 text-right text-xs font-semibold text-gray-500 uppercase">Bruto</th>
                        <th class="px-4 py-2 text-right text-xs font-semibold text-gray-500 uppercase">Potongan</th>
                        <th class="px-4 py-2 text-right text-xs font-semibold text-gray-500 uppercase">Neto</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @forelse($empRows as $r)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-2 text-sm text-gray-700">{{ $r->name }} @if($r->code)<span class="text-[11px] font-mono text-gray-400">{{ $r->code }}</span>@endif</td>
                        <td class="px-4 py-2 text-sm text-gray-500">{{ $r->department }}</td>
                        <td class="px-4 py-2 text-sm text-right text-gray-600">{{ $r->slips }}</td>
                        <td class="px-4 py-2 text-sm text-right text-gray-700 whitespace-nowrap">{{ format_currency($r->gross) }}</td>
                        <td class="px-4 py-2 text-sm text-right text-red-600 whitespace-nowrap">{{ format_currency($r->deductions) }}</td>
                        <td class="px-4 py-2 text-sm text-right font-semibold text-gray-800 whitespace-nowrap">{{ format_currency($r->net) }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="6" class="px-4 py-8 text-center text-gray-400">Tidak ada slip gaji.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <p class="text-xs text-gray-400">Catatan: angka dihitung dari slip gaji (bruto = pendapatan + penyesuaian tambahan; potongan termasuk penyesuaian potongan). Periode Draf masih bisa berubah sampai disetujui HR. Departemen mengikuti data karyawan saat ini.</p>
</div>
@endsection
