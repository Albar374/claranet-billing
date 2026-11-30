@php
    $bsCls = [
        'booked'      => 'bg-blue-50 text-blue-700',
        'rescheduled' => 'bg-amber-50 text-amber-700',
        'done'        => 'bg-green-50 text-green-700',
        'no_show'     => 'bg-red-50 text-red-700',
        'cancelled'   => 'bg-gray-100 text-gray-500',
    ][$booking->status] ?? 'bg-gray-100 text-gray-600';
@endphp
<span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium {{ $bsCls }}">{{ $booking->statusLabel() }}</span>
