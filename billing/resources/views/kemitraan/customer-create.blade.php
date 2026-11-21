@extends('layouts.app')
@section('title', 'Tambah Pelanggan Reseller')
@section('breadcrumb')
<a href="{{ route('kemitraan.customers') }}" class="text-gray-400 hover:text-gray-600"><i class="fas fa-handshake mr-1"></i> Kemitraan / Pelanggan</a>
<span class="mx-2 text-gray-300">/</span>
<span class="text-gray-600">Tambah Pelanggan ke {{ $lockedReseller->name ?? '—' }}</span>
@endsection

@section('content')
<div class="max-w-4xl mx-auto" x-data="{ tab: 'admin' }">
    <div class="flex items-center justify-between mb-6">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Tambah Pelanggan untuk
                <span class="text-purple-600">{{ $lockedReseller->name ?? '—' }}</span>
            </h1>
            <p class="text-gray-500 text-sm mt-1">Pelanggan akan langsung terdaftar di bawah reseller ini.</p>
        </div>
        <a href="{{ route('customers.index') }}" class="inline-flex items-center gap-2 px-4 py-2 bg-white text-gray-700 text-sm font-medium rounded-xl border border-gray-200 hover:bg-gray-50">
            <i class="fas fa-arrow-left"></i> Kembali
        </a>
    </div>

    <!-- Tab Navigation -->
    <div class="flex gap-1 mb-6 bg-gray-100 p-1 rounded-xl w-fit">
        <button type="button" @click="tab='admin'"
                :class="tab==='admin' ? 'bg-white text-blue-600 shadow-sm font-semibold' : 'text-gray-500 hover:text-gray-700'"
                class="px-5 py-2 rounded-lg text-sm transition-all flex items-center gap-2">
            <i class="fas fa-user-circle"></i> Data Administrasi
        </button>
        <button type="button" @click="tab='teknis'; setTimeout(()=>map && map.invalidateSize(),100)"
                :class="tab==='teknis' ? 'bg-white text-purple-600 shadow-sm font-semibold' : 'text-gray-500 hover:text-gray-700'"
                class="px-5 py-2 rounded-lg text-sm transition-all flex items-center gap-2">
            <i class="fas fa-network-wired"></i> Data Teknis
        </button>
    </div>

    @php $pd = $prospectData ?? []; @endphp
    @if(session('info'))
    <div class="mb-4 bg-blue-50 border border-blue-200 text-blue-700 px-4 py-3 rounded-xl text-sm flex items-center gap-2">
        <i class="fas fa-circle-info flex-shrink-0"></i> {{ session('info') }}
    </div>
    @endif
    @if(session('error'))
    <div class="mb-4 bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-sm flex items-start gap-2">
        <i class="fas fa-circle-exclamation flex-shrink-0 mt-0.5"></i>
        <span>{{ session('error') }}</span>
    </div>
    @endif
    @if($errors->any())
    <div class="mb-4 bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-sm">
        <div class="flex items-center gap-2 font-semibold mb-2">
            <i class="fas fa-triangle-exclamation flex-shrink-0"></i>
            Gagal menyimpan pelanggan. Perbaiki {{ $errors->count() }} kesalahan berikut:
        </div>
        <ul class="list-disc list-inside space-y-1">
            @foreach($errors->all() as $error)
            <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
    @endif
    <form id="customer-create-form" method="POST" action="{{ route('customers.store') }}" enctype="multipart/form-data" class="space-y-6">
        @csrf
        <input type="hidden" name="customer_id" id="customer_id_field" value="{{ $generatedId }}">

        <!-- ═══ TAB 1: DATA ADMINISTRASI ═══ -->
        <div x-show="tab==='admin'" class="space-y-6">

            <!-- Data Pribadi -->
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-6">
                <h3 class="text-base font-semibold text-gray-800 mb-5 flex items-center gap-2">
                    <i class="fas fa-user text-blue-500"></i> Data Pribadi
                </h3>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                    <div class="md:col-span-2">
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">Nama Lengkap <span class="text-red-500">*</span></label>
                        <input type="text" name="name" value="{{ old('name', $pd['name'] ?? '') }}" required
                               class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 @error('name') border-red-400 @enderror"
                               placeholder="Masukkan nama lengkap">
                        @error('name')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">Email</label>
                        <input type="email" name="email" value="{{ old('email', $pd['email'] ?? '') }}"
                               class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                               placeholder="email@example.com">
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">No. WhatsApp <span class="text-red-500">*</span></label>
                        <input type="text" name="whatsapp" value="{{ old('whatsapp', $pd['whatsapp'] ?? '') }}" required
                               class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                               placeholder="628xxxxxxxxx">
                        @error('whatsapp')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">No. KTP</label>
                        <input type="text" name="id_card" value="{{ old('id_card', $pd['id_card'] ?? '') }}"
                               class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                               placeholder="16 digit NIK">
                    </div>
                    <div>{{-- spacer — kolom kanan No. KTP --}}</div>

                    {{-- Foto KTP + Foto Rumah: full-width, 2 kolom sejajar --}}
                    <div class="md:col-span-2 grid grid-cols-1 md:grid-cols-2 gap-4">
                        {{-- Foto KTP --}}
                        <div class="flex flex-col">
                            <label class="block text-sm font-semibold text-gray-700 mb-1.5">
                                <i class="fas fa-id-card text-blue-400 mr-1"></i> Foto KTP
                                <span class="text-xs text-gray-400 font-normal ml-1">Maks 10 MB • dikompres otomatis</span>
                            </label>
                            <div id="ktp-drop-area"
                                 class="relative flex-1 flex flex-col items-center justify-center border-2 border-dashed border-gray-300 rounded-xl p-5 text-center cursor-pointer hover:border-blue-400 hover:bg-blue-50/40 transition-colors min-h-[140px]">
                                <input type="file" name="ktp_photo" id="ktp_photo" accept="image/*"
                                       class="absolute inset-0 w-full h-full opacity-0 cursor-pointer">
                                <div id="ktp-placeholder">
                                    <i class="fas fa-id-card text-gray-300 text-4xl mb-2 block"></i>
                                    <p class="text-sm text-gray-400">Klik atau seret foto KTP ke sini</p>
                                    <p class="text-xs text-gray-300 mt-1">JPG, PNG, WEBP</p>
                                </div>
                                <img id="ktp-preview" src="" alt="Preview KTP"
                                     class="hidden max-h-28 w-full rounded-lg object-contain">
                            </div>
                        </div>

                        {{-- Foto Rumah --}}
                        <div class="flex flex-col">
                            <label class="block text-sm font-semibold text-gray-700 mb-1.5">
                                <i class="fas fa-home text-green-500 mr-1"></i> Foto Rumah
                                <span class="text-xs text-gray-400 font-normal ml-1">Maks 5 MB</span>
                            </label>
                            <div id="house-drop-area"
                                 class="relative flex-1 flex flex-col items-center justify-center border-2 border-dashed border-gray-300 rounded-xl p-5 text-center cursor-pointer hover:border-green-400 hover:bg-green-50/40 transition-colors min-h-[140px]">
                                <input type="file" name="photo_house" id="photo_house" accept="image/*"
                                       class="absolute inset-0 w-full h-full opacity-0 cursor-pointer">
                                <div id="house-placeholder">
                                    <i class="fas fa-home text-gray-300 text-4xl mb-2 block"></i>
                                    <p class="text-sm text-gray-400">Klik atau seret foto rumah ke sini</p>
                                    <p class="text-xs text-gray-300 mt-1">JPG, PNG, WEBP</p>
                                </div>
                                <img id="house-preview" src="" alt="Preview Foto Rumah"
                                     class="hidden max-h-28 w-full rounded-lg object-contain">
                            </div>
                            @error('photo_house')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
                        </div>
                    </div>
                    <div class="md:col-span-2">
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">Alamat <span class="text-red-500">*</span></label>
                        <textarea name="address" required rows="3"
                                  class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                                  placeholder="Alamat lengkap pelanggan">{{ old('address', $pd['address'] ?? '') }}</textarea>
                        @error('address')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
                    </div>
                </div>
            </div>

            <!-- Data Langganan -->
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-6">
                <h3 class="text-base font-semibold text-gray-800 mb-5 flex items-center gap-2">
                    <i class="fas fa-box text-green-500"></i> Data Langganan
                </h3>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                    <div class="md:col-span-2">
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">Reseller (terkunci)</label>
                        {{-- Locked: reseller dipilih dari halaman /kemitraan/pelanggan, tidak bisa diubah di sini. --}}
                        <input type="hidden" name="reseller_id" id="f_reseller" value="{{ $lockedReseller->id }}">
                        <div class="w-full px-4 py-2.5 border border-purple-200 bg-purple-50 rounded-xl text-sm flex items-center gap-2">
                            <i class="fas fa-handshake text-purple-500"></i>
                            <span class="font-medium text-purple-700">{{ $lockedReseller->name }}</span>
                            <a href="{{ route('kemitraan.customers') }}" class="ml-auto text-xs text-purple-600 hover:underline">
                                <i class="fas fa-arrow-left"></i> Ganti reseller
                            </a>
                        </div>
                        <p class="text-xs text-gray-400 mt-1">Untuk menambah pelanggan reseller lain, kembali ke daftar pelanggan kemitraan.</p>
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">Paket Internet <span class="text-red-500">*</span></label>
                        <select name="package_id" id="f_package" required class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                            <option value="">-- Pilih Paket --</option>
                            @foreach($packages as $pkg)
                            <option value="{{ $pkg->id }}" data-reseller-id="{{ $pkg->reseller_id ?? '' }}"
                                    {{ old('package_id', $pd['package_id'] ?? '') == $pkg->id ? 'selected' : '' }}>
                                {{ $pkg->name }} - Rp {{ number_format($pkg->price, 0, ',', '.') }}/bln{{ $pkg->reseller_id ? ' (reseller)' : '' }}
                            </option>
                            @endforeach
                        </select>
                        @error('package_id')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">Zona <span class="text-red-500">*</span></label>
                        <select name="zone_id" id="f_zone" required class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                            <option value="">-- Pilih Zona --</option>
                            @foreach($zones as $zone)
                            <option value="{{ $zone->id }}" data-reseller-id="{{ $zone->reseller_id ?? '' }}" {{ old('zone_id', $pd['zone_id'] ?? '') == $zone->id ? 'selected' : '' }}>{{ $zone->name }}{{ $zone->reseller_id ? ' (reseller)' : '' }}</option>
                            @endforeach
                        </select>
                        @error('zone_id')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">Status <span class="text-red-500">*</span></label>
                        <select name="status" required class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                            <option value="active" {{ old('status','active')==='active' ? 'selected':'' }}>Aktif</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">Tanggal Tagihan (Hari ke-) <span class="text-red-500">*</span></label>
                        <input type="number" name="billing_date" value="{{ old('billing_date', $pd['billing_date'] ?? 1) }}" min="1" max="28" required
                               class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                               placeholder="1-28">
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">Tanggal Bergabung <span class="text-red-500">*</span></label>
                        <input type="date" name="join_date" value="{{ old('join_date', $pd['join_date'] ?? date('Y-m-d')) }}" required
                               class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">Jatuh Tempo Invoice (hari)</label>
                        <input type="number" name="invoice_due_days" value="{{ old('invoice_due_days', $pd['invoice_due_days'] ?? '') }}" min="1" max="60"
                               class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                               placeholder="Kosong = ikut pengaturan global ({{ setting('invoice_due_days', 10) }} hari)">
                        <p class="text-[11px] text-gray-400 mt-1"><i class="fas fa-info-circle"></i> Jumlah hari dari awal periode hingga jatuh tempo. Kosongkan untuk pakai default admin.</p>
                    </div>
                    <div class="md:col-span-2">
                        <label class="inline-flex items-center gap-2 cursor-pointer">
                            <input type="hidden" name="tax_enabled" value="0">
                            <input type="checkbox" name="tax_enabled" value="1" {{ old('tax_enabled', $pd['tax_enabled'] ?? false) ? 'checked' : '' }}
                                   class="w-4 h-4 text-blue-600 rounded border-gray-300 focus:ring-blue-500">
                            <span class="text-sm font-medium text-gray-700">
                                Aktifkan PPN <span class="text-xs text-gray-400 font-normal">(PPN {{ rtrim(rtrim(number_format((float) setting('tax_percent', 11), 2, '.', ''), '0'), '.') }}% akan ditambahkan ke total invoice, aktifkan jika harga paket belum termasuk PPN)</span>
                            </span>
                        </label>
                    </div>
                </div>
            </div>

            <!-- Addons -->
            @if(isset($addons) && $addons->isNotEmpty())
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-6">
                <h3 class="text-base font-semibold text-gray-800 mb-4 flex items-center gap-2">
                    <i class="fas fa-puzzle-piece text-indigo-500"></i> Addons
                </h3>
                @php $initAddonIds = array_map('strval', old('addon_ids', $pd['addon_ids'] ?? [])); @endphp
                <div x-data="addonsDropdown(@js($initAddonIds))"
                     @click.away="open = false"
                     class="relative">
                    <template x-for="id in selectedIds" :key="id">
                        <input type="hidden" name="addon_ids[]" :value="id">
                    </template>
                    <button type="button" @click="open = !open"
                            class="w-full min-h-[42px] flex flex-wrap items-center gap-1.5 px-3 py-2 bg-white border border-gray-300 rounded-xl text-sm text-left focus:outline-none focus:ring-2 focus:ring-indigo-500 transition-colors">
                        <template x-if="selectedIds.length === 0">
                            <span class="text-gray-400 py-0.5 flex-1">— Pilih Addon (opsional) —</span>
                        </template>
                        <template x-for="a in selectedAddons" :key="a.id">
                            <span class="inline-flex items-center gap-1 px-2 py-0.5 bg-indigo-50 border border-indigo-200 text-indigo-700 text-xs rounded-lg font-medium max-w-[200px]">
                                <span x-text="a.name" class="truncate"></span>
                                <span @click.stop="remove(a.id)" class="text-indigo-400 hover:text-red-500 cursor-pointer shrink-0">
                                    <i class="fas fa-times text-[10px]"></i>
                                </span>
                            </span>
                        </template>
                        <span class="ml-auto shrink-0 text-gray-400 pl-1">
                            <i class="fas fa-chevron-down text-xs" :class="open ? 'rotate-180' : ''"></i>
                        </span>
                    </button>
                    <div x-show="open" x-cloak
                         x-transition:enter="transition ease-out duration-100"
                         x-transition:enter-start="opacity-0 translate-y-1"
                         x-transition:enter-end="opacity-100 translate-y-0"
                         x-transition:leave="transition ease-in duration-75"
                         x-transition:leave-start="opacity-100"
                         x-transition:leave-end="opacity-0"
                         style="position:absolute;top:100%;left:0;right:0;z-index:9999;margin-top:4px"
                         class="bg-white border border-gray-200 rounded-xl shadow-xl overflow-hidden">
                        <div class="p-2 border-b border-gray-100">
                            <div class="flex items-center gap-2 px-2.5 py-1.5 bg-gray-50 rounded-lg border border-gray-200">
                                <i class="fas fa-search text-gray-400 text-xs"></i>
                                <input type="text" x-model="search" @click.stop
                                       x-init="$watch('open', v => v && $nextTick(() => $refs.addonSearch && $refs.addonSearch.focus()))"
                                       x-ref="addonSearch"
                                       placeholder="Cari addon…"
                                       class="flex-1 bg-transparent text-sm text-gray-700 placeholder-gray-400 focus:outline-none min-w-0">
                                <span x-show="search" @click.stop="search=''" class="text-gray-400 hover:text-gray-600 cursor-pointer leading-none">
                                    <i class="fas fa-times text-xs"></i>
                                </span>
                            </div>
                        </div>
                        <ul class="max-h-60 overflow-y-auto py-1">
                            <template x-for="a in filtered" :key="a.id">
                                <li @click="toggle(a)"
                                    class="flex items-center gap-3 px-4 py-2.5 cursor-pointer transition-colors"
                                    :class="isSelected(a.id) ? 'bg-indigo-50' : 'hover:bg-gray-50'">
                                    <div class="w-4 h-4 rounded border flex items-center justify-center shrink-0 transition-colors"
                                         :class="isSelected(a.id) ? 'bg-indigo-600 border-indigo-600' : 'border-gray-300'">
                                        <i x-show="isSelected(a.id)" class="fas fa-check text-white text-[9px]"></i>
                                    </div>
                                    <div class="flex-1 min-w-0">
                                        <div class="text-sm font-medium truncate" :class="isSelected(a.id) ? 'text-indigo-700' : 'text-gray-800'" x-text="a.name"></div>
                                        <div x-show="a.description" class="text-xs text-gray-400 truncate" x-text="a.description"></div>
                                    </div>
                                    <span class="text-xs font-semibold font-mono shrink-0" :class="isSelected(a.id) ? 'text-indigo-600' : 'text-gray-500'" x-text="'Rp ' + a.price"></span>
                                </li>
                            </template>
                            <li x-show="filtered.length === 0" class="px-4 py-3 text-sm text-gray-400 text-center italic">Tidak ada hasil</li>
                        </ul>
                        <div x-show="selectedIds.length > 0" class="px-4 py-2 border-t border-gray-100 bg-gray-50 flex items-center justify-between">
                            <span class="text-xs text-gray-500" x-text="selectedIds.length + ' addon dipilih'"></span>
                            <button type="button" @click.stop="selectedIds = []" class="text-xs text-red-500 hover:text-red-700 font-medium">Hapus semua</button>
                        </div>
                    </div>
                </div>
            </div>
            @endif

            <!-- Catatan -->
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-6 space-y-4">
                <h3 class="text-base font-semibold text-gray-800 flex items-center gap-2">
                    <i class="fas fa-sticky-note text-yellow-500"></i> Catatan
                </h3>
                <textarea name="notes" rows="3"
                          class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                          placeholder="Catatan tambahan (opsional)">{{ old('notes') }}</textarea>
            </div>

            <!-- Lokasi Instalasi -->
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-6">
                <h3 class="text-base font-semibold text-gray-800 mb-4 flex items-center gap-2">
                    <i class="fas fa-map-marker-alt text-red-500"></i> Lokasi Instalasi <span class="text-gray-400 text-xs font-normal">(opsional)</span>
                </h3>

                {{-- Mode toggle: Cari Alamat / Link Google Maps --}}
                <div class="flex rounded-lg border border-gray-200 overflow-hidden mb-3 w-fit text-sm">
                    <button type="button" id="btn-mode-search"
                        onclick="setMapMode('search')"
                        class="px-4 py-1.5 font-medium transition-colors bg-blue-600 text-white">
                        <i class="fas fa-search mr-1"></i> Cari Alamat
                    </button>
                    <button type="button" id="btn-mode-gmaps"
                        onclick="setMapMode('gmaps')"
                        class="px-4 py-1.5 font-medium transition-colors bg-white text-gray-600 hover:bg-gray-50">
                        <i class="fab fa-google mr-1"></i> Link Google Maps
                    </button>
                </div>

                {{-- Panel: Cari Alamat --}}
                <div id="panel-search" class="flex gap-2 mb-3">
                    <input type="text" id="search-location" placeholder="Ketik alamat atau nama tempat…"
                        class="flex-1 px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                    <button type="button" onclick="searchLocation()"
                        class="px-3 py-2 bg-blue-600 text-white text-sm rounded-lg hover:bg-blue-700">
                        <i class="fas fa-search"></i>
                    </button>
                </div>

                {{-- Panel: Link Google Maps --}}
                <div id="panel-gmaps" class="hidden mb-3">
                    <div class="flex gap-2">
                        <input type="text" id="gmaps-url"
                            placeholder="Tempel link Google Maps di sini… (https://maps.app.goo.gl/… atau https://www.google.com/maps/…)"
                            class="flex-1 px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                        <button type="button" onclick="parseGmapsUrl()"
                            class="px-3 py-2 bg-red-600 text-white text-sm rounded-lg hover:bg-red-700 whitespace-nowrap">
                            <i class="fab fa-google mr-1"></i> Gunakan
                        </button>
                    </div>
                    <p id="gmaps-status" class="text-xs mt-1.5 hidden"></p>
                </div>

                <div id="map" class="w-full rounded-xl border border-gray-200 mb-3" style="height:300px"></div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Latitude</label>
                        <input type="text" name="latitude" id="latitude" value="{{ old('latitude', $pd['latitude'] ?? '') }}"
                            class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-500"
                            placeholder="-6.200000">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Longitude</label>
                        <input type="text" name="longitude" id="longitude" value="{{ old('longitude', $pd['longitude'] ?? '') }}"
                            class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-500"
                            placeholder="106.816666">
                    </div>
                </div>
                @error('latitude')<p class="text-red-500 text-xs mt-2">{{ $message }}</p>@enderror
            </div>

        </div>{{-- end tab admin --}}

        <!-- ═══ TAB 2: DATA TEKNIS ═══ -->
        <div x-show="tab==='teknis'" class="space-y-6"
             x-data="{ connType: '{{ old('connection_type', $pd['connection_type'] ?? 'pppoe') }}' }">

            <!-- Tipe Koneksi -->
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-6">
                <h3 class="text-base font-semibold text-gray-800 mb-2 flex items-center gap-2">
                    <i class="fas fa-plug text-blue-500"></i> Tipe Koneksi Pelanggan
                </h3>
                <p class="text-xs text-gray-400 mb-4">Pilih cara koneksi pelanggan: <strong>PPPoE</strong> (paling umum, pakai username/password) atau <strong>IP Static</strong> (alamat IP tetap).</p>
                <div class="grid grid-cols-2 gap-3">
                    <label class="cursor-pointer">
                        <input type="radio" name="connection_type" value="pppoe" x-model="connType" class="sr-only peer">
                        <div class="border-2 border-gray-200 peer-checked:border-blue-500 peer-checked:bg-blue-50 rounded-xl p-4 transition-all">
                            <div class="flex items-center gap-3">
                                <div class="w-10 h-10 rounded-lg bg-purple-100 flex items-center justify-center"><i class="fas fa-key text-purple-600"></i></div>
                                <div>
                                    <p class="text-sm font-semibold text-gray-800">PPPoE</p>
                                    <p class="text-xs text-gray-500">Login dengan username & password</p>
                                </div>
                            </div>
                        </div>
                    </label>
                    <label class="cursor-pointer">
                        <input type="radio" name="connection_type" value="static" x-model="connType" class="sr-only peer">
                        <div class="border-2 border-gray-200 peer-checked:border-blue-500 peer-checked:bg-blue-50 rounded-xl p-4 transition-all">
                            <div class="flex items-center gap-3">
                                <div class="w-10 h-10 rounded-lg bg-emerald-100 flex items-center justify-center"><i class="fas fa-network-wired text-emerald-600"></i></div>
                                <div>
                                    <p class="text-sm font-semibold text-gray-800">IP Static</p>
                                    <p class="text-xs text-gray-500">Pakai IP address tetap</p>
                                </div>
                            </div>
                        </div>
                    </label>
                </div>
                @error('connection_type')<p class="text-red-500 text-xs mt-2">{{ $message }}</p>@enderror
            </div>

            <!-- Koneksi PPPoE -->
            <div x-show="connType === 'pppoe'" x-cloak class="bg-white rounded-xl shadow-sm border border-gray-100 p-6">
                <h3 class="text-base font-semibold text-gray-800 mb-2 flex items-center gap-2">
                    <i class="fas fa-network-wired text-purple-500"></i> Data Koneksi PPPoE
                </h3>
                <p class="text-xs text-gray-400 mb-4">Default auto-fill dari ID Pelanggan & domain default. Bisa diubah bebas.</p>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">PPPoE Username</label>
                        @php $oldFull = old('pppoe_username', $pd['pppoe_username'] ?? $pppoe['username']); @endphp
                        <input type="text" name="pppoe_username" id="pppoe_username" value="{{ $oldFull }}"
                               placeholder="user@{{ $pppoe['domain'] }}"
                               class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 font-mono">
                        <p class="text-xs text-gray-400 mt-1">Auto-fill: ID Pelanggan{{ '@'.$pppoe['domain'] }} — bisa diubah bebas.</p>
                        @error('pppoe_username')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">PPPoE Password</label>
                        <input type="text" name="pppoe_password" id="pppoe_password" value="{{ old('pppoe_password', $pd['pppoe_password'] ?? $pppoe['password']) }}"
                               class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 font-mono"
                               placeholder="password">
                    </div>
                </div>
            </div>

            <!-- IP Static -->
            <div x-show="connType === 'static'" x-cloak class="bg-white rounded-xl shadow-sm border border-gray-100 p-6">
                <h3 class="text-base font-semibold text-gray-800 mb-2 flex items-center gap-2">
                    <i class="fas fa-network-wired text-emerald-500"></i> Konfigurasi IP Static
                </h3>
                <p class="text-xs text-gray-400 mb-4">Masukkan IP yang akan dialokasikan tetap untuk pelanggan ini.</p>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">IP Address <span class="text-red-500">*</span></label>
                        <input type="text" name="ip_address" value="{{ old('ip_address', $pd['ip_address'] ?? '') }}"
                               class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-emerald-500 font-mono"
                               placeholder="192.168.1.10"
                               x-bind:required="connType === 'static'">
                        @error('ip_address')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">Subnet / Netmask <span class="text-red-500">*</span></label>
                        <input type="text" name="netmask" value="{{ old('netmask', $pd['netmask'] ?? '255.255.255.0') }}"
                               class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-emerald-500 font-mono"
                               placeholder="255.255.255.0"
                               x-bind:required="connType === 'static'">
                        @error('netmask')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">Gateway <span class="text-red-500">*</span></label>
                        <input type="text" name="gateway" value="{{ old('gateway', $pd['gateway'] ?? '') }}"
                               class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-emerald-500 font-mono"
                               placeholder="192.168.1.1"
                               x-bind:required="connType === 'static'">
                        @error('gateway')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">DNS <span class="text-red-500">*</span></label>
                        <input type="text" name="dns" value="{{ old('dns', $pd['dns'] ?? '8.8.8.8, 1.1.1.1') }}"
                               class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-emerald-500 font-mono"
                               placeholder="8.8.8.8, 1.1.1.1"
                               x-bind:required="connType === 'static'">
                        <p class="text-xs text-gray-400 mt-1">Pisahkan dengan koma jika lebih dari satu.</p>
                        @error('dns')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
                    </div>
                </div>
            </div>

            <!-- MikroTik (umum untuk kedua tipe) -->
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-6">
                <h3 class="text-base font-semibold text-gray-800 mb-4 flex items-center gap-2">
                    <i class="fas fa-server text-blue-500"></i> Router MikroTik
                </h3>
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1.5">Pilih Mikrotik <span class="text-red-500">*</span></label>
                    <select name="mikrotik_device_id" required class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                        <option value="">-- Pilih Mikrotik --</option>
                        @foreach($mikrotikDevices as $mt)
                        <option value="{{ $mt->id }}" {{ old('mikrotik_device_id', $pd['mikrotik_device_id'] ?? '') == $mt->id ? 'selected' : '' }}>{{ $mt->name }} ({{ $mt->host }})</option>
                        @endforeach
                    </select>
                    @error('mikrotik_device_id')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
                </div>
            </div>

            <!-- Data OLT & Modem -->
            @php
                $oltDevicesJson = $oltDevices->map(fn($o) => ['id'=>$o->id,'name'=>$o->name,'type'=>$o->device_type])->values()->toJson();
                $initOltType = $pd['olt_type'] ?? 'gpon';
            @endphp
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-6"
                 x-data="{
                     oltType: '{{ old('olt_type', $initOltType) }}',
                     oltDeviceId: '{{ old('olt_device_id', $pd['olt_device_id'] ?? '') }}',
                     allOlts: {{ $oltDevicesJson }},
                     get filteredOlts() {
                         return this.allOlts.filter(o => this.oltType === 'epon' ? o.type === 'lainnya' : o.type === 'olt');
                     }
                 }">
                <h3 class="text-base font-semibold text-gray-800 mb-5 flex items-center gap-2">
                    <i class="fas fa-server text-orange-500"></i> Data OLT & Modem
                </h3>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">ODP</label>
                        @include('customers._odp_select', ['selectedId' => old('odp_id', $pd['odp_id'] ?? null), 'odps' => $odps])
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">Jenis OLT</label>
                        <select x-model="oltType" class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                            <option value="gpon">GPON</option>
                            <option value="epon">EPON</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">Perangkat OLT</label>
                        <select name="olt_device_id" x-model="oltDeviceId" class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                            <option value="">-- Tidak Ada / Pilih OLT --</option>
                            <template x-for="o in filteredOlts" :key="o.id">
                                <option :value="o.id" :selected="oltDeviceId == o.id" x-text="o.name"></option>
                            </template>
                        </select>
                    </div>
                    <div x-show="oltType !== 'epon'">
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">Port</label>
                        <input type="text" name="olt_port" value="{{ old('olt_port', $pd['olt_port'] ?? '') }}"
                               class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 font-mono"
                               placeholder="1/1/1">
                    </div>
                    <div x-show="oltType !== 'epon'">
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">ONU ID</label>
                        <input type="text" name="olt_ont_id" value="{{ old('olt_ont_id', $pd['olt_ont_id'] ?? '') }}"
                               class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 font-mono"
                               placeholder="1">
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">S/N Modem</label>
                        <input type="text" name="modem_sn" value="{{ old('modem_sn', $pd['modem_sn'] ?? '') }}"
                               class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 font-mono"
                               placeholder="Serial number modem pelanggan">
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">VLAN</label>
                        <select name="vlan"
                                class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                            <option value="">— Tidak Diatur —</option>
                            @foreach($vlans as $vl)
                            <option value="{{ $vl->vlan_id }}" {{ (string) old('vlan', $pd['vlan'] ?? '') === (string) $vl->vlan_id ? 'selected' : '' }}>{{ $vl->vlan_id }}{{ $vl->name ? ' — ' . $vl->name : '' }}</option>
                            @endforeach
                        </select>
                        <p class="text-xs text-gray-400 mt-1">Opsional — kosongkan kalau pelanggan tidak butuh VLAN.</p>
                    </div>
                </div>
            </div>

        </div>{{-- end tab teknis --}}

        <!-- Submit -->
        <div class="flex items-center justify-end gap-3">
            <a href="{{ route('customers.index') }}" class="px-6 py-2.5 bg-white text-gray-700 text-sm font-medium rounded-xl border border-gray-200 hover:bg-gray-50 transition-colors">
                Batal
            </a>
            <button type="submit" class="inline-flex items-center gap-2 px-6 py-2.5 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700 transition-colors">
                <i class="fas fa-save"></i> Simpan Pelanggan
            </button>
        </div>
    </form>

    @include('customers._required_modal')
</div>

@push('scripts')
<script>
const _addonsList = @json($addonsList);
// Map reseller_id -> [package_id, ...] (via pivot reseller_packages)
const PACKAGE_PIVOT_MAP = @json($packagePivotMap ?? []);

// Filter dropdown paket sesuai reseller terpilih.
// - Reseller kosong → tampilkan paket admin (reseller_id NULL)
// - Reseller dipilih → tampilkan paket yang reseller_id-nya sama
//   ATAU paket admin yang di-pivot ke reseller ini lewat reseller_packages
function filterPackagesByReseller() {
    const sel = document.getElementById('f_reseller');
    const pkgSel = document.getElementById('f_package');
    if (!sel || !pkgSel) return;
    const resellerId = String(sel.value || '');
    const pivotIds = (PACKAGE_PIVOT_MAP[resellerId] || []).map(String);

    let visibleCount = 0;
    Array.from(pkgSel.options).forEach(opt => {
        if (opt.value === '') { opt.hidden = false; return; } // placeholder
        const pkgRid = String(opt.dataset.resellerId || '');
        let show;
        if (resellerId === '') {
            // Pelanggan utama → hanya paket admin (reseller_id NULL/kosong)
            show = pkgRid === '';
        } else {
            // Paket milik reseller ini, atau paket admin yang ter-pivot ke reseller ini
            show = pkgRid === resellerId || (pkgRid === '' && pivotIds.includes(opt.value));
        }
        opt.hidden = !show;
        if (show) visibleCount++;
    });

    // Reset jika opsi terpilih jadi hidden
    if (pkgSel.selectedOptions[0]?.hidden) pkgSel.value = '';
    pkgSel.title = visibleCount === 0 ? 'Tidak ada paket untuk reseller ini' : '';
}
// Filter Zona berdasarkan Reseller terpilih.
// - Reseller kosong → tampilkan zona admin (reseller_id NULL/kosong)
// - Reseller dipilih → tampilkan hanya zona milik reseller itu
function filterZonesByReseller() {
    const sel     = document.getElementById('f_reseller');
    const zoneSel = document.getElementById('f_zone');
    if (!sel || !zoneSel) return;
    const resellerId = String(sel.value || '');

    let visibleCount = 0;
    Array.from(zoneSel.options).forEach(opt => {
        if (opt.value === '') { opt.hidden = false; return; } // placeholder
        const zRid = String(opt.dataset.resellerId || '');
        const show = resellerId === '' ? zRid === '' : zRid === resellerId;
        opt.hidden = !show;
        if (show) visibleCount++;
    });

    if (zoneSel.selectedOptions[0]?.hidden) zoneSel.value = '';
    zoneSel.title = visibleCount === 0 ? 'Tidak ada zona untuk reseller ini' : '';
}
// Halaman kemitraan: paket/zona/mikrotik/OLT/VLAN sudah di-scope ke reseller terpilih
// di server (KemitraanController@customerCreate), jadi TIDAK ada filter client-side —
// semua opsi yang dirender memang sudah milik reseller ini.

function addonsDropdown(initIds) {
    return {
        open: false,
        search: '',
        selectedIds: (initIds || []).map(String),
        addons: _addonsList,
        get filtered() {
            const q = this.search.toLowerCase();
            return q ? this.addons.filter(a => a.name.toLowerCase().includes(q) || (a.description || '').toLowerCase().includes(q)) : this.addons;
        },
        get selectedAddons() {
            return this.addons.filter(a => this.selectedIds.includes(String(a.id)));
        },
        isSelected(id) { return this.selectedIds.includes(String(id)); },
        toggle(a) {
            const id = String(a.id);
            this.selectedIds = this.selectedIds.includes(id)
                ? this.selectedIds.filter(i => i !== id)
                : [...this.selectedIds, id];
        },
        remove(id) { this.selectedIds = this.selectedIds.filter(i => i !== String(id)); },
    };
}

// Normalisasi WhatsApp: 08xxx → 628xxx
(function() {
    const wa = document.querySelector('input[name="whatsapp"]');
    if (!wa) return;
    function normalizeWa(val) {
        val = val.replace(/\D/g, '');
        if (val.startsWith('08')) val = '62' + val.slice(1);
        else if (val.startsWith('8')) val = '62' + val;
        return val;
    }
    wa.addEventListener('blur', function() { this.value = normalizeWa(this.value); });
})();

// KTP preview
document.getElementById('ktp_photo').addEventListener('change', function() {
    const file = this.files[0];
    if (!file) return;
    const reader = new FileReader();
    reader.onload = e => {
        document.getElementById('ktp-placeholder').classList.add('hidden');
        const img = document.getElementById('ktp-preview');
        img.src = e.target.result;
        img.classList.remove('hidden');
    };
    reader.readAsDataURL(file);
});

// Foto rumah preview
document.getElementById('photo_house').addEventListener('change', function() {
    const file = this.files[0];
    if (!file) return;
    const reader = new FileReader();
    reader.onload = e => {
        document.getElementById('house-placeholder').classList.add('hidden');
        const img = document.getElementById('house-preview');
        img.src = e.target.result;
        img.classList.remove('hidden');
    };
    reader.readAsDataURL(file);
});

const pppoeDomain   = '{{ $pppoe['domain'] }}';
const userInput     = document.getElementById('pppoe_username');
const passInput     = document.getElementById('pppoe_password');
const customerIdFld = document.getElementById('customer_id_field');

function defaultPppoeFor(id) { return id ? (id + '@' + pppoeDomain) : ''; }

// Auto-fill PPPoE username dari customer_id — tetap auto walaupun input editable.
// Jika user belum override (value == default lama / kosong), nilai di-refresh dari customer_id.
let pppoeManual = (userInput.value || '').trim() !== ''
                  && (userInput.value || '').trim() !== defaultPppoeFor((customerIdFld.value || '').trim());

function syncPppoeFromCustomerId() {
    const id = customerIdFld.value.trim();
    if (!pppoeManual) {
        userInput.value = defaultPppoeFor(id);
    }
    if (!passInput.value || passInput.value === userInput.dataset.prev) {
        passInput.value = id;
    }
    userInput.dataset.prev = id;
}

userInput.addEventListener('input', () => {
    pppoeManual = userInput.value.trim() !== defaultPppoeFor(customerIdFld.value.trim());
});

syncPppoeFromCustomerId();
</script>
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"/>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
const latInput = document.getElementById('latitude');
const lngInput = document.getElementById('longitude');
const initLat  = parseFloat(latInput.value) || null;
const initLng  = parseFloat(lngInput.value) || null;
const map = L.map('map').setView(initLat ? [initLat, initLng] : [-2.5, 118.0], initLat ? 15 : 5);
L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
    attribution: '© OpenStreetMap'
}).addTo(map);

let marker = null;

function setMarker(lat, lng, updateInputs = true) {
    if (marker) {
        marker.setLatLng([lat, lng]);
    } else {
        marker = L.marker([lat, lng], { draggable: true }).addTo(map);
        marker.on('dragend', function(e) {
            const pos = e.target.getLatLng();
            setMarker(pos.lat, pos.lng);
        });
    }
    if (updateInputs) {
        latInput.value = lat.toFixed(7);
        lngInput.value = lng.toFixed(7);
    }
}

map.on('click', function(e) {
    setMarker(e.latlng.lat, e.latlng.lng);
    map.setView(e.latlng, map.getZoom());
});

if (initLat) setMarker(initLat, initLng, false);

function searchLocation() {
    const q = document.getElementById('search-location').value.trim();
    if (!q) return;
    fetch(`https://nominatim.openstreetmap.org/search?format=json&q=${encodeURIComponent(q)}&limit=1`)
        .then(r => r.json()).then(data => {
            if (data.length === 0) { alert('Lokasi tidak ditemukan'); return; }
            const lat = parseFloat(data[0].lat), lng = parseFloat(data[0].lon);
            setMarker(lat, lng);
            map.setView([lat, lng], 16);
        });
}

document.getElementById('search-location').addEventListener('keydown', function(e) {
    if (e.key === 'Enter') { e.preventDefault(); searchLocation(); }
});

function setMapMode(mode) {
    const panelSearch = document.getElementById('panel-search');
    const panelGmaps  = document.getElementById('panel-gmaps');
    const btnSearch   = document.getElementById('btn-mode-search');
    const btnGmaps    = document.getElementById('btn-mode-gmaps');
    if (mode === 'search') {
        panelSearch.classList.remove('hidden');
        panelGmaps.classList.add('hidden');
        btnSearch.classList.add('bg-blue-600', 'text-white');
        btnSearch.classList.remove('bg-white', 'text-gray-600', 'hover:bg-gray-50');
        btnGmaps.classList.add('bg-white', 'text-gray-600', 'hover:bg-gray-50');
        btnGmaps.classList.remove('bg-red-600', 'text-white');
    } else {
        panelSearch.classList.add('hidden');
        panelGmaps.classList.remove('hidden');
        btnGmaps.classList.add('bg-red-600', 'text-white');
        btnGmaps.classList.remove('bg-white', 'text-gray-600', 'hover:bg-gray-50');
        btnSearch.classList.add('bg-white', 'text-gray-600', 'hover:bg-gray-50');
        btnSearch.classList.remove('bg-blue-600', 'text-white');
    }
}

function applyCoords(lat, lng, status) {
    setMarker(lat, lng);
    map.setView([lat, lng], 17);
    status.textContent = `Koordinat ditemukan: ${lat.toFixed(6)}, ${lng.toFixed(6)}`;
    status.className = 'text-xs mt-1.5 text-green-600';
}

function parseGmapsUrl() {
    const url    = document.getElementById('gmaps-url').value.trim();
    const status = document.getElementById('gmaps-status');
    status.classList.remove('hidden');
    if (!url) {
        status.textContent = 'Masukkan link Google Maps terlebih dahulu.';
        status.className = 'text-xs mt-1.5 text-red-500';
        return;
    }
    status.className = 'text-xs mt-1.5 text-gray-500';
    status.textContent = 'Memproses…';

    // Semua pola koordinat yang umum di Google Maps
    const patterns = [
        /@(-?\d+\.\d+),(-?\d+\.\d+)/,              // /@lat,lng,zoom
        /[?&]q=(-?\d+\.\d+),(-?\d+\.\d+)/,         // ?q=lat,lng
        /[?&]ll=(-?\d+\.\d+),(-?\d+\.\d+)/,        // ?ll=lat,lng
        /!3d(-?\d+\.\d+)!4d(-?\d+\.\d+)/,          // place embed data
        /\/search\/(-?\d+\.\d+),\+?(-?\d+\.\d+)/,  // /maps/search/lat,+lng
    ];

    for (const re of patterns) {
        const m = url.match(re);
        if (m) { applyCoords(parseFloat(m[1]), parseFloat(m[2]), status); return; }
    }

    // Short/unknown URL — resolve server-side
    status.textContent = 'Mengikuti link pendek…';
    fetch('/util/resolve-gmaps?url=' + encodeURIComponent(url))
        .then(r => r.json())
        .then(data => {
            if (data.lat && data.lng) {
                applyCoords(data.lat, data.lng, status);
            } else {
                status.textContent = data.error || 'Koordinat tidak ditemukan dalam link tersebut.';
                status.className = 'text-xs mt-1.5 text-red-500';
            }
        })
        .catch(() => {
            status.textContent = 'Gagal memproses link. Coba salin URL lengkap dari address bar browser.';
            status.className = 'text-xs mt-1.5 text-red-500';
        });
}

document.getElementById('gmaps-url').addEventListener('keydown', function(e) {
    if (e.key === 'Enter') { e.preventDefault(); parseGmapsUrl(); }
});
</script>
@endpush
@endsection
