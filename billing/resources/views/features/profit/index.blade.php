@extends('layouts.app')
@section('title', 'Laba per POP/Area')
@section('breadcrumb')
<span class="text-gray-400"><i class="fas fa-chart-column mr-1"></i> Laba per POP/Area</span>
@endsection

@use('App\Support\Features\Profit\Profit')
@use('App\Support\Features\Profit\ProfitCostItem')
@section('content')
@php
    $inp = 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500';
    $t = $report['totals'];
    $dimLabel = Profit::DIMENSIONS[$dimension];
    $q = ['dimension' => $dimension, 'period' => $period, 'ex_tax' => $exTax ? 1 : 0];
    $profitCls = fn ($v) => $v < 0 ? 'text-red-600' : 'text-green-600';
    $margin = fn ($m) => $m === null ? '-' : number_format($m, 1, ',', '.') . '%';
@endphp
<div class="space-y-5">

    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Laba per POP/Area</h1>
            <p class="text-gray-500 text-sm mt-1">Laba-rugi bulanan per POP / ODC / Area / Regional: pendapatan = pembayaran diterima bulan itu dari pelanggan di cakupan; biaya = item biaya per POP/area + bagi hasil investor + biaya teknisi (opsional).</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('profit.export', $q) }}" class="inline-flex items-center gap-2 px-4 py-2 bg-white border border-gray-300 text-gray-700 text-sm font-medium rounded-xl hover:bg-gray-50"><i class="fas fa-file-csv"></i> Ekspor CSV</a>
            <a href="{{ route('profit.export-excel', $q) }}" class="inline-flex items-center gap-2 px-4 py-2 bg-white border border-gray-300 text-gray-700 text-sm font-medium rounded-xl hover:bg-gray-50"><i class="fas fa-file-excel text-green-600"></i> Ekspor Excel</a>
            @if($canManage)
            @if(\Illuminate\Support\Facades\Route::has('settings.import'))
            <a href="{{ route('settings.import') }}#form-imp-biaya-laba-pop" class="inline-flex items-center gap-2 px-4 py-2 bg-white border border-gray-300 text-gray-700 text-sm font-medium rounded-xl hover:bg-gray-50" title="Impor item biaya per POP/area dari Excel (Pengaturan › Import Data)"><i class="fas fa-file-import"></i> Impor</a>
            @endif
            <a href="{{ route('profit.items.create', ['dimension' => $dimension]) }}" class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700"><i class="fas fa-plus"></i> Item Biaya</a>
            @endif
        </div>
    </div>

    @unless($settings['profit_enabled'])
    <div class="px-4 py-2.5 bg-yellow-50 border border-yellow-200 text-yellow-800 text-sm rounded-xl">
        <i class="fas fa-circle-info mr-1"></i> Fitur Laba per POP/Area sedang <b>nonaktif</b> — menu tetap bisa dipakai untuk menyiapkan item biaya; aktifkan di Pengaturan di bawah.
    </div>
    @endunless

    <form method="GET" class="bg-white rounded-xl shadow-sm border border-gray-100 px-5 py-3 flex flex-wrap items-end gap-3">
        <div><label class="block text-xs text-gray-500">Kelompokkan per</label>
            <select name="dimension" class="{{ $inp }} bg-white">
                @foreach(Profit::DIMENSIONS as $k => $v)<option value="{{ $k }}" @selected($dimension === $k)>{{ $v }}</option>@endforeach
            </select>
        </div>
        <div><label class="block text-xs text-gray-500">Periode</label>
            <select name="period" class="{{ $inp }} bg-white">
                @foreach($periods as $k => $v)<option value="{{ $k }}" @selected($period === $k)>{{ $v }}</option>@endforeach
                @unless(isset($periods[$period]))<option value="{{ $period }}" selected>{{ Profit::periodLabel($period) }}</option>@endunless
            </select>
        </div>
        <input type="hidden" name="ex_tax" value="0">
        <label class="flex items-center gap-2 text-sm pb-2"><input type="checkbox" name="ex_tax" value="1" @checked($exTax) class="rounded"> Pendapatan tanpa PPN</label>
        <button type="submit" class="px-3 py-2 bg-gray-800 text-white text-sm rounded-lg hover:bg-gray-700"><i class="fas fa-filter mr-1"></i> Tampilkan</button>
    </form>

    <div class="grid grid-cols-2 lg:grid-cols-6 gap-3">
        @foreach([
            ['Pelanggan Aktif', number_format($t['customers'], 0, ',', '.'), 'text-gray-800'],
            ['ARPU', Profit::rp($t['arpu']), 'text-gray-800'],
            ['Pendapatan', Profit::rp($t['revenue']), 'text-blue-600'],
            ['Total Biaya', Profit::rp($t['cost_total']), 'text-orange-600'],
            ['Laba', Profit::rp($t['profit']), $profitCls($t['profit'])],
            ['Margin', $margin($t['margin']), $profitCls($t['profit'])],
        ] as [$label, $val, $cls])
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm px-4 py-3">
            <p class="text-xs text-gray-500">{{ $label }} · {{ Profit::periodLabel($period) }}</p>
            <p class="text-lg font-bold {{ $cls }}">{{ $val }}</p>
        </div>
        @endforeach
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 lg:col-span-2">
            <div class="px-5 py-3 border-b border-gray-100"><h2 class="font-semibold text-gray-800"><i class="fas fa-chart-line text-blue-500 mr-1"></i> Tren 6 Bulan (semua {{ $dimLabel }})</h2></div>
            <div class="p-4" style="height: 280px"><canvas id="profitTrend"></canvas></div>
        </div>
        <div class="bg-white rounded-xl shadow-sm border border-gray-100">
            <div class="px-5 py-3 border-b border-gray-100"><h2 class="font-semibold text-gray-800"><i class="fas fa-ranking-star text-blue-500 mr-1"></i> Peringkat {{ $dimLabel }}</h2></div>
            <div class="p-4 space-y-4 text-sm">
                @foreach(['best' => ['Laba Tertinggi', 'fa-arrow-trend-up text-green-500'], 'worst' => ['Laba Terendah', 'fa-arrow-trend-down text-red-500']] as $key => [$title, $icon])
                <div>
                    <p class="text-xs font-semibold text-gray-500 uppercase mb-1"><i class="fas {{ $icon }} mr-1"></i> {{ $title }}</p>
                    @forelse($ranking[$key] as $i => $r)
                    <a href="{{ route('profit.show', ['dimension' => $dimension, 'entity' => $r['id'], 'period' => $period, 'ex_tax' => $exTax ? 1 : 0]) }}" class="flex justify-between gap-2 py-1 hover:bg-gray-50 rounded">
                        <span class="truncate">{{ $i + 1 }}. {{ $r['name'] }}</span>
                        <span class="font-medium {{ $profitCls($r['profit']) }} whitespace-nowrap">{{ Profit::rp($r['profit']) }}</span>
                    </a>
                    @empty
                    <p class="text-gray-400">Belum ada data.</p>
                    @endforelse
                </div>
                @endforeach
            </div>
        </div>
    </div>

    {{-- Laporan per POP/area --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <div class="px-5 py-3 border-b border-gray-100"><h2 class="font-semibold text-gray-800"><i class="fas fa-table text-blue-500 mr-1"></i> Laba-Rugi per {{ $dimLabel }} · {{ Profit::periodLabel($period) }}</h2></div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                    <tr>
                        <th class="px-4 py-3 text-left">{{ $dimLabel }}</th>
                        <th class="px-3 py-3 text-center">Pelanggan</th>
                        <th class="px-3 py-3 text-right">ARPU</th>
                        <th class="px-3 py-3 text-right">Pendapatan</th>
                        @foreach(Profit::COST_COLUMNS as $label)<th class="px-3 py-3 text-right">{{ $label }}</th>@endforeach
                        <th class="px-3 py-3 text-right">Total Biaya</th>
                        <th class="px-3 py-3 text-right">Laba</th>
                        <th class="px-3 py-3 text-right">Margin</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($report['rows'] as $r)
                    <tr class="hover:bg-gray-50 {{ $r['id'] === Profit::UNMAPPED ? 'bg-gray-50 text-gray-500' : '' }}">
                        <td class="px-4 py-3"><a href="{{ route('profit.show', ['dimension' => $dimension, 'entity' => $r['id'], 'period' => $period, 'ex_tax' => $exTax ? 1 : 0]) }}" class="font-medium text-blue-600 hover:underline">{{ $r['name'] }}</a></td>
                        <td class="px-3 py-3 text-center">{{ number_format($r['customers'], 0, ',', '.') }}<div class="text-xs text-gray-400">{{ number_format($r['paying'], 0, ',', '.') }} bayar</div></td>
                        <td class="px-3 py-3 text-right">{{ Profit::rp($r['arpu']) }}</td>
                        <td class="px-3 py-3 text-right font-medium">{{ Profit::rp($r['revenue']) }}</td>
                        @foreach(array_keys(Profit::COST_COLUMNS) as $k)<td class="px-3 py-3 text-right text-gray-600">{{ $r['costs'][$k] ? Profit::rp($r['costs'][$k]) : '-' }}</td>@endforeach
                        <td class="px-3 py-3 text-right">{{ Profit::rp($r['cost_total']) }}</td>
                        <td class="px-3 py-3 text-right font-semibold {{ $profitCls($r['profit']) }}">{{ Profit::rp($r['profit']) }}</td>
                        <td class="px-3 py-3 text-right {{ $profitCls($r['profit']) }}">{{ $margin($r['margin']) }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="{{ 7 + count(Profit::COST_COLUMNS) }}" class="px-4 py-6 text-center text-gray-400">Belum ada data {{ $dimLabel }}.</td></tr>
                    @endforelse
                </tbody>
                <tfoot class="bg-gray-50 font-semibold">
                    <tr>
                        <td class="px-4 py-3">Total</td>
                        <td class="px-3 py-3 text-center">{{ number_format($t['customers'], 0, ',', '.') }}</td>
                        <td class="px-3 py-3 text-right">{{ Profit::rp($t['arpu']) }}</td>
                        <td class="px-3 py-3 text-right">{{ Profit::rp($t['revenue']) }}</td>
                        @foreach(array_keys(Profit::COST_COLUMNS) as $k)<td class="px-3 py-3 text-right">{{ Profit::rp($t['costs'][$k]) }}</td>@endforeach
                        <td class="px-3 py-3 text-right">{{ Profit::rp($t['cost_total']) }}</td>
                        <td class="px-3 py-3 text-right {{ $profitCls($t['profit']) }}">{{ Profit::rp($t['profit']) }}</td>
                        <td class="px-3 py-3 text-right {{ $profitCls($t['profit']) }}">{{ $margin($t['margin']) }}</td>
                    </tr>
                </tfoot>
            </table>
        </div>
        <p class="px-5 py-2 text-xs text-gray-400 border-t border-gray-100">Pelanggan dipetakan ke {{ $dimLabel }} menurut lokasinya saat ini (logika cakupan Bagi Hasil Investor). "{{ Profit::UNMAPPED_LABEL }}" = pelanggan/biaya yang tidak masuk {{ $dimLabel }} mana pun.</p>
    </div>

    {{-- Item biaya --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <div class="px-5 py-3 border-b border-gray-100 flex items-center justify-between gap-3">
            <h2 class="font-semibold text-gray-800"><i class="fas fa-receipt text-blue-500 mr-1"></i> Item Biaya per {{ $dimLabel }}</h2>
            @if($canManage)<a href="{{ route('profit.items.create', ['dimension' => $dimension]) }}" class="text-sm text-blue-600 hover:underline"><i class="fas fa-plus mr-1"></i> Tambah</a>@endif
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                    <tr>
                        <th class="px-4 py-3 text-left">{{ $dimLabel }}</th>
                        <th class="px-4 py-3 text-left">Biaya</th>
                        <th class="px-4 py-3 text-left">Sumber</th>
                        <th class="px-4 py-3 text-center">Alokasi</th>
                        <th class="px-4 py-3 text-right">{{ Profit::periodLabel($period) }}</th>
                        <th class="px-4 py-3 text-center">Status</th>
                        @if($canManage)<th class="px-4 py-3"></th>@endif
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($costItems as $it)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-3">{{ $it->scope_name ?: '#' . $it->scope_id }}</td>
                        <td class="px-4 py-3">{{ $it->name }}<div class="text-xs text-gray-500">{{ $it->categoryLabel() }}</div></td>
                        <td class="px-4 py-3 text-gray-600">{{ $it->sourceLabel() }}@if($it->source === 'fixed')<div class="text-xs">{{ Profit::rp($it->amount) }} / bulan</div>@elseif($it->source === 'finance_bill')<div class="text-xs">{{ $it->source_text }}</div>@endif</td>
                        <td class="px-4 py-3 text-center">{{ rtrim(rtrim(number_format((float) $it->allocation_percent, 2, ',', ''), '0'), ',') }}%</td>
                        <td class="px-4 py-3 text-right">{{ Profit::rp(Profit::itemAmount($it, $period)) }}</td>
                        <td class="px-4 py-3 text-center">
                            @if($it->activeIn($period))<span class="px-2 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-700">Berlaku</span>
                            @else<span class="px-2 py-0.5 rounded-full text-xs font-medium bg-gray-100 text-gray-600">Tidak berlaku</span>@endif
                            @if($it->start_period || $it->end_period)<div class="text-xs text-gray-400">{{ $it->start_period ?: '…' }} s/d {{ $it->end_period ?: '…' }}</div>@endif
                        </td>
                        @if($canManage)
                        <td class="px-4 py-3 text-right whitespace-nowrap">
                            <a href="{{ route('profit.items.edit', $it->id) }}" class="text-blue-600 hover:underline mr-2"><i class="fas fa-pen"></i></a>
                            <form method="POST" action="{{ route('profit.items.destroy', $it->id) }}" class="inline" onsubmit="return confirm('Hapus item biaya ini?')">
                                @csrf @method('DELETE')
                                <button type="submit" class="text-red-600 hover:underline"><i class="fas fa-trash"></i></button>
                            </form>
                        </td>
                        @endif
                    </tr>
                    @empty
                    <tr><td colspan="7" class="px-4 py-6 text-center text-gray-400">Belum ada item biaya untuk {{ $dimLabel }}.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @if($canManage)
    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <div class="px-5 py-3 border-b border-gray-100"><h2 class="font-semibold text-gray-800"><i class="fas fa-gear text-blue-500 mr-1"></i> Pengaturan</h2></div>
        <form method="POST" action="{{ route('profit.settings.update') }}" class="p-5 space-y-3">
            @csrf
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="profit_enabled" value="1" @checked($settings['profit_enabled']) class="rounded"> Aktifkan Laba per POP/Area (tampil di aplikasi staf)</label>
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="profit_exclude_tax" value="1" @checked($settings['profit_exclude_tax']) class="rounded"> Default: pendapatan tanpa PPN</label>
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="profit_investor_draft" value="1" @checked($settings['profit_investor_draft']) class="rounded"> Hitung juga laporan bagi hasil investor yang masih draft (default: hanya disetujui/dibayar)</label>
            <div class="max-w-xs">
                <label class="block text-xs text-gray-500">Biaya teknisi / bulan (0 = tidak dihitung)</label>
                <input type="number" name="profit_tech_cost" min="0" step="1000" value="{{ (float) $settings['profit_tech_cost'] }}" class="{{ $inp }}">
                <p class="text-xs text-gray-400 mt-1">Dibagi ke tiap {{ $dimLabel }} menurut porsi tiket (dibuat bulan itu) + tugas perawatan selesai bulan itu; tanpa pekerjaan → menurut jumlah pelanggan aktif.</p>
            </div>
            <button type="submit" class="px-4 py-2 bg-blue-600 text-white text-sm rounded-lg hover:bg-blue-700"><i class="fas fa-save mr-1"></i> Simpan</button>
        </form>
    </div>
    @endif
</div>
@endsection

@push('scripts')
<script>
(function () {
    const el = document.getElementById('profitTrend');
    if (!el || typeof Chart === 'undefined') return;
    const trend = @json($trend);
    const rp = v => 'Rp ' + Math.round(v).toLocaleString('id-ID');
    new Chart(el, {
        type: 'bar',
        data: {
            labels: trend.map(t => t.label),
            datasets: [
                { label: 'Pendapatan', data: trend.map(t => t.revenue), backgroundColor: 'rgba(59,130,246,0.6)' },
                { label: 'Biaya', data: trend.map(t => t.cost_total), backgroundColor: 'rgba(249,115,22,0.6)' },
                { label: 'Laba', type: 'line', data: trend.map(t => t.profit), borderColor: '#16a34a', backgroundColor: '#16a34a', tension: 0.3 },
            ],
        },
        options: {
            responsive: true, maintainAspectRatio: false,
            plugins: { tooltip: { callbacks: { label: c => c.dataset.label + ': ' + rp(c.parsed.y) } } },
            scales: { y: { ticks: { callback: v => rp(v) } } },
        },
    });
})();
</script>
@endpush
