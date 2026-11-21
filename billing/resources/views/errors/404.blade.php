<!DOCTYPE html>
<html lang="id" class="h-full">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>404 — Halaman Tidak Ditemukan · {{ setting('company_name', config('app.name')) }}</title>

    {{-- Apply dark/light mode before paint to prevent FOUC --}}
    <script>
        (function () {
            try {
                var pref = localStorage.getItem('colorMode') || 'system';
                var sysDark = window.matchMedia('(prefers-color-scheme: dark)').matches;
                document.documentElement.classList.toggle('dark', pref === 'dark' || (pref === 'system' && sysDark));
            } catch (e) {}
        })();
    </script>

    @php $favicon = brand_favicon_path(); @endphp
    @if($favicon)
        <link rel="icon" href="{{ storage_url($favicon) }}">
    @else
        <link rel="icon" href="{{ asset('favicon.ico') }}">
    @endif

    @vite(['resources/css/app.css'])
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    @php $themeCssVersion = file_exists(public_path('css/dark-mode.css')) ? filemtime(public_path('css/dark-mode.css')) : time(); @endphp
    <link rel="stylesheet" href="{{ asset('css/dark-mode.css') }}?v={{ $themeCssVersion }}">

    <style>
        .glow {
            background-image: radial-gradient(circle at 50% 50%, rgba(59, 130, 246, 0.15), transparent 60%);
        }
        @keyframes float-up {
            0%, 100% { transform: translateY(0); }
            50%      { transform: translateY(-8px); }
        }
        .float-anim { animation: float-up 4s ease-in-out infinite; }
    </style>
</head>
<body class="h-full bg-gray-50 font-sans flex items-center justify-center px-4">

<div class="max-w-xl w-full text-center relative">
    {{-- Glow effect --}}
    <div class="glow absolute inset-0 -z-10 blur-3xl"></div>

    {{-- 404 Number with icon --}}
    <div class="relative inline-block mb-6 float-anim">
        <div class="text-9xl font-extrabold text-blue-600 leading-none tracking-tight" style="font-size: 9rem;">
            4
            <span class="inline-flex items-center justify-center w-28 h-28 rounded-full bg-blue-100 text-blue-500 mx-1 align-middle" style="vertical-align: middle;">
                <i class="fas fa-magnifying-glass text-5xl"></i>
            </span>
            4
        </div>
    </div>

    <h1 class="text-2xl md:text-3xl font-bold text-gray-800 mb-2">Halaman Tidak Ditemukan</h1>
    <p class="text-gray-500 text-sm md:text-base max-w-md mx-auto mb-8">
        Maaf, halaman yang Anda cari tidak tersedia, sudah dipindahkan, atau Anda tidak memiliki akses ke sana.
    </p>

    <div class="flex items-center justify-center gap-3 flex-wrap">
        <button type="button" onclick="goBack()"
                class="inline-flex items-center gap-2 px-5 py-2.5 bg-white border border-gray-200 text-gray-700 text-sm font-medium rounded-xl hover:bg-gray-50 transition-colors shadow-sm">
            <i class="fas fa-arrow-left"></i> Kembali ke Halaman Sebelumnya
        </button>
        <a href="{{ url('/') }}"
           class="inline-flex items-center gap-2 px-5 py-2.5 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700 transition-colors shadow-sm">
            <i class="fas fa-home"></i> Ke Beranda
        </a>
    </div>

    <p class="text-xs text-gray-400 mt-10">
        Kode error: <span class="font-mono">404 · NOT_FOUND</span>
    </p>
</div>

<script>
function goBack() {
    if (document.referrer && document.referrer !== window.location.href) {
        window.history.back();
    } else {
        window.location.href = '{{ url('/') }}';
    }
}
</script>

</body>
</html>
