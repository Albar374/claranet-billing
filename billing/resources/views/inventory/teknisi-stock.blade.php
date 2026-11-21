@extends('layouts.app')
@section('title', 'Stok Teknisi')
@section('breadcrumb')
<span class="text-gray-600">Stok Teknisi</span>
@endsection

@section('content')
<div class="space-y-6">

    <div class="flex items-center justify-between flex-wrap gap-3">
        <h1 class="text-xl font-bold text-gray-800">Stok Teknisi</h1>
    </div>

    @if(session('success'))
    <div class="bg-green-50 border border-green-200 text-green-700 px-4 py-3 rounded-xl text-sm">{{ session('success') }}</div>
    @endif

    {{-- Filter --}}
    <form method="GET" class="flex flex-wrap gap-3">
        <input type="text" name="search" value="{{ request('search') }}" placeholder="Cari nama teknisi / barang / kode..."
               class="px-3 py-2 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 w-72">
        <select name="per_page" onchange="this.form.submit()" class="px-3 py-2 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            @foreach([10,25,50,100] as $pp)
            <option value="{{ $pp }}" @selected((int) request('per_page',15)===$pp)>{{ $pp }} / halaman</option>
            @endforeach
        </select>
        <button type="submit" class="px-4 py-2 bg-blue-600 text-white rounded-xl text-sm hover:bg-blue-700"><i class="fas fa-search mr-1"></i> Cari</button>
        @if(request('search') || request('per_page'))
        <a href="{{ route('inventory.teknisi-stock') }}" class="px-4 py-2 border border-gray-200 rounded-xl text-sm hover:bg-gray-50">Reset</a>
        @endif
    </form>

    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 text-gray-500 text-xs uppercase tracking-wide">
                <tr>
                    <th class="px-4 py-3 text-left">Teknisi</th>
                    <th class="px-4 py-3 text-left">Barang</th>
                    <th class="px-4 py-3 text-left">Kategori</th>
                    <th class="px-4 py-3 text-center">Qty Dipegang</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-50">
                @forelse($holdings as $h)
                <tr class="hover:bg-gray-50 transition-colors">
                    <td class="px-4 py-3">
                        <div class="font-medium text-gray-800">{{ $h->user?->name ?? '—' }}</div>
                        @if($h->user?->phone)<div class="text-[11px] text-gray-400">{{ $h->user->phone }}</div>@endif
                    </td>
                    <td class="px-4 py-3">
                        <div class="font-medium text-gray-800">{{ $h->item?->name ?? '—' }}</div>
                        <div class="text-[11px] text-gray-400 font-mono">{{ $h->item?->code }}</div>
                    </td>
                    <td class="px-4 py-3">
                        @if($h->item?->category)
                        <span class="inline-flex items-center gap-1 text-xs">
                            <span class="w-2 h-2 rounded-full" style="background:{{ $h->item->category->color ?? '#9ca3af' }}"></span>
                            {{ $h->item->category->name }}
                        </span>
                        @else <span class="text-gray-300">—</span> @endif
                    </td>
                    <td class="px-4 py-3 text-center font-semibold text-gray-800">{{ $h->qty }}</td>
                </tr>
                @empty
                <tr><td colspan="4" class="px-4 py-12 text-center text-gray-400">
                    <i class="fas fa-user-gear text-3xl text-gray-200 mb-2 block"></i>Belum ada stok yang dipegang teknisi.
                </td></tr>
                @endforelse
            </tbody>
        </table>
        @if($holdings->hasPages())
        <div class="px-4 py-3 border-t border-gray-100">{{ $holdings->links() }}</div>
        @endif
    </div>
</div>
@endsection
