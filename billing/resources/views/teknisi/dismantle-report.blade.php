@extends('layouts.staff-portal', ['portal' => 'teknisi'])
@section('title', 'Laporan Tiket Dismantle')
@section('header', 'Laporan Tiket Dismantle Saya')

@section('content')
<div class="space-y-5">

    <div>
        <a href="{{ route('teknisi.tickets.dismantle') }}"
           class="inline-flex items-center gap-1.5 text-sm text-slate-500 hover:text-slate-700 transition-colors">
            <i class="fas fa-arrow-left text-xs"></i> Kembali ke Tiket Dismantle
        </a>
    </div>

    {{-- Stats --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
        @foreach([
            ['label'=>'Total Tiket',   'val'=>$stats['total'],       'color'=>'slate',  'icon'=>'fa-ticket'],
            ['label'=>'Sedang Aktif',  'val'=>$stats['in_progress'], 'color'=>'blue',   'icon'=>'fa-spinner'],
            ['label'=>'Selesai',       'val'=>$stats['done'],        'color'=>'green',  'icon'=>'fa-check-circle'],
            ['label'=>'Dibatalkan',    'val'=>$stats['cancelled'],   'color'=>'red',    'icon'=>'fa-ban'],
        ] as $s)
        <div class="bg-white rounded-xl border border-slate-200 p-4 shadow-sm">
            <div class="flex items-center gap-3">
                <div class="w-9 h-9 rounded-lg bg-{{ $s['color'] }}-100 text-{{ $s['color'] }}-600 flex items-center justify-center flex-shrink-0">
                    <i class="fas {{ $s['icon'] }} text-sm"></i>
                </div>
                <div>
                    <p class="text-xs text-slate-500">{{ $s['label'] }}</p>
                    <p class="text-2xl font-bold text-{{ $s['color'] }}-600">{{ $s['val'] }}</p>
                </div>
            </div>
        </div>
        @endforeach
    </div>

    {{-- Chart --}}
    <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-5">
        <h3 class="font-semibold text-slate-800 mb-4 flex items-center gap-2">
            <i class="fas fa-chart-line text-blue-500"></i> Tren 6 Bulan Terakhir
        </h3>
        <canvas id="myDismantleChart" height="200"></canvas>
    </div>

    {{-- Ticket History --}}
    @if($myTickets->count())
    <div class="bg-white rounded-xl border border-slate-200 overflow-hidden">
        <div class="px-5 py-3 border-b border-slate-200">
            <h3 class="font-semibold text-slate-800 flex items-center gap-2">
                <i class="fas fa-list text-slate-400"></i> Daftar Tiket (50 Terakhir)
            </h3>
        </div>
        <div class="divide-y divide-slate-100">
            @foreach($myTickets as $ticket)
            @php
                $cust = $ticket->dismantle?->customer;
                $sColors = [
                    'in_progress'    => 'bg-blue-100 text-blue-700',
                    'taking'         => 'bg-indigo-100 text-indigo-700',
                    'pending_return' => 'bg-orange-100 text-orange-700',
                    'done'           => 'bg-green-100 text-green-700',
                    'cancelled'      => 'bg-gray-100 text-gray-500',
                ];
                $sc = $sColors[$ticket->status] ?? 'bg-gray-100 text-gray-500';
            @endphp
            <div class="px-5 py-3 flex items-center justify-between gap-4">
                <div class="flex-1 min-w-0">
                    <div class="flex items-center gap-2 flex-wrap">
                        <span class="font-mono text-xs text-indigo-600 font-semibold">{{ $ticket->ticket_number }}</span>
                        <span class="inline-flex items-center px-2 py-0.5 text-xs rounded-full font-medium {{ $sc }}">
                            {{ $ticket->status_label }}
                        </span>
                        @if($ticket->pickup_action)
                        <span class="text-xs {{ $ticket->pickup_action === 'stok_saya' ? 'text-purple-600' : 'text-orange-600' }}">
                            · {{ $ticket->pickup_action === 'stok_saya' ? 'Stok Saya' : 'Kembali Gudang' }}
                        </span>
                        @endif
                    </div>
                    <p class="font-medium text-slate-700 mt-0.5 truncate">{{ $cust?->name ?? '—' }}</p>
                    @if($cust?->address)
                    <p class="text-xs text-slate-400 truncate">{{ Str::limit($cust->address, 60) }}</p>
                    @endif
                </div>
                <div class="text-right flex-shrink-0">
                    <p class="text-xs text-slate-400">{{ $ticket->created_at->format('d M Y') }}</p>
                    @if($ticket->completed_at)
                    <p class="text-xs text-green-600">Selesai {{ $ticket->completed_at->format('d M Y') }}</p>
                    @endif
                </div>
            </div>
            @endforeach
        </div>
    </div>
    @endif

</div>
@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<script>
new Chart(document.getElementById('myDismantleChart').getContext('2d'), {
    type: 'bar',
    data: {
        labels: @json($chart['labels']),
        datasets: [
            {
                label: 'Dibuat',
                data: @json($chart['created']),
                backgroundColor: 'rgba(99,102,241,0.7)',
                borderRadius: 4,
            },
            {
                label: 'Selesai',
                data: @json($chart['done']),
                backgroundColor: 'rgba(34,197,94,0.7)',
                borderRadius: 4,
            }
        ]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: { legend: { position: 'top' } },
        scales: { y: { beginAtZero: true, ticks: { stepSize: 1 } } }
    }
});
</script>
@endpush
@endsection
