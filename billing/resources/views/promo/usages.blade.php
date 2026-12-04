@extends('layouts.app')
@section('title', 'Pemakaian Promo')
@section('breadcrumb')
<a href="{{ route('promo.index') }}" class="text-gray-400 hover:text-gray-600">Kode Promo</a>
<i class="fas fa-chevron-right text-gray-300 text-xs"></i>
<span class="text-gray-600">Pemakaian</span>
@endsection

@section('content')
@php
    $kindLbl = ['coupon' => ['Kupon', 'bg-blue-100 text-blue-700'], 'referral_referee' => ['Diskon diajak', 'bg-purple-100 text-purple-700'], 'referral_reward' => ['Reward pengajak', 'bg-amber-100 text-amber-700']];
    $methodLbl = ['invoice' => 'Potong invoice', 'customer_discount' => 'Diskon pelanggan', 'credit' => 'Kredit tagihan', 'points' => 'Poin', 'wallet' => 'Saldo'];
@endphp
<div class="space-y-5">
    @include('promo._nav', ['showCreate' => false])

    {{-- Pendaftaran ber-kode (landing / portal sales) --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <div class="p-4 border-b border-gray-100 flex flex-wrap items-center justify-between gap-2">
            <div>
                <h3 class="font-semibold text-gray-800">Pendaftaran dengan Kode</h3>
                <p class="text-xs text-gray-500">Otomatis ditautkan saat pelanggan dibuat dengan nomor WhatsApp yang sama. Bila tidak cocok, tautkan manual.</p>
            </div>
            <a href="{{ route('promo.usages', array_merge(request()->except('sp'), ['signup' => request('signup') === 'all' ? null : 'all'])) }}"
               class="text-xs px-3 py-1.5 bg-gray-100 hover:bg-gray-200 rounded-lg">{{ request('signup') === 'all' ? 'Hanya menunggu' : 'Tampilkan semua' }}</a>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-gray-500 text-xs uppercase">
                    <tr>
                        <th class="px-4 py-2.5 text-left">Tanggal</th>
                        <th class="px-4 py-2.5 text-left">Pendaftar</th>
                        <th class="px-4 py-2.5 text-left">Kode</th>
                        <th class="px-4 py-2.5 text-left">Status</th>
                        <th class="px-4 py-2.5 text-left">Catatan</th>
                        <th class="px-4 py-2.5 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                @forelse($signups as $s)
                    <tr>
                        <td class="px-4 py-2.5 text-xs text-gray-500 whitespace-nowrap">{{ $s->created_at?->isoFormat('D MMM YY HH:mm') }}<div class="text-gray-400">{{ ucfirst($s->source) }}</div></td>
                        <td class="px-4 py-2.5"><div class="font-medium text-gray-800">{{ $s->name }}</div><div class="text-xs text-gray-500">{{ $s->whatsapp }}</div></td>
                        <td class="px-4 py-2.5 text-xs font-mono space-y-0.5">
                            @if($s->promo_code)<div><span class="text-gray-400">Promo:</span> {{ $s->promo_code }}</div>@endif
                            @if($s->referral_code)<div><span class="text-gray-400">Referal:</span> {{ $s->referral_code }}</div>@endif
                        </td>
                        <td class="px-4 py-2.5">
                            <span class="px-2 py-0.5 rounded-full text-xs font-semibold {{ ['pending' => 'bg-amber-100 text-amber-700', 'linked' => 'bg-green-100 text-green-700'][$s->status] ?? 'bg-gray-100 text-gray-600' }}">
                                {{ ['pending' => 'Menunggu', 'linked' => 'Tertaut', 'cancelled' => 'Diabaikan'][$s->status] ?? $s->status }}
                            </span>
                        </td>
                        <td class="px-4 py-2.5 text-xs text-gray-500 max-w-xs">{{ $s->note }}</td>
                        <td class="px-4 py-2.5 text-right">
                            @if($canEdit && $s->status === 'pending')
                            <form method="POST" action="{{ route('promo.signups.update', $s) }}" class="inline-flex items-center gap-1.5">
                                @csrf @method('PUT')
                                <input type="text" name="customer" required placeholder="ID pelanggan" class="w-28 px-2 py-1.5 border border-gray-300 rounded-lg text-xs">
                                <label class="text-[11px] text-gray-500 inline-flex items-center gap-1" title="Timpa diskon pelanggan yang sedang aktif"><input type="checkbox" name="force" value="1" class="rounded border-gray-300">timpa</label>
                                <button class="px-2.5 py-1.5 text-xs bg-blue-600 hover:bg-blue-700 text-white rounded-lg">Tautkan</button>
                            </form>
                            <form method="POST" action="{{ route('promo.signups.destroy', $s) }}" class="inline" onsubmit="return confirm('Abaikan pendaftaran ini?')">
                                @csrf @method('DELETE')
                                <button class="px-2.5 py-1.5 text-xs bg-gray-100 hover:bg-gray-200 rounded-lg" title="Abaikan"><i class="fas fa-ban"></i></button>
                            </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="px-4 py-8 text-center text-gray-500 text-sm">Tidak ada pendaftaran ber-kode.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if($signups->hasPages())<div class="p-4 border-t border-gray-100">{{ $signups->links() }}</div>@endif
    </div>

    {{-- Riwayat pemakaian --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <div class="p-4 border-b border-gray-100 flex flex-wrap items-center justify-between gap-3">
            <h3 class="font-semibold text-gray-800">Riwayat Pemakaian</h3>
            <form method="GET" class="flex flex-wrap gap-2">
                <select name="kind" class="px-3 py-2 border border-gray-300 rounded-lg text-sm">
                    <option value="">Semua jenis</option>
                    @foreach($kindLbl as $k => [$l, $_])<option value="{{ $k }}" @selected(request('kind') === $k)>{{ $l }}</option>@endforeach
                </select>
                <select name="coupon" class="px-3 py-2 border border-gray-300 rounded-lg text-sm">
                    <option value="">Semua kupon</option>
                    @foreach($coupons as $c)<option value="{{ $c->id }}" @selected((string) request('coupon') === (string) $c->id)>{{ $c->code }}</option>@endforeach
                </select>
                <button class="px-3 py-2 bg-gray-100 hover:bg-gray-200 rounded-lg text-sm"><i class="fas fa-filter"></i></button>
                @unless(auth()->user()?->hidesNominal())
                <a href="{{ route('promo.usages.export', request()->only('kind', 'coupon')) }}"
                   class="inline-flex items-center gap-1 px-3 py-2 bg-emerald-600 text-white hover:bg-emerald-700 rounded-lg text-sm"><i class="fas fa-file-excel"></i> Ekspor Excel</a>
                @endunless
            </form>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-gray-500 text-xs uppercase">
                    <tr>
                        <th class="px-4 py-2.5 text-left">Tanggal</th>
                        <th class="px-4 py-2.5 text-left">Jenis</th>
                        <th class="px-4 py-2.5 text-left">Kode</th>
                        <th class="px-4 py-2.5 text-left">Pelanggan</th>
                        <th class="px-4 py-2.5 text-left">Penerapan</th>
                        <th class="px-4 py-2.5 text-right">Nilai</th>
                        <th class="px-4 py-2.5 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                @forelse($redemptions as $r)
                    @php
                        $cust = $customers[$r->conn . ':' . $r->customer_id] ?? null;
                        $inv  = $invoices[$r->conn . ':' . $r->invoice_id] ?? null;
                        [$kl, $kc] = $kindLbl[$r->kind] ?? [$r->kind, 'bg-gray-100 text-gray-600'];
                    @endphp
                    <tr class="{{ $r->status === 'cancelled' ? 'opacity-50' : '' }}">
                        <td class="px-4 py-2.5 text-xs text-gray-500 whitespace-nowrap">{{ $r->created_at?->isoFormat('D MMM YY HH:mm') }}</td>
                        <td class="px-4 py-2.5"><span class="px-2 py-0.5 rounded-full text-xs font-semibold {{ $kc }}">{{ $kl }}</span></td>
                        <td class="px-4 py-2.5 font-mono text-xs">{{ $r->code }}</td>
                        <td class="px-4 py-2.5">
                            @if($cust)<div class="font-medium text-gray-800">{{ $cust->name }}</div><div class="text-xs text-gray-500">{{ $cust->customer_id }}</div>
                            @else<span class="text-xs text-gray-400">#{{ $r->customer_id }}</span>@endif
                        </td>
                        <td class="px-4 py-2.5 text-xs text-gray-600">
                            <div>{{ $methodLbl[$r->method] ?? $r->method }}@if($inv) · {{ $inv->invoice_number }}@endif</div>
                            <div class="text-gray-400">{{ $r->note }}</div>
                        </td>
                        <td class="px-4 py-2.5 text-right font-semibold whitespace-nowrap">
                            {{ $r->method === 'points' ? number_format((float) $r->amount, 0, ',', '.') . ' poin' : 'Rp ' . number_format((float) $r->amount, 0, ',', '.') }}
                            @if($r->months > 1)<div class="text-xs text-gray-400 font-normal">× {{ $r->months }} bln</div>@endif
                        </td>
                        <td class="px-4 py-2.5 text-right">
                            @if($canEdit && $r->status === 'applied' && in_array($r->method, ['invoice', 'customer_discount'], true))
                            <form method="POST" action="{{ route('promo.redemptions.destroy', $r) }}" onsubmit="return confirm('Batalkan pemakaian promo ini? Potongan pada invoice belum lunas / profil diskon pelanggan akan dikembalikan.')">
                                @csrf @method('DELETE')
                                <button class="px-2.5 py-1.5 text-xs bg-red-50 text-red-600 hover:bg-red-100 rounded-lg">Batalkan</button>
                            </form>
                            @elseif($r->status === 'cancelled')
                            <span class="text-xs text-gray-400">Dibatalkan</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="px-4 py-10 text-center text-gray-500 text-sm">Belum ada pemakaian promo.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if($redemptions->hasPages())<div class="p-4 border-t border-gray-100">{{ $redemptions->links() }}</div>@endif
    </div>
</div>
@endsection
