@extends('signup.layout')
@section('title', 'Pilih Jadwal Pemasangan')
@section('robots', 'noindex,nofollow')
@section('heading', 'Pilih Jadwal Pemasangan')
@section('subheading', 'Request #' . $req->id . ' · ' . $maskedName)

@section('content')
<div class="space-y-4">
    @include('features.booking.public._flash')

    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5">
        <h2 class="text-sm font-bold text-gray-800 mb-1"><i class="fas fa-calendar-days mr-1 text-purple-500"></i> Kapan teknisi boleh datang?</h2>
        <p class="text-xs text-gray-500 mb-4">Pilih tanggal & jam yang paling nyaman. Konfirmasi jadwal kami kirim via WhatsApp, dan jadwal masih bisa diubah lewat link yang kami kirim.</p>

        <form method="POST" action="{{ route('booking.public.pick.submit', $track) }}" class="space-y-4" id="bk-pick">
            @csrf
            @include('features.booking.public._slots', ['days' => $days])
            @if(!empty($days))
            <button type="submit" class="su-btn su-btn-primary w-full"><i class="fas fa-calendar-check"></i> Simpan Jadwal</button>
            @endif
        </form>
    </div>

    <a href="{{ route('signup.status', $track) }}" class="su-btn su-btn-ghost w-full"><i class="fas fa-arrow-left"></i> Kembali ke Status Pendaftaran</a>
</div>
@endsection
