@extends('layouts.reseller-portal')
@section('title', 'Kanban Teknisi')
@section('header', 'Kanban Teknisi')

@push('styles')
<style>
    .kb-scroll { scroll-snap-type: x mandatory; -webkit-overflow-scrolling: touch; }
    @media (min-width: 1024px) { .kb-scroll { scroll-snap-type: none; } }
    .kb-col { scroll-snap-align: start; }
    .kb-card { -webkit-touch-callout: none; }
    .kb-drop-ok { outline: 2px dashed #60a5fa; outline-offset: -2px; background-color: rgba(219, 234, 254, .45) !important; }
    .kb-drop-no { opacity: .55; }
</style>
@endpush

@section('content')
<div x-data="resellerKanban()" x-init="init()" class="space-y-4">

    {{-- Header --}}
    <div class="flex items-start justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Kanban Teknisi</h1>
            <p class="text-gray-500 text-sm mt-1">Alur tiket gangguan &amp; pemasangan dari antrian sampai ditutup. Seret kartu untuk memindahkan tahap.</p>
        </div>
        <div class="flex items-center gap-2 flex-wrap">
            <div class="inline-flex rounded-xl border border-gray-200 bg-white p-0.5 text-sm">
                <button type="button" @click="setView('stage')"
                        :class="view === 'stage' ? 'bg-blue-600 text-white' : 'text-gray-600 hover:bg-gray-50'"
                        class="px-3 py-1.5 rounded-lg font-medium transition-colors"><i class="fas fa-table-columns mr-1"></i> Per Tahap</button>
                <button type="button" @click="setView('teknisi')"
                        :class="view === 'teknisi' ? 'bg-blue-600 text-white' : 'text-gray-600 hover:bg-gray-50'"
                        class="px-3 py-1.5 rounded-lg font-medium transition-colors"><i class="fas fa-users-gear mr-1"></i> Per Teknisi</button>
            </div>
            <button type="button" @click="refresh()" :disabled="loading"
                    class="inline-flex items-center gap-2 px-3 py-2 bg-white border border-gray-200 text-gray-600 text-sm rounded-xl hover:bg-gray-50 disabled:opacity-60">
                <i class="fas fa-rotate" :class="loading && 'fa-spin'"></i>
                <span class="hidden sm:inline" x-text="'Diperbarui ' + (lastUpdated || '-')"></span>
            </button>
        </div>
    </div>

    {{-- Ringkasan --}}
    <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
        <div class="bg-white rounded-xl border border-amber-200 p-4">
            <p class="text-xs text-amber-500 mb-1">Tiket Aktif</p>
            <p class="text-xl font-bold text-amber-700" x-text="num(board.summary?.open)"></p>
        </div>
        <button type="button" @click="f.only_overdue = !f.only_overdue; apply()"
                class="text-left bg-white rounded-xl border p-4 transition-colors"
                :class="f.only_overdue ? 'border-red-400 ring-2 ring-red-100' : 'border-red-200 hover:border-red-300'">
            <p class="text-xs text-red-500 mb-1">Lewat SLA (&gt; <span x-text="board.sla_hours || 24"></span> jam)</p>
            <p class="text-xl font-bold text-red-700" x-text="num(board.summary?.overdue)"></p>
        </button>
        <div class="bg-white rounded-xl border border-emerald-200 p-4">
            <p class="text-xs text-emerald-500 mb-1">Selesai Hari Ini</p>
            <p class="text-xl font-bold text-emerald-700" x-text="num(board.summary?.done_today)"></p>
        </div>
        <div class="bg-white rounded-xl border border-blue-200 p-4">
            <p class="text-xs text-blue-500 mb-1">Rata-rata Penyelesaian</p>
            <p class="text-xl font-bold text-blue-700" x-text="hours(board.summary?.avg_resolve_hours)"></p>
        </div>
    </div>

    {{-- Filter --}}
    <form @submit.prevent="apply()" class="bg-white rounded-xl border border-gray-200 p-3 flex items-center gap-2 flex-wrap">
        <input type="text" x-model="f.q" @input.debounce.500ms="apply()" placeholder="Cari no. tiket / judul / pelanggan / HP…"
               class="flex-1 min-w-[200px] px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
        <select x-model="f.type" @change="apply()" class="px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            <option value="">— Semua Jenis —</option>
            <option value="gangguan">Gangguan</option>
            <option value="pemasangan">Pemasangan</option>
        </select>
        <select x-model="f.teknisi_id" @change="apply()" class="px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            <option value="">— Semua Teknisi —</option>
            <template x-for="t in teknisiList()" :key="t.id">
                <option :value="String(t.id)" x-text="t.name" :selected="String(t.id) === String(f.teknisi_id)"></option>
            </template>
        </select>
        <select x-model="f.priority" @change="apply()" class="px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            <option value="">— Semua Prioritas —</option>
            <option value="critical">Kritis</option>
            <option value="high">Tinggi</option>
            <option value="medium">Sedang</option>
            <option value="low">Rendah</option>
        </select>
        @if($zones->isNotEmpty())
        <select x-model="f.zone_id" @change="apply()" class="px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            <option value="">— Semua Zona —</option>
            @foreach($zones as $z)
            <option value="{{ $z->id }}">{{ $z->name }}</option>
            @endforeach
        </select>
        @endif
        <select x-model="f.closed_days" @change="apply()" title="Tampilkan tiket ditutup dalam N hari terakhir"
                class="px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            <option value="0">Sembunyikan Ditutup</option>
            <option value="1">Ditutup 1 hari</option>
            <option value="3">Ditutup 3 hari</option>
            <option value="7">Ditutup 7 hari</option>
            <option value="14">Ditutup 14 hari</option>
            <option value="30">Ditutup 30 hari</option>
        </select>
        <label class="inline-flex items-center gap-2 px-3 py-2 text-sm text-gray-600 cursor-pointer">
            <input type="checkbox" x-model="f.only_overdue" @change="apply()" class="rounded border-gray-300 text-red-600 focus:ring-red-500">
            Hanya lewat SLA
        </label>
        <button type="button" x-show="hasFilter()" x-cloak @click="resetFilter()" class="px-3 py-2 text-gray-500 text-sm hover:text-gray-700">
            <i class="fas fa-times mr-1"></i> Reset
        </button>
    </form>

    {{-- ===== Tampilan Per Tahap ===== --}}
    <div x-show="view === 'stage'" class="kb-scroll flex gap-3 overflow-x-auto pb-3 -mx-4 px-4 lg:mx-0 lg:px-0">
        <template x-for="key in visibleStages()" :key="key">
            <section class="kb-col shrink-0 w-[85%] sm:w-72 lg:w-auto lg:flex-1 lg:min-w-[240px] flex flex-col rounded-xl border bg-gray-100/70"
                     :class="[style(key).border, dropClass(key, null)]"
                     @dragover="onDragOver($event, key, null)"
                     @dragleave="onDragLeave($event, key, null)"
                     @drop.prevent="onDrop($event, key, null)">
                <header class="flex items-center gap-2 px-3 py-2.5 rounded-t-xl" :class="style(key).head">
                    <i :class="meta(key).icon || 'fas fa-circle'" class="text-xs"></i>
                    <span class="text-sm font-semibold truncate" x-text="meta(key).label"></span>
                    <span class="ml-auto px-2 py-0.5 text-xs font-semibold rounded-full bg-white/70" x-text="col(key).count"></span>
                </header>
                <div class="flex-1 p-2 space-y-2 min-h-[120px] lg:max-h-[68vh] lg:overflow-y-auto">
                    <template x-for="card in col(key).cards" :key="card.id">
                        <div x-data="{ stageKey: key, laneId: null }">
                            @include('reseller_portal.kanban.card')
                        </div>
                    </template>
                    <p x-show="!col(key).cards.length" class="text-center text-xs text-gray-400 py-8">
                        <i class="fas fa-inbox block text-2xl text-gray-300 mb-2"></i> Kosong
                    </p>
                    <p x-show="col(key).count > col(key).cards.length" class="text-center text-[11px] text-gray-400 py-1"
                       x-text="'Menampilkan ' + col(key).cards.length + ' dari ' + col(key).count + ' tiket — persempit filter'"></p>
                </div>
            </section>
        </template>
    </div>

    {{-- ===== Tampilan Per Teknisi (swimlane) ===== --}}
    <div x-show="view === 'teknisi'" x-cloak class="space-y-3">
        <template x-for="lane in lanes()" :key="lane.key">
            <div class="bg-white rounded-xl border border-gray-200 overflow-hidden">
                <div class="flex items-center gap-3 px-4 py-2.5 border-b border-gray-100 bg-gray-50">
                    <span class="w-8 h-8 rounded-full text-xs font-semibold flex items-center justify-center"
                          :class="lane.id ? 'bg-indigo-100 text-indigo-700' : 'bg-gray-200 text-gray-500'" x-text="lane.initials"></span>
                    <div class="min-w-0">
                        <p class="text-sm font-semibold text-gray-800 truncate">
                            <span x-text="lane.name"></span>
                            <span x-show="lane.id && lane.active === false" class="ml-1 text-[10px] px-1.5 py-0.5 rounded bg-gray-100 text-gray-500">nonaktif</span>
                        </p>
                        <p class="text-[11px] text-gray-500" x-show="lane.id">
                            <span x-text="(lane.ditugaskan || 0) + ' ditugaskan'"></span> ·
                            <span x-text="(lane.dikerjakan || 0) + ' dikerjakan'"></span> ·
                            <span x-text="(lane.selesai_bulan_ini || 0) + ' selesai bulan ini'"></span>
                            <span x-show="lane.overdue > 0" class="text-red-600 font-medium" x-text="' · ' + lane.overdue + ' lewat SLA'"></span>
                        </p>
                        <p class="text-[11px] text-gray-500" x-show="!lane.id">Tiket di antrian yang belum punya teknisi</p>
                    </div>
                    <a x-show="lane.phone" :href="'tel:' + lane.phone" class="ml-auto text-gray-400 hover:text-blue-600" title="Telepon teknisi"><i class="fas fa-phone"></i></a>
                </div>
                <div class="kb-scroll flex gap-2 overflow-x-auto p-2">
                    <template x-for="key in visibleStages()" :key="lane.key + '-' + key">
                        <div class="kb-col shrink-0 w-[80%] sm:w-64 lg:w-auto lg:flex-1 lg:min-w-[200px] rounded-lg border bg-gray-50"
                             :class="[style(key).border, dropClass(key, lane.id)]"
                             @dragover="onDragOver($event, key, lane.id)"
                             @dragleave="onDragLeave($event, key, lane.id)"
                             @drop.prevent="onDrop($event, key, lane.id)">
                            <div class="flex items-center gap-1.5 px-2.5 py-1.5 text-xs font-semibold rounded-t-lg" :class="style(key).head">
                                <i :class="meta(key).icon || 'fas fa-circle'" class="text-[10px]"></i>
                                <span class="truncate" x-text="meta(key).label"></span>
                                <span class="ml-auto" x-text="laneCards(lane.id, key).length"></span>
                            </div>
                            <div class="p-1.5 space-y-1.5 min-h-[70px]">
                                <template x-for="card in laneCards(lane.id, key)" :key="lane.key + '-' + card.id">
                                    <div x-data="{ stageKey: key, laneId: lane.id }">
                                        @include('reseller_portal.kanban.card')
                                    </div>
                                </template>
                            </div>
                        </div>
                    </template>
                </div>
            </div>
        </template>
        <p class="text-[11px] text-gray-400 px-1"><i class="fas fa-circle-info"></i> Seret kartu ke kolom "Ditugaskan" pada baris teknisi lain untuk mengganti teknisi. Kartu dengan beberapa teknisi muncul di setiap baris teknisinya.</p>
    </div>

    {{-- ===== Sheet "Pindahkan ke…" (long-press / tombol ⋮) ===== --}}
    <div x-show="sheet.open" x-cloak class="fixed inset-0 z-50 flex items-end sm:items-center justify-center" @keydown.escape.window="sheet.open = false">
        <div class="absolute inset-0 bg-black/40" @click="sheet.open = false"></div>
        <div class="relative w-full sm:max-w-sm bg-white rounded-t-2xl sm:rounded-2xl shadow-xl p-4 pb-6"
             x-show="sheet.open" x-transition.opacity>
            <div class="w-10 h-1 rounded-full bg-gray-300 mx-auto mb-3 sm:hidden"></div>
            <p class="text-xs text-gray-400 font-mono" x-text="sheet.card?.number"></p>
            <p class="text-sm font-semibold text-gray-800 mb-3 line-clamp-2" x-text="sheet.card?.title"></p>
            <p class="text-[11px] uppercase tracking-wide text-gray-400 mb-1.5">Pindahkan ke…</p>
            <div class="space-y-1.5">
                <template x-for="opt in sheetOptions()" :key="opt.key">
                    <button type="button" @click="sheetPick(opt)"
                            class="w-full flex items-center gap-3 px-3 py-2.5 rounded-xl border border-gray-200 text-left text-sm hover:bg-gray-50">
                        <span class="w-7 h-7 rounded-lg flex items-center justify-center text-xs" :class="style(opt.to).head"><i :class="meta(opt.to).icon"></i></span>
                        <span class="flex-1">
                            <span class="block font-medium text-gray-800" x-text="opt.label"></span>
                            <span class="block text-[11px] text-gray-500" x-text="meta(opt.to).label"></span>
                        </span>
                        <i class="fas fa-chevron-right text-xs text-gray-300"></i>
                    </button>
                </template>
                <p x-show="!sheetOptions().length" class="text-sm text-gray-400 text-center py-3">Tidak ada perpindahan yang tersedia untuk tiket ini.</p>
            </div>
            <button type="button" @click="const c = sheet.card; sheet.open = false; openDrawer(c)"
                    class="mt-3 w-full px-3 py-2 text-sm text-blue-600 hover:bg-blue-50 rounded-xl"><i class="fas fa-eye mr-1"></i> Lihat Detail</button>
        </div>
    </div>

    {{-- ===== Modal konfirmasi pindah ===== --}}
    <div x-show="modal.open" x-cloak class="fixed inset-0 z-[60] flex items-end sm:items-center justify-center p-0 sm:p-4" @keydown.escape.window="closeModal()">
        <div class="absolute inset-0 bg-black/40" @click="closeModal()"></div>
        <div class="relative w-full sm:max-w-lg bg-white rounded-t-2xl sm:rounded-2xl shadow-xl flex flex-col max-h-[90vh]">
            <div class="px-5 py-4 border-b border-gray-100 flex items-start gap-3">
                <span class="w-9 h-9 rounded-xl flex items-center justify-center" :class="style(modal.to).head"><i :class="meta(modal.to).icon"></i></span>
                <div class="min-w-0 flex-1">
                    <h3 class="text-base font-semibold text-gray-800" x-text="modal.rule?.label || ('Pindahkan ke ' + meta(modal.to).label)"></h3>
                    <p class="text-xs text-gray-500 truncate">
                        <span class="font-mono" x-text="modal.card?.number"></span> ·
                        <span x-text="meta(modal.from).label"></span> <i class="fas fa-arrow-right mx-0.5 text-[10px]"></i> <span x-text="meta(modal.to).label"></span>
                    </p>
                </div>
                <button type="button" @click="closeModal()" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
            </div>

            <div class="px-5 py-4 space-y-4 overflow-y-auto">
                <p class="text-sm text-gray-700 font-medium line-clamp-2" x-text="modal.card?.title"></p>

                <template x-if="modal.blockActivate">
                    <div class="bg-amber-50 border border-amber-200 text-amber-800 text-sm rounded-xl px-3 py-2.5">
                        <p><i class="fas fa-triangle-exclamation mr-1"></i> Pelanggan pemasangan ini belum diaktifkan. Aktifkan pelanggan dulu sebelum tiket ditutup.</p>
                        <a :href="modal.card?.urls?.reseller" class="inline-flex items-center gap-1.5 mt-2 px-3 py-1.5 text-xs font-medium rounded-lg bg-emerald-600 text-white hover:bg-emerald-700">
                            <i class="fas fa-user-check"></i> Buka &amp; Aktifkan Pelanggan
                        </a>
                    </div>
                </template>

                <div x-show="modal.showTeknisi">
                    <label class="block text-xs font-medium text-gray-600 mb-1.5">
                        Teknisi <span x-show="modal.rule?.needs_teknisi" class="text-red-500">*</span>
                        <span class="font-normal text-gray-400">(beban: ditugaskan / dikerjakan)</span>
                    </label>
                    <div class="max-h-56 overflow-y-auto border border-gray-200 rounded-xl divide-y divide-gray-100">
                        <template x-for="t in teknisiList(true)" :key="t.id">
                            <label class="flex items-center gap-3 px-3 py-2 cursor-pointer hover:bg-gray-50">
                                <input type="checkbox" :value="t.id" :checked="modal.technician_ids.includes(t.id)" @change="toggleTech(t.id)"
                                       class="rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                                <span class="w-7 h-7 rounded-full bg-indigo-100 text-indigo-700 text-[11px] font-semibold flex items-center justify-center" x-text="t.initials"></span>
                                <span class="flex-1 text-sm text-gray-800 truncate" x-text="t.name"></span>
                                <span class="text-[11px] text-gray-500 whitespace-nowrap">
                                    <span x-text="(t.ditugaskan ?? 0) + ' / ' + (t.dikerjakan ?? 0)"></span>
                                    <span x-show="t.overdue > 0" class="ml-1 text-red-600"><i class="fas fa-fire"></i> <span x-text="t.overdue"></span></span>
                                </span>
                            </label>
                        </template>
                        <p x-show="!teknisiList(true).length" class="px-3 py-4 text-sm text-gray-400 text-center">
                            Belum ada teknisi aktif. <a href="{{ route('reseller.teknisi.index') }}" class="text-blue-600 hover:underline">Tambah teknisi</a>
                        </p>
                    </div>
                </div>

                <div x-show="!modal.blockActivate">
                    <label class="block text-xs font-medium text-gray-600 mb-1.5">
                        Catatan <span x-show="modal.rule?.needs_note" class="text-red-500">*</span>
                        <span x-show="!modal.rule?.needs_note" class="font-normal text-gray-400">(opsional)</span>
                    </label>
                    <textarea x-model="modal.note" rows="3" maxlength="1000" x-ref="modalNote"
                              :placeholder="notePlaceholder()"
                              class="w-full px-3 py-2 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"></textarea>
                </div>

                <p x-show="modal.error" class="text-sm text-red-600" x-text="modal.error"></p>
            </div>

            <div class="px-5 py-3 border-t border-gray-100 flex justify-end gap-2">
                <button type="button" @click="closeModal()" class="px-4 py-2 text-sm text-gray-600 hover:bg-gray-100 rounded-xl">Batal</button>
                <button type="button" @click="submitModal()" x-show="!modal.blockActivate"
                        class="px-4 py-2 text-sm font-medium text-white bg-blue-600 hover:bg-blue-700 rounded-xl disabled:opacity-60"
                        :disabled="!modalValid()">
                    <i class="fas fa-check mr-1"></i> <span x-text="modal.rule?.label || 'Pindahkan'"></span>
                </button>
            </div>
        </div>
    </div>

    {{-- ===== Drawer detail ===== --}}
    <div x-show="drawer.open" x-cloak class="fixed inset-0 z-50" @keydown.escape.window="if (!modal.open) closeDrawer()">
        <div class="absolute inset-0 bg-black/30" @click="closeDrawer()"></div>
        <aside class="absolute right-0 top-0 h-full w-full sm:max-w-md bg-white shadow-2xl flex flex-col"
               x-show="drawer.open" x-transition:enter="transition ease-out duration-200" x-transition:enter-start="translate-x-full" x-transition:enter-end="translate-x-0">
            <div class="px-5 py-4 border-b border-gray-100 flex items-start gap-3">
                <div class="min-w-0 flex-1">
                    <p class="font-mono text-xs text-blue-700" x-text="dcard()?.number"></p>
                    <h3 class="text-base font-semibold text-gray-800 leading-snug" x-text="dcard()?.title"></h3>
                    <div class="flex flex-wrap items-center gap-1.5 mt-1.5" x-show="dcard()">
                        <span class="inline-flex items-center gap-1 px-2 py-0.5 text-xs rounded-full" :class="style(dcard()?.stage).head">
                            <i :class="meta(dcard()?.stage).icon"></i> <span x-text="meta(dcard()?.stage).label"></span>
                        </span>
                        <span class="px-2 py-0.5 text-xs rounded" :class="dcard()?.type === 'pemasangan' ? 'bg-blue-100 text-blue-700' : 'bg-amber-100 text-amber-700'" x-text="dcard()?.type_label"></span>
                        <span class="px-2 py-0.5 text-xs rounded" :class="dcard()?.priority_color" x-text="dcard()?.priority_label"></span>
                        <span x-show="dcard()?.overdue && dcard()?.stage !== 'ditutup'" class="px-2 py-0.5 text-xs rounded bg-red-100 text-red-700"><i class="fas fa-fire"></i> Lewat SLA</span>
                    </div>
                </div>
                <button type="button" @click="closeDrawer()" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
            </div>

            <div class="flex-1 overflow-y-auto px-5 py-4 space-y-5">
                <div x-show="drawer.loading" class="text-center text-sm text-gray-400 py-8"><i class="fas fa-spinner fa-spin mr-1"></i> Memuat…</div>

                <template x-if="drawer.data">
                    <div class="space-y-5">
                        {{-- Aksi cepat --}}
                        <div class="flex flex-wrap gap-2">
                            <template x-for="to in (drawer.data.allowed || [])" :key="to">
                                <button type="button" @click="openMove(drawer.data, drawer.data.stage, to, null)"
                                        class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-lg border border-gray-200 hover:bg-gray-50">
                                    <i :class="meta(to).icon" class="text-gray-500"></i>
                                    <span x-text="moveLabel(drawer.data, drawer.data.stage, to)"></span>
                                </button>
                            </template>
                            <template x-if="drawer.data.type === 'pemasangan' && drawer.data.stage === 'selesai' && drawer.data.activated === false">
                                <a :href="drawer.data.urls?.reseller" class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-lg bg-emerald-600 text-white hover:bg-emerald-700">
                                    <i class="fas fa-user-check"></i> Aktifkan Pelanggan
                                </a>
                            </template>
                            <a :href="drawer.data.urls?.reseller" class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-lg bg-blue-600 text-white hover:bg-blue-700">
                                <i class="fas fa-up-right-from-square"></i> Halaman Tiket
                            </a>
                        </div>

                        {{-- Pelanggan --}}
                        <div class="rounded-xl border border-gray-200 p-3 text-sm space-y-1" x-show="drawer.data.customer?.name">
                            <p class="text-[11px] uppercase tracking-wide text-gray-400">Pelanggan</p>
                            <p class="font-medium text-gray-800" x-text="drawer.data.customer?.name"></p>
                            <p class="text-gray-600 text-xs" x-show="drawer.data.customer?.address" x-text="drawer.data.customer?.address"></p>
                            <p class="text-gray-500 text-xs" x-show="drawer.data.customer?.zone || drawer.data.customer?.odp"
                               x-text="[drawer.data.customer?.zone ? 'Zona ' + drawer.data.customer.zone : null, drawer.data.customer?.odp ? 'ODP ' + drawer.data.customer.odp : null].filter(Boolean).join(' · ')"></p>
                            <div class="flex flex-wrap gap-2 pt-1.5">
                                <a x-show="drawer.data.customer?.phone" :href="'tel:' + drawer.data.customer?.phone" class="inline-flex items-center gap-1 px-2.5 py-1 text-xs rounded-lg bg-gray-100 text-gray-700 hover:bg-gray-200"><i class="fas fa-phone"></i> <span x-text="drawer.data.customer?.phone"></span></a>
                                <a x-show="drawer.data.customer?.phone" :href="waLink(drawer.data.customer?.phone)" target="_blank" rel="noopener" class="inline-flex items-center gap-1 px-2.5 py-1 text-xs rounded-lg bg-green-100 text-green-700 hover:bg-green-200"><i class="fab fa-whatsapp"></i> WhatsApp</a>
                                <a x-show="drawer.data.customer?.lat && drawer.data.customer?.lng" :href="'https://www.google.com/maps?q=' + drawer.data.customer?.lat + ',' + drawer.data.customer?.lng" target="_blank" rel="noopener" class="inline-flex items-center gap-1 px-2.5 py-1 text-xs rounded-lg bg-blue-100 text-blue-700 hover:bg-blue-200"><i class="fas fa-map-location-dot"></i> Peta</a>
                            </div>
                        </div>

                        {{-- Teknisi --}}
                        <div>
                            <div class="flex items-center justify-between mb-1.5">
                                <p class="text-[11px] uppercase tracking-wide text-gray-400">Teknisi</p>
                                <button type="button" x-show="(drawer.data.allowed || []).includes('ditugaskan') && drawer.data.stage === 'ditugaskan'"
                                        @click="openMove(drawer.data, 'ditugaskan', 'ditugaskan', null)" class="text-xs text-blue-600 hover:underline">Ganti teknisi</button>
                            </div>
                            <div class="flex flex-wrap gap-2">
                                <template x-for="tk in (drawer.data.technicians || [])" :key="tk.id">
                                    <span class="inline-flex items-center gap-1.5 pl-1 pr-2.5 py-1 rounded-full bg-indigo-50 text-indigo-700 text-xs">
                                        <span class="w-5 h-5 rounded-full bg-indigo-200 text-[10px] font-semibold flex items-center justify-center" x-text="tk.initials"></span>
                                        <span x-text="tk.name"></span>
                                    </span>
                                </template>
                                <span x-show="!(drawer.data.technicians || []).length" class="text-sm italic text-gray-400">Belum ditugaskan</span>
                            </div>
                        </div>

                        {{-- Deskripsi --}}
                        <div x-show="drawer.data.description || drawer.data.complaint_type">
                            <p class="text-[11px] uppercase tracking-wide text-gray-400 mb-1">Keterangan</p>
                            <p class="text-xs text-gray-500 mb-1" x-show="drawer.data.complaint_type"><i class="fas fa-tag mr-1"></i><span x-text="drawer.data.complaint_type"></span></p>
                            <p class="text-sm text-gray-700 whitespace-pre-line" x-text="drawer.data.description"></p>
                        </div>

                        <div class="grid grid-cols-2 gap-2 text-xs">
                            <div class="rounded-lg bg-gray-50 px-3 py-2"><p class="text-gray-400">Dibuat</p><p class="text-gray-700 font-medium" x-text="drawer.data.created_label"></p></div>
                            <div class="rounded-lg bg-gray-50 px-3 py-2"><p class="text-gray-400">Umur tiket</p><p class="font-medium" :class="drawer.data.overdue ? 'text-red-600' : 'text-gray-700'" x-text="drawer.data.age_label"></p></div>
                        </div>

                        {{-- Foto --}}
                        <div x-show="(drawer.data.photos_list || []).length">
                            <p class="text-[11px] uppercase tracking-wide text-gray-400 mb-1.5">Foto</p>
                            <div class="grid grid-cols-3 gap-2">
                                <template x-for="ph in (drawer.data.photos_list || [])" :key="ph.url">
                                    <button type="button" @click="viewPhoto(ph)" class="group text-left">
                                        <img :src="ph.url" :alt="ph.label" loading="lazy" class="w-full h-20 object-cover rounded-lg border border-gray-200 group-hover:opacity-90">
                                        <span class="block text-[10px] text-gray-500 mt-0.5 truncate" x-text="ph.label"></span>
                                    </button>
                                </template>
                            </div>
                        </div>

                        {{-- Progres --}}
                        <div>
                            <p class="text-[11px] uppercase tracking-wide text-gray-400 mb-2">Progres Terakhir</p>
                            <ol class="relative border-l border-gray-200 ml-1.5 space-y-3">
                                <template x-for="(p, i) in (drawer.data.progress || [])" :key="i">
                                    <li class="ml-4">
                                        <span class="absolute -left-1.5 w-3 h-3 rounded-full border-2 border-white" :class="i === 0 ? 'bg-blue-500' : 'bg-gray-300'"></span>
                                        <p class="text-xs text-gray-500"><span class="font-medium text-gray-700" x-text="p.by"></span> · <span x-text="p.at_label"></span></p>
                                        <p class="text-sm text-gray-700 whitespace-pre-line" x-text="p.text"></p>
                                    </li>
                                </template>
                            </ol>
                            <p x-show="!(drawer.data.progress || []).length" class="text-sm text-gray-400">Belum ada progres.</p>
                        </div>
                    </div>
                </template>
            </div>
        </aside>
    </div>

    {{-- Toast --}}
    <div class="fixed bottom-4 right-4 left-4 sm:left-auto z-[70] flex flex-col items-end gap-2 pointer-events-none">
        <template x-for="t in toasts" :key="t.id">
            <div class="pointer-events-auto max-w-sm w-full sm:w-auto px-4 py-2.5 rounded-xl shadow-lg text-sm text-white flex items-start gap-2"
                 :class="{ 'bg-emerald-600': t.type === 'success', 'bg-red-600': t.type === 'error', 'bg-amber-600': t.type === 'warning', 'bg-gray-800': t.type === 'info' }"
                 x-transition.opacity>
                <i class="fas mt-0.5" :class="{ 'fa-circle-check': t.type === 'success', 'fa-circle-exclamation': t.type === 'error', 'fa-triangle-exclamation': t.type === 'warning', 'fa-circle-info': t.type === 'info' }"></i>
                <span class="flex-1">
                    <span x-text="t.msg"></span>
                    <a x-show="t.link" :href="t.link?.url" class="ml-1 underline font-semibold whitespace-nowrap" x-text="t.link?.label"></a>
                </span>
            </div>
        </template>
    </div>
</div>
@endsection

@push('scripts')
@php
    $kbUrls = [
        'data' => route('reseller.kanban.data'),
        'move' => route('reseller.kanban.move', ['ticket' => '__ID__']),
        'card' => route('reseller.kanban.card', ['ticket' => '__ID__']),
        'page' => route('reseller.kanban'),
    ];
@endphp
<script>
function resellerKanban() {
    const URLS = @json($kbUrls);
    const STAGES = @json($stages);
    const RULES  = @json($rules);
    const INITIAL = @json($board);
    const INITIAL_F = @json($f);
    const STYLE = {
        slate:   { head: 'bg-slate-200 text-slate-700',     border: 'border-slate-200' },
        amber:   { head: 'bg-amber-100 text-amber-800',     border: 'border-amber-200' },
        blue:    { head: 'bg-blue-100 text-blue-800',       border: 'border-blue-200' },
        emerald: { head: 'bg-emerald-100 text-emerald-800', border: 'border-emerald-200' },
        gray:    { head: 'bg-gray-200 text-gray-600',       border: 'border-gray-200' },
    };
    const VIEW_KEY = 'rs-kanban-view';
    const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content || '';

    return {
        board: INITIAL,
        f: {
            q: INITIAL_F.q || '', type: INITIAL_F.type || '', teknisi_id: INITIAL_F.teknisi_id ? String(INITIAL_F.teknisi_id) : '',
            priority: INITIAL_F.priority || '', zone_id: INITIAL_F.zone_id ? String(INITIAL_F.zone_id) : '',
            closed_days: String(INITIAL_F.closed_days ?? 7), only_overdue: !!INITIAL_F.only_overdue,
        },
        view: 'stage',
        loading: false,
        lastUpdated: INITIAL.generated_label || '',
        reqSeq: 0,
        pending: [],
        drag: null,
        over: null,
        isTouchDevice: ('ontouchstart' in window) || navigator.maxTouchPoints > 0,
        lpTimer: null,
        suppressClickUntil: 0,
        sheet: { open: false, card: null, stage: null },
        modal: { open: false, card: null, from: null, to: null, rule: null, technician_ids: [], note: '', error: '', showTeknisi: false, blockActivate: false },
        drawer: { open: false, loading: false, id: null, data: null },
        toasts: [],
        toastSeq: 0,

        init() {
            try { const v = localStorage.getItem(VIEW_KEY); if (v === 'teknisi' || v === 'stage') this.view = v; } catch (e) {}
            setInterval(() => { if (!this.isBusy()) this.refresh(true); }, 30000);
            document.addEventListener('visibilitychange', () => { if (!document.hidden && !this.isBusy()) this.refresh(true); });
        },

        // ---------- helpers ----------
        meta(key) { return STAGES[key] || { label: key || '-', color: 'gray', icon: 'fas fa-circle' }; },
        style(key) { return STYLE[this.meta(key).color] || STYLE.gray; },
        col(key) {
            const c = this.board.stages && this.board.stages[key];
            return c ? c : { count: 0, cards: [] };
        },
        visibleStages() {
            return Object.keys(STAGES).filter(k => k !== 'ditutup' || String(this.f.closed_days) !== '0');
        },
        num(v) { return (v ?? 0).toLocaleString('id-ID'); },
        hours(v) {
            if (v === null || v === undefined || v === '') return '—';
            const n = Number(v);
            if (n < 1) return Math.round(n * 60) + ' mnt';
            return n.toLocaleString('id-ID', { maximumFractionDigits: 1 }) + ' jam';
        },
        isPending(id) { return this.pending.includes(id); },
        isBusy() { return !!(this.drag || this.drawer.open || this.modal.open || this.sheet.open || this.pending.length || document.hidden); },
        teknisiList(activeOnly = false) {
            const opts = this.board.teknisi || [];
            const load = {};
            (this.board.workload || []).forEach(w => { load[w.id] = w; });
            const list = opts.map(t => Object.assign({}, load[t.id] || {}, t, { active: true }));
            if (!activeOnly) {
                (this.board.workload || []).forEach(w => { if (!list.some(t => t.id === w.id)) list.push(Object.assign({}, w)); });
            }
            return list;
        },
        waLink(phone) {
            let p = String(phone || '').replace(/\D/g, '');
            if (p.startsWith('0')) p = '62' + p.slice(1);
            return 'https://wa.me/' + p;
        },
        viewPhoto(ph) {
            if (typeof window.openPhotoModal === 'function') window.openPhotoModal(ph.url, ph.label);
            else window.open(ph.url, '_blank');
        },
        toast(msg, type = 'info', link = null) {
            const id = ++this.toastSeq;
            this.toasts.push({ id, msg, type, link });
            setTimeout(() => { this.toasts = this.toasts.filter(t => t.id !== id); }, (type === 'error' || link) ? 7000 : 3500);
        },

        // ---------- filter & data ----------
        hasFilter() {
            const f = this.f;
            return !!(f.q || f.type || f.teknisi_id || f.priority || f.zone_id || f.only_overdue || String(f.closed_days) !== '7');
        },
        resetFilter() {
            this.f = { q: '', type: '', teknisi_id: '', priority: '', zone_id: '', closed_days: '7', only_overdue: false };
            this.apply();
        },
        query() {
            const p = new URLSearchParams();
            Object.entries(this.f).forEach(([k, v]) => {
                if (k === 'only_overdue') { if (v) p.set(k, '1'); return; }
                if (k === 'closed_days') { if (String(v) !== '7') p.set(k, v); return; }
                if (v !== '' && v !== null && v !== undefined) p.set(k, v);
            });
            return p.toString();
        },
        apply() {
            const qs = this.query();
            try { history.replaceState(null, '', URLS.page + (qs ? '?' + qs : '')); } catch (e) {}
            this.refresh();
        },
        async refresh(silent = false) {
            const seq = ++this.reqSeq;
            if (!silent) this.loading = true;
            try {
                const qs = this.query();
                const res = await fetch(URLS.data + (qs ? '?' + qs : ''), { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
                if (!res.ok) throw new Error('HTTP ' + res.status);
                const data = await res.json();
                // Abaikan respons lama / respons yang tiba saat pengguna sedang menyeret / memindahkan kartu.
                if (seq !== this.reqSeq || (silent && this.isBusy())) return;
                this.board = data;
                this.lastUpdated = data.generated_label || new Date().toLocaleTimeString('id-ID');
            } catch (e) {
                if (!silent) this.toast('Gagal memuat papan. Periksa koneksi lalu coba lagi.', 'error');
            } finally {
                if (seq === this.reqSeq) this.loading = false;
            }
        },

        // ---------- aturan pindah (cermin UI; server tetap penentu) ----------
        rule(from, to) { return RULES[from + '>' + to] || null; },
        canMove(card, from, to, laneId) {
            if (!card || !to) return false;
            if (Array.isArray(card.allowed)) {
                if (from === to) return to === 'ditugaskan' && card.allowed.includes('ditugaskan') && laneId != null;
                return card.allowed.includes(to);
            }
            if (from === to) {
                // Ganti teknisi: hanya lewat lane teknisi lain di tampilan Per Teknisi.
                return to === 'ditugaskan' && laneId != null && !!this.rule(from, to)
                    && !(card.technicians || []).some(t => t.id === laneId);
            }
            const r = this.rule(from, to);
            if (!r || r.need_form) return false;
            if (to === 'ditutup' && from !== 'selesai' && card.type !== 'gangguan') return false;
            return true;
        },
        moveLabel(card, from, to) {
            const r = this.rule(from, to);
            if (from === to && to === 'ditugaskan') return (r && r.label) || 'Ganti teknisi';
            return (r && r.label) || ('Pindah ke ' + this.meta(to).label);
        },

        // ---------- drag & drop (HTML5) ----------
        onDragStart(ev, card, stage, laneId) {
            this.drag = { card, from: stage, laneId };
            try {
                ev.dataTransfer.effectAllowed = 'move';
                ev.dataTransfer.setData('text/plain', String(card.id));
            } catch (e) {}
        },
        onDragEnd() { this.drag = null; this.over = null; },
        onDragOver(ev, key, laneId) {
            if (!this.drag) return;
            if (this.canMove(this.drag.card, this.drag.from, key, laneId)) {
                ev.preventDefault();
                try { ev.dataTransfer.dropEffect = 'move'; } catch (e) {}
                this.over = key + '|' + laneId;
            }
        },
        onDragLeave(ev, key, laneId) {
            if (ev.currentTarget.contains(ev.relatedTarget)) return;
            if (this.over === key + '|' + laneId) this.over = null;
        },
        onDrop(ev, key, laneId) {
            const d = this.drag;
            this.drag = null; this.over = null;
            if (!d || !this.canMove(d.card, d.from, key, laneId)) return;
            this.openMove(d.card, d.from, key, laneId);
        },
        dropClass(key, laneId) {
            if (!this.drag) return '';
            if (this.over === key + '|' + laneId) return 'kb-drop-ok';
            if (key === this.drag.from && (laneId === this.drag.laneId || this.view === 'stage')) return '';
            return this.canMove(this.drag.card, this.drag.from, key, laneId) ? '' : 'kb-drop-no';
        },

        // ---------- touch: long-press → sheet ----------
        onTouchStart(ev, card, stage) {
            this.cancelLongPress();
            this.lpTimer = setTimeout(() => {
                this.lpTimer = null;
                this.suppressClickUntil = Date.now() + 600;
                try { navigator.vibrate && navigator.vibrate(15); } catch (e) {}
                this.openSheet(card, stage);
            }, 450);
        },
        cancelLongPress() { if (this.lpTimer) { clearTimeout(this.lpTimer); this.lpTimer = null; } },
        onCardClick(card) {
            if (Date.now() < this.suppressClickUntil) return;
            this.openDrawer(card);
        },
        openSheet(card, stage) {
            this.sheet = { open: true, card, stage: stage || card.stage };
        },
        sheetOptions() {
            const c = this.sheet.card;
            if (!c) return [];
            const from = this.sheet.stage || c.stage;
            const out = [];
            Object.keys(STAGES).forEach(to => {
                if (to === from) {
                    if (to === 'ditugaskan' && this.rule(from, to)) out.push({ key: 'reassign', to, label: this.moveLabel(c, from, to) });
                    return;
                }
                if (this.canMove(c, from, to, null)) out.push({ key: to, to, label: this.moveLabel(c, from, to) });
            });
            return out;
        },
        sheetPick(opt) {
            const c = this.sheet.card, from = this.sheet.stage || c.stage;
            this.sheet.open = false;
            this.openMove(c, from, opt.to, null);
        },

        // ---------- modal pindah ----------
        openMove(card, from, to, laneId) {
            const rule = this.rule(from, to) || { label: this.moveLabel(card, from, to), needs_teknisi: false, needs_note: false };
            const current = (card.technicians || []).map(t => t.id);
            let ids = [];
            if (laneId != null) ids = from === to ? [laneId] : Array.from(new Set([laneId].concat(to === 'ditugaskan' && from !== 'antrian' ? current : [])));
            else if (to === 'ditugaskan' || to === 'dikerjakan') ids = current.slice();
            const showTeknisi = !!rule.needs_teknisi || (from === 'antrian' && to === 'dikerjakan');
            this.modal = {
                open: true, card, from, to, rule,
                technician_ids: ids, note: '', error: '', showTeknisi,
                blockActivate: to === 'ditutup' && card.type === 'pemasangan' && card.activated === false,
            };
            if (rule.needs_note) this.$nextTick(() => { try { this.$refs.modalNote.focus(); } catch (e) {} });
        },
        closeModal() { this.modal.open = false; },
        toggleTech(id) {
            const i = this.modal.technician_ids.indexOf(id);
            if (i >= 0) this.modal.technician_ids.splice(i, 1); else this.modal.technician_ids.push(id);
        },
        notePlaceholder() {
            const m = this.modal;
            if (m.from === 'selesai' && m.to === 'dikerjakan') return 'Alasan dikembalikan / yang perlu diperbaiki teknisi…';
            if (m.from === 'dikerjakan' && m.to === 'ditugaskan') return 'Alasan pekerjaan dikembalikan…';
            if (m.to === 'ditutup' && m.from !== 'selesai') return 'Alasan tiket ditutup / dibatalkan…';
            return 'Catatan untuk teknisi (opsional)…';
        },
        modalValid() {
            const m = this.modal;
            if (!m.open || m.blockActivate) return false;
            if (m.rule?.needs_teknisi && !m.technician_ids.length) return false;
            if (m.rule?.needs_note && !String(m.note || '').trim()) return false;
            return true;
        },
        submitModal() {
            if (!this.modalValid()) {
                this.modal.error = this.modal.rule?.needs_teknisi && !this.modal.technician_ids.length ? 'Pilih minimal satu teknisi.' : 'Catatan wajib diisi.';
                return;
            }
            const m = this.modal;
            const opts = { technician_ids: m.showTeknisi ? m.technician_ids.slice() : [], note: String(m.note || '').trim() };
            this.modal.open = false;
            this.doMove(m.card, m.from, m.to, opts);
        },

        // ---------- operasi kartu di papan ----------
        removeCard(id) {
            const stages = this.board.stages || {};
            for (const key of Object.keys(stages)) {
                const idx = stages[key].cards.findIndex(c => c.id === id);
                if (idx >= 0) {
                    const [card] = stages[key].cards.splice(idx, 1);
                    stages[key].count = Math.max(0, (stages[key].count || 0) - 1);
                    return { key, idx, card };
                }
            }
            return null;
        },
        insertCard(card, key, idx = 0) {
            if (!this.board.stages) this.board.stages = {};
            if (!this.board.stages[key]) this.board.stages[key] = { meta: STAGES[key] || {}, count: 0, cards: [] };
            const col = this.board.stages[key];
            col.cards.splice(Math.min(Math.max(idx, 0), col.cards.length), 0, card);
            col.count = (col.count || 0) + 1;
        },
        placeFresh(card, prefIdx = 0) {
            this.removeCard(card.id);
            this.insertCard(card, card.stage, prefIdx);
        },
        cleanCard(c) {
            const out = Object.assign({}, c);
            ['allowed', 'moves', 'progress', 'photos_list', 'description', 'complaint_type', 'ok'].forEach(k => delete out[k]);
            return out;
        },
        findCard(id) {
            for (const c of Object.values(this.board.stages || {})) {
                const f = (c.cards || []).find(x => x.id === id);
                if (f) return f;
            }
            return null;
        },
        async doMove(card, from, to, opts) {
            if (this.isPending(card.id)) return;
            // Batalkan refresh yang sedang berjalan agar tidak menimpa hasil optimistik.
            this.reqSeq++; this.loading = false;
            const snapshot = this.cleanCard(JSON.parse(JSON.stringify(this.findCard(card.id) || card)));
            const removed = this.removeCard(card.id);
            const origin = removed ? { key: removed.key, idx: removed.idx } : { key: from, idx: 0 };
            const optimistic = Object.assign({}, snapshot, { stage: to });
            if (opts.technician_ids && opts.technician_ids.length) {
                const byId = {};
                this.teknisiList().forEach(t => { byId[t.id] = t; });
                optimistic.technicians = opts.technician_ids.map(id => byId[id] ? { id, name: byId[id].name, initials: byId[id].initials } : { id, name: '#' + id, initials: '?' });
            } else if (to === 'antrian') {
                optimistic.technicians = [];
            }
            this.insertCard(optimistic, to, 0);
            this.pending.push(card.id);

            const rollback = () => {
                this.removeCard(card.id);
                this.insertCard(snapshot, origin.key, origin.idx);
            };

            let res = null, data = {};
            try {
                res = await fetch(URLS.move.replace('__ID__', card.id), {
                    method: 'POST',
                    headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
                    body: JSON.stringify({ to, from, technician_ids: opts.technician_ids || [], note: opts.note || '' }),
                });
                try { data = await res.json(); } catch (e) { data = {}; }
            } catch (e) {
                data = { ok: false, message: 'Koneksi terputus. Perubahan dibatalkan.' };
            } finally {
                this.pending = this.pending.filter(id => id !== card.id);
            }

            if (Array.isArray(data.workload)) this.board.workload = data.workload;

            if (data.ok && data.card) {
                this.placeFresh(data.card, 0);
                this.toast(data.message || 'Tiket dipindahkan.', 'success');
            } else if (data.need_form) {
                rollback();
                window.location.href = data.need_form;
                return;
            } else if (data.conflict || (res && res.status === 409)) {
                rollback();
                if (data.card) this.placeFresh(data.card, 0);
                this.toast(data.message || 'Tiket sudah diubah orang lain. Kartu diperbarui.', 'warning');
            } else {
                rollback();
                if (data.card) this.placeFresh(data.card, origin.idx);
                let msg = data.message || 'Gagal memindahkan tiket.';
                if (data.errors) { const first = Object.values(data.errors)[0]; if (first && first[0]) msg = first[0]; }
                if (res && res.status === 419) msg = 'Sesi berakhir. Muat ulang halaman.';
                this.toast(msg, 'error', data.action_url ? { url: data.action_url, label: 'Buka tiket' } : null);
            }
            if (this.drawer.open && this.drawer.id === card.id) this.loadDrawer(card.id);
        },

        // ---------- per teknisi ----------
        lanes() {
            const list = this.teknisiList();
            const lanes = [{ key: 'none', id: null, name: 'Belum Ditugaskan', initials: '?' }];
            const seen = new Set();
            list.forEach(t => { seen.add(t.id); lanes.push(Object.assign({ key: 't' + t.id }, t)); });
            // Teknisi di kartu yang tidak ada di daftar (mis. teknisi ISP) tetap ditampilkan.
            Object.values(this.board.stages || {}).forEach(c => (c.cards || []).forEach(card => (card.technicians || []).forEach(t => {
                if (!seen.has(t.id)) { seen.add(t.id); lanes.push({ key: 't' + t.id, id: t.id, name: t.name, initials: t.initials, active: false }); }
            })));
            if (this.f.teknisi_id) return lanes.filter(l => String(l.id) === String(this.f.teknisi_id));
            return lanes;
        },
        laneCards(laneId, key) {
            const cards = this.col(key).cards;
            if (laneId == null) return cards.filter(c => !(c.technicians || []).length);
            return cards.filter(c => (c.technicians || []).some(t => t.id === laneId));
        },
        setView(v) {
            this.view = v;
            try { localStorage.setItem(VIEW_KEY, v); } catch (e) {}
        },

        // ---------- drawer ----------
        dcard() {
            if (this.drawer.data) return this.drawer.data;
            if (!this.drawer.id) return null;
            return this.findCard(this.drawer.id);
        },
        openDrawer(card) {
            this.drawer = { open: true, loading: true, id: card.id, data: null };
            this.loadDrawer(card.id);
        },
        async loadDrawer(id) {
            this.drawer.loading = true;
            try {
                const res = await fetch(URLS.card.replace('__ID__', id), { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
                const data = await res.json().catch(() => ({}));
                if (this.drawer.id !== id) return;
                if (!res.ok || data.ok === false) throw new Error(data.message || ('HTTP ' + res.status));
                this.drawer.data = data;
                // Selaraskan kartu di papan dengan data terbaru.
                const fresh = this.cleanCard(data);
                const at = this.removeCard(id);
                this.insertCard(fresh, fresh.stage || (at && at.key) || 'antrian', at && at.key === fresh.stage ? at.idx : 0);
            } catch (e) {
                if (this.drawer.id === id) { this.toast('Gagal memuat detail tiket.', 'error'); }
            } finally {
                if (this.drawer.id === id) this.drawer.loading = false;
            }
        },
        closeDrawer() {
            this.drawer.open = false;
            this.drawer.id = null;
            this.drawer.data = null;
        },
    };
}
</script>
@endpush
