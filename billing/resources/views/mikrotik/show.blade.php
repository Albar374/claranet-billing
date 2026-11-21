@extends('layouts.app')
@section('title', 'Monitor Mikrotik')
@section('breadcrumb')
<a href="{{ route('mikrotik.index') }}" class="text-gray-400 hover:text-gray-600">Mikrotik</a>
<span class="mx-2 text-gray-300">/</span>
<span class="text-gray-600">{{ $device->name }}</span>
@endsection

@section('content')
<div class="space-y-5">

    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">{{ $device->name }}</h1>
            <p class="text-gray-500 text-sm mt-1">{{ $device->host }}:{{ $device->port }}</p>
        </div>
        <div class="flex items-center gap-3">
            @if($data['connected'])
            <span class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-green-100 text-green-700 text-sm font-medium rounded-full">
                <span class="w-2 h-2 bg-green-500 rounded-full animate-pulse"></span> Terhubung
            </span>
            @else
            <span class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-red-100 text-red-700 text-sm font-medium rounded-full">
                <span class="w-2 h-2 bg-red-500 rounded-full"></span> Tidak Terhubung
            </span>
            @endif
            <button type="button" onclick="openMtSsh()"
                    class="inline-flex items-center gap-2 px-4 py-2.5 bg-gray-900 text-emerald-300 text-sm font-medium rounded-xl border border-gray-800 hover:bg-gray-800 transition-colors"
                    title="Buka terminal SSH interaktif (xterm)">
                <i class="fas fa-bolt"></i> Terminal SSH
            </button>
            <a href="{{ route('mikrotik.edit', $device) }}" class="inline-flex items-center gap-2 px-4 py-2.5 bg-white text-gray-700 text-sm font-medium rounded-xl border border-gray-200 hover:bg-gray-50 transition-colors">
                <i class="fas fa-edit"></i> Edit
            </a>
        </div>
    </div>

    @if($data['connected'])

    <!-- Traffic Monitor -->
    <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5">
        <div class="flex items-center justify-between flex-wrap gap-2 mb-4">
            {{-- Kiri: judul + status --}}
            <div class="flex items-center gap-2 flex-wrap min-w-0">
                <h3 class="font-semibold text-gray-800 whitespace-nowrap">Monitor Traffic Interface</h3>
                <select id="iface-select"
                        class="h-8 px-2.5 text-sm border border-gray-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-blue-500">
                </select>
                <span id="traffic-status"
                      class="inline-flex items-center gap-1.5 text-xs px-2.5 py-1 rounded-full bg-gray-100 text-gray-500 whitespace-nowrap">
                    <span class="w-1.5 h-1.5 rounded-full bg-gray-400"></span><span></span>
                </span>
            </div>
            {{-- Kanan: tombol aksi --}}
            <div class="flex items-center gap-2">
                <button id="traffic-toggle"
                        onclick="toggleTraffic()"
                        class="inline-flex items-center gap-1.5 h-8 px-3 text-sm font-medium rounded-lg bg-blue-600 text-white hover:bg-blue-700 transition-colors">
                    <i class="fas fa-play" id="toggle-icon"></i>
                    <span id="toggle-label">Mulai</span>
                </button>
                <a href="{{ route('mikrotik.monitor', $device) }}" target="_blank"
                   title="Buka monitor full screen di tab baru"
                   class="inline-flex items-center gap-1.5 h-8 px-3 text-sm font-medium rounded-lg border border-gray-200 text-gray-600 hover:bg-gray-50 transition-colors">
                    <i class="fas fa-up-right-from-square"></i>
                    <span class="hidden sm:inline">Full Screen</span>
                </a>
            </div>
        </div>

        {{-- Stats row --}}
        <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 mb-4">
            <div class="bg-green-50 rounded-xl p-3 text-center">
                <p class="text-xs text-green-600 font-medium mb-0.5">RX (Download)</p>
                <p id="stat-rx" class="text-lg font-bold text-green-700">— bps</p>
                <p id="stat-rx-pps" class="text-xs text-green-500 mt-0.5">— pps</p>
            </div>
            <div class="bg-blue-50 rounded-xl p-3 text-center">
                <p class="text-xs text-blue-600 font-medium mb-0.5">TX (Upload)</p>
                <p id="stat-tx" class="text-lg font-bold text-blue-700">— bps</p>
                <p id="stat-tx-pps" class="text-xs text-blue-500 mt-0.5">— pps</p>
            </div>
            <div class="bg-gray-50 rounded-xl p-3 text-center">
                <p class="text-xs text-gray-500 font-medium mb-0.5">Total RX</p>
                <p id="stat-rx-total" class="text-lg font-bold text-gray-700">—</p>
                <p class="text-xs text-gray-400 mt-0.5">Sesi ini</p>
            </div>
            <div class="bg-gray-50 rounded-xl p-3 text-center">
                <p class="text-xs text-gray-500 font-medium mb-0.5">Total TX</p>
                <p id="stat-tx-total" class="text-lg font-bold text-gray-700">—</p>
                <p class="text-xs text-gray-400 mt-0.5">Sesi ini</p>
            </div>
        </div>

        {{-- Chart --}}
        <div class="relative" style="height:220px">
            <canvas id="traffic-chart"></canvas>
        </div>
        <p class="text-xs text-gray-400 text-right mt-1">Update setiap 2 detik · 60 titik terakhir</p>
    </div>

    <!-- System Info / Resource -->
    @php
        $res = $data['info']['resource'] ?? [];
        $idn = $data['info']['identity'] ?? [];
        // Helper format bytes → human-readable
        $fmtBytes = function ($b) {
            $b = (float) $b;
            if ($b <= 0) return '0 B';
            $u = ['B','KB','MB','GB','TB'];
            $i = (int) floor(log($b, 1024));
            $i = max(0, min($i, count($u) - 1));
            return round($b / (1024 ** $i), 2) . ' ' . $u[$i];
        };
        $freeMem  = (float) ($res['free-memory'] ?? 0);
        $totalMem = (float) ($res['total-memory'] ?? 0);
        $usedMem  = max(0, $totalMem - $freeMem);
        $memPct   = $totalMem > 0 ? round($usedMem / $totalMem * 100) : 0;

        $freeHdd  = (float) ($res['free-hdd-space'] ?? 0);
        $totalHdd = (float) ($res['total-hdd-space'] ?? 0);
        $usedHdd  = max(0, $totalHdd - $freeHdd);
        $hddPct   = $totalHdd > 0 ? round($usedHdd / $totalHdd * 100) : 0;

        $cpuLoad  = (int) ($res['cpu-load'] ?? 0);
        $barColor = fn($p) => $p >= 85 ? 'bg-red-500' : ($p >= 60 ? 'bg-amber-500' : 'bg-emerald-500');
    @endphp

    @if(!empty($res) || !empty($idn))
    <div class="space-y-4">
        <h3 class="text-sm font-semibold text-gray-700 flex items-center gap-2">
            <i class="fas fa-microchip text-blue-500"></i> Resource Sistem
            @if(!empty($idn['name']))
            <span class="px-2 py-0.5 text-[11px] rounded-full bg-blue-100 text-blue-700">{{ $idn['name'] }}</span>
            @endif
        </h3>

        {{-- Kartu utama: CPU, Memory, Storage dengan bar --}}
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
            {{-- CPU --}}
            <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
                <div class="flex items-center justify-between mb-2">
                    <p class="text-xs text-gray-500 flex items-center gap-1.5"><i class="fas fa-gauge-high text-blue-500"></i> CPU Load</p>
                    <span class="text-lg font-bold {{ $cpuLoad >= 85 ? 'text-red-600' : ($cpuLoad >= 60 ? 'text-amber-600' : 'text-emerald-600') }}">{{ $cpuLoad }}%</span>
                </div>
                <div class="w-full h-2 bg-gray-100 rounded-full overflow-hidden mb-2">
                    <div class="h-full {{ $barColor($cpuLoad) }} rounded-full" style="width: {{ $cpuLoad }}%"></div>
                </div>
                <p class="text-[11px] text-gray-500">{{ $res['cpu'] ?? '-' }} · {{ $res['cpu-count'] ?? '?' }} core · {{ $res['cpu-frequency'] ?? '?' }} MHz</p>
            </div>

            {{-- Memory --}}
            <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
                <div class="flex items-center justify-between mb-2">
                    <p class="text-xs text-gray-500 flex items-center gap-1.5"><i class="fas fa-memory text-purple-500"></i> Memory</p>
                    <span class="text-lg font-bold {{ $memPct >= 85 ? 'text-red-600' : ($memPct >= 60 ? 'text-amber-600' : 'text-emerald-600') }}">{{ $memPct }}%</span>
                </div>
                <div class="w-full h-2 bg-gray-100 rounded-full overflow-hidden mb-2">
                    <div class="h-full {{ $barColor($memPct) }} rounded-full" style="width: {{ $memPct }}%"></div>
                </div>
                <p class="text-[11px] text-gray-500">{{ $fmtBytes($usedMem) }} / {{ $fmtBytes($totalMem) }} terpakai</p>
            </div>

            {{-- Storage --}}
            <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
                <div class="flex items-center justify-between mb-2">
                    <p class="text-xs text-gray-500 flex items-center gap-1.5"><i class="fas fa-hard-drive text-orange-500"></i> Storage</p>
                    <span class="text-lg font-bold {{ $hddPct >= 85 ? 'text-red-600' : ($hddPct >= 60 ? 'text-amber-600' : 'text-emerald-600') }}">{{ $hddPct }}%</span>
                </div>
                <div class="w-full h-2 bg-gray-100 rounded-full overflow-hidden mb-2">
                    <div class="h-full {{ $barColor($hddPct) }} rounded-full" style="width: {{ $hddPct }}%"></div>
                </div>
                <p class="text-[11px] text-gray-500">{{ $fmtBytes($usedHdd) }} / {{ $fmtBytes($totalHdd) }} terpakai</p>
            </div>
        </div>

        {{-- Detail info --}}
        <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
            @php
                $infoCards = [
                    ['Uptime',        $res['uptime'] ?? '-',                'fa-clock',          'text-emerald-500'],
                    ['RouterOS',      $res['version'] ?? '-',              'fa-code-branch',    'text-blue-500'],
                    ['Build Time',    $res['build-time'] ?? '-',           'fa-calendar-day',   'text-gray-400'],
                    ['Board',         $res['board-name'] ?? '-',           'fa-server',         'text-indigo-500'],
                    ['Arsitektur',    $res['architecture-name'] ?? '-',    'fa-microchip',      'text-pink-500'],
                    ['Platform',      $res['platform'] ?? '-',             'fa-layer-group',    'text-cyan-500'],
                ];
            @endphp
            @foreach($infoCards as [$label, $value, $icon, $color])
            <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
                <p class="text-xs text-gray-500 mb-1 flex items-center gap-1.5"><i class="fas {{ $icon }} {{ $color }}"></i> {{ $label }}</p>
                <p class="text-sm font-semibold text-gray-800 break-words">{{ $value }}</p>
            </div>
            @endforeach
        </div>
    </div>
    @endif

    <!-- Terminal API RouterOS -->
    @if($data['connected'] ?? false)
    <div class="bg-gray-900 rounded-xl border border-gray-800 shadow-sm overflow-hidden">
        <div class="flex items-center justify-between px-4 py-3 border-b border-gray-800">
            <h3 class="text-sm font-semibold text-gray-100 flex items-center gap-2">
                <i class="fas fa-terminal text-emerald-400"></i> Terminal MikroTik
                <span class="text-[11px] text-gray-500 font-normal">— RouterOS API</span>
                <span id="mt-term-live-badge" class="hidden items-center gap-1 px-2 py-0.5 rounded-full bg-red-500/20 text-red-400 text-[10px] font-semibold">
                    <span class="w-1.5 h-1.5 rounded-full bg-red-500 animate-pulse"></span> LIVE
                    <span id="mt-term-live-time" class="text-red-300/70 font-normal"></span>
                </span>
            </h3>
            <div class="flex items-center gap-3">
                <button type="button" onclick="mtTermClear()" class="text-xs text-gray-400 hover:text-gray-200" title="Bersihkan output">
                    <i class="fas fa-eraser"></i> Clear
                </button>
                <button type="button" onclick="document.getElementById('mt-term-help').classList.toggle('hidden')"
                        class="text-xs text-gray-400 hover:text-gray-200"><i class="fas fa-circle-question"></i> Bantuan</button>
            </div>
        </div>

        <div id="mt-term-help" class="hidden px-4 py-3 bg-gray-800/60 border-b border-gray-800 text-[11px] text-gray-400 space-y-1">
            <p>RouterOS API berbasis perintah (bukan shell SSH). Diawali <code class="text-emerald-400">/</code>. Contoh:</p>
            <ul class="list-disc list-inside space-y-0.5">
                <li><code class="text-emerald-400 cursor-pointer" onclick="mtTermSet(this)">/system/resource/print</code></li>
                <li><code class="text-emerald-400 cursor-pointer" onclick="mtTermSet(this)">/interface/print</code></li>
                <li><code class="text-emerald-400 cursor-pointer" onclick="mtTermSet(this)">/ip/address/print</code></li>
                <li><code class="text-emerald-400 cursor-pointer" onclick="mtTermSet(this)">/ppp/active/print</code></li>
                <li><code class="text-emerald-400 cursor-pointer" onclick="mtTermSet(this)">/ip/firewall/address-list/print ?list=ISOLIR</code></li>
            </ul>
        </div>

        {{-- Output console --}}
        <div id="mt-term-output" class="px-4 py-3 font-mono text-xs text-gray-300 max-h-80 overflow-y-auto whitespace-pre-wrap leading-relaxed" style="min-height:120px">
            <span class="text-gray-500">Ketik perintah RouterOS di bawah, lalu Enter / klik Jalankan.</span>
        </div>

        {{-- Input --}}
        <div class="flex items-center gap-2 px-3 py-2.5 border-t border-gray-800 bg-gray-950">
            <span class="text-emerald-400 font-mono text-sm select-none">&gt;</span>
            <input type="text" id="mt-term-input" autocomplete="off" spellcheck="false"
                   placeholder="/system/resource/print  (↑/↓ riwayat)"
                   class="flex-1 bg-transparent text-gray-100 font-mono text-sm focus:outline-none placeholder-gray-600"
                   onkeydown="mtTermKey(event)">
            {{-- Live interval selector --}}
            <select id="mt-term-interval" class="bg-gray-800 text-gray-300 text-[11px] rounded-lg px-2 py-1.5 border border-gray-700 focus:outline-none" title="Interval refresh mode Live">
                <option value="1">1s</option>
                <option value="2" selected>2s</option>
                <option value="5">5s</option>
                <option value="10">10s</option>
            </select>
            <button type="button" onclick="mtTermToggleLive()" id="mt-term-live-btn"
                    class="px-3 py-1.5 bg-gray-700 text-gray-200 text-xs font-medium rounded-lg hover:bg-gray-600"
                    title="Jalankan perintah berulang (live)">
                <i class="fas fa-tower-broadcast text-[10px]"></i> Live
            </button>
            <button type="button" onclick="mtTermRun()" id="mt-term-btn"
                    class="px-3 py-1.5 bg-emerald-600 text-white text-xs font-medium rounded-lg hover:bg-emerald-700 disabled:opacity-50">
                <i class="fas fa-play text-[10px]"></i> Jalankan
            </button>
        </div>
    </div>
    @endif

    <!-- Active Sessions -->
    @php
        $sessions = array_values($data['sessions'] ?? []);
        $totalSessions = count($sessions);
        if (!function_exists('fmtBytes')) {
        function fmtBytes($b) {
            if (!is_numeric($b)) return $b ?: '-';
            $b = (int)$b;
            if ($b >= 1073741824) return number_format($b/1073741824, 2).' GB';
            if ($b >= 1048576)    return number_format($b/1048576, 2).' MB';
            if ($b >= 1024)       return number_format($b/1024, 1).' KB';
            return $b.' B';
        }
        }
    @endphp
    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <div class="px-5 py-4 border-b border-gray-100 flex items-center justify-between flex-wrap gap-3">
            <div class="flex items-center gap-3">
                <h3 class="font-semibold text-gray-800">Sesi Aktif PPPoE</h3>
                <span class="text-sm text-gray-400" id="session-count-label">{{ $totalSessions }} sesi</span>
            </div>
            <div class="flex items-center gap-2">
                <input type="text" id="session-search" placeholder="Cari username…"
                       class="px-3 py-1.5 text-sm border border-gray-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 w-44">
                <select id="session-perpage" class="px-3 py-1.5 text-sm border border-gray-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-blue-500">
                    <option value="10" selected>10 / hal</option>
                    <option value="20">20 / hal</option>
                    <option value="50">50 / hal</option>
                    <option value="100">100 / hal</option>
                </select>
            </div>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead>
                    <tr class="border-b border-gray-100">
                        <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase w-10">#</th>
                        <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Username</th>
                        <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase">IP Address</th>
                        <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Uptime</th>
                        <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Upload</th>
                        <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Download</th>
                    </tr>
                </thead>
                <tbody id="session-tbody" class="divide-y divide-gray-50">
                    @forelse($sessions as $i => $session)
                    @php $uname = $session['name'] ?? ''; @endphp
                    <tr class="hover:bg-gray-50 session-row" data-username="{{ strtolower($uname) }}">
                        <td class="px-5 py-3 text-xs text-gray-400 row-num">{{ $i + 1 }}</td>
                        <td class="px-5 py-3 text-sm">
                            <span class="font-mono font-medium text-blue-600">{{ $uname ?: '-' }}</span>
                            @if($uname && isset($customerMap[$uname]))
                            <br><span class="text-xs text-green-600 font-medium">
                                <i class="fas fa-user" style="font-size:9px"></i> {{ $customerMap[$uname] }}
                            </span>
                            @endif
                        </td>
                        <td class="px-5 py-3 text-sm font-mono text-gray-600">{{ $session['address'] ?? '-' }}</td>
                        <td class="px-5 py-3 text-sm text-gray-600">{{ $session['uptime'] ?? '-' }}</td>
                        <td class="px-5 py-3 text-sm text-gray-600">{{ fmtBytes($session['bytes-in'] ?? null) }}</td>
                        <td class="px-5 py-3 text-sm text-gray-600">{{ fmtBytes($session['bytes-out'] ?? null) }}</td>
                    </tr>
                    @empty
                    <tr id="no-data-row"><td colspan="6" class="px-5 py-8 text-center text-sm text-gray-400">Tidak ada sesi aktif</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="px-5 py-3 border-t border-gray-100 flex items-center justify-between flex-wrap gap-2" id="session-pagination"></div>
    </div>

    <script>
    (function () {
        const TOTAL = {{ $totalSessions }};
        if (!TOTAL) return;

        const rows    = Array.from(document.querySelectorAll('#session-tbody .session-row'));
        let perPage   = 10;
        let curPage   = 1;
        let visible   = rows; // rows currently matching search

        function applyPage() {
            const pages = Math.max(1, Math.ceil(visible.length / perPage));
            if (curPage > pages) curPage = pages;
            const start = (curPage - 1) * perPage;

            rows.forEach(r => r.style.display = 'none');
            visible.slice(start, start + perPage).forEach((r, i) => {
                r.style.display = '';
                r.querySelector('.row-num').textContent = start + i + 1;
            });

            // count label
            document.getElementById('session-count-label').textContent =
                visible.length < TOTAL
                    ? visible.length + ' dari ' + TOTAL + ' sesi'
                    : TOTAL + ' sesi';

            renderPagination(pages);
        }

        function renderPagination(pages) {
            const pg = document.getElementById('session-pagination');
            if (pages <= 1) { pg.innerHTML = ''; return; }
            const win = 2;
            let btns = '<div class="flex items-center gap-1">';
            const btn = (p, label, disabled) =>
                `<button onclick="sPg(${p})" ${disabled?'disabled':''} class="px-2.5 py-1 text-xs rounded-lg border ${p===curPage?'bg-blue-600 text-white border-blue-600':'border-gray-200 hover:bg-gray-50'} disabled:opacity-40">${label}</button>`;
            btns += btn(1, '«', curPage===1);
            btns += btn(curPage-1, '‹', curPage===1);
            for (let p = Math.max(1,curPage-win); p <= Math.min(pages,curPage+win); p++) btns += btn(p, p, false);
            btns += btn(curPage+1, '›', curPage===pages);
            btns += btn(pages, '»', curPage===pages);
            btns += '</div>';
            pg.innerHTML = `<span class="text-sm text-gray-500">Hal ${curPage}/${pages} · ${visible.length} sesi</span>` + btns;
        }

        window.sPg = function(p) { curPage = p; applyPage(); };

        document.getElementById('session-perpage').addEventListener('change', function () {
            perPage = parseInt(this.value); curPage = 1; applyPage();
        });

        let timer;
        document.getElementById('session-search').addEventListener('input', function () {
            clearTimeout(timer);
            timer = setTimeout(() => {
                const q = this.value.toLowerCase().trim();
                visible = q ? rows.filter(r => r.dataset.username.includes(q)) : rows;
                curPage = 1;
                applyPage();
            }, 200);
        });

        applyPage();
    })();
    </script>

    <!-- PPPoE Users -->
    @php $totalUsers = count($data['users']); @endphp
    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <div class="px-5 py-4 border-b border-gray-100 flex items-center justify-between flex-wrap gap-3">
            <div class="flex items-center gap-3">
                <h3 class="font-semibold text-gray-800">Daftar User PPPoE</h3>
                <span class="text-sm text-gray-400" id="user-count-label">{{ $totalUsers }} user</span>
            </div>
            <div class="flex items-center gap-2">
                <input type="text" id="user-search" placeholder="Cari username…"
                       class="px-3 py-1.5 text-sm border border-gray-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 w-44">
                <select id="user-perpage" class="px-3 py-1.5 text-sm border border-gray-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-blue-500">
                    <option value="10" selected>10 / hal</option>
                    <option value="20">20 / hal</option>
                    <option value="50">50 / hal</option>
                    <option value="100">100 / hal</option>
                </select>
            </div>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead>
                    <tr class="border-b border-gray-100">
                        <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase w-10">#</th>
                        <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Username</th>
                        <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Profile</th>
                        <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Status</th>
                        <th class="px-5 py-3"></th>
                    </tr>
                </thead>
                <tbody id="user-tbody" class="divide-y divide-gray-50">
                    @forelse($data['users'] as $i => $user)
                    <tr class="hover:bg-gray-50 user-row" data-username="{{ strtolower($user['name'] ?? '') }}">
                        <td class="px-5 py-3 text-xs text-gray-400 user-row-num">{{ $i + 1 }}</td>
                        <td class="px-5 py-3 text-sm font-mono text-gray-800">{{ $user['name'] ?? '-' }}</td>
                        <td class="px-5 py-3 text-sm text-gray-600">{{ $user['profile'] ?? '-' }}</td>
                        <td class="px-5 py-3">
                            @if(($user['disabled'] ?? 'false') === 'false')
                            <span class="badge-active">Aktif</span>
                            @else
                            <span class="badge-suspended">Disabled</span>
                            @endif
                        </td>
                        <td class="px-5 py-3">
                            @if(($user['disabled'] ?? 'false') === 'false')
                            <form method="POST" action="{{ route('mikrotik.disable-user', $device) }}" class="inline">
                                @csrf
                                <input type="hidden" name="username" value="{{ $user['name'] }}">
                                <button type="submit" class="text-xs px-2.5 py-1 bg-orange-50 text-orange-600 rounded-lg hover:bg-orange-100">Disable</button>
                            </form>
                            @else
                            <form method="POST" action="{{ route('mikrotik.enable-user', $device) }}" class="inline">
                                @csrf
                                <input type="hidden" name="username" value="{{ $user['name'] }}">
                                <button type="submit" class="text-xs px-2.5 py-1 bg-green-50 text-green-600 rounded-lg hover:bg-green-100">Enable</button>
                            </form>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="5" class="px-5 py-8 text-center text-sm text-gray-400">Tidak ada user PPPoE</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="px-5 py-3 border-t border-gray-100 flex items-center justify-between flex-wrap gap-2" id="user-pagination"></div>
    </div>

    <script>
    (function () {
        const TOTAL = {{ $totalUsers }};
        if (!TOTAL) return;

        const rows  = Array.from(document.querySelectorAll('#user-tbody .user-row'));
        let perPage = 10, curPage = 1, visible = rows;

        function applyPage() {
            const pages = Math.max(1, Math.ceil(visible.length / perPage));
            if (curPage > pages) curPage = pages;
            const start = (curPage - 1) * perPage;

            rows.forEach(r => r.style.display = 'none');
            visible.slice(start, start + perPage).forEach((r, i) => {
                r.style.display = '';
                r.querySelector('.user-row-num').textContent = start + i + 1;
            });

            document.getElementById('user-count-label').textContent =
                visible.length < TOTAL ? visible.length + ' dari ' + TOTAL + ' user' : TOTAL + ' user';

            const pg = document.getElementById('user-pagination');
            if (pages <= 1) { pg.innerHTML = ''; return; }
            const win = 2;
            const btn = (p, label, dis) =>
                `<button onclick="uPg(${p})" ${dis?'disabled':''} class="px-2.5 py-1 text-xs rounded-lg border ${p===curPage?'bg-blue-600 text-white border-blue-600':'border-gray-200 hover:bg-gray-50'} disabled:opacity-40">${label}</button>`;
            let btns = '<div class="flex items-center gap-1">';
            btns += btn(1,'«',curPage===1) + btn(curPage-1,'‹',curPage===1);
            for (let p = Math.max(1,curPage-win); p <= Math.min(pages,curPage+win); p++) btns += btn(p,p,false);
            btns += btn(curPage+1,'›',curPage===pages) + btn(pages,'»',curPage===pages) + '</div>';
            pg.innerHTML = `<span class="text-sm text-gray-500">Hal ${curPage}/${pages} · ${visible.length} user</span>` + btns;
        }

        window.uPg = function(p) { curPage = p; applyPage(); };

        document.getElementById('user-perpage').addEventListener('change', function () {
            perPage = parseInt(this.value); curPage = 1; applyPage();
        });

        let timer;
        document.getElementById('user-search').addEventListener('input', function () {
            clearTimeout(timer);
            timer = setTimeout(() => {
                const q = this.value.toLowerCase().trim();
                visible = q ? rows.filter(r => r.dataset.username.includes(q)) : rows;
                curPage = 1; applyPage();
            }, 200);
        });

        applyPage();
    })();
    </script>

    @push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
    <script>
    const TRAFFIC_URL    = '{{ route("mikrotik.traffic",    $device) }}';
    const INTERFACES_URL = '{{ route("mikrotik.interfaces", $device) }}';
    const MAX_POINTS     = 60;

    // ── Terminal RouterOS ──────────────────────────────────────────────────────
    const MT_TERM_URL  = '{{ route("mikrotik.terminal", $device) }}';
    const MT_TERM_CSRF = '{{ csrf_token() }}';
    let   _mtHistory   = [];   // riwayat command
    let   _mtHistIdx   = -1;   // posisi navigasi riwayat
    let   _mtLiveTimer = null; // interval mode live
    let   _mtLiveCmd   = '';   // command yang sedang di-live

    function mtTermSet(el) {
        const input = document.getElementById('mt-term-input');
        if (input) { input.value = el.textContent.trim(); input.focus(); }
    }
    function mtTermClear() {
        document.getElementById('mt-term-output').innerHTML =
            '<span class="text-gray-500">Output dibersihkan.</span>';
    }
    function mtTermAppend(html) {
        const out = document.getElementById('mt-term-output');
        out.innerHTML += html;
        out.scrollTop = out.scrollHeight;
    }
    function mtEsc(s) {
        return String(s ?? '').replace(/[&<>]/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;'}[c]));
    }

    // Navigasi riwayat command via panah atas/bawah + Enter untuk jalankan
    function mtTermKey(e) {
        if (e.key === 'Enter') { e.preventDefault(); mtTermRun(); return; }
        if (e.key === 'ArrowUp') {
            e.preventDefault();
            if (_mtHistory.length === 0) return;
            _mtHistIdx = _mtHistIdx <= 0 ? _mtHistory.length - 1 : _mtHistIdx - 1;
            e.target.value = _mtHistory[_mtHistIdx];
        } else if (e.key === 'ArrowDown') {
            e.preventDefault();
            if (_mtHistory.length === 0) return;
            _mtHistIdx = _mtHistIdx >= _mtHistory.length - 1 ? 0 : _mtHistIdx + 1;
            e.target.value = _mtHistory[_mtHistIdx];
        }
    }

    // Render hasil 1 eksekusi command jadi HTML.
    function mtRenderResult(data) {
        if (!data.success) {
            return '<div class="text-red-400">✗ ' + mtEsc(data.error || 'Perintah gagal.') + '</div>';
        }
        if (!data.rows || data.rows.length === 0) {
            return '<div class="text-gray-500">(tidak ada data / perintah dijalankan)</div>';
        }
        let html = '';
        data.rows.forEach((row, idx) => {
            if (typeof row !== 'object' || row === null) {
                html += '<div class="text-gray-200">' + mtEsc(row) + '</div>';
                return;
            }
            if (data.rows.length > 1) html += '<div class="text-gray-500 mt-1">— baris ' + (idx + 1) + ' —</div>';
            Object.entries(row).forEach(([k, v]) => {
                html += '<div><span class="text-sky-400">' + mtEsc(k) + '</span>: <span class="text-gray-100">' + mtEsc(v) + '</span></div>';
            });
        });
        html += '<div class="text-gray-500 text-[11px]">' + data.count + ' baris.</div>';
        return html;
    }

    async function mtExec(cmd) {
        const res = await fetch(MT_TERM_URL, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': MT_TERM_CSRF, 'Accept': 'application/json' },
            credentials: 'same-origin',
            body: JSON.stringify({ command: cmd }),
        });
        return res.json();
    }

    // Eksekusi sekali (mode append/log).
    async function mtTermRun() {
        mtTermStopLive(); // command baru → matikan live
        const input = document.getElementById('mt-term-input');
        const btn   = document.getElementById('mt-term-btn');
        const cmd   = (input.value || '').trim();
        if (!cmd) return;

        // simpan riwayat (hindari duplikat berturut)
        if (_mtHistory[_mtHistory.length - 1] !== cmd) _mtHistory.push(cmd);
        _mtHistIdx = _mtHistory.length;

        mtTermAppend('<div class="text-emerald-400 mt-1">&gt; ' + mtEsc(cmd) + '</div>');
        input.value = '';
        btn.disabled = true;
        try {
            mtTermAppend(mtRenderResult(await mtExec(cmd)));
        } catch (e) {
            mtTermAppend('<div class="text-red-400">✗ Gagal hubungi server: ' + mtEsc(e.message) + '</div>');
        } finally {
            btn.disabled = false;
            input.focus();
        }
    }

    // Toggle mode LIVE — perintah terakhir di-refresh berkala, output di-replace.
    function mtTermToggleLive() {
        if (_mtLiveTimer) { mtTermStopLive(); return; }

        const input = document.getElementById('mt-term-input');
        const cmd   = (input.value || '').trim() || _mtLiveCmd;
        if (!cmd) { input.focus(); return; }

        _mtLiveCmd = cmd;
        if (_mtHistory[_mtHistory.length - 1] !== cmd) _mtHistory.push(cmd);
        _mtHistIdx = _mtHistory.length;
        input.value = '';

        const interval = (parseInt(document.getElementById('mt-term-interval').value) || 2) * 1000;
        const liveBtn  = document.getElementById('mt-term-live-btn');
        const badge    = document.getElementById('mt-term-live-badge');
        liveBtn.classList.remove('bg-gray-700', 'text-gray-200');
        liveBtn.classList.add('bg-red-600', 'text-white');
        liveBtn.innerHTML = '<i class="fas fa-stop text-[10px]"></i> Stop';
        badge.classList.remove('hidden'); badge.classList.add('inline-flex');

        const tick = async () => {
            try {
                const data = await mtExec(_mtLiveCmd);
                const out  = document.getElementById('mt-term-output');
                out.innerHTML = '<div class="text-emerald-400">&gt; ' + mtEsc(_mtLiveCmd) + '</div>' + mtRenderResult(data);
                document.getElementById('mt-term-live-time').textContent =
                    '· ' + new Date().toLocaleTimeString('id-ID');
            } catch (e) {
                document.getElementById('mt-term-output').innerHTML =
                    '<div class="text-red-400">✗ Live error: ' + mtEsc(e.message) + '</div>';
            }
        };
        tick(); // langsung jalankan sekali
        _mtLiveTimer = setInterval(tick, interval);
    }

    function mtTermStopLive() {
        if (!_mtLiveTimer) return;
        clearInterval(_mtLiveTimer);
        _mtLiveTimer = null;
        const liveBtn = document.getElementById('mt-term-live-btn');
        const badge   = document.getElementById('mt-term-live-badge');
        if (liveBtn) {
            liveBtn.classList.add('bg-gray-700', 'text-gray-200');
            liveBtn.classList.remove('bg-red-600', 'text-white');
            liveBtn.innerHTML = '<i class="fas fa-tower-broadcast text-[10px]"></i> Live';
        }
        if (badge) { badge.classList.add('hidden'); badge.classList.remove('inline-flex'); }
    }

    // Hentikan polling saat user pindah halaman/tab.
    window.addEventListener('beforeunload', mtTermStopLive);
    document.addEventListener('visibilitychange', () => { if (document.hidden) mtTermStopLive(); });

    // ── helpers ───────────────────────────────────────────────────────────────
    function fmtBps(bps) {
        if (bps >= 1e9)  return (bps / 1e9).toFixed(2)  + ' Gbps';
        if (bps >= 1e6)  return (bps / 1e6).toFixed(2)  + ' Mbps';
        if (bps >= 1e3)  return (bps / 1e3).toFixed(1)  + ' Kbps';
        return bps + ' bps';
    }
    function fmtBytes(b) {
        if (b >= 1e12) return (b/1e12).toFixed(2) + ' TB';
        if (b >= 1e9)  return (b/1e9).toFixed(2)  + ' GB';
        if (b >= 1e6)  return (b/1e6).toFixed(2)  + ' MB';
        if (b >= 1e3)  return (b/1e3).toFixed(1)  + ' KB';
        return b + ' B';
    }

    // ── chart setup ───────────────────────────────────────────────────────────
    const ctx = document.getElementById('traffic-chart').getContext('2d');
    const labels = [];
    const rxData = [];
    const txData = [];

    const chart = new Chart(ctx, {
        type: 'line',
        data: {
            labels,
            datasets: [
                {
                    label: 'RX (Download)',
                    data: rxData,
                    borderColor: '#22c55e',
                    backgroundColor: 'rgba(34,197,94,0.08)',
                    fill: true,
                    tension: 0.35,
                    pointRadius: 0,
                    borderWidth: 2,
                },
                {
                    label: 'TX (Upload)',
                    data: txData,
                    borderColor: '#3b82f6',
                    backgroundColor: 'rgba(59,130,246,0.08)',
                    fill: true,
                    tension: 0.35,
                    pointRadius: 0,
                    borderWidth: 2,
                },
            ],
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            animation: false,
            interaction: { mode: 'index', intersect: false },
            plugins: {
                legend: { position: 'top', labels: { boxWidth: 12, font: { size: 12 } } },
                tooltip: {
                    callbacks: {
                        label: ctx => ' ' + ctx.dataset.label + ': ' + fmtBps(ctx.parsed.y),
                    },
                },
            },
            scales: {
                x: {
                    ticks: { maxTicksLimit: 10, font: { size: 11 }, color: '#9ca3af' },
                    grid: { color: 'rgba(0,0,0,0.04)' },
                },
                y: {
                    beginAtZero: true,
                    ticks: {
                        font: { size: 11 }, color: '#9ca3af',
                        callback: v => fmtBps(v),
                    },
                    grid: { color: 'rgba(0,0,0,0.04)' },
                },
            },
        },
    });

    // ── state ─────────────────────────────────────────────────────────────────
    let running   = false;
    let pollTimer = null;
    let totalRx   = 0;
    let totalTx   = 0;

    function setStatus(text, color) {
        const el = document.getElementById('traffic-status');
        const dot = el.querySelector('span');
        const colors = { green: ['bg-green-100 text-green-700', 'bg-green-500'],
                         gray:  ['bg-gray-100 text-gray-500',   'bg-gray-400'],
                         red:   ['bg-red-100 text-red-600',     'bg-red-500'] };
        const [badge, dotCls] = colors[color] ?? colors.gray;
        el.className = 'inline-flex items-center gap-1.5 text-xs px-2.5 py-1 rounded-full ' + badge;
        dot.className = 'w-1.5 h-1.5 rounded-full ' + dotCls;
        el.childNodes[1].textContent = ' ' + text;
    }

    async function poll() {
        const iface = document.getElementById('iface-select').value;
        if (!iface) return;
        // Tab tidak terlihat → jangan bebani MikroTik dengan poll sia-sia.
        if (document.visibilityState !== 'visible') return;
        try {
            const res  = await fetch(TRAFFIC_URL + '?interface=' + encodeURIComponent(iface));
            const data = await res.json();

            const rx = data.rx_bps ?? 0;
            const tx = data.tx_bps ?? 0;
            totalRx += rx * 2; // ×2 karena interval 2 detik
            totalTx += tx * 2;

            // Update stats
            document.getElementById('stat-rx').textContent      = fmtBps(rx);
            document.getElementById('stat-tx').textContent      = fmtBps(tx);
            document.getElementById('stat-rx-pps').textContent  = (data.rx_pps ?? 0) + ' pps';
            document.getElementById('stat-tx-pps').textContent  = (data.tx_pps ?? 0) + ' pps';
            document.getElementById('stat-rx-total').textContent = fmtBytes(totalRx / 8);
            document.getElementById('stat-tx-total').textContent = fmtBytes(totalTx / 8);

            // Update chart
            labels.push(data.time ?? '');
            rxData.push(rx);
            txData.push(tx);
            if (labels.length > MAX_POINTS) { labels.shift(); rxData.shift(); txData.shift(); }
            chart.update('none');

            setStatus('Live · ' + iface, 'green');
        } catch (e) {
            setStatus('Error', 'red');
        }
    }

    function toggleTraffic() {
        if (running) {
            clearInterval(pollTimer);
            running = false;
            document.getElementById('toggle-icon').className  = 'fas fa-play';
            document.getElementById('toggle-label').textContent = 'Mulai';
            setStatus('Dijeda', 'gray');
        } else {
            const iface = document.getElementById('iface-select').value;
            if (!iface) { alert('Pilih interface terlebih dahulu.'); return; }
            running   = true;
            totalRx   = 0;
            totalTx   = 0;
            document.getElementById('toggle-icon').className  = 'fas fa-pause';
            document.getElementById('toggle-label').textContent = 'Pause';
            poll();
            pollTimer = setInterval(poll, 2000);
        }
    }

    // ── load interfaces on page load ──────────────────────────────────────────
    (async function loadInterfaces() {
        try {
            const res  = await fetch(INTERFACES_URL);
            const data = await res.json();
            const sel  = document.getElementById('iface-select');
            const list = data.interfaces ?? [];

            sel.innerHTML = '';
            list.forEach(iface => {
                const opt = document.createElement('option');
                opt.value = iface.name;
                opt.textContent = iface.name + (iface.running === 'true' ? ' ●' : ' ○');
                sel.appendChild(opt);
            });

            // Pilih otomatis: interface running pertama, fallback ke pertama
            const first = list.find(i => i.running === 'true') ?? list[0];
            if (first) {
                sel.value = first.name;
                setStatus('', 'gray');
            } else {
                setStatus('Tidak ada interface', 'gray');
            }
        } catch (e) {
            setStatus('Gagal memuat', 'gray');
        }
    })();

    document.getElementById('iface-select').addEventListener('change', function () {
        if (running) {
            clearInterval(pollTimer);
            totalRx = 0; totalTx = 0;
            labels.length = 0; rxData.length = 0; txData.length = 0;
            chart.update('none');
            poll();
            pollTimer = setInterval(poll, 2000);
        }
    });
    </script>
    @endpush

    @else
    <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-12 text-center">
        <i class="fas fa-exclamation-triangle text-red-400 text-5xl mb-4 block"></i>
        <p class="text-gray-700 font-medium">Tidak dapat terhubung ke perangkat</p>
        @if(!empty($data['error']))
        <p class="text-red-500 text-sm mt-2 max-w-md mx-auto">{{ $data['error'] }}</p>
        @endif
        <div class="mt-4 text-left max-w-sm mx-auto bg-gray-50 rounded-lg p-4 text-xs text-gray-600 space-y-1">
            <p><span class="font-medium">Host:</span> {{ $device->host }}</p>
            <p><span class="font-medium">Port:</span> {{ $device->port }}</p>
            <p><span class="font-medium">Username:</span> {{ $device->username }}</p>
            <p class="text-gray-400 mt-2">Pastikan di Mikrotik: IP → Services → api diaktifkan dan port sesuai.</p>
        </div>
        <a href="{{ route('mikrotik.edit', $device) }}" class="mt-5 inline-flex items-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700 transition-colors">
            <i class="fas fa-edit"></i> Edit Konfigurasi
        </a>
    </div>
    @endif

    {{-- Modal SSH Terminal dipindah ke <body> saat dibuka (escape stacking context sidebar). --}}
</div>

{{-- Modal ditempatkan SETELAH content wrapper agar JS bisa memindahkannya ke <body>. --}}
<div id="mt-ssh-modal"
     class="hidden fixed inset-0 items-center justify-center bg-black/75 backdrop-blur-sm"
     style="z-index: 9999;">
    <div class="relative w-[96vw] h-[92vh] max-w-7xl bg-gray-950 rounded-2xl border border-gray-800 shadow-2xl flex flex-col overflow-hidden">
        <div class="flex items-center justify-between px-4 py-3 border-b border-gray-800 flex-shrink-0">
            <h3 class="text-sm font-semibold text-gray-100 flex items-center gap-2 min-w-0">
                <i class="fas fa-bolt text-emerald-400 flex-shrink-0"></i>
                <span class="truncate">SSH Terminal — {{ $device->name }}</span>
                <span class="text-[11px] text-gray-500 font-normal flex-shrink-0">{{ $device->host }}:{{ $device->ssh_port ?? 22 }}</span>
            </h3>
            <div class="flex items-center gap-3 flex-shrink-0">
                <span id="mt-ssh-status" class="text-[11px] text-gray-400">Idle</span>
                <button type="button" onclick="closeMtSsh()"
                        class="w-8 h-8 grid place-items-center rounded-lg text-gray-400 hover:text-white hover:bg-gray-800"
                        title="Tutup (Esc)"><i class="fas fa-xmark"></i></button>
            </div>
        </div>
        <div id="mt-ssh-term" class="flex-1 min-h-0 p-2 bg-black"></div>
        <div class="px-4 py-2 border-t border-gray-800 text-[11px] text-gray-500 flex items-center gap-3 flex-wrap flex-shrink-0">
            <span>Ketik perintah RouterOS langsung. Contoh: <code class="text-emerald-400">/interface print</code></span>
            <span class="text-gray-700">•</span>
            <span><code class="text-emerald-400">/quit</code> atau Ctrl+D untuk keluar</span>
        </div>
    </div>
</div>

@push('scripts')
{{-- xterm.js CSS dimuat sekarang; JS xterm dimuat on-demand saat modal dibuka --}}
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/xterm@5.3.0/css/xterm.min.css">
<script>
const MT_SSH_TOKEN_URL = '{{ route("mikrotik.ssh-token", $device) }}';
const MT_SSH_CSRF      = '{{ csrf_token() }}';
let _mtSsh = { term: null, fit: null, ws: null, loaded: false };

async function _loadScript(src) {
    return new Promise((res, rej) => {
        const s = document.createElement('script');
        s.src = src; s.onload = res; s.onerror = () => rej(new Error('Gagal muat ' + src));
        document.head.appendChild(s);
    });
}

async function _ensureXterm() {
    if (_mtSsh.loaded) return;
    await _loadScript('https://cdn.jsdelivr.net/npm/xterm@5.3.0/lib/xterm.min.js');
    await _loadScript('https://cdn.jsdelivr.net/npm/xterm-addon-fit@0.8.0/lib/xterm-addon-fit.min.js');
    _mtSsh.loaded = true;
}

function _mtSshSetStatus(t, cls) {
    const el = document.getElementById('mt-ssh-status');
    if (el) { el.textContent = t; el.className = 'text-[11px] ' + (cls || 'text-gray-400'); }
}

function _mtSshShowModal(show) {
    const modal = document.getElementById('mt-ssh-modal');
    if (!modal) return;
    // Pindah ke <body> sekali agar lepas dari stacking context konten (sidebar/header).
    if (show && modal.parentElement !== document.body) {
        document.body.appendChild(modal);
    }
    if (show) {
        modal.classList.remove('hidden');
        modal.classList.add('flex'); // aktifkan items/justify-center
        document.body.style.overflow = 'hidden'; // cegah scroll latar
    } else {
        modal.classList.add('hidden');
        modal.classList.remove('flex');
        document.body.style.overflow = '';
    }
}

async function openMtSsh() {
    _mtSshShowModal(true);
    _mtSshSetStatus('Memuat xterm.js...');

    // Bersihkan WS lama jika modal dibuka ulang.
    if (_mtSsh.ws) {
        try { _mtSsh.ws.close(); } catch (e) {}
        _mtSsh.ws = null;
    }

    try { await _ensureXterm(); }
    catch (e) { _mtSshSetStatus('Gagal load xterm.js', 'text-red-400'); return; }

    if (!_mtSsh.term) {
        _mtSsh.term = new Terminal({
            cursorBlink: true,
            fontFamily: 'ui-monospace, SFMono-Regular, Menlo, Consolas, monospace',
            fontSize: 13,
            theme: { background: '#000000', foreground: '#d4d4d4' },
            convertEol: false,
        });
        _mtSsh.fit = new FitAddon.FitAddon();
        _mtSsh.term.loadAddon(_mtSsh.fit);
        _mtSsh.term.open(document.getElementById('mt-ssh-term'));
        _mtSsh.term.onData(d => {
            if (_mtSsh.ws && _mtSsh.ws.readyState === WebSocket.OPEN) _mtSsh.ws.send(d);
        });
        window.addEventListener('resize', () => _mtSsh.fit && _mtSsh.fit.fit());
    } else {
        _mtSsh.term.reset();
    }
    setTimeout(() => _mtSsh.fit && _mtSsh.fit.fit(), 50);
    _mtSsh.term.focus();

    _mtSshSetStatus('Meminta token...');
    let tok;
    try {
        const r = await fetch(MT_SSH_TOKEN_URL, {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': MT_SSH_CSRF, 'Accept': 'application/json' },
            credentials: 'same-origin',
        });
        tok = await r.json();
        if (!r.ok || !tok.ok) throw new Error(tok.error || 'Gagal terbitkan token');
    } catch (e) {
        _mtSshSetStatus('Gagal token: ' + e.message, 'text-red-400');
        _mtSsh.term.writeln('\x1b[31m✗ ' + (e.message || 'Gagal token') + '\x1b[0m');
        return;
    }

    _mtSshSetStatus('Menyambung WebSocket → ' + tok.url, 'text-amber-400');
    _mtSsh.term.writeln('\x1b[90m• WebSocket: ' + tok.url + '\x1b[0m');

    try {
        _mtSsh.ws = new WebSocket(tok.url);
    } catch (e) {
        _mtSshSetStatus('WS error: ' + e.message, 'text-red-400');
        _mtSsh.term.writeln('\x1b[31m✗ WebSocket error: ' + e.message + '\x1b[0m');
        return;
    }

    _mtSsh.ws.onopen = () => {
        _mtSshSetStatus('WS terbuka, menunggu SSH ...', 'text-amber-400');
        _mtSsh.term.writeln('\x1b[90m• WebSocket OPEN. Menunggu respons SSH daemon...\x1b[0m');
    };
    _mtSsh.ws.onmessage = (ev) => {
        if (typeof ev.data === 'string') _mtSsh.term.write(ev.data);
        _mtSshSetStatus('Aktif', 'text-emerald-400');
    };
    _mtSsh.ws.onerror = () => {
        _mtSshSetStatus('WebSocket error', 'text-red-400');
        _mtSsh.term.writeln('\r\n\x1b[31m✗ Koneksi WebSocket bermasalah.\x1b[0m');
        _mtSsh.term.writeln('\x1b[33m  Cek: (1) daemon `php artisan mikrotik:ws-server` berjalan');
        _mtSsh.term.writeln('       (2) URL WS benar (env MIKROTIK_TERM_WS_URL atau port 8090)');
        _mtSsh.term.writeln('       (3) nginx proxy /mt-term sudah dikonfigurasi (produksi)\x1b[0m');
    };
    _mtSsh.ws.onclose = (ev) => {
        _mtSshSetStatus('Terputus (code=' + ev.code + ')', 'text-gray-500');
        _mtSsh.term.writeln('\r\n\x1b[33m[sesi ditutup, code=' + ev.code + (ev.reason ? ' reason=' + ev.reason : '') + ']\x1b[0m');
        _mtSsh.term.writeln('\x1b[90mModal tetap terbuka — klik × untuk tutup, atau ⚡ Terminal SSH di luar untuk koneksi ulang.\x1b[0m');
    };
}

function closeMtSsh() {
    if (_mtSsh.ws) {
        try { _mtSsh.ws.close(); } catch (e) {}
        _mtSsh.ws = null;
    }
    _mtSshShowModal(false);
}

// ESC untuk tutup modal
document.addEventListener('keydown', (e) => {
    const m = document.getElementById('mt-ssh-modal');
    if (e.key === 'Escape' && m && !m.classList.contains('hidden')) {
        closeMtSsh();
    }
});
</script>
@endpush
@endsection
