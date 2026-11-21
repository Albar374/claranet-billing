@extends('layouts.staff-portal', ['portal' => 'gudang'])
@section('title', 'Stok Barang')
@section('header', 'Stok Barang')

@section('content')
<div class="bg-white rounded-xl border border-gray-200 shadow-sm" x-data="stockManager()">
    <div class="px-5 py-3 flex items-center justify-between flex-wrap gap-2">
        <h2 class="font-semibold">Daftar Barang</h2>
        <div class="flex items-center gap-2 flex-wrap">
            <a href="{{ route('gudang.items.export', request()->only(['q', 'location'])) }}"
               class="inline-flex items-center gap-2 px-3 py-2 bg-emerald-600 text-white text-sm font-medium rounded-xl hover:bg-emerald-700">
                <i class="fas fa-file-excel"></i> Export
            </a>
            <button type="button" onclick="window.dispatchEvent(new CustomEvent('open-import'))"
                    class="inline-flex items-center gap-2 px-3 py-2 bg-teal-600 text-white text-sm font-medium rounded-xl hover:bg-teal-700">
                <i class="fas fa-file-import"></i> Import
            </button>
            <button type="button" @click="openModal('in')"
                    class="inline-flex items-center gap-2 px-3 py-2 bg-green-600 text-white text-sm font-medium rounded-xl hover:bg-green-700">
                <i class="fas fa-arrow-down"></i> Barang Masuk
            </button>
            <button type="button" @click="openModal('out')"
                    class="inline-flex items-center gap-2 px-3 py-2 bg-red-600 text-white text-sm font-medium rounded-xl hover:bg-red-700">
                <i class="fas fa-arrow-up"></i> Barang Keluar
            </button>
            <a href="{{ route('gudang.items.create') }}"
               class="inline-flex items-center gap-2 px-3 py-2 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700">
                <i class="fas fa-plus"></i> Tambah Barang
            </a>
        </div>
    </div>

    <form method="GET" class="p-4 flex flex-wrap gap-2">
        <input type="text" name="q" value="{{ request('q') }}" placeholder="Cari nama/kode/lokasi…"
               class="border border-gray-300 rounded-lg px-3 py-1.5 text-sm flex-1 min-w-[200px]">
        <select name="location" class="border border-gray-300 rounded-lg px-3 py-1.5 text-sm">
            <option value="">— Semua Lokasi —</option>
            @foreach ($locations as $loc)
                <option value="{{ $loc }}" @selected(request('location')===$loc)>{{ $loc }}</option>
            @endforeach
        </select>
        @if (request('status') === 'active')<input type="hidden" name="status" value="active">@endif
        @if (request('stock') === 'low')<input type="hidden" name="stock" value="low">@endif
        <button class="px-3 py-1.5 rounded-lg bg-gray-700 text-white text-sm hover:bg-gray-800">Filter</button>
        @if (request('stock') === 'low' || request('status') === 'active')
            <a href="{{ route('gudang.items', request()->only(['q', 'location'])) }}"
               class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-red-50 text-red-700 text-xs border border-red-200 hover:bg-red-100"
               title="Hapus filter">{{ request('stock') === 'low' ? 'Stok Menipis' : 'Barang Aktif' }} ✕</a>
        @endif
    </form>

    {{-- Bulk action bar --}}
    <div x-show="selected.length" x-cloak class="mx-4 mb-2 bg-blue-50 border border-blue-200 rounded-xl px-4 py-2.5 flex items-center justify-between gap-3">
        <span class="text-sm text-blue-700"><span x-text="selected.length"></span> barang terpilih</span>
        <button type="button" @click="bulkDelete()"
                class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-red-600 text-white text-xs font-medium rounded-lg hover:bg-red-700">
            <i class="fas fa-trash text-xs"></i> Hapus Terpilih
        </button>
    </div>

    <div class="overflow-x-auto">
        <table class="w-full text-xs whitespace-nowrap">
            <thead class="bg-gray-50 text-[10px] uppercase text-gray-500">
                <tr>
                    <th class="px-3 py-1 w-8 text-center">
                        <input type="checkbox" @change="toggleAll($event)" :checked="allChecked"
                               :disabled="pageIds.length === 0" class="rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                    </th>
                    <th class="text-left px-3 py-1">Kode</th>
                    <th class="text-left px-3 py-1">Nama</th>
                    <th class="text-left px-3 py-1">Kategori</th>
                    <th class="text-left px-3 py-1">Lokasi</th>
                    <th class="text-right px-3 py-1">Stok</th>
                    <th class="text-right px-3 py-1">Minimum</th>
                    <th class="text-right px-3 py-1 w-56">Aksi</th>
                </tr>
            </thead>
            <tbody class="">
                @forelse ($items as $it)
                    <tr class="hover:bg-gray-50 {{ $it->is_low_stock ? 'bg-red-50' : '' }}">
                        <td class="px-3 py-1 text-center">
                            <input type="checkbox" value="{{ $it->id }}" x-model="selected"
                                   class="rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                        </td>
                        <td class="px-3 py-1 font-mono text-xs">{{ $it->code }}</td>
                        <td class="px-3 py-1">{{ $it->name }}</td>
                        <td class="px-3 py-1 text-xs text-gray-500">{{ $it->category?->name ?? '-' }}</td>
                        <td class="px-3 py-1">{{ $it->location ?: '-' }}</td>
                        <td class="px-3 py-1 text-right font-semibold">{{ $it->stock_current }}</td>
                        <td class="px-3 py-1 text-right text-xs text-gray-500">{{ $it->stock_minimum }}</td>
                        <td class="px-3 py-1 text-right whitespace-nowrap space-x-1">
                            <a href="{{ route('gudang.items.detail', $it->id) }}"
                               class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-medium rounded-lg bg-gray-100 text-gray-700 border border-gray-200 hover:bg-gray-200">
                                <i class="fas fa-eye"></i> Detail
                            </a>
                            <a href="{{ route('gudang.items.edit', $it->id) }}"
                               class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-medium rounded-lg bg-blue-50 text-blue-700 border border-blue-200 hover:bg-blue-100">
                                <i class="fas fa-pen"></i> Edit
                            </a>
                            <form method="POST" action="{{ route('gudang.items.destroy', $it->id) }}" class="inline"
                                  onsubmit="return confirm('Hapus {{ $it->name }}?');">
                                @csrf @method('DELETE')
                                <button class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-medium rounded-lg bg-red-50 text-red-700 border border-red-200 hover:bg-red-100">
                                    <i class="fas fa-trash"></i> Hapus
                                </button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="text-center py-8 text-gray-400">Tidak ada barang. Klik "Tambah Barang" untuk membuat.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="p-4">{{ $items->links() }}</div>

    {{-- Modal Barang Masuk / Keluar --}}
    <div x-show="modal" x-cloak
         class="fixed inset-0 z-50 flex items-center justify-center bg-black/40"
         @keydown.escape.window="closeModal()">
        <div class="bg-white rounded-2xl shadow-xl w-full max-w-md mx-4" @click.stop>
            <div class="px-6 py-4 flex items-center justify-between">
                <h3 class="font-semibold text-gray-800" x-text="type === 'in' ? 'Barang Masuk' : 'Barang Keluar'"></h3>
                <button @click="closeModal()" class="text-gray-400 hover:text-gray-600">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <form @submit.prevent="submit()">
                <div class="p-6 space-y-4">
                    <div x-show="success" class="bg-green-50 border border-green-200 text-green-700 px-3 py-3 rounded-xl text-sm">
                        <i class="fas fa-check-circle mr-1"></i> <span x-text="successMsg"></span>
                    </div>
                    <div x-show="error" class="bg-red-50 border border-red-200 text-red-700 px-3 py-3 rounded-xl text-sm">
                        <i class="fas fa-exclamation-circle mr-1"></i> <span x-text="errorMsg"></span>
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Barang <span class="text-red-500">*</span></label>
                        <select x-model="selectedItem" @change="checkOnt($el)" required
                                class="w-full px-3 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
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
                               class="w-full px-3 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                               :placeholder="type === 'in' ? 'Masukkan jumlah masuk' : 'Masukkan jumlah keluar'">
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
                                    <input type="file" accept=".xlsx,.xls,.csv" class="hidden" @change="importSnExcel($event)">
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
                                           :data-idx="i"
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
                        <label class="block text-sm font-medium text-gray-700 mb-1">Keterangan</label>
                        <input type="text" x-model="notes" maxlength="200"
                               class="w-full px-3 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                               :placeholder="type === 'in' ? 'mis. Pembelian, Retur supplier' : 'mis. Dipakai internal, Hilang'">
                    </div>
                </div>
                <div class="px-6 py-4 border-t border-gray-100 flex justify-end gap-2">
                    <button type="button" @click="closeModal()"
                            class="px-3 py-2 border border-gray-200 text-gray-600 text-sm rounded-xl hover:bg-gray-50">
                        Batal
                    </button>
                    <button type="submit" :disabled="loading"
                            :class="type === 'in' ? 'bg-green-600 hover:bg-green-700' : 'bg-red-600 hover:bg-red-700'"
                            class="px-3 py-2 text-white text-sm font-medium rounded-xl disabled:opacity-50">
                        <i class="fas fa-save mr-1"></i>
                        <span x-text="loading ? 'Menyimpan...' : 'Simpan'"></span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- Modal Import Data Barang --}}
<div x-data="{ open: false }" x-cloak x-show="open"
     @open-import.window="open = true"
     @keydown.escape.window="open = false"
     class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4"
     @click.self="open = false">
    <div class="bg-white rounded-2xl shadow-xl w-full max-w-md" @click.stop>
        <div class="px-5 py-3.5 border-b border-gray-100 flex items-center justify-between">
            <h3 class="font-semibold text-gray-800"><i class="fas fa-file-import mr-2 text-teal-600"></i>Import Data Barang</h3>
            <button type="button" @click="open=false" class="text-gray-400 hover:text-gray-700"><i class="fas fa-times"></i></button>
        </div>
        <form method="POST" action="{{ route('gudang.items.import') }}" enctype="multipart/form-data" class="p-5 space-y-4">
            @csrf
            <div class="bg-blue-50 border border-blue-100 text-blue-800 text-xs rounded-xl p-3">
                <p class="font-medium mb-1"><i class="fas fa-circle-info mr-1"></i> Cara import:</p>
                <ol class="list-decimal ml-4 space-y-0.5">
                    <li>Unduh template, isi data barang mulai baris ke-2.</li>
                    <li>Hapus baris contoh, lalu unggah filenya.</li>
                </ol>
                <p class="mt-1.5 text-[11px]"><i class="fas fa-lightbulb mr-1 text-amber-500"></i> Kategori yang belum terdaftar otomatis dibuat saat import.</p>
            </div>
            <a href="{{ route('gudang.items.template') }}"
               class="inline-flex items-center gap-2 px-3 py-2 border border-gray-300 rounded-xl text-sm text-gray-700 hover:bg-gray-50 w-full justify-center">
                <i class="fas fa-download text-gray-500"></i> Download Template Excel
            </a>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">File Excel <span class="text-red-500">*</span></label>
                <input type="file" name="file" accept=".xlsx,.xls,.csv" required
                       class="w-full text-sm border border-gray-300 rounded-xl px-3 py-2 file:mr-3 file:py-1 file:px-3 file:rounded-lg file:border-0 file:bg-teal-50 file:text-teal-700 file:text-sm hover:file:bg-teal-100">
                <p class="text-[11px] text-gray-400 mt-1">Format .xlsx, .xls, atau .csv (maks 10 MB).</p>
            </div>
            <div class="flex justify-end gap-2 pt-1">
                <button type="button" @click="open=false" class="px-4 py-2 border border-gray-300 text-gray-700 text-sm rounded-xl hover:bg-gray-50">Batal</button>
                <button type="submit" class="px-4 py-2 bg-teal-600 text-white text-sm font-medium rounded-xl hover:bg-teal-700">
                    <i class="fas fa-upload mr-1"></i> Import Sekarang
                </button>
            </div>
        </form>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/xlsx@0.18.5/dist/xlsx.full.min.js"></script>
<script>
function stockManager() {
    return {
        // ── Bulk selection ──
        selected: [],
        pageIds: {{ Illuminate\Support\Js::from($items->getCollection()->pluck('id')->map(fn($i)=>(string)$i)->values()) }},
        get allChecked() { return this.pageIds.length > 0 && this.selected.length === this.pageIds.length; },
        toggleAll(e) { this.selected = e.target.checked ? [...this.pageIds] : []; },
        bulkDelete() {
            if (!this.selected.length) return;
            if (!confirm('Hapus ' + this.selected.length + ' barang terpilih? Barang yang sudah punya transaksi akan dilewati.')) return;
            const f = document.createElement('form');
            f.method = 'POST';
            f.action = '{{ route('gudang.items.bulk-destroy') }}';
            f.style.display = 'none';
            const csrf = document.createElement('input');
            csrf.type = 'hidden'; csrf.name = '_token'; csrf.value = '{{ csrf_token() }}';
            f.appendChild(csrf);
            this.selected.forEach(id => {
                const i = document.createElement('input');
                i.type = 'hidden'; i.name = 'ids[]'; i.value = id;
                f.appendChild(i);
            });
            document.body.appendChild(f);
            f.submit();
        },
        modal: false,
        loading: false,
        type: 'in',
        selectedItem: '',
        quantity: '',
        notes: '',
        snList: [''],
        isOnt: false,
        success: false, successMsg: '',
        error: false,   errorMsg: '',
        get snCount() { return this.snList.filter(s => s.trim() !== '').length; },
        checkOnt(el) {
            const opt = el.options[el.selectedIndex];
            this.isOnt = (opt?.dataset?.category ?? '') === 'ONT';
            if (!this.isOnt) this.snList = [''];
        },
        addSnRow() {
            this.snList.push('');
            this.$nextTick(() => {
                const inputs = document.querySelectorAll('.sn-input');
                inputs[inputs.length - 1]?.focus();
            });
        },
        downloadSnTemplate() {
            if (typeof XLSX === 'undefined') { alert('Library Excel belum siap, coba lagi.'); return; }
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
            if (typeof XLSX === 'undefined') { alert('Library Excel belum siap, coba lagi.'); return; }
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
                } catch (err) {
                    alert('Gagal membaca file. Pastikan format Excel (.xlsx/.xls) atau CSV.');
                }
                event.target.value = '';
            };
            reader.readAsArrayBuffer(file);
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
        openModal(type) {
            this.type = type;
            this.modal = true;
            this.success = false;
            this.error = false;
            this.selectedItem = '';
            this.quantity = '';
            this.notes = '';
            this.snList = [''];
            this.isOnt = false;
        },
        closeModal() { this.modal = false; },
        async submit() {
            const qty = this.isOnt ? this.snCount : parseInt(this.quantity);
            if (!this.selectedItem || !qty || qty < 1) return;
            if (this.isOnt && this.snCount === 0) { this.error = true; this.errorMsg = 'Masukkan minimal 1 SN.'; return; }
            this.loading = true;
            this.success = false;
            this.error = false;
            const url = `/gudang/barang/${this.selectedItem}/adjust`;
            const body = new FormData();
            body.append('_token', '{{ csrf_token() }}');
            body.append('type', this.type);
            body.append('quantity', qty);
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
                    setTimeout(() => { this.closeModal(); window.location.reload(); }, 1000);
                } else {
                    this.error = true;
                    this.errorMsg = json.message || 'Gagal memperbarui stok.';
                }
            } catch (e) {
                this.error = true;
                this.errorMsg = 'Terjadi kesalahan. Silakan coba lagi.';
            }
            this.loading = false;
        },
    };
}
</script>
@endsection
