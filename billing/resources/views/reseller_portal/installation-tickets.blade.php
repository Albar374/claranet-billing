@extends('layouts.reseller-portal')
@section('title', 'Tiket Pemasangan')
@section('header', 'Tiket Pemasangan')

@section('content')
<div class="space-y-5">

    <div class="flex items-center justify-between flex-wrap gap-3">
        <form method="GET" class="flex items-center gap-2 flex-wrap">
            <div class="relative">
                <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-xs"></i>
                <input type="text" name="search" value="{{ request('search') }}" placeholder="No. tiket / nama pelanggan..."
                       class="pl-8 pr-4 py-2 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-400 bg-white w-60">
            </div>
            <select name="status" onchange="this.form.submit()" class="px-3 py-2 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-400 bg-white">
                <option value="">Semua Status</option>
                <option value="open" @selected(request('status')==='open')>Open</option>
                <option value="in_progress" @selected(request('status')==='in_progress')>In Progress</option>
                <option value="resolved" @selected(request('status')==='resolved')>Selesai</option>
                <option value="closed" @selected(request('status')==='closed')>Ditutup</option>
            </select>
        </form>
    </div>

    @if(session('success'))<div class="px-4 py-2.5 bg-green-50 border border-green-200 text-green-700 text-sm rounded-xl">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="px-4 py-2.5 bg-red-50 border border-red-200 text-red-700 text-sm rounded-xl">{{ session('error') }}</div>@endif

    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead>
                    <tr class="border-b border-gray-100 bg-gray-50">
                        <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase">No. Tiket</th>
                        <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Calon Pelanggan</th>
                        <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Paket</th>
                        <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Teknisi</th>
                        <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Status</th>
                        <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Prioritas</th>
                        <th class="px-5 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                    @forelse($tickets as $ticket)
                    @php
                        $stCls = match($ticket->status) {
                            'open'       => 'bg-blue-100 text-blue-700',
                            'in_progress'=> 'bg-amber-100 text-amber-700',
                            'resolved'   => 'bg-green-100 text-green-700',
                            'closed'     => 'bg-gray-100 text-gray-600',
                            default      => 'bg-gray-100 text-gray-600'
                        };
                        $stLabel = match($ticket->status) {
                            'open'       => 'Open',
                            'in_progress'=> 'In Progress',
                            'resolved'   => 'Selesai',
                            'closed'     => 'Ditutup',
                            default      => ucfirst($ticket->status)
                        };
                        $prCls = match($ticket->priority) {
                            'high','critical' => 'bg-red-100 text-red-700',
                            'medium'          => 'bg-amber-100 text-amber-700',
                            default           => 'bg-gray-100 text-gray-500',
                        };
                    @endphp
                    <tr class="hover:bg-gray-50">
                        <td class="px-5 py-3 text-sm font-mono font-medium text-purple-700">{{ $ticket->ticket_number }}</td>
                        <td class="px-5 py-3">
                            <p class="text-sm font-medium text-gray-800">{{ $ticket->prospect?->name ?? 'N/A' }}</p>
                            <p class="text-xs text-gray-400">{{ $ticket->title }}</p>
                        </td>
                        <td class="px-5 py-3 text-sm text-gray-600">{{ $ticket->prospect?->package?->name ?? '-' }}</td>
                        <td class="px-5 py-3">
                            <div class="flex flex-wrap gap-1">
                                @foreach($ticket->technicians->take(2) as $tek)
                                <span class="inline-flex items-center px-2 py-0.5 rounded-lg text-xs bg-gray-100 text-gray-700">{{ $tek->name }}</span>
                                @endforeach
                                @if($ticket->technicians->count() > 2)
                                <span class="inline-flex items-center px-2 py-0.5 rounded-lg text-xs bg-gray-100 text-gray-500">+{{ $ticket->technicians->count()-2 }}</span>
                                @endif
                                @if($ticket->technicians->isEmpty())
                                <span class="text-xs text-gray-300">—</span>
                                @endif
                            </div>
                        </td>
                        <td class="px-5 py-3">
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium {{ $stCls }}">{{ $stLabel }}</span>
                        </td>
                        <td class="px-5 py-3">
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium {{ $prCls }}">{{ ucfirst($ticket->priority) }}</span>
                        </td>
                        <td class="px-5 py-3">
                            <div class="flex gap-1.5">
                                <a href="{{ route('reseller.installation.show', $ticket) }}" class="px-3 py-1.5 text-xs bg-purple-50 text-purple-700 font-medium rounded-lg hover:bg-purple-100 transition-colors">
                                    <i class="fas fa-eye mr-1"></i> Detail
                                </a>
                                @if($ticket->closed_at || ($ticket->prospect && $ticket->prospect->status === 'activated'))
                                <a href="{{ route('reseller.installation.berita-acara-pdf', $ticket) }}"
                                   target="_blank"
                                   title="Download Berita Acara Pemasangan (PDF)"
                                   class="px-3 py-1.5 text-xs bg-red-50 text-red-700 font-medium rounded-lg hover:bg-red-100 transition-colors">
                                    <i class="fas fa-file-pdf"></i>
                                </a>
                                @endif
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="7" class="px-5 py-12 text-center text-gray-400 text-sm">
                        <i class="fas fa-clipboard-list text-3xl text-gray-200 mb-3 block"></i>
                        Belum ada tiket pemasangan.
                    </td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($tickets->hasPages())
        <div class="px-5 py-3 border-t border-gray-100">{{ $tickets->links() }}</div>
        @endif
    </div>

</div>
@endsection
