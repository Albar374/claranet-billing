@extends('layouts.app')
@php $kemitraanMode = $kemitraanMode ?? false; @endphp
@section('title', 'Detail Pelanggan')
@section('breadcrumb')
@if($kemitraanMode)
<a href="{{ route('kemitraan.customers') }}" class="text-gray-400 hover:text-gray-600"><i class="fas fa-handshake mr-1"></i> Kemitraan</a>
<span class="mx-2 text-gray-300">/</span>
<a href="{{ route('kemitraan.customers') }}" class="text-gray-400 hover:text-gray-600">Pelanggan Reseller</a>
@else
<a href="{{ route('customers.index') }}" class="text-gray-400 hover:text-gray-600">Pelanggan</a>
@endif
<span class="mx-2 text-gray-300">/</span>
<span class="text-gray-600">{{ $customer->name }}</span>
@endsection

@section('content')
@php
    // Definisikan deteksi static/pppoe di atas supaya bisa dipakai di seluruh view (termasuk @push scripts)
    $isStatic = $customer->connection_type === 'static'
             || (empty($customer->pppoe_username) && !empty($customer->ip_address));
    $isPppoe  = !$isStatic && ($customer->connection_type === 'pppoe' || !empty($customer->pppoe_username));
    // Mode RADIUS: pelanggan ditandai use_radius ATAU device MikroTik-nya use_radius.
    // Saat RADIUS, koneksi diurus server RADIUS → card "Data Koneksi" (berbasis MikroTik) disembunyikan.
    $custRadius = ($customer->use_radius ?? false)
               || ($customer->mikrotikDevice && $customer->mikrotikDevice->use_radius);
@endphp
<div class="space-y-6">

    <!-- Header -->
    <div class="flex items-start justify-between flex-wrap gap-3">
        <div class="flex items-center gap-4">
            <div class="w-16 h-16 bg-blue-100 rounded-2xl flex items-center justify-center text-blue-600 font-bold text-2xl">
                {{ strtoupper(substr($customer->name, 0, 1)) }}
            </div>
            <div>
                <h1 class="text-2xl font-bold text-gray-800">{{ $customer->name }}</h1>
                <p class="text-gray-500 text-sm">ID: <span class="font-mono font-medium">{{ $customer->customer_id }}</span></p>
                <div class="mt-1.5 flex flex-wrap items-center gap-2">
                    @php
                        $statusLabel = match($customer->status) {
                            'active'       => 'Aktif',
                            'inactive'     => 'Off Permanen',
                            'off_sementara'=> 'Off Sementara',
                            default        => ucfirst($customer->status),
                        };
                        $statusClass = match($customer->status) {
                            'active'       => 'bg-green-100 text-green-700',
                            'inactive'     => 'bg-gray-200 text-gray-700',
                            'off_sementara'=> 'bg-purple-100 text-purple-700',
                            default        => 'bg-gray-100 text-gray-600',
                        };
                    @endphp
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium {{ $statusClass }}">{{ $statusLabel }}</span>
                    @if($customer->service_status === 'isolir')
                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-semibold bg-red-100 text-red-700">
                        <i class="fas fa-ban text-[9px]"></i> Isolir
                    </span>
                    @endif
                    {{-- SPEED BOOST: badge boost aktif --}}
                    @if(class_exists(\App\Support\Features\BoostView::class) && ($__boost = \App\Support\Features\BoostView::activeFor($customer)))
                    <a href="{{ \Illuminate\Support\Facades\Route::has('boosts.index') ? route('boosts.index') : '#' }}"
                       title="Speed Boost aktif s/d {{ \App\Support\Features\BoostView::date($__boost->ends_at)?->format('d/m/Y H:i') }}"
                       class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-semibold bg-orange-100 text-orange-700 hover:bg-orange-200">
                        <i class="fas fa-bolt text-[9px]"></i> Boost {{ \App\Support\Features\BoostView::speedLabel($__boost->boost) }} · sisa {{ \App\Support\Features\BoostView::remainingLabel($__boost) }}
                    </a>
                    @endif
                    @if($customer->inactive_scheduled_at)
                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-medium bg-orange-100 text-orange-700">
                        <i class="fas fa-clock text-[9px]"></i>
                        Inactive per {{ $customer->inactive_scheduled_at->format('d M Y') }}
                    </span>
                    @endif
                    @if($customer->temp_off_scheduled_at)
                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-medium bg-purple-100 text-purple-700">
                        <i class="fas fa-clock text-[9px]"></i>
                        ISOLIR per {{ $customer->temp_off_scheduled_at->format('d M Y') }}
                    </span>
                    @endif
                    @if($customer->join_date)
                    <span class="inline-flex items-center gap-1 text-xs text-gray-500">
                        <i class="fas fa-calendar-check text-green-500"></i>
                        Aktif sejak {{ \Carbon\Carbon::parse($customer->join_date)->format('d M Y') }}
                        <span class="text-gray-400">({{ \Carbon\Carbon::parse($customer->join_date)->diffForHumans(null, true, true, 2) }})</span>
                    </span>
                    @endif

                    {{-- Badge Status Diskon --}}
                    @if($customer->discount_type && $customer->discount_value)
                        @php
                            $dStatus = $customer->discountStatus();
                            $dCfg = match($dStatus) {
                                'active'    => ['bg-pink-100 text-pink-700',   'fa-gift',      'Diskon Aktif'],
                                'scheduled' => ['bg-amber-100 text-amber-700', 'fa-clock',     'Diskon Terjadwal'],
                                'expired'   => ['bg-gray-200 text-gray-600',   'fa-ban',       'Diskon Kadaluarsa'],
                                default     => null,
                            };
                            $dLabel = $customer->discount_type === 'percentage'
                                ? rtrim(rtrim(number_format($customer->discount_value, 2, ',', '.'), '0'), ',') . '%'
                                : 'Rp ' . number_format($customer->discount_value, 0, ',', '.');
                            $dRange = '';
                            if ($customer->discount_period_from) $dRange .= ' mulai ' . $customer->discount_period_from->isoFormat('MMM YYYY');
                            if ($customer->discount_period_to)   $dRange .= ' s/d ' . $customer->discount_period_to->isoFormat('MMM YYYY');
                        @endphp
                        @if($dCfg)
                        <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-medium {{ $dCfg[0] }}"
                              title="{{ $dCfg[2] }} — {{ $dLabel }}{{ $dRange }}">
                            <i class="fas {{ $dCfg[1] }} text-[9px]"></i>
                            {{ $dCfg[2] }} {{ $dLabel }}{{ $dRange }}
                        </span>
                        @endif
                    @endif
                </div>
            </div>
        </div>
        <div class="flex gap-2 flex-wrap items-center">
            @include('customers._incomplete-data', ['customer' => $customer])
            @php
                $__editUrl = route(($kemitraanMode ?? $customer->reseller_id) ? 'customers_reseller.edit' : 'customers.edit', $customer) . (app(\App\Services\CompanyContext::class)->isCompanyB() ? '?c=b' : '');
                $__aiUrl   = route('ai-assistant.index', ['q' => 'Analisa pelanggan ' . $customer->customer_id . ' (' . $customer->name . '): cek data pelanggan, status tagihan & tunggakan, serta kondisi teknis (MikroTik/koneksi), lalu berikan ringkasan kondisi dan saran perbaikan bila ada indikasi gangguan.']);
                $__tsvc = app(\App\Services\CustomerTransferService::class);
                $__u    = auth()->user();
                $__canTransfer = !($kemitraanMode ?? false) && !$customer->reseller_id
                    && $__tsvc->isEnabled() && $__u && ($__u->hasRole('Administrator') || $__u->isDeveloper());
            @endphp

            {{-- Satu tombol Aksi (dropdown) menampung semua tombol aksi pelanggan --}}
            <div class="relative" x-data="{ open: false }">
                <button @click="open = !open" type="button"
                        class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700 transition-colors">
                    <i class="fas fa-gear"></i> Aksi
                    <i class="fas fa-chevron-down text-xs transition-transform" :class="open && 'rotate-180'"></i>
                </button>
                <div x-show="open" x-cloak @click.outside="open = false" x-transition
                     class="absolute right-0 mt-2 w-64 bg-white rounded-xl shadow-lg border border-gray-100 py-1.5 z-50 max-h-[70vh] overflow-y-auto">

                    <a href="{{ route('invoices.create', ['customer_id' => $customer->id]) }}"
                       class="flex items-center gap-2.5 w-full px-4 py-2.5 text-sm text-gray-700 hover:bg-gray-50">
                        <i class="fas fa-receipt w-4 text-blue-500"></i> Buat Invoice
                    </a>
                    <a href="{{ $__editUrl }}" class="flex items-center gap-2.5 w-full px-4 py-2.5 text-sm text-gray-700 hover:bg-gray-50">
                        <i class="fas fa-edit w-4 text-gray-500"></i> Edit Pelanggan
                    </a>
                    <button type="button" onclick="document.getElementById('modal-portal-password').classList.remove('hidden')"
                            class="flex items-center gap-2.5 w-full px-4 py-2.5 text-sm text-gray-700 hover:bg-gray-50">
                        <i class="fas fa-key w-4 text-green-600"></i>
                        {{ $customer->portal_password ? 'Ubah Password Portal' : 'Set Password Portal' }}
                        @if($customer->portal_password)<i class="fas fa-check-circle text-green-500 text-xs ml-auto"></i>@endif
                    </button>
                    <a href="{{ $__aiUrl }}" class="flex items-center gap-2.5 w-full px-4 py-2.5 text-sm text-gray-700 hover:bg-gray-50">
                        <i class="fas fa-wand-magic-sparkles w-4 text-indigo-500"></i> Analisa AI
                    </a>

                    <div class="my-1 border-t border-gray-100"></div>

                    {{-- Isolir / status layanan --}}
                    @if($customer->service_status === 'isolir')
                    <form method="POST" action="{{ route('customers.activate', $customer) }}">
                        @csrf
                        <button type="submit" class="flex items-center gap-2.5 w-full px-4 py-2.5 text-sm text-green-700 hover:bg-green-50">
                            <i class="fas fa-check w-4"></i> Aktifkan Layanan
                        </button>
                    </form>
                    @elseif($customer->status === 'active')
                    <form method="POST" action="{{ route('customers.suspend', $customer) }}" onsubmit="return confirm('Isolir layanan pelanggan ini? (TANPA kirim notifikasi WhatsApp)')">
                        @csrf
                        <input type="hidden" name="send_wa" value="0">
                        <button type="submit" class="flex items-center gap-2.5 w-full px-4 py-2.5 text-sm text-orange-600 hover:bg-orange-50">
                            <i class="fas fa-ban w-4"></i> Isolir
                        </button>
                    </form>
                    <form method="POST" action="{{ route('customers.suspend', $customer) }}" onsubmit="return confirm('Isolir layanan pelanggan ini DAN kirim notifikasi WhatsApp penangguhan?')">
                        @csrf
                        <input type="hidden" name="send_wa" value="1">
                        <button type="submit" class="flex items-center gap-2.5 w-full px-4 py-2.5 text-sm text-orange-700 hover:bg-orange-50">
                            <i class="fab fa-whatsapp w-4"></i> Isolir &amp; Kirim Notifikasi
                        </button>
                    </form>
                    <button type="button" onclick="document.getElementById('modal-temp-off-show').classList.remove('hidden')"
                            class="flex items-center gap-2.5 w-full px-4 py-2.5 text-sm text-purple-600 hover:bg-purple-50">
                        <i class="fas fa-pause-circle w-4"></i> Off Sementara
                    </button>
                    @elseif($customer->status === 'off_sementara')
                    <form method="POST" action="{{ route('customers.unset-temporarily-off', $customer) }}">
                        @csrf
                        <button type="submit" class="flex items-center gap-2.5 w-full px-4 py-2.5 text-sm text-green-700 hover:bg-green-50">
                            <i class="fas fa-play-circle w-4"></i> Aktifkan dari Off Sementara
                        </button>
                    </form>
                    <form method="POST" action="{{ route('customers.set-inactive', $customer) }}" onsubmit="return confirm('Jadikan pelanggan {{ addslashes($customer->name) }} Off Permanen? PPPoE akan dihapus dari MikroTik.')">
                        @csrf
                        <button type="submit" class="flex items-center gap-2.5 w-full px-4 py-2.5 text-sm text-gray-700 hover:bg-gray-50">
                            <i class="fas fa-user-slash w-4"></i> Set Off Permanen
                        </button>
                    </form>
                    @elseif($customer->status === 'inactive')
                    <form method="POST" action="{{ route('customers.set-active', $customer) }}">
                        @csrf
                        <button type="submit" class="flex items-center gap-2.5 w-full px-4 py-2.5 text-sm text-green-700 hover:bg-green-50">
                            <i class="fas fa-check w-4"></i> Aktifkan Kembali
                        </button>
                    </form>
                    @endif

                    @if($__canTransfer)
                    @php $__unpaid = $__tsvc->unpaidCount($customer); $__label = $__tsvc->targetLabel($customer); @endphp
                    <div class="my-1 border-t border-gray-100"></div>
                    <form method="POST" action="{{ route('customers.transfer', $customer) }}"
                          onsubmit="return confirm('Pindahkan pelanggan {{ addslashes($customer->name) }} ke {{ $__label }} beserta SELURUH riwayat (tagihan, pembayaran, tiket)?{{ $__unpaid ? '\n\nPERINGATAN: pelanggan ini punya '.$__unpaid.' tagihan BELUM LUNAS.' : '' }}\n\nTindakan lintas-perusahaan ini sulit dibatalkan.')">
                        @csrf
                        <button type="submit" class="flex items-center gap-2.5 w-full px-4 py-2.5 text-sm text-teal-700 hover:bg-teal-50">
                            <i class="fas fa-right-left w-4"></i> Pindah ke {{ $__label }}
                        </button>
                    </form>
                    @endif
                </div>
            </div>
        </div>
    </div>

    @if(session('success'))
    <div class="px-4 py-2.5 bg-green-50 border border-green-200 text-green-700 text-sm rounded-xl">{{ session('success') }}</div>
    @endif
    @if(session('error'))
    <div class="px-4 py-2.5 bg-red-50 border border-red-200 text-red-700 text-sm rounded-xl">{{ session('error') }}</div>
    @endif

    {{-- Tab Navigation --}}
    <div class="border-b border-gray-200 overflow-x-auto">
        <nav class="flex gap-1 min-w-max" id="tab-nav">
            <button onclick="switchTab('informasi')" id="tab-btn-informasi"
                    class="tab-btn px-5 py-2.5 text-sm font-medium border-b-2 border-blue-600 text-blue-600 transition-colors">
                <i class="fas fa-user mr-1.5"></i> Informasi
            </button>
            <button onclick="switchTab('teknis')" id="tab-btn-teknis"
                    class="tab-btn px-5 py-2.5 text-sm font-medium border-b-2 border-transparent text-gray-500 hover:text-gray-700 transition-colors">
                <i class="fas fa-network-wired mr-1.5"></i> Data Teknis
            </button>
            <button onclick="switchTab('inventaris')" id="tab-btn-inventaris"
                    class="tab-btn px-5 py-2.5 text-sm font-medium border-b-2 border-transparent text-gray-500 hover:text-gray-700 transition-colors">
                <i class="fas fa-boxes-stacked mr-1.5"></i> Inventaris
            </button>
            <button onclick="switchTab('lapangan')" id="tab-btn-lapangan"
                    class="tab-btn px-5 py-2.5 text-sm font-medium border-b-2 border-transparent text-gray-500 hover:text-gray-700 transition-colors">
                <i class="fas fa-camera mr-1.5"></i> Data Lapangan
            </button>
            <button onclick="switchTab('tiket')" id="tab-btn-tiket"
                    class="tab-btn px-5 py-2.5 text-sm font-medium border-b-2 border-transparent text-gray-500 hover:text-gray-700 transition-colors">
                <i class="fas fa-ticket mr-1.5"></i> Tiket
            </button>
        </nav>
    </div>

    {{-- Tab: Informasi --}}
    <div id="tab-informasi" class="grid grid-cols-1 lg:grid-cols-3 gap-6">

        <!-- Left Column -->
        <div class="space-y-5">

            <!-- Info Pribadi -->
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5">
                <h3 class="font-semibold text-gray-800 mb-4 flex items-center gap-2">
                    <i class="fas fa-user text-blue-500"></i> Informasi Pribadi
                </h3>
                <div class="space-y-3">
                    <div class="flex justify-between text-sm">
                        <span class="text-gray-500">No. KTP / NIK</span>
                        <span class="text-gray-800 font-mono">{{ $customer->id_card ?: '-' }}</span>
                    </div>
                    <div class="flex justify-between text-sm">
                        <span class="text-gray-500">Email</span>
                        <span class="text-gray-800">{{ $customer->email ?? '-' }}</span>
                    </div>
                    <div class="flex justify-between text-sm">
                        <span class="text-gray-500">WhatsApp</span>
                        <span class="text-gray-800 font-medium">{{ $customer->whatsapp ?? '-' }}</span>
                    </div>
                    @php
                        // Foto KTP — upload baru disimpan di disk PUBLIC, akses via /storage/ktp/...
                        // (symlink). Kalau ada file legacy di disk PRIVATE, fallback ke /secure-file/...
                        $ktpUrl = null;
                        if ($customer->ktp_photo) {
                            $ktpUrl = \Storage::disk('public')->exists($customer->ktp_photo)
                                ? '/storage/' . $customer->ktp_photo
                                : secure_file_url($customer->ktp_photo);
                        }
                        // Foto rumah — utama dari customer.photo_house (public), fallback ke prospect.house_photo (private)
                        $houseUrl = null;
                        if ($customer->photo_house) {
                            $houseUrl = '/storage/' . $customer->photo_house;
                        } elseif ($installationTicket?->prospect?->house_photo) {
                            $houseUrl = $installationTicket->prospect->house_photo_url;
                        }
                    @endphp
                    <div class="flex justify-between items-center text-sm">
                        <span class="text-gray-500">Foto</span>
                        <div class="flex items-center gap-1.5 flex-wrap">
                            {{-- KTP --}}
                            @if($ktpUrl)
                            <button type="button" onclick="showPhoto('{{ $ktpUrl }}', 'Foto KTP', 'fa-id-card', 'text-blue-500')"
                                    class="inline-flex items-center gap-1 px-2.5 py-1 bg-blue-50 text-blue-600 rounded-lg text-xs hover:bg-blue-100 transition-colors">
                                <i class="fas fa-id-card"></i> KTP
                            </button>
                            @endif
                            <button type="button" onclick="openUploadPhoto('ktp')"
                                    class="inline-flex items-center gap-1 px-2 py-1 bg-blue-50 text-blue-600 rounded-lg text-xs hover:bg-blue-100 transition-colors"
                                    title="{{ $ktpUrl ? 'Ganti foto KTP' : 'Upload foto KTP' }}">
                                <i class="fas {{ $ktpUrl ? 'fa-camera-rotate' : 'fa-upload' }}"></i>
                            </button>

                            {{-- Rumah --}}
                            @if($houseUrl)
                            <button type="button" onclick="showPhoto('{{ $houseUrl }}', 'Foto Rumah', 'fa-house', 'text-orange-500')"
                                    class="inline-flex items-center gap-1 px-2.5 py-1 bg-orange-50 text-orange-600 rounded-lg text-xs hover:bg-orange-100 transition-colors">
                                <i class="fas fa-house"></i> Rumah
                            </button>
                            @endif
                            <button type="button" onclick="openUploadPhoto('house')"
                                    class="inline-flex items-center gap-1 px-2 py-1 bg-orange-50 text-orange-600 rounded-lg text-xs hover:bg-orange-100 transition-colors"
                                    title="{{ $houseUrl ? 'Ganti foto rumah' : 'Upload foto rumah' }}">
                                <i class="fas {{ $houseUrl ? 'fa-camera-rotate' : 'fa-upload' }}"></i>
                            </button>
                        </div>
                    </div>
                    <div class="pt-2 border-t border-gray-100">
                        <p class="text-gray-500 text-xs mb-1">Alamat</p>
                        <p class="text-gray-800 text-sm">{{ $customer->address }}</p>
                    </div>
                </div>
            </div>

            <!-- Lokasi Peta (preview + share link Google Maps) -->
            @php
                $custLat = $customer->latitude;
                $custLng = $customer->longitude;
                $hasCoord = $custLat !== null && $custLng !== null && $custLat !== '' && $custLng !== '';
                // Link share: UTAMAKAN link Google Maps asli yang di-paste (maps_url),
                // fallback ke link dari koordinat. Preview peta tetap dari koordinat.
                $gmapsLink = $customer->maps_share_url ?? '';
                $hasShare  = $gmapsLink !== '';
            @endphp
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5">
                <h3 class="font-semibold text-gray-800 mb-3 flex items-center gap-2">
                    <i class="fas fa-location-dot text-red-500"></i> Lokasi Peta
                </h3>
                @if($hasCoord || $hasShare)
                @if($hasCoord)
                <div id="cust-map" class="w-full h-56 rounded-xl border border-gray-200 overflow-hidden mb-3"
                     data-lat="{{ $custLat }}" data-lng="{{ $custLng }}" style="z-index:0"></div>
                @endif
                <div class="flex items-center justify-between gap-2 flex-wrap">
                    <span class="text-xs font-mono text-gray-500">
                        @if($hasCoord){{ number_format((float)$custLat, 6) }}, {{ number_format((float)$custLng, 6) }}@else Link Google Maps @endif
                        @if($customer->maps_url)<span class="ml-1 text-[10px] px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-600 border border-emerald-100">link asli</span>@endif
                    </span>
                    <div class="flex items-center gap-1.5">
                        <a href="{{ $gmapsLink }}" target="_blank" rel="noopener"
                           class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-lg bg-blue-50 text-blue-600 border border-blue-200 hover:bg-blue-100">
                            <i class="fas fa-map-location-dot"></i> Buka di Maps
                        </a>
                        <button type="button" onclick="copyMapsLink(this, @js($gmapsLink))"
                                class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-lg bg-gray-100 text-gray-700 border border-gray-200 hover:bg-gray-200">
                            <i class="fas fa-share-nodes"></i> Salin Link
                        </button>
                    </div>
                </div>
                @else
                <div class="flex flex-col items-center justify-center py-8 text-gray-400">
                    <i class="fas fa-map-location text-3xl mb-2"></i>
                    <p class="text-xs">Koordinat lokasi belum diatur.</p>
                    <a href="{{ route(($kemitraanMode ?? $customer->reseller_id) ? 'customers_reseller.edit' : 'customers.edit', $customer) }}{{ app(\App\Services\CompanyContext::class)->isCompanyB() ? '?c=b' : '' }}"
                       class="mt-2 text-xs text-blue-600 hover:underline">Atur lokasi lewat Edit Pelanggan</a>
                </div>
                @endif
            </div>

            <!-- Info Paket -->
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5">
                <h3 class="font-semibold text-gray-800 mb-4 flex items-center gap-2">
                    <i class="fas fa-box text-green-500"></i> Paket & Billing
                </h3>
                @if($customer->package)
                @php
                    $packagePrice = (float) $customer->package->price;
                    $addonsTotal  = $customerAddons->sum(fn($a) => (float) $a->price);
                    $grandTotal   = $packagePrice + $addonsTotal;
                @endphp
                <div class="bg-blue-50 rounded-xl p-4 mb-4">
                    {{-- Nama paket + addon --}}
                    <p class="font-semibold text-blue-800">
                        {{ $customer->package->name }}
                        @if($customerAddons->isNotEmpty())
                            <span class="text-blue-600">+ {{ $customerAddons->pluck('name')->join(' + ') }}</span>
                        @endif
                    </p>

                    {{-- Breakdown harga --}}
                    @if($customerAddons->isNotEmpty())
                    <p class="text-blue-500 text-xs mt-1.5">
                        Rp {{ number_format($packagePrice, 0, ',', '.') }}
                        @foreach($customerAddons as $addon)
                            + Rp {{ number_format((float)$addon->price, 0, ',', '.') }}
                        @endforeach
                    </p>
                    @endif

                    {{-- Total --}}
                    <p class="text-blue-800 font-bold text-lg mt-1">
                        Rp {{ number_format($grandTotal, 0, ',', '.') }}<span class="text-blue-500 text-sm font-normal">/bulan</span>
                    </p>

                    {{-- Chip addon --}}
                    @if($customerAddons->isNotEmpty())
                    <div class="flex flex-wrap gap-1.5 mt-2.5">
                        @foreach($customerAddons as $addon)
                        <span class="inline-flex items-center gap-1 px-2 py-0.5 bg-white border border-blue-200 text-blue-700 text-xs rounded-lg font-medium">
                            <i class="fas fa-puzzle-piece text-[10px]"></i> {{ $addon->name }}
                        </span>
                        @endforeach
                    </div>
                    @endif
                </div>
                @endif
                <div class="space-y-2 text-sm">
                    <div class="flex justify-between">
                        <span class="text-gray-500">Zona</span>
                        <span class="text-gray-800">{{ $customer->zone->name ?? '-' }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-gray-500">Tanggal Tagihan</span>
                        <span class="text-gray-800">Tanggal {{ $customer->billing_date }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-gray-500">Tgl Aktif</span>
                        <span class="text-gray-800">{{ \Carbon\Carbon::parse($customer->join_date)->format('d M Y') }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-gray-500">Lama Berlangganan</span>
                        <span class="text-gray-800 font-medium text-green-700">
                            {{ \Carbon\Carbon::parse($customer->join_date)->diffForHumans(null, true, true, 2) }}
                        </span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-gray-500">Sales</span>
                        <span class="text-gray-800">
                            @if($customer->sales_display)
                                <i class="fas fa-user-tie text-gray-400 mr-1"></i>{{ $customer->sales_display }}
                            @else
                                <span class="text-gray-400">-</span>
                            @endif
                        </span>
                    </div>
                </div>
            </div>

            @if(class_exists(\App\Support\Features\Contract::class) && \Illuminate\Support\Facades\Route::has('contracts.store'))
                @include('features.contract._customer-card', ['customer' => $customer])
            @endif

            @includeIf('features.quality._panel', ['customer' => $customer]) {{-- KUALITAS KONEKSI --}}
            @includeIf('features.churn._customer-badge', ['customer' => $customer]) {{-- RETENSI: risiko berhenti --}}
            @includeIf('features.device-retrieval._customer-card', ['customer' => $customer]) {{-- PENARIKAN PERANGKAT --}}
            @includeIf('features.customer-groups._customer-card', ['customer' => $customer]) {{-- AKUN INDUK --}}
            @includeIf('features.fup._customer-panel', ['customer' => $customer]) {{-- FUP & NIGHT BOOST --}}

            <!-- Poin Loyalitas -->
            <div class="bg-gradient-to-br from-yellow-50 to-amber-50 rounded-xl border border-amber-200 shadow-sm p-5">
                <div class="flex items-center justify-between mb-2">
                    <h3 class="font-semibold text-gray-800 flex items-center gap-2">
                        <i class="fas fa-star text-amber-500"></i> Poin Loyalitas
                    </h3>
                    @if (($pointsHistory ?? collect())->isNotEmpty())
                    <button type="button" onclick="document.getElementById('modal-points').classList.remove('hidden')"
                            class="text-xs text-amber-700 hover:underline">Riwayat →</button>
                    @endif
                </div>
                <div class="text-center py-3">
                    <div class="text-4xl font-bold text-amber-600">{{ number_format($customer->total_points ?? 0) }}</div>
                    <div class="text-xs text-gray-500 mt-1">Total poin terkumpul</div>
                </div>
                <p class="text-[11px] text-amber-700 bg-white/50 rounded-lg px-3 py-2 mt-2">
                    <i class="fas fa-info-circle"></i>
                    Tiap kelipatan Rp {{ number_format((int) setting('points_per_amount', 10000), 0, ',', '.') }} pembayaran lunas = 1 poin.
                </p>
            </div>
            @includeIf('features.loyalty._customer-panel', ['customer' => $customer]) {{-- POIN LOYALITAS --}}

        </div>

        <!-- Right Column -->
        <div class="lg:col-span-2 space-y-5">

            <!-- Invoice History -->
            <div class="bg-white rounded-xl shadow-sm border border-gray-100">
                <div class="flex items-center justify-between px-5 py-4 border-b border-gray-100">
                    <h3 class="font-semibold text-gray-800">Riwayat Invoice</h3>
                    <a href="{{ route('invoices.index') }}?customer_id={{ $customer->id }}" class="text-sm text-blue-600 hover:underline">Lihat Semua</a>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full">
                        <thead>
                            <tr class="border-b border-gray-100">
                                <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase">No. Invoice</th>
                                <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Periode</th>
                                <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Total</th>
                                <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Status</th>
                                <th class="px-5 py-3"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-50">
                            @forelse($invoices as $inv)
                            <tr class="hover:bg-gray-50">
                                <td class="px-5 py-3 text-sm font-medium text-blue-600">{{ $inv->invoice_number }}</td>
                                <td class="px-5 py-3 text-xs text-gray-500">
                                    {{ \Carbon\Carbon::parse($inv->period_start)->format('d M') }} - {{ \Carbon\Carbon::parse($inv->period_end)->format('d M Y') }}
                                </td>
                                <td class="px-5 py-3 text-sm font-semibold">Rp {{ number_format($inv->total_amount, 0, ',', '.') }}</td>
                                <td class="px-5 py-3">
                                    @if($inv->status === 'temporarily_off')
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-purple-100 text-purple-700">Temporarily Off</span>
                                    @else
                                    <span class="badge-{{ $inv->status }}">{{ ucfirst($inv->status) }}</span>
                                    @endif
                                </td>
                                <td class="px-5 py-3">
                                    <div class="flex items-center gap-2.5">
                                        @if(in_array($inv->status, ['unpaid', 'overdue']))
                                        @php
                                            $companyQ  = app(\App\Services\CompanyContext::class)->isCompanyB() ? '?c=b' : '';
                                            $pendingUrl = ($inv->is_manual ? route('invoices.manual.set-pending-due', $inv) : route('invoices.set-pending-due', $inv)) . $companyQ;
                                        @endphp
                                        <button type="button" title="{{ $inv->pending_due_date ? 'Ubah pending jatuh tempo' : 'Set pending jatuh tempo' }}"
                                                onclick="openPendingModal('{{ $pendingUrl }}', '{{ $inv->pending_due_date ? \Carbon\Carbon::parse($inv->pending_due_date)->format('Y-m-d') : '' }}', '{{ $inv->invoice_number }}')"
                                                class="text-{{ $inv->pending_due_date ? 'amber' : 'gray' }}-400 hover:text-amber-600">
                                            <i class="fas fa-clock"></i>
                                        </button>
                                        @endif
                                        <a href="{{ $inv->is_manual ? route('invoices.manual.show', $inv) : route('invoices.show', $inv) }}" class="text-gray-400 hover:text-blue-600"><i class="fas fa-eye"></i></a>
                                    </div>
                                </td>
                            </tr>
                            @empty
                            <tr><td colspan="5" class="px-5 py-8 text-center text-gray-400 text-sm">Belum ada invoice</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Payment History -->
            <div class="bg-white rounded-xl shadow-sm border border-gray-100">
                <div class="flex items-center justify-between px-5 py-4 border-b border-gray-100">
                    <h3 class="font-semibold text-gray-800">Riwayat Pembayaran</h3>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full">
                        <thead>
                            <tr class="border-b border-gray-100">
                                <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase">No. Bayar</th>
                                <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Jumlah</th>
                                <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Metode</th>
                                <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Tanggal</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-50">
                            @forelse($payments as $pay)
                            <tr class="hover:bg-gray-50">
                                <td class="px-5 py-3 text-sm font-mono text-gray-700">{{ $pay->payment_number }}</td>
                                <td class="px-5 py-3 text-sm font-semibold text-green-600">Rp {{ number_format($pay->amount, 0, ',', '.') }}</td>
                                <td class="px-5 py-3 text-sm text-gray-600 capitalize">{{ $pay->method }}</td>
                                <td class="px-5 py-3 text-sm text-gray-500">{{ \Carbon\Carbon::parse($pay->paid_at)->format('d M Y, H:i') }}</td>
                            </tr>
                            @empty
                            <tr><td colspan="4" class="px-5 py-8 text-center text-gray-400 text-sm">Belum ada pembayaran</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

        </div>
    </div>

    {{-- Tab: Data Teknis — grid responsif, kartu align atas & tak overflow kolom --}}
    <div id="tab-teknis" class="hidden grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-5 items-start [&>*]:min-w-0">

        <!-- Data Koneksi — disembunyikan bila pelanggan/device mode RADIUS (dikelola server RADIUS) -->
        @unless($custRadius)
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5">
            <div class="flex flex-wrap items-center justify-between gap-2 mb-4">
                <h3 class="font-semibold text-gray-800 flex items-center gap-2">
                    <i class="fas fa-network-wired text-purple-500"></i> Data Koneksi
                    @if($isStatic)
                        <span class="inline-flex items-center gap-1 px-2 py-0.5 text-[10px] font-medium rounded-full bg-purple-100 text-purple-700">
                            <i class="fas fa-fingerprint text-[9px]"></i> Static IP
                        </span>
                    @elseif($isPppoe)
                        <span class="inline-flex items-center gap-1 px-2 py-0.5 text-[10px] font-medium rounded-full bg-blue-100 text-blue-700">
                            <i class="fas fa-key text-[9px]"></i> PPPoE
                        </span>
                    @endif
                </h3>
                <div class="flex flex-wrap items-center justify-end gap-1.5">
                @if($customer->pppoe_username)
                    <span id="pppoe-status-badge"
                          class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold bg-gray-100 text-gray-400">
                        <span class="w-2 h-2 rounded-full bg-gray-300"></span>
                        <span id="pppoe-status-label">Belum dicek</span>
                    </span>
                    <button onclick="checkPppoeSession()" id="btn-cek-online" title="Cek status online"
                            class="inline-flex items-center gap-1 px-2 py-1 text-xs bg-blue-50 text-blue-600 rounded-lg hover:bg-blue-100 transition-colors">
                        <i id="pppoe-refresh-icon" class="fas fa-circle-dot text-xs"></i>
                        <span id="pppoe-btn-label">Cek Online</span>
                    </button>
                @endif
                {{-- Tombol Sync MikroTik SELALU tampil (walau device belum di-assign).
                     Bila belum ada device, controller pushToMikrotik mengembalikan
                     pesan error yang jelas ("set dulu lewat Edit Data Koneksi"). --}}
                <form method="POST" action="{{ route('customers.push-mikrotik', $customer) }}"
                      onsubmit="return confirm('Tulis ulang konfigurasi ke MikroTik?\n\n• PPPoE/Static, password, dan profile pelanggan akan DITIMPA di router {{ addslashes($customer->mikrotikDevice?->name ?? '(belum diatur)') }}\n• Gunakan saat config di MikroTik tidak sesuai database\n\nLanjutkan?')"
                      class="inline">
                    @csrf
                    <button type="submit" title="Tulis ulang PPPoE/profile ke MikroTik"
                            class="inline-flex items-center gap-1 px-2 py-1 text-xs bg-emerald-50 text-emerald-600 rounded-lg hover:bg-emerald-100 transition-colors">
                        <i class="fas fa-rotate text-xs"></i> Sync MikroTik
                    </button>
                </form>
                <button onclick="document.getElementById('modal-edit-lapangan').classList.remove('hidden')"
                        class="inline-flex items-center gap-1 px-2 py-1 text-xs bg-purple-50 text-purple-600 rounded-lg hover:bg-purple-100 transition-colors">
                    <i class="fas fa-edit text-xs"></i> Edit
                </button>
                </div>
            </div>
            <div class="space-y-2 text-sm">
                @if($customer->pppoe_username)
                <div class="flex justify-between">
                    <span class="text-gray-500">PPPoE User</span>
                    <span class="text-gray-800 font-mono">{{ $customer->pppoe_username }}</span>
                </div>
                @if($customer->pppoe_password)
                <div class="flex justify-between items-center" x-data="{ show: false }">
                    <span class="text-gray-500">PPPoE Password</span>
                    <span class="flex items-center gap-1.5">
                        <span class="text-gray-800 font-mono" x-text="show ? @js($customer->pppoe_password) : '••••••••'"></span>
                        <button type="button" @click="show = !show" class="text-gray-400 hover:text-gray-600" :title="show ? 'Sembunyikan' : 'Tampilkan'">
                            <i class="fas text-xs" :class="show ? 'fa-eye-slash' : 'fa-eye'"></i>
                        </button>
                        <button type="button"
                                @click="navigator.clipboard.writeText(@js($customer->pppoe_password)); $event.currentTarget.querySelector('i').className='fas fa-check text-xs text-green-500'; setTimeout(() => $event.currentTarget.querySelector('i').className='fas fa-copy text-xs', 1200)"
                                class="text-gray-400 hover:text-gray-600" title="Salin password">
                            <i class="fas fa-copy text-xs"></i>
                        </button>
                    </span>
                </div>
                @endif
                @endif
                <div class="flex justify-between">
                    <span class="text-gray-500">Mikrotik</span>
                    <span class="text-gray-800">{{ $customer->mikrotikDevice?->name ?? '-' }}</span>
                </div>
                @if($isStatic)
                <div class="pt-2 border-t border-gray-100">
                    <p class="text-gray-500 text-xs mb-2 flex items-center gap-1.5"><i class="fas fa-fingerprint text-purple-500 text-[11px]"></i> Konfigurasi Static IP</p>
                    <div class="space-y-1.5 bg-purple-50/40 border border-purple-100 rounded-lg p-2.5">
                        <div class="flex justify-between text-xs">
                            <span class="text-gray-500">IP Address</span>
                            <span class="font-mono text-purple-700 font-semibold">{{ $customer->ip_address ?? '—' }}</span>
                        </div>
                        @if($customer->netmask)
                        <div class="flex justify-between text-xs">
                            <span class="text-gray-500">Netmask</span>
                            <span class="font-mono text-gray-800">{{ $customer->netmask }}</span>
                        </div>
                        @endif
                        <div class="flex justify-between text-xs">
                            <span class="text-gray-500">Gateway</span>
                            <span class="font-mono text-gray-800">{{ $customer->gateway ?? '—' }}</span>
                        </div>
                        <div class="flex justify-between text-xs">
                            <span class="text-gray-500">DNS</span>
                            <span class="font-mono text-gray-800 text-right break-all">{{ $customer->dns ?? '—' }}</span>
                        </div>
                    </div>
                    @if($customer->service_status === 'isolir')
                    <div class="mt-2 bg-red-50 border border-red-200 rounded-lg px-3 py-2 text-xs text-red-700 flex items-start gap-2">
                        <i class="fas fa-shield-halved mt-0.5"></i>
                        <span>IP ini ditandai dalam <strong>address-list ISOLIR</strong> di Mikrotik. Akses internet akan diblokir oleh firewall.</span>
                    </div>
                    @endif
                </div>
                @endif
                @if($customer->pppoe_username)
                <div id="pppoe-live" class="hidden space-y-2 pt-2 border-t border-green-100">
                    <div class="flex justify-between">
                        <span class="text-gray-500">IP Sesi</span>
                        <span id="pppoe-address" class="text-gray-800 font-mono">-</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-gray-500">MAC Address</span>
                        <span id="pppoe-mac" class="text-gray-800 font-mono">-</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-gray-500">Uptime</span>
                        <span id="pppoe-uptime" class="text-green-600 font-semibold">-</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-gray-500">Download (sesi)</span>
                        <span id="pppoe-bytes-out" class="text-blue-600 font-semibold">-</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-gray-500">Upload (sesi)</span>
                        <span id="pppoe-bytes-in" class="text-orange-500 font-semibold">-</span>
                    </div>
                </div>
                {{-- Info dari PPP secret: tampil online maupun offline (diisi via JS) --}}
                <div id="pppoe-secret-info" class="hidden space-y-2 pt-2 border-t border-gray-100">
                    <div id="pppoe-lastdc-row" class="hidden flex justify-between">
                        <span class="text-gray-500">Last Disconnect</span>
                        <span id="pppoe-lastdc" class="text-gray-700 text-right">-</span>
                    </div>
                    <div id="pppoe-lastcaller-row" class="hidden flex justify-between">
                        <span class="text-gray-500">Last Caller ID</span>
                        <span id="pppoe-lastcaller" class="text-gray-700 font-mono text-right">-</span>
                    </div>
                    <div id="pppoe-dcreason-row" class="hidden flex justify-between">
                        <span class="text-gray-500">Alasan Putus</span>
                        <span id="pppoe-dcreason" class="text-gray-600 text-right">-</span>
                    </div>
                    <div id="pppoe-comment-row" class="hidden flex justify-between gap-2">
                        <span class="text-gray-500 shrink-0">Comment</span>
                        <span id="pppoe-comment" class="text-gray-700 text-right break-words">-</span>
                    </div>
                </div>
                @endif

                {{-- Stored usage --}}
                @php $usage = $customer->usage; @endphp
                @if($usage)
                <div class="pt-3 mt-1 border-t border-dashed border-gray-200">
                    <div class="flex items-center justify-between mb-2">
                        <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide">Pemakaian Tersimpan</p>
                        <span class="text-[10px] text-gray-400">{{ $usage->recorded_at->diffForHumans() }}</span>
                    </div>
                    <div class="grid grid-cols-2 gap-2">
                        <div class="bg-blue-50 rounded-lg px-3 py-2 text-center">
                            <p class="text-[10px] text-blue-500 font-semibold uppercase mb-0.5">Download</p>
                            <p class="text-sm font-bold text-blue-700" id="stored-bytes-out">{{ formatBytes($usage->bytes_out) }}</p>
                        </div>
                        <div class="bg-orange-50 rounded-lg px-3 py-2 text-center">
                            <p class="text-[10px] text-orange-500 font-semibold uppercase mb-0.5">Upload</p>
                            <p class="text-sm font-bold text-orange-600" id="stored-bytes-in">{{ formatBytes($usage->bytes_in) }}</p>
                        </div>
                    </div>
                    @if($usage->ip_address)
                    <div class="flex justify-between mt-2 text-xs">
                        <span class="text-gray-400">IP Terakhir</span>
                        <span class="font-mono text-gray-600">{{ $usage->ip_address }}</span>
                    </div>
                    @endif
                    @if($usage->uptime)
                    <div class="flex justify-between mt-1 text-xs">
                        <span class="text-gray-400">Uptime Terakhir</span>
                        <span class="text-gray-600">{{ $usage->uptime }}</span>
                    </div>
                    @endif
                    <p class="text-[10px] text-gray-400 mt-1.5 text-right">Diperbarui: {{ $usage->recorded_at->format('d M Y H:i') }}</p>
                </div>
                @elseif($customer->pppoe_username)
                <div class="pt-3 mt-1 border-t border-dashed border-gray-200">
                    <p class="text-xs text-gray-400 text-center py-2">Belum ada data pemakaian tersimpan.<br>Klik <strong>Cek Online</strong> saat pelanggan aktif untuk menyimpan.</p>
                </div>
                @endif
                <div class="flex justify-between">
                    <span class="text-gray-500">ODP</span>
                    <span class="text-gray-800">{{ $customer->odp?->name ?? '-' }}</span>
                </div>
                {{-- Pelanggan PPPoE tak menampilkan IP address (IP dinamis dari pool).
                     IP hanya relevan & ditampilkan untuk pelanggan Static IP. --}}
                @if($customer->oltDevice)
                <div class="pt-2 border-t border-gray-100">
                    <p class="text-gray-500 text-xs mb-1">OLT</p>
                    <p class="text-gray-800 text-sm font-medium">{{ $customer->oltDevice->name }}</p>
                    <p class="text-gray-500 text-xs font-mono mt-0.5">
                        {{ $customer->olt_port ? 'Port: '.$customer->olt_port : '' }}
                        {{ $customer->olt_ont_id ? ' · ONT: '.$customer->olt_ont_id : '' }}
                    </p>
                    @if($customer->olt_sn)
                    <p class="text-gray-400 text-xs font-mono">SN: {{ $customer->olt_sn }}</p>
                    @endif
                </div>
                @endif

                <div class="flex justify-between pt-2 border-t border-gray-100">
                    <span class="text-gray-500 flex items-center gap-1.5"><i class="fas fa-diagram-project text-purple-400 text-[11px]"></i> VLAN</span>
                    @if($customer->vlan)
                    <span class="font-mono text-gray-800">
                        {{ $customer->vlan }}@if($vlanName ?? null) <span class="text-gray-400">— {{ $vlanName }}</span>@endif
                    </span>
                    @else
                    <span class="text-red-500 text-xs italic">Belum diatur</span>
                    @endif
                </div>
            </div>
        </div>
        @endunless

        <!-- Ping Pelanggan via MikroTik -->
        @if($customer->pppoe_username || $isStatic)
        <div class="bg-white rounded-xl shadow-sm border border-gray-100">
            <div class="flex items-center justify-between px-5 py-4 border-b border-gray-100">
                <h3 class="font-semibold text-gray-800 flex items-center gap-2 text-sm">
                    <i class="fas fa-satellite-dish text-cyan-500"></i> Ping ke Pelanggan
                    @if($isStatic)
                    <span class="text-[10px] font-mono text-purple-600 bg-purple-50 px-1.5 py-0.5 rounded">{{ $customer->ip_address }}</span>
                    @endif
                </h3>
                <button onclick="pingCustomer()" id="btn-ping-cust"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-cyan-50 text-cyan-700 text-xs font-medium rounded-lg hover:bg-cyan-100 transition-colors">
                    <i class="fas fa-bolt text-[11px]" id="icon-ping"></i>
                    Ping Sekarang
                </button>
            </div>
            <div id="ping-result" class="px-5 py-4 text-center">
                <div class="py-2">
                    <i class="fas fa-wifi text-gray-300 text-2xl mb-2 block"></i>
                    <p class="text-sm text-gray-400">Klik tombol untuk ping IP pelanggan via terminal MikroTik</p>
                    <p class="text-xs text-gray-300 mt-1">
                        @if($isStatic)
                            Ping langsung ke IP statis pelanggan
                        @else
                            IP otomatis diambil dari sesi PPPoE aktif
                        @endif
                    </p>
                </div>
            </div>
        </div>
        @endif

        <!-- Traffic PPPoE Live -->
        @if($customer->pppoe_username)
        <div id="pppoe-live-widget"
             data-url="{{ route('customers.pppoe-traffic', $customer) }}"
             data-modem-url="{{ route('customers.remote-modem', $customer) }}"
             class="bg-white rounded-xl shadow-sm border border-gray-100 min-w-0">
            <div class="flex items-center justify-between px-5 py-4 border-b border-gray-100 flex-wrap gap-2">
                <h3 class="font-semibold text-gray-800 flex items-center gap-2 text-sm">
                    <i class="fas fa-chart-line text-indigo-500"></i> Traffic PPPoE Live
                    <span id="pppoe-live-badge" class="hidden inline-flex items-center gap-1 text-[10px] font-mono px-1.5 py-0.5 rounded bg-green-100 text-green-700">
                        <span class="w-1.5 h-1.5 rounded-full bg-green-500 animate-pulse"></span> LIVE
                    </span>
                </h3>
                <div class="flex items-center gap-1.5">
                    <button id="pppoe-live-toggle" type="button"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-lg transition-colors bg-indigo-50 text-indigo-600 hover:bg-indigo-100">
                        <i id="pppoe-live-toggle-icon" class="fas fa-play text-[11px]"></i>
                        <span id="pppoe-live-toggle-label">Cek Traffik</span>
                    </button>
                    <a id="pppoe-live-modem" href="{{ route('customers.remote-modem', $customer) }}"
                       target="_blank" rel="noopener"
                       class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-lg bg-orange-50 text-orange-600 hover:bg-orange-100 transition-colors"
                       title="Ambil IP sesi PPPoE dari MikroTik lalu buka modem">
                        <i class="fas fa-external-link-alt text-[11px]"></i>
                        <span id="pppoe-live-modem-label">Remote Modem</span>
                    </a>
                </div>
            </div>
            <div class="px-5 py-4">
                <div class="grid grid-cols-2 gap-3 mb-3 text-center text-sm">
                    <div class="bg-blue-50 rounded-lg py-2">
                        <p class="text-[10px] text-blue-500 font-semibold uppercase tracking-wide">Download (RX)</p>
                        <p id="pppoe-live-rx" class="font-mono text-blue-700 text-lg">0 bps</p>
                    </div>
                    <div class="bg-orange-50 rounded-lg py-2">
                        <p class="text-[10px] text-orange-500 font-semibold uppercase tracking-wide">Upload (TX)</p>
                        <p id="pppoe-live-tx" class="font-mono text-orange-600 text-lg">0 bps</p>
                    </div>
                </div>
                <div class="relative" style="height:200px">
                    <canvas id="pppoe-live-chart"></canvas>
                </div>
                <p id="pppoe-live-hint" class="text-[11px] text-gray-400 mt-2 text-center">
                    Klik <strong>Cek Traffik</strong> untuk mulai monitoring real-time.
                </p>
                <p id="pppoe-live-error" class="hidden text-[11px] text-red-500 mt-2 text-center"></p>
            </div>
        </div>
        @endif

        <!-- Data ONT GPON -->
        @php
            $isGpon  = $customer->olt_device_id && $customer->oltDevice?->device_type === 'olt';
            $hasOnt  = $customer->olt_port && $customer->olt_ont_id;
            // Ambil data ONT dari database (hasil sinkronisasi), bukan live OLT.
            $ontData = $hasOnt
                ? \App\Models\OnuData::where('olt_device_id', $customer->olt_device_id)
                    ->where('port', $customer->olt_port)
                    ->where('onu_id', $customer->olt_ont_id)
                    ->first()
                : null;
        @endphp
        @if($isGpon)
        <div class="bg-white rounded-xl shadow-sm border border-gray-100">
            <div class="flex items-center justify-between px-5 py-4 border-b border-gray-100">
                <div class="flex items-center gap-2">
                    <i class="fas fa-satellite-dish text-blue-500 text-sm"></i>
                    <h3 class="font-semibold text-gray-800 text-sm">Data ONT GPON</h3>
                    @if($hasOnt)
                    <span class="text-xs font-mono text-gray-400">{{ $customer->olt_port }}:{{ $customer->olt_ont_id }}</span>
                    @endif
                    <span id="onu-cache-badge" class="hidden text-[10px] px-1.5 py-0.5 rounded font-mono"></span>
                </div>
                <div class="flex items-center gap-1">
                    <button onclick="openGantiModemModal()"
                            class="inline-flex items-center gap-1 text-xs px-2 py-1 bg-orange-50 text-orange-600 rounded-lg hover:bg-orange-100 transition-colors">
                        <i class="fas fa-exchange-alt text-[10px]"></i> {{ $hasOnt ? 'Ganti Modem' : 'Pilih Modem' }}
                    </button>
                    @if($hasOnt)
                    <button onclick="fetchOnuDetail(false)" id="btn-onu-refresh"
                            class="p-1.5 text-gray-400 hover:text-blue-600 hover:bg-blue-50 rounded-lg transition-colors" title="Muat dari cache">
                        <i class="fas fa-rotate-right text-xs" id="icon-onu-refresh"></i>
                    </button>
                    <button onclick="fetchOnuDetail(true)" id="btn-onu-live"
                            class="p-1.5 text-gray-400 hover:text-green-600 hover:bg-green-50 rounded-lg transition-colors" title="Ambil data terbaru dari OLT">
                        <i class="fas fa-bolt text-xs" id="icon-onu-live"></i>
                    </button>
                    @endif
                </div>
            </div>
            {{-- Container hasil cek power — muncul saat tombol diklik --}}
            <div id="onu-power-result" class="hidden border-b border-gray-100 px-5 py-3"></div>

            {{-- Body detail ONU — DARI DATABASE (hasil sinkronisasi). Tombol ⚡ untuk live. --}}
            <div id="onu-detail-body" class="px-5 py-4">
                @if($hasOnt && $ontData)
                @php
                    $rxQ = $ontData->rx_quality ?? 'unknown';
                    $rxCls = match($rxQ) { 'good'=>'text-green-600','fair'=>'text-yellow-600','poor'=>'text-orange-500','critical'=>'text-red-600 font-bold', default=>'text-gray-500' };
                @endphp
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-x-4 gap-y-2 text-sm">
                    <div class="flex items-center justify-between gap-2 min-w-0">
                        <span class="text-gray-500 shrink-0">Status</span>
                        @if($ontData->status === 'online')
                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-green-100 text-green-700 text-xs font-medium"><span class="w-1.5 h-1.5 rounded-full bg-green-500"></span>Online</span>
                        @else
                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-red-100 text-red-600 text-xs font-medium"><span class="w-1.5 h-1.5 rounded-full bg-red-500"></span>Offline</span>
                        @endif
                    </div>
                    <div class="flex items-center justify-between gap-2 min-w-0">
                        <span class="text-gray-500 shrink-0">Phase</span>
                        <span class="text-gray-700 truncate">{{ $ontData->phase ?? '—' }}</span>
                    </div>
                    <div class="flex items-center justify-between gap-2 min-w-0">
                        <span class="text-gray-500 shrink-0">Serial Number</span>
                        <span class="font-mono text-gray-800 truncate" title="{{ $ontData->serial_number }}">{{ $ontData->serial_number ?: '—' }}</span>
                    </div>
                    <div class="flex items-center justify-between gap-2 min-w-0">
                        <span class="text-gray-500 shrink-0">Tipe</span>
                        <span class="text-gray-700 truncate">{{ $ontData->onu_type ?: '—' }}</span>
                    </div>
                    <div class="flex items-center justify-between gap-2 min-w-0">
                        <span class="text-gray-500 shrink-0">RX Power</span>
                        <span class="font-mono {{ $rxCls }}">{{ $ontData->rx_power !== null ? number_format($ontData->rx_power, 2).' dBm' : '—' }}</span>
                    </div>
                    <div class="flex items-center justify-between gap-2 min-w-0">
                        <span class="text-gray-500 shrink-0">Nama Port</span>
                        <span class="text-gray-700 truncate" title="{{ $ontData->port_name }}">{{ $ontData->port_name ?: '—' }}</span>
                    </div>
                    <div class="flex items-start justify-between gap-2 min-w-0 sm:col-span-2">
                        <span class="text-gray-500 shrink-0">Deskripsi</span>
                        <span class="text-gray-700 text-right break-words">{{ $ontData->clean_description ?: '—' }}</span>
                    </div>
                </div>
                <p class="text-[11px] text-gray-400 mt-3 text-right">
                    <i class="fas fa-database mr-1"></i>Dari database · sync {{ $ontData->last_synced_at?->diffForHumans() ?? '—' }}
                </p>
                @elseif($hasOnt)
                <div class="py-3 text-center">
                    <i class="fas fa-database text-gray-300 text-2xl mb-2 block"></i>
                    <p class="text-sm text-gray-400">Data ONT belum ada di database</p>
                    <p class="text-xs text-gray-300 mt-1">Jalankan sinkronisasi ONU pada OLT ini, atau klik <i class="fas fa-bolt text-green-400"></i> untuk ambil live.</p>
                </div>
                @else
                <div class="py-2 text-center">
                    <i class="fas fa-circle-exclamation text-gray-300 text-2xl mb-2 block"></i>
                    <p class="text-sm text-gray-400">ONT belum dipilih</p>
                    <p class="text-xs text-gray-300 mt-1">Klik <span class="font-medium text-orange-400">Pilih Modem</span> untuk menghubungkan ONU</p>
                </div>
                @endif
            </div>

            {{-- Action buttons — TERPISAH dari body supaya tidak hilang saat Load Data ONT --}}
            @if($hasOnt)
            <div class="border-t border-gray-100 px-5 py-3 flex items-center justify-center gap-2 flex-wrap">
                <button onclick="checkOnuPower()" id="btn-onu-power"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-purple-50 text-purple-700 text-xs font-medium rounded-lg hover:bg-purple-100 transition-colors"
                        title="Kirim 'show pon power attenuation' ke OLT">
                    <i class="fas fa-bolt-lightning text-[11px]" id="icon-onu-power"></i>
                    Cek Power ONT
                </button>
                <button onclick="rebootOnt()" id="btn-onu-reboot"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-red-50 text-red-700 text-xs font-medium rounded-lg hover:bg-red-100 transition-colors"
                        title="Reboot ONU — pelanggan offline 30-60 detik">
                    <i class="fas fa-power-off text-[11px]" id="icon-onu-reboot"></i>
                    Reboot ONT
                </button>
                <button onclick="openPushAcsModal()" id="btn-onu-push-acs"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-blue-50 text-blue-700 text-xs font-medium rounded-lg hover:bg-blue-100 transition-colors"
                        title="Push konfigurasi ACS TR-069 ke ONT">
                    <i class="fas fa-cloud-upload-alt text-[11px]"></i>
                    Push Konfigurasi ACS
                </button>
            </div>
            @endif
        </div>
        @endif

        {{-- Modal Push ACS Config --}}
        @if($hasOnt)
        <div id="modal-push-acs" class="fixed inset-0 z-50 hidden flex items-center justify-center p-4">
            <div class="absolute inset-0 bg-black/40 backdrop-blur-sm" onclick="closePushAcsModal()"></div>
            <div class="relative bg-white rounded-xl shadow-xl w-full max-w-md z-10">
                <div class="flex items-center justify-between px-5 py-4 border-b border-gray-100">
                    <div class="flex items-center gap-2">
                        <i class="fas fa-cloud-upload-alt text-blue-500 text-sm"></i>
                        <h3 class="font-semibold text-gray-800 text-sm">Push Konfigurasi ACS</h3>
                    </div>
                    <button onclick="closePushAcsModal()" class="text-gray-400 hover:text-gray-600">
                        <i class="fas fa-times text-sm"></i>
                    </button>
                </div>
                <div class="px-5 py-4">
                    <p class="text-xs text-gray-500 mb-3">
                        Kirim perintah TR-069 ACS ke ONT
                        <span class="font-mono text-gray-700">gpon-onu_{{ $customer->olt_port }}:{{ $customer->olt_ont_id }}</span>
                        via OLT CLI.
                    </p>
                    <div class="mb-3">
                        <label class="block text-xs font-medium text-gray-700 mb-1">URL Server ACS</label>
                        <input type="url" id="acs-url-input" placeholder="http://acs.example.com:7547"
                               class="w-full text-sm border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                        <p class="text-[11px] text-gray-400 mt-1">Contoh: http://geniacs.pgt.net.id:7547</p>
                    </div>
                    <div class="grid grid-cols-2 gap-3 mb-3">
                        <div>
                            <label class="block text-xs font-medium text-gray-700 mb-1">Username ACS</label>
                            <input type="text" id="acs-username-input" autocomplete="off" placeholder="acs"
                                   class="w-full text-sm border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-700 mb-1">Password ACS</label>
                            <input type="text" id="acs-password-input" autocomplete="off" placeholder="acs"
                                   class="w-full text-sm border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                        </div>
                    </div>
                    <div class="mb-4">
                        <label class="block text-xs font-medium text-gray-700 mb-1">Interval Inform (detik)</label>
                        <input type="number" id="acs-interval-input" min="0" placeholder="100"
                               class="w-full text-sm border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                        <p class="text-[11px] text-gray-400 mt-1">ONT mengirim inform ke ACS setiap interval ini.</p>
                    </div>
                    <div id="acs-push-result" class="hidden text-xs rounded-lg px-3 py-2 mb-3"></div>
                    <div class="flex gap-2 justify-end">
                        <button onclick="closePushAcsModal()" type="button"
                                class="px-4 py-2 text-xs text-gray-600 bg-gray-100 rounded-lg hover:bg-gray-200 transition-colors">
                            Batal
                        </button>
                        <button onclick="submitPushAcs()" id="btn-push-acs-submit" type="button"
                                class="px-4 py-2 text-xs text-white bg-blue-600 rounded-lg hover:bg-blue-700 transition-colors inline-flex items-center gap-1.5">
                            <i class="fas fa-cloud-upload-alt text-[11px]" id="icon-push-acs-submit"></i>
                            Kirim ke OLT
                        </button>
                    </div>
                </div>
            </div>
        </div>
        @endif

        {{-- Data ONT TR-069 — hanya tampil bila ada perangkat ter-link --}}
        @if($customer->genieacs_device_id)
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 self-start">
            <div class="flex items-center justify-between px-5 py-4 border-b border-gray-100">
                <div class="flex items-center gap-2">
                    <i class="fas fa-router text-indigo-500 text-sm"></i>
                    <h3 class="font-semibold text-gray-800 text-sm">Data ONT TR-069</h3>
                    <span id="genieacs-cache-badge" class="hidden text-[10px] px-1.5 py-0.5 rounded bg-gray-100 text-gray-400 font-mono"></span>
                </div>
                <div class="flex items-center gap-1">
                    <button onclick="openTr069Modal()" class="inline-flex items-center gap-1 text-xs px-2 py-1 bg-indigo-50 text-indigo-600 rounded-lg hover:bg-indigo-100 transition-colors" title="Pilih perangkat TR-069">
                        <i class="fas fa-link text-[10px]"></i> {{ $customer->genieacs_device_id ? 'Ganti' : 'Pilih' }}
                    </button>
                    @if($customer->genieacs_device_id)
                    <button onclick="openWifiEditModal()" class="inline-flex items-center gap-1 text-xs px-2 py-1 bg-violet-50 text-violet-600 rounded-lg hover:bg-violet-100 transition-colors" title="Edit SSID & Password WiFi">
                        <i class="fas fa-wifi text-[10px]"></i> Edit WiFi
                    </button>
                    <a href="{{ route('genieacs.index') }}" class="p-1.5 text-gray-400 hover:text-indigo-600 hover:bg-indigo-50 rounded-lg transition-colors" title="Lihat di GenieACS">
                        <i class="fas fa-external-link-alt text-xs"></i>
                    </a>
                    <button onclick="fetchGenieacsDevice(false)" id="btn-genieacs-refresh"
                            class="p-1.5 text-gray-400 hover:text-indigo-600 hover:bg-indigo-50 rounded-lg transition-colors" title="Muat ulang dari cache">
                        <i class="fas fa-rotate-right text-xs" id="icon-genieacs-refresh"></i>
                    </button>
                    <button onclick="fetchGenieacsDevice(true)" id="btn-genieacs-force"
                            class="p-1.5 text-gray-400 hover:text-green-600 hover:bg-green-50 rounded-lg transition-colors" title="Ambil data terbaru dari perangkat">
                        <i class="fas fa-bolt text-xs"></i>
                    </button>
                    @endif
                </div>
            </div>
            <div id="genieacs-device-body" class="px-5 py-4 text-sm text-center text-gray-300">
                <button onclick="fetchGenieacsDevice(false)"
                        class="inline-flex items-center gap-2 px-4 py-2 bg-indigo-50 hover:bg-indigo-100 text-indigo-600 text-sm font-medium rounded-lg transition-colors">
                    <i class="fas fa-router text-xs"></i> Load Data TR-069
                </button>
            </div>
        </div>
        @endif

        {{-- ===================== Card: Radius ===================== --}}
        @if($customer->pppoe_username && !empty($radiusSnapshot))
        @php
            // Helper format (guard function_exists — view lain juga mendefinisikannya).
            if (!function_exists('rad_fmt_bytes')) {
                function rad_fmt_bytes($b) {
                    $b = (float) $b; if ($b <= 0) return '0 B';
                    $u = ['B','KB','MB','GB','TB']; $i = 0;
                    while ($b >= 1024 && $i < count($u)-1) { $b /= 1024; $i++; }
                    return round($b, $i ? 2 : 0) . ' ' . $u[$i];
                }
            }
            if (!function_exists('rad_fmt_dur')) {
                function rad_fmt_dur($s) {
                    $s = (int) $s; if ($s <= 0) return '—';
                    $d = intdiv($s, 86400); $h = intdiv($s % 86400, 3600);
                    $m = intdiv($s % 3600, 60); $sec = $s % 60;
                    $out = []; if ($d) $out[] = $d.'h'; if ($h) $out[] = $h.'j';
                    if ($m) $out[] = $m.'m'; if (!$d && !$h) $out[] = $sec.'d';
                    return implode(' ', $out);
                }
            }
            $rs = $radiusSnapshot;
            $sess = $rs['session'] ?? null;
            $sessDur = $sess
                ? (($sess->acctsessiontime ?? 0) > 0
                    ? (int) $sess->acctsessiontime
                    : max(0, \Carbon\Carbon::parse($sess->acctstarttime)->diffInSeconds(now())))
                : 0;
        @endphp
        <div style="order:-1" class="bg-white rounded-xl shadow-sm border border-gray-100 min-w-0 md:col-span-2 xl:col-span-3">
            <div class="flex items-center justify-between px-5 py-4 border-b border-gray-100 flex-wrap gap-2">
                <h3 class="font-semibold text-gray-800 flex items-center gap-2 text-sm">
                    <i class="fas fa-server text-emerald-500"></i> Radius
                    <span id="radius-online-badge">
                    @if($rs && ($rs['online'] ?? false))
                        <span class="inline-flex items-center gap-1 text-[10px] font-mono px-1.5 py-0.5 rounded bg-green-100 text-green-700">
                            <span class="w-1.5 h-1.5 rounded-full bg-green-500 animate-pulse"></span> ONLINE
                        </span>
                    @elseif($rs && ($rs['ok'] ?? false))
                        <span class="inline-flex items-center gap-1 text-[10px] font-mono px-1.5 py-0.5 rounded bg-gray-100 text-gray-500">
                            <span class="w-1.5 h-1.5 rounded-full bg-gray-400"></span> OFFLINE
                        </span>
                    @endif
                    </span>
                </h3>
                <div class="flex items-center gap-2">
                    @php $openIp = ($sess->framedipaddress ?? null) ?: ($customer->ip_address ?? null); @endphp
                    <a id="radius-open-ip" href="{{ $openIp ? 'http://' . $openIp : '#' }}"
                       target="_blank" rel="noopener"
                       class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-lg bg-indigo-50 text-indigo-600 hover:bg-indigo-100 transition-colors {{ $openIp ? '' : 'hidden' }}"
                       title="Buka IP pelanggan ({{ $openIp ?: '-' }}) di tab baru">
                        <i class="fas fa-up-right-from-square text-[11px]"></i> <span>Buka IP</span>
                    </a>
                    <button type="button" id="radius-reconnect-btn" onclick="radiusReconnect(this)"
                            data-url="{{ route('customers.radius-reconnect', $customer) }}"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-lg bg-amber-50 text-amber-600 hover:bg-amber-100 transition-colors"
                            title="Putus paksa sesi PPPoE (kick) agar tersambung ulang dengan profil terbaru">
                        <i class="fas fa-power-off text-[11px]"></i> <span>Reconnect</span>
                    </button>
                    <button type="button" id="radius-update-sesi-btn" onclick="radiusUpdateSesi(this)"
                            data-url="{{ route('customers.radius-session', $customer) }}"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-lg bg-emerald-50 text-emerald-600 hover:bg-emerald-100 transition-colors"
                            title="Cek status online & sesi terbaru dari server RADIUS">
                        <i class="fas fa-rotate text-[11px]"></i> <span>Update Sesi</span>
                    </button>
                    <span class="text-xs font-mono text-gray-400">{{ $customer->pppoe_username }}</span>
                </div>
            </div>
            <p id="radius-reconnect-result" class="px-5 text-[11px]"></p>

            @if(!$rs)
                <div class="px-5 py-4 text-sm text-gray-400">Integrasi RADIUS belum diaktifkan.</div>
            @elseif(!($rs['ok'] ?? false))
                <div class="px-5 py-4 text-sm text-amber-600 bg-amber-50">
                    <i class="fas fa-exclamation-triangle mr-1"></i>
                    Tidak bisa mengambil data dari server RADIUS. {{ $rs['message'] ?? '' }}
                </div>
            @else
            <div class="px-5 py-4 space-y-5 text-sm">

                {{-- Pemakaian per Bulan (total download/upload, semua riwayat) --}}
                <div>
                    <p class="text-[11px] font-semibold uppercase tracking-wide text-gray-400 mb-2">Pemakaian per Bulan</p>
                    @php
                        $bulanID = [1=>'Januari',2=>'Februari',3=>'Maret',4=>'April',5=>'Mei',6=>'Juni',7=>'Juli',8=>'Agustus',9=>'September',10=>'Oktober',11=>'November',12=>'Desember'];
                        $monthly = $rs['monthly'] ?? [];
                    @endphp
                    @if(!empty($monthly))
                    <div class="overflow-x-auto">
                        <table class="w-full text-xs whitespace-nowrap">
                            <thead><tr class="text-gray-400 text-left border-b border-gray-100">
                                <th class="py-1.5 pr-3 font-medium">Bulan</th>
                                <th class="py-1.5 pr-3 font-medium text-right">Download</th>
                                <th class="py-1.5 pr-3 font-medium text-right">Upload</th>
                                <th class="py-1.5 pr-3 font-medium text-right">Total</th>
                                <th class="py-1.5 font-medium text-right">Sesi</th>
                            </tr></thead>
                            <tbody class="text-gray-700">
                                @foreach($monthly as $m)
                                @php
                                    [$yy,$mm] = array_pad(explode('-', $m->ym), 2, null);
                                    $labelBln = ($bulanID[(int)$mm] ?? $mm) . ' ' . $yy;
                                    $dl = (float) $m->download; $ul = (float) $m->upload;
                                @endphp
                                <tr class="border-b border-gray-50">
                                    <td class="py-1.5 pr-3 font-medium">{{ $labelBln }}</td>
                                    <td class="py-1.5 pr-3 text-right font-mono text-blue-700">{{ rad_fmt_bytes($dl) }}</td>
                                    <td class="py-1.5 pr-3 text-right font-mono text-orange-600">{{ rad_fmt_bytes($ul) }}</td>
                                    <td class="py-1.5 pr-3 text-right font-mono text-gray-800">{{ rad_fmt_bytes($dl + $ul) }}</td>
                                    <td class="py-1.5 text-right text-gray-500">{{ (int) $m->sessions }}</td>
                                </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @else
                    <p class="text-gray-400">Belum ada data pemakaian (radacct kosong untuk user ini).</p>
                    @endif
                </div>

                {{-- Sesi aktif + NAS --}}
                <div>
                    <p class="text-[11px] font-semibold uppercase tracking-wide text-gray-400 mb-2">Sesi</p>
                    <div id="radius-sesi-body">
                    @if($sess)
                    <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
                        <div class="bg-gray-50 rounded-lg px-3 py-2">
                            <p class="text-[10px] text-gray-400">IP Address</p>
                            <p class="font-mono text-gray-800">{{ $sess->framedipaddress ?: '—' }}</p>
                        </div>
                        <div class="bg-gray-50 rounded-lg px-3 py-2">
                            <p class="text-[10px] text-gray-400">MAC (Calling-Station)</p>
                            <p class="font-mono text-gray-800">{{ $sess->callingstationid ?: '—' }}</p>
                        </div>
                        <div class="bg-gray-50 rounded-lg px-3 py-2">
                            <p class="text-[10px] text-gray-400">Mulai</p>
                            <p class="text-gray-800">{{ $sess->acctstarttime ? \Carbon\Carbon::parse($sess->acctstarttime)->format('d/m/Y H:i') : '—' }}</p>
                        </div>
                        <div class="bg-gray-50 rounded-lg px-3 py-2">
                            <p class="text-[10px] text-gray-400">Durasi</p>
                            <p class="text-gray-800">{{ rad_fmt_dur($sessDur) }}</p>
                        </div>
                        <div class="bg-blue-50 rounded-lg px-3 py-2">
                            <p class="text-[10px] text-blue-500">Download</p>
                            <p class="font-mono text-blue-700">{{ rad_fmt_bytes($sess->acctoutputoctets) }}</p>
                        </div>
                        <div class="bg-orange-50 rounded-lg px-3 py-2">
                            <p class="text-[10px] text-orange-500">Upload</p>
                            <p class="font-mono text-orange-600">{{ rad_fmt_bytes($sess->acctinputoctets) }}</p>
                        </div>
                        <div class="bg-gray-50 rounded-lg px-3 py-2">
                            <p class="text-[10px] text-gray-400">Protokol</p>
                            <p class="text-gray-800">{{ $sess->framedprotocol ?: '—' }}</p>
                        </div>
                        <div class="bg-gray-50 rounded-lg px-3 py-2">
                            <p class="text-[10px] text-gray-400">Called-Station</p>
                            <p class="font-mono text-gray-800 truncate">{{ $sess->calledstationid ?: '—' }}</p>
                        </div>
                    </div>
                    @else
                    <p class="text-gray-400">Tidak ada sesi aktif (pelanggan sedang offline / belum pernah dial).</p>
                    @endif
                    </div>
                </div>

                {{-- VLAN / Akses --}}
                <div>
                    <p class="text-[11px] font-semibold uppercase tracking-wide text-gray-400 mb-2">VLAN / Akses</p>
                    <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
                        <div class="bg-gray-50 rounded-lg px-3 py-2">
                            <p class="text-[10px] text-gray-400">VLAN</p>
                            @if($customer->vlan)
                            <p class="font-mono text-gray-800">{{ $customer->vlan }}@if($vlanName ?? null) <span class="text-gray-400 text-xs">— {{ $vlanName }}</span>@endif</p>
                            @else
                            <p class="text-red-500 text-xs italic">Belum diatur</p>
                            @endif
                        </div>
                        <div class="bg-gray-50 rounded-lg px-3 py-2">
                            <p class="text-[10px] text-gray-400">Paket</p>
                            <p class="text-gray-800 truncate">{{ $customer->package?->name ?? '—' }}</p>
                        </div>
                        <div class="bg-gray-50 rounded-lg px-3 py-2">
                            <p class="text-[10px] text-gray-400">Zona</p>
                            <p class="text-gray-800 truncate">{{ $customer->zone?->name ?? '—' }}</p>
                        </div>
                        <div class="bg-gray-50 rounded-lg px-3 py-2">
                            <p class="text-[10px] text-gray-400">IP (sesi/statik)</p>
                            <p class="font-mono text-gray-800">{{ ($sess->framedipaddress ?? null) ?: ($customer->ip_address ?: '—') }}</p>
                        </div>
                    </div>
                </div>

                {{-- NAS --}}
                @if(!empty($rs['nas']) || !empty($rs['nas_ip']))
                <div>
                    <p class="text-[11px] font-semibold uppercase tracking-wide text-gray-400 mb-2">NAS / Router</p>
                    <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
                        <div class="bg-gray-50 rounded-lg px-3 py-2">
                            <p class="text-[10px] text-gray-400">NAS IP</p>
                            <p class="font-mono text-gray-800">{{ $rs['nas']->nasname ?? $rs['nas_ip'] ?? '—' }}</p>
                        </div>
                        <div class="bg-gray-50 rounded-lg px-3 py-2">
                            <p class="text-[10px] text-gray-400">Nama (shortname)</p>
                            <p class="text-gray-800">{{ $rs['nas']->shortname ?? '—' }}</p>
                        </div>
                        <div class="bg-gray-50 rounded-lg px-3 py-2">
                            <p class="text-[10px] text-gray-400">Tipe</p>
                            <p class="text-gray-800">{{ $rs['nas']->type ?? '—' }}</p>
                        </div>
                        <div class="bg-gray-50 rounded-lg px-3 py-2">
                            <p class="text-[10px] text-gray-400">Keterangan</p>
                            <p class="text-gray-800 truncate">{{ $rs['nas']->description ?? '—' }}</p>
                        </div>
                    </div>
                </div>
                @endif

                {{-- Group + rate limit / pool --}}
                <div>
                    <p class="text-[11px] font-semibold uppercase tracking-wide text-gray-400 mb-2">Group / Profile</p>
                    @if(!empty($rs['groups']))
                        <div class="flex flex-wrap gap-1.5 mb-2">
                            @foreach($rs['groups'] as $g)
                                <span class="inline-flex items-center gap-1 text-xs px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 font-mono">
                                    {{ $g->groupname }} <span class="text-emerald-400">#{{ $g->priority }}</span>
                                </span>
                            @endforeach
                        </div>
                        @if(!empty($rs['groupreplies']))
                        <div class="overflow-x-auto">
                            <table class="w-full text-xs">
                                <thead><tr class="text-gray-400 text-left border-b border-gray-100">
                                    <th class="py-1.5 pr-3 font-medium">Group</th>
                                    <th class="py-1.5 pr-3 font-medium">Atribut</th>
                                    <th class="py-1.5 pr-3 font-medium">Op</th>
                                    <th class="py-1.5 font-medium">Nilai</th>
                                </tr></thead>
                                <tbody class="font-mono text-gray-700">
                                    @foreach($rs['groupreplies'] as $r)
                                    <tr class="border-b border-gray-50">
                                        <td class="py-1.5 pr-3">{{ $r->groupname }}</td>
                                        <td class="py-1.5 pr-3">{{ $r->attribute }}</td>
                                        <td class="py-1.5 pr-3 text-gray-400">{{ $r->op }}</td>
                                        <td class="py-1.5">{{ $r->value }}</td>
                                    </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        @endif
                    @else
                        <p class="text-gray-400">Belum ada pemetaan group (radusergroup).</p>
                    @endif
                </div>

                {{-- Atribut radcheck & radreply --}}
                <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                    <div>
                        <p class="text-[11px] font-semibold uppercase tracking-wide text-gray-400 mb-2">Atribut Cek (radcheck)</p>
                        @if(!empty($rs['check']))
                        <div class="overflow-x-auto">
                            <table class="w-full text-xs font-mono text-gray-700">
                                <tbody>
                                    @foreach($rs['check'] as $a)
                                    <tr class="border-b border-gray-50">
                                        <td class="py-1.5 pr-3 text-gray-500">{{ $a->attribute }}</td>
                                        <td class="py-1.5 pr-2 text-gray-400">{{ $a->op }}</td>
                                        <td class="py-1.5 break-all">{{ $a->value }}</td>
                                    </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        @else
                        <p class="text-gray-400 text-xs">Tidak ada.</p>
                        @endif
                    </div>
                    <div>
                        <p class="text-[11px] font-semibold uppercase tracking-wide text-gray-400 mb-2">Atribut Balasan (radreply)</p>
                        @if(!empty($rs['reply']))
                        <div class="overflow-x-auto">
                            <table class="w-full text-xs font-mono text-gray-700">
                                <tbody>
                                    @foreach($rs['reply'] as $a)
                                    <tr class="border-b border-gray-50">
                                        <td class="py-1.5 pr-3 text-gray-500">{{ $a->attribute }}</td>
                                        <td class="py-1.5 pr-2 text-gray-400">{{ $a->op }}</td>
                                        <td class="py-1.5 break-all">{{ $a->value }}</td>
                                    </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        @else
                        <p class="text-gray-400 text-xs">Tidak ada.</p>
                        @endif
                    </div>
                </div>

                {{-- Riwayat sesi --}}
                <div>
                    <p class="text-[11px] font-semibold uppercase tracking-wide text-gray-400 mb-2">Riwayat Sesi (10 terakhir)</p>
                    @if(!empty($rs['history']))
                    <div class="overflow-x-auto">
                        <table class="w-full text-xs whitespace-nowrap">
                            <thead><tr class="text-gray-400 text-left border-b border-gray-100">
                                <th class="py-1.5 pr-3 font-medium">Mulai</th>
                                <th class="py-1.5 pr-3 font-medium">Selesai</th>
                                <th class="py-1.5 pr-3 font-medium">Durasi</th>
                                <th class="py-1.5 pr-3 font-medium">IP</th>
                                <th class="py-1.5 pr-3 font-medium">MAC</th>
                                <th class="py-1.5 pr-3 font-medium">NAS</th>
                                <th class="py-1.5 pr-3 font-medium text-right">Down</th>
                                <th class="py-1.5 pr-3 font-medium text-right">Up</th>
                                <th class="py-1.5 font-medium">Penyebab Putus</th>
                            </tr></thead>
                            <tbody class="text-gray-700">
                                @foreach($rs['history'] as $h)
                                @php
                                    $hDur = ($h->acctsessiontime ?? 0) > 0
                                        ? (int) $h->acctsessiontime
                                        : ($h->acctstoptime
                                            ? \Carbon\Carbon::parse($h->acctstarttime)->diffInSeconds(\Carbon\Carbon::parse($h->acctstoptime))
                                            : max(0, \Carbon\Carbon::parse($h->acctstarttime)->diffInSeconds(now())));
                                @endphp
                                <tr class="border-b border-gray-50">
                                    <td class="py-1.5 pr-3">{{ $h->acctstarttime ? \Carbon\Carbon::parse($h->acctstarttime)->format('d/m H:i') : '—' }}</td>
                                    <td class="py-1.5 pr-3">
                                        @if($h->acctstoptime)
                                            {{ \Carbon\Carbon::parse($h->acctstoptime)->format('d/m H:i') }}
                                        @elseif(!empty($h->is_stale))
                                            <span class="text-amber-500" title="Sesi terbuka tapi tak ada update (Accounting-Stop hilang) — kemungkinan sesi hantu">⚠ basi</span>
                                        @else
                                            <span class="text-green-600">● aktif</span>
                                        @endif
                                    </td>
                                    <td class="py-1.5 pr-3">{{ rad_fmt_dur($hDur) }}</td>
                                    <td class="py-1.5 pr-3 font-mono">{{ $h->framedipaddress ?: '—' }}</td>
                                    <td class="py-1.5 pr-3 font-mono text-gray-500">{{ $h->callingstationid ?: '—' }}</td>
                                    <td class="py-1.5 pr-3 font-mono text-gray-500">{{ $h->nasipaddress ?: '—' }}</td>
                                    <td class="py-1.5 pr-3 text-right font-mono">{{ rad_fmt_bytes($h->acctoutputoctets) }}</td>
                                    <td class="py-1.5 pr-3 text-right font-mono">{{ rad_fmt_bytes($h->acctinputoctets) }}</td>
                                    <td class="py-1.5 text-gray-500">{{ $h->acctterminatecause ?: '—' }}</td>
                                </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @else
                    <p class="text-gray-400">Belum ada riwayat sesi (radacct kosong untuk user ini).</p>
                    @endif
                </div>

            </div>
            @endif
        </div>
        <script>
        // Tombol "Update Sesi" — cek status online & sesi terbaru dari server RADIUS (AJAX).
        (function () {
            if (window.radiusUpdateSesi) return; // definisikan sekali
            const esc = (s) => { const d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; };
            const cell = (label, val, cls) =>
                `<div class="bg-gray-50 rounded-lg px-3 py-2"><p class="text-[10px] text-gray-400">${label}</p><p class="${cls || 'text-gray-800'}">${esc(val) || '—'}</p></div>`;
            function grid(s) {
                return '<div class="grid grid-cols-2 md:grid-cols-4 gap-3">'
                    + cell('IP Address', s.ip, 'font-mono text-gray-800')
                    + cell('MAC (Calling-Station)', s.mac, 'font-mono text-gray-800')
                    + cell('Mulai', s.start)
                    + cell('Durasi', s.duration)
                    + `<div class="bg-blue-50 rounded-lg px-3 py-2"><p class="text-[10px] text-blue-500">Download</p><p class="font-mono text-blue-700">${esc(s.download) || '0 B'}</p></div>`
                    + `<div class="bg-orange-50 rounded-lg px-3 py-2"><p class="text-[10px] text-orange-500">Upload</p><p class="font-mono text-orange-600">${esc(s.upload) || '0 B'}</p></div>`
                    + cell('Protokol', s.protocol)
                    + cell('Called-Station', s.called, 'font-mono text-gray-800 truncate')
                    + '</div>';
            }
            const badgeHtml = (d) => d.online
                ? '<span class="inline-flex items-center gap-1 text-[10px] font-mono px-1.5 py-0.5 rounded bg-green-100 text-green-700"><span class="w-1.5 h-1.5 rounded-full bg-green-500 animate-pulse"></span> ONLINE</span>'
                : (d.ok ? '<span class="inline-flex items-center gap-1 text-[10px] font-mono px-1.5 py-0.5 rounded bg-gray-100 text-gray-500"><span class="w-1.5 h-1.5 rounded-full bg-gray-400"></span> OFFLINE</span>' : '');
            window.radiusUpdateSesi = function (btn) {
                const url = btn.dataset.url;
                const icon = btn.querySelector('i'), label = btn.querySelector('span'), old = label.textContent;
                icon.classList.add('fa-spin'); label.textContent = 'Memuat…'; btn.disabled = true;
                fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
                    .then(r => r.json())
                    .then(d => {
                        const badge = document.getElementById('radius-online-badge');
                        if (badge) badge.innerHTML = badgeHtml(d);
                        const body = document.getElementById('radius-sesi-body');
                        if (body) {
                            if (!d.ok) body.innerHTML = '<p class="text-amber-600 text-xs">' + esc(d.message || 'Gagal mengambil data RADIUS.') + '</p>';
                            else if (d.session) body.innerHTML = grid(d.session);
                            else body.innerHTML = '<p class="text-gray-400">Tidak ada sesi aktif (pelanggan sedang offline / belum pernah dial).</p>';
                        }
                        // Segarkan tombol "Buka IP" dgn IP sesi terbaru.
                        const ipBtn = document.getElementById('radius-open-ip');
                        if (ipBtn) {
                            const ip = d.session && d.session.ip && d.session.ip !== '—' ? d.session.ip : null;
                            if (ip) { ipBtn.href = 'http://' + ip; ipBtn.title = 'Buka IP pelanggan (' + ip + ') di tab baru'; ipBtn.classList.remove('hidden'); }
                            else { ipBtn.href = '#'; ipBtn.classList.add('hidden'); }
                        }
                    })
                    .catch(() => {
                        const body = document.getElementById('radius-sesi-body');
                        if (body) body.innerHTML = '<p class="text-red-500 text-xs">Gagal memuat sesi RADIUS.</p>';
                    })
                    .finally(() => { icon.classList.remove('fa-spin'); label.textContent = old; btn.disabled = false; });
            };

            // Reconnect: putus paksa sesi PPPoE (kick) agar redial dgn profil terbaru.
            window.radiusReconnect = function (btn) {
                const run = () => {
                    const url = btn.dataset.url;
                    const icon = btn.querySelector('i'), label = btn.querySelector('span'), old = label.textContent;
                    icon.classList.add('fa-spin'); label.textContent = 'Memutus…'; btn.disabled = true;
                    fetch(url, { method: 'POST', headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': '{{ csrf_token() }}' } })
                        .then(r => r.json())
                        .then(d => {
                            const res = document.getElementById('radius-reconnect-result');
                            if (res) { res.textContent = d.message || ''; res.className = 'text-[11px] mt-1 ' + (d.ok ? 'text-emerald-600' : 'text-red-500'); }
                            if (typeof toastr !== 'undefined') (d.ok ? toastr.success : toastr.error)(d.message);
                            // Segarkan status sesi setelah kick.
                            setTimeout(() => document.getElementById('radius-update-sesi-btn')?.click(), 1500);
                        })
                        .catch(() => { const res = document.getElementById('radius-reconnect-result'); if (res){res.textContent='Gagal menghubungi server.';res.className='text-[11px] mt-1 text-red-500';} })
                        .finally(() => { icon.classList.remove('fa-spin'); label.textContent = old; btn.disabled = false; });
                };
                if (window.confirmDialog) confirmDialog('Putus paksa sesi PPPoE pelanggan ini? Koneksi akan terputus sesaat lalu tersambung ulang otomatis dengan profil terbaru.', run, 'Ya, Reconnect');
                else if (confirm('Putus paksa sesi PPPoE pelanggan ini?')) run();
            };
        })();
        </script>
        @endif
        {{-- =================== /Card: Radius =================== --}}

        {{-- =================== Card: Riwayat Redaman ===================
             Rekaman otomatis tgl 1, 5, 10, 15, 20, 25 (customers:record-rx-history),
             disimpan 1 bulan terakhir. Sumber: data monitoring ONU. --}}
        @php
            $rxHist = ($rxHistory ?? collect())->values();
            $rxCls = fn ($v) => $v === null ? 'bg-gray-100 text-gray-500'
                : ($v >= -24 ? 'bg-green-100 text-green-700'
                : ($v >= -26 ? 'bg-amber-100 text-amber-700'
                : ($v >= -28 ? 'bg-orange-100 text-orange-700' : 'bg-red-100 text-red-700')));
            $rxVals = $rxHist->pluck('rx_power')->filter(fn ($v) => $v !== null)->values();
            // Grafik garis SVG sederhana (rentang Y dari data, dibulatkan per 1 dB).
            $chart = null;
            if ($rxVals->count() >= 2) {
                $W = 300; $H = 90; $pad = 8;
                $min = floor($rxVals->min()) - 1; $max = ceil($rxVals->max()) + 1;
                $n = $rxHist->count();
                $pts = [];
                foreach ($rxHist as $i => $h) {
                    if ($h->rx_power === null) continue;
                    $x = $pad + ($n > 1 ? $i * ($W - 2 * $pad) / ($n - 1) : 0);
                    $y = $pad + ($max - $h->rx_power) * ($H - 2 * $pad) / max(0.01, $max - $min);
                    $pts[] = ['x' => round($x, 1), 'y' => round($y, 1), 'v' => $h->rx_power, 'd' => $h->recorded_on->format('d/m')];
                }
                $yLine = fn ($v) => round($pad + ($max - $v) * ($H - 2 * $pad) / max(0.01, $max - $min), 1);
                $chart = compact('W', 'H', 'min', 'max', 'pts') + ['y26' => ($min <= -26 && $max >= -26) ? $yLine(-26) : null];
            }
        @endphp
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5">
            <div class="flex items-center justify-between gap-2 mb-3">
                <h3 class="font-semibold text-gray-800 flex items-center gap-2 text-sm">
                    <i class="fas fa-chart-line text-indigo-500"></i> Riwayat Redaman
                </h3>
                <span class="text-[11px] text-gray-400">1 bulan terakhir</span>
            </div>

            @if($rxHist->isEmpty())
                <div class="text-center py-6 text-gray-400 text-sm">
                    <i class="fas fa-wave-square text-2xl mb-2 block text-gray-300"></i>
                    Belum ada rekaman redaman.
                    <p class="text-[11px] mt-1">Direkam otomatis tanggal 1, 5, 10, 15, 20 &amp; 25 untuk pelanggan yang punya data ONU.</p>
                </div>
            @else
                @if($chart)
                <svg viewBox="0 0 {{ $chart['W'] }} {{ $chart['H'] }}" class="w-full h-24 mb-3" preserveAspectRatio="none" role="img" aria-label="Grafik riwayat redaman">
                    @if($chart['y26'] !== null)
                        <line x1="0" x2="{{ $chart['W'] }}" y1="{{ $chart['y26'] }}" y2="{{ $chart['y26'] }}" stroke="#f59e0b" stroke-width="1" stroke-dasharray="4 3" />
                    @endif
                    <polyline fill="none" stroke="#6366f1" stroke-width="2" stroke-linejoin="round"
                              points="{{ collect($chart['pts'])->map(fn ($p) => $p['x'] . ',' . $p['y'])->implode(' ') }}" />
                    @foreach($chart['pts'] as $pt)
                        <circle cx="{{ $pt['x'] }}" cy="{{ $pt['y'] }}" r="3" fill="#6366f1"><title>{{ $pt['d'] }}: {{ number_format($pt['v'], 2) }} dBm</title></circle>
                    @endforeach
                </svg>
                <div class="flex justify-between text-[10px] text-gray-400 -mt-2 mb-3">
                    <span>{{ $rxHist->first()->recorded_on->locale('id')->isoFormat('D MMM') }}</span>
                    @if($chart['y26'] !== null)<span class="text-amber-500">- - batas −26 dBm</span>@endif
                    <span>{{ $rxHist->last()->recorded_on->locale('id')->isoFormat('D MMM') }}</span>
                </div>
                @endif

                <div class="divide-y divide-gray-50">
                    @foreach($rxHist->reverse()->values() as $i => $h)
                        @php
                            $older = $rxHist->reverse()->values()[$i + 1] ?? null;
                            $delta = ($h->rx_power !== null && $older?->rx_power !== null) ? round($h->rx_power - $older->rx_power, 2) : null;
                        @endphp
                        <div class="flex items-center justify-between py-1.5 text-xs">
                            <span class="text-gray-600">{{ $h->recorded_on->locale('id')->isoFormat('ddd, D MMM YYYY') }}</span>
                            <span class="flex items-center gap-2">
                                @if($delta !== null && abs($delta) >= 0.5)
                                    {{-- Turun (lebih negatif) = redaman memburuk --}}
                                    <span class="{{ $delta < 0 ? 'text-red-500' : 'text-green-600' }} text-[10px]"
                                          title="Dibanding rekaman sebelumnya">
                                        <i class="fas fa-arrow-{{ $delta < 0 ? 'down' : 'up' }}"></i> {{ number_format(abs($delta), 2) }}
                                    </span>
                                @endif
                                @if($h->rx_power === null)
                                    <span class="px-2 py-0.5 rounded font-mono bg-gray-100 text-gray-500" title="ONU tidak terbaca saat perekaman">{{ $h->onu_status ?: 'n/a' }}</span>
                                @else
                                    <span class="px-2 py-0.5 rounded font-mono {{ $rxCls($h->rx_power) }}">{{ number_format($h->rx_power, 2) }} dBm</span>
                                @endif
                            </span>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
        {{-- =================== /Card: Riwayat Redaman =================== --}}

        @php $prospect = $installationTicket?->prospect; @endphp

    </div>

</div>

{{-- Tab: Inventaris --}}
<div id="tab-inventaris" class="hidden space-y-5">

    <div class="flex items-center justify-between">
        <h3 class="font-semibold text-gray-800">Barang Terpasang pada Pelanggan</h3>
        <button onclick="openInventarisModal()"
                class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700 transition-colors">
            <i class="fas fa-plus"></i> Tambah Barang
        </button>
    </div>

    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <table class="w-full text-sm" id="inventaris-table">
            <thead class="bg-gray-50 text-gray-500 text-xs uppercase tracking-wide">
                <tr>
                    <th class="px-4 py-3 text-left">Kode</th>
                    <th class="px-4 py-3 text-left">Nama Barang</th>
                    <th class="px-4 py-3 text-center">Qty</th>
                    <th class="px-4 py-3 text-left">SN</th>
                    <th class="px-4 py-3 text-left">Keterangan</th>
                    <th class="px-4 py-3 text-left">Tanggal</th>
                    <th class="px-4 py-3 text-center">Aksi</th>
                </tr>
            </thead>
            <tbody id="inventaris-tbody">
                <tr><td colspan="7" class="px-4 py-8 text-center text-gray-400">
                    <i class="fas fa-spinner fa-spin mr-2"></i> Memuat data...
                </td></tr>
            </tbody>
        </table>
    </div>
</div>

{{-- Tab: Data Lapangan --}}
@php
// URL foto data lapangan DISATUKAN: sumber utama customer.photo_* (upload admin),
// fallback ke foto yang diupload TEKNISI di tiket pemasangan (installationTicket.photo_*),
// dan foto rumah fallback ke house_photo calon pelanggan. Jadi kalau teknisi sudah
// upload, otomatis tampil di sini; admin bisa "Ganti foto" (tersimpan ke customer.photo_*).
$fpTicket = $installationTicket;
$resolveFieldPhoto = function ($custPath, $ticketPath = null, $prospectUrl = null) {
    if ($custPath)    return '/storage/' . $custPath;
    if ($ticketPath)  return '/storage/' . $ticketPath;
    if ($prospectUrl) return $prospectUrl;
    return null;
};
$fieldPhotos = [
    ['key' => 'photo_house',    'label' => 'Foto Rumah',     'icon' => 'fa-house',       'color' => 'blue',   'url' => $resolveFieldPhoto($customer->photo_house, null, $fpTicket?->prospect?->house_photo ? $fpTicket->prospect->house_photo_url : null), 'source' => (!$customer->photo_house && $fpTicket?->prospect?->house_photo) ? 'Pendaftaran' : null],
    ['key' => 'photo_modem',    'label' => 'Foto Modem',     'icon' => 'fa-wifi',        'color' => 'indigo', 'url' => $resolveFieldPhoto($customer->photo_modem, $fpTicket?->photo_modem), 'source' => (!$customer->photo_modem && $fpTicket?->photo_modem) ? 'Teknisi' : null],
    ['key' => 'photo_odp',      'label' => 'Foto ODP',       'icon' => 'fa-code-branch', 'color' => 'green',  'url' => $resolveFieldPhoto($customer->photo_odp, $fpTicket?->photo_odp), 'source' => (!$customer->photo_odp && $fpTicket?->photo_odp) ? 'Teknisi' : null],
    ['key' => 'photo_fo_power', 'label' => 'Foto Power FO',  'icon' => 'fa-bolt',        'color' => 'yellow', 'url' => $resolveFieldPhoto($customer->photo_fo_power, $fpTicket?->photo_fo_power), 'source' => (!$customer->photo_fo_power && $fpTicket?->photo_fo_power) ? 'Teknisi' : null],
    ['key' => 'photo_speedtest','label' => 'Foto Speedtest', 'icon' => 'fa-gauge-high',  'color' => 'purple', 'url' => $resolveFieldPhoto($customer->photo_speedtest, $fpTicket?->photo_speedtest), 'source' => (!$customer->photo_speedtest && $fpTicket?->photo_speedtest) ? 'Teknisi' : null],
];
$colorMap = [
    'blue'   => ['bg' => 'bg-blue-100',   'text' => 'text-blue-600',   'border' => 'border-blue-200',   'hover' => 'hover:border-blue-400 hover:bg-blue-50'],
    'indigo' => ['bg' => 'bg-indigo-100', 'text' => 'text-indigo-600', 'border' => 'border-indigo-200', 'hover' => 'hover:border-indigo-400 hover:bg-indigo-50'],
    'green'  => ['bg' => 'bg-green-100',  'text' => 'text-green-600',  'border' => 'border-green-200',  'hover' => 'hover:border-green-400 hover:bg-green-50'],
    'yellow' => ['bg' => 'bg-yellow-100', 'text' => 'text-yellow-600', 'border' => 'border-yellow-200', 'hover' => 'hover:border-yellow-400 hover:bg-yellow-50'],
    'purple' => ['bg' => 'bg-purple-100', 'text' => 'text-purple-600', 'border' => 'border-purple-200', 'hover' => 'hover:border-purple-400 hover:bg-purple-50'],
];
@endphp
<div id="tab-lapangan" class="hidden space-y-5">

    <div class="flex items-center justify-between">
        <h3 class="font-semibold text-gray-800">Foto Data Lapangan</h3>
    </div>

    <form method="POST" action="{{ route('customers.field-photos', $customer) }}" enctype="multipart/form-data" id="form-field-photos">
        @csrf
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
            @foreach($fieldPhotos as $fp)
            @php $c = $colorMap[$fp['color']]; @endphp
            <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
                {{-- Preview --}}
                <div class="relative bg-gray-50 border-b border-gray-100" style="height:180px">
                    @if($fp['url'])
                    {{-- Pakai path relatif /storage/... biar browser resolve ke host saat ini, --}}
                    {{-- bukan asset() yang akan prefix APP_URL (kalau APP_URL menunjuk ke domain lain, gambar tidak akan ketemu). --}}
                    <img src="{{ $fp['url'] }}"
                         alt="{{ $fp['label'] }}"
                         class="w-full h-full object-cover cursor-pointer"
                         onclick="openLapanganLightbox('{{ $fp['url'] }}', '{{ $fp['label'] }}')">
                    <button type="button"
                            onclick="openLapanganLightbox('{{ $fp['url'] }}', '{{ $fp['label'] }}')"
                            class="absolute top-2 right-2 bg-black/50 text-white rounded-lg px-2 py-1 text-xs hover:bg-black/70 transition-colors">
                        <i class="fas fa-expand-alt"></i>
                    </button>
                    @if($fp['source'])
                    <span class="absolute top-2 left-2 bg-emerald-600/90 text-white rounded-lg px-2 py-1 text-[10px] font-medium">
                        <i class="fas {{ $fp['source'] === 'Teknisi' ? 'fa-screwdriver-wrench' : 'fa-user-plus' }} mr-0.5"></i> dari {{ $fp['source'] }}
                    </span>
                    @endif
                    @else
                    <div class="w-full h-full flex flex-col items-center justify-center gap-2">
                        <div class="w-12 h-12 rounded-xl {{ $c['bg'] }} flex items-center justify-center">
                            <i class="fas {{ $fp['icon'] }} {{ $c['text'] }} text-lg"></i>
                        </div>
                        <p class="text-xs text-gray-400">Belum ada foto</p>
                    </div>
                    @endif
                </div>
                {{-- Info & Upload --}}
                <div class="p-4">
                    <div class="flex items-center gap-2 mb-3">
                        <div class="w-7 h-7 rounded-lg {{ $c['bg'] }} flex items-center justify-center shrink-0">
                            <i class="fas {{ $fp['icon'] }} {{ $c['text'] }} text-xs"></i>
                        </div>
                        <p class="text-sm font-semibold text-gray-800">{{ $fp['label'] }}</p>
                    </div>
                    <div class="flex items-center gap-2">
                        <label class="block flex-1 cursor-pointer">
                            <div class="flex items-center gap-2 px-3 py-2 border-2 border-dashed {{ $c['border'] }} {{ $c['hover'] }} rounded-lg transition-colors text-center">
                                <i class="fas {{ $fp['url'] ? 'fa-camera-rotate' : 'fa-upload' }} {{ $c['text'] }} text-xs shrink-0"></i>
                                <span class="text-xs text-gray-500 truncate" id="label-{{ $fp['key'] }}">
                                    {{ $fp['url'] ? 'Ganti foto...' : 'Upload foto...' }}
                                </span>
                            </div>
                            <input type="file" name="{{ $fp['key'] }}" id="lapangan-{{ $fp['key'] }}" accept="image/*" class="hidden"
                                   onchange="previewLapanganPhoto(this, '{{ $fp['key'] }}')">
                        </label>
                        <button type="button" onclick="pasteToFileInput('lapangan-{{ $fp['key'] }}')" title="Tempel gambar dari clipboard"
                                class="shrink-0 inline-flex items-center gap-1 px-2.5 py-2 text-xs font-medium rounded-lg bg-gray-100 text-gray-600 hover:bg-blue-50 hover:text-blue-600">
                            <i class="fas fa-paste"></i>
                        </button>
                    </div>
                </div>
            </div>
            @endforeach
        </div>

        <div class="flex justify-end mt-5">
            <button type="submit"
                    class="inline-flex items-center gap-2 px-5 py-2.5 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700 transition-colors">
                <i class="fas fa-save"></i> Simpan Foto
            </button>
        </div>
    </form>

</div>

{{-- Tab: Tiket — riwayat tiket pelanggan --}}
<div id="tab-tiket" class="hidden space-y-5">
    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
        <div class="px-5 py-4 border-b border-gray-100 flex items-center justify-between">
            <h3 class="font-semibold text-gray-800 flex items-center gap-2"><i class="fas fa-ticket text-blue-500"></i> Riwayat Tiket</h3>
            <span class="text-xs text-gray-400">{{ $tickets->count() }} tiket</span>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-gray-500 text-xs uppercase tracking-wide">
                    <tr>
                        <th class="px-4 py-3 text-left">No. Tiket</th>
                        <th class="px-4 py-3 text-left">Tipe</th>
                        <th class="px-4 py-3 text-left">Jenis Gangguan</th>
                        <th class="px-4 py-3 text-left">Jenis Perbaikan</th>
                        <th class="px-4 py-3 text-left">Teknisi</th>
                        <th class="px-4 py-3 text-center">Status</th>
                        <th class="px-4 py-3 text-left">Tanggal</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                    @forelse($tickets as $t)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-3 font-mono text-xs font-semibold text-gray-700">{{ $t->ticket_number }}</td>
                        <td class="px-4 py-3">
                            <span class="inline-flex px-2 py-0.5 rounded-full text-[11px] font-medium {{ $t->type === 'pemasangan' ? 'bg-blue-100 text-blue-700' : 'bg-amber-100 text-amber-700' }}">{{ ucfirst($t->type) }}</span>
                        </td>
                        <td class="px-4 py-3 text-gray-600">{{ $t->complaintType?->name ?? '—' }}</td>
                        <td class="px-4 py-3 text-gray-600">{{ $t->repairTypes->pluck('name')->join(', ') ?: '—' }}</td>
                        <td class="px-4 py-3 text-gray-600">{{ $t->technicians->pluck('name')->join(', ') ?: '—' }}</td>
                        <td class="px-4 py-3 text-center">
                            <span class="inline-flex px-2 py-0.5 rounded-full text-[11px] font-medium {{ $t->status_color ?? 'bg-gray-100 text-gray-600' }}">{{ ucfirst($t->status) }}</span>
                        </td>
                        <td class="px-4 py-3 text-xs text-gray-500">{{ $t->created_at->format('d M Y H:i') }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="7" class="px-4 py-12 text-center text-gray-400"><i class="fas fa-ticket text-3xl text-gray-200 mb-2 block"></i>Belum ada tiket untuk pelanggan ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

{{-- Lightbox Data Lapangan --}}
<div id="lapangan-lightbox" onclick="closeLapanganLightbox()"
     class="hidden fixed inset-0 flex items-center justify-center p-4" style="z-index:99999;background:rgba(0,0,0,0.85)">
    <div onclick="event.stopPropagation()"
         class="bg-gray-900 rounded-2xl overflow-hidden max-w-2xl w-full shadow-2xl">
        <div class="flex items-center justify-between px-4 py-3 border-b border-gray-700">
            <span id="lapangan-lightbox-title" class="text-white text-sm font-semibold"></span>
            <button onclick="closeLapanganLightbox()" class="text-gray-400 hover:text-white text-xl leading-none">&times;</button>
        </div>
        <div class="p-3 bg-gray-950 flex justify-center">
            <img id="lapangan-lightbox-img" src="" alt="" class="max-w-full max-h-[70vh] object-contain rounded-lg">
        </div>
    </div>
</div>

{{-- Modal Tambah Barang Inventaris --}}
<div id="modal-inventaris" class="hidden fixed inset-0 flex items-center justify-center p-4" style="z-index:9999;background:rgba(0,0,0,0.6)"
     onclick="if(event.target===this) closeInventarisModal()">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-2xl flex flex-col" style="max-height:90vh">
        <div class="flex items-center justify-between px-5 py-3 border-b border-gray-100 shrink-0">
            <h3 class="font-semibold text-gray-800 text-sm"><i class="fas fa-boxes-stacked mr-2 text-blue-500"></i>Tambah Barang ke Pelanggan</h3>
            <button onclick="closeInventarisModal()" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
        </div>
        <div class="px-5 py-4 overflow-y-auto flex-1 space-y-3">

            {{-- Sumber barang: Gudang / Stok Teknisi --}}
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Sumber Barang</label>
                <select id="inv-source" onchange="onInvSourceChange()"
                        class="inv-searchable w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                    <option value="gudang">Gudang</option>
                    <option value="teknisi">Stok Teknisi</option>
                </select>
            </div>
            {{-- Pilih teknisi (muncul bila sumber = teknisi) --}}
            <div id="inv-technician-wrap" class="hidden">
                <label class="block text-xs font-medium text-gray-600 mb-1">Teknisi <span class="text-red-500">*</span></label>
                <select id="inv-technician" onchange="onInvTechnicianChange()"
                        class="inv-searchable w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                    <option value="">-- Pilih Teknisi --</option>
                    @foreach($technicians as $tk)
                    <option value="{{ $tk->id }}">{{ $tk->name }}</option>
                    @endforeach
                </select>
                <p class="text-[11px] text-gray-400 mt-1">Stok teknisi terpilih akan berkurang saat disimpan.</p>
            </div>

            {{-- Kategori --}}
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Kategori Barang</label>
                <select id="inv-category" onchange="onInvCategoryChange()"
                        class="inv-searchable w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                    <option value="" data-name="">-- Semua Kategori --</option>
                    @foreach($inventoryCategories as $cat)
                    <option value="{{ $cat->id }}" data-name="{{ strtoupper($cat->name) }}">{{ $cat->name }}</option>
                    @endforeach
                </select>
            </div>

            {{-- ONT section (dropdown pilih ONT — dipakai mode gudang) --}}
            <div id="inv-ont-section" class="hidden space-y-3">
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Nama ONT <span class="text-red-500">*</span></label>
                    <select id="inv-ont-item" onchange="onOntItemChange()"
                            class="inv-searchable w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                        <option value="">-- Pilih ONT --</option>
                    </select>
                </div>
            </div>

            {{-- SN section (sibling ONT section — dipakai gudang & teknisi, jangan di-nest agar tak ikut ke-hidden) --}}
            <div id="inv-sn-section" class="hidden">
                <label class="block text-xs font-medium text-gray-600 mb-1">
                    Pilih Serial Number <span class="text-red-500">*</span>
                    <span id="inv-sn-count" class="text-blue-600 font-normal ml-1"></span>
                </label>
                <div id="inv-sn-list" class="space-y-1 max-h-48 overflow-y-auto border border-gray-200 rounded-lg p-2 bg-gray-50">
                    <p class="text-center text-gray-400 text-xs py-2">Memuat SN...</p>
                </div>
            </div>

            {{-- Non-ONT search --}}
            <div id="inv-search-section">
                <label class="block text-xs font-medium text-gray-600 mb-1">Cari Barang</label>
                <input type="text" id="inv-search" placeholder="Ketik nama atau kode barang..."
                       oninput="searchInventaris(this.value)"
                       class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                <div id="inv-results" class="space-y-1 max-h-48 overflow-y-auto mt-2">
                    <p class="text-center text-gray-400 text-sm py-3">Ketik untuk mencari barang</p>
                </div>
            </div>

            {{-- Selected details --}}
            <div id="inv-selected-box" class="hidden bg-blue-50 border border-blue-200 rounded-xl p-4 space-y-3">
                <p class="text-sm font-medium text-blue-700" id="inv-selected-name"></p>
                <div id="inv-qty-row">
                    <label class="block text-xs font-medium text-gray-600 mb-1">Jumlah <span class="text-red-500">*</span> <span id="inv-qty-hint" class="text-gray-400 font-normal"></span></label>
                    <input type="number" id="inv-qty" min="1" value="1" oninput="clampInvQty(this)"
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Catatan</label>
                    <input type="text" id="inv-notes" placeholder="Opsional..."
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
            </div>
        </div>
        <div class="px-5 py-4 border-t border-gray-100 shrink-0 flex justify-end gap-2">
            <button onclick="closeInventarisModal()" class="px-4 py-2 text-sm text-gray-600 bg-gray-100 rounded-xl hover:bg-gray-200 transition-colors">Batal</button>
            <button onclick="submitInventaris()" id="inv-submit-btn" disabled
                    class="px-4 py-2 text-sm bg-blue-600 text-white rounded-xl hover:bg-blue-700 disabled:opacity-40 disabled:cursor-not-allowed transition-colors">
                <i class="fas fa-check mr-1"></i> Simpan
            </button>
        </div>
    </div>
</div>

{{-- Modal Show Foto (KTP / Rumah / dll) — title & icon dinamis --}}
<div id="modal-ktp" class="hidden fixed inset-0 flex items-center justify-center p-4" style="z-index:9999;background:rgba(0,0,0,0.75)"
     onclick="if(event.target===this) closeKtp()">
    <div class="bg-white rounded-2xl shadow-2xl max-w-2xl w-full overflow-hidden">
        <div class="flex items-center justify-between px-5 py-3 border-b border-gray-100">
            <h3 id="photo-modal-title" class="font-semibold text-gray-800">
                <i id="photo-modal-icon" class="fas fa-id-card mr-2 text-blue-500"></i><span id="photo-modal-label">Foto</span> — {{ $customer->name }}
            </h3>
            <button onclick="closeKtp()" class="text-gray-400 hover:text-gray-600 text-lg"><i class="fas fa-times"></i></button>
        </div>
        <div class="p-4 bg-gray-50">
            <img id="ktp-modal-img" src="" alt="" class="w-full rounded-xl object-contain max-h-[70vh]">
            <div id="ktp-modal-error" class="hidden p-6 text-center text-sm text-red-600 bg-red-50 border border-red-200 rounded-xl"></div>
        </div>
        <div class="px-5 py-3 flex justify-end border-t border-gray-100">
            <a id="ktp-download-link" href="#" download class="inline-flex items-center gap-2 px-4 py-2 text-sm bg-blue-600 text-white rounded-xl hover:bg-blue-700">
                <i class="fas fa-download"></i> Unduh
            </a>
        </div>
    </div>
</div>

{{-- Modal Upload Foto (KTP atau Rumah) --}}
<div id="modal-upload-photo" class="hidden fixed inset-0 flex items-center justify-center p-4" style="z-index:9999;background:rgba(0,0,0,0.6)"
     onclick="if(event.target===this) closeUploadPhoto()">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-sm overflow-hidden">
        <div class="flex items-center justify-between px-5 py-3 border-b border-gray-100">
            <h3 id="upload-photo-title" class="font-semibold text-gray-800 text-sm"><i class="fas fa-upload mr-2 text-blue-500"></i>Upload Foto</h3>
            <button type="button" onclick="closeUploadPhoto()" class="text-gray-400 hover:text-gray-600 text-lg"><i class="fas fa-times"></i></button>
        </div>
        <form id="form-upload-photo" method="POST" enctype="multipart/form-data">
            @csrf
            {{-- name input akan diset oleh JS (ktp_photo atau photo_house) --}}
            <input type="file" name="photo" id="upload-photo-input" accept="image/*" required class="hidden">
            <div class="p-5 space-y-3">
                <div id="upload-photo-preview-wrap" class="hidden border border-gray-200 rounded-xl overflow-hidden bg-gray-50">
                    <img id="upload-photo-preview" src="" alt="Preview" class="w-full max-h-60 object-contain">
                </div>
                <label for="upload-photo-input" id="upload-photo-dropzone"
                       class="block border-2 border-dashed border-gray-200 rounded-xl px-4 py-6 text-center cursor-pointer hover:border-blue-400 hover:bg-blue-50 transition-colors">
                    <i class="fas fa-cloud-upload-alt text-3xl text-gray-300 block mb-2"></i>
                    <p class="text-sm text-gray-600">Klik untuk pilih foto</p>
                    <p class="text-xs text-gray-400 mt-0.5">Format: JPG, PNG. Maks 10MB.</p>
                </label>
                <button type="button" onclick="pasteToFileInput('upload-photo-input')" title="Tempel gambar dari clipboard"
                        class="w-full inline-flex items-center justify-center gap-1.5 px-3 py-2 text-xs font-medium rounded-lg bg-gray-100 text-gray-600 hover:bg-blue-50 hover:text-blue-600">
                    <i class="fas fa-paste"></i> Paste gambar dari clipboard
                </button>
                <p id="upload-photo-error" class="hidden text-xs text-red-600"></p>
            </div>
            <div class="flex gap-2 px-5 pb-5">
                <button type="button" onclick="closeUploadPhoto()"
                        class="flex-1 px-4 py-2 border border-gray-200 rounded-lg text-sm text-gray-600 hover:bg-gray-50">Batal</button>
                <button type="submit" id="upload-photo-submit" disabled
                        class="flex-1 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-lg hover:bg-blue-700 disabled:opacity-40 disabled:cursor-not-allowed">
                    <i class="fas fa-save mr-1"></i> Simpan
                </button>
            </div>
        </form>
    </div>
</div>

{{-- Modal Pilih Perangkat TR-069 --}}
<div id="modal-tr069" class="hidden fixed inset-0 flex items-center justify-center p-4" style="z-index:9999;background:rgba(0,0,0,0.6)"
     onclick="if(event.target===this) closeTr069Modal()">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-2xl flex flex-col max-h-[90vh]">
        <div class="flex items-center justify-between px-5 py-4 border-b border-gray-100 shrink-0">
            <h3 class="font-semibold text-gray-800 flex items-center gap-2">
                <i class="fas fa-router text-indigo-500"></i> Pilih Perangkat TR-069
            </h3>
            <button onclick="closeTr069Modal()" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
        </div>
        <div class="flex-1 overflow-y-auto px-5 py-4 space-y-4">
            {{-- Search --}}
            <div class="flex items-center gap-3">
                <div class="flex-1 relative">
                    <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-xs"></i>
                    <input id="tr069-search" type="text" placeholder="Cari Device ID, SN, model…"
                           class="w-full pl-8 pr-3 py-2 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500">
                </div>
                <button onclick="searchTr069Devices()" class="px-3 py-2 bg-indigo-600 text-white text-sm rounded-xl hover:bg-indigo-700 transition-colors">
                    <i class="fas fa-search mr-1"></i> Cari
                </button>
                <span id="tr069-modal-cache-badge" class="hidden text-[10px] px-2 py-1 rounded font-mono whitespace-nowrap"></span>
                <button id="tr069-live-btn" onclick="searchTr069Devices(true)" title="Ambil data terbaru"
                        class="p-2 text-gray-400 hover:text-green-600 hover:bg-green-50 rounded-lg transition-colors hidden">
                    <i class="fas fa-bolt text-xs"></i>
                </button>
            </div>
            {{-- List --}}
            <div id="tr069-list-wrap" class="border border-gray-200 rounded-xl overflow-hidden">
                <div id="tr069-list-body" class="text-center text-gray-400 py-10 text-sm">
                    <i class="fas fa-spinner animate-spin mr-1"></i> Memuat perangkat…
                </div>
            </div>
        </div>
        <div class="px-5 py-4 border-t border-gray-100 shrink-0 flex items-center justify-between gap-3">
            @if($customer->genieacs_device_id)
            <button onclick="clearTr069Link()" class="text-xs text-red-500 hover:text-red-700 transition-colors">
                <i class="fas fa-unlink mr-1"></i> Hapus Tautan Perangkat
            </button>
            @else
            <span></span>
            @endif
            <button onclick="closeTr069Modal()" class="px-4 py-2 text-sm text-gray-600 bg-gray-100 rounded-xl hover:bg-gray-200 transition-colors">
                Tutup
            </button>
        </div>
    </div>
</div>

{{-- Modal Pilih ONT --}}
<div id="modal-ont" class="hidden fixed inset-0 flex items-center justify-center p-4" style="z-index:9999;background:rgba(0,0,0,0.6)"
     onclick="if(event.target===this) closeOntModal()">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-2xl flex flex-col max-h-[90vh]">
        {{-- Header --}}
        <div class="flex items-center justify-between px-5 py-4 border-b border-gray-100 shrink-0">
            <h3 class="font-semibold text-gray-800 flex items-center gap-2">
                <i class="fas fa-satellite-dish text-blue-500"></i> Pilih ONT / ONU
            </h3>
            <button onclick="closeOntModal()" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
        </div>

        {{-- Body --}}
        <div class="flex-1 overflow-y-auto px-5 py-4 space-y-4">

            {{-- OLT Selector --}}
            <div>
                <label class="text-xs font-semibold text-gray-600 uppercase tracking-wide">Pilih OLT</label>
                <select id="ont-olt-select" onchange="loadOntList()" class="mt-1 w-full px-3 py-2 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                    <option value="">-- Pilih OLT --</option>
                    @foreach($oltDevices as $olt)
                    <option value="{{ $olt->id }}" {{ $customer->olt_device_id == $olt->id ? 'selected' : '' }}>{{ $olt->name }}</option>
                    @endforeach
                </select>
            </div>

            {{-- Search + cache info --}}
            <div class="flex items-center gap-3">
                <div class="flex-1 relative">
                    <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-xs"></i>
                    <input id="ont-search" type="text" oninput="filterOnts()" placeholder="Cari port, ID, SN, deskripsi…"
                           class="w-full pl-8 pr-3 py-2 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <span id="ont-cache-badge" class="hidden text-[10px] px-2 py-1 rounded font-mono whitespace-nowrap"></span>
                <button id="ont-live-btn" onclick="loadOntList(true)" title="Ambil data terbaru dari OLT"
                        class="p-2 text-gray-400 hover:text-green-600 hover:bg-green-50 rounded-lg transition-colors hidden">
                    <i class="fas fa-bolt text-xs"></i>
                </button>
            </div>

            {{-- ONT Table --}}
            <div id="ont-table-wrap" class="border border-gray-200 rounded-xl overflow-hidden">
                <div id="ont-table-body" class="text-center text-gray-400 py-10 text-sm">
                    <i class="fas fa-satellite-dish text-gray-300 text-2xl mb-2 block"></i>
                    Pilih OLT untuk memuat daftar ONT
                </div>
            </div>
        </div>

        {{-- Footer --}}
        <div class="px-5 py-4 border-t border-gray-100 shrink-0 flex items-center justify-between gap-3">
            <button onclick="clearOntLink()" class="text-xs text-red-500 hover:text-red-700 transition-colors">
                <i class="fas fa-unlink mr-1"></i> Hapus Tautan ONT
            </button>
            <button onclick="closeOntModal()" class="px-4 py-2 text-sm text-gray-600 bg-gray-100 rounded-xl hover:bg-gray-200 transition-colors">
                Tutup
            </button>
        </div>
    </div>
</div>

{{-- Modal Ganti Modem --}}
<div id="modal-ganti-modem" class="hidden fixed inset-0 flex items-center justify-center p-4" style="z-index:9999;background:rgba(0,0,0,0.6)"
     onclick="if(event.target===this) closeGantiModemModal()">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-2xl flex flex-col" style="max-height:90vh">
        <div class="flex items-center justify-between px-5 py-4 border-b border-gray-100 shrink-0">
            <h3 class="font-semibold text-gray-800 flex items-center gap-2">
                <i class="fas fa-exchange-alt text-orange-500"></i> Ganti Modem / ONU
            </h3>
            <button onclick="closeGantiModemModal()" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
        </div>

        <div class="flex-1 overflow-y-auto px-5 py-4 space-y-4">

            {{-- OLT + Mode + Tombol Load --}}
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="text-xs font-semibold text-gray-600 uppercase tracking-wide">OLT Device</label>
                    <select id="gm-olt-select"
                            class="mt-1 w-full px-3 py-2 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-orange-400 bg-white">
                        <option value="">-- Pilih OLT --</option>
                        @foreach($oltDevices as $olt)
                        <option value="{{ $olt->id }}" {{ $customer->olt_device_id == $olt->id ? 'selected' : '' }}>{{ $olt->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="text-xs font-semibold text-gray-600 uppercase tracking-wide">Mode</label>
                    <select id="gm-mode"
                            class="mt-1 w-full px-3 py-2 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-orange-400 bg-white">
                        <option value="registered">ONU Terdaftar</option>
                        <option value="unregistered">ONU Unregister</option>
                    </select>
                </div>
            </div>
            <button type="button" onclick="loadGantiModemList(false)"
                    style="width:100%;padding:9px 16px;background:#ea580c;color:#fff;border:none;border-radius:10px;font-size:13px;font-weight:600;cursor:pointer;display:flex;align-items:center;justify-content:center;gap:8px"
                    onmouseover="this.style.background='#c2410c'" onmouseout="this.style.background='#ea580c'">
                <i class="fas fa-satellite-dish" style="font-size:11px"></i> Load Data ONU
            </button>

            {{-- Search (only for registered) --}}
            <div id="gm-search-wrap" class="flex items-center gap-3" style="display:none!important">
                <div class="flex-1 relative">
                    <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-xs"></i>
                    <input id="gm-search" type="text" oninput="filterGmList()" placeholder="Cari port, ID, SN, deskripsi…"
                           class="w-full pl-8 pr-3 py-2 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-orange-400">
                </div>
                <span id="gm-cache-badge" class="hidden text-[10px] px-2 py-1 rounded font-mono whitespace-nowrap"></span>
                <button id="gm-refresh-btn" onclick="loadGantiModemList(true)" title="Refresh dari OLT"
                        class="p-2 text-gray-400 hover:text-green-600 hover:bg-green-50 rounded-lg transition-colors hidden">
                    <i class="fas fa-bolt text-xs"></i>
                </button>
            </div>

            {{-- List --}}
            <div class="border border-gray-200 rounded-xl overflow-x-auto">
                <div id="gm-list-body" class="text-center text-gray-400 py-10 text-sm">
                    <i class="fas fa-satellite-dish text-gray-300 text-2xl mb-2 block"></i>
                    Pilih OLT untuk memuat daftar ONU
                </div>
            </div>
        </div>

        <div class="px-5 py-4 border-t border-gray-100 shrink-0 flex justify-end">
            <button onclick="closeGantiModemModal()" class="px-4 py-2 text-sm text-gray-600 bg-gray-100 rounded-xl hover:bg-gray-200 transition-colors">
                Tutup
            </button>
        </div>
    </div>
</div>

{{-- Modal Edit Data Lapangan --}}
@php
    $oltDevicesJson2 = $oltDevices->map(fn($o) => ['id'=>$o->id,'name'=>$o->name,'type'=>$o->device_type])->values()->toJson();
    $currentOltType2 = $customer->oltDevice?->device_type === 'lainnya' ? 'epon' : 'gpon';
@endphp
<div id="modal-edit-lapangan" class="hidden fixed inset-0 flex items-center justify-center p-4" style="z-index:9999;background:rgba(0,0,0,0.6)">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-2xl max-h-[90vh] overflow-y-auto">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100">
            <h2 class="text-base font-bold text-gray-800 flex items-center gap-2">
                <i class="fas fa-network-wired text-purple-500"></i> Edit Data Lapangan
            </h2>
            <button type="button" onclick="document.getElementById('modal-edit-lapangan').classList.add('hidden')"
                    class="text-gray-400 hover:text-gray-600 p-1 rounded-lg hover:bg-gray-100">
                <i class="fas fa-times"></i>
            </button>
        </div>
        <form method="POST" action="{{ route('customers.update-technical', $customer) }}">
            @csrf
            @php
                $initConnType = $customer->connection_type
                    ?: ($customer->pppoe_username ? 'pppoe' : ($customer->ip_address ? 'static' : 'pppoe'));
            @endphp
            <div class="px-6 py-5 space-y-5"
                 x-data="{
                     connType: '{{ $initConnType }}',
                     oltType: '{{ $currentOltType2 }}',
                     oltDeviceId: '{{ $customer->olt_device_id }}',
                     allOlts: {{ $oltDevicesJson2 }},
                     get filteredOlts() {
                         return this.allOlts.filter(o => this.oltType === 'epon' ? o.type === 'lainnya' : o.type === 'olt');
                     }
                 }">

                {{-- Jenis Koneksi --}}
                <div>
                    <h4 class="text-sm font-semibold text-gray-700 mb-2 flex items-center gap-1.5">
                        <i class="fas fa-network-wired text-purple-400 text-xs"></i> Jenis Koneksi
                    </h4>
                    <div class="grid grid-cols-2 gap-2">
                        <label class="flex items-center gap-2 px-3 py-2 border rounded-lg cursor-pointer transition-colors"
                               :class="connType === 'pppoe' ? 'border-blue-500 bg-blue-50' : 'border-gray-200 hover:bg-gray-50'">
                            <input type="radio" name="connection_type" value="pppoe" x-model="connType" class="text-blue-600">
                            <div>
                                <p class="text-sm font-semibold text-gray-800"><i class="fas fa-key text-blue-500 text-xs mr-1"></i> PPPoE</p>
                                <p class="text-[10px] text-gray-400">Username & password</p>
                            </div>
                        </label>
                        <label class="flex items-center gap-2 px-3 py-2 border rounded-lg cursor-pointer transition-colors"
                               :class="connType === 'static' ? 'border-purple-500 bg-purple-50' : 'border-gray-200 hover:bg-gray-50'">
                            <input type="radio" name="connection_type" value="static" x-model="connType" class="text-purple-600">
                            <div>
                                <p class="text-sm font-semibold text-gray-800"><i class="fas fa-fingerprint text-purple-500 text-xs mr-1"></i> Static IP</p>
                                <p class="text-[10px] text-gray-400">IP + gateway + DNS</p>
                            </div>
                        </label>
                    </div>
                </div>

                {{-- MikroTik (selalu tampil) --}}
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1">Pilih Mikrotik</label>
                    <select name="mikrotik_device_id" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-purple-500 bg-white">
                        <option value="">-- Tidak Ada --</option>
                        @foreach($mikrotikDevices as $mt)
                        <option value="{{ $mt->id }}" {{ $customer->mikrotik_device_id == $mt->id ? 'selected' : '' }}>{{ $mt->name }} ({{ $mt->host }})</option>
                        @endforeach
                    </select>
                </div>

                {{-- PPPoE Fields (tampil saat connType === 'pppoe') --}}
                <div x-show="connType === 'pppoe'" x-cloak>
                    <h4 class="text-sm font-semibold text-gray-700 mb-3 flex items-center gap-1.5">
                        <i class="fas fa-plug text-blue-400 text-xs"></i> Koneksi PPPoE
                    </h4>
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-semibold text-gray-600 mb-1">PPPoE Username</label>
                            <input type="text" name="pppoe_username" value="{{ $customer->pppoe_username }}"
                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 font-mono">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-600 mb-1">PPPoE Password</label>
                            <input type="text" name="pppoe_password" value="{{ $customer->pppoe_password }}"
                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 font-mono">
                        </div>
                    </div>
                </div>

                {{-- Static IP Fields (tampil saat connType === 'static') --}}
                <div x-show="connType === 'static'" x-cloak>
                    <h4 class="text-sm font-semibold text-gray-700 mb-3 flex items-center gap-1.5">
                        <i class="fas fa-fingerprint text-purple-400 text-xs"></i> Konfigurasi Static IP
                    </h4>
                    <p class="text-[11px] text-purple-700 bg-purple-50 border border-purple-100 rounded-lg px-3 py-2 mb-3">
                        <i class="fas fa-info-circle mr-1"></i>
                        Mengubah IP/limit paket akan otomatis di-sync ke Simple Queue MikroTik.
                    </p>
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-semibold text-gray-600 mb-1">IP Address <span class="text-red-500">*</span></label>
                            <input type="text" name="ip_address" value="{{ $customer->ip_address }}"
                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-purple-500 font-mono"
                                   placeholder="192.168.1.10">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-600 mb-1">Netmask <span class="text-red-500">*</span></label>
                            <input type="text" name="netmask" value="{{ $customer->netmask }}"
                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-purple-500 font-mono"
                                   placeholder="255.255.255.0">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-600 mb-1">Gateway <span class="text-red-500">*</span></label>
                            <input type="text" name="gateway" value="{{ $customer->gateway }}"
                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-purple-500 font-mono"
                                   placeholder="192.168.1.1">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-600 mb-1">DNS <span class="text-red-500">*</span></label>
                            <input type="text" name="dns" value="{{ $customer->dns }}"
                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-purple-500 font-mono"
                                   placeholder="8.8.8.8, 1.1.1.1">
                        </div>
                    </div>
                </div>

                {{-- VLAN (untuk kedua jenis koneksi) --}}
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1 flex items-center gap-1.5">
                        <i class="fas fa-diagram-project text-purple-400 text-xs"></i> VLAN
                    </label>
                    <select name="vlan"
                            class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-purple-500 bg-white">
                        <option value="">— Tidak Diatur —</option>
                        @foreach(($vlans ?? collect()) as $vl)
                        <option value="{{ $vl->vlan_id }}" {{ (string) $customer->vlan === (string) $vl->vlan_id ? 'selected' : '' }}>
                            {{ $vl->vlan_id }}{{ $vl->name ? ' — ' . $vl->name : '' }}
                        </option>
                        @endforeach
                    </select>
                </div>

                <div class="border-t border-gray-100 pt-5">
                    <h4 class="text-sm font-semibold text-gray-700 mb-3 flex items-center gap-1.5">
                        <i class="fas fa-server text-orange-400 text-xs"></i> OLT & Modem
                    </h4>
                    <div class="grid grid-cols-2 gap-4">
                        <div class="col-span-2">
                            <label class="block text-xs font-semibold text-gray-600 mb-1">ODP</label>
                            @include('customers._odp_select', ['selectedId' => $customer->odp_id, 'odps' => $odps])
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-600 mb-1">Jenis OLT</label>
                            <select x-model="oltType" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-purple-500 bg-white">
                                <option value="gpon">GPON</option>
                                <option value="epon">EPON</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-600 mb-1">Perangkat OLT</label>
                            <select name="olt_device_id" x-model="oltDeviceId" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-purple-500 bg-white">
                                <option value="">-- Tidak Ada --</option>
                                <template x-for="o in filteredOlts" :key="o.id">
                                    <option :value="o.id" :selected="oltDeviceId == o.id" x-text="o.name"></option>
                                </template>
                            </select>
                        </div>
                        <div x-show="oltType !== 'epon'">
                            <label class="block text-xs font-semibold text-gray-600 mb-1">Port</label>
                            <input type="text" name="olt_port" value="{{ $customer->olt_port }}"
                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-purple-500 font-mono"
                                   placeholder="1/1/1">
                        </div>
                        <div x-show="oltType !== 'epon'">
                            <label class="block text-xs font-semibold text-gray-600 mb-1">ONU ID</label>
                            <input type="text" name="olt_ont_id" value="{{ $customer->olt_ont_id }}"
                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-purple-500 font-mono"
                                   placeholder="1">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-600 mb-1">OLT S/N</label>
                            <input type="text" name="olt_sn" value="{{ $customer->olt_sn }}"
                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-purple-500 font-mono"
                                   placeholder="Serial number OLT">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-600 mb-1">S/N Modem</label>
                            <input type="text" name="modem_sn" value="{{ $customer->modem_sn }}"
                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-purple-500 font-mono"
                                   placeholder="Serial number modem">
                        </div>
                    </div>
                </div>
            </div>

            <div class="flex justify-end gap-3 px-6 py-4 border-t border-gray-100 bg-gray-50 rounded-b-2xl">
                <button type="button" onclick="document.getElementById('modal-edit-lapangan').classList.add('hidden')"
                        class="px-4 py-2 text-sm text-gray-600 bg-white border border-gray-300 rounded-xl hover:bg-gray-50 transition-colors">
                    Batal
                </button>
                <button type="submit"
                        class="px-4 py-2 text-sm text-white bg-purple-600 rounded-xl hover:bg-purple-700 transition-colors font-medium">
                    <i class="fas fa-save mr-1.5"></i> Simpan
                </button>
            </div>
        </form>
    </div>
</div>

{{-- Modal Edit WiFi TR-069 --}}
@if($customer->genieacs_device_id)
<div id="modal-wifi-edit" class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-sm">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100">
            <h3 class="font-bold text-gray-800 flex items-center gap-2">
                <i class="fas fa-wifi text-violet-500"></i> Edit WiFi
            </h3>
            <button onclick="closeWifiEditModal()" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
        </div>
        <div class="px-6 py-5 space-y-4">
            <div id="wifi-edit-alert" class="hidden text-sm px-3 py-2 rounded-lg"></div>
            <div>
                <label class="block text-xs font-semibold text-gray-600 mb-1.5">SSID (Nama WiFi)</label>
                <input type="text" id="wifi-ssid-input" maxlength="32" placeholder="Nama WiFi..."
                       class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-violet-500">
            </div>
            <div>
                <label class="block text-xs font-semibold text-gray-600 mb-1.5">Password WiFi</label>
                <div class="relative">
                    <input type="password" id="wifi-pass-input" maxlength="64" placeholder="Min. 8 karakter..."
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-violet-500 pr-10">
                    <button type="button" onclick="toggleWifiPassVisibility()"
                            class="absolute right-2.5 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-600">
                        <i id="wifi-pass-eye" class="fas fa-eye text-xs"></i>
                    </button>
                </div>
                <p class="text-[10px] text-gray-400 mt-1">Minimal 8 karakter</p>
            </div>
            <div class="bg-amber-50 border border-amber-200 rounded-lg px-3 py-2">
                <p class="text-xs text-amber-700"><i class="fas fa-triangle-exclamation mr-1"></i>Perubahan langsung dikirim ke perangkat. Semua perangkat yang terhubung ke WiFi ini akan terputus.</p>
            </div>
        </div>
        <div class="flex justify-end gap-2 px-6 py-4 border-t border-gray-100">
            <button onclick="closeWifiEditModal()" class="px-4 py-2 text-sm text-gray-600 border border-gray-200 rounded-xl hover:bg-gray-50">Batal</button>
            <button onclick="submitWifiEdit()" id="btn-wifi-save"
                    class="inline-flex items-center gap-2 px-4 py-2 text-sm bg-violet-600 text-white rounded-xl hover:bg-violet-700 transition-colors">
                <i class="fas fa-paper-plane text-xs"></i> Kirim ke Perangkat
            </button>
        </div>
    </div>
</div>
@endif

{{-- Modal Pending Jatuh Tempo (set/ubah pending due date invoice) --}}
<div id="modal-pending-due" class="hidden fixed inset-0 flex items-center justify-center p-4" style="z-index:99998;background:rgba(0,0,0,0.45)"
     onclick="if(event.target===this) closePendingModal()">
    <div style="background:#fff;border-radius:18px;box-shadow:0 25px 60px rgba(0,0,0,0.2);width:100%;max-width:380px;overflow:hidden">
        <form id="form-pending-due" method="POST">
            @csrf
            <div style="padding:28px 24px 20px;text-align:center">
                <div style="width:54px;height:54px;background:#fffbeb;border-radius:50%;display:flex;align-items:center;justify-content:center;margin:0 auto 14px">
                    <i class="fas fa-clock" style="color:#d97706;font-size:22px"></i>
                </div>
                <p style="font-size:15px;font-weight:700;color:#111827;margin:0 0 4px">Pending Jatuh Tempo</p>
                <p style="font-size:13px;color:#6b7280;margin:0 0 6px;line-height:1.5">Undur jatuh tempo tagihan <span id="pending-inv-no" style="font-weight:600;color:#374151"></span> ke tanggal baru. Selama masa pending, pelanggan tidak akan diisolir otomatis.</p>
                <div style="text-align:left;margin-top:14px">
                    <label style="display:block;font-size:12px;font-weight:600;color:#374151;margin-bottom:6px">Dipending Hingga Tanggal</label>
                    <input type="date" name="pending_due_date" id="input-pending-due-date"
                           min="{{ now()->addDay()->format('Y-m-d') }}" required
                           style="width:100%;padding:10px 14px;border:1.5px solid #d1d5db;border-radius:10px;font-size:13px;outline:none;box-sizing:border-box;color:#111827">
                </div>
            </div>
            <div style="display:flex;gap:10px;padding:0 24px 24px">
                <button type="button" onclick="closePendingModal()"
                        style="flex:1;background:#f3f4f6;color:#374151;padding:10px 16px;border-radius:10px;border:none;cursor:pointer;font-size:13px;font-weight:500">Batal</button>
                <button type="submit"
                        style="flex:1;background:#d97706;color:#fff;padding:10px 16px;border-radius:10px;border:none;cursor:pointer;font-size:13px;font-weight:600">
                    <i class="fas fa-save" style="margin-right:6px"></i>Simpan
                </button>
            </div>
        </form>
    </div>
</div>

@push('scripts')
<script>
// ── Modal Pending Jatuh Tempo ──────────────────────────────────────────────
function openPendingModal(actionUrl, existingDate, invoiceNo) {
    const form = document.getElementById('form-pending-due');
    form.action = actionUrl;
    document.getElementById('input-pending-due-date').value = existingDate || '';
    document.getElementById('pending-inv-no').textContent = invoiceNo || '';
    document.getElementById('modal-pending-due').classList.remove('hidden');
}
function closePendingModal() {
    document.getElementById('modal-pending-due').classList.add('hidden');
}
document.addEventListener('keydown', e => { if (e.key === 'Escape') closePendingModal(); });
</script>
@endpush

@push('scripts')
<script>
// ── Kartu Lokasi Peta ─────────────────────────────────────────────────────
// Leaflet dimuat on-demand (layout admin tak menyertakannya).
function ensureLeaflet(cb) {
    if (window.L) return cb();
    if (!document.getElementById('leaflet-css')) {
        const link = document.createElement('link');
        link.id = 'leaflet-css'; link.rel = 'stylesheet';
        link.href = 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.css';
        document.head.appendChild(link);
    }
    if (!document.getElementById('leaflet-js')) {
        const s = document.createElement('script');
        s.id = 'leaflet-js'; s.src = 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.js';
        s.onload = () => cb();
        document.body.appendChild(s);
    } else {
        const wait = setInterval(() => { if (window.L) { clearInterval(wait); cb(); } }, 100);
    }
}
function initCustMap() {
    const el = document.getElementById('cust-map');
    if (!el) return;
    const lat = parseFloat(el.dataset.lat), lng = parseFloat(el.dataset.lng);
    if (isNaN(lat) || isNaN(lng)) return;
    ensureLeaflet(() => {
        const map = L.map(el, { scrollWheelZoom: false }).setView([lat, lng], 17);
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: 19, attribution: '© OpenStreetMap'
        }).addTo(map);
        L.marker([lat, lng]).addTo(map);
        setTimeout(() => map.invalidateSize(), 200);
    });
}
function copyMapsLink(btn, link) {
    const done = () => {
        const old = btn.innerHTML;
        btn.innerHTML = '<i class="fas fa-check"></i> Tersalin';
        setTimeout(() => { btn.innerHTML = old; }, 1500);
    };
    if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(link).then(done).catch(() => { window.prompt('Salin link:', link); });
    } else {
        window.prompt('Salin link:', link);
    }
}
document.addEventListener('DOMContentLoaded', initCustMap);

function fmtBytes(bytes) {
    if (!bytes || bytes <= 0) return '0 B';
    const units = ['B','KB','MB','GB','TB'];
    const i = Math.min(Math.floor(Math.log(bytes) / Math.log(1024)), units.length - 1);
    return (bytes / Math.pow(1024, i)).toFixed(2) + ' ' + units[i];
}

@if($customer->pppoe_username)
// Alpine component: grafik traffic real-time pakai Chart.js (sudah di-load di layout app).
// PPPoE Live traffic widget — pola sama persis dengan Mikrotik monitor:
// vanilla JS, chart eager-built saat user klik tombol pertama, polling 2 detik.
(function() {
    const wrap = document.getElementById('pppoe-live-widget');
    if (!wrap) return;

    const URL          = wrap.dataset.url;
    const MODEM_URL    = wrap.dataset.modemUrl;
    const canvasEl     = document.getElementById('pppoe-live-chart');
    const toggleBtn    = document.getElementById('pppoe-live-toggle');
    const toggleIcon   = document.getElementById('pppoe-live-toggle-icon');
    const toggleLabel  = document.getElementById('pppoe-live-toggle-label');
    const badgeEl      = document.getElementById('pppoe-live-badge');
    const rxEl         = document.getElementById('pppoe-live-rx');
    const txEl         = document.getElementById('pppoe-live-tx');
    const hintEl       = document.getElementById('pppoe-live-hint');
    const errEl        = document.getElementById('pppoe-live-error');
    const modemLink    = document.getElementById('pppoe-live-modem');
    const modemLabel   = document.getElementById('pppoe-live-modem-label');

    const MAX_POINTS = 30;
    // Array referensi yang DIPEGANG oleh Chart.js (jangan replace, hanya mutate)
    const labels = [], rxSeries = [], txSeries = [];

    let chart   = null;
    let timer   = null;
    let running = false;

    function fmtBps(bps) {
        if (!bps || bps <= 0) return '0 bps';
        const units = ['bps','Kbps','Mbps','Gbps'];
        const i = Math.min(Math.floor(Math.log(bps) / Math.log(1000)), units.length - 1);
        return (bps / Math.pow(1000, i)).toFixed(i === 0 ? 0 : 2) + ' ' + units[i];
    }

    function showError(msg) {
        if (!msg) { errEl.classList.add('hidden'); errEl.textContent = ''; return; }
        errEl.textContent = msg; errEl.classList.remove('hidden');
    }

    function ensureChart() {
        if (chart) return true;
        if (typeof Chart === 'undefined') { showError('Chart.js belum termuat.'); return false; }
        if (!canvasEl) { showError('Canvas grafik tidak ditemukan.'); return false; }
        try {
            chart = new Chart(canvasEl.getContext('2d'), {
                type: 'line',
                data: {
                    labels: labels,
                    datasets: [
                        { label: 'Download (RX)', data: rxSeries, borderColor: '#2563eb', backgroundColor: 'rgba(37,99,235,0.10)', borderWidth: 2, tension: 0.35, fill: true, pointRadius: 0 },
                        { label: 'Upload (TX)',   data: txSeries, borderColor: '#ea580c', backgroundColor: 'rgba(234,88,12,0.10)',  borderWidth: 2, tension: 0.35, fill: true, pointRadius: 0 },
                    ]
                },
                options: {
                    responsive: true, maintainAspectRatio: false, animation: false,
                    interaction: { mode: 'index', intersect: false },
                    plugins: {
                        legend: { display: true, labels: { boxWidth: 10, font: { size: 11 } } },
                        tooltip: { callbacks: { label: c => ' ' + c.dataset.label + ': ' + fmtBps(c.parsed.y) } }
                    },
                    scales: {
                        x: { ticks: { maxTicksLimit: 6, font: { size: 9 }, color: '#94a3b8' }, grid: { display: false } },
                        y: { beginAtZero: true, ticks: { callback: v => fmtBps(v), font: { size: 9 }, color: '#94a3b8' }, grid: { color: '#e5e7eb55' } }
                    }
                }
            });
            return true;
        } catch (err) {
            console.error('ensureChart error:', err);
            chart = null;
            showError('Gagal inisialisasi grafik: ' + (err?.message || err || 'unknown'));
            return false;
        }
    }

    async function poll() {
        // Tab tidak terlihat → jangan bebani MikroTik dengan login sia-sia.
        if (document.visibilityState !== 'visible') return;
        try {
            const res = await fetch(URL, {
                headers: { 'Accept':'application/json', 'X-Requested-With':'XMLHttpRequest' },
                credentials: 'same-origin',
            });
            if (!res.ok) { showError('Server error ' + res.status); return; }
            const data = await res.json();
            if (!data.online) {
                showError('Sesi PPPoE belum aktif atau interface tidak ditemukan.');
                return;
            }
            showError('');

            const rx = data.rx_bps || 0;
            const tx = data.tx_bps || 0;
            rxEl.textContent = fmtBps(rx);
            txEl.textContent = fmtBps(tx);

            // Update tombol Remote Modem dengan IP sesi PPPoE yang terdeteksi
            if (data.session_ip) {
                modemLink.href  = 'http://' + data.session_ip;
                modemLink.title = 'Buka http://' + data.session_ip + ' di tab baru';
                modemLabel.textContent = 'Remote Modem · ' + data.session_ip;
            }

            const tLabel = new Date().toLocaleTimeString('id-ID', { hour:'2-digit', minute:'2-digit', second:'2-digit' });
            // Mutate array (jangan replace) supaya Chart.js terus pegang referensi yang sama
            labels.push(tLabel);   rxSeries.push(rx); txSeries.push(tx);
            if (labels.length > MAX_POINTS) { labels.shift(); rxSeries.shift(); txSeries.shift(); }

            if (chart) {
                try { chart.update('none'); }
                catch (chartErr) {
                    console.warn('Chart update failed, rebuilding:', chartErr);
                    try { chart.destroy(); } catch {}
                    chart = null;
                    ensureChart();
                }
            }
        } catch (e) {
            showError('Gagal hubungi server: ' + (e?.message || e || 'koneksi terputus'));
            console.error('PPPoE poll error:', e);
        }
    }

    function start() {
        if (running) return;
        running = true;
        toggleIcon.className = 'fas fa-pause text-[11px]';
        toggleLabel.textContent = 'Stop';
        toggleBtn.classList.remove('bg-indigo-50','text-indigo-600','hover:bg-indigo-100');
        toggleBtn.classList.add('bg-red-50','text-red-600','hover:bg-red-100');
        badgeEl.classList.remove('hidden');
        if (hintEl) hintEl.classList.add('hidden');

        // Build chart lazy saat tombol diklik — saat ini canvas dipastikan visible
        // (user sudah berada di tab Data Teknis untuk melihat widget).
        // Defer 1 frame agar layout sudah settle.
        requestAnimationFrame(() => {
            ensureChart();
            poll();
            timer = setInterval(poll, 15000);
        });
    }

    function stop() {
        if (!running) return;
        running = false;
        if (timer) { clearInterval(timer); timer = null; }
        toggleIcon.className = 'fas fa-play text-[11px]';
        toggleLabel.textContent = 'Cek Traffik';
        toggleBtn.classList.remove('bg-red-50','text-red-600','hover:bg-red-100');
        toggleBtn.classList.add('bg-indigo-50','text-indigo-600','hover:bg-indigo-100');
        badgeEl.classList.add('hidden');
    }

    toggleBtn.addEventListener('click', () => running ? stop() : start());

    // Auto-fetch sekali untuk update tombol Remote Modem dengan IP sesi (kalau ada).
    // Tidak start polling otomatis.
    fetch(URL, { headers: { 'Accept':'application/json', 'X-Requested-With':'XMLHttpRequest' }, credentials:'same-origin' })
        .then(r => r.ok ? r.json() : null)
        .then(d => {
            if (d && d.online && d.session_ip) {
                modemLink.href  = 'http://' + d.session_ip;
                modemLink.title = 'Buka http://' + d.session_ip + ' di tab baru';
                modemLabel.textContent = 'Remote Modem · ' + d.session_ip;
            }
        })
        .catch(() => {});
})();

async function checkPppoeSession() {
    const badge    = document.getElementById('pppoe-status-badge');
    const label    = document.getElementById('pppoe-status-label');
    const icon     = document.getElementById('pppoe-refresh-icon');
    const btnLabel = document.getElementById('pppoe-btn-label');

    badge.className = 'inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold bg-gray-100 text-gray-500';
    badge.querySelector('span').className = 'w-2 h-2 rounded-full bg-gray-400 animate-pulse';
    label.textContent   = 'Memeriksa…';
    icon.className      = 'fas fa-rotate-right text-xs animate-spin';
    btnLabel.textContent = 'Memeriksa…';

    try {
        const res  = await fetch('{{ route('customers.pppoe-session', $customer) }}');
        const data = await res.json();

        if (data.online) {
            badge.className = 'inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold bg-green-100 text-green-700';
            badge.querySelector('span').className = 'w-2 h-2 rounded-full bg-green-500';
            label.textContent = 'Online';

            document.getElementById('pppoe-address').textContent   = data.address || '-';
            const macEl = document.getElementById('pppoe-mac');
            if (macEl) macEl.textContent = (data.mac || data.caller || '-');
            document.getElementById('pppoe-uptime').textContent    = data.uptime  || '-';
            document.getElementById('pppoe-bytes-out').textContent = fmtBytes(data.bytes_out || 0);
            document.getElementById('pppoe-bytes-in').textContent  = fmtBytes(data.bytes_in  || 0);
            document.getElementById('pppoe-live').classList.remove('hidden');

            // Refresh stored usage display — pakai akumulasi bulanan (tahan reconnect),
            // bukan counter sesi saat ini. Fallback ke sesi bila field belum ada.
            const storedOut = document.getElementById('stored-bytes-out');
            const storedIn  = document.getElementById('stored-bytes-in');
            const accOut = data.stored_bytes_out ?? data.bytes_out ?? 0;
            const accIn  = data.stored_bytes_in  ?? data.bytes_in  ?? 0;
            if (storedOut) storedOut.textContent = fmtBytes(accOut);
            if (storedIn)  storedIn.textContent  = fmtBytes(accIn);
        } else {
            badge.className = 'inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold bg-red-100 text-red-600';
            badge.querySelector('span').className = 'w-2 h-2 rounded-full bg-red-500';
            label.textContent = 'Offline';
            document.getElementById('pppoe-live').classList.add('hidden');
        }

        // Info PPP secret (last disconnect + comment) — tampil online/offline
        renderPppoeSecret(data);
    } catch (e) {
        badge.className = 'inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold bg-gray-100 text-gray-400';
        badge.querySelector('span').className = 'w-2 h-2 rounded-full bg-gray-300';
        label.textContent = 'Gagal cek';
    } finally {
        icon.className       = 'fas fa-circle-dot text-xs';
        btnLabel.textContent = 'Cek Online';
    }
}

// Tampilkan Last Disconnect + Comment dari PPP secret.
function renderPppoeSecret(data) {
    const box = document.getElementById('pppoe-secret-info');
    if (!box) return;
    let any = false;

    const setRow = (rowId, valId, val) => {
        const row = document.getElementById(rowId);
        const el  = document.getElementById(valId);
        if (val) { el.textContent = val; row.classList.remove('hidden'); any = true; }
        else { row.classList.add('hidden'); }
    };

    setRow('pppoe-lastdc-row',     'pppoe-lastdc',     data.last_logged_out || null);
    setRow('pppoe-lastcaller-row', 'pppoe-lastcaller', data.last_caller_id || null);
    setRow('pppoe-dcreason-row',   'pppoe-dcreason',   data.last_disconnect_reason || null);
    setRow('pppoe-comment-row',  'pppoe-comment',  data.comment || null);

    box.classList.toggle('hidden', !any);
}

// Auto cek online saat halaman detail dibuka (tak perlu klik tombol).
document.addEventListener('DOMContentLoaded', () => {
    if (typeof checkPppoeSession === 'function') checkPppoeSession();
});
@endif

@if($customer->olt_port && $customer->olt_ont_id)
const ONU_URL         = '{{ route('customers.onu-detail', $customer) }}';
const ONU_POWER_URL   = '{{ route('customers.onu-power', $customer) }}';
const ONU_REBOOT_URL  = '{{ route('customers.onu-reboot', $customer) }}';
const ONU_PUSH_ACS_URL = '{{ route('customers.onu-push-acs', $customer) }}';
@endif

@if($customer->pppoe_username || $isStatic)
const PING_URL = '{{ route('customers.ping', $customer) }}';

async function pingCustomer() {
    const btn  = document.getElementById('btn-ping-cust');
    const icon = document.getElementById('icon-ping');
    const out  = document.getElementById('ping-result');
    if (!btn || !out) return;

    btn.disabled = true;
    icon.className = 'fas fa-spinner animate-spin text-[11px]';
    out.innerHTML = '<p class="text-xs text-gray-400 flex items-center justify-center gap-2 py-3"><i class="fas fa-spinner fa-spin"></i> Mengirim ping via MikroTik...</p>';

    try {
        const res  = await fetch(PING_URL, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' });
        const data = await res.json();

        if (!data.success) {
            out.innerHTML = `<div class="bg-red-50 border border-red-200 rounded-lg px-3 py-3 text-xs text-left">
                <p class="font-semibold text-red-700"><i class="fas fa-exclamation-circle"></i> Gagal Ping</p>
                <p class="text-red-600 mt-1">${data.message || data.error || 'Tidak ada respons.'}</p>
            </div>`;
            return;
        }

        const lossColor = data.packet_loss_pct === 0  ? 'text-emerald-700 bg-emerald-100' :
                          data.packet_loss_pct <= 25 ? 'text-yellow-700 bg-yellow-100'  :
                          data.packet_loss_pct <= 75 ? 'text-orange-700 bg-orange-100' :
                                                       'text-red-700 bg-red-100';
        const avgColor = (data.avg === null) ? 'text-gray-500' :
                         data.avg < 50  ? 'text-emerald-600' :
                         data.avg < 150 ? 'text-yellow-600' : 'text-red-600';
        const fmtMs = v => v === null || v === undefined ? '—' : `${Number(v).toFixed(2)} ms`;

        const packetRows = (data.packets || []).map((p, i) => {
            const ok = p.time !== null && p.time !== undefined;
            return `<tr class="${ok ? '' : 'text-red-500'}">
                <td class="px-2 py-1">${p.seq ?? i + 1}</td>
                <td class="px-2 py-1 font-mono">${ok ? fmtMs(p.time) : 'timeout'}</td>
                <td class="px-2 py-1 font-mono text-gray-500">${p.ttl ?? '—'}</td>
                <td class="px-2 py-1 text-[10px]">${p.status}</td>
            </tr>`;
        }).join('');

        out.innerHTML = `<div class="space-y-3 text-left">
            <div class="grid grid-cols-2 gap-3">
                <div class="bg-cyan-50 rounded-xl px-3 py-2">
                    <p class="text-[10px] text-cyan-600 font-semibold uppercase tracking-wide">Target</p>
                    <p class="text-sm font-bold text-cyan-700 font-mono">${data.ip || '—'}</p>
                    <p class="text-[10px] text-gray-500 mt-0.5">${data.pppoe_user || ''}</p>
                </div>
                <div class="rounded-xl px-3 py-2 ${lossColor}">
                    <p class="text-[10px] font-semibold uppercase tracking-wide opacity-80">Packet Loss</p>
                    <p class="text-sm font-bold">${data.packet_loss_pct}% (${data.lost}/${data.sent})</p>
                </div>
            </div>
            <div class="grid grid-cols-3 gap-2">
                <div class="bg-gray-50 rounded-lg px-3 py-2 text-center">
                    <p class="text-[10px] text-gray-500 uppercase">Min</p>
                    <p class="text-sm font-bold font-mono text-gray-700">${fmtMs(data.min)}</p>
                </div>
                <div class="bg-gray-50 rounded-lg px-3 py-2 text-center">
                    <p class="text-[10px] text-gray-500 uppercase">Avg</p>
                    <p class="text-sm font-bold font-mono ${avgColor}">${fmtMs(data.avg)}</p>
                </div>
                <div class="bg-gray-50 rounded-lg px-3 py-2 text-center">
                    <p class="text-[10px] text-gray-500 uppercase">Max</p>
                    <p class="text-sm font-bold font-mono text-gray-700">${fmtMs(data.max)}</p>
                </div>
            </div>
            <div class="border border-gray-100 rounded-lg overflow-hidden">
                <table class="w-full text-xs">
                    <thead class="bg-gray-50 text-gray-500">
                        <tr>
                            <th class="px-2 py-1.5 text-left font-semibold uppercase">#</th>
                            <th class="px-2 py-1.5 text-left font-semibold uppercase">Time</th>
                            <th class="px-2 py-1.5 text-left font-semibold uppercase">TTL</th>
                            <th class="px-2 py-1.5 text-left font-semibold uppercase">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">${packetRows || '<tr><td colspan="4" class="px-2 py-2 text-center text-gray-400">No packets</td></tr>'}</tbody>
                </table>
            </div>
            <p class="text-[10px] text-gray-400 text-right flex items-center justify-end gap-1">
                <i class="fas fa-server"></i> via ${data.mikrotik || 'MikroTik'} · <i class="fas fa-clock"></i> ${new Date().toLocaleTimeString('id-ID')}
            </p>
        </div>`;
    } catch (e) {
        out.innerHTML = `<p class="text-xs text-red-600 py-3"><i class="fas fa-exclamation-circle"></i> Error: ${e.message}</p>`;
    } finally {
        btn.disabled = false;
        icon.className = 'fas fa-bolt text-[11px]';
    }
}
@endif

@if($customer->olt_port && $customer->olt_ont_id)

function signalColor(dbm) {
    if (dbm === null || dbm === undefined) return '#6b7280';
    if (dbm >= -20) return '#22c55e';
    if (dbm >= -25) return '#f59e0b';
    return '#ef4444';
}

// ── Cek Power ONT — kirim 'show pon power attenuation' ke OLT ─────────────
async function checkOnuPower() {
    const btn   = document.getElementById('btn-onu-power');
    const icon  = document.getElementById('icon-onu-power');
    const out   = document.getElementById('onu-power-result');
    if (!btn || !out) return;

    btn.disabled = true;
    icon.className = 'fas fa-spinner animate-spin text-[11px]';
    out.classList.remove('hidden');
    out.innerHTML = '<p class="text-xs text-gray-400 flex items-center gap-2 py-2"><i class="fas fa-spinner fa-spin"></i> Mengirim perintah ke OLT...</p>';

    try {
        const res  = await fetch(ONU_POWER_URL, {
            headers: { 'Accept': 'application/json' },
            credentials: 'same-origin'
        });
        const data = await res.json();

        if (!data.success) {
            out.innerHTML = `<div class="bg-red-50 border border-red-200 rounded-lg px-3 py-2.5 text-xs">
                <p class="font-semibold text-red-700"><i class="fas fa-exclamation-circle"></i> Gagal</p>
                <p class="text-red-600 mt-1">${data.message || 'Tidak dapat mengambil data power.'}</p>
                ${data.raw ? `<pre class="mt-2 p-2 bg-white border border-red-100 rounded text-[10px] font-mono text-gray-600 max-h-32 overflow-auto">${escapeHtml(data.raw)}</pre>` : ''}
            </div>`;
            return;
        }

        const up   = data.up   || {};
        const down = data.down || {};
        const onuRx = down.onu_rx;          // sinyal yang DITERIMA ONU dari OLT (downstream) — indikator utama kesehatan
        const onuTx = up.onu_tx;            // sinyal yang DIKIRIM ONU ke OLT (upstream)
        const oltRx = up.olt_rx;            // sinyal di OLT (diterima dari ONU)
        const oltTx = down.olt_tx;          // sinyal di OLT (dikirim ke ONU)
        const attDown = down.attenuation;
        const attUp   = up.attenuation;

        // Color & status berdasarkan ONU Rx power (DOWNSTREAM)
        const colorByDbm = (dbm) => {
            if (dbm === null || dbm === undefined) return { ring: 'ring-gray-200',  dot: 'bg-gray-400',    text: 'text-gray-600',    icon: 'fa-question',           label: 'N/A' };
            if (dbm >= -23) return { ring: 'ring-emerald-200', dot: 'bg-emerald-500', text: 'text-emerald-700', icon: 'fa-circle-check',       label: 'Excellent' };
            if (dbm >= -25) return { ring: 'ring-green-200',   dot: 'bg-green-500',   text: 'text-green-700',   icon: 'fa-thumbs-up',          label: 'Good' };
            if (dbm >= -27) return { ring: 'ring-yellow-200',  dot: 'bg-yellow-500',  text: 'text-yellow-700',  icon: 'fa-triangle-exclamation', label: 'Fair' };
            if (dbm >= -29) return { ring: 'ring-orange-200',  dot: 'bg-orange-500',  text: 'text-orange-700',  icon: 'fa-triangle-exclamation', label: 'Weak' };
            return { ring: 'ring-red-200', dot: 'bg-red-500', text: 'text-red-700', icon: 'fa-circle-xmark', label: 'Critical' };
        };
        const status = colorByDbm(onuRx);

        // Tabel sangat kompak: teks 7–8px, padding tipis. Tetap readable di desktop.
        const fmtCell    = v => (v === null || v === undefined) ? '<span class="text-gray-300">—</span>' : v.toFixed(2);
        const dirCell    = (icon, color, label, arrow) => `
            <td class="px-1.5 py-0.5 ${color} border-r border-gray-100">
                <span class="inline-flex items-center gap-1">
                    <i class="fas ${icon} text-[7px]"></i>
                    <span class="text-[8px] font-semibold uppercase tracking-wide">${label}</span>
                </span>
                <span class="block text-[7px] text-gray-400 font-normal normal-case leading-none">${arrow}</span>
            </td>
        `;

        out.innerHTML = `
            <div class="space-y-1">
                {{-- Status pill --}}
                <div class="flex items-center justify-between bg-gray-50 ring-1 ring-inset ${status.ring} rounded px-1.5 py-0.5">
                    <span class="inline-flex items-center gap-1">
                        <span class="relative flex h-1 w-1">
                            <span class="absolute inline-flex h-full w-full rounded-full ${status.dot} opacity-60 animate-ping"></span>
                            <span class="relative inline-flex rounded-full h-1 w-1 ${status.dot}"></span>
                        </span>
                        <span class="text-[7px] font-medium ${status.text} uppercase tracking-wider">Sinyal</span>
                        <span class="text-[8px] font-medium ${status.text}">${status.label}</span>
                    </span>
                    <span class="text-[7px] text-gray-500">ONU Rx: <span class="font-mono ${status.text}">${fmtCell(onuRx)}<span class="opacity-60 text-[6px] ml-0.5">dBm</span></span></span>
                </div>

                {{-- Tabel data sinyal --}}
                <div class="rounded border border-gray-100 overflow-hidden">
                    <table class="w-full text-[8px] leading-tight">
                        <thead>
                            <tr class="bg-gray-50 text-gray-500">
                                <th class="px-1.5 py-0.5 text-left font-semibold uppercase tracking-wide border-r border-gray-100">Arah</th>
                                <th class="px-1.5 py-0.5 text-right font-semibold uppercase tracking-wide border-r border-gray-100">Tx <span class="text-[6px] opacity-60">dBm</span></th>
                                <th class="px-1.5 py-0.5 text-right font-semibold uppercase tracking-wide border-r border-gray-100">Rx <span class="text-[6px] opacity-60">dBm</span></th>
                                <th class="px-1.5 py-0.5 text-right font-semibold uppercase tracking-wide">Atten <span class="text-[6px] opacity-60">dB</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr class="border-t border-gray-100 bg-blue-50/40">
                                ${dirCell('fa-arrow-down', 'text-blue-700', 'Downstream', 'OLT → ONU')}
                                <td class="px-1.5 py-0.5 text-right font-mono text-blue-700 border-r border-gray-100">${fmtCell(oltTx)}</td>
                                <td class="px-1.5 py-0.5 text-right font-mono ${status.text} border-r border-gray-100">${fmtCell(onuRx)}</td>
                                <td class="px-1.5 py-0.5 text-right font-mono text-blue-700">${fmtCell(attDown)}</td>
                            </tr>
                            <tr class="border-t border-gray-100 bg-orange-50/40">
                                ${dirCell('fa-arrow-up', 'text-orange-700', 'Upstream', 'ONU → OLT')}
                                <td class="px-1.5 py-0.5 text-right font-mono text-orange-700 border-r border-gray-100">${fmtCell(onuTx)}</td>
                                <td class="px-1.5 py-0.5 text-right font-mono text-orange-700 border-r border-gray-100">${fmtCell(oltRx)}</td>
                                <td class="px-1.5 py-0.5 text-right font-mono text-orange-700">${fmtCell(attUp)}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <p class="text-[7px] text-gray-300 text-right flex items-center justify-end gap-1">
                    <i class="fas fa-clock text-[6px]"></i> ${new Date().toLocaleString('id-ID')}
                </p>
            </div>
        `;
    } catch (e) {
        out.innerHTML = `<p class="text-xs text-red-600"><i class="fas fa-exclamation-circle"></i> Error: ${e.message}</p>`;
    } finally {
        btn.disabled = false;
        icon.className = 'fas fa-bolt-lightning text-[11px]';
    }
}

function escapeHtml(s) {
    const div = document.createElement('div');
    div.textContent = s;
    return div.innerHTML;
}

// ── Reboot ONU — kirim perintah 'reboot' di mode pon-onu-mng ke OLT ───────
async function rebootOnt() {
    if (!confirm('Reboot ONU pelanggan ini?\n\n• Koneksi pelanggan akan terputus 30–60 detik\n• Pastikan tidak sedang digunakan untuk hal penting\n\nLanjutkan?')) return;

    const btn  = document.getElementById('btn-onu-reboot');
    const icon = document.getElementById('icon-onu-reboot');
    const out  = document.getElementById('onu-power-result');
    if (!btn || !out) return;

    btn.disabled = true;
    icon.className = 'fas fa-spinner animate-spin text-[11px]';
    out.classList.remove('hidden');
    out.innerHTML = '<p class="text-xs text-gray-400 flex items-center gap-2 py-2"><i class="fas fa-spinner fa-spin"></i> Mengirim perintah reboot ke OLT...</p>';

    try {
        const res = await fetch(ONU_REBOOT_URL, {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                'Accept': 'application/json',
            },
            credentials: 'same-origin',
        });
        const data = await res.json();

        if (!data.success) {
            out.innerHTML = `<div class="bg-red-50 border border-red-200 rounded-lg px-3 py-2.5 text-xs">
                <p class="font-semibold text-red-700"><i class="fas fa-exclamation-circle"></i> Gagal Reboot</p>
                <p class="text-red-600 mt-1">${data.message || 'Tidak dapat menjalankan reboot.'}</p>
                ${data.output ? `<pre class="mt-2 p-2 bg-white border border-red-100 rounded text-[10px] font-mono text-gray-600 max-h-32 overflow-auto">${data.output}</pre>` : ''}
            </div>`;
            return;
        }

        out.innerHTML = `<div class="bg-emerald-50 border border-emerald-200 rounded-lg px-3 py-2.5 text-xs">
            <p class="font-semibold text-emerald-700"><i class="fas fa-check-circle"></i> Reboot Dikirim</p>
            <p class="text-emerald-600 mt-1">${data.message || 'Perintah reboot berhasil dieksekusi.'}</p>
            <p class="text-[10px] text-gray-400 mt-2 flex items-center gap-1">
                <i class="fas fa-clock"></i> Dijalankan: ${new Date().toLocaleString('id-ID')}
            </p>
        </div>`;
    } catch (e) {
        out.innerHTML = `<p class="text-xs text-red-600"><i class="fas fa-exclamation-circle"></i> Error: ${e.message}</p>`;
    } finally {
        btn.disabled = false;
        icon.className = 'fas fa-power-off text-[11px]';
    }
}

// ── Push ACS Config ke ONT via OLT CLI ───────────────────────────────────
function openPushAcsModal() {
    document.getElementById('modal-push-acs').classList.remove('hidden');
    document.getElementById('acs-push-result').classList.add('hidden');
    // Autofill nilai default — bisa diubah manual sebelum kirim.
    document.getElementById('acs-url-input').value      = 'http://geniacs.pgt.net.id:7547';
    document.getElementById('acs-username-input').value = 'acs';
    document.getElementById('acs-password-input').value = 'acs';
    document.getElementById('acs-interval-input').value = '100';
    setTimeout(() => document.getElementById('acs-url-input').focus(), 100);
}
function closePushAcsModal() {
    document.getElementById('modal-push-acs').classList.add('hidden');
}
async function submitPushAcs() {
    const url      = document.getElementById('acs-url-input').value.trim();
    const username = document.getElementById('acs-username-input').value.trim();
    const password = document.getElementById('acs-password-input').value.trim();
    const interval = document.getElementById('acs-interval-input').value.trim();
    const out  = document.getElementById('acs-push-result');
    const btn  = document.getElementById('btn-push-acs-submit');
    const icon = document.getElementById('icon-push-acs-submit');

    if (!url) {
        out.className = 'text-xs rounded-lg px-3 py-2 mb-3 bg-amber-50 border border-amber-200 text-amber-700';
        out.textContent = 'URL Server ACS wajib diisi.';
        out.classList.remove('hidden');
        return;
    }

    btn.disabled = true;
    icon.className = 'fas fa-spinner animate-spin text-[11px]';
    out.className = 'text-xs rounded-lg px-3 py-2 mb-3 bg-gray-50 border border-gray-200 text-gray-500';
    out.textContent = 'Mengirim perintah ke OLT...';
    out.classList.remove('hidden');

    try {
        const res  = await fetch(ONU_PUSH_ACS_URL, {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                'Content-Type': 'application/json',
                'Accept': 'application/json',
            },
            credentials: 'same-origin',
            body: JSON.stringify({
                acs_url:         url,
                acs_username:    username,
                acs_password:    password,
                inform_interval: interval,
            }),
        });
        const data = await res.json();

        if (data.success) {
            out.className = 'text-xs rounded-lg px-3 py-2 mb-3 bg-emerald-50 border border-emerald-200 text-emerald-700';
            out.innerHTML = `<p class="font-semibold mb-1"><i class="fas fa-check-circle"></i> Berhasil</p>
                <p>${data.message}</p>
                ${data.output ? `<pre class="mt-2 p-2 bg-white border border-emerald-100 rounded text-[10px] font-mono text-gray-600 max-h-28 overflow-auto">${data.output}</pre>` : ''}`;
        } else {
            out.className = 'text-xs rounded-lg px-3 py-2 mb-3 bg-red-50 border border-red-200 text-red-700';
            out.innerHTML = `<p class="font-semibold mb-1"><i class="fas fa-exclamation-circle"></i> Gagal</p>
                <p>${data.message || 'Terjadi kesalahan.'}</p>
                ${data.output ? `<pre class="mt-2 p-2 bg-white border border-red-100 rounded text-[10px] font-mono text-gray-600 max-h-28 overflow-auto">${data.output}</pre>` : ''}`;
        }
    } catch (e) {
        out.className = 'text-xs rounded-lg px-3 py-2 mb-3 bg-red-50 border border-red-200 text-red-700';
        out.textContent = 'Error: ' + e.message;
    } finally {
        btn.disabled = false;
        icon.className = 'fas fa-cloud-upload-alt text-[11px]';
    }
}

async function fetchOnuDetail(forceRefresh = false) {
    const body     = document.getElementById('onu-detail-body');
    const iconR    = document.getElementById('icon-onu-refresh');
    const btnR     = document.getElementById('btn-onu-refresh');
    const iconL    = document.getElementById('icon-onu-live');
    const btnL     = document.getElementById('btn-onu-live');
    const badge    = document.getElementById('onu-cache-badge');
    if (!body) return;

    if (forceRefresh) {
        iconL.className = 'fas fa-spinner animate-spin text-xs';
        btnL.disabled   = true;
    } else {
        iconR.className = 'fas fa-spinner animate-spin text-xs';
        btnR.disabled   = true;
    }
    body.innerHTML = '<p class="text-center text-gray-400 py-2"><i class="fas fa-spinner animate-spin mr-1"></i> Memuat…</p>';

    const url = ONU_URL + (forceRefresh ? '?refresh=1' : '');
    try {
        const res  = await fetch(url);
        const data = await res.json();

        if (!res.ok || data.error) {
            body.innerHTML = `<p class="text-center text-red-400 py-2"><i class="fas fa-exclamation-circle mr-1"></i>${data.error || 'Gagal mengambil data ONU'}</p>`;
            return;
        }

        // Badge cache
        if (badge) {
            if (data._cached) {
                badge.textContent = '⚡ cache';
                badge.title = 'Data dari cache · ' + (data._cached_at || '');
                badge.style.cssText = 'background:#f0fdf4;color:#16a34a';
            } else {
                badge.textContent = '🔄 live';
                badge.style.cssText = 'background:#eff6ff;color:#2563eb';
                setTimeout(() => {
                    badge.textContent   = '⚡ cache';
                    badge.style.cssText = 'background:#f0fdf4;color:#16a34a';
                    badge.title = 'Data baru tersimpan di cache';
                }, 4000);
            }
            badge.classList.remove('hidden');
        }

        const fmt = v => (v !== null && v !== undefined) ? v + ' dBm' : '—';
        const txt = v => (v !== null && v !== undefined && v !== '') ? `<span style="font-family:monospace;color:#374151">${v}</span>` : null;
        const rows = [
            { label: 'Status ONU',    value: data.status
                ? `<span style="font-weight:700;color:${data.status==='online'?'#16a34a':'#dc2626'}">${data.status==='online'?'Online':'Offline'}</span>`
                : null },
            { label: 'Phase',         value: data.phase      ? `<span style="font-family:monospace;color:#6b7280">${data.phase}</span>` : null },
            { label: 'Admin State',   value: txt(data.admin_state) },
            { label: 'RX Power (ONU)', value: data.rx_power  != null
                ? `<span style="font-weight:700;font-family:monospace;color:${signalColor(data.rx_power)}">${fmt(data.rx_power)}</span>` : null },
            { label: 'TX Power (ONU)', value: data.tx_power  != null
                ? `<span style="font-weight:700;font-family:monospace;color:${signalColor(data.tx_power)}">${fmt(data.tx_power)}</span>` : null },
            { label: 'RX OLT',        value: data.olt_rx     != null
                ? `<span style="font-weight:700;font-family:monospace;color:${signalColor(data.olt_rx)}">${fmt(data.olt_rx)}</span>` : null },
            { label: 'Atenuasi',      value: data.atten      != null
                ? `<span style="font-family:monospace;color:#374151">${data.atten} dB</span>` : null },
            { label: 'Temperatur',    value: data.temperature != null ? `<span style="font-family:monospace;color:#374151">${data.temperature} °C</span>` : null },
            { label: 'Voltase',       value: data.voltage     != null ? `<span style="font-family:monospace;color:#374151">${data.voltage} V</span>` : null },
            { label: 'Bias Current',  value: data.bias_current != null ? `<span style="font-family:monospace;color:#374151">${data.bias_current} mA</span>` : null },
            { label: 'Serial Number', value: txt(data.sn) },
            { label: 'Model / Tipe',  value: txt(data.type) },
            { label: 'Auth Type',     value: txt(data.auth_type) },
            { label: 'Jarak',         value: data.distance ? txt(data.distance + ' m') : null },
            { label: 'Online Duration', value: txt(data.uptime) },
            { label: 'Deskripsi',     value: data.description || null },
        ].filter(r => r.value);

        if (!rows.length) {
            body.innerHTML = '<p class="text-center text-gray-400 py-2">Data tidak tersedia dari OLT</p>';
            return;
        }

        body.innerHTML = `<div class="divide-y divide-gray-50">` +
            rows.map(r => `
            <div class="flex items-center justify-between py-2 px-1">
                <span class="text-xs text-gray-500">${r.label}</span>
                <span class="text-xs text-right">${r.value}</span>
            </div>`).join('') +
        `</div>`;
    } catch(e) {
        body.innerHTML = '<p class="text-center text-red-400 py-2"><i class="fas fa-exclamation-circle mr-1"></i> Koneksi gagal</p>';
    } finally {
        iconR.className = 'fas fa-rotate-right text-xs';
        btnR.disabled   = false;
        if (btnL) { btnL.disabled = false; iconL.className = 'fas fa-bolt text-xs'; }
    }
}
// Auto-load data ONT saat halaman dibuka — tanpa perlu klik "Load Data ONT".
document.addEventListener('DOMContentLoaded', () => fetchOnuDetail(false));
@endif

@if($customer->genieacs_device_id)
function rxColor(v) {
    if (!v || v === '-') return '#9ca3af';
    const n = parseFloat(v);
    return n >= -25 ? '#16a34a' : n >= -28 ? '#d97706' : '#dc2626';
}
function tempColor(v) {
    if (!v || v === '-') return '#9ca3af';
    const n = parseInt(v);
    return n > 70 ? '#dc2626' : n > 55 ? '#d97706' : '#374151';
}
function ponBadge(pon) {
    const map = { GPON: '#7c3aed', EPON: '#2563eb', Ethernet: '#16a34a' };
    const c = map[pon] || '#6b7280';
    return `<span style="background:${c}18;color:${c};padding:1px 7px;border-radius:4px;font-size:11px;font-weight:600">${pon||'-'}</span>`;
}
let _genieacsDevice = null;

function renderGenieacsDevice(d, cached, cachedAt) {
    _genieacsDevice = d;
    const badge = document.getElementById('genieacs-cache-badge');
    if (badge) {
        if (cached && cachedAt) {
            badge.textContent = '⚡ cache';
            badge.title = 'Data dari cache · diambil ' + cachedAt;
            badge.classList.remove('hidden');
            badge.style.background = '#f0fdf4';
            badge.style.color = '#16a34a';
        } else {
            badge.textContent = '🔄 live';
            badge.classList.remove('hidden');
            badge.style.background = '#eff6ff';
            badge.style.color = '#2563eb';
            setTimeout(() => badge.classList.add('hidden'), 4000);
        }
    }
    const rows = [
        { label: 'Device ID',     value: `<span class="font-mono" style="color:#374151;font-size:11px">${d.id}</span>` },
        { label: 'Serial Number', value: `<span class="font-mono font-semibold" style="color:#374151">${d.serial}</span>` },
        { label: 'Model',         value: `<span style="color:#374151;font-weight:600">${d.model_class}</span>` },
        { label: 'Jenis PON',     value: ponBadge(d.pon_type) },
        { label: 'RX Power',      value: `<span class="font-mono" style="color:${rxColor(d.rx_power)}">${d.rx_power}</span>` },
        { label: 'Temperatur',    value: `<span class="font-mono" style="color:${tempColor(d.temperature)}">${d.temperature}</span>` },
        { label: 'SSID',          value: `<span style="color:#374151">${d.ssid}</span>` },
        { label: 'PPPoE User',    value: `<span class="font-mono" style="color:#374151">${d.pppoe_user}</span>` },
        { label: 'IP PPPoE',      value: `<span class="font-mono" style="color:#374151">${d.pppoe_ip}</span>` },
        { label: 'Last Inform',   value: `<span style="color:#6b7280">${d.last_inform}</span>` },
    ].filter(r => !r.value.includes('>-<'));
    document.getElementById('genieacs-device-body').innerHTML =
        `<div class="divide-y divide-gray-50">` +
        rows.map(r => `<div class="flex items-center justify-between py-2 px-1">
            <span class="text-xs text-gray-500">${r.label}</span>
            <span class="text-xs text-right">${r.value}</span>
        </div>`).join('') + `</div>`;
}

// ── WiFi edit modal ───────────────────────────────────────────────────────────
function openWifiEditModal() {
    const modal = document.getElementById('modal-wifi-edit');
    if (!modal) return;
    const ssidInput = document.getElementById('wifi-ssid-input');
    const passInput = document.getElementById('wifi-pass-input');
    const alert     = document.getElementById('wifi-edit-alert');
    // Pre-populate from last loaded device data
    if (_genieacsDevice) {
        ssidInput.value = (_genieacsDevice.ssid && _genieacsDevice.ssid !== '-') ? _genieacsDevice.ssid : '';
        passInput.value = _genieacsDevice.ssid_pass || '';
    }
    alert.classList.add('hidden');
    modal.classList.remove('hidden');
    ssidInput.focus();
}

function closeWifiEditModal() {
    document.getElementById('modal-wifi-edit').classList.add('hidden');
}

function toggleWifiPassVisibility() {
    const inp = document.getElementById('wifi-pass-input');
    const eye = document.getElementById('wifi-pass-eye');
    if (inp.type === 'password') {
        inp.type = 'text';
        eye.className = 'fas fa-eye-slash text-xs';
    } else {
        inp.type = 'password';
        eye.className = 'fas fa-eye text-xs';
    }
}

async function submitWifiEdit() {
    const ssid = document.getElementById('wifi-ssid-input').value.trim();
    const pass = document.getElementById('wifi-pass-input').value;
    const btn  = document.getElementById('btn-wifi-save');
    const alertEl = document.getElementById('wifi-edit-alert');

    if (!ssid) { showWifiAlert('SSID tidak boleh kosong.', 'error'); return; }
    if (pass.length < 8) { showWifiAlert('Password minimal 8 karakter.', 'error'); return; }

    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner animate-spin text-xs"></i> Mengirim…';
    alertEl.classList.add('hidden');

    try {
        const res  = await fetch('{{ route("genieacs.set-wifi", $customer) }}', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
            body: JSON.stringify({ ssid, password: pass }),
        });
        const json = await res.json();
        if (json.ok) {
            showWifiAlert('<i class="fas fa-check-circle mr-1"></i>' + json.message, 'success');
            // Update stored device data
            if (_genieacsDevice) { _genieacsDevice.ssid = ssid; _genieacsDevice.ssid_pass = pass; }
            setTimeout(closeWifiEditModal, 1800);
        } else {
            showWifiAlert('<i class="fas fa-exclamation-circle mr-1"></i>' + json.message, 'error');
        }
    } catch (e) {
        showWifiAlert('<i class="fas fa-exclamation-circle mr-1"></i>Koneksi gagal. Coba lagi.', 'error');
    } finally {
        btn.disabled = false;
        btn.innerHTML = '<i class="fas fa-paper-plane text-xs"></i> Kirim ke Perangkat';
    }
}

function showWifiAlert(msg, type) {
    const el = document.getElementById('wifi-edit-alert');
    el.innerHTML = msg;
    el.className = type === 'success'
        ? 'text-sm px-3 py-2 rounded-lg bg-green-50 border border-green-200 text-green-700'
        : 'text-sm px-3 py-2 rounded-lg bg-red-50 border border-red-200 text-red-600';
    el.classList.remove('hidden');
}

async function fetchGenieacsDevice(forceRefresh = false) {
    const body      = document.getElementById('genieacs-device-body');
    const iconR     = document.getElementById('icon-genieacs-refresh');
    const btnR      = document.getElementById('btn-genieacs-refresh');
    const btnF      = document.getElementById('btn-genieacs-force');
    if (!body) return;

    if (forceRefresh) {
        btnF.disabled  = true;
        btnF.querySelector('i').className = 'fas fa-spinner animate-spin text-xs';
    } else {
        iconR.className = 'fas fa-spinner animate-spin text-xs';
        btnR.disabled   = true;
    }

    const url = '{{ route("genieacs.customer-device", $customer) }}' + (forceRefresh ? '?refresh=1' : '');
    try {
        const res  = await fetch(url);
        const json = await res.json();
        if (!res.ok || json.error) {
            body.innerHTML = `<p class="text-center text-orange-400 py-3 text-xs"><i class="fas fa-exclamation-circle mr-1"></i>${
                json.error === 'no_device' ? 'Perangkat belum dikonfigurasi' : 'Perangkat tidak ditemukan di GenieACS'
            }</p>`;
            return;
        }
        renderGenieacsDevice(json.device, json.cached, json.cached_at);
    } catch(e) {
        body.innerHTML = '<p class="text-center text-red-400 py-2 text-xs"><i class="fas fa-exclamation-circle mr-1"></i> Koneksi gagal</p>';
    } finally {
        iconR.className = 'fas fa-rotate-right text-xs';
        btnR.disabled   = false;
        if (btnF) {
            btnF.disabled = false;
            btnF.querySelector('i').className = 'fas fa-bolt text-xs';
        }
    }
}
// Auto-load data TR-069 saat halaman dibuka — tanpa perlu klik "Load Data TR-069".
document.addEventListener('DOMContentLoaded', () => fetchGenieacsDevice(false));
@endif

async function autoLinkTr069(silent = false) {
    const btn = document.getElementById('btn-auto-link-tr069');
    if (!btn) return;
    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin text-xs"></i> Mencari perangkat TR-069...';
    try {
        const res  = await fetch('{{ route("genieacs.auto-link", $customer) }}', {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content, 'Accept': 'application/json' },
        });
        const json = await res.json();
        if (json.ok) {
            btn.closest('.mt-3').innerHTML = '<p class="text-xs text-emerald-600"><i class="fas fa-check-circle mr-1"></i>' + json.message + '</p>';
            setTimeout(() => location.reload(), 1200);
        } else {
            btn.disabled = false;
            btn.innerHTML = '<i class="fas fa-wand-magic-sparkles text-xs"></i> Auto-link TR-069 via PPPoE';
            // Mode silent (auto saat halaman dibuka): jangan ganggu dengan alert, biarkan tombol sebagai fallback manual.
            if (!silent) alert(json.message);
        }
    } catch(e) {
        btn.disabled = false;
        btn.innerHTML = '<i class="fas fa-wand-magic-sparkles text-xs"></i> Auto-link TR-069 via PPPoE';
        if (!silent) alert('Koneksi gagal.');
    }
}

// Auto-link otomatis saat halaman dibuka — tanpa perlu klik tombol.
// Tombol tetap ada sebagai fallback manual bila auto gagal (mis. GenieACS belum sinkron).
if (document.getElementById('btn-auto-link-tr069')) {
    autoLinkTr069(true);
}

// ─── Tab Navigation ──────────────────────────────────────────────────────────
function switchTab(name) {
    ['informasi','teknis','inventaris','lapangan','tiket'].forEach(t => {
        document.getElementById('tab-' + t).classList.toggle('hidden', t !== name);
        const btn = document.getElementById('tab-btn-' + t);
        if (t === name) {
            btn.classList.add('border-blue-600','text-blue-600');
            btn.classList.remove('border-transparent','text-gray-500');
        } else {
            btn.classList.remove('border-blue-600','text-blue-600');
            btn.classList.add('border-transparent','text-gray-500');
        }
    });
    if (name === 'inventaris') loadCustomerInventaris();
}

function previewLapanganPhoto(input, key) {
    const label = document.getElementById('label-' + key);
    if (input.files && input.files[0]) {
        const file = input.files[0];
        label.textContent = file.name;
        // update preview image if exists
        const card = input.closest('.bg-white.rounded-xl');
        const img = card ? card.querySelector('img') : null;
        const reader = new FileReader();
        reader.onload = e => {
            if (img) {
                img.src = e.target.result;
            } else {
                const previewDiv = card ? card.querySelector('.bg-gray-50') : null;
                if (previewDiv) {
                    previewDiv.innerHTML = `<img src="${e.target.result}" class="w-full h-full object-cover" alt="">`;
                }
            }
        };
        reader.readAsDataURL(file);
    }
}

// ── Tempel gambar dari clipboard ke input file (Data Lapangan & modal ganti foto) ──
// Masukkan blob ke <input type=file> lewat DataTransfer lalu picu 'change' agar preview & validasi jalan.
function assignBlobToFileInput(inputId, blob) {
    const input = document.getElementById(inputId);
    if (!input || !blob) return;
    const ext  = ((blob.type || 'image/png').split('/')[1] || 'png').replace('jpeg', 'jpg');
    const file = new File([blob], inputId + '-paste-' + Date.now() + '.' + ext, { type: blob.type || 'image/png' });
    const dt   = new DataTransfer();
    dt.items.add(file);
    input.files = dt.files;
    input.dispatchEvent(new Event('change', { bubbles: true }));
}
async function pasteToFileInput(inputId) {
    if (!navigator.clipboard || !navigator.clipboard.read) {
        alert('Browser tidak mendukung tombol Paste. Simpan gambar dulu lalu upload manual.');
        return;
    }
    try {
        const items = await navigator.clipboard.read();
        for (const item of items) {
            const type = item.types.find(t => t.startsWith('image/'));
            if (type) { assignBlobToFileInput(inputId, await item.getType(type)); return; }
        }
        alert('Tidak ada gambar di clipboard. Salin / screenshot gambar dulu, lalu klik Paste.');
    } catch (e) {
        alert('Gagal menempel gambar: ' + e.message + '\nPastikan situs HTTPS dan izin clipboard diaktifkan.');
    }
}

function openLapanganLightbox(src, title) {
    document.getElementById('lapangan-lightbox-img').src = src;
    document.getElementById('lapangan-lightbox-title').textContent = title;
    document.getElementById('lapangan-lightbox').classList.remove('hidden');
}
function closeLapanganLightbox() {
    document.getElementById('lapangan-lightbox').classList.add('hidden');
}
document.addEventListener('keydown', function(e) { if (e.key === 'Escape') closeLapanganLightbox(); });

// ─── TR-069 Device Picker Modal ─────────────────────────────────────────────
const TR069_DEVICES_URL   = '{{ route('genieacs.devices') }}';
const TR069_LINK_URL      = '{{ route('genieacs.link-customer') }}';
const CURRENT_CUSTOMER_ID = {{ $customer->id }};
const CSRF_TOKEN          = '{{ csrf_token() }}';

function openTr069Modal() {
    document.getElementById('modal-tr069').classList.remove('hidden');
    searchTr069Devices();
}
function closeTr069Modal() {
    document.getElementById('modal-tr069').classList.add('hidden');
}

window._tr069Devices = [];

window.tr069Pick = async function(idx) {
    const d = window._tr069Devices[idx];
    if (!d) return;
    const btn = document.querySelector(`[data-tr069-idx="${idx}"]`);
    if (btn) { btn.disabled = true; btn.textContent = 'Menyimpan…'; }
    try {
        const res  = await fetch(TR069_LINK_URL, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF_TOKEN },
            body: JSON.stringify({ device_id: d.id, customer_id: CURRENT_CUSTOMER_ID }),
        });
        const json = await res.json();
        if (!json.ok) { alert(json.message || 'Gagal menyimpan'); if (btn) { btn.disabled=false; btn.textContent='Pilih'; } return; }
        closeTr069Modal();
        location.reload();
    } catch(e) {
        alert('Koneksi gagal');
        if (btn) { btn.disabled=false; btn.textContent='Pilih'; }
    }
};

async function searchTr069Devices(forceRefresh = false) {
    const q       = document.getElementById('tr069-search').value.trim();
    const el      = document.getElementById('tr069-list-body');
    const badge   = document.getElementById('tr069-modal-cache-badge');
    const liveBtn = document.getElementById('tr069-live-btn');

    el.innerHTML = '<div class="text-center text-gray-400 py-8"><i class="fas fa-spinner animate-spin mr-1"></i> Memuat…</div>';
    badge.classList.add('hidden');

    const params = new URLSearchParams({ limit: 100 });
    if (q) params.set('search', q);
    if (forceRefresh) params.set('refresh', '1');

    try {
        const res  = await fetch(`${TR069_DEVICES_URL}?${params}`);
        const json = await res.json();
        window._tr069Devices = json.devices || [];

        badge.textContent   = json.cached ? `⚡ cache · ${json.cached_at||''}` : '🔄 live';
        badge.style.cssText = json.cached ? 'background:#f0fdf4;color:#16a34a' : 'background:#eff6ff;color:#2563eb';
        badge.classList.remove('hidden');
        liveBtn.classList.remove('hidden');

        if (!window._tr069Devices.length) {
            el.innerHTML = '<div class="text-center text-gray-400 py-8">Tidak ada perangkat ditemukan</div>';
            return;
        }

        const curId = '{{ $customer->genieacs_device_id }}';
        let rows = '';
        window._tr069Devices.forEach(function(d, idx) {
            const isCurrent = d.id === curId;
            const custCell  = d.customer_name
                ? `<span style="font-size:10px;padding:1px 6px;background:#eff6ff;color:#2563eb;border-radius:4px">${d.customer_name}</span>`
                : `<span style="font-size:10px;color:#9ca3af">—</span>`;
            const action = isCurrent
                ? `<span style="font-size:11px;color:#4f46e5;font-weight:600">✓ Terpilih</span>`
                : `<button data-tr069-idx="${idx}" onclick="tr069Pick(${idx})" style="font-size:11px;padding:4px 10px;background:#4f46e5;color:#fff;border:none;border-radius:6px;cursor:pointer">Pilih</button>`;
            rows += `<tr style="border-bottom:1px solid #f3f4f6;${isCurrent?'background:#eef2ff':''}">
                <td style="padding:8px 12px">
                    <div style="font-family:monospace;font-size:11px;color:#374151;max-width:160px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap" title="${d.id}">${d.id}</div>
                    ${d.serial && d.serial!=='-' ? `<div style="font-family:monospace;font-size:10px;color:#9ca3af">${d.serial}</div>` : ''}
                </td>
                <td style="padding:8px 12px;font-size:11px;color:#374151">${d.model_class||d.model||'-'}</td>
                <td style="padding:8px 12px;font-size:11px;color:#6b7280;white-space:nowrap">${d.last_inform||'-'}</td>
                <td style="padding:8px 12px">${custCell}</td>
                <td style="padding:8px 12px;text-align:right">${action}</td>
            </tr>`;
        });

        el.innerHTML = `<table style="width:100%;border-collapse:collapse">
            <thead>
                <tr style="border-bottom:1px solid #e5e7eb;background:#f9fafb">
                    <th style="padding:8px 12px;text-align:left;font-size:10px;color:#6b7280;text-transform:uppercase;font-weight:600">Device ID / SN</th>
                    <th style="padding:8px 12px;text-align:left;font-size:10px;color:#6b7280;text-transform:uppercase;font-weight:600">Model</th>
                    <th style="padding:8px 12px;text-align:left;font-size:10px;color:#6b7280;text-transform:uppercase;font-weight:600">Last Inform</th>
                    <th style="padding:8px 12px;text-align:left;font-size:10px;color:#6b7280;text-transform:uppercase;font-weight:600">Pelanggan</th>
                    <th style="padding:8px 12px"></th>
                </tr>
            </thead>
            <tbody>${rows}</tbody>
        </table>`;
    } catch(e) {
        el.innerHTML = '<div class="text-center text-red-400 py-8">Gagal memuat perangkat</div>';
    }
}

function clearTr069Link() {
    confirmDialog('Hapus tautan perangkat TR-069 dari pelanggan ini?', async function() {
        try {
            const res  = await fetch(TR069_LINK_URL, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF_TOKEN },
                body: JSON.stringify({ device_id: '{{ $customer->genieacs_device_id }}', customer_id: null }),
            });
            const json = await res.json();
            if (json.ok) location.reload();
        } catch(e) {
            alert('Koneksi gagal');
        }
    });
}

// Allow search on Enter key
document.getElementById('tr069-search')?.addEventListener('keydown', e => {
    if (e.key === 'Enter') searchTr069Devices();
});

// ─── ONT Modal ──────────────────────────────────────────────────────────────
const LINK_ONT_URL   = '{{ route('customers.link-ont', $customer) }}';
const ONT_BASE_URL   = '{{ url('olt') }}';

let _allOnts = [];

function openOntModal() {
    document.getElementById('modal-ont').classList.remove('hidden');
    const sel = document.getElementById('ont-olt-select');
    if (sel.value) loadOntList();
}
function closeOntModal() {
    document.getElementById('modal-ont').classList.add('hidden');
}

async function loadOntList(forceRefresh = false) {
    const oltId = document.getElementById('ont-olt-select').value;
    if (!oltId) return;

    const wrap  = document.getElementById('ont-table-body');
    const badge = document.getElementById('ont-cache-badge');
    const liveBtn = document.getElementById('ont-live-btn');

    wrap.innerHTML = '<div class="text-center text-gray-400 py-8"><i class="fas fa-spinner animate-spin mr-1"></i> Memuat daftar ONT…</div>';
    badge.classList.add('hidden');
    liveBtn.classList.add('hidden');

    const endpoint = forceRefresh
        ? `${ONT_BASE_URL}/${oltId}/onts`
        : `${ONT_BASE_URL}/${oltId}/onts-cached`;

    try {
        const res  = await fetch(endpoint);
        const json = await res.json();
        _allOnts = json.onts || [];

        if (badge) {
            if (!forceRefresh && json.cached) {
                badge.textContent   = '⚡ cache · ' + (json.cached_at || '');
                badge.style.cssText = 'background:#f0fdf4;color:#16a34a';
            } else {
                badge.textContent   = '🔄 live';
                badge.style.cssText = 'background:#eff6ff;color:#2563eb';
            }
            badge.classList.remove('hidden');
        }
        liveBtn.classList.remove('hidden');

        renderOntTable(_allOnts);
    } catch(e) {
        wrap.innerHTML = '<div class="text-center text-red-400 py-8">Gagal memuat ONT</div>';
    }
}

function filterOnts() {
    const q = document.getElementById('ont-search').value.toLowerCase();
    if (!q) { renderOntTable(_allOnts); return; }
    renderOntTable(_allOnts.filter(o =>
        (o.port||'').toLowerCase().includes(q) ||
        (o.id||'').toLowerCase().includes(q) ||
        (o.sn||'').toLowerCase().includes(q) ||
        (o.description||'').toLowerCase().includes(q)
    ));
}

function renderOntTable(onts) {
    const wrap = document.getElementById('ont-table-body');
    if (!onts.length) {
        wrap.innerHTML = '<div class="text-center text-gray-400 py-8">Tidak ada ONT ditemukan</div>';
        return;
    }
    const curPort  = '{{ $customer->olt_port }}';
    const curOntId = '{{ $customer->olt_ont_id }}';

    wrap.innerHTML = `
    <table class="w-full text-sm">
        <thead>
            <tr class="border-b border-gray-100 bg-gray-50">
                <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Port</th>
                <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 uppercase">ID</th>
                <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 uppercase">SN</th>
                <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Deskripsi</th>
                <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Status</th>
                <th class="px-3 py-2"></th>
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-50">
        ${onts.map(o => {
            const isCurrent = o.port === curPort && o.id === curOntId;
            const statusColor = o.status === 'online' ? '#16a34a' : '#6b7280';
            return `<tr class="hover:bg-blue-50 transition-colors ${isCurrent ? 'bg-blue-50' : ''}">
                <td class="px-3 py-2 font-mono text-xs text-gray-700">${o.port||'-'}</td>
                <td class="px-3 py-2 font-mono text-xs font-semibold text-gray-800">${o.id||'-'}</td>
                <td class="px-3 py-2 font-mono text-xs text-gray-600">${o.sn||'-'}</td>
                <td class="px-3 py-2 text-xs text-gray-600 max-w-[140px] truncate" title="${o.description||''}">${o.description||'-'}</td>
                <td class="px-3 py-2"><span style="color:${statusColor};font-size:11px;font-weight:600">${o.status==='online'?'Online':'Offline'}</span></td>
                <td class="px-3 py-2 text-right">
                    ${isCurrent
                        ? `<span class="text-xs text-blue-600 font-semibold"><i class="fas fa-check-circle mr-1"></i>Terpilih</span>`
                        : `<button onclick="selectOnt('${o.port}','${o.id}','${o.sn||''}')" class="text-xs px-3 py-1 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-colors">Pilih</button>`
                    }
                </td>
            </tr>`;
        }).join('')}
        </tbody>
    </table>`;
}

async function selectOnt(port, ontId, sn) {
    const oltId = document.getElementById('ont-olt-select').value;
    try {
        const res  = await fetch(LINK_ONT_URL, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF_TOKEN },
            body: JSON.stringify({ olt_device_id: oltId, olt_port: port, olt_ont_id: ontId, olt_sn: sn }),
        });
        const json = await res.json();
        if (!json.success) { alert('Gagal menyimpan'); return; }

        // Update display
        const oltName = document.getElementById('ont-olt-select').selectedOptions[0]?.text || '';
        document.getElementById('disp-olt-name').textContent = oltName;
        document.getElementById('disp-olt-name').classList.remove('text-gray-400','italic');
        document.getElementById('disp-olt-name').classList.add('text-gray-800','font-medium');
        document.getElementById('disp-olt-port').textContent   = `Port: ${port}`;
        document.getElementById('disp-olt-ont-id').textContent = ` · ONU: ${ontId}`;
        const snEl = document.getElementById('disp-olt-sn');
        if (sn) { snEl.textContent = `SN: ${sn}`; snEl.classList.remove('hidden'); }
        else     { snEl.textContent = ''; snEl.classList.add('hidden'); }

        closeOntModal();
        // Reload ONU detail card jika ada
        if (typeof fetchOnuDetail === 'function') {
            location.reload();
        }
    } catch(e) {
        alert('Koneksi gagal');
    }
}

function clearOntLink() {
    confirmDialog('Hapus tautan ONT dari pelanggan ini?', async function() {
        try {
            const res  = await fetch(LINK_ONT_URL, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF_TOKEN },
                body: JSON.stringify({ olt_device_id: null, olt_port: null, olt_ont_id: null, olt_sn: null }),
            });
            const json = await res.json();
            if (json.success) {
                document.getElementById('disp-olt-name').textContent = 'Belum terhubung';
                document.getElementById('disp-olt-name').className = 'text-gray-400 text-sm italic';
                document.getElementById('disp-olt-port').textContent = '';
                document.getElementById('disp-olt-ont-id').textContent = '';
                document.getElementById('disp-olt-sn').textContent = '';
                closeOntModal();
            }
        } catch(e) {
            alert('Koneksi gagal');
        }
    });
}

// ─── Ganti Modem Modal ───────────────────────────────────────────────────────
let _gmAllOnts = [];

function openGantiModemModal() {
    document.getElementById('modal-ganti-modem').classList.remove('hidden');
    resetGmList();
}
function closeGantiModemModal() {
    document.getElementById('modal-ganti-modem').classList.add('hidden');
}

function resetGmList() {
    _gmAllOnts = [];
    document.getElementById('gm-list-body').innerHTML =
        '<div class="text-center text-gray-400 py-10 text-sm"><i class="fas fa-satellite-dish text-gray-300 text-2xl mb-2 block"></i>Pilih OLT &amp; Mode lalu klik <strong>Load Data ONU</strong></div>';
    document.getElementById('gm-cache-badge').classList.add('hidden');
    document.getElementById('gm-refresh-btn').classList.add('hidden');
    document.getElementById('gm-search-wrap').style.setProperty('display', 'none', 'important');
    document.getElementById('gm-search').value = '';
}

async function loadGantiModemList(forceRefresh = false) {
    const oltId = document.getElementById('gm-olt-select').value;
    if (!oltId) { alertDialog('Pilih OLT terlebih dahulu.'); return; }

    const mode   = document.getElementById('gm-mode').value;
    const body   = document.getElementById('gm-list-body');
    const badge  = document.getElementById('gm-cache-badge');
    const refBtn = document.getElementById('gm-refresh-btn');
    const search = document.getElementById('gm-search-wrap');

    body.innerHTML = '<div class="text-center text-gray-400 py-10"><i class="fas fa-spinner animate-spin mr-2"></i>Memuat…</div>';
    badge.classList.add('hidden');
    search.style.setProperty('display', 'none', 'important');

    try {
        let endpoint, json;

        if (mode === 'registered') {
            endpoint = forceRefresh
                ? `${ONT_BASE_URL}/${oltId}/onts`
                : `${ONT_BASE_URL}/${oltId}/onts-cached`;
            const res = await fetch(endpoint);
            json = await res.json();
            _gmAllOnts = json.onts || [];

            badge.textContent   = (!forceRefresh && json.cached) ? '⚡ cache' : '🔄 live';
            badge.style.cssText = (!forceRefresh && json.cached) ? 'background:#f0fdf4;color:#16a34a;border-radius:6px;padding:2px 8px' : 'background:#eff6ff;color:#2563eb;border-radius:6px;padding:2px 8px';
            badge.classList.remove('hidden');
            refBtn.classList.remove('hidden');
            search.style.removeProperty('display');

            renderGmRegistered(_gmAllOnts);
        } else {
            const qs  = forceRefresh ? '?refresh=1' : '';
            const res = await fetch(`${ONT_BASE_URL}/${oltId}/unconfig-onts${qs}`);
            json = await res.json();
            const onts = json.onts || [];

            badge.textContent   = json.cached ? '⚡ cache' : '🔄 live';
            badge.style.cssText = json.cached ? 'background:#f0fdf4;color:#16a34a;border-radius:6px;padding:2px 8px' : 'background:#eff6ff;color:#2563eb;border-radius:6px;padding:2px 8px';
            badge.classList.remove('hidden');
            refBtn.classList.remove('hidden');

            renderGmUnregistered(onts);
        }
    } catch(e) {
        body.innerHTML = '<div class="text-center text-red-400 py-10">Gagal memuat data ONU</div>';
    }
}

function filterGmList() {
    const q = document.getElementById('gm-search').value.toLowerCase();
    if (!q) { renderGmRegistered(_gmAllOnts); return; }
    renderGmRegistered(_gmAllOnts.filter(o =>
        (o.port||'').toLowerCase().includes(q) ||
        (o.id||'').toLowerCase().includes(q) ||
        (o.sn||'').toLowerCase().includes(q) ||
        (o.description||'').toLowerCase().includes(q)
    ));
}

function renderGmRegistered(onts) {
    const body = document.getElementById('gm-list-body');
    if (!onts.length) {
        body.innerHTML = '<div style="text-align:center;color:#9ca3af;padding:40px 16px;font-size:13px">Tidak ada ONU ditemukan</div>';
        return;
    }
    const curPort  = '{{ $customer->olt_port }}';
    const curOntId = '{{ $customer->olt_ont_id }}';
    let rows = '';
    onts.forEach(function(o, idx) {
        const isCurrent   = curPort && curOntId && String(o.port) === curPort && String(o.id) === String(curOntId);
        const statusColor = (o.status === 'online' || o.state === 'online') ? '#16a34a' : '#6b7280';
        const statusText  = (o.status === 'online' || o.state === 'online') ? 'Online' : 'Offline';
        const rowBg       = isCurrent ? 'background:#eff6ff' : '';
        rows += '<tr data-gm-idx="' + idx + '" style="border-bottom:1px solid #f3f4f6;' + rowBg + '">'
            + '<td style="padding:8px 12px;font-family:monospace;font-size:11px;color:#374151">' + (o.port || '-') + '</td>'
            + '<td style="padding:8px 12px;font-family:monospace;font-size:11px;font-weight:600;color:#1f2937">' + (o.id || '-') + '</td>'
            + '<td style="padding:8px 12px;font-family:monospace;font-size:11px;color:#4b5563">' + (o.sn || '-') + '</td>'
            + '<td style="padding:8px 12px"><span style="font-size:11px;font-weight:600;color:' + statusColor + '">' + statusText + '</span></td>'
            + '<td style="padding:8px 12px;text-align:right">'
            + (isCurrent ? '<span style="font-size:11px;color:#2563eb;font-weight:600"><i class="fas fa-check-circle" style="margin-right:3px"></i>Digunakan</span>' : '')
            + '<button data-gm-idx="' + idx + '" style="font-size:11px;padding:4px 12px;background:#ea580c;color:#fff;border-radius:8px;border:none;cursor:pointer;font-weight:500;margin-left:4px">Pilih</button>'
            + '</td>'
            + '</tr>';
    });
    body.innerHTML = '<table style="width:100%;border-collapse:collapse">'
        + '<thead><tr style="background:#f9fafb;border-bottom:1px solid #e5e7eb">'
        + '<th style="padding:8px 12px;text-align:left;font-size:10px;font-weight:600;color:#6b7280;text-transform:uppercase;letter-spacing:.05em">Port</th>'
        + '<th style="padding:8px 12px;text-align:left;font-size:10px;font-weight:600;color:#6b7280;text-transform:uppercase;letter-spacing:.05em">ID</th>'
        + '<th style="padding:8px 12px;text-align:left;font-size:10px;font-weight:600;color:#6b7280;text-transform:uppercase;letter-spacing:.05em">SN</th>'
        + '<th style="padding:8px 12px;text-align:left;font-size:10px;font-weight:600;color:#6b7280;text-transform:uppercase;letter-spacing:.05em">Status</th>'
        + '<th style="padding:8px 12px;text-align:center;font-size:10px;font-weight:600;color:#6b7280;text-transform:uppercase;letter-spacing:.05em">Aksi</th>'
        + '</tr></thead>'
        + '<tbody>' + rows + '</tbody>'
        + '</table>';
    // Attach click handlers after DOM is set
    body.querySelectorAll('button[data-gm-idx]').forEach(function(btn) {
        btn.addEventListener('click', function() {
            const idx = parseInt(this.getAttribute('data-gm-idx'));
            const o   = _gmAllOnts[idx];
            if (!o) return;
            selectGantiModem(String(o.port || ''), String(o.id || ''), String(o.sn || ''), 'registered');
        });
    });
}

function renderGmUnregistered(onts) {
    const body = document.getElementById('gm-list-body');
    if (!onts.length) {
        body.innerHTML = '<div class="text-center text-gray-400 py-10 text-sm"><i class="fas fa-check-circle text-green-400 mr-1"></i>Tidak ada ONU unregister</div>';
        return;
    }
    body.innerHTML = `<table class="w-full text-sm">
        <thead><tr class="border-b border-gray-100 bg-gray-50">
            <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Serial Number</th>
            <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Port</th>
            <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Info</th>
            <th class="px-3 py-2"></th>
        </tr></thead>
        <tbody class="divide-y divide-gray-50">
        ${onts.map(o => `
            <tr class="hover:bg-orange-50 transition-colors">
                <td class="px-3 py-2 font-mono text-xs font-semibold text-gray-800">${o.sn||'-'}</td>
                <td class="px-3 py-2 font-mono text-xs text-gray-600">${o.port||'-'}</td>
                <td class="px-3 py-2 text-xs text-gray-500">${o.loid||o.vendor||o.type||''}</td>
                <td class="px-3 py-2 text-right">
                    <button onclick="selectGantiModem('','','${o.sn||''}','unregistered')"
                            style="font-size:11px;padding:4px 12px;background:#ea580c;color:#fff;border-radius:8px;border:none;cursor:pointer;font-weight:500"
                            onmouseover="this.style.background='#c2410c'" onmouseout="this.style.background='#ea580c'">Pilih</button>
                </td>
            </tr>`).join('')}
        </tbody>
    </table>`;
}

async function selectGantiModem(port, ontId, sn, mode) {
    const oltId   = document.getElementById('gm-olt-select').value;
    const payload = mode === 'registered'
        ? { olt_device_id: oltId, olt_port: port, olt_ont_id: ontId, olt_sn: sn, modem_sn: sn }
        : { modem_sn: sn };

    try {
        const res  = await fetch(LINK_ONT_URL, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF_TOKEN },
            body: JSON.stringify(payload),
        });
        const json = await res.json();
        if (!json.success) { alertDialog('Gagal menyimpan data modem.'); return; }
        closeGantiModemModal();
        location.reload();
    } catch(e) {
        alertDialog('Koneksi gagal. Coba lagi.');
    }
}

// Show modal generic untuk foto pelanggan (KTP / Rumah / dll). Title & ikon dinamis.
function showPhoto(url, label, iconClass, iconColorClass) {
    const modal = document.getElementById('modal-ktp');
    const img   = document.getElementById('ktp-modal-img');
    const err   = document.getElementById('ktp-modal-error');
    if (!modal || !img) return;

    // Pindah modal ke <body> sekali agar lepas dari stacking context konten/sidebar/main.
    if (modal.parentElement !== document.body) document.body.appendChild(modal);

    // Reset state error + image
    if (err) { err.classList.add('hidden'); err.textContent = ''; }
    img.classList.remove('hidden');
    img.alt = label || 'Foto';

    // Handler load/error — tampilkan pesan kalau image gagal di-fetch (403/404/CORS).
    img.onload  = () => { if (err) err.classList.add('hidden'); };
    img.onerror = () => {
        img.classList.add('hidden');
        if (err) {
            err.classList.remove('hidden');
            err.innerHTML = '<i class="fas fa-triangle-exclamation mr-1"></i> '
                          + 'Foto gagal dimuat. Kemungkinan file tidak ada di server, '
                          + 'sesi login berakhir, atau path salah. <br>'
                          + '<a href="' + url + '" target="_blank" class="text-blue-600 underline text-xs">'
                          + 'Coba buka langsung di tab baru</a>';
        }
    };
    img.src = url;

    document.getElementById('ktp-download-link').href = url;
    document.getElementById('photo-modal-label').textContent = label || 'Foto';
    const iconEl = document.getElementById('photo-modal-icon');
    iconEl.className = 'fas ' + (iconClass || 'fa-image') + ' mr-2 ' + (iconColorClass || 'text-blue-500');

    modal.classList.remove('hidden');
    document.body.style.overflow = 'hidden';
}
// Legacy alias
function showKtp(url) { showPhoto(url, 'Foto KTP', 'fa-id-card', 'text-blue-500'); }
function closeKtp() {
    document.getElementById('modal-ktp').classList.add('hidden');
    document.body.style.overflow = '';
}
function openCustomerLightbox(url, title) {
    showPhoto(url, title || 'Foto', 'fa-image', 'text-gray-500');
}

// ─── Upload foto KTP / Rumah inline ──────────────────────────────────────────
const PHOTO_UPLOAD_ROUTES = {
    ktp:   { url: '{{ route('customers.upload-ktp',   $customer) }}', field: 'ktp_photo',   title: 'Upload Foto KTP',   icon: 'fa-id-card', color: 'text-blue-500'   },
    house: { url: '{{ route('customers.upload-house', $customer) }}', field: 'photo_house', title: 'Upload Foto Rumah', icon: 'fa-house',   color: 'text-orange-500' },
};
function openUploadPhoto(kind) {
    const cfg = PHOTO_UPLOAD_ROUTES[kind];
    if (!cfg) return;
    const form  = document.getElementById('form-upload-photo');
    const input = document.getElementById('upload-photo-input');
    form.action = cfg.url;
    input.name  = cfg.field;
    input.value = '';
    document.getElementById('upload-photo-title').innerHTML =
        `<i class="fas ${cfg.icon} mr-2 ${cfg.color}"></i>${cfg.title}`;
    document.getElementById('upload-photo-preview-wrap').classList.add('hidden');
    document.getElementById('upload-photo-error').classList.add('hidden');
    document.getElementById('upload-photo-submit').disabled = true;
    document.getElementById('modal-upload-photo').classList.remove('hidden');
}
function closeUploadPhoto() {
    document.getElementById('modal-upload-photo').classList.add('hidden');
}
document.getElementById('upload-photo-input')?.addEventListener('change', function() {
    const errEl    = document.getElementById('upload-photo-error');
    const submit   = document.getElementById('upload-photo-submit');
    const previewW = document.getElementById('upload-photo-preview-wrap');
    const preview  = document.getElementById('upload-photo-preview');
    errEl.classList.add('hidden');
    if (!this.files || !this.files[0]) { submit.disabled = true; return; }
    const f = this.files[0];
    if (f.size > 10 * 1024 * 1024) {
        errEl.textContent = 'Ukuran file maksimal 10 MB.'; errEl.classList.remove('hidden');
        this.value = ''; submit.disabled = true; previewW.classList.add('hidden');
        return;
    }
    if (!f.type.startsWith('image/')) {
        errEl.textContent = 'File harus berupa gambar (JPG/PNG).'; errEl.classList.remove('hidden');
        this.value = ''; submit.disabled = true; previewW.classList.add('hidden');
        return;
    }
    const reader = new FileReader();
    reader.onload = e => { preview.src = e.target.result; previewW.classList.remove('hidden'); };
    reader.readAsDataURL(f);
    submit.disabled = false;
});

document.addEventListener('keydown', e => {
    if (e.key === 'Escape') {
        closeKtp(); closeUploadPhoto();
        closeOntModal(); closeTr069Modal(); closeInventarisModal();
        document.getElementById('modal-temp-off-show')?.classList.add('hidden');
    }
});

// ─── Inventaris ───────────────────────────────────────────────────────────────
const INV_CUSTOMER_ITEMS_URL = '{{ route('inventory.customer-items', $customer) }}';
const INV_SEARCH_URL         = '{{ route('inventory.search') }}';
const INV_TEK_STOCK_URL      = '{{ route('inventory.technician-stock-json') }}';
const INV_ASSIGN_URL         = '{{ route('inventory.assign-to-customer') }}';
let   _invLoaded             = false;
let   _invSelectedId         = null;
let   _invSelectedSn         = null;
let   _invIsOnt              = false;
let   _invSearchTimer        = null;
let   _invOntItems           = [];
let   _invTekStock           = [];   // stok yang dipegang teknisi terpilih
let   _invAllCatHtml         = '';   // simpan opsi kategori penuh (mode gudang)

function openInventarisModal() {
    _invSelectedId  = null;
    _invSelectedSn  = null;
    _invIsOnt       = false;
    _invOntItems    = [];
    _invTekStock    = [];
    // Simpan daftar kategori penuh (mode gudang) sekali, utk restore setelah mode teknisi.
    const catSel = document.getElementById('inv-category');
    if (!_invAllCatHtml) _invAllCatHtml = catSel.innerHTML;
    else catSel.innerHTML = _invAllCatHtml;
    // reset sumber
    document.getElementById('inv-source').value = 'gudang';
    document.getElementById('inv-technician').value = '';
    document.getElementById('inv-technician-wrap').classList.add('hidden');
    // reset category
    document.getElementById('inv-category').value = '';
    document.getElementById('inv-ont-section').classList.add('hidden');
    document.getElementById('inv-sn-section').classList.add('hidden');
    document.getElementById('inv-search-section').classList.remove('hidden');
    // reset search
    document.getElementById('inv-search').value = '';
    document.getElementById('inv-results').innerHTML = '<p class="text-center text-gray-400 text-sm py-4">Ketik untuk mencari barang</p>';
    document.getElementById('inv-selected-box').classList.add('hidden');
    document.getElementById('inv-submit-btn').disabled = true;
    document.getElementById('modal-inventaris').classList.remove('hidden');
    // Jadikan dropdown (sumber, teknisi, kategori, ONT) bisa dicari.
    document.querySelectorAll('#modal-inventaris .inv-searchable').forEach(makeInvSearchable);
}
function closeInventarisModal() {
    document.getElementById('modal-inventaris').classList.add('hidden');
}
function invIsTekMode() {
    return document.getElementById('inv-source').value === 'teknisi';
}
function invTechParam() {
    const techId = document.getElementById('inv-technician').value;
    return (invIsTekMode() && techId) ? ('&technician_id=' + techId) : '';
}
function onInvSourceChange() {
    const isTek = invIsTekMode();
    document.getElementById('inv-technician-wrap').classList.toggle('hidden', !isTek);
    invResetItemSelection();
    if (isTek) {
        // Kategori & barang akan diisi dari stok teknisi setelah teknisi dipilih.
        rebuildInvCategories([]);
        document.getElementById('inv-results').innerHTML = '<p class="text-center text-amber-500 text-sm py-4">Pilih teknisi dulu untuk melihat stoknya.</p>';
        const techId = document.getElementById('inv-technician').value;
        if (techId) onInvTechnicianChange();
    } else {
        // Kembali ke mode gudang: pulihkan daftar kategori penuh.
        restoreInvCategories();
        document.getElementById('inv-results').innerHTML = '<p class="text-center text-gray-400 text-sm py-4">Ketik untuk mencari barang</p>';
    }
}
async function onInvTechnicianChange() {
    invResetItemSelection();
    const techId = document.getElementById('inv-technician').value;
    if (!techId) { rebuildInvCategories([]); return; }
    document.getElementById('inv-results').innerHTML = '<p class="text-center text-gray-400 text-sm py-4"><i class="fas fa-spinner fa-spin mr-1"></i> Memuat stok teknisi...</p>';
    try {
        const res = await fetch(INV_TEK_STOCK_URL + '?technician_id=' + techId, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
        _invTekStock = await res.json();
    } catch(e) { _invTekStock = []; }
    // Kategori = hanya jenis yang dipegang teknisi.
    const cats = {};
    _invTekStock.forEach(i => { if (i.category_id) cats[i.category_id] = i.category; });
    rebuildInvCategories(Object.entries(cats).map(([id, name]) => ({ id, name })));
    // Tampilkan langsung daftar barang yang dipegang teknisi.
    renderTekItems();
}
// Ganti opsi dropdown Kategori (mode teknisi = hanya jenis yang dipegang; kosong = reset).
function rebuildInvCategories(cats) {
    const sel = document.getElementById('inv-category');
    sel.innerHTML = '<option value="" data-name="">-- Semua Kategori --</option>' +
        cats.map(c => `<option value="${c.id}" data-name="${(c.name||'').toUpperCase()}">${c.name}</option>`).join('');
    sel.value = '';
}
function restoreInvCategories() {
    const sel = document.getElementById('inv-category');
    if (_invAllCatHtml) sel.innerHTML = _invAllCatHtml;
    sel.value = '';
}
function invResetItemSelection() {
    _invSelectedId = null; _invSelectedSn = null;
    document.getElementById('inv-selected-box').classList.add('hidden');
    document.getElementById('inv-submit-btn').disabled = true;
    document.getElementById('inv-search').value = '';
    document.getElementById('inv-ont-section').classList.add('hidden');
    document.getElementById('inv-sn-section').classList.add('hidden');
    document.getElementById('inv-search-section').classList.remove('hidden');
}
// Mode teknisi: tampilkan barang yang dipegang teknisi (filter kategori + kata kunci) langsung.
function renderTekItems() {
    const catSel  = document.getElementById('inv-category');
    const catId   = catSel.value;
    const q       = (document.getElementById('inv-search').value || '').toLowerCase();
    const results = document.getElementById('inv-results');
    let list = _invTekStock.slice();
    if (catId) list = list.filter(i => String(i.category_id) === String(catId));
    if (q) list = list.filter(i => (i.name + ' ' + i.code).toLowerCase().includes(q));
    if (!list.length) {
        results.innerHTML = '<p class="text-center text-gray-400 text-sm py-4">Teknisi tidak memegang barang' + (catId||q ? ' sesuai filter' : '') + '.</p>';
        return;
    }
    window._invTekFiltered = list;
    results.innerHTML = list.map((it, idx) => `
        <button type="button" onclick="selectTekItem(${idx})"
                class="w-full text-left px-3 py-2.5 rounded-lg hover:bg-blue-50 border border-transparent hover:border-blue-200 transition-colors flex items-center justify-between">
            <div>
                <div class="text-sm font-medium text-gray-800">${it.name} ${it.is_ont ? '<span class="text-[10px] px-1 py-0.5 rounded bg-indigo-100 text-indigo-600">ONT</span>' : ''}</div>
                <div class="text-xs text-gray-500">${it.code} &bull; Dipegang: ${it.qty} ${it.unit || ''}</div>
            </div>
            <span class="text-xs text-blue-600 font-medium">Pilih</span>
        </button>`).join('');
}
async function selectTekItem(idx) {
    const it = window._invTekFiltered[idx];
    if (!it) return;
    _invSelectedId = it.id;
    _invSelectedSn = null;
    if (it.is_ont) {
        // ONT → pilih SN yang dipegang teknisi.
        _invIsOnt = true;
        _invOntItems = [{ id: it.id, name: it.name, code: it.code }];
        document.getElementById('inv-ont-section').classList.add('hidden'); // pakai list, bukan dropdown ONT
        document.getElementById('inv-sn-section').classList.remove('hidden');
        document.getElementById('inv-sn-list').innerHTML = '<p class="text-center text-gray-400 text-xs py-2"><i class="fas fa-spinner fa-spin mr-1"></i> Memuat SN...</p>';
        try {
            const res = await fetch(`/inventory/${it.id}/available-sns?x=1` + invTechParam(), { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
            const sns = await res.json();
            if (!sns.length) { document.getElementById('inv-sn-list').innerHTML = '<p class="text-center text-gray-400 text-xs py-2">Teknisi tidak punya SN barang ini.</p>'; return; }
            document.getElementById('inv-sn-count').textContent = `(${sns.length} tersedia)`;
            document.getElementById('inv-sn-list').innerHTML = sns.map(sn => `
                <label class="flex items-center gap-2 px-2 py-1.5 rounded-lg hover:bg-blue-50 cursor-pointer">
                    <input type="radio" name="inv-sn-radio" value="${sn}" onchange="selectOntSn('${sn}', ${it.id})" class="text-blue-600 border-gray-300">
                    <span class="font-mono text-xs text-gray-800">${sn}</span>
                </label>`).join('');
        } catch(e) { document.getElementById('inv-sn-list').innerHTML = '<p class="text-center text-red-400 text-xs py-2">Gagal memuat SN.</p>'; }
    } else {
        _invIsOnt = false;
        document.getElementById('inv-sn-section').classList.add('hidden');
        document.getElementById('inv-selected-name').textContent = it.name + ' (' + it.code + ') — stok teknisi: ' + it.qty + ' ' + (it.unit || '');
        document.getElementById('inv-qty-row').classList.remove('hidden');
        const qtyEl = document.getElementById('inv-qty');
        qtyEl.value = 1; qtyEl.max = it.qty; qtyEl.dataset.max = it.qty;
        document.getElementById('inv-qty-hint').textContent = '(maks ' + it.qty + ' dari stok teknisi)';
        document.getElementById('inv-notes').value = '';
        document.getElementById('inv-selected-box').classList.remove('hidden');
        document.getElementById('inv-submit-btn').disabled = false;
    }
}
// Batasi qty agar tak melebihi stok yang dipegang teknisi (mode teknisi).
function clampInvQty(el) {
    const m = parseInt(el.dataset.max || el.max || '0', 10);
    let v = parseInt(el.value || '0', 10);
    if (isNaN(v) || v < 1) v = 1;
    if (m > 0 && v > m) v = m;
    el.value = v;
}

// Searchable dropdown mandiri (scoped ke modal — tidak menyentuh select lain di halaman).
// Sembunyikan <select> asli (value tetap bisa dibaca & event change tetap terpicu).
function makeInvSearchable(sel) {
    if (sel.dataset.invSse) return; sel.dataset.invSse = '1';
    const wrap = document.createElement('div'); wrap.className = 'relative';
    sel.parentNode.insertBefore(wrap, sel); wrap.appendChild(sel);
    sel.style.display = 'none';
    const btn = document.createElement('button'); btn.type = 'button';
    // bg-white penting: select asli tak punya bg-white → tombol jadi transparan (tembus modal).
    btn.className = sel.className.replace('inv-searchable', '') + ' bg-white text-gray-800 flex items-center justify-between text-left';
    btn.innerHTML = '<span class="truncate"></span><i class="fas fa-chevron-down text-gray-400 text-xs ml-2 shrink-0"></i>';
    wrap.appendChild(btn);
    const dd = document.createElement('div');
    dd.className = 'hidden absolute z-[90] left-0 right-0 mt-1 bg-white border border-gray-200 rounded-lg shadow-lg';
    dd.innerHTML = '<div class="p-2 border-b border-gray-100"><input type="text" class="w-full px-2 py-1.5 border border-gray-200 rounded text-sm focus:outline-none focus:ring-2 focus:ring-blue-500" placeholder="Cari…"></div><ul class="max-h-44 overflow-y-auto py-1"></ul>';
    wrap.appendChild(dd);
    const search = dd.querySelector('input'), list = dd.querySelector('ul'), label = btn.querySelector('span');
    const syncLabel = () => { const o = sel.options[sel.selectedIndex]; label.textContent = o ? o.textContent : ''; };
    const render = () => {
        const q = search.value.toLowerCase(); list.innerHTML = '';
        Array.from(sel.options).forEach(o => {
            if (o.textContent.toLowerCase().indexOf(q) === -1) return;
            const li = document.createElement('li');
            li.className = 'px-3 py-2 text-sm cursor-pointer hover:bg-blue-50 ' + (o.value === sel.value ? 'bg-blue-50 text-blue-700 font-medium' : 'text-gray-700');
            li.textContent = o.textContent;
            li.onclick = () => { sel.value = o.value; sel.dispatchEvent(new Event('change', { bubbles: true })); syncLabel(); dd.classList.add('hidden'); wrap.style.zIndex = ''; };
            list.appendChild(li);
        });
        if (!list.children.length) list.innerHTML = '<li class="px-3 py-2 text-xs text-gray-400 text-center">Tidak ada hasil</li>';
    };
    // Tutup semua dropdown lain + reset elevasi z-index wrapper-nya (biar dropdown terbuka selalu paling depan).
    const closeAllInvDd = () => document.querySelectorAll('#modal-inventaris .inv-sse-dd').forEach(d => { d.classList.add('hidden'); if (d.parentNode) d.parentNode.style.zIndex = ''; });
    btn.onclick = (e) => { e.stopPropagation(); const open = dd.classList.contains('hidden'); closeAllInvDd(); if (open) { search.value = ''; render(); dd.classList.remove('hidden'); wrap.style.zIndex = '90'; search.focus(); } };
    dd.classList.add('inv-sse-dd');
    search.oninput = render;
    document.addEventListener('click', (e) => { if (!wrap.contains(e.target)) { dd.classList.add('hidden'); wrap.style.zIndex = ''; } });
    new MutationObserver(syncLabel).observe(sel, { childList: true });
    sel.addEventListener('change', syncLabel);
    syncLabel();
}

async function onInvCategoryChange() {
    const sel      = document.getElementById('inv-category');
    const catName  = sel.options[sel.selectedIndex]?.dataset?.name ?? '';
    _invIsOnt      = catName === 'ONT';
    _invSelectedId = null;
    _invSelectedSn = null;

    document.getElementById('inv-selected-box').classList.add('hidden');
    document.getElementById('inv-submit-btn').disabled = true;

    // Mode STOK TEKNISI: daftar barang selalu dari stok teknisi (list langsung).
    if (invIsTekMode()) {
        document.getElementById('inv-ont-section').classList.add('hidden');
        document.getElementById('inv-sn-section').classList.add('hidden');
        document.getElementById('inv-search-section').classList.remove('hidden');
        renderTekItems();
        return;
    }

    if (_invIsOnt) {
        document.getElementById('inv-search-section').classList.add('hidden');
        document.getElementById('inv-sn-section').classList.add('hidden');
        document.getElementById('inv-ont-section').classList.remove('hidden');

        // Load ONT items filtered by category id
        const catId = sel.value;
        const res   = await fetch(INV_SEARCH_URL + '?q=&category=' + catId + invTechParam(), { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
        _invOntItems = await res.json();

        const ontSel = document.getElementById('inv-ont-item');
        ontSel.innerHTML = '<option value="">-- Pilih ONT --</option>' +
            _invOntItems.map(item =>
                `<option value="${item.id}">${item.name} (${item.code}) — stok: ${item.stock_current}</option>`
            ).join('');
    } else {
        document.getElementById('inv-ont-section').classList.add('hidden');
        document.getElementById('inv-search-section').classList.remove('hidden');
        // reset search state
        document.getElementById('inv-search').value = '';
        document.getElementById('inv-results').innerHTML = '<p class="text-center text-gray-400 text-sm py-4">Ketik untuk mencari barang</p>';
    }
}

async function onOntItemChange() {
    const ontSel = document.getElementById('inv-ont-item');
    const itemId = ontSel.value;
    _invSelectedId = null;
    _invSelectedSn = null;
    document.getElementById('inv-selected-box').classList.add('hidden');
    document.getElementById('inv-submit-btn').disabled = true;

    if (!itemId) {
        document.getElementById('inv-sn-section').classList.add('hidden');
        return;
    }

    _invSelectedId = parseInt(itemId);
    const item     = _invOntItems.find(i => i.id == itemId);

    document.getElementById('inv-sn-section').classList.remove('hidden');
    document.getElementById('inv-sn-list').innerHTML = '<p class="text-center text-gray-400 text-xs py-2"><i class="fas fa-spinner fa-spin mr-1"></i> Memuat SN...</p>';
    document.getElementById('inv-sn-count').textContent = '';

    try {
        const res  = await fetch(`/inventory/${itemId}/available-sns?x=1` + invTechParam(), { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
        const sns  = await res.json();

        if (!sns.length) {
            document.getElementById('inv-sn-list').innerHTML = '<p class="text-center text-gray-400 text-xs py-2">Tidak ada SN tersedia di stok.</p>';
            document.getElementById('inv-sn-count').textContent = '';
            return;
        }

        document.getElementById('inv-sn-count').textContent = `(${sns.length} tersedia)`;
        document.getElementById('inv-sn-list').innerHTML = sns.map(sn => `
            <label class="flex items-center gap-2 px-2 py-1.5 rounded-lg hover:bg-blue-50 cursor-pointer">
                <input type="radio" name="inv-sn-radio" value="${sn}"
                       onchange="selectOntSn('${sn}', ${itemId})"
                       class="text-blue-600 border-gray-300">
                <span class="font-mono text-xs text-gray-800">${sn}</span>
            </label>
        `).join('');
    } catch(e) {
        document.getElementById('inv-sn-list').innerHTML = '<p class="text-center text-red-400 text-xs py-2">Gagal memuat SN.</p>';
    }
}

function selectOntSn(sn, itemId) {
    _invSelectedSn  = sn;
    _invSelectedId  = itemId;
    const item      = _invOntItems.find(i => i.id == itemId);
    const name      = item ? item.name + ' (' + item.code + ')' : 'ONT';
    document.getElementById('inv-selected-name').textContent = name + ' — SN: ' + sn;
    document.getElementById('inv-qty-row').classList.add('hidden');   // qty=1 fixed for ONT
    document.getElementById('inv-notes').value = '';
    document.getElementById('inv-selected-box').classList.remove('hidden');
    document.getElementById('inv-submit-btn').disabled = false;
}

async function loadCustomerInventaris() {
    if (_invLoaded) return;
    const tbody = document.getElementById('inventaris-tbody');
    tbody.innerHTML = '<tr><td colspan="7" class="px-4 py-8 text-center text-gray-400"><i class="fas fa-spinner fa-spin mr-2"></i>Memuat...</td></tr>';
    try {
        const res  = await fetch(INV_CUSTOMER_ITEMS_URL, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
        const data = await res.json();
        if (!data.length) {
            tbody.innerHTML = '<tr><td colspan="7" class="px-4 py-8 text-center text-gray-400">Belum ada barang yang terpasang.</td></tr>';
        } else {
            tbody.innerHTML = data.map(t => `
                <tr class="border-t border-gray-100 hover:bg-gray-50" id="inv-row-${t.id}">
                    <td class="px-4 py-3 font-mono text-xs text-gray-500">${t.item?.code ?? '-'}</td>
                    <td class="px-4 py-3 text-gray-800 font-medium">${t.item?.name ?? '-'}</td>
                    <td class="px-4 py-3 text-center text-gray-700">${t.quantity} ${t.item?.unit ?? ''}</td>
                    <td class="px-4 py-3 font-mono text-xs text-gray-600">${t.sn ?? '-'}</td>
                    <td class="px-4 py-3 text-gray-500 text-xs">${t.notes ?? t.reason ?? '-'}</td>
                    <td class="px-4 py-3 text-gray-400 text-xs">${new Date(t.created_at).toLocaleDateString('id-ID')}</td>
                    <td class="px-4 py-3 text-center">
                        <div class="inline-block" id="inv-menu-wrap-${t.id}">
                            <button onclick="toggleInvMenu(event, ${t.id})"
                                    class="w-8 h-8 flex items-center justify-center rounded-lg text-gray-400 hover:bg-gray-100 hover:text-gray-700 transition-colors">
                                <i class="fas fa-ellipsis-vertical"></i>
                            </button>
                        </div>
                    </td>
                </tr>
            `).join('');
        }
        _invLoaded = true;
    } catch(e) {
        tbody.innerHTML = '<tr><td colspan="7" class="px-4 py-6 text-center text-red-400 text-sm">Gagal memuat data.</td></tr>';
    }
}

// Shared floating dropdown for inventaris actions
(function() {
    const dropdown = document.createElement('div');
    dropdown.id = 'inv-action-dropdown';
    dropdown.className = 'hidden fixed z-[9999] w-52 bg-white rounded-xl shadow-xl border border-gray-100 py-1 text-left';
    dropdown.innerHTML = `
        <button data-action="return"
                class="w-full px-4 py-2.5 text-sm text-green-700 hover:bg-green-50 flex items-center gap-2">
            <i class="fas fa-undo w-4 text-center"></i> Kembalikan ke stok
        </button>
        <button data-action="damaged"
                class="w-full px-4 py-2.5 text-sm text-red-700 hover:bg-red-50 flex items-center gap-2">
            <i class="fas fa-tools w-4 text-center"></i> Barang rusak
        </button>
        <button data-action="check"
                class="w-full px-4 py-2.5 text-sm text-yellow-700 hover:bg-yellow-50 flex items-center gap-2">
            <i class="fas fa-magnifying-glass w-4 text-center"></i> Masukkan ke pengecekan
        </button>
    `;
    document.body.appendChild(dropdown);

    dropdown.addEventListener('click', function(e) {
        const btn = e.target.closest('[data-action]');
        if (btn) {
            const action = btn.dataset.action;
            const tid    = parseInt(dropdown.dataset.tid);
            dropdown.classList.add('hidden');
            invAction(tid, action);
        }
    });

    document.addEventListener('click', function(e) {
        if (!e.target.closest('[id^="inv-menu-wrap-"]') && !dropdown.contains(e.target)) {
            dropdown.classList.add('hidden');
        }
    });
})();

function toggleInvMenu(event, id) {
    event.stopPropagation();
    const dropdown = document.getElementById('inv-action-dropdown');
    const btn      = event.currentTarget;
    const rect     = btn.getBoundingClientRect();
    const isOpen   = !dropdown.classList.contains('hidden') && dropdown.dataset.tid == id;

    dropdown.classList.add('hidden');
    if (isOpen) return;

    dropdown.dataset.tid = id;
    // position below button, align right
    const top  = rect.bottom + window.scrollY + 4;
    const left = rect.right + window.scrollX - 208; // 208 = w-52
    dropdown.style.top  = top + 'px';
    dropdown.style.left = Math.max(8, left) + 'px';
    dropdown.classList.remove('hidden');
}

function invAction(transactionId, action) {
    const labels = { return: 'dikembalikan ke stok', damaged: 'ditandai rusak', check: 'dimasukkan ke data pengecekan' };
    confirmDialog('Barang akan ' + labels[action] + '. Lanjutkan?', async function() {
    const urls = {
        return:  `/inventory/transactions/${transactionId}/return-to-stock`,
        damaged: `/inventory/transactions/${transactionId}/mark-damaged`,
        check:   `/inventory/transactions/${transactionId}/mark-check`,
    };

    try {
            const res  = await fetch(urls[action], {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': CSRF_TOKEN, 'Accept': 'application/json' },
            });
            const json = await res.json();
            if (json.success) {
                const row = document.getElementById('inv-row-' + transactionId);
                if (row) row.remove();
            } else {
                alert(json.message ?? 'Gagal.');
            }
        } catch(e) {
            alert('Koneksi gagal.');
        }
    });
}

function searchInventaris(q) {
    clearTimeout(_invSearchTimer);
    const results = document.getElementById('inv-results');
    // Mode STOK TEKNISI → filter lokal dari stok teknisi (bukan gudang).
    if (invIsTekMode()) {
        if (!document.getElementById('inv-technician').value) {
            results.innerHTML = '<p class="text-center text-amber-500 text-sm py-4">Pilih teknisi terlebih dahulu.</p>';
            return;
        }
        renderTekItems();
        return;
    }
    if (q.length < 2) {
        results.innerHTML = '<p class="text-center text-gray-400 text-sm py-4">Ketik min. 2 karakter</p>';
        return;
    }
    results.innerHTML = '<p class="text-center text-gray-400 text-sm py-4"><i class="fas fa-spinner fa-spin mr-1"></i>Mencari...</p>';
    _invSearchTimer = setTimeout(async () => {
        try {
            const res   = await fetch(INV_SEARCH_URL + '?q=' + encodeURIComponent(q) + invTechParam(), { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
            const items = await res.json();
            if (!items.length) {
                const isTek = document.getElementById('inv-source').value === 'teknisi';
                results.innerHTML = '<p class="text-center text-gray-400 text-sm py-4">' + (isTek ? 'Teknisi tidak memegang barang ini.' : 'Tidak ada hasil.') + '</p>';
                return;
            }
            results.innerHTML = items.map((item, idx) => `
                <button type="button" onclick="selectInvItem(${idx})"
                        data-idx="${idx}"
                        class="inv-item-btn w-full text-left px-3 py-2.5 rounded-lg hover:bg-blue-50 border border-transparent hover:border-blue-200 transition-colors flex items-center justify-between">
                    <div>
                        <div class="text-sm font-medium text-gray-800">${item.name}</div>
                        <div class="text-xs text-gray-500">${item.code} &bull; Stok: ${item.stock_current} ${item.unit}</div>
                    </div>
                    <span class="text-xs text-blue-600 font-medium">Pilih</span>
                </button>
            `).join('');
            window._invItems = items;
        } catch(e) {
            results.innerHTML = '<p class="text-center text-red-400 text-sm py-4">Koneksi gagal.</p>';
        }
    }, 350);
}

function selectInvItem(idx) {
    const item = window._invItems[idx];
    _invSelectedId = item.id;
    _invSelectedSn = null;
    document.getElementById('inv-selected-name').textContent = item.name + ' (' + item.code + ')';
    // Mode gudang: batasi qty ke stok gudang bila diketahui, hapus batasan teknisi.
    const qEl = document.getElementById('inv-qty');
    if (item.stock_current != null) { qEl.max = item.stock_current; qEl.dataset.max = item.stock_current; document.getElementById('inv-qty-hint').textContent = '(maks ' + item.stock_current + ' dari gudang)'; }
    else { qEl.removeAttribute('max'); delete qEl.dataset.max; document.getElementById('inv-qty-hint').textContent = ''; }
    document.getElementById('inv-qty').value   = 1;
    document.getElementById('inv-notes').value = '';
    document.getElementById('inv-qty-row').classList.remove('hidden');
    document.getElementById('inv-selected-box').classList.remove('hidden');
    document.getElementById('inv-submit-btn').disabled = false;
    document.querySelectorAll('.inv-item-btn').forEach(b => b.classList.remove('bg-blue-50','border-blue-300'));
    const btn = document.querySelector(`.inv-item-btn[data-idx="${idx}"]`);
    if (btn) btn.classList.add('bg-blue-50','border-blue-300');
}

async function submitInventaris() {
    if (!_invSelectedId) return;
    const notes = document.getElementById('inv-notes').value;
    let   qty   = 1;
    let   sn    = null;

    if (_invIsOnt) {
        if (!_invSelectedSn) { alert('Pilih Serial Number terlebih dahulu.'); return; }
        sn  = _invSelectedSn;
        qty = 1;
    } else {
        qty = parseInt(document.getElementById('inv-qty').value);
        if (!qty || qty < 1) { alert('Jumlah tidak valid'); return; }
    }

    // Sumber barang: gudang / stok teknisi.
    const source = document.getElementById('inv-source').value;
    const techId = document.getElementById('inv-technician').value;
    if (source === 'teknisi' && !techId) { alert('Pilih teknisi sumber barang terlebih dahulu.'); return; }

    const btn = document.getElementById('inv-submit-btn');
    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin mr-1"></i> Menyimpan...';

    try {
        const payload = { inventory_item_id: _invSelectedId, customer_id: {{ $customer->id }}, quantity: qty, notes, source };
        if (source === 'teknisi') payload.technician_id = techId;
        if (sn) payload.sn = sn;
        const res  = await fetch(INV_ASSIGN_URL, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF_TOKEN, 'X-Requested-With': 'XMLHttpRequest' },
            body: JSON.stringify(payload),
        });
        const json = await res.json();
        if (json.success) {
            closeInventarisModal();
            _invLoaded = false;
            loadCustomerInventaris();
        } else {
            alert(json.message ?? 'Gagal menyimpan.');
            btn.disabled = false;
            btn.innerHTML = '<i class="fas fa-check mr-1"></i> Simpan';
        }
    } catch(e) {
        alert('Koneksi gagal.');
        btn.disabled = false;
        btn.innerHTML = '<i class="fas fa-check mr-1"></i> Simpan';
    }
}
</script>
@endpush

{{-- Modal Set Off Sementara --}}
<div id="modal-temp-off-show" class="hidden fixed inset-0 flex items-center justify-center p-4" style="z-index:9999;background:rgba(0,0,0,0.6)"
     onclick="if(event.target===this)document.getElementById('modal-temp-off-show').classList.add('hidden')">
    <div class="bg-white rounded-2xl shadow-xl w-full max-w-sm p-6" onclick="event.stopPropagation()">
        <div class="flex items-center gap-3 mb-4">
            <div class="w-10 h-10 rounded-full bg-purple-100 flex items-center justify-center">
                <i class="fas fa-pause-circle text-purple-500"></i>
            </div>
            <div>
                <h3 class="font-semibold text-gray-800 text-sm">Set Off Sementara</h3>
                <p class="text-xs text-gray-500">{{ $customer->name }}</p>
            </div>
        </div>
        <form method="POST" action="{{ route('customers.set-temporarily-off', $customer) }}">
            @csrf
            <div class="mb-4">
                <label class="block text-xs font-semibold text-gray-600 mb-1.5">Tanggal Mulai Off Sementara</label>
                <input type="date" name="off_date" id="show-temp-off-date"
                       value="{{ date('Y-m-d') }}" min="{{ date('Y-m-d') }}"
                       class="w-full border border-gray-300 rounded-xl px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-purple-400"
                       required>
                <p class="text-[11px] text-gray-400 mt-1.5">
                    Jika hari ini → profile Mikrotik langsung diubah ke ISOLIR.<br>
                    Jika tanggal mendatang → ISOLIR diterapkan otomatis pada tanggal tersebut.
                </p>
            </div>
            <div class="flex gap-2">
                <button type="button" onclick="document.getElementById('modal-temp-off-show').classList.add('hidden')"
                        class="flex-1 px-4 py-2 rounded-xl text-sm font-medium border border-gray-200 text-gray-600 hover:bg-gray-50">
                    Batal
                </button>
                <button type="submit"
                        class="flex-1 px-4 py-2 rounded-xl text-sm font-medium bg-purple-600 text-white hover:bg-purple-700">
                    Konfirmasi
                </button>
            </div>
        </form>
    </div>
</div>

{{-- Modal Set Portal Password --}}
<div id="modal-portal-password" class="hidden fixed inset-0 flex items-center justify-center p-4" style="z-index:9999;background:rgba(0,0,0,0.6)"
     x-data="{ showPwd: false, showNewPwd: false }">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-sm">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100">
            <h3 class="font-bold text-gray-800 flex items-center gap-2">
                <i class="fas fa-key text-green-500"></i> Password Portal
            </h3>
            <button onclick="document.getElementById('modal-portal-password').classList.add('hidden')"
                    class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
        </div>
        @if($customer->portal_password_plain)
        {{-- Password sudah pernah di-set lewat panel → bisa di-show --}}
        <div class="px-6 py-4 space-y-3 border-b border-gray-100 bg-gradient-to-br from-green-50 to-emerald-50">
            <p class="text-xs text-gray-500">Password saat ini untuk login portal pelanggan:</p>
            <div class="flex items-center gap-2">
                <input :type="showPwd ? 'text' : 'password'"
                       :value="@js($customer->portal_password_plain)"
                       readonly
                       class="flex-1 px-3 py-2 bg-white border border-green-200 rounded-lg text-sm font-mono text-green-700 focus:outline-none">
                <button type="button" @click="showPwd = !showPwd" :title="showPwd ? 'Sembunyikan' : 'Tampilkan'"
                        class="px-3 py-2 text-green-600 hover:text-green-700 bg-white border border-green-200 rounded-lg">
                    <i :class="showPwd ? 'fas fa-eye-slash' : 'fas fa-eye'"></i>
                </button>
                <button type="button"
                        @click="navigator.clipboard.writeText(@js($customer->portal_password_plain)); $event.target.closest('button').innerHTML = '<i class=\'fas fa-check\'></i>'; setTimeout(() => $event.target.closest('button').innerHTML = '<i class=\'fas fa-copy\'></i>', 1500);"
                        title="Salin password"
                        class="px-3 py-2 text-green-600 hover:text-green-700 bg-white border border-green-200 rounded-lg">
                    <i class="fas fa-copy"></i>
                </button>
            </div>
            <p class="text-[11px] text-gray-400 flex items-start gap-1">
                <i class="fas fa-info-circle text-gray-400 mt-0.5"></i>
                <span>Password disimpan terenkripsi & hanya bisa dilihat oleh staf yang punya akses ke akun pelanggan ini.</span>
            </p>
        </div>
        @elseif($customer->portal_password)
        <div class="px-6 pt-4 mx-6 mt-4 mb-0 rounded-lg bg-amber-50 border border-amber-200 px-3 py-2 text-xs text-amber-700 flex items-start gap-2">
            <i class="fas fa-triangle-exclamation mt-0.5"></i>
            <span>Password sudah diatur tapi versi plain tidak tersedia (mis. di-set sebelum fitur show ini ada, atau di-update lewat portal pelanggan). Set ulang di bawah untuk bisa menampilkan password.</span>
        </div>
        @endif
        <form method="POST" action="{{ route('customers.set-portal-password', $customer) }}" class="px-6 py-5 space-y-4">
            @csrf
            <p class="text-sm text-gray-500">
                {{ $customer->portal_password ? 'Ubah' : 'Atur' }} password untuk login portal & aplikasi pelanggan <span class="font-semibold text-gray-700">{{ $customer->name }}</span>.
            </p>
            <div>
                <div class="flex items-center justify-between mb-1.5">
                    <label class="block text-xs font-semibold text-gray-600">Password Baru</label>
                    <button type="button" @click="showNewPwd = !showNewPwd"
                            class="text-[11px] text-green-600 hover:text-green-700 inline-flex items-center gap-1">
                        <i :class="showNewPwd ? 'fas fa-eye-slash' : 'fas fa-eye'"></i>
                        <span x-text="showNewPwd ? 'Sembunyikan' : 'Tampilkan'"></span>
                    </button>
                </div>
                <input :type="showNewPwd ? 'text' : 'password'" name="portal_password" required minlength="6"
                       class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-green-500"
                       placeholder="Min. 6 karakter">
            </div>
            <div>
                <label class="block text-xs font-semibold text-gray-600 mb-1.5">Konfirmasi Password</label>
                <input :type="showNewPwd ? 'text' : 'password'" name="portal_password_confirmation" required
                       class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-green-500"
                       placeholder="Ulangi password">
            </div>
            <div class="flex gap-2 pt-1">
                <button type="button" onclick="document.getElementById('modal-portal-password').classList.add('hidden')"
                        class="flex-1 px-4 py-2 text-sm border border-gray-200 rounded-xl text-gray-600 hover:bg-gray-50">Batal</button>
                <button type="submit"
                        class="flex-1 px-4 py-2 text-sm bg-green-600 text-white rounded-xl hover:bg-green-700 font-semibold">
                    <i class="fas fa-save mr-1"></i> Simpan
                </button>
            </div>
        </form>
    </div>
</div>

{{-- Modal Riwayat Poin --}}
<div id="modal-points" class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-2xl max-h-[85vh] flex flex-col">
        <div class="flex items-center justify-between px-5 py-3 border-b border-gray-100">
            <h3 class="font-semibold text-gray-800"><i class="fas fa-star text-amber-500 mr-2"></i>Riwayat Poin Loyalitas</h3>
            <button onclick="document.getElementById('modal-points').classList.add('hidden')" class="text-gray-400 hover:text-gray-600 text-lg">&times;</button>
        </div>
        <div class="overflow-y-auto p-5">
            <div class="bg-amber-50 border border-amber-200 rounded-lg px-3 py-2 mb-3 flex items-center gap-2 text-sm">
                <i class="fas fa-coins text-amber-500"></i>
                <span>Total saldo poin: <strong class="text-amber-700 text-base">{{ number_format($customer->total_points ?? 0) }}</strong></span>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 border-b border-gray-200">
                        <tr>
                            <th class="px-3 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Tanggal</th>
                            <th class="px-3 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Sumber</th>
                            <th class="px-3 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Catatan</th>
                            <th class="px-3 py-1.5 text-right text-xs font-semibold text-gray-500 uppercase">Nominal</th>
                            <th class="px-3 py-1.5 text-right text-xs font-semibold text-gray-500 uppercase">Poin</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200">
                        @forelse (($pointsHistory ?? []) as $p)
                        <tr>
                            <td class="px-3 py-1.5 text-xs text-gray-500">{{ $p->created_at->format('d M Y H:i') }}</td>
                            <td class="px-3 py-1.5">
                                @if ($p->source === 'payment')
                                <span class="inline-flex items-center px-2 py-0.5 text-[11px] font-medium rounded-full bg-green-100 text-green-700">Pembayaran</span>
                                @elseif ($p->source === 'redeem')
                                <span class="inline-flex items-center px-2 py-0.5 text-[11px] font-medium rounded-full bg-blue-100 text-blue-700">Redeem</span>
                                @else
                                <span class="inline-flex items-center px-2 py-0.5 text-[11px] font-medium rounded-full bg-gray-100 text-gray-600">{{ ucfirst($p->source) }}</span>
                                @endif
                            </td>
                            <td class="px-3 py-1.5 text-xs text-gray-700">
                                @if ($p->invoice)
                                <a href="{{ $p->invoice->is_manual ? route('invoices.manual.show', $p->invoice) : route('invoices.show', $p->invoice) }}" class="font-mono text-blue-600 hover:underline">{{ $p->invoice->invoice_number }}</a>
                                @endif
                                <span class="text-gray-500">{{ $p->notes }}</span>
                            </td>
                            <td class="px-3 py-1.5 text-right font-mono text-xs text-gray-700">
                                {{ $p->amount ? 'Rp ' . number_format($p->amount, 0, ',', '.') : '—' }}
                            </td>
                            <td class="px-3 py-1.5 text-right">
                                @if ($p->points >= 0)
                                <span class="font-bold text-green-600">+{{ number_format($p->points) }}</span>
                                @else
                                <span class="font-bold text-red-600">{{ number_format($p->points) }}</span>
                                @endif
                            </td>
                        </tr>
                        @empty
                        <tr><td colspan="5" class="px-3 py-8 text-center text-gray-400 text-sm">Belum ada transaksi poin.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection
