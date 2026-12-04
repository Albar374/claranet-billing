@extends('layouts.app')
@section('title', 'Perawatan Berkala Aset')
@section('breadcrumb')
<span class="text-gray-400"><i class="fas fa-calendar-check mr-1"></i> Perawatan Berkala</span>
@endsection

@section('content')
@php
    $inp = 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500';
@endphp
<div class="space-y-5">

    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Perawatan Berkala Aset</h1>
            <p class="text-gray-500 text-sm mt-1">Jadwal perawatan rutin POP, ODC, ODP, router, OLT, genset/UPS/tower. Tugas dibuat otomatis {{ $settings['maintenance_lead_days'] }} hari sebelum jatuh tempo, teknisi mengisi checklist (dengan foto &amp; nilai ukur), lalu jadwal maju ke periode berikutnya.</p>
        </div>
        @if($canManage)
        <a href="{{ route('maintenance.plans.create') }}" class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700">
            <i class="fas fa-plus"></i> Rencana Baru
        </a>
        @endif
    </div>

    @include('features.maintenance.admin._nav', ['current' => 'dashboard'])

    @unless($settings['maintenance_enabled'])
    <div class="px-4 py-2.5 bg-yellow-50 border border-yellow-200 text-yellow-800 text-sm rounded-xl">
        <i class="fas fa-circle-info mr-1"></i> Fitur Perawatan Berkala sedang <b>nonaktif</b> — tugas belum dibuat otomatis, menu <b>Tugas Perawatan</b> teknisi disembunyikan dan checklist belum bisa diisi. Rencana tetap bisa disiapkan di sini.
    </div>
    @endunless

    <div class="grid grid-cols-2 lg:grid-cols-5 gap-3">
        @foreach([
            ['Rencana Aktif', number_format($summary['plans_active']), 'text-gray-800'],
            ['Tugas Terjadwal', number_format($summary['pending']), 'text-blue-600'],
            ['Terlambat', number_format($summary['overdue']), $summary['overdue'] > 0 ? 'text-red-600' : 'text-gray-800'],
            ['Selesai Bulan Ini', number_format($summary['done_month']), 'text-green-600'],
            ['Kepatuhan Bulan Ini', $summary['compliance'] === null ? '—' : number_format($summary['compliance'], 1, ',', '.') . '%', 'text-gray-800'],
        ] as [$label, $val, $cls])
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm px-4 py-3">
            <p class="text-xs text-gray-500">{{ $label }}</p>
            <p class="text-lg font-bold {{ $cls }}">{{ $val }}</p>
        </div>
        @endforeach
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
        {{-- Terlambat --}}
        <div class="bg-white rounded-xl shadow-sm border border-gray-100">
            <div class="px-5 py-3 border-b border-gray-100 flex items-center justify-between">
                <h2 class="font-semibold text-gray-800"><i class="fas fa-triangle-exclamation text-red-500 mr-1"></i> Terlambat</h2>
                <a href="{{ route('maintenance.tasks', ['status' => 'overdue']) }}" class="text-xs text-blue-600 hover:underline">Semua</a>
            </div>
            <div class="divide-y divide-gray-100">
                @forelse($overdue as $t)
                <a href="{{ route('maintenance.tasks.show', $t->id) }}" class="flex items-center justify-between gap-3 px-5 py-3 hover:bg-gray-50">
                    <div class="min-w-0">
                        <p class="text-sm font-medium text-gray-800 truncate">{{ $t->title }}</p>
                        <p class="text-xs text-gray-500 truncate">{{ $t->assetTypeLabel() }} · {{ $t->asset_label ?: '-' }} · {{ $t->assigneeLabel() }}</p>
                    </div>
                    <div class="text-right shrink-0">
                        <p class="text-xs text-red-600 font-semibold">{{ $t->due_date->format('d/m/Y') }}</p>
                        <p class="text-xs text-gray-400">{{ (int) $t->due_date->diffInDays(now()->startOfDay()) }} hari</p>
                    </div>
                </a>
                @empty
                <p class="px-5 py-6 text-center text-sm text-gray-400">Tidak ada tugas terlambat.</p>
                @endforelse
            </div>
        </div>

        {{-- Mendatang --}}
        <div class="bg-white rounded-xl shadow-sm border border-gray-100">
            <div class="px-5 py-3 border-b border-gray-100 flex items-center justify-between">
                <h2 class="font-semibold text-gray-800"><i class="fas fa-clock text-blue-500 mr-1"></i> Tugas Terjadwal</h2>
                <a href="{{ route('maintenance.tasks', ['status' => 'pending']) }}" class="text-xs text-blue-600 hover:underline">Semua</a>
            </div>
            <div class="divide-y divide-gray-100">
                @forelse($upcoming as $t)
                <a href="{{ route('maintenance.tasks.show', $t->id) }}" class="flex items-center justify-between gap-3 px-5 py-3 hover:bg-gray-50">
                    <div class="min-w-0">
                        <p class="text-sm font-medium text-gray-800 truncate">{{ $t->title }}</p>
                        <p class="text-xs text-gray-500 truncate">{{ $t->assetTypeLabel() }} · {{ $t->asset_label ?: '-' }} · {{ $t->assigneeLabel() }}</p>
                    </div>
                    <p class="text-xs text-gray-600 shrink-0">{{ $t->due_date->format('d/m/Y') }}</p>
                </a>
                @empty
                <p class="px-5 py-6 text-center text-sm text-gray-400">Belum ada tugas terjadwal.</p>
                @endforelse
            </div>
            @if($nextPlans->isNotEmpty())
            <div class="px-5 py-3 border-t border-gray-100 bg-gray-50 rounded-b-xl">
                <p class="text-xs font-semibold text-gray-500 uppercase mb-2">Jatuh tempo 30 hari ke depan (tugas belum dibuat)</p>
                <ul class="space-y-1">
                    @foreach($nextPlans as $p)
                    <li class="flex justify-between text-xs text-gray-600"><span class="truncate">{{ $p->name }} — {{ $p->asset_label }}</span><span class="shrink-0 ml-2">{{ $p->next_due_at->format('d/m/Y') }}</span></li>
                    @endforeach
                </ul>
            </div>
            @endif
        </div>
    </div>

    {{-- Kepatuhan per bulan --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <div class="px-5 py-3 border-b border-gray-100 flex flex-wrap items-start justify-between gap-2">
            <div>
                <h2 class="font-semibold text-gray-800"><i class="fas fa-chart-column text-blue-500 mr-1"></i> Kepatuhan per Bulan</h2>
                <p class="text-xs text-gray-500">Per bulan jatuh tempo, tanpa tugas dibatalkan. Kepatuhan = selesai tepat waktu (tanggal selesai &le; jatuh tempo) ÷ total tugas.</p>
            </div>
            @if(\Illuminate\Support\Facades\Route::has('maintenance.export-compliance') && !auth()->user()?->hidesNominal())
            <a href="{{ route('maintenance.export-compliance', ['months' => 12]) }}" class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-lg border border-green-200 text-green-700 bg-white hover:bg-green-50"><i class="fas fa-file-excel"></i> Ekspor Excel</a>
            @endif
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                    <tr>
                        <th class="px-4 py-3 text-left">Bulan</th>
                        <th class="px-4 py-3 text-center">Tugas</th>
                        <th class="px-4 py-3 text-center">Selesai</th>
                        <th class="px-4 py-3 text-center">Tepat Waktu</th>
                        <th class="px-4 py-3 text-center">Terlambat Belum Selesai</th>
                        <th class="px-4 py-3 text-left w-1/3">Kepatuhan</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach($compliance as $c)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-2.5 text-gray-800">{{ $c['label'] }}</td>
                        <td class="px-4 py-2.5 text-center">{{ $c['total'] }}</td>
                        <td class="px-4 py-2.5 text-center">{{ $c['done'] }}</td>
                        <td class="px-4 py-2.5 text-center text-green-700">{{ $c['on_time'] }}</td>
                        <td class="px-4 py-2.5 text-center {{ $c['late_open'] > 0 ? 'text-red-600 font-semibold' : 'text-gray-500' }}">{{ $c['late_open'] }}</td>
                        <td class="px-4 py-2.5">
                            @if($c['pct'] === null)
                            <span class="text-xs text-gray-400">—</span>
                            @else
                            @php $bar = $c['pct'] >= 90 ? 'bg-green-500' : ($c['pct'] >= 70 ? 'bg-yellow-500' : 'bg-red-500'); @endphp
                            <div class="flex items-center gap-2">
                                <div class="flex-1 h-2 bg-gray-100 rounded-full overflow-hidden"><div class="h-2 {{ $bar }}" style="width: {{ min(100, $c['pct']) }}%"></div></div>
                                <span class="text-xs font-semibold text-gray-700 w-12 text-right">{{ number_format($c['pct'], 1, ',', '.') }}%</span>
                            </div>
                            @endif
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    {{-- Pengaturan --}}
    @if($canManage)
    <form method="POST" action="{{ route('maintenance.settings.update') }}" class="bg-white rounded-xl border border-gray-100 shadow-sm p-5 space-y-4">
        @csrf
        <h2 class="font-semibold text-gray-800"><i class="fas fa-sliders text-blue-500 mr-1"></i> Pengaturan</h2>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <label class="flex items-start gap-3 text-sm text-gray-700">
                <input type="checkbox" name="maintenance_enabled" value="1" class="mt-1 rounded" @checked($settings['maintenance_enabled'])>
                <span><b>Aktifkan Perawatan Berkala</b><br><span class="text-xs text-gray-500">Buat tugas otomatis harian, tampilkan menu Tugas Perawatan di portal &amp; aplikasi teknisi.</span></span>
            </label>
            <label class="flex items-start gap-3 text-sm text-gray-700">
                <input type="checkbox" name="maintenance_notify_admin" value="1" class="mt-1 rounded" @checked($settings['maintenance_notify_admin'])>
                <span><b>Notifikasi admin saat terlambat</b><br><span class="text-xs text-gray-500">Ringkasan tugas yang lewat jatuh tempo ke Administrator &amp; pengelola Perawatan Berkala.</span></span>
            </label>
            <label class="flex items-start gap-3 text-sm text-gray-700">
                <input type="checkbox" name="maintenance_ticket_enabled" value="1" class="mt-1 rounded" @checked($settings['maintenance_ticket_enabled'])>
                <span><b>Tiket perbaikan dari item "Tidak OK"</b><br><span class="text-xs text-gray-500">Teknisi dapat langsung membuat Tiket Gangguan (tanpa pelanggan) dari butir checklist yang bermasalah.</span></span>
            </label>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Buat tugas H- (hari sebelum jatuh tempo)</label>
                <input type="number" name="maintenance_lead_days" min="0" max="60" value="{{ $settings['maintenance_lead_days'] }}" class="{{ $inp }} max-w-[8rem]">
            </div>
        </div>
        <button type="submit" class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700"><i class="fas fa-floppy-disk"></i> Simpan Pengaturan</button>
    </form>
    @endif
</div>
@endsection
