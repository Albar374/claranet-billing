@extends('layouts.app')
@section('title', 'Target Sales')
@section('breadcrumb')
<span class="text-gray-400"><i class="fas fa-bullseye mr-1"></i> Target Sales & Papan Peringkat</span>
@endsection

@use('App\Support\Features\SalesTarget\SalesPerformance')
@section('content')
@php
    $inp = 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500';
    $t = $board['totals'];
    $q = array_filter(['period' => $period, 'zone_id' => $zoneId, 'sort' => $sort]);
    $bar = fn ($pct) => $pct === null ? 'bg-gray-200' : ($pct >= 100 ? 'bg-green-500' : ($pct >= 70 ? 'bg-blue-500' : ($pct >= 40 ? 'bg-yellow-500' : 'bg-red-500')));
    $medal = [1 => 'text-yellow-500', 2 => 'text-gray-400', 3 => 'text-amber-700'];
    $prevPeriod = \Carbon\Carbon::createFromFormat('Y-m-d', $period . '-01')->subMonth()->format('Y-m');
@endphp
<div class="space-y-5">

    <div class="flex flex-col md:flex-row md:items-end md:justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Target Sales & Papan Peringkat</h1>
            <p class="text-gray-500 text-sm mt-1">Capaian {{ SalesPerformance::periodLabel($period) }} dihitung langsung dari pelanggan baru (tanggal bergabung) yang tercatat atas nama sales, nilai MRC dari harga paketnya, serta lead yang masuk di bulan itu.</p>
        </div>
        <div class="flex gap-2 shrink-0">
            <a href="{{ route('sales-targets.export', $q) }}" class="inline-flex items-center gap-2 px-3 py-2 bg-green-600 text-white text-sm font-medium rounded-lg hover:bg-green-700"><i class="fas fa-file-excel"></i> Ekspor Peringkat</a>
            <a href="{{ route('sales-targets.export-area', ['period' => $period]) }}" class="inline-flex items-center gap-2 px-3 py-2 bg-white border border-gray-300 text-gray-700 text-sm font-medium rounded-lg hover:bg-gray-50"><i class="fas fa-file-excel text-green-600"></i> Ekspor per Area</a>
        </div>
    </div>

    @unless($settings['sales_target_enabled'])
    <div class="px-4 py-2.5 bg-yellow-50 border border-yellow-200 text-yellow-800 text-sm rounded-xl">
        <i class="fas fa-circle-info mr-1"></i> Fitur Target Sales sedang <b>nonaktif</b> — halaman ini tetap bisa dipakai admin untuk menyiapkan target, tetapi menu <b>Target Saya</b> belum tampil di portal & aplikasi sales.
    </div>
    @endunless

    @if($errors->any())
    <div class="px-4 py-2.5 bg-red-50 border border-red-200 text-red-700 text-sm rounded-xl">
        <ul class="list-disc list-inside">@foreach($errors->all() as $err)<li>{{ $err }}</li>@endforeach</ul>
    </div>
    @endif

    {{-- Filter --}}
    <form method="GET" action="{{ route('sales-targets.index') }}" class="bg-white rounded-xl border border-gray-100 shadow-sm px-4 py-3 flex flex-wrap items-end gap-3">
        <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Bulan</label>
            <select name="period" class="px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white">
                @foreach($periods as $val => $lbl)
                <option value="{{ $val }}" @selected($val === $period)>{{ $lbl }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Area</label>
            <select name="zone_id" class="px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white">
                <option value="">Semua area</option>
                @foreach($areas as $id => $name)
                <option value="{{ $id }}" @selected((int) $zoneId === (int) $id)>{{ $name }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Urutkan</label>
            <select name="sort" class="px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white">
                @foreach(SalesPerformance::SORTS as $val => $lbl)
                <option value="{{ $val }}" @selected($val === $sort)>{{ $lbl }}</option>
                @endforeach
            </select>
        </div>
        <button type="submit" class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-lg hover:bg-blue-700"><i class="fas fa-filter"></i> Tampilkan</button>
        @if($zoneId)
        <p class="text-xs text-gray-400 basis-full">Filter area hanya membatasi pelanggan baru & MRC. Lead tidak memiliki area, jadi funnel lead tetap dihitung untuk semua area.</p>
        @endif
    </form>

    {{-- Ringkasan --}}
    <div class="grid grid-cols-2 lg:grid-cols-5 gap-3">
        @foreach([
            ['Pelanggan Baru (sales)', number_format($t['customers']) . ($t['target_customers'] ? ' / ' . number_format($t['target_customers']) : ''), 'text-gray-800'],
            ['MRC Baru (sales)', SalesPerformance::rp($t['mrc']), 'text-blue-600'],
            ['Lead Masuk', number_format($t['leads']), 'text-gray-800'],
            ['Konversi Lead → Pasang', SalesPerformance::pct($t['conversion']), 'text-green-600'],
            ['Tanpa Sales Terdaftar', number_format($board['unattributed']['customers']) . ' plg · ' . SalesPerformance::rp($board['unattributed']['mrc']), 'text-gray-500'],
        ] as [$label, $val, $cls])
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm px-4 py-3">
            <p class="text-xs text-gray-500">{{ $label }}</p>
            <p class="text-lg font-bold {{ $cls }}">{{ $val }}</p>
        </div>
        @endforeach
    </div>

    {{-- Papan peringkat --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <div class="px-5 py-3 border-b border-gray-100 flex items-center justify-between gap-3">
            <h2 class="font-semibold text-gray-800"><i class="fas fa-trophy text-yellow-500 mr-1"></i> Papan Peringkat — {{ SalesPerformance::periodLabel($period) }}{{ $zoneId ? ' · ' . ($areas[$zoneId] ?? 'Area') : '' }}</h2>
            <span class="text-sm text-gray-500">{{ count($board['rows']) }} sales</span>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                    <tr>
                        <th class="px-4 py-3 text-center">#</th>
                        <th class="px-4 py-3 text-left">Sales</th>
                        <th class="px-4 py-3 text-left">Pelanggan Baru</th>
                        <th class="px-4 py-3 text-left">MRC Baru</th>
                        <th class="px-4 py-3 text-center">Lead</th>
                        <th class="px-4 py-3 text-center" title="Lead → ditindaklanjuti → request/survei → terpasang">Funnel</th>
                        <th class="px-4 py-3 text-center">Konversi</th>
                        <th class="px-4 py-3 text-center">Capaian</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($board['rows'] as $r)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-3 text-center font-bold">
                            @if(isset($medal[$r['rank']]) && ($r['score'] !== null || $r['customers'] > 0))
                            <i class="fas fa-medal {{ $medal[$r['rank']] }}"></i>
                            @else
                            {{ $r['rank'] }}
                            @endif
                        </td>
                        <td class="px-4 py-3">
                            <a href="{{ route('sales-targets.show', ['sales' => $r['sales_id'], 'period' => $period]) }}" class="font-medium text-blue-700 hover:underline">{{ $r['name'] }}</a>
                            @unless($r['is_active'])<span class="ml-1 px-1.5 py-0.5 rounded text-[10px] bg-gray-100 text-gray-500">nonaktif</span>@endunless
                        </td>
                        <td class="px-4 py-3 min-w-[150px]">
                            <div class="flex justify-between text-xs"><span class="font-semibold text-gray-800">{{ number_format($r['customers']) }}{{ $r['target_customers'] ? ' / ' . number_format($r['target_customers']) : '' }}</span><span class="text-gray-500">{{ SalesPerformance::pct($r['pct_customers']) }}</span></div>
                            @if($r['target_customers'])
                            <div class="h-1.5 bg-gray-100 rounded-full mt-1"><div class="h-1.5 rounded-full {{ $bar($r['pct_customers']) }}" style="width: {{ min(100, (float) $r['pct_customers']) }}%"></div></div>
                            @endif
                            <div class="text-[11px] text-gray-400 mt-0.5">{{ number_format($r['active']) }} aktif</div>
                        </td>
                        <td class="px-4 py-3 min-w-[170px]">
                            <div class="flex justify-between text-xs gap-2"><span class="font-semibold text-gray-800">{{ SalesPerformance::rp($r['mrc']) }}</span><span class="text-gray-500">{{ SalesPerformance::pct($r['pct_mrc']) }}</span></div>
                            @if($r['target_mrc'] > 0)
                            <div class="h-1.5 bg-gray-100 rounded-full mt-1"><div class="h-1.5 rounded-full {{ $bar($r['pct_mrc']) }}" style="width: {{ min(100, (float) $r['pct_mrc']) }}%"></div></div>
                            <div class="text-[11px] text-gray-400 mt-0.5">target {{ SalesPerformance::rp($r['target_mrc']) }}</div>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-center">
                            {{ number_format($r['funnel']['leads']) }}{{ $r['target_leads'] ? ' / ' . number_format($r['target_leads']) : '' }}
                        </td>
                        <td class="px-4 py-3 text-center text-xs text-gray-600 whitespace-nowrap">
                            {{ $r['funnel']['leads'] }} <i class="fas fa-angle-right text-gray-300"></i> {{ $r['funnel']['followed'] }} <i class="fas fa-angle-right text-gray-300"></i> {{ $r['funnel']['requests'] }} <i class="fas fa-angle-right text-gray-300"></i> <b>{{ $r['funnel']['closed'] }}</b>
                        </td>
                        <td class="px-4 py-3 text-center">{{ SalesPerformance::pct($r['funnel']['conversion']) }}</td>
                        <td class="px-4 py-3 text-center">
                            @if($r['score'] !== null)
                            <span class="px-2 py-0.5 rounded-full text-xs font-semibold {{ $r['score'] >= 100 ? 'bg-green-100 text-green-700' : ($r['score'] >= 70 ? 'bg-blue-100 text-blue-700' : ($r['score'] >= 40 ? 'bg-yellow-100 text-yellow-700' : 'bg-red-100 text-red-700')) }}">{{ SalesPerformance::pct($r['score']) }}</span>
                            @else
                            <span class="text-xs text-gray-400">tanpa target</span>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="8" class="px-5 py-6 text-center text-gray-400">Belum ada data sales. Tambahkan sales di menu <a href="{{ route('sales.index') }}" class="text-blue-600 hover:underline">Sales</a>.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <p class="px-5 py-3 border-t border-gray-100 text-xs text-gray-400">Funnel: lead masuk → ditindaklanjuti (dihubungi/tertarik) → request pemasangan/survei → terpasang (pelanggan baru bulan ini). Capaian = rata-rata persen target yang diisi (pelanggan, MRC, lead; tiap komponen maks {{ (int) SalesPerformance::SCORE_CAP }}%). Pelanggan dihitung dari kolom Sales pada data pelanggan (akun user sales atau nama sales).</p>
    </div>

    {{-- Per area --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <div class="px-5 py-3 border-b border-gray-100 flex items-center justify-between gap-3">
            <h2 class="font-semibold text-gray-800"><i class="fas fa-map-location-dot text-blue-500 mr-1"></i> Capaian per Area</h2>
            <span class="text-xs text-gray-400">Semua pelanggan baru di area (dengan / tanpa sales)</span>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                    <tr>
                        <th class="px-4 py-3 text-left">Area</th>
                        <th class="px-4 py-3 text-left">Pelanggan Baru</th>
                        <th class="px-4 py-3 text-left">MRC Baru</th>
                        <th class="px-4 py-3 text-center">Capaian</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($areaRows as $r)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-3 font-medium text-gray-800">
                            <a href="{{ route('sales-targets.index', ['period' => $period, 'zone_id' => $r['zone_id']]) }}" class="hover:underline">{{ $r['name'] }}</a>
                        </td>
                        <td class="px-4 py-3 min-w-[150px]">
                            <div class="flex justify-between text-xs"><span class="font-semibold">{{ number_format($r['customers']) }}{{ $r['target_customers'] ? ' / ' . number_format($r['target_customers']) : '' }}</span><span class="text-gray-500">{{ SalesPerformance::pct($r['pct_customers']) }}</span></div>
                            @if($r['target_customers'])
                            <div class="h-1.5 bg-gray-100 rounded-full mt-1"><div class="h-1.5 rounded-full {{ $bar($r['pct_customers']) }}" style="width: {{ min(100, (float) $r['pct_customers']) }}%"></div></div>
                            @endif
                        </td>
                        <td class="px-4 py-3 min-w-[170px]">
                            <div class="flex justify-between text-xs gap-2"><span class="font-semibold">{{ SalesPerformance::rp($r['mrc']) }}</span><span class="text-gray-500">{{ SalesPerformance::pct($r['pct_mrc']) }}</span></div>
                            @if($r['target_mrc'] > 0)
                            <div class="h-1.5 bg-gray-100 rounded-full mt-1"><div class="h-1.5 rounded-full {{ $bar($r['pct_mrc']) }}" style="width: {{ min(100, (float) $r['pct_mrc']) }}%"></div></div>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-center">{{ $r['score'] !== null ? SalesPerformance::pct($r['score']) : '—' }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="4" class="px-5 py-6 text-center text-gray-400">Belum ada pelanggan baru atau target area di bulan ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Target --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <div class="px-5 py-3 border-b border-gray-100 flex items-center justify-between gap-3">
            <h2 class="font-semibold text-gray-800"><i class="fas fa-bullseye text-red-500 mr-1"></i> Target {{ SalesPerformance::periodLabel($period) }}</h2>
            <span class="text-sm text-gray-500">{{ $targets->count() }} target</span>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                    <tr>
                        <th class="px-4 py-3 text-left">Jenis</th>
                        <th class="px-4 py-3 text-left">Sales / Area</th>
                        <th class="px-4 py-3 text-center">Pelanggan Baru</th>
                        <th class="px-4 py-3 text-right">MRC Baru</th>
                        <th class="px-4 py-3 text-center">Lead</th>
                        <th class="px-4 py-3 text-left">Catatan</th>
                        <th class="px-4 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($targets as $tg)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-3 text-gray-600">{{ $tg->scopeLabel() }}</td>
                        <td class="px-4 py-3 font-medium text-gray-800">{{ $tg->targetName() }}</td>
                        <td class="px-4 py-3 text-center">{{ number_format($tg->target_customers) }}</td>
                        <td class="px-4 py-3 text-right">{{ SalesPerformance::rp($tg->target_mrc) }}</td>
                        <td class="px-4 py-3 text-center">{{ $tg->target_leads !== null ? number_format($tg->target_leads) : '—' }}</td>
                        <td class="px-4 py-3 text-gray-500 text-xs">{{ $tg->notes }}</td>
                        <td class="px-4 py-3 text-right whitespace-nowrap">
                            @if($canManage)
                            <form method="POST" action="{{ route('sales-targets.targets.destroy', $tg->id) }}" class="inline" onsubmit="return confirm('Hapus target ini?');">
                                @csrf @method('DELETE')
                                <button type="submit" class="text-red-600 hover:underline text-xs"><i class="fas fa-trash"></i> Hapus</button>
                            </form>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="7" class="px-5 py-6 text-center text-gray-400">Belum ada target untuk bulan ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($canManage)
        <form method="POST" action="{{ route('sales-targets.targets.store') }}" x-data="{ scope: '{{ old('scope', 'sales') }}' }"
              class="border-t border-gray-100 p-5 grid grid-cols-1 sm:grid-cols-7 gap-3 items-end">
            @csrf
            <input type="hidden" name="period" value="{{ $period }}">
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Jenis</label>
                <select name="scope" x-model="scope" class="{{ $inp }} bg-white">
                    @foreach(\App\Support\Features\SalesTarget\SalesTarget::SCOPES as $val => $lbl)
                    <option value="{{ $val }}">{{ $lbl }}</option>
                    @endforeach
                </select>
            </div>
            <div class="sm:col-span-2">
                <label class="block text-xs font-medium text-gray-600 mb-1">Sales / Area</label>
                <select name="sales_id" x-show="scope === 'sales'" :disabled="scope !== 'sales'" class="{{ $inp }} bg-white">
                    <option value="">— pilih sales —</option>
                    @foreach($salesPeople as $s)
                    <option value="{{ $s->id }}" @selected((int) old('sales_id') === (int) $s->id)>{{ $s->name }}{{ $s->is_active ? '' : ' (nonaktif)' }}</option>
                    @endforeach
                </select>
                <select name="zone_id" x-show="scope === 'area'" x-cloak :disabled="scope !== 'area'" class="{{ $inp }} bg-white">
                    <option value="">— pilih area —</option>
                    @foreach($areas as $id => $name)
                    <option value="{{ $id }}" @selected((int) old('zone_id') === (int) $id)>{{ $name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Pelanggan baru</label>
                <input type="number" name="target_customers" min="0" max="100000" value="{{ old('target_customers') }}" class="{{ $inp }}">
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">MRC baru (Rp)</label>
                <input type="number" name="target_mrc" min="0" step="1" value="{{ old('target_mrc') }}" class="{{ $inp }}">
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Lead (opsional)</label>
                <input type="number" name="target_leads" min="0" max="1000000" value="{{ old('target_leads') }}" class="{{ $inp }}">
            </div>
            <div>
                <button type="submit" class="w-full inline-flex justify-center items-center gap-1 px-3 py-2 bg-blue-600 text-white text-sm font-medium rounded-lg hover:bg-blue-700"><i class="fas fa-save"></i> Simpan</button>
            </div>
            <div class="sm:col-span-7">
                <input type="text" name="notes" maxlength="255" value="{{ old('notes') }}" placeholder="Catatan (opsional)" class="{{ $inp }}">
                <p class="text-xs text-gray-400 mt-1">Sales/area yang sudah punya target di bulan ini akan diperbarui. Target massal bisa diimpor dari Pengaturan → Import Data (Target Sales).</p>
            </div>
        </form>
        <form method="POST" action="{{ route('sales-targets.copy.store') }}" class="border-t border-gray-100 px-5 py-3 flex flex-wrap items-center gap-2 text-sm"
              onsubmit="return confirm('Salin target {{ SalesPerformance::periodLabel($prevPeriod) }} ke {{ SalesPerformance::periodLabel($period) }}? Target yang sudah ada tidak ditimpa.');">
            @csrf
            <input type="hidden" name="from" value="{{ $prevPeriod }}">
            <input type="hidden" name="to" value="{{ $period }}">
            <button type="submit" class="inline-flex items-center gap-1 px-3 py-1.5 bg-white border border-gray-300 text-gray-700 rounded-lg hover:bg-gray-50"><i class="fas fa-copy"></i> Salin target dari {{ SalesPerformance::periodLabel($prevPeriod) }}</button>
        </form>
        @endif
    </div>

    @if($canManage)
    <form method="POST" action="{{ route('sales-targets.settings.update') }}" class="bg-white rounded-xl border border-gray-100 shadow-sm p-5 space-y-3">
        @csrf
        <h2 class="font-semibold text-gray-800"><i class="fas fa-sliders text-blue-500 mr-1"></i> Pengaturan</h2>
        <label class="flex items-start gap-2 text-sm text-gray-700">
            <input type="checkbox" name="sales_target_enabled" value="1" @checked($settings['sales_target_enabled']) class="rounded mt-0.5">
            Aktifkan Target Sales (menu <b>Target Saya</b> tampil di portal sales & aplikasi staf untuk sales yang terhubung ke akun user)
        </label>
        <p class="text-xs text-gray-400">Perhitungan komisi tidak terpengaruh. Hubungkan sales ke akun user di menu Sales agar pelanggan & lead yang dibuat lewat akunnya ikut terhitung.</p>
        <button type="submit" class="inline-flex items-center gap-2 px-4 py-2 bg-gray-800 text-white text-sm font-medium rounded-xl hover:bg-gray-700">
            <i class="fas fa-save"></i> Simpan
        </button>
    </form>
    @endif
</div>
@endsection
