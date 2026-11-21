@extends('layouts.staff-portal', ['portal' => 'sales'])
@section('title', 'Pelanggan Saya')
@section('header', 'Pelanggan Saya')

@section('content')
<div class="space-y-4">

    {{-- Kartu ringkasan pelanggan sales --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4 flex items-center gap-3">
            <div class="w-10 h-10 rounded-xl bg-green-100 text-green-600 flex items-center justify-center shrink-0"><i class="fas fa-circle-check"></i></div>
            <div>
                <p class="text-xs text-gray-500">Pelanggan Aktif</p>
                <p class="text-xl font-bold text-green-600">{{ number_format($stats['active'] ?? 0) }}</p>
            </div>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4 flex items-center gap-3">
            <div class="w-10 h-10 rounded-xl bg-blue-100 text-blue-600 flex items-center justify-center shrink-0"><i class="fas fa-user-plus"></i></div>
            <div>
                <p class="text-xs text-gray-500">Terpasang Baru <span class="text-[10px] text-gray-400">(bln ini)</span></p>
                <p class="text-xl font-bold text-blue-600">{{ number_format($stats['new_installed'] ?? 0) }}</p>
            </div>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4 flex items-center gap-3">
            <div class="w-10 h-10 rounded-xl bg-amber-100 text-amber-600 flex items-center justify-center shrink-0"><i class="fas fa-ban"></i></div>
            <div>
                <p class="text-xs text-gray-500">Pelanggan Isolir</p>
                <p class="text-xl font-bold text-amber-600">{{ number_format($stats['isolir'] ?? 0) }}</p>
            </div>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4 flex items-center gap-3">
            <div class="w-10 h-10 rounded-xl bg-red-100 text-red-500 flex items-center justify-center shrink-0"><i class="fas fa-circle-xmark"></i></div>
            <div>
                <p class="text-xs text-gray-500">Pelanggan Off</p>
                <p class="text-xl font-bold text-red-500">{{ number_format($stats['off'] ?? 0) }}</p>
            </div>
        </div>
    </div>

    {{-- Filter --}}
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm px-4 py-3">
        <form method="GET" action="{{ route('salesportal.customers.index') }}"
              class="flex items-center gap-2 flex-wrap">
            <input type="hidden" name="per_page" value="{{ request('per_page', 15) }}">
            <input type="text" name="q" value="{{ request('q') }}"
                   placeholder="Cari nama, ID, WA, alamat..."
                   autocomplete="off"
                   class="flex-1 min-w-[180px] px-3 py-1.5 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            <select name="status"
                    class="shrink-0 px-3 py-1.5 border border-gray-300 rounded-lg text-sm bg-white focus:outline-none focus:ring-2 focus:ring-blue-500">
                <option value="">Semua Status</option>
                <option value="active"        {{ request('status') === 'active'        ? 'selected' : '' }}>Aktif</option>
                <option value="off_sementara" {{ request('status') === 'off_sementara' ? 'selected' : '' }}>Off Sementara</option>
                <option value="inactive"      {{ request('status') === 'inactive'      ? 'selected' : '' }}>Tidak Aktif</option>
            </select>
            <button type="submit"
                    class="shrink-0 inline-flex items-center gap-1.5 px-3 py-1.5 bg-gray-800 text-white text-sm font-medium rounded-lg hover:bg-gray-700 transition-colors">
                <i class="fas fa-search text-xs"></i> Filter
            </button>
            @if(request('q') || request('status'))
            <a href="{{ route('salesportal.customers.index') }}"
               class="shrink-0 inline-flex items-center gap-1.5 px-3 py-1.5 bg-gray-100 text-gray-600 text-sm font-medium rounded-lg hover:bg-gray-200 transition-colors">
                <i class="fas fa-times text-xs"></i> Reset
            </a>
            @endif
        </form>
    </div>

    {{-- Table --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <div class="flex items-center justify-between px-5 py-3 border-b border-gray-100 gap-3 flex-wrap">
            <p class="text-sm text-gray-500">
                @if($customers->total())
                Menampilkan <span class="font-semibold text-gray-800">{{ $customers->firstItem() }}–{{ $customers->lastItem() }}</span>
                dari <span class="font-semibold text-gray-800">{{ $customers->total() }}</span> pelanggan
                @else
                <span class="font-semibold text-gray-800">0</span> pelanggan ditemukan
                @endif
            </p>
            <div class="flex items-center gap-2">
                <span class="text-sm text-gray-500">Tampilkan:</span>
                <select onchange="changePerPage(this.value)"
                        class="px-3 py-1.5 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                    @foreach([10, 25, 50] as $n)
                    <option value="{{ $n }}" {{ request('per_page', 15) == $n ? 'selected' : '' }}>{{ $n }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full">
                <thead>
                    <tr class="border-b border-gray-200 bg-gray-50">
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase w-10 hidden sm:table-cell">No</th>
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">ID</th>
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Nama</th>
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase hidden md:table-cell">Paket</th>
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase hidden lg:table-cell">Alamat</th>
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Status</th>
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase hidden md:table-cell">Bergabung</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @forelse($customers as $i => $c)
                    <tr class="hover:bg-gray-50 transition-colors">
                        <td class="px-4 py-1.5 text-sm text-gray-400 hidden sm:table-cell">{{ $customers->firstItem() + $i }}</td>
                        <td class="px-4 py-1.5">
                            <span class="text-sm font-mono font-medium text-blue-600">{{ $c->customer_id }}</span>
                        </td>
                        <td class="px-4 py-1.5">
                            <div class="text-sm font-medium text-gray-800">{{ $c->name }}</div>
                            <div class="text-xs text-gray-400">{{ $c->whatsapp ?? '-' }}</div>
                        </td>
                        <td class="px-4 py-1.5 text-sm text-gray-600 hidden md:table-cell">
                            {{ $c->package?->name ?? '-' }}
                        </td>
                        <td class="px-4 py-1.5 text-sm text-gray-500 hidden lg:table-cell max-w-[200px] truncate">
                            {{ $c->address ?? '-' }}
                        </td>
                        <td class="px-4 py-1.5">
                            @php
                            [$bg, $text, $label] = match($c->status) {
                                'active'        => ['bg-green-100',  'text-green-700',  'Aktif'],
                                'off_sementara' => ['bg-purple-100', 'text-purple-700', 'Off Sementara'],
                                default         => ['bg-gray-100',   'text-gray-500',   'Tidak Aktif'],
                            };
                            @endphp
                            <span class="inline-flex items-center px-2 py-0.5 text-[11px] font-medium rounded-full {{ $bg }} {{ $text }}">
                                {{ $label }}
                            </span>
                            @if($c->service_status === 'isolir')
                            <span class="inline-flex items-center px-2 py-0.5 text-[11px] font-medium rounded-full bg-orange-100 text-orange-700 ml-1">
                                Isolir
                            </span>
                            @endif
                        </td>
                        <td class="px-4 py-1.5 text-sm text-gray-500 hidden md:table-cell">
                            {{ $c->join_date?->format('d M Y') ?? '-' }}
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="7" class="px-5 py-12 text-center">
                            <i class="fas fa-users text-gray-300 text-4xl mb-3 block"></i>
                            <p class="text-gray-500 text-sm">Belum ada pelanggan</p>
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($customers->hasPages())
        <div class="px-5 py-4 border-t border-gray-100">{{ $customers->links() }}</div>
        @endif
    </div>

</div>

@push('scripts')
<script>
function changePerPage(val) {
    const url = new URL(window.location);
    url.searchParams.set('per_page', val);
    url.searchParams.delete('page');
    window.location = url;
}
</script>
@endpush
@endsection
