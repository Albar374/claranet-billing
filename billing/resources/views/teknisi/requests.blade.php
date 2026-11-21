@extends('layouts.staff-portal', ['portal' => 'teknisi'])
@section('title', 'Permintaan Barang')
@section('header', 'Permintaan Barang')

@section('content')
@if (!empty($isMitra))
<div class="mb-4 px-4 py-2.5 bg-blue-50 border border-blue-200 text-blue-700 text-sm rounded-xl">
    <i class="fas fa-circle-info"></i> Barang untuk teknisi mitra diserahkan langsung oleh mitra Anda dari Gudang Mitra. Hubungi mitra untuk penambahan stok.
</div>
@else
<div class="mb-4 flex justify-end">
    <a href="{{ route('teknisi.requests.create') }}" class="px-4 py-2 rounded-lg bg-emerald-600 text-white text-sm">
        <i class="fas fa-plus"></i> Buat Permintaan Baru
    </a>
</div>
@endif
<div class="bg-white rounded-xl border border-slate-200" x-data="reqDetail()">
    <form method="GET" class="p-4 border-b border-slate-200 flex flex-wrap gap-2 items-center">
        <input type="text" name="q" value="{{ request('q') }}" placeholder="Cari no. request / barang…"
               class="border border-slate-300 rounded-lg px-3 py-1.5 text-sm flex-1 min-w-[160px]">
        <select name="status" class="border border-slate-300 rounded-lg px-3 py-1.5 text-sm">
            <option value="">— Semua Status —</option>
            @foreach (['pending','approved','rejected','delivered','cancelled'] as $s)
                <option value="{{ $s }}" @selected(request('status')===$s)>{{ ucfirst($s) }}</option>
            @endforeach
        </select>
        <input type="date" name="date_from" value="{{ request('date_from') }}" class="border border-slate-300 rounded-lg px-3 py-1.5 text-sm">
        <input type="date" name="date_to" value="{{ request('date_to') }}" class="border border-slate-300 rounded-lg px-3 py-1.5 text-sm">
        <select name="per_page" class="border border-slate-300 rounded-lg px-3 py-1.5 text-sm">
            @foreach ([10, 25, 50] as $n)
            <option value="{{ $n }}" @selected((int)request('per_page', 10) === $n)>{{ $n }}/hal</option>
            @endforeach
        </select>
        <button class="px-3 py-1.5 rounded-lg bg-emerald-600 text-white text-sm">Filter</button>
        @if(request()->hasAny(['q','status','date_from','date_to']))
        <a href="{{ route('teknisi.requests.index') }}" class="px-3 py-1.5 rounded-lg border border-slate-300 text-sm hover:bg-slate-50">Reset</a>
        @endif
    </form>
    <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                <tr>
                    <th class="text-left px-4 py-1">No. Request</th>
                    <th class="text-left px-4 py-1">Barang</th>
                    <th class="text-left px-4 py-1">Status</th>
                    <th class="text-left px-4 py-1 hidden md:table-cell">Approver</th>
                    <th class="text-left px-4 py-1 hidden md:table-cell">Tanggal</th>
                    <th class="text-right px-4 py-1 w-16">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($requests as $r)
                    <tr class="hover:bg-slate-50">
                        <td class="px-4 py-1.5 font-mono text-xs align-top">{{ $r->reference_number }}</td>
                        @php
                            // Barang digabung per nomor request (1 baris = 1 nomor); ringkasan
                            // di kolom, detail lengkap di modal.
                            $itemCount = $r->items->count();
                            $totalQty  = $r->items->sum('qty_requested');
                            $firstName = $r->items->first()?->item?->name ?? '-';
                            $detailItems = $r->items->map(fn($i) => [
                                'name'      => $i->item?->name ?? '-',
                                'code'      => $i->item?->code ?? '',
                                'requested' => $i->qty_requested,
                                'approved'  => $i->qty_approved,
                            ])->values();
                        @endphp
                        <td class="px-4 py-1.5 align-top">
                            <div class="text-xs text-slate-700">
                                {{ \Illuminate\Support\Str::limit($firstName, 24) }}@if ($itemCount > 1) <span class="text-slate-400">+{{ $itemCount - 1 }} lainnya</span>@endif
                            </div>
                            <div class="text-[11px] text-slate-400">{{ $itemCount }} jenis · {{ $totalQty }} unit</div>
                            {{-- Approver & tanggal ditumpuk saat layar kecil --}}
                            <div class="md:hidden mt-1 text-[11px] text-slate-400 flex flex-wrap gap-x-2">
                                <span>{{ $r->approver?->name ?? 'Belum diproses' }}</span>
                                <span>· {{ $r->created_at->format('d M Y H:i') }}</span>
                            </div>
                        </td>
                        <td class="px-4 py-1.5 align-top"><span class="px-2 py-0.5 text-xs rounded {{ $r->status_color }}">{{ $r->status_label }}</span></td>
                        <td class="px-4 py-1.5 text-xs hidden md:table-cell">{{ $r->approver?->name ?? '-' }}</td>
                        <td class="px-4 py-1.5 text-xs text-slate-500 hidden md:table-cell">{{ $r->created_at->format('d M Y H:i') }}</td>
                        <td class="px-4 py-1.5 text-right align-top">
                            <div class="inline-flex items-center gap-1.5">
                                <button type="button"
                                        @click="open(@js($r->reference_number), @js($r->status_label), @js($r->status), @js($detailItems))"
                                        class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-medium rounded-lg bg-slate-100 text-slate-700 border border-slate-200 hover:bg-slate-200">
                                    <i class="fas fa-eye"></i> Detail
                                </button>
                                @if ($r->status === 'pending')
                                <form method="POST" action="{{ route('teknisi.requests.cancel', $r) }}"
                                      onsubmit="return confirm('Batalkan permintaan {{ $r->reference_number }}?');" class="inline">
                                    @csrf @method('DELETE')
                                    <button type="submit"
                                            class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-medium rounded-lg bg-red-50 text-red-600 border border-red-200 hover:bg-red-100">
                                        <i class="fas fa-times"></i> Batal
                                    </button>
                                </form>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center py-8 text-slate-400">Belum ada permintaan.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="p-4">{{ $requests->links() }}</div>

    {{-- Modal detail barang per nomor request --}}
    <div x-show="show" x-cloak @keydown.escape.window="show=false"
         class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4">
        <div class="bg-white rounded-2xl shadow-xl w-full max-w-md" @click.outside="show=false">
            <div class="px-5 py-3 border-b border-slate-100 flex items-center justify-between">
                <div>
                    <h3 class="font-semibold text-slate-800 text-sm">Detail Permintaan Barang</h3>
                    <p class="font-mono text-xs text-slate-500" x-text="ref"></p>
                </div>
                <button type="button" @click="show=false" class="text-slate-400 hover:text-slate-600"><i class="fas fa-times"></i></button>
            </div>
            <div class="p-5 max-h-[60vh] overflow-y-auto">
                <div class="mb-3"><span class="px-2 py-0.5 text-xs rounded bg-slate-100 text-slate-600" x-text="statusLabel"></span></div>
                <table class="w-full text-sm">
                    <thead class="text-[11px] text-slate-400 uppercase border-b border-slate-100">
                        <tr>
                            <th class="text-left py-1.5">Barang</th>
                            <th class="text-right py-1.5 w-20">Diminta</th>
                            <th class="text-right py-1.5 w-20">Disetujui</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <template x-for="(it, idx) in items" :key="idx">
                            <tr>
                                <td class="py-2">
                                    <div class="text-slate-700" x-text="it.name"></div>
                                    <div class="text-[11px] font-mono text-slate-400" x-text="it.code"></div>
                                </td>
                                <td class="py-2 text-right font-semibold" x-text="it.requested"></td>
                                <td class="py-2 text-right"
                                    :class="isApproved ? ((it.approved ?? 0) < it.requested ? 'text-amber-600' : 'text-emerald-600') : 'text-slate-400'"
                                    x-text="isApproved ? (it.approved ?? 0) : '-'"></td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script>
function reqDetail() {
    return {
        show: false, ref: '', statusLabel: '', status: '', items: [],
        get isApproved() { return this.status === 'approved'; },
        open(ref, statusLabel, status, items) {
            this.ref = ref; this.statusLabel = statusLabel; this.status = status;
            this.items = items || []; this.show = true;
        },
    };
}
</script>
@endsection
