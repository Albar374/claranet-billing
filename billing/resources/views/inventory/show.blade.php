@extends('layouts.app')
@section('title', $item->name)
@section('breadcrumb')
<a href="{{ route('inventory.index') }}" class="text-gray-400 hover:text-gray-600">Stok Barang</a>
<span class="mx-2 text-gray-300">/</span>
<span class="text-gray-600">{{ $item->name }}</span>
@endsection

@section('content')
<div class="space-y-6">

    {{-- Header --}}
    <div class="flex items-start justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-xl font-bold text-gray-800">{{ $item->name }}</h1>
            <p class="text-gray-500 text-sm font-mono">{{ $item->code }}</p>
        </div>
        <div class="flex gap-2">
            @if(strtoupper($item->category?->name ?? '') !== 'ONT')
            <button onclick="document.getElementById('modal-adjust').classList.remove('hidden')"
                    class="inline-flex items-center gap-2 px-4 py-2 bg-green-600 text-white text-sm font-medium rounded-xl hover:bg-green-700 transition-colors">
                <i class="fas fa-sliders"></i> Sesuaikan Stok
            </button>
            @endif
            <a href="{{ route('inventory.edit', $item) }}"
               class="inline-flex items-center gap-2 px-4 py-2 bg-white text-gray-700 text-sm font-medium rounded-xl border border-gray-200 hover:bg-gray-50 transition-colors">
                <i class="fas fa-edit"></i> Edit
            </a>
        </div>
    </div>

    @if(session('success'))
    <div class="bg-green-50 border border-green-200 text-green-700 px-4 py-3 rounded-xl text-sm">{{ session('success') }}</div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

        {{-- Info --}}
        <div class="space-y-5">
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5">
                <h3 class="font-semibold text-gray-800 mb-4 flex items-center gap-2">
                    <i class="fas fa-box text-blue-500"></i> Informasi Barang
                </h3>
                <div class="space-y-3 text-sm">
                    <div class="flex justify-between">
                        <span class="text-gray-500">Kategori</span>
                        <span class="text-gray-800">
                            @if($item->category)
                            <span class="inline-flex items-center gap-1">
                                <span class="w-2 h-2 rounded-full" style="background:{{ $item->category->color }}"></span>
                                {{ $item->category->name }}
                            </span>
                            @else — @endif
                        </span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-gray-500">Satuan</span>
                        <span class="text-gray-800">{{ $item->unit }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-gray-500">Lokasi</span>
                        <span class="text-gray-800">{{ $item->location ?? '-' }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-gray-500">Status</span>
                        <span>
                            @if($item->is_active)<span class="badge-active">Aktif</span>
                            @else<span class="badge-suspended">Nonaktif</span>@endif
                        </span>
                    </div>
                    @if($item->description)
                    <div class="pt-2 border-t border-gray-100">
                        <p class="text-gray-500 text-xs mb-1">Deskripsi</p>
                        <p class="text-gray-700">{{ $item->description }}</p>
                    </div>
                    @endif
                </div>
            </div>

            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5">
                <h3 class="font-semibold text-gray-800 mb-4 flex items-center gap-2">
                    <i class="fas fa-warehouse text-indigo-500"></i> Stok
                </h3>
                <div class="space-y-3 text-sm">
                    <div class="flex justify-between items-center">
                        <span class="text-gray-500">Stok Saat Ini</span>
                        <span class="text-2xl font-bold {{ $item->is_low_stock ? 'text-red-600' : 'text-green-600' }}">
                            {{ $item->stock_current }}
                        </span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-gray-500">Stok Minimum</span>
                        <span class="text-gray-800">{{ $item->stock_minimum }}</span>
                    </div>
                    @if($item->is_low_stock)
                    <div class="bg-red-50 border border-red-200 rounded-lg p-2 text-xs text-red-700 flex items-center gap-1">
                        <i class="fas fa-exclamation-triangle"></i> Stok di bawah minimum!
                    </div>
                    @endif
                </div>
            </div>

            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5">
                <h3 class="font-semibold text-gray-800 mb-4 flex items-center gap-2">
                    <i class="fas fa-tag text-yellow-500"></i> Harga
                </h3>
                <div class="space-y-3 text-sm">
                    <div class="flex justify-between">
                        <span class="text-gray-500">Harga Modal</span>
                        <span class="text-gray-800">Rp {{ number_format($item->cost_price, 0, ',', '.') }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-gray-500">Harga Jual</span>
                        <span class="text-gray-800 font-semibold">Rp {{ number_format($item->sell_price, 0, ',', '.') }}</span>
                    </div>
                </div>
            </div>
        </div>

        {{-- Tabel SN (ONT only) --}}
        @if($snList->isNotEmpty())
        <div class="lg:col-span-2" x-data="snTable()">
            <div class="bg-white rounded-xl shadow-sm border border-gray-100">

                {{-- Toolbar --}}
                <div class="px-5 py-4 border-b border-gray-100 space-y-3">
                    <div class="flex items-center justify-between gap-3 flex-wrap">
                        <h3 class="font-semibold text-gray-800 flex items-center gap-2">
                            <i class="fas fa-barcode text-blue-500"></i> Daftar Serial Number (SN)
                            <span class="text-xs font-normal text-gray-400">({{ $snList->count() }} unit)</span>
                        </h3>
                        {{-- Bulk delete button --}}
                        <div x-show="selected.length > 0" class="flex items-center gap-2">
                            <span class="text-sm text-gray-500" x-text="selected.length + ' dipilih'"></span>
                            <button @click="submitBulkDelete()"
                                    class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-red-600 text-white text-xs font-medium rounded-lg hover:bg-red-700 transition-colors">
                                <i class="fas fa-trash"></i> Hapus Terpilih
                            </button>
                        </div>
                    </div>
                    {{-- SN Search --}}
                    <form method="GET" action="{{ request()->url() }}" class="flex gap-2">
                        @if(request('trx_search'))<input type="hidden" name="trx_search" value="{{ request('trx_search') }}">@endif
                        <input type="text" name="sn_search" value="{{ $snSearch }}"
                               placeholder="Cari SN atau nomor referensi..."
                               class="flex-1 px-3 py-1.5 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                        <button type="submit" class="px-3 py-1.5 bg-blue-600 text-white text-xs rounded-lg hover:bg-blue-700">Cari</button>
                        @if($snSearch)
                        <a href="{{ request()->fullUrlWithoutQuery(['sn_search','sn_page']) }}"
                           class="px-3 py-1.5 border border-gray-200 text-xs rounded-lg hover:bg-gray-50 text-gray-600">Reset</a>
                        @endif
                    </form>
                </div>

                <table class="w-full text-sm">
                    <thead class="bg-gray-50 text-gray-500 text-xs uppercase tracking-wide">
                        <tr>
                            <th class="px-4 py-3 text-center w-10">
                                <input type="checkbox" @change="toggleAll($event)"
                                       :checked="allSelected()"
                                       class="rounded border-gray-300 text-blue-600">
                            </th>
                            <th class="px-4 py-3 text-left">Serial Number</th>
                            <th class="px-4 py-3 text-center">Status</th>
                            <th class="px-4 py-3 text-left">Ref</th>
                            <th class="px-4 py-3 text-left">Keterangan</th>
                            <th class="px-4 py-3 text-left">Tanggal</th>
                            <th class="px-4 py-3 text-center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-50">
                        @foreach($snPage as $i => $s)
                        <tr class="hover:bg-gray-50 transition-colors" id="sn-row-{{ $loop->iteration }}">
                            <td class="px-4 py-3 text-center">
                                <input type="checkbox" value="{{ $s['key'] }}"
                                       @change="toggleOne($event)"
                                       :checked="selected.includes('{{ $s['key'] }}')"
                                       class="rounded border-gray-300 text-blue-600">
                            </td>
                            <td class="px-4 py-3 font-mono font-medium text-gray-800">{{ $s['sn'] }}</td>
                            <td class="px-4 py-3 text-center">
                                @if($s['type'] === 'in')
                                <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-green-100 text-green-700">
                                    <i class="fas fa-arrow-down mr-1"></i> Masuk
                                </span>
                                @elseif($s['type'] === 'out')
                                <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-blue-100 text-blue-700">
                                    <i class="fas fa-user mr-1"></i> Terpasang
                                </span>
                                @elseif($s['type'] === 'damaged')
                                <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-red-100 text-red-700">
                                    <i class="fas fa-tools mr-1"></i> Rusak
                                </span>
                                @elseif($s['type'] === 'check')
                                <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-yellow-100 text-yellow-700">
                                    <i class="fas fa-magnifying-glass mr-1"></i> Perlu Cek
                                </span>
                                @else
                                <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-gray-100 text-gray-700">
                                    <i class="fas fa-sync mr-1"></i> Sesuaian
                                </span>
                                @endif
                            </td>
                            <td class="px-4 py-3 font-mono text-xs text-gray-500">{{ $s['ref'] }}</td>
                            <td class="px-4 py-3 text-xs text-gray-500">{{ $s['note'] ?? '-' }}</td>
                            <td class="px-4 py-3 text-xs text-gray-400">{{ $s['date']->format('d M Y') }}</td>
                            <td class="px-4 py-3 text-center">
                                <div class="flex items-center justify-center gap-1">
                                    <button @click="openEdit('{{ $s['key'] }}', '{{ $s['sn'] }}', {{ $s['transaction_id'] }})"
                                            class="px-2 py-1 bg-blue-50 text-blue-600 rounded-lg text-xs hover:bg-blue-100">
                                        <i class="fas fa-edit"></i>
                                    </button>
                                    <button @click="submitDelete('{{ $s['key'] }}', {{ $s['transaction_id'] }}, '{{ addslashes($s['sn']) }}')"
                                            class="px-2 py-1 bg-red-50 text-red-600 rounded-lg text-xs hover:bg-red-100">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                </div>
                            </td>
                        </tr>
                        @endforeach
                        @if($snPage->isEmpty())
                        <tr><td colspan="7" class="px-4 py-6 text-center text-gray-400 text-sm">Tidak ada data SN.</td></tr>
                        @endif
                    </tbody>
                </table>

                @if($snPage->hasPages())
                <div class="px-4 py-3 border-t border-gray-100">{{ $snPage->links() }}</div>
                @endif
            </div>

            {{-- Hidden forms --}}
            <form id="form-sn-delete" method="POST" action="{{ route('inventory.sn.delete', $item) }}" class="hidden">
                @csrf @method('DELETE')
                <input type="hidden" name="transaction_id" id="del-trx-id">
                <input type="hidden" name="sn" id="del-sn">
            </form>
            <form id="form-sn-bulk" method="POST" action="{{ route('inventory.sn.bulk-delete', $item) }}" class="hidden">
                @csrf @method('DELETE')
                <div id="bulk-keys-container"></div>
            </form>

            {{-- Edit SN Modal --}}
            <div x-show="editModal" x-cloak
                 class="fixed inset-0 z-50 flex items-center justify-center" style="background:rgba(0,0,0,0.5)"
                 @keydown.escape.window="editModal = false" @click.self="editModal = false">
                <div class="bg-white rounded-2xl shadow-xl w-full max-w-md mx-4">
                    <div class="flex items-center justify-between p-5 border-b border-gray-100">
                        <h3 class="font-bold text-gray-900">Edit Serial Number</h3>
                        <button type="button" @click="editModal = false" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
                    </div>
                    <form method="POST" :action="'{{ route('inventory.sn.update', $item) }}'" class="p-5 space-y-4">
                        @csrf @method('PUT')
                        <input type="hidden" name="transaction_id" :value="editTrxId">
                        <input type="hidden" name="old_sn" :value="editOldSn">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Serial Number</label>
                            <input type="text" name="new_sn" x-model="editNewSn" required
                                   class="w-full px-3 py-2 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                        </div>
                        <div class="flex gap-3 pt-1">
                            <button type="submit"
                                    class="flex-1 bg-blue-600 text-white py-2.5 rounded-xl text-sm font-semibold hover:bg-blue-700">Simpan</button>
                            <button type="button" @click="editModal = false"
                                    class="flex-1 bg-gray-100 text-gray-700 py-2.5 rounded-xl text-sm font-semibold hover:bg-gray-200">Batal</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
        @endif

        {{-- Riwayat Transaksi --}}
        <div class="lg:col-span-2">
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
                <div class="px-5 py-4 border-b border-gray-100 space-y-3">
                    <h3 class="font-semibold text-gray-800">Riwayat Transaksi</h3>
                    <form method="GET" action="{{ request()->url() }}" class="flex gap-2">
                        @if(request('sn_search'))<input type="hidden" name="sn_search" value="{{ request('sn_search') }}">@endif
                        <input type="text" name="trx_search" value="{{ $trxSearch }}"
                               placeholder="Cari ref, keterangan, atau SN..."
                               class="flex-1 px-3 py-1.5 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                        <button type="submit" class="px-3 py-1.5 bg-blue-600 text-white text-xs rounded-lg hover:bg-blue-700">Cari</button>
                        @if($trxSearch)
                        <a href="{{ request()->fullUrlWithoutQuery(['trx_search','page']) }}"
                           class="px-3 py-1.5 border border-gray-200 text-xs rounded-lg hover:bg-gray-50 text-gray-600">Reset</a>
                        @endif
                    </form>
                </div>
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 text-gray-500 text-xs uppercase tracking-wide">
                        <tr>
                            <th class="px-4 py-3 text-left">Ref</th>
                            <th class="px-4 py-3 text-center">Tipe</th>
                            <th class="px-4 py-3 text-center">Qty</th>
                            <th class="px-4 py-3 text-center">Sebelum</th>
                            <th class="px-4 py-3 text-center">Sesudah</th>
                            <th class="px-4 py-3 text-left">Keterangan</th>
                            <th class="px-4 py-3 text-left">Waktu</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-50">
                        @forelse($transactions as $trx)
                        <tr class="hover:bg-gray-50">
                            <td class="px-4 py-3 font-mono text-xs text-gray-600">{{ $trx->reference_number }}</td>
                            <td class="px-4 py-3 text-center">
                                @if($trx->type === 'in')
                                <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-green-100 text-green-700">
                                    <i class="fas fa-arrow-down mr-1"></i> Masuk
                                </span>
                                @elseif($trx->type === 'out')
                                <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-red-100 text-red-700">
                                    <i class="fas fa-arrow-up mr-1"></i> Keluar
                                </span>
                                @else
                                <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-yellow-100 text-yellow-700">
                                    <i class="fas fa-sync mr-1"></i> Sesuaian
                                </span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-center font-semibold text-gray-700">{{ $trx->quantity }}</td>
                            <td class="px-4 py-3 text-center text-gray-500">{{ $trx->stock_before }}</td>
                            <td class="px-4 py-3 text-center text-gray-700">{{ $trx->stock_after }}</td>
                            <td class="px-4 py-3 text-gray-600 text-xs">{{ $trx->reason ?? $trx->notes ?? '-' }}</td>
                            <td class="px-4 py-3 text-gray-500 text-xs">{{ $trx->created_at->format('d/m/Y H:i') }}</td>
                        </tr>
                        @empty
                        <tr><td colspan="7" class="px-4 py-8 text-center text-gray-400">Belum ada transaksi.</td></tr>
                        @endforelse
                    </tbody>
                </table>
                @if($transactions->hasPages())
                <div class="px-4 py-3 border-t border-gray-100">{{ $transactions->links() }}</div>
                @endif
            </div>
        </div>
    </div>
</div>

{{-- Modal Sesuaikan Stok (disembunyikan untuk kategori ONT) --}}
@if(strtoupper($item->category?->name ?? '') !== 'ONT')
<div id="modal-adjust" class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center">
    <div class="bg-white rounded-2xl shadow-xl p-6 w-full max-w-md mx-4">
        <h3 class="font-semibold text-gray-800 mb-4">Penyesuaian Stok — {{ $item->name }}</h3>
        <form method="POST" action="{{ route('inventory.adjust-stock', $item) }}" class="space-y-4">
            @csrf
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Tipe <span class="text-red-500">*</span></label>
                <select name="type" required class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                    <option value="in">Masuk (tambah stok)</option>
                    <option value="out">Keluar (kurangi stok)</option>
                    <option value="adjustment">Sesuaian (set ke nilai tertentu)</option>
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Jumlah <span class="text-red-500">*</span></label>
                <input type="number" name="quantity" min="1" required
                       class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Harga Satuan (Rp)</label>
                <input type="number" name="unit_price" min="0" step="100"
                       class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Keterangan</label>
                <input type="text" name="reason"
                       class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="document.getElementById('modal-adjust').classList.add('hidden')"
                        class="px-4 py-2 border border-gray-200 rounded-xl text-sm hover:bg-gray-50">Batal</button>
                <button type="submit" class="px-4 py-2 bg-green-600 text-white rounded-xl text-sm hover:bg-green-700">Simpan</button>
            </div>
        </form>
    </div>
</div>
@endif
@endsection
@push('scripts')
<script>
function snTable() {
    return {
        selected: [],
        editModal: false,
        editOldSn: '',
        editNewSn: '',
        editTrxId: null,

        allSelected() {
            const boxes = document.querySelectorAll('input[type=checkbox][value]');
            if (!boxes.length) return false;
            return [...boxes].every(b => this.selected.includes(b.value));
        },

        toggleAll(event) {
            const boxes = document.querySelectorAll('input[type=checkbox][value]');
            if (event.target.checked) {
                const newKeys = [...boxes].map(b => b.value).filter(k => !this.selected.includes(k));
                this.selected = [...this.selected, ...newKeys];
            } else {
                const keys = [...boxes].map(b => b.value);
                this.selected = this.selected.filter(s => !keys.includes(s));
            }
        },

        toggleOne(event) {
            const key = event.target.value;
            if (event.target.checked) {
                if (!this.selected.includes(key)) this.selected = [...this.selected, key];
            } else {
                this.selected = this.selected.filter(s => s !== key);
            }
        },

        submitBulkDelete() {
            if (!this.selected.length) return;
            const sel = [...this.selected];
            confirmDialog('Hapus ' + sel.length + ' SN yang dipilih? Tindakan ini tidak dapat dibatalkan.', function() {
                const container = document.getElementById('bulk-keys-container');
                container.innerHTML = '';
                sel.forEach(key => {
                    const input = document.createElement('input');
                    input.type = 'hidden';
                    input.name = 'keys[]';
                    input.value = key;
                    container.appendChild(input);
                });
                document.getElementById('form-sn-bulk').submit();
            });
        },

        openEdit(key, sn, trxId) {
            this.editOldSn = sn;
            this.editNewSn = sn;
            this.editTrxId = trxId;
            this.editModal = true;
        },

        submitDelete(key, trxId, sn) {
            confirmDialog('Hapus SN "' + sn + '"? Tindakan ini tidak dapat dibatalkan.', function() {
                document.getElementById('del-trx-id').value = trxId;
                document.getElementById('del-sn').value     = sn;
                document.getElementById('form-sn-delete').submit();
            });
        },
    };
}
</script>
@endpush
