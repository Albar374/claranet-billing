@extends('layouts.app')

@section('title', 'Kasbon Karyawan')

@section('content')
@php
    $rp = fn ($v) => 'Rp ' . number_format((float) $v, 0, ',', '.');
    $nextMonth = now()->startOfMonth()->addMonthNoOverflow()->format('Y-m');
@endphp
<div class="space-y-6" x-data="loanAdmin()">

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Kasbon</h1>
            <p class="text-sm text-gray-500 mt-1">Pengajuan kasbon karyawan: HR setujui (nominal, cicilan, periode mulai potong) → Finance cairkan → cicilan dipotong otomatis dari slip gaji.</p>
        </div>
        @if(\Illuminate\Support\Facades\Route::has('finance.loans.index') && auth()->user()->canEditMenu('finance.loans.index'))
        <a href="{{ route('finance.loans.index') }}" class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-sm font-medium border border-gray-300 text-gray-700 hover:bg-gray-50">
            <i class="fas fa-wallet"></i> Pencairan (Finance)
        </a>
        @endif
    </div>

    @if(session('success'))<div class="p-4 bg-green-50 border border-green-200 rounded-xl text-green-700 text-sm">&#10004; {{ session('success') }}</div>@endif
    @if(session('error'))<div class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-700 text-sm">&#9888; {{ session('error') }}</div>@endif
    @if($errors->any())<div class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-700 text-sm">&#9888; {{ $errors->first() }}</div>@endif

    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        @foreach(['PENDING', 'APPROVED', 'ACTIVE', 'PAID_OFF'] as $st)
        <a href="{{ route('absensi.loans.index', request('status') === $st ? [] : ['status' => $st]) }}"
           class="bg-white rounded-xl border shadow-sm p-4 hover:border-blue-300 {{ request('status') === $st ? 'border-blue-400 ring-1 ring-blue-200' : 'border-gray-100' }}">
            <p class="text-xs font-semibold text-gray-500 uppercase">{{ \App\Models\HrLoan::STATUSES[$st] }}</p>
            <p class="text-2xl font-bold text-gray-800 mt-2">{{ $counts[$st] ?? 0 }}</p>
            @if($st === 'ACTIVE')<p class="text-xs text-gray-400 mt-1">Sisa piutang {{ $rp($outstanding) }}</p>@endif
        </a>
        @endforeach
    </div>

    <form method="GET" class="bg-white rounded-xl border border-gray-100 shadow-sm p-4 grid grid-cols-2 md:grid-cols-4 gap-3 items-end">
        <div class="col-span-2">
            <label class="block text-xs font-medium text-gray-600 mb-1">Cari</label>
            <input type="text" name="search" value="{{ request('search') }}" placeholder="Nama / kode karyawan / nomor kasbon" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
        </div>
        <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Status</label>
            <select name="status" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                <option value="">Semua</option>
                @foreach(\App\Models\HrLoan::STATUSES as $k => $v)<option value="{{ $k }}" @selected(request('status') === $k)>{{ $v }}</option>@endforeach
            </select>
        </div>
        <div class="flex gap-2">
            <button class="flex-1 px-4 py-2 rounded-lg text-sm text-white" style="background:#1d4ed8"><i class="fas fa-filter"></i> Filter</button>
            <a href="{{ route('absensi.loans.index') }}" class="px-3 py-2 rounded-lg text-sm border border-gray-300 text-gray-600"><i class="fas fa-rotate-left"></i></a>
        </div>
    </form>

    <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs text-gray-500 uppercase">
                    <tr>
                        <th class="px-4 py-3 text-left">Karyawan</th>
                        <th class="px-4 py-3 text-left">Keperluan</th>
                        <th class="px-4 py-3 text-right">Nominal</th>
                        <th class="px-4 py-3 text-right">Cicilan</th>
                        <th class="px-4 py-3 text-right">Sisa</th>
                        <th class="px-4 py-3 text-left">Status</th>
                        <th class="px-4 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($items as $l)
                    <tr class="hover:bg-gray-50 align-top">
                        <td class="px-4 py-3">
                            <a href="{{ route('absensi.loans.show', $l) }}" class="font-medium text-gray-800 hover:text-blue-700">{{ $l->employee?->full_name ?? '-' }}</a>
                            <p class="text-xs text-gray-400">{{ $l->loan_number }} · {{ $l->created_at->format('d/m/Y H:i') }}</p>
                        </td>
                        <td class="px-4 py-3 text-gray-700 max-w-xs"><p class="line-clamp-2">{{ $l->purpose }}</p></td>
                        <td class="px-4 py-3 text-right whitespace-nowrap">
                            <p class="text-gray-800">{{ $rp($l->principal) }}</p>
                            @if($l->approved_amount !== null && (float) $l->approved_amount !== (float) $l->amount)<p class="text-xs text-gray-400">Diajukan {{ $rp($l->amount) }}</p>@endif
                        </td>
                        <td class="px-4 py-3 text-right whitespace-nowrap text-gray-700">
                            {{ $l->installments }}× {{ $rp($l->installment_amount) }}
                            @if($l->start_period)<p class="text-xs text-gray-400">mulai {{ $l->start_period_label }}</p>@endif
                        </td>
                        <td class="px-4 py-3 text-right whitespace-nowrap {{ $l->status === 'ACTIVE' ? 'font-semibold text-gray-800' : 'text-gray-400' }}">{{ in_array($l->status, ['ACTIVE', 'PAID_OFF'], true) ? $rp($l->remaining) : '—' }}</td>
                        <td class="px-4 py-3">
                            <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold {{ $l->status_badge }}">{{ $l->status_label }}</span>
                            @if($l->approver)<p class="text-[11px] text-gray-400 mt-1">HR: {{ $l->approver->name }}</p>@endif
                            @if($l->status === 'REJECTED' && $l->rejected_reason)<p class="text-[11px] text-red-600 mt-1">{{ $l->rejected_reason }}</p>@endif
                        </td>
                        <td class="px-4 py-3 text-right whitespace-nowrap space-y-1">
                            @if($canEdit && $l->status === 'PENDING')
                            <button type="button" @click="openApprove({{ $l->id }}, @js($l->loan_number), @js($l->employee?->full_name), {{ (float) $l->amount }}, {{ (int) $l->installments }})" class="px-2.5 py-1 rounded-lg text-xs text-white bg-green-600 hover:bg-green-700">Setujui</button>
                            @endif
                            @if($canEdit && in_array($l->status, ['PENDING', 'APPROVED'], true))
                            <button type="button" @click="openReject({{ $l->id }}, @js($l->loan_number))" class="px-2.5 py-1 rounded-lg text-xs text-white bg-red-600 hover:bg-red-700">Tolak</button>
                            @endif
                            <a href="{{ route('absensi.loans.show', $l) }}" class="inline-block p-1.5 text-gray-400 hover:text-blue-600 rounded-lg hover:bg-blue-50" title="Detail"><i class="fas fa-eye text-xs"></i></a>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="7" class="px-4 py-10 text-center text-gray-400">Belum ada pengajuan kasbon. Karyawan mengajukan lewat Absensi Saya → Kasbon atau aplikasi {{ staff_app_name() }}.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($items->hasPages())<div class="px-4 py-3 border-t border-gray-100">{{ $items->links() }}</div>@endif
    </div>

    <p class="text-xs text-gray-400">
        Batas pengajuan: nominal {{ $limits['max_amount'] > 0 ? 'maks ' . $rp($limits['max_amount']) : 'tanpa batas' }} ·
        cicilan maks {{ $limits['max_installments'] }} bulan ·
        {{ $limits['max_active'] > 0 ? 'maks ' . $limits['max_active'] . ' kasbon aktif/menunggu per karyawan' : 'kasbon aktif tanpa batas' }}
        (pengaturan <code>loan_max_amount</code>, <code>loan_max_installments</code>, <code>loan_max_active</code>).
    </p>

    {{-- Modal setujui --}}
    <div x-show="approveOpen" x-cloak class="fixed inset-0 z-[9999] flex items-center justify-center p-4" style="background:rgba(0,0,0,.4)" @click.self="approveOpen=false">
        <div class="bg-white rounded-2xl shadow-xl w-full max-w-md">
            <form :action="action" method="POST" class="p-6 space-y-4">
                @csrf
                <h3 class="text-lg font-bold text-gray-800">Setujui <span x-text="number"></span></h3>
                <p class="text-xs text-gray-500" x-text="name"></p>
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
                    <input type="month" name="start_period" value="{{ $nextMonth }}" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                    <p class="text-[11px] text-gray-400 mt-1">Kosongkan = bulan setelah pencairan. Bila lebih awal dari bulan pencairan, otomatis digeser ke bulan berikutnya.</p>
                </div>
                <div class="p-3 rounded-xl bg-blue-50 text-sm text-blue-800">
                    Cicilan per bulan: <b x-text="perMonth()"></b>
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
            <form :action="action" method="POST" class="p-6 space-y-4">
                @csrf
                <h3 class="text-lg font-bold text-gray-800">Tolak <span x-text="number"></span></h3>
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
</div>

@push('scripts')
<script>
function loanAdmin() {
    return {
        action: '', number: '', name: '', amount: 0, installments: 1,
        approveOpen: false, rejectOpen: false,
        openApprove(id, number, name, amount, installments) {
            this.action = '{{ url('absensi/kasbon') }}/' + id + '/setujui';
            this.number = number; this.name = name || ''; this.amount = Math.round(amount); this.installments = installments || 1;
            this.approveOpen = true;
        },
        openReject(id, number) { this.action = '{{ url('absensi/kasbon') }}/' + id + '/tolak'; this.number = number; this.rejectOpen = true; },
        perMonth() {
            const n = Math.max(1, parseInt(this.installments || 1));
            const v = Math.ceil(Math.round(Number(this.amount || 0)) / n);
            return 'Rp ' + v.toLocaleString('id-ID') + ' × ' + n + ' bulan';
        },
    };
}
</script>
@endpush
@endsection
