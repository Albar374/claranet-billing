@extends('layouts.app')
@section('title', 'Tambah Pelanggan')
@section('breadcrumb')
<a href="{{ route('customers.index') }}" class="text-gray-400 hover:text-gray-600"><i class="fas fa-users mr-1"></i> Pelanggan</a>
<span class="mx-2 text-gray-300">/</span>
<span class="text-gray-600">Tambah Baru</span>
@endsection

@section('content')
<div class="max-w-4xl mx-auto" x-data="{ tab: 'admin' }">
    <div class="flex items-center justify-between mb-6">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Tambah Pelanggan Baru</h1>
            <p class="text-gray-500 text-sm mt-1">Isi data lengkap pelanggan baru</p>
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
    @if(session('error'))
    <div class="mb-4 bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-sm flex items-center gap-2">
        <i class="fas fa-circle-exclamation flex-shrink-0"></i> {{ session('error') }}
    </div>
    @endif

    <form id="customer-create-form" method="POST" action="{{ route('customers.store') }}" enctype="multipart/form-data" class="space-y-6">
        @csrf

        <!-- ═══ TAB 1: DATA ADMINISTRASI ═══ -->
        <div x-show="tab==='admin'" class="space-y-6">

            <!-- Data Pribadi -->
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-6">
                <h3 class="text-base font-semibold text-gray-800 mb-5 flex items-center gap-2">
                    <i class="fas fa-user text-blue-500"></i> Data Pribadi
                </h3>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">
                            ID Pelanggan
                            <span class="text-gray-400 font-normal text-xs">(otomatis, bisa diubah)</span>
                        </label>
                        <input type="text" name="customer_id" id="customer_id_field" value="{{ old('customer_id', $generatedId) }}"
                               autocomplete="off"
                               class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-500 @error('customer_id') border-red-400 @enderror"
                               placeholder="ID pelanggan">
                        @error('customer_id')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
                    </div>
                    <div>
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
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">Sales <span class="text-gray-400 font-normal text-xs">(opsional)</span></label>
                        {{-- Combobox: bisa pilih dari daftar user ATAU ketik nama manual bila tidak ada di daftar --}}
                        <div x-data="{
                                open: false,
                                users: {{ Illuminate\Support\Js::from($salesUsers) }},
                                selectedId: '{{ old('sales_id') }}',
                                query: {{ Illuminate\Support\Js::from(old('sales_name')) }},
                                get filtered() {
                                    const q = this.query.toLowerCase().trim();
                                    return q ? this.users.filter(u => u.name.toLowerCase().includes(q)) : this.users;
                                },
                                get exact() {
                                    const q = this.query.toLowerCase().trim();
                                    return this.users.some(u => u.name.toLowerCase() === q);
                                },
                                pick(u) { this.selectedId = String(u.id); this.query = u.name; this.open = false; },
                                manual() { this.selectedId = ''; this.open = false; },
                                clear() { this.selectedId = ''; this.query = ''; }
                             }"
                             @click.away="open = false" class="relative">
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

                    {{-- Foto KTP + Foto Rumah: full-width, 2 kolom sejajar --}}
                    <div class="md:col-span-2 grid grid-cols-1 md:grid-cols-2 gap-4">
                        {{-- Foto KTP --}}
                        <div class="flex flex-col">
                            <div class="flex items-center justify-between mb-1.5 gap-2">
                                <label class="block text-sm font-semibold text-gray-700">
                                    <i class="fas fa-id-card text-blue-400 mr-1"></i> Foto KTP
                                    <span class="text-xs text-gray-400 font-normal ml-1">Maks 10 MB • dikompres otomatis</span>
                                </label>
                                <button type="button" onclick="custPasteImage('ktp_photo')" title="Tempel gambar dari clipboard"
                                        class="inline-flex items-center gap-1.5 px-2.5 py-1 text-xs font-medium rounded-lg bg-gray-100 text-gray-600 hover:bg-blue-50 hover:text-blue-600 shrink-0">
                                    <i class="fas fa-paste"></i> Paste
                                </button>
                            </div>
                            <div id="ktp-drop-area" onclick="window._custPasteTarget='ktp_photo'"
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
                            <div class="flex items-center justify-between mb-1.5 gap-2">
                                <label class="block text-sm font-semibold text-gray-700">
                                    <i class="fas fa-home text-green-500 mr-1"></i> Foto Rumah
                                    <span class="text-xs text-gray-400 font-normal ml-1">Maks 5 MB</span>
                                </label>
                                <button type="button" onclick="custPasteImage('photo_house')" title="Tempel gambar dari clipboard"
                                        class="inline-flex items-center gap-1.5 px-2.5 py-1 text-xs font-medium rounded-lg bg-gray-100 text-gray-600 hover:bg-green-50 hover:text-green-600 shrink-0">
                                    <i class="fas fa-paste"></i> Paste
                                </button>
                            </div>
                            <div id="house-drop-area" onclick="window._custPasteTarget='photo_house'"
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
                {{-- Pelanggan ISP (tanpa reseller). Untuk menambah pelanggan reseller,
                     gunakan menu Kemitraan → Pelanggan → tombol Tambah Pelanggan. --}}
                <input type="hidden" name="reseller_id" id="f_reseller" value="">
                {{-- Pilih bertahap: Regional → Zona → Paket (paket terfilter sesuai regional) --}}
                <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                    @php
                        // Combobox searchable. Form ini ISP-only → zona dibatasi zona ISP saja.
                        $cbRegionals = $regionals->map(fn($r) => ['value' => $r->id, 'label' => $r->name . ($r->code ? ' (' . $r->code . ')' : '')])->values();
                        $cbZones = $zones->whereNull('reseller_id')->map(fn($z) => ['value' => $z->id, 'label' => $z->name, 'regional_id' => $z->regional_id])->values();
                        $radiusGroups = app(\App\Services\RadiusService::class)->groupNames();
                        $cbPackages = $packages->map(fn($p) => [
                            'value'       => $p->id,
                            'label'       => $p->name . ' - Rp ' . number_format($p->price, 0, ',', '.') . '/bln' . ($p->reseller_id ? ' (reseller)' : '')
                                             . ($p->mikrotik_profile && in_array($p->mikrotik_profile, $radiusGroups, true) ? ' • RADIUS' : ''),
                            'reseller_id' => $p->reseller_id,
                            'regional_id' => $p->regional_id,
                        ])->values();
                    @endphp
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">Regional <span class="text-red-500">*</span></label>
                        @include('partials.combobox', ['prefix' => 'cust_rg', 'name' => 'regional_id', 'placeholder' => '-- Pilih Regional --', 'searchPlaceholder' => 'Cari regional…', 'value' => old('regional_id', $pd['regional_id'] ?? ''), 'invalid' => $errors->has('regional_id'), 'required' => true, 'requiredLabel' => 'Regional'])
                        <p class="text-[11px] text-gray-400 mt-1">Pilih regional dulu untuk menampilkan zona &amp; paket.</p>
                        @error('regional_id')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
                    </div>
                    <div id="cust_zona_wrap" style="display:none">
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">Zona <span class="text-red-500">*</span></label>
                        @include('partials.combobox', ['prefix' => 'cust_zn', 'name' => 'zone_id', 'placeholder' => '-- Pilih Zona --', 'searchPlaceholder' => 'Cari zona…', 'value' => old('zone_id', $pd['zone_id'] ?? ''), 'invalid' => $errors->has('zone_id'), 'required' => true, 'requiredLabel' => 'Zona'])
                        @error('zone_id')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
                    </div>
                    <div id="cust_paket_wrap" style="display:none">
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">Paket Internet <span class="text-red-500">*</span></label>
                        @include('partials.combobox', ['prefix' => 'cust_pk', 'name' => 'package_id', 'placeholder' => '-- Pilih Paket --', 'searchPlaceholder' => 'Cari paket…', 'value' => old('package_id', $pd['package_id'] ?? ''), 'invalid' => $errors->has('package_id'), 'required' => true, 'requiredLabel' => 'Paket Internet'])
                        @error('package_id')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
                    </div>
                </div>
                @include('features.branch._customer_select', ['customer' => null, 'wrap' => true]) {{-- MULTI CABANG --}}
                <div class="grid grid-cols-1 md:grid-cols-2 gap-5 mt-5">
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">Status <span class="text-red-500">*</span></label>
                        <select name="status" required data-no-search class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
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
                <p class="text-xs text-gray-400 mb-4">Default mengikuti ID Pelanggan & domain default — bisa diubah manual sesuai kebutuhan.</p>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">PPPoE Username</label>
                        @php
                            $oldFull = old('pppoe_username', $pd['pppoe_username'] ?? $pppoe['username']);
                        @endphp
                        <input type="text" name="pppoe_username" id="pppoe_username" value="{{ $oldFull }}"
                               placeholder="user@{{ $pppoe['domain'] }}"
                               class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 font-mono">
                        <p class="text-xs text-gray-400 mt-1">Format: <code>user@domain</code>. Default mengikuti ID Pelanggan{{ '@'.$pppoe['domain'] }}, bisa diubah bebas.</p>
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
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1.5">IP Address <span class="text-red-500">*</span></label>
                    <input type="text" name="ip_address" value="{{ old('ip_address', $pd['ip_address'] ?? '') }}"
                           class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-emerald-500 font-mono"
                           placeholder="192.168.x.x"
                           x-bind:required="connType === 'static'">
                    @error('ip_address')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
                </div>
            </div>

            <!-- MikroTik (umum untuk kedua tipe) — disembunyikan saat Mode RADIUS Global -->
            @unless(setting('radius_global_mode', '0') === '1')
            @php $custUseRadius = (bool) old('use_radius', $pd['use_radius'] ?? false); @endphp
            <!-- Pakai RADIUS → auth ke server RADIUS pusat, tak perlu pilih MikroTik -->
            <div class="bg-emerald-50 border border-emerald-200 rounded-xl p-4">
                <label class="flex items-start gap-2 cursor-pointer">
                    <input type="checkbox" name="use_radius" value="1" id="cust_use_radius" onchange="onCustRadiusToggle()"
                           class="w-4 h-4 mt-0.5 text-emerald-600 rounded" {{ $custUseRadius ? 'checked' : '' }}>
                    <span>
                        <span class="text-sm font-semibold text-emerald-700">Pakai RADIUS</span>
                        <span class="block text-[11px] text-emerald-600/80 mt-0.5">Centang jika pelanggan auth ke server RADIUS pusat. Tidak perlu memilih MikroTik — secret otomatis ditulis ke database RADIUS sesuai paket.</span>
                    </span>
                </label>
            </div>
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-6 {{ $custUseRadius ? 'hidden' : '' }}" id="cust_mikrotik_wrap">
                <h3 class="text-base font-semibold text-gray-800 mb-4 flex items-center gap-2">
                    <i class="fas fa-server text-blue-500"></i> Router MikroTik
                </h3>
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1.5">Pilih Mikrotik <span class="text-red-500">*</span></label>
                    @php
                        $cbMikrotik = $mikrotikDevices->map(fn($mt) => ['value' => $mt->id, 'label' => $mt->name . ' (' . $mt->host . ')'])->values();
                    @endphp
                    @include('partials.combobox', ['prefix' => 'cust_mt', 'name' => 'mikrotik_device_id', 'placeholder' => '-- Pilih Mikrotik --', 'searchPlaceholder' => 'Cari Mikrotik…', 'value' => old('mikrotik_device_id', $pd['mikrotik_device_id'] ?? ''), 'invalid' => $errors->has('mikrotik_device_id'), 'required' => true, 'requiredLabel' => 'Router MikroTik'])
                    @error('mikrotik_device_id')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
                </div>
            </div>
            <script>
            function onCustRadiusToggle() {
                var on   = document.getElementById('cust_use_radius').checked;
                var wrap = document.getElementById('cust_mikrotik_wrap');
                var val  = document.getElementById('cust_mt_value');
                if (wrap) wrap.classList.toggle('hidden', on);
                if (val) {
                    if (on) { val.removeAttribute('data-required'); val.value = ''; if (window.cust_mtCombo) window.cust_mtCombo.render && window.cust_mtCombo.render(); }
                    else    { val.setAttribute('data-required', '1'); }
                }
            }
            document.addEventListener('DOMContentLoaded', onCustRadiusToggle);
            </script>
            @endunless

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
            {{-- Tab Administrasi → tombol "Selanjutnya" (pindah ke Data Teknis).
                 Tombol Simpan hanya muncul di tab Data Teknis. --}}
            <button type="button" x-show="tab==='admin'"
                    @click="tab='teknis'; setTimeout(()=>{ try { map && map.invalidateSize(); } catch(e){} },100)"
                    class="inline-flex items-center gap-2 px-6 py-2.5 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700 transition-colors">
                Selanjutnya <i class="fas fa-arrow-right"></i>
            </button>
            <button type="submit" x-show="tab==='teknis'" x-cloak class="inline-flex items-center gap-2 px-6 py-2.5 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700 transition-colors">
                <i class="fas fa-save"></i> Simpan Pelanggan
            </button>
        </div>
    </form>

    @include('customers._required_modal')
</div>

{{-- Enhancer: jadikan dropdown native searchable (card Data OLT & Modem: Jenis OLT, Perangkat OLT, VLAN).
     Non-invasif — native select tetap ada (Alpine x-model/@change & opsi x-for tetap jalan). --}}
@include('partials.searchable-select')

@push('scripts')
@include('partials.combobox-core')
<script>
const _addonsList = @json($addonsList);
// Map reseller_id -> [package_id, ...] (via pivot reseller_packages)
const PACKAGE_PIVOT_MAP = @json($packagePivotMap ?? []);
const CUST_REGIONALS = @json($cbRegionals);
const CUST_ZONES     = @json($cbZones);
const CUST_PACKAGES  = @json($cbPackages);
const CUST_MIKROTIK  = @json($cbMikrotik ?? []);

function custRegionalValue() { return String(document.getElementById('cust_rg_value')?.value || ''); }

// Filter paket combobox sesuai reseller + regional terpilih.
// - Reseller kosong → paket admin (reseller_id NULL). Form ini ISP-only.
// - Regional dipilih → paket regional itu ATAU paket tanpa regional (free/official).
function custPackageFilter(p) {
    const resellerId = String(document.getElementById('f_reseller')?.value || '');
    const pivotIds = (PACKAGE_PIVOT_MAP[resellerId] || []).map(String);
    const pkgRid = String(p.reseller_id || '');
    let show;
    if (resellerId === '') {
        show = pkgRid === '';
    } else {
        show = pkgRid === resellerId || (pkgRid === '' && pivotIds.includes(String(p.value)));
    }
    if (show) {
        const reg = custRegionalValue();
        if (reg !== '') {
            const pr = String(p.regional_id || '');
            show = pr === reg || pr === '';
        }
    }
    return show;
}

// Tampilkan bertahap: Regional → (muncul) Zona → (muncul) Paket.
function custRegionalStepUpdate() {
    const zonaWrap  = document.getElementById('cust_zona_wrap');
    const paketWrap = document.getElementById('cust_paket_wrap');
    if (!zonaWrap || !paketWrap) return;

    const reg      = custRegionalValue();
    const zonaVal  = String(document.getElementById('cust_zn_value')?.value || '');
    const paketVal = String(document.getElementById('cust_pk_value')?.value || '');

    const showZona = !!reg || !!zonaVal || !!paketVal;
    zonaWrap.style.display = showZona ? '' : 'none';

    const showPaket = showZona && (!!zonaVal || !!paketVal);
    paketWrap.style.display = showPaket ? '' : 'none';
}

// Filter zona combobox: hanya zona yang persis se-regional dengan yang dipilih.
function custZoneFilter(z) {
    const reg = custRegionalValue();
    if (reg === '') return true;
    return String(z.regional_id || '') === reg;
}

document.addEventListener('DOMContentLoaded', () => {
    makeCombobox({
        prefix: 'cust_rg', placeholder: '-- Pilih Regional --', data: CUST_REGIONALS,
        onSelect: () => {
            window.cust_znCombo && window.cust_znCombo.refresh();
            window.cust_pkCombo && window.cust_pkCombo.refresh();
            custRegionalStepUpdate();
        },
    });
    makeCombobox({
        prefix: 'cust_zn', placeholder: '-- Pilih Zona --', data: CUST_ZONES, filterFn: custZoneFilter,
        onSelect: () => custRegionalStepUpdate(),
    });
    makeCombobox({
        prefix: 'cust_pk', placeholder: '-- Pilih Paket --', data: CUST_PACKAGES, filterFn: custPackageFilter,
        onSelect: () => custRegionalStepUpdate(),
    });
    makeCombobox({
        prefix: 'cust_mt', placeholder: '-- Pilih Mikrotik --', data: CUST_MIKROTIK,
    });
    custRegionalStepUpdate();
});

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

// ── Paste gambar dari clipboard (Foto KTP & Foto Rumah) ────────────────────
window._custPasteTarget = 'ktp_photo';
// Masukkan blob gambar ke input file (via DataTransfer) + trigger 'change' agar preview jalan.
function custAssignImage(inputId, blob) {
    const input = document.getElementById(inputId);
    if (!input || !blob) return;
    const ext  = ((blob.type || 'image/png').split('/')[1] || 'png').replace('jpeg', 'jpg');
    const file = new File([blob], inputId + '-paste-' + Date.now() + '.' + ext, { type: blob.type || 'image/png' });
    const dt   = new DataTransfer();
    dt.items.add(file);
    input.files = dt.files;
    input.dispatchEvent(new Event('change', { bubbles: true }));
}
// Tombol Paste: baca gambar dari clipboard (async clipboard API — butuh HTTPS/localhost).
async function custPasteImage(inputId) {
    window._custPasteTarget = inputId;
    if (!navigator.clipboard || !navigator.clipboard.read) {
        alert('Browser tidak mendukung tombol Paste. Klik area upload lalu tekan Ctrl+V, atau upload manual.');
        return;
    }
    try {
        const items = await navigator.clipboard.read();
        for (const item of items) {
            const type = item.types.find(t => t.startsWith('image/'));
            if (type) { custAssignImage(inputId, await item.getType(type)); return; }
        }
        alert('Tidak ada gambar di clipboard. Salin / screenshot gambar dulu, lalu klik Paste.');
    } catch (e) {
        alert('Gagal menempel gambar: ' + e.message + '\nPastikan situs HTTPS dan izin clipboard diaktifkan.');
    }
}
// Ctrl+V di mana saja → tempel ke kolom terakhir yang diklik (default Foto KTP).
document.addEventListener('paste', function (e) {
    const items = e.clipboardData && e.clipboardData.items;
    if (!items) return;
    for (const it of items) {
        if (it.type && it.type.startsWith('image/')) {
            const blob = it.getAsFile();
            if (blob) { custAssignImage(window._custPasteTarget || 'ktp_photo', blob); e.preventDefault(); }
            return;
        }
    }
});

const pppoeDomainDefault = '{{ $pppoe['domain'] }}';
const userInput     = document.getElementById('pppoe_username');
const passInput     = document.getElementById('pppoe_password');
const customerIdFld = document.getElementById('customer_id_field');

// Cek apakah PPPoE username sudah di-override manual (beda dengan default customer_id@domain).
function defaultPppoeFor(id) {
    return id ? (id + '@' + pppoeDomainDefault) : '';
}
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

// ID pelanggan bisa diedit admin → sinkronkan PPPoE (bila belum di-override manual).
customerIdFld.addEventListener('input', syncPppoeFromCustomerId);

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
    // URUTAN PENTING: pin lokasi asli (!3d!4d / q= / ll=) didahulukan. `@lat,lng`
    // adalah PUSAT VIEWPORT peta (bukan pin) → sering meleset beberapa meter, jadi
    // dijadikan fallback TERAKHIR agar posisi tidak bergeser.
    const patterns = [
        /!3d(-?\d+\.\d+)!4d(-?\d+\.\d+)/,          // pin lokasi asli (paling presisi)
        /[?&]q=(-?\d+\.\d+),(-?\d+\.\d+)/,         // ?q=lat,lng
        /[?&]ll=(-?\d+\.\d+),(-?\d+\.\d+)/,        // ?ll=lat,lng
        /\/search\/(-?\d+\.\d+),\+?(-?\d+\.\d+)/,  // /maps/search/lat,+lng
        /@(-?\d+\.\d+),(-?\d+\.\d+)/,              // @lat,lng = pusat viewport (fallback)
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
