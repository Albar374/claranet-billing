@extends('layouts.app')
@section('title', 'Sales')
@section('breadcrumb')
<span class="text-gray-400"><i class="fas fa-user-tie mr-1"></i> Sales</span>
@endsection

@section('content')
<div class="space-y-4">
    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-xl font-bold text-gray-800">Sales</h1>
            <p class="text-sm text-gray-500">Daftar tenaga penjual (sales). Tambah manual atau ambil dari data yang sudah ada.</p>
        </div>
        @if($importable > 0)
        <form method="POST" action="{{ route('sales.import') }}"
              onsubmit="return confirm('Ambil {{ $importable }} nama sales dari data yang sudah ada (user sales, lead, pelanggan) ke daftar ini?')">
            @csrf
            <button type="submit" class="inline-flex items-center gap-1.5 px-4 py-2 bg-emerald-600 text-white text-sm font-medium rounded-xl hover:bg-emerald-700">
                <i class="fas fa-cloud-arrow-down"></i> Ambil Nama Sales yang Ada ({{ $importable }})
            </button>
        </form>
        @endif
    </div>

    @if(session('success'))
    <div class="bg-green-50 border border-green-200 text-green-700 text-sm px-4 py-3 rounded-xl flex items-center gap-2">
        <i class="fas fa-circle-check"></i> {{ session('success') }}
    </div>
    @endif
    @if(session('error'))
    <div class="bg-red-50 border border-red-200 text-red-700 text-sm px-4 py-3 rounded-xl flex items-center gap-2">
        <i class="fas fa-circle-exclamation"></i> {{ session('error') }}
    </div>
    @endif
    @if($errors->any())
    <div class="bg-red-50 border border-red-200 text-red-700 text-sm px-4 py-3 rounded-xl">
        <i class="fas fa-circle-exclamation mr-1"></i> {{ $errors->first() }}
    </div>
    @endif

    {{-- Tambah Sales --}}
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm px-4 py-3">
        <form method="POST" action="{{ route('sales.store') }}" class="flex items-end gap-2 flex-wrap">
            @csrf
            <div class="flex-1 min-w-[180px]">
                <label class="block text-xs font-medium text-gray-500 mb-1">Nama Sales <span class="text-red-500">*</span></label>
                <input type="text" name="name" value="{{ old('name') }}" required placeholder="Nama sales" autocomplete="off"
                       class="w-full px-3 py-1.5 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>
            <div class="w-44">
                <label class="block text-xs font-medium text-gray-500 mb-1">No. HP (opsional)</label>
                <input type="text" name="phone" value="{{ old('phone') }}" placeholder="08xxx" autocomplete="off"
                       class="w-full px-3 py-1.5 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>
            <button type="submit" class="shrink-0 inline-flex items-center gap-1.5 px-4 py-1.5 bg-blue-600 text-white text-sm font-medium rounded-lg hover:bg-blue-700">
                <i class="fas fa-plus text-xs"></i> Tambah Sales
            </button>
        </form>
    </div>

    {{-- Cari --}}
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm px-4 py-3">
        <form method="GET" action="{{ route('sales.index') }}" class="flex items-center gap-2 flex-wrap">
            <input type="text" name="q" value="{{ $search }}" placeholder="Cari nama / no. HP..." autocomplete="off"
                   class="flex-1 min-w-[180px] px-3 py-1.5 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            <button type="submit" class="shrink-0 inline-flex items-center gap-1.5 px-3 py-1.5 bg-gray-800 text-white text-sm font-medium rounded-lg hover:bg-gray-700">
                <i class="fas fa-search text-xs"></i> Cari
            </button>
            @if($search)
            <a href="{{ route('sales.index') }}" class="shrink-0 inline-flex items-center gap-1.5 px-3 py-1.5 bg-gray-100 text-gray-600 text-sm font-medium rounded-lg hover:bg-gray-200">
                <i class="fas fa-times text-xs"></i> Reset
            </a>
            @endif
        </form>
    </div>

    {{-- Tabel --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <div class="px-5 py-3 border-b border-gray-100">
            <p class="text-sm text-gray-500">
                @if($sales->total())
                Menampilkan <span class="font-semibold text-gray-800">{{ $sales->firstItem() }}–{{ $sales->lastItem() }}</span>
                dari <span class="font-semibold text-gray-800">{{ $sales->total() }}</span> sales
                @else <span class="font-semibold text-gray-800">0</span> sales @endif
            </p>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead>
                    <tr class="border-b border-gray-200 bg-gray-50">
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase w-10">#</th>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Nama</th>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">No. HP</th>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase hidden md:table-cell">Akun User</th>
                        <th class="px-4 py-2 text-right text-xs font-semibold text-gray-500 uppercase">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($sales as $i => $s)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-2 text-sm text-gray-400">{{ $sales->firstItem() + $i }}</td>
                        <td class="px-4 py-2">
                            <span class="text-sm font-medium text-gray-800"><i class="fas fa-user-tie text-gray-300 mr-1.5"></i>{{ $s->name }}</span>
                        </td>
                        <td class="px-4 py-2 text-sm text-gray-600">{{ $s->phone ?: '—' }}</td>
                        <td class="px-4 py-2 hidden md:table-cell">
                            @if($s->user)
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-medium bg-blue-50 text-blue-700">
                                <i class="fas fa-id-badge mr-1"></i>{{ $s->user->name }}
                            </span>
                            @else
                            <span class="text-xs text-gray-300">—</span>
                            @endif
                        </td>
                        <td class="px-4 py-2 text-right">
                            <form method="POST" action="{{ route('sales.destroy', $s) }}" class="inline"
                                  onsubmit="return confirm('Hapus sales {{ addslashes($s->name) }}?')">
                                @csrf @method('DELETE')
                                <button type="submit" class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-medium text-red-600 hover:bg-red-50 rounded-lg">
                                    <i class="fas fa-trash"></i> Hapus
                                </button>
                            </form>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="5" class="px-5 py-12 text-center">
                            <div class="text-gray-400">
                                <i class="fas fa-user-tie text-3xl mb-2"></i>
                                <p class="text-sm">Belum ada data sales.</p>
                                <p class="text-xs mt-1">Tambahkan manual di atas, atau klik <span class="font-medium">"Ambil Nama Sales yang Ada"</span> bila tersedia.</p>
                            </div>
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($sales->hasPages())<div class="px-5 py-4 border-t border-gray-100">{{ $sales->links() }}</div>@endif
    </div>
</div>
@endsection
