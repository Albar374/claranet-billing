@extends('layouts.reseller-portal')
@section('title', 'Laporan Invoice')
@section('header', 'Laporan Invoice')

@section('content')
<div class="space-y-5">

    {{-- Header + Filter --}}
    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Laporan Invoice</h1>
            <p class="text-gray-500 text-sm mt-1">Invoice berdasarkan jatuh tempo bulan yang dipilih.</p>
        </div>
        <form method="GET" class="flex items-center gap-2">
            <select name="month" class="px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white">
                @foreach($months as $val => $label)
                <option value="{{ $val }}" @selected($val === $month)>{{ $label }}</option>
                @endforeach
            </select>
            <button class="px-3 py-2 bg-gray-700 text-white text-sm rounded-lg hover:bg-gray-800">
                <i class="fas fa-filter"></i> Tampilkan
            </button>
        </form>
    </div>

    {{-- Pie Chart + Legend --}}
    @php $total = $stats['paid'] + $stats['unpaid'] + $stats['overdue']; @endphp
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-4">
        <div class="flex items-center gap-6 flex-wrap">

            {{-- Pie --}}
            <div class="flex-shrink-0" style="width:140px;height:140px">
                @if($total > 0)
                <canvas id="chartInvoicePie" width="140" height="140"></canvas>
                @else
                <div class="w-full h-full rounded-full border-4 border-gray-100 flex items-center justify-center text-xs text-gray-400">Kosong</div>
                @endif
            </div>

            {{-- Legend --}}
            <div class="flex-1 min-w-0 space-y-2.5">
                <div class="flex items-center gap-3">
                    <span class="w-3 h-3 rounded-full bg-emerald-500 flex-shrink-0"></span>
                    <div class="flex-1 min-w-0">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-sm text-gray-700 font-medium">Sudah Bayar</span>
                            <span class="text-sm font-bold text-emerald-600">{{ number_format($stats['paid']) }}
                                @if($total > 0)<span class="text-xs text-gray-400 font-normal">({{ number_format($stats['paid']/$total*100,1) }}%)</span>@endif
                            </span>
                        </div>
                        <p class="text-xs text-gray-400">Rp {{ number_format($stats['paid_amount'], 0, ',', '.') }}</p>
                    </div>
                </div>
                <div class="flex items-center gap-3">
                    <span class="w-3 h-3 rounded-full bg-amber-400 flex-shrink-0"></span>
                    <div class="flex-1 min-w-0">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-sm text-gray-700 font-medium">Belum Bayar</span>
                            <span class="text-sm font-bold text-amber-600">{{ number_format($stats['unpaid']) }}
                                @if($total > 0)<span class="text-xs text-gray-400 font-normal">({{ number_format($stats['unpaid']/$total*100,1) }}%)</span>@endif
                            </span>
                        </div>
                        <p class="text-xs text-gray-400">Rp {{ number_format($stats['unpaid_amount'], 0, ',', '.') }}</p>
                    </div>
                </div>
                <div class="flex items-center gap-3">
                    <span class="w-3 h-3 rounded-full bg-red-500 flex-shrink-0"></span>
                    <div class="flex-1 min-w-0">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-sm text-gray-700 font-medium">Jatuh Tempo</span>
                            <span class="text-sm font-bold text-red-500">{{ number_format($stats['overdue']) }}
                                @if($total > 0)<span class="text-xs text-gray-400 font-normal">({{ number_format($stats['overdue']/$total*100,1) }}%)</span>@endif
                            </span>
                        </div>
                        <p class="text-xs text-gray-400">Rp {{ number_format($stats['overdue_amount'], 0, ',', '.') }}</p>
                    </div>
                </div>
                <div class="pt-1 border-t border-gray-100 flex items-center justify-between text-xs text-gray-500">
                    <span>Total invoice</span>
                    <span class="font-semibold text-gray-700">{{ number_format($total) }}</span>
                </div>
            </div>

        </div>
    </div>

    {{-- Invoice Table --}}
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm">
        <div class="px-5 py-3 border-b border-gray-200 flex items-center justify-between">
            <h2 class="font-semibold text-gray-800">
                Daftar Invoice — {{ $start->locale('id')->isoFormat('MMMM YYYY') }}
            </h2>
            <span class="text-xs text-gray-500">{{ $invoices->count() }} invoice</span>
        </div>

        @if($invoices->isEmpty())
        <div class="flex flex-col items-center justify-center py-16 text-gray-400">
            <i class="fas fa-file-invoice text-4xl mb-3"></i>
            <p class="text-sm">Tidak ada invoice jatuh tempo pada bulan ini.</p>
        </div>
        @else
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 border-b border-gray-200">
                    <tr>
                        <th class="px-4 py-2.5 text-left text-xs font-semibold text-gray-500 uppercase">No Invoice</th>
                        <th class="px-4 py-2.5 text-left text-xs font-semibold text-gray-500 uppercase">Pelanggan</th>
                        <th class="px-4 py-2.5 text-center text-xs font-semibold text-gray-500 uppercase">Jatuh Tempo</th>
                        <th class="px-4 py-2.5 text-right text-xs font-semibold text-gray-500 uppercase">Total</th>
                        <th class="px-4 py-2.5 text-center text-xs font-semibold text-gray-500 uppercase">Status</th>
                        <th class="px-4 py-2.5 text-center text-xs font-semibold text-gray-500 uppercase">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach($invoices as $inv)
                    @php
                        $isOverdue = in_array($inv->status, ['unpaid','overdue','partial']) && $inv->due_date && \Carbon\Carbon::parse($inv->due_date)->lt(today());
                        $statusLabel = match($inv->status) {
                            'paid'    => ['label' => 'Lunas',       'cls' => 'bg-emerald-100 text-emerald-700'],
                            'partial' => ['label' => 'Sebagian',    'cls' => 'bg-blue-100 text-blue-700'],
                            'overdue' => ['label' => 'Jatuh Tempo', 'cls' => 'bg-red-100 text-red-600'],
                            'unpaid'  => $isOverdue
                                ? ['label' => 'Jatuh Tempo', 'cls' => 'bg-red-100 text-red-600']
                                : ['label' => 'Belum Bayar', 'cls' => 'bg-amber-100 text-amber-700'],
                            default   => ['label' => ucfirst($inv->status), 'cls' => 'bg-gray-100 text-gray-600'],
                        };
                    @endphp
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-2.5 font-mono text-xs text-gray-700">
                            {{ $inv->invoice_number }}
                        </td>
                        <td class="px-4 py-2.5 text-gray-800 font-medium">
                            {{ $inv->customer?->name ?? '—' }}
                        </td>
                        <td class="px-4 py-2.5 text-center text-gray-600">
                            {{ $inv->due_date ? \Carbon\Carbon::parse($inv->due_date)->format('d M Y') : '—' }}
                        </td>
                        <td class="px-4 py-2.5 text-right font-mono font-semibold text-gray-800">
                            Rp {{ number_format($inv->total_amount, 0, ',', '.') }}
                        </td>
                        <td class="px-4 py-2.5 text-center">
                            <span class="inline-block px-2 py-0.5 rounded-full text-xs font-semibold {{ $statusLabel['cls'] }}">
                                {{ $statusLabel['label'] }}
                            </span>
                        </td>
                        <td class="px-4 py-2.5 text-center">
                            <a href="{{ route('reseller.invoices.show', $inv) }}"
                               class="inline-flex items-center gap-1 px-2 py-1 text-xs rounded-lg bg-gray-100 text-gray-600 hover:bg-gray-200 transition-colors">
                                <i class="fas fa-eye text-[10px]"></i> Detail
                            </a>
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @endif
    </div>

</div>
@endsection

@push('styles')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
@endpush

@push('scripts')
<script>
@if($total > 0)
new Chart(document.getElementById('chartInvoicePie'), {
    type: 'pie',
    data: {
        labels: ['Sudah Bayar', 'Belum Bayar', 'Jatuh Tempo'],
        datasets: [{
            data: [{{ $stats['paid'] }}, {{ $stats['unpaid'] }}, {{ $stats['overdue'] }}],
            backgroundColor: ['#10b981', '#f59e0b', '#ef4444'],
            borderWidth: 2,
            borderColor: '#fff',
        }]
    },
    options: {
        plugins: { legend: { display: false } },
        animation: { duration: 500 },
    }
});
@endif
</script>
@endpush
