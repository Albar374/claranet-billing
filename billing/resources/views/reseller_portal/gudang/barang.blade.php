@extends('layouts.reseller-portal')
@section('title', 'Daftar Barang')
@section('header', 'Gudang — Daftar Barang')

@section('content')
<div class="space-y-5">

    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Daftar Barang</h1>
            <p class="text-gray-500 text-sm mt-1">Inventaris barang gudang reseller.</p>
        </div>
        <button type="button" onclick="document.getElementById('modal-add-item').classList.remove('hidden')"
                class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700">
            <i class="fas fa-plus"></i> Tambah Barang
        </button>
    </div>

    @if(session('success'))<div class="bg-green-50 border border-green-200 text-green-700 px-4 py-2.5 rounded-xl text-sm">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="bg-red-50 border border-red-200 text-red-700 px-4 py-2.5 rounded-xl text-sm">{{ session('error') }}</div>@endif

    {{-- Filter --}}
    <form method="GET" action="{{ route('reseller.gudang.barang') }}"
          class="bg-white rounded-xl border border-gray-200 p-3 flex flex-wrap gap-2 items-center">
        <input type="text" name="q" value="{{ request('q') }}" placeholder="Cari nama / kode barang…"
               class="flex-1 min-w-48 px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
        <select name="category_id" class="px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            <option value="">— Semua Kategori —</option>
            @foreach($categories as $cat)
            <option value="{{ $cat->id }}" @selected(request('category_id') == $cat->id)>{{ $cat->name }}</option>
            @endforeach
        </select>
        @if(request('stock') === 'low')
        <input type="hidden" name="stock" value="low">
        <a href="{{ request()->fullUrlWithoutQuery(['stock', 'page']) }}" title="Hapus filter stok menipis"
           class="inline-flex items-center gap-1.5 px-3 py-2 bg-orange-50 border border-orange-200 text-orange-700 text-sm font-medium rounded-lg hover:bg-orange-100">
            Stok Menipis <i class="fas fa-times text-xs"></i>
        </a>
        @endif
        <button class="px-4 py-2 bg-blue-600 text-white text-sm rounded-lg hover:bg-blue-700"><i class="fas fa-filter mr-1"></i>Filter</button>
        @if(request()->hasAny(['q','category_id','stock']))
        <a href="{{ route('reseller.gudang.barang') }}" class="px-3 py-2 text-gray-500 text-sm hover:text-gray-700"><i class="fas fa-times mr-1"></i>Reset</a>
        @endif
    </form>

    {{-- Table --}}
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
        @if($items->isEmpty())
        <div class="py-16 text-center text-gray-400">
            <i class="fas fa-box-open text-4xl mb-3 block opacity-30"></i>
            <p class="text-sm">{{ request('q') ? 'Tidak ada barang yang cocok.' : 'Belum ada barang. Tambahkan barang pertama Anda.' }}</p>
        </div>
        @else
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-gray-500 text-xs uppercase tracking-wide border-b border-gray-100">
                    <tr>
                        <th class="px-4 py-3 text-left">Kode</th>
                        <th class="px-4 py-3 text-left">Nama</th>
                        <th class="px-4 py-3 text-left">Kategori</th>
                        <th class="px-4 py-3 text-center w-24">Stok</th>
                        <th class="px-4 py-3 text-center w-20">Min</th>
                        <th class="px-4 py-3 text-center w-24">Status</th>
                        <th class="px-4 py-3 text-center w-32">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                    @foreach($items as $item)
                    @php $lowStock = $item->stock_current <= $item->stock_minimum; @endphp
                    <tr class="hover:bg-gray-50 {{ $lowStock ? 'bg-orange-50/40' : '' }}">
                        <td class="px-4 py-3 font-mono text-xs text-blue-700">{{ $item->code }}</td>
                        <td class="px-4 py-3">
                            <a href="{{ route('reseller.gudang.barang.detail', $item) }}" class="font-medium text-gray-800 hover:text-blue-600">{{ $item->name }}</a>
                            @if($item->location)<p class="text-[11px] text-gray-400">{{ $item->location }}</p>@endif
                        </td>
                        <td class="px-4 py-3 text-gray-500">
                            @if($item->category)
                            <span class="inline-flex items-center gap-1">
                                @if($item->category->color)<span class="w-2 h-2 rounded-full shrink-0" style="background:{{ $item->category->color }}"></span>@endif
                                {{ $item->category->name }}
                            </span>
                            @else—@endif
                        </td>
                        <td class="px-4 py-3 text-center">
                            <span class="font-bold {{ $lowStock ? 'text-orange-600' : 'text-gray-800' }}">{{ $item->stock_current }}</span>
                            <span class="text-gray-400 text-xs"> {{ $item->unit }}</span>
                            @if($lowStock)<span class="block text-[10px] text-orange-500">⚠ Menipis</span>@endif
                        </td>
                        <td class="px-4 py-3 text-center text-gray-500">{{ $item->stock_minimum }}</td>
                        <td class="px-4 py-3 text-center">
                            @if($item->is_active)
                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-green-100 text-green-700 text-xs"><span class="w-1.5 h-1.5 rounded-full bg-green-500"></span> Aktif</span>
                            @else
                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-gray-100 text-gray-500 text-xs"><span class="w-1.5 h-1.5 rounded-full bg-gray-400"></span> Nonaktif</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-center">
                            <div class="flex justify-center gap-1">
                                <a href="{{ route('reseller.gudang.barang.detail', $item) }}"
                                   class="px-2.5 py-1 bg-blue-50 text-blue-600 rounded-lg text-xs hover:bg-blue-100" title="Detail">
                                    <i class="fas fa-eye"></i>
                                </a>
                                <button type="button"
                                        data-item="{{ htmlspecialchars(json_encode(['id'=>$item->id,'name'=>$item->name,'description'=>$item->description,'unit'=>$item->unit,'cost_price'=>$item->cost_price,'sell_price'=>$item->sell_price,'stock_minimum'=>$item->stock_minimum,'location'=>$item->location,'is_active'=>$item->is_active,'inventory_category_id'=>$item->inventory_category_id]), ENT_QUOTES) }}"
                                        onclick="openEditItem(JSON.parse(this.dataset.item))"
                                        class="px-2.5 py-1 bg-amber-50 text-amber-600 rounded-lg text-xs hover:bg-amber-100" title="Edit">
                                    <i class="fas fa-edit"></i>
                                </button>
                                <button type="button"
                                        data-item-id="{{ $item->id }}" data-item-name="{{ $item->name }}"
                                        onclick="openAdjust(this.dataset.itemId, this.dataset.itemName)"
                                        class="px-2.5 py-1 bg-purple-50 text-purple-600 rounded-lg text-xs hover:bg-purple-100" title="Sesuaikan Stok">
                                    <i class="fas fa-sliders"></i>
                                </button>
                            </div>
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @if($items->hasPages())
        <div class="px-4 py-3 border-t border-gray-100">{{ $items->links() }}</div>
        @endif
        @endif
    </div>

</div>

{{-- Modal Tambah Barang --}}
<div id="modal-add-item" class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-xl w-full max-w-lg max-h-[90vh] overflow-y-auto">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100">
            <h3 class="font-semibold text-gray-800"><i class="fas fa-plus-circle text-blue-500 mr-2"></i>Tambah Barang</h3>
            <button type="button" onclick="document.getElementById('modal-add-item').classList.add('hidden')" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
        </div>
        <form method="POST" action="{{ route('reseller.gudang.barang.store') }}" class="px-6 py-4 space-y-3">
            @csrf
            <div class="grid grid-cols-2 gap-3">
                <div class="col-span-2">
                    <label class="block text-sm font-medium text-gray-700 mb-1">Nama <span class="text-red-500">*</span></label>
                    <input type="text" name="name" required class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div class="col-span-2">
                    <label class="block text-sm font-medium text-gray-700 mb-1">Kategori</label>
                    <select name="inventory_category_id" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                        <option value="">— Tanpa Kategori —</option>
                        @foreach($categories as $cat)<option value="{{ $cat->id }}">{{ $cat->name }}</option>@endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Satuan</label>
                    <input type="text" name="unit" value="pcs" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Lokasi</label>
                    <input type="text" name="location" placeholder="Rak / Laci / Gudang A" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Stok Awal <span class="text-red-500">*</span></label>
                    <input type="number" name="stock_current" value="0" min="0" required class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Stok Minimum <span class="text-red-500">*</span></label>
                    <input type="number" name="stock_minimum" value="0" min="0" required class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Harga Beli</label>
                    <input type="number" name="cost_price" min="0" step="100" placeholder="0" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Harga Jual</label>
                    <input type="number" name="sell_price" min="0" step="100" placeholder="0" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div class="col-span-2">
                    <label class="block text-sm font-medium text-gray-700 mb-1">Deskripsi</label>
                    <textarea name="description" rows="2" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 resize-none"></textarea>
                </div>
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="document.getElementById('modal-add-item').classList.add('hidden')" class="px-4 py-2 border border-gray-200 rounded-xl text-sm hover:bg-gray-50">Batal</button>
                <button type="submit" class="px-4 py-2 bg-blue-600 text-white rounded-xl text-sm hover:bg-blue-700"><i class="fas fa-save mr-1"></i> Simpan</button>
            </div>
        </form>
    </div>
</div>

{{-- Modal Edit Barang --}}
<div id="modal-edit-item" class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-xl w-full max-w-lg max-h-[90vh] overflow-y-auto">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100">
            <h3 class="font-semibold text-gray-800"><i class="fas fa-edit text-amber-500 mr-2"></i>Edit Barang</h3>
            <button type="button" onclick="document.getElementById('modal-edit-item').classList.add('hidden')" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
        </div>
        <form id="form-edit-item" method="POST" class="px-6 py-4 space-y-3">
            @csrf @method('PUT')
            <div class="grid grid-cols-2 gap-3">
                <div class="col-span-2">
                    <label class="block text-sm font-medium text-gray-700 mb-1">Nama <span class="text-red-500">*</span></label>
                    <input type="text" name="name" id="ei-name" required class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div class="col-span-2">
                    <label class="block text-sm font-medium text-gray-700 mb-1">Kategori</label>
                    <select name="inventory_category_id" id="ei-cat" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                        <option value="">— Tanpa Kategori —</option>
                        @foreach($categories as $cat)<option value="{{ $cat->id }}">{{ $cat->name }}</option>@endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Satuan</label>
                    <input type="text" name="unit" id="ei-unit" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Lokasi</label>
                    <input type="text" name="location" id="ei-loc" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Stok Minimum</label>
                    <input type="number" name="stock_minimum" id="ei-min" min="0" required class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Harga Beli</label>
                    <input type="number" name="cost_price" id="ei-cost" min="0" step="100" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Harga Jual</label>
                    <input type="number" name="sell_price" id="ei-sell" min="0" step="100" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div class="col-span-2">
                    <label class="block text-sm font-medium text-gray-700 mb-1">Deskripsi</label>
                    <textarea name="description" id="ei-desc" rows="2" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 resize-none"></textarea>
                </div>
                <div class="col-span-2 flex items-center gap-2">
                    <input type="checkbox" name="is_active" id="ei-active" value="1" class="rounded border-gray-300 text-blue-600">
                    <label for="ei-active" class="text-sm text-gray-700">Aktif</label>
                </div>
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="document.getElementById('modal-edit-item').classList.add('hidden')" class="px-4 py-2 border border-gray-200 rounded-xl text-sm hover:bg-gray-50">Batal</button>
                <button type="submit" class="px-4 py-2 bg-amber-600 text-white rounded-xl text-sm hover:bg-amber-700"><i class="fas fa-save mr-1"></i> Simpan</button>
            </div>
        </form>
    </div>
</div>

{{-- Modal Sesuaikan Stok --}}
<div id="modal-adjust" class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-xl w-full max-w-sm p-6">
        <div class="flex items-center justify-between mb-4">
            <h3 class="font-semibold text-gray-800"><i class="fas fa-sliders text-purple-500 mr-2"></i>Sesuaikan Stok</h3>
            <button type="button" onclick="document.getElementById('modal-adjust').classList.add('hidden')" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
        </div>
        <p class="text-sm text-gray-600 mb-4" id="adj-item-name"></p>
        <form id="form-adjust" method="POST" class="space-y-3">
            @csrf
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Tipe</label>
                <select name="type" required class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                    <option value="in">Masuk (stok tambah)</option>
                    <option value="out">Keluar (stok kurang)</option>
                    <option value="adjustment">Penyesuaian (set stok ke jumlah ini)</option>
                    <option value="damaged">Rusak/Hilang</option>
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Jumlah <span class="text-red-500">*</span></label>
                <input type="number" name="quantity" min="1" required class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Keterangan <span class="text-red-500">*</span></label>
                <input type="text" name="reason" required maxlength="255" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Serial Number (opsional)</label>
                <input type="text" name="sn" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="document.getElementById('modal-adjust').classList.add('hidden')" class="px-4 py-2 border border-gray-200 rounded-xl text-sm hover:bg-gray-50">Batal</button>
                <button type="submit" class="px-4 py-2 bg-purple-600 text-white rounded-xl text-sm hover:bg-purple-700"><i class="fas fa-check mr-1"></i> Simpan</button>
            </div>
        </form>
    </div>
</div>

@push('scripts')
<script>
function openEditItem(item) {
    document.getElementById('ei-name').value  = item.name;
    document.getElementById('ei-cat').value   = item.inventory_category_id ?? '';
    document.getElementById('ei-unit').value  = item.unit ?? '';
    document.getElementById('ei-loc').value   = item.location ?? '';
    document.getElementById('ei-min').value   = item.stock_minimum ?? 0;
    document.getElementById('ei-cost').value  = item.cost_price ?? '';
    document.getElementById('ei-sell').value  = item.sell_price ?? '';
    document.getElementById('ei-desc').value  = item.description ?? '';
    document.getElementById('ei-active').checked = item.is_active;
    document.getElementById('form-edit-item').action = '/reseller/gudang/barang/' + item.id;
    document.getElementById('modal-edit-item').classList.remove('hidden');
}
function openAdjust(id, name) {
    document.getElementById('adj-item-name').textContent = 'Barang: ' + name;
    document.getElementById('form-adjust').action = '/reseller/gudang/barang/' + id + '/adjust';
    document.getElementById('modal-adjust').classList.remove('hidden');
}
</script>
@endpush
@endsection
