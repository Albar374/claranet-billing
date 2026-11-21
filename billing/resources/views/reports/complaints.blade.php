@extends('layouts.app')
@section('title', 'Laporan Gangguan')
@section('breadcrumb')
<span class="text-gray-400"><i class="fas fa-chart-bar mr-1"></i> Laporan</span>
<span class="mx-1 text-gray-300">/</span>
<span class="text-gray-700">Laporan Gangguan</span>
@endsection

@section('content')
<div class="space-y-5">

    {{-- Header --}}
    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Laporan Gangguan</h1>
            <p class="text-gray-500 text-sm mt-1">Analisis tiket gangguan per jenis, zona, status, prioritas, dan teknisi.</p>
        </div>
        <a href="{{ route('reports.complaints.export-pdf', request()->query()) }}"
           class="inline-flex items-center gap-2 px-4 py-2.5 bg-red-600 text-white text-sm font-medium rounded-xl hover:bg-red-700 transition-colors">
            <i class="fas fa-file-pdf"></i> Export PDF
        </a>
    </div>

    {{-- Filter --}}
    <form method="GET" class="bg-white border border-gray-200 rounded-xl p-4 shadow-sm">
        <div class="grid grid-cols-1 md:grid-cols-3 lg:grid-cols-6 gap-3">
            <div>
                <label class="block text-xs text-gray-500 mb-1">Dari Tanggal</label>
                <input type="date" name="date_from" value="{{ $dateFrom }}"
                       class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>
            <div>
                <label class="block text-xs text-gray-500 mb-1">Sampai Tanggal</label>
                <input type="date" name="date_to" value="{{ $dateTo }}"
                       class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>
            <div>
                <label class="block text-xs text-gray-500 mb-1">Zona</label>
                <select name="zone_id" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                    <option value="">Semua Zona</option>
                    @foreach($zones as $z)
                    <option value="{{ $z->id }}" {{ $zoneId == $z->id ? 'selected' : '' }}>{{ $z->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs text-gray-500 mb-1">Jenis Gangguan</label>
                <select name="complaint_type_id" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                    <option value="">Semua Jenis</option>
                    @foreach($complaintTypes as $c)
                    <option value="{{ $c->id }}" {{ $cTypeId == $c->id ? 'selected' : '' }}>{{ $c->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs text-gray-500 mb-1">Status</label>
                <select name="status" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                    <option value="">Semua Status</option>
                    @foreach(['open' => 'Open', 'in_progress' => 'Dikerjakan', 'resolved' => 'Selesai', 'closed' => 'Ditutup'] as $val => $lbl)
                    <option value="{{ $val }}" {{ $status === $val ? 'selected' : '' }}>{{ $lbl }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs text-gray-500 mb-1">Teknisi</label>
                <select name="technician_id" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                    <option value="">Semua Teknisi</option>
                    @foreach($technicians as $t)
                    <option value="{{ $t->id }}" {{ $techId == $t->id ? 'selected' : '' }}>{{ $t->name }}</option>
                    @endforeach
                </select>
            </div>
        </div>
        <div class="flex justify-end gap-2 mt-3">
            <a href="{{ route('reports.complaints') }}" class="px-4 py-2 text-sm text-gray-500 border border-gray-300 rounded-lg hover:bg-gray-50">
                <i class="fas fa-rotate-left mr-1"></i> Reset
            </a>
            <button type="submit" class="px-4 py-2 text-sm bg-blue-600 text-white rounded-lg hover:bg-blue-700">
                <i class="fas fa-filter mr-1"></i> Terapkan
            </button>
        </div>
    </form>

    {{-- KPI Cards --}}
    <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl bg-blue-100 text-blue-600 flex items-center justify-center shrink-0">
                    <i class="fas fa-ticket"></i>
                </div>
                <div>
                    <p class="text-xs text-gray-500">Total Tiket</p>
                    <p class="text-2xl font-bold text-gray-800">{{ number_format($totalTickets) }}</p>
                </div>
            </div>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl bg-emerald-100 text-emerald-600 flex items-center justify-center shrink-0">
                    <i class="fas fa-check-circle"></i>
                </div>
                <div>
                    <p class="text-xs text-gray-500">Selesai / Ditutup</p>
                    <p class="text-2xl font-bold text-emerald-600">{{ number_format($resolvedTickets) }}</p>
                    <p class="text-[10px] text-gray-400">
                        {{ $totalTickets > 0 ? round($resolvedTickets / $totalTickets * 100, 1) : 0 }}% dari total
                    </p>
                </div>
            </div>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl bg-amber-100 text-amber-600 flex items-center justify-center shrink-0">
                    <i class="fas fa-clock"></i>
                </div>
                <div>
                    <p class="text-xs text-gray-500">Belum Selesai</p>
                    <p class="text-2xl font-bold text-amber-600">{{ number_format($openTickets) }}</p>
                </div>
            </div>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl bg-purple-100 text-purple-600 flex items-center justify-center shrink-0">
                    <i class="fas fa-stopwatch"></i>
                </div>
                <div>
                    <p class="text-xs text-gray-500">Rata-rata Penyelesaian</p>
                    <p class="text-2xl font-bold text-purple-600">{{ $avgResolutionHours }} <span class="text-sm font-medium text-gray-500">jam</span></p>
                </div>
            </div>
        </div>
    </div>

    {{-- Grafik Tren Harian --}}
    @if($byDay->isNotEmpty())
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5">
        <div class="flex items-center justify-between mb-3 flex-wrap gap-2">
            <h2 class="font-semibold text-gray-800 flex items-center gap-2">
                <i class="fas fa-chart-line text-blue-500"></i> Tren Harian Tiket Gangguan
            </h2>
            <div class="text-xs text-gray-400">
                <i class="fas fa-info-circle"></i>
                Total <span class="font-semibold text-gray-700">{{ number_format($byDay->sum('total')) }}</span> tiket dalam
                <span class="font-semibold text-gray-700">{{ $byDay->count() }}</span> hari
            </div>
        </div>
        {{-- Wrapper height tetap supaya canvas tidak stretch tak terkendali --}}
        <div style="position:relative;height:280px;width:100%">
            <canvas id="dayChart"></canvas>
        </div>
    </div>
    @endif

    {{-- Per Jenis Gangguan --}}
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="px-5 py-3 border-b border-gray-100 bg-gray-50">
            <h2 class="font-semibold text-gray-800 flex items-center gap-2">
                <i class="fas fa-tags text-orange-500"></i> Per Jenis Gangguan
            </h2>
        </div>
        @if($byComplaintType->isEmpty())
        <p class="px-5 py-6 text-sm text-gray-400 text-center">Tidak ada data pada periode ini.</p>
        @else
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 border-b border-gray-200">
                    <tr>
                        <th class="px-4 py-2 text-left font-semibold text-gray-500 text-xs uppercase">Jenis Gangguan</th>
                        <th class="px-4 py-2 text-right font-semibold text-gray-500 text-xs uppercase">Total</th>
                        <th class="px-4 py-2 text-right font-semibold text-gray-500 text-xs uppercase">Selesai</th>
                        <th class="px-4 py-2 text-right font-semibold text-gray-500 text-xs uppercase">Belum</th>
                        <th class="px-4 py-2 text-right font-semibold text-gray-500 text-xs uppercase">% Selesai</th>
                        <th class="px-4 py-2 text-right font-semibold text-gray-500 text-xs uppercase">Avg Penyelesaian</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach($byComplaintType as $row)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-2.5">
                            <span class="inline-flex items-center gap-2">
                                <span class="w-2.5 h-2.5 rounded-full" style="background:{{ $row['color'] }}"></span>
                                <span class="font-medium text-gray-800">{{ $row['name'] }}</span>
                            </span>
                        </td>
                        <td class="px-4 py-2.5 text-right font-mono font-semibold text-gray-800">{{ number_format($row['total']) }}</td>
                        <td class="px-4 py-2.5 text-right font-mono text-emerald-600">{{ number_format($row['resolved']) }}</td>
                        <td class="px-4 py-2.5 text-right font-mono text-amber-600">{{ number_format($row['open']) }}</td>
                        <td class="px-4 py-2.5 text-right font-mono text-gray-600">
                            {{ $row['total'] > 0 ? round($row['resolved'] / $row['total'] * 100, 1) : 0 }}%
                        </td>
                        <td class="px-4 py-2.5 text-right font-mono text-purple-600">
                            {{ $row['avg_hours'] !== null ? $row['avg_hours'] . ' jam' : '—' }}
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @endif
    </div>

    {{-- Per Zona --}}
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="px-5 py-3 border-b border-gray-100 bg-gray-50">
            <h2 class="font-semibold text-gray-800 flex items-center gap-2">
                <i class="fas fa-map-marker-alt text-green-500"></i> Per Zona
            </h2>
        </div>
        @if($byZone->isEmpty())
        <p class="px-5 py-6 text-sm text-gray-400 text-center">Tidak ada data pada periode ini.</p>
        @else
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 border-b border-gray-200">
                    <tr>
                        <th class="px-4 py-2 text-left font-semibold text-gray-500 text-xs uppercase">Zona</th>
                        <th class="px-4 py-2 text-right font-semibold text-gray-500 text-xs uppercase">Total</th>
                        <th class="px-4 py-2 text-right font-semibold text-gray-500 text-xs uppercase">Selesai</th>
                        <th class="px-4 py-2 text-right font-semibold text-gray-500 text-xs uppercase">Belum</th>
                        <th class="px-4 py-2 text-right font-semibold text-gray-500 text-xs uppercase">% Selesai</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach($byZone as $row)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-2.5 font-medium text-gray-800">{{ $row->name }}</td>
                        <td class="px-4 py-2.5 text-right font-mono font-semibold text-gray-800">{{ number_format($row->total) }}</td>
                        <td class="px-4 py-2.5 text-right font-mono text-emerald-600">{{ number_format($row->resolved) }}</td>
                        <td class="px-4 py-2.5 text-right font-mono text-amber-600">{{ number_format($row->open) }}</td>
                        <td class="px-4 py-2.5 text-right font-mono text-gray-600">
                            {{ $row->total > 0 ? round($row->resolved / $row->total * 100, 1) : 0 }}%
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @endif
    </div>

    {{-- Grid Status + Prioritas + Teknisi --}}
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">

        {{-- Per Status --}}
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
            <div class="px-5 py-3 border-b border-gray-100 bg-gray-50">
                <h2 class="font-semibold text-gray-800 flex items-center gap-2 text-sm">
                    <i class="fas fa-flag text-blue-500"></i> Per Status
                </h2>
            </div>
            @if($byStatus->isEmpty())
            <p class="px-5 py-6 text-xs text-gray-400 text-center">Tidak ada data.</p>
            @else
            <div class="divide-y divide-gray-100">
                @foreach($byStatus as $row)
                @php
                    $statusLabels = ['open' => 'Open', 'in_progress' => 'Dikerjakan', 'resolved' => 'Selesai', 'closed' => 'Ditutup', 'cancelled' => 'Dibatalkan'];
                    $label = $statusLabels[$row->status] ?? ucfirst($row->status);
                    $pct = $totalTickets > 0 ? round($row->total / $totalTickets * 100, 1) : 0;
                @endphp
                <div class="px-4 py-2.5 flex items-center justify-between gap-3">
                    <span class="text-sm text-gray-700">{{ $label }}</span>
                    <div class="flex items-center gap-2">
                        <span class="font-mono font-semibold text-gray-800 text-sm">{{ number_format($row->total) }}</span>
                        <span class="text-xs text-gray-400">({{ $pct }}%)</span>
                    </div>
                </div>
                @endforeach
            </div>
            @endif
        </div>

        {{-- Per Prioritas --}}
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
            <div class="px-5 py-3 border-b border-gray-100 bg-gray-50">
                <h2 class="font-semibold text-gray-800 flex items-center gap-2 text-sm">
                    <i class="fas fa-fire text-red-500"></i> Per Prioritas
                </h2>
            </div>
            @if($byPriority->isEmpty())
            <p class="px-5 py-6 text-xs text-gray-400 text-center">Tidak ada data.</p>
            @else
            <div class="divide-y divide-gray-100">
                @foreach($byPriority as $row)
                @php
                    $priorityLabels = ['low' => 'Rendah', 'medium' => 'Sedang', 'high' => 'Tinggi', 'critical' => 'Kritis'];
                    $priorityColors = ['low' => 'text-gray-600', 'medium' => 'text-blue-600', 'high' => 'text-orange-600', 'critical' => 'text-red-600'];
                    $label = $priorityLabels[$row->priority] ?? ucfirst($row->priority ?? 'Tanpa Prioritas');
                    $color = $priorityColors[$row->priority] ?? 'text-gray-600';
                    $pct = $totalTickets > 0 ? round($row->total / $totalTickets * 100, 1) : 0;
                @endphp
                <div class="px-4 py-2.5 flex items-center justify-between gap-3">
                    <span class="text-sm {{ $color }} font-medium">{{ $label }}</span>
                    <div class="flex items-center gap-2">
                        <span class="font-mono font-semibold text-gray-800 text-sm">{{ number_format($row->total) }}</span>
                        <span class="text-xs text-gray-400">({{ $pct }}%)</span>
                    </div>
                </div>
                @endforeach
            </div>
            @endif
        </div>

        {{-- Top Teknisi --}}
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
            <div class="px-5 py-3 border-b border-gray-100 bg-gray-50">
                <h2 class="font-semibold text-gray-800 flex items-center gap-2 text-sm">
                    <i class="fas fa-user-gear text-indigo-500"></i> Top 10 Teknisi
                </h2>
            </div>
            @if($byTechnician->isEmpty())
            <p class="px-5 py-6 text-xs text-gray-400 text-center">Tidak ada data.</p>
            @else
            <div class="divide-y divide-gray-100">
                @foreach($byTechnician as $row)
                <div class="px-4 py-2.5 flex items-center justify-between gap-3">
                    <span class="text-sm text-gray-700 truncate">{{ $row->name }}</span>
                    <div class="flex items-center gap-2 shrink-0">
                        <span class="font-mono font-semibold text-gray-800 text-sm">{{ number_format($row->total) }}</span>
                        <span class="text-[10px] text-emerald-600">({{ number_format($row->resolved) }} selesai)</span>
                    </div>
                </div>
                @endforeach
            </div>
            @endif
        </div>
    </div>

</div>

@push('scripts')
@if($byDay->isNotEmpty())
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<script>
(function() {
    var labels    = @json($byDay->pluck('label'));
    var rawDates  = @json($byDay->pluck('date'));
    var totals    = @json($byDay->pluck('total'));
    var ctx = document.getElementById('dayChart');
    if (!ctx) return;

    // Decimation: kalau lebih dari 31 label, skip tampilan label tiap-N supaya tidak tumpang tindih
    var step = labels.length > 60 ? Math.ceil(labels.length / 20) : (labels.length > 31 ? 2 : 1);

    new Chart(ctx, {
        type: 'line',
        data: {
            labels: labels,
            datasets: [{
                label: 'Tiket Gangguan',
                data: totals,
                fill: true,
                tension: 0.35,
                borderColor: '#3b82f6',
                borderWidth: 2,
                backgroundColor: 'rgba(59, 130, 246, 0.12)',
                pointBackgroundColor: '#3b82f6',
                pointBorderColor: '#fff',
                pointBorderWidth: 1.5,
                pointRadius: function(c) { return c.raw > 0 ? 4 : 0; },
                pointHoverRadius: 6,
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            interaction: { intersect: false, mode: 'index' },
            plugins: {
                legend: { display: false },
                tooltip: {
                    backgroundColor: '#1f2937',
                    titleColor: '#f3f4f6',
                    bodyColor: '#e5e7eb',
                    borderColor: '#374151',
                    borderWidth: 1,
                    padding: 10,
                    titleFont: { weight: '600' },
                    callbacks: {
                        title: function(items) {
                            var idx = items[0].dataIndex;
                            return rawDates[idx];
                        },
                        label: function(item) {
                            return ' ' + item.parsed.y + ' tiket';
                        }
                    }
                }
            },
            scales: {
                x: {
                    grid: { display: false },
                    ticks: {
                        color: '#6b7280',
                        font: { size: 10 },
                        autoSkip: false,
                        maxRotation: 0,
                        callback: function(val, idx) {
                            return idx % step === 0 ? labels[idx] : '';
                        }
                    }
                },
                y: {
                    beginAtZero: true,
                    grid: { color: 'rgba(0,0,0,0.05)' },
                    ticks: { precision: 0, color: '#6b7280', font: { size: 10 } }
                }
            }
        }
    });
})();
</script>
@endif
@endpush
@endsection
