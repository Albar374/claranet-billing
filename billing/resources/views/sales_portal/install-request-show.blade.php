@extends('layouts.staff-portal', ['portal' => 'sales'])
@section('title', 'Detail Request Pemasangan')
@section('header', 'Detail Request Pemasangan')

@push('styles')
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"/>
<style>#map { position: relative; z-index: 0; } .leaflet-pane, .leaflet-top, .leaflet-bottom { z-index: 1; }</style>
@endpush

@section('content')
@php
    $lat = $lng = null;
    if ($req->maps_pin && str_contains($req->maps_pin, ',')) {
        [$lat, $lng] = array_map('trim', explode(',', $req->maps_pin, 2));
        if (!is_numeric($lat) || !is_numeric($lng)) { $lat = $lng = null; }
    }
    [$lbl, $bg, $txt] = $req->status_view ?? ['—', 'bg-gray-100', 'text-gray-500'];
    $ktpUrl   = $req->id_card_photo ? storage_url($req->id_card_photo) : null;
    $houseUrl = $req->house_photo ? storage_url($req->house_photo) : null;
@endphp

<div class="mb-3 flex items-center justify-between gap-2 flex-wrap">
    <a href="{{ route('salesportal.install-requests.index') }}"
       class="inline-flex items-center gap-1 px-3 py-1.5 text-xs font-medium rounded-lg bg-gray-100 text-gray-700 border border-gray-200 hover:bg-gray-200">
        <i class="fas fa-arrow-left"></i> Kembali
    </a>
    @if($req->status === 'pending')
    <a href="{{ route('salesportal.install-requests.edit', $req) }}"
       class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-gray-50 border border-gray-200 text-gray-700 text-xs font-medium rounded-lg hover:bg-gray-100">
        <i class="fas fa-pen text-xs"></i> Edit
    </a>
    @endif
</div>

<div class="grid grid-cols-1 lg:grid-cols-2 gap-4 max-w-5xl">
    {{-- Data --}}
    <div class="bg-white rounded-xl border border-slate-200 overflow-hidden">
        <div class="px-5 py-4 border-b border-gray-100 flex items-center justify-between gap-3">
            <div>
                <h2 class="text-lg font-semibold text-gray-800">{{ $req->name }}</h2>
                <p class="text-xs text-gray-400 mt-0.5">Dibuat {{ $req->created_at->translatedFormat('d M Y H:i') }}</p>
            </div>
            <span class="inline-flex items-center px-2.5 py-1 text-xs font-medium rounded-full {{ $bg }} {{ $txt }}">{{ $lbl }}</span>
        </div>
        <dl class="divide-y divide-gray-50">
            @php
            $rows = [
                ['WhatsApp', $req->whatsapp],
                ['NIK', $req->nik],
                ['Email', $req->email],
                ['Alamat', $req->address],
                ['Paket', $req->package?->name],
                ['Catatan', $req->notes],
            ];
            @endphp
            @foreach($rows as [$label, $value])
            <div class="px-5 py-3 grid grid-cols-3 gap-3">
                <dt class="text-xs text-gray-500">{{ $label }}</dt>
                <dd class="col-span-2 text-sm text-gray-800 break-words">{{ $value ?: '—' }}</dd>
            </div>
            @endforeach
            <div class="px-5 py-3 grid grid-cols-3 gap-3">
                <dt class="text-xs text-gray-500">Koordinat</dt>
                <dd class="col-span-2 text-sm">
                    @if($lat && $lng)
                    <a href="https://www.google.com/maps?q={{ $lat }},{{ $lng }}" target="_blank" rel="noopener"
                       class="inline-flex items-center gap-1.5 text-blue-600 hover:underline">
                        <i class="fas fa-map-marker-alt"></i> {{ $lat }}, {{ $lng }} <i class="fas fa-external-link-alt text-[10px]"></i>
                    </a>
                    @else <span class="text-gray-400">—</span> @endif
                </dd>
            </div>
        </dl>
    </div>

    {{-- Peta + Foto --}}
    <div class="space-y-4">
        @if($lat && $lng)
        <div class="bg-white rounded-xl border border-slate-200 p-3">
            <p class="text-xs font-medium text-gray-500 mb-2"><i class="fas fa-map text-red-500 mr-1"></i> Preview Lokasi</p>
            <div id="map" class="w-full rounded-lg border border-gray-200" style="height:220px"></div>
        </div>
        @endif

        <div class="bg-white rounded-xl border border-slate-200 p-3">
            <p class="text-xs font-medium text-gray-500 mb-2"><i class="fas fa-camera text-blue-500 mr-1"></i> Foto Pendukung</p>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <p class="text-[11px] text-gray-400 mb-1">Foto KTP</p>
                    @if($ktpUrl)
                    <a href="{{ $ktpUrl }}" target="_blank" rel="noopener" class="block">
                        <img src="{{ $ktpUrl }}" alt="Foto KTP" class="w-full h-32 object-cover rounded-lg border border-gray-200 hover:opacity-90">
                    </a>
                    @else
                    <div class="w-full h-32 rounded-lg border border-dashed border-gray-200 flex items-center justify-center text-gray-300"><i class="fas fa-id-card text-2xl"></i></div>
                    @endif
                </div>
                <div>
                    <p class="text-[11px] text-gray-400 mb-1">Foto Rumah</p>
                    @if($houseUrl)
                    <a href="{{ $houseUrl }}" target="_blank" rel="noopener" class="block">
                        <img src="{{ $houseUrl }}" alt="Foto Rumah" class="w-full h-32 object-cover rounded-lg border border-gray-200 hover:opacity-90">
                    </a>
                    @else
                    <div class="w-full h-32 rounded-lg border border-dashed border-gray-200 flex items-center justify-center text-gray-300"><i class="fas fa-house text-2xl"></i></div>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>

@if($lat && $lng)
@push('scripts')
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
(function () {
    const lat = {{ $lat }}, lng = {{ $lng }};
    const map = L.map('map', { scrollWheelZoom: false }).setView([lat, lng], 16);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { attribution: '© OpenStreetMap' }).addTo(map);
    L.marker([lat, lng]).addTo(map);
})();
</script>
@endpush
@endif
@endsection
