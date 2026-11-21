{{-- Halaman pengganti laporan yang seluruh isinya pemasukan mitra, untuk role selain Developer. --}}
@extends('layouts.app')
@section('title', $title ?? 'Laporan Kemitraan')
@section('breadcrumb')
<a href="#" class="text-gray-400 hover:text-gray-600"><i class="fas fa-handshake mr-1"></i> Kemitraan</a>
<span class="mx-1 text-gray-300">/</span>
<span class="text-gray-700">{{ $title ?? 'Laporan Kemitraan' }}</span>
@endsection

@section('content')
<div class="space-y-5">
    <div>
        <h1 class="text-2xl font-bold text-gray-800">{{ $title ?? 'Laporan Kemitraan' }}</h1>
    </div>
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm px-6 py-14 text-center">
        <i class="fas fa-lock text-gray-300 text-4xl mb-3 block"></i>
        <p class="text-sm font-semibold text-gray-700">Laporan ini disembunyikan</p>
        <p class="text-sm text-gray-400 mt-1">Total pemasukan / pendapatan mitra hanya dapat dilihat oleh role Developer.</p>
    </div>
</div>
@endsection
