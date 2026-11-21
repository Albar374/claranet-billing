@extends('layouts.app')

@section('title', 'Neraca Saldo')

@section('content')
@php
    $keys = ['open_d', 'open_c', 'mov_d', 'mov_c', 'close_d', 'close_c'];
    $cell = fn ($v) => $v > 0.004 ? format_currency((float) $v) : '';
@endphp
<div class="space-y-6">

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Neraca Saldo</h1>
            <p class="text-sm text-gray-500 mt-1">{{ $from->translatedFormat('d M Y') }} — {{ $to->translatedFormat('d M Y') }}</p>
        </div>
        <div class="flex items-center gap-2 print:hidden">
            @include('finance.reports._filter')
            @include('finance.reports._export')
            <button onclick="window.print()" class="px-3 py-2 rounded-lg text-sm border border-gray-300 text-gray-600"><i class="fas fa-print"></i></button>
        </div>
    </div>

    @include('finance.accounting._nav')

    @if($tb['balanced'])
    <div class="p-3 bg-green-50 border border-green-200 rounded-xl text-green-700 text-sm"><i class="fas fa-check-circle"></i> Seimbang: total saldo debit = total saldo kredit.</div>
    @else
    <div class="p-3 bg-red-50 border border-red-200 rounded-xl text-red-700 text-sm"><i class="fas fa-triangle-exclamation"></i> Tidak seimbang — periksa jurnal (selisih {{ format_currency(abs($tb['totals']['close_d'] - $tb['totals']['close_c'])) }}).</div>
    @endif

    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="border-b border-gray-200 bg-gray-50">
                        <th rowspan="2" class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Kode</th>
                        <th rowspan="2" class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Akun</th>
                        <th colspan="2" class="px-4 py-1 text-center text-xs font-semibold text-gray-500 uppercase border-l border-gray-200">Saldo Awal</th>
                        <th colspan="2" class="px-4 py-1 text-center text-xs font-semibold text-gray-500 uppercase border-l border-gray-200">Mutasi</th>
                        <th colspan="2" class="px-4 py-1 text-center text-xs font-semibold text-gray-500 uppercase border-l border-gray-200">Saldo Akhir</th>
                    </tr>
                    <tr class="border-b border-gray-200 bg-gray-50">
                        @for($i = 0; $i < 3; $i++)
                        <th class="px-4 py-1 text-right text-xs font-semibold text-gray-500 border-l border-gray-200">Debit</th>
                        <th class="px-4 py-1 text-right text-xs font-semibold text-gray-500">Kredit</th>
                        @endfor
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($tb['rows'] as $r)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-2 font-mono text-gray-600 whitespace-nowrap">{{ $r->account->code }}</td>
                        <td class="px-4 py-2 text-gray-800">
                            <a href="{{ route('finance.accounting.ledger', ['account_id' => $r->account->id, 'from' => $from->toDateString(), 'to' => $to->toDateString()]) }}" class="hover:underline">{{ $r->account->name }}</a>
                            <span class="text-xs text-gray-400">{{ $r->account->type_label }}</span>
                        </td>
                        @foreach($keys as $k)
                        <td class="px-4 py-2 text-right text-gray-800 whitespace-nowrap {{ in_array($k, ['open_d', 'mov_d', 'close_d'], true) ? 'border-l border-gray-100' : '' }}">{{ $cell($r->$k) }}</td>
                        @endforeach
                    </tr>
                    @empty
                    <tr><td colspan="8" class="px-5 py-8 text-center text-gray-400">Belum ada jurnal.</td></tr>
                    @endforelse
                </tbody>
                <tfoot>
                    <tr class="border-t-2 border-gray-200 bg-blue-50 font-bold">
                        <td colspan="2" class="px-4 py-2 text-gray-800">TOTAL</td>
                        @foreach($keys as $k)
                        <td class="px-4 py-2 text-right whitespace-nowrap">{{ format_currency($tb['totals'][$k]) }}</td>
                        @endforeach
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
    <p class="text-xs text-gray-400">Saldo awal = semua jurnal sebelum tanggal awal + saldo awal akun. Akun pendapatan &amp; beban belum ditutup ke Laba Ditahan (akumulasi sejak awal).</p>
</div>
@endsection
