@extends('layouts.app')
@section('title', 'Pengumuman')
@section('breadcrumb')
<span class="text-gray-400"><i class="fas fa-bullhorn mr-1"></i> Pengumuman</span>
@endsection

@section('content')
<div class="space-y-6">

    {{-- Alert --}}
    @if(session('success'))
    <div class="bg-green-50 border border-green-200 rounded-xl px-4 py-3 text-green-700 text-sm flex items-center gap-2">
        <i class="fas fa-check-circle text-green-500"></i> {{ session('success') }}
    </div>
    @endif
    @if(session('error'))
    <div class="bg-red-50 border border-red-200 rounded-xl px-4 py-3 text-red-700 text-sm flex items-center gap-2">
        <i class="fas fa-exclamation-circle text-red-500"></i> {{ session('error') }}
    </div>
    @endif
    @if(session('info'))
    <div class="bg-blue-50 border border-blue-200 rounded-xl px-4 py-3 text-blue-700 text-sm flex items-center gap-2">
        <i class="fas fa-info-circle text-blue-500"></i> {{ session('info') }}
    </div>
    @endif
    @if($errors->any())
    <div class="bg-red-50 border border-red-200 rounded-xl px-4 py-3 text-red-700 text-sm">
        <div class="font-semibold mb-1"><i class="fas fa-exclamation-triangle mr-1"></i> Broadcast gagal diproses:</div>
        <ul class="list-disc list-inside space-y-0.5">
            @foreach($errors->all() as $err)<li>{{ $err }}</li>@endforeach
        </ul>
    </div>
    @endif

    {{-- Hasil pengiriman broadcast (status per pelanggan + detail error) --}}
    @if(session('broadcastResults'))
    @php
        $brRes = session('broadcastResults');
        $brSent = collect($brRes)->where('status', 'sent')->count();
        $brFail = collect($brRes)->whereIn('status', ['failed', 'skipped'])->count();
    @endphp
    <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
        <div class="px-4 py-3 border-b border-gray-100 flex items-center justify-between flex-wrap gap-2">
            <h3 class="font-bold text-gray-800 flex items-center gap-2">
                <i class="fas fa-clipboard-check text-blue-500"></i> Hasil Pengiriman Broadcast
            </h3>
            <div class="flex items-center gap-3 text-xs">
                <span class="text-green-600"><i class="fas fa-check-circle"></i> Terkirim: <strong>{{ $brSent }}</strong></span>
                <span class="text-red-600"><i class="fas fa-times-circle"></i> Gagal/Dilewati: <strong>{{ $brFail }}</strong></span>
            </div>
        </div>
        <div class="overflow-x-auto max-h-96 overflow-y-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 border-b border-gray-200 sticky top-0">
                    <tr>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase w-10">#</th>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Pelanggan</th>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">No. WA</th>
                        <th class="px-4 py-2 text-center text-xs font-semibold text-gray-500 uppercase">Status</th>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Detail Error</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach($brRes as $i => $r)
                    <tr class="hover:bg-gray-50 {{ $r['status'] === 'sent' ? '' : 'bg-red-50/30' }}">
                        <td class="px-4 py-2 text-gray-400">{{ $i + 1 }}</td>
                        <td class="px-4 py-2 font-medium text-gray-800">{{ $r['name'] }}</td>
                        <td class="px-4 py-2 font-mono text-xs text-gray-600">{{ $r['phone'] }}</td>
                        <td class="px-4 py-2 text-center">
                            @if($r['status'] === 'sent')
                            <span class="inline-flex px-2 py-0.5 rounded-full text-xs bg-green-100 text-green-700"><i class="fas fa-check mr-1"></i>Terkirim</span>
                            @elseif($r['status'] === 'skipped')
                            <span class="inline-flex px-2 py-0.5 rounded-full text-xs bg-amber-100 text-amber-700">Dilewati</span>
                            @else
                            <span class="inline-flex px-2 py-0.5 rounded-full text-xs bg-red-100 text-red-700"><i class="fas fa-times mr-1"></i>Gagal</span>
                            @endif
                        </td>
                        <td class="px-4 py-2 text-xs text-red-600 break-words max-w-md">{{ $r['error'] ?? '—' }}</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @if(session('broadcastResultTruncated'))
        <div class="px-4 py-2 border-t border-gray-100 text-[11px] text-gray-400">Menampilkan {{ count($brRes) }} baris pertama (daftar dibatasi agar tidak terlalu panjang). Detail lengkap tiap pengiriman ada di menu WhatsApp → Log.</div>
        @endif
    </div>
    @endif

    {{-- ═══════════════ BROADCAST WHATSAPP (QISCUS) ═══════════════ --}}
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        {{-- Kirim Broadcast --}}
        <div class="lg:col-span-1">
            <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-5">
                <h3 class="font-bold text-gray-800 mb-4 flex items-center gap-2">
                    <i class="fab fa-whatsapp text-green-500"></i> Broadcast WhatsApp (Qiscus)
                </h3>

                @unless($qiscusReady)
                <div class="mb-3 text-xs text-amber-700 bg-amber-50 border border-amber-200 rounded-lg p-2.5">
                    <i class="fas fa-triangle-exclamation mr-1"></i> Belum ada gateway <strong>Qiscus</strong> aktif. Aktifkan dulu di Pengaturan → WhatsApp, lalu atur template di halaman <a href="{{ route('qiscus.index') }}" class="underline">Qiscus</a>.
                </div>
                @endunless

                <form method="POST" action="{{ route('announcements.broadcast-qiscus') }}" class="space-y-4">
                    @csrf
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Tujuan Pesan <span class="text-red-500">*</span></label>
                        <select name="target" required class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white">
                            <option value="all">Semua Pelanggan</option>
                            <option value="active">Pelanggan Aktif</option>
                            <option value="off_sementara">Pelanggan Off Sementara</option>
                            <option value="inactive">Pelanggan Off Permanen</option>
                            <option value="isolir">Pelanggan Isolir</option>
                            <option value="dismantle">Pelanggan Dismantle</option>
                            <option value="specific">Pelanggan Tertentu</option>
                        </select>
                    </div>

                    {{-- Bulan isolir (muncul saat target = Pelanggan Isolir) --}}
                    <div id="isolirMonthWrap" class="hidden">
                        <label class="block text-sm font-medium text-gray-700 mb-1">
                            <i class="fas fa-calendar-day text-orange-500 mr-1"></i>Bulan Isolir
                        </label>
                        <select name="isolir_month" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white focus:outline-none focus:ring-2 focus:ring-orange-400">
                            <option value="all">Semua Bulan Isolir ({{ collect($isolirMonths['months'] ?? [])->sum('count') + ($isolirMonths['no_invoice'] ?? 0) }})</option>
                            @foreach(($isolirMonths['months'] ?? []) as $m)
                                <option value="{{ $m['key'] }}">{{ $m['label'] }} ({{ $m['count'] }})</option>
                            @endforeach
                            @if(($isolirMonths['no_invoice'] ?? 0) > 0)
                                <option value="none">Tanpa Tagihan Bulanan ({{ $isolirMonths['no_invoice'] }})</option>
                            @endif
                        </select>
                        <p class="text-[11px] text-gray-400 mt-1">Kirim hanya ke pelanggan yang diisolir karena tagihan bulan terpilih. Patokan: tagihan belum lunas paling awal.</p>
                    </div>

                    {{-- Pemilih pelanggan (muncul saat target = Pelanggan Tertentu) --}}
                    <div id="specificWrap" class="hidden">
                        <label class="block text-sm font-medium text-gray-700 mb-1">Pilih Pelanggan <span class="text-red-500">*</span></label>
                        <div class="relative">
                            <input type="text" id="custSearch" autocomplete="off" placeholder="Cari nama / ID / no. WA…"
                                   oninput="searchCust(this.value)" onfocus="searchCust(this.value)"
                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                            <div id="custResults" class="hidden absolute z-30 mt-1 left-0 right-0 bg-white border border-gray-200 rounded-xl shadow-lg max-h-56 overflow-y-auto"></div>
                        </div>
                        <div id="custChips" class="flex flex-wrap gap-1.5 mt-2"></div>
                        <p class="text-[11px] text-gray-400 mt-1">Ketik untuk mencari, klik untuk menambah. <span id="custCount">0</span> pelanggan dipilih.</p>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Template Qiscus <span class="text-red-500">*</span></label>
                        <select name="template_id" required class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white">
                            <option value="">— Pilih template —</option>
                            @foreach($broadcastTemplates->where('is_active', true) as $t)
                            <option value="{{ $t->id }}">{{ $t->name }}</option>
                            @endforeach
                        </select>
                        @if($broadcastTemplates->where('is_active', true)->isEmpty())
                        <p class="text-[11px] text-amber-600 mt-1">Belum ada template aktif. Tambahkan di kartu sebelah kanan.</p>
                        @endif
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-2">
                            <i class="fas fa-map-marker-alt text-emerald-500 mr-1"></i>
                            Filter Zona <span class="text-xs font-normal text-gray-400">(opsional)</span>
                        </label>
                        @if($zones->isEmpty())
                            <p class="text-xs text-gray-400 italic">Belum ada zona terdaftar.</p>
                        @else
                            <select name="zone_id" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white focus:outline-none focus:ring-2 focus:ring-emerald-400">
                                <option value="">Semua Zona</option>
                                @foreach($zones as $zone)
                                    <option value="{{ $zone->id }}">{{ $zone->name }}</option>
                                @endforeach
                            </select>
                            <p class="text-[11px] text-gray-400 mt-1">Default = semua zona.</p>
                        @endif
                    </div>
                    <button type="button" onclick="confirmBroadcastQiscus(this)"
                            @disabled(!$qiscusReady)
                            class="w-full bg-green-600 hover:bg-green-700 disabled:opacity-50 disabled:cursor-not-allowed text-white font-semibold py-2.5 px-4 rounded-lg text-sm flex items-center justify-center gap-2">
                        <i class="fab fa-whatsapp"></i> Kirim Broadcast
                    </button>
                </form>
            </div>
        </div>

        {{-- Kelola Template Qiscus --}}
        <div class="lg:col-span-2">
            <div class="bg-white rounded-xl shadow-sm border border-gray-200">
                <div class="p-4 border-b border-gray-100 flex items-center justify-between">
                    <h3 class="font-bold text-gray-800 flex items-center gap-2">
                        <i class="fas fa-layer-group text-purple-500"></i> Template Broadcast Qiscus
                    </h3>
                    <button type="button" onclick="openTplModal()"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-blue-600 hover:bg-blue-700 text-white text-xs font-medium rounded-lg">
                        <i class="fas fa-plus"></i> Tambah Template
                    </button>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="bg-gray-50 border-b border-gray-200">
                            <tr>
                                <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Nama</th>
                                <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Template Qiscus</th>
                                <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Parameter</th>
                                <th class="px-4 py-2 text-center text-xs font-semibold text-gray-500 uppercase">Status</th>
                                <th class="px-4 py-2 text-center text-xs font-semibold text-gray-500 uppercase">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @forelse($broadcastTemplates as $t)
                            <tr class="hover:bg-gray-50">
                                <td class="px-4 py-2 font-medium text-gray-800">{{ $t->name }}</td>
                                <td class="px-4 py-2 font-mono text-xs text-gray-600">
                                    {{ $t->qiscus_template_name }}
                                    <span class="text-gray-400">({{ $t->qiscus_language_code }})</span>
                                </td>
                                <td class="px-4 py-2 text-xs text-gray-500">{{ $t->qiscus_template_params ? implode(', ', $t->qiscus_template_params) : '—' }}</td>
                                <td class="px-4 py-2 text-center">
                                    <span class="inline-flex px-2 py-0.5 rounded-full text-xs {{ $t->is_active ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-500' }}">{{ $t->is_active ? 'Aktif' : 'Nonaktif' }}</span>
                                </td>
                                <td class="px-4 py-2">
                                    <div class="flex items-center justify-center gap-1.5">
                                        <button type="button" onclick='openTplModal(@json($t))'
                                                class="px-2 py-1 bg-blue-50 text-blue-700 text-xs rounded-lg hover:bg-blue-100"><i class="fas fa-edit"></i></button>
                                        <form method="POST" action="{{ route('announcements.broadcast-templates.destroy', $t) }}"
                                              onsubmit="return confirm('Hapus template {{ $t->name }}?')">
                                            @csrf @method('DELETE')
                                            <button type="submit" class="px-2 py-1 bg-red-50 text-red-600 text-xs rounded-lg hover:bg-red-100"><i class="fas fa-trash"></i></button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                            @empty
                            <tr><td colspan="5" class="px-4 py-10 text-center text-gray-400">
                                <i class="fas fa-layer-group text-3xl mb-2 block"></i>Belum ada template broadcast.
                            </td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="px-4 py-2.5 border-t border-gray-100 text-[11px] text-gray-400">
                    Template harus sudah disetujui (approved) di Qiscus/WhatsApp Business. Parameter body diisi berurutan sesuai template — variabel tersedia: <span class="font-mono">nama_pelanggan, id_pelanggan, paket, zona, status, alamat, no_hp, total_tunggakan, nama_isp</span>.
                </div>
            </div>
        </div>
    </div>
</div>

{{-- Modal Tambah/Edit Template Broadcast --}}
<div id="tplModal" class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-xl shadow-xl w-full max-w-lg max-h-[90vh] overflow-y-auto">
        <div class="p-5 border-b flex items-center justify-between">
            <h3 id="tplModalTitle" class="font-bold text-gray-800">Tambah Template Broadcast</h3>
            <button onclick="closeTplModal()" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
        </div>
        <form id="tplForm" method="POST" action="{{ route('announcements.broadcast-templates.store') }}" class="p-5 space-y-4">
            @csrf
            <input type="hidden" name="_method" id="tplMethod" value="POST">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Nama Template <span class="text-red-500">*</span></label>
                <input type="text" name="name" id="tplName" required class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm" placeholder="cth: Broadcast Promo">
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Nama Template Qiscus <span class="text-red-500">*</span></label>
                    <input type="text" name="qiscus_template_name" id="tplQName" required class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono" placeholder="cth: promo_internet">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Bahasa</label>
                    <input type="text" name="qiscus_language_code" id="tplLang" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono" placeholder="id">
                </div>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Namespace <span class="text-xs text-gray-400">(opsional)</span></label>
                <input type="text" name="qiscus_template_namespace" id="tplNs" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono" placeholder="xxxxxxxx-xxxx-xxxx">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Parameter Body <span class="text-xs text-gray-400">(urut, pisah koma/baris)</span></label>
                <input type="text" name="qiscus_template_params" id="tplParams" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono" placeholder="nama_pelanggan, total_tunggakan, nama_isp">
                <p class="text-[11px] text-gray-400 mt-1">Isi nama variabel sesuai urutan parameter (1, 2, 3, …) pada template Qiscus.</p>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Isi/Preview Pesan <span class="text-xs text-gray-400">(opsional, referensi)</span></label>
                <textarea name="body" id="tplBody" rows="3" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm"></textarea>
            </div>
            <label class="flex items-center gap-2 cursor-pointer">
                <input type="checkbox" name="is_active" id="tplActive" value="1" checked class="rounded">
                <span class="text-sm text-gray-700">Aktif</span>
            </label>
            <div class="flex gap-3 pt-1">
                <button type="button" onclick="closeTplModal()" class="flex-1 px-4 py-2 border border-gray-300 rounded-lg text-sm font-medium">Batal</button>
                <button type="submit" class="flex-1 bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-lg text-sm font-medium">Simpan</button>
            </div>
        </form>
    </div>
</div>

@include('partials.searchable-select')

@push('scripts')
<script>
// ── Target dinamis: pemilih pelanggan (specific) & bulan isolir ──
(function () {
    const tgt = document.querySelector('[name="target"]');
    if (tgt) tgt.addEventListener('change', function () {
        const specific = this.value === 'specific';
        document.getElementById('specificWrap').classList.toggle('hidden', !specific);
        if (!specific) hideCustResults();

        const isolir = this.value === 'isolir';
        const im = document.getElementById('isolirMonthWrap');
        if (im) im.classList.toggle('hidden', !isolir);
    });
})();

const selectedCust = new Map(); // id → name
let custTimer = null;

function searchCust(q) {
    clearTimeout(custTimer);
    q = (q || '').trim();
    if (q.length < 1) { hideCustResults(); return; }
    custTimer = setTimeout(() => {
        fetch('{{ route('announcements.search-customers') }}?q=' + encodeURIComponent(q), {
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
        .then(r => r.json())
        .then(rows => renderCustResults(rows))
        .catch(() => hideCustResults());
    }, 250);
}

function renderCustResults(rows) {
    const box = document.getElementById('custResults');
    if (!rows.length) {
        box.innerHTML = '<p class="px-4 py-3 text-sm text-gray-400 italic">Tidak ada pelanggan.</p>';
        box.classList.remove('hidden');
        return;
    }
    box.innerHTML = rows.map(r => {
        const picked = selectedCust.has(r.id);
        return '<button type="button" data-id="' + r.id + '" data-name="' + escAttr(r.name) + '"' +
            (picked ? ' disabled' : '') +
            ' class="w-full text-left px-4 py-2 text-sm hover:bg-blue-50 flex items-center justify-between gap-2 ' +
            (picked ? 'opacity-40 cursor-not-allowed' : '') + '">' +
            '<span><span class="font-medium text-gray-800">' + escHtml(r.name) + '</span>' +
            '<span class="block text-[11px] text-gray-400">' + escHtml(r.sub) + '</span></span>' +
            (picked ? '<i class="fas fa-check text-green-500"></i>' : '<i class="fas fa-plus text-blue-400"></i>') +
            '</button>';
    }).join('');
    box.querySelectorAll('button[data-id]').forEach(b => b.addEventListener('click', () => {
        if (b.disabled) return;
        addCust(parseInt(b.dataset.id), b.dataset.name);
        hideCustResults();
        document.getElementById('custSearch').value = '';
        document.getElementById('custSearch').focus();
    }));
    box.classList.remove('hidden');
}
function hideCustResults() { document.getElementById('custResults').classList.add('hidden'); }

function addCust(id, name) {
    if (selectedCust.has(id)) return;
    selectedCust.set(id, name);
    renderChips();
}
function removeCust(id) {
    selectedCust.delete(id);
    renderChips();
}
function renderChips() {
    const wrap = document.getElementById('custChips');
    wrap.innerHTML = '';
    selectedCust.forEach((name, id) => {
        const chip = document.createElement('span');
        chip.className = 'inline-flex items-center gap-1.5 pl-2.5 pr-1 py-1 bg-blue-50 text-blue-700 text-xs rounded-full';
        chip.innerHTML = '<input type="hidden" name="customer_ids[]" value="' + id + '">' +
            '<span>' + escHtml(name) + '</span>' +
            '<button type="button" class="w-4 h-4 flex items-center justify-center rounded-full hover:bg-blue-200"><i class="fas fa-times text-[9px]"></i></button>';
        chip.querySelector('button').addEventListener('click', () => removeCust(id));
        wrap.appendChild(chip);
    });
    document.getElementById('custCount').textContent = selectedCust.size;
}

function escHtml(s) { const d = document.createElement('div'); d.textContent = String(s ?? ''); return d.innerHTML; }
function escAttr(s) { return String(s ?? '').replace(/"/g, '&quot;'); }

// Tutup dropdown hasil bila klik di luar area pencarian.
document.addEventListener('click', e => {
    if (!e.target.closest('#specificWrap')) hideCustResults();
});

// ── Broadcast Qiscus ──
function confirmBroadcastQiscus(btn) {
    const form = btn.closest('form');
    const tplSel = form.querySelector('[name="template_id"]');
    const tgtSel = form.querySelector('[name="target"]');
    if (!tplSel.value) { alert('Pilih template Qiscus terlebih dahulu.'); return; }
    if (tgtSel.value === 'specific' && selectedCust.size === 0) {
        alert('Pilih minimal satu pelanggan untuk target "Pelanggan Tertentu".'); return;
    }
    const tgt = tgtSel.options[tgtSel.selectedIndex].text;
    const tpl = tplSel.options[tplSel.selectedIndex].text;
    let extra = tgtSel.value === 'specific' ? (' (' + selectedCust.size + ' pelanggan)') : '';
    if (tgtSel.value === 'isolir') {
        const imSel = form.querySelector('[name="isolir_month"]');
        if (imSel && imSel.value && imSel.value !== 'all') {
            extra = ' — ' + imSel.options[imSel.selectedIndex].text;
        }
    }
    confirmDialog(
        'Kirim broadcast WhatsApp template "' + tpl + '" ke ' + tgt + extra + '?',
        function () { form.submit(); },
        'Ya, Kirim'
    );
}

// ── Kelola Template Broadcast Qiscus ──
function openTplModal(data) {
    const form = document.getElementById('tplForm');
    if (data) {
        document.getElementById('tplModalTitle').textContent = 'Edit Template Broadcast';
        form.action = '{{ url('announcements/broadcast-templates') }}/' + data.id;
        document.getElementById('tplMethod').value = 'PUT';
        document.getElementById('tplName').value   = data.name || '';
        document.getElementById('tplQName').value  = data.qiscus_template_name || '';
        document.getElementById('tplLang').value   = data.qiscus_language_code || 'id';
        document.getElementById('tplNs').value     = data.qiscus_template_namespace || '';
        document.getElementById('tplParams').value = Array.isArray(data.qiscus_template_params) ? data.qiscus_template_params.join(', ') : '';
        document.getElementById('tplBody').value   = data.body || '';
        document.getElementById('tplActive').checked = !!data.is_active;
    } else {
        document.getElementById('tplModalTitle').textContent = 'Tambah Template Broadcast';
        form.action = '{{ route('announcements.broadcast-templates.store') }}';
        document.getElementById('tplMethod').value = 'POST';
        form.reset();
        document.getElementById('tplLang').value = 'id';
        document.getElementById('tplActive').checked = true;
    }
    document.getElementById('tplModal').classList.remove('hidden');
}
function closeTplModal() {
    document.getElementById('tplModal').classList.add('hidden');
}
</script>
@endpush
@endsection
