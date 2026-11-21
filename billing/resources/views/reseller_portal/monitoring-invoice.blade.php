@extends('layouts.reseller-portal')
@section('title', 'Monitoring Invoice')
@section('header', 'Monitoring Invoice')

@section('content')
@php
    $bulan = [1=>'Januari',2=>'Februari',3=>'Maret',4=>'April',5=>'Mei',6=>'Juni',
              7=>'Juli',8=>'Agustus',9=>'September',10=>'Oktober',11=>'November',12=>'Desember'];
@endphp

<div class="space-y-4">

    {{-- Header --}}
    <div class="flex items-start justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-xl font-bold text-gray-800">Pelanggan Tanpa Invoice</h1>
            <p class="text-gray-500 text-sm mt-1">Pelanggan aktif Anda yang <strong>belum memiliki invoice</strong> pada periode terpilih.</p>
        </div>
        <form method="GET" class="flex gap-2">
            @foreach(request()->except(['page']) as $k => $v)
                <input type="hidden" name="{{ $k }}" value="{{ $v }}">
            @endforeach
            <button type="submit" class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700">
                <i class="fas fa-rotate-right"></i> Refresh
            </button>
        </form>
    </div>

    {{-- Stats --}}
    <div class="bg-white rounded-xl border border-gray-200 px-4 py-3 flex items-center gap-6 overflow-x-auto">
        <div class="flex items-center gap-2 whitespace-nowrap pr-6 border-r border-gray-200">
            <i class="fas fa-calendar text-blue-500"></i>
            <span class="text-xs text-gray-500">Periode:</span>
            <span class="text-sm font-semibold text-blue-700">{{ $stats['period'] }}</span>
        </div>
        <div class="flex items-center gap-2 whitespace-nowrap">
            <i class="fas fa-users text-rose-500"></i>
            <span class="text-xs text-gray-500">Belum Ada Invoice:</span>
            <span class="text-lg font-bold text-rose-600">{{ $stats['total'] }}</span>
            <span class="text-xs text-gray-400">pelanggan</span>
        </div>
    </div>

    {{-- Filters --}}
    <div class="bg-white rounded-xl border border-gray-200 p-3">
        <form method="GET" class="flex flex-wrap items-center gap-2">
            <div class="flex items-center gap-1.5">
                <label class="text-[11px] font-medium text-gray-500 uppercase tracking-wider">Bulan</label>
                <select name="month" class="px-3 py-1.5 border border-gray-300 rounded-lg text-sm bg-white">
                    @foreach($bulan as $num => $name)
                    <option value="{{ $num }}" @selected($month == $num)>{{ $name }}</option>
                    @endforeach
                </select>
            </div>

            <div class="flex items-center gap-1.5">
                <label class="text-[11px] font-medium text-gray-500 uppercase tracking-wider">Tahun</label>
                <select name="year" class="px-3 py-1.5 border border-gray-300 rounded-lg text-sm bg-white">
                    @foreach($years as $y)
                    <option value="{{ $y }}" @selected($year == $y)>{{ $y }}</option>
                    @endforeach
                </select>
            </div>

            <input type="text" name="search" value="{{ request('search') }}" placeholder="Cari nama/ID/WA..."
                   class="px-3 py-1.5 border border-gray-300 rounded-lg text-sm">

            <div class="flex items-center gap-1.5">
                <label class="text-[11px] font-medium text-gray-500 uppercase tracking-wider">Per Halaman</label>
                <select name="per_page" onchange="this.form.submit()"
                        class="px-3 py-1.5 border border-gray-300 rounded-lg text-sm bg-white">
                    <option value="10"  @selected(($perPage ?? 25) == 10)>10</option>
                    <option value="25"  @selected(($perPage ?? 25) == 25)>25</option>
                    <option value="50"  @selected(($perPage ?? 25) == 50)>50</option>
                    <option value="100" @selected(($perPage ?? 25) == 100)>100</option>
                </select>
            </div>

            <button class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-gray-800 text-white text-sm font-medium rounded-lg hover:bg-gray-700">
                <i class="fas fa-filter text-xs"></i> Filter
            </button>
            @if(request()->hasAny(['month','year','search','per_page']))
            <a href="{{ route('reseller.monitoring.invoice') }}" class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-gray-100 text-gray-600 text-sm font-medium rounded-lg hover:bg-gray-200">Reset</a>
            @endif
        </form>
    </div>

    {{-- Table --}}
    <div class="bg-white rounded-xl border border-gray-200 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-gray-600 uppercase text-[10px] tracking-wider">
                    <tr>
                        <th class="px-4 py-2.5 text-left">ID Pelanggan</th>
                        <th class="px-4 py-2.5 text-left">Nama</th>
                        <th class="px-4 py-2.5 text-left">WhatsApp</th>
                        <th class="px-4 py-2.5 text-left">Zona</th>
                        <th class="px-4 py-2.5 text-left">Paket</th>
                        <th class="px-4 py-2.5 text-right">Harga</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                @forelse($customers as $c)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-2.5 font-mono text-xs">{{ $c->customer_id }}</td>
                        <td class="px-4 py-2.5 font-medium">{{ $c->name }}</td>
                        <td class="px-4 py-2.5 text-xs text-gray-600 font-mono">{{ $c->whatsapp }}</td>
                        <td class="px-4 py-2.5 text-xs text-gray-500">{{ $c->zone?->name ?? '-' }}</td>
                        <td class="px-4 py-2.5 text-xs">{{ $c->package?->name ?? '-' }}</td>
                        <td class="px-4 py-2.5 text-right font-mono">Rp {{ number_format((float)($c->package?->price ?? 0), 0, ',', '.') }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="text-center text-sm text-gray-400 py-10">
                            <i class="fas fa-check-circle text-emerald-500 text-2xl mb-2"></i>
                            <p>Semua pelanggan Anda sudah memiliki invoice di periode <strong>{{ $stats['period'] }}</strong>.</p>
                        </td>
                    </tr>
                @endforelse
                </tbody>
            </table>
        </div>

        @if($customers->hasPages())
        <div class="px-5 py-3 border-t border-gray-100">
            {{ $customers->links() }}
        </div>
        @endif
    </div>

    <div class="text-xs text-gray-400">
        <i class="fas fa-info-circle mr-1"></i>
        Invoice dibuat otomatis oleh sistem/admin. Bila ada pelanggan aktif yang belum tertagih di sini, hubungi admin untuk generate tagihan.
    </div>
</div>
@endsection
