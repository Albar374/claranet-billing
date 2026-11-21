@extends('layouts.staff-portal', ['portal' => 'gudang'])
@section('title', 'Stok Teknisi')
@section('header', 'Stok di Teknisi')

@section('content')
@if (session('success'))
<div class="mb-3 px-3 py-2.5 bg-emerald-50 border border-emerald-200 text-emerald-700 text-sm rounded-xl">
    <i class="fas fa-check-circle mr-2"></i>{{ session('success') }}
</div>
@endif
@if (session('error'))
<div class="mb-3 px-3 py-2.5 bg-red-50 border border-red-200 text-red-700 text-sm rounded-xl">
    <i class="fas fa-exclamation-circle mr-2"></i>{{ session('error') }}
</div>
@endif

<div class="bg-white rounded-xl border border-gray-200 shadow-sm" x-data="handoverForm()">
    <div class="px-5 py-3 flex items-center justify-between flex-wrap gap-2">
        <div>
            <h2 class="font-semibold">Daftar Teknisi</h2>
            <p class="text-xs text-gray-500 mt-0.5">{{ $teknisis->total() }} teknisi terdaftar. Klik detail untuk melihat barang yang dipegang.</p>
        </div>
        <button type="button" @click="open = true"
                class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-blue-600 text-white text-xs font-medium rounded-lg hover:bg-blue-700 transition-colors">
            <i class="fas fa-plus"></i> Tambah Stok ke Teknisi
        </button>
    </div>

    <form method="GET" class="p-4 flex flex-wrap gap-2">
        <input type="text" name="q" value="{{ request('q') }}" placeholder="Cari nama / nomor telepon teknisi…"
               class="border border-gray-300 rounded-lg px-3 py-1.5 text-sm flex-1 min-w-[240px]">
        <button class="px-3 py-1.5 rounded-lg bg-gray-700 text-white text-sm hover:bg-gray-800">
            <i class="fas fa-filter"></i> Filter
        </button>
        @if (request('q'))
            <a href="{{ route('gudang.holdings') }}" class="px-3 py-1.5 rounded-lg border border-gray-300 text-sm hover:bg-gray-50">Reset</a>
        @endif
    </form>

    <div class="overflow-x-auto">
        <table class="w-full text-xs whitespace-nowrap">
            <thead class="bg-gray-50 text-[10px] uppercase text-gray-500">
                <tr>
                    <th class="text-left px-3 py-1 w-10">No</th>
                    <th class="text-left px-3 py-1">Nama Teknisi</th>
                    <th class="text-left px-3 py-1">Kontak</th>
                    <th class="text-right px-3 py-1">Jenis Barang</th>
                    <th class="text-right px-3 py-1">Total Qty</th>
                    <th class="text-right px-3 py-1 w-28">Aksi</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($teknisis as $i => $t)
                    <tr class="hover:bg-gray-50">
                        <td class="px-3 py-1 text-gray-400">{{ $teknisis->firstItem() + $i }}</td>
                        <td class="px-3 py-1">
                            <div class="flex items-center gap-2.5">
                                <div class="w-8 h-8 rounded-full bg-blue-100 text-blue-700 flex items-center justify-center font-semibold text-xs shrink-0">
                                    {{ strtoupper(substr($t->name, 0, 1)) }}
                                </div>
                                <div class="font-medium text-gray-800">{{ $t->name }}</div>
                            </div>
                        </td>
                        <td class="px-3 py-1 text-xs text-gray-600">
                            <div>{{ $t->phone ?: '-' }}</div>
                            <div class="text-gray-400">{{ $t->email }}</div>
                        </td>
                        <td class="px-3 py-1 text-right">
                            @if ($t->item_count > 0)
                                <span class="inline-flex items-center px-2 py-0.5 text-xs font-medium rounded-full bg-indigo-50 text-indigo-700">
                                    {{ $t->item_count }} jenis
                                </span>
                            @else
                                <span class="text-xs text-gray-400">—</span>
                            @endif
                        </td>
                        <td class="px-3 py-1 text-right font-semibold text-gray-800">{{ number_format($t->total_qty) }}</td>
                        <td class="px-3 py-1 text-right">
                            <a href="{{ route('gudang.holdings.teknisi', $t->id) }}"
                               class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-medium rounded-lg bg-blue-50 text-blue-700 border border-blue-200 hover:bg-blue-100">
                                <i class="fas fa-eye"></i> Detail
                            </a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center py-8 text-gray-400">Belum ada teknisi terdaftar.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="p-4 border-t border-gray-200">{{ $teknisis->links() }}</div>

    {{-- Modal: Tambah Stok ke Teknisi --}}
    <div x-show="open" x-cloak
         class="fixed inset-0 z-50 bg-black/60 flex items-center justify-center p-4"
         @click.self="open = false">
        <div class="bg-white rounded-2xl w-full max-w-md shadow-2xl overflow-hidden max-h-[90vh] flex flex-col" @click.stop>
            <div class="flex items-center justify-between px-5 py-3.5 border-b border-gray-100 shrink-0">
                <h3 class="font-semibold text-sm text-gray-800">
                    <i class="fas fa-truck-ramp-box mr-2 text-blue-600"></i>Tambah Stok ke Teknisi
                </h3>
                <button type="button" @click="open = false" class="text-gray-400 hover:text-gray-700">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <form method="POST" action="{{ route('gudang.holdings.handover') }}" class="px-5 py-4 space-y-3 overflow-y-auto">
                @csrf

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Teknisi Penerima <span class="text-red-500">*</span></label>
                    <select name="user_id" required class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                        <option value="">— Pilih teknisi —</option>
                        @foreach ($teknisiOptions as $t)
                        <option value="{{ $t->id }}">{{ $t->name }}</option>
                        @endforeach
                    </select>
                    @if ($teknisiOptions->isEmpty())
                    <p class="text-[11px] text-amber-600 mt-1"><i class="fas fa-circle-exclamation"></i> Belum ada user dengan role Teknisi.</p>
                    @endif
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Barang <span class="text-red-500">*</span></label>
                    <select name="inventory_item_id" x-model="itemId" @change="onItemChange($event.target)" required
                            class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                        <option value="">— Pilih barang gudang —</option>
                        @foreach ($stockItems as $it)
                        <option value="{{ $it->id }}"
                                data-category="{{ strtoupper($it->category?->name ?? '') }}"
                                data-stock="{{ $it->stock_current }}">
                            {{ $it->name }} ({{ $it->code }}) · stok {{ $it->stock_current }}{{ $it->location ? ' · ' . $it->location : '' }}
                        </option>
                        @endforeach
                    </select>
                    @if ($stockItems->isEmpty())
                    <p class="text-[11px] text-amber-600 mt-1"><i class="fas fa-circle-exclamation"></i> Tidak ada barang dengan stok tersedia.</p>
                    @endif
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Jumlah <span class="text-red-500">*</span></label>
                    <input type="number" name="qty" x-model="qty" :max="maxStock" :readonly="isOnt" min="1" required
                           class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                    <p x-show="isOnt" class="text-[11px] text-gray-400 mt-0.5" x-cloak>Qty dihitung otomatis dari SN yang dipilih.</p>
                    <p x-show="!isOnt && maxStock > 0" class="text-[11px] text-gray-400 mt-0.5" x-cloak>Stok tersedia: <span x-text="maxStock"></span></p>
                </div>

                <div x-show="isOnt" x-cloak>
                    <label class="block text-sm font-medium text-gray-700 mb-1">
                        SN ONT <span class="text-red-500">*</span>
                        <span x-text="selectedSns.length > 0 ? '(' + selectedSns.length + ' dipilih)' : ''" class="text-xs text-blue-600"></span>
                    </label>
                    <div class="border border-gray-300 rounded-lg p-2 max-h-40 overflow-y-auto bg-white">
                        <template x-for="item in availableSns" :key="item.sn">
                            <label class="flex items-center gap-2 px-1 py-0.5 text-xs cursor-pointer hover:bg-gray-50 rounded">
                                <input type="checkbox" :value="item.sn" x-model="selectedSns" @change="qty = selectedSns.length">
                                <span class="font-mono flex-1" x-text="item.sn"></span>
                                <span class="text-[10px] text-gray-400" x-text="item.gudang"></span>
                            </label>
                        </template>
                        <div x-show="!availableSns.length" class="text-[11px] text-gray-400 py-1 text-center">Tidak ada SN tersedia.</div>
                    </div>
                    <input type="hidden" name="sn" :value="selectedSns.join(',')">
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Catatan</label>
                    <textarea name="notes" rows="2" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm"
                              placeholder="Keterangan tambahan (opsional)"></textarea>
                </div>

                <div class="flex gap-2 pt-2">
                    <button type="button" @click="open = false"
                            class="flex-1 px-3 py-2 border border-gray-300 text-gray-700 text-sm rounded-lg hover:bg-gray-50">
                        Batal
                    </button>
                    <button type="submit" :disabled="!itemId"
                            class="flex-1 px-3 py-2 bg-blue-600 text-white text-sm font-medium rounded-lg hover:bg-blue-700 disabled:opacity-50 disabled:cursor-not-allowed">
                        <i class="fas fa-paper-plane mr-1"></i> Serahkan
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

@push('scripts')
<script>
function handoverForm() {
    return {
        open: false,
        itemId: '',
        isOnt: false,
        maxStock: 0,
        qty: 1,
        availableSns: [],
        selectedSns: [],
        async onItemChange(el) {
            const opt = el.options[el.selectedIndex];
            const cat = opt?.dataset?.category ?? '';
            this.isOnt = cat === 'ONT';
            this.maxStock = parseInt(opt?.dataset?.stock ?? '0') || 0;
            this.qty = 1;
            this.selectedSns = [];
            this.availableSns = [];
            if (this.isOnt && this.itemId) {
                try {
                    const res = await fetch(`/gudang/barang/${this.itemId}/available-sns`, { headers: { 'Accept': 'application/json' } });
                    this.availableSns = await res.json();
                } catch (e) { this.availableSns = []; }
            }
        },
    };
}
</script>
@endpush
@endsection
