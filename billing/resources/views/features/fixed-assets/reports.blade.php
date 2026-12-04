@extends('layouts.app')
@section('title', 'Laporan Aset Tetap')
@section('breadcrumb')
<a href="{{ route('fixed-assets.index') }}" class="text-gray-400 hover:text-gray-600"><i class="fas fa-boxes-stacked mr-1"></i> Aset Tetap</a>
<span class="text-gray-300 mx-1">/</span><span class="text-gray-600">Laporan</span>
@endsection

@use('App\Support\Features\FixedAsset\FixedAsset')
@section('content')
@php
    $inp = 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500';
    $btnXls = 'inline-flex items-center gap-2 px-4 py-2 bg-white border border-gray-200 text-gray-700 text-sm font-medium rounded-xl hover:bg-gray-50';
    $catFilter = array_filter(['category' => $filters['category'], 'location_type' => $filters['location_type'], 'status' => $filters['status']]);
@endphp
<div class="space-y-5">
    <div>
        <h1 class="text-2xl font-bold text-gray-800">Laporan Aset Tetap</h1>
        <p class="text-gray-500 text-sm mt-1">Penyusutan dihitung dari jadwal aset (mulai bulan perolehan; bulan dihitung setelah berakhir untuk nilai buku per tanggal).</p>
    </div>

    @include('features.fixed-assets._nav', ['current' => $tab])

    @if($tab === 'register')
    <form method="GET" class="bg-white rounded-xl shadow-sm border border-gray-100 p-4 flex flex-wrap items-end gap-3">
        <input type="hidden" name="tab" value="register">
        <div><label class="block text-xs text-gray-500">Per tanggal</label><input type="date" name="as_of" value="{{ $asOf->toDateString() }}" class="{{ $inp }}"></div>
        <div><label class="block text-xs text-gray-500">Kategori</label>
            <select name="category" class="{{ $inp }} bg-white"><option value="">Semua</option>
                @foreach(FixedAsset::CATEGORIES as $k => $v)<option value="{{ $k }}" @selected($filters['category'] === $k)>{{ $v }}</option>@endforeach
            </select></div>
        <div><label class="block text-xs text-gray-500">Lokasi</label>
            <select name="location_type" class="{{ $inp }} bg-white"><option value="">Semua</option>
                @foreach(FixedAsset::LOCATION_TYPES as $k => $v)<option value="{{ $k }}" @selected($filters['location_type'] === $k)>{{ $v }}</option>@endforeach
                <option value="none" @selected($filters['location_type'] === 'none')>Tanpa lokasi</option>
            </select></div>
        <button type="submit" class="px-4 py-2 bg-gray-800 text-white text-sm rounded-lg hover:bg-gray-700"><i class="fas fa-filter mr-1"></i> Tampilkan</button>
        <a href="{{ route('fixed-assets.export', $catFilter + ['as_of' => $asOf->toDateString()]) }}" class="{{ $btnXls }}"><i class="fas fa-file-excel text-green-600"></i> Excel</a>
    </form>

    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                <tr><th class="px-4 py-2 text-left">Aset</th><th class="px-4 py-2 text-left">Kategori</th><th class="px-4 py-2 text-left">Lokasi</th><th class="px-4 py-2 text-left">Perolehan</th>
                    <th class="px-4 py-2 text-right">Harga</th><th class="px-4 py-2 text-right">Akumulasi</th><th class="px-4 py-2 text-right">Nilai Buku</th><th class="px-4 py-2 text-right">Penyusutan {{ $asOf->year }}</th></tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse($register['rows'] as $r)
                @php $a = $r['asset']; @endphp
                <tr class="{{ $r['disposed'] ? 'text-gray-400' : '' }}">
                    <td class="px-4 py-2"><a href="{{ route('fixed-assets.show', $a->id) }}" class="text-blue-600 hover:underline">{{ $a->code }}</a> <span class="text-xs">{{ $a->name }}</span>@if($r['disposed'])<span class="text-xs"> · {{ $a->statusLabel() }}</span>@endif</td>
                    <td class="px-4 py-2">{{ $a->categoryLabel() }}</td>
                    <td class="px-4 py-2">{{ $a->locationLabel() }}</td>
                    <td class="px-4 py-2 whitespace-nowrap">{{ $a->acquisition_date?->format('d/m/Y') }}</td>
                    <td class="px-4 py-2 text-right whitespace-nowrap">{{ FixedAsset::rp($a->cost) }}</td>
                    <td class="px-4 py-2 text-right whitespace-nowrap">{{ FixedAsset::rp($r['accumulated']) }}</td>
                    <td class="px-4 py-2 text-right whitespace-nowrap font-medium">{{ FixedAsset::rp($r['book_value']) }}</td>
                    <td class="px-4 py-2 text-right whitespace-nowrap">{{ FixedAsset::rp($r['depreciation_ytd']) }}</td>
                </tr>
                @empty
                <tr><td colspan="8" class="px-4 py-8 text-center text-gray-400">Tidak ada aset per tanggal ini.</td></tr>
                @endforelse
            </tbody>
            @if($register['rows'])
            <tfoot class="bg-gray-50 font-semibold">
                <tr><td colspan="4" class="px-4 py-2">Total ({{ number_format($register['totals']['count'], 0, ',', '.') }} aset; aset dilepas tidak dihitung di harga &amp; nilai buku)</td>
                    <td class="px-4 py-2 text-right whitespace-nowrap">{{ FixedAsset::rp($register['totals']['cost']) }}</td>
                    <td class="px-4 py-2 text-right whitespace-nowrap">{{ FixedAsset::rp($register['totals']['accumulated']) }}</td>
                    <td class="px-4 py-2 text-right whitespace-nowrap">{{ FixedAsset::rp($register['totals']['book_value']) }}</td>
                    <td class="px-4 py-2 text-right whitespace-nowrap">{{ FixedAsset::rp($register['totals']['depreciation_ytd']) }}</td></tr>
            </tfoot>
            @endif
        </table>
    </div>
    @endif

    @if($tab === 'monthly')
    <form method="GET" class="bg-white rounded-xl shadow-sm border border-gray-100 p-4 flex flex-wrap items-end gap-3">
        <input type="hidden" name="tab" value="monthly">
        <div><label class="block text-xs text-gray-500">Tahun</label><input type="number" name="year" value="{{ $year }}" min="1990" max="2200" class="{{ $inp }} w-28"></div>
        <div><label class="block text-xs text-gray-500">Lokasi</label>
            <select name="location_type" class="{{ $inp }} bg-white"><option value="">Semua</option>
                @foreach(FixedAsset::LOCATION_TYPES as $k => $v)<option value="{{ $k }}" @selected($filters['location_type'] === $k)>{{ $v }}</option>@endforeach
            </select></div>
        <button type="submit" class="px-4 py-2 bg-gray-800 text-white text-sm rounded-lg hover:bg-gray-700"><i class="fas fa-filter mr-1"></i> Tampilkan</button>
        <a href="{{ route('fixed-assets.reports.depreciation.export', array_filter(['year' => $year, 'location_type' => $filters['location_type']])) }}" class="{{ $btnXls }}"><i class="fas fa-file-excel text-green-600"></i> Excel</a>
    </form>

    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                <tr><th class="px-3 py-2 text-left">Kategori</th>
                    @foreach($monthly['months'] as $p)<th class="px-3 py-2 text-right whitespace-nowrap">{{ \Carbon\Carbon::createFromFormat('Y-m-d', $p . '-01')->locale('id')->isoFormat('MMM') }}</th>@endforeach
                    <th class="px-3 py-2 text-right">Total</th></tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse($monthly['rows'] as $r)
                <tr><td class="px-3 py-2 whitespace-nowrap">{{ $r['label'] }}</td>
                    @foreach($r['months'] as $v)<td class="px-3 py-2 text-right whitespace-nowrap">{{ $v ? number_format($v, 0, ',', '.') : '-' }}</td>@endforeach
                    <td class="px-3 py-2 text-right whitespace-nowrap font-medium">{{ number_format($r['total'], 0, ',', '.') }}</td></tr>
                @empty
                <tr><td colspan="14" class="px-4 py-8 text-center text-gray-400">Tidak ada penyusutan di tahun {{ $year }}.</td></tr>
                @endforelse
            </tbody>
            @if($monthly['rows'])
            <tfoot class="bg-gray-50 font-semibold">
                <tr><td class="px-3 py-2">Total</td>
                    @foreach($monthly['totals'] as $v)<td class="px-3 py-2 text-right whitespace-nowrap">{{ number_format($v, 0, ',', '.') }}</td>@endforeach
                    <td class="px-3 py-2 text-right whitespace-nowrap">{{ number_format($monthly['total'], 0, ',', '.') }}</td></tr>
            </tfoot>
            @endif
        </table>
    </div>
    @endif

    @if($tab === 'location')
    <form method="GET" class="bg-white rounded-xl shadow-sm border border-gray-100 p-4 flex flex-wrap items-end gap-3">
        <input type="hidden" name="tab" value="location">
        <div><label class="block text-xs text-gray-500">Periode</label>
            <select name="period" class="{{ $inp }} bg-white">
                @foreach($periods as $k => $v)<option value="{{ $k }}" @selected($period === $k)>{{ $v }}</option>@endforeach
                @unless(isset($periods[$period]))<option value="{{ $period }}" selected>{{ FixedAsset::periodLabel($period) }}</option>@endunless
            </select></div>
        <div><label class="block text-xs text-gray-500">Jenis lokasi</label>
            <select name="location_type" class="{{ $inp }} bg-white"><option value="">Semua</option>
                @foreach(FixedAsset::LOCATION_TYPES as $k => $v)<option value="{{ $k }}" @selected($locType === $k)>{{ $v }}</option>@endforeach
                <option value="none" @selected($locType === 'none')>Tanpa lokasi</option>
            </select></div>
        <button type="submit" class="px-4 py-2 bg-gray-800 text-white text-sm rounded-lg hover:bg-gray-700"><i class="fas fa-filter mr-1"></i> Tampilkan</button>
        <a href="{{ route('fixed-assets.reports.location.export', array_filter(['period' => $period, 'location_type' => $locType])) }}" class="{{ $btnXls }}"><i class="fas fa-file-excel text-green-600"></i> Excel</a>
    </form>

    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                <tr><th class="px-4 py-2 text-left">Lokasi</th><th class="px-4 py-2 text-right">Aset</th><th class="px-4 py-2 text-right">Harga Perolehan</th>
                    <th class="px-4 py-2 text-right">Penyusutan {{ FixedAsset::periodLabel($period) }}</th><th class="px-4 py-2 text-right">Akumulasi</th><th class="px-4 py-2 text-right">Nilai Buku</th></tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse($location['rows'] as $r)
                <tr>
                    <td class="px-4 py-2">
                        @if($r['type'] === 'pop' && $r['id'] && Route::has('profit.show'))
                        <a href="{{ route('profit.show', ['dimension' => 'pop', 'entity' => $r['id'], 'period' => $period]) }}" class="text-blue-600 hover:underline">{{ $r['name'] }}</a>
                        @elseif($r['type'] === 'zone' && $r['id'] && Route::has('profit.show'))
                        <a href="{{ route('profit.show', ['dimension' => 'zone', 'entity' => $r['id'], 'period' => $period]) }}" class="text-blue-600 hover:underline">{{ $r['name'] }}</a>
                        @else
                        {{ $r['name'] }}
                        @endif
                    </td>
                    <td class="px-4 py-2 text-right"><a href="{{ route('fixed-assets.index', array_filter(['location_type' => $r['type'] ?? 'none', 'location_id' => $r['id']])) }}" class="text-blue-600 hover:underline">{{ number_format($r['count'], 0, ',', '.') }}</a></td>
                    <td class="px-4 py-2 text-right whitespace-nowrap">{{ FixedAsset::rp($r['cost']) }}</td>
                    <td class="px-4 py-2 text-right whitespace-nowrap font-medium">{{ FixedAsset::rp($r['depreciation']) }}</td>
                    <td class="px-4 py-2 text-right whitespace-nowrap">{{ FixedAsset::rp($r['accumulated']) }}</td>
                    <td class="px-4 py-2 text-right whitespace-nowrap">{{ FixedAsset::rp($r['book_value']) }}</td>
                </tr>
                @empty
                <tr><td colspan="6" class="px-4 py-8 text-center text-gray-400">Tidak ada aset di periode ini.</td></tr>
                @endforelse
            </tbody>
            @if($location['rows'])
            <tfoot class="bg-gray-50 font-semibold">
                <tr><td class="px-4 py-2">Total</td><td class="px-4 py-2 text-right">{{ number_format($location['totals']['count'], 0, ',', '.') }}</td>
                    <td class="px-4 py-2 text-right whitespace-nowrap">{{ FixedAsset::rp($location['totals']['cost']) }}</td>
                    <td class="px-4 py-2 text-right whitespace-nowrap">{{ FixedAsset::rp($location['totals']['depreciation']) }}</td>
                    <td class="px-4 py-2 text-right whitespace-nowrap">{{ FixedAsset::rp($location['totals']['accumulated']) }}</td>
                    <td class="px-4 py-2 text-right whitespace-nowrap">{{ FixedAsset::rp($location['totals']['book_value']) }}</td></tr>
            </tfoot>
            @endif
        </table>
    </div>
    @endif
</div>
@endsection
