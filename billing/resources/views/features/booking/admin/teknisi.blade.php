@extends('layouts.staff-portal')
@section('title', 'Jadwal Pasang')
@section('header', 'Jadwal Pasang')

@use('App\Support\Features\Booking\InstallBooking')
@section('content')
<div class="space-y-4">
    <div>
        <h1 class="text-xl font-bold text-gray-800">Jadwal Pasang</h1>
        <p class="text-gray-500 text-sm">Jadwal pemasangan yang ditugaskan ke Anda / tim Anda.</p>
    </div>

    <div class="flex items-center justify-between gap-2">
        <a href="{{ route('teknisi.booking.index', ['date' => $date->copy()->subDay()->toDateString()]) }}" class="px-3 py-1.5 text-sm rounded-lg border border-gray-200 bg-white"><i class="fas fa-chevron-left"></i></a>
        <p class="font-semibold text-gray-800">{{ InstallBooking::dateLabel($date->toDateString()) }}</p>
        <a href="{{ route('teknisi.booking.index', ['date' => $date->copy()->addDay()->toDateString()]) }}" class="px-3 py-1.5 text-sm rounded-lg border border-gray-200 bg-white"><i class="fas fa-chevron-right"></i></a>
    </div>

    <div class="bg-white rounded-xl border border-gray-100 shadow-sm divide-y divide-gray-100">
        @forelse($bookings as $b)
        @php $req = $b->installationRequest; @endphp
        <div class="px-4 py-3 space-y-1">
            <div class="flex items-center justify-between gap-2">
                <p class="font-semibold text-gray-800">{{ $b->timeLabel() }} · {{ $b->customer_name ?: ($req?->name ?? '-') }}</p>
                @include('features.booking.admin._status', ['booking' => $b])
            </div>
            <p class="text-xs text-gray-500">{{ $req?->address }}</p>
            <p class="text-xs text-gray-500">
                <a href="https://wa.me/{{ preg_replace('/\D+/', '', (string) $b->customer_phone) }}" target="_blank" class="text-green-600"><i class="fab fa-whatsapp"></i> {{ $b->customer_phone }}</a>
                @if($req?->maps_pin)
                · <a href="https://www.google.com/maps?q={{ urlencode($req->maps_pin) }}" target="_blank" class="text-blue-600"><i class="fas fa-location-dot"></i> Peta</a>
                @endif
            </p>
            @if($b->isActive())
            <form method="POST" action="{{ route('teknisi.booking.done', $b->id) }}" onsubmit="return confirm('Tandai pemasangan ini selesai?')">
                @csrf
                <button class="mt-1 px-3 py-1.5 text-xs rounded-lg bg-green-600 text-white"><i class="fas fa-check"></i> Selesai Dipasang</button>
            </form>
            @endif
        </div>
        @empty
        <p class="px-4 py-8 text-center text-sm text-gray-400">Tidak ada jadwal pemasangan di tanggal ini.</p>
        @endforelse
    </div>

    @if($upcoming->isNotEmpty())
    <div>
        <h2 class="text-sm font-semibold text-gray-600 mb-2">7 hari ke depan</h2>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm divide-y divide-gray-100">
            @foreach($upcoming as $d => $n)
            <a href="{{ route('teknisi.booking.index', ['date' => $d]) }}" class="flex items-center justify-between px-4 py-2.5 text-sm hover:bg-gray-50">
                <span>{{ InstallBooking::dateLabel($d) }}</span><span class="text-gray-500">{{ $n }} jadwal</span>
            </a>
            @endforeach
        </div>
    </div>
    @endif
</div>
@endsection
