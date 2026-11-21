@extends('layouts.app')
@php $kemitraanMode = $kemitraanMode ?? false; @endphp
@section('title', 'Buat Invoice')
@section('breadcrumb')
@if($kemitraanMode)
<a href="{{ route('kemitraan.invoices') }}" class="text-gray-400 hover:text-gray-600"><i class="fas fa-handshake mr-1"></i> Tagihan Reseller</a>
@else
<a href="{{ route('invoices.index') }}" class="text-gray-400 hover:text-gray-600">Invoice</a>
@endif
<span class="mx-2 text-gray-300">/</span>
<span class="text-gray-600">Buat Baru</span>
@endsection

@section('content')
<div class="max-w-2xl mx-auto">
    <div class="flex items-center justify-between mb-6">
        <h1 class="text-2xl font-bold text-gray-800">Buat Invoice {{ $kemitraanMode ? 'Reseller' : 'Baru' }}</h1>
        <a href="{{ $kemitraanMode ? route('kemitraan.invoices') : route('invoices.index') }}" class="inline-flex items-center gap-2 px-4 py-2 bg-white text-gray-700 text-sm font-medium rounded-xl border border-gray-200 hover:bg-gray-50">
            <i class="fas fa-arrow-left"></i> Kembali
        </a>
    </div>

    <form method="POST" action="{{ $kemitraanMode ? route('kemitraan.invoices.store') : route('invoices.store') }}" class="space-y-6">
        @csrf

        @if($errors->has('period_start'))
        <div class="bg-red-50 border border-red-200 rounded-xl px-4 py-3 flex items-start gap-3">
            <i class="fas fa-circle-exclamation text-red-500 mt-0.5"></i>
            <div>
                <p class="text-sm font-semibold text-red-700">Invoice tidak dapat dibuat</p>
                <p class="text-sm text-red-600 mt-0.5">{{ $errors->first('period_start') }}</p>
            </div>
        </div>
        @endif

        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-6 space-y-5">
            {{-- Searchable customer select (server-side) --}}
            <div x-data="customerSearch()" @click.away="open=false">
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Pelanggan <span class="text-red-500">*</span></label>

                {{-- Hidden input untuk form submission --}}
                <input type="hidden" name="customer_id" :value="selectedId" required>

                {{-- Search box --}}
                <div class="relative">
                    <div class="flex items-center w-full px-4 py-2.5 border rounded-xl text-sm bg-white cursor-text transition-all"
                         :class="open ? 'border-blue-500 ring-2 ring-blue-200' : 'border-gray-300'">
                        <i x-show="!loading" class="fas fa-search text-gray-400 mr-2.5 flex-shrink-0 text-xs"></i>
                        <i x-show="loading" class="fas fa-spinner fa-spin text-gray-400 mr-2.5 flex-shrink-0 text-xs"></i>
                        <input type="text"
                               x-model="query"
                               @input="selectedId=''; search()"
                               @keydown.escape="open=false"
                               @keydown.arrow-down.prevent="highlightNext()"
                               @keydown.arrow-up.prevent="highlightPrev()"
                               @keydown.enter.prevent="selectHighlighted()"
                               placeholder="Ketik nama atau ID pelanggan..."
                               class="flex-1 outline-none bg-transparent text-gray-800 min-w-0"
                               autocomplete="off">
                        <button type="button" x-show="selectedId || query" @click.stop="clear()"
                                class="ml-2 text-gray-400 hover:text-gray-600 flex-shrink-0">
                            <i class="fas fa-times text-xs"></i>
                        </button>
                    </div>

                    {{-- Dropdown --}}
                    <div x-show="open" x-cloak
                         class="absolute z-50 w-full mt-1 bg-white border border-gray-200 rounded-xl shadow-lg overflow-hidden">
                        <div class="max-h-60 overflow-y-auto">
                            <template x-if="empty">
                                <div class="px-4 py-3 text-sm text-gray-400 text-center">Pelanggan tidak ditemukan</div>
                            </template>
                            <template x-for="(item, idx) in results" :key="item.id">
                                <button type="button"
                                        @click="select(item)"
                                        @mouseenter="highlighted=idx"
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
            </div>

            <div class="grid grid-cols-2 gap-5">
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1.5">Periode Mulai <span class="text-red-500">*</span></label>
                    <input type="date" name="period_start" id="create_period_start"
                           value="{{ old('period_start', now()->startOfMonth()->format('Y-m-d')) }}" required
                           oninput="calcCreateProrate()"
                           class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                    @error('period_start')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1.5">Periode Akhir <span class="text-gray-400 font-normal">(otomatis)</span></label>
                    <input type="date" name="period_end" id="create_period_end"
                           value="{{ old('period_end', now()->endOfMonth()->format('Y-m-d')) }}" required
                           readonly
                           class="w-full px-4 py-2.5 border border-gray-200 rounded-xl text-sm bg-gray-50 text-gray-500 cursor-not-allowed">
                    @error('period_end')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
                </div>
            </div>

            {{-- Billing mode preview --}}
            <div id="create_billing_info" class="rounded-xl border border-blue-100 bg-blue-50 p-3 text-sm hidden">
                <span id="create_billing_label" class="text-gray-600"></span>
            </div>

            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Tanggal Jatuh Tempo <span class="text-red-500">*</span></label>
                <input type="date" name="due_date" value="{{ old('due_date', now()->addDays(10)->format('Y-m-d')) }}" required
                       class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                @error('due_date')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
            </div>

            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Diskon (Rp)</label>
                <input type="number" name="discount_amount" value="{{ old('discount_amount', 0) }}" min="0"
                       class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                       placeholder="0">
            </div>

            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Catatan</label>
                <textarea name="notes" rows="3"
                          class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                          placeholder="Catatan tambahan (opsional)">{{ old('notes') }}</textarea>
            </div>

            <div class="flex items-center gap-3 p-3.5 rounded-xl border border-gray-200 bg-gray-50">
                <input type="checkbox" name="use_admin_fee" id="use_admin_fee" value="1"
                       {{ old('use_admin_fee', setting('default_use_admin_fee', '1')) ? 'checked' : '' }}
                       class="w-4 h-4 text-blue-600 border-gray-300 rounded focus:ring-blue-500 cursor-pointer">
                <label for="use_admin_fee" class="flex-1 cursor-pointer">
                    <span class="text-sm font-medium text-gray-700">Gunakan Biaya Admin
                        <span class="font-semibold text-blue-600">Rp {{ number_format((int) setting('admin_fee', 5000), 0, ',', '.') }}</span>
                    </span>
                    <p class="text-xs text-gray-400 mt-0.5">Centang untuk menambahkan biaya admin ke total invoice</p>
                </label>
            </div>

            <div class="flex items-center gap-3 p-3.5 rounded-xl border border-gray-200 bg-gray-50">
                <input type="checkbox" name="is_new_customer" id="is_new_customer" value="1"
                       {{ old('is_new_customer') ? 'checked' : '' }}
                       class="w-4 h-4 text-blue-600 border-gray-300 rounded focus:ring-blue-500 cursor-pointer">
                <label for="is_new_customer" class="flex-1 cursor-pointer">
                    <span class="text-sm font-medium text-gray-700">Invoice Pelanggan Baru</span>
                    <p class="text-xs text-gray-400 mt-0.5">Tandai jika ini adalah invoice pertama untuk pelanggan baru</p>
                </label>
                <span class="text-xs px-2 py-0.5 bg-blue-100 text-blue-700 rounded-full font-medium">Opsional</span>
            </div>
        </div>

        <div class="flex items-center justify-end gap-3">
            <a href="{{ route('invoices.index') }}" class="px-6 py-2.5 bg-white text-gray-700 text-sm font-medium rounded-xl border border-gray-200 hover:bg-gray-50">Batal</a>
            <button type="submit" name="send_wa" value="0" class="inline-flex items-center gap-2 px-6 py-2.5 bg-white text-blue-600 text-sm font-medium rounded-xl border border-blue-300 hover:bg-blue-50 transition-colors">
                <i class="fas fa-floppy-disk"></i> Simpan Saja
            </button>
            <button type="submit" name="send_wa" value="1" class="inline-flex items-center gap-2 px-6 py-2.5 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700 transition-colors">
                <i class="fab fa-whatsapp"></i> Simpan & Kirim WA
            </button>
        </div>
    </form>
</div>
@endsection
@push('scripts')
<script>
const SEARCH_URL     = "{{ $kemitraanMode ? route('kemitraan.search-customers') : route('invoices.search-customers') }}";
const PRESELECTED_ID = @json(old('customer_id', $preselected?->id));
const PRESELECTED    = @json($preselected ? ['id' => $preselected->id, 'name' => $preselected->name, 'sub' => '(' . $preselected->customer_id . ') — ' . ($preselected->package->name ?? 'No Package')] : null);

function customerSearch() {
    return {
        query:       PRESELECTED ? PRESELECTED.name + ' — ' + PRESELECTED.sub : '',
        selectedId:  PRESELECTED_ID || '',
        open:        false,
        highlighted: 0,
        results:     [],
        loading:     false,
        debounce:    null,
        empty:       false,

        search() {
            const q = this.query.trim();
            if (this.selectedId) return; // sudah pilih, jangan fetch
            if (q.length < 1) { this.results = []; this.empty = false; return; }

            this.loading = true;
            this.empty   = false;
            clearTimeout(this.debounce);
            this.debounce = setTimeout(async () => {
                try {
                    const res  = await fetch(SEARCH_URL + '?q=' + encodeURIComponent(q), {
                        headers: { 'X-Requested-With': 'XMLHttpRequest' }
                    });
                    this.results     = await res.json();
                    this.empty       = this.results.length === 0;
                    this.highlighted = 0;
                    this.open        = true;
                } finally {
                    this.loading = false;
                }
            }, 300);
        },

        select(item) {
            this.selectedId = item.id;
            this.query      = item.name + ' — ' + item.sub;
            this.open       = false;
            this.results    = [];
        },

        clear() {
            this.selectedId = '';
            this.query      = '';
            this.results    = [];
            this.empty      = false;
            this.open       = false;
            this.$nextTick(() => this.$el.querySelector('input[type=text]').focus());
        },

        highlightNext() {
            this.highlighted = Math.min(this.highlighted + 1, this.results.length - 1);
            this.scrollHighlighted();
        },

        highlightPrev() {
            this.highlighted = Math.max(this.highlighted - 1, 0);
            this.scrollHighlighted();
        },

        selectHighlighted() {
            if (this.open && this.results[this.highlighted]) {
                this.select(this.results[this.highlighted]);
            }
        },

        scrollHighlighted() {
            this.$nextTick(() => {
                const list = this.$el.querySelector('.overflow-y-auto');
                const item = list?.children[this.highlighted];
                item?.scrollIntoView({ block: 'nearest' });
            });
        },
    };
}

function calcCreateProrate() {
    const startVal = document.getElementById('create_period_start').value;
    if (!startVal) return;

    const start       = new Date(startVal);
    const startDay    = start.getDate();
    const daysInMonth = new Date(start.getFullYear(), start.getMonth() + 1, 0).getDate();
    const endDate     = new Date(start.getFullYear(), start.getMonth(), daysInMonth);
    const endStr      = endDate.getFullYear() + '-'
                      + String(endDate.getMonth()+1).padStart(2,'0') + '-'
                      + String(daysInMonth).padStart(2,'0');

    document.getElementById('create_period_end').value = endStr;

    const infoBox  = document.getElementById('create_billing_info');
    const infoLbl  = document.getElementById('create_billing_label');
    const monthNames = ['Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];

    if (startDay >= 26) {
        infoBox.className = 'rounded-xl border border-blue-100 bg-blue-50 p-3 text-sm';
        infoLbl.innerHTML = '&#127381; <strong>Gratis / Lunas Otomatis</strong> &mdash; periode '
                          + start.getDate() + ' &ndash; ' + daysInMonth + ' ' + monthNames[start.getMonth()] + ' ' + start.getFullYear()
                          + ' (nominal Rp 0)';
    } else if (startDay <= 7) {
        infoBox.className = 'rounded-xl border border-green-100 bg-green-50 p-3 text-sm';
        infoLbl.innerHTML = '&#10003; <strong>Tagihan Penuh</strong> &mdash; periode: ' + monthNames[start.getMonth()] + ' ' + start.getFullYear();
    } else {
        const periodDays = daysInMonth - startDay + 1;
        infoBox.className = 'rounded-xl border border-orange-100 bg-orange-50 p-3 text-sm';
        infoLbl.innerHTML = '&#9889; <strong>Prorate</strong> &mdash; ' + periodDays + '/' + daysInMonth + ' hari ('
                          + start.getDate() + ' &ndash; ' + daysInMonth + ' ' + monthNames[start.getMonth()] + ' ' + start.getFullYear() + ')';
    }
    infoBox.classList.remove('hidden');
}
document.addEventListener('DOMContentLoaded', calcCreateProrate);
</script>
@endpush
