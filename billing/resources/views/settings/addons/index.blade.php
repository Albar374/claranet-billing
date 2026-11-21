@extends('layouts.app')
@section('title', 'Addons')
@section('breadcrumb')
<span class="text-gray-400">Pengaturan</span>
<span class="mx-2 text-gray-300">/</span>
<span class="text-gray-600">Addons</span>
@endsection

@section('content')
<div class="max-w-4xl mx-auto space-y-5">

    <div class="flex items-center justify-between">
        <div>
            <h1 class="text-xl font-bold text-gray-800">Addons</h1>
            <p class="text-xs text-gray-400 mt-0.5">Kelola daftar addon / biaya tambahan yang bisa dipilih saat membuat invoice atau input calon pelanggan</p>
        </div>
        <button onclick="document.getElementById('modal-add').classList.remove('hidden')"
                class="inline-flex items-center gap-2 px-4 py-2 bg-indigo-600 text-white text-sm font-medium rounded-xl hover:bg-indigo-700 transition-colors">
            <i class="fas fa-plus"></i> Tambah Addon
        </button>
    </div>

    @if(session('success'))
    <div class="bg-green-50 border border-green-200 text-green-700 text-sm rounded-xl px-4 py-3 flex items-center gap-2">
        <i class="fas fa-check-circle"></i> {{ session('success') }}
    </div>
    @endif

    {{-- Table --}}
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
        <table class="w-full">
            <thead>
                <tr class="border-b border-gray-200 bg-gray-50">
                    <th class="px-4 py-2.5 text-left text-xs font-semibold text-gray-500 uppercase w-8">No</th>
                    <th class="px-4 py-2.5 text-left text-xs font-semibold text-gray-500 uppercase">Nama Addon</th>
                    <th class="px-4 py-2.5 text-left text-xs font-semibold text-gray-500 uppercase">Deskripsi</th>
                    <th class="px-4 py-2.5 text-right text-xs font-semibold text-gray-500 uppercase">Harga</th>
                    <th class="px-4 py-2.5 text-center text-xs font-semibold text-gray-500 uppercase">Status</th>
                    <th class="px-4 py-2.5 text-center text-xs font-semibold text-gray-500 uppercase w-10">Urutan</th>
                    <th class="px-4 py-2.5"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse($addons as $i => $addon)
                <tr class="hover:bg-gray-50 transition-colors">
                    <td class="px-4 py-2.5 text-sm text-gray-400">{{ $i + 1 }}</td>
                    <td class="px-4 py-2.5">
                        <div class="text-sm font-semibold text-gray-800">{{ $addon->name }}</div>
                    </td>
                    <td class="px-4 py-2.5 text-sm text-gray-500 max-w-xs truncate">{{ $addon->description ?? '—' }}</td>
                    <td class="px-4 py-2.5 text-sm font-mono font-semibold text-gray-800 text-right">
                        Rp {{ number_format($addon->price, 0, ',', '.') }}
                    </td>
                    <td class="px-4 py-2.5 text-center">
                        @if($addon->is_active)
                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-700">Aktif</span>
                        @else
                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-gray-100 text-gray-500">Nonaktif</span>
                        @endif
                    </td>
                    <td class="px-4 py-2.5 text-center text-sm text-gray-400">{{ $addon->sort_order }}</td>
                    <td class="px-4 py-2.5">
                        <div class="flex items-center gap-1 justify-end">
                            <button type="button"
                                    onclick="openEdit({{ $addon->id }}, '{{ addslashes($addon->name) }}', '{{ addslashes($addon->description ?? '') }}', {{ $addon->price }}, {{ $addon->is_active ? 'true' : 'false' }}, {{ $addon->sort_order }})"
                                    class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-medium text-indigo-600 bg-indigo-50 hover:bg-indigo-100 rounded-lg transition-colors">
                                <i class="fas fa-edit text-[10px]"></i> Edit
                            </button>
                            <form method="POST" action="{{ route('addons.destroy', $addon) }}"
                                  onsubmit="return confirm('Hapus addon {{ $addon->name }}?')">
                                @csrf @method('DELETE')
                                <button type="submit" class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-medium text-red-600 bg-red-50 hover:bg-red-100 rounded-lg transition-colors">
                                    <i class="fas fa-trash text-[10px]"></i>
                                </button>
                            </form>
                        </div>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="7" class="px-5 py-12 text-center">
                        <i class="fas fa-puzzle-piece text-gray-300 text-4xl mb-3 block"></i>
                        <p class="text-gray-400 text-sm">Belum ada addon. Klik "Tambah Addon" untuk memulai.</p>
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>

</div>

{{-- Modal Tambah --}}
<div id="modal-add" class="hidden fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/40">
    <div class="bg-white rounded-2xl shadow-xl w-full max-w-md">
        <div class="flex items-center justify-between px-5 py-3 border-b border-gray-100">
            <h3 class="font-semibold text-gray-800 text-sm">Tambah Addon</h3>
            <button type="button" onclick="document.getElementById('modal-add').classList.add('hidden')"
                    class="text-gray-400 hover:text-gray-600 text-xl leading-none">&times;</button>
        </div>
        <form method="POST" action="{{ route('addons.store') }}" class="p-5 space-y-4">
            @csrf
            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1">Nama Addon <span class="text-red-500">*</span></label>
                <input type="text" name="name" required placeholder="cth: Biaya Instalasi, Sewa Router..."
                       class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500">
            </div>
            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1">Deskripsi</label>
                <input type="text" name="description" placeholder="Keterangan singkat (opsional)"
                       class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500">
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1">Harga (Rp) <span class="text-red-500">*</span></label>
                    <input type="number" name="price" min="0" step="1" required placeholder="0"
                           class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500">
                </div>
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1">Urutan</label>
                    <input type="number" name="sort_order" min="0" value="0"
                           class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500">
                </div>
            </div>
            <label class="flex items-center gap-2 cursor-pointer">
                <input type="hidden" name="is_active" value="0">
                <input type="checkbox" name="is_active" value="1" checked class="w-4 h-4 text-indigo-600 border-gray-300 rounded focus:ring-indigo-500">
                <span class="text-sm text-gray-700">Aktif (tampil di pilihan)</span>
            </label>
            <div class="flex justify-end gap-2 pt-1">
                <button type="button" onclick="document.getElementById('modal-add').classList.add('hidden')"
                        class="px-4 py-2 text-sm text-gray-600 border border-gray-200 rounded-xl hover:bg-gray-50">Batal</button>
                <button type="submit" class="px-5 py-2 bg-indigo-600 text-white text-sm rounded-xl hover:bg-indigo-700">Simpan</button>
            </div>
        </form>
    </div>
</div>

{{-- Modal Edit --}}
<div id="modal-edit" class="hidden fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/40">
    <div class="bg-white rounded-2xl shadow-xl w-full max-w-md">
        <div class="flex items-center justify-between px-5 py-3 border-b border-gray-100">
            <h3 class="font-semibold text-gray-800 text-sm">Edit Addon</h3>
            <button type="button" onclick="document.getElementById('modal-edit').classList.add('hidden')"
                    class="text-gray-400 hover:text-gray-600 text-xl leading-none">&times;</button>
        </div>
        <form id="edit-form" method="POST" class="p-5 space-y-4">
            @csrf @method('PUT')
            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1">Nama Addon <span class="text-red-500">*</span></label>
                <input type="text" id="edit-name" name="name" required
                       class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500">
            </div>
            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1">Deskripsi</label>
                <input type="text" id="edit-description" name="description"
                       class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500">
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1">Harga (Rp) <span class="text-red-500">*</span></label>
                    <input type="number" id="edit-price" name="price" min="0" step="1" required
                           class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500">
                </div>
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1">Urutan</label>
                    <input type="number" id="edit-sort" name="sort_order" min="0"
                           class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500">
                </div>
            </div>
            <label class="flex items-center gap-2 cursor-pointer">
                <input type="hidden" name="is_active" value="0">
                <input type="checkbox" id="edit-active" name="is_active" value="1"
                       class="w-4 h-4 text-indigo-600 border-gray-300 rounded focus:ring-indigo-500">
                <span class="text-sm text-gray-700">Aktif</span>
            </label>
            <div class="flex justify-end gap-2 pt-1">
                <button type="button" onclick="document.getElementById('modal-edit').classList.add('hidden')"
                        class="px-4 py-2 text-sm text-gray-600 border border-gray-200 rounded-xl hover:bg-gray-50">Batal</button>
                <button type="submit" class="px-5 py-2 bg-indigo-600 text-white text-sm rounded-xl hover:bg-indigo-700">Simpan</button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
function openEdit(id, name, description, price, isActive, sortOrder) {
    document.getElementById('edit-form').action = '/settings/addons/' + id;
    document.getElementById('edit-name').value        = name;
    document.getElementById('edit-description').value = description;
    document.getElementById('edit-price').value       = price;
    document.getElementById('edit-sort').value        = sortOrder;
    document.getElementById('edit-active').checked    = isActive;
    document.getElementById('modal-edit').classList.remove('hidden');
}
</script>
@endpush
