@extends('layouts.staff-portal', ['portal' => 'gudang'])
@section('title', 'Kategori Barang')
@section('header', 'Kategori Barang')

@section('content')
<div class="bg-white rounded-xl border border-gray-200 shadow-sm">
    <div class="px-5 py-3 flex items-center justify-between">
        <div>
            <h2 class="font-semibold">Daftar Kategori</h2>
            <p class="text-xs text-gray-500 mt-0.5">Kelompokkan barang untuk memudahkan pencarian dan laporan.</p>
        </div>
        <button type="button" onclick="openForm()" class="px-3 py-1.5 rounded-lg bg-blue-600 text-white text-sm hover:bg-blue-700">
            <i class="fas fa-plus"></i> Tambah Kategori
        </button>
    </div>

    <form method="GET" class="p-4 flex gap-2 flex-wrap">
        <input type="text" name="q" value="{{ request('q') }}" placeholder="Cari nama / deskripsi…"
               class="border border-gray-300 rounded-lg px-3 py-1.5 text-sm flex-1 min-w-[200px]">
        <select name="status" class="border border-gray-300 rounded-lg px-3 py-1.5 text-sm">
            <option value="">— Semua Status —</option>
            <option value="active"   @selected(request('status')==='active')>Aktif</option>
            <option value="inactive" @selected(request('status')==='inactive')>Nonaktif</option>
        </select>
        <button class="px-3 py-1.5 rounded-lg bg-gray-700 text-white text-sm"><i class="fas fa-filter"></i></button>
        @if (request()->hasAny(['q','status']))
            <a href="{{ route('gudang.categories') }}" class="px-3 py-1.5 rounded-lg border border-gray-300 text-sm hover:bg-gray-100">Reset</a>
        @endif
    </form>

    <div class="overflow-x-auto">
        <table class="w-full text-xs whitespace-nowrap">
            <thead class="bg-gray-50 text-[10px] uppercase text-gray-500">
                <tr>
                    <th class="text-left px-3 py-1">Nama</th>
                    <th class="text-left px-3 py-1">Deskripsi</th>
                    <th class="text-right px-3 py-1 w-32">Jumlah Barang</th>
                    <th class="text-center px-3 py-1 w-24">Status</th>
                    <th class="text-right px-3 py-1 w-40">Aksi</th>
                </tr>
            </thead>
            <tbody class="">
                @forelse ($categories as $c)
                    <tr class="hover:bg-gray-50">
                        <td class="px-3 py-1">
                            <span class="font-semibold">{{ $c->name }}</span>
                        </td>
                        <td class="px-3 py-1 text-xs text-gray-500">{{ $c->description ?: '-' }}</td>
                        <td class="px-3 py-1 text-right font-semibold">{{ $c->items_count }}</td>
                        <td class="px-3 py-1 text-center">
                            @if ($c->is_active)
                                <span class="inline-block px-2 py-0.5 text-xs rounded bg-emerald-100 text-emerald-700">Aktif</span>
                            @else
                                <span class="inline-block px-2 py-0.5 text-xs rounded bg-gray-100 text-gray-500">Nonaktif</span>
                            @endif
                        </td>
                        <td class="px-3 py-1 text-right whitespace-nowrap space-x-1">
                            <button type="button"
                                    data-id="{{ $c->id }}"
                                    data-name="{{ $c->name }}"
                                    data-description="{{ $c->description }}"
                                    data-active="{{ $c->is_active ? 1 : 0 }}"
                                    onclick="openForm(this)"
                                    class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-medium rounded-lg bg-blue-50 text-blue-700 border border-blue-200 hover:bg-blue-100">
                                <i class="fas fa-pen"></i> Edit
                            </button>
                            <form method="POST" action="{{ route('gudang.categories.destroy', $c->id) }}" class="inline"
                                  onsubmit="return confirm('Hapus kategori {{ $c->name }}?');">
                                @csrf @method('DELETE')
                                <button class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-medium rounded-lg bg-red-50 text-red-700 border border-red-200 hover:bg-red-100">
                                    <i class="fas fa-trash"></i> Hapus
                                </button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-center py-8 text-gray-400">Belum ada kategori. Klik "Tambah Kategori" untuk membuat.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="px-3 py-3 border-t border-gray-100 flex flex-col md:flex-row items-start md:items-center justify-between gap-2">
        <div class="text-xs text-gray-500">
            Menampilkan <b>{{ $categories->firstItem() ?? 0 }}</b>–<b>{{ $categories->lastItem() ?? 0 }}</b> dari <b>{{ $categories->total() }}</b>
            · Halaman {{ $categories->currentPage() }} / {{ max(1, $categories->lastPage()) }}
        </div>
        <div>{{ $categories->onEachSide(1)->links() }}</div>
    </div>
</div>

<!-- Modal Form -->
<div id="catModal" class="fixed inset-0 z-50 hidden bg-black/50 flex items-center justify-center p-4">
    <div class="bg-white rounded-xl w-full max-w-md">
        <form id="catForm" method="POST" action="{{ route('gudang.categories.store') }}">
            @csrf
            <input type="hidden" name="_method" id="catMethod" value="POST">
            <div class="px-5 py-3 flex items-center justify-between">
                <h3 class="font-semibold" id="catTitle">Tambah Kategori</h3>
                <button type="button" onclick="closeForm()" class="text-gray-400 hover:text-gray-700"><i class="fas fa-times"></i></button>
            </div>
            <div class="p-5 space-y-3">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Nama <span class="text-red-500">*</span></label>
                    <input type="text" name="name" id="catName" required class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Deskripsi</label>
                    <textarea name="description" id="catDesc" rows="2" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm"></textarea>
                </div>
                <label class="inline-flex items-center gap-2 text-sm">
                    <input type="hidden" name="is_active" value="0">
                    <input type="checkbox" name="is_active" id="catActive" value="1" checked>
                    <span>Aktif</span>
                </label>
            </div>
            <div class="px-5 py-3 border-t border-gray-200 flex justify-end gap-2">
                <button type="button" onclick="closeForm()" class="px-3 py-2 rounded-lg border border-gray-300 text-sm hover:bg-gray-50">Batal</button>
                <button type="submit" class="px-3 py-2 rounded-lg bg-blue-600 text-white text-sm hover:bg-blue-700">Simpan</button>
            </div>
        </form>
    </div>
</div>

<script>
    const catModal  = document.getElementById('catModal');
    const catForm   = document.getElementById('catForm');
    const catMethod = document.getElementById('catMethod');
    const catTitle  = document.getElementById('catTitle');
    const baseUrl   = "{{ url('gudang/kategori') }}";
    const storeUrl  = "{{ route('gudang.categories.store') }}";

    function openForm(btn) {
        document.getElementById('catName').value  = btn?.dataset?.name ?? '';
        document.getElementById('catDesc').value  = btn?.dataset?.description ?? '';
        document.getElementById('catActive').checked = btn ? btn.dataset.active === '1' : true;

        if (btn?.dataset?.id) {
            catTitle.textContent = 'Edit Kategori';
            catMethod.value = 'PUT';
            catForm.action = baseUrl + '/' + btn.dataset.id;
        } else {
            catTitle.textContent = 'Tambah Kategori';
            catMethod.value = 'POST';
            catForm.action = storeUrl;
        }
        catModal.classList.remove('hidden');
    }
    function closeForm() { catModal.classList.add('hidden'); }
    catModal.addEventListener('click', e => { if (e.target === catModal) closeForm(); });
</script>
@endsection
