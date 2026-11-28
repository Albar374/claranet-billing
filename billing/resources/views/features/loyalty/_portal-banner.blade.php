{{-- POIN LOYALITAS: banner dashboard portal pelanggan → halaman tukar poin. Tampil hanya bila fitur aktif. --}}
@php
    $__loyBal = null;
    try {
        if (\Illuminate\Support\Facades\Route::has('pelanggan.loyalty')
            && class_exists(\App\Support\Features\Loyalty\Loyalty::class)
            && \App\Support\Features\Loyalty\Loyalty::available(\App\Support\Features\Loyalty\Loyalty::conn($customer))
            && \App\Support\Features\Loyalty\Loyalty::eligible($customer)) {
            $__loyBal = \App\Support\Features\Loyalty\Loyalty::balance($customer);
        }
    } catch (\Throwable) { $__loyBal = null; }
@endphp
@if($__loyBal !== null)
<a href="{{ route('pelanggan.loyalty') }}" class="flex items-center justify-between rounded-2xl p-4 text-white" style="background:linear-gradient(90deg,#f59e0b 0%,#ea580c 100%);">
    <div class="flex items-center gap-3 min-w-0">
        <div class="w-11 h-11 rounded-xl flex items-center justify-center shrink-0" style="background:rgba(255,255,255,.2);"><i class="fas fa-gift text-xl"></i></div>
        <div class="min-w-0">
            <p class="text-sm font-bold">Poin Loyalitas: {{ \App\Support\Features\Loyalty\Loyalty::fmt($__loyBal) }} poin</p>
            <p class="text-xs opacity-90">Tukar poin dengan saldo, Speed Boost atau potongan tagihan</p>
        </div>
    </div>
    <span class="text-xs font-semibold px-3 py-2 rounded-xl shrink-0" style="background:rgba(255,255,255,.2);">Tukar <i class="fas fa-chevron-right text-[10px]"></i></span>
</a>
@endif
