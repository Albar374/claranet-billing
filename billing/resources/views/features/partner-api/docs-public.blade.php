@extends('layouts.bare', ['title' => 'Dokumentasi API Mitra — ' . setting('company_name', config('app.name'))])

@section('content')
<div class="flex-1 overflow-y-auto">
    <div class="max-w-5xl mx-auto px-4 py-8 space-y-5">
        <div>
            <h1 class="text-2xl font-bold text-gray-800 dark:text-gray-100">Dokumentasi API &amp; Webhook Mitra</h1>
            <p class="text-gray-500 text-sm mt-1">{{ setting('company_name', config('app.name')) }} — hubungi admin untuk mendapatkan kunci API atau mendaftarkan URL webhook Anda.</p>
        </div>
        @include('features.partner-api._docs-content', ['baseUrl' => $baseUrl])
    </div>
</div>
@endsection
