{{-- POIN LOYALITAS: panel detail pelanggan (admin). Tampil hanya bila fitur aktif. Kartu saldo poin bawaan tetap di atas. --}}
@php
    $__loy = null;
    try {
        if (class_exists(\App\Support\Features\Loyalty\Loyalty::class)
            && \App\Support\Features\Loyalty\Loyalty::available(\App\Support\Features\Loyalty\Loyalty::conn($customer))
            && \Illuminate\Support\Facades\Route::has('loyalty.adjust.store')) {
            $__u = auth()->user();
            $__ctx = app(\App\Services\DeveloperRoleContextService::class);
            $__loy = [
                'balance'  => \App\Support\Features\Loyalty\Loyalty::balance($customer),
                'expiring' => \App\Support\Features\Loyalty\Loyalty::expiring($customer),
                'eligible' => \App\Support\Features\Loyalty\Loyalty::eligible($customer),
                'canView'  => $__u && ($__ctx->canUseDeveloperBypass($__u) || $__u->hasRole('Administrator') || $__ctx->canAccessPermission($__u, 'loyalty.index')),
                'canEdit'  => $__u && ($__ctx->canUseDeveloperBypass($__u) || $__u->hasRole('Administrator') || $__ctx->canAccessPermission($__u, 'loyalty.index.edit')),
            ];
        }
    } catch (\Throwable) { $__loy = null; }
@endphp
@if($__loy)
<div class="bg-white rounded-xl border border-amber-200 shadow-sm p-5 space-y-3" x-data="{ open: false }">
    <div class="flex items-center justify-between">
        <h3 class="font-semibold text-gray-800 flex items-center gap-2"><i class="fas fa-gift text-amber-500"></i> Program Poin</h3>
        @if($__loy['canView'])
        <a href="{{ route('loyalty.index', ['search' => $customer->customer_id]) }}" class="text-xs text-amber-700 hover:underline">Ledger →</a>
        @endif
    </div>
    @unless($__loy['eligible'])
    <p class="text-xs text-gray-500">Pelanggan mitra tidak mengikuti program poin (lihat pengaturan Poin Loyalitas).</p>
    @endunless
    <div class="flex items-center justify-between text-sm">
        <span class="text-gray-500">Saldo poin</span>
        <span class="font-bold text-amber-600">{{ \App\Support\Features\Loyalty\Loyalty::fmt($__loy['balance']) }}</span>
    </div>
    @if($__loy['expiring'])
    <div class="flex items-center justify-between text-sm">
        <span class="text-gray-500">Akan hangus</span>
        <span class="font-semibold text-red-600">{{ \App\Support\Features\Loyalty\Loyalty::fmt($__loy['expiring']['points']) }} · {{ $__loy['expiring']['at']->format('d/m/Y') }}</span>
    </div>
    @endif
    @if($__loy['canEdit'])
    <button type="button" @click="open = !open" class="text-xs text-blue-600 hover:underline"><i class="fas fa-pen-to-square mr-1"></i> Koreksi poin</button>
    <form method="POST" action="{{ route('loyalty.adjust.store') }}" x-show="open" x-cloak class="space-y-2">
        @csrf
        <input type="hidden" name="customer_id" value="{{ $customer->id }}">
        <div class="grid grid-cols-3 gap-2">
            <input type="number" name="points" required placeholder="+/- poin" class="px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-amber-500">
            <input type="text" name="note" required maxlength="200" placeholder="Alasan" class="col-span-2 px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-amber-500">
        </div>
        <button type="submit" class="w-full px-3 py-2 bg-amber-500 hover:bg-amber-600 text-white text-sm font-semibold rounded-lg">Simpan Koreksi</button>
    </form>
    @endif
</div>
@endif
