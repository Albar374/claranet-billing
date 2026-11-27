@extends('portal.layout')
@section('title', 'Profil Saya')

@section('content')
@php
    $statusColor = ['active'=>'bg-purple-100 text-purple-700','suspended'=>'bg-red-100 text-red-700','inactive'=>'bg-gray-100 text-gray-600'];
    $statusLabel = ['active'=>'Aktif','suspended'=>'Ditangguhkan','inactive'=>'Tidak Aktif'];
@endphp

{{-- Header profil --}}
<div class="bg-purple-600 rounded-2xl p-5 text-white flex items-center gap-4" style="background:linear-gradient(90deg,var(--pt-g1) 0%,var(--pt-g2) 100%);">
    <div class="w-16 h-16 bg-white/20 rounded-2xl flex items-center justify-center shrink-0">
        <i class="fas fa-user text-white text-3xl"></i>
    </div>
    <div>
        <h2 class="text-xl font-bold">{{ $customer->name }}</h2>
        <p class="text-white opacity-90 text-sm">{{ $customer->customer_id }}</p>
        <span class="text-xs bg-white/20 rounded-full px-2.5 py-0.5 font-medium mt-1 inline-block">
            {{ $statusLabel[$customer->status] ?? $customer->status }}
        </span>
    </div>
</div>

{{-- Data Pribadi --}}
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5">
    <h3 class="text-sm font-bold text-gray-700 mb-4 flex items-center gap-2">
        <i class="fas fa-id-card text-blue-500"></i> Data Pribadi
    </h3>
    <div class="space-y-3">
        <div class="flex items-start gap-3 py-2 border-b border-gray-50">
            <div class="w-8 h-8 bg-gray-100 rounded-lg flex items-center justify-center shrink-0">
                <i class="fas fa-user text-gray-500 text-xs"></i>
            </div>
            <div>
                <p class="text-xs text-gray-400">Nama Lengkap</p>
                <p class="text-sm font-semibold text-gray-800">{{ $customer->name }}</p>
            </div>
        </div>
        @if($customer->email)
        <div class="flex items-start gap-3 py-2 border-b border-gray-50">
            <div class="w-8 h-8 bg-blue-100 rounded-lg flex items-center justify-center shrink-0">
                <i class="fas fa-envelope text-blue-500 text-xs"></i>
            </div>
            <div>
                <p class="text-xs text-gray-400">Email</p>
                <p class="text-sm font-semibold text-gray-800">{{ $customer->email }}</p>
            </div>
        </div>
        @endif
        @if($customer->phone)
        <div class="flex items-start gap-3 py-2 border-b border-gray-50">
            <div class="w-8 h-8 bg-purple-100 rounded-lg flex items-center justify-center shrink-0">
                <i class="fas fa-phone text-purple-500 text-xs"></i>
            </div>
            <div>
                <p class="text-xs text-gray-400">No. Telepon / WhatsApp</p>
                <p class="text-sm font-semibold text-gray-800">{{ $customer->phone }}</p>
            </div>
        </div>
        @endif
        @if($customer->address)
        <div class="flex items-start gap-3 py-2 border-b border-gray-50">
            <div class="w-8 h-8 bg-red-100 rounded-lg flex items-center justify-center shrink-0">
                <i class="fas fa-map-marker-alt text-red-500 text-xs"></i>
            </div>
            <div>
                <p class="text-xs text-gray-400">Alamat</p>
                <p class="text-sm font-semibold text-gray-800">{{ $customer->address }}</p>
            </div>
        </div>
        @endif
    </div>
</div>

{{-- Info Layanan --}}
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5">
    <h3 class="text-sm font-bold text-gray-700 mb-4 flex items-center gap-2">
        <i class="fas fa-wifi text-purple-500"></i> Informasi Layanan
    </h3>
    <div class="space-y-3">
        <div class="flex items-start gap-3 py-2 border-b border-gray-50">
            <div class="w-8 h-8 bg-purple-100 rounded-lg flex items-center justify-center shrink-0">
                <i class="fas fa-box text-purple-500 text-xs"></i>
            </div>
            <div>
                <p class="text-xs text-gray-400">Paket Internet</p>
                <p class="text-sm font-semibold text-gray-800">{{ $customer->package?->name ?? '-' }}</p>
                @if($customer->package?->price)
                <p class="text-xs text-gray-500">Rp {{ number_format($customer->package->price, 0, ',', '.') }}/bulan</p>
                @endif
            </div>
        </div>
        <div class="flex items-start gap-3 py-2 border-b border-gray-50">
            <div class="w-8 h-8 bg-blue-100 rounded-lg flex items-center justify-center shrink-0">
                <i class="fas fa-map text-blue-500 text-xs"></i>
            </div>
            <div>
                <p class="text-xs text-gray-400">Zona Layanan</p>
                <p class="text-sm font-semibold text-gray-800">{{ $customer->zone?->name ?? '-' }}</p>
            </div>
        </div>
        <div class="flex items-start gap-3 py-2 border-b border-gray-50">
            <div class="w-8 h-8 bg-yellow-100 rounded-lg flex items-center justify-center shrink-0">
                <i class="fas fa-calendar-alt text-yellow-500 text-xs"></i>
            </div>
            <div>
                <p class="text-xs text-gray-400">Tanggal Bergabung</p>
                <p class="text-sm font-semibold text-gray-800">
                    {{ $customer->join_date ? \Carbon\Carbon::parse($customer->join_date)->isoFormat('D MMMM YYYY') : '-' }}
                </p>
            </div>
        </div>
        <div class="flex items-start gap-3 py-2 border-b border-gray-50">
            <div class="w-8 h-8 bg-indigo-100 rounded-lg flex items-center justify-center shrink-0">
                <i class="fas fa-receipt text-indigo-500 text-xs"></i>
            </div>
            <div>
                <p class="text-xs text-gray-400">Tanggal Tagihan</p>
                <p class="text-sm font-semibold text-gray-800">Setiap tanggal {{ $customer->billing_date }}</p>
            </div>
        </div>
        @if($customer->pppoe_username)
        <div class="flex items-start gap-3 py-2">
            <div class="w-8 h-8 bg-gray-100 rounded-lg flex items-center justify-center shrink-0">
                <i class="fas fa-user-cog text-gray-500 text-xs"></i>
            </div>
            <div>
                <p class="text-xs text-gray-400">Username PPPoE</p>
                <p class="text-sm font-semibold text-gray-800 font-mono">{{ $customer->pppoe_username }}</p>
            </div>
        </div>
        @endif
    </div>
</div>

{{-- KONTRAK DIGITAL: status & link tanda tangan / unduh PDF --}}
@php
    $__kontrak = null;
    try {
        if (class_exists(\App\Support\Features\Contract::class) && \App\Support\Features\Contract::ready($customer->getConnectionName())) {
            $__kontrak = \App\Support\Features\Contract::forCustomer($customer);
        }
    } catch (\Throwable $e) { $__kontrak = null; }
@endphp
@if($__kontrak)
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5">
    <h3 class="text-sm font-bold text-gray-700 mb-3 flex items-center gap-2">
        <i class="fas fa-file-signature text-blue-500"></i> Kontrak Berlangganan
    </h3>
    <div class="flex items-start justify-between gap-3">
        <div>
            <p class="text-xs text-gray-400">Nomor Kontrak</p>
            <p class="text-sm font-semibold text-gray-800 font-mono">{{ $__kontrak->number }}</p>
            @if($__kontrak->isSigned())
            <p class="text-xs text-gray-500 mt-1">Ditandatangani {{ $__kontrak->signed_at?->format('d/m/Y H:i') }}</p>
            @endif
        </div>
        <span class="text-xs rounded-full px-2.5 py-0.5 font-medium shrink-0 {{ $__kontrak->isSigned() ? 'bg-green-100 text-green-700' : 'bg-yellow-100 text-yellow-700' }}">
            {{ $__kontrak->isSigned() ? 'Sudah Ditandatangani' : 'Menunggu Tanda Tangan' }}
        </span>
    </div>
    @if($__kontrak->isSigned())
    <a href="{{ \App\Support\Features\Contract::pdfUrl($__kontrak) }}"
       class="mt-4 w-full flex items-center justify-center gap-2 py-3 bg-blue-50 text-blue-700 font-semibold rounded-xl hover:bg-blue-100 transition-colors text-sm border border-blue-100">
        <i class="fas fa-file-pdf"></i> Unduh PDF Kontrak
    </a>
    @else
    <a href="{{ \App\Support\Features\Contract::signUrl($__kontrak) }}"
       class="mt-4 w-full flex items-center justify-center gap-2 py-3 bg-purple-600 text-white font-semibold rounded-xl hover:bg-purple-700 transition-colors text-sm">
        <i class="fas fa-pen-nib"></i> Baca & Tanda Tangani Kontrak
    </a>
    @endif
</div>
@endif

{{-- Tombol Logout --}}
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5">
    <form method="POST" action="{{ route('pelanggan.logout') }}">
        @csrf
        <button type="submit"
                class="w-full flex items-center justify-center gap-2 py-3 bg-red-50 text-red-600 font-semibold rounded-xl hover:bg-red-100 transition-colors text-sm border border-red-100">
            <i class="fas fa-sign-out-alt"></i> Keluar dari Portal
        </button>
    </form>
</div>
@endsection
