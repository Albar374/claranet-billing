@extends('layouts.app')

@section('title', 'Laba Rugi (Akuntansi)')

@section('content')
@php
    $linkFrom = $from->toDateString();
    $linkTo = $to->toDateString();
@endphp
<div class="max-w-3xl mx-auto space-y-6">

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Laba Rugi (Akuntansi)</h1>
            <p class="text-sm text-gray-500 mt-1">{{ $from->translatedFormat('d M Y') }} — {{ $to->translatedFormat('d M Y') }} · dari jurnal, basis kas</p>
        </div>
        <div class="flex items-center gap-2 print:hidden">
            @include('finance.reports._filter')
            @include('finance.reports._export')
            <button onclick="window.print()" class="px-3 py-2 rounded-lg text-sm border border-gray-300 text-gray-600"><i class="fas fa-print"></i></button>
        </div>
    </div>

    @include('finance.accounting._nav')

    <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
        <table class="w-full text-sm">
            <tbody class="divide-y divide-gray-100">
                <tr class="bg-green-50"><td colspan="2" class="px-5 py-2 font-semibold text-green-800 uppercase text-xs">Pendapatan</td></tr>
                @include('finance.accounting._tree', ['tree' => $is['revenue'], 'empty' => 'Tidak ada pendapatan terjurnal pada periode ini.'])
                <tr class="bg-gray-50 font-semibold"><td class="px-5 py-2 text-gray-700">Total Pendapatan</td><td class="px-5 py-2 text-right text-green-700">{{ format_currency($is['revenue']['total']) }}</td></tr>

                <tr class="bg-red-50"><td colspan="2" class="px-5 py-2 font-semibold text-red-800 uppercase text-xs">Beban</td></tr>
                @include('finance.accounting._tree', ['tree' => $is['expense'], 'empty' => 'Tidak ada beban terjurnal pada periode ini.'])
                <tr class="bg-gray-50 font-semibold"><td class="px-5 py-2 text-gray-700">Total Beban</td><td class="px-5 py-2 text-right text-red-600">{{ format_currency($is['expense']['total']) }}</td></tr>

                <tr class="border-t-2 border-gray-300 {{ $is['net'] >= 0 ? 'bg-blue-50' : 'bg-red-50' }}">
                    <td class="px-5 py-3 font-bold text-gray-800 uppercase text-sm">Laba / Rugi Bersih</td>
                    <td class="px-5 py-3 text-right font-bold text-lg {{ $is['net'] >= 0 ? 'text-blue-700' : 'text-red-600' }}">{{ format_currency($is['net']) }}</td>
                </tr>
            </tbody>
        </table>
    </div>

    @if($invoicePayments !== null)
    <div class="bg-white rounded-xl border border-dashed border-gray-300 p-4 text-sm flex items-center justify-between gap-3">
        <div>
            <p class="text-gray-700 font-medium">Informasi: pembayaran invoice pelanggan periode ini</p>
            <p class="text-xs text-gray-400">Dari tabel pembayaran invoice — tidak otomatis dijurnal. Masuk jurnal setelah disetor ke kas lewat Transaksi Kas (kategori pemasukan). Lihat juga <a href="{{ route('finance.reports.laba-rugi', ['from' => $linkFrom, 'to' => $linkTo]) }}" class="text-blue-600 hover:underline">Laba Rugi Finance</a>.</p>
        </div>
        <p class="font-semibold text-gray-800 whitespace-nowrap">{{ format_currency($invoicePayments) }}</p>
    </div>
    @endif

    <p class="text-xs text-gray-400">Basis kas: pendapatan dicatat saat kas diterima, beban saat kas dibayar. Kategori kasbon (perpindahan neraca ke Piutang Karyawan) tidak masuk laba rugi.</p>
</div>
@endsection
