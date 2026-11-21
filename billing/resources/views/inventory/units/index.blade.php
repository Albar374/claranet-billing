@extends('layouts.app')
@section('title', 'Satuan Barang')
@section('breadcrumb')
<a href="{{ route('inventory.index') }}" class="text-gray-400 hover:text-gray-600">Inventaris</a>
<span class="mx-2 text-gray-300">/</span>
<span class="text-gray-600">Satuan Barang</span>
@endsection

@section('content')
<div class="space-y-5">

    {{-- Header --}}
    <div class="flex items-center justify-between flex-wrap gap-3">
        <h1 class="text-xl font-bold text-gray-800">Satuan Barang</h1>
        <button onclick="document.getElementById('modal-add').classList.remove('hidden')"
                class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700 transition-colors">
            <i class="fas fa-plus"></i> Tambah Satuan
        </button>
    </div>

    @if(session('success'))
    <div class="bg-green-50 border border-green-200 text-green-700 px-4 py-3 rounded-xl text-sm">{{ session('success') }}</div>
    @endif
    @if(session('error'))
    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-sm">{{ session('error') }}</div>
    @endif

    {{-- Toolbar: Search + Per Page --}}
    <div class="flex flex-wrap items-center gap-3">
        <form method="GET" class="flex gap-2 flex-1 min-w-0">
            <input type="hidden" name="per_page" value="{{ $perPage }}">
            <div class="relative w-64">
                <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-xs pointer-events-none"></i>
                <input type="text" name="search" value="{{ request('search') }}"
                       placeholder="Cari satuan..."
                       class="w-full pl-8 pr-3 py-2 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>
            <button type="submit" class="px-4 py-2 bg-blue-600 text-white rounded-xl text-sm hover:bg-blue-700 transition-colors">Cari</button>
            @if(request('search'))
            <a href="{{ route('inventory-units.index', ['per_page' => $perPage]) }}"
               class="px-4 py-2 border border-gray-200 rounded-xl text-sm hover:bg-gray-50 transition-colors">Reset</a>
            @endif
        </form>
        <div class="flex items-center gap-2 text-sm text-gray-600 shrink-0">
            <span>Tampil</span>
            <select onchange="changePerPage(this.value)"
                    class="px-2 py-2 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                @foreach([10,20,50,100] as $opt)
                <option value="{{ $opt }}" @selected($perPage === $opt)>{{ $opt }}</option>
                @endforeach
            </select>
            <span>data</span>
        </div>
    </div>

    {{-- Table Card --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">

        {{-- Card Header --}}
        <div class="flex items-center justify-between px-4 py-3 border-b border-gray-100 gap-3 flex-wrap min-h-[52px]">
            <div class="flex items-center gap-3">
                <p class="text-sm text-gray-500">{{ $units->total() }} satuan ditemukan</p>

                {{-- Bulk action (muncul saat ada yang dipilih) --}}
                <div id="bulk-actions" class="hidden items-center gap-2">
                    <span class="text-xs text-gray-500 font-medium"><span id="selected-count">0</span> dipilih</span>
                    <select id="bulk-action-select"
                            class="px-2.5 py-1.5 border border-gray-200 rounded-lg text-xs focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                        <option value="">Pilih Aksi</option>
                        <option value="enable">Aktifkan</option>
                        <option value="disable">Nonaktifkan</option>
                        <option value="delete">Hapus</option>
                    </select>
                    <button type="button" id="bulk-apply-btn"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-gray-800 text-white text-xs font-medium rounded-lg hover:bg-gray-700 transition-colors">
                        Terapkan
                    </button>
                </div>
            </div>
        </div>

        {{-- Form bulk (tersembunyi, di-submit via JS) --}}
        <form id="bulk-form" method="POST" action="{{ route('inventory-units.bulk-action') }}" class="hidden">
            @csrf
            <input type="hidden" name="action" id="bulk-action-input">
            <div id="bulk-hidden-ids"></div>
        </form>

        <table class="w-full text-sm">
            <thead class="bg-gray-50 text-gray-500 text-xs uppercase tracking-wide">
                <tr>
                    <th class="px-4 py-3 w-10">
                        <input type="checkbox" id="check-all" onchange="toggleAll(this)"
                               class="rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                    </th>
                    <th class="px-4 py-3 text-left">Nama Satuan</th>
                    <th class="px-4 py-3 text-left">Deskripsi</th>
                    <th class="px-4 py-3 text-center">Status</th>
                    <th class="px-4 py-3 text-center">Aksi</th>
                </tr>
            </thead>
            <tbody>
                @forelse($units as $unit)
                <tr class="hover:bg-gray-50 transition-colors border-t border-gray-100">
                    <td class="px-4 py-3">
                        <input type="checkbox" value="{{ $unit->id }}" onchange="updateBulkBar()"
                               class="row-check rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                    </td>
                    <td class="px-4 py-3 font-medium text-gray-800">{{ $unit->name }}</td>
                    <td class="px-4 py-3 text-gray-500">{{ $unit->description ?? '-' }}</td>
                    <td class="px-4 py-3 text-center">
                        @if($unit->is_active)
                            <span class="badge-active">Aktif</span>
                        @else
                            <span class="badge-suspended">Nonaktif</span>
                        @endif
                    </td>
                    <td class="px-4 py-3 text-center">
                        <div class="flex justify-center gap-2">
                            <button onclick='openEdit({{ json_encode($unit) }})'
                                    class="px-2.5 py-1 bg-blue-50 text-blue-600 rounded-lg text-xs hover:bg-blue-100 transition-colors">
                                <i class="fas fa-edit"></i> Edit
                            </button>
                            <form method="POST" action="{{ route('inventory-units.destroy', $unit) }}"
                                  onsubmit="return confirm('Hapus satuan \'{{ $unit->name }}\'?')">
                                @csrf @method('DELETE')
                                <button type="submit"
                                        class="px-2.5 py-1 bg-red-50 text-red-600 rounded-lg text-xs hover:bg-red-100 transition-colors">
                                    <i class="fas fa-trash"></i> Hapus
                                </button>
                            </form>
                        </div>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="5" class="px-4 py-12 text-center text-gray-400">
                        <i class="fas fa-ruler text-gray-300 text-3xl mb-3 block"></i>
                        {{ request('search') ? 'Tidak ada hasil untuk "' . request('search') . '"' : 'Belum ada satuan.' }}
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>

        @if($units->total() > 0)
        <div class="px-4 py-3 border-t border-gray-100 flex items-center justify-between gap-4 flex-wrap">
            <p class="text-xs text-gray-500">
                Menampilkan <span class="font-medium text-gray-700">{{ $units->firstItem() }}–{{ $units->lastItem() }}</span>
                dari <span class="font-medium text-gray-700">{{ $units->total() }}</span> satuan
            </p>
            @if($units->hasPages())
            {{ $units->links() }}
            @endif
        </div>
        @endif

    </div>{{-- end card --}}

</div>{{-- end space-y-5 --}}

{{-- Modal Tambah --}}
<div id="modal-add" class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center"
     onclick="if(event.target===this) this.classList.add('hidden')">
    <div class="bg-white rounded-2xl shadow-xl p-5 w-full max-w-xs mx-4">
        <h3 class="font-semibold text-gray-800 text-sm mb-3">Tambah Satuan</h3>
        <form method="POST" action="{{ route('inventory-units.store') }}" class="space-y-3">
            @csrf
            <div>
                <label class="block text-xs font-medium text-gray-700 mb-1">Nama Satuan <span class="text-red-500">*</span></label>
                <input type="text" name="name" required placeholder="cth: pcs, unit, meter..."
                       class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-700 mb-1">Deskripsi</label>
                <input type="text" name="description"
                       class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>
            <div class="flex items-center gap-2">
                <input type="checkbox" name="is_active" value="1" id="add_active" checked class="rounded border-gray-300">
                <label for="add_active" class="text-sm text-gray-700">Aktif</label>
            </div>
            <div class="flex justify-end gap-2 pt-1">
                <button type="button" onclick="document.getElementById('modal-add').classList.add('hidden')"
                        class="px-3 py-1.5 border border-gray-200 rounded-lg text-sm hover:bg-gray-50">Batal</button>
                <button type="submit" class="px-3 py-1.5 bg-blue-600 text-white rounded-lg text-sm hover:bg-blue-700">Simpan</button>
            </div>
        </form>
    </div>
</div>

{{-- Modal Edit --}}
<div id="modal-edit" class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center"
     onclick="if(event.target===this) this.classList.add('hidden')">
    <div class="bg-white rounded-2xl shadow-xl p-5 w-full max-w-xs mx-4">
        <h3 class="font-semibold text-gray-800 text-sm mb-3">Edit Satuan</h3>
        <form id="form-edit" method="POST" class="space-y-3">
            @csrf @method('PUT')
            <div>
                <label class="block text-xs font-medium text-gray-700 mb-1">Nama Satuan <span class="text-red-500">*</span></label>
                <input type="text" name="name" id="edit_name" required
                       class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-700 mb-1">Deskripsi</label>
                <input type="text" name="description" id="edit_description"
                       class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>
            <div class="flex items-center gap-2">
                <input type="checkbox" name="is_active" value="1" id="edit_active" class="rounded border-gray-300">
                <label for="edit_active" class="text-sm text-gray-700">Aktif</label>
            </div>
            <div class="flex justify-end gap-2 pt-1">
                <button type="button" onclick="document.getElementById('modal-edit').classList.add('hidden')"
                        class="px-3 py-1.5 border border-gray-200 rounded-lg text-sm hover:bg-gray-50">Batal</button>
                <button type="submit" class="px-3 py-1.5 bg-blue-600 text-white rounded-lg text-sm hover:bg-blue-700">Simpan</button>
            </div>
        </form>
    </div>
</div>

<script>
function openEdit(unit) {
    document.getElementById('edit_name').value        = unit.name;
    document.getElementById('edit_description').value = unit.description ?? '';
    document.getElementById('edit_active').checked    = unit.is_active;
    document.getElementById('form-edit').action       = '/inventory-units/' + unit.id;
    document.getElementById('modal-edit').classList.remove('hidden');
}

const bulkActionsBar   = document.getElementById('bulk-actions');
const bulkActionSelect = document.getElementById('bulk-action-select');
const bulkActionInput  = document.getElementById('bulk-action-input');
const bulkForm         = document.getElementById('bulk-form');
const countEl          = document.getElementById('selected-count');

function toggleAll(master) {
    document.querySelectorAll('.row-check').forEach(cb => cb.checked = master.checked);
    updateBulkBar();
}

function updateBulkBar() {
    const checked = document.querySelectorAll('.row-check:checked');
    const master  = document.getElementById('check-all');
    const all     = document.querySelectorAll('.row-check');
    const n       = checked.length;

    countEl.textContent = n;
    bulkActionsBar.classList.toggle('hidden',      n === 0);
    bulkActionsBar.classList.toggle('inline-flex', n > 0);

    master.indeterminate = n > 0 && n < all.length;
    master.checked       = all.length > 0 && n === all.length;
}

document.getElementById('bulk-apply-btn').addEventListener('click', function () {
    const action  = bulkActionSelect.value;
    const checked = document.querySelectorAll('.row-check:checked');
    if (!action)         { alert('Pilih aksi terlebih dahulu.'); return; }
    if (!checked.length) { alert('Pilih minimal satu data.'); return; }

    const labels = { enable: 'Aktifkan', disable: 'Nonaktifkan', delete: 'Hapus' };
    confirmDialog(labels[action] + ' ' + checked.length + ' satuan yang dipilih?', function() {
        const container = document.getElementById('bulk-hidden-ids');
        container.innerHTML = '';
        checked.forEach(cb => {
            const inp = document.createElement('input');
            inp.type  = 'hidden';
            inp.name  = 'ids[]';
            inp.value = cb.value;
            container.appendChild(inp);
        });
        bulkActionInput.value = action;
        bulkForm.submit();
    });
});

function changePerPage(val) {
    const url = new URL(window.location.href);
    url.searchParams.set('per_page', val);
    url.searchParams.delete('page');
    window.location.href = url.toString();
}

document.addEventListener('keydown', e => {
    if (e.key === 'Escape') {
        document.getElementById('modal-add').classList.add('hidden');
        document.getElementById('modal-edit').classList.add('hidden');
    }
});
</script>
@endsection
