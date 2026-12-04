{{-- Daftar perangkat tugas tarik + form catat hasil.
     $items (DeviceRetrievalItem[]), $canFill (bool), $itemRoute (nama route catat hasil),
     $inventoryItems (opsional: barang inventaris untuk perangkat teks bebas — hanya admin), $showValue (bool, default true). --}}
@php
    $ckInp = 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500';
    $inventoryItems = $inventoryItems ?? collect();
    $showValue = $showValue ?? true;
    $outcomes = \App\Support\Features\DeviceRetrieval\DeviceRetrieval::OUTCOMES;
    $recorded = $items->whereNotNull('outcome')->count();
@endphp
<div class="bg-white rounded-xl shadow-sm border border-gray-100">
    <div class="px-5 py-3 border-b border-gray-100 flex items-center justify-between">
        <h2 class="font-semibold text-gray-800"><i class="fas fa-box-open text-blue-500 mr-1"></i> Perangkat</h2>
        <span class="text-xs text-gray-500">{{ $recorded }}/{{ $items->count() }} tercatat</span>
    </div>
    <div class="divide-y divide-gray-100">
        @forelse($items as $it)
        <div class="px-5 py-4" x-data="{ open: {{ $canFill && $it->isPending() ? 'true' : 'false' }} }">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0">
                    <p class="font-medium text-gray-800">{{ $it->name }}@if($it->qty > 1) <span class="text-gray-500">× {{ $it->qty }}</span>@endif</p>
                    <p class="text-xs text-gray-500">
                        @if($it->sn)SN {{ $it->sn }} · @endif{{ $it->sourceLabel() }}
                        @if($showValue && (float) $it->unit_value > 0) · {{ \App\Support\Features\DeviceRetrieval\DeviceRetrieval::rp($it->totalValue()) }}@endif
                    </p>
                </div>
                <div class="flex items-center gap-2">
                    <span class="px-2 py-0.5 rounded-full text-xs font-medium {{ $it->outcomeBadge() }}">{{ $it->outcomeLabel() }}</span>
                    @if($canFill && $it->isPending())
                    <button type="button" @click="open = !open" class="px-2 py-1 text-xs text-blue-600 hover:bg-blue-50 rounded"><i class="fas fa-pen"></i> <span x-text="open ? 'Tutup' : 'Catat'"></span></button>
                    @endif
                </div>
            </div>

            @unless($it->isPending())
            <div class="mt-2 flex flex-wrap items-start gap-4 text-sm text-gray-600">
                @if($it->notes)<p><span class="text-gray-400">Catatan:</span> {{ $it->notes }}</p>@endif
                @if($it->stock_note)<p><span class="text-gray-400">Stok:</span> {{ $it->stock_note }}</p>@endif
                @if($it->outcome === 'lost' && $it->charge_flag)
                <p><span class="text-gray-400">Tagih:</span> {{ $it->charged_at ? 'Sudah ditagih ' . $it->charged_at->format('d/m/Y') . ($it->charge_note ? ' — ' . $it->charge_note : '') : 'Perlu ditagih' }}</p>
                @endif
                <p class="text-xs text-gray-400">{{ $it->processor?->name ?? '-' }} · {{ $it->processed_at?->format('d/m/Y H:i') }}</p>
                @if($it->photoUrl())
                <a href="{{ $it->photoUrl() }}" target="_blank" rel="noopener"><img src="{{ $it->photoUrl() }}" alt="Foto {{ $it->name }}" class="h-20 w-20 object-cover rounded-lg border border-gray-200"></a>
                @endif
            </div>
            @endunless

            @if($canFill && $it->isPending())
            <form method="POST" action="{{ route($itemRoute, $it->id) }}" enctype="multipart/form-data" x-show="open" x-cloak class="mt-3 grid grid-cols-1 md:grid-cols-2 gap-3 p-3 bg-gray-50 rounded-xl">
                @csrf
                <div class="md:col-span-2 grid grid-cols-2 md:grid-cols-4 gap-2 text-sm">
                    @foreach($outcomes as $val => $label)
                    <label class="flex items-center gap-2 px-3 py-2 bg-white border border-gray-200 rounded-lg cursor-pointer">
                        <input type="radio" name="outcome" value="{{ $val }}" required> <span>{{ $label }}</span>
                    </label>
                    @endforeach
                </div>
                @if(!$it->inventory_transaction_id && $inventoryItems->isNotEmpty())
                <div class="md:col-span-2">
                    <label class="block text-xs text-gray-500 mb-1">Masukkan ke barang inventaris (opsional, untuk Kembali Baik / Rusak)</label>
                    <select name="inventory_item_id" class="{{ $ckInp }}">
                        <option value="">— Tidak dimasukkan ke inventaris —</option>
                        @foreach($inventoryItems as $inv)
                        <option value="{{ $inv->id }}">{{ $inv->name }} ({{ $inv->code }})</option>
                        @endforeach
                    </select>
                </div>
                @elseif($it->inventory_transaction_id)
                <p class="md:col-span-2 text-xs text-gray-500"><i class="fas fa-circle-info mr-1"></i> Kembali Baik → otomatis masuk stok gudang; Kembali Rusak → tercatat di Barang Rusak.</p>
                @endif
                <div>
                    <label class="block text-xs text-gray-500 mb-1">Foto <span class="text-gray-400">(opsional, maks 5 MB)</span></label>
                    <input type="file" name="photo" accept="image/*" capture="environment" class="block w-full text-sm text-gray-600">
                </div>
                <div>
                    <label class="block text-xs text-gray-500 mb-1">Catatan</label>
                    <input type="text" name="notes" maxlength="500" class="{{ $ckInp }}" placeholder="Kondisi perangkat, alasan, dll.">
                </div>
                <div class="md:col-span-2">
                    <button type="submit" onclick="return confirm('Simpan hasil perangkat ini? Hasil tidak bisa diubah setelah disimpan.')" class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700"><i class="fas fa-floppy-disk"></i> Simpan Hasil</button>
                </div>
            </form>
            @endif
        </div>
        @empty
        <p class="px-5 py-8 text-center text-sm text-gray-400">Belum ada daftar perangkat.</p>
        @endforelse
    </div>
</div>
