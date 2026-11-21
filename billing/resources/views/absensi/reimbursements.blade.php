@extends('layouts.app')

@section('title', 'Reimbursement')

@section('content')
@php
    $badges = [
        'PENDING_COORDINATOR' => 'bg-amber-100 text-amber-700',
        'PENDING_FINANCE'     => 'bg-blue-100 text-blue-700',
        'APPROVED_FINANCE'    => 'bg-indigo-100 text-indigo-700',
        'TRANSFERRED'         => 'bg-green-100 text-green-700',
        'REJECTED'            => 'bg-red-100 text-red-700',
    ];
    $approvableIds = $items->getCollection()->filter(fn ($r) => $r->can['approve'])->pluck('id')->values();
@endphp
<div class="space-y-6" x-data="reimbAdmin(@js($approvableIds))">

    <div>
        <h1 class="text-2xl font-bold text-gray-800">Reimbursement</h1>
        <p class="text-sm text-gray-500 mt-1">Klaim penggantian uang karyawan: koordinator → ACC Finance → transfer langsung atau dibayar bersama gaji. Transfer otomatis tercatat sebagai pengeluaran di Keuangan.</p>
    </div>

    @if(session('success'))<div class="p-4 bg-green-50 border border-green-200 rounded-xl text-green-700 text-sm">&#10004; {{ session('success') }}</div>@endif
    @if(session('error'))<div class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-700 text-sm">&#9888; {{ session('error') }}</div>@endif
    @if($errors->any())<div class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-700 text-sm">&#9888; {{ $errors->first() }}</div>@endif

    <div class="grid grid-cols-2 lg:grid-cols-5 gap-4">
        @foreach(\App\Models\HrReimbursement::STATUSES as $st => $label)
        <a href="{{ route('absensi.reimbursements.index', request('status') === $st ? [] : ['status' => $st]) }}"
           class="bg-white rounded-xl border shadow-sm p-4 hover:border-blue-300 {{ request('status') === $st ? 'border-blue-400 ring-1 ring-blue-200' : 'border-gray-100' }}">
            <p class="text-xs font-semibold text-gray-500 uppercase">{{ $label }}</p>
            <p class="text-2xl font-bold text-gray-800 mt-2">{{ $counts[$st] ?? 0 }}</p>
        </a>
        @endforeach
    </div>

    <form method="GET" class="bg-white rounded-xl border border-gray-100 shadow-sm p-4 grid grid-cols-2 md:grid-cols-4 gap-3 items-end">
        <div class="col-span-2 md:col-span-1">
            <label class="block text-xs font-medium text-gray-600 mb-1">Cari</label>
            <input type="text" name="search" value="{{ request('search') }}" placeholder="Nama / nomor" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
        </div>
        <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Bulan pengajuan</label>
            <input type="month" name="month" value="{{ request('month') }}" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
        </div>
        <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Status</label>
            <select name="status" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                <option value="">Semua</option>
                @foreach(\App\Models\HrReimbursement::STATUSES as $k => $v)<option value="{{ $k }}" @selected(request('status') === $k)>{{ $v }}</option>@endforeach
            </select>
        </div>
        <div class="flex gap-2">
            <button class="flex-1 px-4 py-2 rounded-lg text-sm text-white" style="background:#1d4ed8"><i class="fas fa-filter"></i> Filter</button>
            <a href="{{ route('absensi.reimbursements.index') }}" class="px-3 py-2 rounded-lg text-sm border border-gray-300 text-gray-600"><i class="fas fa-rotate-left"></i></a>
        </div>
    </form>

    <div x-show="selected.length" x-cloak class="flex flex-wrap items-center gap-3 p-3 rounded-xl bg-blue-50 border border-blue-200">
        <span class="text-sm text-blue-800"><b x-text="selected.length"></b> pengajuan dipilih</span>
        <form method="POST" action="{{ route('absensi.reimbursements.bulk-approve') }}" class="inline">
            @csrf
            <template x-for="id in selected" :key="id"><input type="hidden" name="ids[]" :value="id"></template>
            <button class="px-3 py-1.5 rounded-lg text-sm text-white bg-green-600 hover:bg-green-700"><i class="fas fa-check"></i> Setujui terpilih</button>
        </form>
        <button type="button" @click="selected=[]" class="text-sm text-gray-500 hover:underline">Batal pilih</button>
    </div>

    <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs text-gray-500 uppercase">
                    <tr>
                        <th class="px-4 py-3 w-8"><input type="checkbox" @change="selected = $event.target.checked ? [...approvable] : []" :checked="approvable.length && selected.length === approvable.length"></th>
                        <th class="px-4 py-3 text-left">Karyawan</th>
                        <th class="px-4 py-3 text-left">Klaim</th>
                        <th class="px-4 py-3 text-right">Nominal</th>
                        <th class="px-4 py-3 text-left">Rekening</th>
                        <th class="px-4 py-3 text-left">Status</th>
                        <th class="px-4 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($items as $r)
                    <tr class="hover:bg-gray-50 align-top">
                        <td class="px-4 py-3">@if($r->can['approve'])<input type="checkbox" value="{{ $r->id }}" x-model.number="selected">@endif</td>
                        <td class="px-4 py-3"><p class="font-medium text-gray-800">{{ $r->employee?->full_name ?? '-' }}</p><p class="text-xs text-gray-400">{{ $r->request_number }} · {{ $r->created_at->format('d/m/Y H:i') }}</p></td>
                        <td class="px-4 py-3 text-gray-700 max-w-xs">
                            <p class="font-medium">{{ $r->category }}</p>
                            <p class="text-xs text-gray-400">Transaksi {{ $r->transaction_date->format('d/m/Y') }}</p>
                            @if($r->description)<p class="text-xs text-gray-500 line-clamp-2">{{ $r->description }}</p>@endif
                            @if($r->attachment_path)<a href="{{ route('absensi.reimbursements.file', [$r, 'bukti']) }}" target="_blank" class="text-xs text-blue-600 hover:underline"><i class="fas fa-paperclip"></i> Bukti belanja</a>@endif
                        </td>
                        <td class="px-4 py-3 text-right whitespace-nowrap">
                            <p class="text-gray-800">{{ format_currency($r->amount) }}</p>
                            @if($r->approved_amount !== null && (float) $r->approved_amount !== (float) $r->amount)<p class="text-xs text-green-700">Dibayar {{ format_currency($r->approved_amount) }}</p>@endif
                        </td>
                        <td class="px-4 py-3 text-xs text-gray-600 whitespace-nowrap">{{ $r->bank_name }}<br>{{ $r->account_number }}<br>a.n. {{ $r->account_holder }}</td>
                        <td class="px-4 py-3">
                            <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold {{ $badges[$r->status] ?? 'bg-gray-100 text-gray-700' }}">{{ $r->status_label }}</span>
                            @if($r->coordinator)<p class="text-[11px] text-gray-400 mt-1">Koordinator: {{ $r->coordinator->name }}</p>@endif
                            @if($r->finance)<p class="text-[11px] text-gray-400">Finance: {{ $r->finance->name }}</p>@endif
                            @if(($r->payout_method ?? 'TRANSFER') === 'PAYROLL')
                                @if($r->payslip_id && $r->payslip?->period)
                                <p class="text-[11px] text-indigo-700 mt-1"><i class="fas fa-money-check"></i> Dibayar via gaji {{ $r->payslip->period->period_label }}</p>
                                @else
                                <p class="text-[11px] text-indigo-700 mt-1"><i class="fas fa-money-check"></i> Dibayar bersama gaji (periode berikutnya)</p>
                                @endif
                            @elseif($r->transferred_at)<p class="text-[11px] text-gray-400">Transfer {{ $r->transferred_at->format('d/m/Y') }} · {{ $r->financeAccount?->name }}</p>@endif
                            @if($r->transfer_proof_path)<a href="{{ route('absensi.reimbursements.file', [$r, 'bukti-transfer']) }}" target="_blank" class="text-[11px] text-blue-600 hover:underline"><i class="fas fa-receipt"></i> Bukti transfer</a>@endif
                            @if($r->decision_note)<p class="text-[11px] {{ $r->status === 'REJECTED' ? 'text-red-600' : 'text-gray-500' }} mt-1">{{ $r->decision_note }}</p>@endif
                        </td>
                        <td class="px-4 py-3 text-right whitespace-nowrap space-y-1">
                            @if($r->can['approve'] && $r->status === 'PENDING_FINANCE')
                            <button type="button" @click="openApprove({{ $r->id }}, @js($r->request_number), {{ (float) $r->amount }})" class="px-2.5 py-1 rounded-lg text-xs text-white bg-green-600 hover:bg-green-700">ACC Finance</button>
                            @elseif($r->can['approve'])
                            <form method="POST" action="{{ route('absensi.reimbursements.approve', $r) }}" class="inline">@csrf
                                <button class="px-2.5 py-1 rounded-lg text-xs text-white bg-green-600 hover:bg-green-700">Setujui</button>
                            </form>
                            @endif
                            @if($r->can['transfer'])
                            <button type="button" @click="openTransfer({{ $r->id }}, @js($r->request_number), {{ (float) $r->amount }}, @js($r->bank_name . ' ' . $r->account_number . ' a.n. ' . $r->account_holder))" class="px-2.5 py-1 rounded-lg text-xs text-white" style="background:#1d4ed8">Transfer</button>
                            @endif
                            @if($r->can['reject'])
                            <button type="button" @click="openReject({{ $r->id }}, @js($r->request_number))" class="px-2.5 py-1 rounded-lg text-xs text-white bg-red-600 hover:bg-red-700">Tolak</button>
                            @endif
                            @if(!array_filter($r->can))<span class="text-xs text-gray-400">—</span>@endif
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="7" class="px-4 py-10 text-center text-gray-400">Belum ada reimbursement. Karyawan mengajukan lewat aplikasi {{ staff_app_name() }} (Absensi → Reimbursement).</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($items->hasPages())<div class="px-4 py-3 border-t border-gray-100">{{ $items->links() }}</div>@endif
    </div>

    {{-- Modal tolak --}}
    <div x-show="rejectOpen" x-cloak class="fixed inset-0 z-[9999] flex items-center justify-center p-4" style="background:rgba(0,0,0,.4)" @click.self="rejectOpen=false">
        <div class="bg-white rounded-2xl shadow-xl w-full max-w-md">
            <form :action="action" method="POST" class="p-6 space-y-4">
                @csrf
                <h3 class="text-lg font-bold text-gray-800">Tolak <span x-text="number"></span></h3>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Alasan penolakan *</label>
                    <textarea name="note" rows="3" required maxlength="1000" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm"></textarea>
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="rejectOpen=false" class="px-4 py-2 rounded-lg text-sm border border-gray-300 text-gray-600">Batal</button>
                    <button type="submit" class="px-4 py-2 rounded-lg text-sm text-white bg-red-600 hover:bg-red-700">Tolak</button>
                </div>
            </form>
        </div>
    </div>

    {{-- Modal ACC Finance: pilih cara bayar --}}
    <div x-show="approveOpen" x-cloak class="fixed inset-0 z-[9999] flex items-center justify-center p-4" style="background:rgba(0,0,0,.4)" @click.self="approveOpen=false">
        <div class="bg-white rounded-2xl shadow-xl w-full max-w-md">
            <form :action="action" method="POST" class="p-6 space-y-4">
                @csrf
                <h3 class="text-lg font-bold text-gray-800">ACC Finance <span x-text="number"></span></h3>
                <div class="space-y-2">
                    <label class="flex items-start gap-3 p-3 rounded-xl border cursor-pointer" :class="payout === 'TRANSFER' ? 'border-blue-400 bg-blue-50' : 'border-gray-200'">
                        <input type="radio" name="payout_method" value="TRANSFER" x-model="payout" class="mt-1">
                        <span><span class="block text-sm font-semibold text-gray-800">Transfer langsung</span>
                        <span class="block text-xs text-gray-500">Disetujui sekarang, lalu Finance mentransfer manual (unggah bukti) — tercatat di buku kas.</span></span>
                    </label>
                    <label class="flex items-start gap-3 p-3 rounded-xl border cursor-pointer" :class="payout === 'PAYROLL' ? 'border-blue-400 bg-blue-50' : 'border-gray-200'">
                        <input type="radio" name="payout_method" value="PAYROLL" x-model="payout" class="mt-1">
                        <span><span class="block text-sm font-semibold text-gray-800">Dibayar bersama gaji</span>
                        <span class="block text-xs text-gray-500">Masuk slip gaji periode berikutnya sebagai tambahan (tidak kena pajak/BPJS) dan dibayar saat gaji dibayar.</span></span>
                    </label>
                </div>
                <div x-show="payout === 'PAYROLL'">
                    <label class="block text-xs font-medium text-gray-600 mb-1">Nominal disetujui (Rp)</label>
                    <input type="number" name="approved_amount" min="1" step="1" x-model="amount" :disabled="payout !== 'PAYROLL'" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Catatan</label>
                    <input type="text" name="note" maxlength="1000" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="approveOpen=false" class="px-4 py-2 rounded-lg text-sm border border-gray-300 text-gray-600">Batal</button>
                    <button type="submit" class="px-4 py-2 rounded-lg text-sm text-white bg-green-600 hover:bg-green-700">Setujui</button>
                </div>
            </form>
        </div>
    </div>

    {{-- Modal transfer --}}
    <div x-show="transferOpen" x-cloak class="fixed inset-0 z-[9999] flex items-center justify-center p-4" style="background:rgba(0,0,0,.4)" @click.self="transferOpen=false">
        <div class="bg-white rounded-2xl shadow-xl w-full max-w-md">
            <form :action="action" method="POST" enctype="multipart/form-data" class="p-6 space-y-4">
                @csrf
                <h3 class="text-lg font-bold text-gray-800">Transfer <span x-text="number"></span></h3>
                <p class="text-xs text-gray-500">Ke: <span x-text="target"></span></p>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Nominal ditransfer (Rp) *</label>
                    <input type="number" name="amount" min="1" step="1" required x-model="amount" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Sumber dana (akun kas/bank) *</label>
                    <select name="finance_account_id" required class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                        @forelse($accounts as $a)<option value="{{ $a->id }}">{{ $a->name }}@if($a->bank_name) — {{ $a->bank_name }} {{ $a->account_number }}@endif</option>@empty<option value="">Belum ada akun kas aktif (Keuangan → Akun Kas & Bank)</option>@endforelse
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Bukti transfer * (jpg/png/pdf, maks 5 MB)</label>
                    <input type="file" name="proof" required accept="image/*,application/pdf" class="w-full text-sm">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Catatan</label>
                    <input type="text" name="note" maxlength="1000" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                </div>
                <p class="text-xs text-gray-400"><i class="fas fa-book"></i> Dicatat sebagai pengeluaran kategori "{{ \App\Services\HrReimbursementService::LEDGER_CATEGORY }}" di Keuangan.</p>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="transferOpen=false" class="px-4 py-2 rounded-lg text-sm border border-gray-300 text-gray-600">Batal</button>
                    <button type="submit" class="px-4 py-2 rounded-lg text-sm text-white" style="background:#1d4ed8">Simpan transfer</button>
                </div>
            </form>
        </div>
    </div>
</div>

@push('scripts')
<script>
function reimbAdmin(approvable) {
    return {
        approvable, selected: [], action: '', number: '', amount: 0, target: '',
        rejectOpen: false, transferOpen: false, approveOpen: false, payout: 'TRANSFER',
        openApprove(id, number, amount) { this.action = '{{ url('absensi/reimbursement') }}/' + id + '/setujui'; this.number = number; this.amount = Math.round(amount); this.payout = 'TRANSFER'; this.approveOpen = true; },
        openReject(id, number) { this.action = '{{ url('absensi/reimbursement') }}/' + id + '/tolak'; this.number = number; this.rejectOpen = true; },
        openTransfer(id, number, amount, target) { this.action = '{{ url('absensi/reimbursement') }}/' + id + '/transfer'; this.number = number; this.amount = Math.round(amount); this.target = target; this.transferOpen = true; },
    };
}
</script>
@endpush
@endsection
