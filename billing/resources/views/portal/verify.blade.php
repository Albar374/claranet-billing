<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verifikasi OTP — {{ setting('company_name', 'ISP Billing') }}</title>
    @include('partials.favicon')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        .otp-input { letter-spacing: .35em; font-size: 1.5rem; font-weight: 700; text-align: center; }
    </style>
    @include('portal._theme')
</head>
<body class="min-h-screen bg-purple-600 flex items-center justify-center p-4 font-sans" style="background:linear-gradient(135deg,var(--pt-g2) 0%,var(--pt-g3) 50%,var(--pt-g4) 100%);">
@php $company = setting('company_name', 'ISP Billing'); $logo = brand_logo_path(); @endphp

<div class="w-full max-w-md">
    <div class="text-center mb-8">
        <div class="inline-flex w-20 h-20 bg-white shadow-lg rounded-2xl items-center justify-center mb-4 overflow-hidden">
            @if($logo)
            <img src="{{ storage_url($logo) }}" alt="{{ $company }}" class="w-full h-full object-contain p-2">
            @else
            <i class="fas fa-wifi text-white text-3xl"></i>
            @endif
        </div>
        <h1 class="text-3xl font-bold text-white">{{ $company }}</h1>
        <p class="text-white opacity-90 mt-1">Verifikasi OTP</p>
    </div>

    <div class="bg-white rounded-2xl shadow-2xl p-8">
        <div class="text-center mb-6">
            <div class="w-16 h-16 bg-purple-100 rounded-2xl flex items-center justify-center mx-auto mb-4">
                <i class="fas fa-shield-alt text-purple-600 text-2xl"></i>
            </div>
            <h2 class="text-lg font-bold text-gray-800">Masukkan Kode OTP</h2>
            <p class="text-sm text-gray-500 mt-1">
                Kode 6 digit telah dikirim ke WhatsApp
                @if(session('otp_name'))
                <strong class="text-gray-700">{{ session('otp_name') }}</strong>
                @endif
            </p>
            <p class="text-xs text-gray-400 mt-1">Berlaku selama <strong>5 menit</strong></p>
        </div>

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

        <form method="POST" action="{{ route('pelanggan.verify.post') }}" class="space-y-5">
            @csrf
            <div>
                <input type="text" name="otp" maxlength="6" inputmode="numeric" pattern="[0-9]*"
                       class="otp-input w-full px-4 py-4 border-2 border-gray-200 rounded-xl focus:outline-none focus:border-purple-500 focus:ring-2 transition-all"
                       placeholder="• • • • • •" required autofocus autocomplete="one-time-code">
            </div>

            <button type="submit"
                    class="w-full bg-purple-600 hover:opacity-90 text-white font-semibold py-3 px-4 rounded-xl transition-colors text-sm flex items-center justify-center gap-2">
                <i class="fas fa-check-circle"></i> Verifikasi & Masuk
            </button>
        </form>

        <div class="mt-5 pt-5 border-t border-gray-100 text-center space-y-2">
            <a href="{{ route('pelanggan.login') }}" class="text-sm text-purple-600 hover:text-purple-700 font-medium">
                <i class="fas fa-redo-alt mr-1"></i> Kirim Ulang OTP
            </a>
            <div>
                <a href="{{ route('landing') }}" class="text-sm text-gray-400 hover:text-gray-600">
                    <i class="fas fa-arrow-left mr-1"></i> Kembali ke Beranda
                </a>
            </div>
        </div>
    </div>

    <p class="text-center text-white opacity-60 text-xs mt-6">&copy; {{ date('Y') }} {{ $company }}</p>
</div>
<script>
// Auto-format OTP input
document.querySelector('[name="otp"]').addEventListener('input', function() {
    this.value = this.value.replace(/\D/g, '').slice(0, 6);
});
</script>
</body>
</html>
