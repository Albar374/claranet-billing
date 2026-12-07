@extends('layouts.app')
@section('title', 'Edit Pelanggan')
@section('breadcrumb')
@php $bcReseller = $kemitraanMode ?? (bool) $customer->reseller_id; @endphp
<a href="{{ $bcReseller ? route('kemitraan.customers') : route('customers.index') }}" class="text-gray-400 hover:text-gray-600">{{ $bcReseller ? 'Pelanggan Reseller' : 'Pelanggan' }}</a>
<span class="mx-2 text-gray-300">/</span>
<a href="{{ route($bcReseller ? 'customers_reseller.show' : 'customers.show', $customer) }}" class="text-gray-400 hover:text-gray-600">{{ $customer->name }}</a>
<span class="mx-2 text-gray-300">/</span>
<span class="text-gray-600">Edit</span>
@endsection

@section('content')
@php $kemitraanMode = $kemitraanMode ?? (bool) $customer->reseller_id; @endphp
<div class="max-w-4xl mx-auto" x-data="{ tab: 'admin' }">

    {{-- Ringkasan error validasi — selalu tampil di atas (field error bisa ada di tab yang tersembunyi). --}}
    @if($errors->any())
    <div class="mb-6 rounded-xl border border-red-200 bg-red-50 px-4 py-3">
        <p class="text-sm font-semibold text-red-700 flex items-center gap-2">
            <i class="fas fa-exclamation-circle"></i> Gagal menyimpan. Periksa {{ $errors->count() }} kesalahan berikut:
        </p>
        <ul class="mt-2 list-disc list-inside space-y-0.5 text-sm text-red-600">
            @foreach($errors->all() as $error)
            <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
    @endif

    @if(session('error'))
    <div class="mb-6 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
        <i class="fas fa-exclamation-circle mr-1"></i> {{ session('error') }}
    </div>
    @endif

    <div class="flex items-center justify-between mb-6">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Edit Pelanggan</h1>
            <p class="text-gray-500 text-sm mt-1">ID: <span class="font-mono font-medium">{{ $customer->customer_id }}</span></p>
        </div>
        <a href="{{ route($customer->reseller_id ? 'customers_reseller.show' : 'customers.show', $customer) }}" class="inline-flex items-center gap-2 px-4 py-2 bg-white text-gray-700 text-sm font-medium rounded-xl border border-gray-200 hover:bg-gray-50">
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

    <form id="edit-customer-form" method="POST" action="{{ route($kemitraanMode ? 'customers_reseller.update' : 'customers.update', $customer) }}" enctype="multipart/form-data" class="space-y-6">
        @csrf
        @method('PUT')
        {{-- Dual-DB: pertahankan konteks Perusahaan B saat submit, supaya validasi exists
             (package_id/zone_id/dll) & update berjalan di DB yang benar (mysql_b). --}}
        @if(app(\App\Services\CompanyContext::class)->isCompanyB())<input type="hidden" name="c" value="b">@endif

        <!-- ═══ TAB 1: DATA ADMINISTRASI ═══ -->
        <div x-show="tab==='admin'" class="space-y-6">

            <!-- Data Pribadi -->
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-6">
                <h3 class="text-base font-semibold text-gray-800 mb-5 flex items-center gap-2">
                    <i class="fas fa-user text-blue-500"></i> Data Pribadi
                </h3>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                    @unless($kemitraanMode)
                    <div class="md:col-span-2">
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">ID Pelanggan <span class="text-red-500">*</span></label>
                        <input type="text" name="customer_id" value="{{ old('customer_id', $customer->customer_id) }}" required maxlength="30"
                               class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-500 @error('customer_id') border-red-400 @enderror">
                        <p class="text-xs text-gray-400 mt-1">ID unik pelanggan. Ubah dengan hati-hati — dipakai sebagai referensi (mis. username PPPoE, nomor tagihan).</p>
                        @error('customer_id')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
                    </div>
                    @endunless
                    <div class="md:col-span-2">
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">Nama Lengkap <span class="text-red-500">*</span></label>
                        <input type="text" name="name" value="{{ old('name', $customer->name) }}" required
                               class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">Email</label>
                        <input type="email" name="email" value="{{ old('email', $customer->email) }}"
                               class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">No. WhatsApp</label>
                        <input type="text" name="whatsapp" value="{{ old('whatsapp', $customer->whatsapp) }}"
                               class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                        @error('whatsapp')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">No. KTP</label>
                        <input type="text" name="id_card" value="{{ old('id_card', $customer->id_card) }}"
                               class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                               placeholder="16 digit NIK">
                    </div>
                    <div class="md:col-span-2 grid grid-cols-1 md:grid-cols-2 gap-5">
                    <div>
                        <div class="flex items-center justify-between mb-1.5 gap-2">
                            <label class="block text-sm font-semibold text-gray-700">Upload Foto KTP</label>
                            <button type="button" onclick="custPasteImage('ktp_photo')" title="Tempel gambar dari clipboard"
                                    class="inline-flex items-center gap-1.5 px-2.5 py-1 text-xs font-medium rounded-lg bg-gray-100 text-gray-600 hover:bg-blue-50 hover:text-blue-600 shrink-0">
                                <i class="fas fa-paste"></i> Paste
                            </button>
                        </div>
                        <div id="ktp-drop-area" onclick="window._custPasteTarget='ktp_photo'" class="relative border-2 border-dashed border-gray-300 rounded-xl p-4 text-center cursor-pointer hover:border-blue-400 transition-colors">
                            <input type="file" name="ktp_photo" id="ktp_photo" accept="image/*"
                                   class="absolute inset-0 w-full h-full opacity-0 cursor-pointer">
                            @if($customer->ktp_photo)
                            <img id="ktp-preview" src="{{ secure_file_url($customer->ktp_photo) }}"
                                 alt="KTP" class="mx-auto rounded-lg object-contain" style="max-height:72px;max-width:180px;">
                            <p class="text-xs text-gray-400 mt-2">Klik untuk ganti foto KTP</p>
                            <label class="inline-flex items-center gap-1 mt-1 text-xs text-red-500 cursor-pointer hover:text-red-700">
                                <input type="checkbox" name="remove_ktp" value="1" class="w-3 h-3">
                                Hapus foto KTP
                            </label>
                            @else
                            <div id="ktp-placeholder">
                                <i class="fas fa-id-card text-gray-300 text-3xl mb-2 block"></i>
                                <p class="text-sm text-gray-400">Klik atau seret foto KTP ke sini</p>
                                <p class="text-xs text-gray-300 mt-1">JPG, PNG, WEBP • Maks 10MB • Dikompres otomatis</p>
                            </div>
                            <img id="ktp-preview-new" src="" alt="Preview KTP" class="hidden mx-auto rounded-lg object-contain" style="max-height:72px;max-width:180px;">
                            @endif
                        </div>
                    </div>
                    <div>
                        <div class="flex items-center justify-between mb-1.5 gap-2">
                            <label class="block text-sm font-semibold text-gray-700">Upload Foto Rumah</label>
                            <button type="button" onclick="custPasteImage('photo_house')" title="Tempel gambar dari clipboard"
                                    class="inline-flex items-center gap-1.5 px-2.5 py-1 text-xs font-medium rounded-lg bg-gray-100 text-gray-600 hover:bg-green-50 hover:text-green-600 shrink-0">
                                <i class="fas fa-paste"></i> Paste
                            </button>
                        </div>
                        <div id="house-drop-area" onclick="window._custPasteTarget='photo_house'" class="relative border-2 border-dashed border-gray-300 rounded-xl p-4 text-center cursor-pointer hover:border-green-400 transition-colors">
                            <input type="file" name="photo_house" id="photo_house" accept="image/*"
                                   class="absolute inset-0 w-full h-full opacity-0 cursor-pointer">
                            @if($customer->photo_house)
                            <img id="house-preview" src="{{ secure_file_url($customer->photo_house) }}"
                                 alt="Foto Rumah" class="mx-auto rounded-lg object-contain" style="max-height:72px;max-width:180px;">
                            <p class="text-xs text-gray-400 mt-2">Klik untuk ganti foto rumah</p>
                            <label class="inline-flex items-center gap-1 mt-1 text-xs text-red-500 cursor-pointer hover:text-red-700">
                                <input type="checkbox" name="remove_house" value="1" class="w-3 h-3">
                                Hapus foto rumah
                            </label>
                            @else
                            <div id="house-placeholder">
                                <i class="fas fa-house text-gray-300 text-3xl mb-2 block"></i>
                                <p class="text-sm text-gray-400">Klik atau seret foto rumah ke sini</p>
                                <p class="text-xs text-gray-300 mt-1">JPG, PNG, WEBP • Maks 10MB • Dikompres otomatis</p>
                            </div>
                            <img id="house-preview-new" src="" alt="Preview Rumah" class="hidden mx-auto rounded-lg object-contain" style="max-height:72px;max-width:180px;">
                            @endif
                        </div>
                    </div>
                    </div>
                    <div class="md:col-span-2">
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">Alamat <span class="text-red-500">*</span></label>
                        <textarea name="address" required rows="3"
                                  class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">{{ old('address', $customer->address) }}</textarea>
                    </div>
                    <div class="md:col-span-2">
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">Marketing / Sales <span class="text-gray-400 font-normal text-xs">(opsional)</span></label>
                        {{-- Combobox: pilih dari daftar user ATAU ketik nama manual bila tidak ada di daftar --}}
                        @php
                            $salesInitId   = old('sales_id', $customer->sales_id);
                            $salesInitName = old('sales_name', $customer->sales_display);
                        @endphp
                        <div x-data="{
                                open: false,
                                users: {{ Illuminate\Support\Js::from($salesUsers) }},
                                selectedId: '{{ $salesInitId }}',
                                query: {{ Illuminate\Support\Js::from($salesInitName) }},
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
                                       @focus="open = true" @click="open = true" @input="open = true; selectedId = ''"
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
                </div>
            </div>

            <!-- Data Langganan -->
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-6">
                <h3 class="text-base font-semibold text-gray-800 mb-5 flex items-center gap-2">
                    <i class="fas fa-box text-green-500"></i> Data Langganan
                </h3>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                    @php
                        // Filter paket sesuai reseller pelanggan ini:
                        // - Pelanggan tanpa reseller → hanya paket admin (reseller_id NULL).
                        // - Pelanggan reseller X → paket milik X + paket admin yang DILAMPIRKAN ke X
                        //   via pivot reseller_packages. (Untuk menambah pilihan paket admin ke reseller,
                        //   isi pivot reseller_packages reseller tsb.)
                        // Paket yang SEDANG dipakai pelanggan selalu ikut tampil agar tidak hilang.
                        $custResellerId   = $customer->reseller_id;
                        $allowedPivotIds  = $custResellerId ? ($packagePivotMap[$custResellerId] ?? []) : [];
                        $visiblePackages  = $packages->filter(function ($pkg) use ($custResellerId, $allowedPivotIds, $customer) {
                            if ($pkg->id == $customer->package_id) return true; // paket aktif selalu tampil
                            if (!$custResellerId) return is_null($pkg->reseller_id); // admin only
                            // Paket reseller sendiri + paket official admin + paket admin yang dilampirkan via pivot.
                            return $pkg->reseller_id == $custResellerId
                                || (is_null($pkg->reseller_id) && ($pkg->is_official || in_array($pkg->id, $allowedPivotIds)));
                        });
                        // Data combobox paket (searchable). Tag reseller/official/RADIUS ikut di label.
                        $radiusGroups = app(\App\Services\RadiusService::class)->groupNames();
                        $cbEditPackages = $visiblePackages->map(function ($pkg) use ($radiusGroups) {
                            $tag = $pkg->reseller_id ? ' · paket reseller' : ($pkg->is_official ? ' · official' : '');
                            if ($pkg->mikrotik_profile && in_array($pkg->mikrotik_profile, $radiusGroups, true)) $tag .= ' • RADIUS';
                            return [
                                'value'       => $pkg->id,
                                'label'       => $pkg->name . ' - Rp ' . number_format($pkg->price, 0, ',', '.') . '/bln' . $tag,
                                'regional_id' => $pkg->regional_id,
                            ];
                        })->values();
                    @endphp
                    {{-- Regional & Zona untuk pelanggan ISP → tampil DULU sebelum Paket.
                         Combobox searchable; zona terfilter sesuai regional yang dipilih.
                         Pelanggan reseller TIDAK pakai regional (zona biasa, di bawah Paket). --}}
                    @if(!$kemitraanMode)
                    @php
                        $cbRegionals = $regionals->map(fn($r) => ['value' => $r->id, 'label' => $r->name . ($r->code ? ' (' . $r->code . ')' : '')])->values();
                        $cbZones = $zones->whereNull('reseller_id')->map(fn($z) => ['value' => $z->id, 'label' => $z->name, 'regional_id' => $z->regional_id])->values();
                    @endphp
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">Regional</label>
                        @include('partials.combobox', ['prefix' => 'cust_rg', 'name' => 'regional_id', 'placeholder' => '-- Pilih Regional --', 'searchPlaceholder' => 'Cari regional…', 'value' => old('regional_id', $customer->regional_id), 'invalid' => $errors->has('regional_id')])
                        <p class="text-[11px] text-gray-400 mt-1">Zona menyesuaikan regional yang dipilih.</p>
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">Zona <span class="text-red-500">*</span></label>
                        @include('partials.combobox', ['prefix' => 'cust_zn', 'name' => 'zone_id', 'placeholder' => '-- Pilih Zona --', 'searchPlaceholder' => 'Cari zona…', 'value' => old('zone_id', $customer->zone_id), 'invalid' => $errors->has('zone_id')])
                    </div>
                    @endif

                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">Paket Internet <span class="text-red-500">*</span></label>
                        @include('partials.combobox', ['prefix' => 'edit_pk', 'name' => 'package_id', 'placeholder' => '-- Pilih Paket --', 'searchPlaceholder' => 'Cari paket…', 'value' => old('package_id', $customer->package_id), 'invalid' => $errors->has('package_id')])
                        @if($custResellerId)
                        <p class="text-[11px] text-gray-400 mt-1"><i class="fas fa-info-circle"></i> Daftar paket disesuaikan dengan reseller pelanggan ini.</p>
                        @endif
                    </div>
                    @include('features.branch._customer_select', ['customer' => $customer, 'wrap' => false]) {{-- MULTI CABANG --}}
                    {{-- Pelanggan reseller: zona biasa (tanpa regional), di bawah Paket. --}}
                    @if($kemitraanMode)
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">Zona <span class="text-red-500">*</span></label>
                        <select name="zone_id" class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                            <option value="">-- Pilih Zona --</option>
                            @foreach($zones as $zone)
                            <option value="{{ $zone->id }}" {{ old('zone_id', $customer->zone_id) == $zone->id ? 'selected' : '' }}>{{ $zone->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    @endif
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">Status <span class="text-red-500">*</span></label>
                        <select name="status" required class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                            @foreach(['active' => 'Aktif', 'inactive' => 'Off Permanen', 'off_sementara' => 'Off Sementara'] as $val => $label)
                            <option value="{{ $val }}" {{ old('status', $customer->status) === $val ? 'selected' : '' }}>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">Tanggal Tagihan (Hari ke-)</label>
                        <input type="number" name="billing_date" value="{{ old('billing_date', $customer->billing_date) }}" min="1" max="28"
                               class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">Tanggal Bergabung <span class="text-red-500">*</span></label>
                        <input type="date" name="join_date" value="{{ old('join_date', \Carbon\Carbon::parse($customer->join_date)->format('Y-m-d')) }}" required
                               class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">Jatuh Tempo Invoice (hari)</label>
                        <input type="number" name="invoice_due_days" value="{{ old('invoice_due_days', $customer->invoice_due_days) }}" min="1" max="60"
                               class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                               placeholder="Kosong = ikut pengaturan global ({{ setting('invoice_due_days', 10) }} hari)">
                        <p class="text-[11px] text-gray-400 mt-1"><i class="fas fa-info-circle"></i> Jumlah hari dari awal periode hingga jatuh tempo. Kosongkan untuk pakai default admin.</p>
                    </div>
                    <div class="md:col-span-2">
                        <label class="inline-flex items-center gap-2 cursor-pointer">
                            <input type="hidden" name="tax_enabled" value="0">
                            <input type="checkbox" name="tax_enabled" value="1" {{ old('tax_enabled', $customer->tax_enabled) ? 'checked' : '' }}
                                   class="w-4 h-4 text-blue-600 rounded border-gray-300 focus:ring-blue-500">
                            <span class="text-sm font-medium text-gray-700">
                                Aktifkan PPN <span class="text-xs text-gray-400 font-normal">(PPN {{ rtrim(rtrim(number_format((float) setting('tax_percent', 11), 2, '.', ''), '0'), '.') }}% akan ditambahkan ke total invoice, aktifkan jika harga paket belum termasuk PPN)</span>
                            </span>
                        </label>
                    </div>
                    @includeIf('features.tax-reports._customer-tax-fields', ['customer' => $customer]) {{-- LAPORAN PAJAK: NPWP/NITKU --}}
                </div>
            </div>

            <!-- Addons -->
            @if(isset($addons) && $addons->isNotEmpty())
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-6">
                <h3 class="text-base font-semibold text-gray-800 mb-4 flex items-center gap-2">
                    <i class="fas fa-puzzle-piece text-indigo-500"></i> Addons
                </h3>
                @php $initAddonIds = array_map('strval', old('addon_ids', $customer->addon_ids ?? [])); @endphp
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
                          placeholder="Catatan tambahan untuk pelanggan ini...">{{ old('notes', $customer->notes) }}</textarea>
            </div>

            <!-- ═══ Diskon Pelanggan (admin only) ═══════════════════════════════ -->
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-6 space-y-4">
                <h3 class="text-base font-semibold text-gray-800 flex items-center gap-2">
                    <i class="fas fa-gift text-pink-500"></i> Diskon Pelanggan
                </h3>
                <p class="text-xs text-gray-500 -mt-2">
                    Diskon otomatis ter-apply ke setiap invoice yang di-generate untuk pelanggan ini.
                    Kosongkan tipe diskon = tidak ada diskon.
                </p>

                @php
                    $discType   = old('discount_type', $customer->discount_type);
                    $discValue  = old('discount_value', $customer->discount_value);

                    // Decompose periode jadi (month, year) untuk dropdown.
                    // Format DB: YYYY-MM-01. Bisa nullable.
                    $discFromMo = old('discount_period_from_month', $customer->discount_period_from?->format('n'));
                    $discFromYr = old('discount_period_from_year',  $customer->discount_period_from?->format('Y'));
                    $discToMo   = old('discount_period_to_month',   $customer->discount_period_to?->format('n'));
                    $discToYr   = old('discount_period_to_year',    $customer->discount_period_to?->format('Y'));
                    $discNote   = old('discount_note', $customer->discount_note);

                    $bulanList = [
                        1 => 'Januari',   2 => 'Februari', 3 => 'Maret',   4 => 'April',
                        5 => 'Mei',       6 => 'Juni',     7 => 'Juli',    8 => 'Agustus',
                        9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
                    ];
                    $currentYear  = (int) now()->year;
                    $tahunList    = range($currentYear - 1, $currentYear + 5); // -1 s/d +5 tahun
                @endphp

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1.5">Tipe Diskon</label>
                        <select name="discount_type" id="discount_type"
                                class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-pink-500 bg-white">
                            <option value="">Tidak Aktif</option>
                            <option value="fixed"      @selected($discType === 'fixed')>Nominal (Rp)</option>
                            <option value="percentage" @selected($discType === 'percentage')>Persentase (%)</option>
                        </select>
                        <p class="text-[11px] text-gray-400 mt-1">Pilih "Tidak Aktif" + Simpan untuk mematikan diskon.</p>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1.5">Nilai Diskon</label>
                        <input type="number" name="discount_value" id="discount_value"
                               value="{{ $discValue }}" min="0" step="any" placeholder="0"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-pink-500"
                               >
                        @error('discount_value')<p class="text-[11px] text-red-600 mt-1">{{ $message }}</p>@enderror
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1.5">Berlaku Dari Bulan</label>
                        <div class="grid grid-cols-2 gap-2">
                            <select name="discount_period_from_month" id="discount_period_from_month"
                                    class="px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-pink-500 bg-white"
                                    >
                                <option value="">— Bulan —</option>
                                @foreach($bulanList as $num => $name)
                                    <option value="{{ $num }}" @selected((int)$discFromMo === $num)>{{ $name }}</option>
                                @endforeach
                            </select>
                            <select name="discount_period_from_year" id="discount_period_from_year"
                                    class="px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-pink-500 bg-white"
                                    >
                                <option value="">— Tahun —</option>
                                @foreach($tahunList as $yr)
                                    <option value="{{ $yr }}" @selected((int)$discFromYr === $yr)>{{ $yr }}</option>
                                @endforeach
                            </select>
                        </div>
                        <p class="text-[11px] text-gray-400 mt-1">Kosong = tanpa batas awal</p>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1.5">Berlaku Sampai Bulan</label>
                        <div class="grid grid-cols-2 gap-2">
                            <select name="discount_period_to_month" id="discount_period_to_month"
                                    class="px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-pink-500 bg-white"
                                    >
                                <option value="">— Bulan —</option>
                                @foreach($bulanList as $num => $name)
                                    <option value="{{ $num }}" @selected((int)$discToMo === $num)>{{ $name }}</option>
                                @endforeach
                            </select>
                            <select name="discount_period_to_year" id="discount_period_to_year"
                                    class="px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-pink-500 bg-white"
                                    >
                                <option value="">— Tahun —</option>
                                @foreach($tahunList as $yr)
                                    <option value="{{ $yr }}" @selected((int)$discToYr === $yr)>{{ $yr }}</option>
                                @endforeach
                            </select>
                        </div>
                        <p class="text-[11px] text-gray-400 mt-1">Kosong = selamanya</p>
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1.5">Catatan Diskon</label>
                    <input type="text" name="discount_note" maxlength="255"
                           value="{{ $discNote }}" placeholder="Mis. Promo loyal 2026"
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-pink-500"
                           id="discount_note_input">
                </div>

                @if($customer->discount_type)
                <div class="text-[11px] bg-pink-50 border border-pink-200 rounded-lg px-3 py-2">
                    @php
                        $status = $customer->discountStatus();
                        $badges = [
                            'active'    => ['🟢', 'AKTIF', 'text-emerald-700'],
                            'scheduled' => ['🟡', 'BELUM MULAI', 'text-amber-700'],
                            'expired'   => ['🔴', 'KADALUARSA', 'text-red-700'],
                        ];
                        $b = $badges[$status] ?? null;
                    @endphp
                    @if($b)
                        <strong class="{{ $b[2] }}">{{ $b[0] }} {{ $b[1] }}</strong> —
                        Diskon
                        @if($customer->discount_type === 'percentage')
                            {{ rtrim(rtrim(number_format($customer->discount_value, 2, ',', '.'), '0'), ',') }}%
                        @else
                            Rp {{ number_format($customer->discount_value, 0, ',', '.') }}
                        @endif
                        @if($customer->discount_period_from)
                            mulai {{ $customer->discount_period_from->isoFormat('MMMM YYYY') }}
                        @endif
                        @if($customer->discount_period_to)
                            sampai {{ $customer->discount_period_to->isoFormat('MMMM YYYY') }}
                        @endif
                    @endif
                </div>
                @endif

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
                        <input type="text" id="gmaps-url" name="maps_url" value="{{ old('maps_url', $customer->maps_url ?? '') }}"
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
                        <input type="text" name="latitude" id="latitude" value="{{ old('latitude', $customer->latitude) }}"
                            class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-500 @error('latitude') border-red-400 @enderror"
                            placeholder="-6.200000">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Longitude</label>
                        <input type="text" name="longitude" id="longitude" value="{{ old('longitude', $customer->longitude) }}"
                            class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-500 @error('longitude') border-red-400 @enderror"
                            placeholder="106.816666">
                    </div>
                </div>
            </div>

        </div>{{-- end tab admin --}}

        <!-- ═══ TAB 2: DATA TEKNIS ═══ -->
        @php
            $initConnType = old('connection_type', $customer->connection_type
                ?: ($customer->pppoe_username ? 'pppoe' : ($customer->ip_address ? 'static' : 'pppoe')));
        @endphp
        <div x-show="tab==='teknis'" class="space-y-6" x-data="{ connType: '{{ $initConnType }}' }">

            <!-- Tipe Koneksi -->
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-6">
                <h3 class="text-base font-semibold text-gray-800 mb-2 flex items-center gap-2">
                    <i class="fas fa-plug text-blue-500"></i> Tipe Koneksi Pelanggan
                </h3>
                <p class="text-xs text-gray-400 mb-4">Pilih cara koneksi: <strong>PPPoE</strong> (username/password) atau <strong>IP Static</strong> (IP tetap). Field di bawah menyesuaikan otomatis.</p>
                <div class="grid grid-cols-2 gap-3">
                    <label class="cursor-pointer">
                        <input type="radio" name="connection_type" value="pppoe" x-model="connType" class="sr-only peer">
                        <div class="border-2 border-gray-200 peer-checked:border-blue-500 peer-checked:bg-blue-50 rounded-xl p-4 transition-all">
                            <div class="flex items-center gap-3">
                                <div class="w-10 h-10 rounded-lg bg-purple-100 flex items-center justify-center"><i class="fas fa-key text-purple-600"></i></div>
                                <div><p class="text-sm font-semibold text-gray-800">PPPoE</p><p class="text-xs text-gray-500">Login username & password</p></div>
                            </div>
                        </div>
                    </label>
                    <label class="cursor-pointer">
                        <input type="radio" name="connection_type" value="static" x-model="connType" class="sr-only peer">
                        <div class="border-2 border-gray-200 peer-checked:border-blue-500 peer-checked:bg-blue-50 rounded-xl p-4 transition-all">
                            <div class="flex items-center gap-3">
                                <div class="w-10 h-10 rounded-lg bg-emerald-100 flex items-center justify-center"><i class="fas fa-network-wired text-emerald-600"></i></div>
                                <div><p class="text-sm font-semibold text-gray-800">IP Static</p><p class="text-xs text-gray-500">Pakai IP address tetap</p></div>
                            </div>
                        </div>
                    </label>
                </div>
                @error('connection_type')<p class="text-red-500 text-xs mt-2">{{ $message }}</p>@enderror
            </div>

            <!-- Koneksi PPPoE -->
            <div x-show="connType === 'pppoe'" x-cloak class="bg-white rounded-xl shadow-sm border border-gray-100 p-6">
                <h3 class="text-base font-semibold text-gray-800 mb-5 flex items-center gap-2">
                    <i class="fas fa-network-wired text-purple-500"></i> Data Koneksi PPPoE
                </h3>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">PPPoE Username</label>
                        <input type="text" name="pppoe_username" value="{{ old('pppoe_username', $customer->pppoe_username) }}"
                               class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 font-mono">
                        @error('pppoe_username')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">PPPoE Password</label>
                        <input type="text" name="pppoe_password" value="{{ old('pppoe_password', $customer->pppoe_password) }}"
                               class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 font-mono">
                    </div>
                </div>
            </div>

            <!-- IP Static -->
            <div x-show="connType === 'static'" x-cloak class="bg-white rounded-xl shadow-sm border border-gray-100 p-6">
                <h3 class="text-base font-semibold text-gray-800 mb-5 flex items-center gap-2">
                    <i class="fas fa-network-wired text-emerald-500"></i> Konfigurasi IP Static
                </h3>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">IP Address <span class="text-red-500">*</span></label>
                        <input type="text" name="ip_address" value="{{ old('ip_address', $customer->ip_address) }}" placeholder="192.168.1.10"
                               x-bind:required="connType === 'static'"
                               class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-emerald-500 font-mono">
                        @error('ip_address')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">Netmask</label>
                        <input type="text" name="netmask" value="{{ old('netmask', $customer->netmask) }}" placeholder="255.255.255.0"
                               class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-emerald-500 font-mono">
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">Gateway</label>
                        <input type="text" name="gateway" value="{{ old('gateway', $customer->gateway) }}" placeholder="192.168.1.1"
                               class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-emerald-500 font-mono">
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">DNS</label>
                        <input type="text" name="dns" value="{{ old('dns', $customer->dns) }}" placeholder="8.8.8.8, 1.1.1.1"
                               class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-emerald-500 font-mono">
                    </div>
                </div>
            </div>

            <!-- MikroTik (umum untuk kedua tipe) -->
            @if(setting('radius_global_mode', '0') === '1')
                {{-- Mode RADIUS Global: dropdown disembunyikan. Pertahankan device lama (legacy)
                     lewat hidden input agar tak hilang saat edit; pelanggan baru = kosong (RADIUS murni). --}}
                <input type="hidden" name="mikrotik_device_id" value="{{ old('mikrotik_device_id', $customer->mikrotik_device_id) }}">
            @else
            @php $editUseRadius = (bool) old('use_radius', $customer->use_radius); @endphp
            <!-- Pakai RADIUS → auth ke server RADIUS pusat, tak perlu pilih MikroTik -->
            <div class="bg-emerald-50 border border-emerald-200 rounded-xl p-4">
                <label class="flex items-start gap-2 cursor-pointer">
                    <input type="checkbox" name="use_radius" value="1" id="edit_use_radius" onchange="onEditRadiusToggle()"
                           class="w-4 h-4 mt-0.5 text-emerald-600 rounded" {{ $editUseRadius ? 'checked' : '' }}>
                    <span>
                        <span class="text-sm font-semibold text-emerald-700">Pakai RADIUS</span>
                        <span class="block text-[11px] text-emerald-600/80 mt-0.5">Centang jika pelanggan auth ke server RADIUS pusat. Tidak perlu memilih MikroTik — secret otomatis disinkron ke database RADIUS sesuai paket. Sesi PPPoE di-kick saat perubahan disimpan.</span>
                    </span>
                </label>
            </div>
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-6 {{ $editUseRadius ? 'hidden' : '' }}" id="edit_mikrotik_wrap">
                <h3 class="text-base font-semibold text-gray-800 mb-4 flex items-center gap-2">
                    <i class="fas fa-server text-blue-500"></i> Router MikroTik
                </h3>
                @php
                    $cbMikrotik = $mikrotikDevices->map(fn($mt) => ['value' => $mt->id, 'label' => $mt->name . ' (' . $mt->host . ')'])->values();
                @endphp
                @include('partials.combobox', ['prefix' => 'edit_mt', 'name' => 'mikrotik_device_id', 'placeholder' => '-- Pilih Mikrotik --', 'searchPlaceholder' => 'Cari Mikrotik…', 'value' => old('mikrotik_device_id', $customer->mikrotik_device_id)])
            </div>
            <script>
            function onEditRadiusToggle() {
                var on   = document.getElementById('edit_use_radius').checked;
                var wrap = document.getElementById('edit_mikrotik_wrap');
                var val  = document.getElementById('edit_mt_value');
                if (wrap) wrap.classList.toggle('hidden', on);
                if (on && val) { val.value = ''; if (window.edit_mtCombo && window.edit_mtCombo.render) window.edit_mtCombo.render(); }
            }
            document.addEventListener('DOMContentLoaded', onEditRadiusToggle);
            </script>
            @endif

            <!-- Data OLT & Modem -->
            @php
                $oltDevicesJson  = $oltDevices->map(fn($o) => ['id'=>$o->id,'name'=>$o->name,'type'=>$o->device_type])->values()->toJson();
                $currentOltType  = $customer->oltDevice?->device_type === 'lainnya' ? 'epon' : 'gpon';
                $initOltType     = old('olt_type', $currentOltType);
            @endphp
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-6"
                 x-data="{
                     oltType: '{{ $initOltType }}',
                     oltDeviceId: '{{ old('olt_device_id', $customer->olt_device_id) }}',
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
                        @include('customers._odp_select', ['selectedId' => old('odp_id', $customer->odp_id), 'odps' => $odps])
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
                            <option value="">-- Tidak Ada --</option>
                            <template x-for="o in filteredOlts" :key="o.id">
                                <option :value="o.id" :selected="oltDeviceId == o.id" x-text="o.name"></option>
                            </template>
                        </select>
                    </div>
                    <div x-show="oltType !== 'epon'">
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">Port</label>
                        <input type="text" name="olt_port" value="{{ old('olt_port', $customer->olt_port) }}"
                               class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 font-mono"
                               placeholder="1/1/1">
                    </div>
                    <div x-show="oltType !== 'epon'">
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">ONU ID</label>
                        <input type="text" name="olt_ont_id" value="{{ old('olt_ont_id', $customer->olt_ont_id) }}"
                               class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 font-mono"
                               placeholder="1">
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">S/N Modem</label>
                        <input type="text" name="modem_sn" value="{{ old('modem_sn', $customer->modem_sn) }}"
                               class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 font-mono"
                               placeholder="Serial number modem pelanggan">
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">VLAN</label>
                        <select name="vlan"
                                class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                            <option value="">— Tidak Diatur —</option>
                            @foreach($vlans as $vl)
                            <option value="{{ $vl->vlan_id }}" {{ (string) old('vlan', $customer->vlan) === (string) $vl->vlan_id ? 'selected' : '' }}>{{ $vl->vlan_id }}{{ $vl->name ? ' — ' . $vl->name : '' }}</option>
                            @endforeach
                        </select>
                        <p class="text-xs text-gray-400 mt-1">Opsional — kosongkan kalau pelanggan tidak butuh VLAN.</p>
                    </div>
                </div>
            </div>

        </div>{{-- end tab teknis --}}

    </form>{{-- end edit-customer-form --}}

    <!-- Submit buttons -->
    <div class="flex items-center justify-between mt-6">
        <form method="POST" action="{{ route($kemitraanMode ? 'customers_reseller.destroy' : 'customers.destroy', $customer) }}" onsubmit="return confirm('Hapus pelanggan ini secara permanen?')">
            @csrf
            @method('DELETE')
            @if(app(\App\Services\CompanyContext::class)->isCompanyB())<input type="hidden" name="c" value="b">@endif
            <button type="submit" class="inline-flex items-center gap-2 px-4 py-2.5 bg-red-50 text-red-600 text-sm font-medium rounded-xl hover:bg-red-100 transition-colors">
                <i class="fas fa-trash"></i> Hapus Pelanggan
            </button>
        </form>
        <div class="flex items-center gap-3">
            <a href="{{ route($customer->reseller_id ? 'customers_reseller.show' : 'customers.show', $customer) }}" class="px-6 py-2.5 bg-white text-gray-700 text-sm font-medium rounded-xl border border-gray-200 hover:bg-gray-50 transition-colors">
                Batal
            </a>
            {{-- Tab Administrasi → "Selanjutnya" (pindah ke Data Teknis); Simpan hanya di tab Data Teknis. --}}
            <button type="button" x-show="tab==='admin'"
                    @click="tab='teknis'; setTimeout(()=>{ try { map && map.invalidateSize(); } catch(e){} },100)"
                    class="inline-flex items-center gap-2 px-6 py-2.5 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700 transition-colors">
                Selanjutnya <i class="fas fa-arrow-right"></i>
            </button>
            {{-- Simpan saja: TIDAK menyentuh MikroTik --}}
            <button type="submit" form="edit-customer-form" name="sync_mikrotik" value="0" x-show="tab==='teknis'" x-cloak
                    class="inline-flex items-center gap-2 px-6 py-2.5 bg-white text-blue-700 border border-blue-600 text-sm font-medium rounded-xl hover:bg-blue-50 transition-colors">
                <i class="fas fa-save"></i> Simpan
            </button>
            {{-- Simpan + sinkron ke MikroTik sesuai status (off permanen=hapus, isolir=ISOLIR, aktif=profil paket) --}}
            <button type="submit" form="edit-customer-form" name="sync_mikrotik" value="1" x-show="tab==='teknis'" x-cloak
                    class="inline-flex items-center gap-2 px-6 py-2.5 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700 transition-colors">
                <i class="fas fa-rotate"></i> Simpan &amp; Sinkron ke MikroTik
            </button>
        </div>
    </div>
</div>

@push('scripts')
@include('partials.combobox-core')
<script>
// Paket searchable (ISP & reseller). Untuk ISP, paket terfilter regional:
// paket regional terpilih ATAU paket tanpa regional (free/official). Paket yang
// sedang dipakai pelanggan selalu tampil (sudah di-include di $visiblePackages).
const EDIT_PACKAGES = @json($cbEditPackages);
const EDIT_CUR_PKG  = '{{ $customer->package_id }}';
function editPackageFilter(p) {
    const rgEl = document.getElementById('cust_rg_value');     // hanya ada di mode ISP
    const reg  = rgEl ? String(rgEl.value || '') : '';
    if (reg === '') return true;                                // regional belum dipilih → tampilkan semua
    const pr = String(p.regional_id || '');
    // Paket harus se-regional (atau tanpa regional = free/official). Paket aktif TIDAK
    // di-bypass di sini: kalau regional pelanggan diganti ke regional lain, paket lama
    // yang beda-regional harus ikut dibersihkan oleh refresh() (cegah package_id nyangkut
    // beda regional → "Paket tidak sesuai regional pelanggan" saat simpan).
    return pr === reg || pr === '';
}
@if(!$kemitraanMode)
// Regional & Zona searchable (pelanggan ISP). Zona STRICT se-regional.
const EDIT_REGIONALS = @json($cbRegionals);
const EDIT_ZONES     = @json($cbZones);
function editZoneFilter(z) {
    const reg = String(document.getElementById('cust_rg_value')?.value || '');
    if (reg === '') return true;
    return String(z.regional_id || '') === reg;
}
@endif
// Router MikroTik searchable.
const EDIT_MIKROTIK = @json($cbMikrotik);
document.addEventListener('DOMContentLoaded', () => {
    @if(!$kemitraanMode)
    makeCombobox({ prefix: 'cust_rg', placeholder: '-- Pilih Regional --', data: EDIT_REGIONALS,
        onSelect: () => {
            window.cust_znCombo && window.cust_znCombo.refresh();
            window.edit_pkCombo && window.edit_pkCombo.refresh();
        } });
    makeCombobox({ prefix: 'cust_zn', placeholder: '-- Pilih Zona --', data: EDIT_ZONES, filterFn: editZoneFilter });
    @endif
    makeCombobox({ prefix: 'edit_pk', placeholder: '-- Pilih Paket --', data: EDIT_PACKAGES, filterFn: editPackageFilter });
    makeCombobox({ prefix: 'edit_mt', placeholder: '-- Pilih Mikrotik --', data: EDIT_MIKROTIK });
});
</script>
<script>
// Saat submit: kalau ada field wajib yang TIDAK valid dan kebetulan ada di tab tersembunyi,
// pindah ke tab tsb lalu fokuskan supaya pesan validasi browser muncul (bukan "save diam-diam").
(function () {
    const form = document.getElementById('edit-customer-form');
    if (!form) return;
    form.addEventListener('submit', function (e) {
        if (form.checkValidity()) return; // valid → biarkan submit
        const invalid = form.querySelector(':invalid');
        if (!invalid) return;
        const tabEl = invalid.closest('[x-show]');
        // Tentukan tab dari container x-show="tab==='xxx'"
        const m = tabEl && (tabEl.getAttribute('x-show') || '').match(/tab===?'(\w+)'/);
        if (m) {
            const tab = m[1];
            // Klik tombol tab yang sesuai (cari via atribut @click / x-on:click).
            document.querySelectorAll('button[type="button"]').forEach(function (b) {
                const click = b.getAttribute('@click') || b.getAttribute('x-on:click') || '';
                if (click.includes("tab='" + tab + "'")) b.click();
            });
        }
        setTimeout(() => { invalid.reportValidity(); invalid.focus(); }, 50);
    });
})();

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

// KTP preview for new upload
const ktpInput = document.getElementById('ktp_photo');
if (ktpInput) {
    ktpInput.addEventListener('change', function() {
        const file = this.files[0];
        if (!file) return;
        const reader = new FileReader();
        reader.onload = e => {
            const placeholder = document.getElementById('ktp-placeholder');
            if (placeholder) placeholder.classList.add('hidden');
            const previewId = document.getElementById('ktp-preview-new') ? 'ktp-preview-new' : 'ktp-preview';
            const img = document.getElementById(previewId);
            if (img) { img.src = e.target.result; img.classList.remove('hidden'); }
        };
        reader.readAsDataURL(file);
    });
}

// Foto Rumah preview for new upload
const houseInput = document.getElementById('photo_house');
if (houseInput) {
    houseInput.addEventListener('change', function() {
        const file = this.files[0];
        if (!file) return;
        const reader = new FileReader();
        reader.onload = e => {
            const placeholder = document.getElementById('house-placeholder');
            if (placeholder) placeholder.classList.add('hidden');
            const previewId = document.getElementById('house-preview-new') ? 'house-preview-new' : 'house-preview';
            const img = document.getElementById(previewId);
            if (img) { img.src = e.target.result; img.classList.remove('hidden'); }
        };
        reader.readAsDataURL(file);
    });
}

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
</script>
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"/>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
const initLat = {{ old('latitude', $customer->latitude ?: 'null') }};
const initLng = {{ old('longitude', $customer->longitude ?: 'null') }};
const map = L.map('map').setView(
    initLat && initLng ? [initLat, initLng] : [-2.5, 118.0],
    initLat && initLng ? 15 : 5
);
L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
    attribution: '© OpenStreetMap'
}).addTo(map);

let marker = null;
const latInput = document.getElementById('latitude');
const lngInput = document.getElementById('longitude');

function setMarker(lat, lng) {
    if (marker) marker.remove();
    marker = L.marker([lat, lng], {draggable: true}).addTo(map);
    marker.on('dragend', function(e) {
        const pos = e.target.getLatLng();
        latInput.value = pos.lat.toFixed(7);
        lngInput.value = pos.lng.toFixed(7);
    });
    latInput.value = lat.toFixed(7);
    lngInput.value = lng.toFixed(7);
}

map.on('click', function(e) {
    setMarker(e.latlng.lat, e.latlng.lng);
    map.setView(e.latlng, map.getZoom());
});

if (initLat && initLng) setMarker(initLat, initLng);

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

    // URUTAN PENTING: pin lokasi asli (!3d!4d / q= / ll=) didahulukan; `@lat,lng`
    // = pusat viewport (bukan pin) jadi fallback TERAKHIR agar posisi tak bergeser.
    const patterns = [
        /!3d(-?\d+\.\d+)!4d(-?\d+\.\d+)/,
        /[?&]q=(-?\d+\.\d+),(-?\d+\.\d+)/,
        /[?&]ll=(-?\d+\.\d+),(-?\d+\.\d+)/,
        /\/search\/(-?\d+\.\d+),\+?(-?\d+\.\d+)/,
        /@(-?\d+\.\d+),(-?\d+\.\d+)/,
    ];

    for (const re of patterns) {
        const m = url.match(re);
        if (m) { applyCoords(parseFloat(m[1]), parseFloat(m[2]), status); return; }
    }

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
<script>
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
</script>
@endpush
@endsection
