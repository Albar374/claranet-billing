<!DOCTYPE html>
<html lang="id" class="h-full">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    {{-- Apply dark/light mode before paint to prevent FOUC --}}
    <script>
        (function () {
            try {
                var pref = localStorage.getItem('colorMode') || 'system';
                var sysDark = window.matchMedia('(prefers-color-scheme: dark)').matches;
                var useDark = pref === 'dark' || (pref === 'system' && sysDark);
                document.documentElement.classList.toggle('dark', useDark);
                document.documentElement.dataset.colorMode = pref;
            } catch (e) {}
        })();
    </script>
    @php
        // Portal utamanya ditentukan dari URL. Untuk halaman shared (mis. /profile)
        // yang URL-nya bukan gudang*/sales-portal*, jatuhkan ke role user — jangan
        // asal default ke teknisi (bug: user Gudang tampil sebagai Teknisi di /profile).
        // Fallback role pakai portalType() (baca kolom `portal` role, andal) supaya
        // gudang/sales tak salah jadi teknisi walau nama role-nya bukan "Gudang"/"Sales".
        $portal = $portal ?? (
            request()->is('gudang*') ? 'gudang'
            : (request()->is('sales-portal*') ? 'sales'
            : (request()->is('teknisi*') ? 'teknisi'
            : (in_array(auth()->user()?->portalType(), ['gudang', 'sales', 'teknisi'], true)
                ? auth()->user()->portalType()
                : 'teknisi'))));
        $isGudang   = $portal === 'gudang';
        $isSales    = $portal === 'sales';
        $portalName = $isGudang ? 'Portal Gudang' : ($isSales ? 'Portal Sales' : 'Portal Teknisi');
    @endphp
    <title>@yield('title', $portalName) - {{ setting('company_name', config('app.name')) }}</title>

    @php $favicon = brand_favicon_path(); @endphp
    @if($favicon)
        @php $faviconUrl = storage_url($favicon); @endphp
        <link rel="icon" href="{{ $faviconUrl }}">
        <link rel="shortcut icon" href="{{ $faviconUrl }}">
        <link rel="apple-touch-icon" href="{{ $faviconUrl }}">
    @else
        <link rel="icon" href="{{ asset('favicon.ico') }}">
    @endif

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <script src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js" defer></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4/dist/chart.umd.min.js"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    @php $themeCssVersion = file_exists(public_path('css/dark-mode.css')) ? filemtime(public_path('css/dark-mode.css')) : time(); @endphp
    <link rel="stylesheet" href="{{ asset('css/dark-mode.css') }}?v={{ $themeCssVersion }}">
    <style>
        [x-cloak] { display: none !important; }

        /* Sidebar light-mode override (lihat layouts/app.blade.php untuk detail) */
        html:not(.dark) aside.bg-gray-900 {
            background-color: #ffffff !important;
            color: #1f2937 !important;
            border-right: 1px solid #e5e7eb;
        }
        html:not(.dark) aside.bg-gray-900 .border-gray-700,
        html:not(.dark) aside.bg-gray-900 .border-gray-800 { border-color: #e5e7eb !important; }
        html:not(.dark) aside.bg-gray-900 .text-white { color: #1f2937 !important; }
        html:not(.dark) aside.bg-gray-900 .text-gray-300 { color: #4b5563 !important; }
        html:not(.dark) aside.bg-gray-900 .text-gray-400 { color: #6b7280 !important; }
        html:not(.dark) aside.bg-gray-900 .text-gray-500 { color: #9ca3af !important; }
        html:not(.dark) aside.bg-gray-900 .bg-gray-800 { background-color: #f3f4f6 !important; color: #1f2937; }
        html:not(.dark) aside.bg-gray-900 [class*="hover:bg-gray-800"]:hover { background-color: #f3f4f6 !important; color: #1f2937 !important; }
        html:not(.dark) aside.bg-gray-900 [class*="hover:text-white"]:hover { color: #1f2937 !important; }
        html:not(.dark) aside.bg-gray-900 .bg-blue-600 { color: #ffffff !important; }
        html:not(.dark) aside.bg-gray-900 .bg-blue-600 * { color: #ffffff !important; }
        html:not(.dark) aside.bg-gray-900 .bg-blue-500,
        html:not(.dark) aside.bg-gray-900 .bg-purple-500 { color: #ffffff !important; }

        /* Inline white background safety net untuk dark mode */
        html.dark [style*="background:#fff"],
        html.dark [style*="background: #fff"],
        html.dark [style*="background:#ffffff"] {
            background-color: #1f2937 !important;
            color: #e5e7eb;
        }
    </style>
    @stack('styles')
@include('partials.in-app')
</head>
<body class="h-full bg-gray-50 font-sans"
      x-data="{ sidebarOpen: localStorage.getItem('sidebar') !== 'closed', mobileOpen: false, openGroup: '{{
          request()->routeIs('gudang.items*','gudang.opname*','gudang.categories*','gudang.damaged','gudang.checks') ? 'barang' :
          (request()->routeIs('gudang.requests.*','gudang.holdings*') ? 'teknisi' :
          (request()->routeIs('gudang.reports.summary','gudang.reports.asset','gudang.reports.in','gudang.reports.out','gudang.reports.damaged','gudang.reports.check','gudang.reports.teknisi','gudang.reports.customer') ? 'laporan-barang' :
          (request()->routeIs('teknisi.tickets.installation.done','teknisi.tickets.complaint.done','teknisi.reports.*') ? 'laporan' :
          (request()->routeIs('teknisi.tickets.*','teknisi.tickets.dismantle*') ? 'tiket' :
          (request()->routeIs('teknisi.sales.*') ? 'sales' :
          (request()->routeIs('teknisi.submissions','teknisi.requests.*') ? 'request' :
          (request()->routeIs('teknisi.infra.*') ? 'infra' :
          (request()->routeIs('salesportal.customers*','salesportal.install-requests*') ? 'pelanggan' :
          (request()->routeIs('salesportal.report','salesportal.requests*') ? 'laporan' : '')))))))))
      }}' }">

@php
    $menu = \App\Support\WebMenu::staffPortal(auth()->user(), $portal);

    $roleLabel = $isSales ? 'Sales' : ($isGudang ? 'Admin Gudang' : (auth()->user()?->isTeknisiMitra() ? 'Teknisi Mitra' : 'Teknisi'));
@endphp

<div class="flex h-full">
    {{-- Mobile overlay --}}
    <div x-show="mobileOpen" @click="mobileOpen=false"
         class="fixed inset-0 z-30 bg-black/40 lg:hidden" x-cloak></div>

    <!-- Sidebar -->
    <aside
        :class="[sidebarOpen ? 'w-64' : 'w-16', mobileOpen ? 'translate-x-0' : '-translate-x-full']"
        class="fixed inset-y-0 left-0 z-40 bg-gray-900 text-white flex flex-col lg:translate-x-0 overflow-hidden"
        style="transition: width 0.3s, transform 0.3s">

        <!-- Logo -->
        <div class="flex items-center gap-3 p-4 border-b border-gray-700 min-h-[64px]">
            @php $appLogo = brand_logo_path(); @endphp
            <div class="flex-shrink-0 w-8 h-8 rounded-lg overflow-hidden {{ $appLogo ? 'bg-white p-0.5' : 'bg-blue-500 flex items-center justify-center' }}">
                @if($appLogo)
                    <img src="{{ storage_url($appLogo) }}" alt="Logo" class="w-full h-full object-contain">
                @else
                    <i class="fas {{ $isGudang ? 'fa-warehouse' : ($isSales ? 'fa-handshake' : 'fa-screwdriver-wrench') }} text-white text-sm"></i>
                @endif
            </div>
            <div x-show="sidebarOpen" x-transition class="overflow-hidden">
                <div class="font-bold text-sm truncate">{{ setting('company_name', 'ISP Billing') }}</div>
                <div class="text-xs text-gray-400">{{ $portalName }}</div>
            </div>
        </div>

        <!-- Navigation -->
        <nav class="flex-1 p-2 overflow-y-auto space-y-0.5">
            @foreach ($menu as $item)
                @if (($item['type'] ?? '') === 'group')
                    @php
                        $groupActive = false;
                        foreach ($item['children'] as $ch) {
                            if (request()->routeIs($ch['route']) || request()->routeIs(str_replace('.index', '.*', $ch['route']))) {
                                $groupActive = true; break;
                            }
                        }
                    @endphp
                    <div>
                        <button type="button"
                                @click="sidebarOpen ? (openGroup === '{{ $item['key'] }}' ? openGroup = '' : openGroup = '{{ $item['key'] }}') : null"
                                class="w-full flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm transition-colors {{ $groupActive ? 'text-white bg-gray-800' : 'text-gray-300 hover:bg-gray-800 hover:text-white' }}"
                                title="{{ $item['label'] }}">
                            <i class="fas {{ $item['icon'] }} w-5 text-center flex-shrink-0 text-base"></i>
                            <span x-show="sidebarOpen" x-cloak class="flex-1 text-left truncate font-medium">{{ $item['label'] }}</span>
                            <i x-show="sidebarOpen" x-cloak
                               :class="openGroup === '{{ $item['key'] }}' ? 'fa-chevron-down' : 'fa-chevron-right'"
                               class="fas text-[10px] text-gray-400"></i>
                        </button>
                        <div x-show="openGroup === '{{ $item['key'] }}' && sidebarOpen" x-cloak
                             x-transition:enter="transition ease-out duration-150"
                             x-transition:enter-start="opacity-0 -translate-y-1"
                             x-transition:enter-end="opacity-100 translate-y-0"
                             class="mt-0.5 ml-3 pl-3 border-l border-gray-700 space-y-0.5">
                            @foreach ($item['children'] as $ch)
                                @php
                                    $chActive = request()->routeIs($ch['route']) ||
                                                request()->routeIs(str_replace('.index', '.*', $ch['route']));
                                @endphp
                                <a href="{{ route($ch['route']) }}"
                                   class="flex items-center gap-2.5 px-3 py-2 rounded-lg text-sm transition-colors {{ $chActive ? 'bg-blue-600 text-white' : 'text-gray-400 hover:bg-gray-800 hover:text-white' }}"
                                   title="{{ $ch['label'] }}">
                                    <i class="fas {{ $ch['icon'] }} w-4 text-center flex-shrink-0 text-xs"></i>
                                    <span class="truncate">{{ $ch['label'] }}</span>
                                </a>
                            @endforeach
                        </div>
                    </div>
                @else
                    @php
                        $isActive = request()->routeIs($item['match'] ?? $item['route']) ||
                                    request()->routeIs(str_replace('.index', '.*', $item['route']));
                    @endphp
                    <a href="{{ route($item['route']) }}"
                       class="flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm transition-colors {{ $isActive ? 'bg-blue-600 text-white' : 'text-gray-300 hover:bg-gray-800 hover:text-white' }}"
                       title="{{ $item['label'] }}">
                        <i class="fas {{ $item['icon'] }} w-5 text-center flex-shrink-0 text-base"></i>
                        <span x-show="sidebarOpen" x-cloak class="truncate font-medium">{{ $item['label'] }}</span>
                    </a>
                @endif
            @endforeach
        </nav>

        <!-- User Info -->
        <div class="p-3 border-t border-gray-700">
            <div class="flex items-center gap-3">
                <a href="{{ route('profile') }}" class="flex-shrink-0 w-8 h-8 rounded-full overflow-hidden bg-blue-500 flex items-center justify-center font-bold text-sm hover:ring-2 hover:ring-blue-400 transition-all">
                    @if(auth()->user()->avatar)
                        <img src="{{ storage_url(auth()->user()->avatar) }}" alt="avatar" class="w-full h-full object-cover">
                    @else
                        {{ strtoupper(substr(auth()->user()->name, 0, 1)) }}
                    @endif
                </a>
                <div x-show="sidebarOpen" x-transition class="flex-1 overflow-hidden">
                    <a href="{{ route('profile') }}" class="text-sm font-medium truncate hover:text-blue-300 transition-colors block">{{ auth()->user()->name }}</a>
                    <div class="text-xs text-gray-400">{{ $roleLabel }}</div>
                </div>
                <form method="POST" action="{{ route('logout') }}" x-show="sidebarOpen">
                    @csrf
                    <button type="submit" class="text-gray-400 hover:text-white" title="Keluar">
                        <i class="fas fa-sign-out-alt"></i>
                    </button>
                </form>
            </div>
        </div>
    </aside>

    <!-- Mobile Bottom Navigation — portal teknisi pakai drawer sidebar saja, tidak punya bottom nav -->
    @if ($portal !== 'teknisi')
    @php
        // Flatten groups: untuk mobile, group jadi satu entry menuju child pertama
        $flatMenu = [];
        foreach ($menu as $mi) {
            if (($mi['type'] ?? '') === 'group') {
                $first = $mi['children'][0] ?? null;
                if ($first) {
                    $flatMenu[] = ['route' => $first['route'], 'icon' => $mi['icon'], 'label' => $mi['label']];
                }
            } else {
                $flatMenu[] = $mi;
            }
        }
    @endphp
    <nav class="bg-white border-t border-gray-200 shadow-lg lg:hidden"
         style="position:fixed;bottom:0;left:0;right:0;z-index:9990">
        @php $bnCount = count($flatMenu) + 1; @endphp
        <div class="grid" style="grid-template-columns: repeat({{ $bnCount }}, minmax(0, 1fr)); padding-bottom: env(safe-area-inset-bottom)">
            @foreach ($flatMenu as $bnItem)
                @php
                    $bnActive = request()->routeIs($bnItem['match'] ?? $bnItem['route']) ||
                                request()->routeIs(str_replace('.index', '.*', $bnItem['route']));
                @endphp
                <a href="{{ route($bnItem['route']) }}"
                   class="flex flex-col items-center justify-center py-2 px-0.5 transition-colors {{ $bnActive ? 'text-blue-600 bg-blue-50' : 'text-gray-400 hover:text-gray-600 hover:bg-gray-50' }}"
                   style="gap:2px">
                    <i class="fas {{ $bnItem['icon'] }} leading-none" style="font-size:15px"></i>
                    <span style="font-size:8px;line-height:1.1;font-weight:500;overflow:hidden;white-space:nowrap;text-overflow:ellipsis;max-width:100%;display:block;text-align:center">{{ $bnItem['label'] }}</span>
                </a>
            @endforeach
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit"
                        class="flex flex-col items-center justify-center py-2 px-0.5 w-full text-red-400 hover:text-red-600 hover:bg-red-50 transition-colors h-full"
                        style="gap:2px">
                    <i class="fas fa-sign-out-alt leading-none" style="font-size:15px"></i>
                    <span style="font-size:8px;line-height:1.1;font-weight:500">Keluar</span>
                </button>
            </form>
        </div>
    </nav>
    @endif

    <!-- Main Content -->
    <div class="flex-1 flex flex-col min-h-full min-w-0 overflow-x-hidden transition-all duration-300"
         :class="sidebarOpen ? 'lg:ml-64' : 'lg:ml-16'">

        <!-- Top Nav -->
        <header class="sticky top-0 z-20 bg-white border-b border-gray-200 shadow-sm">
            <div class="flex items-center gap-3 px-4 h-16">
                {{-- Desktop: toggle sidebar width --}}
                <button @click="sidebarOpen = !sidebarOpen; localStorage.setItem('sidebar', sidebarOpen ? 'open' : 'closed')"
                        class="hidden lg:block p-2 rounded-lg text-gray-500 hover:bg-gray-100">
                    <i class="fas fa-bars"></i>
                </button>
                {{-- Mobile: open sidebar drawer --}}
                <button @click="mobileOpen = true"
                        class="lg:hidden p-2 rounded-lg text-gray-500 hover:bg-gray-100">
                    <i class="fas fa-bars"></i>
                </button>

                <h1 class="text-base md:text-lg font-semibold text-gray-900 flex-1 truncate">
                    @yield('header', $portalName)
                </h1>

                <!-- Notification bell -->
                @include('partials.notif-bell')

                <!-- Color mode toggle (light / dark / system) -->
                <div class="relative" x-data="{ open: false }">
                    <button @click="open = !open" @click.outside="open = false" type="button"
                            class="p-2 rounded-lg text-gray-500 hover:bg-gray-100 hover:text-blue-600 transition-colors"
                            title="Mode warna">
                        <i class="fas fa-sun" x-show="!document.documentElement.classList.contains('dark')"></i>
                        <i class="fas fa-moon" x-show="document.documentElement.classList.contains('dark')"></i>
                    </button>
                    <div x-show="open" x-cloak x-transition
                         class="absolute right-0 mt-2 w-44 bg-white rounded-xl shadow-lg border border-gray-100 z-50 overflow-hidden py-1 text-sm">
                        <button type="button" onclick="setColorMode('light')"
                                class="w-full flex items-center gap-2 px-3 py-2 hover:bg-gray-50 text-gray-700">
                            <i class="fas fa-sun w-4 text-yellow-500"></i> Terang
                            <i class="fas fa-check ml-auto text-blue-600 cm-active-check" data-check="light"></i>
                        </button>
                        <button type="button" onclick="setColorMode('dark')"
                                class="w-full flex items-center gap-2 px-3 py-2 hover:bg-gray-50 text-gray-700">
                            <i class="fas fa-moon w-4 text-indigo-500"></i> Gelap
                            <i class="fas fa-check ml-auto text-blue-600 cm-active-check" data-check="dark"></i>
                        </button>
                        <button type="button" onclick="setColorMode('system')"
                                class="w-full flex items-center gap-2 px-3 py-2 hover:bg-gray-50 text-gray-700">
                            <i class="fas fa-desktop w-4 text-gray-500"></i> Ikuti Sistem
                            <i class="fas fa-check ml-auto text-blue-600 cm-active-check" data-check="system"></i>
                        </button>
                    </div>
                </div>

                <div class="hidden md:flex items-center gap-2 text-sm text-gray-600">
                    <i class="fas fa-user-tag text-blue-500"></i>
                    <span class="font-medium">{{ $roleLabel }}</span>
                </div>
            </div>
        </header>

        {{-- Alerts --}}
        @if (session('success'))
            <div class="mx-4 mt-4 p-3 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm flex items-start gap-2">
                <i class="fas fa-check-circle mt-0.5"></i>
                <span>{{ session('success') }}</span>
            </div>
        @endif
        @if (session('error'))
            <div class="mx-4 mt-4 p-3 rounded-lg bg-red-50 border border-red-200 text-red-800 text-sm flex items-start gap-2">
                <i class="fas fa-circle-exclamation mt-0.5"></i>
                <span>{{ session('error') }}</span>
            </div>
        @endif
        @if ($errors->any())
            <div class="mx-4 mt-4 p-3 rounded-lg bg-red-50 border border-red-200 text-red-800 text-sm">
                <ul class="list-disc ml-5">
                    @foreach ($errors->all() as $err) <li>{{ $err }}</li> @endforeach
                </ul>
            </div>
        @endif

        <main class="flex-1 p-4 md:p-6 lg:pb-6 {{ $portal === 'teknisi' ? 'pb-6' : 'pb-20' }}">
            @yield('content')
        </main>

        <footer class="px-6 py-3 border-t border-gray-200 bg-white text-xs text-gray-400 text-center">
            &copy; {{ date('Y') }} {{ setting('company_name', 'ISP Billing') }}
        </footer>
    </div>
</div>

{{-- Portal Gudang: semua dropdown jadi searchable + popup SN --}}
@if ($isGudang)
    @include('partials.searchable-select')
    @include('gudang.partials.sn-modal')
@endif

{{-- Portal Sales: semua dropdown jadi searchable --}}
@if ($isSales)
    @include('partials.searchable-select')
@endif

@stack('scripts')

<script>
(function () {
    function applyMode(pref) {
        var sysDark = window.matchMedia('(prefers-color-scheme: dark)').matches;
        var useDark = pref === 'dark' || (pref === 'system' && sysDark);
        document.documentElement.classList.toggle('dark', useDark);
        document.documentElement.dataset.colorMode = pref;
        document.querySelectorAll('.cm-active-check').forEach(function (el) {
            el.style.visibility = (el.dataset.check === pref) ? 'visible' : 'hidden';
        });
    }
    window.setColorMode = function (pref) {
        try { localStorage.setItem('colorMode', pref); } catch (e) {}
        applyMode(pref);
    };
    applyMode(localStorage.getItem('colorMode') || 'system');
    var mq = window.matchMedia('(prefers-color-scheme: dark)');
    if (mq.addEventListener) {
        mq.addEventListener('change', function () {
            if ((localStorage.getItem('colorMode') || 'system') === 'system') applyMode('system');
        });
    }
})();
</script>

@include('partials.photo-modal')
@include('partials.search-enter-submit')
@include('partials.form-autosave')
@include('partials.geo-gate')
@include('partials.nominal-censor')
</body>
</html>
