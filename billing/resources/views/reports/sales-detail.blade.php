@extends('layouts.app')
@section('title', 'Detail Sales — ' . $name)
@section('breadcrumb')
<a href="{{ route('reports.sales', ['year' => $year]) }}" class="text-gray-400 hover:text-gray-600"><i class="fas fa-user-tie mr-1"></i> Laporan Sales</a>
<span class="text-gray-300 mx-1">/</span>
<span class="text-gray-500">{{ $name }}</span>
@endsection

@section('content')
@php
    $bulan = ['','Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
@endphp
<div class="space-y-4 max-w-5xl">
    <div class="flex items-start justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-xl font-bold text-gray-800"><i class="fas fa-user-tie text-gray-300 mr-1.5"></i>{{ $name }}</h1>
            <p class="text-sm text-gray-500">Detail pelanggan per bulan tahun {{ $year }}.</p>
        </div>
        <div class="flex items-center gap-2">
            <form method="GET" action="{{ route('reports.sales.detail') }}">
                <input type="hidden" name="name" value="{{ $name }}">
                <select name="year" onchange="this.form.submit()" class="px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white">
                    @foreach($years as $y)
                    <option value="{{ $y }}" {{ (int)$year === $y ? 'selected' : '' }}>Tahun {{ $y }}</option>
                    @endforeach
                </select>
            </form>
            <a href="{{ route('reports.sales', ['year' => $year]) }}" class="inline-flex items-center gap-1.5 px-3 py-2 border border-gray-200 text-gray-600 text-sm rounded-xl hover:bg-gray-50"><i class="fas fa-arrow-left"></i> Kembali</a>
        </div>
    </div>

    {{-- Ringkasan --}}
    <div class="grid grid-cols-3 gap-3">
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4"><p class="text-xs text-gray-400">Total {{ $year }}</p><p class="text-2xl font-bold text-blue-600 mt-1">{{ number_format($totals['total']) }}</p></div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4"><p class="text-xs text-gray-400">Aktif</p><p class="text-2xl font-bold text-green-600 mt-1">{{ number_format($totals['aktif']) }}</p></div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4"><p class="text-xs text-gray-400">Off</p><p class="text-2xl font-bold text-red-500 mt-1">{{ number_format($totals['off']) }}</p></div>
    </div>

    {{-- Tabel per bulan Jan–Des --}}
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
        <div class="px-5 py-3 border-b border-gray-100"><h3 class="font-semibold text-gray-800 text-sm"><i class="fas fa-calendar mr-1.5 text-blue-500"></i>Rekap per Bulan (pelanggan bergabung)</h3></div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                    <tr>
                        <th class="text-left px-4 py-2.5">Bulan</th>
                        <th class="text-right px-4 py-2.5">Total Bergabung</th>
                        <th class="text-right px-4 py-2.5">Aktif</th>
                        <th class="text-right px-4 py-2.5">Off</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @for($m = 1; $m <= 12; $m++)
                    <tr class="hover:bg-gray-50 {{ $months[$m]['total'] == 0 ? 'text-gray-400' : '' }}">
                        <td class="px-4 py-2 font-medium">{{ $bulan[$m] }}</td>
                        <td class="px-4 py-2 text-right">{{ number_format($months[$m]['total']) }}</td>
                        <td class="px-4 py-2 text-right {{ $months[$m]['aktif'] ? 'text-green-600 font-medium' : '' }}">{{ number_format($months[$m]['aktif']) }}</td>
                        <td class="px-4 py-2 text-right {{ $months[$m]['off'] ? 'text-red-500 font-medium' : '' }}">{{ number_format($months[$m]['off']) }}</td>
                    </tr>
                    @endfor
                </tbody>
                <tfoot class="bg-gray-50 font-semibold text-gray-700">
                    <tr>
                        <td class="px-4 py-2.5">Total</td>
                        <td class="px-4 py-2.5 text-right">{{ number_format($totals['total']) }}</td>
                        <td class="px-4 py-2.5 text-right text-green-700">{{ number_format($totals['aktif']) }}</td>
                        <td class="px-4 py-2.5 text-right text-red-600">{{ number_format($totals['off']) }}</td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>

    {{-- Daftar pelanggan --}}
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
        <div class="px-5 py-3 border-b border-gray-100"><h3 class="font-semibold text-gray-800 text-sm"><i class="fas fa-users mr-1.5 text-gray-400"></i>Daftar Pelanggan {{ $year }}</h3></div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                    <tr>
                        <th class="text-left px-4 py-2.5">Pelanggan</th>
                        <th class="text-left px-4 py-2.5">Paket</th>
                        <th class="text-left px-4 py-2.5">Zona</th>
                        <th class="text-left px-4 py-2.5">Bergabung</th>
                        <th class="text-left px-4 py-2.5">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($customers as $c)
                    @php $isAktif = $c->status === 'active'; @endphp
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-2">
                            <a href="{{ route('customers.show', $c) }}" class="font-medium text-gray-800 hover:text-blue-600">{{ $c->name }}</a>
                            <div class="text-[11px] font-mono text-gray-400">{{ $c->customer_id }}</div>
                        </td>
                        <td class="px-4 py-2 text-gray-700">{{ $c->package?->name ?? '—' }}</td>
                        <td class="px-4 py-2 text-gray-700">{{ $c->zone?->name ?? '—' }}</td>
                        <td class="px-4 py-2 text-gray-500 text-xs">{{ $c->join_date?->format('d M Y') ?? '—' }}</td>
                        <td class="px-4 py-2">
                            <span class="inline-flex px-2 py-0.5 rounded-full text-xs font-medium {{ $isAktif ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-600' }}">
                                {{ $isAktif ? 'Aktif' : 'Off' }}
                            </span>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="5" class="text-center py-8 text-gray-400">Belum ada pelanggan pada tahun ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($customers->hasPages())
        <div class="px-4 py-3 border-t border-gray-100">{{ $customers->links() }}</div>
        @endif
    </div>
</div>
@endsection
