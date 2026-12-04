@extends('layouts.app')
@section('title', 'Rencana Perawatan')
@section('breadcrumb')
<a href="{{ route('maintenance.index') }}" class="text-gray-400 hover:text-gray-600"><i class="fas fa-calendar-check mr-1"></i> Perawatan Berkala</a>
<span class="text-gray-300 mx-1">/</span><span class="text-gray-600">Rencana</span>
@endsection

@use('App\Support\Features\Maintenance\Maintenance')
@section('content')
@php $inp = 'px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500'; @endphp
<div class="space-y-5">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Rencana Perawatan</h1>
            <p class="text-gray-500 text-sm mt-1">Satu rencana = satu aset + interval + checklist + penanggung jawab.</p>
        </div>
        @if($canManage)
        <div class="flex flex-wrap items-center gap-2">
            @if(\Illuminate\Support\Facades\Route::has('settings.import'))
            <a href="{{ route('settings.import') }}#form-imp-rencana-perawatan" title="Impor / ekspor rencana perawatan (Excel) di Pengaturan › Import Data"
               class="inline-flex items-center gap-2 px-4 py-2 border border-gray-200 bg-white text-gray-700 text-sm font-medium rounded-xl hover:bg-gray-50"><i class="fas fa-file-import"></i> Impor</a>
            @endif
            <a href="{{ route('maintenance.plans.create') }}" class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700"><i class="fas fa-plus"></i> Rencana Baru</a>
        </div>
        @endif
    </div>

    @include('features.maintenance.admin._nav', ['current' => 'plans'])

    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <form method="GET" class="px-5 py-3 border-b border-gray-100 flex flex-wrap items-end gap-2">
            <input type="text" name="search" value="{{ request('search') }}" placeholder="Cari nama rencana / aset..." class="{{ $inp }} flex-1 min-w-[180px]">
            <select name="asset_type" class="{{ $inp }} bg-white">
                <option value="">Semua tipe aset</option>
                @foreach(Maintenance::ASSET_TYPES as $k => $v)
                <option value="{{ $k }}" @selected($type === $k)>{{ $v }}</option>
                @endforeach
            </select>
            <select name="active" class="{{ $inp }} bg-white">
                <option value="">Aktif &amp; nonaktif</option>
                <option value="1" @selected($active === '1')>Aktif</option>
                <option value="0" @selected($active === '0')>Nonaktif</option>
            </select>
            <button type="submit" class="px-3 py-2 bg-gray-800 text-white text-sm rounded-lg hover:bg-gray-700"><i class="fas fa-filter"></i></button>
        </form>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                    <tr>
                        <th class="px-4 py-3 text-left">Rencana</th>
                        <th class="px-4 py-3 text-left">Aset</th>
                        <th class="px-4 py-3 text-left">Interval</th>
                        <th class="px-4 py-3 text-left">Penanggung Jawab</th>
                        <th class="px-4 py-3 text-center">Checklist</th>
                        <th class="px-4 py-3 text-left">Jatuh Tempo Berikut</th>
                        <th class="px-4 py-3 text-left">Terakhir</th>
                        <th class="px-4 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($plans as $p)
                    <tr class="hover:bg-gray-50 {{ $p->is_active ? '' : 'opacity-60' }}">
                        <td class="px-4 py-3">
                            <p class="font-medium text-gray-800">{{ $p->name }}</p>
                            @unless($p->is_active)<span class="text-xs text-gray-500">Nonaktif</span>@endunless
                        </td>
                        <td class="px-4 py-3">
                            <span class="text-xs px-2 py-0.5 bg-gray-100 rounded-full text-gray-600">{{ $p->assetTypeLabel() }}</span>
                            <a href="{{ route('maintenance.history', ['asset_type' => $p->asset_type, 'asset_id' => $p->asset_id, 'asset_label' => $p->asset_label]) }}" class="text-blue-600 hover:underline ml-1">{{ $p->asset_label ?: '-' }}</a>
                        </td>
                        <td class="px-4 py-3 text-gray-600">{{ $p->intervalLabel() }}</td>
                        <td class="px-4 py-3 text-gray-600">{{ $p->assigneeLabel() }}</td>
                        <td class="px-4 py-3 text-center">{{ count($p->checklistItems()) }}</td>
                        <td class="px-4 py-3 {{ $p->next_due_at && $p->next_due_at->lt(now()->startOfDay()) ? 'text-red-600 font-semibold' : 'text-gray-700' }}">{{ $p->next_due_at?->format('d/m/Y') ?? '-' }}</td>
                        <td class="px-4 py-3 text-gray-500">{{ $p->last_done_at?->format('d/m/Y') ?? '-' }} <span class="text-xs">({{ $p->done_count }}×)</span></td>
                        <td class="px-4 py-3 text-right whitespace-nowrap">
                            @if($canManage)
                            @if($p->is_active)
                            <form method="POST" action="{{ route('maintenance.plans.generate.store', $p->id) }}" class="inline">
                                @csrf
                                <button type="submit" class="px-2 py-1 text-xs text-green-700 hover:bg-green-50 rounded" title="Buat tugas sekarang"><i class="fas fa-play"></i> Tugas</button>
                            </form>
                            @endif
                            <a href="{{ route('maintenance.plans.edit', $p->id) }}" class="px-2 py-1 text-xs text-blue-700 hover:bg-blue-50 rounded"><i class="fas fa-pen"></i></a>
                            <form method="POST" action="{{ route('maintenance.plans.destroy', $p->id) }}" class="inline">
                                @csrf @method('DELETE')
                                <button type="submit" data-confirm="Hapus rencana {{ $p->name }}? Bila sudah ada riwayat, rencana hanya dinonaktifkan." class="px-2 py-1 text-xs text-red-600 hover:bg-red-50 rounded"><i class="fas fa-trash"></i></button>
                            </form>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="8" class="px-4 py-6 text-center text-gray-400">Belum ada rencana perawatan.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="px-5 py-3">{{ $plans->links() }}</div>
    </div>
</div>
@endsection
