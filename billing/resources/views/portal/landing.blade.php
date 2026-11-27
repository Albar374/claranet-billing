<!DOCTYPE html>
<html lang="id" x-data="{ navOpen: false }">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ setting('company_name', 'ISP Billing') }} — Layanan Internet Terpercaya</title>
    @php $favicon = brand_favicon_path(); @endphp
    @if($favicon)
    <link rel="icon" href="{{ storage_url($favicon) }}">
    <link rel="shortcut icon" href="{{ storage_url($favicon) }}">
    <link rel="apple-touch-icon" href="{{ storage_url($favicon) }}">
    @else
    <link rel="icon" href="{{ asset('favicon.ico') }}">
    @endif
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <script src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js" defer></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>[x-cloak]{display:none!important}</style>
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Public+Sans:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
    <style>
        @php
            // Tema warna landing page (Pengaturan Halaman → Tema Warna). Default ungu.
            $lpThemes = [
                'ungu' => ['brand'=>'#8b3dff','brand-dark'=>'#7c3aed','brand-light'=>'#f3eeff','deep'=>'#2e1065','mid'=>'#5b21b6',
                           'border'=>'#d9b8ff','accent'=>'#c4b5fd','tint'=>'#f8f5ff','badge-text'=>'#e9d5ff','light2'=>'#ede9fe',
                           'cta-end'=>'#c084fc','page-bg'=>'#f1f0f7','brand-rgb'=>'139,61,255','shadow-rgb'=>'100,60,200','on-yellow'=>'#1e1b4b'],
                'biru' => ['brand'=>'#2563eb','brand-dark'=>'#1d4ed8','brand-light'=>'#eff6ff','deep'=>'#0b1f4d','mid'=>'#1e40af',
                           'border'=>'#bfdbfe','accent'=>'#7dd3fc','tint'=>'#f0f7ff','badge-text'=>'#dbeafe','light2'=>'#dbeafe',
                           'cta-end'=>'#06b6d4','page-bg'=>'#eef3fb','brand-rgb'=>'37,99,235','shadow-rgb'=>'30,64,175','on-yellow'=>'#0b1f4d'],
            ];
            $lpTheme = $lpThemes[setting('lp_theme_color', 'ungu')] ?? $lpThemes['ungu'];
        @endphp
        :root {
            @foreach($lpTheme as $k => $v)
            --lp-{{ $k }}: {{ $v }};
            @endforeach
            --brand:       var(--lp-brand);
            --brand-dark:  var(--lp-brand-dark);
            --brand-light: var(--lp-brand-light);
            --brand-600:   var(--lp-brand-dark);
            --green:       #16A34A;
        }
        .lp-t600{color:var(--lp-brand-dark)} .lp-t700{color:var(--lp-mid)} .lp-t400{color:var(--lp-accent)} .lp-bg50{background:var(--lp-tint)} .lp-b200{border-color:var(--lp-border)}
        footer h4 { color:#fff; }
        *, body { font-family: 'Public Sans', sans-serif; }
        html { scroll-behavior: smooth; }
        body { color: #64748b; }
        h1,h2,h3,h4,h5,h6 { color: #0f172a; font-weight: 700; letter-spacing: -.025em; }

        /* ── Container ── */
        .lp { width:100%; padding-inline:1.25rem; margin-inline:auto; }
        @media(min-width:640px)  { .lp { padding-inline:2rem; } }
        @media(min-width:1024px) { .lp { padding-inline:4rem; } }
        @media(min-width:1280px) { .lp { padding-inline:5rem; max-width:1400px; } }

        /* ── Buttons ── */
        .btn { display:inline-flex; align-items:center; justify-content:center; font-weight:600; padding:.6rem 1.25rem; border-radius:.5rem; border:1px solid transparent; transition:all .15s ease; cursor:pointer; font-size:.9rem; gap:.5rem; }
        .btn-primary { background:var(--brand); color:#fff; }
        .btn-primary:hover { background:var(--brand-dark); }
        .btn-outline { background:transparent; color:#1e293b; border-color:#e2e8f0; }
        .btn-outline:hover { background:#f8fafc; }
        .btn-lg { padding:.8rem 1.75rem; font-size:1rem; border-radius:.625rem; }
        .btn-white { background:#fff; color:var(--brand); }
        .btn-white:hover { background:var(--lp-tint); }

        /* ── Badge ── */
        .badge-purple { display:inline-block; background:var(--brand-light); color:var(--brand); font-size:.72rem; font-weight:700; padding:.3rem .9rem; border-radius:9999px; letter-spacing:.06em; text-transform:uppercase; }

        /* ── Section heading ── */
        .sec-small { color:var(--brand); font-size:.8rem; font-weight:700; letter-spacing:.1em; text-transform:uppercase; }

        /* ── Feature icon ── */
        .fi { width:3rem; height:3rem; background:var(--brand-light); color:var(--brand); border:1px solid var(--lp-border); border-radius:.625rem; display:flex; align-items:center; justify-content:center; flex-shrink:0; }

        /* ── Package card ── */
        .pkg-card { transition:transform .2s,box-shadow .2s; box-shadow:0 2px 16px rgba(var(--lp-shadow-rgb),.07); }
        .pkg-card:hover { transform:translateY(-6px); box-shadow:0 20px 48px rgba(var(--lp-brand-rgb),.15); }

        /* ── Navbar scroll hide scrollbar ── */
        .scrollbar-none { -ms-overflow-style:none; scrollbar-width:none; }
        .scrollbar-none::-webkit-scrollbar { display:none; }

        /* ── Page layout ── */
        html, body { background:var(--lp-page-bg); }
        body { padding-left:.75rem; padding-right:.75rem; }
        @media(max-width:639px) { body { padding-left:.375rem; padding-right:.375rem; } }


        /* ── Fade animations ── */
        @keyframes fadeUp { from{opacity:0;transform:translateY(22px)} to{opacity:1;transform:translateY(0)} }
        .fu  { animation:fadeUp .6s ease both; }
        .fu1 { animation:fadeUp .6s .08s ease both; }
        .fu2 { animation:fadeUp .6s .18s ease both; }
        .fu3 { animation:fadeUp .6s .28s ease both; }

        /* ── Testimonial card ── */
        .testi-card { background:#fff; border-radius:1rem; border:1px solid #f1f5f9; padding:1.5rem; display:flex; flex-direction:column; gap:1rem; transition:box-shadow .2s; }
        .testi-card:hover { box-shadow:0 8px 32px rgba(var(--lp-brand-rgb),.1); }

        /* ── Client logo marquee ── */
        .marquee-wrap { overflow:hidden; position:relative; }
        .marquee-wrap::before,.marquee-wrap::after { content:''; position:absolute; top:0; bottom:0; width:80px; z-index:2; }
        .marquee-wrap::before { left:0; background:linear-gradient(to right,#fff,transparent); }
        .marquee-wrap::after  { right:0; background:linear-gradient(to left,#fff,transparent); }
        .marquee-track { display:flex; gap:3rem; width:max-content; animation:marquee 30s linear infinite; align-items:center; }
        .marquee-track:hover { animation-play-state:paused; }
        @keyframes marquee { from{transform:translateX(0)} to{transform:translateX(-50%)} }

        /* ── Gradient hero bg ── */
        .hero-grad { background:linear-gradient(135deg,var(--lp-deep) 0%,var(--lp-mid) 40%,var(--lp-brand) 100%); }

        /* ── CTA gradient ── */
        .cta-grad { background:linear-gradient(135deg,var(--lp-deep) 0%,var(--brand) 60%,var(--lp-cta-end) 100%); }

        /* ── Hero shape ── */
        .hero-shape { background:linear-gradient(135deg,rgba(255,255,255,.08) 0%,rgba(255,255,255,.02) 100%); border:1px solid rgba(255,255,255,.1); border-radius:1.5rem; backdrop-filter:blur(8px); }

        /* ── Scroll reveal ── */
        .reveal { opacity:0; transform:translateY(28px); transition:opacity .6s ease,transform .6s ease; }
        .reveal.in-view { opacity:1; transform:translateY(0); }
    </style>
</head>
<body class="bg-white antialiased">
@php
    $company = setting('company_name', 'ISP Billing');
    $logo    = brand_logo_path();
    $phone   = setting('company_phone', '');
    $email   = setting('company_email', '');
    $address = setting('company_address', '');
@endphp

{{-- ═══ NAVBAR ════════════════════════════════════════════════════════════════ --}}
<nav class="fixed z-50 shadow-md" style="top:.75rem;left:.75rem;right:.75rem;border-radius:1rem 1rem 0 0;background:linear-gradient(135deg,var(--lp-deep) 0%,var(--lp-mid) 40%,var(--lp-brand) 100%);">
    <div class="lp">
        <div class="flex items-center justify-between h-16">
            {{-- Logo --}}
            <a href="#" class="flex items-center gap-2.5 shrink-0">
                @if($logo)
                <img src="{{ storage_url($logo) }}" alt="{{ $company }}" class="h-9 w-9 object-contain rounded-xl bg-white p-0.5">
                @else
                <div class="h-9 w-9 rounded-xl flex items-center justify-center" style="background:var(--brand)">
                    <i class="fas fa-wifi text-white text-sm"></i>
                </div>
                @endif
                <span class="text-base font-bold tracking-tight" style="color:#fff">{{ $company }}</span>
            </a>

            {{-- Nav links — selalu tampil --}}
            <div class="flex items-center gap-0.5 text-sm overflow-x-auto scrollbar-none">
                @if($packages->isNotEmpty())
                <a href="#paket" class="px-2.5 py-2 font-semibold rounded-lg transition-colors whitespace-nowrap" style="color:rgba(255,255,255,.85)" onmouseover="this.style.color='#fff';this.style.background='rgba(255,255,255,.15)'" onmouseout="this.style.color='rgba(255,255,255,.85)';this.style.background=''">Paket</a>
                @endif
                <a href="#layanan" class="px-2.5 py-2 font-semibold rounded-lg transition-colors whitespace-nowrap" style="color:rgba(255,255,255,.85)" onmouseover="this.style.color='#fff';this.style.background='rgba(255,255,255,.15)'" onmouseout="this.style.color='rgba(255,255,255,.85)';this.style.background=''">Layanan</a>
                @if($testimonials->isNotEmpty())
                <a href="#testimonial" class="px-2.5 py-2 font-semibold rounded-lg transition-colors whitespace-nowrap" style="color:rgba(255,255,255,.85)" onmouseover="this.style.color='#fff';this.style.background='rgba(255,255,255,.15)'" onmouseout="this.style.color='rgba(255,255,255,.85)';this.style.background=''">Testimoni</a>
                @endif
                @if($blogs->isNotEmpty())
                <a href="#blog" class="px-2.5 py-2 font-semibold rounded-lg transition-colors whitespace-nowrap" style="color:rgba(255,255,255,.85)" onmouseover="this.style.color='#fff';this.style.background='rgba(255,255,255,.15)'" onmouseout="this.style.color='rgba(255,255,255,.85)';this.style.background=''">Blog</a>
                @endif
                <a href="#kontak" class="px-2.5 py-2 font-semibold rounded-lg transition-colors whitespace-nowrap" style="color:rgba(255,255,255,.85)" onmouseover="this.style.color='#fff';this.style.background='rgba(255,255,255,.15)'" onmouseout="this.style.color='rgba(255,255,255,.85)';this.style.background=''">Kontak</a>
            </div>

            {{-- Actions --}}
            <div class="flex items-center gap-2 shrink-0">
                @if($phone)
                <a href="https://wa.me/{{ preg_replace('/\D/','',$phone) }}" target="_blank"
                   class="hidden sm:inline-flex btn text-sm" style="background:rgba(255,255,255,.15);color:#fff;border-color:rgba(255,255,255,.3)">
                    <i class="fab fa-whatsapp"></i> <span class="hidden lg:inline">Hubungi Kami</span>
                </a>
                @endif
                <a href="{{ route('pelanggan.login') }}" class="btn text-sm font-semibold" style="background:#fff;color:var(--brand)">
                    <i class="fas fa-sign-in-alt text-xs"></i> <span class="hidden sm:inline">Portal Pelanggan</span><span class="sm:hidden">Masuk</span>
                </a>
            </div>
        </div>
    </div>
</nav>

<main class="pt-24">

{{-- ═══ HERO ════════════════════════════════════════════════════════════════════ --}}
<section class="hero-grad overflow-hidden" id="home" style="margin-top:-1.25rem;padding-top:8rem;padding-bottom:5rem;border-radius:1rem 1rem 0 0">
    <div class="lp">
        <div class="max-w-2xl mx-auto text-center">
            @if(setting('lp_hero_badge'))
            <span class="badge-purple mb-4" style="background:rgba(255,255,255,.15);color:var(--lp-badge-text)">{{ setting('lp_hero_badge') }}</span>
            @endif
            <h1 class="text-3xl sm:text-5xl font-extrabold mb-4 fu1 leading-tight" style="color:#fff;letter-spacing:-.02em">
                @php $heroTitle = setting('lp_hero_title'); @endphp
                @if($heroTitle)
                    {!! nl2br(e($heroTitle)) !!}
                @else
                    Internet Cepat &amp; Stabil<br><span style="color:var(--lp-accent)">untuk Rumah &amp; Bisnis</span>
                @endif
            </h1>
            <p class="text-base sm:text-lg mb-8 fu2 max-w-lg mx-auto leading-relaxed" style="color:rgba(255,255,255,.75)">
                {{ setting('lp_hero_subtitle') ?: 'Nikmati koneksi tanpa gangguan dengan teknologi fiber optik terkini. Terpercaya, terjangkau, dan siap mendukung aktivitas digital Anda.' }}
            </p>
            <div class="flex flex-wrap gap-3 justify-center fu3">
                @php $cta1Text = setting('lp_cta_text'); $cta1Url = setting('lp_cta_url'); @endphp
                @if($cta1Text)
                <a href="{{ $cta1Url ?: '#paket' }}" class="btn btn-white btn-lg">
                    <i class="fas fa-wifi lp-t600"></i> {{ $cta1Text }}
                </a>
                @elseif($packages->isNotEmpty())
                <a href="#paket" class="btn btn-white btn-lg">
                    <i class="fas fa-wifi lp-t600"></i> Lihat Paket
                </a>
                @endif
                @if(\Illuminate\Support\Facades\Route::has('signup.form') && \App\Services\Signup\SignupService::enabled())
                {{-- PENDAFTARAN ONLINE: halaman /daftar (wizard + cek area + lacak status) --}}
                <a href="{{ route('signup.form', request()->only('ref', 'promo')) }}" class="btn btn-lg" style="background:#facc15;color:var(--lp-on-yellow)">
                    <i class="fas fa-file-signature"></i> Daftar Online
                </a>
                @endif
                @php $cta2Text = setting('lp_cta2_text'); $cta2Url = setting('lp_cta2_url'); @endphp
                <a href="{{ $cta2Text ? ($cta2Url ?: route('pelanggan.login')) : route('pelanggan.login') }}" class="btn btn-lg" style="background:rgba(255,255,255,.12);color:#fff;border-color:rgba(255,255,255,.3)">
                    <i class="fas fa-sign-in-alt"></i> {{ $cta2Text ?: 'Portal Pelanggan' }}
                </a>
                @if(\App\Http\Controllers\StaffAppController::available())
                <a href="{{ route('staff-app.download') }}" class="btn btn-lg" style="background:rgba(255,255,255,.12);color:#fff;border-color:rgba(255,255,255,.3)">
                    <i class="fab fa-android"></i> Download {{ staff_app_name() }}
                </a>
                @endif
            </div>
        </div>
    </div>
</section>

{{-- ═══ STATS BAR ════════════════════════════════════════════════════════════════ --}}
<div class="bg-white border-b border-gray-100 reveal">
    <div class="lp py-5">
        <div class="flex flex-wrap justify-center gap-x-2 gap-y-3">
            @foreach([
                ['icon'=>'fas fa-users',        'value'=>'500+', 'label'=>'Pelanggan Aktif'],
                ['icon'=>'fas fa-bolt',          'value'=>'99.9%','label'=>'Uptime Jaringan'],
                ['icon'=>'fas fa-headset',       'value'=>'24/7', 'label'=>'Dukungan Teknis'],
                ['icon'=>'fas fa-map-marker-alt','value'=>'10+',  'label'=>'Area Layanan'],
            ] as $s)
            <div class="flex items-center gap-3 px-5 py-2 {{ !$loop->last ? 'border-r border-gray-200' : '' }}">
                <div class="fi shrink-0">
                    <i class="{{ $s['icon'] }} text-sm"></i>
                </div>
                <div>
                    <p class="text-xl font-extrabold text-gray-900 leading-none">{{ $s['value'] }}</p>
                    <p class="text-xs text-gray-400 mt-0.5 font-medium">{{ $s['label'] }}</p>
                </div>
            </div>
            @endforeach
        </div>
    </div>
</div>

{{-- ═══ CLIENT LOGOS ════════════════════════════════════════════════════════════ --}}
@if($clients->isNotEmpty())
<div class="bg-white py-12 reveal">
    <div class="lp">
        <p class="text-center sec-small mb-7">
            {{ setting('lp_clients_title', 'Dipercaya Oleh') }}
        </p>
        <div class="marquee-wrap">
            <div class="marquee-track">
                @foreach($clients as $c)
                <a href="{{ $c->url ?: '#' }}" target="{{ $c->url ? '_blank' : '_self' }}" title="{{ $c->name }}"
                   class="grayscale opacity-50 hover:grayscale-0 hover:opacity-100 transition-all shrink-0">
                    @if($c->logo)
                    <img src="{{ storage_url($c->logo) }}" alt="{{ $c->name }}" class="h-8 object-contain">
                    @else
                    <span class="text-sm font-semibold text-gray-400 whitespace-nowrap">{{ $c->name }}</span>
                    @endif
                </a>
                @endforeach
                {{-- duplicate for seamless loop --}}
                @foreach($clients as $c)
                <a href="{{ $c->url ?: '#' }}" target="{{ $c->url ? '_blank' : '_self' }}" title="{{ $c->name }}"
                   class="grayscale opacity-50 hover:grayscale-0 hover:opacity-100 transition-all shrink-0" aria-hidden="true">
                    @if($c->logo)
                    <img src="{{ storage_url($c->logo) }}" alt="{{ $c->name }}" class="h-8 object-contain">
                    @else
                    <span class="text-sm font-semibold text-gray-400 whitespace-nowrap">{{ $c->name }}</span>
                    @endif
                </a>
                @endforeach
            </div>
        </div>
    </div>
</div>
@endif

{{-- ═══ PAKET INTERNET ══════════════════════════════════════════════════════════ --}}
@if($packages->isNotEmpty())
<section class="py-20 bg-gray-50" id="paket">
    <div class="lp">
        <div class="text-center mb-12 reveal">
            <small class="sec-small">Paket Internet</small>
            <h2 class="mt-3 mb-3 text-3xl sm:text-4xl">Pilih Paket <span style="color:var(--brand)">Terbaik</span> Anda</h2>
            <p class="text-gray-500 max-w-md mx-auto">Harga terjangkau, kecepatan tinggi, dan koneksi stabil untuk semua kebutuhan Anda.</p>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-8 items-start">
            @foreach($packages as $pkg)
            @php
                $isPopular = $loop->index === 1 && $packages->count() >= 3;
            @endphp
            <div class="pkg-card reveal bg-white rounded-2xl border shadow-sm p-6 flex flex-col {{ $isPopular ? 'ring-2 relative' : '' }}"
                 style="{{ $isPopular ? 'ring-color:var(--brand); border-color:var(--brand);' : 'border-color:#f1f5f9' }}">
                @if($isPopular)
                <div class="absolute -top-3.5 left-1/2 -translate-x-1/2 whitespace-nowrap text-xs font-bold text-white px-4 py-1 rounded-full" style="background:var(--brand)">
                    Terpopuler
                </div>
                @endif
                <div class="flex items-start justify-between mb-5">
                    <div class="fi">
                        <i class="fas fa-wifi text-sm"></i>
                    </div>
                    @if($pkg->speed_limit)
                    <span class="text-xs font-bold px-3 py-1 rounded-full" style="background:var(--brand-light);color:var(--brand)">
                        {{ $pkg->speed_limit }}
                    </span>
                    @endif
                </div>
                <h3 class="text-lg font-bold text-gray-900 mb-1.5">{{ $pkg->name }}</h3>
                @if($pkg->description)
                <p class="text-gray-400 text-sm leading-relaxed mb-5 flex-1">{{ $pkg->description }}</p>
                @else
                <div class="flex-1 mb-5"></div>
                @endif
                <div class="mb-6 pb-5 border-b border-gray-100">
                    <p class="text-4xl font-extrabold text-gray-900 tracking-tight">
                        Rp {{ number_format($pkg->price, 0, ',', '.') }}
                    </p>
                    <p class="text-xs text-gray-400 mt-1">/ {{ $pkg->billing_cycle > 1 ? $pkg->billing_cycle.' bulan' : 'bulan' }}</p>
                </div>
                <ul class="space-y-2 mb-6 text-sm text-gray-600">
                    <li class="flex items-center gap-2">
                        <i class="fas fa-check-circle text-xs" style="color:var(--brand)"></i> Koneksi tanpa batas
                    </li>
                    @if($pkg->speed_limit)
                    <li class="flex items-center gap-2">
                        <i class="fas fa-check-circle text-xs" style="color:var(--brand)"></i> Kecepatan {{ $pkg->speed_limit }}
                    </li>
                    @endif
                    <li class="flex items-center gap-2">
                        <i class="fas fa-check-circle text-xs" style="color:var(--brand)"></i> Support 24/7
                    </li>
                </ul>
                <button onclick="openRequestForm({{ $pkg->id }}, '{{ e($pkg->name) }}')"
                        class="btn w-full justify-center {{ $isPopular ? 'btn-primary' : 'btn-outline' }}" style="{{ $isPopular ? '' : 'border-color:var(--brand);color:var(--brand)' }}">
                    Pilih Paket Ini <i class="fas fa-arrow-right text-xs ml-1"></i>
                </button>
            </div>
            @endforeach
        </div>
    </div>
</section>
@endif

{{-- ═══ FITUR / LAYANAN ═════════════════════════════════════════════════════════ --}}
<section class="py-20 bg-white" id="layanan">
    <div class="lp">
        <div class="grid lg:grid-cols-12">
            <div class="lg:col-span-8 lg:col-start-3 text-center mb-12 reveal">
                <small class="sec-small">Keunggulan</small>
                <h2 class="mt-3 mb-3 text-3xl sm:text-4xl">
                    @php $featTitle = setting('lp_features_title'); @endphp
                    @if($featTitle){{ $featTitle }}@else Mengapa Pilih <span style="color:var(--brand)">{{ $company }}</span>?@endif
                </h2>
                <p class="text-gray-500 text-lg">{{ setting('lp_features_subtitle') ?: 'Kami hadir dengan infrastruktur andal dan tim profesional untuk memastikan koneksi Anda selalu optimal.' }}</p>
            </div>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-10">
            @php
            $features = [
                ['icon'=>'fas fa-bolt',             'title'=>'Kecepatan Tinggi',   'desc'=>'Nikmati streaming 4K, gaming online, dan video call tanpa buffering dengan koneksi fiber optik kami.'],
                ['icon'=>'fas fa-shield-alt',        'title'=>'Jaringan Stabil',    'desc'=>'Infrastruktur andal dengan uptime 99.9%. Kami memastikan koneksi Anda selalu aktif kapan pun dibutuhkan.'],
                ['icon'=>'fas fa-headset',           'title'=>'Support 24/7',       'desc'=>'Tim teknisi berpengalaman siap membantu melalui WhatsApp, telepon, atau kunjungan langsung ke lokasi Anda.'],
                ['icon'=>'fas fa-mobile-alt',        'title'=>'Portal Pelanggan',   'desc'=>'Pantau tagihan, bayar online, dan buka tiket gangguan langsung dari smartphone Anda kapan saja.'],
                ['icon'=>'fas fa-tools',             'title'=>'Instalasi Cepat',    'desc'=>'Proses pemasangan profesional dalam waktu singkat. Tim kami hadir tepat waktu sesuai jadwal.'],
                ['icon'=>'fas fa-hand-holding-usd',  'title'=>'Harga Terjangkau',   'desc'=>'Paket fleksibel untuk semua kebutuhan dengan harga kompetitif. Tidak ada biaya tersembunyi.'],
            ];
            @endphp
            @foreach($features as $f)
            <div class="flex flex-col items-center sm:items-start text-center sm:text-left reveal">
                <div class="fi mb-5">
                    <i class="{{ $f['icon'] }} text-sm"></i>
                </div>
                <h4 class="text-lg mb-2">{{ $f['title'] }}</h4>
                <p class="text-gray-500 text-sm leading-relaxed">{{ $f['desc'] }}</p>
            </div>
            @endforeach
        </div>
    </div>
</section>

{{-- ═══ SPLIT SECTION (services teaser) ════════════════════════════════════════ --}}
{{-- ═══ TESTIMONIALS ════════════════════════════════════════════════════════════ --}}
@if($testimonials->isNotEmpty())
<section class="py-20 bg-white" id="testimonial">
    <div class="lp">
        <div class="text-center mb-12 reveal">
            <small class="sec-small">Testimoni</small>
            <h2 class="mt-3 mb-3 text-3xl sm:text-4xl">{{ setting('lp_testimonials_title', 'Apa Kata Pelanggan Kami') }}</h2>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
            @foreach($testimonials as $t)
            <div class="testi-card reveal">
                <div class="flex gap-0.5 text-yellow-400 text-xs">
                    @for($i=0;$i<5;$i++)<i class="fas fa-star"></i>@endfor
                </div>
                <p class="text-gray-600 text-sm leading-relaxed flex-1">"{{ $t->content }}"</p>
                <div class="flex items-center gap-3 pt-4 border-t border-gray-50">
                    @if($t->avatar)
                    <img src="{{ storage_url($t->avatar) }}" alt="{{ $t->name }}" class="w-10 h-10 rounded-full object-cover shrink-0">
                    @else
                    <div class="w-10 h-10 rounded-full flex items-center justify-center text-white font-bold text-sm shrink-0" style="background:var(--brand)">
                        {{ strtoupper(substr($t->name,0,1)) }}
                    </div>
                    @endif
                    <div>
                        <p class="font-semibold text-gray-900 text-sm">{{ $t->name }}</p>
                        @if($t->position || $t->company)
                        <p class="text-xs text-gray-400">{{ implode(' · ', array_filter([$t->position, $t->company])) }}</p>
                        @endif
                    </div>
                </div>
            </div>
            @endforeach
        </div>
    </div>
</section>
@endif

{{-- ═══ BLOG ════════════════════════════════════════════════════════════════════ --}}
@if($blogs->isNotEmpty())
<section class="py-20 bg-gray-50" id="blog">
    <div class="lp">
        <div class="text-center mb-12 reveal">
            <small class="sec-small">Blog</small>
            <h2 class="mt-3 mb-3 text-3xl sm:text-4xl">{{ setting('lp_blog_title', 'Artikel Terbaru') }}</h2>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
            @foreach($blogs as $b)
            <article class="reveal bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden hover:shadow-md transition-shadow flex flex-col">
                @if($b->image)
                <div class="aspect-video overflow-hidden bg-gray-100">
                    <img src="{{ storage_url($b->image) }}" alt="{{ $b->title }}" class="w-full h-full object-cover hover:scale-105 transition-transform duration-300">
                </div>
                @else
                <div class="aspect-video flex items-center justify-center" style="background:linear-gradient(135deg,var(--brand-light),var(--lp-light2))">
                    <i class="fas fa-rss text-3xl" style="color:var(--brand);opacity:.4"></i>
                </div>
                @endif
                <div class="p-5 flex flex-col flex-1">
                    @if($b->category)
                    <span class="text-xs font-bold uppercase tracking-wider mb-2" style="color:var(--brand)">{{ $b->category }}</span>
                    @endif
                    <h3 class="font-bold text-gray-900 mb-2 leading-snug text-base">{{ $b->title }}</h3>
                    @if($b->excerpt)
                    <p class="text-gray-500 text-sm leading-relaxed flex-1 mb-4">{{ $b->excerpt }}</p>
                    @else
                    <div class="flex-1"></div>
                    @endif
                    <div class="flex items-center justify-between text-xs text-gray-400 mt-auto pt-4 border-t border-gray-50">
                        <span>{{ $b->author ?? $company }}</span>
                        <span>{{ $b->published_at?->format('d M Y') ?? '' }}</span>
                    </div>
                </div>
            </article>
            @endforeach
        </div>
    </div>
</section>
@endif

{{-- ═══ CTA ═════════════════════════════════════════════════════════════════════ --}}
<section class="cta-grad py-20">
    <div class="lp text-center">
        <div class="inline-flex items-center justify-center w-16 h-16 rounded-2xl mb-6 reveal" style="background:rgba(255,255,255,.12)">
            <i class="fas fa-rocket text-white text-2xl"></i>
        </div>
        <h2 class="text-3xl sm:text-4xl font-extrabold mb-4 reveal" style="color:#fff">{{ setting('lp_about_title') ?: 'Siap Bergabung Bersama Kami?' }}</h2>
        <p class="mb-8 max-w-md mx-auto reveal" style="color:rgba(255,255,255,.7);font-size:1.1rem">
            {{ setting('lp_about_text') ?: 'Daftar sekarang dan nikmati internet cepat, stabil, dan terpercaya untuk rumah dan bisnis Anda.' }}
        </p>
        <div class="flex flex-wrap justify-center gap-3 reveal">
            @if($packages->isNotEmpty())
            <button onclick="openRequestForm({{ $packages->first()->id }}, '{{ e($packages->first()->name) }}')"
                    class="btn btn-white btn-lg">
                <i class="fas fa-paper-plane"></i> Daftar Sekarang
            </button>
            @endif
            <a href="{{ route('pelanggan.login') }}"
               class="btn btn-lg" style="background:rgba(255,255,255,.12);color:#fff;border-color:rgba(255,255,255,.25)">
                <i class="fas fa-sign-in-alt"></i> Masuk Portal
            </a>
        </div>
    </div>
</section>

{{-- ═══ FOOTER ══════════════════════════════════════════════════════════════════ --}}
<footer class="bg-gray-950 text-gray-200 pt-14 pb-8" id="kontak" style="border-radius:0 0 1rem 1rem;">
    <div class="lp">
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-10 mb-10">
            {{-- Brand --}}
            <div>
                <a href="#" class="inline-flex items-center gap-3 mb-5">
                    @if($logo)
                    <img src="{{ storage_url($logo) }}" alt="{{ $company }}" class="h-10 w-10 object-contain rounded-xl bg-white p-1">
                    @else
                    <div class="h-10 w-10 rounded-xl flex items-center justify-center" style="background:var(--brand)">
                        <i class="fas fa-wifi text-white"></i>
                    </div>
                    @endif
                    <span class="text-lg font-bold text-white">{{ $company }}</span>
                </a>
                <p class="text-sm text-gray-300 leading-relaxed">
                    {{ setting('lp_footer_text') ?: 'Penyedia layanan internet cepat, stabil, dan terpercaya untuk rumah dan bisnis Anda.' }}
                </p>
            </div>

            {{-- Kontak --}}
            <div>
                <h4 class="text-sm font-bold text-white mb-5 uppercase tracking-wider">Kontak</h4>
                <ul class="space-y-3.5 text-sm">
                    @if($phone)
                    <li>
                        <a href="https://wa.me/{{ preg_replace('/\D/','',$phone) }}" target="_blank"
                           class="flex items-center gap-3 hover:text-white transition-colors">
                            <span class="w-8 h-8 rounded-lg flex items-center justify-center shrink-0" style="background:rgba(22,163,74,.2)">
                                <i class="fab fa-whatsapp lp-t400 text-sm"></i>
                            </span>
                            {{ $phone }}
                        </a>
                    </li>
                    @endif
                    @if($email)
                    <li>
                        <a href="mailto:{{ $email }}" class="flex items-center gap-3 hover:text-white transition-colors">
                            <span class="w-8 h-8 rounded-lg flex items-center justify-center shrink-0" style="background:rgba(var(--lp-brand-rgb),.2)">
                                <i class="fas fa-envelope text-sm" style="color:var(--lp-accent)"></i>
                            </span>
                            {{ $email }}
                        </a>
                    </li>
                    @endif
                    @if($address)
                    <li class="flex items-start gap-3">
                        <span class="w-8 h-8 rounded-lg flex items-center justify-center shrink-0 mt-0.5" style="background:rgba(239,68,68,.15)">
                            <i class="fas fa-map-marker-alt text-red-400 text-sm"></i>
                        </span>
                        <span class="text-gray-200 leading-relaxed">{{ $address }}</span>
                    </li>
                    @endif
                    @if(!$phone && !$email && !$address)
                    <li class="text-gray-500 text-xs italic">Belum ada informasi kontak.</li>
                    @endif
                </ul>
            </div>

            {{-- Akses cepat --}}
            <div>
                <h4 class="text-sm font-bold text-white mb-5 uppercase tracking-wider">Akses Cepat</h4>
                <ul class="space-y-2.5 text-sm">
                    <li>
                        <a href="{{ route('pelanggan.login') }}" class="flex items-center gap-2 hover:text-white transition-colors">
                            <i class="fas fa-user-circle w-4 text-center text-gray-400"></i> Portal Pelanggan
                        </a>
                    </li>
                    @if(\App\Http\Controllers\StaffAppController::available())
                    <li>
                        <a href="{{ route('staff-app.download') }}" class="flex items-center gap-2 hover:text-white transition-colors">
                            <i class="fab fa-android w-4 text-center text-gray-400"></i> Download Aplikasi {{ staff_app_name() }} (Android)
                        </a>
                    </li>
                    @endif
                    @if($packages->isNotEmpty())
                    <li>
                        <a href="#paket" class="flex items-center gap-2 hover:text-white transition-colors">
                            <i class="fas fa-wifi w-4 text-center text-gray-400"></i> Lihat Paket
                        </a>
                    </li>
                    @endif
                    <li>
                        <a href="#layanan" class="flex items-center gap-2 hover:text-white transition-colors">
                            <i class="fas fa-star w-4 text-center text-gray-400"></i> Layanan Kami
                        </a>
                    </li>
                    @if($phone)
                    <li>
                        <a href="https://wa.me/{{ preg_replace('/\D/','',$phone) }}" target="_blank" class="flex items-center gap-2 hover:text-white transition-colors">
                            <i class="fab fa-whatsapp w-4 text-center text-gray-400"></i> Support
                        </a>
                    </li>
                    @endif
                </ul>
            </div>
        </div>
        <div class="border-t border-gray-800 pt-6 flex flex-col sm:flex-row items-center justify-between gap-2 text-xs text-gray-400">
            <span>&copy; {{ date('Y') }} {{ $company }}. All rights reserved.</span>
        </div>
    </div>
</footer>

</main>

{{-- ═══ MODAL REQUEST PEMASANGAN ═══════════════════════════════════════════════ --}}
<div id="modal-request" class="hidden fixed inset-0 bg-black/60 z-[9999] overflow-y-auto backdrop-blur-sm">
    <div class="flex min-h-full items-end sm:items-center justify-center sm:p-4">
        <div class="bg-white w-full sm:max-w-2xl sm:rounded-2xl rounded-t-2xl shadow-2xl flex flex-col sm:max-h-[92vh]">
            <div class="sm:hidden flex justify-center pt-3 pb-1 shrink-0">
                <div class="w-10 h-1 bg-gray-200 rounded-full"></div>
            </div>
            <div class="flex items-center justify-between px-5 py-4 border-b border-gray-100 shrink-0">
                <h3 class="font-bold text-gray-800 text-base">
                    <i class="fas fa-file-signature mr-2" style="color:var(--brand)"></i>Form Request Pemasangan
                </h3>
                <button onclick="closeRequestForm()"
                        class="text-gray-400 hover:text-gray-600 w-8 h-8 flex items-center justify-center rounded-xl hover:bg-gray-100">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <div id="req-alert" class="hidden mx-5 mt-4 px-4 py-3 rounded-xl text-sm shrink-0"></div>
            <div class="overflow-y-auto flex-1 overscroll-contain">
                <form id="req-form" class="p-5 space-y-5">
                    @csrf

                    {{-- Paket banner --}}
                    <input type="hidden" name="package_id" id="req_package_id">
                    <div class="rounded-xl px-4 py-3 flex items-center gap-3" style="background:var(--brand-light);border:1px solid var(--lp-border)">
                        <i class="fas fa-box shrink-0" style="color:var(--brand)"></i>
                        <div class="min-w-0">
                            <p class="text-xs" style="color:var(--brand-dark)">Paket dipilih</p>
                            <p id="req_package_name" class="text-sm font-semibold truncate" style="color:var(--brand)">—</p>
                        </div>
                    </div>

                    {{-- Data Pribadi --}}
                    <div>
                        <h4 class="text-xs font-bold text-gray-700 uppercase tracking-wider mb-3 flex items-center gap-2">
                            <i class="fas fa-user" style="color:var(--brand)"></i> Data Pribadi
                        </h4>
                        <div class="space-y-3">
                            <div>
                                <label class="block text-xs font-semibold text-gray-600 mb-1.5">Nama Lengkap <span class="text-red-500">*</span></label>
                                <input type="text" name="name" required maxlength="150" placeholder="Nama sesuai KTP"
                                       class="w-full px-3.5 py-2.5 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:border-transparent transition">
                            </div>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div>
                                    <label class="block text-xs font-semibold text-gray-600 mb-1.5">WhatsApp <span class="text-red-500">*</span></label>
                                    <input type="text" name="whatsapp" required maxlength="20" placeholder="08xxxxxxxxxx"
                                           class="w-full px-3.5 py-2.5 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:border-transparent transition">
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-gray-600 mb-1.5">NIK <span class="text-red-500">*</span></label>
                                    <input type="text" name="nik" required maxlength="20" inputmode="numeric" pattern="[0-9]{6,20}" placeholder="16 digit NIK"
                                           class="w-full px-3.5 py-2.5 border border-gray-200 rounded-xl text-sm font-mono focus:outline-none focus:ring-2 focus:border-transparent transition">
                                </div>
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-gray-600 mb-1.5">Email <span class="text-red-500">*</span></label>
                                <input type="email" name="email" required maxlength="150" placeholder="alamat@email.com"
                                       class="w-full px-3.5 py-2.5 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:border-transparent transition">
                            </div>
                        </div>
                    </div>

                    {{-- Foto --}}
                    <div>
                        <h4 class="text-xs font-bold text-gray-700 uppercase tracking-wider mb-3 flex items-center gap-2">
                            <i class="fas fa-camera" style="color:var(--brand)"></i> Foto Pendukung
                        </h4>
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="block text-xs font-semibold text-gray-600 mb-1.5">Foto KTP <span class="text-gray-400 font-normal">(opsional)</span></label>
                                <label class="block w-full h-28 border-2 border-dashed border-gray-200 rounded-xl cursor-pointer hover:lp-b200 hover:lp-bg50 transition overflow-hidden relative">
                                    <img id="req-ktp-preview" class="hidden absolute inset-0 w-full h-full object-cover">
                                    <div id="req-ktp-placeholder" class="flex flex-col items-center justify-center h-full text-gray-400 gap-1">
                                        <i class="fas fa-id-card text-2xl"></i>
                                        <span class="text-xs">Pilih foto KTP</span>
                                    </div>
                                    <input type="file" name="id_card_photo" accept="image/*" id="req-ktp-input" class="hidden"
                                           onchange="reqPreviewPhoto(this,'req-ktp-preview','req-ktp-placeholder')">
                                </label>
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-gray-600 mb-1.5">Foto Rumah <span class="text-gray-400 font-normal">(opsional)</span></label>
                                <label class="block w-full h-28 border-2 border-dashed border-gray-200 rounded-xl cursor-pointer hover:lp-b200 hover:lp-bg50 transition overflow-hidden relative">
                                    <img id="req-house-preview" class="hidden absolute inset-0 w-full h-full object-cover">
                                    <div id="req-house-placeholder" class="flex flex-col items-center justify-center h-full text-gray-400 gap-1">
                                        <i class="fas fa-house text-2xl"></i>
                                        <span class="text-xs">Pilih foto rumah</span>
                                    </div>
                                    <input type="file" name="house_photo" accept="image/*" id="req-house-input" class="hidden"
                                           onchange="reqPreviewPhoto(this,'req-house-preview','req-house-placeholder')">
                                </label>
                            </div>
                        </div>
                    </div>

                    {{-- Alamat & Lokasi --}}
                    <div>
                        <h4 class="text-xs font-bold text-gray-700 uppercase tracking-wider mb-3 flex items-center gap-2">
                            <i class="fas fa-map-marker-alt text-red-500"></i> Alamat &amp; Lokasi
                        </h4>
                        <div class="space-y-3">
                            <div>
                                <label class="block text-xs font-semibold text-gray-600 mb-1.5">Alamat Lengkap <span class="text-red-500">*</span></label>
                                <textarea name="address" required maxlength="500" rows="2"
                                          placeholder="Jl. Contoh No. 1, RT/RW, Kelurahan, Kecamatan"
                                          class="w-full px-3.5 py-2.5 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:border-transparent transition resize-none"></textarea>
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-gray-600 mb-1.5">
                                    Pin Lokasi di Peta <span class="text-gray-400 font-normal">(klik peta atau cari)</span>
                                </label>
                                <input type="hidden" name="maps_pin" id="req_maps_pin">
                                {{-- Google Maps URL paste --}}
                                <div class="flex gap-1.5 mb-2">
                                    <input type="text" id="req_gmaps_url" placeholder="Tempel link Google Maps…"
                                           class="flex-1 min-w-0 px-3 py-2 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:border-transparent">
                                    <button type="button" onclick="reqParseGmaps()"
                                            class="px-3 py-2 bg-red-600 text-white text-sm rounded-xl hover:bg-red-700 shrink-0">
                                        <i class="fab fa-google"></i>
                                    </button>
                                </div>
                                {{-- Cari nama tempat --}}
                                <div class="flex gap-1.5 mb-2">
                                    <input type="text" id="req_map_search" placeholder="Cari alamat/nama tempat…"
                                           class="flex-1 min-w-0 px-3 py-2 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:border-transparent">
                                    <button type="button" onclick="searchMapLocation()"
                                            class="px-3 py-2 text-white text-sm rounded-xl shrink-0" style="background:var(--brand)">
                                        <i class="fas fa-search"></i>
                                    </button>
                                    <button type="button" onclick="useMyLocation()"
                                            class="px-3 py-2 bg-gray-100 text-gray-600 text-sm rounded-xl hover:bg-gray-200 shrink-0">
                                        <i class="fas fa-location-crosshairs"></i>
                                    </button>
                                </div>
                                <div id="req-map" class="w-full rounded-xl border border-gray-200 overflow-hidden" style="height:200px"></div>
                                <div id="req_coords_display" class="hidden flex items-center gap-2 text-xs text-gray-500 mt-1">
                                    <i class="fas fa-map-marker-alt text-red-500 shrink-0"></i>
                                    <span id="req_coords_text" class="truncate"></span>
                                    <button type="button" onclick="clearMapPin()" class="ml-auto shrink-0 text-red-400 hover:text-red-600"><i class="fas fa-times-circle"></i></button>
                                </div>
                                <p id="req_coords_hint" class="text-xs text-gray-400 mt-1"><i class="fas fa-info-circle mr-1"></i>Klik peta untuk menandai lokasi Anda</p>
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-gray-600 mb-1.5">Catatan</label>
                                <textarea name="notes" maxlength="500" rows="2" placeholder="Info tambahan (opsional)…"
                                          class="w-full px-3.5 py-2.5 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:border-transparent transition resize-none"></textarea>
                            </div>
                            <x-promo-code-field package-input="#req_package_id" variant="landing" />
                        </div>
                    </div>

                    {{-- Math Captcha --}}
                    @php
                        if (!session()->has('req_captcha_a')) {
                            session(['req_captcha_a' => rand(1, 20), 'req_captcha_b' => rand(1, 20)]);
                        }
                    @endphp
                    <div>
                        <label class="block text-xs font-semibold text-gray-600 mb-1.5">
                            <i class="fas fa-shield-halved mr-1" style="color:var(--brand)"></i>
                            Verifikasi: berapa hasil dari
                            <span id="req-cap-q" class="font-bold" style="color:var(--brand)">{{ session('req_captcha_a') }} + {{ session('req_captcha_b') }}</span>?
                        </label>
                        <input type="number" name="captcha_answer" id="req-captcha-answer" required autocomplete="off"
                               placeholder="Masukkan jawaban…"
                               class="w-full px-3.5 py-2.5 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:border-transparent transition">
                    </div>

                    <div class="flex gap-3 pb-1">
                        <button type="button" onclick="closeRequestForm()"
                                class="flex-1 py-3 text-sm text-gray-600 bg-gray-100 rounded-xl hover:bg-gray-200 font-medium transition-colors">Batal</button>
                        <button type="submit" id="req-submit"
                                class="flex-1 py-3 text-sm text-white rounded-xl font-semibold transition-colors"
                                style="background:var(--brand)">
                            <i class="fas fa-paper-plane mr-1.5"></i>Kirim Request
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
// ── Image compress + preview ───────────────────────────────────────────────────
async function _compressImg(file, maxDim = 1280, q = 0.82) {
    if (!file.type.startsWith('image/')) return file;
    return new Promise((res, rej) => {
        const reader = new FileReader();
        reader.onload = e => {
            const img = new Image();
            img.onload = () => {
                let {width: w, height: h} = img;
                if (w > maxDim || h > maxDim) { const r = Math.min(maxDim/w, maxDim/h); w=Math.round(w*r); h=Math.round(h*r); }
                const c = document.createElement('canvas'); c.width=w; c.height=h;
                c.getContext('2d').drawImage(img,0,0,w,h);
                c.toBlob(blob => {
                    if (!blob) { res(file); return; }
                    res(new File([blob], file.name.replace(/\.\w+$/,'.jpg'), {type:'image/jpeg',lastModified:Date.now()}));
                }, 'image/jpeg', q);
            };
            img.onerror = rej; img.src = e.target.result;
        };
        reader.onerror = rej; reader.readAsDataURL(file);
    });
}
async function reqPreviewPhoto(input, previewId, placeholderId) {
    let file = input.files?.[0]; if (!file) return;
    if (file.size > 1.5*1024*1024) {
        try { const c = await _compressImg(file); const dt = new DataTransfer(); dt.items.add(c); input.files = dt.files; file = c; } catch(e) {}
    }
    const reader = new FileReader();
    reader.onload = e => {
        const img = document.getElementById(previewId);
        img.src = e.target.result; img.classList.remove('hidden');
        document.getElementById(placeholderId).classList.add('hidden');
    };
    reader.readAsDataURL(file);
}
// ── Map ────────────────────────────────────────────────────────────────────────
let _reqMap = null, _reqMarker = null;
function _initReqMap() {
    if (_reqMap) { _reqMap.invalidateSize(); return; }
    _reqMap = L.map('req-map', { zoomControl: true }).setView([-2.5, 118], 5);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        attribution: '© <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>', maxZoom: 19,
    }).addTo(_reqMap);
    _reqMap.on('click', e => _placePin(e.latlng.lat, e.latlng.lng));
}
function _placePin(lat, lng) {
    const pos = L.latLng(lat, lng);
    if (_reqMarker) _reqMarker.setLatLng(pos);
    else { _reqMarker = L.marker(pos, { draggable: true }).addTo(_reqMap); _reqMarker.on('dragend', () => { const ll = _reqMarker.getLatLng(); _updatePin(ll.lat, ll.lng); }); }
    _reqMap.panTo(pos); _updatePin(lat, lng);
}
function _updatePin(lat, lng) {
    document.getElementById('req_maps_pin').value = lat.toFixed(6) + ',' + lng.toFixed(6);
    document.getElementById('req_coords_text').textContent = lat.toFixed(5) + ', ' + lng.toFixed(5);
    document.getElementById('req_coords_display').classList.remove('hidden');
    document.getElementById('req_coords_hint').classList.add('hidden');
}
function clearMapPin() {
    if (_reqMarker) { _reqMarker.remove(); _reqMarker = null; }
    document.getElementById('req_maps_pin').value = '';
    document.getElementById('req_coords_display').classList.add('hidden');
    document.getElementById('req_coords_hint').classList.remove('hidden');
}
function searchMapLocation() {
    const q = document.getElementById('req_map_search').value.trim(); if (!q) return;
    fetch('https://nominatim.openstreetmap.org/search?format=json&q=' + encodeURIComponent(q) + '&limit=1', { headers: { 'Accept-Language': 'id' } })
    .then(r => r.json()).then(data => {
        if (!data.length) { alert('Lokasi tidak ditemukan.'); return; }
        _reqMap.setView([parseFloat(data[0].lat), parseFloat(data[0].lon)], 16);
        _placePin(parseFloat(data[0].lat), parseFloat(data[0].lon));
    }).catch(() => alert('Gagal mencari lokasi.'));
}
function useMyLocation() {
    if (!navigator.geolocation) { alert('Browser tidak mendukung geolokasi.'); return; }
    navigator.geolocation.getCurrentPosition(
        pos => { _reqMap.setView([pos.coords.latitude, pos.coords.longitude], 17); _placePin(pos.coords.latitude, pos.coords.longitude); },
        () => alert('Tidak bisa mendapatkan lokasi.')
    );
}
function reqParseGmaps() {
    const url = document.getElementById('req_gmaps_url').value.trim(); if (!url) return;
    const patterns = [/@(-?\d+\.\d+),(-?\d+\.\d+)/,/[?&]q=(-?\d+\.\d+),(-?\d+\.\d+)/,/[?&]ll=(-?\d+\.\d+),(-?\d+\.\d+)/,/!3d(-?\d+\.\d+)!4d(-?\d+\.\d+)/,/\/search\/(-?\d+\.\d+),\+?(-?\d+\.\d+)/];
    for (const re of patterns) { const m = url.match(re); if (m) { _reqMap.setView([parseFloat(m[1]),parseFloat(m[2])],17); _placePin(parseFloat(m[1]),parseFloat(m[2])); return; } }
    fetch('/util/resolve-gmaps-public?url='+encodeURIComponent(url)).then(r=>r.json()).then(d=>{
        if (d.lat && d.lng) { _reqMap.setView([d.lat,d.lng],17); _placePin(d.lat,d.lng); }
        else alert('Koordinat tidak ditemukan dalam link tersebut.');
    }).catch(()=>alert('Gagal memproses link Google Maps.'));
}
// ── Modal ──────────────────────────────────────────────────────────────────────
function openRequestForm(packageId, packageName) {
    const form = document.getElementById('req-form');
    form.reset();
    document.getElementById('req_package_id').value = packageId;
    document.getElementById('req_package_name').textContent = packageName;
    document.getElementById('req_maps_pin').value = '';
    document.getElementById('req-alert').classList.add('hidden');
    document.getElementById('req_coords_display').classList.add('hidden');
    document.getElementById('req_coords_hint').classList.remove('hidden');
    document.getElementById('req-ktp-preview').classList.add('hidden');
    document.getElementById('req-ktp-placeholder').classList.remove('hidden');
    document.getElementById('req-house-preview').classList.add('hidden');
    document.getElementById('req-house-placeholder').classList.remove('hidden');
    if (_reqMarker) { _reqMarker.remove(); _reqMarker = null; }
    // Refresh captcha setiap kali modal dibuka
    fetch('{{ route('captcha-math') }}').then(r => r.json()).then(d => {
        document.getElementById('req-cap-q').textContent = d.a + ' + ' + d.b;
        document.getElementById('req-captcha-answer').value = '';
    });
    const modal = document.getElementById('modal-request');
    modal.scrollTop = 0;
    modal.classList.remove('hidden');
    document.body.style.overflow = 'hidden';
    setTimeout(() => { _initReqMap(); if (_reqMap) _reqMap.invalidateSize(); }, 120);
}
function closeRequestForm() {
    document.getElementById('modal-request').classList.add('hidden');
    document.body.style.overflow = '';
}
function _refreshCaptcha(data) {
    if (data && data.captcha) {
        document.getElementById('req-cap-q').textContent = data.captcha.a + ' + ' + data.captcha.b;
        document.getElementById('req-captcha-answer').value = '';
    }
}
document.getElementById('req-form').addEventListener('submit', function(e) {
    e.preventDefault();
    const btn = document.getElementById('req-submit');
    const alrt = document.getElementById('req-alert');
    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin mr-1.5"></i>Mengirim...';
    const data = new FormData(this);
    fetch('{{ route('installation-request.store') }}', {
        method: 'POST', body: data,
        headers: { 'X-CSRF-TOKEN': data.get('_token'), 'Accept': 'application/json' },
    })
    .then(r => r.json()).then(res => {
        _refreshCaptcha(res);
        if (res.success) {
            alrt.className = 'mx-5 mt-4 px-4 py-3 rounded-xl text-sm lp-bg50 border lp-b200 lp-t700';
            alrt.innerHTML = '<i class="fas fa-check-circle mr-2"></i>' + res.message;
            alrt.classList.remove('hidden');
            document.getElementById('req-form').reset();
            document.getElementById('req-ktp-preview').classList.add('hidden');
            document.getElementById('req-ktp-placeholder').classList.remove('hidden');
            document.getElementById('req-house-preview').classList.add('hidden');
            document.getElementById('req-house-placeholder').classList.remove('hidden');
            setTimeout(closeRequestForm, 3000);
        } else {
            let msg = res.message || 'Gagal mengirim';
            if (res.errors) msg = Object.values(res.errors).flat().join('<br>');
            alrt.className = 'mx-5 mt-4 px-4 py-3 rounded-xl text-sm bg-red-50 border border-red-200 text-red-700';
            alrt.innerHTML = '<i class="fas fa-exclamation-circle mr-2"></i>' + msg;
            alrt.classList.remove('hidden');
        }
    })
    .catch(() => {
        alrt.className = 'mx-5 mt-4 px-4 py-3 rounded-xl text-sm bg-red-50 border border-red-200 text-red-700';
        alrt.innerHTML = '<i class="fas fa-exclamation-circle mr-2"></i>Terjadi kesalahan. Coba lagi.';
        alrt.classList.remove('hidden');
    })
    .finally(() => {
        btn.disabled = false;
        btn.innerHTML = '<i class="fas fa-paper-plane mr-1.5"></i>Kirim Request';
    });
});
document.getElementById('req_map_search').addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); searchMapLocation(); } });
document.getElementById('req_gmaps_url').addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); reqParseGmaps(); } });
document.getElementById('modal-request').addEventListener('click', function(e) {
    if (e.target === this || e.target.classList.contains('min-h-full')) closeRequestForm();
});

// ── Scroll reveal ──────────────────────────────────────────────────────────────
(function () {
    const obs = new IntersectionObserver((entries) => {
        entries.forEach(el => { if (el.isIntersecting) { el.target.classList.add('in-view'); obs.unobserve(el.target); } });
    }, { threshold: 0.12 });
    document.querySelectorAll('.reveal').forEach(el => obs.observe(el));
})();
</script>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>

</body>
</html>
