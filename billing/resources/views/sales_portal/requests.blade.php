@extends('layouts.staff-portal', ['portal' => 'sales'])
@section('title', 'Riwayat Request Pemasangan')
@section('header', 'Riwayat Request Pemasangan')

@section('content')
<div class="space-y-4">

    {{-- Filter --}}
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm px-4 py-3">
        <form method="GET" action="{{ route('salesportal.requests.index') }}"
              class="flex items-center gap-2 flex-wrap">
            <input type="hidden" name="per_page" value="{{ request('per_page', 15) }}">
            <input type="text" name="q" value="{{ request('q') }}"
                   placeholder="Cari nama, WA, alamat..."
                   autocomplete="off"
                   class="flex-1 min-w-[180px] px-3 py-1.5 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            <select name="status"
                    class="shrink-0 px-3 py-1.5 border border-gray-300 rounded-lg text-sm bg-white focus:outline-none focus:ring-2 focus:ring-blue-500">
                <option value="">Semua Status</option>
                <option value="pending"   {{ request('status') === 'pending'   ? 'selected' : '' }}>Pending</option>
                <option value="approved"  {{ request('status') === 'approved'  ? 'selected' : '' }}>Disetujui</option>
                <option value="activated" {{ request('status') === 'activated' ? 'selected' : '' }}>Terpasang</option>
                <option value="rejected"  {{ request('status') === 'rejected'  ? 'selected' : '' }}>Ditolak</option>
            </select>
            <button type="submit"
                    class="shrink-0 inline-flex items-center gap-1.5 px-3 py-1.5 bg-gray-800 text-white text-sm font-medium rounded-lg hover:bg-gray-700 transition-colors">
                <i class="fas fa-search text-xs"></i> Filter
            </button>
            @if(request('q') || request('status'))
            <a href="{{ route('salesportal.requests.index') }}"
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
                @if($requests->total())
                Menampilkan <span class="font-semibold text-gray-800">{{ $requests->firstItem() }}–{{ $requests->lastItem() }}</span>
                dari <span class="font-semibold text-gray-800">{{ $requests->total() }}</span> request
                @else
                <span class="font-semibold text-gray-800">0</span> request ditemukan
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
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Nama / Kontak</th>
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase hidden md:table-cell">Paket</th>
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase hidden lg:table-cell">Alamat</th>
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Status</th>
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase hidden md:table-cell">Tgl Request</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @forelse($requests as $i => $req)
                    <tr class="hover:bg-gray-50 transition-colors">
                        <td class="px-4 py-1.5 text-sm text-gray-400 hidden sm:table-cell">{{ $requests->firstItem() + $i }}</td>
                        <td class="px-4 py-1.5">
                            <div class="text-sm font-medium text-gray-800">{{ $req->name }}</div>
                            <div class="text-xs text-gray-400">{{ $req->whatsapp ?? '-' }}</div>
                        </td>
                        <td class="px-4 py-1.5 text-sm text-gray-600 hidden md:table-cell">
                            {{ $req->package?->name ?? '-' }}
                        </td>
                        <td class="px-4 py-1.5 text-sm text-gray-500 hidden lg:table-cell max-w-[200px] truncate">
                            {{ $req->address ?? '-' }}
                        </td>
                        <td class="px-4 py-1.5">
                            @php
                            [$bg, $txt] = match($req->status) {
                                'pending','on_hold' => ['bg-amber-100', 'text-amber-700'],
                                'approved'          => ['bg-blue-100',  'text-blue-700'],
                                'activated'         => ['bg-green-100', 'text-green-700'],
                                'rejected'          => ['bg-red-100',   'text-red-600'],
                                default             => ['bg-gray-100',  'text-gray-500'],
                            };
                            $statusLabel = match($req->status) {
                                'pending','on_hold' => 'Pending',
                                'approved'          => 'Disetujui',
                                'activated'         => 'Terpasang',
                                'rejected'          => 'Ditolak',
                                default             => ucfirst($req->status),
                            };
                            @endphp
                            <span class="inline-flex items-center px-2 py-0.5 text-[11px] font-medium rounded-full {{ $bg }} {{ $txt }}">
                                {{ $statusLabel }}
                            </span>
                        </td>
                        <td class="px-4 py-1.5 text-sm text-gray-500 hidden md:table-cell">
                            {{ $req->created_at->format('d M Y') }}
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="6" class="px-5 py-12 text-center">
                            <i class="fas fa-inbox text-gray-300 text-4xl mb-3 block"></i>
                            <p class="text-gray-500 text-sm">Belum ada riwayat request</p>
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($requests->hasPages())
        <div class="px-5 py-4 border-t border-gray-100">{{ $requests->links() }}</div>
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
