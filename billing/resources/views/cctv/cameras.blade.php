@extends('layouts.app')

@section('title', 'Kamera & Grup CCTV')

@section('content')
@include('cctv._bootstrap')
@php
    $in  = 'w-full min-w-0 border border-gray-300 rounded-lg px-3 py-2 text-sm bg-white text-gray-800 focus:border-blue-500 focus:ring-1 focus:ring-blue-500 disabled:opacity-60';
    $lb  = 'block text-xs font-medium text-gray-600 mb-1';
    $hint = 'text-[11px] text-gray-400 mt-1 leading-relaxed';
    $box = 'rounded-lg border border-gray-200 p-3';
    // Sakelar gaya billing. $model = ekspresi Alpine boolean (bisa ditulis), $disabled = ekspresi Alpine.
    $sw = function (string $model, string $disabled = 'false', string $after = '') {
        $after = $after !== '' ? '; ' . $after : '';
        return '<button type="button" role="switch" :aria-checked="!!(' . $model . ')" :disabled="' . $disabled . '" @click="' . $model . ' = !(' . $model . ')' . $after . '" '
            . ':class="(' . $model . ') ? \'bg-blue-600\' : \'bg-gray-300\'" class="relative inline-flex h-6 w-11 shrink-0 items-center rounded-full transition-colors disabled:opacity-50 disabled:cursor-not-allowed">'
            . '<span :class="(' . $model . ') ? \'translate-x-6\' : \'translate-x-1\'" class="inline-block h-4 w-4 rounded-full bg-white shadow transition-transform"></span></button>';
    };
@endphp
{{-- Kelas yang hanya dipakai dari public/js/cctv/cameras.js (Tailwind tidak memindai public/): bg-red-500 bg-amber-500 bg-green-500 --}}

<div class="space-y-5" x-data="cctvCamerasPage()" x-init="init()">
    @include('cctv._nav')

    {{-- ───── Header ───── --}}
    <div class="flex flex-col md:flex-row md:items-end justify-between gap-3">
        <div class="min-w-0">
            <h1 class="text-2xl font-bold text-gray-800 flex items-center gap-2"><i class="fas fa-video text-blue-600 text-xl"></i> Kamera & Grup</h1>
            <p class="text-sm text-gray-500 mt-1">Daftar lengkap perangkat CCTV terdaftar: koneksi, stream, deteksi pintar, rekaman, dan pengelompokan.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <button type="button" @click="load()" class="inline-flex items-center gap-2 px-3 py-2.5 rounded-xl text-sm font-medium border border-gray-300 text-gray-600 hover:bg-gray-50" title="Muat ulang">
                <i class="fas fa-rotate" :class="loading && 'fa-spin'"></i>
            </button>
            <button type="button" @click="probeAll()" :disabled="probingAll || !cameras.length" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl text-sm font-medium border border-gray-300 text-gray-700 hover:bg-gray-50 disabled:opacity-50">
                <i class="fas fa-satellite-dish" :class="probingAll && 'fa-beat-fade'"></i> <span x-text="probingAll ? 'Memeriksa…' : 'Cek Koneksi'"></span>
            </button>
            <template x-if="canEdit">
                <div class="flex flex-wrap gap-2">
                    <button type="button" @click="openGroups()" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl text-sm font-medium border border-gray-300 text-gray-700 hover:bg-gray-50">
                        <i class="fas fa-layer-group"></i> Grup Kamera
                    </button>
                    <button type="button" @click="openWizard()" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl text-sm font-medium border border-blue-200 text-blue-700 bg-blue-50 hover:bg-blue-100">
                        <i class="fas fa-hard-drive"></i> Tambah NVR/DVR
                    </button>
                    <button type="button" @click="openCreate()" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl text-sm font-medium text-white" style="background:#1d4ed8">
                        <i class="fas fa-plus"></i> Tambah Kamera
                    </button>
                </div>
            </template>
        </div>
    </div>

    {{-- ───── Ringkasan ───── --}}
    <div class="grid grid-cols-2 lg:grid-cols-5 gap-3">
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
            <p class="text-xs text-gray-500">Total kamera</p>
            <p class="text-2xl font-bold text-gray-800 mt-1 tabular-nums" x-text="summary.total">0</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
            <p class="text-xs text-gray-500 flex items-center gap-1.5"><span class="w-2 h-2 rounded-full bg-green-500"></span> Online</p>
            <p class="text-2xl font-bold text-green-600 mt-1 tabular-nums" x-text="summary.online">0</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
            <p class="text-xs text-gray-500 flex items-center gap-1.5"><span class="w-2 h-2 rounded-full bg-red-500"></span> Offline</p>
            <p class="text-2xl font-bold text-red-600 mt-1 tabular-nums" x-text="summary.offline">0</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
            <p class="text-xs text-gray-500 flex items-center gap-1.5"><span class="w-2 h-2 rounded-full bg-gray-400"></span> Nonaktif</p>
            <p class="text-2xl font-bold text-gray-500 mt-1 tabular-nums" x-text="summary.disabled">0</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4 col-span-2 lg:col-span-1">
            <p class="text-xs text-gray-500">Tarikan CCTV · penonton</p>
            <p class="text-lg font-bold text-gray-800 mt-1 tabular-nums"><span x-text="rate(summary.bandwidth)"></span> · <span x-text="summary.viewers"></span></p>
        </div>
    </div>

    {{-- ───── Filter ───── --}}
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-3 flex flex-col lg:flex-row gap-3 lg:items-center">
        <div class="relative flex-1 min-w-0">
            <i class="fas fa-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-xs"></i>
            <input type="text" x-model.debounce.250ms="q" @input.debounce.400ms="syncQuery()" placeholder="Cari nama, site, IP, merek, perekam…" class="{{ $in }} pl-8">
        </div>
        <div class="grid grid-cols-2 sm:flex gap-2 shrink-0">
            <select x-model="siteFilter" @change="syncQuery()" class="{{ $in }} sm:w-48" data-no-search>
                <option value="all">Semua site / grup</option>
                <template x-for="s in sites" :key="s"><option :value="s" x-text="s"></option></template>
            </select>
            <select x-model="statusFilter" @change="syncQuery()" class="{{ $in }} sm:w-40" data-no-search>
                <option value="all">Semua status</option>
                <option value="online">Online</option>
                <option value="offline">Offline</option>
                <option value="disabled">Nonaktif</option>
            </select>
            <select x-model="sort" class="{{ $in }} sm:w-44" data-no-search>
                <option value="site-asc">Site A–Z</option>
                <option value="site-desc">Site Z–A</option>
                <option value="name-asc">Nama A–Z</option>
                <option value="name-desc">Nama Z–A</option>
                <option value="status">Status (offline dulu)</option>
            </select>
            <label class="col-span-2 sm:col-span-1 inline-flex items-center gap-2 text-xs text-gray-600 px-2 whitespace-nowrap">
                {!! $sw('autoRefresh') !!} Status langsung
            </label>
        </div>
    </div>

    {{-- ───── Status muat ───── --}}
    <template x-if="loadError">
        <div class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-700 text-sm flex items-start gap-3">
            <i class="fas fa-triangle-exclamation mt-0.5"></i>
            <div class="min-w-0"><p class="font-semibold">Gagal memuat kamera dari server CCTV</p><p class="mt-0.5" x-text="loadError"></p></div>
            <button type="button" @click="load()" class="ml-auto shrink-0 px-3 py-1.5 rounded-lg border border-red-300 text-xs font-medium hover:bg-red-100">Coba lagi</button>
        </div>
    </template>

    {{-- ───── Tabel (desktop) ───── --}}
    <div class="hidden md:block bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs text-gray-500 uppercase">
                    <tr>
                        <th class="px-4 py-3 text-left">Kamera</th>
                        <th class="px-4 py-3 text-left">Site</th>
                        <th class="px-4 py-3 text-left">Jaringan & Penggunaan</th>
                        <th class="px-4 py-3 text-left">Stream</th>
                        <th class="px-4 py-3 text-left">Aktif</th>
                        <th class="px-4 py-3 text-left">Status</th>
                        <th class="px-4 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <template x-if="loading && !cameras.length">
                    <tbody><tr><td colspan="7" class="px-4 py-12 text-center text-gray-400"><i class="fas fa-spinner fa-spin mr-2"></i> Memuat kamera…</td></tr></tbody>
                </template>
                <template x-if="!loading && !filtered.length">
                    <tbody><tr><td colspan="7" class="px-4 py-12 text-center text-gray-400" x-text="cameras.length ? 'Tidak ada kamera yang cocok dengan filter.' : 'Belum ada kamera terdaftar.'"></td></tr></tbody>
                </template>
                <template x-for="c in filtered" :key="c.id">
                    <tbody class="border-t border-gray-100">
                        <tr :id="'cam-' + c.id" class="hover:bg-gray-50 transition-colors" :class="{ 'bg-blue-50': highlightId === c.id, 'opacity-60': !c.enabled }">
                            <td class="px-4 py-3">
                                <div class="flex items-center gap-3 min-w-0">
                                    <span class="w-9 h-9 rounded-lg bg-blue-50 text-blue-600 flex items-center justify-center shrink-0"><i class="fas" :class="c.deviceType && c.deviceType !== 'IP' ? 'fa-hard-drive' : 'fa-video'"></i></span>
                                    <div class="min-w-0">
                                        <p class="font-semibold text-gray-800 truncate max-w-[16rem]" x-text="c.name"></p>
                                        <p class="text-[11px] text-gray-400 font-mono truncate">
                                            <span x-text="c.brand"></span>
                                            <template x-if="c.recorderName"><span> · <span x-text="c.recorderName"></span><span x-show="c.channel"> CH<span x-text="String(c.channel).padStart(2,'0')"></span></span></span></template>
                                        </p>
                                    </div>
                                </div>
                            </td>
                            <td class="px-4 py-3"><span class="px-2 py-0.5 rounded-md bg-gray-100 text-gray-600 text-[11px] font-semibold" x-text="c.site || '-'"></span></td>
                            <td class="px-4 py-3 text-xs text-gray-500">
                                <p class="font-mono text-gray-700" x-text="canSeeIp ? c.ip : 'IP disembunyikan'"></p>
                                <p class="mt-1 flex items-center gap-3 text-[11px]">
                                    <span title="Penonton"><i class="fas fa-users mr-1"></i><span x-text="c.viewerCount || 0"></span></span>
                                    <span title="Keluaran ke penonton"><i class="fas fa-gauge mr-1"></i><span x-text="outRate(c)"></span></span>
                                    <span title="Tarikan dari kamera"><i class="fas fa-download mr-1"></i><span x-text="pullRate(c)"></span></span>
                                </p>
                            </td>
                            <td class="px-4 py-3">
                                <span class="px-1.5 py-0.5 rounded bg-blue-50 text-blue-700 text-[10px] font-mono" x-text="c.streamType"></span>
                                <p class="mt-1 text-[10px] text-gray-400 uppercase tracking-wide">
                                    <span :class="isHevcCodec(c.videoCodec) ? 'text-amber-600 font-semibold' : ''" x-text="codecLabel(c.videoCodec)"></span>
                                    · <span x-text="c.hlsMode || 'copy'"></span> · Audio <span x-text="c.audioMode"></span>
                                </p>
                            </td>
                            <td class="px-4 py-3">
                                <button type="button" role="switch" :disabled="!canEdit" @click="toggleEnabled(c, !c.enabled)"
                                    :class="c.enabled ? 'bg-blue-600' : 'bg-gray-300'" class="relative inline-flex h-6 w-11 shrink-0 items-center rounded-full transition-colors disabled:opacity-50 disabled:cursor-not-allowed">
                                    <span :class="c.enabled ? 'translate-x-6' : 'translate-x-1'" class="inline-block h-4 w-4 rounded-full bg-white shadow transition-transform"></span>
                                </button>
                            </td>
                            <td class="px-4 py-3">
                                <span class="inline-flex items-center gap-1.5 text-xs font-semibold text-gray-700" :title="lastError(c)">
                                    <span class="w-2 h-2 rounded-full" :class="statusDot(c)"></span><span class="capitalize" x-text="statusLabel(c)"></span>
                                    <i x-show="c.enabled && lastError(c)" class="fas fa-circle-exclamation text-red-500"></i>
                                </span>
                            </td>
                            <td class="px-4 py-3 text-right whitespace-nowrap">
                                <button type="button" @click="togglePreview(c)" class="p-1.5 rounded-lg hover:bg-blue-50" :class="previewId === c.id ? 'text-blue-600' : 'text-gray-400 hover:text-blue-600'" :title="previewId === c.id ? 'Tutup pratinjau' : 'Pratinjau stream'"><i class="fas text-xs" :class="previewId === c.id ? 'fa-eye-slash' : 'fa-eye'"></i></button>
                                <button type="button" @click="probeOne(c)" class="p-1.5 text-gray-400 hover:text-blue-600 rounded-lg hover:bg-blue-50" title="Tes koneksi (probe)"><i class="fas fa-satellite-dish text-xs"></i></button>
                                <template x-if="canEdit">
                                    <span>
                                        <button type="button" @click="askRestart(c)" class="p-1.5 text-gray-400 hover:text-amber-600 rounded-lg hover:bg-amber-50" title="Restart stream"><i class="fas fa-rotate-right text-xs"></i></button>
                                        <button type="button" @click="openEdit(c)" class="p-1.5 text-gray-400 hover:text-blue-600 rounded-lg hover:bg-blue-50" title="Ubah"><i class="fas fa-pen text-xs"></i></button>
                                        <button type="button" @click="askDelete(c)" class="p-1.5 text-gray-400 hover:text-red-600 rounded-lg hover:bg-red-50" title="Hapus"><i class="fas fa-trash text-xs"></i></button>
                                    </span>
                                </template>
                            </td>
                        </tr>
                        <template x-if="previewId === c.id">
                            <tr class="bg-gray-50">
                                <td colspan="7" class="px-4 py-4">
                                    <div class="grid gap-4 lg:grid-cols-[minmax(0,460px)_minmax(0,1fr)] items-start">
                                        <div>
                                            <div class="relative w-full aspect-video rounded-lg overflow-hidden bg-black" :data-cctv-preview="c.id"></div>
                                            @include('cctv._camera_ptz')
                                        </div>
                                        @include('cctv._camera_info')
                                    </div>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </template>
            </table>
        </div>
    </div>

    {{-- ───── Kartu (mobile) ───── --}}
    <div class="md:hidden space-y-3">
        <template x-if="loading && !cameras.length">
            <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-8 text-center text-gray-400 text-sm"><i class="fas fa-spinner fa-spin mr-2"></i> Memuat kamera…</div>
        </template>
        <template x-if="!loading && !filtered.length">
            <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-8 text-center text-gray-400 text-sm" x-text="cameras.length ? 'Tidak ada kamera yang cocok dengan filter.' : 'Belum ada kamera terdaftar.'"></div>
        </template>
        <template x-for="c in filtered" :key="'m-' + c.id">
            <div class="bg-white rounded-xl border shadow-sm p-4 space-y-3" :class="highlightId === c.id ? 'border-blue-400' : 'border-gray-100'">
                <div class="flex items-start justify-between gap-2">
                    <div class="min-w-0">
                        <p class="font-semibold text-sm text-gray-800 truncate" x-text="c.name"></p>
                        <p class="text-[10px] uppercase font-bold text-gray-400 tracking-wider mt-0.5 truncate"><span x-text="c.site"></span> • <span x-text="c.brand"></span></p>
                    </div>
                    <span class="inline-flex items-center gap-1.5 text-xs font-semibold text-gray-700 shrink-0"><span class="w-2 h-2 rounded-full" :class="statusDot(c)"></span><span class="capitalize" x-text="statusLabel(c)"></span></span>
                </div>
                <div class="grid grid-cols-2 gap-3 text-xs border-t border-gray-100 pt-3">
                    <div class="min-w-0"><p class="text-[9px] text-gray-400 uppercase font-bold tracking-wider">IP</p><p class="font-mono mt-0.5 text-gray-700 truncate" x-text="canSeeIp ? c.ip : 'Disembunyikan'"></p></div>
                    <div class="min-w-0"><p class="text-[9px] text-gray-400 uppercase font-bold tracking-wider">Stream</p><p class="mt-0.5 text-gray-700 truncate" x-text="c.streamType + ' · ' + codecLabel(c.videoCodec)"></p></div>
                    <div><p class="text-[9px] text-gray-400 uppercase font-bold tracking-wider">Penonton</p><p class="mt-0.5 text-gray-700" x-text="c.viewerCount || 0"></p></div>
                    <div><p class="text-[9px] text-gray-400 uppercase font-bold tracking-wider">Bandwidth</p><p class="mt-0.5 text-gray-700" x-text="outRate(c)"></p></div>
                </div>
                <div class="flex items-center gap-2 border-t border-gray-100 pt-3">
                    <button type="button" @click="togglePreview(c)" class="flex-1 inline-flex items-center justify-center gap-1.5 h-9 rounded-lg border border-gray-300 text-xs text-gray-700"><i class="fas" :class="previewId === c.id ? 'fa-eye-slash' : 'fa-eye'"></i> Pratinjau</button>
                    <button type="button" @click="probeOne(c)" class="w-9 h-9 rounded-lg border border-gray-300 text-gray-600" title="Tes koneksi"><i class="fas fa-satellite-dish text-xs"></i></button>
                    <template x-if="canEdit">
                        <div class="flex items-center gap-2">
                            <button type="button" @click="toggleEnabled(c, !c.enabled)" class="w-9 h-9 rounded-lg border border-gray-300" :class="c.enabled ? 'text-green-600' : 'text-gray-400'" :title="c.enabled ? 'Nonaktifkan' : 'Aktifkan'"><i class="fas fa-power-off text-xs"></i></button>
                            <button type="button" @click="askRestart(c)" class="w-9 h-9 rounded-lg border border-gray-300 text-amber-600" title="Restart"><i class="fas fa-rotate-right text-xs"></i></button>
                            <button type="button" @click="openEdit(c)" class="w-9 h-9 rounded-lg border border-gray-300 text-blue-600" title="Ubah"><i class="fas fa-pen text-xs"></i></button>
                            <button type="button" @click="askDelete(c)" class="w-9 h-9 rounded-lg border border-gray-300 text-red-600" title="Hapus"><i class="fas fa-trash text-xs"></i></button>
                        </div>
                    </template>
                </div>
                <template x-if="previewId === c.id">
                    <div class="border-t border-gray-100 pt-3 space-y-3">
                        <div class="relative w-full aspect-video rounded-lg overflow-hidden bg-black" :data-cctv-preview="c.id"></div>
                        @include('cctv._camera_ptz')
                        @include('cctv._camera_info')
                    </div>
                </template>
            </div>
        </template>
    </div>

    {{-- ═════════════════ Modal: tambah / ubah kamera ═════════════════ --}}
    <div x-show="formOpen" x-cloak class="fixed inset-0 z-[9999] flex items-center justify-center p-2 sm:p-4" style="background:rgba(0,0,0,.45)" @keydown.escape.window="formOpen && closeForm()">
        <div class="bg-white rounded-2xl shadow-xl w-full max-w-3xl flex flex-col overflow-hidden" style="height:min(92vh,880px)" @click.stop>
            <div class="shrink-0 px-5 sm:px-6 py-4 border-b border-gray-100 flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <h3 class="text-lg font-bold text-gray-800" x-text="editing ? 'Ubah Kamera' : 'Tambah Kamera'"></h3>
                    <p class="text-xs text-gray-500 mt-0.5">Konfigurasi koneksi, stream, deteksi pintar, dan rekaman kamera.</p>
                </div>
                <button type="button" @click="closeForm()" class="p-2 -mr-2 text-gray-400 hover:text-gray-600"><i class="fas fa-xmark"></i></button>
            </div>

            <div class="shrink-0 px-5 sm:px-6 pt-3">
                <div class="grid grid-cols-4 gap-1 p-1 rounded-xl bg-gray-100 text-xs font-medium">
                    @foreach (['general' => ['fa-circle-info', 'Umum'], 'stream' => ['fa-tower-broadcast', 'Stream'], 'smart' => ['fa-wand-magic-sparkles', 'Deteksi'], 'alerts' => ['fa-bell', 'Rekaman']] as $tKey => [$tIcon, $tLabel])
                        <button type="button" @click="tab = '{{ $tKey }}'" class="py-2 rounded-lg transition truncate" :class="tab === '{{ $tKey }}' ? 'bg-white shadow-sm text-blue-700' : 'text-gray-500 hover:text-gray-700'">
                            <i class="fas {{ $tIcon }} mr-1 hidden sm:inline"></i>{{ $tLabel }}
                        </button>
                    @endforeach
                </div>
            </div>

            <div class="min-h-0 flex-1 overflow-y-auto px-5 sm:px-6 py-4 space-y-4">
                {{-- ── Tab Umum ── --}}
                <div x-show="tab === 'general'" class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div class="min-w-0">
                        <label class="{{ $lb }}">Nama kamera *</label>
                        <input type="text" x-model="form.name" class="{{ $in }}" placeholder="Lobby 01">
                        <p x-show="errors.name" class="text-xs text-red-600 mt-1" x-text="errors.name"></p>
                    </div>
                    <div class="min-w-0">
                        <label class="{{ $lb }}">Merek</label>
                        <select x-model="form.brand" class="{{ $in }}" data-no-search>
                            @foreach (['Universal', 'Hikvision', 'Dahua', 'Imou', 'EZVIZ', 'Bardi'] as $b)<option value="{{ $b }}">{{ $b }}</option>@endforeach
                        </select>
                    </div>
                    <div class="min-w-0">
                        <label class="{{ $lb }}">IP / Host *</label>
                        <input type="text" x-model="form.ip" class="{{ $in }} font-mono" placeholder="192.168.1.10" autocomplete="off">
                        <p x-show="errors.ip" class="text-xs text-red-600 mt-1" x-text="errors.ip"></p>
                    </div>
                    <div class="min-w-0">
                        <label class="{{ $lb }}">Site / Grup *</label>
                        <template x-if="!isNewSite">
                            <div class="flex gap-2">
                                <select x-model="form.site" class="{{ $in }}" data-no-search>
                                    <option value="">— Pilih site —</option>
                                    <template x-for="s in sites" :key="s"><option :value="s" x-text="s" :selected="form.site === s"></option></template>
                                </select>
                                <button type="button" @click="isNewSite = true; form.site = ''" class="shrink-0 px-3 rounded-lg border border-gray-300 text-xs text-blue-700 hover:bg-blue-50" title="Site baru"><i class="fas fa-plus"></i></button>
                            </div>
                        </template>
                        <template x-if="isNewSite">
                            <div class="flex gap-2">
                                <input type="text" x-model="form.site" class="{{ $in }}" placeholder="Ketik nama site baru">
                                <button type="button" x-show="sites.length" @click="isNewSite = false" class="shrink-0 px-3 rounded-lg border border-gray-300 text-xs text-gray-600">Batal</button>
                            </div>
                        </template>
                        <p x-show="errors.site" class="text-xs text-red-600 mt-1" x-text="errors.site"></p>
                    </div>

                    <div class="md:col-span-2 min-w-0">
                        <label class="{{ $lb }}">Sumber stream</label>
                        <select :value="form.sourceType" @change="changeSource($event.target.value)" class="{{ $in }}" data-no-search>
                            <option value="RTSP">RTSP — video saja</option>
                            <option value="RTSP+ONVIF">RTSP + ONVIF — mendukung PTZ</option>
                            <option value="MJPEG">MJPEG — kamera ringan / lawas</option>
                            <option value="HLS">HLS — sumber sudah ter-transcode</option>
                            <option value="SNAPSHOT">Snapshot — polling JPEG live (alternatif saat RTSP rusak)</option>
                        </select>
                        <p class="{{ $hint }}"><i class="fas fa-circle-info mr-1"></i><span x-text="sourceHelp[form.sourceType]"></span></p>
                    </div>

                    <template x-if="isRtspFamily">
                        <div class="min-w-0">
                            <label class="{{ $lb }}">Port RTSP</label>
                            <input type="number" min="1" max="65535" x-model.number="form.rtspPort" class="{{ $in }}" placeholder="554">
                            <p x-show="errors.rtspPort" class="text-xs text-red-600 mt-1" x-text="errors.rtspPort"></p>
                        </div>
                    </template>
                    <template x-if="form.sourceType === 'RTSP+ONVIF'">
                        <div class="min-w-0">
                            <label class="{{ $lb }}">Port ONVIF</label>
                            <input type="number" min="1" max="65535" x-model.number="form.onvifPort" class="{{ $in }}" placeholder="80">
                            <p x-show="errors.onvifPort" class="text-xs text-red-600 mt-1" x-text="errors.onvifPort"></p>
                        </div>
                    </template>
                    <template x-if="!isRtspFamily">
                        <div class="min-w-0">
                            <label class="{{ $lb }}" x-text="form.sourceType === 'HLS' ? 'Port HTTPS' : 'Port HTTP'"></label>
                            <input type="number" min="1" max="65535" x-model.number="form.httpPort" class="{{ $in }}" :placeholder="form.sourceType === 'HLS' ? '443' : '80'">
                            <p x-show="errors.httpPort" class="text-xs text-red-600 mt-1" x-text="errors.httpPort"></p>
                        </div>
                    </template>
                    <template x-if="form.sourceType === 'SNAPSHOT'">
                        <div class="min-w-0">
                            <label class="{{ $lb }}">Laju snapshot (fps, 1–10)</label>
                            <input type="number" min="1" max="10" x-model.number="form.snapshotFps" class="{{ $in }}">
                        </div>
                    </template>

                    <div class="md:col-span-2 min-w-0">
                        <label class="{{ $lb }}">Stream path (main) *</label>
                        <div class="flex gap-2">
                            <input type="text" x-model="form.sourcePath" class="{{ $in }} font-mono text-xs" placeholder="/Streaming/Channels/101">
                            <button type="button" @click="runDetectPath()" :disabled="detectingPath || form.sourceType === 'HLS'" class="shrink-0 inline-flex items-center gap-1.5 px-3 rounded-lg border border-gray-300 text-xs font-medium text-gray-700 hover:bg-gray-50 disabled:opacity-50"
                                :title="form.sourceType === 'HLS' ? 'Deteksi tidak tersedia untuk sumber HLS' : 'Cari stream path otomatis dari IP + port'">
                                <i class="fas fa-satellite-dish" :class="detectingPath && 'fa-spin'"></i> <span x-text="detectingPath ? 'Mendeteksi…' : 'Deteksi'"></span>
                            </button>
                        </div>
                        <p class="{{ $hint }}">Path saja (tanpa protokol/host). Contoh: /Streaming/Channels/101</p>
                        <p x-show="errors.sourcePath" class="text-xs text-red-600 mt-1" x-text="errors.sourcePath"></p>

                        <template x-if="form.videoCodec">
                            <div class="mt-2 flex flex-wrap items-center gap-2">
                                <span class="px-1.5 py-0.5 rounded border font-mono text-[10px] uppercase" :class="isHevc ? 'border-amber-300 bg-amber-50 text-amber-700' : 'border-green-300 bg-green-50 text-green-700'" x-text="codecLabel(form.videoCodec)"></span>
                                <span class="text-[11px] text-gray-500" x-text="isHevc ? 'H.265 — browser tidak bisa memutarnya lewat HLS, jadi server mengubahnya ke H.264 (CPU lebih berat).' : 'Bisa diputar langsung oleh browser, tanpa transcode.'"></span>
                            </div>
                        </template>
                        <template x-if="isHevc && editing">
                            <div class="mt-2 rounded-lg border border-amber-200 bg-amber-50 p-3">
                                <p class="text-[11px] leading-relaxed text-amber-800">Perangkat ini mengirim H.265 — banyak DVR mengirimkannya dalam bentuk yang tidak bisa didekode browser maupun FFmpeg (gambar kosong / hijau / abu-abu). Mengubah kanal ini ke H.264 di perangkat akan memperbaikinya sekaligus menghilangkan beban transcode.</p>
                                <button type="button" @click="fixEncoding()" :disabled="fixingEncoding" class="mt-2 inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-amber-300 text-xs font-medium text-amber-800 hover:bg-amber-100 disabled:opacity-50">
                                    <i class="fas fa-wand-magic-sparkles" :class="fixingEncoding && 'fa-beat-fade'"></i> <span x-text="fixingEncoding ? 'Mengubah…' : 'Ubah perangkat ke H.264'"></span>
                                </button>
                            </div>
                        </template>
                        <p x-show="detectingPath" class="text-[11px] text-gray-500 mt-2"><i class="fas fa-circle-notch fa-spin text-blue-600 mr-1"></i> Menanyakan kamera lewat ONVIF, lalu mencoba path yang lazim…</p>
                        <template x-if="pathDetect && !detectingPath">
                            <div class="mt-2 rounded-lg border p-3 text-[11px]" :class="pathDetect.ok ? 'border-green-200 bg-green-50' : 'border-red-200 bg-red-50'">
                                <template x-if="pathDetect.ok">
                                    <div>
                                        <p class="font-semibold text-green-700"><i class="fas fa-check mr-1"></i><span x-text="pathDetect.method === 'onvif' ? 'Ditemukan lewat ONVIF' : 'Ditemukan lewat pemindaian path'"></span> <span class="font-normal text-gray-500" x-text="'· ' + ((pathDetect.durationMs || 0) / 1000).toFixed(1) + ' dtk'"></span></p>
                                        <div class="mt-2 space-y-1.5">
                                            <template x-for="cand in pathDetect.candidates" :key="cand.path + '-' + (cand.rtspPort || cand.httpPort || '')">
                                                <button type="button" @click="applyCandidate(cand)" class="flex w-full items-center justify-between gap-2 rounded-md border px-2 py-1.5 text-left" :class="form.sourcePath === cand.path ? 'border-blue-400 bg-blue-50' : 'border-gray-200 bg-white hover:bg-gray-50'">
                                                    <span class="min-w-0 flex-1"><span class="block truncate font-mono text-gray-800" x-text="cand.path"></span><span class="block text-[10px] text-gray-500" x-text="candidateDetail(cand)"></span></span>
                                                    <i x-show="form.sourcePath === cand.path" class="fas fa-check text-blue-600"></i>
                                                </button>
                                            </template>
                                        </div>
                                        <p x-show="pathDetect.errors && pathDetect.errors.onvif" class="mt-2 text-[10px] text-gray-500">ONVIF tidak tersedia, dialihkan ke mode coba-coba: <span x-text="pathDetect.errors && pathDetect.errors.onvif"></span></p>
                                    </div>
                                </template>
                                <template x-if="!pathDetect.ok">
                                    <div>
                                        <p class="font-semibold text-red-700">Stream path tidak ditemukan</p>
                                        <p class="mt-1 font-mono text-red-600" x-text="(pathDetect.errors && (pathDetect.errors.auth || pathDetect.errors.tcp || pathDetect.errors.onvif)) || ''"></p>
                                        <p x-show="pathDetect.tried > 0" class="mt-1 text-[10px] text-gray-500" x-text="'Dicoba ' + pathDetect.tried + ' dari ' + (pathDetect.total || pathDetect.tried) + ' path'"></p>
                                    </div>
                                </template>
                            </div>
                        </template>
                    </div>

                    <template x-if="isRtspFamily">
                        <div class="md:col-span-2 min-w-0">
                            <label class="{{ $lb }}">Stream path sub (opsional)</label>
                            <input type="text" x-model="form.subPath" class="{{ $in }} font-mono text-xs" placeholder="Kosong = diturunkan otomatis (mis. /Streaming/Channels/102)">
                            <p class="{{ $hint }}">Aliran ringan untuk grid Live View. Isi manual hanya bila perangkat memakai penomoran yang tidak lazim.</p>
                        </div>
                    </template>

                    <div class="min-w-0">
                        <label class="{{ $lb }}">Username</label>
                        <input type="text" x-model="form.username" class="{{ $in }}" autocomplete="off">
                    </div>
                    <div class="min-w-0">
                        <label class="{{ $lb }}">Password</label>
                        <div class="relative">
                            <input :type="showPassword ? 'text' : 'password'" x-model="form.password" class="{{ $in }} pr-9" autocomplete="new-password">
                            <button type="button" @click="showPassword = !showPassword" class="absolute right-0 top-0 h-full w-9 text-gray-400 hover:text-gray-600" tabindex="-1"><i class="fas" :class="showPassword ? 'fa-eye-slash' : 'fa-eye'"></i></button>
                        </div>
                        <p x-show="editing && editing.hasPassword && !form.password" class="{{ $hint }}">Password tersimpan. Kosongkan untuk tetap memakai password lama.</p>
                    </div>

                    <template x-if="editing && editing.deviceType && editing.deviceType !== 'IP'">
                        <div class="md:col-span-2 rounded-lg border border-blue-100 bg-blue-50 p-3 text-xs text-blue-800">
                            <i class="fas fa-hard-drive mr-1"></i> Kanal <b x-text="editing.channel"></b> pada perekam <b x-text="editing.deviceType"></b> <span x-text="editing.recorderName"></span>.
                        </div>
                    </template>
                </div>

                {{-- ── Tab Stream ── --}}
                <div x-show="tab === 'stream'" class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div class="md:col-span-2 min-w-0">
                        <label class="{{ $lb }}">Preset stream</label>
                        <div class="flex gap-2">
                            <select :value="activePreset" @change="applyPreset($event.target.value)" class="{{ $in }}" data-no-search>
                                <template x-for="(p, i) in presets" :key="i"><option :value="String(i)" x-text="p.name" :selected="activePreset === String(i)"></option></template>
                                <option value="custom" :selected="activePreset === 'custom'">Kustom</option>
                            </select>
                            <button type="button" @click="runDetectCodec()" :disabled="probing" class="shrink-0 inline-flex items-center gap-1.5 px-3 rounded-lg border border-gray-300 text-xs font-medium text-gray-700 hover:bg-gray-50 disabled:opacity-50">
                                <i class="fas fa-wave-square" :class="probing && 'fa-beat-fade'"></i> <span x-text="probing ? 'Mendeteksi…' : 'Deteksi Codec'"></span>
                            </button>
                        </div>
                        <p x-show="activePreset !== 'custom'" class="{{ $hint }}" x-text="activePreset !== 'custom' ? presets[Number(activePreset)].desc : ''"></p>
                    </div>

                    <template x-if="probeResult">
                        <div class="md:col-span-2 rounded-lg border p-3 text-xs space-y-2" :class="probeResult.success ? 'border-green-200 bg-green-50' : 'border-red-200 bg-red-50'">
                            <div class="flex items-center justify-between gap-2">
                                <p class="font-semibold text-gray-800"><i class="fas fa-wand-magic-sparkles text-blue-600 mr-1"></i> Hasil deteksi</p>
                                <button x-show="probeResult.success" type="button" @click="applyRecommendation()" class="px-3 py-1 rounded-lg text-[11px] font-medium text-white" style="background:#1d4ed8">Terapkan rekomendasi</button>
                            </div>
                            <template x-if="probeResult.success">
                                <div>
                                    <div class="grid grid-cols-2 gap-2 font-mono text-[11px] bg-white rounded p-2 border border-green-100">
                                        <div>Video: <b class="text-blue-700" x-text="probeResult.videoCodec"></b></div>
                                        <div>Audio: <b class="text-blue-700" x-text="probeResult.audioCodec"></b></div>
                                    </div>
                                    <p class="text-gray-600 mt-2 leading-relaxed" x-text="probeResult.message"></p>
                                </div>
                            </template>
                            <p x-show="!probeResult.success" class="font-mono text-red-700 leading-relaxed" x-text="probeResult.message"></p>
                        </div>
                    </template>

                    <div class="min-w-0">
                        <label class="{{ $lb }}">Format keluaran</label>
                        <select x-model="form.streamType" class="{{ $in }}" data-no-search>
                            <option value="HLS Stable">HLS Stable (kompatibel)</option>
                            <option value="HLS Low Latency">HLS Low Latency</option>
                            <option value="MJPEG">MJPEG (lawas)</option>
                        </select>
                    </div>
                    <div class="min-w-0">
                        <label class="{{ $lb }}">Kualitas stream</label>
                        <select x-model="form.streamQuality" class="{{ $in }}" data-no-search>
                            <option value="Auto">Auto (asli)</option>
                            @foreach (['1080p', '720p', '480p', '360p', '144p'] as $r)<option value="{{ $r }}">{{ $r }}</option>@endforeach
                        </select>
                    </div>
                    <div class="min-w-0">
                        <label class="{{ $lb }}">Rasio tampilan</label>
                        <select x-model="form.displayAspect" class="{{ $in }}" data-no-search>
                            <option value="auto">Otomatis (apa adanya)</option>
                            <option value="16:9">16:9</option>
                            <option value="4:3">4:3</option>
                        </select>
                        <p class="{{ $hint }}">Pilih 16:9 bila gambar tampak tegak & gepeng (DVR mode "1080P Lite" mengirim video anamorphic tanpa info rasio).</p>
                    </div>
                    <template x-if="isRtspFamily">
                        <div class="min-w-0">
                            <label class="{{ $lb }}">Transport RTSP</label>
                            <select x-model="form.rtspTransport" class="{{ $in }}" data-no-search>
                                <option value="tcp">TCP — paling stabil</option>
                                <option value="udp">UDP — latency rendah</option>
                                <option value="auto">Auto — default FFmpeg</option>
                            </select>
                            <p class="{{ $hint }}">Bila VLC/FFmpeg manual jalan dengan TCP, pilih TCP.</p>
                        </div>
                    </template>
                    <template x-if="form.streamType !== 'MJPEG' && isRtspFamily">
                        <div class="min-w-0">
                            <label class="{{ $lb }}">Mode HLS</label>
                            <select x-model="form.hlsMode" class="{{ $in }}" data-no-search>
                                <option value="copy">Copy — ringan, tanpa encode ulang</option>
                                <option value="transcode">Transcode — kompatibel, CPU lebih berat</option>
                            </select>
                            <p class="{{ $hint }}">Copy memakai -vcodec copy. Transcode memakai libx264 yang ramah browser.</p>
                        </div>
                    </template>
                    <div class="min-w-0">
                        <label class="{{ $lb }}">Audio</label>
                        <select x-model="form.audioMode" class="{{ $in }}" data-no-search>
                            <option value="Auto">Auto</option>
                            <option value="Enable">Aktif</option>
                            <option value="Disable">Mati</option>
                        </select>
                    </div>

                    <div class="md:col-span-2 min-w-0">
                        <label class="{{ $lb }}">Potong tepi gambar (% per sisi, 0–25)</label>
                        <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
                            @foreach (['left' => 'Kiri', 'right' => 'Kanan', 'top' => 'Atas', 'bottom' => 'Bawah'] as $side => $sideLabel)
                                <div class="min-w-0">
                                    <span class="text-[11px] text-gray-500">{{ $sideLabel }}</span>
                                    <input type="number" min="0" max="25" step="0.5" x-model.number="form.cropEdges.{{ $side }}" class="{{ $in }}">
                                </div>
                            @endforeach
                        </div>
                        <p class="{{ $hint }}">Membuang pita kosong/bergaris dari DVR di tepi gambar. Berlaku untuk live, rekaman, dan deteksi AI; aliran dienkode ulang.</p>
                    </div>

                    <div class="{{ $box }} flex items-center justify-between gap-3">
                        <div class="min-w-0"><p class="text-sm font-medium text-gray-800">Kamera aktif</p><p class="text-[11px] text-gray-400">Kamera nonaktif tidak menjalankan stream/FFmpeg. Status online dihitung otomatis.</p></div>
                        {!! $sw('form.enabled') !!}
                    </div>
                    <div class="{{ $box }} flex items-center justify-between gap-3" :class="!ptzSupported && 'opacity-60'">
                        <div class="min-w-0"><p class="text-sm font-medium text-gray-800">Kontrol PTZ</p><p class="text-[11px] text-gray-400" x-text="ptzSupported ? 'Sumber mendukung ONVIF — kontrol PTZ tersedia.' : 'Hanya tersedia untuk sumber RTSP + ONVIF.'"></p></div>
                        {!! $sw('form.enablePTZ', '!ptzSupported') !!}
                    </div>
                </div>

                {{-- ── Tab Deteksi (smart detection) ── --}}
                <div x-show="tab === 'smart'" class="space-y-4">
                    <div class="{{ $box }} bg-gray-50 flex items-center justify-between gap-3">
                        <div class="min-w-0"><p class="text-sm font-semibold text-gray-800">Smart Detection & AI</p><p class="text-[11px] text-gray-500">Nyalakan/matikan deteksi gerak & AI untuk kamera ini. Diperlukan untuk event, notifikasi, dan garis hitung.</p></div>
                        <button type="button" role="switch" @click="form.enableSmartDetection = !smartOn; $nextTick(() => syncEditor())"
                            :class="smartOn ? 'bg-blue-600' : 'bg-gray-300'" class="relative inline-flex h-6 w-11 shrink-0 items-center rounded-full transition-colors">
                            <span :class="smartOn ? 'translate-x-6' : 'translate-x-1'" class="inline-block h-4 w-4 rounded-full bg-white shadow transition-transform"></span>
                        </button>
                    </div>

                    <div x-show="smartOn" class="space-y-4">
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                            <div class="min-w-0">
                                <label class="{{ $lb }}">Resolusi deteksi</label>
                                <select x-model="form.detectResolution" class="{{ $in }}" data-no-search>
                                    <option value="Auto">Semua (asli)</option>
                                    <option value="720p">720p</option>
                                    <option value="480p">480p (Standar)</option>
                                    <option value="360p">360p (Ringan)</option>
                                    <option value="144p">144p (Minimal)</option>
                                </select>
                                <p class="{{ $hint }}">Lebih rendah = lebih ringan CPU.</p>
                            </div>
                            <div class="min-w-0">
                                <label class="{{ $lb }}">FPS deteksi</label>
                                <select x-model.number="form.detectFps" class="{{ $in }}" data-no-search>
                                    @foreach ([1, 2, 4, 6, 10, 15] as $fps)<option value="{{ $fps }}">{{ $fps }} FPS</option>@endforeach
                                </select>
                                <p class="{{ $hint }}">Kehalusan overlay Live View vs beban CPU.</p>
                            </div>
                        </div>

                        {{-- filter & sensitivitas --}}
                        <div class="rounded-lg border border-gray-200 p-3 space-y-3">
                            <div class="flex flex-wrap gap-x-5 gap-y-2 text-sm text-gray-700">
                                <label class="inline-flex items-center gap-2 cursor-pointer"><input type="checkbox" class="rounded text-red-500" :checked="hasMode('human')" @change="setModeFlag('human', $event.target.checked)"><span class="w-2.5 h-2.5 rounded-full bg-red-500"></span> Orang</label>
                                <label class="inline-flex items-center gap-2 cursor-pointer"><input type="checkbox" class="rounded text-green-600" :checked="hasMode('pet')" @change="setModeFlag('pet', $event.target.checked)"><span class="w-2.5 h-2.5 rounded-full bg-green-500"></span> Hewan</label>
                                <label class="inline-flex items-center gap-2 cursor-pointer"><input type="checkbox" class="rounded text-blue-600" :checked="hasMode('object')" @change="setModeFlag('object', $event.target.checked)"><span class="w-2.5 h-2.5 rounded-full bg-blue-500"></span> Objek / kendaraan</label>
                                <label class="inline-flex items-center gap-2 cursor-pointer"><input type="checkbox" class="rounded text-amber-500" :checked="hasMode('pixel')" @change="setModeFlag('pixel', $event.target.checked)"><span class="w-2.5 h-2.5 rounded-sm bg-amber-500"></span> Perubahan gambar (gerak)</label>
                                <label class="inline-flex items-center gap-2 cursor-pointer"><input type="checkbox" class="rounded text-indigo-600" x-model="form.enableSoundDetection"><span class="w-2.5 h-2.5 rounded-sm bg-indigo-500"></span> Deteksi suara</label>
                            </div>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 border-t border-gray-100 pt-3">
                                <div class="min-w-0">
                                    <label class="{{ $lb }}">Sensitivitas AI: <b class="text-red-600" x-text="form.aiSensitivity + '%'"></b></label>
                                    <input type="range" min="1" max="100" x-model.number="form.aiSensitivity" class="w-full min-w-0 accent-red-500">
                                    <p class="{{ $hint }}">Ambang skor: deteksi di bawah nilai ini diabaikan.</p>
                                </div>
                                <div class="min-w-0">
                                    <label class="{{ $lb }}">Sensitivitas gerak: <b class="text-amber-600" x-text="form.motionSensitivity + ' · ' + motionSensLabel"></b></label>
                                    <input type="range" min="1" max="100" x-model.number="form.motionSensitivity" class="w-full min-w-0 accent-amber-500">
                                </div>
                            </div>
                        </div>

                        {{-- editor area & garis hitung --}}
                        <div class="rounded-lg border border-gray-200 p-3 space-y-3">
                            <div>
                                <p class="text-sm font-semibold text-gray-800">Pratinjau deteksi, area masking & garis hitung</p>
                                <p class="text-[11px] text-gray-500">Kotak hijau = gerakan aktif, merah = area eksklusi yang diabaikan, biru = garis hitung masuk/keluar (panah hijau = arah MASUK). Klik area merah untuk menghapusnya.</p>
                            </div>

                            <template x-if="!editorAvailable">
                                <div class="w-full aspect-video rounded-lg border border-dashed border-gray-300 bg-gray-900 flex items-center justify-center px-6 text-center">
                                    <p class="text-[11px] text-gray-400">Simpan dan aktifkan kamera terlebih dahulu untuk menampilkan video pratinjau langsung & menggambar area masking / garis hitung.</p>
                                </div>
                            </template>

                            <div x-show="editorAvailable" class="space-y-3">
                                <div class="flex flex-wrap items-center gap-2">
                                    <button type="button" @click="edMode('polygon')" class="px-2.5 py-1.5 rounded-lg text-[11px] font-medium border" :class="ed.mode === 'polygon' ? 'border-blue-600 bg-blue-600 text-white' : 'border-gray-300 text-gray-700 hover:bg-gray-50'"><i class="fas fa-draw-polygon mr-1"></i> Polygon</button>
                                    <button type="button" @click="edMode('rect')" class="px-2.5 py-1.5 rounded-lg text-[11px] font-medium border" :class="ed.mode === 'rect' ? 'border-blue-600 bg-blue-600 text-white' : 'border-gray-300 text-gray-700 hover:bg-gray-50'"><i class="far fa-square mr-1"></i> Kotak</button>
                                    <button type="button" @click="edMode('line')" class="px-2.5 py-1.5 rounded-lg text-[11px] font-medium border" :class="ed.mode === 'line' ? 'border-blue-600 bg-blue-600 text-white' : 'border-gray-300 text-gray-700 hover:bg-gray-50'"><i class="fas fa-grip-lines mr-1"></i> Garis hitung</button>
                                    <template x-if="ed.mode === 'polygon' && ed.points > 0">
                                        <span class="inline-flex gap-2">
                                            <button type="button" @click="edUndo()" class="px-2.5 py-1.5 rounded-lg text-[11px] border border-gray-300 text-gray-700"><i class="fas fa-rotate-left mr-1"></i> Undo</button>
                                            <button type="button" @click="edFinish()" :disabled="ed.points < 3" class="px-2.5 py-1.5 rounded-lg text-[11px] font-medium text-white bg-green-600 hover:bg-green-700 disabled:opacity-50"><i class="fas fa-check mr-1"></i> Simpan polygon (<span x-text="ed.points"></span> titik)</button>
                                        </span>
                                    </template>
                                    <span class="flex-1"></span>
                                    <span class="text-[11px] text-gray-500 font-mono" x-text="(form.excludeAreas || []).length + ' mask aktif'"></span>
                                    <button type="button" x-show="(form.excludeAreas || []).length" @click="form.excludeAreas = []" class="px-2 py-1 rounded-lg text-[11px] text-red-600 hover:bg-red-50">Hapus semua</button>
                                </div>

                                <div class="relative w-full aspect-video rounded-lg overflow-hidden bg-gray-900 select-none">
                                    <img x-ref="edImg" alt="Pratinjau MJPEG" class="w-full h-full object-contain block">
                                    <div x-show="!ed.imgLoaded" class="absolute inset-0 flex flex-col items-center justify-center gap-2 text-gray-400 bg-gray-900">
                                        <i class="fas fa-circle-notch fa-spin"></i><span class="text-[10px] uppercase tracking-wider font-semibold">Menghubungkan stream MJPEG…</span>
                                    </div>
                                    <canvas x-ref="edCanvas" class="absolute inset-0 w-full h-full z-10"></canvas>
                                    <div x-show="hasMode('pixel')" class="absolute top-2 right-2 z-20 px-2 py-0.5 rounded text-[9px] font-mono text-green-300" style="background:rgba(0,0,0,.6)">Aktivitas: <span x-text="ed.activity"></span> blok</div>
                                    <div x-show="ed.mode !== 'none'" class="absolute bottom-2 left-2 right-2 z-20 px-2 py-1.5 rounded text-[10px] text-yellow-200 font-medium" style="background:rgba(0,0,0,.8)"
                                        x-text="ed.mode === 'polygon' ? 'Klik pada video untuk menambah titik. Klik titik pertama untuk menutup polygon mask.' : (ed.mode === 'rect' ? 'Klik dan seret untuk menggambar kotak mask.' : 'Klik dan seret untuk menarik garis hitung.')"></div>
                                </div>

                                <div class="flex items-center justify-between text-[11px] text-gray-500 font-mono">
                                    <span>Objek: <b class="text-gray-800" x-text="ed.count"></b> | FPS: <span x-text="ed.fps"></span> <span x-show="ed.motion && hasMode('pixel')" class="text-red-600 font-bold ml-2">● GERAK TERDETEKSI</span></span>
                                    <span class="inline-flex items-center gap-1.5"><span class="w-1.5 h-1.5 rounded-full" :class="ed.connected ? 'bg-green-500' : 'bg-red-500'"></span><span x-text="ed.connected ? 'Terhubung' : 'Menyambung ulang'"></span></span>
                                </div>
                            </div>

                            <template x-if="(form.excludeAreas || []).length">
                                <div class="flex flex-wrap gap-1.5">
                                    <template x-for="(a, i) in form.excludeAreas" :key="i">
                                        <span class="inline-flex items-center gap-1.5 text-[10px] bg-red-50 text-red-700 border border-red-200 px-2 py-0.5 rounded font-mono">
                                            <span x-text="(a.name || ('Mask ' + (i + 1))) + ' (' + (a.type === 'polygon' ? ((a.points || []).length + 'pt') : 'kotak') + ')'"></span>
                                            <button type="button" @click="removeArea(i)" class="font-bold" title="Hapus area ini">&times;</button>
                                        </span>
                                    </template>
                                </div>
                            </template>

                            {{-- setelan garis hitung --}}
                            <div class="rounded-lg border border-blue-100 bg-blue-50 p-3 space-y-2">
                                <div class="flex items-center justify-between gap-3">
                                    <div class="min-w-0"><p class="text-sm font-medium text-gray-800">Garis hitung masuk/keluar</p><p class="text-[11px] text-gray-500">Objek terhitung saat titik tengahnya berpindah sisi garis. Hasil tampil di Event & Analitik.</p></div>
                                    {!! $sw('form.countingLine.enabled') !!}
                                </div>
                                <div x-show="form.countingLine.enabled" class="flex flex-wrap items-center gap-2 text-[11px] text-gray-600">
                                    <span class="font-mono" x-text="'(' + Number(form.countingLine.x1).toFixed(2) + ', ' + Number(form.countingLine.y1).toFixed(2) + ') → (' + Number(form.countingLine.x2).toFixed(2) + ', ' + Number(form.countingLine.y2).toFixed(2) + ')'"></span>
                                    <button type="button" @click="flipLine()" class="px-2.5 py-1 rounded-lg border border-blue-200 bg-white text-blue-700"><i class="fas fa-right-left mr-1"></i> Balik arah masuk</button>
                                    <button type="button" @click="resetLine()" class="px-2.5 py-1 rounded-lg border border-gray-300 bg-white text-gray-600">Reset ke tengah</button>
                                    <span>Arah masuk: <b x-text="form.countingLine.inDirection === 'positive' ? 'sisi positif' : 'sisi negatif'"></b></span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- ── Tab Rekaman & notifikasi ── --}}
                <div x-show="tab === 'alerts'" class="space-y-4">
                    <div class="rounded-lg border border-gray-200 p-4 space-y-4">
                        <div class="flex items-center justify-between gap-3">
                            <div class="min-w-0"><p class="text-sm font-semibold text-gray-800">Rekaman</p><p class="text-[11px] text-gray-500">Simpan video kamera ini ke penyimpanan server untuk Playback.</p></div>
                            {!! $sw('form.enableRecording') !!}
                        </div>
                        <div x-show="form.enableRecording" class="pt-3 border-t border-gray-100 grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div class="min-w-0">
                                <label class="{{ $lb }}">Mode rekaman</label>
                                <select x-model="form.recordingMode" class="{{ $in }}" data-no-search>
                                    <option value="continuous">Continuous 24/7 (rekam terus)</option>
                                    <option value="event">Hanya saat ada event/gerakan</option>
                                </select>
                                <p class="{{ $hint }}" x-text="form.recordingMode === 'event' ? 'Hanya video di sekitar gerakan yang disimpan. Segmen lain dihapus otomatis.' : 'Menyimpan seluruh video secara terus menerus 24 jam.'"></p>
                            </div>
                            <div class="min-w-0">
                                <label class="{{ $lb }}">Kualitas rekaman <span class="px-1 rounded bg-blue-100 text-blue-700 text-[9px]">BETA</span></label>
                                <select x-model="form.recordMode" class="{{ $in }}" data-no-search>
                                    <option value="">Ikuti live stream</option>
                                    <option value="copy">Copy asli (paling ringan)</option>
                                    <option value="transcode">Transcode kustom</option>
                                </select>
                                <p class="{{ $hint }}" :class="form.recordMode === 'transcode' && 'text-amber-600'" x-text="form.recordMode === 'transcode' ? 'Transcode memakan CPU berat.' : 'Memisahkan kualitas rekaman dari live stream.'"></p>
                            </div>
                            <div x-show="form.recordMode === 'transcode'" class="min-w-0">
                                <label class="{{ $lb }}">Resolusi rekaman</label>
                                <select x-model="form.recordResolution" class="{{ $in }}" data-no-search>
                                    <option value="Auto">Auto / sama dengan sumber</option>
                                    <option value="1080p">1080p (FHD)</option>
                                    <option value="720p">720p (HD)</option>
                                    <option value="480p">480p (SD)</option>
                                    <option value="360p">360p (hemat)</option>
                                </select>
                            </div>
                        </div>
                    </div>
                    <div class="{{ $box }} flex items-center justify-between gap-3">
                        <div class="min-w-0"><p class="text-sm font-semibold text-gray-800">Notifikasi event</p><p class="text-[11px] text-gray-500">Kirim snapshot & notifikasi saat event terpicu (sesuai pengaturan notifikasi mesin).</p></div>
                        {!! $sw('form.enableNotifications') !!}
                    </div>
                </div>

                {{-- ── URL & diagnostik (semua tab) ── --}}
                <div class="rounded-lg border border-gray-200 bg-gray-50 p-3 space-y-2">
                    <p class="text-[10px] uppercase tracking-wider text-gray-500 font-semibold">Pratinjau URL</p>
                    @foreach ([['fa-link', 'Sumber asli', 'sourceUrlPreview', 'true', 'text-blue-600 bg-blue-100'], ['fa-link', 'Endpoint ONVIF', 'onvifUrlPreview', "form.sourceType === 'RTSP+ONVIF'", 'text-gray-500 bg-gray-200'], ['fa-tower-broadcast', 'Restream', 'restreamUrl', 'true', 'text-green-600 bg-green-100']] as [$uIcon, $uLabel, $uExpr, $uShow, $uTone])
                        <div class="flex items-center gap-2 min-w-0" x-show="{{ $uShow }}">
                            <span class="w-6 h-6 rounded flex items-center justify-center shrink-0 {{ $uTone }}"><i class="fas {{ $uIcon }} text-[10px]"></i></span>
                            <div class="min-w-0 flex-1">
                                <p class="text-[10px] uppercase tracking-wider text-gray-400">{{ $uLabel }} <span x-show="'{{ $uLabel }}' === 'Restream'" x-text="'(' + form.streamType + ')'"></span></p>
                                <p class="font-mono text-[11px] text-gray-700 truncate" :title="{{ $uExpr }}" x-text="{{ $uExpr }}"></p>
                            </div>
                            <button type="button" @click="copy({{ $uExpr }}, '{{ $uLabel }}')" class="w-7 h-7 shrink-0 rounded text-gray-400 hover:text-gray-700 hover:bg-gray-200" title="Salin"><i class="far fa-copy text-xs"></i></button>
                        </div>
                    @endforeach
                </div>

                <template x-if="editing && form.sourceType === 'RTSP+ONVIF' && form.enablePTZ">
                    <div class="{{ $box }}">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div class="min-w-0"><p class="text-sm font-medium text-gray-800">Diagnostik PTZ</p><p class="text-[11px] text-gray-400">Pengujian memakai konfigurasi terakhir yang sudah disimpan.</p></div>
                            <button type="button" @click="testPtz()" :disabled="testingPtz" class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg border border-gray-300 text-xs font-medium text-gray-700 hover:bg-gray-50 disabled:opacity-50"><i class="fas fa-vial"></i> <span x-text="testingPtz ? 'Mengirim…' : 'Tes ONVIF/PTZ'"></span></button>
                        </div>
                        <template x-if="ptzResult">
                            <div class="mt-3 grid gap-1 text-xs font-mono text-gray-700">
                                <div>mode: <span x-text="ptzResult.mode || 'standard'"></span></div>
                                <div>profiles: <span x-text="ptzResult.profiles ?? 0"></span></div>
                                <div>profile token: <span x-text="ptzResult.profileToken || '-'"></span></div>
                                <div x-show="ptzResult.warning" class="text-amber-600" x-text="ptzResult.warning ? ('peringatan [' + ptzResult.warning.code + ']: ' + ptzResult.warning.message) : ''"></div>
                            </div>
                        </template>
                    </div>
                </template>
            </div>

            <div class="shrink-0 px-5 sm:px-6 py-3 border-t border-gray-100 flex items-center justify-end gap-2">
                <button type="button" @click="closeForm()" class="px-4 py-2 rounded-lg text-sm border border-gray-300 text-gray-600">Batal</button>
                <button type="button" @click="submit()" :disabled="saving" class="px-4 py-2 rounded-lg text-sm text-white disabled:opacity-60" style="background:#1d4ed8">
                    <i x-show="saving" class="fas fa-circle-notch fa-spin mr-1"></i><span x-text="saving ? 'Menyimpan…' : (editing ? 'Simpan' : 'Tambah')"></span>
                </button>
            </div>
        </div>
    </div>

    {{-- ═════════════════ Modal: wizard NVR / DVR ═════════════════ --}}
    <div x-show="wiz.open" x-cloak class="fixed inset-0 z-[9999] flex items-center justify-center p-2 sm:p-4" style="background:rgba(0,0,0,.45)" @keydown.escape.window="wiz.open && closeWizard()">
        <div class="bg-white rounded-2xl shadow-xl w-full max-w-3xl flex flex-col overflow-hidden" style="height:min(92vh,840px)" @click.stop>
            <div class="shrink-0 px-5 sm:px-6 py-4 border-b border-gray-100 flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <h3 class="text-lg font-bold text-gray-800"><i class="fas fa-hard-drive text-blue-600 mr-1"></i> Tambah Perekam (NVR / DVR / XVR)</h3>
                    <p class="text-xs text-gray-500 mt-0.5">Tambahkan perekam sekali, lalu tarik kanalnya menjadi kamera. Kamera analog tidak punya IP sendiri — ia diekspos sebagai kanal RTSP oleh perekamnya.</p>
                </div>
                <button type="button" @click="closeWizard()" :disabled="wiz.scanning || wiz.creating" class="p-2 -mr-2 text-gray-400 hover:text-gray-600 disabled:opacity-40"><i class="fas fa-xmark"></i></button>
            </div>

            <div class="min-h-0 flex-1 overflow-y-auto px-5 sm:px-6 py-4">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div class="md:col-span-2">
                        <label class="{{ $lb }}">Jenis perangkat</label>
                        <div class="grid grid-cols-3 gap-2">
                            @foreach (['DVR', 'XVR', 'NVR'] as $dt)
                                <button type="button" @click="wizSetDevice('{{ $dt }}')" :disabled="wiz.scanning || wiz.creating" class="rounded-lg border p-3 text-left transition disabled:opacity-50"
                                    :class="wiz.form.deviceType === '{{ $dt }}' ? 'border-blue-400 bg-blue-50' : 'border-gray-200 hover:bg-gray-50'">
                                    <p class="text-sm font-bold" :class="wiz.form.deviceType === '{{ $dt }}' ? 'text-blue-700' : 'text-gray-800'">{{ $dt }}</p>
                                    <p class="mt-0.5 text-[10px] leading-snug text-gray-500" x-text="deviceHelp['{{ $dt }}']"></p>
                                </button>
                            @endforeach
                        </div>
                    </div>
                    <div class="min-w-0">
                        <label class="{{ $lb }}">Nama perekam</label>
                        <input type="text" x-model="wiz.form.name" :disabled="wiz.scanning || wiz.creating" class="{{ $in }}" :placeholder="wiz.form.deviceType + ' Lantai 1'">
                    </div>
                    <div class="min-w-0">
                        <label class="{{ $lb }}">Site / Grup *</label>
                        <input type="text" x-model="wiz.form.site" list="cctv-wiz-sites" :disabled="wiz.scanning || wiz.creating" class="{{ $in }}" :placeholder="sites[0] || 'Kantor Pusat'">
                        <datalist id="cctv-wiz-sites"><template x-for="s in sites" :key="s"><option :value="s"></option></template></datalist>
                    </div>
                    <div class="min-w-0">
                        <label class="{{ $lb }}">IP / Host *</label>
                        <input type="text" x-model="wiz.form.ip" :disabled="wiz.scanning || wiz.creating" class="{{ $in }} font-mono" placeholder="192.168.1.108" autocomplete="off">
                    </div>
                    <div class="min-w-0">
                        <label class="{{ $lb }}">Merek</label>
                        <select x-model="wiz.form.brand" :disabled="wiz.scanning || wiz.creating" class="{{ $in }}" data-no-search>
                            <option value="Universal">Universal / lainnya</option>
                            <option value="Hikvision">Hikvision / HiLook</option>
                            <option value="Dahua">Dahua / Amcrest</option>
                            <option value="Imou">Imou</option>
                            <option value="EZVIZ">EZVIZ</option>
                            <option value="Bardi">Bardi</option>
                        </select>
                    </div>
                    <div class="min-w-0">
                        <label class="{{ $lb }}">Port RTSP</label>
                        <input type="number" min="1" max="65535" x-model.number="wiz.form.rtspPort" :disabled="wiz.scanning || wiz.creating" class="{{ $in }}">
                    </div>
                    <div class="min-w-0">
                        <label class="{{ $lb }}">Jumlah kanal</label>
                        <input type="number" min="1" max="64" x-model.number="wiz.form.channelCount" :disabled="wiz.scanning || wiz.creating" class="{{ $in }}">
                    </div>
                    <div class="min-w-0">
                        <label class="{{ $lb }}">Username</label>
                        <input type="text" x-model="wiz.form.username" :disabled="wiz.scanning || wiz.creating" class="{{ $in }}" autocomplete="off">
                    </div>
                    <div class="min-w-0">
                        <label class="{{ $lb }}">Password</label>
                        <div class="relative">
                            <input :type="wiz.showPassword ? 'text' : 'password'" x-model="wiz.form.password" :disabled="wiz.scanning || wiz.creating" class="{{ $in }} pr-9" autocomplete="new-password">
                            <button type="button" @click="wiz.showPassword = !wiz.showPassword" class="absolute right-0 top-0 h-full w-9 text-gray-400 hover:text-gray-600" tabindex="-1"><i class="fas" :class="wiz.showPassword ? 'fa-eye-slash' : 'fa-eye'"></i></button>
                        </div>
                    </div>
                </div>

                <button type="button" @click="wizScan('umum')" :disabled="wiz.scanning || wiz.creating" class="mt-5 w-full inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl text-sm font-medium text-white disabled:opacity-60" style="background:#1d4ed8">
                    <i class="fas fa-satellite-dish" :class="wiz.scanning && wiz.scanMode === 'umum' && 'fa-spin'"></i>
                    <span x-text="wiz.scanning && wiz.scanMode === 'umum' ? ('Memindai ' + wiz.form.channelCount + ' kanal…') : 'Pindai kanal'"></span>
                </button>
                <p x-show="wiz.scanning" class="mt-2 text-center text-[11px] text-gray-500">Mencari pola URL di kanal 1 dulu, lalu sisanya dipindai paralel.</p>
                <button type="button" @click="wizScan('hikvision')" :disabled="wiz.scanning || wiz.creating" class="mt-3 w-full inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl text-sm font-medium border border-blue-300 text-blue-700 hover:bg-blue-50 disabled:opacity-60">
                    <i class="fas fa-network-wired" :class="wiz.scanning && wiz.scanMode === 'hikvision' && 'fa-beat-fade'"></i>
                    <span x-text="wiz.scanning && wiz.scanMode === 'hikvision' ? 'Mendeteksi via protokol Hikvision…' : 'Deteksi Hikvision — Protokol SDK (port 8000)'"></span>
                </button>
                <p class="mt-2 text-center text-[11px] leading-relaxed text-gray-500">Khusus Hikvision / HiLook: memeriksa layanan SDK di port 8000, membaca daftar kanal langsung dari perangkat (ISAPI), lalu mencari port RTSP aktif otomatis — termasuk port tak lazim seperti 5540. Pakai bila pindai biasa tidak menemukan apa pun.</p>

                <template x-if="wiz.scan && !wiz.scanning">
                    <div class="mt-5">
                        <template x-if="wiz.scan.ok">
                            <div>
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <div class="flex flex-wrap items-center gap-2 text-xs">
                                        <i class="fas fa-check text-green-600"></i>
                                        <span class="font-semibold text-green-700" x-text="wizLive.length + ' dari ' + wiz.scan.channels.length + ' kanal aktif'"></span>
                                        <span x-show="wiz.scan.template" class="px-1.5 py-0.5 rounded border border-gray-200 font-mono text-[10px]" x-text="wiz.scan.template && wiz.scan.template.label"></span>
                                        <span x-show="wiz.scan.method === 'snapshot'" class="px-1.5 py-0.5 rounded border border-gray-200 text-[10px]">Snapshot ISAPI</span>
                                        <span class="text-gray-400" x-text="'· ' + ((wiz.scan.durationMs || 0) / 1000).toFixed(1) + ' dtk'"></span>
                                    </div>
                                    <button type="button" @click="wizToggleAll()" :disabled="wiz.creating" class="text-xs text-blue-700 hover:underline" x-text="wiz.selected.length === wizSelectable.length && wizSelectable.length ? 'Batal pilih semua' : 'Pilih semua'"></button>
                                </div>
                                <p x-show="wiz.scan.device && wiz.scan.device.model" class="mt-1.5 text-[11px] text-gray-500"
                                    x-text="wiz.scan.device ? [wiz.scan.device.model, wiz.scan.device.serialNumber ? 'SN ' + wiz.scan.device.serialNumber : null, wiz.scan.device.firmware ? 'Firmware ' + wiz.scan.device.firmware : null, wiz.scan.rtspPortDetected ? 'RTSP :' + wiz.scan.rtspPortDetected : null].filter(Boolean).join(' · ') : ''"></p>
                                <p x-show="wiz.scan.channels.some(c => wizRegistered[c.channel])" class="mt-2 text-[11px] text-gray-500"><i class="fas fa-circle-info mr-1"></i> Kanal bertanda "sudah terdaftar" sudah menjadi kamera dan tidak ditambahkan lagi.</p>
                                <p x-show="wizDead.length" class="mt-2 text-[11px] text-gray-500"><i class="fas fa-circle-info mr-1"></i> <span x-text="wizDead.length"></span> kanal tidak mengeluarkan stream — biasanya slot kosong. Tidak dicentang, tapi tetap bisa ditambahkan bila nanti dipasangi kamera.</p>
                                <div class="mt-3 grid grid-cols-1 sm:grid-cols-2 gap-2">
                                    <template x-for="ch in wiz.scan.channels" :key="ch.channel">
                                        <label class="flex items-center gap-2.5 rounded-lg border p-2.5 transition"
                                            :class="[wizChecked(ch.channel) ? 'border-blue-300 bg-blue-50' : 'border-gray-200 hover:bg-gray-50', (wiz.creating || wizRegistered[ch.channel]) ? 'opacity-60 cursor-not-allowed' : 'cursor-pointer']">
                                            <input type="checkbox" class="rounded text-blue-600" :checked="wizChecked(ch.channel)" :disabled="wiz.creating || !!wizRegistered[ch.channel]" @change="wizToggle(ch.channel)">
                                            <span class="min-w-0 flex-1">
                                                <span class="flex items-center gap-1.5">
                                                    <span class="text-xs font-bold text-gray-800" x-text="'CH' + String(ch.channel).padStart(2, '0')"></span>
                                                    <span class="w-2 h-2 rounded-full" :class="ch.ok ? 'bg-green-500' : 'bg-red-500'"></span>
                                                    <span x-show="ch.profileName" class="truncate text-[10px] text-gray-500" x-text="ch.profileName"></span>
                                                </span>
                                                <span class="mt-0.5 block truncate font-mono text-[10px] text-gray-500" x-text="ch.path || (ch.sourceType === 'SNAPSHOT' ? 'snapshot ISAPI' : '')"></span>
                                                <span x-show="wizRegistered[ch.channel]" class="block truncate text-[10px] text-blue-700" x-text="'sudah terdaftar: ' + (wizRegistered[ch.channel] || '')"></span>
                                                <span x-show="!wizRegistered[ch.channel] && ch.likelyEmpty" class="block truncate text-[10px] text-amber-600">kemungkinan kosong (NO VIDEO)</span>
                                                <span class="block truncate text-[10px]" :class="ch.ok ? 'text-gray-500' : 'text-gray-400'" x-text="ch.ok ? channelDetail(ch) : (ch.error || 'tidak ada sinyal')"></span>
                                            </span>
                                        </label>
                                    </template>
                                </div>
                            </div>
                        </template>
                        <template x-if="!wiz.scan.ok">
                            <div class="rounded-lg border border-red-200 bg-red-50 p-3 text-xs">
                                <p class="font-semibold text-red-700"><i class="fas fa-triangle-exclamation mr-1"></i> Tidak ada kanal yang ditemukan</p>
                                <p class="mt-1.5 font-mono leading-relaxed text-red-600" x-text="(wiz.scan.errors && (wiz.scan.errors.hikvision || wiz.scan.errors.tcp || wiz.scan.errors.probe || wiz.scan.errors.onvif)) || ''"></p>
                                <p x-show="wiz.scan.errors && wiz.scan.errors.rtsp" class="mt-1 font-mono text-red-600" x-text="wiz.scan.errors && wiz.scan.errors.rtsp"></p>
                                <p class="mt-2 text-gray-600">Periksa IP, port RTSP, username/password, dan pastikan RTSP aktif di perekam.</p>
                            </div>
                        </template>
                    </div>
                </template>
            </div>

            <div class="shrink-0 px-5 sm:px-6 py-3 border-t border-gray-100 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                <span class="text-xs text-gray-500" x-text="wiz.creating ? ('Membuat kamera ' + wiz.done + '/' + wiz.total + '…') : (wiz.selected.length ? wiz.selected.length + ' kanal dipilih' : '')"></span>
                <div class="flex justify-end gap-2">
                    <button type="button" @click="closeWizard()" :disabled="wiz.scanning || wiz.creating" class="px-4 py-2 rounded-lg text-sm border border-gray-300 text-gray-600 disabled:opacity-50">Batal</button>
                    <button type="button" @click="wizCreate()" :disabled="wiz.scanning || wiz.creating || !wiz.selected.length" class="px-4 py-2 rounded-lg text-sm text-white disabled:opacity-50" style="background:#1d4ed8">
                        <i x-show="wiz.creating" class="fas fa-circle-notch fa-spin mr-1"></i><span x-text="'Tambahkan ' + wiz.selected.length + ' kamera'"></span>
                    </button>
                </div>
            </div>
        </div>
    </div>

    {{-- ═════════════════ Modal: grup kamera ═════════════════ --}}
    <div x-show="grp.open" x-cloak class="fixed inset-0 z-[9999] flex items-center justify-center p-2 sm:p-4" style="background:rgba(0,0,0,.45)" @keydown.escape.window="grp.open && !grp.saving && (grp.open = false)">
        <div class="bg-white rounded-2xl shadow-xl w-full max-w-3xl flex flex-col overflow-hidden" style="max-height:92vh" @click.stop>
            <div class="shrink-0 px-5 sm:px-6 py-4 border-b border-gray-100 flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <h3 class="text-lg font-bold text-gray-800"><i class="fas fa-layer-group text-blue-600 mr-1"></i> Grup Kamera</h3>
                    <p class="text-xs text-gray-500 mt-0.5">Buat grup atau pilih grup yang ada, lalu centang kameranya dari DVR/NVR mana pun. Grup = field <span class="font-mono">site</span> kamera — sama dengan yang dipakai untuk <a href="{{ \Illuminate\Support\Facades\Route::has('cctv.access.index') ? route('cctv.access.index') : '#' }}" class="text-blue-600 hover:underline">Akses Kamera</a>.</p>
                </div>
                <button type="button" @click="!grp.saving && (grp.open = false)" class="p-2 -mr-2 text-gray-400 hover:text-gray-600"><i class="fas fa-xmark"></i></button>
            </div>

            <div class="min-h-0 flex-1 overflow-y-auto px-5 sm:px-6 py-4 space-y-4">
                <template x-if="groups.length">
                    <div>
                        <label class="{{ $lb }}">Grup yang sudah ada</label>
                        <div class="flex flex-wrap gap-1.5">
                            <template x-for="g in groups" :key="g.name">
                                <span class="inline-flex items-center gap-1">
                                    <button type="button" @click="grpPick(g)" class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg border text-[11px] font-medium"
                                        :class="grp.nama.trim() === g.name ? 'border-blue-600 bg-blue-600 text-white' : 'border-gray-300 text-gray-700 hover:bg-gray-50'">
                                        <span x-text="g.name"></span><span class="px-1 rounded text-[9px] tabular-nums" :class="grp.nama.trim() === g.name ? 'bg-blue-500' : 'bg-gray-100'" x-text="g.cameraCount ?? 0"></span>
                                    </button>
                                    <button x-show="(g.cameraCount ?? 0) === 0" type="button" @click="grpDelete(g)" class="w-6 h-6 rounded text-gray-400 hover:text-red-600 hover:bg-red-50" :title="'Hapus grup kosong ' + g.name"><i class="fas fa-trash text-[10px]"></i></button>
                                </span>
                            </template>
                        </div>
                    </div>
                </template>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                    <div class="min-w-0">
                        <label class="{{ $lb }}">Nama grup</label>
                        <input type="text" x-model="grp.nama" class="{{ $in }}" placeholder="mis. Gudang Belakang">
                    </div>
                    <div class="min-w-0">
                        <label class="{{ $lb }}">Profil grid Live View</label>
                        <select x-model="grp.gridProfile" @change="grp.profileTouched = true" class="{{ $in }}" data-no-search>
                            <option value="sub">Sub (ringan, disarankan)</option>
                            <option value="main">Main (kualitas penuh)</option>
                        </select>
                    </div>
                    <div class="min-w-0">
                        <label class="{{ $lb }}">Profil tampilan tunggal</label>
                        <select x-model="grp.singleProfile" @change="grp.profileTouched = true" class="{{ $in }}" data-no-search>
                            <option value="main">Main (kualitas penuh)</option>
                            <option value="sub">Sub (ringan)</option>
                        </select>
                    </div>
                </div>
                <p x-show="grpExisting" class="text-[11px] text-gray-500" x-text="grpExisting ? ('Grup ini sudah ada dan berisi ' + (grpExisting.cameraCount ?? 0) + ' kamera. Menyimpan akan menambahkan kamera yang dicentang' + (grp.profileTouched ? ' dan memperbarui profilnya.' : '.')) : ''"></p>

                <div>
                    <label class="{{ $lb }}">Kamera</label>
                    <p class="text-[11px] text-gray-500 mb-2">Dikelompokkan menurut perekam asalnya. Kamera yang ada di grup lain akan <b>dipindahkan</b> — satu kamera hanya berada di satu grup.</p>
                    <div class="space-y-3">
                        <template x-for="rec in perRecorder" :key="rec.key">
                            <div class="rounded-lg border border-gray-200 p-2.5">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="text-xs font-semibold text-gray-800 truncate" x-text="rec.label"></span>
                                    <button type="button" @click="grpToggleAll(rec.cameras)" :disabled="grp.saving" class="text-[10px] text-blue-700 hover:underline shrink-0" x-text="grpAllChecked(rec.cameras) ? 'Batal semua' : 'Pilih semua'"></button>
                                </div>
                                <div class="mt-1.5 grid grid-cols-1 sm:grid-cols-2 gap-1">
                                    <template x-for="cam in rec.cameras" :key="cam.id">
                                        <label class="flex cursor-pointer items-center gap-2 rounded-md border p-1.5" :class="grpChecked(cam.id) ? 'border-blue-300 bg-blue-50' : 'border-transparent hover:bg-gray-50'">
                                            <input type="checkbox" class="rounded text-blue-600" :checked="grpChecked(cam.id)" :disabled="grp.saving" @change="grpToggle(cam.id)">
                                            <span class="min-w-0 flex-1">
                                                <span class="block truncate text-[11px] font-medium text-gray-800" x-text="cam.name"></span>
                                                <span class="block truncate text-[10px] text-gray-500" x-text="(cam.site || 'Default') + (cam.site && grp.nama.trim() && cam.site !== grp.nama.trim() && grpChecked(cam.id) ? ' → akan dipindahkan' : '')"></span>
                                            </span>
                                        </label>
                                    </template>
                                </div>
                            </div>
                        </template>
                        <p x-show="!perRecorder.length" class="text-xs text-gray-500">Belum ada kamera. Tambahkan DVR/NVR atau kamera IP lebih dulu.</p>
                    </div>
                </div>
            </div>

            <div class="shrink-0 px-5 sm:px-6 py-3 border-t border-gray-100 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                <span class="text-xs text-gray-500" x-text="grp.saving ? ('Memindahkan ' + grp.done + '/' + grp.total + ' kamera…') : (grp.dipilih.length + ' kamera dipilih')"></span>
                <div class="flex justify-end gap-2">
                    <button type="button" @click="grp.open = false" :disabled="grp.saving" class="px-4 py-2 rounded-lg text-sm border border-gray-300 text-gray-600 disabled:opacity-50">Batal</button>
                    <button type="button" @click="grpSave()" :disabled="grp.saving || !grp.nama.trim()" class="px-4 py-2 rounded-lg text-sm text-white disabled:opacity-50" style="background:#1d4ed8">
                        <i class="fas" :class="grp.saving ? 'fa-circle-notch fa-spin' : 'fa-folder-plus'"></i> <span x-text="grpExisting ? 'Simpan Grup' : 'Buat Grup'"></span>
                    </button>
                </div>
            </div>
        </div>
    </div>

    {{-- ═════════════════ Modal: konfirmasi ═════════════════ --}}
    <div x-show="confirm.open" x-cloak class="fixed inset-0 z-[10000] flex items-center justify-center p-4" style="background:rgba(0,0,0,.45)" @click.self="!confirm.busy && (confirm.open = false)">
        <div class="bg-white rounded-2xl shadow-xl w-full max-w-md p-6">
            <div class="flex items-start gap-3">
                <span class="w-10 h-10 rounded-full flex items-center justify-center shrink-0" :class="confirm.danger ? 'bg-red-100 text-red-600' : 'bg-amber-100 text-amber-600'"><i class="fas" :class="confirm.danger ? 'fa-trash' : 'fa-rotate-right'"></i></span>
                <div class="min-w-0">
                    <h3 class="text-base font-bold text-gray-800" x-text="confirm.title"></h3>
                    <p class="text-sm text-gray-600 mt-1" x-text="confirm.message"></p>
                </div>
            </div>
            <div class="flex justify-end gap-2 mt-6">
                <button type="button" @click="confirm.open = false" :disabled="confirm.busy" class="px-4 py-2 rounded-lg text-sm border border-gray-300 text-gray-600">Batal</button>
                <button type="button" @click="runConfirm()" :disabled="confirm.busy" class="px-4 py-2 rounded-lg text-sm text-white disabled:opacity-60" :class="confirm.danger ? 'bg-red-600 hover:bg-red-700' : ''" :style="confirm.danger ? '' : 'background:#1d4ed8'">
                    <i x-show="confirm.busy" class="fas fa-circle-notch fa-spin mr-1"></i><span x-text="confirm.confirmText"></span>
                </button>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
@if (file_exists(public_path('js/cctv/player.js')))
<script src="{{ asset('js/cctv/player.js') }}?v={{ filemtime(public_path('js/cctv/player.js')) }}"></script>
@endif
<script src="{{ asset('js/cctv/cameras.js') }}?v={{ @filemtime(public_path('js/cctv/cameras.js')) }}"></script>
@endpush
