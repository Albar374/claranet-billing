@extends('layouts.reseller-portal')
@section('title', $pageTitle ?? 'Tiket')
@section('header', $pageTitle ?? 'Tiket')

@section('content')
<div class="space-y-5">

    <div class="flex items-start justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">{{ $pageTitle ?? 'Tiket' }}</h1>
            <p class="text-gray-500 text-sm mt-1">
                @if(($forceType ?? null) === 'gangguan')
                    Tiket gangguan pelanggan milik Anda.
                @elseif(($forceType ?? null) === 'pemasangan')
                    Tiket pemasangan pelanggan milik Anda.
                @else
                    Semua tiket milik Anda.
                @endif
            </p>
        </div>
        @if(($forceType ?? null) === 'gangguan')
        <button type="button" onclick="document.getElementById('modal-buat-tiket').classList.remove('hidden')"
                class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700 transition-colors">
            <i class="fas fa-plus"></i> Buat Tiket Gangguan
        </button>
        @endif
    </div>

    @if(session('success'))<div class="bg-green-50 border border-green-200 text-green-700 px-4 py-2.5 rounded-xl text-sm">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="bg-red-50 border border-red-200 text-red-700 px-4 py-2.5 rounded-xl text-sm">{{ session('error') }}</div>@endif

    {{-- Stats --}}
    @php
        $statCols = match($forceType ?? null) {
            'pemasangan', 'gangguan' => 'grid-cols-2 md:grid-cols-3',
            default => 'grid-cols-2 md:grid-cols-5',
        };
    @endphp
    <div class="grid {{ $statCols }} gap-3">
        <div class="bg-white rounded-xl border border-gray-200 p-4">
            <p class="text-xs text-gray-400 mb-1">Total</p>
            <p class="text-xl font-bold text-gray-800">{{ $stats['total'] }}</p>
        </div>
        <div class="bg-white rounded-xl border border-amber-200 p-4">
            <p class="text-xs text-amber-500 mb-1">Aktif</p>
            <p class="text-xl font-bold text-amber-700">{{ $stats['open'] }}</p>
        </div>
        <div class="bg-white rounded-xl border border-emerald-200 p-4">
            <p class="text-xs text-emerald-500 mb-1">Selesai</p>
            <p class="text-xl font-bold text-emerald-700">{{ $stats['closed'] }}</p>
        </div>
        @if(($forceType ?? null) !== 'gangguan')
        <div class="bg-white rounded-xl border border-blue-200 p-4">
            <p class="text-xs text-blue-500 mb-1">Pemasangan</p>
            <p class="text-xl font-bold text-blue-700">{{ $stats['pemasangan'] }}</p>
        </div>
        @endif
        @if(($forceType ?? null) !== 'pemasangan')
        <div class="bg-white rounded-xl border border-orange-200 p-4">
            <p class="text-xs text-orange-500 mb-1">Gangguan</p>
            <p class="text-xl font-bold text-orange-700">{{ $stats['gangguan'] }}</p>
        </div>
        @endif
    </div>

    {{-- Filter --}}
    @php
        $filterAction = match($forceType ?? null) {
            'pemasangan' => route('reseller.tickets.installation'),
            'gangguan'   => route('reseller.tickets.complaint'),
            default      => route('reseller.tickets'),
        };
    @endphp
    <form method="GET" action="{{ $filterAction }}"
          class="bg-white rounded-xl border border-gray-200 p-3 flex items-center gap-2 flex-wrap">
        <input type="text" name="q" value="{{ request('q') }}" placeholder="Cari no. tiket / judul / pelanggan…"
               class="flex-1 min-w-[200px] px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
        @if(empty($forceType))
        <select name="type" class="px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            <option value="">— Semua Jenis —</option>
            <option value="pemasangan" @selected(request('type')==='pemasangan')>Pemasangan</option>
            <option value="gangguan"   @selected(request('type')==='gangguan')>Gangguan</option>
        </select>
        @endif
        <select name="status" class="px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            <option value="">— Semua Status —</option>
            <option value="open"   @selected(request('status')==='open')>Aktif</option>
            <option value="closed" @selected(request('status')==='closed')>Selesai</option>
        </select>
        <button class="px-4 py-2 bg-blue-600 text-white text-sm rounded-lg hover:bg-blue-700"><i class="fas fa-filter mr-1"></i> Filter</button>
        @if(request()->hasAny(['q','type','status']))
        <a href="{{ $filterAction }}" class="px-3 py-2 text-gray-500 text-sm hover:text-gray-700"><i class="fas fa-times mr-1"></i> Reset</a>
        @endif
    </form>

    {{-- Tabel --}}
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
        @if($tickets->isEmpty())
        <div class="py-16 text-center">
            <i class="fas fa-ticket text-4xl text-gray-200 mb-3 block"></i>
            <p class="text-gray-400 text-sm">Belum ada tiket yang ditugaskan kepada Anda.</p>
        </div>
        @else
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="border-b border-gray-200 bg-gray-50">
                        <th class="text-left px-4 py-3 font-medium text-gray-500 text-xs uppercase tracking-wide">No. Tiket</th>
                        <th class="text-left px-4 py-3 font-medium text-gray-500 text-xs uppercase tracking-wide">Pelanggan</th>
                        <th class="text-left px-4 py-3 font-medium text-gray-500 text-xs uppercase tracking-wide">Judul</th>
                        <th class="text-left px-4 py-3 font-medium text-gray-500 text-xs uppercase tracking-wide">Jenis</th>
                        <th class="text-left px-4 py-3 font-medium text-gray-500 text-xs uppercase tracking-wide">Teknisi</th>
                        <th class="text-left px-4 py-3 font-medium text-gray-500 text-xs uppercase tracking-wide">Status</th>
                        <th class="text-left px-4 py-3 font-medium text-gray-500 text-xs uppercase tracking-wide">Dibuat</th>
                        <th class="text-right px-4 py-3 font-medium text-gray-500 text-xs uppercase tracking-wide">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                @foreach($tickets as $t)
                <tr class="hover:bg-gray-50">
                    <td class="px-4 py-2.5 font-mono text-xs text-blue-700">{{ $t->ticket_number }}</td>
                    <td class="px-4 py-2.5">{{ $t->customer?->name ?? '—' }}</td>
                    <td class="px-4 py-2.5 max-w-[260px]"><span class="block truncate" title="{{ $t->title }}">{{ $t->title }}</span></td>
                    <td class="px-4 py-2.5">
                        @if($t->type === 'pemasangan')
                            <span class="inline-block px-2 py-0.5 text-xs rounded bg-blue-100 text-blue-700">Pemasangan</span>
                        @elseif($t->type === 'gangguan')
                            <span class="inline-block px-2 py-0.5 text-xs rounded bg-amber-100 text-amber-700">Gangguan</span>
                        @else
                            <span class="inline-block px-2 py-0.5 text-xs rounded bg-gray-100 text-gray-600">{{ ucfirst($t->type ?? '—') }}</span>
                        @endif
                    </td>
                    <td class="px-4 py-2.5 text-xs text-gray-600">
                        @if($t->technicians->isNotEmpty())
                            {{ $t->technicians->pluck('name')->take(2)->implode(', ') }}@if($t->technicians->count() > 2) +{{ $t->technicians->count() - 2 }}@endif
                        @else
                            <span class="text-gray-400 italic">Belum ditugaskan</span>
                        @endif
                    </td>
                    <td class="px-4 py-2.5">
                        <span class="px-2 py-0.5 text-xs rounded {{ $t->status_color }}">{{ ucfirst(str_replace('_', ' ', $t->status)) }}</span>
                        @if($t->resolved_at && !$t->closed_at)
                        <span class="block mt-1 text-[10px] text-emerald-600"><i class="fas fa-circle-check"></i> Selesai teknisi — perlu ditutup</span>
                        @endif
                    </td>
                    <td class="px-4 py-2.5 text-xs text-gray-500">{{ $t->created_at->format('d M Y H:i') }}</td>
                    <td class="px-4 py-2.5 text-right">
                        <a href="{{ route('reseller.tickets.show', $t->id) }}"
                           class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-medium rounded-lg bg-blue-50 text-blue-700 border border-blue-200 hover:bg-blue-100">
                            <i class="fas fa-eye"></i> Detail
                        </a>
                    </td>
                </tr>
                @endforeach
                </tbody>
            </table>
        </div>

        @if($tickets->hasPages())
        <div class="px-4 py-3 border-t border-gray-100">
            {{ $tickets->links() }}
        </div>
        @endif
        @endif
    </div>

</div>

@if(($forceType ?? null) === 'gangguan')
{{-- Modal Buat Tiket Gangguan --}}
<div id="modal-buat-tiket" class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-xl w-full max-w-lg max-h-[90vh] overflow-y-auto">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100">
            <h3 class="font-semibold text-gray-800 text-lg flex items-center gap-2">
                <i class="fas fa-triangle-exclamation text-amber-500"></i> Buat Tiket Gangguan
            </h3>
            <button type="button" onclick="document.getElementById('modal-buat-tiket').classList.add('hidden')"
                    class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
        </div>
        <form method="POST" action="{{ route('reseller.tickets.complaint.store') }}" id="form-buat-tiket" class="px-6 py-4 space-y-4">
            @csrf

            {{-- Pelanggan --}}
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Pelanggan <span class="text-red-500">*</span></label>
                <div x-data="{
                    search: '',
                    selected: {{ old('customer_id') ? old('customer_id') : 'null' }},
                    selectedName: '',
                    open: false,
                    customers: {{ $customers->map(fn($c) => ['id' => $c->id, 'name' => $c->name, 'cid' => $c->customer_id])->toJson() }},
                    get filtered() { return this.customers.filter(c => !this.search || c.name.toLowerCase().includes(this.search.toLowerCase()) || c.cid.toLowerCase().includes(this.search.toLowerCase())).slice(0, 20); },
                    select(c) { this.selected = c.id; this.selectedName = c.name + ' (' + c.cid + ')'; this.search = ''; this.open = false; },
                    clear() { this.selected = null; this.selectedName = ''; this.search = ''; },
                    init() {
                        @if(old('customer_id'))
                        const match = this.customers.find(c => c.id == {{ old('customer_id') }});
                        if (match) this.select(match);
                        @endif
                    }
                }" class="relative">
                    <input type="hidden" name="customer_id" :value="selected">
                    <input type="text" id="ti-cust-search"
                           :value="selectedName || search"
                           @focus="open = true; if(selectedName) { search = ''; selectedName = ''; selected = null; }"
                           @input="search = $event.target.value; open = true"
                           placeholder="Cari nama atau ID pelanggan..."
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                           required>
                    <div x-show="open && filtered.length > 0" x-cloak @click.outside="open = false"
                         class="absolute z-20 w-full mt-1 bg-white border border-gray-200 rounded-lg shadow-lg max-h-48 overflow-y-auto">
                        <template x-for="c in filtered" :key="c.id">
                            <button type="button" @click="select(c)"
                                    class="w-full text-left px-3 py-2 text-sm hover:bg-blue-50 border-b border-gray-100 last:border-0">
                                <span x-text="c.name" class="font-medium text-gray-800"></span>
                                <span x-text="'(' + c.cid + ')'" class="ml-1 text-xs text-gray-400"></span>
                            </button>
                        </template>
                    </div>
                </div>
                @error('customer_id')<p class="text-xs text-red-500 mt-1">{{ $message }}</p>@enderror
                <p id="ti-cust-clienterr" class="hidden text-xs text-red-500 mt-1"></p>
            </div>

            {{-- Jenis Gangguan --}}
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Jenis Gangguan <span class="text-red-500">*</span></label>
                <select name="complaint_type_id" required
                        class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                    <option value="">— Pilih Jenis —</option>
                    @foreach($complaintTypes as $ct)
                    <option value="{{ $ct->id }}" @selected(old('complaint_type_id') == $ct->id)>{{ $ct->name }}</option>
                    @endforeach
                </select>
                @error('complaint_type_id')<p class="text-xs text-red-500 mt-1">{{ $message }}</p>@enderror
            </div>

            {{-- Judul --}}
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Judul Tiket <span class="text-red-500">*</span></label>
                <input type="text" name="title" value="{{ old('title') }}" required maxlength="200"
                       placeholder="Contoh: Pelanggan tidak bisa konek internet"
                       class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                @error('title')<p class="text-xs text-red-500 mt-1">{{ $message }}</p>@enderror
            </div>

            {{-- Deskripsi --}}
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Deskripsi / Keluhan <span class="text-red-500">*</span></label>
                <textarea name="description" rows="3" maxlength="2000" required
                          placeholder="Detail keluhan, kapan terjadi, kondisi yang sudah dicoba..."
                          class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 resize-none">{{ old('description') }}</textarea>
                @error('description')<p class="text-xs text-red-500 mt-1">{{ $message }}</p>@enderror
            </div>

            {{-- Prioritas --}}
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Prioritas <span class="text-red-500">*</span></label>
                <select name="priority" required
                        class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                    <option value="low"      @selected(old('priority','medium')==='low')>Rendah</option>
                    <option value="medium"   @selected(old('priority','medium')==='medium')>Sedang</option>
                    <option value="high"     @selected(old('priority','medium')==='high')>Tinggi</option>
                    <option value="critical" @selected(old('priority','medium')==='critical')>Kritis</option>
                </select>
            </div>

            {{-- Teknisi — dropdown multi-select --}}
            @if($teknisi->isNotEmpty())
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Penugasan Teknisi <span class="text-red-500">*</span></label>
                <div x-data="{
                        open: false,
                        selected: @js(array_map('intval', old('technician_ids', []))),
                        teknisi: {{ $teknisi->map(fn($t) => ['id' => $t->id, 'name' => $t->name])->toJson() }},
                        toggle(id) { const i = this.selected.indexOf(id); i > -1 ? this.selected.splice(i, 1) : this.selected.push(id); },
                        isSel(id) { return this.selected.includes(id); },
                        nameOf(id) { const t = this.teknisi.find(x => x.id == id); return t ? t.name : id; }
                     }" class="relative">

                    {{-- hidden inputs untuk submit --}}
                    <template x-for="id in selected" :key="id">
                        <input type="hidden" name="technician_ids[]" :value="id">
                    </template>

                    {{-- trigger --}}
                    <button type="button" @click="open = !open"
                            class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm text-left flex items-center justify-between gap-2 focus:outline-none focus:ring-2 focus:ring-blue-500">
                        <span class="flex flex-wrap gap-1" x-show="selected.length">
                            <template x-for="id in selected" :key="id">
                                <span class="inline-flex items-center gap-1 px-2 py-0.5 bg-blue-50 text-blue-700 rounded text-xs">
                                    <span x-text="nameOf(id)"></span>
                                    <i class="fas fa-times cursor-pointer hover:text-blue-900" @click.stop="toggle(id)"></i>
                                </span>
                            </template>
                        </span>
                        <span x-show="!selected.length" class="text-gray-400">— Pilih teknisi —</span>
                        <i class="fas fa-chevron-down text-gray-400 text-xs flex-shrink-0"></i>
                    </button>

                    {{-- panel --}}
                    <div x-show="open" x-cloak @click.outside="open = false"
                         class="absolute z-20 w-full mt-1 bg-white border border-gray-200 rounded-lg shadow-lg max-h-48 overflow-y-auto">
                        <template x-for="t in teknisi" :key="t.id">
                            <button type="button" @click="toggle(t.id)"
                                    class="w-full text-left px-3 py-2 text-sm hover:bg-blue-50 flex items-center gap-2.5 border-b border-gray-100 last:border-0">
                                <span class="w-4 h-4 rounded border flex items-center justify-center flex-shrink-0"
                                      :class="isSel(t.id) ? 'bg-blue-600 border-blue-600' : 'border-gray-300'">
                                    <i class="fas fa-check text-white text-[9px]" x-show="isSel(t.id)"></i>
                                </span>
                                <span x-text="t.name" class="text-gray-700"></span>
                            </button>
                        </template>
                    </div>
                </div>
                <p class="text-xs text-gray-400 mt-1">Wajib pilih minimal satu teknisi. Bisa pilih lebih dari satu.</p>
                @error('technician_ids')<p class="text-xs text-red-500 mt-1">{{ $message }}</p>@enderror
            </div>
            @endif

            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="document.getElementById('modal-buat-tiket').classList.add('hidden')"
                        class="px-4 py-2 border border-gray-200 rounded-xl text-sm hover:bg-gray-50">Batal</button>
                <button type="submit"
                        class="px-4 py-2 bg-blue-600 text-white rounded-xl text-sm font-medium hover:bg-blue-700">
                    <i class="fas fa-save mr-1"></i> Simpan Tiket
                </button>
            </div>
        </form>
    </div>
</div>

@push('scripts')
<script>
// Re-open modal if there are validation errors
@if($errors->any())
document.addEventListener('DOMContentLoaded', function() {
    document.getElementById('modal-buat-tiket').classList.remove('hidden');
});
@endif

// Validasi client-side field Pelanggan — alert "tidak ditemukan" saat nama
// yang diketik tidak cocok dengan pelanggan manapun.
(function () {
    const form = document.getElementById('form-buat-tiket');
    if (!form) return;
    form.addEventListener('submit', function (e) {
        const cidEl = form.querySelector('input[name="customer_id"]');
        const err   = document.getElementById('ti-cust-clienterr');
        const cid   = (cidEl?.value || '').trim();
        if (!cid) {
            e.preventDefault();
            const search = document.getElementById('ti-cust-search');
            const typed  = (search?.value || '').trim();
            err.textContent = typed
                ? 'Pelanggan "' + typed + '" tidak ditemukan. Pilih pelanggan dari daftar.'
                : 'Nama pelanggan wajib dipilih.';
            err.classList.remove('hidden');
            search?.focus();
        } else {
            err.classList.add('hidden');
        }
    });
})();
</script>
@endpush
@endif

@endsection
