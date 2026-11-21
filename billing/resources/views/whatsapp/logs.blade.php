@extends('layouts.app')
@section('title', 'Log WhatsApp')
@section('breadcrumb')
<a href="{{ route('whatsapp.index') }}" class="text-gray-400 hover:text-gray-600">WhatsApp</a>
<span class="mx-2 text-gray-300">/</span>
<span class="text-gray-600">Log Pesan</span>
@endsection

@section('content')
<div class="space-y-5">

    <div>
        <h1 class="text-2xl font-bold text-gray-800">Log Pesan WhatsApp</h1>
        <p class="text-gray-500 text-sm mt-1">Riwayat semua pesan yang dikirim</p>
    </div>

    {{-- Search & filter --}}
    <form method="GET" action="{{ route('whatsapp.logs') }}" class="flex items-center gap-2 flex-wrap">
        <div class="relative flex-1 min-w-48">
            <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-xs pointer-events-none"></i>
            <input type="text" name="search" value="{{ $search }}"
                   placeholder="Cari nama pelanggan / nomor / pesan..."
                   class="w-full pl-8 pr-3 py-2.5 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
        </div>
        <select name="status" class="px-3 py-2.5 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
            <option value="">Semua Status</option>
            <option value="sent"    {{ $status === 'sent'    ? 'selected' : '' }}>Terkirim</option>
            <option value="pending" {{ $status === 'pending' ? 'selected' : '' }}>Pending</option>
            <option value="failed"  {{ $status === 'failed'  ? 'selected' : '' }}>Gagal</option>
        </select>
        <button type="submit" class="px-4 py-2.5 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700 transition-colors">
            <i class="fas fa-search mr-1.5"></i>Cari
        </button>
        @if($search || $status)
        <a href="{{ route('whatsapp.logs') }}" class="px-4 py-2.5 bg-gray-100 text-gray-600 text-sm font-medium rounded-xl hover:bg-gray-200 transition-colors">
            <i class="fas fa-times mr-1.5"></i>Reset
        </a>
        @endif
    </form>

    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead>
                    <tr class="border-b border-gray-100">
                        <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Waktu</th>
                        <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Pelanggan</th>
                        <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Nomor</th>
                        <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Pesan</th>
                        <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Status</th>
                        <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Jenis</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                    @forelse($logs as $log)
                    <tr class="hover:bg-gray-50">
                        <td class="px-5 py-3 text-xs text-gray-500 whitespace-nowrap">{{ $log->created_at->format('d M Y H:i') }}</td>
                        <td class="px-5 py-3 text-sm text-gray-700">{{ $log->customer->name ?? '-' }}</td>
                        <td class="px-5 py-3 text-sm font-mono text-gray-600">{{ $log->phone }}</td>
                        <td class="px-5 py-3 text-sm text-gray-600 max-w-xs">
                            <span class="truncate block max-w-xs" title="{{ $log->message }}">{{ Str::limit($log->message, 80) }}</span>
                        </td>
                        <td class="px-5 py-3">
                            @if($log->status === 'sent')
                            <span class="badge-paid">Terkirim</span>
                            @elseif($log->status === 'pending')
                            <span class="badge-pending">Pending</span>
                            @else
                            <span class="badge-unpaid">Gagal</span>
                            @endif
                        </td>
                        <td class="px-5 py-3">
                            <span class="text-xs px-2 py-1 bg-gray-100 text-gray-600 rounded-full capitalize">{{ $log->type ?? 'manual' }}</span>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="6" class="px-5 py-12 text-center">
                            <i class="fab fa-whatsapp text-gray-300 text-4xl mb-3 block"></i>
                            <p class="text-gray-500 text-sm">Belum ada log pesan</p>
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($logs->hasPages())
        <div class="px-5 py-4 border-t border-gray-100">{{ $logs->links() }}</div>
        @endif
    </div>

</div>
@endsection
