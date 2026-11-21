@extends('layouts.app')
@section('title', 'Pelanggan Pending')
@section('breadcrumb')
<span class="text-gray-400"><i class="fas fa-user-clock mr-1"></i> Pelanggan Pending</span>
@endsection

@section('content')
<div class="space-y-4">

    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-xl font-bold text-gray-800">Pelanggan Pending</h1>
            <p class="text-gray-500 text-xs mt-1">Calon pelanggan yang ditangguhkan / on hold untuk follow-up nanti.</p>
        </div>
        <a href="{{ route('prospects.index') }}"
           class="inline-flex items-center gap-2 px-4 py-2 bg-gray-100 text-gray-700 text-sm font-medium rounded-xl hover:bg-gray-200 transition-colors">
            <i class="fas fa-arrow-left"></i> Calon Pelanggan
        </a>
    </div>

    @if(session('success'))
    <div class="bg-green-50 border border-green-200 text-green-700 px-4 py-3 rounded-xl text-sm">{{ session('success') }}</div>
    @endif
    @if(session('error'))
    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-sm">{{ session('error') }}</div>
    @endif

    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">

        {{-- Toolbar --}}
        <div class="px-4 py-3 border-b border-gray-100 flex flex-wrap items-center gap-3">
            <form method="GET" action="{{ route('prospects.pending') }}" class="flex items-center gap-2 flex-1 min-w-0">
                <div class="relative flex-1 max-w-xs">
                    <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-xs"></i>
                    <input type="text" name="search" value="{{ request('search') }}" placeholder="Cari nama / WhatsApp / email..."
                           class="w-full pl-8 pr-3 py-1.5 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <select name="per_page" onchange="this.form.submit()"
                        class="border border-gray-200 rounded-lg text-sm px-2 py-1.5 focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                    @foreach([10,25,50,100] as $n)
                    <option value="{{ $n }}" {{ request('per_page',10)==$n ? 'selected' : '' }}>{{ $n }} / hal</option>
                    @endforeach
                </select>
                @if(request('search'))
                <a href="{{ route('prospects.pending') }}" class="text-xs text-gray-500 hover:text-gray-700 whitespace-nowrap">
                    <i class="fas fa-times mr-1"></i>Reset
                </a>
                @endif
            </form>
        </div>

        {{-- Table --}}
        <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 border-b border-gray-200">
                <tr>
                    <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Nama</th>
                    <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Kontak</th>
                    <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Alamat</th>
                    <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Zona</th>
                    <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Paket</th>
                    <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Sales</th>
                    <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Catatan</th>
                    <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Terdaftar</th>
                    <th class="px-4 py-1.5 text-center text-xs font-semibold text-gray-500 uppercase">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200">
                @forelse($prospects as $p)
                <tr class="hover:bg-gray-50 transition-colors">
                    <td class="px-4 py-1.5">
                        <div class="font-medium text-gray-800">{{ $p->name }}</div>
                        @if($p->id_card)
                        <div class="text-xs text-gray-400">KTP: {{ $p->id_card }}</div>
                        @endif
                    </td>
                    <td class="px-4 py-1.5">
                        @if($p->whatsapp)
                        <div class="text-gray-700 text-xs"><i class="fab fa-whatsapp text-green-500 mr-1"></i>{{ $p->whatsapp }}</div>
                        @endif
                        @if($p->email)
                        <div class="text-gray-400 text-xs mt-0.5"><i class="fas fa-envelope mr-1"></i>{{ $p->email }}</div>
                        @endif
                    </td>
                    <td class="px-4 py-1.5 text-gray-500 text-xs max-w-[180px]">
                        {{ Str::limit($p->address ?? '—', 50) }}
                    </td>
                    <td class="px-4 py-1.5 text-gray-600 text-xs">{{ $p->zone->name ?? '—' }}</td>
                    <td class="px-4 py-1.5">
                        @if($p->package)
                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-blue-50 text-blue-700">
                            {{ $p->package->name }}
                        </span>
                        @else
                        <span class="text-gray-400 text-xs">—</span>
                        @endif
                    </td>
                    <td class="px-4 py-1.5 text-gray-600 text-xs">{{ $p->sales_display ?? '—' }}</td>
                    <td class="px-4 py-1.5 text-xs text-gray-500 max-w-[160px]">
                        @if($p->notes)
                        <span title="{{ $p->notes }}" class="cursor-help block truncate max-w-[150px]">
                            {{ $p->notes }}
                        </span>
                        @else
                        <span class="text-gray-300">—</span>
                        @endif
                    </td>
                    <td class="px-4 py-1.5 text-gray-400 text-xs">{{ $p->created_at->format('d M Y') }}</td>
                    <td class="px-4 py-1.5">
                        <div class="flex items-center justify-center gap-1.5">
                            <form method="POST" action="{{ route('prospects.unset-pending', $p) }}">
                                @csrf
                                <button type="submit"
                                        onclick="return confirm('Kembalikan {{ addslashes($p->name) }} ke daftar Calon Pelanggan?')"
                                        class="px-2.5 py-1 bg-green-600 text-white text-xs font-medium rounded-lg hover:bg-green-700 transition-colors"
                                        title="Kembalikan ke Calon Pelanggan">
                                    <i class="fas fa-undo mr-1"></i> Kembalikan
                                </button>
                            </form>
                            <a href="{{ route('prospects.show', $p) }}"
                               class="px-2.5 py-1 bg-blue-50 text-blue-600 text-xs rounded-lg hover:bg-blue-100 transition-colors"
                               title="Lihat Detail">
                                <i class="fas fa-eye"></i>
                            </a>
                            <a href="{{ route('prospects.edit', $p) }}"
                               class="px-2.5 py-1 bg-gray-50 text-gray-600 text-xs rounded-lg hover:bg-gray-100"
                               title="Edit">
                                <i class="fas fa-edit"></i>
                            </a>
                            <form method="POST" action="{{ route('prospects.destroy', $p) }}">
                                @csrf @method('DELETE')
                                <button type="submit"
                                        onclick="return confirm('Hapus calon pelanggan {{ addslashes($p->name) }}?')"
                                        class="px-2.5 py-1 bg-red-50 text-red-600 text-xs rounded-lg hover:bg-red-100"
                                        title="Hapus">
                                    <i class="fas fa-trash"></i>
                                </button>
                            </form>
                        </div>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="9" class="px-4 py-12 text-center text-gray-400">
                        <i class="fas fa-user-clock text-4xl mb-3 block"></i>
                        {{ request('search') ? 'Tidak ada hasil pencarian.' : 'Belum ada pelanggan pending.' }}
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
        </div>

        {{-- Pagination + info --}}
        <div class="px-4 py-3 border-t border-gray-100 flex items-center justify-between flex-wrap gap-2">
            <p class="text-xs text-gray-400">
                Menampilkan {{ $prospects->firstItem() ?? 0 }}–{{ $prospects->lastItem() ?? 0 }} dari {{ $prospects->total() }} data
            </p>
            @if($prospects->hasPages())
            <div>{{ $prospects->links() }}</div>
            @endif
        </div>
    </div>
</div>
@endsection
