@extends('portal.layout')
@section('title', 'Tiket')

@section('content')
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5">
    <div class="flex items-center justify-between mb-5">
        <h2 class="text-base font-bold text-gray-800 flex items-center gap-2">
            <i class="fas fa-ticket-alt text-red-500"></i> Tiket Saya
        </h2>
        <div class="flex items-center gap-2">
            <form method="GET" class="flex items-center gap-2">
                <select name="status" onchange="this.form.submit()"
                        class="px-3 py-1.5 border border-gray-200 rounded-xl text-xs text-gray-700 focus:outline-none focus:ring-2 bg-white">
                    <option value="">Semua</option>
                    <option value="open"   {{ request('status') === 'open'   ? 'selected' : '' }}>Aktif</option>
                    <option value="closed" {{ request('status') === 'closed' ? 'selected' : '' }}>Selesai</option>
                </select>
            </form>
            <a href="{{ route('pelanggan.tickets.create') }}"
               class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-red-500 text-white text-xs font-semibold rounded-xl hover:bg-red-600 transition-colors">
                <i class="fas fa-plus text-xs"></i> Buat Tiket
            </a>
        </div>
    </div>

    @forelse($tickets as $ticket)
    @php
        $isOpen = is_null($ticket->closed_at);
        $tc = [
            'open'        => ['bg'=>'bg-yellow-100','text'=>'text-yellow-700','label'=>'Terbuka'],
            'on_progress' => ['bg'=>'bg-blue-100','text'=>'text-blue-700','label'=>'Dalam Proses'],
            'closed'      => ['bg'=>'bg-purple-100','text'=>'text-purple-700','label'=>'Selesai'],
        ];
        $s = $tc[$ticket->status] ?? ['bg'=>'bg-gray-100','text'=>'text-gray-600','label'=>ucfirst($ticket->status)];
        if (!$isOpen) $s = ['bg'=>'bg-purple-100','text'=>'text-purple-700','label'=>'Selesai'];
    @endphp
    <a href="{{ route('pelanggan.tickets.show', $ticket->id) }}"
       class="block border border-gray-100 rounded-xl p-4 mb-3 hover:border-purple-200 hover:bg-gray-50 transition-colors">
        <div class="flex items-start gap-3">
            <div class="w-9 h-9 {{ $isOpen ? 'bg-red-100' : 'bg-purple-100' }} rounded-xl flex items-center justify-center shrink-0 mt-0.5">
                <i class="fas fa-exclamation-triangle {{ $isOpen ? 'text-red-500' : 'text-purple-500' }} text-sm"></i>
            </div>
            <div class="flex-1 min-w-0">
                <div class="flex items-center justify-between gap-2 flex-wrap">
                    <p class="font-semibold text-gray-800 text-sm">{{ $ticket->title }}</p>
                    <span class="text-xs px-2 py-0.5 rounded-full font-semibold {{ $s['bg'] }} {{ $s['text'] }} shrink-0">
                        {{ $s['label'] }}
                    </span>
                </div>
                <p class="text-xs text-gray-400 mt-1">{{ $ticket->ticket_number }}</p>
                @if($ticket->description)
                <p class="text-xs text-gray-500 mt-1 line-clamp-2">{{ $ticket->description }}</p>
                @endif
                <div class="flex items-center gap-3 mt-2 text-xs text-gray-400 flex-wrap">
                    <span><i class="fas fa-calendar mr-1"></i>{{ $ticket->created_at->isoFormat('D MMM YYYY') }}</span>
                    @if(!$isOpen && $ticket->closed_at)
                    <span class="text-purple-600"><i class="fas fa-check mr-1"></i>Selesai {{ $ticket->closed_at->isoFormat('D MMM YYYY') }}</span>
                    @endif
                    <span class="ml-auto text-purple-500 font-medium"><i class="fas fa-chevron-right text-xs"></i></span>
                </div>
            </div>
        </div>
    </a>
    @empty
    <div class="text-center py-10">
        <i class="fas fa-ticket-alt text-gray-200 text-4xl mb-3 block"></i>
        <p class="text-gray-400 text-sm mb-4">Tidak ada tiket ditemukan.</p>
        <a href="{{ route('pelanggan.tickets.create') }}"
           class="inline-flex items-center gap-2 px-4 py-2 bg-red-500 text-white text-sm font-semibold rounded-xl hover:bg-red-600 transition-colors">
            <i class="fas fa-plus text-xs"></i> Buat Tiket Sekarang
        </a>
    </div>
    @endforelse

    @if($tickets->hasPages())
    <div class="mt-4">{{ $tickets->links() }}</div>
    @endif
</div>
@endsection
