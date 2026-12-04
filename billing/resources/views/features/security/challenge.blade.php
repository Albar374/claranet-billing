<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="referrer" content="no-referrer">
    <title>Verifikasi 2 Langkah - {{ setting('company_name', 'ISP Billing System') }}</title>
    @include('partials.favicon')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
</head>
@php $loginTheme = setting('admin_theme', 'tailwind'); @endphp
@if($loginTheme === 'modernize')
<body class="min-h-screen flex items-center justify-center p-4 font-sans"
      style="background:#f6f9fc center/cover no-repeat url('{{ asset('modernize/backgrounds/login-bg.svg') }}')">
@else
<body class="min-h-screen bg-gradient-to-br from-blue-600 via-blue-700 to-gray-900 flex items-center justify-center p-4 font-sans">
@endif
<div class="w-full max-w-md">
    <div class="bg-white rounded-2xl shadow-2xl p-8">
        <div class="flex items-center gap-3 mb-5">
            <div class="w-11 h-11 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center text-lg"><i class="fas fa-shield-halved"></i></div>
            <div>
                <h2 class="text-lg font-bold text-gray-800">{{ $mode === 'enroll' ? 'Aktifkan Verifikasi 2 Langkah' : 'Verifikasi 2 Langkah' }}</h2>
                <p class="text-xs text-gray-500">Halo, {{ $userName }}</p>
            </div>
        </div>

        @if($errors->any())
        <div class="mb-4 p-3 bg-red-50 border border-red-200 rounded-lg text-sm text-red-700 flex items-center gap-2">
            <i class="fas fa-exclamation-circle text-red-500"></i> {{ $errors->first() }}
        </div>
        @endif
        @if(session('otp_error'))
        <div class="mb-4 p-3 bg-amber-50 border border-amber-200 rounded-lg text-sm text-amber-800 flex items-center gap-2">
            <i class="fas fa-triangle-exclamation"></i> {{ session('otp_error') }}
        </div>
        @elseif(session('info'))
        <div class="mb-4 p-3 bg-blue-50 border border-blue-200 rounded-lg text-sm text-blue-700 flex items-center gap-2">
            <i class="fas fa-circle-info"></i> {{ session('info') }}
        </div>
        @endif

        @if($mode === 'challenge')
            <p class="text-sm text-gray-600 mb-4">
                @if($method === 'wa')
                    Masukkan kode 6 digit yang dikirim ke WhatsApp {{ $maskedPhone }}.
                @else
                    Buka aplikasi authenticator (Google Authenticator, Authy, dll.) lalu masukkan kode 6 digit.
                @endif
                Bisa juga memakai salah satu <b>kode pemulihan</b>.
            </p>
            <form method="POST" action="{{ route('login.2fa.verify') }}" class="space-y-4">
                @csrf
                <input type="text" name="code" inputmode="text" autocomplete="one-time-code" maxlength="32" required autofocus
                       class="w-full px-4 py-3 border border-gray-300 rounded-xl text-center text-lg tracking-widest focus:outline-none focus:ring-2 focus:ring-blue-500"
                       placeholder="123456">
                @if($rememberDays > 0)
                <label class="flex items-center gap-2 text-sm text-gray-600">
                    <input type="checkbox" name="remember_device" value="1" class="w-4 h-4 rounded border-gray-300">
                    Percayai perangkat ini selama {{ $rememberDays }} hari
                </label>
                @endif
                <button type="submit" class="w-full bg-blue-600 hover:bg-blue-700 text-white font-semibold py-3 rounded-xl text-sm">
                    <i class="fas fa-check mr-1"></i> Verifikasi
                </button>
            </form>
            @if($canWa)
            <form method="POST" action="{{ route('login.2fa.send') }}" class="mt-3">
                @csrf
                <button type="submit" class="w-full border border-gray-300 hover:bg-gray-50 text-gray-700 font-semibold py-2.5 rounded-xl text-sm">
                    <i class="fab fa-whatsapp text-green-600 mr-1"></i> Kirim kode via WhatsApp
                </button>
            </form>
            @endif
        @else
            <p class="text-sm text-gray-600 mb-4">Akun Anda <b>wajib</b> memakai verifikasi 2 langkah. Aktifkan sekarang untuk melanjutkan login.</p>
            <div class="border border-gray-100 rounded-xl p-4 mb-4">
                <p class="text-sm font-semibold text-gray-700 mb-2"><i class="fas fa-mobile-screen mr-1 text-blue-500"></i> Aplikasi authenticator</p>
                <ol class="text-xs text-gray-600 list-decimal ml-4 space-y-1 mb-3">
                    <li>Pasang Google Authenticator / Microsoft Authenticator / Authy di HP.</li>
                    <li>Pindai QR di bawah, atau masukkan kunci secara manual.</li>
                    <li>Ketik kode 6 digit yang muncul.</li>
                </ol>
                @if($qr)
                <div class="flex justify-center mb-2"><img src="{{ $qr }}" alt="QR 2FA" class="w-44 h-44"></div>
                @endif
                <div class="text-center text-xs text-gray-500">Kunci manual:</div>
                <div class="text-center font-mono text-sm tracking-wider break-all select-all bg-gray-50 rounded-lg px-2 py-1">{{ trim(chunk_split($secret, 4, ' ')) }}</div>
                @unless($qr)
                <div class="mt-2 text-[11px] text-gray-400 break-all select-all">{{ $otpauthUrl }}</div>
                @endunless
                <form method="POST" action="{{ route('login.2fa.setup.confirm') }}" class="mt-3 flex gap-2">
                    @csrf
                    <input type="hidden" name="method" value="totp">
                    <input type="text" name="code" inputmode="numeric" maxlength="6" required autocomplete="one-time-code"
                           class="flex-1 px-3 py-2.5 border border-gray-300 rounded-xl text-center tracking-widest" placeholder="123456">
                    <button type="submit" class="px-4 bg-blue-600 hover:bg-blue-700 text-white font-semibold rounded-xl text-sm">Aktifkan</button>
                </form>
            </div>
            @if($canWa)
            <div class="border border-gray-100 rounded-xl p-4">
                <p class="text-sm font-semibold text-gray-700 mb-2"><i class="fab fa-whatsapp mr-1 text-green-600"></i> Atau lewat WhatsApp ({{ $maskedPhone }})</p>
                <form method="POST" action="{{ route('login.2fa.setup.send') }}">
                    @csrf
                    <button type="submit" class="w-full border border-gray-300 hover:bg-gray-50 text-gray-700 font-semibold py-2 rounded-xl text-sm">Kirim kode</button>
                </form>
                <form method="POST" action="{{ route('login.2fa.setup.confirm') }}" class="mt-2 flex gap-2">
                    @csrf
                    <input type="hidden" name="method" value="wa">
                    <input type="text" name="code" inputmode="numeric" maxlength="6" required
                           class="flex-1 px-3 py-2.5 border border-gray-300 rounded-xl text-center tracking-widest" placeholder="Kode WA">
                    <button type="submit" class="px-4 bg-green-600 hover:bg-green-700 text-white font-semibold rounded-xl text-sm">Aktifkan</button>
                </form>
            </div>
            @endif
        @endif

        <form method="POST" action="{{ route('login.2fa.cancel') }}" class="mt-5 text-center">
            @csrf
            <button type="submit" class="text-xs text-gray-500 hover:text-gray-700 underline">Batal &amp; kembali ke halaman login</button>
        </form>
        <p class="mt-3 text-center text-[11px] text-gray-400">Tidak bisa mengakses kode? Hubungi Administrator untuk reset 2FA.</p>
    </div>
</div>
</body>
</html>
