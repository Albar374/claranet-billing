@extends('layouts.app')
@section('title', 'Edit Tiket Relokasi')
@section('breadcrumb')
<a href="{{ route('relocation-tickets.index') }}" class="text-blue-600 hover:underline">Tiket Relokasi</a>
<span class="mx-2 text-gray-400">/</span>
<a href="{{ route('relocation-tickets.show', $relocationTicket) }}" class="text-blue-600 hover:underline">{{ $relocationTicket->ticket_number }}</a>
<span class="mx-2 text-gray-400">/</span>
<span class="text-gray-600">Edit</span>
@endsection

@section('content')
<div class="max-w-4xl mx-auto space-y-5">

    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Edit Tiket Relokasi</h1>
            <p class="text-gray-500 text-sm mt-1">#{{ $relocationTicket->ticket_number }} · Pelanggan: <span class="font-medium text-gray-700">{{ $relocationTicket->customer->name ?? '—' }}</span></p>
        </div>
        <a href="{{ route('relocation-tickets.show', $relocationTicket) }}"
           class="inline-flex items-center gap-2 px-4 py-2 text-sm font-medium rounded-xl border border-gray-200 text-gray-700 hover:bg-gray-50">
            <i class="fas fa-arrow-left"></i> Kembali
        </a>
    </div>

    @if($errors->any())
    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-sm">
        <ul class="list-disc list-inside space-y-1">
            @foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach
        </ul>
    </div>
    @endif

    <form method="POST" action="{{ route('relocation-tickets.update', $relocationTicket) }}" enctype="multipart/form-data" class="space-y-5">
        @csrf @method('PATCH')

        {{-- ── Info Pelanggan (read-only) ─────────────────────────────── --}}
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5 space-y-3">
            <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide">Pelanggan</p>
            <div class="flex items-center gap-3 bg-purple-50 border border-purple-100 rounded-lg px-3 py-2">
                <i class="fas fa-user-circle text-purple-400 text-xl"></i>
                <div class="flex-1 min-w-0">
                    <p class="text-sm font-semibold text-gray-800">{{ $relocationTicket->customer->name ?? '—' }}</p>
                    <p class="text-xs text-gray-500">{{ $relocationTicket->customer->customer_id ?? '' }} @if($relocationTicket->customer?->whatsapp) · {{ $relocationTicket->customer->whatsapp }} @endif</p>
                </div>
            </div>
        </div>

        {{-- ── Lokasi Baru ───────────────────────────────────────────── --}}
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5 space-y-4">
            <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide">Lokasi Baru</p>

            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Alamat Baru <span class="text-red-500">*</span></label>
                <textarea name="new_address" id="new_address" rows="2" required
                          class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-purple-500"
                          placeholder="Alamat lengkap lokasi baru">{{ old('new_address', $relocationTicket->new_address) }}</textarea>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Latitude <span class="text-red-500">*</span></label>
                    <input type="text" name="new_latitude" id="new_lat" required
                           value="{{ old('new_latitude', $relocationTicket->new_latitude) }}"
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-purple-500"
                           placeholder="-6.2">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Longitude <span class="text-red-500">*</span></label>
                    <input type="text" name="new_longitude" id="new_lng" required
                           value="{{ old('new_longitude', $relocationTicket->new_longitude) }}"
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-purple-500"
                           placeholder="106.8">
                </div>
            </div>

            {{-- Maps link helper --}}
            <div class="flex items-end gap-2">
                <div class="flex-1">
                    <label class="block text-xs font-medium text-gray-600 mb-1">Link Google Maps (opsional, paste untuk parse otomatis)</label>
                    <input type="text" id="gmaps_url" placeholder="https://maps.app.goo.gl/... atau https://www.google.com/maps/..."
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-purple-500">
                </div>
                <button type="button" onclick="parseGmapsUrl()"
                        class="px-4 py-2 bg-blue-50 text-blue-700 text-sm font-medium rounded-lg hover:bg-blue-100">
                    <i class="fas fa-magic-wand-sparkles"></i> Gunakan
                </button>
            </div>

            <div id="new-map" style="height:300px" class="rounded-lg border border-gray-200 z-0"></div>
            <p class="text-xs text-gray-400">Klik di peta untuk mengubah pin lokasi.</p>
        </div>

        {{-- ── Foto Rumah Baru ───────────────────────────────────────── --}}
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5 space-y-3">
            <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide">Foto Rumah Baru</p>
            @if($relocationTicket->new_house_photo)
            <div class="flex items-start gap-3">
                <a href="{{ storage_url($relocationTicket->new_house_photo) }}" target="_blank"
                   class="block w-40 h-32 rounded-lg overflow-hidden border border-gray-200 hover:border-purple-400">
                    <img src="{{ storage_url($relocationTicket->new_house_photo) }}" alt="Foto Rumah Baru" class="w-full h-full object-cover">
                </a>
                <div class="text-xs text-gray-500">
                    <p>Foto saat ini.</p>
                    <p class="mt-1">Pilih file baru di bawah untuk mengganti.</p>
                </div>
            </div>
            @endif
            <input type="file" name="new_house_photo" accept="image/*"
                   class="block w-full text-sm text-gray-700 file:mr-3 file:py-2 file:px-4 file:rounded-lg file:border-0 file:bg-purple-50 file:text-purple-700 hover:file:bg-purple-100">
            <p class="text-xs text-gray-400">Maks 5 MB. Format JPG / PNG. Biarkan kosong jika tidak ingin mengganti.</p>
        </div>

        {{-- ── Penugasan, Status, Catatan ────────────────────────────── --}}
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5 space-y-4">
            <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide">Penugasan & Catatan</p>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Teknisi (bisa lebih dari satu)</label>
                    @php
                        $assignedIds = old('technician_ids', $relocationTicket->technician_ids ?: ($relocationTicket->technician_id ? [$relocationTicket->technician_id] : []));
                        if (!is_array($assignedIds)) $assignedIds = [];
                        $assignedIds = array_map('intval', $assignedIds);
                    @endphp
                    <div class="border border-gray-200 rounded-lg p-2 max-h-48 overflow-y-auto space-y-1">
                        @foreach($technicians as $tech)
                        <label class="flex items-center gap-2 px-2 py-1 rounded hover:bg-gray-50 text-sm cursor-pointer">
                            <input type="checkbox" name="technician_ids[]" value="{{ $tech->id }}"
                                   class="rounded text-purple-600"
                                   {{ in_array($tech->id, $assignedIds) ? 'checked' : '' }}>
                            <span>{{ $tech->name }}</span>
                        </label>
                        @endforeach
                    </div>
                </div>

                <div class="space-y-3">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Status</label>
                        <select name="status"
                                class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-purple-500 bg-white">
                            @php $st = old('status', $relocationTicket->status); @endphp
                            <option value="pending"     {{ $st == 'pending'     ? 'selected' : '' }}>Pending</option>
                            <option value="in_progress" {{ $st == 'in_progress' ? 'selected' : '' }}>Dalam Proses</option>
                            <option value="cancelled"   {{ $st == 'cancelled'   ? 'selected' : '' }}>Dibatalkan</option>
                        </select>
                        <p class="text-xs text-gray-400 mt-1">Status "Selesai" hanya bisa diset lewat tombol Selesaikan Tiket.</p>
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Catatan</label>
                        <textarea name="notes" rows="4"
                                  class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-purple-500"
                                  placeholder="Catatan tambahan...">{{ old('notes', $relocationTicket->notes) }}</textarea>
                    </div>
                </div>
            </div>
        </div>

        <div class="flex items-center gap-3 justify-end">
            <a href="{{ route('relocation-tickets.show', $relocationTicket) }}"
               class="px-5 py-2.5 text-sm font-medium rounded-xl border border-gray-300 text-gray-700 hover:bg-gray-50">
                Batal
            </a>
            <button type="submit"
                    class="px-5 py-2.5 text-sm font-semibold rounded-xl text-white hover:opacity-90"
                    style="background-color:#7c3aed">
                <i class="fas fa-save mr-2"></i> Simpan Perubahan
            </button>
        </div>
    </form>
</div>
@endsection

@push('scripts')
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"/>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
let newMap = null, newMarker = null;

document.addEventListener('DOMContentLoaded', () => {
    const initLat = parseFloat(document.getElementById('new_lat').value) || -2.5;
    const initLng = parseFloat(document.getElementById('new_lng').value) || 118;
    const hasInit = !!document.getElementById('new_lat').value && !!document.getElementById('new_lng').value;

    newMap = L.map('new-map').setView([initLat, initLng], hasInit ? 16 : 5);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {attribution:'© OSM'}).addTo(newMap);

    if (hasInit) setCoords(initLat, initLng, false);

    newMap.on('click', e => setCoords(e.latlng.lat, e.latlng.lng));
});

function setCoords(lat, lng, pan = true) {
    document.getElementById('new_lat').value = lat;
    document.getElementById('new_lng').value = lng;

    if (newMarker) newMap.removeLayer(newMarker);
    newMarker = L.marker([lat, lng], {draggable:true}).addTo(newMap);
    newMarker.on('dragend', e => {
        const c = e.target.getLatLng();
        document.getElementById('new_lat').value = c.lat;
        document.getElementById('new_lng').value = c.lng;
    });
    if (pan) newMap.setView([lat, lng], 16);
}

function parseGmapsUrl() {
    const url = document.getElementById('gmaps_url').value.trim();
    if (!url) return alert('Paste link Google Maps terlebih dahulu.');
    fetch('{{ route("util.resolve-gmaps") }}?url=' + encodeURIComponent(url), {
        headers: {'X-Requested-With': 'XMLHttpRequest'}
    })
    .then(r => r.json())
    .then(d => {
        if (d.success && d.latitude && d.longitude) {
            setCoords(parseFloat(d.latitude), parseFloat(d.longitude));
            document.getElementById('gmaps_url').value = '';
        } else {
            alert(d.message || 'Gagal mengambil koordinat dari link.');
        }
    })
    .catch(() => alert('Gagal menghubungi server.'));
}
</script>
@endpush
