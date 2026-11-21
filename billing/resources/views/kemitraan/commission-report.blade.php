@extends('layouts.app')
@section('title', 'Laporan Bagi Hasil Reseller')
@section('breadcrumb')
<a href="#" class="text-gray-400 hover:text-gray-600"><i class="fas fa-handshake mr-1"></i> Kemitraan</a>
<span class="mx-1 text-gray-300">/</span>
<span class="text-gray-700">Laporan Bagi Hasil</span>
@endsection

@section('content')
<div class="space-y-5">

    {{-- Header --}}
    <div class="space-y-3">
        <div class="flex items-center justify-between flex-wrap gap-2">
            <div>
                <h1 class="text-2xl font-bold text-gray-800">Laporan Bagi Hasil Reseller</h1>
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
            <a href="{{ route('kemitraan.commission-report') }}"
               class="px-3 py-2 text-sm text-gray-500 hover:text-gray-700 border border-gray-300 rounded-lg hover:bg-gray-50">
                <i class="fas fa-rotate-left mr-1"></i> Reset Filter
            </a>
        </div>

        @php
            $monthOptions = [];
            $cursor = now()->startOfMonth();
            for ($i = 0; $i < 24; $i++) {
                $monthOptions[] = ['value' => $cursor->format('Y-m'), 'label' => $cursor->locale('id')->isoFormat('MMMM YYYY')];
                $cursor->subMonth();
            }
            $year = now()->year;
            $presets = [
                ['label' => 'Bulan Ini',  'from' => now()->format('Y-m'),                            'to' => now()->format('Y-m')],
                ['label' => '3 Bulan',    'from' => now()->subMonths(2)->format('Y-m'),               'to' => now()->format('Y-m')],
                ['label' => '6 Bulan',    'from' => now()->subMonths(5)->format('Y-m'),               'to' => now()->format('Y-m')],
                ['label' => 'Q1 ' . $year, 'from' => $year . '-01',                                  'to' => $year . '-03'],
                ['label' => 'Q2 ' . $year, 'from' => $year . '-04',                                  'to' => $year . '-06'],
                ['label' => 'Q3 ' . $year, 'from' => $year . '-07',                                  'to' => $year . '-09'],
                ['label' => 'Q4 ' . $year, 'from' => $year . '-10',                                  'to' => $year . '-12'],
            ];
        @endphp

        <form method="GET" x-data="{ from: '{{ $monthFrom }}', to: '{{ $monthTo }}' }" class="bg-white border border-gray-200 rounded-xl p-4 space-y-3 shadow-sm">

            {{-- Preset buttons --}}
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
                {{-- Reseller --}}
                <div class="flex flex-col gap-1">
                    <label class="text-xs text-gray-500 font-medium">Reseller</label>
                    <select name="reseller_id" class="px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white min-w-[180px]">
                        <option value="">Semua Reseller</option>
                        @foreach ($allResellers as $rs)
                            <option value="{{ $rs->id }}" {{ $resellerId == $rs->id ? 'selected' : '' }}>{{ $rs->name }}</option>
                        @endforeach
                    </select>
                </div>

                {{-- Dari --}}
                <div class="flex flex-col gap-1">
                    <label class="text-xs text-gray-500 font-medium">Dari</label>
                    <select name="month_from" x-model="from" class="px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white">
                        @foreach ($monthOptions as $opt)
                            <option value="{{ $opt['value'] }}">{{ $opt['label'] }}</option>
                        @endforeach
                    </select>
                </div>

                {{-- Sampai --}}
                <div class="flex flex-col gap-1">
                    <label class="text-xs text-gray-500 font-medium">Sampai</label>
                    <select name="month_to" x-model="to" class="px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white">
                        @foreach ($monthOptions as $opt)
                            <option value="{{ $opt['value'] }}">{{ $opt['label'] }}</option>
                        @endforeach
                    </select>
                </div>

                <button class="px-4 py-2 bg-gray-700 text-white text-sm rounded-lg hover:bg-gray-800 self-end">
                    <i class="fas fa-filter mr-1"></i> Terapkan
                </button>
            </div>
        </form>
    </div>

    {{-- Stats ringkasan --}}
    <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4 flex items-center gap-3">
            <div class="w-10 h-10 rounded-xl bg-blue-100 text-blue-600 flex items-center justify-center shrink-0"><i class="fas fa-file-invoice"></i></div>
            <div>
                <p class="text-xs text-gray-500">Invoice Lunas</p>
                <p class="text-xl font-bold text-gray-800">{{ number_format($totals['invoices']) }}</p>
            </div>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4 flex items-center gap-3">
            <div class="w-10 h-10 rounded-xl bg-green-100 text-green-600 flex items-center justify-center shrink-0"><i class="fas fa-money-bill-wave"></i></div>
            <div>
                <p class="text-xs text-gray-500">Total Pendapatan</p>
                <p class="text-lg font-bold text-green-600">Rp {{ number_format($totals['revenue'], 0, ',', '.') }}</p>
            </div>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4 flex items-center gap-3">
            <div class="w-10 h-10 rounded-xl bg-orange-100 text-orange-600 flex items-center justify-center shrink-0"><i class="fas fa-minus-circle"></i></div>
            <div>
                <p class="text-xs text-gray-500">Total Beban</p>
                <p class="text-lg font-bold text-orange-600">Rp {{ number_format($totals['gov_total'] + $totals['total_deduction'], 0, ',', '.') }}</p>
            </div>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4 flex items-center gap-3">
            <div class="w-10 h-10 rounded-xl bg-emerald-100 text-emerald-600 flex items-center justify-center shrink-0"><i class="fas fa-hand-holding-usd"></i></div>
            <div>
                <p class="text-xs text-gray-500">Total Komisi Bersih</p>
                <p class="text-lg font-bold text-emerald-600">Rp {{ number_format($totals['net_after_deduction'], 0, ',', '.') }}</p>
            </div>
        </div>
    </div>

    {{-- Kartu split per reseller --}}
    @php
        $activeRows = $rows->filter(fn($r) => $r->invoice_count > 0);
        $emptyRows  = $rows->filter(fn($r) => $r->invoice_count == 0);
        // Mode reseller saat ini (Bagi Hasil / Setoran ke ISP) — badge per reseller.
        $modeMap = \Illuminate\Support\Facades\Schema::hasColumn('resellers', 'revenue_mode')
            ? \App\Models\Reseller::whereIn('id', $rows->pluck('id'))->pluck('revenue_mode', 'id')->all() : [];
        $isSetoran = fn($r) => ($modeMap[$r->id] ?? 'bagi_hasil') === 'setoran';
    @endphp

    @if ($activeRows->isEmpty() && $emptyRows->isEmpty())
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm py-16 text-center text-gray-400">
        <i class="fas fa-handshake text-5xl mb-3 block"></i>
        <p>Belum ada data reseller.</p>
    </div>
    @else

    <div class="space-y-4">
        @foreach ($activeRows as $r)
        @php
            $hasDeductions = collect($r->deduction_amounts)->filter(fn($v) => $v !== null)->isNotEmpty();
        @endphp
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden flex flex-col sm:flex-row">

            {{-- Panel kiri: identitas + komisi bersih --}}
            <div class="sm:w-52 bg-gradient-to-b from-slate-800 to-slate-900 text-white flex flex-col justify-between p-5 shrink-0">
                <div>
                    <div class="flex items-start justify-between gap-1 mb-1">
                        <a href="{{ route('kemitraan.reseller.show', $r->id) }}"
                           class="font-bold text-base leading-tight hover:text-blue-300 transition-colors">{{ $r->name }}</a>
                        @if ($r->is_active)
                            <span class="inline-flex items-center px-1.5 py-0.5 text-[10px] rounded-full bg-green-500/20 text-green-300 border border-green-500/30 shrink-0 mt-0.5">Aktif</span>
                        @else
                            <span class="inline-flex items-center px-1.5 py-0.5 text-[10px] rounded-full bg-gray-500/20 text-gray-400 border border-gray-500/30 shrink-0 mt-0.5">Nonaktif</span>
                        @endif
                    </div>
                    @if ($isSetoran($r))
                        <span class="inline-flex items-center px-1.5 py-0.5 text-[10px] rounded-full bg-amber-500/20 text-amber-300 border border-amber-500/30"><i class="fas fa-hand-holding-dollar mr-1"></i>Setoran ke ISP</span>
                    @elseif (!empty($modeMap))
                        <span class="inline-flex items-center px-1.5 py-0.5 text-[10px] rounded-full bg-blue-500/20 text-blue-300 border border-blue-500/30"><i class="fas fa-percent mr-1"></i>Bagi Hasil</span>
                    @endif
                    <p class="text-xs text-slate-400 mt-2">
                        <i class="fas fa-file-invoice mr-1 text-blue-400"></i>
                        {{ number_format($r->invoice_count) }} invoice lunas
                    </p>
                </div>

                <div class="mt-5">
                    <p class="text-xs text-slate-400 mb-1">{{ $isSetoran($r) ? 'Komisi Bersih (periode Bagi Hasil)' : 'Komisi Bersih' }}</p>
                    <p class="text-xl font-bold text-emerald-400 font-mono leading-tight">
                        Rp {{ number_format($r->net_after_deduction, 0, ',', '.') }}
                    </p>
                    @php
                        $pctSisa = $r->revenue > 0 ? round($r->net_after_deduction / $r->revenue * 100, 1) : 0;
                    @endphp
                    <div class="mt-2 w-full bg-slate-700 rounded-full h-1.5">
                        <div class="bg-emerald-400 h-1.5 rounded-full" style="width: {{ $pctSisa }}%"></div>
                    </div>
                    <p class="text-[10px] text-slate-500 mt-1">{{ $pctSisa }}% dari pendapatan</p>
                </div>
            </div>

            {{-- Panel kanan: rincian potongan --}}
            <div class="flex-1 min-w-0">
                <div class="flex-1 p-5 text-sm">

                    {{-- Pendapatan --}}
                    <div class="flex items-center justify-between py-1.5 border-b border-gray-100">
                        <span class="text-gray-500">Pendapatan Bruto</span>
                        <span class="font-mono font-medium text-gray-800">Rp {{ number_format($r->revenue, 0, ',', '.') }}</span>
                    </div>

                    {{-- PPN --}}
                    <div class="flex items-center justify-between py-1.5 border-b border-gray-100">
                        <span class="text-gray-400 pl-3 text-xs flex items-center gap-1">
                            <span class="w-3 h-px bg-red-300 inline-block"></span> PPN {{ rtrim(rtrim(number_format($ppnPercent, 2, ',', '.'), '0'), ',') }}%
                        </span>
                        <span class="font-mono text-red-500 text-xs">(Rp {{ number_format($r->ppn_amount, 0, ',', '.') }})</span>
                    </div>

                    {{-- Subtotal setelah PPN --}}
                    <div class="flex items-center justify-between py-1.5 border-b border-dashed border-gray-200 bg-gray-50 -mx-5 px-5">
                        <span class="text-gray-600 text-xs font-medium">Setelah PPN</span>
                        <span class="font-mono text-gray-700 text-xs">Rp {{ number_format($r->after_ppn, 0, ',', '.') }}</span>
                    </div>

                    {{-- Beban Pemerintah (paten) --}}
                    @foreach ($r->gov_lines as $g)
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
                        <span class="font-mono text-gray-700 text-xs">Rp {{ number_format($r->after_gov, 0, ',', '.') }}</span>
                    </div>

                    {{-- Beban Reseller --}}
                    @if ($hasDeductions)
                        @foreach ($allDeductions as $ded)
                            @if ($r->deduction_amounts[$ded->id] !== null)
                            <div class="flex items-center justify-between py-1.5 border-b border-gray-100">
                                <span class="text-gray-400 pl-3 text-xs flex items-center gap-1">
                                    <span class="w-3 h-px bg-orange-300 inline-block"></span>
                                    {{ $ded->name }} <span class="text-gray-300">{{ rtrim(rtrim(number_format($ded->percent, 2, ',', '.'), '0'), ',') }}%</span>
                                </span>
                                <span class="font-mono text-orange-500 text-xs">(Rp {{ number_format($r->deduction_amounts[$ded->id], 0, ',', '.') }})</span>
                            </div>
                            @endif
                        @endforeach
                    @else
                        <div class="py-1.5 border-b border-gray-100">
                            <span class="text-gray-300 text-xs pl-3 italic">Tidak ada beban reseller</span>
                        </div>
                    @endif

                    {{-- Komisi Bersih --}}
                    <div class="flex items-center justify-between pt-3 mt-1">
                        <span class="font-bold text-gray-800">Komisi Bersih</span>
                        <span class="font-mono font-bold text-emerald-700 text-base">Rp {{ number_format($r->net_after_deduction, 0, ',', '.') }}</span>
                    </div>
                    @if ($isSetoran($r))
                    <p class="text-[11px] text-amber-600 text-right mt-1">
                        <i class="fas fa-hand-holding-dollar mr-0.5"></i> Mitra mode Setoran ke ISP — komisi hanya dari invoice yang lunas saat mode Bagi Hasil; kewajiban setor dikelola di Setoran Mitra.
                    </p>
                    @endif
                    @if ($pph21Percent > 0)
                    <p class="text-[11px] text-gray-400 text-right mt-1">
                        <i class="fas fa-info-circle mr-0.5"></i> PPh 21 {{ rtrim(rtrim(number_format($pph21Percent, 2, ',', '.'), '0'), ',') }}% dipotong saat pencairan.
                    </p>
                    @endif
                </div>
            </div>

        </div>
        @endforeach
    </div>

    {{-- Reseller tanpa transaksi --}}
    @if ($emptyRows->isNotEmpty())
    <div x-data="{ open: false }">
        <button @click="open = !open" class="text-sm text-gray-400 hover:text-gray-600 flex items-center gap-2">
            <i :class="open ? 'fa-chevron-down' : 'fa-chevron-right'" class="fas text-xs"></i>
            <span x-text="open ? 'Sembunyikan' : 'Tampilkan'"></span>
            {{ $emptyRows->count() }} reseller tanpa transaksi bulan ini
        </button>
        <div x-show="open" x-cloak x-transition class="mt-3 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
            @foreach ($emptyRows as $r)
            <div class="bg-white rounded-xl border border-dashed border-gray-200 px-4 py-3 flex items-center justify-between opacity-60">
                <div class="flex items-center gap-2">
                    <a href="{{ route('kemitraan.reseller.show', $r->id) }}" class="font-medium text-gray-600 hover:text-blue-600 text-sm">{{ $r->name }}</a>
                    @if ($r->is_active)
                        <span class="inline-flex px-1.5 py-0.5 text-[10px] rounded-full bg-green-100 text-green-700">Aktif</span>
                    @else
                        <span class="inline-flex px-1.5 py-0.5 text-[10px] rounded-full bg-gray-100 text-gray-500">Nonaktif</span>
                    @endif
                    @if ($isSetoran($r))
                        <span class="inline-flex px-1.5 py-0.5 text-[10px] rounded-full bg-amber-100 text-amber-700">Setoran ke ISP</span>
                    @endif
                </div>
                <span class="text-xs text-gray-400">Tidak ada transaksi</span>
            </div>
            @endforeach
        </div>
    </div>
    @endif

    {{-- Rekapitulasi total --}}
    @if ($activeRows->isNotEmpty())
    @php $sisaSaldo = max(0, $totals['net_after_deduction'] - $totals['total_withdrawn']); @endphp
    <div class="bg-gray-900 rounded-xl overflow-hidden">
        {{-- Grid angka ringkasan --}}
        <div class="p-5 text-white">
            <p class="text-xs text-gray-400 uppercase font-semibold mb-3 tracking-wider">
                Rekapitulasi
                @if ($monthFrom === $monthTo)
                    {{ $start->locale('id')->isoFormat('MMMM YYYY') }}
                @else
                    {{ $start->locale('id')->isoFormat('MMMM YYYY') }} &ndash; {{ $end->locale('id')->isoFormat('MMMM YYYY') }}
                @endif
            </p>
            <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
                <div>
                    <p class="text-xs text-gray-400">Invoice Lunas</p>
                    <p class="text-2xl font-bold">{{ number_format($totals['invoices']) }}</p>
                </div>
                <div>
                    <p class="text-xs text-gray-400">Total Pendapatan</p>
                    <p class="text-lg font-bold text-green-400 font-mono">Rp {{ number_format($totals['revenue'], 0, ',', '.') }}</p>
                    <p class="text-xs text-gray-500 font-mono">Setelah PPN: Rp {{ number_format($totals['after_ppn'], 0, ',', '.') }}</p>
                </div>
                <div>
                    <p class="text-xs text-gray-400">Total Beban Potongan</p>
                    <p class="text-lg font-bold text-orange-400 font-mono">Rp {{ number_format($totals['gov_total'] + $totals['total_deduction'], 0, ',', '.') }}</p>
                    <p class="text-xs text-gray-500 font-mono">inc. Gov: Rp {{ number_format($totals['gov_total'], 0, ',', '.') }}</p>
                </div>
                <div>
                    <p class="text-xs text-gray-400">Total Komisi Bersih</p>
                    <p class="text-2xl font-bold text-emerald-400 font-mono">Rp {{ number_format($totals['net_after_deduction'], 0, ',', '.') }}</p>
                    @if ($pph21Percent > 0)
                    <p class="text-[10px] text-gray-500 font-mono">PPh 21 dipotong saat pencairan</p>
                    @endif
                </div>
            </div>
        </div>

        {{-- Saldo belum dicairkan — prominent --}}
        <div class="border-t border-gray-700 bg-gradient-to-r from-amber-500/20 to-yellow-500/10 px-5 py-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div>
                <p class="text-xs text-amber-300 uppercase font-semibold tracking-wider mb-0.5">
                    <i class="fas fa-coins mr-1"></i> Saldo Belum Dicairkan
                </p>
                <p class="text-xs text-gray-400">
                    Komisi bersih Rp {{ number_format($totals['net_after_deduction'], 0, ',', '.') }}
                    &minus; pencairan Rp {{ number_format($totals['total_withdrawn'], 0, ',', '.') }}
                </p>
            </div>
            <p class="text-4xl font-extrabold text-amber-400 font-mono tracking-tight">
                Rp {{ number_format($sisaSaldo, 0, ',', '.') }}
            </p>
        </div>
    </div>
    @endif

    {{-- Riwayat Pencairan Dana --}}
    @php $allWithdrawals = $rows->flatMap(fn($r) => $r->withdrawals->map(fn($wd) => (object)array_merge((array)$wd->toArray(), ['reseller_name' => $r->name])))->sortBy('approved_at'); @endphp
    @if ($allWithdrawals->isNotEmpty())
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="px-5 py-3 border-b border-gray-200 flex items-center justify-between">
            <h2 class="font-semibold text-gray-800 flex items-center gap-2">
                <i class="fas fa-clock-rotate-left text-blue-500"></i> Riwayat Pencairan Dana
            </h2>
            <span class="text-xs text-gray-500">
                {{ $allWithdrawals->count() }} pencairan &middot;
                total <span class="font-semibold text-blue-700">Rp {{ number_format($totals['total_withdrawn'], 0, ',', '.') }}</span>
            </span>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 border-b border-gray-200">
                    <tr>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Tanggal</th>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Reseller</th>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Keterangan</th>
                        <th class="px-4 py-2 text-right text-xs font-semibold text-gray-500 uppercase">Jumlah</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach ($allWithdrawals as $wd)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-2.5 text-gray-600 whitespace-nowrap">
                            {{ \Carbon\Carbon::parse($wd->approved_at)->locale('id')->isoFormat('D MMM YYYY') }}
                        </td>
                        <td class="px-4 py-2.5 font-medium text-gray-800">{{ $wd->reseller_name }}</td>
                        <td class="px-4 py-2.5 text-gray-500 text-xs max-w-xs truncate">{{ $wd->notes ?: '—' }}</td>
                        <td class="px-4 py-2.5 text-right font-mono font-semibold text-blue-700">
                            Rp {{ number_format($wd->amount, 0, ',', '.') }}
                        </td>
                    </tr>
                    @endforeach
                </tbody>
                <tfoot class="bg-gray-50 border-t-2 border-gray-300">
                    <tr>
                        <td colspan="3" class="px-4 py-2.5 text-right text-xs font-semibold text-gray-500 uppercase">Total</td>
                        <td class="px-4 py-2.5 text-right font-mono font-bold text-blue-700">
                            Rp {{ number_format($totals['total_withdrawn'], 0, ',', '.') }}
                        </td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
    @endif

    @endif

</div>
@endsection
