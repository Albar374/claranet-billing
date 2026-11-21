@extends('layouts.app')
@section('title', 'Laporan Gangguan')
@section('breadcrumb')
<a href="{{ route('reports.index') }}" class="text-gray-400 hover:text-gray-600">Laporan</a>
<span class="mx-2 text-gray-300">/</span>
<span class="text-gray-600">Laporan Gangguan</span>
@endsection

@section('content')
<div class="space-y-4">

    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-xl font-bold text-gray-800">Laporan Tiket Gangguan Selesai</h1>
            <p class="text-sm text-gray-500 mt-0.5">Total {{ $tickets->total() }} tiket gangguan telah ditutup</p>
        </div>
        <a href="{{ route('tickets.index') }}" class="inline-flex items-center gap-2 px-4 py-2 bg-white border border-gray-200 text-gray-700 text-sm font-medium rounded-xl hover:bg-gray-50 transition-colors">
            <i class="fas fa-ticket"></i> Tiket Aktif
        </a>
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

    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">

        {{-- Filter Toolbar --}}
        <div class="px-4 py-3 border-b border-gray-100 bg-gray-50/50">
            <form method="GET" action="{{ route('reports.trouble') }}" id="filter-form" class="flex flex-wrap items-center gap-2">
                {{-- Search --}}
                <div class="relative flex-1 min-w-[180px] max-w-xs">
                    <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-xs"></i>
                    <input type="text" name="search" value="{{ request('search') }}"
                           placeholder="Cari nama / nomor tiket..."
                           class="w-full pl-8 pr-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                {{-- Jenis Gangguan --}}
                <select name="complaint_type_id" onchange="this.form.submit()"
                        class="border border-gray-200 rounded-lg text-sm px-3 py-2 focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                    <option value="">Semua Jenis</option>
                    @foreach($complaintTypes as $ct)
                    <option value="{{ $ct->id }}" {{ request('complaint_type_id') == $ct->id ? 'selected' : '' }}>{{ $ct->name }}</option>
                    @endforeach
                </select>
                {{-- Teknisi --}}
                <select name="technician_id" onchange="this.form.submit()"
                        class="border border-gray-200 rounded-lg text-sm px-3 py-2 focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                    <option value="">Semua Teknisi</option>
                    @foreach($technicians as $tech)
                    <option value="{{ $tech->id }}" {{ request('technician_id') == $tech->id ? 'selected' : '' }}>{{ $tech->name }}</option>
                    @endforeach
                </select>
                {{-- Prioritas --}}
                <select name="priority" onchange="this.form.submit()"
                        class="border border-gray-200 rounded-lg text-sm px-3 py-2 focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                    <option value="">Semua Prioritas</option>
                    <option value="low"      {{ request('priority')=='low'      ? 'selected':'' }}>Rendah</option>
                    <option value="medium"   {{ request('priority')=='medium'   ? 'selected':'' }}>Normal</option>
                    <option value="high"     {{ request('priority')=='high'     ? 'selected':'' }}>Tinggi</option>
                    <option value="critical" {{ request('priority')=='critical' ? 'selected':'' }}>Kritis</option>
                </select>
                {{-- Tanggal (closed_at) --}}
                <input type="date" name="date_from" value="{{ request('date_from') }}"
                       class="border border-gray-200 rounded-lg text-sm px-3 py-2 focus:outline-none focus:ring-2 focus:ring-blue-500">
                <span class="text-gray-400 text-sm">s/d</span>
                <input type="date" name="date_to" value="{{ request('date_to') }}"
                       class="border border-gray-200 rounded-lg text-sm px-3 py-2 focus:outline-none focus:ring-2 focus:ring-blue-500">
                {{-- Per page --}}
                <select name="per_page" onchange="this.form.submit()"
                        class="border border-gray-200 rounded-lg text-sm px-2 py-2 focus:outline-none focus:ring-2 focus:ring-blue-500">
                    @foreach([10,25,50,100] as $n)
                    <option value="{{ $n }}" {{ request('per_page',15)==$n ? 'selected':'' }}>{{ $n }}/hal</option>
                    @endforeach
                </select>
                <button type="submit" class="px-4 py-2 bg-blue-600 text-white text-sm rounded-lg hover:bg-blue-700 transition-colors">
                    <i class="fas fa-filter mr-1"></i>Filter
                </button>
                @if(request('search') || request('date_from') || request('date_to') || request('complaint_type_id') || request('technician_id') || request('priority'))
                <a href="{{ route('reports.trouble') }}" class="text-xs text-gray-500 hover:text-red-600 flex items-center gap-1">
                    <i class="fas fa-times"></i> Reset
                </a>
                @endif
            </form>
        </div>

        {{-- Bulk Action Bar --}}
        <div id="bulk-bar" style="display:none" class="px-4 py-2.5 bg-blue-50 border-b border-blue-100 flex items-center gap-3">
            <span class="text-sm font-semibold text-blue-700"><span id="selected-count">0</span> tiket dipilih</span>
            <button type="button" onclick="bulkDelete()"
                    class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-red-600 text-white text-xs font-semibold rounded-lg hover:bg-red-700 transition-colors">
                <i class="fas fa-trash"></i> Hapus Terpilih
            </button>
            <button type="button" onclick="clearSelection()" class="text-xs text-blue-600 hover:underline">Batal pilih</button>
        </div>

        {{-- Table --}}
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-gray-500 text-xs uppercase tracking-wide">
                    <tr>
                        <th class="px-4 py-3 w-9">
                            <input type="checkbox" id="check-all" onchange="toggleAll(this)"
                                   class="w-4 h-4 rounded border-gray-300 text-blue-600 cursor-pointer">
                        </th>
                        <th class="px-4 py-3 text-left">No. Tiket</th>
                        <th class="px-4 py-3 text-left">Pelanggan</th>
                        <th class="px-4 py-3 text-left">Judul</th>
                        <th class="px-4 py-3 text-left">Jenis</th>
                        <th class="px-4 py-3 text-left">Prioritas</th>
                        <th class="px-4 py-3 text-left">Teknisi</th>
                        <th class="px-4 py-3 text-left">Dibuat</th>
                        <th class="px-4 py-3 text-left">Ditutup</th>
                        <th class="px-4 py-3 text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($tickets as $ticket)
                    <tr class="border-t border-gray-100 hover:bg-gray-50 transition-colors row-item">
                        <td class="px-4 py-3">
                            <input type="checkbox" name="ids[]" value="{{ $ticket->id }}"
                                   onchange="updateSelection()"
                                   class="row-check w-4 h-4 rounded border-gray-300 text-blue-600 cursor-pointer">
                        </td>
                        <td class="px-4 py-3">
                            <span class="font-mono text-xs font-semibold text-gray-700">{{ $ticket->ticket_number }}</span>
                        </td>
                        <td class="px-4 py-3">
                            @if($ticket->customer)
                            <div class="font-medium text-gray-800">{{ $ticket->customer->name }}</div>
                            <div class="text-xs text-gray-400 font-mono">{{ $ticket->customer->customer_id }}</div>
                            @else
                            <span class="text-gray-400 text-xs">—</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-gray-700 max-w-[180px]">
                            <div class="truncate text-xs" title="{{ $ticket->title }}">{{ $ticket->title }}</div>
                        </td>
                        <td class="px-4 py-3">
                            @if($ticket->complaintType)
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium"
                                  style="background:{{ $ticket->complaintType->color }}20;color:{{ $ticket->complaintType->color }}">
                                {{ $ticket->complaintType->name }}
                            </span>
                            @else
                            <span class="text-gray-400 text-xs">—</span>
                            @endif
                        </td>
                        <td class="px-4 py-3">
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium {{ $ticket->priority_color }}">
                                {{ ucfirst($ticket->priority) }}
                            </span>
                        </td>
                        <td class="px-4 py-3">
                            <div class="flex flex-wrap gap-1">
                                @forelse($ticket->technicians as $tech)
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-purple-50 text-purple-700">{{ $tech->name }}</span>
                                @empty
                                <span class="text-gray-400 text-xs">—</span>
                                @endforelse
                            </div>
                        </td>
                        <td class="px-4 py-3 text-xs text-gray-400 whitespace-nowrap">{{ $ticket->created_at->format('d M Y') }}</td>
                        <td class="px-4 py-3 text-xs text-green-600 font-medium whitespace-nowrap">
                            <i class="fas fa-flag-checkered mr-1"></i>{{ $ticket->closed_at->format('d M Y') }}
                        </td>
                        <td class="px-4 py-3 text-center whitespace-nowrap">
                            {{-- Semua aksi di dalam menu titik-3 (fixed + drop-up bila mepet bawah). --}}
                            <div class="relative inline-block" x-data="{ open:false, top:0, right:0, bottom:0, dropUp:false }">
                                <button @click.stop="
                                            const r = $el.getBoundingClientRect();
                                            right = window.innerWidth - r.right;
                                            const estH = 160;
                                            dropUp = (window.innerHeight - r.bottom) < estH && r.top > (window.innerHeight - r.bottom);
                                            if (dropUp) { bottom = window.innerHeight - r.top + 4; top = 0; } else { top = r.bottom + 4; bottom = 0; }
                                            open = !open"
                                        class="p-1.5 rounded-lg text-gray-400 hover:text-gray-700 hover:bg-gray-100">
                                    <i class="fas fa-ellipsis-v"></i>
                                </button>
                                <div x-show="open" @click.outside="open=false" x-transition x-cloak
                                     :style="`position:fixed;${dropUp ? 'bottom:'+bottom+'px' : 'top:'+top+'px'};right:${right}px;z-index:9999;width:170px`"
                                     class="bg-white border border-gray-200 rounded-xl shadow-lg overflow-hidden text-left">
                                    <a href="{{ route('tickets.detail', $ticket) }}"
                                       class="flex items-center gap-2.5 px-4 py-2.5 text-sm text-gray-700 hover:bg-gray-50"><i class="fas fa-eye w-4 text-blue-500"></i> Detail</a>
                                    <a href="{{ route('tickets.detail', $ticket) }}"
                                       class="flex items-center gap-2.5 px-4 py-2.5 text-sm text-gray-700 hover:bg-gray-50"><i class="fas fa-pen w-4 text-amber-500"></i> Edit</a>
                                    <button type="button" @click="open=false; reopenTrouble({{ $ticket->id }}, '{{ $ticket->ticket_number }}')"
                                            class="w-full flex items-center gap-2.5 px-4 py-2.5 text-sm text-amber-600 hover:bg-amber-50"><i class="fas fa-rotate-left w-4"></i> Buka Kembali</button>
                                    <div class="border-t border-gray-100"></div>
                                    <button type="button" @click="open=false; deleteTicket({{ $ticket->id }}, '{{ $ticket->ticket_number }}')"
                                            class="w-full flex items-center gap-2.5 px-4 py-2.5 text-sm text-red-600 hover:bg-red-50"><i class="fas fa-trash w-4"></i> Hapus</button>
                                </div>
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="10" class="px-4 py-12 text-center text-gray-400">
                            <i class="fas fa-ticket text-4xl mb-3 block text-gray-300"></i>
                            {{ request()->hasAny(['search','date_from','date_to','complaint_type_id','technician_id','priority']) ? 'Tidak ada hasil yang cocok.' : 'Belum ada riwayat tiket gangguan.' }}
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{-- Pagination + count --}}
        @if($tickets->hasPages() || $tickets->total() > 0)
        <div class="px-4 py-3 border-t border-gray-100 flex items-center justify-between flex-wrap gap-2">
            <p class="text-xs text-gray-500">
                Menampilkan {{ $tickets->firstItem() }}–{{ $tickets->lastItem() }} dari {{ $tickets->total() }} tiket
            </p>
            {{ $tickets->links() }}
        </div>
        @endif
    </div>
</div>

{{-- Hidden bulk-delete form --}}
<form id="bulk-form" method="POST" action="{{ route('tickets.bulk-delete') }}" class="hidden">
    @csrf
    <div id="bulk-inputs"></div>
</form>
{{-- Hidden single-delete form --}}
<form id="single-delete-form" method="POST" class="hidden">
    @csrf @method('DELETE')
</form>
<script>
function deleteTicket(id, number) {
    // app.blade.php override window.confirm → pakai confirmDialog(msg, cb) async.
    confirmDialog(`Hapus tiket ${number}? Tindakan ini tidak dapat dibatalkan.`, () => {
        const f = document.getElementById('single-delete-form');
        f.action = '{{ url('tickets') }}/' + id;
        f.submit();
    }, 'Ya, Hapus');
}

// Buka kembali (batalkan penyelesaian) tiket gangguan → kembali ke daftar tiket gangguan aktif (status Selesai).
function reopenTrouble(id, number) {
    confirmDialog(`Buka kembali tiket ${number}? Tiket akan kembali ke daftar tiket gangguan dengan status Selesai.`, () => {
        const f = document.createElement('form');
        f.method = 'POST';
        f.action = '{{ url('tickets') }}/' + id + '/reopen';
        f.style.display = 'none';
        f.innerHTML = '<input type="hidden" name="_token" value="{{ csrf_token() }}">';
        document.body.appendChild(f);
        f.submit();
    }, 'Ya, Buka Kembali');
}
</script>

{{-- ═══ MODAL DETAIL TIKET ═══ --}}
<div id="modal-detail" class="hidden fixed inset-0 flex items-center justify-center p-3 sm:p-5" style="z-index:9999;background:rgba(0,0,0,0.55)">
    <div class="bg-white rounded-2xl shadow-2xl w-full flex flex-col" style="max-width:620px;max-height:90vh">
        <div class="flex items-start justify-between px-5 py-4 border-b border-gray-100 flex-shrink-0">
            <div>
                <div class="flex items-center gap-2 flex-wrap">
                    <i class="fas fa-ticket text-red-500"></i>
                    <span id="d_number" class="font-mono text-sm text-gray-500 font-semibold"></span>
                    <span id="d_status" class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-semibold"></span>
                    <span id="d_priority" class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-semibold"></span>
                </div>
                <p id="d_title" class="font-bold text-gray-800 mt-1 text-base"></p>
            </div>
            <button onclick="closeDetail()" class="text-gray-400 hover:text-gray-600 text-xl leading-none ml-3 mt-0.5">&times;</button>
        </div>
        <div class="overflow-y-auto flex-1 p-5 space-y-4">

            {{-- Info Gangguan --}}
            <div class="bg-red-50 border border-red-100 rounded-xl p-4">
                <p class="text-xs font-bold text-red-700 uppercase tracking-wider mb-3"><i class="fas fa-exclamation-triangle mr-1"></i>Detail Gangguan</p>
                <div class="grid grid-cols-2 gap-3 text-sm mb-3">
                    <div>
                        <span class="text-xs text-gray-400 block">Jenis Gangguan</span>
                        <p id="d_type" class="text-gray-700 font-medium mt-0.5"></p>
                    </div>
                    <div>
                        <span class="text-xs text-gray-400 block">Prioritas</span>
                        <p id="d_priority_text" class="text-gray-700 font-medium mt-0.5"></p>
                    </div>
                    <div>
                        <span class="text-xs text-gray-400 block">Dibuat</span>
                        <p id="d_created_at" class="text-gray-700 mt-0.5"></p>
                    </div>
                    <div>
                        <span class="text-xs text-gray-400 block">Ditutup</span>
                        <p id="d_closed_at" class="text-gray-700 mt-0.5 text-green-600 font-medium"></p>
                    </div>
                </div>
                <div>
                    <span class="text-xs text-gray-400 block mb-1">Deskripsi</span>
                    <p id="d_desc" class="text-sm text-gray-700 leading-relaxed"></p>
                </div>
            </div>

            {{-- Pelanggan --}}
            <div id="d_customer_wrap" class="bg-gray-50 border border-gray-100 rounded-xl p-4">
                <p class="text-xs font-bold text-gray-500 uppercase tracking-wider mb-2"><i class="fas fa-user mr-1"></i>Pelanggan</p>
                <div class="grid grid-cols-2 gap-2 text-sm">
                    <div><span class="text-xs text-gray-400 block">Nama</span><p id="d_cust_name" class="font-medium text-gray-800"></p></div>
                    <div><span class="text-xs text-gray-400 block">ID Pelanggan</span><p id="d_cust_id" class="font-mono text-gray-700"></p></div>
                </div>
            </div>

            {{-- Teknisi + Catatan --}}
            <div class="bg-blue-50 border border-blue-100 rounded-xl p-4">
                <p class="text-xs font-bold text-blue-700 uppercase tracking-wider mb-2"><i class="fas fa-hard-hat mr-1"></i>Teknisi</p>
                <div id="d_techs" class="flex flex-wrap gap-1.5 mb-2"></div>
                <div id="d_notes_wrap" class="hidden pt-2 border-t border-blue-200">
                    <span class="text-xs text-gray-400 block mb-1">Catatan Teknisi</span>
                    <p id="d_notes" class="text-sm text-gray-700"></p>
                </div>
            </div>

            {{-- Foto Data Lapangan --}}
            <div id="d_photos_wrap" class="hidden">
                <button type="button" id="d_show_photos_btn" onclick="toggleFieldPhotos()"
                        class="inline-flex items-center gap-2 px-3 py-2 bg-blue-50 text-blue-700 text-xs font-medium rounded-lg border border-blue-200 hover:bg-blue-100">
                    <i class="fas fa-images"></i> <span id="d_show_photos_label">Show Foto Data Lapangan</span>
                    <span id="d_photos_count" class="inline-flex items-center justify-center px-1.5 min-w-[18px] h-[18px] rounded-full bg-blue-600 text-white text-[10px]"></span>
                </button>
                <div id="d_photos_grid" class="hidden grid grid-cols-2 sm:grid-cols-3 gap-2 mt-3"></div>
            </div>
        </div>
    </div>
</div>

{{-- Lightbox --}}
<div id="lightbox" class="hidden fixed inset-0 flex items-center justify-center" style="z-index:10100;background:rgba(0,0,0,0.9)"
     onclick="document.getElementById('lightbox').classList.add('hidden')">
    <img id="lightbox-img" src="" alt="" class="rounded-xl shadow-2xl object-contain" style="max-height:90vh;max-width:90vw">
    <button class="absolute top-4 right-4 text-white text-2xl leading-none hover:text-gray-300"
            onclick="event.stopPropagation();document.getElementById('lightbox').classList.add('hidden')">&times;</button>
</div>

@push('scripts')
<script>
// ── Bulk Selection ──────────────────────────────────────────────────────────
let selectedIds = new Set();

function toggleAll(master) {
    document.querySelectorAll('.row-check').forEach(cb => {
        cb.checked = master.checked;
        master.checked ? selectedIds.add(cb.value) : selectedIds.delete(cb.value);
    });
    updateBar();
}

function updateSelection() {
    selectedIds.clear();
    document.querySelectorAll('.row-check:checked').forEach(cb => selectedIds.add(cb.value));
    const all = document.querySelectorAll('.row-check');
    document.getElementById('check-all').checked = all.length > 0 && selectedIds.size === all.length;
    document.getElementById('check-all').indeterminate = selectedIds.size > 0 && selectedIds.size < all.length;
    updateBar();
}

function updateBar() {
    const bar = document.getElementById('bulk-bar');
    document.getElementById('selected-count').textContent = selectedIds.size;
    bar.style.display = selectedIds.size === 0 ? 'none' : 'flex';
}

function clearSelection() {
    selectedIds.clear();
    document.querySelectorAll('.row-check').forEach(cb => cb.checked = false);
    document.getElementById('check-all').checked = false;
    document.getElementById('check-all').indeterminate = false;
    updateBar();
}

function bulkDelete() {
    if (selectedIds.size === 0) return;
    confirmDialog(`Hapus ${selectedIds.size} tiket gangguan yang dipilih? Tindakan ini tidak dapat dibatalkan.`, () => {
        const container = document.getElementById('bulk-inputs');
        container.innerHTML = '';
        selectedIds.forEach(id => {
            const inp = document.createElement('input');
            inp.type = 'hidden'; inp.name = 'ids[]'; inp.value = id;
            container.appendChild(inp);
        });
        document.getElementById('bulk-form').submit();
    }, 'Ya, Hapus');
}

// ── Detail Modal ────────────────────────────────────────────────────────────
const TICKETS_DATA = {
    @foreach($tickets as $t)
    {{ $t->id }}: {
        ticket_number:    @json($t->ticket_number),
        title:            @json($t->title),
        status:           @json($t->status),
        priority:         @json($t->priority),
        description:      @json($t->description),
        technician_notes: @json($t->technician_notes),
        created_at:       @json($t->created_at->format('d M Y, H:i')),
        closed_at:        @json($t->closed_at->format('d M Y, H:i')),
        complaint_type:   @json($t->complaintType?->name),
        customer_name:    @json($t->customer?->name),
        customer_cid:     @json($t->customer?->customer_id),
        technicians:      @json($t->technicians->pluck('name')),
        photo1: '{{ $t->photo_progress_1 ? asset("storage/".$t->photo_progress_1) : "" }}',
        fieldPhotos: [
            @php $fp = [
                'Jalur FO' => $t->photo_progress_1, 'Modem/ONT' => $t->photo_modem, 'ODP' => $t->photo_odp,
                'FO/Power' => $t->photo_fo_power, 'Speedtest' => $t->photo_speedtest,
            ]; @endphp
            @foreach($fp as $lbl => $path) @if($path){ label: @json($lbl), url: '{{ asset("storage/".$path) }}' }, @endif @endforeach
        ],
    },
    @endforeach
};

const statusMap   = { open:['Open','bg-yellow-100 text-yellow-700'], in_progress:['In Progress','bg-blue-100 text-blue-700'], resolved:['Resolved','bg-green-100 text-green-700'], closed:['Closed','bg-gray-100 text-gray-500'] };
const priorityMap = { low:['Rendah','bg-gray-100 text-gray-600'], medium:['Normal','bg-blue-100 text-blue-700'], high:['Tinggi','bg-orange-100 text-orange-700'], critical:['Kritis','bg-red-100 text-red-700'] };

function openDetail(id) {
    const t = TICKETS_DATA[id];
    if (!t) return;

    document.getElementById('d_number').textContent = t.ticket_number;
    document.getElementById('d_title').textContent  = t.title;

    const [sLbl, sCls] = statusMap[t.status] || ['—','bg-gray-100 text-gray-500'];
    const sEl = document.getElementById('d_status');
    sEl.textContent = sLbl; sEl.className = 'inline-flex items-center px-2 py-0.5 rounded-full text-xs font-semibold ' + sCls;

    const [pLbl, pCls] = priorityMap[t.priority] || ['—','bg-gray-100 text-gray-500'];
    const pEl = document.getElementById('d_priority');
    pEl.textContent = pLbl; pEl.className = 'inline-flex items-center px-2 py-0.5 rounded-full text-xs font-semibold ' + pCls;

    document.getElementById('d_priority_text').textContent = pLbl;
    document.getElementById('d_type').textContent          = t.complaint_type || '—';
    document.getElementById('d_created_at').textContent    = t.created_at;
    document.getElementById('d_closed_at').textContent     = t.closed_at;
    document.getElementById('d_desc').textContent          = t.description || 'Tidak ada deskripsi.';

    const custWrap = document.getElementById('d_customer_wrap');
    if (t.customer_name) {
        document.getElementById('d_cust_name').textContent = t.customer_name;
        document.getElementById('d_cust_id').textContent   = t.customer_cid || '—';
        custWrap.classList.remove('hidden');
    } else { custWrap.classList.add('hidden'); }

    document.getElementById('d_techs').innerHTML = t.technicians.length
        ? t.technicians.map(n => `<span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-purple-50 text-purple-700">${n}</span>`).join('')
        : '<span class="text-gray-400 text-xs">Belum ada teknisi</span>';

    const notesWrap = document.getElementById('d_notes_wrap');
    if (t.technician_notes) { document.getElementById('d_notes').textContent = t.technician_notes; notesWrap.classList.remove('hidden'); }
    else notesWrap.classList.add('hidden');

    const photosWrap = document.getElementById('d_photos_wrap');
    const grid = document.getElementById('d_photos_grid');
    const photos = t.fieldPhotos || [];
    if (photos.length) {
        photosWrap.classList.remove('hidden');
        document.getElementById('d_photos_count').textContent = photos.length;
        grid.innerHTML = photos.map(p =>
            `<div class="text-center">
                <img src="${p.url}" alt="${p.label}" class="w-full h-28 object-cover rounded-lg border border-gray-200 cursor-pointer hover:opacity-90" onclick="openLightbox('${p.url}')">
                <p class="text-[11px] text-gray-500 mt-1">${p.label}</p>
             </div>`).join('');
        // reset ke keadaan tertutup tiap buka detail
        grid.classList.add('hidden');
        document.getElementById('d_show_photos_label').textContent = 'Show Foto Data Lapangan';
    } else {
        photosWrap.classList.add('hidden');
        grid.innerHTML = '';
    }

    document.getElementById('modal-detail').classList.remove('hidden');
}

function toggleFieldPhotos() {
    const grid = document.getElementById('d_photos_grid');
    const label = document.getElementById('d_show_photos_label');
    const hidden = grid.classList.toggle('hidden');
    label.textContent = hidden ? 'Show Foto Data Lapangan' : 'Sembunyikan Foto';
}

function closeDetail() { document.getElementById('modal-detail').classList.add('hidden'); }
function openLightbox(src) { document.getElementById('lightbox-img').src = src; document.getElementById('lightbox').classList.remove('hidden'); }

document.addEventListener('keydown', e => {
    if (e.key === 'Escape') { closeDetail(); document.getElementById('lightbox').classList.add('hidden'); }
});
</script>
@endpush
@endsection
