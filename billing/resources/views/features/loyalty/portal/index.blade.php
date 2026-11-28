@extends('portal.layout')
@section('title', 'Poin Loyalitas')

@use('App\Support\Features\Loyalty\Loyalty')
@section('content')

{{-- Kartu utama: saldo poin --}}
<div class="rounded-2xl p-6 text-white" style="background:linear-gradient(90deg,#f59e0b 0%,#ea580c 100%);">
    <div class="flex items-center gap-4">
        <div class="w-16 h-16 rounded-2xl flex items-center justify-center shrink-0" style="background:rgba(255,255,255,.2);">
            <i class="fas fa-star text-white text-3xl"></i>
        </div>
        <div class="min-w-0">
            <p class="text-white opacity-90 text-sm font-medium">Poin Loyalitas Kamu</p>
            <p class="text-3xl font-extrabold leading-tight">{{ Loyalty::fmt($balance) }} poin</p>
            @if($expiring)
            <p class="text-white opacity-90 text-xs mt-1"><i class="fas fa-hourglass-end mr-1"></i>{{ Loyalty::fmt($expiring['points']) }} poin hangus {{ $expiring['at']->format('d/m/Y') }}</p>
            @else
            <p class="text-white opacity-90 text-xs mt-1">Tukarkan poin dengan hadiah di bawah.</p>
            @endif
        </div>
    </div>
</div>

{{-- Hadiah --}}
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5">
    <h3 class="text-sm font-bold text-gray-700 mb-3 flex items-center gap-2">
        <i class="fas fa-gift text-amber-500"></i> Tukar Hadiah
    </h3>
    @if($rewards->isEmpty())
    <div class="text-center py-10">
        <div class="w-16 h-16 bg-amber-50 rounded-2xl flex items-center justify-center mx-auto mb-3">
            <i class="fas fa-gift text-amber-300 text-2xl"></i>
        </div>
        <p class="text-sm font-semibold text-gray-500">Belum Ada Hadiah</p>
        <p class="text-xs text-gray-400 mt-1">Hadiah penukaran poin belum tersedia. Kumpulkan terus poinmu!</p>
    </div>
    @else
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
        @foreach($rewards as $r)
        @php
            $enough = $balance >= (int) $r->points;
            $icon = match($r->type) { 'saldo' => 'fa-wallet', 'boost' => 'fa-bolt', default => 'fa-receipt' };
        @endphp
        <div class="rounded-xl border {{ $enough ? 'border-amber-200' : 'border-gray-200' }} p-4 flex flex-col">
            <div class="flex items-start justify-between gap-2">
                <div class="flex items-start gap-3 min-w-0">
                    <div class="w-10 h-10 rounded-xl bg-amber-100 flex items-center justify-center shrink-0"><i class="fas {{ $icon }} text-amber-600"></i></div>
                    <div class="min-w-0">
                        <p class="text-sm font-bold text-gray-800">{{ $r->name }}</p>
                        <p class="text-xs text-gray-500">{{ Loyalty::rewardDescription($r) }}</p>
                    </div>
                </div>
                <span class="shrink-0 text-sm font-extrabold text-amber-600">{{ Loyalty::fmt($r->points) }} poin</span>
            </div>
            <div class="mt-3 pt-3 border-t border-gray-100 mt-auto">
                @if(!$enough)
                <p class="text-[11px] text-gray-400 mb-2"><i class="fas fa-info-circle mr-1"></i>Poin kurang {{ Loyalty::fmt((int) $r->points - $balance) }}.</p>
                @endif
                <form method="POST" action="{{ route('pelanggan.loyalty.redeem', $r->id) }}"
                      onsubmit="if(!confirm(@js('Tukar ' . Loyalty::fmt($r->points) . ' poin dengan ' . $r->name . '?'))) return false; this.querySelector('button').disabled = true; return true;">
                    @csrf
                    <button type="submit" @disabled(!$enough) class="w-full px-4 py-2.5 bg-amber-500 hover:bg-amber-600 text-white text-sm font-semibold rounded-xl disabled:opacity-50">
                        <i class="fas fa-right-left mr-1"></i> Tukar Poin
                    </button>
                </form>
            </div>
        </div>
        @endforeach
    </div>
    @endif
</div>

{{-- Cara dapat poin --}}
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5">
    <h3 class="text-sm font-bold text-gray-700 mb-3 flex items-center gap-2">
        <i class="fas fa-circle-question text-amber-500"></i> Cara Mendapatkan Poin
    </h3>
    <ul class="space-y-2">
        @foreach($rules as $rule)
        <li class="flex items-start gap-2 text-sm text-gray-600"><i class="fas fa-check-circle text-amber-500 mt-0.5"></i> {{ $rule }}</li>
        @endforeach
    </ul>
</div>

{{-- Riwayat --}}
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5">
    <h3 class="text-sm font-bold text-gray-700 mb-4 flex items-center gap-2">
        <i class="fas fa-history text-amber-500"></i> Riwayat Poin
    </h3>
    @if($history->isEmpty())
    <p class="text-sm text-gray-400 text-center py-6">Belum ada riwayat poin.</p>
    @else
    <div class="space-y-2">
        @foreach($history as $h)
        <div class="flex items-center gap-3 p-3 rounded-xl bg-gray-50">
            <div class="w-10 h-10 rounded-xl flex items-center justify-center shrink-0 {{ $h->points >= 0 ? 'bg-green-100' : 'bg-red-100' }}">
                <i class="fas {{ $h->points >= 0 ? 'fa-plus text-green-600' : 'fa-minus text-red-500' }} text-sm"></i>
            </div>
            <div class="flex-1 min-w-0">
                <p class="text-sm font-semibold text-gray-800 truncate">{{ $h->notes ?: Loyalty::sourceLabel($h->source) }}</p>
                <p class="text-[11px] text-gray-400">{{ \Carbon\Carbon::parse($h->created_at)->format('d/m/Y H:i') }} @if($h->expires_at && $h->points > 0) · berlaku s/d {{ \Carbon\Carbon::parse($h->expires_at)->format('d/m/Y') }}@endif</p>
            </div>
            <p class="text-sm font-extrabold shrink-0 {{ $h->points >= 0 ? 'text-green-600' : 'text-red-500' }}">{{ $h->points > 0 ? '+' : '' }}{{ Loyalty::fmt((int) $h->points) }}</p>
        </div>
        @endforeach
    </div>
    @endif
</div>

@endsection
