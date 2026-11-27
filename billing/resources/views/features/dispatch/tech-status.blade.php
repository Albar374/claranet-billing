{{--
    SMART DISPATCH — kartu "Status Perjalanan" di detail tiket portal teknisi.
    Tombol Berangkat (ETA menit, default dari jarak @ dispatch_speed_kmh, bisa diubah) dan
    Tiba di lokasi. Mulai/Selesai tetap memakai alur tiket yang sudah ada.
    Variabel: $ticket, $companyQuery (opsional, "?c=b" untuk tiket DB B).
--}}
@php
    $tsOn = class_exists(\App\Support\Features\Dispatch\SmartDispatch::class)
        && \App\Support\Features\Dispatch\SmartDispatch::enabled()
        && \App\Support\Features\Dispatch\SmartDispatch::ready(\App\Support\Features\Dispatch\SmartDispatch::connOf($ticket))
        && \Illuminate\Support\Facades\Route::has('teknisi.tickets.otw');
    $tsDone = in_array($ticket->status, ['resolved', 'closed'], true) || $ticket->closed_at;
    if ($tsOn) {
        $tsRow = \App\Support\Features\Dispatch\SmartDispatch::latestRow($ticket);
        $tsStatus = \App\Support\Features\Dispatch\SmartDispatch::statusFor($ticket, $tsRow);
        $tsTarget = \App\Support\Features\Dispatch\SmartDispatch::ticketCoords($ticket);
        $tsEta = \App\Support\Features\Dispatch\SmartDispatch::defaultEta($ticket, (int) auth()->id());
        $tsSpeed = \App\Support\Features\Dispatch\SmartDispatch::speedKmh();
        $tsLabel = \App\Support\Features\Dispatch\SmartDispatch::statusLabel($tsStatus);
        $tsAt = $tsRow && $tsRow->created_at ? \Illuminate\Support\Carbon::parse($tsRow->created_at)->format('H:i') : null;
    }
    $tsQ = $companyQuery ?? '';
    $tsTone = ['on_the_way' => 'bg-blue-100 text-blue-700', 'arrived' => 'bg-indigo-100 text-indigo-700', 'working' => 'bg-amber-100 text-amber-700', 'done' => 'bg-green-100 text-green-700', 'assigned' => 'bg-gray-100 text-gray-600'];
@endphp
@if ($tsOn && !$tsDone)
<div class="bg-white rounded-xl border border-gray-100 shadow-sm" id="status-perjalanan"
     x-data="{ eta: {{ (int) $tsEta }}, edited: false, lat: '', lng: '',
              locate() {
                  if (!navigator.geolocation) return;
                  navigator.geolocation.getCurrentPosition((p) => {
                      this.lat = p.coords.latitude; this.lng = p.coords.longitude;
                      @if ($tsTarget)
                      if (!this.edited) {
                          const R = 6371, rad = (d) => d * Math.PI / 180;
                          const dLat = rad({{ $tsTarget['lat'] }} - this.lat), dLng = rad({{ $tsTarget['lng'] }} - this.lng);
                          const a = Math.sin(dLat/2)**2 + Math.cos(rad(this.lat)) * Math.cos(rad({{ $tsTarget['lat'] }})) * Math.sin(dLng/2)**2;
                          const km = R * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
                          this.eta = Math.max(5, Math.ceil(km / {{ $tsSpeed }} * 60));
                      }
                      @endif
                  }, () => {}, { enableHighAccuracy: true, timeout: 8000, maximumAge: 60000 });
              } }"
     x-init="locate()">
    <div class="px-5 py-3.5 border-b border-gray-100 flex items-center justify-between gap-2 flex-wrap">
        <h3 class="text-sm font-semibold text-gray-800"><i class="fas fa-motorcycle mr-2 text-blue-500"></i>Status Perjalanan</h3>
        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-medium {{ $tsTone[$tsStatus] ?? $tsTone['assigned'] }}">
            {{ $tsLabel }}@if ($tsAt) · {{ $tsAt }}@endif
        </span>
    </div>
    <div class="px-5 py-4 space-y-3">
        @if (in_array($tsStatus, ['assigned', 'on_the_way'], true))
        <form method="POST" action="{{ route('teknisi.tickets.otw', $ticket->id) . $tsQ }}" class="flex items-end gap-2 flex-wrap">
            @csrf
            <input type="hidden" name="lat" :value="lat">
            <input type="hidden" name="lng" :value="lng">
            <label class="text-xs text-gray-600">Perkiraan tiba (menit)
                <input type="number" name="eta_minutes" min="1" max="1440" x-model="eta" @input="edited = true"
                       class="block mt-1 w-28 px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            </label>
            <button type="submit" class="inline-flex items-center gap-1.5 px-3 py-2 bg-blue-600 text-white text-xs font-medium rounded-lg hover:bg-blue-700">
                <i class="fas fa-motorcycle"></i> {{ $tsStatus === 'on_the_way' ? 'Perbarui ETA' : 'Berangkat' }}
            </button>
        </form>
        @endif
        @if ($tsStatus === 'on_the_way')
        <form method="POST" action="{{ route('teknisi.tickets.arrived', $ticket->id) . $tsQ }}">
            @csrf
            <input type="hidden" name="lat" :value="lat">
            <input type="hidden" name="lng" :value="lng">
            <button type="submit" class="inline-flex items-center gap-1.5 px-3 py-2 bg-indigo-600 text-white text-xs font-medium rounded-lg hover:bg-indigo-700">
                <i class="fas fa-location-dot"></i> Tiba di lokasi
            </button>
        </form>
        @endif
        @if (in_array($tsStatus, ['arrived', 'working'], true))
        <p class="text-xs text-gray-500">Anda sudah di lokasi. Lanjutkan pekerjaan lalu tekan <span class="font-medium">Tandai Selesai</span> bila sudah beres.</p>
        @endif
        @if (\App\Support\Features\Dispatch\SmartDispatch::notifyCustomerEnabled())
        <p class="text-[11px] text-gray-400"><i class="fas fa-bell mr-1"></i>Pelanggan otomatis diberi tahu saat Anda berangkat & tiba.</p>
        @endif
    </div>
</div>
@endif
