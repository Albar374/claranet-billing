@extends('layouts.reseller-portal')
@section('title', 'Request Update')
@section('header', 'Request Update')

@section('content')
<div class="space-y-5">

    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Request Update</h1>
            <p class="text-gray-500 text-sm mt-1">Riwayat permintaan perubahan data pelanggan yang Anda ajukan.</p>
        </div>
        <a href="{{ route('reseller.customers.create') }}"
           class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-lg hover:bg-blue-700">
            <i class="fas fa-plus"></i> Request Tambah Pelanggan
        </a>
    </div>

    {{-- Stats --}}
    <div class="grid grid-cols-3 gap-3">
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

    {{-- Filter & Pencarian --}}
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-3 space-y-3">
        {{-- Chip status --}}
        <div class="flex items-center gap-2 flex-wrap">
            @foreach(['' => 'Semua', 'pending' => 'Menunggu', 'approved' => 'Disetujui', 'rejected' => 'Ditolak'] as $v => $lbl)
            <a href="{{ route('reseller.requests', array_filter(['status' => $v, 'type' => request('type'), 'search' => request('search'), 'per_page' => request('per_page')])) }}"
               class="px-3 py-1.5 text-sm rounded-full border transition-colors {{ request('status', '') === $v ? 'bg-blue-600 text-white border-blue-600' : 'bg-white text-gray-600 border-gray-300 hover:border-blue-400 hover:text-blue-600' }}">
                {{ $lbl }}
            </a>
            @endforeach
        </div>

        {{-- Form filter --}}
        <form method="GET" action="{{ route('reseller.requests') }}" class="grid grid-cols-1 sm:grid-cols-12 gap-2">
            <input type="hidden" name="status" value="{{ request('status') }}">

            <div class="sm:col-span-6">
                <label class="block text-[10px] uppercase tracking-wide text-gray-400 mb-1">Cari Pelanggan</label>
                <div class="relative">
                    <i class="fas fa-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-xs"></i>
                    <input type="text" name="search" value="{{ request('search') }}"
                           placeholder="Nama atau ID pelanggan…"
                           class="w-full pl-8 pr-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
            </div>

            <div class="sm:col-span-4">
                <label class="block text-[10px] uppercase tracking-wide text-gray-400 mb-1">Jenis Request</label>
                <select name="type" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white focus:outline-none focus:ring-2 focus:ring-blue-500">
                    <option value="">— Semua —</option>
                    @foreach($typeOptions as $val => $lbl)
                    <option value="{{ $val }}" @selected(request('type') === $val)>{{ $lbl }}</option>
                    @endforeach
                </select>
            </div>

            <div class="sm:col-span-2">
                <label class="block text-[10px] uppercase tracking-wide text-gray-400 mb-1">Per Halaman</label>
                <select name="per_page" onchange="this.form.submit()" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white focus:outline-none focus:ring-2 focus:ring-blue-500">
                    @foreach([10, 25, 50, 100] as $pp)
                    <option value="{{ $pp }}" @selected((int) request('per_page', 10) === $pp)>{{ $pp }}</option>
                    @endforeach
                </select>
            </div>

            <div class="sm:col-span-12 flex items-center justify-end gap-2 pt-1">
                @if(request()->hasAny(['type', 'search']) && (request('type') !== null || request('search') !== null))
                <a href="{{ route('reseller.requests', array_filter(['status' => request('status'), 'per_page' => request('per_page')])) }}"
                   class="px-3 py-1.5 text-xs text-gray-600 border border-gray-200 rounded-lg hover:bg-gray-50">
                    <i class="fas fa-rotate-left mr-1"></i> Reset
                </a>
                @endif
                <button type="submit" class="px-4 py-1.5 bg-blue-600 text-white text-xs font-medium rounded-lg hover:bg-blue-700">
                    <i class="fas fa-filter mr-1"></i> Terapkan
                </button>
            </div>
        </form>
    </div>

    {{-- Tabel --}}
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
        @if($requests->isEmpty())
        <div class="py-16 text-center">
            <i class="fas fa-clock-rotate-left text-4xl text-gray-200 mb-3 block"></i>
            <p class="text-gray-400 text-sm">Belum ada permintaan.</p>
        </div>
        @else
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="border-b border-gray-200 bg-gray-50">
                        <th class="text-left px-4 py-3 font-medium text-gray-500 text-xs uppercase">Tanggal</th>
                        <th class="text-left px-4 py-3 font-medium text-gray-500 text-xs uppercase">Jenis</th>
                        <th class="text-left px-4 py-3 font-medium text-gray-500 text-xs uppercase">Pelanggan</th>
                        <th class="text-left px-4 py-3 font-medium text-gray-500 text-xs uppercase">Catatan</th>
                        <th class="text-left px-4 py-3 font-medium text-gray-500 text-xs uppercase">Status</th>
                        <th class="text-left px-4 py-3 font-medium text-gray-500 text-xs uppercase">Direview</th>
                        <th class="text-right px-4 py-3 font-medium text-gray-500 text-xs uppercase">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach($requests as $req)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-3 text-gray-700 whitespace-nowrap">
                            {{ $req->created_at->format('d M Y') }}
                            <div class="text-xs text-gray-400">{{ $req->created_at->format('H:i') }}</div>
                        </td>
                        <td class="px-4 py-3">
                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs font-medium {{ $req->type_color }}">
                                {{ $req->type_label }}
                            </span>
                        </td>
                        <td class="px-4 py-3 text-gray-700">
                            @if($req->customer)
                                <div class="font-medium text-gray-800">{{ $req->customer->name }}</div>
                                <div class="text-xs text-gray-400 font-mono">{{ $req->customer->customer_id }}</div>
                            @elseif($req->request_type === 'install_ticket')
                                <span class="text-gray-400 italic text-xs">— Calon pelanggan —</span>
                                @if(!empty($req->new_data['prospect_name']))
                                <div class="text-sm text-gray-700">{{ $req->new_data['prospect_name'] }}</div>
                                @endif
                            @else
                                <span class="text-gray-400 italic text-xs">— Pelanggan baru —</span>
                                @if(!empty($req->new_data['name']))
                                <div class="text-sm text-gray-700">{{ $req->new_data['name'] }}</div>
                                @endif
                            @endif
                        </td>
                        <td class="px-4 py-3 text-gray-600 max-w-xs">
                            @if($req->notes)<span class="block truncate text-xs" title="{{ $req->notes }}">{{ $req->notes }}</span>@else<span class="text-gray-300">—</span>@endif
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
                        <td class="px-4 py-3 text-xs text-gray-500">
                            @if($req->reviewed_at)
                            {{ $req->reviewed_at->format('d M Y H:i') }}
                            @if($req->reviewer)<div class="text-gray-400">{{ $req->reviewer->name }}</div>@endif
                            @if($req->admin_notes)<div class="text-gray-600 italic mt-1 max-w-[200px] truncate" title="{{ $req->admin_notes }}">"{{ $req->admin_notes }}"</div>@endif
                            @else
                            <span class="text-gray-300">—</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-right whitespace-nowrap">
                            <div class="inline-flex items-center gap-1">
                                <button type="button" onclick="openReqDetailModal({{ $req->id }})"
                                        title="Lihat detail request"
                                        class="inline-flex items-center gap-1 px-2.5 py-1 text-[11px] font-medium rounded-lg bg-slate-50 text-slate-700 border border-slate-200 hover:bg-slate-100">
                                    <i class="fas fa-circle-info"></i> Detail
                                </button>
                                @if($req->status === 'pending')
                                    @if($req->request_type === 'create')
                                    <a href="{{ route('reseller.customers.create', ['edit' => $req->id]) }}"
                                       title="Edit request"
                                       class="inline-flex items-center gap-1 px-2.5 py-1 text-[11px] font-medium rounded-lg bg-blue-50 text-blue-700 border border-blue-200 hover:bg-blue-100">
                                        <i class="fas fa-edit"></i> Edit
                                    </a>
                                    @else
                                    <button type="button"
                                            onclick="openEditNotesModal({{ $req->id }}, @js($req->notes ?? ''))"
                                            title="Edit catatan"
                                            class="inline-flex items-center gap-1 px-2.5 py-1 text-[11px] font-medium rounded-lg bg-blue-50 text-blue-700 border border-blue-200 hover:bg-blue-100">
                                        <i class="fas fa-pen"></i> Catatan
                                    </button>
                                    @endif
                                @endif
                                @if($req->status !== 'approved')
                                <form method="POST" action="{{ route('reseller.requests.destroy', $req) }}"
                                      onsubmit="return confirm('Hapus request ini? Tindakan tidak bisa dibatalkan.')" class="inline">
                                    @csrf @method('DELETE')
                                    <button type="submit"
                                            class="inline-flex items-center gap-1 px-2.5 py-1 text-[11px] font-medium rounded-lg bg-red-50 text-red-700 border border-red-200 hover:bg-red-100">
                                        <i class="fas fa-trash"></i> Hapus
                                    </button>
                                </form>
                                @endif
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
    </div>

</div>

{{-- Modal Detail Request --}}
<div id="modal-req-detail" class="hidden fixed inset-0 z-50 flex items-start justify-center p-4 pt-12 bg-black/40"
     onclick="if(event.target===this) closeReqDetailModal()">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-3xl max-h-[85vh] flex flex-col">
        <div class="flex items-center justify-between px-5 py-4 border-b border-gray-100">
            <h3 class="font-semibold text-gray-800 text-sm flex items-center gap-2">
                <i class="fas fa-circle-info text-blue-500"></i> Detail Request
                <span id="rd-id" class="text-xs text-gray-400 font-mono"></span>
            </h3>
            <button type="button" onclick="closeReqDetailModal()" class="text-gray-400 hover:text-gray-700"><i class="fas fa-times"></i></button>
        </div>
        <div class="overflow-y-auto p-5 space-y-4 text-sm">
            {{-- Meta --}}
            <div class="grid grid-cols-2 gap-3 text-xs">
                <div><span class="text-gray-400 block">Jenis</span><span id="rd-type" class="font-semibold text-gray-800"></span></div>
                <div><span class="text-gray-400 block">Tanggal</span><span id="rd-date" class="font-medium text-gray-700"></span></div>
                <div><span class="text-gray-400 block">Pelanggan</span><span id="rd-customer" class="font-medium text-gray-700"></span></div>
                <div><span class="text-gray-400 block">Status</span><span id="rd-status" class="font-medium"></span></div>
            </div>

            {{-- Catatan reseller --}}
            <div id="rd-notes-wrap" class="hidden bg-blue-50 border border-blue-100 rounded-lg p-3">
                <p class="text-[10px] uppercase tracking-wide text-blue-500 mb-1 font-semibold">Catatan Anda untuk admin</p>
                <p id="rd-notes" class="text-sm text-blue-800 whitespace-pre-wrap"></p>
            </div>

            {{-- Review admin --}}
            <div id="rd-review-wrap" class="hidden bg-emerald-50 border border-emerald-100 rounded-lg p-3">
                <p class="text-[10px] uppercase tracking-wide text-emerald-500 mb-1 font-semibold">Direview oleh admin</p>
                <p id="rd-review" class="text-xs text-emerald-800"></p>
                <p id="rd-admin-notes" class="text-xs text-emerald-900 italic mt-1 whitespace-pre-wrap"></p>
            </div>

            {{-- Data lama vs baru --}}
            <div>
                <p class="text-[10px] uppercase tracking-wide text-gray-400 mb-2 font-semibold">Perubahan Data</p>
                <div class="border border-gray-200 rounded-lg overflow-hidden">
                    <table class="w-full text-xs">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="text-left px-3 py-2 font-medium text-gray-500">Field</th>
                                <th class="text-left px-3 py-2 font-medium text-gray-500">Data Lama</th>
                                <th class="text-left px-3 py-2 font-medium text-gray-500">Data Baru</th>
                            </tr>
                        </thead>
                        <tbody id="rd-diff" class="divide-y divide-gray-100"></tbody>
                    </table>
                </div>
            </div>
        </div>
        <div class="px-5 py-3 border-t border-gray-100 flex justify-end">
            <button type="button" onclick="closeReqDetailModal()"
                    class="px-4 py-2 bg-gray-200 hover:bg-gray-300 text-gray-700 text-xs font-semibold rounded-lg">
                Tutup
            </button>
        </div>
    </div>
</div>

{{-- Modal Edit Catatan --}}
<div id="modal-edit-notes" class="hidden fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/40"
     onclick="if(event.target===this) closeEditNotesModal()">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-md">
        <div class="flex items-center justify-between px-5 py-3.5 border-b border-gray-100">
            <h3 class="font-semibold text-gray-800 text-sm flex items-center gap-2">
                <i class="fas fa-pen text-blue-500"></i> Edit Catatan Request
            </h3>
            <button type="button" onclick="closeEditNotesModal()" class="text-gray-400 hover:text-gray-700"><i class="fas fa-times"></i></button>
        </div>
        <form id="form-edit-notes" method="POST" class="p-5 space-y-3">
            @csrf
            @method('PUT')
            <div>
                <label class="block text-xs font-semibold text-gray-700 mb-1.5">Catatan untuk Admin</label>
                <textarea name="notes" id="edit-notes-input" rows="4" maxlength="500"
                          class="w-full px-3 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                          placeholder="Catatan tambahan..."></textarea>
            </div>
            <div class="flex justify-end gap-2 pt-1">
                <button type="button" onclick="closeEditNotesModal()"
                        class="px-4 py-2 border border-gray-200 text-gray-700 text-xs font-medium rounded-lg hover:bg-gray-50">Batal</button>
                <button type="submit" class="px-4 py-2 bg-blue-600 text-white text-xs font-semibold rounded-lg hover:bg-blue-700">
                    <i class="fas fa-save mr-1"></i> Simpan
                </button>
            </div>
        </form>
    </div>
</div>

@push('scripts')
<script>
// ── Data request untuk modal Detail ───────────────────────────────────────
const REQ_DATA = {
    @foreach($requests as $req)
    {{ $req->id }}: {
        id: {{ $req->id }},
        type_label: @js($req->type_label),
        type_color: @js($req->type_color),
        request_type: @js($req->request_type),
        created_at: @js($req->created_at->format('d M Y H:i')),
        status: @js($req->status),
        notes: @js($req->notes ?? ''),
        admin_notes: @js($req->admin_notes ?? ''),
        reviewed_at: @js($req->reviewed_at?->format('d M Y H:i')),
        reviewer: @js($req->reviewer?->name),
        old_data: @js($req->old_data ?? []),
        new_data: @js($req->new_data ?? []),
        customer: @js($req->customer ? ['name' => $req->customer->name, 'cid' => $req->customer->customer_id] : null),
    },
    @endforeach
};

function fmtVal(v) {
    if (v === null || v === undefined || v === '') return '<span class="text-gray-300 italic">—</span>';
    if (typeof v === 'boolean') return v ? 'true' : 'false';
    if (typeof v === 'object') return '<code class="text-[10px] text-gray-500">' + escapeHtml(JSON.stringify(v)) + '</code>';
    return escapeHtml(String(v));
}
function escapeHtml(s) {
    return String(s).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'})[c]);
}

function openReqDetailModal(id) {
    const d = REQ_DATA[id];
    if (!d) return;

    document.getElementById('rd-id').textContent = '#' + d.id;
    const typeEl = document.getElementById('rd-type');
    typeEl.innerHTML = '<span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-medium ' + d.type_color + '">' + escapeHtml(d.type_label) + '</span>';
    document.getElementById('rd-date').textContent = d.created_at;

    // Pelanggan
    let custTxt;
    if (d.customer) {
        custTxt = d.customer.name + ' (' + d.customer.cid + ')';
    } else if (d.request_type === 'install_ticket') {
        custTxt = (d.new_data?.prospect_name || '— Calon pelanggan —');
    } else {
        custTxt = (d.new_data?.name || '— Pelanggan baru —');
    }
    document.getElementById('rd-customer').textContent = custTxt;

    // Status
    let stHtml;
    if (d.status === 'approved') stHtml = '<span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-700 text-[11px] font-semibold"><i class="fas fa-check text-[9px]"></i> Disetujui</span>';
    else if (d.status === 'rejected') stHtml = '<span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-red-100 text-red-700 text-[11px] font-semibold"><i class="fas fa-times text-[9px]"></i> Ditolak</span>';
    else stHtml = '<span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-amber-100 text-amber-700 text-[11px] font-semibold"><i class="fas fa-clock text-[9px]"></i> Menunggu</span>';
    document.getElementById('rd-status').innerHTML = stHtml;

    // Catatan reseller
    const notesWrap = document.getElementById('rd-notes-wrap');
    if (d.notes && d.notes.trim()) {
        document.getElementById('rd-notes').textContent = d.notes;
        notesWrap.classList.remove('hidden');
    } else {
        notesWrap.classList.add('hidden');
    }

    // Review admin
    const revWrap = document.getElementById('rd-review-wrap');
    if (d.reviewed_at) {
        document.getElementById('rd-review').textContent = d.reviewed_at + (d.reviewer ? ' · oleh ' + d.reviewer : '');
        document.getElementById('rd-admin-notes').textContent = d.admin_notes ? '"' + d.admin_notes + '"' : '';
        revWrap.classList.remove('hidden');
    } else {
        revWrap.classList.add('hidden');
    }

    // Diff old vs new
    const allKeys = Array.from(new Set([...Object.keys(d.old_data || {}), ...Object.keys(d.new_data || {})])).sort();
    const tbody = document.getElementById('rd-diff');
    if (!allKeys.length) {
        tbody.innerHTML = '<tr><td colspan="3" class="px-3 py-6 text-center text-gray-400 italic">Tidak ada data perubahan.</td></tr>';
    } else {
        tbody.innerHTML = allKeys.map(k => {
            const ov = d.old_data?.[k];
            const nv = d.new_data?.[k];
            const changed = JSON.stringify(ov) !== JSON.stringify(nv);
            return '<tr class="' + (changed ? 'bg-amber-50/40' : '') + '">' +
                '<td class="px-3 py-2 font-mono text-[11px] text-gray-600 align-top">' + escapeHtml(k) + '</td>' +
                '<td class="px-3 py-2 align-top text-gray-500 line-through-on-change">' + fmtVal(ov) + '</td>' +
                '<td class="px-3 py-2 align-top text-gray-800 font-medium">' + fmtVal(nv) + '</td>' +
                '</tr>';
        }).join('');
    }

    document.getElementById('modal-req-detail').classList.remove('hidden');
}
function closeReqDetailModal() {
    document.getElementById('modal-req-detail').classList.add('hidden');
}

// ── Modal edit catatan ────────────────────────────────────────────────────
function openEditNotesModal(requestId, notes) {
    const form = document.getElementById('form-edit-notes');
    form.action = `{{ url('/reseller/request-update') }}/${requestId}/notes`;
    document.getElementById('edit-notes-input').value = notes || '';
    document.getElementById('modal-edit-notes').classList.remove('hidden');
}
function closeEditNotesModal() {
    document.getElementById('modal-edit-notes').classList.add('hidden');
}

document.addEventListener('keydown', e => {
    if (e.key === 'Escape') { closeReqDetailModal(); closeEditNotesModal(); }
});
</script>
@endpush
@endsection
