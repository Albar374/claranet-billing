<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="@yield('robots', 'index,follow')">
    <title>@yield('title', 'Daftar Online') — {{ setting('company_name', 'ISP Billing') }}</title>
    @php $favicon = brand_favicon_path(); @endphp
    @if($favicon)
    <link rel="icon" href="{{ storage_url($favicon) }}">
    <link rel="apple-touch-icon" href="{{ storage_url($favicon) }}">
    @else
    <link rel="icon" href="{{ asset('favicon.ico') }}">
    @endif
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Public+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    @stack('head')
    <style>
        :root { --brand:var(--pt-brand); --brand-dark:var(--pt-brand-dark); --brand-light:var(--pt-brand-light); }
        *, body { font-family:'Public Sans', sans-serif; }
        body { background:var(--pt-page); color:#475569; }
        .hero-grad { background:linear-gradient(135deg,var(--pt-deep) 0%,var(--pt-mid) 40%,var(--pt-brand) 100%); }
        .su-input { width:100%; padding:.65rem .9rem; border:1px solid #e2e8f0; border-radius:.75rem; font-size:.9rem; background:#fff; transition:border-color .15s, box-shadow .15s; }
        .su-input:focus { outline:none; border-color:var(--brand); box-shadow:0 0 0 3px rgba(var(--pt-brand-rgb),.15); }
        .su-label { display:block; font-size:.78rem; font-weight:600; color:#475569; margin-bottom:.35rem; }
        .su-btn { display:inline-flex; align-items:center; justify-content:center; gap:.5rem; font-weight:600; padding:.75rem 1.25rem; border-radius:.75rem; font-size:.9rem; transition:all .15s; cursor:pointer; border:1px solid transparent; }
        .su-btn-primary { background:var(--brand); color:#fff; }
        .su-btn-primary:hover { background:var(--brand-dark); }
        .su-btn-primary:disabled { opacity:.5; cursor:not-allowed; }
        .su-btn-ghost { background:#f1f5f9; color:#475569; }
        /* kelas utilitas `hidden` harus menang atas display .su-btn & kartu kustom */
        .hidden { display:none !important; }
        .su-btn-ghost:hover { background:#e2e8f0; }
        [x-cloak] { display:none !important; }
    </style>
    @include('portal._theme')
</head>
<body class="antialiased min-h-screen">
@php
    $company = setting('company_name', 'ISP Billing');
    $logo    = brand_logo_path();
    $phone   = setting('company_phone', '');
@endphp

<header class="hero-grad">
    <div class="max-w-2xl mx-auto px-4 py-4 flex items-center justify-between gap-3">
        <a href="{{ route('landing') }}" class="flex items-center gap-2.5 min-w-0">
            @if($logo)
            <img src="{{ storage_url($logo) }}" alt="{{ $company }}" class="h-9 w-9 object-contain rounded-xl bg-white p-0.5 shrink-0">
            @else
            <span class="h-9 w-9 rounded-xl flex items-center justify-center bg-white/20 shrink-0"><i class="fas fa-wifi text-white text-sm"></i></span>
            @endif
            <span class="text-base font-bold text-white truncate">{{ $company }}</span>
        </a>
        <a href="{{ route('signup.lookup') }}" class="text-xs font-semibold text-white/90 hover:text-white bg-white/15 hover:bg-white/25 rounded-lg px-3 py-2 whitespace-nowrap">
            <i class="fas fa-magnifying-glass mr-1"></i> Cek Status
        </a>
    </div>
    <div class="max-w-2xl mx-auto px-4 pb-8 pt-2">
        <h1 class="text-2xl sm:text-3xl font-extrabold text-white leading-tight">@yield('heading', 'Daftar Online')</h1>
        <p class="text-sm text-white/75 mt-1">@yield('subheading')</p>
    </div>
</header>

<main class="max-w-2xl mx-auto px-3 sm:px-4 -mt-4 pb-10">
    @yield('content')

    <div class="text-center text-xs text-gray-400 mt-8 space-y-2">
        @if($phone)
        <p>
            Butuh bantuan?
            <a href="https://wa.me/{{ preg_replace('/^0/', '62', preg_replace('/\D/', '', $phone)) }}" target="_blank" rel="noopener" class="font-semibold text-green-600 hover:underline">
                <i class="fab fa-whatsapp"></i> Hubungi kami
            </a>
        </p>
        @endif
        <p>&copy; {{ date('Y') }} {{ $company }} · <a href="{{ route('landing') }}" class="hover:underline">Beranda</a></p>
    </div>
</main>

@stack('scripts')
</body>
</html>
