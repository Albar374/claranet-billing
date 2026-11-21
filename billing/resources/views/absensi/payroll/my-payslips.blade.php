@extends($layout)

@section('title', 'Slip Gaji Saya')

@section('content')
@php
    $rp = fn ($v) => 'Rp ' . number_format((float) $v, 0, ',', '.');
    $badges = ['APPROVED' => 'bg-blue-100 text-blue-700', 'PAID' => 'bg-green-100 text-green-700'];
    $statuses = \App\Models\HrPayrollPeriod::STATUSES;
    $latest = $payslips->first();
@endphp
<div class="space-y-4 max-w-5xl">
@include('absen._nav')

    <div>
        <h1 class="text-xl sm:text-2xl font-bold text-gray-800">Slip Gaji Saya</h1>
        <p class="text-sm text-gray-500 mt-1">{{ $employee->full_name }} · {{ $employee->employee_code }}. Slip tampil setelah periode gaji disetujui HR.</p>
    </div>

    @if($latest)
    <a href="{{ route('absensi.my-payslips.show', $latest) }}" class="block rounded-2xl p-5 text-white shadow-sm" style="background:linear-gradient(135deg,#2563eb 0%,#1d4ed8 60%,#1e40af 100%)">
        <p class="text-sm text-blue-100">Gaji terakhir · {{ \App\Http\Controllers\PayrollController::periodTitle($latest->period) }}</p>
        <p class="text-3xl font-bold tabular-nums mt-1">{{ $rp($latest->net) }}</p>
        <p class="text-xs text-blue-100 mt-1">{{ $statuses[$latest->status] ?? $latest->status }}@if($latest->status === 'PAID' && $latest->period?->paid_at) · dibayar {{ \Illuminate\Support\Carbon::parse($latest->period->paid_at)->translatedFormat('d F Y') }}@endif</p>
    </a>
    @endif

    <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs text-gray-500 uppercase">
                    <tr>
                        <th class="px-4 py-3 text-left">Periode</th>
                        <th class="px-4 py-3 text-right">Hadir</th>
                        <th class="px-4 py-3 text-right">Bruto</th>
                        <th class="px-4 py-3 text-right">Potongan</th>
                        <th class="px-4 py-3 text-right">Gaji Bersih</th>
                        <th class="px-4 py-3 text-left">Status</th>
                        <th class="px-4 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($payslips as $s)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-3">
                            <a href="{{ route('absensi.my-payslips.show', $s) }}" class="font-medium text-gray-800 hover:text-blue-700">{{ \App\Http\Controllers\PayrollController::periodTitle($s->period) }}</a>
                            <p class="text-xs text-gray-400">{{ $s->slip_number }}</p>
                        </td>
                        <td class="px-4 py-3 text-right text-gray-700">@if(($s->period?->type ?? 'REGULAR') === 'REGULAR'){{ $s->present_days }}/{{ $s->scheduled_days }}@else — @endif</td>
                        <td class="px-4 py-3 text-right whitespace-nowrap text-gray-700">{{ $rp($s->gross) }}</td>
                        <td class="px-4 py-3 text-right whitespace-nowrap text-red-600">{{ $rp($s->total_deductions) }}</td>
                        <td class="px-4 py-3 text-right whitespace-nowrap font-semibold text-gray-800">{{ $rp($s->net) }}</td>
                        <td class="px-4 py-3"><span class="px-2 py-0.5 rounded-full text-[11px] font-semibold {{ $badges[$s->status] ?? 'bg-gray-100 text-gray-700' }}">{{ $statuses[$s->status] ?? $s->status }}</span></td>
                        <td class="px-4 py-3 text-right whitespace-nowrap">
                            <a href="{{ route('absensi.my-payslips.show', $s) }}" class="p-1.5 text-gray-400 hover:text-blue-600 rounded-lg hover:bg-blue-50" title="Detail"><i class="fas fa-eye text-xs"></i></a>
                            <a href="{{ route('absensi.my-payslips.show', [$s, 'pdf' => 1]) }}" target="_blank" class="p-1.5 text-gray-400 hover:text-red-600 rounded-lg hover:bg-red-50" title="PDF"><i class="fas fa-file-pdf text-xs"></i></a>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="7" class="px-4 py-10 text-center text-gray-400">Belum ada slip gaji yang diterbitkan.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Bukti potong PPh 21 tahunan (1721-A1) --}}
    @if(isset($a1Years) && $a1Years->isNotEmpty() && \Illuminate\Support\Facades\Route::has('absensi.my-payslips.a1'))
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5">
        <p class="font-semibold text-gray-800"><i class="fas fa-file-signature text-indigo-600"></i> Bukti Potong PPh 21 (1721-A1)</p>
        <p class="text-xs text-gray-500 mt-0.5">Rekap penghasilan & PPh 21 setahun dari slip yang sudah dibayar — untuk lapor SPT Tahunan.</p>
        <div class="flex flex-wrap gap-2 mt-3">
            @foreach($a1Years as $y)
            <a href="{{ route('absensi.my-payslips.a1', $y) }}" target="_blank" class="inline-flex items-center gap-2 px-3 py-2 rounded-lg text-sm border border-gray-300 text-gray-700 hover:bg-gray-50"><i class="fas fa-file-pdf text-red-600"></i> Tahun {{ $y }}</a>
            @endforeach
        </div>
    </div>
    @endif
</div>
@endsection
