@extends('layouts.app')

@section('title', 'Posisi Keuangan')

@section('content')
<div class="max-w-4xl mx-auto space-y-6">

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Posisi Keuangan</h1>
            <p class="text-sm text-gray-500 mt-1">Aset lancar dan kewajiban per {{ $asOf->translatedFormat('d M Y') }}</p>
        </div>
        <div class="flex items-center gap-2 print:hidden">
            <form method="GET" action="{{ url()->current() }}" class="flex items-center gap-2">
                <label class="text-sm text-gray-500">Per tanggal</label>
                <input type="date" name="date" value="{{ $asOf->toDateString() }}" class="border border-gray-300 rounded-lg px-2 py-2 text-sm">
                <button class="px-3 py-2 rounded-lg text-sm text-white" style="background:#1d4ed8"><i class="fas fa-filter"></i></button>
            </form>
            @include('finance.reports._export')
            <button onclick="window.print()" class="px-3 py-2 rounded-lg text-sm border border-gray-300 text-gray-600"><i class="fas fa-print"></i></button>
        </div>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4"><p class="text-xs text-gray-500">Aset Lancar</p><p class="text-lg font-bold text-green-700">{{ format_currency($asetLancar) }}</p></div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4"><p class="text-xs text-gray-500">Kewajiban</p><p class="text-lg font-bold text-red-600">{{ format_currency($kewajibanTotal) }}</p></div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4"><p class="text-xs text-gray-500">Posisi Bersih</p><p class="text-lg font-bold {{ $net < 0 ? 'text-red-600' : 'text-blue-700' }}">{{ format_currency($net) }}</p></div>
    </div>

    <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
        <table class="w-full text-sm">
            <tbody class="divide-y divide-gray-100">
                {{-- ASET LANCAR --}}
                <tr class="bg-gray-50"><td colspan="2" class="px-5 py-2 text-xs font-semibold text-gray-500 uppercase">Aset Lancar</td></tr>
                @forelse($accounts as $r)
                <tr>
                    <td class="px-5 py-2 text-gray-600 pl-8">{{ $r->account->name }} <span class="text-xs text-gray-400">({{ $r->account->type_label }}{{ $r->account->is_active ? '' : ', nonaktif' }})</span></td>
                    <td class="px-5 py-2 text-right {{ $r->balance < 0 ? 'text-red-600' : 'text-gray-800' }}">{{ format_currency($r->balance) }}</td>
                </tr>
                @empty
                <tr><td colspan="2" class="px-5 py-4 text-center text-gray-400">Belum ada akun kas.</td></tr>
                @endforelse
                <tr><td class="px-5 py-2 text-gray-700 font-medium">Total Kas &amp; Setara Kas</td><td class="px-5 py-2 text-right font-medium text-gray-800">{{ format_currency($cashTotal) }}</td></tr>
                <tr><td class="px-5 py-2 text-gray-700 font-medium">Total Bank</td><td class="px-5 py-2 text-right font-medium text-gray-800">{{ format_currency($bankTotal) }}</td></tr>
                <tr>
                    <td class="px-5 py-2 text-gray-700 font-medium">
                        Piutang Usaha <span class="text-xs text-gray-400">({{ number_format($piutang['cnt']) }} invoice, {{ number_format($piutang['customers']) }} pelanggan)</span>
                        @if(Route::has('finance.reports.piutang'))
                        <a href="{{ route('finance.reports.piutang', ['date' => $asOf->toDateString()]) }}" class="ml-1 text-xs text-blue-600 hover:underline print:hidden">rincian</a>
                        @endif
                    </td>
                    <td class="px-5 py-2 text-right font-medium text-gray-800">{{ format_currency($piutangTotal) }}</td>
                </tr>
                @if(($kasbon ?? null) !== null)
                <tr>
                    <td class="px-5 py-2 text-gray-700 font-medium">
                        Piutang Karyawan (Kasbon) <span class="text-xs text-gray-400">({{ number_format($kasbon['cnt']) }} kasbon berjalan)</span>
                        @if(Route::has('finance.loans.index'))
                        <a href="{{ route('finance.loans.index') }}" class="ml-1 text-xs text-blue-600 hover:underline print:hidden">rincian</a>
                        @endif
                    </td>
                    <td class="px-5 py-2 text-right font-medium text-gray-800">{{ format_currency($kasbonTotal) }}</td>
                </tr>
                @endif
                <tr class="bg-gray-50 font-semibold"><td class="px-5 py-2 text-gray-700">Total Aset Lancar</td><td class="px-5 py-2 text-right text-green-700">{{ format_currency($asetLancar) }}</td></tr>

                {{-- KEWAJIBAN --}}
                <tr class="bg-gray-50"><td colspan="2" class="px-5 py-2 text-xs font-semibold text-gray-500 uppercase">Kewajiban</td></tr>
                <tr>
                    <td class="px-5 py-2 text-gray-700 font-medium">
                        Hutang Vendor
                        @if($hutang === null)
                        <span class="text-xs text-gray-400">(fitur hutang vendor belum tersedia)</span>
                        @else
                        <span class="text-xs text-gray-400">({{ number_format($hutang['cnt']) }} tagihan{{ $hutang['overdue'] > 0 ? ', lewat jatuh tempo ' . format_currency($hutang['overdue']) : '' }})</span>
                        @endif
                    </td>
                    <td class="px-5 py-2 text-right font-medium text-gray-800">{{ format_currency($hutangTotal) }}</td>
                </tr>
                @if($gaji !== null)
                <tr>
                    <td class="px-5 py-2 text-gray-700 font-medium">
                        Gaji Terutang
                        <span class="text-xs text-gray-400">({{ $gaji['cnt'] > 0 ? 'disetujui, belum dibayar: ' . implode(', ', $gaji['periods']) : 'tidak ada periode disetujui yang belum dibayar' }})</span>
                        @if($gaji['cnt'] > 0 && Route::has('finance.payroll.index'))
                        <a href="{{ route('finance.payroll.index') }}" class="ml-1 text-xs text-blue-600 hover:underline print:hidden">bayar</a>
                        @endif
                    </td>
                    <td class="px-5 py-2 text-right font-medium text-gray-800">{{ format_currency($gajiTotal) }}</td>
                </tr>
                @endif
                <tr class="bg-gray-50 font-semibold"><td class="px-5 py-2 text-gray-700">Total Kewajiban</td><td class="px-5 py-2 text-right text-red-600">{{ format_currency($kewajibanTotal) }}</td></tr>
            </tbody>
            <tfoot>
                <tr class="border-t-2 border-gray-200 bg-blue-50 font-bold">
                    <td class="px-5 py-3 text-gray-800">POSISI BERSIH <span class="text-xs font-normal text-gray-500">(Aset Lancar − Kewajiban)</span></td>
                    <td class="px-5 py-3 text-right {{ $net < 0 ? 'text-red-600' : 'text-blue-700' }}">{{ format_currency($net) }}</td>
                </tr>
            </tfoot>
        </table>
    </div>
    <p class="text-xs text-gray-400">Catatan: saldo akun dihitung dari buku transaksi finance sampai tanggal acuan. Piutang = sisa tagihan invoice belum lunas (lihat laporan Piutang). Piutang karyawan = sisa kasbon yang sudah dicairkan dan belum dipotong gaji/dilunasi. Hutang = sisa tagihan vendor berstatus Unpaid / Partial. Gaji terutang = total neto periode gaji yang sudah disetujui HR namun belum dibayar per tanggal acuan.</p>
</div>
@endsection
