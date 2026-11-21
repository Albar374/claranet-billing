@php $ctx = ($edit ?? false) ? 'edit' : 'add'; @endphp
<div class="grid grid-cols-2 gap-4">
    <div class="col-span-2">
        <label class="block text-sm font-semibold text-gray-700 mb-1.5">Nama ODC <span class="text-red-500">*</span></label>
        <input type="text" name="name" value="{{ old('name') }}" required
               class="w-full px-3 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
               placeholder="ODC-GKM-01">
    </div>
    <div>
        <label class="block text-sm font-semibold text-gray-700 mb-1.5">OLT Induk</label>
        <select name="olt_device_id" class="w-full px-3 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
            <option value="">-- Tidak terhubung ke OLT --</option>
            @foreach($olts as $olt)
            <option value="{{ $olt->id }}" {{ old('olt_device_id') == $olt->id ? 'selected' : '' }}>{{ $olt->name }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-span-2">
        <label class="block text-sm font-semibold text-gray-700 mb-1.5">Alamat</label>
        <input type="text" name="address" value="{{ old('address') }}"
               class="w-full px-3 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
               placeholder="Jl. Contoh No. 1">
    </div>

    {{-- Map Picker --}}
    <div class="col-span-2">
        <label class="block text-sm font-semibold text-gray-700 mb-1.5">
            Lokasi <span class="text-xs font-normal text-gray-400">— klik peta atau tempel link Google Maps</span>
        </label>
        {{-- Ambil koordinat dari link Google Maps --}}
        <div class="flex gap-2 mb-2">
            <input type="text" id="odc-gmaps-{{ $ctx }}"
                   placeholder="Tempel link Google Maps… (https://maps.app.goo.gl/… atau /maps/…)"
                   onkeydown="if(event.key==='Enter'){event.preventDefault();parseOdcGmaps('{{ $ctx }}');}"
                   class="flex-1 px-3 py-2 border border-gray-300 rounded-lg text-xs focus:outline-none focus:ring-2 focus:ring-blue-500">
            <button type="button" onclick="parseOdcGmaps('{{ $ctx }}')"
                    class="px-3 py-2 bg-red-600 text-white text-xs rounded-lg hover:bg-red-700 whitespace-nowrap">
                <i class="fab fa-google mr-1"></i> Ambil Titik
            </button>
        </div>
        <p id="odc-gmaps-status-{{ $ctx }}" class="text-xs mb-2 hidden"></p>
        <div id="map-odc-{{ $ctx }}" class="w-full rounded-xl border border-gray-200 mb-2" style="height:220px;z-index:1"></div>
        <div class="grid grid-cols-2 gap-2">
            <div>
                <label class="block text-xs text-gray-500 mb-1">Latitude</label>
                <input type="text" name="latitude" id="odc-lat-{{ $ctx }}" value="{{ old('latitude') }}"
                       oninput="odcMapSync('{{ $ctx }}')"
                       class="w-full px-3 py-2 border border-gray-300 rounded-lg text-xs font-mono focus:outline-none focus:ring-2 focus:ring-blue-500"
                       placeholder="-6.123456">
            </div>
            <div>
                <label class="block text-xs text-gray-500 mb-1">Longitude</label>
                <input type="text" name="longitude" id="odc-lng-{{ $ctx }}" value="{{ old('longitude') }}"
                       oninput="odcMapSync('{{ $ctx }}')"
                       class="w-full px-3 py-2 border border-gray-300 rounded-lg text-xs font-mono focus:outline-none focus:ring-2 focus:ring-blue-500"
                       placeholder="106.123456">
            </div>
        </div>
    </div>

    <div>
        <label class="block text-sm font-semibold text-gray-700 mb-1.5">Kapasitas (port ODP)</label>
        <input type="number" name="capacity" value="{{ old('capacity', 8) }}" min="1"
               class="w-full px-3 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
    </div>
    <div>
        <label class="block text-sm font-semibold text-gray-700 mb-1.5">Catatan</label>
        <input type="text" name="notes" value="{{ old('notes') }}"
               class="w-full px-3 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
    </div>

    {{-- Foto --}}
    <div class="col-span-2">
        <label class="block text-sm font-semibold text-gray-700 mb-1.5">
            <i class="fas fa-camera text-gray-400 mr-1"></i> Foto ODC
            <span class="text-xs font-normal text-gray-400">— maks. 2 MB</span>
        </label>
        <div id="odc-photo-preview-{{ $ctx }}" class="hidden mb-2 relative w-full max-h-40 overflow-hidden rounded-xl border border-gray-200 bg-gray-50">
            <img id="odc-photo-img-{{ $ctx }}" src="" alt="Preview" class="w-full max-h-40 object-cover rounded-xl">
            <button type="button" onclick="clearOdcPhoto('{{ $ctx }}')"
                    class="absolute top-1.5 right-1.5 w-6 h-6 bg-black/50 hover:bg-black/70 text-white rounded-full flex items-center justify-center text-xs">
                <i class="fas fa-times"></i>
            </button>
        </div>
        <label class="flex items-center gap-2 cursor-pointer px-3 py-2.5 border border-dashed border-gray-300 rounded-xl hover:border-blue-400 hover:bg-blue-50 transition-colors">
            <i class="fas fa-image text-gray-400"></i>
            <span id="odc-photo-label-{{ $ctx }}" class="text-sm text-gray-500">Pilih foto...</span>
            <input type="file" name="photo" id="odc-photo-input-{{ $ctx }}" accept="image/*" class="hidden"
                   onchange="previewOdcPhoto('{{ $ctx }}', this)">
        </label>
        <input type="hidden" name="remove_photo" id="odc-remove-photo-{{ $ctx }}" value="0">
    </div>
</div>
