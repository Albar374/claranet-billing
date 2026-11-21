@extends('layouts.app')
@section('title', 'Laporan Pendapatan Kemitraan')
@section('breadcrumb')
<a href="#" class="text-gray-400 hover:text-gray-600"><i class="fas fa-handshake mr-1"></i> Kemitraan</a>
<span class="mx-1 text-gray-300">/</span>
<span class="text-gray-700">Pendapatan</span>
@endsection

@section('content')
<div class="space-y-5">

    {{-- Header --}}
    <div class="space-y-3">
        <div class="flex items-center justify-between flex-wrap gap-2">
            <div>
                <h1 class="text-2xl font-bold text-gray-800">Laporan Pendapatan</h1>
                <p class="text-gray-500 text-sm mt-0.5">
                    Ringkasan bagi hasil &middot; Periode:
                    <span class="font-medium text-gray-700">
                        @if ($monthFrom === $monthTo)
                            {{ $start->locale('id')->isoFormat('MMMM YYYY') }}
                        @else
                            {{ $start->locale('id')->isoFormat('MMMM YYYY') }} &ndash; {{ $end->locale('id')->isoFormat('MMMM YYYY') }}
                        @endif
                    </span>
                </p>
            </div>
            <a href="{{ route('kemitraan.revenue-report') }}"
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
                ['label' => 'Bulan Ini',  'from' => now()->format('Y-m'),              'to' => now()->format('Y-m')],
                ['label' => '3 Bulan',    'from' => now()->subMonths(2)->format('Y-m'), 'to' => now()->format('Y-m')],
                ['label' => '6 Bulan',    'from' => now()->subMonths(5)->format('Y-m'), 'to' => now()->format('Y-m')],
                ['label' => 'Q1 ' . $year, 'from' => $year . '-01',                    'to' => $year . '-03'],
                ['label' => 'Q2 ' . $year, 'from' => $year . '-04',                    'to' => $year . '-06'],
                ['label' => 'Q3 ' . $year, 'from' => $year . '-07',                    'to' => $year . '-09'],
                ['label' => 'Q4 ' . $year, 'from' => $year . '-10',                    'to' => $year . '-12'],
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

    {{-- Kartu ringkasan --}}
    <div class="grid grid-cols-2 lg:grid-cols-5 gap-4">
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
            <div class="flex items-center gap-2 text-blue-600 mb-2">
                <i class="fas fa-handshake"></i><span class="text-xs text-gray-500">Reseller Aktif</span>
            </div>
            <p class="text-2xl font-bold text-gray-800">{{ number_format($totals['resellers']) }}</p>
            <p class="text-[11px] text-gray-400 mt-0.5">{{ number_format($totals['invoices']) }} invoice lunas</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
            <div class="flex items-center gap-2 text-green-600 mb-2">
                <i class="fas fa-money-bill-wave"></i><span class="text-xs text-gray-500">Total Pendapatan Reseller</span>
            </div>
            <p class="text-lg font-bold text-green-600 font-mono">Rp {{ number_format($totals['revenue'], 0, ',', '.') }}</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
            <div class="flex items-center gap-2 text-rose-600 mb-2">
                <i class="fas fa-landmark"></i><span class="text-xs text-gray-500">Potongan Pajak</span>
            </div>
            <p class="text-lg font-bold text-rose-600 font-mono">Rp {{ number_format($totals['tax_total'], 0, ',', '.') }}</p>
            <p class="text-[11px] text-gray-400 mt-0.5">PPN + beban pemerintah</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
            <div class="flex items-center gap-2 text-emerald-600 mb-2">
                <i class="fas fa-user-tie"></i><span class="text-xs text-gray-500">Bagian Reseller</span>
            </div>
            <p class="text-lg font-bold text-emerald-600 font-mono">Rp {{ number_format($totals['reseller_share'], 0, ',', '.') }}</p>
            <p class="text-[11px] text-gray-400 mt-0.5">PPh 21: Rp {{ number_format($totals['pph21'], 0, ',', '.') }}</p>
        </div>
        <div class="bg-gradient-to-br from-indigo-600 to-indigo-700 rounded-xl shadow-sm p-4 text-white col-span-2 lg:col-span-1">
            <div class="flex items-center gap-2 mb-2">
                <i class="fas fa-building"></i><span class="text-xs text-indigo-100">Hasil Bersih ke Pandawa</span>
            </div>
            <p class="text-lg font-bold font-mono">Rp {{ number_format($totals['pandawa_net'], 0, ',', '.') }}</p>
        </div>
    </div>

    {{-- Tabel rincian per reseller --}}
    @php
        $activeRows = $rows->filter(fn($r) => $r->invoice_count > 0);
        // Mode reseller saat ini (Bagi Hasil / Setoran ke ISP) — badge per reseller.
        $modeMap = \Illuminate\Support\Facades\Schema::hasColumn('resellers', 'revenue_mode')
            ? \App\Models\Reseller::whereIn('id', $rows->pluck('id'))->pluck('revenue_mode', 'id')->all() : [];
        $isSetoran = fn($r) => ($modeMap[$r->id] ?? 'bagi_hasil') === 'setoran';
    @endphp

    @if ($activeRows->isEmpty())
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm py-16 text-center text-gray-400">
        <i class="fas fa-coins text-5xl mb-3 block"></i>
        <p>Belum ada pendapatan pada periode ini.</p>
    </div>
    @else
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="px-5 py-3 border-b border-gray-200">
            <h2 class="font-semibold text-gray-800 flex items-center gap-2">
                <i class="fas fa-table-list text-indigo-500"></i> Rincian per Reseller
            </h2>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 border-b border-gray-200">
                    <tr>
                        <th class="px-4 py-2.5 text-left text-xs font-semibold text-gray-500 uppercase">Reseller</th>
                        <th class="px-4 py-2.5 text-right text-xs font-semibold text-gray-500 uppercase">Pendapatan</th>
                        <th class="px-4 py-2.5 text-right text-xs font-semibold text-gray-500 uppercase">Potongan Pajak</th>
                        <th class="px-4 py-2.5 text-right text-xs font-semibold text-gray-500 uppercase">PPh 21</th>
                        <th class="px-4 py-2.5 text-right text-xs font-semibold text-gray-500 uppercase">Bagian Reseller</th>
                        <th class="px-4 py-2.5 text-right text-xs font-semibold text-gray-500 uppercase">Hasil ke Pandawa</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach ($activeRows as $r)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-2.5">
                            <a href="{{ route('kemitraan.reseller.show', $r->id) }}" class="font-medium text-gray-800 hover:text-blue-600">{{ $r->name }}</a>
                            @if ($isSetoran($r))
                                <span class="inline-flex px-1.5 py-0.5 text-[10px] rounded-full bg-amber-100 text-amber-700 ml-1">Setoran ke ISP</span>
                            @elseif (!empty($modeMap))
                                <span class="inline-flex px-1.5 py-0.5 text-[10px] rounded-full bg-blue-50 text-blue-600 ml-1">Bagi Hasil</span>
                            @endif
                            <span class="block text-[11px] text-gray-400">{{ number_format($r->invoice_count) }} invoice lunas{{ $isSetoran($r) ? ' · bagian reseller hanya periode Bagi Hasil' : '' }}</span>
                        </td>
                        <td class="px-4 py-2.5 text-right font-mono text-green-600">Rp {{ number_format($r->revenue, 0, ',', '.') }}</td>
                        <td class="px-4 py-2.5 text-right font-mono text-rose-500">Rp {{ number_format($r->tax_total, 0, ',', '.') }}</td>
                        <td class="px-4 py-2.5 text-right font-mono text-orange-500">Rp {{ number_format($r->pph21_amount, 0, ',', '.') }}</td>
                        <td class="px-4 py-2.5 text-right font-mono text-emerald-600">Rp {{ number_format($r->reseller_share, 0, ',', '.') }}</td>
                        <td class="px-4 py-2.5 text-right font-mono font-semibold text-indigo-700">Rp {{ number_format($r->pandawa_net, 0, ',', '.') }}</td>
                    </tr>
                    @endforeach
                </tbody>
                <tfoot class="bg-gray-50 border-t-2 border-gray-300">
                    <tr class="font-semibold">
                        <td class="px-4 py-2.5 text-xs text-gray-500 uppercase">Total</td>
                        <td class="px-4 py-2.5 text-right font-mono text-green-700">Rp {{ number_format($totals['revenue'], 0, ',', '.') }}</td>
                        <td class="px-4 py-2.5 text-right font-mono text-rose-600">Rp {{ number_format($totals['tax_total'], 0, ',', '.') }}</td>
                        <td class="px-4 py-2.5 text-right font-mono text-orange-600">Rp {{ number_format($totals['pph21'], 0, ',', '.') }}</td>
                        <td class="px-4 py-2.5 text-right font-mono text-emerald-700">Rp {{ number_format($totals['reseller_share'], 0, ',', '.') }}</td>
                        <td class="px-4 py-2.5 text-right font-mono text-indigo-700">Rp {{ number_format($totals['pandawa_net'], 0, ',', '.') }}</td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>

    {{-- Air terjun ringkas --}}
    <div class="bg-gray-900 rounded-xl p-5 text-white">
        <p class="text-xs text-gray-400 uppercase font-semibold mb-3 tracking-wider">Alur Bagi Hasil</p>
        <div class="flex flex-wrap items-center gap-2 text-sm">
            <div class="px-3 py-2 rounded-lg bg-green-500/15 text-green-300">
                <span class="block text-[10px] text-green-200/70">Total Pendapatan</span>
                <span class="font-mono font-bold">Rp {{ number_format($totals['revenue'], 0, ',', '.') }}</span>
            </div>
            <i class="fas fa-minus text-gray-500 text-xs"></i>
            <div class="px-3 py-2 rounded-lg bg-rose-500/15 text-rose-300">
                <span class="block text-[10px] text-rose-200/70">Pajak</span>
                <span class="font-mono font-bold">Rp {{ number_format($totals['tax_total'], 0, ',', '.') }}</span>
            </div>
            <i class="fas fa-minus text-gray-500 text-xs"></i>
            <div class="px-3 py-2 rounded-lg bg-orange-500/15 text-orange-300">
                <span class="block text-[10px] text-orange-200/70">PPh 21</span>
                <span class="font-mono font-bold">Rp {{ number_format($totals['pph21'], 0, ',', '.') }}</span>
            </div>
            <i class="fas fa-minus text-gray-500 text-xs"></i>
            <div class="px-3 py-2 rounded-lg bg-emerald-500/15 text-emerald-300">
                <span class="block text-[10px] text-emerald-200/70">Bagian Reseller</span>
                <span class="font-mono font-bold">Rp {{ number_format($totals['reseller_share'], 0, ',', '.') }}</span>
            </div>
            <i class="fas fa-equals text-gray-500 text-xs"></i>
            <div class="px-3 py-2 rounded-lg bg-indigo-500/25 text-indigo-200 border border-indigo-400/30">
                <span class="block text-[10px] text-indigo-200/70">Hasil Bersih ke Pandawa</span>
                <span class="font-mono font-bold">Rp {{ number_format($totals['pandawa_net'], 0, ',', '.') }}</span>
            </div>
        </div>
    </div>
    @endif

</div>
@endsection
