@extends('layouts.app')
@section('title', 'Penyerahan Barang ke Teknisi')
@section('breadcrumb')
<span class="text-gray-600">Penyerahan</span>
@endsection

@section('content')
<div class="space-y-6" x-data="handoverForm()">

    <div class="flex items-center justify-between flex-wrap gap-3">
        <h1 class="text-xl font-bold text-gray-800">Penyerahan Barang ke Teknisi</h1>
    </div>

    @if(session('success'))
    <div class="bg-green-50 border border-green-200 text-green-700 px-4 py-3 rounded-xl text-sm">{{ session('success') }}</div>
    @endif
    @if(session('error'))
    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-sm">{{ session('error') }}</div>
    @endif

    {{-- Form penyerahan --}}
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm">
        <div class="px-5 py-3.5 border-b border-gray-100">
            <h2 class="text-sm font-semibold text-gray-700"><i class="fas fa-truck-ramp-box mr-2 text-blue-500"></i>Serahkan Stok Gudang ke Teknisi</h2>
            <p class="text-xs text-gray-500 mt-0.5">Barang berkurang dari gudang dan masuk ke stok teknisi penerima.</p>
        </div>
        <form method="POST" action="{{ route('inventory.teknisi-handover.store') }}" class="px-5 py-4 space-y-3">
            @csrf
            <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Teknisi Penerima <span class="text-red-500">*</span></label>
                    <select name="user_id" required class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm bg-white">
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
                            class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm bg-white">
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
                    <p x-show="isOnt" x-cloak class="text-[11px] text-gray-400 mt-0.5">Qty dihitung otomatis dari SN yang dipilih.</p>
                    <p x-show="!isOnt && maxStock > 0" x-cloak class="text-[11px] text-gray-400 mt-0.5">Stok tersedia: <span x-text="maxStock"></span></p>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Catatan</label>
                    <input type="text" name="notes" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm" placeholder="Opsional">
                </div>
            </div>

            {{-- SN ONT --}}
            <div x-show="isOnt" x-cloak>
                <label class="block text-sm font-medium text-gray-700 mb-1">
                    SN ONT <span class="text-red-500">*</span>
                    <span x-text="selectedSns.length > 0 ? '(' + selectedSns.length + ' dipilih)' : ''" class="text-xs text-blue-600"></span>
                </label>
                <div class="border border-gray-300 rounded-lg p-2 max-h-40 overflow-y-auto bg-white">
                    <template x-for="sn in availableSns" :key="sn">
                        <label class="flex items-center gap-2 px-1 py-0.5 text-xs cursor-pointer hover:bg-gray-50 rounded">
                            <input type="checkbox" :value="sn" x-model="selectedSns" @change="qty = selectedSns.length">
                            <span class="font-mono" x-text="sn"></span>
                        </label>
                    </template>
                    <div x-show="!availableSns.length" class="text-[11px] text-gray-400 py-1 text-center">Tidak ada SN tersedia.</div>
                </div>
                <input type="hidden" name="sn" :value="selectedSns.join(',')">
            </div>

            <div class="text-right pt-1">
                <button type="submit" :disabled="!itemId"
                        class="px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-lg hover:bg-blue-700 disabled:opacity-50 disabled:cursor-not-allowed">
                    <i class="fas fa-paper-plane mr-1"></i> Serahkan
                </button>
            </div>
        </form>
    </div>

    {{-- Riwayat penyerahan --}}
    <div>
        <form method="GET" class="flex flex-wrap gap-3 mb-3">
            <input type="text" name="search" value="{{ request('search') }}" placeholder="Cari barang / teknisi / SN..."
                   class="px-3 py-2 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 w-64" data-no-search>
            <select name="per_page" onchange="this.form.submit()" class="px-3 py-2 border border-gray-300 rounded-xl text-sm" data-no-search>
                @foreach([10,25,50,100] as $pp)
                <option value="{{ $pp }}" @selected((int) request('per_page',15)===$pp)>{{ $pp }} / halaman</option>
                @endforeach
            </select>
            <button type="submit" class="px-4 py-2 bg-blue-600 text-white rounded-xl text-sm hover:bg-blue-700"><i class="fas fa-search mr-1"></i> Cari</button>
            @if(request('search') || request('per_page'))
            <a href="{{ route('inventory.teknisi-handover') }}" class="px-4 py-2 border border-gray-200 rounded-xl text-sm hover:bg-gray-50">Reset</a>
            @endif
        </form>

        <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
            <div class="px-4 py-2.5 border-b border-gray-100 text-xs font-semibold text-gray-500 uppercase">Riwayat Penyerahan</div>
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-gray-500 text-xs uppercase tracking-wide">
                    <tr>
                        <th class="px-4 py-3 text-left">Tanggal</th>
                        <th class="px-4 py-3 text-left">Barang</th>
                        <th class="px-4 py-3 text-left">Teknisi</th>
                        <th class="px-4 py-3 text-center">Qty</th>
                        <th class="px-4 py-3 text-left">SN</th>
                        <th class="px-4 py-3 text-left">Oleh</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                    @forelse($handovers as $h)
                    <tr class="hover:bg-gray-50 transition-colors">
                        <td class="px-4 py-3 text-xs text-gray-500">{{ $h->created_at->format('d M Y H:i') }}</td>
                        <td class="px-4 py-3">
                            <div class="font-medium text-gray-800">{{ $h->item?->name ?? '—' }}</div>
                            <div class="text-[11px] text-gray-400 font-mono">{{ $h->item?->code }}</div>
                        </td>
                        <td class="px-4 py-3 text-gray-700">{{ $teknisiNames[$h->related_id] ?? '—' }}</td>
                        <td class="px-4 py-3 text-center font-semibold text-gray-800">{{ $h->quantity }}</td>
                        <td class="px-4 py-3 font-mono text-[11px] text-gray-600 break-all max-w-[220px]">{{ $h->sn ?: '—' }}</td>
                        <td class="px-4 py-3 text-xs text-gray-500">{{ $h->creator?->name ?? '—' }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="6" class="px-4 py-12 text-center text-gray-400">
                        <i class="fas fa-truck-ramp-box text-3xl text-gray-200 mb-2 block"></i>Belum ada riwayat penyerahan.
                    </td></tr>
                    @endforelse
                </tbody>
            </table>
            @if($handovers->hasPages())
            <div class="px-4 py-3 border-t border-gray-100">{{ $handovers->links() }}</div>
            @endif
        </div>
    </div>
</div>

@push('scripts')
<script>
function handoverForm() {
    return {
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
                    const res = await fetch(`/inventory/${this.itemId}/available-sns`, { headers: { 'Accept': 'application/json' } });
                    this.availableSns = await res.json();
                } catch (e) { this.availableSns = []; }
            }
        },
    };
}
</script>
@endpush

{{-- Dropdown Teknisi & Barang jadi bisa dicari (enhancer jaga x-model/@change). --}}
@include('partials.searchable-select')
@endsection
