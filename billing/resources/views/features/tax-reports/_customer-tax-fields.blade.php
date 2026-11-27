{{-- LAPORAN PAJAK: NPWP / NITKU pelanggan di form edit pelanggan. Butuh $customer.
     Input TANPA atribut name (tidak ikut submit form utama) — disimpan terpisah via fetch ke customers.tax-id.update. --}}
@php
    $__taxOk = false;
    try {
        $__taxOk = isset($customer) && $customer?->exists && empty($kemitraanMode)
            && \Illuminate\Support\Facades\Route::has('customers.tax-id.update')
            && \App\Support\Features\TaxReport::enabled()
            && \App\Support\Features\TaxReport::hasNpwpColumn($customer->getConnectionName());
    } catch (\Throwable $e) { $__taxOk = false; }
@endphp
@if($__taxOk)
<div class="md:col-span-2 rounded-xl border border-gray-200 p-4"
     x-data="{ npwp: @js((string) ($customer->npwp ?? '')), nitku: @js((string) ($customer->nitku ?? '')), busy: false, msg: '', ok: true,
               async save() {
                   this.busy = true; this.msg = '';
                   try {
                       const res = await fetch(@js(route('customers.tax-id.update', $customer)), {
                           method: 'POST',
                           headers: { 'Content-Type': 'application/json', 'Accept': 'application/json',
                                      'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content ?? '' },
                           body: JSON.stringify({ npwp: this.npwp, nitku: this.nitku }),
                       });
                       const j = await res.json().catch(() => ({}));
                       this.ok = res.ok && j.success !== false;
                       this.msg = j.message || (this.ok ? 'Tersimpan.' : 'Gagal menyimpan.');
                   } catch (e) { this.ok = false; this.msg = 'Gagal menyimpan.'; }
                   this.busy = false;
               } }">
    <p class="text-sm font-semibold text-gray-700 mb-2"><i class="fas fa-landmark text-gray-400 mr-1"></i> Identitas Pajak (e-Faktur)</p>
    <div class="grid grid-cols-1 md:grid-cols-3 gap-3 items-end">
        <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">NPWP (15/16 digit)</label>
            <input type="text" x-model="npwp" maxlength="30" placeholder="Kosong = bukan PKP"
                   class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
        </div>
        <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">NITKU (opsional)</label>
            <input type="text" x-model="nitku" maxlength="30"
                   class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
        </div>
        <div>
            <button type="button" @click="save()" :disabled="busy"
                    class="px-4 py-2.5 bg-gray-800 text-white text-sm font-medium rounded-xl hover:bg-gray-900 disabled:opacity-50">
                <i class="fas fa-save mr-1"></i> <span x-text="busy ? 'Menyimpan…' : 'Simpan NPWP'"></span>
            </button>
        </div>
    </div>
    <p class="text-[11px] mt-1" :class="ok ? 'text-green-600' : 'text-red-600'" x-show="msg" x-text="msg"></p>
    <p class="text-[11px] text-gray-400 mt-1"><i class="fas fa-info-circle"></i> Disimpan terpisah (tombol Simpan NPWP). Pelanggan ber-NPWP ikut diekspor di CSV e-Faktur (Laporan Pajak & Regulasi).</p>
</div>
@endif
