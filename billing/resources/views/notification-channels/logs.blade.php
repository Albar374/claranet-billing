@extends('layouts.app')
@section('title', 'Log Notifikasi Grup')
@section('breadcrumb')
<span class="text-gray-400">Pengaturan</span>
<i class="fas fa-chevron-right text-gray-300 text-xs"></i>
<a href="{{ route('notification-channels.index') }}" class="text-gray-400 hover:text-gray-600">Notifikasi Grup</a>
<i class="fas fa-chevron-right text-gray-300 text-xs"></i>
<span class="text-gray-600">Log</span>
@endsection

@php
    $isTg = $channel->type === 'telegram';
    try { $target = $channel->targetLabel(); } catch (\Throwable $e) { $target = '-'; }
    $statusColor = ['sent' => 'bg-green-100 text-green-700', 'failed' => 'bg-red-100 text-red-700', 'skipped' => 'bg-gray-100 text-gray-600'];
    $statusLabel = ['sent' => 'Terkirim', 'failed' => 'Gagal', 'skipped' => 'Dilewati'];
    $current = request('status');
@endphp

@section('content')
<div class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-3">
            <div class="w-11 h-11 rounded-xl flex items-center justify-center {{ $isTg ? 'bg-sky-100 text-sky-600' : 'bg-green-100 text-green-600' }}">
                <i class="fab {{ $isTg ? 'fa-telegram' : 'fa-whatsapp' }} text-xl"></i>
            </div>
            <div>
                <h1 class="text-2xl font-bold text-gray-800">Log: {{ $channel->name }}</h1>
                <p class="text-gray-500 text-sm">{{ $target }} · {{ $channel->is_active ? 'Aktif' : 'Nonaktif' }}</p>
            </div>
        </div>
        <a href="{{ route('notification-channels.index') }}" class="inline-flex items-center gap-2 px-4 py-2 rounded-xl border border-gray-200 text-sm text-gray-700 hover:bg-gray-50">
            <i class="fas fa-arrow-left"></i> Kembali
        </a>
    </div>

    <div class="flex flex-wrap gap-2 text-sm">
        @foreach(['' => 'Semua', 'sent' => 'Terkirim', 'failed' => 'Gagal', 'skipped' => 'Dilewati'] as $k => $lbl)
        <a href="{{ route('notification-channels.logs', array_filter(['channel' => $channel->id, 'status' => $k ?: null])) }}"
           class="px-3 py-1.5 rounded-lg border {{ (string) $current === (string) $k ? 'bg-blue-600 border-blue-600 text-white' : 'bg-white border-gray-200 text-gray-600 hover:bg-gray-50' }}">{{ $lbl }}</a>
        @endforeach
    </div>

    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 border-b border-gray-100">
                    <tr>
                        <th class="px-4 py-3 text-left text-xs text-gray-500 font-medium whitespace-nowrap">Waktu</th>
                        <th class="px-4 py-3 text-left text-xs text-gray-500 font-medium">Event</th>
                        <th class="px-4 py-3 text-left text-xs text-gray-500 font-medium">Status</th>
                        <th class="px-4 py-3 text-left text-xs text-gray-500 font-medium">Pesan</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                    @forelse($logs as $log)
                    <tr class="align-top hover:bg-gray-50">
                        <td class="px-4 py-3 text-gray-600 whitespace-nowrap">
                            {{ optional($log->created_at)->format('d/m/Y H:i:s') }}
                            <div class="text-xs text-gray-400">{{ optional($log->created_at)->diffForHumans() }}</div>
                        </td>
                        <td class="px-4 py-3">
                            <div class="text-gray-700">{{ $catalog[$log->event]['label'] ?? $log->event }}</div>
                            <div class="text-xs text-gray-400 font-mono">{{ $log->event }}@if($log->subject_id) · #{{ $log->subject_id }}@endif</div>
                        </td>
                        <td class="px-4 py-3">
                            <span class="text-xs px-2 py-0.5 rounded-full font-medium {{ $statusColor[$log->status] ?? 'bg-gray-100 text-gray-600' }}">{{ $statusLabel[$log->status] ?? $log->status }}</span>
                        </td>
                        <td class="px-4 py-3 max-w-xl">
                            <details>
                                <summary class="cursor-pointer text-gray-700 truncate">{{ \Illuminate\Support\Str::limit(strip_tags((string) $log->message), 90) ?: '-' }}</summary>
                                <pre class="mt-2 whitespace-pre-wrap break-words text-xs bg-gray-50 border border-gray-100 rounded-lg p-2 text-gray-700">{{ strip_tags((string) $log->message) }}</pre>
                            </details>
                            @if($log->error)
                            <div class="mt-1 text-xs text-red-600 break-words"><i class="fas fa-triangle-exclamation mr-1"></i>{{ $log->error }}</div>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="4" class="px-4 py-10 text-center text-gray-400">Belum ada log pengiriman.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($logs->hasPages())
        <div class="px-4 py-3 border-t border-gray-100">{{ $logs->links() }}</div>
        @endif
    </div>
</div>
@endsection
