@php $fid = $formId ?? 'add'; @endphp

{{-- Data Pribadi --}}
<div>
    <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide mb-3">Data Pribadi</p>
    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        <div class="md:col-span-2">
            <label class="block text-sm font-medium text-gray-700 mb-1">Nama Lengkap <span class="text-red-500">*</span></label>
            <input type="text" name="name" required
                   value="{{ old('name', $prospect->name ?? '') }}"
                   class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                   placeholder="Nama lengkap calon pelanggan">
        </div>
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Email</label>
            <input type="email" name="email"
                   value="{{ old('email', $prospect->email ?? '') }}"
                   class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                   placeholder="email@example.com">
        </div>
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">No. WhatsApp</label>
            <input type="text" name="whatsapp"
                   value="{{ old('whatsapp', $prospect->whatsapp ?? '') }}"
                   class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                   placeholder="08xxxxxxxxxx">
        </div>
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">No. KTP</label>
            <input type="text" name="id_card"
                   value="{{ old('id_card', $prospect->id_card ?? '') }}"
                   class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                   placeholder="16 digit NIK">
        </div>
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Sales</label>
            <select name="sales_id"
                    class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                <option value="">— Pilih Sales —</option>
                @foreach($users as $user)
                <option value="{{ $user->id }}" {{ old('sales_id', $prospect->sales_id ?? '') == $user->id ? 'selected' : '' }}>
                    {{ $user->name }}
                </option>
                @endforeach
            </select>
        </div>
        <div class="md:col-span-2">
            <label class="block text-sm font-medium text-gray-700 mb-1">Foto KTP</label>
            {{-- Hidden file input --}}
            <input type="file" name="id_card_photo" accept="image/*"
                   id="ktp-input-{{ $fid }}"
                   class="hidden"
                   onchange="previewKtp('{{ $fid }}', this)">
            {{-- Upload area --}}
            <div id="ktp-area-{{ $fid }}"
                 onclick="document.getElementById('ktp-input-{{ $fid }}').click()"
                 class="relative cursor-pointer rounded-lg border-2 border-dashed border-gray-300 hover:border-blue-400 hover:bg-blue-50 transition-colors group flex items-center gap-3 px-3 py-2">
                {{-- Placeholder --}}
                <div id="ktp-placeholder-{{ $fid }}"
                     class="flex items-center gap-2 {{ !empty($prospect->id_card_photo_url) ? 'hidden' : '' }}">
                    <div class="w-7 h-7 rounded-full bg-gray-100 group-hover:bg-blue-100 flex items-center justify-center flex-shrink-0 transition-colors">
                        <i class="fas fa-camera text-gray-400 group-hover:text-blue-500 text-xs transition-colors"></i>
                    </div>
                    <div>
                        <p class="text-xs font-medium text-gray-600 group-hover:text-blue-600">Klik untuk upload foto KTP</p>
                        <p class="text-xs text-gray-400">JPG, PNG, WebP &bull; maks. 5MB</p>
                    </div>
                </div>
                {{-- Preview image --}}
                <div id="ktp-preview-wrap-{{ $fid }}"
                     class="{{ empty($prospect->id_card_photo_url) ? 'hidden' : '' }} relative flex items-center gap-3 w-full">
                    <img id="ktp-preview-{{ $fid }}"
                         src="{{ $prospect->id_card_photo_url ?? '' }}"
                         alt="Preview KTP"
                         class="h-14 w-auto object-contain rounded-md border border-gray-200 flex-shrink-0">
                    <div class="text-xs text-gray-500 group-hover:text-blue-600 transition-colors">
                        <i class="fas fa-camera mr-1"></i> Klik untuk ganti foto
                    </div>
                </div>
            </div>
            {{-- Link lihat foto saat ini (edit mode) --}}
            @if(!empty($prospect->id_card_photo_url))
            <div class="mt-1.5" id="ktp-preview-current-{{ $fid }}">
                <a href="{{ $prospect->id_card_photo_url }}" target="_blank"
                   class="inline-flex items-center gap-1 text-xs text-blue-500 hover:underline" onclick="event.stopPropagation()">
                    <i class="fas fa-arrow-up-right-from-square"></i> Buka di tab baru
                </a>
            </div>
            @else
            <div class="mt-1.5 hidden" id="ktp-preview-current-{{ $fid }}"></div>
            @endif
        </div>

        {{-- Foto Rumah --}}
        <div class="md:col-span-2">
            <label class="block text-sm font-medium text-gray-700 mb-1">Foto Rumah</label>
            <input type="file" name="house_photo" accept="image/*"
                   id="house-input-{{ $fid }}"
                   class="hidden"
                   onchange="previewHouse('{{ $fid }}', this)">
            <div id="house-area-{{ $fid }}"
                 onclick="document.getElementById('house-input-{{ $fid }}').click()"
                 class="relative cursor-pointer rounded-lg border-2 border-dashed border-gray-300 hover:border-blue-400 hover:bg-blue-50 transition-colors group flex items-center gap-3 px-3 py-2">
                {{-- Placeholder --}}
                <div id="house-placeholder-{{ $fid }}"
                     class="flex items-center gap-2 {{ !empty($prospect->house_photo_url) ? 'hidden' : '' }}">
                    <div class="w-7 h-7 rounded-full bg-gray-100 group-hover:bg-blue-100 flex items-center justify-center flex-shrink-0 transition-colors">
                        <i class="fas fa-house text-gray-400 group-hover:text-blue-500 text-xs transition-colors"></i>
                    </div>
                    <div>
                        <p class="text-xs font-medium text-gray-600 group-hover:text-blue-600">Klik untuk upload foto rumah</p>
                        <p class="text-xs text-gray-400">JPG, PNG, WebP &bull; maks. 5MB</p>
                    </div>
                </div>
                {{-- Preview --}}
                <div id="house-preview-wrap-{{ $fid }}"
                     class="{{ empty($prospect->house_photo_url) ? 'hidden' : '' }} flex items-center gap-3 w-full">
                    <img id="house-preview-{{ $fid }}"
                         src="{{ $prospect->house_photo_url ?? '' }}"
                         alt="Preview Rumah"
                         class="h-14 w-auto object-contain rounded-md border border-gray-200 flex-shrink-0">
                    <div class="text-xs text-gray-500 group-hover:text-blue-600 transition-colors">
                        <i class="fas fa-camera mr-1"></i> Klik untuk ganti foto
                    </div>
                </div>
            </div>
            @if(!empty($prospect->house_photo_url))
            <div class="mt-1.5" id="house-preview-current-{{ $fid }}">
                <a href="{{ $prospect->house_photo_url }}" target="_blank"
                   class="inline-flex items-center gap-1 text-xs text-blue-500 hover:underline" onclick="event.stopPropagation()">
                    <i class="fas fa-arrow-up-right-from-square"></i> Buka di tab baru
                </a>
            </div>
            @else
            <div class="mt-1.5 hidden" id="house-preview-current-{{ $fid }}"></div>
            @endif
        </div>
    </div>
</div>

{{-- Alamat --}}
<div>
    <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide mb-3">Alamat</p>
    <div class="space-y-3">
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Alamat Domisili <span class="text-red-500">*</span></label>
            <textarea name="address" rows="2" required
                      class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                      placeholder="Alamat lengkap tempat tinggal">{{ old('address', $prospect->address ?? '') }}</textarea>
        </div>
    </div>
</div>

{{-- Lokasi --}}
<div>
    <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide mb-3">Lokasi Instalasi</p>
    <input type="hidden" name="latitude"  id="{{ $fid }}-lat"  value="{{ old('latitude',  $prospect->latitude  ?? '') }}">
    <input type="hidden" name="longitude" id="{{ $fid }}-lng"  value="{{ old('longitude', $prospect->longitude ?? '') }}">
    <div class="rounded-lg border border-gray-200 overflow-hidden">
        <div id="map-{{ $fid }}" style="height:240px;"></div>
    </div>
    <div class="flex items-center justify-between mt-2">
        <span class="text-xs text-gray-500">
            Koordinat: <span id="{{ $fid }}-coords"
                class="font-mono {{ (old('latitude', $prospect->latitude ?? null)) ? 'text-blue-600' : 'text-gray-400' }}">
                {{ old('latitude', $prospect->latitude ?? null)
                    ? number_format(old('latitude', $prospect->latitude), 6) . ', ' . number_format(old('longitude', $prospect->longitude), 6)
                    : 'Klik peta untuk memilih lokasi' }}
            </span>
        </span>
        <button type="button" onclick="geoLocate('{{ $fid }}')"
                class="inline-flex items-center gap-1 text-xs text-blue-600 hover:text-blue-800">
            <i class="fas fa-crosshairs"></i> Lokasi Saya
        </button>
    </div>
</div>

{{-- Langganan --}}
<div>
    <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide mb-3">Data Langganan</p>
    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Paket Internet</label>
            <select name="package_id"
                    class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                <option value="">— Pilih Paket —</option>
                @foreach($packages as $pkg)
                <option value="{{ $pkg->id }}" {{ old('package_id', $prospect->package_id ?? '') == $pkg->id ? 'selected' : '' }}>
                    {{ $pkg->name }}
                </option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Zona</label>
            <select name="zone_id"
                    class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                <option value="">— Pilih Zona —</option>
                @foreach($zones as $zone)
                <option value="{{ $zone->id }}" {{ old('zone_id', $prospect->zone_id ?? '') == $zone->id ? 'selected' : '' }}>
                    {{ $zone->name }}
                </option>
                @endforeach
            </select>
        </div>
    </div>
</div>

{{-- Catatan --}}
<div>
    <label class="block text-sm font-medium text-gray-700 mb-1">Catatan</label>
    <textarea name="notes" rows="2"
              class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
              placeholder="Catatan tambahan (opsional)">{{ old('notes', $prospect->notes ?? '') }}</textarea>
</div>
