@extends('layouts.app')
@section('title', 'Stok Barang')
@section('breadcrumb')
<span class="text-gray-600">Stok Barang</span>
@endsection

@section('content')
<div class="space-y-6" x-data="barangMasuk()">

    <div class="flex items-center justify-between flex-wrap gap-3">
        <h1 class="text-xl font-bold text-gray-800">Stok Barang</h1>
        <div class="flex items-center gap-2">
            <button @click="openModal()"
                    class="inline-flex items-center gap-2 px-4 py-2 bg-green-600 text-white text-sm font-medium rounded-xl hover:bg-green-700 transition-colors">
                <i class="fas fa-arrow-down"></i> Barang Masuk
            </button>
            <a href="{{ route('inventory.create') }}"
               class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700 transition-colors">
                <i class="fas fa-plus"></i> Tambah Barang
            </a>
        </div>
    </div>

    @if(session('success'))
    <div class="bg-green-50 border border-green-200 text-green-700 px-4 py-3 rounded-xl text-sm">{{ session('success') }}</div>
    @endif
    @if(session('warning'))
    <div class="bg-amber-50 border border-amber-200 text-amber-700 px-4 py-3 rounded-xl text-sm">{{ session('warning') }}</div>
    @endif
    @if(session('error'))
    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-sm">{{ session('error') }}</div>
    @endif

    {{-- Filter --}}
    <form method="GET" class="flex flex-wrap gap-3">
        <input type="text" name="search" value="{{ request('search') }}" placeholder="Cari nama / kode..."
               class="px-3 py-2 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 w-56">
        <select name="category" class="px-3 py-2 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            <option value="">Semua Kategori</option>
            @foreach($categories as $cat)
            <option value="{{ $cat->id }}" @selected(request('category') == $cat->id)>{{ $cat->name }}</option>
            @endforeach
        </select>
        <select name="filter" data-no-search class="px-3 py-2 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            <option value="">Semua</option>
            <option value="low_stock" @selected(request('filter') === 'low_stock')>Stok Rendah</option>
        </select>
        {{-- Jumlah data per halaman (maks 500) --}}
        <select name="per_page" data-no-search onchange="this.form.submit()" class="px-3 py-2 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            @foreach([20, 50, 100, 250, 500] as $pp)
            <option value="{{ $pp }}" @selected((int) request('per_page', 20) === $pp)>{{ $pp }} / halaman</option>
            @endforeach
        </select>
        <button type="submit" class="px-4 py-2 bg-blue-600 text-white rounded-xl text-sm hover:bg-blue-700">Filter</button>
        @if(request('search') || request('category') || request('filter') || request('per_page') || request('sort'))
        <a href="{{ route('inventory.index') }}" class="px-4 py-2 border border-gray-200 rounded-xl text-sm hover:bg-gray-50">Reset</a>
        @endif
    </form>

    {{-- Bulk action bar --}}
    <div x-show="selected.length" x-cloak
         class="bg-blue-50 border border-blue-200 rounded-xl px-4 py-2.5 flex items-center justify-between gap-3">
        <span class="text-sm text-blue-700"><span x-text="selected.length"></span> barang terpilih</span>
        <button type="button" @click="bulkDelete()"
                class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-red-600 text-white text-xs font-medium rounded-lg hover:bg-red-700">
            <i class="fas fa-trash text-xs"></i> Hapus Terpilih
        </button>
    </div>
    @php
        $curSort = request('sort');
        $curDir  = strtolower(request('dir')) === 'desc' ? 'desc' : 'asc';
        // Header kolom yang bisa diklik untuk sort. $align: text-left/center/right.
        $sortHeader = function (string $key, string $label, string $align = 'left') use ($curSort, $curDir) {
            $isActive = $curSort === $key;
            $nextDir  = ($isActive && $curDir === 'asc') ? 'desc' : 'asc';
            $params   = array_merge(request()->except('page'), ['sort' => $key, 'dir' => $nextDir]);
            $url      = route('inventory.index') . '?' . http_build_query($params);
            $icon     = !$isActive ? 'fa-sort text-gray-300'
                        : ($curDir === 'asc' ? 'fa-sort-up text-blue-600' : 'fa-sort-down text-blue-600');
            $justify  = $align === 'right' ? 'justify-end' : ($align === 'center' ? 'justify-center' : '');
            return '<a href="' . e($url) . '" class="inline-flex items-center gap-1.5 ' . $justify
                . ' hover:text-blue-600 transition-colors ' . ($isActive ? 'text-blue-600' : '') . '">'
                . e($label) . ' <i class="fas ' . $icon . ' text-[10px]"></i></a>';
        };
    @endphp
    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 text-gray-500 text-xs uppercase tracking-wide">
                <tr>
                    <th class="px-4 py-3 text-center w-10">
                        <input type="checkbox" @change="toggleAll($event)" :checked="allChecked"
                               :disabled="pageIds.length === 0"
                               class="rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                    </th>
                    <th class="px-4 py-3 text-left">{!! $sortHeader('code', 'Kode') !!}</th>
                    <th class="px-4 py-3 text-left">{!! $sortHeader('name', 'Nama Barang') !!}</th>
                    <th class="px-4 py-3 text-left">{!! $sortHeader('category', 'Kategori') !!}</th>
                    <th class="px-4 py-3 text-center">{!! $sortHeader('unit', 'Satuan', 'center') !!}</th>
                    <th class="px-4 py-3 text-center">{!! $sortHeader('stock', 'Stok', 'center') !!}</th>
                    <th class="px-4 py-3 text-right">{!! $sortHeader('price', 'Harga Jual', 'right') !!}</th>
                    <th class="px-4 py-3 text-center">{!! $sortHeader('status', 'Status', 'center') !!}</th>
                    <th class="px-4 py-3 text-center">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-50">
                @forelse($items as $item)
                <tr class="hover:bg-gray-50 transition-colors">
                    <td class="px-4 py-3 text-center">
                        <input type="checkbox" value="{{ $item->id }}" x-model="selected"
                               class="rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                    </td>
                    <td class="px-4 py-3 font-mono text-xs text-gray-600">{{ $item->code }}</td>
                    <td class="px-4 py-3">
                        <a href="{{ route('inventory.show', $item) }}" class="font-medium text-gray-800 hover:text-blue-600">
                            {{ $item->name }}
                        </a>
                        @if($item->is_low_stock)
                        <span class="ml-1 inline-flex items-center px-1.5 py-0.5 rounded text-xs font-medium bg-red-100 text-red-700">
                            <i class="fas fa-exclamation-triangle mr-1"></i> Stok Rendah
                        </span>
                        @endif
                    </td>
                    <td class="px-4 py-3">
                        @if($item->category)
                        <span class="inline-flex items-center gap-1 text-xs">
                            <span class="w-2 h-2 rounded-full" style="background:{{ $item->category->color }}"></span>
                            {{ $item->category->name }}
                        </span>
                        @else
                        <span class="text-gray-400">-</span>
                        @endif
                    </td>
                    <td class="px-4 py-3 text-center text-gray-600">{{ $item->unit }}</td>
                    <td class="px-4 py-3 text-center">
                        <span class="font-semibold {{ $item->is_low_stock ? 'text-red-600' : 'text-gray-800' }}">
                            {{ $item->stock_current }}
                        </span>
                        <span class="text-gray-400 text-xs">/ {{ $item->stock_minimum }} min</span>
                    </td>
                    <td class="px-4 py-3 text-right text-gray-700">
                        Rp {{ number_format($item->sell_price, 0, ',', '.') }}
                    </td>
                    <td class="px-4 py-3 text-center">
                        @if($item->is_active)
                        <span class="badge-active">Aktif</span>
                        @else
                        <span class="badge-suspended">Nonaktif</span>
                        @endif
                    </td>
                    <td class="px-4 py-3 text-center">
                        <div class="flex justify-center gap-1">
                            <a href="{{ route('inventory.show', $item) }}"
                               class="px-2.5 py-1 bg-gray-50 text-gray-600 rounded-lg text-xs hover:bg-gray-100">
                                <i class="fas fa-eye"></i>
                            </a>
                            <a href="{{ route('inventory.edit', $item) }}"
                               class="px-2.5 py-1 bg-blue-50 text-blue-600 rounded-lg text-xs hover:bg-blue-100">
                                <i class="fas fa-edit"></i>
                            </a>
                        </div>
                    </td>
                </tr>
                @empty
                <tr><td colspan="9" class="px-4 py-8 text-center text-gray-400">Belum ada barang.</td></tr>
                @endforelse
            </tbody>
        </table>
        @if($items->hasPages())
        <div class="px-4 py-3 border-t border-gray-100">{{ $items->links() }}</div>
        @endif
    </div>

    {{-- Modal Barang Masuk --}}
    <div x-show="modal" x-cloak
         class="fixed inset-0 z-50 flex items-center justify-center bg-black/40"
         @keydown.escape.window="closeModal()">
        <div class="bg-white rounded-2xl shadow-xl w-full max-w-md mx-4" @click.stop>
            <div class="px-6 py-4 border-b border-gray-100 flex items-center justify-between">
                <h3 class="font-semibold text-gray-800">Barang Masuk</h3>
                <button @click="closeModal()" class="text-gray-400 hover:text-gray-600">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <form @submit.prevent="submit()">
                <div class="p-6 space-y-4">
                    <div x-show="success" class="bg-green-50 border border-green-200 text-green-700 px-4 py-3 rounded-xl text-sm">
                        <i class="fas fa-check-circle mr-1"></i> <span x-text="successMsg"></span>
                    </div>
                    <div x-show="error" class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-sm">
                        <i class="fas fa-exclamation-circle mr-1"></i> <span x-text="errorMsg"></span>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Barang <span class="text-red-500">*</span></label>
                        <select x-model="selectedItem" @change="checkOnt($el)" required
                                class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                            <option value="" data-category="">-- Pilih Barang --</option>
                            @foreach($allItems as $item)
                            <option value="{{ $item->id }}"
                                    data-unit="{{ $item->unit }}"
                                    data-stock="{{ $item->stock_current }}"
                                    data-category="{{ strtoupper($item->category->name ?? '') }}">
                                {{ $item->code }} - {{ $item->name }} (Stok: {{ $item->stock_current }} {{ $item->unit }})
                            </option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">
                            Jumlah <span class="text-red-500">*</span>
                            <span x-show="isOnt" class="ml-1 text-xs text-gray-400 font-normal">(otomatis dari SN)</span>
                        </label>
                        <input type="number"
                               :value="isOnt ? snCount : quantity"
                               @input="if(!isOnt) quantity = $event.target.value"
                               :readonly="isOnt"
                               :class="isOnt ? 'bg-gray-50 text-gray-400 cursor-not-allowed' : ''"
                               min="1" required
                               class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                               placeholder="Masukkan jumlah masuk">
                    </div>
                    <div x-show="isOnt" x-cloak>
                        <div class="flex items-center justify-between mb-2">
                            <label class="block text-sm font-medium text-gray-700">
                                Serial Number (SN)
                                <span class="ml-1 text-xs text-blue-600 font-normal" x-text="snCount > 0 ? '(' + snCount + ' unit)' : ''"></span>
                            </label>
                            <div class="flex items-center gap-1">
                                <button type="button" @click="downloadSnTemplate()"
                                        class="text-xs text-gray-500 hover:text-gray-700 flex items-center gap-1 px-2 py-1 border border-gray-200 rounded-lg hover:bg-gray-50">
                                    <i class="fas fa-download"></i> Template
                                </button>
                                <label class="cursor-pointer text-xs text-green-600 hover:text-green-800 flex items-center gap-1 px-2 py-1 border border-green-200 rounded-lg hover:bg-green-50">
                                    <i class="fas fa-file-excel"></i> Import
                                    <input type="file" accept=".xlsx,.xls,.csv" class="hidden" x-ref="snFileInput" @change="importSnExcel($event)">
                                </label>
                                <button type="button" @click="addSnRow()"
                                        class="text-xs text-blue-600 hover:text-blue-800 flex items-center gap-1 px-2 py-1 border border-blue-200 rounded-lg hover:bg-blue-50">
                                    <i class="fas fa-plus"></i> Tambah
                                </button>
                            </div>
                        </div>
                        <div class="space-y-2 max-h-48 overflow-y-auto pr-1">
                            <template x-for="(s, i) in snList" :key="i">
                                <div class="flex items-center gap-2">
                                    <span class="text-xs text-gray-400 w-5 text-right flex-shrink-0" x-text="i + 1 + '.'"></span>
                                    <input type="text" x-model="snList[i]"
                                           @keydown.enter.prevent="onSnEnter(i)"
                                           class="sn-input flex-1 px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                                           placeholder="Masukkan SN ONT">
                                    <button type="button" @click="if(snList.length > 1) snList.splice(i, 1)"
                                            x-show="snList.length > 1"
                                            class="text-red-400 hover:text-red-600 flex-shrink-0">
                                        <i class="fas fa-times"></i>
                                    </button>
                                </div>
                            </template>
                        </div>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Harga Satuan</label>
                        <input type="number" x-model="unitPrice" min="0"
                               class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                               placeholder="Opsional">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Keterangan</label>
                        <input type="text" x-model="notes" maxlength="200"
                               class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                               placeholder="Opsional">
                    </div>
                </div>
                <div class="px-6 py-4 border-t border-gray-100 flex justify-end gap-2">
                    <button type="button" @click="closeModal()"
                            class="px-4 py-2 border border-gray-200 text-gray-600 text-sm rounded-xl hover:bg-gray-50">
                        Batal
                    </button>
                    <button type="submit" :disabled="loading"
                            class="px-4 py-2 bg-green-600 text-white text-sm font-medium rounded-xl hover:bg-green-700 disabled:opacity-50">
                        <i class="fas fa-save mr-1"></i>
                        <span x-text="loading ? 'Menyimpan...' : 'Simpan'"></span>
                    </button>
                </div>
            </form>
        </div>
    </div>

</div>

{{-- Enhancer: dropdown Kategori jadi bisa dicari. per_page & filter tetap native (data-no-search). --}}
@include('partials.searchable-select')
@endsection
@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/xlsx@0.18.5/dist/xlsx.full.min.js"></script>
<script>
function barangMasuk() {
    return {
        // ── Bulk selection ──
        selected: [],
        pageIds: {{ Illuminate\Support\Js::from($items->getCollection()->pluck('id')->map(fn($i)=>(string)$i)->values()) }},
        get allChecked() { return this.pageIds.length > 0 && this.selected.length === this.pageIds.length; },
        toggleAll(e) { this.selected = e.target.checked ? [...this.pageIds] : []; },
        bulkDelete() {
            if (!this.selected.length) return;
            const ids = [...this.selected];
            // Pakai confirmDialog async (window.confirm di-override app → selalu return false,
            // jadi pola `if (!confirm()) return;` tak jalan). Submit dilakukan di callback OK.
            const doDelete = () => {
                // Bangun & submit form secara langsung (tidak bergantung $refs/x-for agar andal).
                const f = document.createElement('form');
                f.method = 'POST';
                f.action = '{{ route('inventory.bulk-destroy') }}';
                f.style.display = 'none';
                const csrf = document.createElement('input');
                csrf.type = 'hidden'; csrf.name = '_token'; csrf.value = '{{ csrf_token() }}';
                f.appendChild(csrf);
                ids.forEach(id => {
                    const i = document.createElement('input');
                    i.type = 'hidden'; i.name = 'ids[]'; i.value = id;
                    f.appendChild(i);
                });
                document.body.appendChild(f);
                f.submit();
            };
            if (typeof confirmDialog === 'function') {
                confirmDialog('Hapus ' + ids.length + ' barang terpilih? Tindakan ini tidak bisa dibatalkan.', doDelete);
            } else {
                doDelete();
            }
        },
        modal: false,
        loading: false,
        selectedItem: '',
        quantity: '',
        unitPrice: '',
        notes: '',
        snList: [''],
        isOnt: false,
        success: false,
        successMsg: '',
        error: false,
        errorMsg: '',
        get snCount() { return this.snList.filter(s => s.trim() !== '').length; },
        addSnRow() {
            this.snList.push('');
            this.$nextTick(() => {
                const inputs = document.querySelectorAll('.sn-input');
                inputs[inputs.length - 1]?.focus();
            });
        },
        onSnEnter(i) {
            // Hanya tambah baris baru jika baris ini sudah diisi
            if ((this.snList[i] || '').trim() === '') return;
            if (i === this.snList.length - 1) {
                this.addSnRow();
            } else {
                this.$nextTick(() => {
                    const inputs = document.querySelectorAll('.sn-input');
                    inputs[i + 1]?.focus();
                });
            }
        },
        checkOnt(el) {
            const opt = el.options[el.selectedIndex];
            this.isOnt = (opt?.dataset?.category ?? '') === 'ONT';
            if (!this.isOnt) this.snList = [''];
        },
        downloadSnTemplate() {
            const wb = XLSX.utils.book_new();
            const ws = XLSX.utils.aoa_to_sheet([
                ['SN'],
                ['ZTEGC1234567890'],
                ['ZTEGC0987654321'],
            ]);
            ws['!cols'] = [{ wch: 24 }];
            XLSX.utils.book_append_sheet(wb, ws, 'Template SN');
            XLSX.writeFile(wb, 'template_sn_ont.xlsx');
        },
        importSnExcel(event) {
            const file = event.target.files[0];
            if (!file) return;
            const reader = new FileReader();
            reader.onload = (e) => {
                try {
                    const wb   = XLSX.read(new Uint8Array(e.target.result), { type: 'array' });
                    const ws   = wb.Sheets[wb.SheetNames[0]];
                    const rows = XLSX.utils.sheet_to_json(ws, { header: 1 });
                    const sns  = rows.slice(1)
                        .map(r => String(r[0] ?? '').trim())
                        .filter(s => s !== '');
                    if (sns.length) {
                        this.snList = sns;
                    } else {
                        alert('Tidak ada data SN ditemukan di file.');
                    }
                } catch(err) {
                    alert('Gagal membaca file. Pastikan format Excel (.xlsx/.xls) atau CSV.');
                }
                event.target.value = '';
            };
            reader.readAsArrayBuffer(file);
        },
        openModal() {
            this.modal = true;
            this.success = false;
            this.error = false;
            this.selectedItem = '';
            this.quantity = '';
            this.unitPrice = '';
            this.notes = '';
            this.snList = [''];
            this.isOnt = false;
        },
        closeModal() {
            this.modal = false;
        },
        async submit() {
            const qty = this.isOnt ? this.snCount : parseInt(this.quantity);
            if (!this.selectedItem || !qty || qty < 1) return;
            if (this.isOnt && this.snCount === 0) { this.error = true; this.errorMsg = 'Masukkan minimal 1 SN.'; return; }
            this.loading = true;
            this.success = false;
            this.error = false;
            const url = `/inventory/${this.selectedItem}/adjust-stock`;
            const body = new FormData();
            body.append('_token', '{{ csrf_token() }}');
            body.append('type', 'in');
            body.append('quantity', qty);
            if (this.unitPrice) body.append('unit_price', this.unitPrice);
            if (this.notes) body.append('notes', this.notes);
            if (this.isOnt) {
                const sns = this.snList.filter(s => s.trim() !== '');
                if (sns.length) body.append('sn', sns.join(','));
            }
            try {
                const res = await fetch(url, { method: 'POST', body, headers: { 'Accept': 'application/json' } });
                const json = await res.json();
                if (json.success) {
                    this.success = true;
                    this.successMsg = json.message || 'Stok berhasil diperbarui.';
                    setTimeout(() => { this.closeModal(); window.location.reload(); }, 1200);
                } else {
                    this.error = true;
                    this.errorMsg = json.message || 'Gagal memperbarui stok.';
                }
            } catch (e) {
                this.error = true;
                this.errorMsg = 'Terjadi kesalahan. Silakan coba lagi.';
            }
            this.loading = false;
        }
    }
}
</script>
@endpush
