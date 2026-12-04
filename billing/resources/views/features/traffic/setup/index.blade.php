@extends('layouts.app')
@section('title', 'Setup Trafik Uplink')
@section('breadcrumb')
<span class="text-gray-400">Monitoring</span>
<i class="fas fa-chevron-right text-gray-300 text-xs"></i>
<span class="text-gray-600">Setup Trafik Uplink</span>
@endsection

@section('content')
@php
    $__fmt = fn ($bps) => \App\Support\Features\Traffic\UplinkTraffic::formatBps((int) $bps);
@endphp
<div class="space-y-5" x-data="{ showSettings: {{ $enabled ? 'false' : 'true' }}, showForm: {{ ($errors->any() || old('device')) ? 'true' : 'false' }} }">

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Setup Trafik Uplink</h1>
            <p class="text-gray-500 text-sm mt-1">Daftarkan interface WAN/uplink tiap router MikroTik, kapasitas kontrak, dan POP. Counter dibaca tiap menit lewat API (hanya baca — konfigurasi router tidak diubah).</p>
        </div>
        <div class="flex flex-wrap gap-2">
            @if(Route::has('traffic.index'))
            <a href="{{ route('traffic.index') }}" class="inline-flex items-center gap-2 px-4 py-2.5 bg-white border border-gray-200 hover:bg-gray-50 text-gray-700 text-sm font-semibold rounded-xl"><i class="fas fa-chart-area"></i> Dasbor Trafik</a>
            @endif
            @if($canEdit)
            <button type="button" @click="showSettings = !showSettings"
                    class="inline-flex items-center gap-2 px-4 py-2.5 bg-white border border-gray-200 hover:bg-gray-50 text-gray-700 text-sm font-semibold rounded-xl transition-colors">
                <i class="fas fa-gear"></i> Pengaturan
            </button>
            @if($ready)
            <button type="button" @click="showForm = !showForm"
                    class="inline-flex items-center gap-2 px-4 py-2.5 bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold rounded-xl">
                <i class="fas fa-plus"></i> Daftarkan Interface
            </button>
            @endif
            @endif
        </div>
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

    @if(!$ready)
    <div class="bg-amber-50 border border-amber-200 text-amber-800 px-4 py-3 rounded-xl text-sm">
        <i class="fas fa-database mr-1"></i> Tabel trafik uplink belum ada. Jalankan <code>php artisan migrate</code>.
    </div>
    @endif

    @if($canEdit)
    <form x-show="showSettings" x-cloak method="POST" action="{{ route('traffic-setup.settings.update') }}"
          class="bg-white rounded-xl shadow-sm border border-gray-100 p-5 space-y-4">
        @csrf @method('PUT')
        <h3 class="font-semibold text-gray-800"><i class="fas fa-gear text-gray-400 mr-1"></i> Pengaturan</h3>
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4 text-sm">
            <label class="flex items-center gap-2"><input type="checkbox" name="traffic_enabled" value="1" class="rounded" @checked($settings['traffic_enabled'])> Aktifkan monitoring trafik uplink</label>
            <label class="flex items-center gap-2"><input type="checkbox" name="traffic_alert_enabled" value="1" class="rounded" @checked($settings['traffic_alert_enabled'])> Kirim peringatan saat melewati ambang</label>
            <div></div>
            <label class="block">
                <span class="text-gray-600">Ambang peringatan (% kapasitas)</span>
                <input type="number" name="traffic_warn_percent" min="1" max="100" value="{{ $settings['traffic_warn_percent'] }}" class="mt-1 w-full border border-gray-200 rounded-lg px-3 py-2">
            </label>
            <label class="block">
                <span class="text-gray-600">Ambang kritis (% kapasitas)</span>
                <input type="number" name="traffic_critical_percent" min="1" max="100" value="{{ $settings['traffic_critical_percent'] }}" class="mt-1 w-full border border-gray-200 rounded-lg px-3 py-2">
            </label>
            <label class="block">
                <span class="text-gray-600">Rata-rata beban untuk peringatan (menit)</span>
                <input type="number" name="traffic_alert_minutes" min="1" max="60" value="{{ $settings['traffic_alert_minutes'] }}" class="mt-1 w-full border border-gray-200 rounded-lg px-3 py-2">
            </label>
            <label class="block sm:col-span-2 lg:col-span-3">
                <span class="text-gray-600">Nomor WA penerima peringatan (opsional, pisah koma/baris)</span>
                <textarea name="traffic_wa_numbers" rows="2" maxlength="500" class="mt-1 w-full border border-gray-200 rounded-lg px-3 py-2" placeholder="0812xxxx, 0813xxxx">{{ $settings['traffic_wa_numbers'] }}</textarea>
                <span class="text-xs text-gray-400">Notifikasi staf selalu dikirim ke Administrator &amp; pemilik izin menu ini. Maksimal satu peringatan per interface per level per hari.</span>
            </label>
            <label class="block">
                <span class="text-gray-600">Sampel per menit disimpan (hari)</span>
                <input type="number" name="traffic_raw_days" min="1" max="60" value="{{ $settings['traffic_raw_days'] }}" class="mt-1 w-full border border-gray-200 rounded-lg px-3 py-2">
            </label>
            <label class="block">
                <span class="text-gray-600">Rollup per jam disimpan (hari)</span>
                <input type="number" name="traffic_hourly_days" min="30" max="1000" value="{{ $settings['traffic_hourly_days'] }}" class="mt-1 w-full border border-gray-200 rounded-lg px-3 py-2">
            </label>
            <label class="block">
                <span class="text-gray-600">Tenggat per router (detik)</span>
                <input type="number" name="traffic_router_timeout" min="1" max="20" value="{{ $settings['traffic_router_timeout'] }}" class="mt-1 w-full border border-gray-200 rounded-lg px-3 py-2">
            </label>
            <label class="block">
                <span class="text-gray-600">Batas waktu satu putaran (detik)</span>
                <input type="number" name="traffic_run_budget" min="10" max="55" value="{{ $settings['traffic_run_budget'] }}" class="mt-1 w-full border border-gray-200 rounded-lg px-3 py-2">
                <span class="text-xs text-gray-400">Router yang belum terbaca didahulukan pada menit berikutnya.</span>
            </label>
        </div>
        <div class="flex justify-end">
            <button type="submit" class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold rounded-xl">Simpan</button>
        </div>
    </form>
    @endif

    @if(!$enabled)
    <div class="bg-amber-50 border border-amber-200 text-amber-800 px-4 py-3 rounded-xl text-sm">
        <i class="fas fa-power-off mr-1"></i> Monitoring trafik uplink sedang <b>nonaktif</b> — interface boleh didaftarkan &amp; diuji, tetapi pengambilan data otomatis belum berjalan. {{ $canEdit ? 'Aktifkan lewat Pengaturan.' : 'Hubungi admin untuk mengaktifkan.' }}
    </div>
    @endif

    @if($canEdit && $ready)
    <form x-show="showForm" x-cloak method="POST" action="{{ route('traffic-setup.store') }}" class="bg-white rounded-xl shadow-sm border border-gray-100 p-5 space-y-4">
        @csrf
        <h3 class="font-semibold text-gray-800"><i class="fas fa-plus text-blue-500 mr-1"></i> Daftarkan Interface Uplink</h3>
        @if(empty($devices))
        <div class="bg-amber-50 border border-amber-200 text-amber-800 px-3 py-2 rounded-lg text-sm">Belum ada router MikroTik aktif. Tambahkan di menu Mikrotik › Router.</div>
        @endif
        @include('features.traffic.setup._form', ['u' => null])
        <div class="flex justify-end gap-2">
            <button type="button" @click="showForm = false" class="px-4 py-2 bg-white border border-gray-200 text-gray-700 text-sm rounded-xl">Batal</button>
            <button type="submit" class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold rounded-xl">Simpan</button>
        </div>
    </form>
    @endif

    @if($ready)
    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <div class="px-5 py-4 border-b border-gray-100">
            <h3 class="font-semibold text-gray-800"><i class="fas fa-ethernet text-blue-500 mr-1"></i> Interface Uplink Terdaftar ({{ $uplinks->count() }})</h3>
            <p class="text-xs text-gray-500 mt-0.5">Kecepatan = sampel terakhir (≤ 15 menit). Beban = arah terpadat (RX/TX) terhadap kapasitas kontrak.</p>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-gray-500 text-xs uppercase">
                    <tr>
                        <th class="text-left px-5 py-2">Interface</th>
                        <th class="text-left px-3 py-2">Router / POP</th>
                        <th class="text-right px-3 py-2">Kapasitas</th>
                        <th class="text-right px-3 py-2">RX</th>
                        <th class="text-right px-3 py-2">TX</th>
                        <th class="text-right px-3 py-2">Beban</th>
                        <th class="text-left px-3 py-2">Pembacaan</th>
                        <th class="text-right px-5 py-2"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($uplinks as $u)
                    @php
                        $s = $latest[$u->id] ?? null;
                        $load = $s ? max((int) $s->rx_bps, (int) $s->tx_bps) : null;
                        $pct = ($load !== null && $u->capacity_mbps) ? $load / ($u->capacity_mbps * 1e6) * 100 : null;
                        $warnPct = $u->effectiveWarnPercent();
                        $cls = $pct === null ? 'bg-gray-100 text-gray-500'
                            : ($pct >= $settings['traffic_critical_percent'] ? 'bg-red-100 text-red-700' : ($pct >= $warnPct ? 'bg-amber-100 text-amber-700' : 'bg-green-100 text-green-700'));
                        $devKey = $u->device_connection . ':' . $u->mikrotik_device_id;
                    @endphp
                    <tr class="{{ $u->is_active ? '' : 'opacity-60' }}">
                        <td class="px-5 py-2.5">
                            <div class="font-medium text-gray-800">{{ $u->label ?: $u->interface_name }}
                                @unless($u->is_active)<span class="ml-1 text-xs px-1.5 py-0.5 rounded bg-gray-100 text-gray-500">nonaktif</span>@endunless
                                <span class="ml-1 text-xs px-1.5 py-0.5 rounded bg-blue-50 text-blue-600 uppercase">{{ $u->direction_hint }}</span>
                            </div>
                            <div class="text-xs text-gray-400 font-mono">{{ $u->interface_name }}</div>
                        </td>
                        <td class="px-3 py-2.5">
                            <div class="text-gray-700">{{ $u->router?->name ?? '—' }}</div>
                            <div class="text-xs text-gray-400">{{ $u->pop ? 'POP ' . $u->pop->name : 'Tanpa POP' }} · {{ $deviceLabels[$devKey] ?? 'MikroTik #' . $u->mikrotik_device_id . ' (tidak ditemukan)' }}</div>
                        </td>
                        <td class="px-3 py-2.5 text-right whitespace-nowrap">{{ $u->capacity_mbps ? number_format($u->capacity_mbps, 0, ',', '.') . ' Mbps' : '—' }}</td>
                        <td class="px-3 py-2.5 text-right whitespace-nowrap">{{ $s ? $__fmt($s->rx_bps) : '—' }}</td>
                        <td class="px-3 py-2.5 text-right whitespace-nowrap">{{ $s ? $__fmt($s->tx_bps) : '—' }}</td>
                        <td class="px-3 py-2.5 text-right">
                            <span class="text-xs px-2 py-0.5 rounded-full {{ $cls }}">{{ $pct === null ? '—' : number_format($pct, 1, ',', '.') . '%' }}</span>
                        </td>
                        <td class="px-3 py-2.5 text-xs">
                            @if($u->last_error)
                            <span class="text-red-600"><i class="fas fa-triangle-exclamation"></i> {{ $u->last_error }}</span>
                            @elseif($u->last_polled_at)
                            <span class="text-gray-500">{{ $u->last_polled_at->diffForHumans() }}</span>
                            @else
                            <span class="text-gray-400">Belum pernah</span>
                            @endif
                        </td>
                        <td class="px-5 py-2.5 text-right whitespace-nowrap">
                            @if($canEdit)
                            <form method="POST" action="{{ route('traffic-setup.test', $u->id) }}" class="inline">@csrf
                                <button class="text-gray-600 hover:text-gray-900 text-xs" title="Uji baca counter sekarang"><i class="fas fa-vial"></i> Uji</button>
                            </form>
                            <a href="{{ route('traffic-setup.edit', $u->id) }}" class="ml-2 text-blue-600 hover:underline text-xs">Ubah</a>
                            <form method="POST" action="{{ route('traffic-setup.destroy', $u->id) }}" class="inline" onsubmit="return confirm('Hapus interface ini beserta seluruh riwayat trafiknya?')">@csrf @method('DELETE')
                                <button class="ml-2 text-red-600 hover:underline text-xs">Hapus</button>
                            </form>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="8" class="px-5 py-10 text-center text-gray-400">Belum ada interface uplink terdaftar.{{ $canEdit ? ' Klik "Daftarkan Interface".' : '' }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    @endif
</div>
@endsection
