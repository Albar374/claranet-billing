@extends('layouts.app')
@section('title', 'Laporan Pemasangan')
@section('breadcrumb')
<a href="{{ route('reports.index') }}" class="text-gray-400 hover:text-gray-600">Laporan</a>
<span class="mx-2 text-gray-300">/</span>
<span class="text-gray-600">Laporan Pemasangan</span>
@endsection

@section('content')
<div class="space-y-4">

    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-xl font-bold text-gray-800">Laporan Tiket Pemasangan Selesai</h1>
            <p class="text-sm text-gray-500 mt-0.5">Total {{ $tickets->total() }} tiket pemasangan telah ditutup</p>
        </div>
        <a href="{{ route('installation-tickets.index') }}" class="inline-flex items-center gap-2 px-4 py-2 bg-white border border-gray-200 text-gray-700 text-sm font-medium rounded-xl hover:bg-gray-50 transition-colors">
            <i class="fas fa-screwdriver-wrench"></i> Tiket Aktif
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
            <form method="GET" action="{{ route('reports.installation') }}" id="filter-form" class="flex flex-wrap items-center gap-2">
                {{-- Search --}}
                <div class="relative flex-1 min-w-[180px] max-w-xs">
                    <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-xs"></i>
                    <input type="text" name="search" value="{{ request('search') }}"
                           placeholder="Cari nama / nomor tiket..."
                           class="w-full pl-8 pr-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                {{-- Teknisi --}}
                <select name="technician_id" onchange="this.form.submit()"
                        class="border border-gray-200 rounded-lg text-sm px-3 py-2 focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                    <option value="">Semua Teknisi</option>
                    @foreach($technicians as $tech)
                    <option value="{{ $tech->id }}" {{ request('technician_id') == $tech->id ? 'selected' : '' }}>{{ $tech->name }}</option>
                    @endforeach
                </select>
                {{-- Zona --}}
                <select name="zone_id" onchange="this.form.submit()"
                        class="border border-gray-200 rounded-lg text-sm px-3 py-2 focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                    <option value="">Semua Zona</option>
                    @foreach($zones as $zone)
                    <option value="{{ $zone->id }}" {{ request('zone_id') == $zone->id ? 'selected' : '' }}>{{ $zone->name }}</option>
                    @endforeach
                </select>
                {{-- Tanggal --}}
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
                @if(request('search') || request('date_from') || request('date_to') || request('technician_id') || request('zone_id'))
                <a href="{{ route('reports.installation') }}" class="text-xs text-gray-500 hover:text-red-600 flex items-center gap-1">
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
                        <th class="px-4 py-3 text-left">Alamat</th>
                        <th class="px-4 py-3 text-left">Paket</th>
                        <th class="px-4 py-3 text-left">Zona</th>
                        <th x-show="$store.display.appMode === 'technical'" x-cloak class="px-4 py-3 text-left">PPPoE</th>
                        <th x-show="$store.display.appMode === 'technical'" x-cloak class="px-4 py-3 text-left">Redaman</th>
                        <th class="px-4 py-3 text-left">Teknisi</th>
                        <th class="px-4 py-3 text-left">Dibuat</th>
                        <th class="px-4 py-3 text-left">Ditutup</th>
                        <th class="px-4 py-3 text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($tickets as $ticket)
                    @php $p = $ticket->prospect; @endphp
                    <tr class="border-t border-gray-100 hover:bg-gray-50 transition-colors row-item">
                        <td class="px-4 py-3">
                            <input type="checkbox" name="ids[]" value="{{ $ticket->id }}"
                                   onchange="updateSelection()"
                                   class="row-check w-4 h-4 rounded border-gray-300 text-blue-600 cursor-pointer">
                        </td>
                        <td class="px-4 py-3">
                            <a href="{{ route('reports.installation.show', $ticket) }}" class="font-mono text-xs font-semibold text-blue-600 hover:underline">{{ $ticket->ticket_number }}</a>
                        </td>
                        <td class="px-4 py-3">
                            @if($p)
                            <div class="font-medium text-gray-800">{{ $p->name }}</div>
                            @if($p->whatsapp)
                            <div class="text-xs text-gray-400"><i class="fab fa-whatsapp text-green-500 mr-1"></i>{{ $p->whatsapp }}</div>
                            @endif
                            @else
                            <span class="text-gray-400 text-xs">—</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-xs text-gray-500 max-w-[150px] truncate">{{ $p ? Str::limit($p->address, 40) : '—' }}</td>
                        <td class="px-4 py-3">
                            @if($p?->package)
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-blue-50 text-blue-700">{{ $p->package->name }}</span>
                            @else
                            <span class="text-gray-400 text-xs">—</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-xs text-gray-600">{{ $p?->zone->name ?? '—' }}</td>
                        {{-- Mode "Technical": PPPoE + redaman ONU dari database (lihat TicketController::ticketTechInfo()) --}}
                        @include('tickets.partials.tech-cells', ['techData' => $techInfo[$ticket->id] ?? null, 'ticketRx' => $ticket->technician_rx, 'pad' => 'px-4 py-3'])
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
                        <td class="px-4 py-3 text-center">
                            <div class="relative inline-block" x-data="{ open: false, top: 0, right: 0 }">
                                <button type="button" title="Aksi"
                                        @click.stop="const r=$el.getBoundingClientRect();top=r.bottom+4;right=window.innerWidth-r.right;open=!open"
                                        class="p-1.5 rounded-lg text-gray-400 hover:text-gray-700 hover:bg-gray-100 transition-colors">
                                    <i class="fas fa-ellipsis-v"></i>
                                </button>
                                <div x-show="open" @click.outside="open=false" x-transition
                                     :style="`position:fixed;top:${top}px;right:${right}px;z-index:9999;width:200px`"
                                     class="bg-white border border-gray-200 rounded-xl shadow-lg overflow-hidden text-left">
                                    <a href="{{ route('reports.installation.show', $ticket) }}"
                                       class="w-full flex items-center gap-2.5 px-4 py-2.5 text-sm text-gray-700 hover:bg-blue-50">
                                        <i class="fas fa-eye w-4 text-blue-500"></i> Detail
                                    </a>
                                    <div class="border-t border-gray-100"></div>
                                    <button type="button"
                                            @click="open=false; reopenInstallReport({{ $ticket->id }}, '{{ addslashes($ticket->ticket_number) }}')"
                                            class="w-full flex items-center gap-2.5 px-4 py-2.5 text-sm text-gray-700 hover:bg-amber-50">
                                        <i class="fas fa-rotate-left w-4 text-amber-500"></i> Buka Tiket Kembali
                                    </button>
                                    <div class="border-t border-gray-100"></div>
                                    <button type="button"
                                            @click="open=false; deleteInstallReport({{ $ticket->id }}, '{{ addslashes($ticket->ticket_number) }}')"
                                            class="w-full flex items-center gap-2.5 px-4 py-2.5 text-sm hover:bg-red-50" style="color:#dc2626">
                                        <i class="fas fa-trash w-4"></i> Hapus
                                    </button>
                                </div>
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="12" class="px-4 py-12 text-center text-gray-400">
                            <i class="fas fa-clipboard-check text-4xl mb-3 block text-gray-300"></i>
                            {{ request()->hasAny(['search','date_from','date_to','technician_id','zone_id']) ? 'Tidak ada hasil yang cocok.' : 'Belum ada laporan pemasangan.' }}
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
<form id="bulk-form" method="POST" action="{{ route('installation-tickets.bulk-delete') }}" class="hidden">
    @csrf
    <div id="bulk-inputs"></div>
</form>

@push('scripts')
<script>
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
    // app.blade.php override window.confirm → pakai confirmDialog(msg, cb) async.
    confirmDialog(`Hapus ${selectedIds.size} tiket pemasangan yang dipilih? Tindakan ini tidak dapat dibatalkan.`, () => {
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

// Buka kembali (batalkan penyelesaian) 1 tiket pemasangan → kembali ke daftar tiket pemasangan aktif.
function reopenInstallReport(id, label) {
    confirmDialog('Buka kembali tiket ' + label + '? Tiket akan kembali ke daftar tiket pemasangan dengan status Selesai.', () => {
        const f = document.createElement('form');
        f.method = 'POST';
        f.action = '{{ url('installation-tickets') }}/' + id + '/reopen';
        f.style.display = 'none';
        f.innerHTML = '<input type="hidden" name="_token" value="{{ csrf_token() }}">';
        document.body.appendChild(f);
        f.submit();
    }, 'Ya, Buka Kembali');
}

// Hapus 1 tiket pemasangan dari laporan (bangun form DELETE dinamis + konfirmasi).
function deleteInstallReport(id, label) {
    confirmDialog('Hapus tiket ' + label + ' dari laporan? Tindakan ini tidak dapat dibatalkan.', () => {
        const f = document.createElement('form');
        f.method = 'POST';
        f.action = '{{ url('installation-tickets') }}/' + id;
        f.style.display = 'none';
        f.innerHTML = '<input type="hidden" name="_token" value="{{ csrf_token() }}">'
                    + '<input type="hidden" name="_method" value="DELETE">';
        document.body.appendChild(f);
        f.submit();
    }, 'Ya, Hapus');
}
</script>
@endpush
@endsection
