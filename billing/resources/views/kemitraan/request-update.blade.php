@extends('layouts.app')
@section('title', 'Request Update')
@section('breadcrumb')
<a href="#" class="text-gray-400 hover:text-gray-600"><i class="fas fa-handshake mr-1"></i> Kemitraan</a>
<span class="mx-1 text-gray-300">/</span>
<span class="text-gray-700">Request Update</span>
@endsection

@section('content')
<div class="space-y-4">
    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Request Update</h1>
            <p class="text-gray-500 text-sm mt-1">Permintaan tambah/ubah data pelanggan dari reseller.</p>
        </div>
    </div>

    @if(session('success'))<div class="bg-green-50 border border-green-200 text-green-700 px-4 py-2.5 rounded-xl text-sm">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="bg-red-50 border border-red-200 text-red-700 px-4 py-2.5 rounded-xl text-sm">{{ session('error') }}</div>@endif

    {{-- Stats --}}
    <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
        <div class="bg-white rounded-xl border border-gray-200 p-4">
            <p class="text-xs text-gray-400 mb-1">Total</p>
            <p class="text-xl font-bold text-gray-800">{{ $stats['total'] }}</p>
        </div>
        <div class="bg-white rounded-xl border border-amber-200 p-4">
            <p class="text-xs text-amber-500 mb-1">Menunggu</p>
            <p class="text-xl font-bold text-amber-700">{{ $stats['pending'] }}</p>
        </div>
        <div class="bg-white rounded-xl border border-emerald-200 p-4">
            <p class="text-xs text-emerald-500 mb-1">Disetujui</p>
            <p class="text-xl font-bold text-emerald-700">{{ $stats['approved'] }}</p>
        </div>
        <div class="bg-white rounded-xl border border-red-200 p-4">
            <p class="text-xs text-red-500 mb-1">Ditolak</p>
            <p class="text-xl font-bold text-red-700">{{ $stats['rejected'] }}</p>
        </div>
    </div>

    {{-- Filter (compact 1-baris di desktop, wrap di mobile) --}}
    <form method="GET" action="{{ route('kemitraan.request-update') }}" class="bg-white rounded-xl border border-gray-200 p-2.5 flex items-center gap-2 flex-wrap">
        <div class="relative flex-1 min-w-[180px]">
            <i class="fas fa-magnifying-glass absolute left-2.5 top-1/2 -translate-y-1/2 text-gray-400 text-xs"></i>
            <input type="text" name="q" value="{{ request('q') }}" placeholder="Cari reseller, pelanggan, atau data…"
                   class="w-full pl-7 pr-2 py-1.5 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
        </div>

        <select name="reseller_id" title="Reseller" class="shrink-0 px-2 py-1.5 border border-gray-300 rounded-lg text-sm bg-white focus:outline-none focus:ring-2 focus:ring-blue-500 max-w-[150px]">
            <option value="">Semua Reseller</option>
            @foreach($resellers as $rs)
            <option value="{{ $rs->id }}" @selected((int) request('reseller_id') === $rs->id)>{{ $rs->name }}</option>
            @endforeach
        </select>

        <select name="type" title="Jenis Request" class="shrink-0 px-2 py-1.5 border border-gray-300 rounded-lg text-sm bg-white focus:outline-none focus:ring-2 focus:ring-blue-500 max-w-[180px]">
            <option value="">Semua Jenis</option>
            <option value="create"              @selected(request('type')==='create')>Tambah Pelanggan</option>
            <option value="update"              @selected(request('type')==='update')>Edit Data</option>
            <option value="technical"           @selected(request('type')==='technical')>Edit Data Teknis</option>
            <option value="field_photos"        @selected(request('type')==='field_photos')>Foto Lapangan</option>
            <option value="set_off"             @selected(request('type')==='set_off')>Off Sementara</option>
            <option value="unset_off"           @selected(request('type')==='unset_off')>Aktif dari Off</option>
            <option value="set_inactive"        @selected(request('type')==='set_inactive')>Off Permanen</option>
            <option value="set_active"          @selected(request('type')==='set_active')>Aktif dari Nonaktif</option>
            <option value="install_ticket"      @selected(request('type')==='install_ticket')>Tiket Pemasangan</option>
            <option value="invoice_set_pending" @selected(request('type')==='invoice_set_pending')>Pending Jatuh Tempo</option>
        </select>

        <select name="status" title="Status" class="shrink-0 px-2 py-1.5 border border-gray-300 rounded-lg text-sm bg-white focus:outline-none focus:ring-2 focus:ring-blue-500">
            <option value="">Semua Status</option>
            <option value="pending"  @selected(request('status')==='pending')>Menunggu</option>
            <option value="approved" @selected(request('status')==='approved')>Disetujui</option>
            <option value="rejected" @selected(request('status')==='rejected')>Ditolak</option>
        </select>

        <input type="date" name="from" value="{{ request('from') }}" title="Dari tanggal"
               class="shrink-0 px-2 py-1.5 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 w-[140px]">
        <input type="date" name="to" value="{{ request('to') }}" title="Sampai tanggal"
               class="shrink-0 px-2 py-1.5 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 w-[140px]">

        <select name="per_page" onchange="this.form.submit()" title="Per halaman"
                class="shrink-0 px-2 py-1.5 border border-gray-300 rounded-lg text-sm bg-white focus:outline-none focus:ring-2 focus:ring-blue-500">
            @foreach([10, 25, 50, 100] as $pp)
            <option value="{{ $pp }}" @selected((int) request('per_page', 10) === $pp)>{{ $pp }}/hal</option>
            @endforeach
        </select>

        <button class="shrink-0 px-3 py-1.5 bg-blue-600 text-white text-sm rounded-lg hover:bg-blue-700" title="Terapkan filter">
            <i class="fas fa-filter"></i>
        </button>

        @if(request()->hasAny(['q','status','type','reseller_id','from','to']))
        <a href="{{ route('kemitraan.request-update') }}" class="shrink-0 px-3 py-1.5 text-gray-500 text-sm hover:text-gray-700 border border-gray-200 rounded-lg" title="Reset filter">
            <i class="fas fa-rotate-left"></i>
        </a>
        @endif
    </form>

    {{-- Tabel --}}
    <form id="form-bulk" method="POST" action="{{ route('kemitraan.request-update.bulk-destroy') }}"
          onsubmit="return confirmBulkDelete()" class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
        @csrf

        @if($requests->isEmpty())
        <div class="py-16 text-center">
            <i class="fas fa-clipboard-check text-4xl text-gray-200 mb-3 block"></i>
            <p class="text-gray-400 text-sm">Belum ada permintaan.</p>
        </div>
        @else
        {{-- Bulk action bar (muncul saat ada selection) --}}
        <div id="bulk-bar" class="hidden px-4 py-2.5 bg-blue-50 border-b border-blue-200 flex items-center justify-between gap-3 flex-wrap">
            <p class="text-sm text-blue-800">
                <i class="fas fa-check-double mr-1"></i>
                <span id="bulk-count">0</span> request terpilih
            </p>
            <div class="flex items-center gap-2">
                <button type="button" onclick="clearBulkSelection()"
                        class="px-3 py-1.5 text-xs text-blue-700 hover:bg-blue-100 rounded-lg">
                    Batal
                </button>
                <button type="submit"
                        class="px-3 py-1.5 text-xs font-medium rounded-lg bg-red-600 text-white hover:bg-red-700">
                    <i class="fas fa-trash mr-1"></i> Hapus Terpilih
                </button>
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="border-b border-gray-200 bg-gray-50">
                        <th class="px-4 py-3 w-10">
                            <input type="checkbox" id="check-all" onchange="toggleAllBulk(this)"
                                   class="w-4 h-4 rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                        </th>
                        <th class="text-left px-4 py-3 font-medium text-gray-500 text-xs uppercase">Tanggal</th>
                        <th class="text-left px-4 py-3 font-medium text-gray-500 text-xs uppercase">Reseller</th>
                        <th class="text-left px-4 py-3 font-medium text-gray-500 text-xs uppercase">Pelanggan</th>
                        <th class="text-left px-4 py-3 font-medium text-gray-500 text-xs uppercase">Jenis Request</th>
                        <th class="text-left px-4 py-3 font-medium text-gray-500 text-xs uppercase">Status</th>
                        <th class="text-right px-4 py-3 font-medium text-gray-500 text-xs uppercase">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach($requests as $req)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-3">
                            <input type="checkbox" name="ids[]" value="{{ $req->id }}" class="bulk-cb w-4 h-4 rounded border-gray-300 text-blue-600 focus:ring-blue-500"
                                   onchange="updateBulkBar()">
                        </td>
                        <td class="px-4 py-3 text-gray-700 whitespace-nowrap">
                            {{ $req->created_at->format('d M Y') }}
                            <div class="text-xs text-gray-400">{{ $req->created_at->format('H:i') }}</div>
                        </td>
                        <td class="px-4 py-3">
                            <div class="font-medium text-gray-800">{{ $req->reseller?->name ?? '—' }}</div>
                        </td>
                        <td class="px-4 py-3">
                            @if($req->customer)
                            <div class="font-medium text-gray-800">{{ $req->customer->name }}</div>
                            <div class="text-xs text-gray-400 font-mono">{{ $req->customer->customer_id }}</div>
                            @elseif($req->request_type === 'install_ticket')
                            <span class="text-gray-400 italic text-xs">— Calon pelanggan —</span>
                            @if(!empty($req->new_data['prospect_name']))<div class="text-sm text-gray-700">{{ $req->new_data['prospect_name'] }}</div>@endif
                            @else
                            <span class="text-gray-400 italic text-xs">— Pelanggan baru —</span>
                            @if(!empty($req->new_data['name']))<div class="text-sm text-gray-700">{{ $req->new_data['name'] }}</div>@endif
                            @endif
                        </td>
                        <td class="px-4 py-3">
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium {{ $req->type_color }}">{{ $req->type_label }}</span>
                        </td>
                        <td class="px-4 py-3">
                            @if($req->status === 'approved')
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold bg-emerald-100 text-emerald-700"><i class="fas fa-check text-[10px]"></i> Disetujui</span>
                            @elseif($req->status === 'rejected')
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold bg-red-100 text-red-700"><i class="fas fa-times text-[10px]"></i> Ditolak</span>
                            @else
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold bg-amber-100 text-amber-700"><i class="fas fa-clock text-[10px]"></i> Menunggu</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-right whitespace-nowrap">
                            <div class="inline-flex items-center gap-1">
                                <button type="button"
                                        onclick="openReqDetail('{{ route('kemitraan.request-update.show', $req) }}')"
                                        class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-medium rounded-lg bg-blue-50 text-blue-700 border border-blue-200 hover:bg-blue-100">
                                    <i class="fas fa-eye"></i> Detail
                                </button>
                                <button type="button"
                                        onclick="deleteSingleRequest({{ $req->id }})"
                                        class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-medium rounded-lg bg-red-50 text-red-700 border border-red-200 hover:bg-red-100">
                                    <i class="fas fa-trash"></i> Hapus
                                </button>
                            </div>
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @if($requests->hasPages())
        <div class="px-4 py-3 border-t border-gray-100">{{ $requests->links() }}</div>
        @endif
        @endif
    </form>
</div>

{{-- Modal Detail Request (diisi via AJAX, tidak membuka halaman baru → filter tetap) --}}
<div id="req-detail-modal" class="hidden fixed inset-0 flex items-start justify-center p-4 overflow-y-auto" style="z-index:2147483645;background:rgba(0,0,0,0.45)"
     onclick="if(event.target===this) closeReqDetail()">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-5xl my-6">
        <div class="flex items-center justify-between px-5 py-3.5 border-b border-gray-100 sticky top-0 bg-white rounded-t-2xl z-10">
            <h3 class="font-semibold text-gray-800 text-sm flex items-center gap-2">
                <i class="fas fa-clipboard-check text-blue-500"></i> Detail Request
            </h3>
            <button type="button" onclick="closeReqDetail()" class="text-gray-400 hover:text-gray-700"><i class="fas fa-times"></i></button>
        </div>
        <div id="req-detail-body" class="p-5">
            <div class="py-16 text-center text-gray-400 text-sm"><i class="fas fa-spinner fa-spin mr-2"></i> Memuat…</div>
        </div>
    </div>
</div>

@push('scripts')
<script>
// ── Modal Detail Request (AJAX) ────────────────────────────────────────────
function openReqDetail(url) {
    const modal = document.getElementById('req-detail-modal');
    const body  = document.getElementById('req-detail-body');
    body.innerHTML = '<div class="py-16 text-center text-gray-400 text-sm"><i class="fas fa-spinner fa-spin mr-2"></i> Memuat…</div>';
    modal.classList.remove('hidden');
    const sep = url.includes('?') ? '&' : '?';
    fetch(url + sep + 'partial=1', { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
        .then(r => r.text())
        .then(html => {
            body.innerHTML = html;
            // Isi redirect_to semua form aksi dgn URL index terfilter saat ini →
            // approve/reject/edit/hapus balik ke sini, filter tidak tereset.
            body.querySelectorAll('.js-redirect-to').forEach(i => i.value = window.location.href);
            // Alpine (edit modal connType) — inisialisasi elemen yang baru diinjeksi.
            if (window.Alpine && Alpine.initTree) Alpine.initTree(body);
        })
        .catch(() => {
            body.innerHTML = '<div class="py-12 text-center text-red-500 text-sm">Gagal memuat detail. Coba lagi.</div>';
        });
}
function closeReqDetail() {
    document.getElementById('req-detail-modal').classList.add('hidden');
}
document.addEventListener('keydown', e => { if (e.key === 'Escape') closeReqDetail(); });

// Dipakai oleh partial detail (inline onsubmit/onchange).
function prepareSubmit(form) {
    const notesEl = document.getElementById('adminNotes');
    const hidden  = form.querySelector('.admin-notes-hidden');
    if (notesEl && hidden) hidden.value = notesEl.value;
    return confirm('Apakah Anda yakin?');
}
function toggleChangedOnly(cb) {
    const table = cb.closest('.bg-white')?.querySelector('.diff-table');
    if (!table) return;
    table.querySelectorAll('tbody tr').forEach(r => {
        r.style.display = cb.checked && r.dataset.changed !== '1' ? 'none' : '';
    });
}

function updateBulkBar() {
    const cbs = document.querySelectorAll('.bulk-cb');
    const checked = Array.from(cbs).filter(c => c.checked);
    const bar = document.getElementById('bulk-bar');
    const cnt = document.getElementById('bulk-count');
    if (cnt) cnt.textContent = checked.length;
    if (bar) bar.classList.toggle('hidden', checked.length === 0);

    const all = document.getElementById('check-all');
    if (all) {
        all.checked    = cbs.length > 0 && checked.length === cbs.length;
        all.indeterminate = checked.length > 0 && checked.length < cbs.length;
    }
}
function toggleAllBulk(el) {
    document.querySelectorAll('.bulk-cb').forEach(cb => cb.checked = el.checked);
    updateBulkBar();
}
function clearBulkSelection() {
    document.querySelectorAll('.bulk-cb').forEach(cb => cb.checked = false);
    const all = document.getElementById('check-all'); if (all) all.checked = false;
    updateBulkBar();
}
function confirmBulkDelete() {
    const n = document.querySelectorAll('.bulk-cb:checked').length;
    if (!n) { alert('Pilih minimal satu request untuk dihapus.'); return false; }
    return confirm('Hapus ' + n + ' request terpilih? Tindakan tidak bisa dibatalkan.');
}
// Hapus per-baris — submit lewat form sementara karena tombol berada di dalam form bulk.
function deleteSingleRequest(id) {
    if (!confirm('Hapus request ini? Tindakan tidak bisa dibatalkan.')) return;
    const f = document.createElement('form');
    f.method = 'POST';
    f.action = '{{ url('/kemitraan/request-update') }}/' + id;
    f.style.display = 'none';
    f.innerHTML = '@csrf' + '<input type="hidden" name="_method" value="DELETE">'
        + '<input type="hidden" name="redirect_to" value="' + window.location.href.replace(/"/g, '&quot;') + '">';
    document.body.appendChild(f);
    f.submit();
}
</script>
@endpush

@endsection
