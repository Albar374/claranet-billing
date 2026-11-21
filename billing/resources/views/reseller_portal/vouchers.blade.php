@extends('layouts.reseller-portal')
@section('title', 'Voucher Hotspot')
@section('header', 'Voucher Hotspot')

@section('content')
@php $rp = fn ($n) => 'Rp ' . number_format((float) $n, 0, ',', '.'); @endphp
<div class="space-y-5" x-data="{ buy: null, qty: 10, sel: [] }">
    <div class="flex items-start justify-between flex-wrap gap-2">
        <div>
            <h1 class="text-xl font-bold text-gray-800">Voucher Hotspot</h1>
            <p class="text-gray-500 text-sm mt-0.5">Beli voucher dengan harga mitra, cetak kartu, lalu jual ke pelanggan hotspot Anda.</p>
        </div>
        @if($unpaid > 0)
        <div class="rounded-xl bg-amber-50 border border-amber-200 px-4 py-2 text-sm text-amber-800">
            <i class="fas fa-file-invoice-dollar mr-1"></i> Tagihan voucher belum lunas: <b>{{ $rp($unpaid) }}</b>
        </div>
        @endif
    </div>

    @if($errors->any())
    <div class="rounded-xl bg-red-50 border border-red-200 text-red-700 text-sm px-4 py-3">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
    @endif

    {{-- Katalog --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
        @forelse($profiles as $p)
        <div class="bg-white rounded-2xl border border-gray-200 p-4 flex flex-col">
            <div class="flex items-center gap-2 mb-2">
                <span class="w-3 h-3 rounded-full" style="background: {{ $p->color ?: '#2563eb' }}"></span>
                <h3 class="font-semibold text-gray-800">{{ $p->name }}</h3>
            </div>
            <p class="text-xs text-gray-500">Durasi {{ $p->durationLabel() }}@if($p->validityLabel()) · berlaku {{ $p->validityLabel() }}@endif @if($p->quotaLabel()) · {{ $p->quotaLabel() }}@endif</p>
            <div class="mt-3 flex items-end justify-between">
                <div>
                    <p class="text-[11px] text-gray-400">Harga mitra</p>
                    <p class="text-lg font-bold text-blue-700">{{ $rp($p->mitra_price) }}</p>
                    <p class="text-[11px] text-gray-400">Harga jual disarankan {{ $rp($p->price) }}</p>
                </div>
                <div class="text-right">
                    <p class="text-[11px] text-gray-400">Stok siap</p>
                    <p class="font-semibold text-gray-700">{{ number_format($stock[$p->id] ?? 0) }}</p>
                </div>
            </div>
            <button type="button" @click="buy = {{ $p->id }}; qty = 10" class="mt-3 w-full px-3 py-2 rounded-xl bg-blue-600 text-white text-sm hover:bg-blue-700"><i class="fas fa-cart-plus mr-1"></i> Beli Voucher</button>
        </div>
        @empty
        <div class="sm:col-span-2 lg:col-span-3 bg-white rounded-2xl border border-gray-200 p-8 text-center text-gray-400">Belum ada voucher yang ditawarkan ISP.</div>
        @endforelse
    </div>

    {{-- Ringkasan status --}}
    <div class="flex flex-wrap gap-2">
        <a href="{{ route('reseller.vouchers') }}" class="text-xs px-3 py-1 rounded-full border border-gray-200 bg-white text-gray-600">Semua {{ array_sum($counts) }}</a>
        @foreach(\App\Models\HotspotVoucher::STATUSES as $k => [$lbl, $cls])
        <a href="{{ route('reseller.vouchers', ['status' => $k]) }}" class="text-xs px-3 py-1 rounded-full {{ $cls }} {{ request('status') === $k ? 'ring-2 ring-offset-1 ring-blue-400' : '' }}">{{ $lbl }} {{ $counts[$k] ?? 0 }}</a>
        @endforeach
    </div>

    {{-- Voucher saya --}}
    <div class="bg-white rounded-2xl border border-gray-200">
        <div class="px-4 py-3 border-b border-gray-100 flex items-center justify-between gap-2 flex-wrap">
            <h2 class="text-sm font-semibold text-gray-700">Voucher Saya</h2>
            <div class="flex items-center gap-2 flex-wrap text-sm">
                <form method="GET" class="flex gap-2">
                    @if(request('status'))<input type="hidden" name="status" value="{{ request('status') }}">@endif
                    <input type="text" name="q" value="{{ request('q') }}" placeholder="Cari kode…" class="px-3 py-1.5 border border-gray-200 rounded-xl w-36">
                </form>
                <template x-if="sel.length">
                    <span class="flex gap-1">
                        <a :href="'{{ route('reseller.vouchers.print') }}?layout=a4&ids=' + sel.join(',')" target="_blank" class="px-3 py-1.5 rounded-xl border border-gray-200 hover:bg-gray-50"><i class="fas fa-print mr-1"></i> A4 (<span x-text="sel.length"></span>)</a>
                        <a :href="'{{ route('reseller.vouchers.print') }}?layout=thermal&ids=' + sel.join(',')" target="_blank" class="px-3 py-1.5 rounded-xl border border-gray-200 hover:bg-gray-50"><i class="fas fa-receipt mr-1"></i> 58mm</a>
                    </span>
                </template>
            </div>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 border-b border-gray-100">
                    <tr>
                        <th class="px-3 py-2 w-8"><input type="checkbox" @change="sel = $event.target.checked ? [...document.querySelectorAll('[data-rvid]')].map(x => x.value) : []"></th>
                        <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Kode</th>
                        <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Password</th>
                        <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Profil</th>
                        <th class="px-3 py-2 text-center text-xs font-semibold text-gray-500 uppercase">Status</th>
                        <th class="px-3 py-2 text-center text-xs font-semibold text-gray-500 uppercase">Siap Dipakai</th>
                        <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Berlaku s/d</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($vouchers as $v)
                    @php [$slbl, $scls] = $v->statusLabel(); @endphp
                    <tr>
                        <td class="px-3 py-1.5"><input type="checkbox" data-rvid value="{{ $v->id }}" x-model="sel"></td>
                        <td class="px-3 py-1.5 font-mono font-semibold">{{ $v->username }}</td>
                        <td class="px-3 py-1.5 font-mono text-gray-600">{{ $v->password }}</td>
                        <td class="px-3 py-1.5">{{ $v->profile?->name }}</td>
                        <td class="px-3 py-1.5 text-center"><span class="text-[11px] px-2 py-0.5 rounded-full {{ $scls }}">{{ $slbl }}</span></td>
                        <td class="px-3 py-1.5 text-center">{!! $v->pushed ? '<i class="fas fa-check text-emerald-600"></i>' : '<span class="text-[11px] text-amber-600">menunggu ISP</span>' !!}</td>
                        <td class="px-3 py-1.5 text-xs text-gray-500">{{ $v->expires_at?->format('d/m/Y H:i') ?? '—' }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="7" class="px-4 py-8 text-center text-gray-400">Belum ada voucher.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="px-4 py-3 border-t border-gray-100">{{ $vouchers->links() }}</div>
    </div>

    {{-- Riwayat pembelian --}}
    <div class="bg-white rounded-2xl border border-gray-200">
        <div class="px-4 py-3 border-b border-gray-100"><h2 class="text-sm font-semibold text-gray-700">Riwayat Pembelian</h2></div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 border-b border-gray-100"><tr>
                    <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 uppercase">No.</th>
                    <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Tanggal</th>
                    <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Profil</th>
                    <th class="px-3 py-2 text-center text-xs font-semibold text-gray-500 uppercase">Qty</th>
                    <th class="px-3 py-2 text-right text-xs font-semibold text-gray-500 uppercase">Total</th>
                    <th class="px-3 py-2 text-center text-xs font-semibold text-gray-500 uppercase">Status</th>
                    <th class="px-3 py-2"></th>
                </tr></thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($sales as $s)
                    <tr>
                        <td class="px-3 py-2 font-mono text-xs">{{ $s->sale_number }}</td>
                        <td class="px-3 py-2 text-xs text-gray-500">{{ $s->created_at?->format('d/m/Y H:i') }}</td>
                        <td class="px-3 py-2">{{ $s->profile?->name }}</td>
                        <td class="px-3 py-2 text-center">{{ $s->qty }}</td>
                        <td class="px-3 py-2 text-right">{{ $rp($s->total) }}</td>
                        <td class="px-3 py-2 text-center">{!! $s->isPaid() ? '<span class="text-[11px] px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-700">Lunas</span>' : '<span class="text-[11px] px-2 py-0.5 rounded-full bg-amber-100 text-amber-700">Belum lunas</span>' !!}</td>
                        <td class="px-3 py-2 text-right whitespace-nowrap">
                            <a href="{{ route('reseller.vouchers', ['sale' => $s->id]) }}" class="text-blue-600 text-xs hover:underline mr-2">Lihat</a>
                            <a href="{{ route('reseller.vouchers.print', ['sale' => $s->id]) }}" target="_blank" class="text-gray-500 hover:text-gray-800"><i class="fas fa-print"></i></a>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="7" class="px-4 py-6 text-center text-gray-400">Belum ada pembelian.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Modal beli --}}
    <div x-show="buy" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4" @keydown.escape.window="buy = null">
        <form method="POST" action="{{ route('reseller.vouchers.buy') }}" @click.outside="buy = null" class="bg-white rounded-2xl shadow-xl w-full max-w-sm p-5 space-y-3">
            @csrf
            <input type="hidden" name="profile_id" :value="buy">
            <h3 class="text-lg font-semibold text-gray-800"><i class="fas fa-cart-plus text-blue-600 mr-1"></i> Beli Voucher</h3>
            @php $prices = $profiles->mapWithKeys(fn ($p) => [$p->id => ['name' => $p->name, 'price' => (float) $p->mitra_price]]); @endphp
            <p class="text-sm text-gray-600" x-text="(@js($prices)[buy] || {}).name"></p>
            <div>
                <label class="block text-xs font-medium text-gray-500 mb-1">Jumlah voucher</label>
                <input type="number" name="qty" x-model.number="qty" min="1" max="{{ \App\Support\Features\Voucher\VoucherService::MAX_BATCH }}" required class="w-full px-3 py-2 border border-gray-200 rounded-xl text-sm">
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-500 mb-1">Catatan (opsional)</label>
                <input type="text" name="notes" maxlength="300" class="w-full px-3 py-2 border border-gray-200 rounded-xl text-sm">
            </div>
            <div class="rounded-xl bg-blue-50 px-3 py-2 text-sm text-blue-800">
                Total: <b x-text="'Rp ' + ((( @js($prices)[buy] || {}).price || 0) * (qty || 0)).toLocaleString('id-ID')"></b>
                <p class="text-[11px] text-blue-600 mt-0.5">Ditagihkan ke mitra; pelunasan dikonfirmasi ISP. Voucher di luar stok akan diaktifkan ISP di router.</p>
            </div>
            <div class="flex justify-end gap-2">
                <button type="button" @click="buy = null" class="px-4 py-2 rounded-xl border border-gray-200 text-sm">Batal</button>
                <button class="px-4 py-2 rounded-xl bg-blue-600 text-white text-sm hover:bg-blue-700">Beli</button>
            </div>
        </form>
    </div>
</div>
@endsection
