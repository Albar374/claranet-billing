@extends('layouts.staff-portal', ['portal' => 'gudang'])
@section('title', 'Stok Opname')
@section('header', 'Stok Opname')

@section('content')
<div class="space-y-4" x-data="opnameForm()">

    {{-- Filter barang yang akan dihitung --}}
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm">
        <div class="px-5 py-3 border-b border-gray-100 flex items-center justify-between flex-wrap gap-2">
            <div>
                <h2 class="font-semibold flex items-center gap-2"><i class="fas fa-clipboard-check text-blue-600"></i> Hitung Stok Fisik</h2>
                <p class="text-xs text-gray-500 mt-0.5">Isi jumlah fisik hasil hitung. Barang ONT dihitung per Serial Number.</p>
            </div>
            <a href="{{ route('gudang.opname.history') }}" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-gray-300 text-sm text-gray-700 hover:bg-gray-50">
                <i class="fas fa-clock-rotate-left"></i> Riwayat Opname
            </a>
        </div>
        <form method="GET" class="p-4 flex flex-wrap items-end gap-2">
            <div class="flex-1 min-w-[200px]">
                <label class="block text-xs text-gray-500 mb-1">Cari barang</label>
                <input type="text" name="q" value="{{ request('q') }}" placeholder="Nama / kode barang…"
                       class="w-full border border-gray-300 rounded-lg px-3 py-1.5 text-sm">
            </div>
            <div>
                <label class="block text-xs text-gray-500 mb-1">Lokasi</label>
                <select name="location" class="border border-gray-300 rounded-lg px-3 py-1.5 text-sm">
                    <option value="">— Semua Lokasi —</option>
                    @foreach ($locations as $loc)
                        <option value="{{ $loc }}" @selected(request('location') === $loc)>{{ $loc }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs text-gray-500 mb-1">Kategori</label>
                <select name="category_id" class="border border-gray-300 rounded-lg px-3 py-1.5 text-sm">
                    <option value="">— Semua Kategori —</option>
                    @foreach ($categories as $c)
                        <option value="{{ $c->id }}" @selected((string) request('category_id') === (string) $c->id)>{{ $c->name }}</option>
                    @endforeach
                </select>
            </div>
            <button class="px-3 py-1.5 rounded-lg bg-gray-700 text-white text-sm hover:bg-gray-800"><i class="fas fa-filter"></i> Tampilkan</button>
            @if (request()->hasAny(['q', 'location', 'category_id']))
                <a href="{{ route('gudang.opname') }}" class="px-3 py-1.5 rounded-lg border border-gray-300 text-sm hover:bg-gray-50">Reset</a>
            @endif
        </form>
    </div>

    {{-- Form opname --}}
    <form method="POST" action="{{ route('gudang.opname.store') }}"
          onsubmit="return confirm('Simpan hasil opname? Stok barang yang berbeda akan disesuaikan.');">
        @csrf
        <input type="hidden" name="location" value="{{ request('location') }}">

        <div class="bg-white rounded-xl border border-gray-200 shadow-sm">
            <div class="px-5 py-3 border-b border-gray-100 flex items-center justify-between flex-wrap gap-2">
                <p class="text-sm text-gray-600">{{ $items->count() }} barang ditampilkan
                    <span class="text-gray-400">— kosongkan yang tidak dihitung.</span>
                </p>
                <button type="submit" class="inline-flex items-center gap-1.5 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-lg hover:bg-blue-700">
                    <i class="fas fa-save"></i> Simpan Opname
                </button>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 text-[10px] uppercase text-gray-500 whitespace-nowrap">
                        <tr>
                            <th class="text-left px-3 py-2">Kode</th>
                            <th class="text-left px-3 py-2">Nama Barang</th>
                            <th class="text-left px-3 py-2">Kategori</th>
                            <th class="text-left px-3 py-2">Lokasi</th>
                            <th class="text-right px-3 py-2">Stok Sistem</th>
                            <th class="text-center px-3 py-2 w-40">Stok Fisik</th>
                            <th class="text-right px-3 py-2 w-24">Selisih</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($items as $it)
                            @php $isOnt = strtoupper($it->category?->name ?? '') === 'ONT'; @endphp
                            <tr class="hover:bg-gray-50 border-t border-gray-50">
                                <td class="px-3 py-1.5 font-mono text-xs whitespace-nowrap">{{ $it->code }}</td>
                                <td class="px-3 py-1.5 font-medium text-gray-800">{{ $it->name }}
                                    @if ($isOnt)<span class="ml-1 text-[10px] px-1.5 py-0.5 rounded bg-indigo-50 text-indigo-600 font-semibold">ONT</span>@endif
                                </td>
                                <td class="px-3 py-1.5 text-xs text-gray-500">{{ $it->category?->name ?? '-' }}</td>
                                <td class="px-3 py-1.5 text-xs text-gray-500">{{ $it->location ?: '-' }}</td>
                                <td class="px-3 py-1.5 text-right font-semibold">{{ number_format($it->stock_current) }} <span class="text-[10px] text-gray-400 font-normal">{{ $it->unit }}</span></td>
                                <td class="px-3 py-1.5 text-center">
                                    @if ($isOnt)
                                        <input type="hidden" name="physical[{{ $it->id }}]" :value="sns[{{ $it->id }}] !== undefined ? sns[{{ $it->id }}].length : ''">
                                        <input type="hidden" name="sn[{{ $it->id }}]" :value="sns[{{ $it->id }}] !== undefined ? sns[{{ $it->id }}].join(',') : ''">
                                        <button type="button" @click="openSn({{ $it->id }}, @js($it->name))"
                                                class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border text-xs font-medium transition-colors"
                                                :class="sns[{{ $it->id }}] !== undefined ? 'border-indigo-300 bg-indigo-50 text-indigo-700' : 'border-gray-300 text-gray-600 hover:bg-gray-50'">
                                            <i class="fas fa-barcode"></i>
                                            <span x-text="sns[{{ $it->id }}] !== undefined ? (sns[{{ $it->id }}].length + ' SN') : 'Pilih SN'"></span>
                                        </button>
                                    @else
                                        <input type="number" name="physical[{{ $it->id }}]" x-model.number="phys[{{ $it->id }}]" min="0" placeholder="—"
                                               class="w-full text-center border border-gray-300 rounded-lg px-2 py-1.5 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                                    @endif
                                </td>
                                <td class="px-3 py-1.5 text-right font-semibold"
                                    :class="{ 'text-gray-300': diff({{ $it->id }}, {{ (int) $it->stock_current }}) === null, 'text-emerald-600': diff({{ $it->id }}, {{ (int) $it->stock_current }}) > 0, 'text-red-600': diff({{ $it->id }}, {{ (int) $it->stock_current }}) < 0, 'text-gray-400': diff({{ $it->id }}, {{ (int) $it->stock_current }}) === 0 }">
                                    <span x-text="fmtDiff({{ $it->id }}, {{ (int) $it->stock_current }})"></span>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="text-center py-8 text-gray-400">Tidak ada barang untuk filter ini.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="px-5 py-3 border-t border-gray-100">
                <label class="block text-xs text-gray-500 mb-1">Catatan (opsional)</label>
                <input type="text" name="note" maxlength="500" value="{{ old('note') }}"
                       placeholder="mis. Opname bulanan gudang pusat"
                       class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
            </div>
        </div>

        {{-- Modal pilih SN (ONT) --}}
        <div x-show="modalOpen" x-cloak @keydown.escape.window="modalOpen = false"
             class="fixed inset-0 z-[60] flex items-center justify-center bg-black/50 p-4" @click.self="modalOpen = false">
            <div class="bg-white rounded-2xl w-full max-w-md shadow-2xl overflow-hidden max-h-[85vh] flex flex-col">
                <div class="flex items-center justify-between px-5 py-3 border-b border-gray-100 shrink-0">
                    <h3 class="font-semibold text-sm text-gray-800"><i class="fas fa-barcode mr-2 text-indigo-600"></i>SN Fisik: <span x-text="modalName"></span></h3>
                    <button type="button" @click="modalOpen = false" class="text-gray-400 hover:text-gray-700"><i class="fas fa-times"></i></button>
                </div>
                <div class="p-4 overflow-y-auto space-y-3">
                    <p class="text-xs text-gray-500">Centang SN yang <b>ada fisiknya</b>. Yang tidak dicentang dianggap hilang. Tambahkan SN baru yang ditemukan di bawah.</p>

                    <div x-show="modalLoading" class="text-center text-sm text-gray-400 py-3"><i class="fas fa-spinner fa-spin"></i> Memuat SN…</div>

                    <template x-if="!modalLoading">
                        <div>
                            <div class="flex items-center justify-between mb-1">
                                <span class="text-xs font-medium text-gray-600">SN terdaftar di sistem (<span x-text="availSns.length"></span>)</span>
                                <div class="text-xs space-x-2">
                                    <button type="button" class="text-blue-600 hover:underline" @click="availSns.forEach(o => checked[o.sn] = true)">Semua ada</button>
                                    <button type="button" class="text-gray-500 hover:underline" @click="availSns.forEach(o => checked[o.sn] = false)">Kosongkan</button>
                                </div>
                            </div>
                            <div class="border border-gray-200 rounded-lg divide-y divide-gray-50 max-h-52 overflow-y-auto">
                                <template x-for="o in availSns" :key="o.sn">
                                    <label class="flex items-center gap-2 px-3 py-2 text-sm hover:bg-gray-50 cursor-pointer">
                                        <input type="checkbox" x-model="checked[o.sn]" class="rounded border-gray-300">
                                        <span class="font-mono text-xs flex-1" x-text="o.sn"></span>
                                        <span class="text-[10px] text-gray-400" x-text="o.gudang"></span>
                                    </label>
                                </template>
                                <p x-show="!availSns.length" class="px-3 py-3 text-xs text-gray-400 italic">Belum ada SN terdaftar di stok.</p>
                            </div>
                        </div>
                    </template>

                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">SN baru ditemukan (opsional)</label>
                        <textarea x-model="extraSns" rows="2" placeholder="Satu SN per baris atau pisah koma"
                                  class="w-full border border-gray-300 rounded-lg px-3 py-2 text-xs font-mono focus:outline-none focus:ring-2 focus:ring-blue-500"></textarea>
                    </div>

                    <div class="text-sm bg-gray-50 border border-gray-100 rounded-lg px-3 py-2">
                        Total stok fisik: <b x-text="modalCount"></b> SN
                    </div>
                </div>
                <div class="px-5 py-3 border-t border-gray-100 flex justify-end gap-2 shrink-0">
                    <button type="button" @click="modalOpen = false" class="px-4 py-2 border border-gray-300 text-gray-700 text-sm rounded-lg hover:bg-gray-50">Batal</button>
                    <button type="button" @click="saveSn()" class="px-4 py-2 bg-indigo-600 text-white text-sm font-medium rounded-lg hover:bg-indigo-700">Terapkan</button>
                </div>
            </div>
        </div>
    </form>

    {{-- Riwayat opname terakhir --}}
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm">
        <div class="px-5 py-3 border-b border-gray-100 flex items-center justify-between">
            <h2 class="font-semibold text-sm">Riwayat Opname Terakhir</h2>
            <a href="{{ route('gudang.opname.history') }}" class="text-xs text-blue-600 hover:underline">Lihat semua</a>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-xs whitespace-nowrap">
                <thead class="bg-gray-50 text-[10px] uppercase text-gray-500">
                    <tr>
                        <th class="text-left px-3 py-2">Kode</th>
                        <th class="text-left px-3 py-2">Tanggal</th>
                        <th class="text-left px-3 py-2">Lokasi</th>
                        <th class="text-right px-3 py-2">Barang Dihitung</th>
                        <th class="text-right px-3 py-2">Disesuaikan</th>
                        <th class="text-left px-3 py-2">Oleh</th>
                        <th class="text-right px-3 py-2 w-20">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($recent as $op)
                        <tr class="hover:bg-gray-50 border-t border-gray-50">
                            <td class="px-3 py-1.5 font-mono">{{ $op->code }}</td>
                            <td class="px-3 py-1.5 text-gray-500">{{ $op->created_at->format('d M Y H:i') }}</td>
                            <td class="px-3 py-1.5 text-gray-500">{{ $op->location ?: 'Semua' }}</td>
                            <td class="px-3 py-1.5 text-right font-semibold">{{ number_format($op->total_items) }}</td>
                            <td class="px-3 py-1.5 text-right">
                                @if ($op->adjusted_items > 0)
                                    <span class="inline-block px-2 py-0.5 rounded bg-amber-100 text-amber-700">{{ $op->adjusted_items }}</span>
                                @else
                                    <span class="text-gray-400">0</span>
                                @endif
                            </td>
                            <td class="px-3 py-1.5 text-gray-500">{{ $op->creator?->name ?? '—' }}</td>
                            <td class="px-3 py-1.5 text-right">
                                <a href="{{ route('gudang.opname.show', $op->id) }}"
                                   class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-blue-50 text-blue-700 border border-blue-200 hover:bg-blue-100">
                                    <i class="fas fa-eye"></i> Detail
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center py-6 text-gray-400">Belum ada riwayat opname.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

@push('scripts')
<script>
function opnameForm() {
    return {
        phys: {},            // itemId -> angka (non-ONT)
        sns: {},             // itemId -> array SN fisik (ONT)
        // modal
        modalOpen: false,
        modalItemId: null,
        modalName: '',
        modalLoading: false,
        availSns: [],
        checked: {},
        extraSns: '',

        physCount(id) {
            if (this.sns[id] !== undefined) return this.sns[id].length;   // ONT
            const p = this.phys[id];
            return (p === '' || p === undefined || p === null) ? null : Number(p);
        },
        diff(id, sys) {
            const c = this.physCount(id);
            return c === null ? null : c - sys;
        },
        fmtDiff(id, sys) {
            const d = this.diff(id, sys);
            if (d === null) return '—';
            return (d > 0 ? '+' : '') + d;
        },

        async openSn(id, name) {
            this.modalItemId = id;
            this.modalName = name;
            this.modalOpen = true;
            this.modalLoading = true;
            this.availSns = [];
            this.checked = {};
            this.extraSns = '';
            try {
                const res = await fetch('/gudang/barang/' + id + '/available-sns', { headers: { 'Accept': 'application/json' } });
                this.availSns = await res.json();
            } catch (e) { this.availSns = []; }

            const prev = this.sns[id];
            const availSet = new Set(this.availSns.map(o => o.sn));
            this.availSns.forEach(o => { this.checked[o.sn] = prev ? prev.includes(o.sn) : true; });
            if (prev) {
                this.extraSns = prev.filter(s => !availSet.has(s)).join('\n');
            }
            this.modalLoading = false;
        },
        parseExtra() {
            return this.extraSns.split(/[\n,]+/).map(s => s.trim()).filter(Boolean);
        },
        get modalCount() {
            const c = this.availSns.filter(o => this.checked[o.sn]).length;
            return c + this.parseExtra().length;
        },
        saveSn() {
            const present = this.availSns.filter(o => this.checked[o.sn]).map(o => o.sn);
            const all = [...new Set([...present, ...this.parseExtra()])];
            this.sns[this.modalItemId] = all;
            this.modalOpen = false;
        },
    };
}
</script>
@endpush
@endsection
