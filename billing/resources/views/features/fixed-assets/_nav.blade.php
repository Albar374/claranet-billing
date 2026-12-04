@php
    $tabs = [
        'index'    => ['Register Aset', 'fa-boxes-stacked', route('fixed-assets.index')],
        'register' => ['Nilai Buku per Tanggal', 'fa-scale-balanced', route('fixed-assets.reports', ['tab' => 'register'])],
        'monthly'  => ['Penyusutan per Bulan', 'fa-calendar-days', route('fixed-assets.reports', ['tab' => 'monthly'])],
        'location' => ['Per POP / Lokasi', 'fa-tower-broadcast', route('fixed-assets.reports', ['tab' => 'location'])],
    ];
@endphp
<div class="flex flex-wrap gap-1 border-b border-gray-200">
    @foreach($tabs as $k => [$label, $icon, $href])
    <a href="{{ $href }}" class="px-4 py-2 text-sm font-medium border-b-2 -mb-px {{ $current === $k ? 'border-blue-600 text-blue-600' : 'border-transparent text-gray-500 hover:text-gray-700' }}">
        <i class="fas {{ $icon }} mr-1"></i> {{ $label }}
    </a>
    @endforeach
</div>
