{{-- Combobox Paket Internet: bisa dicari + otomatis terfilter sesuai Regional terpilih.
     Butuh variable: $packages (koleksi paket dgn regional_id) & $selected (package_id terpilih). --}}
<input type="hidden" name="package_id" id="pkgbox_value" value="{{ $selected }}">
<div class="relative" id="pkgbox_wrap">
    <button type="button" onclick="pkgboxToggle()" id="pkgbox_trigger"
            class="w-full flex items-center justify-between px-4 py-2.5 border border-gray-300 rounded-xl text-sm bg-white hover:border-blue-400 focus:outline-none focus:ring-2 focus:ring-blue-500 transition-colors @error('package_id') border-red-400 @enderror">
        <span id="pkgbox_label" class="text-gray-500 truncate">— Pilih Paket —</span>
        <i class="fas fa-chevron-down text-gray-400 text-xs flex-shrink-0 ml-2 transition-transform duration-200" id="pkgbox_chevron"></i>
    </button>
    <div id="pkgbox_dropdown" class="hidden absolute z-20 top-full left-0 right-0 mt-1 bg-white border border-gray-200 rounded-xl shadow-lg overflow-hidden">
        <div class="p-2 border-b border-gray-100">
            <div class="relative">
                <i class="fas fa-search text-gray-300 text-xs absolute left-3 top-1/2 -translate-y-1/2"></i>
                <input type="text" id="pkgbox_search" oninput="pkgboxRender()" placeholder="Cari nama / nominal…"
                       class="w-full pl-8 pr-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>
        </div>
        <div id="pkgbox_list" class="max-h-56 overflow-y-auto divide-y divide-gray-50"></div>
    </div>
</div>
