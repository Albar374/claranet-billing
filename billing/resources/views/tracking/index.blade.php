@extends('layouts.app')
@section('title', 'Log Tracking')
@section('breadcrumb')
<span class="text-gray-400"><i class="fas fa-location-crosshairs mr-1"></i> Log Tracking</span>
@endsection

@section('content')
@php
    $roleBadge = function ($r) {
        $r = strtolower((string) $r);
        if (str_contains($r, 'pelanggan')) return 'bg-emerald-100 text-emerald-700';
        if (str_contains($r, 'reseller')) return 'bg-purple-100 text-purple-700';
        if (str_contains($r, 'teknisi'))  return 'bg-amber-100 text-amber-700';
        return 'bg-blue-100 text-blue-700';
    };
@endphp
<div class="space-y-5">

    <div>
        <h1 class="text-2xl font-bold text-gray-800">Log Tracking</h1>
        <p class="text-gray-500 text-sm mt-1">Jejak aktivitas &amp; lokasi per user — admin, reseller, dan pelanggan (login, perubahan data, dll).</p>
    </div>

    {{-- Stat ringkas --}}
    <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4">
            <div class="text-xs text-gray-500">Login Hari Ini</div>
            <div class="text-2xl font-bold text-gray-800 mt-1">{{ number_format($stats['logins_today']) }}</div>
        </div>
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4">
            <div class="text-xs text-gray-500">User Aktif Hari Ini</div>
            <div class="text-2xl font-bold text-gray-800 mt-1">{{ number_format($stats['active_users']) }}</div>
        </div>
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4">
            <div class="text-xs text-gray-500">Perubahan Data Hari Ini</div>
            <div class="text-2xl font-bold text-gray-800 mt-1">{{ number_format($stats['changes_today']) }}</div>
        </div>
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4">
            <div class="text-xs text-gray-500">Total Log</div>
            <div class="text-2xl font-bold text-gray-800 mt-1">{{ number_format($stats['total']) }}</div>
        </div>
    </div>

    {{-- Filter --}}
    <form method="GET" class="bg-white rounded-xl shadow-sm border border-gray-100 p-3 flex flex-wrap items-end gap-2">
        <div class="relative flex-1 min-w-[180px]">
            <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-xs"></i>
            <input type="text" name="q" value="{{ $search }}" placeholder="Cari user / lokasi / IP / deskripsi…"
                   class="w-full pl-8 pr-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
        </div>
        <select name="role" class="border border-gray-200 rounded-lg text-sm px-2 py-2 bg-white focus:outline-none focus:ring-2 focus:ring-blue-500">
            <option value="">Semua Role</option>
            @foreach($roles as $r)<option value="{{ $r }}" {{ $role === $r ? 'selected' : '' }}>{{ $r }}</option>@endforeach
        </select>
        <select name="type" class="border border-gray-200 rounded-lg text-sm px-2 py-2 bg-white focus:outline-none focus:ring-2 focus:ring-blue-500">
            <option value="">Semua Aktivitas</option>
            @foreach($types as $t)<option value="{{ $t }}" {{ $type === $t ? 'selected' : '' }}>{{ $t }}</option>@endforeach
        </select>
        <input type="date" name="from" value="{{ $from }}" class="border border-gray-200 rounded-lg text-sm px-2 py-2 bg-white focus:outline-none focus:ring-2 focus:ring-blue-500">
        <input type="date" name="to" value="{{ $to }}" class="border border-gray-200 rounded-lg text-sm px-2 py-2 bg-white focus:outline-none focus:ring-2 focus:ring-blue-500">
        <select name="per_page" class="border border-gray-200 rounded-lg text-sm px-2 py-2 bg-white focus:outline-none focus:ring-2 focus:ring-blue-500">
            @foreach([25,50,100,200] as $n)<option value="{{ $n }}" {{ $perPage==$n ? 'selected' : '' }}>{{ $n }} / hal</option>@endforeach
        </select>
        <button class="px-3 py-2 bg-blue-600 text-white rounded-lg text-sm hover:bg-blue-700"><i class="fas fa-filter mr-1"></i> Filter</button>
        @if($search || $role || $type || $from || $to)
        <a href="{{ route('tracking.index') }}" class="px-3 py-2 border border-gray-200 text-sm rounded-lg hover:bg-gray-50 text-gray-600">Reset</a>
        @endif
    </form>

    {{-- Ringkasan per user --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
        <div class="px-5 py-3 border-b border-gray-100 flex items-center justify-between">
            <h3 class="font-semibold text-gray-800 text-sm"><i class="fas fa-users mr-1.5 text-gray-400"></i> Ringkasan per User</h3>
            <span class="text-xs text-gray-400">{{ count($summary) }} user (maks 100 teraktif)</span>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-gray-500 text-xs uppercase">
                    <tr>
                        <th class="text-left px-4 py-3 font-semibold">User</th>
                        <th class="text-left px-4 py-3 font-semibold">Role</th>
                        <th class="text-left px-4 py-3 font-semibold">Login Terakhir</th>
                        <th class="text-left px-4 py-3 font-semibold">Lokasi Login Terakhir</th>
                        <th class="text-left px-4 py-3 font-semibold">IP</th>
                        <th class="text-left px-4 py-3 font-semibold">Aktivitas Terakhir</th>
                        <th class="text-right px-4 py-3 font-semibold">Jml Aktivitas</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($summary as $row)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-3 font-medium text-gray-800">{{ $row->user_name ?: '— (anonim/sistem)' }}</td>
                        <td class="px-4 py-3"><span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium {{ $roleBadge($row->user_role) }}">{{ $row->user_role ?: '—' }}</span></td>
                        <td class="px-4 py-3 text-gray-600">{{ $row->last_login ? \Illuminate\Support\Carbon::parse($row->last_login)->isoFormat('D MMM YYYY HH:mm') : '—' }}</td>
                        <td class="px-4 py-3 text-gray-700">
                            @if($row->last_location || $row->last_lat)
                                <i class="fas fa-location-dot text-rose-500 mr-1"></i>{{ $row->last_location ?: 'Koordinat GPS' }}
                                @if($row->last_lat && $row->last_lng)
                                    <a href="https://www.google.com/maps?q={{ $row->last_lat }},{{ $row->last_lng }}" target="_blank" rel="noopener"
                                       class="ml-1 text-xs text-blue-600 hover:underline whitespace-nowrap"><i class="fas fa-map-location-dot"></i> Maps</a>
                                @endif
                            @else
                                <span class="text-gray-300">—</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 font-mono text-xs text-gray-500">{{ $row->last_ip ?: '—' }}</td>
                        <td class="px-4 py-3 text-gray-600">{{ $row->last_activity ? \Illuminate\Support\Carbon::parse($row->last_activity)->diffForHumans() : '—' }}</td>
                        <td class="px-4 py-3 text-right font-semibold text-gray-700">{{ number_format($row->activity_count) }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="7" class="px-4 py-8 text-center text-gray-400">Belum ada data.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Detail log --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
        <div class="px-5 py-3 border-b border-gray-100">
            <h3 class="font-semibold text-gray-800 text-sm"><i class="fas fa-list mr-1.5 text-gray-400"></i> Detail Aktivitas</h3>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-gray-500 text-xs uppercase">
                    <tr>
                        <th class="text-left px-4 py-3 font-semibold">Waktu</th>
                        <th class="text-left px-4 py-3 font-semibold">User</th>
                        <th class="text-left px-4 py-3 font-semibold">Role</th>
                        <th class="text-left px-4 py-3 font-semibold">Aktivitas</th>
                        <th class="text-left px-4 py-3 font-semibold">Lokasi</th>
                        <th class="text-left px-4 py-3 font-semibold">IP</th>
                        <th class="text-right px-4 py-3 font-semibold">Detail</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($logs as $log)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-3 text-gray-500 whitespace-nowrap">{{ $log->created_at->isoFormat('D MMM HH:mm:ss') }}</td>
                        <td class="px-4 py-3 font-medium text-gray-800">{{ $log->user_name ?: '—' }}</td>
                        <td class="px-4 py-3"><span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium {{ $roleBadge($log->user_role) }}">{{ $log->user_role ?: '—' }}</span></td>
                        <td class="px-4 py-3">
                            <div class="flex items-center gap-1.5">
                                <i class="fas {{ $log->typeIcon() }} text-gray-400 text-xs"></i>
                                <span class="text-gray-700">{{ $log->description ?: ($log->action ?: $log->type) }}</span>
                            </div>
                        </td>
                        <td class="px-4 py-3 text-gray-700">
                            @if($log->location || $log->hasGps())
                                <i class="fas fa-location-dot text-rose-500 mr-1"></i>{{ $log->location ?: 'Koordinat GPS' }}
                                @if($log->hasGps())
                                    <a href="{{ $log->mapsUrl() }}" target="_blank" rel="noopener"
                                       class="ml-1 text-xs text-blue-600 hover:underline whitespace-nowrap"><i class="fas fa-map-location-dot"></i> Maps</a>
                                @endif
                            @else
                                <span class="text-gray-300">—</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 font-mono text-xs text-gray-500">{{ $log->ip_address ?: '—' }}</td>
                        <td class="px-4 py-3 text-right">
                            <a href="{{ route('tracking.show', $log) }}" class="text-blue-600 hover:text-blue-800 text-xs"><i class="fas fa-eye"></i></a>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="7" class="px-4 py-10 text-center text-gray-400">Tidak ada log sesuai filter.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($logs->hasPages())
        <div class="px-4 py-3 border-t border-gray-100">{{ $logs->links() }}</div>
        @endif
    </div>

    <p class="text-xs text-gray-400"><i class="fas fa-circle-info mr-1"></i> Lokasi adalah perkiraan dari alamat IP (geolokasi) dan bisa meleset untuk koneksi seluler/VPN. Log mengikuti perusahaan yang sedang aktif.</p>
</div>
@endsection
