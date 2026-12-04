<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    @php $company = setting('company_name', 'ISP Billing'); $logo = brand_logo_path(); @endphp
    <title>Aplikasi Pelanggan — {{ $company }}</title>
    <meta name="description" content="Unduh aplikasi pelanggan {{ $company }}: cek & bayar tagihan, QRIS, lapor gangguan, atur WiFi dari HP.">
    @php $favicon = brand_favicon_path(); @endphp
    @if($favicon)
    <link rel="icon" href="{{ storage_url($favicon) }}">
    <link rel="apple-touch-icon" href="{{ storage_url($favicon) }}">
    @else
    <link rel="icon" href="{{ asset('favicon.ico') }}">
    @endif
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
</head>
<body class="min-h-screen bg-purple-600 p-4 font-sans" style="background:linear-gradient(135deg,#7c3aed 0%,#6d28d9 50%,#5b21b6 100%);">

<div class="w-full max-w-md mx-auto py-6">
    {{-- Identitas perusahaan --}}
    <div class="text-center mb-6">
        <a href="{{ route('landing') }}" class="inline-block">
            <div class="inline-flex w-20 h-20 bg-white shadow-lg rounded-2xl items-center justify-center mb-4 overflow-hidden">
                @if($logo)
                <img src="{{ storage_url($logo) }}" alt="{{ $company }}" class="w-full h-full object-contain p-2">
                @else
                <i class="fas fa-wifi text-purple-600 text-3xl"></i>
                @endif
            </div>
        </a>
        @php $brandedApp = trim((string) setting('customer_app_name', '')) !== ''; @endphp
        <p class="text-white/80 text-xs font-semibold uppercase tracking-widest">{{ $brandedApp ? customer_app_name() : 'Aplikasi Pelanggan' }}</p>
        <h1 class="text-2xl sm:text-3xl font-bold text-white mt-1">{{ $company }}</h1>
        <p class="text-white/90 mt-2 text-sm">Urus langganan internet Anda langsung dari HP — cepat, tanpa antre.</p>
    </div>

    {{-- Tombol utama --}}
    <div class="bg-white rounded-2xl shadow-2xl p-6">
        @if($apkUrl)
        <a href="{{ $apkUrl }}" rel="nofollow"@if(trim((string) setting('customer_app_slug', '')) !== '') download="{{ customer_app_slug() }}.apk"@endif
           class="w-full bg-purple-600 hover:opacity-90 text-white font-semibold py-3.5 px-4 rounded-xl transition-colors text-sm flex items-center justify-center gap-2">
            <i class="fab fa-android text-lg"></i> Unduh APK Android
        </a>
        <p class="text-xs text-gray-400 text-center mt-2">
            @if($version !== '')Versi {{ $version }} · @endif
            Gratis untuk pelanggan
        </p>
        @else
        <div class="p-3 bg-purple-50 border border-purple-200 rounded-xl text-sm text-purple-700 flex items-center gap-2">
            <i class="fas fa-circle-info text-purple-500"></i> Aplikasi Android segera tersedia. Sementara itu, gunakan Portal Pelanggan.
        </div>
        @endif

        <a href="{{ route('pelanggan.login') }}"
           class="mt-3 w-full border-2 border-purple-600 text-purple-700 hover:bg-purple-50 font-semibold py-3 px-4 rounded-xl transition-colors text-sm flex items-center justify-center gap-2">
            <i class="fas fa-right-to-bracket"></i> Masuk Portal Pelanggan
        </a>

        @if($apkUrl && $notes !== '')
        <div class="mt-5 pt-5 border-t border-gray-100">
            <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1.5">Yang baru</p>
            <p class="text-sm text-gray-600 whitespace-pre-line">{{ $notes }}</p>
        </div>
        @endif
    </div>

    {{-- Manfaat --}}
    <div class="bg-white rounded-2xl shadow-2xl p-6 mt-4">
        <h2 class="text-lg font-bold text-gray-800 mb-4">Semua dalam satu aplikasi</h2>
        <ul class="space-y-4">
            @foreach($features as $f)
            <li class="flex items-start gap-3">
                <span class="shrink-0 w-10 h-10 rounded-xl bg-purple-50 text-purple-600 flex items-center justify-center">
                    <i class="fas {{ $f['icon'] }}"></i>
                </span>
                <div>
                    <p class="text-sm font-semibold text-gray-800">{{ $f['title'] }}</p>
                    <p class="text-xs text-gray-500 mt-0.5">{{ $f['desc'] }}</p>
                </div>
            </li>
            @endforeach
        </ul>
    </div>

    @if($apkUrl)
    {{-- Cara pasang APK (di luar Play Store) --}}
    <div class="bg-white/10 border border-white/20 rounded-2xl p-5 mt-4 text-white">
        <h2 class="text-sm font-bold mb-2"><i class="fas fa-list-ol mr-1"></i> Cara memasang</h2>
        <ol class="list-decimal list-inside space-y-1 text-xs text-white/90">
            <li>Ketuk <b>Unduh APK Android</b> lalu buka file yang terunduh.</li>
            <li>Bila diminta, izinkan "Instal aplikasi tidak dikenal" untuk browser Anda.</li>
            <li>Buka aplikasi, lalu masuk dengan nomor WhatsApp yang terdaftar.</li>
        </ol>
    </div>
    @endif

    <div class="mt-6 text-center">
        <a href="{{ route('landing') }}" class="text-sm text-white/70 hover:text-white transition-colors">
            <i class="fas fa-arrow-left mr-1"></i> Kembali ke Beranda
        </a>
    </div>
    <p class="text-center text-white opacity-60 text-xs mt-4">&copy; {{ date('Y') }} {{ $company }}</p>
</div>
</body>
</html>
