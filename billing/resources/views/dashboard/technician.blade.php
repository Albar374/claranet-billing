@extends('layouts.app')
@section('title', 'Dashboard Teknisi')
@section('breadcrumb')
<span class="text-gray-400"><i class="fas fa-gauge-high mr-1"></i> Dashboard</span>
@endsection

@section('content')
@php
    $developerRoleContext = app(\App\Services\DeveloperRoleContextService::class);
    $actingRole = $developerRoleContext->activeRoleFor(auth()->user());
    // Rentang "bulan ini" (closed_at) — sama dgn angka kartu Selesai.
    $monthFrom = now()->startOfMonth()->toDateString();
    $monthTo   = now()->endOfMonth()->toDateString();
@endphp
<div class="space-y-6">

    {{-- Header --}}
    <div class="flex items-start justify-between gap-3">
        <div class="min-w-0">
            <h1 class="text-xl sm:text-2xl font-bold text-gray-800">Dashboard Teknisi</h1>
            <p class="text-gray-500 text-xs sm:text-sm mt-0.5">Selamat datang, <span class="font-semibold text-gray-700">{{ auth()->user()->name }}</span></p>
            <p class="text-gray-400 text-xs mt-0.5 hidden sm:block">{{ \Carbon\Carbon::now()->locale('id')->isoFormat('dddd, D MMMM YYYY') }}</p>
        </div>
    </div>

    @if($actingRole)
    <div class="bg-blue-50 border border-blue-200 rounded-xl px-4 py-3 text-sm text-blue-800 flex items-start gap-3">
        <i class="fas fa-user-shield mt-0.5 flex-shrink-0"></i>
        <div>
            <div class="font-semibold">Mode role aktif: {{ $actingRole->name }}</div>
            <div class="mt-0.5 text-blue-700">Dashboard mengikuti tampilan teknisi.</div>
        </div>
    </div>
    @endif

    {{-- ══ 4 STAT CARDS ══ --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">

        <a href="{{ route('tickets.index') }}" title="Lihat tiket gangguan aktif saya"
           class="bg-white rounded-2xl border border-gray-100 shadow-sm p-3 sm:p-5 hover:shadow-md hover:-translate-y-0.5 transition-all cursor-pointer">
            <div class="flex items-center justify-between mb-2">
                <div class="w-9 h-9 sm:w-11 sm:h-11 rounded-xl bg-red-100 flex items-center justify-center">
                    <i class="fas fa-ticket text-red-500 text-base sm:text-lg"></i>
                </div>
                <span class="text-2xl sm:text-3xl font-bold text-red-600">{{ $stats['complaint_active'] }}</span>
            </div>
            <p class="text-xs sm:text-sm font-semibold text-gray-700 leading-tight">Tiket Gangguan</p>
            <p class="text-xs text-gray-400 mt-0.5">Aktif</p>
        </a>

        <a href="{{ route('installation-tickets.index') }}" title="Lihat tiket pemasangan aktif saya"
           class="bg-white rounded-2xl border border-gray-100 shadow-sm p-3 sm:p-5 hover:shadow-md hover:-translate-y-0.5 transition-all cursor-pointer">
            <div class="flex items-center justify-between mb-2">
                <div class="w-9 h-9 sm:w-11 sm:h-11 rounded-xl bg-blue-100 flex items-center justify-center">
                    <i class="fas fa-screwdriver-wrench text-blue-500 text-base sm:text-lg"></i>
                </div>
                <span class="text-2xl sm:text-3xl font-bold text-blue-600">{{ $stats['install_active'] }}</span>
            </div>
            <p class="text-xs sm:text-sm font-semibold text-gray-700 leading-tight">Tiket Pemasangan</p>
            <p class="text-xs text-gray-400 mt-0.5">Aktif</p>
        </a>

        <a href="{{ route('technician-report.index', ['tab' => 'complaint', 'date_from' => $monthFrom, 'date_to' => $monthTo]) }}" title="Lihat gangguan selesai bulan ini"
           class="bg-white rounded-2xl border border-gray-100 shadow-sm p-3 sm:p-5 hover:shadow-md hover:-translate-y-0.5 transition-all cursor-pointer">
            <div class="flex items-center justify-between mb-2">
                <div class="w-9 h-9 sm:w-11 sm:h-11 rounded-xl bg-green-100 flex items-center justify-center">
                    <i class="fas fa-circle-check text-green-500 text-base sm:text-lg"></i>
                </div>
                <span class="text-2xl sm:text-3xl font-bold text-green-600">{{ $stats['complaint_done'] }}</span>
            </div>
            <p class="text-xs sm:text-sm font-semibold text-gray-700 leading-tight">Gangguan Selesai</p>
            <p class="text-xs text-gray-400 mt-0.5">Bulan ini</p>
        </a>

        <a href="{{ route('technician-report.index', ['tab' => 'install', 'date_from' => $monthFrom, 'date_to' => $monthTo]) }}" title="Lihat pemasangan selesai bulan ini"
           class="bg-white rounded-2xl border border-gray-100 shadow-sm p-3 sm:p-5 hover:shadow-md hover:-translate-y-0.5 transition-all cursor-pointer">
            <div class="flex items-center justify-between mb-2">
                <div class="w-9 h-9 sm:w-11 sm:h-11 rounded-xl bg-teal-100 flex items-center justify-center">
                    <i class="fas fa-plug-circle-check text-teal-500 text-base sm:text-lg"></i>
                </div>
                <span class="text-2xl sm:text-3xl font-bold text-teal-600">{{ $stats['install_done'] }}</span>
            </div>
            <p class="text-xs sm:text-sm font-semibold text-gray-700 leading-tight">Pasang Selesai</p>
            <p class="text-xs text-gray-400 mt-0.5">Bulan ini</p>
        </a>

    </div>

</div>
@endsection
