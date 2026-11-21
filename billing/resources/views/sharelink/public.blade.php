<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $title }}</title>
    @include('partials.favicon')
    <meta name="description" content="{{ $subtitle }}">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
        }
        .btn-link {
            transition: transform .15s ease, box-shadow .15s ease;
        }
        .btn-link:hover { transform: translateY(-2px); box-shadow: 0 10px 25px rgba(0,0,0,.15); }
        .btn-link:active { transform: translateY(0); }
    </style>
</head>
<body class="font-sans">
    <div class="max-w-md mx-auto px-4 py-10">
        {{-- Header --}}
        <div class="text-center mb-8">
            @if($logo && \Illuminate\Support\Facades\Storage::disk('public')->exists($logo))
                <div class="w-24 h-24 mx-auto mb-4 rounded-full overflow-hidden bg-white shadow-xl ring-4 ring-white/30">
                    <img src="{{ asset('storage/' . $logo) }}" alt="{{ $title }}" class="w-full h-full object-cover">
                </div>
            @else
                <div class="w-20 h-20 mx-auto mb-4 bg-white/20 backdrop-blur rounded-full flex items-center justify-center">
                    <i class="fas fa-link text-white text-2xl"></i>
                </div>
            @endif
            <h1 class="text-2xl font-bold text-white">{{ $title }}</h1>
            @if($subtitle)
                <p class="text-sm text-white/80 mt-2">{{ $subtitle }}</p>
            @endif
        </div>

        {{-- Buttons --}}
        @if($links->isEmpty())
            <div class="bg-white/10 backdrop-blur rounded-2xl p-8 text-center text-white/80 space-y-4">
                <i class="fas fa-link text-3xl mb-1 opacity-60"></i>
                <p class="text-sm">Belum ada link aktif yang dipublikasikan.</p>
                {{-- Fallback CTA ke halaman utama supaya pengunjung tetap punya jalan keluar --}}
                <a href="{{ url('/') }}"
                   class="inline-flex items-center gap-2 px-4 py-2 bg-white/20 hover:bg-white/30 text-white text-sm font-medium rounded-xl transition-colors">
                    <i class="fas fa-globe"></i> Kunjungi Website Kami
                </a>
            </div>
        @else
            <div class="space-y-3">
                @php
                    $colorMap = [
                        'blue' => 'bg-blue-500 hover:bg-blue-600', 'green' => 'bg-green-500 hover:bg-green-600',
                        'red' => 'bg-red-500 hover:bg-red-600', 'yellow' => 'bg-yellow-500 hover:bg-yellow-600',
                        'purple' => 'bg-purple-500 hover:bg-purple-600', 'pink' => 'bg-pink-500 hover:bg-pink-600',
                        'indigo' => 'bg-indigo-500 hover:bg-indigo-600', 'sky' => 'bg-sky-500 hover:bg-sky-600',
                        'emerald' => 'bg-emerald-500 hover:bg-emerald-600', 'amber' => 'bg-amber-500 hover:bg-amber-600',
                        'rose' => 'bg-rose-500 hover:bg-rose-600', 'teal' => 'bg-teal-500 hover:bg-teal-600',
                        'gray' => 'bg-gray-700 hover:bg-gray-800',
                    ];
                @endphp
                @foreach($links as $link)
                    @php $colorClass = $colorMap[$link->color] ?? 'bg-white hover:bg-gray-50 text-gray-800'; @endphp
                    @php $textWhite = $link->color ? 'text-white' : ''; @endphp
                    <a href="{{ $link->url }}"
                       @if($link->target_blank) target="_blank" rel="noopener" @endif
                       class="btn-link flex items-center gap-3 px-5 py-4 {{ $colorClass }} {{ $textWhite }} rounded-2xl shadow font-medium">
                        @if($link->icon)
                            <i class="{{ $link->icon }} text-lg w-6 text-center"></i>
                        @else
                            <i class="fas fa-link text-lg w-6 text-center"></i>
                        @endif
                        <span class="flex-1 text-sm">{{ $link->label }}</span>
                        @if($link->target_blank)
                            <i class="fas fa-external-link-alt text-xs opacity-60"></i>
                        @else
                            <i class="fas fa-chevron-right text-xs opacity-60"></i>
                        @endif
                    </a>
                @endforeach
            </div>
        @endif

        {{-- Footer --}}
        <div class="text-center mt-10 text-white/60 text-xs">
            <p>&copy; {{ date('Y') }} {{ config('app.name') }}</p>
        </div>
    </div>
</body>
</html>
