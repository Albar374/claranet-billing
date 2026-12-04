@extends('layouts.app')
@section('title', 'Speed Boost')
@section('breadcrumb')
<span class="text-gray-400"><i class="fas fa-bolt mr-1"></i> Speed Boost</span>
@endsection

@section('content')
@php
    $inp = 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500';
    $badge = [
        'active'    => 'bg-green-100 text-green-700',
        'expired'   => 'bg-gray-100 text-gray-600',
        'cancelled' => 'bg-yellow-100 text-yellow-700',
        'failed'    => 'bg-red-100 text-red-700',
    ];
    $speed = fn ($b) => $b ? \App\Support\Features\Boost::speedLabel($b) : '-';
@endphp
<div class="space-y-5">

    <div>
        <h1 class="text-2xl font-bold text-gray-800">Speed Boost</h1>
        <p class="text-gray-500 text-sm mt-1">Tambahan kecepatan sementara yang dibeli pelanggan dari saldo. Saat habis, kecepatan otomatis kembali ke paket.</p>
    </div>

    @include('features.boost.admin._tabs')

    @unless($settings['boost_enabled'])
    <div class="px-4 py-2.5 bg-yellow-50 border border-yellow-200 text-yellow-800 text-sm rounded-xl">
        <i class="fas fa-circle-info mr-1"></i> Fitur Speed Boost sedang <b>nonaktif</b> — pelanggan belum bisa membeli. Boost yang sudah berjalan tetap dikembalikan otomatis saat habis.
    </div>
    @endunless

    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
        @foreach([
            ['Boost Aktif', number_format($summary['active']), 'text-green-600'],
            ['Terjual Bulan Ini', number_format($summary['sold_month']), 'text-gray-800'],
            ['Pendapatan Bulan Ini', \App\Support\Features\Boost::rp($summary['revenue_month']), 'text-blue-600'],
            ['Gagal Bulan Ini', number_format($summary['failed_month']), 'text-red-600'],
        ] as [$label, $val, $cls])
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm px-4 py-3">
            <p class="text-xs text-gray-500">{{ $label }}</p>
            <p class="text-lg font-bold {{ $cls }}">{{ $val }}</p>
        </div>
        @endforeach
    </div>

    @if($canManage)
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
        {{-- Beri boost ke pelanggan --}}
        <form method="POST" action="{{ route('boosts.grant.store') }}" class="bg-white rounded-xl border border-gray-100 shadow-sm p-5 space-y-3"
              x-data="{ q: '', items: [], open: false, picked: '',
                async find() { if (this.q.length < 2) { this.items = []; return; }
                    const r = await fetch('{{ route('boosts.search') }}?q=' + encodeURIComponent(this.q), { headers: { 'Accept': 'application/json' } });
                    this.items = await r.json(); this.open = true; } }">
            @csrf
            <h2 class="font-semibold text-gray-800"><i class="fas fa-gift text-blue-500 mr-1"></i> Beri Speed Boost</h2>
            <div class="relative">
                <label class="block text-sm font-medium text-gray-700 mb-1">Pelanggan</label>
                <input type="hidden" name="customer_id" :value="picked">
                <input type="text" x-model="q" @input.debounce.300ms="picked = ''; find()" @focus="open = true" @click.outside="open = false"
                       placeholder="Cari nama / ID / WA..." class="{{ $inp }}" autocomplete="off">
                <div x-show="open && items.length" x-cloak class="absolute z-30 mt-1 w-full bg-white border border-gray-200 rounded-xl shadow-lg max-h-64 overflow-y-auto">
                    <template x-for="it in items" :key="it.id">
                        <button type="button" @click="picked = it.id; q = it.label; open = false"
                                class="block w-full text-left px-4 py-2 text-sm text-gray-700 hover:bg-blue-50" x-text="it.label"></button>
                    </template>
                </div>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Produk</label>
                    <select name="speed_boost_id" required class="{{ $inp }} bg-white">
                        @foreach($products as $p)
                        <option value="{{ $p->id }}">{{ $p->name }} — {{ $speed($p) }} · {{ \App\Support\Features\Boost::durationLabel((int) $p->duration_hours) }} · {{ \App\Support\Features\Boost::rp($p->price) }}{{ $p->is_active ? '' : ' (nonaktif)' }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Biaya</label>
                    <select name="charge" class="{{ $inp }} bg-white">
                        <option value="free">Gratis (kompensasi / promo)</option>
                        <option value="saldo">Potong saldo pelanggan (harga produk)</option>
                    </select>
                </div>
            </div>
            <p class="text-xs text-gray-400">Pelanggan harus aktif (tidak isolir) dan tidak sedang memiliki boost aktif.</p>
            <button type="submit" :disabled="!picked" @if($products->isEmpty()) disabled @endif
                    class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700 disabled:opacity-50">
                <i class="fas fa-bolt"></i> Aktifkan Boost
            </button>
        </form>

        {{-- Pengaturan --}}
        <form method="POST" action="{{ route('boosts.settings.update') }}" class="bg-white rounded-xl border border-gray-100 shadow-sm p-5 space-y-3">
            @csrf
            <h2 class="font-semibold text-gray-800"><i class="fas fa-sliders text-blue-500 mr-1"></i> Pengaturan</h2>
            @foreach([
                'boost_enabled'        => 'Aktifkan Speed Boost (pelanggan bisa membeli dari portal & aplikasi)',
                'boost_notify_wa'      => 'Kirim notifikasi WhatsApp saat boost aktif & berakhir',
                'boost_allow_reseller' => 'Izinkan pelanggan mitra (reseller) membeli boost',
            ] as $key => $label)
            <label class="flex items-start gap-2 text-sm text-gray-700">
                <input type="checkbox" name="{{ $key }}" value="1" @checked($settings[$key]) class="rounded mt-0.5"> {{ $label }}
            </label>
            @endforeach
            <p class="text-xs text-gray-400">Pembayaran memakai Saldo pelanggan. Kecepatan dikembalikan otomatis tiap menit (command <code>boost:expire</code>).</p>
            <button type="submit" class="inline-flex items-center gap-2 px-4 py-2 bg-gray-800 text-white text-sm font-medium rounded-xl hover:bg-gray-700">
                <i class="fas fa-save"></i> Simpan
            </button>
        </form>
    </div>
    @endif

    <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5">
        <form method="GET" class="flex flex-wrap gap-3">
            <div class="flex-1 min-w-[200px]">
                <input type="text" name="search" value="{{ request('search') }}" placeholder="Cari nama / ID pelanggan / WA..."
                       class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>
            <select name="status" class="w-full sm:w-auto px-4 py-2.5 border border-gray-300 rounded-xl text-sm bg-white focus:outline-none focus:ring-2 focus:ring-blue-500">
                <option value="all" @selected($status === 'all')>Semua status</option>
                @foreach(\App\Models\CustomerBoost::STATUSES as $k => $v)
                <option value="{{ $k }}" @selected($status === $k)>{{ $v }}</option>
                @endforeach
            </select>
            <button type="submit" class="inline-flex items-center gap-2 px-4 py-2.5 bg-gray-800 text-white text-sm font-medium rounded-xl hover:bg-gray-700">
                <i class="fas fa-search"></i> Filter
            </button>
            @unless(auth()->user()?->hidesNominal())
            <a href="{{ route('boosts.export', ['search' => request('search'), 'status' => $status]) }}"
               class="inline-flex items-center gap-2 px-4 py-2.5 bg-emerald-600 text-white text-sm font-medium rounded-xl hover:bg-emerald-700">
                <i class="fas fa-file-excel"></i> Ekspor Excel
            </a>
            @endunless
        </form>
    </div>

    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <div class="px-5 py-3 border-b border-gray-100 text-sm text-gray-500">{{ $boosts->total() }} boost</div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                    <tr>
                        <th class="px-5 py-3 text-left">Pelanggan</th>
                        <th class="px-5 py-3 text-left">Boost</th>
                        <th class="px-5 py-3 text-left">Periode</th>
                        <th class="px-5 py-3 text-right">Harga</th>
                        <th class="px-5 py-3 text-center">Status</th>
                        <th class="px-5 py-3 text-left">Jaringan</th>
                        <th class="px-5 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($boosts as $cb)
                    <tr class="hover:bg-gray-50 align-top">
                        <td class="px-5 py-3">
                            @if($cb->customer)
                            <a href="{{ route('customers.show', $cb->customer_id) }}" class="font-medium text-gray-800 hover:text-blue-600">{{ $cb->customer->name }}</a>
                            <p class="text-xs text-gray-400">{{ $cb->customer->customer_id }}</p>
                            @else
                            <span class="text-gray-400">#{{ $cb->customer_id }} (terhapus)</span>
                            @endif
                        </td>
                        <td class="px-5 py-3">
                            <p class="font-medium text-gray-700">{{ $cb->boost?->name ?? '-' }}</p>
                            <p class="text-xs text-gray-400">{{ $speed($cb->boost) }} · {{ \App\Models\CustomerBoost::SOURCES[$cb->source] ?? $cb->source }}{{ $cb->creator ? ' · ' . $cb->creator->name : '' }}</p>
                        </td>
                        <td class="px-5 py-3 text-xs text-gray-600 whitespace-nowrap">
                            {{ $cb->starts_at?->format('d/m/Y H:i') }}<br>s/d {{ $cb->ends_at?->format('d/m/Y H:i') }}
                            @if($cb->isRunning())
                            <p class="text-green-600 font-medium">sisa {{ now()->diffForHumans($cb->ends_at, \Carbon\CarbonInterface::DIFF_ABSOLUTE, false, 2) }}</p>
                            @elseif($cb->reverted_at)
                            <p class="text-gray-400">selesai {{ $cb->reverted_at->format('d/m H:i') }}</p>
                            @endif
                        </td>
                        <td class="px-5 py-3 text-right font-medium {{ (float) $cb->price > 0 ? 'text-gray-800' : 'text-gray-400' }}">{{ (float) $cb->price > 0 ? \App\Support\Features\Boost::rp($cb->price) : 'Gratis' }}</td>
                        <td class="px-5 py-3 text-center">
                            <span class="inline-flex px-2 py-0.5 rounded-full text-xs font-medium {{ $badge[$cb->status] ?? 'bg-gray-100 text-gray-600' }}">{{ $cb->statusLabel() }}</span>
                        </td>
                        <td class="px-5 py-3 text-xs text-gray-500 max-w-xs">
                            @if($cb->network_mode)<p><span class="uppercase font-medium text-gray-600">{{ $cb->network_mode }}</span> {{ $cb->network_target }}</p>@endif
                            @if($cb->error)<p class="{{ $cb->status === 'failed' || $cb->status === 'active' ? 'text-red-600' : 'text-gray-400' }} break-words">{{ \Illuminate\Support\Str::limit($cb->error, 160) }}</p>@endif
                        </td>
                        <td class="px-5 py-3 text-right">
                            @if($canManage && $cb->status === 'active')
                            <details class="relative inline-block text-left">
                                <summary class="list-none cursor-pointer inline-flex items-center gap-1 px-3 py-1.5 bg-red-50 text-red-600 text-xs font-medium rounded-lg hover:bg-red-100">
                                    <i class="fas fa-stop"></i> Hentikan
                                </summary>
                                <form method="POST" action="{{ route('boosts.stop.update', $cb) }}"
                                      class="absolute right-0 z-20 mt-1 w-64 bg-white border border-gray-200 rounded-xl shadow-lg p-3 space-y-2 text-left"
                                      onsubmit="return confirm('Hentikan boost ini dan kembalikan kecepatan ke paket?')">
                                    @csrf
                                    @if((float) $cb->price > 0)
                                    <label class="flex items-start gap-2 text-xs text-gray-700"><input type="checkbox" name="refund" value="1" class="rounded mt-0.5"> Refund prorata sisa waktu ke saldo</label>
                                    @endif
                                    <label class="flex items-start gap-2 text-xs text-gray-700"><input type="checkbox" name="force" value="1" class="rounded mt-0.5"> Paksa tutup walau revert jaringan gagal (cek manual)</label>
                                    <button type="submit" class="w-full px-3 py-1.5 bg-red-600 text-white text-xs font-medium rounded-lg hover:bg-red-700">Hentikan Sekarang</button>
                                </form>
                            </details>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="7" class="px-5 py-10 text-center text-gray-400">Belum ada boost{{ $status !== 'all' ? ' dengan status ini' : '' }}.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($boosts->hasPages())
        <div class="px-5 py-3 border-t border-gray-100">{{ $boosts->links() }}</div>
        @endif
    </div>
</div>
@endsection
