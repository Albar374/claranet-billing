{{-- Badge nilai metric IoT. Variabel: $metric, $value, $short (opsional: tampilkan label metric). --}}
@php
    $__V = \App\Support\Features\Iot\IotAdminView::class;
    $__tone = $__V::tone($metric, $value);
    $__cls = [
        'green' => 'bg-green-100 text-green-700',
        'red'   => 'bg-red-100 text-red-700',
        'amber' => 'bg-amber-100 text-amber-700',
        'blue'  => 'bg-blue-50 text-blue-700',
        'gray'  => 'bg-gray-100 text-gray-600',
    ][$__tone] ?? 'bg-gray-100 text-gray-600';
@endphp
<span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs font-semibold {{ $__cls }}" title="{{ $__V::label($metric) }}">
    <i class="fas {{ $__V::icon($metric) }}"></i>
    @if(!empty($short)){{ $__V::label($metric) }}: @endif{{ $__V::format($metric, $value) }}
</span>
