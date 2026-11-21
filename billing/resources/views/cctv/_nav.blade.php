{{-- Tab navigasi antar halaman CCTV (hanya yang boleh diakses) + banner bila mesin tidak terhubung. --}}
@php
    $cctvNavUser = auth()->user();
    $cctvTabs = [
        ['cctv.dashboard',      'cctv.dashboard',      'fa-gauge-high',        'Dashboard'],
        ['cctv.live.index',     'cctv.live.index',     'fa-tv',                'Live View'],
        ['cctv.cameras.index',  'cctv.cameras.index',  'fa-video',             'Kamera & Grup'],
        ['cctv.playback.index', 'cctv.playback.index', 'fa-clock-rotate-left', 'Playback'],
        ['cctv.events.index',   'cctv.events.index',   'fa-bolt',              'Event & Analitik'],
        ['cctv.access.index',   'cctv.access.index',   'fa-user-shield',       'Akses Kamera'],
        ['cctv.settings.index', 'cctv.settings.index', 'fa-sliders',           'Pengaturan'],
    ];
    $cctvNavStatus = $cctvStatus ?? \App\Http\Controllers\CctvController::engineStatus();
@endphp
<div class="mb-5 -mx-1 overflow-x-auto">
    <nav class="flex items-center gap-1 px-1 min-w-max border-b border-gray-200">
        @foreach ($cctvTabs as [$tabRoute, $tabPerm, $tabIcon, $tabLabel])
            @if ($cctvNavUser && \Illuminate\Support\Facades\Route::has($tabRoute) && \App\Services\Cctv\CctvSso::can($cctvNavUser, $tabPerm))
                @php $tabActive = request()->routeIs($tabRoute); @endphp
                <a href="{{ route($tabRoute) }}"
                   class="inline-flex items-center gap-2 px-3.5 py-2.5 text-sm font-medium border-b-2 -mb-px whitespace-nowrap {{ $tabActive ? 'border-blue-600 text-blue-700' : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300' }}">
                    <i class="fas {{ $tabIcon }} text-xs"></i> {{ $tabLabel }}
                </a>
            @endif
        @endforeach
        <span class="ml-auto pl-3 py-2 text-xs whitespace-nowrap" id="cctv-engine-pill">
            @if ($cctvNavStatus['online'] ?? false)
                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-green-50 text-green-700 font-semibold"><span class="w-2 h-2 rounded-full bg-green-500"></span> Server CCTV online</span>
            @else
                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-red-50 text-red-700 font-semibold"><span class="w-2 h-2 rounded-full bg-red-500"></span> Server CCTV offline</span>
            @endif
        </span>
    </nav>
</div>

@unless ($cctvNavStatus['online'] ?? false)
<div id="cctv-offline-banner" class="mb-5 rounded-xl border border-amber-200 bg-amber-50 p-4 flex items-start gap-3">
    <span class="w-9 h-9 shrink-0 rounded-lg bg-amber-100 text-amber-600 flex items-center justify-center"><i class="fas fa-plug-circle-xmark"></i></span>
    <div class="min-w-0 text-sm">
        <p class="font-semibold text-amber-800">
            {{ ($cctvNavStatus['enabled'] ?? false) ? 'Server CCTV tidak terhubung' : 'Fitur CCTV dinonaktifkan' }}
        </p>
        <p class="text-amber-700 mt-0.5">{{ $cctvNavStatus['message'] ?? 'Mesin CCTV belum berjalan atau tidak dapat dijangkau.' }}</p>
        <ul class="text-amber-700/90 mt-2 list-disc pl-5 space-y-0.5 text-xs">
            @if (!($cctvNavStatus['enabled'] ?? false))
                <li>Set <code class="px-1 rounded bg-amber-100">CCTV_ENABLED=true</code> di .env billing lalu muat ulang konfigurasi.</li>
            @elseif (!($cctvNavStatus['configured'] ?? false))
                <li>Isi <code class="px-1 rounded bg-amber-100">CCTV_SSO_SECRET</code> (sama dengan <code class="px-1 rounded bg-amber-100">AUTH_SECRET</code> mesin) — jalankan ulang <code class="px-1 rounded bg-amber-100">install.sh</code>/<code class="px-1 rounded bg-amber-100">update.sh</code> untuk membuatnya otomatis.</li>
            @else
                <li>Pastikan service Docker <code class="px-1 rounded bg-amber-100">cctv</code> berjalan: <code class="px-1 rounded bg-amber-100">docker compose --profile cctv up -d cctv</code>.</li>
                <li>Cek log: <code class="px-1 rounded bg-amber-100">docker compose logs --tail=100 cctv</code>.</li>
            @endif
            <li>Halaman akan mencoba lagi otomatis; data kamera tampil setelah server CCTV terhubung.</li>
        </ul>
    </div>
</div>
@endunless
