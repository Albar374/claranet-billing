{{-- Tab nav + flash message bersama untuk semua halaman RADIUS --}}
@php
    $rTabs = [
        ['route' => 'radius.index',          'label' => 'Koneksi Server', 'icon' => 'fa-plug'],
        ['route' => 'radius.online',         'label' => 'User Online',    'icon' => 'fa-wifi'],
        ['route' => 'radius.profiles.index', 'label' => 'Profile',        'icon' => 'fa-sliders'],
        ['route' => 'radius.packages.index', 'label' => 'Paket',          'icon' => 'fa-box'],
        ['route' => 'radius.users.index',    'label' => 'Secret / User',  'icon' => 'fa-user-lock'],
        ['route' => 'radius.nas.index',      'label' => 'NAS / Router',   'icon' => 'fa-server'],
        ['route' => 'radius.pools.index',    'label' => 'IP Pool',        'icon' => 'fa-network-wired'],
    ];
@endphp
<div class="flex items-center gap-1 flex-wrap bg-white border border-gray-100 rounded-xl p-1 shadow-sm">
    @foreach($rTabs as $t)
        @php $active = request()->routeIs($t['route']); @endphp
        <a href="{{ route($t['route']) }}"
           class="inline-flex items-center gap-2 px-4 py-2 text-sm font-medium rounded-lg transition-colors {{ $active ? 'bg-blue-600 text-white' : 'text-gray-600 hover:bg-gray-100' }}">
            <i class="fas {{ $t['icon'] }}"></i> {{ $t['label'] }}
        </a>
    @endforeach
</div>

@if(session('success'))
<div class="bg-green-50 border border-green-200 text-green-700 px-4 py-3 rounded-xl text-sm flex items-center gap-2">
    <i class="fas fa-check-circle flex-shrink-0"></i> {{ session('success') }}
</div>
@endif
@if(session('error'))
<div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-sm flex items-center gap-2">
    <i class="fas fa-exclamation-circle flex-shrink-0"></i> {{ session('error') }}
</div>
@endif
@if(session('info'))
<div class="bg-blue-50 border border-blue-200 text-blue-700 px-4 py-3 rounded-xl text-sm flex items-center gap-2">
    <i class="fas fa-circle-info flex-shrink-0"></i> {{ session('info') }}
</div>
@endif
@if($errors->any())
<div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-sm">
    <div class="flex items-center gap-2 font-semibold mb-1"><i class="fas fa-triangle-exclamation"></i> Periksa isian berikut:</div>
    <ul class="list-disc list-inside text-xs space-y-0.5">
        @foreach($errors->all() as $err)<li>{{ $err }}</li>@endforeach
    </ul>
</div>
@endif
@isset($error)
    @if($error)
    <div class="bg-amber-50 border border-amber-200 text-amber-700 px-4 py-3 rounded-xl text-sm flex items-center gap-2">
        <i class="fas fa-plug-circle-exclamation flex-shrink-0"></i> {{ $error }}
    </div>
    @endif
@endisset
