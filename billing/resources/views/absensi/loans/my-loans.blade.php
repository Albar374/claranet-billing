@extends($layout)

@section('title', 'Kasbon Saya')

@section('content')
@php
    $rp = fn ($v) => 'Rp ' . number_format((float) $v, 0, ',', '.');
    $maxInst = $limits['max_installments'];
@endphp
<div class="space-y-4 max-w-5xl" x-data="{ open: {{ $errors->any() ? 'true' : 'false' }}, amount: {{ (float) old('amount', 0) }}, installments: {{ (int) old('installments', min(3, $maxInst)) }} }">
@include('absen._nav')

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-xl sm:text-2xl font-bold text-gray-800">Kasbon Saya</h1>
            <p class="text-sm text-gray-500 mt-1">Ajukan kasbon (pinjaman) — setelah disetujui HR & dicairkan Finance, cicilan dipotong otomatis dari gaji bulanan.</p>
        </div>
        @if($canApply)
        <button @click="open = true" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl text-sm font-medium text-white" style="background:#1d4ed8">
            <i class="fas fa-plus"></i> Ajukan Kasbon
        </button>
        @endif
    </div>

    <div class="rounded-2xl p-5 text-white shadow-sm" style="background:linear-gradient(135deg,#2563eb 0%,#1d4ed8 60%,#1e40af 100%)">
        <p class="text-sm text-blue-100">Sisa kasbon berjalan</p>
        <p class="text-3xl font-bold tabular-nums mt-1">{{ $rp($outstanding) }}</p>
        <p class="text-xs text-blue-100 mt-1">
            @if($canApply)
                Anda bisa mengajukan kasbon{{ $limits['max_amount'] > 0 ? ' maksimal ' . $rp($limits['max_amount']) : '' }} dengan cicilan hingga {{ $maxInst }} bulan.
            @else
                Masih ada kasbon yang berjalan / menunggu persetujuan — pengajuan baru bisa setelah lunas atau dibatalkan.
            @endif
        </p>
    </div>

    <div class="space-y-3">
        @forelse($loans as $l)
        <a href="{{ route('absensi.my-loans.show', $l) }}" class="block bg-white rounded-xl border border-gray-100 shadow-sm p-4 hover:border-blue-300">
            <div class="flex flex-wrap items-start justify-between gap-2">
                <div>
                    <p class="font-semibold text-gray-800">{{ $rp($l->principal) }} <span class="text-xs font-normal text-gray-400">· {{ $l->installments }}× {{ $rp($l->installment_amount) }}</span></p>
                    <p class="text-xs text-gray-500 mt-0.5">{{ $l->loan_number }} · diajukan {{ $l->created_at->translatedFormat('d M Y') }}</p>
                </div>
                <span class="px-2.5 py-1 rounded-full text-xs font-semibold {{ $l->status_badge }}">{{ $l->status_label }}</span>
            </div>
            <p class="text-sm text-gray-600 mt-2 line-clamp-2">{{ $l->purpose }}</p>
            @if(in_array($l->status, ['ACTIVE', 'PAID_OFF'], true))
            @php $pct = $l->principal > 0 ? min(100, round(($l->paid_amount / $l->principal) * 100)) : 0; @endphp
            <div class="mt-3 h-1.5 rounded-full bg-gray-100 overflow-hidden"><div class="h-1.5 rounded-full bg-blue-600" style="width: {{ $pct }}%"></div></div>
            <p class="text-xs text-gray-500 mt-1">Sisa {{ $rp($l->remaining) }} · terbayar {{ $rp($l->paid_amount) }}@if($l->status === 'ACTIVE' && $l->start_period) · potong gaji mulai {{ $l->start_period_label }}@endif</p>
            @elseif($l->status === 'REJECTED' && $l->rejected_reason)
            <p class="text-xs text-red-600 mt-2"><i class="fas fa-circle-xmark mr-1"></i> Alasan ditolak: {{ $l->rejected_reason }}</p>
            @endif
        </a>
        @empty
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-10 text-center text-sm text-gray-400">Belum ada pengajuan kasbon.</div>
        @endforelse
    </div>

    {{-- Modal pengajuan --}}
    @if($canApply)
    <div x-show="open" x-cloak class="fixed inset-0 z-[9999] flex items-end sm:items-center justify-center p-0 sm:p-4" style="background:rgba(0,0,0,.4)" @click.self="open=false">
        <div class="bg-white rounded-t-2xl sm:rounded-2xl shadow-xl w-full max-w-lg max-h-[92vh] overflow-y-auto">
            <form method="POST" action="{{ route('absensi.my-loans.store') }}" class="p-6 space-y-4">
                @csrf
                <h3 class="text-lg font-bold text-gray-800">Ajukan Kasbon</h3>
                @if($errors->any())<div class="px-3 py-2 bg-red-50 border border-red-200 text-red-700 text-sm rounded-lg">{{ $errors->first() }}</div>@endif
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Nominal (Rp) *</label>
                    <input type="number" name="amount" min="1" step="1" @if($limits['max_amount'] > 0) max="{{ (int) $limits['max_amount'] }}" @endif required x-model.number="amount" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                    @if($limits['max_amount'] > 0)<p class="text-[11px] text-gray-400 mt-1">Maksimal {{ $rp($limits['max_amount']) }}</p>@endif
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Jumlah cicilan (bulan) *</label>
                    <select name="installments" x-model.number="installments" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                        @for($i = 1; $i <= $maxInst; $i++)<option value="{{ $i }}">{{ $i }} bulan</option>@endfor
                    </select>
                </div>
                <div class="p-3 rounded-xl bg-blue-50 text-sm text-blue-800">
                    Perkiraan potongan gaji: <b x-text="'Rp ' + Math.ceil(Math.round(Number(amount || 0)) / Math.max(1, parseInt(installments || 1))).toLocaleString('id-ID') + ' / bulan'"></b>
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Keperluan *</label>
                    <textarea name="purpose" rows="3" required maxlength="255" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">{{ old('purpose') }}</textarea>
                </div>
                <p class="text-xs text-gray-400">HR dapat menyesuaikan nominal & jumlah cicilan saat menyetujui. Cicilan mulai dipotong dari gaji bulan setelah kasbon dicairkan.</p>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="open=false" class="px-4 py-2 rounded-lg text-sm border border-gray-300 text-gray-600">Batal</button>
                    <button type="submit" class="px-4 py-2 rounded-lg text-sm text-white" style="background:#1d4ed8">Kirim Pengajuan</button>
                </div>
            </form>
        </div>
    </div>
    @endif
</div>
@endsection
