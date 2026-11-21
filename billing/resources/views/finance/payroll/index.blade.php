@extends('layouts.app')

@section('title', 'Pembayaran Gaji')

@section('content')
@php
    $canEdit   = auth()->user()->canEditMenu('finance.payroll.index');
    $hasHrShow = \Illuminate\Support\Facades\Route::has('absensi.payroll.show');
    $label     = fn ($p) => \App\Http\Controllers\FinancePayrollController::periodLabel($p);
    // Judul periode sesuai tipe (REGULAR/THR/BONUS) — kontrak v2 §3.
    $periodTitle     = fn ($p) => \App\Http\Controllers\FinancePayrollController::periodTitle($p);
    $types     = \App\Http\Controllers\PayrollController::TYPES;
    $typeBadge = \App\Http\Controllers\PayrollController::TYPE_BADGES;
    $cashTrx   = $cashTrx ?? collect();
    $fmtDate   = fn ($v) => $v ? \Illuminate\Support\Carbon::parse($v)->format('d/m/Y') : '—';
@endphp
<div class="space-y-6">

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Pembayaran Gaji</h1>
            <p class="text-sm text-gray-500 mt-1">Periode gaji yang sudah disetujui HR siap dibayar dari akun kas/bank — tercatat otomatis sebagai pengeluaran "Gaji &amp; Upah" (THR/Bonus: "{{ setting('payroll_thr_category', 'THR & Bonus') }}"), reimburse via gaji &amp; pelunasan kasbon dicatat terpisah</p>
        </div>
        @if(\Illuminate\Support\Facades\Route::has('finance.reports.gaji'))
        <a href="{{ route('finance.reports.gaji') }}" class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-sm font-medium border border-gray-300 text-gray-700 hover:bg-gray-50">
            <i class="fas fa-chart-column"></i> Laporan Gaji
        </a>
        @endif
    </div>

    @if(session('success'))
    <div class="p-4 bg-green-50 border border-green-200 rounded-xl text-green-700 text-sm">
        &#10004; {{ session('success') }}
        @if(session('paid_trx'))
        <a href="{{ route('finance.transactions.index', ['search' => session('paid_trx')]) }}" class="ml-1 font-medium underline">Lihat transaksi kas</a>
        @endif
    </div>
    @endif
    @if(session('warning'))<div class="p-4 bg-amber-50 border border-amber-200 rounded-xl text-amber-700 text-sm">&#9888; {{ session('warning') }}</div>@endif
    @if(session('error'))<div class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-700 text-sm">&#9888; {{ session('error') }}</div>@endif
    @if($errors->any())
    <div class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-700 text-sm">
        <ul class="list-disc list-inside">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
    </div>
    @endif

    {{-- Ringkasan --}}
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
            <p class="text-xs text-gray-500">Siap Dibayar</p>
            <p class="text-xl font-bold {{ $summary['ready_total'] > 0 ? 'text-amber-600' : 'text-gray-800' }}">{{ format_currency($summary['ready_total']) }}</p>
            <p class="text-xs text-gray-400 mt-1">{{ $summary['ready_count'] }} periode · {{ number_format($summary['ready_emp']) }} slip</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
            <p class="text-xs text-gray-500">Dibayar Tahun {{ now()->year }}</p>
            <p class="text-xl font-bold text-green-600">{{ format_currency($summary['paid_year']) }}</p>
            <p class="text-xs text-gray-400 mt-1">Total neto periode berstatus Dibayar</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
            <p class="text-xs text-gray-500">Total Saldo Akun Aktif</p>
            <p class="text-xl font-bold text-gray-800">{{ format_currency((float) $accounts->sum('current_balance')) }}</p>
            <p class="text-xs text-gray-400 mt-1">{{ $accounts->count() }} akun kas/bank</p>
        </div>
    </div>

    {{-- Siap bayar --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
        <div class="px-5 py-4 border-b border-gray-100">
            <h2 class="text-sm font-semibold text-gray-700">Siap Dibayar <span class="text-gray-400 font-normal">(disetujui HR)</span></h2>
            <p class="text-xs text-gray-400 mt-0.5">Bayar membuat satu transaksi pengeluaran sebesar total neto pada akun terpilih dan menandai semua slip "Dibayar".</p>
        </div>
        @forelse($approved as $p)
        @php $miss = (int) ($missingBank[$p->id] ?? 0); @endphp
        <div class="px-5 py-4 border-b border-gray-100 last:border-b-0 grid grid-cols-1 lg:grid-cols-5 gap-4">
            <div class="lg:col-span-2 space-y-1">
                <p class="text-base font-semibold text-gray-800 flex flex-wrap items-center gap-2">
                    {{ $periodTitle($p) }}
                    <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold {{ $typeBadge[$p->type ?? 'REGULAR'] ?? 'bg-gray-100 text-gray-700' }}">{{ $types[$p->type ?? 'REGULAR'] ?? $p->type }}</span>
                    <span class="px-2 py-0.5 rounded-full text-xs font-medium bg-amber-100 text-amber-700">{{ \App\Models\HrPayrollPeriod::STATUSES[$p->status] ?? $p->status }}</span>
                </p>
                <p class="text-xs text-gray-500">{{ $fmtDate($p->start_date) }} – {{ $fmtDate($p->end_date) }} · {{ number_format((int) $p->employee_count) }} karyawan · disetujui {{ $fmtDate($p->approved_at) }}</p>
                <dl class="grid grid-cols-3 gap-2 text-sm pt-1">
                    <div><dt class="text-[11px] text-gray-400">Bruto</dt><dd class="text-gray-700">{{ format_currency((float) $p->total_gross) }}</dd></div>
                    <div><dt class="text-[11px] text-gray-400">Potongan</dt><dd class="text-gray-700">{{ format_currency((float) $p->total_deductions) }}</dd></div>
                    <div><dt class="text-[11px] text-gray-400">Neto (dibayar)</dt><dd class="font-bold text-gray-900">{{ format_currency((float) $p->total_net) }}</dd></div>
                </dl>
                @php
                    $rb = (float) ($p->total_reimburse ?? 0);
                    $kb = (float) ($p->total_loan_deduction ?? 0);
                    $er = (float) ($p->total_employer_cost ?? 0);
                @endphp
                @if($rb || $kb || $er)
                <dl class="grid grid-cols-3 gap-2 text-sm">
                    <div><dt class="text-[11px] text-gray-400">Reimburse via gaji</dt><dd class="text-gray-700">{{ format_currency($rb) }}</dd></div>
                    <div><dt class="text-[11px] text-gray-400">Cicilan kasbon</dt><dd class="text-gray-700">{{ format_currency($kb) }}</dd></div>
                    <div><dt class="text-[11px] text-gray-400">Biaya perusahaan</dt><dd class="text-gray-700">{{ format_currency($er) }}</dd></div>
                </dl>
                @if(($p->type ?? 'REGULAR') === 'REGULAR')
                <p class="text-[11px] text-gray-400">Dicatat: Gaji &amp; Upah {{ format_currency((float) $p->total_net - $rb + $kb) }}@if($rb) · Reimbursement {{ format_currency($rb) }}@endif @if($kb)· Pelunasan Kasbon (masuk) {{ format_currency($kb) }}@endif · kas keluar bersih {{ format_currency((float) $p->total_net) }}</p>
                @endif
                @endif
                <div class="flex flex-wrap items-center gap-3 pt-1 text-xs">
                    @if($hasHrShow)
                    <a href="{{ route('absensi.payroll.show', $p) }}" class="text-blue-600 hover:underline"><i class="fas fa-list"></i> Detail slip (HR)</a>
                    @endif
                    <a href="{{ route('finance.payroll.transfer', $p) }}" class="text-green-700 hover:underline"><i class="fas fa-file-csv"></i> CSV transfer bank</a>
                    @if($miss > 0)
                    <span class="text-red-600"><i class="fas fa-triangle-exclamation"></i> {{ $miss }} karyawan belum lengkap data rekening</span>
                    @endif
                </div>
            </div>
            <div class="lg:col-span-3">
                @if(!$canEdit)
                <p class="text-sm text-gray-400">Anda hanya memiliki akses lihat.</p>
                @else
                <form method="POST" action="{{ route('finance.payroll.pay.update', $p) }}" class="grid grid-cols-1 sm:grid-cols-3 gap-3 items-end payroll-pay-form"
                      data-net="{{ (float) $p->total_net }}" data-label="{{ $periodTitle($p) }}">
                    @csrf
                    <div class="sm:col-span-2">
                        <label class="block text-xs font-medium text-gray-600 mb-1">Bayar dari Akun *</label>
                        <select name="account_id" required class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm payroll-account">
                            <option value="">— pilih —</option>
                            @foreach($accounts as $a)
                            <option value="{{ $a->id }}" data-balance="{{ (float) $a->current_balance }}" @selected(old('account_id') == $a->id)>{{ $a->name }} — saldo {{ format_currency($a->current_balance) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Tanggal Bayar *</label>
                        <input type="date" name="paid_at" value="{{ old('paid_at', now()->toDateString()) }}" required class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                    </div>
                    <p class="sm:col-span-3 hidden text-xs text-amber-700 bg-amber-50 border border-amber-200 rounded-lg px-3 py-2 payroll-warn">
                        <i class="fas fa-triangle-exclamation"></i> Saldo akun lebih kecil dari total neto — pembayaran tetap bisa dicatat, saldo akun akan minus.
                    </p>
                    <div class="sm:col-span-3 flex justify-end">
                        <button type="submit" class="px-4 py-2 rounded-lg text-sm font-medium text-white bg-green-600 hover:bg-green-700"><i class="fas fa-money-bill-wave"></i> Bayar {{ format_currency((float) $p->total_net) }}</button>
                    </div>
                </form>
                @endif
            </div>
        </div>
        @empty
        <div class="px-5 py-8 text-center text-gray-400 text-sm">Belum ada periode gaji yang disetujui HR.</div>
        @endforelse
    </div>

    {{-- Riwayat dibayar --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
        <div class="px-5 py-4 border-b border-gray-100 flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-sm font-semibold text-gray-700">Riwayat Pembayaran Gaji</h2>
            <form method="GET" class="flex items-center gap-2">
                <input type="number" name="year" value="{{ request('year') }}" min="2000" max="2100" placeholder="Tahun" class="w-24 border border-gray-300 rounded-lg px-3 py-1.5 text-sm">
                <button class="px-3 py-1.5 rounded-lg text-sm text-white" style="background:#1d4ed8"><i class="fas fa-filter"></i></button>
            </form>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead>
                    <tr class="border-b border-gray-200 bg-gray-50">
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Periode</th>
                        <th class="px-4 py-2 text-right text-xs font-semibold text-gray-500 uppercase">Karyawan</th>
                        <th class="px-4 py-2 text-right text-xs font-semibold text-gray-500 uppercase">Bruto</th>
                        <th class="px-4 py-2 text-right text-xs font-semibold text-gray-500 uppercase">Potongan</th>
                        <th class="px-4 py-2 text-right text-xs font-semibold text-gray-500 uppercase">Neto</th>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Dibayar</th>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Transaksi Kas</th>
                        <th class="px-4 py-2"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @forelse($paid as $p)
                    @php $trx = $p->finance_transaction_id ? ($trxs[$p->finance_transaction_id] ?? null) : null; @endphp
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-2 text-sm text-gray-700 font-medium whitespace-nowrap">
                            {{ $periodTitle($p) }}
                            @if(($p->type ?? 'REGULAR') !== 'REGULAR')<span class="ml-1 px-1.5 py-0.5 rounded text-[10px] font-semibold {{ $typeBadge[$p->type] ?? 'bg-gray-100 text-gray-700' }}">{{ $types[$p->type] ?? $p->type }}</span>@endif
                            <span class="block text-[11px] font-normal text-gray-400">{{ $fmtDate($p->start_date) }} – {{ $fmtDate($p->end_date) }}</span>
                        </td>
                        <td class="px-4 py-2 text-sm text-right text-gray-600">{{ number_format((int) $p->employee_count) }}</td>
                        <td class="px-4 py-2 text-sm text-right text-gray-600 whitespace-nowrap">{{ format_currency((float) $p->total_gross) }}</td>
                        <td class="px-4 py-2 text-sm text-right text-gray-600 whitespace-nowrap">{{ format_currency((float) $p->total_deductions) }}</td>
                        <td class="px-4 py-2 text-sm text-right font-semibold text-red-600 whitespace-nowrap">−{{ format_currency((float) $p->total_net) }}</td>
                        <td class="px-4 py-2 text-sm text-gray-500 whitespace-nowrap">
                            {{ $fmtDate($p->paid_at) }}
                            <span class="block text-[11px] text-gray-400">{{ $acctNames[$p->finance_account_id] ?? '' }}</span>
                        </td>
                        <td class="px-4 py-2 text-xs font-mono whitespace-nowrap">
                            @php $list = $cashTrx->get($p->id, collect()); @endphp
                            @if($list->isNotEmpty())
                            @foreach($list as $t)
                            <a href="{{ route('finance.transactions.index', ['search' => $t->trx_number]) }}" class="block text-blue-600 hover:underline" title="{{ $t->reference }} · {{ $t->category?->name }}">
                                {{ $t->trx_number }} <span class="font-sans text-[10px] {{ $t->type === 'income' ? 'text-green-600' : 'text-gray-400' }}">{{ $t->type === 'income' ? '+' : '−' }}{{ format_currency((float) $t->amount) }} {{ $t->category?->name }}</span>
                            </a>
                            @endforeach
                            @php $netCash = -\App\Http\Controllers\FinancePayrollController::signedTotal($list); @endphp
                            @if(abs($netCash - (float) $p->total_net) >= 0.5)
                            <span class="block font-sans text-[10px] text-red-600"><i class="fas fa-triangle-exclamation"></i> selisih {{ format_currency($netCash - (float) $p->total_net) }}</span>
                            @endif
                            @elseif($trx)
                            <a href="{{ route('finance.transactions.index', ['search' => $trx->trx_number]) }}" class="text-blue-600 hover:underline">{{ $trx->trx_number }}</a>
                            @else
                            <span class="text-gray-400">—</span>
                            @endif
                        </td>
                        <td class="px-4 py-2">
                            <div class="flex items-center justify-end gap-1">
                                <a href="{{ route('finance.payroll.transfer', $p) }}" class="p-1.5 text-gray-400 hover:text-green-700 rounded-lg hover:bg-green-50" title="CSV transfer bank"><i class="fas fa-file-csv text-xs"></i></a>
                                @if($hasHrShow)
                                <a href="{{ route('absensi.payroll.show', $p) }}" class="p-1.5 text-gray-400 hover:text-blue-600 rounded-lg hover:bg-blue-50" title="Detail slip (HR)"><i class="fas fa-eye text-xs"></i></a>
                                @endif
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="8" class="px-4 py-8 text-center text-gray-400">Belum ada gaji yang dibayar.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($paid->hasPages())
        <div class="px-4 py-3 border-t border-gray-100">{{ $paid->links() }}</div>
        @endif
    </div>
</div>

<script>
// Peringatan saldo kurang (tetap boleh bayar) + konfirmasi sebelum kirim.
document.querySelectorAll('.payroll-pay-form').forEach(function (form) {
    var net = parseFloat(form.dataset.net || '0');
    var sel = form.querySelector('.payroll-account');
    var warn = form.querySelector('.payroll-warn');
    var short = function () {
        var opt = sel && sel.options[sel.selectedIndex];
        if (!opt || !opt.value) return false;
        return parseFloat(opt.dataset.balance || '0') < net;
    };
    var refresh = function () { if (warn) warn.classList.toggle('hidden', !short()); };
    if (sel) { sel.addEventListener('change', refresh); refresh(); }
    form.addEventListener('submit', function (e) {
        var msg = 'Bayar gaji periode ' + form.dataset.label + '? Akan dibuat transaksi pengeluaran pada akun yang dipilih dan semua slip ditandai Dibayar.';
        if (short()) msg = 'PERINGATAN: saldo akun lebih kecil dari total neto.\n\n' + msg;
        if (!confirm(msg)) e.preventDefault();
    });
});
</script>
@endsection
