@extends('layouts.staff-portal', ['portal' => 'teknisi'])
@section('title', $pageTitle ?? 'Tiket Saya')
@section('header', $pageTitle ?? 'Tiket Saya')

@section('content')
@if (!empty($recap))
@php
    $isPemasangan = ($ticketType ?? '') === 'pemasangan';
    $accentBg    = $isPemasangan ? 'bg-blue-50'    : 'bg-amber-50';
    $accentText  = $isPemasangan ? 'text-blue-700' : 'text-amber-700';
    $accentIcon  = $isPemasangan ? 'fa-screwdriver-wrench' : 'fa-triangle-exclamation';
    $recapLabel  = $isPemasangan ? 'Rekap Pemasangan' : 'Rekap Gangguan';
@endphp
<div class="bg-white rounded-xl border border-gray-200 shadow-sm mb-4">
    <div class="px-5 py-3 border-b border-gray-200 flex items-center justify-between flex-wrap gap-2">
        <h2 class="font-semibold text-sm text-gray-800">
            <i class="fas {{ $accentIcon }} mr-2 {{ $accentText }}"></i>{{ $recapLabel }}
        </h2>
        <span class="text-xs text-gray-500">Seluruh tiket selesai yang pernah Anda tangani</span>
    </div>
    <div class="grid grid-cols-2 md:grid-cols-4 gap-px bg-gray-100">
        <div class="bg-white p-4">
            <div class="text-xs text-gray-500 mb-1">Total Selesai</div>
            <div class="text-2xl font-bold text-gray-800">{{ number_format($recap['total']) }}</div>
            <div class="text-[11px] text-gray-400 mt-0.5">Sepanjang waktu</div>
        </div>
        <div class="bg-white p-4">
            <div class="text-xs text-gray-500 mb-1">Bulan Ini</div>
            <div class="text-2xl font-bold {{ $accentText }}">{{ number_format($recap['this_month']) }}</div>
            <div class="text-[11px] text-gray-400 mt-0.5">{{ $recap['label_this_month'] }}</div>
        </div>
        <div class="bg-white p-4">
            <div class="text-xs text-gray-500 mb-1">Minggu Ini</div>
            <div class="text-2xl font-bold text-emerald-600">{{ number_format($recap['this_week']) }}</div>
            <div class="text-[11px] text-gray-400 mt-0.5">Senin – hari ini</div>
        </div>
        <div class="bg-white p-4">
            <div class="text-xs text-gray-500 mb-1">Hari Ini</div>
            <div class="text-2xl font-bold text-indigo-600">{{ number_format($recap['today']) }}</div>
            <div class="text-[11px] text-gray-400 mt-0.5">{{ now()->locale('id')->isoFormat('dddd, D MMM') }}</div>
        </div>
    </div>

    @if (!empty($chart))
    <div class="px-5 py-4 border-t border-gray-200">
        <div class="flex items-center justify-between mb-2">
            <h3 class="text-xs font-semibold text-gray-700">Tren 6 Bulan Terakhir</h3>
            <span class="text-[11px] text-gray-400">Jumlah tiket selesai per bulan</span>
        </div>
        <div style="position:relative;height:220px">
            <canvas id="recap-chart"></canvas>
        </div>
    </div>
    @endif
</div>

@if (!empty($chart))
@push('scripts')
<script>
(function () {
    const el = document.getElementById('recap-chart');
    if (!el || !window.Chart) return;
    const isDark = document.documentElement.classList.contains('dark');
    const accent = @json($isPemasangan ? '#2563eb' : '#d97706');
    const gridCol = isDark ? 'rgba(255,255,255,0.08)' : 'rgba(0,0,0,0.06)';
    const txtCol  = isDark ? '#94A3B8' : '#64748B';
    new Chart(el, {
        type: 'line',
        data: {
            labels: @json($chart['labels']),
            datasets: [{
                label: 'Tiket Selesai',
                data: @json($chart['values']),
                fill: true,
                backgroundColor: accent + '22',
                borderColor: accent,
                tension: 0.35,
                pointRadius: 4,
                pointBackgroundColor: accent,
            }]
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
@endif
@endif
<div class="bg-white rounded-xl border border-gray-200 shadow-sm">
    <form method="GET" class="p-4 border-b border-gray-200 flex gap-2 flex-wrap">
        <input type="text" name="q" value="{{ request('q') }}" placeholder="Cari no. tiket / judul / pelanggan…"
               class="border border-gray-300 rounded-lg px-3 py-1.5 text-sm flex-1 min-w-[220px]">
        @if (($mode ?? 'all') === 'all')
            <select name="type" class="border border-gray-300 rounded-lg px-3 py-1.5 text-sm">
                <option value="">— Semua Jenis —</option>
                <option value="pemasangan" @selected(request('type')==='pemasangan')>Pemasangan</option>
                <option value="gangguan"   @selected(request('type')==='gangguan')>Gangguan</option>
            </select>
        @endif
        @if (!isset($fixedStatus))
            <select name="status" class="border border-gray-300 rounded-lg px-3 py-1.5 text-sm">
                <option value="">— Semua Status —</option>
                <option value="open"   @selected(request('status')==='open')>Aktif</option>
                <option value="closed" @selected(request('status')==='closed')>Selesai</option>
            </select>
        @endif
        <button class="px-3 py-1.5 rounded-lg bg-gray-700 text-white text-sm hover:bg-gray-800"><i class="fas fa-filter"></i></button>
        @if (request()->hasAny(['q','type','status']))
            <a href="{{ url()->current() }}" class="px-3 py-1.5 rounded-lg border border-gray-300 text-sm hover:bg-gray-100">Reset</a>
        @endif
    </form>
    <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                <tr>
                    <th class="text-left px-4 py-1">Pelanggan / No. Tiket</th>
                    <th class="text-left px-4 py-1 hidden lg:table-cell">Judul</th>
                    <th class="text-left px-4 py-1 hidden md:table-cell">Jenis</th>
                    <th class="text-left px-4 py-1">Status</th>
                    <th class="text-left px-4 py-1 hidden lg:table-cell">Dibuat</th>
                    <th class="text-right px-4 py-1 w-24">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse ($tickets as $t)
                @php
                    $isCompanyB  = ($t->_company ?? 1) == 2;
                    $isSurvei    = $t->type === 'survei';
                    $showRoute   = $isSurvei ? 'teknisi.tickets.survey.show' : 'teknisi.tickets.show';
                    $ticketUrl   = route($showRoute, $t->id) . ($isCompanyB ? '?c=b' : '');
                    // Tiket pemasangan/survei: pelanggan belum dibuat → pakai nama prospect.
                    $custName    = $t->customer?->name ?? $t->prospect?->name ?? '-';
                    $isPemasangan = $t->type === 'pemasangan';
                    // Label + warna badge jenis tiket.
                    [$typeLabel, $typeBadge] = match($t->type) {
                        'pemasangan' => ['Pemasangan', 'bg-blue-100 text-blue-700'],
                        'survei'     => ['Survei',     'bg-indigo-100 text-indigo-700'],
                        default      => ['Gangguan',   'bg-amber-100 text-amber-700'],
                    };
                @endphp
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-1.5 align-top">
                            {{-- Nama pelanggan BESAR di atas, nomor tiket kecil di bawah (tampil di semua ukuran). --}}
                            <div class="text-sm font-semibold text-gray-800 leading-tight">{{ $custName }}</div>
                            <div class="font-mono text-[11px] text-blue-600 mt-0.5">
                                @if ($isCompanyB && !empty($isShared))
                                    <span class="inline-flex items-center gap-0.5 px-1 py-0.5 bg-amber-50 text-amber-700 rounded text-[10px] font-medium border border-amber-200 mr-0.5">B</span>
                                @endif
                                {{ $t->ticket_number }}
                            </div>
                            {{-- Detail tambahan HANYA di mobile (kolom Judul/Jenis/Dibuat disembunyikan di layar kecil). --}}
                            <div class="md:hidden mt-1 space-y-0.5">
                                @unless ($isPemasangan || $isSurvei)<div class="text-xs text-gray-500">{{ $t->title }}</div>@endunless
                                <div class="flex items-center gap-2">
                                    <span class="inline-block px-2 py-0.5 text-[11px] rounded {{ $typeBadge }}">{{ $typeLabel }}</span>
                                    <span class="text-[11px] text-gray-400">{{ $t->created_at->format('d M Y H:i') }}</span>
                                </div>
                            </div>
                        </td>
                        <td class="px-4 py-1.5 hidden lg:table-cell">{{ ($isPemasangan || $isSurvei) ? '—' : $t->title }}</td>
                        <td class="px-4 py-1.5 hidden md:table-cell">
                            <span class="inline-block px-2 py-0.5 text-xs rounded {{ $typeBadge }}">{{ $typeLabel }}</span>
                        </td>
                        <td class="px-4 py-1.5 align-top md:align-middle"><span class="px-2 py-0.5 text-xs rounded {{ $t->status_color }}">{{ ucfirst($t->status) }}</span></td>
                        <td class="px-4 py-1.5 text-xs text-gray-500 hidden lg:table-cell">{{ $t->created_at->format('d M Y H:i') }}</td>
                        <td class="px-4 py-1.5 text-right align-top md:align-middle">
                            <a href="{{ $ticketUrl }}"
                               class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-medium rounded-lg bg-blue-50 text-blue-700 border border-blue-200 hover:bg-blue-100">
                                <i class="fas fa-eye"></i> <span class="hidden sm:inline">Detail</span>
                            </a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center py-8 text-gray-400">Belum ada tiket.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="px-4 py-3 border-t border-gray-100 flex flex-col md:flex-row items-start md:items-center justify-between gap-2">
        <div class="text-xs text-gray-500">
            Menampilkan <b>{{ $tickets->firstItem() ?? 0 }}</b>–<b>{{ $tickets->lastItem() ?? 0 }}</b> dari <b>{{ $tickets->total() }}</b>
            · Halaman {{ $tickets->currentPage() }} / {{ max(1, $tickets->lastPage()) }}
        </div>
        <div>{{ $tickets->onEachSide(1)->links() }}</div>
    </div>
</div>
@endsection
