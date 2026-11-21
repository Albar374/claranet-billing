@extends('layouts.app')
@section('title', 'Laporan Pencairan Dana Vendor')
@section('breadcrumb')
<a href="{{ route('vendor.index') }}" class="text-gray-400 hover:text-gray-600"><i class="fas fa-screwdriver-wrench mr-1"></i> Vendor</a>
<span class="mx-1 text-gray-300">/</span>
<span class="text-gray-700">Laporan Pencairan Dana</span>
@endsection

@php
    $rp = fn ($n) => 'Rp ' . number_format((float) $n, 0, ',', '.');
    $badge = ['pending' => 'bg-yellow-100 text-yellow-800', 'processing' => 'bg-blue-100 text-blue-800', 'completed' => 'bg-green-100 text-green-800', 'rejected' => 'bg-red-100 text-red-700'];
    $cards = [
        'all'        => ['Semua Pengajuan', 'text-gray-800'],
        'pending'    => ['Menunggu', 'text-yellow-600'],
        'processing' => ['Diproses', 'text-blue-600'],
        'completed'  => ['Selesai Dicairkan', 'text-green-600'],
        'rejected'   => ['Ditolak', 'text-red-600'],
    ];
@endphp

@section('content')
<div class="space-y-4" x-data="{ mode: @js($mode) }">
    <div>
        <h1 class="text-2xl font-bold text-gray-800">Laporan Pencairan Dana Vendor</h1>
        <p class="text-gray-500 text-sm mt-1">Pencairan dana ke vendor per status pada periode <strong>{{ $periodLabel }}</strong>, serta dana bagi hasil yang belum dicairkan.</p>
    </div>

    <form method="GET" action="{{ route('vendor.report.withdrawals') }}" class="bg-white rounded-xl border border-gray-200 shadow-sm p-3 flex gap-2 flex-wrap items-center">
        <select name="mode" x-model="mode" class="px-3 py-1.5 border border-gray-300 rounded-lg text-sm bg-white">
            <option value="all">Semua Waktu</option>
            <option value="date">Rentang Tanggal</option>
            <option value="month">Bulan</option>
            <option value="year">Tahun</option>
        </select>
        <template x-if="mode === 'date'">
            <div class="flex items-center gap-1">
                <input type="date" name="date_from" value="{{ $filters['date_from'] ?? now()->toDateString() }}" class="px-3 py-1.5 border border-gray-300 rounded-lg text-sm">
                <span class="text-gray-400 text-sm">s/d</span>
                <input type="date" name="date_to" value="{{ $filters['date_to'] ?? now()->toDateString() }}" class="px-3 py-1.5 border border-gray-300 rounded-lg text-sm">
            </div>
        </template>
        <template x-if="mode === 'month'">
            <input type="month" name="month" value="{{ $filters['month'] ?? now()->format('Y-m') }}" class="px-3 py-1.5 border border-gray-300 rounded-lg text-sm">
        </template>
        <template x-if="mode === 'year'">
            <input type="number" name="year" min="2000" max="2100" value="{{ $filters['year'] ?? now()->year }}" class="w-24 px-3 py-1.5 border border-gray-300 rounded-lg text-sm">
        </template>
        <select name="status" class="px-3 py-1.5 border border-gray-300 rounded-lg text-sm bg-white">
            <option value="">— Semua Status —</option>
            @foreach(['pending' => 'Menunggu', 'processing' => 'Diproses', 'completed' => 'Selesai', 'rejected' => 'Ditolak'] as $k => $l)
                <option value="{{ $k }}" @selected(($filters['status'] ?? '') === $k)>{{ $l }}</option>
            @endforeach
        </select>
        <select name="vendor_id" class="px-3 py-1.5 border border-gray-300 rounded-lg text-sm bg-white">
            <option value="">— Semua Vendor —</option>
            @foreach($vendorOptions as $v)
                <option value="{{ $v->id }}" @selected(($filters['vendor_id'] ?? '') == $v->id)>{{ $v->name }}</option>
            @endforeach
        </select>
        <button type="submit" class="px-3 py-1.5 rounded-lg bg-blue-600 text-white text-sm hover:bg-blue-700"><i class="fas fa-filter"></i> Tampilkan</button>
        @if(request()->hasAny(['mode','status','vendor_id','month','year','date_from']))
        <a href="{{ route('vendor.report.withdrawals') }}" class="px-3 py-1.5 rounded-lg border border-gray-300 text-sm hover:bg-gray-50">Reset</a>
        @endif
    </form>

    <div class="grid grid-cols-2 lg:grid-cols-5 gap-3">
        @foreach($cards as $key => [$label, $color])
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-4">
            <p class="text-xs text-gray-500 uppercase font-semibold">{{ $label }}</p>
            <p class="text-lg font-bold {{ $color }} mt-1">{{ $rp($disb[$key]['total']) }}</p>
            <p class="text-[11px] text-gray-400">{{ number_format($disb[$key]['cnt'], 0, ',', '.') }} pengajuan</p>
        </div>
        @endforeach
    </div>

    {{-- Rincian pencairan --}}
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm">
        <div class="px-4 py-3 border-b border-gray-200 flex items-center justify-between">
            <h2 class="font-semibold text-gray-700">Rincian Pencairan — {{ $periodLabel }}</h2>
            <span class="text-xs text-gray-400">{{ $withdrawals->total() }} pengajuan</span>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 border-b border-gray-200">
                    <tr>
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Tanggal</th>
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Vendor</th>
                        <th class="px-4 py-1.5 text-right text-xs font-semibold text-gray-500 uppercase">Jumlah</th>
                        <th class="px-4 py-1.5 text-center text-xs font-semibold text-gray-500 uppercase">Status</th>
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Diproses</th>
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Catatan</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @forelse($withdrawals as $w)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-1.5 text-xs text-gray-600">{{ $w->created_at?->format('d M Y H:i') }}</td>
                        <td class="px-4 py-1.5 font-medium text-gray-800">{{ $w->vendor?->name ?? ('Vendor #' . $w->vendor_id) }}</td>
                        <td class="px-4 py-1.5 text-right font-mono font-semibold">{{ $rp($w->amount) }}</td>
                        <td class="px-4 py-1.5 text-center">
                            <span class="inline-flex items-center px-2 py-0.5 text-xs rounded-full {{ $badge[$w->status] ?? 'bg-gray-100 text-gray-600' }}">{{ $w->statusLabel() }}</span>
                        </td>
                        <td class="px-4 py-1.5 text-xs text-gray-500">{{ $w->approved_at?->format('d M Y H:i') ?? '—' }}</td>
                        <td class="px-4 py-1.5 text-xs text-gray-600 max-w-[280px]">
                            {{ $w->notes ?: '—' }}
                            @if($w->proof_image)<a href="{{ asset('storage/' . $w->proof_image) }}" target="_blank" class="ml-1 text-blue-600 hover:underline"><i class="fas fa-image"></i></a>@endif
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="6" class="text-center py-10 text-gray-400">
                        <i class="fas fa-money-bill-transfer text-3xl mb-2 block"></i>Tidak ada pencairan pada periode ini.
                    </td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($withdrawals->hasPages())
        <div class="p-4 border-t border-gray-200">{{ $withdrawals->links() }}</div>
        @endif
    </div>

    {{-- Saldo belum dicairkan --}}
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm">
        <div class="px-4 py-3 border-b border-gray-200">
            <h2 class="font-semibold text-gray-700">Dana Belum Dicairkan per Vendor</h2>
            <p class="text-xs text-gray-400">Akumulasi seluruh waktu: bagi hasil dari invoice terbayar dikurangi pencairan (menunggu, diproses, selesai).</p>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 border-b border-gray-200">
                    <tr>
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Vendor</th>
                        <th class="px-4 py-1.5 text-right text-xs font-semibold text-gray-500 uppercase">Total Bagi Hasil</th>
                        <th class="px-4 py-1.5 text-right text-xs font-semibold text-gray-500 uppercase">Sudah Dicairkan</th>
                        <th class="px-4 py-1.5 text-right text-xs font-semibold text-gray-500 uppercase">Belum Dicairkan</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @forelse($balanceRows as $b)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-1.5">
                            <a href="{{ route('vendor.show', $b['vendor']) }}" class="font-medium text-gray-800 hover:text-blue-600">{{ $b['vendor']->name }}</a>
                            @if($b['over'] > 0)<div class="text-[11px] text-red-500">Kelebihan pencairan {{ $rp($b['over']) }}</div>@endif
                        </td>
                        <td class="px-4 py-1.5 text-right font-mono">{{ $rp($b['profit']) }}</td>
                        <td class="px-4 py-1.5 text-right font-mono">{{ $rp($b['withdrawn']) }}</td>
                        <td class="px-4 py-1.5 text-right font-mono font-semibold text-green-700">{{ $rp($b['available']) }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="4" class="text-center py-10 text-gray-400">Belum ada vendor.</td></tr>
                    @endforelse
                </tbody>
                @if($balanceRows->count())
                <tfoot class="bg-gray-50 border-t border-gray-200 font-semibold">
                    <tr>
                        <td class="px-4 py-2 text-right text-gray-600">Total</td>
                        <td class="px-4 py-2 text-right font-mono">{{ $rp($balanceSummary['profit']) }}</td>
                        <td class="px-4 py-2 text-right font-mono">{{ $rp($balanceSummary['withdrawn']) }}</td>
                        <td class="px-4 py-2 text-right font-mono text-green-700">{{ $rp($balanceSummary['available']) }}</td>
                    </tr>
                </tfoot>
                @endif
            </table>
        </div>
    </div>
</div>
@endsection
