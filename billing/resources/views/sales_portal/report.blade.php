@extends('layouts.staff-portal', ['portal' => 'sales'])
@section('title', 'Laporan Pemasangan')
@section('header', 'Laporan Pelanggan Terpasang')

@section('content')
<div class="space-y-4">

    {{-- Ringkasan per bulan --}}
    <div class="grid grid-cols-3 md:grid-cols-6 gap-3">
        @foreach($monthly as $m)
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-3 text-center">
            <div class="text-[10px] text-gray-400 mb-1">{{ $m['label'] }}</div>
            <div class="text-xl font-bold text-blue-600">{{ $m['count'] }}</div>
        </div>
        @endforeach
    </div>

    {{-- Filter --}}
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm px-4 py-3">
        <form method="GET" action="{{ route('salesportal.report') }}"
              class="flex items-center gap-2 flex-wrap">
            <input type="text" name="q" value="{{ request('q') }}"
                   placeholder="Cari nama, WA, alamat..."
                   autocomplete="off"
                   class="flex-1 min-w-[180px] px-3 py-1.5 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            @php
                $monthOptions = [];
                for ($i = 0; $i < 12; $i++) {
                    $d = now()->subMonths($i);
                    $monthOptions[$d->format('Y-m')] = $d->translatedFormat('F Y');
                }
            @endphp
            <select name="month"
                    class="shrink-0 px-3 py-1.5 border border-gray-300 rounded-lg text-sm bg-white focus:outline-none focus:ring-2 focus:ring-blue-500">
                <option value="">Semua Bulan</option>
                @foreach($monthOptions as $val => $lbl)
                <option value="{{ $val }}" {{ request('month') === $val ? 'selected' : '' }}>{{ $lbl }}</option>
                @endforeach
            </select>
            <button type="submit"
                    class="shrink-0 inline-flex items-center gap-1.5 px-3 py-1.5 bg-gray-800 text-white text-sm font-medium rounded-lg hover:bg-gray-700 transition-colors">
                <i class="fas fa-search text-xs"></i> Filter
            </button>
            @if(request('q') || request('month'))
            <a href="{{ route('salesportal.report') }}"
               class="shrink-0 inline-flex items-center gap-1.5 px-3 py-1.5 bg-gray-100 text-gray-600 text-sm font-medium rounded-lg hover:bg-gray-200 transition-colors">
                <i class="fas fa-times text-xs"></i> Reset
            </a>
            @endif
        </form>
    </div>

    {{-- Table --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <div class="px-5 py-3 border-b border-gray-100">
            <p class="text-sm text-gray-500">
                @if($prospects->total())
                Menampilkan <span class="font-semibold text-gray-800">{{ $prospects->firstItem() }}–{{ $prospects->lastItem() }}</span>
                dari <span class="font-semibold text-gray-800">{{ $prospects->total() }}</span> pelanggan terpasang
                @else
                <span class="font-semibold text-gray-800">0</span> pelanggan terpasang
                @endif
            </p>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full">
                <thead>
                    <tr class="border-b border-gray-200 bg-gray-50">
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase w-10 hidden sm:table-cell">No</th>
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Nama</th>
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase hidden md:table-cell">Paket</th>
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase hidden lg:table-cell">Alamat</th>
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Tgl Pasang</th>
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @forelse($prospects as $i => $p)
                    <tr class="hover:bg-gray-50 transition-colors">
                        <td class="px-4 py-1.5 text-sm text-gray-400 hidden sm:table-cell">{{ $prospects->firstItem() + $i }}</td>
                        <td class="px-4 py-1.5">
                            <div class="text-sm font-medium text-gray-800">{{ $p->name }}</div>
                            <div class="text-xs text-gray-400">{{ $p->whatsapp ?? '-' }}</div>
                        </td>
                        <td class="px-4 py-1.5 text-sm text-gray-600 hidden md:table-cell">
                            {{ $p->package?->name ?? '-' }}
                        </td>
                        <td class="px-4 py-1.5 text-sm text-gray-500 hidden lg:table-cell max-w-[200px] truncate">
                            {{ $p->address ?? '-' }}
                        </td>
                        <td class="px-4 py-1.5 text-sm text-gray-500">
                            {{ $p->approved_at?->format('d M Y') ?? '-' }}
                        </td>
                        <td class="px-4 py-1.5">
                            <span class="inline-flex items-center px-2 py-0.5 text-[11px] font-medium rounded-full bg-green-100 text-green-700">
                                Terpasang
                            </span>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="6" class="px-5 py-12 text-center">
                            <i class="fas fa-chart-bar text-gray-300 text-4xl mb-3 block"></i>
                            <p class="text-gray-500 text-sm">Belum ada data laporan</p>
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($prospects->hasPages())
        <div class="px-5 py-4 border-t border-gray-100">{{ $prospects->links() }}</div>
        @endif
    </div>

</div>
@endsection
