@php
    $sbKey = $task->statusKey();
    $sbCls = [
        'pending'   => 'bg-blue-50 text-blue-700',
        'overdue'   => 'bg-red-50 text-red-700',
        'done'      => 'bg-green-50 text-green-700',
        'cancelled' => 'bg-gray-100 text-gray-500',
    ][$sbKey] ?? 'bg-gray-100 text-gray-600';
@endphp
<span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium {{ $sbCls }}">{{ $task->statusLabel() }}</span>
