@extends('layouts.app')
@section('title', 'Pratinjau Template Kontrak')
@section('breadcrumb')
<a href="{{ route('contracts.templates.index') }}" class="text-gray-400 hover:text-gray-600"><i class="fas fa-file-lines mr-1"></i> Template Kontrak</a>
<span class="mx-2 text-gray-300">/</span>
<span class="text-gray-600">Pratinjau</span>
@endsection

@section('content')
<div class="space-y-5 max-w-4xl">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">{{ $template->name }}</h1>
            <p class="text-gray-500 text-sm mt-1">
                Pratinjau dengan data
                @if($sample) pelanggan <b>{{ $sample->name }}</b> ({{ $sample->customer_id }}) @else contoh @endif.
            </p>
        </div>
        <form method="GET" class="flex gap-2">
            <input type="number" name="customer_id" value="{{ request('customer_id') }}" placeholder="ID internal pelanggan"
                   class="w-44 px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            <button class="px-3 py-2 bg-gray-800 text-white text-sm rounded-lg hover:bg-gray-700"><i class="fas fa-rotate"></i></button>
        </form>
    </div>
    @include('features.contract.admin._tabs')
    <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-6 contract-doc">{!! $html !!}</div>
</div>
@include('features.contract.admin._doc-style')
@endsection
