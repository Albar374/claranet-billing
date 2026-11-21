@extends('layouts.app')
@section('title', 'Monitoring Invoice')
@section('breadcrumb')
<span class="text-gray-400"><i class="fas fa-chart-line mr-1"></i> Monitoring</span>
<span class="mx-1 text-gray-300">/</span>
<span class="text-gray-700">Invoice</span>
@endsection

@section('content')
@php
    $bulan = [1=>'Januari',2=>'Februari',3=>'Maret',4=>'April',5=>'Mei',6=>'Juni',
              7=>'Juli',8=>'Agustus',9=>'September',10=>'Oktober',11=>'November',12=>'Desember'];
@endphp

<div class="space-y-4">
    <div class="flex items-start justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Pelanggan Tanpa Invoice</h1>
            <p class="text-gray-500 text-sm mt-1">Daftar pelanggan aktif yang <strong>belum memiliki invoice</strong> di periode tertentu — siap di-generate batch.</p>
        </div>
        <div class="flex gap-2 flex-wrap">
            {{-- Cari invoice yang nomornya double di Perusahaan A & B (jumlah dihitung live) --}}
            <a href="{{ route('monitoring.invoice-double') }}"
               class="inline-flex items-center gap-2 px-3 py-2 {{ ($duplicateInvoiceCount ?? 0) > 0 ? 'bg-amber-600 hover:bg-amber-700' : 'bg-gray-500 hover:bg-gray-600' }} text-white text-sm font-medium rounded-xl">
                <i class="fas fa-clone"></i> Invoice Double
                <span class="inline-flex items-center justify-center min-w-[20px] h-5 px-1.5 rounded-full text-[11px] font-bold {{ ($duplicateInvoiceCount ?? 0) > 0 ? 'bg-white text-amber-700' : 'bg-white/30 text-white' }}">{{ $duplicateInvoiceCount ?? 0 }}</span>
            </a>
            <a href="{{ route('monitoring.missing-invoice.export', array_merge(['format' => 'excel'], request()->except(['page','per_page']))) }}"
               class="inline-flex items-center gap-2 px-3 py-2 bg-emerald-600 text-white text-sm font-medium rounded-xl hover:bg-emerald-700">
                <i class="fas fa-file-excel"></i> Export Excel
            </a>
            <a href="{{ route('monitoring.missing-invoice.export', array_merge(['format' => 'pdf'], request()->except(['page','per_page']))) }}"
               class="inline-flex items-center gap-2 px-3 py-2 bg-rose-600 text-white text-sm font-medium rounded-xl hover:bg-rose-700">
                <i class="fas fa-file-pdf"></i> Export PDF
            </a>
            <form method="GET" class="inline">
                @foreach(request()->except(['page']) as $k => $v)
                    <input type="hidden" name="{{ $k }}" value="{{ $v }}">
                @endforeach
                <button type="submit" class="inline-flex items-center gap-2 px-3 py-2 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700">
                    <i class="fas fa-rotate-right"></i> Refresh
                </button>
            </form>
        </div>
    </div>

    {{-- Stats inline 1 baris --}}
    <div class="bg-white rounded-xl border border-gray-200 px-4 py-3 flex items-center gap-6 overflow-x-auto">
        <div class="flex items-center gap-2 whitespace-nowrap pr-6 border-r border-gray-200">
            <i class="fas fa-calendar text-blue-500"></i>
            <span class="text-xs text-gray-500">Periode:</span>
            <span class="text-sm font-semibold text-blue-700">{{ $stats['period'] }}</span>
        </div>
        <div class="flex items-center gap-2 whitespace-nowrap">
            <i class="fas fa-users text-rose-500"></i>
            <span class="text-xs text-gray-500">Belum Ada Invoice:</span>
            <span class="text-lg font-bold text-rose-600">{{ $stats['total'] }}</span>
            <span class="text-xs text-gray-400">pelanggan</span>
        </div>
    </div>

    {{-- Filters --}}
    <div class="bg-white rounded-xl border border-gray-200 p-3">
        <form method="GET" class="flex flex-wrap items-center gap-2">
            {{-- Reseller --}}
            <div class="flex items-center gap-1.5">
                <label class="text-[11px] font-medium text-gray-500 uppercase tracking-wider">Reseller</label>
                <select name="reseller_id" class="px-3 py-1.5 border border-gray-300 rounded-lg text-sm bg-white">
                    <option value="">Semua</option>
                    <option value="0" @selected(request('reseller_id') === '0')>Admin / ISP</option>
                    @foreach($resellers as $r)
                    <option value="{{ $r->id }}" @selected(request('reseller_id') == $r->id)>{{ $r->name }}</option>
                    @endforeach
                </select>
            </div>

            {{-- Bulan --}}
            <div class="flex items-center gap-1.5">
                <label class="text-[11px] font-medium text-gray-500 uppercase tracking-wider">Bulan</label>
                <select name="month" class="px-3 py-1.5 border border-gray-300 rounded-lg text-sm bg-white">
                    @foreach($bulan as $num => $name)
                    <option value="{{ $num }}" @selected($month == $num)>{{ $name }}</option>
                    @endforeach
                </select>
            </div>

            {{-- Tahun --}}
            <div class="flex items-center gap-1.5">
                <label class="text-[11px] font-medium text-gray-500 uppercase tracking-wider">Tahun</label>
                <select name="year" class="px-3 py-1.5 border border-gray-300 rounded-lg text-sm bg-white">
                    @foreach($years as $y)
                    <option value="{{ $y }}" @selected($year == $y)>{{ $y }}</option>
                    @endforeach
                </select>
            </div>

            {{-- Search --}}
            <input type="text" name="search" value="{{ request('search') }}" placeholder="Cari nama/ID/WA..."
                   class="px-3 py-1.5 border border-gray-300 rounded-lg text-sm">

            {{-- Per-page --}}
            <div class="flex items-center gap-1.5">
                <label class="text-[11px] font-medium text-gray-500 uppercase tracking-wider">Per Halaman</label>
                <select name="per_page" onchange="this.form.submit()"
                        class="px-3 py-1.5 border border-gray-300 rounded-lg text-sm bg-white">
                    <option value="10"  @selected(($perPage ?? 10) == 10)>10</option>
                    <option value="25"  @selected(($perPage ?? 10) == 25)>25</option>
                    <option value="50"  @selected(($perPage ?? 10) == 50)>50</option>
                    <option value="100" @selected(($perPage ?? 10) == 100)>100</option>
                </select>
            </div>

            <button class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-gray-800 text-white text-sm font-medium rounded-lg hover:bg-gray-700">
                <i class="fas fa-filter text-xs"></i> Filter
            </button>
            @if(request()->hasAny(['reseller_id','month','year','search','per_page']))
            <a href="{{ route('monitoring.missing-invoice') }}" class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-gray-100 text-gray-600 text-sm font-medium rounded-lg hover:bg-gray-200">Reset</a>
            @endif
        </form>
    </div>

    {{-- Bulk action bar --}}
    <div id="bulk-action-bar" class="hidden bg-indigo-50 border border-indigo-200 rounded-xl px-4 py-3 flex items-center justify-between gap-3 flex-wrap">
        <div class="text-sm text-indigo-900">
            <i class="fas fa-check-square mr-1.5"></i>
            <span id="bulk-count">0</span> pelanggan dipilih
        </div>
        <div class="flex items-center gap-2 flex-wrap">
            <button type="button" onclick="openPreviewModal()"
                    class="inline-flex items-center gap-1.5 px-3 py-1.5 text-sm font-medium bg-emerald-500 text-white rounded-lg hover:bg-emerald-600">
                <i class="fas fa-file-circle-plus"></i> Generate Invoice
            </button>
            <button type="button" onclick="clearSelection()"
                    class="inline-flex items-center gap-1.5 px-3 py-1.5 text-sm font-medium bg-white border border-gray-300 text-gray-700 rounded-lg hover:bg-gray-50">
                Batal
            </button>
        </div>
    </div>

    {{-- Result Modal (tampil setelah generate) --}}
    <div id="result-modal" class="hidden fixed inset-0 z-50 bg-black/50 flex items-center justify-center p-4 overflow-y-auto">
        <div class="bg-white rounded-2xl shadow-2xl w-full max-w-2xl my-8">
            <div id="result-header" class="flex items-center justify-between px-5 py-4 border-b border-gray-200">
                <h2 class="text-lg font-bold text-gray-800 flex items-center gap-2">
                    <i id="result-icon" class="fas fa-check-circle text-emerald-500 text-xl"></i>
                    <span id="result-title">Generate Selesai</span>
                </h2>
                <button type="button" onclick="closeResultModal()" class="text-gray-400 hover:text-gray-700">
                    <i class="fas fa-times text-xl"></i>
                </button>
            </div>

            <div class="px-5 py-4 space-y-4">
                {{-- Summary cards --}}
                <div class="grid grid-cols-3 gap-3">
                    <div class="bg-emerald-50 border border-emerald-100 rounded-lg p-3 text-center">
                        <div class="text-xs text-gray-500 uppercase tracking-wider">Sukses</div>
                        <div class="text-3xl font-bold text-emerald-700" id="result-ok">0</div>
                        <div class="text-[10px] text-gray-400">invoice dibuat</div>
                    </div>
                    <div class="bg-amber-50 border border-amber-100 rounded-lg p-3 text-center">
                        <div class="text-xs text-gray-500 uppercase tracking-wider">Dilewati</div>
                        <div class="text-3xl font-bold text-amber-700" id="result-skip">0</div>
                        <div class="text-[10px] text-gray-400">sudah ada</div>
                    </div>
                    <div class="bg-rose-50 border border-rose-100 rounded-lg p-3 text-center">
                        <div class="text-xs text-gray-500 uppercase tracking-wider">Gagal</div>
                        <div class="text-3xl font-bold text-rose-700" id="result-fail">0</div>
                        <div class="text-[10px] text-gray-400">perlu cek</div>
                    </div>
                </div>

                {{-- Created invoices (with links) --}}
                <div id="result-created-wrap" class="hidden">
                    <div class="text-xs text-gray-500 uppercase tracking-wider mb-2 flex items-center gap-1.5">
                        <i class="fas fa-file-circle-check text-emerald-500"></i>
                        <span>Invoice yang Berhasil Dibuat</span>
                    </div>
                    <div id="result-created" class="space-y-1.5 max-h-72 overflow-y-auto"></div>
                </div>

                {{-- Error list --}}
                <div id="result-errors-wrap" class="hidden">
                    <div class="text-xs text-gray-500 uppercase tracking-wider mb-2 flex items-center gap-1.5">
                        <i class="fas fa-circle-exclamation text-rose-500"></i>
                        <span>Detail Gagal</span>
                    </div>
                    <div id="result-errors" class="space-y-2 max-h-72 overflow-y-auto"></div>
                </div>
            </div>

            <div class="flex items-center justify-end gap-2 px-5 py-3 border-t border-gray-200 bg-gray-50 rounded-b-2xl">
                <button type="button" onclick="closeResultModalAndReload()"
                        class="inline-flex items-center gap-1.5 px-4 py-2 text-sm font-medium bg-emerald-500 text-white rounded-lg hover:bg-emerald-600">
                    <i class="fas fa-check"></i> OK
                </button>
            </div>
        </div>
    </div>

    {{-- Preview Modal --}}
    <div id="preview-modal" class="hidden fixed inset-0 z-50 bg-black/50 flex items-center justify-center p-4 overflow-y-auto">
        <div class="bg-white rounded-2xl shadow-2xl w-full max-w-2xl my-8">
            <div class="flex items-center justify-between px-5 py-4 border-b border-gray-200">
                <h2 class="text-lg font-bold text-gray-800 flex items-center gap-2">
                    <i class="fas fa-file-circle-plus text-emerald-500"></i>
                    Preview Generate Invoice
                </h2>
                <button type="button" onclick="closePreviewModal()" class="text-gray-400 hover:text-gray-700">
                    <i class="fas fa-times text-xl"></i>
                </button>
            </div>

            <div class="px-5 py-4 space-y-4">
                {{-- Period --}}
                <div class="bg-blue-50 border border-blue-100 rounded-lg px-3 py-2">
                    <div class="text-xs text-gray-500 uppercase tracking-wider mb-0.5">Periode</div>
                    <div class="text-sm font-semibold text-blue-700">{{ $stats['period'] }}</div>
                </div>

                {{-- Date inputs --}}
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">
                            <i class="fas fa-calendar text-blue-500 mr-1"></i> Tanggal Invoice
                        </label>
                        <input type="date" id="preview-invoice-date" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">
                            <i class="fas fa-clock text-amber-500 mr-1"></i> Jatuh Tempo
                        </label>
                        <input type="date" id="preview-due-date" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm">
                    </div>
                </div>

                {{-- Breakdown ISP vs Reseller --}}
                <div>
                    <div class="text-xs text-gray-500 uppercase tracking-wider mb-2">Breakdown</div>
                    <div class="grid grid-cols-2 gap-3">
                        <div class="bg-blue-50 border border-blue-100 rounded-lg p-3">
                            <div class="text-xs text-gray-500">ISP / Admin</div>
                            <div class="text-2xl font-bold text-blue-700" id="preview-isp-count">0</div>
                            <div class="text-[10px] text-gray-400">→ Tagihan Bulanan</div>
                        </div>
                        <div class="bg-fuchsia-50 border border-fuchsia-100 rounded-lg p-3">
                            <div class="text-xs text-gray-500">Reseller</div>
                            <div class="text-2xl font-bold text-fuchsia-700" id="preview-reseller-count">0</div>
                            <div class="text-[10px] text-gray-400">→ Tagihan Reseller</div>
                        </div>
                    </div>
                </div>

                {{-- Reseller breakdown detail --}}
                <div id="preview-reseller-detail" class="hidden">
                    <div class="text-xs text-gray-500 uppercase tracking-wider mb-1.5">Per Reseller</div>
                    <div id="preview-reseller-list" class="bg-gray-50 rounded-lg p-2 max-h-32 overflow-y-auto text-xs"></div>
                </div>

                {{-- Selected list (collapsed) --}}
                <details class="bg-gray-50 rounded-lg">
                    <summary class="px-3 py-2 cursor-pointer text-sm font-medium text-gray-700 hover:bg-gray-100">
                        <i class="fas fa-list mr-1"></i> Pelanggan yang akan di-generate (<span id="preview-total">0</span>)
                    </summary>
                    <div id="preview-customer-list" class="px-3 py-2 max-h-48 overflow-y-auto text-xs space-y-0.5"></div>
                </details>
            </div>

            <div class="flex items-center justify-end gap-2 px-5 py-3 border-t border-gray-200 bg-gray-50 rounded-b-2xl">
                <button type="button" onclick="closePreviewModal()"
                        class="px-4 py-2 text-sm font-medium bg-white border border-gray-300 text-gray-700 rounded-lg hover:bg-gray-50">
                    Batal
                </button>
                <button type="button" id="preview-submit-btn" onclick="confirmGenerate()"
                        class="inline-flex items-center gap-1.5 px-4 py-2 text-sm font-medium bg-emerald-500 text-white rounded-lg hover:bg-emerald-600">
                    <i class="fas fa-check"></i> Konfirmasi & Generate
                </button>
            </div>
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
                        <th class="px-4 py-2.5 text-left">ID Pelanggan</th>
                        <th class="px-4 py-2.5 text-left">Nama</th>
                        <th class="px-4 py-2.5 text-left">WhatsApp</th>
                        <th class="px-4 py-2.5 text-left">Paket</th>
                        <th class="px-4 py-2.5 text-right">Harga</th>
                        <th class="px-4 py-2.5 text-left">Reseller</th>
                        <th class="px-4 py-2.5 text-center">DB</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                @forelse($customers as $c)
                    <tr class="hover:bg-gray-50">
                        <td class="px-3 py-2.5 text-center">
                            <input type="checkbox" class="row-check rounded"
                                   data-id="{{ $c->id }}"
                                   data-db="{{ $c->_db }}"
                                   data-name="{{ $c->name }}"
                                   data-cid="{{ $c->customer_id }}"
                                   data-reseller-id="{{ $c->reseller_id ?? '' }}"
                                   data-reseller-name="{{ $c->reseller?->name ?? '' }}"
                                   data-price="{{ (float)($c->package?->price ?? 0) }}"
                                   onclick="updateBulkBar()">
                        </td>
                        <td class="px-4 py-2.5 font-mono text-xs">{{ $c->customer_id }}</td>
                        <td class="px-4 py-2.5 font-medium">{{ $c->name }}</td>
                        <td class="px-4 py-2.5 text-xs text-gray-600 font-mono">{{ $c->whatsapp }}</td>
                        <td class="px-4 py-2.5 text-xs">{{ $c->package?->name ?? '-' }}</td>
                        <td class="px-4 py-2.5 text-right font-mono">Rp {{ number_format((float)($c->package?->price ?? 0), 0, ',', '.') }}</td>
                        <td class="px-4 py-2.5 text-xs text-gray-500">{{ $c->reseller?->name ?? 'Admin / ISP' }}</td>
                        <td class="px-4 py-2.5 text-center">
                            <span class="inline-block px-2 py-0.5 rounded text-[10px] font-medium {{ $c->_db === 'mysql_b' ? 'bg-purple-100 text-purple-700' : 'bg-blue-100 text-blue-700' }}">
                                {{ $c->_db === 'mysql_b' ? 'Co. B' : 'Co. A' }}
                            </span>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" class="text-center text-sm text-gray-400 py-10">
                            <i class="fas fa-check-circle text-emerald-500 text-2xl mb-2"></i>
                            <p>Semua pelanggan sudah memiliki invoice di periode <strong>{{ $stats['period'] }}</strong>.</p>
                        </td>
                    </tr>
                @endforelse
                </tbody>
            </table>
        </div>

        @if($paginator->hasPages())
        <div class="px-5 py-3 border-t border-gray-100">
            {{ $paginator->withQueryString()->links() }}
        </div>
        @endif
    </div>

    <div class="text-xs text-gray-400">
        <i class="fas fa-info-circle mr-1"></i>
        Invoice dianggap sudah ada bila <strong>periode tagihannya</strong> (<code>period_start</code>–<code>period_end</code>) bertampalan dgn bulan terpilih &amp; status bukan <em>cancelled</em>. Generate akan pakai harga paket + addon (jika ada) + PPN per-pelanggan. Due date = invoice_date + setting <code>invoice_due_days</code>.
    </div>
</div>

<script>
const CSRF = '{{ csrf_token() }}';
const URL_GEN = '{{ route('monitoring.missing-invoice.generate') }}';
const PERIOD  = { year: {{ $year }}, month: {{ $month }} };
const DUE_DAYS_DEFAULT = {{ (int) setting('invoice_due_days', 15) }};

function toggleSelectAll() {
    const master = document.getElementById('select-all');
    document.querySelectorAll('.row-check').forEach(cb => { cb.checked = master.checked; });
    updateBulkBar();
}

function updateBulkBar() {
    const checked = document.querySelectorAll('.row-check:checked');
    document.getElementById('bulk-count').textContent = checked.length;
    document.getElementById('bulk-action-bar').classList.toggle('hidden', checked.length === 0);
    const all = document.querySelectorAll('.row-check');
    const master = document.getElementById('select-all');
    master.checked = all.length > 0 && checked.length === all.length;
    master.indeterminate = checked.length > 0 && checked.length < all.length;
}

function clearSelection() {
    document.querySelectorAll('.row-check, #select-all').forEach(cb => { cb.checked = false; });
    updateBulkBar();
}

function getSelectedDetails() {
    return Array.from(document.querySelectorAll('.row-check:checked')).map(cb => ({
        id:           parseInt(cb.dataset.id),
        _db:          cb.dataset.db,
        name:         cb.dataset.name,
        cid:          cb.dataset.cid,
        reseller_id:  cb.dataset.resellerId || null,
        reseller_name:cb.dataset.resellerName || '',
        price:        parseFloat(cb.dataset.price || 0),
    }));
}

// ─── Preview Modal ────────────────────────────────────────────────────
function openPreviewModal() {
    const items = getSelectedDetails();
    if (items.length === 0) { alert('Tidak ada pelanggan dipilih.'); return; }

    // Default tanggal: invoice = tgl 1 periode, due = tgl 1 + due_days
    const periodStart = new Date(PERIOD.year, PERIOD.month - 1, 1);
    const invDateInput = document.getElementById('preview-invoice-date');
    const dueDateInput = document.getElementById('preview-due-date');

    const fmtDate = (d) => {
        const pad = (n) => String(n).padStart(2, '0');
        return d.getFullYear() + '-' + pad(d.getMonth()+1) + '-' + pad(d.getDate());
    };

    invDateInput.value = fmtDate(periodStart);
    const dueDate = new Date(periodStart);
    dueDate.setDate(dueDate.getDate() + DUE_DAYS_DEFAULT);
    dueDateInput.value = fmtDate(dueDate);

    // Auto-update due saat invoice date berubah
    invDateInput.oninput = () => {
        const newInv = new Date(invDateInput.value);
        if (isNaN(newInv.getTime())) return;
        const newDue = new Date(newInv);
        newDue.setDate(newDue.getDate() + DUE_DAYS_DEFAULT);
        dueDateInput.value = fmtDate(newDue);
    };

    // Breakdown ISP vs Reseller
    const ispItems = items.filter(i => !i.reseller_id);
    const resItems = items.filter(i => i.reseller_id);
    document.getElementById('preview-isp-count').textContent = ispItems.length;
    document.getElementById('preview-reseller-count').textContent = resItems.length;
    document.getElementById('preview-total').textContent = items.length;

    // Group per reseller
    const resGroup = {};
    resItems.forEach(i => {
        const key = i.reseller_id;
        if (!resGroup[key]) resGroup[key] = { name: i.reseller_name || '(unknown)', count: 0, total: 0 };
        resGroup[key].count++;
        resGroup[key].total += i.price;
    });
    const detailEl = document.getElementById('preview-reseller-detail');
    const listEl   = document.getElementById('preview-reseller-list');
    if (Object.keys(resGroup).length) {
        listEl.innerHTML = Object.entries(resGroup)
            .sort((a,b) => b[1].count - a[1].count)
            .map(([id, g]) => `
                <div class="flex justify-between py-0.5 border-b border-gray-200 last:border-0">
                    <span class="font-medium text-fuchsia-700">${escapeHtml(g.name)}</span>
                    <span class="text-gray-600">${g.count} pelanggan · Rp ${fmtRp(g.total)}</span>
                </div>
            `).join('');
        detailEl.classList.remove('hidden');
    } else {
        detailEl.classList.add('hidden');
    }

    // List customer (preview)
    document.getElementById('preview-customer-list').innerHTML = items.map(i => `
        <div class="flex justify-between py-0.5 px-1 hover:bg-white rounded">
            <span><code class="text-gray-500">${escapeHtml(i.cid)}</code> ${escapeHtml(i.name)}</span>
            <span class="text-gray-500 text-[10px]">${i.reseller_id ? '→ ' + escapeHtml(i.reseller_name) : '→ ISP'}</span>
        </div>
    `).join('');

    document.getElementById('preview-modal').classList.remove('hidden');
}

function closePreviewModal() {
    document.getElementById('preview-modal').classList.add('hidden');
}

async function confirmGenerate() {
    const items = getSelectedDetails().map(i => ({ id: i.id, _db: i._db }));
    const invoiceDate = document.getElementById('preview-invoice-date').value;
    const dueDate     = document.getElementById('preview-due-date').value;

    if (!invoiceDate || !dueDate) { alert('Tanggal invoice & jatuh tempo wajib diisi.'); return; }
    if (new Date(dueDate) < new Date(invoiceDate)) {
        alert('Jatuh tempo tidak boleh lebih awal dari tanggal invoice.');
        return;
    }

    const btn = document.getElementById('preview-submit-btn');
    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Memproses...';

    try {
        const r = await fetch(URL_GEN, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF, 'Accept': 'application/json' },
            body: JSON.stringify({
                customers: items,
                year: PERIOD.year, month: PERIOD.month,
                invoice_date: invoiceDate,
                due_date:     dueDate,
            }),
        });
        let j;
        try { j = await r.json(); } catch (_) { j = { message: 'Server response bukan JSON valid', ok: 0, skip: 0, fail: 0 }; }

        closePreviewModal();
        showResultModal(j);
    } catch (e) {
        closePreviewModal();
        showResultModal({
            success: false,
            ok: 0, skip: 0, fail: items.length,
            errors: [{ customer: '-', reason: 'Network error: ' + e.message, db: '-' }],
        });
    } finally {
        btn.disabled = false;
        btn.innerHTML = '<i class="fas fa-check"></i> Konfirmasi & Generate';
    }
}

// ── Result Modal ──────────────────────────────────────────────────────
let _resultHasSuccess = false;

function showResultModal(j) {
    const ok   = j.ok || 0;
    const skip = j.skip || 0;
    const fail = j.fail || 0;
    _resultHasSuccess = (ok + skip) > 0;

    document.getElementById('result-ok').textContent   = ok;
    document.getElementById('result-skip').textContent = skip;
    document.getElementById('result-fail').textContent = fail;

    // Header: icon & title kontekstual
    const iconEl  = document.getElementById('result-icon');
    const titleEl = document.getElementById('result-title');

    if (fail === 0 && ok > 0) {
        iconEl.className = 'fas fa-check-circle text-emerald-500 text-xl';
        titleEl.textContent = 'Generate Berhasil';
    } else if (ok > 0 && fail > 0) {
        iconEl.className = 'fas fa-triangle-exclamation text-amber-500 text-xl';
        titleEl.textContent = 'Sebagian Berhasil';
    } else if (ok === 0 && skip > 0 && fail === 0) {
        iconEl.className = 'fas fa-info-circle text-blue-500 text-xl';
        titleEl.textContent = 'Tidak Ada yang Di-generate';
    } else {
        iconEl.className = 'fas fa-circle-xmark text-rose-500 text-xl';
        titleEl.textContent = 'Generate Gagal';
    }

    // Created invoices list (dengan link)
    const createdWrap = document.getElementById('result-created-wrap');
    const createdEl   = document.getElementById('result-created');
    if (j.created && j.created.length) {
        createdEl.innerHTML = j.created.map(c => {
            const dbBadge   = `<span class="text-[10px] px-2 py-0.5 ${c.db === 'Co. B' ? 'bg-purple-100 text-purple-700' : 'bg-blue-100 text-blue-700'} rounded-full font-mono whitespace-nowrap">${escapeHtml(c.db)}</span>`;
            const typeBadge = c.is_reseller
                ? `<span class="text-[10px] px-2 py-0.5 bg-fuchsia-100 text-fuchsia-700 rounded-full whitespace-nowrap" title="${escapeHtml(c.reseller_name || '')}">Reseller${c.reseller_name ? ': ' + escapeHtml(c.reseller_name) : ''}</span>`
                : `<span class="text-[10px] px-2 py-0.5 bg-blue-100 text-blue-700 rounded-full">ISP</span>`;
            return `
                <a href="${c.url}" target="_blank"
                   class="block bg-emerald-50 border border-emerald-200 rounded-lg px-3 py-2 hover:bg-emerald-100 transition-colors">
                    <div class="flex items-start justify-between gap-2 flex-wrap">
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center gap-2 flex-wrap">
                                <code class="text-xs font-mono text-emerald-700 font-semibold">${escapeHtml(c.invoice_no)}</code>
                                ${typeBadge}
                                ${dbBadge}
                                <i class="fas fa-external-link-alt text-[9px] text-emerald-600"></i>
                            </div>
                            <div class="text-xs text-gray-700 mt-0.5">${escapeHtml(c.customer)}</div>
                        </div>
                        <div class="text-xs font-semibold text-emerald-700 whitespace-nowrap">
                            Rp ${fmtRp(c.total)}
                        </div>
                    </div>
                </a>
            `;
        }).join('');
        createdWrap.classList.remove('hidden');
    } else {
        createdWrap.classList.add('hidden');
    }

    // Error detail
    const errWrap = document.getElementById('result-errors-wrap');
    const errEl   = document.getElementById('result-errors');
    if (j.errors && j.errors.length) {
        errEl.innerHTML = j.errors.map(err => {
            // Backend kirim object {customer, reason, db} atau string
            const customer = typeof err === 'object' ? err.customer : '';
            const reason   = typeof err === 'object' ? err.reason   : String(err);
            const db       = typeof err === 'object' ? err.db       : '';
            return `
                <div class="bg-rose-50 border border-rose-200 rounded-lg p-3">
                    <div class="flex items-start justify-between gap-2 mb-1">
                        <div class="font-medium text-sm text-rose-900">${escapeHtml(customer)}</div>
                        ${db ? `<span class="text-[10px] px-2 py-0.5 bg-rose-100 text-rose-700 rounded-full font-mono whitespace-nowrap">${escapeHtml(db)}</span>` : ''}
                    </div>
                    <div class="text-xs text-rose-700">${escapeHtml(reason)}</div>
                </div>
            `;
        }).join('');
        errWrap.classList.remove('hidden');
    } else {
        errWrap.classList.add('hidden');
    }

    document.getElementById('result-modal').classList.remove('hidden');
}

function closeResultModal() {
    document.getElementById('result-modal').classList.add('hidden');
}

function closeResultModalAndReload() {
    closeResultModal();
    if (_resultHasSuccess) location.reload();
}

// Helpers
function escapeHtml(s) {
    return String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
}
function fmtRp(n) {
    return new Intl.NumberFormat('id-ID').format(Math.round(n));
}

// ESC close modal
document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') closePreviewModal();
});
</script>
@endsection
