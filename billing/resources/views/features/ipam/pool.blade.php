@extends('layouts.app')
@section('title', 'IPAM · ' . $pool->name)
@section('breadcrumb')
<span class="text-gray-400">Mikrotik</span>
<i class="fas fa-chevron-right text-gray-300 text-xs"></i>
<a href="{{ route('ipam.index') }}" class="text-gray-400 hover:text-gray-600">IPAM</a>
<i class="fas fa-chevron-right text-gray-300 text-xs"></i>
<span class="text-gray-600">{{ $pool->name }}</span>
@endsection

@section('content')
@php
    $__st = [
        'static' => ['Terpakai (IP tetap)', 'bg-blue-100 text-blue-700'],
        'live'   => ['Sesi aktif', 'bg-indigo-100 text-indigo-700'],
        'free'   => ['Kosong', 'bg-gray-100 text-gray-600'],
    ];
@endphp
<div class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Pool {{ $pool->name }}</h1>
            <p class="text-gray-500 text-sm mt-1 font-mono">{{ $pool->ranges }}</p>
        </div>
        <a href="{{ route('ipam.index') }}" class="inline-flex items-center gap-2 px-4 py-2.5 bg-white border border-gray-200 hover:bg-gray-50 text-gray-700 text-sm font-semibold rounded-xl"><i class="fas fa-arrow-left"></i> Kembali</a>
    </div>

    <div class="grid grid-cols-2 lg:grid-cols-5 gap-3">
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4"><div class="text-xs text-gray-500">Ukuran</div><div class="text-2xl font-bold text-gray-800">{{ number_format($pool->size) }}</div></div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4"><div class="text-xs text-gray-500">Terpakai</div><div class="text-2xl font-bold text-gray-800">{{ number_format($usage['used'] ?? 0) }}</div><div class="text-xs text-gray-400">{{ number_format($usage['pct'] ?? 0, 1, ',', '.') }}%</div></div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4"><div class="text-xs text-gray-500">Kosong</div><div class="text-2xl font-bold text-green-600">{{ number_format($usage['free'] ?? 0) }}</div></div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4"><div class="text-xs text-gray-500">Sesi aktif</div><div class="text-2xl font-bold text-gray-800">{{ $radius ? number_format($usage['live'] ?? 0) : '–' }}</div></div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4"><div class="text-xs text-gray-500">Konflik</div><div class="text-2xl font-bold {{ ($counts['conflict'] ?? 0) ? 'text-red-600' : 'text-gray-800' }}">{{ number_format($counts['conflict'] ?? 0) }}</div></div>
    </div>

    @if($truncated)
    <div class="bg-amber-50 border border-amber-200 text-amber-800 px-4 py-3 rounded-xl text-sm">
        <i class="fas fa-circle-info mr-1"></i> Pool sangat besar — daftar di bawah hanya menampilkan 4.096 alamat pertama. Angka ringkasan di atas tetap menghitung seluruh pool.
    </div>
    @endif

    <div class="flex flex-wrap gap-1 text-sm">
        @foreach(['' => 'Semua', 'free' => 'Kosong', 'static' => 'IP tetap', 'live' => 'Sesi aktif', 'conflict' => 'Konflik'] as $k => $l)
        <a href="{{ route('ipam.pool', array_filter(['pool' => $pool->id, 'status' => $k])) }}"
           class="px-4 py-2 rounded-xl {{ ($filter ?? '') === $k ? 'bg-gray-800 text-white' : 'bg-white border border-gray-200 text-gray-600 hover:bg-gray-50' }}">{{ $l }}</a>
        @endforeach
    </div>

    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <div class="overflow-x-auto max-h-[70vh]">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-gray-500 text-xs uppercase sticky top-0">
                    <tr><th class="text-left px-5 py-2">IP</th><th class="text-left px-3 py-2">Status</th><th class="text-left px-5 py-2">Dipakai oleh</th></tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse(array_slice($rows, 0, 2000) as $r)
                    <tr class="{{ $r['conflict'] ? 'bg-red-50' : '' }}">
                        <td class="px-5 py-1.5 font-mono">{{ $r['ip'] }}</td>
                        <td class="px-3 py-1.5">
                            <span class="inline-flex px-2 py-0.5 rounded-full text-xs {{ $__st[$r['status']][1] }}">{{ $__st[$r['status']][0] }}</span>
                            @if($r['conflict'])<span class="inline-flex px-2 py-0.5 rounded-full text-xs bg-red-100 text-red-700 ml-1">Konflik</span>@endif
                        </td>
                        <td class="px-5 py-1.5 text-gray-600">
                            @foreach($r['customers'] as $cu)
                            <a href="{{ route('customers.show', $cu['id']) }}" class="text-blue-600 hover:underline">{{ $cu['name'] }}</a><span class="text-xs text-gray-400 font-mono"> {{ $cu['customer_id'] }}</span>@if(!$loop->last), @endif
                            @endforeach
                            @if($r['users'])<span class="text-xs font-mono text-gray-500">{{ $r['customers'] ? ' · ' : '' }}sesi: {{ implode(', ', $r['users']) }}</span>@endif
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="3" class="px-5 py-10 text-center text-gray-400">Tidak ada alamat pada filter ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if(count($rows) > 2000)
        <div class="px-5 py-3 border-t border-gray-100 text-xs text-gray-500">Menampilkan 2.000 dari {{ number_format(count($rows)) }} alamat. Gunakan filter untuk mempersempit.</div>
        @endif
    </div>
</div>
@endsection
