@extends('layouts.app')
@section('title', 'Calon Pelanggan')
@section('breadcrumb')
<span class="text-gray-400"><i class="fas fa-user-plus mr-1"></i> Calon Pelanggan</span>
@endsection

@section('content')
<div class="space-y-4">

    @php $fromKemitraan = request('from') === 'kemitraan'; @endphp
    <div class="flex items-center justify-between flex-wrap gap-3">
        <h1 class="text-xl font-bold text-gray-800">Calon Pelanggan{{ $fromKemitraan ? ' Reseller' : '' }}</h1>
        <div class="flex items-center gap-2 flex-wrap">
            @if($fromKemitraan)
            <a href="{{ route('prospects.create-reseller') }}"
               class="inline-flex items-center gap-2 px-4 py-2 bg-violet-600 text-white text-sm font-medium rounded-xl hover:bg-violet-700 transition-colors">
                <i class="fas fa-handshake"></i> Tambah (Reseller)
            </a>
            @else
            <a href="{{ route('prospects.create') }}"
               class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700 transition-colors">
                <i class="fas fa-plus"></i> Tambah Calon Pelanggan
            </a>
            @endif
        </div>
    </div>

    @if(session('success'))
    <div class="bg-green-50 border border-green-200 text-green-700 px-4 py-3 rounded-xl text-sm">{{ session('success') }}</div>
    @endif
    @if(session('error'))
    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-sm">{{ session('error') }}</div>
    @endif

    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden" x-data="prospectTable()">

        {{-- Toolbar --}}
        <div class="px-4 py-3 border-b border-gray-100 flex flex-wrap items-center gap-3">
            <form method="GET" action="{{ route('prospects.index') }}" class="flex items-center gap-2 flex-1 min-w-0">
                <div class="relative flex-1 max-w-xs">
                    <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-xs"></i>
                    <input type="text" name="search" value="{{ request('search') }}" placeholder="Cari nama / WhatsApp..."
                           class="w-full pl-8 pr-3 py-1.5 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <select name="reseller_id" onchange="this.form.submit()"
                        class="border border-gray-200 rounded-lg text-sm px-2 py-1.5 focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                    <option value="">Semua asal</option>
                    <option value="isp" @selected(request('reseller_id') === 'isp')>Pelanggan ISP</option>
                    @foreach($resellers ?? [] as $r)
                    <option value="{{ $r->id }}" @selected(request('reseller_id') == $r->id)>{{ $r->name }}</option>
                    @endforeach
                </select>
                <select name="per_page" onchange="this.form.submit()"
                        class="border border-gray-200 rounded-lg text-sm px-2 py-1.5 focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                    @foreach([10,25,50,100] as $n)
                    <option value="{{ $n }}" {{ request('per_page',10)==$n ? 'selected' : '' }}>{{ $n }} / hal</option>
                    @endforeach
                </select>
                @if(request()->hasAny(['search', 'reseller_id']))
                <a href="{{ route('prospects.index') }}" class="text-xs text-gray-500 hover:text-gray-700 whitespace-nowrap">
                    <i class="fas fa-times mr-1"></i>Reset
                </a>
                @endif
            </form>

            {{-- Bulk action bar (tampil saat ada yang dipilih) --}}
            <div x-show="selected.length > 0" x-cloak class="flex items-center gap-2">
                <span class="text-xs text-gray-500 font-medium" x-text="selected.length + ' dipilih'"></span>
                <form method="POST" action="{{ route('prospects.bulk-delete') }}" id="bulk-delete-form"
                      @submit.prevent="if(confirm('Hapus ' + selected.length + ' calon pelanggan yang dipilih?')) $el.submit()">
                    @csrf @method('DELETE')
                    <template x-for="id in selected" :key="id">
                        <input type="hidden" name="ids[]" :value="id">
                    </template>
                    <button type="submit"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-red-600 text-white text-xs font-medium rounded-lg hover:bg-red-700">
                        <i class="fas fa-trash"></i> Hapus
                    </button>
                </form>
            </div>
        </div>

        {{-- Table --}}
        <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 border-b border-gray-200">
                <tr>
                    <th class="px-4 py-1.5 w-10">
                        <input type="checkbox" class="w-4 h-4 text-blue-600 rounded border-gray-300"
                               @change="toggleAll($event)"
                               :checked="selected.length === rowIds.length && rowIds.length > 0"
                               :indeterminate="selected.length > 0 && selected.length < rowIds.length">
                    </th>
                    <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Nama</th>
                    <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Asal</th>
                    <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Kontak</th>
                    <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Alamat</th>
                    <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Zona</th>
                    <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Paket</th>
                    <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Sales</th>
                    <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Terdaftar</th>
                    <th class="px-4 py-1.5 text-center text-xs font-semibold text-gray-500 uppercase">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200">
                @forelse($prospects as $p)
                <tr class="hover:bg-gray-50 transition-colors"
                    :class="selected.includes({{ $p->id }}) ? 'bg-blue-50' : ''">
                    <td class="px-4 py-1.5">
                        <input type="checkbox" class="w-4 h-4 text-blue-600 rounded border-gray-300"
                               :checked="selected.includes({{ $p->id }})"
                               @change="toggleOne({{ $p->id }})">
                    </td>
                    <td class="px-4 py-1.5">
                        <div class="font-medium text-gray-800">{{ $p->name }}</div>
                        @if($p->id_card)
                        <div class="text-xs text-gray-400">KTP: {{ $p->id_card }}</div>
                        @endif
                    </td>
                    <td class="px-4 py-1.5">
                        @if($p->reseller)
                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-medium bg-purple-100 text-purple-700" title="Reseller: {{ $p->reseller->name }}">
                            <i class="fas fa-handshake text-[9px] mr-1"></i>{{ Str::limit($p->reseller->name, 12) }}
                        </span>
                        @else
                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-medium bg-blue-50 text-blue-600">
                            <i class="fas fa-building text-[9px] mr-1"></i>ISP
                        </span>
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
                    <td class="px-4 py-1.5 text-gray-400 text-xs">{{ $p->created_at->format('d M Y') }}</td>
                    <td class="px-4 py-1.5 text-center">
                        {{-- Semua aksi digabung ke menu 3-titik (kebab). Panel pakai position:fixed
                             agar tak terpotong wrapper tabel overflow-x-auto. --}}
                        {{-- State terbuka disimpan di $store.kebab (lihat layouts/app.blade.php)
                             supaya hanya satu menu yang bisa terbuka di seluruh tabel. --}}
                        <div class="relative inline-block" x-data="{ kebabId: 'prospect-{{ $p->id }}', top: 0, right: 0 }">
                            <button type="button"
                                    @click.stop="const r=$el.getBoundingClientRect();top=r.bottom+4;right=window.innerWidth-r.right;$store.kebab.toggle(kebabId)"
                                    class="p-1.5 rounded-lg text-gray-400 hover:text-gray-700 hover:bg-gray-100 transition-colors">
                                <i class="fas fa-ellipsis-v"></i>
                            </button>
                            <div x-show="$store.kebab.id === kebabId" @click.outside="$store.kebab.close(kebabId)" x-transition x-cloak
                                 :style="`position:fixed;top:${top}px;right:${right}px;z-index:9999;width:190px`"
                                 class="bg-white border border-gray-200 rounded-xl shadow-lg overflow-hidden text-left">
                                {{-- Detail paling atas. Approve sengaja TIDAK ada di menu ini;
                                     aksinya dipindah ke halaman detail calon pelanggan supaya yang
                                     menyetujui wajib melihat data lengkapnya dulu (peta, ODP
                                     terdekat, redaman area). Masuk lewat "Detail" di atas. --}}
                                <a href="{{ route('prospects.show', $p) }}"
                                   class="w-full flex items-center gap-2.5 px-4 py-2.5 text-sm text-gray-700 hover:bg-gray-50">
                                    <i class="fas fa-eye w-4 text-blue-500"></i> Detail
                                </a>
                                <div class="border-t border-gray-100"></div>
                                <button type="button" @click="$store.kebab.close(kebabId); openPendingModal('ppf-{{ $p->id }}', '{{ addslashes($p->name) }}')"
                                        class="w-full flex items-center gap-2.5 px-4 py-2.5 text-sm text-gray-700 hover:bg-amber-50">
                                    <i class="fas fa-user-clock w-4 text-amber-600"></i> Pending
                                </button>
                                <button type="button" @click="$store.kebab.close(kebabId); confirmDialog('Buat Tiket Survei untuk {{ addslashes($p->name) }}?', function(){ document.getElementById('svf-{{ $p->id }}').submit(); }, 'Ya, Buat')"
                                        class="w-full flex items-center gap-2.5 px-4 py-2.5 text-sm text-gray-700 hover:bg-indigo-50">
                                    <i class="fas fa-clipboard-list w-4 text-indigo-600"></i> Survei
                                </button>
                                <div class="border-t border-gray-100"></div>
                                <a href="{{ route('prospects.edit', $p) }}"
                                   class="w-full flex items-center gap-2.5 px-4 py-2.5 text-sm text-gray-700 hover:bg-gray-50">
                                    <i class="fas fa-edit w-4 text-gray-500"></i> Edit
                                </a>
                                <div class="border-t border-gray-100"></div>
                                <button type="button" @click="$store.kebab.close(kebabId); confirmDialog('Hapus calon pelanggan {{ addslashes($p->name) }}?', function(){ document.getElementById('pdf-{{ $p->id }}').submit(); }, 'Ya, Hapus')"
                                        class="w-full flex items-center gap-2.5 px-4 py-2.5 text-sm text-red-600 hover:bg-red-50">
                                    <i class="fas fa-trash w-4"></i> Hapus
                                </button>
                            </div>
                        </div>
                        {{-- Form tersembunyi utk aksi via menu --}}
                        <form id="ppf-{{ $p->id }}" method="POST" action="{{ route('prospects.set-pending', $p) }}" class="hidden">
                            @csrf<input type="hidden" name="notes" class="pending-notes-input">
                        </form>
                        <form id="svf-{{ $p->id }}" method="POST" action="{{ route('prospects.survey-ticket', $p) }}" class="hidden">@csrf</form>
                        <form id="pdf-{{ $p->id }}" method="POST" action="{{ route('prospects.destroy', $p) }}" class="hidden">@csrf @method('DELETE')</form>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="9" class="px-4 py-12 text-center text-gray-400">
                        <i class="fas fa-user-plus text-4xl mb-3 block"></i>
                        {{ request('search') ? 'Tidak ada hasil pencarian.' : 'Belum ada calon pelanggan.' }}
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

{{-- Modal Konfirmasi Pending --}}
<div id="pending-modal" class="hidden fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/50">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-md">
        <div class="flex items-center gap-3 px-6 py-4 border-b border-gray-100">
            <div class="w-9 h-9 rounded-full bg-amber-100 flex items-center justify-center flex-shrink-0">
                <i class="fas fa-user-clock text-amber-600"></i>
            </div>
            <div>
                <h3 class="font-semibold text-gray-800 text-sm">Pindahkan ke Pelanggan Pending</h3>
                <p id="pending-modal-name" class="text-xs text-gray-500 mt-0.5"></p>
            </div>
        </div>
        <div class="px-6 py-4 space-y-3">
            <p class="text-sm text-gray-600">Calon pelanggan akan dipindahkan ke daftar <strong>Pelanggan Pending</strong> untuk ditindaklanjuti nanti.</p>
            <div>
                <label class="block text-xs font-medium text-gray-700 mb-1">Catatan <span class="text-gray-400 font-normal">(opsional)</span></label>
                <textarea id="pending-modal-notes" rows="3" maxlength="500"
                          placeholder="Alasan pending, info tambahan, dll."
                          class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-amber-400 resize-none"></textarea>
                <p class="text-[11px] text-gray-400 mt-1">Catatan akan ditambahkan ke data calon pelanggan.</p>
            </div>
        </div>
        <div class="flex justify-end gap-2 px-6 py-4 border-t border-gray-100">
            <button type="button" onclick="closePendingModal()"
                    class="px-4 py-2 text-sm text-gray-600 border border-gray-200 rounded-lg hover:bg-gray-50">
                Batal
            </button>
            <button type="button" onclick="submitPending()"
                    class="px-4 py-2 text-sm font-medium bg-amber-600 text-white rounded-lg hover:bg-amber-700">
                <i class="fas fa-user-clock mr-1"></i> Ya, Pending
            </button>
        </div>
    </div>
</div>

@push('scripts')
<script>
let _pendingFormId = null;
function openPendingModal(formId, name) {
    _pendingFormId = formId;
    document.getElementById('pending-modal-name').textContent = name;
    document.getElementById('pending-modal-notes').value = '';
    document.getElementById('pending-modal').classList.remove('hidden');
    setTimeout(() => document.getElementById('pending-modal-notes').focus(), 100);
}
function closePendingModal() {
    document.getElementById('pending-modal').classList.add('hidden');
    _pendingFormId = null;
}
function submitPending() {
    if (!_pendingFormId) return;
    const form  = document.getElementById(_pendingFormId);
    const notes = document.getElementById('pending-modal-notes').value.trim();
    form.querySelector('.pending-notes-input').value = notes;
    form.submit();
}
document.addEventListener('keydown', e => {
    if (e.key === 'Escape') closePendingModal();
});


function prospectTable() {
    return {
        selected: [],
        rowIds: @json($prospects->pluck('id')),

        toggleAll(e) {
            this.selected = e.target.checked ? [...this.rowIds] : [];
        },
        toggleOne(id) {
            const idx = this.selected.indexOf(id);
            if (idx >= 0) this.selected.splice(idx, 1);
            else this.selected.push(id);
        },
    };
}
</script>
@endpush
@endsection
