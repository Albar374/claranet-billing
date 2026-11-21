<div>
    <label class="block text-sm font-semibold text-gray-700 mb-1.5">Nama POP <span class="text-red-500">*</span></label>
    <input type="text" name="name" value="{{ old('name') }}" required
           class="w-full px-3 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
           placeholder="POP-Jakarta-1">
</div>
<div>
    <label class="block text-sm font-semibold text-gray-700 mb-1.5">Alamat</label>
    <input type="text" name="address" value="{{ old('address') }}"
           class="w-full px-3 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
           placeholder="Jl. Contoh No. 1">
</div>
<div class="grid grid-cols-2 gap-3">
    <div>
        <label class="block text-sm font-semibold text-gray-700 mb-1.5">Latitude</label>
        <input type="text" name="latitude" value="{{ old('latitude') }}"
               class="w-full px-3 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 font-mono"
               placeholder="-6.123456">
    </div>
    <div>
        <label class="block text-sm font-semibold text-gray-700 mb-1.5">Longitude</label>
        <input type="text" name="longitude" value="{{ old('longitude') }}"
               class="w-full px-3 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 font-mono"
               placeholder="106.123456">
    </div>
</div>
<div>
    <label class="block text-sm font-semibold text-gray-700 mb-1.5">Catatan</label>
    <input type="text" name="notes" value="{{ old('notes') }}"
           class="w-full px-3 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
</div>
<div class="flex items-center gap-2">
    <input type="checkbox" name="is_active" id="is_active_pop{{ $editMode ?? false ? '_edit' : '' }}" value="1"
           {{ old('is_active', true) ? 'checked' : '' }}
           class="w-4 h-4 text-blue-600 rounded">
    <label for="is_active_pop{{ $editMode ?? false ? '_edit' : '' }}" class="text-sm font-medium text-gray-700">Aktif</label>
</div>
