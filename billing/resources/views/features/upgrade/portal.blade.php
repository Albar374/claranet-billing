@extends('portal.layout')
@section('title', 'Ubah Paket')

@php
    $rp  = fn($v) => 'Rp ' . number_format((float) $v, 0, ',', '.');
    $cur = $customer->package;
@endphp

@section('content')

{{-- Paket saat ini --}}
<div class="rounded-2xl p-6 text-white" style="background:linear-gradient(90deg,var(--pt-g2) 0%,var(--pt-alt) 100%);">
    <div class="flex items-center gap-4">
        <div class="w-14 h-14 bg-white/20 rounded-2xl flex items-center justify-center shrink-0">
            <i class="fas fa-wifi text-white text-2xl"></i>
        </div>
        <div class="min-w-0">
            <p class="text-white opacity-90 text-sm font-medium">Paket Anda saat ini</p>
            <p class="text-2xl font-extrabold leading-tight truncate">{{ $cur?->name ?? '-' }}</p>
            <p class="text-white opacity-90 text-sm">{{ $cur ? $rp($cur->price) . ' / bulan' : '' }}</p>
        </div>
    </div>
</div>

@if($errors->any())
<div class="px-4 py-2.5 bg-red-50 border border-red-200 text-red-700 text-sm rounded-xl">{{ $errors->first() }}</div>
@endif

@if(!$ready)
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6 text-center text-sm text-gray-500">Fitur ubah paket belum tersedia.</div>
@else

{{-- Pengajuan menunggu --}}
@if($pending)
<div class="bg-amber-50 border border-amber-200 rounded-2xl p-4 flex items-start gap-3">
    <i class="fas fa-hourglass-half text-amber-500 mt-0.5"></i>
    <div class="flex-1 text-sm">
        <p class="font-semibold text-amber-800">Pengajuan ke {{ $pending->toPackage?->name }} menunggu persetujuan {{ $approverLabel }}.</p>
        <p class="text-amber-700 text-xs mt-0.5">Estimasi {{ $pending->prorata_amount < 0 ? 'kredit' : 'tagihan selisih' }}: {{ $rp(abs($pending->prorata_amount)) }} (dihitung ulang saat disetujui).</p>
    </div>
    <form method="POST" action="{{ route('pelanggan.paket.cancel', $pending) }}" onsubmit="return confirm('Batalkan pengajuan ini?')">
        @csrf
        <button class="text-xs px-3 py-1.5 rounded-lg bg-white border border-amber-300 text-amber-700">Batalkan</button>
    </form>
</div>
@endif

{{-- Pilih paket --}}
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5" id="pkgChangeBox">
    <h3 class="text-sm font-bold text-gray-700 mb-1 flex items-center gap-2">
        <i class="fas fa-right-left text-purple-500"></i> Upgrade / Downgrade Paket
    </h3>
    <p class="text-xs text-gray-500 mb-4">Selisih harga dihitung <b>prorata</b> sesuai sisa hari periode tagihan berjalan. Upgrade → tagihan selisih; downgrade → kredit.</p>

    @if(!$portalEnabled)
        <p class="text-sm text-gray-500">Ubah paket mandiri sedang tidak tersedia. Silakan hubungi CS kami.</p>
    @elseif($customer->status !== 'active')
        <p class="text-sm text-gray-500">Ubah paket hanya tersedia untuk layanan berstatus aktif.</p>
    @elseif($options->isEmpty())
        <p class="text-sm text-gray-500">Belum ada paket lain yang tersedia untuk area Anda.</p>
    @else
    <form method="POST" action="{{ route('pelanggan.paket.store') }}" class="space-y-3">
        @csrf
        <div class="grid sm:grid-cols-2 gap-3">
            @foreach($options as $opt)
            @php $p = $opt['package']; $q = $opt['quote']; $down = $q['direction'] === 'downgrade'; $disabled = ($down && !$allowDown) || $pending; @endphp
            <label class="pkg-opt block relative rounded-xl border-2 p-4 transition-colors {{ $disabled ? 'opacity-50 cursor-not-allowed border-gray-100' : 'cursor-pointer border-gray-100 hover:border-purple-300' }}">
                <input type="radio" name="package_id" value="{{ $p->id }}" class="sr-only" @disabled($disabled)>
                <div class="flex items-start justify-between gap-2">
                    <div class="min-w-0">
                        <p class="font-bold text-gray-800 truncate">{{ $p->name }}</p>
                        <p class="text-xs text-gray-500">{{ $p->speed_label !== '—' ? $p->speed_label : '' }}</p>
                    </div>
                    <span class="shrink-0 px-2 py-0.5 rounded-full text-[10px] font-semibold {{ $down ? 'bg-orange-100 text-orange-700' : 'bg-blue-100 text-blue-700' }}">
                        {{ $down ? 'Downgrade' : ($q['direction'] === 'upgrade' ? 'Upgrade' : 'Ganti') }}
                    </span>
                </div>
                <p class="text-lg font-extrabold text-purple-700 mt-2">{{ $rp($p->price) }}<span class="text-xs font-medium text-gray-400"> /bulan</span></p>
                <div class="mt-2 text-[11px] text-gray-600 bg-gray-50 rounded-lg px-2.5 py-1.5">
                    Sisa {{ $q['remaining_days'] }} dari {{ $q['total_days'] }} hari →
                    @if($q['prorata_amount'] > 0)
                        tagihan selisih <b class="text-gray-800">{{ $rp($q['prorata_amount']) }}</b>
                    @elseif($q['prorata_amount'] < 0)
                        kredit <b class="text-emerald-700">{{ $rp(abs($q['prorata_amount'])) }}</b>
                    @else
                        tanpa selisih bulan ini
                    @endif
                </div>
                @if($down && !$allowDown)<p class="text-[11px] text-red-500 mt-1">Downgrade via CS.</p>@endif
            </label>
            @endforeach
        </div>

        <div id="pkgConfirm" class="space-y-3" style="display:none">
            <textarea name="note" rows="2" maxlength="500" placeholder="Catatan (opsional)"
                      class="w-full border border-gray-200 rounded-xl px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-purple-400"></textarea>
            <label class="flex items-start gap-2 text-xs text-gray-600">
                <input type="checkbox" name="agree" value="1" class="mt-0.5 rounded border-gray-300 text-purple-600">
                <span>Saya setuju paket diubah setelah disetujui {{ $approverLabel }}, dengan tagihan/kredit selisih prorata seperti di atas. Tagihan bulan berikutnya mengikuti harga paket baru.</span>
            </label>
            <button class="w-full sm:w-auto px-5 py-2.5 bg-purple-600 text-white text-sm font-semibold rounded-xl hover:bg-purple-700">
                <i class="fas fa-paper-plane mr-1"></i> Ajukan Ubah Paket
            </button>
        </div>
    </form>
    @endif
</div>

{{-- Cuti berlangganan --}}
@if($holdEnabled || $openHold)
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5">
    <h3 class="text-sm font-bold text-gray-700 mb-1 flex items-center gap-2">
        <i class="fas fa-umbrella-beach text-purple-500"></i> Cuti Berlangganan
    </h3>
    <p class="text-xs text-gray-500 mb-4">Berhenti sementara 1–{{ $maxMonths }} bulan (mis. mudik/pindah sementara). Layanan dinonaktifkan sementara <b>tanpa tagihan</b> dan aktif kembali otomatis di akhir masa cuti.</p>

    @if($openHold)
        <div class="rounded-xl bg-purple-50 border border-purple-100 p-4 text-sm flex items-start gap-3">
            <i class="fas fa-calendar-check text-purple-500 mt-0.5"></i>
            <div class="flex-1">
                <p class="font-semibold text-purple-800">{{ $openHold->statusLabel() }}: {{ $openHold->start_date->isoFormat('D MMM YYYY') }} – {{ $openHold->end_date->isoFormat('D MMM YYYY') }}</p>
                <p class="text-xs text-purple-700">{{ $openHold->months }} bulan · aktif kembali otomatis {{ $openHold->end_date->isoFormat('D MMM YYYY') }}</p>
            </div>
            @if(in_array($openHold->status, ['pending', 'scheduled'], true))
            <form method="POST" action="{{ route('pelanggan.paket.hold.cancel', $openHold) }}" onsubmit="return confirm('Batalkan pengajuan cuti?')">
                @csrf
                <button class="text-xs px-3 py-1.5 rounded-lg bg-white border border-purple-200 text-purple-700">Batalkan</button>
            </form>
            @endif
        </div>
    @elseif($customer->status !== 'active')
        <p class="text-sm text-gray-500">Cuti hanya dapat diajukan untuk layanan berstatus aktif.</p>
    @else
    <form method="POST" action="{{ route('pelanggan.paket.hold.store') }}" class="grid sm:grid-cols-3 gap-3">
        @csrf
        <label class="block">
            <span class="block text-xs text-gray-500 mb-1">Mulai tanggal</span>
            <input type="date" name="start_date" required min="{{ today()->toDateString() }}" max="{{ today()->addDays(60)->toDateString() }}"
                   value="{{ old('start_date', today()->addDay()->toDateString()) }}"
                   class="w-full border border-gray-200 rounded-xl px-3 py-2 text-sm">
        </label>
        <label class="block">
            <span class="block text-xs text-gray-500 mb-1">Lama cuti</span>
            <select name="months" class="w-full border border-gray-200 rounded-xl px-3 py-2 text-sm bg-white">
                @for($m = 1; $m <= $maxMonths; $m++)<option value="{{ $m }}">{{ $m }} bulan</option>@endfor
            </select>
        </label>
        <label class="block sm:col-span-3">
            <span class="block text-xs text-gray-500 mb-1">Alasan (opsional)</span>
            <input type="text" name="reason" maxlength="500" class="w-full border border-gray-200 rounded-xl px-3 py-2 text-sm" placeholder="mis. mudik, rumah kosong sementara">
        </label>
        <div class="sm:col-span-3">
            <button class="w-full sm:w-auto px-5 py-2.5 bg-white border-2 border-purple-600 text-purple-700 text-sm font-semibold rounded-xl hover:bg-purple-50"
                    onclick="return confirm('Ajukan cuti berlangganan? Selama cuti internet tidak dapat digunakan.')">
                <i class="fas fa-paper-plane mr-1"></i> Ajukan Cuti
            </button>
        </div>
    </form>
    @endif
</div>
@endif

{{-- Riwayat --}}
@if($requests->isNotEmpty() || $holds->isNotEmpty())
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5">
    <h3 class="text-sm font-bold text-gray-700 mb-3 flex items-center gap-2"><i class="fas fa-history text-gray-400"></i> Riwayat Pengajuan</h3>
    <div class="space-y-2">
        @foreach($requests as $r)
        <div class="flex items-center gap-3 p-3 rounded-xl bg-gray-50">
            <i class="fas fa-right-left text-purple-500 w-5 text-center"></i>
            <div class="flex-1 min-w-0">
                <p class="text-sm font-semibold text-gray-800 truncate">{{ $r->fromPackage?->name ?? '-' }} → {{ $r->toPackage?->name ?? '-' }}</p>
                <p class="text-[11px] text-gray-400">{{ $r->created_at->format('d/m/Y H:i') }}
                    @if($r->status === 'applied' && $r->prorata_amount != 0) · {{ $r->prorata_amount < 0 ? 'kredit' : 'tagihan' }} {{ $rp(abs($r->prorata_amount)) }}@endif
                    @if($r->admin_note) · {{ $r->admin_note }}@endif
                </p>
            </div>
            <span class="shrink-0 px-2 py-0.5 rounded-full text-[10px] font-medium {{ $r->statusBadge() }}">{{ $r->statusLabel() }}</span>
        </div>
        @endforeach
        @foreach($holds as $h)
        <div class="flex items-center gap-3 p-3 rounded-xl bg-gray-50">
            <i class="fas fa-umbrella-beach text-purple-500 w-5 text-center"></i>
            <div class="flex-1 min-w-0">
                <p class="text-sm font-semibold text-gray-800 truncate">Cuti {{ $h->months }} bulan</p>
                <p class="text-[11px] text-gray-400">{{ $h->start_date->isoFormat('D MMM YYYY') }} – {{ $h->end_date->isoFormat('D MMM YYYY') }}@if($h->admin_note) · {{ $h->admin_note }}@endif</p>
            </div>
            <span class="shrink-0 px-2 py-0.5 rounded-full text-[10px] font-medium {{ $h->statusBadge() }}">{{ $h->statusLabel() }}</span>
        </div>
        @endforeach
    </div>
</div>
@endif

@endif
@endsection

@push('scripts')
<script>
(function () {
    const box = document.getElementById('pkgChangeBox');
    if (!box) return;
    box.addEventListener('change', function (e) {
        if (!e.target.matches('input[name="package_id"]')) return;
        box.querySelectorAll('.pkg-opt').forEach(function (l) {
            const on = l.querySelector('input').checked;
            l.style.borderColor = on ? 'var(--pt-g2)' : '';
            l.style.backgroundColor = on ? 'var(--pt-tint)' : '';
        });
        const c = document.getElementById('pkgConfirm');
        if (c) c.style.display = '';
    });
})();
</script>
@endpush
