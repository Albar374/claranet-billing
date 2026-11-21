@extends('layouts.app')
@section('title', 'Monitoring PPPoE')
@section('breadcrumb')
<span class="text-gray-400"><i class="fas fa-chart-line mr-1"></i> Monitoring</span>
<span class="mx-1 text-gray-300">/</span>
<span class="text-gray-700">PPPoE</span>
@endsection

@section('content')
<div class="space-y-4">
    {{-- Panel hasil/error isolir — tampil di halaman (tidak bisa di-suppress browser spt alert) --}}
    <div id="isolir-result" class="hidden rounded-xl border px-4 py-3 text-sm"></div>
    <div class="flex items-start justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Monitoring PPPoE</h1>
            <p class="text-gray-500 text-sm mt-1">Sesi PPPoE yang sedang aktif pada seluruh router MikroTik.</p>
        </div>
        <div class="flex gap-2 flex-wrap">
            {{-- Shortcut: isolir SEMUA PPPoE tidak terdaftar (yang tampil di tabel saat ini) --}}
            @php
                $unmatchedCount = collect($sessions->items() ?? $sessions)
                    ->filter(fn($s) => empty($s['customer_name']) && !empty($s['username']))
                    ->count();
            @endphp
            @if($unmatchedCount > 0)
            <button type="button" onclick="isolirAllUnmatched()" id="isolir-all-btn"
                    class="inline-flex items-center gap-2 px-4 py-2 bg-red-600 text-white text-sm font-medium rounded-xl hover:bg-red-700"
                    title="Pilih & isolir semua PPPoE tidak terdaftar yang tampil ({{ $unmatchedCount }})">
                <i class="fas fa-ban"></i> Isolir {{ $unmatchedCount }} Tidak Terdaftar
            </button>
            @endif
            <form method="GET" class="flex">
                <button type="submit" class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700">
                    <i class="fas fa-rotate-right"></i> Refresh
                </button>
            </form>
        </div>
    </div>

    {{-- Stats --}}
    <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
        <div class="bg-white rounded-xl border border-gray-200 p-4">
            <p class="text-xs text-gray-400 mb-1">Total Sesi Aktif</p>
            <p class="text-xl font-bold text-emerald-600">{{ $stats['total_sessions'] }}</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-200 p-4">
            <p class="text-xs text-gray-400 mb-1">MikroTik Discan</p>
            <p class="text-xl font-bold text-gray-800">{{ $stats['devices_scanned'] }} / {{ $stats['devices_total'] }}</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-200 p-4">
            <p class="text-xs text-gray-400 mb-1">Pelanggan Cocok</p>
            <p class="text-xl font-bold text-blue-600">{{ $stats['matched'] }}</p>
        </div>
        <a href="{{ route('monitoring.pppoe', array_merge(request()->only(['q','mikrotik_id','reseller_id','per_page']), ['match' => 'unmatched'])) }}"
           class="bg-white rounded-xl border p-4 transition-colors hover:bg-amber-50 {{ request('match')==='unmatched' ? 'border-amber-400 ring-2 ring-amber-200' : 'border-gray-200' }}"
           title="Klik untuk tampilkan hanya PPPoE yang belum cocok">
            <p class="text-xs text-gray-400 mb-1">Belum Cocok <i class="fas fa-filter text-[9px] ml-0.5"></i></p>
            <p class="text-xl font-bold text-amber-600">{{ $stats['unmatched'] ?? ($stats['total_sessions'] - $stats['matched']) }}</p>
        </a>
    </div>

    @if(!empty($deviceErrors))
    <div class="bg-amber-50 border border-amber-200 text-amber-800 px-4 py-2.5 rounded-xl text-sm">
        <i class="fas fa-triangle-exclamation mr-1"></i>
        Beberapa router tidak bisa diakses: {{ implode(', ', $deviceErrors) }}
    </div>
    @endif

    {{-- Filter & Table --}}
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm">
        <form method="GET" class="p-4 border-b border-gray-100 flex flex-wrap gap-2">
            <input type="text" name="q" value="{{ request('q') }}"
                   placeholder="Cari username / IP / MAC / nama pelanggan / comment…"
                   class="flex-1 min-w-[240px] border border-gray-300 rounded-lg px-3 py-1.5 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            <select name="mikrotik_id" class="border border-gray-300 rounded-lg px-3 py-1.5 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                <option value="">— Semua MikroTik —</option>
                @foreach($devices as $d)
                <option value="{{ $d->id }}" @selected((int) request('mikrotik_id') === $d->id)>{{ $d->name }} ({{ $d->host }})</option>
                @endforeach
            </select>
            <select name="reseller_id" class="border border-gray-300 rounded-lg px-3 py-1.5 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                <option value="">— Semua Reseller —</option>
                @foreach($resellers as $rs)
                <option value="{{ $rs->id }}" @selected((int) request('reseller_id') === $rs->id)>{{ $rs->name }}</option>
                @endforeach
            </select>
            <select name="match" class="border rounded-lg px-3 py-1.5 text-sm focus:outline-none focus:ring-2 focus:ring-amber-400 {{ request('match') ? 'border-amber-300 text-amber-700 bg-amber-50' : 'border-gray-300' }}">
                <option value="">— Semua Data —</option>
                <option value="unmatched" @selected(request('match')==='unmatched')>Belum Cocok (tanpa pelanggan)</option>
                <option value="matched"   @selected(request('match')==='matched')>Sudah Cocok</option>
            </select>
            <select name="per_page" class="border border-gray-300 rounded-lg px-3 py-1.5 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                @foreach([20, 50, 100, 200] as $n)
                <option value="{{ $n }}" @selected((int) request('per_page', 20) === $n)>{{ $n }} / hal</option>
                @endforeach
            </select>
            <button type="submit" class="px-3 py-1.5 rounded-lg bg-gray-700 text-white text-sm hover:bg-gray-800">
                <i class="fas fa-filter mr-1"></i> Filter
            </button>
            {{-- Export ke Excel mengikuti filter yang sedang aktif (q/mikrotik/reseller/match). --}}
            <a href="{{ route('monitoring.pppoe.export', request()->only(['q', 'mikrotik_id', 'reseller_id', 'match'])) }}"
               class="px-3 py-1.5 rounded-lg bg-emerald-600 text-white text-sm hover:bg-emerald-700">
                <i class="fas fa-file-excel mr-1"></i> Export Excel
            </a>
            @if(request()->hasAny(['q', 'mikrotik_id', 'reseller_id', 'match']))
            <a href="{{ route('monitoring.pppoe') }}" class="px-3 py-1.5 rounded-lg border border-gray-300 text-sm hover:bg-gray-50">Reset</a>
            @endif
        </form>

        {{-- Bulk action bar untuk PPPoE tidak terdaftar --}}
        <div id="bulk-bar" class="hidden flex items-center justify-between px-4 py-2.5 bg-amber-50 border-y border-amber-200">
            <span class="text-sm text-amber-800"><b id="bulk-count">0</b> PPPoE tidak terdaftar dipilih</span>
            <div class="flex gap-2">
                <button type="button" onclick="clearBulkSelection()" class="text-xs text-amber-600 hover:text-amber-800 underline">Batal pilih</button>
                <button type="button" onclick="isolirSelectedRows()" id="bulk-isolir-btn"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-red-600 text-white text-xs font-medium rounded-lg hover:bg-red-700">
                    <i class="fas fa-ban"></i> Ubah Profile ke ISOLIR
                </button>
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 border-b border-gray-200">
                    <tr>
                        <th class="px-2 py-2 w-8 text-center" title="Hanya bisa pilih PPPoE yang tidak terdaftar">
                            <input type="checkbox" id="row-check-all" onchange="toggleAllRows(this.checked)" class="w-4 h-4 rounded border-gray-300">
                        </th>
                        <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Status</th>
                        <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Username</th>
                        <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Pelanggan</th>
                        <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 uppercase">IP Sesi</th>
                        <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 uppercase">MAC (Caller-ID)</th>
                        <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Uptime</th>
                        <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Service</th>
                        <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Comment</th>
                        <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 uppercase">MikroTik / Reseller</th>
                        <th class="px-3 py-2 text-center text-xs font-semibold text-gray-500 uppercase">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($sessions as $s)
                    @php $isUnknown = empty($s['customer_name']); @endphp
                    <tr class="hover:bg-gray-50 {{ $isUnknown ? 'bg-amber-50/30' : '' }}">
                        <td class="px-2 py-2 text-center">
                            @if($isUnknown && !empty($s['username']))
                            <input type="checkbox" class="row-pick w-4 h-4 rounded border-gray-300"
                                   data-username="{{ $s['username'] }}"
                                   data-mikrotik-id="{{ $s['mikrotik_id'] }}"
                                   onchange="updateBulkBar()">
                            @else
                            <span class="text-gray-200" title="Sudah terdaftar di pelanggan"><i class="fas fa-lock text-[10px]"></i></span>
                            @endif
                        </td>
                        <td class="px-3 py-2">
                            @if($s['online'])
                            <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-full text-[11px] font-medium bg-emerald-100 text-emerald-700">
                                <span class="w-1.5 h-1.5 bg-emerald-500 rounded-full"></span> Online
                            </span>
                            @else
                            <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-full text-[11px] font-medium bg-gray-100 text-gray-500">
                                <span class="w-1.5 h-1.5 bg-gray-400 rounded-full"></span> —
                            </span>
                            @endif
                        </td>
                        <td class="px-3 py-2 font-mono text-xs text-gray-800">{{ $s['username'] }}</td>
                        <td class="px-3 py-2">
                            @if($s['customer_name'])
                                <div class="text-gray-800 text-xs">{{ $s['customer_name'] }}</div>
                                <div class="flex items-center gap-1.5 mt-0.5">
                                    <span class="font-mono text-[10px] text-gray-400">{{ $s['customer_id'] }}</span>
                                    <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-[9px] bg-green-100 text-green-700">
                                        <i class="fas fa-circle-check text-[8px]"></i> sudah ada pelanggan
                                    </span>
                                    @if(!empty($s['company_label']))
                                    <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[9px] bg-blue-100 text-blue-700">{{ $s['company_label'] }}</span>
                                    @endif
                                </div>
                            @else
                                <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-[10px] bg-amber-100 text-amber-700">
                                    <i class="fas fa-triangle-exclamation text-[9px]"></i> belum terdaftar
                                </span>
                            @endif
                        </td>
                        <td class="px-3 py-2 font-mono text-xs text-blue-700">{{ $s['ip'] ?: '—' }}</td>
                        <td class="px-3 py-2 font-mono text-[11px] text-gray-600">{{ $s['mac'] ?: '—' }}</td>
                        <td class="px-3 py-2 text-xs text-gray-700">{{ $s['uptime'] ?: '—' }}</td>
                        <td class="px-3 py-2">
                            <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-semibold bg-purple-50 text-purple-700">{{ strtoupper($s['service'] ?: 'pppoe') }}</span>
                        </td>
                        <td class="px-3 py-2 text-xs text-gray-600 max-w-[220px]">
                            @if(!empty($s['comment']))
                                <span class="break-words" title="{{ $s['comment'] }}">{{ $s['comment'] }}</span>
                            @else
                                <span class="text-gray-300">—</span>
                            @endif
                        </td>
                        <td class="px-3 py-2 text-xs">
                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] bg-blue-50 text-blue-700">
                                <i class="fas fa-server text-[9px]"></i> {{ $s['mikrotik_name'] }}
                            </span>
                            @if($s['reseller_name'])
                            <div class="mt-0.5">
                                <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-[10px] bg-purple-100 text-purple-700">
                                    <i class="fas fa-handshake text-[9px]"></i> {{ $s['reseller_name'] }}
                                </span>
                            </div>
                            @endif
                        </td>
                        <td class="px-3 py-2 text-center">
                            @if($isUnknown && !empty($s['username']))
                            <button type="button"
                                    onclick="isolirSingle({{ $s['mikrotik_id'] }}, '{{ addslashes($s['username']) }}', this)"
                                    class="inline-flex items-center gap-1 px-2 py-1 bg-red-600 hover:bg-red-700 text-white text-[11px] font-medium rounded-md"
                                    title="Set profile ke ISOLIR di MikroTik">
                                <i class="fas fa-ban text-[9px]"></i> Isolir
                            </button>
                            @else
                            <span class="text-gray-200 text-[10px]">—</span>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="11" class="px-4 py-12 text-center text-gray-400 text-sm">
                            <i class="fas fa-circle-nodes text-3xl text-gray-200 mb-2 block"></i>
                            Tidak ada sesi PPPoE aktif yang ditemukan.
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($sessions->hasPages())
        <div class="px-4 py-3 border-t border-gray-100">{{ $sessions->withQueryString()->links() }}</div>
        @endif
    </div>
</div>

{{-- Modal konfirmasi isolir (pengganti confirm() native yang bisa di-suppress browser) --}}
<div id="isolir-confirm" class="hidden fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/50">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-md">
        <div class="px-6 py-4 border-b border-gray-100 flex items-center gap-3">
            <div class="w-9 h-9 rounded-full bg-red-100 flex items-center justify-center flex-shrink-0">
                <i class="fas fa-ban text-red-600"></i>
            </div>
            <h3 class="font-semibold text-gray-800 text-sm">Konfirmasi Isolir</h3>
        </div>
        <div class="px-6 py-4">
            <p id="isolir-confirm-msg" class="text-sm text-gray-600 whitespace-pre-line"></p>
        </div>
        <div class="px-6 py-4 border-t border-gray-100 flex justify-end gap-2">
            <button type="button" id="isolir-confirm-cancel"
                    class="px-4 py-2 text-sm text-gray-600 border border-gray-200 rounded-lg hover:bg-gray-50">Batal</button>
            <button type="button" id="isolir-confirm-ok"
                    class="px-4 py-2 text-sm font-medium bg-red-600 text-white rounded-lg hover:bg-red-700">
                <i class="fas fa-ban mr-1"></i> Ya, Isolir
            </button>
        </div>
    </div>
</div>

@push('scripts')
<script>
// URL RELATIF (tanpa host/skema) agar fetch selalu memakai origin halaman saat ini —
// menghindari mixed-content/CORS bila APP_URL/proxy produksi memakai skema/host beda.
const PPPOE_ISOLIR_URL = '{{ route('monitoring.pppoe.isolir-mismatch', [], false) }}';
const PPPOE_CSRF       = '{{ csrf_token() }}';

function toggleAllRows(checked) {
    document.querySelectorAll('.row-pick').forEach(cb => cb.checked = checked);
    updateBulkBar();
}
function clearBulkSelection() {
    document.querySelectorAll('.row-pick').forEach(cb => cb.checked = false);
    document.getElementById('row-check-all').checked = false;
    updateBulkBar();
}
function updateBulkBar() {
    const checked = document.querySelectorAll('.row-pick:checked');
    const total   = document.querySelectorAll('.row-pick').length;
    const bar     = document.getElementById('bulk-bar');
    const cnt     = document.getElementById('bulk-count');
    const all     = document.getElementById('row-check-all');
    if (checked.length === 0) { bar.classList.add('hidden'); }
    else                     { bar.classList.remove('hidden'); cnt.textContent = checked.length; }
    if (all) all.checked = total > 0 && checked.length === total;
}

function _esc(s) {
    return String(s).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
}

// Tampilkan hasil/error di panel halaman (bukan alert — tidak bisa di-suppress browser).
function showIsolirResult(message, type, details) {
    const el = document.getElementById('isolir-result');
    if (!el) { alert(message); return; }
    const styles = {
        success: 'bg-emerald-50 border-emerald-200 text-emerald-800',
        error:   'bg-red-50 border-red-200 text-red-800',
        warn:    'bg-amber-50 border-amber-200 text-amber-800',
    };
    const icon = type === 'success' ? 'fa-circle-check' : (type === 'warn' ? 'fa-triangle-exclamation' : 'fa-circle-exclamation');
    let html = '<div class="flex items-start gap-2">'
        + '<i class="fas ' + icon + ' mt-0.5 flex-shrink-0"></i>'
        + '<div class="min-w-0"><div class="font-medium">' + _esc(message) + '</div>';
    if (details && details.length) {
        html += '<ul class="list-disc ml-5 mt-1 text-xs space-y-0.5">'
            + details.map(d => '<li>' + _esc(d) + '</li>').join('') + '</ul>';
    }
    html += '</div></div>';
    el.className = 'rounded-xl border px-4 py-3 text-sm ' + (styles[type] || styles.warn);
    el.innerHTML = html;
    el.classList.remove('hidden');
    el.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
}

// Konfirmasi via modal sendiri (pengganti confirm() native yang bisa di-suppress).
function confirmIsolir(message) {
    return new Promise(resolve => {
        const modal = document.getElementById('isolir-confirm');
        if (!modal) { resolve(window.confirm(message)); return; }
        document.getElementById('isolir-confirm-msg').textContent = message;
        modal.classList.remove('hidden');
        const ok     = document.getElementById('isolir-confirm-ok');
        const cancel = document.getElementById('isolir-confirm-cancel');
        const done = (val) => { modal.classList.add('hidden'); ok.onclick = null; cancel.onclick = null; resolve(val); };
        ok.onclick     = () => done(true);
        cancel.onclick = () => done(false);
    });
}

async function executeIsolir(items, triggerBtn) {
    const origHtml = triggerBtn ? triggerBtn.innerHTML : '';
    if (triggerBtn) {
        triggerBtn.disabled = true;
        triggerBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Memproses…';
    }
    // Umpan balik LANGSUNG di halaman begitu konfirmasi — bukti alur berjalan & bila
    // koneksi MikroTik lambat, user tidak melihat halaman "diam".
    showIsolirResult('Memproses isolir ' + items.length + ' PPPoE… menghubungi MikroTik, mohon tunggu.', 'warn');

    // Timeout supaya tidak menggantung selamanya bila ada MikroTik tak terjangkau.
    const ctrl = new AbortController();
    const timer = setTimeout(() => ctrl.abort(), 120000); // 2 menit
    try {
        const res = await fetch(PPPOE_ISOLIR_URL, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': PPPOE_CSRF,
                'Accept':       'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
            body: JSON.stringify({ items }),
            signal: ctrl.signal,
        });
        // Tangani HTTP error level (401/403/419/422/500) sebelum parse JSON.
        if (!res.ok) {
            let errBody = '';
            try { errBody = await res.text(); } catch {}
            let serverMsg = '';
            try { const j = JSON.parse(errBody); serverMsg = j.message || j.error || ''; } catch {}
            const hint = res.status === 419 ? ' (sesi kedaluwarsa — muat ulang halaman lalu coba lagi)' : '';
            throw new Error(serverMsg || `HTTP ${res.status}${hint} — ${errBody.slice(0, 200) || 'Tidak ada detail'}`);
        }
        const data = await res.json();
        // Tampilkan hasil di panel: hijau bila ada yang berhasil, merah bila semua gagal.
        showIsolirResult(
            data.message || 'Selesai.',
            data.success ? (data.fail > 0 ? 'warn' : 'success') : 'error',
            data.errors || []
        );
        // Reload agar tabel ter-refresh, TAPI beri jeda supaya pesan sempat terbaca.
        if (data.success) setTimeout(() => location.reload(), 2500);
    } catch (e) {
        console.error('[isolir-pppoe] error:', e);
        const msg = e.name === 'AbortError'
            ? 'Timeout: server terlalu lama merespons (MikroTik mungkin tak terjangkau). Coba lagi atau periksa koneksi router.'
            : 'Gagal isolir: ' + e.message;
        showIsolirResult(msg, 'error');
    } finally {
        clearTimeout(timer);
        if (triggerBtn) {
            triggerBtn.disabled = false;
            triggerBtn.innerHTML = origHtml;
        }
    }
}

async function isolirSelectedRows() {
    const rows = [...document.querySelectorAll('.row-pick:checked')];
    if (!rows.length) {
        showIsolirResult('Pilih minimal satu PPPoE tidak terdaftar dulu (centang kotak di kolom paling kiri).', 'warn');
        return;
    }
    const items = rows.map(cb => ({
        mikrotik_id: parseInt(cb.dataset.mikrotikId),
        username:    cb.dataset.username,
    }));
    if (!(await confirmIsolir(`Ubah profile ${items.length} PPPoE tidak terdaftar menjadi ISOLIR? Tindakan ini langsung diterapkan di MikroTik masing-masing.`))) return;
    await executeIsolir(items, document.getElementById('bulk-isolir-btn'));
}

// Shortcut: ambil SEMUA PPPoE tidak terdaftar di tabel saat ini, lalu isolir.
async function isolirAllUnmatched() {
    const all = [...document.querySelectorAll('.row-pick')];
    if (!all.length) {
        showIsolirResult('Tidak ada PPPoE tidak terdaftar di halaman ini.', 'warn');
        return;
    }
    const items = all.map(cb => ({
        mikrotik_id: parseInt(cb.dataset.mikrotikId),
        username:    cb.dataset.username,
    }));
    if (!(await confirmIsolir(`Isolir SEMUA ${items.length} PPPoE tidak terdaftar di halaman ini?\n\nProfile akan di-set ke ISOLIR di MikroTik masing-masing.`))) return;
    await executeIsolir(items, document.getElementById('isolir-all-btn'));
}

// Isolir 1 row saja (per-row action).
async function isolirSingle(mikrotikId, username, btn) {
    if (!username) return;
    if (!(await confirmIsolir(`Set profile PPPoE "${username}" ke ISOLIR di MikroTik?`))) return;
    await executeIsolir([{ mikrotik_id: parseInt(mikrotikId), username }], btn);
}
</script>
@endpush
@endsection
