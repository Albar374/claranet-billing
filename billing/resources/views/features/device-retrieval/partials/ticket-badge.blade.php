{{-- Badge status tiket dismantle: $ticket (DismantleTicket). --}}
@php
    $__tb = [
        'pending'        => 'bg-yellow-50 text-yellow-700',
        'in_progress'    => 'bg-blue-50 text-blue-700',
        'taking'         => 'bg-indigo-50 text-indigo-700',
        'pending_return' => 'bg-orange-50 text-orange-700',
        'done'           => 'bg-green-50 text-green-700',
        'cancelled'      => 'bg-gray-100 text-gray-600',
    ];
@endphp
<span class="inline-flex px-2 py-0.5 rounded-full text-xs font-medium {{ $__tb[$ticket->status] ?? 'bg-gray-100 text-gray-600' }}">{{ $ticket->status_label }}</span>
