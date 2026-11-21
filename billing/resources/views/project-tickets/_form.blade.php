{{-- Field form Tiket Project — dipakai halaman Buat & Edit.
     Butuh: $technicians (Collection), $items (Collection), $project (nullable). --}}
@php
    use Illuminate\Support\Js;
    $assigned    = isset($project) ? $project->technicians->pluck('id')->all() : [];
    $techOptions = $technicians->map(fn($t) => ['id' => (int) $t->id, 'name' => $t->name])->values();
    $plannedOld  = old('items');
    if ($plannedOld === null && isset($project)) {
        $plannedOld = $project->plannedItems->map(fn($pi) => ['id' => $pi->inventory_item_id, 'qty' => $pi->qty, 'length_m' => $pi->length_m, 'sn' => $pi->sn])->values()->all();
    }
    $plannedOld = $plannedOld ?: [];
@endphp

<div class="space-y-6">
    {{-- Info utama --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-6 space-y-4">
        <h3 class="text-base font-semibold text-gray-800 flex items-center gap-2"><i class="fas fa-diagram-project text-blue-500"></i> Informasi Project</h3>
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
            <div class="md:col-span-2">
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Nama Project <span class="text-red-500">*</span></label>
                <input type="text" name="name" value="{{ old('name', $project->name ?? '') }}" required maxlength="200"
                       class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>
            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Jenis <span class="text-red-500">*</span></label>
                <select name="type" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white focus:outline-none focus:ring-2 focus:ring-blue-500">
                    @foreach(['umum' => 'Umum', 'odp' => 'ODP', 'odc' => 'ODC', 'fo_cut' => 'FO CUT'] as $val => $lbl)
                    <option value="{{ $val }}" {{ old('type', $project->type ?? 'umum') === $val ? 'selected' : '' }}>{{ $lbl }}</option>
                    @endforeach
                </select>
            </div>
        </div>
        <div class="grid grid-cols-2 gap-4">
            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Prioritas</label>
                <select name="priority" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white focus:outline-none focus:ring-2 focus:ring-blue-500">
                    @foreach(['low' => 'Rendah', 'medium' => 'Sedang', 'high' => 'Tinggi', 'critical' => 'Kritis'] as $val => $lbl)
                    <option value="{{ $val }}" {{ old('priority', $project->priority ?? 'medium') === $val ? 'selected' : '' }}>{{ $lbl }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Status</label>
                <select name="status" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white focus:outline-none focus:ring-2 focus:ring-blue-500">
                    @foreach(['open' => 'Terbuka', 'in_progress' => 'Dikerjakan', 'done' => 'Selesai', 'cancelled' => 'Dibatalkan'] as $val => $lbl)
                    <option value="{{ $val }}" {{ old('status', $project->status ?? 'open') === $val ? 'selected' : '' }}>{{ $lbl }}</option>
                    @endforeach
                </select>
            </div>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Waktu Mulai</label>
                <input type="datetime-local" name="start_date" value="{{ old('start_date', isset($project) && $project?->start_date ? $project->start_date->format('Y-m-d\TH:i') : '') }}"
                       class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>
            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Waktu Selesai</label>
                <input type="datetime-local" name="target_date" value="{{ old('target_date', isset($project) && $project?->target_date ? $project->target_date->format('Y-m-d\TH:i') : '') }}"
                       class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>
        </div>
        <div>
            <label class="block text-sm font-semibold text-gray-700 mb-1.5">Detail / Deskripsi Project</label>
            <textarea name="description" rows="3"
                      class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">{{ old('description', $project->description ?? '') }}</textarea>
        </div>
    </div>

    {{-- Teknisi (searchable multi-select) --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-6">
        <h3 class="text-base font-semibold text-gray-800 mb-1 flex items-center gap-2"><i class="fas fa-user-gear text-emerald-500"></i> Teknisi Ditugaskan</h3>
        <p class="text-xs text-gray-400 mb-3">Cari & pilih satu atau lebih teknisi. Mereka bisa melihat project ini & input barang dari stok mereka.</p>
        <div x-data='techMultiSelect(@json($techOptions), @json(array_map("intval", old("technicians", $assigned))))' class="relative" @click.outside="show=false">
            <template x-for="id in selected" :key="'h'+id"><input type="hidden" name="technicians[]" :value="id"></template>
            <div @click="show=true; $refs.q.focus()"
                 class="min-h-[42px] w-full border border-gray-300 rounded-lg px-2 py-1.5 flex flex-wrap items-center gap-1.5 cursor-text focus-within:ring-2 focus-within:ring-blue-500">
                <template x-for="id in selected" :key="'c'+id">
                    <span class="inline-flex items-center gap-1 bg-emerald-50 text-emerald-700 text-xs font-medium px-2 py-1 rounded-md">
                        <span x-text="nameOf(id)"></span>
                        <button type="button" @click.stop="toggle(id)" class="text-emerald-500 hover:text-emerald-800"><i class="fas fa-times"></i></button>
                    </span>
                </template>
                <input x-ref="q" x-model="search" @focus="show=true" @keydown.escape="show=false" type="text"
                       :placeholder="selected.length ? '' : 'Cari teknisi…'"
                       class="flex-1 min-w-[120px] border-0 p-1 text-sm focus:outline-none focus:ring-0">
            </div>
            <div x-show="show" x-cloak class="absolute z-30 mt-1 w-full bg-white border border-gray-200 rounded-lg shadow-lg max-h-52 overflow-y-auto">
                <template x-for="opt in filtered()" :key="opt.id">
                    <label class="flex items-center gap-2 px-3 py-1.5 hover:bg-gray-50 cursor-pointer text-sm">
                        <input type="checkbox" :checked="selected.includes(opt.id)" @change="toggle(opt.id)" class="rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                        <span x-text="opt.name"></span>
                    </label>
                </template>
                <div x-show="filtered().length===0" class="px-3 py-2 text-xs text-gray-400">Tidak ada teknisi cocok.</div>
            </div>
        </div>
    </div>

    {{-- Lokasi + peta --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-6">
        <h3 class="text-base font-semibold text-gray-800 mb-3 flex items-center gap-2"><i class="fas fa-map-marker-alt text-red-500"></i> Lokasi Project <span class="text-gray-400 text-xs font-normal">(opsional)</span></h3>
        <div class="mb-3">
            <label class="block text-sm font-semibold text-gray-700 mb-1.5">Alamat / Nama Lokasi</label>
            <input type="text" name="location" value="{{ old('location', $project->location ?? '') }}" maxlength="255"
                   class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
        </div>
        <div class="mb-3">
            <label class="block text-sm font-semibold text-gray-700 mb-1.5">Link Google Maps</label>
            <div class="flex gap-2">
                <input type="text" id="gmaps-url" placeholder="Tempel link Google Maps… (maps.app.goo.gl/… atau google.com/maps/…)"
                       class="flex-1 px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                <button type="button" onclick="projParseGmaps()"
                        class="px-3 py-2 bg-red-600 text-white text-sm rounded-lg hover:bg-red-700 whitespace-nowrap"><i class="fab fa-google mr-1"></i> Gunakan</button>
            </div>
            <p id="gmaps-status" class="text-xs mt-1.5 hidden"></p>
        </div>
        <div id="proj-map" class="w-full rounded-xl border border-gray-200 mb-3" style="height:280px"></div>
        <div class="grid grid-cols-2 gap-3">
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Latitude</label>
                <input type="text" name="latitude" id="latitude" value="{{ old('latitude', $project->latitude ?? '') }}"
                       class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-500" placeholder="-6.200000">
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Longitude</label>
                <input type="text" name="longitude" id="longitude" value="{{ old('longitude', $project->longitude ?? '') }}"
                       class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-500" placeholder="106.816666">
            </div>
        </div>
    </div>

    {{-- Pilih barang (rencana kebutuhan) --}}
    <style>
        /* Dropdown "Pilih Barang" harus tampil penuh DI DEPAN & tidak terpotong.
           Jangan pakai overflow-x-auto (ikut meng-clip dropdown pada sumbu-y). */
        #tblPlan-wrap { overflow: visible; }
        #tblPlan .sse-dd  { z-index: 60; max-width: min(92vw, 460px); }
        #tblPlan .sse-item { white-space: normal; word-break: break-word; line-height: 1.3; }
        #tblPlan td, #tblPlan th { overflow: visible; }
    </style>
    <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-6">
        <div class="flex items-center justify-between mb-1">
            <h3 class="text-base font-semibold text-gray-800 flex items-center gap-2"><i class="fas fa-boxes-stacked text-amber-500"></i> Pilih Barang (Rencana Kebutuhan)</h3>
            <button type="button" id="btnAddItem" class="text-xs text-emerald-600 hover:underline"><i class="fas fa-plus"></i> Tambah Baris</button>
        </div>
        <p class="text-xs text-gray-400 mb-3">Daftar barang yang direncanakan untuk project. Pemakaian nyata dicatat teknisi dari stok mereka.</p>
        <div id="tblPlan-wrap">
            <table class="w-full text-sm" id="tblPlan" style="table-layout:fixed">
                <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                    <tr>
                        <th class="text-left px-2 py-1.5">Barang</th>
                        <th class="text-left px-2 py-1.5 w-16">Qty</th>
                        <th class="text-left px-2 py-1.5 w-28">Panjang <span class="normal-case text-gray-400">(m, kabel)</span></th>
                        <th class="text-left px-2 py-1.5 w-40">SN <span class="normal-case text-gray-400">(ONT)</span></th>
                        <th class="w-10"></th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>

    {{-- Catatan --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-6">
        <label class="block text-sm font-semibold text-gray-700 mb-1.5">Catatan</label>
        <textarea name="notes" rows="2"
                  class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">{{ old('notes', $project->notes ?? '') }}</textarea>
    </div>
</div>

{{-- Template baris barang --}}
<template id="planRowTpl">
    <tr class="plan-row border-b border-gray-100 align-top">
        <td class="p-2">
            <select name="items[__i__][id]" class="item-select w-full border border-gray-300 rounded-lg px-2 py-1.5 text-sm">
                <option value="">— Pilih Barang —</option>
                @foreach($items as $it)
                    <option value="{{ $it->id }}">{{ $it->name }} ({{ $it->code }}) · stok: {{ $it->stock_current }}</option>
                @endforeach
            </select>
        </td>
        <td class="p-2"><input type="number" name="items[__i__][qty]" min="1" value="1" class="qty-input w-full border border-gray-300 rounded-lg px-2 py-1.5 text-sm"></td>
        <td class="p-2">
            {{-- Kabel → input Panjang (meter). Non-kabel → placeholder. --}}
            <input type="number" name="items[__i__][length_m]" min="0" step="0.01" placeholder="mtr"
                   class="len-input hidden w-full border border-gray-300 rounded-lg px-2 py-1.5 text-sm" disabled>
            <span class="len-na text-xs text-gray-300">— (kabel saja)</span>
        </td>
        <td class="p-2">
            {{-- ONT → pilih beberapa SN (jumlah wajib sama dengan qty). Non-ONT → placeholder. --}}
            <select name="items[__i__][sn][]" multiple size="4" disabled
                    class="sn-select hidden w-full border border-gray-300 rounded-lg px-2 py-1.5 text-xs font-mono"></select>
            <p class="sn-count hidden text-[11px] mt-1"></p>
            <span class="sn-na text-xs text-gray-300">— (ONT saja)</span>
        </td>
        <td class="p-2 text-center"><button type="button" class="btn-remove-plan text-red-500 hover:text-red-700"><i class="fas fa-trash"></i></button></td>
    </tr>
</template>

<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"/>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
// ── Searchable multi-select teknisi ────────────────────────────────────────
function techMultiSelect(options, initial) {
    return {
        options: options || [],
        selected: (initial || []).map(Number),
        search: '',
        show: false,
        filtered() {
            const q = this.search.toLowerCase();
            return this.options.filter(o => o.name.toLowerCase().includes(q));
        },
        toggle(id) {
            id = Number(id);
            const i = this.selected.indexOf(id);
            if (i > -1) this.selected.splice(i, 1); else this.selected.push(id);
        },
        nameOf(id) {
            const o = this.options.find(o => o.id === Number(id));
            return o ? o.name : id;
        },
    };
}

// ── Peta + ekstraksi link Google Maps ──────────────────────────────────────
const projLat = document.getElementById('latitude');
const projLng = document.getElementById('longitude');
let projMap, projMarker;
(function initProjMap() {
    const lat = parseFloat(projLat.value), lng = parseFloat(projLng.value);
    const has = !isNaN(lat) && !isNaN(lng);
    projMap = L.map('proj-map').setView(has ? [lat, lng] : [-2.5, 118.0], has ? 16 : 5);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '© OpenStreetMap' }).addTo(projMap);
    if (has) setProjMarker(lat, lng);
    projMap.on('click', e => { setProjMarker(e.latlng.lat, e.latlng.lng); syncInputs(); });
    setTimeout(() => projMap.invalidateSize(), 200);
})();
function setProjMarker(lat, lng) {
    if (projMarker) projMarker.setLatLng([lat, lng]);
    else {
        projMarker = L.marker([lat, lng], { draggable: true }).addTo(projMap);
        projMarker.on('dragend', () => { const p = projMarker.getLatLng(); projLat.value = p.lat.toFixed(7); projLng.value = p.lng.toFixed(7); });
    }
}
function syncInputs() { const p = projMarker.getLatLng(); projLat.value = p.lat.toFixed(7); projLng.value = p.lng.toFixed(7); }
function projApplyCoords(lat, lng, status) {
    projLat.value = lat.toFixed(7); projLng.value = lng.toFixed(7);
    setProjMarker(lat, lng); projMap.setView([lat, lng], 17);
    status.textContent = `Koordinat ditemukan: ${lat.toFixed(6)}, ${lng.toFixed(6)}`;
    status.className = 'text-xs mt-1.5 text-green-600';
}
function projParseGmaps() {
    const url = document.getElementById('gmaps-url').value.trim();
    const status = document.getElementById('gmaps-status');
    status.classList.remove('hidden');
    if (!url) { status.textContent = 'Masukkan link Google Maps terlebih dahulu.'; status.className = 'text-xs mt-1.5 text-red-500'; return; }
    status.className = 'text-xs mt-1.5 text-gray-500'; status.textContent = 'Memproses…';
    const patterns = [
        /!3d(-?\d+\.\d+)!4d(-?\d+\.\d+)/,
        /[?&]q=(-?\d+\.\d+),(-?\d+\.\d+)/,
        /[?&]ll=(-?\d+\.\d+),(-?\d+\.\d+)/,
        /\/search\/(-?\d+\.\d+),\+?(-?\d+\.\d+)/,
        /@(-?\d+\.\d+),(-?\d+\.\d+)/,
    ];
    for (const re of patterns) { const m = url.match(re); if (m) { projApplyCoords(parseFloat(m[1]), parseFloat(m[2]), status); return; } }
    status.textContent = 'Mengikuti link pendek…';
    fetch('/util/resolve-gmaps?url=' + encodeURIComponent(url))
        .then(r => r.json())
        .then(d => {
            if (d.lat && d.lng) projApplyCoords(d.lat, d.lng, status);
            else { status.textContent = d.error || 'Koordinat tidak ditemukan.'; status.className = 'text-xs mt-1.5 text-red-500'; }
        })
        .catch(() => { status.textContent = 'Gagal memproses link. Salin URL lengkap dari address bar.'; status.className = 'text-xs mt-1.5 text-red-500'; });
}
document.getElementById('gmaps-url').addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); projParseGmaps(); } });

// ── Baris barang rencana ───────────────────────────────────────────────────
const ontItemIds   = (@json($ontItemIds ?? [])).map(Number);
const cableItemIds = (@json($cableItemIds ?? [])).map(Number); // barang kategori Kabel (input meter)
const ontSns       = @json($ontSns ?? (object)[]); // { itemId: [sn, ...] } SN in-stock gudang
let planIdx = 0;
const planBody = document.querySelector('#tblPlan tbody');

// Isi daftar SN (multi-select) untuk item ONT. `preselect` = SN yang sudah dipilih (mode edit).
function populateSnOptions(row, itemId, preselect) {
    const snSel = row.querySelector('.sn-select');
    snSel.innerHTML = '';
    const chosen = (preselect || []).filter(Boolean);
    const list   = (ontSns[itemId] || []).slice();
    // SN lama yang mungkin sudah tidak in-stock tetap dimunculkan agar bisa dipertahankan saat edit.
    chosen.forEach(sn => { if (!list.includes(sn)) list.push(sn); });
    list.forEach(sn => {
        const o = document.createElement('option');
        o.value = sn; o.textContent = sn;
        if (chosen.includes(sn)) o.selected = true;
        snSel.appendChild(o);
    });
}

function updateSnCount(row) {
    const snSel = row.querySelector('.sn-select');
    const count = row.querySelector('.sn-count');
    const qty   = parseInt(row.querySelector('.qty-input').value) || 0;
    if (snSel.disabled) { count.classList.add('hidden'); return; }
    const n = snSel.selectedOptions.length;
    const ok = n === qty;
    count.textContent = `${n} / ${qty} SN dipilih` + (ok ? '' : ' — harus sama dengan qty');
    count.classList.remove('hidden');
    count.classList.toggle('text-red-500', !ok);
    count.classList.toggle('text-emerald-600', ok);
}

// Tampilkan multi-select SN hanya jika barang terpilih ONT.
function toggleSnCell(row, preselect) {
    const sel   = row.querySelector('.item-select');
    const snSel = row.querySelector('.sn-select');
    const na    = row.querySelector('.sn-na');
    const isOnt = ontItemIds.includes(Number(sel.value));
    if (isOnt) {
        populateSnOptions(row, Number(sel.value), preselect || []);
        snSel.disabled = false;
        snSel.classList.remove('hidden');
        na.classList.add('hidden');
    } else {
        snSel.innerHTML = '';
        snSel.disabled = true;
        snSel.classList.add('hidden');
        na.classList.remove('hidden');
    }
    updateSnCount(row);
}

// Tampilkan input Panjang (meter) hanya jika barang terpilih kategori Kabel.
// Untuk kabel, Qty tidak dipakai (dikunci = 1) karena ukurannya meter.
function toggleCableCell(row) {
    const sel = row.querySelector('.item-select');
    const len = row.querySelector('.len-input');
    const na  = row.querySelector('.len-na');
    const qty = row.querySelector('.qty-input');
    const isCable = cableItemIds.includes(Number(sel.value));
    if (isCable) {
        len.disabled = false; len.classList.remove('hidden');
        na.classList.add('hidden');
        qty.value = 1; qty.disabled = true; qty.classList.add('bg-gray-100', 'text-gray-400');
    } else {
        len.value = ''; len.disabled = true; len.classList.add('hidden');
        na.classList.remove('hidden');
        qty.disabled = false; qty.classList.remove('bg-gray-100', 'text-gray-400');
    }
}

function addPlanRow(itemId, qty, sn, length) {
    const html = document.getElementById('planRowTpl').innerHTML.replace(/__i__/g, planIdx++);
    planBody.insertAdjacentHTML('beforeend', html);
    const row = planBody.lastElementChild;
    const sel = row.querySelector('.item-select');
    if (itemId && sel) sel.value = itemId;
    if (qty) { const q = row.querySelector('.qty-input'); if (q) q.value = qty; }
    if (length) { const l = row.querySelector('.len-input'); if (l) l.value = length; }
    const preselect = Array.isArray(sn)
        ? sn.map(s => String(s).trim()).filter(Boolean)
        : (sn ? String(sn).split(',').map(s => s.trim()).filter(Boolean) : []);
    toggleSnCell(row, preselect);
    toggleCableCell(row);
    // Barang diganti → reset & muat ulang daftar SN + mode kabel. Qty/SN berubah → perbarui hitungan.
    if (sel) sel.addEventListener('change', () => { toggleSnCell(row, []); toggleCableCell(row); });
    row.querySelector('.sn-select').addEventListener('change', () => updateSnCount(row));
    row.querySelector('.qty-input').addEventListener('input', () => updateSnCount(row));
    if (window.enhanceSelects) window.enhanceSelects(row);
}
document.getElementById('btnAddItem').addEventListener('click', () => addPlanRow());
planBody.addEventListener('click', e => { if (e.target.closest('.btn-remove-plan')) e.target.closest('.plan-row').remove(); });

// Validasi saat submit: jumlah SN ONT harus sama dengan qty.
const planForm = document.getElementById('tblPlan').closest('form');
if (planForm) {
    planForm.addEventListener('submit', function (e) {
        let firstBadSn = null, firstBadCable = null;
        planBody.querySelectorAll('.plan-row').forEach(row => {
            const sel = row.querySelector('.item-select');
            if (!sel.value) return;
            const itemId = Number(sel.value);
            // Kabel: panjang (meter) wajib > 0.
            if (cableItemIds.includes(itemId)) {
                const len = parseFloat(row.querySelector('.len-input').value) || 0;
                if (len <= 0 && !firstBadCable) firstBadCable = row;
                return;
            }
            if (!ontItemIds.includes(itemId)) return;
            const qty = parseInt(row.querySelector('.qty-input').value) || 0;
            const n   = row.querySelector('.sn-select').selectedOptions.length;
            if (n !== qty && !firstBadSn) firstBadSn = row;
        });
        if (firstBadCable) {
            e.preventDefault();
            firstBadCable.querySelector('.len-input').focus();
            alert('Untuk barang kategori Kabel, isi Panjang (meter) lebih dari 0.');
            return;
        }
        if (firstBadSn) {
            e.preventDefault();
            updateSnCount(firstBadSn);
            firstBadSn.querySelector('.sn-select').focus();
            alert('Untuk barang ONT, jumlah SN yang dipilih harus sama dengan qty.');
        }
    });
}

// Pre-populate baris dari data lama / edit.
const planInitial = @json($plannedOld);
if (planInitial.length) planInitial.forEach(r => addPlanRow(r.id, r.qty, r.sn, r.length_m));
else addPlanRow();
</script>

{{-- Enhancer dropdown searchable (pilih barang, jenis, prioritas, status bisa dicari) --}}
@include('partials.searchable-select')
