{{-- FUP & NIGHT BOOST: kartu ringkas di dashboard portal. Butuh $customer. Fitur mati / paket tanpa FUP / error → tidak tampil. --}}
@php
    $__fup = null;
    try {
        if (isset($customer) && $customer && \Illuminate\Support\Facades\Route::has('pelanggan.fup')
            && \App\Support\Features\Fup\Fup::appliesTo($customer)) {
            $__fup = \App\Support\Features\Fup\Fup::status($customer);
        }
    } catch (\Throwable $e) { $__fup = null; }
@endphp
@if(is_array($__fup) && !empty($__fup['has_fup']))
@php
    $__total = $__fup['quota_gb'] !== null ? (float) $__fup['quota_gb'] + (float) $__fup['extra_gb'] : 0;
    $__pct = $__total > 0 ? min(100, round($__fup['used_gb'] / $__total * 100)) : 0;
@endphp
<a href="{{ route('pelanggan.fup') }}" class="block rounded-2xl p-4 text-white" style="background:linear-gradient(90deg,#4f46e5 0%,#0ea5e9 100%);">
    <div class="flex items-center justify-between gap-3">
        <div class="flex items-center gap-3 min-w-0">
            <div class="w-11 h-11 rounded-xl flex items-center justify-center shrink-0" style="background:rgba(255,255,255,.2);"><i class="fas {{ !empty($__fup['night']['active_now']) ? 'fa-moon' : 'fa-gauge-simple' }} text-xl"></i></div>
            <div class="min-w-0">
                @if($__fup['quota_gb'] !== null)
                <p class="text-sm font-bold truncate">Kuota {{ \App\Support\Features\Fup\Fup::gbLabel($__fup['used_gb']) }} / {{ \App\Support\Features\Fup\Fup::gbLabel($__total) }}</p>
                <p class="text-xs opacity-90">{{ $__fup['throttled'] ? 'Kuota habis · ' . $__fup['throttle_speed'] : $__pct . '% terpakai' }}{{ !empty($__fup['night']['active_now']) ? ' · Night Boost aktif' : '' }}</p>
                @else
                <p class="text-sm font-bold">Night Boost {{ $__fup['night']['start'] ?? '' }}–{{ $__fup['night']['end'] ?? '' }}</p>
                <p class="text-xs opacity-90">{{ !empty($__fup['night']['active_now']) ? 'Sedang aktif · ' : '' }}{{ $__fup['night']['speed'] ?? '' }}</p>
                @endif
            </div>
        </div>
        <span class="text-xs font-semibold px-3 py-2 rounded-xl shrink-0" style="background:rgba(255,255,255,.2);">{{ $__fup['throttled'] ? 'Tambah' : 'Lihat' }} <i class="fas fa-chevron-right text-[10px]"></i></span>
    </div>
    @if($__fup['quota_gb'] !== null)
    <div class="mt-3 w-full h-2 rounded-full" style="background:rgba(255,255,255,.25);">
        <div class="h-2 rounded-full" style="width: {{ $__pct }}%; background: {{ $__fup['throttled'] ? '#fca5a5' : '#ffffff' }};"></div>
    </div>
    @endif
</a>
@endif
