@extends('layouts.app')
@section('title', 'Peta Tiang')
@section('breadcrumb')
<a href="{{ route('poles.index') }}" class="text-gray-400 hover:text-gray-600"><i class="fas fa-tower-broadcast mr-1"></i> Sewa Tiang &amp; Izin</a>
<span class="text-gray-300 mx-1">/</span><span class="text-gray-600">Peta</span>
@endsection

@push('styles')
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"/>
<style>
#poles-map { height: 620px; width: 100%; z-index: 1; }
.leaflet-container { font-family: inherit; }
</style>
@endpush

@use('App\Support\Features\Poles\Poles')
@section('content')
@php $inp = 'px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500'; @endphp
<div class="space-y-5">
    <div>
        <h1 class="text-2xl font-bold text-gray-800">Peta Tiang</h1>
        <p class="text-gray-500 text-sm mt-1">{{ number_format(count($points)) }} tiang ber-GPS. Warna penanda mengikuti status tiang.</p>
    </div>

    @include('features.poles.admin._nav', ['current' => 'map'])

    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <form method="GET" class="px-5 py-3 border-b border-gray-100 flex flex-wrap items-end gap-2">
            <select name="owner_type" class="{{ $inp }} bg-white">
                <option value="">Semua pemilik</option>
                @foreach(Poles::OWNER_TYPES as $k => $v)<option value="{{ $k }}" @selected(($filters['owner_type'] ?? '') === $k)>{{ $v }}</option>@endforeach
            </select>
            <select name="status" class="{{ $inp }} bg-white">
                <option value="">Semua status</option>
                @foreach(Poles::POLE_STATUSES as $k => $v)<option value="{{ $k }}" @selected(($filters['status'] ?? '') === $k)>{{ $v }}</option>@endforeach
            </select>
            <select name="zone_id" class="{{ $inp }} bg-white">
                <option value="">Semua zona</option>
                @foreach($zones as $id => $name)<option value="{{ $id }}" @selected((string) ($filters['zone_id'] ?? '') === (string) $id)>{{ $name }}</option>@endforeach
            </select>
            <button type="submit" class="px-3 py-2 bg-gray-800 text-white text-sm rounded-lg hover:bg-gray-700"><i class="fas fa-filter"></i></button>
            <div class="flex flex-wrap items-center gap-3 ml-auto text-xs text-gray-600">
                @foreach(Poles::POLE_STATUSES as $k => $v)
                <span class="inline-flex items-center gap-1"><span class="inline-block w-3 h-3 rounded-full" style="background: {{ Poles::POLE_STATUS_COLOR[$k] }}"></span>{{ $v }}</span>
                @endforeach
            </div>
        </form>
        <div id="poles-map" class="rounded-b-xl"></div>
    </div>
</div>
@endsection

@push('scripts')
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const points = @json($points);
    const map = L.map('poles-map').setView([-2.5, 118.0], 5);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { attribution: '© OpenStreetMap', maxZoom: 19 }).addTo(map);
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    const layer = L.featureGroup().addTo(map);
    points.forEach(p => {
        const m = L.circleMarker([p.lat, p.lng], { radius: 6, color: '#ffffff', weight: 1.5, fillColor: p.color, fillOpacity: 0.95 });
        m.bindPopup('<b>' + esc(p.code) + '</b><br>' + esc(p.owner) + '<br>' + esc(p.status)
            + (p.address ? '<br><span style="color:#6b7280">' + esc(p.address) + '</span>' : '')
            + (p.url ? '<br><a href="' + esc(p.url) + '">Buka detail</a>' : ''));
        m.addTo(layer);
    });
    if (points.length) map.fitBounds(layer.getBounds().pad(0.15), { maxZoom: 17 });
});
</script>
@endpush
