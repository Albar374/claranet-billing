@extends('layouts.app')
@section('title', 'Kesehatan Integrasi')
@section('breadcrumb')
<span class="text-gray-400">Monitoring</span>
<i class="fas fa-chevron-right text-gray-300 text-xs"></i>
<span class="text-gray-600">Kesehatan Integrasi</span>
@endsection

@section('content')
@php
    $__st = \App\Support\Features\IntegrationHealth\IntegrationHealth::STATUSES;
    $__cp = \App\Support\Features\IntegrationHealth\IntegrationHealth::COMPONENTS;
    $__dt = fn ($v) => $v ? \Illuminate\Support\Carbon::parse($v)->timezone('Asia/Jakarta')->format('d/m/Y H:i') : '—';
@endphp
<div class="space-y-5" x-data="{ showSettings: {{ $enabled ? 'false' : 'true' }} }">

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Kesehatan Integrasi</h1>
            <p class="text-gray-500 text-sm mt-1">Pemeriksaan harian payment gateway, WhatsApp, RADIUS, MikroTik, OLT, dan GenieACS. Staf diberi notifikasi hanya saat status berubah.</p>
        </div>
        @if($canEdit)
        <div class="flex items-center gap-2">
            @if($enabled && $ready)
            <form method="POST" action="{{ route('integration-health.run') }}" x-data="{ busy: false }" @submit="busy = true">
                @csrf
                <button type="submit" :disabled="busy" class="inline-flex items-center gap-2 px-4 py-2.5 bg-blue-600 hover:bg-blue-700 disabled:opacity-60 text-white text-sm font-semibold rounded-xl transition-colors">
                    <i class="fas" :class="busy ? 'fa-spinner fa-spin' : 'fa-stethoscope'"></i> <span x-text="busy ? 'Memeriksa…' : 'Periksa sekarang'">Periksa sekarang</span>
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
    <div class="bg-green-50 border border-green-200 text-green-700 px-4 py-3 rounded-xl text-sm flex items-center gap-2"><i class="fas fa-check-circle"></i> {{ session('success') }}</div>
    @endif
    @if(session('error'))
    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-sm flex items-center gap-2"><i class="fas fa-circle-exclamation"></i> {{ session('error') }}</div>
    @endif
    @if($errors->any())
    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-sm">{{ $errors->first() }}</div>
    @endif

    @if($canEdit)
    <form x-show="showSettings" x-cloak method="POST" action="{{ route('integration-health.settings.update') }}"
          class="bg-white rounded-xl shadow-sm border border-gray-100 p-5 space-y-4">
        @csrf @method('PUT')
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 text-sm">
            <div class="space-y-2">
                <label class="flex items-center gap-2"><input type="checkbox" name="health_enabled" value="1" class="rounded" @checked($settings['health_enabled'])> Aktifkan Kesehatan Integrasi (termasuk pemeriksaan harian terjadwal)</label>
                <p class="text-xs text-gray-500">Pemeriksaan tidak mengirim pesan / membuat transaksi: payment gateway & WhatsApp non-lokal hanya dicek kelengkapan konfigurasinya; RADIUS, MikroTik, OLT, GenieACS dicoba koneksinya dengan batas waktu singkat.</p>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <label class="block">
                    <span class="text-gray-600">Jam harian</span>
                    <input type="time" name="health_daily_time" value="{{ $settings['health_daily_time'] }}" class="mt-1 w-full border border-gray-200 rounded-lg px-3 py-2">
                </label>
                <label class="block">
                    <span class="text-gray-600">Simpan riwayat (hari)</span>
                    <input type="number" name="health_retention_days" min="1" max="365" value="{{ $settings['health_retention_days'] }}" class="mt-1 w-full border border-gray-200 rounded-lg px-3 py-2">
                </label>
                <label class="block">
                    <span class="text-gray-600">Maks. perangkat/perusahaan</span>
                    <input type="number" name="health_max_devices" min="1" max="200" value="{{ $settings['health_max_devices'] }}" class="mt-1 w-full border border-gray-200 rounded-lg px-3 py-2">
                </label>
            </div>
        </div>
        <div class="flex justify-end">
            <button type="submit" class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold rounded-xl">Simpan</button>
        </div>
    </form>
    @endif

    @if(!$enabled)
    <div class="bg-amber-50 border border-amber-200 text-amber-800 px-4 py-3 rounded-xl text-sm">
        <i class="fas fa-power-off mr-1"></i> Fitur Kesehatan Integrasi sedang <b>nonaktif</b> — tidak ada pemeriksaan terjadwal. {{ $canEdit ? 'Aktifkan lewat Pengaturan.' : '' }}
    </div>
    @elseif(!$ready)
    <div class="bg-white rounded-xl shadow-sm border border-gray-100 px-6 py-14 text-center text-gray-500">
        <i class="fas fa-database text-3xl text-gray-300 mb-3"></i>
        <p>Tabel riwayat pemeriksaan belum tersedia. Jalankan migrasi terlebih dahulu.</p>
    </div>
    @else

    <div class="grid grid-cols-3 gap-3">
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4"><div class="text-xs text-gray-500">Normal</div><div class="text-2xl font-bold text-green-600">{{ $counts['ok'] }}</div></div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4"><div class="text-xs text-gray-500">Gagal</div><div class="text-2xl font-bold {{ $counts['fail'] ? 'text-red-600' : 'text-gray-800' }}">{{ $counts['fail'] }}</div></div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4"><div class="text-xs text-gray-500">Tidak dipakai</div><div class="text-2xl font-bold text-gray-500">{{ $counts['skip'] }}</div></div>
    </div>

    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <div class="flex flex-wrap items-center justify-between gap-2 px-5 py-4 border-b border-gray-100">
            <h3 class="font-semibold text-gray-800"><i class="fas fa-heart-pulse text-red-500 mr-1"></i> Status terakhir</h3>
            @unless(auth()->user()?->hidesNominal())
            <a href="{{ route('integration-health.export') }}" title="Seluruh riwayat pemeriksaan dalam masa simpan"
               class="inline-flex items-center gap-2 px-3 py-1.5 bg-green-600 hover:bg-green-700 text-white text-xs font-semibold rounded-lg">
                <i class="fas fa-file-excel"></i> Ekspor Excel
            </a>
            @endunless
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-gray-500 text-xs uppercase">
                    <tr>
                        <th class="text-left px-5 py-2">Integrasi</th>
                        <th class="text-left px-3 py-2">Status</th>
                        <th class="text-left px-3 py-2">Pesan</th>
                        <th class="text-right px-3 py-2">Waktu</th>
                        <th class="text-left px-3 py-2">Diperiksa</th>
                        <th class="text-right px-5 py-2"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($latest as $r)
                    <tr class="{{ $key === $r->check_key ? 'bg-blue-50' : '' }}">
                        <td class="px-5 py-2.5">
                            <div class="font-medium text-gray-800"><i class="fas {{ $__cp[$r->component]['icon'] ?? 'fa-plug' }} text-gray-400 mr-1"></i>{{ $r->label }}</div>
                            <div class="text-xs text-gray-400">{{ $__cp[$r->component]['label'] ?? $r->component }}</div>
                        </td>
                        <td class="px-3 py-2.5"><span class="inline-flex px-2 py-0.5 rounded-full text-xs font-medium {{ $__st[$r->status]['class'] ?? '' }}">{{ $__st[$r->status]['label'] ?? $r->status }}</span></td>
                        <td class="px-3 py-2.5 text-gray-600">{{ $r->message }}</td>
                        <td class="px-3 py-2.5 text-right text-gray-500 whitespace-nowrap">{{ $r->latency_ms !== null ? number_format($r->latency_ms) . ' ms' : '—' }}</td>
                        <td class="px-3 py-2.5 text-gray-500 whitespace-nowrap">{{ $__dt($r->checked_at) }}<div class="text-xs text-gray-400">{{ $r->source === 'manual' ? 'manual' : 'terjadwal' }}</div></td>
                        <td class="px-5 py-2.5 text-right"><a href="{{ route('integration-health.index', ['key' => $r->check_key]) }}#riwayat" class="text-blue-600 hover:underline text-xs whitespace-nowrap">Riwayat</a></td>
                    </tr>
                    @empty
                    <tr><td colspan="6" class="px-5 py-10 text-center text-gray-400">Belum ada hasil pemeriksaan. {{ $canEdit ? 'Klik "Periksa sekarang".' : '' }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @if($key !== '')
    <div id="riwayat" class="bg-white rounded-xl shadow-sm border border-gray-100">
        <div class="flex items-center justify-between px-5 py-4 border-b border-gray-100">
            <h3 class="font-semibold text-gray-800"><i class="fas fa-clock-rotate-left text-gray-500 mr-1"></i> Riwayat: {{ $history[0]->label ?? $key }}</h3>
            <div class="flex items-center gap-3">
                @unless(auth()->user()?->hidesNominal())
                <a href="{{ route('integration-health.export', ['key' => $key]) }}" class="inline-flex items-center gap-1 text-xs text-green-700 hover:underline"><i class="fas fa-file-excel"></i> Ekspor Excel</a>
                @endunless
                <a href="{{ route('integration-health.index') }}" class="text-xs text-gray-500 hover:underline">Tutup</a>
            </div>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-gray-500 text-xs uppercase">
                    <tr><th class="text-left px-5 py-2">Waktu</th><th class="text-left px-3 py-2">Status</th><th class="text-left px-3 py-2">Pesan</th><th class="text-right px-5 py-2">Durasi</th></tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($history as $h)
                    <tr>
                        <td class="px-5 py-2 text-gray-500 whitespace-nowrap">{{ $__dt($h->checked_at) }} @if($h->changed)<span class="ml-1 text-xs px-1.5 py-0.5 rounded bg-amber-100 text-amber-700">berubah</span>@endif</td>
                        <td class="px-3 py-2"><span class="inline-flex px-2 py-0.5 rounded-full text-xs font-medium {{ $__st[$h->status]['class'] ?? '' }}">{{ $__st[$h->status]['label'] ?? $h->status }}</span></td>
                        <td class="px-3 py-2 text-gray-600">{{ $h->message }}</td>
                        <td class="px-5 py-2 text-right text-gray-500">{{ $h->latency_ms !== null ? number_format($h->latency_ms) . ' ms' : '—' }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="4" class="px-5 py-8 text-center text-gray-400">Belum ada riwayat.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    @endif

    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <div class="px-5 py-4 border-b border-gray-100">
            <h3 class="font-semibold text-gray-800"><i class="fas fa-right-left text-amber-500 mr-1"></i> Perubahan status terbaru</h3>
        </div>
        <ul class="divide-y divide-gray-100 text-sm">
            @forelse($changes as $c)
            <li class="px-5 py-2.5 flex flex-wrap items-center gap-2">
                <span class="text-gray-500 whitespace-nowrap">{{ $__dt($c->checked_at) }}</span>
                <span class="font-medium text-gray-800">{{ $c->label }}</span>
                <span class="inline-flex px-2 py-0.5 rounded-full text-xs font-medium {{ $__st[$c->status]['class'] ?? '' }}">{{ $c->status === 'ok' ? 'Pulih' : 'Gagal' }}</span>
                <span class="text-gray-500">{{ $c->message }}</span>
            </li>
            @empty
            <li class="px-5 py-8 text-center text-gray-400">Belum ada perubahan status.</li>
            @endforelse
        </ul>
    </div>

    @endif
</div>
@endsection
