@extends('layouts.app')
@section('title', 'Tiket Pemasangan Reseller')
@section('breadcrumb')
<a href="#" class="text-gray-400 hover:text-gray-600"><i class="fas fa-handshake mr-1"></i> Kemitraan</a>
<span class="mx-1 text-gray-300">/</span>
<span class="text-gray-700">Tiket Pemasangan</span>
@endsection

@section('content')
<div class="space-y-4">
    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Tiket Pemasangan Reseller</h1>
            <p class="text-gray-500 text-sm mt-1">Tiket pemasangan yang dibuat oleh reseller untuk calon pelanggannya.</p>
        </div>
    </div>

    @if(session('success'))<div class="bg-green-50 border border-green-200 text-green-700 px-4 py-2.5 rounded-xl text-sm">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="bg-red-50 border border-red-200 text-red-700 px-4 py-2.5 rounded-xl text-sm">{{ session('error') }}</div>@endif

    {{-- Stats --}}
    <div class="grid grid-cols-2 md:grid-cols-3 gap-3">
        <div class="bg-white rounded-xl border border-gray-200 p-4">
            <p class="text-xs text-gray-400 mb-1">Total</p>
            <p class="text-xl font-bold text-gray-800">{{ $stats['total'] }}</p>
        </div>
        <div class="bg-white rounded-xl border border-yellow-200 p-4">
            <p class="text-xs text-yellow-500 mb-1">Open / Berjalan</p>
            <p class="text-xl font-bold text-yellow-700">{{ $stats['open'] }}</p>
        </div>
        <div class="bg-white rounded-xl border border-emerald-200 p-4">
            <p class="text-xs text-emerald-500 mb-1">Selesai</p>
            <p class="text-xl font-bold text-emerald-700">{{ $stats['closed'] }}</p>
        </div>
    </div>

    {{-- Hidden bulk form (POST DELETE_BULK ke route installation-tickets.bulk-delete) --}}
    <form id="kt-bulk-form" method="POST" action="{{ route('installation-tickets.bulk-delete') }}" class="hidden">@csrf</form>

    <div class="bg-white rounded-xl border border-gray-200 shadow-sm" x-data="ktInstallBulk({{ $tickets->pluck('id')->toJson() }})">
        <form method="GET" class="p-4 border-b border-gray-200 flex flex-wrap gap-2">
            <input type="text" name="search" value="{{ request('search') }}" placeholder="Cari nomor tiket / nama calon pelanggan…"
                   class="flex-1 min-w-[240px] border border-gray-300 rounded-lg px-3 py-1.5 text-sm">
            <select name="reseller_id" class="border border-gray-300 rounded-lg px-3 py-1.5 text-sm">
                <option value="">— Semua Reseller —</option>
                @foreach ($resellers as $r)
                <option value="{{ $r->id }}" @selected(request('reseller_id') == $r->id)>{{ $r->name }}</option>
                @endforeach
            </select>
            <select name="status" class="border border-gray-300 rounded-lg px-3 py-1.5 text-sm">
                <option value="">— Semua Status —</option>
                <option value="open"        @selected(request('status')==='open')>Open</option>
                <option value="in_progress" @selected(request('status')==='in_progress')>In Progress</option>
                <option value="resolved"    @selected(request('status')==='resolved')>Resolved</option>
                <option value="closed"      @selected(request('status')==='closed')>Closed</option>
            </select>
            <button class="px-3 py-1.5 rounded-lg bg-gray-700 text-white text-sm hover:bg-gray-800"><i class="fas fa-filter"></i></button>
            @if(request()->hasAny(['search','reseller_id','status']))
            <a href="{{ route('kemitraan.installation-tickets') }}" class="px-3 py-1.5 rounded-lg border border-gray-300 text-sm hover:bg-gray-50">Reset</a>
            @endif
        </form>

        {{-- Bulk action bar --}}
        <div x-show="selected.length > 0" x-cloak x-transition
             class="flex items-center justify-between gap-3 px-4 py-2.5 bg-purple-50 border-b border-purple-100">
            <div class="flex items-center gap-3">
                <span class="text-sm font-medium text-purple-700"><span x-text="selected.length"></span> tiket pemasangan dipilih</span>
                <button type="button" @click="selected = []" class="text-xs text-purple-500 hover:text-purple-700 underline">Batal pilih</button>
            </div>
            <button type="button" @click="submitBulkDelete()"
                    class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-red-600 text-white text-xs font-medium rounded-lg hover:bg-red-700">
                <i class="fas fa-trash text-[10px]"></i> Hapus Terpilih
            </button>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 border-b border-gray-200">
                    <tr>
                        <th class="px-3 py-2 text-center w-10">
                            <input type="checkbox" :checked="selectAll" @change="toggleAll($event.target.checked)"
                                   class="w-4 h-4 rounded border-gray-300 text-purple-600 focus:ring-purple-500">
                        </th>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">No. Tiket</th>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Calon Pelanggan</th>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Reseller</th>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Paket</th>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Teknisi</th>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Status</th>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Dibuat</th>
                        <th class="px-4 py-2 text-right text-xs font-semibold text-gray-500 uppercase">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @forelse ($tickets as $t)
                    <tr class="hover:bg-gray-50">
                        <td class="px-3 py-2 text-center">
                            <input type="checkbox" :checked="isSelected({{ $t->id }})" @change="toggle({{ $t->id }})"
                                   class="w-4 h-4 rounded border-gray-300 text-purple-600 focus:ring-purple-500">
                        </td>
                        <td class="px-4 py-2 font-mono text-xs text-blue-600">{{ $t->ticket_number }}</td>
                        <td class="px-4 py-2">
                            <div class="font-medium text-gray-800">{{ $t->prospect?->name ?? '—' }}</div>
                            @if($t->prospect)
                            <div class="text-[11px] text-gray-400">{{ $t->prospect->phone ?? $t->prospect->whatsapp ?? '' }}</div>
                            @endif
                        </td>
                        <td class="px-4 py-2">
                            <span class="inline-flex items-center px-2 py-0.5 text-[11px] font-medium rounded-full bg-purple-100 text-purple-700">
                                <i class="fas fa-handshake text-[9px] mr-1"></i>{{ $t->reseller?->name ?? '—' }}
                            </span>
                        </td>
                        <td class="px-4 py-2">
                            <div class="text-gray-700 text-xs">{{ $t->prospect?->package?->name ?? '—' }}</div>
                        </td>
                        <td class="px-4 py-2 text-xs text-gray-600">
                            @forelse($t->technicians as $tech)
                            <div>{{ $tech->name }}</div>
                            @empty
                            <span class="text-gray-300 italic">—</span>
                            @endforelse
                        </td>
                        <td class="px-4 py-2">
                            <span class="inline-flex items-center px-2 py-0.5 text-[11px] font-medium rounded-full {{ $t->status_color }}">{{ ucfirst(str_replace('_', ' ', $t->status)) }}</span>
                            @if($t->closed_at)
                            <div class="text-[10px] text-emerald-600 mt-0.5">Selesai {{ $t->closed_at->format('d M Y') }}</div>
                            @endif
                        </td>
                        <td class="px-4 py-2 text-xs text-gray-500">{{ $t->created_at->format('d M Y H:i') }}</td>
                        <td class="px-4 py-2 text-right whitespace-nowrap">
                            @if($t->prospect && $t->prospect->status !== 'activated')
                            <form method="POST" action="{{ route('installation-tickets.convert-customer', $t) }}" class="inline mr-1"
                                  onsubmit="return confirm('Aktivasi {{ $t->prospect->name }} menjadi pelanggan reseller {{ $t->reseller?->name }}? Pastikan pemasangan & provisioning perangkat sudah selesai. Invoice TIDAK dibuat sekarang (otomatis bulan berikutnya).')">
                                @csrf
                                <button type="submit" class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-medium rounded-lg bg-emerald-600 text-white hover:bg-emerald-700"
                                        title="Aktivasi & jadikan pelanggan reseller (tanpa invoice)">
                                    <i class="fas fa-circle-check"></i> Aktivasi
                                </button>
                            </form>
                            @elseif($t->prospect && $t->prospect->status === 'activated')
                            <span class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-medium rounded-lg bg-emerald-50 text-emerald-700 border border-emerald-200 mr-1">
                                <i class="fas fa-circle-check"></i> Aktif
                            </span>
                            @endif
                            <a href="{{ route('installation-tickets.show', $t) }}" class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-medium rounded-lg bg-blue-50 text-blue-700 border border-blue-200 hover:bg-blue-100">
                                <i class="fas fa-eye"></i> Detail
                            </a>
                            <form method="POST" action="{{ route('installation-tickets.destroy', $t) }}" class="inline ml-1"
                                  onsubmit="return confirm('Hapus tiket pemasangan {{ $t->ticket_number }}{{ $t->prospect ? ' untuk ' . $t->prospect->name : '' }}? Tindakan ini tidak bisa dibatalkan.')">
                                @csrf @method('DELETE')
                                <button type="submit" class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-medium rounded-lg bg-red-50 text-red-600 border border-red-200 hover:bg-red-100"
                                        title="Hapus tiket">
                                    <i class="fas fa-trash"></i>
                                </button>
                            </form>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="9" class="px-4 py-12 text-center text-gray-400"><i class="fas fa-screwdriver-wrench text-4xl mb-2 block"></i>Belum ada tiket pemasangan dari reseller.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($tickets->hasPages())
        <div class="px-4 py-3 border-t border-gray-100">{{ $tickets->links() }}</div>
        @endif
    </div>
</div>

@push('scripts')
<script>
function ktInstallBulk(allIds) {
    return {
        allIds: allIds.map(Number),
        selected: [],
        get selectAll() { return this.selected.length > 0 && this.selected.length === this.allIds.length; },
        toggleAll(checked) { this.selected = checked ? [...this.allIds] : []; },
        toggle(id) {
            id = Number(id);
            const idx = this.selected.indexOf(id);
            idx === -1 ? this.selected.push(id) : this.selected.splice(idx, 1);
        },
        isSelected(id) { return this.selected.includes(Number(id)); },
        submitBulkDelete() {
            if (!this.selected.length) return;
            if (!confirm('Hapus ' + this.selected.length + ' tiket pemasangan terpilih? Tindakan ini tidak dapat dibatalkan.')) return;
            const form = document.getElementById('kt-bulk-form');
            form.querySelectorAll('input[name="ids[]"]').forEach(el => el.remove());
            this.selected.forEach(id => {
                const inp = document.createElement('input');
                inp.type = 'hidden'; inp.name = 'ids[]'; inp.value = String(id);
                form.appendChild(inp);
            });
            form.submit();
        }
    };
}
</script>
@endpush
@endsection
