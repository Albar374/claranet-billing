@extends('layouts.reseller-portal')
@section('title', 'Saldo & Pencairan')
@section('header', 'Saldo & Pencairan')

@section('content')
@php
    $monthOptions = [];
    $cursor = now()->startOfMonth();
    for ($i = 0; $i < 24; $i++) {
        $monthOptions[] = ['value' => $cursor->format('Y-m'), 'label' => $cursor->locale('id')->isoFormat('MMMM YYYY')];
        $cursor->subMonth();
    }
    $year = now()->year;
    $now = now();
    $presets = [
        ['label' => 'Bulan Ini', 'from' => $now->format('Y-m'),                               'to' => $now->format('Y-m')],
        ['label' => '3 Bulan',   'from' => $now->copy()->subMonths(2)->format('Y-m'),          'to' => $now->format('Y-m')],
        ['label' => '6 Bulan',   'from' => $now->copy()->subMonths(5)->format('Y-m'),          'to' => $now->format('Y-m')],
        ['label' => 'Q1 '.$year, 'from' => $year.'-01',                                       'to' => $year.'-03'],
        ['label' => 'Q2 '.$year, 'from' => $year.'-04',                                       'to' => $year.'-06'],
        ['label' => 'Q3 '.$year, 'from' => $year.'-07',                                       'to' => $year.'-09'],
        ['label' => 'Q4 '.$year, 'from' => $year.'-10',                                       'to' => $year.'-12'],
    ];
    $hasDeductions = collect($deductionAmounts)->filter(fn($v) => $v !== null)->isNotEmpty();
    $pctSisa = $periodRevenue > 0 ? round($periodNetAfterDeduction / $periodRevenue * 100, 1) : 0;
    // Max gross = saldo penuh; net diterima setelah potong PPh 21 ditampilkan sebagai info.
    // Selalu di-set agar JS @push('scripts') tidak error saat form disembunyikan
    // (mis. ada pending atau saldo 0).
    $netMax = (int) floor($saldo * (100 - $pph21Percent) / 100);
@endphp

<div class="space-y-5">

    {{-- Header --}}
    <div class="flex items-center justify-between flex-wrap gap-2">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Saldo & Pencairan</h1>
            <p class="text-gray-500 text-sm mt-0.5">
                Periode:
                <span class="font-medium text-gray-700">
                    @if ($monthFrom === $monthTo)
                        {{ $start->locale('id')->isoFormat('MMMM YYYY') }}
                    @else
                        {{ $start->locale('id')->isoFormat('MMMM YYYY') }} &ndash; {{ $end->locale('id')->isoFormat('MMMM YYYY') }}
                    @endif
                </span>
            </p>
        </div>
        <a href="{{ route('reseller.saldo') }}"
           class="px-3 py-2 text-sm text-gray-500 hover:text-gray-700 border border-gray-300 rounded-lg hover:bg-gray-50">
            <i class="fas fa-rotate-left mr-1"></i> Reset Filter
        </a>
    </div>

    @if(session('success'))
    <div class="bg-green-50 border border-green-200 text-green-700 px-4 py-2.5 rounded-xl text-sm flex items-center gap-2">
        <i class="fas fa-check-circle"></i> {{ session('success') }}
    </div>
    @endif
    @if(session('error'))
    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-2.5 rounded-xl text-sm flex items-center gap-2">
        <i class="fas fa-circle-exclamation"></i> {{ session('error') }}
    </div>
    @endif

    @if($r->isSetoran())
    <div class="bg-indigo-50 border border-indigo-200 text-indigo-800 px-4 py-3 rounded-xl text-sm flex items-start gap-3">
        <i class="fas fa-building-columns mt-0.5 text-indigo-500"></i>
        <div class="flex-1">
            <p class="font-semibold">
                Mode Setoran aktif{{ $r->revenue_mode_changed_at ? ' sejak ' . \Carbon\Carbon::parse($r->revenue_mode_changed_at)->locale('id')->isoFormat('D MMMM YYYY') : '' }}
                — saldo di bawah hanya dari periode Bagi Hasil.
            </p>
            <p class="text-xs text-indigo-700 mt-0.5">Pembayaran pelanggan selama mode Setoran tidak menambah saldo komisi; bagian ISP disetorkan melalui halaman Setoran.</p>
        </div>
        <a href="{{ route('reseller.setoran') }}" class="shrink-0 px-3 py-1.5 text-xs font-medium bg-indigo-600 text-white rounded-lg hover:bg-indigo-700 transition">
            <i class="fas fa-paper-plane mr-1"></i> Buka Setoran
        </a>
    </div>
    @endif

    {{-- Filter --}}
    <form method="GET" x-data="{ from: '{{ $monthFrom }}', to: '{{ $monthTo }}' }"
          class="bg-white border border-gray-200 rounded-xl p-4 space-y-3 shadow-sm">
        <div class="flex flex-wrap gap-2">
            <span class="text-xs text-gray-400 self-center mr-1">Cepat:</span>
            @foreach ($presets as $p)
            <button type="button"
                    @click="from = '{{ $p['from'] }}'; to = '{{ $p['to'] }}'; $nextTick(() => $el.closest('form').submit())"
                    class="px-3 py-1 text-xs rounded-full border transition-colors
                           {{ ($monthFrom === $p['from'] && $monthTo === $p['to'])
                              ? 'bg-blue-600 text-white border-blue-600'
                              : 'border-gray-300 text-gray-600 hover:border-blue-400 hover:text-blue-600' }}">
                {{ $p['label'] }}
            </button>
            @endforeach
        </div>
        <div class="flex flex-wrap items-end gap-3">
            <div class="flex flex-col gap-1">
                <label class="text-xs text-gray-500 font-medium">Dari</label>
                <select name="month_from" x-model="from" class="px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white">
                    @foreach ($monthOptions as $opt)
                        <option value="{{ $opt['value'] }}">{{ $opt['label'] }}</option>
                    @endforeach
                </select>
            </div>
            <div class="flex flex-col gap-1">
                <label class="text-xs text-gray-500 font-medium">Sampai</label>
                <select name="month_to" x-model="to" class="px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white">
                    @foreach ($monthOptions as $opt)
                        <option value="{{ $opt['value'] }}">{{ $opt['label'] }}</option>
                    @endforeach
                </select>
            </div>
            <button class="px-4 py-2 bg-blue-600 text-white text-sm rounded-lg hover:bg-blue-700 self-end transition-colors">
                <i class="fas fa-filter mr-1"></i> Terapkan
            </button>
        </div>
    </form>

    {{-- Stats ringkasan periode --}}
    <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4 flex items-center gap-3">
            <div class="w-10 h-10 rounded-xl bg-blue-100 text-blue-600 flex items-center justify-center shrink-0">
                <i class="fas fa-file-invoice"></i>
            </div>
            <div>
                <p class="text-xs text-gray-500">Invoice Lunas</p>
                <p class="text-xl font-bold text-gray-800">{{ number_format($periodInvoices) }}</p>
            </div>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4 flex items-center gap-3">
            <div class="w-10 h-10 rounded-xl bg-green-100 text-green-600 flex items-center justify-center shrink-0">
                <i class="fas fa-money-bill-wave"></i>
            </div>
            <div>
                <p class="text-xs text-gray-500">Total Pendapatan</p>
                <p class="text-lg font-bold text-green-600 font-mono">Rp {{ number_format($periodRevenue, 0, ',', '.') }}</p>
            </div>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4 flex items-center gap-3">
            <div class="w-10 h-10 rounded-xl bg-orange-100 text-orange-600 flex items-center justify-center shrink-0">
                <i class="fas fa-minus-circle"></i>
            </div>
            <div>
                <p class="text-xs text-gray-500">Total Beban</p>
                <p class="text-lg font-bold text-orange-600 font-mono">Rp {{ number_format($periodGovTotal + $periodTotalDeduction, 0, ',', '.') }}</p>
            </div>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4 flex items-center gap-3">
            <div class="w-10 h-10 rounded-xl bg-emerald-100 text-emerald-600 flex items-center justify-center shrink-0">
                <i class="fas fa-hand-holding-usd"></i>
            </div>
            <div>
                <p class="text-xs text-gray-500">Komisi Bersih</p>
                <p class="text-lg font-bold text-emerald-600 font-mono">Rp {{ number_format($periodNetAfterDeduction, 0, ',', '.') }}</p>
            </div>
        </div>
    </div>

    {{-- Kartu rincian (split dua kolom) --}}
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden flex flex-col sm:flex-row">

        {{-- Panel kiri: identitas + komisi bersih (theme: emerald light) --}}
        <div class="sm:w-56 bg-gradient-to-b from-emerald-50 to-teal-50 border-b sm:border-b-0 sm:border-r border-emerald-100 flex flex-col justify-between p-5 shrink-0">
            <div>
                <div class="flex items-start justify-between gap-1 mb-1">
                    <p class="font-bold text-base text-gray-800 leading-tight">{{ $r->name }}</p>
                    @if ($r->is_active)
                        <span class="inline-flex items-center px-1.5 py-0.5 text-[10px] rounded-full bg-green-100 text-green-700 border border-green-200 shrink-0 mt-0.5">Aktif</span>
                    @else
                        <span class="inline-flex items-center px-1.5 py-0.5 text-[10px] rounded-full bg-gray-100 text-gray-500 border border-gray-200 shrink-0 mt-0.5">Nonaktif</span>
                    @endif
                </div>
                <p class="text-xs text-gray-500 mt-2">
                    <i class="fas fa-file-invoice mr-1 text-blue-500"></i>
                    {{ number_format($periodInvoices) }} invoice lunas
                </p>
            </div>
            <div class="mt-5">
                <p class="text-[10px] uppercase tracking-wider text-emerald-700 font-semibold mb-1">Komisi Bersih Periode</p>
                <p class="text-xl font-bold text-emerald-700 font-mono leading-tight">
                    Rp {{ number_format($periodNetAfterDeduction, 0, ',', '.') }}
                </p>
                <div class="mt-2 w-full bg-emerald-100 rounded-full h-1.5">
                    <div class="bg-emerald-500 h-1.5 rounded-full transition-all" style="width: {{ $pctSisa }}%"></div>
                </div>
                <p class="text-[10px] text-gray-500 mt-1">{{ $pctSisa }}% dari pendapatan</p>
            </div>
        </div>

        {{-- Panel kanan: rincian potongan --}}
        <div class="flex-1 min-w-0 p-5 text-sm">
            <div class="flex items-center justify-between py-1.5 border-b border-gray-100">
                <span class="text-gray-500">Pendapatan Bruto</span>
                <span class="font-mono font-medium text-gray-800">Rp {{ number_format($periodRevenue, 0, ',', '.') }}</span>
            </div>
            <div class="flex items-center justify-between py-1.5 border-b border-gray-100">
                <span class="text-gray-400 pl-3 text-xs flex items-center gap-1">
                    <span class="w-3 h-px bg-red-300 inline-block"></span> PPN {{ rtrim(rtrim(number_format($ppnPercent, 2, ',', '.'), '0'), ',') }}%
                </span>
                <span class="font-mono text-red-500 text-xs">(Rp {{ number_format($periodPpn, 0, ',', '.') }})</span>
            </div>
            <div class="flex items-center justify-between py-1.5 border-b border-dashed border-gray-200 bg-gray-50 -mx-5 px-5">
                <span class="text-gray-600 text-xs font-medium">Setelah PPN</span>
                <span class="font-mono text-gray-700 text-xs">Rp {{ number_format($periodAfterPpn, 0, ',', '.') }}</span>
            </div>

            {{-- Beban pemerintah (paten) — USO, BHP, PPh 25 --}}
            @foreach ($periodGovLines as $g)
            <div class="flex items-center justify-between py-1.5 border-b border-gray-100">
                <span class="text-gray-400 pl-3 text-xs flex items-center gap-1">
                    <span class="w-3 h-px bg-rose-300 inline-block"></span>
                    {{ $g['name'] }} <span class="text-gray-300">{{ rtrim(rtrim(number_format($g['percent'], 2, ',', '.'), '0'), ',') }}%</span>
                </span>
                <span class="font-mono text-rose-500 text-xs">(Rp {{ number_format($g['amount'], 0, ',', '.') }})</span>
            </div>
            @endforeach
            <div class="flex items-center justify-between py-1.5 border-b border-dashed border-gray-200 bg-gray-50 -mx-5 px-5">
                <span class="text-gray-600 text-xs font-medium">Setelah Beban Pemerintah</span>
                <span class="font-mono text-gray-700 text-xs">Rp {{ number_format($periodAfterGov, 0, ',', '.') }}</span>
            </div>

            {{-- Beban reseller (commission deductions) --}}
            @if ($hasDeductions)
                @foreach ($allDeductions as $ded)
                    @if ($deductionAmounts[$ded->id] !== null)
                    <div class="flex items-center justify-between py-1.5 border-b border-gray-100">
                        <span class="text-gray-400 pl-3 text-xs flex items-center gap-1">
                            <span class="w-3 h-px bg-orange-300 inline-block"></span>
                            {{ $ded->name }} <span class="text-gray-300">{{ rtrim(rtrim(number_format($ded->percent, 2, ',', '.'), '0'), ',') }}%</span>
                        </span>
                        <span class="font-mono text-orange-500 text-xs">(Rp {{ number_format($deductionAmounts[$ded->id], 0, ',', '.') }})</span>
                    </div>
                    @endif
                @endforeach
            @else
                <div class="py-1.5 border-b border-gray-100">
                    <span class="text-gray-300 text-xs pl-3 italic">Tidak ada beban tambahan</span>
                </div>
            @endif

            <div class="flex items-center justify-between pt-3 mt-1">
                <span class="font-bold text-gray-800">Komisi Bersih Periode</span>
                <span class="font-mono font-bold text-emerald-700 text-base">Rp {{ number_format($periodNetAfterDeduction, 0, ',', '.') }}</span>
            </div>
            @if ($pph21Percent > 0)
            <p class="text-[11px] text-gray-400 text-right mt-1">
                <i class="fas fa-info-circle mr-0.5"></i> PPh 21 {{ rtrim(rtrim(number_format($pph21Percent, 2, ',', '.'), '0'), ',') }}% dipotong saat pencairan.
            </p>
            @endif
        </div>
    </div>

    {{-- Rekapitulasi periode --}}
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="px-5 py-3 border-b border-gray-100 bg-gray-50">
            <p class="text-xs text-gray-500 uppercase font-semibold tracking-wider">
                <i class="fas fa-chart-line text-blue-500 mr-1"></i>
                Rekapitulasi
                @if ($monthFrom === $monthTo)
                    {{ $start->locale('id')->isoFormat('MMMM YYYY') }}
                @else
                    {{ $start->locale('id')->isoFormat('MMMM YYYY') }} &ndash; {{ $end->locale('id')->isoFormat('MMMM YYYY') }}
                @endif
            </p>
        </div>
        <div class="grid grid-cols-2 md:grid-cols-4 gap-0 divide-x divide-y md:divide-y-0 divide-gray-100">
            <div class="p-4">
                <p class="text-xs text-gray-500 mb-1">Invoice Lunas</p>
                <p class="text-2xl font-bold text-blue-700">{{ number_format($periodInvoices) }}</p>
            </div>
            <div class="p-4">
                <p class="text-xs text-gray-500 mb-1">Total Pendapatan</p>
                <p class="text-lg font-bold text-green-700 font-mono">Rp {{ number_format($periodRevenue, 0, ',', '.') }}</p>
                <p class="text-[10px] text-gray-400 font-mono mt-0.5">Setelah PPN: Rp {{ number_format($periodAfterPpn, 0, ',', '.') }}</p>
            </div>
            <div class="p-4">
                <p class="text-xs text-gray-500 mb-1">Total Beban</p>
                <p class="text-lg font-bold text-orange-600 font-mono">Rp {{ number_format($periodGovTotal + $periodTotalDeduction, 0, ',', '.') }}</p>
                <p class="text-[10px] text-gray-400 font-mono mt-0.5">inc. Gov: Rp {{ number_format($periodGovTotal, 0, ',', '.') }}</p>
            </div>
            <div class="p-4">
                <p class="text-xs text-gray-500 mb-1">Komisi Bersih</p>
                <p class="text-2xl font-bold text-emerald-700 font-mono">Rp {{ number_format($periodNetAfterDeduction, 0, ',', '.') }}</p>
                @if ($pph21Percent > 0)
                <p class="text-[10px] text-gray-400 font-mono mt-0.5">PPh 21 dipotong saat pencairan</p>
                @endif
            </div>
        </div>
    </div>

    {{-- Riwayat Pencairan periode (dengan pagination) --}}
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="px-5 py-3 border-b border-gray-200 flex items-center justify-between">
            <h2 class="font-semibold text-gray-800 flex items-center gap-2">
                <i class="fas fa-clock-rotate-left text-blue-500"></i> Riwayat Pencairan Periode Ini
            </h2>
            <span class="text-xs text-gray-500">
                {{ $periodWithdrawals->total() }} pencairan &middot;
                total <span class="font-semibold text-blue-700">Rp {{ number_format($periodWithdrawn, 0, ',', '.') }}</span>
            </span>
        </div>

        @if ($periodWithdrawals->isEmpty())
        <div class="py-10 text-center text-gray-400">
            <i class="fas fa-clock-rotate-left text-3xl mb-2 block opacity-30"></i>
            <p class="text-sm">Tidak ada pencairan pada periode ini.</p>
        </div>
        @else
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 border-b border-gray-200">
                    <tr>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Tanggal</th>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Keterangan</th>
                        <th class="px-4 py-2 text-right text-xs font-semibold text-gray-500 uppercase">Jumlah</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach ($periodWithdrawals as $wd)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-2.5 text-gray-600 whitespace-nowrap">
                            {{ \Carbon\Carbon::parse($wd->approved_at)->locale('id')->isoFormat('D MMM YYYY') }}
                        </td>
                        <td class="px-4 py-2.5 text-gray-500 text-xs max-w-xs truncate">{{ $wd->notes ?: '—' }}</td>
                        <td class="px-4 py-2.5 text-right">
                            <span class="font-mono font-bold text-green-700">Rp {{ number_format($wd->net_amount ?: $wd->amount, 0, ',', '.') }}</span>
                            <div class="text-[10px] text-gray-400">diterima</div>
                            @if($wd->pph21_amount > 0)
                            <div class="text-xs text-gray-500 font-mono">Gross: Rp {{ number_format($wd->amount, 0, ',', '.') }}</div>
                            <div class="text-xs text-purple-600 font-mono">PPh 21: Rp {{ number_format($wd->pph21_amount, 0, ',', '.') }}</div>
                            @endif
                        </td>
                    </tr>
                    @endforeach
                </tbody>
                <tfoot class="bg-gray-50 border-t border-gray-200">
                    <tr>
                        <td colspan="2" class="px-4 py-2.5 text-right text-xs font-semibold text-gray-500 uppercase">Total Periode</td>
                        <td class="px-4 py-2.5 text-right font-mono font-bold text-blue-700">
                            Rp {{ number_format($periodWithdrawn, 0, ',', '.') }}
                        </td>
                    </tr>
                </tfoot>
            </table>
        </div>
        @if ($periodWithdrawals->hasPages())
        <div class="px-4 py-3 border-t border-gray-100">
            {{ $periodWithdrawals->links() }}
        </div>
        @endif
        @endif
    </div>

    {{-- Saldo Belum Dicairkan — global (semua waktu, tidak terpengaruh filter) --}}
    <div class="bg-white rounded-xl border border-amber-200 shadow-sm overflow-hidden">
        <div class="px-5 py-3 border-b border-amber-100 bg-amber-50/50 flex items-center gap-2">
            <i class="fas fa-globe text-amber-500 text-xs"></i>
            <span class="text-xs text-amber-700 uppercase font-semibold tracking-wider">Akumulasi Semua Waktu</span>
            <span class="ml-auto text-[10px] text-amber-600 bg-white border border-amber-200 px-2 py-0.5 rounded-full">Tidak terpengaruh filter periode</span>
        </div>
        <div class="bg-gradient-to-r from-amber-50 to-yellow-50 px-5 py-5 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div>
                <p class="text-xs text-amber-700 uppercase font-semibold tracking-wider mb-1.5">
                    <i class="fas fa-coins mr-1"></i> Saldo Belum Dicairkan
                </p>
                <p class="text-xs text-gray-600">
                    Komisi bersih akumulasi <span class="text-gray-800 font-mono font-medium">Rp {{ number_format($allNet, 0, ',', '.') }}</span>
                </p>
                <p class="text-xs text-gray-600">
                    &minus; Total dicairkan <span class="text-gray-800 font-mono font-medium">Rp {{ number_format($allWithdrawn, 0, ',', '.') }}</span>
                </p>
                @if($pph21Percent > 0)
                <p class="text-xs text-purple-600 mt-1.5 flex items-center gap-1">
                    <i class="fas fa-info-circle"></i> PPH 21 {{ rtrim(rtrim(number_format($pph21Percent, 2, ',', '.'), '0'), ',') }}% dipotong saat pencairan
                </p>
                @endif
            </div>
            <div class="text-right">
                <p class="text-[10px] {{ $saldo < 0 ? 'text-red-600' : 'text-amber-600' }} uppercase tracking-wider font-semibold mb-1">{{ $saldo < 0 ? 'Kelebihan Pencairan' : 'Total' }}</p>
                <p class="text-4xl font-extrabold {{ $saldo < 0 ? 'text-red-600' : 'text-amber-600' }} font-mono tracking-tight whitespace-nowrap leading-none">
                    Rp {{ number_format($saldo, 0, ',', '.') }}
                </p>
            </div>
        </div>
    </div>

    {{-- Form Pengajuan Pencairan --}}
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-6 max-w-2xl">
        <div class="flex items-start justify-between gap-3 mb-1">
            <div>
                <h3 class="font-semibold text-gray-800 text-base">Ajukan Pencairan</h3>
                <p class="text-xs text-gray-400 mt-0.5">Saldo yang dapat dicairkan berdasarkan akumulasi semua periode.</p>
            </div>
            <div class="shrink-0 text-right">
                <p class="text-xs text-gray-400">Saldo tersedia</p>
                <p class="text-xl font-extrabold {{ $saldo < 0 ? 'text-red-600' : 'text-amber-600' }} font-mono leading-tight">Rp {{ number_format($saldo, 0, ',', '.') }}</p>
            </div>
        </div>

        @if(!empty($pendingWithdrawal))
        @php
            $isProcessing = $pendingWithdrawal->status === 'processing';
            $boxColor     = $isProcessing ? 'blue' : 'amber';
        @endphp
        <div class="rounded-xl border border-{{ $boxColor }}-200 bg-{{ $boxColor }}-50 p-4 flex items-start gap-3">
            <i class="fas fa-{{ $isProcessing ? 'spinner' : 'clock' }} text-{{ $boxColor }}-500 text-lg mt-0.5"></i>
            <div class="flex-1 text-sm">
                <p class="font-semibold text-{{ $boxColor }}-800">
                    @if($isProcessing)
                        Pencairan Sedang Di Proses Admin
                    @else
                        Pencairan Sedang Menunggu Persetujuan
                    @endif
                </p>
                <p class="text-{{ $boxColor }}-700 mt-0.5">
                    Anda mengajukan <span class="font-mono font-semibold">Rp {{ number_format($pendingWithdrawal->amount, 0, ',', '.') }}</span>
                    pada {{ $pendingWithdrawal->created_at->locale('id')->isoFormat('D MMMM YYYY, HH:mm') }}.
                </p>
                <p class="text-xs text-{{ $boxColor }}-600 mt-1">
                    @if($isProcessing)
                        Pencairan ini sedang diproses admin — Anda <strong>tidak bisa membatalkan/mengubah</strong> sampai selesai.
                    @else
                        Untuk mengajukan pencairan baru, batalkan dulu yang lama dari halaman Riwayat Pencairan.
                    @endif
                </p>
                <div class="mt-3 flex flex-wrap gap-2">
                    <a href="{{ route('reseller.withdrawals') }}"
                       class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-white border border-{{ $boxColor }}-300 text-{{ $boxColor }}-700 text-xs font-medium rounded-lg hover:bg-{{ $boxColor }}-100">
                        <i class="fas fa-clock-rotate-left"></i> Lihat Riwayat
                    </a>
                    @if(!$isProcessing)
                    <form method="POST" action="{{ route('reseller.saldo.cancel', $pendingWithdrawal) }}"
                          onsubmit="return confirm('Batalkan permintaan pencairan ini?')">
                        @csrf
                        @method('DELETE')
                        <button type="submit"
                                class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-red-600 text-white text-xs font-medium rounded-lg hover:bg-red-700">
                            <i class="fas fa-trash-can"></i> Batalkan Pencairan
                        </button>
                    </form>
                    @endif
                </div>
            </div>
        </div>
        @elseif($saldo < 0)
        <div class="rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-700">
            <p class="font-semibold flex items-center gap-1.5"><i class="fas fa-triangle-exclamation"></i> Kelebihan pencairan Rp {{ number_format(abs($saldo), 0, ',', '.') }}</p>
            <p class="text-xs text-red-600 mt-1">Ada pembayaran invoice yang dibatalkan setelah dana dicairkan, sehingga komisi Anda berkurang di bawah total yang sudah dicairkan. Pencairan baru dapat diajukan setelah komisi berikutnya menutup kekurangan ini.</p>
        </div>
        @elseif($saldo == 0)
        <div class="text-center py-6 text-sm text-gray-400">
            <i class="fas fa-wallet text-3xl mb-2 block opacity-40"></i>
            Saldo belum tersedia untuk dicairkan.
        </div>
        @else
        <form id="wd-form" method="POST" action="{{ route('reseller.saldo.store') }}" class="space-y-4"
              onsubmit="return wdLockSubmit(this)">
            @csrf

            <div>
                <div class="flex items-center justify-between mb-1.5">
                    <label class="text-sm font-medium text-gray-600">
                        Nominal Pencairan (Rp)
                        @if ($pph21Percent > 0)
                        <span class="text-xs text-gray-400 font-normal">— sebelum potong PPh 21</span>
                        @endif
                    </label>
                    <button type="button" onclick="setWdMax()"
                            class="px-2.5 py-1 text-xs font-medium bg-blue-100 text-blue-700 rounded-full hover:bg-blue-200 transition-colors">
                        <i class="fas fa-maximize text-[10px] mr-0.5"></i> Maksimal
                    </button>
                </div>
                <input type="number" name="amount" id="wd-amount" min="1" max="{{ $saldo }}" step="1" required
                       placeholder="0" oninput="calcNet(this.value)"
                       class="w-full px-4 py-3 border border-gray-300 rounded-xl text-base font-mono text-right focus:outline-none focus:ring-2 focus:ring-blue-500 bg-gray-50">
                <p class="text-xs text-gray-400 mt-1.5">
                    <i class="fas fa-info-circle"></i>
                    Maksimal pencairan: <span class="font-mono text-gray-600">Rp {{ number_format($saldo, 0, ',', '.') }}</span>
                </p>
            </div>

            {{-- Rincian potongan — muncul saat user mengetik --}}
            <div id="wd-pph-box" class="hidden rounded-xl border border-gray-200 overflow-hidden text-sm">
                <div class="bg-gray-50 px-4 py-2 border-b border-gray-200">
                    <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide">Rincian Pencairan</p>
                </div>
                <div class="divide-y divide-gray-100">
                    <div class="flex items-center justify-between px-4 py-2.5 text-gray-700 bg-gray-50">
                        <span class="flex items-center gap-1.5">
                            <i class="fas fa-wallet text-xs text-gray-400"></i>
                            Nominal pencairan
                        </span>
                        <span id="wd-gross-amount" class="font-mono font-medium"></span>
                    </div>
                    @if ($pph21Percent > 0)
                    <div class="flex items-center justify-between px-4 py-2.5 text-purple-700 bg-purple-50/50">
                        <span class="flex items-center gap-1.5">
                            <i class="fas fa-minus-circle text-xs text-purple-400"></i>
                            PPh 21 ({{ rtrim(rtrim(number_format($pph21Percent, 2, ',', '.'), '0'), ',') }}%) — dipotong
                        </span>
                        <span id="wd-pph-amount" class="font-mono font-semibold"></span>
                    </div>
                    @endif
                    <div class="flex items-center justify-between px-4 py-3 bg-green-50 font-semibold">
                        <span class="text-gray-800 flex items-center gap-1.5">
                            <i class="fas fa-hand-holding-dollar text-green-500 text-xs"></i>
                            Dana diterima bersih
                        </span>
                        <span id="wd-net-amount" class="font-mono text-green-700 text-base"></span>
                    </div>
                </div>
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-600 mb-1.5">Catatan</label>
                <textarea name="notes" rows="2" maxlength="500"
                          class="w-full px-3 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                          placeholder="Nomor rekening, nama bank, atau keterangan lainnya..."></textarea>
            </div>
            <button type="submit" id="wd-submit-btn"
                    class="w-full px-4 py-3 bg-blue-600 text-white text-sm font-semibold rounded-xl hover:bg-blue-700 transition-colors flex items-center justify-center gap-2 disabled:bg-blue-300 disabled:cursor-not-allowed">
                <span id="wd-submit-label" class="inline-flex items-center gap-2">
                    <i class="fas fa-paper-plane"></i> Ajukan Pencairan
                </span>
                <span id="wd-submit-loading" class="hidden inline-flex items-center gap-2">
                    <i class="fas fa-spinner fa-spin"></i> Memproses...
                </span>
            </button>
        </form>
        @endif
    </div>

</div>
@endsection

@push('scripts')
<script>
var WD_MAX_GROSS = {{ (int) ($saldo ?? 0) }};
var PPH_PCT      = {{ (float) ($pph21Percent ?? 0) }};

function setWdMax() {
    var el = document.getElementById('wd-amount');
    if (!el) return;
    el.value = WD_MAX_GROSS;
    calcNet(WD_MAX_GROSS);
}

// Cegah double-submit: setelah submit pertama, tombol disable + label berubah.
// Reset otomatis kalau halaman di-restore via tombol back/forward browser.
var _wdSubmitting = false;
function wdLockSubmit(form) {
    if (_wdSubmitting) return false;
    _wdSubmitting = true;
    var btn   = document.getElementById('wd-submit-btn');
    var lbl   = document.getElementById('wd-submit-label');
    var ld    = document.getElementById('wd-submit-loading');
    if (btn) btn.disabled = true;
    if (lbl) lbl.classList.add('hidden');
    if (ld)  ld.classList.remove('hidden');
    return true;
}
window.addEventListener('pageshow', function(e) {
    if (e.persisted) {
        _wdSubmitting = false;
        var btn = document.getElementById('wd-submit-btn');
        var lbl = document.getElementById('wd-submit-label');
        var ld  = document.getElementById('wd-submit-loading');
        if (btn) btn.disabled = false;
        if (lbl) lbl.classList.remove('hidden');
        if (ld)  ld.classList.add('hidden');
    }
});

// Reseller input = GROSS (nominal pencairan dari saldo). Hitung PPh 21 & net diterima.
// Nominal gross ini yang dikirim ke server (field name="amount") dan akan
// mengurangi saldo secara penuh. PPh 21 dihitung ulang oleh model saat record dibuat.
function calcNet(val) {
    var gross = parseFloat(val) || 0;
    var box   = document.getElementById('wd-pph-box');
    if (gross <= 0) {
        box.classList.add('hidden');
        return;
    }
    var pph = PPH_PCT > 0 ? Math.round(gross * PPH_PCT / 100) : 0;
    var net = gross - pph;
    var fmt = function (n) { return 'Rp ' + n.toLocaleString('id-ID'); };
    document.getElementById('wd-gross-amount').textContent = fmt(gross);
    if (document.getElementById('wd-pph-amount'))
        document.getElementById('wd-pph-amount').textContent = '−' + fmt(pph);
    document.getElementById('wd-net-amount').textContent = fmt(net);
    box.classList.remove('hidden');
}
</script>
@endpush
