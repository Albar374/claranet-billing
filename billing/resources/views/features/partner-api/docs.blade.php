@extends('layouts.app')
@section('title', 'Dokumentasi API Mitra')
@section('breadcrumb')
<a href="{{ route('partner-api.index') }}" class="text-gray-400 hover:text-gray-600"><i class="fas fa-key mr-1"></i> Integrasi Mitra</a>
<span class="text-gray-300 mx-1">/</span><span class="text-gray-400">Dokumentasi</span>
@endsection

@section('content')
<div class="space-y-5 max-w-5xl">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Dokumentasi API &amp; Webhook Mitra</h1>
            <p class="text-gray-500 text-sm mt-1">Bagikan halaman ini ke mitra. @if(\App\Support\Features\PartnerApi\PartnerApi::enabled())Versi publik (tanpa login): <a href="{{ route('partner-docs.public') }}" target="_blank" class="text-blue-600 underline">{{ route('partner-docs.public') }}</a>@else Versi publik tersedia setelah fitur diaktifkan.@endif</p>
        </div>
        <a href="{{ route('partner-api.index') }}" class="px-4 py-2 bg-white border border-gray-200 text-gray-700 text-sm rounded-xl hover:bg-gray-50">Kembali</a>
    </div>
    @include('features.partner-api._docs-content', ['baseUrl' => $baseUrl])
</div>
@endsection
