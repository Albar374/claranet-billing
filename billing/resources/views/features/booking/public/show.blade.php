@extends('signup.layout')
@section('title', 'Jadwal Pemasangan')
@section('robots', 'noindex,nofollow')
@section('heading', 'Jadwal Pemasangan')
@section('subheading', ($req ? 'Request #' . $req->id . ' · ' : '') . $maskedName)

@php
    $active = in_array($info['status'], ['booked', 'rescheduled'], true);
    $badge = [
        'booked'      => 'bg-green-100 text-green-700',
        'rescheduled' => 'bg-green-100 text-green-700',
        'cancelled'   => 'bg-red-100 text-red-700',
        'done'        => 'bg-blue-100 text-blue-700',
        'no_show'     => 'bg-amber-100 text-amber-700',
    ][$info['status']] ?? 'bg-gray-100 text-gray-600';
@endphp

@section('content')
<div class="space-y-4">
    @include('features.booking.public._flash')

    {{-- Ringkasan jadwal --}}
    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5" data-booking-status="{{ $info['status'] }}">
        <div class="flex items-start gap-3">
            <span class="w-11 h-11 rounded-xl flex items-center justify-center shrink-0 {{ $active ? 'bg-purple-100 text-purple-600' : 'bg-gray-100 text-gray-500' }}">
                <i class="fas {{ $info['status'] === 'cancelled' ? 'fa-calendar-xmark' : ($info['status'] === 'done' ? 'fa-wifi' : 'fa-calendar-check') }}"></i>
            </span>
            <div class="min-w-0 flex-1">
                <div class="flex flex-wrap items-center gap-2">
                    <p class="text-xs text-gray-400">Jadwal pemasangan</p>
                    <span class="inline-flex px-2 py-0.5 rounded-full text-[11px] font-semibold {{ $badge }}">{{ $info['status_label'] }}</span>
                </div>
                <p class="font-bold text-gray-900 mt-0.5 {{ $info['status'] === 'cancelled' ? 'line-through text-gray-500' : '' }}">{{ $info['label'] }}</p>
                @if($active)
                <p class="text-sm text-gray-600 mt-1">Teknisi kami akan menghubungi Anda melalui WhatsApp sebelum datang. Mohon pastikan ada yang di rumah pada jam tersebut.</p>
                @elseif($info['status'] === 'cancelled')
                <p class="text-sm text-gray-600 mt-1">Jadwal ini sudah dibatalkan.</p>
                @endif
            </div>
        </div>

        <dl class="grid grid-cols-2 gap-3 mt-4 pt-4 border-t border-gray-100 text-sm">
            @if($req)
            <div>
                <dt class="text-xs text-gray-400">Nomor request</dt>
                <dd class="font-semibold text-gray-800">#{{ $req->id }}</dd>
            </div>
            <div>
                <dt class="text-xs text-gray-400">Paket</dt>
                <dd class="text-gray-800">{{ $req->package?->name ?? 'Dibantu tim kami' }}</dd>
            </div>
            @endif
            <div>
                <dt class="text-xs text-gray-400">Diubah</dt>
                <dd class="text-gray-800">{{ $info['reschedule_count'] }} kali</dd>
            </div>
        </dl>
    </div>

    {{-- Ubah jadwal --}}
    @if($active)
    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5">
        <h2 class="text-sm font-bold text-gray-800 mb-1"><i class="fas fa-calendar-days mr-1 text-purple-500"></i> Ubah jadwal</h2>
        @if($changeNote)
        <p class="text-xs {{ $canChange ? 'text-gray-500' : 'text-amber-700' }} mb-3">{{ $changeNote }}</p>
        @endif
        @if($canChange)
        <form method="POST" action="{{ route('booking.public.reschedule', $b->token) }}" class="space-y-4" id="bk-reschedule">
            @csrf
            @include('features.booking.public._slots', ['days' => $days])
            @if(!empty($days))
            <button type="submit" class="su-btn su-btn-primary w-full"><i class="fas fa-rotate"></i> Simpan Jadwal Baru</button>
            @endif
        </form>
        @endif
    </div>
    @endif

    {{-- Batalkan --}}
    @if($canCancel)
    <details class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5">
        <summary class="text-sm font-bold text-red-600 cursor-pointer"><i class="fas fa-ban mr-1"></i> Batalkan jadwal</summary>
        <form method="POST" action="{{ route('booking.public.cancel', $b->token) }}" class="space-y-3 mt-3">
            @csrf
            <div>
                <label class="su-label" for="bk_reason">Alasan <span class="text-gray-400 font-normal">(opsional)</span></label>
                <textarea name="reason" id="bk_reason" rows="2" maxlength="255" class="su-input resize-none" placeholder="Mis. sedang di luar kota">{{ old('reason') }}</textarea>
            </div>
            <label class="flex items-start gap-2 text-sm text-gray-600">
                <input type="checkbox" name="confirm" value="1" class="mt-1">
                <span>Saya ingin membatalkan jadwal pemasangan ini.</span>
            </label>
            <button type="submit" class="su-btn w-full bg-red-600 text-white hover:bg-red-700"><i class="fas fa-ban"></i> Batalkan Jadwal</button>
        </form>
    </details>
    @endif

    @if($statusUrl)
    <a href="{{ $statusUrl }}" class="su-btn su-btn-ghost w-full"><i class="fas fa-route"></i> Lihat Status Pendaftaran</a>
    @endif
    <p class="text-center text-xs text-gray-400">Simpan link halaman ini untuk melihat atau mengubah jadwal pemasangan Anda.</p>
</div>
@endsection
