@extends('layouts.app')

@section('title', 'Laporan Pengeluaran')

@section('content')
<div class="max-w-4xl mx-auto space-y-6">

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Laporan Pengeluaran</h1>
            <p class="text-sm text-gray-500 mt-1">{{ $from->translatedFormat('d M Y') }} — {{ $to->translatedFormat('d M Y') }}</p>
        </div>
        <div class="flex items-center gap-2 print:hidden">
            @include('finance.reports._filter')
            @include('finance.reports._export')
            <button onclick="window.print()" class="px-3 py-2 rounded-lg text-sm border border-gray-300 text-gray-600"><i class="fas fa-print"></i></button>
        </div>
    </div>

    <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5">
        <p class="text-xs text-gray-500">Total Pengeluaran Periode Ini</p>
        <p class="text-3xl font-bold text-red-600 mt-1">{{ format_currency($total) }}</p>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
            <h2 class="px-5 py-3 border-b border-gray-100 text-sm font-semibold text-gray-700">Per Kategori</h2>
            @php $maxCat = max(1, $byCategory->max('total') ?? 1); @endphp
            <div class="p-5 space-y-3">
                @forelse($byCategory as $r)
                <div>
                    <div class="flex items-center justify-between text-sm mb-1">
                        <span class="text-gray-600">{{ $r->name }} <span class="text-xs text-gray-400">({{ $r->cnt }}x)</span></span>
                        <span class="font-medium text-gray-800">{{ format_currency($r->total) }}</span>
                    </div>
                    <div class="w-full bg-gray-100 rounded-full h-2"><div class="h-2 rounded-full bg-red-400" style="width: {{ ($r->total/$maxCat)*100 }}%"></div></div>
                </div>
                @empty
                <p class="text-sm text-gray-400">Tidak ada pengeluaran.</p>
                @endforelse
            </div>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
            <h2 class="px-5 py-3 border-b border-gray-100 text-sm font-semibold text-gray-700">Per Akun Sumber</h2>
            <table class="w-full text-sm">
                <tbody class="divide-y divide-gray-100">
                    @forelse($byAccount as $r)
                    <tr><td class="px-5 py-2 text-gray-600">{{ $r->name }}</td><td class="px-5 py-2 text-right font-medium text-gray-800">{{ format_currency($r->total) }}</td></tr>
                    @empty
                    <tr><td colspan="2" class="px-5 py-6 text-center text-gray-400">Tidak ada.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
        <h2 class="px-5 py-3 border-b border-gray-100 text-sm font-semibold text-gray-700">Rincian Pengeluaran</h2>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead><tr class="bg-gray-50 border-b border-gray-200">
                    <th class="px-5 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Tanggal</th>
                    <th class="px-5 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Keterangan</th>
                    <th class="px-5 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Kategori</th>
                    <th class="px-5 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Akun</th>
                    <th class="px-5 py-2 text-right text-xs font-semibold text-gray-500 uppercase">Jumlah</th>
                </tr></thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($entries as $t)
                    <tr><td class="px-5 py-2 text-gray-500 whitespace-nowrap">{{ $t->trx_date->format('d/m/Y') }}</td>
                        <td class="px-5 py-2 text-gray-700">{{ $t->description ?: '—' }}</td>
                        <td class="px-5 py-2 text-gray-500">{{ $t->category->name ?? '—' }}</td>
                        <td class="px-5 py-2 text-gray-500">{{ $t->account->name ?? '—' }}</td>
                        <td class="px-5 py-2 text-right font-medium text-red-600">{{ format_currency($t->amount) }}</td></tr>
                    @empty
                    <tr><td colspan="5" class="px-5 py-6 text-center text-gray-400">Belum ada.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
