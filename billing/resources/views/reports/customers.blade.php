@extends('layouts.app')
@section('title', 'Laporan Pelanggan')
@section('breadcrumb')
<a href="{{ route('reports.index') }}" class="text-gray-400 hover:text-gray-600">Laporan</a>
<span class="mx-2 text-gray-300">/</span>
<span class="text-gray-600">Pelanggan</span>
@endsection

@section('content')
<div class="space-y-5">

    <div>
        <h1 class="text-2xl font-bold text-gray-800">Laporan Pelanggan</h1>
        <p class="text-gray-500 text-sm mt-1">Statistik dan distribusi pelanggan</p>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">

        <!-- By Status -->
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5">
            <h3 class="font-semibold text-gray-800 mb-4">Status Pelanggan</h3>
            <div class="space-y-3">
                @foreach($byStatus as $item)
                @php
                    $colors = ['active' => 'bg-green-500', 'suspended' => 'bg-yellow-500', 'pending' => 'bg-gray-400', 'disconnected' => 'bg-red-500'];
                    $total = $byStatus->sum('total');
                    $pct = $total > 0 ? round($item->total / $total * 100) : 0;
                @endphp
                <div>
                    <div class="flex items-center justify-between text-sm mb-1">
                        <span class="capitalize text-gray-700">{{ $item->status }}</span>
                        <span class="font-semibold text-gray-800">{{ $item->total }} ({{ $pct }}%)</span>
                    </div>
                    <div class="w-full bg-gray-100 rounded-full h-2">
                        <div class="{{ $colors[$item->status] ?? 'bg-gray-400' }} h-2 rounded-full" style="width: {{ $pct }}%"></div>
                    </div>
                </div>
                @endforeach
            </div>
        </div>

        <!-- By Package -->
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5">
            <h3 class="font-semibold text-gray-800 mb-4">Per Paket</h3>
            <div class="space-y-3">
                @foreach($byPackage as $item)
                @php
                    $total = $byPackage->sum('total');
                    $pct = $total > 0 ? round($item->total / $total * 100) : 0;
                @endphp
                <div>
                    <div class="flex items-center justify-between text-sm mb-1">
                        <span class="text-gray-700 truncate">{{ $item->package }}</span>
                        <span class="font-semibold text-gray-800 ml-2">{{ $item->total }}</span>
                    </div>
                    <div class="w-full bg-gray-100 rounded-full h-2">
                        <div class="bg-blue-500 h-2 rounded-full" style="width: {{ $pct }}%"></div>
                    </div>
                </div>
                @endforeach
            </div>
        </div>

        <!-- By Zone -->
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5">
            <h3 class="font-semibold text-gray-800 mb-4">Per Zona</h3>
            <div class="space-y-3">
                @foreach($byZone as $item)
                @php
                    $total = $byZone->sum('total');
                    $pct = $total > 0 ? round($item->total / $total * 100) : 0;
                @endphp
                <div>
                    <div class="flex items-center justify-between text-sm mb-1">
                        <span class="text-gray-700 truncate">{{ $item->zone ?? 'Tanpa Zona' }}</span>
                        <span class="font-semibold text-gray-800 ml-2">{{ $item->total }}</span>
                    </div>
                    <div class="w-full bg-gray-100 rounded-full h-2">
                        <div class="bg-indigo-500 h-2 rounded-full" style="width: {{ $pct }}%"></div>
                    </div>
                </div>
                @endforeach
            </div>
        </div>

    </div>

</div>
@endsection
