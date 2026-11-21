@extends('layouts.staff-portal', ['portal' => 'sales'])
@section('title', 'Dashboard Sales')
@section('header', 'Dashboard Sales')

@section('content')
{{-- 3 ringkasan utama --}}
<div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-5">
    {{-- Total pelanggan (terpasang) --}}
    <a href="{{ route('salesportal.install-requests.index', ['status' => 'activated']) }}" title="Lihat pelanggan terpasang" class="block bg-white rounded-xl p-5 border border-slate-200 hover:shadow-md hover:-translate-y-0.5 transition cursor-pointer">
        <div class="flex items-center justify-between mb-3">
            <span class="text-xs text-slate-500">Total Pelanggan</span>
            <span class="w-9 h-9 rounded-lg bg-blue-50 flex items-center justify-center">
                <i class="fas fa-users text-blue-500"></i>
            </span>
        </div>
        <div class="text-3xl font-bold text-blue-600">{{ $stats['total'] }}</div>
        <div class="text-xs text-slate-400 mt-1">pelanggan yang sudah terpasang</div>
    </a>

    {{-- Menunggu pemasangan --}}
    <a href="{{ route('salesportal.install-requests.index', ['status' => 'menunggu']) }}" title="Lihat request menunggu pemasangan" class="block bg-white rounded-xl p-5 border border-slate-200 hover:shadow-md hover:-translate-y-0.5 transition cursor-pointer">
        <div class="flex items-center justify-between mb-3">
            <span class="text-xs text-slate-500">Menunggu Pemasangan</span>
            <span class="w-9 h-9 rounded-lg bg-amber-50 flex items-center justify-center">
                <i class="fas fa-hourglass-half text-amber-500"></i>
            </span>
        </div>
        <div class="text-3xl font-bold text-amber-600">{{ $stats['menunggu'] }}</div>
        <div class="text-xs text-slate-400 mt-1">request belum terpasang</div>
    </a>

    {{-- Terpasang bulan ini --}}
    <a href="{{ route('salesportal.install-requests.index', ['activated_month' => now()->format('Y-m')]) }}" title="Lihat terpasang bulan ini" class="block bg-white rounded-xl p-5 border border-slate-200 hover:shadow-md hover:-translate-y-0.5 transition cursor-pointer">
        <div class="flex items-center justify-between mb-3">
            <span class="text-xs text-slate-500">Terpasang Bulan Ini</span>
            <span class="w-9 h-9 rounded-lg bg-emerald-50 flex items-center justify-center">
                <i class="fas fa-circle-check text-emerald-500"></i>
            </span>
        </div>
        <div class="text-3xl font-bold text-emerald-600">{{ $stats['terpasang_bulan_ini'] }}</div>
        <div class="text-xs text-slate-400 mt-1">{{ now()->translatedFormat('F Y') }}</div>
    </a>
</div>

{{-- Ringkasan Lead & Request --}}
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-5">
    <a href="{{ route('salesportal.leads.index') }}" title="Lihat semua lead" class="block bg-white rounded-xl p-5 border border-slate-200 hover:shadow-md hover:-translate-y-0.5 transition cursor-pointer">
        <div class="flex items-center justify-between mb-3">
            <span class="text-xs text-slate-500">Total Lead</span>
            <span class="w-9 h-9 rounded-lg bg-sky-50 flex items-center justify-center"><i class="fas fa-user-plus text-sky-500"></i></span>
        </div>
        <div class="text-3xl font-bold text-sky-600">{{ $stats['lead_total'] }}</div>
        <div class="text-xs text-slate-400 mt-1">seluruh lead</div>
    </a>
    <a href="{{ route('salesportal.leads.index', ['status' => 'aktif']) }}" title="Lihat lead aktif" class="block bg-white rounded-xl p-5 border border-slate-200 hover:shadow-md hover:-translate-y-0.5 transition cursor-pointer">
        <div class="flex items-center justify-between mb-3">
            <span class="text-xs text-slate-500">Lead Aktif</span>
            <span class="w-9 h-9 rounded-lg bg-indigo-50 flex items-center justify-center"><i class="fas fa-fire text-indigo-500"></i></span>
        </div>
        <div class="text-3xl font-bold text-indigo-600">{{ $stats['lead_aktif'] }}</div>
        <div class="text-xs text-slate-400 mt-1">baru / dihubungi / tertarik</div>
    </a>
    <a href="{{ route('salesportal.leads.index', ['status' => 'konversi']) }}" title="Lihat lead terkonversi" class="block bg-white rounded-xl p-5 border border-slate-200 hover:shadow-md hover:-translate-y-0.5 transition cursor-pointer">
        <div class="flex items-center justify-between mb-3">
            <span class="text-xs text-slate-500">Lead Terkonversi</span>
            <span class="w-9 h-9 rounded-lg bg-green-50 flex items-center justify-center"><i class="fas fa-arrow-right-to-bracket text-green-500"></i></span>
        </div>
        <div class="text-3xl font-bold text-green-600">{{ $stats['lead_konversi'] }}</div>
        <div class="text-xs text-slate-400 mt-1">jadi request pemasangan</div>
    </a>
    <a href="{{ route('salesportal.install-requests.index') }}" title="Lihat semua request pemasangan" class="block bg-white rounded-xl p-5 border border-slate-200 hover:shadow-md hover:-translate-y-0.5 transition cursor-pointer">
        <div class="flex items-center justify-between mb-3">
            <span class="text-xs text-slate-500">Total Request</span>
            <span class="w-9 h-9 rounded-lg bg-purple-50 flex items-center justify-center"><i class="fas fa-file-signature text-purple-500"></i></span>
        </div>
        <div class="text-3xl font-bold text-purple-600">{{ $stats['request_total'] }}</div>
        <div class="text-xs text-slate-400 mt-1">semua request pemasangan</div>
    </a>
</div>

{{-- Aksi cepat --}}
<div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
    <div class="bg-white rounded-xl border border-slate-200 p-5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
            <h2 class="font-semibold text-sm text-slate-800">Lead Management</h2>
            <p class="text-xs text-slate-500 mt-0.5">Kelola calon pelanggan potensial sebelum jadi request.</p>
        </div>
        <div class="flex gap-2">
            <a href="{{ route('salesportal.leads.index') }}"
               class="inline-flex items-center gap-1.5 px-4 py-2 rounded-lg border border-slate-300 text-slate-700 text-sm font-medium hover:bg-slate-50">
                <i class="fas fa-list"></i> Daftar Lead
            </a>
            <a href="{{ route('salesportal.leads.create') }}"
               class="inline-flex items-center gap-1.5 px-4 py-2 rounded-lg bg-sky-600 text-white text-sm font-medium hover:bg-sky-700">
                <i class="fas fa-plus"></i> Tambah Lead
            </a>
        </div>
    </div>
    <div class="bg-white rounded-xl border border-slate-200 p-5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
            <h2 class="font-semibold text-sm text-slate-800">Request Pemasangan</h2>
            <p class="text-xs text-slate-500 mt-0.5">Daftarkan calon pelanggan baru untuk dipasang.</p>
        </div>
        <div class="flex gap-2">
            <a href="{{ route('salesportal.install-requests.index') }}"
               class="inline-flex items-center gap-1.5 px-4 py-2 rounded-lg border border-slate-300 text-slate-700 text-sm font-medium hover:bg-slate-50">
                <i class="fas fa-list"></i> Daftar Request
            </a>
            <a href="{{ route('salesportal.install-requests.create') }}"
               class="inline-flex items-center gap-1.5 px-4 py-2 rounded-lg bg-blue-600 text-white text-sm font-medium hover:bg-blue-700">
                <i class="fas fa-plus"></i> Buat Request
            </a>
        </div>
    </div>
</div>
@endsection
