<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login Pelanggan — {{ setting('company_name', 'ISP Billing') }}</title>
    @php $favicon = brand_favicon_path(); @endphp
    @if($favicon)
    <link rel="icon" href="{{ storage_url($favicon) }}">
    <link rel="shortcut icon" href="{{ storage_url($favicon) }}">
    <link rel="apple-touch-icon" href="{{ storage_url($favicon) }}">
    @else
    <link rel="icon" href="{{ asset('favicon.ico') }}">
    @endif
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @if(($turnstileEnabled ?? false) && !empty($turnstileSiteKey ?? ''))
    {{-- Cloudflare Turnstile script — auto-render widget di element .cf-turnstile --}}
    <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
    @endif
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    @include('portal._theme')
</head>
<body class="min-h-screen bg-purple-600 flex items-center justify-center p-4 font-sans" style="background:linear-gradient(135deg,var(--pt-g2) 0%,var(--pt-g3) 50%,var(--pt-g4) 100%);">
@php $company = setting('company_name', 'ISP Billing'); $logo = brand_logo_path(); @endphp

<div class="w-full max-w-md">
    <div class="text-center mb-8">
        <a href="{{ route('landing') }}" class="inline-block">
            <div class="inline-flex w-20 h-20 bg-white shadow-lg rounded-2xl items-center justify-center mb-4 overflow-hidden">
                @if($logo)
                <img src="{{ storage_url($logo) }}" alt="{{ $company }}" class="w-full h-full object-contain p-2">
                @else
                <i class="fas fa-wifi text-white text-3xl"></i>
                @endif
            </div>
        </a>
        <h1 class="text-3xl font-bold text-white">{{ $company }}</h1>
        <p class="text-white opacity-90 mt-1">Portal Pelanggan</p>
    </div>

    <div class="bg-white rounded-2xl shadow-2xl p-8">
        <h2 class="text-lg font-bold text-gray-800 mb-4">Login Pelanggan</h2>

        @if(session('success'))
        <div class="mb-4 p-3 bg-purple-50 border border-purple-200 rounded-xl text-sm text-purple-700 flex items-center gap-2">
            <i class="fas fa-check-circle text-purple-500"></i> {{ session('success') }}
        </div>
        @endif
        @if(session('error'))
        <div class="mb-4 p-3 bg-red-50 border border-red-200 rounded-xl text-sm text-red-700 flex items-center gap-2">
            <i class="fas fa-exclamation-circle text-red-500"></i> {{ session('error') }}
        </div>
        @endif
        @if($errors->any())
        <div class="mb-4 p-3 bg-red-50 border border-red-200 rounded-xl text-sm text-red-700 flex items-center gap-2">
            <i class="fas fa-exclamation-circle text-red-500"></i> {{ $errors->first() }}
        </div>
        @endif

        {{-- Tab Selector --}}
        @php $activeTab = old('_tab', session('_login_tab', 'otp')); @endphp
        <div class="flex rounded-xl border border-gray-200 p-1 mb-6 bg-gray-50" id="loginTabs">
            <button type="button" onclick="switchTab('otp')" id="tab-otp"
                class="flex-1 py-2 px-3 rounded-lg text-xs font-semibold transition-all flex items-center justify-center gap-1.5
                    {{ $activeTab === 'otp' ? 'bg-white text-purple-700 shadow-sm' : 'text-gray-500 hover:text-gray-700' }}">
                <i class="fab fa-whatsapp"></i> Kode OTP WhatsApp
            </button>
            <button type="button" onclick="switchTab('direct')" id="tab-direct"
                class="flex-1 py-2 px-3 rounded-lg text-xs font-semibold transition-all flex items-center justify-center gap-1.5
                    {{ $activeTab === 'direct' ? 'bg-white text-purple-700 shadow-sm' : 'text-gray-500 hover:text-gray-700' }}">
                <i class="fas fa-lock"></i> Nomor HP & Password
            </button>
        </div>

        {{-- Form 1: Login via Password --}}
        <div id="form-direct" class="{{ $activeTab !== 'direct' ? 'hidden' : '' }}">
            <form method="POST" action="{{ route('pelanggan.login-direct') }}" class="space-y-4">
                @csrf
                <input type="hidden" name="_tab" value="direct">
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1.5">Nomor HP / WhatsApp</label>
                    <div class="relative">
                        <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                            <i class="fas fa-phone text-gray-400"></i>
                        </div>
                        <input type="text" name="phone" value="{{ old('phone') }}"
                               class="w-full pl-10 pr-4 py-3 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:border-transparent"
                               placeholder="Contoh: 08123456789">
                    </div>
                </div>
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1.5">Password</label>
                    <div class="relative">
                        <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                            <i class="fas fa-lock text-gray-400"></i>
                        </div>
                        <input type="password" name="password" id="passwordInput"
                               class="w-full pl-10 pr-10 py-3 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:border-transparent"
                               placeholder="Masukkan password">
                        <button type="button" onclick="togglePassword()" class="absolute inset-y-0 right-0 pr-3 flex items-center text-gray-400 hover:text-gray-600">
                            <i class="fas fa-eye" id="eyeIcon"></i>
                        </button>
                    </div>
                    <p class="text-xs text-gray-400 mt-1">Password diatur oleh admin. Jika belum punya, gunakan OTP WhatsApp.</p>
                </div>

                @if(($turnstileEnabled ?? false) && !empty($turnstileSiteKey ?? ''))
                <div class="flex justify-center">
                    <div class="cf-turnstile" data-sitekey="{{ $turnstileSiteKey }}" data-theme="light"></div>
                </div>
                @if($errors->has('cf-turnstile-response'))
                <p class="text-xs text-red-600 text-center">{{ $errors->first('cf-turnstile-response') }}</p>
                @endif
                @endif

                <button type="submit"
                        class="w-full bg-purple-600 hover:opacity-90 text-white font-semibold py-3 px-4 rounded-xl transition-colors text-sm flex items-center justify-center gap-2">
                    <i class="fas fa-sign-in-alt"></i> Masuk
                </button>
            </form>
        </div>

        {{-- Form 2: Login via OTP WhatsApp --}}
        <div id="form-otp" class="{{ $activeTab !== 'otp' ? 'hidden' : '' }}">
@php
    $capA = session('captcha_a', rand(1, 20));
    $capB = session('captcha_b', rand(1, 20));
    if (!session()->has('captcha_a')) {
        session(['captcha_a' => $capA, 'captcha_b' => $capB]);
    }
@endphp
            <form method="POST" action="{{ route('pelanggan.request-otp') }}" class="space-y-4">
                @csrf
                <input type="hidden" name="_tab" value="otp">
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1.5">Nomor WhatsApp</label>
                    <div class="relative">
                        <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                            <i class="fab fa-whatsapp text-purple-500"></i>
                        </div>
                        <input type="text" name="whatsapp" value="{{ old('whatsapp') }}"
                               class="w-full pl-10 pr-4 py-3 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:border-transparent"
                               placeholder="Contoh: 08123456789">
                    </div>
                    <p class="text-xs text-gray-400 mt-1.5">Masukkan nomor WhatsApp yang terdaftar sebagai pelanggan.</p>
                </div>
                @if(($turnstileEnabled ?? false) && !empty($turnstileSiteKey ?? ''))
                <div class="flex justify-center">
                    <div class="cf-turnstile" data-sitekey="{{ $turnstileSiteKey }}" data-theme="light"></div>
                </div>
                @if($errors->has('cf-turnstile-response'))
                <p class="text-xs text-red-600 text-center">{{ $errors->first('cf-turnstile-response') }}</p>
                @endif
                @else
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1.5">
                        <i class="fas fa-shield-halved text-purple-500 mr-1"></i>Verifikasi: Berapa hasil dari
                        <span class="font-bold text-purple-700">{{ $capA }} + {{ $capB }}</span>?
                    </label>
                    <input type="number" name="captcha_answer"
                           class="w-full px-4 py-3 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:border-transparent"
                           placeholder="Masukkan jawaban...">
                </div>
                @endif

                <button type="submit"
                        class="w-full bg-purple-600 hover:opacity-90 text-white font-semibold py-3 px-4 rounded-xl transition-colors text-sm flex items-center justify-center gap-2">
                    <i class="fab fa-whatsapp"></i> Kirim Kode OTP
                </button>
            </form>
        </div>

        {{-- Aplikasi Pelanggan (halaman publik /aplikasi) --}}
        <a href="{{ route('customer-app.download') }}"
           class="mt-5 flex items-center gap-3 p-3 rounded-xl border border-purple-200 bg-purple-50 hover:bg-purple-100 transition-colors">
            <span class="shrink-0 w-10 h-10 rounded-xl bg-purple-600 text-white flex items-center justify-center">
                <i class="fas fa-mobile-screen-button"></i>
            </span>
            <span class="flex-1 text-left">
                <span class="block text-sm font-semibold text-purple-700">Unduh Aplikasi Pelanggan</span>
                <span class="block text-xs text-gray-500">Cek tagihan, bayar & lapor gangguan dari HP</span>
            </span>
            <i class="fas fa-chevron-right text-purple-400 text-xs"></i>
        </a>

        @if(\Illuminate\Support\Facades\Route::has('signup.form') && \App\Services\Signup\SignupService::enabled())
        <p class="mt-4 text-center text-sm text-gray-500">
            Belum berlangganan?
            <a href="{{ route('signup.form') }}" class="font-semibold text-purple-600 hover:underline">Daftar online</a>
        </p>
        @endif

        <div class="mt-5 pt-5 border-t border-gray-100 text-center">
            <a href="{{ route('landing') }}" class="text-sm text-gray-400 hover:text-gray-600 transition-colors">
                <i class="fas fa-arrow-left mr-1"></i> Kembali ke Beranda
            </a>
        </div>

        <script>
        function switchTab(tab) {
            document.getElementById('form-direct').classList.toggle('hidden', tab !== 'direct');
            document.getElementById('form-otp').classList.toggle('hidden', tab !== 'otp');
            ['direct','otp'].forEach(t => {
                const btn = document.getElementById('tab-' + t);
                if (t === tab) {
                    btn.classList.add('bg-white','text-purple-700','shadow-sm');
                    btn.classList.remove('text-gray-500','hover:text-gray-700');
                } else {
                    btn.classList.remove('bg-white','text-purple-700','shadow-sm');
                    btn.classList.add('text-gray-500','hover:text-gray-700');
                }
            });
        }
        function togglePassword() {
            const input = document.getElementById('passwordInput');
            const icon  = document.getElementById('eyeIcon');
            if (input.type === 'password') {
                input.type = 'text';
                icon.classList.replace('fa-eye','fa-eye-slash');
            } else {
                input.type = 'password';
                icon.classList.replace('fa-eye-slash','fa-eye');
            }
        }
        </script>
    </div>

    <p class="text-center text-white opacity-60 text-xs mt-6">&copy; {{ date('Y') }} {{ $company }}</p>
</div>
</body>
</html>
