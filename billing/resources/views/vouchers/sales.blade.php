@extends('layouts.app')
@section('title', 'Penjualan Voucher')
@section('breadcrumb')
<a href="{{ route('vouchers.index') }}" class="text-gray-400 hover:text-gray-600"><i class="fas fa-wifi mr-1"></i> Voucher Hotspot</a>
<span class="mx-1 text-gray-300">/</span>
<span class="text-gray-700">Penjualan</span>
@endsection

@section('content')
@php $rp = fn ($n) => 'Rp ' . number_format((float) $n, 0, ',', '.'); @endphp
<div class="space-y-4" x-data="{ pay: null }">
    <div>
        <h1 class="text-2xl font-bold text-gray-800">Penjualan Voucher</h1>
        <p class="text-gray-500 text-sm mt-1">Penjualan kasir/admin (langsung lunas) dan pembelian mitra (tagihan sampai ditandai lunas).</p>
    </div>
    @include('vouchers._tabs')

    @if(session('voucher_print_sale'))
    <div class="rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm px-4 py-3 flex items-center justify-between gap-2 flex-wrap">
        <span><i class="fas fa-print mr-1"></i> Cetak kartu voucher untuk penjualan ini:</span>
        <span class="flex gap-2">
            <a href="{{ route('vouchers.print', ['sale' => session('voucher_print_sale'), 'layout' => 'a4']) }}" target="_blank" class="px-3 py-1 rounded-lg bg-white border border-emerald-300">A4</a>
            <a href="{{ route('vouchers.print', ['sale' => session('voucher_print_sale'), 'layout' => 'thermal']) }}" target="_blank" class="px-3 py-1 rounded-lg bg-white border border-emerald-300">Thermal 58mm</a>
        </span>
    </div>
    @endif

    <form method="GET" class="flex items-center gap-2 flex-wrap text-sm">
        <select name="channel" class="border border-gray-300 rounded-lg px-2 py-1.5">
            <option value="">Semua kanal</option>
            @foreach(\App\Models\HotspotVoucherSale::CHANNELS as $k => $lbl)<option value="{{ $k }}" @selected(request('channel') === $k)>{{ $lbl }}</option>@endforeach
        </select>
        <select name="payment_status" class="border border-gray-300 rounded-lg px-2 py-1.5">
            <option value="">Semua pembayaran</option>
            <option value="paid" @selected(request('payment_status') === 'paid')>Lunas</option>
            <option value="unpaid" @selected(request('payment_status') === 'unpaid')>Belum lunas</option>
        </select>
        <select name="reseller_id" class="border border-gray-300 rounded-lg px-2 py-1.5">
            <option value="">Semua mitra</option>
            @foreach($resellers as $r)<option value="{{ $r->id }}" @selected(request('reseller_id') == $r->id)>{{ $r->name }}</option>@endforeach
        </select>
        <input type="date" name="from" value="{{ request('from') }}" class="border border-gray-300 rounded-lg px-2 py-1.5">
        <input type="date" name="to" value="{{ request('to') }}" class="border border-gray-300 rounded-lg px-2 py-1.5">
        <button class="px-3 py-1.5 rounded-lg bg-gray-700 text-white"><i class="fas fa-filter"></i></button>
        @unless(auth()->user()?->hidesNominal())
        <a href="{{ route('vouchers.sales.export', request()->only('channel', 'payment_status', 'reseller_id', 'from', 'to')) }}" class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg bg-emerald-600 text-white hover:bg-emerald-700"><i class="fas fa-file-excel"></i> Ekspor Excel</a>
        @endunless
    </form>

    <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 border-b border-gray-200">
                <tr>
                    <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 uppercase">No.</th>
                    <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Tanggal</th>
                    <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Kanal</th>
                    <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Profil</th>
                    <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Pembeli</th>
                    <th class="px-3 py-2 text-center text-xs font-semibold text-gray-500 uppercase">Qty</th>
                    <th class="px-3 py-2 text-right text-xs font-semibold text-gray-500 uppercase">Total</th>
                    <th class="px-3 py-2 text-center text-xs font-semibold text-gray-500 uppercase">Status</th>
                    <th class="px-3 py-2"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse($sales as $s)
                <tr class="hover:bg-gray-50">
                    <td class="px-3 py-2 font-mono text-xs">{{ $s->sale_number }}</td>
                    <td class="px-3 py-2 text-xs text-gray-500">{{ $s->created_at?->format('d/m/Y H:i') }}</td>
                    <td class="px-3 py-2">{!! $s->channel === 'mitra' ? '<span class="text-purple-700"><i class="fas fa-handshake mr-1"></i>Mitra</span>' : 'Kasir' !!}</td>
                    <td class="px-3 py-2">{{ $s->profile?->name ?? '—' }}</td>
                    <td class="px-3 py-2">{{ $s->reseller?->name ?? $s->buyer_name ?? '—' }} <span class="text-xs text-gray-400">{{ $s->buyer_phone }}</span></td>
                    <td class="px-3 py-2 text-center">{{ $s->qty }}</td>
                    <td class="px-3 py-2 text-right font-semibold">{{ $rp($s->total) }}</td>
                    <td class="px-3 py-2 text-center">
                        @if($s->isPaid())
                        <span class="text-[11px] px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-700">Lunas</span>
                        @if($s->finance_transaction_id)<i class="fas fa-book text-gray-400 ml-1" title="Tercatat di Finance"></i>@endif
                        @else
                        <span class="text-[11px] px-2 py-0.5 rounded-full bg-amber-100 text-amber-700">Belum lunas</span>
                        @endif
                    </td>
                    <td class="px-3 py-2 text-right whitespace-nowrap">
                        <a href="{{ route('vouchers.print', ['sale' => $s->id]) }}" target="_blank" class="text-gray-500 hover:text-gray-800 mr-2" title="Cetak"><i class="fas fa-print"></i></a>
                        @if($canEdit && (!$s->isPaid() || !$s->finance_transaction_id))
                        <button type="button" @click="pay = {{ $s->id }}" class="text-xs px-2 py-1 rounded border border-emerald-300 text-emerald-700 hover:bg-emerald-50">{{ $s->isPaid() ? 'Catat Kas' : 'Tandai Lunas' }}</button>
                        @endif
                    </td>
                </tr>
                @empty
                <tr><td colspan="9" class="px-4 py-8 text-center text-gray-400">Belum ada penjualan.</td></tr>
                @endforelse
            </tbody>
        </table>
        <div class="px-4 py-3 border-t border-gray-100">{{ $sales->links() }}</div>
    </div>

    @if($canEdit)
    <div x-show="pay" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4" @keydown.escape.window="pay = null">
        <form method="POST" :action="'{{ url('voucher-hotspot/penjualan') }}/' + pay + '/lunas'" @click.outside="pay = null" class="bg-white rounded-xl shadow-xl w-full max-w-sm p-5 space-y-3">
            @csrf
            <h3 class="text-lg font-semibold text-gray-800">Pelunasan / Catat Kas</h3>
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Metode</label>
                <select name="payment_method" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                    <option value="transfer">Transfer</option><option value="tunai">Tunai</option><option value="potong_saldo">Potong saldo mitra</option>
                </select>
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Catat ke Kas (Finance)</label>
                <select name="account_id" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                    <option value="">— Tidak dicatat —</option>
                    @foreach($accounts as $a)<option value="{{ $a->id }}">{{ $a->name }}</option>@endforeach
                </select>
            </div>
            <div class="flex justify-end gap-2">
                <button type="button" @click="pay = null" class="px-4 py-2 rounded-lg border border-gray-300 text-sm">Batal</button>
                <button class="px-4 py-2 rounded-lg bg-emerald-600 text-white text-sm hover:bg-emerald-700">Simpan</button>
            </div>
        </form>
    </div>
    @endif
</div>
@endsection
