<!DOCTYPE html>
<html lang="id" class="h-full">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <script>
        (function () {
            try {
                var pref = localStorage.getItem('colorMode') || 'system';
                var sysDark = window.matchMedia('(prefers-color-scheme: dark)').matches;
                document.documentElement.classList.toggle('dark', pref === 'dark' || (pref === 'system' && sysDark));
            } catch (e) {}
        })();
    </script>
    <title>@yield('title', 'Portal Reseller') - {{ setting('company_name', config('app.name')) }}</title>
    @php $favicon = brand_favicon_path(); @endphp
    @if($favicon)<link rel="icon" href="{{ storage_url($favicon) }}">@else<link rel="icon" href="{{ asset('favicon.ico') }}">@endif

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <script src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js" defer></script>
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

        /* Inline white background safety net untuk dark mode (modal lama) */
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
<body class="h-full bg-gray-50 font-sans rs-portal"
      x-data="{ sidebarOpen: localStorage.getItem('rs-sidebar') !== 'closed', mobileOpen: false, menuSearch: '', openGroup: '{{ (request()->routeIs('reseller.mikrotik*') || request()->routeIs('reseller.olt*') || request()->routeIs('reseller.whatsapp*') || request()->routeIs('reseller.telegram*') || request()->routeIs('reseller.notif-groups*')) ? 'integrasi' : (request()->routeIs('reseller.laporan*') ? 'laporan' : (request()->routeIs('reseller.tickets*') || request()->routeIs('reseller.kanban*') || request()->routeIs('reseller.prospects*') || request()->routeIs('reseller.queue*') || request()->routeIs('reseller.installation*') ? 'tiket' : (request()->routeIs('reseller.infra*') ? 'infrastruktur' : (request()->routeIs('reseller.monitoring*') ? 'monitoring' : (request()->routeIs('reseller.saldo') || request()->routeIs('reseller.setoran*') || request()->routeIs('reseller.withdrawals') || request()->routeIs('reseller.transaksi') ? 'keuangan' : (request()->routeIs('reseller.settings') || request()->routeIs('reseller.teknisi*') || request()->routeIs('reseller.complaint-types*') ? 'pengaturan' : (request()->routeIs('reseller.gudang*') ? 'gudang' : (request()->routeIs('reseller.paket.*') || request()->routeIs('reseller.vlan*') ? 'paket' : '')))))))) }}', menuMatch(str) { const q = this.menuSearch.trim().toLowerCase(); return !q || String(str).toLowerCase().includes(q); } }"

@php
    $r = auth()->user()->reseller ?? \App\Models\Reseller::where('user_id', auth()->id())->first();
    $menu = \App\Support\WebMenu::reseller(auth()->user());
@endphp

<div class="flex h-full">
    <div x-show="mobileOpen" @click="mobileOpen=false" class="fixed inset-0 z-30 bg-black/40 lg:hidden" x-cloak></div>

    <aside :class="[sidebarOpen ? 'w-64' : 'w-16', mobileOpen ? 'translate-x-0' : '-translate-x-full']"
           class="fixed inset-y-0 left-0 z-40 bg-gray-900 text-white flex flex-col lg:translate-x-0 overflow-hidden"
           style="transition: width 0.3s, transform 0.3s">
        <div class="flex items-center gap-3 p-4 border-b border-gray-700 min-h-[64px]">
            @php $logo = brand_logo_path(); @endphp
            <div class="flex-shrink-0 w-8 h-8 rounded-lg overflow-hidden {{ $logo ? 'bg-white p-0.5' : 'bg-purple-500 flex items-center justify-center' }}">
                @if($logo)<img src="{{ storage_url($logo) }}" class="w-full h-full object-contain">@else<i class="fas fa-handshake text-white text-sm"></i>@endif
            </div>
            <div x-show="sidebarOpen" x-transition class="overflow-hidden">
                <div class="font-bold text-sm truncate">{{ setting('company_name', 'ISP Billing') }}</div>
                <div class="text-xs text-gray-400">Portal Reseller</div>
            </div>
        </div>

        {{-- Search bar (hanya tampil saat sidebar terbuka) --}}
        <div x-show="sidebarOpen" x-cloak class="px-3 pt-3 pb-1">
            <div class="relative">
                <i class="fas fa-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-xs pointer-events-none"></i>
                {{-- Anti autofill email/password tersimpan (lihat layouts/app). --}}
                <input type="text" name="nav_menu_q" x-model="menuSearch" placeholder="Cari menu..."
                       autocomplete="off" autocorrect="off" autocapitalize="off" spellcheck="false"
                       data-lpignore="true" data-1p-ignore data-form-type="other"
                       readonly onfocus="this.removeAttribute('readonly')"
                       class="w-full pl-8 pr-8 py-2 bg-gray-800 border border-gray-700 rounded-lg text-sm text-white placeholder-gray-400 focus:outline-none focus:border-blue-500 focus:ring-1 focus:ring-blue-500/30">
                <button x-show="menuSearch" @click="menuSearch=''" x-cloak type="button"
                        class="absolute right-2 top-1/2 -translate-y-1/2 w-5 h-5 rounded-full text-gray-400 hover:text-white hover:bg-gray-700 flex items-center justify-center text-[10px]">
                    <i class="fas fa-times"></i>
                </button>
            </div>
        </div>

        <nav class="flex-1 p-2 overflow-y-auto space-y-0.5">
            @foreach ($menu as $m)
                @if (($m['type'] ?? '') === 'group')
                    @php
                        $groupActive = false;
                        foreach ($m['children'] as $ch) {
                            if (request()->routeIs($ch['route'])) { $groupActive = true; break; }
                        }
                        $groupSearch = strtolower($m['label'] . ' ' . collect($m['children'])->pluck('label')->implode(' '));
                    @endphp
                    <div x-show="menuMatch(@js($groupSearch))">
                        <button type="button"
                                @click="(sidebarOpen && !menuSearch.trim()) ? (openGroup === '{{ $m['key'] }}' ? openGroup = '' : openGroup = '{{ $m['key'] }}') : null"
                                class="w-full flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm transition-colors {{ $groupActive ? 'text-white bg-gray-800' : 'text-gray-300 hover:bg-gray-800 hover:text-white' }}">
                            <i class="fas {{ $m['icon'] }} w-5 text-center"></i>
                            <span x-show="sidebarOpen" x-cloak class="flex-1 text-left truncate font-medium">{{ $m['label'] }}</span>
                            <i x-show="sidebarOpen && !menuSearch.trim()" x-cloak :class="openGroup === '{{ $m['key'] }}' ? 'fa-chevron-down' : 'fa-chevron-right'" class="fas text-[10px] text-gray-400"></i>
                        </button>
                        <div x-show="(openGroup === '{{ $m['key'] }}' || menuSearch.trim()) && sidebarOpen" x-cloak
                             x-transition:enter="transition ease-out duration-150"
                             x-transition:enter-start="opacity-0 -translate-y-1"
                             x-transition:enter-end="opacity-100 translate-y-0"
                             class="mt-0.5 ml-3 pl-3 border-l border-gray-700 space-y-0.5">
                            @foreach ($m['children'] as $ch)
                            @php
                                $chActive = request()->routeIs($ch['route']);
                                $chSearch = strtolower($m['label'] . ' ' . $ch['label']);
                            @endphp
                            <a href="{{ route($ch['route']) }}"
                               x-show="menuMatch(@js($chSearch))"
                               class="flex items-center gap-2.5 px-3 py-2 rounded-lg text-sm transition-colors {{ $chActive ? 'bg-blue-600 text-white' : 'text-gray-400 hover:bg-gray-800 hover:text-white' }}">
                                <i class="fas {{ $ch['icon'] }} w-4 text-center text-xs"></i>
                                <span class="truncate">{{ $ch['label'] }}</span>
                            </a>
                            @endforeach
                        </div>
                    </div>
                @else
                    @php $active = request()->routeIs($m['route']); @endphp
                    <a href="{{ route($m['route']) }}"
                       x-show="menuMatch(@js(strtolower($m['label'])))"
                       class="flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm transition-colors {{ $active ? 'bg-blue-600 text-white' : 'text-gray-300 hover:bg-gray-800 hover:text-white' }}">
                        <i class="fas {{ $m['icon'] }} w-5 text-center"></i>
                        <span x-show="sidebarOpen" x-cloak class="flex-1 truncate font-medium">{{ $m['label'] }}</span>
                    </a>
                @endif
            @endforeach
        </nav>

        <div class="p-3 border-t border-gray-700">
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button class="w-full flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm text-red-300 hover:bg-red-500/20">
                    <i class="fas fa-sign-out-alt w-5 text-center"></i>
                    <span x-show="sidebarOpen" x-cloak>Keluar</span>
                </button>
            </form>
        </div>
    </aside>

    <div class="flex-1 flex flex-col min-h-full min-w-0 overflow-x-hidden transition-all duration-300"
         :class="sidebarOpen ? 'lg:ml-64' : 'lg:ml-16'">
        <header class="sticky top-0 z-20 bg-white border-b border-gray-200 shadow-sm">
            <div class="flex items-center gap-3 px-4 h-16">
                <button @click="sidebarOpen = !sidebarOpen; localStorage.setItem('rs-sidebar', sidebarOpen ? 'open' : 'closed')"
                        class="hidden lg:block p-2 rounded-lg text-gray-500 hover:bg-gray-100"><i class="fas fa-bars"></i></button>
                <button @click="mobileOpen = true" class="lg:hidden p-2 rounded-lg text-gray-500 hover:bg-gray-100"><i class="fas fa-bars"></i></button>
                <h1 class="text-base md:text-lg font-semibold text-gray-900 flex-1 truncate">@yield('header', 'Portal Reseller')</h1>

                @include('partials.notif-bell')

                <div class="flex items-center">
                    @if($r?->logo)
                    <img src="{{ storage_url($r->logo) }}" alt="{{ $r->name }}"
                         class="h-9 w-auto max-w-[120px] object-contain rounded-lg border border-gray-100 bg-white p-0.5 shadow-sm">
                    @else
                    <div class="h-9 w-9 rounded-lg bg-purple-100 flex items-center justify-center">
                        <i class="fas fa-handshake text-purple-500 text-sm"></i>
                    </div>
                    @endif
                </div>
            </div>
        </header>

        @if (session('success'))
        <div class="mx-4 mt-4 p-3 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm flex items-start gap-2">
            <i class="fas fa-check-circle mt-0.5"></i><span>{{ session('success') }}</span>
        </div>
        @endif
        @if (session('error'))
        <div class="mx-4 mt-4 p-3 rounded-lg bg-red-50 border border-red-200 text-red-800 text-sm flex items-start gap-2">
            <i class="fas fa-circle-exclamation mt-0.5"></i><span>{{ session('error') }}</span>
        </div>
        @endif

        <main class="flex-1 p-4 md:p-6">
            @yield('content')
        </main>

        <footer class="px-6 py-3 border-t border-gray-200 bg-white text-xs text-gray-400 text-center">
            &copy; {{ date('Y') }} {{ setting('company_name', 'ISP Billing') }}
        </footer>
    </div>
</div>
{{-- Floating Theme Button --}}
<div x-data="{
    open: false,
    colorMode: localStorage.getItem('colorMode') || 'system',
    setColorMode(m) {
        this.colorMode = m;
        localStorage.setItem('colorMode', m);
        const sysDark = window.matchMedia('(prefers-color-scheme: dark)').matches;
        document.documentElement.classList.toggle('dark', m === 'dark' || (m === 'system' && sysDark));
    }
}" @click.outside="open = false">
    {{-- Panel: fixed langsung ke viewport agar selalu paling depan --}}
    <div x-show="open" x-cloak
         x-transition:enter="transition ease-out duration-150"
         x-transition:enter-start="opacity-0 scale-95 translate-y-2"
         x-transition:enter-end="opacity-100 scale-100 translate-y-0"
         style="position:fixed;bottom:80px;right:20px;z-index:99999;"
         class="bg-white rounded-2xl shadow-2xl border border-gray-200 p-4 w-52 space-y-3">
        <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide">Tema Tampilan</p>
        <div class="space-y-1">
            <button @click="setColorMode('light')" class="w-full flex items-center gap-2.5 px-3 py-2 rounded-lg text-sm transition-colors"
                    :class="colorMode === 'light' ? 'bg-blue-50 text-blue-700 font-semibold' : 'text-gray-700 hover:bg-gray-50'">
                <i class="fas fa-sun w-4 text-center text-yellow-500"></i> Terang
                <i x-show="colorMode === 'light'" class="fas fa-check ml-auto text-blue-600 text-xs"></i>
            </button>
            <button @click="setColorMode('dark')" class="w-full flex items-center gap-2.5 px-3 py-2 rounded-lg text-sm transition-colors"
                    :class="colorMode === 'dark' ? 'bg-blue-50 text-blue-700 font-semibold' : 'text-gray-700 hover:bg-gray-50'">
                <i class="fas fa-moon w-4 text-center text-indigo-500"></i> Gelap
                <i x-show="colorMode === 'dark'" class="fas fa-check ml-auto text-blue-600 text-xs"></i>
            </button>
            <button @click="setColorMode('system')" class="w-full flex items-center gap-2.5 px-3 py-2 rounded-lg text-sm transition-colors"
                    :class="colorMode === 'system' ? 'bg-blue-50 text-blue-700 font-semibold' : 'text-gray-700 hover:bg-gray-50'">
                <i class="fas fa-desktop w-4 text-center text-gray-400"></i> Sistem
                <i x-show="colorMode === 'system'" class="fas fa-check ml-auto text-blue-600 text-xs"></i>
            </button>
        </div>
    </div>
    {{-- Tombol toggle --}}
    <button @click="open = !open" title="Pengaturan Tampilan"
            style="position:fixed;bottom:24px;right:20px;z-index:99999;"
            class="w-11 h-11 rounded-full bg-gray-800 text-white shadow-lg flex items-center justify-center hover:bg-gray-700 transition-colors">
        <i class="fas fa-palette text-sm"></i>
    </button>
</div>

<script>
(function() {
    let lastIsolir = null, lastOverdue = null;
    let toast = null;
    function showToast(msg) {
        if (toast) toast.remove();
        toast = document.createElement('div');
        toast.className = 'fixed top-4 right-4 z-[9999] px-4 py-2.5 bg-green-600 text-white text-sm rounded-xl shadow-lg flex items-center gap-2 animate-pulse';
        toast.innerHTML = '<i class="fas fa-sync-alt text-xs"></i> ' + msg;
        document.body.appendChild(toast);
        setTimeout(() => { toast && toast.remove(); toast = null; }, 4000);
    }
    function poll() {
        const csrf = document.querySelector('meta[name="csrf-token"]')?.content;
        const headers = { 'Accept': 'application/json' };
        if (csrf) headers['X-CSRF-TOKEN'] = csrf;
        fetch('{{ route('api.billing-sync') }}', { headers })
            .then(r => r.ok ? r.json() : Promise.reject(r.status))
            .then(data => {
                if (lastIsolir !== null && (data.isolir_count !== lastIsolir || data.overdue_count !== lastOverdue)) {
                    showToast('Data diperbarui — memuat ulang...');
                    setTimeout(() => location.reload(), 2000);
                }
                lastIsolir = data.isolir_count;
                lastOverdue = data.overdue_count;
            })
            .catch(() => {});
    }
    setTimeout(() => { poll(); setInterval(poll, 30000); }, 5000);
})();
</script>
@stack('scripts')

@include('partials.photo-modal')
@include('partials.search-enter-submit')
@include('partials.form-autosave')
@include('partials.geo-gate')
@include('partials.nominal-censor')
</body>
</html>
