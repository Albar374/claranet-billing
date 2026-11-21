@extends('layouts.app')

@section('title', 'Event & Analitik CCTV')

@section('content')
@include('cctv._bootstrap')
<script>window.CCTV_PLAYBACK_URL = @json(route('cctv.playback.index'));</script>
<div class="space-y-6" x-data="cctvEvents()">

    @include('cctv._nav')

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800 dark:text-gray-100"><i class="fas fa-bolt text-amber-500 mr-2"></i>Event & Analitik</h1>
            <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">Deteksi AI (orang, kendaraan, gerakan, suara), garis hitung, lalu lintas jaringan, dan pengenalan wajah</p>
        </div>
    </div>

    {{-- Tab --}}
    <div class="flex flex-wrap gap-2">
        @foreach([['events', 'fa-bell', 'Event'], ['analytics', 'fa-people-arrows', 'Garis Hitung'], ['traffic', 'fa-chart-line', 'Lalu Lintas'], ['faces', 'fa-face-smile', 'Wajah']] as [$tk, $ti, $tl])
        <button type="button" @click="tab = '{{ $tk }}'"
                class="px-4 py-2 rounded-lg text-sm font-medium border"
                :class="tab === '{{ $tk }}' ? 'bg-blue-600 border-blue-600 text-white' : 'bg-white dark:bg-gray-800 border-gray-200 dark:border-gray-700 text-gray-600 dark:text-gray-300 hover:border-blue-300'">
            <i class="fas {{ $ti }}"></i> {{ $tl }}
        </button>
        @endforeach
    </div>

    {{-- ═════════════ TAB EVENT ═════════════ --}}
    <div x-show="tab === 'events'" class="space-y-6">
        <div class="grid grid-cols-2 md:grid-cols-5 gap-4">
            @foreach([['today', 'Event hari ini', 'fa-calendar-day', 'bg-indigo-50 text-indigo-600'], ['human', 'Orang', 'fa-user', 'bg-rose-50 text-rose-600'], ['vehicle', 'Kendaraan', 'fa-car', 'bg-blue-50 text-blue-600'], ['motion', 'Gerakan / hewan', 'fa-person-running', 'bg-amber-50 text-amber-600'], ['sound', 'Suara', 'fa-volume-high', 'bg-cyan-50 text-cyan-600']] as [$sk, $sl, $si, $sc])
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm p-5">
                <div class="flex items-center justify-between">
                    <p class="text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase">{{ $sl }}</p>
                    <span class="w-9 h-9 rounded-lg {{ $sc }} flex items-center justify-center"><i class="fas {{ $si }}"></i></span>
                </div>
                <p class="text-2xl font-bold text-gray-800 dark:text-gray-100 mt-2" x-text="stats.{{ $sk }}"></p>
            </div>
            @endforeach
        </div>

        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm p-4 grid grid-cols-1 sm:grid-cols-2 md:grid-cols-5 gap-3 items-end">
            <div class="min-w-0">
                <label class="block text-xs font-medium text-gray-600 dark:text-gray-300 mb-1">Kamera</label>
                <select x-model="fCamera" class="w-full min-w-0 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-100 rounded-lg px-3 py-2 text-sm">
                    <option value="all">Semua kamera</option>
                    <template x-for="c in cameras" :key="c.id"><option :value="c.id" :selected="c.id === fCamera" x-text="c.name"></option></template>
                </select>
            </div>
            <div class="min-w-0">
                <label class="block text-xs font-medium text-gray-600 dark:text-gray-300 mb-1">Jenis</label>
                <select x-model="fType" class="w-full min-w-0 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-100 rounded-lg px-3 py-2 text-sm">
                    <option value="all">Semua jenis</option>
                    <option value="human">Orang</option>
                    <option value="vehicle">Kendaraan</option>
                    <option value="pet">Hewan</option>
                    <option value="motion">Gerakan</option>
                    <option value="sound">Suara</option>
                    <option value="face">Wajah</option>
                </select>
            </div>
            <div class="min-w-0">
                <label class="block text-xs font-medium text-gray-600 dark:text-gray-300 mb-1">Tanggal</label>
                <input type="date" x-model="fDate" class="w-full min-w-0 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-100 rounded-lg px-3 py-2 text-sm">
            </div>
            <div class="flex gap-2 md:col-span-2">
                <button type="button" @click="fetchEvents()" class="flex-1 px-4 py-2 rounded-lg text-sm text-white" style="background:#1d4ed8"><i class="fas fa-rotate"></i> Muat ulang</button>
                <button type="button" @click="fCamera = 'all'; fType = 'all'; fDate = ''" class="px-3 py-2 rounded-lg text-sm border border-gray-300 dark:border-gray-600 text-gray-600 dark:text-gray-300" title="Reset filter"><i class="fas fa-rotate-left"></i></button>
                <template x-if="can.settings && events.length">
                    <button type="button" @click="confirmClear = true" class="px-3 py-2 rounded-lg text-sm text-white bg-red-600 hover:bg-red-700"><i class="fas fa-trash"></i> Bersihkan</button>
                </template>
            </div>
        </div>

        {{-- Simulasi (teknisi/admin) --}}
        <template x-if="can.edit_cameras">
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-dashed border-gray-200 dark:border-gray-700 p-4 flex flex-wrap items-end gap-3">
                <div class="min-w-0 flex-1 sm:flex-none sm:w-64">
                    <label class="block text-xs font-medium text-gray-600 dark:text-gray-300 mb-1">Uji notifikasi — kamera</label>
                    <select x-model="simCamera" class="w-full min-w-0 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-100 rounded-lg px-3 py-2 text-sm">
                        <template x-for="c in cameras" :key="c.id"><option :value="c.id" :selected="c.id === simCamera" x-text="c.name"></option></template>
                    </select>
                </div>
                <button type="button" :disabled="simulating" @click="simulate('motion')" class="px-3 py-2 rounded-lg text-sm border border-amber-300 text-amber-700 dark:text-amber-300 disabled:opacity-50"><i class="fas fa-person-running"></i> Simulasi gerakan</button>
                <button type="button" :disabled="simulating" @click="simulate('sound')" class="px-3 py-2 rounded-lg text-sm border border-cyan-300 text-cyan-700 dark:text-cyan-300 disabled:opacity-50"><i class="fas fa-volume-high"></i> Simulasi suara</button>
            </div>
        </template>

        <div x-show="loading && !events.length" class="py-16 text-center text-gray-400"><i class="fas fa-spinner fa-spin text-2xl"></i><p class="text-sm mt-2">Memuat event...</p></div>
        <div x-show="!loading && !filtered.length" x-cloak class="bg-white dark:bg-gray-800 rounded-xl border border-dashed border-gray-200 dark:border-gray-700 p-16 text-center">
            <i class="fas fa-bell-slash text-3xl text-gray-300"></i>
            <h3 class="font-semibold text-gray-700 dark:text-gray-200 mt-3">Belum ada event</h3>
            <p class="text-sm text-gray-400 mt-1">Event muncul saat kamera dengan deteksi pintar menangkap gerakan, orang, kendaraan, atau suara.</p>
        </div>

        <div x-show="filtered.length" x-cloak class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 gap-4">
            <template x-for="e in paged" :key="e.id">
                <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm overflow-hidden hover:border-blue-300 cursor-pointer group" @click="openDetail(e)">
                    <div class="relative aspect-video bg-gray-100 dark:bg-gray-900 overflow-hidden">
                        <img :src="snap(e)" loading="lazy" class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-500" alt="" onerror="this.style.visibility='hidden'">
                        <span class="absolute top-2 left-2 inline-flex items-center gap-1 px-2 py-1 rounded-full text-white text-[11px] font-semibold shadow" :style="'background:' + kind(e).color">
                            <i class="fas" :class="kind(e).icon"></i> <span x-text="kind(e).label"></span>
                        </span>
                        <span x-show="e.score != null" class="absolute top-2 right-2 px-2 py-0.5 rounded-full bg-black/70 text-emerald-300 text-[10px] font-bold" x-text="'AI ' + scorePct(e) + '%'"></span>
                        <span x-show="e.isOngoing" class="absolute bottom-2 left-2 px-2 py-0.5 rounded-full bg-red-600 text-white text-[10px] font-bold"><i class="fas fa-circle text-[6px] animate-pulse"></i> Berlangsung</span>
                        <span x-show="e.videoPath" class="absolute bottom-2 right-2 px-2 py-0.5 rounded-full bg-black/70 text-white text-[10px]"><i class="fas fa-film"></i> Klip</span>
                    </div>
                    <div class="p-3">
                        <div class="text-sm font-semibold text-gray-800 dark:text-gray-100 truncate" x-text="e.cameraName || cameraName(e.cameraId)"></div>
                        <div class="text-xs text-gray-500 dark:text-gray-400 truncate" x-text="e.typeDescription || kind(e).label"></div>
                        <div class="flex items-center justify-between mt-2 text-xs text-gray-500 dark:text-gray-400">
                            <span><i class="fas fa-clock"></i> <span x-text="when(e)"></span></span>
                            <span x-show="e.site" class="truncate ml-2" x-text="e.site"></span>
                        </div>
                    </div>
                </div>
            </template>
        </div>

        <div x-show="pages > 1" x-cloak class="flex items-center justify-center gap-3 text-sm">
            <button type="button" @click="page = Math.max(1, page - 1)" :disabled="page <= 1" class="px-3 py-1.5 rounded-lg border border-gray-300 dark:border-gray-600 text-gray-600 dark:text-gray-300 disabled:opacity-40"><i class="fas fa-chevron-left"></i></button>
            <span class="text-gray-600 dark:text-gray-300">Halaman <b x-text="page"></b> / <span x-text="pages"></span> · <span x-text="filtered.length"></span> event</span>
            <button type="button" @click="page = Math.min(pages, page + 1)" :disabled="page >= pages" class="px-3 py-1.5 rounded-lg border border-gray-300 dark:border-gray-600 text-gray-600 dark:text-gray-300 disabled:opacity-40"><i class="fas fa-chevron-right"></i></button>
        </div>
    </div>

    {{-- ═════════════ TAB GARIS HITUNG ═════════════ --}}
    <div x-show="tab === 'analytics'" x-cloak class="space-y-6">
        <div x-show="anLoading" class="py-10 text-center text-gray-400"><i class="fas fa-spinner fa-spin"></i> Memuat analitik...</div>
        <div x-show="!anLoading && !anRows.length" class="bg-white dark:bg-gray-800 rounded-xl border border-dashed border-gray-200 dark:border-gray-700 p-12 text-center">
            <i class="fas fa-people-arrows text-3xl text-gray-300"></i>
            <h3 class="font-semibold text-gray-700 dark:text-gray-200 mt-3">Belum ada data analitik</h3>
            <p class="text-sm text-gray-400 mt-1">Aktifkan deteksi pintar & garis hitung pada kamera (menu Kamera & Grup) agar cacah orang/kendaraan muncul.</p>
        </div>

        <div x-show="anRows.length" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 dark:bg-gray-900/50 text-xs text-gray-500 dark:text-gray-400 uppercase">
                        <tr>
                            <th class="px-4 py-3 text-left">Kamera</th>
                            <th class="px-4 py-3 text-center">Terlihat sekarang</th>
                            <th class="px-4 py-3 text-center">Orang masuk / keluar</th>
                            <th class="px-4 py-3 text-center">Kendaraan masuk / keluar</th>
                            <th class="px-4 py-3 text-left">Pembaruan</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                        <template x-for="r in anRows" :key="r.cameraId">
                            <tr class="cursor-pointer hover:bg-gray-50 dark:hover:bg-gray-700/40" :class="r.cameraId === anCamera ? 'bg-blue-50 dark:bg-blue-900/20' : ''" @click="anCamera = r.cameraId">
                                <td class="px-4 py-3">
                                    <div class="font-medium text-gray-800 dark:text-gray-100" x-text="r.camera.name"></div>
                                    <div class="text-xs text-gray-400" x-text="r.camera.site"></div>
                                </td>
                                <td class="px-4 py-3 text-center text-xs text-gray-600 dark:text-gray-300">
                                    <span class="mr-2"><i class="fas fa-user text-rose-500"></i> <span x-text="liveCount(r, 'human')"></span></span>
                                    <span><i class="fas fa-car text-blue-600"></i> <span x-text="liveCount(r, 'vehicle')"></span></span>
                                </td>
                                <td class="px-4 py-3 text-center font-semibold text-gray-800 dark:text-gray-100"><span class="text-emerald-600" x-text="total(r, 'human').in"></span> / <span class="text-rose-600" x-text="total(r, 'human').out"></span></td>
                                <td class="px-4 py-3 text-center font-semibold text-gray-800 dark:text-gray-100"><span class="text-emerald-600" x-text="total(r, 'vehicle').in"></span> / <span class="text-rose-600" x-text="total(r, 'vehicle').out"></span></td>
                                <td class="px-4 py-3 text-xs text-gray-500 dark:text-gray-400" x-text="ago(r.lastUpdate)"></td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>
        </div>

        <div x-show="anSelected" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm p-4">
            <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                <h3 class="text-sm font-semibold text-gray-700 dark:text-gray-200"><i class="fas fa-chart-column text-blue-600"></i> Riwayat cacah harian — <span x-text="anSelected ? anSelected.camera.name : ''"></span></h3>
                <template x-if="can.edit_cameras">
                    <button type="button" @click="resetCounts()" class="px-3 py-1.5 rounded-lg text-xs border border-red-300 text-red-600 hover:bg-red-50 dark:hover:bg-red-900/20"><i class="fas fa-rotate-left"></i> Reset cacah hari ini</button>
                </template>
            </div>
            <div class="flex flex-wrap gap-2 mb-3">
                <template x-for="v in vehicleTypes(anSelected)" :key="v.key">
                    <span class="px-2 py-1 rounded-lg bg-blue-50 dark:bg-blue-900/30 text-blue-700 dark:text-blue-300 text-xs"><i class="fas fa-car-side"></i> <span x-text="v.label"></span>: <b x-text="v.in"></b> masuk · <b x-text="v.out"></b> keluar</span>
                </template>
            </div>
            <div class="relative h-72"><canvas x-ref="historyChart"></canvas></div>
            <p class="text-xs text-gray-400 mt-2">"Terlihat sekarang" = objek pada frame saat ini; masuk/keluar = objek yang melintasi garis hitung sepanjang hari (14 hari terakhir ditampilkan).</p>
        </div>
    </div>

    {{-- ═════════════ TAB LALU LINTAS ═════════════ --}}
    <div x-show="tab === 'traffic'" x-cloak class="space-y-6">
        <div class="grid grid-cols-2 md:grid-cols-5 gap-4">
            @foreach([['current', 'Total sekarang', 'fa-gauge-high', 'bg-blue-50 text-blue-600'], ['avg', 'Rata-rata', 'fa-wave-square', 'bg-indigo-50 text-indigo-600'], ['peak', 'Puncak', 'fa-arrow-trend-up', 'bg-rose-50 text-rose-600'], ['pull', 'Tarik kamera', 'fa-download', 'bg-emerald-50 text-emerald-600'], ['out', 'Ke penonton', 'fa-upload', 'bg-amber-50 text-amber-600']] as [$rk, $rl, $ri, $rc])
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm p-5">
                <div class="flex items-center justify-between">
                    <p class="text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase">{{ $rl }}</p>
                    <span class="w-9 h-9 rounded-lg {{ $rc }} flex items-center justify-center"><i class="fas {{ $ri }}"></i></span>
                </div>
                <p class="text-xl font-bold text-gray-800 dark:text-gray-100 mt-2" x-text="rate(trSummary.{{ $rk }})"></p>
            </div>
            @endforeach
        </div>
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm p-4">
            <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                <h3 class="text-sm font-semibold text-gray-700 dark:text-gray-200"><i class="fas fa-chart-line text-blue-600"></i> Bandwidth server CCTV <span class="text-xs font-normal text-gray-400">(penonton: <span x-text="trSummary.viewers"></span>)</span></h3>
                <div class="flex gap-1">
                    @foreach(['1m' => '1 menit', '1h' => '1 jam', '24h' => '24 jam'] as $rv => $rlbl)
                    <button type="button" @click="setRange('{{ $rv }}')" class="px-2.5 py-1 rounded text-xs border"
                            :class="trRange === '{{ $rv }}' ? 'bg-blue-600 border-blue-600 text-white' : 'border-gray-300 dark:border-gray-600 text-gray-600 dark:text-gray-300'">{{ $rlbl }}</button>
                    @endforeach
                </div>
            </div>
            <div class="relative h-80"><canvas x-ref="trafficChart"></canvas></div>
            <p class="text-xs text-gray-400 mt-2">Diperbarui otomatis tiap 5 detik. "Tarik kamera" = aliran RTSP dari kamera ke server; "Ke penonton" = video yang dikirim ke peramban/aplikasi.</p>
        </div>
    </div>

    {{-- ═════════════ TAB WAJAH ═════════════ --}}
    <div x-show="tab === 'faces'" x-cloak class="space-y-6">
        <div x-show="faceStatus && !faceStatus.available" class="p-4 bg-amber-50 dark:bg-amber-900/30 border border-amber-200 dark:border-amber-700 rounded-xl text-amber-800 dark:text-amber-200 text-sm">
            <i class="fas fa-triangle-exclamation"></i> Model pengenalan wajah tidak tersedia di server CCTV<span x-show="faceStatus && faceStatus.reason">: <span x-text="faceStatus && faceStatus.reason"></span></span>. Daftar tetap bisa dilihat, tetapi pendaftaran wajah baru tidak dapat dilakukan.
        </div>

        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm overflow-hidden">
            <div class="p-4 border-b border-gray-100 dark:border-gray-700 flex flex-wrap items-center justify-between gap-2">
                <h3 class="text-sm font-semibold text-gray-700 dark:text-gray-200"><i class="fas fa-id-badge text-blue-600"></i> Wajah Terdaftar (<span x-text="people.length"></span>)
                    <span x-show="faceStatus && faceStatus.matchThreshold" class="text-xs font-normal text-gray-400">· ambang cocok <span x-text="faceStatus && faceStatus.matchThreshold"></span></span>
                </h3>
                <template x-if="can.edit_cameras">
                    <button type="button" @click="openFace(null)" :disabled="faceStatus && !faceStatus.available" class="px-4 py-2 rounded-lg text-sm text-white disabled:opacity-50" style="background:#1d4ed8"><i class="fas fa-user-plus"></i> Daftarkan Wajah</button>
                </template>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 dark:bg-gray-900/50 text-xs text-gray-500 dark:text-gray-400 uppercase">
                        <tr>
                            <th class="px-4 py-3 text-left">Nama</th>
                            <th class="px-4 py-3 text-left">Catatan</th>
                            <th class="px-4 py-3 text-center">Contoh wajah</th>
                            <th class="px-4 py-3 text-left">Diperbarui</th>
                            <th class="px-4 py-3 text-right" x-show="can.edit_cameras">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                        <template x-for="p in people" :key="p.id">
                            <tr>
                                <td class="px-4 py-3 font-medium text-gray-800 dark:text-gray-100" x-text="p.name"></td>
                                <td class="px-4 py-3 text-gray-500 dark:text-gray-400" x-text="p.note || '-'"></td>
                                <td class="px-4 py-3 text-center"><span class="px-2 py-0.5 rounded-full bg-blue-50 dark:bg-blue-900/30 text-blue-700 dark:text-blue-300 text-xs" x-text="p.sampleCount"></span></td>
                                <td class="px-4 py-3 text-xs text-gray-500 dark:text-gray-400" x-text="dateText(p.updatedAt)"></td>
                                <td class="px-4 py-3 text-right whitespace-nowrap" x-show="can.edit_cameras">
                                    <button type="button" @click="openFace(p)" :disabled="faceStatus && !faceStatus.available" class="px-2 py-1 rounded text-xs border border-gray-300 dark:border-gray-600 text-gray-600 dark:text-gray-300 disabled:opacity-40" title="Tambah contoh wajah"><i class="fas fa-plus"></i> Contoh</button>
                                    <button type="button" @click="removePerson(p)" class="px-2 py-1 rounded text-xs border border-red-200 text-red-600" title="Hapus"><i class="fas fa-trash"></i></button>
                                </td>
                            </tr>
                        </template>
                        <tr x-show="!people.length"><td colspan="5" class="px-4 py-10 text-center text-gray-400 text-sm">Belum ada wajah terdaftar.</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
        <p class="text-xs text-gray-400">Foto diproses di server CCTV menjadi deskriptor wajah; foto aslinya tidak disimpan. Tambahkan beberapa contoh (sudut/pencahayaan berbeda) agar pengenalan lebih akurat.</p>
    </div>

    {{-- ═════════════ MODAL DETAIL EVENT ═════════════ --}}
    <div x-show="detail" x-cloak class="fixed inset-0 z-[9999] flex items-center justify-center p-4" style="background:rgba(0,0,0,.6)" @click.self="detail = null" @keydown.escape.window="detail = null">
        <div class="bg-white dark:bg-gray-800 rounded-xl shadow-xl max-w-4xl w-full max-h-[92vh] overflow-y-auto">
            <template x-if="detail">
                <div>
                    <div class="flex items-center justify-between p-4 border-b border-gray-100 dark:border-gray-700">
                        <h3 class="font-semibold text-gray-800 dark:text-gray-100 flex items-center gap-2">
                            <span class="w-7 h-7 rounded-full flex items-center justify-center text-white text-xs" :style="'background:' + kind(detail).color"><i class="fas" :class="kind(detail).icon"></i></span>
                            <span x-text="(detail.typeDescription || kind(detail).label) + ' — ' + (detail.cameraName || cameraName(detail.cameraId))"></span>
                        </h3>
                        <button type="button" @click="detail = null" class="text-gray-400 hover:text-gray-600"><i class="fas fa-xmark text-lg"></i></button>
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 p-4">
                        <div>
                            <p class="text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase mb-1">Snapshot</p>
                            <a :href="snap(detail)" target="_blank"><img :src="snap(detail)" class="w-full rounded-lg bg-black aspect-video object-contain" alt="Snapshot"></a>
                        </div>
                        <div>
                            <p class="text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase mb-1">Klip video</p>
                            <video x-show="!clipError" :src="clip(detail)" controls playsinline preload="metadata" class="w-full rounded-lg bg-black aspect-video" x-on:error="clipError = true"></video>
                            <div x-show="clipError" class="w-full rounded-lg bg-gray-100 dark:bg-gray-900 aspect-video flex flex-col items-center justify-center text-gray-400 text-sm text-center p-4">
                                <i class="fas fa-film text-2xl mb-2"></i>
                                <span x-text="detail.isOngoing ? 'Klip masih direkam, coba lagi sebentar.' : 'Klip tidak tersedia — buka di Playback untuk melihat rekaman.'"></span>
                            </div>
                        </div>
                    </div>
                    <div class="px-4 pb-4 grid grid-cols-2 md:grid-cols-4 gap-3 text-sm">
                        <div><p class="text-xs text-gray-500 dark:text-gray-400">Waktu</p><p class="font-medium text-gray-800 dark:text-gray-100" x-text="when(detail)"></p></div>
                        <div><p class="text-xs text-gray-500 dark:text-gray-400">Site</p><p class="font-medium text-gray-800 dark:text-gray-100" x-text="detail.site || '-'"></p></div>
                        <div><p class="text-xs text-gray-500 dark:text-gray-400">Jenis</p><p class="font-medium text-gray-800 dark:text-gray-100" x-text="detail.type"></p></div>
                        <div><p class="text-xs text-gray-500 dark:text-gray-400">Keyakinan AI</p><p class="font-medium text-gray-800 dark:text-gray-100" x-text="detail.score != null ? scorePct(detail) + '%' : '-'"></p></div>
                    </div>
                    <div class="flex flex-wrap justify-end gap-2 p-4 border-t border-gray-100 dark:border-gray-700">
                        <template x-if="can.settings">
                            <button type="button" @click="remove(detail)" class="px-4 py-2 rounded-lg text-sm border border-red-300 text-red-600 hover:bg-red-50 dark:hover:bg-red-900/20"><i class="fas fa-trash"></i> Hapus</button>
                        </template>
                        <a :href="clip(detail)" x-show="!clipError" download class="px-4 py-2 rounded-lg text-sm border border-gray-300 dark:border-gray-600 text-gray-600 dark:text-gray-300"><i class="fas fa-download"></i> Unduh klip</a>
                        <a :href="playbackLink(detail)" class="px-4 py-2 rounded-lg text-sm text-white" style="background:#1d4ed8"><i class="fas fa-circle-play"></i> Buka di Playback</a>
                    </div>
                </div>
            </template>
        </div>
    </div>

    {{-- ═════════════ MODAL WAJAH ═════════════ --}}
    <div x-show="faceForm" x-cloak class="fixed inset-0 z-[9999] flex items-center justify-center p-4" style="background:rgba(0,0,0,.5)" @click.self="faceForm = null">
        <div class="bg-white dark:bg-gray-800 rounded-xl shadow-xl max-w-lg w-full max-h-[92vh] overflow-y-auto">
            <template x-if="faceForm">
                <div class="p-5 space-y-4">
                    <h3 class="text-lg font-semibold text-gray-800 dark:text-gray-100" x-text="faceForm.mode === 'new' ? 'Daftarkan Wajah' : 'Tambah Contoh — ' + faceForm.name"></h3>
                    <template x-if="faceForm.mode === 'new'">
                        <div class="grid grid-cols-1 gap-3">
                            <div class="min-w-0">
                                <label class="block text-xs font-medium text-gray-600 dark:text-gray-300 mb-1">Nama <span class="text-red-500">*</span></label>
                                <input type="text" x-model="faceForm.name" maxlength="80" class="w-full min-w-0 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-100 rounded-lg px-3 py-2 text-sm">
                            </div>
                            <div class="min-w-0">
                                <label class="block text-xs font-medium text-gray-600 dark:text-gray-300 mb-1">Catatan</label>
                                <input type="text" x-model="faceForm.note" maxlength="160" placeholder="mis. Teknisi, tamu tetap" class="w-full min-w-0 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-100 rounded-lg px-3 py-2 text-sm">
                            </div>
                        </div>
                    </template>
                    <div class="min-w-0">
                        <label class="block text-xs font-medium text-gray-600 dark:text-gray-300 mb-1">Foto wajah (JPEG/PNG)</label>
                        <input type="file" accept="image/jpeg,image/png" @change="onFaceFile($event)" class="w-full min-w-0 text-sm text-gray-600 dark:text-gray-300">
                    </div>
                    <div x-show="faceForm.preview" class="relative rounded-lg overflow-hidden bg-black">
                        <img :src="faceForm.preview" class="w-full block" alt="">
                        <template x-for="(f, i) in faceForm.faces" :key="i">
                            <div class="absolute border-2 rounded cursor-pointer" :class="i === faceForm.pick ? 'border-emerald-400' : 'border-white/60'" :style="boxStyle(f)" @click="faceForm.pick = i">
                                <span class="absolute -top-5 left-0 px-1 rounded text-[10px] text-white" :class="i === faceForm.pick ? 'bg-emerald-600' : 'bg-black/60'" x-text="'#' + (i + 1) + ' ' + Math.round((f.score || 0) * 100) + '%'"></span>
                            </div>
                        </template>
                        <div x-show="faceForm.busy" class="absolute inset-0 flex items-center justify-center bg-black/50 text-white text-sm"><i class="fas fa-spinner fa-spin mr-2"></i> Menganalisis wajah...</div>
                    </div>
                    <p class="text-xs" :class="faceForm.faces.length ? 'text-emerald-600' : 'text-gray-400'"
                       x-text="faceForm.faces.length ? (faceForm.faces.length + ' wajah terdeteksi' + (faceForm.faces.length > 1 ? ' — klik kotak untuk memilih' : '')) : 'Unggah foto yang memperlihatkan satu wajah dengan jelas.'"></p>
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" @click="faceForm = null" class="px-4 py-2 rounded-lg text-sm border border-gray-300 dark:border-gray-600 text-gray-600 dark:text-gray-300">Batal</button>
                        <button type="button" @click="saveFace()" :disabled="faceForm.busy || !faceForm.faces.length" class="px-4 py-2 rounded-lg text-sm text-white disabled:opacity-50" style="background:#1d4ed8"><i class="fas fa-floppy-disk"></i> Simpan</button>
                    </div>
                </div>
            </template>
        </div>
    </div>

    {{-- Konfirmasi bersihkan --}}
    <div x-show="confirmClear" x-cloak class="fixed inset-0 z-[9999] flex items-center justify-center p-4" style="background:rgba(0,0,0,.4)" @click.self="confirmClear = false">
        <div class="bg-white dark:bg-gray-800 rounded-xl shadow-xl max-w-md w-full p-5">
            <h3 class="text-lg font-semibold text-gray-800 dark:text-gray-100"><i class="fas fa-triangle-exclamation text-red-600"></i> Bersihkan semua event</h3>
            <p class="text-sm text-gray-600 dark:text-gray-300 mt-2">Seluruh event beserta snapshot & klipnya akan dihapus permanen dari server CCTV.</p>
            <div class="flex justify-end gap-2 mt-5">
                <button type="button" @click="confirmClear = false" class="px-4 py-2 rounded-lg text-sm border border-gray-300 dark:border-gray-600 text-gray-600 dark:text-gray-300">Batal</button>
                <button type="button" @click="clearAll()" class="px-4 py-2 rounded-lg text-sm text-white bg-red-600 hover:bg-red-700"><i class="fas fa-trash"></i> Bersihkan</button>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script src="{{ asset('js/cctv/events.js') }}?v={{ file_exists(public_path('js/cctv/events.js')) ? filemtime(public_path('js/cctv/events.js')) : 1 }}"></script>
@endpush
