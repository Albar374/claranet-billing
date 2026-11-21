@extends('layouts.app')
@section('title', 'Invoice Manual')
@section('breadcrumb')
<a href="{{ route('invoices.index') }}" class="text-gray-400 hover:text-gray-600">Invoice</a>
<span class="mx-2 text-gray-300">/</span>
<span class="text-gray-600">Invoice Manual</span>
@endsection

@section('content')
<div class="max-w-3xl mx-auto">
    <div class="flex items-center justify-between mb-6">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Invoice Manual</h1>
            <p class="text-sm text-gray-400 mt-0.5">Buat invoice dengan item yang ditentukan secara manual</p>
        </div>
        <a href="{{ route('invoices.index') }}" class="inline-flex items-center gap-2 px-4 py-2 bg-white text-gray-700 text-sm font-medium rounded-xl border border-gray-200 hover:bg-gray-50">
            <i class="fas fa-arrow-left"></i> Kembali
        </a>
    </div>

    @if($errors->any())
    <div class="bg-red-50 border border-red-200 rounded-xl px-4 py-3 flex items-start gap-3 mb-4">
        <i class="fas fa-circle-exclamation text-red-500 mt-0.5"></i>
        <div>
            <p class="text-sm font-semibold text-red-700">Periksa kembali form</p>
            <ul class="text-sm text-red-600 mt-1 list-disc list-inside">
                @foreach($errors->all() as $err)<li>{{ $err }}</li>@endforeach
            </ul>
        </div>
    </div>
    @endif

    <form method="POST" action="{{ route('invoices.manual.store') }}" class="space-y-5" id="manual-invoice-form">
        @csrf

        {{-- Pelanggan --}}
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-6 space-y-5">
            <h2 class="text-sm font-bold text-gray-700 uppercase tracking-wide flex items-center gap-2">
                <i class="fas fa-user text-blue-500"></i> Data Pelanggan
            </h2>

            <div x-data="customerSearch()" @click.away="open=false">
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Pelanggan <span class="text-red-500">*</span></label>
                <input type="hidden" name="customer_id" :value="selectedId" required>
                <div class="relative">
                    <div class="flex items-center w-full px-4 py-2.5 border rounded-xl text-sm bg-white cursor-text transition-all"
                         :class="open ? 'border-blue-500 ring-2 ring-blue-200' : 'border-gray-300'">
                        <i x-show="!loading" class="fas fa-search text-gray-400 mr-2.5 flex-shrink-0 text-xs"></i>
                        <i x-show="loading" class="fas fa-spinner fa-spin text-gray-400 mr-2.5 flex-shrink-0 text-xs"></i>
                        <input type="text" x-model="query"
                               @input="selectedId=''; search()"
                               @keydown.escape="open=false"
                               @keydown.arrow-down.prevent="highlightNext()"
                               @keydown.arrow-up.prevent="highlightPrev()"
                               @keydown.enter.prevent="selectHighlighted()"
                               placeholder="Ketik nama atau ID pelanggan..."
                               class="flex-1 outline-none bg-transparent text-gray-800 min-w-0" autocomplete="off">
                        <button type="button" x-show="selectedId || query" @click.stop="clear()" class="ml-2 text-gray-400 hover:text-gray-600 flex-shrink-0">
                            <i class="fas fa-times text-xs"></i>
                        </button>
                    </div>
                    <div x-show="open" x-cloak class="absolute z-50 w-full mt-1 bg-white border border-gray-200 rounded-xl shadow-lg overflow-hidden">
                        <div class="max-h-60 overflow-y-auto">
                            <template x-if="empty"><div class="px-4 py-3 text-sm text-gray-400 text-center">Pelanggan tidak ditemukan</div></template>
                            <template x-for="(item, idx) in results" :key="item.id">
                                <button type="button" @click="select(item)" @mouseenter="highlighted=idx"
                                        class="w-full text-left px-4 py-2.5 text-sm hover:bg-blue-50 transition-colors flex items-center gap-2"
                                        :class="highlighted===idx ? 'bg-blue-50' : ''">
                                    <div class="min-w-0 flex-1">
                                        <div class="font-medium text-gray-800 truncate" x-text="item.name"></div>
                                        <div class="text-xs text-gray-400 truncate" x-text="item.sub"></div>
                                    </div>
                                </button>
                            </template>
                        </div>
                    </div>
                </div>
                @error('customer_id')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror

                {{-- Info pelanggan terpilih --}}
                <div x-show="selectedId && customerInfo" x-cloak class="mt-3 p-3 bg-blue-50 border border-blue-100 rounded-xl text-xs text-gray-600 grid grid-cols-2 gap-2">
                    <div><span class="text-gray-400">WA:</span> <span x-text="customerInfo?.whatsapp ?? '-'"></span></div>
                    <div><span class="text-gray-400">Zona:</span> <span x-text="customerInfo?.zone ?? '-'"></span></div>
                    <div><span class="text-gray-400">Paket:</span> <span x-text="customerInfo?.package ?? '-'"></span></div>
                    <div><span class="text-gray-400">Status:</span> <span x-text="customerInfo?.status ?? '-'" class="capitalize"></span></div>
                </div>
            </div>
        </div>

        {{-- Jenis Invoice --}}
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-6">
            <h2 class="text-sm font-bold text-gray-700 uppercase tracking-wide flex items-center gap-2 mb-4">
                <i class="fas fa-tag text-blue-500"></i> Jenis Invoice
            </h2>
            <select name="manual_type" required
                    class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                <option value="">— Pilih Jenis Invoice —</option>
                <option value="pemasangan_baru" {{ old('manual_type') === 'pemasangan_baru' ? 'selected' : '' }}>Pemasangan Baru</option>
                <option value="aktivasi_ulang"  {{ old('manual_type') === 'aktivasi_ulang'  ? 'selected' : '' }}>Aktivasi Ulang</option>
                <option value="lainnya"         {{ old('manual_type', 'lainnya') === 'lainnya' ? 'selected' : '' }}>Lainnya</option>
            </select>
            @error('manual_type')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
        </div>

        {{-- Tanggal --}}
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-6">
            <h2 class="text-sm font-bold text-gray-700 uppercase tracking-wide flex items-center gap-2 mb-4">
                <i class="fas fa-calendar text-blue-500"></i> Tanggal
            </h2>
            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1.5">Tanggal Invoice <span class="text-red-500">*</span></label>
                    <input type="date" name="invoice_date" value="{{ old('invoice_date', now()->format('Y-m-d')) }}" required
                           class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                    @error('invoice_date')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1.5">Jatuh Tempo <span class="text-red-500">*</span></label>
                    <input type="date" name="due_date" value="{{ old('due_date', now()->addDays(10)->format('Y-m-d')) }}" required
                           class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                    @error('due_date')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
                </div>
            </div>
        </div>

        {{-- Item --}}
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-6" id="items-section">
            <h2 class="text-sm font-bold text-gray-700 uppercase tracking-wide flex items-center gap-2 mb-4">
                <i class="fas fa-list text-blue-500"></i> Item / Rincian Tagihan
            </h2>

            {{-- Addon quick-add --}}
            @if($addons->isNotEmpty())
            <div class="mb-3 flex flex-wrap gap-1.5">
                <span class="text-xs text-gray-400 self-center mr-1">Addons:</span>
                @foreach($addons as $addon)
                <button type="button"
                        onclick="addAddonRow('{{ addslashes($addon->name) }}', {{ (float) $addon->price }})"
                        class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-medium rounded-lg border border-blue-200 bg-blue-50 text-blue-700 hover:bg-blue-100 transition-colors">
                    <i class="fas fa-plus text-[9px]"></i>
                    {{ $addon->name }}
                    <span class="font-mono text-blue-500">Rp {{ number_format($addon->price, 0, ',', '.') }}</span>
                </button>
                @endforeach
            </div>
            @endif

            {{-- header label (di ATAS baris item, tanpa margin negatif yang bikin overlap) --}}
            <div class="hidden sm:grid gap-2 text-[10px] text-gray-400 uppercase font-semibold mb-1.5 px-0.5"
                 style="grid-template-columns:1fr 90px 130px 30px" id="items-header">
                <span>Deskripsi</span><span class="text-right">Qty</span><span class="text-right">Harga Satuan</span><span></span>
            </div>

            <div id="items-container" class="space-y-2">
                {{-- baris pertama --}}
                <div class="item-row grid gap-2 items-start" style="grid-template-columns:1fr 90px 130px 30px">
                    <div>
                        <input type="text" name="items[0][description]" placeholder="Deskripsi item..." required
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                               oninput="calcTotal()">
                    </div>
                    <div>
                        <input type="number" name="items[0][quantity]" placeholder="Qty" value="1" min="0.01" step="any" required
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm text-right focus:outline-none focus:ring-2 focus:ring-blue-500"
                               oninput="calcTotal()">
                    </div>
                    <div>
                        <input type="number" name="items[0][unit_price]" placeholder="Harga satuan" min="0" step="1" required
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm text-right focus:outline-none focus:ring-2 focus:ring-blue-500"
                               oninput="calcTotal()">
                    </div>
                    <div class="flex items-center justify-center pt-1.5">
                        <button type="button" onclick="removeRow(this)" class="text-gray-300 hover:text-red-500 transition-colors remove-btn" title="Hapus baris">
                            <i class="fas fa-times-circle"></i>
                        </button>
                    </div>
                </div>
            </div>

            <div class="mt-3 flex items-center gap-3 flex-wrap">
                <button type="button" onclick="addRow()"
                        class="inline-flex items-center gap-1.5 text-sm text-blue-600 hover:text-blue-800 font-medium">
                    <i class="fas fa-plus-circle"></i> Tambah Item
                </button>
                @if(isset($inventoryItems) && $inventoryItems->isNotEmpty())
                <span class="text-gray-200">|</span>
                <button type="button" onclick="openGudangModal()"
                        class="inline-flex items-center gap-1.5 text-sm text-emerald-600 hover:text-emerald-800 font-medium">
                    <i class="fas fa-warehouse"></i> Dari Gudang
                </button>
                @endif
            </div>

            {{-- Ringkasan total --}}
            <div class="mt-4 pt-4 border-t border-gray-100 space-y-1.5 text-sm">
                <div class="flex justify-between font-bold text-gray-800 text-base pt-1">
                    <span>Total</span>
                    <span id="display-total" class="font-mono text-blue-600">Rp 0</span>
                </div>
            </div>
        </div>

        {{-- Catatan + WA --}}
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-6 space-y-4">
            <h2 class="text-sm font-bold text-gray-700 uppercase tracking-wide flex items-center gap-2">
                <i class="fas fa-note-sticky text-blue-500"></i> Catatan & Notifikasi
            </h2>
            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Catatan</label>
                <textarea name="notes" rows="3"
                          class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                          placeholder="Catatan tambahan (opsional)">{{ old('notes') }}</textarea>
            </div>
            <div class="flex items-start gap-2 p-3.5 rounded-xl border border-gray-200 bg-gray-50">
                <i class="fab fa-whatsapp text-green-500 mt-0.5"></i>
                <p class="text-xs text-gray-500">Pilih <span class="font-medium text-gray-700">Simpan &amp; Kirim WA</span> untuk langsung mengirim invoice ke WhatsApp pelanggan (template <em>invoice_manual</em>), atau <span class="font-medium text-gray-700">Simpan Saja</span> untuk membuat invoice tanpa kirim WA.</p>
            </div>
        </div>

        <div class="flex items-center justify-end gap-3">
            <a href="{{ route('invoices.index') }}" class="px-6 py-2.5 bg-white text-gray-700 text-sm font-medium rounded-xl border border-gray-200 hover:bg-gray-50">Batal</a>
            <button type="submit" name="send_wa" value="0" class="inline-flex items-center gap-2 px-6 py-2.5 bg-white text-blue-600 text-sm font-medium rounded-xl border border-blue-300 hover:bg-blue-50 transition-colors">
                <i class="fas fa-floppy-disk"></i> Simpan Saja
            </button>
            <button type="submit" name="send_wa" value="1" class="inline-flex items-center gap-2 px-6 py-2.5 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700 transition-colors">
                <i class="fab fa-whatsapp"></i> Simpan &amp; Kirim WA
            </button>
        </div>
    </form>
</div>

{{-- Modal Pilih dari Gudang --}}
@if(isset($inventoryItems) && $inventoryItems->isNotEmpty())
<div id="modal-gudang" class="hidden fixed inset-0 flex items-center justify-center p-4"
     style="z-index:99999;background:rgba(0,0,0,0.5)"
     onclick="if(event.target===this) closeGudangModal()">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-lg flex flex-col" style="max-height:80vh">
        <div class="px-5 py-4 border-b border-gray-100 flex items-center justify-between flex-shrink-0">
            <div>
                <h3 class="font-bold text-gray-800">Pilih Barang dari Gudang</h3>
                <p class="text-xs text-gray-400 mt-0.5">Klik barang untuk langsung menambahkan ke invoice</p>
            </div>
            <button onclick="closeGudangModal()" class="text-gray-400 hover:text-gray-600 text-xl leading-none">&times;</button>
        </div>
        <div class="px-4 py-3 border-b border-gray-100 flex-shrink-0">
            <input type="text" id="gudang-search" placeholder="Cari nama atau kode barang..."
                   oninput="filterGudang(this.value)"
                   class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-emerald-500">
        </div>
        <div id="gudang-list" class="overflow-y-auto flex-1 divide-y divide-gray-50">
            {{-- diisi JS --}}
        </div>
    </div>
</div>
@endif

@endsection

@push('scripts')
<script>
// ── Customer Search (reuse same pattern as invoices.create) ──────────────
const SEARCH_URL     = "{{ route('invoices.search-customers') }}";
const SEARCH_DETAIL  = "{{ url('/invoices/search-customers') }}";
@php
    $preselectedId   = old('customer_id', $preselected?->id);
    $preselectedData = $preselected ? [
        'id'      => $preselected->id,
        'name'    => $preselected->name,
        'sub'     => '(' . $preselected->customer_id . ') — ' . ($preselected->package?->name ?? 'No Package'),
        'whatsapp'=> $preselected->whatsapp,
        'zone'    => $preselected->zone?->name ?? '-',
        'package' => $preselected->package?->name ?? '-',
        'status'  => $preselected->status,
    ] : null;
@endphp
const PRESELECTED_ID = @json($preselectedId);
const PRESELECTED    = @json($preselectedData);

function customerSearch() {
    return {
        query:        PRESELECTED ? PRESELECTED.name + ' — ' + PRESELECTED.sub : '',
        selectedId:   PRESELECTED_ID || '',
        customerInfo: PRESELECTED || null,
        open: false, highlighted: 0, results: [], loading: false, debounce: null, empty: false,

        search() {
            const q = this.query.trim();
            if (this.selectedId) return;
            if (q.length < 1) { this.results = []; this.empty = false; return; }
            this.loading = true; this.empty = false;
            clearTimeout(this.debounce);
            this.debounce = setTimeout(async () => {
                try {
                    const res = await fetch(SEARCH_URL + '?q=' + encodeURIComponent(q), { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
                    this.results = await res.json();
                    this.empty = this.results.length === 0;
                    this.highlighted = 0; this.open = true;
                } finally { this.loading = false; }
            }, 250);
        },
        select(item) {
            this.query      = item.name + ' — ' + item.sub;
            this.selectedId = item.id;
            this.customerInfo = item;
            this.open       = false;
            this.results    = [];
        },
        clear() { this.query = ''; this.selectedId = ''; this.customerInfo = null; this.results = []; this.empty = false; this.open = false; },
        highlightNext() { if (this.results.length) this.highlighted = (this.highlighted + 1) % this.results.length; },
        highlightPrev() { if (this.results.length) this.highlighted = (this.highlighted - 1 + this.results.length) % this.results.length; },
        selectHighlighted() { if (this.open && this.results[this.highlighted]) this.select(this.results[this.highlighted]); },
    };
}

// ── Dynamic Items ────────────────────────────────────────────────────────
let itemIndex = 1;

function addRow() {
    const container = document.getElementById('items-container');
    const idx = itemIndex++;
    const row = document.createElement('div');
    row.className = 'item-row grid gap-2 items-start';
    row.style.gridTemplateColumns = '1fr 90px 130px 30px';
    row.innerHTML = `
        <input type="text" name="items[${idx}][description]" placeholder="Deskripsi item..." required
               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
               oninput="calcTotal()">
        <input type="number" name="items[${idx}][quantity]" placeholder="Qty" value="1" min="0.01" step="any" required
               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm text-right focus:outline-none focus:ring-2 focus:ring-blue-500"
               oninput="calcTotal()">
        <input type="number" name="items[${idx}][unit_price]" placeholder="Harga satuan" min="0" step="1" required
               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm text-right focus:outline-none focus:ring-2 focus:ring-blue-500"
               oninput="calcTotal()">
        <div class="flex items-center justify-center pt-1.5">
            <button type="button" onclick="removeRow(this)" class="text-gray-300 hover:text-red-500 transition-colors remove-btn" title="Hapus baris">
                <i class="fas fa-times-circle"></i>
            </button>
        </div>`;
    container.appendChild(row);
    row.querySelector('input').focus();
    updateRemoveBtns();
}

function addAddonRow(name, price) {
    const container = document.getElementById('items-container');
    const idx = itemIndex++;
    const row = document.createElement('div');
    row.className = 'item-row grid gap-2 items-start';
    row.style.gridTemplateColumns = '1fr 90px 130px 30px';
    row.innerHTML = `
        <input type="text" name="items[${idx}][description]" value="${name}" required
               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
               oninput="calcTotal()">
        <input type="number" name="items[${idx}][quantity]" value="1" min="0.01" step="any" required
               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm text-right focus:outline-none focus:ring-2 focus:ring-blue-500"
               oninput="calcTotal()">
        <input type="number" name="items[${idx}][unit_price]" value="${price}" min="0" step="1" required
               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm text-right focus:outline-none focus:ring-2 focus:ring-blue-500"
               oninput="calcTotal()">
        <div class="flex items-center justify-center pt-1.5">
            <button type="button" onclick="removeRow(this)" class="text-gray-300 hover:text-red-500 transition-colors remove-btn" title="Hapus baris">
                <i class="fas fa-times-circle"></i>
            </button>
        </div>`;
    container.appendChild(row);
    calcTotal();
    updateRemoveBtns();
}

function removeRow(btn) {
    const row = btn.closest('.item-row');
    if (document.querySelectorAll('.item-row').length <= 1) return;
    row.remove();
    calcTotal();
    updateRemoveBtns();
}

function updateRemoveBtns() {
    const rows = document.querySelectorAll('.item-row');
    rows.forEach(r => r.querySelector('.remove-btn').style.opacity = rows.length <= 1 ? '0.3' : '1');
}

function calcTotal() {
    let total = 0;
    document.querySelectorAll('.item-row').forEach(row => {
        const qty   = parseFloat(row.querySelectorAll('input')[1].value) || 0;
        const price = parseFloat(row.querySelectorAll('input')[2].value) || 0;
        total += qty * price;
    });
    document.getElementById('display-total').textContent = 'Rp ' + total.toLocaleString('id-ID');
}

// Init
updateRemoveBtns();
calcTotal();

// ── Gudang Modal ─────────────────────────────────────────────────────────
@if(isset($inventoryItems) && $inventoryItems->isNotEmpty())
const GUDANG_ITEMS = @json($inventoryItems);

function renderGudangList(items) {
    const list = document.getElementById('gudang-list');
    if (!items.length) {
        list.innerHTML = '<p class="text-center py-10 text-sm text-gray-400">Barang tidak ditemukan</p>';
        return;
    }
    list.innerHTML = items.map(item => `
        <button type="button" onclick="addGudangRow(${item.id})"
                class="w-full text-left px-4 py-3 hover:bg-emerald-50 transition-colors flex items-center gap-3">
            <div class="w-9 h-9 rounded-lg bg-emerald-100 flex items-center justify-center flex-shrink-0">
                <i class="fas fa-box text-emerald-600 text-sm"></i>
            </div>
            <div class="flex-1 min-w-0">
                <div class="text-sm font-semibold text-gray-800 truncate">${item.name}</div>
                <div class="text-xs text-gray-400">${item.code}${item.cat ? ' · ' + item.cat : ''} · Stok: <span class="${item.stock <= 3 ? 'text-red-500 font-semibold' : 'text-gray-500'}">${item.stock} ${item.unit}</span></div>
            </div>
            <div class="text-right flex-shrink-0">
                <div class="text-sm font-bold text-emerald-700 font-mono">Rp ${item.price.toLocaleString('id-ID')}</div>
                <div class="text-[10px] text-gray-400">/ ${item.unit}</div>
            </div>
        </button>
    `).join('');
}

function filterGudang(q) {
    const lower = q.toLowerCase();
    const filtered = GUDANG_ITEMS.filter(i =>
        i.name.toLowerCase().includes(lower) || i.code.toLowerCase().includes(lower)
    );
    renderGudangList(filtered);
}

function openGudangModal() {
    document.getElementById('gudang-search').value = '';
    renderGudangList(GUDANG_ITEMS);
    document.getElementById('modal-gudang').classList.remove('hidden');
    setTimeout(() => document.getElementById('gudang-search').focus(), 50);
}

function closeGudangModal() {
    document.getElementById('modal-gudang').classList.add('hidden');
}

function addGudangRow(id) {
    const item = GUDANG_ITEMS.find(i => i.id === id);
    if (!item) return;
    const container = document.getElementById('items-container');
    const idx = itemIndex++;
    const row = document.createElement('div');
    row.className = 'item-row grid gap-2 items-start';
    row.style.gridTemplateColumns = '1fr 90px 130px 30px';
    row.innerHTML = `
        <input type="hidden" name="items[${idx}][inventory_item_id]" value="${item.id}">
        <input type="text" name="items[${idx}][description]" value="${item.name.replace(/"/g, '&quot;')}" required
               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
               oninput="calcTotal()">
        <input type="number" name="items[${idx}][quantity]" value="1" min="0.01" step="any" required
               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm text-right focus:outline-none focus:ring-2 focus:ring-blue-500"
               oninput="calcTotal()">
        <input type="number" name="items[${idx}][unit_price]" value="${item.price}" min="0" step="1" required
               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm text-right focus:outline-none focus:ring-2 focus:ring-blue-500"
               oninput="calcTotal()">
        <div class="flex items-center justify-center pt-1.5">
            <button type="button" onclick="removeRow(this)" class="text-gray-300 hover:text-red-500 transition-colors remove-btn" title="Hapus baris">
                <i class="fas fa-times-circle"></i>
            </button>
        </div>`;
    container.appendChild(row);
    calcTotal();
    updateRemoveBtns();
    closeGudangModal();
}

document.addEventListener('keydown', e => {
    if (e.key === 'Escape') closeGudangModal();
});
@endif
</script>
@endpush
