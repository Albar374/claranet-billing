@extends('layouts.app')
@section('title', 'Tiket Project')
@section('breadcrumb')
<span class="text-gray-400"><i class="fas fa-diagram-project mr-1"></i> Tiket Project</span>
@endsection

@section('content')
<div class="space-y-4">
    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-xl font-bold text-gray-800">Tiket Project</h1>
            <p class="text-sm text-gray-500">Kelola project & catat pemakaian barang dari stok teknisi.</p>
        </div>
        <a href="{{ route('project-tickets.create') }}"
           class="inline-flex items-center gap-1.5 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700">
            <i class="fas fa-plus"></i> Buat Project
        </a>
    </div>

    @if(session('success'))
    <div class="bg-green-50 border border-green-200 text-green-700 text-sm px-4 py-3 rounded-xl flex items-center gap-2">
        <i class="fas fa-circle-check"></i> {{ session('success') }}
    </div>
    @endif
    @if(session('error'))
    <div class="bg-red-50 border border-red-200 text-red-700 text-sm px-4 py-3 rounded-xl flex items-center gap-2">
        <i class="fas fa-circle-exclamation"></i> {{ session('error') }}
    </div>
    @endif

    {{-- Filter --}}
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm px-4 py-3">
        <form method="GET" action="{{ route('project-tickets.index') }}" class="flex items-center gap-2 flex-wrap">
            <input type="text" name="q" value="{{ request('q') }}" placeholder="Cari no. project, nama, klien, lokasi..." autocomplete="off"
                   class="flex-1 min-w-[180px] px-3 py-1.5 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            <select name="type" class="shrink-0 px-3 py-1.5 border border-gray-300 rounded-lg text-sm bg-white focus:outline-none focus:ring-2 focus:ring-blue-500">
                <option value="">Semua Jenis</option>
                @foreach(['umum' => 'Umum', 'odp' => 'ODP', 'odc' => 'ODC'] as $val => $lbl)
                <option value="{{ $val }}" {{ request('type') === $val ? 'selected' : '' }}>{{ $lbl }}</option>
                @endforeach
            </select>
            <select name="status" class="shrink-0 px-3 py-1.5 border border-gray-300 rounded-lg text-sm bg-white focus:outline-none focus:ring-2 focus:ring-blue-500">
                <option value="">Semua Status</option>
                @foreach(['open' => 'Terbuka', 'in_progress' => 'Dikerjakan', 'done' => 'Selesai', 'cancelled' => 'Dibatalkan'] as $val => $lbl)
                <option value="{{ $val }}" {{ request('status') === $val ? 'selected' : '' }}>{{ $lbl }}</option>
                @endforeach
            </select>
            <select name="per_page" class="shrink-0 px-3 py-1.5 border border-gray-300 rounded-lg text-sm bg-white">
                @foreach([10, 25, 50, 100] as $n)
                <option value="{{ $n }}" {{ (int)request('per_page', 10) === $n ? 'selected' : '' }}>{{ $n }}/hal</option>
                @endforeach
            </select>
            <button class="shrink-0 px-3 py-1.5 rounded-lg bg-blue-600 text-white text-sm">Filter</button>
            @if(request()->hasAny(['q','status','type']))
            <a href="{{ route('project-tickets.index') }}" class="shrink-0 px-3 py-1.5 rounded-lg border border-gray-300 text-sm hover:bg-gray-50">Reset</a>
            @endif
        </form>
    </div>

    {{-- Tabel --}}
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                    <tr>
                        <th class="text-left px-4 py-2">No. Project</th>
                        <th class="text-left px-4 py-2">Nama / Lokasi</th>
                        <th class="text-left px-4 py-2">Jenis</th>
                        <th class="text-left px-4 py-2 hidden md:table-cell">Teknisi</th>
                        <th class="text-left px-4 py-2">Prioritas</th>
                        <th class="text-left px-4 py-2">Status</th>
                        <th class="text-left px-4 py-2 hidden md:table-cell">Target</th>
                        <th class="text-right px-4 py-2 w-20">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($projects as $p)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-2 font-mono text-xs align-top">{{ $p->project_number }}</td>
                        <td class="px-4 py-2 align-top">
                            <div class="font-medium text-gray-800">{{ $p->name }}</div>
                            <div class="text-xs text-gray-400">{{ $p->location ?: '—' }}</div>
                        </td>
                        <td class="px-4 py-2 align-top">
                            <span class="px-2 py-0.5 text-xs rounded {{ $p->type === 'odp' ? 'bg-indigo-100 text-indigo-700' : ($p->type === 'odc' ? 'bg-cyan-100 text-cyan-700' : 'bg-gray-100 text-gray-600') }}">{{ $p->type_label }}</span>
                        </td>
                        <td class="px-4 py-2 align-top hidden md:table-cell text-xs text-gray-600">
                            {{ $p->technicians->pluck('name')->join(', ') ?: '—' }}
                        </td>
                        <td class="px-4 py-2 align-top"><span class="px-2 py-0.5 text-xs rounded {{ $p->priority_color }}">{{ $p->priority_label }}</span></td>
                        <td class="px-4 py-2 align-top"><span class="px-2 py-0.5 text-xs rounded {{ $p->status_color }}">{{ $p->status_label }}</span></td>
                        <td class="px-4 py-2 align-top hidden md:table-cell text-xs text-gray-500">{{ $p->target_date?->format('d M Y') ?: '—' }}</td>
                        <td class="px-4 py-2 text-right align-top">
                            <a href="{{ route('project-tickets.show', $p) }}"
                               class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-medium rounded-lg bg-gray-100 text-gray-700 border border-gray-200 hover:bg-gray-200">
                                <i class="fas fa-eye"></i> Detail
                            </a>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="8" class="text-center py-10 text-gray-400">Belum ada tiket project.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-4">{{ $projects->links() }}</div>
    </div>
</div>
@endsection
