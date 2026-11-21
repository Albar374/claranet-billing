@extends('layouts.app')
@section('title', 'Paket Internet')
@section('breadcrumb')
<span class="text-gray-400"><i class="fas fa-box mr-1"></i> Paket Internet</span>
@endsection

@section('content')
<div class="space-y-4">

    <div class="flex items-center justify-between flex-wrap gap-2">
        <h1 class="text-xl font-bold text-gray-800">Paket Internet</h1>
        <div class="flex items-center gap-2 flex-wrap">
            <button type="button" onclick="document.getElementById('modal-import-pkg').classList.remove('hidden')"
                    class="inline-flex items-center gap-1.5 px-3 py-2 text-xs font-medium rounded-lg text-white transition-colors"
                    style="background-color:#d97706" onmouseover="this.style.opacity=0.9" onmouseout="this.style.opacity=1">
                <i class="fas fa-file-csv text-xs"></i> Import / Export
            </button>
            <a href="{{ route('packages.create') }}" class="inline-flex items-center gap-1.5 px-3 py-2 bg-blue-600 text-white text-xs font-medium rounded-lg hover:bg-blue-700 transition-colors">
                <i class="fas fa-plus text-xs"></i> Tambah
            </a>
        </div>
    </div>

    @if(session('error'))
    <div class="px-4 py-2.5 bg-red-50 border border-red-200 text-red-700 text-sm rounded-xl">{{ session('error') }}</div>
    @endif

    @if(session('success'))
    <div class="px-4 py-2.5 bg-green-50 border border-green-200 text-green-700 text-sm rounded-xl">{{ session('success') }}</div>
    @endif

    <form id="bulk-form" method="POST" action="{{ route('packages.bulk-action') }}">
        @csrf
        <input type="hidden" name="action" id="bulk-action-input">
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">

        <!-- Toolbar -->
        <div class="flex items-center justify-between px-4 py-3 border-b border-gray-100 gap-3 flex-wrap">
            <div class="flex items-center gap-3">
                <input type="text" id="search" placeholder="Cari paket..." value="{{ request('q') }}"
                    class="px-3 py-2 text-sm border border-gray-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 w-48">
                <select onchange="changeRegional(this.value)"
                    class="px-3 py-2 text-sm border border-gray-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                    <option value="">— Semua Regional —</option>
                    @foreach($regionals as $rg)
                    <option value="{{ $rg->id }}" {{ (int) request('regional_id') === $rg->id ? 'selected' : '' }}>{{ $rg->name }}</option>
                    @endforeach
                </select>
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
                        <th class="px-4 py-1.5 w-10"><input type="checkbox" id="check-all" class="w-4 h-4 text-blue-600 rounded border-gray-300"></th>
                        <th class="px-4 py-1.5 text-left w-10">No</th>
                        <th class="px-4 py-1.5 text-left">Nama Paket</th>
                        <th class="px-4 py-1.5 text-left">Regional</th>
                        <th class="px-4 py-1.5 text-left">Tipe</th>
                        <th class="px-4 py-1.5 text-left">Limit</th>
                        <th class="px-4 py-1.5 text-right">Harga</th>
                        <th class="px-4 py-1.5 text-center">Siklus</th>
                        <th class="px-4 py-1.5 text-center">Pelanggan</th>
                        <th class="px-4 py-1.5 text-center">Landing</th>
                        <th class="px-4 py-1.5 text-center">Status</th>
                        <th class="px-4 py-1.5 text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody id="table-body">
                    @forelse($packages as $i => $pkg)
                    <tr class="hover:bg-gray-50 transition-colors package-row"
                        data-search="{{ strtolower($pkg->name . ' ' . $pkg->type . ' ' . $pkg->price) }}">
                        <td class="px-4 py-1.5"><input type="checkbox" name="ids[]" value="{{ $pkg->id }}" class="row-check w-4 h-4 text-blue-600 rounded border-gray-300"></td>
                        <td class="px-4 py-1.5 text-gray-400">{{ $packages->firstItem() + $i }}</td>
                        <td class="px-4 py-1.5 font-medium text-gray-800">
                            {{ $pkg->name }}
                            @if($pkg->is_official)
                            <span class="ml-1.5 px-1.5 py-0.5 rounded-full bg-emerald-100 text-emerald-700 text-[9px] font-bold uppercase" title="Otomatis tampil di portal semua reseller">
                                <i class="fas fa-certificate text-[8px]"></i> Official
                            </span>
                            @endif
                        </td>
                        <td class="px-4 py-1.5">
                            @if($pkg->regional)
                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs font-medium bg-indigo-50 text-indigo-700">
                                <i class="fas fa-map text-[9px]"></i> {{ $pkg->regional->name }}
                            </span>
                            @else
                            <span class="text-gray-300 text-xs">—</span>
                            @endif
                        </td>
                        <td class="px-4 py-1.5 text-gray-500 capitalize">{{ $pkg->type }}</td>
                        <td class="px-4 py-1.5 text-gray-600 text-xs font-mono">{{ $pkg->speed_limit ?: '—' }}</td>
                        <td class="px-4 py-1.5 text-right font-semibold text-blue-600">Rp {{ number_format($pkg->price, 0, ',', '.') }}</td>
                        <td class="px-4 py-1.5 text-center text-gray-500">{{ $pkg->billing_cycle }} bln</td>
                        <td class="px-4 py-1.5 text-center text-gray-700">{{ $pkg->customers_count }}</td>
                        <td class="px-4 py-1.5 text-center">
                            @if($pkg->show_on_landing)
                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs font-medium bg-purple-100 text-purple-700">
                                <i class="fas fa-globe text-[10px]"></i> Tampil
                            </span>
                            @else
                            <span class="text-gray-300 text-xs">—</span>
                            @endif
                        </td>
                        <td class="px-4 py-1.5 text-center">
                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs font-medium {{ $pkg->is_active ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-500' }}">
                                <span class="w-1.5 h-1.5 rounded-full {{ $pkg->is_active ? 'bg-green-500' : 'bg-gray-400' }}"></span>
                                {{ $pkg->is_active ? 'Aktif' : 'Nonaktif' }}
                            </span>
                        </td>
                        <td class="px-4 py-1.5 text-center">
                            <div class="flex items-center justify-center gap-1">
                                <button type="button"
                                    class="x-set-profile px-2.5 py-1 text-xs bg-indigo-50 text-indigo-600 rounded-lg hover:bg-indigo-100 transition-colors"
                                    title="Set Profile MikroTik: {{ $pkg->mikrotik_profile ?: '(kosong)' }}"
                                    data-url="{{ route('packages.set-profile', $pkg) }}"
                                    data-name="{{ $pkg->name }}"
                                    data-profile="{{ $pkg->mikrotik_profile }}">
                                    <i class="fas fa-sliders-h"></i>
                                </button>
                                <a href="{{ route('packages.edit', $pkg) }}" class="px-2.5 py-1 text-xs bg-gray-100 text-gray-600 rounded-lg hover:bg-gray-200 transition-colors">
                                    <i class="fas fa-edit"></i>
                                </a>
                                <button type="button" class="x-delete px-2.5 py-1 text-xs bg-red-50 text-red-500 rounded-lg hover:bg-red-100 transition-colors"
                                    data-url="{{ route('packages.destroy', $pkg) }}"
                                    data-confirm="Hapus paket {{ $pkg->name }}?">
                                    <i class="fas fa-trash"></i>
                                </button>
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="12" class="px-4 py-10 text-center text-gray-400 text-sm">
                            <i class="fas fa-box text-3xl mb-2 block text-gray-300"></i>
                            Belum ada paket internet
                        </td>
                    </tr>
                    @endforelse
                    <tr id="search-empty" style="display:none">
                        <td colspan="12" class="px-4 py-8 text-center text-gray-400 text-sm">
                            <i class="fas fa-search mb-1 block"></i> Paket tidak ditemukan
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        @if($packages->hasPages())
        <div class="px-5 py-4 border-t border-gray-100">{{ $packages->links() }}</div>
        @else
        <div class="px-4 py-3 border-t border-gray-100 text-xs text-gray-400">Total {{ $packages->total() }} paket</div>
        @endif
    </div>
    </form>

</div>

@push('scripts')
<script>
function changePerPage(val) {
    const url = new URL(window.location);
    url.searchParams.set('per_page', val);
    url.searchParams.set('page', 1);
    window.location = url;
}

function changeRegional(val) {
    const url = new URL(window.location);
    if (val) url.searchParams.set('regional_id', val);
    else url.searchParams.delete('regional_id');
    url.searchParams.set('page', 1);
    window.location = url;
}

// Search — server-side (lintas halaman). Navigasi ke ?q=... (debounced).
// Enter untuk cari langsung; ketik untuk cari otomatis setelah jeda.
(function () {
    const input = document.getElementById('search');
    if (!input) return;
    function goSearch() {
        const url = new URL(window.location);
        const v = input.value.trim();
        if (v) url.searchParams.set('q', v); else url.searchParams.delete('q');
        url.searchParams.delete('page');
        if (url.toString() !== window.location.toString()) window.location = url;
    }
    let t = null;
    input.addEventListener('input', () => { clearTimeout(t); t = setTimeout(goSearch, 500); });
    input.addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); clearTimeout(t); goSearch(); } });
})();

// Bulk select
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
// Set Profile inline
const spModal   = document.getElementById('modal-set-profile');
const spForm    = document.getElementById('form-set-profile');
const spName    = document.getElementById('sp-pkg-name');
const spSelect  = document.getElementById('sp-profile-select');
document.querySelectorAll('.x-set-profile').forEach(btn => {
    btn.addEventListener('click', function() {
        spForm.action = this.dataset.url;
        spName.textContent = this.dataset.name;
        const cur = this.dataset.profile || '';
        // Buang opsi sementara dari pembukaan sebelumnya
        spSelect.querySelectorAll('option[data-temp]').forEach(o => o.remove());
        // Kalau profile paket saat ini tidak ada di daftar ISP, tetap tampilkan agar tidak terhapus diam-diam
        if (cur && ![...spSelect.options].some(o => o.value === cur)) {
            const opt = new Option(cur + ' (saat ini — di luar daftar ISP)', cur, true, true);
            opt.dataset.temp = '1';
            spSelect.add(opt);
        }
        spSelect.value = cur;
        spModal.classList.remove('hidden');
    });
});

document.getElementById('bulk-apply-btn').addEventListener('click', function() {
    const action = bulkActionSelect.value;
    if (!action) { alert('Pilih aksi terlebih dahulu.'); return; }
    const labels = { enable: 'Aktifkan', disable: 'Nonaktifkan', delete: 'Hapus' };
    confirmDialog(labels[action] + ' paket yang dipilih?', function() {
        bulkActionInput.value = action;
        bulkForm.submit();
    });
});
</script>
@endpush

{{-- ═══ MODAL IMPORT / EXPORT PAKET ═══ --}}
<div id="modal-import-pkg" class="hidden fixed inset-0 flex items-center justify-center p-4" style="z-index:10000;background:rgba(0,0,0,0.5)">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-lg">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100">
            <h3 class="font-bold text-gray-800"><i class="fas fa-file-csv mr-2 text-amber-500"></i>Import / Export Paket Internet</h3>
            <button type="button" onclick="document.getElementById('modal-import-pkg').classList.add('hidden')" class="text-gray-400 hover:text-gray-600">
                <i class="fas fa-times"></i>
            </button>
        </div>
        <div class="p-6 space-y-5">
            {{-- Download template/data --}}
            <div class="bg-gray-50 border border-gray-200 rounded-xl p-4 space-y-3">
                <p class="text-sm font-semibold text-gray-700"><i class="fas fa-download mr-1.5 text-gray-500"></i>Download Template / Data</p>
                <a href="{{ route('packages.template') }}"
                   class="flex items-center gap-3 px-4 py-2.5 bg-white border border-gray-200 rounded-xl hover:border-blue-300 hover:bg-blue-50 transition-colors group">
                    <span class="w-8 h-8 flex items-center justify-center bg-blue-100 rounded-lg group-hover:bg-blue-200 transition-colors">
                        <i class="fas fa-file-alt text-blue-600 text-sm"></i>
                    </span>
                    <div>
                        <p class="text-sm font-semibold text-gray-700">Download Template Paket</p>
                        <p class="text-xs text-gray-400">.xlsx — berisi data paket existing + sheet petunjuk + referensi profile MikroTik</p>
                    </div>
                    <i class="fas fa-arrow-down ml-auto text-gray-400 group-hover:text-blue-500"></i>
                </a>
                <a href="{{ route('packages.export', request()->only(['q', 'regional_id'])) }}"
                   class="flex items-center gap-3 px-4 py-2.5 bg-white border border-gray-200 rounded-xl hover:border-emerald-300 hover:bg-emerald-50 transition-colors group">
                    <span class="w-8 h-8 flex items-center justify-center bg-emerald-100 rounded-lg group-hover:bg-emerald-200 transition-colors">
                        <i class="fas fa-file-excel text-emerald-600 text-sm"></i>
                    </span>
                    <div>
                        <p class="text-sm font-semibold text-gray-700">Export Data Paket</p>
                        <p class="text-xs text-gray-400">.xlsx — data paket tersimpan (mengikuti filter cari/regional aktif)</p>
                    </div>
                    <i class="fas fa-arrow-down ml-auto text-gray-400 group-hover:text-emerald-500"></i>
                </a>
            </div>
            {{-- Upload import --}}
            <form method="POST" action="{{ route('packages.import') }}" enctype="multipart/form-data" class="space-y-3">
                @csrf
                <p class="text-sm font-semibold text-gray-700"><i class="fas fa-upload mr-1.5 text-gray-500"></i>Import dari File</p>
                <div class="bg-amber-50 border border-amber-200 rounded-xl p-3 text-xs text-amber-800 space-y-1">
                    <ul class="list-disc list-inside space-y-0.5">
                        <li>Kolom <strong>name</strong>, <strong>type</strong>, dan <strong>price</strong> wajib diisi.</li>
                        <li>Paket dengan nama yang sudah ada akan <strong>dilewati</strong> (skip) untuk hindari overwrite.</li>
                        <li>Lihat sheet "Petunjuk" di template untuk detail tiap kolom.</li>
                    </ul>
                </div>
                <div>
                    <input type="file" name="file" accept=".xlsx,.xls,.csv" required
                           class="w-full text-sm text-gray-600 file:mr-3 file:py-2 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-amber-50 file:text-amber-700 hover:file:bg-amber-100 border border-gray-300 rounded-xl px-3 py-2 cursor-pointer">
                </div>
                <div class="flex justify-end gap-2">
                    <button type="button" onclick="document.getElementById('modal-import-pkg').classList.add('hidden')"
                            class="px-4 py-2 text-sm text-gray-600 bg-gray-100 hover:bg-gray-200 rounded-xl">Batal</button>
                    <button type="submit" class="px-4 py-2 text-sm font-semibold text-white bg-amber-500 hover:bg-amber-600 rounded-xl flex items-center gap-2">
                        <i class="fas fa-upload text-xs"></i> Import Sekarang
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- ═══ MODAL SET PROFILE MIKROTIK ═══ --}}
<div id="modal-set-profile" class="hidden fixed inset-0 flex items-center justify-center p-4" style="z-index:10000;background:rgba(0,0,0,0.5)">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-md">
        <form method="POST" id="form-set-profile">
            @csrf
            <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100">
                <h3 class="font-bold text-gray-800"><i class="fas fa-sliders-h mr-2 text-indigo-500"></i>Set Profile MikroTik</h3>
                <button type="button" onclick="document.getElementById('modal-set-profile').classList.add('hidden')" class="text-gray-400 hover:text-gray-600">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <div class="p-6 space-y-4">
                <div>
                    <p class="text-xs text-gray-400">Paket</p>
                    <p class="text-sm font-semibold text-gray-800" id="sp-pkg-name">—</p>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Profile PPPoE</label>
                    <select name="mikrotik_profile" id="sp-profile-select"
                            class="w-full px-3 py-2 text-sm border border-gray-300 rounded-xl focus:outline-none focus:ring-2 focus:ring-indigo-500 bg-white">
                        <option value="">— Tanpa Profile —</option>
                        @foreach($pppoeProfiles as $prof)
                        <option value="{{ $prof->name }}">{{ $prof->name }}</option>
                        @endforeach
                    </select>
                    <p class="text-xs text-gray-400 mt-1">Hanya menampilkan profile PPPoE milik ISP. Untuk paket official, profile baru otomatis disinkronkan ke MikroTik semua reseller.</p>
                </div>
            </div>
            <div class="flex justify-end gap-2 px-6 py-4 border-t border-gray-100">
                <button type="button" onclick="document.getElementById('modal-set-profile').classList.add('hidden')"
                        class="px-4 py-2 text-sm text-gray-600 bg-gray-100 hover:bg-gray-200 rounded-xl">Batal</button>
                <button type="submit" class="px-4 py-2 text-sm font-semibold text-white bg-indigo-600 hover:bg-indigo-700 rounded-xl flex items-center gap-2">
                    <i class="fas fa-check text-xs"></i> Simpan
                </button>
            </div>
        </form>
    </div>
</div>
@endsection
