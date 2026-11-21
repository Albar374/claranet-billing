<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Link Pembayaran Tidak Valid — {{ setting('company_name', config('app.name')) }}</title>
    @include('partials.favicon')
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    @php $logoPath = setting('company_logo'); @endphp
</head>
<body class="bg-gradient-to-br from-rose-50 via-orange-50 to-amber-50 min-h-screen flex items-center justify-center p-4">
    <div class="bg-white rounded-3xl shadow-2xl max-w-md w-full p-8 text-center">

        {{-- Logo perusahaan --}}
        <div class="mb-6">
            @if($logoPath)
            <img src="{{ url('storage/' . $logoPath) }}" alt="Logo"
                 class="w-16 h-16 mx-auto rounded-2xl object-contain">
            @else
            <div class="w-16 h-16 mx-auto rounded-2xl bg-blue-500 flex items-center justify-center">
                <i class="fas fa-wifi text-white text-2xl"></i>
            </div>
            @endif
        </div>

        {{-- Ikon error --}}
        <div class="w-20 h-20 mx-auto rounded-full bg-rose-100 flex items-center justify-center mb-5">
            <i class="fas fa-link-slash text-rose-500 text-3xl"></i>
        </div>

        <h1 class="text-2xl font-bold text-gray-800 mb-2">Link Pembayaran Tidak Valid</h1>
        <p class="text-gray-500 text-sm mb-1">
            Maaf, link tagihan yang Anda buka <strong>tidak ditemukan</strong>,
            sudah <strong>kedaluwarsa</strong>, atau pernah <strong>dihapus admin</strong>.
        </p>
        <p class="text-gray-400 text-xs mb-6">
            Pastikan link yang Anda klik sesuai dengan yang dikirim via WhatsApp/email.
        </p>

        {{-- Info kontak --}}
        <div class="bg-gray-50 border border-gray-200 rounded-2xl p-4 text-left text-sm space-y-2 mb-6">
            <p class="font-semibold text-gray-700 mb-1"><i class="fas fa-circle-info text-blue-500 mr-1"></i> Yang bisa Anda lakukan:</p>
            <ul class="text-gray-600 text-xs space-y-1.5 list-disc list-inside">
                <li>Periksa kembali link yang Anda buka, mungkin ada karakter terpotong</li>
                <li>Buka link langsung dari pesan WhatsApp/email tagihan terbaru</li>
                <li>Login ke <a href="{{ url('/pelanggan-login') }}" class="text-blue-600 hover:underline font-medium">Portal Pelanggan</a> untuk lihat tagihan terkini</li>
                <li>Hubungi customer service kami jika masih bermasalah</li>
            </ul>
        </div>

        {{-- Tombol aksi --}}
        <div class="space-y-2">
            <a href="{{ url('/pelanggan-login') }}"
               class="block w-full bg-blue-600 hover:bg-blue-700 text-white font-semibold py-3 rounded-xl transition-colors">
                <i class="fas fa-arrow-right-to-bracket mr-2"></i>Buka Portal Pelanggan
            </a>
            @if(setting('company_phone'))
            <a href="https://wa.me/{{ preg_replace('/\D/', '', setting('company_phone')) }}" target="_blank"
               class="block w-full bg-green-600 hover:bg-green-700 text-white font-semibold py-3 rounded-xl transition-colors">
                <i class="fab fa-whatsapp mr-2"></i>Hubungi Customer Service
            </a>
            @endif
            <a href="{{ url('/') }}"
               class="block w-full bg-gray-100 hover:bg-gray-200 text-gray-700 font-medium py-3 rounded-xl transition-colors">
                <i class="fas fa-house mr-2"></i>Kembali ke Beranda
            </a>
        </div>

        @if(isset($token) && $token)
        <p class="text-[10px] text-gray-300 mt-6 font-mono break-all">Token: {{ $token }}</p>
        @endif
    </div>
</body>
</html>
