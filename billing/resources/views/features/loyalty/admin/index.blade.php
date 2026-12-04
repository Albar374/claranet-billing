@extends('layouts.app')
@section('title', 'Poin Loyalitas')
@section('breadcrumb')
<span class="text-gray-400"><i class="fas fa-star mr-1"></i> Poin Loyalitas</span>
@endsection

@use('App\Support\Features\Loyalty\Loyalty')
@use('App\Support\Features\Loyalty\LoyaltyReward')
@section('content')
@php
    $inp = 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500';
    $rewardValue = fn ($r) => $r->type === 'boost'
        ? ($r->speedBoost ? $r->speedBoost->name . ' · ' . \App\Support\Features\Boost::durationLabel((int) $r->speedBoost->duration_hours) : 'Produk boost tidak ditemukan')
        : Loyalty::rp($r->value);
@endphp
<div class="space-y-5">

    <div>
        <h1 class="text-2xl font-bold text-gray-800">Poin Loyalitas</h1>
        <p class="text-gray-500 text-sm mt-1">Pelanggan mengumpulkan poin dari pembayaran (bawaan: 1 poin tiap kelipatan {{ Loyalty::rp($pointsPerAmount > 0 ? $pointsPerAmount : 10000) }}), bayar tepat waktu, bayar otomatis, referal dan masa berlangganan, lalu menukarnya dengan saldo, voucher Speed Boost atau potongan tagihan dari portal & aplikasi.</p>
    </div>

    @unless($settings['loyalty_enabled'])
    <div class="px-4 py-2.5 bg-yellow-50 border border-yellow-200 text-yellow-800 text-sm rounded-xl">
        <i class="fas fa-circle-info mr-1"></i> Fitur Poin Loyalitas sedang <b>nonaktif</b> — aturan tambahan tidak memberi poin, poin tidak hangus, dan pelanggan belum bisa menukar hadiah. Poin bawaan per kelipatan pembayaran tetap berjalan seperti biasa.
    </div>
    @endunless

    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
        @foreach([
            ['Poin Beredar', Loyalty::fmt($summary['outstanding']), 'text-amber-600'],
            ['Poin Diberikan Bulan Ini', Loyalty::fmt($summary['earned_month']), 'text-green-600'],
            ['Penukaran Bulan Ini', Loyalty::fmt($summary['redeem_month']), 'text-blue-600'],
            ['Hangus ≤ 30 Hari', Loyalty::fmt($summary['expiring_30']), 'text-red-600'],
        ] as [$label, $val, $cls])
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm px-4 py-3">
            <p class="text-xs text-gray-500">{{ $label }}</p>
            <p class="text-lg font-bold {{ $cls }}">{{ $val }}</p>
        </div>
        @endforeach
    </div>

    @if($canManage)
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
        {{-- Aturan & pengaturan --}}
        <form method="POST" action="{{ route('loyalty.settings.update') }}" class="bg-white rounded-xl border border-gray-100 shadow-sm p-5 space-y-3">
            @csrf
            <h2 class="font-semibold text-gray-800"><i class="fas fa-sliders text-blue-500 mr-1"></i> Aturan & Pengaturan</h2>
            <label class="flex items-start gap-2 text-sm text-gray-700">
                <input type="checkbox" name="loyalty_enabled" value="1" @checked($settings['loyalty_enabled']) class="rounded mt-0.5">
                Aktifkan Poin Loyalitas (aturan di bawah, masa berlaku poin, penukaran hadiah di portal & aplikasi)
            </label>
            <div class="grid grid-cols-2 gap-3">
                @foreach([
                    'loyalty_points_ontime'       => ['Bayar tepat waktu (poin)', 'Invoice bulanan lunas paling lambat tanggal jatuh tempo'],
                    'loyalty_points_autopay'      => ['Bayar otomatis (poin)', 'Tagihan terbayar dari saldo dengan bayar otomatis aktif'],
                    'loyalty_points_referral'     => ['Referal berhasil (poin)', 'Untuk pengajak, saat referal Promo berstatus berhasil'],
                    'loyalty_points_tenure'       => ['Masa berlangganan (poin)', 'Diberikan tiap tonggak di bawah'],
                    'loyalty_tenure_every_months' => ['Tonggak berlangganan (bulan)', 'mis. 12 = tiap 1 tahun sejak tanggal bergabung'],
                    'loyalty_expiry_months'       => ['Masa berlaku poin (bulan)', '0 = tidak hangus; hangus di akhir bulan ke-N'],
                ] as $key => [$label, $help])
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">{{ $label }}</label>
                    <input type="number" name="{{ $key }}" min="{{ $key === 'loyalty_tenure_every_months' ? 1 : 0 }}" required value="{{ old($key, $settings[$key]) }}" class="{{ $inp }}">
                    <p class="text-[11px] text-gray-400 mt-0.5">{{ $help }}</p>
                </div>
                @endforeach
            </div>
            <label class="flex items-start gap-2 text-sm text-gray-700">
                <input type="checkbox" name="loyalty_include_reseller" value="1" @checked($settings['loyalty_include_reseller'] === '1') class="rounded mt-0.5"> Ikutkan pelanggan mitra (reseller)
            </label>
            <label class="flex items-start gap-2 text-sm text-gray-700">
                <input type="checkbox" name="loyalty_notify_wa" value="1" @checked($settings['loyalty_notify_wa'] === '1') class="rounded mt-0.5"> Kirim WhatsApp saat poin bertambah (notifikasi aplikasi/portal selalu dikirim)
            </label>
            <p class="text-xs text-gray-400">Poin hangus, masa berlangganan & referal diproses tiap jam (command <code>loyalty:process</code>). Saat pertama diaktifkan, tonggak/referal lama tidak diberikan mundur. Bila reward referal di menu Promo bertipe poin, poin itu tercatat terpisah (riwayat poin promo) — sebaiknya isi poin referal di sini 0 atau ubah tipe reward Promo.</p>
            <button type="submit" class="inline-flex items-center gap-2 px-4 py-2 bg-gray-800 text-white text-sm font-medium rounded-xl hover:bg-gray-700">
                <i class="fas fa-save"></i> Simpan
            </button>
        </form>

        {{-- Koreksi poin manual --}}
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5 space-y-3"
             x-data="{ q: '', items: [], open: false, picked: '',
                async find() { if (this.q.length < 2) { this.items = []; return; }
                    const r = await fetch('{{ route('loyalty.search') }}?q=' + encodeURIComponent(this.q), { headers: { 'Accept': 'application/json' } });
                    this.items = await r.json(); this.open = true; } }">
            <div class="flex items-center justify-between gap-2">
                <h2 class="font-semibold text-gray-800"><i class="fas fa-pen-to-square text-blue-500 mr-1"></i> Koreksi Poin Manual</h2>
                @if($canManage && \Illuminate\Support\Facades\Route::has('settings.import'))
                <a href="{{ route('settings.import') }}#form-imp-loyalty-koreksi" title="Impor / ekspor massal lewat Pengaturan › Import Data"
                   class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-medium text-emerald-700 bg-emerald-50 hover:bg-emerald-100 rounded-lg"><i class="fas fa-file-import"></i> Impor</a>
                @endif
            </div>
            <div class="relative">
                <label class="block text-sm font-medium text-gray-700 mb-1">Pelanggan</label>
                <input type="text" x-model="q" @input.debounce.300ms="picked = ''; find()" @focus="open = true" @click.outside="open = false"
                       placeholder="Cari nama / ID / WA..." class="{{ $inp }}" autocomplete="off">
                <div x-show="open && items.length" x-cloak class="absolute z-30 mt-1 w-full bg-white border border-gray-200 rounded-xl shadow-lg max-h-64 overflow-y-auto">
                    <template x-for="it in items" :key="it.id">
                        <button type="button" @click="picked = it.id; q = it.label; open = false"
                                class="block w-full text-left px-4 py-2 text-sm text-gray-700 hover:bg-blue-50" x-text="it.label"></button>
                    </template>
                </div>
            </div>
            <form method="POST" action="{{ route('loyalty.adjust.store') }}" class="space-y-2" x-show="picked" x-cloak>
                @csrf
                <input type="hidden" name="customer_id" :value="picked">
                <div class="grid grid-cols-3 gap-2">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Poin (+/-)</label>
                        <input type="number" name="points" required placeholder="mis. 50 / -20" class="{{ $inp }}">
                    </div>
                    <div class="col-span-2">
                        <label class="block text-sm font-medium text-gray-700 mb-1">Alasan (tercatat)</label>
                        <input type="text" name="note" maxlength="200" required placeholder="mis. kompensasi gangguan" class="{{ $inp }}">
                    </div>
                </div>
                <button type="submit" class="inline-flex items-center gap-2 px-4 py-2 bg-green-600 text-white text-sm font-medium rounded-xl hover:bg-green-700">
                    <i class="fas fa-check"></i> Simpan Koreksi
                </button>
            </form>
            <p class="text-xs text-gray-400">Poin positif mengikuti masa berlaku yang berlaku. Pengurangan tidak bisa melebihi saldo poin pelanggan.</p>
        </div>
    </div>
    @endif

    {{-- Katalog hadiah --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100" x-data="{ type: 'saldo' }">
        <div class="px-5 py-3 border-b border-gray-100 flex items-center justify-between gap-3">
            <h2 class="font-semibold text-gray-800"><i class="fas fa-gift text-blue-500 mr-1"></i> Katalog Hadiah</h2>
            <span class="flex items-center gap-2">
                @if($canManage && \Illuminate\Support\Facades\Route::has('settings.import'))
                <a href="{{ route('settings.import') }}#form-imp-loyalty-hadiah" title="Impor / ekspor massal lewat Pengaturan › Import Data"
                   class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-medium text-emerald-700 bg-emerald-50 hover:bg-emerald-100 rounded-lg"><i class="fas fa-file-import"></i> Impor</a>
                @endif
                <span class="text-sm text-gray-500">{{ $rewards->count() }} hadiah</span>
            </span>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                    <tr>
                        <th class="px-5 py-3 text-left">Nama</th>
                        <th class="px-5 py-3 text-left">Jenis</th>
                        <th class="px-5 py-3 text-left">Nilai</th>
                        <th class="px-5 py-3 text-right">Poin</th>
                        <th class="px-5 py-3 text-center">Ditukar</th>
                        <th class="px-5 py-3 text-center">Status</th>
                        <th class="px-5 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($rewards as $r)
                    @php $why = Loyalty::typeUnavailableReason(\Illuminate\Support\Facades\DB::getDefaultConnection(), $r); @endphp
                    <tr class="hover:bg-gray-50">
                        <td class="px-5 py-3">
                            <p class="font-medium text-gray-800">{{ $r->name }}</p>
                            <p class="text-xs text-gray-400">{{ Loyalty::rewardDescription($r) }}</p>
                        </td>
                        <td class="px-5 py-3 text-gray-600">{{ $r->typeLabel() }}</td>
                        <td class="px-5 py-3 text-gray-600">{{ $rewardValue($r) }}</td>
                        <td class="px-5 py-3 text-right font-semibold text-amber-600">{{ Loyalty::fmt($r->points) }}</td>
                        <td class="px-5 py-3 text-center">{{ Loyalty::fmt((int) ($redeemCounts[$r->id] ?? 0)) }}</td>
                        <td class="px-5 py-3 text-center">
                            <span class="px-2 py-0.5 rounded-full text-xs {{ $r->is_active ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-500' }}">{{ $r->is_active ? 'Aktif' : 'Nonaktif' }}</span>
                            @if($r->is_active && $why)
                            <p class="text-[11px] text-orange-600 mt-1" title="{{ $why }}"><i class="fas fa-triangle-exclamation"></i> Tidak tampil</p>
                            @endif
                        </td>
                        <td class="px-5 py-3 text-right whitespace-nowrap">
                            @if($canManage)
                            <a href="{{ route('loyalty.rewards.edit', $r->id) }}" class="text-blue-600 hover:underline text-xs mr-2"><i class="fas fa-pen"></i> Ubah</a>
                            <form method="POST" action="{{ route('loyalty.rewards.destroy', $r->id) }}" class="inline" onsubmit="return confirm('Hapus hadiah ini?');">
                                @csrf @method('DELETE')
                                <button type="submit" class="text-red-600 hover:underline text-xs"><i class="fas fa-trash"></i> Hapus</button>
                            </form>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="7" class="px-5 py-6 text-center text-gray-400">Belum ada hadiah.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($canManage)
        <form method="POST" action="{{ route('loyalty.rewards.store') }}" class="border-t border-gray-100 p-5 grid grid-cols-1 sm:grid-cols-6 gap-3 items-end">
            @csrf
            <div class="sm:col-span-2">
                <label class="block text-xs font-medium text-gray-600 mb-1">Nama hadiah</label>
                <input type="text" name="name" required maxlength="120" placeholder="mis. Saldo Rp 10.000" class="{{ $inp }}">
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Jenis</label>
                <select name="type" x-model="type" class="{{ $inp }} bg-white">
                    @foreach(LoyaltyReward::TYPES as $k => $v)
                    <option value="{{ $k }}">{{ $v }}</option>
                    @endforeach
                </select>
            </div>
            <div x-show="type !== 'boost'">
                <label class="block text-xs font-medium text-gray-600 mb-1">Nilai (Rp)</label>
                <input type="number" name="value" min="0" step="1" class="{{ $inp }}">
            </div>
            <div x-show="type === 'boost'" x-cloak>
                <label class="block text-xs font-medium text-gray-600 mb-1">Produk Speed Boost</label>
                <select name="speed_boost_id" class="{{ $inp }} bg-white">
                    <option value="">— pilih —</option>
                    @foreach($boosts as $b)
                    <option value="{{ $b->id }}">{{ $b->name }} ({{ \App\Support\Features\Boost::durationLabel((int) $b->duration_hours) }}){{ $b->is_active ? '' : ' — nonaktif' }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Biaya poin</label>
                <input type="number" name="points" required min="1" value="100" class="{{ $inp }}">
            </div>
            <div class="flex items-center gap-3">
                <input type="hidden" name="sort" value="0">
                <label class="text-xs text-gray-600 flex items-center gap-1"><input type="checkbox" name="is_active" value="1" checked class="rounded"> Aktif</label>
                <button type="submit" class="inline-flex items-center gap-1 px-3 py-2 bg-blue-600 text-white text-sm font-medium rounded-lg hover:bg-blue-700"><i class="fas fa-plus"></i> Tambah</button>
            </div>
            <div class="sm:col-span-6">
                <input type="text" name="description" maxlength="500" placeholder="Deskripsi (opsional — kosong = dibuat otomatis)" class="{{ $inp }}">
                <p class="text-[11px] text-gray-400 mt-1">Saldo masuk lewat menu Saldo Pelanggan · Voucher Speed Boost diberikan gratis (pelanggan harus aktif & tidak sedang boost) · Potongan tagihan dipotongkan ke invoice belum lunas atau invoice berikutnya (kredit Promo).</p>
            </div>
        </form>
        @endif
    </div>

    {{-- Penukaran terbaru --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <div class="px-5 py-3 border-b border-gray-100 flex flex-wrap items-center justify-between gap-3">
            <h2 class="font-semibold text-gray-800"><i class="fas fa-right-left text-blue-500 mr-1"></i> Penukaran Terbaru</h2>
            @unless(auth()->user()?->hidesNominal())
            <form method="GET" action="{{ route('loyalty.export-penukaran') }}" class="flex flex-wrap gap-2 items-center text-sm">
                <input type="date" name="from" title="Dari tanggal" class="px-2 py-1.5 border border-gray-300 rounded-lg text-sm">
                <input type="date" name="to" title="Sampai tanggal" class="px-2 py-1.5 border border-gray-300 rounded-lg text-sm">
                <button type="submit" class="inline-flex items-center gap-1 px-3 py-1.5 bg-emerald-600 text-white text-sm rounded-lg hover:bg-emerald-700"><i class="fas fa-file-excel"></i> Ekspor Excel</button>
            </form>
            @endunless
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                    <tr>
                        <th class="px-5 py-3 text-left">Waktu</th>
                        <th class="px-5 py-3 text-left">Pelanggan</th>
                        <th class="px-5 py-3 text-left">Hadiah</th>
                        <th class="px-5 py-3 text-right">Poin</th>
                        <th class="px-5 py-3 text-center">Sumber</th>
                        <th class="px-5 py-3 text-center">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($redemptions as $x)
                    <tr class="hover:bg-gray-50">
                        <td class="px-5 py-3 text-gray-600 whitespace-nowrap">{{ $x->created_at?->format('d/m/Y H:i') }}</td>
                        <td class="px-5 py-3">{{ $x->customer?->name ?? '#' . $x->customer_id }} <span class="text-xs text-gray-400">{{ $x->customer?->customer_id }}</span></td>
                        <td class="px-5 py-3 text-gray-700">{{ $x->reward_name }}</td>
                        <td class="px-5 py-3 text-right font-semibold">{{ Loyalty::fmt($x->points) }}</td>
                        <td class="px-5 py-3 text-center text-xs text-gray-500">{{ ucfirst($x->source) }}{{ $x->creator ? ' · ' . $x->creator->name : '' }}</td>
                        <td class="px-5 py-3 text-center">
                            <span class="px-2 py-0.5 rounded-full text-xs {{ $x->status === 'done' ? 'bg-green-100 text-green-700' : ($x->status === 'failed' ? 'bg-red-100 text-red-700' : 'bg-yellow-100 text-yellow-700') }}" @if($x->error) title="{{ $x->error }}" @endif>{{ $x->statusLabel() }}</span>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="6" class="px-5 py-6 text-center text-gray-400">Belum ada penukaran.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Ledger poin --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <form method="GET" class="px-5 py-3 border-b border-gray-100 flex flex-wrap gap-3 items-center">
            <h2 class="font-semibold text-gray-800 mr-auto"><i class="fas fa-list text-blue-500 mr-1"></i> Ledger Poin</h2>
            <input type="text" name="search" value="{{ $search }}" placeholder="Cari nama / ID / WA..."
                   class="px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            <select name="source" class="px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white">
                <option value="">Semua sumber</option>
                @foreach($sources as $k => $v)
                <option value="{{ $k }}" @selected($source === $k)>{{ $v }}</option>
                @endforeach
            </select>
            <button type="submit" class="px-3 py-2 bg-gray-800 text-white text-sm rounded-lg hover:bg-gray-700"><i class="fas fa-search"></i></button>
        </form>
        @unless(auth()->user()?->hidesNominal())
        <div class="px-5 py-2 border-b border-gray-100 flex flex-wrap gap-2 justify-end">
            <a href="{{ route('loyalty.export', request()->only('search', 'source')) }}"
               class="inline-flex items-center gap-1 px-3 py-1.5 bg-emerald-600 text-white text-sm rounded-lg hover:bg-emerald-700"><i class="fas fa-file-excel"></i> Ekspor Ledger</a>
            <a href="{{ route('loyalty.export-saldo', request()->only('search')) }}" title="Saldo poin per pelanggan (saldo ≠ 0) + poin yang akan hangus"
               class="inline-flex items-center gap-1 px-3 py-1.5 bg-white border border-emerald-300 text-emerald-700 text-sm rounded-lg hover:bg-emerald-50"><i class="fas fa-file-excel"></i> Ekspor Saldo Poin</a>
        </div>
        @endunless
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                    <tr>
                        <th class="px-5 py-3 text-left">Waktu</th>
                        <th class="px-5 py-3 text-left">Pelanggan</th>
                        <th class="px-5 py-3 text-left">Sumber</th>
                        <th class="px-5 py-3 text-left">Keterangan</th>
                        <th class="px-5 py-3 text-right">Poin</th>
                        <th class="px-5 py-3 text-left">Hangus</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($ledger as $p)
                    <tr class="hover:bg-gray-50">
                        <td class="px-5 py-3 text-gray-600 whitespace-nowrap">{{ \Carbon\Carbon::parse($p->created_at)->format('d/m/Y H:i') }}</td>
                        <td class="px-5 py-3">
                            @if(\Illuminate\Support\Facades\Route::has('customers.show'))
                            <a href="{{ route('customers.show', $p->customer_id) }}" class="text-blue-700 hover:underline">{{ $p->customer_name ?? '#' . $p->customer_id }}</a>
                            @else
                            {{ $p->customer_name ?? '#' . $p->customer_id }}
                            @endif
                            <span class="text-xs text-gray-400">{{ $p->customer_code }}</span>
                        </td>
                        <td class="px-5 py-3 text-gray-600">{{ Loyalty::sourceLabel($p->source) }}</td>
                        <td class="px-5 py-3 text-gray-600">{{ $p->notes }}</td>
                        <td class="px-5 py-3 text-right font-semibold {{ $p->points >= 0 ? 'text-green-600' : 'text-red-600' }}">{{ $p->points > 0 ? '+' : '' }}{{ Loyalty::fmt((int) $p->points) }}</td>
                        <td class="px-5 py-3 text-xs text-gray-500 whitespace-nowrap">
                            @if($p->expires_at && (int) $p->points > 0)
                            {{ \Carbon\Carbon::parse($p->expires_at)->format('d/m/Y') }} @if($p->remaining !== null) · sisa {{ Loyalty::fmt((int) $p->remaining) }}@endif
                            @else
                            -
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="6" class="px-5 py-6 text-center text-gray-400">Belum ada mutasi poin.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="px-5 py-3">{{ $ledger->links() }}</div>
    </div>
</div>
@endsection
