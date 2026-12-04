@extends('layouts.app')
@section('title', 'IPAM')
@section('breadcrumb')
<span class="text-gray-400">Mikrotik</span>
<i class="fas fa-chevron-right text-gray-300 text-xs"></i>
<span class="text-gray-600">IPAM</span>
@endsection

@section('content')
@php
    $__lv = [
        'ok' => 'bg-green-100 text-green-700', 'warn' => 'bg-amber-100 text-amber-700',
        'full' => 'bg-red-100 text-red-700', 'invalid' => 'bg-gray-100 text-gray-600',
    ];
    $__bar = ['ok' => 'bg-green-500', 'warn' => 'bg-amber-500', 'full' => 'bg-red-500', 'invalid' => 'bg-gray-300'];
    $__lvLabel = ['ok' => 'Aman', 'warn' => 'Hampir penuh', 'full' => 'Penuh', 'invalid' => 'Rentang tidak valid'];
    $__type = ['static' => 'IP Statis', 'pppoe' => 'PPPoE (IP tetap)'];
@endphp
<div class="space-y-5" x-data="{ showSettings: {{ $enabled ? 'false' : 'true' }} }">

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">IPAM</h1>
            <p class="text-gray-500 text-sm mt-1">Pemakaian IP Pool, daftar IP statis, dan deteksi konflik alamat IP. Hanya laporan — tidak ada IP yang diubah otomatis.</p>
        </div>
        @if($canEdit)
        <button type="button" @click="showSettings = !showSettings"
                class="inline-flex items-center gap-2 px-4 py-2.5 bg-white border border-gray-200 hover:bg-gray-50 text-gray-700 text-sm font-semibold rounded-xl transition-colors">
            <i class="fas fa-gear"></i> Pengaturan
        </button>
        @endif
    </div>

    @if(session('success'))
    <div class="bg-green-50 border border-green-200 text-green-700 px-4 py-3 rounded-xl text-sm flex items-center gap-2"><i class="fas fa-check-circle"></i> {{ session('success') }}</div>
    @endif
    @if(session('error'))
    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-sm flex items-center gap-2"><i class="fas fa-circle-exclamation"></i> {{ session('error') }}</div>
    @endif
    @if($errors->any())
    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-sm">{{ $errors->first() }}</div>
    @endif

    @if($canEdit)
    <form x-show="showSettings" x-cloak method="POST" action="{{ route('ipam.settings.update') }}"
          class="bg-white rounded-xl shadow-sm border border-gray-100 p-5 space-y-4">
        @csrf @method('PUT')
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-sm">
            <label class="flex items-center gap-2"><input type="checkbox" name="ipam_enabled" value="1" class="rounded" @checked($settings['ipam_enabled'])> Aktifkan IPAM</label>
            <label class="block">
                <span class="text-gray-600">Pool dianggap hampir penuh bila terpakai ≥ (%)</span>
                <input type="number" name="ipam_warn_pct" min="1" max="100" value="{{ $settings['ipam_warn_pct'] }}" class="mt-1 w-full border border-gray-200 rounded-lg px-3 py-2">
            </label>
        </div>
        <div class="flex justify-end">
            <button type="submit" class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold rounded-xl">Simpan</button>
        </div>
    </form>
    @endif

    @if(!$enabled)
    <div class="bg-amber-50 border border-amber-200 text-amber-800 px-4 py-3 rounded-xl text-sm">
        <i class="fas fa-power-off mr-1"></i> Fitur IPAM sedang <b>nonaktif</b>. {{ $canEdit ? 'Aktifkan lewat Pengaturan.' : 'Hubungi admin untuk mengaktifkan.' }}
    </div>
    @else

    {{-- Ringkasan --}}
    <div class="grid grid-cols-2 lg:grid-cols-5 gap-3">
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
            <div class="text-xs text-gray-500">IP Pool</div>
            <div class="text-2xl font-bold text-gray-800">{{ number_format($summary['pools']) }}</div>
            <div class="text-xs text-gray-400">{{ number_format($summary['pool_used']) }} / {{ number_format($summary['pool_size']) }} alamat terpakai</div>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
            <div class="text-xs text-gray-500">Pool hampir penuh</div>
            <div class="text-2xl font-bold {{ $summary['pool_warn'] ? 'text-amber-600' : 'text-gray-800' }}">{{ number_format($summary['pool_warn']) }}</div>
            <div class="text-xs text-gray-400">≥ {{ $settings['ipam_warn_pct'] }}% terpakai</div>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
            <div class="text-xs text-gray-500">IP tetap tercatat</div>
            <div class="text-2xl font-bold text-gray-800">{{ number_format($summary['static'] + $summary['fixed_pppoe']) }}</div>
            <div class="text-xs text-gray-400">{{ number_format($summary['static']) }} statis · {{ number_format($summary['fixed_pppoe']) }} PPPoE</div>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
            <div class="text-xs text-gray-500">Sesi aktif (RADIUS)</div>
            <div class="text-2xl font-bold text-gray-800">{{ $radius ? number_format($summary['live']) : '–' }}</div>
            <div class="text-xs text-gray-400">{{ $radius ? 'alamat IP sedang dipakai' : 'RADIUS tidak aktif' }}</div>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
            <div class="text-xs text-gray-500">Konflik</div>
            <div class="text-2xl font-bold {{ count($conflicts) ? 'text-red-600' : 'text-gray-800' }}">{{ number_format(count($conflicts)) }}</div>
            <div class="text-xs text-gray-400">{{ number_format(count($outside)) }} IP di luar pool</div>
        </div>
    </div>

    {{-- Tab --}}
    <div class="flex flex-wrap items-center justify-between gap-2">
        <div class="flex flex-wrap gap-1 text-sm">
            @foreach(['pools' => 'IP Pool', 'static' => 'Daftar IP Tetap', 'conflicts' => 'Konflik (' . count($conflicts) . ')', 'outside' => 'Di Luar Pool (' . (count($outside) + count($mismatch)) . ')'] as $k => $l)
            <a href="{{ route('ipam.index', ['tab' => $k]) }}"
               class="px-4 py-2 rounded-xl {{ $tab === $k ? 'bg-gray-800 text-white' : 'bg-white border border-gray-200 text-gray-600 hover:bg-gray-50' }}">{{ $l }}</a>
            @endforeach
        </div>
        @unless(auth()->user()?->hidesNominal())
        <a href="{{ route('ipam.export', array_filter(['tab' => $tab, 'q' => $tab === 'static' ? request('q') : null, 'type' => $tab === 'static' ? $type : null], fn ($v) => $v !== null && $v !== '')) }}"
           class="inline-flex items-center gap-2 px-4 py-2 bg-green-600 hover:bg-green-700 text-white text-sm font-semibold rounded-xl">
            <i class="fas fa-file-excel"></i> Ekspor Excel
        </a>
        @endunless
    </div>

    @if($tab === 'pools')
    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <div class="px-5 py-4 border-b border-gray-100">
            <h3 class="font-semibold text-gray-800"><i class="fas fa-network-wired text-blue-500 mr-1"></i> Pemakaian IP Pool</h3>
            <p class="text-xs text-gray-500 mt-0.5">Terpakai = IP tetap pelanggan (non-off) di rentang pool ∪ IP sesi aktif RADIUS{{ $radius ? '' : ' (RADIUS tidak aktif — hanya IP tercatat)' }}.</p>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-gray-500 text-xs uppercase">
                    <tr>
                        <th class="text-left px-5 py-2">Pool</th>
                        <th class="text-left px-3 py-2">Rentang</th>
                        <th class="text-right px-3 py-2">Ukuran</th>
                        <th class="text-right px-3 py-2">IP tetap</th>
                        <th class="text-right px-3 py-2">Sesi aktif</th>
                        <th class="text-right px-3 py-2">Kosong</th>
                        <th class="text-left px-3 py-2 w-48">Terpakai</th>
                        <th class="text-right px-5 py-2"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($pools as $p)
                    <tr>
                        <td class="px-5 py-2.5">
                            <div class="font-medium text-gray-800">{{ $p['name'] }} @if($p['isolir'])<span class="ml-1 text-xs px-1.5 py-0.5 rounded bg-gray-100 text-gray-500">sistem</span>@endif</div>
                            <div class="text-xs text-gray-400">{{ $p['reseller'] ? 'Mitra: ' . $p['reseller'] : 'Admin' }}{{ $p['comment'] ? ' · ' . $p['comment'] : '' }}</div>
                        </td>
                        <td class="px-3 py-2.5 font-mono text-xs text-gray-600">{{ $p['ranges'] }}</td>
                        <td class="px-3 py-2.5 text-right">{{ number_format($p['size']) }}</td>
                        <td class="px-3 py-2.5 text-right">{{ number_format($p['assigned']) }}</td>
                        <td class="px-3 py-2.5 text-right">{{ $radius ? number_format($p['live']) : '–' }}</td>
                        <td class="px-3 py-2.5 text-right font-medium">{{ number_format($p['free']) }}</td>
                        <td class="px-3 py-2.5">
                            <div class="flex items-center gap-2">
                                <div class="flex-1 h-2 bg-gray-100 rounded-full overflow-hidden">
                                    <div class="h-2 {{ $__bar[$p['level']] }}" style="width: {{ min(100, $p['pct']) }}%"></div>
                                </div>
                                <span class="text-xs px-2 py-0.5 rounded-full {{ $__lv[$p['level']] }}">{{ $p['level'] === 'invalid' ? $__lvLabel['invalid'] : number_format($p['pct'], 1, ',', '.') . '%' }}</span>
                            </div>
                        </td>
                        <td class="px-5 py-2.5 text-right">
                            @if($p['size'] > 0)
                            <a href="{{ route('ipam.pool', $p['id']) }}" class="text-blue-600 hover:underline text-xs whitespace-nowrap">Lihat alamat</a>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="8" class="px-5 py-10 text-center text-gray-400">Belum ada IP Pool. Tambahkan di menu Mikrotik › IP Pool.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    @endif

    @if($tab === 'static')
    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <form method="GET" action="{{ route('ipam.index') }}" class="flex flex-wrap items-center gap-2 px-5 py-4 border-b border-gray-100">
            <input type="hidden" name="tab" value="static">
            <input type="text" name="q" value="{{ request('q') }}" placeholder="Cari nama, ID, IP, username…" class="border border-gray-200 rounded-lg px-3 py-2 text-sm w-64">
            <select name="type" class="border border-gray-200 rounded-lg px-3 py-2 text-sm">
                <option value="">Semua jenis</option>
                @foreach($__type as $k => $l)<option value="{{ $k }}" @selected($type === $k)>{{ $l }}</option>@endforeach
            </select>
            <button class="px-4 py-2 bg-gray-800 text-white text-sm rounded-lg">Cari</button>
        </form>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-gray-500 text-xs uppercase">
                    <tr>
                        <th class="text-left px-5 py-2">IP</th>
                        <th class="text-left px-3 py-2">Pelanggan</th>
                        <th class="text-left px-3 py-2">Jenis</th>
                        <th class="text-left px-3 py-2">Status</th>
                        <th class="text-left px-5 py-2">Pool</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($static ?? [] as $s)
                    <tr>
                        <td class="px-5 py-2.5 font-mono {{ $s['valid'] ? '' : 'text-red-600' }}">{{ $s['ip'] }}</td>
                        <td class="px-3 py-2.5">
                            <a href="{{ route('customers.show', $s['id']) }}" class="text-blue-600 hover:underline font-medium">{{ $s['name'] }}</a>
                            <div class="text-xs text-gray-400 font-mono">{{ $s['customer_id'] }}{{ $s['username'] ? ' · ' . $s['username'] : '' }}</div>
                        </td>
                        <td class="px-3 py-2.5">{{ $__type[$s['type']] ?? $s['type'] }}</td>
                        <td class="px-3 py-2.5 text-gray-600">{{ $s['status'] }}</td>
                        <td class="px-5 py-2.5 text-gray-600">{{ $s['pool'] ?? '—' }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="5" class="px-5 py-10 text-center text-gray-400">Tidak ada pelanggan dengan IP tetap.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($static && $static->hasPages())
        <div class="px-5 py-3 border-t border-gray-100">{{ $static->links() }}</div>
        @endif
    </div>
    @endif

    @if($tab === 'conflicts')
    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <div class="px-5 py-4 border-b border-gray-100">
            <h3 class="font-semibold text-gray-800"><i class="fas fa-triangle-exclamation text-red-500 mr-1"></i> Konflik alamat IP</h3>
            <p class="text-xs text-gray-500 mt-0.5">Dilaporkan saja — perbaiki manual di data pelanggan / IP Pool. Pelanggan berstatus off (inactive/disconnected) tidak ikut dihitung.</p>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-gray-500 text-xs uppercase">
                    <tr>
                        <th class="text-left px-5 py-2">Jenis</th>
                        <th class="text-left px-3 py-2">IP</th>
                        <th class="text-left px-3 py-2">Rincian</th>
                        <th class="text-left px-5 py-2">Pelanggan</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($conflicts as $c)
                    <tr>
                        <td class="px-5 py-2.5"><span class="inline-flex px-2 py-0.5 rounded-full text-xs font-medium {{ in_array($c['type'], ['duplicate', 'live_taken', 'live_duplicate'], true) ? 'bg-red-100 text-red-700' : 'bg-amber-100 text-amber-700' }}">{{ $c['label'] }}</span></td>
                        <td class="px-3 py-2.5 font-mono">{{ $c['ip'] ?? '—' }}</td>
                        <td class="px-3 py-2.5 text-gray-600">{{ $c['detail'] }}</td>
                        <td class="px-5 py-2.5">
                            @foreach($c['customers'] as $cu)
                            <div><a href="{{ route('customers.show', $cu['id']) }}" class="text-blue-600 hover:underline">{{ $cu['name'] }}</a> <span class="text-xs text-gray-400 font-mono">{{ $cu['customer_id'] }}</span></div>
                            @endforeach
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="4" class="px-5 py-10 text-center text-gray-400"><i class="fas fa-check-circle text-green-500 mr-1"></i> Tidak ada konflik terdeteksi.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    @endif

    @if($tab === 'outside')
    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <div class="px-5 py-4 border-b border-gray-100">
            <h3 class="font-semibold text-gray-800"><i class="fas fa-circle-question text-amber-500 mr-1"></i> IP tercatat di luar semua IP Pool</h3>
            <p class="text-xs text-gray-500 mt-0.5">Wajar untuk IP statis yang memang dialokasikan di luar pool — periksa bila ternyata salah ketik / subnet lama.</p>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-gray-500 text-xs uppercase">
                    <tr><th class="text-left px-5 py-2">IP</th><th class="text-left px-3 py-2">Pelanggan</th><th class="text-left px-3 py-2">Jenis</th><th class="text-left px-5 py-2">Status</th></tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse(array_slice($outside, 0, 500) as $o)
                    <tr>
                        <td class="px-5 py-2.5 font-mono">{{ $o['ip'] }}</td>
                        <td class="px-3 py-2.5"><a href="{{ route('customers.show', $o['id']) }}" class="text-blue-600 hover:underline">{{ $o['name'] }}</a> <span class="text-xs text-gray-400 font-mono">{{ $o['customer_id'] }}</span></td>
                        <td class="px-3 py-2.5">{{ $__type[$o['type']] ?? $o['type'] }}</td>
                        <td class="px-5 py-2.5 text-gray-600">{{ $o['status'] }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="4" class="px-5 py-8 text-center text-gray-400">Semua IP tercatat berada di dalam IP Pool (atau belum ada IP Pool).</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <div class="px-5 py-4 border-b border-gray-100">
            <h3 class="font-semibold text-gray-800"><i class="fas fa-shuffle text-amber-500 mr-1"></i> Sesi aktif di luar pool paket (RADIUS)</h3>
            <p class="text-xs text-gray-500 mt-0.5">Pelanggan yang sesi aktifnya memakai IP di luar Framed-Pool grup paketnya — indikasi salah pool/paket.</p>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-gray-500 text-xs uppercase">
                    <tr><th class="text-left px-5 py-2">Username</th><th class="text-left px-3 py-2">IP sesi</th><th class="text-left px-3 py-2">Grup</th><th class="text-left px-3 py-2">Pool seharusnya</th><th class="text-left px-5 py-2">NAS</th></tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($mismatch as $m)
                    <tr>
                        <td class="px-5 py-2.5 font-mono">{{ $m['username'] }}</td>
                        <td class="px-3 py-2.5 font-mono">{{ $m['ip'] }}</td>
                        <td class="px-3 py-2.5">{{ $m['group'] }}</td>
                        <td class="px-3 py-2.5">{{ $m['expect_pool'] }}</td>
                        <td class="px-5 py-2.5 font-mono text-xs text-gray-500">{{ $m['nas'] }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="5" class="px-5 py-8 text-center text-gray-400">{{ $radius ? 'Tidak ada sesi di luar pool paket.' : 'RADIUS tidak aktif — pemeriksaan sesi tidak tersedia.' }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    @endif

    @endif
</div>
@endsection
