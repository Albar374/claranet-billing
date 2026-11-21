{{-- Header & tab menu "Absensi Saya" — dipakai di layout admin maupun portal staff. --}}
<meta name="face-model-url" content="{{ asset('lib/face-api/models') }}">
@php
    $absenTabs = [
        ['route' => 'absen.dashboard', 'match' => 'absen.dashboard', 'icon' => 'fa-house',             'label' => 'Ringkasan'],
        ['route' => 'absen.scan',      'match' => 'absen.scan*',     'icon' => 'fa-face-smile',       'label' => 'Absen Sekarang'],
        ['route' => 'absen.history',   'match' => 'absen.history',   'icon' => 'fa-clock-rotate-left', 'label' => 'Riwayat'],
        ['route' => 'absen.leaves',    'match' => 'absen.leaves*',   'icon' => 'fa-calendar-minus',    'label' => 'Izin & Cuti'],
        ['route' => 'absensi.my-payslips', 'match' => 'absensi.my-payslips*', 'icon' => 'fa-money-check', 'label' => 'Slip Gaji'],
        ['route' => 'absensi.my-loans',    'match' => 'absensi.my-loans*',    'icon' => 'fa-hand-holding-dollar', 'label' => 'Kasbon'],
        ['route' => 'absen.employment',    'match' => 'absen.employment*',    'icon' => 'fa-id-card',      'label' => 'Kepegawaian'],
    ];
@endphp
<div class="bg-white rounded-xl border border-gray-100 shadow-sm p-1.5 flex gap-1 overflow-x-auto">
    @foreach($absenTabs as $tab)
    <a href="{{ route($tab['route']) }}"
       class="flex-1 min-w-max inline-flex items-center justify-center gap-2 px-3 py-2 rounded-lg text-sm font-medium transition-colors
              {{ request()->routeIs($tab['match']) ? 'bg-blue-600 text-white' : 'text-gray-600 hover:bg-gray-100' }}">
        <i class="fas {{ $tab['icon'] }} text-xs"></i> {{ $tab['label'] }}
    </a>
    @endforeach
</div>
@if(($layout ?? '') === 'layouts.app' && $errors->any())
<div class="px-4 py-2.5 bg-red-50 border border-red-200 text-red-700 text-sm rounded-xl flex items-center gap-2">
    <i class="fas fa-exclamation-circle shrink-0"></i> {{ $errors->first() }}
</div>
@endif
