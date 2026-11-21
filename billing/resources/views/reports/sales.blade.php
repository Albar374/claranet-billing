@extends('layouts.app')
@section('title', 'Laporan Sales')
@section('breadcrumb')
<span class="text-gray-400"><i class="fas fa-user-tie mr-1"></i> Laporan Sales</span>
@endsection

@section('content')
<div class="space-y-4">
    <div>
        <h1 class="text-xl font-bold text-gray-800">Laporan Sales</h1>
        <p class="text-sm text-gray-500">Rekap pelanggan per sales (berdasarkan tahun bergabung) — aktif & off.</p>
    </div>

    {{-- Ringkasan --}}
    <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
            <p class="text-xs text-gray-400">Jumlah Sales</p>
            <p class="text-2xl font-bold text-gray-800 mt-1">{{ number_format($stats['sales_count']) }}</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
            <p class="text-xs text-gray-400">Total Pelanggan {{ $year }}</p>
            <p class="text-2xl font-bold text-blue-600 mt-1">{{ number_format($stats['total']) }}</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
            <p class="text-xs text-gray-400">Aktif</p>
            <p class="text-2xl font-bold text-green-600 mt-1">{{ number_format($stats['aktif']) }}</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
            <p class="text-xs text-gray-400">Off <span class="text-[10px]">(nonaktif/off)</span></p>
            <p class="text-2xl font-bold text-red-500 mt-1">{{ number_format($stats['off']) }}</p>
        </div>
    </div>

    {{-- Filter --}}
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm px-4 py-3">
        <form method="GET" action="{{ route('reports.sales') }}" class="flex items-center gap-2 flex-wrap">
            <select name="year" onchange="this.form.submit()" class="px-3 py-1.5 border border-gray-300 rounded-lg text-sm bg-white">
                @foreach($years as $y)
                <option value="{{ $y }}" {{ (int)$year === $y ? 'selected' : '' }}>Tahun {{ $y }}</option>
                @endforeach
            </select>
            <input type="text" name="search" value="{{ $search }}" placeholder="Cari nama sales..." autocomplete="off"
                   class="flex-1 min-w-[180px] px-3 py-1.5 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            <button class="px-3 py-1.5 rounded-lg bg-blue-600 text-white text-sm">Cari</button>
            @if($search)
            <a href="{{ route('reports.sales', ['year' => $year]) }}" class="px-3 py-1.5 rounded-lg border border-gray-300 text-sm hover:bg-gray-50">Reset</a>
            @endif
        </form>
    </div>

    {{-- Tabel rekap --}}
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                    <tr>
                        <th class="text-left px-4 py-2.5 w-12">#</th>
                        <th class="text-left px-4 py-2.5">Nama Sales</th>
                        <th class="text-right px-4 py-2.5">Total</th>
                        <th class="text-right px-4 py-2.5">Aktif</th>
                        <th class="text-right px-4 py-2.5">Off</th>
                        <th class="text-right px-4 py-2.5 w-20">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($paged as $i => $r)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-2.5 text-gray-400">{{ $paged->firstItem() + $i }}</td>
                        <td class="px-4 py-2.5"><span class="font-medium text-gray-800"><i class="fas fa-user-tie text-gray-300 mr-1.5"></i>{{ $r['name'] }}</span></td>
                        <td class="px-4 py-2.5 text-right font-semibold text-gray-800">{{ number_format($r['total']) }}</td>
                        <td class="px-4 py-2.5 text-right"><span class="inline-flex px-2 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-700">{{ number_format($r['aktif']) }}</span></td>
                        <td class="px-4 py-2.5 text-right"><span class="inline-flex px-2 py-0.5 rounded-full text-xs font-medium bg-red-100 text-red-600">{{ number_format($r['off']) }}</span></td>
                        <td class="px-4 py-2.5 text-right">
                            <a href="{{ route('reports.sales.detail', ['name' => $r['name'], 'year' => $year]) }}"
                               class="inline-flex items-center gap-1 px-2.5 py-1 bg-blue-50 text-blue-600 text-xs rounded-lg hover:bg-blue-100">
                                <i class="fas fa-eye"></i> Detail
                            </a>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="6" class="text-center py-10 text-gray-400">
                        <i class="fas fa-user-tie text-3xl mb-2 block text-gray-300"></i>
                        {{ $search ? 'Tidak ada sales cocok pencarian.' : 'Belum ada data sales untuk tahun '.$year.'.' }}
                    </td></tr>
                    @endforelse
                </tbody>
                @if($paged->total())
                <tfoot class="bg-gray-50 font-semibold text-gray-700 text-sm">
                    <tr>
                        <td class="px-4 py-2.5" colspan="2">Total (semua sales)</td>
                        <td class="px-4 py-2.5 text-right">{{ number_format($stats['total']) }}</td>
                        <td class="px-4 py-2.5 text-right text-green-700">{{ number_format($stats['aktif']) }}</td>
                        <td class="px-4 py-2.5 text-right text-red-600">{{ number_format($stats['off']) }}</td>
                        <td></td>
                    </tr>
                </tfoot>
                @endif
            </table>
        </div>
        @if($paged->hasPages())
        <div class="px-4 py-3 border-t border-gray-100">{{ $paged->links() }}</div>
        @endif
    </div>
    <p class="text-xs text-gray-400"><i class="fas fa-circle-info mr-1"></i> <strong>Off</strong> = pelanggan yang statusnya bukan aktif (off sementara / nonaktif/dismantle).</p>
</div>
@endsection
