@extends('layouts.app')

@section('title', 'Lokasi Kantor')

@section('content')
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"/>
<div class="space-y-6" x-data="locModal()">

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Lokasi Kantor</h1>
            <p class="text-sm text-gray-500 mt-1">Titik kantor & radius geofence tempat karyawan boleh absen</p>
        </div>
        <button @click="openCreate()" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl text-sm font-medium text-white" style="background:#1d4ed8">
            <i class="fas fa-plus"></i> Tambah Lokasi
        </button>
    </div>

    @if(session('success'))<div class="p-4 bg-green-50 border border-green-200 rounded-xl text-green-700 text-sm">&#10004; {{ session('success') }}</div>@endif
    @if(session('error'))<div class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-700 text-sm">&#9888; {{ session('error') }}</div>@endif
    @if($errors->any())<div class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-700 text-sm">&#9888; {{ $errors->first() }}</div>@endif

    <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs text-gray-500 uppercase">
                    <tr>
                        <th class="px-4 py-3 text-left">Lokasi</th>
                        <th class="px-4 py-3 text-left">Kode</th>
                        <th class="px-4 py-3 text-left">Koordinat</th>
                        <th class="px-4 py-3 text-right">Radius</th>
                        <th class="px-4 py-3 text-right">Karyawan</th>
                        <th class="px-4 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($locations as $l)
                    <tr class="hover:bg-gray-50 {{ $l->is_active ? '' : 'opacity-60' }}">
                        <td class="px-4 py-3"><p class="font-medium text-gray-800">{{ $l->name }} @unless($l->is_active)<span class="text-[10px] text-gray-400">(nonaktif)</span>@endunless</p><p class="text-xs text-gray-400">{{ $l->address ?: '-' }}</p></td>
                        <td class="px-4 py-3"><span class="px-2 py-0.5 rounded bg-gray-100 text-gray-700 text-xs font-mono">{{ $l->branch_code }}</span></td>
                        <td class="px-4 py-3"><a href="https://www.google.com/maps?q={{ $l->latitude }},{{ $l->longitude }}" target="_blank" class="text-blue-600 hover:underline font-mono text-xs">{{ $l->latitude }}, {{ $l->longitude }}</a></td>
                        <td class="px-4 py-3 text-right text-gray-800">{{ number_format($l->radius_meters, 0, ',', '.') }} m</td>
                        <td class="px-4 py-3 text-right text-gray-800">{{ $l->employees_count }}</td>
                        <td class="px-4 py-3 text-right whitespace-nowrap">
                            <button @click='openEdit(@json($l))' class="p-1.5 text-gray-400 hover:text-blue-600 rounded-lg hover:bg-blue-50"><i class="fas fa-pen text-xs"></i></button>
                            <form method="POST" action="{{ route('absensi.locations.destroy', $l) }}" class="inline" onsubmit="return confirm('Hapus lokasi ini?')">
                                @csrf @method('DELETE')
                                <button class="p-1.5 text-gray-400 hover:text-red-600 rounded-lg hover:bg-red-50"><i class="fas fa-trash text-xs"></i></button>
                            </form>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="6" class="px-4 py-10 text-center text-gray-400">Belum ada lokasi kantor. Tambahkan minimal satu lokasi agar karyawan bisa absen.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div x-show="open" x-cloak class="fixed inset-0 z-[9999] flex items-center justify-center p-4" style="background:rgba(0,0,0,.4)" @click.self="open=false">
        <div class="bg-white rounded-2xl shadow-xl w-full max-w-2xl max-h-[92vh] overflow-y-auto">
            <form :action="action" method="POST" class="p-6 space-y-4">
                @csrf
                <template x-if="editing"><input type="hidden" name="_method" value="PUT"></template>
                <h3 class="text-lg font-bold text-gray-800" x-text="editing ? 'Edit Lokasi' : 'Tambah Lokasi'"></h3>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Nama lokasi *</label>
                        <input type="text" name="name" x-model="form.name" required class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm" placeholder="Kantor Pusat">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Kode cabang *</label>
                        <input type="text" name="branch_code" x-model="form.branch_code" required class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm" placeholder="HQ">
                    </div>
                    <div class="sm:col-span-2">
                        <label class="block text-xs font-medium text-gray-600 mb-1">Alamat</label>
                        <input type="text" name="address" x-model="form.address" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                    </div>
                    <div class="sm:col-span-2">
                        <label class="block text-xs font-medium text-gray-600 mb-1">Tempel link Google Maps (opsional)</label>
                        <div class="flex gap-2">
                            <input type="text" x-model="gmaps" class="flex-1 border border-gray-300 rounded-lg px-3 py-2 text-sm" placeholder="https://maps.app.goo.gl/...">
                            <button type="button" @click="resolveGmaps()" class="px-3 py-2 rounded-lg text-sm border border-gray-300 text-gray-700 hover:bg-gray-50" :disabled="resolving"><i class="fas" :class="resolving ? 'fa-spinner fa-spin' : 'fa-wand-magic-sparkles'"></i> Ambil</button>
                        </div>
                        <p class="text-[11px] text-red-500 mt-1" x-show="gmapsError" x-text="gmapsError"></p>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Latitude *</label>
                        <input type="number" step="any" name="latitude" x-model="form.latitude" @change="syncMap()" required class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Longitude *</label>
                        <input type="number" step="any" name="longitude" x-model="form.longitude" @change="syncMap()" required class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Radius (meter) *</label>
                        <input type="number" min="10" name="radius_meters" x-model="form.radius_meters" @input="syncMap()" required class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                    </div>
                    <div class="flex items-end">
                        <button type="button" @click="useMyLocation()" class="w-full px-3 py-2 rounded-lg text-sm border border-gray-300 text-gray-700 hover:bg-gray-50"><i class="fas fa-location-crosshairs"></i> Pakai lokasi saya</button>
                    </div>
                </div>
                <div id="loc-map" class="w-full rounded-xl border border-gray-200" style="height: 260px; z-index: 0"></div>
                <p class="text-[11px] text-gray-400 -mt-2">Klik peta untuk memindahkan titik kantor.</p>
                <label class="inline-flex items-center gap-2 text-sm text-gray-700">
                    <input type="checkbox" name="is_active" value="1" x-model="form.is_active"> Aktif
                </label>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="open=false" class="px-4 py-2 rounded-lg text-sm border border-gray-300 text-gray-600">Batal</button>
                    <button type="submit" class="px-4 py-2 rounded-lg text-sm text-white" style="background:#1d4ed8">Simpan</button>
                </div>
            </form>
        </div>
    </div>
</div>

@push('scripts')
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
function locModal() {
    const blank = () => ({ name: '', branch_code: '', address: '', latitude: '', longitude: '', radius_meters: 100, is_active: true });
    let map = null, marker = null, circle = null;
    return {
        open: false, editing: false, action: '{{ route('absensi.locations.store') }}', form: blank(),
        gmaps: '', gmapsError: '', resolving: false,
        openCreate() { this.editing = false; this.action = '{{ route('absensi.locations.store') }}'; this.form = blank(); this.show(); },
        openEdit(l) { this.editing = true; this.action = '{{ url('absensi/lokasi') }}/' + l.id; this.form = { ...blank(), ...l, address: l.address || '', is_active: !!l.is_active }; this.show(); },
        show() {
            this.gmaps = ''; this.gmapsError = ''; this.open = true;
            this.$nextTick(() => {
                if (!map) {
                    map = L.map('loc-map');
                    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '&copy; OpenStreetMap' }).addTo(map);
                    map.on('click', (e) => { this.form.latitude = e.latlng.lat.toFixed(7); this.form.longitude = e.latlng.lng.toFixed(7); this.syncMap(); });
                }
                setTimeout(() => { map.invalidateSize(); this.syncMap(true); }, 50);
            });
        },
        syncMap(fit) {
            if (!map) return;
            const lat = parseFloat(this.form.latitude), lng = parseFloat(this.form.longitude);
            if (!isFinite(lat) || !isFinite(lng)) { map.setView([-6.2, 106.816], 11); return; }
            const r = Math.max(10, parseInt(this.form.radius_meters) || 10);
            if (!marker) { marker = L.marker([lat, lng]).addTo(map); circle = L.circle([lat, lng], { radius: r, color: '#16a34a', fillOpacity: .1 }).addTo(map); }
            marker.setLatLng([lat, lng]); circle.setLatLng([lat, lng]); circle.setRadius(r);
            if (fit !== false) map.fitBounds(circle.getBounds(), { padding: [20, 20], maxZoom: 18 });
        },
        useMyLocation() {
            if (!navigator.geolocation) return alert('Browser tidak mendukung GPS.');
            navigator.geolocation.getCurrentPosition((p) => {
                this.form.latitude = p.coords.latitude.toFixed(7); this.form.longitude = p.coords.longitude.toFixed(7); this.syncMap();
            }, () => alert('Lokasi tidak bisa diambil (izin ditolak atau bukan HTTPS).'), { enableHighAccuracy: true, timeout: 15000 });
        },
        async resolveGmaps() {
            this.gmapsError = ''; if (!this.gmaps) return;
            this.resolving = true;
            try {
                const res = await fetch('{{ route('util.resolve-gmaps') }}?url=' + encodeURIComponent(this.gmaps), { headers: { 'Accept': 'application/json' } });
                const data = await res.json();
                if (!res.ok || !data.lat) throw new Error(data.error || 'Koordinat tidak ditemukan.');
                this.form.latitude = Number(data.lat).toFixed(7); this.form.longitude = Number(data.lng).toFixed(7); this.syncMap();
            } catch (e) { this.gmapsError = e.message; } finally { this.resolving = false; }
        },
    };
}
</script>
@endpush
@endsection
