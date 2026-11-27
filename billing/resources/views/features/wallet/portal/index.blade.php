@extends('portal.layout')
@section('title', 'Saldo Saya')

@section('content')

@if(session('success'))
<div class="px-4 py-2.5 bg-green-50 border border-green-200 text-green-700 text-sm rounded-xl">{{ session('success') }}</div>
@endif
@if(session('error'))
<div class="px-4 py-2.5 bg-red-50 border border-red-200 text-red-700 text-sm rounded-xl">{{ session('error') }}</div>
@endif

{{-- Kartu saldo --}}
<div class="rounded-2xl p-6 text-white" style="background:linear-gradient(90deg,var(--pt-g2) 0%,#2563eb 100%);">
    <div class="flex items-center gap-4">
        <div class="w-16 h-16 bg-white/20 rounded-2xl flex items-center justify-center shrink-0">
            <i class="fas fa-wallet text-white text-3xl"></i>
        </div>
        <div class="min-w-0">
            <p class="text-white opacity-90 text-sm font-medium">Saldo Kamu</p>
            <p class="text-4xl font-extrabold leading-none">Rp {{ number_format((float) $wallet->balance, 0, ',', '.') }}</p>
            <p class="text-white opacity-90 text-xs mt-1">Dipakai untuk membayar tagihan internet</p>
        </div>
    </div>

    <form method="POST" action="{{ route('pelanggan.saldo.autopay') }}" class="mt-4 flex items-center justify-between gap-3 rounded-xl px-4 py-3" style="background:rgba(255,255,255,.15);">
        @csrf
        <input type="hidden" name="auto_pay" value="{{ $wallet->auto_pay ? 0 : 1 }}">
        <div class="text-sm">
            <p class="font-semibold">Auto-bayar tagihan</p>
            <p class="text-xs opacity-90">{{ $wallet->auto_pay ? 'Aktif — tagihan dibayar otomatis bila saldo cukup' : 'Nonaktif' }}</p>
        </div>
        <button type="submit" title="Ubah auto-bayar"
                style="position:relative;display:inline-block;width:48px;height:28px;border-radius:9999px;flex-shrink:0;background:{{ $wallet->auto_pay ? '#4ade80' : 'rgba(255,255,255,.3)' }};">
            <span style="position:absolute;top:4px;left:{{ $wallet->auto_pay ? '24px' : '4px' }};width:20px;height:20px;border-radius:9999px;background:#fff;box-shadow:0 1px 2px rgba(0,0,0,.2);"></span>
        </button>
    </form>
</div>

{{-- Bayar Otomatis --}}
@if(!empty($autopay))
@php
    $apNext  = $autopay['next_invoice'];
    $apShort = (int) $autopay['shortfall'];
    $apSuggest = $apShort > 0 ? min($max, max($min, (int) (ceil($apShort / 1000) * 1000))) : 0;
@endphp
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5">
    <div class="flex items-center justify-between gap-3 mb-3">
        <h3 class="text-sm font-bold text-gray-700 flex items-center gap-2">
            <i class="fas fa-rotate text-purple-500"></i> Bayar Otomatis
        </h3>
        @if($autopay['auto_pay'])
        <span class="inline-flex px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-green-100 text-green-700">Aktif</span>
        @else
        <span class="inline-flex px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-gray-100 text-gray-500">Nonaktif</span>
        @endif
    </div>

    @if($apNext)
    <div class="flex items-center gap-3 p-3 rounded-xl bg-gray-50">
        <div class="w-10 h-10 rounded-xl bg-purple-100 flex items-center justify-center shrink-0">
            <i class="fas fa-file-invoice text-purple-600 text-sm"></i>
        </div>
        <div class="flex-1 min-w-0">
            <p class="text-[11px] text-gray-500">{{ $apNext['estimated'] ? 'Perkiraan tagihan berikutnya' : 'Tagihan berikutnya' }}</p>
            <p class="text-sm font-semibold text-gray-800 truncate">
                Rp {{ number_format((float) $apNext['amount'], 0, ',', '.') }}
                @if(!$apNext['estimated'] && $apNext['number'])<span class="text-[11px] font-normal text-gray-400">· {{ $apNext['number'] }}</span>@endif
            </p>
            @if($apNext['due_date'])
            <p class="text-[11px] text-gray-500">Jatuh tempo {{ \Carbon\Carbon::parse($apNext['due_date'])->format('d/m/Y') }}</p>
            @endif
        </div>
    </div>

    @if($apShort > 0)
    <div class="mt-3 p-3 rounded-xl bg-red-50 text-red-700 text-xs flex items-center justify-between gap-3">
        <span><i class="fas fa-triangle-exclamation mr-1"></i> Saldo kurang <b>Rp {{ number_format($apShort, 0, ',', '.') }}</b>{{ $autopay['auto_pay'] ? ' agar tagihan terbayar otomatis.' : '.' }}</span>
        @if($gateway)
        <a href="#topup" onclick="var el=document.getElementById('topupAmt'); if(el){el.value={{ $apSuggest }};}"
           class="shrink-0 px-3 py-1.5 bg-purple-600 hover:bg-purple-700 text-white font-semibold rounded-lg">Isi Saldo</a>
        @endif
    </div>
    @else
    <div class="mt-3 p-3 rounded-xl bg-green-50 text-green-700 text-xs">
        <i class="fas fa-circle-check mr-1"></i> Saldo cukup untuk tagihan ini.
    </div>
    @endif
    @else
    <p class="text-sm text-gray-500">Belum ada tagihan berikutnya.</p>
    @endif

    <p class="text-[11px] text-gray-400 mt-3">
        {{ $autopay['auto_pay'] ? $autopay['pay_day_info'] . ' bila saldo cukup.' : 'Aktifkan auto-bayar (tombol di kartu saldo) agar tagihan dibayar otomatis dari saldo.' }}
    </p>
</div>
@endif

{{-- Top up --}}
<div id="topup" class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5">
    <h3 class="text-sm font-bold text-gray-700 mb-3 flex items-center gap-2">
        <i class="fas fa-plus-circle text-purple-500"></i> Top Up Saldo
    </h3>
    @if($gateway)
    <form method="POST" action="{{ route('pelanggan.saldo.topup') }}" class="space-y-3">
        @csrf
        <div class="grid grid-cols-3 gap-2">
            @foreach([50000, 100000, 150000, 200000, 300000, 500000] as $preset)
                @if($preset >= $min && $preset <= $max)
                <button type="button" onclick="document.getElementById('topupAmt').value={{ $preset }}"
                        class="px-2 py-2 rounded-xl border border-gray-200 bg-white text-gray-700 hover:border-purple-500 hover:text-purple-700 text-xs font-semibold">Rp {{ number_format($preset, 0, ',', '.') }}</button>
                @endif
            @endforeach
        </div>
        <div class="flex gap-2">
            <input type="number" id="topupAmt" name="amount" value="{{ old('amount', max($min, 50000)) }}" min="{{ $min }}" max="{{ $max }}" step="1000" required
                   class="flex-1 px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-purple-500">
            <button type="submit" class="px-4 py-2.5 bg-purple-600 hover:bg-purple-700 text-white text-sm font-semibold rounded-xl">
                <i class="fas fa-arrow-right mr-1"></i> Bayar
            </button>
        </div>
        <p class="text-[11px] text-gray-400">Minimal Rp {{ number_format($min, 0, ',', '.') }} · maksimal Rp {{ number_format($max, 0, ',', '.') }}. Bayar via QRIS / Virtual Account / e-wallet.</p>
    </form>
    @else
    <p class="text-sm text-gray-500">Top up online belum tersedia. Silakan top up melalui kasir / admin kami.</p>
    @endif

    @foreach($pendingTopups as $t)
    <a href="{{ $t->payment_url }}" class="mt-3 flex items-center justify-between gap-2 p-3 rounded-xl bg-yellow-50 text-yellow-800 text-xs">
        <span><i class="fas fa-clock mr-1"></i> Menunggu pembayaran Rp {{ number_format((float) $t->amount, 0, ',', '.') }}</span>
        <span class="font-semibold">Lanjutkan <i class="fas fa-chevron-right"></i></span>
    </a>
    @endforeach
</div>

{{-- Tagihan belum lunas --}}
@if($unpaid->isNotEmpty())
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5">
    <h3 class="text-sm font-bold text-gray-700 mb-3 flex items-center gap-2">
        <i class="fas fa-file-invoice text-red-500"></i> Tagihan Belum Lunas
    </h3>
    <div class="space-y-2">
        @foreach($unpaid as $inv)
        @php $sisa = max(0, (float) $inv->total_amount - (float) $inv->paid_amount); @endphp
        <div class="flex items-center gap-3 p-3 rounded-xl bg-gray-50">
            <div class="flex-1 min-w-0">
                <p class="text-sm font-semibold text-gray-800 truncate">{{ $inv->invoice_number }}</p>
                <p class="text-[11px] text-gray-500">Jatuh tempo {{ optional($inv->due_date)->format('d/m/Y') }} · Rp {{ number_format($sisa, 0, ',', '.') }}</p>
            </div>
            @if((float) $wallet->balance >= $sisa)
            <form method="POST" action="{{ route('pelanggan.saldo.pay', $inv->id) }}" onsubmit="return confirm('Bayar tagihan ini dari saldo?')">
                @csrf
                <button class="px-3 py-1.5 bg-green-600 hover:bg-green-700 text-white text-xs font-semibold rounded-lg">Bayar dari saldo</button>
            </form>
            @else
            <span class="text-[11px] text-gray-400">Saldo kurang</span>
            @endif
        </div>
        @endforeach
    </div>
</div>
@endif

{{-- Riwayat --}}
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5">
    <h3 class="text-sm font-bold text-gray-700 mb-4 flex items-center gap-2">
        <i class="fas fa-history text-purple-500"></i> Riwayat Saldo
    </h3>
    @if($history->isEmpty())
    <div class="text-center py-10">
        <div class="w-16 h-16 bg-purple-50 rounded-2xl flex items-center justify-center mx-auto mb-3">
            <i class="fas fa-wallet text-purple-300 text-2xl"></i>
        </div>
        <p class="text-sm font-semibold text-gray-500">Belum Ada Transaksi</p>
        <p class="text-xs text-gray-400 mt-1">Top up saldo untuk membayar tagihan lebih mudah.</p>
    </div>
    @else
    <div class="space-y-2">
        @foreach($history as $tx)
        @php $in = (float) $tx->amount >= 0; @endphp
        <div class="flex items-center gap-3 p-3 rounded-xl {{ $in ? 'bg-green-50' : 'bg-red-50' }}">
            <div class="w-10 h-10 rounded-xl flex items-center justify-center shrink-0 {{ $in ? 'bg-green-100' : 'bg-red-100' }}">
                <i class="fas {{ $in ? 'fa-arrow-down text-green-600' : 'fa-arrow-up text-red-600' }} text-sm"></i>
            </div>
            <div class="flex-1 min-w-0">
                <p class="text-sm font-semibold text-gray-800 truncate">{{ $tx->note ?: $tx->typeLabel() }}</p>
                <p class="text-[11px] text-gray-400">{{ $tx->typeLabel() }} · {{ $tx->created_at->format('d/m/Y H:i') }}</p>
            </div>
            <div class="text-right shrink-0">
                <p class="text-sm font-extrabold {{ $in ? 'text-green-600' : 'text-red-600' }}">{{ $in ? '+' : '-' }}Rp {{ number_format(abs((float) $tx->amount), 0, ',', '.') }}</p>
                <p class="text-[10px] text-gray-400">Saldo Rp {{ number_format((float) $tx->balance_after, 0, ',', '.') }}</p>
            </div>
        </div>
        @endforeach
    </div>
    @if($history->hasPages())
    <div class="mt-4">{{ $history->links() }}</div>
    @endif
    @endif
</div>

@endsection
