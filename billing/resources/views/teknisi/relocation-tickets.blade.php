@extends('layouts.staff-portal')
@section('title', 'Tiket Relokasi')

@section('content')
<div class="space-y-5">

    <div>
        <h1 class="text-xl font-bold text-gray-800">Tiket Relokasi</h1>
        <p class="text-gray-500 text-sm mt-0.5">Daftar tiket relokasi yang ditugaskan kepada Anda</p>
    </div>

    @if(session('success'))
    <div class="bg-green-50 border border-green-200 text-green-700 px-4 py-3 rounded-xl text-sm flex items-center gap-2">
        <i class="fas fa-check-circle"></i> {{ session('success') }}
    </div>
    @endif

    {{-- Filter --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100 px-4 py-3">
        <form method="GET" class="flex flex-wrap gap-3">
            <div class="relative flex-1 min-w-[180px]">
                <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-xs"></i>
                <input type="text" name="search" value="{{ request('search') }}"
                       placeholder="Cari tiket / pelanggan..."
                       class="w-full pl-8 pr-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-purple-500">
            </div>
            <button type="submit" class="px-4 py-2 bg-gray-100 text-gray-700 text-sm rounded-lg hover:bg-gray-200">
                <i class="fas fa-filter mr-1"></i> Filter
            </button>
            @if(request('search'))
            <a href="{{ route('teknisi.tickets.relocation') }}" class="text-sm text-gray-500 hover:text-gray-700 self-center">Reset</a>
            @endif
        </form>
    </div>

    {{-- List --}}
    <div class="space-y-3">
        @forelse($tickets as $ticket)
        @php
            $colors = ['pending'=>'yellow','in_progress'=>'blue','done'=>'green','cancelled'=>'gray'];
            $color  = $colors[$ticket->status] ?? 'gray';
        @endphp
        <a href="{{ route('teknisi.tickets.relocation.show', $ticket) }}"
           class="block bg-white rounded-xl shadow-sm border border-gray-100 p-4 hover:border-purple-200 hover:shadow-md transition-all">
            <div class="flex items-start gap-3">
                <div class="w-10 h-10 rounded-full bg-purple-100 flex items-center justify-center flex-shrink-0">
                    <i class="fas fa-map-location-dot text-purple-500 text-sm"></i>
                </div>
                <div class="flex-1 min-w-0">
                    <div class="flex items-center gap-2 flex-wrap">
                        <span class="font-mono text-xs font-semibold text-purple-600">{{ $ticket->ticket_number }}</span>
                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-{{ $color }}-100 text-{{ $color }}-700">
                            {{ $ticket->status_label }}
                        </span>
                        @if($ticket->move_olt)
                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs font-medium bg-orange-100 text-orange-700">
                            <i class="fas fa-network-wired text-[10px]"></i> Pindah OLT
                        </span>
                        @endif
                    </div>
                    <p class="font-semibold text-gray-800 mt-1">{{ $ticket->customer->name ?? '—' }}</p>
                    <p class="text-xs text-gray-500 mt-0.5">
                        <i class="fas fa-map-marker-alt mr-1 text-red-400"></i>
                        {{ Str::limit($ticket->old_address, 60) }}
                    </p>
                    <p class="text-xs text-gray-400 mt-1">{{ $ticket->created_at->format('d M Y') }}</p>
                </div>
                <i class="fas fa-chevron-right text-gray-300 self-center"></i>
            </div>
        </a>
        @empty
        <div class="bg-white rounded-xl border border-gray-100 p-12 text-center text-gray-400">
            <i class="fas fa-map-location-dot text-3xl mb-3 block"></i>
            <p class="text-sm">Tidak ada tiket relokasi aktif</p>
        </div>
        @endforelse
    </div>

    @if($tickets->hasPages())
    <div>{{ $tickets->links() }}</div>
    @endif

</div>
@endsection
