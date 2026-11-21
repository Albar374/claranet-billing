@extends('layouts.reseller-portal')
@section('title', 'Laporan Bagi Hasil')
@section('header', 'Laporan Bagi Hasil')

@section('content')
<div class="space-y-5">

    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Laporan Bagi Hasil</h1>
            <p class="text-gray-500 text-sm mt-1">Komisi Anda dari invoice pelanggan yang lunas pada periode terpilih.</p>
        </div>
        <form method="GET" class="flex items-center gap-2">
            <input type="month" name="month" value="{{ $month }}"
                   class="px-3 py-2 border border-gray-300 rounded-lg text-sm">
            <button class="px-3 py-2 bg-gray-700 text-white text-sm rounded-lg hover:bg-gray-800"><i class="fas fa-filter"></i> Filter</button>
        </form>
    </div>

    {{-- Summary --}}
    <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
            <p class="text-xs text-gray-500">Periode</p>
            <p class="text-lg font-bold text-gray-800 mt-0.5">{{ $start->locale('id')->isoFormat('MMMM YYYY') }}</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
            <p class="text-xs text-gray-500">Invoice Lunas</p>
            <p class="text-lg font-bold text-gray-800 mt-0.5">{{ number_format($invoices->count()) }}</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
            <p class="text-xs text-gray-500">Total Pendapatan</p>
            <p class="text-lg font-bold text-green-600 mt-0.5">Rp {{ number_format($revenue, 0, ',', '.') }}</p>
        </div>
        <div class="bg-gradient-to-br from-amber-50 to-yellow-50 rounded-xl border border-amber-200 shadow-sm p-4">
            <p class="text-xs text-amber-700">Komisi Anda ({{ rtrim(rtrim(number_format($rate, 2, ',', '.'), '0'), ',') }}%)</p>
            <p class="text-lg font-bold text-amber-700 mt-0.5">Rp {{ number_format($commission, 0, ',', '.') }}</p>
        </div>
    </div>

    @if ($rate <= 0)
    <div class="bg-blue-50 border border-blue-200 rounded-xl px-4 py-3 text-sm text-blue-800">
        <i class="fas fa-info-circle mr-1"></i>
        Persentase bagi hasil belum di-set oleh admin. Hubungi admin untuk mengatur komisi Anda.
    </div>
    @endif

    {{-- Detail invoice --}}
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm">
        <div class="px-5 py-3 border-b border-gray-200">
            <h2 class="font-semibold text-gray-800">Detail Invoice Lunas</h2>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 border-b border-gray-200">
                    <tr>
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Tgl Bayar</th>
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">No. Invoice</th>
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Pelanggan</th>
                        <th class="px-4 py-1.5 text-right text-xs font-semibold text-gray-500 uppercase">Total</th>
                        <th class="px-4 py-1.5 text-right text-xs font-semibold text-gray-500 uppercase">Komisi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @forelse ($invoices as $inv)
                    @php $rowComm = round(((float) $inv->total_amount) * $rate / 100, 2); @endphp
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-1.5 text-xs text-gray-500 whitespace-nowrap">{{ $inv->paid_at?->format('d M Y H:i') }}</td>
                        <td class="px-4 py-1.5 font-mono text-xs text-blue-600">{{ $inv->invoice_number }}</td>
                        <td class="px-4 py-1.5 text-sm">{{ $inv->customer?->name ?? '—' }}</td>
                        <td class="px-4 py-1.5 text-right text-sm font-mono">Rp {{ number_format($inv->total_amount, 0, ',', '.') }}</td>
                        <td class="px-4 py-1.5 text-right text-sm font-mono font-semibold text-amber-700">Rp {{ number_format($rowComm, 0, ',', '.') }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="5" class="px-4 py-12 text-center text-gray-400">
                        <i class="fas fa-file-invoice text-4xl mb-2 block"></i>Belum ada invoice lunas pada periode ini.
                    </td></tr>
                    @endforelse
                </tbody>
                @if ($invoices->isNotEmpty())
                <tfoot class="bg-gray-50 border-t border-gray-200">
                    <tr>
                        <td colspan="3" class="px-4 py-2 text-right text-xs font-semibold text-gray-500 uppercase">TOTAL</td>
                        <td class="px-4 py-2 text-right text-sm font-mono font-bold text-green-600">Rp {{ number_format($revenue, 0, ',', '.') }}</td>
                        <td class="px-4 py-2 text-right text-sm font-mono font-bold text-amber-700">Rp {{ number_format($commission, 0, ',', '.') }}</td>
                    </tr>
                </tfoot>
                @endif
            </table>
        </div>
    </div>
</div>
@endsection
