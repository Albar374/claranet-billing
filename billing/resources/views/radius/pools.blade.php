@extends('layouts.app')
@section('title', 'RADIUS — IP Pool')
@section('breadcrumb')
<span class="text-gray-600">RADIUS</span>
<span class="mx-2 text-gray-300">/</span>
<span class="text-gray-600">IP Pool</span>
@endsection

@section('content')
<div class="space-y-5">

    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">IP Pool RADIUS</h1>
            <p class="text-gray-500 text-sm mt-1">Rentang IP (radippool) yang dibagikan ke user lewat atribut Framed-Pool.</p>
        </div>
        <button onclick="openPool()" class="inline-flex items-center gap-2 px-4 py-2.5 bg-blue-600 text-white text-sm font-semibold rounded-xl hover:bg-blue-700">
            <i class="fas fa-plus"></i> Tambah Pool
        </button>
    </div>

    @include('radius._nav')

    {{-- Toolbar: search + filter pemakaian + per halaman --}}
    <form method="GET" class="bg-white rounded-xl shadow-sm border border-gray-100 p-3 flex flex-wrap items-center gap-2">
        <div class="relative flex-1 min-w-[180px] max-w-xs">
            <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-xs"></i>
            <input type="text" name="search" value="{{ $search }}" placeholder="Cari nama pool…"
                   class="w-full pl-8 pr-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
        </div>
        <select name="usage" onchange="this.form.submit()" class="border border-gray-200 rounded-lg text-sm px-2 py-2 bg-white focus:outline-none focus:ring-2 focus:ring-blue-500">
            <option value="">Semua Pemakaian</option>
            <option value="used" @selected($usage === 'used')>Ada Terpakai</option>
            <option value="free" @selected($usage === 'free')>Kosong (belum terpakai)</option>
        </select>
        <select name="per_page" onchange="this.form.submit()" class="border border-gray-200 rounded-lg text-sm px-2 py-2 bg-white focus:outline-none focus:ring-2 focus:ring-blue-500">
            @foreach([10,25,50,100] as $n)<option value="{{ $n }}" {{ $perPage==$n ? 'selected' : '' }}>{{ $n }} / hal</option>@endforeach
        </select>
        <button class="px-3 py-2 bg-blue-600 text-white rounded-lg text-sm hover:bg-blue-700"><i class="fas fa-search"></i></button>
        @if($search !== '' || $usage !== '')
        <a href="{{ route('radius.pools.index') }}" class="text-xs text-gray-500 hover:text-gray-700">Reset</a>
        @endif
    </form>

    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
        <div id="rad-bulk-bar" class="hidden items-center gap-2 px-4 py-2.5 border-b border-gray-100 bg-red-50">
            <span class="text-xs text-gray-600"><span id="rad-bulk-count">0</span> dipilih</span>
            <button type="button" id="rad-bulk-delete-btn" class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-lg bg-red-600 text-white hover:bg-red-700">
                <i class="fas fa-trash"></i> Hapus Terpilih
            </button>
        </div>
        <form id="rad-bulk-form" method="POST" action="{{ route('radius.pools.bulk-delete') }}">
            @csrf
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 text-gray-500 text-xs uppercase">
                        <tr>
                            <th class="px-4 py-3 w-10"><input type="checkbox" id="rad-check-all" class="w-4 h-4 rounded border-gray-300 text-blue-600"></th>
                            <th class="text-left px-4 py-3 font-semibold">Nama Pool</th>
                            <th class="text-left px-4 py-3 font-semibold">Rentang</th>
                            <th class="text-left px-4 py-3 font-semibold">Total IP</th>
                            <th class="text-left px-4 py-3 font-semibold">Terpakai</th>
                            <th class="text-right px-4 py-3 font-semibold">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse($pools ?? [] as $p)
                        <tr class="hover:bg-gray-50">
                            <td class="px-4 py-3"><input type="checkbox" name="pool_names[]" value="{{ $p->pool_name }}" class="rad-check w-4 h-4 rounded border-gray-300 text-blue-600"></td>
                            <td class="px-4 py-3 font-semibold text-gray-800">{{ $p->pool_name }}</td>
                            <td class="px-4 py-3 font-mono text-gray-500">{{ $p->ip_min }} – {{ $p->ip_max }}</td>
                            <td class="px-4 py-3">{{ $p->total }}</td>
                            <td class="px-4 py-3">
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full bg-blue-50 text-blue-600 text-xs">{{ (int) $p->terpakai }} / {{ $p->total }}</span>
                            </td>
                            <td class="px-4 py-3 text-right whitespace-nowrap">
                                <button type="button" class="text-red-500 hover:text-red-700 px-2" onclick="delPool('{{ addslashes($p->pool_name) }}')"><i class="fas fa-trash"></i></button>
                            </td>
                        </tr>
                        @empty
                        <tr><td colspan="6" class="px-4 py-10 text-center text-gray-400">{{ $error ? 'Data tidak tersedia.' : (($search !== '' || $usage !== '') ? 'Tidak ada hasil.' : 'Belum ada pool.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </form>
        @if(!$error && $pools && $pools->hasPages())
        <div class="px-4 py-3 border-t border-gray-100">{{ $pools->withQueryString()->links() }}</div>
        @endif
    </div>
</div>

@include('radius._bulk-scripts')

{{-- Modal --}}
<div id="pool-modal" class="fixed inset-0 bg-black/40 z-50 hidden items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-xl w-full max-w-md">
        <form method="POST" action="{{ route('radius.pools.save') }}">
            @csrf
            <div class="px-6 py-4 border-b border-gray-100 flex items-center justify-between">
                <h3 class="font-bold text-gray-800">Tambah / Perluas Pool</h3>
                <button type="button" onclick="closePool()" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
            </div>
            <div class="p-6 space-y-4">
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1.5">Nama Pool <span class="text-red-500">*</span></label>
                    <input type="text" name="pool_name" required placeholder="mis. pool-pppoe"
                           class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                    <p class="text-xs text-gray-400 mt-1">Nama pool baru, atau nama pool lama untuk menambah IP.</p>
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">IP Awal <span class="text-red-500">*</span></label>
                        <input type="text" name="ip_start" required placeholder="10.10.10.2"
                               class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">IP Akhir <span class="text-red-500">*</span></label>
                        <input type="text" name="ip_end" required placeholder="10.10.10.254"
                               class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                </div>
                <p class="text-xs text-gray-400">IP yang sudah ada di pool ini akan dilewati (tidak dobel). Maks 5000 IP sekali tambah.</p>
            </div>
            <div class="px-6 py-4 border-t border-gray-100 flex justify-end gap-3">
                <button type="button" onclick="closePool()" class="px-5 py-2.5 bg-white text-gray-700 text-sm font-medium rounded-xl border border-gray-200 hover:bg-gray-50">Batal</button>
                <button type="submit" class="px-6 py-2.5 bg-blue-600 text-white text-sm font-semibold rounded-xl hover:bg-blue-700"><i class="fas fa-save mr-1"></i> Simpan</button>
            </div>
        </form>
    </div>
</div>

<form id="pool-del-form" method="POST" action="{{ route('radius.pools.delete') }}" class="hidden">
    @csrf @method('DELETE')
    <input type="hidden" name="pool_name" id="pool_del_name">
</form>

@push('scripts')
<script>
const poolModal = document.getElementById('pool-modal');
function openPool() { poolModal.classList.remove('hidden'); poolModal.classList.add('flex'); }
function closePool() { poolModal.classList.add('hidden'); poolModal.classList.remove('flex'); }
function delPool(name) {
    confirmDialog('Hapus SELURUH IP pada pool "' + name + '"?', function () {
        document.getElementById('pool_del_name').value = name;
        document.getElementById('pool-del-form').submit();
    }, 'Ya, Hapus');
}
</script>
@endpush
@endsection
