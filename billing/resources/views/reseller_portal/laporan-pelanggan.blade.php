@extends('layouts.reseller-portal')
@section('title', 'Laporan Pelanggan')
@section('header', 'Laporan Pelanggan')

@push('styles')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
@endpush

@section('content')
<div class="space-y-5">

    <div>
        <h1 class="text-2xl font-bold text-gray-800">Laporan Pelanggan</h1>
        <p class="text-gray-500 text-sm mt-1">Peruntuhan pelanggan dan status aktif/nonaktif.</p>
    </div>

    {{-- Stat Cards --}}
    <div class="flex gap-2 overflow-x-auto">
        <div class="bg-white rounded-lg border border-gray-100 shadow-sm px-3 py-2.5 flex items-center gap-3 flex-1 min-w-0">
            <div class="w-7 h-7 rounded-lg bg-gray-100 flex items-center justify-center flex-shrink-0">
                <i class="fas fa-users text-gray-500 text-xs"></i>
            </div>
            <div>
                <p class="text-[11px] text-gray-400 leading-none">Total</p>
                <p class="text-base font-bold text-gray-800 leading-tight">{{ number_format($stats['total']) }}</p>
            </div>
        </div>
        <div class="bg-white rounded-lg border border-gray-100 shadow-sm px-3 py-2.5 flex items-center gap-3 flex-1 min-w-0">
            <div class="w-7 h-7 rounded-lg bg-emerald-50 flex items-center justify-center flex-shrink-0">
                <i class="fas fa-circle-check text-emerald-500 text-xs"></i>
            </div>
            <div>
                <p class="text-[11px] text-gray-400 leading-none">Aktif</p>
                <p class="text-base font-bold text-emerald-600 leading-tight">{{ number_format($stats['active']) }}</p>
                <p class="text-[10px] text-gray-400 leading-none">{{ $stats['total'] > 0 ? number_format($stats['active'] / $stats['total'] * 100, 1) : 0 }}%</p>
            </div>
        </div>
        <div class="bg-white rounded-lg border border-gray-100 shadow-sm px-3 py-2.5 flex items-center gap-3 flex-1 min-w-0">
            <div class="w-7 h-7 rounded-lg bg-red-50 flex items-center justify-center flex-shrink-0">
                <i class="fas fa-ban text-red-400 text-xs"></i>
            </div>
            <div>
                <p class="text-[11px] text-gray-400 leading-none">Isolir</p>
                <p class="text-base font-bold text-red-500 leading-tight">{{ number_format($stats['isolir']) }}</p>
                <p class="text-[10px] text-gray-400 leading-none">{{ $stats['total'] > 0 ? number_format($stats['isolir'] / $stats['total'] * 100, 1) : 0 }}%</p>
            </div>
        </div>
        <div class="bg-white rounded-lg border border-gray-100 shadow-sm px-3 py-2.5 flex items-center gap-3 flex-1 min-w-0">
            <div class="w-7 h-7 rounded-lg bg-amber-50 flex items-center justify-center flex-shrink-0">
                <i class="fas fa-pause text-amber-400 text-xs"></i>
            </div>
            <div>
                <p class="text-[11px] text-gray-400 leading-none">Off Sementara</p>
                <p class="text-base font-bold text-amber-500 leading-tight">{{ number_format($stats['off_sementara']) }}</p>
                <p class="text-[10px] text-gray-400 leading-none">{{ $stats['total'] > 0 ? number_format($stats['off_sementara'] / $stats['total'] * 100, 1) : 0 }}%</p>
            </div>
        </div>
        <div class="bg-white rounded-lg border border-gray-100 shadow-sm px-3 py-2.5 flex items-center gap-3 flex-1 min-w-0">
            <div class="w-7 h-7 rounded-lg bg-gray-50 flex items-center justify-center flex-shrink-0">
                <i class="fas fa-circle-xmark text-gray-300 text-xs"></i>
            </div>
            <div>
                <p class="text-[11px] text-gray-400 leading-none">Tidak Aktif</p>
                <p class="text-base font-bold text-gray-400 leading-tight">{{ number_format($stats['inactive']) }}</p>
                <p class="text-[10px] text-gray-400 leading-none">{{ $stats['total'] > 0 ? number_format($stats['inactive'] / $stats['total'] * 100, 1) : 0 }}%</p>
            </div>
        </div>
    </div>

    {{-- Charts Row --}}
    <div class="grid grid-cols-1 md:grid-cols-2 gap-5">

        {{-- Donut Chart: Status --}}
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5">
            <h2 class="font-semibold text-gray-800 mb-4">Distribusi Status Pelanggan</h2>
            @if($stats['total'] > 0)
            <div class="flex items-center justify-center">
                <div style="max-width:260px; width:100%">
                    <canvas id="chartStatus"></canvas>
                </div>
            </div>
            <div class="mt-4 grid grid-cols-2 gap-2 text-sm">
                <div class="flex items-center gap-2">
                    <span class="w-3 h-3 rounded-full bg-emerald-500 flex-shrink-0"></span>
                    <span class="text-gray-600">Aktif</span>
                    <span class="ml-auto font-semibold text-gray-800">{{ $stats['active'] }}</span>
                </div>
                <div class="flex items-center gap-2">
                    <span class="w-3 h-3 rounded-full bg-red-500 flex-shrink-0"></span>
                    <span class="text-gray-600">Isolir</span>
                    <span class="ml-auto font-semibold text-gray-800">{{ $stats['isolir'] }}</span>
                </div>
                <div class="flex items-center gap-2">
                    <span class="w-3 h-3 rounded-full bg-amber-400 flex-shrink-0"></span>
                    <span class="text-gray-600">Off Sementara</span>
                    <span class="ml-auto font-semibold text-gray-800">{{ $stats['off_sementara'] }}</span>
                </div>
                <div class="flex items-center gap-2">
                    <span class="w-3 h-3 rounded-full bg-gray-300 flex-shrink-0"></span>
                    <span class="text-gray-600">Tidak Aktif</span>
                    <span class="ml-auto font-semibold text-gray-800">{{ $stats['inactive'] }}</span>
                </div>
            </div>
            @else
            <div class="flex items-center justify-center h-48 text-gray-400 text-sm">
                <div class="text-center">
                    <i class="fas fa-users text-3xl mb-2"></i>
                    <p>Belum ada pelanggan</p>
                </div>
            </div>
            @endif
        </div>

        {{-- Bar Chart: Pelanggan Baru per Bulan --}}
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5">
            <h2 class="font-semibold text-gray-800 mb-4">Pelanggan Baru (12 Bulan Terakhir)</h2>
            <canvas id="chartGrowth" height="220"></canvas>
        </div>

    </div>

</div>
@endsection

@push('scripts')
<script>
(function () {
    @if($stats['total'] > 0)
    new Chart(document.getElementById('chartStatus'), {
        type: 'doughnut',
        data: {
            labels: ['Aktif', 'Isolir', 'Off Sementara', 'Tidak Aktif'],
            datasets: [{
                data: [{{ $stats['active'] }}, {{ $stats['isolir'] }}, {{ $stats['off_sementara'] }}, {{ $stats['inactive'] }}],
                backgroundColor: ['#10b981', '#ef4444', '#f59e0b', '#d1d5db'],
                borderWidth: 2,
                borderColor: '#fff',
            }]
        },
        options: {
            cutout: '68%',
            plugins: { legend: { display: false } },
        }
    });
    @endif

    const monthlyData = @json($monthly);
    new Chart(document.getElementById('chartGrowth'), {
        type: 'bar',
        data: {
            labels: monthlyData.map(m => m.label),
            datasets: [{
                label: 'Pelanggan Baru',
                data: monthlyData.map(m => m.count),
                backgroundColor: 'rgba(59,130,246,0.7)',
                borderColor: '#3b82f6',
                borderWidth: 1,
                borderRadius: 4,
            }]
        },
        options: {
            responsive: true,
            plugins: { legend: { display: false } },
            scales: {
                y: { beginAtZero: true, ticks: { stepSize: 1 } }
            }
        }
    });
})();
</script>
@endpush
