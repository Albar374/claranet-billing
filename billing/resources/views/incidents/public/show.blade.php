@extends('incidents.public._layout')
@section('title', $incident->title)

@section('content')
    <a href="{{ route('status.public') }}" class="text-sm text-gray-500 hover:text-gray-700"><i class="fas fa-arrow-left mr-1"></i> Semua status</a>

    <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-5">
        <div class="flex flex-wrap items-center gap-2">
            <span class="text-xs font-semibold px-2 py-0.5 rounded-full {{ $incident->severityBadge() }}">{{ $incident->severityLabel() }}</span>
            <span class="text-xs font-semibold px-2 py-0.5 rounded-full {{ $incident->statusBadge() }}">{{ $incident->statusLabel() }}</span>
        </div>
        <h1 class="text-xl font-bold text-gray-800 mt-2">{{ $incident->title }}</h1>
        <div class="grid grid-cols-2 gap-3 mt-4 text-sm">
            <div><p class="text-xs text-gray-400">Area terdampak</p><p class="text-gray-700">{{ $incident->areaSummary(10) }}</p></div>
            <div><p class="text-xs text-gray-400">Durasi</p><p class="text-gray-700">{{ $duration }}</p></div>
            <div><p class="text-xs text-gray-400">Mulai</p><p class="text-gray-700">{{ ($incident->started_at ?? $incident->created_at)?->isoFormat('D MMM YYYY, HH:mm') }}</p></div>
            <div><p class="text-xs text-gray-400">{{ $incident->resolved_at ? 'Selesai' : 'Estimasi selesai' }}</p>
                <p class="text-gray-700">{{ ($incident->resolved_at ?? $incident->eta_at)?->isoFormat('D MMM YYYY, HH:mm') ?? 'Sedang dihitung' }}</p></div>
        </div>
    </div>

    <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-5">
        <h2 class="font-semibold text-gray-800 mb-4">Perkembangan</h2>
        <ol class="relative border-l-2 border-gray-100 ml-2 space-y-5">
            @forelse($incident->updates as $u)
            <li class="ml-5">
                <span class="absolute -left-[9px] w-4 h-4 rounded-full border-2 border-white {{ $u->status === 'resolved' ? 'bg-green-500' : 'bg-orange-400' }}"></span>
                <p class="text-sm font-semibold text-gray-800">{{ $u->statusLabel() }}</p>
                @if($u->message)<p class="text-sm text-gray-600 mt-0.5 whitespace-pre-line">{{ $u->message }}</p>@endif
                <p class="text-xs text-gray-400 mt-1">{{ $u->created_at?->isoFormat('D MMM YYYY, HH:mm') }}</p>
            </li>
            @empty
            <li class="ml-5 text-sm text-gray-400">Belum ada pembaruan.</li>
            @endforelse
        </ol>
    </div>
@endsection
