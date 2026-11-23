@extends('signup.layout')
@section('title', 'Pendaftaran Ditutup')
@section('robots', 'noindex')
@section('heading', 'Pendaftaran Online')
@section('subheading', 'Terima kasih atas minat Anda berlangganan.')

@section('content')
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6 sm:p-8 text-center">
    <div class="w-16 h-16 mx-auto rounded-full bg-amber-100 text-amber-600 flex items-center justify-center text-2xl mb-4">
        <i class="fas fa-door-closed"></i>
    </div>
    <h2 class="text-xl font-bold text-gray-900">Pendaftaran online sedang ditutup</h2>
    <p class="text-sm text-gray-600 mt-2">
        Untuk sementara pendaftaran melalui halaman ini belum dibuka. Silakan hubungi kami langsung
        untuk informasi pemasangan, atau coba lagi nanti.
    </p>
    <div class="mt-6 flex flex-col sm:flex-row gap-2 justify-center">
        @php $phone = setting('company_phone', ''); @endphp
        @if($phone)
        <a href="https://wa.me/{{ preg_replace('/^0/', '62', preg_replace('/\D/', '', $phone)) }}" target="_blank" rel="noopener" class="su-btn bg-green-600 text-white hover:bg-green-700">
            <i class="fab fa-whatsapp"></i> Hubungi via WhatsApp
        </a>
        @endif
        <a href="{{ route('signup.lookup') }}" class="su-btn su-btn-ghost"><i class="fas fa-magnifying-glass"></i> Cek status pendaftaran</a>
    </div>
</div>
@endsection
