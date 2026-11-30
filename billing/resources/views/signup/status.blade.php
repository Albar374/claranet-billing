@extends('signup.layout')
@section('title', 'Status Pendaftaran #' . $req->id)
@section('robots', 'noindex,nofollow')
@section('heading', 'Status Pendaftaran')
@section('subheading', 'Request #' . $req->id . ' · ' . $maskedName)

@php
    $icons = [
        'diterima'     => 'fa-inbox',
        'diverifikasi' => 'fa-user-check',
        'survei'       => 'fa-map-location-dot',
        'dijadwalkan'  => 'fa-calendar-check',
        'terpasang'    => 'fa-wifi',
        'ditolak'      => 'fa-circle-xmark',
    ];
    $hints = [
        'diterima'     => 'Pendaftaran Anda sudah masuk. Tim kami akan memverifikasi data dan menghubungi Anda melalui WhatsApp.',
        'diverifikasi' => 'Data Anda sudah diverifikasi. Berikutnya tim teknis akan mengecek lokasi pemasangan.',
        'survei'       => 'Survei lokasi sedang/telah dilakukan. Setelah itu pemasangan akan dijadwalkan.',
        'dijadwalkan'  => 'Pemasangan sudah dijadwalkan. Teknisi kami akan menghubungi Anda sebelum datang.',
        'terpasang'    => 'Selamat! Internet Anda sudah terpasang dan aktif. Silakan masuk ke Portal Pelanggan.',
        'ditolak'      => 'Mohon maaf, pendaftaran ini belum dapat kami proses. Silakan hubungi kami untuk informasi lebih lanjut.',
    ];
    $fmt = function (?string $iso) {
        if (!$iso) return null;
        try { return \Illuminate\Support\Carbon::parse($iso)->timezone(config('app.timezone'))->isoFormat('D MMM YYYY, HH:mm'); }
        catch (\Throwable) { return null; }
    };
    $lastIndex = count($timeline) - 1;
@endphp

@section('content')
<div class="space-y-4">
    {{-- Ringkasan --}}
    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5">
        <div class="flex items-start gap-3">
            <span class="w-11 h-11 rounded-xl flex items-center justify-center shrink-0 {{ $current === 'ditolak' ? 'bg-red-100 text-red-600' : ($current === 'terpasang' ? 'bg-green-100 text-green-600' : 'bg-purple-100 text-purple-600') }}">
                <i class="fas {{ $icons[$current] ?? 'fa-circle-info' }}"></i>
            </span>
            <div class="min-w-0">
                <p class="text-xs text-gray-400">Status saat ini</p>
                <p class="font-bold text-gray-900" data-current-stage="{{ $current }}">
                    {{ collect($timeline)->firstWhere('key', $current)['label'] ?? 'Diterima' }}
                </p>
                <p class="text-sm text-gray-600 mt-1">{{ $hints[$current] ?? '' }}</p>
            </div>
        </div>

        <dl class="grid grid-cols-2 gap-3 mt-4 pt-4 border-t border-gray-100 text-sm">
            <div>
                <dt class="text-xs text-gray-400">Nomor request</dt>
                <dd class="font-semibold text-gray-800">#{{ $req->id }}</dd>
            </div>
            <div>
                <dt class="text-xs text-gray-400">Tanggal daftar</dt>
                <dd class="text-gray-800">{{ $req->created_at?->isoFormat('D MMM YYYY') }}</dd>
            </div>
            <div>
                <dt class="text-xs text-gray-400">Paket</dt>
                <dd class="text-gray-800">{{ $req->package?->name ?? 'Dibantu tim kami' }}</dd>
            </div>
            @if($coverage)
            <div>
                <dt class="text-xs text-gray-400">Cek area</dt>
                <dd class="{{ ['tercover' => 'text-green-700', 'dekat' => 'text-amber-700'][$coverage['status']] ?? 'text-gray-700' }} font-medium">{{ $coverage['label'] }}</dd>
            </div>
            @endif
        </dl>
    </div>

    @include('features.booking.public._status-card'){{-- BOOKING JADWAL PEMASANGAN (hanya bila booking_enabled) --}}

    {{-- Timeline --}}
    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5">
        <h2 class="text-sm font-bold text-gray-800 mb-4"><i class="fas fa-route mr-1 text-purple-500"></i> Perjalanan pendaftaran</h2>
        <ol class="relative" id="su-timeline">
            @foreach($timeline as $i => $s)
            @php
                $isReject = $s['key'] === 'ditolak';
                $dotCls = $s['done']
                    ? ($isReject ? 'bg-red-500 text-white' : 'bg-green-500 text-white')
                    : 'bg-gray-100 text-gray-400 border border-gray-200';
                $isCurrent = $s['key'] === $current;
            @endphp
            <li class="flex gap-3 {{ $i < $lastIndex ? 'pb-5' : '' }} relative" data-stage="{{ $s['key'] }}" data-done="{{ $s['done'] ? '1' : '0' }}">
                @if($i < $lastIndex)
                <span class="absolute left-4 top-8 bottom-0 w-0.5 {{ $s['done'] && ($timeline[$i + 1]['done'] ?? false) ? 'bg-green-400' : 'bg-gray-200' }}" aria-hidden="true"></span>
                @endif
                <span class="relative z-10 w-8 h-8 rounded-full flex items-center justify-center shrink-0 text-xs {{ $dotCls }} {{ $isCurrent ? 'ring-4 ' . ($isReject ? 'ring-red-100' : 'ring-green-100') : '' }}">
                    <i class="fas {{ $s['done'] ? ($isReject ? 'fa-xmark' : 'fa-check') : ($icons[$s['key']] ?? 'fa-circle') }}"></i>
                </span>
                <div class="min-w-0 pt-1">
                    <p class="text-sm font-semibold {{ $s['done'] ? ($isReject ? 'text-red-700' : 'text-gray-900') : 'text-gray-400' }}">{{ $s['label'] }}</p>
                    @if($s['done'] && $fmt($s['at']))
                    <p class="text-xs text-gray-400">{{ $fmt($s['at']) }}</p>
                    @elseif(!$s['done'])
                    <p class="text-xs text-gray-300">Menunggu</p>
                    @endif
                </div>
            </li>
            @endforeach
        </ol>
    </div>

    @if($current === 'terpasang' && \Illuminate\Support\Facades\Route::has('pelanggan.login'))
    <a href="{{ route('pelanggan.login') }}" class="su-btn su-btn-primary w-full"><i class="fas fa-sign-in-alt"></i> Masuk Portal Pelanggan</a>
    @endif
    <p class="text-center text-xs text-gray-400">Simpan link halaman ini dan muat ulang kapan saja untuk melihat perkembangan terbaru.</p>
</div>
@endsection
