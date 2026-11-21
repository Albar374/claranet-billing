@extends('layouts.app')

@section('title', 'Monitoring Lokasi Absensi')

@section('content')
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"/>
<div class="space-y-6">

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Monitoring Lokasi</h1>
            <p class="text-sm text-gray-500 mt-1">Titik absensi karyawan & radius kantor · {{ $date->translatedFormat('l, d F Y') }}</p>
        </div>
        <form method="GET" class="flex items-center gap-2">
            <input type="date" name="date" value="{{ $date->toDateString() }}" max="{{ today()->toDateString() }}" class="border border-gray-300 rounded-lg px-3 py-2 text-sm" onchange="this.form.submit()">
        </form>
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-4 gap-6">
        <div class="xl:col-span-3 bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
            <div id="absensi-map" class="w-full" style="height: 560px; z-index: 0"></div>
            <div class="px-4 py-2.5 border-t border-gray-100 flex flex-wrap gap-4 text-xs text-gray-500">
                <span><i class="fas fa-circle text-blue-600"></i> Check-in</span>
                <span><i class="fas fa-circle text-indigo-400"></i> Check-out</span>
                <span><i class="far fa-circle text-green-600"></i> Radius kantor</span>
            </div>
        </div>

        <div class="space-y-6">
            <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
                <div class="px-5 py-3 border-b border-gray-100"><h2 class="text-sm font-semibold text-gray-700">Aktif 10 Menit Terakhir</h2></div>
                <ul class="divide-y divide-gray-100 max-h-60 overflow-y-auto">
                    @forelse($online as $e)
                    <li class="px-5 py-2.5 flex items-center gap-3">
                        <span class="w-2 h-2 rounded-full bg-green-500"></span>
                        <div class="min-w-0 flex-1">
                            <p class="text-sm font-medium text-gray-800 truncate">{{ $e->full_name }}</p>
                            <p class="text-xs text-gray-400">{{ $e->last_active_at?->diffForHumans() }}</p>
                        </div>
                    </li>
                    @empty
                    <li class="px-5 py-6 text-center text-sm text-gray-400">Tidak ada karyawan aktif.</li>
                    @endforelse
                </ul>
            </div>

            <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
                <div class="px-5 py-3 border-b border-gray-100"><h2 class="text-sm font-semibold text-gray-700">Titik Absensi ({{ $points->count() }})</h2></div>
                <ul class="divide-y divide-gray-100 max-h-80 overflow-y-auto">
                    @forelse($points as $i => $p)
                    <li class="px-5 py-2.5 cursor-pointer hover:bg-gray-50" onclick="window.absensiFocus({{ $i }})">
                        <p class="text-sm font-medium text-gray-800">{{ $p['name'] }}</p>
                        <p class="text-xs text-gray-400">{{ $p['time'] }} · {{ $p['type'] }} · {{ $p['distance'] }} m dari {{ $p['office'] ?? '-' }}</p>
                    </li>
                    @empty
                    <li class="px-5 py-6 text-center text-sm text-gray-400">Belum ada absensi.</li>
                    @endforelse
                </ul>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
(function () {
    const offices = @json($locations);
    const points  = @json($points);
    const map = L.map('absensi-map');
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '&copy; OpenStreetMap' }).addTo(map);

    const bounds = [];
    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

    offices.forEach((o) => {
        L.circle([o.latitude, o.longitude], { radius: o.radius_meters, color: '#16a34a', weight: 2, fillOpacity: 0.08 })
            .addTo(map).bindPopup(`<b>${esc(o.name)}</b><br>${esc(o.branch_code)} · radius ${o.radius_meters} m`);
        L.marker([o.latitude, o.longitude]).addTo(map).bindTooltip(esc(o.name));
        bounds.push([o.latitude, o.longitude]);
    });

    const markers = points.map((p) => {
        const m = L.circleMarker([p.lat, p.lng], { radius: 7, color: '#fff', weight: 2, fillColor: p.is_in ? '#2563eb' : '#818cf8', fillOpacity: 1 })
            .addTo(map)
            .bindPopup(`<b>${esc(p.name)}</b> (${esc(p.code)})<br>${esc(p.type)} ${esc(p.time)} · ${esc(p.status)}<br>${esc(p.office)} · ${p.distance} m · ± ${p.accuracy} m`);
        bounds.push([p.lat, p.lng]);
        return m;
    });

    if (bounds.length) map.fitBounds(bounds, { padding: [40, 40], maxZoom: 17 });
    else map.setView([-6.2, 106.816], 11);

    window.absensiFocus = (i) => { const m = markers[i]; if (m) { map.setView(m.getLatLng(), 18); m.openPopup(); } };
})();
</script>
@endpush
@endsection
