@extends('layouts.app')
@section('title', 'Laporan Tiket Dismantle')
@section('breadcrumb')
<span class="text-gray-400">
    <a href="{{ route('customer-dismantles.tickets') }}" class="hover:text-gray-600">
        <i class="fas fa-truck-ramp-box mr-1"></i>Tiket Dismantle
    </a>
    <i class="fas fa-chevron-right text-xs mx-1"></i>
</span>
<span class="text-gray-600">Laporan</span>
@endsection

@section('content')
<div class="space-y-5">

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-xl font-bold text-gray-800">Laporan Tiket Dismantle</h1>
            <p class="text-xs text-gray-500 mt-0.5">Ringkasan dan statistik pengambilan alat pelanggan dismantle</p>
        </div>
        <a href="{{ route('customer-dismantles.tickets') }}"
           class="inline-flex items-center gap-2 px-4 py-2 bg-gray-100 text-gray-700 text-sm font-medium rounded-xl hover:bg-gray-200 transition-colors">
            <i class="fas fa-arrow-left"></i> Kembali
        </a>
    </div>

    {{-- Stats --}}
    <div class="grid grid-cols-2 lg:grid-cols-3 xl:grid-cols-6 gap-3">
        @foreach([
            ['label'=>'Total Tiket',      'val'=>$stats['total'],          'color'=>'gray',   'icon'=>'fa-ticket'],
            ['label'=>'Dalam Proses',      'val'=>$stats['in_progress'],    'color'=>'blue',   'icon'=>'fa-spinner'],
            ['label'=>'Sedang Diambil',    'val'=>$stats['taking'],         'color'=>'indigo', 'icon'=>'fa-truck-ramp-box'],
            ['label'=>'Serah Gudang',      'val'=>$stats['pending_return'], 'color'=>'orange', 'icon'=>'fa-rotate-left'],
            ['label'=>'Selesai',           'val'=>$stats['done'],           'color'=>'green',  'icon'=>'fa-check-circle'],
            ['label'=>'Dibatalkan',        'val'=>$stats['cancelled'],      'color'=>'red',    'icon'=>'fa-ban'],
        ] as $s)
        <div class="bg-white rounded-xl border border-gray-100 p-4 shadow-sm">
            <div class="flex items-center gap-3">
                <div class="w-9 h-9 rounded-lg bg-{{ $s['color'] }}-100 text-{{ $s['color'] }}-600 flex items-center justify-center flex-shrink-0">
                    <i class="fas {{ $s['icon'] }} text-sm"></i>
                </div>
                <div>
                    <p class="text-xs text-gray-500">{{ $s['label'] }}</p>
                    <p class="text-2xl font-bold text-{{ $s['color'] }}-600">{{ $s['val'] }}</p>
                </div>
            </div>
        </div>
        @endforeach
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">

        {{-- Chart --}}
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5">
            <h3 class="font-semibold text-gray-800 mb-4 flex items-center gap-2">
                <i class="fas fa-chart-line text-blue-500"></i> Tren 6 Bulan Terakhir
            </h3>
            <div style="position:relative;height:220px">
                <canvas id="dismantleChart"></canvas>
            </div>
        </div>

        {{-- Top Teknisi --}}
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
            <div class="px-5 py-4 border-b border-gray-50">
                <h3 class="font-semibold text-gray-800 flex items-center gap-2">
                    <i class="fas fa-trophy text-yellow-500"></i> Top Teknisi (Tiket Selesai)
                </h3>
            </div>
            <div class="divide-y divide-gray-50">
                @forelse($topTech as $i => $row)
                <div class="px-5 py-3 flex items-center gap-4">
                    <div class="w-7 h-7 rounded-full bg-{{ ['yellow','gray','amber'][min($i,2)] }}-100 text-{{ ['yellow','gray','amber'][min($i,2)] }}-700 flex items-center justify-center text-sm font-bold flex-shrink-0">
                        {{ $i + 1 }}
                    </div>
                    <div class="flex-1 min-w-0">
                        <p class="font-medium text-gray-800 truncate">{{ $row->technician?->name ?? 'Tidak diketahui' }}</p>
                    </div>
                    <span class="text-sm font-bold text-green-600">{{ $row->total }} tiket</span>
                </div>
                @empty
                <div class="px-5 py-8 text-center text-gray-400 text-sm">Belum ada data</div>
                @endforelse
            </div>
        </div>
    </div>

    {{-- Recent Active Tickets --}}
    @if($recent->count())
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
        <div class="px-5 py-4 border-b border-gray-50">
            <h3 class="font-semibold text-gray-800 flex items-center gap-2">
                <i class="fas fa-clock text-blue-500"></i> Tiket Aktif Terkini
            </h3>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                    <tr>
                        <th class="px-4 py-2 text-left">No. Tiket</th>
                        <th class="px-4 py-2 text-left">Pelanggan</th>
                        <th class="px-4 py-2 text-center">Status</th>
                        <th class="px-4 py-2 text-left">Teknisi</th>
                        <th class="px-4 py-2 text-center">Tanggal</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                    @foreach($recent as $ticket)
                    @php
                        $cust = $ticket->dismantle?->customer;
                        $sColors = ['in_progress'=>'bg-blue-100 text-blue-700','taking'=>'bg-indigo-100 text-indigo-700','pending_return'=>'bg-orange-100 text-orange-700'];
                        $sc = $sColors[$ticket->status] ?? 'bg-gray-100 text-gray-600';
                    @endphp
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-2 font-mono text-xs text-indigo-600 font-semibold">{{ $ticket->ticket_number }}</td>
                        <td class="px-4 py-2">
                            <p class="font-medium text-gray-800">{{ $cust?->name ?? '—' }}</p>
                        </td>
                        <td class="px-4 py-2 text-center">
                            <span class="inline-flex items-center px-2 py-0.5 text-xs rounded-full font-medium {{ $sc }}">
                                {{ $ticket->status_label }}
                            </span>
                        </td>
                        <td class="px-4 py-2 text-xs text-gray-600">{{ $ticket->technician?->name ?? '—' }}</td>
                        <td class="px-4 py-2 text-center text-xs text-gray-400">{{ $ticket->created_at->format('d M Y') }}</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
    @endif

</div>
@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<script>
const ctx = document.getElementById('dismantleChart').getContext('2d');
new Chart(ctx, {
    type: 'line',
    data: {
        labels: @json($chart['labels']),
        datasets: [
            {
                label: 'Tiket Dibuat',
                data: @json($chart['created']),
                borderColor: '#3b82f6',
                backgroundColor: 'rgba(59,130,246,0.1)',
                tension: 0.4,
                fill: true,
                pointRadius: 4,
            },
            {
                label: 'Tiket Selesai',
                data: @json($chart['done']),
                borderColor: '#22c55e',
                backgroundColor: 'rgba(34,197,94,0.1)',
                tension: 0.4,
                fill: true,
                pointRadius: 4,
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
