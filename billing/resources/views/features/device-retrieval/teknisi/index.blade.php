@extends('layouts.staff-portal')
@section('title', 'Tarik Perangkat')
@section('header', 'Tarik Perangkat')

@section('content')
<div class="space-y-4">
    <div>
        <h1 class="text-xl font-bold text-gray-800">Tarik Perangkat</h1>
        <p class="text-gray-500 text-sm">Tugas penarikan perangkat dari pelanggan berhenti yang ditugaskan ke Anda. Catat hasil tiap perangkat: kembali baik, rusak, hilang, atau pelanggan menolak.</p>
    </div>

    <div class="bg-white rounded-xl border border-gray-100 shadow-sm divide-y divide-gray-100">
        @forelse($open as $t)
        @php $c = $t->dismantle?->customer; @endphp
        <a href="{{ route('teknisi.device-retrieval.show', $t->id) }}" class="flex items-center justify-between gap-3 px-4 py-3 hover:bg-gray-50">
            <div class="min-w-0">
                <p class="font-medium text-gray-800 truncate">{{ $c?->name ?? '-' }}</p>
                <p class="text-xs text-gray-500 truncate">{{ $t->ticket_number }} · {{ $c?->address ?: '-' }}</p>
                <p class="text-xs text-gray-400">
                    @if((int) $t->items_total){{ (int) $t->items_total - (int) $t->items_pending }}/{{ (int) $t->items_total }} perangkat tercatat @else daftar perangkat disiapkan saat dibuka @endif
                </p>
            </div>
            <div class="text-right shrink-0">
                @include('features.device-retrieval.partials.ticket-badge', ['ticket' => $t])
                <p class="text-xs mt-1 text-gray-500">{{ $t->created_at?->format('d/m/Y') }}</p>
            </div>
        </a>
        @empty
        <p class="px-4 py-8 text-center text-sm text-gray-400"><i class="fas fa-circle-check text-green-500 mr-1"></i> Tidak ada tugas tarik perangkat saat ini.</p>
        @endforelse
    </div>

    @if($done->isNotEmpty())
    <div>
        <h2 class="text-sm font-semibold text-gray-600 mb-2">Selesai Terakhir</h2>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm divide-y divide-gray-100">
            @foreach($done as $t)
            <a href="{{ route('teknisi.device-retrieval.show', $t->id) }}" class="flex items-center justify-between gap-3 px-4 py-3 hover:bg-gray-50">
                <div class="min-w-0">
                    <p class="text-sm text-gray-800 truncate">{{ $t->dismantle?->customer?->name ?? '-' }}</p>
                    <p class="text-xs text-gray-500">{{ $t->ticket_number }}</p>
                </div>
                <p class="text-xs text-gray-500 shrink-0">{{ $t->completed_at?->format('d/m/Y') }}</p>
            </a>
            @endforeach
        </div>
    </div>
    @endif
</div>
@endsection
