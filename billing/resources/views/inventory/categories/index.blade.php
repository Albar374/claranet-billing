@extends('layouts.app')
@section('title', 'Kategori Barang')
@section('breadcrumb')
<a href="{{ route('inventory.index') }}" class="text-gray-400 hover:text-gray-600">Inventaris</a>
<span class="mx-2 text-gray-300">/</span>
<span class="text-gray-600">Kategori Barang</span>
@endsection

@section('content')
<div class="space-y-4">

    {{-- Header --}}
    <div class="flex items-center justify-between flex-wrap gap-3">
        <h1 class="text-xl font-bold text-gray-800">Kategori Barang</h1>
        <button onclick="document.getElementById('modal-add').classList.remove('hidden')"
                class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700 transition-colors">
            <i class="fas fa-plus"></i> Tambah Kategori
        </button>
    </div>

    {{-- Alert --}}
    @if(session('success'))
    <div class="bg-green-50 border border-green-200 text-green-700 px-4 py-3 rounded-xl text-sm">{{ session('success') }}</div>
    @endif
    @if(session('error'))
    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-sm">{{ session('error') }}</div>
    @endif

    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">

        {{-- Toolbar --}}
        <div class="px-4 py-3 border-b border-gray-100 flex flex-wrap items-center gap-3">
            <form method="GET" action="{{ route('inventory-categories.index') }}" class="flex items-center gap-2 flex-1 min-w-0">
                <div class="relative flex-1 max-w-xs">
                    <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-xs"></i>
                    <input type="text" name="search" value="{{ request('search') }}" placeholder="Cari nama kategori..."
                           class="w-full pl-8 pr-3 py-1.5 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <select name="per_page" onchange="this.form.submit()"
                        class="border border-gray-200 rounded-lg text-sm px-2 py-1.5 focus:outline-none focus:ring-2 focus:ring-blue-500">
                    @foreach([10,25,50,100] as $n)
                    <option value="{{ $n }}" {{ request('per_page', 10) == $n ? 'selected' : '' }}>{{ $n }} / hal</option>
                    @endforeach
                </select>
                @if(request('search'))
                <a href="{{ route('inventory-categories.index', ['per_page' => request('per_page')]) }}"
                   class="text-xs text-gray-500 hover:text-gray-700">Reset</a>
                @endif
            </form>
        </div>

        {{-- Bulk Actions --}}
        <div id="bulk-actions" class="hidden px-4 py-2 bg-blue-50 border-b border-blue-100 flex items-center gap-3">
            <span class="text-sm text-blue-700 font-medium"><span id="selected-count">0</span> dipilih</span>
            <form id="bulk-form" method="POST" action="{{ route('inventory-categories.bulk-action') }}">
                @csrf
                <input type="hidden" name="action" id="bulk-action-input">
                <div id="bulk-ids"></div>
                <div class="flex gap-2">
                    <button type="button" onclick="submitBulk('enable')"
                            class="px-3 py-1 bg-green-600 text-white text-xs rounded-lg hover:bg-green-700">
                        <i class="fas fa-check"></i> Aktifkan
                    </button>
                    <button type="button" onclick="submitBulk('disable')"
                            class="px-3 py-1 bg-yellow-500 text-white text-xs rounded-lg hover:bg-yellow-600">
                        <i class="fas fa-ban"></i> Nonaktifkan
                    </button>
                    <button type="button" onclick="submitBulk('delete')"
                            class="px-3 py-1 bg-red-600 text-white text-xs rounded-lg hover:bg-red-700">
                        <i class="fas fa-trash"></i> Hapus
                    </button>
                </div>
            </form>
        </div>

        {{-- Table --}}
        <table class="w-full text-sm">
            <thead class="bg-gray-50 text-gray-500 text-xs uppercase tracking-wide">
                <tr>
                    <th class="px-4 py-3 w-8">
                        <input type="checkbox" id="check-all" onchange="toggleAll(this)"
                               class="rounded border-gray-300 text-blue-600">
                    </th>
                    <th class="px-4 py-3 text-left">Nama</th>
                    <th class="px-4 py-3 text-left">Deskripsi</th>
                    <th class="px-4 py-3 text-center">Jumlah Barang</th>
                    <th class="px-4 py-3 text-center">Status</th>
                    <th class="px-4 py-3 text-center">Aksi</th>
                </tr>
            </thead>
            <tbody>
                @forelse($categories as $cat)
                <tr class="hover:bg-gray-50 transition-colors border-t border-gray-100 first:border-0">
                    <td class="px-4 py-3">
                        <input type="checkbox" name="ids[]" value="{{ $cat->id }}"
                               class="row-check rounded border-gray-300 text-blue-600" onchange="updateBulk()">
                    </td>
                    <td class="px-4 py-3">
                        <div class="flex items-center gap-2">
                            @if($cat->color)
                            <div class="w-3 h-3 rounded-full flex-shrink-0" style="background:{{ $cat->color }}"></div>
                            @endif
                            <span class="font-medium text-gray-800">{{ $cat->name }}</span>
                        </div>
                    </td>
                    <td class="px-4 py-3 text-gray-500">{{ $cat->description ?? '-' }}</td>
                    <td class="px-4 py-3 text-center">
                        @if($cat->items_count > 0)
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-orange-100 text-orange-700">
                                {{ $cat->items_count }}
                            </span>
                        @else
                            <span class="text-gray-400">0</span>
                        @endif
                    </td>
                    <td class="px-4 py-3 text-center">
                        @if($cat->is_active)
                            <span class="badge-active">Aktif</span>
                        @else
                            <span class="badge-suspended">Nonaktif</span>
                        @endif
                    </td>
                    <td class="px-4 py-3 text-center">
                        <div class="flex justify-center gap-1.5">
                            <button onclick='openEditCat({{ json_encode($cat) }})'
                                    class="px-2.5 py-1 bg-blue-50 text-blue-600 rounded-lg text-xs hover:bg-blue-100">
                                <i class="fas fa-edit"></i> Edit
                            </button>
                            <button onclick="confirmDeleteCat({{ $cat->id }}, '{{ addslashes($cat->name) }}', {{ $cat->items_count }})"
                                    class="px-2.5 py-1 bg-red-50 text-red-600 rounded-lg text-xs hover:bg-red-100">
                                <i class="fas fa-trash"></i> Hapus
                            </button>
                            <form id="del-cat-{{ $cat->id }}" method="POST"
                                  action="{{ route('inventory-categories.destroy', $cat->id) }}" class="hidden">
                                @csrf
                            </form>
                        </div>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="6" class="px-4 py-10 text-center text-gray-400">
                        {{ request('search') ? 'Tidak ada kategori yang cocok.' : 'Belum ada kategori.' }}
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>

        {{-- Pagination --}}
        @if($categories->hasPages())
        <div class="px-4 py-3 border-t border-gray-100">{{ $categories->links() }}</div>
        @endif
    </div>
</div>

{{-- Modal Tambah --}}
<div id="modal-add" class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-xl w-full max-w-md">
        <div class="flex items-center justify-between px-6 pt-5 pb-4 border-b border-gray-100">
            <h3 class="font-semibold text-gray-800">Tambah Kategori</h3>
            <button onclick="document.getElementById('modal-add').classList.add('hidden')"
                    class="text-gray-400 hover:text-gray-600 text-lg leading-none">&times;</button>
        </div>
        <form method="POST" action="{{ route('inventory-categories.store') }}" class="px-6 py-4 space-y-4">
            @csrf
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Nama <span class="text-red-500">*</span></label>
                <input type="text" name="name" required
                       class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Deskripsi</label>
                <textarea name="description" rows="2"
                          class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"></textarea>
            </div>
            <div class="flex items-center gap-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Warna</label>
                    <input type="color" name="color" value="#3B82F6"
                           class="w-10 h-10 rounded cursor-pointer border border-gray-300">
                </div>
                <div class="flex items-center gap-2 mt-5">
                    <input type="checkbox" name="is_active" value="1" id="add_active" checked
                           class="rounded border-gray-300 text-blue-600">
                    <label for="add_active" class="text-sm text-gray-700">Aktif</label>
                </div>
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="document.getElementById('modal-add').classList.add('hidden')"
                        class="px-4 py-2 border border-gray-200 rounded-xl text-sm hover:bg-gray-50">Batal</button>
                <button type="submit"
                        class="px-4 py-2 bg-blue-600 text-white rounded-xl text-sm hover:bg-blue-700">Simpan</button>
            </div>
        </form>
    </div>
</div>

{{-- Modal Edit --}}
<div id="modal-edit" class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-xl w-full max-w-md">
        <div class="flex items-center justify-between px-6 pt-5 pb-4 border-b border-gray-100">
            <h3 class="font-semibold text-gray-800">Edit Kategori</h3>
            <button onclick="document.getElementById('modal-edit').classList.add('hidden')"
                    class="text-gray-400 hover:text-gray-600 text-lg leading-none">&times;</button>
        </div>
        <form id="form-edit" method="POST" class="px-6 py-4 space-y-4">
            @csrf @method('PUT')
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Nama <span class="text-red-500">*</span></label>
                <input type="text" name="name" id="edit_name" required
                       class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Deskripsi</label>
                <textarea name="description" id="edit_description" rows="2"
                          class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"></textarea>
            </div>
            <div class="flex items-center gap-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Warna</label>
                    <input type="color" name="color" id="edit_color"
                           class="w-10 h-10 rounded cursor-pointer border border-gray-300">
                </div>
                <div class="flex items-center gap-2 mt-5">
                    <input type="checkbox" name="is_active" value="1" id="edit_active"
                           class="rounded border-gray-300 text-blue-600">
                    <label for="edit_active" class="text-sm text-gray-700">Aktif</label>
                </div>
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="document.getElementById('modal-edit').classList.add('hidden')"
                        class="px-4 py-2 border border-gray-200 rounded-xl text-sm hover:bg-gray-50">Batal</button>
                <button type="submit"
                        class="px-4 py-2 bg-blue-600 text-white rounded-xl text-sm hover:bg-blue-700">Simpan</button>
            </div>
        </form>
    </div>
</div>

<script>
function toggleAll(cb) {
    document.querySelectorAll('.row-check').forEach(c => c.checked = cb.checked);
    updateBulk();
}

function updateBulk() {
    const checked = document.querySelectorAll('.row-check:checked');
    const bar     = document.getElementById('bulk-actions');
    document.getElementById('selected-count').textContent = checked.length;
    document.getElementById('check-all').checked = checked.length > 0 &&
        checked.length === document.querySelectorAll('.row-check').length;
    bar.classList.toggle('hidden', checked.length === 0);
}

function submitBulk(action) {
    const checked = document.querySelectorAll('.row-check:checked');
    if (!checked.length) return;

    const doSubmit = () => {
        const form = document.getElementById('bulk-form');
        document.getElementById('bulk-action-input').value = action;
        document.getElementById('bulk-ids').innerHTML = '';
        checked.forEach(c => {
            const inp = document.createElement('input');
            inp.type  = 'hidden';
            inp.name  = 'ids[]';
            inp.value = c.value;
            document.getElementById('bulk-ids').appendChild(inp);
        });
        form.submit();
    };

    if (action === 'delete') {
        confirmDialog('Hapus ' + checked.length + ' kategori yang dipilih?', doSubmit);
    } else {
        doSubmit();
    }
}

function confirmDeleteCat(id, name, itemCount) {
    if (itemCount > 0) {
        showCustomAlert('Kategori "' + name + '" tidak bisa dihapus karena masih memiliki ' + itemCount + ' barang. Hapus atau pindahkan barang terlebih dahulu.');
        return;
    }
    confirmDialog('Hapus kategori "' + name + '"?', function() {
        document.getElementById('del-cat-' + id).submit();
    });
}

function openEditCat(cat) {
    document.getElementById('edit_name').value        = cat.name;
    document.getElementById('edit_description').value = cat.description ?? '';
    document.getElementById('edit_color').value       = cat.color ?? '#3B82F6';
    document.getElementById('edit_active').checked    = cat.is_active;
    document.getElementById('form-edit').action       = '/inventory-categories/' + cat.id;
    document.getElementById('modal-edit').classList.remove('hidden');
}
</script>
@endsection
