@extends('layouts.app')
@section('title', 'Laporan Gangguan — Pelanggan Sering Offline')
@section('breadcrumb')
<span><i class="fas fa-shield-halved mr-1"></i> Developer</span> / <a href="{{ route('monitor.index') }}" class="hover:underline">Monitor</a> / <span>Laporan Gangguan</span>
@endsection

@section('content')
@php
    $rangeLabels = ['1d' => '1 Hari', '7d' => '1 Minggu', '30d' => '1 Bulan'];
    $sortLabels  = ['disc' => 'Paling Sering Putus', 'unstable' => 'Paling Tidak Stabil', 'stable' => 'Paling Stabil'];
    $sumDisc  = collect($rows)->sum('disc');
    $avgStab  = collect($rows)->avg('stab');
    $unstable = collect($rows)->where('stab', '<', 90)->count();
    $stabColor = function ($s) {
        if ($s === null) return 'text-gray-400';
        if ($s >= 98) return 'text-emerald-600';
        if ($s >= 90) return 'text-lime-600';
        if ($s >= 70) return 'text-amber-600';
        return 'text-rose-600';
    };
    $discColor = function ($d) {
        if ($d >= 20) return 'bg-rose-100 text-rose-700';
        if ($d >= 8) return 'bg-amber-100 text-amber-700';
        if ($d >= 1) return 'bg-yellow-50 text-yellow-700';
        return 'bg-gray-50 text-gray-400';
    };
@endphp

<div class="space-y-4">
    <div class="flex items-start justify-between gap-3 flex-wrap">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Laporan Gangguan Koneksi</h1>
            <p class="text-gray-500 text-sm mt-1">Pelanggan yang sering <span class="font-semibold text-rose-600">offline/putus</span> & tingkat kestabilannya — dari data accounting RADIUS (radacct). Diperbarui {{ $generated_at->format('d/m/Y H:i') }}.</p>
        </div>
        <a href="{{ route('monitor.index') }}" class="text-sm px-3 py-1.5 rounded-lg bg-gray-700 text-white hover:bg-gray-800"><i class="fas fa-arrow-left mr-1"></i> Kembali ke Monitor</a>
    </div>

    @if($error)
        <div class="bg-amber-50 border border-amber-200 text-amber-800 rounded-xl px-4 py-3 text-sm">
            <i class="fas fa-triangle-exclamation mr-1"></i> {{ $error }}
        </div>
    @else

    {{-- Filter: rentang waktu + urutan --}}
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm px-4 py-3 flex flex-wrap items-end gap-5">
        <div>
            <p class="text-[11px] text-gray-400 uppercase tracking-wide mb-1.5">Rentang Waktu</p>
            <div class="inline-flex rounded-lg border border-gray-200 overflow-hidden">
                @foreach($rangeLabels as $rk => $rl)
                    <a href="{{ route('monitor.gangguan', ['range' => $rk, 'sort' => $sort]) }}"
                       class="px-4 py-2 text-sm font-medium {{ $range === $rk ? 'bg-rose-600 text-white' : 'text-gray-600 hover:bg-gray-50' }}">{{ $rl }}</a>
                @endforeach
            </div>
        </div>
        <div>
            <p class="text-[11px] text-gray-400 uppercase tracking-wide mb-1.5">Urutkan</p>
            <div class="inline-flex rounded-lg border border-gray-200 overflow-hidden">
                @foreach($sortLabels as $sk => $sl)
                    <a href="{{ route('monitor.gangguan', ['range' => $range, 'sort' => $sk]) }}"
                       class="px-4 py-2 text-sm font-medium {{ $sort === $sk ? 'bg-indigo-600 text-white' : 'text-gray-600 hover:bg-gray-50' }}">{{ $sl }}</a>
                @endforeach
            </div>
        </div>
    </div>

    <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm px-4 py-3">
            <p class="text-[11px] text-gray-400 uppercase tracking-wide">Pelanggan Terpantau</p>
            <p class="text-2xl font-bold text-gray-800">{{ number_format($total_users) }}</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm px-4 py-3">
            <p class="text-[11px] text-gray-400 uppercase tracking-wide">Total Putus ({{ $rangeLabels[$range] }})</p>
            <p class="text-2xl font-bold text-rose-600">{{ number_format($sumDisc) }}</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm px-4 py-3">
            <p class="text-[11px] text-gray-400 uppercase tracking-wide">Rata-rata Stabilitas</p>
            <p class="text-2xl font-bold {{ $stabColor($avgStab !== null ? round($avgStab, 1) : null) }}">{{ $avgStab !== null ? number_format($avgStab, 1) . '%' : '—' }}</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm px-4 py-3">
            <p class="text-[11px] text-gray-400 uppercase tracking-wide">Tak Stabil (&lt;90%)</p>
            <p class="text-2xl font-bold text-amber-600">{{ number_format($unstable) }}</p>
        </div>
    </div>

    {{-- Tabel rinci --}}
    <div class="bg-white rounded-2xl border border-gray-100 shadow-sm">
        <div class="px-4 py-3 border-b border-gray-100 flex items-center justify-between gap-2 flex-wrap">
            <h3 class="text-sm font-semibold text-gray-700">
                <i class="fas fa-list-ol text-rose-500 mr-1.5"></i>
                {{ $sortLabels[$sort] }} — rentang {{ $rangeLabels[$range] }} ({{ count($rows) }} pelanggan)
            </h3>
            <input id="gg-search" type="text" placeholder="Cari nama / PPPoE…" class="px-3 py-1.5 border border-gray-200 rounded-lg text-sm w-56 focus:outline-none focus:ring-2 focus:ring-rose-500">
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm whitespace-nowrap">
                <thead>
                    <tr class="text-gray-400 text-left border-b border-gray-100 bg-gray-50/60">
                        <th class="py-2 px-3 font-medium">#</th>
                        <th class="py-2 px-3 font-medium">Pelanggan</th>
                        <th class="py-2 px-3 font-medium">Paket / Zona</th>
                        <th class="py-2 px-3 font-medium text-center">Putus</th>
                        <th class="py-2 px-3 font-medium text-center">Sesi</th>
                        <th class="py-2 px-3 font-medium text-center">Stabilitas</th>
                        <th class="py-2 px-3 font-medium">Offline Terakhir</th>
                    </tr>
                </thead>
                <tbody id="gg-body" class="text-gray-700">
                    @forelse($rows as $i => $r)
                    <tr class="border-b border-gray-50 hover:bg-rose-50/30 gg-row" data-s="{{ strtolower($r['name'].' '.$r['username']) }}">
                        <td class="py-2 px-3 text-gray-400">{{ $i + 1 }}</td>
                        <td class="py-2 px-3">
                            <div class="font-medium text-gray-800">{{ $r['name'] }}
                                @if($r['company'])<span class="text-[9px] px-1.5 py-0.5 rounded {{ $r['company']==='B'?'bg-purple-100 text-purple-700':'bg-sky-100 text-sky-700' }}">{{ $r['company'] }}</span>@endif
                            </div>
                            <div class="text-[11px] text-gray-400 font-mono">{{ $r['username'] }}</div>
                        </td>
                        <td class="py-2 px-3 text-xs text-gray-500">{{ $r['package'] ?? '—' }}<br><span class="text-gray-400">{{ $r['zone'] ?? '—' }}</span></td>
                        <td class="py-2 px-3 text-center">
                            <span class="inline-block px-2 py-0.5 rounded-full text-xs font-semibold {{ $discColor($r['disc']) }}">{{ $r['disc'] }}</span>
                        </td>
                        <td class="py-2 px-3 text-center text-gray-500">{{ $r['sess'] }}</td>
                        <td class="py-2 px-3 text-center font-semibold {{ $stabColor($r['stab']) }}">{{ $r['stab'] }}%</td>
                        <td class="py-2 px-3 text-xs text-gray-500">{{ $r['last_stop'] ? \Carbon\Carbon::parse($r['last_stop'])->format('d/m H:i') : '—' }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="7" class="py-8 text-center text-gray-400">Belum ada data pada rentang ini (radacct kosong).</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="px-4 py-2.5 border-t border-gray-50 text-[11px] text-gray-400">
            <i class="fas fa-circle-info mr-1"></i> <b>Putus</b> = jumlah sesi berakhir (reconnect) pada rentang. <b>Stabilitas</b> dihitung dari frekuensi putus: 0 putus = 100% (stabil), makin sering putus makin rendah, dan mencapai 0% bila ≥ 1 putus/jam (24× jumlah hari). Makin banyak putus = makin tidak stabil.
        </div>
    </div>
    @endif
</div>

<script>
(function () {
    const s = document.getElementById('gg-search');
    if (!s) return;
    s.addEventListener('input', function () {
        const q = this.value.toLowerCase().trim();
        document.querySelectorAll('#gg-body .gg-row').forEach(function (tr) {
            tr.style.display = (!q || (tr.dataset.s || '').indexOf(q) !== -1) ? '' : 'none';
        });
    });
})();
</script>
@endsection
