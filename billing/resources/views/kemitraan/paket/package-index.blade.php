@extends('layouts.app')
@section('title', 'Paket Internet Reseller')
@section('breadcrumb')<span class="text-gray-400">Kemitraan / Paket / Paket Internet</span>@endsection
@section('content')
<div class="space-y-4">
    @if(session('success'))<div class="px-4 py-2.5 bg-green-50 border border-green-200 text-green-700 text-sm rounded-xl">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="px-4 py-2.5 bg-red-50 border border-red-200 text-red-700 text-sm rounded-xl">{{ session('error') }}</div>@endif

    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-xl font-bold text-gray-800">Paket Internet Reseller</h1>
            <p class="text-xs text-gray-500 mt-1">Paket milik reseller — tidak tampil di Paket Internet utama admin.</p>
        </div>
        <div class="flex items-center gap-2 flex-wrap">
            <button type="button" onclick="document.getElementById('modal-import-pkg').classList.remove('hidden')"
                    style="background-color:#d97706;color:#fff;"
                    class="inline-flex items-center gap-2 px-4 py-2 text-sm font-medium rounded-xl hover:opacity-90 transition-opacity">
                <i class="fas fa-file-csv"></i> Import / Export
            </button>
            <button type="button" onclick="openAddPackage()" class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700"><i class="fas fa-plus"></i> Tambah</button>
        </div>
    </div>

    {{-- Filter + Search --}}
    <form method="GET" action="{{ route('kemitraan.paket.package.index') }}" class="bg-white rounded-xl shadow-sm border border-gray-100 p-3 flex flex-wrap gap-2 items-center">
        <div class="flex items-center gap-2 flex-1 min-w-[240px]">
            <i class="fas fa-search text-gray-400 text-xs"></i>
            <input type="text" name="q" value="{{ $search ?? '' }}"
                   placeholder="Cari nama / deskripsi / speed / profile / reseller…"
                   class="flex-1 px-3 py-1.5 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-400">
        </div>
        <select name="reseller_id" onchange="this.form.submit()" class="px-3 py-1.5 border border-gray-200 rounded-lg text-sm bg-white">
            <option value="">— Semua Reseller —</option>
            @foreach($resellers as $r)<option value="{{ $r->id }}" @selected($resellerId == $r->id)>{{ $r->name }}</option>@endforeach
        </select>
        <select name="type" onchange="this.form.submit()" class="px-3 py-1.5 border border-gray-200 rounded-lg text-sm bg-white">
            <option value="">— Semua Tipe —</option>
            <option value="pppoe"   @selected(($type ?? '') === 'pppoe')>PPPoE</option>
            <option value="static"  @selected(($type ?? '') === 'static')>Static IP</option>
            <option value="hotspot" @selected(($type ?? '') === 'hotspot')>Hotspot</option>
        </select>
        <select name="status" onchange="this.form.submit()" class="px-3 py-1.5 border border-gray-200 rounded-lg text-sm bg-white">
            <option value="">— Semua Status —</option>
            <option value="active"   @selected(($status ?? '') === 'active')>Aktif</option>
            <option value="inactive" @selected(($status ?? '') === 'inactive')>Nonaktif</option>
        </select>
        <select name="per_page" onchange="this.form.submit()" class="px-3 py-1.5 border border-gray-200 rounded-lg text-sm bg-white">
            @foreach([10, 25, 50, 100] as $n)
            <option value="{{ $n }}" @selected(($perPage ?? 10) == $n)>{{ $n }} / halaman</option>
            @endforeach
        </select>
        <button type="submit" class="px-3 py-1.5 bg-blue-600 text-white text-sm rounded-lg hover:bg-blue-700"><i class="fas fa-filter"></i> Filter</button>
        @if(($search ?? '') !== '' || $resellerId || ($status ?? '') !== '' || ($type ?? '') !== '')
        <a href="{{ route('kemitraan.paket.package.index') }}" class="px-3 py-1.5 bg-gray-100 text-gray-600 text-sm rounded-lg hover:bg-gray-200">Reset</a>
        @endif
        <span class="text-xs text-gray-400 ml-auto">{{ $packages->total() }} paket ditemukan</span>
    </form>

    <form id="pkg-bulk-form" method="POST" action="{{ route('kemitraan.paket.package.bulk-delete') }}"
          onsubmit="return confirmBulkDelete()">
        @csrf
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
            <div id="pkg-bulk-toolbar" class="hidden px-4 py-2 bg-amber-50 border-b border-amber-200 flex items-center justify-between">
                <span class="text-xs text-amber-800"><b id="pkg-bulk-count">0</b> paket dipilih</span>
                <button type="submit" class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-red-600 text-white text-xs font-medium rounded-lg hover:bg-red-700">
                    <i class="fas fa-trash"></i> Hapus Terpilih
                </button>
            </div>
            <div class="overflow-x-auto"><table class="w-full text-sm">
                <thead class="bg-gray-50 text-gray-500 text-xs uppercase"><tr>
                    <th class="px-3 py-2 w-8"><input type="checkbox" id="pkg-check-all" class="w-4 h-4 rounded border-gray-300"></th>
                    <th class="px-4 py-2 text-left">Reseller</th>
                    <th class="px-4 py-2 text-left">Nama</th>
                    <th class="px-4 py-2 text-left">Tipe</th>
                    <th class="px-4 py-2 text-left">Speed</th>
                    <th class="px-4 py-2 text-right">Harga</th>
                    <th class="px-4 py-2 text-left">MK Profile</th>
                    <th class="px-4 py-2 text-center">Pelanggan</th>
                    <th class="px-4 py-2 text-center">Aksi</th>
                </tr></thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($packages as $p)
                    <tr class="hover:bg-gray-50">
                        <td class="px-3 py-2"><input type="checkbox" name="ids[]" value="{{ $p->id }}" class="pkg-row-check w-4 h-4 rounded border-gray-300"></td>
                        <td class="px-4 py-2 text-xs"><span class="px-2 py-0.5 rounded-full bg-blue-100 text-blue-700">{{ $p->reseller?->name ?? '—' }}</span></td>
                        <td class="px-4 py-2 font-medium">
                            {{ $p->name }}
                            @if($p->is_hidden)
                            <span class="ml-1 inline-flex items-center gap-1 px-1.5 py-0.5 text-[9px] font-semibold rounded bg-amber-100 text-amber-700 border border-amber-200" title="Disembunyikan dari pemilihan pelanggan baru">
                                <i class="fas fa-eye-slash text-[8px]"></i> Hidden
                            </span>
                            @endif
                            @if($p->description)<div class="text-[10px] text-gray-400">{{ $p->description }}</div>@endif
                        </td>
                        <td class="px-4 py-2 text-xs"><span class="px-2 py-0.5 rounded-full bg-gray-100 text-gray-700">{{ strtoupper($p->type ?? '—') }}</span></td>
                        <td class="px-4 py-2 text-xs text-gray-600 font-mono">{{ $p->speed_limit ?: '—' }}</td>
                        <td class="px-4 py-2 text-right font-mono">Rp {{ number_format($p->price, 0, ',', '.') }}<div class="text-[10px] text-gray-400">/{{ $p->billing_cycle }} bln</div></td>
                        <td class="px-4 py-2 font-mono text-xs">{{ $p->mikrotik_profile ?? '—' }}</td>
                        <td class="px-4 py-2 text-center text-xs">{{ $p->customers_count }}</td>
                        <td class="px-4 py-2 text-center whitespace-nowrap">
                            <a href="{{ route('kemitraan.paket.package.show', $p) }}"
                               class="inline-block px-2 py-1 text-xs bg-blue-50 text-blue-700 rounded hover:bg-blue-100" title="Detail"><i class="fas fa-eye"></i></a>
                            <button type="button" onclick="openEditPackage({{ $p->id }})" class="px-2 py-1 text-xs bg-amber-50 text-amber-700 rounded" title="Edit"><i class="fas fa-edit"></i></button>
                            <button type="button" onclick="deleteSinglePackage({{ $p->id }}, '{{ addslashes($p->name) }}', {{ $p->customers_count }})"
                                    class="px-2 py-1 text-xs bg-red-50 text-red-600 rounded" title="Hapus"><i class="fas fa-trash"></i></button>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="9" class="px-4 py-10 text-center text-gray-400 text-sm">Belum ada paket reseller.</td></tr>
                    @endforelse
                </tbody>
            </table></div>

            @if($packages->hasPages())
            <div class="px-4 py-3 border-t border-gray-100">
                {{ $packages->links() }}
            </div>
            @endif
        </div>
    </form>

    {{-- Hidden form untuk delete single (dengan CSRF & DELETE method) --}}
    <form id="pkg-single-delete-form" method="POST" class="hidden">@csrf @method('DELETE')</form>
</div>

{{-- ═══ MODAL TAMBAH/EDIT PAKET ═══ --}}
<div id="modal-package" class="hidden fixed inset-0 flex items-center justify-center p-4" style="z-index:9999;background:rgba(0,0,0,0.5)">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-2xl max-h-[92vh] flex flex-col">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100">
            <h3 id="pkg-form-title" class="font-bold text-gray-800"><i class="fas fa-box mr-2 text-blue-600"></i>Tambah Paket Internet Reseller</h3>
            <button onclick="closePackage()" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
        </div>
        <form id="package-form" method="POST" action="{{ route('kemitraan.paket.package.store') }}" class="overflow-y-auto p-6 space-y-5">
            @csrf
            <span id="pkg-method"></span>

            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Reseller <span class="text-red-500">*</span></label>
                <select name="reseller_id" id="pkg_reseller" required onchange="filterPackageProfiles()"
                        class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                    <option value="">— Pilih Reseller —</option>
                    @foreach($resellers as $r)<option value="{{ $r->id }}">{{ $r->name }}</option>@endforeach
                </select>
            </div>

            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Nama Paket <span class="text-red-500">*</span></label>
                <input type="text" name="name" id="pkg_name" required class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500" placeholder="contoh: Paket Home 20Mbps">
            </div>

            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Deskripsi</label>
                <textarea name="description" id="pkg_description" rows="2" class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500" placeholder="Deskripsi singkat paket (opsional)"></textarea>
            </div>

            <div class="grid grid-cols-2 gap-5">
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1.5">Tipe Koneksi <span class="text-red-500">*</span></label>
                    <select name="type" id="pkg_type" required class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                        <option value="pppoe">PPPoE</option>
                        <option value="static">Static IP</option>
                        <option value="hotspot">Hotspot</option>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1.5">Siklus Billing (bulan) <span class="text-red-500">*</span></label>
                    <input type="number" name="billing_cycle" id="pkg_billing_cycle" value="1" min="1" required class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
            </div>

            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Harga (Rp) <span class="text-red-500">*</span></label>
                <div class="relative">
                    <span class="absolute left-4 top-1/2 -translate-y-1/2 text-gray-400 text-sm font-medium">Rp</span>
                    <input type="number" name="price" id="pkg_price" min="0" step="1000" required class="w-full pl-10 pr-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500" placeholder="200000">
                </div>
            </div>

            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Mikrotik Profile PPPoE</label>
                <select name="mikrotik_profile" id="pkg_mikrotik_profile" class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white font-mono">
                    <option value="">-- Tidak Ada / Pilih Profile --</option>
                </select>
                <p class="text-xs text-gray-400 mt-1">Profile difilter sesuai reseller terpilih. Pastikan nama match profile di MikroTik reseller.</p>
            </div>

            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Limit / Keterangan Kecepatan <span class="text-gray-400 font-normal text-xs ml-1">(opsional)</span></label>
                <input type="text" name="speed_limit" id="pkg_speed_limit" placeholder="Contoh: Up to 50 Mbps" class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>

            <div class="flex items-center gap-3 p-3 bg-gray-50 rounded-xl">
                <input type="checkbox" name="is_active" id="pkg_is_active" value="1" class="w-4 h-4 text-blue-600 rounded" checked>
                <label for="pkg_is_active" class="text-sm font-medium text-gray-700">Paket Aktif</label>
            </div>
            <div class="flex items-start gap-3 p-3 bg-amber-50 border border-amber-200 rounded-xl">
                <input type="checkbox" name="is_hidden" id="pkg_is_hidden" value="1" class="w-4 h-4 mt-0.5 text-amber-600 rounded">
                <div>
                    <label for="pkg_is_hidden" class="text-sm font-medium text-amber-800 cursor-pointer">Sembunyikan dari pemilihan</label>
                    <p class="text-xs text-amber-700 mt-0.5">Paket tidak muncul saat tambah/edit pelanggan (admin & reseller), tapi tetap berjalan untuk pelanggan lama yang sudah memakai paket ini.</p>
                </div>
            </div>

            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="closePackage()" class="px-4 py-2 text-sm text-gray-600 border border-gray-200 rounded-xl hover:bg-gray-50">Batal</button>
                <button type="submit" class="px-5 py-2 text-sm rounded-xl font-semibold text-white bg-blue-600 hover:opacity-90">
                    <i class="fas fa-save mr-1"></i><span id="pkg-submit-label">Simpan</span>
                </button>
            </div>
        </form>
    </div>
</div>

@push('scripts')
@php
    $allProfilesJs = $pppoeProfiles->map(fn($p) => [
        'id'              => $p->id,
        'name'            => $p->name,
        'reseller_id'     => $p->reseller_id,
        'rate_limit_up'   => $p->rate_limit_up,
        'rate_limit_down' => $p->rate_limit_down,
    ])->values();
@endphp
<script>
const PACKAGES = @json($packages->getCollection()->keyBy('id'));
const ALL_PROFILES = @json($allProfilesJs);
const PKG_ROUTES = {
    store: '{{ route('kemitraan.paket.package.store') }}',
    @foreach($packages as $p){{ $p->id }}: '{{ route('kemitraan.paket.package.update', $p) }}',@endforeach
};
const PKG_DELETE_URL = (id) => '{{ url('kemitraan/paket/internet') }}/' + id;

// ─── Bulk delete handlers ────────────────────────────────────────────────
function updatePkgBulkToolbar() {
    const checked = document.querySelectorAll('.pkg-row-check:checked');
    const tb = document.getElementById('pkg-bulk-toolbar');
    const cn = document.getElementById('pkg-bulk-count');
    if (!tb) return;
    if (checked.length === 0) {
        tb.classList.add('hidden');
    } else {
        tb.classList.remove('hidden');
        if (cn) cn.textContent = checked.length;
    }
}
document.addEventListener('DOMContentLoaded', () => {
    const checkAll = document.getElementById('pkg-check-all');
    if (checkAll) checkAll.addEventListener('change', () => {
        document.querySelectorAll('.pkg-row-check').forEach(cb => cb.checked = checkAll.checked);
        updatePkgBulkToolbar();
    });
    document.querySelectorAll('.pkg-row-check').forEach(cb => cb.addEventListener('change', updatePkgBulkToolbar));
});
function confirmBulkDelete() {
    const n = document.querySelectorAll('.pkg-row-check:checked').length;
    if (n === 0) { alert('Tidak ada paket yang dipilih.'); return false; }
    return confirm(`Hapus ${n} paket terpilih? Paket yang sedang dipakai pelanggan/invoice/prospek akan ditolak.`);
}
function deleteSinglePackage(id, name, customerCount) {
    let msg = `Hapus paket ${name}?`;
    if (customerCount > 0) msg = `Paket ${name} masih dipakai oleh ${customerCount} pelanggan — tidak bisa dihapus.\n\nLanjutkan tetap? (akan ditolak)`;
    if (!confirm(msg)) return;
    const f = document.getElementById('pkg-single-delete-form');
    f.action = PKG_DELETE_URL(id);
    f.submit();
}
function setVal(id, v) { const el = document.getElementById(id); if (el) el.value = v ?? ''; }
function setChk(id, v) { const el = document.getElementById(id); if (el) el.checked = !!v; }
function filterPackageProfiles(selectedProfileName) {
    const resellerId = String(document.getElementById('pkg_reseller').value || '');
    const sel = document.getElementById('pkg_mikrotik_profile');
    sel.innerHTML = '<option value="">-- Tidak Ada / Pilih Profile --</option>';
    ALL_PROFILES.filter(p => String(p.reseller_id) === resellerId).forEach(p => {
        const opt = document.createElement('option');
        opt.value = p.name;
        opt.textContent = `${p.name} — ↑${p.rate_limit_up} / ↓${p.rate_limit_down}`;
        if (selectedProfileName && p.name === selectedProfileName) opt.selected = true;
        sel.appendChild(opt);
    });
}
function openAddPackage() {
    document.getElementById('pkg-form-title').innerHTML = '<i class="fas fa-box mr-2 text-blue-600"></i>Tambah Paket Reseller';
    document.getElementById('pkg-submit-label').textContent = 'Simpan';
    document.getElementById('package-form').action = PKG_ROUTES.store;
    document.getElementById('pkg-method').innerHTML = '';
    ['pkg_reseller','pkg_name','pkg_description','pkg_price','pkg_speed_limit'].forEach(id => setVal(id, ''));
    setVal('pkg_billing_cycle', '1');
    document.getElementById('pkg_type').value = 'pppoe';
    setChk('pkg_is_active', true);
    setChk('pkg_is_hidden', false);
    filterPackageProfiles();
    document.getElementById('modal-package').classList.remove('hidden');
}
function openEditPackage(id) {
    const p = PACKAGES[id]; if (!p) return;
    document.getElementById('pkg-form-title').innerHTML = '<i class="fas fa-edit mr-2 text-blue-600"></i>Edit Paket';
    document.getElementById('pkg-submit-label').textContent = 'Simpan Perubahan';
    document.getElementById('package-form').action = PKG_ROUTES[id];
    document.getElementById('pkg-method').innerHTML = '<input type="hidden" name="_method" value="PUT">';
    setVal('pkg_reseller', p.reseller_id);
    setVal('pkg_name', p.name);
    setVal('pkg_description', p.description);
    document.getElementById('pkg_type').value = p.type || 'pppoe';
    setVal('pkg_billing_cycle', p.billing_cycle || 1);
    setVal('pkg_price', p.price);
    setVal('pkg_speed_limit', p.speed_limit || '');
    setChk('pkg_is_active', !!p.is_active);
    setChk('pkg_is_hidden', !!p.is_hidden);
    filterPackageProfiles(p.mikrotik_profile);
    document.getElementById('modal-package').classList.remove('hidden');
}
function closePackage() { document.getElementById('modal-package').classList.add('hidden'); }
</script>
@endpush

{{-- ═══ MODAL IMPORT / EXPORT PAKET RESELLER ═══ --}}
<div id="modal-import-pkg" class="hidden fixed inset-0 flex items-center justify-center p-4" style="z-index:10000;background:rgba(0,0,0,0.5)">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-lg">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100">
            <h3 class="font-bold text-gray-800"><i class="fas fa-file-csv mr-2 text-amber-500"></i>Import / Export Paket Reseller</h3>
            <button type="button" onclick="document.getElementById('modal-import-pkg').classList.add('hidden')" class="text-gray-400 hover:text-gray-600">
                <i class="fas fa-times"></i>
            </button>
        </div>
        <div class="p-6 space-y-5">
            {{-- Download template/data --}}
            <div class="bg-gray-50 border border-gray-200 rounded-xl p-4 space-y-3">
                <p class="text-sm font-semibold text-gray-700"><i class="fas fa-download mr-1.5 text-gray-500"></i>Download Template</p>
                <form method="GET" action="{{ route('kemitraan.paket.package.template') }}" class="space-y-2">
                    <label class="block text-xs font-medium text-gray-600">Reseller (opsional — kosongkan untuk template multi-reseller)</label>
                    <select name="reseller_id" class="w-full px-3 py-2 border border-gray-300 rounded-xl text-sm bg-white focus:outline-none focus:ring-2 focus:ring-blue-400">
                        <option value="">— Multi-reseller (kolom reseller wajib di file) —</option>
                        @foreach($resellers as $r)
                        <option value="{{ $r->id }}" @selected($resellerId == $r->id)>{{ $r->name }} (export data existing)</option>
                        @endforeach
                    </select>
                    <button type="submit"
                            class="w-full flex items-center justify-center gap-2 px-4 py-2.5 bg-blue-600 text-white text-sm font-semibold rounded-xl hover:bg-blue-700 transition-colors">
                        <i class="fas fa-file-arrow-down"></i> Download Template / Data
                    </button>
                </form>
            </div>
            {{-- Upload import --}}
            <form method="POST" action="{{ route('kemitraan.paket.package.import') }}" enctype="multipart/form-data" class="space-y-3">
                @csrf
                <p class="text-sm font-semibold text-gray-700"><i class="fas fa-upload mr-1.5 text-gray-500"></i>Import dari File</p>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Reseller Target (opsional)</label>
                    <select name="reseller_id" class="w-full px-3 py-2 border border-gray-300 rounded-xl text-sm bg-white focus:outline-none focus:ring-2 focus:ring-amber-400">
                        <option value="">— Multi-reseller (baca dari kolom "reseller" tiap baris) —</option>
                        @foreach($resellers as $r)
                        <option value="{{ $r->id }}">{{ $r->name }} (semua baris ke reseller ini)</option>
                        @endforeach
                    </select>
                </div>
                <div class="bg-amber-50 border border-amber-200 rounded-xl p-3 text-xs text-amber-800 space-y-1">
                    <ul class="list-disc list-inside space-y-0.5">
                        <li>Pilih reseller di dropdown → semua baris di-assign ke reseller itu.</li>
                        <li>Tidak pilih → wajib ada kolom <strong>reseller</strong> di tiap baris.</li>
                        <li>Paket dengan nama yang sudah ada (per reseller) akan dilewati.</li>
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
@endsection
