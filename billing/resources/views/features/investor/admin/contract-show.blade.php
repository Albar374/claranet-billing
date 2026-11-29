@extends('layouts.app')
@section('title', 'Kontrak ' . $contract->name)
@section('breadcrumb')
<a href="{{ route('investor.index') }}" class="text-gray-400 hover:text-gray-600"><i class="fas fa-handshake-angle mr-1"></i> Bagi Hasil Investor</a>
<span class="text-gray-300 mx-1">/</span>
<span class="text-gray-600">{{ $contract->name }}</span>
@endsection

@use('App\Support\Features\Investor\InvestorService')
@section('content')
@php
    $inp = 'px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500';
    $tone = ['draft' => 'bg-gray-100 text-gray-700', 'approved' => 'bg-yellow-100 text-yellow-800', 'paid' => 'bg-green-100 text-green-700'];
    $pct = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, ',', ''), '0'), ',');
@endphp
<div class="space-y-5">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">{{ $contract->name }}</h1>
            <p class="text-gray-500 text-sm mt-1">{{ $contract->investor?->name ?? '-' }} · {{ $contract->statusLabel() }} · mulai {{ $contract->start_date?->format('d/m/Y') }}{{ $contract->end_date ? ' s/d ' . $contract->end_date->format('d/m/Y') : '' }}</p>
        </div>
        @if($canManage)
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('investor.contracts.edit', $contract->id) }}" class="inline-flex items-center gap-2 px-4 py-2 bg-white border border-gray-300 text-gray-700 text-sm rounded-xl hover:bg-gray-50"><i class="fas fa-pen"></i> Edit</a>
            <form method="POST" action="{{ route('investor.contracts.destroy', $contract->id) }}" onsubmit="return confirm('Hapus kontrak? Kontrak yang sudah punya laporan disetujui/dibayar hanya diakhiri.')">
                @csrf @method('DELETE')
                <button class="inline-flex items-center gap-2 px-4 py-2 bg-red-50 text-red-700 text-sm rounded-xl hover:bg-red-100"><i class="fas fa-trash"></i> Hapus</button>
            </form>
        </div>
        @endif
    </div>

    <div class="grid grid-cols-2 lg:grid-cols-5 gap-3">
        @foreach([
            ['Modal', InvestorService::rp($payback['capital'])],
            ['Bagi Hasil', $pct($contract->share_percent) . '% · ' . $contract->basisLabel()],
            ['Potongan / Bulan', InvestorService::rp($contract->monthly_cost)],
            ['Sudah Dibayar', InvestorService::rp($payback['paid'])],
            ['Balik Modal', $payback['percent'] . '%' . ($contract->stop_at_payback ? ' (berhenti saat 100%)' : '')],
        ] as [$label, $val])
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm px-4 py-3">
            <p class="text-xs text-gray-500">{{ $label }}</p>
            <p class="text-base font-bold text-gray-800">{{ $val }}</p>
        </div>
        @endforeach
    </div>

    <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5 text-sm space-y-1">
        <p><span class="text-gray-500">Cakupan:</span> {{ $contract->areaLabel() }}</p>
        <p><span class="text-gray-500">PPN:</span> {{ $contract->exclude_tax ? 'dikeluarkan dari dasar' : 'ikut dihitung' }}</p>
        @if($contract->cost_note)<p><span class="text-gray-500">Keterangan potongan:</span> {{ $contract->cost_note }}</p>@endif
        @if($contract->notes)<p class="whitespace-pre-line"><span class="text-gray-500">Catatan:</span> {{ $contract->notes }}</p>@endif
    </div>

    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <div class="px-5 py-3 border-b border-gray-100 flex flex-wrap items-end justify-between gap-3">
            <h2 class="font-semibold text-gray-800"><i class="fas fa-file-invoice-dollar text-blue-500 mr-1"></i> Laporan</h2>
            @if($canManage)
            <form method="POST" action="{{ route('investor.statements.generate.store') }}" class="flex items-end gap-2">
                @csrf
                <input type="hidden" name="contract_id" value="{{ $contract->id }}">
                <input type="month" name="period" value="{{ $defaultPeriod }}" required class="{{ $inp }}">
                <button class="px-3 py-2 bg-blue-600 text-white text-sm rounded-lg hover:bg-blue-700"><i class="fas fa-calculator mr-1"></i> Buat Laporan</button>
            </form>
            @endif
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                    <tr><th class="px-4 py-3 text-left">Periode</th><th class="px-4 py-3 text-right">Dasar</th><th class="px-4 py-3 text-right">Bagi Hasil</th><th class="px-4 py-3 text-right">Bersih</th><th class="px-4 py-3 text-center">Status</th></tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($statements as $s)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-3"><a href="{{ route('investor.statements.show', $s->id) }}" class="text-blue-600 hover:underline">{{ $s->periodLabel() }}</a> <span class="text-xs text-gray-400">{{ $s->number }}</span></td>
                        <td class="px-4 py-3 text-right">{{ InvestorService::rp($s->base_amount) }}</td>
                        <td class="px-4 py-3 text-right">{{ InvestorService::rp($s->share_amount) }}</td>
                        <td class="px-4 py-3 text-right font-semibold">{{ InvestorService::rp($s->net_amount) }}</td>
                        <td class="px-4 py-3 text-center"><span class="px-2 py-0.5 rounded-full text-xs font-medium {{ $tone[$s->status] ?? '' }}">{{ $s->statusLabel() }}</span></td>
                    </tr>
                    @empty
                    <tr><td colspan="5" class="px-4 py-6 text-center text-gray-400">Belum ada laporan.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <div class="px-5 py-3 border-b border-gray-100"><h2 class="font-semibold text-gray-800"><i class="fas fa-users text-blue-500 mr-1"></i> Pelanggan dalam Cakupan ({{ number_format($customerCount) }})</h2></div>
        <div class="px-5 py-3 text-sm text-gray-700 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-x-4 gap-y-1">
            @forelse($customers as $c)
            <div class="truncate">{{ $c['name'] }} <span class="text-xs text-gray-400">· {{ $c['area'] }}</span></div>
            @empty
            <p class="text-gray-400">Belum ada pelanggan pada cakupan ini.</p>
            @endforelse
        </div>
        @if($customerCount > count($customers))<p class="px-5 pb-3 text-xs text-gray-400">Menampilkan {{ count($customers) }} dari {{ $customerCount }} pelanggan.</p>@endif
    </div>
</div>
@endsection
