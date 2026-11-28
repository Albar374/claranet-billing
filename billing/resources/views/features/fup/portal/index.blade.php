@extends('portal.layout')
@section('title', 'Kuota Internet')

@use('App\Support\Features\Fup\Fup')
@php
    $saldoUrl = \Illuminate\Support\Facades\Route::has('pelanggan.saldo.index') ? route('pelanggan.saldo.index') : null;
    $hasQuota = $fup['quota_gb'] !== null;
    $total = $hasQuota ? (float) $fup['quota_gb'] + (float) $fup['extra_gb'] : 0;
    $pct = $hasQuota && $total > 0 ? min(100, round($fup['used_gb'] / $total * 100)) : 0;
    $left = $hasQuota ? max(0, $total - $fup['used_gb']) : 0;
    $bar = $fup['throttled'] ? '#dc2626' : ($pct >= Fup::warningPercent() ? '#f59e0b' : '#16a34a');
    $periodEnd = \Carbon\Carbon::parse($fup['period']['end']);
@endphp

@section('content')

{{-- Kartu utama: pemakaian kuota --}}
<div class="rounded-2xl p-6 text-white" style="background:linear-gradient(90deg,#4f46e5 0%,#0ea5e9 100%);">
    <div class="flex items-center gap-4">
        <div class="w-16 h-16 rounded-2xl flex items-center justify-center shrink-0" style="background:rgba(255,255,255,.2);">
            <i class="fas fa-gauge-simple text-white text-3xl"></i>
        </div>
        <div class="min-w-0">
            <p class="text-white opacity-90 text-sm font-medium">Kuota Internet</p>
            @if($hasQuota)
            <p class="text-2xl font-extrabold leading-tight">{{ Fup::gbLabel($fup['used_gb']) }} <span class="text-base font-semibold opacity-90">/ {{ Fup::gbLabel($total) }}</span></p>
            <p class="text-white opacity-90 text-xs mt-1">Periode {{ \Carbon\Carbon::parse($fup['period']['start'])->format('d/m/Y') }} – {{ $periodEnd->format('d/m/Y') }}</p>
            @else
            <p class="text-2xl font-extrabold leading-tight">Tanpa batas kuota</p>
            <p class="text-white opacity-90 text-xs mt-1">Kecepatan paket {{ $fup['normal_speed'] }}</p>
            @endif
        </div>
    </div>
    @if($hasQuota)
    <div class="mt-4">
        <div class="w-full h-3 rounded-full" style="background:rgba(255,255,255,.25);">
            <div class="h-3 rounded-full" style="width: {{ $pct }}%; background: {{ $bar }};"></div>
        </div>
        <div class="flex justify-between text-xs mt-1 opacity-90">
            <span>{{ $pct }}% terpakai</span>
            <span>Sisa {{ Fup::gbLabel($left) }}</span>
        </div>
    </div>
    @endif
</div>

@if($fup['throttled'])
<div class="bg-red-50 border border-red-200 rounded-2xl p-4 text-sm text-red-700">
    <i class="fas fa-triangle-exclamation mr-1"></i> Kuota periode ini sudah habis. Kecepatan menjadi <b>{{ $fup['throttle_speed'] }}</b> sampai {{ $periodEnd->format('d/m/Y') }}. Beli tambahan kuota di bawah agar kecepatan kembali {{ $fup['normal_speed'] }}.
</div>
@endif

{{-- Info kecepatan --}}
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5">
    <h3 class="text-sm font-bold text-gray-700 mb-3 flex items-center gap-2"><i class="fas fa-bolt text-indigo-500"></i> Kecepatan</h3>
    <div class="grid grid-cols-2 gap-3">
        <div class="rounded-xl bg-gray-50 p-3">
            <p class="text-[11px] text-gray-500">Normal</p>
            <p class="text-base font-extrabold text-gray-800">{{ $fup['normal_speed'] }}</p>
        </div>
        @if($hasQuota)
        <div class="rounded-xl bg-gray-50 p-3">
            <p class="text-[11px] text-gray-500">Setelah kuota habis</p>
            <p class="text-base font-extrabold text-gray-800">{{ $fup['throttle_speed'] }}</p>
        </div>
        @endif
    </div>
    @if($fup['night'])
    <div class="mt-3 rounded-xl p-3 {{ $fup['night']['active_now'] ? 'bg-indigo-600 text-white' : 'bg-indigo-50 text-indigo-800' }}">
        <p class="text-sm font-bold"><i class="fas fa-moon mr-1"></i> Night Boost {{ $fup['night']['start'] }}–{{ $fup['night']['end'] }}{{ $fup['night']['active_now'] ? ' · sedang aktif' : '' }}</p>
        <p class="text-xs mt-0.5 {{ $fup['night']['active_now'] ? 'opacity-90' : '' }}">Kecepatan {{ $fup['night']['speed'] }}{{ $fup['night']['uncounted'] ? ' · pemakaian malam tidak mengurangi kuota' : '' }}.</p>
    </div>
    @endif
</div>

{{-- Tambahan kuota --}}
@if($hasQuota)
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5">
    <div class="flex items-center justify-between mb-3 gap-2">
        <h3 class="text-sm font-bold text-gray-700 flex items-center gap-2"><i class="fas fa-plus-circle text-indigo-500"></i> Tambah Kuota</h3>
        <span class="text-xs text-gray-500">Saldo {{ Fup::rp($balance) }} @if($saldoUrl)<a href="{{ $saldoUrl }}" class="text-indigo-600 font-semibold ml-1">Top Up</a>@endif</span>
    </div>
    @if($products->isEmpty())
    <p class="text-sm text-gray-400 text-center py-6">Belum ada produk tambahan kuota. Hubungi customer service.</p>
    @else
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
        @foreach($products as $p)
        @php $enough = $balance + 0.001 >= (float) $p->price; @endphp
        <div class="rounded-xl border {{ $enough ? 'border-indigo-200' : 'border-gray-200' }} p-4 flex flex-col">
            <div class="flex items-start justify-between gap-2">
                <div class="min-w-0">
                    <p class="text-sm font-bold text-gray-800 truncate">{{ $p->name }}</p>
                    <p class="text-xs text-gray-500">+{{ Fup::gbLabel((float) $p->gb) }} · {{ $p->days > 0 ? $p->days . ' hari' : 'sampai akhir periode' }}</p>
                </div>
                <span class="shrink-0 text-sm font-extrabold text-indigo-600">{{ Fup::rp((float) $p->price) }}</span>
            </div>
            @if($p->description)<p class="text-xs text-gray-500 mt-2">{{ $p->description }}</p>@endif
            <div class="mt-3 pt-3 border-t border-gray-100 mt-auto">
                @if(!$enough)
                <p class="text-[11px] text-gray-400 mb-2"><i class="fas fa-info-circle mr-1"></i>Saldo kurang {{ Fup::rp((float) $p->price - $balance) }}.</p>
                @endif
                <form method="POST" action="{{ route('pelanggan.fup.buy', $p->id) }}"
                      onsubmit="if(!confirm(@js('Beli ' . $p->name . ' (+' . Fup::gbLabel((float) $p->gb) . ') seharga ' . Fup::rp((float) $p->price) . '? Saldo akan langsung terpotong.'))) return false; this.querySelector('button').disabled = true; return true;">
                    @csrf
                    <button type="submit" @disabled(!$enough) class="w-full px-4 py-2.5 bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold rounded-xl disabled:opacity-50">
                        <i class="fas fa-cart-shopping mr-1"></i> Beli dengan Saldo
                    </button>
                </form>
            </div>
        </div>
        @endforeach
    </div>
    <p class="text-[11px] text-gray-400 mt-3">Tambahan kuota berlaku untuk periode tagihan berjalan dan langsung mengembalikan kecepatan normal bila kuota tersedia kembali.</p>
    @endif
</div>
@endif

@if($history->isNotEmpty())
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5">
    <h3 class="text-sm font-bold text-gray-700 mb-4 flex items-center gap-2"><i class="fas fa-history text-indigo-500"></i> Riwayat Tambahan Kuota</h3>
    <div class="space-y-2">
        @foreach($history as $h)
        <div class="flex items-center gap-3 p-3 rounded-xl bg-gray-50">
            <div class="w-10 h-10 rounded-xl flex items-center justify-center shrink-0 bg-indigo-100"><i class="fas fa-database text-indigo-500 text-sm"></i></div>
            <div class="flex-1 min-w-0">
                <p class="text-sm font-semibold text-gray-800 truncate">{{ $h->name ?: 'Tambahan kuota' }} · {{ Fup::gbLabel((float) $h->gb) }}</p>
                <p class="text-[11px] text-gray-400">{{ $h->created_at?->format('d/m/Y H:i') }} · berlaku s/d {{ $h->expires_at?->format('d/m/Y H:i') ?? '-' }}</p>
            </div>
            <p class="text-sm font-extrabold text-gray-700 shrink-0">{{ (float) $h->price > 0 ? Fup::rp((float) $h->price) : 'Gratis' }}</p>
        </div>
        @endforeach
    </div>
</div>
@endif

@endsection
