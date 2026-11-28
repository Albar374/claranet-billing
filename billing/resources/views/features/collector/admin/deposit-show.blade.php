@extends('layouts.app')
@section('title', 'Setoran ' . ($d->number ?? ''))
@section('breadcrumb')
<a href="{{ route('collector.deposits') }}" class="text-gray-400 hover:text-gray-600"><i class="fas fa-cash-register mr-1"></i> Setoran Kolektor</a>
<span class="text-gray-300 mx-1">/</span><span class="text-gray-400">{{ $d->number }}</span>
@endsection

@use('App\Support\Features\Collector\Collector')
@section('content')
<div class="space-y-5">
    <div>
        <h1 class="text-2xl font-bold text-gray-800">Setoran {{ $d->number }}</h1>
        <p class="text-gray-500 text-sm mt-1">{{ $d->user?->name ?? '-' }} · {{ $d->deposit_date?->format('d/m/Y') }} · {{ $d->statusLabel() }}
            @if($d->reviewer) oleh {{ $d->reviewer->name }} {{ $d->reviewed_at?->format('d/m/Y H:i') }}@endif</p>
    </div>

    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
        @foreach([
            ['Tertagih', Collector::rp($d->expected_amount)],
            ['Diserahkan kolektor', Collector::rp($d->declared_amount)],
            ['Diterima kasir', $d->received_amount !== null ? Collector::rp($d->received_amount) : '-'],
            ['Selisih', $d->variance !== null ? Collector::rp($d->variance) : '-'],
        ] as [$label, $val])
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm px-4 py-3">
            <p class="text-xs text-gray-500">{{ $label }}</p>
            <p class="text-lg font-bold text-gray-800">{{ $val }}</p>
        </div>
        @endforeach
    </div>

    @if($d->note || $d->review_note)
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4 text-sm text-gray-600 space-y-1">
        @if($d->note)<p><b>Catatan kolektor:</b> {{ $d->note }}</p>@endif
        @if($d->review_note)<p><b>Catatan kasir:</b> {{ $d->review_note }}</p>@endif
    </div>
    @endif

    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                <tr><th class="px-4 py-3 text-left">Waktu</th><th class="px-4 py-3 text-left">Pelanggan</th><th class="px-4 py-3 text-left">Invoice</th><th class="px-4 py-3 text-left">No. Bayar</th><th class="px-4 py-3 text-right">Jumlah</th></tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse($d->visits as $v)
                <tr>
                    <td class="px-4 py-2 text-gray-600">{{ $v->visited_at?->format('d/m/Y H:i') }}</td>
                    <td class="px-4 py-2">{{ $v->customer?->name ?? '-' }} <span class="text-xs text-gray-400">{{ $v->customer?->customer_id }}</span></td>
                    <td class="px-4 py-2">
                        @if($v->invoice && \Illuminate\Support\Facades\Route::has('invoices.show'))
                        <a href="{{ route('invoices.show', $v->invoice->id) }}" class="text-blue-600 hover:underline">{{ $v->invoice->invoice_number }}</a>
                        @else {{ $v->invoice?->invoice_number ?? '-' }} @endif
                    </td>
                    <td class="px-4 py-2 text-gray-500">{{ $v->payment?->payment_number ?? 'dibatalkan' }}</td>
                    <td class="px-4 py-2 text-right font-semibold">{{ Collector::rp($v->amount) }}</td>
                </tr>
                @empty
                <tr><td colspan="5" class="px-4 py-6 text-center text-gray-400">{{ $d->status === 'rejected' ? 'Setoran ditolak — tagihan sudah dikembalikan ke kolektor.' : 'Tidak ada data.' }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
