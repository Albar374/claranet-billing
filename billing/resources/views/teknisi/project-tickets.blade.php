@extends('layouts.staff-portal', ['portal' => 'teknisi'])
@section('title', 'Tiket Project')
@section('header', 'Tiket Project')

@section('content')
<div class="bg-white rounded-xl border border-slate-200">
    <form method="GET" class="p-4 border-b border-slate-200 flex flex-wrap gap-2 items-center">
        <input type="text" name="q" value="{{ request('q') }}" placeholder="Cari no. project / nama / klien…"
               class="border border-slate-300 rounded-lg px-3 py-1.5 text-sm flex-1 min-w-[160px]">
        <select name="status" class="border border-slate-300 rounded-lg px-3 py-1.5 text-sm">
            <option value="">— Semua Status —</option>
            @foreach(['open' => 'Terbuka', 'in_progress' => 'Dikerjakan', 'done' => 'Selesai', 'cancelled' => 'Dibatalkan'] as $val => $lbl)
                <option value="{{ $val }}" @selected(request('status')===$val)>{{ $lbl }}</option>
            @endforeach
        </select>
        <button class="px-3 py-1.5 rounded-lg bg-emerald-600 text-white text-sm">Filter</button>
        @if(request()->hasAny(['q','status']))
        <a href="{{ route('teknisi.project-tickets.index') }}" class="px-3 py-1.5 rounded-lg border border-slate-300 text-sm hover:bg-slate-50">Reset</a>
        @endif
    </form>
    <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                <tr>
                    <th class="text-left px-4 py-1.5">No. Project</th>
                    <th class="text-left px-4 py-1.5">Nama / Klien</th>
                    <th class="text-left px-4 py-1.5">Status</th>
                    <th class="text-left px-4 py-1.5 hidden md:table-cell">Target</th>
                    <th class="text-right px-4 py-1.5 w-20">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($projects as $p)
                <tr class="hover:bg-slate-50">
                    <td class="px-4 py-1.5 font-mono text-xs align-top">{{ $p->project_number }}</td>
                    <td class="px-4 py-1.5 align-top">
                        <div class="text-slate-800">{{ $p->name }}</div>
                        <div class="text-[11px] text-slate-400">{{ $p->client_name ?: '—' }}@if($p->location) · {{ $p->location }}@endif</div>
                    </td>
                    <td class="px-4 py-1.5 align-top"><span class="px-2 py-0.5 text-xs rounded {{ $p->status_color }}">{{ $p->status_label }}</span></td>
                    <td class="px-4 py-1.5 align-top text-xs text-slate-500 hidden md:table-cell">{{ $p->target_date?->format('d M Y') ?: '—' }}</td>
                    <td class="px-4 py-1.5 text-right align-top">
                        <a href="{{ route('teknisi.project-tickets.show', $p) }}"
                           class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-medium rounded-lg bg-slate-100 text-slate-700 border border-slate-200 hover:bg-slate-200">
                            <i class="fas fa-eye"></i> Detail
                        </a>
                    </td>
                </tr>
                @empty
                <tr><td colspan="5" class="text-center py-8 text-slate-400">Belum ada project untuk Anda.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="p-4">{{ $projects->links() }}</div>
</div>
@endsection
