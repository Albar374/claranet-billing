@extends('layouts.app')
@section('title', 'Tambah Barang')
@section('breadcrumb')
<a href="{{ route('inventory.index') }}" class="text-gray-400 hover:text-gray-600">Stok Barang</a>
<span class="mx-2 text-gray-300">/</span>
<span class="text-gray-600">Tambah Barang</span>
@endsection

@section('content')
<div class="max-w-2xl">
    <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-6">
        <h2 class="font-semibold text-gray-800 mb-6">Tambah Barang Baru</h2>

        @if($errors->any())
        <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-sm mb-4">
            <ul class="list-disc list-inside space-y-1">
                @foreach($errors->all() as $err)<li>{{ $err }}</li>@endforeach
            </ul>
        </div>
        @endif

        <form method="POST" action="{{ route('inventory.store') }}" class="space-y-5"
              x-data="createItemForm()"
              @submit="if(isOnt){ $el.querySelector('[name=sn]').value = snValue(); $el.querySelector('[name=stock_current]').value = snCount; }">
            @csrf

            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Kode Barang <span class="text-red-500">*</span></label>
                    <input type="text" name="code" value="{{ old('code', $nextCode) }}" required
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Satuan <span class="text-red-500">*</span></label>
                    <select name="unit" required class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                        <option value="">-- Pilih Satuan --</option>
                        @foreach($units as $u)
                        <option value="{{ $u }}" @selected(old('unit', 'pcs') === $u)>{{ $u }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Nama Barang <span class="text-red-500">*</span></label>
                <input type="text" name="name" value="{{ old('name') }}" required
                       class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Kategori</label>
                <select name="inventory_category_id" @change="checkOnt($el)"
                        class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                    <option value="" data-name="">-- Tanpa Kategori --</option>
                    @foreach($categories as $cat)
                    <option value="{{ $cat->id }}" data-name="{{ $cat->name }}" @selected(old('inventory_category_id') == $cat->id)>{{ $cat->name }}</option>
                    @endforeach
                </select>
            </div>

            <div x-show="isOnt" x-cloak>
                <div class="flex items-center justify-between mb-2">
                    <label class="block text-sm font-medium text-gray-700">
                        Serial Number (SN)
                        <span class="ml-1 text-xs text-blue-600 font-normal" x-text="snCount > 0 ? '(' + snCount + ' unit)' : ''"></span>
                    </label>
                    <div class="flex items-center gap-2">
                        <button type="button" @click="downloadSnTemplate()"
                                class="text-xs text-gray-500 hover:text-gray-700 flex items-center gap-1 px-2 py-1 border border-gray-200 rounded-lg hover:bg-gray-50">
                            <i class="fas fa-download"></i> Template
                        </button>
                        <label class="cursor-pointer text-xs text-green-600 hover:text-green-800 flex items-center gap-1 px-2 py-1 border border-green-200 rounded-lg hover:bg-green-50">
                            <i class="fas fa-file-excel"></i> Import Excel
                            <input type="file" accept=".xlsx,.xls,.csv" class="hidden" @change="importSnExcel($event)">
                        </label>
                        <button type="button" @click="addSn()"
                                class="text-xs text-blue-600 hover:text-blue-800 flex items-center gap-1 px-2 py-1 border border-blue-200 rounded-lg hover:bg-blue-50">
                            <i class="fas fa-plus"></i> Tambah SN
                        </button>
                    </div>
                </div>
                <div class="space-y-2 max-h-60 overflow-y-auto pr-1">
                    <template x-for="(sn, i) in snList" :key="i">
                        <div class="flex items-center gap-2">
                            <span class="text-xs text-gray-400 w-5 text-right flex-shrink-0" x-text="i + 1 + '.'"></span>
                            <input type="text" x-model="snList[i]"
                                   class="flex-1 px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                                   placeholder="Masukkan SN ONT">
                            <button type="button" @click="removeSn(i)"
                                    x-show="snList.length > 1"
                                    class="text-red-400 hover:text-red-600 flex-shrink-0">
                                <i class="fas fa-times"></i>
                            </button>
                        </div>
                    </template>
                </div>
                <input type="hidden" name="sn" value="{{ old('sn') }}">
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Deskripsi</label>
                <textarea name="description" rows="2"
                          class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">{{ old('description') }}</textarea>
            </div>

            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Harga Modal (Rp)</label>
                    <input type="number" name="cost_price" value="{{ old('cost_price', 0) }}" min="0" step="100"
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Harga Jual (Rp)</label>
                    <input type="number" name="sell_price" value="{{ old('sell_price', 0) }}" min="0" step="100"
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
            </div>

            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">
                        Stok Awal <span class="text-red-500">*</span>
                        <span x-show="isOnt" class="ml-1 text-xs text-gray-400 font-normal">(otomatis dari SN)</span>
                    </label>
                    <input type="number" name="stock_current"
                           :value="isOnt ? snCount : undefined"
                           :readonly="isOnt"
                           :class="isOnt ? 'bg-gray-50 text-gray-400 cursor-not-allowed' : ''"
                           value="{{ old('stock_current', 0) }}" min="0" required
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Stok Minimum <span class="text-red-500">*</span></label>
                    <input type="number" name="stock_minimum" value="{{ old('stock_minimum', 0) }}" min="0" required
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Lokasi Penyimpanan</label>
                <input type="text" name="location" value="{{ old('location') }}"
                       class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>

            <div class="flex items-center gap-2">
                <input type="checkbox" name="is_active" value="1" id="is_active" {{ old('is_active', true) ? 'checked' : '' }} class="rounded border-gray-300">
                <label for="is_active" class="text-sm text-gray-700">Barang Aktif</label>
            </div>

            <div class="flex justify-end gap-3 pt-2">
                <a href="{{ route('inventory.index') }}"
                   class="px-4 py-2 border border-gray-200 rounded-xl text-sm hover:bg-gray-50">Batal</a>
                <button type="submit"
                        class="px-4 py-2 bg-blue-600 text-white rounded-xl text-sm hover:bg-blue-700">Simpan</button>
            </div>
        </form>
    </div>
</div>
@endsection
@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/xlsx@0.18.5/dist/xlsx.full.min.js"></script>
<script>
function createItemForm() {
    return {
        isOnt: false,
        snList: [''],
        // Saat validasi server gagal (back()->withInput()), kategori ter-pilih ulang
        // lewat old() tapi event @change tidak terpicu → isOnt tetap false dan daftar
        // SN hilang, user harus mengetik ulang semua SN. Pulihkan dari old().
        init() {
            const sel = this.$el.querySelector('[name=inventory_category_id]');
            if (sel) this.checkOnt(sel);
            const oldSn = @json((string) old('sn', ''));
            if (this.isOnt && oldSn) {
                const list = oldSn.split(',').map(s => s.trim()).filter(Boolean);
                if (list.length) this.snList = list;
            }
        },
        get snCount() { return this.snList.filter(s => s.trim() !== '').length; },
        checkOnt(el) {
            this.isOnt = el.options[el.selectedIndex]?.dataset?.name?.toUpperCase() === 'ONT';
            if (!this.isOnt) this.snList = [''];
        },
        addSn()     { this.snList.push(''); },
        removeSn(i) { if (this.snList.length > 1) this.snList.splice(i, 1); },
        snValue()   { return this.snList.filter(s => s.trim() !== '').join(','); },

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
    };
}
</script>
@endpush
