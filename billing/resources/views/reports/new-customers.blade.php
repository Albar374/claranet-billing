@extends('layouts.app')
@section('title', 'Laporan Invoice Pelanggan Baru')
@section('breadcrumb')
<a href="{{ route('reports.index') }}" class="text-gray-400 hover:text-gray-600">Laporan</a>
<span class="mx-2 text-gray-300">/</span>
<span class="text-gray-600">Invoice Pelanggan Baru</span>
@endsection

@section('content')
<div class="space-y-5">

    <!-- Header -->
    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Invoice Pelanggan Baru</h1>
            <p class="text-gray-500 text-sm mt-1">Daftar invoice yang ditandai sebagai pelanggan baru</p>
        </div>
        <div class="flex gap-2">
            <a href="{{ route('reports.invoices') }}" class="inline-flex items-center gap-2 px-4 py-2.5 bg-white text-gray-700 text-sm font-medium rounded-xl border border-gray-200 hover:bg-gray-50 transition-colors">
                <i class="fas fa-receipt"></i> Laporan Invoice
            </a>
            <a href="{{ route('reports.index') }}" class="inline-flex items-center gap-2 px-4 py-2.5 bg-white text-gray-700 text-sm font-medium rounded-xl border border-gray-200 hover:bg-gray-50 transition-colors">
                <i class="fas fa-coins"></i> Laporan Pendapatan
            </a>
        </div>
    </div>

    <!-- Filter -->
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5">
        <form method="GET" class="flex flex-wrap gap-3 items-end">
            <div>
                <label class="block text-xs font-medium text-gray-500 mb-1">Bulan</label>
                <select name="month" class="px-3 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                    <option value="" {{ $month === '' ? 'selected' : '' }}>Semua Bulan</option>
                    @foreach(range(1, 12) as $m)
                    <option value="{{ $m }}" {{ $month == $m ? 'selected' : '' }}>{{ \Carbon\Carbon::create(null, $m)->isoFormat('MMMM') }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-500 mb-1">Tahun</label>
                <select name="year" class="px-3 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                    @for($y = now()->year; $y >= now()->year - 3; $y--)
                    <option value="{{ $y }}" {{ $year == $y ? 'selected' : '' }}>{{ $y }}</option>
                    @endfor
                </select>
            </div>
            <button type="submit" class="px-4 py-2.5 bg-gray-800 text-white text-sm font-medium rounded-xl hover:bg-gray-700 transition-colors">
                <i class="fas fa-search mr-1"></i> Tampilkan
            </button>
            <a href="{{ route('reports.new-customers.export-csv', ['year' => $year, 'month' => $month]) }}"
               class="px-4 py-2.5 bg-green-600 text-white text-sm font-medium rounded-xl hover:bg-green-700 transition-colors">
                <i class="fas fa-file-excel mr-1"></i> Export Excel
            </a>
            <a href="{{ route('reports.new-customers.export-pdf', ['year' => $year, 'month' => $month]) }}" target="_blank"
               class="px-4 py-2.5 bg-red-600 text-white text-sm font-medium rounded-xl hover:bg-red-700 transition-colors">
                <i class="fas fa-file-pdf mr-1"></i> Export PDF
            </a>
        </form>
    </div>

    <!-- Summary Cards -->
    @php
        $periodLabel = $month !== ''
            ? \Carbon\Carbon::create($year, $month, 1)->isoFormat('MMMM YYYY')
            : 'Tahun ' . $year;
    @endphp
    <div class="grid grid-cols-2 lg:grid-cols-5 gap-4">
        <div class="stat-card lg:col-span-1">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm text-gray-500 mb-1">Total Invoice</p>
                    <p class="text-2xl font-bold text-indigo-600">{{ number_format($summary['total']) }}</p>
                    <p class="text-xs text-gray-400 mt-1">{{ $periodLabel }}</p>
                </div>
                <div class="w-11 h-11 bg-indigo-100 rounded-xl flex items-center justify-center shrink-0">
                    <i class="fas fa-file-invoice text-indigo-600"></i>
                </div>
            </div>
        </div>
        <div class="stat-card lg:col-span-1">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm text-gray-500 mb-1">Lunas</p>
                    <p class="text-2xl font-bold text-green-600">{{ number_format($summary['paid']) }}</p>
                    <p class="text-xs text-gray-400 mt-1">invoice</p>
                </div>
                <div class="w-11 h-11 bg-green-100 rounded-xl flex items-center justify-center shrink-0">
                    <i class="fas fa-check-circle text-green-600"></i>
                </div>
            </div>
        </div>
        <div class="stat-card lg:col-span-1">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm text-gray-500 mb-1">Belum Bayar</p>
                    <p class="text-2xl font-bold text-red-500">{{ number_format($summary['unpaid']) }}</p>
                    <p class="text-xs text-gray-400 mt-1">invoice</p>
                </div>
                <div class="w-11 h-11 bg-red-100 rounded-xl flex items-center justify-center shrink-0">
                    <i class="fas fa-clock text-red-500"></i>
                </div>
            </div>
        </div>
        <div class="stat-card lg:col-span-1">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm text-gray-500 mb-1">Total Nominal</p>
                    <p class="text-xl font-bold text-gray-800">Rp {{ number_format($summary['total_amount'], 0, ',', '.') }}</p>
                    <p class="text-xs text-gray-400 mt-1">semua status</p>
                </div>
                <div class="w-11 h-11 bg-gray-100 rounded-xl flex items-center justify-center shrink-0">
                    <i class="fas fa-coins text-gray-600"></i>
                </div>
            </div>
        </div>
        <div class="stat-card lg:col-span-1">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm text-gray-500 mb-1">Terbayar</p>
                    <p class="text-xl font-bold text-green-700">Rp {{ number_format($summary['paid_amount'], 0, ',', '.') }}</p>
                    <p class="text-xs text-gray-400 mt-1">sudah lunas</p>
                </div>
                <div class="w-11 h-11 bg-green-100 rounded-xl flex items-center justify-center shrink-0">
                    <i class="fas fa-wallet text-green-600"></i>
                </div>
            </div>
        </div>
    </div>

    <!-- Table -->
    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <div class="px-5 py-3.5 border-b border-gray-100 flex items-center justify-between">
            <h3 class="font-semibold text-gray-800">Daftar Invoice Pelanggan Baru</h3>
            <span class="text-xs text-gray-400">{{ $invoices->total() }} invoice &mdash; {{ $periodLabel }}</span>
        </div>
        <div class="overflow-x-auto" x-data>
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-500">
                    <tr class="border-b border-gray-100">
                        <th class="px-5 py-1.5 text-left">No. Invoice</th>
                        <th class="px-5 py-1.5 text-left">Pelanggan</th>
                        <th class="px-5 py-1.5 text-left hidden sm:table-cell">Paket</th>
                        <th class="px-5 py-1.5 text-left hidden md:table-cell">Zona</th>
                        <th class="px-5 py-1.5 text-left hidden lg:table-cell">Periode</th>
                        <th x-show="$store.display.showTax" x-cloak class="px-5 py-1.5 text-right whitespace-nowrap">Harga Paket</th>
                        <th x-show="$store.display.showTax" x-cloak class="px-5 py-1.5 text-right whitespace-nowrap">PPN 11%</th>
                        <th x-show="$store.display.showTax" x-cloak class="px-5 py-1.5 text-right whitespace-nowrap">Biaya Admin</th>
                        <th class="px-5 py-1.5 text-right">Nominal</th>
                        <th class="px-5 py-1.5 text-center">Status</th>
                        <th class="px-5 py-1.5 text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @forelse($invoices as $invoice)
                    @php $ncHargaPaket = ($invoice->subtotal ?? 0) / 111 * 100; @endphp
                    <tr class="hover:bg-gray-50 transition-colors">
                        <td class="px-5 py-1.5 font-mono text-xs font-medium text-blue-600">
                            {{ $invoice->invoice_number }}
                        </td>
                        <td class="px-5 py-1.5">
                            <div class="font-medium text-gray-800 text-sm">{{ $invoice->customer->name ?? '-' }}</div>
                            <div class="text-xs text-gray-400">{{ $invoice->customer->customer_id ?? '' }}</div>
                        </td>
                        <td class="px-5 py-1.5 text-xs text-gray-600 hidden sm:table-cell">
                            {{ $invoice->customer->package->name ?? '-' }}
                        </td>
                        <td class="px-5 py-1.5 text-xs text-gray-600 hidden md:table-cell">
                            {{ $invoice->customer->zone->name ?? '-' }}
                        </td>
                        <td class="px-5 py-1.5 text-xs text-gray-500 hidden lg:table-cell">
                            {{ $invoice->period_start?->format('d M Y') }} &ndash; {{ $invoice->period_end?->format('d M Y') }}
                        </td>
                        <td x-show="$store.display.showTax" x-cloak class="px-5 py-1.5 text-right font-mono text-xs text-gray-600 whitespace-nowrap">
                            Rp {{ number_format($ncHargaPaket, 0, ',', '.') }}
                        </td>
                        <td x-show="$store.display.showTax" x-cloak class="px-5 py-1.5 text-right font-mono text-xs text-orange-600 whitespace-nowrap">
                            Rp {{ number_format($ncHargaPaket * 0.11, 0, ',', '.') }}
                        </td>
                        <td x-show="$store.display.showTax" x-cloak class="px-5 py-1.5 text-right font-mono text-xs text-blue-600 whitespace-nowrap">
                            Rp {{ number_format($invoice->admin_fee ?? 0, 0, ',', '.') }}
                        </td>
                        <td class="px-5 py-1.5 text-right font-mono font-semibold text-gray-800 text-sm">
                            Rp {{ number_format($invoice->total_amount, 0, ',', '.') }}
                        </td>
                        <td class="px-5 py-1.5 text-center">
                            @php
                                $statusMap = [
                                    'paid'      => ['bg-green-100 text-green-700', 'Lunas'],
                                    'unpaid'    => ['bg-yellow-100 text-yellow-700', 'Belum Bayar'],
                                    'overdue'   => ['bg-red-100 text-red-700', 'Jatuh Tempo'],
                                    'cancelled' => ['bg-gray-100 text-gray-500', 'Dibatalkan'],
                                    'partial'   => ['bg-blue-100 text-blue-700', 'Sebagian'],
                                ];
                                [$cls, $lbl] = $statusMap[$invoice->status] ?? ['bg-gray-100 text-gray-500', ucfirst($invoice->status)];
                            @endphp
                            <span class="inline-block px-2.5 py-0.5 rounded-full text-xs font-medium {{ $cls }}">{{ $lbl }}</span>
                        </td>
                        <td class="px-5 py-1.5 text-center">
                            <a href="{{ $invoice->is_manual ? route('invoices.manual.show', $invoice) : route('invoices.show', $invoice) }}"
                               class="inline-flex items-center gap-1 px-2.5 py-1 text-xs text-blue-600 hover:bg-blue-50 rounded-lg transition-colors">
                                <i class="fas fa-eye"></i> Lihat
                            </a>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td :colspan="$store.display.showTax ? 11 : 8" class="px-5 py-14 text-center">
                            <i class="fas fa-user-plus text-gray-300 text-4xl mb-3 block"></i>
                            <p class="text-gray-500 text-sm font-medium">Tidak ada invoice pelanggan baru</p>
                            <p class="text-gray-400 text-xs mt-1">{{ $periodLabel }}</p>
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($invoices->hasPages())
        <div class="px-5 py-3 border-t border-gray-100">{{ $invoices->links() }}</div>
        @endif
    </div>

</div>
@endsection
