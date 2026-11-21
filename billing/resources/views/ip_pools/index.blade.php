@extends('layouts.app')
@section('title', 'IP Pool')
@section('breadcrumb')
<span class="text-gray-600">IP Pool</span>
@endsection

@section('content')
<div class="space-y-5">

    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">IP Pool</h1>
            <p class="text-gray-500 text-sm mt-1">Kelola IP Pool dan disinkronkan ke semua Mikrotik aktif</p>
        </div>
        <div class="flex items-center gap-2 flex-wrap">
            <form method="POST" action="{{ route('ip-pools.sync-all') }}"
                  onsubmit="return confirm('Tulis ulang SEMUA IP Pool ke SEMUA Mikrotik aktif?\n\nPool yang sudah ada akan diperbarui, yang belum ada akan ditambahkan. Proses dapat memakan waktu beberapa saat.');">
                @csrf
                <button type="submit"
                        style="background-color:#0d9488;color:#fff;"
                        class="inline-flex items-center gap-2 px-4 py-2.5 text-sm font-semibold rounded-xl hover:opacity-90 transition-opacity">
                    <i class="fas fa-sync-alt"></i> Sinkronkan ke Mikrotik
                </button>
            </form>
            <button onclick="document.getElementById('modal-import-pool').classList.remove('hidden')"
                    style="background-color:#d97706;color:#fff;"
                    class="inline-flex items-center gap-2 px-4 py-2.5 text-sm font-semibold rounded-xl hover:opacity-90 transition-opacity">
                <i class="fas fa-file-csv"></i> Import / Export
            </button>
            <button onclick="openAddPool()"
                    style="background-color:#7c3aed;color:#fff;"
                    class="inline-flex items-center gap-2 px-4 py-2.5 text-sm font-semibold rounded-xl hover:opacity-90 transition-opacity">
                <i class="fas fa-plus"></i> Tambah IP Pool
            </button>
        </div>
    </div>

    @if(session('success'))
    <div class="bg-green-50 border border-green-200 text-green-700 px-4 py-3 rounded-xl text-sm flex items-center gap-2">
        <i class="fas fa-check-circle flex-shrink-0"></i> {{ session('success') }}
    </div>
    @endif
    @if(session('error'))
    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-sm flex items-center gap-2">
        <i class="fas fa-exclamation-circle flex-shrink-0"></i> {{ session('error') }}
    </div>
    @endif

    @php
    $mikrotikCount = $mikrotikDevices->count();
    $mtNameMap     = $mikrotikDevices->pluck('name', 'id');
@endphp
    <div class="bg-purple-50 border border-purple-100 rounded-xl px-4 py-3 flex items-center gap-3 text-sm">
        <i class="fas fa-info-circle text-purple-500"></i>
        <span class="text-purple-700">Setiap perubahan IP Pool akan otomatis disinkronkan ke
            <strong>{{ $mikrotikCount }} Mikrotik aktif</strong>.</span>
    </div>

    {{-- Filter --}}
    <form method="GET" class="flex flex-wrap gap-2 items-center">
        <input type="text" name="q" value="{{ request('q') }}"
               placeholder="Cari nama / ranges / komentar…"
               class="flex-1 min-w-[200px] px-3 py-2 text-sm border border-gray-300 rounded-xl focus:outline-none focus:ring-2 focus:ring-purple-400">
        <button type="submit"
                class="inline-flex items-center gap-1.5 px-4 py-2 text-sm font-semibold text-white rounded-xl hover:opacity-90 transition-opacity"
                style="background-color:#7c3aed;">
            <i class="fas fa-filter"></i> Filter
        </button>
        @if(request()->hasAny(['q']))
        <a href="{{ route('ip-pools.index') }}"
           class="inline-flex items-center gap-1.5 px-4 py-2 text-sm font-semibold text-gray-600 bg-gray-100 hover:bg-gray-200 rounded-xl transition-colors">
            <i class="fas fa-times"></i> Reset
        </a>
        @endif
        <span class="text-xs text-gray-400 ml-auto">{{ $ipPools->total() }} pool</span>
    </form>

    <form id="bulk-form" method="POST" action="{{ route('ip-pools.bulk-action') }}">
    @csrf
    <input type="hidden" name="action" id="bulk-action-input">
    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
        <div class="flex items-center justify-between px-5 py-3 border-b border-gray-100 gap-3 flex-wrap">
            <div class="flex items-center gap-3">
                <h2 class="font-semibold text-gray-700 flex items-center gap-2">
                    <i class="fas fa-network-wired text-purple-500"></i> Daftar IP Pool
                </h2>
                <div id="bulk-actions" class="hidden items-center gap-2">
                    <span class="text-xs text-gray-500 font-medium"><span id="selected-count">0</span> dipilih</span>
                    <select id="bulk-action-select" class="px-2.5 py-1.5 border border-gray-200 rounded-lg text-xs focus:outline-none focus:ring-2 focus:ring-purple-500 bg-white">
                        <option value="">Pilih Aksi</option>
                        <option value="delete">Hapus</option>
                    </select>
                    <button type="button" id="bulk-apply-btn"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-gray-800 text-white text-xs font-medium rounded-lg hover:bg-gray-700">
                        Terapkan
                    </button>
                </div>
            </div>
            <div class="flex items-center gap-2 text-sm text-gray-500">
                <span>Tampilkan:</span>
                <select onchange="changePerPage(this.value)"
                        class="px-2.5 py-1.5 border border-gray-200 rounded-lg text-sm bg-white focus:outline-none focus:ring-2 focus:ring-purple-400">
                    @foreach([10, 25, 50, 100] as $n)
                    <option value="{{ $n }}" {{ (int) request('per_page', 10) === $n ? 'selected' : '' }}>{{ $n }}</option>
                    @endforeach
                </select>
            </div>
        </div>
        <table class="w-full">
            <thead>
                <tr class="border-b border-gray-100 bg-gray-50">
                    <th class="px-5 py-3 w-10"><input type="checkbox" id="check-all" class="w-4 h-4 text-purple-600 rounded border-gray-300"></th>
                    <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Nama Pool</th>
                    <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Ranges</th>
                    <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Komentar</th>
                    <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Sinkron ke</th>
                    <th class="px-5 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-50">
                @forelse($ipPools as $pool)
                @php $isIsolir = strcasecmp($pool->name, 'ISOLIR') === 0; @endphp
                <tr class="hover:bg-gray-50 transition-colors">
                    <td class="px-5 py-3">
                        <input type="checkbox" name="ids[]" value="{{ $pool->id }}"
                               class="row-check w-4 h-4 text-purple-600 rounded border-gray-300"
                               {{ $isIsolir ? 'disabled' : '' }}
                               title="{{ $isIsolir ? 'Pool sistem tidak dapat dipilih' : '' }}">
                    </td>
                    <td class="px-5 py-3 font-semibold text-gray-800 font-mono text-sm">{{ $pool->name }}</td>
                    <td class="px-5 py-3 text-sm text-gray-600 font-mono">{{ $pool->ranges }}</td>
                    <td class="px-5 py-3 text-sm text-gray-400">{{ $pool->comment ?: '-' }}</td>
                    <td class="px-5 py-3">
                        @php $mt = $pool->mikrotik_ids; @endphp
                        @if (strcasecmp($pool->name, 'ISOLIR') === 0)
                            <span class="inline-flex items-center gap-1 px-2 py-0.5 bg-rose-50 text-rose-600 rounded-lg text-xs font-medium" title="Pool sistem — selalu ke semua MikroTik">
                                <i class="fas fa-lock text-[9px]"></i> Semua (sistem)
                            </span>
                        @elseif (empty($mt))
                            <span class="inline-flex items-center gap-1 px-2 py-0.5 bg-teal-50 text-teal-700 rounded-lg text-xs font-medium">
                                <i class="fas fa-globe text-[9px]"></i> Semua MikroTik
                            </span>
                        @else
                            @php $names = collect($mt)->map(fn($id) => $mtNameMap[$id] ?? "#$id"); @endphp
                            <span class="inline-flex items-center gap-1 px-2 py-0.5 bg-indigo-50 text-indigo-700 rounded-lg text-xs font-medium"
                                  title="{{ $names->implode(', ') }}">
                                <i class="fas fa-server text-[9px]"></i> {{ count($mt) }} MikroTik
                            </span>
                        @endif
                    </td>
                    <td class="px-5 py-3">
                        <div class="flex items-center gap-1 justify-end">
                            <button type="button" onclick="openEditPool({{ $pool->id }})" title="Edit"
                                    class="p-1.5 text-gray-400 hover:text-purple-600 hover:bg-purple-50 rounded-lg transition-colors">
                                <i class="fas fa-edit text-sm"></i>
                            </button>
                            @if (strcasecmp($pool->name, 'ISOLIR') === 0)
                                <span class="p-1.5 text-gray-300 cursor-not-allowed" title="IP Pool sistem — tidak dapat dihapus">
                                    <i class="fas fa-lock text-sm"></i>
                                </span>
                            @else
                            <button type="button" class="x-delete p-1.5 text-gray-400 hover:text-red-600 hover:bg-red-50 rounded-lg transition-colors"
                                    data-url="{{ route('ip-pools.destroy', $pool) }}"
                                    data-confirm="Hapus pool &quot;{{ $pool->name }}&quot; dari sistem dan semua Mikrotik?"
                                    title="Hapus">
                                <i class="fas fa-trash text-sm"></i>
                            </button>
                            @endif
                        </div>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="6" class="px-5 py-12 text-center text-sm text-gray-400">
                        <i class="fas fa-network-wired text-gray-200 text-4xl mb-3 block"></i>
                        Belum ada IP Pool. Klik <strong>Tambah IP Pool</strong> untuk menambahkan.
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
        @if($ipPools->hasPages())
        <div class="px-5 py-3 border-t border-gray-100">
            {{ $ipPools->links() }}
        </div>
        @endif
    </div>
    </form>

</div>

{{-- ═══ MODAL TAMBAH / EDIT IP POOL ═══ --}}
<div id="modal-pool" class="hidden fixed inset-0 flex items-center justify-center p-4" style="z-index:9999;background:rgba(0,0,0,0.5)">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-md">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100">
            <h3 id="pool-form-title" class="font-bold text-gray-800">
                <i class="fas fa-network-wired mr-2 text-purple-600"></i>Tambah IP Pool
            </h3>
            <button onclick="closePool()" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
        </div>
        <form id="pool-form" method="POST" action="{{ route('ip-pools.store') }}" class="p-6 space-y-4">
            @csrf
            <span id="pool-method"></span>
            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Nama Pool <span class="text-red-500">*</span></label>
                <input type="text" name="name" id="fp_name" required
                       class="w-full px-3 py-2.5 border border-gray-300 rounded-xl text-sm font-mono focus:outline-none focus:ring-2 focus:ring-purple-500"
                       placeholder="Contoh: pool-pppoe">
                <p class="text-xs text-gray-400 mt-1">Nama ini digunakan di kolom Remote Pool pada Profile PPPoE.</p>
            </div>
            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Ranges <span class="text-red-500">*</span></label>
                <input type="text" name="ranges" id="fp_ranges" required
                       class="w-full px-3 py-2.5 border border-gray-300 rounded-xl text-sm font-mono focus:outline-none focus:ring-2 focus:ring-purple-500"
                       placeholder="Contoh: 192.168.100.2-192.168.100.254">
                <p class="text-xs text-gray-400 mt-1">Format: <span class="font-mono">x.x.x.x-x.x.x.x</span> atau <span class="font-mono">x.x.x.x/24</span></p>
            </div>
            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Komentar</label>
                <input type="text" name="comment" id="fp_comment"
                       class="w-full px-3 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-purple-500"
                       placeholder="Keterangan opsional">
            </div>

            {{-- Sinkron ke MikroTik --}}
            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Sinkron ke MikroTik</label>
                <label class="flex items-center gap-2 mb-2 text-sm cursor-pointer">
                    <input type="checkbox" id="fp_mt_all" checked onchange="toggleMtAll()"
                           class="w-4 h-4 text-purple-600 rounded">
                    <span class="font-medium text-gray-700">Semua MikroTik aktif ({{ $mikrotikCount }})</span>
                </label>
                <div id="fp_mt_list" class="hidden border border-gray-200 rounded-xl p-3 space-y-1.5 max-h-44 overflow-y-auto">
                    @forelse($mikrotikDevices as $d)
                    <label class="flex items-center gap-2 text-sm cursor-pointer">
                        <input type="checkbox" name="mikrotik_ids[]" value="{{ $d->id }}" class="fp-mt-cb w-4 h-4 text-purple-600 rounded">
                        <span class="text-gray-700">{{ $d->name }}</span>
                        <span class="text-xs text-gray-400 font-mono">{{ $d->host }}</span>
                    </label>
                    @empty
                    <p class="text-xs text-gray-400">Belum ada MikroTik aktif.</p>
                    @endforelse
                </div>
                <p class="text-xs text-gray-400 mt-1">Pilih satu/lebih MikroTik tujuan, atau centang "Semua".</p>
                <p id="fp_isolir_note" class="hidden text-xs text-rose-500 mt-1">
                    <i class="fas fa-lock"></i> ISOLIR adalah pool sistem — selalu disinkronkan ke semua MikroTik.
                </p>
            </div>
            <div class="flex justify-end gap-2 pt-1">
                <button type="button" onclick="closePool()"
                        class="px-4 py-2 text-sm text-gray-600 border border-gray-200 rounded-xl hover:bg-gray-50">Batal</button>
                <button type="submit"
                        style="background-color:#7c3aed;color:#fff;"
                        class="px-5 py-2 text-sm rounded-xl font-semibold hover:opacity-90">
                    <i class="fas fa-save mr-1"></i><span id="pool-submit-label">Simpan ke Mikrotik</span>
                </button>
            </div>
        </form>
    </div>
</div>

@push('scripts')
<script>
function changePerPage(val) {
    const url = new URL(window.location);
    url.searchParams.set('per_page', val);
    url.searchParams.set('page', 1);
    window.location = url;
}

// ── Bulk selection ─────────────────────────────────────────────────────────
(function () {
    const checkAll   = document.getElementById('check-all');
    const rowChecks  = document.querySelectorAll('.row-check');
    const bulkBar    = document.getElementById('bulk-actions');
    const countEl    = document.getElementById('selected-count');
    const bulkSelect = document.getElementById('bulk-action-select');
    const bulkInput  = document.getElementById('bulk-action-input');
    const bulkForm   = document.getElementById('bulk-form');

    function updateBulkBar() {
        const n = document.querySelectorAll('.row-check:checked').length;
        countEl.textContent = n;
        bulkBar.classList.toggle('hidden', n === 0);
        bulkBar.classList.toggle('inline-flex', n > 0);
    }
    checkAll.addEventListener('change', function () {
        rowChecks.forEach(c => { if (!c.disabled) c.checked = this.checked; });
        updateBulkBar();
    });
    rowChecks.forEach(c => c.addEventListener('change', function () {
        checkAll.checked = [...rowChecks].filter(c => !c.disabled).every(c => c.checked);
        updateBulkBar();
    }));
    document.getElementById('bulk-apply-btn').addEventListener('click', function () {
        const action = bulkSelect.value;
        if (!action) { alert('Pilih aksi terlebih dahulu.'); return; }
        confirmDialog('Hapus IP Pool yang dipilih dari sistem dan semua Mikrotik?', function () {
            bulkInput.value = action;
            bulkForm.submit();
        });
    });
})();

const POOLS = @json($ipPools->getCollection()->keyBy('id'));
const POOL_ROUTES = {
    store: '{{ route('ip-pools.store') }}',
    @foreach($ipPools as $pool)
    {{ $pool->id }}: '{{ route('ip-pools.update', $pool) }}',
    @endforeach
};

// ── MikroTik target selector ───────────────────────────────────────────────
function toggleMtAll() {
    const all  = document.getElementById('fp_mt_all').checked;
    const list = document.getElementById('fp_mt_list');
    list.classList.toggle('hidden', all);
    if (all) {
        document.querySelectorAll('.fp-mt-cb').forEach(cb => cb.checked = false);
    }
}

function applyMtSelection(ids, isolir) {
    const allBox = document.getElementById('fp_mt_all');
    const note   = document.getElementById('fp_isolir_note');
    document.querySelectorAll('.fp-mt-cb').forEach(cb => cb.checked = false);

    if (isolir) {
        // ISOLIR → selalu semua, kunci pilihan
        allBox.checked = true;
        allBox.disabled = true;
        note.classList.remove('hidden');
    } else {
        allBox.disabled = false;
        note.classList.add('hidden');
        if (Array.isArray(ids) && ids.length) {
            allBox.checked = false;
            ids.forEach(id => {
                const cb = document.querySelector('.fp-mt-cb[value="' + id + '"]');
                if (cb) cb.checked = true;
            });
        } else {
            allBox.checked = true;
        }
    }
    toggleMtAll();
}

function openAddPool() {
    document.getElementById('pool-form-title').innerHTML = '<i class="fas fa-network-wired mr-2 text-purple-600"></i>Tambah IP Pool';
    document.getElementById('pool-submit-label').textContent = 'Simpan ke Mikrotik';
    document.getElementById('pool-form').action = POOL_ROUTES.store;
    document.getElementById('pool-method').innerHTML = '';
    document.getElementById('fp_name').value    = '';
    document.getElementById('fp_ranges').value  = '';
    document.getElementById('fp_comment').value = '';
    document.getElementById('fp_name').removeAttribute('readonly');
    document.getElementById('fp_name').classList.remove('bg-gray-50','cursor-not-allowed');
    applyMtSelection([], false);
    document.getElementById('modal-pool').classList.remove('hidden');
}

function openEditPool(id) {
    const p = POOLS[id];
    if (!p) return;
    document.getElementById('pool-form-title').innerHTML = '<i class="fas fa-edit mr-2 text-purple-600"></i>Edit IP Pool';
    document.getElementById('pool-submit-label').textContent = 'Simpan & Sync ke Mikrotik';
    document.getElementById('pool-form').action = POOL_ROUTES[id];
    document.getElementById('pool-method').innerHTML = '<input type="hidden" name="_method" value="PUT">';
    document.getElementById('fp_name').value    = p.name;
    document.getElementById('fp_ranges').value  = p.ranges;
    document.getElementById('fp_comment').value = p.comment || '';
    const isIsolir = (p.name || '').toUpperCase() === 'ISOLIR';
    if (isIsolir) {
        document.getElementById('fp_name').setAttribute('readonly', 'readonly');
        document.getElementById('fp_name').classList.add('bg-gray-50','cursor-not-allowed');
    } else {
        document.getElementById('fp_name').removeAttribute('readonly');
        document.getElementById('fp_name').classList.remove('bg-gray-50','cursor-not-allowed');
    }
    applyMtSelection(p.mikrotik_ids || [], isIsolir);
    document.getElementById('modal-pool').classList.remove('hidden');
}

function closePool() {
    document.getElementById('modal-pool').classList.add('hidden');
}

document.addEventListener('keydown', e => {
    if (e.key === 'Escape') {
        closePool();
        document.getElementById('modal-import-pool').classList.add('hidden');
    }
});
</script>
@endpush

{{-- ═══ MODAL IMPORT / EXPORT IP POOL ═══ --}}
<div id="modal-import-pool" class="hidden fixed inset-0 flex items-center justify-center p-4" style="z-index:10000;background:rgba(0,0,0,0.5)">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-lg">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100">
            <h3 class="font-bold text-gray-800">
                <i class="fas fa-file-csv mr-2 text-amber-500"></i>Import / Export IP Pool
            </h3>
            <button onclick="document.getElementById('modal-import-pool').classList.add('hidden')"
                    class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
        </div>
        <div class="p-6 space-y-5">

            {{-- Download template --}}
            <div class="bg-gray-50 border border-gray-200 rounded-xl p-4 space-y-3">
                <p class="text-sm font-semibold text-gray-700"><i class="fas fa-download mr-1.5 text-gray-500"></i>Unduh File</p>
                <a href="{{ route('ip-pools.template') }}"
                   class="flex items-center gap-3 px-4 py-2.5 bg-white border border-gray-200 rounded-xl hover:border-purple-300 hover:bg-purple-50 transition-colors group">
                    <span class="w-8 h-8 flex items-center justify-center bg-purple-100 rounded-lg group-hover:bg-purple-200 transition-colors">
                        <i class="fas fa-file-alt text-purple-600 text-sm"></i>
                    </span>
                    <div>
                        <p class="text-sm font-semibold text-gray-700">Download Template CSV</p>
                        <p class="text-xs text-gray-400">File Excel (.xlsx) dengan header + 3 baris contoh</p>
                    </div>
                    <i class="fas fa-arrow-down ml-auto text-gray-400 group-hover:text-purple-500"></i>
                </a>
            </div>

            {{-- Upload import --}}
            <form method="POST" action="{{ route('ip-pools.import') }}" enctype="multipart/form-data" class="space-y-3">
                @csrf
                <p class="text-sm font-semibold text-gray-700"><i class="fas fa-upload mr-1.5 text-gray-500"></i>Import dari CSV</p>
                <div class="bg-amber-50 border border-amber-200 rounded-xl p-3 text-xs text-amber-800 space-y-1">
                    <ul class="list-disc list-inside space-y-0.5">
                        <li>Kolom <strong>name</strong> dan <strong>ranges</strong> wajib diisi.</li>
                        <li>Kolom <strong>ranges</strong>: rentang IP, misal <code>192.168.1.1-192.168.1.254</code>.</li>
                        <li>Jika nama sudah ada, data akan <strong>diperbarui</strong>.</li>
                        <li>Pool <strong>ISOLIR</strong> otomatis dilewati.</li>
                        <li>Setelah import, data otomatis disinkronkan ke Mikrotik.</li>
                    </ul>
                </div>
                <div class="flex items-center gap-3">
                    <input type="file" name="file" accept=".xlsx,.xls,.csv" required
                           class="flex-1 text-sm text-gray-600 file:mr-3 file:py-2 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-amber-50 file:text-amber-700 hover:file:bg-amber-100 border border-gray-300 rounded-xl px-3 py-2 cursor-pointer">
                </div>
                <div class="flex justify-end gap-2">
                    <button type="button" onclick="document.getElementById('modal-import-pool').classList.add('hidden')"
                            class="px-4 py-2 text-sm text-gray-600 bg-gray-100 hover:bg-gray-200 rounded-xl">Batal</button>
                    <button type="submit"
                            class="px-4 py-2 text-sm font-semibold text-white bg-amber-500 hover:bg-amber-600 rounded-xl flex items-center gap-2">
                        <i class="fas fa-upload text-xs"></i> Import Sekarang
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
