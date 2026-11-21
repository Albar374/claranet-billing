@extends('layouts.reseller-portal')
@section('title', 'Detail Pelanggan')
@section('header', 'Detail Pelanggan')

@php
    $packagePrice = (float) optional($customer->package)->price;
    $addonsTotal  = $customerAddons->sum(fn($a) => (float) $a->price);
    $grandTotal   = $packagePrice + $addonsTotal;
    $isGpon       = $customer->olt_device_id && $customer->oltDevice?->device_type === 'olt';
    $hasOnt       = $customer->olt_port && $customer->olt_ont_id;
@endphp

@section('content')
<div class="space-y-6">

    {{-- Header --}}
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
                            'active'        => 'Aktif',
                            'inactive'      => 'Off Permanen',
                            'off_sementara' => 'Off Sementara',
                            default         => ucfirst($customer->status),
                        };
                        $statusClass = match($customer->status) {
                            'active'        => 'bg-green-100 text-green-700',
                            'inactive'      => 'bg-gray-200 text-gray-700',
                            'off_sementara' => 'bg-purple-100 text-purple-700',
                            default         => 'bg-gray-100 text-gray-600',
                        };
                    @endphp
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium {{ $statusClass }}">{{ $statusLabel }}</span>
                    @if($customer->service_status === 'isolir')
                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-semibold bg-red-100 text-red-700">
                        <i class="fas fa-ban text-[9px]"></i> Isolir
                    </span>
                    @endif
                    @if($customer->inactive_scheduled_at)
                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-medium bg-orange-100 text-orange-700">
                        <i class="fas fa-clock text-[9px]"></i> Inactive per {{ $customer->inactive_scheduled_at->format('d M Y') }}
                    </span>
                    @endif
                    @if($customer->temp_off_scheduled_at)
                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-medium bg-purple-100 text-purple-700">
                        <i class="fas fa-clock text-[9px]"></i> ISOLIR per {{ $customer->temp_off_scheduled_at->format('d M Y') }}
                    </span>
                    @endif
                    @if($customer->join_date)
                    <span class="inline-flex items-center gap-1 text-xs text-gray-500">
                        <i class="fas fa-calendar-check text-green-500"></i>
                        Aktif sejak {{ \Carbon\Carbon::parse($customer->join_date)->format('d M Y') }}
                        <span class="text-gray-400">({{ \Carbon\Carbon::parse($customer->join_date)->diffForHumans(null, true, true, 2) }})</span>
                    </span>
                    @endif
                </div>
            </div>
        </div>
        <div class="flex gap-2 flex-wrap">
            @include('customers._incomplete-data', ['customer' => $customer])
            <a href="{{ route('reseller.customers') }}" class="inline-flex items-center gap-2 px-4 py-2 bg-white text-gray-700 text-sm font-medium rounded-xl border border-gray-200 hover:bg-gray-50 transition-colors">
                <i class="fas fa-arrow-left"></i> Kembali
            </a>
            <button type="button" onclick="document.getElementById('rs-modal-portal-password').classList.remove('hidden')"
                    class="inline-flex items-center gap-2 px-4 py-2 bg-white text-green-700 text-sm font-medium rounded-xl border border-green-200 hover:bg-green-50 transition-colors"
                    title="{{ $customer->portal_password ? 'Lihat / ubah password portal pelanggan' : 'Atur password portal' }}">
                <i class="fas fa-key"></i>
                <span class="hidden sm:inline">{{ $customer->portal_password ? 'Password' : 'Set Password' }}</span>
                @if($customer->portal_password)<i class="fas fa-check-circle text-green-500 text-xs"></i>@endif
            </button>
            @if (\Illuminate\Support\Facades\Route::has('reseller.telegram.links') && trim((string) data_get($r->telegram_bot_config, 'token', '')) !== '')
            <a href="{{ route('reseller.telegram.links', ['type' => 'customer', 'id' => $customer->id]) }}"
               class="inline-flex items-center gap-2 px-4 py-2 bg-white text-sky-700 text-sm font-medium rounded-xl border border-sky-200 hover:bg-sky-50 transition-colors"
               title="Buat link tautan Telegram untuk pelanggan ini">
                <i class="fab fa-telegram"></i>
                <span class="hidden sm:inline">Link Telegram</span>
            </a>
            @endif
            <a href="{{ route('reseller.customers.edit', $customer) }}" class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700 transition-colors">
                <i class="fas fa-pen"></i> Request Edit Data
            </a>
        </div>
    </div>

    @if(session('success'))<div class="px-4 py-2.5 bg-green-50 border border-green-200 text-green-700 text-sm rounded-xl">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="px-4 py-2.5 bg-red-50 border border-red-200 text-red-700 text-sm rounded-xl">{{ session('error') }}</div>@endif

    {{-- Pending requests --}}
    @if($pendingRequests->isNotEmpty())
    <div class="bg-amber-50 border border-amber-200 rounded-xl p-4">
        <div class="flex items-center gap-2 mb-2">
            <i class="fas fa-clock text-amber-600"></i>
            <h3 class="text-sm font-semibold text-amber-800">{{ $pendingRequests->count() }} permintaan menunggu persetujuan admin</h3>
        </div>
        <div class="space-y-1">
            @foreach($pendingRequests as $req)
            <div class="flex items-center justify-between text-xs">
                <span class="text-amber-700"><i class="fas fa-arrow-right mr-1"></i> {{ $req->type_label }}</span>
                <span class="text-amber-600">{{ $req->created_at->diffForHumans() }}</span>
            </div>
            @endforeach
        </div>
    </div>
    @endif

    {{-- Tab Navigation --}}
    <div class="border-b border-gray-200 overflow-x-auto">
        <nav class="flex gap-1 min-w-max">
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
        </nav>
    </div>

    {{-- Tab: Informasi --}}
    <div id="tab-informasi" class="grid grid-cols-1 lg:grid-cols-3 gap-6">

        <div class="space-y-5">

            {{-- Info Pribadi --}}
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5">
                <h3 class="font-semibold text-gray-800 mb-4 flex items-center gap-2">
                    <i class="fas fa-user text-blue-500"></i> Informasi Pribadi
                </h3>
                <div class="space-y-3">
                    <div class="flex justify-between text-sm">
                        <span class="text-gray-500">Email</span>
                        <span class="text-gray-800">{{ $customer->email ?? '-' }}</span>
                    </div>
                    <div class="flex justify-between text-sm">
                        <span class="text-gray-500">WhatsApp</span>
                        @if($customer->whatsapp)
                        <a href="https://wa.me/{{ preg_replace('/^0/', '62', preg_replace('/\D/', '', $customer->whatsapp)) }}" target="_blank" class="text-green-600 hover:underline font-medium">
                            <i class="fab fa-whatsapp mr-1"></i>{{ $customer->whatsapp }}
                        </a>
                        @else <span class="text-gray-400">-</span> @endif
                    </div>
                    <div class="flex justify-between text-sm">
                        <span class="text-gray-500">No. KTP / NIK</span>
                        <span class="text-gray-800 font-mono">{{ $customer->id_card ?: '-' }}</span>
                    </div>
                    @php
                        // KTP — fallback: cek public dulu (reseller-created), lalu private (admin-created)
                        $ktpUrl = null;
                        if ($customer->ktp_photo) {
                            $ktpUrl = \Storage::disk('public')->exists($customer->ktp_photo)
                                ? '/storage/' . $customer->ktp_photo
                                : secure_file_url($customer->ktp_photo);
                        }
                        $houseUrl = $customer->photo_house ? '/storage/' . $customer->photo_house : null;
                    @endphp
                    <div class="flex justify-between items-center text-sm">
                        <span class="text-gray-500">Foto</span>
                        <div class="flex items-center gap-1.5 flex-wrap">
                            @if($ktpUrl)
                            <button type="button" onclick="openPhoto('{{ $ktpUrl }}', 'Foto KTP', 'fa-id-card', 'text-blue-500')" class="inline-flex items-center gap-1 px-2.5 py-1 bg-blue-50 text-blue-600 rounded-lg text-xs hover:bg-blue-100 transition-colors"><i class="fas fa-id-card"></i> KTP</button>
                            @endif
                            <button type="button" onclick="openUploadPhoto('ktp')" title="{{ $ktpUrl ? 'Ganti foto KTP' : 'Upload foto KTP' }}"
                                    class="inline-flex items-center gap-1 px-2 py-1 bg-blue-50 text-blue-600 rounded-lg text-xs hover:bg-blue-100 transition-colors">
                                <i class="fas {{ $ktpUrl ? 'fa-camera-rotate' : 'fa-upload' }}"></i>
                            </button>
                            @if($houseUrl)
                            <button type="button" onclick="openPhoto('{{ $houseUrl }}', 'Foto Rumah', 'fa-house', 'text-orange-500')" class="inline-flex items-center gap-1 px-2.5 py-1 bg-orange-50 text-orange-600 rounded-lg text-xs hover:bg-orange-100 transition-colors"><i class="fas fa-house"></i> Rumah</button>
                            @endif
                            <button type="button" onclick="openUploadPhoto('house')" title="{{ $houseUrl ? 'Ganti foto rumah' : 'Upload foto rumah' }}"
                                    class="inline-flex items-center gap-1 px-2 py-1 bg-orange-50 text-orange-600 rounded-lg text-xs hover:bg-orange-100 transition-colors">
                                <i class="fas {{ $houseUrl ? 'fa-camera-rotate' : 'fa-upload' }}"></i>
                            </button>
                        </div>
                    </div>
                    <div class="pt-2 border-t border-gray-100">
                        <p class="text-gray-500 text-xs mb-1">Alamat</p>
                        <p class="text-gray-800 text-sm">{{ $customer->address }}</p>
                    </div>
                    @if($customer->latitude && $customer->longitude)
                    <div class="pt-2 border-t border-gray-100">
                        <p class="text-gray-500 text-xs mb-1">Koordinat</p>
                        <a href="https://maps.google.com/?q={{ $customer->latitude }},{{ $customer->longitude }}" target="_blank" class="text-blue-600 hover:underline text-sm">
                            <i class="fas fa-map-pin mr-1"></i>{{ number_format($customer->latitude,5) }}, {{ number_format($customer->longitude,5) }}
                        </a>
                    </div>
                    @endif
                </div>
            </div>

            {{-- Paket & Billing --}}
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5">
                <h3 class="font-semibold text-gray-800 mb-4 flex items-center gap-2">
                    <i class="fas fa-box text-green-500"></i> Paket &amp; Billing
                </h3>
                @if($customer->package)
                <div class="bg-blue-50 rounded-xl p-4 mb-4">
                    <p class="font-semibold text-blue-800">
                        {{ $customer->package->name }}
                        @if($customerAddons->isNotEmpty())
                            <span class="text-blue-600">+ {{ $customerAddons->pluck('name')->join(' + ') }}</span>
                        @endif
                    </p>
                    @if($customerAddons->isNotEmpty())
                    <p class="text-blue-500 text-xs mt-1.5">
                        Rp {{ number_format($packagePrice, 0, ',', '.') }}
                        @foreach($customerAddons as $addon)
                            + Rp {{ number_format((float)$addon->price, 0, ',', '.') }}
                        @endforeach
                    </p>
                    @endif
                    <p class="text-blue-800 font-bold text-lg mt-1">
                        Rp {{ number_format($grandTotal, 0, ',', '.') }}<span class="text-blue-500 text-sm font-normal">/bulan</span>
                    </p>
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
                    @if($customer->join_date)
                    <div class="flex justify-between">
                        <span class="text-gray-500">Tgl Aktif</span>
                        <span class="text-gray-800">{{ \Carbon\Carbon::parse($customer->join_date)->format('d M Y') }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-gray-500">Lama Berlangganan</span>
                        <span class="text-gray-800 font-medium text-green-700">{{ \Carbon\Carbon::parse($customer->join_date)->diffForHumans(null, true, true, 2) }}</span>
                    </div>
                    @endif
                </div>
            </div>

        </div>

        <div class="lg:col-span-2 space-y-5">

            {{-- Riwayat Invoice --}}
            <div class="bg-white rounded-xl shadow-sm border border-gray-100">
                <div class="flex items-center justify-between px-5 py-4 border-b border-gray-100">
                    <h3 class="font-semibold text-gray-800">Riwayat Invoice</h3>
                    <a href="{{ route('reseller.invoices', ['search' => $customer->customer_id]) }}" class="text-sm text-blue-600 hover:underline">Lihat Semua</a>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full">
                        <thead><tr class="border-b border-gray-100">
                            <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase">No. Invoice</th>
                            <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Periode</th>
                            <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Total</th>
                            <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Status</th>
                            <th class="px-5 py-3"></th>
                        </tr></thead>
                        <tbody class="divide-y divide-gray-50">
                            @forelse($invoices as $inv)
                            <tr class="hover:bg-gray-50">
                                <td class="px-5 py-3 text-sm font-medium text-blue-600">{{ $inv->invoice_number }}</td>
                                <td class="px-5 py-3 text-xs text-gray-500">
                                    @if($inv->period_start)
                                    {{ \Carbon\Carbon::parse($inv->period_start)->format('d M') }} – {{ \Carbon\Carbon::parse($inv->period_end)->format('d M Y') }}
                                    @else <span class="text-gray-300">—</span> @endif
                                </td>
                                <td class="px-5 py-3 text-sm font-semibold">Rp {{ number_format($inv->total_amount, 0, ',', '.') }}</td>
                                <td class="px-5 py-3">
                                    @php $invCls = match($inv->status) { 'paid'=>'bg-emerald-100 text-emerald-700','unpaid'=>'bg-amber-100 text-amber-700','overdue'=>'bg-red-100 text-red-700','temporarily_off'=>'bg-purple-100 text-purple-700',default=>'bg-gray-100 text-gray-600' }; $invLabel = match($inv->status) { 'paid'=>'Lunas','unpaid'=>'Belum Lunas','overdue'=>'Jatuh Tempo','temporarily_off'=>'Off Sementara',default=>ucfirst($inv->status) }; @endphp
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium {{ $invCls }}">{{ $invLabel }}</span>
                                </td>
                                <td class="px-5 py-3"><a href="{{ route('reseller.invoices.show', $inv) }}" class="text-gray-400 hover:text-blue-600"><i class="fas fa-eye"></i></a></td>
                            </tr>
                            @empty
                            <tr><td colspan="5" class="px-5 py-8 text-center text-gray-400 text-sm">Belum ada invoice</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            {{-- Riwayat Pembayaran --}}
            <div class="bg-white rounded-xl shadow-sm border border-gray-100">
                <div class="px-5 py-4 border-b border-gray-100">
                    <h3 class="font-semibold text-gray-800">Riwayat Pembayaran</h3>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full">
                        <thead><tr class="border-b border-gray-100">
                            <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase">No. Bayar</th>
                            <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Jumlah</th>
                            <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Metode</th>
                            <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Tanggal</th>
                        </tr></thead>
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

            @if($customer->notes)
            <div class="bg-amber-50 border border-amber-200 rounded-xl p-5">
                <h3 class="font-semibold text-amber-800 mb-2 flex items-center gap-2"><i class="fas fa-note-sticky"></i> Catatan</h3>
                <p class="text-amber-900 text-sm whitespace-pre-line">{{ $customer->notes }}</p>
            </div>
            @endif

        </div>
    </div>

    {{-- Tab: Data Teknis --}}
    <div id="tab-teknis" class="hidden space-y-6" x-data="{ showPass: false }">

        {{-- Data Paket/Layanan --}}
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5">
            <h3 class="font-semibold text-gray-800 mb-4 flex items-center gap-2">
                <i class="fas fa-box text-blue-500"></i> Data Paket &amp; Layanan
            </h3>
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                {{-- Paket --}}
                <div class="bg-blue-50 rounded-xl p-4">
                    <p class="text-xs text-blue-500 font-semibold uppercase tracking-wide mb-1">Paket</p>
                    @if($customer->package)
                        <p class="font-bold text-blue-800 text-sm">{{ $customer->package->name }}</p>
                        @if($customer->package->speed_download || $customer->package->speed_upload)
                        <p class="text-xs text-blue-600 mt-0.5">
                            {{ $customer->package->speed_download ?? '-' }} / {{ $customer->package->speed_upload ?? '-' }} Mbps
                        </p>
                        @endif
                    @else
                        <p class="text-sm text-gray-400 italic">—</p>
                    @endif
                </div>
                {{-- Harga Paket --}}
                <div class="bg-green-50 rounded-xl p-4">
                    <p class="text-xs text-green-500 font-semibold uppercase tracking-wide mb-1">Harga Paket</p>
                    <p class="font-bold text-green-800 text-sm">Rp {{ number_format($packagePrice, 0, ',', '.') }}</p>
                    @if($addonsTotal > 0)
                    <p class="text-xs text-green-600 mt-0.5">+ Rp {{ number_format($addonsTotal, 0, ',', '.') }} addon</p>
                    @endif
                </div>
                {{-- Total Tagihan --}}
                <div class="bg-amber-50 rounded-xl p-4">
                    <p class="text-xs text-amber-500 font-semibold uppercase tracking-wide mb-1">Total/Bulan</p>
                    <p class="font-bold text-amber-800 text-sm">Rp {{ number_format($grandTotal, 0, ',', '.') }}</p>
                    <p class="text-xs text-amber-600 mt-0.5">Tgl. tagihan: {{ $customer->billing_date ?? '—' }}</p>
                </div>
                {{-- Status Layanan --}}
                <div class="bg-gray-50 rounded-xl p-4">
                    <p class="text-xs text-gray-500 font-semibold uppercase tracking-wide mb-1">Status Layanan</p>
                    @php
                        $svcLabel = $customer->service_status === 'isolir' ? 'Isolir' : 'Normal';
                        $svcCls   = $customer->service_status === 'isolir' ? 'text-red-700' : 'text-emerald-700';
                    @endphp
                    <p class="font-bold text-sm {{ $svcCls }}">{{ $svcLabel }}</p>
                    @if($customer->zone)
                    <p class="text-xs text-gray-500 mt-0.5">Zona: {{ $customer->zone->name }}</p>
                    @endif
                </div>
            </div>
            {{-- Addon list --}}
            @if($customerAddons->isNotEmpty())
            <div class="mt-3 pt-3 border-t border-gray-100">
                <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide mb-2">Addon</p>
                <div class="flex flex-wrap gap-2">
                    @foreach($customerAddons as $addon)
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-indigo-50 text-indigo-700 text-xs border border-indigo-100">
                        <i class="fas fa-plus text-[10px]"></i>
                        {{ $addon->name }}
                        <span class="text-indigo-500 font-mono">+Rp {{ number_format($addon->price, 0, ',', '.') }}</span>
                    </span>
                    @endforeach
                </div>
            </div>
            @endif
        </div>

        {{-- Koneksi grid --}}
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

        {{-- Data Koneksi --}}
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5">
            <div class="flex items-center justify-between flex-wrap gap-2 mb-4">
                <h3 class="font-semibold text-gray-800 flex items-center gap-2">
                    <i class="fas fa-network-wired text-purple-500"></i> Data Koneksi
                    @php
                        $isStatic = $customer->connection_type === 'static'
                                 || (empty($customer->pppoe_username) && !empty($customer->ip_address));
                    @endphp
                    @if($isStatic)
                        <span class="inline-flex items-center gap-1 px-2 py-0.5 text-[10px] font-medium rounded-full bg-purple-100 text-purple-700">
                            <i class="fas fa-fingerprint text-[9px]"></i> Static IP
                        </span>
                    @elseif($customer->pppoe_username || $customer->connection_type === 'pppoe')
                        <span class="inline-flex items-center gap-1 px-2 py-0.5 text-[10px] font-medium rounded-full bg-blue-100 text-blue-700">
                            <i class="fas fa-key text-[9px]"></i> PPPoE
                        </span>
                    @endif
                </h3>
                <div class="flex items-center gap-1 flex-wrap justify-end">
                    @if($customer->pppoe_username)
                    <span id="pppoe-status-badge" class="hidden inline-flex items-center gap-1.5 px-2 py-0.5 rounded-full text-xs font-semibold bg-gray-100 text-gray-400">
                        <span class="w-2 h-2 rounded-full bg-gray-300" id="pppoe-dot"></span>
                        <span id="pppoe-status-label">-</span>
                    </span>
                    <button onclick="checkPppoe()" id="btn-cek-pppoe" title="Cek status online"
                            class="inline-flex items-center gap-1 px-2 py-1 text-xs bg-blue-50 text-blue-600 rounded-lg hover:bg-blue-100 transition-colors">
                        <i class="fas fa-circle-dot text-xs" id="pppoe-icon"></i>
                        <span id="pppoe-btn-label">Cek Koneksi</span>
                    </button>
                    @endif
                    @if($customer->pppoe_username || $isStatic)
                    <form method="POST" action="{{ route('reseller.customers.resync', $customer) }}" class="inline"
                          onsubmit="return confirm('Tulis ulang data {{ $customer->pppoe_username ? 'PPPoE' : 'IP statis' }} pelanggan ini ke MikroTik agar sesuai data sistem?');">
                        @csrf
                        <button type="submit"
                                class="inline-flex items-center gap-1 px-2 py-1 text-xs bg-cyan-50 text-cyan-600 rounded-lg hover:bg-cyan-100 transition-colors"
                                title="Tulis ulang secret PPPoE / queue ke MikroTik sesuai data sistem">
                            <i class="fas fa-rotate text-xs"></i> Sinkron ke MikroTik
                        </button>
                    </form>
                    @endif
                    <button onclick="document.getElementById('modal-teknis').classList.remove('hidden')"
                            class="inline-flex items-center gap-1 px-2 py-1 text-xs bg-purple-50 text-purple-600 rounded-lg hover:bg-purple-100 transition-colors"
                            title="Ajukan edit data teknis (perlu approval admin)">
                        <i class="fas fa-clipboard-check text-xs"></i> Ajukan Edit
                    </button>
                </div>
            </div>
            <div class="space-y-2 text-sm">
                @if($customer->pppoe_username)
                <div class="flex justify-between">
                    <span class="text-gray-500">PPPoE User</span>
                    <span class="text-gray-800 font-mono">{{ $customer->pppoe_username }}</span>
                </div>
                @endif
                @if($customer->pppoe_password)
                <div class="flex justify-between items-center">
                    <span class="text-gray-500">PPPoE Password</span>
                    <div class="flex items-center gap-1.5">
                        <span class="font-mono text-gray-800" x-text="showPass ? '{{ $customer->pppoe_password }}' : '••••••••'"></span>
                        <button type="button" @click="showPass = !showPass" class="text-gray-400 hover:text-gray-600 text-xs">
                            <i :class="showPass ? 'fas fa-eye-slash' : 'fas fa-eye'"></i>
                        </button>
                    </div>
                </div>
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
                </div>
                @elseif($customer->pppoe_username && $customer->ip_address)
                <div class="flex justify-between">
                    <span class="text-gray-500">IP Statis</span>
                    <span class="text-gray-800 font-mono">{{ $customer->ip_address }}</span>
                </div>
                @endif
                @if($customer->mac_address)
                <div class="flex justify-between">
                    <span class="text-gray-500">MAC</span>
                    <span class="font-mono text-gray-800">{{ $customer->mac_address }}</span>
                </div>
                @endif
                <div class="flex justify-between">
                    <span class="text-gray-500">ODP</span>
                    <span class="text-gray-800">{{ $customer->odp?->name ?? '-' }}</span>
                </div>
                @if($customer->modem_sn)
                <div class="flex justify-between">
                    <span class="text-gray-500">Modem SN</span>
                    <span class="font-mono text-gray-800">{{ $customer->modem_sn }}</span>
                </div>
                @endif

                {{-- Live PPPoE session --}}
                @if($customer->pppoe_username)
                <div id="pppoe-live" class="hidden space-y-2 pt-2 border-t border-green-100 mt-2">
                    <div class="flex justify-between"><span class="text-gray-500">IP Sesi</span><span id="pppoe-address" class="text-gray-800 font-mono">-</span></div>
                    <div class="flex justify-between"><span class="text-gray-500">Uptime</span><span id="pppoe-uptime" class="text-green-600 font-semibold">-</span></div>
                    <div class="flex justify-between"><span class="text-gray-500">Download</span><span id="pppoe-bytes-out" class="text-blue-600 font-semibold">-</span></div>
                    <div class="flex justify-between"><span class="text-gray-500">Upload</span><span id="pppoe-bytes-in" class="text-orange-500 font-semibold">-</span></div>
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
                            <p class="text-sm font-bold text-blue-700">{{ formatBytes($usage->bytes_out) }}</p>
                        </div>
                        <div class="bg-orange-50 rounded-lg px-3 py-2 text-center">
                            <p class="text-[10px] text-orange-500 font-semibold uppercase mb-0.5">Upload</p>
                            <p class="text-sm font-bold text-orange-600">{{ formatBytes($usage->bytes_in) }}</p>
                        </div>
                    </div>
                    @if($usage->ip_address)
                    <div class="flex justify-between mt-2 text-xs"><span class="text-gray-400">IP Terakhir</span><span class="font-mono text-gray-600">{{ $usage->ip_address }}</span></div>
                    @endif
                    @if($usage->uptime)
                    <div class="flex justify-between mt-1 text-xs"><span class="text-gray-400">Uptime Terakhir</span><span class="text-gray-600">{{ $usage->uptime }}</span></div>
                    @endif
                    <p class="text-[10px] text-gray-400 mt-1.5 text-right">{{ $usage->recorded_at->format('d M Y H:i') }}</p>
                </div>
                @endif
            </div>
        </div>

        {{-- Ping Pelanggan via MikroTik (PPPoE atau Static IP) --}}
        @if($customer->pppoe_username || $isStatic)
        <div class="bg-white rounded-xl shadow-sm border border-gray-100">
            <div class="flex items-center justify-between px-5 py-4 border-b border-gray-100">
                <h3 class="font-semibold text-gray-800 flex items-center gap-2 text-sm">
                    <i class="fas fa-satellite-dish text-cyan-500"></i> Ping ke Pelanggan
                    @if($isStatic)
                    <span class="text-[10px] font-mono text-purple-600 bg-purple-50 px-1.5 py-0.5 rounded">{{ $customer->ip_address }}</span>
                    @endif
                </h3>
                <button type="button" onclick="rsPingCustomer()" id="rs-btn-ping"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-cyan-50 text-cyan-700 text-xs font-medium rounded-lg hover:bg-cyan-100 transition-colors">
                    <i class="fas fa-bolt text-[11px]" id="rs-icon-ping"></i>
                    Ping Sekarang
                </button>
            </div>
            <div id="rs-ping-result" class="px-5 py-4 text-center">
                <div class="py-2">
                    <i class="fas fa-wifi text-gray-300 text-2xl mb-2 block"></i>
                    <p class="text-sm text-gray-400">Klik tombol untuk ping IP pelanggan via MikroTik</p>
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

        {{-- Traffic PPPoE Live --}}
        @if($customer->pppoe_username)
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 lg:col-span-2"
             x-data="rsTrafficWidget('{{ route('reseller.customers.pppoe-traffic', $customer) }}')">
            <div class="flex items-center justify-between px-5 py-4 border-b border-gray-100 flex-wrap gap-2">
                <h3 class="font-semibold text-gray-800 flex items-center gap-2 text-sm">
                    <i class="fas fa-chart-line text-indigo-500"></i> Traffic PPPoE Live
                    <span x-show="running" x-cloak class="inline-flex items-center gap-1 text-[10px] font-mono px-1.5 py-0.5 rounded bg-green-100 text-green-700">
                        <span class="w-1.5 h-1.5 rounded-full bg-green-500 animate-pulse"></span> LIVE
                    </span>
                </h3>
                <div class="flex items-center gap-1.5">
                    <button @click="toggle()" type="button"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-lg transition-colors"
                            :class="running ? 'bg-red-50 text-red-600 hover:bg-red-100' : 'bg-indigo-50 text-indigo-600 hover:bg-indigo-100'">
                        <i :class="running ? 'fas fa-pause' : 'fas fa-play'" class="text-[11px]"></i>
                        <span x-text="running ? 'Stop' : 'Cek Traffik'"></span>
                    </button>
                    <a :href="sessionIp ? ('http://' + sessionIp) : '{{ route('reseller.customers.remote-modem', $customer) }}'"
                       target="_blank" rel="noopener"
                       class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-lg bg-orange-50 text-orange-600 hover:bg-orange-100 transition-colors"
                       :title="sessionIp ? ('Buka http://' + sessionIp + ' di tab baru') : 'Ambil IP sesi PPPoE dari MikroTik lalu buka modem'">
                        <i class="fas fa-external-link-alt text-[11px]"></i>
                        <span x-text="sessionIp ? ('Remote Modem · ' + sessionIp) : 'Remote Modem'"></span>
                    </a>
                </div>
            </div>
            <div class="px-5 py-4">
                <div class="grid grid-cols-2 gap-3 mb-3 text-center text-sm">
                    <div class="bg-blue-50 rounded-lg py-2">
                        <p class="text-[10px] text-blue-500 font-semibold uppercase tracking-wide">Download (RX)</p>
                        <p class="font-mono font-bold text-blue-700 text-lg" x-text="fmtBps(lastRx)"></p>
                    </div>
                    <div class="bg-orange-50 rounded-lg py-2">
                        <p class="text-[10px] text-orange-500 font-semibold uppercase tracking-wide">Upload (TX)</p>
                        <p class="font-mono font-bold text-orange-600 text-lg" x-text="fmtBps(lastTx)"></p>
                    </div>
                </div>
                <div class="relative" style="height:200px">
                    <canvas x-ref="canvas"></canvas>
                </div>
                <p class="text-[11px] text-gray-400 mt-2 text-center" x-show="!running && lastRx === 0 && lastTx === 0" x-cloak>
                    Klik <strong>Cek Traffik</strong> untuk mulai monitoring real-time.
                </p>
                <p class="text-[11px] text-red-500 mt-2 text-center" x-show="errorMsg" x-cloak x-text="errorMsg"></p>
            </div>
        </div>
        @endif

        {{-- ONT GPON --}}
        @if($isGpon)
        <div class="bg-white rounded-xl shadow-sm border border-gray-100">
            <div class="flex items-center justify-between px-5 py-4 border-b border-gray-100">
                <div class="flex items-center gap-2">
                    <i class="fas fa-satellite-dish text-blue-500"></i>
                    <h3 class="font-semibold text-gray-800">Data ONT GPON</h3>
                    @if($hasOnt)
                    <span class="text-xs font-mono text-gray-400">{{ $customer->olt_port }}:{{ $customer->olt_ont_id }}</span>
                    @endif
                    <span id="rs-onu-cache-badge" class="hidden text-[10px] px-1.5 py-0.5 rounded font-mono"></span>
                </div>
                @if($hasOnt)
                <div class="flex items-center gap-1">
                    <button type="button" onclick="rsFetchOnuDetail(false)" id="rs-btn-onu-refresh"
                            class="p-1.5 text-gray-400 hover:text-blue-600 hover:bg-blue-50 rounded-lg transition-colors" title="Muat dari cache">
                        <i class="fas fa-rotate-right text-xs" id="rs-icon-onu-refresh"></i>
                    </button>
                    <button type="button" onclick="rsFetchOnuDetail(true)" id="rs-btn-onu-live"
                            class="p-1.5 text-gray-400 hover:text-green-600 hover:bg-green-50 rounded-lg transition-colors" title="Ambil data terbaru dari OLT">
                        <i class="fas fa-bolt text-xs" id="rs-icon-onu-live"></i>
                    </button>
                </div>
                @endif
            </div>

            <div class="px-5 py-4 space-y-2 text-sm border-b border-gray-100">
                <div class="flex justify-between"><span class="text-gray-500">OLT</span><span class="text-gray-800">{{ $customer->oltDevice?->name ?? '-' }}</span></div>
                @if($customer->olt_port)
                <div class="flex justify-between"><span class="text-gray-500">Port</span><span class="font-mono text-gray-800">{{ $customer->olt_port }}</span></div>
                @endif
                @if($customer->olt_ont_id)
                <div class="flex justify-between"><span class="text-gray-500">ONT ID</span><span class="font-mono text-gray-800">{{ $customer->olt_ont_id }}</span></div>
                @endif
                @if($customer->olt_sn)
                <div class="flex justify-between"><span class="text-gray-500">SN</span><span class="font-mono text-gray-800">{{ $customer->olt_sn }}</span></div>
                @endif
                @if(!$hasOnt)
                <p class="text-xs text-gray-400 mt-2 pt-2 border-t border-gray-100">Port dan ONT ID belum diisi. Edit data teknis untuk melengkapi.</p>
                @endif
            </div>

            @if($hasOnt)
            {{-- Body detail (di-replace saat klik Load Data ONT) --}}
            <div id="rs-onu-detail-body" class="px-5 py-4 text-center">
                <button type="button" onclick="rsFetchOnuDetail(false)"
                        class="inline-flex items-center gap-2 px-4 py-2 bg-blue-50 hover:bg-blue-100 text-blue-600 text-sm font-medium rounded-lg transition-colors">
                    <i class="fas fa-satellite-dish text-xs"></i> Load Data ONT
                </button>
            </div>

            {{-- Action buttons --}}
            <div class="border-t border-gray-100 px-5 py-3 flex items-center justify-center gap-2 flex-wrap">
                <button type="button" onclick="rsCheckOnuPower()" id="rs-btn-onu-power"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-purple-50 text-purple-700 text-xs font-medium rounded-lg hover:bg-purple-100 transition-colors">
                    <i class="fas fa-bolt-lightning text-[11px]" id="rs-icon-onu-power"></i>
                    Cek Power ONT
                </button>
                <button type="button" onclick="rsRebootOnt()" id="rs-btn-onu-reboot"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-red-50 text-red-700 text-xs font-medium rounded-lg hover:bg-red-100 transition-colors"
                        title="Reboot ONU — pelanggan offline 30-60 detik">
                    <i class="fas fa-power-off text-[11px]" id="rs-icon-onu-reboot"></i>
                    Reboot ONT
                </button>
            </div>
            <div id="rs-onu-power-result" class="hidden px-5 py-3 border-t border-gray-100"></div>
            @endif
        </div>
        @endif

        {{-- TR-069 --}}
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5">
            <h3 class="font-semibold text-gray-800 mb-3 flex items-center gap-2">
                <i class="fas fa-router text-indigo-500"></i> Data ONT TR-069
            </h3>
            @if($customer->genieacs_device_id)
            <div class="space-y-2 text-sm">
                <div class="flex justify-between">
                    <span class="text-gray-500">Device ID</span>
                    <span class="font-mono text-gray-700 text-xs break-all">{{ $customer->genieacs_device_id }}</span>
                </div>
                <p class="text-[11px] text-gray-400 pt-2 border-t border-gray-100">Perangkat TR-069 terhubung. Detail dapat dilihat di panel admin.</p>
            </div>
            @elseif($customer->pppoe_username)
            <div class="text-center py-3">
                <p class="text-sm text-gray-400 mb-3"><i class="fas fa-router text-2xl block mb-2 opacity-30"></i>Belum ada perangkat terhubung</p>
                <button id="btn-auto-link-tr069-rs" onclick="autoLinkTr069Rs()"
                        class="inline-flex items-center gap-2 px-3 py-1.5 bg-emerald-50 hover:bg-emerald-100 text-emerald-700 text-xs font-medium rounded-lg border border-emerald-200 transition-colors">
                    <i class="fas fa-wand-magic-sparkles text-xs"></i> Auto-link TR-069 via PPPoE
                </button>
            </div>
            @else
            <p class="text-sm text-gray-400 text-center py-2"><i class="fas fa-router text-xl block mb-2 opacity-30"></i>Belum ada perangkat terhubung</p>
            @endif
        </div>

        </div>{{-- end koneksi grid --}}
    </div>

    {{-- Tab: Inventaris --}}
    <div id="tab-inventaris" class="hidden space-y-5">
        <div class="bg-white rounded-xl shadow-sm border border-gray-100">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-gray-500 text-xs uppercase tracking-wide">
                    <tr>
                        <th class="px-4 py-3 text-left">Kode</th>
                        <th class="px-4 py-3 text-left">Nama Barang</th>
                        <th class="px-4 py-3 text-center">Qty</th>
                        <th class="px-4 py-3 text-left">SN</th>
                        <th class="px-4 py-3 text-left">Keterangan</th>
                        <th class="px-4 py-3 text-left">Tanggal</th>
                    </tr>
                </thead>
                <tbody id="inventaris-tbody">
                    <tr><td colspan="6" class="px-4 py-8 text-center text-gray-400">
                        <i class="fas fa-spinner fa-spin mr-2"></i> Memuat data...
                    </td></tr>
                </tbody>
            </table>
        </div>
    </div>

    {{-- Tab: Data Lapangan --}}
    @php
    $fieldPhotos = [
        ['key' => 'photo_house',    'label' => 'Foto Rumah',    'icon' => 'fa-house',       'color' => 'blue',   'path' => $customer->photo_house],
        ['key' => 'photo_modem',    'label' => 'Foto Modem',    'icon' => 'fa-wifi',        'color' => 'indigo', 'path' => $customer->photo_modem],
        ['key' => 'photo_odp',      'label' => 'Foto ODP',      'icon' => 'fa-code-branch', 'color' => 'green',  'path' => $customer->photo_odp],
        ['key' => 'photo_fo_power', 'label' => 'Foto Power FO', 'icon' => 'fa-bolt',        'color' => 'yellow', 'path' => $customer->photo_fo_power],
        ['key' => 'photo_speedtest','label' => 'Foto Speedtest','icon' => 'fa-gauge-high',  'color' => 'purple', 'path' => $customer->photo_speedtest],
    ];
    $colorMap = [
        'blue'   => ['bg'=>'bg-blue-100',  'text'=>'text-blue-600',  'border'=>'border-blue-200',  'hover'=>'hover:border-blue-400 hover:bg-blue-50'],
        'indigo' => ['bg'=>'bg-indigo-100','text'=>'text-indigo-600','border'=>'border-indigo-200','hover'=>'hover:border-indigo-400 hover:bg-indigo-50'],
        'green'  => ['bg'=>'bg-green-100', 'text'=>'text-green-600', 'border'=>'border-green-200', 'hover'=>'hover:border-green-400 hover:bg-green-50'],
        'yellow' => ['bg'=>'bg-yellow-100','text'=>'text-yellow-600','border'=>'border-yellow-200','hover'=>'hover:border-yellow-400 hover:bg-yellow-50'],
        'purple' => ['bg'=>'bg-purple-100','text'=>'text-purple-600','border'=>'border-purple-200','hover'=>'hover:border-purple-400 hover:bg-purple-50'],
    ];
    @endphp
    <div id="tab-lapangan" class="hidden space-y-5">

        {{-- Info approval banner --}}
        <div class="flex items-start gap-3 px-4 py-3 bg-amber-50 border border-amber-200 rounded-xl text-sm text-amber-800">
            <i class="fas fa-clock-rotate-left text-amber-500 mt-0.5 shrink-0"></i>
            <p>Foto yang diupload akan dikirim sebagai <strong>permintaan</strong> dan perlu disetujui admin sebelum diterapkan.</p>
        </div>

        <form method="POST" action="{{ route('reseller.customers.field-photos', $customer) }}" enctype="multipart/form-data" id="form-field-photos">
            @csrf
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
                @foreach($fieldPhotos as $fp)
                @php $c = $colorMap[$fp['color']]; @endphp
                <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
                    <div class="relative bg-gray-50 border-b border-gray-100" style="height:180px">
                        @if($fp['path'])
                        <img src="{{ asset('storage/'.$fp['path']) }}" alt="{{ $fp['label'] }}"
                             class="w-full h-full object-cover cursor-pointer"
                             onclick="openLapanganLightbox('{{ asset('storage/'.$fp['path']) }}', '{{ $fp['label'] }}')">
                        <button type="button" onclick="openLapanganLightbox('{{ asset('storage/'.$fp['path']) }}', '{{ $fp['label'] }}')"
                                class="absolute top-2 right-2 bg-black/50 text-white rounded-lg px-2 py-1 text-xs hover:bg-black/70 transition-colors">
                            <i class="fas fa-expand-alt"></i>
                        </button>
                        @else
                        <div class="w-full h-full flex flex-col items-center justify-center gap-2">
                            <div class="w-12 h-12 rounded-xl {{ $c['bg'] }} flex items-center justify-center">
                                <i class="fas {{ $fp['icon'] }} {{ $c['text'] }} text-lg"></i>
                            </div>
                            <p class="text-xs text-gray-400">Belum ada foto</p>
                        </div>
                        @endif
                    </div>
                    <div class="p-4">
                        <div class="flex items-center gap-2 mb-3">
                            <div class="w-7 h-7 rounded-lg {{ $c['bg'] }} flex items-center justify-center shrink-0">
                                <i class="fas {{ $fp['icon'] }} {{ $c['text'] }} text-xs"></i>
                            </div>
                            <p class="text-sm font-semibold text-gray-800">{{ $fp['label'] }}</p>
                        </div>
                        <label class="block w-full cursor-pointer">
                            <div class="flex items-center gap-2 px-3 py-2 border-2 border-dashed {{ $c['border'] }} {{ $c['hover'] }} rounded-lg transition-colors">
                                <i class="fas fa-upload {{ $c['text'] }} text-xs shrink-0"></i>
                                <span class="text-xs text-gray-500 truncate" id="label-{{ $fp['key'] }}">
                                    {{ $fp['path'] ? 'Ganti foto...' : 'Upload foto...' }}
                                </span>
                            </div>
                            <input type="file" name="{{ $fp['key'] }}" accept="image/*" class="hidden"
                                   onchange="previewLapanganPhoto(this, '{{ $fp['key'] }}')">
                        </label>
                    </div>
                </div>
                @endforeach
            </div>

            {{-- Catatan & submit --}}
            <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4 mt-4">
                <label class="block text-xs font-semibold text-gray-600 mb-1.5">Catatan <span class="font-normal text-gray-400">(opsional, untuk admin)</span></label>
                <textarea name="notes" rows="2" maxlength="500" placeholder="Misal: foto diambil saat instalasi tanggal ..."
                          class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-400 resize-none"></textarea>
            </div>

            <div class="flex justify-end mt-4">
                <button type="submit"
                        class="inline-flex items-center gap-2 px-5 py-2.5 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700 transition-colors">
                    <i class="fas fa-paper-plane"></i> Kirim ke Admin
                </button>
            </div>
        </form>
    </div>

</div>

{{-- Modal Ajukan Edit Data Teknis (request workflow) --}}
<div id="modal-teknis" class="hidden fixed inset-0 z-[9999] flex items-center justify-center p-4 bg-black/40"
     onclick="if(event.target===this)document.getElementById('modal-teknis').classList.add('hidden')">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-md overflow-hidden" onclick="event.stopPropagation()">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100">
            <div class="flex items-center gap-3">
                <span class="w-9 h-9 rounded-xl bg-purple-50 flex items-center justify-center">
                    <i class="fas fa-clipboard-check text-purple-600"></i>
                </span>
                <div>
                    <p class="text-sm font-semibold text-gray-800">Ajukan Edit Data Teknis</p>
                    <p class="text-[10px] text-gray-400">Perubahan diterapkan setelah disetujui admin</p>
                </div>
            </div>
            <button onclick="document.getElementById('modal-teknis').classList.add('hidden')"
                    class="w-7 h-7 flex items-center justify-center rounded-lg text-gray-400 hover:bg-gray-100 hover:text-gray-600">
                <i class="fas fa-times text-sm"></i>
            </button>
        </div>
        @php
            $rsEditInitConnType = $customer->connection_type
                ?: ($customer->pppoe_username ? 'pppoe' : ($customer->ip_address ? 'static' : 'pppoe'));
        @endphp
        <form method="POST" action="{{ route('reseller.customers.update-technical', $customer) }}" class="max-h-[80vh] flex flex-col"
              x-data="{ connType: '{{ $rsEditInitConnType }}' }">
            @csrf

            {{-- Banner info workflow --}}
            <div class="mx-6 mt-4 px-3 py-2.5 bg-amber-50 border border-amber-200 rounded-xl text-xs text-amber-800 flex items-start gap-2">
                <i class="fas fa-info-circle mt-0.5 text-amber-500"></i>
                <span>Permintaan akan ditinjau admin terlebih dahulu. Setelah disetujui, perubahan otomatis di-sync ke MikroTik & OLT.</span>
            </div>

            <div class="px-6 py-5 space-y-5 overflow-y-auto">

                {{-- ── KONEKSI & MIKROTIK ──────────────────────────────── --}}
                <div>
                    <p class="text-[11px] font-semibold text-purple-700 uppercase tracking-wide mb-2 flex items-center gap-1.5">
                        <i class="fas fa-network-wired"></i> Koneksi & MikroTik
                    </p>
                    <div class="space-y-3 border border-purple-100 bg-purple-50/30 rounded-xl p-3">
                        {{-- Toggle jenis koneksi --}}
                        <div>
                            <label class="block text-xs font-semibold text-gray-600 mb-1.5">Jenis Koneksi</label>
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

                        <div>
                            <label class="block text-xs font-semibold text-gray-600 mb-1.5">Perangkat MikroTik</label>
                            <select name="mikrotik_device_id" class="w-full px-3 py-2.5 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-purple-400 bg-white">
                                <option value="">— Tidak ada —</option>
                                @foreach($mikrotikDevices as $mt)
                                <option value="{{ $mt->id }}" @selected($customer->mikrotik_device_id == $mt->id)>{{ $mt->name }} @if($mt->host) ({{ $mt->host }}) @endif</option>
                                @endforeach
                            </select>
                            <p class="text-[10px] text-gray-400 mt-1">Pilih router tempat pelanggan terdaftar.</p>
                        </div>

                        {{-- PPPoE fields --}}
                        <div x-show="connType === 'pppoe'" x-cloak class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="block text-xs font-semibold text-gray-600 mb-1.5">PPPoE Username</label>
                                <input type="text" name="pppoe_username" value="{{ $customer->pppoe_username }}" placeholder="user.pppoe"
                                       class="w-full px-3 py-2.5 border border-gray-200 rounded-xl text-sm font-mono focus:outline-none focus:ring-2 focus:ring-purple-400">
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-gray-600 mb-1.5">PPPoE Password</label>
                                <input type="text" name="pppoe_password" value="{{ $customer->pppoe_password }}" placeholder="******"
                                       class="w-full px-3 py-2.5 border border-gray-200 rounded-xl text-sm font-mono focus:outline-none focus:ring-2 focus:ring-purple-400">
                            </div>
                        </div>

                        {{-- Static IP fields --}}
                        <div x-show="connType === 'static'" x-cloak class="space-y-3">
                            <div class="grid grid-cols-2 gap-3">
                                <div>
                                    <label class="block text-xs font-semibold text-gray-600 mb-1.5">IP Address <span class="text-red-500">*</span></label>
                                    <input type="text" name="ip_address" value="{{ $customer->ip_address }}" placeholder="192.168.1.10"
                                           class="w-full px-3 py-2.5 border border-gray-200 rounded-xl text-sm font-mono focus:outline-none focus:ring-2 focus:ring-purple-400">
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-gray-600 mb-1.5">Netmask <span class="text-red-500">*</span></label>
                                    <input type="text" name="netmask" value="{{ $customer->netmask }}" placeholder="255.255.255.0"
                                           class="w-full px-3 py-2.5 border border-gray-200 rounded-xl text-sm font-mono focus:outline-none focus:ring-2 focus:ring-purple-400">
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-gray-600 mb-1.5">Gateway <span class="text-red-500">*</span></label>
                                    <input type="text" name="gateway" value="{{ $customer->gateway }}" placeholder="192.168.1.1"
                                           class="w-full px-3 py-2.5 border border-gray-200 rounded-xl text-sm font-mono focus:outline-none focus:ring-2 focus:ring-purple-400">
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-gray-600 mb-1.5">DNS <span class="text-red-500">*</span></label>
                                    <input type="text" name="dns" value="{{ $customer->dns }}" placeholder="8.8.8.8, 1.1.1.1"
                                           class="w-full px-3 py-2.5 border border-gray-200 rounded-xl text-sm font-mono focus:outline-none focus:ring-2 focus:ring-purple-400">
                                </div>
                            </div>
                        </div>

                        <p class="text-[11px] text-purple-700 bg-purple-100/60 rounded-lg px-3 py-2 flex items-start gap-1.5">
                            <i class="fas fa-info-circle mt-0.5"></i>
                            <span x-show="connType === 'pppoe'">PPPoE username/password & perangkat MikroTik otomatis di-sync ke router.</span>
                            <span x-show="connType === 'static'">IP & paket otomatis di-sync sebagai Simple Queue di MikroTik.</span>
                        </p>
                    </div>
                </div>

                {{-- ── INFRASTRUKTUR LAPANGAN (OLT/ODP) ──────────────── --}}
                <div>
                    <p class="text-[11px] font-semibold text-indigo-700 uppercase tracking-wide mb-2 flex items-center gap-1.5">
                        <i class="fas fa-code-branch"></i> Infrastruktur Lapangan
                    </p>
                    <div class="space-y-3 border border-indigo-100 bg-indigo-50/30 rounded-xl p-3">
                        <div>
                            <label class="block text-xs font-semibold text-gray-600 mb-1.5">Perangkat OLT</label>
                            <select name="olt_device_id" class="w-full px-3 py-2.5 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-indigo-400 bg-white">
                                <option value="">— Tidak ada —</option>
                                @foreach($oltDevices as $olt)
                                <option value="{{ $olt->id }}" @selected($customer->olt_device_id == $olt->id)>{{ $olt->name }} @if($olt->host) ({{ $olt->host }}) @endif</option>
                                @endforeach
                            </select>
                            <p class="text-[10px] text-gray-400 mt-1">OLT tempat ONU pelanggan terdaftar.</p>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-600 mb-1.5">ODP</label>
                            <select name="odp_id" class="w-full px-3 py-2.5 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-indigo-400 bg-white">
                                <option value="">— Tidak ada —</option>
                                @foreach($odps as $odp)
                                <option value="{{ $odp->id }}" @selected($customer->odp_id == $odp->id)>{{ $odp->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="block text-xs font-semibold text-gray-600 mb-1.5">OLT Port</label>
                                <input type="text" name="olt_port" value="{{ $customer->olt_port }}" placeholder="0/1/1"
                                       class="w-full px-3 py-2.5 border border-gray-200 rounded-xl text-sm font-mono focus:outline-none focus:ring-2 focus:ring-indigo-400">
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-gray-600 mb-1.5">ONT ID</label>
                                <input type="text" name="olt_ont_id" value="{{ $customer->olt_ont_id }}" placeholder="1"
                                       class="w-full px-3 py-2.5 border border-gray-200 rounded-xl text-sm font-mono focus:outline-none focus:ring-2 focus:ring-indigo-400">
                            </div>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-600 mb-1.5">ONT Serial Number</label>
                            <input type="text" name="olt_sn" value="{{ $customer->olt_sn }}" placeholder="ZTEG1A2B3C4D"
                                   class="w-full px-3 py-2.5 border border-gray-200 rounded-xl text-sm font-mono focus:outline-none focus:ring-2 focus:ring-indigo-400">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-600 mb-1.5">Modem SN</label>
                            <input type="text" name="modem_sn" value="{{ $customer->modem_sn }}" placeholder="Opsional"
                                   class="w-full px-3 py-2.5 border border-gray-200 rounded-xl text-sm font-mono focus:outline-none focus:ring-2 focus:ring-indigo-400">
                        </div>
                    </div>
                </div>

                {{-- ── CATATAN UNTUK ADMIN ──────────────────────────────── --}}
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1.5">
                        Catatan untuk Admin <span class="text-gray-400 font-normal">(opsional)</span>
                    </label>
                    <textarea name="admin_notes" rows="2" maxlength="500"
                              placeholder="Mis: ganti modem rusak, pindah port OLT, dll..."
                              class="w-full px-3 py-2.5 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-purple-400"></textarea>
                </div>
            </div>
            <div class="flex gap-3 px-6 pb-6">
                <button type="button" onclick="document.getElementById('modal-teknis').classList.add('hidden')"
                        class="flex-1 px-4 py-2.5 bg-gray-100 text-gray-700 text-sm font-medium rounded-xl hover:bg-gray-200 transition-colors">Batal</button>
                <button type="submit"
                        class="flex-[2] px-4 py-2.5 bg-purple-600 text-white text-sm font-semibold rounded-xl hover:bg-purple-700 transition-colors">
                    <i class="fas fa-paper-plane mr-1.5"></i> Ajukan Perubahan
                </button>
            </div>
        </form>
    </div>
</div>

{{-- Photo Modal --}}
<div id="modal-photo" class="hidden fixed inset-0 flex items-center justify-center p-4 z-[9999]" style="background:rgba(0,0,0,0.8)"
     onclick="if(event.target===this)closePhoto()">
    <div class="bg-white rounded-2xl shadow-2xl max-w-2xl w-full overflow-hidden" onclick="event.stopPropagation()">
        <div class="flex items-center justify-between px-5 py-3 border-b border-gray-100">
            <h3 id="photo-title" class="font-semibold text-gray-800"></h3>
            <button onclick="closePhoto()" class="text-gray-400 hover:text-gray-600 text-lg"><i class="fas fa-times"></i></button>
        </div>
        <div class="p-4 bg-gray-50">
            <img id="photo-img" src="" alt="" class="w-full rounded-xl object-contain max-h-[70vh]">
            <div id="photo-error" class="hidden p-6 text-center text-sm text-red-600 bg-red-50 border border-red-200 rounded-xl"></div>
        </div>
    </div>
</div>

{{-- Modal Upload Foto KTP/Rumah --}}
<div id="modal-upload-photo" class="hidden fixed inset-0 flex items-center justify-center p-4 z-[9999]" style="background:rgba(0,0,0,0.6)"
     onclick="if(event.target===this) closeUploadPhoto()">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-sm overflow-hidden">
        <div class="flex items-center justify-between px-5 py-3 border-b border-gray-100">
            <h3 id="upload-photo-title" class="font-semibold text-gray-800 text-sm"><i class="fas fa-upload mr-2 text-blue-500"></i>Upload Foto</h3>
            <button type="button" onclick="closeUploadPhoto()" class="text-gray-400 hover:text-gray-600 text-lg"><i class="fas fa-times"></i></button>
        </div>
        <form id="form-upload-photo" method="POST" enctype="multipart/form-data">
            @csrf
            <input type="file" name="photo" id="upload-photo-input" accept="image/*" required class="hidden">
            <div class="p-5 space-y-3">
                <div id="upload-photo-preview-wrap" class="hidden border border-gray-200 rounded-xl overflow-hidden bg-gray-50">
                    <img id="upload-photo-preview" src="" alt="Preview" class="w-full max-h-60 object-contain">
                </div>
                <label for="upload-photo-input"
                       class="block border-2 border-dashed border-gray-200 rounded-xl px-4 py-6 text-center cursor-pointer hover:border-blue-400 hover:bg-blue-50 transition-colors">
                    <i class="fas fa-cloud-upload-alt text-3xl text-gray-300 block mb-2"></i>
                    <p class="text-sm text-gray-600">Klik untuk pilih foto</p>
                    <p class="text-xs text-gray-400 mt-0.5">Format: JPG, PNG. Maks 10MB.</p>
                </label>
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

{{-- Lapangan Lightbox --}}
<div id="lapangan-lightbox" onclick="closeLapanganLightbox()"
     class="hidden fixed inset-0 flex items-center justify-center p-4 z-[9999]" style="background:rgba(0,0,0,0.85)">
    <div onclick="event.stopPropagation()" class="bg-gray-900 rounded-2xl overflow-hidden max-w-2xl w-full shadow-2xl">
        <div class="flex items-center justify-between px-4 py-3 border-b border-gray-700">
            <span id="lapangan-lightbox-title" class="text-white text-sm font-semibold"></span>
            <button onclick="closeLapanganLightbox()" class="text-gray-400 hover:text-white text-xl leading-none">&times;</button>
        </div>
        <div class="p-3 bg-gray-950 flex justify-center">
            <img id="lapangan-lightbox-img" src="" alt="" class="max-w-full max-h-[70vh] object-contain rounded-lg">
        </div>
    </div>
</div>

{{-- Modal Password Portal Pelanggan --}}
<div id="rs-modal-portal-password" class="hidden fixed inset-0 flex items-center justify-center p-4" style="z-index:9999;background:rgba(0,0,0,0.6)"
     x-data="{ showPwd: false, showNewPwd: false }">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-sm">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100">
            <h3 class="font-bold text-gray-800 flex items-center gap-2">
                <i class="fas fa-key text-green-500"></i> Password Portal Pelanggan
            </h3>
            <button onclick="document.getElementById('rs-modal-portal-password').classList.add('hidden')"
                    class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
        </div>
        @if($customer->portal_password_plain)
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
            <p class="text-[11px] text-gray-400">
                <i class="fas fa-info-circle"></i> Password disimpan terenkripsi.
            </p>
        </div>
        @elseif($customer->portal_password)
        <div class="mx-6 mt-4 mb-0 rounded-lg bg-amber-50 border border-amber-200 px-3 py-2 text-xs text-amber-700 flex items-start gap-2">
            <i class="fas fa-triangle-exclamation mt-0.5"></i>
            <span>Password sudah diatur tapi versi plain tidak tersedia. Set ulang di bawah untuk bisa menampilkan password.</span>
        </div>
        @endif
        <form method="POST" action="{{ route('reseller.customers.set-portal-password', $customer) }}" class="px-6 py-5 space-y-4">
            @csrf
            <p class="text-sm text-gray-500">
                {{ $customer->portal_password ? 'Ubah' : 'Atur' }} password login portal pelanggan
                <span class="font-semibold text-gray-700">{{ $customer->name }}</span>.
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
                <button type="button" onclick="document.getElementById('rs-modal-portal-password').classList.add('hidden')"
                        class="flex-1 px-4 py-2 text-sm border border-gray-200 rounded-xl text-gray-600 hover:bg-gray-50">Batal</button>
                <button type="submit"
                        class="flex-1 px-4 py-2 text-sm bg-green-600 text-white rounded-xl hover:bg-green-700 font-semibold">
                    <i class="fas fa-save mr-1"></i> Simpan
                </button>
            </div>
        </form>
    </div>
</div>

@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4/dist/chart.umd.min.js"></script>
<script>
const PPPOE_SESSION_URL = '{{ route('reseller.customers.pppoe-session', $customer) }}';
@if($customer->pppoe_username || $isStatic)
const RS_PING_URL = '{{ route('reseller.customers.ping', $customer) }}';
@endif
@if($customer->pppoe_username)
// === Block khusus PPPoE: traffic widget realtime ===

// Alpine component: grafik traffic real-time pakai Chart.js.
function rsTrafficWidget(url) {
    return {
        url, chart: null, timer: null,
        running: false, lastRx: 0, lastTx: 0, sessionIp: '', errorMsg: '',
        labels: [], rxSeries: [], txSeries: [],
        MAX_POINTS: 30,
        init() {
            // Chart dibangun lazy saat user klik "Cek Traffik" (canvas mungkin masih
            // di dalam tab tersembunyi saat init, sehingga dimensi 0×0).
            // Hanya auto-fetch IP sesi untuk update href tombol Remote Modem.
            this.poll();
        },
        buildChart() {
            if (typeof Chart === 'undefined') {
                this.errorMsg = 'Chart.js belum termuat.';
                return;
            }
            const canvas = this.$refs.canvas;
            if (!canvas) { this.errorMsg = 'Canvas grafik tidak ditemukan.'; return; }
            // Hancurkan chart lama di canvas ini bila ada (cegah error "fullSize"
            // dari Chart.js saat init ganda di canvas yang sama).
            try {
                const prev = (typeof Chart.getChart === 'function') ? Chart.getChart(canvas) : null;
                if (prev) prev.destroy();
            } catch (_) {}
            const ctx = canvas.getContext('2d');
            this.chart = new Chart(ctx, {
                type: 'line',
                data: {
                    labels: [],
                    datasets: [
                        { label: 'Download', data: [], borderColor: '#2563eb', backgroundColor: 'rgba(37,99,235,0.12)', borderWidth: 2, tension: 0.35, fill: true, pointRadius: 0 },
                        { label: 'Upload',   data: [], borderColor: '#ea580c', backgroundColor: 'rgba(234,88,12,0.12)',  borderWidth: 2, tension: 0.35, fill: true, pointRadius: 0 },
                    ]
                },
                options: {
                    responsive: true, maintainAspectRatio: false, animation: false,
                    interaction: { mode: 'index', intersect: false },
                    plugins: {
                        legend: { display: true, labels: { boxWidth: 10, font: { size: 11 } } },
                        tooltip: { callbacks: { label: (c) => c.dataset.label + ': ' + this.fmtBps(c.parsed.y) } }
                    },
                    scales: {
                        x: { display: false },
                        y: { beginAtZero: true, ticks: { callback: (v) => this.fmtBps(v), font: { size: 10 } } }
                    }
                }
            });
        },
        toggle() { this.running ? this.stop() : this.start(); },
        start() {
            this.running = true;
            this.errorMsg = '';
            if (!this.chart) this.buildChart(); // lazy build saat canvas pasti sudah visible
            this.poll();
            this.timer = setInterval(() => this.poll(), 15000);
        },
        stop() {
            this.running = false;
            if (this.timer) { clearInterval(this.timer); this.timer = null; }
        },
        async poll() {
            // Tab tidak terlihat → jangan bebani MikroTik dengan login sia-sia.
            if (document.visibilityState !== 'visible') return;
            try {
                const r = await fetch(this.url, {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                });
                if (!r.ok) {
                    if (this.running) this.errorMsg = 'Server error ' + r.status + ' (' + r.statusText + ')';
                    return;
                }
                const txt = await r.text();
                let d;
                try { d = JSON.parse(txt); } catch (parseErr) {
                    if (this.running) this.errorMsg = 'Respons server tidak valid (bukan JSON).';
                    console.warn('Traffic poll: non-JSON response', txt.slice(0, 200));
                    return;
                }
                if (!d.online) {
                    if (this.running) this.errorMsg = 'Sesi PPPoE belum aktif atau interface tidak ditemukan.';
                    return;
                }
                this.errorMsg = '';
                this.lastRx = d.rx_bps || 0;
                this.lastTx = d.tx_bps || 0;
                if (d.session_ip) this.sessionIp = d.session_ip;
                if (!this.running) return; // dipanggil dari init() — tidak update grafik
                const now = new Date();
                const label = now.toTimeString().slice(0, 8);
                this.labels.push(label); this.rxSeries.push(this.lastRx); this.txSeries.push(this.lastTx);
                if (this.labels.length > this.MAX_POINTS) {
                    this.labels.shift(); this.rxSeries.shift(); this.txSeries.shift();
                }
                if (this.chart) {
                    // Bungkus update chart terpisah — kalau Chart.js gagal render
                    // (mis. canvas detached), jangan munculkan "Gagal hubungi server".
                    try {
                        this.chart.data.labels = this.labels;
                        this.chart.data.datasets[0].data = this.rxSeries;
                        this.chart.data.datasets[1].data = this.txSeries;
                        this.chart.update('none');
                    } catch (chartErr) {
                        console.warn('Chart update gagal (diabaikan):', chartErr);
                        // Coba rebuild sekali kalau chart corrupt
                        try { this.chart.destroy(); } catch (_) {}
                        this.chart = null;
                    }
                }
            } catch (e) {
                if (this.running) this.errorMsg = 'Gagal hubungi server: ' + (e.message || e);
                console.error('Traffic poll error:', e);
            }
        },
        fmtBps(bps) {
            if (!bps || bps <= 0) return '0 bps';
            const units = ['bps','Kbps','Mbps','Gbps'];
            const i = Math.min(Math.floor(Math.log(bps) / Math.log(1000)), units.length - 1);
            return (bps / Math.pow(1000, i)).toFixed(i === 0 ? 0 : 2) + ' ' + units[i];
        },
    };
}
@endif
{{-- === Ping function: works for both PPPoE & Static IP === --}}
@if($customer->pppoe_username || $isStatic)
async function rsPingCustomer() {
    const btn  = document.getElementById('rs-btn-ping');
    const icon = document.getElementById('rs-icon-ping');
    const out  = document.getElementById('rs-ping-result');
    if (!btn || !out) return;

    btn.disabled = true;
    icon.className = 'fas fa-spinner animate-spin text-[11px]';
    out.innerHTML = '<p class="text-xs text-gray-400 flex items-center justify-center gap-2 py-3"><i class="fas fa-spinner fa-spin"></i> Mengirim ping via MikroTik...</p>';

    try {
        const res  = await fetch(RS_PING_URL, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' });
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
                        <tr><th class="px-2 py-1.5 text-left font-semibold uppercase">#</th>
                            <th class="px-2 py-1.5 text-left font-semibold uppercase">Time</th>
                            <th class="px-2 py-1.5 text-left font-semibold uppercase">TTL</th>
                            <th class="px-2 py-1.5 text-left font-semibold uppercase">Status</th></tr>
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
const INV_URL           = '{{ route('inventory.customer-items', $customer) }}';

async function autoLinkTr069Rs(silent = false) {
    const btn = document.getElementById('btn-auto-link-tr069-rs');
    if (!btn) return;
    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin text-xs"></i> Mencari perangkat TR-069...';
    try {
        const res  = await fetch('{{ route('reseller.customers.auto-link-tr069', $customer) }}', {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content, 'Accept': 'application/json' },
        });
        const json = await res.json();
        if (json.ok) {
            btn.closest('.text-center').innerHTML = '<p class="text-xs text-emerald-600"><i class="fas fa-check-circle mr-1"></i>' + json.message + '</p>';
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
if (document.getElementById('btn-auto-link-tr069-rs')) {
    autoLinkTr069Rs(true);
}

// ── Tab switching ────────────────────────────────────────────────────────────
function switchTab(name) {
    ['informasi','teknis','inventaris','lapangan'].forEach(t => {
        document.getElementById('tab-' + t)?.classList.toggle('hidden', t !== name);
        const btn = document.getElementById('tab-btn-' + t);
        if (!btn) return;
        if (t === name) {
            btn.classList.add('border-blue-600','text-blue-600');
            btn.classList.remove('border-transparent','text-gray-500');
        } else {
            btn.classList.remove('border-blue-600','text-blue-600');
            btn.classList.add('border-transparent','text-gray-500');
        }
    });
    if (name === 'inventaris') loadInventaris();
}

// ── PPPoE Cek Koneksi ────────────────────────────────────────────────────────
function formatBytes(bytes) {
    if (!bytes) return '0 B';
    const k = 1024, sizes = ['B','KB','MB','GB'];
    const i = Math.floor(Math.log(bytes) / Math.log(k));
    return parseFloat((bytes / Math.pow(k, i)).toFixed(2)) + ' ' + sizes[i];
}

async function checkPppoe() {
    const btn   = document.getElementById('btn-cek-pppoe');
    const icon  = document.getElementById('pppoe-icon');
    const label = document.getElementById('pppoe-btn-label');
    if (!btn) return;
    btn.disabled = true;
    icon.className = 'fas fa-spinner fa-spin text-xs';
    label.textContent = 'Mengecek...';
    try {
        const res  = await fetch(PPPOE_SESSION_URL, { headers: {'X-Requested-With':'XMLHttpRequest'} });
        const data = await res.json();
        const badge = document.getElementById('pppoe-status-badge');
        const dot   = document.getElementById('pppoe-dot');
        const lbl   = document.getElementById('pppoe-status-label');
        const live  = document.getElementById('pppoe-live');
        badge?.classList.remove('hidden');
        if (data.online) {
            badge.className = 'inline-flex items-center gap-1.5 px-2 py-0.5 rounded-full text-xs font-semibold bg-green-100 text-green-700';
            dot.className   = 'w-2 h-2 rounded-full bg-green-500';
            lbl.textContent = 'Online';
            if (live) {
                live.classList.remove('hidden');
                document.getElementById('pppoe-address').textContent   = data.address  || '-';
                document.getElementById('pppoe-uptime').textContent    = data.uptime   || '-';
                document.getElementById('pppoe-bytes-out').textContent = formatBytes(data.bytes_out);
                document.getElementById('pppoe-bytes-in').textContent  = formatBytes(data.bytes_in);
            }
        } else {
            badge.className = 'inline-flex items-center gap-1.5 px-2 py-0.5 rounded-full text-xs font-semibold bg-red-100 text-red-700';
            dot.className   = 'w-2 h-2 rounded-full bg-red-500';
            lbl.textContent = 'Offline';
            live?.classList.add('hidden');
        }
        icon.className = 'fas fa-circle-dot text-xs';
        label.textContent = 'Cek Koneksi';
    } catch {
        icon.className = 'fas fa-circle-dot text-xs';
        label.textContent = 'Cek Koneksi';
    }
    btn.disabled = false;
}

// ── Inventaris ───────────────────────────────────────────────────────────────
let inventarisLoaded = false;
async function loadInventaris() {
    if (inventarisLoaded) return;
    inventarisLoaded = true;
    const tbody = document.getElementById('inventaris-tbody');
    try {
        const res  = await fetch(INV_URL, { headers: {'X-Requested-With':'XMLHttpRequest'} });
        const data = await res.json();
        if (!data.items?.length) {
            tbody.innerHTML = '<tr><td colspan="6" class="px-4 py-8 text-center text-gray-400 text-sm">Belum ada barang terpasang</td></tr>';
            return;
        }
        tbody.innerHTML = data.items.map(item => `
            <tr class="hover:bg-gray-50">
                <td class="px-4 py-2.5 text-xs font-mono text-gray-600">${item.item?.code ?? '-'}</td>
                <td class="px-4 py-2.5 text-sm text-gray-800">${item.item?.name ?? '-'}</td>
                <td class="px-4 py-2.5 text-center text-sm">${item.quantity}</td>
                <td class="px-4 py-2.5 text-xs font-mono text-gray-600">${item.serial_number ?? '-'}</td>
                <td class="px-4 py-2.5 text-xs text-gray-500">${item.notes ?? '-'}</td>
                <td class="px-4 py-2.5 text-xs text-gray-400">${item.assigned_at ?? '-'}</td>
            </tr>`).join('');
    } catch {
        tbody.innerHTML = '<tr><td colspan="6" class="px-4 py-8 text-center text-gray-400 text-sm">Gagal memuat data inventaris.</td></tr>';
    }
}

// ── Photo / Lightbox ─────────────────────────────────────────────────────────
function openPhoto(url, title, iconClass, iconColorClass) {
    const modal = document.getElementById('modal-photo');
    const img   = document.getElementById('photo-img');
    const err   = document.getElementById('photo-error');
    if (!modal || !img) return;

    // Pindah modal ke <body> sekali agar lepas dari stacking context konten/sidebar.
    if (modal.parentElement !== document.body) document.body.appendChild(modal);

    const titleEl = document.getElementById('photo-title');
    titleEl.innerHTML = `<i class="fas ${iconClass || 'fa-image'} mr-2 ${iconColorClass || 'text-blue-500'}"></i>${title}`;

    if (err) { err.classList.add('hidden'); err.textContent = ''; }
    img.classList.remove('hidden');
    img.alt = title;
    img.onload  = () => { if (err) err.classList.add('hidden'); };
    img.onerror = () => {
        img.classList.add('hidden');
        if (err) {
            err.classList.remove('hidden');
            err.innerHTML = '<i class="fas fa-triangle-exclamation mr-1"></i> '
                          + 'Foto gagal dimuat. File mungkin tidak ada di server / sesi berakhir. <br>'
                          + '<a href="' + url + '" target="_blank" class="text-blue-600 underline text-xs">'
                          + 'Coba buka di tab baru</a>';
        }
    };
    img.src = url;

    modal.classList.remove('hidden');
    document.body.style.overflow = 'hidden';
}
// ── Upload Foto KTP/Rumah inline ─────────────────────────────────────────────
const PHOTO_UPLOAD_ROUTES = {
    ktp:   { url: '{{ route('reseller.customers.upload-ktp',   $customer) }}', field: 'ktp_photo',   title: 'Upload Foto KTP',   icon: 'fa-id-card', color: 'text-blue-500'   },
    house: { url: '{{ route('reseller.customers.upload-house', $customer) }}', field: 'photo_house', title: 'Upload Foto Rumah', icon: 'fa-house',   color: 'text-orange-500' },
};
function openUploadPhoto(kind) {
    const cfg = PHOTO_UPLOAD_ROUTES[kind]; if (!cfg) return;
    const form  = document.getElementById('form-upload-photo');
    const input = document.getElementById('upload-photo-input');
    form.action = cfg.url; input.name = cfg.field; input.value = '';
    document.getElementById('upload-photo-title').innerHTML =
        `<i class="fas ${cfg.icon} mr-2 ${cfg.color}"></i>${cfg.title}`;
    document.getElementById('upload-photo-preview-wrap').classList.add('hidden');
    document.getElementById('upload-photo-error').classList.add('hidden');
    document.getElementById('upload-photo-submit').disabled = true;
    document.getElementById('modal-upload-photo').classList.remove('hidden');
}
function closeUploadPhoto() { document.getElementById('modal-upload-photo').classList.add('hidden'); }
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
        this.value = ''; submit.disabled = true; previewW.classList.add('hidden'); return;
    }
    if (!f.type.startsWith('image/')) {
        errEl.textContent = 'File harus berupa gambar (JPG/PNG).'; errEl.classList.remove('hidden');
        this.value = ''; submit.disabled = true; previewW.classList.add('hidden'); return;
    }
    const reader = new FileReader();
    reader.onload = e => { preview.src = e.target.result; previewW.classList.remove('hidden'); };
    reader.readAsDataURL(f);
    submit.disabled = false;
});

function closePhoto() {
    document.getElementById('modal-photo').classList.add('hidden');
    document.getElementById('photo-img').src = '';
    document.body.style.overflow = '';
}
function openLapanganLightbox(url, title) {
    document.getElementById('lapangan-lightbox-title').textContent = title;
    document.getElementById('lapangan-lightbox-img').src = url;
    document.getElementById('lapangan-lightbox').classList.remove('hidden');
}
function closeLapanganLightbox() {
    document.getElementById('lapangan-lightbox').classList.add('hidden');
    document.getElementById('lapangan-lightbox-img').src = '';
}
function previewLapanganPhoto(input, key) {
    const label = document.getElementById('label-' + key);
    if (input.files[0]) {
        label.textContent = input.files[0].name;
    }
}

document.addEventListener('keydown', e => {
    if (e.key === 'Escape') { closePhoto(); closeLapanganLightbox(); }
});

@if($isGpon && $hasOnt)
// ── Cek Power ONT (Reseller) — UI minimalis borderless ───────────────────
const RS_ONU_POWER_URL  = '{{ route('reseller.customers.onu-power', $customer) }}';
const RS_ONU_REBOOT_URL = '{{ route('reseller.customers.onu-reboot', $customer) }}';
const RS_ONU_DETAIL_URL = '{{ route('reseller.customers.onu-detail', $customer) }}';

function rsSignalColor(v) {
    if (v == null) return '#9ca3af';
    if (v >= -25) return '#16a34a';
    if (v >= -28) return '#d97706';
    return '#dc2626';
}

async function rsFetchOnuDetail(forceRefresh = false) {
    const body  = document.getElementById('rs-onu-detail-body');
    const iconR = document.getElementById('rs-icon-onu-refresh');
    const btnR  = document.getElementById('rs-btn-onu-refresh');
    const iconL = document.getElementById('rs-icon-onu-live');
    const btnL  = document.getElementById('rs-btn-onu-live');
    const badge = document.getElementById('rs-onu-cache-badge');
    if (!body) return;

    if (forceRefresh) {
        if (iconL) iconL.className = 'fas fa-spinner animate-spin text-xs';
        if (btnL)  btnL.disabled   = true;
    } else {
        if (iconR) iconR.className = 'fas fa-spinner animate-spin text-xs';
        if (btnR)  btnR.disabled   = true;
    }
    body.innerHTML = '<p class="text-center text-gray-400 py-2"><i class="fas fa-spinner animate-spin mr-1"></i> Memuat…</p>';

    const url = RS_ONU_DETAIL_URL + (forceRefresh ? '?refresh=1' : '');
    try {
        const res  = await fetch(url, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' });
        const data = await res.json();

        if (!res.ok || data.error) {
            body.innerHTML = `<p class="text-center text-red-400 py-2"><i class="fas fa-exclamation-circle mr-1"></i>${data.error || 'Gagal mengambil data ONU'}</p>`;
            return;
        }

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
            { label: 'Status ONU',     value: data.status
                ? `<span style="font-weight:700;color:${data.status==='online'?'#16a34a':'#dc2626'}">${data.status==='online'?'Online':'Offline'}</span>`
                : null },
            { label: 'Phase',          value: data.phase       ? `<span style="font-family:monospace;color:#6b7280">${data.phase}</span>` : null },
            { label: 'Admin State',    value: txt(data.admin_state) },
            { label: 'RX Power (ONU)', value: data.rx_power  != null ? `<span style="font-weight:700;font-family:monospace;color:${rsSignalColor(data.rx_power)}">${fmt(data.rx_power)}</span>` : null },
            { label: 'TX Power (ONU)', value: data.tx_power  != null ? `<span style="font-weight:700;font-family:monospace;color:${rsSignalColor(data.tx_power)}">${fmt(data.tx_power)}</span>` : null },
            { label: 'RX OLT',         value: data.olt_rx    != null ? `<span style="font-weight:700;font-family:monospace;color:${rsSignalColor(data.olt_rx)}">${fmt(data.olt_rx)}</span>` : null },
            { label: 'Atenuasi',       value: data.atten     != null ? `<span style="font-family:monospace;color:#374151">${data.atten} dB</span>` : null },
            { label: 'Temperatur',     value: data.temperature != null ? `<span style="font-family:monospace;color:#374151">${data.temperature} °C</span>` : null },
            { label: 'Voltase',        value: data.voltage     != null ? `<span style="font-family:monospace;color:#374151">${data.voltage} V</span>` : null },
            { label: 'Bias Current',   value: data.bias_current != null ? `<span style="font-family:monospace;color:#374151">${data.bias_current} mA</span>` : null },
            { label: 'Serial Number',  value: txt(data.sn) },
            { label: 'Model / Tipe',   value: txt(data.type) },
            { label: 'Auth Type',      value: txt(data.auth_type) },
            { label: 'Jarak',          value: data.distance ? txt(data.distance + ' m') : null },
            { label: 'Online Duration',value: txt(data.uptime) },
            { label: 'Deskripsi',      value: data.description || null },
        ].filter(r => r.value);

        if (!rows.length) {
            body.innerHTML = '<p class="text-center text-gray-400 py-2">Data tidak tersedia dari OLT</p>';
            return;
        }

        body.innerHTML = `<div class="divide-y divide-gray-50 text-left">` +
            rows.map(r => `
            <div class="flex items-center justify-between py-2 px-1">
                <span class="text-xs text-gray-500">${r.label}</span>
                <span class="text-xs text-right">${r.value}</span>
            </div>`).join('') +
        `</div>`;
    } catch(e) {
        body.innerHTML = '<p class="text-center text-red-400 py-2"><i class="fas fa-exclamation-circle mr-1"></i> Koneksi gagal</p>';
    } finally {
        if (iconR) iconR.className = 'fas fa-rotate-right text-xs';
        if (btnR)  btnR.disabled   = false;
        if (iconL) iconL.className = 'fas fa-bolt text-xs';
        if (btnL)  btnL.disabled   = false;
    }
}

function rsSignalLevel(dbm) {
    if (dbm === null || dbm === undefined) return { bg: 'bg-gray-100', text: 'text-gray-600', icon: 'fa-question-circle', label: 'Tidak Diketahui' };
    if (dbm >= -23) return { bg: 'bg-emerald-100', text: 'text-emerald-700', icon: 'fa-circle-check', label: 'Excellent' };
    if (dbm >= -25) return { bg: 'bg-green-100',   text: 'text-green-700',   icon: 'fa-thumbs-up',    label: 'Good' };
    if (dbm >= -27) return { bg: 'bg-yellow-100',  text: 'text-yellow-700',  icon: 'fa-triangle-exclamation', label: 'Fair' };
    if (dbm >= -29) return { bg: 'bg-orange-100',  text: 'text-orange-700',  icon: 'fa-triangle-exclamation', label: 'Weak' };
    return { bg: 'bg-red-100', text: 'text-red-700', icon: 'fa-circle-xmark', label: 'Critical' };
}

function rsEscapeHtml(s) { const div = document.createElement('div'); div.textContent = s; return div.innerHTML; }

async function rsCheckOnuPower() {
    const btn  = document.getElementById('rs-btn-onu-power');
    const icon = document.getElementById('rs-icon-onu-power');
    const out  = document.getElementById('rs-onu-power-result');
    if (!btn || !out) return;
    btn.disabled = true;
    icon.className = 'fas fa-spinner animate-spin text-[11px]';
    out.classList.remove('hidden');
    out.innerHTML = '<p class="text-xs text-gray-400 flex items-center gap-2 py-2"><i class="fas fa-spinner fa-spin"></i> Mengirim perintah ke OLT...</p>';

    try {
        const res  = await fetch(RS_ONU_POWER_URL, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' });
        const data = await res.json();
        if (!data.success) {
            out.innerHTML = `<div class="bg-red-50 rounded-lg px-3 py-2 text-xs">
                <p class="font-semibold text-red-700"><i class="fas fa-exclamation-circle"></i> Gagal</p>
                <p class="text-red-600 mt-1">${data.message || 'Tidak dapat mengambil data power.'}</p>
                ${data.raw ? `<pre class="mt-2 p-2 bg-white rounded text-[10px] font-mono text-gray-600 max-h-32 overflow-auto">${rsEscapeHtml(data.raw)}</pre>` : ''}
            </div>`;
            return;
        }
        const up = data.up || {}, down = data.down || {};
        const onuRx = down.onu_rx, onuTx = up.onu_tx, oltRx = up.olt_rx, oltTx = down.olt_tx;
        const attDown = down.attenuation, attUp = up.attenuation;
        const status = rsSignalLevel(onuRx);
        const fmt    = v => (v === null || v === undefined) ? '—' : `${v.toFixed(2)} <span class="text-[8px] font-normal opacity-70">dBm</span>`;
        const fmtAtt = v => (v === null || v === undefined) ? '—' : `${v.toFixed(2)} <span class="text-[8px] font-normal opacity-70">dB</span>`;

        out.innerHTML = `
            <div class="space-y-2">
                <div class="flex items-center justify-between ${status.bg} rounded-lg px-2.5 py-1.5">
                    <div class="flex items-center gap-1.5">
                        <i class="fas ${status.icon} ${status.text} text-xs"></i>
                        <div class="text-left leading-tight">
                            <p class="text-[8px] font-medium ${status.text} uppercase tracking-wide opacity-80">Status Sinyal</p>
                            <p class="text-[11px] font-bold ${status.text}">${status.label}</p>
                        </div>
                    </div>
                    <div class="text-right leading-tight">
                        <p class="text-[8px] ${status.text} font-medium uppercase tracking-wide opacity-80">ONU Rx</p>
                        <p class="text-xs font-bold ${status.text} font-mono">${fmt(onuRx)}</p>
                    </div>
                </div>
                <div>
                    <div class="flex items-center gap-1 px-1 mb-0.5">
                        <i class="fas fa-arrow-down text-blue-500 text-[8px]"></i>
                        <span class="text-[9px] font-semibold text-blue-700 uppercase tracking-wide">Downstream</span>
                        <span class="text-[8px] text-gray-400 ml-auto">OLT → ONU</span>
                    </div>
                    <div class="grid grid-cols-3 gap-1 text-left">
                        <div class="bg-blue-50/60 rounded-md px-2 py-1">
                            <p class="text-[8px] text-blue-500 font-medium uppercase opacity-80">OLT Tx</p>
                            <p class="text-[11px] font-bold text-blue-700 font-mono leading-tight">${fmt(oltTx)}</p>
                        </div>
                        <div class="bg-blue-100/70 rounded-md px-2 py-1">
                            <p class="text-[8px] text-blue-600 font-medium uppercase opacity-80">ONU Rx</p>
                            <p class="text-[11px] font-bold ${status.text} font-mono leading-tight">${fmt(onuRx)}</p>
                        </div>
                        <div class="bg-blue-50/60 rounded-md px-2 py-1">
                            <p class="text-[8px] text-blue-500 font-medium uppercase opacity-80">Atten.</p>
                            <p class="text-[11px] font-bold text-blue-700 font-mono leading-tight">${fmtAtt(attDown)}</p>
                        </div>
                    </div>
                </div>
                <div>
                    <div class="flex items-center gap-1 px-1 mb-0.5">
                        <i class="fas fa-arrow-up text-orange-500 text-[8px]"></i>
                        <span class="text-[9px] font-semibold text-orange-700 uppercase tracking-wide">Upstream</span>
                        <span class="text-[8px] text-gray-400 ml-auto">ONU → OLT</span>
                    </div>
                    <div class="grid grid-cols-3 gap-1 text-left">
                        <div class="bg-orange-50/60 rounded-md px-2 py-1">
                            <p class="text-[8px] text-orange-500 font-medium uppercase opacity-80">ONU Tx</p>
                            <p class="text-[11px] font-bold text-orange-700 font-mono leading-tight">${fmt(onuTx)}</p>
                        </div>
                        <div class="bg-orange-100/70 rounded-md px-2 py-1">
                            <p class="text-[8px] text-orange-600 font-medium uppercase opacity-80">OLT Rx</p>
                            <p class="text-[11px] font-bold text-orange-700 font-mono leading-tight">${fmt(oltRx)}</p>
                        </div>
                        <div class="bg-orange-50/60 rounded-md px-2 py-1">
                            <p class="text-[8px] text-orange-500 font-medium uppercase opacity-80">Atten.</p>
                            <p class="text-[11px] font-bold text-orange-700 font-mono leading-tight">${fmtAtt(attUp)}</p>
                        </div>
                    </div>
                </div>
                <p class="text-[8px] text-gray-400 text-right flex items-center justify-end gap-1">
                    <i class="fas fa-clock text-[7px]"></i> ${new Date().toLocaleString('id-ID')}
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

async function rsRebootOnt() {
    if (!confirm('Reboot ONU pelanggan ini?\n\n• Koneksi pelanggan akan terputus 30–60 detik\n• Pastikan tidak sedang digunakan untuk hal penting\n\nLanjutkan?')) return;
    const btn  = document.getElementById('rs-btn-onu-reboot');
    const icon = document.getElementById('rs-icon-onu-reboot');
    const out  = document.getElementById('rs-onu-power-result');
    if (!btn || !out) return;
    btn.disabled = true;
    icon.className = 'fas fa-spinner animate-spin text-[11px]';
    out.classList.remove('hidden');
    out.innerHTML = '<p class="text-xs text-gray-400 flex items-center gap-2 py-2"><i class="fas fa-spinner fa-spin"></i> Mengirim perintah reboot ke OLT...</p>';

    try {
        const res = await fetch(RS_ONU_REBOOT_URL, {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json' },
            credentials: 'same-origin',
        });
        const data = await res.json();
        if (!data.success) {
            out.innerHTML = `<div class="bg-red-50 rounded-lg px-3 py-2 text-xs">
                <p class="font-semibold text-red-700"><i class="fas fa-exclamation-circle"></i> Gagal Reboot</p>
                <p class="text-red-600 mt-1">${data.message || 'Tidak dapat menjalankan reboot.'}</p>
            </div>`;
            return;
        }
        out.innerHTML = `<div class="bg-emerald-50 rounded-lg px-3 py-2 text-xs">
            <p class="font-semibold text-emerald-700"><i class="fas fa-check-circle"></i> Reboot Dikirim</p>
            <p class="text-emerald-600 mt-1">${data.message || 'Perintah reboot berhasil dieksekusi.'}</p>
            <p class="text-[10px] text-gray-400 mt-1.5 flex items-center gap-1">
                <i class="fas fa-clock text-[9px]"></i> ${new Date().toLocaleString('id-ID')}
            </p>
        </div>`;
    } catch (e) {
        out.innerHTML = `<p class="text-xs text-red-600"><i class="fas fa-exclamation-circle"></i> Error: ${e.message}</p>`;
    } finally {
        btn.disabled = false;
        icon.className = 'fas fa-power-off text-[11px]';
    }
}
// Auto-load data ONT TR-069 saat halaman dibuka — tanpa perlu klik "Load Data ONT".
document.addEventListener('DOMContentLoaded', () => rsFetchOnuDetail(false));
@endif
</script>
@endpush
