@extends('layouts.app')
@section('title', 'Detail Request Infrastruktur')
@section('breadcrumb')
<span class="text-gray-600">Infrastruktur</span>
<i class="fas fa-chevron-right text-gray-400 text-xs"></i>
<a href="{{ route('infra-requests.index') }}" class="text-gray-600 hover:text-blue-600">Request Update</a>
<i class="fas fa-chevron-right text-gray-400 text-xs"></i>
<span class="text-gray-800 font-medium">Detail</span>
@endsection

@section('content')
<div class="max-w-3xl mx-auto space-y-5">

    <div class="flex items-center gap-3 flex-wrap">
        <a href="{{ route('infra-requests.index') }}"
           class="inline-flex items-center gap-2 px-3 py-1.5 text-sm text-gray-600 border border-gray-200 rounded-lg hover:bg-gray-50">
            <i class="fas fa-arrow-left text-xs"></i> Kembali
        </a>
        <span class="inline-flex items-center px-2.5 py-1 rounded-full text-sm font-medium {{ $infraRequest->status_color }}">
            {{ $infraRequest->status_label }}
        </span>
    </div>

    {{-- Info Umum --}}
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm">
        <div class="px-5 py-4 border-b border-gray-100">
            <h2 class="font-semibold text-gray-800">Informasi Request</h2>
        </div>
        <div class="px-5 py-4 grid grid-cols-2 gap-4 text-sm">
            <div>
                <p class="text-xs text-gray-500 mb-0.5">Tipe</p>
                <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-mono font-semibold
                    {{ $infraRequest->type === 'odp' ? 'bg-blue-100 text-blue-700' : 'bg-purple-100 text-purple-700' }}">
                    {{ strtoupper($infraRequest->type) }}
                </span>
            </div>
            <div>
                <p class="text-xs text-gray-500 mb-0.5">Jenis Perubahan</p>
                <p class="font-medium text-gray-800">{{ $infraRequest->action_label }}</p>
            </div>
            @if($record && $infraRequest->action === 'update')
            <div>
                <p class="text-xs text-gray-500 mb-0.5">Record Yang Diperbarui</p>
                <p class="font-medium text-gray-800">{{ $record->name }}</p>
            </div>
            @endif
            <div>
                <p class="text-xs text-gray-500 mb-0.5">Teknisi</p>
                <p class="font-medium text-gray-800">{{ $infraRequest->requester?->name ?? '—' }}</p>
            </div>
            <div>
                <p class="text-xs text-gray-500 mb-0.5">Dikirim Pada</p>
                <p class="text-gray-700">{{ $infraRequest->created_at->format('d M Y, H:i') }}</p>
            </div>
            @if($infraRequest->reviewed_at)
            <div>
                <p class="text-xs text-gray-500 mb-0.5">Diproses Oleh</p>
                <p class="text-gray-700">{{ $infraRequest->reviewer?->name ?? '—' }} · {{ $infraRequest->reviewed_at->format('d M Y, H:i') }}</p>
            </div>
            @endif
            @if($infraRequest->review_notes)
            <div class="col-span-2">
                <p class="text-xs text-gray-500 mb-0.5">Catatan Review</p>
                <p class="text-gray-700">{{ $infraRequest->review_notes }}</p>
            </div>
            @endif
        </div>
    </div>

    {{-- Data Comparison --}}
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm">
        <div class="px-5 py-4 border-b border-gray-100">
            <h2 class="font-semibold text-gray-800">Perbandingan Data</h2>
            @if($infraRequest->action === 'create')
            <p class="text-sm text-gray-500 mt-0.5">Permintaan penambahan data baru</p>
            @else
            <p class="text-sm text-gray-500 mt-0.5">Data lama (kiri) vs data yang diusulkan (kanan)</p>
            @endif
        </div>
        <div class="px-5 py-4">
            @if($infraRequest->action === 'create')
            {{-- Create: just show new data --}}
            <div class="space-y-2">
                @foreach($infraRequest->new_data as $key => $value)
                @php $label = $labels[$key] ?? $key; @endphp
                <div class="flex items-start gap-3 py-2 border-b border-gray-50 last:border-0">
                    <span class="w-36 text-xs text-gray-500 shrink-0 mt-0.5">{{ $label }}</span>
                    <span class="flex-1 text-sm font-medium text-green-700 bg-green-50 px-2 py-0.5 rounded">
                        {{ is_bool($value) ? ($value ? 'Ya' : 'Tidak') : $value }}
                    </span>
                </div>
                @endforeach
            </div>
            @else
            {{-- Update: side-by-side comparison --}}
            <div class="grid grid-cols-2 gap-4 text-sm mb-2">
                <div class="text-xs font-semibold text-gray-500 uppercase tracking-wide">Data Lama</div>
                <div class="text-xs font-semibold text-gray-500 uppercase tracking-wide">Data Baru (Usulan)</div>
            </div>
            @foreach($infraRequest->new_data as $key => $newVal)
            @php
                $label  = $labels[$key] ?? $key;
                $oldVal = $infraRequest->old_data[$key] ?? null;
                $changed = $oldVal !== $newVal;
            @endphp
            <div class="grid grid-cols-2 gap-4 py-2 border-b border-gray-50 last:border-0 {{ $changed ? 'bg-yellow-50 -mx-5 px-5 rounded' : '' }}">
                <div>
                    <p class="text-[11px] text-gray-400 mb-0.5">{{ $label }}</p>
                    <p class="text-sm {{ $changed ? 'text-red-600 line-through' : 'text-gray-700' }}">
                        {{ $oldVal !== null ? (is_bool($oldVal) ? ($oldVal ? 'Ya' : 'Tidak') : $oldVal) : '—' }}
                    </p>
                </div>
                <div>
                    <p class="text-[11px] text-gray-400 mb-0.5">{{ $label }}</p>
                    <p class="text-sm {{ $changed ? 'text-green-700 font-semibold' : 'text-gray-700' }}">
                        {{ $newVal !== null ? (is_bool($newVal) ? ($newVal ? 'Ya' : 'Tidak') : $newVal) : '—' }}
                    </p>
                </div>
            </div>
            @endforeach
            @endif
        </div>
    </div>

    {{-- Map Preview --}}
    @php
        $newLat   = isset($infraRequest->new_data['latitude'])  ? (float)$infraRequest->new_data['latitude']  : null;
        $newLng   = isset($infraRequest->new_data['longitude']) ? (float)$infraRequest->new_data['longitude'] : null;
        $oldLat   = isset($infraRequest->old_data['latitude'])  ? (float)$infraRequest->old_data['latitude']  : null;
        $oldLng   = isset($infraRequest->old_data['longitude']) ? (float)$infraRequest->old_data['longitude'] : null;
        $hasNew   = $newLat && $newLng;
        $hasOld   = $oldLat && $oldLng;
        $showMap  = $hasNew || $hasOld;
        $coordChanged = $hasNew && $hasOld && ($newLat !== $oldLat || $newLng !== $oldLng);
    @endphp
    @if($showMap)
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm">
        <div class="px-5 py-4 border-b border-gray-100 flex items-center justify-between">
            <div>
                <h2 class="font-semibold text-gray-800">Preview Lokasi</h2>
                @if($coordChanged)
                <p class="text-xs text-gray-500 mt-0.5">Koordinat berubah — <span class="text-red-600 font-medium">● Lama</span> vs <span class="text-green-600 font-medium">● Baru</span></p>
                @elseif($hasNew && $infraRequest->action === 'create')
                <p class="text-xs text-gray-500 mt-0.5">Lokasi yang diusulkan</p>
                @else
                <p class="text-xs text-gray-500 mt-0.5">Koordinat tidak berubah</p>
                @endif
            </div>
            @if($hasNew)
            <a href="https://www.google.com/maps?q={{ $newLat }},{{ $newLng }}" target="_blank"
               class="text-xs text-blue-600 hover:underline flex items-center gap-1">
                <i class="fas fa-external-link-alt text-[10px]"></i> Buka di Google Maps
            </a>
            @endif
        </div>
        <div class="px-5 py-4">
            <div id="infra-preview-map" style="height:300px" class="rounded-lg overflow-hidden border border-gray-200"></div>

            @if($coordChanged)
            <div class="flex items-center gap-4 mt-3 text-xs text-gray-600">
                <div class="flex items-center gap-1.5">
                    <span class="inline-block w-3 h-3 rounded-full bg-red-500"></span>
                    <span>Posisi lama: {{ number_format($oldLat, 6) }}, {{ number_format($oldLng, 6) }}</span>
                </div>
                <div class="flex items-center gap-1.5">
                    <span class="inline-block w-3 h-3 rounded-full bg-green-500"></span>
                    <span>Posisi baru: {{ number_format($newLat, 6) }}, {{ number_format($newLng, 6) }}</span>
                </div>
            </div>
            @elseif($hasNew)
            <p class="text-xs text-gray-500 mt-2">
                Koordinat: {{ number_format($newLat, 6) }}, {{ number_format($newLng, 6) }}
            </p>
            @endif
        </div>
    </div>
    @endif

    {{-- Actions --}}
    @if($infraRequest->status === 'pending')
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm">
        <div class="px-5 py-4 border-b border-gray-100">
            <h2 class="font-semibold text-gray-800">Tindakan</h2>
        </div>
        <div class="px-5 py-4 space-y-3">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Catatan Review (opsional)</label>
                <textarea id="review-notes" rows="2"
                          class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                          placeholder="Alasan persetujuan / penolakan..."></textarea>
            </div>
            <div class="flex gap-2">
                <form method="POST" action="{{ route('infra-requests.approve', $infraRequest) }}" class="flex-1"
                      onsubmit="return confirmAction('Setujui request ini? Data akan langsung diterapkan.')">
                    @csrf
                    <input type="hidden" name="review_notes" id="approve-notes">
                    <button type="submit" onclick="document.getElementById('approve-notes').value=document.getElementById('review-notes').value"
                            class="w-full inline-flex items-center justify-center gap-2 px-4 py-2.5 bg-green-600 text-white text-sm font-medium rounded-xl hover:bg-green-700 transition-colors">
                        <i class="fas fa-check"></i> Setujui & Terapkan
                    </button>
                </form>
                <form method="POST" action="{{ route('infra-requests.reject', $infraRequest) }}" class="flex-1"
                      onsubmit="return confirmAction('Tolak request ini?')">
                    @csrf
                    <input type="hidden" name="review_notes" id="reject-notes">
                    <button type="submit" onclick="document.getElementById('reject-notes').value=document.getElementById('review-notes').value"
                            class="w-full inline-flex items-center justify-center gap-2 px-4 py-2.5 bg-red-600 text-white text-sm font-medium rounded-xl hover:bg-red-700 transition-colors">
                        <i class="fas fa-times"></i> Tolak
                    </button>
                </form>
            </div>
        </div>
    </div>
    @endif
</div>

@push('styles')
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"/>
@endpush

@push('scripts')
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
function confirmAction(msg) { return confirm(msg); }

@if($showMap ?? false)
(function () {
    const hasNew = {{ $hasNew ? 'true' : 'false' }};
    const hasOld = {{ $hasOld ? 'true' : 'false' }};
    const newLat = {{ $hasNew ? $newLat : 'null' }};
    const newLng = {{ $hasNew ? $newLng : 'null' }};
    const oldLat = {{ $hasOld ? $oldLat : 'null' }};
    const oldLng = {{ $hasOld ? $oldLng : 'null' }};

    const centerLat = hasNew ? newLat : oldLat;
    const centerLng = hasNew ? newLng : oldLng;

    const map = L.map('infra-preview-map').setView([centerLat, centerLng], 16);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        attribution: '© OpenStreetMap'
    }).addTo(map);

    function circleMarker(lat, lng, color, title) {
        return L.circleMarker([lat, lng], {
            radius: 9,
            fillColor: color,
            color: '#fff',
            weight: 2,
            opacity: 1,
            fillOpacity: 0.95,
        }).bindPopup('<strong>' + title + '</strong><br>' + lat.toFixed(6) + ', ' + lng.toFixed(6));
    }

    const markers = [];

    if (hasOld) {
        const m = circleMarker(oldLat, oldLng, '#ef4444', 'Posisi Lama');
        m.addTo(map);
        markers.push([oldLat, oldLng]);
    }

    if (hasNew) {
        const m = circleMarker(newLat, newLng, '#16a34a', hasOld ? 'Posisi Baru' : '{{ addslashes($infraRequest->new_data["name"] ?? "Lokasi") }}');
        m.addTo(map);
        if (hasNew && !hasOld) m.openPopup();
        markers.push([newLat, newLng]);
    }

    if (markers.length > 1) {
        map.fitBounds(markers, { padding: [40, 40] });
    }
})();
@endif
</script>
@endpush
@endsection
