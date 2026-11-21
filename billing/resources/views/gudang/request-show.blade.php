@extends('layouts.staff-portal', ['portal' => 'gudang'])
@section('title', 'Detail Permintaan')
@section('header', $request->reference_number)

@section('content')
<div class="grid grid-cols-1 md:grid-cols-3 gap-5">
    <div class="md:col-span-2">
        <div class="bg-white rounded-xl border border-slate-200 p-5">
            <div class="mb-4 flex items-center justify-between">
                <div>
                    <div class="text-xs text-slate-500">No. Request</div>
                    <div class="font-bold text-lg">{{ $request->reference_number }}</div>
                </div>
                <span class="px-2 py-0.5 text-xs rounded {{ $request->status_color }}">{{ $request->status_label }}</span>
            </div>

            @if ($request->status === 'pending')
                @php $cParam = request()->query('c') === 'b' ? '?c=b' : ''; @endphp
                <form method="POST" action="{{ route('gudang.requests.approve', $request->id) . $cParam }}" id="formApprove" x-data="approveForm()">
                    @csrf
                    <table class="w-full text-xs whitespace-nowrap mb-3">
                        <thead class="bg-slate-50 text-[10px] uppercase text-slate-500">
                            <tr>
                                <th class="text-left px-3 py-1">Barang</th>
                                <th class="text-right px-3 py-1">Stok</th>
                                <th class="text-right px-3 py-1">Diminta</th>
                                <th class="text-right px-3 py-1 w-24">Disetujui</th>
                            </tr>
                        </thead>
                        <tbody class="">
                            @foreach ($request->items as $line)
                                @php
                                    $isOnt = strtoupper($line->item->category?->name ?? '') === 'ONT';
                                    $maxQty = min($line->qty_requested, $line->item->stock_current);
                                @endphp
                                <tr>
                                    <td class="px-3 py-1">
                                        <div class="font-medium">{{ $line->item->name }}</div>
                                        <div class="text-xs text-slate-500">
                                            {{ $line->item->code }}
                                            @if ($isOnt)
                                                <span class="ml-1 px-1.5 py-0.5 text-[10px] font-semibold rounded bg-indigo-100 text-indigo-700">ONT</span>
                                            @endif
                                        </div>
                                    </td>
                                    <td class="px-3 py-1 text-right">{{ $line->item->stock_current }}</td>
                                    <td class="px-3 py-1 text-right">{{ $line->qty_requested }}</td>
                                    <td class="px-3 py-1">
                                        <input type="number" name="approved[{{ $line->id }}]"
                                               min="0" max="{{ $maxQty }}"
                                               value="{{ $isOnt ? 0 : $maxQty }}"
                                               @if ($isOnt) :value="lines[{{ $line->id }}].selected.length" readonly class="bg-slate-50"
                                               @else @input="if (+$event.target.value > {{ $maxQty }}) $event.target.value = {{ $maxQty }}" @endif
                                               class="w-full border border-slate-300 rounded px-2 py-1 text-sm text-right">
                                    </td>
                                </tr>
                                @if ($isOnt)
                                    <tr class="bg-indigo-50/40">
                                        <td colspan="4" class="px-3 pb-3 pt-1"
                                            x-init="loadSns({{ $line->id }}, {{ $line->item->id }})">

                                            {{-- Header --}}
                                            <div class="flex items-center justify-between mb-2">
                                                <div class="text-xs font-semibold text-indigo-700">
                                                    <i class="fas fa-barcode mr-1"></i> Pilih SN — {{ $line->item->name }}
                                                    <span x-text="'(' + lines[{{ $line->id }}].selected.length + ' dipilih)'"
                                                          class="ml-1 font-normal text-indigo-500"></span>
                                                </div>
                                                <div class="flex items-center gap-3 text-xs">
                                                    <button type="button" @click="selectN({{ $line->id }}, {{ $line->qty_requested }})"
                                                            class="text-indigo-600 hover:underline">Pilih {{ $line->qty_requested }} pertama</button>
                                                    <button type="button" @click="clearSns({{ $line->id }})"
                                                            class="text-slate-500 hover:underline">Kosongkan</button>
                                                </div>
                                            </div>

                                            {{-- Search --}}
                                            <div class="flex items-center gap-2 border border-indigo-200 rounded-lg px-2 py-1.5 bg-white mb-2">
                                                <i class="fas fa-search text-slate-400 text-xs"></i>
                                                <input type="text"
                                                       x-model="lines[{{ $line->id }}].q"
                                                       @keydown.enter.prevent
                                                       placeholder="Cari SN…"
                                                       class="flex-1 text-xs outline-none bg-transparent font-mono placeholder-slate-400">
                                                <button type="button"
                                                        x-show="lines[{{ $line->id }}].q"
                                                        @click="lines[{{ $line->id }}].q = ''"
                                                        class="text-slate-400 hover:text-slate-600 text-xs">&times;</button>
                                            </div>

                                            {{-- Loading --}}
                                            <div x-show="lines[{{ $line->id }}].loading"
                                                 class="py-4 text-center text-xs text-slate-500">
                                                <i class="fas fa-spinner fa-spin mr-1"></i> Memuat SN…
                                            </div>

                                            {{-- Tabel SN --}}
                                            <div x-show="!lines[{{ $line->id }}].loading"
                                                 class="border border-indigo-200 rounded-lg overflow-hidden">
                                                <div class="max-h-56 overflow-y-auto">
                                                    <table class="w-full text-xs">
                                                        <thead class="bg-indigo-100 sticky top-0">
                                                            <tr>
                                                                <th class="w-8 px-2 py-1.5 text-center">
                                                                    <input type="checkbox"
                                                                           class="rounded border-slate-300"
                                                                           @change="$event.target.checked
                                                                               ? lines[{{ $line->id }}].selected = lines[{{ $line->id }}].available.filter(r => String(r.sn).toLowerCase().includes(lines[{{ $line->id }}].q.toLowerCase())).slice(0, {{ $line->qty_requested }}).map(r => r.sn)
                                                                               : clearSns({{ $line->id }})"
                                                                           :checked="lines[{{ $line->id }}].selected.length > 0 && lines[{{ $line->id }}].selected.length === lines[{{ $line->id }}].available.filter(r => String(r.sn).toLowerCase().includes(lines[{{ $line->id }}].q.toLowerCase())).length">
                                                                </th>
                                                                <th class="text-left px-3 py-1.5 text-indigo-700 font-semibold">Serial Number</th>
                                                                <th class="text-left px-3 py-1.5 text-indigo-700 font-semibold">Gudang</th>
                                                            </tr>
                                                        </thead>
                                                        <tbody class="divide-y divide-indigo-100 bg-white">
                                                            <template x-if="lines[{{ $line->id }}].available.filter(r => String(r.sn).toLowerCase().includes(lines[{{ $line->id }}].q.toLowerCase())).length === 0">
                                                                <tr>
                                                                    <td colspan="3" class="px-3 py-4 text-center text-slate-400">
                                                                        Tidak ada SN yang cocok.
                                                                    </td>
                                                                </tr>
                                                            </template>
                                                            <template x-for="row in lines[{{ $line->id }}].available.filter(r => String(r.sn).toLowerCase().includes(lines[{{ $line->id }}].q.toLowerCase()))" :key="row.sn">
                                                                <tr class="cursor-pointer hover:bg-indigo-50 transition-colors"
                                                                    :class="lines[{{ $line->id }}].selected.includes(row.sn) ? 'bg-indigo-50' : ''"
                                                                    @click="toggleSn({{ $line->id }}, row.sn, {{ $line->qty_requested }})">
                                                                    <td class="px-2 py-1.5 text-center">
                                                                        <div class="w-4 h-4 mx-auto rounded border-2 flex items-center justify-center transition-colors"
                                                                             :class="lines[{{ $line->id }}].selected.includes(row.sn) ? 'bg-indigo-600 border-indigo-600' : 'border-slate-300'">
                                                                            <i class="fas fa-check text-white text-[8px]"
                                                                               x-show="lines[{{ $line->id }}].selected.includes(row.sn)"></i>
                                                                        </div>
                                                                    </td>
                                                                    <td class="px-3 py-1.5 font-mono text-slate-800" x-text="row.sn"></td>
                                                                    <td class="px-3 py-1.5 text-slate-500" x-text="row.gudang"></td>
                                                                </tr>
                                                            </template>
                                                        </tbody>
                                                    </table>
                                                </div>
                                                <div class="bg-indigo-50 px-3 py-1.5 border-t border-indigo-200 text-[10px] text-indigo-600"
                                                     x-text="lines[{{ $line->id }}].available.filter(r => String(r.sn).toLowerCase().includes(lines[{{ $line->id }}].q.toLowerCase())).length + ' SN tersedia · ' + lines[{{ $line->id }}].selected.length + ' dipilih'">
                                                </div>
                                            </div>

                                            <input type="hidden" name="sns[{{ $line->id }}]" :value="lines[{{ $line->id }}].selected.join(',')">
                                        </td>
                                    </tr>
                                @endif
                            @endforeach
                        </tbody>
                    </table>

                    <div class="mb-3">
                        <label class="text-xs text-slate-500">Catatan gudang</label>
                        <textarea name="notes" rows="2" class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm"></textarea>
                    </div>

                    <div class="flex gap-2 justify-end">
                        <button type="button" onclick="document.getElementById('formReject').classList.toggle('hidden')"
                                class="px-3 py-2 rounded-lg border border-red-300 text-red-600 text-sm">
                            <i class="fas fa-times"></i> Tolak
                        </button>
                        <button type="submit" class="px-3 py-2 rounded-lg bg-emerald-600 text-white text-sm">
                            <i class="fas fa-check"></i> Setujui &amp; Serahkan
                        </button>
                    </div>
                </form>

                <script>
                    function approveForm() {
                        return {
                            lines: {},
                            initLine(id) {
                                if (!this.lines[id]) this.lines[id] = { available: [], selected: [], loading: false, q: '' };
                            },
                            async loadSns(lineId, itemId) {
                                this.initLine(lineId);
                                this.lines[lineId].loading = true;
                                try {
                                    const res = await fetch(`/gudang/barang/${itemId}/available-sns`, {
                                        headers: { 'Accept': 'application/json' }
                                    });
                                    this.lines[lineId].available = await res.json();
                                } catch (e) {
                                    this.lines[lineId].available = [];
                                }
                                this.lines[lineId].loading = false;
                            },
                            selectN(lineId, n) {
                                const q = (this.lines[lineId]?.q ?? '').toLowerCase();
                                const rows = (this.lines[lineId]?.available ?? []).filter(r => String(r.sn).toLowerCase().includes(q));
                                // Buang SN duplikat lalu batasi maksimal n (sesuai qty diminta).
                                this.lines[lineId].selected = [...new Set(rows.map(r => r.sn))].slice(0, n);
                            },
                            // Toggle SN: hapus jika sudah dipilih, tambah jika belum —
                            // tapi tidak boleh melebihi qty yang diminta (max) & tidak double.
                            toggleSn(lineId, sn, max) {
                                const sel = this.lines[lineId].selected;
                                const i = sel.indexOf(sn);
                                if (i !== -1) { sel.splice(i, 1); return; }
                                if (sel.length >= max) return;   // sudah mencapai batas qty diminta
                                sel.push(sn);
                            },
                            clearSns(lineId) {
                                this.lines[lineId].selected = [];
                            },
                        };
                    }
                </script>

                <form method="POST" action="{{ route('gudang.requests.reject', $request->id) . $cParam }}" id="formReject" class="hidden mt-4 p-4 border border-red-200 rounded-lg bg-red-50">
                    @csrf
                    <div class="mb-2 text-sm font-semibold text-red-700">Tolak Permintaan</div>
                    <textarea name="rejected_reason" rows="2" required placeholder="Alasan penolakan…"
                              class="w-full border border-red-300 rounded-lg px-3 py-2 text-sm bg-white"></textarea>
                    <div class="mt-2 text-right">
                        <button class="px-3 py-2 rounded-lg bg-red-600 text-white text-sm">Konfirmasi Tolak</button>
                    </div>
                </form>
            @else
                <table class="w-full text-xs whitespace-nowrap">
                    <thead class="bg-slate-50 text-[10px] uppercase text-slate-500">
                        <tr>
                            <th class="text-left px-3 py-1">Barang</th>
                            <th class="text-right px-3 py-1">Diminta</th>
                            <th class="text-right px-3 py-1">Disetujui</th>
                        </tr>
                    </thead>
                    <tbody class="">
                        @foreach ($request->items as $line)
                            <tr>
                                <td class="px-3 py-1">{{ $line->item->name }} <span class="text-xs text-slate-500">({{ $line->item->code }})</span></td>
                                <td class="px-3 py-1 text-right">{{ $line->qty_requested }}</td>
                                <td class="px-3 py-1 text-right font-semibold">{{ $line->qty_approved }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>
    </div>

    <div class="bg-white rounded-xl border border-slate-200 p-5 text-sm space-y-3">
        <div>
            <div class="text-xs text-slate-500">Teknisi</div>
            <div class="font-semibold">{{ $request->requester->name }}</div>
            <div class="text-xs text-slate-500">{{ $request->requester->phone ?? '-' }}</div>
        </div>
        <div>
            <div class="text-xs text-slate-500">Dibuat</div>
            <div>{{ $request->created_at->format('d M Y H:i') }}</div>
        </div>
        @if ($request->approver)
            <div>
                <div class="text-xs text-slate-500">{{ $request->status === 'rejected' ? 'Ditolak oleh' : 'Disetujui oleh' }}</div>
                <div>{{ $request->approver->name }}</div>
                <div class="text-xs text-slate-500">{{ ($request->approved_at ?? $request->rejected_at)?->format('d M Y H:i') }}</div>
            </div>
        @endif
        @if ($request->notes)
            <div>
                <div class="text-xs text-slate-500">Catatan Teknisi</div>
                <div class="whitespace-pre-line">{{ $request->notes }}</div>
            </div>
        @endif
        @if ($request->rejected_reason)
            <div class="p-2 rounded bg-red-50 border border-red-200">
                <div class="text-xs text-red-600">Alasan Penolakan</div>
                <div>{{ $request->rejected_reason }}</div>
            </div>
        @endif
    </div>
</div>
@endsection
