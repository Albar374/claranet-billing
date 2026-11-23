@extends('signup.layout')
@section('title', 'Cek Status Pendaftaran')
@section('robots', 'noindex')
@section('heading', 'Cek Status Pendaftaran')
@section('subheading', 'Masukkan nomor WhatsApp dan nomor request yang Anda terima saat mendaftar.')

@section('content')
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5 sm:p-6">
    @if(session('error'))
    <div class="mb-4 px-4 py-3 rounded-xl text-sm bg-red-50 border border-red-200 text-red-700">
        <i class="fas fa-exclamation-circle mr-1"></i> {{ session('error') }}
    </div>
    @endif
    @if($errors->any())
    <div class="mb-4 px-4 py-3 rounded-xl text-sm bg-red-50 border border-red-200 text-red-700">
        @foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach
    </div>
    @endif

    <form method="POST" action="{{ route('signup.lookup.submit') }}" class="space-y-4">
        @csrf
        <div>
            <label class="su-label" for="lk_whatsapp">Nomor WhatsApp</label>
            <input type="tel" name="whatsapp" id="lk_whatsapp" value="{{ old('whatsapp') }}" maxlength="20" required inputmode="tel" class="su-input" placeholder="08xxxxxxxxxx">
        </div>
        <div>
            <label class="su-label" for="lk_number">Nomor request</label>
            <input type="text" name="request_number" id="lk_number" value="{{ old('request_number') }}" maxlength="20" required class="su-input" placeholder="Contoh: #1234">
            <p class="text-xs text-gray-400 mt-1">Nomor request tercantum di pesan WhatsApp konfirmasi atau halaman sukses pendaftaran.</p>
        </div>
        <button type="submit" class="su-btn su-btn-primary w-full"><i class="fas fa-magnifying-glass"></i> Cek Status</button>
    </form>

    @if(\App\Services\Signup\SignupService::enabled())
    <p class="text-center text-sm text-gray-500 mt-5">
        Belum mendaftar? <a href="{{ route('signup.form') }}" class="font-semibold text-purple-600 hover:underline">Daftar online sekarang</a>
    </p>
    @endif
</div>
@endsection
