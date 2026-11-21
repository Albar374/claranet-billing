@extends('layouts.app')
@section('title', 'Voucher Hotspot')
@section('breadcrumb')
<a href="#" class="text-gray-400 hover:text-gray-600"><i class="fas fa-wifi mr-1"></i> Hotspot</a>
<span class="mx-1 text-gray-300">/</span>
<span class="text-gray-700">Voucher Hotspot</span>
@endsection

@section('content')
@php $rp = fn ($n) => 'Rp ' . number_format((float) $n, 0, ',', '.'); @endphp
<div class="space-y-4" x-data="{ gen: false, sell: false }">
    <div class="flex items-start justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Voucher Hotspot</h1>
            <p class="text-gray-500 text-sm mt-1">Generate voucher MikroTik per batch, kirim ke router, cetak kartu, dan catat penjualan.</p>
        </div>
        @if($canEdit)
        <div class="flex items-center gap-2 flex-wrap">
            <form method="POST" action="{{ route('vouchers.sync') }}" onsubmit="return confirm('Baca status semua voucher dari router? (read-only)')">
                @csrf
                <button class="px-3 py-2 rounded-lg border border-gray-300 bg-white text-sm text-gray-700 hover:bg-gray-50"><i class="fas fa-rotate mr-1"></i> Sync dari Router</button>
            </form>
            <button type="button" @click="sell = true" class="px-3 py-2 rounded-lg bg-emerald-600 text-white text-sm hover:bg-emerald-700"><i class="fas fa-cash-register mr-1"></i> Jual Voucher</button>
            <button type="button" @click="gen = true" class="px-3 py-2 rounded-lg bg-blue-600 text-white text-sm hover:bg-blue-700"><i class="fas fa-plus mr-1"></i> Generate Voucher</button>
        </div>
        @endif
    </div>

    @include('vouchers._tabs')

    @if($errors->any())
    <div class="rounded-lg bg-red-50 border border-red-200 text-red-700 text-sm px-4 py-3">
        @foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach
    </div>
    @endif

    {{-- Ringkasan --}}
    <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
        <div class="bg-white rounded-xl border border-gray-200 p-4">
            <p class="text-xs text-gray-400 mb-1">Terjual hari ini</p>
            <p class="text-xl font-bold text-gray-800">{{ number_format($summary['today_qty']) }} <span class="text-sm font-normal text-gray-500">voucher</span></p>
            <p class="text-xs text-gray-500">{{ $rp($summary['today_total']) }}</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-200 p-4">
            <p class="text-xs text-gray-400 mb-1">Penjualan bulan ini</p>
            <p class="text-xl font-bold text-gray-800">{{ $rp($summary['month_total']) }}</p>
        </div>
        <div class="bg-white rounded-xl border border-amber-200 p-4">
            <p class="text-xs text-amber-600 mb-1">Tagihan mitra belum lunas</p>
            <p class="text-xl font-bold text-amber-700">{{ $rp($summary['unpaid']) }}</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-200 p-4">
            <p class="text-xs text-gray-400 mb-2">Status voucher</p>
            <div class="flex flex-wrap gap-1">
                @foreach(\App\Models\HotspotVoucher::STATUSES as $k => [$lbl, $cls])
                <a href="{{ route('vouchers.codes', ['status' => $k]) }}" class="text-[11px] px-2 py-0.5 rounded-full {{ $cls }}">{{ $lbl }} {{ number_format($counts[$k] ?? 0) }}</a>
                @endforeach
            </div>
        </div>
    </div>

    {{-- Stok per profil --}}
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm">
        <div class="px-4 py-3 border-b border-gray-200 flex items-center justify-between">
            <h2 class="text-sm font-semibold text-gray-700"><i class="fas fa-layer-group mr-1 text-gray-400"></i> Stok Siap Jual per Profil</h2>
            <a href="{{ route('vouchers.profiles.index') }}" class="text-xs text-blue-600 hover:underline">Kelola profil</a>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 border-b border-gray-200">
                    <tr>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Profil</th>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Router</th>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Durasi</th>
                        <th class="px-4 py-2 text-right text-xs font-semibold text-gray-500 uppercase">Harga</th>
                        <th class="px-4 py-2 text-right text-xs font-semibold text-gray-500 uppercase">Harga Mitra</th>
                        <th class="px-4 py-2 text-center text-xs font-semibold text-gray-500 uppercase">Stok</th>
                        <th class="px-4 py-2 text-center text-xs font-semibold text-gray-500 uppercase">Di Router</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($profiles as $p)
                    @php $st = $stock[$p->id] ?? null; @endphp
                    <tr class="{{ $p->is_active ? '' : 'opacity-50' }}">
                        <td class="px-4 py-2 font-medium text-gray-800">{{ $p->name }} @unless($p->is_active)<span class="text-[10px] text-gray-400">(nonaktif)</span>@endunless</td>
                        <td class="px-4 py-2 text-gray-600">{{ $p->device?->name ?? '—' }}</td>
                        <td class="px-4 py-2 text-gray-600">{{ $p->durationLabel() }}@if($p->quotaLabel()) · {{ $p->quotaLabel() }}@endif</td>
                        <td class="px-4 py-2 text-right">{{ $rp($p->price) }}</td>
                        <td class="px-4 py-2 text-right text-gray-600">{{ $rp($p->mitra_price) }}</td>
                        <td class="px-4 py-2 text-center font-semibold {{ ($st->c ?? 0) > 0 ? 'text-gray-800' : 'text-red-500' }}">{{ number_format($st->c ?? 0) }}</td>
                        <td class="px-4 py-2 text-center text-gray-600">{{ number_format((int) ($st->pushed ?? 0)) }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="7" class="px-4 py-8 text-center text-gray-400">Belum ada profil voucher. <a href="{{ route('vouchers.profiles.index') }}" class="text-blue-600 hover:underline">Buat profil</a> terlebih dahulu.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Daftar batch --}}
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm">
        <div class="px-4 py-3 border-b border-gray-200 flex items-center justify-between gap-2 flex-wrap">
            <h2 class="text-sm font-semibold text-gray-700"><i class="fas fa-boxes-stacked mr-1 text-gray-400"></i> Batch Voucher</h2>
            <form method="GET" class="flex items-center gap-2 flex-wrap text-sm">
                <select name="profile_id" class="border border-gray-300 rounded-lg px-2 py-1.5" onchange="this.form.submit()">
                    <option value="">Semua profil</option>
                    @foreach($profiles as $p)<option value="{{ $p->id }}" @selected(request('profile_id') == $p->id)>{{ $p->name }}</option>@endforeach
                </select>
                <select name="push_status" class="border border-gray-300 rounded-lg px-2 py-1.5" onchange="this.form.submit()">
                    <option value="">Semua status kirim</option>
                    @foreach(\App\Models\HotspotVoucherBatch::PUSH_LABELS as $k => [$lbl])<option value="{{ $k }}" @selected(request('push_status') === $k)>{{ $lbl }}</option>@endforeach
                </select>
                <select name="owner" class="border border-gray-300 rounded-lg px-2 py-1.5" onchange="this.form.submit()">
                    <option value="">ISP & Mitra</option>
                    <option value="isp" @selected(request('owner') === 'isp')>Stok ISP</option>
                    <option value="mitra" @selected(request('owner') === 'mitra')>Batch Mitra</option>
                </select>
            </form>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 border-b border-gray-200">
                    <tr>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Batch</th>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Profil</th>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Untuk</th>
                        <th class="px-4 py-2 text-center text-xs font-semibold text-gray-500 uppercase">Qty</th>
                        <th class="px-4 py-2 text-center text-xs font-semibold text-gray-500 uppercase">Terjual/Dipakai</th>
                        <th class="px-4 py-2 text-center text-xs font-semibold text-gray-500 uppercase">Router</th>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Dibuat</th>
                        <th class="px-4 py-2"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($batches as $b)
                    @php [$plbl, $pcls] = $b->pushLabel(); @endphp
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-2"><a href="{{ route('vouchers.batches.show', $b) }}" class="font-mono font-semibold text-blue-700 hover:underline">{{ $b->code }}</a></td>
                        <td class="px-4 py-2">{{ $b->profile?->name ?? '—' }}</td>
                        <td class="px-4 py-2">{!! $b->reseller ? '<span class="text-purple-700"><i class="fas fa-handshake mr-1"></i>' . e($b->reseller->name) . '</span>' : '<span class="text-gray-500">Stok ISP</span>' !!}</td>
                        <td class="px-4 py-2 text-center">{{ $b->vouchers_count }}</td>
                        <td class="px-4 py-2 text-center">{{ $b->sold_count }}</td>
                        <td class="px-4 py-2 text-center"><span class="text-xs px-2 py-0.5 rounded-full {{ $pcls }}">{{ $plbl }} ({{ $b->pushed_count }})</span></td>
                        <td class="px-4 py-2 text-gray-500 text-xs">{{ $b->created_at?->format('d/m/Y H:i') }}</td>
                        <td class="px-4 py-2 text-right whitespace-nowrap">
                            <a href="{{ route('vouchers.print', ['batch' => $b->id]) }}" target="_blank" class="text-gray-500 hover:text-gray-800 mr-2" title="Cetak A4"><i class="fas fa-print"></i></a>
                            <a href="{{ route('vouchers.batches.show', $b) }}" class="text-blue-600 hover:underline text-xs">Detail</a>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="8" class="px-4 py-8 text-center text-gray-400">Belum ada batch voucher.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="px-4 py-3 border-t border-gray-100">{{ $batches->links() }}</div>
    </div>

    @if($canEdit)
    {{-- Modal Generate --}}
    <div x-show="gen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4" @keydown.escape.window="gen = false">
        <form method="POST" action="{{ route('vouchers.batches.store') }}" @click.outside="gen = false" class="bg-white rounded-xl shadow-xl w-full max-w-md p-5 space-y-3">
            @csrf
            <h3 class="text-lg font-semibold text-gray-800"><i class="fas fa-plus-circle text-blue-600 mr-1"></i> Generate Voucher</h3>
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Profil voucher</label>
                <select name="profile_id" required class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                    @foreach($profiles->where('is_active', true) as $p)
                    <option value="{{ $p->id }}">{{ $p->name }} — {{ $rp($p->price) }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Jumlah (maks {{ \App\Support\Features\Voucher\VoucherService::MAX_BATCH }})</label>
                <input type="number" name="qty" min="1" max="{{ \App\Support\Features\Voucher\VoucherService::MAX_BATCH }}" value="50" required class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Catatan (opsional)</label>
                <input type="text" name="notes" maxlength="500" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
            </div>
            <p class="text-xs text-gray-500">Voucher hanya tersimpan di sistem. Setelah dibuat, klik <b>Kirim ke Router</b> di halaman batch untuk menambahkannya ke MikroTik.</p>
            <div class="flex justify-end gap-2 pt-1">
                <button type="button" @click="gen = false" class="px-4 py-2 rounded-lg border border-gray-300 text-sm">Batal</button>
                <button class="px-4 py-2 rounded-lg bg-blue-600 text-white text-sm hover:bg-blue-700">Generate</button>
            </div>
        </form>
    </div>

    {{-- Modal Jual --}}
    <div x-show="sell" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4" @keydown.escape.window="sell = false">
        <form method="POST" action="{{ route('vouchers.sales.store') }}" @click.outside="sell = false" class="bg-white rounded-xl shadow-xl w-full max-w-md p-5 space-y-3">
            @csrf
            <h3 class="text-lg font-semibold text-gray-800"><i class="fas fa-cash-register text-emerald-600 mr-1"></i> Jual Voucher</h3>
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Profil voucher</label>
                <select name="profile_id" required class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                    @foreach($profiles->where('is_active', true) as $p)
                    <option value="{{ $p->id }}">{{ $p->name }} — {{ $rp($p->price) }} (stok {{ $stock[$p->id]->c ?? 0 }})</option>
                    @endforeach
                </select>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Jumlah</label>
                    <input type="number" name="qty" min="1" value="1" required class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Harga satuan (kosong = harga profil)</label>
                    <input type="number" name="unit_price" min="0" step="any" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                </div>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Nama pembeli</label>
                    <input type="text" name="buyer_name" maxlength="120" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">No. HP</label>
                    <input type="text" name="buyer_phone" maxlength="30" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                </div>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Metode</label>
                    <select name="payment_method" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                        <option value="tunai">Tunai</option><option value="transfer">Transfer</option><option value="qris">QRIS</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Catat ke Kas (Finance)</label>
                    <select name="account_id" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                        <option value="">— Tidak dicatat —</option>
                        @foreach($accounts as $a)<option value="{{ $a->id }}">{{ $a->name }}</option>@endforeach
                    </select>
                </div>
            </div>
            <p class="text-xs text-gray-500">Voucher diambil otomatis dari stok (yang sudah ada di router didahulukan). Setelah tersimpan, kartu bisa langsung dicetak.</p>
            <div class="flex justify-end gap-2 pt-1">
                <button type="button" @click="sell = false" class="px-4 py-2 rounded-lg border border-gray-300 text-sm">Batal</button>
                <button class="px-4 py-2 rounded-lg bg-emerald-600 text-white text-sm hover:bg-emerald-700">Simpan Penjualan</button>
            </div>
        </form>
    </div>
    @endif
</div>
@endsection
