@extends('layouts.app')
@section('title', 'Aset ' . $asset->code)
@section('breadcrumb')
<a href="{{ route('fixed-assets.index') }}" class="text-gray-400 hover:text-gray-600"><i class="fas fa-boxes-stacked mr-1"></i> Aset Tetap</a>
<span class="text-gray-300 mx-1">/</span><span class="text-gray-600">{{ $asset->code }}</span>
@endsection

@use('App\Support\Features\FixedAsset\FixedAsset')
@section('content')
@php
    $inp = 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500';
    $nowPeriod = now()->format('Y-m');
    $canJournalLink = Route::has('finance.accounting.journals.show');
@endphp
<div class="space-y-5">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">{{ $asset->code }} · {{ $asset->name }}</h1>
            <p class="text-gray-500 text-sm mt-1">{{ $asset->categoryLabel() }} · {{ $asset->locationLabel() }} · {{ $asset->statusLabel() }}</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('fixed-assets.schedule.export', $asset->id) }}" class="inline-flex items-center gap-2 px-4 py-2 bg-white border border-gray-200 text-gray-700 text-sm font-medium rounded-xl hover:bg-gray-50"><i class="fas fa-file-excel text-green-600"></i> Jadwal</a>
            @if($canManage)
            <a href="{{ route('fixed-assets.edit', $asset->id) }}" class="inline-flex items-center gap-2 px-4 py-2 bg-white border border-gray-200 text-gray-700 text-sm font-medium rounded-xl hover:bg-gray-50"><i class="fas fa-pen"></i> Ubah</a>
            @if(!$locked && !$asset->isDisposed())
            <form method="POST" action="{{ route('fixed-assets.destroy', $asset->id) }}" onsubmit="return confirm('Hapus aset {{ $asset->code }}?')">
                @csrf @method('DELETE')
                <button type="submit" class="inline-flex items-center gap-2 px-4 py-2 bg-white border border-red-200 text-red-600 text-sm font-medium rounded-xl hover:bg-red-50"><i class="fas fa-trash"></i> Hapus</button>
            </form>
            @endif
            @endif
        </div>
    </div>

    <div class="grid grid-cols-2 lg:grid-cols-5 gap-3">
        @foreach([
            ['Harga Perolehan', FixedAsset::rp($asset->cost), 'text-gray-800'],
            ['Nilai Residu', FixedAsset::rp($asset->residual_value), 'text-gray-800'],
            ['Akumulasi (hari ini)', FixedAsset::rp($position['accumulated']), 'text-orange-600'],
            ['Nilai Buku (hari ini)', FixedAsset::rp($position['book_value']), 'text-blue-600'],
            ['Penyusutan ' . now()->year, FixedAsset::rp($position['depreciation_ytd']), 'text-gray-800'],
        ] as [$label, $val, $cls])
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm px-4 py-3">
            <p class="text-xs text-gray-500">{{ $label }}</p>
            <p class="text-lg font-bold {{ $cls }}">{{ $val }}</p>
        </div>
        @endforeach
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
        <div class="space-y-5">
            <div class="bg-white rounded-xl shadow-sm border border-gray-100">
                <div class="px-5 py-3 border-b border-gray-100"><h2 class="font-semibold text-gray-800"><i class="fas fa-circle-info text-blue-500 mr-1"></i> Detail</h2></div>
                <dl class="divide-y divide-gray-100 text-sm">
                    @foreach([
                        ['Tanggal perolehan', $asset->acquisition_date?->format('d/m/Y')],
                        ['Umur ekonomis', $asset->useful_life_months . ' bulan'],
                        ['Metode', $asset->methodLabel()],
                        ['Lokasi', $asset->locationLabel()],
                        ['Nomor seri', $asset->serial_number ?: '-'],
                        ['Item inventaris', $inventory ?: '-'],
                        ['Catatan', $asset->notes ?: '-'],
                    ] as [$k, $v])
                    <div class="px-5 py-2 flex justify-between gap-3"><dt class="text-gray-500">{{ $k }}</dt><dd class="text-right text-gray-800 break-words">{{ $v }}</dd></div>
                    @endforeach
                </dl>
            </div>

            @if($asset->isDisposed())
            <div class="bg-white rounded-xl shadow-sm border border-gray-100">
                <div class="px-5 py-3 border-b border-gray-100"><h2 class="font-semibold text-gray-800"><i class="fas fa-right-from-bracket text-gray-500 mr-1"></i> Pelepasan</h2></div>
                <dl class="divide-y divide-gray-100 text-sm">
                    @foreach([
                        ['Jenis', $asset->disposalLabel()],
                        ['Tanggal', $asset->disposed_at?->format('d/m/Y')],
                        ['Harga jual', FixedAsset::rp($asset->disposal_price)],
                        ['Nilai buku saat dilepas', FixedAsset::rp($asset->disposal_book_value)],
                        [(float) $asset->disposal_gain >= 0 ? 'Laba pelepasan' : 'Rugi pelepasan', FixedAsset::rp(abs((float) $asset->disposal_gain))],
                        ['Catatan', $asset->disposal_note ?: '-'],
                    ] as [$k, $v])
                    <div class="px-5 py-2 flex justify-between gap-3"><dt class="text-gray-500">{{ $k }}</dt><dd class="text-right text-gray-800">{{ $v }}</dd></div>
                    @endforeach
                    @if($asset->disposal_journal_id)
                    <div class="px-5 py-2 flex justify-between gap-3"><dt class="text-gray-500">Jurnal</dt><dd>@if($canJournalLink)<a href="{{ route('finance.accounting.journals.show', $asset->disposal_journal_id) }}" class="text-blue-600 hover:underline">Lihat jurnal</a>@else #{{ $asset->disposal_journal_id }} @endif</dd></div>
                    @endif
                </dl>
            </div>
            @elseif($canManage)
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5" x-data="{ type: @js(old('disposal_type', 'sold')) }">
                <h2 class="font-semibold text-gray-800 mb-1"><i class="fas fa-right-from-bracket text-red-500 mr-1"></i> Pelepasan Aset</h2>
                <p class="text-xs text-gray-500 mb-3">Penyusutan dibukukan sampai bulan pelepasan, lalu laba/rugi = harga jual − nilai buku.</p>
                <form method="POST" action="{{ route('fixed-assets.dispose', $asset->id) }}" class="space-y-3" onsubmit="return confirm('Lepas aset {{ $asset->code }}? Tindakan ini tidak bisa dibatalkan.')">
                    @csrf
                    <div><label class="block text-xs text-gray-500">Jenis</label>
                        <select name="disposal_type" x-model="type" class="{{ $inp }} bg-white">
                            @foreach(FixedAsset::DISPOSAL_TYPES as $k => $v)<option value="{{ $k }}" @selected(old('disposal_type', 'sold') === $k)>{{ $v }}</option>@endforeach
                        </select></div>
                    <div><label class="block text-xs text-gray-500">Tanggal</label>
                        <input type="date" name="disposed_at" value="{{ old('disposed_at', now()->toDateString()) }}" max="{{ now()->toDateString() }}" required class="{{ $inp }}"></div>
                    <div x-show="type === 'sold'"><label class="block text-xs text-gray-500">Harga jual (Rp)</label>
                        <input type="number" name="disposal_price" value="{{ old('disposal_price', 0) }}" min="0" step="0.01" class="{{ $inp }}"></div>
                    <div><label class="block text-xs text-gray-500">Catatan</label>
                        <input type="text" name="disposal_note" value="{{ old('disposal_note') }}" maxlength="255" class="{{ $inp }}"></div>
                    <button type="submit" class="px-4 py-2 bg-red-600 text-white text-sm rounded-lg hover:bg-red-700"><i class="fas fa-check mr-1"></i> Lepas Aset</button>
                </form>
            </div>
            @endif
        </div>

        <div class="lg:col-span-2 bg-white rounded-xl shadow-sm border border-gray-100">
            <div class="px-5 py-3 border-b border-gray-100 flex items-center justify-between">
                <h2 class="font-semibold text-gray-800"><i class="fas fa-calendar-days text-blue-500 mr-1"></i> Jadwal Penyusutan</h2>
                <span class="text-xs text-gray-500">{{ count($schedule) }} bulan · {{ $posted->count() }} dibukukan</span>
            </div>
            <div class="overflow-x-auto max-h-[36rem] overflow-y-auto">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 text-xs uppercase text-gray-500 sticky top-0">
                        <tr><th class="px-4 py-2 text-left">Bulan</th><th class="px-4 py-2 text-right">Penyusutan</th><th class="px-4 py-2 text-right">Akumulasi</th><th class="px-4 py-2 text-right">Nilai Buku</th><th class="px-4 py-2 text-left">Status</th></tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse($schedule as $p => $s)
                        @php $d = $posted[$p] ?? null; @endphp
                        <tr class="{{ $p === $nowPeriod ? 'bg-blue-50' : '' }}">
                            <td class="px-4 py-1.5">{{ FixedAsset::periodLabel($p) }}</td>
                            <td class="px-4 py-1.5 text-right">{{ FixedAsset::rp($s['amount']) }}</td>
                            <td class="px-4 py-1.5 text-right">{{ FixedAsset::rp($s['accumulated']) }}</td>
                            <td class="px-4 py-1.5 text-right">{{ FixedAsset::rp($s['book_value']) }}</td>
                            <td class="px-4 py-1.5 text-xs">
                                @if($d)
                                <span class="text-green-700"><i class="fas fa-check mr-1"></i>Dibukukan</span>
                                @if($d->journal_id) · @if($canJournalLink)<a href="{{ route('finance.accounting.journals.show', $d->journal_id) }}" class="text-blue-600 hover:underline">jurnal</a>@else jurnal @endif
                                @elseif($d->journal_note) · <span class="text-gray-400">{{ $d->journal_note }}</span>@endif
                                @else
                                <span class="text-gray-400">Belum</span>
                                @endif
                            </td>
                        </tr>
                        @empty
                        <tr><td colspan="5" class="px-4 py-6 text-center text-gray-400">Tidak ada penyusutan (harga perolehan = nilai residu).</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection
