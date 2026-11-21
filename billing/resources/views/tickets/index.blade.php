@extends('layouts.app')
@section('title', 'Tiket Gangguan')
@section('breadcrumb')
<span class="text-gray-600">Tiket Gangguan</span>
@endsection

@section('content')
<div class="space-y-5">

    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Tiket Gangguan</h1>
            <p class="text-gray-500 text-sm mt-1">Manajemen gangguan dan penugasan teknisi</p>
        </div>
        @if(!$isTechnician)
        <button onclick="openAdd()"
                style="background-color:#2563eb;color:#fff;"
                class="inline-flex items-center gap-2 px-4 py-2.5 text-sm font-semibold rounded-xl hover:opacity-90 transition-opacity">
            <i class="fas fa-plus"></i> Buat Tiket
        </button>
        @endif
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

    {{-- Filter bar --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100 px-4 py-3">
        <form method="GET" class="flex flex-wrap items-center gap-3">
            <div class="relative flex-1 min-w-[200px]">
                <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-xs"></i>
                <input type="text" name="search" value="{{ request('search') }}" placeholder="Cari nomor tiket / judul / pelanggan..."
                       class="w-full pl-8 pr-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>
            <select name="status" class="w-full sm:w-auto border border-gray-200 rounded-lg text-sm px-3 py-2 focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                <option value="">Semua Status</option>
                <option value="open" {{ request('status')=='open'?'selected':'' }}>Open</option>
                <option value="in_progress" {{ request('status')=='in_progress'?'selected':'' }}>In Progress</option>
                <option value="resolved" {{ request('status')=='resolved'?'selected':'' }}>Resolved</option>
                <option value="closed" {{ request('status')=='closed'?'selected':'' }}>Closed</option>
            </select>
            <select name="priority" class="w-full sm:w-auto border border-gray-200 rounded-lg text-sm px-3 py-2 focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                <option value="">Semua Prioritas</option>
                <option value="low" {{ request('priority')=='low'?'selected':'' }}>Low</option>
                <option value="medium" {{ request('priority')=='medium'?'selected':'' }}>Medium</option>
                <option value="high" {{ request('priority')=='high'?'selected':'' }}>High</option>
                <option value="critical" {{ request('priority')=='critical'?'selected':'' }}>Critical</option>
            </select>
            <select name="per_page" onchange="this.form.submit()" class="w-full sm:w-auto border border-gray-200 rounded-lg text-sm px-3 py-2 focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                @foreach([10,25,50,100] as $pp)
                <option value="{{ $pp }}" {{ (int) request('per_page', 10) === $pp ? 'selected' : '' }}>{{ $pp }} / hal</option>
                @endforeach
            </select>
            <button type="submit" class="px-4 py-2 bg-gray-100 text-gray-700 text-sm rounded-lg hover:bg-gray-200">
                <i class="fas fa-filter mr-1"></i> Filter
            </button>
            @if(request('search') || request('status') || request('priority'))
            <a href="{{ route('tickets.index') }}" class="text-sm text-gray-500 hover:text-gray-700">Reset</a>
            @endif
        </form>
    </div>

    {{-- Bulk form (terpisah dari tabel) --}}
    <form id="bulk-form-tickets" method="POST" action="{{ route('tickets.bulk-delete') }}">
        @csrf
        <div id="bulk-hidden-ids"></div>
    </form>

    {{-- Bulk action bar --}}
    <div id="bulk-bar-tickets" class="hidden rounded-xl px-4 py-2.5 items-center gap-3" style="background:#fef2f2;border:1px solid #fecaca">
        <span class="text-sm font-medium" style="color:#b91c1c"><span id="bulk-count-tickets">0</span> tiket dipilih</span>
        <button type="button" id="bulk-delete-btn-tickets"
                class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-lg"
                style="background:#dc2626;color:#fff"
                onmouseover="this.style.background='#b91c1c'" onmouseout="this.style.background='#dc2626'">
            <i class="fas fa-trash"></i> Hapus yang Dipilih
        </button>
        <button type="button" id="bulk-cancel-tickets" class="text-xs ml-auto" style="color:#ef4444">
            Batal
        </button>
    </div>

    {{-- Mobile card list (Teknisi only) --}}
    @if($isTechnician)
    <div class="sm:hidden bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden divide-y divide-gray-200">
        @forelse($tickets as $ticket)
        @php
        $prioMap = ['low'=>['bg-gray-100 text-gray-600','Rendah'],'medium'=>['bg-blue-100 text-blue-700','Normal'],'high'=>['bg-orange-100 text-orange-700','Tinggi'],'critical'=>['bg-red-100 text-red-700','Kritis']];
        [$prioCls,$prioLbl] = $prioMap[$ticket->priority] ?? ['bg-gray-100 text-gray-500',ucfirst($ticket->priority)];
        $stMap = ['open'=>['bg-yellow-100 text-yellow-700','Open'],'in_progress'=>['bg-blue-100 text-blue-700','In Progress'],'resolved'=>['bg-green-100 text-green-700','Resolved'],'closed'=>['bg-gray-100 text-gray-500','Closed']];
        [$stCls,$stLbl] = $stMap[$ticket->status] ?? ['bg-gray-100 text-gray-500',$ticket->status];
        @endphp
        <div class="p-4">
            <div class="flex items-start justify-between gap-2 mb-2">
                <div class="min-w-0">
                    <p class="font-semibold text-gray-800 text-sm leading-tight truncate">{{ $ticket->title }}</p>
                    <p class="font-mono text-xs text-gray-400 mt-0.5">{{ $ticket->ticket_number }}</p>
                </div>
                <div class="flex items-center gap-1.5 flex-shrink-0">
                    <a href="{{ route('tickets.detail', $ticket) }}"
                            class="inline-flex items-center gap-1 px-2.5 py-1.5 bg-blue-50 text-blue-700 text-xs font-semibold rounded-lg hover:bg-blue-100">
                        <i class="fas fa-circle-info"></i> Detail
                    </a>
                    <button type="button" onclick="openEdit({{ $ticket->id }})"
                            class="inline-flex items-center gap-1 px-2.5 py-1.5 bg-gray-100 text-gray-600 text-xs font-semibold rounded-lg hover:bg-gray-200">
                        <i class="fas fa-edit"></i>
                    </button>
                </div>
            </div>
            @if($ticket->customer)
            <p class="text-xs text-gray-500 mb-1.5"><i class="fas fa-user text-gray-400 mr-1"></i>{{ $ticket->customer->name }}</p>
            @endif
            <div class="flex flex-wrap items-center gap-1.5">
                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium {{ $stCls }}">{{ $stLbl }}</span>
                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium {{ $prioCls }}">{{ $prioLbl }}</span>
                @if($ticket->complaintType)
                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium {{ $ticket->complaintType->color }}">{{ $ticket->complaintType->name }}</span>
                @endif
                <span class="text-xs text-gray-400 ml-auto flex items-center gap-1.5">
                    {{ $ticket->created_at->format('d M Y') }}
                    @if(is_null($ticket->created_by))
                    <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded-full text-xs font-medium bg-indigo-50 text-indigo-600 border border-indigo-100">
                        <i class="fas fa-mobile-alt text-[10px]"></i> Dari App
                    </span>
                    @endif
                </span>
            </div>
        </div>
        @empty
        <div class="py-12 text-center text-gray-400 text-sm">Tidak ada tiket.</div>
        @endforelse
    </div>
    @endif

    {{-- Tabel --}}
    <div class="{{ $isTechnician ? 'hidden sm:block' : '' }} bg-white rounded-xl shadow-sm border border-gray-100 overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 text-gray-500 text-xs uppercase tracking-wide border-b border-gray-100">
                <tr>
                    @if(!$isTechnician)
                    <th class="px-4 py-1.5 w-10"><input type="checkbox" id="check-all-tickets" class="w-4 h-4 text-blue-600 rounded border-gray-300"></th>
                    @endif
                    <th class="px-4 py-1.5 text-left">No. Tiket</th>
                    <th class="px-4 py-1.5 text-left">Pelanggan</th>
                    <th class="px-4 py-1.5 text-left">Judul</th>
                    <th class="px-4 py-1.5 text-left">Prioritas</th>
                    <th class="px-4 py-1.5 text-left">Status</th>
                    <th class="px-4 py-1.5 text-left">Jenis</th>
                    <th class="px-4 py-1.5 text-left">Teknisi</th>
                    <th class="px-4 py-1.5 text-left">Dibuat</th>
                    <th class="px-4 py-1.5"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200">
                @forelse($tickets as $ticket)
                <tr class="hover:bg-gray-50 transition-colors">
                    @if(!$isTechnician)
                    <td class="px-4 py-1.5">
                        <input type="checkbox" name="ids[]" value="{{ $ticket->id }}" class="row-check-tickets w-4 h-4 text-blue-600 rounded border-gray-300">
                    </td>
                    @endif
                    <td class="px-4 py-1.5">
                        <span class="font-mono text-xs font-semibold text-gray-700">{{ $ticket->ticket_number }}</span>
                    </td>
                    <td class="px-4 py-1.5 text-gray-700">
                        @if($ticket->customer)
                        <div class="font-medium text-xs">{{ $ticket->customer->name }}</div>
                        <div class="text-gray-400 text-xs">{{ $ticket->customer->customer_id }}</div>
                        @else
                        <span class="text-gray-400 text-xs">—</span>
                        @endif
                    </td>
                    <td class="px-4 py-1.5 max-w-xs">
                        <div class="font-medium text-gray-800 truncate">{{ $ticket->title }}</div>
                        @if($ticket->description)
                        <div class="text-gray-400 text-xs truncate">{{ Str::limit($ticket->description, 60) }}</div>
                        @endif
                    </td>
                    <td class="px-4 py-1.5">
                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium {{ $ticket->priority_color }}">
                            {{ ucfirst($ticket->priority) }}
                        </span>
                    </td>
                    <td class="px-4 py-1.5">
                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium {{ $ticket->status_color }}">
                            {{ match($ticket->status) {
                                'open'        => 'Open',
                                'in_progress' => 'In Progress',
                                'resolved'    => 'Resolved',
                                'closed'      => 'Closed',
                            } }}
                        </span>
                        {{-- Info resolve: siapa & kapan tiket ditandai selesai --}}
                        @if($ticket->resolved_at)
                        <div class="mt-1 text-[11px] text-gray-400 leading-tight">
                            <i class="fas fa-circle-check text-green-500 text-[9px] mr-0.5"></i>
                            @if($ticket->resolvedBy)oleh <span class="text-gray-600 font-medium">{{ $ticket->resolvedBy->name }}</span><br>@endif
                            {{ $ticket->resolved_at->format('d M Y H:i') }}
                        </div>
                        @endif
                    </td>
                    <td class="px-4 py-1.5">
                        @if($ticket->complaintType)
                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium {{ $ticket->complaintType->color }}">
                            {{ $ticket->complaintType->name }}
                        </span>
                        @else
                        <span class="text-gray-400 text-xs">—</span>
                        @endif
                    </td>
                    <td class="px-4 py-1.5 text-xs text-gray-600">
                        @forelse($ticket->technicians as $tech)
                        <span class="inline-block bg-gray-100 text-gray-700 px-1.5 py-0.5 rounded text-xs mr-0.5 mb-0.5">{{ $tech->name }}</span>
                        @empty
                        <span class="text-gray-400">—</span>
                        @endforelse
                    </td>
                    <td class="px-4 py-1.5 text-xs text-gray-400">
                        {{ $ticket->created_at->format('d M Y') }}
                        @if(is_null($ticket->created_by))
                        <div class="mt-1">
                            <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded-full text-xs font-medium bg-indigo-50 text-indigo-600 border border-indigo-100">
                                <i class="fas fa-mobile-alt text-[10px]"></i> Dari App
                            </span>
                        </div>
                        @endif
                    </td>
                    <td class="px-4 py-1.5 text-center">
                        @if($isTechnician)
                        {{-- Teknisi: tombol langsung (tidak pakai dropdown) --}}
                        <div class="flex items-center justify-center gap-1.5">
                            <a href="{{ route('tickets.detail', $ticket) }}"
                                    class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-blue-50 text-blue-700 text-xs font-semibold rounded-lg hover:bg-blue-100 transition-colors">
                                <i class="fas fa-circle-info"></i> Detail
                            </a>
                            <button type="button"
                                    onclick="openEdit({{ $ticket->id }})"
                                    class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-gray-100 text-gray-600 text-xs font-semibold rounded-lg hover:bg-gray-200 transition-colors">
                                <i class="fas fa-edit"></i> Update
                            </button>
                        </div>
                        @else
                        {{-- Admin: tombol Detail + dropdown --}}
                        <div class="flex items-center justify-center gap-1.5">
                            <a href="{{ route('tickets.detail', $ticket) }}"
                                    class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-blue-50 text-blue-700 text-xs font-semibold rounded-lg hover:bg-blue-100 transition-colors">
                                <i class="fas fa-circle-info"></i> Detail
                            </a>
                        <div class="relative inline-block" x-data="{ open: false, top: 0, right: 0 }">
                            <button @click.stop="const r=$el.getBoundingClientRect();top=r.bottom+4;right=window.innerWidth-r.right;open=!open"
                                    class="p-1.5 rounded-lg text-gray-400 hover:text-gray-700 hover:bg-gray-100 transition-colors">
                                <i class="fas fa-ellipsis-v"></i>
                            </button>
                            <div x-show="open" @click.outside="open=false" x-transition
                                 :style="`position:fixed;top:${top}px;right:${right}px;z-index:9999;width:192px`"
                                 class="bg-white border border-gray-200 rounded-xl shadow-lg overflow-hidden">
                                <button type="button"
                                        @click="open=false; openEdit({{ $ticket->id }})"
                                        class="w-full flex items-center gap-2.5 px-4 py-2.5 text-sm text-gray-700 hover:bg-gray-50">
                                    <i class="fas fa-edit w-4 text-blue-500"></i> Edit
                                </button>
                                <div class="border-t border-gray-100"></div>
                                <button type="button"
                                        @click="open=false; openQuickStatus({{ $ticket->id }}, '{{ $ticket->status }}')"
                                        class="w-full flex items-center gap-2.5 px-4 py-2.5 text-sm text-gray-700 hover:bg-orange-50">
                                    <i class="fas fa-exchange-alt w-4 text-orange-500"></i> Update Status
                                </button>
                                <div class="border-t border-gray-100"></div>
                                <form method="POST" action="{{ route('tickets.notify-tech', $ticket) }}">
                                    @csrf
                                    <button type="submit" class="w-full flex items-center gap-2.5 px-4 py-2.5 text-sm text-gray-700 hover:bg-green-50">
                                        <i class="fab fa-whatsapp w-4 text-green-500"></i> Kirim ke Teknisi
                                    </button>
                                </form>
                                <form method="POST" action="{{ route('tickets.notify-customer', $ticket) }}">
                                    @csrf
                                    <button type="submit" class="w-full flex items-center gap-2.5 px-4 py-2.5 text-sm text-gray-700 hover:bg-green-50">
                                        <i class="fab fa-whatsapp w-4 text-green-500"></i> Kirim ke Pelanggan
                                    </button>
                                </form>
                                @if($ticket->status === 'resolved')
                                <div class="border-t border-gray-100"></div>
                                <form id="form-close-trouble-{{ $ticket->id }}" method="POST" action="{{ route('tickets.close', $ticket) }}">
                                    @csrf
                                    <button type="button"
                                            onclick="confirmDialog('Tutup tiket {{ $ticket->ticket_number }} dan pindahkan ke laporan gangguan?', function(){ document.getElementById('form-close-trouble-{{ $ticket->id }}').submit(); }, 'Ya, Tutup Tiket')"
                                            class="w-full flex items-center gap-2.5 px-4 py-2.5 text-sm hover:bg-green-50" style="color:#065f46">
                                        <i class="fas fa-flag-checkered w-4 text-green-600"></i> Close Tiket
                                    </button>
                                </form>
                                @endif
                                <div class="border-t border-gray-100"></div>
                                <form id="form-del-trouble-{{ $ticket->id }}" method="POST" action="{{ route('tickets.destroy', $ticket) }}">
                                    @csrf @method('DELETE')
                                    <button type="button"
                                            onclick="confirmDialog('Hapus tiket {{ $ticket->ticket_number }}?', function(){ document.getElementById('form-del-trouble-{{ $ticket->id }}').submit(); }, 'Ya, Hapus')"
                                            class="w-full flex items-center gap-2.5 px-4 py-2.5 text-sm hover:bg-red-50" style="color:#dc2626">
                                        <i class="fas fa-trash w-4"></i> Hapus
                                    </button>
                                </form>
                            </div>
                        </div>
                        </div>{{-- end flex wrapper admin --}}
                        @endif
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="{{ $isTechnician ? 9 : 10 }}" class="px-4 py-14 text-center text-gray-400">
                        <i class="fas fa-ticket text-gray-200 text-5xl mb-3 block"></i>
                        Belum ada tiket gangguan.
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
        @if($tickets->hasPages())
        <div class="px-4 py-3 border-t border-gray-100">{{ $tickets->links() }}</div>
        @endif
    </div>

</div>

{{-- ═══ MODAL TAMBAH TIKET ═══ --}}
<div id="modal-ticket" class="hidden fixed inset-0 flex items-center justify-center p-3 sm:p-5" style="z-index:9999;background:rgba(0,0,0,0.5)">
    <div class="bg-white rounded-2xl shadow-2xl w-full flex flex-col" style="max-width:640px;max-height:90vh">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100 flex-shrink-0">
            <h3 id="ticket-modal-title" class="font-bold text-gray-800">
                <i class="fas fa-ticket mr-2 text-blue-600"></i>Buat Tiket Gangguan
            </h3>
            <button onclick="closeTicketModal()" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
        </div>
        <div class="overflow-y-auto flex-1">
        <form id="ticket-form" method="POST" action="{{ route('tickets.store') }}" class="p-6" enctype="multipart/form-data">
            @csrf
            <span id="ticket-method"></span>

            <div class="grid grid-cols-2 gap-4">

                {{-- Pelanggan dengan search --}}
                <div class="col-span-2">
                    <label class="block text-sm font-semibold text-gray-700 mb-1.5">Pelanggan</label>
                    <div class="relative" id="customer-dropdown">
                        <input type="text" id="tf_customer_search" autocomplete="off"
                               class="w-full px-3 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                               placeholder="Ketik nama / ID pelanggan...">
                        <input type="hidden" name="customer_id" id="tf_customer">
                        <div id="customer-list"
                             class="hidden absolute z-50 w-full mt-1 bg-white border border-gray-200 rounded-xl shadow-lg max-h-48 overflow-y-auto">
                            <div class="px-3 py-2 text-xs text-gray-400 hover:bg-gray-50 cursor-pointer" data-id="" data-label="— Tidak Ada Pelanggan —" data-reseller="">
                                — Tidak Ada Pelanggan —
                            </div>
                            @foreach($customers as $c)
                            <div class="px-3 py-2 text-sm hover:bg-blue-50 cursor-pointer"
                                 data-id="{{ $c->id }}"
                                 data-reseller="{{ $c->reseller_id ?? '' }}"
                                 data-label="{{ $c->name }} ({{ $c->customer_id }}){{ $c->whatsapp ? ' · '.$c->whatsapp : '' }}{{ $c->zone ? ' · '.$c->zone->name : '' }}">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="font-medium text-gray-800">{{ $c->name }}</span>
                                    @if($c->zone)
                                    <span class="shrink-0 text-[11px] px-1.5 py-0.5 rounded bg-blue-50 text-blue-600 border border-blue-100">{{ $c->zone->name }}</span>
                                    @endif
                                </div>
                                <div class="text-xs text-gray-400">{{ $c->customer_id }}{{ $c->whatsapp ? ' · '.$c->whatsapp : '' }}</div>
                            </div>
                            @endforeach
                        </div>
                    </div>
                </div>

                {{-- Judul --}}
                <div class="col-span-2">
                    <label class="block text-sm font-semibold text-gray-700 mb-1.5">Judul Gangguan <span class="text-red-500">*</span></label>
                    <input type="text" name="title" id="tf_title" required
                           class="w-full px-3 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                           placeholder="Contoh: Koneksi terputus-putus">
                </div>

                {{-- Jenis Gangguan --}}
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1.5">Jenis Gangguan</label>
                    <select name="complaint_type_id" id="tf_type"
                            class="w-full px-3 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                        <option value="">— Pilih Jenis —</option>
                        @foreach($complaintTypes as $ct)
                        <option value="{{ $ct->id }}">{{ $ct->name }}</option>
                        @endforeach
                    </select>
                </div>

                {{-- Prioritas --}}
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1.5">Prioritas <span class="text-red-500">*</span></label>
                    <select name="priority" id="tf_priority" required
                            class="w-full px-3 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                        <option value="low">Low</option>
                        <option value="medium" selected>Medium</option>
                        <option value="high">High</option>
                        <option value="critical">Critical</option>
                    </select>
                </div>

                {{-- Status (hanya saat edit) --}}
                <div id="tf_status_wrap" class="hidden">
                    <label class="block text-sm font-semibold text-gray-700 mb-1.5">Status</label>
                    <select name="status" id="tf_status"
                            class="w-full px-3 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                        <option value="open">Open</option>
                        <option value="in_progress">In Progress</option>
                        <option value="resolved">Resolved</option>
                        <option value="closed">Closed</option>
                    </select>
                </div>

                {{-- Penugasan Tiket (Teknisi + Reseller) — searchable multi-select --}}
                <div class="col-span-2" id="assignment-wrap">
                    <div class="flex items-center justify-between mb-1.5">
                        <label class="block text-sm font-semibold text-gray-700">
                            <i class="fas fa-user-tag text-blue-500 mr-1"></i> Penugasan Tiket
                            <span class="text-xs font-normal text-gray-400">(teknisi &amp; reseller)</span>
                        </label>
                        @if(!$technicians->isEmpty())
                        <button type="button" id="btn-auto-assign"
                                onclick="toggleAutoAssign()"
                                class="flex items-center gap-1.5 px-3 py-1 text-xs font-semibold rounded-full border transition-colors border-blue-200 bg-blue-50 text-blue-600 hover:bg-blue-600 hover:text-white">
                            <i class="fas fa-magic"></i> Otomatis Teknisi
                        </button>
                        @endif
                    </div>
                    <input type="hidden" name="auto_assign" id="auto_assign_input" value="0">
                    {{-- Auto-assign badge --}}
                    <div id="auto-assign-notice" class="hidden mb-2 flex items-center gap-2 px-3 py-2 bg-blue-50 border border-blue-200 rounded-xl text-xs text-blue-700">
                        <i class="fas fa-magic"></i>
                        <span>Sistem akan memilih teknisi dengan tiket aktif paling sedikit secara otomatis</span>
                        <button type="button" onclick="toggleAutoAssign()" class="ml-auto text-blue-400 hover:text-blue-600"><i class="fas fa-times"></i></button>
                    </div>

                    {{-- Selected chips --}}
                    <div id="assignment-selected" class="flex flex-wrap gap-1.5 mb-2 min-h-[24px]"></div>

                    {{-- Search input + dropdown --}}
                    <div class="relative" id="assignment-dropdown-container">
                        <div class="flex items-center px-3 py-2 border border-gray-300 rounded-xl bg-white focus-within:ring-2 focus-within:ring-blue-500 focus-within:border-transparent">
                            <i class="fas fa-search text-gray-400 text-xs mr-2"></i>
                            <input type="text" id="assignment-search" autocomplete="off"
                                   class="flex-1 outline-none text-sm bg-transparent"
                                   placeholder="Cari teknisi atau reseller…">
                            <i class="fas fa-chevron-down text-gray-400 text-xs"></i>
                        </div>
                        <div id="assignment-list"
                             class="hidden absolute z-50 w-full mt-1 bg-white border border-gray-200 rounded-xl shadow-lg max-h-72 overflow-y-auto">

                            @if(!$technicians->isEmpty())
                            <div class="px-3 py-1.5 text-[10px] font-bold uppercase tracking-wider text-blue-600 bg-blue-50 border-b border-blue-100 assignment-group" data-group="teknisi">
                                <i class="fas fa-screwdriver-wrench mr-1"></i> Teknisi
                            </div>
                            @foreach($technicians as $tech)
                            <div class="assignment-option flex items-center gap-2 px-3 py-2 hover:bg-blue-50 cursor-pointer text-sm"
                                 data-type="teknisi" data-id="{{ $tech->id }}" data-name="{{ $tech->name }}">
                                <div class="w-4 h-4 rounded border-2 border-gray-300 flex items-center justify-center flex-shrink-0 assignment-check"></div>
                                <i class="fas fa-screwdriver-wrench text-blue-500 text-xs"></i>
                                <span class="flex-1">{{ $tech->name }}</span>
                                <span class="text-[10px] px-1.5 py-0.5 rounded bg-blue-100 text-blue-600 font-medium">Teknisi</span>
                            </div>
                            @endforeach
                            @endif

                            @if(!empty($resellers) && $resellers->isNotEmpty())
                            <div class="px-3 py-1.5 text-[10px] font-bold uppercase tracking-wider text-purple-600 bg-purple-50 border-b border-t border-purple-100 assignment-group" data-group="reseller">
                                <i class="fas fa-handshake mr-1"></i> Reseller
                            </div>
                            @foreach($resellers as $rs)
                            <div class="assignment-option flex items-center gap-2 px-3 py-2 hover:bg-purple-50 cursor-pointer text-sm"
                                 data-type="reseller" data-id="{{ $rs->id }}" data-name="{{ $rs->name }}">
                                <div class="w-4 h-4 rounded border-2 border-gray-300 flex items-center justify-center flex-shrink-0 assignment-check"></div>
                                <i class="fas fa-handshake text-purple-500 text-xs"></i>
                                <span class="flex-1">{{ $rs->name }}</span>
                                <span class="text-[10px] px-1.5 py-0.5 rounded bg-purple-100 text-purple-600 font-medium">Reseller</span>
                            </div>
                            @endforeach
                            @endif

                            <div id="assignment-empty" class="hidden px-3 py-4 text-center text-xs text-gray-400">
                                Tidak ada hasil.
                            </div>
                        </div>
                    </div>

                    {{-- Hidden inputs generated by JS --}}
                    <div id="assignment-hidden-inputs"></div>

                    @if($technicians->isEmpty() && (empty($resellers) || $resellers->isEmpty()))
                    <p class="text-xs text-gray-400 mt-1">Belum ada teknisi maupun reseller aktif.</p>
                    @endif
                </div>

                {{-- Deskripsi --}}
                <div class="col-span-2">
                    <label class="block text-sm font-semibold text-gray-700 mb-1.5">Deskripsi</label>
                    <textarea name="description" id="tf_desc" rows="3"
                              class="w-full px-3 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 resize-none"
                              placeholder="Detail gangguan..."></textarea>
                </div>

                {{-- Catatan Teknisi (hanya saat edit) --}}
                <div id="tf_notes_wrap" class="col-span-2 hidden">
                    <label class="block text-sm font-semibold text-gray-700 mb-1.5">Catatan Teknisi</label>
                    <textarea name="technician_notes" id="tf_notes" rows="2"
                              class="w-full px-3 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 resize-none"
                              placeholder="Hasil pengecekan, tindakan yang dilakukan..."></textarea>
                </div>

                {{-- Foto Progres (hanya saat edit) --}}
                <div id="tf_photos_wrap" class="col-span-2 hidden">
                    <p class="text-sm font-semibold text-gray-700 mb-2">Foto Progres</p>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1.5">
                            Foto Jalur FO Pelanggan <span class="text-red-500">*</span>
                            <span class="text-gray-400 font-normal">(wajib)</span>
                        </label>
                        <label id="tf_photo1_label" class="flex flex-col items-center justify-center w-full h-28 border-2 border-dashed border-gray-300 rounded-xl cursor-pointer hover:border-blue-400 hover:bg-blue-50 transition-colors overflow-hidden relative">
                            <img id="tf_photo1_preview" class="hidden absolute inset-0 w-full h-full object-cover rounded-xl">
                            <div id="tf_photo1_placeholder" class="flex flex-col items-center gap-1 text-gray-400">
                                <i class="fas fa-camera text-2xl"></i>
                                <span class="text-xs">Pilih foto</span>
                            </div>
                            <input type="file" name="photo_progress_1" id="tf_photo1" accept="image/*" class="hidden"
                                   onchange="previewPhoto(this,'tf_photo1_preview','tf_photo1_placeholder')">
                        </label>
                        <p id="tf_photo1_name" class="text-xs text-gray-400 mt-1 truncate"></p>
                    </div>
                </div>
            </div>

            <div class="flex justify-end flex-wrap gap-2 mt-5">
                <button type="button" onclick="closeTicketModal()"
                        class="px-4 py-2 text-sm text-gray-600 border border-gray-200 rounded-xl hover:bg-gray-50">Batal</button>
                {{-- Mode BUAT: dua tombol terpisah — buat saja vs buat + kirim WhatsApp --}}
                <button type="submit" name="send_notification" value="0" id="tf_submit_create"
                        class="px-5 py-2 text-sm rounded-xl font-semibold border border-blue-600 text-blue-700 bg-white hover:bg-blue-50">
                    <i class="fas fa-save mr-1"></i> Buat Tiket
                </button>
                <button type="submit" name="send_notification" value="1" id="tf_submit_notify"
                        style="background-color:#2563eb;color:#fff;"
                        class="px-5 py-2 text-sm rounded-xl font-semibold hover:opacity-90">
                    <i class="fab fa-whatsapp mr-1"></i> Buat &amp; Kirim Notifikasi
                </button>
                {{-- Mode EDIT: satu tombol simpan --}}
                <button type="submit" id="tf_submit_edit" disabled
                        style="background-color:#2563eb;color:#fff;"
                        class="hidden px-5 py-2 text-sm rounded-xl font-semibold hover:opacity-90">
                    <i class="fas fa-save mr-1"></i> Simpan Perubahan
                </button>
            </div>
        </form>
        </div>
    </div>
</div>

{{-- ═══ MODAL UPDATE STATUS (TEKNISI) ═══ --}}
@if($isTechnician)
<div id="modal-status" class="hidden fixed inset-0 flex items-center justify-center p-3 sm:p-5" style="z-index:9999;background:rgba(0,0,0,0.5)">
    <div class="bg-white rounded-2xl shadow-2xl w-full" style="max-width:480px">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100">
            <h3 class="font-bold text-gray-800"><i class="fas fa-edit mr-2 text-blue-600"></i>Update Tiket</h3>
            <button onclick="document.getElementById('modal-status').classList.add('hidden')" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
        </div>
        <form id="status-form" method="POST" class="p-6 space-y-4" enctype="multipart/form-data">
            @csrf
            @method('PUT')
            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Status</label>
                <select name="status" id="sf_status"
                        class="w-full px-3 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                    <option value="open">Open</option>
                    <option value="in_progress">In Progress</option>
                    <option value="resolved">Resolved</option>
                    <option value="closed">Closed</option>
                </select>
            </div>
            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Catatan Teknisi</label>
                <textarea name="technician_notes" id="sf_notes" rows="3"
                          class="w-full px-3 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 resize-none"
                          placeholder="Hasil pengecekan, tindakan yang dilakukan..."></textarea>
            </div>
            {{-- Foto Progres --}}
            <div>
                <p class="text-sm font-semibold text-gray-700 mb-2">Foto Progres</p>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1.5">
                        Foto Jalur FO Pelanggan
                        <span class="text-gray-400 font-normal">(opsional, ganti jika perlu)</span>
                    </label>
                    <label class="flex flex-col items-center justify-center w-full h-28 border-2 border-dashed border-gray-300 rounded-xl cursor-pointer hover:border-blue-400 hover:bg-blue-50 transition-colors overflow-hidden relative">
                        <img id="sf_photo1_preview" class="hidden absolute inset-0 w-full h-full object-cover rounded-xl">
                        <div id="sf_photo1_placeholder" class="flex flex-col items-center gap-1 text-gray-400">
                            <i class="fas fa-camera text-2xl"></i>
                            <span class="text-xs">Pilih foto</span>
                        </div>
                        <input type="file" name="photo_progress_1" id="sf_photo1" accept="image/*" class="hidden"
                               onchange="previewPhoto(this,'sf_photo1_preview','sf_photo1_placeholder')">
                    </label>
                    <p id="sf_photo1_name" class="text-xs text-gray-400 mt-1 truncate"></p>
                </div>
                <p id="sf_existing_photos" class="hidden mt-2 text-xs text-blue-600"><i class="fas fa-info-circle mr-1"></i>Foto lama tetap tersimpan jika tidak diganti.</p>
            </div>
            <div class="flex justify-end gap-2">
                <button type="button" onclick="document.getElementById('modal-status').classList.add('hidden')"
                        class="px-4 py-2 text-sm text-gray-600 border border-gray-200 rounded-xl hover:bg-gray-50">Batal</button>
                <button type="submit" style="background-color:#2563eb;color:#fff;"
                        class="px-5 py-2 text-sm rounded-xl font-semibold hover:opacity-90">
                    <i class="fas fa-save mr-1"></i> Simpan
                </button>
            </div>
        </form>
    </div>
</div>
@endif

{{-- ═══ MODAL DETAIL TIKET ═══ --}}
<div id="modal-ticket-detail" class="hidden fixed inset-0 flex items-end sm:items-center justify-center sm:p-4" style="z-index:10000;background:rgba(0,0,0,0.6)">
    <div class="bg-white rounded-t-2xl sm:rounded-2xl shadow-2xl w-full flex flex-col" style="max-width:960px;max-height:92vh">

        {{-- Header --}}
        <div class="flex items-start justify-between px-4 sm:px-5 py-4 border-b border-gray-100 flex-shrink-0">
            <div class="flex-1 min-w-0">
                <div class="flex items-center gap-2 flex-wrap">
                    <i class="fas fa-ticket text-red-500"></i>
                    <span id="td_number" class="font-mono text-sm text-gray-500 font-semibold"></span>
                    <span id="td_status_badge" class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold"></span>
                    <span id="td_priority_badge" class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold"></span>
                </div>
                <p id="td_title" class="font-bold text-gray-800 mt-1.5 text-base truncate"></p>
            </div>
            <button onclick="closeTicketDetail()" class="text-gray-400 hover:text-gray-600 text-xl leading-none ml-4 flex-shrink-0 mt-0.5">&times;</button>
        </div>

        {{-- Body --}}
        <div class="overflow-y-auto flex-1 p-4 sm:p-5">

            {{-- Baris 1: Detail Gangguan (full width) --}}
            <div class="bg-red-50 border border-red-100 rounded-xl p-4 mb-4">
                <p class="text-xs font-bold text-red-700 uppercase tracking-wider mb-2.5"><i class="fas fa-exclamation-triangle mr-1"></i>Detail Gangguan</p>
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 text-sm mb-3">
                    <div><span class="text-xs text-gray-400 block">Jenis Gangguan</span><p id="td_type" class="text-gray-700 font-medium mt-0.5"></p></div>
                    <div><span class="text-xs text-gray-400 block">Dilaporkan</span><p id="td_created_at" class="text-gray-700 mt-0.5"></p></div>
                </div>
                <p id="td_description" class="text-sm text-gray-700 leading-relaxed"></p>
                <div id="td_notes_wrap" class="hidden mt-3 pt-3 border-t border-red-200">
                    <p class="text-xs font-semibold text-red-700 mb-1"><i class="fas fa-note-sticky mr-1"></i>Catatan Teknisi:</p>
                    <p id="td_notes" class="text-sm text-gray-700"></p>
                </div>
            </div>

            {{-- Baris 2: Pelanggan + Teknis (2 kolom) --}}
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 mb-4">

                {{-- Data Pelanggan --}}
                <div id="td_customer_wrap" class="hidden">
                    <p class="text-xs font-bold text-gray-500 uppercase tracking-wider mb-2"><i class="fas fa-user mr-1"></i>Data Pelanggan</p>
                    <div class="bg-gray-50 rounded-xl p-4 space-y-2.5 text-sm h-full">
                        <div class="grid grid-cols-2 gap-x-4 gap-y-2.5">
                            <div><span class="text-xs text-gray-400 block">Nama</span><p id="td_cust_name" class="font-semibold text-gray-800 mt-0.5 truncate"></p></div>
                            <div><span class="text-xs text-gray-400 block">ID Pelanggan</span><p id="td_cust_id" class="font-mono text-sm font-semibold text-gray-800 mt-0.5"></p></div>
                            <div><span class="text-xs text-gray-400 block">WhatsApp</span>
                                <a id="td_cust_wa_link" href="#" target="_blank" class="text-green-600 font-medium hover:underline text-sm mt-0.5 block truncate"></a>
                            </div>
                            <div><span class="text-xs text-gray-400 block">Email</span><p id="td_cust_email" class="text-gray-700 mt-0.5 truncate"></p></div>
                            <div class="col-span-2"><span class="text-xs text-gray-400 block">Alamat</span><p id="td_cust_addr" class="text-gray-700 mt-0.5"></p></div>
                            <div><span class="text-xs text-gray-400 block">Paket</span><p id="td_cust_pkg" class="font-semibold text-blue-700 mt-0.5"></p></div>
                            <div><span class="text-xs text-gray-400 block">Zona</span><p id="td_cust_zone" class="text-gray-700 mt-0.5"></p></div>
                            <div><span class="text-xs text-gray-400 block">Status</span><p id="td_cust_status" class="font-semibold mt-0.5"></p></div>
                            <div><span class="text-xs text-gray-400 block">Bergabung</span><p id="td_cust_join" class="text-gray-700 mt-0.5"></p></div>
                        </div>
                    </div>
                </div>

                {{-- Data Teknis + Lapangan --}}
                <div class="space-y-4">
                    <div id="td_tech_wrap" class="hidden">
                        <p class="text-xs font-bold text-gray-500 uppercase tracking-wider mb-2 flex items-center gap-2">
                            <i class="fas fa-network-wired mr-1"></i>Data Teknis
                            <span id="td_conn_badge" class="hidden inline-flex items-center gap-1 px-2 py-0.5 text-[10px] font-medium rounded-full"></span>
                        </p>
                        <div class="bg-blue-50 rounded-xl p-4 grid grid-cols-2 gap-x-4 gap-y-2.5 text-sm">
                            <div id="td_pppoe_wrap" class="hidden"><span class="text-xs text-gray-400 block">PPPoE Username</span><p id="td_pppoe" class="font-mono font-semibold text-gray-800 mt-0.5 truncate"></p></div>
                            <div><span class="text-xs text-gray-400 block">IP Address</span><p id="td_ip" class="font-mono text-gray-700 mt-0.5"></p></div>
                            <div id="td_netmask_wrap" class="hidden"><span class="text-xs text-gray-400 block">Netmask</span><p id="td_netmask" class="font-mono text-gray-700 mt-0.5"></p></div>
                            <div id="td_gateway_wrap" class="hidden"><span class="text-xs text-gray-400 block">Gateway</span><p id="td_gateway" class="font-mono text-gray-700 mt-0.5"></p></div>
                            <div id="td_dns_wrap" class="hidden col-span-2"><span class="text-xs text-gray-400 block">DNS</span><p id="td_dns" class="font-mono text-gray-700 mt-0.5 break-all"></p></div>
                            <div><span class="text-xs text-gray-400 block">MAC Address</span><p id="td_mac" class="font-mono text-gray-700 mt-0.5"></p></div>
                            <div><span class="text-xs text-gray-400 block">Mikrotik</span><p id="td_mikrotik" class="text-gray-700 mt-0.5 truncate"></p></div>
                            <div class="col-span-2"><span class="text-xs text-gray-400 block">Modem SN</span><p id="td_modem_sn" class="font-mono text-gray-700 mt-0.5"></p></div>
                        </div>
                    </div>

                    <div id="td_field_wrap" class="hidden">
                        <p class="text-xs font-bold text-gray-500 uppercase tracking-wider mb-2"><i class="fas fa-tower-broadcast mr-1"></i>Data Lapangan</p>
                        <div class="bg-green-50 rounded-xl p-4 grid grid-cols-2 gap-x-4 gap-y-2.5 text-sm">
                            <div><span class="text-xs text-gray-400 block">OLT</span><p id="td_olt" class="text-gray-800 font-medium mt-0.5 truncate"></p></div>
                            <div><span class="text-xs text-gray-400 block">Port OLT</span><p id="td_olt_port" class="font-mono text-gray-700 mt-0.5"></p></div>
                            <div><span class="text-xs text-gray-400 block">OLT SN</span><p id="td_olt_sn" class="font-mono text-gray-700 mt-0.5"></p></div>
                            <div><span class="text-xs text-gray-400 block">ODP</span><p id="td_odp" class="text-gray-700 mt-0.5 truncate"></p></div>
                            <div id="td_coords_wrap" class="hidden col-span-2"><span class="text-xs text-gray-400 block">Koordinat</span><p id="td_coords" class="font-mono text-gray-700 mt-0.5"></p></div>
                            <div id="td_maps_wrap" class="hidden col-span-2 mt-1">
                                <a id="td_maps_link" href="#" target="_blank"
                                   class="inline-flex items-center gap-2 px-3 py-1.5 bg-white text-green-700 text-xs font-medium rounded-lg hover:bg-green-100 border border-green-200">
                                    <i class="fas fa-map-marker-alt"></i> Buka Google Maps
                                </a>
                            </div>
                        </div>
                    </div>
                </div>

            </div>

            {{-- Baris 3: Foto --}}
            <div id="td_photos_wrap" class="hidden mb-4">
                <p class="text-xs font-bold text-gray-500 uppercase tracking-wider mb-2"><i class="fas fa-camera mr-1"></i>Foto Instalasi</p>
                <div class="flex flex-wrap gap-2" id="td_photos_grid"></div>
            </div>

            {{-- Baris 4: Riwayat Progress --}}
            <div class="border-t border-gray-100 pt-4 mb-4">
                <p class="text-xs font-bold text-gray-500 uppercase tracking-wider mb-3">
                    <i class="fas fa-stream mr-1"></i>Riwayat Progress
                </p>
                <div id="td_progresses" class="space-y-2 mb-3 max-h-52 overflow-y-auto pr-1">
                    <p class="text-xs text-gray-400 text-center py-4" id="td_progress_empty">Belum ada progress.</p>
                </div>
                {{-- Form tambah progress --}}
                <form id="td_progress_form" method="POST" class="flex gap-2 items-end">
                    @csrf
                    <textarea name="message" rows="2" required
                              placeholder="Tulis update progress..."
                              id="td_progress_msg"
                              class="flex-1 px-3 py-2 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 resize-none"></textarea>
                    <button type="submit" style="background:#2563eb;color:#fff"
                            class="px-4 py-2 text-sm rounded-xl font-semibold hover:opacity-90 flex-shrink-0 self-end whitespace-nowrap">
                        <i class="fas fa-paper-plane mr-1"></i>Kirim
                    </button>
                </form>
            </div>

            {{-- Baris 5: Update Status --}}
            <div class="border-t border-gray-100 pt-4">
                <p class="text-xs font-bold text-gray-500 uppercase tracking-wider mb-3"><i class="fas fa-edit mr-1"></i>Update Status</p>
                <form id="td_update_form" method="POST" class="flex flex-wrap gap-3 items-start">
                    @csrf @method('PUT')
                    <select name="status" id="td_update_status"
                            class="px-3 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white" style="min-width:160px">
                        <option value="open">Open</option>
                        <option value="in_progress">In Progress</option>
                        <option value="resolved">Resolved</option>
                        <option value="closed">Closed</option>
                    </select>
                    <textarea name="technician_notes" id="td_update_notes" rows="2"
                              placeholder="Catatan teknisi (tindakan yang dilakukan, hasil pengecekan...)"
                              class="flex-1 min-w-[220px] px-3 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 resize-none"></textarea>
                    <button type="submit" style="background:#2563eb;color:#fff"
                            class="px-5 py-2.5 text-sm rounded-xl font-semibold hover:opacity-90 flex-shrink-0 self-end">
                        <i class="fas fa-save mr-1"></i>Simpan
                    </button>
                </form>
            </div>

        </div>
    </div>
</div>

{{-- ═══ MODAL QUICK STATUS ═══ --}}
<div id="modal-quick-status" class="hidden fixed inset-0 flex items-center justify-center p-4" style="z-index:10050;background:rgba(0,0,0,0.5)">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-sm">
        <div class="flex items-center justify-between px-5 py-4 border-b border-gray-100">
            <h3 class="font-bold text-gray-800 text-sm"><i class="fas fa-exchange-alt mr-2 text-orange-500"></i>Update Status Tiket</h3>
            <button onclick="closeQuickStatus()" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
        </div>
        <form id="quick-status-form" method="POST" class="p-5 space-y-4">
            @csrf @method('PUT')
            <input type="hidden" id="qs-title" name="title">
            <input type="hidden" id="qs-priority" name="priority">
            <div>
                <label class="block text-xs font-semibold text-gray-600 mb-2">Status Baru</label>
                <div class="grid grid-cols-2 gap-2" id="qs-status-grid">
                    @foreach(['open'=>['Open','bg-yellow-50 border-yellow-300 text-yellow-700','fa-circle-dot'],'in_progress'=>['In Progress','bg-blue-50 border-blue-300 text-blue-700','fa-spinner'],'resolved'=>['Resolved','bg-green-50 border-green-300 text-green-700','fa-circle-check'],'closed'=>['Closed','bg-gray-50 border-gray-300 text-gray-600','fa-lock']] as $val=>[$lbl,$cls,$ico])
                    <label class="qs-status-opt flex items-center gap-2.5 px-3 py-2.5 rounded-xl border-2 cursor-pointer transition-all border-gray-200 text-gray-500 hover:border-gray-300"
                           data-value="{{ $val }}" data-cls="{{ $cls }}">
                        <input type="radio" name="status" value="{{ $val }}" class="hidden">
                        <i class="fas {{ $ico }} text-sm"></i>
                        <span class="text-sm font-medium">{{ $lbl }}</span>
                    </label>
                    @endforeach
                </div>
            </div>
            <div>
                <label class="block text-xs font-semibold text-gray-600 mb-1.5">Catatan <span class="text-gray-400 font-normal">(opsional)</span></label>
                <textarea name="technician_notes" id="qs-notes" rows="2"
                          placeholder="Catatan tindakan / hasil pengecekan..."
                          class="w-full px-3 py-2.5 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-orange-400 resize-none"></textarea>
            </div>
            <div class="flex gap-2 justify-end">
                <button type="button" onclick="closeQuickStatus()"
                        class="px-4 py-2 text-sm text-gray-600 bg-gray-100 rounded-xl hover:bg-gray-200 font-medium">Batal</button>
                <button type="submit"
                        class="px-5 py-2 text-sm text-white rounded-xl font-semibold hover:opacity-90"
                        style="background:#ea580c">
                    <i class="fas fa-save mr-1"></i>Simpan
                </button>
            </div>
        </form>
    </div>
</div>

{{-- Lightbox foto --}}
<div id="lightbox" class="hidden fixed inset-0 flex items-center justify-center" style="z-index:10100;background:rgba(0,0,0,0.9)"
     onclick="document.getElementById('lightbox').classList.add('hidden')">
    <img id="lightbox-img" src="" alt="" class="rounded-xl shadow-2xl object-contain" style="max-height:90vh;max-width:90vw">
    <button class="absolute top-4 right-4 text-white text-2xl leading-none hover:text-gray-300" onclick="event.stopPropagation();document.getElementById('lightbox').classList.add('hidden')">&times;</button>
</div>

@php
    $ticketsJson = $tickets->load([
        'customer.package','customer.zone','customer.oltDevice',
        'customer.odp','customer.mikrotikDevice','technicians','progresses'
    ])->keyBy('id');
@endphp
@push('scripts')
<script>
const TICKETS = @json($ticketsJson);
const TICKET_PHOTOS = {
    @foreach($tickets as $t)
    {{ $t->id }}: {
        ktp:      '{{ $t->customer && $t->customer->ktp_photo      ? url("secure-file/".$t->customer->ktp_photo) : "" }}',
        house:    '{{ $t->customer && $t->customer->photo_house    ? "/storage/".$t->customer->photo_house    : "" }}',
        modem:    '{{ $t->customer && $t->customer->photo_modem    ? "/storage/".$t->customer->photo_modem    : "" }}',
        odp:      '{{ $t->customer && $t->customer->photo_odp      ? "/storage/".$t->customer->photo_odp      : "" }}',
        fo_power: '{{ $t->customer && $t->customer->photo_fo_power ? "/storage/".$t->customer->photo_fo_power : "" }}',
        speedtest:'{{ $t->customer && $t->customer->photo_speedtest? "/storage/".$t->customer->photo_speedtest: "" }}',
    },
    @endforeach
};

const TICKET_UPDATE_ROUTES = {
    @foreach($tickets as $t)
    {{ $t->id }}: '{{ route('tickets.update', $t) }}',
    @endforeach
};
const IS_TECHNICIAN = {{ $isTechnician ? 'true' : 'false' }};

// ── Searchable customer dropdown ───────────────────────────────────────────
const customerSearch = document.getElementById('tf_customer_search');
const customerHidden = document.getElementById('tf_customer');
const customerList   = document.getElementById('customer-list');
const allCustomerItems = customerList ? Array.from(customerList.querySelectorAll('[data-id]')) : [];

if (customerSearch) {
    customerSearch.addEventListener('focus', () => customerList.classList.remove('hidden'));
    customerSearch.addEventListener('input', function() {
        const q = this.value.toLowerCase();
        allCustomerItems.forEach(item => {
            item.style.display = item.dataset.label.toLowerCase().includes(q) ? '' : 'none';
        });
        customerList.classList.remove('hidden');
        if (!this.value) customerHidden.value = '';
    });
    allCustomerItems.forEach(item => {
        item.addEventListener('click', function() {
            customerHidden.value  = this.dataset.id;
            customerSearch.value  = this.dataset.id ? this.querySelector('.font-medium')?.textContent || this.dataset.label : '';
            customerList.classList.add('hidden');
            // Auto-isi reseller dari customer (kalau ada)
            const rsId = this.dataset.reseller || '';
            if (rsId && typeof setSelectedReseller === 'function') {
                setSelectedReseller(rsId);
            }
        });
    });
    document.addEventListener('click', e => {
        if (!document.getElementById('customer-dropdown')?.contains(e.target)) {
            customerList.classList.add('hidden');
        }
    });
}

function setCustomer(id, label) {
    if (customerHidden) customerHidden.value = id || '';
    if (customerSearch) customerSearch.value = label || '';
}

// ── Merged Penugasan: Teknisi + Reseller (searchable multi-select) ─────────
// selectedAssignments: { 'teknisi-1': {type, id, name}, 'reseller-3': {...} }
let selectedAssignments = {};

function _asgKey(type, id) { return type + '-' + id; }

function renderAssignmentSelection() {
    const badge  = document.getElementById('assignment-selected');
    const hidden = document.getElementById('assignment-hidden-inputs');
    if (!badge || !hidden) return;

    badge.innerHTML  = '';
    hidden.innerHTML = '';

    Object.values(selectedAssignments).forEach(a => {
        const isReseller = a.type === 'reseller';
        const chipCls = isReseller
            ? 'bg-purple-100 text-purple-700 border-purple-200'
            : 'bg-blue-100 text-blue-700 border-blue-200';
        const icon = isReseller ? 'fa-handshake' : 'fa-screwdriver-wrench';

        const b = document.createElement('span');
        b.className = 'inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs font-medium border ' + chipCls;
        b.innerHTML = '<i class="fas ' + icon + ' text-[10px]"></i>' + escapeHtml(a.name) +
            '<button type="button" class="ml-0.5 hover:text-red-600" onclick="removeAssignment(\'' + a.type + '\',' + a.id + ')">×</button>';
        badge.appendChild(b);

        // hidden input
        const inp = document.createElement('input');
        inp.type  = 'hidden';
        if (a.type === 'teknisi') {
            inp.name  = 'technician_ids[]';
            inp.value = a.id;
        } else {
            inp.name  = 'reseller_id';
            inp.value = a.id;
        }
        hidden.appendChild(inp);
    });

    // Update check icons
    document.querySelectorAll('.assignment-option').forEach(opt => {
        const k = _asgKey(opt.dataset.type, opt.dataset.id);
        const c = opt.querySelector('.assignment-check');
        if (selectedAssignments[k]) {
            c.innerHTML = '<i class="fas fa-check text-blue-600" style="font-size:10px"></i>';
            c.classList.add('border-blue-500', 'bg-blue-50');
            c.classList.remove('border-gray-300');
        } else {
            c.innerHTML = '';
            c.classList.remove('border-blue-500', 'bg-blue-50');
            c.classList.add('border-gray-300');
        }
    });
}

function escapeHtml(s) {
    return String(s).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
}

function removeAssignment(type, id) {
    delete selectedAssignments[_asgKey(type, id)];
    renderAssignmentSelection();
}

function resetCheckboxes() {
    selectedAssignments = {};
    renderAssignmentSelection();
}

function toggleAutoAssign() {
    const input   = document.getElementById('auto_assign_input');
    const notice  = document.getElementById('auto-assign-notice');
    const dropCon = document.getElementById('assignment-dropdown-container');
    const selArea = document.getElementById('assignment-selected');
    const isOn    = input.value === '1';

    if (isOn) {
        // Turn off
        input.value = '0';
        notice.classList.add('hidden');
        if (dropCon) dropCon.classList.remove('hidden');
        if (selArea) selArea.classList.remove('hidden');
        document.getElementById('btn-auto-assign')?.classList.remove('bg-blue-600','text-white','border-blue-600');
        document.getElementById('btn-auto-assign')?.classList.add('bg-blue-50','text-blue-600','border-blue-200');
    } else {
        // Turn on — only auto-pick teknisi, biarkan reseller manual
        input.value = '1';
        notice.classList.remove('hidden');
        if (dropCon) dropCon.classList.add('hidden');
        if (selArea) selArea.classList.add('hidden');
        // Bersihkan teknisi terpilih (reseller tetap)
        Object.keys(selectedAssignments).forEach(k => {
            if (k.startsWith('teknisi-')) delete selectedAssignments[k];
        });
        renderAssignmentSelection();
        document.getElementById('btn-auto-assign')?.classList.add('bg-blue-600','text-white','border-blue-600');
        document.getElementById('btn-auto-assign')?.classList.remove('bg-blue-50','text-blue-600','border-blue-200');
    }
}

// Populate selections — called from edit mode
function setAssignments(techIds, resellerId) {
    selectedAssignments = {};
    (techIds || []).forEach(id => {
        const opt = document.querySelector('.assignment-option[data-type="teknisi"][data-id="' + id + '"]');
        if (opt) selectedAssignments[_asgKey('teknisi', id)] = { type: 'teknisi', id, name: opt.dataset.name };
    });
    if (resellerId) {
        const opt = document.querySelector('.assignment-option[data-type="reseller"][data-id="' + resellerId + '"]');
        if (opt) selectedAssignments[_asgKey('reseller', resellerId)] = { type: 'reseller', id: resellerId, name: opt.dataset.name };
    }
    renderAssignmentSelection();
}

// Public helper for tf_reseller auto-fill from customer pick
function setSelectedReseller(resellerId) {
    // Hapus reseller lama
    Object.keys(selectedAssignments).forEach(k => { if (k.startsWith('reseller-')) delete selectedAssignments[k]; });
    if (resellerId) {
        const opt = document.querySelector('.assignment-option[data-type="reseller"][data-id="' + resellerId + '"]');
        if (opt) selectedAssignments[_asgKey('reseller', resellerId)] = { type: 'reseller', id: resellerId, name: opt.dataset.name };
    }
    renderAssignmentSelection();
}

// ── Setup dropdown interactions ────────────────────────────────────────────
const asgSearch = document.getElementById('assignment-search');
const asgList   = document.getElementById('assignment-list');
const asgEmpty  = document.getElementById('assignment-empty');

function asgOpen()  { asgList?.classList.remove('hidden'); }
function asgClose() { asgList?.classList.add('hidden'); }

if (asgSearch) {
    asgSearch.addEventListener('focus', asgOpen);
    asgSearch.addEventListener('click', e => { e.stopPropagation(); asgOpen(); });
    asgSearch.addEventListener('input', () => {
        const q = asgSearch.value.toLowerCase().trim();
        let visible = 0;
        document.querySelectorAll('.assignment-option').forEach(opt => {
            const hay = (opt.dataset.name + ' ' + opt.dataset.type).toLowerCase();
            const match = !q || hay.includes(q);
            opt.classList.toggle('hidden', !match);
            if (match) visible++;
        });
        // Hide section headers when their group has no visible options
        document.querySelectorAll('.assignment-group').forEach(g => {
            const grp = g.dataset.group;
            const hasVisible = !!document.querySelector('.assignment-option[data-type="' + grp + '"]:not(.hidden)');
            g.classList.toggle('hidden', !hasVisible);
        });
        asgEmpty?.classList.toggle('hidden', visible > 0);
    });
}

document.querySelectorAll('.assignment-option').forEach(opt => {
    opt.addEventListener('click', e => {
        e.stopPropagation();
        const type = opt.dataset.type;
        const id   = opt.dataset.id;
        const name = opt.dataset.name;
        const key  = _asgKey(type, id);

        if (selectedAssignments[key]) {
            delete selectedAssignments[key];
        } else {
            if (type === 'reseller') {
                // hanya 1 reseller boleh dipilih
                Object.keys(selectedAssignments).forEach(k => {
                    if (k.startsWith('reseller-')) delete selectedAssignments[k];
                });
            }
            selectedAssignments[key] = { type, id, name };
        }
        renderAssignmentSelection();
    });
});

document.addEventListener('click', e => {
    if (!document.getElementById('assignment-dropdown-container')?.contains(e.target)) {
        asgClose();
    }
});

// ── Modal Tiket ────────────────────────────────────────────────────────────
function openAdd() {
    document.getElementById('ticket-modal-title').innerHTML = '<i class="fas fa-ticket mr-2 text-blue-600"></i>Buat Tiket Gangguan';
    document.getElementById('ticket-form').action = '{{ route('tickets.store') }}';
    document.getElementById('ticket-method').innerHTML = '';
    // Mode BUAT: tampilkan dua tombol (buat saja & buat+notif), sembunyikan tombol simpan edit.
    // Tombol nonaktif juga di-disable agar tak jadi default submit saat tekan Enter.
    ['tf_submit_create', 'tf_submit_notify'].forEach(bid => {
        const b = document.getElementById(bid); b.classList.remove('hidden'); b.disabled = false;
    });
    const edB = document.getElementById('tf_submit_edit'); edB.classList.add('hidden'); edB.disabled = true;
    document.getElementById('tf_title').value    = '';
    document.getElementById('tf_desc').value     = '';
    document.getElementById('tf_priority').value = 'medium';
    document.getElementById('tf_type').value     = '';
    const notes = document.getElementById('tf_notes');
    if (notes) notes.value = '';
    setCustomer('', '');
    resetCheckboxes();
    // Reset auto-assign state
    const autoInput = document.getElementById('auto_assign_input');
    if (autoInput && autoInput.value === '1') toggleAutoAssign();
    asgClose();
    if (asgSearch) asgSearch.value = '';
    document.getElementById('tf_status_wrap').classList.add('hidden');
    document.getElementById('tf_notes_wrap').classList.add('hidden');
    document.getElementById('tf_photos_wrap').classList.add('hidden');
    document.getElementById('modal-ticket').classList.remove('hidden');
}

function openEdit(id) {
    const t = TICKETS[id];
    if (!t) return;
    if (IS_TECHNICIAN) {
        document.getElementById('status-form').action = TICKET_UPDATE_ROUTES[id];
        document.getElementById('sf_status').value = t.status;
        document.getElementById('sf_notes').value  = t.technician_notes || '';
        // Foto progres teknisi
        const hasExisting = t.photo_progress_1;
        document.getElementById('sf_existing_photos').classList.toggle('hidden', !hasExisting);
        setPhotoPreview('sf_photo1_preview', 'sf_photo1_placeholder', 'sf_photo1_name', t.photo_progress_1);
        document.getElementById('sf_photo1').value = '';
        document.getElementById('modal-status').classList.remove('hidden');
        return;
    }
    document.getElementById('ticket-modal-title').innerHTML = '<i class="fas fa-edit mr-2 text-blue-600"></i>Edit Tiket';
    document.getElementById('ticket-form').action = TICKET_UPDATE_ROUTES[id];
    document.getElementById('ticket-method').innerHTML = '<input type="hidden" name="_method" value="PUT">';
    // Mode EDIT: hanya tombol simpan, sembunyikan & disable dua tombol buat
    ['tf_submit_create', 'tf_submit_notify'].forEach(bid => {
        const b = document.getElementById(bid); b.classList.add('hidden'); b.disabled = true;
    });
    const edB = document.getElementById('tf_submit_edit'); edB.classList.remove('hidden'); edB.disabled = false;
    // Customer
    const custLabel = t.customer ? (t.customer.name + ' (' + t.customer.customer_id + ')') : '';
    setCustomer(t.customer_id, custLabel);
    document.getElementById('tf_title').value    = t.title;
    document.getElementById('tf_desc').value     = t.description || '';
    document.getElementById('tf_priority').value = t.priority;
    document.getElementById('tf_type').value     = t.complaint_type_id || '';
    document.getElementById('tf_status_wrap').classList.remove('hidden');
    document.getElementById('tf_status').value   = t.status;
    document.getElementById('tf_notes_wrap').classList.remove('hidden');
    document.getElementById('tf_notes').value    = t.technician_notes || '';
    // Foto progres
    document.getElementById('tf_photos_wrap').classList.remove('hidden');
    setPhotoPreview('tf_photo1_preview', 'tf_photo1_placeholder', 'tf_photo1_name', t.photo_progress_1);
    document.getElementById('tf_photo1').value = '';
    // Penugasan: teknisi + reseller
    const techIds = (t.technicians || []).map(tt => tt.id);
    setAssignments(techIds, t.reseller_id || null);
    document.getElementById('modal-ticket').classList.remove('hidden');
}

function closeTicketModal() {
    document.getElementById('modal-ticket').classList.add('hidden');
}

// ── Quick Status Modal ─────────────────────────────────────────────────────
function openQuickStatus(id, currentStatus) {
    const t    = TICKETS[id] || {};
    const form = document.getElementById('quick-status-form');
    form.action = TICKET_UPDATE_ROUTES[id] || '#';

    // Populate required hidden fields (admin update requires title + priority)
    document.getElementById('qs-title').value    = t.title    || '';
    document.getElementById('qs-priority').value = t.priority || 'low';

    // Reset & set current status
    document.querySelectorAll('.qs-status-opt').forEach(opt => {
        opt.classList.remove(...opt.dataset.cls.split(' '));
        opt.classList.add('border-gray-200', 'text-gray-500');
        opt.querySelector('input[type=radio]').checked = false;
    });

    const active = document.querySelector(`.qs-status-opt[data-value="${currentStatus}"]`);
    if (active) {
        active.classList.remove('border-gray-200', 'text-gray-500');
        active.classList.add(...active.dataset.cls.split(' '));
        active.querySelector('input[type=radio]').checked = true;
    }

    document.getElementById('qs-notes').value = t.technician_notes || '';
    document.getElementById('modal-quick-status').classList.remove('hidden');
}

function closeQuickStatus() {
    document.getElementById('modal-quick-status').classList.add('hidden');
}

// Radio pill behavior untuk quick status
document.querySelectorAll('.qs-status-opt').forEach(opt => {
    opt.addEventListener('click', function() {
        document.querySelectorAll('.qs-status-opt').forEach(o => {
            o.classList.remove(...o.dataset.cls.split(' '));
            o.classList.add('border-gray-200', 'text-gray-500');
        });
        this.classList.remove('border-gray-200', 'text-gray-500');
        this.classList.add(...this.dataset.cls.split(' '));
        this.querySelector('input[type=radio]').checked = true;
    });
});

// ── Foto Progres Helpers ───────────────────────────────────────────────────
// Path relatif supaya browser resolve ke current host (cegah masalah APP_URL beda domain)
const STORAGE_BASE = '/storage/';

function previewPhoto(input, previewId, placeholderId) {
    const file = input.files[0];
    if (!file) return;
    const preview = document.getElementById(previewId);
    const placeholder = document.getElementById(placeholderId);
    const reader = new FileReader();
    reader.onload = e => {
        preview.src = e.target.result;
        preview.classList.remove('hidden');
        placeholder.classList.add('hidden');
    };
    reader.readAsDataURL(file);
    // update name hint
    const nameEl = document.getElementById(previewId.replace('_preview','_name'));
    if (nameEl) nameEl.textContent = file.name;
}

function setPhotoPreview(previewId, placeholderId, nameId, path) {
    const preview = document.getElementById(previewId);
    const placeholder = document.getElementById(placeholderId);
    const nameEl = document.getElementById(nameId);
    if (path) {
        preview.src = STORAGE_BASE + path;
        preview.classList.remove('hidden');
        placeholder.classList.add('hidden');
        if (nameEl) nameEl.textContent = 'Foto tersimpan';
    } else {
        preview.src = '';
        preview.classList.add('hidden');
        placeholder.classList.remove('hidden');
        if (nameEl) nameEl.textContent = '';
    }
}

document.addEventListener('keydown', e => {
    if (e.key === 'Escape') {
        closeTicketModal();
        closeTicketDetail();
        const ms = document.getElementById('modal-status');
        if (ms) ms.classList.add('hidden');
    }
});

// ── Modal Detail Tiket (Teknisi) ───────────────────────────────────────────
const TICKET_UPDATE_ROUTES_DETAIL = {
    @foreach($tickets as $t)
    {{ $t->id }}: '{{ route('tickets.update', $t) }}',
    @endforeach
};
const TICKET_PROGRESS_ROUTES = {
    @foreach($tickets as $t)
    {{ $t->id }}: '{{ route('tickets.progress', $t) }}',
    @endforeach
};

function openTicketDetail(id) {
    const t = TICKETS[id];
    if (!t) return;

    // Header
    document.getElementById('td_number').textContent = t.ticket_number;
    document.getElementById('td_title').textContent  = t.title;

    // Status badge
    const stMap = { open:['Open','bg-yellow-100 text-yellow-700'], in_progress:['In Progress','bg-blue-100 text-blue-700'], resolved:['Resolved','bg-green-100 text-green-700'], closed:['Closed','bg-gray-100 text-gray-500'] };
    const [sLbl, sCls] = stMap[t.status] || ['—','bg-gray-100 text-gray-500'];
    const stEl = document.getElementById('td_status_badge');
    stEl.textContent = sLbl; stEl.className = 'inline-flex items-center px-2 py-0.5 rounded-full text-xs font-semibold ' + sCls;

    // Priority badge
    const prMap = { low:['Rendah','bg-gray-100 text-gray-600'], medium:['Normal','bg-blue-100 text-blue-700'], high:['Tinggi','bg-orange-100 text-orange-700'], critical:['Kritis','bg-red-100 text-red-700'] };
    const [pLbl, pCls] = prMap[t.priority] || ['—','bg-gray-100 text-gray-500'];
    const prEl = document.getElementById('td_priority_badge');
    prEl.textContent = pLbl; prEl.className = 'inline-flex items-center px-2 py-0.5 rounded-full text-xs font-semibold ' + pCls;

    // Gangguan
    document.getElementById('td_type').textContent       = t.complaint_type ? t.complaint_type.name : '—';
    document.getElementById('td_created_at').textContent = new Date(t.created_at).toLocaleDateString('id-ID',{day:'2-digit',month:'long',year:'numeric',hour:'2-digit',minute:'2-digit'});
    document.getElementById('td_description').textContent= t.description || 'Tidak ada deskripsi.';
    const notesWrap = document.getElementById('td_notes_wrap');
    if (t.technician_notes) {
        document.getElementById('td_notes').textContent = t.technician_notes;
        notesWrap.classList.remove('hidden');
    } else { notesWrap.classList.add('hidden'); }

    // Data Pelanggan
    const custWrap = document.getElementById('td_customer_wrap');
    if (t.customer) {
        const c = t.customer;
        document.getElementById('td_cust_name').textContent  = c.name || '—';
        document.getElementById('td_cust_id').textContent    = c.customer_id || '—';
        const waLink = document.getElementById('td_cust_wa_link');
        const waNum  = c.whatsapp_number || c.whatsapp || c.phone || '';
        waLink.textContent = waNum || '—';
        waLink.href = waNum ? 'https://wa.me/' + waNum.replace(/\D/g,'').replace(/^0/,'62') : '#';
        document.getElementById('td_cust_email').textContent = c.email || '—';
        document.getElementById('td_cust_addr').textContent  = c.address || '—';
        document.getElementById('td_cust_pkg').textContent   = c.package ? c.package.name : '—';
        document.getElementById('td_cust_zone').textContent  = c.zone ? c.zone.name : '—';
        const stCust = document.getElementById('td_cust_status');
        const stClsMap = { active:'text-green-600', suspended:'text-red-600', pending:'text-yellow-600', inactive:'text-gray-500' };
        stCust.textContent  = c.status || '—';
        stCust.className    = 'font-semibold mt-0.5 ' + (stClsMap[c.status] || 'text-gray-700');
        document.getElementById('td_cust_join').textContent  = c.join_date ? new Date(c.join_date).toLocaleDateString('id-ID',{day:'2-digit',month:'long',year:'numeric'}) : '—';
        custWrap.classList.remove('hidden');
    } else { custWrap.classList.add('hidden'); }

    // Data Teknis
    const techWrap = document.getElementById('td_tech_wrap');
    if (t.customer) {
        const c = t.customer;
        const isStatic = c.connection_type === 'static' || (!c.pppoe_username && !!c.ip_address);
        const isPppoe  = !isStatic && (c.connection_type === 'pppoe' || !!c.pppoe_username);

        // Badge jenis koneksi
        const badge = document.getElementById('td_conn_badge');
        if (isStatic) {
            badge.innerHTML = '<i class="fas fa-fingerprint text-[9px]"></i> Static IP';
            badge.className = 'inline-flex items-center gap-1 px-2 py-0.5 text-[10px] font-medium rounded-full bg-purple-100 text-purple-700';
            badge.classList.remove('hidden');
        } else if (isPppoe) {
            badge.innerHTML = '<i class="fas fa-key text-[9px]"></i> PPPoE';
            badge.className = 'inline-flex items-center gap-1 px-2 py-0.5 text-[10px] font-medium rounded-full bg-blue-100 text-blue-700';
            badge.classList.remove('hidden');
        } else {
            badge.classList.add('hidden');
        }

        // PPPoE Username (sembunyikan untuk static)
        const pppoeWrap = document.getElementById('td_pppoe_wrap');
        if (isPppoe && c.pppoe_username) {
            document.getElementById('td_pppoe').textContent = c.pppoe_username;
            pppoeWrap.classList.remove('hidden');
        } else {
            pppoeWrap.classList.add('hidden');
        }

        document.getElementById('td_ip').textContent  = c.ip_address || '—';
        document.getElementById('td_mac').textContent = c.mac_address || '—';
        document.getElementById('td_mikrotik').textContent = c.mikrotik_device ? c.mikrotik_device.name : '—';
        document.getElementById('td_modem_sn').textContent = c.modem_sn || '—';

        // Static-only fields
        const setField = (wrapId, valueId, val) => {
            if (isStatic && val) {
                document.getElementById(valueId).textContent = val;
                document.getElementById(wrapId).classList.remove('hidden');
            } else {
                document.getElementById(wrapId).classList.add('hidden');
            }
        };
        setField('td_netmask_wrap', 'td_netmask', c.netmask);
        setField('td_gateway_wrap', 'td_gateway', c.gateway);
        setField('td_dns_wrap',     'td_dns',     c.dns);

        techWrap.classList.remove('hidden');
    } else { techWrap.classList.add('hidden'); }

    // Data Lapangan
    const fieldWrap = document.getElementById('td_field_wrap');
    if (t.customer) {
        const c = t.customer;
        document.getElementById('td_olt').textContent      = c.olt_device ? c.olt_device.name : '—';
        document.getElementById('td_olt_port').textContent = c.olt_port || '—';
        document.getElementById('td_olt_sn').textContent   = c.olt_sn || '—';
        document.getElementById('td_odp').textContent      = c.odp ? c.odp.name : '—';
        const coordsWrap = document.getElementById('td_coords_wrap');
        const mapsWrap   = document.getElementById('td_maps_wrap');
        if (c.latitude && c.longitude) {
            document.getElementById('td_coords').textContent   = c.latitude + ', ' + c.longitude;
            document.getElementById('td_maps_link').href       = 'https://maps.google.com/?q=' + c.latitude + ',' + c.longitude;
            coordsWrap.classList.remove('hidden');
            mapsWrap.classList.remove('hidden');
        } else {
            coordsWrap.classList.add('hidden');
            mapsWrap.classList.add('hidden');
        }
        fieldWrap.classList.remove('hidden');
    } else { fieldWrap.classList.add('hidden'); }

    // Foto — tampilkan sebagai tombol, bukan preview
    const photos = TICKET_PHOTOS[id] || {};
    const photoLabels = {
        ktp:      { label: 'Foto KTP',       icon: 'fa-id-card' },
        house:    { label: 'Foto Rumah',     icon: 'fa-house' },
        modem:    { label: 'Foto Modem',     icon: 'fa-wifi' },
        odp:      { label: 'Foto ODP',       icon: 'fa-code-branch' },
        fo_power: { label: 'Foto Power FO',  icon: 'fa-bolt' },
        speedtest:{ label: 'Foto Speedtest', icon: 'fa-gauge-high' },
    };
    const grid = document.getElementById('td_photos_grid');
    grid.innerHTML = '';
    let hasPhoto = false;
    Object.entries(photoLabels).forEach(([key, meta]) => {
        const url = photos[key] || '';
        if (!url) return;
        hasPhoto = true;
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'inline-flex items-center gap-1.5 px-3 py-2 bg-gray-100 hover:bg-blue-50 hover:text-blue-700 text-gray-700 text-xs font-medium rounded-xl border border-gray-200 hover:border-blue-300 transition-colors';
        btn.innerHTML = `<i class="fas ${meta.icon}"></i>${meta.label}`;
        btn.onclick = () => openLightbox(url);
        grid.appendChild(btn);
    });
    document.getElementById('td_photos_wrap').classList.toggle('hidden', !hasPhoto);

    // Update form
    document.getElementById('td_update_form').action   = TICKET_UPDATE_ROUTES_DETAIL[id] || '#';
    document.getElementById('td_update_status').value  = t.status;
    document.getElementById('td_update_notes').value   = t.technician_notes || '';

    // Progress form
    document.getElementById('td_progress_form').action = TICKET_PROGRESS_ROUTES[id] || '#';
    document.getElementById('td_progress_msg').value   = '';

    // Render progresses
    const progContainer = document.getElementById('td_progresses');
    const progEmpty     = document.getElementById('td_progress_empty');
    const progresses    = t.progresses || [];
    if (progresses.length === 0) {
        progContainer.innerHTML = '<p class="text-xs text-gray-400 text-center py-4" id="td_progress_empty">Belum ada progress.</p>';
    } else {
        const actorColors = { admin: 'bg-blue-100 text-blue-700', technician: 'bg-orange-100 text-orange-700', customer: 'bg-green-100 text-green-700' };
        const actorIcons  = { admin: 'fa-user-shield', technician: 'fa-tools', customer: 'fa-user' };
        const actorLabels = { admin: 'Admin', technician: 'Teknisi', customer: 'Pelanggan' };
        progContainer.innerHTML = progresses.map(p => {
            const color = actorColors[p.actor_type] || 'bg-gray-100 text-gray-600';
            const icon  = actorIcons[p.actor_type]  || 'fa-comment';
            const label = actorLabels[p.actor_type] || p.actor_type;
            const date  = new Date(p.created_at).toLocaleString('id-ID', {day:'2-digit',month:'short',year:'numeric',hour:'2-digit',minute:'2-digit'});
            return `<div class="bg-gray-50 rounded-xl p-3 border border-gray-100">
                <div class="flex items-center gap-2 mb-1.5 flex-wrap">
                    <i class="fas ${icon} text-xs text-gray-500"></i>
                    <span class="text-xs font-semibold text-gray-700">${p.actor_name}</span>
                    <span class="text-xs px-1.5 py-0.5 rounded-full font-medium ${color}">${label}</span>
                    <span class="text-xs text-gray-400 ml-auto">${date}</span>
                </div>
                <p class="text-sm text-gray-700 whitespace-pre-wrap">${p.message}</p>
            </div>`;
        }).join('');
    }

    document.getElementById('modal-ticket-detail').classList.remove('hidden');
}

function closeTicketDetail() {
    const m = document.getElementById('modal-ticket-detail');
    if (m) m.classList.add('hidden');
}

function openLightbox(url) {
    document.getElementById('lightbox-img').src = url;
    document.getElementById('lightbox').classList.remove('hidden');
}

// ── Bulk select (tiket gangguan) ───────────────────────────────────────────
(function() {
    const checkAll  = document.getElementById('check-all-tickets');
    const bulkBar   = document.getElementById('bulk-bar-tickets');
    const bulkCount = document.getElementById('bulk-count-tickets');
    const bulkForm  = document.getElementById('bulk-form-tickets');
    if (!checkAll) return;

    const getChecked = () => document.querySelectorAll('.row-check-tickets:checked');
    const getAll     = () => document.querySelectorAll('.row-check-tickets');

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
        if (e.target.classList.contains('row-check-tickets')) updateBar();
    });

    document.getElementById('bulk-delete-btn-tickets').addEventListener('click', function() {
        confirmDialog('Hapus ' + getChecked().length + ' tiket yang dipilih? Tindakan ini tidak dapat dibatalkan.', () => {
            const hiddenIds = document.getElementById('bulk-hidden-ids');
            hiddenIds.innerHTML = '';
            getChecked().forEach(cb => {
                const inp = document.createElement('input');
                inp.type = 'hidden'; inp.name = 'ids[]'; inp.value = cb.value;
                hiddenIds.appendChild(inp);
            });
            bulkForm.submit();
        }, 'Ya, Hapus');
    });

    document.getElementById('bulk-cancel-tickets').addEventListener('click', function() {
        getAll().forEach(c => c.checked = false);
        checkAll.checked = false;
        checkAll.indeterminate = false;
        updateBar();
    });
})();
</script>
@endpush
@endsection
