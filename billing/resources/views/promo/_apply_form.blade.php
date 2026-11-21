{{--
  Form "Terapkan Kode Promo" (admin). Bisa di-include di halaman lain, mis. detail invoice:
  @include('promo._apply_form', ['presetTarget' => 'invoice', 'presetRef' => $invoice->invoice_number])
--}}
@php $presetTarget = $presetTarget ?? 'invoice'; $presetRef = $presetRef ?? ''; @endphp
<form method="POST" action="{{ route('promo.apply.store') }}" x-data="{ target: '{{ old('target', $presetTarget) === 'customer' ? 'customer' : 'invoice' }}' }"
      class="bg-white rounded-xl shadow-sm border border-gray-100 p-4 space-y-3">
    @csrf
    <div class="flex items-center gap-2">
        <i class="fas fa-tags text-blue-600"></i>
        <h3 class="font-semibold text-gray-800 text-sm">Terapkan Kode Promo</h3>
    </div>
    <div class="grid grid-cols-1 sm:grid-cols-4 gap-3">
        <div>
            <label class="block text-xs font-semibold text-gray-600 mb-1">Kode Promo</label>
            <input type="text" name="code" value="{{ old('code') }}" required maxlength="40" placeholder="HEMAT50"
                   class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm uppercase">
        </div>
        <div>
            <label class="block text-xs font-semibold text-gray-600 mb-1">Terapkan ke</label>
            <select name="target" x-model="target" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm">
                <option value="invoice">Satu invoice (potong tagihan)</option>
                <option value="customer">Pelanggan (N bulan ke depan)</option>
            </select>
        </div>
        <div>
            <label class="block text-xs font-semibold text-gray-600 mb-1" x-text="target === 'invoice' ? 'No. Invoice' : 'ID Pelanggan'">No. Invoice</label>
            <input type="text" name="ref" value="{{ old('ref', $presetRef) }}" required maxlength="60"
                   :placeholder="target === 'invoice' ? 'INV-...' : 'ID pelanggan'"
                   class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm">
        </div>
        <div class="flex items-end">
            <button type="submit" class="w-full px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold rounded-lg">
                <i class="fas fa-check mr-1"></i> Terapkan
            </button>
        </div>
    </div>
    <label x-show="target === 'customer'" class="inline-flex items-center gap-2 text-xs text-gray-600">
        <input type="checkbox" name="force" value="1" class="rounded border-gray-300"> Timpa diskon pelanggan yang sedang aktif
    </label>
    <p class="text-xs text-gray-400">
        Invoice: potongan langsung masuk kolom Diskon invoice. Pelanggan: diskon dipasang di profil diskon pelanggan dan otomatis terpakai di invoice bulan-bulan berikutnya.
    </p>
</form>
