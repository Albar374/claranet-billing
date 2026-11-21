@extends('portal.layout')
@section('title', 'Speed Boost')

@use('App\Support\Features\BoostView')
@php
    $saldoUrl = \Illuminate\Support\Facades\Route::has('pelanggan.saldo.index') ? route('pelanggan.saldo.index') : null;
@endphp

@section('content')

{{-- Kartu utama: paket saat ini + saldo --}}
<div class="rounded-2xl p-6 text-white" style="background:linear-gradient(90deg,#f97316 0%,#db2777 100%);">
    <div class="flex items-center gap-4">
        <div class="w-16 h-16 bg-white/20 rounded-2xl flex items-center justify-center shrink-0" style="background:rgba(255,255,255,.2);">
            <i class="fas fa-bolt text-white text-3xl"></i>
        </div>
        <div class="min-w-0">
            <p class="text-white opacity-90 text-sm font-medium">Speed Boost</p>
            <p class="text-2xl font-extrabold leading-tight">Tambah kecepatan sementara</p>
            <p class="text-white opacity-90 text-xs mt-1">
                Paket Anda: {{ $customer->package?->name ?? '-' }}. Setelah masa boost habis, kecepatan otomatis kembali ke paket.
            </p>
        </div>
    </div>
    <div class="mt-4 flex items-center justify-between gap-3 rounded-xl px-4 py-3" style="background:rgba(255,255,255,.15);">
        <div class="text-sm">
            <p class="text-xs opacity-90">Saldo Kamu</p>
            <p class="text-xl font-extrabold leading-none">{{ BoostView::rp($balance) }}</p>
        </div>
        @if($saldoUrl)
        <a href="{{ $saldoUrl }}" class="text-xs font-semibold px-3 py-2 rounded-xl" style="background:rgba(255,255,255,.2);">Top Up <i class="fas fa-chevron-right text-[10px]"></i></a>
        @endif
    </div>
</div>

{{-- Boost aktif --}}
@if($active)
@php $end = BoostView::date($active->ends_at); @endphp
<div class="bg-white rounded-2xl shadow-sm border-2 border-orange-200 p-5">
    <div class="flex items-start gap-3">
        <div class="w-11 h-11 rounded-xl bg-orange-100 flex items-center justify-center shrink-0"><i class="fas fa-rocket text-orange-600 text-lg"></i></div>
        <div class="flex-1 min-w-0">
            <p class="text-xs font-semibold text-orange-600 uppercase tracking-wide">Boost sedang aktif</p>
            <p class="text-lg font-bold text-gray-800 leading-tight">{{ $active->boost?->name ?? 'Speed Boost' }}</p>
            <p class="text-sm text-gray-500">{{ BoostView::speedLabel($active->boost) }}</p>
        </div>
    </div>
    <div class="mt-4 grid grid-cols-2 gap-3">
        <div class="rounded-xl bg-orange-50 p-3">
            <p class="text-[11px] text-gray-500">Sisa waktu</p>
            <p class="text-base font-extrabold text-orange-600" data-boost-end="{{ $end?->toIso8601String() }}">{{ BoostView::remainingLabel($active) }}</p>
        </div>
        <div class="rounded-xl bg-gray-50 p-3">
            <p class="text-[11px] text-gray-500">Berakhir</p>
            <p class="text-base font-bold text-gray-800">{{ $end?->format('d/m/Y H:i') ?? '-' }}</p>
        </div>
    </div>
    <p class="text-[11px] text-gray-400 mt-3">Pembelian boost berikutnya bisa dilakukan setelah boost ini berakhir.</p>
</div>
@endif

{{-- Pilihan paket boost --}}
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5">
    <h3 class="text-sm font-bold text-gray-700 mb-3 flex items-center gap-2">
        <i class="fas fa-bolt text-orange-500"></i> Pilih Speed Boost
    </h3>
    @if($products->isEmpty())
    <div class="text-center py-10">
        <div class="w-16 h-16 bg-orange-50 rounded-2xl flex items-center justify-center mx-auto mb-3">
            <i class="fas fa-bolt text-orange-300 text-2xl"></i>
        </div>
        <p class="text-sm font-semibold text-gray-500">Belum Ada Paket Boost</p>
        <p class="text-xs text-gray-400 mt-1">Paket Speed Boost untuk akun Anda belum tersedia.</p>
    </div>
    @else
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
        @foreach($products as $p)
        @php $b = $p['boost']; $reason = $p['reason']; @endphp
        <div class="rounded-xl border {{ $reason ? 'border-gray-200' : 'border-orange-200' }} p-4 flex flex-col">
            <div class="flex items-start justify-between gap-2">
                <div class="min-w-0">
                    <p class="text-sm font-bold text-gray-800 truncate">{{ $b->name }}</p>
                    <p class="text-xs text-gray-500">{{ BoostView::speedLabel($b) }} · {{ BoostView::durationLabel($b->duration_hours) }}</p>
                </div>
                <span class="shrink-0 text-sm font-extrabold text-orange-600">{{ BoostView::rp((float) $b->price) }}</span>
            </div>
            @if($b->description)
            <p class="text-xs text-gray-500 mt-2">{{ $b->description }}</p>
            @endif
            <div class="mt-3 pt-3 border-t border-gray-100 mt-auto">
                @if($reason)
                <p class="text-[11px] text-gray-400"><i class="fas fa-info-circle mr-1"></i>{{ $reason }}</p>
                @else
                <form method="POST" action="{{ route('pelanggan.boost.buy', $b->id) }}"
                      onsubmit="if(!confirm(@js('Beli ' . $b->name . ' (' . BoostView::speedLabel($b) . ', ' . BoostView::durationLabel($b->duration_hours) . ') seharga ' . BoostView::rp((float) $b->price) . '? Saldo akan langsung terpotong dan koneksi tersambung ulang sebentar.'))) return false; this.querySelector('button').disabled = true; return true;">
                    @csrf
                    <button type="submit" class="w-full px-4 py-2.5 bg-orange-500 hover:bg-orange-600 text-white text-sm font-semibold rounded-xl disabled:opacity-60">
                        <i class="fas fa-bolt mr-1"></i> Beli Sekarang
                    </button>
                </form>
                @endif
            </div>
        </div>
        @endforeach
    </div>
    <p class="text-[11px] text-gray-400 mt-3">Dibayar dari saldo. Saat boost mulai dan berakhir, koneksi internet akan tersambung ulang beberapa detik.</p>
    @endif
</div>

{{-- Riwayat --}}
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5">
    <h3 class="text-sm font-bold text-gray-700 mb-4 flex items-center gap-2">
        <i class="fas fa-history text-orange-500"></i> Riwayat Boost
    </h3>
    @if($history->isEmpty())
    <p class="text-sm text-gray-400 text-center py-6">Belum ada riwayat Speed Boost.</p>
    @else
    <div class="space-y-2">
        @foreach($history as $h)
        @php
            $tone = match($h->status) {
                'active'    => 'bg-green-100 text-green-700',
                'failed'    => 'bg-red-100 text-red-700',
                'cancelled' => 'bg-yellow-100 text-yellow-700',
                default     => 'bg-gray-100 text-gray-600',
            };
            $hs = BoostView::date($h->starts_at); $he = BoostView::date($h->ends_at);
        @endphp
        <div class="flex items-center gap-3 p-3 rounded-xl bg-gray-50">
            <div class="w-10 h-10 rounded-xl flex items-center justify-center shrink-0 bg-orange-100">
                <i class="fas fa-bolt text-orange-500 text-sm"></i>
            </div>
            <div class="flex-1 min-w-0">
                <p class="text-sm font-semibold text-gray-800 truncate">{{ $h->boost?->name ?? 'Speed Boost' }}</p>
                <p class="text-[11px] text-gray-400">{{ $hs?->format('d/m/Y H:i') ?? '-' }} – {{ $he?->format('d/m/Y H:i') ?? '-' }}</p>
            </div>
            <div class="text-right shrink-0">
                <p class="text-sm font-extrabold text-gray-700">{{ BoostView::rp((float) $h->price) }}</p>
                <span class="inline-flex px-2 py-0.5 rounded-full text-[10px] font-semibold {{ $tone }}">{{ BoostView::STATUS_LABEL[$h->status] ?? ucfirst((string) $h->status) }}</span>
            </div>
        </div>
        @endforeach
    </div>
    @endif
</div>

@endsection

@push('scripts')
<script>
// Hitung mundur sisa waktu boost aktif (dibulatkan per menit; reload saat habis agar status segar).
(function () {
    const el = document.querySelector('[data-boost-end]');
    if (!el || !el.dataset.boostEnd) return;
    const end = new Date(el.dataset.boostEnd).getTime();
    const tick = () => {
        const s = Math.max(0, Math.floor((end - Date.now()) / 1000));
        if (s <= 0) { el.textContent = 'Berakhir'; setTimeout(() => location.reload(), 90000); return; }
        const d = Math.floor(s / 86400), h = Math.floor(s % 86400 / 3600), m = Math.floor(s % 3600 / 60);
        el.textContent = [d ? d + ' hari' : '', h ? h + ' jam' : '', !d ? m + ' menit' : ''].filter(Boolean).join(' ') || 'kurang dari 1 menit';
        setTimeout(tick, 30000);
    };
    tick();
})();
</script>
@endpush
