@extends('layouts.staff-portal')
@section('title', 'Tugas Perawatan')
@section('header', 'Tugas Perawatan')

@section('content')
<div class="space-y-4">
    <div>
        <h1 class="text-xl font-bold text-gray-800">Tugas Perawatan</h1>
        <p class="text-gray-500 text-sm">Perawatan berkala aset yang ditugaskan ke Anda / tim Anda. Isi semua butir checklist lalu tekan <b>Selesaikan</b>.</p>
    </div>

    <div class="grid grid-cols-2 gap-3">
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm px-4 py-3">
            <p class="text-xs text-gray-500">Belum Selesai</p>
            <p class="text-lg font-bold text-blue-600">{{ $open->count() }}</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm px-4 py-3">
            <p class="text-xs text-gray-500">Terlambat</p>
            <p class="text-lg font-bold {{ $overdueCount ? 'text-red-600' : 'text-gray-800' }}">{{ $overdueCount }}</p>
        </div>
    </div>

    <div class="bg-white rounded-xl border border-gray-100 shadow-sm divide-y divide-gray-100">
        @forelse($open as $t)
        <a href="{{ route('teknisi.maintenance.show', $t->id) }}" class="flex items-center justify-between gap-3 px-4 py-3 hover:bg-gray-50">
            <div class="min-w-0">
                <p class="font-medium text-gray-800 truncate">{{ $t->title }}</p>
                <p class="text-xs text-gray-500 truncate">{{ $t->assetTypeLabel() }} · {{ $t->asset_label ?: '-' }}</p>
                <p class="text-xs text-gray-400">{{ (int) $t->items_filled }}/{{ (int) $t->items_total }} butir terisi</p>
            </div>
            <div class="text-right shrink-0">
                @include('features.maintenance.partials.status-badge', ['task' => $t])
                <p class="text-xs mt-1 {{ $t->isLate() ? 'text-red-600 font-semibold' : 'text-gray-500' }}">{{ $t->due_date->format('d/m/Y') }}</p>
            </div>
        </a>
        @empty
        <p class="px-4 py-8 text-center text-sm text-gray-400"><i class="fas fa-circle-check text-green-500 mr-1"></i> Tidak ada tugas perawatan saat ini.</p>
        @endforelse
    </div>

    @if($done->isNotEmpty())
    <div>
        <h2 class="text-sm font-semibold text-gray-600 mb-2">Selesai 30 hari terakhir</h2>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm divide-y divide-gray-100">
            @foreach($done as $t)
            <a href="{{ route('teknisi.maintenance.show', $t->id) }}" class="flex items-center justify-between gap-3 px-4 py-2.5 hover:bg-gray-50">
                <div class="min-w-0">
                    <p class="text-sm text-gray-700 truncate">{{ $t->title }} — {{ $t->asset_label }}</p>
                    <p class="text-xs text-gray-400">{{ $t->completed_at?->format('d/m/Y H:i') }} · {{ $t->completer?->name ?? '-' }}</p>
                </div>
                <span class="text-xs shrink-0"><span class="text-green-700">{{ $t->items_ok }} OK</span>@if($t->items_not_ok) · <span class="text-red-600">{{ $t->items_not_ok }} tidak OK</span>@endif</span>
            </a>
            @endforeach
        </div>
    </div>
    @endif
</div>
@endsection
