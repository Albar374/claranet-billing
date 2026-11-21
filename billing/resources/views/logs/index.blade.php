@extends('layouts.app')
@section('title', 'Log Sistem')
@section('breadcrumb')
<span><i class="fas fa-shield-halved mr-1"></i> Developer</span> / <span>Log Sistem</span>
@endsection

@section('content')
<div class="space-y-4">

    {{-- Header & stats --}}
    <div class="flex items-start justify-between gap-3 flex-wrap">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Log Sistem</h1>
            <p class="text-gray-500 text-sm mt-1">Audit trail semua aktivitas — perubahan data, login, request HTTP, error.</p>
        </div>
        <form method="POST" action="{{ route('logs.purge') }}" onsubmit="return confirm('Hapus log lebih dari 90 hari? Tidak bisa dibatalkan.');">
            @csrf
            <input type="hidden" name="days" value="90">
            <button type="submit" class="bg-red-50 text-red-600 border border-red-200 px-3 py-1.5 rounded-lg text-xs font-medium hover:bg-red-100">
                <i class="fas fa-broom mr-1"></i> Bersihkan Log &gt; 90 hari
            </button>
        </form>
    </div>

    @if(session('success'))<div class="bg-purple-50 border border-purple-200 text-purple-700 px-4 py-2.5 rounded-xl text-sm">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="bg-red-50 border border-red-200 text-red-700 px-4 py-2.5 rounded-xl text-sm">{{ session('error') }}</div>@endif

    {{-- Stats — 1 baris desktop, 2 kolom mobile --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-2.5">
        <div class="bg-white rounded-xl border border-gray-200 px-3 py-2">
            <p class="text-[11px] text-gray-400 mb-0.5">Total Log</p>
            <p class="text-base font-bold text-gray-800 leading-tight">{{ number_format($stats['total']) }}</p>
        </div>
        <div class="bg-white rounded-xl border border-blue-200 px-3 py-2">
            <p class="text-[11px] text-blue-500 mb-0.5">Hari Ini</p>
            <p class="text-base font-bold text-blue-700 leading-tight">{{ number_format($stats['today']) }}</p>
        </div>
        <div class="bg-white rounded-xl border border-amber-200 px-3 py-2">
            <p class="text-[11px] text-amber-500 mb-0.5">Login</p>
            <p class="text-base font-bold text-amber-700 leading-tight">{{ number_format($stats['login']) }}</p>
        </div>
        <div class="bg-white rounded-xl border border-red-200 px-3 py-2">
            <p class="text-[11px] text-red-500 mb-0.5">Error</p>
            <p class="text-base font-bold text-red-700 leading-tight">{{ number_format($stats['error']) }}</p>
        </div>
    </div>

    {{-- Filter — 1 baris kompak --}}
    <form method="GET" class="bg-white rounded-xl border border-gray-100 p-2.5">
        <div class="flex flex-wrap items-center gap-2">
            <input type="text" name="q" value="{{ request('q') }}" placeholder="Cari…"
                   class="flex-1 min-w-[160px] px-2.5 py-1.5 border border-gray-300 rounded-lg text-xs focus:outline-none focus:ring-2 focus:ring-blue-500">
            <select name="type" class="px-2 py-1.5 border border-gray-300 rounded-lg text-xs bg-white">
                <option value="">Tipe</option>
                @foreach($types as $t)
                    <option value="{{ $t }}" {{ request('type') === $t ? 'selected' : '' }}>{{ $t }}</option>
                @endforeach
            </select>
            <select name="level" class="px-2 py-1.5 border border-gray-300 rounded-lg text-xs bg-white">
                <option value="">Level</option>
                @foreach(['info','warn','error'] as $lv)
                    <option value="{{ $lv }}" {{ request('level') === $lv ? 'selected' : '' }}>{{ ucfirst($lv) }}</option>
                @endforeach
            </select>
            <select name="user_id" class="px-2 py-1.5 border border-gray-300 rounded-lg text-xs bg-white max-w-[140px]">
                <option value="">User</option>
                @foreach($users as $u)
                    <option value="{{ $u->id }}" {{ (int)request('user_id') === $u->id ? 'selected' : '' }}>{{ $u->name }}</option>
                @endforeach
            </select>
            <select name="subject_type" class="px-2 py-1.5 border border-gray-300 rounded-lg text-xs bg-white">
                <option value="">Model</option>
                @foreach($subjects as $s)
                    <option value="{{ $s }}" {{ request('subject_type') === $s ? 'selected' : '' }}>{{ class_basename($s) }}</option>
                @endforeach
            </select>
            <input type="date" name="from" value="{{ request('from') }}"
                   class="px-2 py-1.5 border border-gray-300 rounded-lg text-xs">
            <input type="date" name="to" value="{{ request('to') }}"
                   class="px-2 py-1.5 border border-gray-300 rounded-lg text-xs">
            <button type="submit" class="bg-blue-600 hover:bg-blue-700 text-white px-3 py-1.5 rounded-lg text-xs font-medium">
                <i class="fas fa-filter"></i>
            </button>
            <a href="{{ route('logs.index') }}" class="px-2 py-1.5 text-xs text-gray-500 hover:text-gray-700" title="Reset">
                <i class="fas fa-rotate-left"></i>
            </a>
        </div>
    </form>

    {{-- Tabel — full width, kolom dengan distribusi proporsional --}}
    <div class="bg-white rounded-xl border border-gray-100 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm" style="table-layout:auto">
                <colgroup>
                    <col style="width:140px">       {{-- Waktu --}}
                    <col style="width:120px">       {{-- Tipe --}}
                    <col style="width:100px">       {{-- Aksi --}}
                    <col style="width:160px">       {{-- User --}}
                    <col>                            {{-- Deskripsi: flex (sisa lebar) --}}
                    <col style="width:140px">       {{-- Subjek --}}
                    <col style="width:120px">       {{-- IP --}}
                    <col style="width:70px">        {{-- Detail --}}
                </colgroup>
                <thead class="bg-gray-50 border-b border-gray-200">
                    <tr>
                        <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Waktu</th>
                        <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Tipe</th>
                        <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Aksi</th>
                        <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 uppercase">User</th>
                        <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Deskripsi</th>
                        <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Subjek</th>
                        <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 uppercase">IP</th>
                        <th class="px-3 py-2 text-center text-xs font-semibold text-gray-500 uppercase">Detail</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                @forelse($logs as $log)
                    <tr class="hover:bg-gray-50 align-top">
                        <td class="px-3 py-2 text-xs whitespace-nowrap text-gray-600">
                            {{ $log->created_at->format('d/m/Y H:i:s') }}
                            <div class="text-[10px] text-gray-400">{{ $log->created_at->diffForHumans() }}</div>
                        </td>
                        <td class="px-3 py-2 text-xs">
                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full {{ $log->levelColor() }}">
                                <i class="fas {{ $log->typeIcon() }} text-[10px]"></i> {{ $log->type }}
                            </span>
                        </td>
                        <td class="px-3 py-2 text-xs text-gray-700">{{ $log->action ?: '—' }}</td>
                        <td class="px-3 py-2 text-xs">
                            <div class="font-medium text-gray-800 truncate">{{ $log->user_name ?: '—' }}</div>
                            @if($log->user_role)<div class="text-[10px] text-gray-400 truncate">{{ $log->user_role }}</div>@endif
                        </td>
                        <td class="px-3 py-2 text-xs text-gray-700">
                            <div class="truncate" title="{{ $log->description }}">{{ $log->description ?: '—' }}</div>
                        </td>
                        <td class="px-3 py-2 text-xs text-gray-600">
                            @if($log->subject_type)
                                <div class="truncate">{{ $log->subject_short_name }}</div>
                                <div class="text-[10px] text-gray-400">#{{ $log->subject_id }}</div>
                            @else — @endif
                        </td>
                        <td class="px-3 py-2 text-xs text-gray-500 font-mono whitespace-nowrap">{{ $log->ip_address ?: '—' }}</td>
                        <td class="px-3 py-2 text-center">
                            <a href="{{ route('logs.show', $log) }}" class="text-blue-600 hover:underline text-xs">Lihat</a>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" class="px-4 py-12 text-center text-gray-400 text-sm">
                            <i class="fas fa-inbox text-3xl mb-2 block"></i>
                            Tidak ada log yang cocok dengan filter.
                        </td>
                    </tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if($logs->hasPages())
        <div class="px-4 py-3 border-t border-gray-100">
            {{ $logs->links() }}
        </div>
        @endif
    </div>

</div>
@endsection
