@extends('layouts.app')
@section('title', 'Tagih Lapangan')
@section('breadcrumb')
<span class="text-gray-400"><i class="fas fa-hand-holding-dollar mr-1"></i> Tagih Lapangan</span>
@endsection

@use('App\Support\Features\Collector\Collector')
@section('content')
@php
    $inp = 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500';
@endphp
<div class="space-y-5">

    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Tagih Lapangan</h1>
            <p class="text-gray-500 text-sm mt-1">Tagihan belum lunas pelanggan yang ditugaskan kepada Anda. Catat pembayaran tunai atau hasil kunjungan, lalu setorkan uang ke kasir di akhir hari.</p>
        </div>
        <a href="{{ route('collector.tasks.deposits') }}" class="inline-flex items-center gap-2 px-4 py-2 bg-green-600 text-white text-sm font-medium rounded-xl hover:bg-green-700">
            <i class="fas fa-cash-register"></i> Setoran ({{ Collector::rp($summary['held_sum']) }})
        </a>
    </div>

    @unless($hasAssignments)
    <div class="px-4 py-2.5 bg-yellow-50 border border-yellow-200 text-yellow-800 text-sm rounded-xl">
        <i class="fas fa-circle-info mr-1"></i> Anda belum ditugaskan ke area / pelanggan mana pun. Minta admin mengatur penugasan di menu <b>Kolektor Lapangan</b>.
    </div>
    @endunless

    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
        @foreach([
            ['Tagihan Belum Lunas', number_format($summary['outstanding_n']), 'text-gray-800'],
            ['Total Sisa Tagihan', Collector::rp($summary['outstanding_sum']), 'text-red-600'],
            ['Tertagih Hari Ini', $summary['today_n'] . ' · ' . Collector::rp($summary['today_sum']), 'text-green-600'],
            ['Tunai Belum Disetor', Collector::rp($summary['held_sum']), 'text-blue-600'],
        ] as [$label, $val, $cls])
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm px-4 py-3">
            <p class="text-xs text-gray-500">{{ $label }}</p>
            <p class="text-lg font-bold {{ $cls }}">{{ $val }}</p>
        </div>
        @endforeach
    </div>

    <form method="GET" class="bg-white rounded-xl border border-gray-100 shadow-sm p-4 grid grid-cols-1 sm:grid-cols-5 gap-3 items-end">
        <div class="sm:col-span-2">
            <label class="block text-xs font-medium text-gray-600 mb-1">Cari</label>
            <input type="text" name="search" value="{{ request('search') }}" placeholder="Nama / ID / alamat / no. invoice" class="{{ $inp }}">
        </div>
        <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Area</label>
            <select name="zone_id" class="{{ $inp }} bg-white">
                <option value="">Semua area</option>
                @foreach($zones as $z)
                <option value="{{ $z->id }}" @selected((int) request('zone_id') === $z->id)>{{ $z->name }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Status</label>
            <select name="status" class="{{ $inp }} bg-white">
                @foreach(['' => 'Semua', 'overdue' => 'Lewat jatuh tempo', 'unpaid' => 'Belum bayar', 'partial' => 'Bayar sebagian', 'promise' => 'Ada janji bayar'] as $k => $l)
                <option value="{{ $k }}" @selected($status === $k)>{{ $l }}</option>
                @endforeach
            </select>
        </div>
        <div class="flex gap-2">
            <select name="sort" class="{{ $inp }} bg-white">
                @foreach(['area' => 'Urut area/alamat', 'due' => 'Jatuh tempo', 'amount' => 'Nominal terbesar'] as $k => $l)
                <option value="{{ $k }}" @selected($sort === $k)>{{ $l }}</option>
                @endforeach
            </select>
            <button type="submit" class="px-3 py-2 bg-gray-800 text-white text-sm rounded-lg hover:bg-gray-700"><i class="fas fa-filter"></i></button>
        </div>
    </form>

    <div class="space-y-3">
        @forelse($invoices as $inv)
        @php
            $c = $inv->customer;
            $remaining = Collector::remaining($inv);
            $overdue = Collector::isOverdue($inv);
            $mapUrl = $c?->maps_share_url;
            $promise = $inv->last_promise_date ? \Carbon\Carbon::parse($inv->last_promise_date) : null;
        @endphp
        <div class="bg-white rounded-xl border {{ $overdue ? 'border-red-200' : 'border-gray-100' }} shadow-sm p-4"
             x-data="{ mode: '', outcome: 'not_met' }">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0">
                    <p class="font-semibold text-gray-800">{{ $c?->name ?? '-' }} <span class="text-xs text-gray-400 font-normal">{{ $c?->customer_id }}</span></p>
                    <p class="text-sm text-gray-600"><i class="fas fa-location-dot text-gray-400 mr-1"></i>{{ $inv->customer_address ?: '-' }}@if($inv->zone_name) · <span class="text-gray-500">{{ $inv->zone_name }}</span>@endif</p>
                    <p class="text-xs text-gray-500 mt-1">
                        {{ $inv->invoice_number }} · jatuh tempo {{ $inv->due_date?->format('d/m/Y') ?? '-' }}
                        @if($overdue)<span class="ml-1 px-2 py-0.5 rounded-full bg-red-100 text-red-700">Lewat tempo</span>@endif
                        @if($inv->status === 'partial')<span class="ml-1 px-2 py-0.5 rounded-full bg-yellow-100 text-yellow-700">Sebagian</span>@endif
                        @if($inv->last_outcome)
                            <span class="ml-1 px-2 py-0.5 rounded-full bg-gray-100 text-gray-600">{{ Collector::OUTCOMES[$inv->last_outcome] ?? $inv->last_outcome }}{{ $promise ? ' ' . $promise->format('d/m') : '' }}</span>
                        @endif
                    </p>
                </div>
                <div class="text-right">
                    <p class="text-lg font-bold text-gray-800">{{ Collector::rp($remaining) }}</p>
                    @if((float) $inv->paid_amount > 0)<p class="text-xs text-gray-400">dari {{ Collector::rp($inv->total_amount) }}</p>@endif
                </div>
            </div>
            <div class="flex flex-wrap gap-2 mt-3">
                <button type="button" @click="mode = mode === 'pay' ? '' : 'pay'" class="inline-flex items-center gap-1 px-3 py-1.5 bg-green-600 text-white text-xs font-medium rounded-lg hover:bg-green-700"><i class="fas fa-money-bill-wave"></i> Terima Tunai</button>
                <button type="button" @click="mode = mode === 'visit' ? '' : 'visit'" class="inline-flex items-center gap-1 px-3 py-1.5 bg-gray-100 text-gray-700 text-xs font-medium rounded-lg hover:bg-gray-200"><i class="fas fa-clipboard-check"></i> Catat Kunjungan</button>
                @if($mapUrl)
                <a href="{{ $mapUrl }}" target="_blank" rel="noopener" class="inline-flex items-center gap-1 px-3 py-1.5 bg-blue-50 text-blue-700 text-xs font-medium rounded-lg hover:bg-blue-100"><i class="fas fa-map-location-dot"></i> Peta</a>
                @endif
                @if($c?->whatsapp)
                <a href="https://wa.me/{{ preg_replace('/^0/', '62', preg_replace('/\D/', '', $c->whatsapp)) }}" target="_blank" rel="noopener" class="inline-flex items-center gap-1 px-3 py-1.5 bg-emerald-50 text-emerald-700 text-xs font-medium rounded-lg hover:bg-emerald-100"><i class="fab fa-whatsapp"></i> WA</a>
                @endif
            </div>

            <form x-show="mode === 'pay'" x-cloak method="POST" action="{{ route('collector.tasks.pay.store', $inv->id) }}" class="mt-3 grid grid-cols-1 sm:grid-cols-4 gap-2 items-end"
                  onsubmit="return confirm('Catat pembayaran tunai ini? Pastikan uang sudah Anda terima.');">
                @csrf
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Jumlah diterima (Rp)</label>
                    <input type="number" name="amount" value="{{ (int) round($remaining) }}" min="1" max="{{ (int) ceil($remaining) }}" step="1" required @unless($allowPartial) readonly @endunless class="{{ $inp }}">
                </div>
                <div class="sm:col-span-2">
                    <label class="block text-xs font-medium text-gray-600 mb-1">Catatan (opsional)</label>
                    <input type="text" name="note" maxlength="200" class="{{ $inp }}">
                </div>
                <button type="submit" class="px-4 py-2 bg-green-600 text-white text-sm font-medium rounded-lg hover:bg-green-700"><i class="fas fa-check"></i> Simpan Bayar</button>
            </form>

            <form x-show="mode === 'visit'" x-cloak method="POST" action="{{ route('collector.tasks.visit.store', $inv->id) }}" class="mt-3 grid grid-cols-1 sm:grid-cols-4 gap-2 items-end">
                @csrf
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Hasil</label>
                    <select name="outcome" x-model="outcome" class="{{ $inp }} bg-white">
                        @foreach(Collector::VISIT_OUTCOMES as $o)
                        <option value="{{ $o }}">{{ Collector::OUTCOMES[$o] }}</option>
                        @endforeach
                    </select>
                </div>
                <div x-show="outcome === 'promise'">
                    <label class="block text-xs font-medium text-gray-600 mb-1">Tanggal janji</label>
                    <input type="date" name="promise_date" min="{{ now()->toDateString() }}" class="{{ $inp }}">
                </div>
                <div :class="outcome === 'promise' ? '' : 'sm:col-span-2'">
                    <label class="block text-xs font-medium text-gray-600 mb-1">Keterangan</label>
                    <input type="text" name="note" maxlength="255" class="{{ $inp }}">
                </div>
                <button type="submit" class="px-4 py-2 bg-gray-800 text-white text-sm font-medium rounded-lg hover:bg-gray-700"><i class="fas fa-save"></i> Simpan</button>
            </form>
        </div>
        @empty
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-8 text-center text-gray-400">Tidak ada tagihan yang perlu ditagih.</div>
        @endforelse
    </div>

    <div>{{ $invoices->links() }}</div>
</div>
@endsection
