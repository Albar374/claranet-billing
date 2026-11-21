@extends('layouts.app')

@section('title', 'Neraca')

@section('content')
@php
    $year = \Illuminate\Support\Carbon::parse($bs['year_start'])->year;
    $linkTo = $asOf->toDateString();
@endphp
<div class="max-w-4xl mx-auto space-y-6">

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Neraca</h1>
            <p class="text-sm text-gray-500 mt-1">Posisi aset, kewajiban &amp; ekuitas per {{ $asOf->translatedFormat('d M Y') }} (dari jurnal)</p>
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

    @include('finance.accounting._nav')

    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4"><p class="text-xs text-gray-500">Total Aset</p><p class="text-lg font-bold text-blue-700">{{ format_currency($bs['total_assets']) }}</p></div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4"><p class="text-xs text-gray-500">Kewajiban + Ekuitas</p><p class="text-lg font-bold text-gray-800">{{ format_currency($bs['total_le']) }}</p></div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
            <p class="text-xs text-gray-500">Status</p>
            @if($bs['balanced'])
            <p class="text-lg font-bold text-green-700"><i class="fas fa-check-circle"></i> Seimbang</p>
            @else
            <p class="text-lg font-bold text-red-600"><i class="fas fa-triangle-exclamation"></i> Selisih {{ format_currency($bs['difference']) }}</p>
            @endif
        </div>
    </div>

    <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
        <table class="w-full text-sm">
            <tbody class="divide-y divide-gray-100">
                {{-- ASET --}}
                <tr class="bg-blue-50"><td colspan="2" class="px-5 py-2 text-xs font-semibold text-blue-800 uppercase">Aset</td></tr>
                @include('finance.accounting._tree', ['tree' => $bs['assets'], 'empty' => 'Tidak ada saldo aset.', 'linkTo' => $linkTo])
                <tr class="bg-gray-50 font-semibold"><td class="px-5 py-2 text-gray-700">Total Aset</td><td class="px-5 py-2 text-right text-blue-700">{{ format_currency($bs['total_assets']) }}</td></tr>

                {{-- KEWAJIBAN --}}
                <tr class="bg-amber-50"><td colspan="2" class="px-5 py-2 text-xs font-semibold text-amber-800 uppercase">Kewajiban</td></tr>
                @include('finance.accounting._tree', ['tree' => $bs['liabilities'], 'empty' => 'Tidak ada saldo kewajiban terjurnal.', 'linkTo' => $linkTo])
                <tr class="bg-gray-50 font-semibold"><td class="px-5 py-2 text-gray-700">Total Kewajiban</td><td class="px-5 py-2 text-right text-gray-800">{{ format_currency($bs['total_liabilities']) }}</td></tr>

                {{-- EKUITAS --}}
                <tr class="bg-gray-100"><td colspan="2" class="px-5 py-2 text-xs font-semibold text-gray-700 uppercase">Ekuitas</td></tr>
                @include('finance.accounting._tree', ['tree' => $bs['equity'], 'empty' => 'Tidak ada saldo akun ekuitas.', 'linkTo' => $linkTo])
                <tr>
                    <td class="px-5 py-2 pl-8 text-gray-600">Laba Ditahan <span class="text-xs text-gray-400">(akumulasi laba s/d akhir {{ $year - 1 }}, belum ditutup)</span></td>
                    <td class="px-5 py-2 text-right {{ $bs['prior_earnings'] < 0 ? 'text-red-600' : 'text-gray-800' }}">{{ format_currency($bs['prior_earnings']) }}</td>
                </tr>
                <tr>
                    <td class="px-5 py-2 pl-8 text-gray-600">
                        Laba Tahun Berjalan <span class="text-xs text-gray-400">(1 Jan {{ $year }} — {{ $asOf->translatedFormat('d M Y') }})</span>
                        <a href="{{ route('finance.accounting.income-statement', ['from' => $bs['year_start'], 'to' => $asOf->toDateString()]) }}" class="ml-1 text-xs text-blue-600 hover:underline print:hidden">rincian</a>
                    </td>
                    <td class="px-5 py-2 text-right {{ $bs['current_earnings'] < 0 ? 'text-red-600' : 'text-gray-800' }}">{{ format_currency($bs['current_earnings']) }}</td>
                </tr>
                <tr class="bg-gray-50 font-semibold"><td class="px-5 py-2 text-gray-700">Total Ekuitas</td><td class="px-5 py-2 text-right text-gray-800">{{ format_currency($bs['total_equity']) }}</td></tr>
            </tbody>
            <tfoot>
                <tr class="border-t-2 border-gray-200 bg-blue-50 font-bold">
                    <td class="px-5 py-3 text-gray-800">TOTAL KEWAJIBAN + EKUITAS</td>
                    <td class="px-5 py-3 text-right text-blue-700">{{ format_currency($bs['total_le']) }}</td>
                </tr>
            </tfoot>
        </table>
    </div>

    @if(count($info))
    <div class="bg-white rounded-xl border border-dashed border-gray-300 overflow-hidden">
        <div class="px-5 py-3 border-b border-gray-100">
            <p class="text-sm font-semibold text-gray-700">Informasi di luar jurnal (basis kas)</p>
            <p class="text-xs text-gray-400">Tidak dijumlahkan ke neraca di atas. Pendapatan invoice & biaya tagihan vendor baru dijurnal saat kas diterima/dibayar lewat Transaksi Kas.</p>
        </div>
        <table class="w-full text-sm">
            <tbody class="divide-y divide-gray-100">
                @foreach($info as $i)
                <tr>
                    <td class="px-5 py-2 text-gray-600">
                        <span class="text-xs px-1.5 py-0.5 rounded bg-gray-100 text-gray-500">{{ $i['group'] }}</span>
                        {{ $i['label'] }} <span class="text-xs text-gray-400">({{ $i['sub'] }})</span>
                        @if(Route::has($i['route']))
                        <a href="{{ route($i['route']) }}" class="ml-1 text-xs text-blue-600 hover:underline print:hidden">rincian</a>
                        @endif
                    </td>
                    <td class="px-5 py-2 text-right text-gray-800">{{ format_currency($i['amount']) }}</td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @endif

    <p class="text-xs text-gray-400">Catatan: neraca disusun dari jurnal double-entry berbasis kas. Kas &amp; bank = saldo jurnal (sama dengan saldo Akun Kas &amp; Bank finance, termasuk saldo awal lawan akun 3-9000 Saldo Awal). Piutang Karyawan dari jurnal kasbon. Laba = pendapatan − beban terjurnal; karena pendapatan/beban belum ditutup, laba tahun-tahun lalu tampil sebagai Laba Ditahan.</p>
</div>
@endsection
