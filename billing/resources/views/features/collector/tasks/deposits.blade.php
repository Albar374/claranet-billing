@extends('layouts.app')
@section('title', 'Setoran Kolektor')
@section('breadcrumb')
<a href="{{ route('collector.tasks') }}" class="text-gray-400 hover:text-gray-600"><i class="fas fa-hand-holding-dollar mr-1"></i> Tagih Lapangan</a>
<span class="text-gray-300 mx-1">/</span><span class="text-gray-400">Setoran</span>
@endsection

@use('App\Support\Features\Collector\Collector')
@use('App\Support\Features\Collector\CollectorDeposit')
@section('content')
@php
    $inp = 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500';
    $tone = ['pending' => 'bg-yellow-100 text-yellow-700', 'approved' => 'bg-green-100 text-green-700', 'rejected' => 'bg-red-100 text-red-700'];
@endphp
<div class="space-y-5">

    <div>
        <h1 class="text-2xl font-bold text-gray-800">Setoran ke Kasir</h1>
        <p class="text-gray-500 text-sm mt-1">Semua uang tunai yang sudah Anda terima dan belum disetor ikut dalam satu setoran. Isi jumlah uang yang Anda serahkan; kasir mencatat jumlah yang benar-benar diterima.</p>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5 space-y-3">
            <p class="text-xs text-gray-500">Tunai belum disetor</p>
            <p class="text-2xl font-bold text-blue-600">{{ Collector::rp($heldS) }}</p>
            <p class="text-xs text-gray-400">{{ $heldN }} pembayaran</p>
            @if($heldN > 0)
            <form method="POST" action="{{ route('collector.tasks.deposit.store') }}" class="space-y-2 pt-2 border-t border-gray-100"
                  onsubmit="return confirm('Ajukan setoran sekarang?');">
                @csrf
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Jumlah diserahkan (Rp)</label>
                    <input type="number" name="declared_amount" value="{{ (int) round($heldS) }}" min="0" step="1" required class="{{ $inp }}">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Tanggal setoran</label>
                    <input type="date" name="deposit_date" value="{{ now()->toDateString() }}" max="{{ now()->toDateString() }}" class="{{ $inp }}">
                    <p class="text-xs text-gray-400 mt-1">Pembayaran sampai tanggal ini yang belum disetor ikut disetor.</p>
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Catatan</label>
                    <input type="text" name="note" maxlength="255" class="{{ $inp }}" placeholder="mis. kurang Rp 5.000 untuk kembalian">
                </div>
                <button type="submit" class="w-full px-4 py-2 bg-green-600 text-white text-sm font-medium rounded-lg hover:bg-green-700"><i class="fas fa-cash-register mr-1"></i> Ajukan Setoran</button>
            </form>
            @endif
        </div>

        <div class="lg:col-span-2 bg-white rounded-xl border border-gray-100 shadow-sm">
            <div class="px-5 py-3 border-b border-gray-100 font-semibold text-gray-800"><i class="fas fa-list text-blue-500 mr-1"></i> Pembayaran belum disetor</div>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                        <tr><th class="px-4 py-2 text-left">Waktu</th><th class="px-4 py-2 text-left">Pelanggan</th><th class="px-4 py-2 text-left">Invoice</th><th class="px-4 py-2 text-right">Jumlah</th></tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse($collections as $v)
                        <tr>
                            <td class="px-4 py-2 text-gray-600">{{ $v->visited_at?->format('d/m H:i') }}</td>
                            <td class="px-4 py-2">{{ $v->customer?->name ?? '-' }}</td>
                            <td class="px-4 py-2 text-gray-500">{{ $v->invoice?->invoice_number ?? '-' }}</td>
                            <td class="px-4 py-2 text-right font-semibold">{{ Collector::rp($v->amount) }}</td>
                        </tr>
                        @empty
                        <tr><td colspan="4" class="px-4 py-6 text-center text-gray-400">Tidak ada uang yang perlu disetor.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="bg-white rounded-xl border border-gray-100 shadow-sm">
        <div class="px-5 py-3 border-b border-gray-100 font-semibold text-gray-800"><i class="fas fa-clock-rotate-left text-blue-500 mr-1"></i> Riwayat Setoran</div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                    <tr>
                        <th class="px-4 py-2 text-left">No.</th><th class="px-4 py-2 text-left">Tanggal</th><th class="px-4 py-2 text-center">Tagihan</th>
                        <th class="px-4 py-2 text-right">Tertagih</th><th class="px-4 py-2 text-right">Diserahkan</th><th class="px-4 py-2 text-right">Diterima</th>
                        <th class="px-4 py-2 text-right">Selisih</th><th class="px-4 py-2 text-center">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($deposits as $d)
                    <tr>
                        <td class="px-4 py-2 font-medium">{{ $d->number }}</td>
                        <td class="px-4 py-2">{{ $d->deposit_date?->format('d/m/Y') }}</td>
                        <td class="px-4 py-2 text-center">{{ $d->collections_count }}</td>
                        <td class="px-4 py-2 text-right">{{ Collector::rp($d->expected_amount) }}</td>
                        <td class="px-4 py-2 text-right">{{ Collector::rp($d->declared_amount) }}</td>
                        <td class="px-4 py-2 text-right">{{ $d->received_amount !== null ? Collector::rp($d->received_amount) : '-' }}</td>
                        <td class="px-4 py-2 text-right {{ (float) $d->variance < 0 ? 'text-red-600' : ((float) $d->variance > 0 ? 'text-green-600' : 'text-gray-500') }}">{{ $d->variance !== null ? Collector::rp($d->variance) : '-' }}</td>
                        <td class="px-4 py-2 text-center">
                            <span class="px-2 py-0.5 rounded-full text-xs {{ $tone[$d->status] ?? 'bg-gray-100 text-gray-600' }}">{{ $d->statusLabel() }}</span>
                            @if($d->review_note)<p class="text-xs text-gray-400 mt-0.5">{{ $d->review_note }}</p>@endif
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="8" class="px-4 py-6 text-center text-gray-400">Belum ada setoran.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="px-5 py-3">{{ $deposits->links() }}</div>
    </div>
</div>
@endsection
