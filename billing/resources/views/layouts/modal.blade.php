<!DOCTYPE html>
<html lang="id" class="h-full">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Modal')</title>

    {{-- Theme detection (sama dengan parent) — apply dark class ke <html> sebelum render --}}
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

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    {{-- Alpine.js (sama dgn layout utama) supaya komponen x-data/modal berfungsi
         di halaman minimal/full-size (mis. Monitoring ONU ?clean=1). --}}
    <script>
    document.addEventListener('alpine:init', () => {
        Alpine.store('display', {
            appMode: localStorage.getItem('appMode') || 'simple',
            toggleMode() {
                this.appMode = this.appMode === 'advance' ? 'simple' : 'advance';
                localStorage.setItem('appMode', this.appMode);
            },
        });
    });
    </script>
    <script src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js" defer></script>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" rel="stylesheet">

    {{-- Sertakan tema admin (nextadmin/tailwind) + dark-mode supaya iframe ikut tema parent --}}
    @php $adminTheme = setting('admin_theme', 'tailwind'); @endphp
    @php $themeCssVersion = file_exists(public_path('css/dark-mode.css')) ? filemtime(public_path('css/dark-mode.css')) : time(); @endphp
    @if ($adminTheme === 'nextadmin')
        <link rel="stylesheet" href="{{ asset('css/nextadmin-theme.css') }}?v={{ $themeCssVersion }}">
    @endif
    <link rel="stylesheet" href="{{ asset('css/dark-mode.css') }}?v={{ $themeCssVersion }}">

    @stack('styles')
</head>
<body class="bg-gray-50 dark:bg-gray-900 text-gray-800 dark:text-gray-200 antialiased" data-theme="{{ $adminTheme }}">
    {{-- Flash messages (kalau ada) --}}
    @if(session('success'))
    <div class="bg-green-50 dark:bg-green-900/30 border-b border-green-200 dark:border-green-800 text-green-800 dark:text-green-300 px-4 py-2.5 text-sm flex items-center gap-2">
        <i class="fas fa-check-circle text-green-500"></i>
        {{ session('success') }}
    </div>
    @endif
    @if(session('error'))
    <div class="bg-red-50 dark:bg-red-900/30 border-b border-red-200 dark:border-red-800 text-red-800 dark:text-red-300 px-4 py-2.5 text-sm flex items-center gap-2">
        <i class="fas fa-circle-exclamation text-red-500"></i>
        {{ session('error') }}
    </div>
    @endif
    @if(session('info'))
    <div class="bg-blue-50 dark:bg-blue-900/30 border-b border-blue-200 dark:border-blue-800 text-blue-800 dark:text-blue-300 px-4 py-2.5 text-sm flex items-center gap-2">
        <i class="fas fa-info-circle text-blue-500"></i>
        {{ session('info') }}
    </div>
    @endif

    <div class="p-4">
        @yield('content')
    </div>

    @stack('scripts')
@include('partials.nominal-censor')
</body>
</html>
