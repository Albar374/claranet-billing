<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'Status Layanan') — {{ $company }}</title>
    @include('partials.favicon')
    <meta name="description" content="Status layanan internet {{ $company }} — gangguan aktif dan riwayat 90 hari.">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        .bar { flex: 1 1 0; min-width: 2px; height: 30px; border-radius: 2px; }
        .bar-ok { background: #22c55e; } .bar-minor { background: #eab308; } .bar-major { background: #f97316; }
        .bar-critical { background: #ef4444; } .bar-maintenance { background: #3b82f6; }
    </style>
</head>
<body class="bg-gray-50 font-sans min-h-screen flex flex-col">
    @php $logo = function_exists('brand_logo_path') ? brand_logo_path() : null; @endphp
    <header class="bg-white border-b border-gray-100">
        <div class="max-w-3xl mx-auto px-4 py-4 flex items-center justify-between gap-3">
            <a href="{{ route('status.public') }}" class="flex items-center gap-3 min-w-0">
                @if($logo)<img src="{{ function_exists('storage_url') ? storage_url($logo) : asset($logo) }}" alt="{{ $company }}" class="h-9 w-9 object-contain rounded-lg bg-white">@endif
                <div class="min-w-0">
                    <p class="font-bold text-gray-800 truncate">{{ $company }}</p>
                    <p class="text-xs text-gray-500">Status Layanan</p>
                </div>
            </a>
            @if(\Illuminate\Support\Facades\Route::has('pelanggan.login'))
            <a href="{{ route('pelanggan.login') }}" class="text-sm font-semibold text-purple-600 hover:underline whitespace-nowrap"><i class="fas fa-user mr-1"></i> Portal Pelanggan</a>
            @endif
        </div>
    </header>
    <main class="flex-1 max-w-3xl w-full mx-auto px-4 py-6 space-y-6">
        @yield('content')
    </main>
    <footer class="text-center text-xs text-gray-400 py-6">&copy; {{ date('Y') }} {{ $company }}</footer>
</body>
</html>
