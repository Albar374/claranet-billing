@extends('layouts.app')
@section('title', 'Request Paket Reseller')
@section('breadcrumb')<span class="text-gray-400">Kemitraan / Paket / Request</span>@endsection
@section('content')
<div class="space-y-4">
    @if(session('success'))<div class="px-4 py-2.5 bg-green-50 border border-green-200 text-green-700 text-sm rounded-xl">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="px-4 py-2.5 bg-red-50 border border-red-200 text-red-700 text-sm rounded-xl">{{ session('error') }}</div>@endif

    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-xl font-bold text-gray-800">Request Paket / Profile / Pool Reseller</h1>
            <p class="text-xs text-gray-500 mt-1">Permintaan tambah/edit/hapus dari reseller — perlu persetujuan admin sebelum diterapkan.</p>
        </div>
        @if($pendingCount > 0)
        <span class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-amber-50 text-amber-700 text-xs font-medium rounded-xl border border-amber-200">
            <i class="fas fa-clock"></i> {{ $pendingCount }} permintaan menunggu
        </span>
        @endif
    </div>

    {{-- Filter --}}
    <form method="GET" class="bg-white rounded-xl shadow-sm border border-gray-100 p-4 flex flex-wrap gap-2 items-center">
        <label class="text-xs font-medium text-gray-600">Status:</label>
        <select name="status" class="px-3 py-1.5 border rounded-lg text-sm bg-white">
            <option value="pending"  @selected($status === 'pending')>Pending</option>
            <option value="approved" @selected($status === 'approved')>Approved</option>
            <option value="rejected" @selected($status === 'rejected')>Rejected</option>
            <option value="all"      @selected($status === 'all')>Semua</option>
        </select>
        <label class="text-xs font-medium text-gray-600">Reseller:</label>
        <select name="reseller_id" class="px-3 py-1.5 border rounded-lg text-sm bg-white">
            <option value="">— Semua —</option>
            @foreach($resellers as $r)<option value="{{ $r->id }}" @selected($resellerId == $r->id)>{{ $r->name }}</option>@endforeach
        </select>
        <label class="text-xs font-medium text-gray-600">Tipe:</label>
        <select name="entity_type" class="px-3 py-1.5 border rounded-lg text-sm bg-white">
            <option value="">— Semua —</option>
            <option value="package" @selected($entityType === 'package')>Paket Internet</option>
            <option value="profile" @selected($entityType === 'profile')>Profile MikroTik</option>
            <option value="pool"    @selected($entityType === 'pool')>IP Pool</option>
            <option value="bundled" @selected($entityType === 'bundled')>Paket + Profile + Pool</option>
        </select>
        <button class="px-3 py-1.5 bg-gray-700 text-white text-xs rounded-lg hover:bg-gray-800"><i class="fas fa-filter"></i> Filter</button>
        <a href="{{ route('kemitraan.paket.request.index') }}" class="text-xs text-gray-500 hover:text-gray-700"><i class="fas fa-times mr-1"></i>Reset</a>
    </form>

    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
        <div class="overflow-x-auto"><table class="w-full text-sm">
            <thead class="bg-gray-50 text-gray-500 text-xs uppercase"><tr>
                <th class="px-4 py-2 text-left">Waktu</th>
                <th class="px-4 py-2 text-left">Reseller</th>
                <th class="px-4 py-2 text-left">Tipe</th>
                <th class="px-4 py-2 text-left">Aksi</th>
                <th class="px-4 py-2 text-left">Detail</th>
                <th class="px-4 py-2 text-center">Status</th>
                <th class="px-4 py-2 text-center">Tools</th>
            </tr></thead>
            <tbody class="divide-y divide-gray-100">
                @forelse($requests as $req)
                @php $colorMap = ['package'=>'blue','profile'=>'purple','pool'=>'green','bundled'=>'indigo']; $actionColorMap = ['create'=>'green','update'=>'amber','delete'=>'red']; @endphp
                <tr id="req-{{ $req->id }}" class="hover:bg-gray-50 align-top transition-colors {{ request('focus') == $req->id ? 'bg-amber-50 ring-2 ring-amber-300' : '' }}">
                    <td class="px-4 py-2 text-xs text-gray-500 whitespace-nowrap">{{ $req->created_at->format('d M Y') }}<br><span class="text-gray-400">{{ $req->created_at->format('H:i') }}</span></td>
                    <td class="px-4 py-2 text-xs"><span class="px-2 py-0.5 rounded-full bg-blue-100 text-blue-700">{{ $req->reseller?->name ?? '—' }}</span></td>
                    <td class="px-4 py-2 text-xs"><span class="px-2 py-0.5 rounded-full bg-{{ $colorMap[$req->entity_type] ?? 'gray' }}-100 text-{{ $colorMap[$req->entity_type] ?? 'gray' }}-700">{{ $req->entityLabel() }}</span></td>
                    <td class="px-4 py-2 text-xs"><span class="px-2 py-0.5 rounded-full bg-{{ $actionColorMap[$req->action] ?? 'gray' }}-100 text-{{ $actionColorMap[$req->action] ?? 'gray' }}-700">{{ $req->actionLabel() }}</span></td>
                    <td class="px-4 py-2 text-xs">
                        <button type="button" onclick="openReqDetailModal({{ $req->id }})"
                                class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-medium rounded-lg bg-blue-50 text-blue-700 border border-blue-200 hover:bg-blue-100">
                            <i class="fas fa-eye"></i> Detail
                        </button>
                    </td>
                    <td class="px-4 py-2 text-center">
                        @php $stMap = ['pending'=>['Pending','bg-amber-100 text-amber-700'],'approved'=>['Approved','bg-green-100 text-green-700'],'rejected'=>['Rejected','bg-red-100 text-red-700']]; [$lbl,$cls] = $stMap[$req->status] ?? ['?','bg-gray-100']; @endphp
                        <span class="px-2 py-0.5 text-[10px] rounded-full font-medium {{ $cls }}">{{ $lbl }}</span>
                        @if($req->status !== 'pending' && $req->reviewer)
                        <div class="text-[10px] text-gray-400 mt-1">oleh {{ $req->reviewer->name }}<br>{{ $req->reviewed_at?->format('d M H:i') }}</div>
                        @endif
                    </td>
                    @php
                        // Escape semua variabel untuk inline JS confirm() — biar tanda kutip
                        // di nama reseller (mis. "Ragil's Net") tidak memecah string JS.
                        $resName = e($req->reseller?->name ?? '—');
                        $actLbl  = e($req->actionLabel());
                        $entLbl  = e($req->entityLabel());
                        $confApprove = "Setujui {$actLbl} {$entLbl} dari {$resName}?";
                        $confDelete  = "Hapus permintaan {$actLbl} {$entLbl} dari {$resName} dari riwayat? Tindakan tidak bisa dibatalkan.";
                    @endphp
                    <td class="px-4 py-2 text-center whitespace-nowrap">
                        @if($req->status === 'pending')
                        <form method="POST" action="{{ route('kemitraan.paket.request.approve', $req) }}" class="inline"
                              onsubmit="return confirm(@js($confApprove))">@csrf
                            <button type="submit" class="px-2 py-1 text-xs bg-green-50 text-green-700 rounded font-medium hover:bg-green-100"><i class="fas fa-check"></i> Setujui</button>
                        </form>
                        <form method="POST" action="{{ route('kemitraan.paket.request.reject', $req) }}" class="inline"
                              onsubmit="return confirm('Tolak permintaan ini?')">@csrf
                            <button type="submit" class="px-2 py-1 text-xs bg-red-50 text-red-600 rounded font-medium hover:bg-red-100"><i class="fas fa-times"></i> Tolak</button>
                        </form>
                        @endif
                        <form method="POST" action="{{ route('kemitraan.paket.request.destroy', $req) }}" class="inline"
                              onsubmit="return confirm(@js($confDelete))">
                            @csrf @method('DELETE')
                            <button type="submit" class="px-2 py-1 text-xs bg-gray-100 text-gray-600 rounded font-medium hover:bg-gray-200" title="Hapus dari riwayat"><i class="fas fa-trash"></i></button>
                        </form>
                    </td>
                </tr>
                @if($req->admin_notes)
                <tr><td colspan="7" class="px-4 py-1.5 text-[11px] bg-gray-50 italic text-gray-600"><i class="fas fa-note-sticky mr-1"></i>Catatan admin: {{ $req->admin_notes }}</td></tr>
                @endif
                @empty
                <tr><td colspan="7" class="px-4 py-10 text-center text-gray-400 text-sm">Tidak ada permintaan{{ $status === 'pending' ? ' menunggu' : '' }}.</td></tr>
                @endforelse
            </tbody>
        </table></div>
        @if($requests->hasPages())
        <div class="px-4 py-3 border-t border-gray-100">{{ $requests->links() }}</div>
        @endif
    </div>
</div>

{{-- ═══ MODAL DETAIL REQUEST ═══ --}}
<div id="modal-req-detail" class="hidden fixed inset-0 z-50 flex items-start justify-center pt-12 sm:pt-16 px-4"
     style="background:rgba(0,0,0,0.5)" onclick="if(event.target===this) closeReqDetailModal()">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-2xl max-h-[85vh] overflow-hidden flex flex-col">
        <div class="flex items-center justify-between px-5 py-3.5 border-b border-gray-200 bg-blue-50">
            <div class="flex items-center gap-2">
                <div class="w-9 h-9 rounded-xl bg-blue-100 flex items-center justify-center">
                    <i class="fas fa-clipboard-list text-blue-600"></i>
                </div>
                <div>
                    <h3 class="text-base font-semibold text-gray-800">Detail Permintaan</h3>
                    <p class="text-[11px] text-gray-500" id="req-detail-subtitle">—</p>
                </div>
            </div>
            <button type="button" onclick="closeReqDetailModal()" class="w-8 h-8 rounded-lg hover:bg-blue-100 text-gray-400 hover:text-gray-600 flex items-center justify-center">
                <i class="fas fa-times"></i>
            </button>
        </div>

        <div class="px-5 py-4 overflow-y-auto space-y-4" id="req-detail-body">
            <p class="text-center text-gray-400 py-4">Memuat…</p>
        </div>

        <div class="px-5 py-3 border-t border-gray-200 bg-gray-50 flex justify-end">
            <button type="button" onclick="closeReqDetailModal()" class="px-4 py-2 bg-gray-200 hover:bg-gray-300 text-gray-700 text-sm font-medium rounded-lg">Tutup</button>
        </div>
    </div>
</div>

@push('scripts')
@php
    // Map data request → dipakai JS untuk modal detail. Hanya field yang aman ditampilkan.
    $reqDataMap = $requests->getCollection()->map(fn($r) => [
        'id'           => $r->id,
        'reseller'     => $r->reseller?->name ?? '—',
        'entity_label' => $r->entityLabel(),
        'action_label' => $r->actionLabel(),
        'entity_type'  => $r->entity_type,
        'action'       => $r->action,
        'status'       => $r->status,
        'created_at'   => $r->created_at?->locale('id')->isoFormat('D MMM YYYY, HH:mm'),
        'reviewer'     => $r->reviewer?->name,
        'reviewed_at'  => $r->reviewed_at?->locale('id')->isoFormat('D MMM YYYY, HH:mm'),
        'admin_notes'  => $r->admin_notes,
        'creator'      => $r->creator?->name,
        'new_data'     => $r->new_data ?? [],
        'old_data'     => $r->old_data ?? [],
    ])->keyBy('id');
@endphp
<script>
const REQ_DATA = @json($reqDataMap);

function fmtVal(v) {
    if (v === null || v === undefined || v === '') return '<span class="text-gray-300">—</span>';
    if (typeof v === 'boolean') return v ? '<span class="px-1.5 py-0.5 rounded bg-green-100 text-green-700 text-[10px] font-semibold">YA</span>' : '<span class="px-1.5 py-0.5 rounded bg-gray-100 text-gray-500 text-[10px] font-semibold">TIDAK</span>';
    if (typeof v === 'object') return '<pre class="text-[10px] bg-gray-50 p-2 rounded border border-gray-200 max-h-32 overflow-auto font-mono">' + escapeHtml(JSON.stringify(v, null, 2)) + '</pre>';
    return escapeHtml(String(v));
}
function escapeHtml(s) { return s.replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c])); }
function humanKey(k) {
    return k.replace(/_/g, ' ').replace(/\b\w/g, c => c.toUpperCase());
}

function renderFieldList(data, title, color) {
    if (!data || Object.keys(data).length === 0) return '';
    const rows = Object.entries(data).map(([k, v]) =>
        `<tr class="border-b border-gray-100 last:border-0">
            <td class="px-3 py-1.5 text-xs text-gray-500 align-top w-40">${humanKey(k)}</td>
            <td class="px-3 py-1.5 text-xs text-gray-800">${fmtVal(v)}</td>
        </tr>`
    ).join('');
    return `<div class="border border-${color}-200 rounded-lg overflow-hidden">
        <div class="px-3 py-2 bg-${color}-50 text-${color}-700 text-xs font-semibold uppercase tracking-wide">${title}</div>
        <table class="w-full text-sm">${rows}</table>
    </div>`;
}

/** Render diff table: kolom Field | Data Lama (line-through merah) | Data Baru (hijau). Field berubah ditandai badge. */
function renderDiffTable(oldData, newData) {
    oldData = oldData || {};
    newData = newData || {};
    const keys = Array.from(new Set([...Object.keys(oldData), ...Object.keys(newData)]));
    let changedCount = 0;
    const rows = keys.map(k => {
        const o = oldData[k] ?? '';
        const n = newData[k] ?? '';
        const changed = JSON.stringify(o) !== JSON.stringify(n);
        if (changed) changedCount++;
        const left = changed
            ? `<span class="inline-block bg-rose-50 text-rose-700 line-through px-1.5 py-0.5 rounded text-[11px] border border-rose-100">${fmtVal(o)}</span>`
            : `<span class="text-gray-500 text-xs">${fmtVal(o)}</span>`;
        const right = changed
            ? `<span class="inline-block bg-emerald-50 text-emerald-700 font-semibold px-1.5 py-0.5 rounded text-[11px] border border-emerald-200">${fmtVal(n)}</span>`
            : `<span class="text-gray-700 text-xs">${fmtVal(n)}</span>`;
        const badge = changed
            ? ' <span class="inline-flex items-center px-1 py-0.5 rounded text-[8px] font-bold bg-amber-500 text-white uppercase ml-1">Berubah</span>'
            : '';
        const rowClass = changed ? 'bg-amber-50' : '';
        return `<tr class="${rowClass} border-b border-gray-100 last:border-0">
            <td class="px-3 py-1.5 text-xs font-medium text-gray-700 align-top w-44 ${changed ? 'border-l-4 border-amber-500' : ''}">${humanKey(k)}${badge}</td>
            <td class="px-3 py-1.5 align-top">${left}</td>
            <td class="px-3 py-1.5 align-top">${right}</td>
        </tr>`;
    }).join('');
    return `<div class="border border-amber-200 rounded-lg overflow-hidden">
        <div class="px-3 py-2 bg-amber-50 text-amber-700 text-xs font-semibold uppercase tracking-wide flex items-center justify-between">
            <span><i class="fas fa-code-compare mr-1"></i>Perbandingan Data Lama → Baru</span>
            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-amber-100 text-amber-700 text-[10px] font-bold normal-case">
                ${changedCount} dari ${keys.length} field berubah
            </span>
        </div>
        <table class="w-full text-sm">
            <thead class="bg-gray-50">
                <tr>
                    <th class="px-3 py-1.5 text-left text-[10px] font-semibold text-gray-500 uppercase">Field</th>
                    <th class="px-3 py-1.5 text-left text-[10px] font-semibold text-gray-500 uppercase">Data Lama</th>
                    <th class="px-3 py-1.5 text-left text-[10px] font-semibold text-gray-500 uppercase">Data Baru</th>
                </tr>
            </thead>
            <tbody>${rows}</tbody>
        </table>
    </div>`;
}

function openReqDetailModal(id) {
    const req = REQ_DATA[id];
    if (!req) return;

    const stMap = {
        pending:  ['bg-amber-100 text-amber-700', 'Pending'],
        approved: ['bg-green-100 text-green-700', 'Approved'],
        rejected: ['bg-red-100 text-red-700', 'Rejected'],
    };
    const [stCls, stLbl] = stMap[req.status] || ['bg-gray-100 text-gray-600', req.status];

    document.getElementById('req-detail-subtitle').innerHTML =
        `<span class="px-2 py-0.5 rounded-full ${stCls} text-[10px] font-semibold mr-1">${stLbl}</span>` +
        `<b>${escapeHtml(req.action_label)} ${escapeHtml(req.entity_label)}</b> dari ${escapeHtml(req.reseller)} · ${escapeHtml(req.created_at || '')}`;

    let html = '';

    // Meta info
    html += `<div class="grid grid-cols-2 gap-3">
        <div><p class="text-[10px] uppercase text-gray-400 mb-0.5">Reseller</p><p class="text-sm font-medium text-gray-800">${escapeHtml(req.reseller)}</p></div>
        <div><p class="text-[10px] uppercase text-gray-400 mb-0.5">Dibuat</p><p class="text-sm text-gray-700">${escapeHtml(req.created_at || '—')}</p></div>
        <div><p class="text-[10px] uppercase text-gray-400 mb-0.5">Diajukan oleh</p><p class="text-sm text-gray-700">${escapeHtml(req.creator || '—')}</p></div>
        <div><p class="text-[10px] uppercase text-gray-400 mb-0.5">Tipe Aksi</p><p class="text-sm text-gray-700">${escapeHtml(req.action_label)} <span class="text-gray-400">·</span> ${escapeHtml(req.entity_label)}</p></div>
    </div>`;

    if (req.reviewer) {
        html += `<div class="bg-blue-50 border border-blue-200 rounded-lg px-3 py-2 text-xs text-blue-700">
            <i class="fas fa-user-check mr-1"></i> Diproses oleh <b>${escapeHtml(req.reviewer)}</b> pada ${escapeHtml(req.reviewed_at || '—')}
        </div>`;
    }
    if (req.admin_notes) {
        html += `<div class="bg-amber-50 border border-amber-200 rounded-lg px-3 py-2 text-xs text-amber-800">
            <p class="font-semibold mb-1"><i class="fas fa-note-sticky mr-1"></i>Catatan Admin:</p>
            <p class="whitespace-pre-wrap">${escapeHtml(req.admin_notes)}</p>
        </div>`;
    }

    // Data baru / data lama
    if (req.entity_type === 'bundled' && req.action === 'create') {
        const nd = req.new_data || {};
        if (nd.pool)    html += renderFieldList(nd.pool,    'IP Pool Baru', 'green');
        if (nd.profile) html += renderFieldList(nd.profile, 'Profile PPPoE Baru', 'purple');
        if (nd.package) html += renderFieldList(nd.package, 'Paket Internet Baru', 'indigo');
    } else if (req.action === 'create') {
        html += renderFieldList(req.new_data, 'Data Baru (akan dibuat)', 'green');
    } else if (req.action === 'delete') {
        html += renderFieldList(req.old_data, 'Data yang Akan Dihapus', 'red');
    } else if (req.action === 'update') {
        html += renderDiffTable(req.old_data, req.new_data);
    } else {
        html += renderFieldList(req.new_data, 'Data', 'blue');
    }

    document.getElementById('req-detail-body').innerHTML = html;
    document.getElementById('modal-req-detail').classList.remove('hidden');
}
function closeReqDetailModal() {
    document.getElementById('modal-req-detail').classList.add('hidden');
}

// Auto-scroll & flash highlight saat dibuka dari notifikasi (?focus=ID)
(function() {
    var params = new URLSearchParams(window.location.search);
    var focusId = params.get('focus');
    if (!focusId) return;
    var el = document.getElementById('req-' + focusId);
    if (!el) return;
    setTimeout(function() {
        el.scrollIntoView({ behavior: 'smooth', block: 'center' });
        el.classList.add('animate-pulse');
        setTimeout(function() { el.classList.remove('animate-pulse'); }, 2500);
        // Auto-buka modal detail untuk request yang difokuskan
        openReqDetailModal(parseInt(focusId));
    }, 200);
})();
</script>
@endpush
@endsection
