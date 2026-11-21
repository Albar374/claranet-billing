@extends('layouts.staff-portal', ['portal' => 'sales'])
@section('title', 'Detail Lead')
@section('header', 'Detail Lead')

@push('styles')
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"/>
<style>#map { position: relative; z-index: 0; } .leaflet-pane, .leaflet-top, .leaflet-bottom { z-index: 1; }</style>
@endpush

@section('content')
@php
    $lat = $lng = null;
    if ($lead->maps_pin && str_contains($lead->maps_pin, ',')) {
        [$lat, $lng] = array_map('trim', explode(',', $lead->maps_pin, 2));
        if (!is_numeric($lat) || !is_numeric($lng)) { $lat = $lng = null; }
    }
    $convReq  = $convReq ?? null;
    $ktpUrl   = $convReq && $convReq->id_card_photo ? storage_url($convReq->id_card_photo) : null;
    $houseUrl = $convReq && $convReq->house_photo ? storage_url($convReq->house_photo) : null;
    [$bg, $txt, $lbl] = match($lead->status) {
        'baru'      => ['bg-sky-100',    'text-sky-700',    'Baru'],
        'dihubungi' => ['bg-amber-100',  'text-amber-700',  'Dihubungi'],
        'tertarik'  => ['bg-indigo-100', 'text-indigo-700', 'Tertarik'],
        'konversi'  => ['bg-green-100',  'text-green-700',  'Konversi'],
        'batal'     => ['bg-red-100',    'text-red-600',    'Batal'],
        default     => ['bg-gray-100',   'text-gray-500',   ucfirst($lead->status)],
    };
@endphp

<div class="mb-3 flex items-center justify-between gap-2 flex-wrap">
    <a href="{{ route('salesportal.leads.index') }}"
       class="inline-flex items-center gap-1 px-3 py-1.5 text-xs font-medium rounded-lg bg-gray-100 text-gray-700 border border-gray-200 hover:bg-gray-200">
        <i class="fas fa-arrow-left"></i> Kembali
    </a>
    @unless($lead->isConverted())
    <div class="flex items-center gap-2">
        <a href="{{ route('salesportal.leads.edit', $lead) }}"
           class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-gray-50 border border-gray-200 text-gray-700 text-xs font-medium rounded-lg hover:bg-gray-100">
            <i class="fas fa-pen text-xs"></i> Edit
        </a>
        <a href="{{ route('salesportal.leads.convert', $lead) }}"
           class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-green-600 text-white text-xs font-medium rounded-lg hover:bg-green-700">
            <i class="fas fa-arrow-right-to-bracket text-xs"></i> Jadikan Request Pemasangan
        </a>
    </div>
    @endunless
</div>

<div class="bg-white rounded-xl border border-slate-200 max-w-3xl overflow-hidden">
    <div class="px-5 py-4 border-b border-gray-100 flex items-center justify-between gap-3">
        <div>
            <h2 class="text-lg font-semibold text-gray-800">{{ $lead->name }}</h2>
            <p class="text-xs text-gray-400 mt-0.5">Ditambahkan {{ $lead->created_at->translatedFormat('d M Y H:i') }}
                @if($lead->creator) oleh {{ $lead->creator->name }} @endif</p>
        </div>
        <span class="inline-flex items-center px-2.5 py-1 text-xs font-medium rounded-full {{ $bg }} {{ $txt }}">{{ $lbl }}</span>
    </div>

    <dl class="divide-y divide-gray-50">
        @php
        $rows = [
            ['WhatsApp',  $lead->whatsapp],
            ['Email',     $lead->email],
            ['NIK',       $lead->nik],
            ['Alamat',    $lead->address],
            ['Tipe Layanan', $lead->lead_type === 'dedicated' ? 'Dedicated' : 'Home (Rumahan)'],
            [$lead->lead_type === 'dedicated' ? 'Layanan' : 'Paket Diminati',
                $lead->lead_type === 'dedicated' ? $lead->service : $lead->package?->name],
            ['Internet Existing', $lead->existing_isp],
            ['Nominal Langganan Existing', $lead->existing_fee !== null ? 'Rp ' . number_format($lead->existing_fee, 0, ',', '.') : null],
            ['Catatan',   $lead->notes],
        ];
        @endphp
        @foreach($rows as [$label, $value])
        <div class="px-5 py-3 grid grid-cols-3 gap-3">
            <dt class="text-xs text-gray-500">{{ $label }}</dt>
            <dd class="col-span-2 text-sm text-gray-800 break-words">{{ $value ?: '—' }}</dd>
        </div>
        @endforeach

        <div class="px-5 py-3 grid grid-cols-3 gap-3">
            <dt class="text-xs text-gray-500">Lokasi</dt>
            <dd class="col-span-2 text-sm text-gray-800">
                @if($lat && $lng)
                <a href="https://www.google.com/maps?q={{ $lat }},{{ $lng }}" target="_blank" rel="noopener"
                   class="inline-flex items-center gap-1.5 text-blue-600 hover:underline">
                    <i class="fas fa-map-marker-alt"></i> {{ $lat }}, {{ $lng }} <i class="fas fa-external-link-alt text-xs"></i>
                </a>
                @else
                <span class="text-gray-400">—</span>
                @endif
            </dd>
        </div>

        @if($lead->isConverted())
        <div class="px-5 py-3 grid grid-cols-3 gap-3">
            <dt class="text-xs text-gray-500">Status Konversi</dt>
            <dd class="col-span-2 text-sm text-green-700">
                <i class="fas fa-check-circle"></i> Sudah menjadi request pemasangan
                @if($lead->converted_request_id) (#{{ $lead->converted_request_id }}) @endif
            </dd>
        </div>
        @endif
    </dl>
</div>

{{-- ── Card Progres Lead ──────────────────────────────────────────────── --}}
<div class="bg-white rounded-xl border border-slate-200 p-4 md:p-5 max-w-3xl mt-4">
    <div class="flex items-center gap-2 mb-3">
        <i class="fas fa-timeline text-purple-500"></i>
        <h3 class="text-sm font-semibold text-gray-800">Progres Lead</h3>
        <span class="text-xs text-gray-400">({{ $lead->progress->count() }})</span>
    </div>

    @if(!$lead->isConverted())
    {{-- Form tambah progres --}}
    <form method="POST" action="{{ route('salesportal.leads.progress', $lead) }}" class="mb-4 space-y-2">
        @csrf
        <textarea name="note" rows="2" maxlength="1000" required
                  class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-purple-500"
                  placeholder="Tulis progres follow-up (mis. sudah dihubungi, minta jadwal survei, dll.)">{{ old('note') }}</textarea>
        <div class="flex items-center gap-2 flex-wrap">
            <select name="status" class="px-3 py-1.5 border border-gray-300 rounded-lg text-sm bg-white focus:outline-none focus:ring-2 focus:ring-purple-500">
                <option value="">— Status tetap ({{ ucfirst($lead->status) }}) —</option>
                <option value="baru">Baru</option>
                <option value="dihubungi">Dihubungi</option>
                <option value="tertarik">Tertarik</option>
                <option value="batal">Batal</option>
            </select>
            <button type="submit" class="inline-flex items-center gap-1.5 px-4 py-1.5 bg-purple-600 text-white text-sm font-medium rounded-lg hover:bg-purple-700">
                <i class="fas fa-paper-plane text-xs"></i> Post Progres
            </button>
        </div>
        @error('note')<p class="text-red-500 text-xs">{{ $message }}</p>@enderror
    </form>
    @endif

    {{-- Timeline --}}
    @forelse($lead->progress as $prog)
    <div class="flex gap-3 pb-3 {{ !$loop->last ? 'border-l-2 border-gray-100 ml-1.5 pl-4 relative' : 'ml-1.5 pl-4 relative' }}">
        <span class="absolute -left-[7px] top-1 w-3 h-3 rounded-full bg-purple-500 border-2 border-white"></span>
        <div class="min-w-0 flex-1">
            <p class="text-sm text-gray-700 whitespace-pre-line">{{ $prog->note }}</p>
            <div class="flex items-center gap-2 mt-1 text-[11px] text-gray-400 flex-wrap">
                <span><i class="fas fa-user text-[10px] mr-1"></i>{{ $prog->creator?->name ?? '—' }}</span>
                <span>&middot; {{ $prog->created_at->diffForHumans() }}</span>
                @if($prog->status)
                <span class="inline-flex items-center px-1.5 py-0.5 rounded-full bg-purple-50 text-purple-600 font-medium">{{ ucfirst($prog->status) }}</span>
                @endif
            </div>
        </div>
    </div>
    @empty
    <p class="text-xs text-gray-400 text-center py-4">Belum ada progres. Tambahkan catatan follow-up pertama di atas.</p>
    @endforelse
</div>

{{-- Preview lokasi + foto (foto dari request hasil konversi, jika ada) --}}
@if($lat && $lng || $ktpUrl || $houseUrl || !empty($lead->photos))
<div class="grid grid-cols-1 lg:grid-cols-2 gap-4 max-w-3xl mt-4">
    @if($lat && $lng)
    <div class="bg-white rounded-xl border border-slate-200 p-3">
        <p class="text-xs font-medium text-gray-500 mb-2"><i class="fas fa-map text-red-500 mr-1"></i> Preview Lokasi</p>
        <div id="map" class="w-full rounded-lg border border-gray-200" style="height:220px"></div>
    </div>
    @endif
    @if($ktpUrl || $houseUrl)
    <div class="bg-white rounded-xl border border-slate-200 p-3">
        <p class="text-xs font-medium text-gray-500 mb-2"><i class="fas fa-camera text-blue-500 mr-1"></i> Foto (dari Request Pemasangan)</p>
        <div class="grid grid-cols-2 gap-3">
            <div>
                <p class="text-[11px] text-gray-400 mb-1">Foto KTP</p>
                @if($ktpUrl)
                <a href="{{ $ktpUrl }}" target="_blank" rel="noopener"><img src="{{ $ktpUrl }}" class="w-full h-32 object-cover rounded-lg border border-gray-200 hover:opacity-90"></a>
                @else <div class="w-full h-32 rounded-lg border border-dashed border-gray-200 flex items-center justify-center text-gray-300"><i class="fas fa-id-card text-2xl"></i></div> @endif
            </div>
            <div>
                <p class="text-[11px] text-gray-400 mb-1">Foto Rumah</p>
                @if($houseUrl)
                <a href="{{ $houseUrl }}" target="_blank" rel="noopener"><img src="{{ $houseUrl }}" class="w-full h-32 object-cover rounded-lg border border-gray-200 hover:opacity-90"></a>
                @else <div class="w-full h-32 rounded-lg border border-dashed border-gray-200 flex items-center justify-center text-gray-300"><i class="fas fa-house text-2xl"></i></div> @endif
            </div>
        </div>
    </div>
    @endif
    @if(!empty($lead->photos))
    <div class="bg-white rounded-xl border border-slate-200 p-3 lg:col-span-2">
        <p class="text-xs font-medium text-gray-500 mb-2"><i class="fas fa-images text-blue-500 mr-1"></i> Foto Dokumentasi ({{ count($lead->photos) }})</p>
        <div class="grid grid-cols-3 sm:grid-cols-5 gap-2">
            @foreach($lead->photos as $p)
            <a href="{{ \Illuminate\Support\Facades\Storage::url($p) }}" target="_blank" rel="noopener">
                <img src="{{ \Illuminate\Support\Facades\Storage::url($p) }}" class="w-full h-24 object-cover rounded-lg border border-gray-200 hover:opacity-90">
            </a>
            @endforeach
        </div>
    </div>
    @endif
</div>
@endif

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
