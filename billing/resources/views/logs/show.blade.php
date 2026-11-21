@extends('layouts.app')
@section('title', 'Detail Log #' . $log->id)
@section('breadcrumb')
<a href="{{ route('logs.index') }}" class="text-blue-600 hover:underline">Log Sistem</a> / <span>#{{ $log->id }}</span>
@endsection

@section('content')
<div class="space-y-4 max-w-4xl">
    <div class="flex items-start justify-between gap-3 flex-wrap">
        <div>
            <h1 class="text-xl font-bold text-gray-800 flex items-center gap-2">
                <i class="fas {{ $log->typeIcon() }} text-gray-500"></i>
                Log #{{ $log->id }}
            </h1>
            <p class="text-xs text-gray-500 mt-1">{{ $log->created_at->isoFormat('dddd, D MMMM YYYY — HH:mm:ss') }} ({{ $log->created_at->diffForHumans() }})</p>
        </div>
        <a href="{{ route('logs.index') }}" class="text-sm text-gray-500 hover:text-gray-700">
            <i class="fas fa-arrow-left mr-1"></i> Kembali
        </a>
    </div>

    {{-- Ringkasan --}}
    <div class="bg-white rounded-xl border border-gray-100 p-5">
        <h3 class="text-sm font-bold text-gray-700 mb-3">Ringkasan</h3>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-3 text-sm">
            <div><span class="text-gray-400">Tipe:</span> <span class="font-medium">{{ $log->type }}</span></div>
            <div><span class="text-gray-400">Aksi:</span> <span class="font-medium">{{ $log->action ?: '—' }}</span></div>
            <div><span class="text-gray-400">Level:</span>
                <span class="inline-flex px-2 py-0.5 rounded-full text-xs {{ $log->levelColor() }}">{{ $log->level }}</span>
            </div>
            <div><span class="text-gray-400">Deskripsi:</span> <span class="font-medium">{{ $log->description ?: '—' }}</span></div>
        </div>
    </div>

    {{-- Actor --}}
    <div class="bg-white rounded-xl border border-gray-100 p-5">
        <h3 class="text-sm font-bold text-gray-700 mb-3">Pelaku</h3>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-3 text-sm">
            <div><span class="text-gray-400">User:</span> <span class="font-medium">{{ $log->user_name ?: '— (anonim/sistem)' }}</span></div>
            <div><span class="text-gray-400">Role:</span> <span class="font-medium">{{ $log->user_role ?: '—' }}</span></div>
            <div><span class="text-gray-400">IP:</span> <span class="font-mono text-xs">{{ $log->ip_address ?: '—' }}</span></div>
            <div><span class="text-gray-400">Method:</span> <span class="font-mono text-xs">{{ $log->method ?: '—' }}</span></div>
            <div class="md:col-span-2"><span class="text-gray-400">URL:</span> <span class="font-mono text-xs break-all">{{ $log->url ?: '—' }}</span></div>
            <div class="md:col-span-2"><span class="text-gray-400">User Agent:</span> <span class="text-xs break-all">{{ $log->user_agent ?: '—' }}</span></div>
        </div>
    </div>

    @if($log->subject_type)
    {{-- Subjek --}}
    <div class="bg-white rounded-xl border border-gray-100 p-5">
        <h3 class="text-sm font-bold text-gray-700 mb-3">Subjek</h3>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-3 text-sm">
            <div><span class="text-gray-400">Model:</span> <span class="font-medium">{{ $log->subject_short_name }}</span></div>
            <div><span class="text-gray-400">ID:</span> <span class="font-mono">#{{ $log->subject_id }}</span></div>
            <div class="md:col-span-2 text-xs text-gray-400 font-mono">{{ $log->subject_type }}</div>
        </div>
    </div>
    @endif

    @if($log->old_values || $log->new_values)
    {{-- Perubahan data --}}
    <div class="bg-white rounded-xl border border-gray-100 p-5">
        <h3 class="text-sm font-bold text-gray-700 mb-3">Perubahan Data</h3>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div>
                <p class="text-xs text-gray-400 mb-1.5">Sebelum</p>
                <pre class="bg-red-50 border border-red-100 rounded-lg p-3 text-[11px] overflow-x-auto max-h-96 overflow-y-auto">{{ $log->old_values ? json_encode($log->old_values, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) : '—' }}</pre>
            </div>
            <div>
                <p class="text-xs text-gray-400 mb-1.5">Sesudah</p>
                <pre class="bg-purple-50 border border-purple-100 rounded-lg p-3 text-[11px] overflow-x-auto max-h-96 overflow-y-auto">{{ $log->new_values ? json_encode($log->new_values, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) : '—' }}</pre>
            </div>
        </div>
    </div>
    @endif

    @if($log->metadata)
    {{-- Metadata --}}
    <div class="bg-white rounded-xl border border-gray-100 p-5">
        <h3 class="text-sm font-bold text-gray-700 mb-3">Metadata Tambahan</h3>
        <pre class="bg-gray-50 border border-gray-100 rounded-lg p-3 text-[11px] overflow-x-auto">{{ json_encode($log->metadata, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) }}</pre>
    </div>
    @endif
</div>
@endsection
