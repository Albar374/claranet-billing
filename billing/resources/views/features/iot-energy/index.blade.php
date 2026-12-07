@extends('layouts.app')
@section('title', 'Energi & Biaya Listrik')
@section('breadcrumb')
<span class="text-gray-400">IoT</span>
<i class="fas fa-chevron-right text-gray-300 text-xs"></i>
<span class="text-gray-600">Energi &amp; Biaya Listrik</span>
@endsection

@use('App\Support\Features\Iot\Energy\Energy')
@section('content')
@php
    $inp = 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500';
    $rp = fn ($v) => $hideMoney ? 'Rp ••••' : Energy::rp($v);
    $kwh = fn ($v) => number_format((float) $v, 2, ',', '.');
    $q = array_filter(['period' => $period, 'type' => $type, 'loc' => $locType ? $locType . ':' . ($locId ?? 0) : null]);
    $tot = $report['totals'];
    $th = 'px-4 py-2 text-right font-semibold whitespace-nowrap';
    $td = 'px-4 py-2 text-right whitespace-nowrap';
@endphp
<div class="space-y-5">

    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Energi &amp; Biaya Listrik</h1>
            <p class="text-gray-500 text-sm mt-1">kWh harian dari perangkat IoT (counter energi kWh meter / stop kontak pintar, atau integrasi daya W) × tarif listrik, per POP / lokasi — {{ Energy::periodLabel($period) }}.</p>
        </div>
        @if($ready)
        <div class="flex flex-wrap gap-2">
            @if(\Illuminate\Support\Facades\Route::has('iot.index'))
            <a href="{{ route('iot.index') }}" class="inline-flex items-center gap-2 px-4 py-2 bg-white border border-gray-300 text-gray-700 text-sm font-medium rounded-xl hover:bg-gray-50"><i class="fas fa-microchip"></i> Perangkat IoT</a>
            @endif
            <a href="{{ route('iot.energy.export', $q) }}" class="inline-flex items-center gap-2 px-4 py-2 bg-white border border-gray-300 text-gray-700 text-sm font-medium rounded-xl hover:bg-gray-50"><i class="fas fa-file-excel text-green-600"></i> Ekspor Excel</a>
        </div>
        @endif
    </div>

    @if(!$ready)
    <div class="bg-amber-50 border border-amber-200 text-amber-800 px-4 py-3 rounded-xl text-sm"><i class="fas fa-circle-info mr-1"></i> Tabel Energi IoT belum ada. Jalankan <code>php artisan migrate</code>.</div>
    @else

    @unless($enabled)
    <div class="px-4 py-2.5 bg-yellow-50 border border-yellow-200 text-yellow-800 text-sm rounded-xl">
        <i class="fas fa-circle-info mr-1"></i> Modul <b>Perangkat IoT</b> sedang nonaktif — perhitungan energi harian otomatis tidak berjalan. Halaman ini tetap bisa dipakai untuk menyiapkan tarif.
    </div>
    @endunless

    <form method="GET" action="{{ route('iot.energy.index') }}" class="bg-white rounded-xl shadow-sm border border-gray-100 px-5 py-3 flex flex-wrap items-end gap-3">
        <div><label class="block text-xs text-gray-500">Periode</label>
            <select name="period" class="{{ $inp }} bg-white">
                @foreach($periods as $k => $v)<option value="{{ $k }}" @selected($period === $k)>{{ $v }}</option>@endforeach
                @unless(isset($periods[$period]))<option value="{{ $period }}" selected>{{ Energy::periodLabel($period) }}</option>@endunless
            </select>
        </div>
        <div><label class="block text-xs text-gray-500">Jenis lokasi</label>
            <select name="type" class="{{ $inp }} bg-white">
                <option value="">Semua lokasi</option>
                @foreach(Energy::LOCATION_TYPES as $k => $v)<option value="{{ $k }}" @selected($type === $k)>{{ $v }}</option>@endforeach
            </select>
        </div>
        <button type="submit" class="px-3 py-2 bg-gray-800 text-white text-sm rounded-lg hover:bg-gray-700"><i class="fas fa-filter mr-1"></i> Tampilkan</button>
        @if($locType)
        <a href="{{ route('iot.energy.index', array_filter(['period' => $period, 'type' => $type])) }}" class="px-3 py-2 border border-gray-200 rounded-lg text-sm text-gray-600 hover:bg-gray-50"><i class="fas fa-xmark mr-1"></i> {{ $locName }}</a>
        @endif
    </form>

    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4">
            <p class="text-xs text-gray-500">Total energi</p>
            <p class="text-xl font-bold text-gray-800 mt-1">{{ $kwh($tot['kwh']) }} <span class="text-sm font-normal text-gray-500">kWh</span></p>
        </div>
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4">
            <p class="text-xs text-gray-500">Total biaya listrik</p>
            <p class="text-xl font-bold text-orange-600 mt-1">{{ $rp($tot['cost']) }}</p>
        </div>
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4">
            <p class="text-xs text-gray-500">Lokasi / perangkat</p>
            <p class="text-xl font-bold text-gray-800 mt-1">{{ count($report['rows']) }} <span class="text-sm font-normal text-gray-500">/ {{ $tot['devices'] }}</span></p>
        </div>
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4">
            <p class="text-xs text-gray-500">Tarif umum</p>
            <p class="text-xl font-bold text-gray-800 mt-1">{{ $hideMoney ? '••••' : number_format($tariff, 2, ',', '.') }} <span class="text-sm font-normal text-gray-500">Rp/kWh</span></p>
        </div>
    </div>

    {{-- Per lokasi --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <div class="px-5 py-3 border-b border-gray-100">
            <h2 class="font-semibold text-gray-800"><i class="fas fa-location-dot text-blue-500 mr-1"></i> Per Lokasi — {{ Energy::periodLabel($period) }}</h2>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-gray-50 text-gray-600">
                    <tr>
                        <th class="px-4 py-2 text-left font-semibold">Lokasi</th>
                        <th class="{{ $th }}">Perangkat</th>
                        <th class="{{ $th }}">Hari ber-data</th>
                        <th class="{{ $th }}">kWh</th>
                        <th class="{{ $th }}">Tarif</th>
                        <th class="{{ $th }}">Biaya</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($report['rows'] as $r)
                    @php $key = ($r['type'] ?? 'none') . ':' . ($r['id'] ?? 0); @endphp
                    <tr class="{{ ($locType ? $locType . ':' . ($locId ?? 0) : null) === $key ? 'bg-blue-50' : 'hover:bg-gray-50' }}">
                        <td class="px-4 py-2">
                            <a href="{{ route('iot.energy.index', array_filter(['period' => $period, 'type' => $type, 'loc' => $key])) }}" class="text-blue-600 hover:underline font-medium">{{ $r['name'] }}</a>
                        </td>
                        <td class="{{ $td }}">{{ $r['devices'] }}</td>
                        <td class="{{ $td }}">{{ $r['days'] }}</td>
                        <td class="{{ $td }} font-semibold">{{ $kwh($r['kwh']) }}</td>
                        <td class="{{ $td }} text-gray-500">{{ $hideMoney ? '••••' : number_format($r['tariff'], 2, ',', '.') }}</td>
                        <td class="{{ $td }} font-semibold text-orange-600">{{ $rp($r['cost']) }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="6" class="px-4 py-6 text-center text-gray-400">Belum ada data energi untuk periode ini. Pastikan perangkat melaporkan <code>energy_kwh</code> atau <code>power</code> dan perhitungan harian (<code>iot:energy-daily</code>) sudah berjalan.</td></tr>
                    @endforelse
                </tbody>
                @if($report['rows'])
                <tfoot class="bg-gray-50 font-semibold">
                    <tr>
                        <td class="px-4 py-2">Total</td>
                        <td class="{{ $td }}">{{ $tot['devices'] }}</td>
                        <td class="{{ $td }}"></td>
                        <td class="{{ $td }}">{{ $kwh($tot['kwh']) }}</td>
                        <td class="{{ $td }}"></td>
                        <td class="{{ $td }} text-orange-600">{{ $rp($tot['cost']) }}</td>
                    </tr>
                </tfoot>
                @endif
            </table>
        </div>
    </div>

    {{-- Tren 12 bulan --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <div class="px-5 py-3 border-b border-gray-100">
            <h2 class="font-semibold text-gray-800"><i class="fas fa-chart-column text-blue-500 mr-1"></i> Tren {{ Energy::TREND_MONTHS }} Bulan — {{ $locName ?? ($type ? Energy::LOCATION_TYPES[$type] : 'Semua lokasi') }}</h2>
        </div>
        <div class="p-4" style="height: 300px"><canvas id="ieTrend"></canvas></div>
    </div>

    {{-- Per perangkat --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <div class="px-5 py-3 border-b border-gray-100">
            <h2 class="font-semibold text-gray-800"><i class="fas fa-plug text-blue-500 mr-1"></i> Per Perangkat{{ $locName ? ' — ' . $locName : '' }}</h2>
            <p class="text-xs text-gray-500 mt-0.5">Perangkat yang dikecualikan (mis. stop kontak di belakang kWh meter utama POP) tidak ikut total &amp; posting agar tidak terhitung ganda.</p>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-gray-50 text-gray-600">
                    <tr>
                        <th class="px-4 py-2 text-left font-semibold">Perangkat</th>
                        <th class="px-4 py-2 text-left font-semibold">Lokasi</th>
                        <th class="px-4 py-2 text-left font-semibold">Metode</th>
                        <th class="{{ $th }}">Hari</th>
                        <th class="{{ $th }}">kWh</th>
                        <th class="{{ $th }}">Biaya</th>
                        @if($canManage)<th class="px-4 py-2"></th>@endif
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($devices as $d)
                    <tr class="{{ $d['excluded'] ? 'text-gray-400' : '' }}">
                        <td class="px-4 py-2">
                            <span class="font-medium {{ $d['excluded'] ? 'line-through' : 'text-gray-800' }}">{{ $d['name'] }}</span>
                            <span class="text-xs text-gray-400">{{ $d['type'] }}</span>
                            @if($d['excluded'])<span class="ml-1 text-xs px-1.5 py-0.5 rounded bg-gray-100 text-gray-500">dikecualikan</span>@endif
                        </td>
                        <td class="px-4 py-2">{{ $d['location'] }}</td>
                        <td class="px-4 py-2 text-xs">{{ Energy::METHOD_LABELS[$d['method']] ?? $d['method'] }}</td>
                        <td class="{{ $td }}">{{ $d['days'] }}</td>
                        <td class="{{ $td }} font-semibold">{{ $kwh($d['kwh']) }}</td>
                        <td class="{{ $td }}">{{ $rp($d['cost']) }}</td>
                        @if($canManage)
                        <td class="px-4 py-2 text-right">
                            <form method="POST" action="{{ route('iot.energy.devices.update', $d['device_id']) }}">
                                @csrf
                                <input type="hidden" name="exclude" value="{{ $d['excluded'] ? 0 : 1 }}">
                                <button type="submit" class="text-xs px-2 py-1 border border-gray-200 rounded-lg hover:bg-gray-50 text-gray-600">{{ $d['excluded'] ? 'Hitung lagi' : 'Kecualikan' }}</button>
                            </form>
                        </td>
                        @endif
                    </tr>
                    @empty
                    <tr><td colspan="{{ $canManage ? 7 : 6 }}" class="px-4 py-6 text-center text-gray-400">Tidak ada perangkat ber-data energi.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @if($canManage)
    <div class="grid lg:grid-cols-2 gap-5">
        {{-- Pengaturan --}}
        <div class="bg-white rounded-xl shadow-sm border border-gray-100">
            <div class="px-5 py-3 border-b border-gray-100"><h2 class="font-semibold text-gray-800"><i class="fas fa-gear text-gray-500 mr-1"></i> Pengaturan Energi</h2></div>
            <form method="POST" action="{{ route('iot.energy.settings.update') }}" class="p-5 space-y-4 text-sm">
                @csrf
                <div>
                    <label class="block text-xs text-gray-500 mb-1">Tarif listrik umum (Rp/kWh)</label>
                    <input type="number" step="0.01" min="0" name="iot_energy_tariff" value="{{ $tariff }}" class="{{ $inp }}" required>
                    <p class="text-xs text-gray-400 mt-1">Dipakai bila lokasi tidak punya tarif khusus. Contoh tarif PLN 1.444,70 Rp/kWh.</p>
                </div>
                <label class="flex items-start gap-2">
                    <input type="checkbox" name="iot_energy_post_profit" value="1" @checked($postProfit) class="rounded mt-0.5" @disabled(!$profitReady)>
                    <span>Posting biaya listrik bulanan ke <b>Laba per POP</b> otomatis
                        <span class="block text-xs text-gray-400">Satu item biaya "Listrik (IoT)" per POP/ODC per bulan (kategori Listrik), diperbarui tiap perhitungan harian.{{ $profitReady ? '' : ' Modul Laba per POP belum tersedia.' }}</span></span>
                </label>
                <button type="submit" class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-lg font-semibold">Simpan</button>
            </form>
            <div class="px-5 pb-5 flex flex-wrap gap-2 text-sm">
                <form method="POST" action="{{ route('iot.energy.recalculate.store') }}" onsubmit="return confirm('Hitung ulang energi {{ Energy::periodLabel($period) }}?')">
                    @csrf
                    <input type="hidden" name="period" value="{{ $period }}">
                    <button type="submit" class="px-3 py-2 border border-gray-300 rounded-lg hover:bg-gray-50 text-gray-700"><i class="fas fa-rotate mr-1"></i> Hitung ulang {{ Energy::periodLabel($period) }}</button>
                </form>
                @if($profitReady)
                <form method="POST" action="{{ route('iot.energy.posting.store') }}" onsubmit="return confirm('Posting biaya listrik {{ Energy::periodLabel($period) }} ke Laba per POP?')">
                    @csrf
                    <input type="hidden" name="period" value="{{ $period }}">
                    <button type="submit" class="px-3 py-2 border border-gray-300 rounded-lg hover:bg-gray-50 text-gray-700"><i class="fas fa-share-from-square mr-1"></i> Posting ke Laba per POP</button>
                </form>
                @endif
            </div>
        </div>

        {{-- Tarif per lokasi --}}
        <div class="bg-white rounded-xl shadow-sm border border-gray-100">
            <div class="px-5 py-3 border-b border-gray-100"><h2 class="font-semibold text-gray-800"><i class="fas fa-bolt text-amber-500 mr-1"></i> Tarif Khusus per Lokasi</h2></div>
            <div class="p-5 space-y-4 text-sm">
                <form method="POST" action="{{ route('iot.energy.tariffs.store') }}" class="grid grid-cols-1 sm:grid-cols-3 gap-2 items-end">
                    @csrf
                    <div class="sm:col-span-3">
                        <label class="block text-xs text-gray-500 mb-1">Lokasi</label>
                        <select name="location" class="{{ $inp }} bg-white" required>
                            <option value="">— pilih —</option>
                            @foreach($locOptions as $lt => $opts)
                            <optgroup label="{{ Energy::LOCATION_TYPES[$lt] ?? $lt }}">
                                @foreach($opts as $oid => $oname)<option value="{{ $lt }}:{{ $oid }}">{{ $oname }}</option>@endforeach
                            </optgroup>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs text-gray-500 mb-1">Tarif (Rp/kWh)</label>
                        <input type="number" step="0.01" min="0" name="tariff" class="{{ $inp }}" required>
                    </div>
                    <div>
                        <label class="block text-xs text-gray-500 mb-1">Catatan</label>
                        <input type="text" name="notes" maxlength="191" class="{{ $inp }}" placeholder="mis. golongan B2">
                    </div>
                    <button type="submit" class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-lg font-semibold">Simpan</button>
                </form>
                <table class="min-w-full text-sm">
                    <tbody class="divide-y divide-gray-100">
                        @forelse($tariffs as $t)
                        <tr>
                            <td class="py-2">{{ $t['label'] }} @if($t['notes'])<span class="text-xs text-gray-400">· {{ $t['notes'] }}</span>@endif</td>
                            <td class="py-2 text-right whitespace-nowrap">{{ $hideMoney ? '••••' : number_format($t['tariff'], 2, ',', '.') }} Rp/kWh</td>
                            <td class="py-2 text-right">
                                <form method="POST" action="{{ route('iot.energy.tariffs.destroy', $t['id']) }}" onsubmit="return confirm('Hapus tarif khusus {{ addslashes($t['label']) }}?')">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="text-red-500 hover:text-red-700" title="Hapus"><i class="fas fa-trash"></i></button>
                                </form>
                            </td>
                        </tr>
                        @empty
                        <tr><td class="py-3 text-gray-400">Belum ada tarif khusus — semua lokasi memakai tarif umum.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    @endif

    @endif
</div>
@endsection

@push('scripts')
<script>
(function () {
    const el = document.getElementById('ieTrend');
    const trend = @json($trend);
    if (!el || !trend || typeof Chart === 'undefined') return;
    const datasets = [{ type: 'bar', label: 'kWh', data: trend.kwh, backgroundColor: '#3b82f6', yAxisID: 'y' }];
    if (trend.cost) datasets.push({ type: 'line', label: 'Biaya (Rp)', data: trend.cost, borderColor: '#f97316', backgroundColor: '#f97316', tension: 0.3, yAxisID: 'y1' });
    new Chart(el, {
        data: { labels: trend.labels, datasets },
        options: {
            responsive: true, maintainAspectRatio: false, interaction: { mode: 'index', intersect: false },
            plugins: { tooltip: { callbacks: { label: c => c.dataset.yAxisID === 'y1'
                ? c.dataset.label + ': Rp ' + Math.round(c.parsed.y).toLocaleString('id-ID')
                : c.dataset.label + ': ' + c.parsed.y.toLocaleString('id-ID', { maximumFractionDigits: 2 }) } } },
            scales: {
                y: { beginAtZero: true, title: { display: true, text: 'kWh' } },
                y1: { display: !!trend.cost, beginAtZero: true, position: 'right', grid: { drawOnChartArea: false },
                      ticks: { callback: v => 'Rp ' + Math.round(v).toLocaleString('id-ID') } },
            },
        },
    });
})();
</script>
@endpush
