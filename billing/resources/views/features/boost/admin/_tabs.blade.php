@php
    $tabs = [
        ['route' => 'boosts.index',          'match' => 'boosts.index',      'icon' => 'fa-bolt',       'label' => 'Boost Pelanggan'],
        ['route' => 'boosts.products.index', 'match' => 'boosts.products.*', 'icon' => 'fa-box-open',   'label' => 'Produk Boost'],
    ];
@endphp
<div class="flex flex-wrap gap-2">
    @foreach($tabs as $t)
    <a href="{{ route($t['route']) }}"
       class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-sm font-medium border {{ request()->routeIs($t['match']) ? 'bg-blue-600 text-white border-blue-600' : 'bg-white text-gray-600 border-gray-200 hover:bg-gray-50' }}">
        <i class="fas {{ $t['icon'] }}"></i> {{ $t['label'] }}
    </a>
    @endforeach
</div>
@if(session('success'))
<div class="px-4 py-2.5 bg-green-50 border border-green-200 text-green-700 text-sm rounded-xl">{{ session('success') }}</div>
@endif
@if(session('error'))
<div class="px-4 py-2.5 bg-red-50 border border-red-200 text-red-700 text-sm rounded-xl">{{ session('error') }}</div>
@endif
@if($errors->any())
<div class="px-4 py-2.5 bg-red-50 border border-red-200 text-red-700 text-sm rounded-xl">{{ $errors->first() }}</div>
@endif
