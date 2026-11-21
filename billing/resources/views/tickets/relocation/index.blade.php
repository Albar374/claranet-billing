@extends('layouts.app')
@section('title', 'Tiket Relokasi')
@section('breadcrumb')
<span class="text-gray-600">Tiket Relokasi</span>
@endsection

@section('content')
<div class="space-y-5">

    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Tiket Relokasi</h1>
            <p class="text-gray-500 text-sm mt-1">Manajemen perpindahan lokasi pelanggan</p>
        </div>
        <a href="{{ route('relocation-tickets.create') }}"
           class="inline-flex items-center gap-2 px-4 py-2.5 text-sm font-semibold rounded-xl text-white hover:opacity-90 transition-opacity"
           style="background-color:#7c3aed">
            <i class="fas fa-plus"></i> Buat Tiket Relokasi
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

    {{-- Stat cards --}}
    <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
        @foreach([['label'=>'Pending','count'=>$stats['pending'],'color'=>'yellow','icon'=>'fa-clock'],['label'=>'Dalam Proses','count'=>$stats['in_progress'],'color'=>'blue','icon'=>'fa-spinner'],['label'=>'Selesai','count'=>$stats['done'],'color'=>'green','icon'=>'fa-circle-check'],['label'=>'Dibatalkan','count'=>$stats['cancelled'],'color'=>'gray','icon'=>'fa-ban']] as $s)
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-full flex items-center justify-center bg-{{ $s['color'] }}-100">
                    <i class="fas {{ $s['icon'] }} text-{{ $s['color'] }}-500 text-sm"></i>
                </div>
                <div>
                    <p class="text-2xl font-bold text-gray-800">{{ $s['count'] }}</p>
                    <p class="text-xs text-gray-500">{{ $s['label'] }}</p>
                </div>
            </div>
        </div>
        @endforeach
    </div>

    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden" x-data="relocationTable()">

        {{-- Toolbar: filter + bulk action --}}
        <div class="px-4 py-3 border-b border-gray-100 flex flex-wrap items-center gap-3">
            <form method="GET" action="{{ route('relocation-tickets.index') }}" class="flex flex-wrap items-center gap-2 flex-1 min-w-0">
                <div class="relative flex-1 min-w-[200px] max-w-xs">
                    <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-xs"></i>
                    <input type="text" name="search" value="{{ request('search') }}"
                           placeholder="Cari no. tiket / nama pelanggan..."
                           class="w-full pl-8 pr-3 py-1.5 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-purple-500">
                </div>
                <select name="status" onchange="this.form.submit()"
                        class="border border-gray-200 rounded-lg text-sm px-3 py-1.5 focus:outline-none focus:ring-2 focus:ring-purple-500 bg-white">
                    <option value="">Semua Status</option>
                    <option value="pending"     {{ request('status')=='pending'?'selected':'' }}>Pending</option>
                    <option value="in_progress" {{ request('status')=='in_progress'?'selected':'' }}>Dalam Proses</option>
                    <option value="done"        {{ request('status')=='done'?'selected':'' }}>Selesai</option>
                    <option value="cancelled"   {{ request('status')=='cancelled'?'selected':'' }}>Dibatalkan</option>
                </select>
                <select name="per_page" onchange="this.form.submit()"
                        class="border border-gray-200 rounded-lg text-sm px-2 py-1.5 focus:outline-none focus:ring-2 focus:ring-purple-500 bg-white">
                    @foreach([10,25,50,100] as $n)
                    <option value="{{ $n }}" {{ (int) request('per_page', 20) === $n ? 'selected' : '' }}>{{ $n }} / hal</option>
                    @endforeach
                </select>
                <button type="submit" class="px-3 py-1.5 bg-gray-100 text-gray-700 text-sm rounded-lg hover:bg-gray-200">
                    <i class="fas fa-filter mr-1"></i> Filter
                </button>
                @if(request('search') || request('status'))
                <a href="{{ route('relocation-tickets.index') }}" class="text-xs text-gray-500 hover:text-gray-700 whitespace-nowrap">
                    <i class="fas fa-times mr-1"></i> Reset
                </a>
                @endif
            </form>

            {{-- Bulk action bar (tampil saat ada yang dipilih) --}}
            <div x-show="selected.length > 0" x-cloak class="flex items-center gap-2">
                <span class="text-xs text-gray-500 font-medium" x-text="selected.length + ' dipilih'"></span>
                <form method="POST" action="{{ route('relocation-tickets.bulk-delete') }}"
                      @submit.prevent="if(confirm('Hapus ' + selected.length + ' tiket relokasi yang dipilih?\n\nTiket dengan status Selesai akan dilewati.')) $el.submit()">
                    @csrf @method('DELETE')
                    <template x-for="id in selected" :key="id">
                        <input type="hidden" name="ids[]" :value="id">
                    </template>
                    <button type="submit"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-red-600 text-white text-xs font-medium rounded-lg hover:bg-red-700">
                        <i class="fas fa-trash"></i> Hapus
                    </button>
                </form>
            </div>
        </div>

        {{-- Table --}}
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 border-b border-gray-100">
                    <tr>
                        <th class="px-4 py-2 w-10">
                            <input type="checkbox" class="w-4 h-4 text-purple-600 rounded border-gray-300"
                                   @change="toggleAll($event)"
                                   :checked="selected.length === rowIds.length && rowIds.length > 0"
                                   :indeterminate="selected.length > 0 && selected.length < rowIds.length">
                        </th>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">No. Tiket</th>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Pelanggan</th>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Teknisi</th>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">OLT</th>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Status</th>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Tgl Dibuat</th>
                        <th class="px-4 py-2 text-center text-xs font-semibold text-gray-500 uppercase">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                    @forelse($tickets as $ticket)
                    <tr class="hover:bg-gray-50 transition-colors"
                        :class="selected.includes({{ $ticket->id }}) ? 'bg-purple-50' : ''">
                        <td class="px-4 py-2">
                            <input type="checkbox" class="w-4 h-4 text-purple-600 rounded border-gray-300"
                                   :checked="selected.includes({{ $ticket->id }})"
                                   @change="toggleOne({{ $ticket->id }})">
                        </td>
                        <td class="px-4 py-2">
                            <a href="{{ route('relocation-tickets.show', $ticket) }}"
                               class="font-mono text-xs font-semibold text-purple-600 hover:text-purple-800">
                                {{ $ticket->ticket_number }}
                            </a>
                        </td>
                        <td class="px-4 py-2">
                            <div class="font-medium text-gray-800">{{ $ticket->customer->name ?? '—' }}</div>
                            <div class="text-xs text-gray-400">{{ $ticket->customer->customer_id ?? '' }}</div>
                        </td>
                        <td class="px-4 py-2 text-gray-600">{{ $ticket->technician->name ?? '—' }}</td>
                        <td class="px-4 py-2">
                            @if($ticket->move_olt)
                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs font-medium bg-orange-100 text-orange-700">
                                <i class="fas fa-network-wired text-[10px]"></i> Pindah OLT
                            </span>
                            @else
                            <span class="text-xs text-gray-400">Tidak pindah</span>
                            @endif
                        </td>
                        <td class="px-4 py-2">
                            @php $colors=['pending'=>'yellow','in_progress'=>'blue','done'=>'green','cancelled'=>'gray']; $c=$colors[$ticket->status]??'gray'; @endphp
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-{{ $c }}-100 text-{{ $c }}-700">
                                {{ $ticket->status_label }}
                            </span>
                        </td>
                        <td class="px-4 py-2 text-xs text-gray-500">{{ $ticket->created_at->format('d M Y') }}</td>
                        <td class="px-4 py-2 text-center">
                            @php
                                $num       = $ticket->ticket_number;
                                $canNotify = $ticket->status !== 'cancelled';
                                $hasTech   = $ticket->technician_ids || $ticket->technician_id;
                                $custWa    = $ticket->customer?->whatsapp_number;
                            @endphp
                            <div class="relative inline-block" x-data="{ open: false, top: 0, right: 0, bottom: 0, dropUp: false }">
                                <button type="button" title="Aksi"
                                        @click.stop="
                                            const r = $el.getBoundingClientRect();
                                            right = window.innerWidth - r.right;
                                            // Buka ke ATAS bila ruang di bawah kurang, supaya menu tak terpotong.
                                            const estH = 240;
                                            dropUp = (window.innerHeight - r.bottom) < estH && r.top > (window.innerHeight - r.bottom);
                                            if (dropUp) { bottom = window.innerHeight - r.top + 4; top = 0; }
                                            else { top = r.bottom + 4; bottom = 0; }
                                            open = !open"
                                        class="p-1.5 rounded-lg text-gray-400 hover:text-gray-700 hover:bg-gray-100 transition-colors">
                                    <i class="fas fa-ellipsis-v"></i>
                                </button>
                                <div x-show="open" x-cloak @click.outside="open = false" x-transition
                                     :style="`position:fixed;${dropUp ? 'bottom:'+bottom+'px' : 'top:'+top+'px'};right:${right}px;z-index:9999;width:200px;max-height:80vh;overflow-y:auto`"
                                     class="bg-white border border-gray-200 rounded-xl shadow-lg overflow-hidden text-left">
                                    <a href="{{ route('relocation-tickets.show', $ticket) }}"
                                       class="flex items-center gap-2.5 px-4 py-2.5 text-sm text-gray-700 hover:bg-gray-50">
                                        <i class="fas fa-eye w-4 text-purple-500"></i> Detail
                                    </a>
                                    @if($ticket->status !== 'done')
                                    <a href="{{ route('relocation-tickets.edit', $ticket) }}"
                                       class="flex items-center gap-2.5 px-4 py-2.5 text-sm text-gray-700 hover:bg-gray-50">
                                        <i class="fas fa-edit w-4 text-amber-500"></i> Edit
                                    </a>
                                    @endif
                                    @if($canNotify)
                                    <div class="border-t border-gray-100"></div>
                                    @if($hasTech)
                                    <form id="form-notify-tech-{{ $ticket->id }}" method="POST" action="{{ route('relocation-tickets.notify-tech', $ticket) }}">
                                        @csrf
                                        <button type="button"
                                                @click="open = false; confirmDialog({{ \Illuminate\Support\Js::from('Kirim notifikasi WhatsApp tiket ' . $num . ' ke teknisi?') }}, () => document.getElementById('form-notify-tech-{{ $ticket->id }}').submit(), 'Ya, Kirim')"
                                                class="w-full flex items-center gap-2.5 px-4 py-2.5 text-sm text-gray-700 hover:bg-green-50">
                                            <i class="fab fa-whatsapp w-4 text-green-600"></i> Kirim ke Teknisi
                                        </button>
                                    </form>
                                    @else
                                    <span class="flex items-center gap-2.5 px-4 py-2.5 text-sm text-gray-300 cursor-not-allowed" title="Belum ada teknisi ditugaskan">
                                        <i class="fab fa-whatsapp w-4"></i> Kirim ke Teknisi
                                    </span>
                                    @endif
                                    @if($custWa)
                                    <form id="form-notify-cust-{{ $ticket->id }}" method="POST" action="{{ route('relocation-tickets.notify-customer', $ticket) }}">
                                        @csrf
                                        <button type="button"
                                                @click="open = false; confirmDialog({{ \Illuminate\Support\Js::from('Kirim notifikasi WhatsApp tiket ' . $num . ' ke pelanggan ' . ($ticket->customer->name ?? '') . '?') }}, () => document.getElementById('form-notify-cust-{{ $ticket->id }}').submit(), 'Ya, Kirim')"
                                                class="w-full flex items-center gap-2.5 px-4 py-2.5 text-sm text-gray-700 hover:bg-green-50">
                                            <i class="fab fa-whatsapp w-4 text-emerald-500"></i> Kirim ke Pelanggan
                                        </button>
                                    </form>
                                    @else
                                    <span class="flex items-center gap-2.5 px-4 py-2.5 text-sm text-gray-300 cursor-not-allowed" title="Pelanggan belum punya nomor WhatsApp">
                                        <i class="fab fa-whatsapp w-4"></i> Kirim ke Pelanggan
                                    </span>
                                    @endif
                                    @endif
                                    @if($ticket->status !== 'done')
                                    <div class="border-t border-gray-100"></div>
                                    <form id="form-delete-{{ $ticket->id }}" method="POST" action="{{ route('relocation-tickets.destroy', $ticket) }}">
                                        @csrf @method('DELETE')
                                        <button type="button"
                                                @click="open = false; confirmDialog({{ \Illuminate\Support\Js::from('Hapus tiket ' . $num . '?') }}, () => document.getElementById('form-delete-{{ $ticket->id }}').submit(), 'Ya, Hapus')"
                                                class="w-full flex items-center gap-2.5 px-4 py-2.5 text-sm text-red-600 hover:bg-red-50">
                                            <i class="fas fa-trash w-4"></i> Hapus
                                        </button>
                                    </form>
                                    @endif
                                </div>
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="8" class="px-4 py-12 text-center text-gray-400">
                            <i class="fas fa-map-location-dot text-2xl mb-2 block"></i>
                            {{ request('search') || request('status') ? 'Tidak ada tiket cocok dengan filter.' : 'Belum ada tiket relokasi' }}
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{-- Pagination + info --}}
        <div class="px-4 py-3 border-t border-gray-100 flex items-center justify-between flex-wrap gap-2">
            <p class="text-xs text-gray-400">
                Menampilkan {{ $tickets->firstItem() ?? 0 }}–{{ $tickets->lastItem() ?? 0 }} dari {{ $tickets->total() }} data
            </p>
            @if($tickets->hasPages())
            <div>{{ $tickets->links() }}</div>
            @endif
        </div>
    </div>

</div>

@push('scripts')
<script>
function relocationTable() {
    return {
        selected: [],
        rowIds: @json($tickets->pluck('id')),

        toggleAll(e) {
            this.selected = e.target.checked ? [...this.rowIds] : [];
        },
        toggleOne(id) {
            const idx = this.selected.indexOf(id);
            if (idx >= 0) this.selected.splice(idx, 1);
            else this.selected.push(id);
        },
    };
}
</script>
@endpush
@endsection
