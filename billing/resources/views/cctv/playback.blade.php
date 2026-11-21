@extends('layouts.app')

@section('title', 'Playback CCTV')

@section('content')
@include('cctv._bootstrap')
<div class="space-y-6" x-data="cctvPlayback()">

    @include('cctv._nav')

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800 dark:text-gray-100"><i class="fas fa-circle-play text-blue-600 mr-2"></i>Playback Rekaman</h1>
            <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">Putar ulang rekaman kamera, lompat ke event, dan unduh potongan video</p>
        </div>
        <a href="{{ route('cctv.events.index') }}" class="px-3 py-2 rounded-lg text-sm border border-gray-300 dark:border-gray-600 text-gray-600 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-700">
            <i class="fas fa-bell"></i> Event & Analitik
        </a>
    </div>

    {{-- Kontrol pilihan --}}
    <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm p-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 items-end">
        <div class="lg:col-span-2 min-w-0">
            <label class="block text-xs font-medium text-gray-600 dark:text-gray-300 mb-1">Kamera</label>
            <select x-model="cameraId" class="w-full min-w-0 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-100 rounded-lg px-3 py-2 text-sm">
                <option value="" disabled>Pilih kamera</option>
                <template x-for="g in sitesCameras" :key="g.site">
                    <optgroup :label="g.site">
                        <template x-for="c in g.cameras" :key="c.id">
                            <option :value="c.id" :selected="c.id === cameraId" x-text="c.name + (c.status === 'online' ? '' : ' (offline)')"></option>
                        </template>
                    </optgroup>
                </template>
            </select>
        </div>
        <div class="min-w-0">
            <label class="block text-xs font-medium text-gray-600 dark:text-gray-300 mb-1">Tanggal</label>
            <div class="flex gap-1">
                <button type="button" @click="shiftDate(-1)" class="px-2 rounded-lg border border-gray-300 dark:border-gray-600 text-gray-600 dark:text-gray-300" title="Hari sebelumnya"><i class="fas fa-chevron-left"></i></button>
                <input type="date" x-model="date" class="w-full min-w-0 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-100 rounded-lg px-3 py-2 text-sm">
                <button type="button" @click="shiftDate(1)" class="px-2 rounded-lg border border-gray-300 dark:border-gray-600 text-gray-600 dark:text-gray-300" title="Hari berikutnya"><i class="fas fa-chevron-right"></i></button>
            </div>
        </div>
        <div class="min-w-0">
            <label class="block text-xs font-medium text-gray-600 dark:text-gray-300 mb-1">Rentang muat</label>
            <select x-model="windowMin" class="w-full min-w-0 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-100 rounded-lg px-3 py-2 text-sm">
                <option value="none">Sehari penuh</option>
                <option value="15">15 menit</option>
                <option value="30">30 menit</option>
                <option value="60">1 jam</option>
                <option value="180">3 jam</option>
            </select>
        </div>
        <div class="min-w-0">
            <label class="block text-xs font-medium text-gray-600 dark:text-gray-300 mb-1">Lompat ke jam</label>
            <div class="flex gap-1">
                <input type="text" x-model="jumpTime" @keydown.enter.prevent="doJump()" placeholder="HH:MM:SS" class="w-full min-w-0 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-100 rounded-lg px-3 py-2 text-sm">
                <button type="button" @click="doJump()" class="px-3 py-2 rounded-lg text-sm text-white" style="background:#1d4ed8"><i class="fas fa-forward-step"></i></button>
            </div>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 items-start">
        {{-- Kolom kiri: video + timeline + unduh --}}
        <div class="lg:col-span-2 space-y-4 min-w-0">
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm overflow-hidden">
                <div x-ref="videoWrap" class="relative bg-black aspect-video group">
                    <video x-ref="video" class="w-full h-full object-contain" playsinline :muted="muted"
                           @timeupdate="onTimeUpdate()" @play="playing = true" @pause="playing = false" @dblclick="fullscreen()"></video>
                    <img x-show="poster && !playing" x-cloak :src="poster" class="absolute inset-0 w-full h-full object-contain pointer-events-none" alt="">

                    <div x-show="loading" x-cloak class="absolute inset-0 flex items-center justify-center bg-black/50 text-white text-sm gap-2">
                        <i class="fas fa-spinner fa-spin"></i> Memuat rekaman...
                    </div>
                    <div x-show="!loading && cameraId && info && !info.hasRecording" x-cloak class="absolute inset-0 flex flex-col items-center justify-center text-gray-300 text-sm gap-2">
                        <i class="fas fa-film text-3xl"></i>
                        <span>Tidak ada rekaman pada tanggal ini</span>
                    </div>
                    <div x-show="!cameraId && !loading" x-cloak class="absolute inset-0 flex items-center justify-center text-gray-400 text-sm">Pilih kamera untuk memutar rekaman</div>
                    <div x-show="error" x-cloak class="absolute top-3 left-3 right-3 p-2 rounded-lg bg-red-600/90 text-white text-xs" x-text="error"></div>

                    <div class="absolute top-3 right-3 px-2 py-1 rounded bg-black/60 text-white text-xs font-mono" x-show="currentTs" x-cloak>
                        <i class="fas fa-clock"></i> <span x-text="date + ' ' + hms(currentTs)"></span>
                    </div>
                </div>

                {{-- Kontrol pemutar --}}
                <div class="flex flex-wrap items-center gap-2 p-3 border-t border-gray-100 dark:border-gray-700">
                    <button type="button" @click="skip(-60)" class="px-2 py-1.5 rounded-lg border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-200 text-xs" title="Mundur 1 menit"><i class="fas fa-backward"></i> 60d</button>
                    <button type="button" @click="skip(-10)" class="px-2 py-1.5 rounded-lg border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-200 text-xs" title="Mundur 10 detik"><i class="fas fa-rotate-left"></i> 10d</button>
                    <button type="button" @click="togglePlay()" :disabled="!info || !info.hasRecording" class="px-4 py-1.5 rounded-lg text-white text-sm disabled:opacity-50" style="background:#1d4ed8">
                        <i class="fas" :class="playing ? 'fa-pause' : 'fa-play'"></i>
                    </button>
                    <button type="button" @click="skip(10)" class="px-2 py-1.5 rounded-lg border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-200 text-xs" title="Maju 10 detik">10d <i class="fas fa-rotate-right"></i></button>
                    <button type="button" @click="skip(60)" class="px-2 py-1.5 rounded-lg border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-200 text-xs" title="Maju 1 menit">60d <i class="fas fa-forward"></i></button>
                    <button type="button" @click="toggleMute()" class="px-2 py-1.5 rounded-lg border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-200 text-xs" :title="muted ? 'Nyalakan suara' : 'Bisukan'">
                        <i class="fas" :class="muted ? 'fa-volume-xmark' : 'fa-volume-high'"></i>
                    </button>
                    <div class="flex items-center gap-1 ml-auto">
                        <span class="text-xs text-gray-500 dark:text-gray-400">Kecepatan</span>
                        <template x-for="s in speeds" :key="s">
                            <button type="button" @click="speed = s" class="px-2 py-1 rounded text-xs border"
                                    :class="speed === s ? 'bg-blue-600 border-blue-600 text-white' : 'border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-200'"
                                    x-text="s + 'x'"></button>
                        </template>
                    </div>
                    <a :href="snapshotAtUrl()" target="_blank" x-show="currentTs" x-cloak class="px-2 py-1.5 rounded-lg border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-200 text-xs" title="Ambil gambar dari rekaman"><i class="fas fa-camera"></i></a>
                    <button type="button" @click="fullscreen()" class="px-2 py-1.5 rounded-lg border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-200 text-xs" title="Layar penuh"><i class="fas fa-expand"></i></button>
                </div>
            </div>

            {{-- Timeline --}}
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm p-4">
                <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                    <h3 class="text-sm font-semibold text-gray-700 dark:text-gray-200"><i class="fas fa-timeline text-blue-600"></i> Garis Waktu</h3>
                    <div class="flex items-center gap-1">
                        <button type="button" @click="pan(-1)" :disabled="zoom === '24h'" class="px-2 py-1 rounded text-xs border border-gray-300 dark:border-gray-600 text-gray-600 dark:text-gray-300 disabled:opacity-40"><i class="fas fa-chevron-left"></i></button>
                        <template x-for="z in zooms" :key="z.key">
                            <button type="button" @click="setZoom(z.key)" class="px-2 py-1 rounded text-xs border"
                                    :class="zoom === z.key ? 'bg-blue-600 border-blue-600 text-white' : 'border-gray-300 dark:border-gray-600 text-gray-600 dark:text-gray-300'"
                                    x-text="z.label"></button>
                        </template>
                        <button type="button" @click="pan(1)" :disabled="zoom === '24h'" class="px-2 py-1 rounded text-xs border border-gray-300 dark:border-gray-600 text-gray-600 dark:text-gray-300 disabled:opacity-40"><i class="fas fa-chevron-right"></i></button>
                    </div>
                </div>

                <div class="relative select-none">
                    <div x-ref="timeline" class="relative h-12 rounded-lg bg-gray-100 dark:bg-gray-900 overflow-hidden cursor-pointer"
                         @mousemove="onTimelineMove($event)" @mouseleave="hoverTs = null" @click="onTimelineClick($event)" @wheel.prevent="onTimelineWheel($event)">
                        <template x-for="s in visibleSegments()" :key="s.key">
                            <div class="absolute top-2 bottom-2 rounded-sm bg-blue-500/70" :style="s.style"></div>
                        </template>
                        <template x-for="m in visibleMarkers()" :key="m.id">
                            <div class="absolute top-0 bottom-0 w-[3px] -ml-px rounded" :style="m.style" :title="m.title"></div>
                        </template>
                        <div class="absolute top-0 bottom-0 w-0.5 bg-red-600 pointer-events-none" :style="cursorStyle()">
                            <div class="absolute -top-0 -left-1.5 w-3.5 h-2 bg-red-600 rounded-b"></div>
                        </div>
                        <div x-show="hoverTs" x-cloak class="absolute top-0 bottom-0 w-px bg-gray-500/60 pointer-events-none" :style="'left:' + hoverX + 'px'"></div>
                    </div>
                    <div x-show="hoverTs" x-cloak class="absolute -top-7 px-1.5 py-0.5 rounded bg-gray-800 text-white text-[11px] font-mono pointer-events-none -translate-x-1/2" :style="'left:' + hoverX + 'px'" x-text="hms(hoverTs)"></div>
                    <div class="relative h-5 mt-1">
                        <template x-for="t in ticks()" :key="t.ts">
                            <span class="absolute text-[10px] text-gray-400 -translate-x-1/2 font-mono" :style="t.style" x-text="t.label"></span>
                        </template>
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-4 mt-2 text-xs text-gray-500 dark:text-gray-400">
                    <span><span class="inline-block w-3 h-3 rounded-sm bg-blue-500/70 align-middle"></span> Rekaman</span>
                    <span><span class="inline-block w-1 h-3 rounded-sm align-middle" style="background:#e11d48"></span> Orang</span>
                    <span><span class="inline-block w-1 h-3 rounded-sm align-middle" style="background:#2563eb"></span> Kendaraan</span>
                    <span><span class="inline-block w-1 h-3 rounded-sm align-middle" style="background:#d97706"></span> Gerakan</span>
                    <span><span class="inline-block w-1 h-3 rounded-sm align-middle" style="background:#0891b2"></span> Suara</span>
                    <span class="ml-auto" x-show="info && info.hasRecording" x-cloak>
                        <span x-text="hms(info && info.firstSegmentUnixTime)"></span> – <span x-text="hms(info && info.lastSegmentUnixTime)"></span>
                        · <span x-text="duration(recordedSeconds)"></span> terekam
                    </span>
                </div>
            </div>

            {{-- Unduh potongan --}}
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm p-4">
                <h3 class="text-sm font-semibold text-gray-700 dark:text-gray-200 mb-3"><i class="fas fa-download text-blue-600"></i> Unduh Potongan Video (MP4)</h3>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 items-end">
                    <div class="min-w-0">
                        <label class="block text-xs font-medium text-gray-600 dark:text-gray-300 mb-1">Mulai</label>
                        <div class="flex gap-1">
                            <input type="time" x-model="dlStart" class="w-full min-w-0 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-100 rounded-lg px-3 py-2 text-sm">
                            <button type="button" @click="useCurrentFor('dlStart')" class="px-2 rounded-lg border border-gray-300 dark:border-gray-600 text-gray-600 dark:text-gray-300 text-xs" title="Pakai posisi sekarang"><i class="fas fa-location-crosshairs"></i></button>
                        </div>
                    </div>
                    <div class="min-w-0">
                        <label class="block text-xs font-medium text-gray-600 dark:text-gray-300 mb-1">Selesai</label>
                        <div class="flex gap-1">
                            <input type="time" x-model="dlEnd" class="w-full min-w-0 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-100 rounded-lg px-3 py-2 text-sm">
                            <button type="button" @click="useCurrentFor('dlEnd')" class="px-2 rounded-lg border border-gray-300 dark:border-gray-600 text-gray-600 dark:text-gray-300 text-xs" title="Pakai posisi sekarang"><i class="fas fa-location-crosshairs"></i></button>
                        </div>
                    </div>
                    <button type="button" @click="download()" :disabled="!info || !info.hasRecording || downloading" class="w-full px-4 py-2 rounded-lg text-sm text-white disabled:opacity-50" style="background:#1d4ed8">
                        <i class="fas" :class="downloading ? 'fa-spinner fa-spin' : 'fa-download'"></i> Unduh
                    </button>
                </div>
                <p class="text-xs text-gray-400 mt-2">Segmen pada rentang waktu digabung mesin menjadi satu MP4 (maks. 3 jam). Rentang panjang butuh waktu beberapa saat.</p>
            </div>

            {{-- Info storage --}}
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm p-4">
                <div class="flex items-center justify-between mb-3">
                    <h3 class="text-sm font-semibold text-gray-700 dark:text-gray-200"><i class="fas fa-hard-drive text-blue-600"></i> Penyimpanan Rekaman</h3>
                    <button type="button" @click="loadStorage()" class="text-xs text-gray-500 hover:text-blue-600"><i class="fas fa-rotate"></i> Muat ulang</button>
                </div>
                <template x-if="storage">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-sm">
                        <div>
                            <div class="flex justify-between text-xs text-gray-500 dark:text-gray-400 mb-1">
                                <span>Kuota CCTV</span><span><span x-text="bytes(storage.usedBytes)"></span> / <span x-text="bytes(storage.maxBytes)"></span></span>
                            </div>
                            <div class="h-2 rounded-full bg-gray-100 dark:bg-gray-700 overflow-hidden">
                                <div class="h-full rounded-full" :class="storagePct() > 90 ? 'bg-red-500' : (storagePct() > 75 ? 'bg-amber-500' : 'bg-blue-600')" :style="'width:' + storagePct() + '%'"></div>
                            </div>
                        </div>
                        <div x-show="storage.diskTotal">
                            <div class="flex justify-between text-xs text-gray-500 dark:text-gray-400 mb-1">
                                <span>Disk server</span><span>sisa <span x-text="bytes(storage.diskAvailable)"></span> dari <span x-text="bytes(storage.diskTotal)"></span></span>
                            </div>
                            <div class="h-2 rounded-full bg-gray-100 dark:bg-gray-700 overflow-hidden">
                                <div class="h-full rounded-full bg-emerald-500" :style="'width:' + diskPct() + '%'"></div>
                            </div>
                        </div>
                        <div class="text-xs text-gray-600 dark:text-gray-300 space-y-1">
                            <div>Mode rekam: <b x-text="recordingModeLabel(storage.recordingMode)"></b></div>
                            <div>Retensi: <b x-text="storage.retentionDays + ' hari'"></b></div>
                        </div>
                        <div class="text-xs text-gray-600 dark:text-gray-300 space-y-1">
                            <div x-show="info && info.diskUsageBytes">Rekaman kamera ini: <b x-text="bytes(info && info.diskUsageBytes)"></b></div>
                            <template x-if="can.settings && info && info.hasRecording">
                                <button type="button" @click="confirmDelete = true" class="text-red-600 hover:underline"><i class="fas fa-trash"></i> Hapus rekaman tanggal ini</button>
                            </template>
                        </div>
                    </div>
                </template>
                <p x-show="!storage" class="text-xs text-gray-400">Info penyimpanan belum tersedia.</p>
            </div>
        </div>

        {{-- Kolom kanan: daftar event --}}
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm min-w-0 lg:sticky lg:top-4">
            <div class="p-4 border-b border-gray-100 dark:border-gray-700 flex items-center justify-between gap-2">
                <h3 class="text-sm font-semibold text-gray-700 dark:text-gray-200"><i class="fas fa-bell text-amber-500"></i> Event (<span x-text="filteredEvents.length"></span>)</h3>
                <select x-model="eventFilter" class="min-w-0 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-100 rounded-lg px-2 py-1 text-xs">
                    <option value="all">Semua</option>
                    <option value="human">Orang</option>
                    <option value="vehicle">Kendaraan</option>
                    <option value="pet">Hewan</option>
                    <option value="motion">Gerakan</option>
                    <option value="sound">Suara</option>
                    <option value="face">Wajah</option>
                </select>
            </div>
            <div class="max-h-[70vh] overflow-y-auto divide-y divide-gray-100 dark:divide-gray-700">
                <template x-for="e in filteredEvents" :key="e.id">
                    <div class="flex gap-3 p-3 hover:bg-gray-50 dark:hover:bg-gray-700/50 cursor-pointer" @click="playEvent(e)">
                        <div class="relative w-24 shrink-0 aspect-video rounded overflow-hidden bg-gray-200 dark:bg-gray-900">
                            <img :src="eventSnapshot(e)" loading="lazy" class="w-full h-full object-cover" alt="" @click.stop="snapshotModal = e" onerror="this.style.visibility='hidden'">
                            <span class="absolute top-1 left-1 w-5 h-5 rounded-full flex items-center justify-center text-white text-[10px]" :style="'background:' + kind(e).color"><i class="fas" :class="kind(e).icon"></i></span>
                        </div>
                        <div class="min-w-0 flex-1">
                            <div class="text-sm font-medium text-gray-800 dark:text-gray-100 truncate" x-text="e.typeDescription || kind(e).label"></div>
                            <div class="text-xs text-gray-500 dark:text-gray-400 font-mono" x-text="eventTime(e)"></div>
                            <div class="flex items-center gap-2 mt-1">
                                <span x-show="e.score != null" class="text-[10px] px-1.5 py-0.5 rounded bg-emerald-50 dark:bg-emerald-900/40 text-emerald-700 dark:text-emerald-300" x-text="Math.round((e.score || 0) * (e.score > 1 ? 1 : 100)) + '%'"></span>
                                <span x-show="e.isOngoing" class="text-[10px] px-1.5 py-0.5 rounded bg-red-50 dark:bg-red-900/40 text-red-600 dark:text-red-300">berlangsung</span>
                                <button type="button" x-show="can.settings" @click.stop="deleteEvent(e)" class="ml-auto text-xs text-gray-400 hover:text-red-600" title="Hapus event"><i class="fas fa-trash"></i></button>
                            </div>
                        </div>
                    </div>
                </template>
                <div x-show="!filteredEvents.length" class="p-6 text-center text-sm text-gray-400">
                    <i class="fas fa-bell-slash text-2xl mb-2 block"></i> Tidak ada event pada tanggal ini
                </div>
            </div>
        </div>
    </div>

    {{-- Snapshot besar --}}
    <div x-show="snapshotModal" x-cloak class="fixed inset-0 z-[9999] flex items-center justify-center p-4" style="background:rgba(0,0,0,.7)" @click.self="snapshotModal = null" @keydown.escape.window="snapshotModal = null">
        <div class="bg-black rounded-xl overflow-hidden max-w-4xl w-full">
            <template x-if="snapshotModal">
                <div>
                    <img :src="eventSnapshot(snapshotModal)" class="w-full max-h-[75vh] object-contain" alt="Snapshot">
                    <div class="flex items-center justify-between p-3 text-white text-sm">
                        <span x-text="kind(snapshotModal).label + ' · ' + eventTime(snapshotModal)"></span>
                        <div class="flex gap-2">
                            <button type="button" @click="playEvent(snapshotModal); snapshotModal = null" class="px-3 py-1.5 rounded-lg text-white text-xs" style="background:#1d4ed8"><i class="fas fa-play"></i> Putar di rekaman</button>
                            <button type="button" @click="snapshotModal = null" class="px-3 py-1.5 rounded-lg border border-gray-500 text-xs">Tutup</button>
                        </div>
                    </div>
                </div>
            </template>
        </div>
    </div>

    {{-- Konfirmasi hapus rekaman --}}
    <div x-show="confirmDelete" x-cloak class="fixed inset-0 z-[9999] flex items-center justify-center p-4" style="background:rgba(0,0,0,.4)" @click.self="confirmDelete = false">
        <div class="bg-white dark:bg-gray-800 rounded-xl shadow-xl max-w-md w-full p-5">
            <h3 class="text-lg font-semibold text-gray-800 dark:text-gray-100"><i class="fas fa-triangle-exclamation text-red-600"></i> Hapus rekaman</h3>
            <p class="text-sm text-gray-600 dark:text-gray-300 mt-2">Semua rekaman kamera <b x-text="camera ? camera.name : ''"></b> pada tanggal <b x-text="date"></b> akan dihapus permanen.</p>
            <div class="flex justify-end gap-2 mt-5">
                <button type="button" @click="confirmDelete = false" class="px-4 py-2 rounded-lg text-sm border border-gray-300 dark:border-gray-600 text-gray-600 dark:text-gray-300">Batal</button>
                <button type="button" @click="deleteDay()" class="px-4 py-2 rounded-lg text-sm text-white bg-red-600 hover:bg-red-700"><i class="fas fa-trash"></i> Hapus</button>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script src="{{ asset('js/cctv/playback.js') }}?v={{ file_exists(public_path('js/cctv/playback.js')) ? filemtime(public_path('js/cctv/playback.js')) : 1 }}"></script>
@endpush
