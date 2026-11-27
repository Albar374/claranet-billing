{{--
    SMART DISPATCH — kartu teknisi di detail tiket portal pelanggan (menuju lokasi / tiba / dikerjakan).
    Variabel: $ticket.
--}}
@php
    $pcInfo = (class_exists(\App\Support\Features\Dispatch\SmartDispatch::class) && \App\Support\Features\Dispatch\SmartDispatch::enabled())
        ? \App\Support\Features\Dispatch\SmartDispatch::technicianInfo($ticket) : null;
    $pcShow = $pcInfo && in_array($pcInfo['status'], ['on_the_way', 'arrived', 'working'], true);
    if ($pcShow) {
        $pcArrive = ($pcInfo['status'] === 'on_the_way' && $pcInfo['on_the_way_at'] && $pcInfo['eta_minutes'])
            ? \Illuminate\Support\Carbon::parse($pcInfo['on_the_way_at'])->addMinutes($pcInfo['eta_minutes']) : null;
        $pcIcon = ['on_the_way' => 'fa-motorcycle', 'arrived' => 'fa-location-dot', 'working' => 'fa-screwdriver-wrench'][$pcInfo['status']];
        $pcText = match ($pcInfo['status']) {
            'on_the_way' => 'Teknisi ' . $pcInfo['name'] . ' sedang menuju lokasi Anda' . ($pcInfo['eta_minutes'] ? ', perkiraan tiba ±' . $pcInfo['eta_minutes'] . ' menit.' : '.'),
            'arrived'    => 'Teknisi ' . $pcInfo['name'] . ' sudah tiba di lokasi Anda.',
            default      => 'Teknisi ' . $pcInfo['name'] . ' sedang mengerjakan tiket Anda.',
        };
    }
@endphp
@if ($pcShow)
<div class="bg-white rounded-2xl shadow-sm border border-blue-100 p-5">
    <div class="flex items-start gap-3">
        <div class="w-10 h-10 rounded-full bg-blue-50 flex items-center justify-center shrink-0">
            <i class="fas {{ $pcIcon }} text-blue-600"></i>
        </div>
        <div class="min-w-0 flex-1">
            <p class="text-sm font-bold text-gray-800">{{ \App\Support\Features\Dispatch\SmartDispatch::statusLabel($pcInfo['status']) }}</p>
            <p class="text-sm text-gray-600 mt-0.5">{{ $pcText }}</p>
            @if ($pcArrive)
            <p class="text-xs text-gray-400 mt-1">Perkiraan tiba sekitar pukul {{ $pcArrive->format('H:i') }}</p>
            @endif
            @if ($pcInfo['phone'])
            <a href="https://wa.me/{{ $pcInfo['phone'] }}" target="_blank" rel="noopener"
               class="inline-flex items-center gap-1 mt-2 px-3 py-1.5 bg-green-50 text-green-700 text-xs font-semibold rounded-lg hover:bg-green-100">
                <i class="fab fa-whatsapp"></i> Hubungi teknisi
            </a>
            @endif
        </div>
    </div>
</div>
@endif
