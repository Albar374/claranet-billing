@extends('layouts.app')
@section('title', 'Detail Jadwal Pemasangan')
@section('breadcrumb')
<a href="{{ route('booking.index', ['date' => $b->booking_date->toDateString()]) }}" class="text-gray-400 hover:text-gray-600"><i class="fas fa-calendar-plus mr-1"></i> Jadwal Pemasangan</a>
<span class="text-gray-300 mx-1">/</span><span class="text-gray-600">#{{ $b->id }}</span>
@endsection

@use('App\Support\Features\Booking\InstallBooking')
@section('content')
@php
    $inp = 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500';
    $req = $b->installationRequest;
@endphp
<div class="space-y-5 max-w-5xl">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">{{ $b->customer_name ?: ($req?->name ?? '-') }}</h1>
            <p class="text-gray-600 mt-1"><i class="fas fa-calendar-day mr-1 text-blue-500"></i> {{ $b->scheduleLabel() }} &nbsp; @include('features.booking.admin._status', ['booking' => $b])</p>
        </div>
        @if($canManage && $b->isActive())
        <div class="flex gap-2">
            <form method="POST" action="{{ route('booking.done.update', $b->id) }}" onsubmit="return confirm('Tandai pemasangan ini selesai?')">
                @csrf
                <button class="inline-flex items-center gap-1.5 px-3 py-2 text-sm rounded-xl bg-green-600 text-white hover:bg-green-700"><i class="fas fa-check"></i> Selesai Dipasang</button>
            </form>
            <form method="POST" action="{{ route('booking.no-show.update', $b->id) }}" onsubmit="return confirm('Tandai pelanggan tidak hadir / tidak di tempat?')">
                @csrf
                <button class="inline-flex items-center gap-1.5 px-3 py-2 text-sm rounded-xl bg-red-50 text-red-600 border border-red-200 hover:bg-red-100"><i class="fas fa-user-xmark"></i> Tidak Hadir</button>
            </form>
        </div>
        @endif
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5">
            <h2 class="font-semibold text-gray-800 mb-3"><i class="fas fa-circle-info text-blue-500 mr-1"></i> Detail</h2>
            <dl class="grid grid-cols-3 gap-y-2 text-sm">
                <dt class="text-gray-500">Request</dt>
                <dd class="col-span-2">
                    @if($req && \Illuminate\Support\Facades\Route::has('installation-requests.show'))
                    <a href="{{ route('installation-requests.show', $req->id) }}" class="text-blue-600 hover:underline">#{{ $req->id }} — {{ $req->name }}</a>
                    @else #{{ $b->installation_request_id }} @endif
                </dd>
                <dt class="text-gray-500">WhatsApp</dt><dd class="col-span-2">{{ $b->customer_phone ?: ($req?->whatsapp ?? '-') }}</dd>
                <dt class="text-gray-500">Alamat</dt><dd class="col-span-2">{{ $req?->address ?? '-' }}</dd>
                <dt class="text-gray-500">Paket</dt><dd class="col-span-2">{{ $req?->package?->name ?? '-' }}</dd>
                <dt class="text-gray-500">Area</dt><dd class="col-span-2">{{ $b->zone_id ? (InstallBooking::zoneNames()[$b->zone_id] ?? '#' . $b->zone_id) : '-' }}</dd>
                <dt class="text-gray-500">Teknisi / Tim</dt><dd class="col-span-2">{{ $b->assigneeLabel() }}</dd>
                <dt class="text-gray-500">Sumber</dt><dd class="col-span-2">{{ $b->sourceLabel() }} · dibuat {{ $b->created_at?->format('d/m/Y H:i') }}</dd>
                <dt class="text-gray-500">Ubah jadwal</dt><dd class="col-span-2">{{ (int) $b->reschedule_count }}x @if($b->rescheduled_at)(terakhir {{ $b->rescheduled_at->format('d/m/Y H:i') }} oleh {{ $b->rescheduled_by === 'customer' ? 'pelanggan' : $b->rescheduled_by }})@endif</dd>
                @if($b->status === 'cancelled')
                <dt class="text-gray-500">Dibatalkan</dt><dd class="col-span-2">{{ $b->cancelled_at?->format('d/m/Y H:i') }} oleh {{ $b->cancelled_by === 'customer' ? 'pelanggan' : $b->cancelled_by }}{{ $b->cancel_reason ? ' — ' . $b->cancel_reason : '' }}</dd>
                @endif
                @if($b->status === 'done')
                <dt class="text-gray-500">Selesai</dt><dd class="col-span-2">{{ $b->done_at?->format('d/m/Y H:i') }} {{ $b->doneByUser?->name ? '· ' . $b->doneByUser->name : '' }}</dd>
                @endif
                @if($b->status === 'no_show')
                <dt class="text-gray-500">Tidak hadir</dt><dd class="col-span-2">{{ $b->no_show_at?->format('d/m/Y H:i') }}</dd>
                @endif
                @if($b->notes)
                <dt class="text-gray-500">Catatan</dt><dd class="col-span-2 whitespace-pre-line">{{ $b->notes }}</dd>
                @endif
                @if($hasPublic)
                <dt class="text-gray-500">Link pelanggan</dt>
                <dd class="col-span-2"><a href="{{ $selfUrl }}" target="_blank" class="text-blue-600 hover:underline break-all">{{ $selfUrl }}</a></dd>
                @endif
            </dl>
        </div>

        @if($canManage && $b->isActive())
        <div class="space-y-5">
            <form method="POST" action="{{ route('booking.assign.update', $b->id) }}" class="bg-white rounded-xl shadow-sm border border-gray-100 p-5 space-y-3">
                @csrf
                <h2 class="font-semibold text-gray-800"><i class="fas fa-user-gear text-blue-500 mr-1"></i> Tugaskan Teknisi / Tim</h2>
                <select name="assigned_user_id" class="{{ $inp }} bg-white">
                    <option value="">— Tanpa teknisi perorangan —</option>
                    @foreach($users as $u)
                    <option value="{{ $u->id }}" @selected((int) $b->assigned_user_id === (int) $u->id)>{{ $u->name }}{{ isset($load[$u->id]) ? ' (' . $load[$u->id] . ' jadwal hari itu)' : '' }}</option>
                    @endforeach
                </select>
                <select name="assigned_role" class="{{ $inp }} bg-white">
                    <option value="">— Tanpa tim —</option>
                    @foreach($roles as $r)
                    <option value="{{ $r }}" @selected($b->assigned_role === $r)>Tim {{ $r }}</option>
                    @endforeach
                </select>
                <p class="text-xs text-gray-500">Teknisi perorangan mengalahkan tim. Penanggung jawab mendapat notifikasi.</p>
                <button class="px-4 py-2 bg-blue-600 text-white text-sm rounded-xl hover:bg-blue-700">Simpan Penugasan</button>
            </form>

            <form method="POST" action="{{ route('booking.reschedule.update', $b->id) }}" class="bg-white rounded-xl shadow-sm border border-gray-100 p-5 space-y-3">
                @csrf
                <h2 class="font-semibold text-gray-800"><i class="fas fa-calendar-days text-amber-500 mr-1"></i> Ubah Jadwal</h2>
                @if(empty($choices))
                <p class="text-sm text-gray-500">Tidak ada slot kosong {{ InstallBooking::windowDays() }} hari ke depan untuk area ini.</p>
                @else
                <select name="slot" class="{{ $inp }} bg-white" required>
                    <option value="">— Pilih jadwal baru —</option>
                    @foreach($choices as $c)
                    <option value="{{ $c['date'] }}|{{ $c['slot_id'] }}">{{ $c['label'] }} (sisa {{ $c['remaining'] }})</option>
                    @endforeach
                </select>
                <p class="text-xs text-gray-500">Perubahan oleh admin tidak dibatasi jumlah ubah jadwal pelanggan. Pelanggan diberi tahu lewat WhatsApp bila aktif.</p>
                <button class="px-4 py-2 bg-amber-500 text-white text-sm rounded-xl hover:bg-amber-600">Ubah Jadwal</button>
                @endif
            </form>

            <form method="POST" action="{{ route('booking.cancel.update', $b->id) }}" class="bg-white rounded-xl shadow-sm border border-gray-100 p-5 space-y-3" onsubmit="return confirm('Batalkan jadwal pemasangan ini?')">
                @csrf
                <h2 class="font-semibold text-gray-800"><i class="fas fa-ban text-red-500 mr-1"></i> Batalkan Jadwal</h2>
                <input type="text" name="reason" maxlength="255" required placeholder="Alasan pembatalan" class="{{ $inp }}">
                <button class="px-4 py-2 bg-red-600 text-white text-sm rounded-xl hover:bg-red-700">Batalkan</button>
            </form>
        </div>
        @endif
    </div>

    @if($history->isNotEmpty())
    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <div class="px-5 py-3 border-b border-gray-100"><h2 class="font-semibold text-gray-800">Riwayat booking request ini</h2></div>
        <div class="divide-y divide-gray-100">
            @foreach($history as $h)
            <a href="{{ route('booking.show', $h->id) }}" class="flex items-center justify-between px-5 py-2.5 hover:bg-gray-50 text-sm">
                <span>{{ $h->scheduleLabel() }}</span>
                @include('features.booking.admin._status', ['booking' => $h])
            </a>
            @endforeach
        </div>
    </div>
    @endif
</div>
@endsection
