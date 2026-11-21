@extends('layouts.app')
@section('title', 'Detail Tiket Relokasi')
@section('breadcrumb')
<a href="{{ route('relocation-tickets.index') }}" class="text-blue-600 hover:underline">Tiket Relokasi</a>
<span class="mx-2 text-gray-400">/</span>
<span class="text-gray-600">{{ $relocationTicket->ticket_number }}</span>
@endsection

@section('content')
@php
    $t  = $relocationTicket;
    $c  = $t->customer;
    $colors = ['pending'=>'yellow','in_progress'=>'blue','done'=>'green','cancelled'=>'gray'];
    $color  = $colors[$t->status] ?? 'gray';

    $oldPhotos = [
        ['label'=>'Rumah', 'path'=>$c->photo_house],
        ['label'=>'Modem', 'path'=>$c->photo_modem],
        ['label'=>'ODP',   'path'=>$c->photo_odp],
        ['label'=>'FO',    'path'=>$c->photo_fo_power],
        ['label'=>'Speedtest', 'path'=>$c->photo_speedtest],
    ];
    $hasOldPhotos = collect($oldPhotos)->some(fn($p) => $p['path']);
@endphp

<div class="max-w-6xl mx-auto space-y-5">

    {{-- ── Header ─────────────────────────────────────────────────────────── --}}
    <div class="flex items-start justify-between flex-wrap gap-3">
        <div>
            <div class="flex items-center gap-3 flex-wrap">
                <h1 class="text-2xl font-bold text-gray-800">{{ $t->ticket_number }}</h1>
                <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-semibold bg-{{ $color }}-100 text-{{ $color }}-700">
                    {{ $t->status_label }}
                </span>
                @if($t->move_olt)
                <span class="inline-flex items-center gap-1 px-2 py-1 rounded-full text-xs font-medium bg-orange-100 text-orange-700">
                    <i class="fas fa-network-wired text-[10px]"></i> Pindah OLT
                    @if($t->olt_provisioned_at)<i class="fas fa-check-circle text-green-500 ml-1"></i>@endif
                </span>
                @endif
                @if($t->move_odp)
                <span class="inline-flex items-center gap-1 px-2 py-1 rounded-full text-xs font-medium bg-teal-100 text-teal-700">
                    <i class="fas fa-diagram-project text-[10px]"></i> Pindah ODP
                </span>
                @endif
                @if($t->move_zone)
                <span class="inline-flex items-center gap-1 px-2 py-1 rounded-full text-xs font-medium bg-cyan-100 text-cyan-700">
                    <i class="fas fa-map-location-dot text-[10px]"></i> Pindah Zona
                </span>
                @endif
                @if($t->move_mikrotik)
                <span class="inline-flex items-center gap-1 px-2 py-1 rounded-full text-xs font-medium bg-blue-100 text-blue-700">
                    <i class="fas fa-router text-[10px]"></i> Pindah Mikrotik
                    @if($t->mikrotik_provisioned_at)<i class="fas fa-check-circle text-green-500 ml-1"></i>@endif
                </span>
                @endif
            </div>
            <p class="text-gray-500 text-sm mt-1">Dibuat {{ $t->created_at->format('d M Y H:i') }}
                @if($t->creator) oleh <strong>{{ $t->creator->name }}</strong>@endif
            </p>
        </div>
        <div class="flex gap-2 flex-wrap items-center">
            @if($t->status !== 'done' && $t->status !== 'cancelled')
            <button onclick="document.getElementById('complete-modal').classList.remove('hidden')"
                    class="inline-flex items-center gap-2 px-4 py-2 text-sm font-semibold rounded-xl text-white hover:opacity-90"
                    style="background:#16a34a">
                <i class="fas fa-circle-check"></i> Selesaikan
            </button>
            <form method="POST" action="{{ route('relocation-tickets.cancel', $t) }}" onsubmit="return confirm('Batalkan tiket ini?')">
                @csrf @method('PATCH')
                <button type="submit" class="inline-flex items-center gap-2 px-4 py-2 text-sm font-semibold rounded-xl bg-red-50 text-red-600 border border-red-200 hover:bg-red-100">
                    <i class="fas fa-ban"></i> Batalkan
                </button>
            </form>
            @endif
            @if($t->status !== 'cancelled')
            @php $hasTech = $t->technician_ids || $t->technician_id; @endphp
            @if($hasTech)
            <form method="POST" action="{{ route('relocation-tickets.notify-tech', $t) }}">
                @csrf
                <button type="submit" data-confirm="Kirim notifikasi WhatsApp tiket {{ $t->ticket_number }} ke teknisi?"
                        class="inline-flex items-center gap-2 px-4 py-2 text-sm font-medium rounded-xl bg-green-50 text-green-700 border border-green-200 hover:bg-green-100"
                        title="Kirim/kirim ulang notifikasi ke teknisi">
                    <i class="fab fa-whatsapp"></i> Kirim ke Teknisi
                </button>
            </form>
            @endif
            @if($c?->whatsapp_number)
            <form method="POST" action="{{ route('relocation-tickets.notify-customer', $t) }}">
                @csrf
                <button type="submit" data-confirm="Kirim notifikasi WhatsApp tiket {{ $t->ticket_number }} ke pelanggan {{ $c->name }}?"
                        class="inline-flex items-center gap-2 px-4 py-2 text-sm font-medium rounded-xl bg-green-50 text-green-700 border border-green-200 hover:bg-green-100"
                        title="Kirim/kirim ulang notifikasi ke pelanggan">
                    <i class="fab fa-whatsapp"></i> Kirim ke Pelanggan
                </button>
            </form>
            @endif
            @endif
            @if($t->status !== 'done')
            <form method="POST" action="{{ route('relocation-tickets.destroy', $t) }}" onsubmit="return confirm('Hapus tiket ini?')">
                @csrf @method('DELETE')
                <button type="submit" class="inline-flex items-center gap-2 px-4 py-2 text-sm font-medium rounded-xl bg-gray-100 text-gray-600 hover:bg-gray-200">
                    <i class="fas fa-trash"></i>
                </button>
            </form>
            @endif
            {{-- ⋮ menu --}}
            <div class="relative" id="dots-menu-wrap">
                <button onclick="toggleDotsMenu()"
                        class="inline-flex items-center justify-center w-9 h-9 rounded-xl bg-gray-100 text-gray-600 hover:bg-gray-200 text-lg font-bold leading-none">⋮</button>
                <div id="dots-menu"
                     class="hidden absolute right-0 top-full mt-1 z-50 bg-white border border-gray-200 rounded-xl shadow-lg min-w-[180px] py-1">
                    @if($t->status !== 'done' && $t->status !== 'cancelled')
                    <button onclick="openAktivasiModal()"
                            class="w-full text-left px-4 py-2.5 text-sm text-gray-700 hover:bg-purple-50 hover:text-purple-700 flex items-center gap-2">
                        <i class="fas fa-plug w-4 text-center text-purple-500"></i> Aktivasi Ulang
                    </button>
                    @endif
                    <a href="{{ route('customers.show', $c) }}"
                       class="w-full text-left px-4 py-2.5 text-sm text-gray-700 hover:bg-blue-50 hover:text-blue-700 flex items-center gap-2">
                        <i class="fas fa-user w-4 text-center text-blue-500"></i> Lihat Pelanggan
                    </a>
                </div>
            </div>
        </div>
    </div>

    @if(session('success'))
    <div class="bg-green-50 border border-green-200 text-green-700 px-4 py-3 rounded-xl text-sm flex items-center gap-2">
        <i class="fas fa-check-circle"></i> {{ session('success') }}
    </div>
    @endif
    @if(session('error'))
    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-sm flex items-center gap-2">
        <i class="fas fa-exclamation-circle"></i> {{ session('error') }}
    </div>
    @endif

    {{-- ── Main Grid ──────────────────────────────────────────────────────── --}}
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">

        {{-- ════════════ LEFT COLUMN ════════════ --}}
        <div class="lg:col-span-1 space-y-4">

            {{-- Pelanggan --}}
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4 space-y-3">
                <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide">Pelanggan</p>
                <div class="flex items-start gap-3">
                    @if($c->photo_house)
                    <a href="{{ '/storage/'.($c->photo_house) }}" target="_blank" class="shrink-0">
                        <img src="{{ '/storage/'.($c->photo_house) }}" alt="Foto Rumah Lama"
                             class="w-16 h-16 rounded-lg object-cover border border-gray-100">
                    </a>
                    @endif
                    <div>
                        <p class="font-semibold text-gray-800">{{ $c->name ?? '—' }}</p>
                        <p class="text-xs text-gray-500">{{ $c->customer_id ?? '' }}</p>
                        @if($c->whatsapp)
                        <a href="https://wa.me/{{ preg_replace('/\D/','',$c->whatsapp) }}" target="_blank"
                           class="text-xs text-green-600 hover:underline mt-0.5 inline-flex items-center gap-1">
                            <i class="fab fa-whatsapp"></i> {{ $c->whatsapp }}
                        </a>
                        @endif
                    </div>
                </div>
            </div>

            {{-- Teknisi (multi-chip) --}}
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4 space-y-3">
                <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide">Teknisi</p>
                @if($t->status !== 'done' && $t->status !== 'cancelled')
                <form method="POST" action="{{ route('relocation-tickets.assign', $t) }}" id="tech-form">
                    @csrf @method('PATCH')
                    <div id="tech-chips" class="flex flex-wrap gap-1.5 mb-2 empty:hidden"></div>
                    <div id="tech-hidden-inputs"></div>
                    <div class="flex gap-2">
                        <select id="tech-select"
                                class="flex-1 px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-purple-500 bg-white">
                            <option value="">— Tambah Teknisi —</option>
                            @foreach($technicians as $tech)
                            <option value="{{ $tech->id }}" data-name="{{ $tech->name }}">{{ $tech->name }}</option>
                            @endforeach
                        </select>
                        <button type="button" onclick="addTech()" class="px-3 py-2 text-xs rounded-lg bg-purple-100 text-purple-700 hover:bg-purple-200 font-medium">
                            <i class="fas fa-plus"></i>
                        </button>
                    </div>
                    <button type="submit" class="mt-2 w-full px-3 py-2 text-xs font-medium rounded-lg bg-purple-600 text-white hover:bg-purple-700">
                        <i class="fas fa-save mr-1"></i> Simpan Teknisi
                    </button>
                </form>
                <style>
                .tech-chip{display:inline-flex;align-items:center;gap:4px;background:var(--dm-chip-bg,#ede9fe);color:var(--dm-chip-text,#7c3aed);border-radius:999px;padding:2px 8px 2px 10px;font-size:12px;font-weight:500}
                .tech-chip button{background:none;border:none;cursor:pointer;color:var(--dm-chip-text,#7c3aed);opacity:.7;padding:0 0 0 2px;line-height:1}
                .tech-chip button:hover{opacity:1}
                </style>
                @php $currentTechIds = $t->technician_ids ?? ($t->technician_id ? [$t->technician_id] : []); @endphp
                <script>
                const TECHS = @json($technicians->keyBy('id'));
                let selectedTechIds = @json(array_map('intval', $currentTechIds));
                function renderTechChips() {
                    const chips = document.getElementById('tech-chips');
                    const hidden = document.getElementById('tech-hidden-inputs');
                    chips.innerHTML = '';
                    hidden.innerHTML = '';
                    selectedTechIds.forEach(id => {
                        const name = TECHS[id]?.name ?? id;
                        chips.innerHTML += `<span class="tech-chip">${name}<button type="button" onclick="removeTech(${id})">×</button></span>`;
                        hidden.innerHTML += `<input type="hidden" name="technician_ids[]" value="${id}">`;
                    });
                }
                function addTech() {
                    const sel = document.getElementById('tech-select');
                    const id  = parseInt(sel.value);
                    if (!id || selectedTechIds.includes(id)) return;
                    selectedTechIds.push(id);
                    sel.value = '';
                    renderTechChips();
                }
                function removeTech(id) {
                    selectedTechIds = selectedTechIds.filter(i => i !== id);
                    renderTechChips();
                }
                document.addEventListener('DOMContentLoaded', renderTechChips);
                </script>
                @else
                <div class="flex flex-wrap gap-1.5">
                    @foreach($t->techniciansList as $tech)
                    <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-medium bg-purple-100 text-purple-700">
                        {{ $tech->name }}
                    </span>
                    @endforeach
                    @if($t->techniciansList->isEmpty()) <p class="text-sm text-gray-500">Belum ada teknisi</p> @endif
                </div>
                @endif
            </div>

            {{-- Data Teknis Pelanggan --}}
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4 space-y-3">
                <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide">Data Teknis Saat Ini</p>
                <div class="space-y-1.5 text-xs">
                    @if($c->package)
                    <div class="flex gap-2"><span class="text-gray-400 w-20 shrink-0">Paket</span><span class="font-medium text-gray-700">{{ $c->package->name }}</span></div>
                    @endif
                    @if($c->oltDevice)
                    <div class="flex gap-2"><span class="text-gray-400 w-20 shrink-0">OLT</span><span class="font-medium text-gray-700">{{ $c->oltDevice->name }}</span></div>
                    @endif
                    @if($c->olt_port)
                    <div class="flex gap-2"><span class="text-gray-400 w-20 shrink-0">Port OLT</span><span class="font-mono text-gray-700">{{ $c->olt_port }}</span></div>
                    @endif
                    @if($c->olt_ont_id)
                    <div class="flex gap-2"><span class="text-gray-400 w-20 shrink-0">ONT ID</span><span class="font-mono text-gray-700">{{ $c->olt_ont_id }}</span></div>
                    @endif
                    @if($c->olt_sn)
                    <div class="flex gap-2"><span class="text-gray-400 w-20 shrink-0">SN ONT</span><span class="font-mono text-gray-700">{{ $c->olt_sn }}</span></div>
                    @endif
                    @if($c->odp)
                    <div class="flex gap-2"><span class="text-gray-400 w-20 shrink-0">ODP</span><span class="font-medium text-gray-700">{{ $c->odp->name }}</span></div>
                    @endif
                    @if($c->mikrotikDevice)
                    <div class="pt-1 border-t border-gray-50 flex gap-2"><span class="text-gray-400 w-20 shrink-0">Mikrotik</span><span class="font-medium text-gray-700">{{ $c->mikrotikDevice->name }}</span></div>
                    @endif
                    @if($c->pppoe_username)
                    <div class="flex gap-2"><span class="text-gray-400 w-20 shrink-0">PPPoE</span><span class="font-mono text-gray-700">{{ $c->pppoe_username }}</span></div>
                    @endif
                    @if($c->ip_address)
                    <div class="flex gap-2"><span class="text-gray-400 w-20 shrink-0">IP</span><span class="font-mono text-gray-700">{{ $c->ip_address }}</span></div>
                    @endif
                </div>
            </div>

            {{-- Inventaris Perangkat --}}
            @if($customerInventory->isNotEmpty())
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4 space-y-2">
                <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide">Inventaris Perangkat</p>
                <div class="space-y-1.5">
                    @foreach($customerInventory as $inv)
                    <div class="flex items-start gap-2 text-xs">
                        <i class="fas fa-box text-gray-300 mt-0.5 shrink-0"></i>
                        <div>
                            <span class="font-medium text-gray-700">{{ $inv->item->name ?? '—' }}</span>
                            <span class="text-gray-400"> ×{{ $inv->quantity }}</span>
                            @if($inv->sn)
                            <p class="font-mono text-gray-500 text-[10px]">SN: {{ $inv->sn }}</p>
                            @endif
                        </div>
                    </div>
                    @endforeach
                </div>
            </div>
            @endif

            {{-- OLT Info Baru + Aktivasi --}}
            @if($t->move_olt)
            <div class="bg-orange-50 rounded-xl border border-orange-200 p-4 space-y-2">
                <div class="flex items-center justify-between">
                    <p class="text-xs font-semibold text-orange-600 uppercase tracking-wide">OLT Baru</p>
                    @if($t->olt_provisioned_at)
                    <span class="inline-flex items-center gap-1 text-xs text-green-600 font-medium">
                        <i class="fas fa-check-circle"></i> Aktif {{ $t->olt_provisioned_at->format('d/m H:i') }}
                    </span>
                    @endif
                </div>
                <div class="text-xs space-y-1">
                    <div class="flex gap-2"><span class="text-gray-500 w-16 shrink-0">OLT</span><span class="font-medium text-gray-800">{{ $t->newOltDevice->name ?? '—' }}</span></div>
                    <div class="flex gap-2"><span class="text-gray-500 w-16 shrink-0">Port</span><span class="font-mono text-gray-800">{{ $t->new_olt_port ?: '—' }}</span></div>
                    @if($t->new_olt_ont_id)<div class="flex gap-2"><span class="text-gray-500 w-16 shrink-0">ONT ID</span><span class="font-mono text-gray-800">{{ $t->new_olt_ont_id }}</span></div>@endif
                    <div class="flex gap-2"><span class="text-gray-500 w-16 shrink-0">SN ONT</span><span class="font-mono text-gray-700 text-[11px]">{{ $t->new_olt_sn ?: '—' }}</span></div>
                    @if($t->new_olt_type)<div class="flex gap-2"><span class="text-gray-500 w-16 shrink-0">Tipe ONU</span><span class="font-mono text-gray-700">{{ $t->new_olt_type }}</span></div>@endif
                </div>
                @if($t->status !== 'done' && $t->status !== 'cancelled')
                <button onclick="provisionDevice('olt')"
                        id="btn-provision-olt"
                        class="mt-1 w-full inline-flex items-center justify-center gap-2 px-3 py-2 text-xs font-semibold rounded-lg text-white hover:opacity-90"
                        style="background:#ea580c">
                    <i class="fas fa-bolt"></i> Aktivasi ke OLT
                </button>
                <div id="provision-olt-result" class="hidden mt-2 p-2.5 rounded-lg text-xs"></div>
                @endif
            </div>
            @endif

            {{-- ODP Baru (toggle mandiri) --}}
            @if($t->move_odp && $t->newOdp)
            <div class="bg-teal-50 rounded-xl border border-teal-200 p-4">
                <p class="text-xs font-semibold text-teal-600 uppercase tracking-wide mb-1">ODP Baru</p>
                <div class="flex gap-2 text-xs"><span class="text-gray-500 w-16 shrink-0">ODP</span><span class="font-medium text-gray-800">{{ $t->newOdp->name }}</span></div>
            </div>
            @endif

            {{-- Zona Baru (toggle mandiri) --}}
            @if($t->move_zone && $t->newZone)
            <div class="bg-cyan-50 rounded-xl border border-cyan-200 p-4">
                <p class="text-xs font-semibold text-cyan-600 uppercase tracking-wide mb-1">Zona Baru</p>
                <div class="flex gap-2 text-xs"><span class="text-gray-500 w-16 shrink-0">Zona</span><span class="font-medium text-gray-800">{{ $t->newZone->name }}</span></div>
            </div>
            @endif

            {{-- Mikrotik Info Baru + Aktivasi --}}
            @if($t->move_mikrotik)
            <div class="bg-blue-50 rounded-xl border border-blue-200 p-4 space-y-2">
                <div class="flex items-center justify-between">
                    <p class="text-xs font-semibold text-blue-600 uppercase tracking-wide">Mikrotik Baru</p>
                    @if($t->mikrotik_provisioned_at)
                    <span class="inline-flex items-center gap-1 text-xs text-green-600 font-medium">
                        <i class="fas fa-check-circle"></i> Aktif {{ $t->mikrotik_provisioned_at->format('d/m H:i') }}
                    </span>
                    @endif
                </div>
                <div class="text-xs space-y-1">
                    <div class="flex gap-2"><span class="text-gray-500 w-20 shrink-0">Router</span><span class="font-medium text-gray-800">{{ $t->newMikrotik->name ?? '—' }}</span></div>
                    <div class="flex gap-2"><span class="text-gray-500 w-20 shrink-0">PPPoE</span><span class="font-mono text-gray-800">{{ $t->new_pppoe_username ?: '(sama)' }}</span></div>
                    @if($t->new_pppoe_profile)<div class="flex gap-2"><span class="text-gray-500 w-20 shrink-0">Profile</span><span class="font-mono text-gray-700">{{ $t->new_pppoe_profile }}</span></div>@endif
                    @if($t->new_ip_address)<div class="flex gap-2"><span class="text-gray-500 w-20 shrink-0">IP</span><span class="font-mono text-gray-700">{{ $t->new_ip_address }}</span></div>@endif
                </div>
                @if($t->status !== 'done' && $t->status !== 'cancelled')
                <button onclick="provisionDevice('mikrotik')"
                        id="btn-provision-mikrotik"
                        class="mt-1 w-full inline-flex items-center justify-center gap-2 px-3 py-2 text-xs font-semibold rounded-lg text-white hover:opacity-90"
                        style="background:#2563eb">
                    <i class="fas fa-bolt"></i> Aktivasi ke Mikrotik
                </button>
                <div id="provision-mikrotik-result" class="hidden mt-2 p-2.5 rounded-lg text-xs"></div>
                @endif
            </div>
            @endif

            {{-- Catatan --}}
            @if($t->notes)
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4">
                <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide mb-2">Catatan</p>
                <p class="text-sm text-gray-700">{{ $t->notes }}</p>
            </div>
            @endif

            {{-- Selesai --}}
            @if($t->completed_at)
            <div class="bg-green-50 rounded-xl border border-green-200 p-4">
                <p class="text-xs font-semibold text-green-600 uppercase tracking-wide mb-1">Diselesaikan</p>
                <p class="text-sm text-gray-700">{{ $t->completed_at->format('d M Y H:i') }}</p>
            </div>
            @endif
        </div>

        {{-- ════════════ RIGHT COLUMN ════════════ --}}
        <div class="lg:col-span-2 space-y-5">

            {{-- Maps --}}
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4 space-y-3">
                    <div class="flex items-center gap-2">
                        <div class="w-6 h-6 rounded-full bg-red-100 flex items-center justify-center">
                            <i class="fas fa-map-marker-alt text-red-500 text-xs"></i>
                        </div>
                        <p class="text-xs font-semibold text-gray-600 uppercase tracking-wide">Lokasi Lama</p>
                    </div>
                    <div id="map-old" style="height:200px;isolation:isolate;" class="rounded-lg border border-gray-100 overflow-hidden"></div>
                    <p class="text-xs text-gray-600">{{ $t->old_address ?: '—' }}</p>
                    @if($t->old_latitude && $t->old_longitude)
                    <a href="https://maps.google.com/?q={{ $t->old_latitude }},{{ $t->old_longitude }}" target="_blank"
                       class="text-xs text-blue-500 hover:underline inline-flex items-center gap-1">
                        <i class="fas fa-arrow-up-right-from-square"></i> Google Maps
                    </a>
                    @endif
                </div>
                <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4 space-y-3">
                    <div class="flex items-center gap-2">
                        <div class="w-6 h-6 rounded-full bg-green-100 flex items-center justify-center">
                            <i class="fas fa-map-marker-alt text-green-500 text-xs"></i>
                        </div>
                        <p class="text-xs font-semibold text-gray-600 uppercase tracking-wide">Lokasi Baru</p>
                    </div>
                    <div id="map-new" style="height:200px;isolation:isolate;" class="rounded-lg border border-gray-100 overflow-hidden"></div>
                    <p class="text-xs text-gray-600">{{ $t->new_address ?: '—' }}</p>
                    @if($t->new_latitude && $t->new_longitude)
                    <a href="https://maps.google.com/?q={{ $t->new_latitude }},{{ $t->new_longitude }}" target="_blank"
                       class="text-xs text-blue-500 hover:underline inline-flex items-center gap-1">
                        <i class="fas fa-arrow-up-right-from-square"></i> Google Maps
                    </a>
                    @endif
                </div>
            </div>

            {{-- Foto Rumah Baru --}}
            @if($t->new_house_photo_url)
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4 space-y-2">
                <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide">Foto Rumah Tujuan (Baru)</p>
                <a href="{{ $t->new_house_photo_url }}" target="_blank">
                    <img src="{{ $t->new_house_photo_url }}" alt="Foto Rumah Baru"
                         class="w-full rounded-lg object-cover border border-gray-100" style="max-height:220px;">
                </a>
            </div>
            @endif

            {{-- Foto Lapangan Lama (dari data pelanggan) --}}
            @if($hasOldPhotos)
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4">
                <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide mb-3">Foto Lapangan Lama</p>
                <div class="flex flex-wrap gap-2">
                    @foreach($oldPhotos as $photo)
                    @if($photo['path'])
                    <a href="{{ '/storage/'.($photo['path']) }}" target="_blank"
                       class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-lg bg-blue-50 text-blue-600 hover:bg-blue-100 transition-colors">
                        <i class="fas fa-image"></i> {{ $photo['label'] }}
                    </a>
                    @endif
                    @endforeach
                </div>
            </div>
            @endif

            {{-- Foto Lapangan Baru --}}
            @php
            $fieldLabeled = $t->field_photos_labeled;
            $fieldTypes   = [
                'rumah'     => 'Foto Rumah',
                'modem'     => 'Foto Modem',
                'odp'       => 'Foto ODP',
                'fo_power'  => 'Foto Power FO',
                'speedtest' => 'Foto Speedtest',
            ];
            @endphp
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4 space-y-3">
                <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide">Foto Data Lapangan Baru</p>
                <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-5 gap-3">
                    @foreach($fieldTypes as $key => $label)
                    <div class="space-y-1.5">
                        <p class="text-[10px] font-medium text-gray-500 text-center">{{ $label }}</p>
                        @if(isset($fieldLabeled[$key]))
                        <div class="relative group">
                            <a href="{{ $fieldLabeled[$key]['url'] }}" target="_blank">
                                <img src="{{ $fieldLabeled[$key]['url'] }}" alt="{{ $label }}"
                                     class="w-full aspect-square rounded-lg object-cover border border-gray-100 group-hover:opacity-80 transition-opacity">
                            </a>
                            @if($t->status !== 'done' && $t->status !== 'cancelled')
                            <form method="POST" action="{{ route('relocation-tickets.field-photos.delete', $t) }}"
                                  onsubmit="return confirm('Hapus foto ini?')" class="absolute top-1 right-1">
                                @csrf @method('DELETE')
                                <input type="hidden" name="type" value="{{ $key }}">
                                <button type="submit"
                                        class="w-6 h-6 rounded-full bg-red-500 text-white text-xs flex items-center justify-center opacity-0 group-hover:opacity-100 transition-opacity hover:bg-red-600">
                                    <i class="fas fa-times"></i>
                                </button>
                            </form>
                            <form method="POST" action="{{ route('relocation-tickets.field-photos', $t) }}"
                                  enctype="multipart/form-data" id="fp-replace-{{ $key }}">
                                @csrf
                                <input type="file" name="field_photo_{{ $key }}" accept="image/*" class="hidden"
                                       onchange="document.getElementById('fp-replace-{{ $key }}').submit()">
                                <button type="button" onclick="document.getElementById('fp-replace-{{ $key }}').querySelector('input[type=file]').click()"
                                        class="absolute bottom-1 inset-x-1 py-0.5 rounded text-[9px] font-medium bg-black/60 text-white flex items-center justify-center gap-1 opacity-0 group-hover:opacity-100 transition-opacity">
                                    <i class="fas fa-camera"></i> Ganti
                                </button>
                            </form>
                            @endif
                        </div>
                        @else
                            @if($t->status !== 'done' && $t->status !== 'cancelled')
                            <form method="POST" action="{{ route('relocation-tickets.field-photos', $t) }}"
                                  enctype="multipart/form-data" id="fp-form-{{ $key }}">
                                @csrf
                                <input type="file" name="field_photo_{{ $key }}" accept="image/*" class="hidden"
                                       onchange="document.getElementById('fp-form-{{ $key }}').submit()">
                                <button type="button" onclick="document.getElementById('fp-form-{{ $key }}').querySelector('input[type=file]').click()"
                                        class="w-full aspect-square rounded-lg border-2 border-dashed border-gray-200 hover:border-purple-400 flex flex-col items-center justify-center gap-1.5 text-gray-300 hover:text-purple-500 transition-colors bg-gray-50 hover:bg-purple-50">
                                    <i class="fas fa-camera text-xl"></i>
                                    <span class="text-[9px] font-medium">Upload</span>
                                </button>
                            </form>
                            @else
                            <div class="w-full aspect-square rounded-lg border border-gray-100 flex items-center justify-center bg-gray-50">
                                <i class="fas fa-image text-gray-200 text-2xl"></i>
                            </div>
                            @endif
                        @endif
                    </div>
                    @endforeach
                </div>
            </div>

        </div>
    </div>
</div>

{{-- ══ Aktivasi Ulang Modal ══════════════════════════════════════════════ --}}
@if($t->status !== 'done' && $t->status !== 'cancelled')
<div id="aktivasi-modal" class="hidden fixed inset-0 flex items-center justify-center p-4" style="background:rgba(0,0,0,0.5);z-index:9999">
    <div class="bg-white rounded-2xl shadow-xl w-full max-w-2xl max-h-[90vh] overflow-y-auto">
        <div class="p-5 border-b border-gray-100 flex items-center justify-between">
            <div>
                <h3 class="font-bold text-gray-800 flex items-center gap-2"><i class="fas fa-plug text-purple-500"></i> Aktivasi Ulang</h3>
                <p class="text-xs text-gray-500 mt-0.5">Konfigurasi OLT dan Mikrotik untuk lokasi baru</p>
            </div>
            <button onclick="closeAktivasiModal()" class="text-gray-400 hover:text-gray-600 text-xl leading-none">&times;</button>
        </div>
        <form method="POST" action="{{ route('relocation-tickets.activate', $t) }}" class="p-5 space-y-5">
            @csrf @method('PATCH')

            {{-- ── Migrasi OLT ──────────────────────────── --}}
            @php
            $cfg0     = $t->new_olt_config ?? [];
            $isGpon0  = $t->move_olt && $t->new_olt_category === 'gpon';
            $isEpon0  = $t->move_olt && $t->new_olt_category === 'epon';
            @endphp
            <div class="space-y-3">
                <div class="flex items-center justify-between">
                    <p class="text-sm font-semibold text-gray-700">Migrasi OLT</p>
                    <label class="flex items-center gap-2 cursor-pointer select-none">
                        <span class="text-xs text-gray-500">Pindah OLT</span>
                        <div class="relative" onclick="toggleAkOlt()">
                            <input type="checkbox" id="ak-move-olt" name="move_olt" value="1" {{ $t->move_olt ? 'checked' : '' }} class="sr-only">
                            <div id="ak-olt-bg" class="w-9 h-5 rounded-full transition-colors {{ $t->move_olt ? 'bg-purple-500' : 'bg-gray-300' }}"></div>
                            <div id="ak-olt-dot" class="absolute top-0.5 left-0.5 w-4 h-4 bg-white rounded-full shadow transition-transform {{ $t->move_olt ? 'translate-x-4' : '' }}"></div>
                        </div>
                    </label>
                </div>
                <div id="ak-olt-form" class="{{ $t->move_olt ? '' : 'hidden' }} space-y-3">
                    {{-- OLT --}}
                    <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide">OLT</p>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-medium text-gray-600 mb-1">OLT Type</label>
                            <select name="new_olt_category" id="ak-olt-type" onchange="onAkOltTypeChange()"
                                    class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-purple-500 bg-white">
                                <option value="">— Pilih Tipe —</option>
                                <option value="gpon" {{ $t->new_olt_category === 'gpon' ? 'selected' : '' }}>GPON</option>
                                <option value="epon" {{ $t->new_olt_category === 'epon' ? 'selected' : '' }}>EPON</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-600 mb-1">OLT Device</label>
                            <div class="flex gap-1.5">
                                <select name="new_olt_device_id" id="ak-olt-device" onchange="onAkOltDeviceChange()"
                                        class="flex-1 px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-purple-500 bg-white">
                                    <option value="">— Pilih OLT —</option>
                                    @foreach($oltDevices as $olt)
                                    <option value="{{ $olt->id }}" data-type="{{ $olt->device_type }}"
                                            {{ $t->new_olt_device_id == $olt->id ? 'selected' : '' }}>{{ $olt->name }}</option>
                                    @endforeach
                                </select>
                                <button type="button" id="ak-btn-unconfig" onclick="fetchUnconfigOnts()"
                                        style="{{ $isGpon0 && $t->new_olt_device_id ? '' : 'display:none;' }}white-space:nowrap;padding:6px 10px;font-size:11px;background:#4f46e5;color:#fff;border-radius:8px;border:none;cursor:pointer;font-weight:500">
                                    <i class="fas fa-satellite-dish"></i> ONU Unconfig
                                </button>
                            </div>
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-600 mb-1">OLT Port</label>
                            <div class="flex gap-1">
                                <input type="text" name="new_olt_port" id="ak-olt-port" value="{{ $t->new_olt_port }}"
                                       class="flex-1 px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-purple-500 font-mono"
                                       placeholder="0/1/1">
                                <button type="button" onclick="checkAkPorts()"
                                        class="px-2 py-2 text-xs rounded-lg bg-gray-100 hover:bg-purple-100 text-gray-600 hover:text-purple-700" title="Cek port">
                                    <i class="fas fa-list-check"></i>
                                </button>
                            </div>
                            <div id="ak-ports-panel" class="hidden mt-2 p-3 bg-gray-50 rounded-lg border border-gray-200 text-xs">
                                <p class="font-medium text-gray-600 mb-1.5">Port terpakai:</p>
                                <div id="ak-ports-list" class="flex flex-wrap gap-1"></div>
                            </div>
                        </div>
                        <div id="ak-field-ont-id" class="{{ $isGpon0 ? '' : 'hidden' }}">
                            <label class="block text-xs font-medium text-gray-600 mb-1">OLT ONT ID</label>
                            <div class="flex gap-1.5">
                                <input type="text" name="new_olt_ont_id" id="ak-olt-ont-id" value="{{ $t->new_olt_ont_id }}"
                                       class="flex-1 px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-purple-500 font-mono"
                                       placeholder="1">
                                <button type="button" id="ak-btn-detect-ontid" onclick="detectAkFreeOntId()"
                                        style="{{ ($isGpon0 && $t->new_olt_port) ? '' : 'display:none;' }}white-space:nowrap;padding:6px 10px;font-size:11px;background:#0891b2;color:#fff;border-radius:8px;border:none;cursor:pointer;font-weight:500">
                                    <i class="fas fa-search"></i> Deteksi
                                </button>
                            </div>
                        </div>
                        <div id="ak-field-onu-name" class="{{ $isGpon0 ? '' : 'hidden' }}">
                            <label class="block text-xs font-medium text-gray-600 mb-1">ONU Name</label>
                            <input type="text" name="new_onu_name" id="ak-onu-name" value="{{ $cfg0['onu_name'] ?? $t->customer->name ?? '' }}"
                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-purple-500 font-mono"
                                   placeholder="nama-pelanggan">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-600 mb-1">Modem SN</label>
                            <input type="text" name="new_olt_sn" id="ak-olt-sn" value="{{ $t->new_olt_sn }}"
                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-purple-500 font-mono"
                                   placeholder="Serial number">
                        </div>
                    </div>

                    {{-- ONU Unconfig panel --}}
                    <div id="ak-unconfig-panel" style="display:none;border:1px solid #e0e7ff;border-radius:10px;overflow:hidden">
                        <div style="background:#eef2ff;padding:8px 12px;display:flex;align-items:center;justify-content:space-between">
                            <span style="font-size:12px;font-weight:600;color:#3730a3"><i class="fas fa-list-ul mr-1"></i> ONU Belum Terdaftar</span>
                            <button type="button" onclick="fetchUnconfigOnts(true)"
                                    style="font-size:11px;background:none;border:none;color:#6366f1;cursor:pointer;padding:2px 6px">
                                <i class="fas fa-sync-alt"></i> Refresh
                            </button>
                        </div>
                        <div id="ak-unconfig-body" style="padding:10px 12px;max-height:200px;overflow-y:auto;background:#fff;font-size:11px">Memuat...</div>
                    </div>

                    {{-- Konfigurasi Service ONU (GPON only) --}}
                    <div id="ak-gpon-config" class="{{ $isGpon0 ? '' : 'hidden' }}">
                        <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide mb-2">Konfigurasi Service ONU</p>
                        <div class="grid grid-cols-2 md:grid-cols-3 gap-3">
                            <div>
                                <label class="block text-xs font-medium text-gray-600 mb-1">Gemport</label>
                                <input type="number" min="0" name="new_olt_gemport" value="{{ $cfg0['gemport'] ?? 1 }}"
                                       class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-purple-500" placeholder="1">
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-gray-600 mb-1">Tcont</label>
                                <input type="number" min="0" name="new_olt_tcont" value="{{ $cfg0['tcont'] ?? 1 }}"
                                       class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-purple-500" placeholder="1">
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-gray-600 mb-1">Service Port</label>
                                <input type="number" min="0" name="new_olt_service_port" value="{{ $cfg0['service_port'] ?? 1 }}"
                                       class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-purple-500" placeholder="1">
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-gray-600 mb-1">Vport</label>
                                <input type="number" min="0" name="new_olt_vport" value="{{ $cfg0['vport'] ?? 1 }}"
                                       class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-purple-500" placeholder="1">
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-gray-600 mb-1">Service</label>
                                <input type="number" min="0" name="new_olt_service" value="{{ $cfg0['service'] ?? 1 }}"
                                       class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-purple-500" placeholder="1">
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-gray-600 mb-1">Profile</label>
                                <input type="text" name="new_olt_profile" value="{{ $cfg0['profile'] ?? 'PANDAWA' }}"
                                       class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-purple-500 font-mono" placeholder="PANDAWA">
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-gray-600 mb-1">VLAN</label>
                                <select name="new_olt_vlan" id="ak-vlan" onchange="akSyncVlan('ak-vlan','ak-uservlan')"
                                        class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-purple-500 bg-white">
                                    <option value="">— Pilih VLAN —</option>
                                    @foreach($vlans as $vlan)
                                    <option value="{{ $vlan->vlan_id }}" {{ ($cfg0['vlan'] ?? null) == $vlan->vlan_id ? 'selected' : '' }}>
                                        {{ $vlan->vlan_id }}{{ $vlan->name ? ' — '.$vlan->name : '' }}
                                    </option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-gray-600 mb-1">User VLAN</label>
                                <select name="new_olt_user_vlan" id="ak-uservlan" onchange="akSyncVlan('ak-uservlan','ak-vlan')"
                                        class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-purple-500 bg-white">
                                    <option value="">— Pilih User VLAN —</option>
                                    @foreach($vlans as $vlan)
                                    <option value="{{ $vlan->vlan_id }}" {{ ($cfg0['user_vlan'] ?? null) == $vlan->vlan_id ? 'selected' : '' }}>
                                        {{ $vlan->vlan_id }}{{ $vlan->name ? ' — '.$vlan->name : '' }}
                                    </option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-span-2 md:col-span-1">
                                <label class="block text-xs font-medium text-gray-600 mb-1">Tipe ONU <span class="text-gray-400">(hardware)</span></label>
                                <input type="text" name="new_olt_type" value="{{ $t->new_olt_type ?? 'ALL' }}"
                                       class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-purple-500 font-mono"
                                       placeholder="ZTE-F601, ALL">
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <hr class="border-gray-100">

            {{-- ── Migrasi ODP (toggle mandiri, lepas dari OLT) ──── --}}
            <div class="space-y-3">
                <div class="flex items-center justify-between">
                    <p class="text-sm font-semibold text-gray-700">Migrasi ODP</p>
                    <label class="flex items-center gap-2 cursor-pointer select-none">
                        <span class="text-xs text-gray-500">Pindah ODP</span>
                        <div class="relative" onclick="toggleAkOdp()">
                            <input type="checkbox" id="ak-move-odp" name="move_odp" value="1" {{ $t->move_odp ? 'checked' : '' }} class="sr-only">
                            <div id="ak-odp-bg" class="w-9 h-5 rounded-full transition-colors {{ $t->move_odp ? 'bg-purple-500' : 'bg-gray-300' }}"></div>
                            <div id="ak-odp-dot" class="absolute top-0.5 left-0.5 w-4 h-4 bg-white rounded-full shadow transition-transform {{ $t->move_odp ? 'translate-x-4' : '' }}"></div>
                        </div>
                    </label>
                </div>
                <div id="ak-odp-form" class="{{ $t->move_odp ? '' : 'hidden' }}">
                    <label class="block text-xs font-medium text-gray-600 mb-1">ODP Baru</label>
                    <select name="new_odp_id"
                            class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-purple-500 bg-white">
                        <option value="">— Pilih ODP —</option>
                        @foreach($odps as $odp)
                        <option value="{{ $odp->id }}" {{ $t->new_odp_id == $odp->id ? 'selected' : '' }}>{{ $odp->name }}</option>
                        @endforeach
                    </select>
                    <p class="text-[11px] text-gray-400 mt-1">Ubah ODP pelanggan tanpa harus memindahkan OLT.</p>
                </div>
            </div>

            <hr class="border-gray-100">

            {{-- ── Migrasi Zona (toggle mandiri) ─────────────────── --}}
            <div class="space-y-3">
                <div class="flex items-center justify-between">
                    <p class="text-sm font-semibold text-gray-700">Migrasi Zona</p>
                    <label class="flex items-center gap-2 cursor-pointer select-none">
                        <span class="text-xs text-gray-500">Pindah Zona</span>
                        <div class="relative" onclick="toggleAkZone()">
                            <input type="checkbox" id="ak-move-zone" name="move_zone" value="1" {{ $t->move_zone ? 'checked' : '' }} class="sr-only">
                            <div id="ak-zone-bg" class="w-9 h-5 rounded-full transition-colors {{ $t->move_zone ? 'bg-purple-500' : 'bg-gray-300' }}"></div>
                            <div id="ak-zone-dot" class="absolute top-0.5 left-0.5 w-4 h-4 bg-white rounded-full shadow transition-transform {{ $t->move_zone ? 'translate-x-4' : '' }}"></div>
                        </div>
                    </label>
                </div>
                <div id="ak-zone-form" class="{{ $t->move_zone ? '' : 'hidden' }}">
                    <label class="block text-xs font-medium text-gray-600 mb-1">Zona Baru</label>
                    <select name="new_zone_id"
                            class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-purple-500 bg-white">
                        <option value="">— Pilih Zona —</option>
                        @foreach($zones as $z)
                        <option value="{{ $z->id }}" {{ $t->new_zone_id == $z->id ? 'selected' : '' }}>{{ $z->name }}</option>
                        @endforeach
                    </select>
                    <p class="text-[11px] text-gray-400 mt-1">Zona lama: {{ $t->customer->zone->name ?? '—' }}</p>
                </div>
            </div>

            <hr class="border-gray-100">

            {{-- ── Migrasi Mikrotik ──────────────────────────────── --}}
            <div class="space-y-3">
                <div class="flex items-center justify-between">
                    <p class="text-sm font-semibold text-gray-700">Migrasi Mikrotik</p>
                    <label class="flex items-center gap-2 cursor-pointer select-none">
                        <span class="text-xs text-gray-500">Pindah Mikrotik</span>
                        <div class="relative" onclick="toggleAkMikrotik()">
                            <input type="checkbox" id="ak-move-mikrotik" name="move_mikrotik" value="1" {{ $t->move_mikrotik ? 'checked' : '' }} class="sr-only">
                            <div id="ak-mt-bg" class="w-9 h-5 rounded-full transition-colors {{ $t->move_mikrotik ? 'bg-purple-500' : 'bg-gray-300' }}"></div>
                            <div id="ak-mt-dot" class="absolute top-0.5 left-0.5 w-4 h-4 bg-white rounded-full shadow transition-transform {{ $t->move_mikrotik ? 'translate-x-4' : '' }}"></div>
                        </div>
                    </label>
                </div>
                <div id="ak-mikrotik-form" class="{{ $t->move_mikrotik ? '' : 'hidden' }} grid grid-cols-1 md:grid-cols-2 gap-3">
                    <div class="md:col-span-2">
                        <label class="block text-xs font-medium text-gray-600 mb-1">Router Mikrotik Baru</label>
                        <select name="new_mikrotik_device_id"
                                class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-purple-500 bg-white">
                            <option value="">— Pilih Mikrotik —</option>
                            @foreach($mikrotikDevices as $mt)
                            <option value="{{ $mt->id }}" {{ $t->new_mikrotik_device_id == $mt->id ? 'selected' : '' }}>{{ $mt->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
            </div>

            <div class="flex gap-3 justify-end pt-2">
                <button type="button" onclick="closeAktivasiModal()"
                        class="px-4 py-2 text-sm rounded-xl border border-gray-300 text-gray-600 hover:bg-gray-50">Batal</button>
                <button type="submit" class="px-5 py-2 text-sm font-semibold rounded-xl text-white hover:opacity-90" style="background:#7c3aed">
                    <i class="fas fa-save mr-1"></i> Simpan Aktivasi
                </button>
            </div>
        </form>
    </div>
</div>
@endif

{{-- ══ Complete Modal ════════════════════════════════════════════════════ --}}
@if($t->status !== 'done' && $t->status !== 'cancelled')
<div id="complete-modal" class="hidden fixed inset-0 flex items-center justify-center p-4" style="background:rgba(0,0,0,0.5);z-index:9999">
    <div class="bg-white rounded-2xl shadow-xl w-full max-w-xl max-h-[90vh] overflow-y-auto">
        <div class="p-5 border-b border-gray-100 flex items-center justify-between">
            <div>
                <h3 class="font-bold text-gray-800">Selesaikan Tiket Relokasi</h3>
                <p class="text-xs text-gray-500 mt-0.5">Konfirmasi lokasi baru pelanggan</p>
            </div>
            <button onclick="document.getElementById('complete-modal').classList.add('hidden')"
                    class="text-gray-400 hover:text-gray-600 text-xl leading-none">&times;</button>
        </div>
        <form method="POST" action="{{ route('relocation-tickets.complete', $t) }}" class="p-5 space-y-4">
            @csrf @method('PATCH')
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Alamat Baru <span class="text-red-500">*</span></label>
                <textarea name="new_address" rows="2" required
                          class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-green-500"
                          placeholder="Konfirmasi alamat baru">{{ $t->new_address }}</textarea>
            </div>
            <div class="flex items-center gap-2">
                <button type="button" onclick="setCompleteMode('search')" id="cm-btn-search"
                        class="px-3 py-1.5 text-xs rounded-lg font-medium border bg-green-600 text-white border-green-600">
                    <i class="fas fa-search mr-1"></i> Cari Alamat
                </button>
                <button type="button" onclick="setCompleteMode('gmaps')" id="cm-btn-gmaps"
                        class="px-3 py-1.5 text-xs rounded-lg font-medium border bg-white text-gray-600 border-gray-300">
                    <i class="fas fa-link mr-1"></i> Link Google Maps
                </button>
            </div>
            <div id="cm-panel-search">
                <input type="text" id="cm-search-input" placeholder="Cari alamat..."
                       class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-green-500">
            </div>
            <div id="cm-panel-gmaps" class="hidden flex gap-2">
                <input type="text" id="cm-gmaps-url" placeholder="Tempel link Google Maps..."
                       class="flex-1 px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-green-500">
                <button type="button" onclick="parseCmGmaps()"
                        class="px-3 py-2 text-xs font-medium rounded-lg bg-green-600 text-white hover:bg-green-700">Ambil</button>
            </div>
            <input type="hidden" name="new_latitude"  id="cm-lat"  value="{{ $t->new_latitude }}">
            <input type="hidden" name="new_longitude" id="cm-lng"  value="{{ $t->new_longitude }}">
            <div class="rounded-lg border border-gray-200 overflow-hidden" style="isolation:isolate">
                <div id="cm-map" style="height:200px;"></div>
            </div>
            <p class="text-xs text-gray-500">Koordinat: <span id="cm-coords" class="font-mono">
                {{ $t->new_latitude ? number_format($t->new_latitude,6).', '.number_format($t->new_longitude,6) : 'Klik peta untuk memilih' }}</span>
            </p>
            <div class="flex gap-3 justify-end pt-2">
                <button type="button" onclick="document.getElementById('complete-modal').classList.add('hidden')"
                        class="px-4 py-2 text-sm rounded-xl border border-gray-300 text-gray-600 hover:bg-gray-50">Batal</button>
                <button type="submit" class="px-5 py-2 text-sm font-semibold rounded-xl text-white hover:opacity-90" style="background:#16a34a">
                    <i class="fas fa-circle-check mr-1"></i> Selesaikan & Simpan
                </button>
            </div>
        </form>
    </div>
</div>
@endif


@push('scripts')
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"/>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
@php
$oltDevicesJs = $oltDevices->map(fn($d) => ['id' => $d->id, 'name' => $d->name, 'type' => $d->device_type])->values();
@endphp
<script>
const oldLat = {{ $t->old_latitude ?? 'null' }};
const oldLng = {{ $t->old_longitude ?? 'null' }};
const newLat  = {{ $t->new_latitude  ?? 'null' }};
const newLng  = {{ $t->new_longitude ?? 'null' }};
const oltDevicesList = {!! json_encode($oltDevicesJs) !!};
const oltPortsUrl   = '{{ route('relocation-tickets.olt-ports') }}';
const provisionOltUrl      = '{{ route('relocation-tickets.provision-olt', $t) }}';
const provisionMikrotikUrl = '{{ route('relocation-tickets.provision-mikrotik', $t) }}';
const csrfToken = document.querySelector('meta[name=csrf-token]')?.content ?? '';

document.addEventListener('DOMContentLoaded', () => {
    const mapOld = L.map('map-old').setView(oldLat ? [oldLat, oldLng] : [-2.5, 118], oldLat ? 15 : 5);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {attribution:'© OSM'}).addTo(mapOld);
    if (oldLat) L.marker([oldLat, oldLng]).addTo(mapOld).bindPopup('Lokasi Lama').openPopup();

    const mapNew = L.map('map-new').setView(newLat ? [newLat, newLng] : (oldLat ? [oldLat, oldLng] : [-2.5, 118]), newLat ? 15 : (oldLat ? 13 : 5));
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {attribution:'© OSM'}).addTo(mapNew);
    if (newLat) L.marker([newLat, newLng]).addTo(mapNew).bindPopup('Lokasi Baru').openPopup();

    @if($t->status !== 'done' && $t->status !== 'cancelled')
    window.cmMap = L.map('cm-map').setView(newLat ? [newLat, newLng] : (oldLat ? [oldLat, oldLng] : [-2.5, 118]), newLat ? 15 : (oldLat ? 13 : 5));
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {attribution:'© OSM'}).addTo(window.cmMap);
    window.cmMarker = newLat ? L.marker([newLat, newLng]).addTo(window.cmMap) : null;
    window.cmMap.on('click', e => setCmCoords(e.latlng.lat, e.latlng.lng));
    document.getElementById('cm-search-input').addEventListener('keydown', e => {
        if (e.key === 'Enter') { e.preventDefault(); searchCmAddr(); }
    });
    @endif

    document.addEventListener('click', e => {
        if (!e.target.closest('#dots-menu-wrap')) document.getElementById('dots-menu').classList.add('hidden');
    });
});

// ── Dots menu ──────────────────────────────────────────────────
function toggleDotsMenu() { document.getElementById('dots-menu').classList.toggle('hidden'); }

// ── Aktivasi modal ─────────────────────────────────────────────
function openAktivasiModal() {
    document.getElementById('dots-menu').classList.add('hidden');
    document.getElementById('aktivasi-modal').classList.remove('hidden');
}
function closeAktivasiModal() { document.getElementById('aktivasi-modal').classList.add('hidden'); }

function toggleAkOlt() {
    const cb = document.getElementById('ak-move-olt');
    cb.checked = !cb.checked;
    const show = cb.checked;
    document.getElementById('ak-olt-form').classList.toggle('hidden', !show);
    document.getElementById('ak-olt-bg').className  = 'w-9 h-5 rounded-full transition-colors ' + (show ? 'bg-purple-500' : 'bg-gray-300');
    document.getElementById('ak-olt-dot').className = 'absolute top-0.5 left-0.5 w-4 h-4 bg-white rounded-full shadow transition-transform ' + (show ? 'translate-x-4' : '');
    if (!show) { document.getElementById('ak-ports-panel').classList.add('hidden'); document.getElementById('ak-unconfig-panel').style.display = 'none'; }
}
function toggleAkMikrotik() {
    const cb = document.getElementById('ak-move-mikrotik');
    cb.checked = !cb.checked;
    const show = cb.checked;
    document.getElementById('ak-mikrotik-form').classList.toggle('hidden', !show);
    document.getElementById('ak-mt-bg').className  = 'w-9 h-5 rounded-full transition-colors ' + (show ? 'bg-purple-500' : 'bg-gray-300');
    document.getElementById('ak-mt-dot').className = 'absolute top-0.5 left-0.5 w-4 h-4 bg-white rounded-full shadow transition-transform ' + (show ? 'translate-x-4' : '');
}
function toggleAkOdp() {
    const cb = document.getElementById('ak-move-odp');
    cb.checked = !cb.checked;
    const show = cb.checked;
    document.getElementById('ak-odp-form').classList.toggle('hidden', !show);
    document.getElementById('ak-odp-bg').className  = 'w-9 h-5 rounded-full transition-colors ' + (show ? 'bg-purple-500' : 'bg-gray-300');
    document.getElementById('ak-odp-dot').className = 'absolute top-0.5 left-0.5 w-4 h-4 bg-white rounded-full shadow transition-transform ' + (show ? 'translate-x-4' : '');
}
function toggleAkZone() {
    const cb = document.getElementById('ak-move-zone');
    cb.checked = !cb.checked;
    const show = cb.checked;
    document.getElementById('ak-zone-form').classList.toggle('hidden', !show);
    document.getElementById('ak-zone-bg').className  = 'w-9 h-5 rounded-full transition-colors ' + (show ? 'bg-purple-500' : 'bg-gray-300');
    document.getElementById('ak-zone-dot').className = 'absolute top-0.5 left-0.5 w-4 h-4 bg-white rounded-full shadow transition-transform ' + (show ? 'translate-x-4' : '');
}

function onAkOltTypeChange() {
    const cat    = document.getElementById('ak-olt-type').value;
    const target = cat === 'gpon' ? 'olt' : (cat === 'epon' ? 'lainnya' : null);
    const sel    = document.getElementById('ak-olt-device');
    sel.innerHTML = '<option value="">— Pilih OLT —</option>';
    if (target) {
        oltDevicesList.filter(d => d.type === target).forEach(d => {
            const o = document.createElement('option'); o.value = d.id; o.textContent = d.name; sel.appendChild(o);
        });
    }
    const isGpon = cat === 'gpon';
    document.getElementById('ak-btn-unconfig').style.display     = 'none';
    document.getElementById('ak-unconfig-panel').style.display   = 'none';
    document.getElementById('ak-ports-panel').classList.add('hidden');
    document.getElementById('ak-field-ont-id').classList.toggle('hidden', !isGpon);
    document.getElementById('ak-field-onu-name').classList.toggle('hidden', !isGpon);
    document.getElementById('ak-gpon-config').classList.toggle('hidden', !isGpon);
    if (!isGpon) document.getElementById('ak-btn-detect-ontid').style.display = 'none';
}

function onAkOltDeviceChange() {
    const cat    = document.getElementById('ak-olt-type').value;
    const devId  = document.getElementById('ak-olt-device').value;
    const isGpon = cat === 'gpon';
    document.getElementById('ak-btn-unconfig').style.display   = (isGpon && devId) ? 'inline-block' : 'none';
    if (!devId) document.getElementById('ak-unconfig-panel').style.display = 'none';
}

function selectUnconfigOnt(port, ontId, sn) {
    document.getElementById('ak-olt-port').value  = port;
    document.getElementById('ak-olt-ont-id').value = ontId;
    if (sn) document.getElementById('ak-olt-sn').value = sn;
    document.getElementById('ak-unconfig-panel').style.display = 'none';
    if (port) document.getElementById('ak-btn-detect-ontid').style.display = 'inline-block';
}

async function fetchUnconfigOnts(refresh = false) {
    const deviceId = document.getElementById('ak-olt-device').value;
    if (!deviceId) return;
    const panel = document.getElementById('ak-unconfig-panel');
    const body  = document.getElementById('ak-unconfig-body');
    panel.style.display = 'block';
    body.innerHTML = '<p style="color:#9ca3af;text-align:center;font-size:12px"><i class="fas fa-spinner fa-spin mr-1"></i> Memuat data ONU...</p>';
    try {
        const url = `/olt/${deviceId}/unconfig-onts` + (refresh ? '?refresh=1' : '');
        const res  = await fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
        const data = await res.json();
        if (!data.success || !data.onts?.length) {
            body.innerHTML = '<p style="color:#9ca3af;text-align:center;font-size:12px">Tidak ada ONU unconfig ditemukan.</p>';
            return;
        }
        let html = '<table style="width:100%;font-size:11px;border-collapse:collapse">'
                 + '<thead><tr style="background:#f5f3ff;color:#5b21b6">'
                 + '<th style="padding:5px 8px;text-align:left">SN / ID</th>'
                 + '<th style="padding:5px 8px;text-align:left">Port</th>'
                 + '<th style="padding:5px 8px;text-align:left">Type</th>'
                 + '<th style="padding:5px 8px"></th>'
                 + '</tr></thead><tbody>';
        data.onts.forEach(ont => {
            html += `<tr style="border-top:1px solid #ede9fe">
                <td style="padding:5px 8px;font-family:monospace;color:#1e1b4b">${ont.sn ?? ont.id ?? '—'}</td>
                <td style="padding:5px 8px;color:#374151">${ont.port ?? '—'}</td>
                <td style="padding:5px 8px;color:#374151">${ont.type ?? '—'}</td>
                <td style="padding:5px 8px;text-align:right">
                    <button type="button" onclick="selectUnconfigOnt('${ont.port ?? ''}','${ont.id ?? ''}','${ont.sn ?? ''}')"
                            style="padding:3px 8px;font-size:11px;background:#4f46e5;color:#fff;border-radius:6px;border:none;cursor:pointer">Pilih</button>
                </td>
            </tr>`;
        });
        html += '</tbody></table>';
        if (data.cached) html += `<p style="color:#9ca3af;font-size:10px;margin-top:6px;text-align:right">Cache: ${data.cached_at}</p>`;
        body.innerHTML = html;
    } catch(e) {
        body.innerHTML = '<p style="color:#ef4444;text-align:center;font-size:12px">Gagal mengambil data ONU.</p>';
    }
}

async function detectAkFreeOntId() {
    const deviceId = document.getElementById('ak-olt-device').value;
    const port     = document.getElementById('ak-olt-port').value.trim();
    const btn      = document.getElementById('ak-btn-detect-ontid');
    if (!deviceId || !port) return;
    const orig = btn.innerHTML;
    btn.disabled  = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i>';
    try {
        const res  = await fetch(`/olt/${deviceId}/onts-cached`, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
        const data = await res.json();
        const onts = data.onts ?? [];
        const used = new Set();
        onts.forEach(o => { if ((o.port ?? '') === port) { const id = parseInt(o.id ?? o.ont_id ?? ''); if (!isNaN(id)) used.add(id); } });
        let free = null;
        for (let i = 1; i <= 128; i++) { if (!used.has(i)) { free = i; break; } }
        if (free !== null) {
            document.getElementById('ak-olt-ont-id').value = free;
            btn.style.background = '#16a34a';
            btn.innerHTML = '<i class="fas fa-check"></i> ' + free;
            setTimeout(() => { btn.style.background = '#0891b2'; btn.innerHTML = '<i class="fas fa-search"></i> Deteksi'; btn.disabled = false; }, 3000);
        } else {
            btn.innerHTML = orig; btn.disabled = false;
            alert('Tidak ada ONT ID kosong pada port ini.');
        }
    } catch(e) { btn.innerHTML = orig; btn.disabled = false; }
}

function akSyncVlan(srcId, dstId) {
    const val = document.getElementById(srcId).value;
    const dst = document.getElementById(dstId);
    if (val && dst.value !== val) dst.value = val;
}

function checkAkPorts() {
    const oltId = document.getElementById('ak-olt-device').value;
    if (!oltId) { alert('Pilih OLT terlebih dahulu'); return; }
    const panel = document.getElementById('ak-ports-panel');
    const list  = document.getElementById('ak-ports-list');
    list.innerHTML = '<span class="text-gray-400">Memuat...</span>';
    panel.classList.remove('hidden');
    fetch(oltPortsUrl + '?olt_device_id=' + oltId)
        .then(r => r.json()).then(data => {
            const ports = data.used_ports;
            if (!ports.length) {
                list.innerHTML = '<span class="text-green-600 font-medium">Belum ada port terpakai</span>';
            } else {
                list.innerHTML = ports.map(p => `<span class="inline-flex items-center px-2 py-0.5 rounded bg-red-100 text-red-700 font-mono">${p}</span>`).join('');
                list.innerHTML += '<p class="w-full mt-1 text-gray-400">Port di atas sudah terpakai — pilih port lain.</p>';
            }
        });
}

// ── Provision ─────────────────────────────────────────────────
function provisionDevice(type) {
    const url = type === 'olt' ? provisionOltUrl : provisionMikrotikUrl;
    const btn  = document.getElementById('btn-provision-' + type);
    const res  = document.getElementById('provision-' + type + '-result');
    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Memproses...';
    res.classList.add('hidden');

    fetch(url, {method:'POST', headers:{'X-CSRF-TOKEN': csrfToken, 'Content-Type':'application/json'}})
        .then(r => r.json())
        .then(data => {
            res.classList.remove('hidden');
            if (data.success) {
                res.className = 'mt-2 p-2.5 rounded-lg text-xs bg-green-50 border border-green-200 text-green-700';
                res.innerHTML = '<i class="fas fa-check-circle mr-1"></i>' + data.message;
                if (data.output) res.innerHTML += `<pre class="mt-1 text-[10px] text-green-600 whitespace-pre-wrap">${data.output}</pre>`;
                setTimeout(() => location.reload(), 2000);
            } else {
                res.className = 'mt-2 p-2.5 rounded-lg text-xs bg-red-50 border border-red-200 text-red-700';
                res.innerHTML = '<i class="fas fa-exclamation-circle mr-1"></i>' + data.message;
                if (data.output) res.innerHTML += `<pre class="mt-1 text-[10px] text-red-500 whitespace-pre-wrap">${data.output}</pre>`;
            }
        })
        .catch(() => {
            res.classList.remove('hidden');
            res.className = 'mt-2 p-2.5 rounded-lg text-xs bg-red-50 border border-red-200 text-red-700';
            res.innerHTML = '<i class="fas fa-exclamation-circle mr-1"></i> Gagal menghubungi server.';
        })
        .finally(() => {
            btn.disabled = false;
            btn.innerHTML = '<i class="fas fa-bolt"></i> Aktivasi ke ' + (type === 'olt' ? 'OLT' : 'Mikrotik');
        });
}

// ── Complete modal ─────────────────────────────────────────────
function setCmCoords(lat, lng) {
    document.getElementById('cm-lat').value = lat;
    document.getElementById('cm-lng').value = lng;
    document.getElementById('cm-coords').textContent = lat.toFixed(6) + ', ' + lng.toFixed(6);
    if (window.cmMarker) window.cmMap.removeLayer(window.cmMarker);
    window.cmMarker = L.marker([lat, lng]).addTo(window.cmMap);
    window.cmMap.setView([lat, lng], 15);
}
function setCompleteMode(mode) {
    document.getElementById('cm-panel-search').classList.toggle('hidden', mode !== 'search');
    document.getElementById('cm-panel-gmaps').classList.toggle('hidden', mode !== 'gmaps');
    document.getElementById('cm-btn-search').className = 'px-3 py-1.5 text-xs rounded-lg font-medium border ' + (mode === 'search' ? 'bg-green-600 text-white border-green-600' : 'bg-white text-gray-600 border-gray-300');
    document.getElementById('cm-btn-gmaps').className  = 'px-3 py-1.5 text-xs rounded-lg font-medium border ' + (mode === 'gmaps'  ? 'bg-green-600 text-white border-green-600' : 'bg-white text-gray-600 border-gray-300');
}
function searchCmAddr() {
    const q = document.getElementById('cm-search-input').value.trim();
    if (!q) return;
    fetch(`https://nominatim.openstreetmap.org/search?q=${encodeURIComponent(q)}&format=json&limit=1`)
        .then(r => r.json()).then(d => {
            if (!d.length) { alert('Alamat tidak ditemukan'); return; }
            setCmCoords(parseFloat(d[0].lat), parseFloat(d[0].lon));
        });
}
function parseCmGmaps() {
    const url = document.getElementById('cm-gmaps-url').value.trim();
    if (!url) return;
    fetch('/util/resolve-gmaps?url=' + encodeURIComponent(url))
        .then(r => r.json()).then(d => {
            if (d.lat && d.lng) setCmCoords(d.lat, d.lng);
            else alert(d.error || 'URL tidak valid');
        });
}

@if($errors->any())
document.getElementById('aktivasi-modal')?.classList.remove('hidden');
@endif
</script>
@endpush
@endsection
