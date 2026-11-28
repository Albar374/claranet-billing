@extends('layouts.app')
@section('title', 'Mutasi Bank #' . $m->id)
@section('breadcrumb')
<a href="{{ route('bank-mutations.index') }}" class="text-gray-400 hover:text-gray-600"><i class="fas fa-building-columns mr-1"></i> Mutasi Bank</a>
<span class="text-gray-300 mx-1">/</span><span class="text-gray-600">#{{ $m->id }}</span>
@endsection

@use('App\Support\Features\BankMutation\BankMutation')
@use('App\Support\Features\BankMutation\Mutation')
@section('content')
@php
    $inp = 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500';
    $badge = ['matched' => 'bg-green-100 text-green-700', 'review' => 'bg-yellow-100 text-yellow-800', 'unmatched' => 'bg-red-100 text-red-700', 'ignored' => 'bg-gray-100 text-gray-500'];
    $handlingSelect = function () {
        $def = BankMutation::extraHandling() === 'saldo' ? 'kreditkan ke saldo' : 'abaikan';
        return '<select name="extra_handling" class="px-2 py-1.5 border border-gray-300 rounded-lg text-xs">'
            . '<option value="default">Kelebihan: ikut pengaturan (' . e($def) . ')</option>'
            . '<option value="ignore">Kelebihan: abaikan</option>'
            . '<option value="saldo">Kelebihan: kreditkan ke saldo</option></select>';
    };
@endphp
<div class="space-y-5 max-w-5xl">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">{{ BankMutation::rp($m->amount) }}</h1>
            <p class="text-sm text-gray-500">Mutasi #{{ $m->id }} · {{ $m->mutation_date?->isoFormat('D MMMM YYYY HH:mm') }} · sumber {{ $m->source }}</p>
        </div>
        <span class="text-sm px-3 py-1 rounded-full font-semibold {{ $badge[$m->status] ?? 'bg-gray-100' }}">{{ Mutation::STATUS_LABELS[$m->status] ?? $m->status }}</span>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
        <div class="lg:col-span-2 space-y-5">
            <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5 text-sm space-y-2">
                <div class="grid grid-cols-3 gap-2"><span class="text-gray-500">Keterangan</span><span class="col-span-2 text-gray-800 break-words">{{ $m->description ?: '-' }}</span></div>
                <div class="grid grid-cols-3 gap-2"><span class="text-gray-500">Rekening</span><span class="col-span-2 text-gray-800">{{ trim(($m->bank ?? '') . ' ' . ($m->account ?? '')) ?: '-' }}</span></div>
                <div class="grid grid-cols-3 gap-2"><span class="text-gray-500">ID mutasi</span><span class="col-span-2 font-mono text-xs text-gray-600 break-all">{{ $m->external_id }}</span></div>
                @if($m->note)<div class="grid grid-cols-3 gap-2"><span class="text-gray-500">Catatan</span><span class="col-span-2 text-yellow-700">{{ $m->note }}</span></div>@endif
                @if($m->status === 'matched')
                <div class="grid grid-cols-3 gap-2"><span class="text-gray-500">Invoice</span><span class="col-span-2 text-gray-800">
                    @if($m->invoice_connection === $currentConn)
                    <a href="{{ route('invoices.show', $m->invoice_id) }}" class="text-blue-600 hover:underline">{{ $m->invoice_number }}</a>
                    @else {{ $m->invoice_number }} <span class="text-xs text-gray-400">({{ BankMutation::companyLabel((string) $m->invoice_connection) }})</span> @endif
                    — {{ $m->customer_name }}</span></div>
                <div class="grid grid-cols-3 gap-2"><span class="text-gray-500">Masuk ke invoice</span><span class="col-span-2 text-gray-800">{{ BankMutation::rp($m->paid_amount) }} ({{ $m->match_type === 'auto' ? 'cocok otomatis' : 'cocok manual' }}, {{ $m->matched_at?->format('d/m/Y H:i') }})</span></div>
                @if((float) $m->extra_amount > 0)
                <div class="grid grid-cols-3 gap-2"><span class="text-gray-500">Kelebihan</span><span class="col-span-2 text-gray-800">{{ BankMutation::rp($m->extra_amount) }} — {{ $m->extra_handling === 'saldo' ? 'dikreditkan ke saldo' : 'diabaikan' }}</span></div>
                @endif
                @endif
            </div>

            @if($m->isOpen() || $m->status === 'ignored')
            <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5">
                <h2 class="font-semibold text-gray-800 mb-3"><i class="fas fa-list-check text-blue-500 mr-1"></i> Kandidat (nominal transfer sama, dalam jendela {{ BankMutation::windowDays() }} hari)</h2>
                @forelse($candidates as $c)
                <div class="flex flex-wrap items-center justify-between gap-2 py-2 border-t border-gray-100 first:border-0 text-sm">
                    <div>
                        <b>{{ $c['invoice_number'] }}</b> — {{ $c['customer_name'] ?? '-' }}
                        <span class="block text-xs text-gray-500">Sisa {{ BankMutation::rp($c['remaining']) }} + kode {{ $c['code'] }}{{ $c['company'] ? ' · ' . $c['company'] : '' }}</span>
                    </div>
                    @if($canManage && $m->status !== 'ignored')
                    <form method="POST" action="{{ route('bank-mutations.match.update', $m->id) }}" class="flex items-center gap-2"
                          onsubmit="return confirm('Catat mutasi ini sebagai pembayaran {{ $c['invoice_number'] }}?');">
                        @csrf
                        <input type="hidden" name="conn" value="{{ $c['conn'] }}">
                        <input type="hidden" name="invoice_id" value="{{ $c['invoice_id'] }}">
                        <button class="px-3 py-1.5 bg-green-600 text-white text-xs rounded-lg hover:bg-green-700"><i class="fas fa-check mr-1"></i> Cocokkan</button>
                    </form>
                    @endif
                </div>
                @empty
                <p class="text-sm text-gray-400">Tidak ada invoice terbuka dengan nominal transfer {{ BankMutation::rp($m->amount) }}.</p>
                @endforelse
            </div>

            @if($canManage && $m->isOpen())
            <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5 space-y-3"
                 x-data="{ q: '', items: [], open: false, picked: null,
                    async find() { if (this.q.length < 2) { this.items = []; return; }
                        const r = await fetch('{{ route('bank-mutations.invoices') }}?q=' + encodeURIComponent(this.q), { headers: { 'Accept': 'application/json' } });
                        this.items = await r.json(); this.open = true; } }">
                <h2 class="font-semibold text-gray-800"><i class="fas fa-hand-pointer text-blue-500 mr-1"></i> Cocokkan Manual (invoice perusahaan aktif)</h2>
                <div class="relative">
                    <input type="text" x-model="q" @input.debounce.300ms="picked = null; find()" @focus="open = true" @click.outside="open = false"
                           placeholder="Cari nomor invoice / nama / ID pelanggan..." class="{{ $inp }}" autocomplete="off">
                    <div x-show="open && items.length" x-cloak class="absolute z-30 mt-1 w-full bg-white border border-gray-200 rounded-xl shadow-lg max-h-64 overflow-y-auto">
                        <template x-for="it in items" :key="it.id">
                            <button type="button" @click="picked = it; q = it.label; open = false"
                                    class="block w-full text-left px-4 py-2 text-sm text-gray-700 hover:bg-blue-50" x-text="it.label"></button>
                        </template>
                    </div>
                </div>
                <form method="POST" action="{{ route('bank-mutations.match.update', $m->id) }}" x-show="picked" x-cloak class="flex flex-wrap items-center gap-2"
                      onsubmit="return confirm('Catat mutasi ini sebagai pembayaran invoice terpilih?');">
                    @csrf
                    <input type="hidden" name="invoice_id" :value="picked ? picked.id : ''">
                    {!! $handlingSelect() !!}
                    <button class="px-4 py-2 bg-green-600 text-white text-sm rounded-xl hover:bg-green-700"><i class="fas fa-check mr-1"></i> Catat Pembayaran</button>
                </form>
                <p class="text-xs text-gray-400">Masuk ke invoice = nominal mutasi, maksimal sisa tagihan. Nominal kurang dari sisa → invoice menjadi sebagian (partial).</p>
            </div>
            @endif
            @endif
        </div>

        <div class="space-y-5">
            @if($canManage && $m->status !== 'matched')
            <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5 space-y-3">
                <h2 class="font-semibold text-gray-800">Aksi</h2>
                <form method="POST" action="{{ route('bank-mutations.rematch.update', $m->id) }}">
                    @csrf
                    <button class="w-full px-4 py-2 bg-blue-600 text-white text-sm rounded-xl hover:bg-blue-700"><i class="fas fa-rotate mr-1"></i> Cocokkan Ulang Otomatis</button>
                </form>
                @if($m->isOpen())
                <form method="POST" action="{{ route('bank-mutations.ignore.update', $m->id) }}" class="space-y-2"
                      onsubmit="return confirm('Abaikan mutasi ini? (mis. bukan pembayaran pelanggan)');">
                    @csrf
                    <input type="text" name="reason" maxlength="200" placeholder="Alasan (mis. transfer internal)" class="{{ $inp }}">
                    <button class="w-full px-4 py-2 bg-gray-100 text-gray-700 text-sm rounded-xl hover:bg-gray-200"><i class="fas fa-ban mr-1"></i> Abaikan</button>
                </form>
                @endif
            </div>
            @endif

            <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5">
                <h2 class="font-semibold text-gray-800 mb-2">Log Audit</h2>
                @forelse($logs as $log)
                <div class="py-1.5 border-t border-gray-100 first:border-0 text-xs text-gray-600">
                    <span class="text-gray-400">{{ $log->created_at?->format('d/m/Y H:i') }} · {{ $log->user_name ?? 'sistem' }}</span><br>{{ $log->message }}
                </div>
                @empty
                <p class="text-xs text-gray-400">Belum ada.</p>
                @endforelse
            </div>
        </div>
    </div>
</div>
@endsection
