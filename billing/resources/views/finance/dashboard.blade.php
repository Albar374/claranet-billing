@extends('layouts.app')

@section('title', 'Dashboard Finance')

@section('content')
@php
    $maxTrend = max(1, collect($trend)->flatMap(fn($t) => [$t['income'], $t['expense']])->max());
    // Widget bisa diklik -> halaman tujuan terfilter periode yg sama. Cek akses spt sidebar.
    $roleCtx = app(\App\Services\DeveloperRoleContextService::class);
    $linkBypass = $roleCtx->canUseDeveloperBypass(auth()->user()) || auth()->user()->hasRole('Administrator');
    $canLink = fn (string $route) => Route::has($route) && ($linkBypass || $roleCtx->canAccessPermission(auth()->user(), $route));
    $period = ['from' => $month->copy()->startOfMonth()->toDateString(), 'to' => $month->copy()->endOfMonth()->toDateString()];
    $cardLink = 'block hover:shadow-md hover:-translate-y-0.5 transition cursor-pointer';
@endphp
<div class="space-y-6">

    {{-- Header --}}
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Dashboard Finance</h1>
            <p class="text-sm text-gray-500 mt-1">Ringkasan keuangan periode {{ $month->translatedFormat('F Y') }}</p>
        </div>
        <form method="GET" class="flex items-center gap-2">
            <input type="month" name="month" value="{{ $month->format('Y-m') }}"
                   class="border border-gray-300 rounded-lg px-3 py-2 text-sm" onchange="this.form.submit()">
            <a href="{{ route('finance.transactions.create') }}" class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-sm font-medium text-white" style="background:#1d4ed8">
                <i class="fas fa-plus"></i> Transaksi
            </a>
        </form>
    </div>

    {{-- KPI --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
        @if($canLink('finance.reports.pemasukan'))
        <a href="{{ route('finance.reports.pemasukan', $period) }}" title="Lihat laporan pemasukan periode ini" class="{{ $cardLink }} bg-white rounded-xl border border-gray-100 shadow-sm p-5">
            <div class="flex items-center justify-between">
                <p class="text-xs font-semibold text-gray-500 uppercase">Total Pemasukan</p>
                <span class="w-9 h-9 rounded-lg bg-green-50 text-green-600 flex items-center justify-center"><i class="fas fa-arrow-down"></i></span>
            </div>
            <p class="text-2xl font-bold text-gray-800 mt-2">{{ format_currency($totalIncome) }}</p>
            <p class="text-xs text-gray-400 mt-1">Invoice {{ format_currency($invoiceIncome) }} + lainnya {{ format_currency($otherIncome) }}</p>
        </a>
        @else
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5">
            <div class="flex items-center justify-between">
                <p class="text-xs font-semibold text-gray-500 uppercase">Total Pemasukan</p>
                <span class="w-9 h-9 rounded-lg bg-green-50 text-green-600 flex items-center justify-center"><i class="fas fa-arrow-down"></i></span>
            </div>
            <p class="text-2xl font-bold text-gray-800 mt-2">{{ format_currency($totalIncome) }}</p>
            <p class="text-xs text-gray-400 mt-1">Invoice {{ format_currency($invoiceIncome) }} + lainnya {{ format_currency($otherIncome) }}</p>
        </div>
        @endif
        @if($canLink('finance.transactions.index'))
        <a href="{{ route('finance.transactions.index', ['type' => 'expense'] + $period) }}" title="Lihat transaksi pengeluaran periode ini" class="{{ $cardLink }} bg-white rounded-xl border border-gray-100 shadow-sm p-5">
            <div class="flex items-center justify-between">
                <p class="text-xs font-semibold text-gray-500 uppercase">Total Pengeluaran</p>
                <span class="w-9 h-9 rounded-lg bg-red-50 text-red-600 flex items-center justify-center"><i class="fas fa-arrow-up"></i></span>
            </div>
            <p class="text-2xl font-bold text-gray-800 mt-2">{{ format_currency($expense) }}</p>
            <p class="text-xs text-gray-400 mt-1">Beban operasional periode ini</p>
        </a>
        @else
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5">
            <div class="flex items-center justify-between">
                <p class="text-xs font-semibold text-gray-500 uppercase">Total Pengeluaran</p>
                <span class="w-9 h-9 rounded-lg bg-red-50 text-red-600 flex items-center justify-center"><i class="fas fa-arrow-up"></i></span>
            </div>
            <p class="text-2xl font-bold text-gray-800 mt-2">{{ format_currency($expense) }}</p>
            <p class="text-xs text-gray-400 mt-1">Beban operasional periode ini</p>
        </div>
        @endif
        @if($canLink('finance.reports.laba-rugi'))
        <a href="{{ route('finance.reports.laba-rugi', $period) }}" title="Lihat laporan laba rugi periode ini" class="{{ $cardLink }} bg-white rounded-xl border border-gray-100 shadow-sm p-5">
            <div class="flex items-center justify-between">
                <p class="text-xs font-semibold text-gray-500 uppercase">Laba / Rugi Bersih</p>
                <span class="w-9 h-9 rounded-lg {{ $net >= 0 ? 'bg-blue-50 text-blue-600' : 'bg-red-50 text-red-600' }} flex items-center justify-center"><i class="fas fa-scale-balanced"></i></span>
            </div>
            <p class="text-2xl font-bold mt-2 {{ $net >= 0 ? 'text-blue-700' : 'text-red-600' }}">{{ format_currency($net) }}</p>
            <p class="text-xs text-gray-400 mt-1">Pemasukan − pengeluaran</p>
        </a>
        @else
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5">
            <div class="flex items-center justify-between">
                <p class="text-xs font-semibold text-gray-500 uppercase">Laba / Rugi Bersih</p>
                <span class="w-9 h-9 rounded-lg {{ $net >= 0 ? 'bg-blue-50 text-blue-600' : 'bg-red-50 text-red-600' }} flex items-center justify-center"><i class="fas fa-scale-balanced"></i></span>
            </div>
            <p class="text-2xl font-bold mt-2 {{ $net >= 0 ? 'text-blue-700' : 'text-red-600' }}">{{ format_currency($net) }}</p>
            <p class="text-xs text-gray-400 mt-1">Pemasukan − pengeluaran</p>
        </div>
        @endif
        @if($canLink('finance.accounts.index'))
        <a href="{{ route('finance.accounts.index') }}" title="Lihat akun kas & bank" class="{{ $cardLink }} bg-white rounded-xl border border-gray-100 shadow-sm p-5">
            <div class="flex items-center justify-between">
                <p class="text-xs font-semibold text-gray-500 uppercase">Total Saldo Kas</p>
                <span class="w-9 h-9 rounded-lg bg-indigo-50 text-indigo-600 flex items-center justify-center"><i class="fas fa-wallet"></i></span>
            </div>
            <p class="text-2xl font-bold text-gray-800 mt-2">{{ format_currency($totalCash) }}</p>
            <p class="text-xs text-gray-400 mt-1">{{ $accounts->count() }} akun aktif</p>
        </a>
        @else
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5">
            <div class="flex items-center justify-between">
                <p class="text-xs font-semibold text-gray-500 uppercase">Total Saldo Kas</p>
                <span class="w-9 h-9 rounded-lg bg-indigo-50 text-indigo-600 flex items-center justify-center"><i class="fas fa-wallet"></i></span>
            </div>
            <p class="text-2xl font-bold text-gray-800 mt-2">{{ format_currency($totalCash) }}</p>
            <p class="text-xs text-gray-400 mt-1">{{ $accounts->count() }} akun aktif</p>
        </div>
        @endif
    </div>

    {{-- Hutang vendor jatuh tempo (ringkas) --}}
    @if(!empty($billSummary) && $billSummary['open_count'] > 0)
    <div class="bg-white rounded-xl border {{ $billSummary['overdue_count'] > 0 ? 'border-red-200' : 'border-gray-100' }} shadow-sm px-5 py-3 flex flex-wrap items-center gap-x-6 gap-y-2 text-sm">
        <span class="inline-flex items-center gap-2 font-semibold text-gray-700"><i class="fas fa-file-invoice-dollar text-gray-400"></i> Hutang jatuh tempo</span>
        <a href="{{ route('finance.bills.index', ['due' => 'overdue']) }}" class="text-red-600 hover:underline">
            Lewat jatuh tempo: <strong>{{ format_currency($billSummary['overdue_total']) }}</strong> ({{ $billSummary['overdue_count'] }})
        </a>
        <a href="{{ route('finance.bills.index', ['due' => 'soon']) }}" class="text-amber-600 hover:underline">
            ≤ 7 hari: <strong>{{ format_currency($billSummary['due_soon_total']) }}</strong> ({{ $billSummary['due_soon_count'] }})
        </a>
        <a href="{{ route('finance.bills.index', ['due' => 'open']) }}" class="text-gray-500 hover:underline ml-auto">
            Total hutang {{ format_currency($billSummary['open_total']) }} <i class="fas fa-arrow-right text-[10px]"></i>
        </a>
    </div>
    @endif

    {{-- Gaji karyawan (ringkas) --}}
    @if(!empty($payrollSummary) && Route::has('finance.payroll.index'))
    @php $payBadge = ['DRAFT' => 'bg-gray-100 text-gray-600', 'APPROVED' => 'bg-amber-100 text-amber-700', 'PAID' => 'bg-green-100 text-green-700']; @endphp
    <div class="bg-white rounded-xl border {{ $payrollSummary['ready_count'] > 0 ? 'border-amber-200' : 'border-gray-100' }} shadow-sm px-5 py-3 flex flex-wrap items-center gap-x-6 gap-y-2 text-sm">
        <span class="inline-flex items-center gap-2 font-semibold text-gray-700"><i class="fas fa-money-check text-gray-400"></i> Gaji</span>
        <span class="text-gray-600">
            Periode terakhir {{ $payrollSummary['label'] }}
            <span class="px-2 py-0.5 rounded-full text-xs font-medium {{ $payBadge[$payrollSummary['status']] ?? 'bg-gray-100 text-gray-500' }}">{{ $payrollSummary['status_label'] }}</span>
            · neto <strong>{{ format_currency($payrollSummary['net']) }}</strong> ({{ $payrollSummary['employees'] }} karyawan)
        </span>
        @if($payrollSummary['ready_count'] > 0)
        <a href="{{ route('finance.payroll.index') }}" class="text-amber-600 hover:underline">
            Siap bayar: <strong>{{ format_currency($payrollSummary['ready_total']) }}</strong> ({{ $payrollSummary['ready_count'] }} periode)
        </a>
        @endif
        <a href="{{ route('finance.payroll.index') }}" class="text-gray-500 hover:underline ml-auto">
            Pembayaran gaji <i class="fas fa-arrow-right text-[10px]"></i>
        </a>
    </div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        {{-- Tren 6 bulan --}}
        <div class="lg:col-span-2 bg-white rounded-xl border border-gray-100 shadow-sm p-5">
            <h2 class="text-sm font-semibold text-gray-700 mb-4">Tren Pemasukan vs Pengeluaran (6 bulan)</h2>
            <div class="flex items-end gap-4 h-56">
                @foreach($trend as $t)
                <div class="flex-1 flex flex-col items-center justify-end gap-1 h-full">
                    <div class="w-full flex items-end justify-center gap-1 h-full">
                        <div class="w-1/2 rounded-t bg-green-400" style="height: {{ max(2, ($t['income']/$maxTrend)*100) }}%" title="Pemasukan {{ format_currency($t['income']) }}"></div>
                        <div class="w-1/2 rounded-t bg-red-400" style="height: {{ max(2, ($t['expense']/$maxTrend)*100) }}%" title="Pengeluaran {{ format_currency($t['expense']) }}"></div>
                    </div>
                    <span class="text-[10px] text-gray-400 mt-1 whitespace-nowrap">{{ $t['label'] }}</span>
                </div>
                @endforeach
            </div>
            <div class="flex items-center gap-4 mt-3 text-xs text-gray-500">
                <span class="inline-flex items-center gap-1"><span class="w-3 h-3 rounded bg-green-400"></span> Pemasukan</span>
                <span class="inline-flex items-center gap-1"><span class="w-3 h-3 rounded bg-red-400"></span> Pengeluaran</span>
            </div>
        </div>

        {{-- Saldo per akun --}}
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5">
            <h2 class="text-sm font-semibold text-gray-700 mb-4">@if($canLink('finance.accounts.index'))<a href="{{ route('finance.accounts.index') }}" class="hover:underline" title="Lihat akun kas & bank">Saldo per Akun</a>@else Saldo per Akun @endif</h2>
            <div class="space-y-3">
                @forelse($accounts as $acc)
                @php $accTag = $canLink('finance.transactions.index') ? 'a' : 'div'; @endphp
                <{{ $accTag }} @if($accTag === 'a') href="{{ route('finance.transactions.index', ['account_id' => $acc->id]) }}" title="Lihat transaksi {{ $acc->name }}" @endif class="flex items-center justify-between {{ $accTag === 'a' ? 'hover:bg-gray-50 rounded -mx-1 px-1' : '' }}">
                    <span class="inline-flex items-center gap-2 text-sm text-gray-700">
                        <i class="fas fa-{{ $acc->type === 'bank' ? 'building-columns' : ($acc->type === 'ewallet' ? 'mobile-screen' : 'money-bill-wave') }} text-gray-400"></i>
                        {{ $acc->name }}
                    </span>
                    <span class="text-sm font-semibold {{ $acc->current_balance < 0 ? 'text-red-600' : 'text-gray-800' }}">{{ format_currency($acc->current_balance) }}</span>
                </{{ $accTag }}>
                @empty
                <p class="text-sm text-gray-400">Belum ada akun kas.</p>
                @endforelse
            </div>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        {{-- Pengeluaran per kategori --}}
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5">
            <h2 class="text-sm font-semibold text-gray-700 mb-4">@if($canLink('finance.transactions.index'))<a href="{{ route('finance.transactions.index', ['type' => 'expense'] + $period) }}" class="hover:underline" title="Lihat transaksi pengeluaran periode ini">Pengeluaran per Kategori</a>@else Pengeluaran per Kategori @endif</h2>
            @php $maxCat = max(1, $expenseByCat->max('total') ?? 1); @endphp
            <div class="space-y-3">
                @forelse($expenseByCat as $c)
                @php $catTag = (!empty($c['id']) && $canLink('finance.transactions.index')) ? 'a' : 'div'; @endphp
                <{{ $catTag }} @if($catTag === 'a') href="{{ route('finance.transactions.index', ['type' => 'expense', 'category_id' => $c['id']] + $period) }}" title="Lihat pengeluaran {{ $c['name'] }}" @endif class="block {{ $catTag === 'a' ? 'hover:bg-gray-50 rounded -mx-1 px-1' : '' }}">
                    <div class="flex items-center justify-between text-sm mb-1">
                        <span class="text-gray-600">{{ $c['name'] }}</span>
                        <span class="font-medium text-gray-800">{{ format_currency($c['total']) }}</span>
                    </div>
                    <div class="w-full bg-gray-100 rounded-full h-2"><div class="h-2 rounded-full bg-red-400" style="width: {{ ($c['total']/$maxCat)*100 }}%"></div></div>
                </{{ $catTag }}>
                @empty
                <p class="text-sm text-gray-400">Belum ada pengeluaran bulan ini.</p>
                @endforelse
            </div>
        </div>

        {{-- Transaksi terbaru --}}
        <div class="lg:col-span-2 bg-white rounded-xl border border-gray-100 shadow-sm p-5">
            <div class="flex items-center justify-between mb-4">
                <h2 class="text-sm font-semibold text-gray-700">Transaksi Terbaru</h2>
                <a href="{{ route('finance.transactions.index') }}" class="text-xs text-blue-600 hover:underline">Lihat semua</a>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <tbody class="divide-y divide-gray-100">
                        @forelse($recent as $t)
                        <tr>
                            <td class="py-2 text-gray-400 text-xs whitespace-nowrap">{{ $t->trx_date->format('d/m') }}</td>
                            <td class="py-2">
                                <span class="text-gray-700">{{ $t->description ?: ($t->category->name ?? $t->type_label) }}</span>
                                <span class="block text-[11px] text-gray-400">{{ $t->account->name ?? '' }}@if($t->type==='transfer') → {{ $t->toAccount->name ?? '' }}@endif</span>
                            </td>
                            <td class="py-2 text-right font-semibold whitespace-nowrap text-{{ $t->type_color }}-600">
                                {{ $t->type === 'expense' ? '−' : ($t->type === 'income' ? '+' : '') }}{{ format_currency($t->amount) }}
                            </td>
                        </tr>
                        @empty
                        <tr><td class="py-6 text-center text-gray-400">Belum ada transaksi.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

</div>
@endsection
