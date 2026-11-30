@php $navCur = $current ?? ''; @endphp
<div class="flex flex-wrap gap-2">
    @foreach([
        ['poles.index', 'dashboard', 'fa-gauge-high', 'Ringkasan'],
        ['poles.poles', 'poles', 'fa-tower-broadcast', 'Tiang'],
        ['poles.map', 'map', 'fa-map-location-dot', 'Peta'],
        ['poles.leases', 'leases', 'fa-file-contract', 'Sewa Tiang'],
        ['poles.permits', 'permits', 'fa-stamp', 'Izin Jaringan'],
    ] as [$r, $k, $icon, $label])
    <a href="{{ route($r) }}"
       class="inline-flex items-center gap-2 px-3 py-2 text-sm rounded-xl border {{ $navCur === $k ? 'bg-blue-600 text-white border-blue-600' : 'bg-white text-gray-700 border-gray-200 hover:bg-gray-50' }}">
        <i class="fas {{ $icon }}"></i> {{ $label }}
    </a>
    @endforeach
</div>
