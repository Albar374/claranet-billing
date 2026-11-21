@extends('layouts.app')
@section('title', 'Kelola Zona')
@section('breadcrumb')
<a href="{{ route('settings.index') }}" class="text-gray-400 hover:text-gray-600">Pengaturan</a>
<span class="mx-2 text-gray-300">/</span>
<span class="text-gray-600">Zona</span>
@endsection

@section('content')
<div class="space-y-4">

    <div class="flex items-center justify-between flex-wrap gap-2">
        <h1 class="text-xl font-bold text-gray-800">Kelola Zona</h1>
        <div class="flex items-center gap-2">
            <button type="button" onclick="document.getElementById('modal-import-zone').classList.remove('hidden')"
                    class="inline-flex items-center gap-1.5 px-3 py-2 bg-white border border-gray-200 text-gray-700 text-xs font-medium rounded-lg hover:bg-gray-50 transition-colors">
                <i class="fas fa-file-import text-xs"></i> Import Zona
            </button>
            <a href="{{ route('settings.zones.create') }}"
                class="inline-flex items-center gap-1.5 px-3 py-2 bg-blue-600 text-white text-xs font-medium rounded-lg hover:bg-blue-700 transition-colors">
                <i class="fas fa-plus text-xs"></i> Tambah Zona
            </a>
        </div>
    </div>

    {{-- Modal Import Zona --}}
    <div id="modal-import-zone" class="hidden fixed inset-0 flex items-center justify-center p-4" style="z-index:2147483645;background:rgba(0,0,0,0.45)"
         onclick="if(event.target===this) this.classList.add('hidden')">
        <div class="bg-white rounded-2xl shadow-xl w-full max-w-md">
            <form method="POST" action="{{ route('settings.zones.import') }}" enctype="multipart/form-data">
                @csrf
                <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100">
                    <h3 class="font-bold text-gray-800"><i class="fas fa-file-import mr-2 text-blue-600"></i>Import Zona</h3>
                    <button type="button" onclick="document.getElementById('modal-import-zone').classList.add('hidden')" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
                </div>
                <div class="p-6 space-y-4">
                    <p class="text-sm text-gray-500">Unggah file Excel/CSV berisi kolom <code>nama</code>, <code>regional</code> (opsional), <code>deskripsi</code> (opsional). Nama zona yang <b>sudah ada akan dilewati</b> (tidak membedakan huruf besar/kecil). Regional yang belum ada akan dibuat otomatis.</p>
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">File Excel/CSV <span class="text-red-500">*</span></label>
                        <input type="file" name="file" accept=".xlsx,.xls,.csv" required
                               class="w-full text-sm border border-gray-300 rounded-xl px-3 py-2">
                    </div>
                    <a href="{{ route('settings.zones.template') }}" class="inline-flex items-center gap-1.5 text-xs text-blue-600 hover:underline">
                        <i class="fas fa-download"></i> Unduh template
                    </a>
                </div>
                <div class="px-6 py-4 border-t border-gray-100 flex justify-end gap-2">
                    <button type="button" onclick="document.getElementById('modal-import-zone').classList.add('hidden')" class="px-4 py-2 text-sm text-gray-600 border border-gray-200 rounded-xl hover:bg-gray-50">Batal</button>
                    <button type="submit" class="px-5 py-2 text-sm rounded-xl font-semibold text-white bg-blue-600 hover:bg-blue-700"><i class="fas fa-upload mr-1"></i> Import</button>
                </div>
            </form>
        </div>
    </div>

    @if(session('success'))
    <div class="px-4 py-2.5 bg-green-50 border border-green-200 text-green-700 text-sm rounded-lg">{{ session('success') }}</div>
    @endif
    @if(session('error'))
    <div class="px-4 py-2.5 bg-red-50 border border-red-200 text-red-700 text-sm rounded-lg">{{ session('error') }}</div>
    @endif

    {{-- Filter & pencarian --}}
    <form method="GET" class="bg-white rounded-xl border border-gray-100 shadow-sm p-3 flex flex-wrap items-center gap-2">
        <input type="hidden" name="per_page" value="{{ request('per_page', 10) }}">
        <div class="relative flex-1 min-w-[220px]">
            <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-gray-300 text-xs"></i>
            <input type="text" name="q" value="{{ request('q') }}" placeholder="Cari nama / deskripsi zona…"
                   class="w-full pl-8 pr-3 py-1.5 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
        </div>
        <select name="regional_id" class="px-3 py-1.5 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
            <option value="">— Semua Regional —</option>
            @foreach($regionals as $r)
                <option value="{{ $r->id }}" @selected((string) request('regional_id') === (string) $r->id)>{{ $r->name }}</option>
            @endforeach
        </select>
        <select name="status" class="px-3 py-1.5 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
            <option value="">— Semua Status —</option>
            <option value="active"   @selected(request('status')==='active')>Aktif</option>
            <option value="inactive" @selected(request('status')==='inactive')>Nonaktif</option>
        </select>
        <button class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-gray-700 text-white text-sm hover:bg-gray-800">
            <i class="fas fa-filter text-xs"></i> Filter
        </button>
        @if(request()->hasAny(['q', 'regional_id', 'status']))
            <a href="{{ route('settings.zones') }}" class="px-3 py-1.5 rounded-lg border border-gray-300 text-sm text-gray-700 hover:bg-gray-50">Reset</a>
        @endif
    </form>

    <form id="bulk-form" method="POST" action="{{ route('settings.zones.bulk-action') }}">
        @csrf
        <input type="hidden" name="action" id="bulk-action-input">
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">

        <!-- Toolbar -->
        <div class="flex items-center justify-between px-4 py-3 border-b border-gray-100 gap-3 flex-wrap">
            <div class="flex items-center gap-3">
                <p class="text-sm text-gray-500">{{ $zones->total() }} zona terdaftar</p>
                <div id="bulk-actions" class="hidden items-center gap-2">
                    <span class="text-xs text-gray-500 font-medium"><span id="selected-count">0</span> dipilih</span>
                    <select id="bulk-action-select" class="px-2.5 py-1.5 border border-gray-200 rounded-lg text-xs focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                        <option value="">Pilih Aksi</option>
                        <option value="enable">Aktifkan</option>
                        <option value="disable">Nonaktifkan</option>
                        <option value="delete">Hapus</option>
                    </select>
                    <button type="button" id="bulk-apply-btn" class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-gray-800 text-white text-xs font-medium rounded-lg hover:bg-gray-700">
                        Terapkan
                    </button>
                </div>
            </div>
            <div class="flex items-center gap-2">
                <span class="text-sm text-gray-500">Tampilkan:</span>
                <select onchange="changePerPage(this.value)" class="px-3 py-1.5 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                    @foreach([10, 25, 50, 100] as $n)
                    <option value="{{ $n }}" {{ request('per_page', 10) == $n ? 'selected' : '' }}>{{ $n }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        <!-- Table -->
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs text-gray-500 uppercase tracking-wide">
                    <tr>
                        <th class="px-4 py-3 w-10"><input type="checkbox" id="check-all" class="w-4 h-4 text-blue-600 rounded border-gray-300"></th>
                        <th class="px-4 py-3 text-left w-10">No</th>
                        <th class="px-4 py-3 text-left">Nama Zona</th>
                        <th class="px-4 py-3 text-left">Regional</th>
                        <th class="px-4 py-3 text-left">Deskripsi</th>
                        <th class="px-4 py-3 text-center">Pelanggan</th>
                        <th class="px-4 py-3 text-center">Status</th>
                        <th class="px-4 py-3 text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($zones as $i => $zone)
                    <tr class="hover:bg-gray-50 transition-colors">
                        <td class="px-4 py-3">
                            @if($zone->customers_count === 0)
                            <input type="checkbox" name="ids[]" value="{{ $zone->id }}" class="row-check w-4 h-4 text-blue-600 rounded border-gray-300">
                            @else
                            <span class="text-gray-300" title="Zona masih memiliki pelanggan"><i class="fas fa-lock text-xs"></i></span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-gray-400">{{ $zones->firstItem() + $i }}</td>
                        <td class="px-4 py-3 font-medium text-gray-800">
                            <div class="flex items-center gap-2">
                                <i class="fas fa-map-marker-alt text-blue-400 text-xs"></i>
                                {{ $zone->name }}
                            </div>
                        </td>
                        <td class="px-4 py-3">
                            @if($zone->regional)
                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs font-medium bg-indigo-50 text-indigo-700">
                                <i class="fas fa-map text-[9px]"></i> {{ $zone->regional->name }}
                            </span>
                            @else
                            <span class="text-gray-300 text-xs">Semua</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-gray-500">{{ $zone->description ?? '-' }}</td>
                        <td class="px-4 py-3 text-center text-gray-700">{{ $zone->customers_count }}</td>
                        <td class="px-4 py-3 text-center">
                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs font-medium {{ $zone->is_active ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-500' }}">
                                <span class="w-1.5 h-1.5 rounded-full {{ $zone->is_active ? 'bg-green-500' : 'bg-gray-400' }}"></span>
                                {{ $zone->is_active ? 'Aktif' : 'Nonaktif' }}
                            </span>
                        </td>
                        <td class="px-4 py-3 text-center">
                            <div class="flex items-center justify-center gap-1">
                                <button type="button"
                                    onclick="openEditZone(this)"
                                    data-url="{{ route('settings.zones.update', $zone) }}"
                                    data-name="{{ $zone->name }}"
                                    data-regional="{{ $zone->regional_id }}"
                                    data-desc="{{ $zone->description }}"
                                    data-active="{{ $zone->is_active ? 1 : 0 }}"
                                    class="px-2.5 py-1 text-xs bg-gray-100 text-gray-600 rounded-lg hover:bg-gray-200 transition-colors">
                                    <i class="fas fa-edit"></i>
                                </button>
                                @if($zone->customers_count === 0)
                                <button type="button" class="x-delete px-2.5 py-1 text-xs bg-red-50 text-red-500 rounded-lg hover:bg-red-100 transition-colors"
                                    data-url="{{ route('settings.zones.delete', $zone) }}"
                                    data-confirm="Hapus zona {{ $zone->name }}?">
                                    <i class="fas fa-trash"></i>
                                </button>
                                @else
                                <span class="px-2.5 py-1 text-xs text-gray-300" title="Zona masih memiliki pelanggan">
                                    <i class="fas fa-lock"></i>
                                </span>
                                @endif
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="8" class="px-4 py-10 text-center text-gray-400 text-sm">
                            <i class="fas fa-map text-3xl mb-2 block text-gray-300"></i>
                            Belum ada zona
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($zones->hasPages())
        <div class="px-5 py-4 border-t border-gray-100">{{ $zones->links() }}</div>
        @else
        <div class="px-4 py-3 border-t border-gray-100 text-xs text-gray-400">Total {{ $zones->total() }} zona</div>
        @endif
    </div>
    </form>

</div>

{{-- Modal Edit Zona (pop-up, tidak membuka halaman baru) --}}
<div id="modal-edit-zone" class="hidden fixed inset-0 flex items-center justify-center p-4" style="z-index:2147483645;background:rgba(0,0,0,0.45)"
     onclick="if(event.target===this) closeEditZone()">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-lg">
        <div class="flex items-center justify-between px-5 py-3.5 border-b border-gray-100">
            <h3 class="font-semibold text-gray-800 text-sm flex items-center gap-2">
                <i class="fas fa-edit text-blue-500"></i> Edit Zona
            </h3>
            <button type="button" onclick="closeEditZone()" class="text-gray-400 hover:text-gray-700"><i class="fas fa-times"></i></button>
        </div>
        <form id="form-edit-zone" method="POST" action="" class="p-5 space-y-4">
            @csrf
            @method('PUT')
            <input type="hidden" name="redirect_to" id="ez-redirect-to">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Nama Zona <span class="text-red-500">*</span></label>
                <input type="text" name="name" id="ez-name" required
                    class="w-full px-3 py-2.5 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Regional</label>
                <select name="regional_id" id="ez-regional"
                    class="w-full px-3 py-2.5 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                    <option value="">-- Tidak Ada / Semua Regional --</option>
                    @foreach($regionals as $r)
                    <option value="{{ $r->id }}">{{ $r->name }}{{ $r->code ? ' ('.$r->code.')' : '' }}</option>
                    @endforeach
                </select>
                <p class="mt-1 text-xs text-gray-400">Kosongkan jika zona berlaku di semua regional.</p>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Deskripsi</label>
                <textarea name="description" id="ez-desc" rows="3"
                    class="w-full px-3 py-2.5 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"></textarea>
            </div>
            <div class="flex items-center gap-2">
                <input type="checkbox" name="is_active" id="ez-active" value="1"
                    class="w-4 h-4 text-blue-600 border-gray-300 rounded">
                <label for="ez-active" class="text-sm text-gray-700">Zona aktif</label>
            </div>
            <div class="flex items-center justify-end gap-2 pt-2 border-t border-gray-100">
                <button type="button" onclick="closeEditZone()" class="px-4 py-2 text-sm bg-gray-100 text-gray-700 rounded-lg hover:bg-gray-200">Batal</button>
                <button type="submit" class="px-4 py-2 text-sm bg-blue-600 text-white rounded-lg hover:bg-blue-700">
                    <i class="fas fa-save mr-1"></i> Simpan Perubahan
                </button>
            </div>
        </form>
    </div>
</div>

@push('scripts')
<script>
// ── Modal Edit Zona ────────────────────────────────────────────────────────
function openEditZone(btn) {
    const d = btn.dataset;
    document.getElementById('form-edit-zone').action = d.url;
    document.getElementById('ez-name').value     = d.name || '';
    document.getElementById('ez-regional').value = d.regional || '';
    document.getElementById('ez-desc').value     = d.desc || '';
    document.getElementById('ez-active').checked = d.active === '1';
    document.getElementById('ez-redirect-to').value = window.location.href;
    document.getElementById('modal-edit-zone').classList.remove('hidden');
}
function closeEditZone() {
    document.getElementById('modal-edit-zone').classList.add('hidden');
}
document.addEventListener('keydown', e => { if (e.key === 'Escape') closeEditZone(); });

function changePerPage(val) {
    const url = new URL(window.location);
    url.searchParams.set('per_page', val);
    url.searchParams.set('page', 1);
    window.location = url;
}
const checkAll = document.getElementById('check-all');
const rowChecks = document.querySelectorAll('.row-check');
const bulkActionsBar = document.getElementById('bulk-actions');
const bulkActionSelect = document.getElementById('bulk-action-select');
const bulkActionInput = document.getElementById('bulk-action-input');
const bulkForm = document.getElementById('bulk-form');
const countEl = document.getElementById('selected-count');
function updateBulkBar() {
    const checked = document.querySelectorAll('.row-check:checked').length;
    countEl.textContent = checked;
    bulkActionsBar.classList.toggle('hidden', checked === 0);
    bulkActionsBar.classList.toggle('inline-flex', checked > 0);
}
checkAll.addEventListener('change', function() { rowChecks.forEach(c => c.checked = this.checked); updateBulkBar(); });
rowChecks.forEach(c => c.addEventListener('change', function() { checkAll.checked = [...rowChecks].every(c => c.checked); updateBulkBar(); }));
document.getElementById('bulk-apply-btn').addEventListener('click', function() {
    const action = bulkActionSelect.value;
    if (!action) { alert('Pilih aksi terlebih dahulu.'); return; }
    const labels = { enable: 'Aktifkan', disable: 'Nonaktifkan', delete: 'Hapus (zona dengan pelanggan dilewati)' };
    confirmDialog(labels[action] + ' zona yang dipilih?', function() {
        bulkActionInput.value = action;
        bulkForm.submit();
    });
});
</script>
@endpush
@endsection
