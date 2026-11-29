@extends('layouts.staff-portal')
@section('title', 'Tugas Perawatan — ' . $t->title)
@section('header', 'Tugas Perawatan')

@section('content')
<div class="space-y-4">
    <a href="{{ route('teknisi.maintenance.index') }}" class="inline-flex items-center gap-1 text-sm text-gray-500 hover:text-gray-700"><i class="fas fa-arrow-left"></i> Kembali</a>

    <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4 space-y-1">
        <div class="flex items-center justify-between gap-2">
            <h1 class="text-lg font-bold text-gray-800">{{ $t->title }}</h1>
            @include('features.maintenance.partials.status-badge', ['task' => $t])
        </div>
        <p class="text-sm text-gray-600">{{ $t->assetTypeLabel() }} · <b>{{ $t->asset_label ?: '-' }}</b></p>
        <p class="text-sm {{ $t->isLate() ? 'text-red-600 font-semibold' : 'text-gray-500' }}">Jatuh tempo {{ $t->due_date->format('d/m/Y') }}</p>
        <p class="text-xs text-gray-400">Penanggung jawab: {{ $t->assigneeLabel() }}</p>
        @if($t->status === 'done')
        <p class="text-sm text-green-700 pt-1">Selesai {{ $t->completed_at?->format('d/m/Y H:i') }} oleh {{ $t->completer?->name ?? '-' }}.</p>
        @endif
        @if($t->plan?->notes)<p class="text-sm text-blue-800 bg-blue-50 rounded-lg px-3 py-2 whitespace-pre-line mt-2"><i class="fas fa-circle-info mr-1"></i>{{ $t->plan->notes }}</p>@endif
        @if($t->notes)<p class="text-sm text-gray-600 whitespace-pre-line pt-1">{{ $t->notes }}</p>@endif
    </div>

    @include('features.maintenance.partials.checklist', [
        't' => $t, 'canFill' => $canFill, 'ticketEnabled' => $ticketEnabled,
        'itemRoute' => 'teknisi.maintenance.items.update', 'completeRoute' => 'teknisi.maintenance.complete',
    ])
</div>
@endsection
