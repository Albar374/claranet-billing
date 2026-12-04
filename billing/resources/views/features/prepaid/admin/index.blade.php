@extends('layouts.app')
@section('title', 'Paket Prabayar')
@section('breadcrumb')
<span class="text-gray-400"><i class="fas fa-hourglass-half mr-1"></i> Paket Prabayar</span>
@endsection

@use('App\Support\Features\Prepaid\Prepaid')
@section('content')
@php
    $inp = 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500';
    $productSpeed = fn ($p) => $p->package ? Prepaid::packageSpeed($p->package) : 'Sesuai paket pelanggan';
@endphp
<div class="space-y-5">

    <div>
        <h1 class="text-2xl font-bold text-gray-800">Paket Prabayar</h1>
        <p class="text-gray-500 text-sm mt-1">Pelanggan prabayar membeli masa aktif (mis. 1/7/30 hari) dari saldo. Saat masa aktif habis, layanan diisolir otomatis dan aktif kembali begitu pelanggan membeli lagi. Pelanggan prabayar tidak dibuatkan invoice bulanan.</p>
    </div>

    @unless($settings['prepaid_enabled'])
    <div class="px-4 py-2.5 bg-yellow-50 border border-yellow-200 text-yellow-800 text-sm rounded-xl">
        <i class="fas fa-circle-info mr-1"></i> Fitur Paket Prabayar sedang <b>nonaktif</b> — pelanggan belum bisa membeli, masa aktif tidak ditegakkan (tidak ada isolir otomatis) dan semua pelanggan ditagih bulanan seperti biasa.
    </div>
    @endunless

    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
        @foreach([
            ['Pelanggan Prabayar', number_format($summary['prepaid']), 'text-gray-800'],
            ['Masa Aktif Berjalan', number_format($summary['active']), 'text-green-600'],
            ['Terjual Bulan Ini', number_format($summary['sold_month']), 'text-gray-800'],
            ['Pendapatan Bulan Ini', Prepaid::rp($summary['revenue_month']), 'text-blue-600'],
        ] as [$label, $val, $cls])
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm px-4 py-3">
            <p class="text-xs text-gray-500">{{ $label }}</p>
            <p class="text-lg font-bold {{ $cls }}">{{ $val }}</p>
        </div>
        @endforeach
    </div>

    @if($canManage)
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
        {{-- Tipe tagihan & tambah masa aktif --}}
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5 space-y-4"
             x-data="{ q: '', items: [], open: false, picked: '', prepaid: false,
                async find() { if (this.q.length < 2) { this.items = []; return; }
                    const r = await fetch('{{ route('prepaid.search') }}?q=' + encodeURIComponent(this.q), { headers: { 'Accept': 'application/json' } });
                    this.items = await r.json(); this.open = true; } }">
            <h2 class="font-semibold text-gray-800"><i class="fas fa-user-clock text-blue-500 mr-1"></i> Pelanggan Prabayar</h2>
            <div class="relative">
                <label class="block text-sm font-medium text-gray-700 mb-1">Pelanggan</label>
                <input type="text" x-model="q" @input.debounce.300ms="picked = ''; find()" @focus="open = true" @click.outside="open = false"
                       placeholder="Cari nama / ID / WA..." class="{{ $inp }}" autocomplete="off">
                <div x-show="open && items.length" x-cloak class="absolute z-30 mt-1 w-full bg-white border border-gray-200 rounded-xl shadow-lg max-h-64 overflow-y-auto">
                    <template x-for="it in items" :key="it.id">
                        <button type="button" @click="picked = it.id; prepaid = it.prepaid; q = it.label; open = false"
                                class="block w-full text-left px-4 py-2 text-sm text-gray-700 hover:bg-blue-50" x-text="it.label"></button>
                    </template>
                </div>
            </div>

            <form method="POST" action="{{ route('prepaid.billing-type.update') }}" class="space-y-2" x-show="picked && !prepaid" x-cloak>
                @csrf
                <input type="hidden" name="customer_id" :value="picked">
                <input type="hidden" name="billing_type" value="prepaid">
                <label class="block text-sm font-medium text-gray-700">Masa aktif awal (hari, opsional)</label>
                <input type="number" name="initial_days" min="1" max="3660" placeholder="mis. 30" class="{{ $inp }}">
                <p class="text-xs text-gray-400">Pelanggan berhenti ditagih bulanan. Tanpa masa aktif awal, pelanggan baru diisolir setelah masa aktif pertamanya habis.</p>
                <button type="submit" class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700">
                    <i class="fas fa-repeat"></i> Jadikan Prabayar
                </button>
            </form>

            <div x-show="picked && prepaid" x-cloak class="space-y-3">
                <form method="POST" action="{{ route('prepaid.grant.store') }}" class="space-y-2">
                    @csrf
                    <input type="hidden" name="customer_id" :value="picked">
                    <div class="grid grid-cols-3 gap-2">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Hari</label>
                            <input type="number" name="days" min="1" max="3660" value="1" required class="{{ $inp }}">
                        </div>
                        <div class="col-span-2">
                            <label class="block text-sm font-medium text-gray-700 mb-1">Alasan (tercatat)</label>
                            <input type="text" name="note" maxlength="200" required placeholder="mis. kompensasi gangguan" class="{{ $inp }}">
                        </div>
                    </div>
                    <button type="submit" class="inline-flex items-center gap-2 px-4 py-2 bg-green-600 text-white text-sm font-medium rounded-xl hover:bg-green-700">
                        <i class="fas fa-plus"></i> Tambah Masa Aktif (gratis)
                    </button>
                </form>
                <form method="POST" action="{{ route('prepaid.billing-type.update') }}"
                      onsubmit="return confirm('Kembalikan pelanggan ke pascabayar? Masa aktif yang tersisa dibatalkan dan pelanggan kembali ditagih bulanan.');">
                    @csrf
                    <input type="hidden" name="customer_id" :value="picked">
                    <input type="hidden" name="billing_type" value="postpaid">
                    <button type="submit" class="text-xs text-red-600 hover:underline"><i class="fas fa-rotate-left mr-1"></i> Kembalikan ke pascabayar</button>
                </form>
            </div>
        </div>

        {{-- Pengaturan --}}
        <form method="POST" action="{{ route('prepaid.settings.update') }}" class="bg-white rounded-xl border border-gray-100 shadow-sm p-5 space-y-3">
            @csrf
            <h2 class="font-semibold text-gray-800"><i class="fas fa-sliders text-blue-500 mr-1"></i> Pengaturan</h2>
            @foreach([
                'prepaid_enabled'   => 'Aktifkan Paket Prabayar (pelanggan prabayar bisa membeli dari portal & aplikasi, isolir otomatis saat habis, tanpa invoice bulanan)',
                'prepaid_notify_wa' => 'Kirim notifikasi WhatsApp saat aktif, H-1 sebelum habis, dan saat berakhir',
            ] as $key => $label)
            <label class="flex items-start gap-2 text-sm text-gray-700">
                <input type="checkbox" name="{{ $key }}" value="1" @checked($settings[$key]) class="rounded mt-0.5"> {{ $label }}
            </label>
            @endforeach
            <p class="text-xs text-gray-400">Pembayaran memakai Saldo pelanggan. Masa aktif diperiksa tiap 5 menit (command <code>prepaid:expire</code>).</p>
            <button type="submit" class="inline-flex items-center gap-2 px-4 py-2 bg-gray-800 text-white text-sm font-medium rounded-xl hover:bg-gray-700">
                <i class="fas fa-save"></i> Simpan
            </button>
        </form>
    </div>
    @endif

    {{-- Produk --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <div class="px-5 py-3 border-b border-gray-100 flex items-center justify-between gap-3">
            <h2 class="font-semibold text-gray-800"><i class="fas fa-box text-blue-500 mr-1"></i> Produk Masa Aktif</h2>
            <span class="text-sm text-gray-500">{{ $products->count() }} produk</span>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                    <tr>
                        <th class="px-5 py-3 text-left">Nama</th>
                        <th class="px-5 py-3 text-left">Paket / Kecepatan</th>
                        <th class="px-5 py-3 text-center">Hari</th>
                        <th class="px-5 py-3 text-right">Harga</th>
                        <th class="px-5 py-3 text-center">Terjual</th>
                        <th class="px-5 py-3 text-center">Status</th>
                        <th class="px-5 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($products as $p)
                    <tr class="hover:bg-gray-50">
                        <td class="px-5 py-3 font-medium text-gray-800">{{ $p->name }}</td>
                        <td class="px-5 py-3 text-gray-600">{{ $p->package?->name ?? 'Semua paket' }} · {{ $productSpeed($p) }}</td>
                        <td class="px-5 py-3 text-center">{{ $p->days }}</td>
                        <td class="px-5 py-3 text-right font-semibold">{{ Prepaid::rp($p->price) }}</td>
                        <td class="px-5 py-3 text-center">{{ number_format($p->sold_count) }}</td>
                        <td class="px-5 py-3 text-center">
                            <span class="px-2 py-0.5 rounded-full text-xs {{ $p->is_active ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-500' }}">{{ $p->is_active ? 'Aktif' : 'Nonaktif' }}</span>
                        </td>
                        <td class="px-5 py-3 text-right whitespace-nowrap">
                            @if($canManage)
                            <a href="{{ route('prepaid.products.edit', $p->id) }}" class="text-blue-600 hover:underline text-xs mr-2"><i class="fas fa-pen"></i> Ubah</a>
                            <form method="POST" action="{{ route('prepaid.products.destroy', $p->id) }}" class="inline" onsubmit="return confirm('Hapus produk ini?');">
                                @csrf @method('DELETE')
                                <button type="submit" class="text-red-600 hover:underline text-xs"><i class="fas fa-trash"></i> Hapus</button>
                            </form>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="7" class="px-5 py-6 text-center text-gray-400">Belum ada produk.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($canManage)
        <form method="POST" action="{{ route('prepaid.products.store') }}" class="border-t border-gray-100 p-5 grid grid-cols-1 sm:grid-cols-6 gap-3 items-end">
            @csrf
            <div class="sm:col-span-2">
                <label class="block text-xs font-medium text-gray-600 mb-1">Nama produk</label>
                <input type="text" name="name" required maxlength="120" placeholder="mis. Prabayar 30 Hari" class="{{ $inp }}">
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Paket</label>
                <select name="package_id" class="{{ $inp }} bg-white">
                    <option value="">Semua paket</option>
                    @foreach($packages as $pkg)
                    <option value="{{ $pkg->id }}">{{ $pkg->name }} ({{ Prepaid::packageSpeed($pkg) }})</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Hari</label>
                <input type="number" name="days" required min="1" max="3660" value="30" class="{{ $inp }}">
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Harga (Rp)</label>
                <input type="number" name="price" required min="0" step="1" class="{{ $inp }}">
            </div>
            <div class="flex items-center gap-3">
                <input type="hidden" name="sort" value="0">
                <label class="text-xs text-gray-600 flex items-center gap-1"><input type="checkbox" name="is_active" value="1" checked class="rounded"> Aktif</label>
                <button type="submit" class="inline-flex items-center gap-1 px-3 py-2 bg-blue-600 text-white text-sm font-medium rounded-lg hover:bg-blue-700"><i class="fas fa-plus"></i> Tambah</button>
            </div>
        </form>
        @endif
    </div>

    {{-- Daftar pelanggan prabayar --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <form method="GET" class="px-5 py-3 border-b border-gray-100 flex flex-wrap gap-3 items-center">
            <h2 class="font-semibold text-gray-800 mr-auto"><i class="fas fa-users text-blue-500 mr-1"></i> Pelanggan Prabayar</h2>
            <input type="text" name="search" value="{{ request('search') }}" placeholder="Cari nama / ID / WA..."
                   class="px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            <select name="filter" class="px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white">
                @foreach(['all' => 'Semua', 'active' => 'Masih aktif', 'soon' => 'Habis ≤ 3 hari', 'expired' => 'Habis / belum ada'] as $k => $v)
                <option value="{{ $k }}" @selected($filter === $k)>{{ $v }}</option>
                @endforeach
            </select>
            <button type="submit" class="px-3 py-2 bg-gray-800 text-white text-sm rounded-lg hover:bg-gray-700"><i class="fas fa-search"></i></button>
            @unless(auth()->user()?->hidesNominal())
            <a href="{{ route('prepaid.export', array_filter(['search' => request('search'), 'filter' => $filter], fn ($v) => $v !== null && $v !== '')) }}"
               class="inline-flex items-center gap-1.5 px-3 py-2 bg-green-600 text-white text-sm rounded-lg hover:bg-green-700" title="Ekspor pelanggan prabayar + masa aktif sesuai filter">
                <i class="fas fa-file-excel"></i> Ekspor Excel</a>
            @endunless
        </form>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                    <tr>
                        <th class="px-5 py-3 text-left">Pelanggan</th>
                        <th class="px-5 py-3 text-left">Paket</th>
                        <th class="px-5 py-3 text-left">Aktif sampai</th>
                        <th class="px-5 py-3 text-center">Layanan</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($customers as $c)
                    @php $exp = $c->prepaid_expires_at ? \Carbon\Carbon::parse($c->prepaid_expires_at) : null; $live = $exp && $exp->isFuture(); @endphp
                    <tr class="hover:bg-gray-50">
                        <td class="px-5 py-3">
                            @if(\Illuminate\Support\Facades\Route::has('customers.show'))
                            <a href="{{ route('customers.show', $c->id) }}" class="font-medium text-blue-700 hover:underline">{{ $c->name }}</a>
                            @else
                            <span class="font-medium text-gray-800">{{ $c->name }}</span>
                            @endif
                            <p class="text-xs text-gray-400">{{ $c->customer_id }}</p>
                        </td>
                        <td class="px-5 py-3 text-gray-600">{{ $c->package?->name ?? '-' }}</td>
                        <td class="px-5 py-3">
                            @if($exp)
                            <span class="{{ $live ? ($exp->lte(now()->addDay()) ? 'text-orange-600 font-semibold' : 'text-gray-800') : 'text-red-600' }}">{{ $exp->format('d/m/Y H:i') }}</span>
                            <p class="text-xs text-gray-400">{{ $live ? Prepaid::daysLeft($exp) . ' hari lagi' : 'sudah habis' }}</p>
                            @else
                            <span class="text-gray-400">Belum ada masa aktif</span>
                            @endif
                        </td>
                        <td class="px-5 py-3 text-center">
                            <span class="px-2 py-0.5 rounded-full text-xs {{ $c->service_status === 'isolir' ? 'bg-red-100 text-red-700' : 'bg-green-100 text-green-700' }}">{{ $c->service_status === 'isolir' ? 'Isolir' : 'Aktif' }}</span>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="4" class="px-5 py-6 text-center text-gray-400">Belum ada pelanggan prabayar.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="px-5 py-3">{{ $customers->links() }}</div>
    </div>

    {{-- Riwayat masa aktif --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <div class="px-5 py-3 border-b border-gray-100 flex flex-wrap items-center justify-between gap-2">
            <h2 class="font-semibold text-gray-800"><i class="fas fa-clock-rotate-left text-blue-500 mr-1"></i> Riwayat Terbaru</h2>
            @unless(auth()->user()?->hidesNominal())
            <form method="GET" action="{{ route('prepaid.export-history') }}" class="flex flex-wrap items-center gap-2 text-sm">
                <input type="date" name="from" value="{{ now()->startOfMonth()->toDateString() }}" class="px-2 py-1.5 border border-gray-300 rounded-lg text-sm">
                <span class="text-gray-400">–</span>
                <input type="date" name="to" value="{{ now()->toDateString() }}" class="px-2 py-1.5 border border-gray-300 rounded-lg text-sm">
                <select name="source" class="px-2 py-1.5 border border-gray-300 rounded-lg text-sm bg-white">
                    <option value="">Semua sumber</option>
                    @foreach(\App\Models\PrepaidPeriod::SOURCES as $k => $v)
                    <option value="{{ $k }}">{{ $v }}</option>
                    @endforeach
                </select>
                <button type="submit" class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-green-600 text-white text-sm rounded-lg hover:bg-green-700"><i class="fas fa-file-excel"></i> Ekspor Riwayat</button>
            </form>
            @endunless
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                    <tr>
                        <th class="px-5 py-3 text-left">Waktu</th>
                        <th class="px-5 py-3 text-left">Pelanggan</th>
                        <th class="px-5 py-3 text-left">Produk</th>
                        <th class="px-5 py-3 text-left">Periode</th>
                        <th class="px-5 py-3 text-right">Harga</th>
                        <th class="px-5 py-3 text-left">Sumber</th>
                        <th class="px-5 py-3 text-center">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($log as $row)
                    <tr class="hover:bg-gray-50 align-top">
                        <td class="px-5 py-3 text-gray-500 whitespace-nowrap">{{ $row->created_at?->format('d/m/Y H:i') }}</td>
                        <td class="px-5 py-3">{{ $row->customer?->name ?? '#' . $row->customer_id }}</td>
                        <td class="px-5 py-3">{{ $row->product_name }} · {{ $row->days }} hari
                            @if($row->note)<p class="text-xs text-gray-400">{{ $row->note }}</p>@endif
                        </td>
                        <td class="px-5 py-3 text-xs text-gray-500 whitespace-nowrap">{{ $row->started_at?->format('d/m/Y H:i') }} – {{ $row->expires_at?->format('d/m/Y H:i') }}</td>
                        <td class="px-5 py-3 text-right">{{ (float) $row->price > 0 ? Prepaid::rp($row->price) : 'Gratis' }}</td>
                        <td class="px-5 py-3 text-xs">{{ $row->sourceLabel() }}{{ $row->creator ? ' · ' . $row->creator->name : '' }}</td>
                        <td class="px-5 py-3 text-center"><span class="px-2 py-0.5 rounded-full text-xs {{ $row->status === 'active' ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-600' }}">{{ $row->statusLabel() }}</span></td>
                    </tr>
                    @empty
                    <tr><td colspan="7" class="px-5 py-6 text-center text-gray-400">Belum ada riwayat.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
