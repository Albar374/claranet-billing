@extends('layouts.app')
@section('title', 'Laporan Tiket')
@section('breadcrumb')
<span class="text-gray-600"><i class="fas fa-clipboard-list mr-1"></i> Laporan Tiket</span>
@endsection

@section('content')
<div class="space-y-5">

    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-xl font-bold text-gray-800">Laporan Tiket</h1>
            <p class="text-gray-500 text-sm mt-0.5">Riwayat tiket yang sudah selesai</p>
        </div>
    </div>

    {{-- Summary Cards --}}
    <div class="grid grid-cols-2 lg:grid-cols-3 xl:grid-cols-6 gap-4">
        <div class="stat-card">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm text-gray-500 mb-1">Gangguan Aktif</p>
                    <p class="text-2xl font-bold text-orange-600">{{ number_format($complaintActive) }}</p>
                    <p class="text-xs text-gray-400 mt-1">Belum selesai</p>
                </div>
                <div class="w-11 h-11 bg-orange-100 rounded-xl flex items-center justify-center shrink-0">
                    <i class="fas fa-circle-exclamation text-orange-500"></i>
                </div>
            </div>
        </div>
        <div class="stat-card">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm text-gray-500 mb-1">Pemasangan Aktif</p>
                    <p class="text-2xl font-bold text-teal-600">{{ number_format($installActive) }}</p>
                    <p class="text-xs text-gray-400 mt-1">Belum selesai</p>
                </div>
                <div class="w-11 h-11 bg-teal-100 rounded-xl flex items-center justify-center shrink-0">
                    <i class="fas fa-hourglass-half text-teal-500"></i>
                </div>
            </div>
        </div>
        <div class="stat-card">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm text-gray-500 mb-1">Gangguan Selesai</p>
                    <p class="text-2xl font-bold text-red-600">{{ number_format($complaintThisMonth) }}</p>
                    <p class="text-xs text-gray-400 mt-1">Bulan ini</p>
                </div>
                <div class="w-11 h-11 bg-red-100 rounded-xl flex items-center justify-center shrink-0">
                    <i class="fas fa-ticket text-red-600"></i>
                </div>
            </div>
        </div>
        <div class="stat-card">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm text-gray-500 mb-1">Pemasangan Selesai</p>
                    <p class="text-2xl font-bold text-blue-600">{{ number_format($installThisMonth) }}</p>
                    <p class="text-xs text-gray-400 mt-1">Bulan ini</p>
                </div>
                <div class="w-11 h-11 bg-blue-100 rounded-xl flex items-center justify-center shrink-0">
                    <i class="fas fa-screwdriver-wrench text-blue-600"></i>
                </div>
            </div>
        </div>
        <div class="stat-card">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm text-gray-500 mb-1">Total Gangguan</p>
                    <p class="text-2xl font-bold text-gray-800">{{ number_format($complaintTotal) }}</p>
                    <p class="text-xs text-gray-400 mt-1">Semua waktu</p>
                </div>
                <div class="w-11 h-11 bg-gray-100 rounded-xl flex items-center justify-center shrink-0">
                    <i class="fas fa-ticket text-gray-500"></i>
                </div>
            </div>
        </div>
        <div class="stat-card">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm text-gray-500 mb-1">Total Pemasangan</p>
                    <p class="text-2xl font-bold text-gray-800">{{ number_format($installTotal) }}</p>
                    <p class="text-xs text-gray-400 mt-1">Semua waktu</p>
                </div>
                <div class="w-11 h-11 bg-gray-100 rounded-xl flex items-center justify-center shrink-0">
                    <i class="fas fa-screwdriver-wrench text-gray-500"></i>
                </div>
            </div>
        </div>
    </div>

    {{-- Charts --}}
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
        {{-- Line Chart Gangguan --}}
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5">
            <h3 class="font-semibold text-gray-800 text-sm mb-4 flex items-center gap-2">
                <span class="inline-block w-3 h-3 rounded-full bg-red-500"></span> Tiket Gangguan Selesai
            </h3>
            <canvas id="complaintLineChart" height="130"></canvas>
        </div>

        {{-- Line Chart Pemasangan --}}
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5">
            <h3 class="font-semibold text-gray-800 text-sm mb-4 flex items-center gap-2">
                <span class="inline-block w-3 h-3 rounded-full bg-blue-500"></span> Tiket Pemasangan Selesai
            </h3>
            <canvas id="installLineChart" height="130"></canvas>
        </div>

        {{-- Pie Chart --}}
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5">
            <h3 class="font-semibold text-gray-800 text-sm mb-4">Jenis Gangguan</h3>
            @if($pieData->isEmpty())
            <div class="flex items-center justify-center h-40 text-gray-400 text-sm">Tidak ada data</div>
            @else
            <canvas id="ticketPieChart" height="160"></canvas>
            <div class="mt-3 space-y-1.5">
                @foreach($pieData as $item)
                <div class="flex items-center justify-between text-xs">
                    <span class="text-gray-600 truncate max-w-[70%]">{{ $item->label }}</span>
                    <span class="font-semibold text-gray-800">{{ $item->cnt }}</span>
                </div>
                @endforeach
            </div>
            @endif
        </div>
    </div>

    {{-- Tabel Performa Teknisi --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
        <div class="px-5 py-4 border-b border-gray-100">
            <h3 class="font-semibold text-gray-800 text-sm flex items-center gap-2">
                <i class="fas fa-users text-gray-500"></i> Performa Teknisi
            </h3>
        </div>
        @if($technicianStats->isEmpty())
        <div class="py-12 text-center text-gray-400 text-sm">
            <i class="fas fa-users text-gray-200 text-4xl mb-3 block"></i>
            Belum ada data teknisi.
        </div>
        @else
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs text-gray-500 uppercase tracking-wider">
                    <tr>
                        <th class="px-5 py-3 text-left">No</th>
                        <th class="px-5 py-3 text-left">Nama Teknisi</th>
                        <th class="px-5 py-3 text-center">Tiket Gangguan</th>
                        <th class="px-5 py-3 text-center">Tiket Pemasangan</th>
                        <th class="px-5 py-3 text-center">Total</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                    @foreach($technicianStats as $i => $tech)
                    <tr class="hover:bg-gray-50 transition-colors">
                        <td class="px-5 py-3 text-gray-400 text-xs">{{ $i + 1 }}</td>
                        <td class="px-5 py-3 font-medium text-gray-800">{{ $tech->name }}</td>
                        <td class="px-5 py-3 text-center">
                            @if($tech->complaint_count > 0)
                            <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-semibold bg-red-100 text-red-700">
                                <i class="fas fa-ticket text-[10px]"></i> {{ $tech->complaint_count }}
                            </span>
                            @else
                            <span class="text-gray-300 text-xs">—</span>
                            @endif
                        </td>
                        <td class="px-5 py-3 text-center">
                            @if($tech->install_count > 0)
                            <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-semibold bg-blue-100 text-blue-700">
                                <i class="fas fa-screwdriver-wrench text-[10px]"></i> {{ $tech->install_count }}
                            </span>
                            @else
                            <span class="text-gray-300 text-xs">—</span>
                            @endif
                        </td>
                        <td class="px-5 py-3 text-center">
                            <span class="font-bold text-gray-800">{{ $tech->total_count }}</span>
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @endif
    </div>

    @if(session('success'))
    <div class="bg-green-50 border border-green-200 text-green-700 px-4 py-3 rounded-xl text-sm flex items-center gap-2">
        <i class="fas fa-check-circle"></i> {{ session('success') }}
    </div>
    @endif

</div>
@endsection

@push('scripts')
<script>
const _lineData = {!! json_encode($lineChart) !!};
const _pieData  = {!! json_encode($pieData) !!};

const lineOpts = (color) => ({
    responsive: true,
    interaction: { mode: 'index', intersect: false },
    plugins: {
        legend: { display: false },
        tooltip: { callbacks: { label: c => c.raw + ' tiket' } }
    },
    scales: {
        y: { beginAtZero: true, ticks: { stepSize: 1, font: { size: 11 } }, grid: { color: 'rgba(0,0,0,0.04)' } },
        x: { grid: { display: false }, ticks: { font: { size: 10 }, maxRotation: 45, autoSkip: true, maxTicksLimit: 12 } }
    }
});

const lineDs = (data, color) => ({
    data, borderColor: color, backgroundColor: color.replace('0.9)', '0.07)'),
    borderWidth: 2, pointRadius: 3, pointBackgroundColor: '#fff',
    pointBorderColor: color, pointBorderWidth: 1.5, tension: 0.35, fill: true,
});

new Chart(document.getElementById('complaintLineChart'), {
    type: 'line',
    data: { labels: _lineData.labels, datasets: [lineDs(_lineData.complaint, 'rgba(239,68,68,0.9)')] },
    options: lineOpts('rgba(239,68,68,0.9)')
});

new Chart(document.getElementById('installLineChart'), {
    type: 'line',
    data: { labels: _lineData.labels, datasets: [lineDs(_lineData.install, 'rgba(59,130,246,0.9)')] },
    options: lineOpts('rgba(59,130,246,0.9)')
});

// Pie chart
if (document.getElementById('ticketPieChart') && _pieData.length) {
    const palette = ['#ef4444','#f97316','#eab308','#22c55e','#14b8a6','#3b82f6','#8b5cf6','#ec4899','#6b7280','#0ea5e9'];
    new Chart(document.getElementById('ticketPieChart'), {
        type: 'doughnut',
        data: {
            labels: _pieData.map(d => d.label),
            datasets: [{
                data: _pieData.map(d => d.cnt),
                backgroundColor: _pieData.map((_, i) => palette[i % palette.length]),
                borderWidth: 2, borderColor: '#fff',
            }]
        },
        options: {
            responsive: true,
            plugins: {
                legend: { display: false },
                tooltip: { callbacks: { label: c => c.label + ': ' + c.raw + ' tiket' } }
            }
        }
    });
}
</script>
@endpush
