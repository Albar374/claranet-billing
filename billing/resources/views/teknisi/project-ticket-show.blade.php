@extends('layouts.staff-portal', ['portal' => 'teknisi'])
@section('title', 'Detail Project')
@section('header', 'Detail Project')

@section('content')
@php
    $locked = in_array($project->status, ['done', 'closed', 'cancelled'], true);
    $itemCount  = $project->items->count();
    $photoCount = $project->photoCount();
    $canFinish  = !$locked && $itemCount >= 1 && $photoCount >= 1;
@endphp
<div class="space-y-4 max-w-3xl">
    <a href="{{ route('teknisi.project-tickets.index') }}" class="inline-flex items-center gap-1 text-sm text-slate-500 hover:text-slate-700">
        <i class="fas fa-arrow-left"></i> Kembali
    </a>

    @if(session('success'))
    <div class="bg-emerald-50 border border-emerald-200 text-emerald-700 text-sm px-4 py-3 rounded-xl flex items-center gap-2">
        <i class="fas fa-circle-check"></i> {{ session('success') }}
    </div>
    @endif
    @if(session('error'))
    <div class="bg-red-50 border border-red-200 text-red-700 text-sm px-4 py-3 rounded-xl flex items-center gap-2">
        <i class="fas fa-circle-exclamation"></i> {{ session('error') }}
    </div>
    @endif

    {{-- Detail --}}
    <div class="bg-white rounded-xl border border-slate-200 p-5 space-y-3">
        <div class="flex items-center gap-2 flex-wrap">
            <h2 class="text-lg font-bold text-slate-800">{{ $project->name }}</h2>
            <span class="px-2 py-0.5 text-xs rounded {{ $project->type === 'odp' ? 'bg-indigo-100 text-indigo-700' : ($project->type === 'odc' ? 'bg-cyan-100 text-cyan-700' : 'bg-slate-100 text-slate-600') }}">{{ $project->type_label }}</span>
            <span class="px-2 py-0.5 text-xs rounded {{ $project->status_color }}">{{ $project->status_label }}</span>
            <span class="px-2 py-0.5 text-xs rounded {{ $project->priority_color }}">{{ $project->priority_label }}</span>
        </div>
        <p class="font-mono text-xs text-slate-500">{{ $project->project_number }}</p>
        <dl class="grid grid-cols-1 sm:grid-cols-2 gap-x-6 gap-y-2 text-sm">
            <div><dt class="text-slate-400 text-xs">Lokasi</dt><dd class="text-slate-800">{{ $project->location ?: '—' }}</dd></div>
            <div><dt class="text-slate-400 text-xs">Jenis</dt><dd class="text-slate-800">{{ $project->type_label }}</dd></div>
            <div><dt class="text-slate-400 text-xs">Waktu Mulai</dt><dd class="text-slate-800">{{ $project->start_date?->format('d M Y H:i') ?: '—' }}</dd></div>
            <div><dt class="text-slate-400 text-xs">Waktu Selesai</dt><dd class="text-slate-800">{{ $project->target_date?->format('d M Y H:i') ?: '—' }}</dd></div>
        </dl>
        @if($project->description)
        <div><dt class="text-slate-400 text-xs mb-1">Deskripsi</dt><dd class="text-sm text-slate-700 whitespace-pre-line">{{ $project->description }}</dd></div>
        @endif
        @if($project->latitude && $project->longitude)
        <div>
            <dt class="text-slate-400 text-xs mb-1">Peta Lokasi</dt>
            <div id="proj-map" class="w-full rounded-lg border border-slate-200" style="height:200px"></div>
            <a href="https://www.google.com/maps?q={{ $project->latitude }},{{ $project->longitude }}" target="_blank"
               class="inline-flex items-center gap-1 mt-2 text-xs text-emerald-600 hover:underline"><i class="fas fa-external-link-alt"></i> Buka di Google Maps</a>
        </div>
        @endif
    </div>

    {{-- Penyelesaian project (teknisi) --}}
    @if(!in_array($project->status, ['closed', 'cancelled'], true))
    <div class="bg-white rounded-xl border border-slate-200 p-5">
        <h3 class="font-semibold text-slate-800 text-sm mb-2"><i class="fas fa-flag-checkered mr-2 text-emerald-500"></i>Selesaikan Project</h3>
        @if($project->status === 'done')
            <p class="text-sm text-emerald-600"><i class="fas fa-circle-check mr-1"></i>Project sudah <strong>Selesai</strong>. Menunggu admin untuk menutup (close) tiket.</p>
        @else
            <p class="text-xs text-slate-500 mb-3">Syarat selesai: minimal <strong>1 barang</strong> diinput &amp; minimal <strong>1 foto</strong>.</p>
            <div class="flex items-center gap-4 text-sm mb-3">
                <span class="inline-flex items-center gap-1 {{ $itemCount >= 1 ? 'text-emerald-600' : 'text-red-500' }}">
                    <i class="fas {{ $itemCount >= 1 ? 'fa-circle-check' : 'fa-circle-xmark' }}"></i> Barang: {{ $itemCount }}
                </span>
                <span class="inline-flex items-center gap-1 {{ $photoCount >= 1 ? 'text-emerald-600' : 'text-red-500' }}">
                    <i class="fas {{ $photoCount >= 1 ? 'fa-circle-check' : 'fa-circle-xmark' }}"></i> Foto: {{ $photoCount }}
                </span>
            </div>
            <form method="POST" action="{{ route('teknisi.project-tickets.complete', $project) }}"
                  onsubmit="return confirm('Selesaikan project {{ $project->project_number }}? Pastikan barang & foto sudah benar.');">
                @csrf
                <button type="submit" {{ $canFinish ? '' : 'disabled' }}
                        class="inline-flex items-center gap-2 px-4 py-2 rounded-lg text-sm font-medium text-white {{ $canFinish ? 'bg-emerald-600 hover:bg-emerald-700' : 'bg-slate-300 cursor-not-allowed' }}">
                    <i class="fas fa-flag-checkered"></i> Selesaikan Project
                </button>
                @unless($canFinish)
                <p class="text-xs text-red-500 mt-2">Lengkapi minimal 1 barang &amp; 1 foto dulu untuk mengaktifkan tombol.</p>
                @endunless
            </form>
        @endif
    </div>
    @endif

    {{-- Rencana barang (dari admin) --}}
    @if($project->plannedItems->count())
    <div class="bg-white rounded-xl border border-slate-200 overflow-hidden">
        <div class="px-5 py-3 border-b border-slate-100">
            <h3 class="font-semibold text-slate-800 text-sm"><i class="fas fa-list-check mr-2 text-amber-500"></i>Rencana Barang (Kebutuhan)</h3>
        </div>
        <table class="w-full text-sm">
            <tbody class="divide-y divide-slate-100">
                @foreach($project->plannedItems as $pi)
                <tr>
                    <td class="px-4 py-1.5">
                        <span class="text-slate-800">{{ $pi->item?->name ?? '—' }}</span>
                        <span class="text-[11px] font-mono text-slate-400">{{ $pi->item?->code }}</span>
                        @if($pi->sn)<span class="block text-[11px] font-mono text-slate-500">SN: {{ $pi->sn }}</span>@endif
                    </td>
                    <td class="px-4 py-1.5 text-right font-semibold w-16">@if($pi->length_m){{ rtrim(rtrim(number_format($pi->length_m, 2), '0'), '.') }} m @else {{ $pi->qty }} @endif</td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @endif

    {{-- Foto Project — 5 slot terpisah, tiap slot bisa Kamera / Upload dari perangkat --}}
    <div class="bg-white rounded-xl border border-slate-200 p-5">
        <h3 class="font-semibold text-slate-800 text-sm mb-3"><i class="fas fa-images mr-2 text-purple-500"></i>Foto Project <span class="text-xs text-slate-400 font-normal">(maks 5, opsional)</span></h3>
        @php $photos = $project->photoUrls(); @endphp
        <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-5 gap-3">
            @for($i = 1; $i <= 5; $i++)
                @php $slot = 'photo_' . $i; $url = $photos[$slot] ?? null; @endphp
                <div class="border border-slate-200 rounded-lg p-2 flex flex-col">
                    <p class="text-[11px] text-slate-400 mb-1.5 text-center">Foto {{ $i }}</p>
                    @if($url)
                        <div class="relative aspect-square rounded-md overflow-hidden border border-slate-100">
                            <a href="{{ $url }}" target="_blank"><img src="{{ $url }}" alt="Foto {{ $i }}" class="w-full h-full object-cover"></a>
                            @unless($locked)
                            <form method="POST" action="{{ route('teknisi.project-tickets.photos.delete', [$project, $slot]) }}"
                                  onsubmit="return confirm('Hapus foto ini?');" class="absolute top-1 right-1">
                                @csrf @method('DELETE')
                                <button type="submit" class="w-6 h-6 rounded-full bg-black/50 text-white text-xs hover:bg-red-600" title="Hapus foto"><i class="fas fa-times"></i></button>
                            </form>
                            @endunless
                        </div>
                    @else
                        <div class="aspect-square rounded-md border border-dashed border-slate-200 bg-slate-50 flex items-center justify-center text-slate-300">
                            <i class="fas fa-image text-2xl"></i>
                        </div>
                        @unless($locked)
                        <form method="POST" action="{{ route('teknisi.project-tickets.photos', $project) }}" enctype="multipart/form-data" class="mt-2">
                            @csrf
                            <input type="hidden" name="slot" value="{{ $slot }}">
                            <input type="file" name="photo" accept="image/*" id="pf-{{ $i }}" class="hidden" onchange="if(this.files.length) this.form.submit()">
                            <div class="flex gap-1.5">
                                <button type="button" onclick="pickProjectPhoto({{ $i }}, true)"
                                        class="flex-1 px-2 py-1.5 rounded-md bg-purple-50 text-purple-600 text-[11px] font-medium hover:bg-purple-100"><i class="fas fa-camera"></i> Kamera</button>
                                <button type="button" onclick="pickProjectPhoto({{ $i }}, false)"
                                        class="flex-1 px-2 py-1.5 rounded-md bg-emerald-50 text-emerald-600 text-[11px] font-medium hover:bg-emerald-100"><i class="fas fa-upload"></i> Upload</button>
                            </div>
                        </form>
                        @endunless
                    @endif
                </div>
            @endfor
        </div>
        @if($locked)
        <p class="text-xs text-slate-400 mt-2">Project sudah {{ $project->status_label }} — foto tidak bisa diubah/dihapus.</p>
        @endif
    </div>

    {{-- Input barang dari stok saya --}}
    <div class="bg-white rounded-xl border border-slate-200 p-5">
        <h3 class="font-semibold text-slate-800 text-sm mb-3"><i class="fas fa-boxes-packing mr-2 text-emerald-500"></i>Input Barang dari Stok Saya</h3>
        @if($locked)
            <p class="text-sm text-slate-400">Project sudah {{ $project->status_label }} — input barang dinonaktifkan.</p>
        @elseif($holdings->isEmpty())
            <p class="text-sm text-slate-400">Anda belum memegang barang apa pun. Ajukan <a href="{{ route('teknisi.requests.create') }}" class="text-emerald-600 underline">Permintaan Barang</a> dulu.</p>
        @else
        <form method="POST" action="{{ route('teknisi.project-tickets.items', $project) }}">
            @csrf
            <div class="overflow-x-auto">
                <table class="w-full text-sm" id="tblItems" style="table-layout:fixed">
                    <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                        <tr>
                            <th class="text-left px-2 py-1">Barang (stok saya)</th>
                            <th class="text-left px-2 py-1 w-16">Qty</th>
                            <th class="text-left px-2 py-1 w-40">SN (ONT, pisah koma)</th>
                            <th class="w-8"></th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
            <button type="button" id="btnAdd" class="mt-2 text-xs text-emerald-600 hover:underline"><i class="fas fa-plus"></i> Tambah Baris</button>

            <div class="mt-4">
                <label class="block text-sm font-medium mb-1">Catatan (opsional)</label>
                <textarea name="notes" rows="2" class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm">{{ old('notes') }}</textarea>
            </div>
            <div class="mt-4 flex justify-end">
                <button type="submit" class="px-4 py-2 rounded-lg bg-emerald-600 text-white text-sm">Simpan Barang</button>
            </div>
        </form>
        @endif
    </div>

    {{-- Barang yang sudah dipakai --}}
    <div class="bg-white rounded-xl border border-slate-200 overflow-hidden">
        <div class="px-5 py-3 border-b border-slate-100 flex items-center justify-between">
            <h3 class="font-semibold text-slate-800 text-sm">Barang Terpakai</h3>
            <span class="text-xs text-slate-400">{{ $project->items->count() }} item · {{ $project->items->sum('quantity') }} unit</span>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                    <tr>
                        <th class="text-left px-4 py-1.5">Barang</th>
                        <th class="text-left px-4 py-1.5">SN</th>
                        <th class="text-right px-4 py-1.5 w-14">Qty</th>
                        <th class="text-right px-4 py-1.5 w-16"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($project->items as $trx)
                    <tr>
                        <td class="px-4 py-1.5">
                            <div class="text-slate-800">{{ $trx->item?->name ?? '—' }}</div>
                            <div class="text-[11px] font-mono text-slate-400">{{ $trx->creator?->name }}</div>
                        </td>
                        <td class="px-4 py-1.5 text-xs font-mono text-slate-600">{{ $trx->sn ?: '—' }}</td>
                        <td class="px-4 py-1.5 text-right font-semibold">{{ $trx->quantity }}</td>
                        <td class="px-4 py-1.5 text-right">
                            @if(!$locked && (int)$trx->created_by === (int)auth()->id())
                            <form method="POST" action="{{ route('teknisi.project-tickets.items.delete', [$project, $trx]) }}"
                                  onsubmit="return confirm('Kembalikan barang ini ke stok Anda?');" class="inline">
                                @csrf @method('DELETE')
                                <button type="submit" class="text-red-500 hover:text-red-700" title="Kembalikan ke stok"><i class="fas fa-rotate-left"></i></button>
                            </form>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="4" class="text-center py-8 text-slate-400">Belum ada barang diinput.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

@unless($locked || $holdings->isEmpty())
<template id="rowTpl">
    <tr class="row-item border-b border-slate-100">
        <td class="p-2">
            <select name="items[__i__][id]" class="w-full border border-slate-300 rounded-lg px-2 py-1.5 text-sm" required>
                <option value="">— Pilih Barang —</option>
                @foreach($holdings as $h)
                    <option value="{{ $h->item->id }}">{{ $h->item->name }} ({{ $h->item->code }}) · stok: {{ $h->qty }}</option>
                @endforeach
            </select>
        </td>
        <td class="p-2"><input type="number" name="items[__i__][qty]" min="1" value="1" class="w-full border border-slate-300 rounded-lg px-2 py-1.5 text-sm" required></td>
        <td class="p-2"><input type="text" name="items[__i__][sn]" placeholder="SN1,SN2" class="w-full border border-slate-300 rounded-lg px-2 py-1.5 text-sm"></td>
        <td class="p-2 text-center"><button type="button" class="btn-remove text-red-500 hover:text-red-700"><i class="fas fa-trash"></i></button></td>
    </tr>
</template>
<script>
    let idx = 0;
    const tbody = document.querySelector('#tblItems tbody');
    function addRow() {
        const html = document.getElementById('rowTpl').innerHTML.replace(/__i__/g, idx++);
        tbody.insertAdjacentHTML('beforeend', html);
        if (window.enhanceSelects) window.enhanceSelects(tbody.lastElementChild);
    }
    document.getElementById('btnAdd').addEventListener('click', addRow);
    tbody.addEventListener('click', e => {
        if (e.target.closest('.btn-remove')) e.target.closest('.row-item').remove();
    });
    addRow(); // baris pertama
</script>
@include('partials.searchable-select')
@endunless

@if($project->latitude && $project->longitude)
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"/>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const lat = {{ $project->latitude }}, lng = {{ $project->longitude }};
    const m = L.map('proj-map').setView([lat, lng], 16);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '© OpenStreetMap' }).addTo(m);
    L.marker([lat, lng]).addTo(m);
    setTimeout(() => m.invalidateSize(), 200);
});
</script>
@endif

<script>
// Foto Project: pilih sumber gambar per slot — Kamera (capture) atau Upload dari perangkat.
function pickProjectPhoto(i, camera) {
    const inp = document.getElementById('pf-' + i);
    if (!inp) return;
    if (camera) inp.setAttribute('capture', 'environment'); else inp.removeAttribute('capture');
    inp.click();
}
</script>
@endsection
