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
    <title>{{ $title ?? config('app.name') }} - {{ setting('company_name', config('app.name')) }}</title>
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
    <script>
    document.addEventListener('alpine:init', () => {
        Alpine.store('display', {
            open:    false,
            showTax: JSON.parse(localStorage.getItem('rgl_showTax') || 'false'),
            appMode: localStorage.getItem('rgl_appMode') || 'basic',
            save() {
                localStorage.setItem('rgl_showTax', JSON.stringify(this.showTax));
                localStorage.setItem('rgl_appMode', this.appMode);
            }
        });

        // Menu 3-titik (kebab) di tabel: HANYA SATU yang boleh terbuka.
        // Dulu tiap baris menyimpan `menuOpen` sendiri, dan tombolnya memakai
        // @click.stop sehingga @click.outside menu lain tidak pernah terpicu →
        // dua panel bisa terbuka sekaligus. Dengan satu id bersama di store,
        // membuka menu baru otomatis menutup yang lama (x-show baris lain
        // langsung false) tanpa bergantung pada urutan event.
        Alpine.store('kebab', {
            id: null,
            toggle(id) { this.id = (this.id === id) ? null : id; },
            // Hanya tutup kalau memang menu inilah yang sedang terbuka, supaya
            // klik-di-luar baris lain tidak menutup menu yang baru dibuka.
            close(id)  { if (this.id === id) this.id = null; },
            // Guard `!== null` penting: closeAll() dipanggil dari listener scroll,
            // jadi tanpa guard setiap event scroll akan memicu reaktivitas Alpine
            // walau tak ada menu yang terbuka.
            closeAll() { if (this.id !== null) this.id = null; },
        });

        // Panel kebab memakai position:fixed dengan koordinat yang dihitung SEKALI
        // saat tombol diklik (perlu, supaya tidak terpotong wrapper tabel yang
        // overflow-x-auto). Konsekuensinya: begitu halaman atau tabel di-scroll,
        // tombolnya bergeser tetapi panelnya diam → tampak melayang lepas.
        // Panel juga bisa menempel ke tombol yang sudah keluar layar. Karena itu
        // scroll = tutup, bukan hitung ulang posisi.
        //
        // Capture phase (argumen ke-3 `true`) WAJIB: event scroll tidak bubble,
        // jadi scroll di dalam container ber-overflow (wrapper tabel) hanya
        // tertangkap di fase capture, bukan oleh listener window biasa.
        document.addEventListener('scroll', () => Alpine.store('kebab').closeAll(), true);
        window.addEventListener('resize',   () => Alpine.store('kebab').closeAll());
        // Escape menutup panel, perilaku baku untuk popup.
        document.addEventListener('keydown', e => {
            if (e.key === 'Escape') Alpine.store('kebab').closeAll();
        });
    });
    </script>
    <script src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js" defer></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4/dist/chart.umd.min.js"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    {{-- Tema per-user (users.admin_theme); fallback ke default global bila belum dipilih user ini. --}}
    @php $adminTheme = auth()->user()?->admin_theme ?: setting('admin_theme', 'tailwind'); @endphp
    @php $themeCssVersion = file_exists(public_path('css/dark-mode.css')) ? filemtime(public_path('css/dark-mode.css')) : time(); @endphp
    @if ($adminTheme === 'nextadmin')
    <link rel="stylesheet" href="{{ asset('css/nextadmin-theme.css') }}?v={{ $themeCssVersion }}">
    @elseif ($adminTheme === 'materio')
    @php $materioVersion = file_exists(public_path('css/materio-theme.css')) ? filemtime(public_path('css/materio-theme.css')) : $themeCssVersion; @endphp
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Public+Sans:wght@400;500;600;700;800&display=swap">
    <link rel="stylesheet" href="{{ asset('css/materio-theme.css') }}?v={{ $materioVersion }}">
    @elseif ($adminTheme === 'modernize')
    @php $modernizeVersion = file_exists(public_path('css/modernize-theme.css')) ? filemtime(public_path('css/modernize-theme.css')) : $themeCssVersion; @endphp
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap">
    <link rel="stylesheet" href="{{ asset('css/modernize-theme.css') }}?v={{ $modernizeVersion }}">
    @elseif ($adminTheme === 'sneat')
    @php $sneatVersion = file_exists(public_path('css/sneat-theme.css')) ? filemtime(public_path('css/sneat-theme.css')) : $themeCssVersion; @endphp
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Public+Sans:wght@400;500;600;700;800&display=swap">
    <link rel="stylesheet" href="{{ asset('css/sneat-theme.css') }}?v={{ $sneatVersion }}">
    @elseif ($adminTheme === 'softui')
    @php $softuiVersion = file_exists(public_path('css/softui-theme.css')) ? filemtime(public_path('css/softui-theme.css')) : $themeCssVersion; @endphp
    <link rel="stylesheet" href="{{ asset('css/softui-theme.css') }}?v={{ $softuiVersion }}">
    {{-- Default global Chart.js gaya Soft UI (hanya saat tema softui; tak menyentuh definisi chart per-halaman) --}}
    <script>
        if (window.Chart) try {
            Chart.defaults.font.family = "'Open Sans', ui-sans-serif, system-ui, sans-serif";
            Chart.defaults.font.size = 12;
            Chart.defaults.color = '#8392ab';
            Chart.defaults.borderColor = 'rgba(0,0,0,0.04)';
            Chart.defaults.elements.line.tension = 0.4;        // garis melengkung halus
            Chart.defaults.elements.line.borderWidth = 3;
            Chart.defaults.elements.point.radius = 0;           // titik disembunyikan
            Chart.defaults.elements.point.hoverRadius = 5;
            Chart.defaults.elements.bar.borderRadius = 6;       // bar membulat
            Chart.defaults.elements.bar.borderSkipped = false;
            Chart.defaults.elements.arc.borderWidth = 0;        // pie/doughnut tanpa garis
            Chart.defaults.plugins.legend.labels.usePointStyle = true;
            Chart.defaults.plugins.legend.labels.boxWidth = 8;
            Chart.defaults.plugins.legend.labels.padding = 16;
            Chart.defaults.plugins.tooltip.padding = 10;
            Chart.defaults.plugins.tooltip.cornerRadius = 8;
            Chart.defaults.plugins.tooltip.backgroundColor = 'rgba(52,71,103,0.92)';
            // Grid & sumbu lebih lembut (berlaku default utk semua skala baru)
            Chart.defaults.scale.grid.color = 'rgba(0,0,0,0.04)';
            Chart.defaults.scale.grid.drawTicks = false;
            Chart.defaults.scale.border = { display: false };
            Chart.defaults.scale.ticks = Object.assign({}, Chart.defaults.scale.ticks, { padding: 8, color: '#8392ab' });
        } catch (e) { /* abaikan bila versi Chart.js berbeda */ }
    </script>
    @endif
    <link rel="stylesheet" href="{{ asset('css/dark-mode.css') }}?v={{ $themeCssVersion }}">
    {{-- Sembunyikan nominal: saat <html> punya class .nominal-hidden, elemen .nominal diburamkan --}}
    <style>
        html.nominal-hidden .nominal {
            filter: blur(8px);
            -webkit-filter: blur(8px);
            transition: filter .12s ease;
            cursor: default;
            user-select: none;
        }
    </style>
    {{-- Terapkan sebelum paint agar tak ada kedip nominal saat reload --}}
    <script>
        (function () { try { if (localStorage.getItem('hideNominal') === '1') document.documentElement.classList.add('nominal-hidden'); } catch (e) {} })();
    </script>
    <style>
        .stat-card { @apply bg-white rounded-xl shadow-sm border border-gray-100 p-5; }
        .badge-paid { @apply inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-800; }
        .badge-unpaid { @apply inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-yellow-100 text-yellow-800; }
        .badge-overdue { @apply inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-red-100 text-red-800; }
        .badge-partial { @apply inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-blue-100 text-blue-800; }
        .badge-cancelled { @apply inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-gray-100 text-gray-800; }
        .badge-active { @apply inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-800; }
        .badge-suspended { @apply inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-red-100 text-red-800; }
        .badge-pending { @apply inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-yellow-100 text-yellow-800; }
        .badge-disconnected { @apply inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-gray-100 text-gray-800; }
        .badge-inactive { @apply inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-red-100 text-red-700; }
        .badge-temporarily_off { display: inline-flex; align-items: center; padding: 0.125rem 0.625rem; border-radius: 9999px; font-size: 0.75rem; font-weight: 500; background-color: #f3e8ff; color: #7e22ce; }
        [x-cloak] { display: none !important; }

        /* Filter admin: usahakan tetap ringkas dalam satu baris di layar lebar, TAPI
         * boleh membungkus (wrap) saat filternya banyak/layar sempit — supaya tidak
         * meluber keluar halaman & kotak search tidak menciut. Kontrol non-input dijaga
         * tak menyusut. JANGAN set overflow:auto/hidden di form ini (akan memotong panel
         * dropdown combobox yang absolute). Overflow dibiarkan visible (default). */
        main form[method="GET" i].flex > :not(input) { flex-shrink: 0; }

        /* ──────────────────────────────────────────────────────────────────
         * SAFETY NET tema gelap untuk modal/popup yang masih pakai inline
         * style background putih hardcoded. Idealnya pakai Tailwind class
         * `bg-white dark:bg-gray-800` di markup; CSS ini cuma jaring akhir
         * supaya tidak silau di dark mode. Untuk popup baru, JANGAN pakai
         * inline `style="background:#fff"` — pakai class `dark:` variant.
         * ────────────────────────────────────────────────────────────── */
        html.dark [style*="background:#fff"],
        html.dark [style*="background: #fff"],
        html.dark [style*="background:#ffffff"],
        html.dark [style*="background-color:#fff"] {
            background-color: #1f2937 !important;
            color: #e5e7eb;
        }
        html.dark [style*="background:#f9fafb"],
        html.dark [style*="background:#f3f4f6"] {
            background-color: #374151 !important;
            color: #e5e7eb;
        }
        html.dark [style*="color:#111827"],
        html.dark [style*="color:#1f2937"],
        html.dark [style*="color:#374151"] {
            color: #e5e7eb !important;
        }
        html.dark [style*="color:#6b7280"],
        html.dark [style*="color:#9ca3af"] {
            color: #9ca3af !important;
        }
        html.dark [style*="border:1px solid #e5e7eb"],
        html.dark [style*="border:1px solid #d1d5db"] {
            border-color: #4b5563 !important;
        }

        /* ──────────────────────────────────────────────────────────────────
         * SIDEBAR LIGHT MODE override
         * Sidebar di-hardcode `bg-gray-900 text-white` di markup. Saat user
         * pilih mode LIGHT (html tanpa class .dark), kita flip sidebar ke
         * putih dengan teks gelap supaya konsisten dengan main content.
         * Mode DARK tidak terpengaruh — sidebar tetap dark seperti aslinya.
         * ────────────────────────────────────────────────────────────── */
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
        /* Active menu (bg-blue-600) tetap biru; pertahankan teks putih */
        html:not(.dark) aside.bg-gray-900 .bg-blue-600 { color: #ffffff !important; }
        html:not(.dark) aside.bg-gray-900 .bg-blue-600 * { color: #ffffff !important; }
        /* Logo container (bg-blue-500 / bg-purple-500) tetap berwarna */
        html:not(.dark) aside.bg-gray-900 .bg-blue-500,
        html:not(.dark) aside.bg-gray-900 .bg-purple-500 { color: #ffffff !important; }
    </style>
    @stack('styles')
@include('partials.in-app')
</head>
@php
    $userImpersonation     = app(\App\Services\UserImpersonationService::class);
    $isImpersonating       = $userImpersonation->isImpersonating();
    $canUseDeveloperBypass = app(\App\Services\DeveloperRoleContextService::class)->canUseDeveloperBypass(auth()->user());
    // Role yang memakai sidebar admin (bukan bottom-nav mobile): Developer-bypass + SEMUA
    // role admin (Administrator/Helpdesk/Admin Keuangan/role admin kustom = bukan portal-only).
    // Sebelumnya hanya Administrator → Helpdesk dkk salah dapat bottom-nav mobile.
    $usesAdminSidebar = $canUseDeveloperBypass || !auth()->user()->isPortalOnly();
@endphp
<body class="h-full bg-gray-50 font-sans" data-theme="{{ $adminTheme }}" x-data="{ sidebarOpen: localStorage.getItem('sidebar') !== 'closed', mobileOpen: false, adminMobileOpen: false }">

<div class="flex h-full">
    @if($usesAdminSidebar)
    {{-- Admin: overlay backdrop di mobile saat sidebar terbuka --}}
    <div x-show="adminMobileOpen" @click="adminMobileOpen=false"
         class="fixed inset-0 z-30 bg-black/40 lg:hidden" x-cloak></div>
    @endif
    <!-- Sidebar -->
    <aside
        :class="[sidebarOpen ? 'w-64' : 'w-16', adminMobileOpen ? 'translate-x-0' : '-translate-x-full']"
        class="fixed inset-y-0 left-0 z-40 bg-gray-900 text-white flex flex-col lg:translate-x-0 overflow-hidden" style="transition: width 0.3s, transform 0.3s">

        <!-- Logo -->
        @php
            $appLogo = brand_logo_path();
            $ctx     = app(\App\Services\CompanyContext::class);
            // Nama perusahaan aktif:
            //   - Admin A/B → ambil dari CompanyContext::COMPANIES (hardcoded canonical)
            //   - Shared staff → pakai setting global 'company_name'
            if ($ctx->isCompanyB()) {
                $sidebarCompanyName  = \App\Services\CompanyContext::nameFor(\App\Services\CompanyContext::COMPANY_B);
                $sidebarCompanyBadge = 'Perusahaan B';
                $sidebarBadgeColor   = 'text-pink-300';
            } elseif (!$ctx->isSharedStaff()) {
                $sidebarCompanyName  = \App\Services\CompanyContext::nameFor(\App\Services\CompanyContext::COMPANY_A);
                $sidebarCompanyBadge = 'Perusahaan A';
                $sidebarBadgeColor   = 'text-blue-300';
            } else {
                $sidebarCompanyName  = setting('company_name', 'ISP Billing');
                $sidebarCompanyBadge = null;
                $sidebarBadgeColor   = '';
            }
            // Auto-fit font size berdasar panjang nama (server-side first estimate,
            // dipertajam JS setelah render untuk handle font metrics yang berbeda).
            $nameLen = mb_strlen($sidebarCompanyName);
            if      ($nameLen <= 14) $sidebarFontPx = 14;   // text-sm
            elseif  ($nameLen <= 20) $sidebarFontPx = 13;
            elseif  ($nameLen <= 28) $sidebarFontPx = 12;
            elseif  ($nameLen <= 36) $sidebarFontPx = 11;
            else                     $sidebarFontPx = 10;
        @endphp
        <div class="flex items-center gap-3 p-4 border-b border-gray-700 min-h-[64px]">
            <div class="flex-shrink-0 w-8 h-8 rounded-lg overflow-hidden {{ $appLogo ? 'bg-white p-0.5' : 'bg-blue-500 flex items-center justify-center' }}">
                @if($appLogo)
                <img src="{{ storage_url($appLogo) }}" alt="Logo" class="w-full h-full object-contain">
                @else
                <i class="fas fa-wifi text-white text-sm"></i>
                @endif
            </div>
            <div x-show="sidebarOpen" x-transition class="flex-1 min-w-0 overflow-hidden">
                <div id="sidebar-company-name"
                     class="font-bold leading-tight"
                     style="font-size:{{ $sidebarFontPx }}px;word-break:break-word;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden"
                     title="{{ $sidebarCompanyName }}">{{ $sidebarCompanyName }}</div>
            </div>
        </div>

        <script>
        // Auto-fit final: turunkan font-size jika teks masih overflow setelah render
        // (karakter spesifik lebih lebar dari estimasi server-side).
        (function() {
            const el = document.getElementById('sidebar-company-name');
            if (!el) return;
            let size = parseInt(window.getComputedStyle(el).fontSize, 10) || 14;
            const minSize = 9;
            // Cek overflow vs container width — kalau scrollWidth > clientWidth, kecilkan
            let safety = 12;
            while (safety-- > 0 && size > minSize && (el.scrollHeight > el.clientHeight + 2)) {
                size -= 1;
                el.style.fontSize = size + 'px';
            }
        })();
        </script>

        <!-- Navigation -->
        <nav class="flex-1 p-2 overflow-y-auto space-y-0.5" x-data="{ navSearch: '', openGroup: '', openSubGroup: '' }">

            {{-- Search box --}}
            <div x-show="sidebarOpen" class="px-1 pb-2">
                <div class="relative">
                    {{-- Anti autofill: browser kadang mengisi email/password tersimpan ke sini (ada input
                         password PIN lock screen di halaman). readonly s/d fokus + autocomplete off. --}}
                    <input type="text" name="nav_menu_q" x-model="navSearch" placeholder="Cari menu..."
                           autocomplete="off" autocorrect="off" autocapitalize="off" spellcheck="false"
                           data-lpignore="true" data-1p-ignore data-form-type="other"
                           readonly onfocus="this.removeAttribute('readonly')"
                           class="w-full px-3 pr-7 py-2 bg-gray-800 text-gray-200 placeholder-gray-500 rounded-lg text-xs border border-gray-700 focus:outline-none focus:border-blue-500">
                    <button x-show="navSearch" @click="navSearch = ''"
                            class="absolute right-2 top-1/2 -translate-y-1/2 text-gray-500 hover:text-gray-300">
                        <i class="fas fa-times text-xs"></i>
                    </button>
                </div>
            </div>

            @php
                $userImpersonation = app(\App\Services\UserImpersonationService::class);
                $isImpersonating = $userImpersonation->isImpersonating();
                $impersonator = $userImpersonation->impersonator();
                $developerRoleContext = app(\App\Services\DeveloperRoleContextService::class);
                $isDeveloper = auth()->user()->isDeveloper() && !$isImpersonating;
                $canUseDeveloperBypass = $developerRoleContext->canUseDeveloperBypass(auth()->user());
                // Administrator = akses penuh (konsisten dgn CheckMenuAccess yg mem-bypass Administrator).
                $menuBypass = $canUseDeveloperBypass || auth()->user()->hasRole('Administrator');
                // Boleh lihat menu utk route tertentu? (bypass penuh ATAU punya permission-nya)
                $canSeeRoute = function ($route) use ($menuBypass, $developerRoleContext) {
                    return $menuBypass
                        || $developerRoleContext->canAccessPermission(auth()->user(), $route);
                };
                $actingRole = $developerRoleContext->activeRoleFor(auth()->user());
                $displayRoleName = $developerRoleContext->displayRoleNameFor(auth()->user());
                $availableRoleContexts = $isDeveloper ? $developerRoleContext->availableRoles() : collect();
                // Deteksi halaman detail/edit tiket milik RESELLER (route-binding 'ticket').
                // Dipakai agar sidebar tetap menyorot menu Kemitraan (bukan ISP) saat membuka
                // detail tiket pemasangan/gangguan reseller.
                $curTicket = request()->route('ticket');
                $onResellerTicket   = ($curTicket instanceof \App\Models\Ticket) && $curTicket->reseller_id;
                $onResellerInstall  = $onResellerTicket && $curTicket->type === 'pemasangan';
                $onResellerComplaint= $onResellerTicket && $curTicket->type !== 'pemasangan';
                $navGroups = \App\Support\WebMenu::admin(auth()->user());

                // Hitung group aktif untuk Alpine openGroup
                $activeGroupInit = '';
                foreach ($navGroups as $grp) {
                    $vi = array_filter($grp['items'], fn($i) => isset($i['route']) ? (($i['always_visible'] ?? false) || $canUseDeveloperBypass || $developerRoleContext->canAccessPermission(auth()->user(), $i['route'])) : true);
                    foreach ($vi as $item) {
                        if (($item['type'] ?? '') === 'subgroup') {
                            foreach ($item['children'] as $child) {
                                $rp = explode('.', $child['route']);
                                $act = request()->routeIs($child['route']) ||
                                    (count($rp) > 1 && $child['route'] === $rp[0].'.index' && request()->routeIs($rp[0].'.*'));
                                // Laporan Pemasangan/Gangguan Selesai: sorot juga saat buka halaman detailnya.
                                if (in_array($child['route'], ['reports.installation','reports.trouble'], true) && request()->routeIs($child['route'].'.*')) $act = true;
                                if ($act && in_array($child['route'], ['prospects.index','customer-queue.index','prospects.pending'], true)) {
                                    $hasFromKemitraan  = request('from') === 'kemitraan' || request()->routeIs('prospects.create-reseller');
                                    $itemFromKemitraan = ($child['from'] ?? null) === 'kemitraan';
                                    if ($hasFromKemitraan !== $itemFromKemitraan) $act = false;
                                }
                                if ($child['route'] === 'kemitraan.installation-tickets' && $onResellerInstall)   $act = true;
                                if ($child['route'] === 'kemitraan.complaint-tickets'    && $onResellerComplaint) $act = true;
                                if ($child['route'] === 'kemitraan.customers' && request()->routeIs('customers_reseller.*')) $act = true;
                                if ($child['route'] === 'finance.accounting.journals.index' && request()->routeIs('finance.accounting.journals.*')) $act = true;
                                if ($act) { $activeGroupInit = strtolower($grp['section']); break 3; }
                            }
                            continue;
                        }
                        $rp = explode('.', $item['route']);
                        $act = request()->routeIs($item['route']) ||
                            (count($rp) === 1 && request()->routeIs($rp[0].'.*')) ||
                            (count($rp) > 1 && $item['route'] === $rp[0].'.index' && request()->routeIs($rp[0].'.*') && !request()->routeIs($rp[0].'.map')) ||
                            ($item['route'] === 'settings.zones' && request()->routeIs('settings.zones*'));
                        if ($item['route'] === 'settings.index' && request()->routeIs('settings.zones*', 'settings.invoice-template*', 'settings.schedule*', 'settings.import*')) $act = false;
                        if ($item['route'] === 'inventory.index' && request()->routeIs('inventory.movements', 'inventory.teknisi-requests', 'inventory.teknisi-handover', 'inventory.teknisi-stock', 'inventory.damaged', 'inventory.checks', 'inventory.report')) $act = false;
                        // "Laporan Pendapatan" (reports.index) hanya aktif di halamannya sendiri
                        // (+ export). Wildcard reports.* keliru menyorotnya di reports.installation/
                        // trouble/sales/dll yang merupakan menu terpisah.
                        if ($item['route'] === 'reports.index') $act = request()->routeIs('reports.index', 'reports.export', 'reports.export-pdf');
                        if ($item['route'] === 'vendor.index' && request()->routeIs('vendor.customers', 'vendor.customer.*', 'vendor.report.*', 'vendor.withdrawals', 'vendor.withdrawals.*')) $act = false;
                        if ($item['route'] === 'customer-dismantles.index' && request()->routeIs('customer-dismantles.tickets', 'customer-dismantles.report')) $act = false;
                        if ($item['route'] === 'invoices.index' && request()->routeIs('invoices.manual.*', 'invoices.titip-bayar')) $act = false;
                        if ($item['route'] === 'prospects.index' && request()->routeIs('prospects.pending')) $act = false;
                        // Pisahkan item duplikat (PELANGGAN vs KEMITRAAN) via query param ?from=kemitraan
                        if (in_array($item['route'], ['prospects.index','customer-queue.index','prospects.pending'], true)) {
                            $hasFromKemitraan = request('from') === 'kemitraan' || request()->routeIs('prospects.create-reseller');
                            $itemFromKemitraan = ($item['from'] ?? null) === 'kemitraan';
                            if ($hasFromKemitraan !== $itemFromKemitraan) $act = false;
                        }
                        if ($item['route'] === 'kemitraan.customers' && request()->routeIs('customers_reseller.*')) $act = true;
                        if ($item['route'] === 'kemitraan.invoices' && request()->routeIs('kemitraan.invoices.*')) $act = true;
                        if ($item['route'] === 'vendor.customers' && request()->routeIs('vendor.customer.*')) $act = true;
                        if ($item['route'] === 'absen.dashboard') $act = request()->routeIs('absen.*');
                        if (str_starts_with($item['route'], 'cctv.')) $act = request()->routeIs($item['route'], preg_replace('/\.index$/', '', $item['route']) . '.*');
                        // Tiket ISP tidak aktif kalau sedang buka detail tiket milik reseller.
                        if (in_array($item['route'], ['installation-tickets.index','tickets.index'], true) && $onResellerTicket) $act = false;
                        if ($act) { $activeGroupInit = strtolower($grp['section']); break 2; }
                    }
                }

                // Hitung sub-group aktif untuk Alpine openSubGroup
                $activeSubGroupInit = '';
                foreach ($navGroups as $grp) {
                    foreach ($grp['items'] as $item) {
                        if (($item['type'] ?? '') !== 'subgroup') continue;
                        foreach ($item['children'] as $child) {
                            $rp = explode('.', $child['route']);
                            $act = request()->routeIs($child['route']) ||
                                (count($rp) > 1 && $child['route'] === $rp[0].'.index' && request()->routeIs($rp[0].'.*'));
                            if ($act && in_array($child['route'], ['prospects.index','customer-queue.index','prospects.pending'], true)) {
                                $hasFromKemitraan  = request('from') === 'kemitraan' || request()->routeIs('prospects.create-reseller');
                                $itemFromKemitraan = ($child['from'] ?? null) === 'kemitraan';
                                if ($hasFromKemitraan !== $itemFromKemitraan) $act = false;
                            }
                            if ($child['route'] === 'kemitraan.installation-tickets' && $onResellerInstall)   $act = true;
                            if ($child['route'] === 'kemitraan.complaint-tickets'    && $onResellerComplaint) $act = true;
                            if ($child['route'] === 'kemitraan.customers' && request()->routeIs('customers_reseller.*')) $act = true;
                            if ($child['route'] === 'finance.accounting.journals.index' && request()->routeIs('finance.accounting.journals.*')) $act = true;
                            if ($act) { $activeSubGroupInit = $item['key']; break 3; }
                        }
                    }
                }
            @endphp

            @php
                $groupIcons = [
                    'UTAMA'         => 'fa-gauge-high',
                    'PELANGGAN'     => 'fa-users',
                    'LEAD'          => 'fa-user-tie',
                    'TIKET'         => 'fa-ticket',
                    'INVOICE'       => 'fa-receipt',
                    'TRANSAKSI'     => 'fa-money-bill-wave',
                    'FINANCE'       => 'fa-sack-dollar',
                    'ABSENSI'       => 'fa-user-clock',
                    'KEMITRAAN'     => 'fa-handshake',
                    'VENDOR'        => 'fa-screwdriver-wrench',
                    'MIKROTIK'      => 'fa-server',
                    'RADIUS'        => 'fa-shield-halved',
                    'INFRASTRUKTUR' => 'fa-network-wired',
                    'MONITORING'    => 'fa-chart-line',
                    'OLT'           => 'fa-network-wired',
                    'CCTV'          => 'fa-video',
                    'INTEGRASI'     => 'fa-plug',
                    'INVENTARIS'    => 'fa-boxes-stacked',
                    'LANDING PAGE'  => 'fa-globe',
                    'LAPORAN'       => 'fa-chart-bar',
                    'PENGATURAN'    => 'fa-sliders',
                    'SISTEM'        => 'fa-gear',
                ];
                $groupLabels = [
                    'UTAMA'         => 'Dashboard',
                    'PELANGGAN'     => 'Pelanggan',
                    'LEAD'          => 'Sales',
                    'TIKET'         => 'Tiket',
                    'INVOICE'       => 'Invoice',
                    'TRANSAKSI'     => 'Transaksi',
                    'FINANCE'       => 'Finance',
                    'ABSENSI'       => 'Absensi',
                    'KEMITRAAN'     => 'Kemitraan',
                    'VENDOR'        => 'Vendor',
                    'MIKROTIK'      => 'Mikrotik',
                    'RADIUS'        => 'RADIUS',
                    'INFRASTRUKTUR' => 'Infrastruktur',
                    'MONITORING'    => 'Monitoring',
                    'OLT'           => 'OLT',
                    'CCTV'          => 'CCTV',
                    'INTEGRASI'     => 'Integrasi',
                    'INVENTARIS'    => 'Inventaris',
                    'LANDING PAGE'  => 'Landing Page',
                    'LAPORAN'       => 'Laporan',
                    'PENGATURAN'    => 'Pengaturan',
                    'SISTEM'        => 'Sistem',
                ];
            @endphp
            {{-- Init openGroup setelah $activeGroupInit dihitung --}}
            <div x-init="openGroup = '{{ $activeGroupInit }}'" style="display:none"></div>
            <div x-init="openSubGroup = '{{ $activeSubGroupInit }}'" style="display:none"></div>

            @php $activeGroupKey = ''; @endphp
            @foreach($navGroups as $group)
                @php
                    $visibleItems = array_filter($group['items'], function($item) use ($canSeeRoute) {
                        if (($item['type'] ?? '') === 'subgroup') {
                            // Subgroup tampil hanya bila punya ≥1 anak yang boleh diakses.
                            foreach ($item['children'] as $child) {
                                if (($child['always_visible'] ?? false) || $canSeeRoute($child['route'])) return true;
                            }
                            return false;
                        }
                        if ($item['always_visible'] ?? false) return true;
                        return $canSeeRoute($item['route']);
                    });
                    if (count($visibleItems) === 0) continue;

                    $groupHasActive = false;
                    foreach ($visibleItems as $item) {
                        if (($item['type'] ?? '') === 'subgroup') {
                            foreach ($item['children'] as $child) {
                                $rp = explode('.', $child['route']);
                                $act = request()->routeIs($child['route']) ||
                                    (count($rp) > 1 && $child['route'] === $rp[0].'.index' && request()->routeIs($rp[0].'.*'));
                                // Laporan Pemasangan/Gangguan Selesai: sorot juga saat buka halaman detailnya.
                                if (in_array($child['route'], ['reports.installation','reports.trouble'], true) && request()->routeIs($child['route'].'.*')) $act = true;
                                if ($act && in_array($child['route'], ['prospects.index','customer-queue.index','prospects.pending'], true)) {
                                    $hasFromKemitraan  = request('from') === 'kemitraan' || request()->routeIs('prospects.create-reseller');
                                    $itemFromKemitraan = ($child['from'] ?? null) === 'kemitraan';
                                    if ($hasFromKemitraan !== $itemFromKemitraan) $act = false;
                                }
                                if ($child['route'] === 'kemitraan.installation-tickets' && $onResellerInstall)   $act = true;
                                if ($child['route'] === 'kemitraan.complaint-tickets'    && $onResellerComplaint) $act = true;
                                if ($child['route'] === 'kemitraan.customers' && request()->routeIs('customers_reseller.*')) $act = true;
                                if ($child['route'] === 'finance.accounting.journals.index' && request()->routeIs('finance.accounting.journals.*')) $act = true;
                                if ($act) { $groupHasActive = true; break 2; }
                            }
                            continue;
                        }
                        $routeParts = explode('.', $item['route']);
                        $active = request()->routeIs($item['route']) ||
                            (count($routeParts) === 1 && request()->routeIs($routeParts[0] . '.*')) ||
                            (count($routeParts) > 1 && $item['route'] === $routeParts[0].'.index' && request()->routeIs($routeParts[0] . '.*') && !request()->routeIs($routeParts[0] . '.map')) ||
                            ($item['route'] === 'settings.zones' && request()->routeIs('settings.zones*'));
                        if ($item['route'] === 'settings.index' && request()->routeIs('settings.zones*', 'settings.invoice-template*', 'settings.schedule*', 'settings.import*')) $active = false;
                        if ($item['route'] === 'settings.invoice-template' && request()->routeIs('settings.invoice-template.preview', 'settings.invoice-template.default')) $active = false;
                        if ($item['route'] === 'inventory.index' && request()->routeIs('inventory.movements', 'inventory.teknisi-requests', 'inventory.teknisi-handover', 'inventory.teknisi-stock', 'inventory.damaged', 'inventory.checks', 'inventory.report')) $active = false;
                        if ($item['route'] === 'reports.index') $active = request()->routeIs('reports.index', 'reports.export', 'reports.export-pdf');
                        if ($item['route'] === 'customer-dismantles.index' && request()->routeIs('customer-dismantles.tickets', 'customer-dismantles.report')) $active = false;
                        if ($item['route'] === 'invoices.index' && request()->routeIs('invoices.manual.*', 'invoices.titip-bayar')) $active = false;
                        if ($item['route'] === 'vendor.index' && request()->routeIs('vendor.customers', 'vendor.customer.*', 'vendor.report.*', 'vendor.withdrawals', 'vendor.withdrawals.*')) $active = false;
                        if ($item['route'] === 'prospects.index' && request()->routeIs('prospects.pending')) $active = false;
                        // Pisahkan item duplikat (PELANGGAN vs KEMITRAAN) via query param ?from=kemitraan
                        if (in_array($item['route'], ['prospects.index','customer-queue.index','prospects.pending'], true)) {
                            $hasFromKemitraan = request('from') === 'kemitraan' || request()->routeIs('prospects.create-reseller');
                            $itemFromKemitraan = ($item['from'] ?? null) === 'kemitraan';
                            if ($hasFromKemitraan !== $itemFromKemitraan) $active = false;
                        }
                        if ($item['route'] === 'kemitraan.customers' && request()->routeIs('customers_reseller.*')) $active = true;
                        if ($item['route'] === 'kemitraan.invoices' && request()->routeIs('kemitraan.invoices.*')) $active = true;
                        if ($item['route'] === 'vendor.customers' && request()->routeIs('vendor.customer.*')) $active = true;
                        if ($item['route'] === 'absen.dashboard') $active = request()->routeIs('absen.*');
                        if (str_starts_with($item['route'], 'cctv.')) $active = request()->routeIs($item['route'], preg_replace('/\.index$/', '', $item['route']) . '.*');
                        if (in_array($item['route'], ['installation-tickets.index','tickets.index'], true) && $onResellerTicket) $active = false;
                        if ($active) { $groupHasActive = true; break; }
                    }

                    $groupKey   = strtolower($group['section']);
                    $groupIcon  = $groupIcons[$group['section']] ?? (\App\Support\WebMenu::SECTION_ICONS[$group['section']] ?? 'fa-circle');
                    $groupLabel = $groupLabels[$group['section']] ?? (\App\Support\WebMenu::SECTION_LABELS[$group['section']] ?? $group['section']);
                    $isSingle   = in_array($group['section'], ['UTAMA']);

                    // Kumpulkan label submenu untuk JS search (termasuk anak subgroup yang boleh diakses)
                    $subLabels = collect($visibleItems)->flatMap(function($i) use ($canSeeRoute) {
                        if (($i['type'] ?? '') === 'subgroup') {
                            return collect($i['children'])
                                ->filter(fn($c) => ($c['always_visible'] ?? false) || $canSeeRoute($c['route']))
                                ->map(fn($c) => strtolower($c['label']));
                        }
                        return [strtolower($i['label'])];
                    })->implode('|');

                    if ($groupHasActive) $activeGroupKey = $groupKey;
                @endphp

                @if($isSingle)
                    @foreach($visibleItems as $item)
                    @php $isActive = request()->routeIs($item['route']); @endphp
                    <a href="{{ route($item['route']) }}"
                       x-show="!navSearch || '{{ strtolower($item['label']) }}'.includes(navSearch.toLowerCase())"
                       class="flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm transition-colors {{ $isActive ? 'bg-blue-600 text-white' : 'text-gray-400 hover:bg-gray-800 hover:text-white' }}"
                       title="{{ $item['label'] }}">
                        <i class="fas {{ $item['icon'] }} w-5 text-center flex-shrink-0 text-base"></i>
                        <span x-show="sidebarOpen" x-cloak class="truncate font-medium">{{ $item['label'] }}</span>
                    </a>
                    @endforeach
                @else
                    {{-- Accordion group --}}
                    @php
                        $hasSearchMatch = collect($visibleItems)->contains(fn($i) => true); // akan dicek via JS
                    @endphp
                    <div x-show="!navSearch || '{{ $subLabels }}'.split('|').some(l => l.includes(navSearch.toLowerCase()))">

                        {{-- Group header --}}
                        <button @click="sidebarOpen ? (openGroup === '{{ $groupKey }}' ? openGroup = '' : openGroup = '{{ $groupKey }}') : null"
                                x-show="!navSearch"
                                class="w-full flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm transition-colors {{ $groupHasActive ? 'text-white bg-gray-800' : 'text-gray-400 hover:bg-gray-800 hover:text-white' }}"
                                title="{{ $groupLabel }}">
                            <i class="fas {{ $groupIcon }} w-5 text-center flex-shrink-0 text-base"></i>
                            <span x-show="sidebarOpen" x-cloak class="flex-1 text-left font-medium truncate">{{ $groupLabel }}</span>
                            <i x-show="sidebarOpen" x-cloak
                               :class="openGroup === '{{ $groupKey }}' ? 'fa-chevron-down' : 'fa-chevron-right'"
                               class="fas text-[10px] text-gray-500 flex-shrink-0"></i>
                        </button>

                        {{-- Submenu: buka jika openGroup cocok ATAU sedang search --}}
                        <div x-show="(openGroup === '{{ $groupKey }}' && sidebarOpen) || (navSearch && sidebarOpen)"
                             x-cloak
                             x-transition:enter="transition ease-out duration-150"
                             x-transition:enter-start="opacity-0 -translate-y-1"
                             x-transition:enter-end="opacity-100 translate-y-0"
                             x-transition:leave="transition ease-in duration-100"
                             x-transition:leave-start="opacity-100 translate-y-0"
                             x-transition:leave-end="opacity-0 -translate-y-1"
                             class="mt-0.5 ml-3 pl-3 border-l border-gray-700 space-y-0.5">
                            @foreach($visibleItems as $item)
                                @if(($item['type'] ?? '') === 'subgroup')
                                    @php
                                        // Hanya anak yang boleh diakses role ini (permission).
                                        $vchildren = array_values(array_filter($item['children'], fn($c) => ($c['always_visible'] ?? false) || $canSeeRoute($c['route'])));
                                        $subHasActive = false;
                                        foreach ($vchildren as $child) {
                                            $rp = explode('.', $child['route']);
                                            $isAct = request()->routeIs($child['route']) ||
                                                (count($rp) > 1 && $child['route'] === $rp[0].'.index' && request()->routeIs($rp[0].'.*'));
                                            if (in_array($child['route'], ['reports.installation','reports.trouble'], true) && request()->routeIs($child['route'].'.*')) $isAct = true;
                                            if ($isAct && in_array($child['route'], ['prospects.index','customer-queue.index','prospects.pending'], true)) {
                                                $hasFromKemitraan  = request('from') === 'kemitraan' || request()->routeIs('prospects.create-reseller');
                                                $itemFromKemitraan = ($child['from'] ?? null) === 'kemitraan';
                                                if ($hasFromKemitraan !== $itemFromKemitraan) $isAct = false;
                                            }
                                            if ($child['route'] === 'kemitraan.installation-tickets' && $onResellerInstall)   $isAct = true;
                                            if ($child['route'] === 'kemitraan.complaint-tickets'    && $onResellerComplaint) $isAct = true;
                                            if ($child['route'] === 'kemitraan.customers' && request()->routeIs('customers_reseller.*')) $isAct = true;
                                            if ($child['route'] === 'finance.accounting.journals.index' && request()->routeIs('finance.accounting.journals.*')) $isAct = true;
                                            if ($isAct) { $subHasActive = true; break; }
                                        }
                                        $subChildLabels = implode('|', array_map(fn($c) => strtolower($c['label']), $vchildren));
                                    @endphp
                                    @continue(count($vchildren) === 0)
                                    <div x-show="!navSearch || '{{ $subChildLabels }}'.split('|').some(l => l.includes(navSearch.toLowerCase()))">
                                        <button type="button"
                                                @click="openSubGroup === '{{ $item['key'] }}' ? openSubGroup = '' : openSubGroup = '{{ $item['key'] }}'"
                                                x-show="!navSearch"
                                                class="w-full flex items-center gap-2.5 px-3 py-2 rounded-lg text-sm transition-colors {{ $subHasActive ? 'text-blue-300 bg-blue-600/10' : 'text-gray-400 hover:bg-gray-800 hover:text-white' }}">
                                            <i class="fas {{ $item['icon'] }} w-4 text-center flex-shrink-0 text-xs"></i>
                                            <span class="flex-1 text-left truncate">{{ $item['label'] }}</span>
                                            <i :class="openSubGroup === '{{ $item['key'] }}' ? 'fa-chevron-down' : 'fa-chevron-right'"
                                               class="fas text-[9px] text-gray-500 flex-shrink-0"></i>
                                        </button>
                                        <div x-show="openSubGroup === '{{ $item['key'] }}' || (navSearch)" x-cloak
                                             x-transition:enter="transition ease-out duration-100"
                                             x-transition:enter-start="opacity-0 -translate-y-1"
                                             x-transition:enter-end="opacity-100 translate-y-0"
                                             class="ml-3 pl-3 border-l border-gray-700 space-y-0.5 mt-0.5">
                                            @foreach($vchildren as $child)
                                                @php
                                                    $rp = explode('.', $child['route']);
                                                    $childActive = request()->routeIs($child['route']) ||
                                                        (count($rp) > 1 && $child['route'] === $rp[0].'.index' && request()->routeIs($rp[0].'.*'));
                                                    if (in_array($child['route'], ['reports.installation','reports.trouble'], true) && request()->routeIs($child['route'].'.*')) $childActive = true;
                                                    // Pisahkan item duplikat (PELANGGAN admin vs KEMITRAAN) via ?from=kemitraan
                                                    if (in_array($child['route'], ['prospects.index','customer-queue.index','prospects.pending'], true)) {
                                                        $hasFromKemitraan  = request('from') === 'kemitraan' || request()->routeIs('prospects.create-reseller');
                                                        $itemFromKemitraan = ($child['from'] ?? null) === 'kemitraan';
                                                        if ($hasFromKemitraan !== $itemFromKemitraan) $childActive = false;
                                                    }
                                                    if ($child['route'] === 'kemitraan.installation-tickets' && $onResellerInstall)   $childActive = true;
                                                    if ($child['route'] === 'kemitraan.complaint-tickets'    && $onResellerComplaint) $childActive = true;
                                                    if ($child['route'] === 'kemitraan.customers' && request()->routeIs('customers_reseller.*')) $childActive = true;
                                                    if ($child['route'] === 'finance.accounting.journals.index' && request()->routeIs('finance.accounting.journals.*')) $childActive = true;
                                                @endphp
                                                <a href="{{ route($child['route'], !empty($child['from']) ? ['from' => $child['from']] : []) }}"
                                                   x-show="!navSearch || '{{ strtolower($child['label']) }}'.includes(navSearch.toLowerCase())"
                                                   class="flex items-center gap-2.5 px-3 py-2 rounded-lg text-sm transition-colors {{ $childActive ? 'bg-blue-600 text-white' : 'text-gray-400 hover:bg-gray-800 hover:text-white' }}"
                                                   title="{{ $child['label'] }}">
                                                    <i class="fas {{ $child['icon'] }} w-4 text-center flex-shrink-0 text-xs"></i>
                                                    <span class="truncate">{{ $child['label'] }}</span>
                                                </a>
                                            @endforeach
                                        </div>
                                    </div>
                                @else
                                    @php
                                        $routeParts = explode('.', $item['route']);
                                        $isActive   = request()->routeIs($item['route']) ||
                                            (count($routeParts) === 1 && request()->routeIs($routeParts[0] . '.*')) ||
                                            (count($routeParts) > 1 && $item['route'] === $routeParts[0].'.index' && request()->routeIs($routeParts[0] . '.*') && !request()->routeIs($routeParts[0] . '.map')) ||
                                            ($item['route'] === 'settings.zones' && request()->routeIs('settings.zones*'));
                                        if ($item['route'] === 'settings.index' && request()->routeIs('settings.zones*', 'settings.invoice-template*', 'settings.schedule*', 'settings.import*')) $isActive = false;
                                        if ($item['route'] === 'settings.invoice-template' && request()->routeIs('settings.invoice-template.preview', 'settings.invoice-template.default')) $isActive = false;
                                        if ($item['route'] === 'inventory.index' && request()->routeIs('inventory.movements', 'inventory.teknisi-requests', 'inventory.teknisi-handover', 'inventory.teknisi-stock', 'inventory.damaged', 'inventory.checks', 'inventory.report')) $isActive = false;
                                        if ($item['route'] === 'reports.index') $isActive = request()->routeIs('reports.index', 'reports.export', 'reports.export-pdf');
                                        // Finance: "Dashboard Finance" hanya nyala di dashboard, bukan di semua halaman finance.*
                                        if ($item['route'] === 'finance.index') $isActive = request()->routeIs('finance.index');
                                        // "Transaksi Kas" tetap nyala saat tambah/edit transaksi.
                                        if ($item['route'] === 'finance.transactions.index') $isActive = request()->routeIs('finance.transactions.*');
                                        // "Hutang Vendor" tetap nyala di tambah/detail/edit tagihan.
                                        if ($item['route'] === 'finance.bills.index') $isActive = request()->routeIs('finance.bills.*');
                                        // Absensi: dashboard hanya nyala di absensi.index; riwayat juga nyala di rekap; karyawan juga di halaman rekam wajah.
                                        if ($item['route'] === 'absensi.index') $isActive = request()->routeIs('absensi.index');
                                        if ($item['route'] === 'absensi.records.index') $isActive = request()->routeIs('absensi.records.*');
                                        if ($item['route'] === 'absensi.employees.index') $isActive = request()->routeIs('absensi.employees.*');
                                        // Data HR: kontrak, saldo cuti & offboarding tetap nyala di sub-halamannya.
                                        if ($item['route'] === 'absensi.contracts.index') $isActive = request()->routeIs('absensi.contracts.*');
                                        if ($item['route'] === 'absensi.leave-balances.index') $isActive = request()->routeIs('absensi.leave-balances.*');
                                        if ($item['route'] === 'absensi.offboarding.index') $isActive = request()->routeIs('absensi.offboarding.*');
                                        // Penggajian tetap nyala di detail periode & slip; Slip Gaji Saya juga di detail slip.
                                        if ($item['route'] === 'absensi.salaries.index') $isActive = request()->routeIs('absensi.salaries.*');
                                        if ($item['route'] === 'absensi.payroll.index') $isActive = request()->routeIs('absensi.payroll.*') && !request()->routeIs('absensi.payroll.a1');
                                        if ($item['route'] === 'absensi.payroll.a1') $isActive = request()->routeIs('absensi.payroll.a1');
                                        if ($item['route'] === 'absensi.commissions.index') $isActive = request()->routeIs('absensi.commissions.*');
                                        if ($item['route'] === 'absensi.my-payslips') $isActive = request()->routeIs('absensi.my-payslips*');
                                        // Kasbon: daftar tetap nyala di halaman detail kasbon.
                                        if ($item['route'] === 'absensi.loans.index') $isActive = request()->routeIs('absensi.loans.*');
                                        if ($item['route'] === 'finance.loans.index') $isActive = request()->routeIs('finance.loans.*');
                                        if ($item['route'] === 'absen.dashboard') $isActive = request()->routeIs('absen.*');
                        if (str_starts_with($item['route'], 'cctv.')) $isActive = request()->routeIs($item['route'], preg_replace('/\.index$/', '', $item['route']) . '.*');
                                        if ($item['route'] === 'customer-dismantles.index' && request()->routeIs('customer-dismantles.tickets', 'customer-dismantles.report')) $isActive = false;
                                        if ($item['route'] === 'invoices.index' && request()->routeIs('invoices.manual.*', 'invoices.titip-bayar')) $isActive = false;
                                        if ($item['route'] === 'vendor.index' && request()->routeIs('vendor.customers', 'vendor.customer.*', 'vendor.report.*')) $isActive = false;
                                        // RADIUS: "Koneksi Server" (radius.index) jangan menyala di halaman submenu radius lain.
                                        if ($item['route'] === 'radius.index' && request()->routeIs('radius.profiles.*', 'radius.packages.*', 'radius.users.*', 'radius.nas.*', 'radius.pools.*')) $isActive = false;
                                        if ($item['route'] === 'prospects.index' && request()->routeIs('prospects.pending')) $isActive = false;
                                        // Pisahkan item duplikat (PELANGGAN vs KEMITRAAN) via query param ?from=kemitraan
                                        if (in_array($item['route'], ['prospects.index','customer-queue.index','prospects.pending'], true)) {
                                            $hasFromKemitraan = request('from') === 'kemitraan' || request()->routeIs('prospects.create-reseller');
                                            $itemFromKemitraan = ($item['from'] ?? null) === 'kemitraan';
                                            if ($hasFromKemitraan !== $itemFromKemitraan) $isActive = false;
                                        }
                                        if ($item['route'] === 'kemitraan.customers' && request()->routeIs('customers_reseller.*')) $isActive = true;
                                        if ($item['route'] === 'kemitraan.invoices' && request()->routeIs('kemitraan.invoices.*')) $isActive = true;
                                        if ($item['route'] === 'vendor.customers' && request()->routeIs('vendor.customer.*')) $isActive = true;
                                        // Tiket ISP tidak aktif saat membuka detail tiket milik reseller.
                                        if (in_array($item['route'], ['installation-tickets.index','tickets.index'], true) && $onResellerTicket) $isActive = false;
                                    @endphp
                                    <a href="{{ route($item['route'], !empty($item['from']) ? ['from' => $item['from']] : []) }}"
                                       x-show="!navSearch || '{{ strtolower($item['label']) }}'.includes(navSearch.toLowerCase())"
                                       class="flex items-center gap-2.5 px-3 py-2 rounded-lg text-sm transition-colors {{ $isActive ? 'bg-blue-600 text-white' : 'text-gray-400 hover:bg-gray-800 hover:text-white' }}"
                                       title="{{ $item['label'] }}">
                                        <i class="fas {{ $item['icon'] }} w-4 text-center flex-shrink-0 text-xs"></i>
                                        <span class="truncate">{{ $item['label'] }}</span>
                                    </a>
                                @endif
                            @endforeach
                        </div>
                    </div>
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
                    <div class="text-xs text-gray-400">{{ $displayRoleName }}</div>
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

    <!-- Mobile Bottom Navigation (hanya untuk non-admin, dan hanya di layar < lg) -->
    @php $showBottomNav = !$usesAdminSidebar; @endphp
    @if($showBottomNav)
    <nav class="bg-white border-t border-gray-200 shadow-lg lg:hidden" style="position:fixed;bottom:0;left:0;right:0;z-index:9990">
        @php
            $bottomNavItems = [];
            foreach($navGroups as $group) {
                foreach($group['items'] as $item) {
                    if (($item['type'] ?? '') === 'subgroup') continue;
                    if (($item['always_visible'] ?? false) || $canUseDeveloperBypass || $developerRoleContext->canAccessPermission(auth()->user(), $item['route'])) {
                        $bottomNavItems[] = $item;
                    }
                }
            }
        @endphp
        @php $bnCount = count($bottomNavItems) + 1; @endphp
        <div class="grid" style="grid-template-columns: repeat({{ $bnCount }}, minmax(0, 1fr)); padding-bottom: env(safe-area-inset-bottom)">
            @foreach($bottomNavItems as $bnItem)
            @php
                $bnParts  = explode('.', $bnItem['route']);
                $bnActive = request()->routeIs($bnItem['route'])
                    || (count($bnParts) > 1 && $bnItem['route'] === $bnParts[0].'.index' && request()->routeIs($bnParts[0].'.*'));
            @endphp
            <a href="{{ route($bnItem['route']) }}"
               class="flex flex-col items-center justify-center py-2 px-0.5 transition-colors {{ $bnActive ? 'text-blue-600 bg-blue-50' : 'text-gray-400 hover:text-gray-600 hover:bg-gray-50' }}"
               style="gap:2px">
                <i class="fas {{ $bnItem['icon'] }} leading-none" style="font-size:15px"></i>
                <span style="font-size:8px;line-height:1.1;font-weight:500;overflow:hidden;white-space:nowrap;text-overflow:ellipsis;max-width:100%;display:block;text-align:center">{{ $bnItem['label'] }}</span>
            </a>
            @endforeach

            {{-- Logout --}}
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
    @php
        $mlOpen   = $canUseDeveloperBypass ? 'lg:ml-64' : 'lg:ml-64';
        $mlClosed = $canUseDeveloperBypass ? 'lg:ml-16' : 'lg:ml-16';
    @endphp
    <div class="flex-1 flex flex-col min-h-full min-w-0 overflow-x-hidden transition-all duration-300" :class="sidebarOpen ? '{{ $mlOpen }}' : '{{ $mlClosed }}'">
        <!-- Top Nav -->
        <header class="sticky top-0 z-20 bg-white border-b border-gray-200 shadow-sm">
            <div class="flex items-center gap-3 px-4 h-16">
                <!-- Sidebar toggle -->
                @if($usesAdminSidebar)
                {{-- Admin desktop: toggle sidebar width --}}
                <button @click="sidebarOpen = !sidebarOpen; localStorage.setItem('sidebar', sidebarOpen ? 'open' : 'closed')"
                        class="hidden lg:block p-2 rounded-lg text-gray-500 hover:bg-gray-100">
                    <i class="fas fa-bars"></i>
                </button>
                {{-- Admin mobile: tampilkan sidebar overlay --}}
                <button @click="adminMobileOpen = !adminMobileOpen"
                        class="block lg:hidden p-2 rounded-lg text-gray-500 hover:bg-gray-100">
                    <i class="fas fa-bars"></i>
                </button>
                @else
                {{-- Teknisi: hanya desktop --}}
                <button @click="sidebarOpen = !sidebarOpen; localStorage.setItem('sidebar', sidebarOpen ? 'open' : 'closed')"
                        class="hidden lg:block p-2 rounded-lg text-gray-500 hover:bg-gray-100">
                    <i class="fas fa-bars"></i>
                </button>
                @endif

                <!-- Breadcrumb -->
                <div class="flex items-center gap-1 text-sm text-gray-500">
                    @yield('breadcrumb')
                </div>

                <div class="ml-auto flex items-center gap-3">
                    @php
                        // Jam server otoritatif (tahan terhadap browser clock yang salah).
                        // Timezone display default ke Asia/Jakarta (bisnis Indonesia) kecuali
                        // app.timezone di-set eksplisit ke timezone non-UTC.
                        $navTz   = config('app.timezone') !== 'UTC' ? config('app.timezone') : 'Asia/Jakarta';
                        $navNow  = \Carbon\Carbon::now()->setTimezone($navTz);
                    @endphp
                    {{-- Tanggal & jam live (mengikuti waktu SERVER, bukan browser) — text only, follow tema --}}
                    <div id="navbar-datetime"
                         data-server-epoch-ms="{{ (int) (microtime(true) * 1000) }}"
                         data-server-tz="{{ $navTz }}"
                         title="Jam server ({{ $navTz }})"
                         class="flex items-center px-1 leading-tight">
                        <div class="text-right">
                            <div id="navbar-live-date"
                                 class="text-[11px] font-medium text-gray-500 dark:text-gray-400">{{ $navNow->locale('id')->isoFormat('dddd, D MMMM YYYY') }}</div>
                            <div id="navbar-live-clock"
                                 class="text-sm font-bold text-blue-700 dark:text-blue-300"
                                 style="font-family:ui-monospace,SFMono-Regular,Menlo,monospace">{{ $navNow->format('H:i:s') }}</div>
                        </div>
                    </div>

                    @if(auth()->user()->canSwitchCompany())
                    @php
                        $swCtx    = app(\App\Services\CompanyContext::class);
                        $swActive = $swCtx->id() ?? \App\Services\CompanyContext::COMPANY_A;
                        $swNameA  = \App\Services\CompanyContext::nameFor(\App\Services\CompanyContext::COMPANY_A);
                        $swNameB  = \App\Services\CompanyContext::nameFor(\App\Services\CompanyContext::COMPANY_B);
                    @endphp
                    <div class="hidden md:flex items-center gap-1 rounded-xl border border-gray-200 bg-gray-50 p-1"
                         title="Perusahaan aktif — klik untuk berpindah">
                        <i class="fas fa-building-user text-gray-400 text-xs px-1.5"></i>
                        <form method="POST" action="{{ route('company.switch') }}">
                            @csrf
                            <input type="hidden" name="company" value="{{ \App\Services\CompanyContext::COMPANY_A }}">
                            <input type="hidden" name="redirect_to" value="{{ request()->fullUrl() }}">
                            <button type="submit" title="{{ $swNameA }}"
                                    class="px-2.5 py-1 rounded-lg text-xs font-semibold transition-colors {{ $swActive == \App\Services\CompanyContext::COMPANY_A ? 'bg-blue-600 text-white shadow-sm' : 'text-gray-500 hover:bg-gray-200' }}">
                                {{ \Illuminate\Support\Str::limit($swNameA, 16) }}
                            </button>
                        </form>
                        <form method="POST" action="{{ route('company.switch') }}">
                            @csrf
                            <input type="hidden" name="company" value="{{ \App\Services\CompanyContext::COMPANY_B }}">
                            <input type="hidden" name="redirect_to" value="{{ request()->fullUrl() }}">
                            <button type="submit" title="{{ $swNameB }}"
                                    class="px-2.5 py-1 rounded-lg text-xs font-semibold transition-colors {{ $swActive == \App\Services\CompanyContext::COMPANY_B ? 'bg-emerald-600 text-white shadow-sm' : 'text-gray-500 hover:bg-gray-200' }}">
                                {{ \Illuminate\Support\Str::limit($swNameB, 16) }}
                            </button>
                        </form>
                    </div>
                    @endif

                    @include('features.branch._switcher') {{-- MULTI CABANG: pemilih cabang aktif --}}

                    {{-- Selector "Mode" (switch role-context Developer) dihilangkan dari navbar atas permintaan. --}}

                    <!-- Color mode toggle dipindah ke floating settings panel -->

                    <!-- Sembunyikan nominal (privasi saldo/rupiah) -->
                    <button type="button" onclick="toggleNominal()" id="nominal-toggle"
                            class="relative p-2 rounded-lg text-gray-500 hover:bg-gray-100"
                            title="Sembunyikan / tampilkan nominal">
                        <i class="fas fa-eye text-base" id="nominal-toggle-icon"></i>
                    </button>

                    <!-- Notifications -->
                    <div class="relative" id="staff-notif-wrapper">
                        <button onclick="toggleStaffNotif()" class="relative p-2 rounded-lg text-gray-500 hover:bg-gray-100">
                            <i class="fas fa-bell text-base"></i>
                            <span id="staff-notif-badge"
                                  class="hidden absolute"
                                  style="top:2px;right:-2px;min-width:10px;height:10px;font-size:7px;line-height:10px;padding:0 2px;background:#ef4444;color:#fff;font-weight:700;border-radius:999px;border:1px solid #fff;text-align:center;white-space:nowrap">0</span>
                        </button>
                        <div id="staff-notif-dropdown"
                             class="hidden bg-white rounded-xl shadow-xl border border-gray-100 overflow-hidden"
                             style="position:fixed;z-index:99999;width:min(360px,calc(100vw - 24px))">
                            <div class="flex items-center justify-between px-4 py-2.5 border-b border-gray-100">
                                <span class="text-sm font-semibold text-gray-700">Notifikasi</span>
                                <button onclick="staffNotifReadAll()" class="text-xs text-blue-600 hover:underline">Tandai semua dibaca</button>
                            </div>
                            <div id="staff-notif-list" class="max-h-72 overflow-y-auto divide-y divide-gray-50">
                                <div class="px-4 py-6 text-center text-sm text-gray-400">Memuat...</div>
                            </div>
                            <a href="{{ route('notifications.index') }}" class="block px-4 py-2.5 text-xs font-medium text-blue-600 hover:bg-blue-50 text-center border-t border-gray-100">
                                <i class="fas fa-clock-rotate-left mr-1"></i> Lihat Riwayat Notifikasi
                            </a>
                        </div>
                    </div>

                    <!-- User dropdown -->
                    <div class="relative" x-data="{open:false}">
                        <button @click="open=!open" class="flex items-center gap-2 px-3 py-2 rounded-lg hover:bg-gray-100">
                            <div class="w-7 h-7 bg-blue-500 rounded-full overflow-hidden flex items-center justify-center text-white font-bold text-xs flex-shrink-0">
                                @if(auth()->user()->avatar)
                                <img src="{{ storage_url(auth()->user()->avatar) }}" alt="avatar" class="w-full h-full object-cover">
                                @else
                                {{ strtoupper(substr(auth()->user()->name, 0, 1)) }}
                                @endif
                            </div>
                            <span class="text-sm font-medium text-gray-700 hidden sm:block">{{ auth()->user()->name }}</span>
                            <i class="fas fa-chevron-down text-xs text-gray-400"></i>
                        </button>
                        <div x-show="open" @click.away="open=false" class="absolute right-0 mt-2 w-48 bg-white rounded-xl shadow-lg border border-gray-100 py-2 z-50">
                            <div class="px-4 py-2 border-b">
                                <div class="text-sm font-medium">{{ auth()->user()->name }}</div>
                                <div class="text-xs text-gray-500">{{ $displayRoleName }}</div>
                            </div>
                            @if($isImpersonating && $impersonator)
                            <div class="px-4 py-3 border-b">
                                <div class="text-[11px] font-semibold uppercase tracking-wide text-amber-600">Impersonasi</div>
                                <div class="mt-1 text-xs text-gray-500">Kembali ke akun Developer {{ $impersonator->name }}.</div>
                                <form method="POST" action="{{ route('developer.impersonation.leave') }}" class="mt-3">
                                    @csrf
                                    <button type="submit" class="w-full rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-sm font-medium text-amber-900 hover:bg-amber-100">
                                        Kembali ke Developer
                                    </button>
                                </form>
                            </div>
                            @endif
                            {{-- Selector "Mode Role" (role-context Developer) dihilangkan dari menu atas permintaan. --}}
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button type="submit" class="w-full flex items-center gap-2 px-4 py-2 text-sm text-red-600 hover:bg-red-50">
                                    <i class="fas fa-sign-out-alt w-4"></i> Keluar
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </header>

        <!-- Page Content -->
        <main class="flex-1 min-w-0 overflow-x-hidden p-3 sm:p-5 lg:p-6 {{ ($canUseDeveloperBypass || !($showBottomNav ?? false)) ? 'pb-6' : 'pb-16 lg:pb-6' }}">
            @if($isImpersonating && $impersonator)
            <div class="mb-5 rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3">
                <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                    <div class="flex items-start gap-3">
                        <div class="flex h-10 w-10 flex-shrink-0 items-center justify-center rounded-xl bg-amber-100 text-amber-700">
                            <i class="fas fa-user-secret"></i>
                        </div>
                        <div>
                            <div class="text-sm font-semibold text-amber-900">Mode login sebagai user aktif</div>
                            <div class="mt-1 text-sm text-amber-800">
                                Anda sedang menggunakan akun <span class="font-semibold">{{ auth()->user()->name }}</span> dan bisa kembali ke akun Developer <span class="font-semibold">{{ $impersonator->name }}</span> kapan saja.
                            </div>
                        </div>
                    </div>
                    <form method="POST" action="{{ route('developer.impersonation.leave') }}">
                        @csrf
                        <button type="submit" class="inline-flex items-center gap-2 rounded-xl border border-amber-300 bg-white px-4 py-2 text-sm font-medium text-amber-900 hover:bg-amber-100">
                            <i class="fas fa-arrow-rotate-left"></i> Kembali ke {{ $impersonator->name }}
                        </button>
                    </form>
                </div>
            </div>
            @endif
            @yield('content')
        </main>

        <!-- Footer -->
        <footer class="px-6 py-3 border-t border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 text-xs text-gray-400 dark:text-gray-500 flex items-center justify-between gap-3">
            <span class="flex-1 text-center">
                &copy; {{ date('Y') }} {{ setting('company_name', 'ISP Billing') }}
            </span>
            <a href="https://github.com/rglprnm" target="_blank" rel="noopener"
               title="GitHub @rglprnm"
               class="shrink-0 inline-flex items-center justify-center w-7 h-7 rounded-full text-gray-400 hover:text-gray-900 dark:hover:text-white hover:bg-gray-100 dark:hover:bg-gray-700 transition-colors">
                <i class="fab fa-github text-base"></i>
            </a>
        </footer>
    </div>
</div>

<!-- Toast Notification Container -->
<div id="toast-container" class="fixed top-5 right-5 z-[99999] flex flex-col gap-3 pointer-events-none" style="min-width:300px;max-width:380px"></div>

<!-- Floating Display Settings -->
<div x-data style="position:fixed;bottom:88px;right:20px;z-index:9980">

    {{-- Trigger button --}}
    <button @click="$store.display.open = !$store.display.open"
            :class="$store.display.open ? 'bg-blue-700 shadow-xl' : 'bg-blue-600 shadow-lg hover:bg-blue-700'"
            class="w-11 h-11 rounded-full flex items-center justify-center text-white transition-all duration-200 relative"
            title="Pengaturan Tampilan">
        <i class="fas fa-sliders-h text-sm" :class="$store.display.open ? 'fa-spin-slow' : ''"></i>
        <span x-show="$store.display.showTax" x-cloak
              class="absolute -top-1 -right-1 w-3 h-3 bg-orange-400 rounded-full border-2 border-white"></span>
    </button>

    {{-- Popup panel --}}
    <div x-show="$store.display.open"
         x-cloak
         @click.away="$store.display.open = false"
         x-transition:enter="transition ease-out duration-150"
         x-transition:enter-start="opacity-0 scale-95 translate-y-2"
         x-transition:enter-end="opacity-100 scale-100 translate-y-0"
         x-transition:leave="transition ease-in duration-100"
         x-transition:leave-start="opacity-100 scale-100"
         x-transition:leave-end="opacity-0 scale-95"
         style="position:absolute;bottom:52px;right:0;width:270px;transform-origin:bottom right"
         class="bg-white rounded-2xl shadow-2xl border border-gray-100 overflow-hidden">

        {{-- Header --}}
        <div class="px-4 py-3 border-b border-gray-100 flex items-center gap-2.5">
            <div class="w-7 h-7 rounded-lg bg-blue-100 flex items-center justify-center shrink-0">
                <i class="fas fa-sliders-h text-blue-600 text-xs"></i>
            </div>
            <span class="text-sm font-semibold text-gray-800">Pengaturan Tampilan</span>
        </div>

        {{-- Settings --}}
        <div class="px-4 py-3 space-y-4">

            {{-- Harga Real & PPN --}}
            <label class="flex items-start gap-3 cursor-pointer group">
                <div class="mt-0.5 shrink-0">
                    <input type="checkbox"
                           x-model="$store.display.showTax"
                           @change="$store.display.save()"
                           class="w-4 h-4 text-blue-600 border-gray-300 rounded focus:ring-blue-500 cursor-pointer">
                </div>
                <div class="min-w-0">
                    <p class="text-sm font-medium text-gray-700 group-hover:text-gray-900 leading-tight">Harga Real &amp; PPN</p>
                    <p class="text-xs text-gray-400 mt-0.5 leading-snug">Tampilkan Harga Paket, PPN 11%, dan Biaya Admin di tabel &amp; detail invoice</p>
                </div>
            </label>

            <div class="border-t border-gray-100"></div>

            {{-- Mode Aplikasi --}}
            <div>
                <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide mb-2">Mode Aplikasi</p>
                <div class="space-y-1.5">
                    {{-- Advance --}}
                    <button type="button"
                            @click="$store.display.appMode = 'advance'; $store.display.save()"
                            :class="$store.display.appMode === 'advance'
                                ? 'border-indigo-500 bg-indigo-50'
                                : 'border-gray-200 hover:border-indigo-300 hover:bg-gray-50'"
                            class="w-full flex items-center gap-2.5 p-2.5 rounded-xl border-2 transition-all text-left">
                        <div class="w-7 h-7 rounded-lg flex items-center justify-center shrink-0"
                             :class="$store.display.appMode === 'advance' ? 'bg-indigo-100' : 'bg-gray-100'">
                            <i class="fas fa-table-cells text-xs"
                               :class="$store.display.appMode === 'advance' ? 'text-indigo-600' : 'text-gray-500'"></i>
                        </div>
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center justify-between">
                                <p class="text-sm font-semibold" :class="$store.display.appMode === 'advance' ? 'text-indigo-700' : 'text-gray-700'">Advance</p>
                                <i x-show="$store.display.appMode === 'advance'" class="fas fa-check-circle text-indigo-500 text-xs"></i>
                            </div>
                            <p class="text-[11px] text-gray-400 leading-snug">Semua kolom ditampilkan</p>
                        </div>
                    </button>
                    {{-- Basic --}}
                    <button type="button"
                            @click="$store.display.appMode = 'basic'; $store.display.save()"
                            :class="$store.display.appMode === 'basic'
                                ? 'border-indigo-500 bg-indigo-50'
                                : 'border-gray-200 hover:border-indigo-300 hover:bg-gray-50'"
                            class="w-full flex items-center gap-2.5 p-2.5 rounded-xl border-2 transition-all text-left">
                        <div class="w-7 h-7 rounded-lg flex items-center justify-center shrink-0"
                             :class="$store.display.appMode === 'basic' ? 'bg-indigo-100' : 'bg-gray-100'">
                            <i class="fas fa-list text-xs"
                               :class="$store.display.appMode === 'basic' ? 'text-indigo-600' : 'text-gray-500'"></i>
                        </div>
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center justify-between">
                                <p class="text-sm font-semibold" :class="$store.display.appMode === 'basic' ? 'text-indigo-700' : 'text-gray-700'">Basic</p>
                                <i x-show="$store.display.appMode === 'basic'" class="fas fa-check-circle text-indigo-500 text-xs"></i>
                            </div>
                            <p class="text-[11px] text-gray-400 leading-snug">Nama, telepon, bulan, total, status</p>
                        </div>
                    </button>
                    {{-- Technical --}}
                    <button type="button"
                            @click="$store.display.appMode = 'technical'; $store.display.save()"
                            :class="$store.display.appMode === 'technical'
                                ? 'border-indigo-500 bg-indigo-50'
                                : 'border-gray-200 hover:border-indigo-300 hover:bg-gray-50'"
                            class="w-full flex items-center gap-2.5 p-2.5 rounded-xl border-2 transition-all text-left">
                        <div class="w-7 h-7 rounded-lg flex items-center justify-center shrink-0"
                             :class="$store.display.appMode === 'technical' ? 'bg-indigo-100' : 'bg-gray-100'">
                            <i class="fas fa-network-wired text-xs"
                               :class="$store.display.appMode === 'technical' ? 'text-indigo-600' : 'text-gray-500'"></i>
                        </div>
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center justify-between">
                                <p class="text-sm font-semibold" :class="$store.display.appMode === 'technical' ? 'text-indigo-700' : 'text-gray-700'">Technical</p>
                                <i x-show="$store.display.appMode === 'technical'" class="fas fa-check-circle text-indigo-500 text-xs"></i>
                            </div>
                            <p class="text-[11px] text-gray-400 leading-snug">Tambah kolom OLT &amp; Signal (dari ONU tertaut) di tabel pelanggan ISP</p>
                        </div>
                    </button>
                </div>
            </div>

            <div class="border-t border-gray-100"></div>

            {{-- Mode Warna --}}
            <div>
                <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide mb-2">Mode Warna</p>
                <div class="flex gap-1.5">
                    <button type="button" onclick="setColorMode('light')"
                            class="flex-1 flex flex-col items-center gap-1 py-2 px-1 rounded-lg border border-gray-200 hover:border-blue-400 hover:bg-blue-50 transition-colors cm-mode-btn"
                            data-mode="light">
                        <i class="fas fa-sun text-yellow-500 text-sm"></i>
                        <span class="text-[11px] text-gray-600 font-medium">Terang</span>
                    </button>
                    <button type="button" onclick="setColorMode('dark')"
                            class="flex-1 flex flex-col items-center gap-1 py-2 px-1 rounded-lg border border-gray-200 hover:border-blue-400 hover:bg-blue-50 transition-colors cm-mode-btn"
                            data-mode="dark">
                        <i class="fas fa-moon text-indigo-500 text-sm"></i>
                        <span class="text-[11px] text-gray-600 font-medium">Gelap</span>
                    </button>
                    <button type="button" onclick="setColorMode('system')"
                            class="flex-1 flex flex-col items-center gap-1 py-2 px-1 rounded-lg border border-gray-200 hover:border-blue-400 hover:bg-blue-50 transition-colors cm-mode-btn"
                            data-mode="system">
                        <i class="fas fa-desktop text-gray-500 text-sm"></i>
                        <span class="text-[11px] text-gray-600 font-medium">Sistem</span>
                    </button>
                </div>
            </div>

        </div>

        {{-- Footer indicator --}}
        <div x-show="$store.display.showTax" x-cloak
             class="px-4 py-2 bg-orange-50 border-t border-orange-100">
            <p class="text-xs text-orange-600 font-medium flex items-center gap-1.5">
                <i class="fas fa-circle-check text-[10px]"></i> Mode Harga Real aktif
            </p>
        </div>
    </div>
</div>

<!-- Custom Alert Modal -->
<div id="custom-alert-modal" class="hidden fixed inset-0 flex items-center justify-center p-4" style="z-index:2147483647;background:rgba(0,0,0,0.45)">
    <div id="custom-alert-panel" style="background:#fff;border-radius:18px;box-shadow:0 25px 60px rgba(0,0,0,0.2);width:100%;max-width:380px;overflow:hidden;animation:dialogIn .2s ease">
        <div style="padding:28px 24px 24px;text-align:center">
            <div style="width:54px;height:54px;background:#eff6ff;border-radius:50%;display:flex;align-items:center;justify-content:center;margin:0 auto 14px">
                <i class="fas fa-circle-info" style="color:#2563eb;font-size:22px"></i>
            </div>
            <p id="custom-alert-msg" style="font-size:14px;color:#374151;line-height:1.6;margin:0 0 20px"></p>
            <button onclick="hideCustomAlert()"
                    style="background:#2563eb;color:#fff;padding:9px 28px;border-radius:10px;border:none;cursor:pointer;font-size:13px;font-weight:600;width:100%"
                    onmouseover="this.style.background='#1d4ed8'" onmouseout="this.style.background='#2563eb'">OK</button>
        </div>
    </div>
</div>

<!-- Custom Confirm Modal -->
<div id="custom-confirm-modal" class="hidden fixed inset-0 flex items-center justify-center p-4" style="z-index:2147483647;background:rgba(0,0,0,0.45)">
    <div id="custom-confirm-panel" style="background:#fff;border-radius:18px;box-shadow:0 25px 60px rgba(0,0,0,0.2);width:100%;max-width:380px;overflow:hidden;animation:dialogIn .2s ease">
        <div style="padding:28px 24px 24px;text-align:center">
            <div style="width:54px;height:54px;background:#fef2f2;border-radius:50%;display:flex;align-items:center;justify-content:center;margin:0 auto 14px">
                <i class="fas fa-triangle-exclamation" style="color:#dc2626;font-size:22px"></i>
            </div>
            <p id="custom-confirm-msg" style="font-size:14px;color:#374151;line-height:1.6;margin:0 0 20px"></p>
            <div style="display:flex;gap:10px">
                <button id="custom-confirm-cancel-btn" onclick="onConfirmCancel()"
                        style="flex:1;background:#f3f4f6;color:#374151;padding:9px 16px;border-radius:10px;border:none;cursor:pointer;font-size:13px;font-weight:500"
                        onmouseover="this.style.background='#e5e7eb'" onmouseout="this.style.background='#f3f4f6'">Batal</button>
                <button onclick="onConfirmOK()" id="custom-confirm-ok-btn"
                        style="flex:1;background:#dc2626;color:#fff;padding:9px 16px;border-radius:10px;border:none;cursor:pointer;font-size:13px;font-weight:600"
                        onmouseover="this.style.background='#b91c1c'" onmouseout="this.style.background='#dc2626'">Ya, Lanjutkan</button>
            </div>
        </div>
    </div>
</div>
<style>
@keyframes dialogIn {
    from { opacity:0; transform:scale(.95) translateY(8px) }
    to   { opacity:1; transform:scale(1) translateY(0) }
}
</style>

<!-- Shared row-delete form (used by all tables to avoid nested forms inside bulk-form) -->
<form id="x-delete-form" method="POST" style="display:none">
    @csrf
    <input type="hidden" name="_method" value="DELETE">
</form>

<form id="x-impersonate-form" method="POST" style="display:none">
    @csrf
</form>

<script>
window.csrfToken = "{{ csrf_token() }}";

// ── Custom Dialog System ──────────────────────────────────────────────────
let _confirmOkCb = null;

function showCustomAlert(msg) {
    document.getElementById('custom-alert-msg').textContent = msg;
    document.getElementById('custom-alert-modal').classList.remove('hidden');
}
function hideCustomAlert() {
    document.getElementById('custom-alert-modal').classList.add('hidden');
}

function showCustomConfirm(msg, onOk, okLabel) {
    document.getElementById('custom-confirm-msg').textContent = msg;
    const btn = document.getElementById('custom-confirm-ok-btn');
    btn.textContent = okLabel || 'Ya, Lanjutkan';
    _confirmOkCb = onOk || null;
    document.getElementById('custom-confirm-modal').classList.remove('hidden');
}
function hideCustomConfirm() {
    document.getElementById('custom-confirm-modal').classList.add('hidden');
    _confirmOkCb = null;
}
function onConfirmOK() {
    const cb = _confirmOkCb;
    hideCustomConfirm();
    if (cb) cb();
}
function onConfirmCancel() {
    hideCustomConfirm();
}

// Public API (untuk dipakai eksplisit di JS)
function confirmDialog(message, onOk, okLabel) {
    showCustomConfirm(message, onOk, okLabel);
}
function alertDialog(message) {
    showCustomAlert(message);
}

// Tutup saat klik backdrop
document.getElementById('custom-alert-modal').addEventListener('click', function(e) {
    if (e.target === this) hideCustomAlert();
});
document.getElementById('custom-confirm-modal').addEventListener('click', function(e) {
    if (e.target === this) onConfirmCancel();
});

// Tutup saat Escape
document.addEventListener('keydown', function(e) {
    if (e.key !== 'Escape') return;
    hideCustomAlert();
    onConfirmCancel();
});

// Track submit buttons untuk handle onsubmit="return confirm()"
let _pendingSubmitForm = null;
document.addEventListener('click', function(e) {
    const btn = e.target.closest('button[type=submit], input[type=submit]');
    _pendingSubmitForm = btn ? btn.closest('form') : null;
}, true);

// Override window.confirm — menangani onsubmit="return confirm()" di semua form
window.confirm = function(message) {
    const form = _pendingSubmitForm;
    showCustomConfirm(message, function() {
        if (form) {
            form.onsubmit = null;
            form.removeAttribute('onsubmit');
            form.submit();
        }
    });
    return false; // batalkan submission sementara
};

// Override window.alert
window.alert = function(message) {
    showCustomAlert(message);
};

// ── Toast system ────────────────────────────────────────────────────────────
const TOAST_CONFIG = {
    success : { bg: '#f0fdf4', border: '#86efac', icon: 'fa-circle-check',    color: '#16a34a', title: 'Berhasil' },
    error   : { bg: '#fef2f2', border: '#fca5a5', icon: 'fa-circle-xmark',    color: '#dc2626', title: 'Error' },
    warning : { bg: '#fffbeb', border: '#fcd34d', icon: 'fa-triangle-exclamation', color: '#d97706', title: 'Peringatan' },
    info    : { bg: '#eff6ff', border: '#93c5fd', icon: 'fa-circle-info',      color: '#2563eb', title: 'Info' },
};

function showToast(type, message, duration = 4000) {
    const cfg = TOAST_CONFIG[type] || TOAST_CONFIG.info;
    const id  = 'toast-' + Date.now();
    const el  = document.createElement('div');
    el.id = id;
    el.style.cssText = `pointer-events:auto;background:${cfg.bg};border:1.5px solid ${cfg.border};border-radius:14px;padding:14px 16px;box-shadow:0 8px 32px rgba(0,0,0,0.13);display:flex;align-items:flex-start;gap:12px;opacity:0;transform:translateX(40px);transition:opacity .28s,transform .28s;`;
    el.innerHTML = `
        <div style="flex-shrink:0;width:34px;height:34px;background:${cfg.color}18;border-radius:50%;display:flex;align-items:center;justify-content:center;">
            <i class="fas ${cfg.icon}" style="color:${cfg.color};font-size:15px;"></i>
        </div>
        <div style="flex:1;min-width:0;">
            <div style="font-weight:700;font-size:13px;color:#1e293b;margin-bottom:2px;">${cfg.title}</div>
            <div style="font-size:12.5px;color:#475569;line-height:1.45;word-break:break-word;">${message}</div>
        </div>
        <button onclick="dismissToast('${id}')" style="flex-shrink:0;background:none;border:none;cursor:pointer;color:#94a3b8;font-size:14px;padding:2px;line-height:1;" title="Tutup">
            <i class="fas fa-times"></i>
        </button>`;

    // progress bar
    const bar = document.createElement('div');
    bar.style.cssText = `position:absolute;bottom:0;left:0;height:3px;border-radius:0 0 14px 14px;background:${cfg.color};width:100%;transition:width ${duration}ms linear;`;
    el.style.position = 'relative';
    el.style.overflow = 'hidden';
    el.appendChild(bar);

    document.getElementById('toast-container').appendChild(el);
    requestAnimationFrame(() => { el.style.opacity = '1'; el.style.transform = 'translateX(0)'; });
    requestAnimationFrame(() => { requestAnimationFrame(() => { bar.style.width = '0'; }); });

    setTimeout(() => dismissToast(id), duration);
}

function dismissToast(id) {
    const el = document.getElementById(id);
    if (!el) return;
    el.style.opacity = '0';
    el.style.transform = 'translateX(40px)';
    setTimeout(() => el.remove(), 300);
}

// ── Boot flash messages from server ────────────────────────────────────────
document.addEventListener('DOMContentLoaded', function () {
    @foreach(['success','error','warning','info'] as $ftype)
    @if(session($ftype))
    showToast('{{ $ftype }}', @json(session($ftype)));
    @endif
    @endforeach
    @if(session('wa_safe_link'))
    showToast('info', '<a href="' + @json(session('wa_safe_link')) + '" style="color:#2563eb;text-decoration:underline;font-weight:600;">Buka Antrian Broadcast &rarr;</a>', 10000);
    @endif

    // data-confirm links/buttons. Setelah "Ya, Lanjutkan", klik diulang dengan
    // penanda agar listener ini MELEWATKANNYA — dulu klik ulang tertangkap listener
    // yang sama (preventDefault + dialog "Yakin?" lagi) sehingga form tak pernah terkirim.
    document.querySelectorAll('[data-confirm]').forEach(el => {
        el.addEventListener('click', e => {
            if (el.dataset.confirmed === '1') { delete el.dataset.confirmed; return; }
            e.preventDefault();
            confirmDialog(el.dataset.confirm || 'Yakin?', () => {
                el.dataset.confirmed = '1';
                el.click();
            });
        });
    });

    // Row-level delete: use shared form outside bulk-form to avoid _method=DELETE leak
    document.querySelectorAll('.x-delete').forEach(btn => {
        btn.addEventListener('click', function () {
            const url = this.dataset.url;
            const msg = this.dataset.confirm || 'Hapus data ini?';
            confirmDialog(msg, () => {
                const form = document.getElementById('x-delete-form');
                form.action = url;
                form.submit();
            }, 'Ya, Hapus');
        });
    });
});

// Live clock di navbar — mengikuti waktu SERVER (timezone server), tahan terhadap
// clock browser yang miss / di-set salah. Tanggal otomatis update saat lewat tengah malam.
(function () {
    const wrap     = document.getElementById('navbar-datetime');
    const clockEl  = document.getElementById('navbar-live-clock');
    const dateEl   = document.getElementById('navbar-live-date');
    if (!wrap || !clockEl) return;

    const serverMs    = parseInt(wrap.dataset.serverEpochMs || '0', 10);
    const tz          = wrap.dataset.serverTz || 'Asia/Jakarta';
    const clientStart = Date.now();

    // en-GB → "HH:MM:SS" dengan colon (sama format dengan Carbon H:i:s)
    let timeFmt, dateFmt;
    try {
        timeFmt = new Intl.DateTimeFormat('en-GB', { hour:'2-digit', minute:'2-digit', second:'2-digit', hour12:false, timeZone: tz });
        dateFmt = new Intl.DateTimeFormat('id-ID', { weekday:'long', day:'numeric', month:'long', year:'numeric', timeZone: tz });
    } catch (e) {
        // Fallback kalau tz tidak dikenal browser → pakai tz lokal browser
        timeFmt = new Intl.DateTimeFormat('en-GB', { hour:'2-digit', minute:'2-digit', second:'2-digit', hour12:false });
        dateFmt = new Intl.DateTimeFormat('id-ID', { weekday:'long', day:'numeric', month:'long', year:'numeric' });
    }

    let lastDate = '';
    function tick() {
        const t = serverMs + (Date.now() - clientStart);
        const d = new Date(t);
        clockEl.textContent = timeFmt.format(d);
        if (dateEl) {
            const ds = dateFmt.format(d);
            if (ds !== lastDate) { dateEl.textContent = ds; lastDate = ds; }
        }
    }
    tick();
    setInterval(tick, 1000);
})();

// ── Sembunyikan / tampilkan nominal (privasi saldo & rupiah) ──
// Toggle class .nominal-hidden di <html>; elemen .nominal diburamkan via CSS.
function syncNominalIcon() {
    const on = document.documentElement.classList.contains('nominal-hidden');
    const ic = document.getElementById('nominal-toggle-icon');
    const btn = document.getElementById('nominal-toggle');
    if (ic) ic.className = (on ? 'fas fa-eye-slash' : 'fas fa-eye') + ' text-base';
    if (btn) btn.classList.toggle('text-indigo-600', on);
}
function toggleNominal() {
    const on = document.documentElement.classList.toggle('nominal-hidden');
    try { localStorage.setItem('hideNominal', on ? '1' : '0'); } catch (e) {}
    syncNominalIcon();
}
document.addEventListener('DOMContentLoaded', syncNominalIcon);
</script>
@stack('scripts')

{{-- Staff Notification System --}}
<script>
(function () {
    const NOTIF_API      = '{{ route('staff.notif-api') }}';
    const NOTIF_READ     = '{{ url('staff-notif-read') }}';
    const NOTIF_READ_ALL = '{{ route('staff.notif-read-all') }}';
    const WITHDRAWAL_URL = '{{ route('kemitraan.pencairan') }}';
    const CSRF           = document.querySelector('meta[name="csrf-token"]')?.content ?? '';
    const SHOWN_KEY      = 'shown_withdrawal_notif_ids_v1';
    const POLL_INTERVAL  = 30000; // 30 detik

    let prevUnread    = null;
    let audioCtx      = null;
    let shownPopupIds = (() => { try { return new Set(JSON.parse(localStorage.getItem(SHOWN_KEY) || '[]')); } catch { return new Set(); } })();

    // URL MP3 kustom dari setting (kosong = pakai synth beep default)
    const NOTIF_SOUND_URL = @json(setting('notif_sound') ? storage_url(setting('notif_sound')) : null);
    const NOTIF_ICON      = @json(storage_url(brand_favicon_path()));
    let notifAudio        = null;
    if (NOTIF_SOUND_URL) {
        notifAudio = new Audio(NOTIF_SOUND_URL);
        notifAudio.preload = 'auto';
        notifAudio.volume = 0.7;
    }

    // ── Suara Notifikasi ─────────────────────────────────────────────────────
    function playNotifSound(freq = 780, dur = 0.45) {
        // Pakai MP3 kustom kalau di-upload di pengaturan
        if (notifAudio) {
            try {
                notifAudio.currentTime = 0;
                notifAudio.play().catch(function() {});
                return;
            } catch (e) {}
        }
        // Fallback: synth beep dengan Web Audio API
        try {
            if (!audioCtx) audioCtx = new (window.AudioContext || window.webkitAudioContext)();
            const osc  = audioCtx.createOscillator();
            const gain = audioCtx.createGain();
            osc.connect(gain);
            gain.connect(audioCtx.destination);
            osc.type            = 'sine';
            osc.frequency.value = freq;
            gain.gain.setValueAtTime(0.25, audioCtx.currentTime);
            gain.gain.exponentialRampToValueAtTime(0.001, audioCtx.currentTime + dur);
            osc.start(audioCtx.currentTime);
            osc.stop(audioCtx.currentTime + dur);
        } catch (e) {}
    }
    // Expose ke window agar bisa dipanggil dari pages lain (mis. test sound di settings)
    window.playNotifSound = playNotifSound;

    // ── Browser Notification (Web Notification API) ────────────────────────
    function sendBrowserNotif(item) {
        if (!('Notification' in window) || Notification.permission !== 'granted') return;
        if (document.visibilityState === 'visible' && document.hasFocus()) return; // jangan ganggu kalau user aktif di tab
        try {
            const n = new Notification(item.title || 'Notifikasi Baru', {
                body: item.body || '',
                icon: NOTIF_ICON,
                tag:  'staff-notif-' + item.id,
                silent: true, // suara sudah dimainkan dari halaman
            });
            if (item.url) {
                n.onclick = function() { window.focus(); window.location.href = item.url; n.close(); };
            }
            setTimeout(() => n.close(), 8000);
        } catch (e) {}
    }

    // Minta izin notifikasi browser saat pertama kali user interact
    function maybeRequestNotifPermission() {
        if (!('Notification' in window)) return;
        if (Notification.permission !== 'default') return;
        // Hanya tanya sekali per session, di interaction pertama supaya tidak diblokir auto
        const askedKey = 'notif_perm_asked_v1';
        if (sessionStorage.getItem(askedKey)) return;
        const ask = function() {
            sessionStorage.setItem(askedKey, '1');
            Notification.requestPermission().catch(function() {});
            document.removeEventListener('click', ask);
            document.removeEventListener('keydown', ask);
        };
        document.addEventListener('click', ask, { once: true });
        document.addEventListener('keydown', ask, { once: true });
    }
    maybeRequestNotifPermission();

    function playWithdrawalSound() {
        // Dua nada berurutan untuk membedakan dari notif biasa
        playNotifSound(880, 0.25);
        setTimeout(() => playNotifSound(1100, 0.35), 280);
    }

    // ── Helpers ───────────────────────────────────────────────────────────────
    function relativeTime(isoStr) {
        const diff = Math.floor((Date.now() - new Date(isoStr)) / 1000);
        if (diff < 60)    return 'Baru saja';
        if (diff < 3600)  return Math.floor(diff / 60) + ' mnt lalu';
        if (diff < 86400) return Math.floor(diff / 3600) + ' jam lalu';
        return Math.floor(diff / 86400) + ' hari lalu';
    }

    function typeIcon(type) {
        const map = {
            ticket_created:      '<i class="fas fa-ticket-alt text-xs text-purple-500"></i>',
            progress_added:      '<i class="fas fa-comment-dots text-xs text-orange-500"></i>',
            ticket_updated:      '<i class="fas fa-sync-alt text-xs text-blue-500"></i>',
            withdrawal_request:  '<i class="fas fa-money-bill-transfer text-xs text-emerald-500"></i>',
            withdrawal_cancelled:'<i class="fas fa-ban text-xs text-red-500"></i>',
            customer_update:     '<i class="fas fa-user-pen text-xs text-sky-500"></i>',
            change_request:      '<i class="fas fa-pen-to-square text-xs text-violet-500"></i>',
            paket_request:       '<i class="fas fa-box text-xs text-blue-500"></i>',
            new_ticket:          '<i class="fas fa-ticket text-xs text-rose-500"></i>',
            infra_request:       '<i class="fas fa-code-branch text-xs text-amber-500"></i>',
            item_request:        '<i class="fas fa-boxes-stacked text-xs text-indigo-500"></i>',
        };
        return `<div class="w-7 h-7 bg-gray-100 dark:bg-gray-700 rounded-full flex items-center justify-center shrink-0">${map[type] ?? '<i class="fas fa-bell text-xs text-gray-400"></i>'}</div>`;
    }

    // ── Toast Pop-up pojok kanan bawah ─────────────────────────────────────────
    // Container dibuat sekali, di-append ke body. Setiap notif baru = 1 toast.
    function ensureToastContainer() {
        let c = document.getElementById('staff-notif-toast-container');
        if (c) return c;
        c = document.createElement('div');
        c.id = 'staff-notif-toast-container';
        c.style.cssText = 'position:fixed;bottom:20px;right:20px;z-index:9998;display:flex;flex-direction:column;gap:10px;max-width:380px;pointer-events:none;';
        document.body.appendChild(c);
        return c;
    }
    function showNotifToast(item) {
        const c = ensureToastContainer();
        const url   = item.url || '#';
        const t     = document.createElement('div');
        t.style.cssText = 'background:#fff;border:1px solid #e5e7eb;border-radius:14px;box-shadow:0 10px 30px rgba(0,0,0,.12);padding:14px;display:flex;gap:10px;align-items:flex-start;cursor:pointer;pointer-events:auto;transform:translateX(120%);transition:transform .35s ease, opacity .25s ease;';
        const iconHtml = typeIcon(item.type || '');
        t.innerHTML = `
            ${iconHtml}
            <div style="flex:1;min-width:0">
                <p style="font-size:13px;font-weight:600;color:#111827;margin:0 0 2px 0;line-height:1.3">${item.title}</p>
                <p style="font-size:12px;color:#6b7280;margin:0;line-height:1.4;word-break:break-word">${item.body}</p>
                <p style="font-size:10px;color:#9ca3af;margin:4px 0 0 0;"><i class="fas fa-clock mr-1"></i>baru saja · klik untuk lihat</p>
            </div>
            <button style="background:transparent;border:none;color:#9ca3af;cursor:pointer;font-size:14px;padding:0;line-height:1" title="Tutup">&times;</button>
        `;
        // Click body → buka URL & mark read
        t.addEventListener('click', function(e) {
            if (e.target.tagName === 'BUTTON') { e.stopPropagation(); dismissToast(t); return; }
            if (item.id) {
                fetch(`{{ url('notifications/read') }}/${item.id}`, { method: 'POST', headers: { 'X-CSRF-TOKEN': CSRF } }).catch(() => {});
            }
            window.location.href = url;
        });
        c.appendChild(t);
        // Animate in
        requestAnimationFrame(() => { t.style.transform = 'translateX(0)'; });
        // Auto-dismiss after 8s
        setTimeout(() => dismissToast(t), 8000);
    }
    function dismissToast(t) {
        if (!t || !t.parentNode) return;
        t.style.opacity = '0';
        t.style.transform = 'translateX(120%)';
        setTimeout(() => { try { t.remove(); } catch {} }, 400);
    }

    // ── Popup Pencairan Dana ───────────────────────────────────────────────────
    function maybeShowWithdrawalPopup(items) {
        const pending = items.filter(i => i.type === 'withdrawal_request' && !i.read_at);
        let shown = false;
        pending.forEach(item => {
            if (shownPopupIds.has(item.id)) return;
            shownPopupIds.add(item.id);
            try { localStorage.setItem(SHOWN_KEY, JSON.stringify([...shownPopupIds])); } catch {}
            showWithdrawalPopup(item);
            shown = true;
        });
        if (shown) playWithdrawalSound();
    }

    function showWithdrawalPopup(item) {
        const existing = document.getElementById('withdrawal-popup-' + item.id);
        if (existing) return;

        const popup = document.createElement('div');
        popup.id = 'withdrawal-popup-' + item.id;
        // Pakai Tailwind class supaya otomatis menyesuaikan dark/light mode lewat dark: variant
        popup.className = 'fixed bottom-6 right-6 z-[99999] max-w-sm w-[calc(100vw-48px)] ' +
            'bg-white dark:bg-gray-800 border border-emerald-100 dark:border-emerald-900/50 rounded-2xl overflow-hidden ' +
            'shadow-2xl dark:shadow-emerald-900/30';
        popup.style.cssText = 'transform:translateY(20px);opacity:0;transition:transform .3s ease,opacity .3s ease';

        popup.innerHTML = `
            <div class="bg-gradient-to-br from-emerald-600 to-emerald-500 dark:from-emerald-700 dark:to-emerald-600 px-4 py-3 flex items-center gap-2.5">
                <div class="w-9 h-9 rounded-xl bg-white/20 flex items-center justify-center shrink-0">
                    <i class="fas fa-money-bill-transfer text-white text-sm"></i>
                </div>
                <div class="flex-1 min-w-0">
                    <p class="text-sm font-semibold text-white truncate">${item.title}</p>
                    <p class="text-[11px] text-emerald-100">Permintaan pencairan baru masuk</p>
                </div>
                <button onclick="document.getElementById('withdrawal-popup-${item.id}').remove()"
                        class="w-6 h-6 flex items-center justify-center text-white/80 hover:text-white shrink-0">
                    <i class="fas fa-times text-sm"></i>
                </button>
            </div>
            <div class="px-4 py-3.5">
                <p class="text-sm text-gray-700 dark:text-gray-300 mb-3">${item.body}</p>
                <div class="flex gap-2">
                    <a href="${WITHDRAWAL_URL}"
                       class="flex-1 inline-flex items-center justify-center gap-1.5 px-3 py-2 bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold rounded-xl">
                        <i class="fas fa-eye"></i> Lihat Pencairan
                    </a>
                    <button onclick="document.getElementById('withdrawal-popup-${item.id}').remove()"
                            class="px-3 py-2 bg-gray-100 hover:bg-gray-200 dark:bg-gray-700 dark:hover:bg-gray-600 text-gray-600 dark:text-gray-300 text-xs rounded-xl border-none cursor-pointer">
                        Nanti
                    </button>
                </div>
            </div>`;

        document.body.appendChild(popup);
        requestAnimationFrame(() => {
            popup.style.transform = 'translateY(0)';
            popup.style.opacity   = '1';
        });

        // Auto-dismiss setelah 15 detik
        setTimeout(() => {
            popup.style.transform = 'translateY(20px)';
            popup.style.opacity   = '0';
            setTimeout(() => popup.remove(), 350);
        }, 15000);
    }

    // ── 5-min reminder map: id → { firstSeen, lastBeep } ──
    const REMINDER_MS = 5 * 60 * 1000;
    const SEEN_KEY    = 'admin_notif_seen_v1';
    function getSeenMap() { try { return JSON.parse(localStorage.getItem(SEEN_KEY) || '{}'); } catch { return {}; } }
    function saveSeenMap(m) { try { localStorage.setItem(SEEN_KEY, JSON.stringify(m)); } catch {} }

    // ── Fetch & Render ────────────────────────────────────────────────────────
    async function fetchStaffNotif() {
        try {
            const res  = await fetch(NOTIF_API, { credentials: 'same-origin' });
            const data = await res.json();

            // Badge
            const badge = document.getElementById('staff-notif-badge');
            if (data.unread > 0) {
                badge.textContent = data.unread > 99 ? '99+' : data.unread;
                badge.classList.remove('hidden');
            } else {
                badge.classList.add('hidden');
            }

            // ── Reminder 5 menit untuk notif yang masih unread ──
            const unreadItemsAll = (data.items || []).filter(i => !i.read_at);
            const seenMap = getSeenMap();
            const now = Date.now();
            const stillIds = unreadItemsAll.map(i => String(i.id));
            Object.keys(seenMap).forEach(id => { if (!stillIds.includes(id)) delete seenMap[id]; });
            unreadItemsAll.forEach(item => {
                const id = String(item.id);
                const firstSeen = seenMap[id]?.firstSeen || now;
                const lastBeep  = seenMap[id]?.lastBeep || firstSeen;
                if (!seenMap[id]) seenMap[id] = { firstSeen, lastBeep };
                if (now - lastBeep >= REMINDER_MS) {
                    playNotifSound();
                    seenMap[id].lastBeep = now;
                    sendBrowserNotif(item);
                }
            });
            saveSeenMap(seenMap);

            // Suara + browser notif + toast in-app saat ada notif baru
            if (prevUnread !== null && data.unread > prevUnread) {
                playNotifSound();
                const newItems = (data.items || []).filter(i => !i.read_at).slice(0, data.unread - prevUnread);
                newItems.forEach(sendBrowserNotif);
                newItems.forEach(showNotifToast);   // ← pop-up toast pojok kanan bawah
            }
            prevUnread = data.unread;

            // Popup pencairan
            if (data.items) maybeShowWithdrawalPopup(data.items);

            // Render list — hanya tampilkan notif yang BELUM dibaca.
            // Setelah dibaca/dibuka, notif otomatis hilang dari daftar.
            const list = document.getElementById('staff-notif-list');
            const unreadItems = (data.items || []).filter(i => !i.read_at);
            if (unreadItems.length === 0) {
                list.innerHTML = '<div class="px-4 py-6 text-center text-sm text-gray-400"><i class="fas fa-bell-slash text-2xl mb-2 block opacity-30"></i>Tidak ada notifikasi baru</div>';
                return;
            }

            list.innerHTML = unreadItems.map(item => {
                const url = item.url || '#';
                return `<a href="${url}" data-notif-id="${item.id}" onclick="staffNotifRead(${item.id}, event)"
                           class="bg-blue-50 flex items-start gap-3 px-4 py-3 hover:bg-blue-100 transition-colors cursor-pointer">
                    ${typeIcon(item.type)}
                    <div class="flex-1 min-w-0">
                        <p class="text-xs font-semibold text-gray-800 truncate">${item.title}</p>
                        <p class="text-xs text-gray-500 line-clamp-2">${item.body}</p>
                        <p class="text-[10px] text-gray-400 mt-0.5">${relativeTime(item.created_at)}</p>
                    </div>
                    <span class="w-2 h-2 bg-blue-500 rounded-full shrink-0 mt-1.5"></span>
                </a>`;
            }).join('');
        } catch (e) {}
    }

    window.staffNotifRead = async function(id, e) {
        e.preventDefault();
        // Ambil URL DULU sebelum async fetch — kalau ditunda, refresh list akan
        // menghapus elemen dari DOM (karena notif sudah ter-read) → URL hilang.
        const a    = e.currentTarget || e.target.closest('a');
        const href = a ? a.getAttribute('href') : '#';

        // Bersihkan dari reminder map agar tidak nge-beep lagi
        const m = getSeenMap(); delete m[String(id)]; saveSeenMap(m);

        // Tandai ter-baca SEBELUM navigasi supaya backend pasti update read_at.
        // sendBeacon paling reliable saat halaman pindah; fallback ke fetch+await.
        let marked = false;
        try {
            if (navigator.sendBeacon) {
                const fd = new FormData();
                fd.append('_token', CSRF);
                marked = navigator.sendBeacon(`${NOTIF_READ}/${id}`, fd);
            }
        } catch (e) {}
        if (!marked) {
            try {
                await fetch(`${NOTIF_READ}/${id}`, {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': CSRF },
                    keepalive: true,
                });
            } catch (e) {}
        }

        // Update juga state lokal dropdown: hapus item dari DOM secara langsung
        // (pencegahan kalau backend lambat) supaya saat dropdown dibuka lagi tidak tampil.
        const el = document.querySelector(`[data-notif-id="${id}"]`);
        if (el) el.remove();

        // Decrement badge count + tampilkan empty state kalau jadi 0
        const badge = document.getElementById('staff-notif-badge');
        if (badge && !badge.classList.contains('hidden')) {
            const cur  = parseInt(badge.textContent, 10) || 0;
            const next = Math.max(0, cur - 1);
            if (next === 0) {
                badge.classList.add('hidden');
                const list = document.getElementById('staff-notif-list');
                if (list && list.children.length === 0) {
                    list.innerHTML = '<div class="px-4 py-6 text-center text-sm text-gray-400"><i class="fas fa-bell-slash text-2xl mb-2 block opacity-30"></i>Tidak ada notifikasi baru</div>';
                }
            } else {
                badge.textContent = next > 99 ? '99+' : String(next);
            }
        }

        // Navigasi ke URL detail (kalau ada).
        if (href && href !== '#') {
            window.location.href = href;
        } else {
            await fetchStaffNotif();
        }
    };

    window.staffNotifReadAll = async function() {
        await fetch(NOTIF_READ_ALL, {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': CSRF }
        });
        localStorage.removeItem(SEEN_KEY);
        await fetchStaffNotif();
    };

    window.toggleStaffNotif = function() {
        const dd  = document.getElementById('staff-notif-dropdown');
        const btn = document.querySelector('#staff-notif-wrapper button');
        if (!dd.classList.contains('hidden')) { dd.classList.add('hidden'); return; }
        const rect = btn.getBoundingClientRect();
        const w    = Math.min(360, window.innerWidth - 24);
        dd.style.top   = (rect.bottom + 8) + 'px';
        dd.style.left  = Math.max(12, rect.right - w) + 'px';
        dd.style.width = w + 'px';
        dd.classList.remove('hidden');
        fetchStaffNotif();
    };

    document.addEventListener('click', function(e) {
        const wrapper = document.getElementById('staff-notif-wrapper');
        if (wrapper && !wrapper.contains(e.target)) {
            document.getElementById('staff-notif-dropdown')?.classList.add('hidden');
        }
    });

    // Fetch awal + auto-poll setiap 30 detik
    fetchStaffNotif();
    setInterval(fetchStaffNotif, POLL_INTERVAL);
})();
</script>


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
        document.querySelectorAll('.cm-mode-btn').forEach(function (el) {
            var active = el.dataset.mode === pref;
            el.classList.toggle('border-blue-500', active);
            el.classList.toggle('bg-blue-50', active);
            el.classList.toggle('border-gray-200', !active);
        });
    }
    window.setColorMode = function (pref) {
        try { localStorage.setItem('colorMode', pref); } catch (e) {}
        applyMode(pref);
    };
    // Initial sync of checkmarks (head script already applied the class)
    applyMode(localStorage.getItem('colorMode') || 'system');
    // React to system changes when user picked "system"
    var mq = window.matchMedia('(prefers-color-scheme: dark)');
    if (mq.addEventListener) {
        mq.addEventListener('change', function () {
            if ((localStorage.getItem('colorMode') || 'system') === 'system') applyMode('system');
        });
    }
})();
</script>
<script>
(function() {
    let lastIsolir = null, lastOverdue = null;
    let toast = null;
    // Toast NON-INTRUSIF: beri tahu data billing berubah + tombol muat ulang MANUAL.
    // Sengaja TIDAK auto-reload agar halaman tidak me-refresh sendiri terus-menerus.
    function showReloadToast() {
        if (toast) return; // jangan tumpuk
        toast = document.createElement('div');
        toast.className = 'fixed top-4 right-4 z-[9999] px-4 py-2.5 bg-white border border-gray-200 text-gray-700 text-sm rounded-xl shadow-lg flex items-center gap-3';
        toast.innerHTML =
            '<span class="flex items-center gap-2"><i class="fas fa-sync-alt text-blue-500 text-xs"></i> Data billing diperbarui</span>' +
            '<button type="button" class="px-2.5 py-1 bg-blue-600 text-white text-xs font-medium rounded-lg hover:bg-blue-700">Muat ulang</button>' +
            '<button type="button" class="text-gray-400 hover:text-gray-600" aria-label="Tutup"><i class="fas fa-times text-xs"></i></button>';
        const [reloadBtn, closeBtn] = toast.querySelectorAll('button');
        reloadBtn.addEventListener('click', () => location.reload());
        closeBtn.addEventListener('click', () => { toast && toast.remove(); toast = null; });
        document.body.appendChild(toast);
    }
    function poll() {
        const csrf = document.querySelector('meta[name="csrf-token"]')?.content;
        const headers = { 'Accept': 'application/json' };
        if (csrf) headers['X-CSRF-TOKEN'] = csrf;
        fetch('{{ route('api.billing-sync') }}', { headers })
            .then(r => r.ok ? r.json() : Promise.reject(r.status))
            .then(data => {
                if (lastIsolir !== null && (data.isolir_count !== lastIsolir || data.overdue_count !== lastOverdue)) {
                    showReloadToast();
                }
                lastIsolir = data.isolir_count;
                lastOverdue = data.overdue_count;
            })
            .catch(() => {});
    }
    setTimeout(() => { poll(); setInterval(poll, 30000); }, 5000);
})();
</script>

@include('partials.photo-modal')
{{-- Peta Jaringan: tanpa tombol AI mengambang (menutupi kontrol peta). --}}
@unless(request()->routeIs('network-map.*'))
@include('partials.ai-assistant-widget')
@endunless
@include('partials.search-enter-submit')
@include('partials.form-autosave')
@include('partials.install-request-notif')
@include('partials.geo-gate')
@include('partials.lock-screen')
@include('partials.nominal-censor')
</body>
</html>
