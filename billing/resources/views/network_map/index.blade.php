@extends('layouts.app')
@section('title', 'Peta Jaringan')
@section('breadcrumb')
<span class="text-gray-600">Peta Jaringan</span>
@endsection

@push('styles')
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"/>
<style>
#network-map { height: 620px; width: 100%; z-index: 1; }
.leaflet-container { font-family: inherit; }

/* Topology line animations */
.line-pop-rtr  { stroke-dasharray: 14 6; animation: flow-topo 1.8s linear infinite; }
.line-rtr-olt  { stroke-dasharray: 14 6; animation: flow-topo 1.8s linear infinite; }
.line-olt-odc  { stroke-dasharray: 14 6; animation: flow-topo 2s linear infinite; }
.line-odc-odp  { stroke-dasharray: 16 6; animation: flow-odc 2s linear infinite; }
.line-cust     { stroke-dasharray: 12 7; } /* statis: animasi di ribuan garis membuat peta berat (repaint terus) */
.line-cust-sel { stroke-dasharray: 12 5; animation: flow-cust 0.7s linear infinite; }
/* Kabel fiber manual: garis solid + bayangan tipis agar warna terang (putih/kuning) tetap terlihat */
.line-fiber    { filter: drop-shadow(0 0 1.5px rgba(0,0,0,.55)); }
/* Garis interaksi transparan di atas kabel fiber — jangan ikut menebal saat hover */
.line-fiber-hit, .line-fiber-hit:hover { stroke-opacity: 0.03 !important; }

@keyframes flow-topo { from{stroke-dashoffset:0} to{stroke-dashoffset:-20} }
@keyframes flow-odc  { from{stroke-dashoffset:0} to{stroke-dashoffset:-22} }
@keyframes flow-cust { from{stroke-dashoffset:0} to{stroke-dashoffset:-19} }

/* Garis interaktif */
.leaflet-interactive { cursor: pointer; }
.leaflet-interactive:hover { stroke-opacity: 1 !important; }

/* Fullscreen */
#map-fullscreen-wrapper:fullscreen,
#map-fullscreen-wrapper:-webkit-full-screen,
#map-fullscreen-wrapper:-moz-full-screen {
    width: 100vw !important;
    height: 100vh !important;
    overflow: hidden !important;
}
#map-fullscreen-wrapper:fullscreen #network-map,
#map-fullscreen-wrapper:-webkit-full-screen #network-map,
#map-fullscreen-wrapper:-moz-full-screen #network-map {
    width: 100% !important;
    height: 100vh !important;
}

/* Customer pin icon */
.cust-pin { position:relative; width:22px; height:30px; }
.cust-pin-body {
    width:22px; height:22px; border-radius:50% 50% 50% 0;
    transform:rotate(-45deg); display:flex; align-items:center; justify-content:center;
    box-shadow:0 2px 6px rgba(0,0,0,.35);
}
.cust-pin-body i { transform:rotate(45deg); font-size:9px; color:#fff; }
.cust-pin-tail {
    position:absolute; bottom:0; left:50%; transform:translateX(-50%);
    width:0; height:0;
    border-left:5px solid transparent;
    border-right:5px solid transparent;
}
</style>
@endpush

@section('content')
<div class="space-y-4">

    {{-- Header --}}
    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Peta Jaringan</h1>
            <p class="text-gray-500 text-sm mt-1">Topologi POP → Router → OLT → ODC → ODP → Pelanggan</p>
        </div>
        <div class="flex gap-2 flex-wrap">
            <button id="btn-toggle-side" onclick="toggleSidePanel()"
                    class="inline-flex items-center gap-1.5 px-3 py-2 bg-white text-gray-700 text-sm font-medium rounded-xl border border-gray-200 hover:bg-gray-50" title="Sembunyikan/tampilkan legenda & statistik">
                <i class="fas fa-list-ul"></i>
                <span class="text-xs">Legenda</span>
                <i id="chevron-side" class="fas fa-chevron-left text-xs text-gray-400" style="transition:transform .2s;transform:rotate(180deg)"></i>
            </button>
            <div class="relative" x-data="{open:false}">
                <button @click="open=!open" class="inline-flex items-center gap-2 px-3 py-2 bg-white text-gray-700 text-sm font-medium rounded-xl border border-gray-200 hover:bg-gray-50">
                    <i class="fas fa-plus"></i> Tambah ke Peta <i class="fas fa-chevron-down text-xs"></i>
                </button>
                <div x-show="open" @click.away="open=false" class="absolute right-0 mt-1 bg-white border border-gray-200 rounded-xl shadow-lg py-1 w-44 z-50">
                    <button onclick="setAddMode('pop');$refs.menu&&($refs.menu.open=false)" class="w-full text-left px-4 py-2 text-sm text-gray-700 hover:bg-purple-50 hover:text-purple-700 flex items-center gap-2"><i class="fas fa-building w-4"></i> POP</button>
                    <button onclick="setAddMode('router')" class="w-full text-left px-4 py-2 text-sm text-gray-700 hover:bg-orange-50 hover:text-orange-700 flex items-center gap-2"><i class="fas fa-route w-4"></i> Router</button>
                    <button onclick="setAddMode('odc')" class="w-full text-left px-4 py-2 text-sm text-gray-700 hover:bg-blue-50 hover:text-blue-700 flex items-center gap-2"><i class="fas fa-box-open w-4"></i> ODC</button>
                    <button onclick="setAddMode('odp')" class="w-full text-left px-4 py-2 text-sm text-gray-700 hover:bg-amber-50 hover:text-amber-700 flex items-center gap-2"><i class="fas fa-code-branch w-4"></i> ODP</button>
                    <button onclick="setAddMode('jb')" class="w-full text-left px-4 py-2 text-sm text-gray-700 hover:bg-slate-100 hover:text-slate-800 flex items-center gap-2"><i class="fas fa-box w-4"></i> JB/Closure</button>
                </div>
            </div>
            <button id="btn-move" onclick="toggleMoveMode()"
                    class="inline-flex items-center gap-2 px-3 py-2 text-sm font-medium rounded-xl border border-gray-200 bg-white text-gray-700 hover:bg-purple-600 hover:text-white transition-colors">
                <i class="fas fa-up-down-left-right"></i> <span id="btn-move-label">Mode Geser</span>
            </button>
            <button id="btn-cable" onclick="toggleCableMode()"
                    class="inline-flex items-center gap-2 px-3 py-2 text-sm font-medium rounded-xl border border-gray-200 bg-white text-gray-700 hover:bg-cyan-600 hover:text-white transition-colors"
                    title="Tarik kabel fiber berwarna antar ODC/ODP/OLT/POP">
                <i class="fas fa-bezier-curve"></i> <span id="btn-cable-label">Tarik Kabel</span>
            </button>
            @if (Route::has('network-map.status'))
            <button id="btn-live" type="button" onclick="nmLiveToggle()" aria-pressed="false"
                    class="hidden inline-flex items-center gap-2 px-3 py-2 text-sm font-medium rounded-xl border border-gray-200 bg-white text-gray-700 hover:bg-gray-50 transition-colors"
                    title="Warnai pelanggan berdasarkan status online, isolir, tunggakan & tiket; tandai ODP terduga gangguan">
                <i class="fas fa-satellite-dish"></i> <span id="btn-live-label">Status Live</span>
            </button>
            @endif
            <div id="pppoe-status-badge" class="inline-flex items-center gap-1.5 px-3 py-2 bg-white text-gray-400 text-xs font-medium rounded-xl border border-gray-200" title="Status PPPoE otomatis refresh setiap 10 detik">
                <span id="pppoe-dot" class="w-2 h-2 rounded-full bg-gray-300 flex-shrink-0"></span>
                <span id="pppoe-label">PPPoE —</span>
                <span id="pppoe-countdown" class="text-gray-300">10s</span>
            </div>
            <button onclick="loadData()" class="inline-flex items-center gap-2 px-3 py-2 bg-white text-gray-700 text-sm font-medium rounded-xl border border-gray-200 hover:bg-gray-50">
                <i class="fas fa-rotate-right" id="icon-refresh"></i> Refresh
            </button>
            <button onclick="toggleFullscreen()" id="btn-fullscreen" class="inline-flex items-center gap-2 px-3 py-2 bg-white text-gray-700 text-sm font-medium rounded-xl border border-gray-200 hover:bg-gray-50" title="Fullscreen">
                <i class="fas fa-expand" id="icon-fullscreen"></i>
            </button>
            <button onclick="document.getElementById('modal-kml').classList.remove('hidden')"
                    class="inline-flex items-center gap-2 px-3 py-2 bg-white text-gray-700 text-sm font-medium rounded-xl border border-gray-200 hover:bg-emerald-50 hover:text-emerald-700 hover:border-emerald-200">
                <i class="fas fa-file-import"></i> Import KML/KMZ
            </button>
            <button onclick="openCoverageModal()"
                    class="inline-flex items-center gap-2 px-3 py-2 bg-white text-blue-700 text-sm font-medium rounded-xl border border-blue-200 hover:bg-blue-50">
                <i class="fas fa-map-location-dot"></i> Cek Coverage
            </button>
        </div>
    </div>

    {{-- Panel Cek Coverage: MENGAMBANG (bukan overlay penuh) supaya titik yg ditempel
         + ODP tetap TERLIHAT di peta. z-index inline tinggi (9999) agar di atas panel
         Leaflet (~1000); TIDAK pakai backdrop gelap agar peta tak tertutup. --}}
    <div id="modal-coverage" class="hidden fixed" style="z-index:9999;top:92px;right:20px;width:min(370px,calc(100vw - 32px))">
        <div class="bg-white rounded-2xl shadow-2xl border border-gray-200 overflow-hidden flex flex-col" style="max-height:80vh">
            <div class="flex items-center justify-between px-4 py-3 border-b border-gray-100 shrink-0 cursor-default">
                <h3 class="font-semibold text-gray-800 text-sm"><i class="fas fa-map-location-dot mr-2 text-blue-500"></i>Cek Coverage</h3>
                <button onclick="closeCoverageModal()" class="text-gray-400 hover:text-gray-600 text-lg leading-none">&times;</button>
            </div>
            <div class="p-4 space-y-3 overflow-y-auto">
                <div>
                    <label class="block text-xs font-semibold text-gray-700 mb-1">Link Google Maps atau Koordinat</label>
                    <div class="flex gap-2">
                        <input type="text" id="cov-input" placeholder="Tempel link / -6.2,106.8…"
                               class="flex-1 min-w-0 px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                               onkeydown="if(event.key==='Enter'){event.preventDefault();runCoverageCheck();}">
                        <button onclick="runCoverageCheck()" id="cov-btn"
                                class="px-3 py-2 bg-blue-600 text-white text-sm font-medium rounded-lg hover:bg-blue-700 whitespace-nowrap shrink-0">
                            <i class="fas fa-magnifying-glass"></i>
                        </button>
                    </div>
                    <p class="text-[11px] text-gray-400 mt-1">Titik yang ditempel, 5 ODP &amp; 10 pelanggan terdekat (beserta redaman) ditandai di peta.</p>
                </div>
                <div id="cov-status" class="hidden text-xs"></div>
                <div id="cov-result" class="hidden space-y-2"></div>
            </div>
        </div>
    </div>

    {{-- Modal Import KML --}}
    <div id="modal-kml" class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-2xl w-full max-w-md shadow-2xl overflow-hidden">
            <div class="flex items-center justify-between px-5 py-3 border-b border-gray-100">
                <h3 class="font-semibold text-gray-800"><i class="fas fa-file-import mr-2 text-emerald-500"></i>Import KML / KMZ</h3>
                <button onclick="document.getElementById('modal-kml').classList.add('hidden')" class="text-gray-400 hover:text-gray-600 text-lg">&times;</button>
            </div>
            <form method="POST" action="{{ route('network-map.kml-import') }}" enctype="multipart/form-data" class="p-5 space-y-3">
                @csrf
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Nama Layer (opsional)</label>
                    <input type="text" name="layer_name" maxlength="100"
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm"
                           placeholder="Default: nama file">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">File KML / KMZ <span class="text-red-500">*</span></label>
                    <input type="file" name="kml_file" accept=".kml,.kmz,application/vnd.google-earth.kml+xml,application/vnd.google-earth.kmz" required
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm">
                    <p class="text-[11px] text-gray-400 mt-1">Maksimal 20 MB. Hanya placemark Point yang akan diimpor.</p>
                </div>
                <div class="flex gap-2 pt-2">
                    <button type="button" onclick="document.getElementById('modal-kml').classList.add('hidden')"
                            class="flex-1 px-3 py-2 border border-gray-300 text-gray-700 text-sm rounded-lg hover:bg-gray-50">Batal</button>
                    <button type="submit" class="flex-1 px-3 py-2 bg-emerald-600 text-white text-sm font-medium rounded-lg hover:bg-emerald-700">
                        <i class="fas fa-upload mr-1"></i> Import
                    </button>
                </div>
            </form>

            @if (!empty($kmlLayers) && $kmlLayers->isNotEmpty())
            <div class="px-5 pb-5">
                <p class="text-xs font-semibold text-gray-500 uppercase mb-2">Layer Tersimpan</p>
                <div class="space-y-1 max-h-40 overflow-y-auto">
                    @foreach ($kmlLayers as $kl)
                    <div class="flex items-center justify-between px-3 py-1.5 bg-gray-50 rounded-lg">
                        <div class="text-xs">
                            <span class="font-medium text-gray-800">{{ $kl->layer }}</span>
                            <span class="text-gray-400">· {{ $kl->cnt }} pin</span>
                        </div>
                        <form method="POST" action="{{ route('network-map.kml-delete-layer', urlencode($kl->layer)) }}"
                              onsubmit="return confirm('Hapus layer {{ $kl->layer }} ({{ $kl->cnt }} pin)?')">
                            @csrf @method('DELETE')
                            <button class="text-red-500 hover:text-red-700 text-xs" title="Hapus layer"><i class="fas fa-trash"></i></button>
                        </form>
                    </div>
                    @endforeach
                </div>
            </div>
            @endif
        </div>
    </div>

    {{-- Mode banner --}}
    <div id="banner-mode" class="hidden bg-blue-50 border border-blue-200 rounded-xl px-4 py-2.5 flex items-center justify-between">
        <p class="text-sm text-blue-700" id="banner-text"></p>
        <button onclick="cancelMode()" class="text-blue-500 hover:text-blue-700 text-sm font-medium">Batal</button>
    </div>
    <div id="banner-connect" class="hidden bg-green-50 border border-green-200 rounded-xl px-4 py-2.5 flex items-center justify-between">
        <p class="text-sm text-green-700" id="connect-text"></p>
        <button onclick="stopConnect()" class="text-green-600 hover:text-green-800 text-sm font-medium">Selesai</button>
    </div>
    <div id="banner-cable" class="hidden bg-cyan-50 border border-cyan-200 rounded-xl px-4 py-2.5 flex items-center justify-between gap-3">
        <p class="text-sm text-cyan-700" id="cable-text"></p>
        <div class="flex items-center gap-3 flex-shrink-0">
            <button onclick="finishCablePath()" id="btn-cable-finish" class="hidden px-3 py-1 bg-cyan-600 text-white text-sm font-semibold rounded-lg hover:bg-cyan-700">
                <i class="fas fa-check mr-1"></i>Simpan Jalur
            </button>
            <button onclick="stopCableMode()" class="text-cyan-600 hover:text-cyan-800 text-sm font-medium">Selesai</button>
        </div>
    </div>

    <div class="flex gap-4">

        {{-- Side panel --}}
        <div id="side-panel" class="w-64 flex-shrink-0 space-y-3" style="display:none">

            {{-- Legend --}}
            <div id="card-legend" class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
                <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide mb-3">Legenda Topologi</p>
                <div class="space-y-2 text-sm">
                    <div class="flex items-center gap-2">
                        <span class="w-5 h-5 rounded-lg flex-shrink-0 flex items-center justify-center text-white" style="background:#7c3aed;font-size:9px"><i class="fas fa-building"></i></span>
                        <div><span class="text-gray-700">POP</span><br><span class="text-gray-400 text-xs">klik → tampilkan Router</span></div>
                    </div>
                    <div class="flex items-center gap-2">
                        <span class="w-5 h-5 rounded-lg flex-shrink-0 flex items-center justify-center text-white" style="background:#ea580c;font-size:9px"><i class="fas fa-route"></i></span>
                        <div><span class="text-gray-700">Router</span><br><span class="text-gray-400 text-xs">klik → tampilkan OLT</span></div>
                    </div>
                    <div class="flex items-center gap-2">
                        <span class="w-5 h-5 rounded-lg flex-shrink-0 flex items-center justify-center text-white" style="background:#16a34a;font-size:9px"><i class="fas fa-network-wired"></i></span>
                        <span class="text-gray-700">OLT</span>
                    </div>
                    <div class="flex items-center gap-2">
                        <span class="w-5 h-5 rounded-lg flex-shrink-0 flex items-center justify-center text-white" style="background:#3b82f6;font-size:9px"><i class="fas fa-box-open"></i></span>
                        <span class="text-gray-700">ODC</span>
                    </div>
                    <div class="flex items-center gap-2">
                        <span class="w-5 h-5 rounded-full flex-shrink-0 flex items-center justify-center text-white" style="background:#f59e0b;font-size:9px"><i class="fas fa-code-branch"></i></span>
                        <span class="text-gray-700">ODP</span>
                    </div>
                    <div class="flex items-center gap-2">
                        <span class="w-5 h-5 rounded-lg flex-shrink-0 flex items-center justify-center text-white" style="background:#334155;font-size:9px"><i class="fas fa-box"></i></span>
                        <div><span class="text-gray-700">JB/Closure</span><br><span class="text-gray-400 text-xs">titik sambungan kabel</span></div>
                    </div>
                    <hr class="border-gray-100 my-1">
                    <div class="flex items-center gap-2">
                        <span class="w-4 h-4 rounded-full" style="background:#22c55e"></span> Aktif
                    </div>
                    <div class="flex items-center gap-2">
                        <span class="w-4 h-4 rounded-full" style="background:#f97316"></span> Suspended
                    </div>
                    <div class="flex items-center gap-2">
                        <span class="w-4 h-4 rounded-full" style="background:#6b7280"></span> Disconnected
                    </div>
                    <hr class="border-gray-100 my-1">
                    <p class="text-xs font-semibold text-gray-400 uppercase tracking-wide">PPPoE</p>
                    <div class="flex items-center gap-2">
                        <span class="w-4 h-4 rounded-full border-2" style="background:#22c55e;border-color:#15803d"></span> Online
                    </div>
                    <div class="flex items-center gap-2">
                        <span class="w-4 h-4 rounded-full border-2" style="background:#ef4444;border-color:#991b1b"></span> Offline
                    </div>
                    <div class="flex items-center gap-2">
                        <span style="display:inline-block;width:20px;height:3px;background:#22c55e;border-radius:2px"></span>
                        <span class="text-sm text-gray-700">Garis Online</span>
                    </div>
                    <div class="flex items-center gap-2">
                        <span style="display:inline-block;width:20px;height:3px;background:#ef4444;border-radius:2px;border-top:2px dashed #ef4444"></span>
                        <span class="text-sm text-gray-700">Garis Offline</span>
                    </div>
                </div>
            </div>

            {{-- Legenda kabel fiber --}}
            <div id="card-fiber" class="hidden bg-white rounded-xl border border-gray-100 shadow-sm p-4">
                <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide mb-3">
                    <i class="fas fa-bezier-curve mr-1 text-cyan-600"></i> Kabel Fiber
                </p>
                <div id="fiber-legend" class="space-y-1.5 max-h-48 overflow-y-auto text-sm"></div>
            </div>

            {{-- Stats --}}
            <div id="card-stats" class="bg-white rounded-xl border border-gray-100 shadow-sm p-4 space-y-2">
                <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide mb-2">Statistik</p>
                <div class="flex justify-between text-sm"><span class="text-gray-500">POP</span><span class="font-semibold" id="stat-pop">—</span></div>
                <div class="flex justify-between text-sm"><span class="text-gray-500">Router</span><span class="font-semibold" id="stat-router">—</span></div>
                <div class="flex justify-between text-sm"><span class="text-gray-500">OLT</span><span class="font-semibold" id="stat-olt">—</span></div>
                <div class="flex justify-between text-sm"><span class="text-gray-500">ODC</span><span class="font-semibold" id="stat-odc">—</span></div>
                <div class="flex justify-between text-sm"><span class="text-gray-500">ODP</span><span class="font-semibold" id="stat-odp">—</span></div>
                <div class="flex justify-between text-sm"><span class="text-gray-500">JB/Closure</span><span class="font-semibold" id="stat-jb">—</span></div>
                <div class="flex justify-between text-sm"><span class="text-gray-500">Pelanggan di peta</span><span class="font-semibold" id="stat-cust">—</span></div>
                <div class="flex justify-between text-sm"><span class="text-gray-500">Terhubung ODP</span><span class="font-semibold text-green-600" id="stat-conn">—</span></div>
            </div>

            {{-- POP detail panel --}}
            <div id="pop-panel" class="hidden bg-white rounded-xl border border-purple-200 shadow-sm p-4 space-y-3">
                <div class="flex items-center justify-between">
                    <p class="text-sm font-bold text-purple-700"><i class="fas fa-building mr-1"></i> <span id="pop-panel-name"></span></p>
                    <button onclick="closePopPanel()" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times text-xs"></i></button>
                </div>
                <div class="grid grid-cols-2 gap-2">
                    <div>
                        <p class="text-xs font-semibold text-orange-600 mb-1.5 flex items-center gap-1">
                            <i class="fas fa-route"></i> Router
                        </p>
                        <div id="pop-rtr-list" class="space-y-1 max-h-36 overflow-y-auto"></div>
                    </div>
                    <div>
                        <p class="text-xs font-semibold text-green-600 mb-1.5 flex items-center gap-1">
                            <i class="fas fa-network-wired"></i> OLT
                        </p>
                        <div id="pop-olt-list" class="space-y-1 max-h-36 overflow-y-auto"></div>
                    </div>
                </div>
                <button onclick="openConnectTopoModal()"
                        class="w-full py-1.5 text-xs font-semibold bg-purple-600 text-white rounded-lg hover:bg-purple-700">
                    <i class="fas fa-link mr-1"></i> Hubungkan OLT ↔ Router
                </button>
            </div>

            {{-- ODP detail panel --}}
            <div id="odp-panel" class="hidden bg-white rounded-xl border border-amber-200 shadow-sm p-4 space-y-3">
                <div class="flex items-center justify-between">
                    <p class="text-sm font-bold text-amber-700"><i class="fas fa-code-branch mr-1"></i> <span id="odp-panel-name"></span></p>
                    <button onclick="deselectOdp()" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times text-xs"></i></button>
                </div>
                <div class="text-xs text-gray-500 space-y-1" id="odp-panel-info"></div>
                <button onclick="startConnect()"
                        class="w-full py-1.5 text-xs font-semibold bg-green-600 text-white rounded-lg hover:bg-green-700">
                    <i class="fas fa-link mr-1"></i> Hubungkan Pelanggan
                </button>
                <div>
                    <p class="text-xs font-semibold text-gray-500 mb-1">Pelanggan terhubung:</p>
                    <div id="odp-cust-list" class="space-y-1 max-h-48 overflow-y-auto"></div>
                </div>
            </div>
        </div>

        {{-- Map --}}
        <div class="flex-1">
            <div id="map-fullscreen-wrapper" class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
                <div id="network-map"></div>
            </div>
        </div>
    </div>
</div>

{{-- Modal hubungkan OLT ke Router --}}
<div id="modal-connect-topo" class="hidden fixed inset-0 flex items-center justify-center p-4" style="z-index:9999;background:rgba(0,0,0,0.5)">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-sm">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100">
            <h3 class="font-bold text-gray-800"><i class="fas fa-link mr-2 text-purple-600"></i>Hubungkan OLT ke Router</h3>
            <button onclick="closeConnectTopoModal()" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
        </div>
        <div class="p-6 space-y-4">
            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5"><i class="fas fa-network-wired text-green-600 mr-1"></i> OLT</label>
                <select id="topo_olt_id" class="w-full px-3 py-2.5 border border-gray-300 rounded-xl text-sm bg-white focus:outline-none focus:ring-2 focus:ring-purple-500">
                    <option value="">-- Pilih OLT --</option>
                </select>
            </div>
            <div class="flex items-center justify-center gap-2 text-gray-400 text-sm">
                <div class="flex-1 border-t border-dashed border-gray-200"></div>
                <i class="fas fa-arrow-down text-purple-400"></i>
                <div class="flex-1 border-t border-dashed border-gray-200"></div>
            </div>
            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5"><i class="fas fa-route text-orange-500 mr-1"></i> Router</label>
                <select id="topo_rtr_id" class="w-full px-3 py-2.5 border border-gray-300 rounded-xl text-sm bg-white focus:outline-none focus:ring-2 focus:ring-purple-500">
                    <option value="">-- Putuskan koneksi --</option>
                </select>
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <button onclick="closeConnectTopoModal()" class="px-4 py-2 text-sm text-gray-600 border border-gray-200 rounded-xl hover:bg-gray-50">Batal</button>
                <button onclick="doConnectTopo()" class="px-4 py-2 text-sm bg-purple-600 text-white rounded-xl hover:bg-purple-700 font-semibold">Simpan</button>
            </div>
        </div>
    </div>
</div>

{{-- Modal tambah elemen di peta --}}
<div id="modal-place" class="hidden fixed inset-0 flex items-center justify-center p-4" style="z-index:9999;background:rgba(0,0,0,0.5)">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-md">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100">
            <h3 class="font-bold text-gray-800" id="modal-place-title">Tambah</h3>
            <button onclick="closePlaceModal()" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
        </div>
        <form id="form-place" method="POST" action="" class="p-6 space-y-3">
            @csrf
            <input type="hidden" name="latitude"  id="place_lat">
            <input type="hidden" name="longitude" id="place_lng">
            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Nama <span class="text-red-500">*</span></label>
                <input type="text" name="name" id="place_name" required
                       class="w-full px-3 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>
            {{-- ODC: pilih OLT induk --}}
            <div id="place_olt_wrap" class="hidden">
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">OLT Induk</label>
                <select name="olt_device_id" id="place_olt_id"
                        class="w-full px-3 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                    <option value="">-- Tidak ada --</option>
                    @foreach($olts as $olt)
                    <option value="{{ $olt->id }}">{{ $olt->name }}</option>
                    @endforeach
                </select>
            </div>
            {{-- ODP: pilih ODC induk --}}
            <div id="place_odc_wrap" class="hidden">
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">ODC Induk</label>
                <select name="odc_id" id="place_odc_id"
                        class="w-full px-3 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                    <option value="">-- Tidak ada --</option>
                    @foreach($odcs as $odc)
                    <option value="{{ $odc->id }}">{{ $odc->name }}</option>
                    @endforeach
                </select>
            </div>
            {{-- Router: pilih POP induk --}}
            <div id="place_pop_wrap" class="hidden">
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">POP Induk</label>
                <select name="pop_id" id="place_pop_id"
                        class="w-full px-3 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                    <option value="">-- Tidak ada --</option>
                    @foreach($pops as $pop)
                    <option value="{{ $pop->id }}">{{ $pop->name }}</option>
                    @endforeach
                </select>
            </div>
            {{-- Kapasitas hanya untuk ODC/ODP --}}
            <div id="place_cap_wrap" class="hidden">
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Kapasitas</label>
                <input type="number" name="capacity" value="8" min="1" id="place_capacity"
                       class="w-full px-3 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>
            <p class="text-xs font-mono text-gray-400" id="place_coords_display"></p>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="closePlaceModal()"
                        class="px-4 py-2 text-sm text-gray-600 border border-gray-200 rounded-xl hover:bg-gray-50">Batal</button>
                <button type="submit" class="px-4 py-2 text-sm bg-blue-600 text-white rounded-xl hover:bg-blue-700">Simpan</button>
            </div>
        </form>
    </div>
</div>

{{-- Modal kabel fiber (buat / edit) — DI TENGAH layar, tanpa overlay gelap agar peta tetap terlihat --}}
<div id="modal-fiber" class="hidden fixed bg-white rounded-2xl shadow-2xl border border-gray-200"
     style="z-index:9999;width:340px;top:50%;left:50%;transform:translate(-50%,-50%)">
    <div class="flex items-center justify-between px-4 py-2.5 border-b border-gray-100">
        <h3 class="font-bold text-gray-800 text-sm"><i class="fas fa-bezier-curve mr-1.5 text-cyan-600"></i>Kabel Fiber</h3>
        <button onclick="closeFiberModal()" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
    </div>
    <div class="p-4 space-y-3">
        <div class="bg-cyan-50 border border-cyan-100 rounded-lg px-2 py-1.5 text-[11px] text-gray-700 text-center leading-snug" id="fiber-fromto"></div>
        <div>
            <label class="block text-xs font-semibold text-gray-700 mb-1">Tambah Warna Isi Kabel</label>
            <div class="flex items-center gap-2">
                <div id="fiber-swatches" class="flex flex-wrap gap-1 flex-1"></div>
                <input type="color" id="fiber-color-custom" value="#2563eb" title="Tambah warna lain (custom)"
                       onchange="addCustomCore(this.value)"
                       class="w-6 h-6 border border-gray-300 rounded cursor-pointer p-px flex-shrink-0">
            </div>
        </div>
        <div>
            <label class="block text-xs font-semibold text-gray-700 mb-1">Isi Kabel (core) — beri nama tiap warna</label>
            <div id="fiber-core-list" class="space-y-1 max-h-44 overflow-y-auto"></div>
        </div>
        <div>
            <label class="block text-xs font-semibold text-gray-700 mb-1">Nama Kabel (opsional)</label>
            <input type="text" id="fiber-label" maxlength="100" placeholder="mis. Distribusi Jalur Timur"
                   class="w-full px-2.5 py-1.5 border border-gray-300 rounded-lg text-xs focus:outline-none focus:ring-1 focus:ring-cyan-500">
        </div>
        <div class="flex justify-end gap-2">
            <button onclick="closeFiberModal()" class="px-4 py-1.5 text-xs text-gray-600 border border-gray-200 rounded-lg hover:bg-gray-50">Batal</button>
            <button onclick="saveFiberModal()" class="px-4 py-1.5 text-xs bg-cyan-600 text-white rounded-lg hover:bg-cyan-700 font-semibold">Simpan</button>
        </div>
    </div>
</div>

{{-- Input file tersembunyi utk upload foto ODP/ODC/JB dari popup peta --}}
<input type="file" id="nm-photo-input" accept="image/*" class="hidden" onchange="uploadNmPhoto(this)">

{{-- Panel kecil melayang saat menarik jalur kabel: preview jarak + Simpan/Batal --}}
<div id="cable-draw-panel" class="hidden fixed bg-white rounded-xl shadow-2xl border border-cyan-200"
     style="z-index:9998;left:50%;bottom:60px;transform:translateX(-50%)">
    <div class="flex items-center gap-3 px-3 py-2">
        <i class="fas fa-ruler text-cyan-600 text-xs"></i>
        <span class="text-xs text-gray-700 whitespace-nowrap" id="cable-draw-info">0 titik</span>
        <button onclick="finishCablePath()" id="cable-draw-save"
                class="px-3 py-1 bg-cyan-600 text-white text-xs font-semibold rounded-lg hover:bg-cyan-700 disabled:opacity-40 disabled:cursor-not-allowed">
            <i class="fas fa-check mr-1"></i>Simpan
        </button>
        <button onclick="cancelCablePath()" class="px-3 py-1 text-xs text-gray-600 border border-gray-200 rounded-lg hover:bg-gray-50">Batal</button>
    </div>
</div>

{{-- Modal tanam titik (ODP/ODC/JB) di atas kabel + pilih 1 warna core --}}
<div id="modal-fiber-point" class="hidden fixed bg-white rounded-2xl shadow-2xl border border-gray-200"
     style="z-index:9999;width:300px;top:50%;left:50%;transform:translate(-50%,-50%)">
    <div class="flex items-center justify-between px-4 py-2.5 border-b border-gray-100">
        <h3 class="font-bold text-gray-800 text-sm" id="fiber-point-title"><i class="fas fa-plus mr-1.5 text-cyan-600"></i>Tanam Titik</h3>
        <button onclick="closeFiberPointModal()" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
    </div>
    <div class="p-4 space-y-3">
        <div>
            <label class="block text-xs font-semibold text-gray-700 mb-1">Nama <span class="text-red-500">*</span></label>
            <input type="text" id="fiber-point-name" maxlength="100" placeholder="mis. ODP-TIMUR-05"
                   class="w-full px-2.5 py-1.5 border border-gray-300 rounded-lg text-xs focus:outline-none focus:ring-1 focus:ring-cyan-500">
        </div>
        <div>
            <label class="block text-xs font-semibold text-gray-700 mb-1" id="fiber-point-core-label">Konek ke Warna Core <span class="text-red-500">*</span></label>
            <div id="fiber-point-cores" class="flex flex-wrap gap-1.5"></div>
            <p class="text-[10px] text-gray-400 mt-1">Warna pudar = core sudah terpakai titik lain.</p>
        </div>
        <div class="flex justify-end gap-2">
            <button onclick="closeFiberPointModal()" class="px-4 py-1.5 text-xs text-gray-600 border border-gray-200 rounded-lg hover:bg-gray-50">Batal</button>
            <button onclick="saveFiberPoint()" class="px-4 py-1.5 text-xs bg-cyan-600 text-white rounded-lg hover:bg-cyan-700 font-semibold">Simpan</button>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
{{-- Offset garis paralel (px, mengikuti zoom) utk kabel fiber multi-core --}}
<script src="https://unpkg.com/leaflet-polylineoffset@1.1.1/leaflet.polylineoffset.js"></script>
<script>
const CSRF          = window.csrfToken;
const URL_DATA      = '{{ route('network-map.data') }}';
const URL_ASSIGN    = '{{ route('network-map.assign') }}';
const URL_POS       = '{{ route('network-map.update-position') }}';
const URL_ODC_STORE = '{{ route('odcs.store') }}';
const URL_ODP_STORE = '{{ route('odps.store') }}';
const URL_POP_STORE = '{{ route('pops.store') }}';
const URL_RTR_STORE   = '{{ route('network-routers.store') }}';
const URL_TOPO_CONNECT= '{{ route('network-map.connect-topology') }}';
const URL_PPPOE_ACTIVE= '{{ route('customers.active-pppoe') }}';
const URL_CUST_INFO   = '{{ url('network-map/customer-info') }}';
const TR069_BASE      = '{{ url('genieacs/customer-device') }}';
const URL_FIBER_BASE  = '{{ url('network-map/fiber-links') }}';
const URL_JB_STORE    = '{{ route('network-map.joint-boxes.store') }}';
const URL_JB_BASE     = '{{ url('network-map/joint-boxes') }}';
const URL_NM_PHOTO    = '{{ route('network-map.photo') }}';

let map;
// Layer groups (bottom → top order added to map)
let topoLineLayer, odcLineLayer, fiberLineLayer, lineLayer;
let popLayer, rtrLayer, oltLayer, odcLayer, odpLayer, jbLayer, custLayer, handleLayer;

let odpMarkers = {}, custMarkers = {}, odcMarkers = {}, oltMarkers = {}, rtrMarkers = {}, popMarkers = {}, jbMarkers = {};
let allData    = { pops:[], routers:[], olts:[], odcs:[], odps:[], customers:[], joint_boxes:[], fiber_links:[] };
let allLines   = [];
let selectedOdp = null;
let addMode     = null;
let connectMode = false;
let cableMode   = false;   // mode tarik kabel fiber
let cableSource = null;    // titik asal kabel {type, id, name}
let moveMode        = false;
let expandedPops    = new Set();
let initialLoadDone = false;
let selectedPop     = null;
let pppoeOnlineSet   = new Set(); // username yang sedang online
let pppoeSessionData = {};        // username → {address, uptime, caller}
let pppoeInterval    = null;
let pppoeCountdown   = 10;
let countdownTimer   = null;
let pppoeFetching    = false;

// ─── PPPoE status ──────────────────────────────────────────────────────────
async function fetchPppoeStatus() {
    if (pppoeFetching) return;
    pppoeFetching = true;
    setPppoeDot('loading');
    try {
        const res = await fetch(URL_PPPOE_ACTIVE);
        const data = await res.json();
        pppoeOnlineSet   = new Set(data.online || []);
        pppoeSessionData = data.sessions || {};
        applyPppoeColors();
        const mapCusts = (allData.customers||[]).filter(c => c.pppoe_username && c.lat && c.lng);
        const on  = mapCusts.filter(c => pppoeOnlineSet.has(c.pppoe_username)).length;
        const off = mapCusts.filter(c => !pppoeOnlineSet.has(c.pppoe_username)).length;
        document.getElementById('pppoe-label').innerHTML =
            `<span style="color:#16a34a;font-weight:700">${on} on</span> / <span style="color:#ef4444;font-weight:700">${off} off</span>`;
        setPppoeDot('ok');
    } catch(e) {
        document.getElementById('pppoe-label').textContent = 'Gagal';
        setPppoeDot('error');
    } finally {
        pppoeFetching = false;
        resetCountdown();
    }
}

function setPppoeDot(state) {
    const dot = document.getElementById('pppoe-dot');
    dot.className = 'w-2 h-2 rounded-full flex-shrink-0 ' + ({
        loading: 'bg-yellow-400 animate-pulse',
        ok:      'bg-green-500',
        error:   'bg-red-500',
    }[state] || 'bg-gray-300');
}

function resetCountdown() {
    pppoeCountdown = 10;
    clearInterval(countdownTimer);
    countdownTimer = setInterval(() => {
        pppoeCountdown--;
        const el = document.getElementById('pppoe-countdown');
        if (el) el.textContent = pppoeCountdown + 's';
        if (pppoeCountdown <= 0) {
            clearInterval(countdownTimer);
            fetchPppoeStatus();
        }
    }, 1000);
}

function startPppoeLoop() {
    fetchPppoeStatus();
}

function stopPppoeLoop() {
    clearInterval(countdownTimer);
    const el = document.getElementById('pppoe-countdown');
    if (el) el.textContent = '—';
}

document.addEventListener('visibilitychange', () => {
    if (document.hidden) stopPppoeLoop();
    else startPppoeLoop();
});

// Dipanggil tiap 10 detik (polling PPPoE). Versi lama: setIcon ke SEMUA marker
// (bangun ulang DOM ribuan pin) + .find() per garis (O(garis × pelanggan)) +
// filter per ODP — membuat peta tersendat tiap polling. Sekarang: indeks by id,
// dan ikon hanya diganti bila status online-nya BERUBAH.
// setIcon di luar applyPppoeColors → hapus cache status agar polling berikutnya
// menerapkan ulang warna PPPoE pada marker ini.
function nmSetIcon(m, icon) {
    m._pppoeOnline = undefined; m._pppoeSig = undefined;
    m.setIcon(icon);
}

function applyPppoeColors() {
    const custById = {};
    (allData.customers || []).forEach(c => { custById[c.id] = c; });

    // Warnai marker pelanggan
    (allData.customers || []).forEach(c => {
        const m = custMarkers[c.id];
        if (!c.pppoe_username || !m) return;
        const isOnline = pppoeOnlineSet.has(c.pppoe_username);
        if (m._pppoeOnline === isOnline) return;
        m._pppoeOnline = isOnline;
        m.setIcon(custPinIcon(c, false, isOnline));
    });

    // Warnai garis ODP→Customer
    allLines.forEach(({ key, line }) => {
        if (!key.startsWith('odp-') || !key.includes('-cust-')) return;
        const custId = parseInt(key.split('-cust-')[1]);
        const c = custById[custId];
        if (!c || !c.pppoe_username) return;
        const isOnline = pppoeOnlineSet.has(c.pppoe_username);
        const isSel = !!(selectedOdp && c.odp_id === selectedOdp.id);
        const sig = (isOnline ? 1 : 0) + (isSel ? 2 : 0);
        if (line._pppoeSig === sig) return;
        line._pppoeSig = sig;
        line.setStyle({
            color:     isOnline ? '#22c55e' : '#ef4444',
            weight:    isSel ? 5 : 3,
            opacity:   isOnline ? 0.75 : 0.85,
            dashArray: isOnline ? null : '6 3',
        });
    });

    // Warnai icon ODP: merah jika semua pelanggan PPPoE offline
    const odpAny = {}, odpOnline = {};
    (allData.customers || []).forEach(c => {
        if (!c.odp_id || !c.pppoe_username) return;
        odpAny[c.odp_id] = true;
        if (pppoeOnlineSet.has(c.pppoe_username)) odpOnline[c.odp_id] = true;
    });
    (allData.odps || []).forEach(odp => {
        const m = odpMarkers[odp.id];
        if (!m) return;
        const isSel      = !!(selectedOdp && selectedOdp.id === odp.id);
        const allOffline = !!odpAny[odp.id] && !odpOnline[odp.id];
        const sig = (allOffline ? 1 : 0) + (isSel ? 2 : 0);
        if (m._pppoeSig === sig) return;
        m._pppoeSig = sig;
        m.setIcon(odpIcon(isSel, allOffline));
    });
}

// ─── Init ──────────────────────────────────────────────────────────────────
document.addEventListener('DOMContentLoaded', function() {
    map = L.map('network-map').setView([-2.5, 118.0], 5);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        attribution: '© OpenStreetMap', maxZoom: 19
    }).addTo(map);

    topoLineLayer  = L.layerGroup().addTo(map); // POP→Router→OLT→ODC
    odcLineLayer   = L.layerGroup().addTo(map); // ODC→ODP
    fiberLineLayer = L.layerGroup().addTo(map); // Kabel fiber manual berwarna
    lineLayer      = L.layerGroup().addTo(map); // ODP→Cust
    popLayer      = L.layerGroup().addTo(map);
    rtrLayer      = L.layerGroup().addTo(map);
    oltLayer      = L.layerGroup().addTo(map);
    odcLayer      = L.layerGroup().addTo(map);
    odpLayer      = L.layerGroup().addTo(map);
    jbLayer       = L.layerGroup().addTo(map);
    custLayer     = L.layerGroup().addTo(map);
    handleLayer   = L.layerGroup().addTo(map);

    map.on('click', function(e) {
        // Mode kabel: klik peta = menitik poin jalur kabel (tanpa harus lewat marker)
        if (cableMode) { addCablePathPoint(e.latlng); return; }
        if (!addMode) return;
        L.DomEvent.stopPropagation(e);
        openPlaceModal(addMode, e.latlng.lat, e.latlng.lng);
        cancelMode();
    });

    loadData();
});

// ─── Data loading ──────────────────────────────────────────────────────────
async function loadData() {
    initialLoadDone = false;
    document.getElementById('icon-refresh').classList.add('animate-spin');
    try {
        const r = await fetch(URL_DATA);
        allData = await r.json();
        renderAll();
        updateStats();
        renderFiberLegend();
        startPppoeLoop();
        loadKmlPins();
    } catch(e) { console.error(e); }
    finally { document.getElementById('icon-refresh').classList.remove('animate-spin'); }
}

// ─── KML pins layer ────────────────────────────────────────────────────────
let kmlLayerGroup = null;
async function loadKmlPins() {
    try {
        const res = await fetch('{{ route('network-map.kml-pins') }}');
        const pins = await res.json();
        if (!Array.isArray(pins)) return;
        if (kmlLayerGroup) kmlLayerGroup.remove();
        kmlLayerGroup = L.layerGroup();
        if (!covIsolated) kmlLayerGroup.addTo(map);
        // Group by layer for color variation
        const palette = ['#10b981','#0ea5e9','#8b5cf6','#f59e0b','#ec4899','#06b6d4','#84cc16','#ef4444'];
        const layerColor = {};
        let cIdx = 0;
        pins.forEach(p => {
            if (!layerColor[p.layer]) {
                layerColor[p.layer] = palette[cIdx % palette.length];
                cIdx++;
            }
            const color = layerColor[p.layer];
            const desc = (p.description || '').replace(/<[^>]+>/g, '').slice(0, 200);
            const popupHtml =
                `<div style="min-width:180px"><div style="font-weight:600;color:${color}">${p.name}</div>` +
                `<div style="font-size:11px;color:#64748b;margin-top:2px">Layer: ${p.layer}</div>` +
                (desc ? `<div style="font-size:11px;margin-top:6px;color:#374151">${desc}</div>` : '') +
                `</div>`;

            // Garis (LineString) → polyline; selain itu → marker titik.
            if (Array.isArray(p.path) && p.path.length >= 2) {
                L.polyline(p.path, { color, weight: 3, opacity: .85 }).addTo(kmlLayerGroup).bindPopup(popupHtml);
                return;
            }
            const icon = L.divIcon({
                className: 'kml-pin',
                html: `<div style="background:${color};width:14px;height:14px;border-radius:50%;border:2px solid #fff;box-shadow:0 1px 4px rgba(0,0,0,.4)"></div>`,
                iconSize: [14, 14],
                iconAnchor: [7, 7],
            });
            L.marker([parseFloat(p.latitude), parseFloat(p.longitude)], { icon }).addTo(kmlLayerGroup).bindPopup(popupHtml);
        });
    } catch (e) { console.warn('KML load failed', e); }
}

function updateStats() {
    document.getElementById('stat-pop').textContent    = (allData.pops||[]).length;
    document.getElementById('stat-router').textContent = (allData.routers||[]).length;
    document.getElementById('stat-olt').textContent    = (allData.olts||[]).length;
    document.getElementById('stat-odc').textContent    = (allData.odcs||[]).length;
    document.getElementById('stat-odp').textContent    = (allData.odps||[]).length;
    document.getElementById('stat-jb').textContent     = (allData.joint_boxes||[]).length;
    document.getElementById('stat-cust').textContent   = (allData.customers||[]).length;
    document.getElementById('stat-conn').textContent   = (allData.customers||[]).filter(c=>c.odp_id).length;
}

// ─── Render all markers ───────────────────────────────────────────────────
function renderAll() {
    [topoLineLayer,odcLineLayer,fiberLineLayer,lineLayer,popLayer,rtrLayer,oltLayer,odcLayer,odpLayer,jbLayer,custLayer,handleLayer].forEach(l=>l.clearLayers());
    odpMarkers={}; custMarkers={}; odcMarkers={}; oltMarkers={}; rtrMarkers={}; popMarkers={}; jbMarkers={};
    allLines=[];

    const bounds = [];

    // POP markers — always visible, click to expand/collapse
    (allData.pops||[]).forEach(p => {
        if (!p.lat || !p.lng) return;
        bounds.push([p.lat, p.lng]);
        const exp = expandedPops.has(p.id);
        const rtrCnt = (allData.routers||[]).filter(r => r.pop_id === p.id).length;
        const m = L.marker([p.lat, p.lng], {icon: popIcon(p, exp), draggable:false}).addTo(popLayer);
        m.on('click', () => { if (cableMode) return handleCableClick('pop', p); if (!moveMode) togglePopExpand(p.id); });
        m.on('dragend', e => savePosition('pop', p.id, e.target.getLatLng()));
        popMarkers[p.id] = m;
    });

    // Router markers — visible when parent POP is expanded
    (allData.routers||[]).forEach(r => {
        if (!r.lat || !r.lng) return;
        if (r.pop_id && !expandedPops.has(r.pop_id)) return;
        const m = L.marker([r.lat, r.lng], {icon: mkIcon('#ea580c','fa-route',28,'9px'), draggable:false}).addTo(rtrLayer);
        m.on('dragend', e => savePosition('router', r.id, e.target.getLatLng()));
        rtrMarkers[r.id] = m;
    });

    // OLT markers — visible when parent POP is expanded (via Router)
    (allData.olts||[]).forEach(o => {
        if (!o.lat || !o.lng) return;
        const rtr = o.router_id ? (allData.routers||[]).find(r => r.id === o.router_id) : null;
        if (rtr && rtr.pop_id && !expandedPops.has(rtr.pop_id)) return;
        bounds.push([o.lat, o.lng]);
        const m = L.marker([o.lat, o.lng], {icon: mkIcon('#16a34a','fa-network-wired',28,'9px'), draggable:false}).addTo(oltLayer);
        m.on('click', () => { if (cableMode) handleCableClick('olt', o); });
        m.on('dragend', e => savePosition('olt', o.id, e.target.getLatLng()));
        oltMarkers[o.id] = m;
    });

    // ODC markers
    (allData.odcs||[]).forEach(odc => {
        if (!odc.lat || !odc.lng) return;
        bounds.push([odc.lat, odc.lng]);
        const m = L.marker([odc.lat, odc.lng], {icon: mkIcon('#3b82f6','fa-box-open',28,'9px'), draggable:false}).addTo(odcLayer);
        m.on('click', () => { if (cableMode) return handleCableClick('odc', odc); if (!moveMode) openOdcPopup(odc, m); });
        m.on('dragend', e => savePosition('odc', odc.id, e.target.getLatLng()));
        odcMarkers[odc.id] = m;
    });

    // ODP markers
    (allData.odps||[]).forEach(odp => {
        if (!odp.lat || !odp.lng) return;
        bounds.push([odp.lat, odp.lng]);
        const m = L.marker([odp.lat, odp.lng], {icon: odpIcon(false), draggable:false}).addTo(odpLayer);
        m.on('click', () => { if (cableMode) return handleCableClick('odp', odp); if (!moveMode) openOdpPopup(odp, m); });
        m.on('dragend', e => savePosition('odp', odp.id, e.target.getLatLng()));
        odpMarkers[odp.id] = m;
    });

    // JB/Closure markers (titik sambungan kabel)
    (allData.joint_boxes||[]).forEach(j => {
        if (!j.lat || !j.lng) return;
        bounds.push([j.lat, j.lng]);
        const m = L.marker([j.lat, j.lng], {icon: mkIcon('#334155','fa-box',20,'8px'), draggable:false}).addTo(jbLayer);
        m.on('click', () => { if (cableMode) return handleCableClick('jb', j); if (!moveMode) openJbPopup(j, m); });
        m.on('dragend', e => savePosition('jb', j.id, e.target.getLatLng()));
        jbMarkers[j.id] = m;
    });

    // Customer markers
    (allData.customers||[]).forEach(c => {
        if (!c.lat || !c.lng) return;
        bounds.push([c.lat, c.lng]);
        const m = L.marker([c.lat, c.lng], {icon: custPinIcon(c, false)}).addTo(custLayer);
        m.on('click', () => {
            if (connectMode && selectedOdp) { doConnect(c); return; }
            openCustPopup(c, m);
        });
        custMarkers[c.id] = m;
    });

    if (bounds.length > 1 && !initialLoadDone) map.fitBounds(bounds, {padding:[40,40]});
    initialLoadDone = true;
    drawAllLines();
    // Terapkan warna PPPoE jika sudah ada data
    if (pppoeOnlineSet.size > 0) applyPppoeColors();
    if (typeof nmLiveAfterRender === 'function') nmLiveAfterRender();
}

// ─── Icon builders ─────────────────────────────────────────────────────────
function mkIcon(color, faClass, size, iconSize) {
    const r = size > 28 ? '8px' : '50%';
    return L.divIcon({
        html: `<div style="width:${size}px;height:${size}px;background:${color};border-radius:${r};display:flex;align-items:center;justify-content:center;color:#fff;font-size:${iconSize};box-shadow:0 2px 8px rgba(0,0,0,.35)"><i class="fas ${faClass}"></i></div>`,
        iconSize:[size,size], iconAnchor:[size/2,size/2], className:''
    });
}

function popIcon(pop, expanded) {
    const rtrCount = (allData.routers||[]).filter(r => r.pop_id === pop.id).length;
    const bg   = expanded ? '#5b21b6' : '#7c3aed';
    const glow = expanded
        ? 'box-shadow:0 0 0 4px rgba(124,58,237,.35),0 3px 10px rgba(0,0,0,.4);border:2px solid #c4b5fd'
        : 'box-shadow:0 3px 10px rgba(0,0,0,.4);border:2px solid transparent';
    const badge = rtrCount > 0
        ? `<div style="position:absolute;top:-6px;right:-6px;min-width:17px;height:17px;padding:0 3px;background:${expanded?'#dc2626':'#a78bfa'};border:2px solid #fff;border-radius:9px;display:flex;align-items:center;justify-content:center;font-size:8px;color:#fff;font-weight:bold;font-family:sans-serif">${expanded?'−':rtrCount}</div>`
        : '';
    return L.divIcon({
        html: `<div style="position:relative;display:inline-block"><div style="width:38px;height:38px;background:${bg};border-radius:10px;display:flex;align-items:center;justify-content:center;color:#fff;font-size:15px;${glow}"><i class="fas fa-building"></i></div>${badge}</div>`,
        iconSize:[38,38], iconAnchor:[19,19], className:''
    });
}

// ─── POP panel ─────────────────────────────────────────────────────────────
function showPopPanel(pop) {
    selectedPop = pop;
    ensureSidePanel();
    document.getElementById('pop-panel').classList.remove('hidden');
    document.getElementById('pop-panel-name').textContent = pop.name;

    const routers = (allData.routers||[]).filter(r => r.pop_id === pop.id);
    const olts    = (allData.olts||[]).filter(o => {
        const r = (allData.routers||[]).find(r => r.id === o.router_id);
        return r && r.pop_id === pop.id;
    });

    const rtrEl = document.getElementById('pop-rtr-list');
    rtrEl.innerHTML = routers.length
        ? routers.map(r => `
            <div class="flex items-center gap-1.5 bg-orange-50 rounded-lg px-2 py-1.5">
                <i class="fas fa-route text-orange-500" style="font-size:9px;flex-shrink:0"></i>
                <span class="text-xs text-gray-700 truncate">${r.name}</span>
            </div>`).join('')
        : '<p class="text-xs text-gray-400 text-center py-1">Tidak ada</p>';

    const oltEl = document.getElementById('pop-olt-list');
    oltEl.innerHTML = olts.length
        ? olts.map(o => {
            const r = routers.find(r => r.id === o.router_id);
            return `<div class="flex items-center gap-1.5 bg-green-50 rounded-lg px-2 py-1.5">
                <i class="fas fa-network-wired text-green-600" style="font-size:9px;flex-shrink:0"></i>
                <div class="min-w-0">
                    <div class="text-xs text-gray-700 truncate">${o.name}</div>
                    <div class="text-xs text-gray-400 truncate">${r ? '→ '+r.name : '<span class="text-red-400">Belum terhubung</span>'}</div>
                </div>
            </div>`;
          }).join('')
        : '<p class="text-xs text-gray-400 text-center py-1">Tidak ada</p>';
}

function closePopPanel() {
    selectedPop = null;
    document.getElementById('pop-panel').classList.add('hidden');
}

function openConnectTopoModal() {
    if (!selectedPop) return;
    const routers = (allData.routers||[]).filter(r => r.pop_id === selectedPop.id);
    const olts    = allData.olts || [];

    const oltSel = document.getElementById('topo_olt_id');
    oltSel.innerHTML = '<option value="">-- Pilih OLT --</option>'
        + olts.map(o => `<option value="${o.id}">${o.name}${o.router_id ? ' (sudah terhubung)' : ''}</option>`).join('');

    const rtrSel = document.getElementById('topo_rtr_id');
    rtrSel.innerHTML = '<option value="">-- Putuskan koneksi --</option>'
        + routers.map(r => `<option value="${r.id}">${r.name}</option>`).join('');

    document.getElementById('modal-connect-topo').classList.remove('hidden');
}

function closeConnectTopoModal() {
    document.getElementById('modal-connect-topo').classList.add('hidden');
}

async function doConnectTopo() {
    const oltId = document.getElementById('topo_olt_id').value;
    const rtrId = document.getElementById('topo_rtr_id').value;
    if (!oltId) { alert('Pilih OLT terlebih dahulu'); return; }
    try {
        const res = await fetch(URL_TOPO_CONNECT, {
            method: 'POST',
            headers: {'Content-Type':'application/json','X-CSRF-TOKEN':CSRF},
            body: JSON.stringify({type:'olt_to_router', source_id: parseInt(oltId), target_id: rtrId ? parseInt(rtrId) : null})
        });
        const data = await res.json();
        if (data.success) {
            // update local data
            const olt = (allData.olts||[]).find(o => o.id === parseInt(oltId));
            if (olt) olt.router_id = rtrId ? parseInt(rtrId) : null;
            closeConnectTopoModal();
            if (selectedPop) showPopPanel(selectedPop);
            renderAll();
        }
    } catch(e) { console.error(e); }
}

function togglePopExpand(popId) {
    if (expandedPops.has(popId)) {
        expandedPops.delete(popId);
        if (selectedPop && selectedPop.id === popId) closePopPanel();
    } else {
        expandedPops.add(popId);
        const pop = (allData.pops||[]).find(p => p.id === popId);
        if (pop) showPopPanel(pop);
    }
    renderAll();
}

function odpIcon(selected, allOffline = false) {
    let bg, ring;
    if (selected) {
        bg   = allOffline ? '#7f1d1d' : '#dc2626';
        ring = ';box-shadow:0 0 0 5px rgba(220,38,38,.3)';
    } else if (allOffline) {
        bg   = '#ef4444';
        ring = ';box-shadow:0 0 0 3px rgba(239,68,68,.25),0 2px 6px rgba(0,0,0,.3)';
    } else {
        bg   = '#f59e0b';
        ring = ';box-shadow:0 2px 6px rgba(0,0,0,.3)';
    }
    return L.divIcon({
        html:`<div style="width:22px;height:22px;background:${bg};border-radius:50%;display:flex;align-items:center;justify-content:center;color:#fff;font-size:10px${ring}"><i class="fas fa-code-branch"></i></div>`,
        iconSize:[22,22], iconAnchor:[11,11], className:''
    });
}

function isOdpAllOffline(odpId) {
    const custs = (allData.customers||[]).filter(c => c.odp_id === odpId && c.pppoe_username);
    if (!custs.length) return false;
    return custs.every(c => !pppoeOnlineSet.has(c.pppoe_username));
}

function custPinIcon(c, highlight, pppoeOnline = null) {
    // Mode "Status Live" aktif → ikon berwarna status live (lihat _live-status.blade.php)
    if (typeof nmLiveCustIcon === 'function') { const li = nmLiveCustIcon(c, highlight); if (li) return li; }
    const colors = {active:'#22c55e',suspended:'#f97316',disconnected:'#6b7280',pending:'#eab308'};
    let bg = colors[c.status] || '#6b7280';
    const scale = highlight ? 'transform:scale(1.5);transform-origin:bottom center;' : '';

    // Jika ada status PPPoE: offline → merah, online → border hijau terang
    let border = '2px solid rgba(255,255,255,.5)';
    if (pppoeOnline === false && c.pppoe_username) {
        bg     = '#ef4444';
        border = '2px solid #991b1b';
    } else if (pppoeOnline === true && c.pppoe_username) {
        border = '2.5px solid #15803d';
    }

    return L.divIcon({
        html: `<div style="position:relative;width:22px;height:28px;${scale}">
            <div style="width:20px;height:20px;background:${bg};border-radius:50% 50% 50% 0;transform:rotate(-45deg);display:flex;align-items:center;justify-content:center;box-shadow:0 2px 6px rgba(0,0,0,.35);${border}">
                <i class="fas fa-user" style="transform:rotate(45deg);font-size:8px;color:#fff;opacity:0.9"></i>
            </div>
        </div>`,
        iconSize:[22,28], iconAnchor:[11,28], className:''
    });
}

// ─── Lines ─────────────────────────────────────────────────────────────────
// Kunci pasangan titik (dua arah sama) utk deteksi kabel fiber di pasangan itu
function fiberPairKey(t1, i1, t2, i2) {
    const a = `${t1}-${i1}`, b = `${t2}-${i2}`;
    return a < b ? a + '|' + b : b + '|' + a;
}

function drawAllLines() {
    topoLineLayer.clearLayers();
    odcLineLayer.clearLayers();
    fiberLineLayer.clearLayers();
    lineLayer.clearLayers();
    handleLayer.clearLayers();
    allLines = [];

    // Pasangan titik yang sudah punya kabel fiber manual → garis otomatisnya disembunyikan
    const fiberPairs = new Set(
        (allData.fiber_links||[]).filter(f => f.from_type && f.to_type)
            .map(f => fiberPairKey(f.from_type, f.from_id, f.to_type, f.to_id))
    );

    const popMap={}, rtrMap={}, oltMap={}, odcMap={}, odpMap={};
    (allData.pops||[]).forEach(p => { if(p.lat&&p.lng) popMap[p.id]=p; });
    (allData.routers||[]).forEach(r => { if(r.lat&&r.lng) rtrMap[r.id]=r; });
    (allData.olts||[]).forEach(o => { if(o.lat&&o.lng) oltMap[o.id]=o; });
    (allData.odcs||[]).forEach(o => { if(o.lat&&o.lng) odcMap[o.id]=o; });
    (allData.odps||[]).forEach(o => { if(o.lat&&o.lng) odpMap[o.id]=o; });

    // Visibility sets (respects expand/collapse state)
    const visibleRtrs = new Set(
        (allData.routers||[]).filter(r => r.lat && r.lng && (!r.pop_id || expandedPops.has(r.pop_id))).map(r => r.id)
    );
    const visibleOlts = new Set(
        (allData.olts||[]).filter(o => {
            if (!o.lat || !o.lng) return false;
            const rtr = o.router_id ? (allData.routers||[]).find(r => r.id === o.router_id) : null;
            if (!rtr) return true;
            return !rtr.pop_id || expandedPops.has(rtr.pop_id);
        }).map(o => o.id)
    );

    // POP → Router (violet) — only when router is visible
    (allData.routers||[]).forEach(r => {
        if (!r.pop_id || !visibleRtrs.has(r.id)) return;
        const pop = popMap[r.pop_id]; if (!pop) return;
        addLine(topoLineLayer, `pop-${pop.id}-rtr-${r.id}`, [pop.lat,pop.lng], [r.lat,r.lng],
                '#7c3aed', 3, 0.7, 'line-pop-rtr');
    });

    // Router → OLT (orange) — only when OLT is visible
    (allData.olts||[]).forEach(o => {
        if (!o.router_id || !visibleOlts.has(o.id)) return;
        if (!visibleRtrs.has(o.router_id)) return;
        const rtr = rtrMap[o.router_id]; if (!rtr) return;
        addLine(topoLineLayer, `rtr-${rtr.id}-olt-${o.id}`, [rtr.lat,rtr.lng], [o.lat,o.lng],
                '#ea580c', 3, 0.7, 'line-rtr-olt');
    });

    // OLT → ODC (green) — selalu muncul jika OLT & ODC punya koordinat
    // (disembunyikan bila pasangan ini sudah punya kabel fiber manual)
    (allData.odcs||[]).forEach(odc => {
        if (!odc.olt_device_id || !odcMap[odc.id]) return;
        const olt = oltMap[odc.olt_device_id]; if (!olt) return;
        if (fiberPairs.has(fiberPairKey('olt', olt.id, 'odc', odc.id))) return;
        addLine(topoLineLayer, `olt-${olt.id}-odc-${odc.id}`, [olt.lat,olt.lng], [odc.lat,odc.lng],
                '#16a34a', 3, 0.7, 'line-olt-odc');
    });

    // ODC → ODP (blue) — disembunyikan bila pasangan ini sudah punya kabel fiber manual
    (allData.odps||[]).forEach(odp => {
        if (!odp.odc_id || !odpMap[odp.id]) return;
        const odc = odcMap[odp.odc_id]; if (!odc) return;
        if (fiberPairs.has(fiberPairKey('odc', odc.id, 'odp', odp.id))) return;
        addLine(odcLineLayer, `odc-${odc.id}-odp-${odp.id}`, [odc.lat,odc.lng], [odp.lat,odp.lng],
                '#3b82f6', 4, 0.75, 'line-odc-odp');
    });

    // Kabel fiber manual berwarna (ODC/ODP/OLT/POP bebas kombinasi)
    (allData.fiber_links||[]).forEach(fl => addFiberLine(fl));

    // ODP → Customer (amber/gray)
    (allData.customers||[]).forEach(c => {
        if (!c.odp_id || !c.lat || !c.lng) return;
        const odp = odpMap[c.odp_id]; if (!odp) return;
        const isSel = selectedOdp && selectedOdp.id === odp.id;
        addLine(lineLayer, `odp-${odp.id}-cust-${c.id}`, [odp.lat,odp.lng], [c.lat,c.lng],
                isSel ? '#f59e0b' : '#94a3b8', isSel ? 5 : 3, isSel ? 0.9 : 0.45,
                isSel ? 'line-cust-sel' : 'line-cust');
    });

    if (moveMode) renderHandles();
    if (typeof nmLiveAfterLines === 'function') nmLiveAfterLines();
}

function addLine(layer, key, a, b, color, weight, opacity, cls) {
    const pts  = getWaypoints(key, a, b);
    const line = L.polyline(pts, {color, weight: weight+1, opacity, className: cls}).addTo(layer);
    // Klik pada garis → sisipkan waypoint baru (hanya di mode geser)
    line.on('click', e => {
        L.DomEvent.stopPropagation(e);
        if (!moveMode || addMode || connectMode) return;
        const lls = line.getLatLngs();
        let bestIdx = 1, bestDist = Infinity;
        for (let i = 0; i < lls.length - 1; i++) {
            const d = ptSegDist(e.latlng, lls[i], lls[i+1]);
            if (d < bestDist) { bestDist = d; bestIdx = i + 1; }
        }
        lls.splice(bestIdx, 0, L.latLng(e.latlng.lat, e.latlng.lng));
        line.setLatLngs(lls);
        saveWaypoints(key, lls);
        renderHandles();
    });
    allLines.push({key, line, a, b});
}

// Normalisasi isi kabel → array objek {color, name} (kompatibel data lama:
// cores null = 1 core dari `color`; core string polos = tanpa nama)
function fiberLinkCoreList(fl) {
    const raw = (Array.isArray(fl.cores) && fl.cores.length) ? fl.cores : [fl.color];
    return raw.map(c => typeof c === 'string'
        ? {color: c, name: null, target_type: null, target_id: null}
        : {color: c.color, name: c.name || null, target_type: c.target_type || null, target_id: c.target_id || null});
}

// Cari core kabel yang terikat ke titik tertentu (ODP/ODC/JB hasil tanam di kabel)
function findFiberCoreFor(type, id) {
    for (const f of (allData.fiber_links||[])) {
        const cl  = fiberLinkCoreList(f);
        const idx = cl.findIndex(c => c.target_type === type && c.target_id === id);
        if (idx >= 0) return {link: f, core: cl[idx], idx};
    }
    return null;
}
function fiberLinkCores(fl) {
    return fiberLinkCoreList(fl).map(c => c.color);
}

// Garis kabel fiber manual: bisa berisi BANYAK core warna — dirender selang-seling
// (dash bergantian) di jalur yang sama, plus garis transparan lebar di atasnya utk
// interaksi (klik → popup edit/hapus; mode geser → sisip/tarik waypoint).
// Waypoints disimpan ke DB (lihat saveWaypoints) sehingga permanen utk semua admin.
function addFiberLine(fl) {
    // Ujung kabel boleh perangkat (ODC/ODP/OLT/POP/JB) ATAU titik bebas (null)
    const from = fl.from_type ? fiberEndpoint(fl.from_type, fl.from_id) : null;
    const to   = fl.to_type   ? fiberEndpoint(fl.to_type, fl.to_id)     : null;

    const key = `fiber-${fl.id}`;
    let pts = (Array.isArray(fl.waypoints) && fl.waypoints.length >= 2) ? fl.waypoints : null;
    if (!pts) {
        if (!from || !to || !from.lat || !from.lng || !to.lat || !to.lng) return; // kabel bebas tanpa jalur = tak bisa digambar
        const a = [from.lat, from.lng], b = [to.lat, to.lng];
        pts = [a, [(a[0]+b[0])/2, (a[1]+b[1])/2], b];
    }
    const a = pts[0], b = pts[pts.length - 1];

    const cores = fiberLinkCores(fl);
    const CORE_W = 3;   // tebal tiap core

    // Tampilan default: SATU garis hitam kecil (kabel). Warna isi (core) baru
    // muncul saat disorot/diklik — ditarik PARALEL ujung-ke-ujung (pita
    // berdampingan, offset px per garis via plugin leaflet-polylineoffset).
    const base = L.polyline(pts, {color: '#111827', weight: 2, opacity: 0.85,
        interactive: false, className: 'line-fiber-base'}).addTo(fiberLineLayer);
    const colored = cores.map((c, i) => L.polyline(pts, {
        color: c, weight: CORE_W, opacity: 0.95, interactive: false, className: 'line-fiber',
        offset: (i - (cores.length - 1) / 2) * CORE_W,
    }));

    let coresShown = false, popupOpen = false;
    const showCores = () => {
        if (coresShown) return;
        colored.forEach(c => c.addTo(fiberLineLayer));
        base.setStyle({opacity: 0});
        coresShown = true;
    };
    const hideCores = () => {
        if (!coresShown || popupOpen) return;
        colored.forEach(c => fiberLineLayer.removeLayer(c));
        base.setStyle({opacity: 0.85});
        coresShown = false;
    };

    // Garis interaksi transparan (lebar, di atas garis)
    const hitW = Math.max(13, cores.length * CORE_W + 8);
    const line = L.polyline(pts, {color: '#000', weight: hitW, opacity: 0.03, className: 'line-fiber-hit'}).addTo(fiberLineLayer);
    line.on('mouseover', showCores);
    line.on('mouseout',  hideCores);
    line.on('click', e => {
        L.DomEvent.stopPropagation(e);
        if (addMode || connectMode || cableMode) return;
        if (moveMode) {
            // Sisipkan waypoint baru pada segmen terdekat
            const lls = line.getLatLngs();
            let bestIdx = 1, bestDist = Infinity;
            for (let i = 0; i < lls.length - 1; i++) {
                const d = ptSegDist(e.latlng, lls[i], lls[i+1]);
                if (d < bestDist) { bestDist = d; bestIdx = i + 1; }
            }
            lls.splice(bestIdx, 0, L.latLng(e.latlng.lat, e.latlng.lng));
            line.setLatLngs(lls);
            base.setLatLngs(lls);
            colored.forEach(c => c.setLatLngs(lls));
            saveWaypoints(key, lls);
            renderHandles();
            return;
        }
        // Klik → warna tampil bertahan selama popup terbuka
        popupOpen = true;
        showCores();
        openFiberLinePopup(fl, e.latlng, () => { popupOpen = false; hideCores(); });
    });
    // companions = semua garis yang harus ikut bergerak saat waypoint digeser;
    // ujung bebas (tanpa perangkat) boleh ikut digeser di mode geser
    allLines.push({key, line, a, b, companions: [base, ...colored], freeStart: !fl.from_type, freeEnd: !fl.to_type});
}

// Panjang jalur kabel utk popup (dari waypoints, fallback garis lurus antar ujung)
function fiberLinkDistanceLabel(fl) {
    let pts = (Array.isArray(fl.waypoints) && fl.waypoints.length >= 2) ? fl.waypoints : null;
    if (!pts) {
        const from = fl.from_type ? fiberEndpoint(fl.from_type, fl.from_id) : null;
        const to   = fl.to_type   ? fiberEndpoint(fl.to_type, fl.to_id)     : null;
        if (!from || !to || !from.lat || !to.lat) return '';
        pts = [[from.lat, from.lng], [to.lat, to.lng]];
    }
    return ` — panjang ± ${fmtDistance(pathDistance(pts))}`;
}

function openFiberLinePopup(fl, latlng, onClose = null) {
    const title = fl.label || 'Kabel Fiber';
    const coreList = fiberLinkCoreList(fl);
    const coreStrip = coreList.map((c, i) =>
        `<span title="${c.name || 'Core ' + (i+1)}" style="flex:1;height:6px;background:${c.color}"></span>`).join('');
    // Rincian per core (nama & titik yang memakai warna itu)
    const namedRows = coreList.some(c => c.name || c.target_type)
        ? `<div style="max-height:110px;overflow-y:auto;margin-bottom:4px">` + coreList.map((c, i) => `
            <div style="display:flex;align-items:center;gap:5px;font-size:10px;color:#374151;padding:1px 0">
                <span style="width:10px;height:10px;background:${c.color};border-radius:3px;border:1px solid #e5e7eb;flex-shrink:0"></span>
                <span style="min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">${c.name || 'Core ' + (i+1)}${c.target_type ? ` <span style="color:#0891b2">→ ${fiberEndpointLabel(c.target_type, c.target_id)}</span>` : ''}</span>
            </div>`).join('') + `</div>`
        : '';
    const popup = L.popup({maxWidth: 250})
        .setLatLng(latlng)
        .setContent(`
            <div style="min-width:190px;font-size:12px">
                <div style="font-weight:700;font-size:13px;margin-bottom:4px">${title}</div>
                <div style="display:flex;border-radius:3px;overflow:hidden;border:1px solid #e5e7eb;margin-bottom:3px">${coreStrip}</div>
                <div style="color:#9ca3af;font-size:10px;margin-bottom:4px">${coreList.length} core warna${fiberLinkDistanceLabel(fl)}</div>
                ${namedRows}
                <div style="color:#6b7280;font-size:11px;margin-bottom:8px">
                    ${fiberEndpointLabel(fl.from_type, fl.from_id)}
                    <i class="fas fa-arrow-right" style="font-size:9px;margin:0 3px;color:#0891b2"></i>
                    ${fiberEndpointLabel(fl.to_type, fl.to_id)}
                </div>
                <div style="font-size:10px;color:#6b7280;margin-bottom:3px;font-weight:600">Tanam titik di sini (ikat ke 1 warna):</div>
                <div style="display:flex;gap:4px;margin-bottom:6px">
                    <button onclick="openFiberPointModal(${fl.id}, ${latlng.lat}, ${latlng.lng}, 'odp')" style="flex:1;padding:3px 0;background:#fffbeb;color:#b45309;border:1px solid #fde68a;border-radius:6px;font-size:10px;font-weight:600;cursor:pointer">+ ODP</button>
                    <button onclick="openFiberPointModal(${fl.id}, ${latlng.lat}, ${latlng.lng}, 'odc')" style="flex:1;padding:3px 0;background:#eff6ff;color:#1d4ed8;border:1px solid #bfdbfe;border-radius:6px;font-size:10px;font-weight:600;cursor:pointer">+ ODC</button>
                    <button onclick="openFiberPointModal(${fl.id}, ${latlng.lat}, ${latlng.lng}, 'jb')" style="flex:1;padding:3px 0;background:#f1f5f9;color:#334155;border:1px solid #cbd5e1;border-radius:6px;font-size:10px;font-weight:600;cursor:pointer">+ JB</button>
                </div>
                <div style="display:flex;gap:6px">
                    <button onclick="editFiberLink(${fl.id})" style="flex:1;padding:4px 0;background:#ecfeff;color:#0891b2;border:1px solid #a5f3fc;border-radius:6px;font-size:11px;font-weight:600;cursor:pointer">
                        <i class="fas fa-palette" style="font-size:9px"></i> Warna / Nama
                    </button>
                    <button onclick="deleteFiberLink(${fl.id})" style="flex:1;padding:4px 0;background:#fef2f2;color:#dc2626;border:1px solid #fecaca;border-radius:6px;font-size:11px;font-weight:600;cursor:pointer">
                        <i class="fas fa-trash" style="font-size:9px"></i> Hapus
                    </button>
                </div>
            </div>
        `)
        .openOn(map);
    // Saat popup ditutup → sembunyikan kembali warna core (garis balik hitam)
    if (onClose) popup.on('remove', onClose);
}

// Jarak titik ke segmen garis (dalam koordinat lat/lng)
function ptSegDist(p, a, b) {
    const dLat = b.lat - a.lat, dLng = b.lng - a.lng;
    if (!dLat && !dLng) return Math.hypot(p.lat - a.lat, p.lng - a.lng);
    const t = Math.max(0, Math.min(1, ((p.lat-a.lat)*dLat + (p.lng-a.lng)*dLng) / (dLat*dLat + dLng*dLng)));
    return Math.hypot(p.lat - a.lat - t*dLat, p.lng - a.lng - t*dLng);
}

function getWaypoints(key, a, b) {
    const saved = localStorage.getItem('wp_' + key);
    if (saved) { try { return JSON.parse(saved); } catch {} }
    return [a, [(a[0]+b[0])/2, (a[1]+b[1])/2], b];
}

function saveWaypoints(key, latlngs) {
    const pts = latlngs.map(ll => Array.isArray(ll) ? ll : [ll.lat, ll.lng]);
    // Waypoints kabel fiber → DB (permanen, terlihat semua admin); garis lain → localStorage
    if (key.startsWith('fiber-')) {
        const id   = parseInt(key.slice(6));
        const link = (allData.fiber_links||[]).find(f => f.id === id);
        if (link) link.waypoints = pts;
        fetch(`${URL_FIBER_BASE}/${id}`, {
            method: 'PATCH',
            headers: {'Content-Type':'application/json','X-CSRF-TOKEN':CSRF},
            body: JSON.stringify({waypoints: pts}),
        }).catch(() => {});
        return;
    }
    localStorage.setItem('wp_'+key, JSON.stringify(pts));
}

function renderHandles() {
    handleLayer.clearLayers();
    const hNormal = L.divIcon({
        html:`<div style="width:11px;height:11px;background:#fff;border:2.5px solid #7c3aed;border-radius:50%;cursor:move;box-shadow:0 1px 5px rgba(0,0,0,.45);transition:transform .1s"></div>`,
        iconSize:[11,11], iconAnchor:[5,5], className:''
    });
    allLines.forEach(({key, line, companions, freeStart, freeEnd}) => {
        let lls = line.getLatLngs();
        lls.forEach((pt, idx) => {
            // Endpoint hanya bisa digeser bila ujungnya bebas (bukan perangkat)
            if (idx === 0 && !freeStart) return;
            if (idx === lls.length - 1 && !freeEnd) return;
            const h = L.marker(pt, {icon: hNormal, draggable: true, zIndexOffset: 2000}).addTo(handleLayer);
            // Geser handle → perbarui posisi titik di garis (+ garis warna kabel fiber)
            h.on('drag', e => {
                const cur = line.getLatLngs();
                cur[idx] = e.target.getLatLng();
                line.setLatLngs(cur);
                if (companions) companions.forEach(c => c.setLatLngs(cur));
            });
            h.on('dragend', () => {
                saveWaypoints(key, line.getLatLngs());
            });
            // Klik kanan handle → hapus waypoint ini
            h.on('contextmenu', e => {
                L.DomEvent.stopPropagation(e);
                const cur = line.getLatLngs();
                if (cur.length <= 2) return;
                cur.splice(idx, 1);
                line.setLatLngs(cur);
                if (companions) companions.forEach(c => c.setLatLngs(cur));
                saveWaypoints(key, cur);
                renderHandles();
            });
        });
    });
}

// ─── Popup builders ────────────────────────────────────────────────────────
function statusBadge(status) {
    const map = {
        active:      ['#22c55e','#dcfce7','Aktif'],
        pending:     ['#f59e0b','#fef3c7','Pending'],
        suspended:   ['#f97316','#ffedd5','Suspended'],
        disconnected:['#6b7280','#f3f4f6','Putus'],
    };
    const [color, bg, label] = map[status] || ['#6b7280','#f3f4f6', status];
    return `<span style="display:inline-block;padding:1px 8px;border-radius:99px;background:${bg};color:${color};font-size:10px;font-weight:700">${label}</span>`;
}

// ─── Foto & share koordinat (Google Maps) utk ODP/ODC/JB ──────────────────
function gmapsUrl(lat, lng) {
    return `https://www.google.com/maps?q=${lat},${lng}`;
}

// Baris tombol aksi di popup: upload foto + salin/buka link Google Maps
function nmActionRowHtml(type, id, lat, lng) {
    return `<div style="display:flex;gap:5px;margin-top:8px">
        <button onclick="promptNmPhoto('${type}', ${id})" title="Tambah/ganti foto"
                style="flex:1;padding:4px 0;background:#eef2ff;color:#4f46e5;border:1px solid #c7d2fe;border-radius:6px;font-size:10px;font-weight:600;cursor:pointer">
            <i class="fas fa-camera" style="font-size:9px"></i> Foto
        </button>
        <button onclick="copyMapsLink(this, ${lat}, ${lng})" title="Salin link Google Maps koordinat ini"
                style="flex:1.4;padding:4px 0;background:#f0fdf4;color:#16a34a;border:1px solid #bbf7d0;border-radius:6px;font-size:10px;font-weight:600;cursor:pointer">
            <i class="fas fa-link" style="font-size:9px"></i> Salin Link Maps
        </button>
        <a href="${gmapsUrl(lat, lng)}" target="_blank" title="Buka di Google Maps"
           style="flex:0.6;display:flex;align-items:center;justify-content:center;background:#f9fafb;color:#374151;border:1px solid #e5e7eb;border-radius:6px;font-size:10px;font-weight:600;text-decoration:none">
            <i class="fas fa-external-link-alt" style="font-size:9px"></i>
        </a>
    </div>`;
}

async function copyMapsLink(el, lat, lng) {
    const url = gmapsUrl(lat, lng);
    try {
        await navigator.clipboard.writeText(url);
    } catch {
        // Fallback utk http non-localhost (clipboard API butuh secure context)
        const ta = document.createElement('textarea');
        ta.value = url; document.body.appendChild(ta);
        ta.select(); document.execCommand('copy'); ta.remove();
    }
    const old = el.innerHTML;
    el.innerHTML = '<i class="fas fa-check" style="font-size:9px"></i> Tersalin!';
    setTimeout(() => { el.innerHTML = old; }, 1500);
}

function promptNmPhoto(type, id) {
    const inp = document.getElementById('nm-photo-input');
    inp.dataset.type = type;
    inp.dataset.id   = id;
    inp.value = '';
    inp.click();
}

async function uploadNmPhoto(inp) {
    const file = inp.files[0];
    if (!file) return;
    const fd = new FormData();
    fd.append('photo', file);
    fd.append('type', inp.dataset.type);
    fd.append('id', inp.dataset.id);
    try {
        const res  = await fetch(URL_NM_PHOTO, {method: 'POST', headers: {'X-CSRF-TOKEN': CSRF}, body: fd});
        const data = await res.json();
        if (!data.success) { alert(data.message || 'Gagal mengunggah foto.'); return; }
        const bucket = {odp:'odps', odc:'odcs', jb:'joint_boxes'}[inp.dataset.type];
        const obj = (allData[bucket]||[]).find(x => x.id === parseInt(inp.dataset.id));
        if (obj) obj.photo_url = data.photo_url;
        map.closePopup();
    } catch (e) { alert('Gagal terhubung ke server.'); }
}

// Baris info "titik ini konek ke core warna apa" utk popup ODP/ODC/JB
function fiberCoreBadgeHtml(type, id) {
    const fc = findFiberCoreFor(type, id);
    if (!fc) return '';
    return `<div style="display:flex;align-items:center;gap:5px;font-size:11px;color:#374151;margin-bottom:6px">
        <span style="width:10px;height:10px;background:${fc.core.color};border-radius:3px;border:1px solid #e5e7eb;flex-shrink:0"></span>
        <span>Konek core: <b>${fc.core.name || 'Core ' + (fc.idx+1)}</b>${fc.link.label ? ' — ' + fc.link.label : ''}</span>
    </div>`;
}

function openOdcPopup(odc, marker) {
    const odps = (allData.odps||[]).filter(o => o.odc_id === odc.id);
    const odpRows = odps.length
        ? odps.map(o => {
            const pct = o.capacity > 0 ? Math.round(o.customers_count / o.capacity * 100) : 0;
            const barColor = pct >= 100 ? '#ef4444' : pct >= 75 ? '#f59e0b' : '#22c55e';
            return `<div style="display:flex;align-items:center;gap:6px;padding:4px 0;border-bottom:1px solid #f3f4f6">
                <span style="font-size:11px;color:#374151;flex:1;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">${o.name}</span>
                <span style="font-size:10px;color:#6b7280;white-space:nowrap">${o.customers_count||0}/${o.capacity||'?'}</span>
                <div style="width:36px;height:4px;background:#e5e7eb;border-radius:2px;overflow:hidden;flex-shrink:0">
                    <div style="height:100%;width:${Math.min(100,pct)}%;background:${barColor};border-radius:2px"></div>
                </div>
            </div>`;
        }).join('')
        : `<p style="color:#9ca3af;font-size:11px;text-align:center;padding:6px 0">Belum ada ODP</p>`;

    const odcPhoto = odc.photo_url
        ? `<img src="${odc.photo_url}" alt="${odc.name}" style="width:100%;max-height:110px;object-fit:cover;border-radius:8px;margin-bottom:8px;display:block">`
        : '';

    // Popup mandiri (bukan bindPopup) — bindPopup di dalam handler klik membuat
    // toggle internal Leaflet menutup popup yang baru dibuka pada klik berikutnya
    // (marker tampak mati, mis. setelah upload foto menutup popup via closePopup)
    L.popup({maxWidth: 260, offset: [0, -10]}).setLatLng(marker.getLatLng()).setContent(`
        <div style="min-width:220px;font-size:12px">
            ${odcPhoto}
            <div style="font-weight:700;font-size:13px;margin-bottom:2px">${odc.name}</div>
            <div style="color:#6b7280;font-size:11px;margin-bottom:8px">ODC — ${odc.zone||''} — kapasitas ${odc.capacity||'-'} port</div>
            ${fiberCoreBadgeHtml('odc', odc.id)}
            <div style="font-weight:600;font-size:11px;color:#374151;margin-bottom:4px">ODP Terhubung (${odps.length})</div>
            ${odpRows}
            ${nmActionRowHtml('odc', odc.id, odc.lat, odc.lng)}
        </div>
    `).openOn(map);
}

function openOdpPopup(odp, marker) {
    const customers = (allData.customers||[]).filter(c => c.odp_id === odp.id);
    const custRows = customers.length
        ? customers.map(c => {
            const sess = c.pppoe_username ? pppoeSessionData[c.pppoe_username] : null;
            const isOnline = c.pppoe_username && pppoeOnlineSet.has(c.pppoe_username);
            const dot = `<span style="display:inline-block;width:7px;height:7px;border-radius:50%;background:${isOnline?'#22c55e':'#d1d5db'};margin-right:4px;flex-shrink:0"></span>`;
            return `<div style="display:flex;align-items:center;gap:4px;padding:4px 0;border-bottom:1px solid #f3f4f6;cursor:pointer" onclick="if(custMarkers[${c.id}]) custMarkers[${c.id}].fireEvent('click')">
                ${dot}
                <span style="flex:1;font-size:11px;color:#374151;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">${c.name}</span>
                ${statusBadge(c.status)}
                ${sess&&sess.address ? `<span style="font-size:10px;color:#7c3aed;font-family:monospace;white-space:nowrap">${sess.address}</span>` : ''}
            </div>`;
        }).join('')
        : `<p style="color:#9ca3af;font-size:11px;text-align:center;padding:6px 0">Belum ada pelanggan</p>`;

    const odpPhoto = odp.photo_url
        ? `<img src="${odp.photo_url}" alt="${odp.name}" style="width:100%;max-height:110px;object-fit:cover;border-radius:8px;margin-bottom:8px;display:block">`
        : '';

    L.popup({maxWidth: 280, offset: [0, -10]}).setLatLng(marker.getLatLng()).setContent(`
        <div style="min-width:230px;font-size:12px">
            ${odpPhoto}
            <div style="font-weight:700;font-size:13px;margin-bottom:2px">${odp.name}</div>
            <div style="color:#6b7280;font-size:11px;margin-bottom:8px">ODP${odp.odc_name ? ' — ' + odp.odc_name : ''} — ${odp.customers_count||0}/${odp.capacity||'?'} port</div>
            ${typeof nmLiveOdpPopupRow === 'function' ? nmLiveOdpPopupRow(odp) : ''}
            ${fiberCoreBadgeHtml('odp', odp.id)}
            <div style="font-weight:600;font-size:11px;color:#374151;margin-bottom:4px">Pelanggan (${customers.length})</div>
            ${custRows}
            ${nmActionRowHtml('odp', odp.id, odp.lat, odp.lng)}
        </div>
    `).openOn(map);
}

function openCustPopup(c, marker) {
    const sess      = c.pppoe_username ? pppoeSessionData[c.pppoe_username] : null;
    const isOnline  = c.pppoe_username && pppoeOnlineSet.has(c.pppoe_username);
    const waNum     = (c.whatsapp || c.phone || '').replace(/\D/g,'');
    const waLink    = waNum ? `<a href="https://wa.me/${waNum}" target="_blank" style="color:#16a34a;text-decoration:none">💬 ${c.whatsapp||c.phone}</a>` : '';
    const pppoeRow  = c.pppoe_username ? `
        <div style="display:flex;align-items:center;gap:5px;margin-top:4px">
            <span style="display:inline-block;width:8px;height:8px;border-radius:50%;background:${isOnline?'#22c55e':'#d1d5db'};flex-shrink:0"></span>
            <span style="font-family:monospace;font-size:11px;color:#7c3aed">${c.pppoe_username}</span>
            <span style="font-size:10px;font-weight:700;color:${isOnline?'#16a34a':'#6b7280'}">${isOnline?'Online':'Offline'}</span>
        </div>
        ${sess&&sess.address ? `<div style="font-size:10px;color:#6b7280;margin-top:1px;padding-left:13px">IP: <span style="font-family:monospace;color:#374151">${sess.address}</span></div>` : ''}
        ${sess&&sess.uptime  ? `<div style="font-size:10px;color:#6b7280;margin-top:1px;padding-left:13px">Uptime: ${sess.uptime}</div>` : ''}
    ` : '';

    const hasTr069  = !!c.genieacs_device_id;
    const popupId   = `nm-tr069-${c.id}`;

    marker.bindPopup(`
        <div style="min-width:220px;max-width:260px;font-size:12px">
            <div style="display:flex;align-items:flex-start;justify-content:space-between;gap:6px;margin-bottom:4px">
                <div style="font-weight:700;font-size:13px;line-height:1.3">${c.name}</div>
                ${statusBadge(c.status)}
            </div>
            ${c.address ? `<div style="color:#6b7280;font-size:11px;margin-bottom:3px">${c.address}</div>` : ''}
            ${waLink ? `<div style="margin-bottom:3px">${waLink}</div>` : ''}
            ${c.odp_name ? `<div style="font-size:11px;color:#6b7280">ODP: <b style="color:#374151">${c.odp_name}</b></div>` : ''}
            ${pppoeRow}
            ${typeof nmLiveCustPopupRow === 'function' ? nmLiveCustPopupRow(c) : ''}

            <div style="border-top:1px solid #e5e7eb;margin:7px 0 5px"></div>
            <div id="nm-tech-${c.id}" style="font-size:11px;color:#6b7280;min-height:18px">
                <span style="color:#9ca3af"><i class="fas fa-spinner" style="animation:spin 1s linear infinite"></i> Memuat redaman…</span>
            </div>

            ${hasTr069 ? `
            <div style="border-top:1px solid #e5e7eb;margin:7px 0 5px"></div>
            <div style="font-size:10px;font-weight:600;color:#4f46e5;margin-bottom:4px;display:flex;align-items:center;justify-content:space-between">
                <span>📡 TR-069</span>
                <span id="${popupId}-badge" style="font-weight:400;color:#9ca3af;font-family:monospace;font-size:9px"></span>
            </div>
            <div id="${popupId}" style="font-size:10px;color:#6b7280;min-height:18px">
                <span style="color:#9ca3af"><i class="fas fa-spinner" style="animation:spin 1s linear infinite"></i> Memuat…</span>
            </div>
            ` : ''}

            <div style="margin-top:8px;display:flex;gap:6px;align-items:center">
                <a href="${c.url}" style="flex:1;display:block;padding:4px 0;background:#2563eb;color:white;border-radius:6px;font-size:11px;font-weight:600;text-decoration:none;text-align:center">
                    <i class="fas fa-external-link-alt" style="font-size:9px"></i> Lihat Detail
                </a>
                ${hasTr069 ? `<button onclick="nmRefreshTr069(${c.id},'${popupId}')" style="padding:4px 8px;background:#eef2ff;color:#4f46e5;border:none;border-radius:6px;font-size:11px;cursor:pointer" title="Refresh TR-069">⚡</button>` : ''}
            </div>
        </div>
    `, {maxWidth: 270}).openPopup();

    nmFetchCustTech(c, `nm-tech-${c.id}`);
    if (hasTr069) {
        nmFetchTr069(c.id, popupId);
    }
}

// Redaman + PON + IP PPPoE + NAS untuk popup pelanggan (dimuat saat diklik).
async function nmFetchCustTech(c, elId) {
    const el = () => document.getElementById(elId);
    const esc = v => String(v ?? '').replace(/[&<>"']/g, ch => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[ch]));
    try {
        const r = await fetch(`${URL_CUST_INFO}/${c.id}`, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
        if (!r.ok) throw new Error(r.status);
        const d = await r.json();
        // IP: utamakan RADIUS; fallback sesi dari "Cek Online" peta (jalur MikroTik).
        const sess = c.pppoe_username ? pppoeSessionData[c.pppoe_username] : null;
        const ip   = d.ip || (sess && sess.address) || null;
        const rxCol = d.rx === null ? '#9ca3af' : d.rx >= -24 ? '#16a34a' : d.rx >= -26 ? '#d97706' : d.rx >= -28 ? '#ea580c' : '#dc2626';
        const rxTip = d.rx === null ? '' : (d.rx_src === 'olt' ? 'Sinkron OLT' : 'Snapshot terakhir') + (d.rx_at ? ' · ' + d.rx_at : '');
        const pon = d.pon_port ? `${d.olt ? esc(d.olt) + ' · ' : ''}PON ${esc(d.pon_port)}${d.onu_id ? ' : ' + esc(d.onu_id) : ''}` : null;
        const row = (label, val) => `<div style="display:flex;justify-content:space-between;gap:8px;margin-top:2px">
            <span>${label}</span><span style="color:#374151;text-align:right">${val ?? '<span style="color:#9ca3af">—</span>'}</span></div>`;
        if (!el()) return;
        el().innerHTML =
            row('Redaman', d.rx === null ? null
                : `<span title="${esc(rxTip)}" style="font-family:monospace;font-weight:700;color:${rxCol}">${d.rx.toFixed(2)} dBm</span>`)
            + row('Port PON', pon ? `<span style="font-family:monospace">${pon}</span>` : null)
            + row(d.conn_type === 'static' ? 'IP Static' : 'IP PPPoE', ip ? `<span style="font-family:monospace">${esc(ip)}</span>` : null)
            + row('NAS', d.nas ? esc(d.nas) : null);
    } catch (e) {
        if (el()) el().innerHTML = '<span style="color:#ef4444">Gagal memuat info teknis.</span>';
    }
}

// ─── JB/Closure ────────────────────────────────────────────────────────────
function openJbPopup(jb, marker) {
    // Kabel fiber yang menempel di JB ini
    const linked = (allData.fiber_links||[]).filter(f =>
        (f.from_type === 'jb' && f.from_id === jb.id) || (f.to_type === 'jb' && f.to_id === jb.id));
    const cableRows = linked.length
        ? linked.map(f => {
            const other = (f.from_type === 'jb' && f.from_id === jb.id)
                ? fiberEndpointLabel(f.to_type, f.to_id)
                : fiberEndpointLabel(f.from_type, f.from_id);
            const strip = fiberLinkCoreList(f).map(c => `<span style="flex:1;height:4px;background:${c.color}"></span>`).join('');
            return `<div style="display:flex;align-items:center;gap:6px;padding:3px 0;border-bottom:1px solid #f3f4f6">
                <span style="display:flex;width:20px;border-radius:2px;overflow:hidden;border:1px solid #e5e7eb;flex-shrink:0">${strip}</span>
                <span style="font-size:11px;color:#374151;flex:1;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">${f.label || ('→ ' + other)}</span>
            </div>`;
        }).join('')
        : '<p style="color:#9ca3af;font-size:11px;text-align:center;padding:4px 0">Belum ada kabel</p>';

    const jbPhoto = jb.photo_url
        ? `<img src="${jb.photo_url}" alt="${jb.name}" style="width:100%;max-height:110px;object-fit:cover;border-radius:8px;margin-bottom:8px;display:block">`
        : '';

    marker.bindPopup(`
        <div style="min-width:200px;font-size:12px">
            ${jbPhoto}
            <div style="font-weight:700;font-size:13px;margin-bottom:2px">${jb.name}</div>
            <div style="color:#6b7280;font-size:11px;margin-bottom:6px">JB/Closure — titik sambungan kabel</div>
            ${fiberCoreBadgeHtml('jb', jb.id)}
            <div style="font-weight:600;font-size:11px;color:#374151;margin-bottom:2px">Kabel terhubung (${linked.length})</div>
            ${cableRows}
            ${nmActionRowHtml('jb', jb.id, jb.lat, jb.lng)}
            <button onclick="deleteJb(${jb.id})" style="width:100%;margin-top:6px;padding:4px 0;background:#fef2f2;color:#dc2626;border:1px solid #fecaca;border-radius:6px;font-size:11px;font-weight:600;cursor:pointer">
                <i class="fas fa-trash" style="font-size:9px"></i> Hapus JB/Closure
            </button>
        </div>
    `, {maxWidth: 250}).openPopup();
}

async function deleteJb(id) {
    const linked = (allData.fiber_links||[]).filter(f =>
        (f.from_type === 'jb' && f.from_id === id) || (f.to_type === 'jb' && f.to_id === id));
    if (!confirm('Hapus JB/Closure ini?' + (linked.length ? ` ${linked.length} kabel yang menempel ikut terhapus.` : ''))) return;
    try {
        const res  = await fetch(`${URL_JB_BASE}/${id}`, {method: 'DELETE', headers: {'X-CSRF-TOKEN': CSRF}});
        const data = await res.json();
        if (!data.success) { alert('Gagal menghapus.'); return; }
        allData.joint_boxes = (allData.joint_boxes||[]).filter(j => j.id !== id);
        allData.fiber_links = (allData.fiber_links||[]).filter(f =>
            !((f.from_type === 'jb' && f.from_id === id) || (f.to_type === 'jb' && f.to_id === id)));
        // Lepaskan ikatan core yang menunjuk JB ini di kabel lain
        (allData.fiber_links||[]).forEach(f => {
            if (!Array.isArray(f.cores)) return;
            f.cores = f.cores.map(c => (c && typeof c === 'object' && c.target_type === 'jb' && c.target_id === id)
                ? {...c, target_type: null, target_id: null} : c);
        });
        map.closePopup();
        renderAll(); updateStats(); renderFiberLegend();
    } catch (e) { alert('Gagal terhubung ke server.'); }
}

// ─── TR-069 helpers untuk network map ──────────────────────────────────────
function _rxC(v)   { return v==null?'#9ca3af':v>=-25?'#16a34a':v>=-28?'#d97706':'#dc2626'; }
function _tmpC(v)  { if(!v||v==='-') return '#9ca3af'; const n=parseInt(v); return n>70?'#dc2626':n>55?'#d97706':'#374151'; }
function _ponC(p)  { return p==='GPON'?'#7c3aed':p==='EPON'?'#2563eb':p==='Ethernet'?'#16a34a':'#6b7280'; }

async function nmFetchTr069(customerId, elId, forceRefresh = false) {
    const el    = document.getElementById(elId);
    const badge = document.getElementById(elId + '-badge');
    if (!el) return;
    el.innerHTML = '<span style="color:#9ca3af"><i class="fas fa-spinner" style="animation:spin 1s linear infinite"></i> Memuat…</span>';
    try {
        const res  = await fetch(`${TR069_BASE}/${customerId}` + (forceRefresh ? '?refresh=1' : ''));
        const json = await res.json();
        if (!res.ok || json.error) {
            el.innerHTML = `<span style="color:#f87171">${json.error==='no_device'?'Belum dikonfigurasi':'Tidak ditemukan'}</span>`;
            return;
        }
        const d = json.device;
        if (badge) {
            badge.textContent = json.cached ? '⚡cache' : '🔄live';
            badge.style.color = json.cached ? '#16a34a' : '#2563eb';
        }
        const rx = d.rx_power && d.rx_power !== '-' ? parseFloat(d.rx_power) : null;
        el.innerHTML = [
            d.serial     && d.serial    !=='-' ? `<div style="display:flex;justify-content:space-between;margin-bottom:2px"><span style="color:#9ca3af">SN</span><span style="font-family:monospace;font-weight:600;color:#374151">${d.serial}</span></div>` : '',
            d.model_class&& d.model_class!=='-' ? `<div style="display:flex;justify-content:space-between;margin-bottom:2px"><span style="color:#9ca3af">Model</span><span style="font-weight:600;color:#374151">${d.model_class}</span></div>` : '',
            d.pon_type   && d.pon_type   !=='-' ? `<div style="display:flex;justify-content:space-between;margin-bottom:2px"><span style="color:#9ca3af">PON</span><span style="font-weight:600;color:${_ponC(d.pon_type)}">${d.pon_type}</span></div>` : '',
            rx!=null                             ? `<div style="display:flex;justify-content:space-between;margin-bottom:2px"><span style="color:#9ca3af">RX Power</span><span style="font-family:monospace;font-weight:700;color:${_rxC(rx)}">${d.rx_power}</span></div>` : '',
            d.temperature&& d.temperature!=='-' ? `<div style="display:flex;justify-content:space-between;margin-bottom:2px"><span style="color:#9ca3af">Suhu</span><span style="font-family:monospace;color:${_tmpC(d.temperature)}">${d.temperature}</span></div>` : '',
            d.ssid       && d.ssid       !=='-' ? `<div style="display:flex;justify-content:space-between;margin-bottom:2px"><span style="color:#9ca3af">SSID</span><span style="color:#374151;max-width:140px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">${d.ssid}</span></div>` : '',
            d.pppoe_ip   && d.pppoe_ip   !=='-' ? `<div style="display:flex;justify-content:space-between"><span style="color:#9ca3af">IP PPPoE</span><span style="font-family:monospace;color:#374151">${d.pppoe_ip}</span></div>` : '',
        ].filter(Boolean).join('') || '<span style="color:#9ca3af">Tidak ada data</span>';
    } catch(e) {
        el.innerHTML = '<span style="color:#f87171">Gagal memuat</span>';
    }
}
function nmRefreshTr069(customerId, elId) { nmFetchTr069(customerId, elId, true); }

// ─── ODP select / connect ──────────────────────────────────────────────────
function selectOdp(odp, marker) {
    if (selectedOdp && odpMarkers[selectedOdp.id])
        nmSetIcon(odpMarkers[selectedOdp.id], odpIcon(false, isOdpAllOffline(selectedOdp.id)));
    selectedOdp = odp;
    nmSetIcon(marker, odpIcon(true, isOdpAllOffline(odp.id)));
    drawAllLines();
    showOdpPanel(odp);
    connectMode = false;
    document.getElementById('banner-connect').classList.add('hidden');
}

function deselectOdp() {
    if (selectedOdp && odpMarkers[selectedOdp.id])
        nmSetIcon(odpMarkers[selectedOdp.id], odpIcon(false, isOdpAllOffline(selectedOdp.id)));
    selectedOdp = null;
    drawAllLines();
    document.getElementById('odp-panel').classList.add('hidden');
    stopConnect();
}

function showOdpPanel(odp) {
    ensureSidePanel();
    document.getElementById('odp-panel').classList.remove('hidden');
    document.getElementById('odp-panel-name').textContent = odp.name;
    document.getElementById('odp-panel-info').innerHTML =
        (odp.odc_name ? `<div>ODC: <b>${odp.odc_name}</b></div>` : '') +
        `<div>Kapasitas: <b>${odp.customers_count||0} / ${odp.capacity||'-'}</b></div>`;
    renderOdpCustList(odp);
}

function renderOdpCustList(odp) {
    const el   = document.getElementById('odp-cust-list');
    const list = (allData.customers||[]).filter(c => c.odp_id === odp.id);
    if (!list.length) { el.innerHTML='<p class="text-xs text-gray-400 py-2 text-center">Belum ada pelanggan</p>'; return; }
    el.innerHTML = list.map(c=>`
        <div class="flex items-center justify-between bg-gray-50 rounded-lg px-2 py-1.5">
            <span class="text-xs text-gray-700 truncate">${c.name}</span>
            <button onclick="doDisconnect(${c.id})" class="text-red-400 hover:text-red-600 ml-1 flex-shrink-0" title="Putuskan"><i class="fas fa-unlink text-xs"></i></button>
        </div>`).join('');
}

function startConnect() {
    connectMode = true;
    (allData.customers||[]).forEach(c => { if(custMarkers[c.id]) nmSetIcon(custMarkers[c.id], custPinIcon(c, !c.odp_id)); });
    document.getElementById('banner-connect').classList.remove('hidden');
    document.getElementById('connect-text').textContent = 'Klik marker pelanggan → hubungkan ke ODP: ' + selectedOdp.name;
}

function stopConnect() {
    connectMode = false;
    document.getElementById('banner-connect').classList.add('hidden');
    (allData.customers||[]).forEach(c => { if(custMarkers[c.id]) nmSetIcon(custMarkers[c.id], custPinIcon(c,false)); });
}

async function doConnect(c) {
    if (!selectedOdp) return;
    if (!await postAssign(c.id, selectedOdp.id)) return;
    const obj = (allData.customers||[]).find(x=>x.id===c.id);
    if (obj) { obj.odp_id=selectedOdp.id; obj.odp_name=selectedOdp.name; }
    if (custMarkers[c.id]) nmSetIcon(custMarkers[c.id], custPinIcon({...c,odp_id:selectedOdp.id},false));
    selectedOdp.customers_count = (selectedOdp.customers_count||0)+1;
    drawAllLines(); showOdpPanel(selectedOdp); updateStats();
}

async function doDisconnect(customerId) {
    if (!await postAssign(customerId, null)) return;
    const obj = (allData.customers||[]).find(x=>x.id===customerId);
    if (obj) { obj.odp_id=null; obj.odp_name=null; }
    if (custMarkers[customerId]) nmSetIcon(custMarkers[customerId], custPinIcon(obj||{},false));
    if (selectedOdp) { selectedOdp.customers_count=Math.max(0,(selectedOdp.customers_count||1)-1); showOdpPanel(selectedOdp); }
    drawAllLines(); updateStats();
}

async function postAssign(customerId, odpId) {
    try {
        const r = await fetch(URL_ASSIGN,{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-TOKEN':CSRF},body:JSON.stringify({customer_id:customerId,odp_id:odpId})});
        return (await r.json()).success;
    } catch { return false; }
}

async function savePosition(type, id, latlng) {
    await fetch(URL_POS,{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-TOKEN':CSRF},body:JSON.stringify({type,id,lat:latlng.lat,lng:latlng.lng})});
}

// ─── Add mode ──────────────────────────────────────────────────────────────
const ADD_LABELS = {
    pop:'Klik peta untuk menentukan lokasi POP baru.',
    router:'Klik peta untuk menentukan lokasi Router baru.',
    odc:'Klik peta untuk menentukan lokasi ODC baru.',
    odp:'Klik peta untuk menentukan lokasi ODP baru.',
    jb:'Klik peta untuk menentukan lokasi JB/Closure (titik sambungan kabel) baru.',
};
function setAddMode(mode) {
    addMode = mode;
    document.getElementById('banner-mode').classList.remove('hidden');
    document.getElementById('banner-text').textContent = ADD_LABELS[mode] || '';
    map.getContainer().style.cursor = 'crosshair';
}
function cancelMode() {
    addMode = null;
    document.getElementById('banner-mode').classList.add('hidden');
    if (map) map.getContainer().style.cursor = '';
}

function openPlaceModal(type, lat, lng) {
    document.getElementById('place_lat').value  = lat;
    document.getElementById('place_lng').value  = lng;
    document.getElementById('place_coords_display').textContent = lat.toFixed(6)+', '+lng.toFixed(6);
    document.getElementById('place_name').value = '';

    const titles = {pop:'Tambah POP', router:'Tambah Router', odc:'Tambah ODC', odp:'Tambah ODP', jb:'Tambah JB/Closure'};
    document.getElementById('modal-place-title').textContent = titles[type] || 'Tambah';

    const actions = {pop:URL_POP_STORE, router:URL_RTR_STORE, odc:URL_ODC_STORE, odp:URL_ODP_STORE, jb:URL_JB_STORE};
    document.getElementById('form-place').action = actions[type] || '';

    document.getElementById('place_olt_wrap').classList.toggle('hidden', type !== 'odc');
    document.getElementById('place_odc_wrap').classList.toggle('hidden', type !== 'odp');
    document.getElementById('place_pop_wrap').classList.toggle('hidden', type !== 'router');
    document.getElementById('place_cap_wrap').classList.toggle('hidden', type !== 'odc' && type !== 'odp');

    document.getElementById('modal-place').classList.remove('hidden');
}
function closePlaceModal() {
    document.getElementById('modal-place').classList.add('hidden');
}

// ─── Kabel Fiber (garis manual berwarna) ───────────────────────────────────
// 12 warna standar kode warna fiber optik (urutan tube/core standar)
const FIBER_COLORS = [
    {name:'Biru',    hex:'#2563eb'}, {name:'Oranye', hex:'#f97316'},
    {name:'Hijau',   hex:'#16a34a'}, {name:'Coklat', hex:'#92400e'},
    {name:'Abu-abu', hex:'#6b7280'}, {name:'Putih',  hex:'#f8fafc'},
    {name:'Merah',   hex:'#dc2626'}, {name:'Hitam',  hex:'#111827'},
    {name:'Kuning',  hex:'#eab308'}, {name:'Ungu',   hex:'#7c3aed'},
    {name:'Pink',    hex:'#ec4899'}, {name:'Aqua',   hex:'#06b6d4'},
];
const CABLE_TYPE_LABELS = {odc:'ODC', odp:'ODP', olt:'OLT', pop:'POP', jb:'JB'};

function fiberEndpoint(type, id) {
    const src = {odc: allData.odcs, odp: allData.odps, olt: allData.olts, pop: allData.pops, jb: allData.joint_boxes}[type];
    return (src || []).find(x => x.id === id);
}
function fiberEndpointLabel(type, id) {
    if (!type) return 'Titik bebas';
    const obj = fiberEndpoint(type, id);
    return `${CABLE_TYPE_LABELS[type] || type} ${obj ? obj.name : '#' + id}`;
}

let cablePath     = [];    // jalur titik-titik yang sedang ditarik [[lat,lng],...]
let cableTempLine = null;  // preview garis putus-putus saat menarik

function toggleCableMode() {
    if (cableMode) { stopCableMode(); return; }
    if (moveMode) toggleMoveMode();
    cableMode   = true;
    cableSource = null;
    cablePath   = [];
    document.getElementById('btn-cable').style.cssText = 'background:#0891b2;color:#fff;border-color:#0891b2';
    document.getElementById('btn-cable-label').textContent = 'Kabel Aktif';
    document.getElementById('banner-cable').classList.remove('hidden');
    updateCableBanner();
    map.getContainer().style.cursor = 'crosshair';
}

function stopCableMode() {
    cableMode   = false;
    cableSource = null;
    cablePath   = [];
    if (cableTempLine) { cableTempLine.remove(); cableTempLine = null; }
    document.getElementById('cable-draw-panel').classList.add('hidden');
    document.getElementById('btn-cable').style.cssText = '';
    document.getElementById('btn-cable-label').textContent = 'Tarik Kabel';
    document.getElementById('banner-cable').classList.add('hidden');
    if (map) map.getContainer().style.cursor = '';
}

function updateCableTemp() {
    if (cableTempLine) { cableTempLine.remove(); cableTempLine = null; }
    if (cablePath.length >= 2)
        cableTempLine = L.polyline(cablePath, {color: '#0891b2', weight: 3, dashArray: '6 6', opacity: 0.8, interactive: false}).addTo(map);
}

// Total panjang jalur (meter) & format tampil
function pathDistance(pts) {
    let m = 0;
    for (let i = 0; i < pts.length - 1; i++)
        m += L.latLng(pts[i]).distanceTo(L.latLng(pts[i+1]));
    return m;
}
function fmtDistance(m) {
    return m < 1000 ? Math.round(m) + ' m' : (m / 1000).toFixed(2) + ' km';
}

function updateCableBanner() {
    const n = cablePath.length;
    document.getElementById('btn-cable-finish').classList.toggle('hidden', n < 2);
    document.getElementById('cable-text').innerHTML = !n
        ? 'Klik <b>marker</b> (ODC/ODP/OLT/POP/JB) atau <b>titik bebas</b> di peta untuk memulai jalur kabel.'
        : `Jalur: <b>${n} titik</b>${cableSource ? ` (mulai dari ${CABLE_TYPE_LABELS[cableSource.type]} ${cableSource.name})` : ''} — klik peta utk menambah titik, klik marker utk mengakhiri di titik itu, atau tekan <b>Simpan Jalur</b>.`;

    // Panel kecil melayang: jumlah titik + total jarak + Simpan/Batal
    const panel = document.getElementById('cable-draw-panel');
    panel.classList.toggle('hidden', !cableMode || n < 1);
    if (cableMode && n >= 1) {
        document.getElementById('cable-draw-info').innerHTML =
            `<b>${n} titik</b> — ± <b>${fmtDistance(pathDistance(cablePath))}</b>`;
        document.getElementById('cable-draw-save').disabled = n < 2;
    }
}

// Batalkan jalur yang sedang ditarik (mode kabel tetap aktif)
function cancelCablePath() {
    cablePath = []; cableSource = null;
    if (cableTempLine) { cableTempLine.remove(); cableTempLine = null; }
    updateCableBanner();
}

// Klik peta (bukan marker) di mode kabel → tambah titik jalur
function addCablePathPoint(latlng) {
    cablePath.push([latlng.lat, latlng.lng]);
    updateCableTemp();
    updateCableBanner();
}

// Selesaikan jalur tanpa marker tujuan (ujung bebas)
function finishCablePath() {
    if (cablePath.length < 2) { alert('Jalur kabel butuh minimal 2 titik.'); return; }
    openFiberModal({from: cableSource ? {...cableSource} : null, to: null, path: [...cablePath]});
}

function handleCableClick(type, obj) {
    map.closePopup();
    if (!obj.lat || !obj.lng) { alert('Titik ini belum punya koordinat.'); return; }
    if (!cablePath.length) {
        // Mulai jalur dari marker ini
        cableSource = {type, id: obj.id, name: obj.name};
        cablePath.push([obj.lat, obj.lng]);
        updateCableTemp();
        updateCableBanner();
        return;
    }
    if (cableSource && cablePath.length === 1 && cableSource.type === type && cableSource.id === obj.id) {
        alert('Titik asal dan tujuan tidak boleh sama.');
        return;
    }
    // Akhiri jalur di marker ini
    cablePath.push([obj.lat, obj.lng]);
    openFiberModal({from: cableSource ? {...cableSource} : null, to: {type, id: obj.id, name: obj.name}, path: [...cablePath]});
}

// Modal fiber: mode buat (pendingCable terisi) atau mode edit (editingFiberId terisi)
let pendingCable   = null;
let editingFiberId = null;
let fiberCores     = [];   // urutan warna isi (core) kabel yang dipilih

function openFiberModal(pending = null, editLink = null) {
    pendingCable   = pending;
    editingFiberId = editLink ? editLink.id : null;

    const epLabel = p => p ? `${CABLE_TYPE_LABELS[p.type]} <b>${p.name}</b>` : '<b>Titik bebas</b>';
    const fromTo = pending
        ? `${epLabel(pending.from)} <i class="fas fa-arrow-right mx-1 text-cyan-500"></i> ${epLabel(pending.to)}${pending.path ? `<br><span class="text-gray-500">${pending.path.length} titik — panjang ± <b>${fmtDistance(pathDistance(pending.path))}</b></span>` : ''}`
        : `${fiberEndpointLabel(editLink.from_type, editLink.from_id)} <i class="fas fa-arrow-right mx-1 text-cyan-500"></i> ${fiberEndpointLabel(editLink.to_type, editLink.to_id)}`;
    document.getElementById('fiber-fromto').innerHTML = fromTo;
    document.getElementById('fiber-label').value = editLink ? (editLink.label || '') : '';
    fiberCores = editLink
        ? fiberLinkCoreList(editLink).map(c => ({...c, name: c.name || ''}))
        : [];
    renderFiberSwatches();
    document.getElementById('modal-fiber').classList.remove('hidden');
}

function closeFiberModal() {
    // Batal saat sedang membuat kabel → buang jalur yang sedang ditarik
    if (pendingCable) {
        cablePath = []; cableSource = null;
        if (cableTempLine) { cableTempLine.remove(); cableTempLine = null; }
        if (cableMode) updateCableBanner();
    }
    pendingCable = null; editingFiberId = null;
    document.getElementById('modal-fiber').classList.add('hidden');
}

// Klik swatch = tambah/hapus warna dari isi kabel (multi-pilih, urutan = urutan klik)
function toggleFiberCore(hex) {
    const i = fiberCores.findIndex(c => c.color === hex);
    if (i >= 0) fiberCores.splice(i, 1); else fiberCores.push({color: hex, name: '', target_type: null, target_id: null});
    renderFiberSwatches();
}
function addCustomCore(hex) {
    if (!fiberCores.some(c => c.color === hex)) fiberCores.push({color: hex, name: '', target_type: null, target_id: null});
    renderFiberSwatches();
}
function removeFiberCore(idx) {
    fiberCores.splice(idx, 1);
    renderFiberSwatches();
}
function setCoreName(idx, val) {
    if (fiberCores[idx]) fiberCores[idx].name = val;
}

function renderFiberSwatches() {
    const selColors = fiberCores.map(c => c.color);
    document.getElementById('fiber-swatches').innerHTML = FIBER_COLORS.map(c => {
        const sel = selColors.includes(c.hex);
        return `<button type="button" onclick="toggleFiberCore('${c.hex}')" title="${c.name}"
                style="width:10px;height:10px;background:${c.hex};border-radius:3px;cursor:pointer;
                       border:${sel ? '2px solid #0891b2' : '1px solid #94a3b8'};
                       box-shadow:${sel ? '0 0 0 1.5px #cffafe' : 'inset 0 0 0 1px rgba(0,0,0,.08)'}"></button>`;
    }).join('');
    // Daftar core terpilih: kotak warna + input nama per core + hapus
    document.getElementById('fiber-core-list').innerHTML = fiberCores.length
        ? fiberCores.map((c, i) => `
            <div class="flex items-center gap-1.5">
                <span class="text-[10px] text-gray-400 w-4 text-right flex-shrink-0">${i+1}.</span>
                <span style="width:14px;height:14px;background:${c.color};border-radius:4px;border:1px solid #94a3b8;box-shadow:inset 0 0 0 1px rgba(0,0,0,.08);flex-shrink:0"></span>
                <input type="text" value="${(c.name || '').replace(/"/g, '&quot;')}" maxlength="50"
                       placeholder="Nama core (mis. ke ODP-01)" oninput="setCoreName(${i}, this.value)"
                       class="flex-1 px-2 py-1 border border-gray-200 rounded text-[11px] focus:outline-none focus:ring-1 focus:ring-cyan-500">
                <button type="button" onclick="removeFiberCore(${i})" title="Buang core ini"
                        class="text-red-400 hover:text-red-600 flex-shrink-0 px-0.5"><i class="fas fa-times text-[10px]"></i></button>
            </div>`).join('')
        : '<p class="text-[10px] text-gray-400 text-center py-1.5">Klik kotak warna di atas untuk menambah isi kabel</p>';
}

async function saveFiberModal() {
    if (!fiberCores.length) { alert('Pilih minimal satu warna isi kabel.'); return; }
    const cores = fiberCores.map(c => ({color: c.color, name: (c.name || '').trim() || null,
                                        target_type: c.target_type || null, target_id: c.target_id || null}));
    const color = cores[0].color;
    const label = document.getElementById('fiber-label').value.trim() || null;
    try {
        let res, data;
        if (editingFiberId) {
            res  = await fetch(`${URL_FIBER_BASE}/${editingFiberId}`, {
                method: 'PATCH',
                headers: {'Content-Type':'application/json','X-CSRF-TOKEN':CSRF},
                body: JSON.stringify({color, cores, label}),
            });
            data = await res.json();
            if (!data.success) { alert(data.message || 'Gagal menyimpan.'); return; }
            const link = (allData.fiber_links||[]).find(f => f.id === editingFiberId);
            if (link) { link.color = color; link.cores = cores; link.label = label; }
        } else if (pendingCable) {
            res = await fetch(URL_FIBER_BASE, {
                method: 'POST',
                headers: {'Content-Type':'application/json','X-CSRF-TOKEN':CSRF},
                body: JSON.stringify({
                    from_type: pendingCable.from?.type ?? null, from_id: pendingCable.from?.id ?? null,
                    to_type:   pendingCable.to?.type   ?? null, to_id:   pendingCable.to?.id   ?? null,
                    waypoints: (pendingCable.path && pendingCable.path.length >= 2) ? pendingCable.path : null,
                    color, cores, label,
                }),
            });
            data = await res.json();
            if (!data.success) { alert(data.message || 'Gagal menyimpan.'); return; }
            allData.fiber_links = allData.fiber_links || [];
            allData.fiber_links.push(data.link);
            // Jalur & source dibersihkan oleh closeFiberModal (mode kabel tetap aktif,
            // siap tarik kabel berikutnya)
        }
        closeFiberModal();
        map.closePopup();
        drawAllLines();
        renderFiberLegend();
    } catch (e) { alert('Gagal terhubung ke server.'); }
}

function editFiberLink(id) {
    const link = (allData.fiber_links||[]).find(f => f.id === id);
    if (link) openFiberModal(null, link);
}

async function deleteFiberLink(id) {
    if (!confirm('Hapus kabel fiber ini?')) return;
    try {
        const res  = await fetch(`${URL_FIBER_BASE}/${id}`, {
            method: 'DELETE',
            headers: {'X-CSRF-TOKEN': CSRF},
        });
        const data = await res.json();
        if (!data.success) { alert('Gagal menghapus.'); return; }
        allData.fiber_links = (allData.fiber_links||[]).filter(f => f.id !== id);
        map.closePopup();
        drawAllLines();
        renderFiberLegend();
    } catch (e) { alert('Gagal terhubung ke server.'); }
}

// ─── Tanam titik (ODP/ODC/JB) di atas kabel, terikat 1 warna core ──────────
let fiberPointCtx = null;   // {linkId, type, lat, lng, coreIdx}

function openFiberPointModal(linkId, lat, lng, type) {
    const fl = (allData.fiber_links||[]).find(f => f.id === linkId);
    if (!fl) return;
    map.closePopup();
    // Snap koordinat klik ke titik terdekat PADA garis kabel (klik bisa meleset
    // beberapa px krn garis interaksi lebar) — titik baru selalu nempel di jalur
    const entry = allLines.find(l => l.key === 'fiber-' + linkId);
    if (entry) {
        const cp = entry.line.closestLayerPoint(map.latLngToLayerPoint(L.latLng(lat, lng)));
        if (cp) { const ll = map.layerPointToLatLng(cp); lat = ll.lat; lng = ll.lng; }
    }
    fiberPointCtx = {linkId, type, lat, lng, coreIdx: null};
    const label = {odp:'ODP', odc:'ODC', jb:'JB/Closure'}[type];
    document.getElementById('fiber-point-title').innerHTML =
        `<i class="fas fa-plus mr-1.5 text-cyan-600"></i>Tanam ${label} di Kabel${fl.label ? ' — ' + fl.label : ''}`;
    document.getElementById('fiber-point-name').value = '';
    renderFiberPointCores();
    document.getElementById('modal-fiber-point').classList.remove('hidden');
}

function closeFiberPointModal() {
    fiberPointCtx = null;
    document.getElementById('modal-fiber-point').classList.add('hidden');
}

function selectFiberPointCore(idx) {
    if (fiberPointCtx) fiberPointCtx.coreIdx = idx;
    renderFiberPointCores();
}

function renderFiberPointCores() {
    const fl = (allData.fiber_links||[]).find(f => f.id === fiberPointCtx.linkId);
    const cores = fiberLinkCoreList(fl);
    // Tiap core tampil sebagai chip bernomor (warna terang spt putih tetap terlihat)
    document.getElementById('fiber-point-cores').innerHTML = cores.map((c, i) => {
        const used = !!c.target_type;
        const sel  = fiberPointCtx.coreIdx === i;
        const tip  = used
            ? `${c.name || 'Core ' + (i+1)} — terpakai: ${fiberEndpointLabel(c.target_type, c.target_id)}`
            : (c.name || 'Core ' + (i+1));
        return `<button type="button" ${used ? 'disabled' : `onclick="selectFiberPointCore(${i})"`} title="${tip.replace(/"/g,'&quot;')}"
                style="display:flex;align-items:center;gap:4px;padding:3px 6px;border-radius:6px;background:#f9fafb;
                       cursor:${used ? 'not-allowed' : 'pointer'};opacity:${used ? 0.35 : 1};
                       border:${sel ? '2px solid #0891b2' : '1px solid #d1d5db'};
                       box-shadow:${sel ? '0 0 0 2px #cffafe' : 'none'}">
                <span style="width:16px;height:16px;background:${c.color};border-radius:4px;border:1px solid #94a3b8;box-shadow:inset 0 0 0 1px rgba(0,0,0,.08);flex-shrink:0"></span>
                <span style="font-size:10px;color:#374151;font-weight:600">${i+1}</span>
            </button>`;
    }).join('');
    // Info jumlah core di label
    document.getElementById('fiber-point-core-label').innerHTML =
        `Konek ke Warna Core (${cores.length} core) <span class="text-red-500">*</span>`;
}

async function saveFiberPoint() {
    if (!fiberPointCtx) return;
    const name = document.getElementById('fiber-point-name').value.trim();
    if (!name) { alert('Isi nama titik.'); return; }
    if (fiberPointCtx.coreIdx === null) { alert('Pilih warna core untuk titik ini.'); return; }
    try {
        const res = await fetch(`${URL_FIBER_BASE}/${fiberPointCtx.linkId}/add-point`, {
            method: 'POST',
            headers: {'Content-Type':'application/json','X-CSRF-TOKEN':CSRF},
            body: JSON.stringify({
                type: fiberPointCtx.type, name,
                core_index: fiberPointCtx.coreIdx,
                lat: fiberPointCtx.lat, lng: fiberPointCtx.lng,
            }),
        });
        const data = await res.json();
        if (!data.success) { alert(data.message || 'Gagal menyimpan.'); return; }
        // Masukkan titik baru + core ter-update ke data lokal
        const bucket = {odp:'odps', odc:'odcs', jb:'joint_boxes'}[data.type];
        (allData[bucket] = allData[bucket] || []).push(data.point);
        const link = (allData.fiber_links||[]).find(f => f.id === fiberPointCtx.linkId);
        if (link) link.cores = data.link.cores;
        closeFiberPointModal();
        renderAll(); updateStats(); renderFiberLegend();
    } catch (e) { alert('Gagal terhubung ke server.'); }
}

function renderFiberLegend() {
    const links = allData.fiber_links || [];
    const card  = document.getElementById('card-fiber');
    card.classList.toggle('hidden', !links.length);
    document.getElementById('fiber-legend').innerHTML = links.map(f => {
        const cores = fiberLinkCores(f);
        const strip = cores.map(c => `<span style="flex:1;height:5px;background:${c}"></span>`).join('');
        return `
        <div class="flex items-center gap-2 cursor-pointer hover:bg-gray-50 rounded-lg px-1 py-0.5" onclick="editFiberLink(${f.id})" title="${cores.length} core — klik untuk ubah warna/nama">
            <span style="display:flex;width:24px;border-radius:2px;overflow:hidden;border:1px solid #e5e7eb;flex-shrink:0">${strip}</span>
            <span class="text-xs text-gray-700 truncate">${f.label || ((!f.from_type && !f.to_type) ? 'Kabel #' + f.id : fiberEndpointLabel(f.from_type,f.from_id) + ' → ' + fiberEndpointLabel(f.to_type,f.to_id))}</span>
        </div>`;
    }).join('');
}

// ─── Fullscreen ────────────────────────────────────────────────────────────
// ─── Toggle side panel (legenda & statistik) ───────────────────────────────
// Default TERSEMBUNYI (peta lebih lebar). Panel POP/ODP berada di dalamnya,
// jadi showPopPanel/showOdpPanel membukanya otomatis lewat ensureSidePanel().
let sidePanelVisible = false;
function ensureSidePanel() { if (!sidePanelVisible) toggleSidePanel(); }
function toggleSidePanel() {
    sidePanelVisible = !sidePanelVisible;
    const panel   = document.getElementById('side-panel');
    const chevron = document.getElementById('chevron-side');
    panel.style.display = sidePanelVisible ? '' : 'none';
    chevron.style.transform = sidePanelVisible ? '' : 'rotate(180deg)';
    setTimeout(() => { if (map) map.invalidateSize(); }, 50);
}

function toggleFullscreen() {
    const wrapper = document.getElementById('map-fullscreen-wrapper');
    const icon    = document.getElementById('icon-fullscreen');
    if (!document.fullscreenElement) {
        (wrapper.requestFullscreen || wrapper.webkitRequestFullscreen || wrapper.mozRequestFullScreen).call(wrapper);
    } else {
        (document.exitFullscreen || document.webkitExitFullscreen || document.mozCancelFullScreen).call(document);
    }
}

document.addEventListener('fullscreenchange', onFullscreenChange);
document.addEventListener('webkitfullscreenchange', onFullscreenChange);
document.addEventListener('mozfullscreenchange', onFullscreenChange);

function onFullscreenChange() {
    const isFs   = !!document.fullscreenElement;
    const mapEl  = document.getElementById('network-map');
    const icon   = document.getElementById('icon-fullscreen');
    icon.className = isFs ? 'fas fa-compress' : 'fas fa-expand';
    mapEl.style.height = isFs ? '100vh' : '620px';
    setTimeout(() => { if (map) map.invalidateSize(); }, 50);
}

// ─── Move mode ─────────────────────────────────────────────────────────────
function toggleMoveMode() {
    if (!moveMode && cableMode) stopCableMode();
    moveMode = !moveMode;
    const btn   = document.getElementById('btn-move');
    const label = document.getElementById('btn-move-label');
    if (moveMode) {
        btn.style.cssText = 'background:#7c3aed;color:#fff;border-color:#7c3aed';
        label.textContent = 'Geser Aktif';
    } else {
        btn.style.cssText = '';
        label.textContent = 'Mode Geser';
    }
    const allMarkers = [
        ...Object.values(popMarkers), ...Object.values(rtrMarkers), ...Object.values(oltMarkers),
        ...Object.values(odcMarkers), ...Object.values(odpMarkers), ...Object.values(jbMarkers)
    ];
    allMarkers.forEach(m => moveMode ? m.dragging.enable() : m.dragging.disable());
    moveMode ? renderHandles() : handleLayer.clearLayers();
    if (map) map.getContainer().style.cursor = moveMode ? 'grab' : '';
}

// ── Cek Coverage (tempel link Google Maps → ODP terdekat) ──────────────────
let covLayer = null;
function openCoverageModal() {
    document.getElementById('modal-coverage').classList.remove('hidden');
    setTimeout(() => document.getElementById('cov-input').focus(), 50);
}
function closeCoverageModal() {
    document.getElementById('modal-coverage').classList.add('hidden');
    if (covLayer) { covLayer.remove(); covLayer = null; }   // bersihkan marker dari peta
    covShowOthers();
}

// Saat hasil cek coverage tampil, sembunyikan semua layer lain (POP, OLT, ODC,
// ODP, pelanggan, garis, kabel, KML) → peta hanya berisi titik dicek, 5 ODP &
// 10 pelanggan terdekat. Layer dipulihkan saat panel ditutup / tombol ditekan.
let covIsolated = false;
function covOtherLayers() {
    return [topoLineLayer, odcLineLayer, fiberLineLayer, lineLayer, popLayer, rtrLayer, oltLayer,
            odcLayer, odpLayer, jbLayer, custLayer, handleLayer, kmlLayerGroup,
            ...(typeof nmLiveLayers === 'function' ? nmLiveLayers() : [])].filter(Boolean);
}
function covHideOthers() {
    covIsolated = true;
    map.closePopup();
    covOtherLayers().forEach(l => { if (map.hasLayer(l)) map.removeLayer(l); });
    covUpdateToggle();
}
function covShowOthers() {
    if (!covIsolated) return;
    covIsolated = false;
    covOtherLayers().forEach(l => { if (!map.hasLayer(l)) map.addLayer(l); });
    if (covLayer) covLayer.bringToFront?.();
    covUpdateToggle();
}
function covToggleOthers() { covIsolated ? covShowOthers() : covHideOthers(); }
function covUpdateToggle() {
    const b = document.getElementById('cov-toggle-others');
    if (!b) return;
    b.innerHTML = covIsolated
        ? '<i class="fas fa-eye mr-1"></i>Tampilkan semua titik peta'
        : '<i class="fas fa-eye-slash mr-1"></i>Sembunyikan titik lain';
}
// Ekstrak koordinat dari teks (link Google Maps / "lat,lng"). URUTAN penting:
// pin asli (!3d!4d / q= / ll=) didahulukan; @lat,lng = pusat viewport (fallback).
function covExtractCoords(text) {
    const t = (text || '').trim();
    const pats = [
        /!3d(-?\d+\.\d+)!4d(-?\d+\.\d+)/,
        /[?&]q=(-?\d+\.\d+),(-?\d+\.\d+)/,
        /[?&]ll=(-?\d+\.\d+),(-?\d+\.\d+)/,
        /\/search\/(-?\d+\.\d+),\+?(-?\d+\.\d+)/,
        /@(-?\d+\.\d+),(-?\d+\.\d+)/,
        /^\s*(-?\d+\.\d+)\s*,\s*(-?\d+\.\d+)\s*$/,
    ];
    for (const re of pats) {
        const m = t.match(re);
        if (m) return { lat: parseFloat(m[1]), lng: parseFloat(m[2]) };
    }
    return null;
}
async function runCoverageCheck() {
    const input  = document.getElementById('cov-input').value.trim();
    const status = document.getElementById('cov-status');
    const result = document.getElementById('cov-result');
    const btn    = document.getElementById('cov-btn');
    result.classList.add('hidden'); result.innerHTML = '';
    status.classList.remove('hidden');
    if (!input) { status.className = 'text-xs text-red-500'; status.textContent = 'Masukkan link atau koordinat.'; return; }
    status.className = 'text-xs text-gray-500'; status.textContent = 'Memproses…';
    btn.disabled = true;

    let coord = covExtractCoords(input);
    // Link pendek (goo.gl/maps.app) → resolve di server.
    if (!coord) {
        try {
            const r = await fetch('{{ route('util.resolve-gmaps') }}?url=' + encodeURIComponent(input));
            const d = await r.json();
            if (d.lat && d.lng) coord = { lat: parseFloat(d.lat), lng: parseFloat(d.lng) };
        } catch (e) {}
    }
    if (!coord) {
        btn.disabled = false;
        status.className = 'text-xs text-red-500';
        status.textContent = 'Koordinat tidak ditemukan. Salin link lokasi (pin) lengkap dari Google Maps.';
        return;
    }

    try {
        const r = await fetch(`{{ route('network-map.coverage-check') }}?lat=${coord.lat}&lng=${coord.lng}`, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
        const d = await r.json();
        status.classList.add('hidden');
        renderCoverage(d, coord);
    } catch (e) {
        status.className = 'text-xs text-red-500'; status.textContent = 'Gagal memuat data coverage.';
    } finally {
        btn.disabled = false;
    }
}
let _covCoord = null;    // titik yang dicek {lat,lng}
let _covOdps  = [];      // daftar ODP terdekat dari server
let _covSel   = 0;       // index ODP yang sedang dipilih untuk jalur
let _covCusts = [];      // 10 pelanggan terdekat (A+B) + redaman

function covEsc(v) {
    return String(v ?? '').replace(/[&<>"']/g, ch => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[ch]));
}
// Warna redaman — ambang sama dgn kolom Signal di daftar pelanggan.
function covRxClass(rx) {
    if (rx === null || rx === undefined) return 'bg-gray-100 text-gray-400';
    if (rx >= -24) return 'bg-green-100 text-green-700';
    if (rx >= -26) return 'bg-amber-100 text-amber-700';
    if (rx >= -28) return 'bg-orange-100 text-orange-700';
    return 'bg-red-100 text-red-700';
}
function covRxColor(rx) {
    if (rx === null || rx === undefined) return '#9ca3af';
    if (rx >= -24) return '#16a34a';
    if (rx >= -26) return '#d97706';
    if (rx >= -28) return '#ea580c';
    return '#dc2626';
}
function covCustomersHtml(list) {
    let h = `<div class="pt-2 mt-1 border-t border-gray-100">
        <p class="text-xs font-semibold text-gray-700 mb-1"><i class="fas fa-users mr-1 text-purple-500"></i>${list.length} Pelanggan Terdekat</p>`;
    if (!list.length) {
        return h + '<p class="text-sm text-gray-400 text-center py-3">Tidak ada pelanggan dengan koordinat.</p></div>';
    }
    const rxs = list.map(c => c.rx).filter(v => v !== null);
    if (rxs.length) {
        const avg = rxs.reduce((a, b) => a + b, 0) / rxs.length;
        h += `<p class="text-[11px] text-gray-500 mb-1.5">Rata-rata redaman ${rxs.length} pelanggan:
            <span class="inline-flex px-1.5 rounded-full font-mono font-semibold ${covRxClass(avg)}">${avg.toFixed(2)} dBm</span>
            · terburuk <span class="font-mono">${Math.min(...rxs).toFixed(2)}</span></p>`;
    }
    h += '<div class="space-y-1.5">';
    list.forEach((c, i) => {
        const rxTxt = c.rx === null ? '—' : c.rx.toFixed(2) + ' dBm';
        const rxTip = c.rx === null ? 'Redaman belum tersedia'
            : (c.rx_src === 'olt' ? 'Sinkron OLT' : 'Snapshot terakhir') + (c.rx_at ? ' · ' + c.rx_at : '');
        const off = c.status !== 'active';
        const meta = [c.customer_id, c.package, c.odp ? 'ODP ' + c.odp : null].filter(Boolean).map(covEsc).join(' · ');
        h += `<div class="flex items-center justify-between gap-2 px-3 py-2 rounded-lg border border-gray-100 bg-white hover:bg-purple-50 cursor-pointer"
                   onclick="covFocusCustomer(${i})">
            <div class="min-w-0">
                <div class="text-sm font-medium text-gray-800 truncate">
                    ${covEsc(c.name)}
                    <span class="text-[9px] px-1 rounded ${c.company === 'B' ? 'bg-indigo-100 text-indigo-700' : 'bg-gray-100 text-gray-600'}">${c.company}</span>
                    ${off ? `<span class="text-[9px] px-1 rounded bg-red-50 text-red-600">${covEsc(String(c.status || "").replace("_", " "))}</span>` : ''}
                </div>
                <div class="text-[11px] text-gray-400 truncate">${meta || '-'}</div>
            </div>
            <div class="text-right shrink-0">
                <div class="text-xs font-semibold text-gray-700">${c.distance_m} m</div>
                <span title="${covEsc(rxTip)}" class="inline-flex px-1.5 py-0.5 text-[10px] font-semibold rounded-full font-mono ${covRxClass(c.rx)}">${rxTxt}</span>
                <a href="${covEsc(c.url)}" target="_blank" rel="noopener" onclick="event.stopPropagation()"
                   class="ml-1 text-[10px] text-blue-600 hover:underline" title="Buka detail pelanggan"><i class="fas fa-up-right-from-square"></i></a>
            </div>
        </div>`;
    });
    return h + '</div></div>';
}
// Klik pelanggan di daftar → pusatkan peta & buka tooltip-nya.
function covFocusCustomer(i) {
    const c = _covCusts[i];
    if (!c || !(window.L && map)) return;
    map.setView([c.lat, c.lng], Math.max(map.getZoom(), 18));
    const m = c._marker;
    if (m) m.openTooltip();
}

function renderCoverage(d, coord) {
    const result = document.getElementById('cov-result');
    _covCoord = coord;
    _covOdps  = d.odps || [];
    _covCusts = d.customers || [];
    _covSel   = 0;
    let html = '';
    if (d.covered) {
        html += `<div class="flex items-center gap-2 px-3 py-2 rounded-lg bg-green-50 border border-green-200 text-green-700 text-sm font-medium">
            <i class="fas fa-circle-check"></i> Ter-cover — ODP terdekat dalam ${d.radius_m} m &amp; masih ada slot.</div>`;
    } else {
        html += `<div class="flex items-center gap-2 px-3 py-2 rounded-lg bg-amber-50 border border-amber-200 text-amber-700 text-sm font-medium">
            <i class="fas fa-triangle-exclamation"></i> Di luar coverage ideal (ODP terlalu jauh / penuh).</div>`;
    }
    if (!_covOdps.length) {
        html += `<p class="text-sm text-gray-400 text-center py-3">Tidak ada ODP aktif dengan koordinat.</p>`;
    } else {
        html += '<p class="text-[11px] text-gray-400">Klik ODP untuk mengubah jalur cek ke ODP tersebut.</p>';
        html += '<div class="space-y-1.5" id="cov-odp-list">';
        _covOdps.forEach((o, i) => {
            const full = o.free <= 0;
            html += `<button type="button" id="cov-odp-${i}" onclick="selectCoverageOdp(${i})"
                class="cov-odp-item w-full text-left flex items-center justify-between gap-3 px-3 py-2 rounded-lg border border-gray-100 bg-white hover:bg-blue-50">
                <div class="min-w-0">
                    <div class="text-sm font-medium text-gray-800 truncate">${o.name} ${i===0 ? '<span class=\"text-[10px] text-blue-600\">(terdekat)</span>' : ''}</div>
                    <div class="text-[11px] text-gray-400 truncate">${o.address || '-'}</div>
                </div>
                <div class="text-right shrink-0">
                    <div class="text-sm font-semibold text-gray-700">${o.distance_m} m</div>
                    <div class="text-[11px] ${full ? 'text-red-500' : 'text-emerald-600'}">${full ? 'Penuh' : 'Sisa '+o.free}/${o.capacity}</div>
                </div>
            </button>`;
        });
        html += '</div><div id="cov-route-info" class="hidden"></div>';
    }
    html += covCustomersHtml(_covCusts);
    html += `<button type="button" id="cov-toggle-others" onclick="covToggleOthers()"
        class="w-full mt-1 px-3 py-1.5 text-xs font-medium rounded-lg border border-gray-200 text-gray-600 hover:bg-gray-50"></button>`;
    result.innerHTML = html;
    result.classList.remove('hidden');

    covHideOthers();
    if (_covOdps.length || _covCusts.length) covDrawTo(0, true);
}

// Gambar/GAMBAR ULANG titik + ODP + jalur ke ODP index `idx`. Dipanggil ulang
// saat user klik ODP lain di daftar → jalur berubah ke ODP yang dipilih.
function covDrawTo(idx, doFit) {
    _covSel = idx;
    if (!(window.L && map && _covCoord)) return;
    const coord = _covCoord, odps = _covOdps;
    const p0 = [coord.lat, coord.lng];

    if (covLayer) covLayer.remove();
    covLayer = L.layerGroup().addTo(map);

    // Titik lokasi yang ditempel — pin merah.
    L.marker(p0, {
        icon: L.divIcon({ className: '',
            html: '<div style="width:20px;height:20px;background:#dc2626;border:3px solid #fff;border-radius:50%;box-shadow:0 0 0 2px #dc2626;"></div>',
            iconSize: [20, 20], iconAnchor: [10, 10] }),
        zIndexOffset: 1000,
    }).addTo(covLayer).bindTooltip('Lokasi dicek', { permanent: false });

    // Marker semua ODP (yang dipilih = biru besar, lainnya oranye).
    const pts = [p0];
    odps.forEach((o, i) => {
        const sel = i === idx;
        L.circleMarker([o.lat, o.lng], {
            radius: sel ? 10 : 6, color: '#fff', weight: 2,
            fillColor: sel ? '#2563eb' : '#f59e0b', fillOpacity: 0.95,
        }).addTo(covLayer).bindTooltip(`${o.name} · ${o.distance_m} m${o.free<=0?' · PENUH':' · sisa '+o.free}`, { permanent: false });
        pts.push([o.lat, o.lng]);
    });

    // Marker 10 pelanggan terdekat — warna = kualitas redaman.
    _covCusts.forEach(c => {
        const rx = c.rx === null ? 'redaman —' : c.rx.toFixed(2) + ' dBm';
        c._marker = L.circleMarker([c.lat, c.lng], {
            radius: 6, color: '#7c3aed', weight: 2,
            fillColor: covRxColor(c.rx), fillOpacity: 0.95,
        }).addTo(covLayer).bindTooltip(`${covEsc(c.name)} · ${c.distance_m} m · ${rx}`, { permanent: false });
        pts.push([c.lat, c.lng]);
    });

    // Jalur ke ODP terpilih: snap ke kabel terdekat lalu ikuti kabel; fallback lurus.
    const target = odps[idx];
    const info = document.getElementById('cov-route-info');
    if (target) {
        const odpPt = [target.lat, target.lng];
        const snap  = covSnapToFiber(p0);
        const MAX_SNAP_M = 800;
        if (snap && snap.dist <= MAX_SNAP_M) {
            const route = covRouteAlongCable(p0, snap, odpPt);
            L.polyline(route.connectorIn,  { color: '#dc2626', weight: 2.5, dashArray: '5,6', opacity: 0.9 }).addTo(covLayer);
            L.polyline(route.along,        { color: '#2563eb', weight: 4,   opacity: 0.9 }).addTo(covLayer);
            L.polyline(route.connectorOut, { color: '#2563eb', weight: 2.5, dashArray: '5,6', opacity: 0.9 }).addTo(covLayer);
            L.circleMarker(snap.point, { radius: 5, color: '#fff', weight: 2, fillColor: '#dc2626', fillOpacity: 1 })
                .addTo(covLayer).bindTooltip('Titik tarik ke kabel', { permanent: false });
            const totalM = Math.round(covPathLen(route.connectorIn) + covPathLen(route.along) + covPathLen(route.connectorOut));
            if (info) {
                info.className = 'flex items-center gap-2 px-3 py-2 rounded-lg bg-blue-50 border border-blue-200 text-blue-700 text-xs mt-1';
                info.innerHTML = `<i class="fas fa-bezier-curve"></i> Ke <b class="mx-1">${target.name}</b> · ikut kabel ± ${totalM} m (tarik ke kabel ${Math.round(snap.dist)} m)`;
            }
            route.connectorIn.concat(route.along, route.connectorOut).forEach(pp => pts.push(pp));
        } else {
            L.polyline([p0, odpPt], { color: '#2563eb', weight: 2, dashArray: '6,6', opacity: 0.8 }).addTo(covLayer);
            if (info) {
                info.className = 'flex items-center gap-2 px-3 py-2 rounded-lg bg-gray-50 border border-gray-200 text-gray-600 text-xs mt-1';
                info.innerHTML = `<i class="fas fa-ruler"></i> Ke <b class="mx-1">${target.name}</b> · garis lurus ${target.distance_m} m (tak ada kabel di dekat titik)`;
            }
        }
    }

    // Sorot item ODP yang dipilih di daftar.
    document.querySelectorAll('.cov-odp-item').forEach((el, i) => {
        el.classList.toggle('border-blue-300', i === idx);
        el.classList.toggle('bg-blue-50', i === idx);
        el.classList.toggle('border-gray-100', i !== idx);
        el.classList.toggle('bg-white', i !== idx);
    });

    if (doFit) {
        try { map.fitBounds(pts, { paddingTopLeft: [60, 80], paddingBottomRight: [400, 60], maxZoom: 17 }); } catch (e) {}
    }
}

// Klik ODP di daftar → ubah jalur cek ke ODP itu.
function selectCoverageOdp(idx) {
    covDrawTo(idx, true);
}

// ── Geometri: snap titik ke kabel fiber terdekat & ikuti jalur kabel ────────
function covHaversineM(a, b) {
    const R = 6371000, toRad = x => x * Math.PI / 180;
    const dLat = toRad(b[0]-a[0]), dLng = toRad(b[1]-a[1]);
    const s = Math.sin(dLat/2)**2 + Math.cos(toRad(a[0]))*Math.cos(toRad(b[0]))*Math.sin(dLng/2)**2;
    return 2 * R * Math.asin(Math.min(1, Math.sqrt(s)));
}
function covProject(pt, ref) {
    const R = 6371000, toRad = x => x * Math.PI / 180;
    return { x: toRad(pt[1]-ref[1]) * Math.cos(toRad(ref[0])) * R, y: toRad(pt[0]-ref[0]) * R };
}
function covUnproject(p, ref) {
    const R = 6371000, toDeg = x => x * 180 / Math.PI, toRad = x => x * Math.PI / 180;
    return [ ref[0] + toDeg(p.y / R), ref[1] + toDeg(p.x / (R * Math.cos(toRad(ref[0])))) ];
}
// Titik terdekat pada segmen A-B terhadap P (proyeksi planar lokal, ref=P).
function covNearestOnSeg(P, A, B) {
    const p = covProject(P, P), a = covProject(A, P), b = covProject(B, P);
    const dx = b.x-a.x, dy = b.y-a.y, len2 = dx*dx + dy*dy;
    let t = len2 > 0 ? ((p.x-a.x)*dx + (p.y-a.y)*dy) / len2 : 0;
    t = Math.max(0, Math.min(1, t));
    const proj = { x: a.x + t*dx, y: a.y + t*dy };
    return { t, dist: Math.hypot(p.x-proj.x, p.y-proj.y), point: covUnproject(proj, P) };
}
// Kumpulkan semua polyline kabel (dari waypoints, fallback ke garis ujung-ke-ujung).
function covFiberLines() {
    const lines = [];
    (allData.fiber_links || []).forEach(fl => {
        let pts = (Array.isArray(fl.waypoints) && fl.waypoints.length >= 2)
            ? fl.waypoints.map(w => Array.isArray(w) ? [+w[0], +w[1]] : [+w.lat, +w.lng])
            : null;
        if (!pts) {
            const from = fl.from_type ? fiberEndpoint(fl.from_type, fl.from_id) : null;
            const to   = fl.to_type   ? fiberEndpoint(fl.to_type, fl.to_id)     : null;
            if (!from || !to || !from.lat || !to.lat) return;
            pts = [[+from.lat, +from.lng], [+to.lat, +to.lng]];
        }
        pts = pts.filter(p => isFinite(p[0]) && isFinite(p[1]));
        if (pts.length >= 2) lines.push(pts);
    });
    return lines;
}
function covSnapToFiber(coord) {
    let best = null;
    covFiberLines().forEach(pts => {
        for (let i = 0; i < pts.length - 1; i++) {
            const r = covNearestOnSeg(coord, pts[i], pts[i+1]);
            if (!best || r.dist < best.dist) best = { dist: r.dist, point: r.point, segIdx: i, pts };
        }
    });
    return best;
}
function covPathLen(pts) { let s = 0; for (let i = 0; i < pts.length - 1; i++) s += covHaversineM(pts[i], pts[i+1]); return s; }
// Bangun jalur: titik → snap → ikuti kabel ke ujung terdekat ODP → ODP.
function covRouteAlongCable(coord, snap, odpPt) {
    const pts = snap.pts, i = snap.segIdx, snapPt = snap.point;
    const toStart = [snapPt]; for (let k = i;     k >= 0;          k--) toStart.push(pts[k]);
    const toEnd   = [snapPt]; for (let k = i + 1; k < pts.length;  k++) toEnd.push(pts[k]);
    const dStart = covHaversineM(toStart[toStart.length-1], odpPt);
    const dEnd   = covHaversineM(toEnd[toEnd.length-1],     odpPt);
    const along  = dStart <= dEnd ? toStart : toEnd;
    return { connectorIn: [coord, snapPt], along, connectorOut: [along[along.length-1], odpPt] };
}
</script>
@if (Route::has('network-map.status'))
    @include('network_map._live-status')
@endif
@endpush
