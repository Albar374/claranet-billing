@extends('layouts.app')
@section('title', 'Kualitas Koneksi')
@section('breadcrumb')
<span class="text-gray-400">Monitoring</span>
<i class="fas fa-chevron-right text-gray-300 text-xs"></i>
<span class="text-gray-600">Kualitas Koneksi</span>
@endsection

@section('content')
@php
    $__badge = [
        'green' => 'bg-green-100 text-green-700', 'blue' => 'bg-blue-100 text-blue-700',
        'amber' => 'bg-amber-100 text-amber-700', 'red' => 'bg-red-100 text-red-700', 'gray' => 'bg-gray-100 text-gray-600',
    ];
@endphp
<div class="space-y-5" x-data="{ showSettings: false }">

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Kualitas Koneksi</h1>
            <p class="text-gray-500 text-sm mt-1">Deteksi koneksi pelanggan tidak stabil dari RADIUS accounting sebelum pelanggan komplain</p>
        </div>
        @if($canEdit)
        <div class="flex items-center gap-2">
            @if($ready && $enabled)
            <form method="POST" action="{{ route('quality.scan') }}">
                @csrf
                <button type="submit" class="inline-flex items-center gap-2 px-4 py-2.5 bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold rounded-xl transition-colors">
                    <i class="fas fa-magnifying-glass-chart"></i> Pindai sekarang
                </button>
            </form>
            @endif
            <button type="button" @click="showSettings = !showSettings"
                    class="inline-flex items-center gap-2 px-4 py-2.5 bg-white border border-gray-200 hover:bg-gray-50 text-gray-700 text-sm font-semibold rounded-xl transition-colors">
                <i class="fas fa-gear"></i> Pengaturan
            </button>
        </div>
        @endif
    </div>

    @if(session('success'))
    <div class="bg-green-50 border border-green-200 text-green-700 px-4 py-3 rounded-xl text-sm flex items-center gap-2">
        <i class="fas fa-check-circle"></i> {{ session('success') }}
    </div>
    @endif
    @if(session('error'))
    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-sm flex items-center gap-2">
        <i class="fas fa-circle-exclamation"></i> {{ session('error') }}
    </div>
    @endif
    @if($errors->any())
    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-sm">{{ $errors->first() }}</div>
    @endif

    @if(!$enabled)
    <div class="bg-amber-50 border border-amber-200 text-amber-800 px-4 py-3 rounded-xl text-sm">
        <i class="fas fa-power-off mr-1"></i> Fitur Kualitas Koneksi sedang <b>nonaktif</b> — panel, API aplikasi, dan pemindaian otomatis tidak berjalan.
    </div>
    @elseif(!$available)
    <div class="bg-amber-50 border border-amber-200 text-amber-800 px-4 py-3 rounded-xl text-sm">
        <i class="fas fa-plug-circle-xmark mr-1"></i> Server RADIUS belum aktif / tidak terjangkau — data sesi belum tersedia. Atur di menu RADIUS › Koneksi Server.
    </div>
    @endif

    {{-- Pengaturan --}}
    @if($canEdit)
    <form x-show="showSettings" x-cloak method="POST" action="{{ route('quality.settings.update') }}"
          class="bg-white rounded-xl shadow-sm border border-gray-100 p-5 space-y-4">
        @csrf @method('PUT')
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <div class="space-y-3 text-sm">
                <label class="flex items-center gap-2"><input type="checkbox" name="quality_enabled" value="1" class="rounded" @checked($settings['quality_enabled'])> Aktifkan Kualitas Koneksi</label>
                <label class="flex items-center gap-2"><input type="checkbox" name="quality_auto_ticket" value="1" class="rounded" @checked($settings['quality_auto_ticket'])> Buat tiket gangguan otomatis saat terdeteksi (sumber "Deteksi otomatis")</label>
                <label class="flex items-center gap-2"><input type="checkbox" name="quality_notify_customer" value="1" class="rounded" @checked($settings['quality_notify_customer'])> Kirim notifikasi aplikasi ke pelanggan ("Kami mendeteksi koneksi Anda tidak stabil, tim sedang memeriksa")</label>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-sm">
                <label class="block">
                    <span class="text-gray-600">Minimal putus</span>
                    <input type="number" name="quality_flap_threshold" min="2" max="100" value="{{ $settings['quality_flap_threshold'] }}" class="mt-1 w-full border border-gray-200 rounded-lg px-3 py-2">
                </label>
                <label class="block">
                    <span class="text-gray-600">Dalam (jam)</span>
                    <input type="number" name="quality_flap_window_hours" min="1" max="72" value="{{ $settings['quality_flap_window_hours'] }}" class="mt-1 w-full border border-gray-200 rounded-lg px-3 py-2">
                </label>
                <label class="block">
                    <span class="text-gray-600">Offline lama (jam, 0 = mati)</span>
                    <input type="number" name="quality_long_offline_hours" min="0" max="720" value="{{ $settings['quality_long_offline_hours'] }}" class="mt-1 w-full border border-gray-200 rounded-lg px-3 py-2">
                </label>
                <p class="sm:col-span-3 text-xs text-gray-500">Pemindaian berjalan tiap 15 menit. Pelanggan yang sudah punya tiket gangguan terbuka atau berada di area insiden aktif tidak dibuatkan peringatan.</p>
            </div>
        </div>
        <div class="flex justify-end">
            <button type="submit" class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold rounded-xl">Simpan</button>
        </div>
    </form>
    @endif

    @if(!$ready)
    <div class="bg-white rounded-xl shadow-sm border border-gray-100 px-6 py-14 text-center text-gray-500">
        <i class="fas fa-database text-3xl text-gray-300 mb-3"></i>
        <p>Tabel peringatan kualitas belum tersedia. Jalankan migrasi terlebih dahulu.</p>
    </div>
    @else

    {{-- Peringatan --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <div class="flex flex-wrap items-center justify-between gap-2 px-5 py-4 border-b border-gray-100">
            <h3 class="font-semibold text-gray-800"><i class="fas fa-triangle-exclamation text-amber-500 mr-1"></i> Peringatan</h3>
            <div class="flex gap-1 text-xs">
                @foreach(\App\Models\QualityAlert::STATUSES as $k => $s)
                <a href="{{ route('quality.index', ['status' => $k]) }}"
                   class="px-3 py-1.5 rounded-lg {{ $status === $k ? 'bg-gray-800 text-white' : 'bg-gray-100 text-gray-600 hover:bg-gray-200' }}">
                    {{ $s['label'] }} ({{ (int) ($counts[$k] ?? 0) }})
                </a>
                @endforeach
                @unless(auth()->user()?->hidesNominal())
                <a href="{{ route('quality.export', ['status' => $status]) }}"
                   class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg bg-green-600 hover:bg-green-700 text-white font-semibold">
                    <i class="fas fa-file-excel"></i> Ekspor Excel
                </a>
                @endunless
            </div>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-gray-500 text-xs uppercase">
                    <tr>
                        <th class="text-left px-5 py-2">Pelanggan</th>
                        <th class="text-left px-3 py-2">Jenis</th>
                        <th class="text-left px-3 py-2">Rincian</th>
                        <th class="text-left px-3 py-2">Terdeteksi</th>
                        <th class="text-left px-3 py-2">Status</th>
                        <th class="text-right px-5 py-2">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($alerts as $a)
                    <tr>
                        <td class="px-5 py-2.5">
                            @if($a->customer)
                            <a href="{{ route('customers.show', $a->customer_id) }}" class="text-blue-600 hover:underline font-medium">{{ $a->customer->name }}</a>
                            <div class="text-xs text-gray-400 font-mono">{{ $a->customer->customer_id }} · {{ $a->customer->pppoe_username }}</div>
                            @else
                            <span class="text-gray-400">Pelanggan #{{ $a->customer_id }}</span>
                            @endif
                        </td>
                        <td class="px-3 py-2.5">{{ $a->typeLabel() }}</td>
                        <td class="px-3 py-2.5 text-gray-600">{{ $a->summary() }}</td>
                        <td class="px-3 py-2.5 text-gray-500 whitespace-nowrap">{{ $a->created_at?->format('d/m/Y H:i') }}</td>
                        <td class="px-3 py-2.5">
                            <span class="inline-flex px-2 py-0.5 rounded-full text-xs font-medium {{ $a->statusBadge() }}">{{ $a->statusLabel() }}</span>
                            @if($a->ticket)
                            <a href="{{ route('tickets.detail', $a->ticket_id) }}" class="block text-xs text-blue-600 hover:underline mt-0.5">{{ $a->ticket->ticket_number }}</a>
                            @endif
                        </td>
                        <td class="px-5 py-2.5 text-right whitespace-nowrap">
                            @if($canEdit && $a->status === 'open')
                            <form method="POST" action="{{ route('quality.ticket', $a->id) }}" class="inline">
                                @csrf
                                <button type="submit" class="px-2.5 py-1.5 bg-blue-50 text-blue-700 text-xs font-medium rounded-lg hover:bg-blue-100"><i class="fas fa-ticket mr-1"></i>Buat tiket</button>
                            </form>
                            <form method="POST" action="{{ route('quality.dismiss', $a->id) }}" class="inline">
                                @csrf
                                <button type="submit" class="px-2.5 py-1.5 bg-gray-100 text-gray-600 text-xs font-medium rounded-lg hover:bg-gray-200">Abaikan</button>
                            </form>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="6" class="px-5 py-10 text-center text-gray-400">Tidak ada peringatan pada status ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($alerts && $alerts->hasPages())
        <div class="px-5 py-3 border-t border-gray-100">{{ $alerts->links() }}</div>
        @endif
    </div>
    @endif

    {{-- Skor terburuk --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <div class="flex flex-wrap items-start justify-between gap-2 px-5 py-4 border-b border-gray-100">
            <div>
                <h3 class="font-semibold text-gray-800"><i class="fas fa-chart-line text-red-500 mr-1"></i> Pelanggan dengan skor terburuk (7 hari)</h3>
                <p class="text-xs text-gray-500 mt-0.5">Kandidat: pelanggan dengan putus terbanyak 7 hari terakhir (minimal 3×).</p>
            </div>
            @if(count($worst) && !auth()->user()?->hidesNominal())
            <a href="{{ route('quality.export-skor') }}" title="Hingga 100 pelanggan dengan skor terburuk"
               class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg bg-green-600 hover:bg-green-700 text-white text-xs font-semibold">
                <i class="fas fa-file-excel"></i> Ekspor Excel
            </a>
            @endif
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-gray-500 text-xs uppercase">
                    <tr>
                        <th class="text-left px-5 py-2">Pelanggan</th>
                        <th class="text-left px-3 py-2">Skor</th>
                        <th class="text-left px-3 py-2">Status</th>
                        <th class="text-right px-3 py-2">Putus 24 jam</th>
                        <th class="text-right px-3 py-2">Putus 7 hari</th>
                        <th class="text-right px-5 py-2">Uptime 7 hari</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($worst as $w)
                    @php $q = $w['quality']; $cu = $w['customer']; @endphp
                    <tr>
                        <td class="px-5 py-2.5">
                            <a href="{{ route('customers.show', $cu->id) }}" class="text-blue-600 hover:underline font-medium">{{ $cu->name }}</a>
                            <div class="text-xs text-gray-400 font-mono">{{ $cu->customer_id }} · {{ $cu->pppoe_username }}</div>
                        </td>
                        <td class="px-3 py-2.5">
                            <span class="inline-flex px-2 py-0.5 rounded-full text-xs font-medium {{ $__badge[$q['color'] ?? 'gray'] ?? $__badge['gray'] }}">{{ $q['score'] ?? '–' }} · {{ $q['label'] ?? '-' }}</span>
                        </td>
                        <td class="px-3 py-2.5">{{ ['online' => 'Online', 'offline' => 'Offline'][$q['status'] ?? ''] ?? 'Tidak diketahui' }}</td>
                        <td class="px-3 py-2.5 text-right">{{ (int) ($q['disconnects_1d'] ?? 0) }}×</td>
                        <td class="px-3 py-2.5 text-right">{{ (int) ($q['disconnects_7d'] ?? 0) }}×</td>
                        <td class="px-5 py-2.5 text-right">{{ isset($q['uptime_pct_7d']) && $q['uptime_pct_7d'] !== null ? number_format($q['uptime_pct_7d'], 1, ',', '.') . '%' : '–' }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="6" class="px-5 py-10 text-center text-gray-400">{{ $available ? 'Tidak ada pelanggan dengan putus ≥ 3× dalam 7 hari terakhir.' : 'Belum ada data.' }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <details class="px-5 py-3 border-t border-gray-100 text-xs text-gray-500">
            <summary class="cursor-pointer">Cara hitung skor</summary>
            <ul class="list-disc pl-4 mt-2 space-y-0.5">
                @foreach(\App\Support\Features\Quality\ConnectionQuality::RULES as $r)<li>{{ $r }}</li>@endforeach
            </ul>
        </details>
    </div>
</div>
@endsection
