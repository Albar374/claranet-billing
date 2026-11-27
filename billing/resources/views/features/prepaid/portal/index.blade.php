@extends('portal.layout')
@section('title', 'Paket Prabayar')

@use('App\Support\Features\Prepaid\Prepaid')
@php
    $saldoUrl = \Illuminate\Support\Facades\Route::has('pelanggan.saldo.index') ? route('pelanggan.saldo.index') : null;
    $isolir = $customer->service_status === 'isolir';
@endphp

@section('content')

{{-- Kartu utama: masa aktif + saldo --}}
<div class="rounded-2xl p-6 text-white" style="background:linear-gradient(90deg,#0d9488 0%,#2563eb 100%);">
    <div class="flex items-center gap-4">
        <div class="w-16 h-16 rounded-2xl flex items-center justify-center shrink-0" style="background:rgba(255,255,255,.2);">
            <i class="fas fa-hourglass-half text-white text-3xl"></i>
        </div>
        <div class="min-w-0">
            <p class="text-white opacity-90 text-sm font-medium">Paket Prabayar</p>
            @if($active)
            <p class="text-2xl font-extrabold leading-tight">Aktif {{ $active['days_left'] }} hari lagi</p>
            <p class="text-white opacity-90 text-xs mt-1">Sampai {{ \Carbon\Carbon::parse($active['expires_at'])->format('d/m/Y H:i') }} · {{ $active['speed'] }}</p>
            @else
            <p class="text-2xl font-extrabold leading-tight">{{ $isolir ? 'Masa aktif habis' : 'Belum ada masa aktif' }}</p>
            <p class="text-white opacity-90 text-xs mt-1">Beli paket di bawah untuk mengaktifkan internet. Bayar dengan saldo.</p>
            @endif
        </div>
    </div>
    <div class="mt-4 flex items-center justify-between gap-3 rounded-xl px-4 py-3" style="background:rgba(255,255,255,.15);">
        <div class="text-sm">
            <p class="text-xs opacity-90">Saldo Kamu</p>
            <p class="text-xl font-extrabold leading-none">{{ Prepaid::rp($balance) }}</p>
        </div>
        @if($saldoUrl)
        <a href="{{ $saldoUrl }}" class="text-xs font-semibold px-3 py-2 rounded-xl" style="background:rgba(255,255,255,.2);">Top Up <i class="fas fa-chevron-right text-[10px]"></i></a>
        @endif
    </div>
</div>

@if($active)
<div class="bg-white rounded-2xl shadow-sm border-2 border-teal-200 p-5">
    <div class="flex items-start gap-3">
        <div class="w-11 h-11 rounded-xl bg-teal-100 flex items-center justify-center shrink-0"><i class="fas fa-wifi text-teal-600 text-lg"></i></div>
        <div class="flex-1 min-w-0">
            <p class="text-xs font-semibold text-teal-600 uppercase tracking-wide">Layanan aktif</p>
            <p class="text-lg font-bold text-gray-800 leading-tight">{{ $active['product_name'] }}</p>
            <p class="text-sm text-gray-500">{{ $active['speed'] }}</p>
        </div>
    </div>
    <div class="mt-4 grid grid-cols-2 gap-3">
        <div class="rounded-xl bg-teal-50 p-3">
            <p class="text-[11px] text-gray-500">Sisa masa aktif</p>
            <p class="text-base font-extrabold text-teal-600">{{ $active['days_left'] }} hari</p>
        </div>
        <div class="rounded-xl bg-gray-50 p-3">
            <p class="text-[11px] text-gray-500">Berakhir</p>
            <p class="text-base font-bold text-gray-800">{{ \Carbon\Carbon::parse($active['expires_at'])->format('d/m/Y H:i') }}</p>
        </div>
    </div>
    <p class="text-[11px] text-gray-400 mt-3">Membeli lagi saat masih aktif akan menyambung masa aktif dari tanggal berakhir di atas.</p>
</div>
@endif

{{-- Pilihan paket --}}
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5">
    <h3 class="text-sm font-bold text-gray-700 mb-3 flex items-center gap-2">
        <i class="fas fa-box text-teal-500"></i> Pilih Paket
    </h3>
    @if($products->isEmpty())
    <div class="text-center py-10">
        <div class="w-16 h-16 bg-teal-50 rounded-2xl flex items-center justify-center mx-auto mb-3">
            <i class="fas fa-hourglass-half text-teal-300 text-2xl"></i>
        </div>
        <p class="text-sm font-semibold text-gray-500">Belum Ada Paket</p>
        <p class="text-xs text-gray-400 mt-1">Paket prabayar untuk akun Anda belum tersedia. Hubungi customer service.</p>
    </div>
    @else
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
        @foreach($products as $p)
        @php $speed = Prepaid::speedLabel($p, $customer); $enough = $balance + 0.001 >= (float) $p->price; @endphp
        <div class="rounded-xl border {{ $enough ? 'border-teal-200' : 'border-gray-200' }} p-4 flex flex-col">
            <div class="flex items-start justify-between gap-2">
                <div class="min-w-0">
                    <p class="text-sm font-bold text-gray-800 truncate">{{ $p->name }}</p>
                    <p class="text-xs text-gray-500">{{ $speed }} · {{ $p->days }} hari</p>
                </div>
                <span class="shrink-0 text-sm font-extrabold text-teal-600">{{ Prepaid::rp((float) $p->price) }}</span>
            </div>
            @if($p->description)
            <p class="text-xs text-gray-500 mt-2">{{ $p->description }}</p>
            @endif
            <div class="mt-3 pt-3 border-t border-gray-100 mt-auto">
                @if(!$enough)
                <p class="text-[11px] text-gray-400 mb-2"><i class="fas fa-info-circle mr-1"></i>Saldo kurang {{ Prepaid::rp((float) $p->price - $balance) }}.</p>
                @endif
                <form method="POST" action="{{ route('pelanggan.prepaid.buy', $p->id) }}"
                      onsubmit="if(!confirm(@js('Beli ' . $p->name . ' (' . $p->days . ' hari) seharga ' . Prepaid::rp((float) $p->price) . '? Saldo akan langsung terpotong.'))) return false; this.querySelector('button').disabled = true; return true;">
                    @csrf
                    <button type="submit" @disabled(!$enough) class="w-full px-4 py-2.5 bg-teal-600 hover:bg-teal-700 text-white text-sm font-semibold rounded-xl disabled:opacity-50">
                        <i class="fas fa-cart-shopping mr-1"></i> Beli dengan Saldo
                    </button>
                </form>
            </div>
        </div>
        @endforeach
    </div>
    <p class="text-[11px] text-gray-400 mt-3">Dibayar dari saldo. Saat masa aktif habis, internet dinonaktifkan otomatis dan aktif kembali begitu Anda membeli paket.</p>
    @endif
</div>

{{-- Riwayat --}}
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5">
    <h3 class="text-sm font-bold text-gray-700 mb-4 flex items-center gap-2">
        <i class="fas fa-history text-teal-500"></i> Riwayat Masa Aktif
    </h3>
    @if($history->isEmpty())
    <p class="text-sm text-gray-400 text-center py-6">Belum ada riwayat.</p>
    @else
    <div class="space-y-2">
        @foreach($history as $h)
        @php
            $tone = match($h->status) {
                'active'    => 'bg-green-100 text-green-700',
                'cancelled' => 'bg-yellow-100 text-yellow-700',
                default     => 'bg-gray-100 text-gray-600',
            };
        @endphp
        <div class="flex items-center gap-3 p-3 rounded-xl bg-gray-50">
            <div class="w-10 h-10 rounded-xl flex items-center justify-center shrink-0 bg-teal-100">
                <i class="fas fa-hourglass-half text-teal-500 text-sm"></i>
            </div>
            <div class="flex-1 min-w-0">
                <p class="text-sm font-semibold text-gray-800 truncate">{{ $h->product_name ?: 'Masa aktif' }} · {{ $h->days }} hari</p>
                <p class="text-[11px] text-gray-400">{{ $h->started_at?->format('d/m/Y H:i') ?? '-' }} – {{ $h->expires_at?->format('d/m/Y H:i') ?? '-' }}</p>
            </div>
            <div class="text-right shrink-0">
                <p class="text-sm font-extrabold text-gray-700">{{ (float) $h->price > 0 ? Prepaid::rp((float) $h->price) : 'Gratis' }}</p>
                <span class="inline-flex px-2 py-0.5 rounded-full text-[10px] font-semibold {{ $tone }}">{{ $h->statusLabel() }}</span>
            </div>
        </div>
        @endforeach
    </div>
    @endif
</div>

@endsection
