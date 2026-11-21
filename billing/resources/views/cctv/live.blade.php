@extends('layouts.app')

@section('title', 'Live View CCTV')

@section('content')
@include('cctv._bootstrap')

{{-- Gaya khusus petak video (gelap) + mode layar penuh. Kelas yang dirangkai di live.js
     tercantum di daftar safelist di bawah agar ikut ter-build oleh Tailwind. --}}
<style>
    .cl-tile, .cl-tile-box { aspect-ratio: 16 / 9; }
    .cl-tile { position: relative; background: #000; overflow: hidden; border-radius: .5rem; cursor: pointer; user-select: none; }
    .cl-tile .cl-hover { opacity: 0; transition: opacity .2s ease; }
    .cl-tile:hover .cl-hover, .cl-tile.show-ui .cl-hover { opacity: 1; }
    .cl-tile .cl-label { transition: opacity .2s ease; }
    .cl-tile:hover .cl-label, .cl-tile.show-ui .cl-label { opacity: 0; }
    .cl-tile.cl-audio { box-shadow: inset 0 0 0 2px rgba(59,130,246,.85); }
    .cl-tile:fullscreen { aspect-ratio: auto; width: 100vw; height: 100vh; border-radius: 0; }
    .cl-tile:fullscreen .cctvp video, .cl-tile:fullscreen .cctvp img.cctvp-img { object-fit: contain; }
    .cl-act { width: 1.75rem; height: 1.75rem; display: inline-flex; align-items: center; justify-content: center; border-radius: .375rem; color: rgba(255,255,255,.9); background: rgba(0,0,0,.45); font-size: .75rem; }
    .cl-act:hover { background: rgba(29,78,216,.9); color: #fff; }
    #cl-wall-wrap.cl-is-fs { background: #000; padding: 0; border-radius: 0; width: 100vw; height: 100vh; }
    #cl-wall-wrap.cl-is-fs #cl-wall { height: 100vh; gap: 1px; }
    #cl-wall-wrap.cl-is-fs .cl-tile, #cl-wall-wrap.cl-is-fs .cl-tile-box { aspect-ratio: auto; border-radius: 0; min-height: 0; height: 100%; }
    .cl-modal-video:fullscreen { width: 100vw; height: 100vh; aspect-ratio: auto; }
</style>

<div id="cctv-live" class="space-y-4">
    @include('cctv._nav')

    {{-- Judul + bel notifikasi --}}
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="min-w-0">
            <h1 class="text-2xl font-bold text-gray-800">Live View</h1>
            <p class="text-sm text-gray-500 mt-1">Pantau kamera secara langsung · <span id="cl-count">0 kamera</span></p>
        </div>
        <div class="flex items-center gap-2">
            <button type="button" id="cl-reload" class="inline-flex items-center gap-2 px-3 py-2 rounded-lg border border-gray-200 bg-white text-sm text-gray-600 hover:bg-gray-50" title="Muat ulang semua stream">
                <i class="fas fa-rotate-right"></i><span class="hidden sm:inline">Muat ulang</span>
            </button>
            <button type="button" id="cl-wall-btn" class="inline-flex items-center gap-2 px-3 py-2 rounded-lg text-sm font-medium text-white hover:opacity-90" style="background:#1d4ed8" title="Video wall layar penuh (ESC untuk keluar)">
                <i class="fas fa-expand"></i><span class="hidden sm:inline">Video Wall</span>
            </button>
            <div id="cl-bell-wrap" class="relative">
                <button type="button" id="cl-bell" class="relative w-10 h-10 rounded-lg border border-gray-200 bg-white text-gray-600 hover:bg-gray-50 flex items-center justify-center" title="Notifikasi kamera offline">
                    <i class="fas fa-bell"></i>
                    <span id="cl-bell-badge" class="absolute -top-1.5 -right-1.5 min-w-[1.1rem] h-[1.1rem] px-1 rounded-full bg-red-600 text-white text-[10px] font-bold flex items-center justify-center" style="display:none">0</span>
                </button>
                <div id="cl-bell-panel" class="hidden absolute right-0 mt-2 w-80 max-w-[calc(100vw-2rem)] bg-white rounded-xl border border-gray-100 shadow-lg z-50 overflow-hidden">
                    <div class="flex items-center justify-between px-4 py-3 border-b border-gray-100">
                        <div>
                            <p class="text-sm font-semibold text-gray-800">Notifikasi</p>
                            <p id="cl-bell-count" class="text-[11px] text-red-600"></p>
                        </div>
                        <button type="button" id="cl-bell-sound" class="w-8 h-8 rounded-lg text-gray-500 hover:bg-gray-100 flex items-center justify-center"><i class="fas fa-volume-high"></i></button>
                    </div>
                    <div id="cl-bell-list" class="max-h-80 overflow-y-auto"></div>
                </div>
            </div>
        </div>
    </div>

    {{-- Toolbar filter & tampilan --}}
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3 items-end">
            <div class="lg:col-span-2 min-w-0">
                <label for="cl-search" class="block text-xs font-medium text-gray-500 mb-1">Cari kamera</label>
                <div class="relative">
                    <i class="fas fa-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-xs"></i>
                    <input id="cl-search" type="search" placeholder="Nama, site, merek…" class="w-full min-w-0 border border-gray-300 rounded-lg pl-8 pr-3 py-2 text-sm">
                </div>
            </div>
            <div class="min-w-0">
                <label for="cl-site" class="block text-xs font-medium text-gray-500 mb-1">Site / Grup</label>
                <select id="cl-site" class="w-full min-w-0 border border-gray-300 rounded-lg px-3 py-2 text-sm"><option value="all">Semua site</option></select>
            </div>
            <div class="min-w-0">
                <label for="cl-status" class="block text-xs font-medium text-gray-500 mb-1">Status</label>
                <select id="cl-status" class="w-full min-w-0 border border-gray-300 rounded-lg px-3 py-2 text-sm">
                    <option value="all">Semua status</option>
                    <option value="online">Online</option>
                    <option value="offline">Offline</option>
                    <option value="disabled">Nonaktif</option>
                </select>
            </div>
            <div class="min-w-0">
                <label for="cl-quality" class="block text-xs font-medium text-gray-500 mb-1">Kualitas</label>
                <select id="cl-quality" class="w-full min-w-0 border border-gray-300 rounded-lg px-3 py-2 text-sm">
                    <option value="auto">Otomatis (grid = sub)</option>
                    <option value="main">Main stream (HD)</option>
                    <option value="sub">Sub stream (hemat)</option>
                </select>
            </div>
            <div class="min-w-0">
                <label for="cl-mode" class="block text-xs font-medium text-gray-500 mb-1">Mode stream</label>
                <select id="cl-mode" class="w-full min-w-0 border border-gray-300 rounded-lg px-3 py-2 text-sm"></select>
            </div>
        </div>
        <div class="mt-3 flex flex-wrap items-center gap-x-5 gap-y-2">
            <div class="flex items-center gap-1" role="group" aria-label="Ukuran grid">
                <span class="text-xs font-medium text-gray-500 mr-1">Grid</span>
                <button type="button" data-grid="1" class="px-2.5 py-1.5 rounded-lg border border-gray-200 bg-white text-gray-600 text-xs font-semibold" title="1 kamera"><i class="fas fa-square"></i> 1</button>
                <button type="button" data-grid="4" class="px-2.5 py-1.5 rounded-lg border border-gray-200 bg-white text-gray-600 text-xs font-semibold" title="2×2"><i class="fas fa-table-cells-large"></i> 4</button>
                <button type="button" data-grid="9" class="px-2.5 py-1.5 rounded-lg border border-gray-200 bg-white text-gray-600 text-xs font-semibold" title="3×3"><i class="fas fa-table-cells"></i> 9</button>
                <button type="button" data-grid="16" class="px-2.5 py-1.5 rounded-lg border border-gray-200 bg-white text-gray-600 text-xs font-semibold" title="4×4"><i class="fas fa-grip"></i> 16</button>
            </div>
            <label class="inline-flex items-center gap-2 text-sm text-gray-600" title="Tampilkan semua site dalam bagian terpisah (hanya saat 'Semua site')">
                <input id="cl-grouped" type="checkbox" class="rounded border-gray-300"> Kelompokkan per site
            </label>
            <label class="inline-flex items-center gap-2 text-sm text-gray-600">
                <input id="cl-ai" type="checkbox" class="rounded border-gray-300"> Kotak deteksi AI
            </label>
            <label class="inline-flex items-center gap-2 text-sm text-gray-600">
                <input id="cl-latency" type="checkbox" class="rounded border-gray-300"> Tampilkan latensi
            </label>
            <span class="text-xs text-gray-400 ml-auto"><i class="fas fa-circle-info mr-1"></i>Klik ganda petak = layar penuh · ESC keluar · ← → ganti halaman</span>
        </div>
    </div>

    {{-- Video wall --}}
    <div id="cl-wall-wrap" class="relative bg-gray-900 rounded-xl p-1.5">
        <div id="cl-wall" class="cl-wall grid gap-1.5"></div>
        <div id="cl-empty" class="py-16 text-center bg-white rounded-lg" style="display:none"></div>
        <div id="cl-wall-hud" class="absolute left-3 top-3 z-50 px-2.5 py-1 rounded-md bg-black/60 text-white text-xs font-semibold pointer-events-none" style="display:none"></div>
    </div>

    <div id="cl-pager" class="flex items-center justify-center gap-3" style="display:none">
        <button type="button" id="cl-prev" class="px-3 py-1.5 rounded-lg border border-gray-200 bg-white text-sm text-gray-600 hover:bg-gray-50 disabled:opacity-40"><i class="fas fa-chevron-left"></i> Sebelumnya</button>
        <span id="cl-page-info" class="text-sm text-gray-600"></span>
        <button type="button" id="cl-next" class="px-3 py-1.5 rounded-lg border border-gray-200 bg-white text-sm text-gray-600 hover:bg-gray-50 disabled:opacity-40">Berikutnya <i class="fas fa-chevron-right"></i></button>
    </div>
</div>

{{-- Template petak kamera --}}
<template id="cl-tile-tpl">
    <div class="cl-tile" data-id="">
        <div class="cl-video absolute inset-0"></div>
        <div class="cl-label pointer-events-none absolute left-2 bottom-2 z-30 flex items-center gap-1.5 max-w-[85%]">
            <span class="cl-dot w-1.5 h-1.5 rounded-full shrink-0 bg-gray-400"></span>
            <span class="cl-name2 truncate rounded bg-black/55 px-1.5 py-0.5 text-[11px] font-semibold text-white/90"></span>
        </div>
        <div class="cl-hover absolute inset-x-0 top-0 z-40 flex items-center gap-2 px-2.5 py-2 bg-gradient-to-b from-black/80 to-transparent">
            <span class="cl-dot w-2 h-2 rounded-full shrink-0 bg-gray-400"></span>
            <div class="min-w-0">
                <p class="cl-name text-xs font-semibold text-white truncate"></p>
                <p class="cl-site text-[10px] text-white/60 truncate"></p>
            </div>
            <span class="cl-rec ml-auto shrink-0 text-[10px] font-bold text-red-400" title="Merekam"><i class="fas fa-circle text-[7px]"></i> REC</span>
            <span class="cl-mode shrink-0 text-[10px] px-1.5 py-0.5 rounded bg-white/10 text-white/80"></span>
        </div>
        <div class="cl-hover absolute inset-x-0 bottom-0 z-40 flex items-center justify-end gap-1 px-2 py-2 bg-gradient-to-t from-black/80 to-transparent">
            <button type="button" data-act="mute" class="cl-act" title="Suara (hanya satu petak bersuara)"><i class="fas fa-volume-xmark"></i></button>
            <button type="button" data-act="snapshot" class="cl-act" title="Ambil snapshot"><i class="fas fa-camera"></i></button>
            <button type="button" data-act="ptz" class="cl-act" title="Kontrol PTZ"><i class="fas fa-arrows-up-down-left-right"></i></button>
            <button type="button" data-act="reload" class="cl-act" title="Sambung ulang"><i class="fas fa-rotate-right"></i></button>
            <button type="button" data-act="open" class="cl-act" title="Buka detail"><i class="fas fa-up-right-and-down-left-from-center"></i></button>
            <button type="button" data-act="fullscreen" class="cl-act" title="Layar penuh"><i class="fas fa-expand"></i></button>
        </div>
    </div>
</template>

{{-- Template bagian per site (mode "Kelompokkan per site") --}}
<template id="cl-section-tpl">
    <section class="cl-section" data-site="">
        <div class="flex items-center gap-2 px-1 pb-2 pt-1">
            <i class="fas fa-location-dot text-blue-400 text-xs"></i>
            <h2 class="cl-section-title text-sm font-semibold text-white"></h2>
            <span class="cl-section-meta text-[11px] text-white/50"></span>
        </div>
        <div class="cl-section-grid grid gap-1.5"></div>
    </section>
</template>

{{-- Modal detail kamera + PTZ --}}
<div id="cl-modal" class="fixed inset-0 z-[90] bg-black/70 items-center justify-center p-3 sm:p-6" style="display:none">
    <div class="bg-white rounded-xl shadow-xl w-full max-w-5xl max-h-full overflow-y-auto">
        <div class="flex items-center gap-3 px-5 py-3 border-b border-gray-100">
            <i class="fas fa-video" style="color:#1d4ed8"></i>
            <div class="min-w-0 flex-1">
                <p class="cl-modal-name text-base font-semibold text-gray-800 truncate"></p>
                <p class="cl-modal-site text-xs text-gray-500 truncate"></p>
            </div>
            <button type="button" data-mact="close" class="w-9 h-9 rounded-lg text-gray-500 hover:bg-gray-100 flex items-center justify-center" title="Tutup (ESC)"><i class="fas fa-xmark"></i></button>
        </div>
        <div class="cl-modal-video relative aspect-video bg-black"></div>
        <div class="px-5 py-3 border-t border-gray-100 flex flex-wrap items-center gap-2">
            <span class="cl-modal-clock text-xs font-mono text-gray-500 mr-auto"></span>
            <select class="cl-modal-quality border border-gray-300 rounded-lg px-2 py-1.5 text-xs">
                <option value="main">Main stream</option>
                <option value="sub">Sub stream</option>
            </select>
            <select class="cl-modal-mode border border-gray-300 rounded-lg px-2 py-1.5 text-xs"></select>
            <button type="button" data-mact="mute" class="px-3 py-1.5 rounded-lg border border-gray-200 bg-white text-xs text-gray-600 hover:bg-gray-50" title="Suara"><i class="fas fa-volume-xmark"></i></button>
            <button type="button" data-mact="snapshot" class="px-3 py-1.5 rounded-lg border border-gray-200 bg-white text-xs text-gray-600 hover:bg-gray-50"><i class="fas fa-camera"></i> Snapshot</button>
            <button type="button" data-mact="reload" class="px-3 py-1.5 rounded-lg border border-gray-200 bg-white text-xs text-gray-600 hover:bg-gray-50"><i class="fas fa-rotate-right"></i> Sambung ulang</button>
            <button type="button" data-mact="fullscreen" class="px-3 py-1.5 rounded-lg text-xs font-medium text-white hover:opacity-90" style="background:#1d4ed8"><i class="fas fa-expand"></i> Layar penuh</button>
        </div>
        <div class="cl-modal-error mx-5 mb-3 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-800" style="display:none"></div>
        <div class="px-5 pb-5 grid grid-cols-1 md:grid-cols-3 gap-5">
            <div class="cl-modal-metrics md:col-span-2 grid grid-cols-2 sm:grid-cols-3 gap-4"></div>
            <div class="cl-ptz" style="display:none"></div>
        </div>
    </div>
</div>

{{-- tailwind-safelist (kelas yang dirangkai di public/js/cctv/live.js):
     bg-blue-700 border-blue-700 text-white bg-white text-gray-600 opacity-50 hidden
     rounded-lg bg-gray-900/80 text-3xl text-gray-300 text-gray-200 mt-3 mt-2 mt-1 mt-0.5 text-sm text-xs font-semibold text-gray-700 text-gray-500 text-gray-400
     flex items-center gap-1 gap-3 gap-4 gap-1.5 text-[10px] uppercase tracking-wider text-gray-800 truncate font-medium
     w-full items-start px-4 py-3 text-left hover:bg-gray-50 border-b border-gray-100 last:border-0 text-red-500 min-w-0 flex-1 line-clamp-2 font-mono text-gray-300 self-center p-6 text-center
     w-10 h-10 border border-gray-200 hover:bg-blue-50 hover:text-blue-700 active:bg-blue-700 active:text-white justify-center touch-none
     rotate-45 rotate-[-45deg] mb-2 mr-1 ml-1 font-normal text-[11px] grid grid-cols-3 w-max flex-col space-y-5 gap-1.5
--}}
@endsection

@push('scripts')
<script src="{{ asset('js/cctv/player.js') }}?v={{ file_exists(public_path('js/cctv/player.js')) ? filemtime(public_path('js/cctv/player.js')) : 1 }}"></script>
<script src="{{ asset('js/cctv/live.js') }}?v={{ file_exists(public_path('js/cctv/live.js')) ? filemtime(public_path('js/cctv/live.js')) : 1 }}"></script>
@endpush
