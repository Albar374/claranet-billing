@extends($layout)

@section('title', 'Kasbon ' . $loan->loan_number)

@section('content')
@php
    $rp = fn ($v) => 'Rp ' . number_format((float) $v, 0, ',', '.');
    $principal = (float) $loan->principal;
    $paidPct = $principal > 0 ? min(100, round(((float) $loan->paid_amount / $principal) * 100)) : 0;
    $showProgress = in_array($loan->status, ['ACTIVE', 'PAID_OFF'], true);
@endphp
<div class="space-y-4 max-w-5xl" x-data="{ approveOpen: false, rejectOpen: false, amount: {{ (float) $loan->amount }}, installments: {{ (int) $loan->installments }} }">
@if($self)
    @include('absen._nav')
@else
    @if(session('success'))<div class="p-4 bg-green-50 border border-green-200 rounded-xl text-green-700 text-sm">&#10004; {{ session('success') }}</div>@endif
    @if(session('error'))<div class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-700 text-sm">&#9888; {{ session('error') }}</div>@endif
    @if($errors->any())<div class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-700 text-sm">&#9888; {{ $errors->first() }}</div>@endif
@endif

    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <a href="{{ $self ? route('absensi.my-loans') : route('absensi.loans.index') }}" class="text-sm text-blue-600 hover:underline"><i class="fas fa-arrow-left text-xs"></i> {{ $self ? 'Kasbon Saya' : 'Daftar Kasbon' }}</a>
            <h1 class="text-xl sm:text-2xl font-bold text-gray-800 mt-1">Kasbon {{ $loan->loan_number }}</h1>
            <p class="text-sm text-gray-500 mt-1">{{ $loan->employee?->full_name }}@if($loan->employee?->employee_code) · {{ $loan->employee->employee_code }}@endif @if($loan->employee?->department) · {{ $loan->employee->department->name }}@endif</p>
        </div>
        <span class="px-3 py-1 rounded-full text-xs font-semibold {{ $loan->status_badge }}">{{ $loan->status_label }}</span>
    </div>

    @if($showProgress)
    <div class="rounded-2xl p-5 text-white shadow-sm" style="background:linear-gradient(135deg,#2563eb 0%,#1d4ed8 60%,#1e40af 100%)">
        <p class="text-sm text-blue-100">Sisa kasbon</p>
        <p class="text-3xl font-bold tabular-nums mt-1">{{ $rp($loan->remaining) }}</p>
        <div class="mt-3 h-2 rounded-full bg-blue-900/40 overflow-hidden"><div class="h-2 bg-white rounded-full" style="width: {{ $paidPct }}%"></div></div>
        <p class="text-xs text-blue-100 mt-2">Terbayar {{ $rp($loan->paid_amount) }} dari {{ $rp($principal) }} ({{ $paidPct }}%)</p>
    </div>
    @endif

    <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5 grid grid-cols-1 sm:grid-cols-2 gap-x-8 gap-y-3 text-sm">
        <div class="flex justify-between gap-3"><span class="text-gray-500">Nominal diajukan</span><span class="font-medium text-gray-800">{{ $rp($loan->amount) }}</span></div>
        <div class="flex justify-between gap-3"><span class="text-gray-500">Nominal disetujui</span><span class="font-medium text-gray-800">{{ $loan->approved_amount !== null ? $rp($loan->approved_amount) : '—' }}</span></div>
        <div class="flex justify-between gap-3"><span class="text-gray-500">Cicilan</span><span class="font-medium text-gray-800">{{ $loan->installments }}× {{ $rp($loan->installment_amount) }}</span></div>
        <div class="flex justify-between gap-3"><span class="text-gray-500">Mulai potong gaji</span><span class="font-medium text-gray-800">{{ $loan->start_period_label ?? 'Bulan setelah pencairan' }}</span></div>
        <div class="flex justify-between gap-3"><span class="text-gray-500">Diajukan</span><span class="text-gray-800">{{ $loan->created_at->translatedFormat('d M Y H:i') }}</span></div>
        <div class="flex justify-between gap-3"><span class="text-gray-500">Disetujui HR</span><span class="text-gray-800">{{ $loan->approved_at ? $loan->approved_at->translatedFormat('d M Y H:i') . ($loan->approver && !$self ? ' · ' . $loan->approver->name : '') : '—' }}</span></div>
        <div class="flex justify-between gap-3"><span class="text-gray-500">Dicairkan</span><span class="text-gray-800">{{ $loan->disbursed_at ? $loan->disbursed_at->translatedFormat('d M Y') . (!$self && $loan->financeAccount ? ' · ' . $loan->financeAccount->name : '') : '—' }}</span></div>
        <div class="flex justify-between gap-3"><span class="text-gray-500">Status</span><span class="text-gray-800">{{ $loan->status_label }}</span></div>
        <div class="sm:col-span-2 pt-2 border-t border-gray-100">
            <p class="text-gray-500">Keperluan</p>
            <p class="text-gray-800 mt-0.5">{{ $loan->purpose }}</p>
        </div>
        @if($loan->status === 'REJECTED' && $loan->rejected_reason)
        <div class="sm:col-span-2 text-red-600"><i class="fas fa-circle-xmark mr-1"></i> Alasan ditolak: {{ $loan->rejected_reason }}</div>
        @endif
    </div>

    {{-- Aksi --}}
    @if($self && in_array($loan->status, ['PENDING', 'APPROVED'], true))
    <form method="POST" action="{{ route('absensi.my-loans.cancel', $loan) }}" onsubmit="return confirm('Batalkan pengajuan kasbon ini?')">
        @csrf
        <button class="px-4 py-2 rounded-lg text-sm border border-red-300 text-red-600 hover:bg-red-50"><i class="fas fa-xmark"></i> Batalkan pengajuan</button>
    </form>
    @elseif(!$self && $canEdit && in_array($loan->status, ['PENDING', 'APPROVED'], true))
    <div class="flex flex-wrap gap-2">
        @if($loan->status === 'PENDING')
        <button type="button" @click="approveOpen = true" class="px-4 py-2 rounded-lg text-sm text-white bg-green-600 hover:bg-green-700"><i class="fas fa-check"></i> Setujui</button>
        @endif
        <button type="button" @click="rejectOpen = true" class="px-4 py-2 rounded-lg text-sm text-white bg-red-600 hover:bg-red-700"><i class="fas fa-xmark"></i> Tolak</button>
    </div>
    @endif

    {{-- Riwayat cicilan --}}
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
        <div class="px-4 py-3 border-b border-gray-100"><h2 class="font-semibold text-gray-800">Riwayat Cicilan</h2></div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs text-gray-500 uppercase">
                    <tr>
                        <th class="px-4 py-3 text-left">Tanggal</th>
                        <th class="px-4 py-3 text-left">Sumber</th>
                        <th class="px-4 py-3 text-left">Keterangan</th>
                        <th class="px-4 py-3 text-right">Nominal</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($loan->repayments->sortBy('paid_date') as $r)
                    <tr>
                        <td class="px-4 py-3 text-gray-700 whitespace-nowrap">{{ $r->paid_date?->translatedFormat('d M Y') }}</td>
                        <td class="px-4 py-3"><span class="px-2 py-0.5 rounded-full text-[11px] font-semibold {{ $r->source === 'PAYROLL' ? 'bg-indigo-100 text-indigo-700' : 'bg-green-100 text-green-700' }}">{{ $r->source_label }}</span></td>
                        <td class="px-4 py-3 text-gray-600">
                            @if($r->source === 'PAYROLL' && $r->period_label)Gaji {{ $r->period_label }}@if($r->payslip) · {{ $r->payslip->slip_number }}@endif @endif
                            @if($r->notes){{ $r->notes }}@endif
                            @if(!$self && $r->creator)<span class="text-xs text-gray-400"> · {{ $r->creator->name }}</span>@endif
                        </td>
                        <td class="px-4 py-3 text-right whitespace-nowrap font-medium text-gray-800">{{ $rp($r->amount) }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="4" class="px-4 py-8 text-center text-gray-400">Belum ada cicilan.@if($loan->status === 'ACTIVE') Cicilan dipotong otomatis saat gaji periode {{ $loan->start_period_label }} dst. dibayar.@endif</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @if(!$self && $other->isNotEmpty())
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
        <div class="px-4 py-3 border-b border-gray-100"><h2 class="font-semibold text-gray-800">Kasbon lain karyawan ini</h2></div>
        <div class="divide-y divide-gray-100">
            @foreach($other as $o)
            <a href="{{ route('absensi.loans.show', $o) }}" class="flex items-center justify-between gap-3 px-4 py-3 text-sm hover:bg-gray-50">
                <span><span class="font-medium text-gray-800">{{ $o->loan_number }}</span> <span class="text-xs text-gray-400">· {{ $o->created_at->format('d/m/Y') }}</span></span>
                <span class="flex items-center gap-3"><span class="text-gray-700">{{ $rp($o->principal) }}</span><span class="px-2 py-0.5 rounded-full text-[11px] font-semibold {{ $o->status_badge }}">{{ $o->status_label }}</span></span>
            </a>
            @endforeach
        </div>
    </div>
    @endif

    @if(!$self && $canEdit)
    {{-- Modal setujui --}}
    <div x-show="approveOpen" x-cloak class="fixed inset-0 z-[9999] flex items-center justify-center p-4" style="background:rgba(0,0,0,.4)" @click.self="approveOpen=false">
        <div class="bg-white rounded-2xl shadow-xl w-full max-w-md">
            <form action="{{ route('absensi.loans.approve.update', $loan) }}" method="POST" class="p-6 space-y-4">
                @csrf
                <h3 class="text-lg font-bold text-gray-800">Setujui {{ $loan->loan_number }}</h3>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Nominal disetujui (Rp) *</label>
                        <input type="number" name="approved_amount" min="1" step="1" required x-model.number="amount" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Jumlah cicilan (bulan) *</label>
                        <input type="number" name="installments" min="1" max="{{ \App\Services\HrLoanService::MAX_INSTALLMENTS }}" step="1" required x-model.number="installments" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                    </div>
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Mulai dipotong dari gaji periode</label>
                    <input type="month" name="start_period" value="{{ now()->startOfMonth()->addMonthNoOverflow()->format('Y-m') }}" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                    <p class="text-[11px] text-gray-400 mt-1">Kosongkan = bulan setelah pencairan.</p>
                </div>
                <div class="p-3 rounded-xl bg-blue-50 text-sm text-blue-800">
                    Cicilan per bulan: <b x-text="'Rp ' + Math.ceil(Math.round(Number(amount || 0)) / Math.max(1, parseInt(installments || 1))).toLocaleString('id-ID')"></b>
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="approveOpen=false" class="px-4 py-2 rounded-lg text-sm border border-gray-300 text-gray-600">Batal</button>
                    <button type="submit" class="px-4 py-2 rounded-lg text-sm text-white bg-green-600 hover:bg-green-700">Setujui</button>
                </div>
            </form>
        </div>
    </div>

    {{-- Modal tolak --}}
    <div x-show="rejectOpen" x-cloak class="fixed inset-0 z-[9999] flex items-center justify-center p-4" style="background:rgba(0,0,0,.4)" @click.self="rejectOpen=false">
        <div class="bg-white rounded-2xl shadow-xl w-full max-w-md">
            <form action="{{ route('absensi.loans.reject.update', $loan) }}" method="POST" class="p-6 space-y-4">
                @csrf
                <h3 class="text-lg font-bold text-gray-800">Tolak {{ $loan->loan_number }}</h3>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Alasan penolakan *</label>
                    <textarea name="reason" rows="3" required maxlength="255" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm"></textarea>
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="rejectOpen=false" class="px-4 py-2 rounded-lg text-sm border border-gray-300 text-gray-600">Batal</button>
                    <button type="submit" class="px-4 py-2 rounded-lg text-sm text-white bg-red-600 hover:bg-red-700">Tolak</button>
                </div>
            </form>
        </div>
    </div>
    @endif
</div>
@endsection
