@extends('layouts.app')
@section('title', 'RADIUS — User Online')
@section('breadcrumb')
<span class="text-gray-600">RADIUS</span>
<span class="mx-2 text-gray-300">/</span>
<span class="text-gray-600">User Online</span>
@endsection

@php
    // Format byte → human readable (KB/MB/GB).
    if (!function_exists('rad_fmt_bytes')) {
        function rad_fmt_bytes($b) {
            $b = (int) $b;
            if ($b <= 0) return '0 B';
            $u = ['B','KB','MB','GB','TB'];
            $i = (int) floor(log($b, 1024));
            $i = min($i, count($u) - 1);
            return number_format($b / (1024 ** $i), $i ? 2 : 0, ',', '.') . ' ' . $u[$i];
        }
    }
    // Format detik → "Xh Ym" / "Ym Zs".
    if (!function_exists('rad_fmt_dur')) {
        function rad_fmt_dur($s) {
            $s = (int) $s;
            if ($s <= 0) return '—';
            $d = intdiv($s, 86400); $s %= 86400;
            $h = intdiv($s, 3600);  $s %= 3600;
            $m = intdiv($s, 60);    $sec = $s % 60;
            $p = [];
            if ($d) $p[] = $d.'h';
            if ($h) $p[] = $h.'j';
            if ($m) $p[] = $m.'m';
            if (!$d && !$h) $p[] = $sec.'d';
            return implode(' ', $p);
        }
    }
@endphp

@section('content')
<div class="space-y-5">

    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">User Online</h1>
            <p class="text-gray-500 text-sm mt-1">Sesi PPPoE yang sedang aktif (dari accounting RADIUS).</p>
        </div>
        <div class="flex items-center gap-2">
            <span class="inline-flex items-center gap-2 px-4 py-2.5 bg-emerald-50 text-emerald-700 text-sm font-semibold rounded-xl border border-emerald-100">
                <span class="w-2 h-2 rounded-full bg-emerald-500 inline-block animate-pulse"></span>
                {{ $totalOnline !== null ? number_format($totalOnline, 0, ',', '.') : '—' }} online
            </span>
            <a href="{{ request()->fullUrl() }}" class="inline-flex items-center gap-2 px-4 py-2.5 bg-blue-600 text-white text-sm font-semibold rounded-xl hover:bg-blue-700">
                <i class="fas fa-rotate"></i> Muat Ulang
            </a>
        </div>
    </div>

    @include('radius._nav')

    {{-- Toolbar: search + per halaman + auto-refresh --}}
    <form method="GET" class="bg-white rounded-xl shadow-sm border border-gray-100 p-3 flex flex-wrap items-center gap-2">
        <div class="relative flex-1 min-w-[200px] max-w-sm">
            <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-xs"></i>
            <input type="text" name="search" value="{{ $search }}" placeholder="Cari username / IP / MAC / NAS…"
                   class="w-full pl-8 pr-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
        </div>
        <select name="per_page" onchange="this.form.submit()" class="border border-gray-200 rounded-lg text-sm px-2 py-2 bg-white focus:outline-none focus:ring-2 focus:ring-blue-500">
            @foreach([10,25,50,100] as $n)<option value="{{ $n }}" {{ $perPage==$n ? 'selected' : '' }}>{{ $n }} / hal</option>@endforeach
        </select>
        <button class="px-3 py-2 bg-blue-600 text-white rounded-lg text-sm hover:bg-blue-700"><i class="fas fa-search"></i></button>
        @if($search !== '')
        <a href="{{ route('radius.online') }}" class="text-xs text-gray-500 hover:text-gray-700">Reset</a>
        @endif
        <label class="ml-auto inline-flex items-center gap-2 text-xs text-gray-500 cursor-pointer select-none">
            <input type="checkbox" id="rad-auto-refresh" class="w-4 h-4 rounded border-gray-300 text-blue-600">
            Auto-refresh 30 dtk
        </label>
    </form>

    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-gray-500 text-xs uppercase">
                    <tr>
                        <th class="text-left px-4 py-3 font-semibold">Username</th>
                        <th class="text-left px-4 py-3 font-semibold">Pelanggan</th>
                        <th class="text-left px-4 py-3 font-semibold">IP Address</th>
                        <th class="text-left px-4 py-3 font-semibold">MAC / Caller</th>
                        <th class="text-left px-4 py-3 font-semibold">NAS / Router</th>
                        <th class="text-left px-4 py-3 font-semibold">Mulai</th>
                        <th class="text-right px-4 py-3 font-semibold">Durasi</th>
                        <th class="text-right px-4 py-3 font-semibold">Download</th>
                        <th class="text-right px-4 py-3 font-semibold">Upload</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($sessions ?? [] as $s)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-3 font-semibold text-gray-800">
                            <span class="inline-flex items-center gap-1.5">
                                <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 inline-block"></span>
                                {{ $s->username }}
                            </span>
                        </td>
                        @php $cname = $names[trim((string) $s->username)] ?? null; @endphp
                        <td class="px-4 py-3 text-gray-700">{{ $cname ?: '—' }}</td>
                        <td class="px-4 py-3 font-mono text-blue-700">{{ $s->framedipaddress ?: '—' }}</td>
                        <td class="px-4 py-3 font-mono text-gray-500 text-xs">{{ $s->callingstationid ?: '—' }}</td>
                        <td class="px-4 py-3 font-mono text-gray-500 text-xs">{{ $s->nasipaddress ?: '—' }}</td>
                        <td class="px-4 py-3 text-gray-600 text-xs whitespace-nowrap" title="{{ $s->acctstarttime }}">
                            {{ $s->acctstarttime ? \Carbon\Carbon::parse($s->acctstarttime)->format('d/m H:i:s') : '—' }}
                        </td>
                        @php
                            // Durasi LIVE: pakai acctsessiontime bila terisi (dari interim-update),
                            // kalau belum (sesi baru / NAS belum kirim interim) hitung dari acctstarttime → sekarang.
                            $durSec = (int) ($s->acctsessiontime ?? 0);
                            if ($durSec <= 0 && $s->acctstarttime) {
                                $durSec = \Carbon\Carbon::parse($s->acctstarttime)->diffInSeconds(now());
                            }
                        @endphp
                        <td class="px-4 py-3 text-right text-gray-700 whitespace-nowrap">{{ rad_fmt_dur($durSec) }}</td>
                        <td class="px-4 py-3 text-right font-mono text-gray-700">{{ rad_fmt_bytes($s->acctoutputoctets) }}</td>
                        <td class="px-4 py-3 text-right font-mono text-gray-700">{{ rad_fmt_bytes($s->acctinputoctets) }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="9" class="px-4 py-10 text-center text-gray-400">
                        {{ $error ? 'Data tidak tersedia.' : ($search !== '' ? 'Tidak ada sesi cocok filter.' : 'Tidak ada user online saat ini.') }}
                    </td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if(!$error && $sessions && $sessions->hasPages())
        <div class="px-4 py-3 border-t border-gray-100">{{ $sessions->withQueryString()->links() }}</div>
        @endif
    </div>

    <p class="text-[11px] text-gray-400">
        <i class="fas fa-circle-info mr-0.5"></i>
        Download = data ke pelanggan (acctoutputoctets), Upload = dari pelanggan (acctinputoctets).
        Durasi/usage diperbarui saat NAS mengirim interim-update.
    </p>
</div>

@push('scripts')
<script>
(function () {
    // Auto-refresh opsional (ingat pilihan via localStorage).
    const cb = document.getElementById('rad-auto-refresh');
    if (!cb) return;
    const KEY = 'radius_online_autorefresh';
    let timer = null;
    function start() { timer = setTimeout(() => window.location.reload(), 30000); }
    function stop()  { if (timer) { clearTimeout(timer); timer = null; } }
    cb.checked = localStorage.getItem(KEY) === '1';
    if (cb.checked) start();
    cb.addEventListener('change', () => {
        localStorage.setItem(KEY, cb.checked ? '1' : '0');
        cb.checked ? start() : stop();
    });
})();
</script>
@endpush
@endsection
