@extends('layouts.app')
@section('title', 'Analitik Bisnis')
@section('breadcrumb')
<span class="text-gray-400">Laporan</span>
<i class="fas fa-chevron-right text-gray-300 text-xs"></i>
<span class="text-gray-600">Analitik Bisnis</span>
@endsection

@php
    // Sensor Nominal: nilai Rupiah tidak dikirim ke browser sama sekali.
    $rp = fn ($v) => $hideNominal ? 'Rp ••••' : 'Rp ' . number_format((float) $v, 0, ',', '.');
    $mrr = $report['mrr'];
    $proj = $report['proyeksi'];
    $piutang = $report['piutang'];
    $risk = $report['risiko'];
    $counts = $churn['counts'];
    $levelTone = ['tinggi' => 'bg-red-100 text-red-700', 'sedang' => 'bg-amber-100 text-amber-700', 'rendah' => 'bg-green-100 text-green-700'];
    $baseQuery = array_filter(['scope' => $scope !== 'isp' ? $scope : null]);
    $periodeLabel = \Illuminate\Support\Carbon::createFromFormat('Y-m-d', $proj['periode'] . '-01')->locale('id')->isoFormat('MMMM YYYY');
@endphp

@section('content')
<div class="space-y-5">

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Analitik Bisnis</h1>
            <p class="text-gray-500 text-sm mt-1">Prediksi pelanggan berisiko berhenti (berbasis aturan) &amp; proyeksi pendapatan bulan depan</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            @if(count($scopes) > 1)
            <form method="GET" class="flex items-center gap-2">
                <select name="scope" onchange="this.form.submit()" class="border border-gray-200 rounded-lg px-3 py-2 text-sm">
                    @foreach($scopes as $k => $l)
                    <option value="{{ $k }}" @selected($scope === $k)>{{ $l }}</option>
                    @endforeach
                </select>
            </form>
            @endif
            <a href="{{ route('analytics.index', $baseQuery + ['refresh' => 1]) }}"
               class="inline-flex items-center gap-2 px-4 py-2.5 bg-white border border-gray-200 hover:bg-gray-50 text-gray-700 text-sm font-semibold rounded-xl">
                <i class="fas fa-rotate"></i> Hitung Ulang
            </a>
            @unless($hideNominal)
            <a href="{{ route('analytics.export', $baseQuery + array_filter(['level' => $level])) }}"
               class="inline-flex items-center gap-2 px-4 py-2.5 bg-green-600 hover:bg-green-700 text-white text-sm font-semibold rounded-xl">
                <i class="fas fa-file-excel"></i> Export Excel
            </a>
            @endunless
        </div>
    </div>

    @if(session('error'))
    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-sm flex items-center gap-2">
        <i class="fas fa-circle-exclamation"></i> {{ session('error') }}
    </div>
    @endif

    {{-- KPI pendapatan --}}
    <div class="grid grid-cols-2 lg:grid-cols-5 gap-4">
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4">
            <p class="text-xs text-gray-500 uppercase tracking-wide">MRR Saat Ini</p>
            <p class="text-2xl font-bold text-gray-800 mt-1">{{ $rp($mrr['mrr']) }}</p>
            <p class="text-xs text-gray-400 mt-1">{{ number_format($mrr['pelanggan_berbayar'], 0, ',', '.') }} berbayar · {{ number_format($mrr['pelanggan_gratis'], 0, ',', '.') }} gratis · ARPU {{ $rp($mrr['arpu']) }}</p>
        </div>
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4">
            <p class="text-xs text-gray-500 uppercase tracking-wide">Proyeksi Tagihan {{ $periodeLabel }}</p>
            <p class="text-2xl font-bold text-gray-800 mt-1">{{ $rp($proj['tagihan']) }}</p>
            <p class="text-xs text-gray-400 mt-1">{{ number_format($proj['jumlah_tagihan'], 0, ',', '.') }} tagihan · diskon {{ $rp($proj['diskon']) }} · admin {{ $rp($proj['biaya_admin']) }}</p>
        </div>
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4">
            <p class="text-xs text-gray-500 uppercase tracking-wide">Proyeksi Pemasukan</p>
            <p class="text-2xl font-bold text-blue-600 mt-1">{{ $rp($proj['pemasukan']) }}</p>
            <p class="text-xs text-gray-400 mt-1">
                Tingkat koleksi {{ number_format($proj['tingkat_koleksi'] * 100, 1, ',', '.') }}%
                @if($proj['basis_bulan'] === 0) (belum ada riwayat — diasumsikan 100%)
                @else ({{ $proj['basis_bulan'] }} bulan terakhir{{ $proj['basis_bulan'] < 3 ? ', data masih sedikit' : '' }})
                @endif
            </p>
        </div>
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4">
            <p class="text-xs text-gray-500 uppercase tracking-wide">Piutang</p>
            <p class="text-2xl font-bold text-amber-600 mt-1">{{ $rp($piutang['total']) }}</p>
            <p class="text-xs text-gray-400 mt-1">{{ number_format($piutang['jumlah_invoice'], 0, ',', '.') }} invoice · {{ number_format($piutang['jumlah_pelanggan'], 0, ',', '.') }} pelanggan · lewat jatuh tempo {{ $rp($piutang['jatuh_tempo']) }}</p>
        </div>
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4">
            <p class="text-xs text-gray-500 uppercase tracking-wide">Pendapatan Berisiko</p>
            <p class="text-2xl font-bold text-red-600 mt-1">{{ $rp($risk['bulanan']) }}<span class="text-sm text-gray-400 font-normal"> /bln</span></p>
            <p class="text-xs text-gray-400 mt-1">{{ number_format($risk['jumlah_pelanggan'], 0, ',', '.') }} pelanggan risiko tinggi · {{ $rp($risk['tahunan']) }}/thn · tertimbang skor {{ $rp($risk['tertimbang']) }}</p>
        </div>
    </div>

    {{-- Level risiko churn --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        @foreach(['tinggi' => ['text-red-600', 'fa-fire'], 'sedang' => ['text-amber-600', 'fa-triangle-exclamation'], 'rendah' => ['text-green-600', 'fa-shield-heart']] as $lv => [$color, $icon])
        <a href="{{ route('analytics.index', $baseQuery + ['level' => $lv]) }}#berisiko"
           class="bg-white rounded-xl shadow-sm border p-4 hover:shadow-md transition {{ $level === $lv ? 'border-blue-400 ring-2 ring-blue-100' : 'border-gray-100' }}">
            <p class="text-xs text-gray-500 uppercase tracking-wide"><i class="fas {{ $icon }} {{ $color }} mr-1"></i> Risiko {{ \App\Services\Analytics\ChurnService::LEVELS[$lv] }}</p>
            <p class="text-3xl font-bold mt-1 {{ $color }}">{{ number_format($counts[$lv], 0, ',', '.') }}</p>
            <p class="text-xs text-gray-400 mt-1">{{ $churn['total'] > 0 ? number_format($counts[$lv] / $churn['total'] * 100, 1, ',', '.') : 0 }}% dari pelanggan aktif</p>
        </a>
        @endforeach
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4">
            <p class="text-xs text-gray-500 uppercase tracking-wide">Rata-rata Skor</p>
            <p class="text-3xl font-bold text-gray-800 mt-1">{{ number_format($churn['avg'], 1, ',', '.') }}<span class="text-base text-gray-400 font-normal"> / 100</span></p>
            <p class="text-xs text-gray-400 mt-1">{{ number_format($churn['total'], 0, ',', '.') }} pelanggan aktif dinilai · {{ \Illuminate\Support\Carbon::parse($churn['generated_at'])->locale('id')->isoFormat('D MMM HH:mm') }}</p>
        </div>
    </div>

    {{-- Grafik tren --}}
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4">
            <h3 class="font-semibold text-gray-800 text-sm mb-3"><i class="fas fa-users text-blue-500 mr-1"></i> Pelanggan Baru vs Berhenti (12 bulan)</h3>
            <canvas id="analyticsCustomerChart" height="160"></canvas>
            <p class="text-xs text-gray-400 mt-2">Berhenti = pelanggan berstatus Off Permanen menurut bulan perubahan terakhir datanya (sama dengan dashboard).</p>
        </div>
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4">
            <h3 class="font-semibold text-gray-800 text-sm mb-3"><i class="fas fa-coins text-indigo-500 mr-1"></i> Tagihan vs Pendapatan (12 bulan)</h3>
            @if($hideNominal)
            <div class="h-40 flex items-center justify-center text-sm text-gray-400"><i class="fas fa-eye-slash mr-2"></i> Nominal disembunyikan untuk akun Anda.</div>
            @else
            <canvas id="analyticsRevenueChart" height="160"></canvas>
            @endif
        </div>
    </div>

    {{-- Aging piutang --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
        <div class="px-4 py-3 border-b border-gray-100">
            <h3 class="font-semibold text-gray-800 text-sm"><i class="fas fa-hourglass-half text-amber-500 mr-1"></i> Umur Piutang</h3>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-gray-500 text-xs uppercase">
                    <tr><th class="px-4 py-2 text-left">Umur</th><th class="px-4 py-2 text-right">Invoice</th><th class="px-4 py-2 text-right">Pelanggan</th><th class="px-4 py-2 text-right">Sisa Tagihan</th></tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach($piutang['aging'] as $b)
                    <tr>
                        <td class="px-4 py-2 text-gray-700">{{ $b['label'] }}</td>
                        <td class="px-4 py-2 text-right">{{ number_format($b['jumlah_invoice'], 0, ',', '.') }}</td>
                        <td class="px-4 py-2 text-right">{{ number_format($b['jumlah_pelanggan'], 0, ',', '.') }}</td>
                        <td class="px-4 py-2 text-right font-semibold">{{ $rp($b['nominal']) }}</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    {{-- Pelanggan berisiko --}}
    <div id="berisiko" class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
        <div class="px-4 py-3 border-b border-gray-100 flex flex-wrap items-center justify-between gap-3">
            <h3 class="font-semibold text-gray-800 text-sm"><i class="fas fa-user-xmark text-red-500 mr-1"></i> Pelanggan Berisiko
                <span class="text-gray-400 font-normal">({{ number_format($risky->total(), 0, ',', '.') }})</span></h3>
            <form method="GET" action="{{ route('analytics.index') }}#berisiko" class="flex flex-wrap items-center gap-2">
                @if($scope !== 'isp')<input type="hidden" name="scope" value="{{ $scope }}">@endif
                <select name="level" class="border border-gray-200 rounded-lg px-3 py-2 text-sm">
                    <option value="">Semua level</option>
                    @foreach(\App\Services\Analytics\ChurnService::LEVELS as $k => $l)
                    <option value="{{ $k }}" @selected($level === $k)>{{ $l }}</option>
                    @endforeach
                </select>
                <input type="text" name="q" value="{{ $q }}" placeholder="Cari nama / ID pelanggan" class="border border-gray-200 rounded-lg px-3 py-2 text-sm">
                <button class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold rounded-lg"><i class="fas fa-filter mr-1"></i> Terapkan</button>
            </form>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-gray-500 text-xs uppercase">
                    <tr>
                        <th class="px-4 py-2 text-left">Pelanggan</th>
                        <th class="px-4 py-2 text-center">Skor</th>
                        <th class="px-4 py-2 text-left">Faktor</th>
                        <th class="px-4 py-2 text-left">Saran Tindakan</th>
                        <th class="px-4 py-2 text-right">Nilai Bulanan</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($risky as $r)
                    @php $c = $r['customer'] ?? []; @endphp
                    <tr class="align-top">
                        <td class="px-4 py-3">
                            @if(Route::has('customers.show'))
                            <a href="{{ route('customers.show', $r['id']) }}" class="font-semibold text-blue-600 hover:underline">{{ $c['name'] ?? '#' . $r['id'] }}</a>
                            @else
                            <span class="font-semibold text-gray-800">{{ $c['name'] ?? '#' . $r['id'] }}</span>
                            @endif
                            <div class="text-xs text-gray-400">{{ collect([$c['customer_id'] ?? null, $c['package'] ?? null, $c['zone'] ?? null])->filter()->implode(' · ') }}</div>
                            @if(($c['service_status'] ?? '') === 'isolir')
                            <span class="inline-block mt-1 text-[10px] px-2 py-0.5 rounded-full bg-red-100 text-red-700">Isolir</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-center">
                            <span class="inline-block px-2.5 py-1 rounded-full text-xs font-bold {{ $levelTone[$r['level']] ?? 'bg-gray-100 text-gray-600' }}">{{ $r['score'] }}</span>
                            <div class="text-[10px] text-gray-400 mt-1">{{ \App\Services\Analytics\ChurnService::LEVELS[$r['level']] ?? $r['level'] }}</div>
                        </td>
                        <td class="px-4 py-3">
                            <ul class="space-y-0.5 text-xs text-gray-600">
                                @foreach($r['factors'] as $f)
                                <li><span class="text-gray-400">+{{ $f['poin'] }}</span> {{ $f['teks'] }}</li>
                                @endforeach
                            </ul>
                        </td>
                        <td class="px-4 py-3 text-xs text-gray-600 max-w-xs">
                            @foreach($r['advice'] as $a)<p class="mb-1">• {{ $a }}</p>@endforeach
                        </td>
                        <td class="px-4 py-3 text-right whitespace-nowrap">{{ $rp($r['mrr']) }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="5" class="px-4 py-10 text-center text-gray-400">Tidak ada pelanggan berisiko untuk filter ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($risky->hasPages())
        <div class="px-4 py-3 border-t border-gray-100">{{ $risky->fragment('berisiko')->links() }}</div>
        @endif
    </div>

    {{-- Cara skor dihitung --}}
    <details class="bg-white rounded-xl shadow-sm border border-gray-100 p-4 text-sm text-gray-600">
        <summary class="font-semibold text-gray-800 cursor-pointer"><i class="fas fa-circle-info text-blue-500 mr-1"></i> Cara skor risiko dihitung</summary>
        <ul class="list-disc pl-5 mt-3 space-y-1">
            <li>Tagihan lewat jatuh tempo saat ini: 15 poin, +5 bila terlama &gt; 30 hari, +5 bila ≥ 2 tagihan (maks 25).</li>
            <li>Telat bayar 6 bulan terakhir: 7 poin per tagihan yang dibayar setelah jatuh tempo (maks 21).</li>
            <li>Isolir: sedang diisolir 10 poin, +5 per pembayaran yang melewati toleransi isolir 6 bulan terakhir (maks 20).</li>
            <li>Tiket gangguan 90 hari: 5 poin per tiket (maks 15).</li>
            <li>Survei 180 hari: CSAT ≤ 1 atau NPS ≤ 3 = 12 poin; CSAT di bawah ambang atau NPS ≤ 6 = 8 poin.</li>
            <li>Redaman: turun ≥ 5 dB dari awal atau ≤ −29 dBm = 10 poin; turun ≥ 3 dB atau ≤ −27 dBm = 6 poin.</li>
            <li>Turun paket 180 hari: 8 poin. Usia langganan &lt; 3 bulan: 6 poin, &lt; 6 bulan: 3 poin.</li>
            <li>Total dibatasi 100. Level: ≥ {{ \App\Services\Analytics\ChurnService::HIGH }} Tinggi, ≥ {{ \App\Services\Analytics\ChurnService::MEDIUM }} Sedang, selain itu Rendah. Data di-cache 10 menit (tombol Hitung Ulang untuk memperbarui).</li>
            <li>Proyeksi tagihan memakai paket + addon − diskon + biaya admin pelanggan aktif (PPN sudah termasuk harga); proyeksi pemasukan = proyeksi tagihan × tingkat koleksi invoice bulanan 6 bulan terakhir.</li>
        </ul>
    </details>
</div>
@endsection

@push('scripts')
<script>
(function () {
    const tren = {!! json_encode(array_map(fn ($m) => ['label' => $m['label'], 'baru' => $m['baru'], 'berhenti' => $m['berhenti'], 'net' => $m['net']], $report['tren']), JSON_HEX_TAG) !!};
    const labels = tren.map(d => d.label);
    const el = document.getElementById('analyticsCustomerChart');
    if (el && window.Chart) new Chart(el, {
        type: 'bar',
        data: {
            labels,
            datasets: [
                { label: 'Baru', data: tren.map(d => d.baru), backgroundColor: 'rgba(34,197,94,0.75)', borderRadius: 4 },
                { label: 'Berhenti', data: tren.map(d => d.berhenti), backgroundColor: 'rgba(239,68,68,0.75)', borderRadius: 4 },
                { type: 'line', label: 'Net', data: tren.map(d => d.net), borderColor: 'rgba(59,130,246,0.9)', backgroundColor: 'rgba(59,130,246,0.9)', tension: 0.35, pointRadius: 2 },
            ]
        },
        options: {
            responsive: true, interaction: { mode: 'index', intersect: false },
            plugins: { legend: { labels: { boxWidth: 10, font: { size: 10 } } } },
            scales: { y: { beginAtZero: true, ticks: { font: { size: 10 }, precision: 0 } }, x: { grid: { display: false }, ticks: { font: { size: 10 } } } }
        }
    });

    @unless($hideNominal)
    const uang = {!! json_encode(array_map(fn ($m) => ['tagihan' => $m['tagihan'], 'pendapatan' => $m['pendapatan']], $report['tren'])) !!};
    const rv = document.getElementById('analyticsRevenueChart');
    const fmt = v => 'Rp ' + Number(v).toLocaleString('id-ID');
    if (rv && window.Chart) new Chart(rv, {
        type: 'line',
        data: {
            labels,
            datasets: [
                { label: 'Tagihan', data: uang.map(d => d.tagihan), borderColor: 'rgba(245,158,11,0.9)', backgroundColor: 'rgba(245,158,11,0.08)', tension: 0.35, fill: false, pointRadius: 2 },
                { label: 'Pendapatan', data: uang.map(d => d.pendapatan), borderColor: 'rgba(99,102,241,0.9)', backgroundColor: 'rgba(99,102,241,0.08)', tension: 0.35, fill: true, pointRadius: 2 },
            ]
        },
        options: {
            responsive: true, interaction: { mode: 'index', intersect: false },
            plugins: { legend: { labels: { boxWidth: 10, font: { size: 10 } } }, tooltip: { callbacks: { label: c => c.dataset.label + ': ' + fmt(c.raw) } } },
            scales: { y: { beginAtZero: true, ticks: { font: { size: 10 }, callback: v => fmt(v) } }, x: { grid: { display: false }, ticks: { font: { size: 10 } } } }
        }
    });
    @endunless
})();
</script>
@endpush
