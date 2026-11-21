@extends('layouts.reseller-portal')
@section('title', 'Tiket ' . $ticket->ticket_number)
@section('header', 'Detail Tiket')

@section('content')
@php
    $c        = $ticket->customer;
    $teknisiR = ($ticket->type === 'gangguan') ? $r->teknisi()->where('is_active', true)->orderBy('name')->get(['users.id', 'users.name']) : collect();
    $fotoFields = [
        'photo_progress_1' => ['label' => 'Jalur FO Pelanggan', 'icon' => 'fa-route',        'bg' => '#eff6ff', 'color' => '#2563eb'],
        'photo_modem'      => ['label' => 'Modem/ONT',          'icon' => 'fa-wifi',         'bg' => '#f0fdf4', 'color' => '#16a34a'],
        'photo_odp'        => ['label' => 'ODP',                'icon' => 'fa-code-branch',  'bg' => '#dcfce7', 'color' => '#22c55e'],
        'photo_fo_power'   => ['label' => 'FO/Power',           'icon' => 'fa-bolt',         'bg' => '#fffbeb', 'color' => '#d97706'],
        'photo_speedtest'  => ['label' => 'Speedtest',          'icon' => 'fa-gauge-high',   'bg' => '#f5f3ff', 'color' => '#7c3aed'],
        'photo_progress_2' => ['label' => 'Progress Tambahan',  'icon' => 'fa-camera',       'bg' => '#fef2f2', 'color' => '#dc2626'],
    ];
@endphp
<div class="space-y-5">

    {{-- Header --}}
    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            @if($ticket->type === 'gangguan')
            <a href="{{ route('reseller.tickets.complaint') }}" class="text-sm text-blue-600 hover:underline">
                <i class="fas fa-arrow-left mr-1"></i> Kembali ke Tiket Gangguan
            </a>
            @elseif($ticket->type === 'pemasangan')
            <a href="{{ route('reseller.installation.index') }}" class="text-sm text-blue-600 hover:underline">
                <i class="fas fa-arrow-left mr-1"></i> Kembali ke Tiket Pemasangan
            </a>
            @else
            <a href="{{ route('reseller.tickets') }}" class="text-sm text-blue-600 hover:underline">
                <i class="fas fa-arrow-left mr-1"></i> Kembali ke Daftar Tiket
            </a>
            @endif
            <h1 class="text-2xl font-bold text-gray-800 mt-2">{{ $ticket->ticket_number }}</h1>
            <p class="text-gray-500 text-sm mt-1">{{ $ticket->title }}</p>
        </div>
        <div class="flex items-center gap-2 flex-wrap">
            @if($ticket->type === 'pemasangan')
                <span class="inline-block px-3 py-1 text-xs font-semibold rounded-full bg-blue-100 text-blue-700"><i class="fas fa-screwdriver-wrench mr-1"></i> Pemasangan</span>
            @elseif($ticket->type === 'gangguan')
                <span class="inline-block px-3 py-1 text-xs font-semibold rounded-full bg-amber-100 text-amber-700"><i class="fas fa-triangle-exclamation mr-1"></i> Gangguan</span>
            @endif
            <span class="inline-block px-3 py-1 text-xs font-semibold rounded-full {{ $ticket->status_color }}">{{ ucfirst(str_replace('_',' ',$ticket->status)) }}</span>
            <span class="inline-block px-3 py-1 text-xs font-semibold rounded-full {{ $ticket->priority_color }}">{{ ucfirst($ticket->priority) }}</span>
            @if($ticket->type === 'gangguan' && $ticket->status !== 'closed' && ($canManage ?? false))
            <button type="button" onclick="document.getElementById('modal-update-tiket').classList.remove('hidden')"
                    class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-blue-600 text-white text-xs font-semibold rounded-lg hover:bg-blue-700 transition-colors">
                <i class="fas fa-pen"></i> Update Tiket
            </button>
            @endif
            @if($ticket->type === 'gangguan' && in_array($ticket->status, ['resolved']) && !$ticket->closed_at && ($canManage ?? false))
            <form method="POST" action="{{ route('reseller.tickets.close', $ticket) }}"
                  onsubmit="return confirm('Tutup tiket ini sebagai selesai?')">
                @csrf
                <button type="submit"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-emerald-600 text-white text-xs font-semibold rounded-lg hover:bg-emerald-700 transition-colors">
                    <i class="fas fa-flag-checkered"></i> Tutup Tiket
                </button>
            </form>
            @endif
        </div>
    </div>

    @if(session('success'))<div class="bg-green-50 border border-green-200 text-green-700 px-4 py-2.5 rounded-xl text-sm">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="bg-red-50 border border-red-200 text-red-700 px-4 py-2.5 rounded-xl text-sm">{{ session('error') }}</div>@endif

    {{-- Judul & Deskripsi --}}
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm">
        <div class="px-5 py-3.5 border-b border-gray-100">
            <h2 class="text-base font-bold text-gray-800">{{ $ticket->title }}</h2>
            <div class="flex flex-wrap gap-2 mt-1">
                @if($ticket->complaintType)
                <span class="text-xs text-gray-500">Jenis Gangguan: <span class="font-medium text-gray-700">{{ $ticket->complaintType->name }}</span></span>
                @endif
                @if($ticket->repairTypes->isNotEmpty())
                <span class="text-xs text-gray-500">Jenis Perbaikan: <span class="font-medium text-gray-700">{{ $ticket->repairTypes->pluck('name')->join(', ') }}</span></span>
                @elseif($ticket->repairType)
                <span class="text-xs text-gray-500">Jenis Perbaikan: <span class="font-medium text-gray-700">{{ $ticket->repairType->name }}</span></span>
                @endif
            </div>
        </div>
        <div class="px-5 py-4 text-sm text-gray-700 whitespace-pre-line">{{ $ticket->description ?: '—' }}</div>
        <div class="px-5 py-2.5 border-t border-gray-100 text-xs text-gray-400 flex flex-wrap gap-3">
            <span><i class="fas fa-calendar-plus mr-1"></i> Dibuat: {{ $ticket->created_at->format('d M Y H:i') }}@if($ticket->createdBy) oleh <span class="text-gray-600">{{ $ticket->createdBy->name }}</span>@endif</span>
            @if($ticket->closed_at)
            <span><i class="fas fa-flag-checkered mr-1 text-emerald-500"></i> Selesai: <span class="text-emerald-700">{{ $ticket->closed_at->format('d M Y H:i') }}</span></span>
            @elseif($ticket->resolved_at)
            <span><i class="fas fa-check mr-1 text-blue-500"></i> Resolved: {{ $ticket->resolved_at->format('d M Y H:i') }}</span>
            @endif
        </div>
    </div>

    @if($c)
    {{-- Row 1: Data Pelanggan + Alamat & Lokasi --}}
    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">

        {{-- Data Pelanggan --}}
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm">
            <div class="px-5 py-3.5 border-b border-gray-100">
                <h3 class="text-sm font-semibold text-gray-800"><i class="fas fa-user mr-2 text-blue-500"></i>Data Pelanggan</h3>
            </div>
            <div class="px-5 py-4 space-y-3 text-sm">
                <div class="flex justify-between">
                    <span class="text-gray-500">ID Pelanggan</span>
                    <span class="font-mono text-gray-700">{{ $c->customer_id }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-gray-500">Nama</span>
                    <span class="font-medium text-gray-800">{{ $c->name }}</span>
                </div>
                @if($c->phone)
                <div class="flex justify-between">
                    <span class="text-gray-500">Telepon</span>
                    <span class="text-gray-700">{{ $c->phone }}</span>
                </div>
                @endif
                @if($c->whatsapp)
                <div class="flex justify-between items-center">
                    <span class="text-gray-500">WhatsApp</span>
                    <a href="https://wa.me/{{ preg_replace('/^0/', '62', preg_replace('/\D/', '', $c->whatsapp)) }}" target="_blank"
                       class="text-green-600 hover:underline text-sm">
                        <i class="fab fa-whatsapp mr-1"></i>{{ $c->whatsapp }}
                    </a>
                </div>
                @endif
                @if($c->email)
                <div class="flex justify-between">
                    <span class="text-gray-500">Email</span>
                    <span class="text-gray-700">{{ $c->email }}</span>
                </div>
                @endif
                @if($c->package)
                <div class="flex justify-between">
                    <span class="text-gray-500">Paket</span>
                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-blue-50 text-blue-700">{{ $c->package->name }}</span>
                </div>
                @endif
                @if($c->status)
                <div class="flex justify-between">
                    <span class="text-gray-500">Status Pelanggan</span>
                    @php
                        $statusCls = match($c->status) {
                            'active'          => 'bg-emerald-100 text-emerald-700',
                            'inactive'        => 'bg-gray-100 text-gray-600',
                            'off_sementara'   => 'bg-amber-100 text-amber-700',
                            'temporarily_off' => 'bg-orange-100 text-orange-700',
                            default           => 'bg-gray-100 text-gray-600',
                        };
                    @endphp
                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium {{ $statusCls }}">{{ ucfirst(str_replace('_',' ',$c->status)) }}</span>
                </div>
                @endif
                @if($c->join_date)
                <div class="flex justify-between">
                    <span class="text-gray-500">Tgl. Bergabung</span>
                    <span class="text-gray-700">{{ \Carbon\Carbon::parse($c->join_date)->format('d M Y') }}</span>
                </div>
                @endif
            </div>
        </div>

        {{-- Alamat & Lokasi --}}
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm">
            <div class="px-5 py-3.5 border-b border-gray-100">
                <h3 class="text-sm font-semibold text-gray-800"><i class="fas fa-map-marker-alt mr-2 text-red-500"></i>Alamat &amp; Lokasi</h3>
            </div>
            <div class="px-5 py-4 space-y-3 text-sm">
                @if($c->address)
                <div>
                    <span class="text-gray-500 block mb-1">Alamat</span>
                    <span class="text-gray-700 whitespace-pre-line">{{ $c->address }}</span>
                </div>
                @endif
                @if($c->installation_address && $c->installation_address !== $c->address)
                <div>
                    <span class="text-gray-500 block mb-1">Alamat Pemasangan</span>
                    <span class="text-gray-700 whitespace-pre-line">{{ $c->installation_address }}</span>
                </div>
                @endif
                @if($c->zone)
                <div class="flex justify-between">
                    <span class="text-gray-500">Zona</span>
                    <span class="text-gray-700">{{ $c->zone->name }}</span>
                </div>
                @endif
                @if($c->odp)
                <div class="flex justify-between">
                    <span class="text-gray-500">ODP</span>
                    <span class="text-gray-700">{{ $c->odp->name }}</span>
                </div>
                @if($c->odp->address)
                <div>
                    <span class="text-gray-500 block mb-1">Alamat ODP</span>
                    <span class="text-gray-600 text-xs">{{ $c->odp->address }}</span>
                </div>
                @endif
                @endif
                @if($c->latitude && $c->longitude)
                <div class="flex justify-between items-center">
                    <span class="text-gray-500">Koordinat</span>
                    <a href="https://maps.google.com/?q={{ $c->latitude }},{{ $c->longitude }}" target="_blank"
                       class="text-blue-600 hover:underline text-xs">
                        <i class="fas fa-map-pin mr-1"></i>{{ number_format($c->latitude,5) }}, {{ number_format($c->longitude,5) }}
                    </a>
                </div>
                @endif
                @if($c->photo_house)
                <div class="pt-1">
                    <button type="button"
                            onclick="openPhoto('{{ asset('storage/' . $c->photo_house) }}', 'Foto Rumah Pelanggan')"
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
                </div>
                @endif
                @if($c->ktp_photo)
                <div class="pt-1">
                    <button type="button"
                            onclick="openPhoto('{{ asset('storage/' . $c->ktp_photo) }}', 'Foto KTP Pelanggan')"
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
                </div>
                @endif
            </div>
        </div>

    </div>

    {{-- Row 2: Data Teknis + Foto Lapangan --}}
    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">

        {{-- Data Teknis --}}
        @php
            $cConn     = $c->connection_type;
            $cIsStatic = $cConn === 'static' || (empty($c->pppoe_username) && !empty($c->ip_address));
            $cIsPppoe  = !$cIsStatic && ($cConn === 'pppoe' || !empty($c->pppoe_username));
        @endphp
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm" x-data="{ showPass: false }">
            <div class="px-5 py-3.5 border-b border-gray-100 flex items-center justify-between flex-wrap gap-2">
                <h3 class="text-sm font-semibold text-gray-800"><i class="fas fa-network-wired mr-2 text-teal-500"></i>Data Teknis</h3>
                @if ($cIsStatic)
                <span class="inline-flex items-center gap-1 px-2 py-0.5 text-[10px] font-medium rounded-full bg-purple-100 text-purple-700">
                    <i class="fas fa-fingerprint text-[9px]"></i> Static IP
                </span>
                @elseif ($cIsPppoe)
                <span class="inline-flex items-center gap-1 px-2 py-0.5 text-[10px] font-medium rounded-full bg-blue-100 text-blue-700">
                    <i class="fas fa-key text-[9px]"></i> PPPoE
                </span>
                @endif
            </div>
            <div class="px-5 py-4 space-y-3 text-sm">
                @php
                    $hasTechData = $c->pppoe_username || $c->pppoe_password || $c->ip_address || $c->oltDevice || $c->mikrotikDevice
                                || $c->olt_port || $c->olt_ont_id || $c->olt_sn || $c->modem_sn || $c->mac_address
                                || $c->netmask || $c->gateway || $c->dns;
                @endphp
                @if(!$hasTechData)
                <div class="text-xs text-gray-400 py-3 text-center">Belum ada data teknis tercatat.</div>
                @endif

                {{-- Block Static IP --}}
                @if ($cIsStatic)
                <div class="bg-purple-50/40 border border-purple-100 rounded-lg p-2.5 space-y-1.5">
                    <p class="text-[11px] font-semibold text-purple-600 uppercase tracking-wide mb-1"><i class="fas fa-fingerprint mr-1"></i> Konfigurasi Static IP</p>
                    <div class="flex justify-between text-xs">
                        <span class="text-gray-500">IP Address</span>
                        <span class="font-mono text-purple-700 font-semibold">{{ $c->ip_address ?? '—' }}</span>
                    </div>
                    <div class="flex justify-between text-xs">
                        <span class="text-gray-500">Netmask</span>
                        <span class="font-mono text-gray-700">{{ $c->netmask ?? '—' }}</span>
                    </div>
                    <div class="flex justify-between text-xs">
                        <span class="text-gray-500">Gateway</span>
                        <span class="font-mono text-gray-700">{{ $c->gateway ?? '—' }}</span>
                    </div>
                    <div class="flex justify-between text-xs">
                        <span class="text-gray-500">DNS</span>
                        <span class="font-mono text-gray-700 text-right break-all">{{ $c->dns ?? '—' }}</span>
                    </div>
                </div>
                @endif

                @if($cIsPppoe && $c->pppoe_username)
                <div class="flex justify-between items-center">
                    <span class="text-gray-500">PPPoE Username</span>
                    <span class="font-mono text-gray-700 text-xs">{{ $c->pppoe_username }}</span>
                </div>
                @endif
                @if($cIsPppoe && $c->pppoe_password)
                <div class="flex justify-between items-center">
                    <span class="text-gray-500">PPPoE Password</span>
                    <div class="flex items-center gap-1.5">
                        <span class="font-mono text-gray-700 text-xs" x-text="showPass ? '{{ $c->pppoe_password }}' : '••••••••'"></span>
                        <button type="button" @click="showPass = !showPass" class="text-gray-400 hover:text-gray-600 text-xs">
                            <i :class="showPass ? 'fas fa-eye-slash' : 'fas fa-eye'"></i>
                        </button>
                    </div>
                </div>
                @endif
                @if($cIsPppoe && $c->ip_address)
                <div class="flex justify-between">
                    <span class="text-gray-500">IP Statis</span>
                    <span class="font-mono text-gray-700 text-xs">{{ $c->ip_address }}</span>
                </div>
                @endif
                @if($c->mac_address)
                <div class="flex justify-between">
                    <span class="text-gray-500">MAC Address</span>
                    <span class="font-mono text-gray-700 text-xs">{{ $c->mac_address }}</span>
                </div>
                @endif
                @if($c->mikrotikDevice)
                <div class="flex justify-between">
                    <span class="text-gray-500">Mikrotik Router</span>
                    <span class="text-gray-700">{{ $c->mikrotikDevice->name }}</span>
                </div>
                @endif
                @if($c->oltDevice)
                <div class="flex justify-between">
                    <span class="text-gray-500">OLT Device</span>
                    <span class="text-gray-700">{{ $c->oltDevice->name }}</span>
                </div>
                @endif
                @if($c->olt_port)
                <div class="flex justify-between">
                    <span class="text-gray-500">OLT Port</span>
                    <span class="font-mono text-gray-700 text-xs">{{ $c->olt_port }}</span>
                </div>
                @endif
                @if($c->olt_ont_id)
                <div class="flex justify-between">
                    <span class="text-gray-500">ONT ID</span>
                    <span class="font-mono text-gray-700 text-xs">{{ $c->olt_ont_id }}</span>
                </div>
                @endif
                @if($c->olt_sn)
                <div class="flex justify-between">
                    <span class="text-gray-500">ONT SN</span>
                    <span class="font-mono text-gray-700 text-xs">{{ $c->olt_sn }}</span>
                </div>
                @endif
                @if($c->modem_sn)
                <div class="flex justify-between">
                    <span class="text-gray-500">Modem SN</span>
                    <span class="font-mono text-gray-700 text-xs">{{ $c->modem_sn }}</span>
                </div>
                @endif
            </div>
        </div>

        {{-- Foto Lapangan dari Tiket --}}
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm">
            <div class="px-5 py-3.5 border-b border-gray-100">
                <h3 class="text-sm font-semibold text-gray-800"><i class="fas fa-camera mr-2 text-purple-500"></i>Foto Lapangan</h3>
                <p class="text-xs text-gray-400 mt-0.5">Foto yang diupload teknisi saat di lokasi</p>
            </div>
            <div class="px-5 py-4 space-y-2.5">
                @php $anyFieldPhoto = false; @endphp
                @foreach($fotoFields as $field => $meta)
                @if($ticket->$field)
                @php $anyFieldPhoto = true; @endphp
                <button type="button"
                        onclick="openPhoto('{{ asset('storage/' . $ticket->$field) }}', '{{ $meta['label'] }}')"
                        class="w-full flex items-center gap-3 px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl transition-colors text-left hover:bg-gray-100">
                    <div class="w-9 h-9 rounded-lg flex items-center justify-center shrink-0" style="background:{{ $meta['bg'] }}">
                        <i class="fas {{ $meta['icon'] }} text-sm" style="color:{{ $meta['color'] }}"></i>
                    </div>
                    <div class="flex-1 min-w-0">
                        <p class="text-sm font-medium text-gray-800">{{ $meta['label'] }}</p>
                        <p class="text-xs text-gray-400">Klik untuk lihat foto</p>
                    </div>
                    <i class="fas fa-eye text-gray-400 text-sm shrink-0"></i>
                </button>
                @endif
                @endforeach
                @if(!$anyFieldPhoto)
                <div class="py-6 text-center">
                    <i class="fas fa-camera text-3xl text-gray-200 mb-2 block"></i>
                    <p class="text-xs text-gray-400">Belum ada foto lapangan diupload.</p>
                </div>
                @endif
            </div>
        </div>

    </div>

    {{-- Status Live: PPPoE + GPON + TR069 --}}
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm" id="live-status-card">
        <div class="px-5 py-3.5 border-b border-gray-100 flex items-center justify-between flex-wrap gap-2">
            <div>
                <h3 class="text-sm font-semibold text-gray-800"><i class="fas fa-satellite-dish mr-2 text-cyan-500"></i>Status Live</h3>
                <p class="text-xs text-gray-400 mt-0.5">Data realtime dari Mikrotik, OLT &amp; GenieACS</p>
            </div>
            <button type="button" onclick="refreshLiveStatus()" id="btn-refresh-live"
                    class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-cyan-50 text-cyan-700 border border-cyan-200 rounded-lg text-xs font-medium hover:bg-cyan-100">
                <i class="fas fa-rotate" id="icon-refresh-live"></i> <span id="label-refresh-live">Refresh</span>
            </button>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-3 gap-px bg-gray-100">

            {{-- PPPoE --}}
            <div class="bg-white p-4">
                <div class="flex items-center justify-between mb-2">
                    <h4 class="text-xs font-semibold text-gray-700 uppercase tracking-wide"><i class="fas fa-plug mr-1 text-blue-500"></i>PPPoE</h4>
                    <span id="pppoe-badge" class="px-2 py-0.5 text-[10px] font-semibold rounded-full bg-gray-100 text-gray-500">—</span>
                </div>
                <div id="pppoe-data" class="text-xs space-y-1.5">
                    <div class="text-gray-400 italic text-center py-3"><i class="fas fa-spinner fa-spin mr-1"></i> Memuat…</div>
                </div>
            </div>

            {{-- GPON --}}
            <div class="bg-white p-4">
                <div class="flex items-center justify-between mb-2">
                    <h4 class="text-xs font-semibold text-gray-700 uppercase tracking-wide"><i class="fas fa-broadcast-tower mr-1 text-emerald-500"></i>GPON / OLT</h4>
                    <span id="gpon-badge" class="px-2 py-0.5 text-[10px] font-semibold rounded-full bg-gray-100 text-gray-500">—</span>
                </div>
                <div id="gpon-data" class="text-xs space-y-1.5">
                    <div class="text-gray-400 italic text-center py-3"><i class="fas fa-spinner fa-spin mr-1"></i> Memuat…</div>
                </div>
            </div>

            {{-- TR069 --}}
            <div class="bg-white p-4">
                <div class="flex items-center justify-between mb-2">
                    <h4 class="text-xs font-semibold text-gray-700 uppercase tracking-wide"><i class="fas fa-microchip mr-1 text-purple-500"></i>TR-069 / GenieACS</h4>
                    <span id="tr069-badge" class="px-2 py-0.5 text-[10px] font-semibold rounded-full bg-gray-100 text-gray-500">—</span>
                </div>
                <div id="tr069-data" class="text-xs space-y-1.5">
                    <div class="text-gray-400 italic text-center py-3"><i class="fas fa-spinner fa-spin mr-1"></i> Memuat…</div>
                </div>
            </div>

        </div>
    </div>

    {{-- Inventaris: Perangkat terpasang + Barang dari tiket ini --}}
    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">

        {{-- Perangkat Terpasang --}}
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm">
            <div class="px-5 py-3.5 border-b border-gray-100 flex items-center justify-between">
                <h3 class="text-sm font-semibold text-gray-800"><i class="fas fa-hard-drive mr-2 text-blue-500"></i>Perangkat Terpasang</h3>
                <span class="text-xs text-gray-400">{{ $customerDevices->count() }} item</span>
            </div>
            @if($customerDevices->isEmpty())
            <div class="px-5 py-8 text-center text-sm text-gray-400">
                <i class="fas fa-box-open text-3xl mb-2 block"></i>
                Belum ada perangkat aktif tercatat.
            </div>
            @else
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                        <tr>
                            <th class="text-left px-4 py-2">Perangkat</th>
                            <th class="text-left px-4 py-2">SN</th>
                            <th class="text-left px-4 py-2">Tgl Pasang</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($customerDevices as $cd)
                        <tr class="border-t border-gray-100 hover:bg-gray-50">
                            <td class="px-4 py-2">
                                <div class="font-medium text-gray-800">{{ $cd->item?->name ?? '—' }}</div>
                                <div class="text-[11px] text-gray-500 font-mono">{{ $cd->item?->code ?? '' }}</div>
                                @if($cd->item?->category)
                                <span class="inline-block mt-0.5 px-1.5 py-0.5 rounded text-[10px] bg-gray-100 text-gray-600">{{ $cd->item->category->name }}</span>
                                @endif
                            </td>
                            <td class="px-4 py-2 font-mono text-[11px] text-gray-700">{{ $cd->sn ?: '—' }}</td>
                            <td class="px-4 py-2 text-xs text-gray-500">{{ $cd->created_at->format('d M Y') }}</td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @endif
        </div>

        {{-- Barang yang diinput pada tiket ini --}}
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm">
            <div class="px-5 py-3.5 border-b border-gray-100 flex items-center justify-between">
                <h3 class="text-sm font-semibold text-gray-800"><i class="fas fa-clipboard-check mr-2 text-emerald-500"></i>Barang dari Tiket Ini</h3>
                <span class="text-xs text-gray-400">{{ $ticketItems->count() }} item</span>
            </div>
            @if($ticketItems->isEmpty())
            <div class="px-5 py-8 text-center text-sm text-gray-400">
                <i class="fas fa-clipboard text-3xl mb-2 block"></i>
                Belum ada barang yang diinput pada tiket ini.
            </div>
            @else
            <ul class="divide-y divide-gray-100">
                @foreach($ticketItems as $ti)
                <li class="px-5 py-2.5 flex items-center justify-between text-sm">
                    <div class="min-w-0">
                        <div class="font-medium text-gray-800 truncate">{{ $ti->item?->name ?? '—' }}</div>
                        <div class="text-[11px] text-gray-500">× {{ $ti->quantity }}@if($ti->sn) · SN: <span class="font-mono">{{ $ti->sn }}</span>@endif</div>
                    </div>
                    <span class="text-[11px] text-gray-400 shrink-0 ml-3">{{ $ti->created_at->format('d M H:i') }}</span>
                </li>
                @endforeach
            </ul>
            @endif
        </div>

    </div>

    {{-- Laporan penyelesaian teknisi --}}
    @if($ticket->resolved_at)
    <div class="bg-emerald-50 rounded-xl border border-emerald-200 px-5 py-3.5 flex items-start gap-3">
        <i class="fas fa-circle-check text-emerald-600 mt-0.5"></i>
        <div class="text-sm text-emerald-900">
            <p class="font-semibold">Diselesaikan {{ $ticket->resolvedBy?->name ? 'oleh ' . $ticket->resolvedBy->name : 'teknisi' }} · {{ $ticket->resolved_at->format('d M Y, H:i') }}</p>
            @if(!$ticket->closed_at)
            <p class="text-xs text-emerald-700 mt-0.5">Cek foto, barang terpakai &amp; progress di bawah, lalu klik <strong>Tutup Tiket</strong>.</p>
            @else
            <p class="text-xs text-emerald-700 mt-0.5">Ditutup {{ $ticket->closed_at->format('d M Y, H:i') }}.</p>
            @endif
        </div>
    </div>
    @endif

    {{-- Catatan Teknisi (kalau ada) --}}
    @if($ticket->technician_notes)
    <div class="bg-amber-50 rounded-xl border border-amber-200">
        <div class="px-5 py-3 border-b border-amber-200">
            <h3 class="text-sm font-semibold text-amber-800"><i class="fas fa-clipboard-list mr-2"></i>Catatan Teknisi</h3>
        </div>
        <div class="px-5 py-4 text-sm text-amber-900 whitespace-pre-line">{{ $ticket->technician_notes }}</div>
    </div>
    @endif

    {{-- Teknisi yang ditugaskan --}}
    @if($ticket->technicians && $ticket->technicians->count())
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm">
        <div class="px-5 py-3 border-b border-gray-100 flex items-center justify-between">
            <h3 class="text-sm font-semibold text-gray-800"><i class="fas fa-screwdriver-wrench mr-2 text-blue-500"></i>Teknisi Ditugaskan</h3>
            @if($ticket->type === 'gangguan' && $ticket->status !== 'closed' && ($canManage ?? false))
            <button type="button" onclick="document.getElementById('modal-update-tiket').classList.remove('hidden')"
                    class="text-xs text-blue-600 hover:underline"><i class="fas fa-pen text-[10px] mr-1"></i>Edit</button>
            @endif
        </div>
        <div class="px-5 py-4 flex flex-wrap gap-2">
            @foreach($ticket->technicians as $tech)
            <span class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-blue-50 text-blue-700 rounded-lg text-sm border border-blue-200">
                <i class="fas fa-user text-xs"></i> {{ $tech->name }}
            </span>
            @endforeach
        </div>
    </div>
    @elseif($ticket->type === 'gangguan' && $ticket->status !== 'closed' && ($canManage ?? false))
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm">
        <div class="px-5 py-3 border-b border-gray-100 flex items-center justify-between">
            <h3 class="text-sm font-semibold text-gray-800"><i class="fas fa-screwdriver-wrench mr-2 text-blue-500"></i>Teknisi Ditugaskan</h3>
            <button type="button" onclick="document.getElementById('modal-update-tiket').classList.remove('hidden')"
                    class="text-xs text-blue-600 hover:underline"><i class="fas fa-plus text-[10px] mr-1"></i>Tugaskan</button>
        </div>
        <div class="px-5 py-4 text-sm text-gray-400 text-center py-6">Belum ada teknisi ditugaskan.</div>
    </div>
    @endif
    @endif {{-- end if customer --}}

    {{-- Progress / Timeline --}}
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm">
        <div class="px-5 py-3.5 border-b border-gray-100 flex items-center justify-between">
            <h3 class="text-sm font-semibold text-gray-800"><i class="fas fa-clock-rotate-left mr-2 text-indigo-500"></i>Progress</h3>
            <span class="text-xs text-gray-400">{{ $ticket->progresses->count() }} catatan</span>
        </div>

        {{-- Form tambah progress (kalau belum closed) --}}
        @if($ticket->status !== 'closed')
        <div class="px-5 py-3.5 border-b border-gray-100">
            <form method="POST" action="{{ route('reseller.tickets.progress', $ticket) }}">
                @csrf
                <div class="flex gap-2 items-end">
                    <div class="flex-1">
                        <label class="block text-xs font-medium text-gray-600 mb-1">Tambah Catatan Progress</label>
                        <textarea name="message" rows="2" required maxlength="1000"
                                  placeholder="Tulis update, temuan, atau koordinasi…"
                                  class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm resize-none focus:outline-none focus:ring-2 focus:ring-indigo-400">{{ old('message') }}</textarea>
                    </div>
                    <button type="submit"
                            class="px-4 py-2 bg-indigo-600 text-white text-sm font-medium rounded-lg hover:bg-indigo-700 transition-colors shrink-0">
                        <i class="fas fa-paper-plane mr-1"></i> Kirim
                    </button>
                </div>
            </form>
        </div>
        @else
        <div class="px-5 py-2.5 bg-gray-50 border-b border-gray-100 text-xs text-gray-500 text-center">
            <i class="fas fa-lock mr-1"></i> Tiket sudah ditutup — progress tidak bisa ditambah.
        </div>
        @endif

        <div class="px-5 py-4 space-y-2.5">
            @forelse($ticket->progresses->sortByDesc('created_at') as $prog)
            @php
                $cls  = match($prog->actor_type) {
                    'admin'      => 'bg-purple-50 border-purple-100',
                    'technician' => 'bg-blue-50 border-blue-100',
                    'reseller'   => 'bg-emerald-50 border-emerald-100',
                    'customer'   => 'bg-gray-50 border-gray-100',
                    default      => 'bg-gray-50 border-gray-100',
                };
                $chip = match($prog->actor_type) {
                    'admin'      => 'bg-purple-100 text-purple-700',
                    'technician' => 'bg-blue-100 text-blue-700',
                    'reseller'   => 'bg-emerald-100 text-emerald-700',
                    'customer'   => 'bg-gray-100 text-gray-700',
                    default      => 'bg-gray-100 text-gray-700',
                };
                $icon = match($prog->actor_type) {
                    'admin'      => 'fa-user-shield',
                    'technician' => 'fa-screwdriver-wrench',
                    'reseller'   => 'fa-handshake',
                    'customer'   => 'fa-user',
                    default      => 'fa-user',
                };
            @endphp
            <div class="p-3 rounded-lg border {{ $cls }}">
                <div class="flex items-center gap-2 mb-1.5 flex-wrap">
                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-medium {{ $chip }}">
                        <i class="fas {{ $icon }} text-[10px]"></i>
                        {{ $prog->actor_name ?: ucfirst($prog->actor_type) }}
                    </span>
                    <span class="text-[11px] text-gray-400">{{ $prog->created_at->format('d M Y, H:i') }} · {{ $prog->created_at->diffForHumans() }}</span>
                </div>
                <p class="text-sm text-gray-700 whitespace-pre-line">{{ $prog->message }}</p>
            </div>
            @empty
            <div class="text-sm text-gray-400 py-2 text-center">Belum ada progress.</div>
            @endforelse
        </div>
    </div>

</div>

@if($ticket->type === 'gangguan' && $ticket->status !== 'closed')
{{-- Modal Update Tiket Gangguan --}}
<div id="modal-update-tiket" class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-xl w-full max-w-md max-h-[90vh] overflow-y-auto">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100">
            <h3 class="font-semibold text-gray-800 text-lg flex items-center gap-2">
                <i class="fas fa-pen text-blue-500"></i> Update Tiket
            </h3>
            <button type="button" onclick="document.getElementById('modal-update-tiket').classList.add('hidden')"
                    class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
        </div>
        <form method="POST" action="{{ route('reseller.tickets.update', $ticket) }}" class="px-6 py-4 space-y-4">
            @csrf @method('PUT')

            {{-- Status --}}
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Status Tiket <span class="text-red-500">*</span></label>
                <select name="status" required
                        class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                    <option value="open"        @selected($ticket->status === 'open')>Open — Baru dibuka</option>
                    <option value="in_progress" @selected($ticket->status === 'in_progress')>In Progress — Sedang dikerjakan</option>
                    <option value="resolved"    @selected($ticket->status === 'resolved')>Resolved — Sudah diperbaiki</option>
                    <option value="closed"      @selected($ticket->status === 'closed')>Closed — Ditutup</option>
                </select>
            </div>

            {{-- Teknisi --}}
            @if($teknisiR->isNotEmpty())
            <div>
                <input type="hidden" name="sync_technicians" value="1">
                <label class="block text-sm font-medium text-gray-700 mb-1">Penugasan Teknisi</label>
                <div class="space-y-1.5 border border-gray-200 rounded-lg p-3 max-h-40 overflow-y-auto">
                    @foreach($teknisiR as $tech)
                    <label class="flex items-center gap-2.5 cursor-pointer">
                        <input type="checkbox" name="technician_ids[]" value="{{ $tech->id }}"
                               @checked($ticket->technicians->contains('id', $tech->id))
                               class="rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                        <span class="text-sm text-gray-700">{{ $tech->name }}</span>
                    </label>
                    @endforeach
                </div>
            </div>
            @endif

            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="document.getElementById('modal-update-tiket').classList.add('hidden')"
                        class="px-4 py-2 border border-gray-200 rounded-xl text-sm hover:bg-gray-50">Batal</button>
                <button type="submit"
                        class="px-4 py-2 bg-blue-600 text-white rounded-xl text-sm font-medium hover:bg-blue-700">
                    <i class="fas fa-save mr-1"></i> Simpan
                </button>
            </div>
        </form>
    </div>
</div>
@endif

{{-- Photo Preview Modal --}}
<div id="photoModal" style="display:none;position:fixed;inset:0;z-index:2147483647;background:rgba(0,0,0,.85);padding:20px;align-items:center;justify-content:center" onclick="if(event.target===this)closePhoto()">
    <div style="background:#111827;border-radius:14px;max-width:980px;width:100%;max-height:calc(100vh - 40px);display:flex;flex-direction:column;overflow:hidden;box-shadow:0 20px 60px rgba(0,0,0,.6);border:1px solid #374151">
        <div style="display:flex;align-items:center;gap:8px;padding:12px 16px;background:#1f2937;border-bottom:1px solid #374151;flex-shrink:0">
            <i class="fas fa-image" style="color:#60a5fa;font-size:14px"></i>
            <span id="photoTitle" style="flex:1;font-weight:600;font-size:15px;color:#f3f4f6;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"></span>
            <a id="photoNewTab" href="#" target="_blank" style="display:inline-flex;align-items:center;gap:5px;padding:7px 14px;background:#2563eb;color:#fff;border-radius:8px;font-size:13px;font-weight:500;text-decoration:none">
                <i class="fas fa-up-right-from-square text-[11px]"></i> Buka
            </a>
            <button onclick="closePhoto()" style="display:inline-flex;align-items:center;gap:5px;padding:7px 14px;background:#dc2626;color:#fff;border:none;border-radius:8px;font-size:13px;font-weight:500;cursor:pointer">
                <i class="fas fa-xmark"></i> Tutup
            </button>
        </div>
        <div style="flex:1;min-height:0;overflow:auto;display:flex;align-items:center;justify-content:center;background:#1f2937;padding:12px">
            <img id="photoImg" src="" alt="" style="max-width:100%;max-height:100%;object-fit:contain;border-radius:8px">
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
function openPhoto(url, title) {
    document.getElementById('photoTitle').textContent = title || 'Foto';
    document.getElementById('photoNewTab').href = url;
    document.getElementById('photoImg').src = url;
    document.getElementById('photoImg').alt = title || '';
    var m = document.getElementById('photoModal');
    m.style.display = 'flex';
    document.body.style.overflow = 'hidden';
}
function closePhoto() {
    document.getElementById('photoModal').style.display = 'none';
    document.getElementById('photoImg').src = '';
    document.body.style.overflow = '';
}
document.addEventListener('keydown', function(e){ if (e.key === 'Escape') closePhoto(); });

// ── Live Status (PPPoE / GPON / TR-069) ─────────────────────────────────
const LIVE_URL = @json(route('reseller.tickets.live-status', $ticket));

function _row(label, val, mono = false) {
    if (val === null || val === undefined || val === '') return '';
    return '<div class="flex justify-between gap-2"><span class="text-gray-500">'+label+'</span><span class="' + (mono ? 'font-mono ' : '') + 'text-gray-700 text-right break-all">'+val+'</span></div>';
}
function _badge(elId, text, cls) {
    const el = document.getElementById(elId);
    if (!el) return;
    el.textContent = text;
    el.className = 'px-2 py-0.5 text-[10px] font-semibold rounded-full ' + cls;
}
function _err(html) {
    return '<div class="text-amber-600 bg-amber-50 border border-amber-100 rounded px-2 py-1.5 text-[11px]"><i class="fas fa-circle-info mr-1"></i>'+html+'</div>';
}

function renderPppoe(p) {
    const box = document.getElementById('pppoe-data');
    if (!p || !p.checked) { box.innerHTML = _err('Tidak dapat memeriksa.'); _badge('pppoe-badge', '—', 'bg-gray-100 text-gray-500'); return; }
    if (p.error) {
        box.innerHTML = _err(p.error);
        _badge('pppoe-badge', 'Tidak Diketahui', 'bg-gray-100 text-gray-500');
        return;
    }
    if (p.online) {
        _badge('pppoe-badge', 'ONLINE', 'bg-emerald-100 text-emerald-700');
    } else {
        _badge('pppoe-badge', 'OFFLINE', 'bg-red-100 text-red-700');
    }
    let html = '';
    html += _row('IP Sesi',   p.ip || '—',         true);
    html += _row('Uptime',    p.uptime || '—');
    html += _row('Caller ID', p.caller_id || '—',  true);
    html += _row('Router',    p.router || '—');
    box.innerHTML = html || _err('Tidak ada sesi aktif.');
}

function renderGpon(g) {
    const box = document.getElementById('gpon-data');
    if (!g || !g.checked) { box.innerHTML = _err('Tidak dapat memeriksa.'); _badge('gpon-badge', '—', 'bg-gray-100 text-gray-500'); return; }
    if (g.error && !g.available) {
        let info = '';
        info += _row('OLT',  g.olt_name || '—');
        info += _row('Port', g.port || '—', true);
        info += _row('ONT',  g.ont_id || '—', true);
        box.innerHTML = info + _err(g.error);
        _badge('gpon-badge', 'Tidak Diketahui', 'bg-gray-100 text-gray-500');
        return;
    }
    if (g.status === 'online') _badge('gpon-badge', 'ONLINE',  'bg-emerald-100 text-emerald-700');
    else if (g.status)         _badge('gpon-badge', 'OFFLINE', 'bg-red-100 text-red-700');
    else                       _badge('gpon-badge', '—',       'bg-gray-100 text-gray-500');

    let html = '';
    html += _row('OLT',      g.olt_name || '—');
    html += _row('Port',     g.port || '—',   true);
    html += _row('ONT ID',   g.ont_id || '—', true);
    html += _row('Fase',     g.phase || '—');
    if (g.sn)       html += _row('SN',       g.sn, true);
    if (g.rx_power !== null) html += _row('RX Power', g.rx_power + ' dBm', true);
    if (g.tx_power !== null) html += _row('TX Power', g.tx_power + ' dBm', true);
    if (g.olt_rx   !== null) html += _row('OLT RX',   g.olt_rx   + ' dBm', true);
    box.innerHTML = html;
}

function renderTr069(t) {
    const box = document.getElementById('tr069-data');
    if (!t || !t.checked) { box.innerHTML = _err('Tidak dapat memeriksa.'); _badge('tr069-badge', '—', 'bg-gray-100 text-gray-500'); return; }
    if (t.error && !t.available) {
        box.innerHTML = _err(t.error);
        _badge('tr069-badge', 'Tidak Diketahui', 'bg-gray-100 text-gray-500');
        return;
    }
    if (t.online === true)  _badge('tr069-badge', 'ONLINE', 'bg-emerald-100 text-emerald-700');
    else if (t.online === false) _badge('tr069-badge', 'OFFLINE', 'bg-red-100 text-red-700');
    else                    _badge('tr069-badge', '—', 'bg-gray-100 text-gray-500');

    let html = '';
    if (t.manufacturer) html += _row('Vendor',     t.manufacturer);
    if (t.model)        html += _row('Model',      t.model);
    if (t.serial)       html += _row('Serial',     t.serial, true);
    if (t.firmware)     html += _row('Firmware',   t.firmware, true);
    if (t.ip_wan)       html += _row('IP WAN',     t.ip_wan, true);
    if (t.pppoe_ip)     html += _row('IP PPPoE',   t.pppoe_ip, true);
    if (t.rx_power)     html += _row('RX Power',   t.rx_power, true);
    if (t.ssid)         html += _row('SSID Wi-Fi', t.ssid);
    if (t.temperature)  html += _row('Suhu',       t.temperature);
    if (t.uptime)       html += _row('Uptime',     t.uptime);
    if (t.last_inform)  html += _row('Last Inform', t.last_inform);
    box.innerHTML = html || _err('Tidak ada data perangkat.');
}

function refreshLiveStatus() {
    const btn   = document.getElementById('btn-refresh-live');
    const icon  = document.getElementById('icon-refresh-live');
    const label = document.getElementById('label-refresh-live');
    if (btn) btn.disabled = true;
    if (icon) icon.classList.add('fa-spin');
    if (label) label.textContent = 'Memuat…';

    ['pppoe-data','gpon-data','tr069-data'].forEach(id => {
        document.getElementById(id).innerHTML = '<div class="text-gray-400 italic text-center py-3"><i class="fas fa-spinner fa-spin mr-1"></i> Memuat…</div>';
    });
    ['pppoe-badge','gpon-badge','tr069-badge'].forEach(id => _badge(id, '—', 'bg-gray-100 text-gray-500'));

    fetch(LIVE_URL, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
        .then(r => r.json())
        .then(d => {
            if (d.error) {
                ['pppoe-data','gpon-data','tr069-data'].forEach(id => {
                    document.getElementById(id).innerHTML = _err(d.error);
                });
                return;
            }
            renderPppoe(d.pppoe);
            renderGpon(d.gpon);
            renderTr069(d.tr069);
        })
        .catch(e => {
            ['pppoe-data','gpon-data','tr069-data'].forEach(id => {
                document.getElementById(id).innerHTML = _err('Gagal memuat status live.');
            });
        })
        .finally(() => {
            if (btn) btn.disabled = false;
            if (icon) icon.classList.remove('fa-spin');
            if (label) label.textContent = 'Refresh';
        });
}

// Auto-load saat halaman terbuka
@if($c)
document.addEventListener('DOMContentLoaded', refreshLiveStatus);
@endif
</script>
@endpush
