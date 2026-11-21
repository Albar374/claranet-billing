@extends('layouts.app')
@section('title', 'Tambah Calon Pelanggan')
@section('breadcrumb')
<a href="{{ route('prospects.index') }}" class="text-gray-400 hover:text-gray-600"><i class="fas fa-user-clock mr-1"></i> Calon Pelanggan</a>
<span class="mx-2 text-gray-300">/</span>
<span class="text-gray-600">Tambah Baru</span>
@endsection

@section('content')
<div class="max-w-4xl mx-auto">
    <div class="flex items-center justify-between mb-6">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Tambah Calon Pelanggan</h1>
            <p class="text-gray-500 text-sm mt-1">Isi data lengkap calon pelanggan baru</p>
        </div>
        <a href="{{ route('prospects.index') }}" class="inline-flex items-center gap-2 px-4 py-2 bg-white text-gray-700 text-sm font-medium rounded-xl border border-gray-200 hover:bg-gray-50">
            <i class="fas fa-arrow-left"></i> Kembali
        </a>
    </div>


    @if($errors->has('csrf') || $errors->has('photo'))
    <div class="px-4 py-3 bg-red-50 border border-red-200 rounded-xl text-sm text-red-700 flex items-start gap-2">
        <i class="fas fa-circle-exclamation mt-0.5 shrink-0"></i>
        <div>
            @error('csrf') <p>{{ $message }}</p> @enderror
            @error('photo') <p>{{ $message }}</p> @enderror
        </div>
    </div>
    @endif

    <form method="POST" action="{{ route('prospects.store') }}" enctype="multipart/form-data" class="space-y-6">
        @csrf

        <!-- ═══ TAB 1: DATA ADMINISTRASI ═══ -->
        <div class="space-y-6">

            <!-- Data Pribadi -->
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-6">
                <h3 class="text-base font-semibold text-gray-800 mb-5 flex items-center gap-2">
                    <i class="fas fa-user text-blue-500"></i> Data Pribadi
                </h3>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                    <div class="md:col-span-2">
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">Nama Lengkap <span class="text-red-500">*</span></label>
                        @isset($fromRequest)<input type="hidden" name="from_request" value="{{ $fromRequest->id }}">@endisset
                        <input type="text" name="name" value="{{ old('name', $fromRequest->name ?? '') }}" required
                               class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 @error('name') border-red-400 @enderror"
                               placeholder="Nama lengkap calon pelanggan">
                        @error('name')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">Email <span class="text-gray-400 font-normal">(opsional)</span></label>
                        <input type="email" name="email" value="{{ old('email', $fromRequest->email ?? '') }}"
                               class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 @error('email') border-red-400 @enderror"
                               placeholder="email@example.com">
                        @error('email')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">No. WhatsApp <span class="text-red-500">*</span></label>
                        <input type="text" name="whatsapp" value="{{ old('whatsapp', $fromRequest->whatsapp ?? '') }}" required
                               class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 @error('whatsapp') border-red-400 @enderror"
                               placeholder="08xxxxxxxxxx">
                        @error('whatsapp')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">No. KTP</label>
                        <input type="text" name="id_card" value="{{ old('id_card', $fromRequest->nik ?? '') }}"
                               class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                               placeholder="16 digit NIK">
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">Sales <span class="text-gray-400 font-normal text-xs">(opsional)</span></label>
                        @php
                            $selectedSalesId   = old('sales_id', $fromRequest->created_by ?? '');
                            $selectedSalesName = old('sales_name', '');
                            if ($selectedSalesName === '') {
                                foreach ($users as $u) {
                                    if ($u->id == $selectedSalesId) { $selectedSalesName = $u->name; break; }
                                }
                            }
                        @endphp
                        {{-- Combobox: pilih dari daftar user ATAU ketik nama manual bila tidak ada di daftar --}}
                        <div x-data="{
                                open: false,
                                users: {{ Illuminate\Support\Js::from($users->map(fn($u) => ['id' => $u->id, 'name' => $u->name])->values()) }},
                                selectedId: '{{ $selectedSalesId }}',
                                query: {{ Illuminate\Support\Js::from($selectedSalesName) }},
                                get filtered() { const q = this.query.toLowerCase().trim(); return q ? this.users.filter(u => u.name.toLowerCase().includes(q)) : this.users; },
                                get exact() { const q = this.query.toLowerCase().trim(); return this.users.some(u => u.name.toLowerCase() === q); },
                                pick(u) { this.selectedId = String(u.id); this.query = u.name; this.open = false; },
                                manual() { this.selectedId = ''; this.open = false; },
                                clear() { this.selectedId = ''; this.query = ''; }
                             }" @click.away="open = false" class="relative">
                            <input type="hidden" name="sales_id" :value="selectedId">
                            <div class="relative">
                                <input type="text" name="sales_name" x-model="query" autocomplete="off"
                                       @focus="open = true" @input="open = true; selectedId = ''"
                                       placeholder="Pilih dari daftar atau ketik manual"
                                       class="w-full px-4 py-2.5 pr-16 border rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 {{ $errors->has('sales_id') || $errors->has('sales_name') ? 'border-red-400' : 'border-gray-300' }}">
                                <span class="absolute right-2 top-1/2 -translate-y-1/2 flex items-center gap-2">
                                    <span x-show="query" @click="clear()" class="text-gray-400 hover:text-red-500 cursor-pointer"><i class="fas fa-times text-xs"></i></span>
                                    <i class="fas fa-chevron-down text-gray-400 text-xs" @click="open = !open" :class="open ? 'rotate-180' : ''"></i>
                                </span>
                            </div>
                            <div x-show="open" x-cloak
                                 style="position:absolute;top:100%;left:0;right:0;z-index:9999;margin-top:4px"
                                 class="bg-white border border-gray-200 rounded-xl shadow-xl overflow-hidden">
                                <ul class="max-h-52 overflow-y-auto py-1">
                                    <template x-for="u in filtered" :key="u.id">
                                        <li @click="pick(u)"
                                            class="flex items-center gap-2.5 px-4 py-2.5 text-sm cursor-pointer transition-colors"
                                            :class="String(u.id) === selectedId ? 'bg-blue-50 text-blue-700 font-medium' : 'text-gray-700 hover:bg-gray-50'">
                                            <i class="fas fa-user-tie text-xs shrink-0" :class="String(u.id) === selectedId ? 'text-blue-500' : 'text-gray-300'"></i>
                                            <span x-text="u.name" class="flex-1 truncate"></span>
                                            <i x-show="String(u.id) === selectedId" class="fas fa-check text-blue-500 text-xs shrink-0"></i>
                                        </li>
                                    </template>
                                    {{-- Opsi ketik manual bila nama belum ada di daftar --}}
                                    <li x-show="query.trim() && !exact" @click="manual()"
                                        class="flex items-center gap-2.5 px-4 py-2.5 text-sm cursor-pointer text-gray-700 hover:bg-gray-50 border-t border-gray-100">
                                        <i class="fas fa-pen text-xs text-amber-500 shrink-0"></i>
                                        <span class="flex-1 truncate">Gunakan "<span x-text="query" class="font-medium"></span>" <span class="text-gray-400">(manual)</span></span>
                                    </li>
                                    <li x-show="filtered.length === 0 && !query.trim()" class="px-4 py-3 text-sm text-gray-400 text-center italic">
                                        Ketik untuk mencari atau menulis manual…
                                    </li>
                                </ul>
                            </div>
                        </div>
                        @error('sales_id')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
                        @error('sales_name')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
                    </div>

                    <!-- Foto KTP -->
                    <div class="md:col-span-2">
                        <div class="flex items-center justify-between mb-1.5">
                            <label class="block text-sm font-semibold text-gray-700">Foto KTP</label>
                            <button type="button" onclick="pasteImage('ktp')" title="Tempel gambar yang disalin dari clipboard"
                                    class="inline-flex items-center gap-1.5 px-2.5 py-1 text-xs font-medium rounded-lg bg-gray-100 text-gray-600 hover:bg-blue-50 hover:text-blue-600">
                                <i class="fas fa-paste"></i> Paste
                            </button>
                        </div>
                        @isset($fromRequest)
                        <input type="hidden" name="prefill_id_card_photo" value="{{ $fromRequest->id_card_photo }}">
                        <input type="hidden" name="prefill_house_photo" value="{{ $fromRequest->house_photo }}">
                        @endisset
                        <input type="file" name="id_card_photo" accept="image/*" id="ktp-input" class="hidden"
                               onchange="previewImg('ktp', this)">
                        <div onclick="window._pasteTarget='ktp'; document.getElementById('ktp-input').click()"
                             class="relative cursor-pointer rounded-xl border-2 border-dashed border-gray-300 hover:border-blue-400 hover:bg-blue-50 transition-colors group flex items-center gap-3 px-4 py-3">
                            <div id="ktp-placeholder" class="flex items-center gap-3">
                                <div class="w-8 h-8 rounded-full bg-gray-100 group-hover:bg-blue-100 flex items-center justify-center flex-shrink-0 transition-colors">
                                    <i class="fas fa-id-card text-gray-400 group-hover:text-blue-500 text-sm transition-colors"></i>
                                </div>
                                <div>
                                    <p class="text-sm font-medium text-gray-600 group-hover:text-blue-600">Klik untuk upload foto KTP</p>
                                    <p class="text-xs text-gray-400">JPG, PNG, WebP &bull; maks. 5MB &bull; Dikompres otomatis</p>
                                </div>
                            </div>
                            <div id="ktp-preview-wrap" class="hidden flex items-center gap-3 w-full">
                                <img id="ktp-preview" src="" alt="Preview KTP"
                                     class="h-14 w-auto object-contain rounded-md border border-gray-200 flex-shrink-0">
                                <div class="text-sm text-gray-500 group-hover:text-blue-600 transition-colors">
                                    <i class="fas fa-camera mr-1"></i> Klik untuk ganti foto
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Foto Rumah -->
                    <div class="md:col-span-2">
                        <div class="flex items-center justify-between mb-1.5">
                            <label class="block text-sm font-semibold text-gray-700">Foto Rumah</label>
                            <button type="button" onclick="pasteImage('house')" title="Tempel gambar yang disalin dari clipboard"
                                    class="inline-flex items-center gap-1.5 px-2.5 py-1 text-xs font-medium rounded-lg bg-gray-100 text-gray-600 hover:bg-blue-50 hover:text-blue-600">
                                <i class="fas fa-paste"></i> Paste
                            </button>
                        </div>
                        <input type="file" name="house_photo" accept="image/*" id="house-input" class="hidden"
                               onchange="previewImg('house', this)">
                        <div onclick="window._pasteTarget='house'; document.getElementById('house-input').click()"
                             class="relative cursor-pointer rounded-xl border-2 border-dashed border-gray-300 hover:border-blue-400 hover:bg-blue-50 transition-colors group flex items-center gap-3 px-4 py-3">
                            <div id="house-placeholder" class="flex items-center gap-3">
                                <div class="w-8 h-8 rounded-full bg-gray-100 group-hover:bg-blue-100 flex items-center justify-center flex-shrink-0 transition-colors">
                                    <i class="fas fa-house text-gray-400 group-hover:text-blue-500 text-sm transition-colors"></i>
                                </div>
                                <div>
                                    <p class="text-sm font-medium text-gray-600 group-hover:text-blue-600">Klik untuk upload foto rumah</p>
                                    <p class="text-xs text-gray-400">JPG, PNG, WebP &bull; maks. 5MB &bull; Dikompres otomatis</p>
                                </div>
                            </div>
                            <div id="house-preview-wrap" class="hidden flex items-center gap-3 w-full">
                                <img id="house-preview" src="" alt="Preview Rumah"
                                     class="h-14 w-auto object-contain rounded-md border border-gray-200 flex-shrink-0">
                                <div class="text-sm text-gray-500 group-hover:text-blue-600 transition-colors">
                                    <i class="fas fa-camera mr-1"></i> Klik untuk ganti foto
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Alamat -->
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-6">
                <h3 class="text-base font-semibold text-gray-800 mb-5 flex items-center gap-2">
                    <i class="fas fa-map-marker-alt text-red-500"></i> Alamat
                </h3>
                <div class="space-y-4">
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">Alamat Domisili <span class="text-red-500">*</span></label>
                        <textarea name="address" rows="3" required
                                  class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 @error('address') border-red-400 @enderror"
                                  placeholder="Alamat lengkap tempat tinggal">{{ old('address', $fromRequest->address ?? '') }}</textarea>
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
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">Regional <span class="text-red-500">*</span></label>
                        @include('partials.combobox', ['prefix' => 'pr_rg', 'name' => 'regional_id', 'placeholder' => '— Pilih Regional —', 'searchPlaceholder' => 'Cari regional…', 'value' => old('regional_id', $fromRequest->regional_id ?? ''), 'invalid' => $errors->has('regional_id')])
                        <p class="text-[11px] text-gray-400 mt-1">Pilih regional dulu untuk menampilkan zona &amp; paket.</p>
                    </div>
                    <div id="zona_wrap" style="display:none">
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">Zona <span class="text-red-500">*</span></label>
                        @include('partials.combobox', ['prefix' => 'pr_zn', 'name' => 'zone_id', 'placeholder' => '— Pilih Zona —', 'searchPlaceholder' => 'Cari zona…', 'value' => old('zone_id', $fromRequest->zone_id ?? ''), 'invalid' => $errors->has('zone_id')])
                        @error('zone_id')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
                    </div>
                    <div id="paket_wrap" style="display:none">
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">Paket Internet <span class="text-red-500">*</span></label>
                        @include('prospects._package_combobox', ['selected' => old('package_id', $fromRequest->package_id ?? '')])
                        @error('package_id')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
                    </div>
                </div>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-5 mt-5">
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">Jatuh Tempo Invoice (hari)</label>
                        <input type="number" name="invoice_due_days" value="{{ old('invoice_due_days') }}" min="1" max="60"
                               class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                               placeholder="Kosong = ikut pengaturan global ({{ setting('invoice_due_days', 10) }} hari)">
                        <p class="text-[11px] text-gray-400 mt-1"><i class="fas fa-info-circle"></i> Kosongkan untuk pakai default admin.</p>
                    </div>
                    <div class="flex items-end">
                        <label class="inline-flex items-center gap-2 cursor-pointer p-3 bg-blue-50 border border-blue-200 rounded-xl w-full">
                            <input type="hidden" name="tax_enabled" value="0">
                            <input type="checkbox" name="tax_enabled" value="1" {{ old('tax_enabled') ? 'checked' : '' }}
                                   class="w-4 h-4 text-blue-600 rounded border-gray-300 focus:ring-blue-500">
                            <span class="text-sm font-medium text-gray-700">
                                Aktifkan PPN
                                <span class="block text-[11px] text-gray-500 font-normal mt-0.5">
                                    PPN {{ rtrim(rtrim(number_format((float) setting('tax_percent', 11), 2, '.', ''), '0'), '.') }}% akan ditambahkan ke total invoice. Aktifkan jika harga paket belum termasuk PPN.
                                </span>
                            </span>
                        </label>
                    </div>
                </div>
            </div>

            <!-- Addons -->
            @if($addons->isNotEmpty())
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-6">
                <h3 class="text-base font-semibold text-gray-800 mb-4 flex items-center gap-2">
                    <i class="fas fa-puzzle-piece text-indigo-500"></i> Addons
                </h3>
                <div x-data="addonsDropdown(@js(array_map('strval', old('addon_ids', []))))"
                     @click.away="open = false"
                     class="relative">
                    {{-- Hidden inputs untuk setiap ID yang dipilih --}}
                    <template x-for="id in selectedIds" :key="id">
                        <input type="hidden" name="addon_ids[]" :value="id">
                    </template>

                    {{-- Trigger --}}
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

                    {{-- Dropdown panel --}}
                    <div x-show="open" x-cloak
                         x-transition:enter="transition ease-out duration-100"
                         x-transition:enter-start="opacity-0 translate-y-1"
                         x-transition:enter-end="opacity-100 translate-y-0"
                         x-transition:leave="transition ease-in duration-75"
                         x-transition:leave-start="opacity-100"
                         x-transition:leave-end="opacity-0"
                         style="position:absolute;top:100%;left:0;right:0;z-index:9999;margin-top:4px"
                         class="bg-white border border-gray-200 rounded-xl shadow-xl overflow-hidden">
                        {{-- Search --}}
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
                        {{-- List --}}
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
                            <li x-show="filtered.length === 0" class="px-4 py-3 text-sm text-gray-400 text-center italic">
                                Tidak ada hasil
                            </li>
                        </ul>
                        {{-- Footer --}}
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
                    <i class="fas fa-map-marker-alt text-red-500"></i> Lokasi Instalasi
                </h3>

                @error('latitude')
                <div class="mb-3 px-3 py-2 bg-red-50 border border-red-200 rounded-lg text-xs text-red-600"><i class="fas fa-circle-exclamation mr-1"></i>{{ $message }}</div>
                @enderror
                @error('longitude')
                <div class="mb-3 px-3 py-2 bg-red-50 border border-red-200 rounded-lg text-xs text-red-600"><i class="fas fa-circle-exclamation mr-1"></i>{{ $message }}</div>
                @enderror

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
                        <input type="text" id="gmaps-url" name="maps_url" value="{{ old('maps_url') }}"
                            placeholder="Tempel link Google Maps di sini… (https://maps.app.goo.gl/… atau https://www.google.com/maps/…)"
                            class="flex-1 px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                        <button type="button" onclick="parseGmapsUrl()"
                            class="px-3 py-2 bg-red-600 text-white text-sm rounded-lg hover:bg-red-700 whitespace-nowrap">
                            <i class="fab fa-google mr-1"></i> Gunakan
                        </button>
                    </div>
                    <p id="gmaps-status" class="text-xs mt-1.5 hidden"></p>
                </div>

                @php $preLat = null; $preLng = null; if(isset($fromRequest) && $fromRequest->maps_pin){ [$preLat,$preLng]=array_pad(explode(',',$fromRequest->maps_pin,2),2,null); $preLat=trim((string)$preLat); $preLng=trim((string)$preLng);} @endphp
                <div id="map" class="w-full rounded-xl border border-gray-200 mb-3" style="height:300px"></div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Latitude</label>
                        <input type="text" name="latitude" id="latitude" value="{{ old('latitude', $preLat) }}"
                            class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-500 @error('latitude') border-red-400 @enderror"
                            placeholder="-6.200000">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Longitude</label>
                        <input type="text" name="longitude" id="longitude" value="{{ old('longitude', $preLng ?? null) }}"
                            class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-500 @error('longitude') border-red-400 @enderror"
                            placeholder="106.816666">
                    </div>
                </div>
            </div>

        </div>{{-- end tab admin --}}

        @if(false)
        <!-- ═══ TAB 2: DATA TEKNIS ═══ -->
        <div x-show="tab==='teknis'" class="space-y-6">

            <!-- Koneksi PPPoE -->
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-6">
                <h3 class="text-base font-semibold text-gray-800 mb-2 flex items-center gap-2">
                    <i class="fas fa-network-wired text-purple-500"></i> Data Koneksi PPPoE
                </h3>
                <p class="text-xs text-gray-400 mb-4">Dapat diisi sekarang atau dilengkapi nanti saat aktivasi.</p>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">PPPoE Username</label>
                        <div class="flex rounded-xl overflow-hidden border border-gray-300 focus-within:ring-2 focus-within:ring-blue-500">
                            <input type="text" id="pppoe_code" value="{{ old('pppoe_code', explode('@', $pppoe['username'])[0]) }}"
                                   class="flex-1 px-4 py-2.5 text-sm font-mono focus:outline-none min-w-0"
                                   placeholder="kode">
                            <span class="px-3 py-2.5 bg-gray-50 text-gray-500 text-sm font-mono border-l border-gray-300 whitespace-nowrap">@{{ $pppoe['domain'] }}</span>
                        </div>
                        <input type="hidden" name="pppoe_username" id="pppoe_username" value="{{ old('pppoe_username', $pppoe['username']) }}">
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">PPPoE Password</label>
                        <input type="text" name="pppoe_password" id="pppoe_password" value="{{ old('pppoe_password', $pppoe['password']) }}"
                               class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 font-mono"
                               placeholder="password">
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">Pilih Mikrotik</label>
                        <select name="mikrotik_device_id" class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                            <option value="">— Pilih Mikrotik —</option>
                            @foreach($mikrotikDevices as $mt)
                            <option value="{{ $mt->id }}" {{ old('mikrotik_device_id') == $mt->id ? 'selected' : '' }}>{{ $mt->name }} ({{ $mt->host }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">Tanggal Bergabung</label>
                        <input type="date" name="join_date" value="{{ old('join_date', date('Y-m-d')) }}"
                               class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                </div>
            </div>

            <!-- Data OLT & Modem -->
            @php
                $oltDevicesJson = $oltDevices->map(fn($o) => ['id'=>$o->id,'name'=>$o->name,'type'=>$o->device_type])->values()->toJson();
                $initOltType    = old('olt_type', 'gpon');
            @endphp
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-6"
                 x-data="{
                     oltType: '{{ $initOltType }}',
                     oltDeviceId: '{{ old('olt_device_id') }}',
                     allOlts: {{ $oltDevicesJson }},
                     get filteredOlts() {
                         return this.allOlts.filter(o => this.oltType === 'epon' ? o.type === 'lainnya' : o.type === 'olt');
                     }
                 }">
                <input type="hidden" name="olt_type" :value="oltType">
                <h3 class="text-base font-semibold text-gray-800 mb-5 flex items-center gap-2">
                    <i class="fas fa-server text-orange-500"></i> Data OLT & Modem
                </h3>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">ODP</label>
                        @include('customers._odp_select', ['selectedId' => old('odp_id'), 'odps' => $odps])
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
                            <option value="">— Tidak Ada / Pilih OLT —</option>
                            <template x-for="o in filteredOlts" :key="o.id">
                                <option :value="o.id" :selected="oltDeviceId == o.id" x-text="o.name"></option>
                            </template>
                        </select>
                    </div>
                    <div x-show="oltType !== 'epon'">
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">Port</label>
                        <input type="text" name="olt_port" value="{{ old('olt_port') }}"
                               class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 font-mono"
                               placeholder="1/1/1">
                    </div>
                    <div x-show="oltType !== 'epon'">
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">ONU ID</label>
                        <input type="text" name="olt_ont_id" value="{{ old('olt_ont_id') }}"
                               class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 font-mono"
                               placeholder="1">
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">S/N Modem</label>
                        <input type="text" name="modem_sn" value="{{ old('modem_sn') }}"
                               class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 font-mono"
                               placeholder="Serial number modem">
                    </div>
                </div>
            </div>

        </div>{{-- end tab teknis --}}
        @endif

        <!-- Submit -->
        <div class="flex items-center justify-end gap-3 pb-6">
            <a href="{{ route('prospects.index') }}" class="px-6 py-2.5 bg-white text-gray-700 text-sm font-medium rounded-xl border border-gray-200 hover:bg-gray-50 transition-colors">
                Batal
            </a>
            <button type="submit" class="inline-flex items-center gap-2 px-6 py-2.5 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700 transition-colors">
                <i class="fas fa-save"></i> Simpan
            </button>
        </div>
    </form>
</div>

@push('scripts')
@include('prospects._package_combobox_script')
<script>
const _salesList  = @json($users->map(fn($u) => ['id' => $u->id, 'name' => $u->name])->values());
const _addonsList = @json($addonsList);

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

function salesDropdown(initId, initName) {
    return {
        open: false,
        search: '',
        selectedId: initId ? String(initId) : '',
        selectedName: initName || '',
        users: _salesList,
        get filtered() {
            const q = this.search.toLowerCase();
            return q ? this.users.filter(u => u.name.toLowerCase().includes(q)) : this.users;
        },
        select(u) {
            this.selectedId   = String(u.id);
            this.selectedName = u.name;
            this.search       = '';
            this.open         = false;
        },
        clear() {
            this.selectedId   = '';
            this.selectedName = '';
            this.search       = '';
        },
    };
}

// Validasi field hidden-input (combobox) saat submit — tidak bisa pakai required HTML.
// Sales bersifat opsional, jadi tidak divalidasi di sini.
document.querySelector('form').addEventListener('submit', function(e) {
    // Regional → Zona → Paket (combobox hidden input)
    const checks = [
        ['pr_rg_value', 'Regional wajib dipilih.', 'pr_rg_wrap'],
        ['pr_zn_value', 'Zona wajib dipilih.',     'pr_zn_wrap'],
        ['pkgbox_value','Paket Internet wajib dipilih.', 'pkgbox_wrap'],
    ];
    for (const [valId, msg, wrapId] of checks) {
        const v = document.getElementById(valId);
        if (v && !String(v.value || '').trim()) {
            e.preventDefault();
            document.getElementById(wrapId)?.scrollIntoView({ behavior: 'smooth', block: 'center' });
            alert(msg);
            return;
        }
    }
});

const MAX_FILE_MB = 5;
function previewImg(key, input) {
    const file = input.files[0];
    if (!file) return;
    if (file.size > MAX_FILE_MB * 1024 * 1024) {
        alert('Ukuran file terlalu besar (' + (file.size / 1024 / 1024).toFixed(1) + ' MB). Maksimum ' + MAX_FILE_MB + ' MB.');
        input.value = '';
        return;
    }
    const reader = new FileReader();
    reader.onload = e => {
        document.getElementById(key + '-placeholder').classList.add('hidden');
        const wrap = document.getElementById(key + '-preview-wrap');
        wrap.classList.remove('hidden');
        document.getElementById(key + '-preview').src = e.target.result;
    };
    reader.readAsDataURL(file);
}

// ── Paste gambar dari clipboard (Foto KTP & Foto Rumah) ────────────────────
window._pasteTarget = 'ktp';
// Masukkan blob gambar ke input file (lewat DataTransfer) supaya ikut ter-submit + tampil preview.
function assignImageToInput(key, blob) {
    const input = document.getElementById(key + '-input');
    if (!input || !blob) return;
    const ext  = ((blob.type || 'image/png').split('/')[1] || 'png').replace('jpeg', 'jpg');
    const file = new File([blob], key + '-paste-' + Date.now() + '.' + ext, { type: blob.type || 'image/png' });
    const dt   = new DataTransfer();
    dt.items.add(file);
    input.files = dt.files;
    previewImg(key, input);
}
// Tombol Paste: baca gambar dari clipboard (async clipboard API — butuh HTTPS/localhost).
async function pasteImage(key) {
    window._pasteTarget = key;
    if (!navigator.clipboard || !navigator.clipboard.read) {
        alert('Browser tidak mendukung tombol Paste. Klik area upload lalu tekan Ctrl+V, atau upload manual.');
        return;
    }
    try {
        const items = await navigator.clipboard.read();
        for (const item of items) {
            const type = item.types.find(t => t.startsWith('image/'));
            if (type) { assignImageToInput(key, await item.getType(type)); return; }
        }
        alert('Tidak ada gambar di clipboard. Salin / screenshot gambar dulu, lalu klik Paste.');
    } catch (e) {
        alert('Gagal menempel gambar: ' + e.message + '\nPastikan situs HTTPS dan izin clipboard diaktifkan.');
    }
}
// Ctrl+V di mana saja pada halaman → tempel ke kolom terakhir yang diklik (default KTP).
document.addEventListener('paste', function (e) {
    const items = e.clipboardData && e.clipboardData.items;
    if (!items) return;
    for (const it of items) {
        if (it.type && it.type.startsWith('image/')) {
            const blob = it.getAsFile();
            if (blob) { assignImageToInput(window._pasteTarget || 'ktp', blob); e.preventDefault(); }
            return;
        }
    }
});

// Init preview from prefill paths (when arriving from /installation-requests via "Input ke Calon Pelanggan")
@isset($fromRequest)
(function () {
    const init = (key, path) => {
        if (!path) return;
        document.getElementById(key + '-placeholder').classList.add('hidden');
        const wrap = document.getElementById(key + '-preview-wrap');
        wrap.classList.remove('hidden');
        document.getElementById(key + '-preview').src = '{{ asset('storage') }}/' + path;
    };
    init('ktp',   @json($fromRequest->id_card_photo));
    init('house', @json($fromRequest->house_photo));
})();
@endisset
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
