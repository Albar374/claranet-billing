@extends('layouts.staff-portal', ['portal' => 'teknisi'])
@section('title', 'Dashboard Teknisi')
@section('header', 'Dashboard Teknisi')

@section('content')
@if (\Illuminate\Support\Facades\Route::has('teknisi.kanban'))
<a href="{{ route('teknisi.kanban') }}" class="flex items-center justify-between gap-3 mb-4 bg-white rounded-xl p-4 border border-emerald-200 hover:shadow-md hover:-translate-y-0.5 transition">
    <div class="flex items-center gap-3">
        <span class="w-10 h-10 rounded-lg bg-emerald-50 text-emerald-600 flex items-center justify-center"><i class="fas fa-table-columns"></i></span>
        <div>
            <div class="text-sm font-semibold text-slate-800">Papan Tugas</div>
            <div class="text-xs text-slate-500">Lihat tiket per tahap: Ditugaskan, Dikerjakan, Selesai — mulai & selesaikan dari satu layar.</div>
        </div>
    </div>
    <i class="fas fa-chevron-right text-slate-400"></i>
</a>
@endif
<div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-5">
    <a href="{{ route('teknisi.tickets.index', ['status' => 'open']) }}" title="Lihat tiket aktif" class="block bg-white rounded-xl p-4 border border-slate-200 hover:shadow-md hover:-translate-y-0.5 transition cursor-pointer">
        <div class="text-xs text-slate-500">Tiket Aktif</div>
        <div class="text-2xl font-bold text-amber-600 mt-1">{{ $stats['open_tickets'] }}</div>
    </a>
    <a href="{{ route('teknisi.tickets.index', ['status' => 'closed']) }}" title="Lihat tiket selesai" class="block bg-white rounded-xl p-4 border border-slate-200 hover:shadow-md hover:-translate-y-0.5 transition cursor-pointer">
        <div class="text-xs text-slate-500">Tiket Selesai</div>
        <div class="text-2xl font-bold text-emerald-600 mt-1">{{ $stats['closed_tickets'] }}</div>
    </a>
    <a href="{{ route('teknisi.requests.index', ['status' => 'pending']) }}" title="Lihat request pending" class="block bg-white rounded-xl p-4 border border-slate-200 hover:shadow-md hover:-translate-y-0.5 transition cursor-pointer">
        <div class="text-xs text-slate-500">Request Pending</div>
        <div class="text-2xl font-bold text-indigo-600 mt-1">{{ $stats['pending_requests'] }}</div>
    </a>
    <a href="{{ route('teknisi.my-items') }}" title="Lihat barang yang dipegang" class="block bg-white rounded-xl p-4 border border-slate-200 hover:shadow-md hover:-translate-y-0.5 transition cursor-pointer">
        <div class="text-xs text-slate-500">Barang Dipegang</div>
        <div class="text-2xl font-bold text-sky-600 mt-1">{{ $stats['items_holding'] }}</div>
    </a>
</div>

<div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
    {{-- Chart 6 bulan terakhir --}}
    <div class="bg-white rounded-xl border border-slate-200">
        <div class="px-5 py-3 border-b border-slate-200 flex items-center justify-between flex-wrap gap-2">
            <h2 class="font-semibold">Tren Tiket Selesai (6 Bulan)</h2>
            <div class="flex items-center gap-3 text-[11px]">
                <span class="inline-flex items-center gap-1 text-slate-600">
                    <span class="w-2.5 h-2.5 rounded-full" style="background:#2563eb"></span> Pemasangan
                </span>
                <span class="inline-flex items-center gap-1 text-slate-600">
                    <span class="w-2.5 h-2.5 rounded-full" style="background:#d97706"></span> Gangguan
                </span>
            </div>
        </div>
        <div class="p-4">
            <div style="position:relative;height:220px">
                <canvas id="tk-dashboard-chart"></canvas>
            </div>
        </div>
    </div>

    {{-- Tiket Aktif Terbaru --}}
    <div class="bg-white rounded-xl border border-slate-200">
        <div class="px-5 py-3 border-b border-slate-200 flex items-center justify-between">
            <h2 class="font-semibold">Tiket Aktif Terbaru</h2>
            <a href="{{ route('teknisi.tickets.index', ['status' => 'open']) }}" class="text-xs text-emerald-600 hover:underline">Lihat semua →</a>
        </div>
        <div>
            @forelse ($recentTickets as $t)
            @php
                $ticketUrl = route('teknisi.tickets.show', $t->id) . (($t->_company ?? 1) == 2 ? '?c=b' : '');
            @endphp
                <a href="{{ $ticketUrl }}" class="block px-5 py-3 hover:bg-slate-50">
                    <div class="flex items-center justify-between">
                        <div>
                            <div class="text-sm font-semibold flex items-center gap-1.5">
                                @if (($t->_company ?? 1) == 2)
                                    <span class="inline-flex items-center gap-0.5 px-1.5 py-0.5 bg-amber-50 text-amber-700 rounded text-[10px] font-medium border border-amber-200">B</span>
                                @endif
                                {{ $t->ticket_number }} — {{ $t->title }}
                            </div>
                            <div class="text-xs text-slate-500 mt-0.5">
                                {{ $t->customer?->name ?? '-' }} · {{ ucfirst($t->type) }} · {{ $t->created_at->diffForHumans() }}
                            </div>
                        </div>
                        <span class="px-2 py-0.5 text-xs rounded {{ $t->status_color }}">{{ ucfirst($t->status) }}</span>
                    </div>
                </a>
            @empty
                <div class="px-5 py-6 text-center text-sm text-slate-400">Tidak ada tiket aktif.</div>
            @endforelse
        </div>
    </div>
</div>

@push('scripts')
<script>
(function () {
    const el = document.getElementById('tk-dashboard-chart');
    if (!el || !window.Chart) return;
    const isDark = document.documentElement.classList.contains('dark');
    const gridCol = isDark ? 'rgba(255,255,255,0.08)' : 'rgba(0,0,0,0.06)';
    const txtCol  = isDark ? '#94A3B8' : '#64748B';
    new Chart(el, {
        type: 'line',
        data: {
            labels: @json($chart['labels']),
            datasets: [
                {
                    label: 'Pemasangan',
                    data: @json($chart['pemasangan']),
                    borderColor: '#2563eb',
                    backgroundColor: 'rgba(37,99,235,0.12)',
                    fill: true, tension: 0.35, pointRadius: 3, pointBackgroundColor: '#2563eb',
                },
                {
                    label: 'Gangguan',
                    data: @json($chart['gangguan']),
                    borderColor: '#d97706',
                    backgroundColor: 'rgba(217,119,6,0.12)',
                    fill: true, tension: 0.35, pointRadius: 3, pointBackgroundColor: '#d97706',
                }
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { display: false } },
            scales: {
                x: { grid: { color: gridCol }, ticks: { color: txtCol, font: { size: 11 } } },
                y: { beginAtZero: true, grid: { color: gridCol }, ticks: { color: txtCol, font: { size: 11 }, precision: 0 } }
            }
        }
    });
})();
</script>
@endpush
@endsection
