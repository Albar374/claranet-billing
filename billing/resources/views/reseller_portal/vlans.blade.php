@extends('layouts.reseller-portal')
@section('title', 'VLAN')
@section('header', 'Manajemen VLAN')

@section('content')
<div class="space-y-5" x-data="vlanTable()">

    {{-- Header --}}
    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Daftar VLAN</h1>
            <p class="text-gray-500 text-sm mt-1">VLAN untuk keperluan data pelanggan dan registrasi ONU di OLT.</p>
        </div>
        <button @click="openAdd()"
                class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700 transition-colors">
            <i class="fas fa-plus"></i> Tambah VLAN
        </button>
    </div>

    @if(session('success'))
    <div class="bg-green-50 border border-green-200 text-green-700 px-4 py-3 rounded-xl text-sm flex items-center gap-2">
        <i class="fas fa-check-circle"></i> {{ session('success') }}
    </div>
    @endif
    @if(session('error'))
    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-sm flex items-center gap-2">
        <i class="fas fa-exclamation-circle"></i> {{ session('error') }}
    </div>
    @endif

    {{-- Tabel --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">

        {{-- Toolbar --}}
        <div class="px-4 py-3 border-b border-gray-100 flex items-center gap-3 flex-wrap">
            <form method="GET" action="{{ route('reseller.vlan.index') }}" class="flex-1 min-w-48 max-w-xs">
                <div class="relative">
                    <input type="text" name="search" value="{{ $search }}" placeholder="Cari VLAN ID, nama..."
                           class="w-full px-3 pr-8 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                    @if($search)
                    <a href="{{ route('reseller.vlan.index') }}" class="absolute right-2 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-600">
                        <i class="fas fa-times text-xs"></i>
                    </a>
                    @endif
                </div>
            </form>

            {{-- Bulk action --}}
            <div x-show="selected.length > 0" x-transition class="flex items-center gap-2 ml-auto">
                <span class="text-sm text-gray-500" x-text="selected.length + ' dipilih'"></span>
                <button @click="bulkAction('enable')"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-green-50 text-green-700 border border-green-200 rounded-lg text-xs font-medium hover:bg-green-100 transition-colors">
                    <i class="fas fa-check"></i> Aktifkan
                </button>
                <button @click="bulkAction('disable')"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-yellow-50 text-yellow-700 border border-yellow-200 rounded-lg text-xs font-medium hover:bg-yellow-100 transition-colors">
                    <i class="fas fa-ban"></i> Nonaktifkan
                </button>
                <button @click="bulkAction('delete')"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-red-50 text-red-600 border border-red-200 rounded-lg text-xs font-medium hover:bg-red-100 transition-colors">
                    <i class="fas fa-trash"></i> Hapus
                </button>
            </div>

            <div x-show="selected.length === 0" class="ml-auto text-xs text-gray-400">
                {{ $vlans->total() }} VLAN
            </div>
        </div>

        {{-- Table --}}
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-gray-500 text-xs uppercase tracking-wide border-b border-gray-100">
                    <tr>
                        <th class="px-4 py-3 w-10">
                            <input type="checkbox" @change="toggleAll($event)"
                                   :checked="allSelected()" :indeterminate="someSelected()"
                                   class="rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                        </th>
                        <th class="px-4 py-3 text-left w-28">VLAN ID</th>
                        <th class="px-4 py-3 text-left">Nama</th>
                        <th class="px-4 py-3 text-left">Deskripsi</th>
                        <th class="px-4 py-3 text-center w-24">Status</th>
                        <th class="px-4 py-3 text-center w-28">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                    @forelse($vlans as $vlan)
                    <tr class="hover:bg-gray-50 transition-colors" :class="selected.includes({{ $vlan->id }}) ? 'bg-blue-50' : ''">
                        <td class="px-4 py-3">
                            <input type="checkbox" :value="{{ $vlan->id }}" x-model="selected"
                                   class="rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                        </td>
                        <td class="px-4 py-3">
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-lg bg-blue-50 text-blue-700 font-mono font-semibold text-sm border border-blue-100">
                                {{ $vlan->vlan_id }}
                            </span>
                        </td>
                        <td class="px-4 py-3 font-medium text-gray-800">{{ $vlan->name }}</td>
                        <td class="px-4 py-3 text-gray-500 text-xs">{{ $vlan->description ?? '—' }}</td>
                        <td class="px-4 py-3 text-center">
                            @if($vlan->is_active)
                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-green-100 text-green-700 text-xs font-medium">
                                    <span class="w-1.5 h-1.5 rounded-full bg-green-500"></span> Aktif
                                </span>
                            @else
                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-gray-100 text-gray-500 text-xs font-medium">
                                    <span class="w-1.5 h-1.5 rounded-full bg-gray-400"></span> Nonaktif
                                </span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-center">
                            <div class="flex justify-center gap-1.5">
                                <button @click="openEdit({{ json_encode($vlan) }})"
                                        class="px-2.5 py-1 bg-blue-50 text-blue-600 rounded-lg text-xs hover:bg-blue-100 transition-colors">
                                    <i class="fas fa-edit"></i>
                                </button>
                                <form method="POST" action="{{ route('reseller.vlan.destroy', $vlan) }}"
                                      onsubmit="return confirm('Hapus VLAN {{ $vlan->vlan_id }}?')">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="px-2.5 py-1 bg-red-50 text-red-600 rounded-lg text-xs hover:bg-red-100 transition-colors">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="6" class="px-4 py-14 text-center text-gray-400">
                            <i class="fas fa-diagram-project text-3xl mb-2 block opacity-30"></i>
                            <p class="text-sm">{{ $search ? 'Tidak ada VLAN yang cocok dengan pencarian.' : 'Belum ada VLAN. Tambahkan VLAN pertama Anda.' }}</p>
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($vlans->hasPages())
        <div class="px-4 py-3 border-t border-gray-100">
            {{ $vlans->links() }}
        </div>
        @endif
    </div>

    {{-- Hidden bulk form --}}
    <form id="bulk-form" method="POST" action="{{ route('reseller.vlan.bulk-action') }}" class="hidden">
        @csrf
        <input type="hidden" name="action" id="bulk-action-input">
        <div id="bulk-ids-container"></div>
    </form>

</div>

{{-- Modal Tambah --}}
<div id="modal-add" class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-xl p-6 w-full max-w-md">
        <div class="flex items-center justify-between mb-5">
            <h3 class="font-semibold text-gray-800 text-lg flex items-center gap-2">
                <i class="fas fa-plus-circle text-blue-500"></i> Tambah VLAN
            </h3>
            <button onclick="document.getElementById('modal-add').classList.add('hidden')" class="text-gray-400 hover:text-gray-600">
                <i class="fas fa-times"></i>
            </button>
        </div>
        <form method="POST" action="{{ route('reseller.vlan.store') }}" class="space-y-4">
            @csrf
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">VLAN ID <span class="text-red-500">*</span></label>
                <input type="number" name="vlan_id" min="1" max="4094" required placeholder="1 – 4094"
                       class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                <p class="text-xs text-gray-400 mt-1">Nilai antara 1 hingga 4094, unik per reseller.</p>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Nama <span class="text-red-500">*</span></label>
                <input type="text" name="name" required placeholder="Contoh: VLAN Internet"
                       class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Deskripsi</label>
                <textarea name="description" rows="2" placeholder="Opsional"
                          class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 resize-none"></textarea>
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="document.getElementById('modal-add').classList.add('hidden')"
                        class="px-4 py-2 border border-gray-200 rounded-xl text-sm hover:bg-gray-50">Batal</button>
                <button type="submit" class="px-4 py-2 bg-blue-600 text-white rounded-xl text-sm hover:bg-blue-700">
                    <i class="fas fa-save mr-1"></i> Simpan
                </button>
            </div>
        </form>
    </div>
</div>

{{-- Modal Edit --}}
<div id="modal-edit" class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-xl p-6 w-full max-w-md">
        <div class="flex items-center justify-between mb-5">
            <h3 class="font-semibold text-gray-800 text-lg flex items-center gap-2">
                <i class="fas fa-edit text-blue-500"></i> Edit VLAN
            </h3>
            <button onclick="document.getElementById('modal-edit').classList.add('hidden')" class="text-gray-400 hover:text-gray-600">
                <i class="fas fa-times"></i>
            </button>
        </div>
        <form id="form-edit" method="POST" class="space-y-4">
            @csrf @method('PUT')
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">VLAN ID <span class="text-red-500">*</span></label>
                <input type="number" name="vlan_id" id="edit_vlan_id" min="1" max="4094" required
                       class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Nama <span class="text-red-500">*</span></label>
                <input type="text" name="name" id="edit_name" required
                       class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Deskripsi</label>
                <textarea name="description" id="edit_description" rows="2"
                          class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 resize-none"></textarea>
            </div>
            <div class="flex items-center gap-2">
                <input type="checkbox" name="is_active" id="edit_is_active" value="1"
                       class="w-4 h-4 text-blue-600 border-gray-300 rounded">
                <label for="edit_is_active" class="text-sm text-gray-700">Aktif</label>
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="document.getElementById('modal-edit').classList.add('hidden')"
                        class="px-4 py-2 border border-gray-200 rounded-xl text-sm hover:bg-gray-50">Batal</button>
                <button type="submit" class="px-4 py-2 bg-blue-600 text-white rounded-xl text-sm hover:bg-blue-700">
                    <i class="fas fa-save mr-1"></i> Simpan
                </button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
function vlanTable() {
    return {
        selected: [],
        allIds: @json($vlans->pluck('id')),

        toggleAll(e) {
            this.selected = e.target.checked ? [...this.allIds] : [];
        },
        allSelected() {
            return this.allIds.length > 0 && this.selected.length === this.allIds.length;
        },
        someSelected() {
            return this.selected.length > 0 && this.selected.length < this.allIds.length;
        },
        openAdd() {
            document.getElementById('modal-add').classList.remove('hidden');
        },
        openEdit(vlan) {
            document.getElementById('edit_vlan_id').value     = vlan.vlan_id;
            document.getElementById('edit_name').value        = vlan.name;
            document.getElementById('edit_description').value = vlan.description ?? '';
            document.getElementById('edit_is_active').checked = vlan.is_active;
            document.getElementById('form-edit').action       = '/reseller/vlan/' + vlan.id;
            document.getElementById('modal-edit').classList.remove('hidden');
        },
        bulkAction(action) {
            if (this.selected.length === 0) return;
            const labels = { delete: 'menghapus', disable: 'menonaktifkan', enable: 'mengaktifkan' };
            const sel = [...this.selected];
            if (!confirm(`Yakin ingin ${labels[action]} ${sel.length} VLAN?`)) return;
            document.getElementById('bulk-action-input').value = action;
            const container = document.getElementById('bulk-ids-container');
            container.innerHTML = '';
            sel.forEach(id => {
                const input = document.createElement('input');
                input.type  = 'hidden';
                input.name  = 'ids[]';
                input.value = id;
                container.appendChild(input);
            });
            document.getElementById('bulk-form').submit();
        },
    };
}
</script>
@endpush
