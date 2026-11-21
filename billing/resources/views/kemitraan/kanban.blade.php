@extends('layouts.app')
@section('title', 'Kanban Teknisi Mitra')
@section('breadcrumb')
<a href="#" class="text-gray-400 hover:text-gray-600"><i class="fas fa-handshake mr-1"></i> Kemitraan</a>
<span class="mx-1 text-gray-300">/</span>
@if($reseller)
<a href="{{ route('kemitraan.kanban') }}" class="text-gray-400 hover:text-gray-600">Kanban Teknisi Mitra</a>
<span class="mx-1 text-gray-300">/</span>
<span class="text-gray-700">{{ $reseller->name }}</span>
@else
<span class="text-gray-700">Kanban Teknisi Mitra</span>
@endif
@endsection

@section('content')
@php
    // Kelas warna ditulis lengkap (literal) agar ikut ter-compile Tailwind.
    $stageTheme = [
        'slate'   => ['head' => 'bg-slate-100 text-slate-700',     'dot' => 'bg-slate-400',   'ring' => 'ring-slate-300',   'badge' => 'bg-slate-200 text-slate-700'],
        'amber'   => ['head' => 'bg-amber-50 text-amber-700',      'dot' => 'bg-amber-400',   'ring' => 'ring-amber-300',   'badge' => 'bg-amber-100 text-amber-700'],
        'blue'    => ['head' => 'bg-blue-50 text-blue-700',        'dot' => 'bg-blue-500',    'ring' => 'ring-blue-300',    'badge' => 'bg-blue-100 text-blue-700'],
        'emerald' => ['head' => 'bg-emerald-50 text-emerald-700',  'dot' => 'bg-emerald-500', 'ring' => 'ring-emerald-300', 'badge' => 'bg-emerald-100 text-emerald-700'],
        'gray'    => ['head' => 'bg-gray-100 text-gray-600',       'dot' => 'bg-gray-400',    'ring' => 'ring-gray-300',    'badge' => 'bg-gray-200 text-gray-600'],
    ];
@endphp
<div class="space-y-4">
    <div class="flex items-start justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Kanban Teknisi Mitra</h1>
            <p class="text-gray-500 text-sm mt-1">
                Alur tiket gangguan &amp; pemasangan mitra: Antrian → Ditugaskan → Dikerjakan → Selesai (cek mitra) → Ditutup.
            </p>
        </div>
        <form method="GET" action="{{ route('kemitraan.kanban') }}" class="flex items-center gap-2">
            <select name="reseller_id" onchange="this.form.submit()"
                    class="border border-gray-300 rounded-lg px-3 py-1.5 text-sm min-w-[220px]">
                <option value="">— Semua Mitra (ringkasan) —</option>
                @foreach ($resellers as $r)
                <option value="{{ $r->id }}" @selected($resellerId == $r->id)>{{ $r->name }}</option>
                @endforeach
            </select>
            <noscript><button class="px-3 py-1.5 rounded-lg bg-gray-700 text-white text-sm">Buka</button></noscript>
        </form>
    </div>

    @if(!$resellerId)
    {{-- ── Ringkasan semua mitra (read-only) ───────────────────────────── --}}
    @php
        $tot = collect($overview);
        $sum = fn($k) => $tot->sum($k);
    @endphp
    <div class="grid grid-cols-2 md:grid-cols-5 gap-3">
        @foreach (['antrian','ditugaskan','dikerjakan','selesai'] as $k)
        @php $m = $stages[$k] ?? ['label' => ucfirst($k), 'color' => 'gray', 'icon' => 'fas fa-circle']; $th = $stageTheme[$m['color']] ?? $stageTheme['gray']; @endphp
        <div class="bg-white rounded-xl border border-gray-200 p-4">
            <p class="text-xs text-gray-400 mb-1 flex items-center gap-1.5"><span class="w-2 h-2 rounded-full {{ $th['dot'] }}"></span>{{ $m['label'] }}</p>
            <p class="text-xl font-bold text-gray-800">{{ $sum($k) }}</p>
        </div>
        @endforeach
        <div class="bg-white rounded-xl border border-red-200 p-4">
            <p class="text-xs text-red-500 mb-1"><i class="fas fa-clock mr-1"></i>Overdue</p>
            <p class="text-xl font-bold text-red-700">{{ $sum('overdue') }}</p>
        </div>
    </div>

    <div class="bg-white rounded-xl border border-gray-200 shadow-sm">
        <div class="px-4 py-3 border-b border-gray-200 flex items-center justify-between gap-2 flex-wrap">
            <h2 class="text-sm font-semibold text-gray-700"><i class="fas fa-table-columns mr-1 text-gray-400"></i> Ringkasan per Mitra</h2>
            <input type="text" placeholder="Cari mitra…" oninput="ktKanbanFilterRows(this.value)"
                   class="border border-gray-300 rounded-lg px-3 py-1.5 text-sm w-full sm:w-64">
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm" id="kt-kanban-overview">
                <thead class="bg-gray-50 border-b border-gray-200">
                    <tr>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Mitra</th>
                        <th class="px-4 py-2 text-center text-xs font-semibold text-gray-500 uppercase">Teknisi</th>
                        @foreach (['antrian','ditugaskan','dikerjakan','selesai'] as $k)
                        <th class="px-4 py-2 text-center text-xs font-semibold text-gray-500 uppercase">{{ \Illuminate\Support\Str::before($stages[$k]['label'] ?? ucfirst($k), ' —') }}</th>
                        @endforeach
                        <th class="px-4 py-2 text-center text-xs font-semibold text-gray-500 uppercase">Overdue</th>
                        <th class="px-4 py-2 text-right text-xs font-semibold text-gray-500 uppercase">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @forelse ($overview as $row)
                    <tr class="hover:bg-gray-50" data-name="{{ strtolower($row['name']) }}">
                        <td class="px-4 py-2">
                            <span class="inline-flex items-center px-2 py-0.5 text-[11px] font-medium rounded-full bg-purple-100 text-purple-700">
                                <i class="fas fa-handshake text-[9px] mr-1"></i>{{ $row['name'] }}
                            </span>
                        </td>
                        <td class="px-4 py-2 text-center text-gray-600">{{ $row['teknisi'] }}</td>
                        @foreach (['antrian','ditugaskan','dikerjakan','selesai'] as $k)
                        <td class="px-4 py-2 text-center {{ $row[$k] ? 'font-semibold text-gray-800' : 'text-gray-300' }}">{{ $row[$k] }}</td>
                        @endforeach
                        <td class="px-4 py-2 text-center">
                            @if($row['overdue'])
                            <span class="inline-flex items-center px-2 py-0.5 text-[11px] font-semibold rounded-full bg-red-100 text-red-700">{{ $row['overdue'] }}</span>
                            @else
                            <span class="text-gray-300">0</span>
                            @endif
                        </td>
                        <td class="px-4 py-2 text-right whitespace-nowrap">
                            <a href="{{ route('kemitraan.kanban', ['reseller_id' => $row['id']]) }}"
                               class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-medium rounded-lg bg-blue-50 text-blue-700 border border-blue-200 hover:bg-blue-100">
                                <i class="fas fa-table-columns"></i> Buka Papan
                            </a>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="8" class="px-4 py-12 text-center text-gray-400"><i class="fas fa-handshake text-4xl mb-2 block"></i>Belum ada mitra.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @push('scripts')
    <script>
    function ktKanbanFilterRows(q) {
        q = (q || '').toLowerCase().trim();
        document.querySelectorAll('#kt-kanban-overview tbody tr[data-name]').forEach(tr => {
            tr.style.display = !q || tr.dataset.name.includes(q) ? '' : 'none';
        });
    }
    </script>
    @endpush

    @else
    {{-- ── Papan kanban satu mitra ─────────────────────────────────────── --}}
    <div x-data="ktKanban()" x-init="init()" class="space-y-4" @keydown.escape.window="closeAll()">

        @unless($canEdit)
        <div class="bg-blue-50 border border-blue-200 text-blue-700 px-4 py-2.5 rounded-xl text-sm">
            <i class="fas fa-eye mr-1"></i> Mode lihat — Anda tidak memiliki hak edit untuk memindahkan kartu.
        </div>
        @endunless

        {{-- Ringkasan --}}
        <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
            <div class="bg-white rounded-xl border border-gray-200 p-4">
                <p class="text-xs text-gray-400 mb-1">Tiket Aktif</p>
                <p class="text-xl font-bold text-gray-800" x-text="summary.open ?? 0"></p>
            </div>
            <div class="bg-white rounded-xl border border-red-200 p-4">
                <p class="text-xs text-red-500 mb-1">Overdue <span class="text-gray-400" x-text="'(> ' + slaHours + ' jam)'"></span></p>
                <p class="text-xl font-bold text-red-700" x-text="summary.overdue ?? 0"></p>
            </div>
            <div class="bg-white rounded-xl border border-emerald-200 p-4">
                <p class="text-xs text-emerald-600 mb-1">Selesai Hari Ini</p>
                <p class="text-xl font-bold text-emerald-700" x-text="summary.done_today ?? 0"></p>
            </div>
            <div class="bg-white rounded-xl border border-gray-200 p-4">
                <p class="text-xs text-gray-400 mb-1">Rata-rata Penyelesaian</p>
                <p class="text-xl font-bold text-gray-800" x-text="summary.avg_resolve_hours != null ? (Math.round(summary.avg_resolve_hours * 10) / 10) + ' jam' : '—'"></p>
            </div>
        </div>

        {{-- Filter --}}
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-3 flex flex-wrap items-center gap-2">
            <input type="text" x-model="f.q" @input.debounce.400ms="load()" placeholder="Cari no. tiket / judul / pelanggan / HP…"
                   class="flex-1 min-w-[200px] border border-gray-300 rounded-lg px-3 py-1.5 text-sm">
            <select x-model="f.type" @change="load()" class="border border-gray-300 rounded-lg px-3 py-1.5 text-sm">
                <option value="">Semua Jenis</option>
                <option value="gangguan">Gangguan</option>
                <option value="pemasangan">Pemasangan</option>
            </select>
            <select x-model="f.teknisi_id" @change="load()" class="border border-gray-300 rounded-lg px-3 py-1.5 text-sm">
                <option value="">Semua Teknisi</option>
                <template x-for="tk in teknisi" :key="tk.id">
                    <option :value="tk.id" x-text="tk.name"></option>
                </template>
            </select>
            <select x-model="f.priority" @change="load()" class="border border-gray-300 rounded-lg px-3 py-1.5 text-sm">
                <option value="">Semua Prioritas</option>
                <option value="critical">Critical</option>
                <option value="high">High</option>
                <option value="medium">Medium</option>
                <option value="low">Low</option>
            </select>
            @if($zones->count())
            <select x-model="f.zone_id" @change="load()" class="border border-gray-300 rounded-lg px-3 py-1.5 text-sm">
                <option value="">Semua Zona</option>
                @foreach ($zones as $z)
                <option value="{{ $z->id }}">{{ $z->name }}</option>
                @endforeach
            </select>
            @endif
            <select x-model="f.closed_days" @change="load()" class="border border-gray-300 rounded-lg px-3 py-1.5 text-sm" title="Kolom Ditutup">
                <option value="0">Sembunyikan Ditutup</option>
                <option value="1">Ditutup 1 hari</option>
                <option value="3">Ditutup 3 hari</option>
                <option value="7">Ditutup 7 hari</option>
                <option value="30">Ditutup 30 hari</option>
            </select>
            <label class="inline-flex items-center gap-1.5 text-sm text-gray-600 px-1">
                <input type="checkbox" x-model="f.only_overdue" @change="load()" class="w-4 h-4 rounded border-gray-300 text-red-600 focus:ring-red-500">
                Hanya overdue
            </label>
            <div class="ml-auto flex items-center gap-2 text-xs text-gray-400">
                <span x-show="loading"><i class="fas fa-spinner fa-spin"></i></span>
                <span x-show="generated" x-text="'Diperbarui ' + generated"></span>
                <button type="button" @click="load()" class="px-2.5 py-1.5 rounded-lg border border-gray-300 text-gray-600 hover:bg-gray-50" title="Muat ulang">
                    <i class="fas fa-rotate"></i>
                </button>
            </div>
        </div>

        {{-- Kolom --}}
        <div class="flex gap-3 overflow-x-auto pb-3 snap-x snap-mandatory md:snap-none">
            <template x-for="key in stageKeys" :key="key">
                <div class="snap-start shrink-0 w-[85vw] sm:w-72 lg:w-[19%] lg:min-w-[250px] flex flex-col bg-gray-50 rounded-xl border border-gray-200 transition"
                     :class="dropTarget === key ? 'ring-2 ' + theme(key).ring : (dragging && !canDrop(key) ? 'opacity-50' : '')"
                     x-show="key !== 'ditutup' || Number(f.closed_days) > 0"
                     @dragover.prevent="onDragOver(key, $event)" @dragleave="onDragLeave(key, $event)" @drop.prevent="onDrop(key)">
                    <div class="px-3 py-2 rounded-t-xl flex items-center justify-between" :class="theme(key).head">
                        <div class="flex items-center gap-2 text-sm font-semibold min-w-0">
                            <i :class="meta(key).icon"></i>
                            <span class="truncate" x-text="meta(key).label"></span>
                        </div>
                        <span class="text-[11px] font-bold px-2 py-0.5 rounded-full" :class="theme(key).badge" x-text="col(key).count ?? 0"></span>
                    </div>
                    <div class="p-2 space-y-2 overflow-y-auto max-h-[68vh] min-h-[120px] flex-1">
                        <template x-for="c in col(key).cards || []" :key="c.id">
                            <div class="bg-white rounded-lg border shadow-sm p-2.5 text-xs cursor-pointer hover:shadow-md transition"
                                 :class="[c.overdue ? 'border-red-300' : 'border-gray-200', busy[c.id] ? 'opacity-50 pointer-events-none' : '']"
                                 :draggable="canEdit && (c.allowed || []).length > 0"
                                 @dragstart="onDragStart(c, key, $event)" @dragend="onDragEnd()" @click="openDrawer(c)">
                                <div class="flex items-start justify-between gap-2">
                                    <span class="font-mono text-[11px] text-blue-600" x-text="c.number"></span>
                                    <span class="inline-flex items-center px-1.5 py-0.5 text-[10px] font-medium rounded-full" :class="c.priority_color" x-text="c.priority_label"></span>
                                </div>
                                <div class="mt-1 font-medium text-gray-800 leading-snug line-clamp-2" x-text="c.title"></div>
                                <div class="mt-1 flex items-center gap-1.5 text-gray-500">
                                    <i :class="c.type_icon || (c.type === 'pemasangan' ? 'fas fa-plug' : 'fas fa-triangle-exclamation')" class="text-[10px]"></i>
                                    <span x-text="c.type_label"></span>
                                    <template x-if="c.customer && c.customer.name">
                                        <span class="truncate">· <span x-text="c.customer.name"></span></span>
                                    </template>
                                </div>
                                <template x-if="c.customer && (c.customer.zone || c.customer.odp)">
                                    <div class="mt-0.5 text-[11px] text-gray-400 truncate">
                                        <i class="fas fa-location-dot mr-0.5"></i><span x-text="[c.customer.zone, c.customer.odp].filter(Boolean).join(' · ')"></span>
                                    </div>
                                </template>
                                <template x-if="c.last_progress">
                                    <div class="mt-1.5 px-2 py-1 rounded bg-gray-50 text-[11px] text-gray-500 line-clamp-2">
                                        <span x-text="c.last_progress.text"></span>
                                        <span class="text-gray-400" x-text="' — ' + (c.last_progress.by || '') + ' ' + (c.last_progress.at_label || '')"></span>
                                    </div>
                                </template>
                                <div class="mt-2 flex items-center justify-between gap-2">
                                    <div class="flex -space-x-1.5">
                                        <template x-for="tk in (c.technicians || []).slice(0, 4)" :key="tk.id">
                                            <span class="w-6 h-6 rounded-full bg-indigo-100 text-indigo-700 border-2 border-white flex items-center justify-center text-[9px] font-bold" :title="tk.name" x-text="tk.initials"></span>
                                        </template>
                                        <template x-if="!(c.technicians || []).length">
                                            <span class="text-[11px] italic text-gray-300">Belum ada teknisi</span>
                                        </template>
                                    </div>
                                    <div class="flex items-center gap-2 text-[11px] text-gray-400 shrink-0">
                                        <span x-show="c.photos > 0"><i class="fas fa-camera mr-0.5"></i><span x-text="c.photos"></span></span>
                                        <span :class="c.overdue ? 'text-red-600 font-semibold' : ''"><i class="fas fa-clock mr-0.5"></i><span x-text="c.age_label"></span></span>
                                    </div>
                                </div>
                                <template x-if="c.type === 'pemasangan' && key === 'selesai' && c.activated === false">
                                    <div class="mt-2 text-[11px] px-2 py-1 rounded bg-amber-50 text-amber-700 border border-amber-200">
                                        <i class="fas fa-user-check mr-1"></i>Pelanggan belum diaktifkan
                                    </div>
                                </template>
                            </div>
                        </template>
                        <template x-if="!(col(key).cards || []).length">
                            <div class="text-center text-[11px] text-gray-300 py-6">Kosong</div>
                        </template>
                        <template x-if="(col(key).count || 0) > (col(key).cards || []).length">
                            <div class="text-center text-[11px] text-gray-400 py-1"
                                 x-text="'+' + (col(key).count - col(key).cards.length) + ' tiket lainnya — persempit filter'"></div>
                        </template>
                    </div>
                </div>
            </template>
        </div>

        {{-- Drawer detail --}}
        <div x-show="drawer.open" x-cloak class="fixed inset-0 z-40" aria-modal="true">
            <div class="absolute inset-0 bg-black/30" @click="closeDrawer()"></div>
            <div class="absolute right-0 top-0 h-full w-full sm:w-[440px] bg-white shadow-xl flex flex-col"
                 x-show="drawer.open" x-transition:enter="transition ease-out duration-200" x-transition:enter-start="translate-x-full" x-transition:enter-end="translate-x-0">
                <div class="px-4 py-3 border-b border-gray-200 flex items-start justify-between gap-2">
                    <div class="min-w-0">
                        <div class="font-mono text-xs text-blue-600" x-text="drawer.card?.number"></div>
                        <div class="font-semibold text-gray-800" x-text="drawer.card?.title"></div>
                        <div class="mt-1 flex flex-wrap gap-1.5" x-show="drawer.card">
                            <span class="inline-flex items-center px-2 py-0.5 text-[11px] font-medium rounded-full" :class="theme(drawer.card?.stage).badge" x-text="meta(drawer.card?.stage).label"></span>
                            <span class="inline-flex items-center px-2 py-0.5 text-[11px] font-medium rounded-full" :class="drawer.card?.priority_color" x-text="drawer.card?.priority_label"></span>
                            <span class="inline-flex items-center px-2 py-0.5 text-[11px] font-medium rounded-full bg-gray-100 text-gray-600" x-text="drawer.card?.type_label"></span>
                            <span x-show="drawer.card?.overdue" class="inline-flex items-center px-2 py-0.5 text-[11px] font-semibold rounded-full bg-red-100 text-red-700">Overdue</span>
                        </div>
                    </div>
                    <button type="button" @click="closeDrawer()" class="text-gray-400 hover:text-gray-600 p-1"><i class="fas fa-xmark text-lg"></i></button>
                </div>
                <div class="flex-1 overflow-y-auto p-4 space-y-4 text-sm">
                    <div x-show="drawer.loading" class="text-center text-gray-400 py-6"><i class="fas fa-spinner fa-spin"></i> Memuat…</div>
                    <template x-if="drawer.card">
                        <div class="space-y-4">
                            <div class="bg-gray-50 rounded-lg p-3 space-y-1" x-show="drawer.card.customer">
                                <div class="font-medium text-gray-800" x-text="drawer.card.customer?.name || '—'"></div>
                                <div class="text-xs text-gray-500" x-show="drawer.card.customer?.phone"><i class="fas fa-phone mr-1"></i><span x-text="drawer.card.customer?.phone"></span></div>
                                <div class="text-xs text-gray-500" x-show="drawer.card.customer?.address"><i class="fas fa-location-dot mr-1"></i><span x-text="drawer.card.customer?.address"></span></div>
                                <div class="text-xs text-gray-500" x-show="drawer.card.customer?.zone || drawer.card.customer?.odp">
                                    <i class="fas fa-network-wired mr-1"></i><span x-text="[drawer.card.customer?.zone, drawer.card.customer?.odp].filter(Boolean).join(' · ')"></span>
                                </div>
                            </div>
                            <div x-show="drawer.card.complaint_type || drawer.card.description">
                                <div class="text-xs font-semibold text-gray-500 uppercase mb-1">Keterangan</div>
                                <div class="text-xs text-gray-500" x-show="drawer.card.complaint_type" x-text="drawer.card.complaint_type"></div>
                                <div class="text-gray-700 whitespace-pre-line" x-text="drawer.card.description"></div>
                            </div>
                            <div>
                                <div class="text-xs font-semibold text-gray-500 uppercase mb-1">Teknisi</div>
                                <div class="flex flex-wrap gap-1.5">
                                    <template x-for="tk in drawer.card.technicians || []" :key="tk.id">
                                        <span class="inline-flex items-center px-2 py-0.5 text-[11px] rounded-full bg-indigo-50 text-indigo-700" x-text="tk.name"></span>
                                    </template>
                                    <span x-show="!(drawer.card.technicians || []).length" class="text-xs italic text-gray-400">Belum ditugaskan</span>
                                </div>
                            </div>
                            <div x-show="canEdit && (drawer.card.allowed || []).length">
                                <div class="text-xs font-semibold text-gray-500 uppercase mb-1">Pindahkan ke…</div>
                                <div class="flex flex-wrap gap-1.5">
                                    <template x-for="to in drawer.card.allowed || []" :key="to">
                                        <button type="button" @click="startMove(drawer.card, drawer.card.stage, to)"
                                                class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-medium rounded-lg border border-gray-300 hover:bg-gray-50">
                                            <i :class="meta(to).icon" class="text-[10px]"></i>
                                            <span x-text="ruleFor(drawer.card.stage, to)?.label || meta(to).label"></span>
                                        </button>
                                    </template>
                                </div>
                            </div>
                            <div x-show="(drawer.card.photos_list || []).length">
                                <div class="text-xs font-semibold text-gray-500 uppercase mb-1">Foto</div>
                                <div class="grid grid-cols-3 gap-2">
                                    <template x-for="p in drawer.card.photos_list || []" :key="p.url">
                                        <a :href="p.url" target="_blank" class="block">
                                            <img :src="p.url" :alt="p.label" class="w-full h-20 object-cover rounded border border-gray-200">
                                            <div class="text-[10px] text-gray-400 truncate mt-0.5" x-text="p.label"></div>
                                        </a>
                                    </template>
                                </div>
                            </div>
                            <div>
                                <div class="text-xs font-semibold text-gray-500 uppercase mb-1">Riwayat Progres</div>
                                <ol class="space-y-2">
                                    <template x-for="(p, i) in drawer.card.progress || []" :key="i">
                                        <li class="border-l-2 border-gray-200 pl-3">
                                            <div class="text-gray-700 whitespace-pre-line" x-text="p.text"></div>
                                            <div class="text-[11px] text-gray-400" x-text="(p.by || '') + ' · ' + (p.at_label || '')"></div>
                                        </li>
                                    </template>
                                    <li x-show="!(drawer.card.progress || []).length" class="text-xs italic text-gray-400">Belum ada progres.</li>
                                </ol>
                            </div>
                        </div>
                    </template>
                </div>
                <div class="px-4 py-3 border-t border-gray-200 flex justify-end gap-2" x-show="drawer.card?.admin_url">
                    <a :href="drawer.card?.admin_url" class="inline-flex items-center gap-1.5 px-3 py-1.5 text-sm font-medium rounded-lg bg-blue-600 text-white hover:bg-blue-700">
                        <i class="fas fa-up-right-from-square text-xs"></i> Buka Detail Tiket
                    </a>
                </div>
            </div>
        </div>

        {{-- Modal pindah (pilih teknisi / catatan) --}}
        <div x-show="modal.open" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4">
            <div class="absolute inset-0 bg-black/40" @click="cancelMove()"></div>
            <div class="relative bg-white rounded-xl shadow-xl w-full max-w-md">
                <div class="px-4 py-3 border-b border-gray-200">
                    <div class="font-semibold text-gray-800" x-text="modal.rule?.label || ('Pindah ke ' + meta(modal.to).label)"></div>
                    <div class="text-xs text-gray-500 mt-0.5">
                        <span class="font-mono" x-text="modal.card?.number"></span> ·
                        <span x-text="meta(modal.from).label"></span> → <span class="font-medium" x-text="meta(modal.to).label"></span>
                    </div>
                </div>
                <div class="p-4 space-y-3 text-sm">
                    <div x-show="modal.rule?.needs_teknisi">
                        <label class="block text-xs font-semibold text-gray-500 uppercase mb-1">Teknisi <span class="text-red-500">*</span></label>
                        <div class="max-h-56 overflow-y-auto border border-gray-200 rounded-lg divide-y divide-gray-100">
                            <template x-for="tk in teknisi" :key="tk.id">
                                <label class="flex items-center justify-between gap-2 px-3 py-2 hover:bg-gray-50 cursor-pointer">
                                    <span class="flex items-center gap-2">
                                        <input type="checkbox" :value="tk.id" x-model.number="modal.technician_ids" class="w-4 h-4 rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                                        <span x-text="tk.name"></span>
                                    </span>
                                    <span class="text-[11px] text-gray-400" x-text="(tk.active_count || 0) + ' tugas aktif'"></span>
                                </label>
                            </template>
                            <div x-show="!teknisi.length" class="px-3 py-4 text-center text-xs text-gray-400">Mitra belum punya teknisi aktif.</div>
                        </div>
                    </div>
                    <div x-show="modal.rule?.needs_note || modal.showNote">
                        <label class="block text-xs font-semibold text-gray-500 uppercase mb-1">
                            Catatan <span x-show="modal.rule?.needs_note" class="text-red-500">*</span>
                        </label>
                        <textarea x-model="modal.note" rows="3" maxlength="1000" placeholder="Alasan / catatan untuk teknisi & mitra…"
                                  class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm"></textarea>
                    </div>
                    <button type="button" x-show="!modal.rule?.needs_note && !modal.showNote" @click="modal.showNote = true"
                            class="text-xs text-blue-600 hover:underline">+ Tambah catatan</button>
                    <div x-show="modal.error" class="bg-red-50 border border-red-200 text-red-700 px-3 py-2 rounded-lg text-xs" x-text="modal.error"></div>
                </div>
                <div class="px-4 py-3 border-t border-gray-200 flex justify-end gap-2">
                    <button type="button" @click="cancelMove()" class="px-3 py-1.5 rounded-lg border border-gray-300 text-sm hover:bg-gray-50">Batal</button>
                    <button type="button" @click="submitModal()" :disabled="modal.saving"
                            class="px-3 py-1.5 rounded-lg bg-blue-600 text-white text-sm font-medium hover:bg-blue-700 disabled:opacity-50">
                        <i class="fas fa-spinner fa-spin mr-1" x-show="modal.saving"></i> Simpan
                    </button>
                </div>
            </div>
        </div>

        {{-- Toast --}}
        <div class="fixed bottom-4 right-4 z-[60] space-y-2">
            <template x-for="t in toasts" :key="t.id">
                <div class="px-4 py-2.5 rounded-xl shadow-lg text-sm text-white max-w-sm" :class="t.ok ? 'bg-emerald-600' : 'bg-red-600'">
                    <span x-text="t.msg"></span>
                    <template x-if="t.link"><a :href="t.link" class="underline ml-1 font-medium">Buka</a></template>
                </div>
            </template>
        </div>
    </div>

    @push('scripts')
    <script>
    function ktKanban() {
        const STAGES  = @json($stages);
        const THEME   = @json($stageTheme);
        const DATA    = @json(route('kemitraan.kanban.data'));
        const MOVE    = {!! json_encode(route('kemitraan.kanban.move', ['ticket' => '__ID__'])) !!};
        const RESELLER = {{ (int) $resellerId }};
        const CSRF    = document.querySelector('meta[name="csrf-token"]')?.content ?? '';

        return {
            stageKeys: Object.keys(STAGES),
            board: {}, teknisi: [], summary: {}, rules: {}, slaHours: 24,
            canEdit: @json((bool) $canEdit),
            f: { q: '', type: '', teknisi_id: '', priority: '', zone_id: '', closed_days: '7', only_overdue: false },
            loading: false, generated: '', busy: {},
            dragging: null, dropTarget: null,
            drawer: { open: false, loading: false, card: null },
            modal: { open: false, card: null, from: null, to: null, rule: null, technician_ids: [], note: '', showNote: false, error: '', saving: false },
            toasts: [], timer: null,

            init() {
                this.load();
                this.timer = setInterval(() => {
                    if (document.hidden || this.dragging || this.drawer.open || this.modal.open || this.loading) return;
                    this.load(true);
                }, 30000);
            },

            meta(k)  { return STAGES[k] || { label: k || '', icon: 'fas fa-circle', color: 'gray' }; },
            theme(k) { return THEME[(STAGES[k] || {}).color] || THEME.gray; },
            col(k)   { return this.board[k] || { count: 0, cards: [] }; },
            ruleFor(from, to) { return this.rules[from + '>' + to] || null; },

            query(extra = {}) {
                const p = new URLSearchParams({ reseller_id: RESELLER });
                Object.entries(this.f).forEach(([k, v]) => {
                    if (k === 'only_overdue') { if (v) p.set(k, '1'); return; }
                    if (v !== '' && v !== null && v !== undefined) p.set(k, v);
                });
                Object.entries(extra).forEach(([k, v]) => p.set(k, v));
                return DATA + '?' + p.toString();
            },

            async load(silent = false) {
                if (!silent) this.loading = true;
                try {
                    const r = await fetch(this.query(), { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
                    const j = await r.json();
                    if (!r.ok || !j.ok) throw new Error(j.message || 'Gagal memuat papan.');
                    this.board    = j.board.stages || {};
                    this.teknisi  = j.board.teknisi || [];
                    this.summary  = j.board.summary || {};
                    this.slaHours = j.board.sla_hours || 24;
                    this.rules    = j.rules || {};
                    this.canEdit  = !!j.can_edit;
                    this.generated = j.generated || '';
                } catch (e) {
                    if (!silent) this.toast(false, e.message || 'Gagal memuat papan.');
                } finally { this.loading = false; }
            },

            // ── Drag & drop ─────────────────────────────────────────
            onDragStart(card, from, ev) {
                if (!this.canEdit || !(card.allowed || []).length) { ev.preventDefault(); return; }
                this.dragging = { card, from };
                ev.dataTransfer.effectAllowed = 'move';
                try { ev.dataTransfer.setData('text/plain', String(card.id)); } catch (_) {}
            },
            onDragEnd() { this.dragging = null; this.dropTarget = null; },
            canDrop(key) { return !!this.dragging && (this.dragging.card.allowed || []).includes(key); },
            onDragOver(key, ev) {
                if (!this.canDrop(key)) { ev.dataTransfer.dropEffect = 'none'; return; }
                ev.dataTransfer.dropEffect = 'move';
                this.dropTarget = key;
            },
            onDragLeave(key, ev) { if (this.dropTarget === key && !ev.currentTarget.contains(ev.relatedTarget)) this.dropTarget = null; },
            onDrop(key) {
                const d = this.dragging; this.onDragEnd();
                if (!d || d.from === key && key !== 'ditugaskan') return;
                if (!(d.card.allowed || []).includes(key)) { this.toast(false, 'Perpindahan ini tidak diizinkan.'); return; }
                this.startMove(d.card, d.from, key);
            },

            // ── Pindah kartu ────────────────────────────────────────
            startMove(card, from, to) {
                const rule = this.ruleFor(from, to) || {};
                if (rule.needs_teknisi || rule.needs_note) {
                    this.modal = {
                        open: true, card, from, to, rule,
                        technician_ids: (card.technicians || []).map(t => Number(t.id)),
                        note: '', showNote: false, error: '', saving: false,
                    };
                    return;
                }
                if (!confirm((rule.label || ('Pindahkan ke ' + this.meta(to).label)) + ' — ' + card.number + '?')) return;
                this.doMove(card, from, to, {});
            },
            cancelMove() { if (!this.modal.saving) this.modal.open = false; },
            async submitModal() {
                const m = this.modal;
                if (m.rule?.needs_teknisi && !m.technician_ids.length) { m.error = 'Pilih minimal satu teknisi.'; return; }
                if (m.rule?.needs_note && !m.note.trim()) { m.error = 'Catatan wajib diisi.'; return; }
                m.saving = true; m.error = '';
                const ok = await this.doMove(m.card, m.from, m.to, { technician_ids: m.technician_ids, note: m.note.trim() }, true);
                m.saving = false;
                if (ok) m.open = false;
            },

            removeCard(id) {
                for (const k of this.stageKeys) {
                    const c = this.board[k]; if (!c) continue;
                    const i = (c.cards || []).findIndex(x => x.id === id);
                    if (i !== -1) { const [card] = c.cards.splice(i, 1); c.count = Math.max(0, (c.count || 1) - 1); return { key: k, index: i, card }; }
                }
                return null;
            },
            placeCard(card, key, index = null) {
                const c = this.board[key] || (this.board[key] = { count: 0, cards: [] });
                if (index === null || index > c.cards.length) c.cards.unshift(card); else c.cards.splice(index, 0, card);
                c.count = (c.count || 0) + 1;
            },

            async doMove(card, from, to, extra, fromModal = false) {
                // Optimistic: pindahkan kartu dulu, rollback bila gagal.
                const snap = this.removeCard(card.id);
                this.placeCard({ ...card, stage: to, allowed: [] }, to);
                this.busy[card.id] = true;
                let ok = false;
                try {
                    const r = await fetch(MOVE.replace('__ID__', card.id), {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF, 'X-Requested-With': 'XMLHttpRequest' },
                        body: JSON.stringify({ to, from, technician_ids: extra.technician_ids || [], note: extra.note || '' }),
                    });
                    let j = {};
                    try { j = await r.json(); } catch (_) {}
                    this.removeCard(card.id);
                    if (r.ok && j.ok && j.card) {
                        this.placeCard(j.card, j.card.stage || to);
                        this.toast(true, j.message || 'Kartu dipindahkan.');
                        ok = true;
                        if (this.drawer.open && this.drawer.card?.id === card.id) this.openDrawer(j.card);
                    } else if (r.status === 409 && j.card) {
                        this.placeCard(j.card, j.card.stage);
                        this.toast(false, j.message || 'Tiket sudah berubah oleh pengguna lain — kartu diperbarui.');
                        ok = fromModal; // tutup modal, data sudah segar
                    } else {
                        if (snap) this.placeCard(snap.card, snap.key, snap.index);
                        const msg = j.message || (j.errors ? Object.values(j.errors).flat()[0] : null) || 'Gagal memindahkan kartu.';
                        if (j.need_form) {
                            this.toast(false, msg, j.need_form);
                        } else if (fromModal) {
                            this.modal.error = msg;
                        } else {
                            this.toast(false, msg);
                        }
                    }
                } catch (e) {
                    this.removeCard(card.id);
                    if (snap) this.placeCard(snap.card, snap.key, snap.index);
                    const msg = 'Koneksi gagal: ' + (e.message || e);
                    fromModal ? (this.modal.error = msg) : this.toast(false, msg);
                } finally {
                    delete this.busy[card.id];
                }
                if (ok) this.load(true);
                return ok;
            },

            // ── Drawer ──────────────────────────────────────────────
            async openDrawer(card) {
                this.drawer = { open: true, loading: true, card: { ...card } };
                try {
                    const r = await fetch(this.query({ card: card.id }), { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
                    const j = await r.json();
                    if (r.ok && j.ok && j.card && this.drawer.open && this.drawer.card?.id === card.id) {
                        const d = j.card;
                        // `photos` di kartu = jumlah; di detail = daftar foto.
                        if (Array.isArray(d.photos)) { d.photos_list = d.photos; d.photos = d.photos.length; }
                        this.drawer.card = d;
                    }
                } catch (_) {}
                this.drawer.loading = false;
            },
            closeDrawer() { this.drawer.open = false; },
            closeAll() { if (this.modal.open) this.cancelMove(); else this.closeDrawer(); },

            toast(ok, msg, link = null) {
                const id = Date.now() + Math.random();
                this.toasts.push({ id, ok, msg, link });
                setTimeout(() => { this.toasts = this.toasts.filter(t => t.id !== id); }, link ? 8000 : 4000);
            },
        };
    }
    </script>
    @endpush
    @endif
</div>
@endsection
