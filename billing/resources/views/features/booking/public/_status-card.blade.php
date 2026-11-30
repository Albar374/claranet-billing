{{-- BOOKING JADWAL PEMASANGAN: kartu jadwal di halaman status /daftar/status/{token}. Tidak tampil bila booking_enabled mati. --}}
@php
    $bkCard = null;
    if (\App\Http\Controllers\Features\BookingPublicController::active() && \Illuminate\Support\Facades\Route::has('booking.public.show')) {
        try {
            $bkBooking = \App\Support\Features\Booking\BookingNotifier::forRequest($req);
            if ($bkBooking && !empty($bkBooking->token)) {
                $bkCard = ['mode' => 'booked', 'info' => \App\Support\Features\Booking\BookingNotifier::info($bkBooking),
                           'url' => route('booking.public.show', $bkBooking->token)];
            } elseif (!\App\Http\Controllers\Features\BookingPublicController::pickBlocked($req) && !empty($req->track_token)) {
                $bkCard = ['mode' => 'pick', 'url' => route('booking.public.pick', $req->track_token)];
            }
        } catch (\Throwable $e) {
            $bkCard = null;
        }
    }
@endphp
@if(session('error'))
<div class="rounded-xl bg-red-50 border border-red-200 text-red-700 px-4 py-3 text-sm"><i class="fas fa-exclamation-circle mr-1"></i> {{ session('error') }}</div>
@endif
@if($bkCard)
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5" id="bk-status-card">
    <div class="flex items-start gap-3">
        <span class="w-11 h-11 rounded-xl flex items-center justify-center shrink-0 bg-purple-100 text-purple-600"><i class="fas fa-calendar-check"></i></span>
        <div class="min-w-0 flex-1">
            @if($bkCard['mode'] === 'booked')
            <p class="text-xs text-gray-400">Jadwal pemasangan</p>
            <p class="font-bold text-gray-900">{{ $bkCard['info']['label'] }}</p>
            <p class="text-xs text-gray-500 mt-0.5">{{ $bkCard['info']['status_label'] }}</p>
            @else
            <p class="font-bold text-gray-900">Pilih jadwal pemasangan</p>
            <p class="text-sm text-gray-600 mt-0.5">Tentukan sendiri tanggal & jam teknisi datang ke rumah Anda.</p>
            @endif
        </div>
    </div>
    <a href="{{ $bkCard['url'] }}" class="su-btn su-btn-primary w-full mt-4">
        <i class="fas {{ $bkCard['mode'] === 'booked' ? 'fa-calendar-days' : 'fa-calendar-plus' }}"></i>
        {{ $bkCard['mode'] === 'booked' ? 'Lihat / Ubah Jadwal' : 'Pilih Jadwal' }}
    </a>
</div>
@endif
