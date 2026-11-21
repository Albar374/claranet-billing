{{-- ?clean=1 → render tanpa sidebar/topbar (layout minimal) untuk tab baru --}}
@extends(request()->boolean('clean') ? 'layouts.modal' : 'layouts.app')
@section('title', 'Monitoring ONU')
@section('breadcrumb')
<a href="#" class="text-gray-400 hover:text-gray-600"><i class="fas fa-chart-line mr-1"></i> Monitoring</a>
<span class="mx-1 text-gray-300">/</span>
<span class="text-gray-700">ONU</span>
@endsection

@section('content')
<div class="space-y-4" x-data="onuUnconfig()" x-init="initFilter()">

    {{-- Header --}}
    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Monitoring ONU / ONT</h1>
            <p class="text-gray-500 text-sm mt-0.5">
                Semua ONU dari seluruh OLT aktif.
                @if($lastSync)
                <span class="text-gray-400">· Sync terakhir: <span class="font-medium">{{ \Carbon\Carbon::parse($lastSync)->diffForHumans() }}</span></span>
                @else
                <span class="text-amber-500">· Belum pernah di-sync.</span>
                @endif
            </p>
        </div>
        <div class="flex gap-2">
            @unless(request()->boolean('clean'))
            {{-- Buka halaman ini di tab baru tanpa sidebar (clean), bawa filter aktif --}}
            <a href="{{ url()->current() . '?' . http_build_query(array_merge(request()->query(), ['clean' => 1])) }}" target="_blank" rel="noopener"
               class="inline-flex items-center gap-2 px-4 py-2 bg-white text-gray-700 text-sm font-medium rounded-xl border border-gray-200 hover:bg-gray-50">
                <i class="fas fa-up-right-from-square text-gray-500"></i> Tab Baru
            </a>
            @endunless
            <button @click="openUnconfig()"
                    class="inline-flex items-center gap-2 px-4 py-2 bg-amber-500 text-white text-sm font-medium rounded-xl hover:bg-amber-600">
                <i class="fas fa-circle-plus"></i> Show ONU Unconfig
            </button>
            <button @click="openReport()"
                    class="inline-flex items-center gap-2 px-4 py-2 bg-indigo-600 text-white text-sm font-medium rounded-xl hover:bg-indigo-700">
                <i class="fas fa-chart-column"></i> Report PON
            </button>
            {{-- Export sesuai filter aktif (bawa query string saat ini) --}}
            <a href="{{ route('onu.export-excel') . (request()->getQueryString() ? '?'.request()->getQueryString() : '') }}"
               class="inline-flex items-center gap-2 px-4 py-2 bg-white border border-emerald-200 text-emerald-700 text-sm font-medium rounded-xl hover:bg-emerald-50 hover:border-emerald-300">
                <i class="fas fa-file-excel"></i> <span class="hidden sm:inline">Excel</span>
            </a>
            <a href="{{ route('onu.export-pdf') . (request()->getQueryString() ? '?'.request()->getQueryString() : '') }}"
               class="inline-flex items-center gap-2 px-4 py-2 bg-white border border-red-200 text-red-600 text-sm font-medium rounded-xl hover:bg-red-50 hover:border-red-300">
                <i class="fas fa-file-pdf"></i> <span class="hidden sm:inline">PDF</span>
            </a>
            <button @click="syncOpen = true"
                    class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700">
                <i class="fas fa-rotate"></i> Sinkronisasi ONU
            </button>
            <button @click="settingsOpen = true" title="Pengaturan sinkronisasi"
                    class="inline-flex items-center justify-center w-10 px-0 py-2 bg-white text-gray-600 text-sm font-medium rounded-xl border border-gray-200 hover:bg-gray-50">
                <i class="fas fa-gear"></i>
            </button>
        </div>
    </div>

    @if(session('success'))<div class="bg-green-50 border border-green-200 text-green-700 px-4 py-2.5 rounded-xl text-sm flex items-center gap-2"><i class="fas fa-check-circle"></i>{{ session('success') }}</div>@endif
    @if(session('error'))<div class="bg-red-50 border border-red-200 text-red-700 px-4 py-2.5 rounded-xl text-sm flex items-center gap-2"><i class="fas fa-circle-exclamation"></i>{{ session('error') }}</div>@endif

    {{-- ═══ MODAL: Sinkronisasi Data ONU dari OLT ═══ --}}
    <template x-teleport="body">
    <div x-show="syncOpen" x-cloak
         class="fixed inset-0 z-[60] flex items-center justify-center p-4"
         style="background:rgba(0,0,0,0.5)" @click.self="syncOpen=false" @keydown.escape.window="syncOpen=false">
        <div class="bg-white rounded-2xl shadow-2xl w-full max-w-lg">
            <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100">
                <h3 class="font-bold text-gray-800"><i class="fas fa-rotate mr-2 text-blue-600"></i>Sinkronisasi Data ONU dari OLT</h3>
                <button @click="syncOpen=false" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
            </div>
            <form method="POST" action="{{ route('onu.sync') }}" class="p-6">
                @csrf
                <label class="block text-xs font-semibold text-gray-600 mb-1">Pilih OLT</label>
                <select name="olt_id" x-model="syncOltId" @change="loadSyncPorts()"
                        class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white">
                    <option value="">— Semua OLT —</option>
                    @foreach($olts as $olt)
                    <option value="{{ $olt->id }}">{{ $olt->name }}</option>
                    @endforeach
                </select>

                {{-- Pilih port (opsional) — sync lebih cepat untuk 1 port saja --}}
                <div x-show="syncOltId" x-cloak class="mt-3">
                    <label class="block text-xs font-semibold text-gray-600 mb-1">
                        Pilih Port <span class="text-gray-400 font-normal">(opsional, lebih cepat)</span>
                        <span x-show="syncPortsLoading" class="text-gray-400"><i class="fas fa-spinner fa-spin"></i></span>
                    </label>
                    <select name="port" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white">
                        <option value="">— Semua Port —</option>
                        <template x-for="p in syncPorts" :key="p"><option :value="p" x-text="p"></option></template>
                    </select>
                    <p class="text-[11px] text-gray-400 mt-1" x-show="!syncPortsLoading && syncPorts.length === 0">Belum ada data port (sync semua dulu).</p>
                </div>

                <p class="text-xs text-gray-500 mt-3"><i class="fas fa-info-circle mr-1"></i>Pilih port tertentu agar sinkronisasi jauh lebih cepat (hanya port itu). Kosongkan = seluruh OLT.</p>
                <div class="flex justify-end gap-2 mt-5">
                    <button type="button" @click="syncOpen=false" class="px-4 py-2 text-sm text-gray-600 hover:text-gray-800">Batal</button>
                    <button class="px-5 py-2 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700 inline-flex items-center gap-2">
                        <i class="fas fa-play"></i> Jalankan Sekarang
                    </button>
                </div>
            </form>
        </div>
    </div>
    </template>

    {{-- ═══ MODAL: Report PON ═══ --}}
    <template x-teleport="body">
    <div x-show="reportOpen" x-cloak
         class="fixed inset-0 flex items-center justify-center p-4"
         style="background:rgba(0,0,0,0.5);z-index:2147483647" @click.self="reportOpen=false" @keydown.escape.window="reportOpen=false">
        <div class="bg-white rounded-2xl shadow-2xl w-full max-w-2xl max-h-[90vh] flex flex-col">
            <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100 shrink-0">
                <h3 class="font-bold text-gray-800"><i class="fas fa-chart-column mr-2 text-indigo-600"></i>Report PON</h3>
                <div class="flex items-center gap-2">
                    <button type="button" x-show="reportOltId && reportRows.length" @click="checkAllPon()" :disabled="ponCheckingAll"
                            class="inline-flex items-center gap-1 px-3 py-1.5 text-xs font-semibold rounded-lg bg-indigo-600 text-white hover:bg-indigo-700 disabled:opacity-50">
                        <i class="fas" :class="ponCheckingAll ? 'fa-spinner fa-spin' : 'fa-satellite-dish'"></i>
                        <span x-text="ponCheckingAll ? 'Mengecek…' : 'Cek Semua PON'"></span>
                    </button>
                    <button @click="reportOpen=false" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
                </div>
            </div>
            <div class="p-6 overflow-y-auto flex-1 min-h-0 space-y-4">
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1">Pilih OLT</label>
                    <select x-model="reportOltId" @change="loadReport()"
                            class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white">
                        <option value="">— Pilih OLT —</option>
                        @foreach($olts as $olt)
                        <option value="{{ $olt->id }}">{{ $olt->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div x-show="reportLoading" class="text-center py-8 text-gray-400 text-sm">
                    <i class="fas fa-spinner fa-spin mr-1"></i> Menghitung…
                </div>

                <template x-if="!reportLoading && reportOltId && reportRows.length">
                    <div class="space-y-3">
                        {{-- Ringkasan --}}
                        <div class="grid grid-cols-3 gap-3 text-center">
                            <div class="bg-gray-50 rounded-xl py-3">
                                <p class="text-[10px] text-gray-500 font-semibold uppercase">PON Aktif</p>
                                <p class="text-lg font-bold text-gray-800" x-text="reportSummary.pon_count"></p>
                            </div>
                            <div class="bg-emerald-50 rounded-xl py-3">
                                <p class="text-[10px] text-emerald-600 font-semibold uppercase">ONT Terdaftar</p>
                                <p class="text-lg font-bold text-emerald-700" x-text="reportSummary.total_registered"></p>
                            </div>
                            <div class="bg-blue-50 rounded-xl py-3">
                                <p class="text-[10px] text-blue-600 font-semibold uppercase">ONU Kosong</p>
                                <p class="text-lg font-bold text-blue-700" x-text="reportSummary.total_empty"></p>
                            </div>
                        </div>
                        {{-- Tabel per PON --}}
                        <div class="border border-gray-200 rounded-xl overflow-hidden">
                            <table class="w-full text-sm">
                                <thead class="bg-gray-50 text-gray-500 text-xs uppercase">
                                    <tr>
                                        <th class="text-left px-4 py-2 font-semibold">PON</th>
                                        <th class="text-center px-3 py-2 font-semibold">Terdaftar</th>
                                        <th class="text-center px-3 py-2 font-semibold">Kosong</th>
                                        <th class="text-center px-3 py-2 font-semibold">Maks</th>
                                        <th class="text-right px-3 py-2 font-semibold">TX PON</th>
                                        <th class="text-center px-3 py-2 font-semibold">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100">
                                    <template x-for="r in reportRows" :key="r.port">
                                        <tr class="hover:bg-gray-50">
                                            <td class="px-4 py-2 font-mono text-gray-800" x-text="r.port"></td>
                                            <td class="px-3 py-2 text-center font-semibold text-emerald-700" x-text="r.registered"></td>
                                            <td class="px-3 py-2 text-center font-semibold text-blue-700" x-text="r.empty"></td>
                                            <td class="px-3 py-2 text-center text-gray-400" x-text="r.max"></td>
                                            <td class="px-3 py-2 text-right font-mono text-gray-700" x-text="r.tx_pon !== null && r.tx_pon !== undefined ? Number(r.tx_pon).toFixed(3) : '—'"></td>
                                            <td class="px-3 py-2 text-center">
                                                <button type="button" @click="checkPon(r)" :disabled="r._checking || ponCheckingAll"
                                                        class="inline-flex items-center gap-1 px-2 py-1 text-[11px] font-semibold rounded-md bg-indigo-50 text-indigo-700 hover:bg-indigo-100 disabled:opacity-50">
                                                    <i class="fas" :class="r._checking ? 'fa-spinner fa-spin' : 'fa-satellite-dish'"></i>
                                                    <span>Cek PON</span>
                                                </button>
                                            </td>
                                        </tr>
                                    </template>
                                </tbody>
                            </table>
                        </div>
                        <p class="text-[11px] text-gray-400"><i class="fas fa-circle-info mr-0.5"></i>Kosong = 128 − terdaftar. Hanya PON yang punya ONT terdaftar yang ditampilkan.</p>
                    </div>
                </template>

                <div x-show="!reportLoading && reportOltId && !reportRows.length" class="text-center py-8 text-gray-400 text-sm">
                    Belum ada ONT terdaftar pada OLT ini.
                </div>
            </div>
        </div>
    </div>
    </template>

    {{-- ═══ MODAL: Pengaturan Jadwal Sinkronisasi ═══ --}}
    <template x-teleport="body">
    <div x-show="settingsOpen" x-cloak
         class="fixed inset-0 z-[60] flex items-center justify-center p-4"
         style="background:rgba(0,0,0,0.5)" @click.self="settingsOpen=false" @keydown.escape.window="settingsOpen=false">
        <div class="bg-white rounded-2xl shadow-2xl w-full max-w-lg">
            <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100">
                <h3 class="font-bold text-gray-800"><i class="fas fa-gear mr-2 text-gray-600"></i>Pengaturan Sinkronisasi Otomatis</h3>
                <button @click="settingsOpen=false" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
            </div>
            <form method="POST" action="{{ route('onu.sync-interval') }}" class="p-6 space-y-4">
                @csrf
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1"><i class="fas fa-bolt mr-1 text-amber-500"></i>Sync RX setiap (menit)</label>
                    <input type="number" name="interval_minutes" min="1" max="1440" value="{{ $syncIntervalMin }}"
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1"><i class="fas fa-rotate mr-1 text-blue-500"></i>Full sync harian jam</label>
                    <input type="time" name="full_sync_time" value="{{ $fullSyncTime }}"
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm">
                </div>
                <p class="text-xs text-gray-500 bg-gray-50 border border-gray-100 rounded-lg px-3 py-2">
                    <i class="fas fa-info-circle mr-1"></i><strong>Sync RX</strong> = ringan (RX power saja, sering). <strong>Full sync harian</strong> = SN, nama, ONU baru (sekali sehari). Berlaku tanpa restart.
                </p>
                <div class="flex justify-end gap-2">
                    <button type="button" @click="settingsOpen=false" class="px-4 py-2 text-sm text-gray-600 hover:text-gray-800">Batal</button>
                    <button class="px-5 py-2 bg-gray-800 text-white text-sm font-medium rounded-xl hover:bg-gray-700 inline-flex items-center gap-2">
                        <i class="fas fa-save"></i> Simpan Jadwal
                    </button>
                </div>
            </form>
        </div>
    </div>
    </template>

    {{-- Indikator progres sinkronisasi ONU (polling) --}}
    <div id="onu-sync-progress" class="hidden bg-white border border-blue-200 rounded-xl px-4 py-3 shadow-sm flex items-center gap-3">
        <div id="osp-icon" class="w-9 h-9 rounded-full bg-blue-50 flex items-center justify-center shrink-0">
            <i id="osp-icon-i" class="fas fa-rotate text-blue-500 fa-spin"></i>
        </div>
        <div class="flex-1 min-w-0">
            <div class="flex items-center gap-2">
                <p id="osp-title" class="text-sm font-semibold text-gray-800">Sinkronisasi ONU berjalan…</p>
                <span id="osp-pill" class="text-[10px] font-medium px-2 py-0.5 rounded-full bg-blue-100 text-blue-700">Berjalan</span>
            </div>
            <div class="mt-1 text-xs text-gray-500"><span id="osp-scope"></span></div>
            <div class="mt-1.5 h-1.5 bg-gray-100 rounded-full overflow-hidden">
                <div id="osp-bar" class="h-full bg-blue-500 transition-all" style="width:0%"></div>
            </div>
            <div class="mt-1 flex items-center gap-3 text-[11px] text-gray-500">
                <span><span id="osp-done">0</span>/<span id="osp-total">0</span> OLT</span>
                <span class="text-emerald-600"><i class="fas fa-check-circle"></i> <span id="osp-synced">0</span> ONU</span>
            </div>
        </div>
        <button type="button" id="osp-close" onclick="onuSyncDismiss()" title="Tutup"
                class="text-gray-300 hover:text-gray-600 p-1 shrink-0"><i class="fas fa-times"></i></button>
    </div>

    {{-- Stats --}}
    <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4 flex items-center gap-3">
            <div class="w-10 h-10 rounded-xl bg-gray-100 text-gray-600 flex items-center justify-center"><i class="fas fa-circle-nodes"></i></div>
            <div><p class="text-xs text-gray-500">Total ONU</p><p class="text-xl font-bold text-gray-800">{{ number_format($stats['total']) }}</p></div>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4 flex items-center gap-3">
            <div class="w-10 h-10 rounded-xl bg-green-100 text-green-600 flex items-center justify-center"><i class="fas fa-circle-check"></i></div>
            <div><p class="text-xs text-gray-500">Online</p><p class="text-xl font-bold text-green-600">{{ number_format($stats['online']) }}</p></div>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4 flex items-center gap-3">
            <div class="w-10 h-10 rounded-xl bg-red-100 text-red-500 flex items-center justify-center"><i class="fas fa-circle-xmark"></i></div>
            <div><p class="text-xs text-gray-500">Offline</p><p class="text-xl font-bold text-red-500">{{ number_format($stats['offline']) }}</p></div>
        </div>
        {{-- Klik untuk filter ONU sinyal lemah (RX < ambang); klik lagi untuk lepas filter.
             Ambang (rx_min) diambil dari filter & ikut dipertahankan lewat fullUrlWithQuery. --}}
        @php $weakLbl = rtrim(rtrim(number_format($weakSignalDbm ?? -26, 1, '.', ''), '0'), '.'); @endphp
        <a href="{{ request()->fullUrlWithQuery(['signal' => request('signal') === 'weak' ? null : 'weak', 'page' => null]) }}"
           title="Klik untuk menampilkan hanya ONU sinyal lemah (RX &lt; {{ $weakLbl }} dBm). Ubah ambang di filter 'Min RX'."
           class="rounded-xl shadow-sm p-4 flex items-center gap-3 transition cursor-pointer
                  {{ request('signal') === 'weak'
                     ? 'bg-amber-50 border-2 border-amber-400 ring-2 ring-amber-200'
                     : 'bg-white border border-gray-100 hover:border-amber-300 hover:shadow' }}">
            <div class="w-10 h-10 rounded-xl bg-amber-100 text-amber-600 flex items-center justify-center"><i class="fas fa-signal"></i></div>
            <div>
                <p class="text-xs text-gray-500 flex items-center gap-1">Sinyal Lemah &lt; {{ $weakLbl }}
                    @if(request('signal') === 'weak')<i class="fas fa-filter text-[10px] text-amber-500"></i>@endif
                </p>
                <p class="text-xl font-bold text-amber-600">{{ number_format($stats['noSignal']) }}</p>
            </div>
        </a>
    </div>

    {{-- Filter --}}
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm">
        <form method="GET" class="p-4 border-b border-gray-200 flex flex-wrap gap-2 items-end">
            {{-- Pertahankan mode full-size (clean) saat filter berubah → tak balik ke sidebar --}}
            @if(request()->boolean('clean'))<input type="hidden" name="clean" value="1">@endif
            {{-- Pertahankan filter Sinyal Lemah (dari kartu stat) saat filter lain di-submit --}}
            @if(request('signal') === 'weak')<input type="hidden" name="signal" value="weak">@endif
            <div>
                <label class="block text-xs text-gray-500 mb-1">OLT</label>
                <select name="olt_id" x-model="fOltId" @change="loadFilterPorts()"
                        class="w-40 border border-gray-300 rounded-lg px-3 py-1.5 text-sm bg-white">
                    <option value="">Semua OLT</option>
                    @foreach($olts as $olt)
                    {{-- @selected server-side sbg fallback bila Alpine x-model belum ter-apply --}}
                    <option value="{{ $olt->id }}" @selected((string) request('olt_id') === (string) $olt->id)>{{ $olt->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs text-gray-500 mb-1">Status</label>
                <select name="status" data-no-search class="border border-gray-300 rounded-lg px-3 py-1.5 text-sm bg-white">
                    <option value="">Semua</option>
                    <option value="online"  @selected(request('status')=='online')>Online</option>
                    <option value="offline" @selected(request('status')=='offline')>Offline</option>
                    <optgroup label="Detail (phase)">
                        @foreach(['working' => 'Working', 'los' => 'LOS', 'dyingGasp' => 'Dying Gasp', 'authFailed' => 'Auth Failed', 'logging' => 'Logging', 'syncMib' => 'Sync MIB', 'unknown' => 'Unknown'] as $val => $lbl)
                        <option value="{{ $val }}" @selected(strtolower((string) request('status')) === strtolower($val))>{{ $lbl }}</option>
                        @endforeach
                    </optgroup>
                </select>
            </div>
            <div>
                <label class="block text-xs text-gray-500 mb-1">Card <span x-show="fPortsLoading" class="text-gray-400"><i class="fas fa-spinner fa-spin"></i></span></label>
                {{-- x-effect: re-apply nilai fCard ke <select> tiap opsi (fCards) selesai render,
                     supaya value TIDAK hilang setelah Filter (x-model kadang gagal set saat opsi x-for
                     belum ada di paint pertama). --}}
                @php $curCard = (string) request('card', ''); @endphp
                <select name="card" x-model="fCard" @change="fPon = ''" :disabled="!fOltId"
                        x-effect="fCards.length; $nextTick(() => { if (fCard && $el.value !== fCard) $el.value = fCard })"
                        class="border border-gray-300 rounded-lg px-3 py-1.5 text-sm bg-white w-24 disabled:bg-gray-100">
                    <option value="">Semua</option>
                    {{-- Opsi terpilih di-render server-side supaya value langsung nempel & TIDAK reset
                         setelah klik Filter (tak bergantung timing Alpine x-for/enhancer). --}}
                    @if($curCard !== '')<option value="{{ $curCard }}" selected>{{ $curCard }}</option>@endif
                    <template x-for="c in fCards.filter(c => String(c) !== @js($curCard))" :key="c"><option :value="c" x-text="c"></option></template>
                </select>
            </div>
            <div>
                <label class="block text-xs text-gray-500 mb-1">PON</label>
                @php $curPon = (string) request('pon', ''); @endphp
                <select name="pon" x-model="fPon" :disabled="!fCard"
                        x-effect="fPons.length; $nextTick(() => { if (fPon && $el.value !== fPon) $el.value = fPon })"
                        class="border border-gray-300 rounded-lg px-3 py-1.5 text-sm bg-white w-24 disabled:bg-gray-100">
                    <option value="">Semua</option>
                    @if($curPon !== '')<option value="{{ $curPon }}" selected>{{ $curPon }}</option>@endif
                    <template x-for="p in fPons.filter(p => String(p) !== @js($curPon))" :key="p"><option :value="p" x-text="p"></option></template>
                </select>
            </div>
            <div class="flex-1 min-w-[200px]">
                <label class="block text-xs text-gray-500 mb-1">Cari SN / Nama / Pelanggan</label>
                <input type="text" name="search" value="{{ request('search') }}" placeholder="Serial number, nama ONU, pelanggan…"
                       class="w-full border border-gray-300 rounded-lg px-3 py-1.5 text-sm">
            </div>
            <div>
                <label class="block text-xs text-gray-500 mb-1">Min RX (dBm)</label>
                <input type="number" step="0.1" name="rx_min" value="{{ request('rx_min') }}" placeholder="{{ $weakSignalDbm ?? -26 }}"
                       title="Ambang sinyal lemah: RX di bawah nilai ini dianggap lemah. Contoh -25 (boleh tulis 25). Kosong = default -26."
                       class="w-24 border border-gray-300 rounded-lg px-3 py-1.5 text-sm">
            </div>
            <div>
                <label class="block text-xs text-gray-500 mb-1">Per Halaman</label>
                <select name="per_page" data-no-search class="border border-gray-300 rounded-lg px-3 py-1.5 text-sm bg-white">
                    @foreach([20,50,100,200] as $pp)
                    <option value="{{ $pp }}" @selected((int) request('per_page', 20) === $pp)>{{ $pp }}</option>
                    @endforeach
                </select>
            </div>
            {{-- Filter biasa (GET) --}}
            <button type="button" @click="$el.closest('form').submit()"
                    class="px-3 py-1.5 rounded-lg bg-gray-700 text-white text-sm hover:bg-gray-800 inline-flex items-center gap-1.5">
                <i class="fas fa-filter"></i> Filter
            </button>
            {{-- Sinkron port terpilih ke OLT (muncul saat OLT+Card+PON lengkap) --}}
            <button type="button" x-show="fOltId && fCard && fPon" x-cloak @click="syncSelectedPort($el)"
                    class="px-3 py-1.5 rounded-lg bg-blue-600 text-white text-sm hover:bg-blue-700 inline-flex items-center gap-1.5">
                <i class="fas fa-rotate"></i> Sinkron
            </button>
            @if(request()->hasAny(['olt_id','status','card','pon','port','search','signal','rx_min']))
            <a href="{{ route('onu.index', request()->boolean('clean') ? ['clean' => 1] : []) }}" class="px-3 py-1.5 rounded-lg border border-gray-300 text-sm hover:bg-gray-50">Reset</a>
            @endif
        </form>

        {{-- Table --}}
        <div class="overflow-x-auto">
            <table class="w-full text-[11px] table-fixed">
                <thead class="bg-gray-50 border-b border-gray-200">
                    <tr>
                        <th class="px-2 py-1.5 text-center w-[3%]">
                            <input type="checkbox" id="onu-check-all" title="Pilih semua (GPON) di halaman ini"
                                   class="w-3.5 h-3.5 align-middle rounded border-gray-300 text-indigo-600">
                        </th>
                        <th class="px-2 py-1.5 text-left text-[10px] font-semibold text-gray-500 uppercase w-[11%]">OLT</th>
                        <th class="px-2 py-1.5 text-left text-[10px] font-semibold text-gray-500 uppercase w-[13%]">Port / Nama</th>
                        <th class="px-2 py-1.5 text-left text-[10px] font-semibold text-gray-500 uppercase w-[11%]">Serial</th>
                        <th class="px-2 py-1.5 text-left text-[10px] font-semibold text-gray-500 uppercase w-[12%]">Nama ONU</th>
                        <th class="px-2 py-1.5 text-left text-[10px] font-semibold text-gray-500 uppercase w-[10%]">MAC</th>
                        <th class="px-2 py-1.5 text-left text-[10px] font-semibold text-gray-500 uppercase w-[6%]">Tipe</th>
                        <th class="px-2 py-1.5 text-center text-[10px] font-semibold text-gray-500 uppercase w-[6%]">Jenis</th>
                        <th class="px-2 py-1.5 text-right text-[10px] font-semibold text-gray-500 uppercase w-[7%]" title="TX power OLT pada PON port (dBm) — hanya OLT ZTE">TX PON</th>
                        <th class="px-2 py-1.5 text-center text-[10px] font-semibold text-gray-500 uppercase w-[8%]">Status</th>
                        <th class="px-2 py-1.5 text-right text-[10px] font-semibold text-gray-500 uppercase w-[6%]">RX</th>
                        <th class="px-2 py-1.5 text-right text-[10px] font-semibold text-gray-500 uppercase w-[7%]" title="Redaman optik = TX PON (SFP OLT) − RX ONU (dB)">LOSS dB</th>
                        <th class="px-2 py-1.5 text-left text-[10px] font-semibold text-gray-500 uppercase w-[12%]">Pelanggan</th>
                        <th class="px-2 py-1.5 text-left text-[10px] font-semibold text-gray-500 uppercase w-[9%]">Zona</th>
                        <th class="px-2 py-1.5 text-right text-[10px] font-semibold text-gray-500 uppercase w-[7%]">Sync</th>
                        <th class="px-2 py-1.5 text-center text-[10px] font-semibold text-gray-500 uppercase w-[5%]">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($onus as $onu)
                    @php
                        $rxQ = $onu->rx_quality;
                        $rxClass = match($rxQ) {
                            'good'     => 'text-green-600 font-semibold',
                            'fair'     => 'text-yellow-600 font-semibold',
                            'poor'     => 'text-orange-500 font-semibold',
                            'critical' => 'text-red-600 font-bold',
                            default    => 'text-gray-400',
                        };
                        $phaseColors = [
                            'working'    => 'bg-green-100 text-green-700',
                            'offline'    => 'bg-gray-100 text-gray-500',
                            'los'        => 'bg-red-100 text-red-600',
                            'syncMib'    => 'bg-blue-100 text-blue-600',
                            'logging'    => 'bg-yellow-100 text-yellow-700',
                            'dyingGasp'  => 'bg-orange-100 text-orange-600',
                            'authFailed' => 'bg-pink-100 text-pink-700',
                            'unknown'    => 'bg-gray-100 text-gray-400',
                        ];
                        $phaseClass = $phaseColors[$onu->phase ?? 'unknown'] ?? 'bg-gray-100 text-gray-400';
                        // LOSS dB = redaman optik dari TX SFP OLT (tx_pon) ke RX ONU (rx_power).
                        // rx_power negatif → loss = tx_pon − rx_power (mis. 5 − (−25) = 30 dB).
                        $lossDb = ($onu->tx_pon !== null && $onu->rx_power !== null)
                            ? ($onu->tx_pon - $onu->rx_power) : null;
                        $lossClass = $lossDb === null ? 'text-gray-400'
                            : ($lossDb <= 25 ? 'text-green-600 font-semibold'
                            : ($lossDb <= 28 ? 'text-yellow-600 font-semibold'
                            : ($lossDb <= 30 ? 'text-orange-500 font-semibold'
                            : 'text-red-600 font-bold')));
                    @endphp
                    @php $isGpon = strcasecmp($onu->olt_brand ?? '', 'hsgq') !== 0; @endphp
                    <tr class="hover:bg-gray-50 {{ $onu->status === 'offline' ? 'opacity-70' : '' }}">
                        <td class="px-2 py-1 text-center">
                            @if($isGpon)
                                <input type="checkbox" class="onu-check w-3.5 h-3.5 align-middle rounded border-gray-300 text-indigo-600"
                                       data-id="{{ $onu->id }}" data-oltid="{{ $onu->olt_device_id }}"
                                       data-oltname="{{ $onu->olt_name }}" data-port="{{ $onu->port }}"
                                       data-onuid="{{ $onu->onu_id }}" data-sn="{{ $onu->serial_number }}">
                            @endif
                        </td>
                        <td class="px-2 py-1 text-gray-700 truncate" title="{{ $onu->olt_name }}">
                            @if($onu->olt_name)
                                {{ $onu->olt_name }}
                            @else
                                <span class="text-red-500 italic" title="OLT yang merujuk ke data ini sudah dihapus">OLT tidak ada</span>
                            @endif
                        </td>
                        <td class="px-2 py-1 truncate" title="{{ $onu->port }}:{{ $onu->onu_id }} {{ $onu->port_name }}">
                            <span class="font-mono text-blue-700">{{ $onu->port }}:{{ $onu->onu_id }}</span>
                            @if($onu->port_name)<div class="text-[10px] text-gray-400 truncate">{{ $onu->port_name }}</div>@endif
                        </td>
                        <td class="px-2 py-1 font-mono text-gray-800 truncate" title="{{ $onu->serial_number }}">
                            {{ $onu->serial_number ?: '—' }}
                        </td>
                        @php $displayName = $onu->onu_name ?: $onu->clean_description; @endphp
                        <td class="px-2 py-1 text-gray-600 truncate" title="{{ $displayName }}">
                            {{ $displayName ?: '—' }}
                        </td>
                        <td class="px-2 py-1 font-mono text-gray-700 truncate" title="{{ $onu->mac_address }}">{{ $onu->mac_address ?: '—' }}</td>
                        <td class="px-2 py-1 text-gray-500 truncate" title="{{ $onu->onu_type }}">{{ $onu->onu_type ?: '—' }}</td>
                        <td class="px-2 py-1 text-center">
                            @if($isGpon)
                                <span class="inline-flex items-center px-1.5 py-0.5 text-[9px] font-bold rounded bg-sky-50 text-sky-600">GPON</span>
                            @else
                                <span class="inline-flex items-center px-1.5 py-0.5 text-[9px] font-bold rounded bg-purple-50 text-purple-600">EPON</span>
                            @endif
                        </td>
                        <td class="px-2 py-1 text-right font-mono text-gray-700" title="TX power OLT PON port (dBm)">
                            {{ $onu->tx_pon !== null ? number_format($onu->tx_pon, 3) : '—' }}
                        </td>
                        <td class="px-2 py-1 text-center whitespace-nowrap">
                            @if($onu->status === 'online')
                                <span class="inline-flex items-center gap-1 px-1.5 py-0.5 text-[10px] rounded-full bg-green-100 text-green-700 font-medium">
                                    <span class="w-1.5 h-1.5 rounded-full bg-green-500 inline-block"></span> On
                                </span>
                            @else
                                <span class="inline-flex items-center gap-1 px-1.5 py-0.5 text-[10px] rounded-full bg-red-100 text-red-600 font-medium">
                                    <span class="w-1.5 h-1.5 rounded-full bg-red-500 inline-block"></span> Off
                                </span>
                            @endif
                            <div class="text-[9px] text-gray-400 mt-0.5 truncate" title="{{ $onu->phase }}">{{ $onu->phase ?? 'unknown' }}</div>
                        </td>
                        <td class="px-2 py-1 text-right font-mono {{ $rxClass }}">
                            {{ $onu->rx_power !== null ? number_format($onu->rx_power, 2) : '—' }}
                        </td>
                        <td class="px-2 py-1 text-right font-mono {{ $lossClass }}" title="Loss optik TX SFP OLT → RX ONU (dB)">
                            {{ $lossDb !== null ? number_format($lossDb, 2) : '—' }}
                        </td>
                        <td class="px-2 py-1">
                            @if($onu->customer)
                                @php
                                    // Pelanggan dari DB perusahaan LAIN (tautan lintas-DB): tampilkan nama
                                    // tanpa link (route customers.show hanya valid utk DB aktif) + badge.
                                    $custConn  = $onu->customer->getConnectionName();
                                    $custOther = $custConn && $custConn !== config('database.default');
                                @endphp
                                @if($custOther)
                                    <span class="font-medium text-gray-700 block truncate" title="{{ $onu->customer->name }} (perusahaan lain)">{{ $onu->customer->name }}</span>
                                    <div class="text-[9px] text-indigo-400 truncate">{{ $onu->customer->customer_id }} · lintas-perusahaan</div>
                                @else
                                    <a href="{{ route('customers.show', $onu->customer) }}"
                                       class="text-blue-600 hover:underline font-medium block truncate" title="{{ $onu->customer->name }}">{{ $onu->customer->name }}</a>
                                    <div class="text-[9px] text-gray-400 truncate">{{ $onu->customer->customer_id }}</div>
                                @endif
                            @else
                                <span class="text-gray-300">—</span>
                            @endif
                        </td>
                        <td class="px-2 py-1 text-gray-600 truncate" title="{{ $onu->customer?->zone?->name }}">
                            {{ $onu->customer?->zone?->name ?: '—' }}
                        </td>
                        <td class="px-2 py-1 text-right text-[10px] text-gray-400 truncate" title="{{ $onu->last_synced_at }}">
                            {{ $onu->last_synced_at?->diffForHumans() ?? '—' }}
                        </td>
                        <td class="px-2 py-1 text-center">
                            <button type="button" class="onu-kebab w-6 h-6 inline-flex items-center justify-center rounded-full text-gray-500 hover:bg-gray-100"
                                    data-detail="{{ route('onu.optical', $onu->id) }}"
                                    data-replace="{{ route('onu.replace-sn', $onu->id) }}"
                                    data-unregister="{{ route('onu.unregister', $onu->id) }}"
                                    data-konfig-id="{{ $onu->id }}"
                                    data-link="{{ route('onu.link-customer', $onu->id) }}"
                                    data-movepon-info="{{ route('onu.move-pon-info', $onu->id) }}"
                                    data-movepon="{{ route('onu.move-pon', $onu->id) }}"
                                    data-oltid="{{ $onu->olt_device_id }}"
                                    data-gpon="{{ $isGpon ? '1' : '0' }}"
                                    data-olt="{{ $onu->olt_name }}" data-port="{{ $onu->port }}" data-onuid="{{ $onu->onu_id }}"
                                    data-sn="{{ $onu->serial_number }}">
                                <i class="fas fa-ellipsis-vertical text-sm"></i>
                            </button>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="16" class="px-4 py-16 text-center text-gray-400">
                            <i class="fas fa-circle-nodes text-4xl mb-3 block"></i>
                            @if(($totalInDb ?? 0) === 0)
                                <p class="font-medium">Belum ada data ONU di database.</p>
                                <p class="text-sm mt-1">Klik <strong>Sinkronisasi ONU</strong> untuk mengambil data dari OLT.</p>
                            @else
                                <p class="font-medium">Tidak ada hasil sesuai filter.</p>
                                <p class="text-sm mt-1">
                                    Total {{ number_format($totalInDb, 0, ',', '.') }} ONU di database, tapi tidak ada yang cocok dengan filter saat ini.
                                </p>
                                <p class="text-xs mt-3">
                                    <a href="{{ route('onu.index') }}" class="text-blue-600 hover:underline">
                                        <i class="fas fa-rotate-left mr-1"></i> Reset Filter
                                    </a>
                                </p>
                            @endif
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="p-4 border-t border-gray-200 flex items-center justify-between flex-wrap gap-2">
            <div class="text-xs text-gray-400 flex items-center gap-3">
                <span class="flex items-center gap-1"><span class="w-2 h-2 rounded-full bg-green-500"></span> ≥ −24 dBm Baik</span>
                <span class="flex items-center gap-1"><span class="w-2 h-2 rounded-full bg-yellow-400"></span> −24 s/d −26 dBm Sedang</span>
                <span class="flex items-center gap-1"><span class="w-2 h-2 rounded-full bg-orange-500"></span> −26 s/d −28 dBm Buruk</span>
                <span class="flex items-center gap-1"><span class="w-2 h-2 rounded-full bg-red-600"></span> < −28 dBm Kritis</span>
            </div>
            {{ $onus->links() }}
        </div>
    </div>

    {{-- ═══ MODAL: Daftar ONU Unconfig (semua OLT GPON) ═══ --}}
    {{-- Teleport ke body supaya position:fixed benar2 relatif viewport (tidak
         terpengaruh ancestor ber-transform) → modal center sempurna. --}}
    <template x-teleport="body">
    <div x-show="unconfigModal" x-cloak
         class="fixed inset-0 z-[60] flex items-center justify-center p-4"
         style="background:rgba(0,0,0,0.5)"
         @click.self="unconfigModal=false">
        <div class="bg-white rounded-2xl shadow-2xl w-full max-w-3xl max-h-[90vh] flex flex-col">
            <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100 gap-3 flex-wrap">
                <h3 class="font-bold text-gray-800"><i class="fas fa-circle-plus mr-2 text-amber-500"></i>ONU Belum Terdaftar (Unconfig)</h3>
                <div class="flex items-center gap-2">
                    <select x-model="unconfigOltId" class="px-3 py-1.5 text-sm border border-gray-300 rounded-lg bg-white">
                        <option value="">— Semua OLT GPON —</option>
                        @foreach($olts as $olt)
                            @if(strcasecmp($olt->brand ?? '', 'hsgq') !== 0)
                            <option value="{{ $olt->id }}">{{ $olt->name }}</option>
                            @endif
                        @endforeach
                    </select>
                    <button @click="loadUnconfig()" :disabled="unconfigLoading" class="px-3 py-1.5 text-xs font-semibold bg-blue-600 text-white rounded-lg hover:bg-blue-700 disabled:opacity-50">
                        <i class="fas fa-magnifying-glass" :class="unconfigLoading?'fa-spin':''"></i> Scan
                    </button>
                    <button @click="unconfigModal=false" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
                </div>
            </div>
            <div class="p-6 overflow-y-auto">
                <div x-show="unconfigLoading" class="text-center py-10 text-gray-400">
                    <i class="fas fa-spinner fa-spin text-2xl mb-2 block"></i> <span x-text="unconfigOltId ? 'Memindai OLT terpilih…' : 'Memindai semua OLT GPON…'"></span>
                </div>
                <template x-if="!unconfigLoading">
                    <div>
                        <div x-show="!unconfigScanned" class="text-center py-10 text-gray-400">
                            <i class="fas fa-circle-plus text-3xl mb-2 block text-amber-300"></i>
                            Pilih OLT lalu klik <strong class="text-gray-600">Scan</strong> untuk mengambil daftar ONU unconfig.
                        </div>
                        <div x-show="unconfigErrors.length" class="mb-3 text-xs text-amber-700 bg-amber-50 border border-amber-200 rounded-lg px-3 py-2">
                            <template x-for="e in unconfigErrors" :key="e"><div x-text="e"></div></template>
                        </div>
                        <template x-if="unconfigScanned && unconfigList.length === 0">
                            <p class="text-center py-10 text-gray-400"><i class="fas fa-circle-check text-3xl mb-2 block text-emerald-300"></i>Tidak ada ONU unconfig pada OLT terpilih.</p>
                        </template>
                        <table x-show="unconfigList.length" class="w-full text-sm">
                            <thead class="bg-gray-50 border-b border-gray-200">
                                <tr>
                                    <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 uppercase">OLT</th>
                                    <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Port</th>
                                    <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Serial Number</th>
                                    <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 uppercase">State</th>
                                    <th class="px-3 py-2 text-center text-xs font-semibold text-gray-500 uppercase">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                <template x-for="(o,i) in unconfigList" :key="i">
                                    <tr class="hover:bg-gray-50">
                                        <td class="px-3 py-2 text-gray-700" x-text="o.olt_name"></td>
                                        <td class="px-3 py-2 font-mono text-xs text-blue-700" x-text="o.port"></td>
                                        <td class="px-3 py-2 font-mono text-xs text-gray-800" x-text="o.sn"></td>
                                        <td class="px-3 py-2 text-xs text-gray-500" x-text="o.state"></td>
                                        <td class="px-3 py-2 text-center">
                                            <button @click="openRegister(o)" class="inline-flex items-center gap-1 px-2.5 py-1 text-[11px] font-semibold bg-emerald-600 text-white rounded-lg hover:bg-emerald-700">
                                                <i class="fas fa-plus text-[9px]"></i> Register
                                            </button>
                                        </td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                    </div>
                </template>
            </div>
        </div>
    </div>
    </template>

    {{-- ═══ MODAL: Register ONU (sama dengan halaman Monitor OLT) ═══ --}}
    <template x-teleport="body">
    <div x-show="registerModal" x-cloak
         class="fixed inset-0 flex items-center justify-center p-4 overflow-y-auto"
         style="background:rgba(0,0,0,0.5);z-index:2147483647"
         @keydown.escape.window="registerModal=false">
        <div class="bg-white rounded-2xl shadow-2xl w-full max-w-2xl my-6">
            <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100">
                <div>
                    <h3 class="font-semibold text-gray-800">Register ONU</h3>
                    <p class="text-xs text-gray-400 font-mono mt-0.5" x-text="registerData.olt_name + ' · SN: ' + registerData.sn"></p>
                </div>
                <button @click="registerModal=false" class="text-gray-400 hover:text-gray-600 p-1"><i class="fas fa-times"></i></button>
            </div>
            <div class="p-6">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-semibold text-gray-600 mb-1">Port <span class="text-red-500">*</span></label>
                        <input type="text" x-model="registerData.port" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-600 mb-1">ONU ID <span class="text-red-500">*</span>
                            <span x-show="freeIdLoading" class="text-gray-400 font-normal"><i class="fas fa-spinner fa-spin"></i> deteksi…</span>
                        </label>
                        <input type="text" list="reg-free-id-list" x-model="registerData.id" required placeholder="Contoh: 1" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono">
                        <datalist id="reg-free-id-list">
                            <template x-for="fid in freeIds" :key="fid"><option :value="fid"></option></template>
                        </datalist>
                        <p class="text-[11px] mt-1" x-show="freeIds.length">ID kosong: <span class="font-mono text-green-600" x-text="freeIds.slice(0,8).join(', ')"></span></p>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-600 mb-1">Serial Number <span class="text-red-500">*</span></label>
                        <input type="text" x-model="registerData.sn" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-600 mb-1">Type ONU <span class="text-red-500">*</span></label>
                        <input type="text" x-model="registerData.type" placeholder="Contoh: ZTE-F601, HG8310M" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm">
                    </div>
                    <div class="md:col-span-2">
                        <label class="block text-xs font-semibold text-gray-600 mb-1">Nama / Deskripsi <span class="text-red-500">*</span></label>
                        <input type="text" x-model="registerData.name" @input="registerData.name = noSpace($event.target.value)" placeholder="Nama-pelanggan-atau-lokasi" required class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono">
                        <p class="text-[11px] text-gray-400 mt-1">Tanpa spasi — spasi otomatis diganti tanda <span class="font-mono">-</span></p>
                    </div>
                    <div class="md:col-span-2">
                        <label class="block text-xs font-semibold text-gray-600 mb-1">Tautkan ke Pelanggan <span class="text-gray-400 font-normal">(opsional)</span></label>
                        {{-- Combobox searchable (TIDAK wajib). Sumber: Tiket Pemasangan (calon pelanggan,
                             disaring di klien) atau Pelanggan (dicari via AJAX onu.customer-search).
                             Item dipilih via Alpine @click dgn objek x-for (tanpa inline JSON). --}}
                        <div class="relative" @click.outside="linkOpen=false">
                            <button type="button" @click="toggleLinkDropdown()"
                                    class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white flex items-center justify-between gap-2 text-left">
                                <span class="truncate" :class="registerData.link ? 'text-gray-800' : 'text-gray-500'"
                                      x-text="registerData.link ? linkLabel : '— Tidak ditautkan —'"></span>
                                <span class="flex items-center gap-2 flex-shrink-0">
                                    <i x-show="registerData.link" x-cloak @click.stop="clearLink()" title="Lepas tautan"
                                       class="fas fa-times text-gray-400 hover:text-red-500 text-xs"></i>
                                    <i class="fas fa-chevron-down text-gray-400 text-xs transition-transform" :style="linkOpen ? 'transform:rotate(180deg)' : ''"></i>
                                </span>
                            </button>
                            <div x-show="linkOpen" x-cloak
                                 class="absolute left-0 right-0 mt-1 bg-white border border-gray-200 rounded-xl shadow-lg overflow-hidden" style="z-index:50">
                                <div class="p-2 border-b border-gray-100 space-y-2">
                                    <div class="flex gap-1 text-xs">
                                        <button type="button" @click="setLinkSource('prospect')"
                                                class="flex-1 px-2 py-1.5 rounded-lg font-semibold"
                                                :class="linkSource==='prospect' ? 'bg-blue-600 text-white' : 'bg-gray-100 text-gray-600 hover:bg-gray-200'">
                                            <i class="fas fa-ticket-alt mr-1"></i> Dari Tiket Pemasangan (<span x-text="linkProspects.length"></span>)
                                        </button>
                                        <button type="button" @click="setLinkSource('customer')"
                                                class="flex-1 px-2 py-1.5 rounded-lg font-semibold"
                                                :class="linkSource==='customer' ? 'bg-blue-600 text-white' : 'bg-gray-100 text-gray-600 hover:bg-gray-200'">
                                            <i class="fas fa-user mr-1"></i> Dari Pelanggan
                                        </button>
                                    </div>
                                    <div class="relative">
                                        <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-gray-300 text-xs"></i>
                                        <input type="text" x-ref="linkSearch" x-model="linkQuery" @input="onLinkQuery()" autocomplete="off"
                                               @keydown.arrow-down.prevent="moveLinkActive(1)" @keydown.arrow-up.prevent="moveLinkActive(-1)"
                                               @keydown.enter.prevent="pickLinkActive()" @keydown.escape.stop="linkOpen=false"
                                               :placeholder="linkSource==='prospect' ? 'Cari nama / no. tiket / PPPoE…' : 'Cari nama / ID pelanggan / PPPoE…'"
                                               class="w-full pl-9 pr-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                                    </div>
                                </div>
                                <div class="max-h-56 overflow-y-auto">
                                    <p x-show="linkLoading" class="px-4 py-3 text-sm text-gray-400"><i class="fas fa-spinner fa-spin mr-1"></i> Memuat…</p>
                                    <p x-show="!linkLoading && linkItems().length === 0" class="px-4 py-3 text-sm text-gray-400 italic"
                                       x-text="linkSource==='prospect' ? 'Tidak ada tiket pemasangan terbuka yang cocok.' : 'Tidak ada pelanggan ditemukan.'"></p>
                                    <template x-for="(it, idx) in linkItems()" :key="it.value">
                                        <button type="button" @click="pickLink(it)" @mouseenter="linkActive=idx"
                                                class="w-full text-left px-4 py-2 flex items-center justify-between gap-2"
                                                :class="(linkActive===idx || registerData.link===it.value) ? 'bg-blue-50' : 'hover:bg-gray-100'">
                                            <span class="min-w-0">
                                                <span class="block text-sm font-medium text-gray-800 truncate" x-text="it.name"></span>
                                                <span class="block text-[11px] text-gray-400 truncate" x-text="linkSubLabel(it)"></span>
                                            </span>
                                            <span x-show="it.linked" class="text-[10px] text-amber-600 bg-amber-50 px-2 py-0.5 rounded-full flex-shrink-0" x-text="'tertaut ' + it.linked"></span>
                                        </button>
                                    </template>
                                </div>
                            </div>
                        </div>
                        <p class="text-[11px] text-gray-400 mt-1">Bila diisi, ONU ini otomatis ditautkan ke pelanggan / calon pelanggan terpilih setelah register, dan Nama / PPPoE / VLAN yang masih kosong diisi otomatis. Kosongkan bila tidak ingin menautkan.</p>
                    </div>
                    <div><label class="block text-xs font-semibold text-gray-600 mb-1">GemPort</label><input type="number" min="0" x-model="registerData.gemport" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm"></div>
                    <div><label class="block text-xs font-semibold text-gray-600 mb-1">T-Cont</label><input type="number" min="0" x-model="registerData.tcont" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm"></div>
                    <div><label class="block text-xs font-semibold text-gray-600 mb-1">Service Port</label><input type="number" min="0" x-model="registerData.service_port" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm"></div>
                    <div><label class="block text-xs font-semibold text-gray-600 mb-1">VPort</label><input type="number" min="0" x-model="registerData.vport" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm"></div>
                    <div><label class="block text-xs font-semibold text-gray-600 mb-1">Service</label><input type="number" min="0" x-model="registerData.service" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm"></div>
                    <div><label class="block text-xs font-semibold text-gray-600 mb-1">Profile <span class="text-red-500">*</span></label><input type="text" x-model="registerData.profile" placeholder="PROFILE-1G" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm"></div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-600 mb-1">VLAN <span class="text-red-500">*</span></label>
                        <input type="text" inputmode="numeric" list="reg-vlan-list" x-model="registerData.vlan" @input="registerData.user_vlan=registerData.vlan" placeholder="Pilih atau ketik VLAN" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-600 mb-1">User VLAN <span class="text-red-500">*</span></label>
                        <input type="text" inputmode="numeric" list="reg-vlan-list" x-model="registerData.user_vlan" @input="registerData.vlan=registerData.user_vlan" placeholder="Pilih atau ketik VLAN" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm">
                    </div>
                    {{-- VLAN terdaftar (bisa dicari di datalist) — boleh ketik manual kalau kosong. --}}
                    <datalist id="reg-vlan-list">
                        @foreach($vlans as $vl)
                        <option value="{{ $vl->vlan_id }}">{{ $vl->vlan_id }}{{ $vl->name ? ' — '.$vl->name : '' }}</option>
                        @endforeach
                    </datalist>
                </div>
                <div class="mt-3 border border-gray-100 rounded-lg p-3">
                    <label class="inline-flex items-center gap-2 cursor-pointer">
                        <input type="checkbox" x-model="registerData.use_pppoe" class="w-4 h-4 text-blue-600 rounded">
                        <span class="text-sm font-medium text-gray-700">Aktifkan WAN PPPoE</span>
                    </label>
                    <div x-show="registerData.use_pppoe" x-cloak class="grid grid-cols-2 gap-3 mt-2">
                        <input type="text" x-model="registerData.pppoe_username" placeholder="user.pppoe" class="px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono">
                        <input type="text" x-model="registerData.pppoe_password" placeholder="******" class="px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono">
                    </div>
                </div>
                <div x-show="registerResult" x-cloak class="mt-4 rounded-lg px-4 py-3 text-sm"
                     :class="registerSuccess ? 'bg-green-50 text-green-700 border border-green-200' : 'bg-red-50 text-red-700 border border-red-200'">
                    <span x-text="registerResult" class="font-medium"></span>
                </div>
            </div>
            <div class="flex items-center justify-end gap-2 px-6 py-4 border-t border-gray-100">
                <button @click="registerModal=false" class="px-4 py-2 text-sm text-gray-600 hover:text-gray-800">Batal</button>
                <button @click="submitRegister()" :disabled="registering"
                        class="px-5 py-2 text-sm font-semibold text-white bg-emerald-600 rounded-xl hover:bg-emerald-700 disabled:opacity-50 inline-flex items-center gap-2">
                    <i class="fas" :class="registering?'fa-spinner fa-spin':'fa-plug'"></i>
                    <span x-text="registering?'Mendaftar...':'Register ke OLT'"></span>
                </button>
            </div>
        </div>
    </div>
    </template>

</div>

{{-- ═══ MODAL DETAIL ONU (live dari OLT via Telnet) ═══ --}}
<div id="onu-detail-modal" class="hidden fixed inset-0 flex items-center justify-center p-4" style="z-index:9999;background:rgba(0,0,0,0.5)"
     onclick="if(event.target===this) closeOnuDetail()">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-md max-h-[90vh] flex flex-col">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100 shrink-0">
            <h3 class="font-bold text-gray-800"><i class="fas fa-magnifying-glass-chart mr-2 text-blue-600"></i>Detail ONU <span id="od-title" class="text-gray-500 font-normal text-sm"></span></h3>
            <button type="button" onclick="closeOnuDetail()" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
        </div>
        <div class="p-6 overflow-y-auto flex-1 min-h-0">
            {{-- Loading --}}
            <div id="od-loading" class="text-center py-8 text-gray-400">
                <i class="fas fa-spinner fa-spin text-2xl mb-2 block"></i>
                Mengambil data live dari OLT…
            </div>
            {{-- Error --}}
            <div id="od-error" class="hidden text-sm text-red-600 bg-red-50 border border-red-200 rounded-xl px-4 py-3"></div>
            {{-- Body --}}
            <div id="od-body" class="hidden space-y-4">
                {{-- Info ONU --}}
                <div class="grid grid-cols-1 gap-1.5 text-sm bg-gray-50 rounded-xl px-4 py-3">
                    <div class="flex justify-between gap-3"><span class="text-gray-500">Serial Number</span><span id="od-sn" class="font-mono font-semibold text-gray-800 text-right">—</span></div>
                    <div class="flex justify-between gap-3"><span class="text-gray-500">Nama</span><span id="od-name" class="text-gray-700 text-right truncate">—</span></div>
                    <div class="flex justify-between gap-3"><span class="text-gray-500">Deskripsi</span><span id="od-desc" class="text-gray-700 text-right">—</span></div>
                    <div class="flex justify-between gap-3"><span class="text-gray-500">Jarak (Distance)</span><span id="od-dist" class="font-semibold text-gray-800 text-right">—</span></div>
                    <div class="flex justify-between gap-3"><span class="text-gray-500">Online</span><span id="od-online" class="text-gray-700 text-right">—</span></div>
                    <div class="flex justify-between gap-3"><span class="text-gray-500">Pelanggan</span><span id="od-cust" class="text-gray-700 text-right">—</span></div>
                </div>
                {{-- Sinyal & MAC — dimuat on-demand (perintah telnet berat) --}}
                <div class="border-t border-gray-100 pt-3">
                    <button type="button" id="od-signal-btn" onclick="loadSignal()"
                            class="w-full inline-flex items-center justify-center gap-2 px-4 py-2 text-sm font-semibold bg-emerald-50 text-emerald-700 rounded-xl hover:bg-emerald-100 transition-colors">
                        <i class="fas fa-wave-square text-xs"></i> Muat Sinyal &amp; MAC (live)
                    </button>
                    <div id="od-signal-loading" class="hidden text-center py-4 text-gray-400 text-sm">
                        <i class="fas fa-spinner fa-spin mr-1"></i> Mengambil sinyal &amp; MAC…
                    </div>
                    <div id="od-signal-body" class="hidden mt-3 space-y-3">
                        <div class="grid grid-cols-3 gap-3 text-center">
                            <div class="bg-emerald-50 rounded-xl py-3">
                                <p class="text-[10px] text-emerald-600 font-semibold uppercase">RX ONU</p>
                                <p id="od-rx" class="text-lg font-bold font-mono text-emerald-700">—</p>
                                <p class="text-[9px] text-gray-400">dBm (downstream)</p>
                            </div>
                            <div class="bg-blue-50 rounded-xl py-3">
                                <p class="text-[10px] text-blue-600 font-semibold uppercase">TX ONU</p>
                                <p id="od-tx" class="text-lg font-bold font-mono text-blue-700">—</p>
                                <p class="text-[9px] text-gray-400">dBm (upstream)</p>
                            </div>
                            <div class="bg-indigo-50 rounded-xl py-3">
                                <p class="text-[10px] text-indigo-600 font-semibold uppercase">OLT RX</p>
                                <p id="od-oltrx" class="text-lg font-bold font-mono text-indigo-700">—</p>
                                <p class="text-[9px] text-gray-400">dBm</p>
                            </div>
                        </div>
                        <div>
                            <p class="text-xs font-semibold text-gray-500 uppercase mb-1.5">MAC Address (di belakang ONU)</p>
                            <div id="od-macs" class="space-y-1"></div>
                        </div>
                    </div>
                </div>
                {{-- Konfigurasi ONU — on-demand (show this + show onu running config) --}}
                <div class="border-t border-gray-100 pt-3">
                    <button type="button" id="od-config-btn" onclick="loadOnuConfig()"
                            class="w-full inline-flex items-center justify-center gap-2 px-4 py-2 text-sm font-semibold bg-indigo-50 text-indigo-700 rounded-xl hover:bg-indigo-100 transition-colors">
                        <i class="fas fa-file-code text-xs"></i> Show Konfigurasi (live)
                    </button>
                    <div id="od-config-loading" class="hidden text-center py-4 text-gray-400 text-sm">
                        <i class="fas fa-spinner fa-spin mr-1"></i> Mengambil konfigurasi dari OLT…
                    </div>
                    <div id="od-config-body" class="hidden mt-3 space-y-3">
                        <div>
                            <p class="text-xs font-semibold text-gray-500 uppercase mb-1.5">Interface (show this)</p>
                            <textarea id="od-config-iface" spellcheck="false" rows="6"
                                      class="w-full text-[11px] font-mono bg-gray-900 text-gray-100 rounded-xl p-3 whitespace-pre overflow-x-auto resize-y focus:outline-none focus:ring-2 focus:ring-indigo-500"></textarea>
                        </div>
                        <div>
                            <p class="text-xs font-semibold text-gray-500 uppercase mb-1.5">Running Config (OMCI)</p>
                            <textarea id="od-config-running" spellcheck="false" rows="4"
                                      class="w-full text-[11px] font-mono bg-gray-900 text-gray-100 rounded-xl p-3 whitespace-pre overflow-x-auto resize-y focus:outline-none focus:ring-2 focus:ring-indigo-500"></textarea>
                        </div>
                        <div class="flex items-start gap-2 text-[11px] text-amber-700 bg-amber-50 border border-amber-200 rounded-lg px-3 py-2">
                            <i class="fas fa-triangle-exclamation mt-0.5"></i>
                            <span>Perubahan dikirim langsung ke OLT (<code>wr</code> otomatis). Menghapus baris di editor <b>tidak</b> menghapus config di OLT — tulis <code>no ...</code> untuk menghapus.</span>
                        </div>
                        <button type="button" id="od-config-save" onclick="saveOnuConfig()"
                                class="w-full inline-flex items-center justify-center gap-2 px-4 py-2 text-sm font-semibold bg-indigo-600 text-white rounded-xl hover:bg-indigo-700 transition-colors">
                            <i class="fas fa-paper-plane text-xs"></i> Simpan &amp; Kirim ke OLT
                        </button>
                        <div id="od-config-result" class="hidden text-[11px] font-mono rounded-lg px-3 py-2 whitespace-pre-wrap max-h-40 overflow-y-auto"></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

{{-- ═══ MODAL: Replace Serial Number ═══ --}}
<div id="onu-replacesn-modal" class="hidden fixed inset-0 flex items-center justify-center p-4" style="z-index:9999;background:rgba(0,0,0,0.5)"
     onclick="if(event.target===this) closeReplaceSn()">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-sm">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100">
            <h3 class="font-bold text-gray-800"><i class="fas fa-right-left mr-2 text-amber-500"></i>Ganti Serial Number</h3>
            <button type="button" onclick="closeReplaceSn()" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
        </div>
        <form id="replacesn-form" onsubmit="return submitReplaceSn(event)" class="p-6 space-y-4">
            <p class="text-xs text-gray-500" id="rsn-target"></p>
            <div>
                <label class="block text-xs font-semibold text-gray-600 mb-1">SN Lama</label>
                <input type="text" id="rsn-old" readonly class="w-full px-3 py-2 border border-gray-200 bg-gray-50 rounded-lg text-sm font-mono text-gray-500">
            </div>
            <div>
                <label class="block text-xs font-semibold text-gray-600 mb-1">SN Baru <span class="text-red-500">*</span></label>
                <input type="text" id="rsn-new" required placeholder="Contoh: ZTEGC1234567"
                       class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-amber-400">
                <p class="text-[11px] text-gray-400 mt-1">Service config (VLAN, profile, dll) tetap dipertahankan.</p>
            </div>
            <div id="rsn-result" class="hidden text-sm rounded-lg px-3 py-2"></div>
            <div class="flex justify-end gap-2 pt-1">
                <button type="button" onclick="closeReplaceSn()" class="px-4 py-2 text-sm text-gray-600 hover:text-gray-800">Batal</button>
                <button type="submit" id="rsn-submit" class="px-5 py-2 text-sm font-semibold text-white bg-amber-500 rounded-xl hover:bg-amber-600 inline-flex items-center gap-2">
                    <i class="fas fa-right-left text-xs"></i> Ganti SN
                </button>
            </div>
        </form>
    </div>
</div>

{{-- Global kebab menu (fixed, anti-clip dari overflow tabel) --}}
<div id="onu-row-menu" style="display:none;position:fixed;z-index:9998;min-width:176px"
     class="bg-white rounded-xl shadow-xl border border-gray-100 py-1"></div>

{{-- ═══ MODAL: Konfig ONU (OMCI / pon-onu-mng) — GPON only ═══ --}}
<div id="onu-konfig-modal" class="hidden fixed inset-0 flex items-start justify-center p-4 overflow-y-auto" style="z-index:9999;background:rgba(0,0,0,0.5)"
     onclick="if(event.target===this) closeKonfig()">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-lg my-6">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100">
            <div>
                <h3 class="font-bold text-gray-800"><i class="fas fa-sliders mr-2 text-emerald-600"></i>Konfig ONU (OMCI)</h3>
                <p class="text-xs text-gray-400 mt-0.5" id="kf-target"></p>
            </div>
            <button type="button" onclick="closeKonfig()" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
        </div>
        <div class="p-6 space-y-3 max-h-[65vh] overflow-y-auto">
            <div class="text-[11px] text-amber-700 bg-amber-50 border border-amber-200 rounded-lg px-3 py-2">
                <i class="fas fa-triangle-exclamation"></i> Mengirim perintah <strong>pon-onu-mng</strong> ke OLT (mengubah konfigurasi ONU). Centang hanya bagian yang ingin dikonfigurasi. Perintah ZTE C300 — verifikasi hasil di output.
            </div>

            {{-- PPPoE --}}
            <div class="border border-gray-200 rounded-xl p-3">
                <label class="flex items-center gap-2 cursor-pointer font-semibold text-sm text-gray-700">
                    <input type="checkbox" id="kf-pppoe-on" class="w-4 h-4 text-emerald-600 rounded"> <i class="fas fa-globe text-blue-500"></i> WAN PPPoE
                </label>
                <div class="grid grid-cols-2 gap-2 mt-2">
                    <input id="kf-pppoe-user" placeholder="Username PPPoE" class="px-3 py-2 border border-gray-300 rounded-lg text-sm">
                    <input id="kf-pppoe-pass" placeholder="Password PPPoE" class="px-3 py-2 border border-gray-300 rounded-lg text-sm">
                    <input id="kf-pppoe-vlan" type="number" placeholder="VLAN" class="px-3 py-2 border border-gray-300 rounded-lg text-sm col-span-2">
                </div>
            </div>

            {{-- WAN (dhcp/static) --}}
            <div class="border border-gray-200 rounded-xl p-3">
                <label class="flex items-center gap-2 cursor-pointer font-semibold text-sm text-gray-700">
                    <input type="checkbox" id="kf-wan-on" class="w-4 h-4 text-emerald-600 rounded"> <i class="fas fa-network-wired text-indigo-500"></i> WAN (DHCP / Static)
                </label>
                <div class="grid grid-cols-2 gap-2 mt-2">
                    <select id="kf-wan-mode" class="px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white">
                        <option value="dhcp">DHCP</option>
                        <option value="static">Static</option>
                    </select>
                    <input id="kf-wan-vlan" type="number" placeholder="VLAN" class="px-3 py-2 border border-gray-300 rounded-lg text-sm">
                    <input id="kf-wan-ip" placeholder="IP (static)" class="px-3 py-2 border border-gray-300 rounded-lg text-sm">
                    <input id="kf-wan-mask" placeholder="Netmask (static)" class="px-3 py-2 border border-gray-300 rounded-lg text-sm">
                    <input id="kf-wan-gw" placeholder="Gateway (static)" class="px-3 py-2 border border-gray-300 rounded-lg text-sm col-span-2">
                </div>
            </div>

            {{-- WLAN --}}
            <div class="border border-gray-200 rounded-xl p-3">
                <label class="flex items-center gap-2 cursor-pointer font-semibold text-sm text-gray-700">
                    <input type="checkbox" id="kf-wlan-on" class="w-4 h-4 text-emerald-600 rounded"> <i class="fas fa-wifi text-amber-500"></i> WLAN (WiFi)
                </label>
                <div class="grid grid-cols-2 gap-2 mt-2">
                    <input id="kf-wlan-ssid" placeholder="SSID" class="px-3 py-2 border border-gray-300 rounded-lg text-sm">
                    <input id="kf-wlan-pass" placeholder="Password WiFi" class="px-3 py-2 border border-gray-300 rounded-lg text-sm">
                </div>
            </div>

            {{-- TR-069 --}}
            <div class="border border-gray-200 rounded-xl p-3">
                <label class="flex items-center gap-2 cursor-pointer font-semibold text-sm text-gray-700">
                    <input type="checkbox" id="kf-tr069-on" class="w-4 h-4 text-emerald-600 rounded"> <i class="fas fa-server text-purple-500"></i> TR-069 (ACS)
                </label>
                <div class="grid grid-cols-2 gap-2 mt-2">
                    <input id="kf-tr069-url" placeholder="ACS URL" class="px-3 py-2 border border-gray-300 rounded-lg text-sm col-span-2">
                    <input id="kf-tr069-user" placeholder="ACS Username" class="px-3 py-2 border border-gray-300 rounded-lg text-sm">
                    <input id="kf-tr069-pass" placeholder="ACS Password" class="px-3 py-2 border border-gray-300 rounded-lg text-sm">
                    <div class="col-span-2 flex items-center gap-2">
                        <input id="kf-tr069-inform" type="number" min="1" max="86400" placeholder="Periodic Inform (detik)" class="px-3 py-2 border border-gray-300 rounded-lg text-sm flex-1">
                        <span class="text-xs text-gray-400 shrink-0">detik · default 60</span>
                    </div>
                </div>
                <p class="text-[10px] text-gray-400 mt-1.5"><i class="fas fa-circle-info mr-0.5"></i>Field terisi otomatis dengan ACS default (GenieACS Pandawa). Centang untuk menerapkan.</p>
            </div>

            {{-- Remote --}}
            <div class="border border-gray-200 rounded-xl p-3">
                <label class="flex items-center gap-2 cursor-pointer font-semibold text-sm text-gray-700">
                    <input type="checkbox" id="kf-remote-on" class="w-4 h-4 text-emerald-600 rounded"> <i class="fas fa-display text-rose-500"></i> Remote Management (web/telnet via WAN)
                </label>
            </div>

            <div id="kf-result" class="hidden text-sm rounded-lg px-3 py-2"></div>
            <pre id="kf-output" class="hidden text-[11px] bg-gray-900 text-green-400 rounded-lg p-3 overflow-x-auto whitespace-pre-wrap"></pre>
        </div>
        <div class="flex items-center justify-end gap-2 px-6 py-4 border-t border-gray-100">
            <button type="button" onclick="closeKonfig()" class="px-4 py-2 text-sm text-gray-600 hover:text-gray-800">Batal</button>
            <button type="button" id="kf-submit" onclick="submitKonfig()" class="px-5 py-2 text-sm font-semibold text-white bg-emerald-600 rounded-xl hover:bg-emerald-700 inline-flex items-center gap-2">
                <i class="fas fa-paper-plane text-xs"></i> Kirim ke OLT
            </button>
        </div>
    </div>
</div>

{{-- ═══ MODAL: Tautkan Pelanggan ke ONU ═══ --}}
<div id="onu-link-modal" class="hidden fixed inset-0 flex items-center justify-center p-4" style="z-index:9999;background:rgba(0,0,0,0.5)"
     onclick="if(event.target===this) closeLinkCustomer()">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-lg max-h-[85vh] flex flex-col">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100">
            <div>
                <h3 class="font-bold text-gray-800"><i class="fas fa-user-plus mr-2 text-teal-600"></i>Tautkan Pelanggan</h3>
                <p class="text-xs text-gray-400 mt-0.5" id="lk-target"></p>
            </div>
            <button type="button" onclick="closeLinkCustomer()" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
        </div>
        <div class="p-4 border-b border-gray-100">
            <div class="relative">
                <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-gray-300 text-xs"></i>
                <input type="text" id="lk-search" placeholder="Cari nama / ID pelanggan…" autocomplete="off"
                       class="w-full pl-9 pr-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-teal-400">
            </div>
        </div>
        <div id="lk-list" class="flex-1 overflow-y-auto p-2 space-y-1"></div>
        <div id="lk-result" class="hidden px-6 py-3 text-sm border-t border-gray-100"></div>
    </div>
</div>

{{-- ═══ MODAL: Pindah PON (register ulang di PON baru + hapus PON lama) ═══ --}}
<div id="onu-movepon-modal" class="hidden fixed inset-0 flex items-start justify-center p-4 overflow-y-auto" style="z-index:9999;background:rgba(0,0,0,0.5)"
     onclick="if(event.target===this) closeMovePon()">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-2xl my-6">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100">
            <div>
                <h3 class="font-bold text-gray-800"><i class="fas fa-gears mr-2 text-indigo-600"></i>Detail Konfigurasi ONU</h3>
                <p class="text-xs text-gray-400 mt-0.5" id="mp-target"></p>
            </div>
            <button type="button" onclick="closeMovePon()" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
        </div>
        <div class="p-6 space-y-3 max-h-[75vh] overflow-y-auto">
            {{-- Pilihan mode: tetap di PON lama (edit) atau pindah ke PON baru --}}
            <div class="grid grid-cols-2 gap-2">
                <label id="mp-mode-keep-lbl" class="flex items-start gap-2 border rounded-xl p-3 cursor-pointer transition-colors">
                    <input type="radio" name="mp-mode" value="keep" id="mp-mode-keep" class="mt-0.5 w-4 h-4 text-indigo-600" checked onchange="movePonMode()">
                    <span>
                        <span class="block text-sm font-semibold text-gray-700">Tetap di PON ini</span>
                        <span class="block text-[11px] text-gray-400" id="mp-keep-hint">Edit konfigurasi ONU-ID ini (PON & ONU-ID tetap).</span>
                    </span>
                </label>
                <label id="mp-mode-move-lbl" class="flex items-start gap-2 border rounded-xl p-3 cursor-pointer transition-colors">
                    <input type="radio" name="mp-mode" value="move" id="mp-mode-move" class="mt-0.5 w-4 h-4 text-indigo-600" onchange="movePonMode()">
                    <span>
                        <span class="block text-sm font-semibold text-gray-700">Pindah ke PON lain</span>
                        <span class="block text-[11px] text-gray-400">Hapus dari PON lama, daftar ulang di PON baru (ONU-ID kosong otomatis).</span>
                    </span>
                </label>
            </div>

            <div id="mp-warn-move" class="hidden text-[11px] text-amber-700 bg-amber-50 border border-amber-200 rounded-lg px-3 py-2">
                <i class="fas fa-triangle-exclamation"></i> Mode <strong>Pindah PON</strong>: konfigurasi di PON lama <strong>dihapus</strong> lalu ONU didaftar ulang di PON baru.
            </div>
            <div id="mp-warn-keep" class="text-[11px] text-blue-700 bg-blue-50 border border-blue-200 rounded-lg px-3 py-2">
                <i class="fas fa-circle-info"></i> Mode <strong>Edit</strong>: konfigurasi ONU pada PON & ONU-ID ini diterapkan ulang. Ubah SN bila ganti perangkat ONU. Semua kolom wajib diisi.
            </div>

            <div id="mp-loading" class="text-center py-6 text-gray-400 text-sm"><i class="fas fa-spinner fa-spin mr-1"></i> Membaca konfigurasi ONU…</div>

            <div id="mp-form" class="hidden">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    {{-- Port PON + ONU-ID. Mode keep: readonly (PON lama). Mode move: dropdown + auto free-id. --}}
                    <div>
                        <label class="block text-xs font-semibold text-gray-600 mb-1">Port PON <span class="text-red-500">*</span></label>
                        <input id="mp-old-port" type="text" readonly class="w-full px-3 py-2 border border-gray-200 bg-gray-50 rounded-lg text-sm font-mono text-gray-600">
                        <select id="mp-new-port" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white font-mono">
                            <option value="">— Pilih PON —</option>
                        </select>
                        <p id="mp-free-hint" class="hidden text-[11px] mt-1 px-2 py-1.5 rounded-lg"></p>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-600 mb-1">ONU ID <span class="text-red-500">*</span></label>
                        <input id="mp-new-id" type="text" inputmode="numeric" placeholder="Contoh: 22" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono">
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-gray-600 mb-1">Serial Number <span class="text-red-500">*</span></label>
                        <input id="mp-sn" type="text" placeholder="SN ONU (ubah bila ganti perangkat)" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-600 mb-1">Type ONU <span class="text-red-500">*</span></label>
                        <input id="mp-type" type="text" placeholder="Contoh: ZTE-F601, ALL" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm">
                    </div>

                    <div class="md:col-span-2">
                        <label class="block text-xs font-semibold text-gray-600 mb-1">Nama / Deskripsi <span class="text-red-500">*</span></label>
                        <input id="mp-name" type="text" placeholder="Nama pelanggan atau lokasi" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm">
                    </div>

                    <div><label class="block text-xs font-semibold text-gray-600 mb-1">GemPort <span class="text-red-500">*</span></label><input id="mp-gemport" type="number" min="0" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm"></div>
                    <div><label class="block text-xs font-semibold text-gray-600 mb-1">T-Cont <span class="text-red-500">*</span></label><input id="mp-tcont" type="number" min="0" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm"></div>
                    <div><label class="block text-xs font-semibold text-gray-600 mb-1">Service Port <span class="text-red-500">*</span></label><input id="mp-sp" type="number" min="0" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm"></div>
                    <div><label class="block text-xs font-semibold text-gray-600 mb-1">VPort <span class="text-red-500">*</span></label><input id="mp-vport" type="number" min="0" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm"></div>
                    <div><label class="block text-xs font-semibold text-gray-600 mb-1">Service <span class="text-red-500">*</span></label><input id="mp-service" type="number" min="0" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm"></div>
                    <div><label class="block text-xs font-semibold text-gray-600 mb-1">Profile <span class="text-red-500">*</span></label><input id="mp-profile" type="text" placeholder="PROFILE-1G" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm"></div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-600 mb-1">VLAN <span class="text-red-500">*</span></label>
                        <input id="mp-vlan" type="text" inputmode="numeric" list="reg-vlan-list" oninput="document.getElementById('mp-uvlan').value=this.value" placeholder="Pilih atau ketik VLAN" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-600 mb-1">User VLAN <span class="text-red-500">*</span></label>
                        <input id="mp-uvlan" type="text" inputmode="numeric" list="reg-vlan-list" oninput="document.getElementById('mp-vlan').value=this.value" placeholder="Pilih atau ketik VLAN" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm">
                    </div>
                </div>

                {{-- ═══ OMCI (pon-onu-mng): opsional, muncul saat di-enable ═══ --}}
                <div class="mt-4 border border-gray-200 rounded-xl overflow-hidden">
                    <div class="flex items-center justify-between px-3 py-2.5 bg-gray-50">
                        <div class="flex items-center gap-2">
                            <i class="fas fa-sliders text-emerald-600"></i>
                            <span class="text-sm font-semibold text-gray-700">OMCI (Konfigurasi ONU)</span>
                            <span class="text-[10px] text-gray-400">WAN / PPPoE / WLAN / TR-069</span>
                        </div>
                        {{-- Toggle enable/disable --}}
                        <label class="inline-flex items-center gap-2 cursor-pointer select-none">
                            <span id="mp-omci-state" class="text-[11px] font-medium text-gray-400">Disable</span>
                            <span class="relative inline-block w-10 h-5">
                                <input type="checkbox" id="mp-omci-on" class="peer sr-only" onchange="movePonToggleOmci()">
                                <span class="absolute inset-0 rounded-full bg-gray-300 peer-checked:bg-emerald-500 transition-colors"></span>
                                <span class="absolute left-0.5 top-0.5 w-4 h-4 bg-white rounded-full transition-transform peer-checked:translate-x-5"></span>
                            </span>
                        </label>
                    </div>
                    <div id="mp-omci-fields" class="hidden p-3 space-y-3">
                        <div class="text-[11px] text-amber-700 bg-amber-50 border border-amber-200 rounded-lg px-3 py-2">
                            <i class="fas fa-triangle-exclamation"></i> Centang bagian yang ingin dikonfigurasi. Perintah OMCI (pon-onu-mng) dikirim setelah ONU terdaftar.
                        </div>

                        {{-- PPPoE --}}
                        <div class="border border-gray-200 rounded-xl p-3">
                            <label class="flex items-center gap-2 cursor-pointer font-semibold text-sm text-gray-700">
                                <input type="checkbox" id="mp-omci-pppoe-on" class="w-4 h-4 text-emerald-600 rounded"> <i class="fas fa-globe text-blue-500"></i> WAN PPPoE
                            </label>
                            <div class="grid grid-cols-2 gap-2 mt-2">
                                <input id="mp-omci-pppoe-user" placeholder="Username PPPoE" class="px-3 py-2 border border-gray-300 rounded-lg text-sm">
                                <input id="mp-omci-pppoe-pass" placeholder="Password PPPoE" class="px-3 py-2 border border-gray-300 rounded-lg text-sm">
                                <input id="mp-omci-pppoe-vlan" type="number" placeholder="VLAN" class="px-3 py-2 border border-gray-300 rounded-lg text-sm col-span-2">
                            </div>
                        </div>

                        {{-- WAN dhcp/static --}}
                        <div class="border border-gray-200 rounded-xl p-3">
                            <label class="flex items-center gap-2 cursor-pointer font-semibold text-sm text-gray-700">
                                <input type="checkbox" id="mp-omci-wan-on" class="w-4 h-4 text-emerald-600 rounded"> <i class="fas fa-network-wired text-indigo-500"></i> WAN (DHCP / Static)
                            </label>
                            <div class="grid grid-cols-2 gap-2 mt-2">
                                <select id="mp-omci-wan-mode" class="px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white" data-no-search>
                                    <option value="dhcp">DHCP</option>
                                    <option value="static">Static</option>
                                </select>
                                <input id="mp-omci-wan-vlan" type="number" placeholder="VLAN" class="px-3 py-2 border border-gray-300 rounded-lg text-sm">
                                <input id="mp-omci-wan-ip" placeholder="IP (static)" class="px-3 py-2 border border-gray-300 rounded-lg text-sm">
                                <input id="mp-omci-wan-mask" placeholder="Netmask (static)" class="px-3 py-2 border border-gray-300 rounded-lg text-sm">
                                <input id="mp-omci-wan-gw" placeholder="Gateway (static)" class="px-3 py-2 border border-gray-300 rounded-lg text-sm col-span-2">
                            </div>
                        </div>

                        {{-- WLAN --}}
                        <div class="border border-gray-200 rounded-xl p-3">
                            <label class="flex items-center gap-2 cursor-pointer font-semibold text-sm text-gray-700">
                                <input type="checkbox" id="mp-omci-wlan-on" class="w-4 h-4 text-emerald-600 rounded"> <i class="fas fa-wifi text-amber-500"></i> WLAN (WiFi)
                            </label>
                            <div class="grid grid-cols-2 gap-2 mt-2">
                                <input id="mp-omci-wlan-ssid" placeholder="SSID" class="px-3 py-2 border border-gray-300 rounded-lg text-sm">
                                <input id="mp-omci-wlan-pass" placeholder="Password WiFi" class="px-3 py-2 border border-gray-300 rounded-lg text-sm">
                            </div>
                        </div>

                        {{-- TR-069 --}}
                        <div class="border border-gray-200 rounded-xl p-3">
                            <label class="flex items-center gap-2 cursor-pointer font-semibold text-sm text-gray-700">
                                <input type="checkbox" id="mp-omci-tr069-on" class="w-4 h-4 text-emerald-600 rounded"> <i class="fas fa-server text-purple-500"></i> TR-069 (ACS)
                            </label>
                            <div class="grid grid-cols-2 gap-2 mt-2">
                                <input id="mp-omci-tr069-url" placeholder="ACS URL" class="px-3 py-2 border border-gray-300 rounded-lg text-sm col-span-2">
                                <input id="mp-omci-tr069-user" placeholder="ACS Username" class="px-3 py-2 border border-gray-300 rounded-lg text-sm">
                                <input id="mp-omci-tr069-pass" placeholder="ACS Password" class="px-3 py-2 border border-gray-300 rounded-lg text-sm">
                                <input id="mp-omci-tr069-inform" type="number" min="1" max="86400" placeholder="Periodic Inform (detik)" class="px-3 py-2 border border-gray-300 rounded-lg text-sm col-span-2">
                            </div>
                        </div>

                        {{-- Remote --}}
                        <div class="border border-gray-200 rounded-xl p-3">
                            <label class="flex items-center gap-2 cursor-pointer font-semibold text-sm text-gray-700">
                                <input type="checkbox" id="mp-omci-remote-on" class="w-4 h-4 text-emerald-600 rounded"> <i class="fas fa-display text-rose-500"></i> Remote Management (web/telnet via WAN)
                            </label>
                        </div>
                    </div>
                </div>

                <div id="mp-result" class="hidden text-sm rounded-lg px-3 py-2 mt-3"></div>
                <pre id="mp-output" class="hidden text-[11px] bg-gray-900 text-green-400 rounded-lg p-3 overflow-x-auto whitespace-pre-wrap max-h-52 mt-3"></pre>
            </div>
        </div>
        <div class="flex items-center justify-end gap-2 px-6 py-4 border-t border-gray-100">
            <button type="button" onclick="closeMovePon()" class="px-4 py-2 text-sm text-gray-600 hover:text-gray-800">Batal</button>
            <button type="button" id="mp-submit" onclick="submitMovePon()" class="px-5 py-2 text-sm font-semibold text-white bg-indigo-600 rounded-xl hover:bg-indigo-700 inline-flex items-center gap-2 disabled:opacity-50">
                <i class="fas fa-floppy-disk text-xs"></i> <span id="mp-submit-label">Terapkan Konfigurasi</span>
            </button>
        </div>
    </div>
</div>

{{-- ═══ BAR: Aksi Massal (muncul saat ada ONU dipilih) ═══ --}}
<div id="onu-bulk-bar" class="hidden fixed left-1/2 -translate-x-1/2 bottom-6" style="z-index:9998">
    <div class="flex items-center gap-3 bg-gray-900 text-white rounded-2xl shadow-2xl px-4 py-2.5">
        <span class="text-sm"><strong id="onu-bulk-count">0</strong> ONU dipilih</span>
        <button type="button" onclick="openBulkMove()" class="inline-flex items-center gap-1.5 px-3 py-1.5 text-sm font-semibold rounded-xl bg-indigo-600 hover:bg-indigo-700">
            <i class="fas fa-arrows-turn-right"></i> Pindahkan PON Massal
        </button>
        <button type="button" onclick="onuClearSelection()" class="text-gray-300 hover:text-white text-sm px-2">Batal</button>
    </div>
</div>

{{-- ═══ MODAL: Pindah PON Massal ═══ --}}
<div id="onu-bulkmove-modal" class="hidden fixed inset-0 flex items-start justify-center p-4 overflow-y-auto" style="z-index:9999;background:rgba(0,0,0,0.5)"
     onclick="if(event.target===this) closeBulkMove()">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-lg my-6">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100">
            <div>
                <h3 class="font-bold text-gray-800"><i class="fas fa-arrows-turn-right mr-2 text-indigo-600"></i>Pindah PON Massal</h3>
                <p class="text-xs text-gray-400 mt-0.5" id="bm-target"></p>
            </div>
            <button type="button" onclick="closeBulkMove()" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
        </div>
        <div class="p-6 space-y-3 max-h-[75vh] overflow-y-auto">
            <div class="text-[11px] text-amber-700 bg-amber-50 border border-amber-200 rounded-lg px-3 py-2">
                <i class="fas fa-triangle-exclamation"></i> Setiap ONU akan <strong>dihapus dari PON lama</strong> lalu <strong>didaftar ulang</strong> di PON tujuan dengan <strong>ONU-ID kosong otomatis</strong>. Parameter (VLAN/T-Cont/GemPort/Service/Profile) diambil dari konfigurasi PON lama masing-masing ONU (profile default <strong>PANDAWA</strong>).
            </div>

            <div>
                <label class="block text-xs font-semibold text-gray-600 mb-1">Port PON tujuan <span class="text-red-500">*</span></label>
                <select id="bm-new-port" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white font-mono">
                    <option value="">— Pilih PON —</option>
                </select>
                <p class="text-[11px] text-gray-400 mt-1">Hanya port pada OLT yang sama dengan ONU terpilih.</p>
            </div>

            <div id="bm-list" class="text-[11px] text-gray-600 border border-gray-100 rounded-lg divide-y divide-gray-100 max-h-40 overflow-y-auto"></div>

            <div id="bm-result" class="hidden text-sm rounded-lg px-3 py-2"></div>
            <div id="bm-progress" class="hidden text-[11px] font-mono bg-gray-900 text-green-400 rounded-lg p-3 overflow-x-auto whitespace-pre-wrap max-h-52"></div>
        </div>
        <div class="flex items-center justify-end gap-2 px-6 py-4 border-t border-gray-100">
            <button type="button" onclick="closeBulkMove()" class="px-4 py-2 text-sm text-gray-600 hover:text-gray-800">Batal</button>
            <button type="button" id="bm-submit" onclick="submitBulkMove()" class="px-5 py-2 text-sm font-semibold text-white bg-indigo-600 rounded-xl hover:bg-indigo-700 inline-flex items-center gap-2 disabled:opacity-50">
                <i class="fas fa-arrows-turn-right text-xs"></i> Pindahkan
            </button>
        </div>
    </div>
</div>

{{-- ═══ MODAL: Loading Sinkron Port (Filter & Sinkron) ═══ --}}
<div id="onu-syncload-modal" class="hidden fixed inset-0 flex items-center justify-center p-4" style="z-index:9999;background:rgba(0,0,0,0.55)">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-sm px-6 py-8 text-center">
        <div class="w-16 h-16 mx-auto rounded-full bg-blue-50 flex items-center justify-center mb-4">
            <i class="fas fa-rotate fa-spin text-blue-500 text-2xl"></i>
        </div>
        <h3 class="font-bold text-gray-800">Menyinkronkan Port</h3>
        <p class="text-sm text-gray-500 mt-1">Mengambil data ONU port <span id="sl-port" class="font-semibold text-gray-700 font-mono"></span> dari OLT…</p>
        <div class="mt-4 h-1.5 bg-gray-100 rounded-full overflow-hidden">
            <div class="h-full bg-blue-500 animate-pulse" style="width:60%"></div>
        </div>
        <p id="sl-note" class="text-[11px] text-gray-400 mt-3">Mohon tunggu, biasanya beberapa detik…</p>
        <button type="button" onclick="syncLoadBackground()"
                class="mt-4 inline-flex items-center gap-1.5 px-4 py-1.5 text-xs text-gray-600 bg-gray-100 rounded-lg hover:bg-gray-200">
            <i class="fas fa-arrow-down-to-line"></i> Tutup, jalankan di background
        </button>
    </div>
</div>

{{-- ═══ MODAL: Konfirmasi Unregister ONU ═══ --}}
<div id="onu-unreg-modal" class="hidden fixed inset-0 flex items-center justify-center p-4" style="z-index:9999;background:rgba(0,0,0,0.5)"
     onclick="if(event.target===this) closeUnreg()">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-sm overflow-hidden">
        <div class="px-6 pt-6 pb-4 text-center">
            <div class="w-14 h-14 mx-auto rounded-full bg-red-100 flex items-center justify-center mb-3">
                <i class="fas fa-trash-can text-red-500 text-xl"></i>
            </div>
            <h3 class="font-bold text-gray-800 text-lg">Hapus / Unregister ONU</h3>
            <p class="text-sm text-gray-500 mt-1">ONU <span id="ur-label" class="font-semibold text-gray-700"></span> akan <strong>dilepas dari OLT</strong>.</p>
            <div class="mt-3 text-xs text-amber-700 bg-amber-50 border border-amber-200 rounded-lg px-3 py-2 inline-flex items-center gap-1.5">
                <i class="fas fa-triangle-exclamation"></i> Tindakan ini mengubah konfigurasi OLT.
            </div>
            <div id="ur-result" class="hidden mt-3 text-sm rounded-lg px-3 py-2"></div>
        </div>
        <div class="flex items-center gap-2 px-6 py-4 bg-gray-50 border-t border-gray-100">
            <button type="button" onclick="closeUnreg()" class="flex-1 px-4 py-2 text-sm text-gray-600 bg-white border border-gray-200 rounded-xl hover:bg-gray-100">Batal</button>
            <button type="button" id="ur-confirm" onclick="confirmUnreg()" class="flex-1 px-4 py-2 text-sm font-semibold text-white bg-red-600 rounded-xl hover:bg-red-700 inline-flex items-center justify-center gap-2">
                <i class="fas fa-trash"></i> Ya, Hapus
            </button>
        </div>
    </div>
</div>

@push('scripts')
<script>
// ── Indikator progres sinkronisasi ONU (polling) ──────────────────────────────
(function () {
    const wrap = document.getElementById('onu-sync-progress');
    if (!wrap) return;
    const $ = id => document.getElementById(id);
    let timer = null, lastStatus = null, currentRunId = '';

    // Tanda dismiss permanen per-sesi sync (disimpan di localStorage).
    const getDismissed = () => { try { return localStorage.getItem('onuSyncDismiss') || ''; } catch (e) { return ''; } };
    // Tombol silang → tutup permanen sync run ini + hentikan polling.
    window.onuSyncDismiss = function () {
        try { if (currentRunId) localStorage.setItem('onuSyncDismiss', currentRunId); } catch (e) {}
        wrap.classList.add('hidden');
        if (timer) { clearInterval(timer); timer = null; }
    };

    function render(p) {
        if (!p || p.status === 'idle') { wrap.classList.add('hidden'); return; }
        // Identitas run yang stabil. Kalau sudah di-dismiss → jangan tampilkan lagi.
        currentRunId = String(p.started_at || p.finished_at || p.at || '');
        if (currentRunId && currentRunId === getDismissed()) {
            wrap.classList.add('hidden');
            if (timer) { clearInterval(timer); timer = null; }
            return;
        }
        const total = +p.total_olt || 0, done = +p.done_olt || 0;
        const pct = total > 0 ? Math.min(100, Math.round(done / total * 100)) : (p.status === 'completed' ? 100 : 5);
        $('osp-total').textContent  = total;
        $('osp-done').textContent   = done;
        $('osp-synced').textContent = +p.synced || 0;
        $('osp-bar').style.width    = pct + '%';
        $('osp-scope').textContent  = p.current ? ('Sedang: ' + p.current) : '';

        const st = {
            queued:    { t: 'Sinkronisasi ONU antri…',    pill: 'Antri',    cls: 'bg-amber-100 text-amber-700', bar: 'bg-amber-500', icon: 'fa-clock', spin: true },
            running:   { t: 'Sinkronisasi ONU berjalan…', pill: 'Berjalan', cls: 'bg-blue-100 text-blue-700',   bar: 'bg-blue-500',  icon: 'fa-rotate', spin: true },
            completed: { t: 'Sinkronisasi ONU selesai',   pill: 'Selesai',  cls: 'bg-emerald-100 text-emerald-700', bar: 'bg-emerald-500', icon: 'fa-check-circle', spin: false },
        }[p.status] || { t: 'Sinkronisasi ONU', pill: p.status, cls: 'bg-gray-100 text-gray-600', bar: 'bg-blue-500', icon: 'fa-rotate', spin: false };

        $('osp-title').textContent = st.t;
        $('osp-pill').textContent  = st.pill;
        $('osp-pill').className     = 'text-[10px] font-medium px-2 py-0.5 rounded-full ' + st.cls;
        $('osp-bar').className      = 'h-full transition-all ' + st.bar;
        $('osp-icon-i').className   = 'fas ' + st.icon + (st.spin ? ' fa-spin' : '');
        wrap.classList.remove('hidden');

        if (p.status === 'completed') {
            if (timer) { clearInterval(timer); timer = null; }
            // Tutup PERMANEN run ini supaya banner "Selesai" tak muncul lagi
            // (termasuk setelah reload) — sesuai permintaan tutup permanen saat selesai.
            try { if (currentRunId) localStorage.setItem('onuSyncDismiss', currentRunId); } catch (e) {}
            if (window._onuSyncReturnUrl) {
                // Filter-sinkron: balik ke URL terfilter (tetap di card/pon yg sama).
                const target = window._onuSyncReturnUrl; window._onuSyncReturnUrl = null;
                setTimeout(() => { window.location = target; }, 1200);
            } else if (lastStatus === 'running' || lastStatus === 'queued') {
                setTimeout(() => window.location.reload(), 1500);
            } else {
                wrap.classList.add('hidden');
            }
        }
        lastStatus = p.status;
    }

    async function poll() {
        try { const r = await fetch('{{ route('onu.sync-status') }}', { headers: { 'Accept': 'application/json' } }); render(await r.json()); }
        catch (e) {}
    }
    function start() { if (!timer) timer = setInterval(poll, 3000); }
    // Hook supaya komponen filter bisa memulai polling setelah memicu sync.
    window._onuStartProgress = function () { poll(); start(); };

    // Filter & Sinkron PON → MODAL loading (bukan banner). POST sync 1 port,
    // poll status sampai selesai, lalu reload ke URL terfilter yang sama.
    let _slBg = false;            // true = user pilih jalankan di background
    window._slReturnUrl = '';
    // Tombol "Tutup, jalankan di background": sembunyikan modal, alihkan ke banner
    // progres; sync tetap jalan & banner reload otomatis ke URL terfilter saat selesai.
    window.syncLoadBackground = function () {
        _slBg = true;
        document.getElementById('onu-syncload-modal').classList.add('hidden');
        window._onuSyncReturnUrl = window._slReturnUrl;
        if (window._onuStartProgress) window._onuStartProgress();
    };
    window.filterSyncLoading = async function (oltId, port, returnUrl) {
        _slBg = false; window._slReturnUrl = returnUrl;
        const modal = document.getElementById('onu-syncload-modal');
        document.getElementById('sl-port').textContent = port;
        document.getElementById('sl-note').textContent = 'Mohon tunggu, biasanya beberapa detik…';
        modal.classList.remove('hidden');
        try {
            const body = new URLSearchParams({ _token: '{{ csrf_token() }}', olt_id: oltId, port });
            await fetch('{{ route('onu.sync') }}', { method: 'POST', headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}' }, body });
        } catch (e) { window.location = returnUrl; return; }

        // Poll status tiap 2 dtk sampai 'completed' (atau batas waktu).
        const deadline = Date.now() + 180000; // 3 menit pengaman
        const tick = async () => {
            if (_slBg) return; // user pindah ke background → banner yang menangani
            try {
                const r = await fetch('{{ route('onu.sync-status') }}', { headers: { 'Accept': 'application/json' } });
                const s = await r.json();
                if (s.status === 'completed' || Date.now() > deadline) {
                    // Tandai run ini dismissed → banner tak berkedip setelah reload.
                    try { const rid = String(s.started_at || s.finished_at || s.at || ''); if (rid) localStorage.setItem('onuSyncDismiss', rid); } catch (e) {}
                    document.getElementById('sl-note').textContent = 'Selesai. Memuat data…';
                    setTimeout(() => { window.location = returnUrl; }, 600);
                    return;
                }
            } catch (e) {}
            setTimeout(tick, 2000);
        };
        setTimeout(tick, 1500);
    };

    poll().then(() => { if (lastStatus === 'queued' || lastStatus === 'running') start(); });
    // Kalau form sync disubmit, mulai polling.
    document.addEventListener('submit', e => {
        if (e.target?.action && e.target.action.includes('{{ route('onu.sync') }}')) {
            setTimeout(() => { poll(); start(); }, 1200);
        }
    });
})();

// ── Kebab menu aksi per-baris (Detail / Konfig ONU / Replace SN / Unregister) ──
(function () {
    const menu = document.getElementById('onu-row-menu');
    let activeBtn = null;
    function closeMenu() { menu.style.display = 'none'; activeBtn = null; }
    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c])); }

    function openMenu(btn) {
        const d = btn.dataset;
        const label = `${d.olt} · ${d.port}:${d.onuid}`;
        let html = `<button type="button" data-act="detail" class="w-full flex items-center gap-2.5 px-4 py-2 text-sm text-gray-700 hover:bg-blue-50">
                        <i class="fas fa-magnifying-glass-chart w-4 text-blue-500"></i> Detail</button>
                 <button type="button" data-act="link" class="w-full flex items-center gap-2.5 px-4 py-2 text-sm text-gray-700 hover:bg-teal-50">
                        <i class="fas fa-user-plus w-4 text-teal-500"></i> Tautkan Pelanggan</button>`;
        // EPON (HSGQ) → Detail + Tautkan saja. Replace/Detail Konfig/Unregister khusus GPON (ZTE).
        if (d.gpon === '1') {
            html += `<button type="button" data-act="replace" class="w-full flex items-center gap-2.5 px-4 py-2 text-sm text-gray-700 hover:bg-amber-50">
                        <i class="fas fa-right-left w-4 text-amber-500"></i> Replace SN</button>
                 <button type="button" data-act="movepon" class="w-full flex items-center gap-2.5 px-4 py-2 text-sm text-gray-700 hover:bg-indigo-50">
                        <i class="fas fa-gears w-4 text-indigo-500"></i> Detail Konfigurasi</button>
                 <div class="my-1 border-t border-gray-100"></div>
                 <button type="button" data-act="unregister" class="w-full flex items-center gap-2.5 px-4 py-2 text-sm text-red-600 hover:bg-red-50">
                        <i class="fas fa-trash w-4"></i> Unregister</button>`;
        }
        menu.innerHTML = html;

        menu.querySelectorAll('button[data-act]').forEach(b => {
            b.addEventListener('click', () => {
                const act = b.dataset.act;
                closeMenu();
                if (act === 'detail')     onuDetail(d.detail, d.olt, d.port, d.onuid);
                if (act === 'link')       onuLinkCustomer(d.link, label);
                if (act === 'replace')    onuReplaceSn(d.replace, label, d.sn);
                if (act === 'movepon')    onuMovePon(d.moveponInfo, d.movepon, d.oltid, label);
                if (act === 'unregister') onuUnregister(d.unregister, label);
            });
        });

        menu.style.visibility = 'hidden';
        menu.style.display = 'block';
        const mh = menu.offsetHeight, mw = 176;
        menu.style.visibility = '';
        const r = btn.getBoundingClientRect();
        const top = (window.innerHeight - r.bottom >= mh + 8) ? r.bottom + 4 : r.top - mh - 4;
        const left = Math.max(8, Math.min(r.right - mw, window.innerWidth - mw - 8));
        menu.style.top = top + 'px';
        menu.style.left = left + 'px';
    }

    document.querySelectorAll('.onu-kebab').forEach(btn => {
        btn.addEventListener('click', function (e) {
            e.stopPropagation();
            if (activeBtn === this) { closeMenu(); return; }
            activeBtn = this; openMenu(this);
        });
    });
    document.addEventListener('click', closeMenu);
    window.addEventListener('scroll', closeMenu, true);
})();

// Komponen Alpine: Show ONU Unconfig + Register (semua OLT GPON).
function onuUnconfig() {
    return {
        syncOpen: false,
        settingsOpen: false,
        syncOltId: '',
        syncPorts: [],
        syncPortsLoading: false,

        // ── Report PON ───────────────────────────────────────────────────────
        reportOpen: false,
        reportOltId: '',
        reportLoading: false,
        reportRows: [],
        reportSummary: { pon_count: 0, total_registered: 0, total_empty: 0 },
        openReport() { this.reportOpen = true; this.reportOltId = ''; this.reportRows = []; },
        async loadReport() {
            if (!this.reportOltId) { this.reportRows = []; return; }
            this.reportLoading = true;
            this.reportRows = [];
            try {
                const r = await fetch('{{ route('onu.pon-report') }}?olt_id=' + this.reportOltId, { headers: { 'Accept': 'application/json' } });
                const d = await r.json();
                this.reportRows = d.ports || [];
                this.reportSummary = { pon_count: d.pon_count || 0, total_registered: d.total_registered || 0, total_empty: d.total_empty || 0 };
            } catch (e) {
                this.reportRows = [];
            } finally {
                this.reportLoading = false;
            }
        },

        ponCheckingAll: false,
        // Cek TX PON live 1 PON (telnet ke OLT) → simpan & tampilkan.
        async checkPon(r) {
            if (!this.reportOltId || r._checking) return;
            r._checking = true;
            try {
                const body = new URLSearchParams({ _token: '{{ csrf_token() }}', olt_id: this.reportOltId, port: r.port });
                const res = await fetch('{{ route('onu.check-pon') }}', {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json' },
                    body,
                });
                const d = await res.json();
                if (d.success) { r.tx_pon = d.tx_pon; }
                else { alert(d.message || 'Gagal cek PON.'); }
            } catch (e) {
                alert('Gagal cek PON: ' + e.message);
            } finally {
                r._checking = false;
            }
        },
        // Cek TX PON semua PON pada OLT terpilih (berurutan, 1 sesi telnet per PON).
        async checkAllPon() {
            if (!this.reportOltId || this.ponCheckingAll) return;
            this.ponCheckingAll = true;
            try {
                for (const r of this.reportRows) { await this.checkPon(r); }
            } finally {
                this.ponCheckingAll = false;
            }
        },

        // ── Filter Card/PON (dari OLT terpilih) ──────────────────────────────
        fOltId: @js(request('olt_id', '')),
        fCard:  @js((string) request('card', '')),
        fPon:   @js((string) request('pon', '')),
        // fPorts di-seed dari SERVER (port OLT terpilih) → dropdown Card/PON langsung
        // terisi tanpa nunggu fetch, jadi nilai filter TIDAK tereset setelah Filter/Sinkron.
        fPorts: @js($filterPorts ?? []),
        fPortsLoading: false,

        // Card & PON diturunkan (getter) dari fPorts + fCard → opsi konsisten & ada
        // sejak paint pertama (dulu diisi async → x-model gagal set → filter reset).
        get fCards() {
            return [...new Set(this.fPorts.map(p => (String(p).split('/')[1] || '')).filter(Boolean))]
                .sort((a, b) => Number(a) - Number(b));
        },
        get fPons() {
            if (!this.fCard) return [];
            return [...new Set(this.fPorts
                .filter(p => String(p).split('/')[1] === String(this.fCard))
                .map(p => (String(p).split('/')[2] || '')).filter(Boolean))]
                .sort((a, b) => Number(a) - Number(b));
        },

        async initFilter() {
            // fPorts di-seed server → fCards/fPons (getter) & nilai fCard/fPon (dari
            // request) langsung konsisten. Kalau server tak menyertakan port (mis.
            // olt_id ada tapi belum ada data ONU), ambil via fetch (nilai tetap dijaga).
            if (this.fOltId && !this.fPorts.length) {
                await this.loadFilterPorts(true);
            }
            // Halaman SUDAH terfilter ke card/pon. Kalau ada ?sync_port= → jalankan
            // sinkronisasi port itu DI SINI (tetap di card/pon), lalu reload ke URL
            // yang sama (tanpa sync_port) saat selesai.
            const usp = new URLSearchParams(window.location.search);
            const sp = usp.get('sync_port');
            if (sp && this.fOltId) {
                usp.delete('sync_port');
                const cleanUrl = window.location.pathname + (usp.toString() ? '?' + usp.toString() : '');
                // Bersihkan address bar supaya pagination/link tak ikut sync_port.
                try { history.replaceState({}, '', cleanUrl); } catch (e) {}
                // Khusus filter-sinkron: pakai MODAL loading (bukan banner progres).
                window.filterSyncLoading(this.fOltId, sp, cleanUrl);
            }
        },

        // Muat port OLT (dipakai saat GANTI OLT). fCards/fPons ikut ter-update otomatis
        // karena getter dari fPorts.
        async loadFilterPorts(keep = false) {
            if (!keep) { this.fCard = ''; this.fPon = ''; }
            if (!this.fOltId) { this.fPorts = []; return; }
            this.fPortsLoading = true;
            try {
                const r = await fetch('{{ route('onu.olt-ports') }}?olt_id=' + this.fOltId, { headers: { 'Accept': 'application/json' } });
                this.fPorts = await r.json();
            } catch (e) { this.fPorts = []; }
            finally { this.fPortsLoading = false; }
        },

        // Tombol Filter: kalau OLT+Card+PON lengkap → SINKRON port itu ke OLT
        // (tampilkan loading via banner progres) lalu tampilkan datanya;
        // selain itu filter biasa (submit GET).
        // Tombol Sinkron: navigasi ke URL terfilter port itu + ?sync_port → sinkron
        // di halaman tujuan (modal loading) lalu tetap di card/pon yang sama.
        syncSelectedPort(btn) {
            const form = btn.closest('form');
            const port = this.fPorts.find(p => { const s = p.split('/'); return s[1] === String(this.fCard) && s[2] === String(this.fPon); });
            if (!port) { form.submit(); return; }
            const params = new URLSearchParams(new FormData(form));
            params.set('sync_port', port);
            window.location = form.action + '?' + params.toString();
        },
        unconfigModal: false,
        unconfigLoading: false,
        unconfigScanned: false,
        unconfigOltId: '',
        unconfigList: [],
        unconfigErrors: [],
        registerBase: '{{ url('olt') }}',
        // Register
        registerModal: false,
        registering: false,
        registerResult: '',
        registerSuccess: false,
        freeIds: [],
        freeIdLoading: false,
        registerData: { olt_id: '', olt_name: '', port: '', id: '', sn: '', type: 'ALL', name: '', gemport: 1, tcont: 1, service_port: 1, vport: 1, service: 1, vlan: '', user_vlan: '', profile: 'PANDAWA', use_pppoe: false, pppoe_username: '', pppoe_password: '', link: '' },

        // ── Combobox "Tautkan ke Pelanggan" (opsional) di form Register ONU ──
        // Calon pelanggan (tiket pemasangan terbuka) dikirim server sbg JSON kecil;
        // pelanggan dicari via AJAX (bisa ribuan → tidak di-render semua).
        linkProspects: @json($linkProspects),
        linkSource: 'prospect',   // 'prospect' (dari tiket) | 'customer' (dari pelanggan)
        linkOpen: false,
        linkQuery: '',
        linkCustomers: [],        // hasil AJAX onu.customer-search
        linkLoading: false,
        linkLabel: '',
        linkActive: -1,
        linkTimer: null,
        linkReq: 0,               // penanda request terakhir (abaikan respons basi)
        linkAutoName: '',         // nama yg terakhir di-auto-isi (boleh ditimpa saat ganti pilihan)

        // Pertahankan flag perusahaan (?c=b) pada URL fetch bila ada di halaman.
        withCompanyFlag(url) {
            const c = new URLSearchParams(window.location.search).get('c');
            return c ? url + (url.includes('?') ? '&' : '?') + 'c=' + encodeURIComponent(c) : url;
        },
        toggleLinkDropdown() {
            this.linkOpen = !this.linkOpen;
            if (!this.linkOpen) return;
            this.linkQuery = ''; this.linkActive = -1;
            if (this.linkSource === 'customer') this.searchLinkCustomers();
            this.$nextTick(() => this.$refs.linkSearch && this.$refs.linkSearch.focus());
        },
        setLinkSource(src) {
            if (this.linkSource === src) return;
            this.linkSource = src; this.linkActive = -1;
            if (src === 'customer') this.searchLinkCustomers();
            this.$nextTick(() => this.$refs.linkSearch && this.$refs.linkSearch.focus());
        },
        onLinkQuery() {
            this.linkActive = -1;
            if (this.linkSource !== 'customer') return;
            clearTimeout(this.linkTimer);
            this.linkTimer = setTimeout(() => this.searchLinkCustomers(), 300);
        },
        async searchLinkCustomers() {
            const reqId = ++this.linkReq;
            this.linkLoading = true;
            try {
                const url = this.withCompanyFlag('{{ route('onu.customer-search') }}?full=1&q=' + encodeURIComponent(this.linkQuery.trim()));
                const r = await fetch(url, { headers: { 'Accept': 'application/json' } });
                const rows = await r.json();
                if (reqId !== this.linkReq) return;
                this.linkCustomers = (Array.isArray(rows) ? rows : []).map(c => ({
                    value: 'customer:' + c.id, kind: 'customer', name: c.name, customer_id: c.customer_id,
                    status: c.status, linked: c.linked, pppoe_username: c.pppoe_username,
                    pppoe_password: c.pppoe_password, vlan: c.vlan, user_vlan: c.vlan,
                }));
            } catch (e) {
                if (reqId === this.linkReq) this.linkCustomers = [];
            } finally {
                if (reqId === this.linkReq) this.linkLoading = false;
            }
        },
        // Daftar item sesuai sumber. Prospek disaring di klien (nama / no. tiket / PPPoE).
        linkItems() {
            if (this.linkSource === 'customer') return this.linkCustomers;
            const q = this.linkQuery.trim().toLowerCase();
            if (!q) return this.linkProspects;
            return this.linkProspects.filter(p =>
                [p.name, p.ticket_number, p.pppoe_username].some(v => v && String(v).toLowerCase().includes(q)));
        },
        linkSubLabel(it) {
            if (it.kind === 'prospect') {
                return 'Tiket ' + (it.ticket_number || '-') + ' · pemasangan' + (it.pppoe_username ? ' · ' + it.pppoe_username : '');
            }
            return (it.customer_id || '-') + (it.pppoe_username ? ' · ' + it.pppoe_username : '')
                + (it.status && it.status !== 'active' ? ' · ' + it.status : '');
        },
        moveLinkActive(step) {
            const n = this.linkItems().length;
            if (!n) { this.linkActive = -1; return; }
            this.linkActive = (this.linkActive + step + n) % n;
        },
        pickLinkActive() {
            const items = this.linkItems();
            const it = items[this.linkActive >= 0 ? this.linkActive : 0];
            if (it) this.pickLink(it);
        },
        // Nama/Deskripsi ONU tanpa spasi: spasi (beruntun) → "-".
        noSpace(v) { return String(v ?? '').replace(/\s+/g, '-'); },

        // Pilih target → auto-isi field yg masih kosong (Nama, PPPoE, VLAN).
        pickLink(it) {
            const d = this.registerData;
            d.link = it.value;
            this.linkLabel = it.kind === 'prospect'
                ? it.name + ' · Tiket ' + (it.ticket_number || '-')
                : it.name + (it.customer_id ? ' (' + it.customer_id + ')' : '');
            // Nama ONU: isi bila kosong / masih hasil auto-isi sebelumnya (max 64 = batas validasi).
            if (!d.name.trim() || d.name === this.linkAutoName) {
                d.name = this.noSpace(String(it.name || '')).slice(0, 64);
                this.linkAutoName = d.name;
            }
            if (it.pppoe_username) {
                if (!d.pppoe_username) d.pppoe_username = it.pppoe_username;
                if (!d.pppoe_password && it.pppoe_password) d.pppoe_password = it.pppoe_password;
                // WAN PPPoE default TIDAK dicentang — user centang manual bila perlu.
            }
            if (it.vlan && d.vlan === '')           d.vlan = String(it.vlan);
            const uv = it.user_vlan || it.vlan;
            if (uv && d.user_vlan === '')           d.user_vlan = String(uv);
            this.linkOpen = false;
        },
        clearLink() {
            this.registerData.link = ''; this.linkLabel = '';
            this.linkOpen = false;
        },

        openUnconfig() { this.unconfigModal = true; },

        async loadUnconfig() {
            this.unconfigLoading = true;
            this.unconfigErrors = [];
            try {
                const qs = this.unconfigOltId ? ('?olt_id=' + this.unconfigOltId) : '';
                const r = await fetch('{{ route('onu.unconfig-all') }}' + qs, { headers: { 'Accept': 'application/json' } });
                const d = await r.json();
                this.unconfigList   = d.onts || [];
                this.unconfigErrors = d.errors || [];
                if (d.register_base) this.registerBase = d.register_base;
            } catch (e) {
                this.unconfigErrors = ['Gagal memuat data dari server.'];
            } finally {
                this.unconfigLoading = false;
                this.unconfigScanned = true;
            }
        },

        openRegister(o) {
            this.registerData = { olt_id: o.olt_id, olt_name: o.olt_name, port: o.port, id: '', sn: o.sn, type: 'ALL', name: '', gemport: 1, tcont: 1, service_port: 1, vport: 1, service: 1, vlan: '', user_vlan: '', profile: 'PANDAWA', use_pppoe: false, pppoe_username: '', pppoe_password: '', link: '' };
            this.registerResult = '';
            this.registerSuccess = false;
            this.freeIds = [];
            // Reset combobox tautan pelanggan (opsional); default sumber = tiket bila ada.
            this.linkLabel = ''; this.linkQuery = ''; this.linkOpen = false; this.linkActive = -1; this.linkAutoName = '';
            this.linkSource = this.linkProspects.length ? 'prospect' : 'customer';
            this.registerModal = true;
            this.detectFreeId(o.olt_id, o.port);
        },

        // Deteksi ONU-ID kosong di port → auto-isi yang terkecil.
        async detectFreeId(oltId, port) {
            this.freeIdLoading = true;
            try {
                const r = await fetch('{{ route('onu.free-id') }}?olt_id=' + oltId + '&port=' + encodeURIComponent(port), { headers: { 'Accept': 'application/json' } });
                const d = await r.json();
                if (d.success) {
                    this.freeIds = d.free || [];
                    if (d.suggested && !this.registerData.id) this.registerData.id = String(d.suggested);
                }
            } catch (e) { /* abaikan — user bisa isi manual */ }
            finally { this.freeIdLoading = false; }
        },

        async submitRegister() {
            if (this.registering) return;
            const d = this.registerData;
            d.name = this.noSpace(d.name.trim());
            if (!String(d.id).trim() || !d.type.trim() || !d.name.trim() || !d.profile.trim() || d.vlan === '' || d.user_vlan === '') {
                this.registerResult = 'Lengkapi field wajib (ONU ID, Type, Nama, Profile, VLAN).'; this.registerSuccess = false; return;
            }
            this.registering = true; this.registerResult = '';
            const payload = { ...d };
            if (!payload.use_pppoe) { payload.pppoe_username = ''; payload.pppoe_password = ''; }
            try {
                const res = await fetch(this.withCompanyFlag(this.registerBase + '/' + d.olt_id + '/register-ont'), {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json' },
                    body: JSON.stringify(payload),
                });
                const data = await res.json();
                this.registerSuccess = !!data.success;
                this.registerResult  = (data.message || (data.success ? 'ONU berhasil didaftarkan.' : 'Gagal mendaftarkan ONU.')).split('\n\n')[0];
                if (data.success) {
                    // Buang dari daftar unconfig & tutup form setelah jeda
                    this.unconfigList = this.unconfigList.filter(x => !(x.olt_id === d.olt_id && x.port === d.port && x.sn === d.sn));
                    setTimeout(() => { this.registerModal = false; }, 1500);
                }
            } catch (e) {
                this.registerSuccess = false; this.registerResult = 'Gagal menghubungi server.';
            } finally {
                this.registering = false;
            }
        },
    };
}
function closeOnuDetail() { document.getElementById('onu-detail-modal').classList.add('hidden'); }
document.addEventListener('keydown', e => { if (e.key === 'Escape') closeOnuDetail(); });

let _odBaseUrl = '';
async function onuDetail(url, olt, port, onuId) {
    _odBaseUrl = url; // simpan untuk loadSignal()
    document.getElementById('od-title').textContent = `(${olt} · ${port}:${onuId})`;
    document.getElementById('od-loading').classList.remove('hidden');
    document.getElementById('od-body').classList.add('hidden');
    document.getElementById('od-error').classList.add('hidden');
    // Reset bagian sinyal (on-demand) tiap buka ONU baru.
    document.getElementById('od-signal-btn').classList.remove('hidden');
    document.getElementById('od-signal-loading').classList.add('hidden');
    document.getElementById('od-signal-body').classList.add('hidden');
    // Reset bagian konfigurasi (on-demand) tiap buka ONU baru.
    document.getElementById('od-config-btn').classList.remove('hidden');
    document.getElementById('od-config-loading').classList.add('hidden');
    document.getElementById('od-config-body').classList.add('hidden');
    document.getElementById('onu-detail-modal').classList.remove('hidden');

    try {
        // Hanya info dasar (1 perintah telnet) → cepat.
        const r = await fetch(url + '?parts=info', { headers: { 'Accept': 'application/json' } });
        const d = await r.json();
        document.getElementById('od-loading').classList.add('hidden');

        const txt = v => (v === null || v === undefined || v === '') ? '—' : v;
        document.getElementById('od-sn').textContent     = txt(d.serial);
        document.getElementById('od-name').textContent   = txt(d.name);
        document.getElementById('od-desc').textContent   = txt(d.description);
        document.getElementById('od-dist').textContent   = (d.distance === null || d.distance === undefined) ? '—' : (Number(d.distance).toLocaleString('id-ID') + ' m');
        document.getElementById('od-online').textContent = txt(d.online_duration);
        document.getElementById('od-cust').textContent   = d.customer ? (d.customer.name + (d.customer.customer_id ? ' (' + d.customer.customer_id + ')' : '')) : 'Belum terdaftar';
        document.getElementById('od-body').classList.remove('hidden');

        if (!d.success && d.message) {
            const err = document.getElementById('od-error');
            err.textContent = d.message; err.classList.remove('hidden');
        }
    } catch (e) {
        document.getElementById('od-loading').classList.add('hidden');
        const err = document.getElementById('od-error');
        err.textContent = 'Gagal menghubungi server.';
        err.classList.remove('hidden');
    }
}

// Muat sinyal (RX/TX/OLT-RX) + MAC on-demand (perintah telnet berat).
async function loadSignal() {
    const fmt = v => (v === null || v === undefined) ? '—' : Number(v).toFixed(2);
    document.getElementById('od-signal-btn').classList.add('hidden');
    document.getElementById('od-signal-loading').classList.remove('hidden');
    try {
        const r = await fetch(_odBaseUrl + '?parts=signal', { headers: { 'Accept': 'application/json' } });
        const d = await r.json();
        document.getElementById('od-signal-loading').classList.add('hidden');
        document.getElementById('od-rx').textContent    = fmt(d.onu_rx);
        document.getElementById('od-tx').textContent    = fmt(d.onu_tx);
        document.getElementById('od-oltrx').textContent = fmt(d.olt_rx);
        // Distance & Online bersifat live → diisi setelah sinyal dimuat.
        if (d.distance !== null && d.distance !== undefined) {
            document.getElementById('od-dist').textContent = Number(d.distance).toLocaleString('id-ID') + ' m';
        }
        if (d.online_duration) document.getElementById('od-online').textContent = d.online_duration;
        renderMacs(d.macs || []);
        document.getElementById('od-signal-body').classList.remove('hidden');
        if (!d.success && d.message) {
            const err = document.getElementById('od-error');
            err.textContent = d.message; err.classList.remove('hidden');
        }
    } catch (e) {
        document.getElementById('od-signal-loading').classList.add('hidden');
        document.getElementById('od-signal-btn').classList.remove('hidden');
        const err = document.getElementById('od-error');
        err.textContent = 'Gagal memuat sinyal & MAC.'; err.classList.remove('hidden');
    }
}

// Muat konfigurasi ONU on-demand (show this + show onu running config).
async function loadOnuConfig() {
    const cfgUrl = _odBaseUrl.replace('/optical', '/show-config');
    document.getElementById('od-config-btn').classList.add('hidden');
    document.getElementById('od-config-loading').classList.remove('hidden');
    try {
        const r = await fetch(cfgUrl, { headers: { 'Accept': 'application/json' } });
        const d = await r.json();
        document.getElementById('od-config-loading').classList.add('hidden');
        if (!d.success) {
            document.getElementById('od-config-btn').classList.remove('hidden');
            const err = document.getElementById('od-error');
            err.textContent = d.message || 'Gagal mengambil konfigurasi.'; err.classList.remove('hidden');
            return;
        }
        document.getElementById('od-config-iface').value   = (d.interface_config || '').trim();
        document.getElementById('od-config-running').value = (d.running_config || '').trim();
        document.getElementById('od-config-result').classList.add('hidden');
        document.getElementById('od-config-body').classList.remove('hidden');
    } catch (e) {
        document.getElementById('od-config-loading').classList.add('hidden');
        document.getElementById('od-config-btn').classList.remove('hidden');
        const err = document.getElementById('od-error');
        err.textContent = 'Gagal memuat konfigurasi.'; err.classList.remove('hidden');
    }
}

// Simpan konfigurasi yang diedit → kirim ke OLT.
async function saveOnuConfig() {
    const iface = document.getElementById('od-config-iface').value;
    const omci  = document.getElementById('od-config-running').value;
    if (!confirm('Kirim konfigurasi ini ke OLT? Perubahan langsung diterapkan & disimpan (wr).')) return;

    const saveUrl = _odBaseUrl.replace('/optical', '/save-config');
    const btn = document.getElementById('od-config-save');
    const res = document.getElementById('od-config-result');
    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin text-xs"></i> Mengirim ke OLT…';
    res.classList.add('hidden');
    // Batas 4 menit: jangan spin selamanya kalau OLT/telnet menggantung.
    const ctrl = new AbortController();
    const to = setTimeout(() => ctrl.abort(), 240000);
    try {
        const r = await fetch(saveUrl, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': ONU_CSRF },
            body: JSON.stringify({ iface_config: iface, omci_config: omci }),
            signal: ctrl.signal,
        });
        const text = await r.text();
        let d;
        try { d = JSON.parse(text); }
        catch { d = { success: false, message: 'Respons server tidak valid (HTTP ' + r.status + ').', output: text.slice(0, 500) }; }
        res.textContent = (d.message || '') + (d.output ? '\n\n' + d.output : '');
        res.className = 'text-[11px] font-mono rounded-lg px-3 py-2 whitespace-pre-wrap max-h-40 overflow-y-auto '
                      + (d.success ? 'bg-green-50 text-green-800 border border-green-200' : 'bg-red-50 text-red-700 border border-red-200');
        res.classList.remove('hidden');
    } catch (e) {
        res.textContent = e.name === 'AbortError'
            ? 'Timeout menunggu OLT (lebih dari 4 menit). Konfigurasi mungkin sebagian terkirim — cek langsung di OLT.'
            : 'Gagal menghubungi server.';
        res.className = 'text-[11px] font-mono rounded-lg px-3 py-2 whitespace-pre-wrap bg-red-50 text-red-700 border border-red-200';
        res.classList.remove('hidden');
    } finally {
        clearTimeout(to);
        btn.disabled = false;
        btn.innerHTML = '<i class="fas fa-paper-plane text-xs"></i> Simpan & Kirim ke OLT';
    }
}

function renderMacs(macs) {
    const wrap = document.getElementById('od-macs');
    if (!Array.isArray(macs) || macs.length === 0) {
        wrap.innerHTML = '<p class="text-xs text-gray-400 italic">Tidak ada MAC terdeteksi.</p>';
        return;
    }
    wrap.innerHTML = macs.map(m => `
        <div class="flex items-center justify-between bg-gray-50 rounded-lg px-3 py-1.5">
            <span class="font-mono text-sm text-gray-700">${m.mac}</span>
            <span class="text-[10px] text-gray-400">${m.vlan ? 'VLAN ' + m.vlan : ''} ${m.type || ''}</span>
        </div>`).join('');
}

// ── Unregister ONU ──────────────────────────────────────────────────────────
const ONU_CSRF = '{{ csrf_token() }}';
let _urUrl = '';
function onuUnregister(url, label) {
    _urUrl = url;
    document.getElementById('ur-label').textContent = label;
    const res = document.getElementById('ur-result'); res.classList.add('hidden');
    const btn = document.getElementById('ur-confirm'); btn.disabled = false;
    btn.innerHTML = '<i class="fas fa-trash"></i> Ya, Hapus';
    document.getElementById('onu-unreg-modal').classList.remove('hidden');
}
function closeUnreg() { document.getElementById('onu-unreg-modal').classList.add('hidden'); }
async function confirmUnreg() {
    const btn = document.getElementById('ur-confirm');
    const res = document.getElementById('ur-result');
    btn.disabled = true; btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Menghapus…';
    try {
        const r = await fetch(_urUrl, { method: 'POST', headers: { 'X-CSRF-TOKEN': ONU_CSRF, 'Accept': 'application/json' } });
        const d = await r.json();
        res.textContent = d.message || (d.success ? 'ONU berhasil di-unregister.' : 'Gagal unregister ONU.');
        res.className = 'mt-3 text-sm rounded-lg px-3 py-2 ' + (d.success ? 'bg-green-50 text-green-700 border border-green-200' : 'bg-red-50 text-red-700 border border-red-200');
        res.classList.remove('hidden');
        if (d.success) setTimeout(() => window.location.reload(), 1200);
        else { btn.disabled = false; btn.innerHTML = '<i class="fas fa-trash"></i> Ya, Hapus'; }
    } catch (e) {
        res.textContent = 'Gagal menghubungi server.';
        res.className = 'mt-3 text-sm rounded-lg px-3 py-2 bg-red-50 text-red-700 border border-red-200';
        res.classList.remove('hidden');
        btn.disabled = false; btn.innerHTML = '<i class="fas fa-trash"></i> Ya, Hapus';
    }
}
document.addEventListener('keydown', e => { if (e.key === 'Escape') closeUnreg(); });

// ── Replace SN ──────────────────────────────────────────────────────────────
let _rsnUrl = '';
function onuReplaceSn(url, label, oldSn) {
    _rsnUrl = url;
    document.getElementById('rsn-target').textContent = label;
    document.getElementById('rsn-old').value = oldSn || '—';
    document.getElementById('rsn-new').value = '';
    const res = document.getElementById('rsn-result'); res.classList.add('hidden'); res.textContent = '';
    document.getElementById('onu-replacesn-modal').classList.remove('hidden');
    setTimeout(() => document.getElementById('rsn-new').focus(), 50);
}
function closeReplaceSn() { document.getElementById('onu-replacesn-modal').classList.add('hidden'); }
async function submitReplaceSn(e) {
    e.preventDefault();
    const newSn = document.getElementById('rsn-new').value.trim();
    const btn = document.getElementById('rsn-submit');
    const res = document.getElementById('rsn-result');
    btn.disabled = true;
    res.classList.add('hidden');
    try {
        const r = await fetch(_rsnUrl, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': ONU_CSRF, 'Accept': 'application/json' },
            body: JSON.stringify({ new_sn: newSn }),
        });
        const d = await r.json();
        res.textContent = d.message || (d.success ? 'SN berhasil diganti.' : 'Gagal mengganti SN.');
        res.className = 'text-sm rounded-lg px-3 py-2 ' + (d.success ? 'bg-green-50 text-green-700 border border-green-200' : 'bg-red-50 text-red-700 border border-red-200');
        res.classList.remove('hidden');
        if (d.success) setTimeout(() => window.location.reload(), 1500);
    } catch (err) {
        res.textContent = 'Gagal menghubungi server.';
        res.className = 'text-sm rounded-lg px-3 py-2 bg-red-50 text-red-700 border border-red-200';
        res.classList.remove('hidden');
    } finally {
        btn.disabled = false;
    }
    return false;
}
document.addEventListener('keydown', e => { if (e.key === 'Escape') closeReplaceSn(); });

// ── Konfig ONU (OMCI) ───────────────────────────────────────────────────────
let _kfId = null;
function onuKonfig(onuId, label) {
    _kfId = onuId;
    document.getElementById('kf-target').textContent = label;
    ['kf-pppoe-on','kf-wan-on','kf-wlan-on','kf-tr069-on','kf-remote-on'].forEach(id => document.getElementById(id).checked = false);
    ['kf-pppoe-user','kf-pppoe-pass','kf-pppoe-vlan','kf-wan-vlan','kf-wan-ip','kf-wan-mask','kf-wan-gw','kf-wlan-ssid','kf-wlan-pass'].forEach(id => document.getElementById(id).value = '');
    // Auto-fill default TR-069 (GenieACS Pandawa) — admin bisa ubah/uncheck.
    document.getElementById('kf-tr069-url').value    = 'http://geniacs.pgt.net.id:7547';
    document.getElementById('kf-tr069-user').value   = 'acs';
    document.getElementById('kf-tr069-pass').value   = 'acs';
    document.getElementById('kf-tr069-inform').value = '60';
    const res = document.getElementById('kf-result'); res.classList.add('hidden');
    const out = document.getElementById('kf-output'); out.classList.add('hidden'); out.textContent = '';
    document.getElementById('onu-konfig-modal').classList.remove('hidden');
}
function closeKonfig() { document.getElementById('onu-konfig-modal').classList.add('hidden'); }

async function submitKonfig() {
    const v = id => document.getElementById(id).value.trim();
    const on = id => document.getElementById(id).checked;
    const payload = {};
    if (on('kf-pppoe-on'))  payload.pppoe  = { username: v('kf-pppoe-user'), password: v('kf-pppoe-pass'), vlan: v('kf-pppoe-vlan') || null };
    if (on('kf-wan-on'))    payload.wan    = { mode: v('kf-wan-mode') || document.getElementById('kf-wan-mode').value, vlan: v('kf-wan-vlan') || null, ip: v('kf-wan-ip'), mask: v('kf-wan-mask'), gateway: v('kf-wan-gw') };
    if (on('kf-wlan-on'))   payload.wlan   = { ssid: v('kf-wlan-ssid'), password: v('kf-wlan-pass') };
    if (on('kf-tr069-on'))  payload.tr069  = { url: v('kf-tr069-url'), username: v('kf-tr069-user'), password: v('kf-tr069-pass'), periodic_inform: v('kf-tr069-inform') || null };
    if (on('kf-remote-on')) payload.remote = true;

    const res = document.getElementById('kf-result');
    const out = document.getElementById('kf-output');
    if (Object.keys(payload).length === 0) {
        res.textContent = 'Centang minimal satu bagian untuk dikonfigurasi.';
        res.className = 'text-sm rounded-lg px-3 py-2 bg-amber-50 text-amber-700 border border-amber-200';
        res.classList.remove('hidden'); return;
    }
    const btn = document.getElementById('kf-submit'); btn.disabled = true;
    res.classList.add('hidden'); out.classList.add('hidden');
    try {
        const r = await fetch('{{ url('onu') }}/' + _kfId + '/konfig', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': ONU_CSRF, 'Accept': 'application/json' },
            body: JSON.stringify(payload),
        });
        const d = await r.json();
        res.textContent = d.message || (d.success ? 'Konfigurasi terkirim.' : 'Gagal.');
        res.className = 'text-sm rounded-lg px-3 py-2 ' + (d.success ? 'bg-green-50 text-green-700 border border-green-200' : 'bg-red-50 text-red-700 border border-red-200');
        res.classList.remove('hidden');
        if (d.output) { out.textContent = d.output; out.classList.remove('hidden'); }
    } catch (e) {
        res.textContent = 'Gagal menghubungi server.';
        res.className = 'text-sm rounded-lg px-3 py-2 bg-red-50 text-red-700 border border-red-200';
        res.classList.remove('hidden');
    } finally {
        btn.disabled = false;
    }
}
document.addEventListener('keydown', e => { if (e.key === 'Escape') closeKonfig(); });

// ── Detail Konfigurasi ONU (edit in-place / pindah PON) ───────────────────────
let _mpInfoUrl = '', _mpMoveUrl = '', _mpOltId = '', _mpOldPort = '', _mpOldId = '', _mpPorts = [], _mpCustomer = {};
async function onuMovePon(infoUrl, moveUrl, oltId, label) {
    _mpInfoUrl = infoUrl; _mpMoveUrl = moveUrl; _mpOltId = oltId;
    document.getElementById('mp-target').textContent = label;
    document.getElementById('mp-loading').classList.remove('hidden');
    document.getElementById('mp-form').classList.add('hidden');
    document.getElementById('mp-result').classList.add('hidden');
    document.getElementById('mp-output').classList.add('hidden');
    document.getElementById('mp-free-hint').classList.add('hidden');
    // Reset mode ke "tetap di PON ini" tiap buka.
    document.getElementById('mp-mode-keep').checked = true;
    // Reset OMCI (disable + kosongkan) tiap buka.
    document.getElementById('mp-omci-on').checked = false;
    ['mp-omci-pppoe-on','mp-omci-wan-on','mp-omci-wlan-on','mp-omci-tr069-on','mp-omci-remote-on'].forEach(id => document.getElementById(id).checked = false);
    ['mp-omci-pppoe-user','mp-omci-pppoe-pass','mp-omci-pppoe-vlan','mp-omci-wan-vlan','mp-omci-wan-ip','mp-omci-wan-mask','mp-omci-wan-gw','mp-omci-wlan-ssid','mp-omci-wlan-pass','mp-omci-tr069-url','mp-omci-tr069-user','mp-omci-tr069-pass','mp-omci-tr069-inform'].forEach(id => document.getElementById(id).value = '');
    movePonToggleOmci();
    document.getElementById('onu-movepon-modal').classList.remove('hidden');

    try {
        const r = await fetch(infoUrl, { headers: { 'Accept': 'application/json' } });
        const d = await r.json();
        document.getElementById('mp-loading').classList.add('hidden');
        if (!d.success) {
            const res = document.getElementById('mp-result');
            res.textContent = d.message || 'Gagal membaca konfigurasi ONU.';
            res.className = 'text-sm rounded-lg px-3 py-2 bg-red-50 text-red-700 border border-red-200';
            res.classList.remove('hidden');
            return;
        }
        const val = (id, v) => { document.getElementById(id).value = (v === null || v === undefined) ? '' : v; };
        // Default seperti form Register awal bila data PON lama tak terbaca (null).
        const num = (v, fb) => (v === null || v === undefined || v === '') ? fb : v;
        const def = d.defaults || {};
        _mpOldPort = String(d.old_port || '');
        _mpOldId   = String(d.old_id || '');
        _mpPorts   = Array.isArray(d.ports) ? d.ports : [];
        _mpCustomer = d.customer || {};

        val('mp-sn', d.sn); val('mp-type', d.type || 'ALL');
        val('mp-profile', def.profile || 'PANDAWA');
        val('mp-vlan', def.vlan);
        val('mp-tcont', num(def.tcont, 1));
        val('mp-gemport', num(def.gemport, 1));
        val('mp-sp', num(def.service_port, 1));
        val('mp-vport', num(def.vport, 1));
        val('mp-uvlan', def.user_vlan);
        val('mp-service', num(def.service, 1));
        val('mp-name', d.name);

        // Isi kolom PON lama (readonly) & dropdown PON baru (untuk mode pindah).
        val('mp-old-port', _mpOldPort);
        val('mp-new-id', _mpOldId);
        const sel = document.getElementById('mp-new-port');
        const esc2 = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
        sel.innerHTML = '<option value="">— Pilih PON —</option>' +
            _mpPorts.map(p => `<option value="${esc2(p)}">${esc2(p)}${String(p) === _mpOldPort ? ' (PON lama)' : ''}</option>`).join('');
        if (window.enhanceSelects) window.enhanceSelects(sel);
        sel.onchange = () => { document.getElementById('mp-new-id').value = ''; movePonLoadFree(); };

        document.getElementById('mp-form').classList.remove('hidden');
        movePonMode(); // set tampilan sesuai mode awal (keep)
    } catch (e) {
        document.getElementById('mp-loading').classList.add('hidden');
        const res = document.getElementById('mp-result');
        res.textContent = 'Gagal menghubungi server.';
        res.className = 'text-sm rounded-lg px-3 py-2 bg-red-50 text-red-700 border border-red-200';
        res.classList.remove('hidden');
    }
}
function closeMovePon() { document.getElementById('onu-movepon-modal').classList.add('hidden'); }

// Toggle tampil kolom OMCI (enable/disable). Saat ENABLE → auto-isi WAN PPPoE
// (user/pass/vlan dari data pelanggan) & TR-069 (default ACS Pandawa) + centang.
function movePonToggleOmci() {
    const on = document.getElementById('mp-omci-on').checked;
    document.getElementById('mp-omci-fields').classList.toggle('hidden', !on);
    const st = document.getElementById('mp-omci-state');
    st.textContent = on ? 'Enable' : 'Disable';
    st.className = 'text-[11px] font-medium ' + (on ? 'text-emerald-600' : 'text-gray-400');
    if (!on) return;

    const setIf = (id, v) => { const el = document.getElementById(id); if (!el.value && v) el.value = v; };
    const c = _mpCustomer || {};
    // WAN PPPoE auto dari pelanggan — aktifkan bila username ada.
    if (c.pppoe_username) {
        setIf('mp-omci-pppoe-user', c.pppoe_username);
        setIf('mp-omci-pppoe-pass', c.pppoe_password);
        setIf('mp-omci-pppoe-vlan', c.vlan || document.getElementById('mp-vlan').value);
        document.getElementById('mp-omci-pppoe-on').checked = true;
    } else {
        // Tak ada pelanggan tertaut → minimal isi VLAN dari config PON.
        setIf('mp-omci-pppoe-vlan', c.vlan || document.getElementById('mp-vlan').value);
    }
    // TR-069 default ACS Pandawa (sama seperti modal Konfig ONU) + aktifkan.
    setIf('mp-omci-tr069-url', 'http://geniacs.pgt.net.id:7547');
    setIf('mp-omci-tr069-user', 'acs');
    setIf('mp-omci-tr069-pass', 'acs');
    setIf('mp-omci-tr069-inform', '60');
    document.getElementById('mp-omci-tr069-on').checked = true;
}

// Bangun objek OMCI dari form (hanya bagian yang dicentang). null bila OMCI off/kosong.
function movePonBuildOmci() {
    if (!document.getElementById('mp-omci-on').checked) return null;
    const v = id => document.getElementById(id).value.trim();
    const on = id => document.getElementById(id).checked;
    const omci = {};
    if (on('mp-omci-pppoe-on'))  omci.pppoe  = { username: v('mp-omci-pppoe-user'), password: v('mp-omci-pppoe-pass'), vlan: v('mp-omci-pppoe-vlan') || null };
    if (on('mp-omci-wan-on'))    omci.wan    = { mode: v('mp-omci-wan-mode') || 'dhcp', vlan: v('mp-omci-wan-vlan') || null, ip: v('mp-omci-wan-ip'), mask: v('mp-omci-wan-mask'), gateway: v('mp-omci-wan-gw') };
    if (on('mp-omci-wlan-on'))   omci.wlan   = { ssid: v('mp-omci-wlan-ssid'), password: v('mp-omci-wlan-pass') };
    if (on('mp-omci-tr069-on'))  omci.tr069  = { url: v('mp-omci-tr069-url'), username: v('mp-omci-tr069-user'), password: v('mp-omci-tr069-pass'), periodic_inform: v('mp-omci-tr069-inform') || null };
    if (on('mp-omci-remote-on')) omci.remote = true;
    return Object.keys(omci).length ? omci : null;
}

// Ganti tampilan sesuai mode terpilih (keep = edit in-place; move = pindah PON).
function movePonMode() {
    const isMove = document.getElementById('mp-mode-move').checked;
    const oldPortEl = document.getElementById('mp-old-port');
    const selWrap   = document.getElementById('mp-new-port');       // native (disembunyikan enhancer)
    const idEl      = document.getElementById('mp-new-id');
    const hint      = document.getElementById('mp-free-hint');
    // Highlight kartu mode.
    document.getElementById('mp-mode-keep-lbl').className = 'flex items-start gap-2 border rounded-xl p-3 cursor-pointer transition-colors ' + (!isMove ? 'border-indigo-400 bg-indigo-50/40' : 'border-gray-200');
    document.getElementById('mp-mode-move-lbl').className = 'flex items-start gap-2 border rounded-xl p-3 cursor-pointer transition-colors ' + (isMove ? 'border-indigo-400 bg-indigo-50/40' : 'border-gray-200');
    document.getElementById('mp-warn-move').classList.toggle('hidden', !isMove);
    document.getElementById('mp-warn-keep').classList.toggle('hidden', isMove);
    document.getElementById('mp-submit-label').textContent = isMove ? 'Pindahkan & Terapkan' : 'Terapkan Konfigurasi';

    // Toggle input Port: mode keep → tampilkan readonly PON lama & sembunyikan dropdown;
    // mode move → tampilkan dropdown (enhancer membungkusnya dalam .sse) & sembunyikan readonly.
    const sseWrap = selWrap.closest('.sse') || selWrap;
    if (isMove) {
        oldPortEl.classList.add('hidden');
        sseWrap.classList.remove('hidden');
        idEl.readOnly = false;
        idEl.classList.remove('bg-gray-50', 'text-gray-600');
        // Kalau sudah pilih PON, muat free-id; kalau belum, minta pilih.
        if (selWrap.value) movePonLoadFree(); else { hint.classList.add('hidden'); idEl.value = ''; }
    } else {
        sseWrap.classList.add('hidden');
        oldPortEl.classList.remove('hidden');
        hint.classList.add('hidden');
        // Mode edit: ONU-ID tetap = ONU-ID lama, tak bisa diubah.
        idEl.value = _mpOldId;
        idEl.readOnly = true;
        idEl.classList.add('bg-gray-50', 'text-gray-600');
    }
}

// Muat ONU-ID kosong pada port PON tujuan (mode pindah) → sarankan ID.
async function movePonLoadFree() {
    const port = document.getElementById('mp-new-port').value.trim();
    const hint = document.getElementById('mp-free-hint');
    const idEl = document.getElementById('mp-new-id');
    if (!port) {
        hint.textContent = 'Pilih Port PON tujuan dulu untuk melihat ONU-ID kosong.';
        hint.className = 'text-[11px] mt-1 px-2 py-1.5 rounded-lg bg-amber-50 text-amber-700 border border-amber-200';
        hint.classList.remove('hidden'); return;
    }
    // Bila PON yang dipilih SAMA dengan PON lama → tak perlu deteksi ONU-ID kosong;
    // pertahankan ONU-ID lama (biar tak ganti slot sendiri).
    if (port === _mpOldPort) {
        idEl.value = _mpOldId;
        hint.innerHTML = '<i class="fas fa-circle-info mr-0.5"></i>PON sama dengan PON lama — ONU-ID tetap <strong>' + _mpOldId + '</strong>.';
        hint.className = 'text-[11px] mt-1 px-2 py-1.5 rounded-lg bg-blue-50 text-blue-700 border border-blue-200';
        hint.classList.remove('hidden');
        return;
    }
    hint.innerHTML = '<i class="fas fa-spinner fa-spin mr-0.5"></i> Mencari ONU-ID kosong…';
    hint.className = 'text-[11px] mt-1 px-2 py-1.5 rounded-lg bg-gray-50 text-gray-500 border border-gray-200';
    hint.classList.remove('hidden');
    try {
        const url = '{{ route('onu.free-id') }}?olt_id=' + encodeURIComponent(_mpOltId) + '&port=' + encodeURIComponent(port);
        const r = await fetch(url, { headers: { 'Accept': 'application/json' } });
        const d = await r.json();
        if (!d.success) {
            hint.textContent = d.message || 'Gagal memuat ONU-ID kosong.';
            hint.className = 'text-[11px] mt-1 px-2 py-1.5 rounded-lg bg-red-50 text-red-700 border border-red-200';
        } else {
            if (d.suggested) document.getElementById('mp-new-id').value = d.suggested;
            const free = (d.free || []).slice(0, 8).join(', ');
            hint.innerHTML = '<i class="fas fa-circle-check mr-0.5"></i>ONU-ID kosong: <strong>' + (free || '—') + '</strong>'
                           + (d.suggested ? ' · dipakai <strong>' + d.suggested + '</strong>' : '')
                           + (d.used && d.used.length ? ' <span class="text-gray-400">(terpakai: ' + d.used.join(', ') + ')</span>' : '');
            hint.className = 'text-[11px] mt-1 px-2 py-1.5 rounded-lg bg-emerald-50 text-emerald-700 border border-emerald-200';
        }
    } catch (e) {
        hint.textContent = 'Gagal menghubungi server.';
        hint.className = 'text-[11px] mt-1 px-2 py-1.5 rounded-lg bg-red-50 text-red-700 border border-red-200';
    }
}

function submitMovePon() {
    const v = id => document.getElementById(id).value.trim();
    const isMove = document.getElementById('mp-mode-move').checked;
    // Port & ONU-ID sesuai mode.
    const newPort = isMove ? v('mp-new-port') : _mpOldPort;
    const newId   = isMove ? v('mp-new-id')   : _mpOldId;

    const payload = {
        mode: isMove ? 'move' : 'keep',
        new_port: newPort, new_id: newId,
        sn: v('mp-sn'), type: v('mp-type'), name: v('mp-name'),
        profile: v('mp-profile'), vlan: v('mp-vlan'), user_vlan: v('mp-uvlan'),
        tcont: v('mp-tcont'), gemport: v('mp-gemport'), service_port: v('mp-sp'),
        vport: v('mp-vport'), service: v('mp-service'),
        omci: movePonBuildOmci(),
    };

    const res = document.getElementById('mp-result');
    const showWarn = (msg) => {
        res.textContent = msg;
        res.className = 'text-sm rounded-lg px-3 py-2 bg-amber-50 text-amber-700 border border-amber-200';
        res.classList.remove('hidden');
    };
    // Semua kolom WAJIB diisi.
    const required = {
        'Port PON': newPort, 'ONU ID': newId, 'Serial Number': payload.sn, 'Type ONU': payload.type,
        'Nama/Deskripsi': payload.name, 'Profile': payload.profile, 'VLAN': payload.vlan,
        'User VLAN': payload.user_vlan, 'T-Cont': payload.tcont, 'GemPort': payload.gemport,
        'Service Port': payload.service_port, 'VPort': payload.vport, 'Service': payload.service,
    };
    const kosong = Object.entries(required).filter(([k, val]) => val === '' || val === null || val === undefined).map(([k]) => k);
    if (kosong.length) { showWarn('Semua kolom wajib diisi. Lengkapi: ' + kosong.join(', ') + '.'); return; }

    if (isMove && newPort === _mpOldPort && newId === _mpOldId) {
        showWarn('PON & ONU-ID tujuan sama dengan yang lama. Pilih PON/ONU-ID berbeda, atau gunakan mode "Tetap di PON ini".');
        return;
    }

    const msg = isMove
        ? 'Pindahkan ONU ke ' + newPort + ':' + newId + '? Konfigurasi PON lama (' + _mpOldPort + ':' + _mpOldId + ') dihapus, lalu didaftar ulang di PON baru.'
        : 'Terapkan konfigurasi ke ONU ' + newPort + ':' + newId + '?' + (payload.sn ? ' (SN: ' + payload.sn + ')' : '');
    confirmDialog(msg, () => doMovePon(payload), isMove ? 'Ya, Pindah' : 'Ya, Terapkan');
}

async function doMovePon(payload) {
    const res = document.getElementById('mp-result');
    const out = document.getElementById('mp-output');
    const btn = document.getElementById('mp-submit'); btn.disabled = true;
    const oldBtn = btn.innerHTML; btn.innerHTML = '<i class="fas fa-spinner fa-spin text-xs"></i> Memproses…';
    res.classList.add('hidden'); out.classList.add('hidden');
    const ctrl = new AbortController();
    const to = setTimeout(() => ctrl.abort(), 240000);
    try {
        const r = await fetch(_mpMoveUrl, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': ONU_CSRF, 'Accept': 'application/json' },
            body: JSON.stringify(payload),
            signal: ctrl.signal,
        });
        const text = await r.text();
        let d; try { d = JSON.parse(text); } catch { d = { success: false, message: 'Respons server tidak valid (HTTP ' + r.status + ').', output: text.slice(0, 500) }; }
        res.textContent = d.message || (d.success ? 'Konfigurasi diterapkan.' : 'Gagal menerapkan konfigurasi.');
        res.className = 'text-sm rounded-lg px-3 py-2 ' + (d.success ? 'bg-green-50 text-green-700 border border-green-200' : 'bg-red-50 text-red-700 border border-red-200');
        res.classList.remove('hidden');
        if (d.output) { out.textContent = d.output; out.classList.remove('hidden'); }
        if (d.success) setTimeout(() => window.location.reload(), 1800);
        else { btn.disabled = false; btn.innerHTML = oldBtn; }
    } catch (e) {
        res.textContent = e.name === 'AbortError' ? 'Timeout menunggu OLT (>4 menit). Cek status ONU langsung di OLT.' : 'Gagal menghubungi server.';
        res.className = 'text-sm rounded-lg px-3 py-2 bg-red-50 text-red-700 border border-red-200';
        res.classList.remove('hidden');
        btn.disabled = false; btn.innerHTML = oldBtn;
    } finally {
        clearTimeout(to);
    }
}
document.addEventListener('keydown', e => { if (e.key === 'Escape') closeMovePon(); });

// ── Seleksi baris + Pindah PON Massal ─────────────────────────────────────────
(function () {
    const all = document.getElementById('onu-check-all');
    function boxes() { return Array.from(document.querySelectorAll('.onu-check')); }
    function checked() { return boxes().filter(b => b.checked); }
    function updateBar() {
        const n = checked().length;
        const bar = document.getElementById('onu-bulk-bar');
        document.getElementById('onu-bulk-count').textContent = n;
        bar.classList.toggle('hidden', n === 0);
        if (all) {
            const bs = boxes();
            all.checked = bs.length > 0 && n === bs.length;
            all.indeterminate = n > 0 && n < bs.length;
        }
    }
    if (all) all.addEventListener('change', () => { boxes().forEach(b => b.checked = all.checked); updateBar(); });
    document.addEventListener('change', e => { if (e.target.classList && e.target.classList.contains('onu-check')) updateBar(); });
    window.onuClearSelection = function () { boxes().forEach(b => b.checked = false); if (all) { all.checked = false; all.indeterminate = false; } updateBar(); };
    window._onuCheckedData = () => checked().map(b => ({ ...b.dataset }));
})();

let _bmOltId = '';
function openBulkMove() {
    const rows = window._onuCheckedData();
    if (!rows.length) return;
    // Semua ONU harus di OLT yang sama (target port milik satu OLT).
    const oltIds = [...new Set(rows.map(r => r.oltid))];
    const res = document.getElementById('bm-result');
    res.classList.add('hidden');
    document.getElementById('bm-progress').classList.add('hidden');
    if (oltIds.length > 1) {
        alertDialog('ONU yang dipilih berada di OLT berbeda. Pindah PON massal hanya untuk ONU dalam OLT yang sama.');
        return;
    }
    _bmOltId = oltIds[0];
    document.getElementById('bm-target').textContent = (rows[0].oltname || 'OLT') + ' · ' + rows.length + ' ONU';
    // Daftar ONU terpilih.
    const esc3 = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    document.getElementById('bm-list').innerHTML = rows.map(r =>
        `<div class="px-3 py-1.5 flex items-center justify-between gap-2">
            <span class="font-mono text-blue-700">${esc3(r.port)}:${esc3(r.onuid)}</span>
            <span class="font-mono text-gray-500 truncate">${esc3(r.sn || '—')}</span>
        </div>`).join('');
    // Muat port OLT ke dropdown tujuan.
    const sel = document.getElementById('bm-new-port');
    sel.innerHTML = '<option value="">— memuat port… —</option>';
    document.getElementById('onu-bulkmove-modal').classList.remove('hidden');
    fetch('{{ route('onu.olt-ports') }}?olt_id=' + encodeURIComponent(_bmOltId), { headers: { 'Accept': 'application/json' } })
        .then(r => r.json())
        .then(ports => {
            const list = Array.isArray(ports) ? ports : [];
            sel.innerHTML = '<option value="">— Pilih PON —</option>' + list.map(p => `<option value="${esc3(p)}">${esc3(p)}</option>`).join('');
            if (window.enhanceSelects) window.enhanceSelects(sel);
        })
        .catch(() => { sel.innerHTML = '<option value="">— gagal memuat port —</option>'; });
}
function closeBulkMove() { document.getElementById('onu-bulkmove-modal').classList.add('hidden'); }

function submitBulkMove() {
    const newPort = document.getElementById('bm-new-port').value.trim();
    const rows = window._onuCheckedData();
    const res = document.getElementById('bm-result');
    if (!newPort) {
        res.textContent = 'Pilih Port PON tujuan dulu.';
        res.className = 'text-sm rounded-lg px-3 py-2 bg-amber-50 text-amber-700 border border-amber-200';
        res.classList.remove('hidden'); return;
    }
    if (!rows.length) return;
    confirmDialog(
        'Pindahkan ' + rows.length + ' ONU ke PON ' + newPort + '? Tiap ONU dihapus dari PON lama lalu didaftar ulang (ONU-ID kosong otomatis).',
        () => doBulkMove(rows.map(r => r.id), newPort),
        'Ya, Pindahkan'
    );
}

async function doBulkMove(ids, newPort) {
    const res = document.getElementById('bm-result');
    const prog = document.getElementById('bm-progress');
    const btn = document.getElementById('bm-submit'); btn.disabled = true;
    const oldBtn = btn.innerHTML; btn.innerHTML = '<i class="fas fa-spinner fa-spin text-xs"></i> Memindahkan…';
    res.classList.add('hidden'); prog.classList.add('hidden');
    const ctrl = new AbortController();
    const to = setTimeout(() => ctrl.abort(), 590000);
    try {
        const r = await fetch('{{ route('onu.move-pon-bulk') }}', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': ONU_CSRF, 'Accept': 'application/json' },
            body: JSON.stringify({ ids, new_port: newPort }),
            signal: ctrl.signal,
        });
        const text = await r.text();
        let d; try { d = JSON.parse(text); } catch { d = { success: false, message: 'Respons server tidak valid (HTTP ' + r.status + ').' }; }
        res.textContent = d.message || (d.success ? 'Selesai.' : 'Gagal.');
        res.className = 'text-sm rounded-lg px-3 py-2 ' + (d.success ? 'bg-green-50 text-green-700 border border-green-200' : 'bg-red-50 text-red-700 border border-red-200');
        res.classList.remove('hidden');
        if (Array.isArray(d.results)) {
            prog.textContent = d.results.map(x => (x.ok ? '✓ ' : '✗ ') + x.from + ' → ' + (x.to || '-') + '  ' + (x.message || '')).join('\n');
            prog.classList.remove('hidden');
        }
        if (d.success) setTimeout(() => window.location.reload(), 2200);
        else { btn.disabled = false; btn.innerHTML = oldBtn; }
    } catch (e) {
        res.textContent = e.name === 'AbortError' ? 'Timeout menunggu OLT. Sebagian mungkin sudah dipindah — cek tabel.' : 'Gagal menghubungi server.';
        res.className = 'text-sm rounded-lg px-3 py-2 bg-red-50 text-red-700 border border-red-200';
        res.classList.remove('hidden');
        btn.disabled = false; btn.innerHTML = oldBtn;
    } finally {
        clearTimeout(to);
    }
}
document.addEventListener('keydown', e => { if (e.key === 'Escape') closeBulkMove(); });

// ── Tautkan Pelanggan ke ONU ─────────────────────────────────────────────────
let _lkUrl = '', _lkTimer = null;
function onuLinkCustomer(url, label) {
    _lkUrl = url;
    document.getElementById('lk-target').textContent = label;
    document.getElementById('lk-search').value = '';
    document.getElementById('lk-result').classList.add('hidden');
    document.getElementById('onu-link-modal').classList.remove('hidden');
    lkLoad('');
    setTimeout(() => document.getElementById('lk-search').focus(), 50);
}
function closeLinkCustomer() { document.getElementById('onu-link-modal').classList.add('hidden'); }

async function lkLoad(q) {
    const list = document.getElementById('lk-list');
    list.innerHTML = '<p class="text-center text-gray-400 text-sm py-6"><i class="fas fa-spinner fa-spin mr-1"></i> Memuat…</p>';
    try {
        const r = await fetch('{{ route('onu.customer-search') }}?q=' + encodeURIComponent(q), { headers: { 'Accept': 'application/json' } });
        const rows = await r.json();
        if (!Array.isArray(rows) || rows.length === 0) {
            list.innerHTML = '<p class="text-center text-gray-400 text-sm py-6">Tidak ada pelanggan ditemukan.</p>';
            return;
        }
        const esc = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
        list.innerHTML = rows.map(c => `
            <button type="button" onclick="lkPick(${c.id}, '${esc(c.name).replace(/'/g, "\\'")}')"
                    class="w-full text-left px-3 py-2 rounded-lg hover:bg-teal-50 flex items-center justify-between gap-2">
                <span class="min-w-0">
                    <span class="block text-sm font-medium text-gray-800 truncate">${esc(c.name)}</span>
                    <span class="block text-[11px] text-gray-400 truncate">${esc(c.customer_id || '-')}${c.address ? ' · ' + esc(c.address) : ''}</span>
                </span>
                ${c.linked ? '<span class="text-[10px] text-amber-600 bg-amber-50 px-2 py-0.5 rounded-full shrink-0">tertaut ' + esc(c.linked) + '</span>' : ''}
            </button>`).join('');
    } catch (e) {
        list.innerHTML = '<p class="text-center text-red-500 text-sm py-6">Gagal memuat pelanggan.</p>';
    }
}

async function lkPick(customerId, name) {
    const res = document.getElementById('lk-result');
    res.className = 'px-6 py-3 text-sm border-t border-gray-100 text-gray-500';
    res.textContent = 'Menautkan ' + name + '…';
    res.classList.remove('hidden');
    try {
        const r = await fetch(_lkUrl, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': ONU_CSRF, 'Accept': 'application/json' },
            body: JSON.stringify({ customer_id: customerId }),
        });
        const d = await r.json();
        res.textContent = d.message || (d.success ? 'Tertaut.' : 'Gagal menautkan.');
        res.className = 'px-6 py-3 text-sm border-t ' + (d.success ? 'border-green-200 text-green-700 bg-green-50' : 'border-red-200 text-red-700 bg-red-50');
        if (d.success) setTimeout(() => window.location.reload(), 1200);
    } catch (e) {
        res.textContent = 'Gagal menghubungi server.';
        res.className = 'px-6 py-3 text-sm border-t border-red-200 text-red-700 bg-red-50';
    }
}

document.getElementById('lk-search')?.addEventListener('input', function () {
    clearTimeout(_lkTimer);
    const q = this.value;
    _lkTimer = setTimeout(() => lkLoad(q), 300);
});
document.addEventListener('keydown', e => { if (e.key === 'Escape') closeLinkCustomer(); });
</script>
@endpush

{{-- Jadikan dropdown filter (OLT, Card, PON) & dropdown OLT lain bisa dicari.
     Enhancer aman dgn Alpine x-model (override value setter) + opsi dinamis x-for
     (MutationObserver childList) + tetap picu @change (loadFilterPorts). status/per_page
     ditandai data-no-search (opsi sedikit). --}}
@include('partials.searchable-select')
@endsection
