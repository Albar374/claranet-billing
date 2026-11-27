<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - {{ setting('company_name', 'ISP Billing System') }}</title>
    @include('partials.favicon')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    @if($turnstileEnabled)
    <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
    @endif
</head>
@php $loginTheme = setting('admin_theme', 'tailwind'); @endphp
@if($loginTheme === 'modernize')
<body class="min-h-screen flex items-center justify-center p-4 font-sans"
      style="background:#f6f9fc center/cover no-repeat url('{{ asset('modernize/backgrounds/login-bg.svg') }}')">
@else
<body class="min-h-screen bg-gradient-to-br from-blue-600 via-blue-700 to-gray-900 flex items-center justify-center p-4 font-sans">
@endif
<div class="w-full max-w-md">
    <!-- Logo -->
    @php $appLogo = brand_logo_path(); $companyName = setting('company_name', 'ISP Billing'); @endphp
    <div class="text-center mb-8">
        <div class="inline-flex w-20 h-20 bg-white shadow-lg rounded-2xl items-center justify-center mb-4 overflow-hidden">
            @if($appLogo)
            <img src="{{ storage_url($appLogo) }}" alt="{{ $companyName }}" class="w-full h-full object-contain p-2">
            @else
            <i class="fas fa-wifi text-white text-3xl"></i>
            @endif
        </div>
        <h1 class="text-3xl font-bold text-white">{{ $companyName }}</h1>
        <p class="text-blue-200 mt-1">Sistem Manajemen Billing ISP</p>
    </div>

    <div class="bg-white rounded-2xl shadow-2xl p-8">
        <h2 class="text-xl font-bold text-gray-800 mb-6">Masuk ke Sistem</h2>

        @if(isset($licenseStatus) && !($licenseStatus['valid'] ?? false))
        <div class="mb-4 p-3 bg-red-50 border border-red-200 rounded-lg text-sm text-red-700 flex items-start gap-2">
            <i class="fas fa-ban text-red-500 mt-0.5"></i>
            <div>
                <div class="font-semibold">Lisensi aplikasi tidak aktif</div>
                <div>{{ $licenseStatus['message'] ?? 'Token GitHub lisensi tidak valid.' }}</div>
                <div class="mt-1 text-xs text-red-600">Setelah login, akses aplikasi akan dikunci dan Anda hanya dapat membuka halaman Info Aplikasi untuk memperbarui token lisensi.</div>
            </div>
        </div>
        @endif

        @if($errors->any())
        <div class="mb-4 p-3 bg-red-50 border border-red-200 rounded-lg text-sm text-red-700 flex items-center gap-2">
            <i class="fas fa-exclamation-circle text-red-500"></i>
            {{ $errors->first() }}
        </div>
        @elseif(session('info'))
        <div class="mb-4 p-3 bg-blue-50 border border-blue-200 rounded-lg text-sm text-blue-700 flex items-center gap-2">
            <i class="fas fa-circle-info text-blue-500"></i>
            {{ session('info') }}
        </div>
        @endif

        <form method="POST" action="{{ route('login') }}" class="space-y-5">
            @csrf
            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Username / Email</label>
                <div class="relative">
                    <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                        <i class="fas fa-user text-gray-400"></i>
                    </div>
                    <input type="text" name="login" value="{{ old('login') }}"
                           class="w-full pl-10 pr-4 py-3 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                           placeholder="Masukkan username atau email" required autofocus>
                </div>
            </div>
            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Password</label>
                <div class="relative">
                    <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                        <i class="fas fa-lock text-gray-400"></i>
                    </div>
                    <input type="password" name="password" id="passwordField"
                           class="w-full pl-10 pr-12 py-3 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                           placeholder="Masukkan password" required>
                    <button type="button" onclick="togglePwd()" class="absolute inset-y-0 right-0 pr-3 flex items-center text-gray-400 hover:text-gray-600">
                        <i class="fas fa-eye" id="eyeIcon"></i>
                    </button>
                </div>
            </div>
            {{-- Verifikasi: Turnstile atau Captcha Matematika --}}
            @if($turnstileEnabled)
            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Verifikasi</label>
                <div class="cf-turnstile" data-sitekey="{{ $turnstileSiteKey }}" data-theme="light"></div>
                @error('cf-turnstile-response')
                <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                @enderror
            </div>
            @else
            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">
                    Verifikasi: berapa hasil dari
                    <span class="text-blue-600 font-bold">{{ session('captcha_a', 0) }} + {{ session('captcha_b', 0) }}</span>?
                </label>
                <input type="number" name="captcha" value="{{ old('captcha') }}"
                       class="w-full px-4 py-3 border {{ $errors->has('captcha') ? 'border-red-400 bg-red-50' : 'border-gray-300' }} rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                       placeholder="Masukkan jawaban" required autocomplete="off">
                @error('captcha')
                <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                @enderror
            </div>
            @endif

            <div class="flex items-center">
                <input type="checkbox" name="remember" id="remember" class="w-4 h-4 text-blue-600 rounded border-gray-300">
                <label for="remember" class="ml-2 text-sm text-gray-600">Ingat saya</label>
            </div>
            <button type="submit" class="w-full bg-blue-600 hover:bg-blue-700 text-white font-semibold py-3 px-4 rounded-xl transition-colors text-sm flex items-center justify-center gap-2">
                <i class="fas fa-sign-in-alt"></i> Masuk
            </button>
        </form>

        @if(\App\Http\Controllers\StaffAppController::available())
        <div class="mt-6 pt-6 border-t border-gray-100">
            <a href="{{ route('staff-app.download') }}"
               class="w-full border border-gray-300 hover:bg-gray-50 text-gray-700 font-semibold py-3 px-4 rounded-xl transition-colors text-sm flex items-center justify-center gap-2">
                <i class="fab fa-android text-green-600 text-base"></i> Download Aplikasi {{ staff_app_name() }} (Android)
            </a>
            <p class="mt-2 text-center text-xs text-gray-500">Portal teknisi, absensi wajah &amp; HR — login dengan akun yang sama.</p>
        </div>
        @endif
    </div>

    <p class="text-center text-blue-200 text-xs mt-6">&copy; {{ date('Y') }} {{ setting('company_name', 'ISP Billing') }}</p>
</div>
<script>
function togglePwd() {
    const f = document.getElementById('passwordField');
    const i = document.getElementById('eyeIcon');
    f.type = f.type === 'password' ? 'text' : 'password';
    i.className = f.type === 'password' ? 'fas fa-eye' : 'fas fa-eye-slash';
}
</script>
</body>
</html>
