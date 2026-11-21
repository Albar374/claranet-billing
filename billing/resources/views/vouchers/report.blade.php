@extends('layouts.app')
@section('title', 'Laporan Penjualan Voucher')
@section('breadcrumb')
<a href="{{ route('vouchers.index') }}" class="text-gray-400 hover:text-gray-600"><i class="fas fa-wifi mr-1"></i> Voucher Hotspot</a>
<span class="mx-1 text-gray-300">/</span>
<span class="text-gray-700">Laporan</span>
@endsection

@section('content')
@php
    $rp = fn ($n) => 'Rp ' . number_format((float) $n, 0, ',', '.');
    $t = $data['totals'];
    $mitraNames = $resellers->pluck('name', 'id');
    $maxDay = max(1, (float) collect($data['by_day'])->max('total'));
@endphp
<div class="space-y-4">
    <div>
        <h1 class="text-2xl font-bold text-gray-800">Laporan Penjualan Voucher</h1>
        <p class="text-gray-500 text-sm mt-1">Periode {{ $from->format('d/m/Y') }} – {{ $to->format('d/m/Y') }}</p>
    </div>
    @if(auth()->user()?->hasRole('Administrator') || auth()->user()?->isDeveloper() || auth()->user()?->can('vouchers.index'))
        @include('vouchers._tabs')
    @endif

    <form method="GET" class="flex items-center gap-2 flex-wrap text-sm">
        <input type="date" name="from" value="{{ $from->toDateString() }}" class="border border-gray-300 rounded-lg px-2 py-1.5">
        <input type="date" name="to" value="{{ $to->toDateString() }}" class="border border-gray-300 rounded-lg px-2 py-1.5">
        <select name="reseller_id" class="border border-gray-300 rounded-lg px-2 py-1.5">
            <option value="">Semua (ISP + mitra)</option>
            @foreach($resellers as $r)<option value="{{ $r->id }}" @selected($resellerId == $r->id)>{{ $r->name }}</option>@endforeach
        </select>
        <button class="px-3 py-1.5 rounded-lg bg-gray-700 text-white"><i class="fas fa-filter mr-1"></i> Tampilkan</button>
    </form>

    <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
        <div class="bg-white rounded-xl border border-gray-200 p-4"><p class="text-xs text-gray-400 mb-1">Voucher terjual</p><p class="text-xl font-bold text-gray-800">{{ number_format($t['qty']) }}</p><p class="text-xs text-gray-500">{{ $t['count'] }} transaksi</p></div>
        <div class="bg-white rounded-xl border border-gray-200 p-4"><p class="text-xs text-gray-400 mb-1">Total penjualan</p><p class="text-xl font-bold text-gray-800">{{ $rp($t['total']) }}</p></div>
        <div class="bg-white rounded-xl border border-emerald-200 p-4"><p class="text-xs text-emerald-600 mb-1">Diterima (lunas)</p><p class="text-xl font-bold text-emerald-700">{{ $rp($t['paid']) }}</p></div>
        <div class="bg-white rounded-xl border border-amber-200 p-4"><p class="text-xs text-amber-600 mb-1">Piutang mitra</p><p class="text-xl font-bold text-amber-700">{{ $rp($t['unpaid']) }}</p></div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm">
            <div class="px-4 py-3 border-b border-gray-200"><h2 class="text-sm font-semibold text-gray-700">Per Profil & Kanal</h2></div>
            <table class="w-full text-sm">
                <thead class="bg-gray-50 border-b border-gray-200"><tr>
                    <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Profil</th>
                    <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Kanal</th>
                    <th class="px-4 py-2 text-center text-xs font-semibold text-gray-500 uppercase">Qty</th>
                    <th class="px-4 py-2 text-right text-xs font-semibold text-gray-500 uppercase">Total</th>
                </tr></thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($data['by_profile'] as $row)
                    <tr>
                        <td class="px-4 py-2">{{ $profiles[$row->profile_id]->name ?? '—' }}</td>
                        <td class="px-4 py-2">{{ \App\Models\HotspotVoucherSale::CHANNELS[$row->channel] ?? $row->channel }}</td>
                        <td class="px-4 py-2 text-center">{{ number_format($row->qty) }}</td>
                        <td class="px-4 py-2 text-right">{{ $rp($row->total) }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="4" class="px-4 py-6 text-center text-gray-400">Tidak ada data.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="bg-white rounded-xl border border-gray-200 shadow-sm">
            <div class="px-4 py-3 border-b border-gray-200"><h2 class="text-sm font-semibold text-gray-700">Per Mitra</h2></div>
            <table class="w-full text-sm">
                <thead class="bg-gray-50 border-b border-gray-200"><tr>
                    <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Mitra</th>
                    <th class="px-4 py-2 text-center text-xs font-semibold text-gray-500 uppercase">Qty</th>
                    <th class="px-4 py-2 text-right text-xs font-semibold text-gray-500 uppercase">Total</th>
                    <th class="px-4 py-2 text-right text-xs font-semibold text-gray-500 uppercase">Lunas</th>
                </tr></thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($data['by_mitra'] as $row)
                    <tr>
                        <td class="px-4 py-2">{{ $mitraNames[$row->reseller_id] ?? '—' }}</td>
                        <td class="px-4 py-2 text-center">{{ number_format($row->qty) }}</td>
                        <td class="px-4 py-2 text-right">{{ $rp($row->total) }}</td>
                        <td class="px-4 py-2 text-right {{ $row->paid < $row->total ? 'text-amber-700' : 'text-emerald-700' }}">{{ $rp($row->paid) }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="4" class="px-4 py-6 text-center text-gray-400">Tidak ada pembelian mitra.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="bg-white rounded-xl border border-gray-200 shadow-sm">
        <div class="px-4 py-3 border-b border-gray-200 flex items-center justify-between flex-wrap gap-2">
            <h2 class="text-sm font-semibold text-gray-700">Penjualan Harian</h2>
            <div class="flex flex-wrap gap-1">
                @foreach(\App\Models\HotspotVoucher::STATUSES as $k => [$lbl, $cls])
                <span class="text-[11px] px-2 py-0.5 rounded-full {{ $cls }}">{{ $lbl }} {{ number_format($counts[$k] ?? 0) }}</span>
                @endforeach
            </div>
        </div>
        <div class="p-4 space-y-1.5">
            @forelse($data['by_day'] as $d)
            <div class="flex items-center gap-3 text-xs">
                <span class="w-20 text-gray-500">{{ \Carbon\Carbon::parse($d->d)->format('d/m/Y') }}</span>
                <div class="flex-1 bg-gray-100 rounded h-4 overflow-hidden"><div class="bg-blue-500 h-4" style="width: {{ round($d->total / $maxDay * 100, 1) }}%"></div></div>
                <span class="w-32 text-right text-gray-700">{{ $rp($d->total) }} <span class="text-gray-400">({{ $d->qty }})</span></span>
            </div>
            @empty
            <p class="text-center text-gray-400 text-sm py-4">Tidak ada penjualan pada periode ini.</p>
            @endforelse
        </div>
    </div>
</div>
@endsection
