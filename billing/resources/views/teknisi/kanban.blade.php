@extends('layouts.staff-portal', ['portal' => 'teknisi'])
@section('title', 'Papan Tugas')
@section('header', 'Papan Tugas')


@section('content')
@php
    $cq = $companyFlag === 'b' ? ['c' => 'b'] : [];
    $kanbanConfig = [
        'board'       => $board,
        'stages'      => $stageMeta,
        'moveRules'   => $moveRules ?? [],
        'filters'     => $filters,
        'company'     => $companyFlag,
        'dataUrl'     => route('teknisi.kanban.data', $cq),
        'moveUrl'     => route('teknisi.kanban.move', ['ticket' => '__ID__'] + $cq),
        'progressUrl' => route('teknisi.tickets.progress', ['ticket' => '__ID__'] + $cq),
        'showUrl'     => route('teknisi.tickets.show', ['ticket' => '__ID__'] + $cq),
        'csrf'        => csrf_token(),
        'loadError'   => $loadError,
    ];
@endphp
<div x-data="teknisiKanban()" x-init="init()" class="space-y-4">

    {{-- Ringkasan --}}
    <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
        <div class="bg-white rounded-xl p-4 border border-slate-200">
            <div class="text-xs text-slate-500">Ditugaskan</div>
            <div class="text-2xl font-bold text-amber-600 mt-1" x-text="count('ditugaskan')">0</div>
        </div>
        <div class="bg-white rounded-xl p-4 border border-slate-200">
            <div class="text-xs text-slate-500">Dikerjakan</div>
            <div class="text-2xl font-bold text-blue-600 mt-1" x-text="count('dikerjakan')">0</div>
        </div>
        <div class="bg-white rounded-xl p-4 border border-slate-200">
            <div class="text-xs text-slate-500">Menunggu Cek Mitra</div>
            <div class="text-2xl font-bold text-emerald-600 mt-1" x-text="count('selesai')">0</div>
        </div>
        <div class="bg-white rounded-xl p-4 border border-slate-200">
            <div class="text-xs text-slate-500">Terlambat (SLA)</div>
            <div class="text-2xl font-bold text-red-600 mt-1" x-text="summary.overdue ?? 0">0</div>
        </div>
    </div>

    {{-- Filter --}}
    <div class="bg-white rounded-xl border border-slate-200 p-3 flex flex-wrap items-center gap-2">
        <div class="relative flex-1 min-w-[180px]">
            <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-xs"></i>
            <input type="search" x-model.debounce.500ms="f.q" @input.debounce.500ms="reload()"
                   placeholder="Cari no. tiket, judul, pelanggan…"
                   class="w-full pl-8 pr-3 py-2 text-sm border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-emerald-400">
        </div>
        <select x-model="f.type" @change="reload()" class="px-3 py-2 text-sm border border-slate-300 rounded-lg">
            <option value="">Semua jenis</option>
            <option value="gangguan">Gangguan</option>
            <option value="pemasangan">Pemasangan</option>
        </select>
        <label class="inline-flex items-center gap-1.5 text-sm text-slate-600 px-2">
            <input type="checkbox" x-model="f.only_overdue" @change="reload()" class="rounded border-slate-300">
            Hanya terlambat
        </label>
        @if ($showCompanyToggle)
        <div class="inline-flex rounded-lg border border-slate-300 overflow-hidden text-xs">
            <a href="{{ route('teknisi.kanban') }}" class="px-3 py-2 {{ $companyFlag === 'b' ? 'bg-white text-slate-600' : 'bg-emerald-600 text-white' }}">Perusahaan A</a>
            <a href="{{ route('teknisi.kanban', ['c' => 'b']) }}" class="px-3 py-2 {{ $companyFlag === 'b' ? 'bg-emerald-600 text-white' : 'bg-white text-slate-600' }}">Perusahaan B</a>
        </div>
        @endif
        <button type="button" @click="reload()" class="px-3 py-2 text-sm rounded-lg border border-slate-300 text-slate-600 hover:bg-slate-50" title="Muat ulang">
            <i class="fas fa-rotate" :class="loading && 'fa-spin'"></i>
        </button>
    </div>

    <template x-if="error">
        <div class="px-4 py-3 rounded-lg bg-red-50 border border-red-200 text-sm text-red-700" x-text="error"></div>
    </template>

    {{-- Tab tahap (layar kecil) --}}
    <div class="md:hidden flex gap-1 overflow-x-auto -mx-1 px-1 pb-1">
        <template x-for="key in stageKeys" :key="key">
            <button type="button" @click="tab = key"
                    class="shrink-0 px-3 py-2 rounded-lg text-xs font-medium border transition"
                    :class="tab === key ? 'bg-emerald-600 text-white border-emerald-600' : 'bg-white text-slate-600 border-slate-200'">
                <i class="mr-1" :class="stages[key].icon"></i>
                <span x-text="stages[key].label"></span>
                <span class="ml-1 px-1.5 rounded-full text-[10px]" :class="tab === key ? 'bg-white/25' : 'bg-slate-100'" x-text="count(key)"></span>
            </button>
        </template>
    </div>

    {{-- Kolom --}}
    <div class="grid grid-cols-1 md:grid-cols-4 gap-3 items-start">
        <template x-for="key in stageKeys" :key="key">
            <div class="bg-slate-50 rounded-xl border border-slate-200 flex flex-col md:max-h-[calc(100vh-15rem)]"
                 :class="[tab === key ? '' : 'hidden md:flex', dropTarget === key ? 'ring-2 ring-emerald-400' : '']"
                 @dragover.prevent="canDrop(key) && (dropTarget = key)"
                 @dragleave="dropTarget === key && (dropTarget = null)"
                 @drop.prevent="onDrop(key)">
                <div class="px-3 py-2.5 border-b border-slate-200 flex items-center justify-between">
                    <h3 class="text-sm font-semibold flex items-center gap-2" :class="stageText(key)">
                        <i :class="stages[key].icon"></i>
                        <span x-text="stages[key].label"></span>
                    </h3>
                    <span class="px-2 py-0.5 rounded-full text-[11px] font-medium bg-white border border-slate-200 text-slate-600" x-text="count(key)"></span>
                </div>
                <div class="p-2 space-y-2 md:overflow-y-auto flex-1 min-h-[80px]">
                    <template x-for="card in cards(key)" :key="card.id">
                        <div class="bg-white rounded-lg border shadow-sm p-3 text-sm transition"
                             :class="[card.overdue ? 'border-red-300' : 'border-slate-200', busy[card.id] ? 'opacity-50 pointer-events-none' : '']"
                             :draggable="movesFor(card).length > 0"
                             @dragstart="dragging = card; $event.dataTransfer.effectAllowed = 'move'"
                             @dragend="dragging = null; dropTarget = null">
                            <div class="flex items-start justify-between gap-2">
                                <a :href="showLink(card)" class="font-semibold text-slate-800 hover:text-emerald-700 leading-snug">
                                    <i class="mr-1" :class="typeIcon(card)"></i>
                                    <span x-text="card.number"></span>
                                </a>
                                <div class="flex items-center gap-1 shrink-0">
                                    <span x-show="card.overdue" class="px-1.5 py-0.5 rounded text-[10px] font-medium bg-red-100 text-red-700">Terlambat</span>
                                    <span class="px-1.5 py-0.5 rounded text-[10px] font-medium" :class="card.priority_color || prioClass(card.priority)" x-text="card.priority_label || card.priority"></span>
                                </div>
                            </div>
                            <div class="text-slate-700 mt-1 line-clamp-2" x-text="card.title"></div>

                            <template x-if="card.customer && card.customer.name">
                                <div class="mt-2 text-xs text-slate-500 space-y-0.5">
                                    <div class="font-medium text-slate-700"><i class="fas fa-user w-3.5 text-slate-400"></i> <span x-text="card.customer.name"></span></div>
                                    <div x-show="card.customer.address" class="line-clamp-2"><i class="fas fa-location-dot w-3.5 text-slate-400"></i> <span x-text="card.customer.address"></span></div>
                                    <div x-show="card.customer.zone || card.customer.odp">
                                        <i class="fas fa-diagram-project w-3.5 text-slate-400"></i>
                                        <span x-text="[card.customer.zone, card.customer.odp ? 'ODP ' + card.customer.odp : null].filter(Boolean).join(' · ')"></span>
                                    </div>
                                </div>
                            </template>

                            <template x-if="card.last_progress">
                                <div class="mt-2 px-2 py-1.5 rounded bg-slate-50 border border-slate-100 text-[11px] text-slate-600">
                                    <span class="font-medium" x-text="card.last_progress.by"></span>
                                    <span class="text-slate-400" x-text="'· ' + (card.last_progress.at_label || '')"></span>
                                    <div class="line-clamp-2" x-text="card.last_progress.text"></div>
                                </div>
                            </template>

                            <div class="mt-2 flex items-center justify-between text-[11px] text-slate-400">
                                <span><i class="far fa-clock"></i> <span x-text="card.age_label"></span></span>
                                <span x-show="card.photos > 0"><i class="fas fa-camera"></i> <span x-text="card.photos"></span></span>
                            </div>

                            {{-- Kontak cepat --}}
                            <div class="mt-2 flex items-center gap-1.5" x-show="card.customer && (card.customer.phone || card.customer.address || card.customer.lat)">
                                <a x-show="card.customer && card.customer.phone" :href="'tel:' + (card.customer ? card.customer.phone : '')"
                                   class="flex-1 text-center px-2 py-1.5 rounded-md bg-slate-100 text-slate-700 text-xs hover:bg-slate-200"><i class="fas fa-phone"></i> Telp</a>
                                <a x-show="card.customer && card.customer.phone" :href="waLink(card)" target="_blank" rel="noopener"
                                   class="flex-1 text-center px-2 py-1.5 rounded-md bg-emerald-50 text-emerald-700 text-xs hover:bg-emerald-100"><i class="fab fa-whatsapp"></i> WA</a>
                                <a x-show="card.customer && (card.customer.address || card.customer.lat)" :href="mapsLink(card)" target="_blank" rel="noopener"
                                   class="flex-1 text-center px-2 py-1.5 rounded-md bg-sky-50 text-sky-700 text-xs hover:bg-sky-100"><i class="fas fa-map-location-dot"></i> Peta</a>
                            </div>

                            {{-- Aksi --}}
                            <div class="mt-2 flex items-center gap-1.5" x-show="key !== 'ditutup'">
                                <template x-if="key === 'ditugaskan' && card.reseller_id">
                                    <button type="button" @click="move(card, 'dikerjakan')"
                                            class="flex-1 px-2 py-1.5 rounded-md bg-blue-600 text-white text-xs font-medium hover:bg-blue-700">
                                        <i class="fas fa-play"></i> Mulai Kerjakan
                                    </button>
                                </template>
                                <template x-if="key === 'dikerjakan'">
                                    <button type="button" @click="move(card, 'selesai')"
                                            class="flex-1 px-2 py-1.5 rounded-md bg-emerald-600 text-white text-xs font-medium hover:bg-emerald-700">
                                        <i class="fas fa-check"></i> Selesaikan
                                    </button>
                                </template>
                                <button type="button" @click="openProgress(card)"
                                        class="px-2 py-1.5 rounded-md border border-slate-300 text-slate-600 text-xs hover:bg-slate-50" title="Tambah progress">
                                    <i class="fas fa-comment-dots"></i><span class="ml-1" x-show="key === 'selesai'">Progress</span>
                                </button>
                                <a :href="showLink(card)" class="px-2 py-1.5 rounded-md border border-slate-300 text-slate-600 text-xs hover:bg-slate-50" :class="key === 'selesai' && 'flex-1 text-center'">
                                    <i class="fas fa-arrow-up-right-from-square"></i><span x-show="key === 'selesai'"> Detail</span>
                                </a>
                            </div>
                        </div>
                    </template>
                    <div x-show="cards(key).length === 0" class="text-center text-xs text-slate-400 py-6">Tidak ada tiket.</div>
                    <div x-show="count(key) > cards(key).length" class="text-center text-[11px] text-slate-400 py-1"
                         x-text="'Menampilkan ' + cards(key).length + ' dari ' + count(key)"></div>
                </div>
            </div>
        </template>
    </div>

    <p class="hidden md:block text-[11px] text-slate-400">
        Tip: seret kartu dari <b>Ditugaskan</b> ke <b>Dikerjakan</b> untuk mulai, atau ke <b>Selesai</b> untuk membuka form penyelesaian.
        @if ($isMitra) Tiket selesai akan dicek & ditutup oleh mitra. @endif
    </p>

    {{-- Modal progress --}}
    <div x-show="progress.card" x-cloak class="fixed inset-0 z-50 bg-black/50 flex items-end md:items-center justify-center p-0 md:p-4" @keydown.escape.window="progress.card = null">
        <div class="bg-white w-full md:max-w-md rounded-t-2xl md:rounded-xl shadow-xl" @click.outside="progress.card = null">
            <div class="px-5 py-3 border-b border-slate-200 flex items-center justify-between">
                <h3 class="font-semibold text-sm">Tambah Progress <span class="text-slate-500" x-text="progress.card ? progress.card.number : ''"></span></h3>
                <button type="button" @click="progress.card = null" class="text-slate-400 hover:text-slate-600"><i class="fas fa-xmark"></i></button>
            </div>
            <div class="p-5">
                <textarea x-model="progress.message" rows="3" maxlength="1000" x-ref="progressInput"
                          placeholder="Tulis update, temuan, atau tindakan yang sudah dilakukan…"
                          class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm resize-none focus:outline-none focus:ring-2 focus:ring-emerald-400"></textarea>
                <div class="mt-3 flex justify-end gap-2">
                    <button type="button" @click="progress.card = null" class="px-4 py-2 text-sm rounded-lg border border-slate-300 text-slate-600">Batal</button>
                    <button type="button" @click="submitProgress()" :disabled="progress.sending || !progress.message.trim()"
                            class="px-4 py-2 text-sm rounded-lg bg-emerald-600 text-white font-medium hover:bg-emerald-700 disabled:opacity-50">
                        <i class="fas" :class="progress.sending ? 'fa-spinner fa-spin' : 'fa-paper-plane'"></i> Kirim
                    </button>
                </div>
            </div>
        </div>
    </div>

    {{-- Toast --}}
    <div x-show="toast.show" x-cloak x-transition
         class="fixed bottom-4 left-1/2 -translate-x-1/2 z-50 px-4 py-2.5 rounded-lg shadow-lg text-sm text-white max-w-[90vw]"
         :class="toast.ok ? 'bg-emerald-600' : 'bg-red-600'" x-text="toast.text"></div>
</div>

@push('scripts')
<script>
window.__tkKanban = @json($kanbanConfig);
function teknisiKanban() {
    const cfg = window.__tkKanban || {};
    // Matriks dari TicketKanban::moveRules('teknisi') ("from>to" => rule); fallback bila kosong.
    const MOVES = {};
    Object.keys(cfg.moveRules || {}).forEach(k => {
        const [from, to] = k.split('>');
        (MOVES[from] = MOVES[from] || []).push(to);
    });
    if (!Object.keys(MOVES).length) { MOVES.ditugaskan = ['dikerjakan']; MOVES.dikerjakan = ['selesai']; }
    const TEXT = { slate: 'text-slate-700', amber: 'text-amber-700', blue: 'text-blue-700', emerald: 'text-emerald-700', gray: 'text-gray-600' };
    const PRIO = { critical: 'bg-red-100 text-red-700', high: 'bg-orange-100 text-orange-700', medium: 'bg-amber-50 text-amber-700', low: 'bg-slate-100 text-slate-600' };
    return {
        stages: cfg.stages || {},
        stageKeys: Object.keys(cfg.stages || {}),
        board: (cfg.board && cfg.board.stages) || {},
        summary: (cfg.board && cfg.board.summary) || {},
        f: {
            q: (cfg.filters && cfg.filters.q) || '',
            type: (cfg.filters && cfg.filters.type) || '',
            only_overdue: !!(cfg.filters && cfg.filters.only_overdue),
        },
        tab: 'ditugaskan',
        loading: false,
        error: cfg.loadError || null,
        dragging: null,
        dropTarget: null,
        busy: {},
        progress: { card: null, message: '', sending: false },
        toast: { show: false, ok: true, text: '' },
        timer: null,

        init() {
            if (!this.stageKeys.includes(this.tab)) this.tab = this.stageKeys[0] || '';
            // Buka tab yang ada isinya duluan (Dikerjakan bila Ditugaskan kosong).
            if (this.count('ditugaskan') === 0 && this.count('dikerjakan') > 0) this.tab = 'dikerjakan';
            this.timer = setInterval(() => {
                if (!this.dragging && !this.progress.card && !document.hidden) this.reload(true);
            }, 30000);
        },
        count(key) { return (this.board[key] && this.board[key].count) || 0; },
        cards(key) { return (this.board[key] && this.board[key].cards) || []; },
        stageText(key) { return TEXT[(this.stages[key] || {}).color] || 'text-slate-700'; },
        prioClass(p) { return PRIO[p] || PRIO.low; },
        // Tiket ISP (reseller_id kosong): mulai kerja tetap alur lama (lihat TicketKanban::moveRule).
        movesFor(card) { return (MOVES[card.stage] || []).filter(to => to !== 'dikerjakan' || !!card.reseller_id); },
        canDrop(key) { return !!this.dragging && this.movesFor(this.dragging).includes(key); },
        url(tpl, id) { return String(tpl).replace('__ID__', encodeURIComponent(id)); },
        showLink(card) {
            const u = card.urls && card.urls.teknisi;
            if (u) {
                if (cfg.company !== 'b' || u.indexOf('c=b') >= 0) return u;
                const i = u.indexOf('#');
                const base = i < 0 ? u : u.slice(0, i), frag = i < 0 ? '' : u.slice(i);
                return base + (base.indexOf('?') < 0 ? '?' : '&') + 'c=b' + frag;
            }
            return this.url(cfg.showUrl, card.id);
        },
        phone62(card) {
            let p = String((card.customer && card.customer.phone) || '').replace(/\D/g, '');
            if (p.startsWith('0')) p = '62' + p.slice(1);
            else if (p.startsWith('8')) p = '62' + p;
            return p;
        },
        waLink(card) {
            const msg = 'Halo ' + ((card.customer && card.customer.name) || '') + ', saya teknisi terkait tiket ' + card.number + '.';
            return 'https://wa.me/' + this.phone62(card) + '?text=' + encodeURIComponent(msg);
        },
        typeIcon(card) {
            if (card.type_icon) return card.type_icon + (card.type === 'pemasangan' ? ' text-blue-600' : ' text-amber-600');
            return card.type === 'pemasangan' ? 'fas fa-screwdriver-wrench text-blue-600' : 'fas fa-triangle-exclamation text-amber-600';
        },
        mapsLink(card) {
            const c = card.customer || {};
            if (c.lat && c.lng) return 'https://www.google.com/maps/search/?api=1&query=' + encodeURIComponent(c.lat + ',' + c.lng);
            return 'https://www.google.com/maps/search/?api=1&query=' + encodeURIComponent((card.customer && card.customer.address) || '');
        },
        notify(text, ok = true) {
            this.toast = { show: true, ok, text };
            clearTimeout(this._toastT);
            this._toastT = setTimeout(() => { this.toast.show = false; }, 3500);
        },

        async reload(silent = false) {
            if (this.loading) return;
            this.loading = true;
            try {
                const u = new URL(cfg.dataUrl, window.location.origin);
                if (this.f.q) u.searchParams.set('q', this.f.q);
                if (this.f.type) u.searchParams.set('type', this.f.type);
                if (this.f.only_overdue) u.searchParams.set('only_overdue', '1');
                const r = await fetch(u, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
                const j = await r.json().catch(() => ({}));
                if (!r.ok || j.ok === false) throw new Error(j.message || 'Gagal memuat papan tugas.');
                this.board = j.stages || {};
                this.summary = j.summary || {};
                this.error = null;
            } catch (e) {
                if (!silent) this.error = e.message;
            } finally {
                this.loading = false;
            }
        },

        onDrop(key) {
            const card = this.dragging;
            this.dragging = null;
            this.dropTarget = null;
            if (card && this.movesFor(card).includes(key)) this.move(card, key);
        },

        // Hapus kartu dari tahap lama & taruh di tahap baru (optimistic); kembalikan snapshot untuk rollback.
        relocate(card, to) {
            const snap = JSON.parse(JSON.stringify(this.board));
            const from = card.stage;
            if (this.board[from]) {
                this.board[from].cards = this.board[from].cards.filter(c => c.id !== card.id);
                this.board[from].count = Math.max(0, this.board[from].count - 1);
            }
            if (this.board[to]) {
                this.board[to].cards = [Object.assign({}, card, { stage: to })].concat(this.board[to].cards);
                this.board[to].count += 1;
            }
            return snap;
        },
        replaceCard(fresh) {
            if (!fresh) return;
            Object.keys(this.board).forEach(k => {
                this.board[k].cards = this.board[k].cards.filter(c => c.id !== fresh.id);
            });
            if (this.board[fresh.stage]) this.board[fresh.stage].cards.unshift(fresh);
        },

        async move(card, to) {
            if (this.busy[card.id]) return;
            const from = card.stage;
            // "Selesaikan" butuh form (foto/ODP/redaman) — jangan pindah optimistic.
            const optimistic = to === 'dikerjakan';
            const snap = optimistic ? this.relocate(card, to) : null;
            this.busy = Object.assign({}, this.busy, { [card.id]: true });
            try {
                const r = await fetch(this.url(cfg.moveUrl, card.id), {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': cfg.csrf, 'X-Requested-With': 'XMLHttpRequest' },
                    body: JSON.stringify({ to, from, c: cfg.company || undefined }),
                });
                const j = await r.json().catch(() => ({}));
                if (j.need_form) {
                    if (snap) this.board = snap;
                    this.notify(j.message || 'Lengkapi form penyelesaian…');
                    window.location.href = j.need_form;
                    return;
                }
                if (r.status === 409 || j.conflict) {
                    if (snap) this.board = snap;
                    this.notify(j.message || 'Tiket sudah berubah, papan dimuat ulang.', false);
                    await this.reload(true);
                    return;
                }
                if (!r.ok || !j.ok) throw new Error(j.message || 'Gagal memindahkan tiket.');
                this.replaceCard(j.card);
                this.notify(j.message || 'Tiket dipindahkan.');
                if (!j.card) this.reload(true);
            } catch (e) {
                if (snap) this.board = snap;
                this.notify(e.message, false);
            } finally {
                const b = Object.assign({}, this.busy); delete b[card.id]; this.busy = b;
            }
        },

        openProgress(card) {
            this.progress = { card, message: '', sending: false };
            this.$nextTick(() => this.$refs.progressInput && this.$refs.progressInput.focus());
        },
        async submitProgress() {
            const p = this.progress;
            if (!p.card || !p.message.trim()) return;
            p.sending = true;
            try {
                const fd = new FormData();
                fd.append('_token', cfg.csrf);
                fd.append('message', p.message.trim());
                if (cfg.company) fd.append('c', cfg.company);
                // Endpoint lama (redirect back) — sukses = respons OK setelah redirect.
                const r = await fetch(this.url(cfg.progressUrl, p.card.id), {
                    method: 'POST', body: fd, credentials: 'same-origin',
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                });
                if (!r.ok) {
                    const j = await r.json().catch(() => ({}));
                    throw new Error(j.message || 'Gagal menyimpan progress.');
                }
                this.progress = { card: null, message: '', sending: false };
                this.notify('Progress berhasil ditambahkan.');
                this.reload(true);
            } catch (e) {
                p.sending = false;
                this.notify(e.message, false);
            }
        },
    };
}
</script>
@endpush
@endsection
