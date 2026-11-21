@extends('layouts.reseller-portal')
@section('title', $customer ? 'Edit Pelanggan' : 'Tambah Pelanggan')
@section('header', $customer ? 'Edit Pelanggan' : 'Tambah Pelanggan')

@push('styles')
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"/>
<style>
#cust-map { height: 300px; width: 100%; }
</style>
@endpush

@section('content')
<div class="space-y-5 max-w-3xl">

    <div>
        <a href="{{ $customer ? route('reseller.customers.show', $customer) : route('reseller.customers') }}" class="text-sm text-blue-600 hover:underline">
            <i class="fas fa-arrow-left mr-1"></i> Kembali
        </a>
        <h1 class="text-2xl font-bold text-gray-800 mt-2">{{ $customer ? 'Edit Data Pelanggan' : 'Tambah Pelanggan Baru' }}</h1>
        <p class="text-gray-500 text-sm mt-1">
            <i class="fas fa-info-circle text-blue-500"></i>
            Permintaan akan diteruskan ke admin untuk disetujui. Data baru aktif setelah admin menyetujui.
        </p>
    </div>

    @if($errors->any())
    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-sm">
        <strong>Periksa input berikut:</strong>
        <ul class="list-disc pl-5 mt-1">
            @foreach($errors->all() as $err)<li>{{ $err }}</li>@endforeach
        </ul>
    </div>
    @endif

    <form method="POST" enctype="multipart/form-data"
          action="{{ $customer ? route('reseller.customers.update', $customer) : route('reseller.customers.store') }}"
          class="space-y-5">
        @csrf
        @if($customer) @method('PUT') @endif

        {{-- Data Pribadi --}}
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm">
            <div class="px-5 py-3 border-b border-gray-100">
                <h3 class="text-sm font-semibold text-gray-800"><i class="fas fa-user mr-2 text-blue-500"></i>Data Pribadi</h3>
            </div>
            <div class="p-5 grid grid-cols-1 md:grid-cols-2 gap-4">
                <div class="md:col-span-2">
                    <label class="block text-xs font-medium text-gray-600 mb-1">Nama Lengkap <span class="text-red-500">*</span></label>
                    <input type="text" name="name" required value="{{ old('name', $customer?->name) }}" maxlength="150"
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">WhatsApp <span class="text-red-500">*</span></label>
                    <input type="text" name="whatsapp" required value="{{ old('whatsapp', $customer?->whatsapp) }}" maxlength="20" placeholder="08xxxxxxxxxx"
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Email</label>
                    <input type="email" name="email" value="{{ old('email', $customer?->email) }}"
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div class="md:col-span-2">
                    <label class="block text-xs font-medium text-gray-600 mb-1">No. KTP</label>
                    <input type="text" name="id_card" value="{{ old('id_card', $customer?->id_card) }}" maxlength="30"
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div class="md:col-span-2">
                    <label class="block text-xs font-medium text-gray-600 mb-1">Alamat <span class="text-red-500">*</span></label>
                    <textarea name="address" rows="2" required class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">{{ old('address', $customer?->address) }}</textarea>
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Zona</label>
                    <select name="zone_id" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                        <option value="">— Pilih Zona —</option>
                        @foreach($zones as $z)
                        <option value="{{ $z->id }}" @selected(old('zone_id', $customer?->zone_id) == $z->id)>{{ $z->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">ODP <span class="text-gray-400">(opsional)</span></label>
                    <select name="odp_id" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                        <option value="">— Pilih ODP —</option>
                        @foreach($odps ?? [] as $odp)
                        <option value="{{ $odp->id }}" @selected(old('odp_id', $customer?->odp_id) == $odp->id)>{{ $odp->name }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
        </div>

        {{-- Foto --}}
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm">
            <div class="px-5 py-3 border-b border-gray-100">
                <h3 class="text-sm font-semibold text-gray-800"><i class="fas fa-camera mr-2 text-purple-500"></i>Foto</h3>
            </div>
            <div class="p-5 grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Foto KTP <span class="text-gray-400">(max 10MB)</span></label>
                    <input type="file" name="ktp_photo" accept="image/*" id="ktp-input" class="hidden"
                           onchange="custPreviewImg('ktp', this)">
                    <div onclick="document.getElementById('ktp-input').click()"
                         class="relative cursor-pointer rounded-xl border-2 border-dashed border-gray-200 hover:border-blue-400 hover:bg-blue-50 transition-colors group flex items-center gap-3 px-4 py-3 min-h-[72px]">
                        <div id="ktp-placeholder" class="flex items-center gap-3 {{ $customer?->ktp_photo ? 'hidden' : '' }}">
                            <div class="w-8 h-8 rounded-full bg-gray-100 group-hover:bg-blue-100 flex items-center justify-center flex-shrink-0">
                                <i class="fas fa-id-card text-gray-400 group-hover:text-blue-500 text-sm"></i>
                            </div>
                            <div>
                                <p class="text-sm font-medium text-gray-600 group-hover:text-blue-600">Klik untuk upload foto KTP</p>
                                <p class="text-xs text-gray-400">JPG, PNG, WebP • maks. 10MB</p>
                            </div>
                        </div>
                        <div id="ktp-preview-wrap" class="{{ $customer?->ktp_photo ? 'flex' : 'hidden' }} items-center gap-3 w-full">
                            <img id="ktp-preview" src="{{ $customer?->ktp_photo ? asset('storage/'.$customer->ktp_photo) : '' }}" alt="KTP"
                                 class="h-14 w-auto object-contain rounded-md border border-gray-200 flex-shrink-0">
                            <span class="text-sm text-gray-500 group-hover:text-blue-600"><i class="fas fa-camera mr-1"></i> Klik untuk ganti</span>
                        </div>
                    </div>
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Foto Rumah <span class="text-gray-400">(max 5MB)</span></label>
                    <input type="file" name="photo_house" accept="image/*" id="house-input" class="hidden"
                           onchange="custPreviewImg('house', this)">
                    <div onclick="document.getElementById('house-input').click()"
                         class="relative cursor-pointer rounded-xl border-2 border-dashed border-gray-200 hover:border-orange-400 hover:bg-orange-50 transition-colors group flex items-center gap-3 px-4 py-3 min-h-[72px]">
                        <div id="house-placeholder" class="flex items-center gap-3 {{ $customer?->photo_house ? 'hidden' : '' }}">
                            <div class="w-8 h-8 rounded-full bg-gray-100 group-hover:bg-orange-100 flex items-center justify-center flex-shrink-0">
                                <i class="fas fa-house text-gray-400 group-hover:text-orange-500 text-sm"></i>
                            </div>
                            <div>
                                <p class="text-sm font-medium text-gray-600 group-hover:text-orange-600">Klik untuk upload foto rumah</p>
                                <p class="text-xs text-gray-400">JPG, PNG, WebP • maks. 5MB</p>
                            </div>
                        </div>
                        <div id="house-preview-wrap" class="{{ $customer?->photo_house ? 'flex' : 'hidden' }} items-center gap-3 w-full">
                            <img id="house-preview" src="{{ $customer?->photo_house ? asset('storage/'.$customer->photo_house) : '' }}" alt="Rumah"
                                 class="h-14 w-auto object-contain rounded-md border border-gray-200 flex-shrink-0">
                            <span class="text-sm text-gray-500 group-hover:text-orange-600"><i class="fas fa-camera mr-1"></i> Klik untuk ganti</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- Paket & Tagihan --}}
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm">
            <div class="px-5 py-3 border-b border-gray-100">
                <h3 class="text-sm font-semibold text-gray-800"><i class="fas fa-box mr-2 text-emerald-500"></i>Paket &amp; Tagihan</h3>
            </div>
            <div class="p-5 grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Paket Internet <span class="text-red-500">*</span></label>
                    <select name="package_id" required class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                        <option value="">— Pilih Paket —</option>
                        @foreach($packages as $p)
                            @php
                                $tag = $p->reseller_id ? '[Paket Saya] ' : ($p->is_official ? '[Official] ' : '[Resmi] ');
                                $pLabel = $tag . $p->name . ' — Rp ' . number_format($p->price, 0, ',', '.');
                                if ($p->speed_limit) $pLabel .= ' · ' . $p->speed_limit;
                            @endphp
                            <option value="{{ $p->id }}" @selected(old('package_id', $customer?->package_id) == $p->id)>{{ $pLabel }}</option>
                        @endforeach
                    </select>
                </div>
                @if(!$customer)
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Tanggal Tagihan <span class="text-red-500">*</span></label>
                    <input type="number" name="billing_date" min="1" max="28" required value="{{ old('billing_date', 1) }}"
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Tanggal Bergabung <span class="text-red-500">*</span></label>
                    <input type="date" name="join_date" required value="{{ old('join_date', now()->toDateString()) }}"
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                @endif
                {{-- PPN dikontrol oleh admin di portal admin — disembunyikan di portal reseller --}}
                @if(!$customer)
                @if($addons->isNotEmpty())
                <div class="md:col-span-2">
                    <label class="block text-xs font-medium text-gray-600 mb-1.5">Addon Tambahan</label>
                    <div class="space-y-1.5 max-h-40 overflow-y-auto p-2 border border-gray-200 rounded-lg bg-gray-50">
                        @php $selectedAddons = old('addon_ids', []); @endphp
                        @foreach($addons as $a)
                        <label class="flex items-center gap-2 px-2 py-1 hover:bg-white rounded cursor-pointer">
                            <input type="checkbox" name="addon_ids[]" value="{{ $a->id }}" @checked(in_array($a->id, $selectedAddons))>
                            <span class="text-sm flex-1">{{ $a->name }}</span>
                            <span class="text-xs text-gray-500">Rp {{ number_format($a->price, 0, ',', '.') }}</span>
                        </label>
                        @endforeach
                    </div>
                </div>
                @endif
                @endif
            </div>
        </div>

        {{-- Lokasi Instalasi --}}
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm">
            <div class="px-5 py-3 border-b border-gray-100">
                <h3 class="text-sm font-semibold text-gray-800"><i class="fas fa-map-marker-alt mr-2 text-red-500"></i>Lokasi Instalasi</h3>
            </div>
            <div class="p-5 space-y-3">

                {{-- Mode toggle --}}
                <div class="flex rounded-lg border border-gray-200 overflow-hidden w-fit text-sm">
                    <button type="button" id="btn-mode-search" onclick="custSetMapMode('search')"
                            class="px-4 py-1.5 font-medium transition-colors bg-blue-600 text-white">
                        <i class="fas fa-search mr-1"></i> Cari Alamat
                    </button>
                    <button type="button" id="btn-mode-gmaps" onclick="custSetMapMode('gmaps')"
                            class="px-4 py-1.5 font-medium transition-colors bg-white text-gray-600 hover:bg-gray-50">
                        <i class="fab fa-google mr-1"></i> Link Google Maps
                    </button>
                </div>

                {{-- Panel cari alamat --}}
                <div id="cust-panel-search" class="flex gap-2">
                    <input type="text" id="cust-search-input" placeholder="Ketik nama tempat atau alamat…"
                           class="flex-1 px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                    <button type="button" onclick="custSearchLocation()"
                            class="px-3 py-2 bg-blue-600 text-white text-sm rounded-lg hover:bg-blue-700">
                        <i class="fas fa-search"></i>
                    </button>
                </div>

                {{-- Panel Google Maps --}}
                <div id="cust-panel-gmaps" class="hidden">
                    <div class="flex gap-2">
                        <input type="text" id="cust-gmaps-url" name="maps_url" value="{{ old('maps_url', $customer?->maps_url) }}" placeholder="Tempel link Google Maps di sini…"
                               class="flex-1 px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                        <button type="button" onclick="custParseGmaps()"
                                class="px-3 py-2 bg-red-600 text-white text-sm rounded-lg hover:bg-red-700 whitespace-nowrap">
                            <i class="fab fa-google mr-1"></i> Gunakan
                        </button>
                    </div>
                    <p id="cust-gmaps-status" class="text-xs mt-1.5 hidden"></p>
                </div>

                {{-- Map --}}
                <div id="cust-map" class="rounded-xl border border-gray-200"></div>

                {{-- Lat / Lng --}}
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Latitude</label>
                        <input type="text" name="latitude" id="cust-latitude"
                               value="{{ old('latitude', $customer?->latitude) }}"
                               placeholder="-6.200000"
                               oninput="custLatLngChanged()"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Longitude</label>
                        <input type="text" name="longitude" id="cust-longitude"
                               value="{{ old('longitude', $customer?->longitude) }}"
                               placeholder="106.816666"
                               oninput="custLatLngChanged()"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                </div>
            </div>
        </div>

        {{-- Data Teknis (PPPoE / Static IP) --}}
        @php
            $initConnType = old('connection_type', $customer?->connection_type ?: ($customer?->pppoe_username ? 'pppoe' : ($customer?->ip_address ? 'static' : 'pppoe')));
            $fullUser     = old('pppoe_username', $customer?->pppoe_username ?? ($pppoe['username'] ?? ''));
        @endphp
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm" x-data="{ connType: '{{ $initConnType }}' }">
            <div class="px-5 py-3 border-b border-gray-100">
                <h3 class="text-sm font-semibold text-gray-800"><i class="fas fa-network-wired mr-2 text-purple-500"></i>Data Teknis</h3>
            </div>
            <div class="p-5 space-y-4">
                {{-- Jenis Koneksi --}}
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1.5">Jenis Koneksi <span class="text-red-500">*</span></label>
                    <div class="grid grid-cols-2 gap-2">
                        <label class="flex items-center gap-2 px-3 py-2 border rounded-lg cursor-pointer transition-colors"
                               :class="connType === 'pppoe' ? 'border-blue-500 bg-blue-50' : 'border-gray-200 hover:bg-gray-50'">
                            <input type="radio" name="connection_type" value="pppoe" x-model="connType" class="text-blue-600">
                            <span class="text-xs font-semibold text-gray-800"><i class="fas fa-key text-blue-500 text-[10px] mr-1"></i> PPPoE</span>
                        </label>
                        <label class="flex items-center gap-2 px-3 py-2 border rounded-lg cursor-pointer transition-colors"
                               :class="connType === 'static' ? 'border-purple-500 bg-purple-50' : 'border-gray-200 hover:bg-gray-50'">
                            <input type="radio" name="connection_type" value="static" x-model="connType" class="text-purple-600">
                            <span class="text-xs font-semibold text-gray-800"><i class="fas fa-fingerprint text-purple-500 text-[10px] mr-1"></i> Static IP</span>
                        </label>
                    </div>
                </div>

                {{-- Perangkat MikroTik --}}
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1.5">Perangkat MikroTik</label>
                    <select name="mikrotik_device_id" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                        <option value="">— Tidak ada —</option>
                        @foreach($mikrotikDevices ?? [] as $mt)
                        <option value="{{ $mt->id }}" @selected(old('mikrotik_device_id', $customer?->mikrotik_device_id) == $mt->id)>{{ $mt->name }} @if($mt->host) ({{ $mt->host }}) @endif</option>
                        @endforeach
                    </select>
                </div>

                {{-- PPPoE fields --}}
                <div x-show="connType === 'pppoe'" x-cloak class="grid grid-cols-1 md:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold text-gray-600 mb-1.5">PPPoE Username</label>
                        <input type="text" name="pppoe_username" value="{{ $fullUser }}" placeholder="user@{{ $pppoe['domain'] ?? 'domain.net' }}"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-500">
                        <p class="text-[10px] text-gray-400 mt-1">Format: <code>user@domain</code>. Default = {{ ($customer?->customer_id ?? '').'@'.($pppoe['domain'] ?? '') }}</p>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-600 mb-1.5">PPPoE Password</label>
                        <input type="text" name="pppoe_password" value="{{ old('pppoe_password', $customer?->pppoe_password) }}" placeholder="password"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                </div>

                {{-- Static IP fields --}}
                <div x-show="connType === 'static'" x-cloak class="grid grid-cols-1 md:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold text-gray-600 mb-1.5">IP Address</label>
                        <input type="text" name="ip_address" value="{{ old('ip_address', $customer?->ip_address) }}" placeholder="192.168.1.10"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-purple-500">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-600 mb-1.5">Netmask</label>
                        <input type="text" name="netmask" value="{{ old('netmask', $customer?->netmask) }}" placeholder="255.255.255.0"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-purple-500">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-600 mb-1.5">Gateway</label>
                        <input type="text" name="gateway" value="{{ old('gateway', $customer?->gateway) }}" placeholder="192.168.1.1"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-purple-500">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-600 mb-1.5">DNS</label>
                        <input type="text" name="dns" value="{{ old('dns', $customer?->dns) }}" placeholder="8.8.8.8, 1.1.1.1"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-purple-500">
                    </div>
                </div>
            </div>
        </div>

        {{-- Catatan --}}
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm">
            <div class="px-5 py-3 border-b border-gray-100">
                <h3 class="text-sm font-semibold text-gray-800"><i class="fas fa-note-sticky mr-2 text-gray-500"></i>Catatan</h3>
            </div>
            <div class="p-5 space-y-3">
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Catatan Pelanggan</label>
                    <textarea name="notes" rows="2" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">{{ old('notes', $customer?->notes) }}</textarea>
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Catatan untuk Admin <span class="text-gray-400">(opsional)</span></label>
                    <textarea name="admin_notes" rows="2" placeholder="Mis. urgensi atau alasan request" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">{{ old('admin_notes') }}</textarea>
                </div>
            </div>
        </div>

        <div class="flex justify-end gap-2">
            <a href="{{ $customer ? route('reseller.customers.show', $customer) : route('reseller.customers') }}"
               class="px-4 py-2 bg-gray-100 text-gray-700 text-sm rounded-lg hover:bg-gray-200">Batal</a>
            <button type="submit" class="px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-lg hover:bg-blue-700">
                <i class="fas fa-paper-plane mr-1"></i> Kirim Permintaan
            </button>
        </div>
    </form>

</div>
@endsection

@push('scripts')
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
// ── Foto preview (KTP / rumah) ────────────────────────────────────────────────
function custPreviewImg(key, input) {
    const file = input.files[0];
    if (!file) return;
    const reader = new FileReader();
    reader.onload = e => {
        document.getElementById(key + '-placeholder').classList.add('hidden');
        const wrap = document.getElementById(key + '-preview-wrap');
        wrap.classList.remove('hidden');
        wrap.classList.add('flex');
        document.getElementById(key + '-preview').src = e.target.result;
    };
    reader.readAsDataURL(file);
}

// ── Leaflet map ───────────────────────────────────────────────────────────────
const custLatInput = document.getElementById('cust-latitude');
const custLngInput = document.getElementById('cust-longitude');
const custInitLat  = parseFloat(custLatInput.value) || null;
const custInitLng  = parseFloat(custLngInput.value) || null;

const custMap = L.map('cust-map').setView(
    custInitLat ? [custInitLat, custInitLng] : [-2.5, 118.0],
    custInitLat ? 15 : 5
);
L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
    attribution: '© OpenStreetMap', maxZoom: 19
}).addTo(custMap);

let custMarker = null;

function custSetMarker(lat, lng, updateInputs = true) {
    if (custMarker) {
        custMarker.setLatLng([lat, lng]);
    } else {
        custMarker = L.marker([lat, lng], { draggable: true }).addTo(custMap);
        custMarker.on('dragend', function(e) {
            const pos = e.target.getLatLng();
            custLatInput.value = pos.lat.toFixed(7);
            custLngInput.value = pos.lng.toFixed(7);
        });
    }
    if (updateInputs) {
        custLatInput.value = lat.toFixed(7);
        custLngInput.value = lng.toFixed(7);
        custMap.setView([lat, lng], custMap.getZoom() < 14 ? 15 : custMap.getZoom());
    }
}

custMap.on('click', function(e) { custSetMarker(e.latlng.lat, e.latlng.lng); });

if (custInitLat) custSetMarker(custInitLat, custInitLng, false);

// ── Input manual lat/lng ───────────────────────────────────────────────────────
function custLatLngChanged() {
    const lat = parseFloat(custLatInput.value);
    const lng = parseFloat(custLngInput.value);
    if (!isNaN(lat) && !isNaN(lng)) custSetMarker(lat, lng, false);
}

// ── Mode toggle ───────────────────────────────────────────────────────────────
function custSetMapMode(mode) {
    const ps = document.getElementById('cust-panel-search');
    const pg = document.getElementById('cust-panel-gmaps');
    const bs = document.getElementById('btn-mode-search');
    const bg = document.getElementById('btn-mode-gmaps');
    if (mode === 'search') {
        ps.classList.remove('hidden'); pg.classList.add('hidden');
        bs.className = 'px-4 py-1.5 font-medium transition-colors bg-blue-600 text-white';
        bg.className = 'px-4 py-1.5 font-medium transition-colors bg-white text-gray-600 hover:bg-gray-50';
    } else {
        ps.classList.add('hidden'); pg.classList.remove('hidden');
        bg.className = 'px-4 py-1.5 font-medium transition-colors bg-red-600 text-white';
        bs.className = 'px-4 py-1.5 font-medium transition-colors bg-white text-gray-600 hover:bg-gray-50';
    }
}

// ── Cari alamat (Nominatim) ───────────────────────────────────────────────────
function custSearchLocation() {
    const q = document.getElementById('cust-search-input').value.trim();
    if (!q) return;
    fetch(`https://nominatim.openstreetmap.org/search?format=json&q=${encodeURIComponent(q)}&limit=1`)
        .then(r => r.json()).then(data => {
            if (!data.length) { alert('Lokasi tidak ditemukan'); return; }
            custSetMarker(parseFloat(data[0].lat), parseFloat(data[0].lon));
        });
}

document.getElementById('cust-search-input').addEventListener('keydown', e => {
    if (e.key === 'Enter') { e.preventDefault(); custSearchLocation(); }
});

// ── Parse Google Maps URL ─────────────────────────────────────────────────────
function custParseGmaps() {
    const url    = document.getElementById('cust-gmaps-url').value.trim();
    const status = document.getElementById('cust-gmaps-status');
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
        if (m) {
            custSetMarker(parseFloat(m[1]), parseFloat(m[2]));
            status.textContent = `✓ Koordinat: ${parseFloat(m[1]).toFixed(6)}, ${parseFloat(m[2]).toFixed(6)}`;
            status.className = 'text-xs mt-1.5 text-green-600';
            return;
        }
    }

    status.textContent = 'Mengikuti link pendek…';
    fetch('/util/resolve-gmaps?url=' + encodeURIComponent(url))
        .then(r => r.json())
        .then(data => {
            if (data.lat && data.lng) {
                custSetMarker(data.lat, data.lng);
                status.textContent = `✓ Koordinat: ${parseFloat(data.lat).toFixed(6)}, ${parseFloat(data.lng).toFixed(6)}`;
                status.className = 'text-xs mt-1.5 text-green-600';
            } else {
                status.textContent = data.error || 'Koordinat tidak ditemukan.';
                status.className = 'text-xs mt-1.5 text-red-500';
            }
        })
        .catch(() => {
            status.textContent = 'Gagal memproses link.';
            status.className = 'text-xs mt-1.5 text-red-500';
        });
}

document.getElementById('cust-gmaps-url').addEventListener('keydown', e => {
    if (e.key === 'Enter') { e.preventDefault(); custParseGmaps(); }
});

</script>
@endpush
