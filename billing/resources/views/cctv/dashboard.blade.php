@extends('layouts.app')

@section('title', 'Dashboard CCTV')

@section('content')
@include('cctv._bootstrap')
@php
    $cctvU = auth()->user();
    $canLive     = \App\Services\Cctv\CctvSso::can($cctvU, 'cctv.live.index');
    $canEvents   = \App\Services\Cctv\CctvSso::can($cctvU, 'cctv.events.index');
    $canPlayback = \App\Services\Cctv\CctvSso::can($cctvU, 'cctv.playback.index');
    $canCameras  = \App\Services\Cctv\CctvSso::can($cctvU, 'cctv.cameras.index');
    $canSettings = \App\Services\Cctv\CctvSso::can($cctvU, 'cctv.settings.index');
    // Widget → halaman tujuan terfilter (hanya bila punya akses menu tujuannya).
    $camUrl  = fn (array $q = []) => $canCameras ? route('cctv.cameras.index', $q) : null;
    $cardTag = fn (?string $href) => $href ? 'a' : 'div';
    $cardCls = fn (?string $href) => $href ? 'block hover:shadow-md hover:-translate-y-0.5 transition cursor-pointer ' : '';
    $kpi = [
        'total'     => $camUrl(),
        'online'    => $camUrl(['status' => 'online']),
        'offline'   => $camUrl(['status' => 'offline']),
        'streaming' => $canLive ? route('cctv.live.index') : null,
        'storage'   => $canSettings ? route('cctv.settings.index') : null,
        'rtc'       => $canSettings ? route('cctv.settings.index') : null,
    ];
@endphp
<div class="space-y-6" x-data="cctvDashboard()" x-init="start()">

    {{-- Header --}}
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Dashboard CCTV</h1>
            <p class="text-sm text-gray-500 mt-1">Ringkasan kamera, bandwidth, storage &amp; event terbaru · diperbarui <span x-text="updatedAt || '-'"></span></p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <button type="button" @click="loadAll(true)" :disabled="loading"
                    class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-sm font-medium border border-gray-300 text-gray-700 bg-white hover:bg-gray-50 disabled:opacity-60">
                <i class="fas fa-rotate" :class="loading && 'fa-spin'"></i> Muat Ulang
            </button>
            @if ($canLive)
            <a href="{{ route('cctv.live.index') }}" class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-sm font-medium text-white" style="background:#1d4ed8">
                <i class="fas fa-tv"></i> Live View
            </a>
            @endif
        </div>
    </div>

    @include('cctv._nav')

    {{-- KPI jaringan CCTV --}}
    <div>
        <p class="text-[11px] font-bold text-gray-400 uppercase tracking-wider mb-2">Jaringan CCTV</p>
        <div class="grid grid-cols-2 md:grid-cols-3 xl:grid-cols-5 gap-4">
            <{{ $cardTag($kpi['total']) }} @if($kpi['total']) href="{{ $kpi['total'] }}" title="Lihat semua kamera" @endif class="{{ $cardCls($kpi['total']) }}bg-white rounded-xl border border-gray-100 shadow-sm p-5">
                <div class="flex items-center justify-between">
                    <p class="text-xs font-semibold text-gray-500 uppercase">Total Kamera</p>
                    <span class="w-9 h-9 rounded-lg bg-indigo-50 text-indigo-600 flex items-center justify-center"><i class="fas fa-video"></i></span>
                </div>
                <p class="text-2xl font-bold text-gray-800 mt-2" x-text="totals.total ?? '-'">-</p>
                <p class="text-xs text-gray-400 mt-1"><span x-text="totals.enabled ?? 0"></span> aktif · <span x-text="totals.disabled ?? 0"></span> nonaktif</p>
            </{{ $cardTag($kpi['total']) }}>
            <{{ $cardTag($kpi['online']) }} @if($kpi['online']) href="{{ $kpi['online'] }}" title="Lihat kamera online" @endif class="{{ $cardCls($kpi['online']) }}bg-white rounded-xl border border-gray-100 shadow-sm p-5">
                <div class="flex items-center justify-between">
                    <p class="text-xs font-semibold text-gray-500 uppercase">Online</p>
                    <span class="w-9 h-9 rounded-lg bg-green-50 text-green-600 flex items-center justify-center"><i class="fas fa-circle-check"></i></span>
                </div>
                <p class="text-2xl font-bold text-gray-800 mt-2" x-text="totals.online ?? '-'">-</p>
                <p class="text-xs text-gray-400 mt-1"><span x-text="pct(totals.online, totals.enabled)"></span>% dari kamera aktif</p>
            </{{ $cardTag($kpi['online']) }}>
            <{{ $cardTag($kpi['offline']) }} @if($kpi['offline']) href="{{ $kpi['offline'] }}" title="Lihat kamera offline" @endif class="{{ $cardCls($kpi['offline']) }}bg-white rounded-xl border border-gray-100 shadow-sm p-5">
                <div class="flex items-center justify-between">
                    <p class="text-xs font-semibold text-gray-500 uppercase">Offline</p>
                    <span class="w-9 h-9 rounded-lg bg-red-50 text-red-600 flex items-center justify-center"><i class="fas fa-video-slash"></i></span>
                </div>
                <p class="text-2xl font-bold mt-2" :class="(totals.offline || 0) > 0 ? 'text-red-600' : 'text-gray-800'" x-text="totals.offline ?? '-'">-</p>
                <p class="text-xs text-gray-400 mt-1"><span x-text="totals.starting ?? 0"></span> sedang memulai</p>
            </{{ $cardTag($kpi['offline']) }}>
            <{{ $cardTag($kpi['streaming']) }} @if($kpi['streaming']) href="{{ $kpi['streaming'] }}" title="Lihat live view" @endif class="{{ $cardCls($kpi['streaming']) }}bg-white rounded-xl border border-gray-100 shadow-sm p-5">
                <div class="flex items-center justify-between">
                    <p class="text-xs font-semibold text-gray-500 uppercase">Streaming Aktif</p>
                    <span class="w-9 h-9 rounded-lg bg-blue-50 text-blue-600 flex items-center justify-center"><i class="fas fa-tower-broadcast"></i></span>
                </div>
                <p class="text-2xl font-bold text-gray-800 mt-2" x-text="totals.streaming ?? '-'">-</p>
                <p class="text-xs text-gray-400 mt-1"><span x-text="totals.viewers ?? 0"></span> penonton</p>
            </{{ $cardTag($kpi['streaming']) }}>
            <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5">
                <div class="flex items-center justify-between">
                    <p class="text-xs font-semibold text-gray-500 uppercase">Bandwidth</p>
                    <span class="w-9 h-9 rounded-lg bg-amber-50 text-amber-600 flex items-center justify-center"><i class="fas fa-gauge-high"></i></span>
                </div>
                <p class="text-2xl font-bold text-gray-800 mt-2" x-text="kbps(totals.bandwidthKbps)">-</p>
                <p class="text-xs text-gray-400 mt-1">tarik dari kamera <span x-text="kbps(totals.pullBandwidthKbps)"></span></p>
            </div>
        </div>
    </div>

    {{-- Kesehatan server --}}
    <div>
        <p class="text-[11px] font-bold text-gray-400 uppercase tracking-wider mb-2">Kesehatan Server CCTV</p>
        @php
            $rtc = $rtcStatus ?? \App\Http\Controllers\CctvController::rtcStatus();
        @endphp
        <div class="grid grid-cols-2 xl:grid-cols-5 gap-4">
            <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5">
                <div class="flex items-center justify-between">
                    <p class="text-xs font-semibold text-gray-500 uppercase">CPU</p>
                    <span class="w-9 h-9 rounded-lg bg-teal-50 text-teal-600 flex items-center justify-center"><i class="fas fa-microchip"></i></span>
                </div>
                <p class="text-2xl font-bold mt-2" :class="(storage.cpuUsage || 0) > 80 ? 'text-red-600' : 'text-gray-800'" x-text="storage.cpuUsage != null ? storage.cpuUsage + '%' : '-'">-</p>
                <svg class="w-full h-7 mt-2" viewBox="0 0 140 28" preserveAspectRatio="none"><path :d="spark(cpuHist)" fill="none" stroke="#14b8a6" stroke-width="1.5"/></svg>
            </div>
            <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5">
                <div class="flex items-center justify-between">
                    <p class="text-xs font-semibold text-gray-500 uppercase">RAM</p>
                    <span class="w-9 h-9 rounded-lg bg-indigo-50 text-indigo-600 flex items-center justify-center"><i class="fas fa-memory"></i></span>
                </div>
                <p class="text-2xl font-bold mt-2" :class="(storage.ramUsage || 0) > 85 ? 'text-amber-600' : 'text-gray-800'" x-text="storage.ramUsage != null ? storage.ramUsage + '%' : '-'">-</p>
                <p class="text-xs text-gray-400 mt-1" x-show="storage.ramTotal" x-text="bytes(storage.ramUsed) + ' / ' + bytes(storage.ramTotal)"></p>
                <svg class="w-full h-7 mt-1" viewBox="0 0 140 28" preserveAspectRatio="none"><path :d="spark(ramHist)" fill="none" stroke="#6366f1" stroke-width="1.5"/></svg>
            </div>
            <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5">
                <div class="flex items-center justify-between">
                    <p class="text-xs font-semibold text-gray-500 uppercase">Disk I/O</p>
                    <span class="w-9 h-9 rounded-lg bg-blue-50 text-blue-600 flex items-center justify-center"><i class="fas fa-right-left"></i></span>
                </div>
                <p class="text-sm font-bold text-gray-800 mt-3">R: <span x-text="(storage.diskReadMb || 0) + ' MB/s'"></span></p>
                <p class="text-sm font-bold text-gray-800">W: <span x-text="(storage.diskWriteMb || 0) + ' MB/s'"></span></p>
            </div>
            <{{ $cardTag($kpi['storage']) }} @if($kpi['storage']) href="{{ $kpi['storage'] }}" title="Lihat pengaturan rekaman &amp; storage" @endif class="{{ $cardCls($kpi['storage']) }}bg-white rounded-xl border border-gray-100 shadow-sm p-5">
                <div class="flex items-center justify-between">
                    <p class="text-xs font-semibold text-gray-500 uppercase">Storage Rekaman</p>
                    <span class="w-9 h-9 rounded-lg bg-gray-100 text-gray-600 flex items-center justify-center"><i class="fas fa-hard-drive"></i></span>
                </div>
                <p class="text-2xl font-bold text-gray-800 mt-2" x-text="storage.usedBytes != null ? bytes(storage.usedBytes) : '-'">-</p>
                <p class="text-xs text-gray-400 mt-1">kuota <span x-text="bytes(storage.maxBytes)"></span><template x-if="storage.diskTotal"><span> · disk bebas <span x-text="bytes(storage.diskAvailable)"></span> / <span x-text="bytes(storage.diskTotal)"></span></span></template></p>
                <div class="w-full bg-gray-100 rounded-full h-1.5 mt-3 overflow-hidden">
                    <div class="h-full rounded-full transition-all" :class="storagePct() > 90 ? 'bg-red-500' : (storagePct() > 70 ? 'bg-amber-500' : 'bg-green-500')" :style="'width:' + storagePct() + '%'"></div>
                </div>
            </{{ $cardTag($kpi['storage']) }}>
            {{-- WebRTC (go2rtc): status dari GET /api/rtc/status mesin (server-side, cache 15 detik) --}}
            <{{ $cardTag($kpi['rtc']) }} @if($kpi['rtc']) href="{{ $kpi['rtc'] }}" title="Lihat pengaturan CCTV" @endif class="{{ $cardCls($kpi['rtc']) }}bg-white rounded-xl border border-gray-100 shadow-sm p-5">
                <div class="flex items-center justify-between">
                    <p class="text-xs font-semibold text-gray-500 uppercase">WebRTC (go2rtc)</p>
                    <span class="w-9 h-9 rounded-lg flex items-center justify-center {{ $rtc['online'] ? 'bg-green-50 text-green-600' : 'bg-gray-100 text-gray-500' }}"><i class="fas fa-bolt"></i></span>
                </div>
                @if ($rtc['online'])
                    <p class="text-2xl font-bold text-green-600 mt-2">Online</p>
                    <p class="text-xs text-gray-400 mt-1">{{ $rtc['streams'] ?? 0 }} stream terdaftar{{ $rtc['version'] ? ' · v' . ltrim($rtc['version'], 'vV') : '' }}</p>
                @elseif ($rtc['active'])
                    <p class="text-2xl font-bold text-red-600 mt-2">Offline</p>
                    <p class="text-xs text-gray-400 mt-1">{{ $rtc['message'] ?? 'go2rtc tidak menjawab.' }} Live view memakai mode lama.</p>
                @else
                    <p class="text-2xl font-bold text-gray-500 mt-2">Tidak aktif</p>
                    <p class="text-xs text-gray-400 mt-1">{{ $rtc['message'] ?? 'WebRTC tidak aktif.' }}</p>
                @endif
            </{{ $cardTag($kpi['rtc']) }}>
        </div>
    </div>

    {{-- Grafik bandwidth --}}
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
        <div class="px-5 py-3 border-b border-gray-100 flex flex-wrap items-center justify-between gap-2">
            <h2 class="text-sm font-semibold text-gray-700 flex items-center gap-2"><i class="fas fa-chart-line text-blue-600"></i> Grafik Bandwidth</h2>
            <div class="inline-flex rounded-lg border border-gray-200 overflow-hidden text-xs">
                <template x-for="r in ['1m','1h','24h']" :key="r">
                    <button type="button" @click="setRange(r)" class="px-3 py-1.5 font-medium"
                            :class="range === r ? 'bg-blue-600 text-white' : 'bg-white text-gray-600 hover:bg-gray-50'" x-text="r === '1m' ? '1 menit' : (r === '1h' ? '1 jam' : '24 jam')"></button>
                </template>
            </div>
        </div>
        <div class="p-4">
            <div class="relative h-64"><canvas x-ref="bwChart"></canvas></div>
            <p class="text-xs text-gray-400 mt-2" x-show="!trafficPoints">Belum ada data trafik.</p>
        </div>
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-3 gap-6">
        {{-- Ringkasan per site --}}
        <div class="xl:col-span-2 bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
            <div class="px-5 py-3 border-b border-gray-100 flex items-center justify-between">
                <h2 class="text-sm font-semibold text-gray-700 flex items-center gap-2"><i class="fas fa-location-dot text-blue-600"></i> Kamera per Site</h2>
                @if ($canCameras)
                <a href="{{ route('cctv.cameras.index') }}" class="text-xs font-medium text-blue-600 hover:underline">Kelola kamera &rarr;</a>
                @endif
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 text-xs text-gray-500 uppercase">
                        <tr>
                            <th class="px-4 py-2.5 text-left">Site</th>
                            <th class="px-4 py-2.5 text-right">Total</th>
                            <th class="px-4 py-2.5 text-right">Online</th>
                            <th class="px-4 py-2.5 text-right">Offline</th>
                            <th class="px-4 py-2.5 text-right">Nonaktif</th>
                            <th class="px-4 py-2.5 text-right">Penonton</th>
                            <th class="px-4 py-2.5 text-right">Bandwidth</th>
                            <th class="px-4 py-2.5 text-left w-40">Kesehatan</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        <template x-for="s in sites" :key="s.site">
                            <tr class="hover:bg-gray-50">
                                <td class="px-4 py-2.5 font-medium text-gray-800">
                                    @if ($canCameras)
                                    <a :href="camerasUrl + '?site=' + encodeURIComponent(s.site)" class="hover:text-blue-600 hover:underline" :title="'Lihat kamera di ' + s.site" x-text="s.site"></a>
                                    @else
                                    <span x-text="s.site"></span>
                                    @endif
                                </td>
                                <td class="px-4 py-2.5 text-right tabular-nums" x-text="s.total"></td>
                                <td class="px-4 py-2.5 text-right tabular-nums text-green-700 font-semibold" x-text="s.online"></td>
                                <td class="px-4 py-2.5 text-right tabular-nums" :class="s.offline ? 'text-red-600 font-semibold' : 'text-gray-400'">
                                    @if ($canCameras)
                                    <a :href="camerasUrl + '?site=' + encodeURIComponent(s.site) + '&status=offline'" class="hover:underline" :title="'Lihat kamera offline di ' + s.site" x-text="s.offline"></a>
                                    @else
                                    <span x-text="s.offline"></span>
                                    @endif
                                </td>
                                <td class="px-4 py-2.5 text-right tabular-nums text-gray-400" x-text="s.disabled"></td>
                                <td class="px-4 py-2.5 text-right tabular-nums" x-text="s.viewers"></td>
                                <td class="px-4 py-2.5 text-right tabular-nums whitespace-nowrap" x-text="kbps(s.kbps)"></td>
                                <td class="px-4 py-2.5">
                                    <div class="w-full bg-gray-100 rounded-full h-1.5 overflow-hidden">
                                        <div class="h-full rounded-full" :class="pct(s.online, s.enabled) >= 90 ? 'bg-green-500' : (pct(s.online, s.enabled) >= 60 ? 'bg-amber-500' : 'bg-red-500')" :style="'width:' + pct(s.online, s.enabled) + '%'"></div>
                                    </div>
                                </td>
                            </tr>
                        </template>
                        <tr x-show="!sites.length">
                            <td colspan="8" class="px-4 py-10 text-center text-gray-400 text-sm">
                                <i class="fas fa-video text-2xl text-gray-300 mb-2 block"></i>
                                <span x-text="loaded ? 'Belum ada kamera.' : 'Memuat data kamera...'"></span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            {{-- Kamera bermasalah --}}
            <div class="border-t border-gray-100 px-5 py-3" x-show="problemCameras.length">
                <p class="text-xs font-semibold text-red-600 uppercase mb-2"><i class="fas fa-triangle-exclamation"></i> Kamera Offline (<span x-text="problemCameras.length"></span>)
                    @if ($canCameras)<a href="{{ route('cctv.cameras.index', ['status' => 'offline']) }}" class="ml-1 normal-case font-medium text-blue-600 hover:underline" title="Lihat semua kamera offline">lihat semua &rarr;</a>@endif
                </p>
                <div class="flex flex-wrap gap-2">
                    <template x-for="c in problemCameras.slice(0, 24)" :key="c.id">
                        <{{ $canCameras ? 'a' : 'span' }} @if ($canCameras) :href="camerasUrl + '?status=offline&highlight=' + encodeURIComponent(c.id)" @endif class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-red-50 text-red-700 text-xs{{ $canCameras ? ' hover:bg-red-100 transition' : '' }}" :title="lastError(c)">
                            <span class="w-1.5 h-1.5 rounded-full bg-red-500"></span>
                            <span x-text="c.name"></span><span class="text-red-400" x-text="'· ' + (c.site || '-')"></span>
                        </{{ $canCameras ? 'a' : 'span' }}>
                    </template>
                </div>
            </div>
        </div>

        {{-- Event terbaru --}}
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden flex flex-col">
            <div class="px-5 py-3 border-b border-gray-100 flex items-center justify-between">
                <h2 class="text-sm font-semibold text-gray-700 flex items-center gap-2"><i class="fas fa-bell text-blue-600"></i> Event Terbaru</h2>
                @if ($canEvents)
                <a href="{{ route('cctv.events.index') }}" class="text-xs font-medium text-blue-600 hover:underline">Semua event &rarr;</a>
                @endif
            </div>
            <div class="divide-y divide-gray-100 max-h-[460px] overflow-y-auto">
                <template x-for="e in events" :key="e.id">
                    <a :href="playbackLink(e)" class="flex items-start gap-3 px-4 py-3 hover:bg-gray-50">
                        <div class="w-20 h-12 shrink-0 rounded-md bg-gray-100 overflow-hidden flex items-center justify-center">
                            <img x-show="e.snapshotPath" :src="snapshotUrl(e)" class="w-full h-full object-cover" loading="lazy" onerror="this.style.display='none'">
                            <i class="fas text-gray-400" :class="eventIcon(e)" x-show="!e.snapshotPath"></i>
                        </div>
                        <div class="min-w-0 flex-1">
                            <p class="text-sm font-semibold text-gray-800 flex items-center gap-1.5">
                                <i class="fas text-xs" :class="eventIcon(e) + ' ' + eventColor(e)"></i>
                                <span class="truncate" x-text="eventLabel(e)"></span>
                                <span x-show="e.isOngoing" class="px-1.5 py-0.5 rounded bg-red-100 text-red-700 text-[10px] font-bold">LIVE</span>
                            </p>
                            <p class="text-xs text-gray-500 truncate" x-text="(e.cameraName || e.cameraId) + ' · ' + (e.site || '-')"></p>
                            <p class="text-[11px] text-gray-400" x-text="fmt.ago(e.ts) + ' · ' + fmt.dateTime(e.ts)"></p>
                        </div>
                    </a>
                </template>
                <div x-show="!events.length" class="px-4 py-12 text-center text-gray-400 text-sm">
                    <i class="fas fa-shield-halved text-2xl text-gray-300 mb-2 block"></i>
                    <span x-text="eventsError || (loaded ? 'Tidak ada kejadian terekam.' : 'Memuat event...')"></span>
                </div>
            </div>
        </div>
    </div>

    {{-- Status mesin --}}
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
        <div class="px-5 py-3 border-b border-gray-100">
            <h2 class="text-sm font-semibold text-gray-700 flex items-center gap-2"><i class="fas fa-server text-blue-600"></i> Status Mesin CCTV</h2>
        </div>
        <div class="p-5 grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4 text-sm">
            <div>
                <p class="text-xs text-gray-500">Koneksi</p>
                <p class="font-semibold" :class="engineOnline ? 'text-green-700' : 'text-red-600'" x-text="engineOnline ? 'Terhubung' : 'Tidak terhubung'"></p>
                <p class="text-xs text-gray-400" x-text="system.app || ''"></p>
            </div>
            <div>
                <p class="text-xs text-gray-500">FFmpeg</p>
                <p class="font-semibold text-gray-800 truncate" :title="system.ffmpeg && system.ffmpeg.version" x-text="system.ffmpeg ? (system.ffmpeg.ok ? 'OK' : 'Gagal') : '-'"></p>
                <p class="text-xs text-gray-400 truncate" x-text="system.ffmpeg ? (system.ffmpeg.version || system.ffmpeg.error || '') : ''"></p>
            </div>
            <div>
                <p class="text-xs text-gray-500">Stream aktif</p>
                <p class="font-semibold text-gray-800" x-text="Array.isArray(system.activeStreams) ? system.activeStreams.length : '-'"></p>
                <p class="text-xs text-gray-400" x-text="system.streamProfile ? ('profil ' + system.streamProfile) : ''"></p>
            </div>
            <div>
                <p class="text-xs text-gray-500">Waktu server</p>
                <p class="font-semibold text-gray-800" x-text="system.time ? fmt.dateTime(system.time) : '-'"></p>
                <p class="text-xs text-gray-400">role Anda: <span class="font-semibold" x-text="role"></span></p>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
function cctvDashboard() {
    const fmt = (window.CctvApi && CctvApi.fmt) || {};
    const PLAYBACK_URL = @json($canPlayback ? route('cctv.playback.index') : null);
    const EVENTS_URL = @json($canEvents ? route('cctv.events.index') : null);
    const CAMERAS_URL = @json($canCameras ? route('cctv.cameras.index') : null);
    let chart = null;
    let timers = [];

    return {
        fmt,
        camerasUrl: CAMERAS_URL,
        role: (window.CCTV && CCTV.role) || 'guest',
        loading: false,
        loaded: false,
        updatedAt: '',
        engineOnline: !!(window.CCTV && CCTV.online),
        totals: {},
        cameras: [],
        sites: [],
        problemCameras: [],
        storage: {},
        cpuHist: [],
        ramHist: [],
        events: [],
        eventsError: '',
        system: {},
        range: '1h',
        trafficPoints: 0,

        start() {
            if (!window.CctvApi || !CCTV.enabled) { this.loaded = true; return; }
            this.loadAll();
            timers.push(setInterval(() => this.loadStats(), 10000));
            timers.push(setInterval(() => this.loadStorage(), 5000));
            timers.push(setInterval(() => this.loadEvents(), 15000));
            timers.push(setInterval(() => this.loadTraffic(), 30000));
            CctvApi.on('online', () => { this.engineOnline = true; });
            CctvApi.on('offline', () => { this.engineOnline = false; });
            document.addEventListener('visibilitychange', () => { if (!document.hidden) this.loadStats(); });
        },

        async loadAll(manual) {
            this.loading = true;
            await Promise.allSettled([this.loadStats(manual), this.loadStorage(), this.loadEvents(), this.loadTraffic(), this.loadSystem()]);
            this.loading = false;
            this.loaded = true;
        },

        async loadStats(manual) {
            try {
                const d = await CctvApi.get('/stats', null, { silent: !manual });
                this.cameras = Array.isArray(d.cameras) ? d.cameras : [];
                this.totals = d.totals || {};
                this.buildSites();
                this.engineOnline = true;
                this.updatedAt = new Date().toLocaleTimeString('id-ID');
            } catch (e) { /* banner/pill sudah menangani */ }
        },

        buildSites() {
            const map = {};
            this.cameras.forEach((c) => {
                const k = c.site || 'Tanpa Site';
                const s = map[k] || (map[k] = { site: k, total: 0, enabled: 0, online: 0, offline: 0, disabled: 0, viewers: 0, kbps: 0 });
                s.total++;
                if (!c.enabled) { s.disabled++; return; }
                s.enabled++;
                if (c.status === 'online') s.online++;
                else if (c.status === 'offline') s.offline++;
                s.viewers += Number(c.viewerCount) || 0;
                s.kbps += Number(c.bandwidthKbps) || 0;
            });
            this.sites = Object.values(map).sort((a, b) => (b.offline - a.offline) || a.site.localeCompare(b.site));
            this.problemCameras = this.cameras.filter((c) => c.enabled && c.status === 'offline');
        },

        async loadStorage() {
            try {
                const d = await CctvApi.get('/events/storage-status', null, { silent: true });
                this.storage = d || {};
                if (d && d.cpuUsage != null) this.cpuHist = this.cpuHist.concat([Number(d.cpuUsage)]).slice(-20);
                if (d && d.ramUsage != null) this.ramHist = this.ramHist.concat([Number(d.ramUsage)]).slice(-20);
            } catch (e) { /* abaikan */ }
        },

        async loadEvents() {
            try {
                const list = await CctvApi.get('/events', null, { silent: true });
                const arr = Array.isArray(list) ? list : (list && list.items) || [];
                this.events = arr.slice().sort((a, b) => new Date(b.ts) - new Date(a.ts)).slice(0, 8);
                this.eventsError = '';
            } catch (e) {
                this.eventsError = e.status === 403 ? 'Anda tidak punya akses melihat event.' : '';
            }
        },

        async loadSystem() {
            try { this.system = (await CctvApi.get('/system/status', null, { silent: true })) || {}; } catch (e) { /* abaikan */ }
        },

        setRange(r) { this.range = r; this.loadTraffic(); },

        async loadTraffic() {
            try {
                const d = await CctvApi.get('/stats/traffic/history', { range: this.range }, { silent: true });
                const pts = (d && d.points) || [];
                this.trafficPoints = pts.length;
                this.drawChart(pts);
            } catch (e) { /* abaikan */ }
        },

        drawChart(pts) {
            if (!window.Chart || !this.$refs.bwChart) return;
            const labels = pts.map((p) => {
                const d = new Date(p.ts);
                return this.range === '24h' ? d.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' })
                                            : d.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit', second: '2-digit' });
            });
            const mbps = (v) => Math.round(((Number(v) || 0) / 1000) * 100) / 100;
            const sets = [
                { label: 'Total', data: pts.map((p) => mbps(p.totalKbps)), borderColor: '#1d4ed8', backgroundColor: 'rgba(29,78,216,0.08)', fill: true },
                { label: 'Tarik kamera', data: pts.map((p) => mbps(p.cctvPullKbps)), borderColor: '#f59e0b', backgroundColor: 'transparent' },
                { label: 'Keluar ke penonton', data: pts.map((p) => mbps(p.cctvOutKbps)), borderColor: '#10b981', backgroundColor: 'transparent' },
            ].map((s) => Object.assign({ borderWidth: 2, pointRadius: 0, tension: 0.3 }, s));

            if (chart) {
                chart.data.labels = labels;
                chart.data.datasets.forEach((ds, i) => { ds.data = sets[i].data; });
                chart.update('none');
                return;
            }
            chart = new Chart(this.$refs.bwChart, {
                type: 'line',
                data: { labels, datasets: sets },
                options: {
                    responsive: true, maintainAspectRatio: false, animation: false,
                    interaction: { mode: 'index', intersect: false },
                    scales: { y: { beginAtZero: true, title: { display: true, text: 'Mbps' } }, x: { ticks: { maxTicksLimit: 8 } } },
                    plugins: { legend: { position: 'bottom' }, tooltip: { callbacks: { label: (c) => c.dataset.label + ': ' + c.parsed.y + ' Mbps' } } },
                },
            });
        },

        // ── format ──
        pct(a, b) { a = Number(a) || 0; b = Number(b) || 0; return b ? Math.round((a / b) * 100) : 0; },
        kbps(v) { return (v == null) ? '-' : fmt.bits((Number(v) || 0) * 1000); },
        bytes(v) { return fmt.bytes ? fmt.bytes(v || 0) : v; },
        storagePct() {
            const s = this.storage || {};
            return s.maxBytes ? Math.min(100, Math.round(((s.usedBytes || 0) / s.maxBytes) * 100)) : 0;
        },
        spark(h) {
            if (!h || h.length < 2) return '';
            return 'M ' + h.map((v, i) => ((i / (h.length - 1)) * 140).toFixed(1) + ',' + (26 - (Math.min(100, Math.max(0, v)) / 100) * 24).toFixed(1)).join(' L ');
        },
        lastError(c) {
            const h = c.errorHistory || [];
            return h.length ? (h[h.length - 1].message || '') : 'Offline';
        },
        snapshotUrl(e) { return CctvApi.url('/events/snapshot/' + encodeURIComponent(e.id)); },
        playbackLink(e) {
            const d = new Date(e.ts);
            if (PLAYBACK_URL && !isNaN(d)) {
                const date = d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
                return PLAYBACK_URL + '?camera=' + encodeURIComponent(e.cameraId) + '&date=' + date + '&t=' + Math.floor(d.getTime() / 1000);
            }
            return EVENTS_URL ? (EVENTS_URL + '?event=' + encodeURIComponent(e.id)) : '#';
        },
        eventKind(e) {
            const t = String(e.type || '').toLowerCase();
            if (t === 'sound') return 'sound';
            if (t === 'person' || t === 'human') return 'human';
            if (['cat', 'dog', 'bird', 'horse', 'sheep', 'cow', 'pet'].includes(t)) return 'pet';
            if (['car', 'motorcycle', 'bus', 'truck', 'bicycle', 'vehicle'].includes(t)) return 'vehicle';
            if (t === 'pixel') return 'pixel';
            return 'motion';
        },
        eventLabel(e) {
            return ({ sound: 'Suara Terdeteksi', human: 'Manusia Terdeteksi', pet: 'Hewan Terdeteksi', vehicle: 'Kendaraan Terdeteksi', pixel: 'Gerakan Umum' })[this.eventKind(e)]
                || e.typeDescription || 'Gerakan Terdeteksi';
        },
        eventIcon(e) {
            return ({ sound: 'fa-volume-high', human: 'fa-person', pet: 'fa-paw', vehicle: 'fa-car', pixel: 'fa-wave-square' })[this.eventKind(e)] || 'fa-person-running';
        },
        eventColor(e) {
            return ({ sound: 'text-purple-600', human: 'text-red-600', pet: 'text-amber-600', vehicle: 'text-blue-600' })[this.eventKind(e)] || 'text-gray-500';
        },
    };
}
</script>
@endpush
