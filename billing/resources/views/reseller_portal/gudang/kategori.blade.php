@extends('layouts.reseller-portal')
@section('title', 'Kategori Barang')
@section('header', 'Gudang — Kategori')

@section('content')
<div class="space-y-5" x-data="{ editId: null, editData: {} }">

    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Kategori Barang</h1>
            <p class="text-gray-500 text-sm mt-1">Kelompokkan barang gudang Anda berdasarkan kategori.</p>
        </div>
        <button type="button" onclick="document.getElementById('modal-add-cat').classList.remove('hidden')"
                class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700">
            <i class="fas fa-plus"></i> Tambah Kategori
        </button>
    </div>

    @if(session('success'))<div class="bg-green-50 border border-green-200 text-green-700 px-4 py-2.5 rounded-xl text-sm">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="bg-red-50 border border-red-200 text-red-700 px-4 py-2.5 rounded-xl text-sm">{{ session('error') }}</div>@endif

    <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
        @if($categories->isEmpty())
        <div class="py-16 text-center text-gray-400">
            <i class="fas fa-tag text-4xl mb-3 block opacity-30"></i>
            <p class="text-sm">Belum ada kategori. Tambahkan kategori pertama Anda.</p>
        </div>
        @else
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-gray-500 text-xs uppercase tracking-wide border-b border-gray-100">
                    <tr>
                        <th class="px-4 py-3 text-left w-10">#</th>
                        <th class="px-4 py-3 text-left">Nama</th>
                        <th class="px-4 py-3 text-left">Deskripsi</th>
                        <th class="px-4 py-3 text-center w-20">Barang</th>
                        <th class="px-4 py-3 text-center w-24">Status</th>
                        <th class="px-4 py-3 text-center w-24">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                    @foreach($categories as $cat)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-3">
                            @if($cat->color)
                            <span class="inline-block w-4 h-4 rounded" style="background:{{ $cat->color }}"></span>
                            @else
                            <span class="inline-block w-4 h-4 rounded bg-gray-200"></span>
                            @endif
                        </td>
                        <td class="px-4 py-3 font-medium text-gray-800">{{ $cat->name }}</td>
                        <td class="px-4 py-3 text-gray-500 text-xs">{{ $cat->description ?: '—' }}</td>
                        <td class="px-4 py-3 text-center text-gray-700">{{ $cat->items_count }}</td>
                        <td class="px-4 py-3 text-center">
                            @if($cat->is_active)
                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-green-100 text-green-700 text-xs"><span class="w-1.5 h-1.5 rounded-full bg-green-500"></span> Aktif</span>
                            @else
                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-gray-100 text-gray-500 text-xs"><span class="w-1.5 h-1.5 rounded-full bg-gray-400"></span> Nonaktif</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-center">
                            <div class="flex justify-center gap-1.5">
                                <button type="button"
                                        data-cat="{{ json_encode(['id'=>$cat->id,'name'=>$cat->name,'description'=>$cat->description,'color'=>$cat->color,'is_active'=>$cat->is_active]) }}"
                                        onclick="openEditCat(JSON.parse(this.dataset.cat))"
                                        class="px-2.5 py-1 bg-blue-50 text-blue-600 rounded-lg text-xs hover:bg-blue-100">
                                    <i class="fas fa-edit"></i>
                                </button>
                                @if($cat->items_count == 0)
                                <form method="POST" action="{{ route('reseller.gudang.kategori.destroy', $cat) }}"
                                      onsubmit="return confirm('Hapus kategori {{ $cat->name }}?')">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="px-2.5 py-1 bg-red-50 text-red-600 rounded-lg text-xs hover:bg-red-100">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                </form>
                                @endif
                            </div>
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @endif
    </div>

</div>

{{-- Modal Tambah --}}
<div id="modal-add-cat" class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-xl w-full max-w-sm p-6">
        <div class="flex items-center justify-between mb-5">
            <h3 class="font-semibold text-gray-800"><i class="fas fa-plus-circle text-blue-500 mr-2"></i>Tambah Kategori</h3>
            <button type="button" onclick="document.getElementById('modal-add-cat').classList.add('hidden')" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
        </div>
        <form method="POST" action="{{ route('reseller.gudang.kategori.store') }}" class="space-y-3">
            @csrf
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Nama <span class="text-red-500">*</span></label>
                <input type="text" name="name" required class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Deskripsi</label>
                <input type="text" name="description" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Warna</label>
                <input type="color" name="color" value="#3b82f6" class="h-9 w-full rounded-lg border border-gray-300 cursor-pointer">
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="document.getElementById('modal-add-cat').classList.add('hidden')" class="px-4 py-2 border border-gray-200 rounded-xl text-sm hover:bg-gray-50">Batal</button>
                <button type="submit" class="px-4 py-2 bg-blue-600 text-white rounded-xl text-sm hover:bg-blue-700"><i class="fas fa-save mr-1"></i> Simpan</button>
            </div>
        </form>
    </div>
</div>

{{-- Modal Edit --}}
<div id="modal-edit-cat" class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-xl w-full max-w-sm p-6">
        <div class="flex items-center justify-between mb-5">
            <h3 class="font-semibold text-gray-800"><i class="fas fa-edit text-blue-500 mr-2"></i>Edit Kategori</h3>
            <button type="button" onclick="document.getElementById('modal-edit-cat').classList.add('hidden')" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
        </div>
        <form id="form-edit-cat" method="POST" class="space-y-3">
            @csrf @method('PUT')
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Nama <span class="text-red-500">*</span></label>
                <input type="text" name="name" id="edit-cat-name" required class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Deskripsi</label>
                <input type="text" name="description" id="edit-cat-desc" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Warna</label>
                <input type="color" name="color" id="edit-cat-color" class="h-9 w-full rounded-lg border border-gray-300 cursor-pointer">
            </div>
            <div class="flex items-center gap-2">
                <input type="checkbox" name="is_active" id="edit-cat-active" value="1" class="rounded border-gray-300 text-blue-600">
                <label for="edit-cat-active" class="text-sm text-gray-700">Aktif</label>
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="document.getElementById('modal-edit-cat').classList.add('hidden')" class="px-4 py-2 border border-gray-200 rounded-xl text-sm hover:bg-gray-50">Batal</button>
                <button type="submit" class="px-4 py-2 bg-blue-600 text-white rounded-xl text-sm hover:bg-blue-700"><i class="fas fa-save mr-1"></i> Simpan</button>
            </div>
        </form>
    </div>
</div>

@push('scripts')
<script>
function openEditCat(cat) {
    document.getElementById('edit-cat-name').value    = cat.name;
    document.getElementById('edit-cat-desc').value    = cat.description ?? '';
    document.getElementById('edit-cat-color').value   = cat.color ?? '#3b82f6';
    document.getElementById('edit-cat-active').checked = cat.is_active;
    document.getElementById('form-edit-cat').action   = '/reseller/gudang/kategori/' + cat.id;
    document.getElementById('modal-edit-cat').classList.remove('hidden');
}
</script>
@endpush
@endsection
