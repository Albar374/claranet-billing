@extends('layouts.app')

@section('title', 'Laporan Pemasukan')

@section('content')
@php $methodLabels = ['cash'=>'Tunai','transfer'=>'Transfer','midtrans'=>'Midtrans','xendit'=>'Xendit','doku'=>'DOKU']; @endphp
<div class="max-w-4xl mx-auto space-y-6">

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Laporan Pemasukan</h1>
            <p class="text-sm text-gray-500 mt-1">{{ $from->translatedFormat('d M Y') }} — {{ $to->translatedFormat('d M Y') }}</p>
        </div>
        <div class="flex items-center gap-2 print:hidden">
            @include('finance.reports._filter')
            @include('finance.reports._export')
            <button onclick="window.print()" class="px-3 py-2 rounded-lg text-sm border border-gray-300 text-gray-600"><i class="fas fa-print"></i></button>
        </div>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4"><p class="text-xs text-gray-500">Pendapatan Invoice</p><p class="text-lg font-bold text-gray-800">{{ format_currency($invoiceTotal) }}</p></div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4"><p class="text-xs text-gray-500">Pemasukan Lain</p><p class="text-lg font-bold text-gray-800">{{ format_currency($otherTotal) }}</p></div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4"><p class="text-xs text-gray-500">Total Pemasukan</p><p class="text-lg font-bold text-green-700">{{ format_currency($grandTotal) }}</p></div>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
        {{-- Invoice per metode --}}
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
            <h2 class="px-5 py-3 border-b border-gray-100 text-sm font-semibold text-gray-700">Pendapatan Invoice per Metode</h2>
            <table class="w-full text-sm">
                <tbody class="divide-y divide-gray-100">
                    @forelse($invoiceByMethod as $r)
                    <tr><td class="px-5 py-2 text-gray-600">{{ $methodLabels[$r->method] ?? ucfirst($r->method) }} <span class="text-xs text-gray-400">({{ $r->cnt }}x)</span></td><td class="px-5 py-2 text-right font-medium text-gray-800">{{ format_currency($r->total) }}</td></tr>
                    @empty
                    <tr><td colspan="2" class="px-5 py-6 text-center text-gray-400">Tidak ada pembayaran invoice.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{-- Pemasukan lain per kategori --}}
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
            <h2 class="px-5 py-3 border-b border-gray-100 text-sm font-semibold text-gray-700">Pemasukan Lain per Kategori</h2>
            <table class="w-full text-sm">
                <tbody class="divide-y divide-gray-100">
                    @forelse($otherByCategory as $r)
                    <tr><td class="px-5 py-2 text-gray-600">{{ $r->name }} <span class="text-xs text-gray-400">({{ $r->cnt }}x)</span></td><td class="px-5 py-2 text-right font-medium text-gray-800">{{ format_currency($r->total) }}</td></tr>
                    @empty
                    <tr><td colspan="2" class="px-5 py-6 text-center text-gray-400">Tidak ada pemasukan lain.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Rincian pemasukan lain --}}
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
        <h2 class="px-5 py-3 border-b border-gray-100 text-sm font-semibold text-gray-700">Rincian Pemasukan Lain</h2>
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
                        <td class="px-5 py-2 text-right font-medium text-green-600">{{ format_currency($t->amount) }}</td></tr>
                    @empty
                    <tr><td colspan="5" class="px-5 py-6 text-center text-gray-400">Belum ada.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
