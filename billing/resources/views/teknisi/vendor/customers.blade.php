@extends('layouts.staff-portal', ['portal' => 'teknisi'])
@section('title', 'Pelanggan Vendor')
@section('header', 'Daftar Pelanggan Vendor')

@section('content')
<div class="space-y-4">
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-4 flex items-center justify-between flex-wrap gap-2">
        <div>
            <p class="font-semibold text-gray-800">{{ $vendor->name }}</p>
            <p class="text-xs text-gray-500">Pelanggan yang dikelola vendor Anda · bagi hasil {{ rtrim(rtrim(number_format((float) $vendor->profit_share_percent, 2, ',', '.'), '0'), ',') }}%</p>
        </div>
        <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-medium bg-blue-50 text-blue-700">{{ $customers->total() }} pelanggan</span>
    </div>

    <div class="bg-white rounded-xl border border-gray-200 shadow-sm">
        <form method="GET" class="p-4 border-b border-gray-200 flex gap-2 flex-wrap">
            <input type="text" name="q" value="{{ request('q') }}" placeholder="Cari nama / ID / WhatsApp…"
                   class="border border-gray-300 rounded-lg px-3 py-1.5 text-sm flex-1 min-w-[200px]">
            <button class="px-3 py-1.5 rounded-lg bg-gray-700 text-white text-sm hover:bg-gray-800"><i class="fas fa-search"></i></button>
            @if(request()->filled('q'))
                <a href="{{ route('teknisi.vendor.customers') }}" class="px-3 py-1.5 rounded-lg border border-gray-300 text-sm hover:bg-gray-100">Reset</a>
            @endif
        </form>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                    <tr>
                        <th class="text-left px-4 py-1.5">Pelanggan</th>
                        <th class="text-left px-4 py-1.5 hidden md:table-cell">Paket</th>
                        <th class="text-left px-4 py-1.5 hidden md:table-cell">Zona</th>
                        <th class="text-center px-4 py-1.5">Status</th>
                        <th class="text-right px-4 py-1.5 w-16">Detail</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($customers as $c)
                    @php $url = route('teknisi.vendor.customer.show', array_filter(['id' => $c->id, 'c' => $c->getConnectionName() === \App\Services\CompanyContext::CONNECTION_B ? 'b' : null])); @endphp
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-1.5">
                            <a href="{{ $url }}" class="font-medium text-gray-800 hover:text-blue-600">{{ $c->name }}</a>
                            <div class="text-[11px] text-gray-400 font-mono">{{ $c->customer_id }}</div>
                            <div class="md:hidden text-xs text-gray-500">{{ $c->package?->name ?? '-' }} · {{ $c->zone?->name ?? '-' }}</div>
                        </td>
                        <td class="px-4 py-1.5 text-xs text-gray-700 hidden md:table-cell">{{ $c->package?->name ?? '—' }}</td>
                        <td class="px-4 py-1.5 text-xs text-gray-700 hidden md:table-cell">{{ $c->zone?->name ?? '—' }}</td>
                        <td class="px-4 py-1.5 text-center">
                            <span class="inline-flex items-center px-2 py-0.5 text-xs rounded-full {{ $c->status === 'active' ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-500' }}">{{ ucfirst((string) $c->status) }}</span>
                        </td>
                        <td class="px-4 py-1.5 text-right">
                            <a href="{{ $url }}" class="p-1.5 rounded-lg text-gray-400 hover:text-blue-600 hover:bg-blue-50"><i class="fas fa-chevron-right"></i></a>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="5" class="text-center py-12 text-gray-400">
                        <i class="fas fa-users text-4xl mb-2 block"></i>{{ request()->filled('q') ? 'Tidak ada pelanggan yang cocok.' : 'Belum ada pelanggan pada vendor Anda.' }}
                    </td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($customers->hasPages())
        <div class="p-4 border-t border-gray-200">{{ $customers->links() }}</div>
        @endif
    </div>
</div>
@endsection
