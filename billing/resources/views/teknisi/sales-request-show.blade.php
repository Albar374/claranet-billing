@if(($layoutPortal ?? null) === 'teknisi')
    @extends('layouts.staff-portal', ['portal' => 'teknisi'])
@else
    @extends('layouts.app')
@endif
@section('title', 'Detail Request — ' . $request->name)
@section('header', 'Detail Request Pelanggan')
@section('breadcrumb')<span class="text-gray-600">Sales — Detail Request</span>@endsection
@php $sr = $salesRoute ?? 'teknisi.sales.requests'; @endphp

@section('content')
@php
    [$lbl, $cls] = match($request->status) {
        'processed' => ['Diproses', 'bg-green-100 text-green-700'],
        'rejected'  => ['Ditolak',  'bg-red-100 text-red-700'],
        default     => ['Pending',  'bg-yellow-100 text-yellow-700'],
    };
@endphp
<div class="space-y-4 max-w-2xl">

    {{-- Back --}}
    <div>
        <a href="{{ route($sr . '.index') }}"
           class="inline-flex items-center gap-1.5 text-sm text-gray-500 hover:text-gray-700 transition-colors">
            <i class="fas fa-arrow-left text-xs"></i> Kembali ke Daftar Request
        </a>
    </div>

    {{-- Status banner --}}
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5">
        <div class="flex items-center justify-between flex-wrap gap-3">
            <div>
                <h2 class="text-lg font-bold text-gray-800">{{ $request->name }}</h2>
                <p class="text-xs text-gray-400 mt-0.5">Didaftarkan {{ $request->created_at->format('d M Y H:i') }}</p>
            </div>
            <span class="inline-flex items-center px-3 py-1.5 text-sm font-semibold rounded-full {{ $cls }}">{{ $lbl }}</span>
        </div>
    </div>

    {{-- Data Pribadi --}}
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
        <div class="px-5 py-3 border-b border-gray-50">
            <h3 class="text-sm font-semibold text-gray-700 flex items-center gap-2">
                <i class="fas fa-user text-blue-500"></i> Data Pribadi
            </h3>
        </div>
        <div class="p-5 grid grid-cols-1 sm:grid-cols-2 gap-4 text-sm">
            <div>
                <p class="text-xs text-gray-400 mb-1">Nama Lengkap</p>
                <p class="font-medium text-gray-800">{{ $request->name }}</p>
            </div>
            <div>
                <p class="text-xs text-gray-400 mb-1">WhatsApp</p>
                <a href="https://wa.me/{{ preg_replace('/\D/','',$request->whatsapp) }}" target="_blank"
                   class="inline-flex items-center gap-1.5 font-medium text-green-600 hover:underline">
                    <i class="fab fa-whatsapp"></i> {{ $request->whatsapp }}
                </a>
            </div>
            @if($request->nik)
            <div>
                <p class="text-xs text-gray-400 mb-1">NIK</p>
                <p class="font-medium text-gray-800 font-mono">{{ $request->nik }}</p>
            </div>
            @endif
            @if($request->email)
            <div>
                <p class="text-xs text-gray-400 mb-1">Email</p>
                <p class="font-medium text-gray-800">{{ $request->email }}</p>
            </div>
            @endif
            <div>
                <p class="text-xs text-gray-400 mb-1">Paket Diminati</p>
                <p class="font-medium text-gray-800">{{ $request->package?->name ?? '—' }}</p>
            </div>
        </div>
    </div>

    {{-- Alamat & Peta --}}
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
        <div class="px-5 py-3 border-b border-gray-50">
            <h3 class="text-sm font-semibold text-gray-700 flex items-center gap-2">
                <i class="fas fa-map-marker-alt text-red-500"></i> Alamat & Lokasi
            </h3>
        </div>
        <div class="p-5 space-y-3 text-sm">
            <div>
                <p class="text-xs text-gray-400 mb-1">Alamat Lengkap</p>
                <p class="text-gray-800">{{ $request->address }}</p>
            </div>
            @php
                // maps_pin disimpan sebagai CSV "lat,lng" (lihat TeknisiPortalController::saveSalesRequest)
                $lat = null; $lng = null;
                if ($request->maps_pin) {
                    [$lat, $lng] = array_pad(explode(',', $request->maps_pin, 2), 2, null);
                    $lat = is_numeric(trim((string) $lat)) ? trim((string) $lat) : null;
                    $lng = is_numeric(trim((string) $lng)) ? trim((string) $lng) : null;
                }
            @endphp
            @if($lat && $lng)
            <div>
                <p class="text-xs text-gray-400 mb-2">Pin Lokasi</p>
                <div class="grid grid-cols-2 gap-2 mb-2 text-xs font-mono text-gray-600">
                    <span>Lat: {{ $lat }}</span>
                    <span>Lng: {{ $lng }}</span>
                </div>
                <div id="detail-map" class="rounded-xl border border-gray-200" style="height:220px"></div>
                <a href="https://maps.google.com/?q={{ $lat }},{{ $lng }}" target="_blank"
                   class="inline-flex items-center gap-1.5 mt-2 text-xs text-blue-600 hover:underline">
                    <i class="fas fa-external-link-alt"></i> Buka di Google Maps
                </a>
            </div>
            @endif
        </div>
    </div>

    {{-- Foto --}}
    @if($request->id_card_photo || $request->house_photo)
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
        <div class="px-5 py-3 border-b border-gray-50">
            <h3 class="text-sm font-semibold text-gray-700 flex items-center gap-2">
                <i class="fas fa-camera text-blue-500"></i> Foto Pendukung
            </h3>
        </div>
        <div class="p-5 grid grid-cols-2 gap-4">
            @if($request->id_card_photo)
            <div>
                <p class="text-xs text-gray-400 mb-2">Foto KTP</p>
                <img src="{{ secure_file_url($request->id_card_photo) }}" alt="KTP"
                     class="w-full rounded-lg border border-gray-100 object-cover cursor-pointer hover:opacity-90"
                     style="max-height:160px;object-fit:cover"
                     onclick="window.open(this.src,'_blank')">
            </div>
            @endif
            @if($request->house_photo)
            <div>
                <p class="text-xs text-gray-400 mb-2">Foto Rumah</p>
                <img src="{{ secure_file_url($request->house_photo) }}" alt="Rumah"
                     class="w-full rounded-lg border border-gray-100 object-cover cursor-pointer hover:opacity-90"
                     style="max-height:160px;object-fit:cover"
                     onclick="window.open(this.src,'_blank')">
            </div>
            @endif
        </div>
    </div>
    @endif

    {{-- Catatan --}}
    @if($request->notes)
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5">
        <p class="text-xs text-gray-400 mb-1">Catatan</p>
        <p class="text-sm text-gray-700">{{ $request->notes }}</p>
    </div>
    @endif

    {{-- Progress Tiket --}}
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
        <div class="px-5 py-3 border-b border-gray-50">
            <h3 class="text-sm font-semibold text-gray-700 flex items-center gap-2">
                <i class="fas fa-tasks text-purple-500"></i> Progress Tiket
            </h3>
        </div>
        <div class="p-5">
            @if($request->status === 'processed')
            <div class="flex items-start gap-3 text-sm text-green-700 bg-green-50 border border-green-200 rounded-xl p-3">
                <i class="fas fa-check-circle mt-0.5"></i>
                <div>
                    <p class="font-semibold">Request telah diproses</p>
                    <p class="text-xs text-green-600 mt-0.5">Admin telah memproses request ini. Silakan pantau perkembangan melalui komunikasi langsung.</p>
                </div>
            </div>
            @elseif($request->status === 'rejected')
            <div class="flex items-start gap-3 text-sm text-red-700 bg-red-50 border border-red-200 rounded-xl p-3">
                <i class="fas fa-times-circle mt-0.5"></i>
                <div>
                    <p class="font-semibold">Request ditolak</p>
                    <p class="text-xs text-red-600 mt-0.5">Maaf, request ini tidak dapat diproses saat ini.</p>
                </div>
            </div>
            @else
            <div class="space-y-3">
                @php
                    $steps = [
                        ['icon' => 'fa-paper-plane', 'label' => 'Request Dikirim',       'done' => true,                           'color' => 'green'],
                        ['icon' => 'fa-search',       'label' => 'Ditinjau Admin',         'done' => false,                          'color' => 'yellow'],
                        ['icon' => 'fa-check',        'label' => 'Diproses / Dijadwalkan', 'done' => $request->status === 'processed','color' => 'green'],
                    ];
                @endphp
                @foreach($steps as $step)
                <div class="flex items-center gap-3">
                    <div class="w-8 h-8 rounded-full flex items-center justify-center flex-shrink-0
                        {{ $step['done'] ? 'bg-green-100 text-green-600' : 'bg-gray-100 text-gray-400' }}">
                        <i class="fas {{ $step['icon'] }} text-xs"></i>
                    </div>
                    <div class="flex-1">
                        <p class="text-sm {{ $step['done'] ? 'font-medium text-gray-800' : 'text-gray-400' }}">{{ $step['label'] }}</p>
                    </div>
                    @if($step['done'])
                    <i class="fas fa-check text-green-500 text-xs"></i>
                    @endif
                </div>
                @endforeach
            </div>
            @endif
        </div>
    </div>

</div>

@if($lat && $lng)
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"/>
@push('scripts')
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
const map = L.map('detail-map').setView([{{ $lat }}, {{ $lng }}], 16);
L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { attribution: '© OpenStreetMap' }).addTo(map);
L.marker([{{ $lat }}, {{ $lng }}]).addTo(map).bindPopup('{{ addslashes($request->name) }}').openPopup();
</script>
@endpush
@endif

@endsection
