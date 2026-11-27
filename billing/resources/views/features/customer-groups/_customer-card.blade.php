{{-- AKUN INDUK: kartu keanggotaan di detail pelanggan (admin). Butuh $customer. Tidak tampil bila bukan anggota. --}}
@php
    $__cg = null;
    try {
        if (class_exists(\App\Support\Features\CustomerGroups::class) && \Illuminate\Support\Facades\Route::has('customer-groups.show')) {
            $__cg = \App\Support\Features\CustomerGroups::groupFor($customer);
        }
    } catch (\Throwable $e) { $__cg = null; }
@endphp
@if($__cg)
<div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5">
    <div class="flex items-center justify-between mb-2">
        <h3 class="font-semibold text-gray-800 flex items-center gap-2">
            <i class="fas fa-sitemap text-blue-500"></i> Akun Induk
        </h3>
        <span class="inline-flex px-2 py-0.5 rounded-full text-xs font-medium {{ $__cg->isConsolidated() ? 'bg-blue-100 text-blue-700' : 'bg-gray-100 text-gray-600' }}">{{ $__cg->modeLabel() }}</span>
    </div>
    <a href="{{ route('customer-groups.show', $__cg) }}" class="text-sm font-medium text-blue-700 hover:underline">{{ $__cg->name }}</a>
    <p class="text-xs text-gray-500 mt-1">PIC: {{ $__cg->pic_name ?: '-' }} @if($__cg->pic_phone) · {{ $__cg->pic_phone }} @endif</p>
    @if($__cg->isConsolidated() && !$__cg->notify_members)
    <p class="text-xs text-orange-600 mt-1"><i class="fas fa-bell-slash mr-1"></i> WA invoice pelanggan ini tidak dikirim — ditagih lewat tagihan gabungan ke PIC.</p>
    @endif
</div>
@endif
