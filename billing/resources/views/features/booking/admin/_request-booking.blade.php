{{-- JADWAL PEMASANGAN: kotak booking di detail request pemasangan (butuh $installationRequest). Tampil hanya saat fitur aktif. --}}
@php
    $bkPanel = class_exists(\App\Support\Features\Booking\InstallBooking::class) && isset($installationRequest)
        ? \App\Support\Features\Booking\InstallBooking::requestPanel($installationRequest, auth()->user())
        : null;
@endphp
@if($bkPanel)
<div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-5">
    <div class="flex items-center justify-between flex-wrap gap-2 mb-3">
        <h2 class="text-sm font-semibold text-gray-700 flex items-center gap-2"><i class="fas fa-calendar-plus text-blue-500"></i> Jadwal Pemasangan</h2>
        @if(\Illuminate\Support\Facades\Route::has('booking.index'))
        <a href="{{ route('booking.index') }}" class="text-xs text-blue-600 hover:underline">Kalender</a>
        @endif
    </div>
    @if($bkPanel['active'])
        @php $bk = $bkPanel['active']; @endphp
        <div class="flex items-center justify-between flex-wrap gap-2">
            <div>
                <p class="font-medium text-gray-800">{{ $bk->scheduleLabel() }}</p>
                <p class="text-xs text-gray-500">{{ $bk->statusLabel() }} · {{ $bk->assigneeLabel() }} · {{ $bk->sourceLabel() }}@if($bk->reschedule_count) · diubah {{ $bk->reschedule_count }}x @endif</p>
            </div>
            <a href="{{ route('booking.show', $bk->id) }}" class="px-3 py-1.5 text-sm rounded-lg bg-blue-600 text-white hover:bg-blue-700"><i class="fas fa-eye"></i> Kelola Jadwal</a>
        </div>
    @else
        @if($bkPanel['last'])
        <p class="text-xs text-gray-500 mb-2">Booking terakhir: {{ $bkPanel['last']->scheduleLabel() }} — {{ $bkPanel['last']->statusLabel() }}
            <a href="{{ route('booking.show', $bkPanel['last']->id) }}" class="text-blue-600 hover:underline">detail</a></p>
        @else
        <p class="text-sm text-gray-500 mb-2">Belum ada jadwal pemasangan.</p>
        @endif
        @if($bkPanel['canManage'])
            @if(empty($bkPanel['choices']))
            <p class="text-xs text-gray-400">Tidak ada slot kosong untuk area ini. Atur slot di menu Jadwal Pemasangan.</p>
            @else
            <form method="POST" action="{{ route('booking.reserve.store', $installationRequest->id) }}" class="flex flex-wrap gap-2 items-center">
                @csrf
                <select name="slot" required class="flex-1 min-w-[220px] px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white">
                    <option value="">— Pilih slot —</option>
                    @foreach($bkPanel['choices'] as $c)
                    <option value="{{ $c['date'] }}|{{ $c['slot_id'] }}">{{ $c['label'] }} (sisa {{ $c['remaining'] }})</option>
                    @endforeach
                </select>
                <button class="px-3 py-2 text-sm rounded-lg bg-blue-600 text-white hover:bg-blue-700"><i class="fas fa-calendar-check"></i> Booking</button>
            </form>
            @endif
        @endif
    @endif
</div>
@endif
