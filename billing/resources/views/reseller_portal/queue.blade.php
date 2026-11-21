@extends('layouts.reseller-portal')
@section('title', 'Antrian Pelanggan Baru')
@section('header', 'Antrian Pelanggan Baru')

@section('content')
<div class="space-y-5">

    <div class="flex items-center justify-between flex-wrap gap-3">
        <form method="GET" class="flex items-center gap-2">
            <div class="relative">
                <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-xs"></i>
                <input type="text" name="search" value="{{ request('search') }}" placeholder="Cari nama..."
                       class="pl-8 pr-4 py-2 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-400 bg-white w-56">
            </div>
            <button type="submit" class="px-3 py-2 bg-gray-100 text-gray-600 rounded-xl text-sm hover:bg-gray-200">Cari</button>
        </form>
        <p class="text-sm text-gray-500">{{ $prospects->total() }} dalam antrian</p>
    </div>

    @if(session('success'))<div class="px-4 py-2.5 bg-green-50 border border-green-200 text-green-700 text-sm rounded-xl">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="px-4 py-2.5 bg-red-50 border border-red-200 text-red-700 text-sm rounded-xl">{{ session('error') }}</div>@endif

    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="border-b border-gray-100 bg-gray-50">
                        <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Nama</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Kontak</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Paket / Zona</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Koneksi</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Disetujui</th>
                        <th class="px-4 py-3 text-center text-xs font-semibold text-gray-500 uppercase">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                    @forelse($prospects as $p)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-3">
                            <div class="flex items-center gap-3">
                                <div class="w-8 h-8 rounded-lg bg-green-100 flex items-center justify-center text-green-600 font-bold text-sm shrink-0">
                                    {{ strtoupper(substr($p->name, 0, 1)) }}
                                </div>
                                <div>
                                    <p class="font-medium text-gray-800">{{ $p->name }}</p>
                                    @if($p->address)<p class="text-xs text-gray-400">{{ Str::limit($p->address, 35) }}</p>@endif
                                </div>
                            </div>
                        </td>
                        <td class="px-4 py-3">
                            @if($p->whatsapp)
                            <div class="text-xs text-gray-700"><i class="fab fa-whatsapp text-green-500 mr-1"></i>{{ $p->whatsapp }}</div>
                            @endif
                            @if($p->email)
                            <div class="text-xs text-gray-400"><i class="fas fa-envelope mr-1"></i>{{ $p->email }}</div>
                            @endif
                        </td>
                        <td class="px-4 py-3">
                            @if($p->package)
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-blue-50 text-blue-700">{{ $p->package->name }}</span>
                            @endif
                            <div class="text-xs text-gray-500 mt-0.5">{{ $p->zone?->name ?? '—' }}</div>
                        </td>
                        <td class="px-4 py-3">
                            @if(($p->connection_type ?? 'pppoe') === 'pppoe')
                                <span class="inline-flex items-center px-2 py-0.5 text-xs font-medium rounded-full bg-blue-100 text-blue-700">PPPoE</span>
                            @else
                                <span class="inline-flex items-center px-2 py-0.5 text-xs font-medium rounded-full bg-purple-100 text-purple-700">Static IP</span>
                            @endif
                        </td>
                        <td class="px-4 py-3">
                            <div class="text-xs text-gray-600">{{ $p->approved_at?->format('d M Y') ?? '—' }}</div>
                            @if($p->approvedBy)
                            <div class="text-xs text-gray-400">oleh {{ $p->approvedBy->name }}</div>
                            @endif
                            @if($p->suggested_customer_id)
                            <div class="mt-1 font-mono text-xs text-green-700 bg-green-50 px-1.5 py-0.5 rounded inline-block">
                                {{ $p->suggested_customer_id }}
                            </div>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-center">
                            <div class="flex items-center justify-center gap-1">
                                <a href="{{ route('reseller.queue.show', $p) }}"
                                   class="px-2.5 py-1.5 text-xs bg-gray-100 text-gray-700 rounded-lg hover:bg-gray-200 transition-colors" title="Detail">
                                    <i class="fas fa-eye"></i>
                                </a>
                                <button type="button"
                                        onclick="openTicketModal({{ $p->id }}, '{{ addslashes($p->name) }}', '{{ $p->suggested_customer_id }}', '{{ $p->pppoe_username }}')"
                                        class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-green-600 text-white text-xs font-medium rounded-lg hover:bg-green-700 transition-colors">
                                    <i class="fas fa-ticket-alt"></i> Buat Tiket
                                </button>
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="6" class="px-5 py-12 text-center text-gray-400 text-sm">
                        <i class="fas fa-list-ul text-3xl text-gray-200 mb-3 block"></i>
                        Antrian kosong. Setujui calon pelanggan terlebih dahulu.
                        <a href="{{ route('reseller.prospects.index') }}" class="text-blue-600 hover:underline ml-1">Lihat calon pelanggan →</a>
                    </td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($prospects->hasPages())
        <div class="px-5 py-3 border-t border-gray-100">{{ $prospects->links() }}</div>
        @endif
    </div>

</div>

{{-- Modal Buat Tiket Pemasangan --}}
<div id="modal-ticket" class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-xl shadow-xl w-full max-w-sm" x-data="technicianPicker()" x-init="init()">
        <div class="flex items-center justify-between px-4 py-3 border-b border-gray-100">
            <div>
                <h3 class="font-semibold text-gray-800 text-sm"><i class="fas fa-ticket-alt mr-1.5 text-green-600"></i>Buat Tiket Pemasangan</h3>
                <p id="ticket-modal-name" class="text-xs text-gray-500 mt-0.5"></p>
            </div>
            <button onclick="closeTicketModal()" class="text-gray-400 hover:text-gray-600 text-lg leading-none">&times;</button>
        </div>
        <form id="form-ticket" method="POST">
            @csrf
            <div class="px-5 py-4 space-y-3">
                <div id="ticket-id-info" class="hidden rounded-lg border border-green-200 bg-green-50 px-3 py-2 text-xs text-green-800">
                    <i class="fas fa-id-badge mr-1"></i>
                    ID: <span id="ticket-customer-id" class="font-mono font-semibold"></span>
                    &rarr; PPPoE: <span id="ticket-pppoe" class="font-mono"></span>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-gray-700 mb-1">Judul Tiket <span class="text-red-500">*</span></label>
                    <input type="text" name="title" id="ticket-title" required maxlength="200"
                           class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-green-400">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-700 mb-1">Deskripsi</label>
                    <textarea name="description" rows="2" class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-green-400 resize-none"></textarea>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-700 mb-1">Prioritas</label>
                    <select name="priority" class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-green-400 bg-white">
                        <option value="low">Rendah</option>
                        <option value="medium" selected>Normal</option>
                        <option value="high">Tinggi</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-700 mb-1">Pilih Teknisi</label>
                    <template x-for="id in selected" :key="id">
                        <input type="hidden" name="teknisi_ids[]" :value="id">
                    </template>
                    <div class="relative">
                        <button type="button" @click="showDropdown = !showDropdown" @click.outside="showDropdown = false"
                                class="w-full flex items-center justify-between px-3 py-2 border border-gray-200 rounded-lg text-sm bg-white focus:outline-none focus:ring-2 focus:ring-green-400 text-left">
                            <span class="truncate" :class="selected.length ? 'text-gray-800' : 'text-gray-400'" x-text="label()"></span>
                            <i class="fas fa-chevron-down text-gray-400 text-xs ml-2 shrink-0"></i>
                        </button>
                        <div x-show="showDropdown" x-transition
                             class="absolute left-0 right-0 mt-1 bg-white border border-gray-200 rounded-lg shadow-lg z-20 overflow-hidden max-h-44 overflow-y-auto">
                            @foreach($teknisi as $tek)
                            <label @click="toggle({{ $tek->id }})"
                                   class="flex items-center gap-2.5 px-3 py-2 hover:bg-gray-50 cursor-pointer text-sm text-gray-700 border-b border-gray-100 last:border-0">
                                <div class="w-4 h-4 rounded border-2 flex items-center justify-center shrink-0"
                                     :class="isSelected({{ $tek->id }}) ? 'bg-green-600 border-green-600' : 'border-gray-300'">
                                    <i class="fas fa-check text-white" style="font-size:9px" x-show="isSelected({{ $tek->id }})"></i>
                                </div>
                                {{ $tek->name }}
                            </label>
                            @endforeach
                            @if($teknisi->isEmpty())
                            <p class="px-3 py-2 text-xs text-gray-400">Belum ada teknisi.</p>
                            @endif
                        </div>
                    </div>
                    <div x-show="selected.length > 0" class="flex flex-wrap gap-1.5 mt-2">
                        <template x-for="id in selected" :key="id">
                            <span class="inline-flex items-center gap-1 px-2 py-0.5 bg-green-50 text-green-700 border border-green-200 rounded-full text-xs">
                                <span x-text="getName(id)"></span>
                                <button type="button" @click="toggle(id)" class="hover:text-green-900 leading-none">&times;</button>
                            </span>
                        </template>
                    </div>
                </div>
            </div>
            <div class="flex justify-end gap-2 px-5 pb-5">
                <button type="button" onclick="closeTicketModal()" class="px-4 py-2 border border-gray-200 rounded-lg text-xs hover:bg-gray-50">Batal</button>
                <button type="submit" class="px-4 py-2 bg-green-600 text-white rounded-lg text-xs font-semibold hover:bg-green-700">
                    <i class="fas fa-ticket-alt mr-1"></i> Buat Tiket
                </button>
            </div>
        </form>
    </div>
</div>

@push('scripts')
<script>
const teknisiOptions = @json($teknisi->map(fn($t) => ['id' => $t->id, 'name' => $t->name])->values());

document.addEventListener('alpine:init', () => {
    Alpine.data('technicianPicker', () => ({
        showDropdown: false,
        selected: [],
        options: teknisiOptions,
        init() {},
        toggle(id) {
            const idx = this.selected.indexOf(id);
            if (idx > -1) this.selected.splice(idx, 1);
            else this.selected.push(id);
        },
        isSelected(id) { return this.selected.indexOf(id) > -1; },
        label() {
            if (!this.selected.length) return '— Pilih Teknisi —';
            return this.options.filter(o => this.selected.includes(o.id)).map(o => o.name).join(', ');
        },
        getName(id) {
            const o = this.options.find(o => o.id === id);
            return o ? o.name : '';
        }
    }));
});

function openTicketModal(id, name, customerId, pppoeUsername) {
    document.getElementById('ticket-modal-name').textContent = name;
    document.getElementById('ticket-title').value = 'Pemasangan - ' + name;
    document.getElementById('form-ticket').action = '{{ url("reseller/antrian-pelanggan") }}/' + id + '/tiket';

    const idInfo = document.getElementById('ticket-id-info');
    if (customerId) {
        document.getElementById('ticket-customer-id').textContent = customerId;
        document.getElementById('ticket-pppoe').textContent = pppoeUsername || customerId;
        idInfo.classList.remove('hidden');
    } else {
        idInfo.classList.add('hidden');
    }
    document.getElementById('modal-ticket').classList.remove('hidden');
}
function closeTicketModal() {
    document.getElementById('modal-ticket').classList.add('hidden');
}
</script>
@endpush
@endsection
