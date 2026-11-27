{{--
    SMART DISPATCH — kotak "Saran Teknisi" di detail tiket admin (gangguan & pemasangan).
    Variabel: $ticket. Penugasan satu klik memakai route existing:
      pemasangan → installation-tickets.technicians (PUT technician_ids[])
      lainnya    → tickets.update (PUT judul/prioritas/status tetap + technician_ids[])
    Teknisi yang sudah ditugaskan tetap dipertahankan (ditambah, bukan diganti).
--}}
@php
    $sdOn = class_exists(\App\Support\Features\Dispatch\SmartDispatch::class);
    $sdEnabled = $sdOn && \App\Support\Features\Dispatch\SmartDispatch::enabled();
    $sdOpen = !in_array($ticket->status, ['resolved', 'closed'], true) && !$ticket->closed_at;
    $sdRows = ($sdEnabled && $sdOpen) ? \App\Support\Features\Dispatch\SmartDispatch::suggest($ticket, 3) : [];
    $sdTarget = $sdOn ? \App\Support\Features\Dispatch\SmartDispatch::ticketCoords($ticket) : null;
    $sdAssigned = $sdOn ? \App\Support\Features\Dispatch\SmartDispatch::assignedIds($ticket) : [];
    $sdInfo = ($sdEnabled && $sdAssigned) ? \App\Support\Features\Dispatch\SmartDispatch::technicianInfo($ticket) : null;
    $sdIsInstall = $ticket->type === 'pemasangan';
    $sdRoute = $sdIsInstall ? 'installation-tickets.technicians' : 'tickets.update';
    $sdCanRoute = \Illuminate\Support\Facades\Route::has($sdRoute);
    $sdSettingsRoute = \Illuminate\Support\Facades\Route::has('tickets.dispatch-settings.update');
    $sdSrc = ['perjalanan' => 'status perjalanan', 'gps' => 'GPS hari ini', 'absensi' => 'absensi hari ini', 'kantor' => 'kantor/home base'];
    $sdTone = ['on_the_way' => 'bg-blue-100 text-blue-700', 'arrived' => 'bg-indigo-100 text-indigo-700', 'working' => 'bg-amber-100 text-amber-700', 'done' => 'bg-green-100 text-green-700', 'assigned' => 'bg-gray-100 text-gray-600'];
@endphp
@if ($sdOn)
<div class="bg-white rounded-xl border border-gray-100 shadow-sm" id="saran-teknisi">
    <div class="px-5 py-3.5 border-b border-gray-100 flex items-center justify-between gap-2 flex-wrap">
        <h3 class="text-sm font-semibold text-gray-800"><i class="fas fa-route mr-2 text-blue-500"></i>Saran Teknisi</h3>
        @if ($sdInfo)
        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-medium {{ $sdTone[$sdInfo['status']] ?? $sdTone['assigned'] }}">
            {{ $sdInfo['name'] }}: {{ \App\Support\Features\Dispatch\SmartDispatch::statusLabel($sdInfo['status']) }}@if ($sdInfo['status'] === 'on_the_way' && $sdInfo['eta_minutes']) · ETA ±{{ $sdInfo['eta_minutes'] }} mnt @endif
        </span>
        @endif
    </div>
    <div class="px-5 py-4 space-y-3 text-sm">
        @if (!$sdEnabled)
            <p class="text-xs text-gray-400">Smart Dispatch nonaktif.</p>
        @elseif (!$sdOpen)
            <p class="text-xs text-gray-400">Tiket sudah selesai.</p>
        @elseif (!$sdRows)
            <p class="text-xs text-gray-400">Tidak ada teknisi lain yang bisa ditugaskan untuk tiket ini.</p>
        @else
            @unless ($sdTarget)
            <p class="text-[11px] text-amber-600"><i class="fas fa-location-crosshairs mr-1"></i>Koordinat pelanggan belum diisi — saran hanya berdasarkan beban tiket.</p>
            @endunless
            <ul class="divide-y divide-gray-100">
                @foreach ($sdRows as $i => $sd)
                <li class="py-2 flex items-center justify-between gap-3">
                    <div class="min-w-0">
                        <p class="text-sm font-medium text-gray-800 truncate">
                            <span class="text-gray-400 mr-1">{{ $i + 1 }}.</span>{{ $sd['name'] }}
                        </p>
                        <p class="text-[11px] text-gray-500">
                            @if ($sd['distance_km'] !== null)
                                ±{{ number_format($sd['distance_km'], 1, ',', '.') }} km ({{ $sdSrc[$sd['source']] ?? $sd['source'] }}) · ETA ±{{ $sd['eta_minutes'] }} mnt ·
                            @else
                                Lokasi tidak diketahui ·
                            @endif
                            {{ $sd['load'] }} tiket aktif
                        </p>
                    </div>
                    @if ($sdCanRoute)
                    <form method="POST" action="{{ route($sdRoute, $ticket) }}"
                          onsubmit="return confirm('Tugaskan {{ addslashes($sd['name']) }} ke tiket ini?')">
                        @csrf @method('PUT')
                        @unless ($sdIsInstall)
                        <input type="hidden" name="title" value="{{ $ticket->title }}">
                        <input type="hidden" name="priority" value="{{ $ticket->priority }}">
                        <input type="hidden" name="status" value="{{ $ticket->status }}">
                        @endunless
                        @foreach ($sdAssigned as $aid)
                        <input type="hidden" name="technician_ids[]" value="{{ $aid }}">
                        @endforeach
                        <input type="hidden" name="technician_ids[]" value="{{ $sd['id'] }}">
                        <button type="submit" class="shrink-0 inline-flex items-center gap-1 px-2.5 py-1.5 bg-blue-600 text-white text-xs font-medium rounded-lg hover:bg-blue-700">
                            <i class="fas fa-user-plus"></i> Tugaskan
                        </button>
                    </form>
                    @endif
                </li>
                @endforeach
            </ul>
            <p class="text-[11px] text-gray-400">Urutan: jarak dari lokasi terakhir hari ini (atau kantor) + beban tiket aktif.</p>
        @endif

        @if ($sdSettingsRoute)
        <details class="pt-2 border-t border-gray-100">
            <summary class="text-xs text-gray-500 cursor-pointer select-none"><i class="fas fa-sliders mr-1"></i>Pengaturan Smart Dispatch</summary>
            <form method="POST" action="{{ route('tickets.dispatch-settings.update') }}" class="mt-2 space-y-2 text-xs text-gray-700">
                @csrf @method('PUT')
                <label class="flex items-center gap-2"><input type="checkbox" name="dispatch_enabled" value="1" class="rounded border-gray-300 text-blue-600" {{ $sdEnabled ? 'checked' : '' }}> Aktifkan saran teknisi & status perjalanan</label>
                <label class="flex items-center gap-2"><input type="checkbox" name="dispatch_auto_assign" value="1" class="rounded border-gray-300 text-blue-600" {{ (string) setting('dispatch_auto_assign', '0') === '1' ? 'checked' : '' }}> Auto-assign tiket gangguan baru tanpa teknisi</label>
                <label class="flex items-center gap-2"><input type="checkbox" name="dispatch_notify_customer" value="1" class="rounded border-gray-300 text-blue-600" {{ (string) setting('dispatch_notify_customer', '1') !== '0' ? 'checked' : '' }}> Beri tahu pelanggan saat teknisi berangkat / tiba</label>
                <div class="flex items-center gap-3 flex-wrap">
                    <label class="flex items-center gap-1">Kecepatan
                        <input type="number" name="dispatch_speed_kmh" min="5" max="120" value="{{ (int) \App\Support\Features\Dispatch\SmartDispatch::speedKmh() }}" class="w-16 px-2 py-1 border border-gray-300 rounded"> km/jam</label>
                    <label class="flex items-center gap-1">1 tiket aktif =
                        <input type="number" name="dispatch_load_weight_km" min="0" max="100" step="0.5" value="{{ \App\Support\Features\Dispatch\SmartDispatch::loadWeightKm() }}" class="w-16 px-2 py-1 border border-gray-300 rounded"> km</label>
                </div>
                <button type="submit" class="px-3 py-1.5 bg-gray-800 text-white rounded-lg hover:bg-gray-900">Simpan</button>
            </form>
        </details>
        @endif
    </div>
</div>
@endif
