@extends('layouts.staff-portal', ['portal' => 'teknisi'])
@section('title', 'Stok Saya')
@section('header', 'Barang yang Saya Pegang')

@section('content')
<div x-data="submitItem()">
<div class="bg-white rounded-xl border border-gray-200 shadow-sm">
    <form method="GET" class="p-4 border-b border-gray-200 flex gap-2 flex-wrap">
        <input type="text" name="q" value="{{ request('q') }}" placeholder="Cari nama/kode barang…"
               class="border border-gray-300 rounded-lg px-3 py-1.5 text-sm flex-1 min-w-[200px]">
        <select name="category" class="border border-gray-300 rounded-lg px-3 py-1.5 text-sm">
            <option value="">— Semua Kategori —</option>
            @foreach ($categories as $c)
                <option value="{{ $c->id }}" @selected(request('category') == $c->id)>{{ $c->name }}</option>
            @endforeach
        </select>
        <button class="px-3 py-1.5 rounded-lg bg-gray-700 text-white text-sm hover:bg-gray-800"><i class="fas fa-filter"></i></button>
        @if (request()->hasAny(['q','category']))
            <a href="{{ route('teknisi.my-items') }}" class="px-3 py-1.5 rounded-lg border border-gray-300 text-sm hover:bg-gray-100">Reset</a>
        @endif
    </form>
    <div class="overflow-x-auto">
    <table class="w-full text-sm">
        <thead class="bg-gray-50 text-xs uppercase text-gray-500">
            <tr>
                <th class="text-left px-4 py-1 hidden md:table-cell">Kode</th>
                <th class="text-left px-4 py-1">Nama Barang</th>
                <th class="text-left px-4 py-1 hidden lg:table-cell">Kategori</th>
                <th class="text-left px-4 py-1 hidden lg:table-cell">Satuan</th>
                <th class="text-right px-4 py-1">Qty</th>
                <th class="text-right px-4 py-1 w-16">Aksi</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-100">
            @forelse ($holdings as $h)
                @php $isOnt = strtoupper($h->item->category?->name ?? '') === 'ONT'; @endphp
                <tr class="hover:bg-gray-50">
                    <td class="px-4 py-1.5 font-mono text-xs hidden md:table-cell">{{ $h->item->code }}</td>
                    <td class="px-4 py-1.5 align-top">
                        <div>
                            {{ $h->item->name }}
                            @if ($isOnt)
                                <span class="ml-1 px-1.5 py-0.5 text-[10px] font-semibold rounded bg-indigo-100 text-indigo-700">ONT</span>
                            @endif
                        </div>
                        {{-- Info sekunder ditumpuk saat layar kecil --}}
                        <div class="md:hidden mt-0.5 text-xs text-gray-500 flex flex-wrap gap-x-2">
                            <span class="font-mono">{{ $h->item->code }}</span>
                            <span>· {{ $h->item->category?->name ?? '-' }}</span>
                            <span>· {{ $h->item->unit }}</span>
                        </div>
                    </td>
                    <td class="px-4 py-1.5 text-xs text-gray-500 hidden lg:table-cell">{{ $h->item->category?->name ?? '-' }}</td>
                    <td class="px-4 py-1.5 text-xs hidden lg:table-cell">{{ $h->item->unit }}</td>
                    <td class="px-4 py-1.5 text-right font-semibold align-top md:align-middle">{{ $h->qty }}</td>
                    <td class="px-4 py-1.5 text-right align-top md:align-middle">
                        {{-- Aksi digabung ke menu 3-titik. State dinamai `menuOpen` agar
                             tidak bentrok dgn method `open()` modal Serahkan (scope induk). --}}
                        <div class="relative inline-block" x-data="{ menuOpen: false, top: 0, right: 0 }">
                            <button @click.stop="const r=$el.getBoundingClientRect();top=r.bottom+4;right=window.innerWidth-r.right;menuOpen=!menuOpen"
                                    class="p-1.5 rounded-lg text-gray-400 hover:text-gray-700 hover:bg-gray-100 transition-colors">
                                <i class="fas fa-ellipsis-v"></i>
                            </button>
                            <div x-show="menuOpen" @click.outside="menuOpen=false" x-transition x-cloak
                                 :style="`position:fixed;top:${top}px;right:${right}px;z-index:9999;width:200px`"
                                 class="bg-white border border-gray-200 rounded-xl shadow-lg overflow-hidden text-left">
                                <a href="{{ route('teknisi.my-items.detail', $h->item->id) }}"
                                   class="w-full flex items-center gap-2.5 px-4 py-2.5 text-sm text-gray-700 hover:bg-gray-50">
                                    <i class="fas fa-eye w-4 text-gray-500"></i> Detail
                                </a>
                                @if (empty($isMitra))
                                <div class="border-t border-gray-100"></div>
                                <button type="button"
                                        @click="menuOpen=false; open('{{ $h->item->id }}', '{{ $h->item->name }}', {{ $h->qty }}, {{ $isOnt ? 'true' : 'false' }})"
                                        class="w-full flex items-center gap-2.5 px-4 py-2.5 text-sm text-gray-700 hover:bg-blue-50">
                                    <i class="fas fa-truck-arrow-right w-4 text-blue-500"></i> Serahkan ke Gudang
                                </button>
                                @endif
                            </div>
                        </div>
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="text-center py-8 text-gray-400">Belum memegang barang apapun.</td></tr>
            @endforelse
        </tbody>
    </table>
    </div>
    <div class="px-4 py-3 border-t border-gray-100 flex flex-col md:flex-row items-start md:items-center justify-between gap-2">
        <div class="text-xs text-gray-500">
            Menampilkan <b>{{ $holdings->firstItem() ?? 0 }}</b>–<b>{{ $holdings->lastItem() ?? 0 }}</b> dari <b>{{ $holdings->total() }}</b>
            · Halaman {{ $holdings->currentPage() }} / {{ max(1, $holdings->lastPage()) }}
        </div>
        <div>{{ $holdings->onEachSide(1)->links() }}</div>
    </div>
</div>

{{-- Modal Serahkan ke Gudang --}}
<div x-show="modal" x-cloak
     class="fixed inset-0 z-50 flex items-center justify-center bg-black/40"
     @keydown.escape.window="close()">
    <div class="bg-white rounded-2xl shadow-xl w-full max-w-md mx-4" @click.stop>
        <form :action="`/teknisi/stok-saya/${itemId}/serahkan`" method="POST">
            @csrf
            <div class="px-6 py-4 border-b border-gray-100 flex items-center justify-between">
                <h3 class="font-semibold text-gray-800">Serahkan Barang ke Gudang</h3>
                <button type="button" @click="close()" class="text-gray-400 hover:text-gray-600">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <div class="p-6 space-y-3">
                <div class="p-3 rounded-lg bg-gray-50 text-sm">
                    <div class="text-gray-500 text-xs">Barang</div>
                    <div class="font-semibold" x-text="itemName">—</div>
                    <div class="text-xs text-gray-500 mt-1">Qty Anda: <b x-text="maxQty"></b></div>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Jenis Penyerahan <span class="text-red-500">*</span></label>
                    <select name="kind" x-model="kind" required
                            class="w-full px-4 py-2 border border-gray-300 rounded-lg text-sm bg-white">
                        <option value="return">🔄 Kembalikan ke Gudang — kondisi baik, jadi stok siap pakai</option>
                        <option value="check">🔍 Perlu Dicek — perlu uji ulang</option>
                        <option value="damaged">⚠️ Rusak — tidak bisa dipakai</option>
                    </select>
                </div>

                {{-- Non-ONT: input qty. `:disabled="isOnt"` agar field ini TIDAK ikut
                     terkirim saat mode ONT (mencegah dobel name="qty" dgn field SN). --}}
                <div x-show="!isOnt">
                    <label class="block text-sm font-medium text-gray-700 mb-1">Jumlah <span class="text-red-500">*</span></label>
                    <input type="number" name="qty" x-model="qty" :min="1" :max="maxQty" :required="!isOnt" :disabled="isOnt"
                           class="w-full px-4 py-2 border border-gray-300 rounded-lg text-sm">
                </div>

                {{-- ONT: pilih SN --}}
                <div x-show="isOnt" x-cloak>
                    <div class="flex items-center justify-between mb-1">
                        <label class="block text-sm font-medium text-gray-700">
                            Pilih SN <span class="text-red-500">*</span>
                            <span class="ml-1 text-xs text-blue-600 font-normal" x-text="selectedSns.length > 0 ? '(' + selectedSns.length + ' dipilih)' : ''"></span>
                        </label>
                    </div>
                    <div class="border border-gray-300 rounded-lg p-2 max-h-48 overflow-y-auto bg-gray-50">
                        <div x-show="loadingSns" class="text-xs text-gray-500 py-2 text-center">
                            <i class="fas fa-spinner fa-spin"></i> Memuat SN…
                        </div>
                        <div x-show="!loadingSns && availableSns.length === 0" class="text-xs text-gray-400 py-2 text-center">
                            Tidak ada SN yang Anda pegang.
                        </div>
                        <template x-for="sn in availableSns" :key="sn">
                            <label class="flex items-center gap-2 px-2 py-1.5 hover:bg-white rounded cursor-pointer text-sm">
                                <input type="checkbox" :value="sn" x-model="selectedSns" class="rounded border-gray-300">
                                <span class="font-mono text-xs" x-text="sn"></span>
                            </label>
                        </template>
                    </div>
                    {{-- BUG FIX: `x-show` di atas TIDAK melepas elemen dari DOM, jadi
                         hidden qty (=jumlah SN, default 1) tetap terkirim & MENIMPA qty
                         input non-ONT saat mode kabel → semua non-ONT jadi qty 1 ("harus
                         satu-satu"). `:disabled="!isOnt"` mematikan field ini di mode non-ONT. --}}
                    <input type="hidden" name="sn" :value="selectedSns.join(',')" :disabled="!isOnt">
                    <input type="hidden" name="qty" :value="selectedSns.length || 1" :disabled="!isOnt">
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Catatan</label>
                    <textarea name="notes" rows="2" class="w-full px-4 py-2 border border-gray-300 rounded-lg text-sm"
                              placeholder="mis. kondisi fisik, alasan pengembalian"></textarea>
                </div>
            </div>
            <div class="px-6 py-4 border-t border-gray-100 flex justify-end gap-2">
                <button type="button" @click="close()"
                        class="px-4 py-2 border border-gray-200 text-gray-600 text-sm rounded-lg hover:bg-gray-50">
                    Batal
                </button>
                <button type="submit" :disabled="isOnt && selectedSns.length === 0"
                        class="px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-lg hover:bg-blue-700 disabled:opacity-50">
                    <i class="fas fa-paper-plane mr-1"></i> Kirim ke Gudang
                </button>
            </div>
        </form>
    </div>
</div>
</div>

<script>
function submitItem() {
    return {
        modal: false,
        itemId: '',
        itemName: '',
        maxQty: 0,
        isOnt: false,
        kind: 'return',
        qty: 1,
        availableSns: [],
        selectedSns: [],
        loadingSns: false,
        async open(id, name, qty, isOnt) {
            this.itemId     = id;
            this.itemName   = name;
            this.maxQty     = qty;
            this.isOnt      = isOnt;
            this.kind       = 'return';
            this.qty        = 1;
            this.selectedSns = [];
            this.availableSns = [];
            this.modal      = true;
            if (isOnt) {
                this.loadingSns = true;
                try {
                    const res = await fetch(`/teknisi/stok-saya/${id}/held-sns`, {
                        headers: { 'Accept': 'application/json' }
                    });
                    this.availableSns = await res.json();
                } catch (e) {
                    this.availableSns = [];
                }
                this.loadingSns = false;
            }
        },
        close() { this.modal = false; },
    };
}
</script>
@endsection
