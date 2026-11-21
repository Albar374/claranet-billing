@extends('layouts.app')

@section('title', 'Kasbon Karyawan')

@section('content')
@php
    $rp = fn ($v) => 'Rp ' . number_format((float) $v, 0, ',', '.');
    $hasHrShow = \Illuminate\Support\Facades\Route::has('absensi.loans.show');
    $accountOptions = $accounts->map(fn ($a) => ['id' => $a->id, 'label' => $a->name . ($a->bank_name ? ' — ' . $a->bank_name . ' ' . $a->account_number : '')])->values();
@endphp
<div class="space-y-6" x-data="financeLoans()">

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Kasbon Karyawan</h1>
            <p class="text-sm text-gray-500 mt-1">Cairkan kasbon yang sudah disetujui HR dan catat pelunasan manual. Kasbon dicatat sebagai piutang karyawan (tidak masuk Laba Rugi); cicilan dipotong otomatis dari slip gaji.</p>
        </div>
        @if(\Illuminate\Support\Facades\Route::has('finance.reports.posisi'))
        <a href="{{ route('finance.reports.posisi') }}" class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-sm font-medium border border-gray-300 text-gray-700 hover:bg-gray-50">
            <i class="fas fa-building-columns"></i> Posisi Keuangan
        </a>
        @endif
    </div>

    @if(session('success'))<div class="p-4 bg-green-50 border border-green-200 rounded-xl text-green-700 text-sm">&#10004; {{ session('success') }}</div>@endif
    @if(session('error'))<div class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-700 text-sm">&#9888; {{ session('error') }}</div>@endif
    @if($errors->any())<div class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-700 text-sm">&#9888; {{ $errors->first() }}</div>@endif

    {{-- Ringkasan --}}
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
            <p class="text-xs text-gray-500">Piutang Karyawan (Kasbon)</p>
            <p class="text-xl font-bold text-indigo-700">{{ $rp($summary['receivable']) }}</p>
            <p class="text-xs text-gray-400 mt-1">{{ $summary['active_count'] }} kasbon berjalan</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
            <p class="text-xs text-gray-500">Siap Dicairkan</p>
            <p class="text-xl font-bold {{ $summary['ready_count'] > 0 ? 'text-amber-600' : 'text-gray-800' }}">{{ $rp($summary['ready_total']) }}</p>
            <p class="text-xs text-gray-400 mt-1">{{ $summary['ready_count'] }} kasbon disetujui HR</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
            <p class="text-xs text-gray-500">Dicairkan Tahun {{ now()->year }}</p>
            <p class="text-xl font-bold text-gray-800">{{ $rp($summary['disbursed_year']) }}</p>
            <p class="text-xs text-gray-400 mt-1">Total pokok kasbon</p>
        </div>
    </div>

    {{-- Siap dicairkan --}}
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
        <div class="px-4 py-3 border-b border-gray-100"><h2 class="font-semibold text-gray-800">Siap Dicairkan</h2></div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs text-gray-500 uppercase">
                    <tr>
                        <th class="px-4 py-3 text-left">Karyawan</th>
                        <th class="px-4 py-3 text-left">Keperluan</th>
                        <th class="px-4 py-3 text-right">Nominal</th>
                        <th class="px-4 py-3 text-right">Cicilan</th>
                        <th class="px-4 py-3 text-left">Disetujui</th>
                        <th class="px-4 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($ready as $l)
                    <tr class="hover:bg-gray-50 align-top">
                        <td class="px-4 py-3">
                            <p class="font-medium text-gray-800">{{ $l->employee?->full_name ?? '-' }}</p>
                            <p class="text-xs text-gray-400">@if($hasHrShow)<a href="{{ route('absensi.loans.show', $l) }}" class="hover:underline">{{ $l->loan_number }}</a>@else{{ $l->loan_number }}@endif</p>
                        </td>
                        <td class="px-4 py-3 text-gray-700 max-w-xs"><p class="line-clamp-2">{{ $l->purpose }}</p></td>
                        <td class="px-4 py-3 text-right whitespace-nowrap font-semibold text-gray-800">{{ $rp($l->principal) }}</td>
                        <td class="px-4 py-3 text-right whitespace-nowrap text-gray-700">{{ $l->installments }}× {{ $rp($l->installment_amount) }}</td>
                        <td class="px-4 py-3 text-xs text-gray-500">{{ $l->approved_at?->format('d/m/Y') }}@if($l->approver) · {{ $l->approver->name }}@endif</td>
                        <td class="px-4 py-3 text-right whitespace-nowrap">
                            @if($canEdit)
                            <button type="button" @click="openDisburse({{ $l->id }}, @js($l->loan_number), @js($l->employee?->full_name), {{ (float) $l->principal }})" class="px-2.5 py-1 rounded-lg text-xs text-white" style="background:#1d4ed8">Cairkan</button>
                            @else<span class="text-xs text-gray-400">—</span>@endif
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="6" class="px-4 py-8 text-center text-gray-400">Tidak ada kasbon yang menunggu pencairan.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Berjalan / lunas --}}
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
        <div class="px-4 py-3 border-b border-gray-100 flex flex-wrap items-center justify-between gap-3">
            <div class="flex gap-1 p-1 bg-gray-100 rounded-lg">
                <a href="{{ route('finance.loans.index', ['tab' => 'active']) }}" class="px-3 py-1.5 rounded-md text-sm font-medium {{ $tab !== 'paid' ? 'bg-white shadow-sm text-gray-800' : 'text-gray-500' }}">Berjalan</a>
                <a href="{{ route('finance.loans.index', ['tab' => 'paid']) }}" class="px-3 py-1.5 rounded-md text-sm font-medium {{ $tab === 'paid' ? 'bg-white shadow-sm text-gray-800' : 'text-gray-500' }}">Lunas</a>
            </div>
            <form method="GET" class="flex gap-2">
                <input type="hidden" name="tab" value="{{ $tab === 'paid' ? 'paid' : 'active' }}">
                <input type="text" name="search" value="{{ request('search') }}" placeholder="Nama / nomor kasbon" class="border border-gray-300 rounded-lg px-3 py-1.5 text-sm">
                <button class="px-3 py-1.5 rounded-lg text-sm text-white" style="background:#1d4ed8"><i class="fas fa-search"></i></button>
            </form>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs text-gray-500 uppercase">
                    <tr>
                        <th class="px-4 py-3 text-left">Karyawan</th>
                        <th class="px-4 py-3 text-right">Pokok</th>
                        <th class="px-4 py-3 text-right">Cicilan</th>
                        <th class="px-4 py-3 text-right">Terbayar</th>
                        <th class="px-4 py-3 text-right">Sisa</th>
                        <th class="px-4 py-3 text-left">Pencairan</th>
                        <th class="px-4 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($list as $l)
                    @php $maxRepay = max(0, (float) $l->remaining - (float) $l->reserved); @endphp
                    <tr class="hover:bg-gray-50 align-top">
                        <td class="px-4 py-3">
                            <p class="font-medium text-gray-800">{{ $l->employee?->full_name ?? '-' }}</p>
                            <p class="text-xs text-gray-400">@if($hasHrShow)<a href="{{ route('absensi.loans.show', $l) }}" class="hover:underline">{{ $l->loan_number }}</a>@else{{ $l->loan_number }}@endif</p>
                        </td>
                        <td class="px-4 py-3 text-right whitespace-nowrap text-gray-700">{{ $rp($l->principal) }}</td>
                        <td class="px-4 py-3 text-right whitespace-nowrap text-gray-700">
                            {{ $l->installments }}× {{ $rp($l->installment_amount) }}
                            @if($l->start_period)<p class="text-xs text-gray-400">mulai {{ $l->start_period_label }}</p>@endif
                        </td>
                        <td class="px-4 py-3 text-right whitespace-nowrap text-green-700">{{ $rp($l->paid_amount) }}</td>
                        <td class="px-4 py-3 text-right whitespace-nowrap font-semibold text-gray-800">
                            {{ $rp($l->remaining) }}
                            @if($l->reserved > 0)<p class="text-[11px] font-normal text-indigo-600">{{ $rp($l->reserved) }} di slip disetujui</p>@endif
                        </td>
                        <td class="px-4 py-3 text-xs text-gray-500">{{ $l->disbursed_at?->format('d/m/Y') }}@if($l->financeAccount) · {{ $l->financeAccount->name }}@endif</td>
                        <td class="px-4 py-3 text-right whitespace-nowrap">
                            @if($canEdit && $l->status === 'ACTIVE' && $maxRepay > 0)
                            <button type="button" @click="openRepay({{ $l->id }}, @js($l->loan_number), @js($l->employee?->full_name), {{ $maxRepay }})" class="px-2.5 py-1 rounded-lg text-xs text-white bg-green-600 hover:bg-green-700">Pelunasan</button>
                            @else<span class="text-xs text-gray-400">—</span>@endif
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="7" class="px-4 py-8 text-center text-gray-400">{{ $tab === 'paid' ? 'Belum ada kasbon lunas.' : 'Tidak ada kasbon berjalan.' }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($list->hasPages())<div class="px-4 py-3 border-t border-gray-100">{{ $list->links() }}</div>@endif
    </div>

    @if($canEdit)
    {{-- Modal cairkan --}}
    <div x-show="disburseOpen" x-cloak class="fixed inset-0 z-[9999] flex items-center justify-center p-4" style="background:rgba(0,0,0,.4)" @click.self="disburseOpen=false">
        <div class="bg-white rounded-2xl shadow-xl w-full max-w-md">
            <form :action="action" method="POST" class="p-6 space-y-4">
                @csrf
                <h3 class="text-lg font-bold text-gray-800">Cairkan <span x-text="number"></span></h3>
                <p class="text-sm text-gray-600"><span x-text="name"></span> · <b x-text="fmt(amount)"></b></p>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Sumber dana (akun kas/bank) *</label>
                    <select name="account_id" required class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                        @forelse($accountOptions as $a)<option value="{{ $a['id'] }}">{{ $a['label'] }}</option>@empty<option value="">Belum ada akun kas aktif (Keuangan → Akun Kas & Bank)</option>@endforelse
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Tanggal pencairan</label>
                    <input type="date" name="date" value="{{ now()->toDateString() }}" max="{{ now()->toDateString() }}" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                </div>
                <p class="text-xs text-gray-400"><i class="fas fa-book"></i> Dicatat sebagai pengeluaran kategori "{{ \App\Services\HrLoanService::DISBURSE_CATEGORY }}" (tidak masuk Laba Rugi). Cicilan mulai dipotong dari gaji periode yang ditetapkan HR (default bulan setelah pencairan).</p>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="disburseOpen=false" class="px-4 py-2 rounded-lg text-sm border border-gray-300 text-gray-600">Batal</button>
                    <button type="submit" class="px-4 py-2 rounded-lg text-sm text-white" style="background:#1d4ed8">Cairkan</button>
                </div>
            </form>
        </div>
    </div>

    {{-- Modal pelunasan --}}
    <div x-show="repayOpen" x-cloak class="fixed inset-0 z-[9999] flex items-center justify-center p-4" style="background:rgba(0,0,0,.4)" @click.self="repayOpen=false">
        <div class="bg-white rounded-2xl shadow-xl w-full max-w-md">
            <form :action="action" method="POST" class="p-6 space-y-4">
                @csrf
                <h3 class="text-lg font-bold text-gray-800">Pelunasan <span x-text="number"></span></h3>
                <p class="text-sm text-gray-600"><span x-text="name"></span> · maks <b x-text="fmt(max)"></b></p>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Nominal diterima (Rp) *</label>
                    <input type="number" name="amount" min="1" :max="max" step="1" required x-model.number="amount" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Masuk ke akun kas/bank *</label>
                    <select name="account_id" required class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                        @forelse($accountOptions as $a)<option value="{{ $a['id'] }}">{{ $a['label'] }}</option>@empty<option value="">Belum ada akun kas aktif (Keuangan → Akun Kas & Bank)</option>@endforelse
                    </select>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Tanggal</label>
                        <input type="date" name="date" value="{{ now()->toDateString() }}" max="{{ now()->toDateString() }}" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Catatan</label>
                        <input type="text" name="notes" maxlength="255" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                    </div>
                </div>
                <p class="text-xs text-gray-400"><i class="fas fa-book"></i> Dicatat sebagai pemasukan kategori "{{ \App\Services\HrLoanService::REPAY_CATEGORY }}" (tidak masuk Laba Rugi).</p>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="repayOpen=false" class="px-4 py-2 rounded-lg text-sm border border-gray-300 text-gray-600">Batal</button>
                    <button type="submit" class="px-4 py-2 rounded-lg text-sm text-white bg-green-600 hover:bg-green-700">Simpan</button>
                </div>
            </form>
        </div>
    </div>
    @endif
</div>

@push('scripts')
<script>
function financeLoans() {
    return {
        action: '', number: '', name: '', amount: 0, max: 0,
        disburseOpen: false, repayOpen: false,
        fmt(v) { return 'Rp ' + Math.round(Number(v || 0)).toLocaleString('id-ID'); },
        openDisburse(id, number, name, amount) {
            this.action = '{{ url('finance/kasbon') }}/' + id + '/cairkan';
            this.number = number; this.name = name || ''; this.amount = amount; this.disburseOpen = true;
        },
        openRepay(id, number, name, max) {
            this.action = '{{ url('finance/kasbon') }}/' + id + '/pelunasan';
            this.number = number; this.name = name || ''; this.max = Math.round(max); this.amount = Math.round(max); this.repayOpen = true;
        },
    };
}
</script>
@endpush
@endsection
