@extends('layouts.staff-portal', ['portal' => 'teknisi'])
@section('title', 'Penyerahan Barang')
@section('header', 'Penyerahan Barang ke Gudang')

@php
    $kindMeta = [
        'return'  => ['label' => 'Kembalikan', 'class' => 'bg-emerald-100 text-emerald-700', 'icon' => 'fa-rotate-left'],
        'check'   => ['label' => 'Perlu Cek',  'class' => 'bg-amber-100 text-amber-700',    'icon' => 'fa-magnifying-glass'],
        'damaged' => ['label' => 'Rusak',      'class' => 'bg-red-100 text-red-700',        'icon' => 'fa-triangle-exclamation'],
    ];
@endphp

@section('content')
<div class="bg-white rounded-xl border border-gray-200 shadow-sm" x-data="submissionForm()">
    <div class="px-5 py-3 border-b border-gray-200 flex items-center justify-between flex-wrap gap-2">
        <div>
            <h2 class="font-semibold">Riwayat Penyerahan</h2>
            <p class="text-xs text-gray-500 mt-0.5">{{ $submissions->total() }} penyerahan tercatat.</p>
        </div>
        <button type="button" @click="open = true"
           class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-blue-600 text-white text-xs font-medium rounded-lg hover:bg-blue-700 transition-colors">
            <i class="fas fa-plus"></i> Tambah Penyerahan
        </button>
    </div>

    <form method="GET" class="p-4 border-b border-gray-200 flex flex-wrap gap-2">
        <input type="text" name="q" value="{{ request('q') }}" placeholder="Cari ref / barang / SN…"
               class="border border-gray-300 rounded-lg px-3 py-1.5 text-sm flex-1 min-w-[240px]">
        <select name="kind" class="border border-gray-300 rounded-lg px-3 py-1.5 text-sm">
            <option value="">— Semua Jenis —</option>
            <option value="return"  @selected(request('kind')==='return')>Kembalikan</option>
            <option value="check"   @selected(request('kind')==='check')>Perlu Cek</option>
            <option value="damaged" @selected(request('kind')==='damaged')>Rusak</option>
        </select>
        <button class="px-3 py-1.5 rounded-lg bg-gray-700 text-white text-sm hover:bg-gray-800">Filter</button>
        @if (request()->hasAny(['q','kind']))
            <a href="{{ route('teknisi.submissions') }}" class="px-3 py-1.5 rounded-lg border border-gray-300 text-sm hover:bg-gray-50">Reset</a>
        @endif
    </form>

    <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                <tr>
                    <th class="text-left px-4 py-1 hidden lg:table-cell">Tanggal</th>
                    <th class="text-left px-4 py-1 hidden md:table-cell">Ref</th>
                    <th class="text-left px-4 py-1">Barang</th>
                    <th class="text-right px-4 py-1">Qty</th>
                    <th class="text-left px-4 py-1 hidden lg:table-cell">SN</th>
                    <th class="text-left px-4 py-1 hidden md:table-cell">Jenis</th>
                    <th class="text-left px-4 py-1 hidden lg:table-cell">Catatan</th>
                    <th class="text-center px-4 py-1">Status</th>
                    <th class="text-left px-4 py-1 hidden lg:table-cell">Approver</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse ($submissions as $t)
                    @php
                        $kind = $t->type === 'in' ? 'return' : $t->type;
                        $meta = $kindMeta[$kind];

                        if ($t->rejected_at) {
                            $statusLabel = 'Ditolak';
                            $statusClass = 'bg-red-100 text-red-700';
                        } elseif ($t->returned_at) {
                            $statusLabel = 'Selesai';
                            $statusClass = 'bg-emerald-100 text-emerald-700';
                        } elseif ($t->approved_at) {
                            $statusLabel = $kind === 'return' ? 'Diterima Gudang' : 'Disetujui';
                            $statusClass = 'bg-blue-100 text-blue-700';
                        } else {
                            $statusLabel = 'Menunggu Approval';
                            $statusClass = 'bg-slate-100 text-slate-700';
                        }
                    @endphp
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-1.5 text-xs text-gray-500 whitespace-nowrap hidden lg:table-cell">{{ $t->created_at->format('d M Y H:i') }}</td>
                        <td class="px-4 py-1.5 font-mono text-xs hidden md:table-cell">{{ $t->reference_number }}</td>
                        <td class="px-4 py-1.5 align-top">
                            <div class="text-xs font-medium text-gray-800">{{ $t->item->name ?? '-' }}</div>
                            <div class="text-[11px] text-gray-500 font-mono">{{ $t->item->code ?? '' }}</div>
                            {{-- Info sekunder ditumpuk saat layar kecil --}}
                            <div class="md:hidden mt-1 space-y-1">
                                <div class="flex items-center gap-2 flex-wrap">
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 text-[11px] rounded {{ $meta['class'] }}">
                                        <i class="fas {{ $meta['icon'] }}"></i> {{ $meta['label'] }}
                                    </span>
                                    <span class="text-[11px] text-gray-400 font-mono">{{ $t->reference_number }}</span>
                                </div>
                                @if ($t->sn)
                                    <div class="text-[11px] text-gray-500 font-mono truncate" title="{{ $t->sn }}">SN: {{ $t->sn }}</div>
                                @endif
                                <div class="text-[11px] text-gray-400">{{ $t->created_at->format('d M Y H:i') }}</div>
                            </div>
                        </td>
                        <td class="px-4 py-1.5 text-right font-semibold align-top md:align-middle">{{ $t->quantity }}</td>
                        <td class="px-4 py-1.5 font-mono text-[11px] max-w-[200px] truncate hidden lg:table-cell" title="{{ $t->sn }}">{{ $t->sn ?: '—' }}</td>
                        <td class="px-4 py-1.5 hidden md:table-cell">
                            <span class="inline-flex items-center gap-1 px-2 py-0.5 text-xs rounded {{ $meta['class'] }}">
                                <i class="fas {{ $meta['icon'] }}"></i> {{ $meta['label'] }}
                            </span>
                        </td>
                        <td class="px-4 py-1.5 text-xs align-top hidden lg:table-cell">
                            @php
                                $destLoc = null; $userNotes = $t->notes;
                                if (preg_match('/\[Tujuan Gudang:\s*(.+?)\](.*)$/us', (string) $t->notes, $m)) {
                                    $destLoc = trim($m[1]);
                                    $userNotes = trim($m[2]);
                                }
                                $relatedCustomer = null;
                                if (preg_match('/Ref tiket:\s*(TKT-[\w-]+)/i', (string) $t->notes, $mr)) {
                                    $relatedCustomer = $customerByTicket[$mr[1]]?->customer ?? null;
                                }
                            @endphp
                            @if ($relatedCustomer)
                                <div class="flex items-center gap-1 mb-0.5">
                                    <i class="fas fa-user text-blue-500"></i>
                                    <span class="font-medium text-blue-700">{{ $relatedCustomer->name }}</span>
                                    @if ($relatedCustomer->customer_id)
                                        <span class="text-gray-400">({{ $relatedCustomer->customer_id }})</span>
                                    @endif
                                </div>
                            @endif
                            @if ($destLoc)
                                <div class="text-[11px] text-emerald-700 mb-0.5"><i class="fas fa-warehouse"></i> {{ $destLoc }}</div>
                            @endif
                            {{ $userNotes ?: '-' }}
                            @if ($t->rejected_at && $t->rejected_reason)
                                <div class="text-[11px] text-red-600 mt-1"><i class="fas fa-comment-dots"></i> {{ $t->rejected_reason }}</div>
                            @endif
                        </td>
                        <td class="px-4 py-1.5 text-center align-top md:align-middle">
                            <span class="inline-block px-2 py-0.5 text-xs rounded {{ $statusClass }}">{{ $statusLabel }}</span>
                        </td>
                        <td class="px-4 py-1.5 text-xs text-gray-500 hidden lg:table-cell">
                            {{ $t->approver?->name ?? '—' }}
                            @if ($t->approved_at)
                                <div class="text-[11px] text-gray-400">{{ $t->approved_at->format('d M Y H:i') }}</div>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="text-center py-8 text-gray-400">Belum ada penyerahan.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="p-4 border-t border-gray-200">{{ $submissions->links() }}</div>

    {{-- Modal Tambah Penyerahan --}}
    <div x-show="open" x-cloak
         class="fixed inset-0 z-50 bg-black/60 flex items-center justify-center p-4"
         @click.self="open = false">
        <div class="bg-white rounded-2xl w-full max-w-md shadow-2xl overflow-hidden max-h-[90vh] flex flex-col" @click.stop>
            <div class="flex items-center justify-between px-5 py-3.5 border-b border-gray-100 shrink-0">
                <h3 class="font-semibold text-sm text-gray-800">
                    <i class="fas fa-truck-arrow-right mr-2 text-blue-600"></i>Tambah Penyerahan ke Gudang
                </h3>
                <button type="button" @click="open = false" class="text-gray-400 hover:text-gray-700">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <form method="POST" :action="formAction" class="px-5 py-4 space-y-3 overflow-y-auto">
                @csrf
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Barang yang Diserahkan <span class="text-red-500">*</span></label>
                    <select required x-model="itemId" @change="onItemChange($event.target)"
                            class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                        <option value="">— Pilih dari stok Anda —</option>
                        @foreach ($holdings as $h)
                        <option value="{{ $h->item->id }}"
                                data-category="{{ strtoupper($h->item->category?->name ?? '') }}"
                                data-max="{{ $h->qty }}">
                            {{ $h->item->name }} ({{ $h->item->code }}) · pegang {{ $h->qty }}
                        </option>
                        @endforeach
                    </select>
                    @if ($holdings->isEmpty())
                    <p class="text-xs text-amber-600 mt-1">
                        <i class="fas fa-circle-exclamation"></i> Anda belum memegang barang apa pun.
                    </p>
                    @endif
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Jenis Penyerahan <span class="text-red-500">*</span></label>
                    <select name="kind" x-model="kind" required class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                        <option value="return">Kembalikan ke Gudang</option>
                        <option value="damaged">Rusak</option>
                        <option value="check">Perlu Dicek</option>
                    </select>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Jumlah <span class="text-red-500">*</span></label>
                    <input type="number" name="qty" x-model="qty" :max="max" :readonly="isOnt" min="1" required
                           class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                    <p x-show="isOnt" class="text-[11px] text-gray-400 mt-0.5" x-cloak>Qty dihitung otomatis dari SN yang dipilih.</p>
                </div>

                <div x-show="isOnt" x-cloak>
                    <label class="block text-sm font-medium text-gray-700 mb-1">
                        SN ONT <span class="text-red-500">*</span>
                        <span x-text="selectedSns.length > 0 ? '(' + selectedSns.length + ' dipilih)' : ''" class="text-xs text-blue-600"></span>
                    </label>
                    <div class="border border-gray-300 rounded-lg p-2 max-h-40 overflow-y-auto bg-white">
                        <template x-for="sn in availableSns" :key="sn">
                            <label class="flex items-center gap-2 px-1 py-0.5 text-xs cursor-pointer hover:bg-gray-50 rounded">
                                <input type="checkbox" :value="sn" x-model="selectedSns" @change="qty = selectedSns.length">
                                <span class="font-mono" x-text="sn"></span>
                            </label>
                        </template>
                        <div x-show="!availableSns.length" class="text-[11px] text-gray-400 py-1 text-center">Tidak ada SN dipegang.</div>
                    </div>
                    <input type="hidden" name="sn" :value="selectedSns.join(',')">
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Catatan</label>
                    <textarea name="notes" rows="2" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm"
                              placeholder="Alasan / keterangan tambahan (opsional)"></textarea>
                </div>

                <div class="flex gap-2 pt-2">
                    <button type="button" @click="open = false"
                            class="flex-1 px-4 py-2 border border-gray-300 text-gray-700 text-sm rounded-lg hover:bg-gray-50">
                        Batal
                    </button>
                    <button type="submit" :disabled="!itemId"
                            class="flex-1 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-lg hover:bg-blue-700 disabled:opacity-50 disabled:cursor-not-allowed">
                        <i class="fas fa-paper-plane mr-1"></i> Serahkan
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

@push('scripts')
<script>
function submissionForm() {
    const submitUrlTemplate = @json(route('teknisi.my-items.submit', ['item' => '__ID__']));
    return {
        open: false,
        itemId: '',
        isOnt: false,
        max: 999,
        qty: 1,
        kind: 'return',
        availableSns: [],
        selectedSns: [],
        get formAction() {
            return this.itemId ? submitUrlTemplate.replace('__ID__', this.itemId) : '#';
        },
        async onItemChange(el) {
            const opt = el.options[el.selectedIndex];
            const cat = opt?.dataset?.category ?? '';
            this.isOnt = cat === 'ONT';
            this.max   = parseInt(opt?.dataset?.max ?? '0') || 1;
            this.qty   = 1;
            this.selectedSns = [];
            this.availableSns = [];
            if (this.isOnt && this.itemId) {
                try {
                    const res = await fetch(`/teknisi/stok-saya/${this.itemId}/held-sns`, { headers: { 'Accept': 'application/json' } });
                    this.availableSns = await res.json();
                } catch (e) {}
            }
        },
    };
}
</script>
{{-- Dropdown "Barang yang Diserahkan" jadi bisa dicari (enhancer menjaga x-model/@change). --}}
@include('partials.searchable-select')
@endpush
@endsection
