@extends('layouts.app')
@section('title', 'Laporan Pelanggan Baru')
@section('breadcrumb')
<a href="{{ route('reports.index') }}" class="text-gray-400 hover:text-gray-600">Laporan</a>
<span class="mx-2 text-gray-300">/</span>
<span class="text-gray-600">Pelanggan Baru</span>
@endsection

@section('content')
@php
    $periodLabel = \Carbon\Carbon::create($year, $month, 1)->locale('id')->isoFormat('MMMM YYYY');
@endphp
<div class="space-y-5">

    {{-- Header --}}
    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Laporan Pelanggan Baru</h1>
            <p class="text-gray-500 text-sm mt-1">Pelanggan yang aktif (tanggal aktif) pada {{ $periodLabel }} — gabungan Perusahaan A &amp; B</p>
        </div>
        <a href="{{ route('reports.new-customers') }}" class="inline-flex items-center gap-2 px-4 py-2.5 bg-white text-gray-700 text-sm font-medium rounded-xl border border-gray-200 hover:bg-gray-50">
            <i class="fas fa-user-plus"></i> Invoice Pelanggan Baru
        </a>
    </div>

    {{-- Filter --}}
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5">
        <form method="GET" class="flex flex-wrap gap-3 items-end">
            <div>
                <label class="block text-xs font-medium text-gray-500 mb-1">Bulan</label>
                <select name="month" class="px-3 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                    @foreach(range(1, 12) as $m)
                    <option value="{{ $m }}" @selected($month == $m)>{{ \Carbon\Carbon::create(null, $m)->locale('id')->isoFormat('MMMM') }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-500 mb-1">Tahun</label>
                <select name="year" class="px-3 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                    @for($y = now()->year; $y >= now()->year - 4; $y--)
                    <option value="{{ $y }}" @selected($year == $y)>{{ $y }}</option>
                    @endfor
                </select>
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-500 mb-1">Jenis</label>
                <select name="scope" class="px-3 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                    <option value="isp" @selected($scope === 'isp')>Pelanggan ISP</option>
                    <option value="reseller" @selected($scope === 'reseller')>Pelanggan Reseller</option>
                    <option value="all" @selected($scope === 'all')>Semua</option>
                </select>
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-500 mb-1">Perusahaan</label>
                <select name="company" class="px-3 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                    <option value="all" @selected($company === 'all')>A &amp; B</option>
                    <option value="a" @selected($company === 'a')>Perusahaan A</option>
                    <option value="b" @selected($company === 'b')>Perusahaan B</option>
                </select>
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-500 mb-1">Kategori</label>
                <select name="kind" class="px-3 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                    <option value="all" @selected($kind === 'all')>Semua</option>
                    <option value="free" @selected($kind === 'free')>Pelanggan Free</option>
                    <option value="paid" @selected($kind === 'paid')>Pelanggan Berlangganan</option>
                    <option value="active" @selected($kind === 'active')>Aktif</option>
                    <option value="off" @selected($kind === 'off')>Off</option>
                </select>
            </div>
            <div class="flex-1 min-w-[200px]">
                <label class="block text-xs font-medium text-gray-500 mb-1">Cari</label>
                <input type="text" name="search" value="{{ $search }}" placeholder="Nama / ID / alamat..."
                       class="w-full px-3 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>
            <input type="hidden" name="per_page" value="{{ request('per_page', 25) }}">
            <button type="submit" class="px-4 py-2.5 bg-gray-800 text-white text-sm font-medium rounded-xl hover:bg-gray-700 transition-colors">
                <i class="fas fa-search mr-1"></i> Tampilkan
            </button>
            @php $exportQuery = request()->only(['month', 'year', 'scope', 'company', 'search', 'kind']) + compact('month', 'year', 'scope', 'company', 'kind'); @endphp
            <a href="{{ route('reports.new-activations.export-excel', $exportQuery) }}"
               class="px-4 py-2.5 bg-green-600 text-white text-sm font-medium rounded-xl hover:bg-green-700 transition-colors">
                <i class="fas fa-file-excel mr-1"></i> Export Excel
            </a>
            <a href="{{ route('reports.new-activations.export-pdf', $exportQuery) }}"
               class="px-4 py-2.5 bg-red-600 text-white text-sm font-medium rounded-xl hover:bg-red-700 transition-colors">
                <i class="fas fa-file-pdf mr-1"></i> Export PDF
            </a>
        </form>
    </div>

    {{-- Ringkasan --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4 flex items-center gap-3">
            <div class="w-10 h-10 bg-blue-100 rounded-xl flex items-center justify-center shrink-0"><i class="fas fa-user-check text-blue-600"></i></div>
            <div>
                <p class="text-xs text-gray-500">Pelanggan Baru</p>
                <p class="text-xl font-bold text-gray-800">{{ number_format($stats['total']) }}
                    <span class="text-xs font-medium text-gray-400">A {{ number_format($stats['a']) }} · B {{ number_format($stats['b']) }}</span>
                </p>
            </div>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4 flex items-center gap-3">
            <div class="w-10 h-10 bg-green-100 rounded-xl flex items-center justify-center shrink-0"><i class="fas fa-circle-check text-green-600"></i></div>
            <div>
                <p class="text-xs text-gray-500">Masih Aktif</p>
                <p class="text-xl font-bold text-green-600">{{ number_format($stats['active']) }}</p>
            </div>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4 flex items-center gap-3"
             title="Pelanggan dengan harga paket Rp 0 / tanpa paket">
            <div class="w-10 h-10 bg-pink-100 rounded-xl flex items-center justify-center shrink-0"><i class="fas fa-gift text-pink-600"></i></div>
            <div>
                <p class="text-xs text-gray-500">Pelanggan Free</p>
                <p class="text-xl font-bold text-pink-600">{{ number_format($stats['free']) }}</p>
            </div>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4 flex items-center gap-3"
             title="Pelanggan dengan harga paket lebih dari Rp 0">
            <div class="w-10 h-10 bg-indigo-100 rounded-xl flex items-center justify-center shrink-0"><i class="fas fa-file-invoice-dollar text-indigo-600"></i></div>
            <div>
                <p class="text-xs text-gray-500">Pelanggan Berlangganan</p>
                <p class="text-xl font-bold text-indigo-600">{{ number_format($stats['paid']) }}</p>
            </div>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4 flex items-center gap-3">
            <div class="w-10 h-10 bg-purple-100 rounded-xl flex items-center justify-center shrink-0"><i class="fas fa-coins text-purple-600"></i></div>
            <div>
                <p class="text-xs text-gray-500">Total Nominal Bulanan</p>
                <p class="text-xl font-bold text-purple-700">Rp {{ number_format($stats['nominal'], 0, ',', '.') }}</p>
            </div>
        </div>
    </div>

    {{-- Tabel --}}
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-[11px] uppercase text-gray-500 whitespace-nowrap">
                    <tr>
                        <th class="text-left px-3 py-2">#</th>
                        <th class="text-left px-3 py-2">Prsh</th>
                        <th class="text-left px-3 py-2">Nama</th>
                        <th class="text-left px-3 py-2">ID</th>
                        <th class="text-left px-3 py-2">Alamat</th>
                        <th class="text-left px-3 py-2">Teknisi</th>
                        <th class="text-left px-3 py-2" title="Pertama kali ONU terbaca dari OLT">Redaman Awal</th>
                        <th class="text-left px-3 py-2" title="Diinput teknisi di tiket pemasangan">Redaman Teknisi</th>
                        <th class="text-left px-3 py-2" title="Hasil sinkron ONU harian (03:00)">Redaman Terakhir</th>
                        <th class="text-left px-3 py-2">Paket</th>
                        <th class="text-right px-3 py-2">Nominal Bulanan</th>
                        <th class="text-left px-3 py-2">Tanggal Aktif</th>
                        <th class="text-left px-3 py-2">Sales</th>
                        <th class="text-center px-3 py-2">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                    @forelse($rows as $i => $r)
                    @php
                        $rxCls = fn ($v) => $v >= -24 ? 'bg-green-100 text-green-700'
                               : ($v >= -26 ? 'bg-amber-100 text-amber-700'
                               : ($v >= -28 ? 'bg-orange-100 text-orange-700' : 'bg-red-100 text-red-700'));
                        $isB   = $r['company'] === \App\Services\CompanyContext::COMPANY_B;
                        // Pelanggan B dibuka dengan konteks perusahaan B (?c=b).
                        $link  = route($r['reseller'] ? 'customers_reseller.show' : 'customers.show', $isB ? ['customer' => $r['id'], 'c' => 'b'] : $r['id']);
                    @endphp
                    <tr class="hover:bg-gray-50 align-top">
                        <td class="px-3 py-2 text-gray-400">{{ $rows->firstItem() + $i }}</td>
                        <td class="px-3 py-2">{!! \App\Services\CompanyMerge::companyBadge($r['company']) !!}</td>
                        <td class="px-3 py-2">
                            <a href="{{ $link }}" class="font-medium text-gray-800 hover:text-blue-600">{{ $r['name'] }}</a>
                            @if($r['status'] !== 'active')
                                <span class="ml-1 inline-block px-1.5 py-0.5 rounded text-[10px] bg-gray-100 text-gray-500">{{ $r['status'] }}</span>
                            @endif
                        </td>
                        <td class="px-3 py-2 font-mono text-xs text-gray-600 whitespace-nowrap">{{ $r['customer_id'] }}</td>
                        <td class="px-3 py-2 text-xs text-gray-600 min-w-[180px]">{{ $r['address'] ?: '—' }}</td>
                        <td class="px-3 py-2 text-xs text-gray-700">{{ $r['technicians'] ? implode(', ', $r['technicians']) : '—' }}</td>
                        @foreach(['rx_initial', 'rx_tech', 'rx_last'] as $rxKey)
                        <td class="px-3 py-2 whitespace-nowrap">
                            @if($r[$rxKey] === null)
                                <span class="text-xs text-gray-400">—</span>
                            @else
                                <span class="inline-block px-2 py-0.5 rounded text-xs font-mono {{ $rxCls($r[$rxKey]) }}"
                                      @if($rxKey === 'rx_last' && $r['rx_last_at']) title="Sinkron {{ $r['rx_last_at']->locale('id')->isoFormat('D MMM YYYY, HH:mm') }}" @endif>{{ number_format($r[$rxKey], 2) }}</span>
                            @endif
                        </td>
                        @endforeach
                        <td class="px-3 py-2 text-xs text-gray-700 whitespace-nowrap">{{ $r['package'] ?? '—' }}</td>
                        <td class="px-3 py-2 text-right whitespace-nowrap font-medium">Rp {{ number_format($r['monthly'], 0, ',', '.') }}</td>
                        <td class="px-3 py-2 text-xs text-gray-600 whitespace-nowrap">{{ $r['join_date']?->locale('id')->isoFormat('D MMM YYYY') ?? '—' }}</td>
                        <td class="px-3 py-2 text-xs text-gray-700">{{ $r['sales'] ?: '—' }}</td>
                        <td class="px-3 py-2 text-center whitespace-nowrap">
                            <a href="{{ $link }}" target="_blank" rel="noopener"
                               title="Buka detail {{ $r['name'] }} di tab baru"
                               class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-medium rounded-lg bg-blue-50 text-blue-700 border border-blue-100 hover:bg-blue-100">
                                <i class="fas fa-eye text-[10px]"></i> Detail
                            </a>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="14" class="text-center py-10 text-gray-400">Tidak ada pelanggan yang aktif pada {{ $periodLabel }}.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($rows->hasPages())
        <div class="px-4 py-3 border-t border-gray-100">{{ $rows->links() }}</div>
        @endif
    </div>

    <p class="text-[11px] text-gray-400">
        Nominal bulanan = harga paket + addon (+ PPN bila pelanggan kena pajak), tanpa diskon & biaya admin.
        Redaman (dBm): <b>Awal</b> = pertama kali ONU terbaca dari OLT · <b>Teknisi</b> = input teknisi di tiket pemasangan ·
        <b>Terakhir</b> = sinkron ONU harian (03:00). Teknisi dari tiket pemasangan pelanggan.
    </p>
</div>
@endsection
