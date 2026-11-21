@extends('layouts.app')
@section('title', 'IP Pool Reseller')
@section('breadcrumb')<span class="text-gray-400">Kemitraan / Paket / IP Pool</span>@endsection
@section('content')
@php
    // Propagate konteks Perusahaan B di semua form action + filter
    $cParam = request()->query('c') === 'b' ? '?c=b' : '';
    $isB    = $cParam !== '';
@endphp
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
            <h1 class="text-xl font-bold text-gray-800">IP Pool Reseller</h1>
            <p class="text-xs text-gray-500 mt-1">Pool IP milik reseller. Sinkronisasi push ke MikroTik milik reseller terpilih.</p>
        </div>
        <div class="flex gap-2 flex-wrap">
            <form id="pool-sync-form" method="POST" action="{{ route('kemitraan.paket.pool.sync') . $cParam }}" class="flex gap-2"
                  onsubmit="return poolSyncConfirm(this);">
                @csrf
                @if($isB)<input type="hidden" name="c" value="b">@endif
                <select id="pool-sync-reseller" name="reseller_id" class="px-3 py-2 border rounded-lg text-sm bg-white">
                    <option value="">— Semua Reseller —</option>
                    @foreach($resellers as $r)<option value="{{ $r->id }}" @selected($resellerId == $r->id)>{{ $r->name }}</option>@endforeach
                </select>
                <button type="submit" id="pool-sync-btn"
                        class="inline-flex items-center gap-2 px-4 py-2 bg-purple-600 text-white text-sm font-medium rounded-xl hover:bg-purple-700 disabled:opacity-60 disabled:cursor-not-allowed">
                    <i class="fas fa-arrows-rotate"></i> <span id="pool-sync-label">Sync ke MikroTik</span>
                </button>
            </form>
            <button type="button" onclick="document.getElementById('modal-import-pool').classList.remove('hidden')"
                    style="background-color:#d97706;color:#fff;"
                    class="inline-flex items-center gap-2 px-4 py-2 text-sm font-medium rounded-xl hover:opacity-90 transition-opacity">
                <i class="fas fa-file-csv"></i> Import / Export
            </button>
            <button type="button" onclick="openAddPool()" class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700"><i class="fas fa-plus"></i> Tambah</button>
        </div>
    </div>

    {{-- Filter + Search --}}
    <form method="GET" action="{{ route('kemitraan.paket.pool.index') }}" class="bg-white rounded-xl shadow-sm border border-gray-100 p-3 flex flex-wrap gap-2 items-center">
        @if($isB)<input type="hidden" name="c" value="b">@endif
        <div class="flex items-center gap-2 flex-1 min-w-[240px]">
            <i class="fas fa-search text-gray-400 text-xs"></i>
            <input type="text" name="q" value="{{ $search ?? '' }}"
                   placeholder="Cari nama pool / ranges / komentar / reseller…"
                   class="flex-1 px-3 py-1.5 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-purple-400">
        </div>
        <select name="reseller_id" onchange="this.form.submit()" class="px-3 py-1.5 border border-gray-200 rounded-lg text-sm bg-white">
            <option value="">— Semua Reseller —</option>
            @foreach($resellers as $r)<option value="{{ $r->id }}" @selected($resellerId == $r->id)>{{ $r->name }}</option>@endforeach
        </select>
        <select name="per_page" onchange="this.form.submit()" class="px-3 py-1.5 border border-gray-200 rounded-lg text-sm bg-white">
            @foreach([10, 15, 25, 50, 100] as $n)
            <option value="{{ $n }}" @selected(($perPage ?? 15) == $n)>{{ $n }} / halaman</option>
            @endforeach
        </select>
        <button type="submit" class="px-3 py-1.5 bg-purple-600 text-white text-sm rounded-lg hover:bg-purple-700"><i class="fas fa-filter"></i> Filter</button>
        @if(($search ?? '') !== '' || $resellerId)
        <a href="{{ route('kemitraan.paket.pool.index') . $cParam }}" class="px-3 py-1.5 bg-gray-100 text-gray-600 text-sm rounded-lg hover:bg-gray-200">Reset</a>
        @endif
        <span class="text-xs text-gray-400 ml-auto">{{ $pools->total() }} pool ditemukan</span>
    </form>

    {{-- Bulk delete form (always in DOM, hidden) --}}
    <form id="pool-bulk-form" method="POST" action="{{ route('kemitraan.paket.pool.bulk-destroy') . $cParam }}" class="hidden"
          onsubmit="return confirm('Hapus ' + document.querySelectorAll('#pool-bulk-form input[name=\'ids[]\']').length + ' pool reseller terpilih? Akan otomatis dihapus juga dari Mikrotik reseller.')">
        @csrf
        @if($isB)<input type="hidden" name="c" value="b">@endif
    </form>

    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden" x-data="poolBulkSelect({{ $pools->pluck('id')->toJson() }})">
        {{-- Bulk action bar --}}
        <div x-show="selected.length > 0" x-cloak x-transition
             class="flex items-center justify-between px-4 py-2.5 bg-purple-50 border-b border-purple-100">
            <div class="flex items-center gap-3">
                <span class="text-sm font-medium text-purple-700"><span x-text="selected.length"></span> pool dipilih</span>
                <button type="button" @click="selected = []" class="text-xs text-purple-500 hover:text-purple-700 underline">Batal pilih</button>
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
                                   class="w-4 h-4 rounded border-gray-300 text-purple-600 focus:ring-purple-500">
                        </th>
                        <th class="px-4 py-2 text-left">Reseller</th>
                        <th class="px-4 py-2 text-left">Nama</th>
                        <th class="px-4 py-2 text-left">Ranges</th>
                        <th class="px-4 py-2 text-left">Komentar</th>
                        <th class="px-4 py-2 text-center w-28">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    {{-- ISOLIR system pool — read-only, auto push ke semua reseller --}}
                    @if(isset($isolirPool) && $isolirPool)
                    <tr style="background:#fef3c7" title="Pool ISOLIR sistem — otomatis di-sync ke semua MikroTik reseller">
                        <td class="px-3 py-2 text-center text-amber-500"><i class="fas fa-shield-halved" title="Sistem"></i></td>
                        <td class="px-4 py-2 text-xs">
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wide" style="background:#fde68a;color:#92400e">Sistem · Semua Reseller</span>
                        </td>
                        <td class="px-4 py-2 font-mono font-bold text-amber-900">{{ $isolirPool->name }}</td>
                        <td class="px-4 py-2 font-mono text-xs text-amber-900">{{ $isolirPool->ranges }}</td>
                        <td class="px-4 py-2 text-xs text-amber-700">{{ $isolirPool->comment ?? 'Pool isolir sistem — auto-sync ke semua Mikrotik reseller' }}</td>
                        <td class="px-4 py-2 text-center whitespace-nowrap text-amber-400">
                            <i class="fas fa-lock" title="Sistem — tidak bisa diubah dari kemitraan"></i>
                        </td>
                    </tr>
                    @endif
                    @forelse($pools as $p)
                    <tr class="hover:bg-gray-50">
                        <td class="px-3 py-2 text-center">
                            <input type="checkbox" :checked="isSelected({{ $p->id }})"
                                   @change="toggle({{ $p->id }})"
                                   class="w-4 h-4 rounded border-gray-300 text-purple-600 focus:ring-purple-500">
                        </td>
                        <td class="px-4 py-2 text-xs"><span class="px-2 py-0.5 rounded-full bg-blue-100 text-blue-700">{{ $p->reseller?->name ?? '—' }}</span></td>
                        <td class="px-4 py-2 font-mono font-medium">{{ $p->name }}</td>
                        <td class="px-4 py-2 font-mono text-xs">{{ $p->ranges }}</td>
                        <td class="px-4 py-2 text-xs text-gray-500">{{ $p->comment ?? '—' }}</td>
                        <td class="px-4 py-2 text-center whitespace-nowrap">
                            <button type="button" onclick="openEditPool({{ $p->id }})" title="Edit"
                                    class="px-2 py-1 text-xs bg-amber-50 text-amber-700 rounded hover:bg-amber-100"><i class="fas fa-edit"></i></button>
                            <button type="button" onclick="destroyPool({{ $p->id }}, '{{ addslashes($p->name) }}')" title="Hapus"
                                    class="px-2 py-1 text-xs bg-red-50 text-red-600 rounded hover:bg-red-100"><i class="fas fa-trash"></i></button>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="6" class="px-4 py-10 text-center text-gray-400 text-sm">Belum ada IP Pool reseller.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($pools->hasPages())
        <div class="px-4 py-3 border-t border-gray-100">
            {{ $pools->links() }}
        </div>
        @endif
    </div>
</div>

{{-- Hidden single-delete form (created on demand by destroyPool JS) --}}

{{-- ═══ MODAL TAMBAH/EDIT POOL ═══ --}}
<div id="modal-pool" class="hidden fixed inset-0 flex items-center justify-center p-4" style="z-index:9999;background:rgba(0,0,0,0.5)">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-md">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100">
            <h3 id="pool-form-title" class="font-bold text-gray-800"><i class="fas fa-network-wired mr-2 text-purple-600"></i>Tambah IP Pool Reseller</h3>
            <button type="button" onclick="closePool()" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
        </div>
        <form id="pool-form" method="POST" action="{{ route('kemitraan.paket.pool.store') . $cParam }}" class="p-6 space-y-4">
            @csrf
            @if($isB)<input type="hidden" name="c" value="b">@endif
            <span id="pool-method"></span>

            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Reseller <span class="text-red-500">*</span></label>
                <select name="reseller_id" id="fp_reseller" required
                        class="w-full px-3 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-purple-500 bg-white">
                    <option value="">— Pilih Reseller —</option>
                    @foreach($resellers as $r)<option value="{{ $r->id }}">{{ $r->name }}</option>@endforeach
                </select>
            </div>

            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Nama Pool <span class="text-red-500">*</span></label>
                <input type="text" name="name" id="fp_name" required class="w-full px-3 py-2.5 border border-gray-300 rounded-xl text-sm font-mono focus:outline-none focus:ring-2 focus:ring-purple-500" placeholder="Contoh: pool-pppoe">
                <p class="text-xs text-gray-400 mt-1">Nama ini dipakai di kolom Remote Pool pada Profile PPPoE reseller.</p>
            </div>
            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Ranges <span class="text-red-500">*</span></label>
                <input type="text" name="ranges" id="fp_ranges" required class="w-full px-3 py-2.5 border border-gray-300 rounded-xl text-sm font-mono focus:outline-none focus:ring-2 focus:ring-purple-500" placeholder="Contoh: 192.168.100.2-192.168.100.254">
                <p class="text-xs text-gray-400 mt-1">Format: <span class="font-mono">x.x.x.x-x.x.x.x</span> atau <span class="font-mono">x.x.x.x/24</span></p>
            </div>
            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Komentar</label>
                <input type="text" name="comment" id="fp_comment" class="w-full px-3 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-purple-500" placeholder="Keterangan opsional">
            </div>
            <p class="text-xs text-gray-400 flex items-center gap-1.5"><i class="fas fa-info-circle text-purple-400"></i> Pool akan otomatis disinkron ke <b>semua MikroTik aktif</b> milik reseller saat disimpan.</p>
            <div class="flex justify-end gap-2 pt-1">
                <button type="button" onclick="closePool()" class="px-4 py-2 text-sm text-gray-600 border border-gray-200 rounded-xl hover:bg-gray-50">Batal</button>
                <button type="submit" class="px-5 py-2 text-sm rounded-xl font-semibold text-white bg-purple-600 hover:opacity-90">
                    <i class="fas fa-save mr-1"></i><span id="pool-submit-label">Simpan Pool</span>
                </button>
            </div>
        </form>
    </div>
</div>

{{-- ═══ MODAL IMPORT / EXPORT IP POOL RESELLER ═══ --}}
<div id="modal-import-pool" class="hidden fixed inset-0 flex items-center justify-center p-4" style="z-index:10000;background:rgba(0,0,0,0.5)">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-lg">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100">
            <h3 class="font-bold text-gray-800"><i class="fas fa-file-csv mr-2 text-amber-500"></i>Import / Export IP Pool Reseller</h3>
            <button type="button" onclick="document.getElementById('modal-import-pool').classList.add('hidden')"
                    class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
        </div>
        <div class="p-6 space-y-5">
            {{-- Download template --}}
            <div class="bg-gray-50 border border-gray-200 rounded-xl p-4 space-y-3">
                <p class="text-sm font-semibold text-gray-700"><i class="fas fa-download mr-1.5 text-gray-500"></i>Unduh Template</p>
                <a href="{{ route('kemitraan.paket.pool.template') . $cParam }}"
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
            <form method="POST" action="{{ route('kemitraan.paket.pool.import') . $cParam }}" enctype="multipart/form-data" class="space-y-3">
                @csrf
                @if($isB)<input type="hidden" name="c" value="b">@endif
                <p class="text-sm font-semibold text-gray-700"><i class="fas fa-upload mr-1.5 text-gray-500"></i>Import dari File</p>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Reseller <span class="text-red-500">*</span></label>
                    <select name="reseller_id" required class="w-full px-3 py-2 border border-gray-300 rounded-xl text-sm bg-white focus:outline-none focus:ring-2 focus:ring-purple-400">
                        <option value="">— Pilih Reseller —</option>
                        @foreach($resellers as $r)
                        <option value="{{ $r->id }}" @selected($resellerId == $r->id)>{{ $r->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="bg-amber-50 border border-amber-200 rounded-xl p-3 text-xs text-amber-800 space-y-1">
                    <ul class="list-disc list-inside space-y-0.5">
                        <li>Kolom <strong>name</strong> dan <strong>ranges</strong> wajib diisi.</li>
                        <li>Jika nama pool sudah ada untuk reseller ini, data akan <strong>diperbarui</strong>.</li>
                        <li>Setelah import, pool otomatis disinkronkan ke MikroTik reseller.</li>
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

@push('scripts')
<script>
// Native onsubmit handler — return false batalkan submit. Disable button setelah confirm.
function poolSyncConfirm(form) {
    const sel = form.querySelector('[name="reseller_id"]');
    const target = sel && sel.value
        ? 'reseller "' + sel.options[sel.selectedIndex].text + '"'
        : 'SEMUA reseller aktif';
    if (!confirm('Push IP Pool + ISOLIR ke MikroTik ' + target + '?\n\nProses bisa memakan beberapa detik per Mikrotik.')) {
        return false;
    }
    const btn = document.getElementById('pool-sync-btn');
    const lbl = document.getElementById('pool-sync-label');
    if (btn) btn.disabled = true;
    if (lbl) lbl.textContent = 'Sync...';
    return true; // lanjutkan submit native
}
const POOLS = @json($pools->getCollection()->keyBy('id'));
const POOL_ROUTES = {
    store: '{{ route('kemitraan.paket.pool.store') . $cParam }}',
    @foreach($pools as $p){{ $p->id }}: '{{ route('kemitraan.paket.pool.update', $p) . $cParam }}',@endforeach
};
const POOL_DESTROY_URLS = {
    @foreach($pools as $p){{ $p->id }}: '{{ route('kemitraan.paket.pool.destroy', $p) . $cParam }}',@endforeach
};
const POOL_CSRF = '{{ csrf_token() }}';
const POOL_IS_B = {{ $isB ? 'true' : 'false' }};

function openAddPool() {
    document.getElementById('pool-form-title').innerHTML = '<i class="fas fa-network-wired mr-2 text-purple-600"></i>Tambah IP Pool Reseller';
    document.getElementById('pool-submit-label').textContent = 'Simpan Pool';
    document.getElementById('pool-form').action = POOL_ROUTES.store;
    document.getElementById('pool-method').innerHTML = '';
    document.getElementById('fp_reseller').value = '';
    document.getElementById('fp_name').value     = '';
    document.getElementById('fp_ranges').value   = '';
    document.getElementById('fp_comment').value  = '';
    document.getElementById('modal-pool').classList.remove('hidden');
}
function openEditPool(id) {
    const p = POOLS[id]; if (!p) return;
    document.getElementById('pool-form-title').innerHTML = '<i class="fas fa-edit mr-2 text-purple-600"></i>Edit IP Pool';
    document.getElementById('pool-submit-label').textContent = 'Simpan Perubahan';
    document.getElementById('pool-form').action = POOL_ROUTES[id];
    document.getElementById('pool-method').innerHTML = '<input type="hidden" name="_method" value="PUT">';
    document.getElementById('fp_reseller').value = p.reseller_id ?? '';
    document.getElementById('fp_name').value     = p.name || '';
    document.getElementById('fp_ranges').value   = p.ranges || '';
    document.getElementById('fp_comment').value  = p.comment || '';
    document.getElementById('modal-pool').classList.remove('hidden');
}
function closePool() { document.getElementById('modal-pool').classList.add('hidden'); }

function destroyPool(id, name) {
    if (!confirm('Hapus pool ' + name + '?\n\nAkan dihapus juga dari MikroTik milik reseller.')) return;
    const url = POOL_DESTROY_URLS[id];
    if (!url) { alert('Route hapus tidak ditemukan untuk pool #' + id); return; }
    const f = document.createElement('form');
    f.method = 'POST';
    f.action = url;
    const fields = [['_token', POOL_CSRF], ['_method', 'DELETE']];
    if (POOL_IS_B) fields.push(['c', 'b']);
    fields.forEach(([n, v]) => {
        const i = document.createElement('input');
        i.type = 'hidden'; i.name = n; i.value = v;
        f.appendChild(i);
    });
    document.body.appendChild(f);
    f.submit();
}

function poolBulkSelect(allIds) {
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
            const form = document.getElementById('pool-bulk-form');
            form.querySelectorAll('input[name="ids[]"]').forEach(el => el.remove());
            this.selected.forEach(id => {
                const inp = document.createElement('input');
                inp.type = 'hidden';
                inp.name = 'ids[]';
                inp.value = String(id);
                form.appendChild(inp);
            });
            form.submit();
        }
    };
}
</script>
@endpush
@endsection
