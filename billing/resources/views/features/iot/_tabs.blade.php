{{-- MODUL PERANGKAT IoT — tab navigasi + pesan flash. Tab modul lain (Aturan/Peringatan/Energi) tampil bila route-nya terdaftar. --}}
@php
    $__tabs = [
        ['iot.index',          'iot.index',      'fa-gauge-high',      'Dasbor'],
        ['iot.devices.index',  'iot.devices.*',  'fa-microchip',       'Perangkat'],
        ['iot.accounts.index', 'iot.accounts.*', 'fa-plug',            'Akun Integrasi'],
        ['iot.rules.index',    'iot.rules.*',    'fa-list-check',      'Aturan'],
        ['iot.alerts.index',   'iot.alerts.*',   'fa-bell',            'Peringatan'],
        ['iot.energy.index',   'iot.energy.*',   'fa-bolt',            'Energi'],
        ['iot.settings',       'iot.settings*',  'fa-gear',            'Pengaturan'],
    ];
@endphp
<div class="flex flex-wrap gap-1 border-b border-gray-200">
    @foreach($__tabs as [$__r, $__m, $__i, $__l])
        @if(Route::has($__r))
        <a href="{{ route($__r) }}"
           class="inline-flex items-center gap-2 px-4 py-2 text-sm font-medium border-b-2 -mb-px {{ request()->routeIs($__m) ? 'border-blue-600 text-blue-700' : 'border-transparent text-gray-500 hover:text-gray-700' }}">
            <i class="fas {{ $__i }}"></i> {{ $__l }}
        </a>
        @endif
    @endforeach
</div>

@if(session('success'))
<div class="bg-green-50 border border-green-200 text-green-700 px-4 py-3 rounded-xl text-sm flex items-center gap-2"><i class="fas fa-check-circle"></i> {{ session('success') }}</div>
@endif
@if(session('error'))
<div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-sm flex items-center gap-2"><i class="fas fa-circle-exclamation"></i> {{ session('error') }}</div>
@endif
@if($errors->any())
<div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-sm">
    @foreach($errors->all() as $__e)<div>{{ $__e }}</div>@endforeach
</div>
@endif
@if(!\App\Support\Features\Iot\IotAdminView::enabled())
<div class="bg-amber-50 border border-amber-200 text-amber-800 px-4 py-3 rounded-xl text-sm">
    <i class="fas fa-power-off mr-1"></i> Modul Perangkat IoT sedang <b>nonaktif</b> — akun &amp; perangkat boleh disiapkan dan dites, tetapi pembacaan otomatis, perintah, dan peringatan belum berjalan.
    @if(Route::has('iot.settings')) <a href="{{ route('iot.settings') }}" class="underline font-semibold">Buka Pengaturan</a>@endif
</div>
@endif
