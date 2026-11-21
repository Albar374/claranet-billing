@extends('layouts.app')

@section('title', 'Laporan Laba Rugi')

@section('content')
@php
    $methodLabels = ['cash'=>'Tunai','transfer'=>'Transfer','midtrans'=>'Midtrans','xendit'=>'Xendit','doku'=>'DOKU'];
@endphp
<div class="max-w-3xl mx-auto space-y-6">

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Laporan Laba Rugi</h1>
            <p class="text-sm text-gray-500 mt-1">{{ $from->translatedFormat('d M Y') }} — {{ $to->translatedFormat('d M Y') }}</p>
        </div>
        <div class="flex items-center gap-2 print:hidden">
            @include('finance.reports._filter')
            @include('finance.reports._export')
            <button onclick="window.print()" class="px-3 py-2 rounded-lg text-sm border border-gray-300 text-gray-600"><i class="fas fa-print"></i></button>
        </div>
    </div>

    <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
        <table class="w-full text-sm">
            <tbody>
                {{-- Pendapatan --}}
                <tr class="bg-green-50"><td colspan="2" class="px-5 py-2 font-semibold text-green-800 uppercase text-xs">Pendapatan</td></tr>
                <tr class="border-t border-gray-100"><td class="px-5 py-2 pl-8 text-gray-600">Pendapatan Usaha (pembayaran invoice)</td><td class="px-5 py-2 text-right text-gray-800">{{ format_currency($invoiceIncome) }}</td></tr>
                @foreach($invoiceByMethod as $m => $v)
                <tr><td class="px-5 py-1 pl-12 text-gray-400 text-xs">· {{ $methodLabels[$m] ?? ucfirst($m) }}</td><td class="px-5 py-1 text-right text-gray-400 text-xs">{{ format_currency($v) }}</td></tr>
                @endforeach
                @foreach($otherIncome as $row)
                <tr class="border-t border-gray-100"><td class="px-5 py-2 pl-8 text-gray-600">{{ $row['name'] }}</td><td class="px-5 py-2 text-right text-gray-800">{{ format_currency($row['total']) }}</td></tr>
                @endforeach
                <tr class="border-t border-gray-200 bg-gray-50 font-semibold"><td class="px-5 py-2 text-gray-700">Total Pendapatan</td><td class="px-5 py-2 text-right text-green-700">{{ format_currency($totalIncome) }}</td></tr>

                {{-- Beban --}}
                <tr class="bg-red-50"><td colspan="2" class="px-5 py-2 font-semibold text-red-800 uppercase text-xs">Beban / Pengeluaran</td></tr>
                @forelse($expenses as $row)
                <tr class="border-t border-gray-100"><td class="px-5 py-2 pl-8 text-gray-600">{{ $row['name'] }}</td><td class="px-5 py-2 text-right text-gray-800">{{ format_currency($row['total']) }}</td></tr>
                @empty
                <tr class="border-t border-gray-100"><td colspan="2" class="px-5 py-3 text-center text-gray-400">Tidak ada beban pada periode ini.</td></tr>
                @endforelse
                <tr class="border-t border-gray-200 bg-gray-50 font-semibold"><td class="px-5 py-2 text-gray-700">Total Beban</td><td class="px-5 py-2 text-right text-red-600">{{ format_currency($expenseTotal) }}</td></tr>

                {{-- Laba/Rugi --}}
                <tr class="border-t-2 border-gray-300 {{ $net >= 0 ? 'bg-blue-50' : 'bg-red-50' }}">
                    <td class="px-5 py-3 font-bold text-gray-800 uppercase text-sm">Laba / Rugi Bersih</td>
                    <td class="px-5 py-3 text-right font-bold text-lg {{ $net >= 0 ? 'text-blue-700' : 'text-red-600' }}">{{ format_currency($net) }}</td>
                </tr>
            </tbody>
        </table>
    </div>
</div>
@endsection
