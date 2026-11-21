@extends('layouts.staff-portal', ['portal' => 'teknisi'])
@section('title', 'Pelanggan ' . $customer->name)
@section('header', 'Detail Pelanggan Vendor')

@section('content')
<div class="space-y-4">
    <div class="flex items-start justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-xl font-bold text-gray-800">{{ $customer->name }}</h1>
            <p class="text-gray-500 text-sm"><span class="font-mono">{{ $customer->customer_id }}</span> · {{ $vendor->name }}</p>
        </div>
        <a href="{{ route('teknisi.vendor.customers') }}"
           class="inline-flex items-center gap-2 px-3 py-1.5 border border-gray-300 text-sm rounded-lg hover:bg-gray-50"><i class="fas fa-arrow-left"></i> Kembali</a>
    </div>

    @include('vendor._customer-detail', ['showVendor' => false])
</div>
@endsection
