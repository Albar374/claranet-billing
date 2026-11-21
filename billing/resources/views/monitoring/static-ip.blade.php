@extends('layouts.app')
@section('title', 'Monitoring IP Static')
@section('breadcrumb')
<span class="text-gray-400"><i class="fas fa-chart-line mr-1"></i> Monitoring</span>
<span class="mx-1 text-gray-300">/</span>
<span class="text-gray-700">IP Static</span>
@endsection

@section('content')
<div class="space-y-4">
    <div class="flex items-start justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Monitoring IP Static</h1>
            <p class="text-gray-500 text-sm mt-1">Daftar IP di firewall <code class="px-1.5 py-0.5 bg-gray-100 rounded">address-list = localnet</code> dari seluruh MikroTik, dicross-check dengan data pelanggan.</p>
        </div>
        <form method="GET" class="flex gap-2">
            <button type="submit" class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700">
                <i class="fas fa-rotate-right"></i> Refresh
            </button>
        </form>
    </div>

    {{-- Stats (1 baris inline) --}}
    <div class="bg-white rounded-xl border border-gray-200 px-4 py-3 flex items-center gap-6 overflow-x-auto">
        <a href="{{ route('monitoring.static-ip', array_merge(request()->only(['mikrotik_id','reseller_id']), ['flag' => null])) }}"
           class="flex items-center gap-2 whitespace-nowrap pr-6 border-r border-gray-200 {{ !request('flag') ? 'text-blue-600 font-semibold' : 'text-gray-700' }}">
            <i class="fas fa-list-ul text-blue-500"></i>
            <span class="text-xs text-gray-500">Total Entry:</span>
            <span class="text-lg font-bold">{{ $stats['total'] }}</span>
        </a>
        <a href="{{ route('monitoring.static-ip', array_merge(request()->only(['mikrotik_id','reseller_id']), ['flag' => 'registered'])) }}"
           class="flex items-center gap-2 whitespace-nowrap pr-6 border-r border-gray-200 {{ request('flag')==='registered' ? 'text-emerald-600 font-semibold' : 'text-gray-700' }}">
            <i class="fas fa-check-circle text-emerald-500"></i>
            <span class="text-xs text-gray-500">Terdaftar:</span>
            <span class="text-lg font-bold text-emerald-600">{{ $stats['registered'] }}</span>
        </a>
        <a href="{{ route('monitoring.static-ip', array_merge(request()->only(['mikrotik_id','reseller_id']), ['flag' => 'unregistered'])) }}"
           class="flex items-center gap-2 whitespace-nowrap {{ request('flag')==='unregistered' ? 'text-rose-600 font-semibold' : 'text-gray-700' }}">
            <i class="fas fa-circle-exclamation text-rose-500"></i>
            <span class="text-xs text-gray-500">Tidak Terdaftar:</span>
            <span class="text-lg font-bold text-rose-600">{{ $stats['unregistered'] }}</span>
        </a>
    </div>

    @if(!empty($deviceErrors))
    <div class="bg-amber-50 border border-amber-200 text-amber-800 px-4 py-2.5 rounded-xl text-sm">
        <i class="fas fa-triangle-exclamation mr-1"></i>
        Beberapa router tidak bisa diakses: {{ implode(', ', $deviceErrors) }}
    </div>
    @endif

    {{-- Filters --}}
    <div class="bg-white rounded-xl border border-gray-200 p-3">
        <form method="GET" class="flex flex-wrap items-center gap-2">
            {{-- Filter Router --}}
            <div class="flex items-center gap-1.5">
                <label class="text-[11px] font-medium text-gray-500 uppercase tracking-wider">Router</label>
                <select name="mikrotik_id" class="px-3 py-1.5 border border-gray-300 rounded-lg text-sm bg-white">
                    <option value="">Semua Router</option>
                    @foreach($allDevices as $d)
                    <option value="{{ $d->id }}" @selected(request('mikrotik_id') == $d->id)>{{ $d->name }} ({{ $d->host }})</option>
                    @endforeach
                </select>
            </div>

            {{-- Filter Reseller --}}
            <div class="flex items-center gap-1.5">
                <label class="text-[11px] font-medium text-gray-500 uppercase tracking-wider">Reseller</label>
                <select name="reseller_id" class="px-3 py-1.5 border border-gray-300 rounded-lg text-sm bg-white">
                    <option value="">Semua Reseller</option>
                    <option value="0" @selected(request('reseller_id') === '0')>Admin / ISP</option>
                    @foreach($resellers as $r)
                    <option value="{{ $r->id }}" @selected(request('reseller_id') == $r->id)>{{ $r->name }}</option>
                    @endforeach
                </select>
            </div>

            {{-- Filter Status (Cocok / Tidak Cocok) --}}
            <div class="flex items-center gap-1.5">
                <label class="text-[11px] font-medium text-gray-500 uppercase tracking-wider">Status</label>
                <select name="flag" class="px-3 py-1.5 border border-gray-300 rounded-lg text-sm bg-white">
                    <option value="">Semua</option>
                    <option value="registered"   @selected(request('flag')==='registered')>✓ Cocok (Terdaftar)</option>
                    <option value="unregistered" @selected(request('flag')==='unregistered')>✗ Tidak Cocok</option>
                </select>
            </div>

            <button class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-gray-800 text-white text-sm font-medium rounded-lg hover:bg-gray-700">
                <i class="fas fa-filter text-xs"></i> Filter
            </button>
            {{-- Per-page selector --}}
            <div class="flex items-center gap-1.5">
                <label class="text-[11px] font-medium text-gray-500 uppercase tracking-wider">Per Halaman</label>
                <select name="per_page" onchange="this.form.submit()"
                        class="px-3 py-1.5 border border-gray-300 rounded-lg text-sm bg-white">
                    <option value="10"  @selected(($perPage ?? 10) == 10)>10</option>
                    <option value="25"  @selected(($perPage ?? 10) == 25)>25</option>
                    <option value="50"  @selected(($perPage ?? 10) == 50)>50</option>
                    <option value="100" @selected(($perPage ?? 10) == 100)>100</option>
                    <option value="all" @selected(($perPage ?? 10) === 'all')>Semua</option>
                </select>
            </div>

            @if(request()->hasAny(['mikrotik_id','reseller_id','flag','per_page']))
            <a href="{{ route('monitoring.static-ip') }}" class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-gray-100 text-gray-600 text-sm font-medium rounded-lg hover:bg-gray-200">Reset</a>
            @endif
        </form>
    </div>

    {{-- Bulk action bar (muncul saat ada item di-select) --}}
    <div id="bulk-action-bar" class="hidden bg-indigo-50 border border-indigo-200 rounded-xl px-4 py-3 flex items-center justify-between gap-3 flex-wrap">
        <div class="text-sm text-indigo-900">
            <i class="fas fa-check-square mr-1.5"></i>
            <span id="bulk-count">0</span> entry dipilih
        </div>
        <div class="flex items-center gap-2 flex-wrap">
            <button type="button" onclick="bulkAction('isolir')"
                    class="inline-flex items-center gap-1.5 px-3 py-1.5 text-sm font-medium bg-amber-500 text-white rounded-lg hover:bg-amber-600">
                <i class="fas fa-ban"></i> Isolir
            </button>
            <button type="button" onclick="bulkAction('disable')"
                    class="inline-flex items-center gap-1.5 px-3 py-1.5 text-sm font-medium bg-slate-500 text-white rounded-lg hover:bg-slate-600">
                <i class="fas fa-power-off"></i> Disable
            </button>
            <button type="button" onclick="bulkAction('enable')"
                    class="inline-flex items-center gap-1.5 px-3 py-1.5 text-sm font-medium bg-emerald-500 text-white rounded-lg hover:bg-emerald-600">
                <i class="fas fa-check"></i> Enable
            </button>
            <button type="button" onclick="bulkAction('remove')"
                    class="inline-flex items-center gap-1.5 px-3 py-1.5 text-sm font-medium bg-rose-600 text-white rounded-lg hover:bg-rose-700">
                <i class="fas fa-trash"></i> Hapus
            </button>
            <button type="button" onclick="clearSelection()"
                    class="inline-flex items-center gap-1.5 px-3 py-1.5 text-sm font-medium bg-white border border-gray-300 text-gray-700 rounded-lg hover:bg-gray-50">
                Batal
            </button>
        </div>
    </div>

    {{-- Table --}}
    <div class="bg-white rounded-xl border border-gray-200 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-gray-600 uppercase text-[10px] tracking-wider">
                    <tr>
                        <th class="px-3 py-2.5 text-center w-10">
                            <input type="checkbox" id="select-all" onclick="toggleSelectAll()" class="rounded">
                        </th>
                        <th class="px-4 py-2.5 text-left">IP Address</th>
                        <th class="px-4 py-2.5 text-left">MikroTik</th>
                        <th class="px-4 py-2.5 text-left">Reseller</th>
                        <th class="px-4 py-2.5 text-left">Comment</th>
                        <th class="px-4 py-2.5 text-center">Status Daftar</th>
                        <th class="px-4 py-2.5 text-left">Pelanggan</th>
                        <th class="px-4 py-2.5 text-center">Layanan</th>
                        <th class="px-4 py-2.5 text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                @forelse($entries as $e)
                    <tr class="hover:bg-gray-50 {{ !$e['registered'] ? 'bg-rose-50/40' : '' }} {{ $e['disabled'] ? 'opacity-60' : '' }}">
                        <td class="px-3 py-2.5 text-center">
                            <input type="checkbox" class="row-check rounded"
                                   data-mikrotik-id="{{ $e['mikrotik_id'] }}"
                                   data-address="{{ $e['address'] }}"
                                   onclick="updateBulkBar()">
                        </td>
                        <td class="px-4 py-2.5 font-mono font-semibold">
                            {{ $e['address'] }}
                            @if($e['disabled'])
                                <span class="ml-1 text-[10px] px-1.5 py-0.5 bg-gray-200 text-gray-600 rounded">disabled</span>
                            @endif
                            @if($e['dynamic'])
                                <span class="ml-1 text-[10px] px-1.5 py-0.5 bg-purple-100 text-purple-600 rounded" title="Entry dinamis dari MikroTik (dari rule/blacklist), tidak bisa di-action via API">dynamic</span>
                            @endif
                        </td>
                        <td class="px-4 py-2.5">{{ $e['mikrotik_name'] }}</td>
                        <td class="px-4 py-2.5 text-xs text-gray-500">{{ $e['reseller_name'] ?? 'Admin / ISP' }}</td>
                        <td class="px-4 py-2.5 text-xs text-gray-500 truncate max-w-[200px]" title="{{ $e['comment'] }}">{{ $e['comment'] ?: '-' }}</td>
                        <td class="px-4 py-2.5 text-center">
                            @if($e['registered'] && ($e['registered_via'] ?? null) === 'pool')
                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-medium bg-sky-100 text-sky-700" title="IP masuk dalam IP Pool: {{ $e['pool_name'] }}">
                                    <i class="fas fa-layer-group"></i> Terdaftar (Pool)
                                </span>
                            @elseif($e['registered'])
                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-medium bg-emerald-100 text-emerald-700">
                                    <i class="fas fa-check-circle"></i> Terdaftar
                                </span>
                            @else
                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-medium bg-rose-100 text-rose-700">
                                    <i class="fas fa-circle-exclamation"></i> Belum
                                </span>
                            @endif
                        </td>
                        <td class="px-4 py-2.5">
                            @if($e['customer_id'])
                                <div class="font-medium text-gray-800">{{ $e['customer_name'] }}</div>
                                <div class="text-[11px] text-gray-400 font-mono">{{ $e['customer_id'] }}</div>
                            @elseif(($e['registered_via'] ?? null) === 'pool')
                                <div class="text-[11px] text-sky-600"><i class="fas fa-layer-group mr-1"></i>IP Pool: {{ $e['pool_name'] }}</div>
                            @else
                                <span class="text-xs text-gray-400">—</span>
                            @endif
                        </td>
                        <td class="px-4 py-2.5 text-center">
                            @if($e['cust_status'])
                                @php
                                    $sv = $e['cust_service'] ?: $e['cust_status'];
                                    $cls = match(true) {
                                        $sv === 'isolir'             => 'bg-amber-100 text-amber-700',
                                        $e['cust_status'] === 'active' => 'bg-emerald-100 text-emerald-700',
                                        $e['cust_status'] === 'inactive' => 'bg-gray-200 text-gray-600',
                                        default                      => 'bg-blue-100 text-blue-700',
                                    };
                                @endphp
                                <span class="inline-block px-2 py-0.5 rounded-full text-[10px] font-medium {{ $cls }}">
                                    {{ ucfirst($sv) }}
                                </span>
                            @else
                                <span class="text-[10px] text-gray-300">—</span>
                            @endif
                        </td>
                        <td class="px-4 py-2.5 text-center whitespace-nowrap">
                            <button type="button"
                                    class="action-btn inline-flex items-center gap-1 px-2 py-1 text-[11px] font-medium bg-amber-100 text-amber-700 rounded-md hover:bg-amber-200 transition-colors"
                                    data-action="isolir"
                                    data-mikrotik-id="{{ $e['mikrotik_id'] }}"
                                    data-mikrotik-name="{{ $e['mikrotik_name'] }}"
                                    data-address="{{ $e['address'] }}"
                                    title="Pindahkan ke address-list ISOLIR">
                                <i class="fas fa-ban"></i> Isolir
                            </button>
                            <button type="button"
                                    class="action-btn inline-flex items-center gap-1 px-2 py-1 text-[11px] font-medium bg-rose-100 text-rose-700 rounded-md hover:bg-rose-200 transition-colors ml-1"
                                    data-action="remove"
                                    data-mikrotik-id="{{ $e['mikrotik_id'] }}"
                                    data-mikrotik-name="{{ $e['mikrotik_name'] }}"
                                    data-address="{{ $e['address'] }}"
                                    title="Hapus dari address-list localnet">
                                <i class="fas fa-trash"></i> Hapus
                            </button>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="9" class="text-center text-sm text-gray-400 py-10">
                            @if(!empty($deviceErrors))
                                Tidak ada data — semua router gagal diakses.
                            @else
                                Tidak ada entry di address-list <code>localnet</code>.
                            @endif
                        </td>
                    </tr>
                @endforelse
                </tbody>
            </table>
        </div>

        @if(isset($paginator) && $paginator->hasPages())
        <div class="px-5 py-3 border-t border-gray-100">
            {{ $paginator->withQueryString()->links() }}
        </div>
        @endif
    </div>

    <div class="text-xs text-gray-400">
        <i class="fas fa-info-circle mr-1"></i>
        Sumber data: <code>/ip firewall address-list</code> list=<code>localnet</code>. Cross-check ke <code>customers.ip_address</code> di Perusahaan A &amp; B (hanya yang <code>connection_type=static</code>).
    </div>
</div>

{{-- Confirmation Modal --}}
<div id="confirm-modal" class="hidden fixed inset-0 z-50 bg-black/50 flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-md">
        <div class="px-5 py-4 border-b border-gray-200">
            <h3 id="confirm-title" class="text-lg font-bold text-gray-800 flex items-center gap-2">
                <i id="confirm-icon" class="fas fa-question-circle text-amber-500"></i>
                <span>Konfirmasi</span>
            </h3>
        </div>
        <div class="px-5 py-4">
            <p id="confirm-message" class="text-sm text-gray-700 whitespace-pre-line"></p>
        </div>
        <div class="flex items-center justify-end gap-2 px-5 py-3 border-t border-gray-200 bg-gray-50 rounded-b-2xl">
            <button type="button" onclick="closeConfirmModal()"
                    class="px-4 py-2 text-sm font-medium bg-white border border-gray-300 text-gray-700 rounded-lg hover:bg-gray-50">
                Batal
            </button>
            <button type="button" id="confirm-ok-btn"
                    class="px-4 py-2 text-sm font-medium text-white rounded-lg">
                Ya, Lanjut
            </button>
        </div>
    </div>
</div>

{{-- Toast notification container --}}
<div id="toast-container" class="fixed top-4 right-4 z-50 space-y-2 max-w-md"></div>

<script>
const CSRF = '{{ csrf_token() }}';
const URLS = {
    isolir: '{{ route('monitoring.static-ip.isolir') }}',
    remove: '{{ route('monitoring.static-ip.remove') }}',
    bulk:   '{{ route('monitoring.static-ip.bulk') }}',
};

// ESC close confirm modal
document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape' && !document.getElementById('confirm-modal').classList.contains('hidden')) {
        closeConfirmModal();
    }
});

// ── Custom Confirm Modal (lebih reliable dari native confirm) ─────────
let _confirmResolve = null;

function customConfirm(opts) {
    return new Promise(resolve => {
        const modal = document.getElementById('confirm-modal');
        const titleEl = document.querySelector('#confirm-title span');
        const iconEl = document.getElementById('confirm-icon');
        const msgEl = document.getElementById('confirm-message');
        const okBtn = document.getElementById('confirm-ok-btn');

        titleEl.textContent = opts.title || 'Konfirmasi';
        msgEl.textContent = opts.message || 'Lanjutkan?';
        iconEl.className = 'fas ' + (opts.icon || 'fa-question-circle') + ' ' + (opts.iconColor || 'text-amber-500');

        // OK button color based on action type
        okBtn.className = 'px-4 py-2 text-sm font-medium text-white rounded-lg ' +
            (opts.okBtnClass || 'bg-amber-500 hover:bg-amber-600');
        okBtn.textContent = opts.okText || 'Ya, Lanjut';

        _confirmResolve = resolve;
        modal.classList.remove('hidden');

        okBtn.onclick = () => {
            modal.classList.add('hidden');
            resolve(true);
            _confirmResolve = null;
        };
    });
}

function closeConfirmModal() {
    document.getElementById('confirm-modal').classList.add('hidden');
    if (_confirmResolve) { _confirmResolve(false); _confirmResolve = null; }
}

// ── Toast Notification ───────────────────────────────────────────────
function showToast(type, message, detail = '') {
    const container = document.getElementById('toast-container');
    const colors = {
        success: { bg: 'bg-emerald-500', icon: 'fa-check-circle' },
        error:   { bg: 'bg-rose-500',    icon: 'fa-circle-xmark'  },
        warning: { bg: 'bg-amber-500',   icon: 'fa-triangle-exclamation' },
        info:    { bg: 'bg-blue-500',    icon: 'fa-circle-info' },
    };
    const c = colors[type] || colors.info;

    const toast = document.createElement('div');
    toast.className = `${c.bg} text-white rounded-xl shadow-lg px-4 py-3 transform transition-all duration-300 translate-x-full opacity-0`;
    toast.innerHTML = `
        <div class="flex items-start gap-3">
            <i class="fas ${c.icon} text-xl mt-0.5"></i>
            <div class="flex-1 min-w-0">
                <div class="font-medium text-sm">${escapeHtml(message)}</div>
                ${detail ? `<div class="text-xs opacity-90 mt-1 break-words">${escapeHtml(detail)}</div>` : ''}
            </div>
            <button type="button" onclick="this.parentElement.parentElement.remove()" class="text-white/80 hover:text-white">
                <i class="fas fa-times text-sm"></i>
            </button>
        </div>
    `;
    container.appendChild(toast);

    // Animate in
    requestAnimationFrame(() => {
        toast.classList.remove('translate-x-full', 'opacity-0');
    });

    // Auto-remove
    setTimeout(() => {
        toast.classList.add('translate-x-full', 'opacity-0');
        setTimeout(() => toast.remove(), 350);
    }, type === 'error' ? 8000 : 4000);
}

function escapeHtml(s) {
    return String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
}

// ── Single-row actions (via event delegation) ────────────────────────
document.addEventListener('click', async (e) => {
    const btn = e.target.closest('.action-btn');
    if (!btn) return;

    const action       = btn.dataset.action;
    const mikrotikId   = parseInt(btn.dataset.mikrotikId);
    const mikrotikName = btn.dataset.mikrotikName;
    const address      = btn.dataset.address;

    const confirmOpts = {
        isolir: {
            title: 'Isolir IP Static',
            message: `Pindahkan IP ${address} ke address-list ISOLIR di ${mikrotikName}?\n\nIP akan dihapus dari list localnet. Pelanggan terkait akan di-set status isolir.`,
            icon: 'fa-ban', iconColor: 'text-amber-500',
            okBtnClass: 'bg-amber-500 hover:bg-amber-600',
            okText: 'Ya, Isolir',
        },
        remove: {
            title: 'Hapus IP dari MikroTik',
            message: `Hapus IP ${address} dari address-list localnet di ${mikrotikName}?\n\nAksi ini PERMANEN. Pelanggan yang pakai IP ini bisa kehilangan akses.`,
            icon: 'fa-trash', iconColor: 'text-rose-500',
            okBtnClass: 'bg-rose-600 hover:bg-rose-700',
            okText: 'Ya, Hapus',
        },
    }[action];

    if (!await customConfirm(confirmOpts)) return;

    // Disable button selama proses
    btn.disabled = true;
    btn.style.opacity = '0.5';

    try {
        const r = await fetch(URLS[action], {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF, 'Accept': 'application/json' },
            body: JSON.stringify({ mikrotik_id: mikrotikId, address }),
        });

        let j;
        try { j = await r.json(); } catch (_) { j = { message: 'Server response bukan JSON valid' }; }

        if (r.ok && j.success) {
            showToast('success', j.message || `${action} berhasil`);
            setTimeout(() => location.reload(), 1200);
        } else {
            const errMsg = j.message || `HTTP ${r.status} — coba lagi`;
            showToast('error', `Gagal ${action} ${address}`, errMsg);
        }
    } catch (err) {
        showToast('error', `Network error saat ${action}`, err.message);
    } finally {
        btn.disabled = false;
        btn.style.opacity = '1';
    }
});

// ── Bulk selection ────────────────────────────────────────────────────
function toggleSelectAll() {
    const master = document.getElementById('select-all');
    document.querySelectorAll('.row-check').forEach(cb => { cb.checked = master.checked; });
    updateBulkBar();
}

function updateBulkBar() {
    const checked = document.querySelectorAll('.row-check:checked');
    const bar     = document.getElementById('bulk-action-bar');
    const count   = document.getElementById('bulk-count');
    count.textContent = checked.length;
    bar.classList.toggle('hidden', checked.length === 0);

    // Sync select-all checkbox state
    const all = document.querySelectorAll('.row-check');
    const master = document.getElementById('select-all');
    master.checked = all.length > 0 && checked.length === all.length;
    master.indeterminate = checked.length > 0 && checked.length < all.length;
}

function clearSelection() {
    document.querySelectorAll('.row-check, #select-all').forEach(cb => { cb.checked = false; });
    updateBulkBar();
}

function getSelectedItems() {
    return Array.from(document.querySelectorAll('.row-check:checked')).map(cb => ({
        mikrotik_id: parseInt(cb.dataset.mikrotikId),
        address:     cb.dataset.address,
    }));
}

async function bulkAction(action) {
    const items = getSelectedItems();
    if (items.length === 0) { showToast('warning', 'Tidak ada entry yang dipilih'); return; }

    const opts = {
        isolir: {
            title: `Isolir ${items.length} IP`,
            message: `Pindahkan ${items.length} IP ke address-list ISOLIR?\n\nPelanggan terkait (jika ada) akan di-set isolir.`,
            icon: 'fa-ban', iconColor: 'text-amber-500',
            okBtnClass: 'bg-amber-500 hover:bg-amber-600',
            okText: 'Ya, Isolir Semua',
        },
        remove: {
            title: `Hapus ${items.length} IP`,
            message: `Hapus ${items.length} IP dari address-list localnet?\n\nAksi PERMANEN — IP tidak bisa di-restore otomatis.`,
            icon: 'fa-trash', iconColor: 'text-rose-500',
            okBtnClass: 'bg-rose-600 hover:bg-rose-700',
            okText: 'Ya, Hapus Semua',
        },
        disable: {
            title: `Disable ${items.length} IP`,
            message: `Disable ${items.length} entry di address-list?\n\nEntry tetap ada tapi tidak match firewall rule.\nBisa di-enable lagi nanti.`,
            icon: 'fa-power-off', iconColor: 'text-slate-500',
            okBtnClass: 'bg-slate-500 hover:bg-slate-600',
            okText: 'Ya, Disable',
        },
        enable: {
            title: `Enable ${items.length} IP`,
            message: `Enable kembali ${items.length} entry di address-list?`,
            icon: 'fa-check', iconColor: 'text-emerald-500',
            okBtnClass: 'bg-emerald-500 hover:bg-emerald-600',
            okText: 'Ya, Enable',
        },
    }[action];

    if (!await customConfirm(opts)) return;

    try {
        const r = await fetch(URLS.bulk, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF, 'Accept': 'application/json' },
            body: JSON.stringify({ action, items }),
        });
        let j;
        try { j = await r.json(); } catch (_) { j = { message: 'Server response bukan JSON' }; }

        const errDetail = (j.errors && j.errors.length) ? j.errors.slice(0, 3).join(' | ') : '';
        if (r.ok && j.success) {
            showToast('success', j.message || 'Bulk action berhasil', errDetail);
            setTimeout(() => location.reload(), 1200);
        } else if (j.ok > 0) {
            showToast('warning', j.message || 'Sebagian gagal', errDetail);
            setTimeout(() => location.reload(), 1500);
        } else {
            showToast('error', j.message || 'Bulk action gagal', errDetail);
        }
        if (j.errors && j.errors.length) console.warn('Bulk errors:', j.errors);
    } catch (e) {
        showToast('error', 'Network error', e.message);
    }
}
</script>
@endsection
