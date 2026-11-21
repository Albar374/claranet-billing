@extends('layouts.app')
@section('title', 'Zona Reseller')
@section('breadcrumb')<span class="text-gray-400">Kemitraan / Paket / Zona</span>@endsection
@section('content')
<div class="space-y-4">
    @if(session('success'))<div class="px-4 py-2.5 bg-green-50 border border-green-200 text-green-700 text-sm rounded-xl flex items-center gap-2"><i class="fas fa-check-circle"></i> {{ session('success') }}</div>@endif
    @if(session('error'))<div class="px-4 py-2.5 bg-red-50 border border-red-200 text-red-700 text-sm rounded-xl flex items-center gap-2"><i class="fas fa-circle-xmark"></i> {{ session('error') }}</div>@endif
    @if($errors->any())
    <div class="px-4 py-2.5 bg-red-50 border border-red-200 text-red-700 text-sm rounded-xl">
        <p class="flex items-center gap-2 mb-1"><i class="fas fa-circle-xmark"></i> Validasi gagal:</p>
        <ul class="list-disc list-inside text-xs">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
    </div>
    @endif

    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-xl font-bold text-gray-800">Zona Reseller</h1>
            <p class="text-xs text-gray-500 mt-1">Master data zona untuk pelanggan reseller. Setiap zona milik satu reseller.</p>
        </div>
        <button type="button" onclick="openAddZone()" class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700">
            <i class="fas fa-plus"></i> Tambah
        </button>
    </div>

    {{-- Filter + Search --}}
    <form method="GET" action="{{ route('kemitraan.paket.zona.index') }}" class="bg-white rounded-xl shadow-sm border border-gray-100 p-3 flex flex-wrap gap-2 items-center">
        <div class="flex items-center gap-2 flex-1 min-w-[240px]">
            <i class="fas fa-search text-gray-400 text-xs"></i>
            <input type="text" name="q" value="{{ $search ?? '' }}"
                   placeholder="Cari nama zona / deskripsi / reseller…"
                   class="flex-1 px-3 py-1.5 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-400">
        </div>
        <select name="reseller_id" onchange="this.form.submit()" class="px-3 py-1.5 border border-gray-200 rounded-lg text-sm bg-white">
            <option value="">— Semua Reseller —</option>
            @foreach($resellers as $r)<option value="{{ $r->id }}" @selected($resellerId == $r->id)>{{ $r->name }}</option>@endforeach
        </select>
        <select name="status" onchange="this.form.submit()" class="px-3 py-1.5 border border-gray-200 rounded-lg text-sm bg-white">
            <option value="">— Semua Status —</option>
            <option value="active"   @selected(($status ?? '') === 'active')>Aktif</option>
            <option value="inactive" @selected(($status ?? '') === 'inactive')>Nonaktif</option>
        </select>
        <select name="per_page" onchange="this.form.submit()" class="px-3 py-1.5 border border-gray-200 rounded-lg text-sm bg-white">
            @foreach([10, 15, 25, 50, 100] as $n)
            <option value="{{ $n }}" @selected(($perPage ?? 15) == $n)>{{ $n }} / halaman</option>
            @endforeach
        </select>
        <button type="submit" class="px-3 py-1.5 bg-blue-600 text-white text-sm rounded-lg hover:bg-blue-700"><i class="fas fa-filter"></i> Filter</button>
        @if(($search ?? '') !== '' || $resellerId || ($status ?? '') !== '')
        <a href="{{ route('kemitraan.paket.zona.index') }}" class="px-3 py-1.5 bg-gray-100 text-gray-600 text-sm rounded-lg hover:bg-gray-200">Reset</a>
        @endif
        <span class="text-xs text-gray-400 ml-auto">{{ $zones->total() }} zona ditemukan</span>
    </form>

    {{-- Bulk delete form (always in DOM, hidden) --}}
    <form id="zone-bulk-form" method="POST" action="{{ route('kemitraan.paket.zona.bulk-destroy') }}" class="hidden"
          onsubmit="return confirm('Hapus ' + document.querySelectorAll('#zone-bulk-form input[name=\'ids[]\']').length + ' zona reseller terpilih? Zona yang masih dipakai pelanggan akan dilewati.')">
        @csrf
    </form>

    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden" x-data="zoneBulkSelect({{ $zones->pluck('id')->toJson() }})">
        {{-- Bulk action bar --}}
        <div x-show="selected.length > 0" x-cloak x-transition
             class="flex items-center justify-between px-4 py-2.5 bg-blue-50 border-b border-blue-100">
            <div class="flex items-center gap-3">
                <span class="text-sm font-medium text-blue-700"><span x-text="selected.length"></span> zona dipilih</span>
                <button type="button" @click="selected = []" class="text-xs text-blue-500 hover:text-blue-700 underline">Batal pilih</button>
            </div>
            <button type="button" @click="submitBulkDelete()"
                    class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-red-600 text-white text-xs font-medium rounded-lg hover:bg-red-700">
                <i class="fas fa-trash text-[10px]"></i> Hapus Terpilih
            </button>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-gray-500 text-xs uppercase">
                    <tr>
                        <th class="px-3 py-2 text-center w-10">
                            <input type="checkbox" :checked="selectAll" @change="toggleAll($event.target.checked)"
                                   class="w-4 h-4 rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                        </th>
                        <th class="px-4 py-2 text-left">Reseller</th>
                        <th class="px-4 py-2 text-left">Nama Zona</th>
                        <th class="px-4 py-2 text-left">Deskripsi</th>
                        <th class="px-4 py-2 text-center">Pelanggan</th>
                        <th class="px-4 py-2 text-center">Status</th>
                        <th class="px-4 py-2 text-center w-28">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($zones as $z)
                    <tr class="hover:bg-gray-50">
                        <td class="px-3 py-2 text-center">
                            <input type="checkbox" :checked="isSelected({{ $z->id }})"
                                   @change="toggle({{ $z->id }})"
                                   class="w-4 h-4 rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                        </td>
                        <td class="px-4 py-2 text-xs"><span class="px-2 py-0.5 rounded-full bg-blue-100 text-blue-700">{{ $z->reseller?->name ?? '—' }}</span></td>
                        <td class="px-4 py-2 font-medium">{{ $z->name }}</td>
                        <td class="px-4 py-2 text-xs text-gray-500">{{ $z->description ?: '—' }}</td>
                        <td class="px-4 py-2 text-center text-xs">{{ $z->customers_count }}</td>
                        <td class="px-4 py-2 text-center">
                            @if($z->is_active)
                            <span class="px-2 py-0.5 text-[10px] rounded-full bg-green-100 text-green-700">Aktif</span>
                            @else
                            <span class="px-2 py-0.5 text-[10px] rounded-full bg-gray-100 text-gray-600">Nonaktif</span>
                            @endif
                        </td>
                        <td class="px-4 py-2 text-center whitespace-nowrap">
                            <button type="button" onclick="openEditZone({{ $z->id }})" title="Edit"
                                    class="px-2 py-1 text-xs bg-amber-50 text-amber-700 rounded hover:bg-amber-100"><i class="fas fa-edit"></i></button>
                            <button type="button" onclick="destroyZone({{ $z->id }}, '{{ addslashes($z->name) }}', {{ $z->customers_count }})" title="Hapus"
                                    class="px-2 py-1 text-xs bg-red-50 text-red-600 rounded hover:bg-red-100"><i class="fas fa-trash"></i></button>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="7" class="px-4 py-10 text-center text-gray-400 text-sm">Belum ada zona reseller.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($zones->hasPages())
        <div class="px-4 py-3 border-t border-gray-100">
            {{ $zones->links() }}
        </div>
        @endif
    </div>
</div>

{{-- ═══ MODAL TAMBAH/EDIT ZONA ═══ --}}
<div id="modal-zone" class="hidden fixed inset-0 flex items-center justify-center p-4" style="z-index:9999;background:rgba(0,0,0,0.5)">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-md">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100">
            <h3 id="zone-form-title" class="font-bold text-gray-800"><i class="fas fa-map-location-dot mr-2 text-blue-600"></i>Tambah Zona Reseller</h3>
            <button type="button" onclick="closeZone()" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
        </div>
        <form id="zone-form" method="POST" action="{{ route('kemitraan.paket.zona.store') }}" class="p-6 space-y-4">
            @csrf
            <span id="zone-method"></span>

            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Reseller <span class="text-red-500">*</span></label>
                <select name="reseller_id" id="fz_reseller" required
                        class="w-full px-3 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                    <option value="">— Pilih Reseller —</option>
                    @foreach($resellers as $r)<option value="{{ $r->id }}">{{ $r->name }}</option>@endforeach
                </select>
            </div>

            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Nama Zona <span class="text-red-500">*</span></label>
                <input type="text" name="name" id="fz_name" required maxlength="100"
                       class="w-full px-3 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                       placeholder="Contoh: Zona A">
                <p class="text-xs text-gray-400 mt-1">Nama harus unik per reseller. Reseller berbeda boleh punya nama zona sama.</p>
            </div>

            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Deskripsi</label>
                <textarea name="description" id="fz_description" rows="2" maxlength="500"
                          class="w-full px-3 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                          placeholder="Keterangan zona (opsional)"></textarea>
            </div>

            <div class="flex items-center gap-3 p-3 bg-gray-50 rounded-xl">
                <input type="checkbox" name="is_active" id="fz_active" value="1" class="w-4 h-4 text-blue-600 rounded" checked>
                <label for="fz_active" class="text-sm font-medium text-gray-700">Zona Aktif</label>
            </div>

            <div class="flex justify-end gap-2 pt-1">
                <button type="button" onclick="closeZone()" class="px-4 py-2 text-sm text-gray-600 border border-gray-200 rounded-xl hover:bg-gray-50">Batal</button>
                <button type="submit" class="px-5 py-2 text-sm rounded-xl font-semibold text-white bg-blue-600 hover:opacity-90">
                    <i class="fas fa-save mr-1"></i><span id="zone-submit-label">Simpan Zona</span>
                </button>
            </div>
        </form>
    </div>
</div>

@push('scripts')
<script>
const ZONES = @json($zones->getCollection()->keyBy('id'));
const ZONE_ROUTES = {
    store: '{{ route('kemitraan.paket.zona.store') }}',
    @foreach($zones as $z){{ $z->id }}: '{{ route('kemitraan.paket.zona.update', $z) }}',@endforeach
};
const ZONE_DESTROY_URLS = {
    @foreach($zones as $z){{ $z->id }}: '{{ route('kemitraan.paket.zona.destroy', $z) }}',@endforeach
};
const ZONE_CSRF = '{{ csrf_token() }}';

function openAddZone() {
    document.getElementById('zone-form-title').innerHTML = '<i class="fas fa-map-location-dot mr-2 text-blue-600"></i>Tambah Zona Reseller';
    document.getElementById('zone-submit-label').textContent = 'Simpan Zona';
    document.getElementById('zone-form').action = ZONE_ROUTES.store;
    document.getElementById('zone-method').innerHTML = '';
    document.getElementById('fz_reseller').value = '';
    document.getElementById('fz_name').value = '';
    document.getElementById('fz_description').value = '';
    document.getElementById('fz_active').checked = true;
    document.getElementById('modal-zone').classList.remove('hidden');
}
function openEditZone(id) {
    const z = ZONES[id]; if (!z) return;
    document.getElementById('zone-form-title').innerHTML = '<i class="fas fa-edit mr-2 text-blue-600"></i>Edit Zona';
    document.getElementById('zone-submit-label').textContent = 'Simpan Perubahan';
    document.getElementById('zone-form').action = ZONE_ROUTES[id];
    document.getElementById('zone-method').innerHTML = '<input type="hidden" name="_method" value="PUT">';
    document.getElementById('fz_reseller').value = z.reseller_id ?? '';
    document.getElementById('fz_name').value = z.name || '';
    document.getElementById('fz_description').value = z.description || '';
    document.getElementById('fz_active').checked = !!z.is_active;
    document.getElementById('modal-zone').classList.remove('hidden');
}
function closeZone() { document.getElementById('modal-zone').classList.add('hidden'); }

function destroyZone(id, name, customersCount) {
    let msg = 'Hapus zona ' + name + '?';
    if (customersCount > 0) msg = 'Zona ' + name + ' masih dipakai oleh ' + customersCount + ' pelanggan — tidak bisa dihapus.\n\nLanjutkan tetap? (akan ditolak)';
    if (!confirm(msg)) return;
    const url = ZONE_DESTROY_URLS[id];
    if (!url) { alert('Route hapus tidak ditemukan untuk zona #' + id); return; }
    const f = document.createElement('form');
    f.method = 'POST'; f.action = url;
    [['_token', ZONE_CSRF], ['_method', 'DELETE']].forEach(([n, v]) => {
        const i = document.createElement('input');
        i.type = 'hidden'; i.name = n; i.value = v;
        f.appendChild(i);
    });
    document.body.appendChild(f);
    f.submit();
}

function zoneBulkSelect(allIds) {
    return {
        allIds: allIds.map(Number),
        selected: [],
        get selectAll() { return this.selected.length > 0 && this.selected.length === this.allIds.length; },
        toggleAll(checked) { this.selected = checked ? [...this.allIds] : []; },
        toggle(id) {
            id = Number(id);
            const idx = this.selected.indexOf(id);
            idx === -1 ? this.selected.push(id) : this.selected.splice(idx, 1);
        },
        isSelected(id) { return this.selected.includes(Number(id)); },
        submitBulkDelete() {
            if (!this.selected.length) return;
            const form = document.getElementById('zone-bulk-form');
            form.querySelectorAll('input[name="ids[]"]').forEach(el => el.remove());
            this.selected.forEach(id => {
                const inp = document.createElement('input');
                inp.type = 'hidden'; inp.name = 'ids[]'; inp.value = String(id);
                form.appendChild(inp);
            });
            form.submit();
        }
    };
}
</script>
@endpush
@endsection
