@extends('layouts.reseller-portal')
@section('title', 'Invoice ' . $invoice->invoice_number)
@section('header', 'Detail Invoice')

@section('content')
<div class="space-y-5">

    {{-- Header --}}
    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <div class="flex items-center gap-2 mb-1">
                <a href="{{ route('reseller.invoices') }}" class="text-gray-400 hover:text-gray-600 text-sm">
                    <i class="fas fa-arrow-left mr-1"></i> Tagihan
                </a>
            </div>
            <h1 class="text-2xl font-bold text-gray-800 font-mono">{{ $invoice->invoice_number }}</h1>
            <p class="text-gray-500 text-sm mt-0.5">{{ \Carbon\Carbon::parse($invoice->created_at)->isoFormat('D MMMM YYYY, HH:mm') }}</p>
        </div>
        <div class="flex gap-2 flex-wrap">
            <a href="{{ route('reseller.invoices.print', $invoice) }}" target="_blank"
               class="inline-flex items-center gap-2 px-4 py-2 bg-white text-gray-700 text-sm font-medium rounded-xl border border-gray-200 hover:bg-gray-50">
                <i class="fas fa-print"></i> Print
            </a>
            <a href="{{ route('reseller.invoices.pdf', $invoice) }}"
               class="inline-flex items-center gap-2 px-4 py-2 bg-white text-gray-700 text-sm font-medium rounded-xl border border-gray-200 hover:bg-gray-50">
                <i class="fas fa-file-pdf text-red-500"></i> PDF
            </a>
            @if($invoice->customer->whatsapp ?? false)
            <form method="POST" action="{{ route('reseller.invoices.send-wa', $invoice) }}">
                @csrf
                <button type="submit" class="inline-flex items-center gap-2 px-4 py-2 bg-green-500 text-white text-sm font-medium rounded-xl hover:bg-green-600">
                    <i class="fab fa-whatsapp"></i> Kirim WA
                </button>
            </form>
            @endif
        </div>
    </div>

    @if(session('success'))
    <div class="bg-green-50 border border-green-200 text-green-700 px-4 py-2.5 rounded-xl text-sm">{{ session('success') }}</div>
    @endif
    @if(session('error'))
    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-2.5 rounded-xl text-sm">{{ session('error') }}</div>
    @endif
    @if(session('info'))
    <div class="bg-blue-50 border border-blue-200 text-blue-700 px-4 py-2.5 rounded-xl text-sm">{{ session('info') }}</div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">

        {{-- Invoice Detail --}}
        <div class="lg:col-span-2 space-y-5">

            {{-- Invoice Card --}}
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-6">
                <div class="flex justify-between items-start mb-6">
                    <div>
                        <h2 class="text-lg font-bold text-gray-800">INVOICE</h2>
                        <p class="text-2xl font-mono font-bold text-blue-600 mt-1">{{ $invoice->invoice_number }}</p>
                    </div>
                    <span class="badge-{{ $invoice->status }} text-base px-4 py-1.5">
                        {{ $invoice->status === 'temporarily_off' ? 'TEMPORARILY OFF' : strtoupper($invoice->status) }}
                    </span>
                </div>

                <div class="grid grid-cols-2 gap-6 mb-6">
                    <div>
                        <p class="text-xs text-gray-400 uppercase font-semibold mb-2">Tagihan Untuk</p>
                        <p class="font-semibold text-gray-800">{{ $invoice->customer->name }}</p>
                        <p class="text-sm text-gray-500">{{ $invoice->customer->customer_id }}</p>
                        <p class="text-sm text-gray-500">{{ $invoice->customer->phone }}</p>
                        <p class="text-sm text-gray-500 mt-1">{{ $invoice->customer->address }}</p>
                    </div>
                    <div>
                        <p class="text-xs text-gray-400 uppercase font-semibold mb-2">Detail Invoice</p>
                        <div class="space-y-1.5 text-sm">
                            <div class="flex justify-between">
                                <span class="text-gray-500">Tanggal</span>
                                <span>{{ \Carbon\Carbon::parse($invoice->invoice_date ?? $invoice->created_at)->format('d/m/Y') }}</span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-gray-500">Jatuh Tempo</span>
                                <span class="{{ $invoice->due_date < now() && $invoice->status !== 'paid' ? 'text-red-600 font-semibold' : '' }}">
                                    {{ \Carbon\Carbon::parse($invoice->due_date)->format('d/m/Y') }}
                                </span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-gray-500">Periode</span>
                                <span class="text-xs">{{ $invoice->periodLabel() }}</span>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- Items --}}
                @php
                    $invItems   = $invoice->items;
                    $pkgItem    = $invItems->first();
                    $addonItems = $invItems->skip(1);
                    $hasAddons  = $addonItems->isNotEmpty();
                @endphp
                <table class="w-full mb-6">
                    <thead>
                        <tr class="border-b border-gray-200">
                            <th class="py-2 text-left text-xs font-semibold text-gray-500 uppercase">Deskripsi</th>
                            <th class="py-2 text-center text-xs font-semibold text-gray-500 uppercase">Qty</th>
                            <th class="py-2 text-right text-xs font-semibold text-gray-500 uppercase">Harga</th>
                            <th class="py-2 text-right text-xs font-semibold text-gray-500 uppercase">Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($invItems as $idx => $item)
                        <tr class="border-b border-gray-50">
                            <td class="py-3 text-sm text-gray-800">
                                {{ $item->description }}
                                @if($idx === 0)
                                    <span class="ml-1.5 px-1.5 py-0.5 text-[9px] rounded-full bg-blue-100 text-blue-700 font-semibold uppercase">Paket</span>
                                @else
                                    <span class="ml-1.5 px-1.5 py-0.5 text-[9px] rounded-full bg-indigo-100 text-indigo-700 font-semibold uppercase">Addon</span>
                                @endif
                            </td>
                            <td class="py-3 text-sm text-center text-gray-600">{{ $item->quantity }}</td>
                            <td class="py-3 text-sm text-right font-mono">Rp {{ number_format($item->unit_price, 0, ',', '.') }}</td>
                            <td class="py-3 text-sm text-right font-mono font-semibold">Rp {{ number_format($item->total_price, 0, ',', '.') }}</td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>

                {{-- Totals --}}
                @php
                    $taxPct = (float) ($invoice->tax_percent ?? 0) > 0 ? (float) $invoice->tax_percent : 11.0;
                    if ((float) ($invoice->tax_amount ?? 0) > 0) {
                        $pkgPriceDisp    = $pkgItem ? (float) $pkgItem->total_price : 0;
                        $addonsTotalDisp = $addonItems->sum(fn($a) => (float) $a->total_price);
                        $ppnAmount       = (float) $invoice->tax_amount;
                    } else {
                        $ratio           = (1 - ($taxPct / (100 + $taxPct)));
                        $pkgPriceDisp    = $pkgItem ? round((float) $pkgItem->total_price * $ratio, 2) : 0;
                        $addonsTotalDisp = round($addonItems->sum(fn($a) => (float) $a->total_price) * $ratio, 2);
                        $ppnAmount       = round(((float) $invoice->subtotal) * $taxPct / (100 + $taxPct), 2);
                    }
                @endphp
                <div class="ml-auto w-72 space-y-2">
                    <div class="flex justify-between text-sm">
                        <span class="text-gray-500">Harga Paket</span>
                        <span class="font-mono">Rp {{ number_format($pkgPriceDisp, 0, ',', '.') }}</span>
                    </div>
                    @if($hasAddons)
                        @foreach($addonItems as $a)
                        @php
                            $addonDisp = (float) ($invoice->tax_amount ?? 0) > 0
                                ? (float) $a->total_price
                                : round((float) $a->total_price * (1 - ($taxPct / (100 + $taxPct))), 2);
                        @endphp
                        <div class="flex justify-between text-sm">
                            <span class="text-indigo-500 pl-3">+ {{ $a->description }}</span>
                            <span class="font-mono text-indigo-600">Rp {{ number_format($addonDisp, 0, ',', '.') }}</span>
                        </div>
                        @endforeach
                        <div class="flex justify-between text-xs pt-1 border-t border-dashed border-gray-200">
                            <span class="text-gray-400">Subtotal item</span>
                            <span class="font-mono text-gray-500">Rp {{ number_format($pkgPriceDisp + $addonsTotalDisp, 0, ',', '.') }}</span>
                        </div>
                    @endif
                    <div class="flex justify-between text-sm">
                        <span class="text-orange-500">PPN {{ rtrim(rtrim(number_format($taxPct, 2, '.', ''), '0'), '.') }}%</span>
                        <span class="font-mono text-orange-600">Rp {{ number_format($ppnAmount, 0, ',', '.') }}</span>
                    </div>
                    @if($invoice->admin_fee > 0)
                    <div class="flex justify-between text-sm">
                        <span class="text-blue-500">Biaya Admin</span>
                        <span class="font-mono text-blue-600">Rp {{ number_format($invoice->admin_fee, 0, ',', '.') }}</span>
                    </div>
                    @endif
                    @if($invoice->discount_amount > 0)
                    <div class="flex justify-between text-sm">
                        <span class="text-gray-500">Diskon</span>
                        <span class="font-mono text-green-600">- Rp {{ number_format($invoice->discount_amount, 0, ',', '.') }}</span>
                    </div>
                    @endif
                    <div class="flex justify-between font-bold text-base border-t border-gray-200 pt-2 mt-2">
                        <span>Total</span>
                        <span class="font-mono text-blue-600">Rp {{ number_format($invoice->total_amount, 0, ',', '.') }}</span>
                    </div>
                    @if($invoice->paid_amount > 0)
                    <div class="flex justify-between text-sm">
                        <span class="text-gray-500">Sudah Dibayar</span>
                        <span class="font-mono text-green-600">Rp {{ number_format($invoice->paid_amount, 0, ',', '.') }}</span>
                    </div>
                    <div class="flex justify-between font-bold text-sm border-t border-gray-200 pt-2">
                        <span>Sisa Tagihan</span>
                        <span class="font-mono text-red-600">Rp {{ number_format($invoice->total_amount - $invoice->paid_amount, 0, ',', '.') }}</span>
                    </div>
                    @endif
                </div>

                @if($invoice->notes)
                <div class="mt-6 pt-4 border-t border-gray-100">
                    <p class="text-xs text-gray-400 font-semibold uppercase mb-1">Catatan</p>
                    <p class="text-sm text-gray-600">{{ $invoice->notes }}</p>
                </div>
                @endif
            </div>

            {{-- Payment History --}}
            @if($invoice->payments->count() > 0)
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5">
                <h3 class="font-semibold text-gray-800 mb-4">Riwayat Pembayaran</h3>
                <div class="space-y-3">
                    @foreach($invoice->payments as $pay)
                    <div class="flex items-center justify-between p-3 bg-green-50 rounded-xl">
                        <div class="flex items-center gap-3">
                            <div class="w-8 h-8 bg-green-100 rounded-full flex items-center justify-center">
                                <i class="fas fa-check text-green-600 text-xs"></i>
                            </div>
                            <div>
                                <p class="text-sm font-medium text-gray-800">{{ $pay->payment_number }}</p>
                                <p class="text-xs text-gray-500">
                                    {{ ucfirst($pay->method) }}
                                    @if($pay->gateway) via <strong>{{ $pay->gateway }}</strong>@endif
                                    &bull; {{ \Carbon\Carbon::parse($pay->paid_at)->format('d M Y, H:i') }}
                                </p>
                                @if($pay->notes)<p class="text-xs text-gray-400">{{ $pay->notes }}</p>@endif
                            </div>
                        </div>
                        <span class="text-green-700 font-bold font-mono">Rp {{ number_format($pay->amount, 0, ',', '.') }}</span>
                    </div>
                    @endforeach
                </div>
            </div>
            @endif
        </div>

        {{-- Sidebar --}}
        <div class="space-y-5">

            {{-- DOKU Payment Link --}}
            @if(in_array($invoice->status, ['unpaid', 'partial', 'overdue']))
            @if(setting('doku_enabled') && setting('doku_client_id') && setting('doku_secret_key'))
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5">
                <h3 class="font-semibold text-gray-800 mb-3 flex items-center gap-2">
                    <i class="fas fa-credit-card text-blue-500"></i> Link Pembayaran DOKU
                </h3>
                <p class="text-xs text-gray-400 mb-3">Buat link pembayaran DOKU untuk dibagikan ke pelanggan.</p>
                @if($invoice->gateway_payment_url && $invoice->payment_method === 'doku')
                <div class="mb-3 p-3 bg-blue-50 border border-blue-100 rounded-xl space-y-2">
                    {{-- URL display (read-only, full width) --}}
                    <input type="text" readonly id="doku-link-input" value="{{ $invoice->gateway_payment_url }}"
                           class="w-full text-xs text-blue-700 bg-white border border-blue-200 rounded-lg px-2 py-1.5 outline-none truncate font-mono">

                    {{-- Tombol terpisah: Salin & Buka --}}
                    <div class="grid grid-cols-2 gap-2">
                        <button type="button" onclick="copyDokuLink()"
                                class="inline-flex items-center justify-center gap-1.5 px-3 py-1.5 text-xs font-medium bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-colors">
                            <i class="fas fa-copy"></i><span id="copy-btn-text">Salin Link</span>
                        </button>
                        <a href="{{ $invoice->gateway_payment_url }}" target="_blank"
                           class="inline-flex items-center justify-center gap-1.5 px-3 py-1.5 text-xs font-medium bg-white text-gray-700 border border-gray-300 rounded-lg hover:bg-gray-50 transition-colors">
                            <i class="fas fa-external-link-alt"></i> Buka Link
                        </a>
                    </div>

                    {{-- Countdown expired --}}
                    @if($invoice->gateway_expires_at)
                    <div class="flex items-center justify-between text-xs text-gray-500 pt-1.5 border-t border-blue-100">
                        <span class="flex items-center gap-1.5">
                            <i class="fas fa-clock text-amber-500"></i>
                            <span>Link berakhir:</span>
                        </span>
                        <span id="doku-expiry-countdown" class="font-mono font-semibold text-gray-700" data-expires="{{ $invoice->gateway_expires_at->timestamp }}">
                            menghitung...
                        </span>
                    </div>
                    @endif
                </div>
                @endif
                <form method="POST" action="{{ route('reseller.invoices.pay-doku', $invoice) }}">
                    @csrf
                    <button type="submit"
                            class="w-full inline-flex items-center justify-center gap-2 px-4 py-2.5 text-sm font-medium rounded-xl transition-colors
                            {{ $invoice->gateway_payment_url && $invoice->payment_method === 'doku'
                                ? 'bg-gray-100 text-gray-600 hover:bg-gray-200 border border-gray-200'
                                : 'bg-blue-600 text-white hover:bg-blue-700' }}">
                        <i class="fas fa-link"></i>
                        {{ $invoice->gateway_payment_url && $invoice->payment_method === 'doku' ? 'Perbarui Link' : 'Buat Link Pembayaran' }}
                    </button>
                </form>
            </div>
            @endif
            @endif

            {{-- Invoice Summary --}}
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5">
                <h3 class="font-semibold text-gray-800 mb-4">Ringkasan</h3>
                <div class="space-y-3">
                    <div class="flex justify-between text-sm">
                        <span class="text-gray-500">Status</span>
                        <span class="badge-{{ $invoice->status }}">{{ $invoice->status === 'temporarily_off' ? 'Temporarily Off' : ucfirst($invoice->status) }}</span>
                    </div>
                    <div class="flex justify-between text-sm">
                        <span class="text-gray-500">Total Tagihan</span>
                        <span class="font-semibold font-mono">Rp {{ number_format($invoice->total_amount, 0, ',', '.') }}</span>
                    </div>
                    <div class="flex justify-between text-sm">
                        <span class="text-gray-500">Sudah Dibayar</span>
                        <span class="font-semibold font-mono text-green-600">Rp {{ number_format($invoice->paid_amount, 0, ',', '.') }}</span>
                    </div>
                    <div class="flex justify-between text-sm border-t border-gray-100 pt-3 font-bold">
                        <span>Sisa Tagihan</span>
                        <span class="font-mono {{ ($invoice->total_amount - $invoice->paid_amount) > 0 ? 'text-red-600' : 'text-green-600' }}">
                            Rp {{ number_format($invoice->total_amount - $invoice->paid_amount, 0, ',', '.') }}
                        </span>
                    </div>
                </div>
            </div>

            {{-- Customer Card --}}
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5">
                <h3 class="font-semibold text-gray-800 mb-3">Pelanggan</h3>
                <div class="flex items-center gap-3 p-2 rounded-xl">
                    <div class="w-10 h-10 bg-blue-100 rounded-full flex items-center justify-center text-blue-600 font-bold shrink-0">
                        {{ strtoupper(substr($invoice->customer->name, 0, 1)) }}
                    </div>
                    <div>
                        <p class="text-sm font-medium text-gray-800">{{ $invoice->customer->name }}</p>
                        <p class="text-xs text-gray-400">{{ $invoice->customer->customer_id }}</p>
                        @if($invoice->customer->phone)
                        <p class="text-xs text-gray-400">{{ $invoice->customer->phone }}</p>
                        @endif
                    </div>
                </div>
            </div>

        </div>
    </div>
</div>

<script>
function copyDokuLink() {
    const input = document.getElementById('doku-link-input');
    const btn   = document.getElementById('copy-btn-text');
    if (!input) return;
    const reset = () => { if (btn) btn.textContent = 'Salin Link'; };
    navigator.clipboard.writeText(input.value).then(() => {
        if (btn) btn.textContent = 'Tersalin!';
        setTimeout(reset, 2000);
    }).catch(() => {
        input.select();
        document.execCommand('copy');
        if (btn) btn.textContent = 'Tersalin!';
        setTimeout(reset, 2000);
    });
}

// Countdown expired link DOKU. Hitung mundur dari sekarang ke data-expires.
(function () {
    const el = document.getElementById('doku-expiry-countdown');
    if (!el) return;
    const target = parseInt(el.dataset.expires, 10);
    if (!target) return;

    const fmt = (sec) => {
        if (sec <= 0) return null;
        const h = Math.floor(sec / 3600);
        const m = Math.floor((sec % 3600) / 60);
        const s = sec % 60;
        const pad = (n) => String(n).padStart(2, '0');
        return (h > 0 ? pad(h) + ':' : '') + pad(m) + ':' + pad(s);
    };

    const tick = () => {
        const diff = target - Math.floor(Date.now() / 1000);
        const text = fmt(diff);
        if (text === null) {
            el.textContent = 'EXPIRED';
            el.classList.remove('text-gray-700');
            el.classList.add('text-red-500');
            return;
        }
        el.textContent = text;
        if (diff < 300) {
            el.classList.remove('text-gray-700');
            el.classList.add('text-amber-600');
        }
        setTimeout(tick, 1000);
    };
    tick();
})();
</script>
@endsection
