@extends('layouts.app')

@section('title', 'Pengaturan CCTV')

@section('content')
@include('cctv._bootstrap')
<div class="space-y-6" x-data="cctvSettings()" x-init="start()">

    {{-- Header --}}
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Pengaturan CCTV</h1>
            <p class="text-sm text-gray-500 mt-1">Rekaman, storage &amp; retensi, notifikasi, kesehatan server dan audit log mesin CCTV</p>
        </div>
        <button type="button" @click="loadAll()" class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-sm font-medium border border-gray-300 text-gray-700 bg-white hover:bg-gray-50">
            <i class="fas fa-rotate" :class="loading && 'fa-spin'"></i> Muat Ulang
        </button>
    </div>

    @include('cctv._nav')

    <div x-show="!canSave" class="rounded-xl border border-gray-200 bg-gray-50 p-3 text-sm text-gray-600 flex items-center gap-2">
        <i class="fas fa-lock text-gray-400"></i> Anda hanya dapat melihat pengaturan. Penyimpanan hanya untuk role CCTV <b>admin</b> (permission Edit "Pengaturan CCTV").
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-3 gap-6 items-start">
        <div class="xl:col-span-2 space-y-6">

            {{-- Rekaman & storage --}}
            <fieldset :disabled="!canSave || !loadedSettings" class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden disabled:opacity-70">
                <div class="px-5 py-3 border-b border-gray-100 flex items-center gap-2">
                    <span class="w-8 h-8 rounded-lg bg-blue-50 text-blue-600 flex items-center justify-center"><i class="fas fa-hard-drive text-sm"></i></span>
                    <h2 class="text-sm font-semibold text-gray-700">Rekaman &amp; Storage</h2>
                </div>
                <div class="p-5 grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div class="min-w-0">
                        <label class="block text-xs font-semibold text-gray-600 mb-1">Retensi rekaman (hari)</label>
                        <input type="number" min="1" x-model.number="form.retentionDays" class="w-full min-w-0 px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                        <p class="text-[11px] text-gray-400 mt-1">Rekaman lebih lama dari ini dihapus otomatis.</p>
                    </div>
                    <div class="min-w-0">
                        <label class="block text-xs font-semibold text-gray-600 mb-1">Durasi segmen (detik)</label>
                        <input type="number" min="2" max="15" x-model.number="form.segmentDuration" class="w-full min-w-0 px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                    </div>
                    <div class="min-w-0">
                        <label class="block text-xs font-semibold text-gray-600 mb-1">Pra-gerakan (detik)</label>
                        <input type="number" min="0" max="60" x-model.number="form.preMotionSeconds" class="w-full min-w-0 px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                    </div>
                    <div class="min-w-0">
                        <label class="block text-xs font-semibold text-gray-600 mb-1">Pasca-gerakan (detik)</label>
                        <input type="number" min="0" max="60" x-model.number="form.postMotionSeconds" class="w-full min-w-0 px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                    </div>
                    <div class="min-w-0">
                        <label class="block text-xs font-semibold text-gray-600 mb-1">Kuota storage maksimum (GB)</label>
                        <input type="number" min="1" x-model.number="form.maxStorageGb" class="w-full min-w-0 px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                        <p class="text-[11px] text-gray-400 mt-1">Bila penuh, rekaman tertua dipangkas otomatis.</p>
                    </div>
                    <div class="min-w-0">
                        <label class="block text-xs font-semibold text-gray-600 mb-1">Mode rekaman default</label>
                        <select x-model="form.recordingMode" class="w-full min-w-0 px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                            <option value="continuous">Terus-menerus (24 jam)</option>
                            <option value="event">Hanya saat event / gerakan</option>
                        </select>
                    </div>
                    <div class="min-w-0 md:col-span-2">
                        <label class="block text-xs font-semibold text-gray-600 mb-1">Folder storage kustom (opsional)</label>
                        <div class="flex gap-2">
                            <input type="text" x-model="form.customStorageDir" placeholder="Kosong = storage bawaan (volume cctv_storage)" class="w-full min-w-0 px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                            <button type="button" @click="openFolders(form.customStorageDir || '/')" class="shrink-0 px-3 py-2 rounded-lg border border-gray-300 text-sm text-gray-700 bg-white hover:bg-gray-50"><i class="fas fa-folder-open"></i> Pilih</button>
                        </div>
                        <p class="text-[11px] text-amber-600 mt-1"><i class="fas fa-circle-info"></i> Mengganti folder akan me-restart semua stream. Path ada di dalam container mesin.</p>
                        {{-- Pemilih folder --}}
                        <div x-show="folders.open" x-cloak class="mt-2 border border-gray-200 rounded-lg overflow-hidden">
                            <div class="px-3 py-2 bg-gray-50 flex items-center justify-between gap-2 text-xs">
                                <span class="font-mono truncate" x-text="folders.path"></span>
                                <div class="flex items-center gap-2 shrink-0">
                                    <button type="button" @click="openFolders(parentPath(folders.path))" class="text-gray-600 hover:text-gray-800"><i class="fas fa-arrow-up"></i> Naik</button>
                                    <button type="button" @click="form.customStorageDir = folders.path; folders.open = false" class="font-semibold text-blue-600">Pakai folder ini</button>
                                    <button type="button" @click="folders.open = false" class="text-gray-400 hover:text-gray-600"><i class="fas fa-xmark"></i></button>
                                </div>
                            </div>
                            <div class="max-h-48 overflow-y-auto divide-y divide-gray-100">
                                <template x-for="f in folders.items" :key="f.path">
                                    <button type="button" @click="openFolders(f.path)" class="w-full text-left px-3 py-1.5 text-sm hover:bg-blue-50 flex items-center gap-2"><i class="fas fa-folder text-amber-500"></i> <span x-text="f.name"></span></button>
                                </template>
                                <p x-show="!folders.items.length" class="px-3 py-3 text-xs text-gray-400" x-text="folders.loading ? 'Memuat...' : 'Tidak ada sub-folder.'"></p>
                            </div>
                        </div>
                    </div>
                    <label class="md:col-span-2 flex items-center justify-between gap-3 border border-gray-200 rounded-lg p-3 cursor-pointer">
                        <span>
                            <span class="block text-sm font-medium text-gray-700">Rekam audio</span>
                            <span class="block text-xs text-gray-400">Sertakan audio kamera pada rekaman (bila kamera mendukung).</span>
                        </span>
                        <input type="checkbox" x-model="form.enableAudioRecording" class="w-5 h-5 rounded text-blue-600 border-gray-300">
                    </label>
                </div>

                {{-- Telegram --}}
                <div class="px-5 py-3 border-t border-b border-gray-100 flex items-center gap-2 bg-gray-50/50">
                    <span class="w-8 h-8 rounded-lg bg-sky-50 text-sky-600 flex items-center justify-center"><i class="fab fa-telegram text-sm"></i></span>
                    <h2 class="text-sm font-semibold text-gray-700">Notifikasi Telegram</h2>
                </div>
                <div class="p-5 grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div class="min-w-0">
                        <label class="block text-xs font-semibold text-gray-600 mb-1">Bot token</label>
                        <input type="password" x-model="form.telegramBotToken" autocomplete="new-password" placeholder="1234567890:ABCdef..." class="w-full min-w-0 px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                    </div>
                    <div class="min-w-0">
                        <label class="block text-xs font-semibold text-gray-600 mb-1">Chat ID</label>
                        <input type="text" x-model="form.telegramChatId" placeholder="-100123456789" class="w-full min-w-0 px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                    </div>
                </div>

                <div class="px-5 py-3 border-t border-gray-100 flex items-center justify-end gap-2" x-show="canSave">
                    <button type="button" @click="save()" :disabled="saving" class="inline-flex items-center gap-2 px-5 py-2 rounded-xl text-sm font-semibold text-white disabled:opacity-60" style="background:#1d4ed8">
                        <i class="fas" :class="saving ? 'fa-spinner fa-spin' : 'fa-floppy-disk'"></i> <span x-text="saving ? 'Menyimpan...' : 'Simpan Pengaturan'"></span>
                    </button>
                </div>
            </fieldset>

            {{-- Kapasitas storage --}}
            <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
                <div class="px-5 py-3 border-b border-gray-100 flex items-center gap-2">
                    <span class="w-8 h-8 rounded-lg bg-indigo-50 text-indigo-600 flex items-center justify-center"><i class="fas fa-database text-sm"></i></span>
                    <h2 class="text-sm font-semibold text-gray-700">Kapasitas &amp; Pembersihan Storage</h2>
                </div>
                <div class="p-5 space-y-4">
                    <div>
                        <div class="flex justify-between text-xs font-semibold text-gray-600">
                            <span>Terpakai</span>
                            <span x-text="storage.usedBytes != null ? (bytes(storage.usedBytes) + ' / ' + bytes(storage.maxBytes)) : '-'"></span>
                        </div>
                        <div class="w-full bg-gray-100 h-3 rounded-full overflow-hidden mt-1.5">
                            <div class="h-full rounded-full transition-all" :class="storagePct() > 90 ? 'bg-red-500' : (storagePct() > 70 ? 'bg-amber-500' : 'bg-green-500')" :style="'width:' + Math.min(100, storagePct()) + '%'"></div>
                        </div>
                        <div class="flex justify-between text-[11px] text-gray-400 mt-1">
                            <span x-text="storagePct().toFixed(1) + '% terpakai'"></span>
                            <span x-show="storage.diskTotal" x-text="'Disk server: ' + bytes(storage.diskAvailable) + ' bebas dari ' + bytes(storage.diskTotal)"></span>
                        </div>
                    </div>
                    <template x-if="canSave">
                        <div class="space-y-4">
                            <div class="flex flex-wrap items-center justify-between gap-3 border-t border-gray-100 pt-4">
                                <div>
                                    <p class="text-sm font-medium text-gray-700">Bersihkan sekarang</p>
                                    <p class="text-xs text-gray-400">Jalankan pembersihan retensi &amp; kuota (otomatis tiap 30 menit).</p>
                                </div>
                                <button type="button" @click="cleanup()" :disabled="busy.cleanup" class="inline-flex items-center gap-2 px-4 py-2 rounded-lg border border-gray-300 text-sm text-gray-700 bg-white hover:bg-gray-50 disabled:opacity-60">
                                    <i class="fas" :class="busy.cleanup ? 'fa-spinner fa-spin' : 'fa-broom'"></i> Jalankan Pembersihan
                                </button>
                            </div>
                            <div class="rounded-lg border border-red-100 bg-red-50/50 p-4 space-y-3">
                                <p class="text-sm font-semibold text-red-700"><i class="fas fa-triangle-exclamation"></i> Hapus rekaman kamera</p>
                                <p class="text-xs text-red-600/80">Rekaman yang dihapus tidak dapat dikembalikan.</p>
                                <div class="flex flex-wrap items-center gap-2">
                                    <select x-model="delCamera" class="min-w-0 w-full sm:w-64 px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white">
                                        <option value="">— Pilih kamera —</option>
                                        <template x-for="c in cameras" :key="c.id">
                                            <option :value="c.id" x-text="c.name + (c.site ? ' · ' + c.site : '')"></option>
                                        </template>
                                    </select>
                                    <button type="button" @click="deleteRecordings('today')" :disabled="!delCamera" class="px-3 py-2 rounded-lg bg-red-600 text-white text-sm font-medium disabled:opacity-50"><i class="fas fa-trash"></i> Hapus Hari Ini</button>
                                    <button type="button" @click="deleteRecordings('all')" :disabled="!delCamera" class="px-3 py-2 rounded-lg bg-red-700 text-white text-sm font-medium disabled:opacity-50"><i class="fas fa-trash-can"></i> Hapus Semua</button>
                                </div>
                            </div>
                        </div>
                    </template>
                </div>
            </div>

            {{-- Audit log --}}
            <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden" x-show="isAdmin">
                <div class="px-5 py-3 border-b border-gray-100 flex flex-wrap items-center justify-between gap-2">
                    <h2 class="text-sm font-semibold text-gray-700 flex items-center gap-2"><i class="fas fa-shield-halved text-blue-600"></i> Audit Log Mesin</h2>
                    <div class="flex items-center gap-2">
                        <a :href="auditExportUrl()" target="_blank" class="px-3 py-1.5 rounded-lg border border-gray-300 text-xs text-gray-700 bg-white hover:bg-gray-50"><i class="fas fa-download"></i> Ekspor JSON</a>
                        <button type="button" @click="clearAudit()" class="px-3 py-1.5 rounded-lg border border-red-200 text-xs text-red-600 bg-white hover:bg-red-50"><i class="fas fa-eraser"></i> Kosongkan</button>
                    </div>
                </div>
                <div class="px-5 py-3 grid grid-cols-1 sm:grid-cols-4 gap-2 border-b border-gray-100">
                    <input type="text" x-model="audit.actor" @keydown.enter.prevent="loadAudit()" placeholder="Pengguna" class="w-full min-w-0 px-3 py-2 border border-gray-300 rounded-lg text-sm">
                    <input type="text" x-model="audit.action" @keydown.enter.prevent="loadAudit()" placeholder="Aksi (mis. camera.update)" class="w-full min-w-0 px-3 py-2 border border-gray-300 rounded-lg text-sm">
                    <select x-model="audit.outcome" class="w-full min-w-0 px-3 py-2 border border-gray-300 rounded-lg text-sm">
                        <option value="all">Semua hasil</option>
                        <option value="success">Berhasil</option>
                        <option value="failure">Gagal</option>
                        <option value="warning">Peringatan</option>
                    </select>
                    <button type="button" @click="loadAudit()" class="w-full px-3 py-2 rounded-lg text-sm font-medium text-white" style="background:#1d4ed8"><i class="fas fa-magnifying-glass"></i> Cari</button>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="bg-gray-50 text-xs text-gray-500 uppercase">
                            <tr>
                                <th class="px-4 py-2.5 text-left">Waktu</th>
                                <th class="px-4 py-2.5 text-left">Pengguna</th>
                                <th class="px-4 py-2.5 text-left">Aksi</th>
                                <th class="px-4 py-2.5 text-left">Target</th>
                                <th class="px-4 py-2.5 text-left">Hasil</th>
                                <th class="px-4 py-2.5 text-left">IP</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            <template x-for="r in audit.items" :key="r.id">
                                <tr class="hover:bg-gray-50 align-top">
                                    <td class="px-4 py-2 whitespace-nowrap text-xs text-gray-600" x-text="fmt.dateTime(r.ts)"></td>
                                    <td class="px-4 py-2"><span class="font-medium text-gray-800" x-text="(r.actor && r.actor.username) || '-'"></span> <span class="text-[11px] text-gray-400" x-text="(r.actor && r.actor.role) || ''"></span></td>
                                    <td class="px-4 py-2 font-mono text-xs text-gray-700" x-text="r.action"></td>
                                    <td class="px-4 py-2 text-xs text-gray-600" x-text="r.target ? ((r.target.label || r.target.id || '') + ' (' + r.target.type + ')') : '-'"></td>
                                    <td class="px-4 py-2"><span class="px-2 py-0.5 rounded-full text-[11px] font-semibold" :class="r.outcome === 'success' ? 'bg-green-100 text-green-700' : (r.outcome === 'warning' ? 'bg-amber-100 text-amber-700' : 'bg-red-100 text-red-700')" x-text="outcomeLabel(r.outcome)"></span></td>
                                    <td class="px-4 py-2 text-xs text-gray-400 font-mono" x-text="r.ip || '-'"></td>
                                </tr>
                            </template>
                            <tr x-show="!audit.items.length">
                                <td colspan="6" class="px-4 py-8 text-center text-sm text-gray-400" x-text="audit.loading ? 'Memuat audit...' : (audit.error || 'Belum ada catatan audit.')"></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div class="px-5 py-3 border-t border-gray-100 flex justify-center" x-show="audit.nextCursor">
                    <button type="button" @click="loadAudit(true)" :disabled="audit.loading" class="px-4 py-1.5 rounded-lg border border-gray-300 text-xs text-gray-700 bg-white hover:bg-gray-50">Muat lebih banyak</button>
                </div>
            </div>
        </div>

        {{-- Kolom kanan: koneksi & kesehatan --}}
        <div class="space-y-6">
            <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
                <div class="px-5 py-3 border-b border-gray-100 flex items-center gap-2">
                    <i class="fas fa-plug text-blue-600"></i>
                    <h2 class="text-sm font-semibold text-gray-700">Info Koneksi</h2>
                </div>
                <dl class="p-5 space-y-2.5 text-sm">
                    <div class="flex justify-between gap-3"><dt class="text-gray-500">Status</dt><dd class="font-semibold" :class="online ? 'text-green-700' : 'text-red-600'" x-text="online ? 'Terhubung' : 'Tidak terhubung'"></dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-gray-500">Fitur CCTV</dt><dd class="font-medium text-gray-800">{{ $cctvConfig['enabled'] ? 'Aktif' : 'Nonaktif' }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-gray-500">Rahasia SSO</dt><dd class="font-medium {{ $cctvConfig['secret_set'] ? 'text-green-700' : 'text-red-600' }}">{{ $cctvConfig['secret_set'] ? 'Terpasang' : 'Belum diatur' }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-gray-500">URL internal</dt><dd class="font-mono text-xs text-gray-700 truncate">{{ $cctvConfig['internal_url'] }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-gray-500">Jalur browser</dt><dd class="font-mono text-xs text-gray-700">{{ $cctvConfig['public_path'] }}/api</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-gray-500">Masa token</dt><dd class="text-gray-700">{{ intdiv($cctvConfig['token_ttl'], 3600) }} jam</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-gray-500">Role CCTV Anda</dt><dd class="font-semibold text-gray-800" x-text="role"></dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-gray-500">Token berlaku s/d</dt><dd class="text-xs text-gray-700" x-text="tokenExp()"></dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-gray-500">FFmpeg</dt><dd class="text-xs text-gray-700 truncate" :title="system.ffmpeg && system.ffmpeg.version" x-text="system.ffmpeg ? (system.ffmpeg.ok ? 'OK' : 'Gagal') : '-'"></dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-gray-500">FFprobe</dt><dd class="text-xs text-gray-700" x-text="system.ffprobe ? (system.ffprobe.ok ? 'OK' : 'Gagal') : '-'"></dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-gray-500">Profil stream</dt><dd class="text-xs text-gray-700" x-text="system.streamProfile || '-'"></dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-gray-500">Stream aktif</dt><dd class="text-xs text-gray-700" x-text="Array.isArray(system.activeStreams) ? system.activeStreams.length : '-'"></dd></div>
                    @php $rtc = $rtcStatus ?? \App\Http\Controllers\CctvController::rtcStatus(); @endphp
                    <div class="flex justify-between gap-3"><dt class="text-gray-500">WebRTC (go2rtc)</dt><dd class="text-xs font-semibold {{ $rtc['online'] ? 'text-green-700' : ($rtc['active'] ? 'text-red-600' : 'text-gray-500') }}" title="{{ $rtc['message'] ?? '' }}">{{ $rtc['online'] ? 'Online · ' . ($rtc['streams'] ?? 0) . ' stream' : ($rtc['active'] ? 'Offline' : 'Tidak aktif') }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-gray-500">Jalur WebRTC</dt><dd class="font-mono text-xs text-gray-700">{{ $cctvConfig['rtc_path'] ?? '-' }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-gray-500">Folder storage</dt><dd class="font-mono text-[11px] text-gray-700 truncate" x-text="system.storageDir || '-'"></dd></div>
                </dl>
            </div>

            {{-- Kesehatan & self-heal --}}
            <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
                <div class="px-5 py-3 border-b border-gray-100 flex items-center justify-between gap-2">
                    <h2 class="text-sm font-semibold text-gray-700 flex items-center gap-2"><i class="fas fa-heart-pulse text-rose-500"></i> Kesehatan &amp; Self-Heal</h2>
                    <button type="button" @click="loadHealth()" class="text-xs text-gray-500 hover:text-gray-700"><i class="fas fa-rotate"></i></button>
                </div>
                <div class="p-5 space-y-3 text-sm">
                    <div class="grid grid-cols-2 gap-3">
                        <div class="rounded-lg bg-gray-50 p-3"><p class="text-[11px] text-gray-500">CPU</p><p class="font-bold text-gray-800" x-text="storage.cpuUsage != null ? storage.cpuUsage + '%' : '-'"></p></div>
                        <div class="rounded-lg bg-gray-50 p-3"><p class="text-[11px] text-gray-500">RAM</p><p class="font-bold text-gray-800" x-text="storage.ramUsage != null ? storage.ramUsage + '%' : '-'"></p></div>
                    </div>
                    <template x-if="heal">
                        <div class="space-y-2">
                            <div class="flex justify-between"><span class="text-gray-500">Berjalan sejak</span><span class="text-xs text-gray-700" x-text="fmt.dateTime(heal.mulaiSejak)"></span></div>
                            <div class="flex justify-between"><span class="text-gray-500">Cek terakhir</span><span class="text-xs text-gray-700" x-text="fmt.ago(heal.cekTerakhir)"></span></div>
                            <div class="flex justify-between"><span class="text-gray-500">Lag event-loop p95</span><span class="text-xs font-semibold" :class="(heal.lagP95Ms || 0) > 200 ? 'text-red-600' : 'text-gray-700'" x-text="heal.lagP95Ms != null ? heal.lagP95Ms + ' ms' : '-'"></span></div>
                            <div class="flex justify-between"><span class="text-gray-500">Segmen rekaman</span><span class="text-xs text-gray-700" x-text="heal.jumlahSegmen != null ? Number(heal.jumlahSegmen).toLocaleString('id-ID') : '-'"></span></div>
                            <div class="flex justify-between"><span class="text-gray-500">Ukuran / kuota</span><span class="text-xs text-gray-700" x-text="(heal.byteRekaman != null ? bytes(heal.byteRekaman) : '-') + ' / ' + (heal.kuotaByte != null ? bytes(heal.kuotaByte) : '-')"></span></div>
                            <div class="flex justify-between"><span class="text-gray-500">Sesi dipulihkan</span><span class="text-xs text-gray-700" x-text="heal.totalSesiDipulihkan || 0"></span></div>
                            <div class="flex justify-between"><span class="text-gray-500">Segmen dipangkas</span><span class="text-xs text-gray-700" x-text="heal.totalSegmenDipangkas || 0"></span></div>
                            <div class="pt-2 border-t border-gray-100">
                                <p class="text-[11px] font-semibold text-gray-500 uppercase mb-1">Tindakan terakhir</p>
                                <div class="max-h-56 overflow-y-auto space-y-1.5">
                                    <template x-for="(t, i) in (heal.tindakanTerakhir || []).slice(0, 20)" :key="i">
                                        <div class="text-xs rounded-md bg-gray-50 px-2 py-1.5">
                                            <p class="font-medium text-gray-700" x-text="t.tindakan"></p>
                                            <p class="text-[11px] text-gray-400" x-text="fmt.dateTime(t.waktu) + (t.id ? ' · ' + t.id : '')"></p>
                                        </div>
                                    </template>
                                    <p x-show="!(heal.tindakanTerakhir || []).length" class="text-xs text-gray-400">Belum ada tindakan pemulihan.</p>
                                </div>
                            </div>
                        </div>
                    </template>
                    <p x-show="!heal" class="text-xs text-gray-400" x-text="healError || 'Memuat status self-heal...'"></p>
                </div>
            </div>

            {{-- Disk --}}
            <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden" x-show="isAdmin && disks.length">
                <div class="px-5 py-3 border-b border-gray-100 flex items-center gap-2">
                    <i class="fas fa-hard-drive text-gray-500"></i>
                    <h2 class="text-sm font-semibold text-gray-700">Disk Server</h2>
                </div>
                <div class="p-4 space-y-3">
                    <template x-for="d in disks" :key="d.mountPoint">
                        <div>
                            <div class="flex justify-between text-xs"><span class="font-mono text-gray-700 truncate" x-text="d.mountPoint"></span><span class="text-gray-500" x-text="d.used + ' / ' + d.size"></span></div>
                            <div class="w-full bg-gray-100 h-1.5 rounded-full overflow-hidden mt-1"><div class="h-full rounded-full" :class="parseInt(d.usePercentage) > 90 ? 'bg-red-500' : 'bg-blue-500'" :style="'width:' + (parseInt(d.usePercentage) || 0) + '%'"></div></div>
                            <p class="text-[11px] text-gray-400 mt-0.5" x-text="(d.formatType || '') + (d.isReadOnly ? ' · read-only' : '') + ' · bebas ' + d.avail"></p>
                        </div>
                    </template>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
function cctvSettings() {
    const fmt = (window.CctvApi && CctvApi.fmt) || {};
    const SAVE_URL = @json(route('cctv.settings.update'));
    const DEFAULTS = { retentionDays: 7, maxStorageGb: 5, telegramBotToken: '', telegramChatId: '', recordingMode: 'continuous',
                       preMotionSeconds: 15, postMotionSeconds: 15, segmentDuration: 5, enableAudioRecording: false, customStorageDir: '' };

    return {
        fmt,
        role: (window.CCTV && CCTV.role) || 'guest',
        canSave: !!(window.CCTV && CCTV.can && CCTV.can.settings),
        isAdmin: (window.CCTV && CCTV.role) === 'admin',
        online: !!(window.CCTV && CCTV.online),
        loading: false,
        loadedSettings: false,
        saving: false,
        raw: {},
        form: Object.assign({}, DEFAULTS),
        storage: {},
        system: {},
        heal: null,
        healError: '',
        disks: [],
        cameras: [],
        delCamera: '',
        busy: { cleanup: false },
        folders: { open: false, path: '/', items: [], loading: false },
        audit: { items: [], nextCursor: null, actor: '', action: '', outcome: 'all', loading: false, error: '' },

        start() {
            if (!window.CctvApi || !CCTV.enabled) return;
            CctvApi.on('online', () => { this.online = true; });
            CctvApi.on('offline', () => { this.online = false; });
            this.loadAll();
            setInterval(() => this.loadStorage(), 10000);
            setInterval(() => this.loadHealth(), 30000);
        },

        loadAll() {
            this.loading = true;
            const jobs = [this.loadSettings(), this.loadStorage(), this.loadSystem(), this.loadHealth()];
            if (this.canSave) jobs.push(this.loadCameras());
            if (this.isAdmin) { jobs.push(this.loadAudit()); jobs.push(this.loadDisks()); }
            return Promise.allSettled(jobs).then(() => { this.loading = false; });
        },

        async loadSettings() {
            try {
                const d = (await CctvApi.get('/events/settings', null, { silent: true })) || {};
                this.raw = d;
                const f = Object.assign({}, DEFAULTS);
                Object.keys(DEFAULTS).forEach((k) => { if (d[k] !== undefined && d[k] !== null && d[k] !== '') f[k] = d[k]; });
                f.enableAudioRecording = !!d.enableAudioRecording;
                this.form = f;
                this.loadedSettings = true;
                this.online = true;
            } catch (e) { /* banner */ }
        },
        async loadStorage() {
            try { this.storage = (await CctvApi.get('/events/storage-status', null, { silent: true })) || {}; } catch (e) { /* abaikan */ }
        },
        async loadSystem() {
            try { this.system = (await CctvApi.get('/system/status', null, { silent: true })) || {}; } catch (e) { /* abaikan */ }
        },
        async loadHealth() {
            if (!this.isAdmin) { this.healError = 'Status self-heal hanya untuk role CCTV admin.'; return; }
            try {
                const d = await CctvApi.get('/system/self-heal', null, { silent: true });
                this.heal = (d && (d.status || d.selfHeal)) || d || null;
                this.healError = '';
            } catch (e) {
                this.heal = null;
                this.healError = e.status === 404 ? 'Mesin belum menyediakan status self-heal.' : ('Gagal memuat status self-heal: ' + e.message);
            }
        },
        async loadDisks() {
            try { const d = await CctvApi.get('/system/disks', null, { silent: true }); this.disks = Array.isArray(d) ? d : []; } catch (e) { this.disks = []; }
        },
        async loadCameras() {
            try {
                const d = await CctvApi.get('/cameras', null, { silent: true });
                this.cameras = (Array.isArray(d) ? d : []).map((c) => ({ id: c.id, name: c.name, site: c.site })).sort((a, b) => String(a.name).localeCompare(String(b.name)));
            } catch (e) { /* abaikan */ }
        },

        async save() {
            if (!this.canSave) return;
            const f = this.form;
            if (!(f.retentionDays >= 1)) return CctvApi.toast('error', 'Retensi minimal 1 hari.');
            if (!(f.maxStorageGb >= 1)) return CctvApi.toast('error', 'Kuota storage minimal 1 GB.');
            if (!(f.segmentDuration >= 2 && f.segmentDuration <= 15)) return CctvApi.toast('error', 'Durasi segmen 2–15 detik.');
            const changedDir = String(f.customStorageDir || '') !== String(this.raw.customStorageDir || '');
            if (changedDir && !confirm('Folder storage berubah. Semua stream akan di-restart. Lanjutkan?')) return;

            this.saving = true;
            try {
                const payload = Object.assign({}, this.raw, f, {
                    retentionDays: Number(f.retentionDays), maxStorageGb: Number(f.maxStorageGb),
                    preMotionSeconds: Number(f.preMotionSeconds), postMotionSeconds: Number(f.postMotionSeconds),
                    segmentDuration: Number(f.segmentDuration), enableAudioRecording: !!f.enableAudioRecording,
                });
                const res = await CctvApi.billing('PUT', SAVE_URL, { settings: payload });
                CctvApi.toast('success', res.message || 'Pengaturan CCTV disimpan.');
                await Promise.allSettled([this.loadSettings(), this.loadStorage()]);
            } catch (e) {
                CctvApi.toast('error', e.message || 'Gagal menyimpan pengaturan.');
            } finally {
                this.saving = false;
            }
        },

        async cleanup() {
            if (!confirm('Jalankan pembersihan storage sekarang? Rekaman di luar retensi/kuota akan dihapus.')) return;
            this.busy.cleanup = true;
            try {
                await CctvApi.post('/events/cleanup');
                CctvApi.toast('success', 'Pembersihan storage selesai.');
                this.loadStorage();
            } catch (e) { /* toast oleh client */ } finally { this.busy.cleanup = false; }
        },

        async deleteRecordings(scope) {
            const cam = this.cameras.find((c) => c.id === this.delCamera);
            if (!cam) return;
            const id = encodeURIComponent(cam.id);
            if (scope === 'today') {
                if (!confirm('Hapus rekaman HARI INI untuk kamera "' + cam.name + '"?')) return;
                const d = new Date();
                const date = d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
                try {
                    const r = await CctvApi.del('/streams/' + id + '/recordings/today', null, { params: { date } });
                    CctvApi.toast('success', (r && r.deletedCount != null ? r.deletedCount : 0) + ' segmen rekaman hari ini dihapus.');
                    this.loadStorage();
                } catch (e) { /* toast */ }
            } else {
                if (!confirm('Hapus SEMUA rekaman kamera "' + cam.name + '"? Tindakan ini tidak dapat dibatalkan.')) return;
                try {
                    await CctvApi.del('/streams/' + id + '/recordings/all');
                    CctvApi.toast('success', 'Semua rekaman kamera dihapus.');
                    this.loadStorage();
                } catch (e) { /* toast */ }
            }
        },

        async openFolders(path) {
            if (!this.isAdmin) return CctvApi.toast('warning', 'Pemilih folder hanya untuk role CCTV admin.');
            this.folders.open = true;
            this.folders.loading = true;
            this.folders.path = path || '/';
            try {
                const d = await CctvApi.get('/system/folders', { path: this.folders.path }, { silent: true });
                this.folders.items = Array.isArray(d) ? d : [];
            } catch (e) {
                this.folders.items = [];
                CctvApi.toast('error', 'Gagal membaca folder: ' + e.message);
            } finally { this.folders.loading = false; }
        },
        parentPath(p) {
            p = String(p || '/').replace(/\/+$/, '');
            const i = p.lastIndexOf('/');
            return i <= 0 ? '/' : p.slice(0, i);
        },

        async loadAudit(more) {
            if (!this.isAdmin) return;
            this.audit.loading = true;
            try {
                const params = { limit: 50, actor: this.audit.actor, action: this.audit.action };
                if (this.audit.outcome !== 'all') params.outcome = this.audit.outcome;
                if (more && this.audit.nextCursor) params.cursor = this.audit.nextCursor;
                const d = (await CctvApi.get('/audit', params, { silent: true })) || {};
                const items = Array.isArray(d.items) ? d.items : [];
                this.audit.items = more ? this.audit.items.concat(items) : items;
                this.audit.nextCursor = d.nextCursor || null;
                this.audit.error = '';
            } catch (e) {
                this.audit.error = 'Gagal memuat audit: ' + e.message;
            } finally { this.audit.loading = false; }
        },
        async clearAudit() {
            if (!confirm('Kosongkan seluruh audit log mesin CCTV?')) return;
            try { await CctvApi.post('/audit/clear'); CctvApi.toast('success', 'Audit log dikosongkan.'); this.loadAudit(); } catch (e) { /* toast */ }
        },
        auditExportUrl() { return window.CctvApi ? CctvApi.url('/audit/export') : '#'; },
        outcomeLabel(o) { return ({ success: 'Berhasil', failure: 'Gagal', warning: 'Peringatan' })[o] || o || '-'; },

        bytes(v) { return fmt.bytes ? fmt.bytes(v || 0) : v; },
        storagePct() { const s = this.storage || {}; return s.maxBytes ? ((s.usedBytes || 0) / s.maxBytes) * 100 : 0; },
        tokenExp() { return (window.CCTV && CCTV.exp) ? fmt.dateTime(CCTV.exp) : '-'; },
    };
}
</script>
@endpush
