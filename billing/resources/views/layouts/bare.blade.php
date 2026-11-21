<!DOCTYPE html>
<html lang="id" class="h-full">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    {{-- Apply dark/light mode before paint to prevent FOUC (samakan dg layouts.app) --}}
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
    <title>{{ $title ?? config('app.name') }}</title>
    @php $favicon = brand_favicon_path(); @endphp
    @if($favicon)
        @php $faviconUrl = storage_url($favicon); @endphp
        <link rel="icon" href="{{ $faviconUrl }}">
        <link rel="shortcut icon" href="{{ $faviconUrl }}">
    @else
        <link rel="icon" href="{{ asset('favicon.ico') }}">
    @endif
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="h-full bg-gray-50 dark:bg-gray-900 text-gray-900 dark:text-gray-100">
    <div class="h-screen flex flex-col">
        @yield('content')
    </div>
    @stack('scripts')
@include('partials.nominal-censor')
</body>
</html>
