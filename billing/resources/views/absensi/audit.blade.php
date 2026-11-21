@extends('layouts.app')

@section('title', 'Audit Log Absensi')

@section('content')
<div class="space-y-6" x-data="{ meta: null }">

    <div>
        <h1 class="text-2xl font-bold text-gray-800">Audit Log Absensi</h1>
        <p class="text-sm text-gray-500 mt-1">Jejak aktivitas karyawan & admin di modul absensi</p>
    </div>

    <form method="GET" class="bg-white rounded-xl border border-gray-100 shadow-sm p-4 grid grid-cols-2 md:grid-cols-6 gap-3 items-end">
        <div class="col-span-2">
            <label class="block text-xs font-medium text-gray-600 mb-1">Cari</label>
            <input type="text" name="search" value="{{ request('search') }}" placeholder="Aksi / nama pelaku" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
        </div>
        <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Entitas</label>
            <select name="entity" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                <option value="">Semua</option>
                @foreach($entities as $en)<option value="{{ $en }}" @selected(request('entity') === $en)>{{ $en }}</option>@endforeach
            </select>
        </div>
        <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Pelaku</label>
            <select name="actor_type" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                <option value="">Semua</option>
                @foreach(['EMPLOYEE' => 'Karyawan', 'ADMIN' => 'Admin', 'SYSTEM' => 'Sistem'] as $k => $v)<option value="{{ $k }}" @selected(request('actor_type') === $k)>{{ $v }}</option>@endforeach
            </select>
        </div>
        <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Dari</label>
            <input type="date" name="from" value="{{ request('from') }}" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
        </div>
        <div class="flex gap-2">
            <button class="flex-1 px-4 py-2 rounded-lg text-sm text-white" style="background:#1d4ed8"><i class="fas fa-filter"></i></button>
            <a href="{{ route('absensi.audit.index') }}" class="px-3 py-2 rounded-lg text-sm border border-gray-300 text-gray-600"><i class="fas fa-rotate-left"></i></a>
        </div>
    </form>

    <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs text-gray-500 uppercase">
                    <tr>
                        <th class="px-4 py-3 text-left">Waktu</th>
                        <th class="px-4 py-3 text-left">Pelaku</th>
                        <th class="px-4 py-3 text-left">Aksi</th>
                        <th class="px-4 py-3 text-left">Entitas</th>
                        <th class="px-4 py-3 text-left">IP</th>
                        <th class="px-4 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($logs as $log)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-3 whitespace-nowrap text-gray-700">{{ $log->created_at->format('d/m/Y H:i:s') }}</td>
                        <td class="px-4 py-3">
                            <p class="text-gray-800">{{ $log->actor_name ?? '-' }}</p>
                            <span class="text-[11px] {{ $log->actor_type === 'ADMIN' ? 'text-blue-600' : ($log->actor_type === 'EMPLOYEE' ? 'text-green-600' : 'text-gray-400') }}">{{ ['EMPLOYEE' => 'Karyawan', 'ADMIN' => 'Admin', 'SYSTEM' => 'Sistem'][$log->actor_type] ?? $log->actor_type }}</span>
                        </td>
                        <td class="px-4 py-3"><span class="px-2 py-0.5 rounded text-xs font-mono {{ str_contains($log->action, 'FAKE') || str_contains($log->action, 'MISMATCH') || str_contains($log->action, 'DELETE') ? 'bg-red-50 text-red-700' : 'bg-gray-100 text-gray-700' }}">{{ $log->action }}</span></td>
                        <td class="px-4 py-3 text-gray-600">{{ $log->entity }}@if($log->entity_id) <span class="text-gray-400">#{{ $log->entity_id }}</span>@endif</td>
                        <td class="px-4 py-3 text-xs text-gray-400">{{ $log->ip_address }}</td>
                        <td class="px-4 py-3 text-right">@if($log->metadata)<button type="button" @click='meta = @json($log->metadata)' class="p-1.5 text-gray-400 hover:text-blue-600 rounded-lg hover:bg-blue-50"><i class="fas fa-eye text-xs"></i></button>@endif</td>
                    </tr>
                    @empty
                    <tr><td colspan="6" class="px-4 py-10 text-center text-gray-400">Belum ada aktivitas.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($logs->hasPages())<div class="px-4 py-3 border-t border-gray-100">{{ $logs->links() }}</div>@endif
    </div>

    <div x-show="meta" x-cloak class="fixed inset-0 z-[9999] flex items-center justify-center p-4" style="background:rgba(0,0,0,.4)" @click.self="meta=null">
        <div class="bg-white rounded-2xl shadow-xl w-full max-w-lg p-6">
            <div class="flex items-center justify-between mb-3">
                <h3 class="text-lg font-bold text-gray-800">Detail</h3>
                <button @click="meta=null" class="p-1.5 text-gray-400 hover:text-gray-600"><i class="fas fa-xmark"></i></button>
            </div>
            <pre class="text-xs bg-gray-50 rounded-lg p-3 overflow-x-auto text-gray-600" x-text="JSON.stringify(meta, null, 2)"></pre>
        </div>
    </div>
</div>
@endsection
