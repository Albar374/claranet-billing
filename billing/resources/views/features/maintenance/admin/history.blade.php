@extends('layouts.app')
@section('title', 'Riwayat Perawatan — ' . $name)
@section('breadcrumb')
<a href="{{ route('maintenance.index') }}" class="text-gray-400 hover:text-gray-600"><i class="fas fa-calendar-check mr-1"></i> Perawatan Berkala</a>
<span class="text-gray-300 mx-1">/</span><span class="text-gray-600">Riwayat Aset</span>
@endsection

@section('content')
<div class="space-y-5">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Riwayat Perawatan: {{ $name ?: '-' }}</h1>
            <p class="text-gray-500 text-sm mt-1">{{ $typeLabel }} · {{ $plans->count() }} rencana ({{ $plans->where('is_active', true)->count() }} aktif)</p>
        </div>
        @if(\Illuminate\Support\Facades\Route::has('maintenance.history.export') && !auth()->user()?->hidesNominal())
        <a href="{{ route('maintenance.history.export', array_filter(['asset_type' => $type, 'asset_id' => $id, 'asset_label' => $label], fn ($v) => $v !== null && $v !== '')) }}"
           class="inline-flex items-center gap-2 px-4 py-2 bg-green-600 text-white text-sm font-medium rounded-xl hover:bg-green-700"><i class="fas fa-file-excel"></i> Ekspor Excel</a>
        @endif
    </div>

    @include('features.maintenance.admin._nav', ['current' => ''])

    @if($plans->isNotEmpty())
    <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5">
        <h2 class="font-semibold text-gray-800 mb-3">Rencana</h2>
        <div class="flex flex-wrap gap-2">
            @foreach($plans as $p)
            <span class="px-3 py-1.5 text-sm rounded-xl border {{ $p->is_active ? 'border-blue-200 bg-blue-50 text-blue-800' : 'border-gray-200 bg-gray-50 text-gray-500' }}">
                {{ $p->name }} · {{ $p->intervalLabel() }} · berikut {{ $p->next_due_at?->format('d/m/Y') ?? '-' }}
            </span>
            @endforeach
        </div>
    </div>
    @endif

    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                    <tr>
                        <th class="px-4 py-3 text-left">Jatuh Tempo</th>
                        <th class="px-4 py-3 text-left">Tugas</th>
                        <th class="px-4 py-3 text-left">Status</th>
                        <th class="px-4 py-3 text-left">Dikerjakan</th>
                        <th class="px-4 py-3 text-left">Temuan</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($tasks as $t)
                    <tr class="hover:bg-gray-50 align-top">
                        <td class="px-4 py-3">{{ $t->due_date->format('d/m/Y') }}</td>
                        <td class="px-4 py-3"><a href="{{ route('maintenance.tasks.show', $t->id) }}" class="text-blue-600 hover:underline">{{ $t->title }}</a></td>
                        <td class="px-4 py-3">@include('features.maintenance.partials.status-badge', ['task' => $t])</td>
                        <td class="px-4 py-3 text-gray-600 text-xs">{{ $t->completed_at ? $t->completed_at->format('d/m/Y H:i') . ' · ' . ($t->completer?->name ?? '-') : '-' }}</td>
                        <td class="px-4 py-3 text-xs">
                            @foreach($t->items->where('result', 'not_ok') as $it)
                            <p class="text-red-600"><i class="fas fa-xmark mr-1"></i>{{ $it->label }}{{ $it->valueDisplay() ? ' — ' . $it->valueDisplay() : '' }}{{ $it->note ? ' (' . $it->note . ')' : '' }}</p>
                            @endforeach
                            @foreach($t->items->where('require_value', true)->whereNotNull('value')->where('result', 'ok') as $it)
                            <p class="text-gray-500">{{ $it->label }}: {{ $it->valueDisplay() }}</p>
                            @endforeach
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="5" class="px-4 py-6 text-center text-gray-400">Belum ada riwayat perawatan untuk aset ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="px-5 py-3">{{ $tasks->links() }}</div>
    </div>
</div>
@endsection
