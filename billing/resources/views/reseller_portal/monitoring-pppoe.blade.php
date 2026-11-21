@extends('layouts.reseller-portal')
@section('title', 'Monitoring PPPoE')
@section('header', 'Monitoring PPPoE')

@section('content')
<div class="space-y-4">

    {{-- Header --}}
    <div class="flex items-start justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-xl font-bold text-gray-800">PPPoE Active Connections</h1>
            <p class="text-gray-500 text-sm mt-1">Sesi PPPoE yang sedang terkoneksi pada router MikroTik milik Anda.</p>
        </div>
        <form method="GET" class="flex gap-2">
            <button type="submit" class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700">
                <i class="fas fa-rotate-right"></i> Refresh
            </button>
        </form>
    </div>

    {{-- Stats --}}
    <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
        <div class="bg-white rounded-xl border border-gray-200 p-4">
            <p class="text-xs text-gray-400 mb-1">Total Sesi Aktif</p>
            <p class="text-xl font-bold text-emerald-600">{{ $stats['total_sessions'] }}</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-200 p-4">
            <p class="text-xs text-gray-400 mb-1">Router MikroTik</p>
            <p class="text-xl font-bold text-gray-800">{{ $stats['devices_scanned'] }} / {{ $stats['devices_total'] }}</p>
        </div>
        <a href="{{ route('reseller.monitoring.pppoe', array_merge(request()->except('page'), ['match' => 'matched'])) }}"
           class="bg-white rounded-xl border p-4 transition hover:shadow-sm {{ request('match') === 'matched' ? 'border-blue-400 ring-1 ring-blue-200' : 'border-gray-200' }}">
            <p class="text-xs text-gray-400 mb-1">Pelanggan Cocok</p>
            <p class="text-xl font-bold text-blue-600">{{ $stats['matched'] }}</p>
        </a>
        <a href="{{ route('reseller.monitoring.pppoe', array_merge(request()->except('page'), ['match' => 'unmatched'])) }}"
           class="bg-white rounded-xl border p-4 transition hover:shadow-sm {{ request('match') === 'unmatched' ? 'border-amber-400 ring-1 ring-amber-200' : 'border-gray-200' }}">
            <p class="text-xs text-gray-400 mb-1">Belum Cocok</p>
            <p class="text-xl font-bold text-amber-600">{{ $stats['unmatched'] }}</p>
        </a>
    </div>

    @if(!empty($deviceErrors))
    <div class="bg-amber-50 border border-amber-200 text-amber-800 px-4 py-2.5 rounded-xl text-sm">
        <i class="fas fa-triangle-exclamation mr-1"></i>
        Beberapa router tidak bisa diakses: {{ implode(', ', $deviceErrors) }}
    </div>
    @endif

    {{-- Filter & Table --}}
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm">
        <form method="GET" class="p-4 border-b border-gray-100 flex flex-wrap gap-2">
            <input type="text" name="q" value="{{ request('q') }}"
                   placeholder="Cari username / IP / MAC / nama pelanggan…"
                   class="flex-1 min-w-[240px] border border-gray-300 rounded-lg px-3 py-1.5 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            <select name="mikrotik_id" class="border border-gray-300 rounded-lg px-3 py-1.5 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                <option value="">— Semua MikroTik —</option>
                @foreach($devices as $d)
                <option value="{{ $d->id }}" @selected((int) request('mikrotik_id') === $d->id)>{{ $d->name }} ({{ $d->host }})</option>
                @endforeach
            </select>
            <select name="match" class="border border-gray-300 rounded-lg px-3 py-1.5 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                <option value="">— Semua Status —</option>
                <option value="matched" @selected(request('match') === 'matched')>Sudah Cocok</option>
                <option value="unmatched" @selected(request('match') === 'unmatched')>Belum Cocok</option>
            </select>
            <select name="per_page" class="border border-gray-300 rounded-lg px-3 py-1.5 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                @foreach([20, 50, 100, 200] as $n)
                <option value="{{ $n }}" @selected((int) request('per_page', 20) === $n)>{{ $n }} / hal</option>
                @endforeach
            </select>
            <button type="submit" class="px-3 py-1.5 rounded-lg bg-gray-700 text-white text-sm hover:bg-gray-800">
                <i class="fas fa-filter mr-1"></i> Filter
            </button>
            @if(request()->hasAny(['q', 'mikrotik_id', 'match']))
            <a href="{{ route('reseller.monitoring.pppoe') }}" class="px-3 py-1.5 rounded-lg border border-gray-300 text-sm hover:bg-gray-50">Reset</a>
            @endif
        </form>

        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 border-b border-gray-200">
                    <tr>
                        <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Status</th>
                        <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Username</th>
                        <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Pelanggan</th>
                        <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 uppercase">IP Sesi</th>
                        <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 uppercase">MAC (Caller-ID)</th>
                        <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Uptime</th>
                        <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Service</th>
                        <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 uppercase">MikroTik</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($sessions as $s)
                    <tr class="hover:bg-gray-50">
                        <td class="px-3 py-2">
                            @if($s['online'])
                            <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-full text-[11px] font-medium bg-emerald-100 text-emerald-700">
                                <span class="w-1.5 h-1.5 bg-emerald-500 rounded-full"></span> Online
                            </span>
                            @else
                            <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-full text-[11px] font-medium bg-gray-100 text-gray-500">
                                <span class="w-1.5 h-1.5 bg-gray-400 rounded-full"></span> —
                            </span>
                            @endif
                        </td>
                        <td class="px-3 py-2 font-mono text-xs text-gray-800">{{ $s['username'] }}</td>
                        <td class="px-3 py-2">
                            @if($s['customer_name'])
                                <div class="text-gray-800 text-xs">{{ $s['customer_name'] }}</div>
                                <div class="font-mono text-[10px] text-gray-400">{{ $s['customer_id'] }}</div>
                            @else
                                <span class="text-gray-300 text-xs italic">— belum terdaftar —</span>
                            @endif
                        </td>
                        <td class="px-3 py-2 font-mono text-xs text-blue-700">{{ $s['ip'] ?: '—' }}</td>
                        <td class="px-3 py-2 font-mono text-[11px] text-gray-600">{{ $s['mac'] ?: '—' }}</td>
                        <td class="px-3 py-2 text-xs text-gray-700">{{ $s['uptime'] ?: '—' }}</td>
                        <td class="px-3 py-2">
                            <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-semibold bg-purple-50 text-purple-700">{{ strtoupper($s['service'] ?: 'pppoe') }}</span>
                        </td>
                        <td class="px-3 py-2 text-xs">
                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] bg-blue-50 text-blue-700">
                                <i class="fas fa-server text-[9px]"></i> {{ $s['mikrotik_name'] }}
                            </span>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="8" class="px-4 py-12 text-center text-gray-400 text-sm">
                            <i class="fas fa-circle-nodes text-3xl text-gray-200 mb-2 block"></i>
                            @if($devices->isEmpty())
                            Belum ada router MikroTik aktif. Tambahkan di <a href="{{ route('reseller.mikrotik') }}" class="text-blue-600 hover:underline">Integrasi → MikroTik</a>.
                            @elseif(request('match') === 'unmatched')
                            Tidak ada sesi PPPoE yang belum cocok. Semua sesi sudah terhubung dengan pelanggan.
                            @elseif(request('match') === 'matched')
                            Tidak ada sesi PPPoE yang cocok dengan pelanggan.
                            @else
                            Tidak ada sesi PPPoE aktif yang ditemukan.
                            @endif
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($sessions->hasPages())
        <div class="px-4 py-3 border-t border-gray-100">{{ $sessions->withQueryString()->links() }}</div>
        @endif
    </div>
</div>
@endsection
