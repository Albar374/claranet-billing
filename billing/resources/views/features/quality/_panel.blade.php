{{-- KUALITAS KONEKSI: panel per pelanggan. Butuh $customer; opsional $variant = 'admin' (default) | 'portal'.
     Tidak pernah menggagalkan halaman: fitur mati / error → tidak tampil. --}}
@php
    $__variant = $variant ?? 'admin';
    $__q = null;
    try {
        if (isset($customer) && $customer && class_exists(\App\Support\Features\Quality\ConnectionQuality::class)) {
            $__q = \App\Support\Features\Quality\ConnectionQuality::forCustomer($customer);
        }
    } catch (\Throwable $e) { $__q = null; }
    $__on = is_array($__q) && !empty($__q['enabled']);
    // Portal: sembunyikan bila sama sekali tak ada data (mis. pelanggan IP statis).
    if ($__on && $__variant === 'portal' && empty($__q['available']) && ($__q['status'] ?? 'unknown') === 'unknown') $__on = false;
    if ($__on) {
        $__badge = [
            'green' => 'bg-green-100 text-green-700', 'blue' => 'bg-blue-100 text-blue-700',
            'amber' => 'bg-amber-100 text-amber-700', 'red' => 'bg-red-100 text-red-700', 'gray' => 'bg-gray-100 text-gray-600',
        ][$__q['color']] ?? 'bg-gray-100 text-gray-600';
        $__ring = [
            'green' => '#16a34a', 'blue' => '#2563eb', 'amber' => '#d97706', 'red' => '#dc2626', 'gray' => '#9ca3af',
        ][$__q['color']] ?? '#9ca3af';
        $__fmt = fn ($b) => \App\Support\Features\Quality\ConnectionQuality::formatBytes((int) $b);
        $__dt = function ($iso) { try { return $iso ? \Illuminate\Support\Carbon::parse($iso)->format('d/m H:i') : '-'; } catch (\Throwable $e) { return '-'; } };
        $__days = $__q['usage_7d'] ?? [];
        $__max = max(1, ...array_map(fn ($d) => (int) $d['download_bytes'] + (int) $d['upload_bytes'], $__days ?: [['download_bytes' => 0, 'upload_bytes' => 0]]));
        $__hari = ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'];
        $__statusText = ['online' => 'Online', 'offline' => 'Offline', 'unknown' => 'Tidak diketahui'][$__q['status']] ?? 'Tidak diketahui';
        $__statusDot = ['online' => 'bg-green-500', 'offline' => 'bg-red-500'][$__q['status']] ?? 'bg-gray-300';
        $__isPortal = $__variant === 'portal';
    }
@endphp
@if($__on)
<div class="bg-white {{ $__isPortal ? 'rounded-2xl' : 'rounded-xl' }} shadow-sm border border-gray-100 p-5">
    <div class="flex items-center justify-between mb-3 gap-2">
        <h3 class="{{ $__isPortal ? 'text-sm font-bold text-gray-700' : 'font-semibold text-gray-800' }} flex items-center gap-2">
            <i class="fas fa-signal {{ $__isPortal ? 'text-purple-500' : 'text-blue-500' }}"></i> Kualitas Koneksi
        </h3>
        <span class="inline-flex px-2 py-0.5 rounded-full text-xs font-medium {{ $__badge }}">{{ $__q['label'] }}</span>
    </div>

    <div class="flex items-center gap-4">
        {{-- Skor (cincin) --}}
        @php $__pct = $__q['score'] !== null ? max(0, min(100, (int) $__q['score'])) : 0; $__c = 2 * M_PI * 22; @endphp
        <svg width="60" height="60" viewBox="0 0 52 52" class="flex-shrink-0" role="img" aria-label="Skor {{ $__q['score'] ?? '-' }}">
            <circle cx="26" cy="26" r="22" fill="none" stroke="#f3f4f6" stroke-width="5"/>
            @if($__q['score'] !== null)
            <circle cx="26" cy="26" r="22" fill="none" stroke="{{ $__ring }}" stroke-width="5" stroke-linecap="round"
                    stroke-dasharray="{{ round($__c * $__pct / 100, 2) }} {{ round($__c, 2) }}" transform="rotate(-90 26 26)"/>
            @endif
            <text x="26" y="30" text-anchor="middle" font-size="13" font-weight="700" fill="#374151">{{ $__q['score'] ?? '–' }}</text>
        </svg>
        <div class="min-w-0 text-sm">
            <p class="flex items-center gap-1.5 text-gray-800 font-medium">
                <span class="inline-block w-2 h-2 rounded-full {{ $__statusDot }}"></span> {{ $__statusText }}
            </p>
            @if($__q['status'] === 'online' && $__q['online_since'])
            <p class="text-xs text-gray-500">sejak {{ $__dt($__q['online_since']) }}</p>
            @elseif(!empty($__q['last_disconnect']))
            <p class="text-xs text-gray-500">putus terakhir {{ $__dt($__q['last_disconnect']['at']) }}@unless($__isPortal) · {{ $__q['last_disconnect']['cause'] }}@endunless</p>
            @endif
            @if(!empty($__q['reason']) && !$__isPortal)
            <p class="text-xs text-gray-400 mt-0.5">{{ $__q['reason'] }}</p>
            @endif
        </div>
    </div>

    @if($__q['available'])
    <div class="grid grid-cols-3 gap-2 mt-4 text-center">
        <div class="rounded-lg bg-gray-50 py-2">
            <p class="text-[11px] text-gray-500">Putus 24 jam</p>
            <p class="text-base font-bold {{ $__q['disconnects_1d'] >= 3 ? 'text-red-600' : 'text-gray-800' }}">{{ $__q['disconnects_1d'] }}×</p>
        </div>
        <div class="rounded-lg bg-gray-50 py-2">
            <p class="text-[11px] text-gray-500">Putus 7 hari</p>
            <p class="text-base font-bold {{ $__q['disconnects_7d'] >= 6 ? 'text-red-600' : 'text-gray-800' }}">{{ $__q['disconnects_7d'] }}×</p>
        </div>
        <div class="rounded-lg bg-gray-50 py-2">
            <p class="text-[11px] text-gray-500">Uptime 7 hari</p>
            <p class="text-base font-bold text-gray-800">{{ $__q['uptime_pct_7d'] !== null ? number_format($__q['uptime_pct_7d'], 1, ',', '.') . '%' : '–' }}</p>
        </div>
    </div>

    {{-- Pemakaian 7 hari (batang: unduh + unggah) --}}
    <div class="mt-4">
        <div class="flex items-center justify-between text-[11px] text-gray-500 mb-1">
            <span>Pemakaian 7 hari</span>
            <span><i class="fas fa-arrow-down text-blue-500"></i> {{ $__fmt($__q['usage_total_7d']['download_bytes']) }} · <i class="fas fa-arrow-up text-emerald-500"></i> {{ $__fmt($__q['usage_total_7d']['upload_bytes']) }}</span>
        </div>
        <svg viewBox="0 0 210 70" class="w-full h-20" role="img" aria-label="Grafik pemakaian 7 hari">
            @foreach($__days as $__i => $__d)
                @php
                    $__dn = (int) $__d['download_bytes']; $__up = (int) $__d['upload_bytes'];
                    $__hDn = round(52 * $__dn / $__max, 1); $__hUp = round(52 * $__up / $__max, 1);
                    $__x = $__i * 30 + 6;
                    try { $__lbl = $__hari[\Illuminate\Support\Carbon::parse($__d['date'])->dayOfWeek] ?? ''; } catch (\Throwable $e) { $__lbl = ''; }
                @endphp
                <rect x="{{ $__x }}" y="0" width="18" height="56" rx="3" fill="#f9fafb"/>
                <rect x="{{ $__x }}" y="{{ 56 - $__hDn - $__hUp }}" width="18" height="{{ $__hUp }}" fill="#10b981"><title>{{ $__d['date'] }} unggah {{ $__fmt($__up) }}</title></rect>
                <rect x="{{ $__x }}" y="{{ 56 - $__hDn }}" width="18" height="{{ $__hDn }}" fill="#3b82f6"><title>{{ $__d['date'] }} unduh {{ $__fmt($__dn) }}</title></rect>
                <text x="{{ $__x + 9 }}" y="68" text-anchor="middle" font-size="8" fill="#9ca3af">{{ $__lbl }}</text>
            @endforeach
        </svg>
        @unless($__isPortal)
        <p class="text-[11px] text-gray-400">30 hari: ↓ {{ $__fmt($__q['usage_total_30d']['download_bytes']) }} · ↑ {{ $__fmt($__q['usage_total_30d']['upload_bytes']) }}</p>
        @endunless
    </div>
    @endif

    @if(!empty($__q['open_incident']))
    <div class="mt-3 text-xs bg-red-50 border border-red-100 text-red-700 rounded-lg px-3 py-2">
        <i class="fas fa-tower-broadcast mr-1"></i> Gangguan area: {{ $__q['open_incident']['title'] }}
    </div>
    @endif
    @if(!$__isPortal && !empty($__q['open_ticket']))
    <div class="mt-2 text-xs bg-blue-50 border border-blue-100 text-blue-700 rounded-lg px-3 py-2">
        <i class="fas fa-ticket mr-1"></i> Tiket terbuka:
        @if(\Illuminate\Support\Facades\Route::has('tickets.detail'))
            <a href="{{ route('tickets.detail', $__q['open_ticket']['id']) }}" class="underline">{{ $__q['open_ticket']['number'] }}</a>
        @else
            {{ $__q['open_ticket']['number'] }}
        @endif
    </div>
    @endif

    @if($__isPortal)
    <ul class="mt-3 space-y-1 text-xs text-gray-600">
        @foreach(array_slice($__q['tips'], 0, 2) as $__tip)
        <li class="flex gap-1.5"><i class="fas fa-lightbulb text-amber-400 mt-0.5"></i><span>{{ $__tip }}</span></li>
        @endforeach
    </ul>
    @else
    <details class="mt-3 text-xs text-gray-600">
        <summary class="cursor-pointer text-gray-500 hover:text-gray-700">Rincian skor &amp; tips</summary>
        @if(!empty($__q['penalties']))
        <ul class="mt-2 space-y-0.5">
            @foreach($__q['penalties'] as $__p)
            <li class="flex justify-between"><span>{{ $__p['label'] }}</span><span class="text-red-600 font-medium">−{{ $__p['points'] }}</span></li>
            @endforeach
        </ul>
        @endif
        @if(!empty($__q['causes_7d']))
        <p class="mt-2 text-gray-500">Penyebab putus 7 hari:
            @foreach($__q['causes_7d'] as $__cause => $__n){{ $__cause }} ({{ $__n }}×)@if(!$loop->last), @endif @endforeach
        </p>
        @endif
        <ul class="mt-2 list-disc pl-4 text-gray-400 space-y-0.5">
            @foreach(\App\Support\Features\Quality\ConnectionQuality::RULES as $__r)<li>{{ $__r }}</li>@endforeach
        </ul>
        <ul class="mt-2 space-y-1">
            @foreach($__q['tips'] as $__tip)
            <li class="flex gap-1.5"><i class="fas fa-lightbulb text-amber-400 mt-0.5"></i><span>{{ $__tip }}</span></li>
            @endforeach
        </ul>
        <p class="mt-2 text-gray-400">Diperbarui {{ $__dt($__q['generated_at']) }} (cache 5 menit)@if(\Illuminate\Support\Facades\Route::has('quality.index')) · <a href="{{ route('quality.index') }}" class="text-blue-600 hover:underline">Kualitas Koneksi</a>@endif</p>
    </details>
    @endif
</div>
@endif
