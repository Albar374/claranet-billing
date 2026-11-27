@extends('portal.layout')
@section('title', 'Ajak Teman')

@section('content')

@if(!$enabled)
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-8 text-center">
    <div class="w-16 h-16 bg-gray-100 rounded-2xl flex items-center justify-center mx-auto mb-3">
        <i class="fas fa-user-group text-gray-300 text-2xl"></i>
    </div>
    <p class="text-sm font-semibold text-gray-600">Program ajak teman sedang tidak aktif</p>
</div>
@else

{{-- Header --}}
<div class="rounded-2xl p-6 text-white" style="background:linear-gradient(90deg,var(--pt-g1) 0%,var(--pt-alt) 100%);">
    <div class="flex items-center gap-4">
        <div class="w-16 h-16 bg-white/20 rounded-2xl flex items-center justify-center shrink-0">
            <i class="fas fa-gift text-white text-3xl"></i>
        </div>
        <div>
            <p class="text-white opacity-90 text-sm font-medium">Ajak teman pasang internet</p>
            <p class="text-xl font-extrabold leading-tight">Dapatkan {{ $rewardLabel }}</p>
            <p class="text-white opacity-90 text-xs mt-1">untuk setiap teman yang bergabung{{ $refereeLabel ? ' — teman Anda dapat ' . $refereeLabel : '' }}</p>
        </div>
    </div>
</div>

{{-- Kode & share --}}
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5" x-data="{ copied: false }">
    <p class="text-xs font-semibold text-gray-500 mb-2">Kode referal Anda</p>
    <div class="flex items-center gap-2">
        <div class="flex-1 text-center font-mono text-2xl font-extrabold tracking-widest text-indigo-600 bg-indigo-50 border-2 border-dashed border-indigo-200 rounded-xl py-3">{{ $code }}</div>
        <button type="button" @click="navigator.clipboard?.writeText(@js($code)); copied = true; setTimeout(() => copied = false, 1500)"
                class="w-12 h-12 rounded-xl bg-gray-100 hover:bg-gray-200 text-gray-600 flex items-center justify-center shrink-0" title="Salin kode">
            <i class="fas" :class="copied ? 'fa-check text-green-600' : 'fa-copy'"></i>
        </button>
    </div>
    <div class="grid grid-cols-2 gap-2 mt-4">
        <a href="https://wa.me/?text={{ rawurlencode($shareText) }}" target="_blank" rel="noopener"
           class="flex items-center justify-center gap-2 py-3 rounded-xl text-white text-sm font-semibold" style="background:#25d366">
            <i class="fab fa-whatsapp text-lg"></i> Bagikan via WA
        </a>
        <button type="button" @click="navigator.clipboard?.writeText(@js($shareUrl)); copied = true; setTimeout(() => copied = false, 1500)"
                class="flex items-center justify-center gap-2 py-3 rounded-xl bg-gray-100 hover:bg-gray-200 text-gray-700 text-sm font-semibold">
            <i class="fas fa-link"></i> Salin link
        </button>
    </div>
    <p class="text-[11px] text-gray-400 mt-3"><i class="fas fa-info-circle mr-1"></i>Teman cukup memasukkan kode ini di kolom <strong>Kode Promo / Referal</strong> saat mendaftar pemasangan.</p>
</div>

@if($credit > 0)
<div class="bg-green-50 border border-green-200 rounded-2xl p-4 flex items-center gap-3">
    <i class="fas fa-ticket text-green-600 text-xl"></i>
    <div class="text-sm text-green-800">Kredit potongan tagihan Anda: <strong>Rp {{ number_format($credit, 0, ',', '.') }}</strong><div class="text-xs text-green-700">Otomatis memotong tagihan berikutnya.</div></div>
</div>
@endif

{{-- Teman yang diajak --}}
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5">
    <h3 class="text-sm font-bold text-gray-700 mb-4 flex items-center gap-2">
        <i class="fas fa-users text-indigo-500"></i> Teman yang Anda Ajak
        <span class="ml-auto text-xs font-semibold text-gray-400">{{ $referrals->count() }}</span>
    </h3>
    @forelse($referrals as $r)
    @php $nm = $names[$r->referee_customer_id] ?? 'Teman'; $nm = \Illuminate\Support\Str::mask(trim(\Illuminate\Support\Str::before($nm, ' ')) ?: $nm, '*', 3); @endphp
    <div class="flex items-center gap-3 py-2.5 border-b border-gray-50 last:border-0">
        <div class="w-9 h-9 rounded-full bg-indigo-50 flex items-center justify-center shrink-0"><i class="fas fa-user text-indigo-400 text-sm"></i></div>
        <div class="flex-1 min-w-0">
            <p class="text-sm font-semibold text-gray-700 truncate">{{ $nm }}</p>
            <p class="text-[11px] text-gray-400">{{ $r->created_at?->isoFormat('D MMM YYYY') }}</p>
        </div>
        @if($r->status === 'rewarded')
            <span class="text-xs font-semibold px-2 py-1 rounded-lg bg-green-100 text-green-700">
                +{{ $r->reward_type === 'points' ? number_format((float) $r->reward_value, 0, ',', '.') . ' poin' : 'Rp ' . number_format((float) $r->reward_value, 0, ',', '.') }}
            </span>
        @elseif($r->status === 'pending')
            <span class="text-xs font-semibold px-2 py-1 rounded-lg bg-amber-100 text-amber-700">Menunggu</span>
        @else
            <span class="text-xs font-semibold px-2 py-1 rounded-lg bg-gray-100 text-gray-500">Batal</span>
        @endif
    </div>
    @empty
    <div class="text-center py-8">
        <div class="w-14 h-14 bg-indigo-50 rounded-2xl flex items-center justify-center mx-auto mb-3"><i class="fas fa-user-plus text-indigo-300 text-xl"></i></div>
        <p class="text-sm font-semibold text-gray-500">Belum ada teman yang bergabung</p>
        <p class="text-xs text-gray-400 mt-1">Bagikan kode Anda sekarang!</p>
    </div>
    @endforelse
</div>
@endif

@endsection
