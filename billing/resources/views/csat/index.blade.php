@extends('layouts.app')
@section('title', 'Survei Kepuasan')
@section('breadcrumb')
<span class="text-gray-400">Tiket</span>
<i class="fas fa-chevron-right text-gray-300 text-xs"></i>
<span class="text-gray-600">Survei Kepuasan</span>
@endsection

@section('content')
<div class="space-y-5" x-data="{ showSettings: false }">

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Survei Kepuasan</h1>
            <p class="text-gray-500 text-sm mt-1">CSAT per tiket gangguan/pemasangan yang ditutup &amp; NPS periodik pelanggan aktif</p>
        </div>
        @if($canEdit)
        <button type="button" @click="showSettings = !showSettings"
                class="inline-flex items-center gap-2 px-4 py-2.5 bg-white border border-gray-200 hover:bg-gray-50 text-gray-700 text-sm font-semibold rounded-xl transition-colors">
            <i class="fas fa-gear"></i> Pengaturan
        </button>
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

    @if($notReady)
    <div class="bg-white rounded-xl shadow-sm border border-gray-100 px-6 py-14 text-center text-gray-500">
        <i class="fas fa-database text-3xl text-gray-300 mb-3"></i>
        <p>Tabel survei belum tersedia. Jalankan migrasi terlebih dahulu.</p>
    </div>
    @else

    {{-- Pengaturan --}}
    @if($canEdit)
    <form x-show="showSettings" x-cloak method="POST" action="{{ route('csat.settings.update') }}"
          class="bg-white rounded-xl shadow-sm border border-gray-100 p-5 space-y-4">
        @csrf @method('PUT')
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <div class="space-y-3">
                <h3 class="font-semibold text-gray-800"><i class="fas fa-star text-amber-500 mr-1"></i> CSAT (per tiket)</h3>
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="csat_enabled" value="1" class="rounded" @checked($settings['csat_enabled'])> Kirim survei saat tiket ditutup</label>
                <div class="flex flex-wrap gap-4 text-sm">
                    <span class="text-gray-500">Jenis tiket:</span>
                    @foreach(\App\Support\Features\Csat::TYPE_LABELS as $k => $l)
                    <label class="flex items-center gap-2"><input type="checkbox" name="csat_ticket_types[]" value="{{ $k }}" class="rounded" @checked(in_array($k, $settings['csat_ticket_types'], true))> {{ $l }}</label>
                    @endforeach
                </div>
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="csat_send_wa" value="1" class="rounded" @checked($settings['csat_send_wa'])> Kirim link via WhatsApp (notifikasi portal selalu dikirim)</label>
                <div class="grid grid-cols-2 gap-3">
                    <label class="text-sm text-gray-600">Masa berlaku link (hari)
                        <input type="number" name="csat_expire_days" min="1" max="90" value="{{ $settings['csat_expire_days'] }}" class="mt-1 w-full border border-gray-200 rounded-lg px-3 py-2 text-sm">
                    </label>
                    <label class="text-sm text-gray-600">Rating rendah bila &lt;
                        <input type="number" name="csat_low_threshold" min="1" max="5" value="{{ $settings['csat_low_threshold'] }}" class="mt-1 w-full border border-gray-200 rounded-lg px-3 py-2 text-sm">
                    </label>
                </div>
                <label class="block text-sm text-gray-600">Template WA CSAT
                    <textarea name="csat_wa_template" rows="6" class="mt-1 w-full border border-gray-200 rounded-lg px-3 py-2 text-sm font-mono">{{ $settings['csat_wa_template'] }}</textarea>
                    <span class="text-xs text-gray-400">Variabel: {nama} {nomor_tiket} {jenis} {link} {nama_isp}</span>
                </label>
            </div>
            <div class="space-y-3">
                <h3 class="font-semibold text-gray-800"><i class="fas fa-gauge-high text-blue-500 mr-1"></i> NPS (bulanan)</h3>
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="nps_enabled" value="1" class="rounded" @checked($settings['nps_enabled'])> Kirim survei NPS bulanan (perintah <code class="text-xs bg-gray-100 px-1 rounded">survey:nps</code>)</label>
                <label class="block text-sm text-gray-600">Jumlah sampel pelanggan aktif per bulan
                    <input type="number" name="nps_sample_size" min="1" max="5000" value="{{ $settings['nps_sample_size'] }}" class="mt-1 w-full border border-gray-200 rounded-lg px-3 py-2 text-sm">
                </label>
                <label class="block text-sm text-gray-600">Template WA NPS
                    <textarea name="nps_wa_template" rows="6" class="mt-1 w-full border border-gray-200 rounded-lg px-3 py-2 text-sm font-mono">{{ $settings['nps_wa_template'] }}</textarea>
                    <span class="text-xs text-gray-400">Variabel: {nama} {link} {nama_isp}</span>
                </label>
            </div>
        </div>
        <div class="flex justify-end">
            <button class="inline-flex items-center gap-2 px-4 py-2.5 bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold rounded-xl"><i class="fas fa-save"></i> Simpan</button>
        </div>
    </form>
    @endif

    {{-- Filter --}}
    <form method="GET" class="bg-white rounded-xl shadow-sm border border-gray-100 p-4 flex flex-wrap items-end gap-3">
        <label class="text-xs text-gray-500">Dari
            <input type="date" name="from" value="{{ $filters['from'] }}" class="block mt-1 border border-gray-200 rounded-lg px-3 py-2 text-sm">
        </label>
        <label class="text-xs text-gray-500">Sampai
            <input type="date" name="to" value="{{ $filters['to'] }}" class="block mt-1 border border-gray-200 rounded-lg px-3 py-2 text-sm">
        </label>
        <label class="text-xs text-gray-500">Jenis tiket
            <select name="type" class="block mt-1 border border-gray-200 rounded-lg px-3 py-2 text-sm">
                <option value="">Semua</option>
                @foreach(\App\Support\Features\Csat::TYPE_LABELS as $k => $l)
                <option value="{{ $k }}" @selected($filters['type'] === $k)>{{ $l }}</option>
                @endforeach
            </select>
        </label>
        <label class="text-xs text-gray-500">Mitra
            <select name="reseller" class="block mt-1 border border-gray-200 rounded-lg px-3 py-2 text-sm">
                <option value="">Semua</option>
                <option value="0" @selected($filters['reseller'] === 0)>ISP (langsung)</option>
                @foreach($resellers as $r)
                <option value="{{ $r->id }}" @selected($filters['reseller'] === $r->id)>{{ $r->name }}</option>
                @endforeach
            </select>
        </label>
        <button class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold rounded-lg"><i class="fas fa-filter mr-1"></i> Terapkan</button>
        <a href="{{ route('csat.index') }}" class="px-4 py-2 text-sm text-gray-500 hover:text-gray-700">Reset</a>
        @unless(auth()->user()?->hidesNominal())
        <a href="{{ route('csat.export', request()->query()) }}" class="px-4 py-2 bg-green-600 hover:bg-green-700 text-white text-sm font-semibold rounded-lg"><i class="fas fa-file-excel mr-1"></i> Ekspor Excel</a>
        @endunless
    </form>

    {{-- KPI --}}
    @php
        $npsVal = $stats['nps'];
        $npsColor = $npsVal === null ? 'text-gray-400' : ($npsVal >= 30 ? 'text-green-600' : ($npsVal >= 0 ? 'text-amber-600' : 'text-red-600'));
    @endphp
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4">
            <p class="text-xs text-gray-500 uppercase tracking-wide">Rata-rata CSAT</p>
            <p class="text-3xl font-bold text-gray-800 mt-1">{{ $stats['csat_avg'] !== null ? number_format($stats['csat_avg'], 2, ',', '.') : '-' }}<span class="text-base text-gray-400 font-normal"> / 5</span></p>
            <p class="text-xs text-gray-400 mt-1"><i class="fas fa-star text-amber-400"></i> {{ $stats['csat_pct'] !== null ? $stats['csat_pct'] . '% puas (4-5★)' : 'belum ada respons' }}</p>
        </div>
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4">
            <p class="text-xs text-gray-500 uppercase tracking-wide">Respons CSAT</p>
            <p class="text-3xl font-bold text-gray-800 mt-1">{{ $stats['csat_responded'] }}<span class="text-base text-gray-400 font-normal"> / {{ $stats['csat_sent'] }}</span></p>
            <p class="text-xs text-gray-400 mt-1">Tingkat respons {{ $stats['csat_rate'] !== null ? $stats['csat_rate'] . '%' : '-' }}</p>
        </div>
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4">
            <p class="text-xs text-gray-500 uppercase tracking-wide">NPS</p>
            <p class="text-3xl font-bold mt-1 {{ $npsColor }}">{{ $npsVal !== null ? ($npsVal > 0 ? '+' : '') . $npsVal : '-' }}</p>
            <p class="text-xs text-gray-400 mt-1">{{ $stats['nps_responded'] }} / {{ $stats['nps_sent'] }} responden</p>
        </div>
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4">
            <p class="text-xs text-gray-500 uppercase tracking-wide">Komposisi NPS</p>
            <div class="flex items-center gap-3 mt-2 text-sm">
                <span class="text-green-600 font-semibold" title="Promotor (9-10)"><i class="fas fa-face-smile"></i> {{ $stats['nps_promoters'] }}</span>
                <span class="text-amber-600 font-semibold" title="Pasif (7-8)"><i class="fas fa-face-meh"></i> {{ $stats['nps_passives'] }}</span>
                <span class="text-red-600 font-semibold" title="Detraktor (0-6)"><i class="fas fa-face-frown"></i> {{ $stats['nps_detractors'] }}</span>
            </div>
            <p class="text-xs text-gray-400 mt-2">Promotor · Pasif · Detraktor</p>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
        {{-- Tren --}}
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5 lg:col-span-2">
            <h3 class="font-semibold text-gray-800 mb-3">Tren 12 Bulan</h3>
            <div class="relative h-64"><canvas id="csatTrend"></canvas></div>
        </div>
        {{-- Distribusi & aspek --}}
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5 space-y-4">
            <div>
                <h3 class="font-semibold text-gray-800 mb-3">Distribusi Rating</h3>
                @php $maxDist = max(1, max($stats['distribution'])); @endphp
                @foreach($stats['distribution'] as $star => $n)
                <div class="flex items-center gap-2 text-sm mb-1.5">
                    <span class="w-8 text-gray-600">{{ $star }} <i class="fas fa-star text-amber-400 text-xs"></i></span>
                    <div class="flex-1 bg-gray-100 rounded-full h-2.5 overflow-hidden">
                        <div class="h-2.5 rounded-full {{ $star >= 4 ? 'bg-green-500' : ($star == 3 ? 'bg-amber-400' : 'bg-red-500') }}" style="width: {{ round($n / $maxDist * 100) }}%"></div>
                    </div>
                    <span class="w-8 text-right text-gray-500">{{ $n }}</span>
                </div>
                @endforeach
            </div>
            <div>
                <h3 class="font-semibold text-gray-800 mb-2">Rata-rata per Aspek</h3>
                @foreach($stats['aspects'] as $a)
                <div class="flex justify-between text-sm py-1 border-b border-gray-50">
                    <span class="text-gray-600">{{ $a['label'] }}</span>
                    <span class="font-semibold text-gray-800">{{ $a['avg'] !== null ? number_format($a['avg'], 2, ',', '.') : '-' }}</span>
                </div>
                @endforeach
            </div>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
        @foreach([['Per Teknisi', 'fa-user-gear', $stats['per_technician']], ['Per Mitra', 'fa-handshake', $stats['per_mitra']]] as [$title, $icon, $rows])
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
            <div class="px-5 py-3 border-b border-gray-100 font-semibold text-gray-800"><i class="fas {{ $icon }} text-gray-400 mr-1"></i> {{ $title }}</div>
            <div class="overflow-x-auto max-h-80">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 text-gray-500 text-xs uppercase">
                        <tr><th class="px-4 py-2 text-left">Nama</th><th class="px-4 py-2 text-right">Rata-rata</th><th class="px-4 py-2 text-right">Respons</th><th class="px-4 py-2 text-right">Rendah</th></tr>
                    </thead>
                    <tbody class="divide-y divide-gray-50">
                        @forelse($rows as $r)
                        <tr>
                            <td class="px-4 py-2 text-gray-700">{{ $r['name'] }}</td>
                            <td class="px-4 py-2 text-right font-semibold {{ $r['avg'] >= 4 ? 'text-green-600' : ($r['avg'] >= 3 ? 'text-amber-600' : 'text-red-600') }}">{{ number_format($r['avg'], 2, ',', '.') }}</td>
                            <td class="px-4 py-2 text-right text-gray-500">{{ $r['n'] }}</td>
                            <td class="px-4 py-2 text-right {{ $r['low'] ? 'text-red-600' : 'text-gray-400' }}">{{ $r['low'] }}</td>
                        </tr>
                        @empty
                        <tr><td colspan="4" class="px-4 py-6 text-center text-gray-400">Belum ada data</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        @endforeach
    </div>

    {{-- Komentar negatif --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
        <div class="px-5 py-3 border-b border-gray-100 flex items-center justify-between">
            <span class="font-semibold text-gray-800"><i class="fas fa-triangle-exclamation text-red-500 mr-1"></i> Penilaian Negatif</span>
            <span class="text-xs text-gray-400">CSAT &lt; {{ $lowThreshold }} atau NPS ≤ 6</span>
        </div>
        <div class="divide-y divide-gray-50">
            @forelse($negative as $s)
            <div class="px-5 py-3 flex flex-wrap items-start gap-3">
                <div class="flex-1 min-w-[220px]">
                    <div class="flex flex-wrap items-center gap-2 text-sm">
                        <span class="font-semibold text-gray-800">{{ $s->name ?: '-' }}</span>
                        @if($s->isNps())
                            <span class="px-2 py-0.5 rounded-full text-xs bg-red-100 text-red-700">NPS {{ $s->nps_score }}/10</span>
                        @else
                            <span class="px-2 py-0.5 rounded-full text-xs bg-red-100 text-red-700">{{ $s->rating }} <i class="fas fa-star text-[10px]"></i></span>
                            @if($s->ticket)
                            <span class="text-xs text-gray-400">{{ \App\Support\Features\Csat::TYPE_LABELS[$s->ticket_type] ?? '' }} · {{ $s->ticket->ticket_number }}</span>
                            @endif
                        @endif
                        <span class="text-xs text-gray-400">{{ $s->responded_at?->isoFormat('D MMM YYYY HH:mm') }}</span>
                    </div>
                    <p class="text-sm text-gray-600 mt-1">{{ $s->comment ?: '(tanpa komentar)' }}</p>
                </div>
                <div>
                    @if($s->followup_ticket_id)
                        @php $fu = \Illuminate\Support\Facades\Route::has('tickets.detail') ? route('tickets.detail', $s->followup_ticket_id) : '#'; @endphp
                        <a href="{{ $fu }}" class="inline-flex items-center gap-1 text-xs text-green-700 bg-green-50 px-3 py-1.5 rounded-lg"><i class="fas fa-check"></i> Tiket tindak lanjut dibuat</a>
                    @elseif($canEdit && $s->customer_id)
                        <form method="POST" action="{{ route('csat.followup', $s) }}" onsubmit="return confirm('Buat tiket gangguan tindak lanjut untuk pelanggan ini?')">
                            @csrf
                            <button class="inline-flex items-center gap-1 text-xs font-semibold text-white bg-red-600 hover:bg-red-700 px-3 py-1.5 rounded-lg"><i class="fas fa-ticket"></i> Buat tiket tindak lanjut</button>
                        </form>
                    @endif
                </div>
            </div>
            @empty
            <div class="px-5 py-8 text-center text-gray-400 text-sm">Tidak ada penilaian negatif pada periode ini 🎉</div>
            @endforelse
        </div>
        @if($negative->hasPages())
        <div class="px-5 py-3 border-t border-gray-100">{{ $negative->links() }}</div>
        @endif
    </div>

    {{-- Respons terbaru --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
        <div class="px-5 py-3 border-b border-gray-100 font-semibold text-gray-800"><i class="fas fa-comments text-gray-400 mr-1"></i> Respons Terbaru</div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-gray-500 text-xs uppercase">
                    <tr><th class="px-4 py-2 text-left">Waktu</th><th class="px-4 py-2 text-left">Pelanggan</th><th class="px-4 py-2 text-left">Survei</th><th class="px-4 py-2 text-left">Nilai</th><th class="px-4 py-2 text-left">Komentar</th></tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                    @forelse($recent as $s)
                    <tr>
                        <td class="px-4 py-2 text-gray-500 whitespace-nowrap">{{ $s->responded_at?->isoFormat('D MMM HH:mm') }}</td>
                        <td class="px-4 py-2 text-gray-700">{{ $s->name ?: '-' }}</td>
                        <td class="px-4 py-2 text-gray-500">{{ $s->isNps() ? 'NPS ' . $s->period : ((\App\Support\Features\Csat::TYPE_LABELS[$s->ticket_type] ?? 'CSAT') . ($s->ticket ? ' · ' . $s->ticket->ticket_number : '')) }}</td>
                        <td class="px-4 py-2 font-semibold whitespace-nowrap">
                            @if($s->isNps()) {{ $s->nps_score }}/10 @else <span class="text-amber-500">{{ str_repeat('★', (int) $s->rating) }}</span><span class="text-gray-300">{{ str_repeat('★', 5 - (int) $s->rating) }}</span> @endif
                        </td>
                        <td class="px-4 py-2 text-gray-600">{{ \Illuminate\Support\Str::limit($s->comment ?: '-', 90) }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="5" class="px-4 py-6 text-center text-gray-400">Belum ada respons</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    @endif
</div>
@endsection

@if(!$notReady)
@push('scripts')
<script>
(function () {
    var el = document.getElementById('csatTrend');
    if (!el || !window.Chart) return;
    var t = @json($stats['trend']);
    new Chart(el, {
        data: {
            labels: t.map(function (r) { return r.label; }),
            datasets: [
                { type: 'line', label: 'CSAT (1-5)', data: t.map(function (r) { return r.csat; }), borderColor: '#f59e0b', backgroundColor: '#f59e0b', yAxisID: 'y', tension: .3, spanGaps: true },
                { type: 'bar', label: 'NPS', data: t.map(function (r) { return r.nps; }), backgroundColor: 'rgba(37,99,235,.35)', yAxisID: 'y1' }
            ]
        },
        options: {
            maintainAspectRatio: false,
            interaction: { mode: 'index', intersect: false },
            scales: {
                y:  { min: 0, max: 5, position: 'left', title: { display: true, text: 'CSAT' } },
                y1: { min: -100, max: 100, position: 'right', grid: { drawOnChartArea: false }, title: { display: true, text: 'NPS' } }
            }
        }
    });
})();
</script>
@endpush
@endif
