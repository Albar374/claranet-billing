@extends('layouts.app')
@section('title', 'Detail Tiket Pemasangan')
@php $backRoute = $ticket->reseller_id ? route('kemitraan.installation-tickets') : route('installation-tickets.index'); @endphp
@section('breadcrumb')
<span class="text-gray-400"><a href="{{ $backRoute }}" class="hover:text-gray-600"><i class="fas fa-screwdriver-wrench mr-1"></i> Tiket Pemasangan{{ $ticket->reseller_id ? ' Reseller' : '' }}</a></span>
<span class="text-gray-300 mx-2">/</span>
<span class="text-gray-600">{{ $ticket->ticket_number }}</span>
@endsection

@section('content')
@php $p = $ticket->prospect; @endphp
<div class="space-y-4 max-w-4xl">

    @if(session('success'))
    <div class="px-4 py-2.5 bg-green-50 border border-green-200 text-green-700 text-sm rounded-xl">{{ session('success') }}</div>
    @endif

    {{-- Header --}}
    <div class="flex items-start justify-between flex-wrap gap-3">
        <h1 class="text-xl font-bold text-gray-800">Detail Tiket Pemasangan</h1>
        <div class="flex flex-wrap items-center gap-2">
            <button type="button" onclick="openFieldPhotoModal()"
                    class="inline-flex items-center gap-1.5 px-3 py-2 bg-white border border-gray-200 text-gray-700 text-xs font-medium rounded-lg hover:bg-blue-50 hover:border-blue-300 transition-colors">
                <i class="fas fa-camera text-blue-500"></i>
                <span class="hidden sm:inline">Data Lapangan</span>
            </button>
            <button type="button" onclick="openStatusModal()"
                    class="inline-flex items-center gap-1.5 px-3 py-2 bg-blue-600 text-white text-xs font-medium rounded-lg hover:bg-blue-700 transition-colors">
                <i class="fas fa-pen"></i>
                <span class="hidden sm:inline">Update Status</span>
            </button>
            <a href="{{ $backRoute }}"
               class="inline-flex items-center gap-1.5 px-3 py-2 bg-white border border-gray-200 text-gray-600 text-xs font-medium rounded-lg hover:bg-gray-50 transition-colors">
                <i class="fas fa-arrow-left"></i>
                <span class="hidden sm:inline">Kembali</span>
            </a>
        </div>
    </div>

    {{-- Tiket info bar --}}
    <div class="flex items-center gap-3 flex-wrap">
        <span class="font-mono text-xs font-bold text-gray-700 bg-gray-100 px-2.5 py-1 rounded-lg">{{ $ticket->ticket_number }}</span>
        @php
            $statusColor = $ticket->status_color;
            $statusLabel = match($ticket->status) {
                'open'        => 'Open',
                'in_progress' => 'In Progress',
                'resolved'    => 'Resolved',
                'closed'      => 'Closed',
                default       => $ticket->status
            };
        @endphp
        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium {{ $statusColor }}">{{ $statusLabel }}</span>
        <span class="text-xs text-gray-400">Dibuat {{ $ticket->created_at->format('d M Y, H:i') }} oleh {{ $ticket->createdBy->name ?? '—' }}</span>
        @if($ticket->resolved_at)
        <span class="inline-flex items-center gap-1 text-xs text-green-600 bg-green-50 border border-green-100 px-2 py-0.5 rounded-lg">
            <i class="fas fa-circle-check text-[10px]"></i>
            Diselesaikan {{ $ticket->resolved_at->format('d M Y, H:i') }}@if($ticket->resolvedBy) oleh {{ $ticket->resolvedBy->name }}@endif
        </span>
        @endif
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">

        {{-- Informasi Pribadi --}}
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm">
            <div class="px-5 py-3.5 border-b border-gray-100 flex items-center justify-between">
                <h3 class="text-sm font-semibold text-gray-800"><i class="fas fa-user mr-2 text-blue-500"></i>Informasi Calon Pelanggan</h3>
                <button type="button" onclick="openProspectModal()"
                        class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-medium text-blue-700 bg-blue-50 hover:bg-blue-100 border border-blue-200 rounded-lg transition-colors">
                    <i class="fas fa-pen" style="font-size:10px"></i> Edit
                </button>
            </div>
            <div class="px-5 py-4 space-y-3 text-sm">
                <div class="flex justify-between">
                    <span class="text-gray-500">Nama</span>
                    <span class="font-medium text-gray-800">{{ $p->name ?? '—' }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-gray-500">WhatsApp</span>
                    <span class="text-gray-700">{{ $p->whatsapp ?? '—' }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-gray-500">Email</span>
                    <span class="text-gray-700">{{ $p->email ?? '—' }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-gray-500">No. KTP</span>
                    <span class="text-gray-700">{{ $p->id_card ?? '—' }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-gray-500">Zona</span>
                    <span class="text-gray-700">{{ $p->zone->name ?? '—' }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-gray-500">Paket</span>
                    @if($p?->package)
                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-blue-50 text-blue-700">{{ $p->package->name }}</span>
                    @else
                    <span class="text-gray-400">—</span>
                    @endif
                </div>

                {{-- Foto Pendaftaran — tombol, klik untuk lihat foto --}}
                @if($p && ($p->id_card_photo || $p->house_photo))
                <div class="pt-3 mt-1 border-t border-gray-100">
                    <p class="text-xs text-gray-400 mb-2 flex items-center gap-1.5"><i class="fas fa-images text-blue-400"></i> Foto Pendaftaran</p>
                    <div class="flex flex-wrap gap-2">
                        @if($p->id_card_photo)
                        <button type="button" onclick="window.openPhotoModal('{{ $p->id_card_photo_url }}', 'Foto KTP')"
                                class="inline-flex items-center gap-1.5 px-3 py-2 bg-blue-50 text-blue-700 text-xs font-medium rounded-lg border border-blue-200 hover:bg-blue-100 transition-colors">
                            <i class="fas fa-id-card text-[11px]"></i> Foto KTP
                        </button>
                        @endif
                        @if($p->house_photo)
                        <button type="button" onclick="window.openPhotoModal('{{ $p->house_photo_url }}', 'Foto Rumah')"
                                class="inline-flex items-center gap-1.5 px-3 py-2 bg-orange-50 text-orange-700 text-xs font-medium rounded-lg border border-orange-200 hover:bg-orange-100 transition-colors">
                            <i class="fas fa-house text-[11px]"></i> Foto Rumah
                        </button>
                        @endif
                    </div>
                </div>
                @endif
            </div>
        </div>

        {{-- Alamat & Lokasi --}}
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm">
            <div class="px-5 py-3.5 border-b border-gray-100">
                <h3 class="text-sm font-semibold text-gray-800"><i class="fas fa-map-marker-alt mr-2 text-red-500"></i>Alamat & Lokasi</h3>
            </div>
            <div class="px-5 py-4 space-y-3 text-sm">
                <div>
                    <span class="text-gray-500 block mb-1">Alamat</span>
                    <span class="text-gray-700">{{ $p->address ?? '—' }}</span>
                </div>
                @if($p?->latitude && $p?->longitude)
                <div class="flex justify-between">
                    <span class="text-gray-500">Koordinat</span>
                    <a href="https://maps.google.com/?q={{ $p->latitude }},{{ $p->longitude }}" target="_blank"
                       class="text-blue-600 hover:underline text-xs">
                        <i class="fas fa-map-pin mr-1"></i>{{ number_format($p->latitude,5) }}, {{ number_format($p->longitude,5) }}
                    </a>
                </div>
                @endif
                <div class="flex justify-between">
                    <span class="text-gray-500">ODP</span>
                    <span class="text-gray-700">{{ $p?->odp->name ?? '—' }}</span>
                </div>
                @if($p?->notes)
                <div>
                    <span class="text-gray-500 block mb-1">Catatan</span>
                    <span class="text-gray-700 text-xs">{{ $p->notes }}</span>
                </div>
                @endif
            </div>
        </div>

        {{-- Penugasan --}}
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm">
            <div class="px-5 py-3.5 border-b border-gray-100">
                <h3 class="text-sm font-semibold text-gray-800"><i class="fas fa-users mr-2 text-purple-500"></i>Penugasan</h3>
            </div>
            <div class="px-5 py-4 space-y-3 text-sm">
                <div class="flex justify-between">
                    <span class="text-gray-500">Sales</span>
                    <span class="text-gray-700">{{ $p?->sales_display ?? '—' }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-gray-500">Disetujui oleh</span>
                    <span class="text-gray-700">{{ $p?->approvedBy->name ?? '—' }}</span>
                </div>
                @if($p?->approved_at)
                <div class="flex justify-between">
                    <span class="text-gray-500">Tanggal Approve</span>
                    <span class="text-gray-700">{{ $p->approved_at->format('d M Y, H:i') }}</span>
                </div>
                @endif
                <div>
                    <span class="text-gray-500 block mb-2">Teknisi Pemasangan</span>
                    <div class="flex flex-wrap gap-1.5">
                        @forelse($ticket->technicians as $tech)
                        <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-medium bg-purple-50 text-purple-700 border border-purple-200">
                            <i class="fas fa-user-cog" style="font-size:9px"></i> {{ $tech->name }}
                        </span>
                        @empty
                        <span class="text-gray-400 text-xs">Belum ditugaskan</span>
                        @endforelse
                    </div>
                </div>
            </div>
        </div>

        @includeIf('features.dispatch.suggest-box', ['ticket' => $ticket]) {{-- SMART DISPATCH --}}

        {{-- Foto Dokumen --}}
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm">
            <div class="px-5 py-3.5 border-b border-gray-100 flex items-center justify-between">
                <h3 class="text-sm font-semibold text-gray-800"><i class="fas fa-images mr-2 text-orange-500"></i>Foto Dokumen</h3>
                <button type="button" onclick="openPhotoModal()"
                        class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-medium text-orange-700 bg-orange-50 hover:bg-orange-100 border border-orange-200 rounded-lg transition-colors">
                    <i class="fas fa-upload" style="font-size:10px"></i> Upload
                </button>
            </div>
            <div class="px-5 py-4 space-y-3">
                {{-- KTP --}}
                @if($p?->id_card_photo)
                <button type="button" onclick="openLightbox('{{ $p->id_card_photo_url }}', 'Foto KTP', 'ktp')"
                        class="w-full flex items-center gap-3 px-4 py-3 bg-gray-50 hover:bg-blue-50 border border-gray-200 hover:border-blue-300 rounded-xl transition-colors text-left">
                    <div class="w-9 h-9 rounded-lg bg-blue-100 flex items-center justify-center shrink-0">
                        <i class="fas fa-id-card text-blue-600 text-sm"></i>
                    </div>
                    <div>
                        <p class="text-sm font-medium text-gray-800">Foto KTP</p>
                        <p class="text-xs text-gray-400">Klik untuk lihat foto</p>
                    </div>
                    <i class="fas fa-eye text-gray-400 ml-auto text-sm"></i>
                </button>
                @else
                <div class="w-full flex items-center gap-3 px-4 py-3 bg-gray-50 border border-dashed border-gray-200 rounded-xl">
                    <div class="w-9 h-9 rounded-lg bg-gray-100 flex items-center justify-center shrink-0">
                        <i class="fas fa-id-card text-gray-400 text-sm"></i>
                    </div>
                    <p class="text-sm text-gray-400">Foto KTP belum diupload</p>
                </div>
                @endif

                {{-- Foto Rumah --}}
                @if($p?->house_photo)
                <button type="button" onclick="openLightbox('{{ $p->house_photo_url }}', 'Foto Rumah', 'house')"
                        class="w-full flex items-center gap-3 px-4 py-3 bg-gray-50 hover:bg-orange-50 border border-gray-200 hover:border-orange-300 rounded-xl transition-colors text-left">
                    <div class="w-9 h-9 rounded-lg bg-orange-100 flex items-center justify-center shrink-0">
                        <i class="fas fa-house text-orange-600 text-sm"></i>
                    </div>
                    <div>
                        <p class="text-sm font-medium text-gray-800">Foto Rumah</p>
                        <p class="text-xs text-gray-400">Klik untuk lihat foto</p>
                    </div>
                    <i class="fas fa-eye text-gray-400 ml-auto text-sm"></i>
                </button>
                @else
                <div class="w-full flex items-center gap-3 px-4 py-3 bg-gray-50 border border-dashed border-gray-200 rounded-xl">
                    <div class="w-9 h-9 rounded-lg bg-gray-100 flex items-center justify-center shrink-0">
                        <i class="fas fa-house text-gray-400 text-sm"></i>
                    </div>
                    <p class="text-sm text-gray-400">Foto Rumah belum diupload</p>
                </div>
                @endif

                {{-- HTP --}}
                @if($p?->htp_photo)
                <button type="button" onclick="openLightbox('{{ $p->htp_photo_url }}', 'Foto HTP', 'htp')"
                        class="w-full flex items-center gap-3 px-4 py-3 bg-gray-50 hover:bg-green-50 border border-gray-200 hover:border-green-300 rounded-xl transition-colors text-left">
                    <div class="w-9 h-9 rounded-lg bg-green-100 flex items-center justify-center shrink-0">
                        <i class="fas fa-file-signature text-green-600 text-sm"></i>
                    </div>
                    <div>
                        <p class="text-sm font-medium text-gray-800">Foto HTP</p>
                        <p class="text-xs text-gray-400">Klik untuk lihat foto</p>
                    </div>
                    <i class="fas fa-eye text-gray-400 ml-auto text-sm"></i>
                </button>
                @endif
            </div>
        </div>

    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">

        {{-- Data Teknis --}}
        @php
            $pConnType    = $p?->connection_type;
            $pIsStatic    = $pConnType === 'static' || (empty($p?->pppoe_username) && !empty($p?->ip_address));
            $pIsPppoe     = !$pIsStatic && ($pConnType === 'pppoe' || !empty($p?->pppoe_username));
        @endphp
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm">
            <div class="px-5 py-3.5 border-b border-gray-100 flex items-center justify-between flex-wrap gap-2">
                <div class="flex items-center gap-2">
                    <h3 class="text-sm font-semibold text-gray-800"><i class="fas fa-network-wired mr-2 text-teal-500"></i>Data Teknis</h3>
                    @if ($pIsStatic)
                    <span class="inline-flex items-center gap-1 px-2 py-0.5 text-[10px] font-medium rounded-full bg-purple-100 text-purple-700">
                        <i class="fas fa-fingerprint text-[9px]"></i> Static IP
                    </span>
                    @elseif ($pIsPppoe)
                    <span class="inline-flex items-center gap-1 px-2 py-0.5 text-[10px] font-medium rounded-full bg-blue-100 text-blue-700">
                        <i class="fas fa-key text-[9px]"></i> PPPoE
                    </span>
                    @endif
                </div>
                <div class="flex items-center gap-2">
                    @if ($pIsPppoe && $p?->pppoe_username && setting('radius_enabled', '0') === '1')
                    <form id="form-sync-radius" method="POST" action="{{ route('installation-tickets.sync-radius', $ticket) }}" class="inline">
                        @csrf
                        <button type="button"
                                onclick="confirmDialog('Sinkron secret PPPoE ke database RADIUS sekarang & kick sesi aktif (re-auth profil terbaru)?', function(){ document.getElementById('form-sync-radius').submit(); }, 'Ya, Sync RADIUS')"
                                class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-medium text-purple-700 bg-purple-50 hover:bg-purple-100 border border-purple-200 rounded-lg transition-colors">
                            <i class="fas fa-rotate" style="font-size:10px"></i> Sync RADIUS
                        </button>
                    </form>
                    @endif
                    <button type="button" onclick="openTechnicalModal()"
                            class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-medium text-teal-700 bg-teal-50 hover:bg-teal-100 border border-teal-200 rounded-lg transition-colors">
                        <i class="fas fa-pen" style="font-size:10px"></i> Edit
                    </button>
                </div>
            </div>
            <div class="px-5 py-4 space-y-3 text-sm">

                {{-- Block Static IP --}}
                @if ($pIsStatic)
                <div class="bg-purple-50/40 border border-purple-100 rounded-lg p-2.5 space-y-1.5">
                    <p class="text-[11px] font-semibold text-purple-600 uppercase tracking-wide mb-1"><i class="fas fa-fingerprint mr-1"></i> Konfigurasi Static IP</p>
                    <div class="flex justify-between text-xs">
                        <span class="text-gray-500">IP Address</span>
                        <span class="font-mono text-purple-700 font-semibold">{{ $p?->ip_address ?? '—' }}</span>
                    </div>
                    <div class="flex justify-between text-xs">
                        <span class="text-gray-500">Netmask</span>
                        <span class="font-mono text-gray-700">{{ $p?->netmask ?? '—' }}</span>
                    </div>
                    <div class="flex justify-between text-xs">
                        <span class="text-gray-500">Gateway</span>
                        <span class="font-mono text-gray-700">{{ $p?->gateway ?? '—' }}</span>
                    </div>
                    <div class="flex justify-between text-xs">
                        <span class="text-gray-500">DNS</span>
                        <span class="font-mono text-gray-700 text-right break-all">{{ $p?->dns ?? '—' }}</span>
                    </div>
                </div>
                @endif

                {{-- Block PPPoE --}}
                @if ($pIsPppoe)
                <div class="flex justify-between items-center">
                    <span class="text-gray-500">Status di MikroTik</span>
                    <span id="pppoe-live-status" class="inline-flex items-center gap-1.5 px-2 py-0.5 text-[11px] font-medium rounded-full bg-gray-100 text-gray-500">
                        <i class="fas fa-circle-notch fa-spin text-[9px]"></i> Mengecek…
                    </span>
                </div>
                <div class="flex justify-between">
                    <span class="text-gray-500">PPPoE Username</span>
                    <span class="font-mono text-gray-700 text-xs">{{ $p?->pppoe_username ?? '—' }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-gray-500">PPPoE Password</span>
                    <span class="font-mono text-gray-700 text-xs">{{ $p?->pppoe_password ?? '—' }}</span>
                </div>
                @if ($p?->ip_address)
                <div class="flex justify-between">
                    <span class="text-gray-500">IP Statis</span>
                    <span class="font-mono text-gray-700 text-xs">{{ $p->ip_address }}</span>
                </div>
                @endif
                @endif

                <div class="flex justify-between">
                    <span class="text-gray-500">Modem SN</span>
                    <span class="font-mono text-gray-700 text-xs">{{ $p?->modem_sn ?? '—' }}</span>
                </div>
                @php
                    $radiusOn   = setting('radius_enabled', '0') === '1';
                    // RADIUS dipakai bila: device terpilih mode use_radius, ATAU tak ada device & RADIUS aktif.
                    $devRadius  = $p?->mikrotikDevice && $p->mikrotikDevice->use_radius;
                    $pRadius    = $radiusOn && ($devRadius || empty($p?->mikrotik_device_id));
                @endphp
                <div class="flex justify-between">
                    <span class="text-gray-500">MikroTik Device</span>
                    @if($pRadius)
                        {{-- Mode RADIUS → device = NAS dari RADIUS (diisi live oleh JS dari status) --}}
                        <span id="mikrotik-device-val" class="text-gray-700">
                            <span class="text-[10px] px-1.5 py-0.5 rounded bg-purple-100 text-purple-700 font-medium">RADIUS</span>
                            <span id="radius-nas-name" class="text-gray-400">{{ $devRadius ? $p->mikrotikDevice->name : 'NAS…' }}</span>
                        </span>
                    @elseif($p?->mikrotikDevice)
                        <span class="text-gray-700">{{ $p->mikrotikDevice->name }}</span>
                    @else
                        <span class="text-gray-700">—</span>
                    @endif
                </div>
                <div class="flex justify-between">
                    <span class="text-gray-500">OLT Device</span>
                    <span class="text-gray-700">{{ $p?->oltDevice->name ?? '—' }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-gray-500">OLT Type / Port</span>
                    <span class="text-gray-700">{{ $p?->olt_type ? $p->olt_type . ' / ' . ($p->olt_port ?? '—') : '—' }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-gray-500">OLT ONT ID</span>
                    <span class="font-mono text-gray-700 text-xs">{{ $p?->olt_ont_id ?? '—' }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-gray-500">VLAN</span>
                    <span class="font-mono text-gray-700 text-xs">{{ $p?->vlan ?? '—' }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-gray-500">User VLAN</span>
                    <span class="font-mono text-gray-700 text-xs">{{ $p?->user_vlan ?? '—' }}</span>
                </div>
            </div>
        </div>

        {{-- Data Lapangan --}}
        @include('tickets.partials.field-photos')
        @include('tickets.partials.technician-rx')

        {{-- Barang Terpasang (dari input teknisi) --}}
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm">
            <div class="px-5 py-3.5 border-b border-gray-100 flex items-center justify-between">
                <h3 class="text-sm font-semibold text-gray-800"><i class="fas fa-box mr-2 text-blue-500"></i>Barang Terpasang</h3>
                <span class="text-xs text-gray-400">{{ $installedItems->count() }} item · {{ $installedItems->sum('quantity') }} unit</span>
            </div>
            <div class="px-5 py-4">
                @forelse($installedItems as $ti)
                <div class="flex items-start justify-between gap-2 py-2 {{ !$loop->last ? 'border-b border-gray-50' : '' }}">
                    <div class="min-w-0">
                        <p class="text-sm font-medium text-gray-800">
                            {{ $ti->item?->name ?? '—' }}
                            <span class="text-xs text-gray-500 font-normal">× {{ $ti->quantity }}</span>
                            @if($ti->item?->category?->name)
                            <span class="ml-1 inline-block px-1.5 py-0.5 text-[10px] rounded bg-gray-100 text-gray-500">{{ $ti->item->category->name }}</span>
                            @endif
                        </p>
                        @if($ti->sn)<p class="text-[11px] text-gray-500 font-mono mt-0.5">SN: {{ $ti->sn }}</p>@endif
                        <p class="text-[11px] text-gray-400 mt-0.5">
                            @if($ti->creator?->name){{ $ti->creator->name }} · @endif{{ $ti->created_at?->format('d M Y H:i') }}
                        </p>
                    </div>
                </div>
                @empty
                <div class="flex items-center gap-3 px-1 py-3 text-sm text-gray-400">
                    <i class="fas fa-box-open text-gray-300"></i> Belum ada barang terpasang yang diinput teknisi.
                </div>
                @endforelse
            </div>
        </div>

    </div>

    {{-- Catatan Teknisi --}}
    @if($ticket->technician_notes)
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm">
        <div class="px-5 py-3.5 border-b border-gray-100">
            <h3 class="text-sm font-semibold text-gray-800"><i class="fas fa-note-sticky mr-2 text-yellow-500"></i>Catatan Teknisi</h3>
        </div>
        <div class="px-5 py-4">
            <p class="text-sm text-gray-700">{{ $ticket->technician_notes }}</p>
        </div>
    </div>
    @endif

    {{-- Preview Map --}}
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm" style="position:relative;z-index:0;overflow:hidden">
        <div class="px-5 py-3.5 border-b border-gray-100 flex items-center justify-between flex-wrap gap-2">
            <div class="flex items-center gap-3">
                <h3 class="text-sm font-semibold text-gray-800"><i class="fas fa-map-marked-alt mr-2 text-red-500"></i>Lokasi di Peta</h3>
                @if($p?->latitude && $p?->longitude)
                <span id="nearest-odp-badge" class="hidden inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-medium bg-green-50 text-green-700 border border-green-200">
                    <i class="fas fa-circle-dot text-green-500" style="font-size:8px"></i>
                    <span id="nearest-odp-name"></span> &mdash; <span id="nearest-odp-dist"></span>
                </span>
                @endif
            </div>
            <div class="flex items-center gap-2">
                @if($p?->latitude && $p?->longitude)
                <button onclick="showNearestOdp()" id="btn-nearest-odp"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-blue-50 text-blue-700 text-xs font-medium rounded-lg hover:bg-blue-100 transition-colors border border-blue-200">
                    <i class="fas fa-location-crosshairs"></i> Cari ODP Terdekat
                </button>
                <a href="https://maps.google.com/?q={{ $p->latitude }},{{ $p->longitude }}" target="_blank"
                   class="inline-flex items-center gap-1 text-xs text-gray-500 hover:text-gray-700">
                    <i class="fas fa-external-link-alt"></i> Google Maps
                </a>
                @else
                <span class="text-xs text-gray-400"><i class="fas fa-info-circle mr-1"></i>Koordinat belum diatur</span>
                @endif
            </div>
        </div>
        <div id="ticket-map" class="w-full" style="height:360px"></div>
    </div>

    {{-- Lightbox --}}
    <div id="lightbox" onclick="closeLightbox()"
         class="hidden fixed inset-0 bg-black/75 flex items-center justify-center"
         style="padding:2rem;z-index:99999;">
        <div onclick="event.stopPropagation()"
             style="background:#1f2937;border-radius:12px;overflow:hidden;max-width:560px;width:100%;box-shadow:0 25px 50px rgba(0,0,0,.5)">
            <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;padding:12px 16px;border-bottom:1px solid #374151">
                <span id="lightbox-title" style="color:#f9fafb;font-size:13px;font-weight:600"></span>
                <div style="display:flex;align-items:center;gap:8px">
                    <button type="button" id="lightbox-change-btn" onclick="changeLightboxPhoto()"
                            style="display:none;align-items:center;gap:6px;padding:6px 12px;background:#ea580c;color:#fff;border:none;border-radius:8px;font-size:12px;font-weight:600;cursor:pointer">
                        <i class="fas fa-pen" style="font-size:10px"></i> Ganti Foto
                    </button>
                    <button onclick="closeLightbox()" style="color:#9ca3af;background:none;border:none;font-size:20px;cursor:pointer;line-height:1;padding:0 4px">&times;</button>
                </div>
            </div>
            <div style="padding:12px;display:flex;align-items:center;justify-content:center;background:#111827">
                <img id="lightbox-img" src="" alt="" style="max-width:100%;max-height:65vh;object-fit:contain;border-radius:6px;display:block">
            </div>
        </div>
    </div>

</div>

{{-- Modal Edit Data Pelanggan --}}
<div id="modal-prospect" class="hidden fixed inset-0 flex items-end sm:items-center justify-center sm:p-4" style="z-index:9999;background:rgba(0,0,0,0.5)"
     onclick="if(event.target===this)closeProspectModal()">
    <div class="bg-white rounded-t-2xl sm:rounded-2xl shadow-xl w-full sm:max-w-lg flex flex-col" style="max-height:92vh">
        <div class="flex items-center justify-between px-5 py-3.5 border-b border-gray-100 shrink-0">
            <h3 class="font-semibold text-gray-800 text-sm flex items-center gap-2">
                <i class="fas fa-user text-blue-500"></i> Edit Data Pelanggan
            </h3>
            <button onclick="closeProspectModal()" class="text-gray-400 hover:text-gray-600 text-lg leading-none">&times;</button>
        </div>
        <form method="POST" action="{{ route('installation-tickets.prospect-data', $ticket) }}" class="flex-1 flex flex-col min-h-0">
            @csrf @method('PUT')
            <div class="flex-1 overflow-y-auto px-4 sm:px-5 py-4">
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-x-4 gap-y-3">

                    <div class="col-span-2">
                        <label class="block text-xs font-medium text-gray-700 mb-1">Nama Lengkap <span class="text-red-500">*</span></label>
                        <input type="text" name="name" value="{{ $p?->name }}" required
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                               placeholder="Nama calon pelanggan">
                    </div>

                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">WhatsApp</label>
                        <input type="text" name="whatsapp" value="{{ $p?->whatsapp }}"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                               placeholder="08xxxxxxxxxx">
                    </div>

                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">Email</label>
                        <input type="email" name="email" value="{{ $p?->email }}"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                               placeholder="email@contoh.com">
                    </div>

                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">No. KTP</label>
                        <input type="text" name="id_card" value="{{ $p?->id_card }}"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-500"
                               placeholder="16 digit NIK">
                    </div>

                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">Zona</label>
                        <select name="zone_id" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                            <option value="">— Pilih Zona —</option>
                            @foreach($zones as $z)
                            <option value="{{ $z->id }}" {{ $p?->zone_id == $z->id ? 'selected' : '' }}>{{ $z->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="col-span-2">
                        <label class="block text-xs font-medium text-gray-700 mb-1">Paket</label>
                        @php $radiusGroups = app(\App\Services\RadiusService::class)->groupNames(); @endphp
                        <select name="package_id" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                            <option value="">— Pilih Paket —</option>
                            @foreach($packages as $pkg)
                            <option value="{{ $pkg->id }}" {{ $p?->package_id == $pkg->id ? 'selected' : '' }}>{{ $pkg->name }}{{ $pkg->mikrotik_profile && in_array($pkg->mikrotik_profile, $radiusGroups, true) ? ' • RADIUS' : '' }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="col-span-2">
                        <label class="block text-xs font-medium text-gray-700 mb-1">Alamat</label>
                        <textarea name="address" rows="2"
                                  class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                                  placeholder="Alamat lengkap">{{ $p?->address }}</textarea>
                    </div>

                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">Latitude</label>
                        <input type="text" name="latitude" value="{{ $p?->latitude }}"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-500"
                               placeholder="-7.123456">
                    </div>

                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">Longitude</label>
                        <input type="text" name="longitude" value="{{ $p?->longitude }}"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-500"
                               placeholder="110.123456">
                    </div>

                    <div class="col-span-2">
                        <label class="block text-xs font-medium text-gray-700 mb-1">Catatan</label>
                        <textarea name="notes" rows="2"
                                  class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                                  placeholder="Catatan tambahan...">{{ $p?->notes }}</textarea>
                    </div>

                </div>
            </div>
            <div class="px-5 py-4 border-t border-gray-100 flex justify-end gap-2 shrink-0">
                <button type="button" onclick="closeProspectModal()"
                        class="px-4 py-2 text-sm text-gray-600 bg-gray-100 rounded-xl hover:bg-gray-200">Batal</button>
                <button type="submit"
                        style="background:#2563eb;color:#fff;padding:8px 20px;border:none;border-radius:12px;font-size:14px;font-weight:600;cursor:pointer"
                        onmouseover="this.style.background='#1d4ed8'" onmouseout="this.style.background='#2563eb'">
                    <i class="fas fa-save mr-1"></i> Simpan
                </button>
            </div>
        </form>
    </div>
</div>

{{-- Modal Upload Foto Dokumen --}}
<div id="modal-photo" class="hidden fixed inset-0 flex items-end sm:items-center justify-center sm:p-4" style="z-index:9999;background:rgba(0,0,0,0.5)"
     onclick="if(event.target===this)closePhotoModal()">
    <div class="bg-white rounded-t-2xl sm:rounded-2xl shadow-xl w-full sm:max-w-md flex flex-col" style="max-height:92vh">
        <div class="flex items-center justify-between px-5 py-3.5 border-b border-gray-100 shrink-0">
            <h3 class="font-semibold text-gray-800 text-sm flex items-center gap-2">
                <i class="fas fa-upload text-orange-500"></i> Upload Foto Dokumen
            </h3>
            <button onclick="closePhotoModal()" class="text-gray-400 hover:text-gray-600 text-lg leading-none">&times;</button>
        </div>
        <form method="POST" action="{{ route('installation-tickets.prospect-photos', $ticket) }}" enctype="multipart/form-data" class="flex-1 overflow-y-auto">
            @csrf
            <div class="p-5 space-y-4">
                <div class="text-[11px] text-blue-700 bg-blue-50 border border-blue-100 rounded-lg p-2 flex items-center gap-1.5">
                    <i class="fas fa-paste"></i> Klik salah satu foto dulu, lalu tempel gambar dari clipboard dengan <strong>Ctrl+V</strong> (atau ⌘V). Bisa juga klik untuk pilih file.
                </div>

                @php
                $photoFields = [
                    ['key'=>'ktp',   'name'=>'id_card_photo', 'label'=>'Foto KTP',   'icon'=>'fa-id-card',        'color'=>['border'=>'#bfdbfe','bg'=>'#eff6ff','icon'=>'#2563eb','btn'=>'#2563eb','btnHov'=>'#1d4ed8'], 'existing' => $p?->id_card_photo_url],
                    ['key'=>'house', 'name'=>'house_photo',   'label'=>'Foto Rumah', 'icon'=>'fa-house',          'color'=>['border'=>'#fed7aa','bg'=>'#fff7ed','icon'=>'#ea580c','btn'=>'#ea580c','btnHov'=>'#c2410c'], 'existing' => $p?->house_photo_url],
                    ['key'=>'htp',   'name'=>'htp_photo',     'label'=>'Foto HTP',   'icon'=>'fa-file-signature', 'color'=>['border'=>'#bbf7d0','bg'=>'#f0fdf4','icon'=>'#16a34a','btn'=>'#16a34a','btnHov'=>'#15803d'], 'existing' => $p?->htp_photo_url],
                ];
                @endphp

                @foreach($photoFields as $pf)
                @php $c = $pf['color']; $existUrl = $pf['existing']; @endphp
                <div class="flex flex-col gap-2">
                    <span class="text-xs font-semibold text-gray-600 uppercase tracking-wide flex items-center gap-1.5">
                        <i class="fas {{ $pf['icon'] }}" style="color:{{ $c['icon'] }}"></i> {{ $pf['label'] }}
                    </span>
                    <div id="pp-{{ $pf['key'] }}-zone"
                         onclick="setActivePp('{{ $pf['key'] }}'); document.getElementById('pp-{{ $pf['key'] }}-input').click()"
                         style="border:2px dashed {{ $c['border'] }};background:{{ $c['bg'] }};border-radius:12px;height:130px;cursor:pointer;display:flex;align-items:center;justify-content:center;overflow:hidden;position:relative;transition:border-color .2s"
                         onmouseover="this.style.borderColor='{{ $c['icon'] }}'" onmouseout="this.style.borderColor='{{ $c['border'] }}'">
                        <div id="pp-{{ $pf['key'] }}-placeholder" style="text-align:center;pointer-events:none;{{ $existUrl ? 'display:none' : '' }}">
                            <i class="fas {{ $pf['icon'] }}" style="font-size:28px;color:{{ $c['icon'] }};opacity:.45;display:block;margin-bottom:6px"></i>
                            <span style="font-size:11px;color:#6b7280">Klik untuk pilih foto</span>
                        </div>
                        <img id="pp-{{ $pf['key'] }}-img" src="{{ $existUrl ?? '' }}" alt=""
                             style="width:100%;height:100%;object-fit:cover;position:absolute;inset:0;{{ $existUrl ? '' : 'display:none' }}">
                        <div id="pp-{{ $pf['key'] }}-overlay"
                             style="{{ $existUrl ? 'display:flex' : 'display:none' }};position:absolute;inset:0;background:rgba(0,0,0,0.35);align-items:center;justify-content:center">
                            <span style="color:#fff;font-size:11px;pointer-events:none"><i class="fas fa-pen mr-1"></i>Ganti</span>
                        </div>
                    </div>
                    <input type="file" name="{{ $pf['name'] }}" id="pp-{{ $pf['key'] }}-input" accept="image/*"
                           onchange="previewPp(this,'{{ $pf['key'] }}')" style="display:none">
                    <div class="flex gap-2">
                        <button type="button"
                                onclick="document.getElementById('pp-{{ $pf['key'] }}-input').click()"
                                style="flex:1;padding:7px 12px;background:{{ $c['btn'] }};color:#fff;border:none;border-radius:8px;font-size:12px;font-weight:600;cursor:pointer;display:flex;align-items:center;justify-content:center;gap:6px"
                                onmouseover="this.style.background='{{ $c['btnHov'] }}'" onmouseout="this.style.background='{{ $c['btn'] }}'">
                            <i class="fas fa-upload" style="font-size:11px"></i>
                            <span id="pp-{{ $pf['key'] }}-btn-label">{{ $existUrl ? 'Ganti Foto' : 'Pilih Foto' }}</span>
                        </button>
                        @if($existUrl)
                        <button type="button"
                                onclick="openLightbox('{{ $existUrl }}', '{{ $pf['label'] }}')"
                                style="padding:7px 12px;background:#f3f4f6;color:#374151;border:none;border-radius:8px;font-size:12px;font-weight:600;cursor:pointer"
                                title="Lihat foto">
                            <i class="fas fa-eye"></i>
                        </button>
                        @endif
                    </div>
                    <p id="pp-{{ $pf['key'] }}-name" style="font-size:10px;color:#6b7280;text-align:center;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;display:none"></p>
                </div>
                @endforeach

            </div>
            <div class="px-5 py-4 border-t border-gray-100 shrink-0 flex justify-end gap-2">
                <button type="button" onclick="closePhotoModal()"
                        class="px-4 py-2 text-sm text-gray-600 bg-gray-100 rounded-xl hover:bg-gray-200 transition-colors">Batal</button>
                <button type="submit"
                        class="px-5 py-2 text-sm font-semibold bg-orange-600 text-white rounded-xl hover:bg-orange-700 transition-colors">
                    <i class="fas fa-save mr-1"></i> Simpan Foto
                </button>
            </div>
        </form>
    </div>
</div>

{{-- Modal Edit Data Teknis --}}
<div id="modal-technical" class="hidden fixed inset-0 flex items-end sm:items-center justify-center sm:p-4" style="z-index:9999;background:rgba(0,0,0,0.5)"
     onclick="if(event.target===this)closeTechnicalModal()">
    <div class="bg-white rounded-t-2xl sm:rounded-2xl shadow-xl w-full sm:max-w-2xl flex flex-col" style="max-height:92vh">
        <div class="flex items-center justify-between px-5 py-3.5 border-b border-gray-100 shrink-0">
            <h3 class="font-semibold text-gray-800 text-sm flex items-center gap-2">
                <i class="fas fa-network-wired text-teal-500"></i> Edit Data Teknis
            </h3>
            <button onclick="closeTechnicalModal()" class="text-gray-400 hover:text-gray-600 text-lg leading-none">&times;</button>
        </div>
        <form method="POST" action="{{ route('installation-tickets.technical-data', $ticket) }}" id="form-technical" class="flex-1 flex flex-col min-h-0">
            @csrf @method('PUT')
            <div class="flex-1 overflow-y-auto px-4 sm:px-5 py-4">
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-x-4 gap-y-3">

                    {{-- PPPoE Username --}}
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">PPPoE Username</label>
                        <input type="text" name="pppoe_username" value="{{ $p?->pppoe_username }}"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-teal-500"
                               placeholder="username">
                    </div>

                    {{-- PPPoE Password --}}
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">PPPoE Password</label>
                        <input type="text" name="pppoe_password" value="{{ $p?->pppoe_password }}"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-teal-500"
                               placeholder="password">
                    </div>

                    {{-- IP Address --}}
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">IP Address</label>
                        <input type="text" name="ip_address" value="{{ $p?->ip_address }}"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-teal-500"
                               placeholder="0.0.0.0">
                    </div>

                    {{-- Modem SN --}}
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">Modem SN</label>
                        <input type="text" name="modem_sn" value="{{ $p?->modem_sn }}"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-teal-500"
                               placeholder="Serial number">
                    </div>

                    {{-- MikroTik Device (tak wajib bila RADIUS aktif — pelanggan auth ke RADIUS pusat) --}}
                    @php $radiusOn = setting('radius_enabled', '0') === '1'; @endphp
                    <div class="col-span-2">
                        <label class="block text-xs font-medium text-gray-700 mb-1">MikroTik Device @unless($radiusOn)<span class="text-red-500">*</span>@endunless</label>
                        <select name="mikrotik_device_id" @unless($radiusOn) required @endunless class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-teal-500 bg-white">
                            <option value="">— {{ $radiusOn ? 'Tanpa MikroTik (RADIUS)' : 'Pilih MikroTik' }} —</option>
                            @foreach($mikrotikDevices as $mk)
                            <option value="{{ $mk->id }}" {{ $p?->mikrotik_device_id == $mk->id ? 'selected' : '' }}>{{ $mk->name }}</option>
                            @endforeach
                        </select>
                        @if($radiusOn)<p class="text-[11px] text-purple-600/80 mt-1">RADIUS aktif → boleh dikosongkan; secret otomatis disinkron ke database RADIUS saat disimpan.</p>@endif
                    </div>

                    {{-- ODP --}}
                    <div class="col-span-2">
                        <label class="block text-xs font-medium text-gray-700 mb-1">ODP</label>
                        <select name="odp_id" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-teal-500 bg-white">
                            <option value="">— Belum Diatur —</option>
                            @foreach($odps as $odp)
                            <option value="{{ $odp['id'] }}" {{ $p?->odp_id == $odp['id'] ? 'selected' : '' }}>
                                {{ $odp['name'] }}{{ $odp['capacity'] ? ' (cap: '.$odp['capacity'].')' : '' }}
                            </option>
                            @endforeach
                        </select>
                    </div>

                    {{-- OLT Type --}}
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">OLT Type</label>
                        <select name="olt_type" id="td_olt_type" onchange="tdFilterOlt(true)"
                                class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-teal-500 bg-white">
                            <option value="">— Pilih Tipe —</option>
                            <option value="gpon" {{ $p?->olt_type === 'gpon' ? 'selected' : '' }}>GPON</option>
                            <option value="epon" {{ $p?->olt_type === 'epon' ? 'selected' : '' }}>EPON</option>
                        </select>
                    </div>

                    {{-- OLT Device --}}
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">OLT Device</label>
                        <select name="olt_device_id" id="td_olt_device" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-teal-500 bg-white">
                            <option value="">— Pilih OLT —</option>
                            @foreach($oltDevices as $olt)
                            <option value="{{ $olt->id }}" data-type="{{ $olt->device_type }}" {{ $p?->olt_device_id == $olt->id ? 'selected' : '' }}>{{ $olt->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    {{-- OLT Port --}}
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">OLT Port</label>
                        <input type="text" name="olt_port" value="{{ $p?->olt_port }}"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-teal-500"
                               placeholder="0/1/1">
                    </div>

                    {{-- OLT ONT ID --}}
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">OLT ONT ID</label>
                        <input type="text" name="olt_ont_id" value="{{ $p?->olt_ont_id }}"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-teal-500"
                               placeholder="1">
                    </div>

                    {{-- VLAN --}}
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">VLAN</label>
                        <select name="vlan" id="td_vlan" onchange="tdSyncVlan('td_vlan','td_user_vlan')"
                                class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-teal-500 bg-white">
                            <option value="">— Pilih VLAN —</option>
                            @foreach($vlans as $vlan)
                            <option value="{{ $vlan->vlan_id }}" {{ $p?->vlan == $vlan->vlan_id ? 'selected' : '' }}>
                                {{ $vlan->vlan_id }}{{ $vlan->name ? ' — '.$vlan->name : '' }}
                            </option>
                            @endforeach
                        </select>
                    </div>

                    {{-- User VLAN --}}
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">User VLAN</label>
                        <select name="user_vlan" id="td_user_vlan" onchange="tdSyncVlan('td_user_vlan','td_vlan')"
                                class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-teal-500 bg-white">
                            <option value="">— Pilih User VLAN —</option>
                            @foreach($vlans as $vlan)
                            <option value="{{ $vlan->vlan_id }}" {{ $p?->user_vlan == $vlan->vlan_id ? 'selected' : '' }}>
                                {{ $vlan->vlan_id }}{{ $vlan->name ? ' — '.$vlan->name : '' }}
                            </option>
                            @endforeach
                        </select>
                    </div>

                </div>
            </div>
            <div class="px-5 py-4 border-t border-gray-100 flex flex-wrap justify-between items-center gap-2 shrink-0">
                <button type="button" onclick="syncTechnicalMikrotik()"
                        class="inline-flex items-center gap-1.5 px-4 py-2 text-sm font-medium rounded-xl bg-blue-50 text-blue-700 border border-blue-200 hover:bg-blue-100"
                        title="Tulis PPPoE (username, password, profile paket) ke MikroTik">
                    <i class="fas fa-network-wired"></i> Sinkron ke MikroTik
                </button>
                <div class="flex gap-2 ml-auto">
                    <button type="button" onclick="closeTechnicalModal()"
                            class="px-4 py-2 text-sm text-gray-600 bg-gray-100 rounded-xl hover:bg-gray-200">Batal</button>
                    <button type="submit"
                            style="background:#0d9488;color:#fff;padding:8px 20px;border:none;border-radius:12px;font-size:14px;font-weight:600;cursor:pointer"
                            onmouseover="this.style.background='#0f766e'" onmouseout="this.style.background='#0d9488'">
                        <i class="fas fa-save mr-1"></i> Simpan
                    </button>
                </div>
            </div>
        </form>
        {{-- Form tersembunyi untuk Sinkron MikroTik (di luar form data teknis) --}}
        <form id="form-sync-mikrotik" method="POST" action="{{ route('installation-tickets.sync-mikrotik', $ticket) }}" class="hidden">
            @csrf
        </form>
    </div>
</div>

{{-- Modal Update Status --}}
<div id="modal-status" class="hidden fixed inset-0 flex items-end sm:items-center justify-center sm:p-4" style="z-index:9999;background:rgba(0,0,0,0.5)">
    <div class="bg-white rounded-t-xl sm:rounded-xl shadow-xl w-full sm:max-w-xs">
        <div class="flex items-center justify-between px-5 py-3.5 border-b border-gray-100">
            <h3 class="font-semibold text-gray-800 text-sm">Update Status Tiket</h3>
            <button onclick="document.getElementById('modal-status').classList.add('hidden')" class="text-gray-400 hover:text-gray-600 text-lg leading-none">&times;</button>
        </div>
        <form method="POST" action="{{ route('installation-tickets.update', $ticket) }}" class="px-5 py-4 space-y-3">
            @csrf @method('PUT')
            <div>
                <label class="block text-xs font-medium text-gray-700 mb-1.5">Status</label>
                <select name="status" id="sf_status"
                        class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                    <option value="open"        {{ $ticket->status=='open'        ? 'selected':'' }}>Open</option>
                    <option value="in_progress" {{ $ticket->status=='in_progress' ? 'selected':'' }}>In Progress</option>
                    <option value="resolved"    {{ $ticket->status=='resolved'    ? 'selected':'' }}>Resolved</option>
                    <option value="closed"      {{ $ticket->status=='closed'      ? 'selected':'' }}>Closed</option>
                </select>
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-700 mb-1.5">Catatan Teknisi</label>
                <textarea name="technician_notes" rows="3" placeholder="Opsional..."
                          class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">{{ $ticket->technician_notes }}</textarea>
            </div>
            <div class="flex justify-end gap-2 pt-1">
                <button type="button" onclick="document.getElementById('modal-status').classList.add('hidden')"
                        class="px-4 py-2 border border-gray-200 rounded-lg text-xs hover:bg-gray-50">Batal</button>
                <button type="submit" class="px-4 py-2 bg-blue-600 text-white rounded-lg text-xs font-semibold hover:bg-blue-700">
                    Simpan
                </button>
            </div>
        </form>
    </div>
</div>

<script>
// Field foto yang sedang aktif (untuk paste clipboard & tombol Ganti di lightbox).
let ppActiveKey = 'ktp';
let lightboxKey = null;
function openLightbox(src, title, key) {
    document.getElementById('lightbox-img').src = src;
    document.getElementById('lightbox-title').textContent = title;
    lightboxKey = key || null;
    // Tombol "Ganti Foto" hanya muncul bila foto ini bisa di-upload ulang (punya key).
    const btn = document.getElementById('lightbox-change-btn');
    if (btn) btn.style.display = lightboxKey ? 'inline-flex' : 'none';
    document.getElementById('lightbox').classList.remove('hidden');
    document.body.style.overflow = 'hidden';
}
function closeLightbox() {
    document.getElementById('lightbox').classList.add('hidden');
    document.body.style.overflow = '';
}
// Klik "Ganti Foto" di lightbox → buka modal upload, fokus ke field foto tsb.
function changeLightboxPhoto() {
    const key = lightboxKey;
    closeLightbox();
    if (!key) return;
    ppActiveKey = key;
    openPhotoModal();
    // Sorot zona foto yang dipilih + langsung buka file picker.
    setTimeout(() => {
        const zone = document.getElementById('pp-' + key + '-zone');
        if (zone) { zone.scrollIntoView({ behavior: 'smooth', block: 'center' }); }
        const input = document.getElementById('pp-' + key + '-input');
        if (input) input.click();
    }, 150);
}
function openStatusModal() {
    document.getElementById('modal-status').classList.remove('hidden');
}
function openTechnicalModal() {
    tdFilterOlt();
    document.getElementById('modal-technical').classList.remove('hidden');
}
function closeTechnicalModal() {
    document.getElementById('modal-technical').classList.add('hidden');
}
function syncTechnicalMikrotik() {
    const u = document.querySelector('#form-technical [name="pppoe_username"]');
    if (u && !u.value.trim()) { alert('PPPoE Username belum diisi. Simpan data teknis dulu.'); return; }
    // JANGAN pakai `if(!confirm())return` — window.confirm di-override & selalu return false,
    // jadi form tak pernah submit. Pakai confirmDialog(msg, callback).
    confirmDialog(
        'Sinkron PPPoE ke MikroTik sekarang? Username, password, dan profile (sesuai paket) akan ditulis ke /ppp/secret.\n\nTIP: klik Simpan dulu bila ada perubahan data teknis yang belum disimpan.',
        function() { document.getElementById('form-sync-mikrotik').submit(); },
        'Ya, Sinkron'
    );
}
const tdOltDevicesList = @json($oltDevices->map(fn($d) => ['id' => $d->id, 'name' => $d->name, 'device_type' => $d->device_type])->values());
function tdSyncVlan(srcId, tgtId) {
    const val = document.getElementById(srcId).value;
    const tgt = document.getElementById(tgtId);
    if (val && tgt.value !== val) tgt.value = val;
}
const tdCurrentOltId = '{{ $p?->olt_device_id }}';
function tdFilterOlt(keepCurrent) {
    const type = document.getElementById('td_olt_type').value;
    const select = document.getElementById('td_olt_device');
    const currentVal = keepCurrent ? select.value : (select.value || tdCurrentOltId);
    const targetType = type === 'gpon' ? 'olt' : (type === 'epon' ? 'lainnya' : null);
    select.innerHTML = '<option value="">— Pilih OLT —</option>';
    tdOltDevicesList.forEach(d => {
        if (!targetType || d.device_type === targetType) {
            const opt = document.createElement('option');
            opt.value = d.id;
            opt.textContent = d.name;
            if (String(d.id) === String(currentVal)) opt.selected = true;
            select.appendChild(opt);
        }
    });
}
document.addEventListener('keydown', e => {
    if (e.key === 'Escape') {
        closeLightbox();
        document.getElementById('modal-status').classList.add('hidden');
        closeTechnicalModal();
        closeProspectModal();
        closePhotoModal();
    }
});
function openProspectModal()  { document.getElementById('modal-prospect').classList.remove('hidden'); }
function closeProspectModal() { document.getElementById('modal-prospect').classList.add('hidden'); }
function openPhotoModal()     { document.getElementById('modal-photo').classList.remove('hidden'); }
function closePhotoModal()    { document.getElementById('modal-photo').classList.add('hidden'); }

// Set field foto aktif (dipakai untuk paste clipboard). Dipanggil saat klik zona foto.
function setActivePp(key) {
    ppActiveKey = key;
    // Sorot zona aktif.
    ['ktp','house','htp'].forEach(k => {
        const z = document.getElementById('pp-'+k+'-zone');
        if (z) z.style.boxShadow = (k === key) ? '0 0 0 2px #f97316' : 'none';
    });
}

// Masukkan File hasil paste/pilih ke input foto + preview.
function assignPpFile(key, file) {
    const input = document.getElementById('pp-'+key+'-input');
    if (!input || !file) return;
    const dt = new DataTransfer();
    dt.items.add(file);
    input.files = dt.files;
    previewPp(input, key);
    setActivePp(key);
}

// Paste gambar dari clipboard → masuk ke field foto aktif (hanya saat modal foto terbuka).
document.addEventListener('paste', function (e) {
    const modal = document.getElementById('modal-photo');
    if (!modal || modal.classList.contains('hidden')) return;
    const items = (e.clipboardData || window.clipboardData)?.items || [];
    for (const it of items) {
        if (it.type && it.type.startsWith('image/')) {
            const blob = it.getAsFile();
            if (blob) {
                const ext  = (blob.type.split('/')[1] || 'png').replace('jpeg','jpg');
                const file = new File([blob], 'paste-' + Date.now() + '.' + ext, { type: blob.type });
                assignPpFile(ppActiveKey, file);
                e.preventDefault();
            }
            break;
        }
    }
});

function previewPp(input, key) {
    if (input.files && input.files[0]) {
        const file = input.files[0];
        const reader = new FileReader();
        reader.onload = e => {
            const img         = document.getElementById('pp-'+key+'-img');
            const placeholder = document.getElementById('pp-'+key+'-placeholder');
            const overlay     = document.getElementById('pp-'+key+'-overlay');
            const nameEl      = document.getElementById('pp-'+key+'-name');
            const btnLabel    = document.getElementById('pp-'+key+'-btn-label');
            if (img)         { img.src = e.target.result; img.style.display = 'block'; }
            if (placeholder) placeholder.style.display = 'none';
            if (overlay)     overlay.style.display = 'flex';
            if (nameEl)      { nameEl.textContent = file.name; nameEl.style.display = 'block'; }
            if (btnLabel)    btnLabel.textContent = 'Ganti Foto';
        };
        reader.readAsDataURL(file);
    }
}
</script>

{{-- Modal Data Lapangan --}}
<div id="modal-field-photo" class="hidden fixed inset-0 flex items-end sm:items-center justify-center sm:p-4" style="z-index:10000;background:rgba(0,0,0,0.6)"
     onclick="if(event.target===this)closeFieldPhotoModal()">
    <div class="bg-white rounded-t-2xl sm:rounded-2xl shadow-2xl w-full sm:max-w-2xl flex flex-col" style="max-height:92vh">
        <div class="flex items-center justify-between px-4 sm:px-6 py-4 border-b border-gray-100 shrink-0">
            <h3 class="font-semibold text-gray-800 flex items-center gap-2">
                <i class="fas fa-camera text-blue-500"></i> Data Lapangan
                <span class="text-xs font-normal text-gray-400">{{ $ticket->ticket_number }}</span>
            </h3>
            <button onclick="closeFieldPhotoModal()" class="text-gray-400 hover:text-gray-600 text-lg"><i class="fas fa-times"></i></button>
        </div>
        <form method="POST" action="{{ route('installation-tickets.field-photos', $ticket) }}" enctype="multipart/form-data" class="flex-1 overflow-y-auto">
            @csrf
            <div class="p-4 sm:p-6 grid grid-cols-2 gap-3 sm:gap-4">
                @php
                $fpFields = [
                    ['key'=>'modem',  'name'=>'photo_modem',     'label'=>'Foto Modem',          'icon'=>'fa-wifi',        'color'=>'blue'],
                    ['key'=>'odp',    'name'=>'photo_odp',       'label'=>'Foto ODP',             'icon'=>'fa-code-branch', 'color'=>'green'],
                    ['key'=>'fo',     'name'=>'photo_fo_power',  'label'=>'Foto Power FO',        'icon'=>'fa-bolt',        'color'=>'yellow'],
                    ['key'=>'speed',  'name'=>'photo_speedtest', 'label'=>'Foto Hasil Speedtest', 'icon'=>'fa-gauge-high',  'color'=>'purple'],
                ];
                $fpColors = [
                    'blue'   => ['border'=>'#bfdbfe','bg'=>'#eff6ff','icon'=>'#2563eb','btn'=>'#2563eb','btnHov'=>'#1d4ed8'],
                    'green'  => ['border'=>'#bbf7d0','bg'=>'#f0fdf4','icon'=>'#16a34a','btn'=>'#16a34a','btnHov'=>'#15803d'],
                    'yellow' => ['border'=>'#fde68a','bg'=>'#fffbeb','icon'=>'#d97706','btn'=>'#d97706','btnHov'=>'#b45309'],
                    'purple' => ['border'=>'#ddd6fe','bg'=>'#f5f3ff','icon'=>'#7c3aed','btn'=>'#7c3aed','btnHov'=>'#6d28d9'],
                ];
                $fpExisting = [
                    'modem' => $ticket->photo_modem     ? '/storage/'.$ticket->photo_modem     : '',
                    'odp'   => $ticket->photo_odp       ? '/storage/'.$ticket->photo_odp       : '',
                    'fo'    => $ticket->photo_fo_power  ? '/storage/'.$ticket->photo_fo_power  : '',
                    'speed' => $ticket->photo_speedtest ? '/storage/'.$ticket->photo_speedtest : '',
                ];
                @endphp

                @foreach($fpFields as $fp)
                @php $c = $fpColors[$fp['color']]; $existUrl = $fpExisting[$fp['key']]; @endphp
                <div class="flex flex-col gap-2">
                    <span class="text-xs font-semibold text-gray-600 uppercase tracking-wide flex items-center gap-1.5">
                        <i class="fas {{ $fp['icon'] }}" style="color:{{ $c['icon'] }}"></i> {{ $fp['label'] }}
                    </span>
                    <div id="sfp-{{ $fp['key'] }}-zone"
                         onclick="document.getElementById('sfp-{{ $fp['key'] }}-input').click()"
                         style="border:2px dashed {{ $c['border'] }};background:{{ $c['bg'] }};border-radius:12px;height:140px;cursor:pointer;display:flex;align-items:center;justify-content:center;overflow:hidden;position:relative;transition:border-color .2s"
                         onmouseover="this.style.borderColor='{{ $c['icon'] }}'" onmouseout="this.style.borderColor='{{ $c['border'] }}'">
                        <div id="sfp-{{ $fp['key'] }}-placeholder" style="text-align:center;pointer-events:none;{{ $existUrl ? 'display:none' : '' }}">
                            <i class="fas {{ $fp['icon'] }}" style="font-size:28px;color:{{ $c['icon'] }};opacity:.5;display:block;margin-bottom:6px"></i>
                            <span style="font-size:11px;color:#6b7280">Klik untuk pilih foto</span>
                        </div>
                        <img id="sfp-{{ $fp['key'] }}-img" src="{{ $existUrl }}" alt=""
                             style="width:100%;height:100%;object-fit:cover;position:absolute;inset:0;{{ $existUrl ? '' : 'display:none' }}">
                        <div id="sfp-{{ $fp['key'] }}-overlay"
                             style="{{ $existUrl ? 'display:flex' : 'display:none' }};position:absolute;inset:0;background:rgba(0,0,0,0.35);align-items:center;justify-content:center">
                            <span style="color:#fff;font-size:11px;pointer-events:none"><i class="fas fa-pen mr-1"></i>Ganti</span>
                        </div>
                    </div>
                    <input type="file" name="{{ $fp['name'] }}" id="sfp-{{ $fp['key'] }}-input" accept="image/*"
                           onchange="previewSfp(this,'{{ $fp['key'] }}')" style="display:none">
                    <button type="button"
                            onclick="document.getElementById('sfp-{{ $fp['key'] }}-input').click()"
                            style="width:100%;padding:7px 12px;background:{{ $c['btn'] }};color:#fff;border:none;border-radius:8px;font-size:12px;font-weight:600;cursor:pointer;display:flex;align-items:center;justify-content:center;gap:6px"
                            onmouseover="this.style.background='{{ $c['btnHov'] }}'" onmouseout="this.style.background='{{ $c['btn'] }}'">
                        <i class="fas fa-upload" style="font-size:11px"></i>
                        <span id="sfp-{{ $fp['key'] }}-btn-label">{{ $existUrl ? 'Ganti Foto' : 'Pilih Foto' }}</span>
                    </button>
                    <p id="sfp-{{ $fp['key'] }}-name" style="font-size:10px;color:#6b7280;text-align:center;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;display:none"></p>
                </div>
                @endforeach
            </div>
            <div class="px-6 py-4 border-t border-gray-100 shrink-0 flex justify-end gap-2">
                <button type="button" onclick="closeFieldPhotoModal()"
                        class="px-4 py-2 text-sm text-gray-600 bg-gray-100 rounded-xl hover:bg-gray-200 transition-colors">Batal</button>
                <button type="submit"
                        class="px-5 py-2 text-sm font-semibold bg-blue-600 text-white rounded-xl hover:bg-blue-700 transition-colors">
                    <i class="fas fa-save mr-1"></i> Simpan Foto
                </button>
            </div>
        </form>
    </div>
</div>

<script>
function openFieldPhotoModal() {
    document.getElementById('modal-field-photo').classList.remove('hidden');
}
function closeFieldPhotoModal() {
    document.getElementById('modal-field-photo').classList.add('hidden');
}
function previewSfp(input, key) {
    if (input.files && input.files[0]) {
        const file = input.files[0];
        const reader = new FileReader();
        reader.onload = e => {
            const img         = document.getElementById('sfp-'+key+'-img');
            const placeholder = document.getElementById('sfp-'+key+'-placeholder');
            const overlay     = document.getElementById('sfp-'+key+'-overlay');
            const nameEl      = document.getElementById('sfp-'+key+'-name');
            const btnLabel    = document.getElementById('sfp-'+key+'-btn-label');
            if (img)         { img.src = e.target.result; img.style.display = 'block'; }
            if (placeholder) placeholder.style.display = 'none';
            if (overlay)     overlay.style.display = 'flex';
            if (nameEl)      { nameEl.textContent = file.name; nameEl.style.display = 'block'; }
            if (btnLabel)    btnLabel.textContent = 'Ganti Foto';
        };
        reader.readAsDataURL(file);
    }
}
</script>

<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"/>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
const defaultLat = {{ $p?->latitude ?: -2.5 }};
const defaultLng = {{ $p?->longitude ?: 118.0 }};
const hasCoord   = {{ ($p?->latitude && $p?->longitude) ? 'true' : 'false' }};

const odps = @json($odps);

const map = L.map('ticket-map', { scrollWheelZoom: false })
    .setView([defaultLat, defaultLng], hasCoord ? 16 : 5);

L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
    attribution: '© OpenStreetMap'
}).addTo(map);

const prospectIcon = L.divIcon({
    className: '',
    html: '<div style="width:14px;height:14px;background:#ef4444;border:2px solid #fff;border-radius:50%;box-shadow:0 0 0 2px #ef4444"></div>',
    iconSize: [14, 14], iconAnchor: [7, 7]
});

const odpIcon = L.divIcon({
    className: '',
    html: '<div style="width:12px;height:12px;background:#3b82f6;border:2px solid #fff;border-radius:50%;box-shadow:0 0 0 2px #3b82f6"></div>',
    iconSize: [12, 12], iconAnchor: [6, 6]
});

const odpNearIcon = L.divIcon({
    className: '',
    html: '<div style="width:16px;height:16px;background:#16a34a;border:2px solid #fff;border-radius:50%;box-shadow:0 0 0 3px #16a34a"></div>',
    iconSize: [16, 16], iconAnchor: [8, 8]
});

if (hasCoord) {
    L.marker([defaultLat, defaultLng], { icon: prospectIcon })
        .addTo(map)
        .bindPopup('<strong>{{ addslashes($p?->name ?? '') }}</strong><br><span style="font-size:11px;color:#6b7280">{{ addslashes(Str::limit($p?->address ?? '', 60)) }}</span>')
        .openPopup();
}

const odpMarkers = {};
odps.forEach(odp => {
    const free = odp.capacity - odp.used;
    const marker = L.marker([odp.lat, odp.lng], { icon: odpIcon })
        .addTo(map)
        .bindPopup(
            `<strong style="font-size:12px">${odp.name}</strong><br>` +
            `<span style="font-size:11px;color:#6b7280">Kapasitas: ${odp.used}/${odp.capacity} &bull; Sisa: ${free}</span>`
        );
    odpMarkers[odp.id] = marker;
});

function haversine(lat1, lng1, lat2, lng2) {
    const R = 6371, dLat = (lat2-lat1)*Math.PI/180, dLng = (lng2-lng1)*Math.PI/180;
    const a = Math.sin(dLat/2)**2 + Math.cos(lat1*Math.PI/180)*Math.cos(lat2*Math.PI/180)*Math.sin(dLng/2)**2;
    return R * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1-a));
}

let nearestLine = null;
function showNearestOdp() {
    if (!hasCoord || odps.length === 0) return;

    odps.forEach(o => odpMarkers[o.id]?.setIcon(odpIcon));
    if (nearestLine) { map.removeLayer(nearestLine); nearestLine = null; }

    let nearest = null, minDist = Infinity;
    odps.forEach(odp => {
        const d = haversine(defaultLat, defaultLng, odp.lat, odp.lng);
        if (d < minDist) { minDist = d; nearest = odp; }
    });
    if (!nearest) return;

    odpMarkers[nearest.id].setIcon(odpNearIcon).openPopup();

    nearestLine = L.polyline([[defaultLat, defaultLng], [nearest.lat, nearest.lng]], {
        color: '#16a34a', weight: 2, dashArray: '6,6', opacity: 0.8
    }).addTo(map);

    map.fitBounds([[defaultLat, defaultLng], [nearest.lat, nearest.lng]], { padding: [50, 50] });

    const dist = minDist < 1 ? (minDist * 1000).toFixed(0) + ' m' : minDist.toFixed(2) + ' km';
    document.getElementById('nearest-odp-name').textContent = nearest.name;
    document.getElementById('nearest-odp-dist').textContent = dist;
    document.getElementById('nearest-odp-badge').classList.remove('hidden');
}
</script>

@if($pIsPppoe && $p?->pppoe_username)
<script>
// Cek status PPPoE (online/offline) di MikroTik saat halaman dibuka.
(function () {
    const el = document.getElementById('pppoe-live-status');
    if (!el) return;
    fetch('{{ route('installation-tickets.pppoe-status', $ticket) }}', { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
        .then(r => r.json())
        .then(d => {
            // Isi nama NAS pada baris "MikroTik Device" bila via RADIUS. Jika tak ada NAS
            // live (offline) & sudah ada teks (nama device use_radius) → biarkan, jangan timpa.
            const nasEl = document.getElementById('radius-nas-name');
            if (nasEl) {
                const live = d.nas || d.nas_ip;
                if (live) { nasEl.textContent = live; nasEl.className = 'text-gray-700'; }
                else if (!nasEl.textContent || nasEl.textContent === 'NAS…') nasEl.textContent = d.online ? '—' : 'tidak aktif';
            }
            // Badge status. Sumber RADIUS → labeli "(RADIUS)" supaya jelas.
            const src = d.source === 'radius' ? ' (RADIUS)' : '';
            if (!d.available) {
                el.className = 'inline-flex items-center gap-1.5 px-2 py-0.5 text-[11px] font-medium rounded-full bg-gray-100 text-gray-500';
                el.innerHTML = '<i class="fas fa-question-circle text-[9px]"></i> Tidak terdaftar';
                return;
            }
            if (d.online) {
                el.className = 'inline-flex items-center gap-1.5 px-2 py-0.5 text-[11px] font-medium rounded-full bg-green-100 text-green-700';
                el.innerHTML = '<i class="fas fa-circle text-[8px]"></i> Online' + src + (d.uptime ? ' · ' + d.uptime : '') + (d.address ? ' · ' + d.address : '');
            } else {
                el.className = 'inline-flex items-center gap-1.5 px-2 py-0.5 text-[11px] font-medium rounded-full bg-red-100 text-red-700';
                el.innerHTML = '<i class="fas fa-circle text-[8px]"></i> Offline' + src + (d.last_logged_out ? ' · terakhir ' + d.last_logged_out : '');
            }
        })
        .catch(() => {
            el.className = 'inline-flex items-center gap-1.5 px-2 py-0.5 text-[11px] font-medium rounded-full bg-gray-100 text-gray-500';
            el.innerHTML = '<i class="fas fa-triangle-exclamation text-[9px]"></i> Gagal cek status';
        });
})();
</script>
@endif
@endsection
