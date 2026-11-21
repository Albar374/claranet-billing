@extends('layouts.app')
@section('title', 'Tiket Pemasangan')
@section('breadcrumb')
<span class="text-gray-400"><i class="fas fa-screwdriver-wrench mr-1"></i> Tiket Pemasangan</span>
@endsection

@section('content')
<div class="space-y-4">

    <div class="flex items-center justify-between flex-wrap gap-3">
        <h1 class="text-xl font-bold text-gray-800">Tiket Pemasangan</h1>
    </div>

    @if(session('success'))
    <div class="bg-green-50 border border-green-200 text-green-700 px-4 py-3 rounded-xl text-sm">{{ session('success') }}</div>
    @endif
    @if(session('error'))
    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-sm">{{ session('error') }}</div>
    @endif

    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">

        {{-- Bulk action bar. CATATAN: BUKAN <form> — dulu <form> POST membungkus toolbar
             sehingga input search/filter (form GET yang ter-nesting) malah ikut POST ke
             bulk-delete → search tidak jalan. Bulk delete kini bangun form sendiri via JS. --}}
        <div id="bulk-form-install">
        <div id="bulk-bar-install" class="hidden px-4 py-2.5 border-b items-center gap-3" style="background:#fef2f2;border-color:#fecaca">
            <span class="text-sm font-medium" style="color:#b91c1c"><span id="bulk-count-install">0</span> tiket dipilih</span>
            <button type="button" id="bulk-delete-btn-install"
                    class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-lg"
                    style="background:#dc2626;color:#fff"
                    onmouseover="this.style.background='#b91c1c'" onmouseout="this.style.background='#dc2626'">
                <i class="fas fa-trash"></i> Hapus yang Dipilih
            </button>
            <button type="button" id="bulk-cancel-install" class="text-xs ml-auto" style="color:#ef4444">
                Batal
            </button>
        </div>

        {{-- Toolbar --}}
        <div class="px-4 py-3 border-b border-gray-100 flex flex-wrap items-center gap-3">
            <form method="GET" action="{{ route('installation-tickets.index') }}" class="flex items-center gap-2 flex-1 min-w-0 flex-wrap">
                <div class="relative flex-1 max-w-xs">
                    <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-xs"></i>
                    <input type="text" name="search" value="{{ request('search') }}" placeholder="Cari nama / no. tiket / teknisi..."
                           class="w-full pl-8 pr-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <button type="submit"
                        class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg text-sm font-semibold text-white bg-blue-600 hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-blue-500">
                    <i class="fas fa-filter text-xs"></i> Filter
                </button>
                <select name="status" onchange="this.form.submit()"
                        class="border border-gray-200 rounded-lg text-sm px-3 py-2 focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                    <option value="">Semua Status</option>
                    <option value="open"        {{ request('status')=='open'        ? 'selected':'' }}>Open</option>
                    <option value="in_progress" {{ request('status')=='in_progress' ? 'selected':'' }}>In Progress</option>
                    <option value="resolved"    {{ request('status')=='resolved'    ? 'selected':'' }}>Resolved</option>
                    <option value="closed"      {{ request('status')=='closed'      ? 'selected':'' }}>Closed</option>
                </select>
                <input type="month" name="month" value="{{ request('month') }}" onchange="this.form.submit()"
                       class="border border-gray-200 rounded-lg text-sm px-3 py-2 focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                <select name="per_page" onchange="this.form.submit()"
                        class="border border-gray-200 rounded-lg text-sm px-2 py-2 focus:outline-none focus:ring-2 focus:ring-blue-500">
                    @foreach([10,25,50,100] as $n)
                    <option value="{{ $n }}" {{ request('per_page',10)==$n ? 'selected':'' }}>{{ $n }} / hal</option>
                    @endforeach
                </select>
                @if(request('search') || request('status') || request('month'))
                <a href="{{ route('installation-tickets.index') }}" class="text-xs text-gray-500 hover:text-gray-700">Reset</a>
                @endif
            </form>
        </div>

        {{-- Mobile card list (Teknisi only) --}}
        @if($isTechnician ?? false)
        <div class="sm:hidden divide-y divide-gray-200">
            @forelse($tickets as $ticket)
            @php
            $p2 = $ticket->prospect;
            $stMap2 = ['open'=>['bg-yellow-100 text-yellow-700','Open'],'in_progress'=>['bg-blue-100 text-blue-700','In Progress'],'resolved'=>['bg-green-100 text-green-700','Resolved'],'closed'=>['bg-gray-100 text-gray-500','Closed']];
            [$stCls2,$stLbl2] = $stMap2[$ticket->status] ?? ['bg-gray-100 text-gray-500',$ticket->status];
            @endphp
            <div class="p-4">
                <div class="flex items-start justify-between gap-2 mb-2">
                    <div class="min-w-0">
                        <p class="font-semibold text-gray-800 text-sm leading-tight">{{ $p2?->name ?? '—' }}</p>
                        <p class="font-mono text-xs text-gray-400 mt-0.5">{{ $ticket->ticket_number }}</p>
                    </div>
                    <a href="{{ route('installation-tickets.show', $ticket) }}"
                       class="flex-shrink-0 inline-flex items-center gap-1 px-2.5 py-1.5 bg-blue-50 text-blue-700 text-xs font-semibold rounded-lg hover:bg-blue-100">
                        <i class="fas fa-eye"></i> Detail
                    </a>
                </div>
                @if($p2?->package || $p2?->zone)
                <p class="text-xs text-gray-500 mb-1.5">
                    @if($p2?->package)<span class="font-medium">{{ $p2->package->name }}</span>@endif
                    @if($p2?->zone) &middot; {{ $p2->zone->name }}@endif
                </p>
                @endif
                <div class="flex flex-wrap items-center gap-1.5">
                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium {{ $stCls2 }}">{{ $stLbl2 }}</span>
                    <span class="text-xs text-gray-400 ml-auto">{{ $ticket->created_at->format('d M Y') }}</span>
                </div>
            </div>
            @empty
            <div class="py-12 text-center text-gray-400 text-sm">Belum ada tiket pemasangan.</div>
            @endforelse
        </div>
        @endif

        {{-- Table --}}
        <div class="{{ ($isTechnician ?? false) ? 'hidden sm:block' : '' }} overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-gray-500 text-xs uppercase tracking-wide">
                    <tr>
                        <th class="px-4 py-1.5 w-10"><input type="checkbox" id="check-all-install" class="w-4 h-4 text-blue-600 rounded border-gray-300"></th>
                        <th class="px-4 py-1.5 text-left">Calon Pelanggan</th>
                        <th class="px-4 py-1.5 text-left">Paket</th>
                        <th class="px-4 py-1.5 text-left">Zona</th>
                        <th x-show="$store.display.appMode === 'technical'" x-cloak class="px-4 py-1.5 text-left">PPPoE</th>
                        <th x-show="$store.display.appMode === 'technical'" x-cloak class="px-4 py-1.5 text-left">Redaman</th>
                        <th class="px-4 py-1.5 text-left">Teknisi</th>
                        <th class="px-4 py-1.5 text-center">Status</th>
                        <th class="px-4 py-1.5 text-left">Dibuat</th>
                        <th class="px-4 py-1.5 text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($tickets as $ticket)
                    @php $p = $ticket->prospect; @endphp
                    <tr class="border-t border-gray-100 hover:bg-gray-50 transition-colors">
                        <td class="px-4 py-1.5">
                            <input type="checkbox" name="ids[]" value="{{ $ticket->id }}" class="row-check-install w-4 h-4 text-blue-600 rounded border-gray-300">
                        </td>
                        <td class="px-4 py-1.5">
                            @if($p)
                            <div class="font-medium text-gray-800">{{ $p->name }}</div>
                            @if($p->whatsapp)
                            <div class="text-xs text-gray-400"><i class="fab fa-whatsapp text-green-500 mr-1"></i>{{ $p->whatsapp }}</div>
                            @endif
                            @if($p->address)
                            <div class="text-xs text-gray-400 mt-0.5 max-w-xs truncate" title="{{ $p->address }}">
                                <i class="fas fa-location-dot text-[10px] mr-1 text-gray-300"></i>{{ $p->address }}
                            </div>
                            @endif
                            @else
                            <span class="text-gray-400 text-xs">—</span>
                            @endif
                        </td>
                        <td class="px-4 py-1.5">
                            @if($p?->package)
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-blue-50 text-blue-700">
                                {{ $p->package->name }}
                            </span>
                            @else
                            <span class="text-gray-400 text-xs">—</span>
                            @endif
                        </td>
                        <td class="px-4 py-1.5 text-xs text-gray-600">{{ $p?->zone->name ?? '—' }}</td>
                        {{-- Mode "Technical": PPPoE + redaman ONU dari database (lihat TicketController::ticketTechInfo()) --}}
                        @include('tickets.partials.tech-cells', ['techData' => $techInfo[$ticket->id] ?? null, 'ticketRx' => $ticket->technician_rx, 'pad' => 'px-4 py-1.5'])
                        <td class="px-4 py-1.5">
                            <div class="flex flex-wrap gap-1 items-center">
                                @forelse($ticket->technicians as $tech)
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-purple-50 text-purple-700">{{ $tech->name }}</span>
                                @empty
                                <span class="text-gray-400 text-xs">—</span>
                                @endforelse
                                <button type="button"
                                        onclick="openTechModal({{ $ticket->id }}, {{ json_encode($ticket->technicians->pluck('id')) }})"
                                        style="display:inline-flex;align-items:center;gap:4px;padding:3px 8px;font-size:11px;background:#f5f3ff;color:#7c3aed;border:1px solid #ddd6fe;border-radius:6px;cursor:pointer;font-weight:500;margin-left:4px"
                                        onmouseover="this.style.background='#ede9fe'" onmouseout="this.style.background='#f5f3ff'"
                                        title="Edit Teknisi">
                                    <i class="fas fa-pen" style="font-size:9px"></i> Edit
                                </button>
                            </div>
                        </td>
                        <td class="px-4 py-1.5 text-center">
                            @php
                                $isServiceActivated = $ticket->activated_at !== null;
                                $isCustomerActivated = $ticket->prospect?->status === 'activated';
                            @endphp
                            <div class="flex flex-col items-center gap-1">
                                <button type="button"
                                        onclick="openStatusModal({{ $ticket->id }}, '{{ $ticket->status }}')"
                                        class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium {{ $ticket->status_color }} hover:opacity-80 cursor-pointer">
                                    {{ match($ticket->status) {
                                        'open'        => 'Open',
                                        'in_progress' => 'In Progress',
                                        'resolved'    => 'Resolved',
                                        'closed'      => 'Closed',
                                        default       => $ticket->status
                                    } }}
                                </button>
                                @if($isServiceActivated && !$isCustomerActivated)
                                <span style="display:inline-flex;align-items:center;gap:4px;padding:2px 8px;border-radius:999px;font-size:11px;font-weight:500;background:#ecfdf5;color:#065f46;border:1px solid #a7f3d0">
                                    <span style="width:6px;height:6px;border-radius:50%;background:#10b981;display:inline-block;animation:pulse 2s infinite"></span> Layanan Sudah Aktif
                                </span>
                                @elseif($isCustomerActivated)
                                <span style="display:inline-flex;align-items:center;gap:4px;padding:2px 8px;border-radius:999px;font-size:11px;font-weight:500;background:#eff6ff;color:#1d4ed8;border:1px solid #bfdbfe">
                                    <i class="fas fa-user-check" style="font-size:9px"></i> Pelanggan Aktif
                                </span>
                                @endif
                            </div>
                        </td>
                        <td class="px-4 py-1.5 text-xs text-gray-400">{{ $ticket->created_at->format('d M Y') }}</td>
                        <td class="px-4 py-1.5 text-center">
                            <div class="relative inline-block" x-data="{ open: false, top: 0, right: 0, bottom: 0, dropUp: false }">
                                <button @click.stop="
                                            const r = $el.getBoundingClientRect();
                                            right = window.innerWidth - r.right;
                                            // Buka ke ATAS bila ruang di bawah kurang & ruang di atas cukup,
                                            // supaya menu tidak terpotong tepi bawah layar.
                                            const estH = 340;
                                            dropUp = (window.innerHeight - r.bottom) < estH && r.top > (window.innerHeight - r.bottom);
                                            if (dropUp) { bottom = window.innerHeight - r.top + 4; top = 0; }
                                            else { top = r.bottom + 4; bottom = 0; }
                                            open = !open"
                                        class="p-1.5 rounded-lg text-gray-400 hover:text-gray-700 hover:bg-gray-100 transition-colors">
                                    <i class="fas fa-ellipsis-v"></i>
                                </button>
                                <div x-show="open" @click.outside="open = false" x-transition
                                     :style="`position:fixed;${dropUp ? 'bottom:'+bottom+'px' : 'top:'+top+'px'};right:${right}px;z-index:9999;width:192px;max-height:80vh;overflow-y:auto`"
                                     class="bg-white border border-gray-200 rounded-xl shadow-lg overflow-hidden">
                                    <a href="{{ route('installation-tickets.show', $ticket) }}"
                                       class="flex items-center gap-2.5 px-4 py-2.5 text-sm text-gray-700 hover:bg-gray-50">
                                        <i class="fas fa-eye w-4 text-blue-500"></i> Detail
                                    </a>
                                    <button type="button"
                                            @click="open = false; openEditModal({{ $ticket->id }})"
                                            class="w-full flex items-center gap-2.5 px-4 py-2.5 text-sm text-gray-700 hover:bg-gray-50">
                                        <i class="fas fa-edit w-4 text-gray-500"></i> Edit
                                    </button>
                                    @php
                                        $copyLoc = ($p && $p->latitude && $p->longitude)
                                            ? 'https://maps.google.com/?q='.$p->latitude.','.$p->longitude
                                            : '';
                                        $copyPayload = [
                                            'customer_id' => $ticket->ticket_number,
                                            'name'        => $p?->name ?? '',
                                            'whatsapp'    => $p?->whatsapp ?? '',
                                            'zone'        => $p?->zone?->name ?? '',
                                            'pppoe'       => $p?->pppoe_username ?? '',
                                            'address'     => $p?->address ?? '',
                                            'location'    => $copyLoc,
                                        ];
                                    @endphp
                                    <button type="button"
                                            @click.stop="open = false; window._custCopyData = {{ \Illuminate\Support\Js::from($copyPayload) }}; window.custCopy && window.custCopy();"
                                            class="w-full flex items-center gap-2.5 px-4 py-2.5 text-sm text-gray-700 hover:bg-gray-50">
                                        <i class="fas fa-copy w-4 text-emerald-500"></i> Salin Data
                                    </button>
                                    <div class="border-t border-gray-100"></div>
                                    <button type="button"
                                            @click="open = false; openFieldPhotoModal({{ $ticket->id }}, '{{ addslashes($ticket->ticket_number) }}')"
                                            class="w-full flex items-center gap-2.5 px-4 py-2.5 text-sm text-gray-700 hover:bg-blue-50">
                                        <i class="fas fa-camera w-4 text-blue-500"></i> Data Lapangan
                                    </button>
                                    @if(!$isServiceActivated)
                                    <button type="button"
                                            @click="open = false; openActivateModal({{ $ticket->id }}, '{{ addslashes($ticket->ticket_number) }}', {{ json_encode($ticket->prospect ? $ticket->prospect->only(['name','address','connection_type','pppoe_username','pppoe_password','ip_address','netmask','gateway','dns','modem_sn','mikrotik_device_id','use_radius','olt_device_id','olt_type','olt_port','olt_ont_id','billing_date','join_date','vlan','user_vlan','odp_id']) : (object)[]) }}, '{{ addslashes($ticket->prospect?->name ?? '') }}')"
                                            class="w-full flex items-center gap-2.5 px-4 py-2.5 text-sm text-gray-700 hover:bg-gray-50">
                                        <i class="fas fa-bolt w-4 text-green-500"></i> Aktivasi Layanan
                                    </button>
                                    @endif
                                    @if($isServiceActivated && !$isCustomerActivated)
                                    {{-- Aktifkan: invoice tetap dibuat, TANPA notifikasi WA --}}
                                    <form id="form-convert-{{ $ticket->id }}" method="POST" action="{{ route('installation-tickets.convert-customer', $ticket) }}">
                                        @csrf
                                        <button type="button"
                                                onclick="confirmDialog('Aktifkan {{ addslashes($p?->name ?? '') }} sebagai pelanggan? Invoice tetap dibuat, tanpa mengirim notifikasi WA.', function(){ document.getElementById('form-convert-{{ $ticket->id }}').submit(); }, 'Ya, Aktifkan')"
                                                class="w-full flex items-center gap-2.5 px-4 py-2.5 text-sm text-gray-700 hover:bg-gray-50">
                                            <i class="fas fa-user-plus w-4 text-teal-500"></i> Aktifkan Pelanggan
                                        </button>
                                    </form>
                                    {{-- Aktifkan & buat invoice + kirim notifikasi WA --}}
                                    <form id="form-convert-inv-{{ $ticket->id }}" method="POST" action="{{ route('installation-tickets.convert-customer', $ticket) }}">
                                        @csrf
                                        <input type="hidden" name="send_invoice" value="1">
                                        <button type="button"
                                                onclick="confirmDialog('Aktifkan {{ addslashes($p?->name ?? '') }} sebagai pelanggan dan kirim notifikasi WA invoice?', function(){ document.getElementById('form-convert-inv-{{ $ticket->id }}').submit(); }, 'Ya, Aktifkan & Kirim')"
                                                class="w-full flex items-center gap-2.5 px-4 py-2.5 text-sm text-gray-700 hover:bg-gray-50">
                                            <i class="fab fa-whatsapp w-4 text-emerald-500"></i> Aktifkan &amp; Kirim Invoice
                                        </button>
                                    </form>
                                    @endif
                                    @if($isCustomerActivated)
                                    @php
                                        $photosComplete = $ticket->photo_modem && $ticket->photo_odp && $ticket->photo_fo_power && $ticket->photo_speedtest;
                                        $missingPhotos  = collect([
                                            !$ticket->photo_modem     ? 'Modem'     : null,
                                            !$ticket->photo_odp       ? 'ODP'       : null,
                                            !$ticket->photo_fo_power  ? 'Power FO'  : null,
                                            !$ticket->photo_speedtest ? 'Speedtest' : null,
                                        ])->filter()->values()->all();
                                        $confirmMsg = $photosComplete
                                            ? "Tutup tiket {$ticket->ticket_number} dan pindahkan ke laporan pemasangan?"
                                            : "Foto data lapangan belum lengkap (".implode(', ', $missingPhotos)."). Tetap tutup tiket {$ticket->ticket_number}?";
                                    @endphp
                                    <div class="border-t border-gray-100"></div>
                                    <form id="form-close-{{ $ticket->id }}" method="POST" action="{{ route('installation-tickets.close', $ticket) }}">
                                        @csrf
                                        <button type="button"
                                                onclick="confirmDialog(@js($confirmMsg), function(){ document.getElementById('form-close-{{ $ticket->id }}').submit(); }, 'Ya, Tutup Tiket')"
                                                class="w-full flex items-start gap-2.5 px-4 py-2.5 text-sm hover:bg-green-50 text-left" style="color:#065f46">
                                            <i class="fas fa-flag-checkered w-4 mt-0.5 {{ $photosComplete ? 'text-green-600' : 'text-amber-500' }}"></i>
                                            <div>
                                                <span class="block">Close Tiket</span>
                                                @if(!$photosComplete)
                                                <span class="block text-[10px] text-amber-600 mt-0.5">
                                                    <i class="fas fa-camera mr-0.5"></i> Foto belum lengkap ({{ count($missingPhotos) }})
                                                </span>
                                                @endif
                                            </div>
                                        </button>
                                    </form>
                                    @endif
                                    @if(!$isServiceActivated)
                                    <div class="border-t border-gray-100"></div>
                                    <form id="form-pending-{{ $ticket->id }}" method="POST" action="{{ route('installation-tickets.pending', $ticket) }}">
                                        @csrf
                                        <button type="button"
                                                onclick="confirmDialog('Batalkan tiket {{ $ticket->ticket_number }} dan pindahkan {{ addslashes($p?->name ?? '') }} ke Pelanggan Pending?', function(){ document.getElementById('form-pending-{{ $ticket->id }}').submit(); }, 'Ya, Pending')"
                                                class="w-full flex items-center gap-2.5 px-4 py-2.5 text-sm hover:bg-amber-50" style="color:#92400e">
                                            <i class="fas fa-user-clock w-4"></i> Pending Tiket
                                        </button>
                                    </form>
                                    @endif
                                    <div class="border-t border-gray-100"></div>
                                    <form method="POST" action="{{ route('installation-tickets.notify-tech', $ticket) }}">
                                        @csrf
                                        <button type="submit" class="w-full flex items-center gap-2.5 px-4 py-2.5 text-sm text-gray-700 hover:bg-green-50">
                                            <i class="fab fa-whatsapp w-4 text-green-500"></i> Kirim ke Teknisi
                                        </button>
                                    </form>
                                    <form method="POST" action="{{ route('installation-tickets.notify-customer', $ticket) }}">
                                        @csrf
                                        <button type="submit" class="w-full flex items-center gap-2.5 px-4 py-2.5 text-sm text-gray-700 hover:bg-green-50">
                                            <i class="fab fa-whatsapp w-4 text-green-500"></i> Kirim ke Pelanggan
                                        </button>
                                    </form>
                                    <div class="border-t border-gray-100"></div>
                                    <form id="form-del-{{ $ticket->id }}" method="POST" action="{{ route('installation-tickets.destroy', $ticket) }}">
                                        @csrf @method('DELETE')
                                        <button type="button"
                                                onclick="confirmDialog('Hapus tiket {{ $ticket->ticket_number }}?', function(){ document.getElementById('form-del-{{ $ticket->id }}').submit(); }, 'Ya, Hapus')"
                                                class="w-full flex items-center gap-2.5 px-4 py-2.5 text-sm hover:bg-red-50" style="color:#dc2626">
                                            <i class="fas fa-trash w-4"></i> Hapus
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="10" class="px-4 py-12 text-center text-gray-400">
                            <i class="fas fa-screwdriver-wrench text-4xl mb-3 block text-gray-300"></i>
                            {{ request('search') || request('status') ? 'Tidak ada hasil pencarian.' : 'Belum ada tiket pemasangan.' }}
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($tickets->hasPages())
        <div class="px-4 py-3 border-t border-gray-100">{{ $tickets->links() }}</div>
        @endif
        </div>{{-- /#bulk-form-install --}}
    </div>
</div>

{{-- Modal Edit Tiket --}}
<div id="modal-edit-install" class="hidden fixed inset-0 flex items-center justify-center p-4" style="z-index:9999;background:rgba(0,0,0,0.5)">
    <div class="bg-white rounded-xl shadow-xl w-full max-w-2xl flex flex-col" style="max-height:90vh">
        <div class="flex items-center justify-between px-5 py-3.5 border-b border-gray-100 shrink-0">
            <div>
                <h3 class="font-semibold text-gray-800 text-sm">Edit Tiket Pemasangan</h3>
                <p id="edit-ticket-number" class="text-xs text-gray-400 mt-0.5"></p>
            </div>
            <button onclick="closeEditModal()" class="text-gray-400 hover:text-gray-600 text-lg leading-none">&times;</button>
        </div>
        <form id="edit-install-form" method="POST" class="flex flex-col flex-1 overflow-hidden">
            @csrf @method('PUT')
            <div class="px-5 py-4 space-y-4 overflow-y-auto flex-1">

                <div>
                    <label class="block text-xs font-semibold text-gray-700 mb-1.5">Judul <span class="text-red-500">*</span></label>
                    <input type="text" name="title" id="ei_title" required
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>

                <div>
                    <label class="block text-xs font-semibold text-gray-700 mb-1.5">Deskripsi</label>
                    <textarea name="description" id="ei_description" rows="3"
                              class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 resize-none"
                              placeholder="Detail pekerjaan pemasangan..."></textarea>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-1.5">Prioritas</label>
                        <select name="priority" id="ei_priority"
                                class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                            <option value="low">Low</option>
                            <option value="medium">Medium</option>
                            <option value="high">High</option>
                            <option value="critical">Critical</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-1.5">Status</label>
                        <select name="status" id="ei_status"
                                class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                            <option value="open">Open</option>
                            <option value="in_progress">In Progress</option>
                            <option value="resolved">Resolved</option>
                        </select>
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-gray-700 mb-1.5">
                        <i class="fas fa-user-tag text-blue-500 mr-1"></i> Penugasan
                        <span class="text-[10px] font-normal text-gray-400">(teknisi &amp; reseller)</span>
                    </label>
                    <div id="ei_asg_badges" class="flex flex-wrap gap-1.5 mb-2 min-h-[24px]"></div>
                    <div class="relative" id="ei_asg_container">
                        <div class="flex items-center px-3 py-2 border border-gray-300 rounded-lg bg-white focus-within:ring-2 focus-within:ring-blue-500">
                            <i class="fas fa-search text-gray-400 text-xs mr-2"></i>
                            <input type="text" id="ei_asg_search" autocomplete="off"
                                   class="flex-1 outline-none text-sm bg-transparent"
                                   placeholder="Cari teknisi atau reseller…">
                            <i class="fas fa-chevron-down text-gray-400 text-xs"></i>
                        </div>
                        <div id="ei_asg_list" class="hidden absolute left-0 right-0 mt-1 bg-white border border-gray-200 rounded-lg shadow-lg z-20 max-h-60 overflow-y-auto">
                            @if(!$technicians->isEmpty())
                            <div class="ei-asg-group px-3 py-1 text-[10px] font-bold uppercase tracking-wider text-blue-600 bg-blue-50 border-b border-blue-100" data-group="teknisi">
                                <i class="fas fa-screwdriver-wrench mr-1"></i> Teknisi
                            </div>
                            @foreach($technicians as $tech)
                            <div class="ei-asg-opt flex items-center gap-2 px-3 py-2 hover:bg-blue-50 cursor-pointer text-sm"
                                 data-type="teknisi" data-id="{{ $tech->id }}" data-name="{{ $tech->name }}">
                                <div class="w-4 h-4 rounded border-2 border-gray-300 flex items-center justify-center shrink-0 ei-asg-check"></div>
                                <i class="fas fa-screwdriver-wrench text-blue-500 text-xs"></i>
                                <span class="flex-1">{{ $tech->name }}</span>
                                <span class="text-[10px] px-1.5 py-0.5 rounded bg-blue-100 text-blue-600 font-medium">Teknisi</span>
                            </div>
                            @endforeach
                            @endif

                            @if(!empty($resellers) && $resellers->isNotEmpty())
                            <div class="ei-asg-group px-3 py-1 text-[10px] font-bold uppercase tracking-wider text-purple-600 bg-purple-50 border-b border-t border-purple-100" data-group="reseller">
                                <i class="fas fa-handshake mr-1"></i> Reseller
                            </div>
                            @foreach($resellers as $rs)
                            <div class="ei-asg-opt flex items-center gap-2 px-3 py-2 hover:bg-purple-50 cursor-pointer text-sm"
                                 data-type="reseller" data-id="{{ $rs->id }}" data-name="{{ $rs->name }}">
                                <div class="w-4 h-4 rounded border-2 border-gray-300 flex items-center justify-center shrink-0 ei-asg-check"></div>
                                <i class="fas fa-handshake text-purple-500 text-xs"></i>
                                <span class="flex-1">{{ $rs->name }}</span>
                                <span class="text-[10px] px-1.5 py-0.5 rounded bg-purple-100 text-purple-600 font-medium">Reseller</span>
                            </div>
                            @endforeach
                            @endif

                            <div id="ei_asg_empty" class="hidden px-3 py-3 text-center text-xs text-gray-400">Tidak ada hasil.</div>
                        </div>
                    </div>
                    <div id="ei_asg_inputs"></div>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-gray-700 mb-1.5">Catatan Teknisi</label>
                    <textarea name="technician_notes" id="ei_notes" rows="2"
                              class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 resize-none"
                              placeholder="Catatan hasil pengecekan..."></textarea>
                </div>

            </div>
            <div class="flex justify-end gap-2 px-5 py-3.5 border-t border-gray-100 shrink-0">
                <button type="button" onclick="closeEditModal()"
                        class="px-4 py-2 border border-gray-200 rounded-lg text-xs hover:bg-gray-50">Batal</button>
                <button type="submit" class="px-4 py-2 text-xs font-semibold rounded-lg"
                        style="background:#2563eb;color:#fff"
                        onmouseover="this.style.background='#1d4ed8'" onmouseout="this.style.background='#2563eb'">
                    <i class="fas fa-save mr-1"></i> Simpan
                </button>
            </div>
        </form>
    </div>
</div>

{{-- Modal Update Status --}}
<div id="modal-status" class="hidden fixed inset-0 flex items-center justify-center p-4" style="z-index:9999;background:rgba(0,0,0,0.5)">
    <div class="bg-white rounded-xl shadow-xl w-full max-w-xs">
        <div class="flex items-center justify-between px-5 py-3.5 border-b border-gray-100">
            <h3 class="font-semibold text-gray-800 text-sm">Update Status Tiket</h3>
            <button onclick="document.getElementById('modal-status').classList.add('hidden')" class="text-gray-400 hover:text-gray-600 text-lg leading-none">&times;</button>
        </div>
        <form id="status-form" method="POST" class="px-5 py-4 space-y-3">
            @csrf @method('PUT')
            <div>
                <label class="block text-xs font-medium text-gray-700 mb-1.5">Status</label>
                <select name="status" id="sf_status"
                        class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                    <option value="open">Open</option>
                    <option value="in_progress">In Progress</option>
                    <option value="resolved">Resolved</option>
                    <option value="closed">Closed</option>
                </select>
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-700 mb-1.5">Catatan Teknisi</label>
                <textarea name="technician_notes" id="sf_notes" rows="3" placeholder="Opsional..."
                          class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"></textarea>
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

{{-- Modal Aktivasi --}}
<style>
    /* Grid OLT modal aktivasi: 2 kolom, 1 kolom di layar sempit (tanpa kelas responsif Tailwind — build CSS usang). */
    .act-olt-grid { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:.75rem; }
    @media (max-width: 480px) { .act-olt-grid { grid-template-columns:minmax(0,1fr); } }
    .act-olt-grid > * { min-width:0; }

    /* Panel ONU unconfig — daftar kartu yang wrap (tidak perlu geser horizontal) */
    .act-unc-panel { margin-top:12px; border:1px solid #e0e7ff; border-radius:10px; overflow:hidden; }
    .act-unc-head  { background:#eef2ff; padding:8px 12px; display:flex; flex-wrap:wrap; gap:6px; align-items:center; justify-content:space-between; }
    .act-unc-title { font-size:12px; font-weight:600; color:#3730a3; }
    .act-unc-body  { padding:8px 10px; max-height:260px; overflow-y:auto; overflow-x:hidden; background:#fff; }
    .act-unc-row   { display:flex; flex-wrap:wrap; align-items:center; gap:4px 10px; padding:7px 8px; border-radius:8px; border:1px solid #ede9fe; cursor:pointer; transition:background .15s, border-color .15s; }
    .act-unc-row + .act-unc-row { margin-top:6px; }
    .act-unc-row:hover { background:#f5f3ff; border-color:#c7d2fe; }
    .act-unc-row.is-selected { background:#eef2ff; border-color:#6366f1; }
    .act-unc-info  { flex:1 1 180px; min-width:0; }
    .act-unc-sn    { font-family:ui-monospace,SFMono-Regular,Menlo,monospace; font-size:12px; font-weight:600; color:#1e1b4b; word-break:break-all; }
    .act-unc-meta  { font-size:11px; color:#4b5563; margin-top:1px; word-break:break-word; }
    .act-unc-meta b { font-weight:600; color:#374151; }
    .act-unc-pick  { flex:0 0 auto; padding:4px 10px; font-size:11px; background:#4f46e5; color:#fff; border-radius:6px; border:none; cursor:pointer; }
    .act-unc-pick:hover { background:#4338ca; }
    .act-unc-empty { color:#6b7280; font-size:12px; text-align:center; }
    .act-unc-err   { color:#dc2626; font-size:12px; text-align:center; }
    .act-unc-foot  { color:#6b7280; font-size:10px; margin-top:6px; text-align:right; }
    .act-ontid-status { font-size:11px; margin-top:4px; color:#0e7490; }
    .act-ontid-status.is-err { color:#dc2626; }
    .act-ontid-status.is-ok  { color:#15803d; }

    html.dark .act-unc-panel { border-color:#334155; }
    html.dark .act-unc-head  { background:#1E3A5F; }
    html.dark .act-unc-title { color:#c7d2fe; }
    html.dark .act-unc-body  { background:#1E293B; }
    html.dark .act-unc-row   { border-color:#334155; }
    html.dark .act-unc-row:hover { background:#273449; border-color:#475569; }
    html.dark .act-unc-row.is-selected { background:#312e81; border-color:#818cf8; }
    html.dark .act-unc-sn    { color:#e0e7ff; }
    html.dark .act-unc-meta  { color:#94a3b8; }
    html.dark .act-unc-meta b { color:#cbd5e1; }
    html.dark .act-unc-empty, html.dark .act-unc-foot { color:#94a3b8; }
    html.dark .act-unc-err   { color:#f87171; }
    html.dark .act-ontid-status { color:#67e8f9; }
    html.dark .act-ontid-status.is-ok  { color:#4ade80; }
    html.dark .act-ontid-status.is-err { color:#f87171; }
</style>
<div id="modal-activate" class="hidden fixed inset-0 flex items-center justify-center p-4" style="z-index:9999;background:rgba(0,0,0,0.5)">
    <div class="bg-white rounded-xl shadow-xl w-full max-w-2xl flex flex-col" style="max-height:92vh;max-height:92dvh">
        <div class="flex items-center justify-between px-5 py-3.5 border-b border-gray-100 shrink-0">
            <div>
                <h3 class="font-semibold text-gray-800 text-sm">Aktivasi Layanan</h3>
                <p id="act_ticket_number" class="text-xs text-gray-400 mt-0.5"></p>
            </div>
            <button onclick="closeActivateModal()" class="text-gray-400 hover:text-gray-600 text-lg leading-none">&times;</button>
        </div>
        <form id="activate-form" method="POST" class="flex flex-col flex-1 min-h-0 overflow-hidden">
            @csrf @method('PUT')
            <div class="overflow-y-auto px-5 py-4 space-y-4 flex-1">

            <p class="text-xs text-gray-500 bg-blue-50 border border-blue-100 rounded-lg px-3 py-2">
                <i class="fas fa-info-circle text-blue-400 mr-1"></i>
                Isi data teknis pelanggan. Tiket akan otomatis ditutup setelah diaktivasi.
            </p>

            {{-- Pakai RADIUS → sembunyikan pilihan MikroTik (auth ke RADIUS pusat, kick via NAS) --}}
            <div>
                <label class="flex items-start gap-2 p-2.5 bg-emerald-50 border border-emerald-200 rounded-xl cursor-pointer">
                    <input type="checkbox" name="use_radius" value="1" id="act_use_radius" onchange="onRadiusToggle()"
                           class="w-4 h-4 mt-0.5 text-emerald-600 border-gray-300 rounded focus:ring-emerald-500">
                    <div>
                        <p class="text-xs font-bold text-emerald-700 uppercase tracking-wide">Pakai RADIUS</p>
                        <p class="text-[11px] text-emerald-600/80 mt-0.5">Centang jika pelanggan auth ke server RADIUS pusat. Tidak perlu pilih MikroTik — secret dikelola RADIUS &amp; kick via NAS otomatis.</p>
                    </div>
                </label>
            </div>

            {{-- MikroTik --}}
            <div id="act_mikrotik_wrap">
                <p class="text-xs font-semibold text-gray-600 uppercase tracking-wide mb-2">MikroTik <span class="text-red-500">*</span></p>
                <select name="mikrotik_device_id" id="act_mikrotik_device_id" required
                        class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                    <option value="">— Pilih MikroTik —</option>
                    @foreach($mikrotikDevices as $dev)
                    <option value="{{ $dev->id }}">{{ $dev->name }}</option>
                    @endforeach
                </select>
            </div>

            {{-- ODP --}}
            <div>
                <p class="text-xs font-semibold text-gray-600 uppercase tracking-wide mb-2">ODP</p>
                <select name="odp_id" id="act_odp_id"
                        class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                    <option value="">— Belum Diatur —</option>
                    @foreach($odps as $odp)
                    <option value="{{ $odp->id }}">{{ $odp->name }}{{ $odp->capacity ? ' (cap: '.$odp->capacity.')' : '' }}</option>
                    @endforeach
                </select>
            </div>

            {{-- Static IP — hanya muncul kalau connection_type prospect = static --}}
            <div id="act_static_wrap" class="hidden border border-purple-100 bg-purple-50/30 rounded-xl p-3.5">
                <div class="flex items-center gap-2 mb-3">
                    <i class="fas fa-fingerprint text-purple-600 text-xs"></i>
                    <p class="text-xs font-bold text-purple-700 uppercase tracking-wide">Konfigurasi Static IP</p>
                </div>
                <p class="text-[11px] text-purple-600/80 mb-3">Pelanggan menggunakan IP statis. Isi konfigurasi jaringan untuk dikonfigurasikan ke modem.</p>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">IP Address <span class="text-red-400">*</span></label>
                        <input type="text" name="ip_address" id="act_ip_address"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-purple-500 font-mono bg-white"
                               placeholder="192.168.1.10">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">Netmask <span class="text-red-400">*</span></label>
                        <input type="text" name="netmask" id="act_netmask"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-purple-500 font-mono bg-white"
                               placeholder="255.255.255.0">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">Gateway <span class="text-red-400">*</span></label>
                        <input type="text" name="gateway" id="act_gateway"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-purple-500 font-mono bg-white"
                               placeholder="192.168.1.1">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">DNS <span class="text-red-400">*</span></label>
                        <input type="text" name="dns" id="act_dns"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-purple-500 font-mono bg-white"
                               placeholder="8.8.8.8, 1.1.1.1">
                    </div>
                </div>
            </div>

            {{-- Sync MikroTik — opsional via checkbox; hanya muncul kalau OLT type = GPON --}}
            <div id="act_pppoe_wrap" class="hidden border border-blue-100 bg-blue-50/30 rounded-xl p-3.5">
                <label class="flex items-start gap-2 cursor-pointer mb-1">
                    <input type="checkbox" name="sync_mikrotik" value="1" id="act_use_pppoe" onchange="onPppoeToggle()"
                           class="w-4 h-4 mt-0.5 text-blue-600 border-gray-300 rounded focus:ring-blue-500">
                    <div>
                        <div class="flex items-center gap-2">
                            <i class="fas fa-server text-blue-600 text-xs"></i>
                            <p class="text-xs font-bold text-blue-700 uppercase tracking-wide">Sync MikroTik</p>
                        </div>
                        <p class="text-[11px] text-blue-600/80 mt-0.5">
                            Centang untuk menambahkan kredensial PPPoE ke <strong>PPPoE Secret</strong> MikroTik.
                        </p>
                    </div>
                </label>
                <div id="act_pppoe_fields" class="hidden grid grid-cols-2 gap-3 mt-3 pt-3 border-t border-blue-100">
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">PPPoE Username</label>
                        <input type="text" name="pppoe_username" id="act_pppoe_username"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 font-mono bg-white"
                               placeholder="user@isp">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">PPPoE Password</label>
                        <div class="relative">
                            <input type="text" name="pppoe_password" id="act_pppoe_password"
                                   class="w-full px-3 py-2 pr-9 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 font-mono bg-white"
                                   placeholder="password">
                            <button type="button" onclick="togglePppoePassword()"
                                    class="absolute right-2.5 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-600">
                                <i id="pppoe-eye-icon" class="fas fa-eye text-xs"></i>
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Toggle Sinkronisasi OLT: ON = daftar ke OLT juga; OFF = hanya push PPPoE ke MikroTik --}}
            <div id="act_sync_olt_wrap" class="flex items-center justify-between gap-3 border border-gray-200 rounded-xl px-3.5 py-2.5 bg-gray-50">
                <div>
                    <p class="text-xs font-semibold text-gray-700"><i class="fas fa-network-wired text-indigo-500 mr-1"></i> Sinkronisasi OLT</p>
                    <p class="text-[11px] text-gray-400 mt-0.5">Aktif: daftarkan ONU ke OLT. Nonaktif: hanya push PPPoE ke MikroTik.</p>
                </div>
                <label class="relative inline-flex items-center cursor-pointer shrink-0">
                    {{-- Hidden 0: saat toggle OFF (checkbox tak terkirim), server tetap terima sync_olt=0. --}}
                    <input type="hidden" name="sync_olt" value="0">
                    {{-- Visual toggle di-drive oleh JS (toggleSyncOlt) supaya PASTI berubah
                         saat aktif/nonaktif — tidak bergantung pada peer-checked Tailwind. --}}
                    <input type="checkbox" name="sync_olt" id="act_sync_olt" value="1"
                           onchange="toggleSyncOlt(this.checked)" class="sr-only">
                    {{-- Default NONAKTIF: track abu-abu, knob di KIRI. Aktif → indigo + knob ke KANAN (translate-x-5). --}}
                    <div id="act_sync_olt_track" class="w-11 h-6 bg-gray-300 rounded-full transition-colors"></div>
                    <div id="act_sync_olt_knob" class="absolute left-0.5 top-0.5 w-5 h-5 bg-white rounded-full transition-transform"></div>
                </label>
            </div>

            {{-- WAN PPPoE (OMCI OLT) — di bawah toggle Sinkronisasi OLT; ikut hilang bila toggle OFF/non-GPON --}}
            <div id="act_olt_wan_wrap" class="hidden border border-blue-100 bg-blue-50/30 rounded-xl p-3.5">
                <label class="flex items-start gap-2 cursor-pointer">
                    <input type="checkbox" name="olt_wan_pppoe" value="1" id="act_olt_wan_pppoe" onchange="onPppoeToggle()"
                           class="w-4 h-4 mt-0.5 text-blue-600 border-gray-300 rounded focus:ring-blue-500">
                    <div>
                        <div class="flex items-center gap-2">
                            <i class="fas fa-wifi text-blue-600 text-xs"></i>
                            <p class="text-xs font-bold text-blue-700 uppercase tracking-wide">WAN PPPoE</p>
                        </div>
                        <p class="text-[11px] text-blue-600/80 mt-0.5">
                            Centang untuk mengirim perintah <strong>OMCI WAN PPPoE</strong> ke OLT (ONU auto-dial PPPoE). Kosongkan untuk daftar ONU mode bridge.
                        </p>
                    </div>
                </label>
            </div>

            {{-- OLT --}}
            <div id="act_olt_section">
                <p class="text-xs font-semibold text-gray-600 uppercase tracking-wide mb-2">OLT</p>
                <div class="act-olt-grid">
                    {{-- 1. OLT Type dulu --}}
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">OLT Type</label>
                        <select name="olt_type" id="act_olt_type" onchange="onOltTypeChange()" data-no-search
                                class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                            <option value="">— Pilih Tipe —</option>
                            <option value="gpon">GPON</option>
                            <option value="epon">EPON</option>
                        </select>
                    </div>
                    {{-- 2. OLT Device (difilter berdasarkan type) --}}
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">OLT Device</label>
                        <div class="flex flex-wrap gap-1.5">
                            <select name="olt_device_id" id="act_olt_device_id" onchange="onOltDeviceChange()" data-no-search
                                    style="flex:1 1 140px;min-width:0"
                                    class="px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                                <option value="">— Pilih OLT —</option>
                            </select>
                            {{-- Tombol Show ONU Unconfig, hanya muncul jika GPON --}}
                            <button type="button" id="btn-unconfig" onclick="fetchUnconfigOnts()"
                                    style="display:none;flex:0 0 auto;white-space:nowrap;padding:6px 10px;font-size:11px;background:#4f46e5;color:#fff;border-radius:8px;border:none;cursor:pointer;font-weight:500"
                                    onmouseover="this.style.background='#4338ca'" onmouseout="this.style.background='#4f46e5'">
                                <i class="fas fa-satellite-dish"></i> ONU Unconfig
                            </button>
                        </div>
                    </div>
                    <div id="wrap-olt-port">
                        <label class="block text-xs font-medium text-gray-700 mb-1">OLT Port</label>
                        <input type="text" name="olt_port" id="act_olt_port"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 font-mono"
                               placeholder="0/1/1"
                               oninput="document.getElementById('btn-detect-ontid').style.display='inline-block'"
                               onchange="autoFillFreeOntId(true)" onblur="autoFillFreeOntId(true)">
                    </div>
                    <div id="wrap-olt-ont-id">
                        <label class="block text-xs font-medium text-gray-700 mb-1">OLT ONT ID</label>
                        <div class="flex flex-wrap gap-1.5 items-center">
                            <input type="text" name="olt_ont_id" id="act_olt_ont_id"
                                   style="flex:1 1 80px;min-width:0"
                                   class="px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 font-mono"
                                   placeholder="1">
                            <button type="button" id="btn-detect-ontid" onclick="detectFreeOntId()" title="Deteksi ulang ONT ID kosong"
                                    style="display:none;flex:0 0 auto;white-space:nowrap;padding:6px 10px;font-size:11px;background:#0891b2;color:#fff;border-radius:8px;border:none;cursor:pointer;font-weight:500"
                                    onmouseover="this.style.background='#0e7490'" onmouseout="this.style.background='#0891b2'">
                                <i class="fas fa-search"></i> Deteksi
                            </button>
                        </div>
                        {{-- Status auto-deteksi ONT ID kosong (otomatis saat pilih ONU unconfig / isi port) --}}
                        <p id="act_ontid_status" class="act-ontid-status" style="display:none"></p>
                    </div>
                    <div id="wrap-onu-name">
                        <label class="block text-xs font-medium text-gray-700 mb-1">ONU Name</label>
                        <input type="text" name="onu_name" id="act_onu_name"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 font-mono"
                               placeholder="nama-pelanggan">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">Modem SN</label>
                        <input type="text" name="modem_sn" id="act_modem_sn"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 font-mono"
                               placeholder="Serial number">
                    </div>
                </div>

                {{-- Panel ONU Unconfig --}}
                <div id="unconfig-panel" class="act-unc-panel" style="display:none">
                    <div class="act-unc-head">
                        <span class="act-unc-title"><i class="fas fa-list-ul mr-1"></i> ONU Belum Terdaftar</span>
                        <button type="button" onclick="fetchUnconfigOnts(true)"
                                style="font-size:11px;background:none;border:none;color:#6366f1;cursor:pointer;padding:2px 6px">
                            <i class="fas fa-sync-alt"></i> Refresh
                        </button>
                    </div>
                    <div id="unconfig-body" class="act-unc-body">
                        <p style="color:#9ca3af;font-size:12px;text-align:center">Memuat data...</p>
                    </div>
                </div>
            </div>

            {{-- Konfigurasi Service ONU --}}
            <div id="act_onu_section">
                <p class="text-xs font-semibold text-gray-600 uppercase tracking-wide mb-2">Konfigurasi Service ONU</p>
                <div class="grid grid-cols-2 gap-3">
                    <div id="wrap-gemport">
                        <label class="block text-xs font-medium text-gray-700 mb-1">Gemport <span class="text-red-400">*</span></label>
                        <input type="number" min="0" name="gemport" id="act_gemport"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                               placeholder="1" value="1">
                    </div>
                    <div id="wrap-tcont">
                        <label class="block text-xs font-medium text-gray-700 mb-1">Tcont <span class="text-red-400">*</span></label>
                        <input type="number" min="0" name="tcont" id="act_tcont"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                               placeholder="1" value="1">
                    </div>
                    <div id="wrap-service-port">
                        <label class="block text-xs font-medium text-gray-700 mb-1">Service Port <span class="text-red-400">*</span></label>
                        <input type="number" min="0" name="service_port" id="act_service_port"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                               placeholder="1" value="1">
                    </div>
                    <div id="wrap-vport">
                        <label class="block text-xs font-medium text-gray-700 mb-1">Vport <span class="text-red-400">*</span></label>
                        <input type="number" min="0" name="vport" id="act_vport"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                               placeholder="1" value="1">
                    </div>
                    <div id="wrap-service">
                        <label class="block text-xs font-medium text-gray-700 mb-1">Service <span class="text-red-400">*</span></label>
                        <input type="number" min="0" name="service" id="act_service"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                               placeholder="1" value="1">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">VLAN <span class="text-red-400">*</span></label>
                        <select name="vlan" id="act_vlan" onchange="syncVlan('act_vlan','act_user_vlan')"
                                class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                            <option value="">— Pilih VLAN —</option>
                            @foreach($vlans as $vlan)
                            <option value="{{ $vlan->vlan_id }}">{{ $vlan->vlan_id }}{{ $vlan->name ? ' — ' . $vlan->name : '' }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div id="wrap-user-vlan">
                        <label class="block text-xs font-medium text-gray-700 mb-1">User VLAN <span class="text-red-400">*</span></label>
                        <select name="user_vlan" id="act_user_vlan" onchange="syncVlan('act_user_vlan','act_vlan')"
                                class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                            <option value="">— Pilih User VLAN —</option>
                            @foreach($vlans as $vlan)
                            <option value="{{ $vlan->vlan_id }}">{{ $vlan->vlan_id }}{{ $vlan->name ? ' — ' . $vlan->name : '' }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div id="wrap-olt-profile">
                        <label class="block text-xs font-medium text-gray-700 mb-1">Profile <span class="text-red-400">*</span></label>
                        <input type="text" name="olt_profile" id="act_olt_profile"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 font-mono"
                               placeholder="PROFILE-1G" value="PANDAWA">
                    </div>
                    <div class="col-span-2" id="wrap-onu-type">
                        <label class="block text-xs font-medium text-gray-700 mb-1">Tipe ONU <span class="text-gray-400 font-normal">(model hardware)</span></label>
                        <input type="text" name="onu_type" id="act_onu_type"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 font-mono"
                               placeholder="Contoh: ZTE-F601, ALL" value="ALL">
                    </div>
                </div>
            </div>

            <input type="hidden" name="join_date" id="act_join_date">

            </div>{{-- end scroll --}}
            <div class="flex justify-end gap-2 px-5 py-3.5 border-t border-gray-100 shrink-0">
                <button type="button" onclick="closeActivateModal()"
                        class="px-4 py-2 border border-gray-200 rounded-lg text-xs hover:bg-gray-50">Batal</button>
                <button type="submit"
                        class="px-4 py-2 bg-green-600 text-white rounded-lg text-xs font-semibold hover:bg-green-700">
                    <i class="fas fa-bolt mr-1"></i> Aktivasi Layanan
                </button>
            </div>
        </form>
    </div>
</div>

{{-- Modal Edit Teknisi --}}
<div id="modal-tech" class="hidden fixed inset-0 flex items-center justify-center p-4" style="z-index:9999;background:rgba(0,0,0,0.5)">
    <div class="bg-white rounded-xl shadow-xl w-full max-w-xs" x-data="techPicker()">
        <div class="flex items-center justify-between px-5 py-3.5 border-b border-gray-100">
            <h3 class="font-semibold text-gray-800 text-sm"><i class="fas fa-user-cog mr-1.5 text-purple-500"></i>Edit Teknisi</h3>
            <button onclick="closeTechModal()" class="text-gray-400 hover:text-gray-600 text-lg leading-none">&times;</button>
        </div>
        <form id="tech-form" method="POST">
            @csrf @method('PUT')
            <div class="px-5 py-4">
                {{-- Hidden inputs --}}
                <template x-for="id in selected" :key="id">
                    <input type="hidden" name="technician_ids[]" :value="id">
                </template>

                {{-- Dropdown trigger --}}
                <div class="relative">
                    <button type="button" @click="open = !open" @click.outside="open = false"
                            class="w-full flex items-center justify-between px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white focus:outline-none focus:ring-2 focus:ring-purple-500 text-left">
                        <span class="truncate" :class="selected.length ? 'text-gray-800' : 'text-gray-400'"
                              x-text="selected.length ? options.filter(o=>selected.includes(o.id)).map(o=>o.name).join(', ') : '— Pilih Teknisi —'"></span>
                        <i class="fas fa-chevron-down text-gray-400 text-xs ml-2 shrink-0" :class="open ? 'rotate-180':''" style="transition:transform .2s"></i>
                    </button>
                    <div x-show="open" x-transition
                         class="absolute left-0 right-0 mt-1 bg-white border border-gray-200 rounded-lg shadow-lg z-20 overflow-hidden">
                        {{-- Search --}}
                        <div class="p-2 border-b border-gray-100">
                            <div class="flex items-center gap-2 px-2.5 py-1.5 bg-gray-50 rounded-lg border border-gray-200">
                                <i class="fas fa-search text-gray-400 text-xs"></i>
                                <input type="text" x-model="search" @click.stop
                                       x-init="$watch('open', v => v && $nextTick(() => $refs.techSearch && $refs.techSearch.focus()))"
                                       x-ref="techSearch"
                                       placeholder="Cari nama teknisi…"
                                       class="flex-1 bg-transparent text-sm text-gray-700 placeholder-gray-400 focus:outline-none min-w-0">
                                <span x-show="search" @click.stop="search=''" class="text-gray-400 hover:text-gray-600 cursor-pointer leading-none">
                                    <i class="fas fa-times text-xs"></i>
                                </span>
                            </div>
                        </div>
                        {{-- List (scrollable) --}}
                        <div class="max-h-56 overflow-y-auto">
                            <template x-for="tech in filtered()" :key="tech.id">
                                <label @click="toggle(tech.id)"
                                       class="flex items-center gap-2.5 px-3 py-2 hover:bg-gray-50 cursor-pointer text-sm text-gray-700 border-b border-gray-100 last:border-0">
                                    <div class="w-4 h-4 rounded border-2 flex items-center justify-center shrink-0"
                                         :class="selected.includes(tech.id) ? 'bg-purple-600 border-purple-600' : 'border-gray-300'">
                                        <i class="fas fa-check text-white" style="font-size:9px" x-show="selected.includes(tech.id)"></i>
                                    </div>
                                    <span x-text="tech.name"></span>
                                </label>
                            </template>
                            <p x-show="filtered().length === 0" class="px-3 py-2 text-xs text-gray-400 text-center italic">
                                @if($technicians->isEmpty()) Tidak ada teknisi tersedia. @else Tidak ada hasil. @endif
                            </p>
                        </div>
                    </div>
                </div>

                {{-- Badges --}}
                <div x-show="selected.length > 0" class="flex flex-wrap gap-1.5 mt-2">
                    <template x-for="id in selected" :key="id">
                        <span class="inline-flex items-center gap-1 px-2 py-0.5 bg-purple-50 text-purple-700 border border-purple-200 rounded-full text-xs">
                            <span x-text="options.find(o=>o.id===id)?.name"></span>
                            <button type="button" @click="toggle(id)" class="hover:text-purple-900 leading-none">&times;</button>
                        </span>
                    </template>
                </div>
            </div>
            <div class="flex justify-end gap-2 px-5 pb-4">
                <button type="button" onclick="closeTechModal()"
                        class="px-4 py-2 border border-gray-200 rounded-lg text-xs hover:bg-gray-50">Batal</button>
                <button type="submit"
                        class="px-4 py-2 rounded-lg text-xs font-semibold"
                        style="background:#7c3aed;color:#fff"
                        onmouseover="this.style.background='#6d28d9'" onmouseout="this.style.background='#7c3aed'">
                    <i class="fas fa-save mr-1"></i> Simpan
                </button>
            </div>
        </form>
    </div>
</div>

{{-- Modal Data Lapangan --}}
<div id="modal-field-photo" class="hidden fixed inset-0 flex items-center justify-center p-4" style="z-index:9999;background:rgba(0,0,0,0.6)"
     onclick="if(event.target===this)closeFieldPhotoModal()">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-2xl flex flex-col" style="max-height:92vh">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100 shrink-0">
            <div>
                <h3 class="font-semibold text-gray-800 flex items-center gap-2">
                    <i class="fas fa-camera text-blue-500"></i> Data Lapangan
                </h3>
                <p id="fp-ticket-number" class="text-xs text-gray-400 mt-0.5"></p>
            </div>
            <button onclick="closeFieldPhotoModal()" class="text-gray-400 hover:text-gray-600 text-lg"><i class="fas fa-times"></i></button>
        </div>
        <form id="form-field-photo" method="POST" enctype="multipart/form-data" class="flex-1 overflow-y-auto">
            @csrf
            <div class="p-6 grid grid-cols-2 gap-4">

                @php
                $fpFields = [
                    ['key'=>'modem',  'name'=>'photo_modem',     'label'=>'Foto Modem',         'icon'=>'fa-wifi',        'color'=>'blue'],
                    ['key'=>'odp',    'name'=>'photo_odp',       'label'=>'Foto ODP',            'icon'=>'fa-code-branch', 'color'=>'green'],
                    ['key'=>'fo',     'name'=>'photo_fo_power',  'label'=>'Foto Power FO',       'icon'=>'fa-bolt',        'color'=>'yellow'],
                    ['key'=>'speed',  'name'=>'photo_speedtest', 'label'=>'Foto Hasil Speedtest','icon'=>'fa-gauge-high',  'color'=>'purple'],
                ];
                $fpColors = [
                    'blue'   => ['border'=>'#bfdbfe','bg'=>'#eff6ff','icon'=>'#2563eb','btn'=>'#2563eb','btnHov'=>'#1d4ed8'],
                    'green'  => ['border'=>'#bbf7d0','bg'=>'#f0fdf4','icon'=>'#16a34a','btn'=>'#16a34a','btnHov'=>'#15803d'],
                    'yellow' => ['border'=>'#fde68a','bg'=>'#fffbeb','icon'=>'#d97706','btn'=>'#d97706','btnHov'=>'#b45309'],
                    'purple' => ['border'=>'#ddd6fe','bg'=>'#f5f3ff','icon'=>'#7c3aed','btn'=>'#7c3aed','btnHov'=>'#6d28d9'],
                ];
                @endphp

                @foreach($fpFields as $fp)
                @php $c = $fpColors[$fp['color']]; @endphp
                <div class="flex flex-col gap-2">
                    <span class="text-xs font-semibold text-gray-600 uppercase tracking-wide flex items-center gap-1.5">
                        <i class="fas {{ $fp['icon'] }}" style="color:{{ $c['icon'] }}"></i> {{ $fp['label'] }}
                    </span>
                    {{-- Drop zone / preview area --}}
                    <div id="fp-{{ $fp['key'] }}-zone"
                         onclick="document.getElementById('fp-{{ $fp['key'] }}-input').click()"
                         style="border:2px dashed {{ $c['border'] }};background:{{ $c['bg'] }};border-radius:12px;height:140px;cursor:pointer;display:flex;align-items:center;justify-content:center;overflow:hidden;position:relative;transition:border-color .2s"
                         onmouseover="this.style.borderColor='{{ $c['icon'] }}'" onmouseout="this.style.borderColor='{{ $c['border'] }}'">
                        {{-- Placeholder (hidden when image chosen) --}}
                        <div id="fp-{{ $fp['key'] }}-placeholder" style="text-align:center;pointer-events:none">
                            <i class="fas {{ $fp['icon'] }}" style="font-size:28px;color:{{ $c['icon'] }};opacity:.5;display:block;margin-bottom:6px"></i>
                            <span style="font-size:11px;color:#6b7280">Klik untuk pilih foto</span>
                        </div>
                        {{-- Preview (hidden by default) --}}
                        <img id="fp-{{ $fp['key'] }}-img" src="" alt=""
                             style="display:none;width:100%;height:100%;object-fit:cover;position:absolute;inset:0">
                        {{-- Overlay saat ada gambar --}}
                        <div id="fp-{{ $fp['key'] }}-overlay"
                             style="display:none;position:absolute;inset:0;background:rgba(0,0,0,0.35);align-items:center;justify-content:center;gap:8px"
                             onmouseover="this.style.display='flex'" >
                            <span style="color:#fff;font-size:11px;pointer-events:none"><i class="fas fa-pen mr-1"></i>Ganti</span>
                        </div>
                    </div>
                    {{-- Hidden file input --}}
                    <input type="file" name="{{ $fp['name'] }}" id="fp-{{ $fp['key'] }}-input" accept="image/*"
                           onchange="previewFp(this,'{{ $fp['key'] }}')" style="display:none">
                    {{-- Upload button --}}
                    <button type="button"
                            onclick="document.getElementById('fp-{{ $fp['key'] }}-input').click()"
                            style="width:100%;padding:7px 12px;background:{{ $c['btn'] }};color:#fff;border:none;border-radius:8px;font-size:12px;font-weight:600;cursor:pointer;display:flex;align-items:center;justify-content:center;gap:6px"
                            onmouseover="this.style.background='{{ $c['btnHov'] }}'" onmouseout="this.style.background='{{ $c['btn'] }}'">
                        <i class="fas fa-upload" style="font-size:11px"></i>
                        <span id="fp-{{ $fp['key'] }}-btn-label">Pilih Foto</span>
                    </button>
                    {{-- File name label --}}
                    <p id="fp-{{ $fp['key'] }}-name" style="font-size:10px;color:#6b7280;text-align:center;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;display:none"></p>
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

@push('scripts')
{{-- Enhancer: jadikan dropdown (mikrotik/odp/vlan) di form Aktivasi bisa dicari.
     Dropdown OLT dinamis diberi data-no-search (dilewati). --}}
@include('partials.searchable-select')
<script>
const techOptions = @json($technicians->map(fn($t) => ['id' => $t->id, 'name' => $t->name])->values());

@php
$installTicketsJson = $tickets->map(fn($t) => [
    'id'               => $t->id,
    'ticket_number'    => $t->ticket_number,
    'title'            => $t->title,
    'description'      => $t->description,
    'priority'         => $t->priority,
    'status'           => $t->status,
    'technician_notes' => $t->technician_notes,
    'technician_ids'   => $t->technicians->pluck('id')->values(),
    'reseller_id'      => $t->reseller_id,
    'has_field_photos' => $t->field_photos && count((array) $t->field_photos) > 0,
])->keyBy('id');
@endphp
const INSTALL_TICKETS = @json($installTicketsJson);

const INSTALL_UPDATE_ROUTES = {
    @foreach($tickets as $t)
    {{ $t->id }}: '{{ route('installation-tickets.update', $t) }}',
    @endforeach
};

// ── Edit modal: merged Penugasan picker (Teknisi + Reseller, searchable) ──
let eiSelectedAsg = {}; // { 'teknisi-1': {type,id,name}, 'reseller-3': {...} }
function _eiKey(t, i) { return t + '-' + i; }

function eiRenderAsg() {
    const badges = document.getElementById('ei_asg_badges');
    const inputs = document.getElementById('ei_asg_inputs');
    if (!badges || !inputs) return;
    badges.innerHTML = '';
    inputs.innerHTML = '';
    Object.values(eiSelectedAsg).forEach(a => {
        const isRs = a.type === 'reseller';
        const cls  = isRs ? 'bg-purple-100 text-purple-700 border-purple-200'
                          : 'bg-blue-100 text-blue-700 border-blue-200';
        const ic   = isRs ? 'fa-handshake' : 'fa-screwdriver-wrench';
        const b = document.createElement('span');
        b.className = 'inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs font-medium border ' + cls;
        b.innerHTML = '<i class="fas ' + ic + ' text-[10px]"></i>' +
            String(a.name).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c])) +
            '<button type="button" class="ml-0.5 hover:text-red-600" onclick="eiRemoveAsg(\'' + a.type + '\',' + a.id + ')">×</button>';
        badges.appendChild(b);
        const inp = document.createElement('input');
        inp.type = 'hidden';
        if (a.type === 'teknisi') { inp.name = 'technician_ids[]'; inp.value = a.id; }
        else                      { inp.name = 'reseller_id';      inp.value = a.id; }
        inputs.appendChild(inp);
    });
    document.querySelectorAll('.ei-asg-opt').forEach(opt => {
        const k = _eiKey(opt.dataset.type, opt.dataset.id);
        const c = opt.querySelector('.ei-asg-check');
        if (eiSelectedAsg[k]) {
            c.innerHTML = '<i class="fas fa-check" style="font-size:9px;color:#fff"></i>';
            c.style.cssText = 'background:#2563eb;border-color:#2563eb';
        } else {
            c.innerHTML = '';
            c.style.cssText = '';
        }
    });
}

function eiRemoveAsg(type, id) {
    delete eiSelectedAsg[_eiKey(type, id)];
    eiRenderAsg();
}

const eiAsgSearch = document.getElementById('ei_asg_search');
const eiAsgList   = document.getElementById('ei_asg_list');
const eiAsgEmpty  = document.getElementById('ei_asg_empty');

if (eiAsgSearch) {
    eiAsgSearch.addEventListener('focus', () => eiAsgList?.classList.remove('hidden'));
    eiAsgSearch.addEventListener('click', e => { e.stopPropagation(); eiAsgList?.classList.remove('hidden'); });
    eiAsgSearch.addEventListener('input', () => {
        const q = eiAsgSearch.value.toLowerCase().trim();
        let visible = 0;
        document.querySelectorAll('.ei-asg-opt').forEach(opt => {
            const hay = (opt.dataset.name + ' ' + opt.dataset.type).toLowerCase();
            const ok = !q || hay.includes(q);
            opt.classList.toggle('hidden', !ok);
            if (ok) visible++;
        });
        document.querySelectorAll('.ei-asg-group').forEach(g => {
            const has = !!document.querySelector('.ei-asg-opt[data-type="' + g.dataset.group + '"]:not(.hidden)');
            g.classList.toggle('hidden', !has);
        });
        eiAsgEmpty?.classList.toggle('hidden', visible > 0);
    });
}

document.querySelectorAll('.ei-asg-opt').forEach(opt => {
    opt.addEventListener('click', function(e) {
        e.stopPropagation();
        const type = this.dataset.type;
        const id   = this.dataset.id;
        const name = this.dataset.name;
        const key  = _eiKey(type, id);
        if (eiSelectedAsg[key]) {
            delete eiSelectedAsg[key];
        } else {
            if (type === 'reseller') {
                Object.keys(eiSelectedAsg).forEach(k => { if (k.startsWith('reseller-')) delete eiSelectedAsg[k]; });
            }
            eiSelectedAsg[key] = { type, id, name };
        }
        eiRenderAsg();
    });
});

document.addEventListener('click', function(e) {
    if (!document.getElementById('ei_asg_container')?.contains(e.target)) {
        eiAsgList?.classList.add('hidden');
    }
});

// ── Open / Close edit modal ────────────────────────────────────────────────
function openEditModal(id) {
    const t = INSTALL_TICKETS[id];
    if (!t) return;
    document.getElementById('edit-ticket-number').textContent = t.ticket_number;
    document.getElementById('edit-install-form').action = INSTALL_UPDATE_ROUTES[id];
    document.getElementById('ei_title').value       = t.title || '';
    document.getElementById('ei_description').value = t.description || '';
    document.getElementById('ei_priority').value    = t.priority || 'medium';
    // Tampilkan/sembunyikan option Closed berdasarkan foto lapangan
    const statusSel = document.getElementById('ei_status');
    const existingClosed = statusSel.querySelector('option[value="closed"]');
    if (existingClosed) existingClosed.remove();
    if (t.has_field_photos || t.status === 'closed') {
        const opt = document.createElement('option');
        opt.value = 'closed'; opt.textContent = 'Closed';
        statusSel.appendChild(opt);
    }
    statusSel.value = t.status || 'open';
    document.getElementById('ei_notes').value       = t.technician_notes || '';
    // Set penugasan (teknisi + reseller)
    eiSelectedAsg = {};
    (t.technician_ids || []).forEach(tid => {
        const opt = document.querySelector('.ei-asg-opt[data-type="teknisi"][data-id="' + tid + '"]');
        if (opt) eiSelectedAsg[_eiKey('teknisi', tid)] = { type: 'teknisi', id: tid, name: opt.dataset.name };
    });
    if (t.reseller_id) {
        const opt = document.querySelector('.ei-asg-opt[data-type="reseller"][data-id="' + t.reseller_id + '"]');
        if (opt) eiSelectedAsg[_eiKey('reseller', t.reseller_id)] = { type: 'reseller', id: t.reseller_id, name: opt.dataset.name };
    }
    eiRenderAsg();
    if (eiAsgSearch) eiAsgSearch.value = '';
    document.getElementById('modal-edit-install').classList.remove('hidden');
}

function closeEditModal() {
    document.getElementById('modal-edit-install').classList.add('hidden');
}

document.addEventListener('alpine:init', () => {
    Alpine.data('techPicker', () => ({
        open: false,
        search: '',
        selected: [],
        options: techOptions,
        filtered() {
            const q = this.search.trim().toLowerCase();
            if (!q) return this.options;
            return this.options.filter(o => o.name.toLowerCase().includes(q));
        },
        toggle(id) {
            const idx = this.selected.indexOf(id);
            if (idx > -1) this.selected.splice(idx, 1);
            else this.selected.push(id);
        },
    }));
});

function openTechModal(ticketId, currentTechIds) {
    document.getElementById('tech-form').action = '/installation-tickets/' + ticketId + '/technicians';
    // Set Alpine selected via DOM event
    const modal = document.getElementById('modal-tech');
    modal.classList.remove('hidden');
    // Wait for Alpine to init then set selected
    setTimeout(() => {
        const el = modal.querySelector('[x-data]');
        if (el && el._x_dataStack) {
            const data = el._x_dataStack[0];
            // Normalisasi ke Number agar cocok dengan id opsi (cegah pre-select gagal)
            data.selected = (currentTechIds || []).map(Number);
            data.search   = '';
            data.open     = false;
        }
    }, 50);
}

function closeTechModal() {
    document.getElementById('modal-tech').classList.add('hidden');
}

function openStatusModal(id, status) {
    document.getElementById('status-form').action = '/installation-tickets/' + id;
    document.getElementById('sf_status').value = status;
    document.getElementById('sf_notes').value = '';
    document.getElementById('modal-status').classList.remove('hidden');
}

function syncVlan(sourceId, targetId) {
    const val = document.getElementById(sourceId).value;
    const target = document.getElementById(targetId);
    if (val && target.value !== val) target.value = val;
}

// OLT devices list dari server
const oltDevicesList = @json($oltDevices->map(fn($d) => ['id' => $d->id, 'name' => $d->name, 'device_type' => $d->device_type])->values());

function onOltTypeChange() {
    const type = document.getElementById('act_olt_type').value;
    const select = document.getElementById('act_olt_device_id');
    const btnUnconfig = document.getElementById('btn-unconfig');

    // Filter: gpon → device_type='olt', epon → device_type='lainnya'
    const targetType = type === 'gpon' ? 'olt' : (type === 'epon' ? 'lainnya' : null);

    select.innerHTML = '<option value="">— Pilih OLT —</option>';
    if (targetType) {
        oltDevicesList.filter(d => d.device_type === targetType).forEach(d => {
            const opt = document.createElement('option');
            opt.value = d.id;
            opt.textContent = d.name;
            select.appendChild(opt);
        });
    }

    // Reset unconfig panel
    document.getElementById('unconfig-panel').style.display = 'none';
    btnUnconfig.style.display = 'none';
    resetOntIdDetect();

    // EPON: sembunyikan field GPON-only
    const gponOnlyIds = [
        'wrap-olt-port','wrap-olt-ont-id','wrap-onu-name',
        'wrap-gemport','wrap-tcont','wrap-service-port',
        'wrap-vport','wrap-service','wrap-user-vlan','wrap-olt-profile',
        'wrap-onu-type'
    ];
    const isEpon = type === 'epon';
    gponOnlyIds.forEach(id => {
        const el = document.getElementById(id);
        if (el) el.style.display = isEpon ? 'none' : '';
    });
    // sembunyikan btn detect jika EPON
    if (isEpon) document.getElementById('btn-detect-ontid').style.display = 'none';

    // WAN PPPoE hanya untuk OLT GPON
    togglePppoeWrap(type === 'gpon');
    updateOltWanVisibility();
}

// Show/hide section WAN PPPoE sesuai tipe OLT.
// Saat tipe non-GPON, sembunyi total + uncheck + kosongkan agar tidak ikut submit.
function togglePppoeWrap(isGpon) {
    const wrap = document.getElementById('act_pppoe_wrap');
    if (!wrap) return;
    // Simpan niat tampil (GPON) agar onRadiusToggle bisa menghitung ulang visibilitas:
    // RADIUS aktif → Sync MikroTik tak relevan → paksa sembunyi walau GPON.
    wrap.dataset.want = isGpon ? '1' : '0';
    const radiusOn = document.getElementById('act_use_radius')?.checked ?? false;
    const show = isGpon && !radiusOn;
    wrap.classList.toggle('hidden', !show);
    if (!show) {
        const cb  = document.getElementById('act_use_pppoe');
        const cb2 = document.getElementById('act_olt_wan_pppoe');
        if (cb)  cb.checked = false;
        if (cb2) cb2.checked = false;
        onPppoeToggle();
    }
}

function onOltDeviceChange() {
    const type = document.getElementById('act_olt_type').value;
    const deviceId = document.getElementById('act_olt_device_id').value;
    const btnUnconfig = document.getElementById('btn-unconfig');

    // Show button only if GPON and device selected
    btnUnconfig.style.display = (type === 'gpon' && deviceId) ? 'inline-block' : 'none';
    if (!deviceId) {
        document.getElementById('unconfig-panel').style.display = 'none';
    }
    // Device dipilih & OLT sync aktif & port sudah terisi → auto-isi ONT ID kosong.
    // Guard `act_sync_olt.checked` cegah fetch OLT tak perlu saat modal baru dibuka (sync OFF).
    if (deviceId && document.getElementById('act_sync_olt')?.checked) {
        autoFillFreeOntId(false);
    }
}

// Pertahankan konteks perusahaan (?c=b) pada URL fetch bila halaman dibuka dengan parameter itu.
function actCompanyQs(sep = '?') {
    const c = new URLSearchParams(window.location.search).get('c');
    return c ? `${sep}c=${encodeURIComponent(c)}` : '';
}

function escUnc(v) {
    return String(v ?? '').replace(/[&<>"']/g, ch => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[ch]));
}

async function fetchUnconfigOnts(refresh = false) {
    const deviceId = document.getElementById('act_olt_device_id').value;
    if (!deviceId) return;

    const panel = document.getElementById('unconfig-panel');
    const body  = document.getElementById('unconfig-body');

    panel.style.display = 'block';
    body.innerHTML = '<p class="act-unc-empty"><i class="fas fa-spinner fa-spin mr-1"></i> Memuat data ONU...</p>';

    try {
        const qs   = refresh ? '?refresh=1' + actCompanyQs('&') : actCompanyQs('?');
        const url  = `/olt/${deviceId}/unconfig-onts${qs}`;
        const res  = await fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } });
        const data = await res.json();

        if (!data.success || !data.onts?.length) {
            body.innerHTML = '<p class="act-unc-empty">' + escUnc(data.message || 'Tidak ada ONU unconfig ditemukan.') + '</p>';
            return;
        }

        // Kartu per ONU (wrap) — data di data-attribute, klik ditangani event delegation (tanpa inline onclick).
        let html = '';
        data.onts.forEach(ont => {
            const sn   = ont.sn ?? '';
            const port = ont.port ?? '';
            const id   = ont.id ?? '';
            html += `<div class="act-unc-row" data-unc-port="${escUnc(port)}" data-unc-id="${escUnc(id)}" data-unc-sn="${escUnc(sn)}">
                <div class="act-unc-info">
                    <div class="act-unc-sn">${escUnc(sn || id || '—')}</div>
                    <div class="act-unc-meta">Port <b>${escUnc(port || '—')}</b> · Type <b>${escUnc(ont.type || '—')}</b></div>
                </div>
                <button type="button" class="act-unc-pick">Pilih</button>
            </div>`;
        });

        if (data.cached) {
            html += `<p class="act-unc-foot">Cache: ${escUnc(data.cached_at)}</p>`;
        }
        body.innerHTML = html;

    } catch(e) {
        body.innerHTML = '<p class="act-unc-err">Gagal mengambil data ONU.</p>';
    }
}

// Event delegation: klik baris / tombol Pilih pada daftar ONU unconfig.
document.addEventListener('click', function (e) {
    const row = e.target.closest('#unconfig-body .act-unc-row');
    if (!row) return;
    selectUnconfigOnt(row.dataset.uncPort || '', row.dataset.uncId || '', row.dataset.uncSn || '');
});

function selectUnconfigOnt(port, ontId, sn) {
    document.getElementById('act_olt_port').value = port;
    document.getElementById('act_olt_ont_id').value = '';
    if (sn) document.getElementById('act_modem_sn').value = sn;
    document.getElementById('unconfig-panel').style.display = 'none';

    // Tampilkan tombol deteksi ulang ONT ID jika port sudah terisi
    const btnDetect = document.getElementById('btn-detect-ontid');
    if (port) btnDetect.style.display = 'inline-block';

    // Otomatis cari ONT ID kosong di PON ONU ini (tanpa klik Deteksi).
    // ID dari daftar unconfig (indeks antrean uncfg ZTE) bukan ONT ID terdaftar → dipakai
    // hanya sebagai cadangan bila deteksi gagal.
    if (port) {
        autoFillFreeOntId(true).then(ok => {
            const inp = document.getElementById('act_olt_ont_id');
            if (!ok && inp.value.trim() === '' && String(ontId).trim() !== '') inp.value = ontId;
        });
    } else if (String(ontId).trim() !== '') {
        document.getElementById('act_olt_ont_id').value = ontId;
    }
}

// Ambil ONT ID kosong pertama (1–128) pada SATU port — endpoint ringan olt.free-ont-id
// (cache → live per-port, di-union data DB onu_data). Tidak lagi ambil daftar ONU seluruh OLT.
async function computeFreeOntId(deviceId, port, signal) {
    const url = `/olt/${deviceId}/free-ont-id?port=${encodeURIComponent(port)}` + actCompanyQs('&');
    const res  = await fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }, signal });
    const data = await res.json();
    if (!data.success) throw new Error(data.message || 'Gagal mengambil data ONT dari OLT.');
    return data.free ?? null;
}

// Batalkan deteksi berjalan + sembunyikan status (dipakai saat modal dibuka / tipe OLT berubah).
function resetOntIdDetect() {
    if (_autoOntIdCtrl) _autoOntIdCtrl.abort();
    _autoOntIdSeq++;
    _autoOntIdCtrl = null; _autoOntIdKey = ''; _autoOntIdPromise = null;
    const inp = document.getElementById('act_olt_ont_id');
    if (inp && inp.dataset.ph !== undefined) inp.placeholder = inp.dataset.ph;
    setOntIdStatus('');
}

function setOntIdStatus(html, kind = '') {
    const el = document.getElementById('act_ontid_status');
    if (!el) return;
    el.className = 'act-ontid-status' + (kind ? ' is-' + kind : '');
    el.innerHTML = html;
    el.style.display = html ? '' : 'none';
}

// Auto-isi ONT ID kosong saat port terisi/berubah atau ONU unconfig dipilih (tanpa perlu klik Deteksi).
// force=true → selalu timpa; force=false → hanya isi bila field masih kosong.
// Request lama dibatalkan (AbortController) + dicek token → respons basi tak menimpa pilihan terbaru.
// Return true bila ID kosong berhasil diisi.
let _autoOntIdCtrl = null;
let _autoOntIdSeq  = 0;
let _autoOntIdKey  = '';
let _autoOntIdPromise = null;
async function autoFillFreeOntId(force = false) {
    const deviceId = document.getElementById('act_olt_device_id').value;
    const port     = document.getElementById('act_olt_port').value.trim();
    const ontInput = document.getElementById('act_olt_ont_id');
    const btn      = document.getElementById('btn-detect-ontid');

    if (!deviceId || !port) return false;
    if (btn) btn.style.display = 'inline-block';           // tampilkan tombol deteksi ulang manual
    if (!force && ontInput.value.trim() !== '') return false; // jangan timpa isian manual

    // Request untuk device+port yang sama masih berjalan (mis. change lalu blur) → pakai yang ada.
    const key = deviceId + '|' + port;
    if (_autoOntIdCtrl && _autoOntIdKey === key && _autoOntIdPromise) return _autoOntIdPromise;

    // Batalkan deteksi sebelumnya (mis. user klik ONU lain)
    if (_autoOntIdCtrl) _autoOntIdCtrl.abort();
    _autoOntIdKey = key;
    _autoOntIdPromise = _runAutoFillFreeOntId(deviceId, port, ontInput);
    return _autoOntIdPromise;
}

async function _runAutoFillFreeOntId(deviceId, port, ontInput) {
    const ctrl = (typeof AbortController !== 'undefined') ? new AbortController() : null;
    _autoOntIdCtrl = ctrl;
    const seq = ++_autoOntIdSeq;

    if (ontInput.dataset.ph === undefined) ontInput.dataset.ph = ontInput.placeholder;
    ontInput.placeholder = 'Mencari ID kosong…';
    setOntIdStatus(`<i class="fas fa-spinner fa-spin mr-1"></i> Mencari ONT ID kosong di port ${escUnc(port)}…`);
    try {
        const freeId = await computeFreeOntId(deviceId, port, ctrl?.signal);
        if (seq !== _autoOntIdSeq) return false; // respons basi
        // Port berubah selama menunggu → abaikan
        if (document.getElementById('act_olt_port').value.trim() !== port) return false;
        if (freeId !== null) {
            ontInput.value = freeId;
            setOntIdStatus(`<i class="fas fa-check mr-1"></i> ONT ID kosong: ${freeId}`, 'ok');
            return true;
        }
        setOntIdStatus('<i class="fas fa-times mr-1"></i> Port penuh (1–128 terpakai).', 'err');
        return false;
    } catch (e) {
        if (e?.name === 'AbortError' || seq !== _autoOntIdSeq) return false;
        // Tetap bisa isi manual / klik Deteksi.
        setOntIdStatus('<i class="fas fa-exclamation-triangle mr-1"></i> Gagal deteksi otomatis — isi manual atau klik Deteksi.', 'err');
        return false;
    } finally {
        if (seq === _autoOntIdSeq) {
            ontInput.placeholder = ontInput.dataset.ph ?? '1';
            _autoOntIdCtrl = null;
            _autoOntIdKey  = '';
            _autoOntIdPromise = null;
        }
    }
}

// Deteksi ulang manual (opsional) — deteksi kini otomatis; tombol ini memaksa cek ulang.
async function detectFreeOntId() {
    const btn = document.getElementById('btn-detect-ontid');
    if (!btn || btn.disabled) return;
    const origHtml = btn.innerHTML;
    btn.disabled  = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i>';
    try {
        await autoFillFreeOntId(true);
    } finally {
        btn.innerHTML = origHtml;
        btn.disabled  = false;
    }
}



function togglePppoePassword() {
    const input = document.getElementById('act_pppoe_password');
    const icon  = document.getElementById('pppoe-eye-icon');
    if (input.type === 'password') {
        input.type = 'text';
        icon.className = 'fas fa-eye-slash text-xs';
    } else {
        input.type = 'password';
        icon.className = 'fas fa-eye text-xs';
    }
}

// Show/hide field kredensial PPPoE. Kredensial dipakai bila SALAH SATU dicentang:
// "Sync MikroTik" (act_use_pppoe) ATAU "WAN PPPoE" OLT (act_olt_wan_pppoe).
// Saat ada yang dicentang: auto-fill dari data PPPoE prospect (data-original).
// Saat keduanya tidak dicentang: kosongkan agar tidak terkirim ke server.
function onPppoeToggle() {
    const mk  = document.getElementById('act_use_pppoe');       // Sync MikroTik
    const olt = document.getElementById('act_olt_wan_pppoe');   // WAN PPPoE (OLT/OMCI)
    const anyChecked = (mk && mk.checked) || (olt && olt.checked);
    const wrap = document.getElementById('act_pppoe_fields');
    wrap.classList.toggle('hidden', !anyChecked);
    const u = document.getElementById('act_pppoe_username');
    const p = document.getElementById('act_pppoe_password');
    if (anyChecked) {
        if (!u.value && u.dataset.original) u.value = u.dataset.original;
        if (!p.value && p.dataset.original) p.value = p.dataset.original;
    } else {
        u.value = '';
        p.value = '';
    }
}
// Alias lama supaya pemanggil lain tetap jalan.
function togglePppoeFields() { onPppoeToggle(); }

// Pakai RADIUS → sembunyikan & kosongkan + non-required pilihan MikroTik.
function onRadiusToggle() {
    const cb   = document.getElementById('act_use_radius');
    const wrap = document.getElementById('act_mikrotik_wrap');
    const sel  = document.getElementById('act_mikrotik_device_id');
    if (!cb || !wrap || !sel) return;
    const on = cb.checked;
    wrap.classList.toggle('hidden', on);
    sel.required = !on;
    if (on) sel.value = '';           // RADIUS murni → tanpa device

    // RADIUS aktif → Sync MikroTik tak relevan: sembunyikan & matikan checkboxnya.
    // Saat non-aktif, kembalikan visibilitas sesuai niat terakhir (GPON) dari togglePppoeWrap.
    togglePppoeWrap((document.getElementById('act_pppoe_wrap')?.dataset.want ?? '0') === '1');
}

// Bangun ONU Name dari Nama + Alamat pelanggan: gabung lalu ganti spasi (dan koma)
// dengan "-", rapikan dash beruntun & di ujung. Contoh:
//   "Budi Santoso" + "Jl. Mawar 5, RT 03" → "Budi-Santoso-Jl.-Mawar-5-RT-03"
function buildOnuName(name, address) {
    const raw = ((name || '') + ' ' + (address || '')).trim();
    return raw.replace(/[\s,]+/g, '-').replace(/-+/g, '-').replace(/^-|-$/g, '');
}

// Toggle Sinkronisasi OLT: OFF → sembunyikan section OLT & ONU (hanya push PPPoE ke MikroTik).
// Visual toggle digerakkan manual di sini agar PASTI berubah saat ON/OFF.
function toggleSyncOlt(checked) {
    const track = document.getElementById('act_sync_olt_track');
    const knob  = document.getElementById('act_sync_olt_knob');
    if (track) { track.classList.toggle('bg-indigo-500', checked); track.classList.toggle('bg-gray-300', !checked); }
    if (knob)  { knob.classList.toggle('translate-x-5', checked); }
    const oltSection = document.getElementById('act_olt_section');
    const onuSection = document.getElementById('act_onu_section');
    if (oltSection) oltSection.classList.toggle('hidden', !checked);
    if (onuSection) onuSection.classList.toggle('hidden', !checked);
    updateOltWanVisibility();
    // Saat Sinkronisasi OLT diaktifkan → auto-isi ONU Name dari Nama+Alamat pelanggan
    // (hanya bila masih kosong, jangan timpa input manual user).
    if (checked) {
        const onuEl = document.getElementById('act_onu_name');
        if (onuEl && !onuEl.value.trim() && onuEl.dataset.auto) {
            onuEl.value = onuEl.dataset.auto;
        }
        // Saat OLT diaktifkan & port sudah terisi (dari prospect) → auto-isi ONT ID kosong.
        autoFillFreeOntId(false);
    }
}

// WAN PPPoE (OMCI) hanya tampil bila Sinkronisasi OLT ON & tipe OLT GPON.
// Saat disembunyikan → uncheck + rapikan visibilitas kredensial.
function updateOltWanVisibility() {
    const wrap = document.getElementById('act_olt_wan_wrap');
    if (!wrap) return;
    const syncOn = document.getElementById('act_sync_olt')?.checked;
    const isGpon = document.getElementById('act_olt_type')?.value === 'gpon';
    const show = syncOn && isGpon;
    wrap.classList.toggle('hidden', !show);
    if (!show) {
        const cb = document.getElementById('act_olt_wan_pppoe');
        if (cb) cb.checked = false;
        onPppoeToggle();
    }
}

function openActivateModal(id, ticketNumber, prospect, prospectName) {
    resetOntIdDetect(); // batalkan deteksi ONT ID dari tiket sebelumnya
    document.getElementById('activate-form').action = '/installation-tickets/' + id + '/activate';
    document.getElementById('act_ticket_number').textContent = ticketNumber;
    // Default: sinkronisasi OLT OFF tiap buka modal → section OLT/ONU tersembunyi
    // (+ sinkron visual toggle). User aktifkan manual bila perlu daftar ke OLT.
    const syncOltEl = document.getElementById('act_sync_olt');
    if (syncOltEl) { syncOltEl.checked = false; toggleSyncOlt(false); }

    const fields = ['pppoe_username','pppoe_password','modem_sn','olt_port','olt_ont_id',
                    'ip_address','netmask','gateway','dns'];
    fields.forEach(f => {
        const el = document.getElementById('act_' + f);
        if (el) el.value = prospect[f] ?? '';
    });

    // Simpan ONU Name usulan dari Nama + Alamat pelanggan (spasi → "-"). Diisi ke
    // field saat Sinkronisasi OLT diaktifkan (lihat toggleSyncOlt), tanpa menimpa
    // bila user sudah mengetik manual. Kosongkan field dulu tiap buka modal.
    const onuEl = document.getElementById('act_onu_name');
    if (onuEl) {
        onuEl.value = '';
        onuEl.dataset.auto = buildOnuName(prospect.name, prospect.address);
    }

    // Toggle Static IP block berdasarkan connection_type prospect
    const isStatic = (prospect.connection_type ?? 'pppoe') === 'static';
    const staticWrap = document.getElementById('act_static_wrap');
    if (staticWrap) staticWrap.classList.toggle('hidden', !isStatic);
    // Required state untuk static fields — agar form validation jalan
    ['ip_address','netmask','gateway','dns'].forEach(f => {
        const el = document.getElementById('act_' + f);
        if (el) {
            if (isStatic) el.setAttribute('required', 'required');
            else el.removeAttribute('required');
        }
    });

    // Section OLT & ONU tampil HANYA bila: bukan static IP DAN toggle Sinkronisasi OLT ON.
    // Default toggle OFF → section tetap tersembunyi walau prospect PPPoE.
    // (JANGAN pakai `toggle('hidden', isStatic)` saja — itu malah menampilkan section
    //  untuk semua prospect non-static, mengabaikan status toggle.)
    const syncOnNow  = document.getElementById('act_sync_olt')?.checked ?? false;
    const oltSection = document.getElementById('act_olt_section');
    const onuSection = document.getElementById('act_onu_section');
    if (oltSection) oltSection.classList.toggle('hidden', isStatic || !syncOnNow);
    if (onuSection) onuSection.classList.toggle('hidden', isStatic || !syncOnNow);
    // Toggle Sinkronisasi OLT tak relevan untuk static IP → sembunyikan.
    const syncOltWrap = document.getElementById('act_sync_olt_wrap');
    if (syncOltWrap) syncOltWrap.classList.toggle('hidden', isStatic);
    // Required state untuk field konfigurasi service ONU — non-required saat static
    ['gemport','tcont','service_port','vport','service'].forEach(f => {
        const el = document.getElementById('act_' + f);
        if (el) {
            if (isStatic) el.removeAttribute('required');
            // else: biarkan apapun state defaultnya (mereka pakai value="1" default)
        }
    });
    const vlanEl = document.getElementById('act_vlan');
    if (vlanEl) { if (isStatic) vlanEl.removeAttribute('required'); }

    // Simpan original PPPoE prospect agar bisa di-restore saat user toggle checkbox.
    const uEl = document.getElementById('act_pppoe_username');
    const pEl = document.getElementById('act_pppoe_password');
    uEl.dataset.original = prospect.pppoe_username ?? '';
    pEl.dataset.original = prospect.pppoe_password ?? '';

    // Set OLT type first, filter OLT devices, then set selected device.
    // CATATAN: onOltTypeChange() di dalam dirinya akan memanggil togglePppoeWrap berdasarkan OLT type,
    // jadi kita override SETELAH ini supaya state akhir tetap mengikuti isStatic.
    document.getElementById('act_olt_type').value = prospect.olt_type ?? '';
    onOltTypeChange();
    if (prospect.olt_device_id) {
        document.getElementById('act_olt_device_id').value = prospect.olt_device_id;
        onOltDeviceChange();
    }

    // Section WAN PPPoE: hanya untuk GPON & koneksi PPPoE. Untuk static IP — selalu sembunyi.
    const isGpon = (prospect.olt_type ?? '') === 'gpon';
    togglePppoeWrap(isGpon && !isStatic);

    // Sync MikroTik DEFAULT TERCENTANG (auto push PPPoE ke MikroTik) saat GPON & non-static.
    // WAN PPPoE (OMCI OLT) tetap manual. onPppoeToggle() menampilkan & mengisi kredensial.
    document.getElementById('act_use_pppoe').checked = (isGpon && !isStatic);
    document.getElementById('act_olt_wan_pppoe').checked = false;
    onPppoeToggle();

    document.getElementById('act_mikrotik_device_id').value = prospect.mikrotik_device_id ?? '';
    document.getElementById('act_odp_id').value = prospect.odp_id ?? '';

    // Pakai RADIUS: ikuti pilihan saat Buat Tiket Pemasangan (prospect.use_radius).
    // Jika aktif → sembunyikan kolom MikroTik & non-wajibkan (lihat onRadiusToggle).
    const radiusCb = document.getElementById('act_use_radius');
    if (radiusCb) { radiusCb.checked = !!(prospect.use_radius && prospect.use_radius != 0); onRadiusToggle(); }

    // Auto-fill ONU Name dari nama pelanggan (spasi → -)
    const onuName = (prospectName || '').trim().replace(/\s+/g, '-');
    document.getElementById('act_onu_name').value = prospect.onu_name || onuName;

    // Auto-fill VLAN
    if (prospect.vlan) {
        document.getElementById('act_vlan').value = prospect.vlan;
        syncVlan('act_vlan', 'act_user_vlan');
    }
    if (prospect.user_vlan) {
        document.getElementById('act_user_vlan').value = prospect.user_vlan;
    }

    // Auto-fill join_date dengan hari ini
    const today = new Date().toISOString().split('T')[0];
    document.getElementById('act_join_date').value = today;

    // Reset unconfig panel
    document.getElementById('unconfig-panel').style.display = 'none';

    // reset password visibility
    const pwInput = document.getElementById('act_pppoe_password');
    pwInput.type = prospect.pppoe_password ? 'text' : 'password';
    document.getElementById('pppoe-eye-icon').className = prospect.pppoe_password ? 'fas fa-eye-slash text-xs' : 'fas fa-eye text-xs';

    document.getElementById('modal-activate').classList.remove('hidden');
}

function closeActivateModal() {
    resetOntIdDetect();
    document.getElementById('modal-activate').classList.add('hidden');
}

document.addEventListener('keydown', e => {
    if (e.key === 'Escape') {
        document.getElementById('modal-status').classList.add('hidden');
        closeActivateModal();
        closeEditModal();
    }
});

// ── Bulk select (tiket pemasangan) ─────────────────────────────────────────
(function() {
    const checkAll  = document.getElementById('check-all-install');
    const bulkBar   = document.getElementById('bulk-bar-install');
    const bulkCount = document.getElementById('bulk-count-install');
    const bulkForm  = document.getElementById('bulk-form-install');
    if (!checkAll) return;

    const getChecked = () => document.querySelectorAll('.row-check-install:checked');
    const getAll     = () => document.querySelectorAll('.row-check-install');

    function updateBar() {
        const n = getChecked().length;
        bulkCount.textContent = n;
        bulkBar.classList.toggle('hidden', n === 0);
        bulkBar.classList.toggle('flex', n > 0);
        checkAll.indeterminate = n > 0 && n < getAll().length;
        checkAll.checked = n > 0 && n === getAll().length;
    }

    checkAll.addEventListener('change', function() {
        getAll().forEach(c => c.checked = this.checked);
        updateBar();
    });

    document.addEventListener('change', function(e) {
        if (e.target.classList.contains('row-check-install')) updateBar();
    });

    document.getElementById('bulk-delete-btn-install').addEventListener('click', function() {
        const checked = getChecked();
        if (!checked.length) return;
        // Checkbox ids[] TIDAK berada di dalam #bulk-form-install (form ke-tutup lebih awal
        // akibat form filter GET yang ter-nesting). Jadi bangun form sendiri dari checkbox
        // yang tercentang lalu submit — tidak bergantung pada wrapper form.
        confirmDialog('Hapus ' + checked.length + ' tiket pemasangan yang dipilih? Tindakan ini tidak dapat dibatalkan.', () => {
            const f = document.createElement('form');
            f.method = 'POST';
            f.action = '{{ route('installation-tickets.bulk-delete') }}';
            f.style.display = 'none';
            f.innerHTML = '<input type="hidden" name="_token" value="{{ csrf_token() }}">';
            checked.forEach(cb => {
                const i = document.createElement('input');
                i.type = 'hidden'; i.name = 'ids[]'; i.value = cb.value;
                f.appendChild(i);
            });
            document.body.appendChild(f);
            f.submit();
        }, 'Ya, Hapus');
    });

    document.getElementById('bulk-cancel-install').addEventListener('click', function() {
        getAll().forEach(c => c.checked = false);
        checkAll.checked = false;
        checkAll.indeterminate = false;
        updateBar();
    });
})();

// ── Data Lapangan ──────────────────────────────────────────────────────────
const FP_ROUTES = {
    @foreach($tickets as $t)
    {{ $t->id }}: '{{ route('installation-tickets.field-photos', $t) }}',
    @endforeach
};

const FP_PHOTOS = {
    @foreach($tickets as $t)
    {{ $t->id }}: {
        modem: '{{ $t->photo_modem ? '/storage/'.$t->photo_modem : '' }}',
        odp:   '{{ $t->photo_odp ? '/storage/'.$t->photo_odp : '' }}',
        fo:    '{{ $t->photo_fo_power ? '/storage/'.$t->photo_fo_power : '' }}',
        speed: '{{ $t->photo_speedtest ? '/storage/'.$t->photo_speedtest : '' }}',
    },
    @endforeach
};

function openFieldPhotoModal(id, ticketNumber) {
    document.getElementById('fp-ticket-number').textContent = ticketNumber;
    document.getElementById('form-field-photo').action = FP_ROUTES[id];
    const existing = FP_PHOTOS[id] || {};
    ['modem','odp','fo','speed'].forEach(k => {
        const img         = document.getElementById('fp-'+k+'-img');
        const placeholder = document.getElementById('fp-'+k+'-placeholder');
        const overlay     = document.getElementById('fp-'+k+'-overlay');
        const nameEl      = document.getElementById('fp-'+k+'-name');
        const btnLabel    = document.getElementById('fp-'+k+'-btn-label');
        const input       = document.getElementById('fp-'+k+'-input');
        if (input) input.value = '';
        if (nameEl) { nameEl.textContent = ''; nameEl.style.display = 'none'; }
        const url = existing[k];
        if (url) {
            // show existing photo as preview
            if (img) { img.src = url; img.style.display = 'block'; }
            if (placeholder) placeholder.style.display = 'none';
            if (overlay) overlay.style.display = 'flex';
            if (btnLabel) btnLabel.textContent = 'Ganti Foto';
        } else {
            // reset to empty state
            if (img) { img.src = ''; img.style.display = 'none'; }
            if (placeholder) placeholder.style.display = 'block';
            if (overlay) overlay.style.display = 'none';
            if (btnLabel) btnLabel.textContent = 'Pilih Foto';
        }
    });
    document.getElementById('modal-field-photo').classList.remove('hidden');
}

function closeFieldPhotoModal() {
    document.getElementById('modal-field-photo').classList.add('hidden');
}

function previewFp(input, key) {
    if (input.files && input.files[0]) {
        const file = input.files[0];
        const reader = new FileReader();
        reader.onload = e => {
            const img = document.getElementById('fp-' + key + '-img');
            const placeholder = document.getElementById('fp-' + key + '-placeholder');
            const overlay = document.getElementById('fp-' + key + '-overlay');
            const nameEl = document.getElementById('fp-' + key + '-name');
            const btnLabel = document.getElementById('fp-' + key + '-btn-label');
            if (img) { img.src = e.target.result; img.style.display = 'block'; }
            if (placeholder) placeholder.style.display = 'none';
            if (overlay) overlay.style.display = 'flex';
            if (nameEl) { nameEl.textContent = file.name; nameEl.style.display = 'block'; }
            if (btnLabel) btnLabel.textContent = 'Ganti Foto';
        };
        reader.readAsDataURL(file);
    }
}

window.custCopy = function () {
    const d = window._custCopyData || {};
    const lines = [];
    if (d.customer_id) lines.push('No. Tiket: ' + d.customer_id);
    if (d.name)        lines.push('Nama: ' + d.name);
    if (d.whatsapp)    lines.push('WhatsApp: ' + d.whatsapp);
    if (d.zone)        lines.push('Zona: ' + d.zone);
    if (d.pppoe)       lines.push('PPPoE: ' + d.pppoe);
    if (d.address)     lines.push('Alamat: ' + d.address);
    if (d.location)    lines.push('Lokasi: ' + d.location);
    const text = lines.join('\n');

    const showSuccessModal = () => {
        const old = document.getElementById('cust-copy-modal');
        if (old) old.remove();
        const m = document.createElement('div');
        m.id = 'cust-copy-modal';
        m.style.cssText = 'position:fixed;inset:0;z-index:99999;display:flex;align-items:center;justify-content:center;pointer-events:none';
        m.innerHTML = '<div style="background:#10b981;color:#fff;padding:14px 22px;border-radius:12px;font-size:14px;font-weight:500;box-shadow:0 10px 30px rgba(0,0,0,.2);display:flex;align-items:center;gap:8px"><i class="fas fa-check-circle"></i> Data berhasil disalin</div>';
        document.body.appendChild(m);
        setTimeout(() => m.remove(), 1000);
    };

    const fallback = () => {
        const ta = document.createElement('textarea');
        ta.value = text;
        ta.style.cssText = 'position:fixed;left:-9999px;top:0';
        document.body.appendChild(ta);
        ta.focus(); ta.select();
        try { document.execCommand('copy'); } catch (e) {}
        document.body.removeChild(ta);
        showSuccessModal();
    };

    if (navigator.clipboard && window.isSecureContext) {
        navigator.clipboard.writeText(text).then(showSuccessModal).catch(fallback);
    } else {
        fallback();
    }
};
</script>
@endpush
@endsection
