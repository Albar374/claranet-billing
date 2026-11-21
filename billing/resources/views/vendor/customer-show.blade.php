@extends('layouts.app')
@section('title', 'Pelanggan ' . $customer->name)
@section('breadcrumb')
<a href="{{ route('vendor.index') }}" class="text-gray-400 hover:text-gray-600"><i class="fas fa-screwdriver-wrench mr-1"></i> Vendor</a>
<span class="mx-1 text-gray-300">/</span>
<a href="{{ route('vendor.customers') }}" class="text-gray-400 hover:text-gray-600">Pelanggan</a>
<span class="mx-1 text-gray-300">/</span>
<span class="text-gray-700">{{ $customer->name }}</span>
@endsection

@section('content')
<div class="space-y-4">
    <div class="flex items-start justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">{{ $customer->name }}</h1>
            <p class="text-gray-500 text-sm mt-1">
                <span class="font-mono">{{ $customer->customer_id }}</span>
                @if($customer->vendor) · Vendor <a href="{{ route('vendor.show', $customer->vendor) }}" class="text-blue-600 hover:underline">{{ $customer->vendor->name }}</a>@else · Tidak terikat vendor @endif
            </p>
        </div>
        <a href="{{ url()->previous() !== url()->current() ? url()->previous() : route('vendor.customers') }}"
           class="inline-flex items-center gap-2 px-3 py-2 border border-gray-300 text-sm rounded-xl hover:bg-gray-50"><i class="fas fa-arrow-left"></i> Kembali</a>
    </div>

    @include('vendor._customer-detail', ['showVendor' => true])
</div>
@endsection
