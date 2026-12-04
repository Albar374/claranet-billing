@extends('layouts.app')
@section('title', 'Kapasitas Jaringan')
@section('breadcrumb')
<span class="text-gray-400">Infrastruktur</span>
<i class="fas fa-chevron-right text-gray-300 text-xs"></i>
<span class="text-gray-600">Kapasitas Jaringan</span>
@endsection

@section('content')
@php
    $__lv = [
        'ok' => 'bg-green-100 text-green-700', 'warn' => 'bg-amber-100 text-amber-700',
        'full' => 'bg-red-100 text-red-700', 'none' => 'bg-gray-100 text-gray-600',
    ];
    $__bar = ['ok' => 'bg-green-500', 'warn' => 'bg-amber-500', 'full' => 'bg-red-500', 'none' => 'bg-gray-300'];
    $__levels = \App\Support\Features\Capacity\Capacity::LEVELS;
@endphp
<div class="space-y-5" x-data="{ showSettings: {{ $enabled ? 'false' : 'true' }} }">

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Kapasitas Jaringan</h1>
            <p class="text-gray-500 text-sm mt-1">Keterisian port ODP &amp; ODC, serta permintaan pemasangan yang belum tercover sebagai petunjuk ekspansi.</p>
        </div>
        @if($canEdit)
        <button type="button" @click="showSettings = !showSettings"
                class="inline-flex items-center gap-2 px-4 py-2.5 bg-white border border-gray-200 hover:bg-gray-50 text-gray-700 text-sm font-semibold rounded-xl transition-colors">
            <i class="fas fa-gear"></i> Pengaturan
        </button>
        @endif
    </div>

    @if(session('success'))
    <div class="bg-green-50 border border-green-200 text-green-700 px-4 py-3 rounded-xl text-sm flex items-center gap-2"><i class="fas fa-check-circle"></i> {{ session('success') }}</div>
    @endif
    @if(session('error'))
    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-sm flex items-center gap-2"><i class="fas fa-circle-exclamation"></i> {{ session('error') }}</div>
    @endif
    @if($errors->any())
    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-sm">{{ $errors->first() }}</div>
    @endif

    @if($canEdit)
    <form x-show="showSettings" x-cloak method="POST" action="{{ route('capacity.settings.update') }}"
          class="bg-white rounded-xl shadow-sm border border-gray-100 p-5 space-y-4">
        @csrf @method('PUT')
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 text-sm">
            <div class="space-y-3">
                <label class="flex items-center gap-2"><input type="checkbox" name="capacity_enabled" value="1" class="rounded" @checked($settings['capacity_enabled'])> Aktifkan Kapasitas Jaringan</label>
                <label class="flex items-center gap-2"><input type="checkbox" name="capacity_notify_enabled" value="1" class="rounded" @checked($settings['capacity_notify_enabled'])> Notifikasi staf harian (07:30) saat ODP/ODC menjadi hampir penuh / penuh</label>
                @unless($ready)<p class="text-xs text-amber-600">Tabel penanda notifikasi belum ada — jalankan migrasi agar notifikasi bisa berjalan.</p>@endunless
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <label class="block">
                    <span class="text-gray-600">Hampir penuh bila terisi ≥ (%)</span>
                    <input type="number" name="capacity_warn_pct" min="1" max="100" value="{{ $settings['capacity_warn_pct'] }}" class="mt-1 w-full border border-gray-200 rounded-lg px-3 py-2">
                </label>
                <label class="block">
                    <span class="text-gray-600">Permintaan dihitung (hari terakhir)</span>
                    <input type="number" name="capacity_demand_days" min="1" max="3650" value="{{ $settings['capacity_demand_days'] }}" class="mt-1 w-full border border-gray-200 rounded-lg px-3 py-2">
                </label>
            </div>
        </div>
        <div class="flex justify-end">
            <button type="submit" class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold rounded-xl">Simpan</button>
        </div>
    </form>
    @endif

    @if(!$enabled)
    <div class="bg-amber-50 border border-amber-200 text-amber-800 px-4 py-3 rounded-xl text-sm">
        <i class="fas fa-power-off mr-1"></i> Fitur Kapasitas Jaringan sedang <b>nonaktif</b>. {{ $canEdit ? 'Aktifkan lewat Pengaturan.' : 'Hubungi admin untuk mengaktifkan.' }}
    </div>
    @else

    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
            <div class="text-xs text-gray-500">Port ODP terisi</div>
            <div class="text-2xl font-bold text-gray-800">{{ $summary['pct'] !== null ? number_format($summary['pct'], 1, ',', '.') . '%' : '–' }}</div>
            <div class="text-xs text-gray-400">{{ number_format($summary['ports_used']) }} / {{ number_format($summary['ports']) }} port · {{ number_format($summary['ports_free']) }} kosong</div>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
            <div class="text-xs text-gray-500">ODP aktif</div>
            <div class="text-2xl font-bold text-gray-800">{{ number_format($summary['odp_total']) }}</div>
            <div class="text-xs"><span class="text-amber-600">{{ $summary['odp_warn'] }} hampir penuh</span> · <span class="text-red-600">{{ $summary['odp_full'] }} penuh</span></div>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
            <div class="text-xs text-gray-500">ODC aktif</div>
            <div class="text-2xl font-bold text-gray-800">{{ number_format($summary['odc_total']) }}</div>
            <div class="text-xs"><span class="text-amber-600">{{ $summary['odc_warn'] }} hampir penuh</span> · <span class="text-red-600">{{ $summary['odc_full'] }} penuh</span></div>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
            <div class="text-xs text-gray-500">Ambang peringatan</div>
            <div class="text-2xl font-bold text-gray-800">{{ $settings['capacity_warn_pct'] }}%</div>
            <div class="text-xs text-gray-400">Notifikasi staf {{ $settings['capacity_notify_enabled'] ? 'aktif' : 'mati' }}</div>
        </div>
    </div>

    <div class="flex flex-wrap items-center justify-between gap-2">
        <div class="flex flex-wrap gap-1 text-sm">
            @foreach(['odp' => 'ODP', 'odc' => 'ODC', 'demand' => 'Permintaan Belum Tercover'] as $k => $l)
            <a href="{{ route('capacity.index', ['tab' => $k]) }}"
               class="px-4 py-2 rounded-xl {{ $tab === $k ? 'bg-gray-800 text-white' : 'bg-white border border-gray-200 text-gray-600 hover:bg-gray-50' }}">{{ $l }}</a>
            @endforeach
        </div>
        <div class="flex flex-wrap items-center gap-2">
        @if(in_array($tab, ['odp', 'odc'], true))
        <form method="GET" action="{{ route('capacity.index') }}" class="flex flex-wrap items-center gap-2">
            <input type="hidden" name="tab" value="{{ $tab }}">
            <input type="text" name="q" value="{{ $q }}" placeholder="Cari nama / alamat…" class="border border-gray-200 rounded-lg px-3 py-2 text-sm w-52">
            <select name="level" class="border border-gray-200 rounded-lg px-3 py-2 text-sm">
                <option value="">Semua status</option>
                @foreach($__levels as $k => $l)<option value="{{ $k }}" @selected($level === $k)>{{ $l['label'] }}</option>@endforeach
            </select>
            <button class="px-4 py-2 bg-gray-800 text-white text-sm rounded-lg">Terapkan</button>
        </form>
        @endif
        @unless(auth()->user()?->hidesNominal())
        <a href="{{ route('capacity.export', array_filter(['tab' => $tab, 'q' => $tab !== 'demand' ? $q : null, 'level' => $tab !== 'demand' ? $level : null], fn ($v) => $v !== null && $v !== '')) }}"
           class="inline-flex items-center gap-2 px-4 py-2 bg-green-600 hover:bg-green-700 text-white text-sm font-semibold rounded-lg">
            <i class="fas fa-file-excel"></i> Ekspor Excel
        </a>
        @endunless
        @if($canEdit && $tab !== 'demand' && \Illuminate\Support\Facades\Route::has('settings.import'))
        <a href="{{ route('settings.import') }}#form-imp-{{ $tab === 'odc' ? 'kapasitas-odc' : 'kapasitas-odp' }}" title="Ubah kapasitas port {{ strtoupper($tab) }} massal lewat Pengaturan › Import Data"
           class="inline-flex items-center gap-2 px-4 py-2 bg-white border border-gray-200 hover:bg-gray-50 text-gray-700 text-sm font-semibold rounded-lg">
            <i class="fas fa-file-import"></i> Impor
        </a>
        @endif
        </div>
    </div>

    @if($tab === 'odp')
    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-gray-500 text-xs uppercase">
                    <tr>
                        <th class="text-left px-5 py-2">ODP</th>
                        <th class="text-left px-3 py-2">ODC / Zona</th>
                        <th class="text-right px-3 py-2">Port</th>
                        <th class="text-right px-3 py-2">Terpakai</th>
                        <th class="text-right px-3 py-2">Kosong</th>
                        <th class="text-left px-5 py-2 w-56">Keterisian</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($odps as $o)
                    <tr>
                        <td class="px-5 py-2.5">
                            <div class="font-medium text-gray-800">{{ $o['name'] }}</div>
                            <div class="text-xs text-gray-400">{{ $o['address'] }}
                                @if($o['lat'] && $o['lng'])<a href="https://maps.google.com/?q={{ $o['lat'] }},{{ $o['lng'] }}" target="_blank" rel="noopener" class="text-blue-500 hover:underline ml-1"><i class="fas fa-location-dot"></i></a>@endif
                            </div>
                        </td>
                        <td class="px-3 py-2.5 text-gray-600">{{ $o['odc'] ?? '—' }}<div class="text-xs text-gray-400">{{ $o['zone'] }}</div></td>
                        <td class="px-3 py-2.5 text-right">{{ $o['capacity'] ?: '—' }}</td>
                        <td class="px-3 py-2.5 text-right">{{ $o['used'] }}</td>
                        <td class="px-3 py-2.5 text-right font-medium">{{ $o['free'] ?? '—' }}</td>
                        <td class="px-5 py-2.5">
                            <div class="flex items-center gap-2">
                                <div class="flex-1 h-2 bg-gray-100 rounded-full overflow-hidden">
                                    <div class="h-2 {{ $__bar[$o['level']] }}" style="width: {{ min(100, $o['pct'] ?? 0) }}%"></div>
                                </div>
                                <span class="text-xs px-2 py-0.5 rounded-full whitespace-nowrap {{ $__lv[$o['level']] }}">{{ $o['pct'] !== null ? number_format($o['pct'], 0, ',', '.') . '% · ' : '' }}{{ $__levels[$o['level']]['label'] }}</span>
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="6" class="px-5 py-10 text-center text-gray-400">Tidak ada ODP pada filter ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="px-5 py-3 border-t border-gray-100 text-xs text-gray-500">Terpakai = jumlah pelanggan (semua perusahaan, kecuali status inactive) yang tercatat di ODP. Menampilkan maks. 500 baris, urut keterisian tertinggi.</div>
    </div>
    @endif

    @if($tab === 'odc')
    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-gray-500 text-xs uppercase">
                    <tr>
                        <th class="text-left px-5 py-2">ODC</th>
                        <th class="text-right px-3 py-2">Port</th>
                        <th class="text-right px-3 py-2">ODP terpasang</th>
                        <th class="text-right px-3 py-2">Kosong</th>
                        <th class="text-right px-3 py-2">Pelanggan</th>
                        <th class="text-left px-5 py-2 w-56">Keterisian</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($odcs as $c)
                    <tr>
                        <td class="px-5 py-2.5"><div class="font-medium text-gray-800">{{ $c['name'] }}</div><div class="text-xs text-gray-400">{{ $c['address'] }}</div></td>
                        <td class="px-3 py-2.5 text-right">{{ $c['capacity'] ?: '—' }}</td>
                        <td class="px-3 py-2.5 text-right">{{ $c['used'] }}</td>
                        <td class="px-3 py-2.5 text-right font-medium">{{ $c['free'] ?? '—' }}</td>
                        <td class="px-3 py-2.5 text-right">{{ number_format($c['customers']) }} <span class="text-xs text-gray-400">/ {{ number_format($c['odp_ports']) }} port ODP</span></td>
                        <td class="px-5 py-2.5">
                            <div class="flex items-center gap-2">
                                <div class="flex-1 h-2 bg-gray-100 rounded-full overflow-hidden">
                                    <div class="h-2 {{ $__bar[$c['level']] }}" style="width: {{ min(100, $c['pct'] ?? 0) }}%"></div>
                                </div>
                                <span class="text-xs px-2 py-0.5 rounded-full whitespace-nowrap {{ $__lv[$c['level']] }}">{{ $c['pct'] !== null ? number_format($c['pct'], 0, ',', '.') . '% · ' : '' }}{{ $__levels[$c['level']]['label'] }}</span>
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="6" class="px-5 py-10 text-center text-gray-400">Tidak ada ODC pada filter ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="px-5 py-3 border-t border-gray-100 text-xs text-gray-500">Port ODC terpakai = jumlah ODP aktif yang terhubung ke ODC tersebut.</div>
    </div>
    @endif

    @if($tab === 'demand')
    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <div class="px-5 py-4 border-b border-gray-100">
            <h3 class="font-semibold text-gray-800"><i class="fas fa-lightbulb text-amber-500 mr-1"></i> Petunjuk ekspansi</h3>
            <p class="text-xs text-gray-500 mt-0.5">
                {{ count($uncovered) }} permintaan ({{ $settings['capacity_demand_days'] }} hari terakhir: request pemasangan pending &amp; calon pelanggan ber-koordinat) tidak punya ODP ber-port kosong dalam {{ \App\Services\CoverageService::COVERED_METERS }} m.
                Dikelompokkan per area ±500 m.
            </p>
        </div>
        <div class="divide-y divide-gray-100">
            @forelse($hints as $h)
            <details class="px-5 py-3">
                <summary class="cursor-pointer flex flex-wrap items-center gap-3">
                    <span class="inline-flex items-center justify-center w-9 h-9 rounded-full bg-amber-100 text-amber-700 font-bold">{{ $h['count'] }}</span>
                    <span class="flex-1 min-w-[200px] text-sm text-gray-700">{{ $h['hint'] }}
                        <span class="block text-xs text-gray-400">
                            {{ $h['full'] }} dekat ODP penuh · {{ $h['far'] }} jauh dari ODP{{ $h['nearest'] ? ' · ODP terdekat ' . $h['nearest']['name'] . ' (±' . number_format($h['nearest']['distance']) . ' m)' : '' }}
                        </span>
                    </span>
                    <a href="{{ $h['maps'] }}" target="_blank" rel="noopener" class="text-xs text-blue-600 hover:underline whitespace-nowrap"><i class="fas fa-map-location-dot mr-1"></i>{{ $h['lat'] }}, {{ $h['lng'] }}</a>
                </summary>
                <ul class="mt-2 ml-12 text-xs text-gray-600 space-y-0.5">
                    @foreach($h['items'] as $i)
                    <li>
                        <span class="px-1.5 py-0.5 rounded bg-gray-100 text-gray-500">{{ $i['source'] === 'request' ? 'Request' : 'Calon pelanggan' }}</span>
                        {{ $i['name'] }} · {{ \Illuminate\Support\Carbon::parse($i['date'])->format('d/m/Y') }}
                        · {{ $i['reason'] === 'full' ? 'ODP terdekat penuh' : 'jauh dari ODP' }}{{ $i['nearest_free'] ? ' (port kosong terdekat ±' . number_format($i['nearest_free']['distance']) . ' m)' : '' }}
                    </li>
                    @endforeach
                    @if($h['count'] > count($h['items']))<li class="text-gray-400">dan {{ $h['count'] - count($h['items']) }} lainnya</li>@endif
                </ul>
            </details>
            @empty
            <div class="px-5 py-10 text-center text-gray-400"><i class="fas fa-check-circle text-green-500 mr-1"></i> Semua permintaan ber-koordinat sudah tercover ODP ber-port kosong.</div>
            @endforelse
        </div>
    </div>
    @endif

    @endif
</div>
@endsection
