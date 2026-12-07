@extends('layouts.app')
@section('title', 'Laporan per Cabang')
@section('breadcrumb')
<span class="text-gray-400">Laporan</span>
<i class="fas fa-chevron-right text-gray-300 text-xs"></i>
<span class="text-gray-600">Laporan per Cabang</span>
@endsection

@section('content')
@php
    $__BR = \App\Support\Features\Branch\BranchReport::class;
    $__rp = fn ($v) => $hideMoney ? 'Rp ••••' : $__BR::rp($v);
    $__pct = fn ($v) => $__BR::pct($v);
    $__num = fn ($v) => number_format((float) $v, 0, ',', '.');
    $__q = ['mode' => $f['mode'], 'period' => $f['period'], 'from' => $f['from'], 'to' => $f['to']];
    $__th = 'px-3 py-2 text-right font-semibold whitespace-nowrap';
    $__td = 'px-3 py-2 text-right whitespace-nowrap';
@endphp
<div class="space-y-5">

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Laporan per Cabang</h1>
            <p class="text-gray-500 text-sm mt-1">Pelanggan, MRC, tagihan, tunggakan, collection rate &amp; gangguan per cabang — {{ $label }}.</p>
        </div>
        @if($enabled)
        <a href="{{ route('branch-reports.export', $__q + ($f['branch'] !== null ? ['branch' => $f['branch']] : [])) }}"
           class="inline-flex items-center gap-2 px-4 py-2.5 bg-white border border-gray-200 hover:bg-gray-50 text-gray-700 text-sm font-semibold rounded-xl transition-colors">
            <i class="fas fa-file-excel text-green-600"></i> Ekspor Excel
        </a>
        @endif
    </div>

    @if(session('error'))
    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-sm flex items-center gap-2"><i class="fas fa-circle-exclamation"></i> {{ session('error') }}</div>
    @endif

    @if(!$enabled)
    <div class="bg-amber-50 border border-amber-200 text-amber-800 px-4 py-3 rounded-xl text-sm flex items-start gap-2">
        <i class="fas fa-circle-info mt-0.5"></i>
        <div>
            Fitur <b>Multi Cabang</b> belum aktif, jadi laporan per cabang belum tersedia.
            @if(\Illuminate\Support\Facades\Route::has('branches.index'))
            Aktifkan di menu <a href="{{ route('branches.index') }}" class="underline font-semibold">Cabang</a>.
            @endif
        </div>
    </div>
    @else

    {{-- Filter --}}
    <form method="GET" action="{{ route('branch-reports.index') }}" class="bg-white rounded-xl shadow-sm border border-gray-100 p-4" id="br-filter">
        @if($f['branch'] !== null)<input type="hidden" name="branch" value="{{ $f['branch'] }}">@endif
        <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-5 gap-3 text-sm">
            <label class="block">
                <span class="text-gray-500 text-xs">Jenis periode</span>
                <select name="mode" id="br-mode" class="mt-1 w-full border border-gray-200 rounded-lg px-3 py-2">
                    <option value="month" @selected($f['mode'] === 'month')>Per bulan</option>
                    <option value="range" @selected($f['mode'] === 'range')>Rentang tanggal</option>
                </select>
            </label>
            <label class="block br-month">
                <span class="text-gray-500 text-xs">Bulan</span>
                <select name="period" class="mt-1 w-full border border-gray-200 rounded-lg px-3 py-2">
                    @foreach($periods as $p => $pl)
                    <option value="{{ $p }}" @selected($f['period'] === $p)>{{ $pl }}</option>
                    @endforeach
                </select>
            </label>
            <label class="block br-range">
                <span class="text-gray-500 text-xs">Dari</span>
                <input type="date" name="from" value="{{ $f['from'] }}" class="mt-1 w-full border border-gray-200 rounded-lg px-3 py-2">
            </label>
            <label class="block br-range">
                <span class="text-gray-500 text-xs">Sampai</span>
                <input type="date" name="to" value="{{ $f['to'] }}" class="mt-1 w-full border border-gray-200 rounded-lg px-3 py-2">
            </label>
            <div class="flex items-end gap-2">
                <button type="submit" class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white font-semibold rounded-lg w-full"><i class="fas fa-filter mr-1"></i> Terapkan</button>
                <a href="{{ route('branch-reports.index') }}" class="px-3 py-2 border border-gray-200 rounded-lg text-gray-600 hover:bg-gray-50" title="Reset"><i class="fas fa-rotate-left"></i></a>
            </div>
        </div>
        <p class="text-xs text-gray-400 mt-2">Rentang tanggal maksimal {{ $__BR::MAX_RANGE_DAYS }} hari. Pelanggan aktif, MRC &amp; tunggakan = keadaan saat ini; tunggakan mencakup tagihan jatuh tempo dengan periode s.d. akhir rentang.</p>
    </form>

    {{-- Ringkasan --}}
    <div class="grid grid-cols-2 lg:grid-cols-6 gap-3">
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
            <div class="text-xs text-gray-500">Pelanggan aktif</div>
            <div class="text-2xl font-bold text-gray-800">{{ $__num($totals['active']) }}</div>
            <div class="text-xs text-gray-400">+{{ $__num($totals['new']) }} baru · −{{ $__num($totals['stopped']) }} berhenti</div>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
            <div class="text-xs text-gray-500">MRC</div>
            <div class="text-2xl font-bold text-gray-800">{{ $__rp($totals['mrc']) }}</div>
            <div class="text-xs text-gray-400">nilai bulanan pelanggan aktif</div>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
            <div class="text-xs text-gray-500">Tagihan terbit</div>
            <div class="text-2xl font-bold text-gray-800">{{ $__rp($totals['issued_amount']) }}</div>
            <div class="text-xs text-gray-400">{{ $__num($totals['issued_count']) }} tagihan</div>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
            <div class="text-xs text-gray-500">Terbayar</div>
            <div class="text-2xl font-bold text-green-700">{{ $__rp($totals['paid_amount']) }}</div>
            <div class="text-xs text-gray-400">collection rate {{ $__pct($totals['collection_rate']) }}</div>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
            <div class="text-xs text-gray-500">Tunggakan</div>
            <div class="text-2xl font-bold text-red-600">{{ $__rp($totals['arrears']) }}</div>
            <div class="text-xs text-gray-400">{{ $__num($totals['arrears_customers']) }} pelanggan · {{ $__pct($totals['arrears_pct']) }} aktif</div>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
            <div class="text-xs text-gray-500">Tiket gangguan</div>
            <div class="text-2xl font-bold text-gray-800">{{ $__num($totals['tickets']) }}</div>
            <div class="text-xs text-gray-400">rata-rata selesai {{ $__BR::hours($totals['avg_resolve_hours']) }}</div>
        </div>
    </div>

    {{-- Tabel per cabang --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <div class="px-5 py-3 border-b border-gray-100 flex items-center justify-between">
            <h2 class="font-semibold text-gray-800"><i class="fas fa-code-branch text-blue-500 mr-1"></i> Per Cabang</h2>
            <span class="text-xs text-gray-400">Klik nama cabang untuk rincian per area &amp; tunggakan</span>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-gray-600 text-xs">
                    <tr>
                        <th class="px-3 py-2 text-left font-semibold">Cabang</th>
                        <th class="{{ $__th }}">Aktif</th>
                        <th class="{{ $__th }}">Baru</th>
                        <th class="{{ $__th }}">Berhenti</th>
                        <th class="{{ $__th }}">MRC</th>
                        <th class="{{ $__th }}">Tagihan Terbit</th>
                        <th class="{{ $__th }}">Terbayar</th>
                        <th class="{{ $__th }}">Collection</th>
                        <th class="{{ $__th }}">Tunggakan</th>
                        <th class="{{ $__th }}">Gangguan</th>
                        <th class="{{ $__th }}">Rata-rata Selesai</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($rows as $r)
                    <tr class="hover:bg-gray-50 {{ $f['branch'] === $r['key'] ? 'bg-blue-50' : '' }}">
                        <td class="px-3 py-2">
                            <a href="{{ route('branch-reports.index', $__q + ['branch' => $r['key']]) }}" class="font-semibold {{ $r['key'] === 0 ? 'text-gray-500 italic' : 'text-blue-700' }} hover:underline">{{ $r['name'] }}</a>
                        </td>
                        <td class="{{ $__td }}">{{ $__num($r['active']) }}</td>
                        <td class="{{ $__td }} text-green-700">{{ $__num($r['new']) }}</td>
                        <td class="{{ $__td }} text-red-600">{{ $__num($r['stopped']) }}</td>
                        <td class="{{ $__td }}">{{ $__rp($r['mrc']) }}</td>
                        <td class="{{ $__td }}">{{ $__rp($r['issued_amount']) }}<div class="text-xs text-gray-400">{{ $__num($r['issued_count']) }} tagihan</div></td>
                        <td class="{{ $__td }}">{{ $__rp($r['paid_amount']) }}</td>
                        <td class="{{ $__td }} font-semibold">{{ $__pct($r['collection_rate']) }}</td>
                        <td class="{{ $__td }} text-red-600">{{ $__rp($r['arrears']) }}<div class="text-xs text-gray-400">{{ $__num($r['arrears_customers']) }} plg · {{ $__pct($r['arrears_pct']) }}</div></td>
                        <td class="{{ $__td }}">{{ $__num($r['tickets']) }}</td>
                        <td class="{{ $__td }}">{{ $__BR::hours($r['avg_resolve_hours']) }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="11" class="px-4 py-6 text-center text-gray-400">Belum ada cabang yang dapat Anda lihat.</td></tr>
                    @endforelse
                </tbody>
                @if(count($rows) > 1)
                <tfoot class="bg-gray-50 font-semibold text-gray-800">
                    <tr>
                        <td class="px-3 py-2">Total</td>
                        <td class="{{ $__td }}">{{ $__num($totals['active']) }}</td>
                        <td class="{{ $__td }}">{{ $__num($totals['new']) }}</td>
                        <td class="{{ $__td }}">{{ $__num($totals['stopped']) }}</td>
                        <td class="{{ $__td }}">{{ $__rp($totals['mrc']) }}</td>
                        <td class="{{ $__td }}">{{ $__rp($totals['issued_amount']) }}</td>
                        <td class="{{ $__td }}">{{ $__rp($totals['paid_amount']) }}</td>
                        <td class="{{ $__td }}">{{ $__pct($totals['collection_rate']) }}</td>
                        <td class="{{ $__td }}">{{ $__rp($totals['arrears']) }}</td>
                        <td class="{{ $__td }}">{{ $__num($totals['tickets']) }}</td>
                        <td class="{{ $__td }}">{{ $__BR::hours($totals['avg_resolve_hours']) }}</td>
                    </tr>
                </tfoot>
                @endif
            </table>
        </div>
    </div>

    {{-- Tren 12 bulan --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <div class="px-5 py-3 border-b border-gray-100 flex flex-wrap items-center justify-between gap-2">
            <h2 class="font-semibold text-gray-800"><i class="fas fa-chart-line text-blue-500 mr-1"></i> Tren {{ $__BR::TREND_MONTHS }} Bulan per Cabang</h2>
            <div class="flex flex-wrap gap-1" id="br-metrics">
                @foreach($__BR::TREND_METRICS as $mk => $ml)
                @continue($hideMoney && in_array($mk, $__BR::MONEY_METRICS, true))
                <button type="button" data-metric="{{ $mk }}" class="br-metric px-3 py-1 text-xs rounded-lg border border-gray-200 text-gray-600 hover:bg-gray-50">{{ $ml }}</button>
                @endforeach
            </div>
        </div>
        <div class="p-4" style="height: 320px"><canvas id="brTrend"></canvas></div>
    </div>

    {{-- Drill-down --}}
    @if($drill)
    <div class="bg-white rounded-xl shadow-sm border border-blue-100" id="drill">
        <div class="px-5 py-3 border-b border-gray-100 flex flex-wrap items-center justify-between gap-2">
            <h2 class="font-semibold text-gray-800"><i class="fas fa-magnifying-glass-chart text-blue-500 mr-1"></i> Rincian {{ $drill['name'] }} — per Area</h2>
            <a href="{{ route('branch-reports.index', $__q) }}" class="text-xs text-gray-500 hover:underline"><i class="fas fa-xmark mr-1"></i> Tutup rincian</a>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-gray-600 text-xs">
                    <tr>
                        <th class="px-3 py-2 text-left font-semibold">Area</th>
                        <th class="{{ $__th }}">Aktif</th>
                        <th class="{{ $__th }}">Baru</th>
                        <th class="{{ $__th }}">Berhenti</th>
                        <th class="{{ $__th }}">MRC</th>
                        <th class="{{ $__th }}">Tagihan Terbit</th>
                        <th class="{{ $__th }}">Collection</th>
                        <th class="{{ $__th }}">Tunggakan</th>
                        <th class="{{ $__th }}">Gangguan</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($drill['zones']['rows'] as $z)
                    <tr class="hover:bg-gray-50">
                        <td class="px-3 py-2 font-medium text-gray-800">{{ $z['name'] }}</td>
                        <td class="{{ $__td }}">{{ $__num($z['active']) }}</td>
                        <td class="{{ $__td }} text-green-700">{{ $__num($z['new']) }}</td>
                        <td class="{{ $__td }} text-red-600">{{ $__num($z['stopped']) }}</td>
                        <td class="{{ $__td }}">{{ $__rp($z['mrc']) }}</td>
                        <td class="{{ $__td }}">{{ $__rp($z['issued_amount']) }}</td>
                        <td class="{{ $__td }}">{{ $__pct($z['collection_rate']) }}</td>
                        <td class="{{ $__td }} text-red-600">{{ $__rp($z['arrears']) }}<div class="text-xs text-gray-400">{{ $__num($z['arrears_customers']) }} plg</div></td>
                        <td class="{{ $__td }}">{{ $__num($z['tickets']) }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="9" class="px-4 py-6 text-center text-gray-400">Belum ada data area untuk cabang ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="px-5 py-3 border-t border-gray-100">
            <h3 class="font-semibold text-gray-800 text-sm mb-2"><i class="fas fa-triangle-exclamation text-red-500 mr-1"></i> Tunggakan Terbesar</h3>
            @if(!$drill['canCustomers'])
            <p class="text-sm text-gray-400">Daftar pelanggan menunggak hanya untuk akun yang punya akses menu Pelanggan.</p>
            @else
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="text-gray-500 text-xs">
                        <tr>
                            <th class="px-3 py-2 text-left font-semibold">Pelanggan</th>
                            <th class="px-3 py-2 text-left font-semibold">Area</th>
                            <th class="{{ $__th }}">Tagihan</th>
                            <th class="{{ $__th }}">Jatuh Tempo Terlama</th>
                            <th class="{{ $__th }}">Tunggakan</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse($drill['top'] as $c)
                        <tr class="hover:bg-gray-50">
                            <td class="px-3 py-2">
                                @if(\Illuminate\Support\Facades\Route::has('customers.show'))
                                <a href="{{ route('customers.show', $c['id']) }}" class="font-semibold text-gray-800 hover:text-blue-600">{{ $c['name'] }}</a>
                                @else
                                <span class="font-semibold text-gray-800">{{ $c['name'] }}</span>
                                @endif
                                <div class="text-xs text-gray-400">{{ $c['code'] }}{{ $c['status'] !== 'active' ? ' · ' . $c['status'] : '' }}</div>
                            </td>
                            <td class="px-3 py-2 text-gray-600">{{ $c['zone'] }}</td>
                            <td class="{{ $__td }}">{{ $__num($c['invoices']) }}</td>
                            <td class="{{ $__td }}">{{ $c['oldest_due'] ? \Carbon\Carbon::parse($c['oldest_due'])->format('d/m/Y') : '–' }}</td>
                            <td class="{{ $__td }} text-red-600 font-semibold">{{ $__rp($c['amount']) }}</td>
                        </tr>
                        @empty
                        <tr><td colspan="5" class="px-4 py-6 text-center text-gray-400">Tidak ada tunggakan jatuh tempo.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @endif
        </div>
    </div>
    @endif

    @endif
</div>
@endsection

@push('scripts')
<script>
(function () {
    const mode = document.getElementById('br-mode');
    const sync = () => {
        if (!mode) return;
        const r = mode.value === 'range';
        document.querySelectorAll('.br-range').forEach(e => e.style.display = r ? '' : 'none');
        document.querySelectorAll('.br-month').forEach(e => e.style.display = r ? 'none' : '');
    };
    if (mode) { mode.addEventListener('change', sync); sync(); }

    const el = document.getElementById('brTrend');
    if (!el || typeof Chart === 'undefined') return;
    const trend = @json($trend ?? null);
    if (!trend) return;
    const money = @json(\App\Support\Features\Branch\BranchReport::MONEY_METRICS);
    const colors = ['#2563eb', '#16a34a', '#f97316', '#9333ea', '#dc2626', '#0891b2', '#ca8a04', '#db2777', '#4f46e5', '#65a30d', '#64748b'];
    const rp = v => 'Rp ' + Math.round(v).toLocaleString('id-ID');
    const fmt = (m, v) => v === null ? '–' : (money.includes(m) ? rp(v) : (m === 'collection' ? v.toLocaleString('id-ID') + '%' : Math.round(v).toLocaleString('id-ID')));
    const buttons = document.querySelectorAll('.br-metric');
    if (!buttons.length) return;
    let chart = null;
    const draw = (metric) => {
        buttons.forEach(b => {
            const on = b.dataset.metric === metric;
            b.classList.toggle('bg-blue-600', on); b.classList.toggle('text-white', on); b.classList.toggle('border-blue-600', on);
        });
        if (chart) chart.destroy();
        chart = new Chart(el, {
            type: 'line',
            data: {
                labels: trend.labels,
                datasets: trend.series.map((s, i) => ({
                    label: s.name, data: s[metric], tension: 0.3, spanGaps: true,
                    borderColor: colors[i % colors.length], backgroundColor: colors[i % colors.length],
                    borderDash: s.key === 0 ? [5, 4] : [],
                })),
            },
            options: {
                responsive: true, maintainAspectRatio: false, interaction: { mode: 'index', intersect: false },
                plugins: { tooltip: { callbacks: { label: c => c.dataset.label + ': ' + fmt(metric, c.parsed.y) } } },
                scales: { y: { beginAtZero: true, ticks: { callback: v => fmt(metric, v) } } },
            },
        });
    };
    buttons.forEach(b => b.addEventListener('click', () => draw(b.dataset.metric)));
    draw(buttons[0].dataset.metric);
})();
</script>
@endpush
