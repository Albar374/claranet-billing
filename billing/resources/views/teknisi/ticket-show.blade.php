@extends('layouts.staff-portal', ['portal' => 'teknisi'])
@section('title', 'Detail Tiket')
@section('header', $ticket->ticket_number)

@section('content')
@php
    $c = $ticket->customer;
    // Untuk tiket pemasangan, customer belum dibuat — pakai prospect sebagai sumber data utama.
    $p = $ticket->prospect ?? null;
    // Entity = sumber data yang tersedia: customer kalau ada, prospect kalau pemasangan.
    $entity = $c ?? $p;
    // Helpers untuk field yang nama atributnya beda antara customer & prospect
    $entityHasField = fn ($custField, $prosField = null) => ($c && $c->$custField) || ($p && $p->{$prosField ?? $custField});
    // Foto rumah: customer.photo_house (public) atau prospect.house_photo (private via accessor URL)
    $houseUrl = null;
    if ($c?->photo_house) {
        $houseUrl = '/storage/' . $c->photo_house;
    } elseif ($p?->house_photo) {
        $houseUrl = $p->house_photo_url; // accessor return /secure-file/...
    }
    // Foto KTP — untuk pemasangan dari prospect.id_card_photo, untuk customer dari customer.ktp_photo
    $ktpUrl = null;
    if ($p?->id_card_photo) {
        $ktpUrl = $p->id_card_photo_url;
    } elseif ($c?->ktp_photo) {
        $ktpUrl = url('secure-file/' . $c->ktp_photo);
    }
    $fotoFields = [
        'photo_progress_1' => ['label' => 'Jalur FO Pelanggan', 'icon' => 'fa-route',        'bg' => '#eff6ff', 'color' => '#2563eb'],
        'photo_modem'      => ['label' => 'Modem/ONT',          'icon' => 'fa-wifi',         'bg' => '#f0fdf4', 'color' => '#16a34a'],
        'photo_odp'        => ['label' => 'ODP',                'icon' => 'fa-code-branch',  'bg' => '#dcfce7', 'color' => '#22c55e'],
        'photo_fo_power'   => ['label' => 'FO/Power',           'icon' => 'fa-bolt',         'bg' => '#fffbeb', 'color' => '#d97706'],
        'photo_speedtest'  => ['label' => 'Speedtest',          'icon' => 'fa-gauge-high',   'bg' => '#f5f3ff', 'color' => '#7c3aed'],
    ];
    $isClosed   = $ticket->status === 'closed';
    $isResolved = $ticket->resolved_at !== null; // teknisi sudah menandai selesai, menunggu admin tutup
    // Tiket milik mitra (reseller): yang menutup tiket adalah mitra, bukan admin ISP.
    $closerLabel = $ticket->reseller_id ? 'mitra' : 'admin';
    $photoKeys  = array_keys($fotoFields);
    $isGangguan = $ticket->type === 'gangguan';
    // Foto lapangan tiket WAJIB hanya untuk PEMASANGAN. Untuk gangguan tidak wajib.
    $missingPhotos = collect($fotoFields)->filter(fn($m, $f) => empty($ticket->$f))->pluck('label');
    $hasAllPhotos  = $missingPhotos->isEmpty();
    // Untuk GANGGUAN: yang wajib adalah foto data lapangan PELANGGAN (Speedtest & Power FO),
    // diperbarui lewat kartu "Update Foto Data Lapangan Pelanggan".
    $custPhotoLabels   = ['photo_speedtest' => 'Speedtest', 'photo_fo_power' => 'Power FO'];
    $missingCustPhotos = ($isGangguan && $ticket->customer)
        ? collect($custPhotoLabels)->filter(fn($lbl, $f) => empty($ticket->customer->$f))->values()
        : collect();
    $canResolve  = false;
    $resolveReason = null;
    if (!$isClosed && !$isResolved) {
        if (!$isGangguan && !$hasAllPhotos) {
            $resolveReason = 'Upload SEMUA foto lapangan dulu (kurang: ' . $missingPhotos->implode(', ') . ')';
        } elseif ($isGangguan && $ticket->customer_id && $missingCustPhotos->isNotEmpty()) {
            $resolveReason = 'Update foto pelanggan dulu (kurang: ' . $missingCustPhotos->implode(', ') . ')';
        } elseif ($isGangguan && empty($ticket->complaint_type_id)) {
            $resolveReason = 'Tentukan jenis gangguan terlebih dahulu';
        } elseif ($ticket->type === 'pemasangan' && ($ticket->customer_id || $ticket->prospect_id) && $ticketItems->count() === 0) {
            $resolveReason = 'Input minimal 1 Barang Terpasang terlebih dahulu';
        } elseif ($ticket->type === 'pemasangan' && $ticket->technician_rx === null) {
            $resolveReason = 'Isi Redaman (dBm) di kartu Foto Lapangan terlebih dahulu';
        } else {
            $canResolve = true;
        }
    }
@endphp
<div class="space-y-4" x-data="photoModal()">

    @if(session('success'))
    <div class="px-4 py-2.5 bg-green-50 border border-green-200 text-green-700 text-sm rounded-xl">{{ session('success') }}</div>
    @endif
    @if(session('error'))
    <div class="px-4 py-2.5 bg-red-50 border border-red-200 text-red-700 text-sm rounded-xl">{{ session('error') }}</div>
    @endif

    {{-- Info bar --}}
    <div class="flex items-center justify-between flex-wrap gap-3">
        <div class="flex items-center gap-2 flex-wrap">
            <span class="font-mono text-xs font-bold text-gray-700 bg-gray-100 px-2.5 py-1 rounded-lg">{{ $ticket->ticket_number }}</span>
            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium {{ $ticket->status_color }}">{{ ucfirst($ticket->status) }}</span>
            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium {{ $ticket->priority_color }}">{{ ucfirst($ticket->priority) }}</span>
            <span class="text-xs text-gray-400">{{ ucfirst($ticket->type) }} · Dibuat {{ $ticket->created_at->format('d M Y, H:i') }}</span>
        </div>
        <div class="flex items-center gap-2">
            @if ($ticket->reseller_id && $ticket->status === 'open' && !$isResolved && \Illuminate\Support\Facades\Route::has('teknisi.tickets.start'))
            <form method="POST" action="{{ route('teknisi.tickets.start', $ticket->id) . ($companyQuery ?? '') }}"
                  onsubmit="return confirm('Mulai kerjakan tiket ini? Mitra akan mendapat notifikasi.')">
                @csrf
                <button type="submit"
                        class="inline-flex items-center gap-1.5 px-3 py-2 bg-blue-600 text-white text-xs font-medium rounded-lg hover:bg-blue-700 transition-colors">
                    <i class="fas fa-person-walking-arrow-right"></i> Mulai Kerjakan
                </button>
            </form>
            @endif
            @if (!$isClosed && !$isResolved)
            <div class="relative group">
                @if ($canResolve)
                <form id="selesaikan" method="POST" action="{{ route('teknisi.tickets.close', $ticket->id) . ($companyQuery ?? '') }}"
                      onsubmit="return confirm('Tandai tiket ini sebagai selesai? Setelah ini, {{ $closerLabel }} yang akan menutup tiket.')">
                    @csrf
                    <button type="submit"
                            class="inline-flex items-center gap-1.5 px-3 py-2 bg-green-600 text-white text-xs font-medium rounded-lg hover:bg-green-700 transition-colors">
                        <i class="fas fa-check-circle"></i> Tandai Selesai
                    </button>
                </form>
                @else
                <button type="button" disabled
                        class="inline-flex items-center gap-1.5 px-3 py-2 bg-gray-100 text-gray-400 text-xs font-medium rounded-lg cursor-not-allowed">
                    <i class="fas fa-check-circle"></i> Tandai Selesai
                </button>
                <div class="absolute bottom-full right-0 mb-2 hidden group-hover:block z-10 bg-gray-800 text-white text-xs px-2.5 py-1.5 rounded-lg shadow-lg whitespace-nowrap pointer-events-none">
                    {{ $resolveReason }}
                    <div class="absolute top-full right-3 border-4 border-transparent border-t-gray-800"></div>
                </div>
                @endif
            </div>
            @elseif ($isResolved && !$isClosed)
            <span class="inline-flex items-center gap-1.5 px-3 py-2 bg-amber-50 text-amber-700 text-xs font-medium rounded-lg border border-amber-200">
                <i class="fas fa-hourglass-half"></i> Menunggu {{ $closerLabel }} menutup tiket
            </span>
            @elseif ($isClosed)
            <span class="inline-flex items-center gap-1.5 px-3 py-2 bg-green-50 text-green-700 text-xs font-medium rounded-lg border border-green-200">
                <i class="fas fa-check-double"></i> Tiket sudah ditutup
            </span>
            @endif
            <a href="{{ $ticket->type === 'pemasangan' ? route('teknisi.tickets.installation') : route('teknisi.tickets.complaint') }}"
               class="inline-flex items-center gap-1.5 px-3 py-2 bg-white border border-gray-200 text-gray-600 text-xs font-medium rounded-lg hover:bg-gray-50 transition-colors">
                <i class="fas fa-arrow-left"></i> Kembali
            </a>
        </div>
    </div>

    @includeIf('features.dispatch.tech-status', ['ticket' => $ticket, 'companyQuery' => $companyQuery ?? '']) {{-- SMART DISPATCH: Berangkat / Tiba --}}

    {{-- Judul & Deskripsi --}}
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm">
        <div class="px-5 py-3.5 border-b border-gray-100">
            <h2 class="text-base font-bold text-gray-800">{{ $ticket->title }}</h2>
            <div class="flex flex-wrap gap-2 mt-1">
                @if ($ticket->complaintType)
                <span class="text-xs text-gray-500">Jenis Gangguan: <span class="font-medium text-gray-700">{{ $ticket->complaintType->name }}</span></span>
                @endif
                @if ($ticket->repairTypes->isNotEmpty())
                <span class="text-xs text-gray-500">Jenis Perbaikan: <span class="font-medium text-gray-700">{{ $ticket->repairTypes->pluck('name')->join(', ') }}</span></span>
                @elseif ($ticket->repairType)
                <span class="text-xs text-gray-500">Jenis Perbaikan: <span class="font-medium text-gray-700">{{ $ticket->repairType->name }}</span></span>
                @endif
            </div>
        </div>
        <div class="px-5 py-4 text-sm text-gray-700 whitespace-pre-line">{{ $ticket->description ?: '—' }}</div>
    </div>

    @if ($entity)
    @php
        $entityName    = $entity->name ?? '—';
        $entityWa      = $entity->whatsapp ?? null;
        $entityEmail   = $entity->email ?? null;
        $entityIdCard  = $entity->id_card ?? null;
        $entityAddress = $entity->address ?? null;
        $entityLat     = $entity->latitude ?? null;
        $entityLng     = $entity->longitude ?? null;
        // Link share UTAMA = link Google Maps asli yg di-paste (maps_url), fallback koordinat.
        $entityMapsUrl = $entity->maps_share_url ?? null;
        $entityZone    = $entity->zone ?? null;
        $entityOdp     = $entity->odp ?? null;
        $entityPackage = $entity->package ?? null;
        $entityCustId  = $c?->customer_id ?? $p?->suggested_customer_id ?? null;
        // Tagging Pemasangan: untuk prospect tidak ada customer_id resmi (pakai suggested)
    @endphp
    {{-- Data Pelanggan + Alamat & Lokasi --}}
    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">

        {{-- Data Pelanggan --}}
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm">
            <div class="px-5 py-3.5 border-b border-gray-100 flex items-center justify-between gap-2 flex-wrap">
                <h3 class="text-sm font-semibold text-gray-800"><i class="fas fa-user mr-2 text-blue-500"></i>{{ $p && !$c ? 'Data Calon Pelanggan' : 'Data Pelanggan' }}</h3>
                <div class="flex items-center gap-2 flex-wrap">
                    @if ($p && !$c)
                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-medium bg-indigo-100 text-indigo-700">Prospect</span>
                    @endif
                    @if ($c)
                    {{-- Status pelanggan: Aktif / Isolir / Off Permanen / Off Sementara --}}
                    @php
                        if ($c->status === 'inactive')          { $stLabel='Off Permanen';  $stClass='bg-gray-200 text-gray-700';    $stIcon='fa-power-off'; }
                        elseif ($c->status === 'off_sementara') { $stLabel='Off Sementara'; $stClass='bg-orange-100 text-orange-700'; $stIcon='fa-pause'; }
                        elseif ($c->service_status === 'isolir'){ $stLabel='Isolir';        $stClass='bg-red-100 text-red-700';      $stIcon='fa-ban'; }
                        else                                    { $stLabel='Aktif';         $stClass='bg-green-100 text-green-700';  $stIcon='fa-circle-check'; }
                    @endphp
                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-semibold {{ $stClass }}"><i class="fas {{ $stIcon }} text-[9px]"></i> {{ $stLabel }}</span>
                    @if ($isGangguan)
                    <button type="button" onclick="document.getElementById('riwayat-tiket-modal').classList.remove('hidden')"
                            class="inline-flex items-center gap-1 px-2 py-0.5 rounded-lg text-[10px] font-medium bg-blue-50 text-blue-600 border border-blue-200 hover:bg-blue-100">
                        <i class="fas fa-clock-rotate-left text-[9px]"></i> Riwayat Tiket
                    </button>
                    @endif
                    @endif
                </div>
            </div>
            <div class="px-5 py-4 space-y-3 text-sm">
                @if ($entityCustId)
                <div class="flex justify-between gap-2">
                    <span class="text-gray-500">ID Pelanggan</span>
                    <span class="font-mono text-gray-700">{{ $entityCustId }}</span>
                </div>
                @endif
                <div class="flex justify-between gap-2">
                    <span class="text-gray-500">Nama</span>
                    <span class="font-medium text-gray-800 text-right">{{ $entityName }}</span>
                </div>
                @if ($entityWa)
                <div class="flex justify-between items-center gap-2">
                    <span class="text-gray-500">WhatsApp</span>
                    <a href="https://wa.me/{{ preg_replace('/\D/', '', $entityWa) }}" target="_blank" class="text-green-600 hover:underline font-mono text-xs">
                        <i class="fab fa-whatsapp mr-1"></i>{{ $entityWa }}
                    </a>
                </div>
                @endif
                @if ($entityEmail)
                <div class="flex justify-between gap-2">
                    <span class="text-gray-500">Email</span>
                    <span class="text-gray-700 text-xs text-right truncate">{{ $entityEmail }}</span>
                </div>
                @endif
                @if ($entityIdCard)
                <div class="flex justify-between gap-2">
                    <span class="text-gray-500">No. KTP</span>
                    <span class="font-mono text-gray-700 text-xs">{{ $entityIdCard }}</span>
                </div>
                @endif
                @if ($entityPackage)
                <div class="flex justify-between items-start gap-2">
                    <span class="text-gray-500">Paket Internet</span>
                    <div class="text-right">
                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-blue-50 text-blue-700">{{ $entityPackage->name }}</span>
                        @if ($entityPackage->speed_label)
                        <div class="text-[11px] text-gray-400 mt-0.5">{{ $entityPackage->speed_label }}</div>
                        @endif
                        @if ($entityPackage->price)
                        <div class="text-[11px] text-gray-500 mt-0.5">Rp {{ number_format($entityPackage->price, 0, ',', '.') }}/bln</div>
                        @endif
                    </div>
                </div>
                @endif

                {{-- Foto Pendaftaran (KTP + Rumah) — tombol, klik untuk lihat --}}
                @if ($ktpUrl || $houseUrl)
                <div class="pt-3 mt-1 border-t border-gray-100">
                    <p class="text-xs text-gray-400 mb-2">Foto Pendaftaran</p>
                    <div class="flex flex-wrap gap-2">
                        @if ($ktpUrl)
                        <button type="button" @click="open('{{ $ktpUrl }}', 'Foto KTP', null, null)"
                                class="inline-flex items-center gap-1.5 px-3 py-2 bg-blue-50 text-blue-700 text-xs font-medium rounded-lg border border-blue-200 hover:bg-blue-100 transition-colors">
                            <i class="fas fa-id-card text-[11px]"></i> Foto KTP
                        </button>
                        @endif
                        @if ($houseUrl)
                        <button type="button" @click="open('{{ $houseUrl }}', 'Foto Rumah', null, null)"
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
                    <p class="text-gray-700 whitespace-pre-line">{{ $entityAddress ?? '—' }}</p>
                </div>
                @if ($entityZone)
                <div class="flex justify-between gap-2">
                    <span class="text-gray-500">Zona</span>
                    <span class="text-gray-700">{{ $entityZone->name }}</span>
                </div>
                @endif
                @if ($entityOdp)
                <div class="flex justify-between gap-2 items-center">
                    <span class="text-gray-500">ODP</span>
                    <span class="text-gray-700 flex items-center gap-1.5">
                        {{ $entityOdp->name }}
                        @if ($entityOdp->latitude && $entityOdp->longitude)
                        <a href="https://maps.google.com/?q={{ $entityOdp->latitude }},{{ $entityOdp->longitude }}" target="_blank"
                           class="inline-flex items-center gap-1 px-1.5 py-0.5 text-[10px] font-medium rounded-md bg-indigo-50 text-indigo-600 hover:bg-indigo-100"
                           title="Lihat lokasi ODP di Maps">
                            <i class="fas fa-location-dot"></i> Maps
                        </a>
                        @endif
                    </span>
                </div>
                @if ($entityOdp->address)
                <div>
                    <span class="text-gray-500 block mb-1 text-xs">Alamat ODP</span>
                    <span class="text-gray-600 text-xs">{{ $entityOdp->address }}</span>
                </div>
                @endif
                @endif

                {{-- Preview lokasi (mini map embed Google Maps) --}}
                @if ($entityLat && $entityLng || $entityMapsUrl)
                <div class="pt-2 border-t border-gray-100">
                    <div class="flex items-center justify-between mb-2">
                        <span class="text-xs text-gray-500">Lokasi Pelanggan</span>
                        {{-- href = link Google Maps ASLI yg di-paste (maps_url); fallback koordinat --}}
                        <a href="{{ $entityMapsUrl ?: 'https://maps.google.com/?q='.$entityLat.','.$entityLng }}" target="_blank"
                           class="inline-flex items-center gap-1 px-2 py-1 text-[10px] font-medium rounded-md bg-blue-50 text-blue-600 hover:bg-blue-100">
                            <i class="fas fa-directions"></i> Buka Maps
                        </a>
                    </div>
                    @if ($entityLat && $entityLng)
                    <div class="rounded-lg overflow-hidden border border-gray-200 bg-gray-50">
                        <iframe
                            width="100%" height="180"
                            style="border:0;display:block"
                            loading="lazy" referrerpolicy="no-referrer-when-downgrade"
                            src="https://maps.google.com/maps?q={{ $entityLat }},{{ $entityLng }}&z=16&output=embed"></iframe>
                    </div>
                    <p class="text-[10px] text-gray-400 font-mono mt-1.5 text-center">
                        {{ number_format($entityLat,6) }}, {{ number_format($entityLng,6) }}
                    </p>
                    @endif
                </div>
                @endif
            </div>
        </div>

    </div>

    {{-- Data Teknis + Foto Lapangan --}}
    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">

        {{-- Data Teknis --}}
        @php
            // Helper unify field dari customer atau prospect
            $connType    = $c?->connection_type ?? $p?->connection_type;
            $ipAddrVal   = $c?->ip_address ?? $p?->ip_address;
            $netmaskVal  = $c?->netmask    ?? $p?->netmask;
            $gatewayVal  = $c?->gateway    ?? $p?->gateway;
            $dnsVal      = $c?->dns        ?? $p?->dns;
            $pppoeUser   = $c?->pppoe_username ?? $p?->pppoe_username;
            $isStaticCon = $connType === 'static' || (empty($pppoeUser) && !empty($ipAddrVal));
            $isPppoeCon  = !$isStaticCon && ($connType === 'pppoe' || !empty($pppoeUser));

            $techFields = [
                ['label' => 'OLT Device',    'val' => $c?->oltDevice?->name ?? $p?->oltDevice?->name],
                ['label' => 'OLT Port',      'val' => $c?->olt_port       ?? $p?->olt_port],
                ['label' => 'ONT ID',        'val' => $c?->olt_ont_id     ?? $p?->olt_ont_id],
                ['label' => 'ONT SN',        'val' => $c?->olt_sn         ?? null],
                ['label' => 'Modem SN',      'val' => $c?->modem_sn       ?? $p?->modem_sn],
                ['label' => 'MAC Address',   'val' => $c?->mac_address    ?? null],
            ];
            $pppoePass = $c?->pppoe_password ?? $p?->pppoe_password;
            $vlanLookup = $vlanLookup ?? [];

            // VLAN: customer & prospect sama-sama punya kolom vlan
            $vlanVal     = $c?->vlan ?? $p?->vlan;
            $vlanName    = $vlanVal && isset($vlanLookup[$vlanVal]) ? $vlanLookup[$vlanVal] : null;
            $hasVlanData = (bool) $vlanVal;
            $hasConnData = $pppoeUser || $ipAddrVal || $netmaskVal || $gatewayVal || $dnsVal;
            $hasTechData = collect($techFields)->some(fn($f) => !empty($f['val'])) || $pppoePass || $hasVlanData || $hasConnData;
        @endphp
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm">
            <div class="px-5 py-3.5 border-b border-gray-100 flex items-center justify-between flex-wrap gap-2">
                <h3 class="text-sm font-semibold text-gray-800"><i class="fas fa-network-wired mr-2 text-teal-500"></i>Data Teknis</h3>
                @if ($isStaticCon)
                <span class="inline-flex items-center gap-1 px-2 py-0.5 text-[10px] font-medium rounded-full bg-purple-100 text-purple-700">
                    <i class="fas fa-fingerprint text-[9px]"></i> Static IP
                </span>
                @elseif ($isPppoeCon)
                <span class="inline-flex items-center gap-1 px-2 py-0.5 text-[10px] font-medium rounded-full bg-blue-100 text-blue-700">
                    <i class="fas fa-key text-[9px]"></i> PPPoE
                </span>
                @endif
            </div>
            <div class="px-5 py-4 space-y-3 text-sm">

                {{-- Status PPPoE live dari MikroTik (online/offline + IP sesi & durasi), dicek async --}}
                @if ($isPppoeCon && $pppoeUser)
                <div id="ppp-live" data-url="{{ route('teknisi.tickets.pppoe-status', $ticket->id) . ($companyQuery ?? '') }}"
                     class="border border-gray-100 rounded-lg p-2.5 bg-gray-50/60 space-y-1.5">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-[11px] font-semibold text-gray-500 uppercase tracking-wide"><i class="fas fa-signal mr-1"></i> Status PPPoE</span>
                        <span id="ppp-live-badge" class="inline-flex items-center gap-1 px-2 py-0.5 text-[10px] font-medium rounded-full bg-gray-200 text-gray-500">
                            <i class="fas fa-circle-notch fa-spin text-[9px]"></i> Mengecek…
                        </span>
                    </div>
                    <div id="ppp-live-detail" class="hidden space-y-1">
                        <div class="flex justify-between gap-2">
                            <span class="text-gray-500 text-xs shrink-0">IP Sesi</span>
                            <span id="ppp-live-ip" class="font-mono text-gray-700 text-xs text-right break-all">—</span>
                        </div>
                        <div class="flex justify-between gap-2">
                            <span class="text-gray-500 text-xs shrink-0">Durasi Online</span>
                            <span id="ppp-live-uptime" class="font-mono text-gray-700 text-xs text-right break-all">—</span>
                        </div>
                    </div>
                    <div id="ppp-live-offline" class="hidden">
                        <div class="flex justify-between gap-2">
                            <span class="text-gray-500 text-xs shrink-0">Terputus Terakhir</span>
                            <span id="ppp-live-reason" class="text-gray-600 text-xs text-right break-all">—</span>
                        </div>
                    </div>
                </div>
                @endif

                {{-- Block khusus Static IP --}}
                @if ($isStaticCon)
                <div class="bg-purple-50/40 border border-purple-100 rounded-lg p-2.5 space-y-1.5">
                    <p class="text-[11px] font-semibold text-purple-600 uppercase tracking-wide mb-1"><i class="fas fa-fingerprint mr-1"></i> Konfigurasi Static IP</p>
                    <div class="flex justify-between gap-2">
                        <span class="text-gray-500 text-xs shrink-0">IP Address</span>
                        <span class="font-mono text-purple-700 text-xs text-right break-all font-semibold">{{ $ipAddrVal ?? '—' }}</span>
                    </div>
                    <div class="flex justify-between gap-2">
                        <span class="text-gray-500 text-xs shrink-0">Netmask</span>
                        <span class="font-mono text-gray-700 text-xs text-right break-all">{{ $netmaskVal ?? '—' }}</span>
                    </div>
                    <div class="flex justify-between gap-2">
                        <span class="text-gray-500 text-xs shrink-0">Gateway</span>
                        <span class="font-mono text-gray-700 text-xs text-right break-all">{{ $gatewayVal ?? '—' }}</span>
                    </div>
                    <div class="flex justify-between gap-2">
                        <span class="text-gray-500 text-xs shrink-0">DNS</span>
                        <span class="font-mono text-gray-700 text-xs text-right break-all">{{ $dnsVal ?? '—' }}</span>
                    </div>
                </div>
                @endif

                {{-- Block PPPoE --}}
                @if ($isPppoeCon && $pppoeUser)
                <div class="flex justify-between gap-2">
                    <span class="text-gray-500 shrink-0">PPPoE Username</span>
                    <span class="font-mono text-gray-700 text-xs text-right break-all">{{ $pppoeUser }}</span>
                </div>
                @php
                    $tMtDev  = $c?->mikrotikDevice ?? $p?->mikrotikDevice;
                    $tMtId   = $c?->mikrotik_device_id ?? $p?->mikrotik_device_id;
                    $tRadiusOn = setting('radius_enabled', '0') === '1';
                    // Mode RADIUS bila: device terpilih use_radius, ATAU tak ada device & RADIUS aktif.
                    $tDevRadius = $tMtDev && $tMtDev->use_radius;
                    $tRadius = $tRadiusOn && ($tDevRadius || empty($tMtId));
                @endphp
                <div class="flex justify-between gap-2">
                    <span class="text-gray-500 shrink-0">MikroTik / NAS</span>
                    @if($tRadius)
                        <span class="text-xs text-right break-all"><span class="text-[10px] px-1.5 py-0.5 rounded bg-purple-100 text-purple-700 font-medium">RADIUS</span> <span id="tek-radius-nas" class="text-gray-400">{{ $tDevRadius ? $tMtDev->name : 'NAS…' }}</span></span>
                    @elseif($tMtDev)
                        <span class="text-gray-700 text-xs text-right break-all">{{ $tMtDev->name }}</span>
                    @else
                        <span class="text-gray-700 text-xs text-right">—</span>
                    @endif
                </div>
                @if ($ipAddrVal)
                <div class="flex justify-between gap-2">
                    <span class="text-gray-500 shrink-0">IP Statis</span>
                    <span class="font-mono text-gray-700 text-xs text-right break-all">{{ $ipAddrVal }}</span>
                </div>
                @endif
                @endif

                @forelse ($techFields as $tf)
                @if (!empty($tf['val']))
                <div class="flex justify-between gap-2">
                    <span class="text-gray-500 shrink-0">{{ $tf['label'] }}</span>
                    <span class="font-mono text-gray-700 text-xs text-right break-all">{{ $tf['val'] }}</span>
                </div>
                @endif
                @empty
                @endforelse
                @if ($pppoePass)
                <div class="flex justify-between items-center gap-2">
                    <span class="text-gray-500">PPPoE Password</span>
                    <div x-data="{ show: false }" class="flex items-center gap-1.5">
                        <span class="font-mono text-gray-700 text-xs" x-text="show ? @js($pppoePass) : '••••••'"></span>
                        <button type="button" @click="show=!show" class="text-gray-400 hover:text-gray-600 text-xs"><i :class="show ? 'fas fa-eye-slash' : 'fas fa-eye'"></i></button>
                    </div>
                </div>
                @endif

                {{-- VLAN Block (view-only untuk teknisi) --}}
                <div class="flex justify-between gap-2 pt-2 mt-1 border-t border-gray-100">
                    <span class="text-gray-500 flex items-center gap-1.5"><i class="fas fa-diagram-project text-purple-400 text-[11px]"></i> VLAN</span>
                    <span class="font-mono text-gray-700 text-xs text-right break-all">
                        @if ($vlanVal)
                            {{ $vlanVal }}@if ($vlanName) <span class="text-gray-400">— {{ $vlanName }}</span>@endif
                        @else
                            <span class="text-gray-400 italic">—</span>
                        @endif
                    </span>
                </div>

                @if (!$hasTechData)
                <p class="text-xs text-gray-400 italic">Data teknis belum diisi.</p>
                @endif
            </div>
        </div>

        {{-- Foto Lapangan --}}
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm">
            <div class="px-5 py-3.5 border-b border-gray-100">
                <h3 class="text-sm font-semibold text-gray-800"><i class="fas fa-camera mr-2 text-blue-500"></i>Foto Lapangan @unless($isGangguan)<span class="text-red-500">*</span>@endunless</h3>
                @if ($isGangguan)
                <p class="text-xs text-gray-500 mt-0.5">Opsional untuk tiket gangguan.</p>
                @else
                <p class="text-xs text-gray-500 mt-0.5"><span class="text-red-500 font-medium">Semua foto wajib</span> diupload sebelum tiket dapat ditandai selesai.
                    @if(!$isClosed && $missingPhotos->isNotEmpty())<span class="text-red-600">Kurang: {{ $missingPhotos->implode(', ') }}.</span>@endif
                </p>
                @endif
            </div>
            <div class="px-5 py-4 space-y-2.5">
                {{-- Redaman hasil ukur teknisi (tiket pemasangan) — dipakai di Laporan Pelanggan Baru. --}}
                @if ($ticket->type === 'pemasangan')
                @php
                    $tRx = $ticket->technician_rx;
                    $tRxCls = $tRx === null ? 'bg-gray-100 text-gray-500'
                        : ($tRx >= -24 ? 'bg-green-100 text-green-700' : ($tRx >= -26 ? 'bg-amber-100 text-amber-700'
                        : ($tRx >= -28 ? 'bg-orange-100 text-orange-700' : 'bg-red-100 text-red-700')));
                @endphp
                <div class="rounded-xl border border-amber-100 bg-amber-50/40 px-4 py-3">
                    <div class="flex items-center justify-between gap-2 mb-2">
                        <p class="text-sm font-medium text-gray-700"><i class="fas fa-signal mr-1.5 text-amber-600"></i>Redaman (dBm) <span class="text-red-500">*</span></p>
                        @if ($tRx !== null)
                        <span class="px-2 py-0.5 rounded text-xs font-mono font-semibold {{ $tRxCls }}">{{ number_format($tRx, 2) }} dBm</span>
                        @endif
                    </div>
                    @if (!$isClosed)
                    <form method="POST" action="{{ route('teknisi.tickets.rx', $ticket->id) . ($companyQuery ?? '') }}" class="flex items-center gap-2">
                        @csrf
                        <input type="text" name="technician_rx" inputmode="decimal" autocomplete="off" pattern="-?\d+([.,]\d+)?"
                               oninput="let v=this.value.replace(/,/g,'.').replace(/[^0-9.]/g,'');const i=v.indexOf('.');if(i>-1)v=v.slice(0,i+1)+v.slice(i+1).replace(/\./g,'');this.value=v?'-'+v:''" required
                               value="{{ old('technician_rx', $tRx) }}" placeholder="cth: 19.50 (minus otomatis)"
                               class="flex-1 min-w-0 px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-amber-400">
                        <button type="submit" class="shrink-0 px-3 py-2 bg-amber-500 text-white text-sm font-medium rounded-lg hover:bg-amber-600">
                            <i class="fas fa-floppy-disk mr-1"></i>Simpan
                        </button>
                    </form>
                    @error('technician_rx')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                    <p class="text-[11px] text-gray-400 mt-1">Isi nilai yang terbaca di power meter / ONT saat pemasangan (angka negatif).</p>
                    @elseif ($tRx === null)
                    <p class="text-xs text-gray-400">Tidak diisi.</p>
                    @endif
                </div>
                @endif
                @foreach ($fotoFields as $field => $meta)
                @php $hasPhoto = (bool) $ticket->$field; @endphp
                @if ($hasPhoto)
                <button type="button"
                        @click="open('{{ Storage::url($ticket->$field) }}', '{{ $meta['label'] }}', {{ $isClosed ? 'null' : "'" . $field . "'" }}, {{ $isClosed ? 'null' : "'" . route('teknisi.tickets.field-photos', $ticket->id) . ($companyQuery ?? '') . "'" }})"
                        class="w-full flex items-center gap-3 px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl transition-colors text-left"
                        onmouseover="this.style.background='{{ $meta['bg'] }}'"
                        onmouseout="this.style.background=''">
                    <div class="w-9 h-9 rounded-lg flex items-center justify-center shrink-0" style="background:{{ $meta['bg'] }}">
                        <i class="fas {{ $meta['icon'] }} text-sm" style="color:{{ $meta['color'] }}"></i>
                    </div>
                    <div class="flex-1 min-w-0">
                        <p class="text-sm font-medium text-gray-800">{{ $meta['label'] }}</p>
                        <p class="text-xs text-gray-400">Klik untuk lihat foto{{ $isClosed ? '' : ' / ganti' }}</p>
                    </div>
                    <i class="fas fa-eye text-gray-400 text-sm shrink-0"></i>
                </button>
                @elseif (!$isClosed)
                <button type="button"
                        @click="open('', '{{ $meta['label'] }}', '{{ $field }}', '{{ route('teknisi.tickets.field-photos', $ticket->id) . ($companyQuery ?? '') }}')"
                        class="w-full flex items-center gap-3 px-4 py-3 bg-gray-50 border border-dashed border-gray-200 hover:border-blue-300 hover:bg-blue-50 rounded-xl transition-colors text-left">
                    <div class="w-9 h-9 rounded-lg bg-gray-100 flex items-center justify-center shrink-0">
                        <i class="fas {{ $meta['icon'] }} text-gray-300 text-sm"></i>
                    </div>
                    <div class="flex-1 min-w-0">
                        <p class="text-sm text-gray-400">{{ $meta['label'] }}</p>
                        <p class="text-xs text-gray-400">Belum diupload · Klik untuk upload</p>
                    </div>
                    <i class="fas fa-upload text-gray-300 text-sm shrink-0"></i>
                </button>
                @else
                <div class="w-full flex items-center gap-3 px-4 py-3 bg-gray-50 border border-dashed border-gray-200 rounded-xl">
                    <div class="w-9 h-9 rounded-lg bg-gray-100 flex items-center justify-center shrink-0">
                        <i class="fas {{ $meta['icon'] }} text-gray-300 text-sm"></i>
                    </div>
                    <p class="text-sm text-gray-400">{{ $meta['label'] }} belum diupload</p>
                </div>
                @endif
                @endforeach
            </div>
        </div>

    </div>
    @endif {{-- end if entity (customer or prospect) --}}

    {{-- Kontrak Berlangganan (fitur Kontrak Digital; hanya pemasangan yang pelanggannya sudah dibuat) --}}
    @include('teknisi.partials.contract-card', ['ticket' => $ticket, 'companyQuery' => $companyQuery ?? ''])

    {{-- Progress --}}
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm">
        <div class="px-5 py-3.5 border-b border-gray-100 flex items-center justify-between">
            <h3 class="text-sm font-semibold text-gray-800"><i class="fas fa-clock-rotate-left mr-2 text-indigo-500"></i>Progress</h3>
            <span class="text-xs text-gray-400">{{ $ticket->progresses->count() }} catatan</span>
        </div>
        <div class="px-5 py-4 space-y-2.5">
            @forelse ($ticket->progresses as $prog)
            <div class="p-3 rounded-lg bg-gray-50 border border-gray-100">
                <div class="flex items-center gap-2 mb-1.5">
                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-medium {{ $prog->actorColor() }}">
                        <i class="fas {{ $prog->actorIcon() }} text-[10px]"></i>
                        {{ $prog->actor_name }}
                    </span>
                    <span class="text-[11px] text-gray-400">{{ $prog->created_at->format('d M Y, H:i') }}</span>
                </div>
                <p class="text-sm text-gray-700 whitespace-pre-line">{{ $prog->message }}</p>
            </div>
            @empty
            <div class="text-sm text-gray-400 py-2">Belum ada progress.</div>
            @endforelse
        </div>
        @if (!$isClosed)
        <div class="px-5 py-3.5 border-t border-gray-100">
            <form method="POST" action="{{ route('teknisi.tickets.progress', $ticket->id) . ($companyQuery ?? '') }}">
                @csrf
                <div class="flex gap-2 items-end">
                    <div class="flex-1">
                        <label class="block text-xs font-medium text-gray-600 mb-1">Tambah Catatan Progress</label>
                        <textarea name="message" rows="2" required maxlength="1000"
                                  placeholder="Tulis update, temuan, atau tindakan yang sudah dilakukan…"
                                  class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm resize-none focus:outline-none focus:ring-2 focus:ring-indigo-400">{{ old('message') }}</textarea>
                    </div>
                    <button type="submit"
                            class="px-4 py-2 bg-indigo-600 text-white text-sm font-medium rounded-lg hover:bg-indigo-700 transition-colors shrink-0">
                        <i class="fas fa-paper-plane mr-1"></i> Kirim
                    </button>
                </div>
            </form>
        </div>
        @endif
    </div>

    {{-- Update Foto Data Lapangan Pelanggan (khusus tiket GANGGUAN aktif dgn pelanggan) --}}
    @if ($ticket->type === 'gangguan' && $ticket->customer_id && $ticket->status !== 'closed')
    @php $cust = $ticket->customer; @endphp
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm">
        <div class="px-5 py-3.5 border-b border-gray-100">
            <h3 class="text-sm font-semibold text-gray-800"><i class="fas fa-camera-retro mr-2 text-blue-500"></i>Update Foto Data Lapangan Pelanggan <span class="text-red-500">*</span></h3>
            <p class="text-xs text-gray-500 mt-0.5"><span class="text-red-500 font-medium">Wajib:</span> perbarui foto Speedtest & Power FO pelanggan setelah perbaikan sebelum tiket dapat ditandai selesai.
                @if(!$isClosed && $missingCustPhotos->isNotEmpty())<span class="text-red-600">Kurang: {{ $missingCustPhotos->implode(', ') }}.</span>@endif
            </p>
        </div>
        <form method="POST" action="{{ route('teknisi.tickets.customer-photos', $ticket->id) . ($companyQuery ?? '') }}" enctype="multipart/form-data" class="px-5 py-4">
            @csrf
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                @foreach (['photo_speedtest' => 'Speedtest', 'photo_fo_power' => 'Power FO'] as $field => $label)
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">{{ $label }} <span class="text-red-500">*</span></label>
                    <div class="block w-full h-32 border-2 border-dashed border-gray-300 rounded-xl overflow-hidden relative">
                        <img id="{{ $field }}-preview" src="{{ $cust->$field ? secure_file_url($cust->$field) : '' }}"
                             class="{{ $cust->$field ? '' : 'hidden' }} absolute inset-0 w-full h-full object-cover">
                        <div id="{{ $field }}-placeholder" class="{{ $cust->$field ? 'hidden' : '' }} flex flex-col items-center justify-center h-full text-gray-400">
                            <i class="fas fa-camera text-2xl mb-1"></i>
                            <span class="text-xs">Pilih foto {{ $label }}</span>
                        </div>
                    </div>
                    {{-- Dua opsi: kamera langsung (capture) atau ambil dari galeri/perangkat --}}
                    <div class="flex gap-2 mt-2">
                        <button type="button" onclick="pickPhoto('{{ $field }}-input', true)"
                                class="flex-1 inline-flex items-center justify-center gap-1.5 px-3 py-1.5 rounded-lg bg-blue-50 text-blue-700 border border-blue-200 text-xs font-medium hover:bg-blue-100">
                            <i class="fas fa-camera"></i> Kamera
                        </button>
                        <button type="button" onclick="pickPhoto('{{ $field }}-input', false)"
                                class="flex-1 inline-flex items-center justify-center gap-1.5 px-3 py-1.5 rounded-lg bg-gray-50 text-gray-700 border border-gray-200 text-xs font-medium hover:bg-gray-100">
                            <i class="fas fa-folder-open"></i> Galeri
                        </button>
                    </div>
                    <input type="file" id="{{ $field }}-input" name="{{ $field }}" accept="image/*" class="hidden"
                           onchange="previewCustPhoto(this, '{{ $field }}-preview', '{{ $field }}-placeholder')">
                    @if($cust->$field)<p class="text-[11px] text-gray-400 mt-1">Ada foto tersimpan · pilih file untuk mengganti</p>@endif
                </div>
                @endforeach
            </div>
            <div class="flex justify-end mt-3">
                <button type="submit" class="px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-lg hover:bg-blue-700">
                    <i class="fas fa-save mr-1"></i> Simpan Foto
                </button>
            </div>
        </form>
    </div>
    @push('scripts')
    <script>
    // Pilih sumber foto: camera=true → buka kamera langsung (atribut capture),
    // camera=false → buka file/galeri perangkat. Satu input, jadi tak ada konflik nama.
    function pickPhoto(inputId, camera) {
        const el = document.getElementById(inputId);
        if (!el) return;
        if (camera) el.setAttribute('capture', 'environment');
        else el.removeAttribute('capture');
        el.click();
    }
    function previewCustPhoto(input, previewId, placeholderId) {
        const file = input.files?.[0]; if (!file) return;
        const reader = new FileReader();
        reader.onload = e => {
            const img = document.getElementById(previewId);
            img.src = e.target.result; img.classList.remove('hidden');
            document.getElementById(placeholderId).classList.add('hidden');
        };
        reader.readAsDataURL(file);
    }
    </script>
    @endpush
    @endif

    {{-- ODP Selector (khusus tiket pemasangan aktif) --}}
    @if ($ticket->type === 'pemasangan' && $ticket->status !== 'closed')
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm">
        <div class="px-5 py-3.5 border-b border-gray-100">
            <h3 class="text-sm font-semibold text-gray-800"><i class="fas fa-code-branch mr-2 text-indigo-500"></i>ODP Pelanggan</h3>
            <p class="text-xs text-gray-500 mt-0.5">Tentukan ODP tempat pelanggan ini terhubung.</p>
        </div>
        <form method="POST" action="{{ route('teknisi.tickets.set-odp', $ticket->id) . ($companyQuery ?? '') }}" class="px-5 py-4"
              x-data="odpPicker('{{ $ticket->odp_id }}')">
            @csrf
            <div class="flex items-end gap-3 flex-wrap">
                <div class="flex-1 min-w-48">
                    <label class="block text-xs font-medium text-gray-600 mb-1">Pilih ODP</label>
                    <select name="odp_id" x-model="odpId" @change="syncMaps($event.target)"
                            class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500">
                        <option value="">— Belum ditentukan —</option>
                        @foreach($odps as $odp)
                        <option value="{{ $odp->id }}" @selected($ticket->odp_id == $odp->id)
                                data-lat="{{ $odp->latitude }}" data-lng="{{ $odp->longitude }}">
                            {{ $odp->name }}{{ $odp->odc ? ' (' . $odp->odc->name . ')' : '' }}
                            · {{ $odp->customers_count ?? 0 }}/{{ $odp->capacity }}
                        </option>
                        @endforeach
                    </select>
                </div>
                {{-- Tombol cek ODP terdekat dari lokasi pelanggan --}}
                <button type="button" @click="checkNearest()" :disabled="loadingNearest"
                        class="inline-flex items-center gap-1.5 px-3 py-2 text-sm font-medium rounded-lg bg-emerald-50 text-emerald-700 border border-emerald-200 hover:bg-emerald-100 disabled:opacity-60"
                        title="Cari ODP terdekat dari lokasi pelanggan">
                    <i class="fas" :class="loadingNearest ? 'fa-spinner fa-spin' : 'fa-location-crosshairs'"></i>
                    <span x-text="loadingNearest ? 'Mencari…' : 'Cari ODP Terdekat'">Cari ODP Terdekat</span>
                </button>
                {{-- Tombol Maps ODP: aktif bila ODP terpilih punya koordinat --}}
                <a x-show="mapsUrl" x-cloak :href="mapsUrl" target="_blank"
                   class="inline-flex items-center gap-1.5 px-3 py-2 text-sm font-medium rounded-lg bg-indigo-50 text-indigo-700 border border-indigo-200 hover:bg-indigo-100"
                   title="Lihat lokasi ODP di Maps">
                    <i class="fas fa-location-dot"></i> Maps
                </a>
                <button type="submit"
                        class="px-4 py-2 bg-indigo-600 text-white text-sm font-medium rounded-lg hover:bg-indigo-700 transition-colors">
                    <i class="fas fa-save mr-1"></i> Simpan ODP
                </button>
            </div>
            {{-- Hasil ODP terdekat --}}
            <div x-show="nearest.length" x-cloak class="mt-3 border-t border-gray-100 pt-3">
                <p class="text-xs text-gray-500 mb-1.5">ODP terdekat dari lokasi pelanggan (klik untuk pilih):</p>
                <div class="flex flex-wrap gap-2">
                    <template x-for="o in nearest" :key="o.id">
                        <button type="button" @click="pickNearest(o)"
                                class="inline-flex items-center gap-1.5 px-2.5 py-1.5 text-xs font-medium rounded-lg border transition-colors"
                                :class="String(odpId) === String(o.id) ? 'bg-indigo-600 text-white border-indigo-600' : 'bg-white text-gray-700 border-gray-200 hover:bg-gray-50'">
                            <i class="fas fa-code-branch text-[10px]"></i>
                            <span x-text="o.name"></span>
                            <span class="opacity-70" x-text="'· ' + o.distance + ' km · ' + o.used + '/' + o.capacity"></span>
                        </button>
                    </template>
                </div>
                {{-- Preview peta: lokasi pelanggan + marker ODP terdekat --}}
                <div id="nearest-odp-map" class="mt-3 w-full rounded-xl border border-gray-200" style="height:240px;position:relative;z-index:0"></div>
                <p class="text-[11px] text-gray-400 mt-1"><i class="fas fa-circle text-red-500 text-[8px] mr-1"></i>Pelanggan &nbsp; <i class="fas fa-circle text-indigo-500 text-[8px] mr-1"></i>ODP terdekat</p>
            </div>
            @if($ticket->odp)
            <p class="text-xs text-gray-500 mt-2">
                <i class="fas fa-check-circle text-green-500 mr-1"></i>
                ODP terpilih: <span class="font-medium text-gray-700">{{ $ticket->odp->name }}</span>
                @if($ticket->odp->odc) · {{ $ticket->odp->odc->name }}@endif
            </p>
            @endif
        </form>
    </div>
    @endif

    {{-- Input Barang (khusus tiket pemasangan aktif — bisa dengan customer ATAU prospect) --}}
    {{-- Input barang dari STOK teknisi (memotong stok). Kini juga untuk tiket GANGGUAN
         supaya barang yang dipakai saat perbaikan ikut mengurangi stok teknisi. --}}
    @if (in_array($ticket->type, ['pemasangan','gangguan'], true) && ($ticket->customer_id || $ticket->prospect_id) && $ticket->status !== 'closed')
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm" x-data="itemsForm()">
        <div class="px-5 py-3.5 border-b border-gray-100">
            <h3 class="text-sm font-semibold text-gray-800">
                <i class="fas fa-box mr-2 text-blue-500"></i>Input Barang Terpasang
                @if($ticket->type === 'pemasangan')<span class="text-red-500">*</span>@endif
            </h3>
            <p class="text-xs text-gray-500 mt-0.5">Barang dari stok Anda yang dipasang ke pelanggan (memotong stok Anda).@if($ticket->type === 'pemasangan') <span class="text-red-500 font-medium">Wajib diisi</span> sebelum tiket dapat ditandai selesai.@endif</p>
            @if ($ticket->type === 'pemasangan' && !$ticketItems->count())
            <div class="mt-2 px-3 py-2 bg-red-50 border border-red-200 text-red-700 text-xs rounded-lg flex items-center gap-2">
                <i class="fas fa-triangle-exclamation"></i>
                Belum ada barang terpasang yang diinput. Tambahkan minimal 1 barang di form di bawah.
            </div>
            @endif
        </div>
        @if ($ticketItems->count())
        <div class="px-5 py-3 border-b border-gray-100">
            <div class="text-xs text-gray-500 mb-2">Sudah diinput:</div>
            <ul class="space-y-1 text-sm">
                @foreach ($ticketItems as $ti)
                <li class="flex items-center justify-between gap-2">
                    <div>
                        <span class="font-medium">{{ $ti->item?->name }}</span>
                        <span class="text-xs text-gray-500">× {{ $ti->quantity }}</span>
                        @if ($ti->sn)<div class="text-[11px] text-gray-500 font-mono">SN: {{ $ti->sn }}</div>@endif
                    </div>
                    <div class="flex items-center gap-2 shrink-0">
                        <span class="text-[11px] text-gray-400">{{ $ti->created_at->format('d M H:i') }}</span>
                        {{-- Hapus barang: hanya selama tiket belum selesai (section ini memang hanya tampil saat status != closed) --}}
                        <form method="POST" action="{{ route('teknisi.tickets.items.delete', [$ticket->id, $ti->id]) . ($companyQuery ?? '') }}"
                              onsubmit="return confirm('Hapus {{ addslashes($ti->item?->name ?? 'barang') }} dari tiket? Stok akan dikembalikan ke Anda.')">
                            @csrf @method('DELETE')
                            <button type="submit" title="Hapus barang"
                                    class="text-red-500 hover:text-red-700 p-1"><i class="fas fa-trash text-xs"></i></button>
                        </form>
                    </div>
                </li>
                @endforeach
            </ul>
        </div>
        @endif
        <form method="POST" action="{{ route('teknisi.tickets.items', $ticket->id) . ($companyQuery ?? '') }}" class="px-5 py-4">
            @csrf
            <div class="space-y-2" id="barang-rows">
                <template x-for="(row, i) in rows" :key="i">
                    <div class="flex flex-col md:flex-row gap-2 items-start p-3 rounded-lg bg-gray-50 min-w-0">
                        <select :name="`items[${i}][id]`" required x-model="row.itemId" @change="onItemChange(i, $event.target)"
                                class="w-full md:flex-1 min-w-0 border border-gray-300 rounded-lg px-3 py-2 text-sm">
                            <option value="">— Pilih Barang —</option>
                            @foreach ($holdings as $h)
                            <option value="{{ $h->item->id }}"
                                    data-category="{{ strtoupper($h->item->category?->name ?? '') }}"
                                    data-name="{{ $h->item->name }}"
                                    data-max="{{ $h->qty }}"
                                    @php $optIsOnt = strtoupper($h->item->category?->name ?? '') === 'ONT'; @endphp
                                    x-bind:disabled="{{ $optIsOnt ? 'true' : 'false' }} && ontUsedElsewhere(i)">
                                {{ $h->item->name }} ({{ $h->item->code }}) · Anda pegang: {{ $h->qty }}
                            </option>
                            @endforeach
                        </select>
                        <input type="number" :name="`items[${i}][qty]`" x-model="row.qty" :min="1" :max="row.max" :readonly="row.isOnt" required
                               class="w-24 border border-gray-300 rounded-lg px-3 py-2 text-sm" placeholder="Qty">
                        <div class="flex-1 w-full" x-show="row.isOnt">
                            <div class="flex items-center justify-between mb-1">
                                <label class="block text-xs font-medium text-gray-600">
                                    SN ONT <span class="text-red-500">*</span>
                                    <span class="text-gray-400 font-normal">(pilih 1)</span>
                                </label>
                                <button type="button" @click="loadSns(i)" class="text-[10px] text-blue-600"><i class="fas fa-rotate"></i> Muat</button>
                            </div>
                            <div class="border border-gray-300 rounded-lg p-2 max-h-36 overflow-y-auto bg-white">
                                {{-- Satu pemasangan = satu ONT, jadi SN dipilih tunggal (radio) --}}
                                <template x-for="sn in row.availableSns" :key="sn">
                                    <label class="flex items-center gap-2 px-1 py-0.5 text-xs cursor-pointer hover:bg-gray-50 rounded">
                                        <input type="radio" :name="`sn_pick_${i}`" :value="sn"
                                               :checked="row.selectedSns[0] === sn"
                                               @change="row.selectedSns = [sn]; row.qty = 1">
                                        <span class="font-mono" x-text="sn"></span>
                                    </label>
                                </template>
                                <div x-show="!row.availableSns.length" class="text-[11px] text-gray-400 py-1 text-center">Tidak ada SN dipegang.</div>
                            </div>
                            <input type="hidden" :name="`items[${i}][sn]`" :value="row.selectedSns.join(',')">
                        </div>
                        <button type="button" @click="rows.length > 1 && rows.splice(i, 1)" x-show="rows.length > 1"
                                class="text-red-500 hover:text-red-700 p-2"><i class="fas fa-trash"></i></button>
                    </div>
                </template>
            </div>
            <div class="mt-2">
                <button type="button" @click="addRow()" class="text-xs text-blue-600 hover:underline"><i class="fas fa-plus"></i> Tambah barang</button>
            </div>
            <div class="mt-3">
                <label class="block text-sm font-medium text-gray-700 mb-1">Catatan</label>
                <textarea name="notes" rows="2" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm"></textarea>
            </div>
            <div class="mt-3 text-right">
                <button class="px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-lg hover:bg-blue-700">
                    <i class="fas fa-save mr-1"></i> Simpan Barang
                </button>
            </div>
        </form>
    </div>
    @endif

    {{-- Kartu tiket GANGGUAN: ODP pelanggan, perangkat terpasang, jenis perbaikan --}}
    @if ($ticket->type === 'gangguan' && $ticket->customer_id && $ticket->status !== 'closed')
    @php $cust = $ticket->customer; @endphp

    {{-- ODP Pelanggan (gangguan): tampilkan ODP terkoneksi; bila kosong bisa dipilih --}}
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm">
        <div class="px-5 py-3.5 border-b border-gray-100">
            <h3 class="text-sm font-semibold text-gray-800"><i class="fas fa-code-branch mr-2 text-indigo-500"></i>ODP Pelanggan</h3>
            <p class="text-xs text-gray-500 mt-0.5">
                @if ($cust->odp)
                    Pelanggan ini terhubung ke ODP <span class="font-medium text-gray-700">{{ $cust->odp->name }}</span>. Ubah bila perlu.
                @else
                    Pelanggan ini belum terhubung ke ODP mana pun. Silakan tentukan ODP-nya.
                @endif
            </p>
        </div>
        <form method="POST" action="{{ route('teknisi.tickets.set-odp', $ticket->id) . ($companyQuery ?? '') }}" class="px-5 py-4"
              x-data="odpPicker('{{ $cust->odp_id }}')">
            @csrf
            <div class="flex items-end gap-3 flex-wrap">
                <div class="flex-1 min-w-48">
                    <label class="block text-xs font-medium text-gray-600 mb-1">Pilih ODP</label>
                    <select name="odp_id" x-model="odpId" @change="syncMaps($event.target)"
                            class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500">
                        <option value="">— Belum ditentukan —</option>
                        @foreach($odps as $odp)
                        <option value="{{ $odp->id }}" @selected($cust->odp_id == $odp->id)
                                data-lat="{{ $odp->latitude }}" data-lng="{{ $odp->longitude }}">
                            {{ $odp->name }}{{ $odp->odc ? ' (' . $odp->odc->name . ')' : '' }}
                            · {{ $odp->customers_count ?? 0 }}/{{ $odp->capacity }}
                        </option>
                        @endforeach
                    </select>
                </div>
                <button type="button" @click="checkNearest()" :disabled="loadingNearest"
                        class="inline-flex items-center gap-1.5 px-3 py-2 text-sm font-medium rounded-lg bg-emerald-50 text-emerald-700 border border-emerald-200 hover:bg-emerald-100 disabled:opacity-60"
                        title="Cari ODP terdekat dari lokasi pelanggan">
                    <i class="fas" :class="loadingNearest ? 'fa-spinner fa-spin' : 'fa-location-crosshairs'"></i>
                    <span x-text="loadingNearest ? 'Mencari…' : 'Cari ODP Terdekat'">Cari ODP Terdekat</span>
                </button>
                <a x-show="mapsUrl" x-cloak :href="mapsUrl" target="_blank"
                   class="inline-flex items-center gap-1.5 px-3 py-2 text-sm font-medium rounded-lg bg-indigo-50 text-indigo-700 border border-indigo-200 hover:bg-indigo-100"
                   title="Lihat lokasi ODP di Maps">
                    <i class="fas fa-location-dot"></i> Maps
                </a>
                <button type="submit"
                        class="px-4 py-2 bg-indigo-600 text-white text-sm font-medium rounded-lg hover:bg-indigo-700 transition-colors">
                    <i class="fas fa-save mr-1"></i> Simpan ODP
                </button>
            </div>
            {{-- Hasil ODP terdekat --}}
            <div x-show="nearest.length" x-cloak class="mt-3 border-t border-gray-100 pt-3">
                <p class="text-xs text-gray-500 mb-1.5">ODP terdekat dari lokasi pelanggan (klik untuk pilih):</p>
                <div class="flex flex-wrap gap-2">
                    <template x-for="o in nearest" :key="o.id">
                        <button type="button" @click="pickNearest(o)"
                                class="inline-flex items-center gap-1.5 px-2.5 py-1.5 text-xs font-medium rounded-lg border transition-colors"
                                :class="String(odpId) === String(o.id) ? 'bg-indigo-600 text-white border-indigo-600' : 'bg-white text-gray-700 border-gray-200 hover:bg-gray-50'">
                            <i class="fas fa-code-branch text-[10px]"></i>
                            <span x-text="o.name"></span>
                            <span class="opacity-70" x-text="'· ' + o.distance + ' km · ' + o.used + '/' + o.capacity"></span>
                        </button>
                    </template>
                </div>
                <div id="nearest-odp-map" class="mt-3 w-full rounded-xl border border-gray-200" style="height:240px;position:relative;z-index:0"></div>
                <p class="text-[11px] text-gray-400 mt-1"><i class="fas fa-circle text-red-500 text-[8px] mr-1"></i>Pelanggan &nbsp; <i class="fas fa-circle text-indigo-500 text-[8px] mr-1"></i>ODP terdekat</p>
            </div>
        </form>
    </div>

    {{-- Perangkat Terpasang di Pelanggan: tampilkan perangkat; bila kosong bisa input manual --}}
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm" x-data="manualItemsForm()">
        <div class="px-5 py-3.5 border-b border-gray-100 flex items-center justify-between gap-2">
            <h3 class="text-sm font-semibold text-gray-800">
                <i class="fas fa-hard-drive mr-2 text-blue-500"></i>Perangkat Terpasang di Pelanggan
            </h3>
            <div class="flex items-center gap-2">
                <span class="text-xs text-gray-400">{{ $customerDevices->count() + $manualItems->count() }} perangkat</span>
                <button type="button" @click="showManual = !showManual"
                        class="inline-flex items-center gap-1.5 px-2.5 py-1.5 text-xs font-medium rounded-lg bg-blue-50 text-blue-700 border border-blue-200 hover:bg-blue-100">
                    <i class="fas" :class="showManual ? 'fa-minus' : 'fa-plus'"></i>
                    <span x-text="showManual ? 'Tutup' : 'Input Manual'"></span>
                </button>
            </div>
        </div>

        {{-- Perangkat resmi (dari transaksi stok) --}}
        @if ($customerDevices->isNotEmpty())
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
                    @foreach ($customerDevices as $cd)
                    <tr class="border-t border-gray-100">
                        <td class="px-4 py-2">
                            <div class="font-medium text-gray-800">{{ $cd->item?->name ?? '—' }}</div>
                            <div class="text-xs text-gray-500 font-mono">{{ $cd->item?->code ?? '' }}</div>
                        </td>
                        <td class="px-4 py-2 font-mono text-[11px] text-gray-700">{{ $cd->sn ?: '—' }}</td>
                        <td class="px-4 py-2 text-xs text-gray-500">{{ $cd->created_at->format('d M Y') }}</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @endif

        {{-- Perangkat hasil input manual (tidak memotong stok) --}}
        @if ($manualItems->isNotEmpty())
        <div class="px-5 py-3 {{ $customerDevices->isNotEmpty() ? 'border-t' : '' }} border-gray-100">
            <div class="text-xs text-gray-500 mb-2">Input manual (tidak memotong stok):</div>
            <ul class="space-y-1 text-sm">
                @foreach ($manualItems as $mi)
                <li class="flex items-center justify-between gap-2">
                    <div>
                        <span class="font-medium">{{ $mi->name }}</span>
                        @if ($mi->category)<span class="text-[11px] text-gray-500 ml-1">({{ $mi->category }})</span>@endif
                        <span class="text-xs text-gray-500">× {{ $mi->quantity }}</span>
                        @if ($mi->sn)<div class="text-[11px] text-gray-500 font-mono">SN: {{ $mi->sn }}</div>@endif
                    </div>
                    <form method="POST" action="{{ route('teknisi.tickets.manual-items.delete', [$ticket->id, $mi->id]) . ($companyQuery ?? '') }}"
                          onsubmit="return confirm('Hapus {{ addslashes($mi->name) }} dari tiket?')">
                        @csrf @method('DELETE')
                        <button type="submit" title="Hapus perangkat" class="text-red-500 hover:text-red-700 p-1"><i class="fas fa-trash text-xs"></i></button>
                    </form>
                </li>
                @endforeach
            </ul>
        </div>
        @endif

        {{-- Empty state: belum ada perangkat sama sekali --}}
        @if ($customerDevices->isEmpty() && $manualItems->isEmpty())
        <div x-show="!showManual" class="px-5 py-8 text-center text-sm text-gray-400">
            <i class="fas fa-box-open text-3xl mb-2 block"></i>
            Belum ada perangkat tercatat di pelanggan ini.
            <div class="mt-3">
                <button type="button" @click="showManual = true"
                        class="inline-flex items-center gap-1.5 px-3 py-2 text-xs font-medium rounded-lg bg-blue-600 text-white hover:bg-blue-700">
                    <i class="fas fa-plus"></i> Input Perangkat Manual
                </button>
            </div>
        </div>
        @endif

        {{-- Form input manual (jenis dari data gudang, kolom SN muncul bila jenis ONT) --}}
        <form x-show="showManual" x-cloak method="POST" action="{{ route('teknisi.tickets.manual-items', $ticket->id) . ($companyQuery ?? '') }}" class="px-5 py-4 border-t border-gray-100">
            @csrf
            <p class="text-xs text-gray-500 mb-2">Catat perangkat terpasang (input manual, tidak memotong stok). Isi kolom SN bila jenis ONT.</p>
            <div class="space-y-2" id="manual-item-rows">
                <template x-for="(row, i) in rows" :key="i">
                    <div class="flex flex-col md:flex-row gap-2 items-start p-3 rounded-lg bg-gray-50 min-w-0">
                        {{-- Nama perangkat: dropdown searchable dari nama barang gudang.
                             Jenis (kategori) TIDAK ditampilkan lagi — terisi otomatis dari barang
                             yang dipilih (dipakai internal untuk menentukan kolom SN & disimpan). --}}
                        <select :name="`items[${i}][name]`" x-model="row.name" @change="onItemPick(i, $event.target)" required
                                class="w-full md:flex-1 min-w-0 border border-gray-300 rounded-lg px-3 py-2 text-sm bg-white">
                            <option value="">— Pilih Perangkat —</option>
                            @foreach ($inventoryItems as $inv)
                            <option value="{{ $inv->name }}" data-category="{{ $inv->category?->name }}">{{ $inv->name }}</option>
                            @endforeach
                        </select>
                        <input type="hidden" :name="`items[${i}][category]`" :value="row.category">
                        <input type="number" :name="`items[${i}][qty]`" x-model="row.qty" min="1" required placeholder="Qty"
                               class="w-20 border border-gray-300 rounded-lg px-3 py-2 text-sm">
                        <input type="text" :name="`items[${i}][sn]`" x-model="row.sn" x-show="isOnt(row)" placeholder="SN ONT"
                               class="w-full md:w-40 border border-gray-300 rounded-lg px-3 py-2 text-sm font-mono">
                        <button type="button" @click="rows.length > 1 && rows.splice(i, 1)" x-show="rows.length > 1"
                                class="text-red-500 hover:text-red-700 p-2"><i class="fas fa-trash"></i></button>
                    </div>
                </template>
            </div>
            <div class="mt-2">
                <button type="button" @click="rows.push({ name: '', category: '', qty: 1, sn: '' })" class="text-xs text-blue-600 hover:underline"><i class="fas fa-plus"></i> Tambah perangkat</button>
            </div>
            <div class="mt-3 text-right">
                <button class="px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-lg hover:bg-blue-700"><i class="fas fa-save mr-1"></i> Simpan</button>
            </div>
        </form>
    </div>

    {{-- Jenis Perbaikan (multi-select, unik per jenis) --}}
    @php
        $existingRepairIds = $ticket->repairTypes->pluck('id')->map(fn($v) => (string) $v)->values()->all();
        if (empty($existingRepairIds) && $ticket->repair_type_id) {
            $existingRepairIds = [(string) $ticket->repair_type_id];
        }
    @endphp
    @php
        // Nama jenis perbaikan tersimpan, untuk ringkasan (urut sesuai $existingRepairIds)
        $repairTypeNameById = $repairTypes->pluck('name', 'id');
        $savedRepairNames = collect($existingRepairIds)
            ->map(fn ($id) => $repairTypeNameById[(int) $id] ?? null)
            ->filter()->values();
        // Jenis perbaikan penanda "ganti perangkat" (kolom is_device_swap) → memicu form ganti perangkat
        $swapRepairIds = $repairTypes->filter(fn ($rt) => $rt->is_device_swap)
            ->pluck('id')->map(fn ($v) => (string) $v)->values()->all();
    @endphp
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm"
         x-data='repairTypesForm({ existing: @json($existingRepairIds), swapIds: @json($swapRepairIds) })'>
        <div class="px-5 py-3.5 border-b border-gray-100 flex items-center justify-between">
            <h3 class="text-sm font-semibold text-gray-800"><i class="fas fa-wrench mr-2 text-amber-500"></i>Jenis Perbaikan</h3>
            <span class="text-xs text-gray-400">
                <template x-if="!editing">{{-- ringkasan --}}<span>{{ $savedRepairNames->count() }} item</span></template>
                <template x-if="editing"><span><span x-text="rows.length"></span> item</span></template>
            </span>
        </div>

        {{-- MODE RINGKASAN: tampil bila sudah ada jenis perbaikan tersimpan & belum klik Edit --}}
        <div x-show="!editing" x-cloak class="px-5 py-3.5">
            @if ($savedRepairNames->isNotEmpty())
                <div class="flex flex-wrap gap-2">
                    @foreach ($savedRepairNames as $name)
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 text-xs font-medium rounded-lg bg-amber-50 text-amber-700 border border-amber-200">
                            <i class="fas fa-wrench text-[10px]"></i> {{ $name }}
                        </span>
                    @endforeach
                </div>
                <button type="button" @click="startEdit()"
                        class="mt-3 inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-lg bg-gray-100 text-gray-700 border border-gray-200 hover:bg-gray-200">
                    <i class="fas fa-pen"></i> Edit
                </button>
            @else
                <p class="text-sm text-gray-400">Belum ada jenis perbaikan dipilih.</p>
            @endif
        </div>

        {{-- MODE EDIT: form pilih/ubah jenis perbaikan --}}
        <form x-show="editing" x-cloak method="POST" action="{{ route('teknisi.tickets.repair-type', $ticket->id) . ($companyQuery ?? '') }}" class="px-5 py-3 space-y-2">
            @csrf
            {{-- Container di-observe agar baris jenis perbaikan yang ditambah dinamis
                 (x-for) ikut di-enhance jadi dropdown bisa dicari — sama pola #barang-rows. --}}
            <div id="repair-type-rows" class="space-y-2">
            <template x-for="(row, i) in rows" :key="i">
                <div class="flex gap-2 items-start">
                    <select :name="`repair_type_ids[${i}]`" x-model="row.id"
                            class="w-full min-w-0 border border-gray-300 rounded-lg px-3 py-2 text-sm">
                        <option value="">— Pilih Jenis Perbaikan —</option>
                        @foreach ($repairTypes as $rt)
                        <option value="{{ $rt->id }}"
                                x-bind:disabled="isUsedElsewhere('{{ $rt->id }}', i)">
                            {{ $rt->name }}
                        </option>
                        @endforeach
                    </select>
                    <button type="button" x-show="rows.length > 1" @click="rows.splice(i, 1)"
                            class="px-2.5 py-2 text-red-500 hover:bg-red-50 rounded-lg shrink-0"
                            title="Hapus baris">
                        <i class="fas fa-trash"></i>
                    </button>
                </div>
            </template>
            </div>
            <div class="flex items-center justify-between pt-2">
                <button type="button" @click="rows.push({ id: '' })"
                        class="text-xs text-blue-600 hover:underline">
                    <i class="fas fa-plus"></i> Tambah Jenis Perbaikan
                </button>
                <div class="flex items-center gap-2">
                    {{-- Batal hanya bila ada data tersimpan untuk dikembalikan --}}
                    <button type="button" x-show="hasExisting" @click="cancelEdit()"
                            class="px-3 py-2 text-gray-600 text-sm font-medium rounded-lg border border-gray-200 hover:bg-gray-50">
                        Batal
                    </button>
                    <button type="submit" class="px-3 py-2 bg-amber-600 text-white text-sm font-medium rounded-lg hover:bg-amber-700">
                        Simpan
                    </button>
                </div>
            </div>
        </form>

        {{-- GANTI PERANGKAT inline: muncul bila jenis perbaikan "ganti perangkat" (is_device_swap) dipilih --}}
        <div x-show="showSwap" x-cloak class="px-5 py-4 border-t border-gray-100">
            <h4 class="text-sm font-semibold text-gray-800 mb-1"><i class="fas fa-exchange-alt mr-2 text-amber-600"></i>Ganti Perangkat</h4>
            @if ($customerDevices->isEmpty())
            <p class="text-xs text-gray-500">Belum ada perangkat terpasang yang tercatat di pelanggan ini. Tambahkan dulu lewat kartu <span class="font-medium">Perangkat Terpasang di Pelanggan</span> agar bisa dipilih sebagai perangkat lama.</p>
            @else
            <p class="text-xs text-gray-500 mb-3">Pilih perangkat lama yang diganti, tentukan perlakuannya, lalu pilih perangkat baru dari stok Anda.</p>
            <form method="POST" action="{{ route('teknisi.tickets.device-swap', $ticket->id) . ($companyQuery ?? '') }}" class="space-y-3">
                @csrf
                <input type="hidden" name="repair_type_id" :value="swapTypeId">
                <input type="hidden" name="new_device_qty" value="1">

                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Perangkat Lama <span class="text-red-500">*</span></label>
                        <select name="old_device_trx_id" x-model="oldTrxId" required data-no-search
                                class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                            <option value="">— Pilih perangkat lama —</option>
                            @foreach ($customerDevices as $cd)
                            <option value="{{ $cd->id }}">{{ $cd->item?->name ?? '—' }}{{ $cd->item?->code ? ' (' . $cd->item->code . ')' : '' }}{{ $cd->sn ? ' · SN ' . $cd->sn : '' }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Perangkat lama masuk ke <span class="text-red-500">*</span></label>
                        <select name="old_device_status" required data-no-search
                                class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                            <option value="check">Stok Perlu Dicek</option>
                            <option value="damaged">Stok Rusak</option>
                        </select>
                    </div>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Perangkat Baru (dari stok Anda) <span class="text-red-500">*</span></label>
                    <select name="new_device_id" x-model="newItemId" @change="onNewItemChange($event.target)" required data-no-search
                            class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                        <option value="">— Pilih —</option>
                        @foreach ($holdings as $h)
                        <option value="{{ $h->item->id }}"
                                data-category="{{ strtoupper($h->item->category?->name ?? '') }}"
                                data-max="{{ $h->qty }}">
                            {{ $h->item->name }} ({{ $h->item->code }}) · pegang {{ $h->qty }}
                        </option>
                        @endforeach
                    </select>
                </div>

                <div x-show="newIsOnt" x-cloak>
                    <label class="block text-sm font-medium text-gray-700 mb-1">
                        SN / Perangkat Pengganti <span class="text-red-500">*</span>
                        <span class="text-[11px] text-gray-400 ml-1">(pilih satu)</span>
                    </label>
                    <div class="border border-gray-300 rounded-lg p-2 max-h-40 overflow-y-auto bg-white">
                        <template x-for="sn in newAvailableSns" :key="sn">
                            <label class="flex items-center gap-2 px-1 py-0.5 text-xs cursor-pointer hover:bg-gray-50 rounded">
                                <input type="radio" name="new_device_sn_radio" :value="sn" x-model="newSelectedSn">
                                <span class="font-mono" x-text="sn"></span>
                            </label>
                        </template>
                        <div x-show="!newAvailableSns.length" class="text-[11px] text-gray-400 py-1 text-center">Tidak ada SN dipegang.</div>
                    </div>
                    <input type="hidden" name="new_device_sn" :value="newSelectedSn">
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Catatan</label>
                    <textarea name="notes" rows="2" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm"
                              placeholder="Alasan penggantian, kondisi perangkat, dll."></textarea>
                </div>

                <div class="text-right">
                    <button type="submit" class="px-4 py-2 bg-amber-600 text-white text-sm font-medium rounded-lg hover:bg-amber-700">
                        <i class="fas fa-exchange-alt mr-1"></i> Proses Ganti Perangkat
                    </button>
                </div>
            </form>
            @endif
        </div>
    </div>
    @endif

    {{-- Modal Riwayat Tiket Pelanggan --}}
    @if ($ticket->customer_id)
    <div id="riwayat-tiket-modal" class="hidden fixed inset-0 z-50 bg-black/60 flex items-center justify-center p-4"
         onclick="if(event.target===this) this.classList.add('hidden')">
        <div class="bg-white rounded-2xl w-full max-w-2xl shadow-2xl max-h-[90vh] flex flex-col overflow-hidden">
            <div class="flex items-center justify-between px-5 py-3.5 border-b border-gray-100 shrink-0">
                <h3 class="font-semibold text-sm text-gray-800"><i class="fas fa-clock-rotate-left mr-2 text-blue-600"></i>Riwayat Tiket Pelanggan</h3>
                <button type="button" onclick="document.getElementById('riwayat-tiket-modal').classList.add('hidden')"
                        class="text-gray-400 hover:text-gray-700"><i class="fas fa-times"></i></button>
            </div>
            <div class="overflow-auto">
                <table class="w-full text-xs">
                    <thead class="bg-gray-50 text-gray-500 uppercase">
                        <tr>
                            <th class="px-3 py-2 text-left">No. Tiket</th>
                            <th class="px-3 py-2 text-left">Jenis Gangguan</th>
                            <th class="px-3 py-2 text-left">Jenis Perbaikan</th>
                            <th class="px-3 py-2 text-left">Teknisi</th>
                            <th class="px-3 py-2 text-left">Tanggal</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-50">
                        @forelse ($customerTickets as $ct)
                        <tr class="hover:bg-gray-50 {{ $ct->id === $ticket->id ? 'bg-blue-50/50' : '' }}">
                            <td class="px-3 py-2 font-mono text-gray-700 whitespace-nowrap">{{ $ct->ticket_number }}@if($ct->id === $ticket->id)<span class="ml-1 text-[9px] text-blue-500">(ini)</span>@endif</td>
                            <td class="px-3 py-2 text-gray-600">{{ $ct->complaintType?->name ?? '—' }}</td>
                            <td class="px-3 py-2 text-gray-600">{{ $ct->repairTypes->pluck('name')->join(', ') ?: '—' }}</td>
                            <td class="px-3 py-2 text-gray-600">{{ $ct->technicians->pluck('name')->join(', ') ?: '—' }}</td>
                            <td class="px-3 py-2 text-gray-500 whitespace-nowrap">{{ $ct->created_at->format('d M Y') }}</td>
                        </tr>
                        @empty
                        <tr><td colspan="5" class="px-3 py-8 text-center text-gray-400"><i class="fas fa-ticket text-2xl text-gray-200 mb-1 block"></i>Belum ada riwayat tiket.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    @endif

    {{-- Modal Foto --}}
    <div x-show="show" x-cloak
         class="fixed inset-0 z-50 bg-black/70 flex items-center justify-center p-4"
         @click.self="show=false" @keydown.escape.window="show=false">
        <div class="bg-white rounded-2xl w-full max-w-md max-h-[90vh] flex flex-col shadow-2xl overflow-hidden" @click.stop>
            <div class="flex items-center justify-between px-4 py-3 border-b border-gray-100 shrink-0">
                <h3 class="font-semibold text-sm truncate pr-2" x-text="label"></h3>
                <button type="button" @click="show=false"
                        class="shrink-0 w-9 h-9 rounded-full bg-gray-100 text-gray-500 hover:bg-gray-200 hover:text-gray-800 flex items-center justify-center"
                        title="Tutup" aria-label="Tutup">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <div class="bg-gray-50 flex-1 overflow-y-auto flex items-center justify-center">
                <template x-if="src">
                    <img :src="src" :alt="label" class="w-full max-h-[65vh] object-contain">
                </template>
                <template x-if="!src">
                    <div class="flex flex-col items-center justify-center py-12 text-gray-400">
                        <i class="fas fa-image text-4xl mb-2"></i>
                        <div class="text-xs">Belum ada foto</div>
                    </div>
                </template>
            </div>
            <div class="px-4 py-3 border-t border-gray-100 shrink-0 flex items-center gap-2">
                <div x-show="field" class="flex-1">
                    <form :action="formAction" method="POST" enctype="multipart/form-data" @submit="show=false">
                        @csrf
                        <input type="file" x-ref="fotoInput" :name="field" accept="image/*" class="sr-only"
                               @change="$el.closest('form').submit()">
                        {{-- Dua opsi: kamera langsung (capture) atau ambil dari perangkat/galeri --}}
                        <div class="flex gap-2">
                            <button type="button"
                                    @click="$refs.fotoInput.setAttribute('capture','environment'); $refs.fotoInput.click()"
                                    class="flex-1 flex items-center justify-center gap-2 px-4 py-2 rounded-lg bg-emerald-600 text-white hover:bg-emerald-700 text-sm font-medium">
                                <i class="fas fa-camera"></i> Kamera
                            </button>
                            <button type="button"
                                    @click="$refs.fotoInput.removeAttribute('capture'); $refs.fotoInput.click()"
                                    class="flex-1 flex items-center justify-center gap-2 px-4 py-2 rounded-lg border border-blue-300 text-blue-600 hover:bg-blue-50 text-sm font-medium">
                                <i class="fas fa-folder-open"></i> Perangkat
                            </button>
                        </div>
                    </form>
                </div>
                <button type="button" @click="show=false"
                        class="px-4 py-2 rounded-lg bg-gray-100 text-gray-700 text-sm font-medium hover:bg-gray-200"
                        :class="field ? '' : 'flex-1'">
                    Tutup
                </button>
            </div>
        </div>
    </div>

</div>

<script>
function itemsForm() {
    return {
        rows: [{ itemId: '', qty: 1, isOnt: false, max: 999, availableSns: [], selectedSns: [], itemName: '' }],
        addRow() { this.rows.push({ itemId: '', qty: 1, isOnt: false, max: 999, availableSns: [], selectedSns: [], itemName: '' }); },
        // Apakah ada baris LAIN yang sudah memilih barang kategori ONT?
        // Dipakai untuk men-disable opsi ONT di baris lain (maks 1 ONT per pemasangan).
        ontUsedElsewhere(currentIndex) {
            return this.rows.some((r, i) => i !== currentIndex && r.isOnt);
        },
        async onItemChange(i, el) {
            const opt = el.options[el.selectedIndex];
            const cat = opt?.dataset?.category ?? '';
            const max = parseInt(opt?.dataset?.max ?? '0');
            this.rows[i].isOnt = cat === 'ONT';
            this.rows[i].max   = max;
            this.rows[i].qty   = 1;
            this.rows[i].selectedSns = [];
            this.rows[i].availableSns = [];
            if (this.rows[i].isOnt && this.rows[i].itemId) {
                await this.loadSns(i);
            }
        },
        async loadSns(i) {
            if (!this.rows[i].itemId) return;
            try {
                const res = await fetch(`/teknisi/stok-saya/${this.rows[i].itemId}/held-sns`, { headers: { 'Accept': 'application/json' } });
                this.rows[i].availableSns = await res.json();
            } catch (e) { this.rows[i].availableSns = []; }
        },
    };
}
function repairTypesForm(config) {
    const existing = Array.isArray(config?.existing) ? config.existing.map(id => String(id)) : [];
    const swapIds  = Array.isArray(config?.swapIds)  ? config.swapIds.map(id => String(id))  : [];
    const toRows = (ids) => ids.length ? ids.map(id => ({ id: String(id) })) : [{ id: '' }];
    return {
        hasExisting: existing.length > 0,
        // Sudah tersimpan → mulai mode ringkasan; belum ada → langsung form
        editing: existing.length === 0,
        rows: toRows(existing),
        swapIds,
        // ==== State form Ganti Perangkat inline ====
        oldTrxId: '',
        newItemId: '',
        newIsOnt: false,
        newAvailableSns: [],
        newSelectedSn: '',
        // ID jenis perbaikan device-swap yang sedang terpilih (dipakai sbg repair_type_id form ganti)
        get swapTypeId() {
            const ids = this.editing ? this.rows.map(r => String(r.id || '')) : existing;
            return ids.find(id => this.swapIds.includes(id)) || '';
        },
        // Tampilkan form ganti perangkat bila ada jenis device-swap terpilih
        get showSwap() { return this.swapTypeId !== ''; },
        startEdit() {
            this.rows = toRows(existing);
            this.editing = true;
        },
        cancelEdit() {
            this.rows = toRows(existing);
            this.editing = false;
        },
        isUsedElsewhere(typeId, currentIndex) {
            const target = String(typeId);
            return this.rows.some((r, i) => i !== currentIndex && String(r.id || '') === target);
        },
        async onNewItemChange(el) {
            const opt = el.options[el.selectedIndex];
            const cat = opt?.dataset?.category ?? '';
            this.newIsOnt = cat === 'ONT';
            this.newSelectedSn   = '';
            this.newAvailableSns = [];
            if (this.newIsOnt && this.newItemId) {
                try {
                    const res = await fetch(`/teknisi/stok-saya/${this.newItemId}/held-sns`, { headers: { 'Accept': 'application/json' } });
                    this.newAvailableSns = await res.json();
                } catch (e) {}
            }
        },
    };
}
// Form input barang/perangkat manual (di kartu Perangkat Terpasang di Pelanggan)
function manualItemsForm() {
    return {
        showManual: false,
        rows: [{ name: '', category: '', qty: 1, sn: '' }],
        isOnt(row) { return (row.category || '').toUpperCase() === 'ONT'; },
        // Barang dipilih dari dropdown gudang → auto-isi Jenis dari kategori barang
        // (supaya kolom SN otomatis muncul bila jenisnya ONT).
        onItemPick(i, el) {
            const cat = el.options[el.selectedIndex]?.dataset?.category ?? '';
            if (cat) this.rows[i].category = cat;
        },
    };
}
function odpPicker(initialId) {
    return {
        odpId: initialId != null ? String(initialId) : '',
        mapsUrl: '',
        loadingNearest: false,
        nearest: [],
        init() {
            // Set URL Maps awal sesuai ODP tersimpan
            const sel = this.$el.querySelector('select[name="odp_id"]');
            if (sel) this.syncMaps(sel);
        },
        syncMaps(sel) {
            const opt = sel.options[sel.selectedIndex];
            const lat = opt?.dataset?.lat;
            const lng = opt?.dataset?.lng;
            this.mapsUrl = (lat && lng) ? `https://maps.google.com/?q=${lat},${lng}` : '';
        },
        _nmap: null, _center: null,
        async checkNearest() {
            this.loadingNearest = true;
            try {
                const res = await fetch('{{ route('teknisi.tickets.nearest-odp', $ticket->id) . ($companyQuery ?? '') }}', { headers: { 'Accept': 'application/json' } });
                const data = await res.json();
                if (!res.ok) { alert(data.error || 'Gagal mencari ODP terdekat.'); this.nearest = []; return; }
                this.nearest = data.odps || [];
                this._center = data.center || null;
                if (!this.nearest.length) { alert('Tidak ada ODP terdekat ditemukan.'); return; }
                this.$nextTick(() => ensureLeaflet(() => this.renderNearestMap()));
            } catch (e) {
                alert('Gagal mencari ODP terdekat.');
            } finally {
                this.loadingNearest = false;
            }
        },
        renderNearestMap() {
            const el = document.getElementById('nearest-odp-map');
            if (!el || !window.L || !this._center) return;
            if (this._nmap) { this._nmap.remove(); this._nmap = null; }
            const c = this._center;
            const map = L.map(el).setView([c.lat, c.lng], 15);
            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { attribution: '© OpenStreetMap' }).addTo(map);
            const dot = (color) => L.divIcon({ className: '', html: `<span style="display:block;width:14px;height:14px;border-radius:50%;background:${color};border:2px solid #fff;box-shadow:0 0 3px rgba(0,0,0,.4)"></span>`, iconSize:[14,14], iconAnchor:[7,7] });
            const bounds = [[c.lat, c.lng]];
            L.marker([c.lat, c.lng], { icon: dot('#ef4444') }).addTo(map).bindPopup('Pelanggan: ' + (c.name || '-'));
            this.nearest.forEach(o => {
                if (o.lat == null || o.lng == null) return;
                bounds.push([o.lat, o.lng]);
                L.marker([o.lat, o.lng], { icon: dot('#6366f1') }).addTo(map)
                    .bindPopup(`${o.name} · ${o.distance} km · ${o.used}/${o.capacity}`)
                    .on('click', () => this.pickNearest(o));
            });
            if (bounds.length > 1) map.fitBounds(bounds, { padding: [30, 30], maxZoom: 16 });
            setTimeout(() => map.invalidateSize(), 100);
            this._nmap = map;
        },
        pickNearest(o) {
            // Pilih ODP di dropdown + sinkron tombol Maps.
            this.odpId = String(o.id);
            const sel = this.$el.querySelector('select[name="odp_id"]');
            if (sel) { sel.value = String(o.id); this.syncMaps(sel); }
        },
    };
}
// Loader Leaflet on-demand (staff-portal tak memuat Leaflet by default).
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
        // sudah ada tag tapi belum load → tunggu
        const wait = setInterval(() => { if (window.L) { clearInterval(wait); cb(); } }, 100);
    }
}
// Cek status PPPoE live (online/offline + IP sesi & durasi) via MikroTik, async saat load.
(function () {
    const box = document.getElementById('ppp-live');
    if (!box) return;
    const badge   = document.getElementById('ppp-live-badge');
    const detail  = document.getElementById('ppp-live-detail');
    const offline = document.getElementById('ppp-live-offline');

    // Format durasi RouterOS ("1w2d3h4m5s") → tampil apa adanya (sudah manusiawi).
    const setBadge = (html, cls) => { badge.className = 'inline-flex items-center gap-1 px-2 py-0.5 text-[10px] font-medium rounded-full ' + cls; badge.innerHTML = html; };

    fetch(box.dataset.url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
        .then(r => r.ok ? r.json() : Promise.reject())
        .then(d => {
            // Isi nama NAS pada baris "MikroTik / NAS" bila via RADIUS. Bila tak ada NAS live
            // (offline) & sudah ada teks (nama device use_radius) → biarkan, jangan timpa.
            const nasEl = document.getElementById('tek-radius-nas');
            if (nasEl) {
                const v = d.nas || d.nas_ip;
                if (v) { nasEl.textContent = v; nasEl.className = 'text-gray-700'; }
                else if (!nasEl.textContent || nasEl.textContent === 'NAS…') nasEl.textContent = d.online ? '—' : 'tidak aktif';
            }
            const src = d.source === 'radius' ? ' RADIUS' : '';
            if (!d.available) {
                setBadge('<i class="fas fa-question-circle text-[9px]"></i> Tidak diketahui', 'bg-gray-200 text-gray-500');
                return;
            }
            if (d.online) {
                setBadge('<span class="w-1.5 h-1.5 rounded-full bg-green-500"></span> Online' + src, 'bg-green-100 text-green-700');
                document.getElementById('ppp-live-ip').textContent     = d.address || '—';
                document.getElementById('ppp-live-uptime').textContent = d.uptime  || '—';
                detail.classList.remove('hidden');
            } else {
                setBadge('<span class="w-1.5 h-1.5 rounded-full bg-red-500"></span> Offline' + src, 'bg-red-100 text-red-600');
                document.getElementById('ppp-live-reason').textContent = d.last_disconnect_reason || d.last_logged_out || '—';
                offline.classList.remove('hidden');
            }
        })
        .catch(() => setBadge('<i class="fas fa-triangle-exclamation text-[9px]"></i> Gagal cek', 'bg-amber-100 text-amber-700'));
})();

// Baris barang ditambahkan dinamis oleh Alpine (addRow). Enhance dropdown "Pilih Barang"
// pada baris baru agar tetap bisa dicari (baris awal sudah di-enhance saat alpine:initialized).
(function () {
    const cont = document.getElementById('barang-rows');
    if (!cont || !window.MutationObserver) return;
    new MutationObserver(muts => {
        muts.forEach(m => m.addedNodes.forEach(node => {
            if (node.nodeType === 1 && window.enhanceSelects) window.enhanceSelects(node);
        }));
    }).observe(cont, { childList: true });
})();

// Baris "Jenis Perbaikan" (x-for) juga ditambah dinamis → enhance agar dropdown bisa dicari.
(function () {
    const cont = document.getElementById('repair-type-rows');
    if (!cont || !window.MutationObserver) return;
    new MutationObserver(muts => {
        muts.forEach(m => m.addedNodes.forEach(node => {
            if (node.nodeType === 1 && window.enhanceSelects) window.enhanceSelects(node);
        }));
    }).observe(cont, { childList: true });
})();

// Baris input manual perangkat (x-for) — dropdown "Nama perangkat" & "Jenis" bisa dicari
// juga untuk baris yang ditambah dinamis.
(function () {
    const cont = document.getElementById('manual-item-rows');
    if (!cont || !window.MutationObserver) return;
    new MutationObserver(muts => {
        muts.forEach(m => m.addedNodes.forEach(node => {
            if (node.nodeType === 1 && window.enhanceSelects) window.enhanceSelects(node);
        }));
    }).observe(cont, { childList: true });
})();

function photoModal() {
    return {
        show: false,
        src: '',
        label: '',
        field: '',
        formAction: '',
        open(src, label, field, formAction) {
            this.src        = src;
            this.label      = label;
            this.field      = field;
            this.formAction = formAction;
            this.show       = true;
        },
    };
}
</script>

{{-- Dropdown "Pilih ODP" & "Pilih Barang" jadi bisa dicari (enhancer menjaga x-model/@change).
     Select swap perangkat & jenis perbaikan dikecualikan via data-no-search. --}}
@include('partials.searchable-select')
@endsection
