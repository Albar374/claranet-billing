@extends('layouts.app')

@section('title', 'Laporan Arus Kas')

@section('content')
<div class="max-w-4xl mx-auto space-y-6">

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Laporan Arus Kas</h1>
            <p class="text-sm text-gray-500 mt-1">Mutasi kas per akun · {{ $from->translatedFormat('d M Y') }} — {{ $to->translatedFormat('d M Y') }}</p>
        </div>
        <div class="flex items-center gap-2 print:hidden">
            @include('finance.reports._filter')
            @include('finance.reports._export')
            <button onclick="window.print()" class="px-3 py-2 rounded-lg text-sm border border-gray-300 text-gray-600"><i class="fas fa-print"></i></button>
        </div>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-4 gap-4">
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4"><p class="text-xs text-gray-500">Saldo Awal</p><p class="text-lg font-bold text-gray-800">{{ format_currency($totalOpening) }}</p></div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4"><p class="text-xs text-gray-500">Kas Masuk</p><p class="text-lg font-bold text-green-600">{{ format_currency($totalIn) }}</p></div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4"><p class="text-xs text-gray-500">Kas Keluar</p><p class="text-lg font-bold text-red-600">{{ format_currency($totalOut) }}</p></div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4"><p class="text-xs text-gray-500">Saldo Akhir</p><p class="text-lg font-bold text-blue-700">{{ format_currency($totalClosing) }}</p></div>
    </div>

    <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="border-b border-gray-200 bg-gray-50">
                        <th class="px-5 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Akun</th>
                        <th class="px-5 py-2 text-right text-xs font-semibold text-gray-500 uppercase">Saldo Awal</th>
                        <th class="px-5 py-2 text-right text-xs font-semibold text-gray-500 uppercase">Masuk</th>
                        <th class="px-5 py-2 text-right text-xs font-semibold text-gray-500 uppercase">Keluar</th>
                        <th class="px-5 py-2 text-right text-xs font-semibold text-gray-500 uppercase">Saldo Akhir</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($accounts as $row)
                    <tr class="hover:bg-gray-50">
                        <td class="px-5 py-2 font-medium text-gray-800">{{ $row->account->name }} <span class="text-xs text-gray-400">({{ $row->account->type_label }})</span></td>
                        <td class="px-5 py-2 text-right text-gray-600">{{ format_currency($row->opening) }}</td>
                        <td class="px-5 py-2 text-right text-green-600">{{ format_currency($row->in) }}</td>
                        <td class="px-5 py-2 text-right text-red-600">{{ format_currency($row->out) }}</td>
                        <td class="px-5 py-2 text-right font-semibold {{ $row->closing < 0 ? 'text-red-600' : 'text-gray-800' }}">{{ format_currency($row->closing) }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="5" class="px-5 py-8 text-center text-gray-400">Belum ada akun kas.</td></tr>
                    @endforelse
                </tbody>
                <tfoot>
                    <tr class="border-t-2 border-gray-200 bg-gray-50 font-semibold">
                        <td class="px-5 py-2 text-gray-700">Total</td>
                        <td class="px-5 py-2 text-right text-gray-800">{{ format_currency($totalOpening) }}</td>
                        <td class="px-5 py-2 text-right text-green-700">{{ format_currency($totalIn) }}</td>
                        <td class="px-5 py-2 text-right text-red-600">{{ format_currency($totalOut) }}</td>
                        <td class="px-5 py-2 text-right text-blue-700">{{ format_currency($totalClosing) }}</td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
    <p class="text-xs text-gray-400">Catatan: arus kas dihitung dari buku transaksi finance (pemasukan, pengeluaran, transfer antar akun). Pembayaran invoice yang belum dicatat sebagai setoran kas tidak termasuk di sini.</p>
</div>
@endsection
