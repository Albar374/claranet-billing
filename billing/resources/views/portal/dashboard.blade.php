@extends('portal.layout')
@section('title', 'Dashboard')

@section('content')
@php
    $statusColor = [
        'active'    => 'bg-purple-100 text-purple-700',
        'suspended' => 'bg-red-100 text-red-700',
        'inactive'  => 'bg-gray-100 text-gray-600',
    ];
    $statusLabel = [
        'active'    => 'Aktif',
        'suspended' => 'Ditangguhkan',
        'inactive'  => 'Tidak Aktif',
    ];
@endphp

<x-incident-banner :customer="$customer"/>
{{-- Selamat datang --}}
<div class="bg-purple-600 rounded-2xl p-5 text-white" style="background:linear-gradient(90deg,var(--pt-g1) 0%,var(--pt-g2) 100%);">
    <div class="flex items-center gap-4">
        <div class="w-14 h-14 bg-white/20 rounded-xl flex items-center justify-center shrink-0">
            <i class="fas fa-user text-white text-2xl"></i>
        </div>
        <div>
            <p class="text-white opacity-90 text-sm">Selamat datang,</p>
            <h2 class="text-xl font-bold">{{ $customer->name }}</h2>
            <div class="flex items-center gap-2 mt-1">
                <span class="text-xs bg-white/20 rounded-full px-2.5 py-0.5 font-medium">{{ $customer->customer_id }}</span>
                <span class="text-xs bg-white/20 rounded-full px-2.5 py-0.5 font-medium">
                    {{ $statusLabel[$customer->status] ?? $customer->status }}
                </span>
            </div>
        </div>
    </div>
</div>

{{-- Kartu statistik — kompak --}}
<div class="grid grid-cols-3 gap-2">
    <a href="{{ route('pelanggan.invoices', ['status' => 'belum_lunas']) }}" title="Lihat tagihan belum lunas" class="block bg-white rounded-xl p-2.5 shadow-sm border border-gray-100 text-center hover:shadow-md hover:-translate-y-0.5 transition cursor-pointer">
        <div class="w-7 h-7 bg-yellow-100 rounded-lg flex items-center justify-center mx-auto mb-1">
            <i class="fas fa-clock text-yellow-600 text-xs"></i>
        </div>
        <p class="text-lg font-bold text-yellow-600 leading-none">{{ $stats['unpaid'] }}</p>
        <p class="text-[10px] text-gray-500 mt-1">Belum Lunas</p>
    </a>
    <a href="{{ route('pelanggan.invoices', ['status' => 'paid']) }}" title="Lihat tagihan lunas" class="block bg-white rounded-xl p-2.5 shadow-sm border border-gray-100 text-center hover:shadow-md hover:-translate-y-0.5 transition cursor-pointer">
        <div class="w-7 h-7 bg-purple-100 rounded-lg flex items-center justify-center mx-auto mb-1">
            <i class="fas fa-check-circle text-purple-600 text-xs"></i>
        </div>
        <p class="text-lg font-bold text-purple-600 leading-none">{{ $stats['paid'] }}</p>
        <p class="text-[10px] text-gray-500 mt-1">Tagihan Lunas</p>
    </a>
    <a href="{{ route('pelanggan.tickets', ['status' => 'open']) }}" title="Lihat tiket aktif" class="block bg-white rounded-xl p-2.5 shadow-sm border border-gray-100 text-center hover:shadow-md hover:-translate-y-0.5 transition cursor-pointer">
        <div class="w-7 h-7 bg-red-100 rounded-lg flex items-center justify-center mx-auto mb-1">
            <i class="fas fa-ticket-alt text-red-600 text-xs"></i>
        </div>
        <p class="text-lg font-bold text-red-600 leading-none">{{ $stats['tickets'] }}</p>
        <p class="text-[10px] text-gray-500 mt-1">Tiket Aktif</p>
    </a>
</div>

{{-- Ajak Teman (fitur PROMO) --}}
@if(\Illuminate\Support\Facades\Route::has('pelanggan.referral') && \App\Support\Features\Promo::ready() && (string) \App\Support\Features\Promo::setting('promo_referral_enabled') === '1')
<a href="{{ route('pelanggan.referral') }}" class="flex items-center justify-between rounded-2xl p-4 text-white" style="background:linear-gradient(90deg,var(--pt-g1) 0%,var(--pt-alt) 100%);">
    <div class="flex items-center gap-3">
        <div class="w-11 h-11 rounded-xl flex items-center justify-center" style="background:rgba(255,255,255,.2);"><i class="fas fa-gift text-xl"></i></div>
        <div><p class="text-sm font-bold">Ajak Teman, Dapat Hadiah</p><p class="text-xs opacity-90">Bagikan kode referal Anda via WhatsApp</p></div>
    </div>
    <span class="text-xs font-semibold px-3 py-2 rounded-xl" style="background:rgba(255,255,255,.2);">Ajak <i class="fas fa-chevron-right text-[10px]"></i></span>
</a>
@endif
{{-- Ubah Paket & Cuti (fitur UPGRADE) --}}
@if(\Illuminate\Support\Facades\Route::has('pelanggan.paket.index'))
<a href="{{ route('pelanggan.paket.index') }}" class="flex items-center justify-between bg-white rounded-2xl shadow-sm border border-gray-100 p-4">
    <div class="flex items-center gap-3">
        <div class="w-11 h-11 rounded-xl bg-purple-50 flex items-center justify-center"><i class="fas fa-right-left text-purple-600 text-lg"></i></div>
        <div>
            <p class="text-sm font-bold text-gray-800">Ubah Paket / Cuti Berlangganan</p>
            <p class="text-xs text-gray-500">Upgrade, downgrade (prorata) atau berhenti sementara 1–3 bulan</p>
        </div>
    </div>
    <i class="fas fa-chevron-right text-gray-400 text-xs"></i>
</a>
@endif
{{-- Saldo Pelanggan (fitur SALDO) --}}
@if(class_exists(\App\Support\Features\Wallet::class) && \App\Support\Features\Wallet::enabled() && \App\Support\Features\Wallet::ready())
<a href="{{ route('pelanggan.saldo.index') }}" class="flex items-center justify-between rounded-2xl p-4 text-white" style="background:linear-gradient(90deg,var(--pt-g2) 0%,#2563eb 100%);">
    <div class="flex items-center gap-3">
        <div class="w-11 h-11 rounded-xl flex items-center justify-center" style="background:rgba(255,255,255,.2);"><i class="fas fa-wallet text-xl"></i></div>
        <div>
            <p class="text-xs opacity-90">Saldo Kamu</p>
            <p class="text-xl font-extrabold leading-none">Rp {{ number_format(\App\Support\Features\Wallet::balance($customer), 0, ',', '.') }}</p>
        </div>
    </div>
    <span class="text-xs font-semibold px-3 py-2 rounded-xl" style="background:rgba(255,255,255,.2);">Top Up <i class="fas fa-chevron-right text-[10px]"></i></span>
</a>
@endif
{{-- Speed Boost (fitur BOOST) --}}
@if(\Illuminate\Support\Facades\Route::has('pelanggan.boost') && class_exists(\App\Support\Features\BoostView::class) && \App\Support\Features\BoostView::available())
@php $__boost = \App\Support\Features\BoostView::activeFor($customer); @endphp
<a href="{{ route('pelanggan.boost') }}" class="flex items-center justify-between rounded-2xl p-4 text-white" style="background:linear-gradient(90deg,#f97316 0%,#db2777 100%);">
    <div class="flex items-center gap-3 min-w-0">
        <div class="w-11 h-11 rounded-xl flex items-center justify-center shrink-0" style="background:rgba(255,255,255,.2);"><i class="fas fa-bolt text-xl"></i></div>
        <div class="min-w-0">
            @if($__boost)
            <p class="text-sm font-bold truncate">Boost aktif: {{ $__boost->boost?->name ?? 'Speed Boost' }}</p>
            <p class="text-xs opacity-90">Sisa {{ \App\Support\Features\BoostView::remainingLabel($__boost) }}</p>
            @else
            <p class="text-sm font-bold">Speed Boost</p>
            <p class="text-xs opacity-90">Tambah kecepatan sementara, bayar dari saldo</p>
            @endif
        </div>
    </div>
    <span class="text-xs font-semibold px-3 py-2 rounded-xl shrink-0" style="background:rgba(255,255,255,.2);">{{ $__boost ? 'Lihat' : 'Boost' }} <i class="fas fa-chevron-right text-[10px]"></i></span>
</a>
@endif
@includeIf('features.loyalty._portal-banner', ['customer' => $customer]) {{-- POIN LOYALITAS: tukar poin --}}
@includeIf('features.fup.portal._dashboard-card', ['customer' => $customer]) {{-- FUP & NIGHT BOOST --}}
{{-- Poin Pelanggan — gradient inline style supaya pasti apply walau class belum ter-bundle --}}
<div class="rounded-2xl p-5 text-white" style="background:linear-gradient(90deg,#facc15 0%,#fb923c 100%);">
    <div class="flex items-center justify-between">
        <div class="flex items-center gap-3">
            <div class="w-12 h-12 bg-white/20 rounded-xl flex items-center justify-center shrink-0">
                <i class="fas fa-star text-white text-xl"></i>
            </div>
            <div>
                <p class="text-white opacity-90 text-xs font-medium">Total Poin Kamu</p>
                <p class="text-3xl font-extrabold leading-none">{{ number_format($totalPoints) }}</p>
                <p class="text-white opacity-90 text-xs mt-0.5">poin reward</p>
            </div>
        </div>
        <a href="{{ route('pelanggan.points') }}" class="flex items-center gap-1.5 bg-white/20 hover:bg-white/30 transition-colors px-3 py-2 rounded-xl text-xs font-semibold text-white">
            Riwayat <i class="fas fa-chevron-right text-[10px]"></i>
        </a>
    </div>
    @if($recentPoints->isNotEmpty())
    <div class="mt-4 space-y-1.5">
        @foreach($recentPoints as $p)
        <div class="flex items-center justify-between bg-white/10 rounded-xl px-3 py-2">
            <div class="flex items-center gap-2 min-w-0">
                <i class="fas {{ $p->points > 0 ? 'fa-plus-circle text-white opacity-60' : 'fa-minus-circle text-red-200' }} text-xs shrink-0"></i>
                <span class="text-xs text-white/90 truncate">{{ $p->description ?: $p->getTypeLabel() }}</span>
            </div>
            <span class="text-xs font-bold shrink-0 ml-2 {{ $p->points > 0 ? 'text-white opacity-60' : 'text-red-200' }}">
                {{ $p->points > 0 ? '+' : '' }}{{ number_format($p->points) }}
            </span>
        </div>
        @endforeach
    </div>
    @endif
</div>

{{-- Status Koneksi & Penggunaan Internet --}}
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5" id="usage-card">
    <h3 class="text-sm font-bold text-gray-700 mb-4 flex items-center gap-2">
        <i class="fas fa-chart-line text-blue-500"></i> Penggunaan Internet
    </h3>

    {{-- Loading state --}}
    <div id="usage-loading" class="flex items-center justify-center py-6 gap-3 text-gray-400 text-sm">
        <i class="fas fa-spinner fa-spin"></i> Memuat data koneksi...
    </div>

    {{-- Online state --}}
    <div id="usage-online" class="hidden">
        <div class="flex items-center gap-2 mb-4">
            <span class="w-2.5 h-2.5 bg-purple-600 rounded-full animate-pulse inline-block"></span>
            <span class="text-sm font-semibold text-purple-600">Online</span>
            <span class="text-xs text-gray-400 ml-auto">Sesi: <span id="usage-uptime" class="font-mono font-medium text-gray-600"></span></span>
        </div>
        <div class="grid grid-cols-2 gap-3">
            <div class="bg-blue-50 rounded-xl p-3 text-center">
                <div class="w-8 h-8 bg-blue-100 rounded-lg flex items-center justify-center mx-auto mb-2">
                    <i class="fas fa-arrow-down text-blue-500 text-sm"></i>
                </div>
                <p class="text-xs text-gray-400 mb-0.5">Download</p>
                <p class="text-base font-bold text-blue-700" id="usage-down">—</p>
            </div>
            <div class="bg-purple-50 rounded-xl p-3 text-center">
                <div class="w-8 h-8 bg-purple-100 rounded-lg flex items-center justify-center mx-auto mb-2">
                    <i class="fas fa-arrow-up text-purple-500 text-sm"></i>
                </div>
                <p class="text-xs text-gray-400 mb-0.5">Upload</p>
                <p class="text-base font-bold text-purple-700" id="usage-up">—</p>
            </div>
        </div>
    </div>

    {{-- Offline state (tanpa data tersimpan) --}}
    <div id="usage-offline" class="hidden text-center py-4">
        <div class="w-10 h-10 bg-red-100 rounded-xl flex items-center justify-center mx-auto mb-2">
            <i class="fas fa-plug text-red-400"></i>
        </div>
        <p class="text-sm font-semibold text-red-500">Tidak Terhubung</p>
        <p class="text-xs text-gray-400 mt-1">Perangkat sedang offline atau tidak ada sesi aktif.</p>
    </div>

    {{-- Offline state dengan data tersimpan --}}
    <div id="usage-offline-saved" class="hidden">
        <div class="flex items-center gap-2 mb-4">
            <span class="w-2.5 h-2.5 bg-red-400 rounded-full inline-block"></span>
            <span class="text-sm font-semibold text-red-500">Offline</span>
            <span class="text-xs text-gray-400 ml-auto">Data terakhir: <span id="usage-recorded-at" class="font-medium text-gray-600"></span></span>
        </div>
        <div class="grid grid-cols-2 gap-3">
            <div class="bg-blue-50 rounded-xl p-3 text-center opacity-70">
                <div class="w-8 h-8 bg-blue-100 rounded-lg flex items-center justify-center mx-auto mb-2">
                    <i class="fas fa-arrow-down text-blue-500 text-sm"></i>
                </div>
                <p class="text-xs text-gray-400 mb-0.5">Download</p>
                <p class="text-base font-bold text-blue-700" id="usage-down-saved">—</p>
            </div>
            <div class="bg-purple-50 rounded-xl p-3 text-center opacity-70">
                <div class="w-8 h-8 bg-purple-100 rounded-lg flex items-center justify-center mx-auto mb-2">
                    <i class="fas fa-arrow-up text-purple-500 text-sm"></i>
                </div>
                <p class="text-xs text-gray-400 mb-0.5">Upload</p>
                <p class="text-base font-bold text-purple-700" id="usage-up-saved">—</p>
            </div>
        </div>
        <p class="text-xs text-gray-400 text-center mt-3">
            <i class="fas fa-info-circle mr-1"></i>Data sesi terakhir sebelum perangkat offline.
        </p>
    </div>

    {{-- Error state --}}
    <div id="usage-error" class="hidden text-center py-4">
        <div class="w-10 h-10 bg-yellow-100 rounded-xl flex items-center justify-center mx-auto mb-2">
            <i class="fas fa-exclamation-triangle text-yellow-500"></i>
        </div>
        <p class="text-xs text-gray-400">Tidak dapat membaca data dari router.</p>
    </div>

    {{-- No PPPoE state --}}
    <div id="usage-no-pppoe" class="hidden text-center py-4">
        <div class="w-10 h-10 bg-gray-100 rounded-xl flex items-center justify-center mx-auto mb-2">
            <i class="fas fa-router text-gray-400"></i>
        </div>
        <p class="text-sm font-semibold text-gray-500">Monitoring Tidak Aktif</p>
        <p class="text-xs text-gray-400 mt-1">Data penggunaan belum tersedia untuk akun ini.</p>
    </div>
</div>

@includeIf('features.quality._panel', ['customer' => $customer, 'variant' => 'portal']) {{-- KUALITAS KONEKSI --}}

{{-- Info Paket --}}
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5">
    <h3 class="text-sm font-bold text-gray-700 mb-4 flex items-center gap-2">
        <i class="fas fa-wifi text-purple-500"></i> Informasi Layanan
    </h3>
    <div class="grid grid-cols-2 gap-y-3 gap-x-4 text-sm">
        <div>
            <p class="text-xs text-gray-400">Paket</p>
            <p class="font-semibold text-gray-800">{{ $customer->package?->name ?? '-' }}</p>
        </div>
        <div>
            <p class="text-xs text-gray-400">Tanggal Tagihan</p>
            <p class="font-semibold text-gray-800">Setiap Tanggal {{ $customer->billing_date }}</p>
        </div>
    </div>
</div>

{{-- Tagihan Terbaru --}}
@if($latestInvoice)
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5">
    <div class="flex items-center justify-between mb-4">
        <h3 class="text-sm font-bold text-gray-700 flex items-center gap-2">
            <i class="fas fa-file-invoice text-blue-500"></i> Tagihan Terbaru
        </h3>
        <a href="{{ route('pelanggan.invoices') }}" class="text-xs text-purple-600 font-medium hover:underline">Lihat Semua</a>
    </div>
    <div class="flex items-center justify-between">
        <div>
            <p class="text-xs text-gray-400">{{ $latestInvoice->invoice_number }}</p>
            <p class="font-bold text-lg text-gray-800">Rp {{ number_format($latestInvoice->total_amount, 0, ',', '.') }}</p>
            <p class="text-xs text-gray-500">
                Jatuh tempo: {{ \Carbon\Carbon::parse($latestInvoice->due_date)->isoFormat('D MMMM YYYY') }}
            </p>
        </div>
        <div class="text-right">
            @php
                $sc = ['paid'=>'bg-purple-100 text-purple-700','unpaid'=>'bg-yellow-100 text-yellow-700','overdue'=>'bg-red-100 text-red-700'];
            @endphp
            <span class="inline-block px-3 py-1 rounded-full text-xs font-semibold {{ $sc[$latestInvoice->status] ?? 'bg-gray-100 text-gray-600' }}">
                {{ ucfirst($latestInvoice->status) }}
            </span>
            @if(in_array($latestInvoice->status, ['unpaid','overdue']))
            <div class="mt-2">
                <a href="{{ $latestInvoice->payUrl() }}"
                   class="inline-flex items-center gap-1 px-3 py-1.5 bg-purple-600 text-white text-xs font-semibold rounded-xl hover:bg-purple-600 transition-colors">
                    <i class="fas fa-credit-card text-xs"></i> Bayar
                </a>
            </div>
            @endif
        </div>
    </div>
</div>
@endif

{{-- Tiket Aktif --}}
@if($activeTickets->isNotEmpty())
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5">
    <div class="flex items-center justify-between mb-4">
        <h3 class="text-sm font-bold text-gray-700 flex items-center gap-2">
            <i class="fas fa-ticket-alt text-red-500"></i> Tiket Aktif
        </h3>
        <a href="{{ route('pelanggan.tickets', ['status' => 'open']) }}" class="text-xs text-purple-600 font-medium hover:underline">Lihat Semua</a>
    </div>
    <div class="space-y-3">
        @foreach($activeTickets as $ticket)
        <a href="{{ route('pelanggan.tickets.show', $ticket) }}" title="Lihat tiket {{ $ticket->ticket_number }}" class="flex items-start gap-3 py-2 border-b border-gray-50 last:border-0 hover:bg-gray-50 rounded-lg transition">
            <div class="w-8 h-8 bg-red-100 rounded-lg flex items-center justify-center shrink-0 mt-0.5">
                <i class="fas fa-{{ $ticket->type === 'pemasangan' ? 'tools' : 'exclamation-triangle' }} text-red-500 text-xs"></i>
            </div>
            <div class="flex-1 min-w-0">
                <p class="text-sm font-semibold text-gray-800 truncate">{{ $ticket->title }}</p>
                <p class="text-xs text-gray-400">{{ $ticket->ticket_number }} · {{ $ticket->created_at->diffForHumans() }}</p>
            </div>
            @php
                $tc = ['open'=>'bg-yellow-100 text-yellow-700','on_progress'=>'bg-blue-100 text-blue-700'];
            @endphp
            <span class="text-xs px-2 py-0.5 rounded-full font-medium {{ $tc[$ticket->status] ?? 'bg-gray-100 text-gray-600' }} shrink-0">
                {{ $ticket->status === 'on_progress' ? 'Dalam Proses' : ucfirst($ticket->status) }}
            </span>
        </a>
        @endforeach
    </div>
</div>
@endif

{{-- Riwayat Tagihan --}}
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5">
    <div class="flex items-center justify-between mb-4">
        <h3 class="text-sm font-bold text-gray-700 flex items-center gap-2">
            <i class="fas fa-history text-purple-500"></i> Riwayat Tagihan
        </h3>
        <a href="{{ route('pelanggan.invoices') }}" class="text-xs text-purple-600 font-medium hover:underline">Lihat Semua</a>
    </div>
    <div class="space-y-2">
        @forelse($recentInvoices as $inv)
        @php $sc = ['paid'=>'bg-purple-100 text-purple-700','unpaid'=>'bg-yellow-100 text-yellow-700','overdue'=>'bg-red-100 text-red-700']; @endphp
        <div class="flex items-center justify-between py-2 border-b border-gray-50 last:border-0">
            <div>
                <p class="text-sm font-medium text-gray-800">{{ \Carbon\Carbon::parse($inv->period_start)->isoFormat('MMMM YYYY') }}</p>
                <p class="text-xs text-gray-400">{{ $inv->invoice_number }}</p>
            </div>
            <div class="text-right">
                <p class="text-sm font-bold text-gray-800">Rp {{ number_format($inv->total_amount, 0, ',', '.') }}</p>
                <span class="text-xs px-2 py-0.5 rounded-full font-medium {{ $sc[$inv->status] ?? 'bg-gray-100 text-gray-600' }}">
                    {{ ucfirst($inv->status) }}
                </span>
            </div>
        </div>
        @empty
        <p class="text-sm text-gray-400 text-center py-4">Belum ada tagihan.</p>
        @endforelse
    </div>
</div>
@push('scripts')
<script>
function formatBytes(bytes) {
    if (!bytes || bytes === 0) return '0 B';
    const units = ['B', 'KB', 'MB', 'GB', 'TB'];
    const i = Math.floor(Math.log(bytes) / Math.log(1024));
    return (bytes / Math.pow(1024, i)).toFixed(2) + ' ' + units[i];
}
function formatDate(iso) {
    if (!iso) return '-';
    const d = new Date(iso);
    return d.toLocaleDateString('id-ID', {day:'2-digit', month:'short', year:'numeric', hour:'2-digit', minute:'2-digit'});
}
fetch('{{ route('pelanggan.usage-api') }}')
    .then(r => r.json())
    .then(data => {
        document.getElementById('usage-loading').classList.add('hidden');
        if (data.online) {
            document.getElementById('usage-uptime').textContent = data.uptime ?? '-';
            document.getElementById('usage-down').textContent   = formatBytes(data.bytes_in);
            document.getElementById('usage-up').textContent     = formatBytes(data.bytes_out);
            document.getElementById('usage-online').classList.remove('hidden');
        } else if (data.has_saved) {
            document.getElementById('usage-recorded-at').textContent = formatDate(data.recorded_at);
            document.getElementById('usage-down-saved').textContent  = formatBytes(data.bytes_in);
            document.getElementById('usage-up-saved').textContent    = formatBytes(data.bytes_out);
            document.getElementById('usage-offline-saved').classList.remove('hidden');
        } else if (data.reason === 'no_pppoe') {
            document.getElementById('usage-no-pppoe').classList.remove('hidden');
        } else {
            document.getElementById('usage-offline').classList.remove('hidden');
        }
    })
    .catch(() => {
        document.getElementById('usage-loading').classList.add('hidden');
        document.getElementById('usage-error').classList.remove('hidden');
    });
</script>
@endpush
@endsection
