@extends('layouts.app')
@section('title', 'Tiket Survei')
@section('breadcrumb')
<span class="text-gray-400"><i class="fas fa-clipboard-list mr-1"></i> Tiket Survei</span>
@endsection

@section('content')
<div class="space-y-4">

    <div class="flex items-center justify-between flex-wrap gap-3">
        <h1 class="text-xl font-bold text-gray-800">Tiket Survei</h1>
    </div>

    @if(session('success'))
    <div class="bg-green-50 border border-green-200 text-green-700 px-4 py-3 rounded-xl text-sm">{{ session('success') }}</div>
    @endif
    @if(session('error'))
    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-sm">{{ session('error') }}</div>
    @endif

    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">

        {{-- Toolbar: pencarian + bulk action --}}
        <div class="px-4 py-3 border-b border-gray-100 flex items-center gap-3 flex-wrap">
            <form method="GET" action="{{ route('survey-tickets.index') }}" class="flex items-center gap-2 flex-1 min-w-0 flex-wrap">
                <div class="flex items-center gap-2 px-3 py-1.5 bg-gray-50 rounded-lg border border-gray-200 flex-1 min-w-[200px]">
                    <i class="fas fa-search text-gray-400 text-xs"></i>
                    <input type="text" name="search" value="{{ request('search') }}" placeholder="Cari no tiket / calon pelanggan / teknisi…"
                           class="flex-1 bg-transparent text-sm text-gray-700 placeholder-gray-400 focus:outline-none min-w-0">
                </div>
                <select name="status" onchange="this.form.submit()"
                        class="text-sm border border-gray-200 rounded-lg px-2 py-1.5 bg-white text-gray-600">
                    <option value="">Semua Status</option>
                    <option value="open"     @selected(request('status')==='open')>Belum Survei</option>
                    <option value="resolved" @selected(request('status')==='resolved')>Selesai Survei</option>
                </select>
                <button type="submit" class="px-3 py-1.5 bg-indigo-600 text-white text-xs font-medium rounded-lg hover:bg-indigo-700">Cari</button>
                <a href="{{ route('survey-tickets.index') }}" class="text-xs text-gray-500 hover:text-gray-700">Reset</a>
            </form>
        </div>

        {{-- Bulk action bar --}}
        <div id="bulk-bar-survey" class="hidden px-4 py-2 bg-indigo-50 border-b border-indigo-100 flex items-center justify-between">
            <span class="text-xs text-indigo-700"><span id="bulk-count-survey">0</span> tiket dipilih</span>
            <button type="button" onclick="submitBulkDeleteSurvey()"
                    class="px-3 py-1 bg-red-600 text-white text-xs rounded-lg hover:bg-red-700">
                <i class="fas fa-trash mr-1"></i> Hapus Terpilih
            </button>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-gray-500">
                    <tr class="text-xs uppercase">
                        <th class="px-4 py-2 w-10"><input type="checkbox" id="check-all-survey" class="w-4 h-4 text-indigo-600 rounded border-gray-300"></th>
                        <th class="px-4 py-2 text-left">No Tiket</th>
                        <th class="px-4 py-2 text-left">Calon Pelanggan</th>
                        <th class="px-4 py-2 text-left">Teknisi</th>
                        <th class="px-4 py-2 text-left">Status Survei</th>
                        <th class="px-4 py-2 text-left">Dibuat</th>
                        <th class="px-4 py-2 text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($tickets as $ticket)
                    @php $p = $ticket->prospect; @endphp
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-2">
                            <input type="checkbox" name="ids[]" value="{{ $ticket->id }}" class="row-check-survey w-4 h-4 text-indigo-600 rounded border-gray-300">
                        </td>
                        <td class="px-4 py-2">
                            <a href="{{ route('survey-tickets.show', $ticket) }}" class="font-medium text-indigo-600 hover:underline">{{ $ticket->ticket_number }}</a>
                        </td>
                        <td class="px-4 py-2">
                            <div class="font-medium text-gray-800">{{ $p?->name ?? '—' }}</div>
                            <div class="text-xs text-gray-400">
                                {{ $p?->whatsapp }}@if($p?->package) · {{ $p->package->name }}@endif
                            </div>
                        </td>
                        <td class="px-4 py-2">
                            @forelse($ticket->technicians as $tech)
                                <span class="inline-block px-2 py-0.5 bg-purple-50 text-purple-700 border border-purple-200 rounded-full text-xs mr-1 mb-1">{{ $tech->name }}</span>
                            @empty
                                <span class="text-xs text-gray-400 italic">Belum dijadwalkan</span>
                            @endforelse
                        </td>
                        <td class="px-4 py-2">
                            @if($ticket->surveyed_at)
                                <span class="inline-flex items-center gap-1 px-2 py-0.5 bg-green-100 text-green-700 rounded-full text-xs"><i class="fas fa-check-circle"></i> Selesai Survei</span>
                            @elseif($ticket->technicians->isNotEmpty())
                                <span class="inline-flex items-center gap-1 px-2 py-0.5 bg-blue-100 text-blue-700 rounded-full text-xs"><i class="fas fa-user-clock"></i> Dijadwalkan</span>
                            @else
                                <span class="inline-flex items-center gap-1 px-2 py-0.5 bg-yellow-100 text-yellow-700 rounded-full text-xs"><i class="fas fa-clock"></i> Belum Dijadwalkan</span>
                            @endif
                        </td>
                        <td class="px-4 py-2 text-gray-400 text-xs">{{ $ticket->created_at->format('d M Y') }}</td>
                        <td class="px-4 py-2">
                            <div class="flex items-center justify-center gap-1.5">
                                <a href="{{ route('survey-tickets.show', $ticket) }}"
                                   class="px-2.5 py-1 bg-blue-50 text-blue-600 text-xs rounded-lg hover:bg-blue-100" title="Detail">
                                    <i class="fas fa-eye"></i>
                                </a>
                                @unless($isTechnician)
                                @if($ticket->surveyed_at && $p && in_array($p->status, ['pending', 'on_hold']))
                                <form id="svq-{{ $ticket->id }}" method="POST" action="{{ route('survey-tickets.to-queue', $ticket) }}">
                                    @csrf
                                    <button type="button"
                                            onclick="confirmDialog('Lokasi layak dipasang? {{ addslashes($p->name) }} akan di-approve & masuk Antrian Pelanggan Baru.', function(){ document.getElementById('svq-{{ $ticket->id }}').submit(); }, 'Ya, Masukkan Antrian')"
                                            class="px-2.5 py-1 bg-indigo-600 text-white text-xs rounded-lg hover:bg-indigo-700" title="Layak Pasang → Antrian Pelanggan Baru">
                                        <i class="fas fa-user-check"></i> Antrian
                                    </button>
                                </form>
                                @endif
                                <button type="button"
                                        onclick="openTechModal({{ $ticket->id }}, {{ json_encode($ticket->technicians->pluck('id')) }})"
                                        class="px-2.5 py-1 bg-purple-50 text-purple-600 text-xs rounded-lg hover:bg-purple-100" title="Jadwalkan Teknisi">
                                    <i class="fas fa-user-cog"></i> Teknisi
                                </button>
                                <form id="svdel-{{ $ticket->id }}" method="POST" action="{{ route('survey-tickets.destroy', $ticket) }}">
                                    @csrf @method('DELETE')
                                    <button type="button"
                                            onclick="confirmDialog('Hapus tiket survei {{ $ticket->ticket_number }}?', function(){ document.getElementById('svdel-{{ $ticket->id }}').submit(); }, 'Ya, Hapus')"
                                            class="px-2.5 py-1 bg-red-50 text-red-600 text-xs rounded-lg hover:bg-red-100" title="Hapus">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                </form>
                                @endunless
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="7" class="px-4 py-12 text-center text-gray-400">
                            <i class="fas fa-clipboard-list text-4xl mb-3 block"></i>
                            {{ request('search') ? 'Tidak ada hasil pencarian.' : 'Belum ada tiket survei.' }}
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="px-4 py-3 border-t border-gray-100">
            {{ $tickets->links() }}
        </div>
    </div>
</div>

@unless($isTechnician)
{{-- Modal Jadwalkan Teknisi --}}
<div id="modal-tech" class="hidden fixed inset-0 flex items-center justify-center p-4" style="z-index:9999;background:rgba(0,0,0,0.5)">
    <div class="bg-white rounded-xl shadow-xl w-full max-w-xs" x-data="techPicker()">
        <div class="flex items-center justify-between px-5 py-3.5 border-b border-gray-100">
            <h3 class="font-semibold text-gray-800 text-sm"><i class="fas fa-user-cog mr-1.5 text-purple-500"></i>Jadwalkan Teknisi</h3>
            <button onclick="closeTechModal()" class="text-gray-400 hover:text-gray-600 text-lg leading-none">&times;</button>
        </div>
        <form id="tech-form" method="POST">
            @csrf @method('PUT')
            <div class="px-5 py-4">
                <template x-for="id in selected" :key="id">
                    <input type="hidden" name="technician_ids[]" :value="id">
                </template>
                <div class="relative">
                    <button type="button" @click="open = !open" @click.outside="open = false"
                            class="w-full flex items-center justify-between px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white focus:outline-none focus:ring-2 focus:ring-purple-500 text-left">
                        <span class="truncate" :class="selected.length ? 'text-gray-800' : 'text-gray-400'"
                              x-text="selected.length ? options.filter(o=>selected.includes(o.id)).map(o=>o.name).join(', ') : '— Pilih Teknisi —'"></span>
                        <i class="fas fa-chevron-down text-gray-400 text-xs ml-2 shrink-0" :class="open ? 'rotate-180':''" style="transition:transform .2s"></i>
                    </button>
                    <div x-show="open" x-transition
                         class="absolute left-0 right-0 mt-1 bg-white border border-gray-200 rounded-lg shadow-lg z-20 overflow-hidden">
                        <div class="p-2 border-b border-gray-100">
                            <div class="flex items-center gap-2 px-2.5 py-1.5 bg-gray-50 rounded-lg border border-gray-200">
                                <i class="fas fa-search text-gray-400 text-xs"></i>
                                <input type="text" x-model="search" @click.stop
                                       x-init="$watch('open', v => v && $nextTick(() => $refs.techSearch && $refs.techSearch.focus()))"
                                       x-ref="techSearch" placeholder="Cari nama teknisi…"
                                       class="flex-1 bg-transparent text-sm text-gray-700 placeholder-gray-400 focus:outline-none min-w-0">
                            </div>
                        </div>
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
                <button type="submit" class="px-4 py-2 rounded-lg text-xs font-semibold text-white" style="background:#7c3aed">
                    <i class="fas fa-save mr-1"></i> Simpan
                </button>
            </div>
        </form>
    </div>
</div>

{{-- Form bulk delete tersembunyi --}}
<form id="bulk-delete-survey-form" method="POST" action="{{ route('survey-tickets.bulk-delete') }}" class="hidden">
    @csrf @method('DELETE')
</form>
@endunless
@endsection

@push('scripts')
<script>
const techOptions = @json($technicians->map(fn($t) => ['id' => $t->id, 'name' => $t->name])->values());

document.addEventListener('alpine:init', () => {
    Alpine.data('techPicker', () => ({
        open: false, search: '', selected: [], options: techOptions,
        filtered() {
            const q = this.search.trim().toLowerCase();
            return q ? this.options.filter(o => o.name.toLowerCase().includes(q)) : this.options;
        },
        toggle(id) {
            const i = this.selected.indexOf(id);
            if (i > -1) this.selected.splice(i, 1); else this.selected.push(id);
        },
    }));
});

function openTechModal(ticketId, currentTechIds) {
    document.getElementById('tech-form').action = '/survey-tickets/' + ticketId + '/technicians';
    const modal = document.getElementById('modal-tech');
    modal.classList.remove('hidden');
    setTimeout(() => {
        const el = modal.querySelector('[x-data]');
        if (el && el._x_dataStack) {
            const data = el._x_dataStack[0];
            data.selected = (currentTechIds || []).map(Number);
            data.search = ''; data.open = false;
        }
    }, 50);
}
function closeTechModal() { document.getElementById('modal-tech').classList.add('hidden'); }

// Bulk select
function surveyChecks() { return Array.from(document.querySelectorAll('.row-check-survey')); }
function refreshSurveyBulk() {
    const sel = surveyChecks().filter(c => c.checked);
    document.getElementById('bulk-bar-survey').classList.toggle('hidden', sel.length === 0);
    document.getElementById('bulk-count-survey').textContent = sel.length;
}
document.getElementById('check-all-survey')?.addEventListener('change', function () {
    surveyChecks().forEach(c => c.checked = this.checked);
    refreshSurveyBulk();
});
surveyChecks().forEach(c => c.addEventListener('change', refreshSurveyBulk));

function submitBulkDeleteSurvey() {
    const sel = surveyChecks().filter(c => c.checked);
    if (sel.length === 0) return;
    confirmDialog('Hapus ' + sel.length + ' tiket survei terpilih?', function () {
        const form = document.getElementById('bulk-delete-survey-form');
        sel.forEach(c => {
            const i = document.createElement('input');
            i.type = 'hidden'; i.name = 'ids[]'; i.value = c.value;
            form.appendChild(i);
        });
        form.submit();
    }, 'Ya, Hapus');
}
</script>
@endpush
