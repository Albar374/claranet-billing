@extends('layouts.app')
@section('title', 'Laporan Titip Bayar')
@section('breadcrumb')
<a href="{{ route('reports.index') }}" class="text-gray-400 hover:text-gray-600">Laporan</a>
<span class="mx-2 text-gray-300">/</span>
<span class="text-gray-600">Titip Bayar</span>
@endsection

@section('content')
<div class="space-y-5">

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800 flex items-center gap-2">
                <i class="fas fa-hand-holding-dollar text-amber-500"></i> Laporan Titip Bayar
            </h1>
            <p class="text-gray-500 text-sm mt-1">Pembayaran yang dititipkan lewat pihak ketiga — tagihan pelanggan ISP &amp; reseller.</p>
        </div>
    </div>

    {{-- Filter --}}
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5">
        <form method="GET" class="flex flex-wrap items-end gap-3">
            <div>
                <label class="block text-xs font-semibold text-gray-600 mb-1">Dari Tanggal</label>
                <input type="date" name="from" value="{{ $from->toDateString() }}"
                       class="px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-amber-500">
            </div>
            <div>
                <label class="block text-xs font-semibold text-gray-600 mb-1">Sampai Tanggal</label>
                <input type="date" name="to" value="{{ $to->toDateString() }}"
                       class="px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-amber-500">
            </div>
            <div>
                <label class="block text-xs font-semibold text-gray-600 mb-1">Pemilik Tagihan</label>
                <select name="owner" class="px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-amber-500 bg-white">
                    <option value="">Semua</option>
                    <option value="isp" {{ $owner==='isp' ? 'selected' : '' }}>Pelanggan ISP</option>
                    <option value="reseller" {{ $owner==='reseller' ? 'selected' : '' }}>Pelanggan Reseller</option>
                </select>
            </div>
            <div>
                <label class="block text-xs font-semibold text-gray-600 mb-1">Status Setoran</label>
                <select name="settle" class="px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-amber-500 bg-white">
                    <option value="">Semua</option>
                    <option value="unsettled" {{ $settle==='unsettled' ? 'selected' : '' }}>Belum Disetor</option>
                    <option value="settled" {{ $settle==='settled' ? 'selected' : '' }}>Sudah Disetor</option>
                </select>
            </div>
            <div class="flex-1 min-w-[200px]">
                <label class="block text-xs font-semibold text-gray-600 mb-1">Cari</label>
                <input type="text" name="q" value="{{ $search }}" placeholder="Penitip / pelanggan / no. bayar..."
                       class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-amber-500">
            </div>
            <button type="submit" class="inline-flex items-center gap-2 px-4 py-2.5 bg-gray-800 text-white text-sm font-medium rounded-xl hover:bg-gray-700">
                <i class="fas fa-search"></i> Filter
            </button>
            @if(request()->anyFilled(['from','to','owner','settle','q']))
            <a href="{{ route('reports.titip-bayar') }}" class="inline-flex items-center gap-2 px-4 py-2.5 bg-gray-100 text-gray-600 text-sm font-medium rounded-xl hover:bg-gray-200">
                <i class="fas fa-times"></i> Reset
            </a>
            @endif
        </form>
    </div>

    {{-- Ringkasan --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
            <p class="text-xs text-gray-500 mb-1">Jumlah Transaksi</p>
            <p class="text-xl font-bold text-gray-800">{{ number_format($totalCount, 0, ',', '.') }}</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
            <p class="text-xs text-gray-500 mb-1">Total Titip Bayar</p>
            <p class="text-xl font-bold text-amber-600 font-mono">Rp {{ number_format($totalAmount, 0, ',', '.') }}</p>
        </div>
        <div class="bg-white rounded-xl border border-emerald-200 shadow-sm p-4">
            <p class="text-xs text-gray-500 mb-1">Sudah Disetor</p>
            <p class="text-lg font-bold text-emerald-600 font-mono">Rp {{ number_format($settledAmount, 0, ',', '.') }}</p>
        </div>
        <div class="bg-white rounded-xl border border-amber-200 shadow-sm p-4">
            <p class="text-xs text-gray-500 mb-1">Belum Disetor</p>
            <p class="text-lg font-bold text-amber-600 font-mono">Rp {{ number_format($unsettledAmount, 0, ',', '.') }}</p>
        </div>
    </div>

    {{-- Breakdown pemilik tagihan --}}
    <div class="grid grid-cols-2 gap-4">
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
            <p class="text-xs text-gray-500 mb-1">Pelanggan ISP</p>
            <p class="text-lg font-bold text-blue-600 font-mono">Rp {{ number_format($ispAmount, 0, ',', '.') }}</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
            <p class="text-xs text-gray-500 mb-1">Pelanggan Reseller</p>
            @if($resellerAmount === null)
            <p class="text-lg">@include('kemitraan._hidden-revenue')</p>
            @else
            <p class="text-lg font-bold text-violet-600 font-mono">Rp {{ number_format($resellerAmount, 0, ',', '.') }}</p>
            @endif
        </div>
    </div>

    {{-- Tabel --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <div class="px-5 py-3 border-b border-gray-100">
            <p class="text-sm text-gray-500">{{ $payments->total() }} pembayaran titip</p>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead>
                    <tr class="border-b border-gray-100 bg-gray-50">
                        <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Tgl Bayar</th>
                        <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 uppercase hidden md:table-cell">No. Bayar</th>
                        <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Pelanggan</th>
                        <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 uppercase hidden sm:table-cell">Invoice</th>
                        <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Dititipkan Oleh</th>
                        <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 uppercase hidden lg:table-cell">Metode</th>
                        <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Setoran</th>
                        <th class="px-3 py-2 text-right text-xs font-semibold text-gray-500 uppercase">Jumlah</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                    @forelse($payments as $pay)
                    <tr class="hover:bg-gray-50 transition-colors">
                        <td class="px-3 py-2 text-sm text-gray-600 whitespace-nowrap">{{ \Carbon\Carbon::parse($pay->paid_at)->format('d M Y, H:i') }}</td>
                        <td class="px-3 py-2 text-sm font-mono text-gray-600 hidden md:table-cell">{{ $pay->payment_number }}</td>
                        <td class="px-3 py-2">
                            <div class="text-sm font-medium text-gray-800 leading-tight flex items-center gap-1.5">
                                {{ $pay->customer?->name ?? '-' }}
                                @if($pay->customer?->reseller_id)
                                <span class="inline-flex items-center px-1.5 py-0.5 rounded-full text-[10px] font-semibold bg-violet-100 text-violet-700" title="{{ $pay->customer->reseller?->name }}">Reseller</span>
                                @else
                                <span class="inline-flex items-center px-1.5 py-0.5 rounded-full text-[10px] font-semibold bg-blue-100 text-blue-700">ISP</span>
                                @endif
                            </div>
                            <div class="text-xs text-gray-400">{{ $pay->customer?->customer_id }}</div>
                        </td>
                        <td class="px-3 py-2 hidden sm:table-cell">
                            @if($pay->invoice)
                            <a href="{{ $pay->invoice->is_manual ? route('invoices.manual.show', $pay->invoice) : route('invoices.show', $pay->invoice) }}" class="text-sm text-blue-600 hover:underline font-mono">{{ $pay->invoice->invoice_number }}</a>
                            @else <span class="text-gray-400 text-sm">-</span> @endif
                        </td>
                        <td class="px-3 py-2 text-sm text-gray-800 font-medium">{{ $pay->titip_by ?: '—' }}</td>
                        <td class="px-3 py-2 hidden lg:table-cell">
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium {{ $pay->method === 'cash' ? 'bg-green-100 text-green-800' : 'bg-blue-100 text-blue-800' }}">{{ ucfirst($pay->method) }}</span>
                        </td>
                        <td class="px-3 py-2">
                            @if($pay->titip_settled_at)
                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-semibold bg-emerald-100 text-emerald-700"
                                  title="Disetor {{ $pay->titip_settled_at->format('d M Y, H:i') }}{{ $pay->settledBy ? ' oleh '.$pay->settledBy->name : '' }}">
                                <i class="fas fa-check text-[9px]"></i> Disetor
                            </span>
                            <div class="text-[10px] text-gray-400 mt-0.5">{{ $pay->titip_settled_at->format('d M Y') }}</div>
                            @else
                            <form method="POST" action="{{ route('payments.terima-titip', $pay) }}"
                                  onsubmit="return confirm('Konfirmasi uang titipan{{ $pay->titip_by ? ' dari '.$pay->titip_by : '' }} sudah diterima/disetor?')">
                                @csrf
                                <button type="submit"
                                        class="inline-flex items-center gap-1 px-2 py-1 text-[11px] font-semibold bg-emerald-600 text-white rounded-lg hover:bg-emerald-700 transition-colors">
                                    <i class="fas fa-hand-holding-dollar text-[9px]"></i> Terima Uang
                                </button>
                            </form>
                            @endif
                        </td>
                        <td class="px-3 py-2 text-sm font-bold text-amber-600 font-mono text-right whitespace-nowrap">Rp {{ number_format($pay->amount, 0, ',', '.') }}</td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="8" class="px-5 py-12 text-center">
                            <i class="fas fa-hand-holding-dollar text-gray-300 text-4xl mb-3 block"></i>
                            <p class="text-gray-500 text-sm">Tidak ada pembayaran titip pada periode ini</p>
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($payments->hasPages())
        <div class="px-5 py-4 border-t border-gray-100">{{ $payments->links() }}</div>
        @endif
    </div>

</div>
@endsection
