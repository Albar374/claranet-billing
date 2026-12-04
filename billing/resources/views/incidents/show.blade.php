@extends('layouts.app')
@section('title', 'Insiden ' . $incident->code)
@section('breadcrumb')
<span class="text-gray-400">Tiket</span>
<i class="fas fa-chevron-right text-gray-300 text-xs"></i>
<a href="{{ route('incidents.index') }}" class="text-gray-400 hover:text-gray-600">Insiden Gangguan</a>
<i class="fas fa-chevron-right text-gray-300 text-xs"></i>
<span class="text-gray-600">{{ $incident->code }}</span>
@endsection

@php
    $rp = fn ($v) => 'Rp ' . number_format((float) $v, 0, ',', '.');
    $fmtLocal = fn ($d) => $d ? $d->format('Y-m-d\TH:i') : '';
@endphp

@section('content')
<div class="space-y-5">

    {{-- Header --}}
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0">
            <div class="flex flex-wrap items-center gap-2">
                <span class="text-xs font-semibold px-2 py-1 rounded-full {{ $incident->severityBadge() }}">{{ $incident->severityLabel() }}</span>
                <span class="text-xs font-semibold px-2 py-1 rounded-full {{ $incident->statusBadge() }}">{{ $incident->statusLabel() }}</span>
                <span class="text-xs text-gray-400">{{ $incident->code }}</span>
                @unless($incident->is_public)<span class="text-xs text-gray-500 bg-gray-100 rounded-full px-2 py-1"><i class="fas fa-eye-slash mr-1"></i>Internal</span>@endunless
            </div>
            <h1 class="text-2xl font-bold text-gray-800 mt-2">{{ $incident->title }}</h1>
            @if($incident->description)<p class="text-gray-600 text-sm mt-1 whitespace-pre-line">{{ $incident->description }}</p>@endif
        </div>
        <div class="flex flex-wrap items-center gap-2">
            @if($incident->is_public)
            <a href="{{ route('status.incident', $incident) }}" target="_blank" class="inline-flex items-center gap-2 px-3 py-2 bg-white border border-gray-200 hover:bg-gray-50 text-gray-700 text-sm font-semibold rounded-xl">
                <i class="fas fa-up-right-from-square"></i> Halaman Publik
            </a>
            @endif
            @if($canEdit)
            <a href="{{ route('incidents.edit', $incident) }}" class="inline-flex items-center gap-2 px-3 py-2 bg-white border border-gray-200 hover:bg-gray-50 text-gray-700 text-sm font-semibold rounded-xl">
                <i class="fas fa-pen"></i> Edit
            </a>
            <form method="POST" action="{{ route('incidents.destroy', $incident) }}" onsubmit="return confirm('Hapus insiden ini beserta timeline & tautan tiketnya?')">
                @csrf @method('DELETE')
                <button class="inline-flex items-center gap-2 px-3 py-2 bg-white border border-red-200 hover:bg-red-50 text-red-600 text-sm font-semibold rounded-xl"><i class="fas fa-trash"></i></button>
            </form>
            @endif
        </div>
    </div>

    @if(session('success'))
    <div class="bg-green-50 border border-green-200 text-green-700 px-4 py-3 rounded-xl text-sm flex items-center gap-2"><i class="fas fa-check-circle"></i> {{ session('success') }}</div>
    @endif
    @if(session('error'))
    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-sm flex items-center gap-2"><i class="fas fa-exclamation-circle"></i> {{ session('error') }}</div>
    @endif
    @if($errors->any())
    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-sm"><ul class="list-disc pl-5">@foreach($errors->all() as $err)<li>{{ $err }}</li>@endforeach</ul></div>
    @endif

    {{-- Ringkasan --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4">
            <p class="text-xs text-gray-500">Pelanggan terdampak</p>
            <p class="text-xl font-bold text-gray-800 mt-1">{{ number_format($incident->affected_count, 0, ',', '.') }}</p>
        </div>
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4">
            <p class="text-xs text-gray-500">Durasi</p>
            <p class="text-xl font-bold text-gray-800 mt-1">{{ $duration }}</p>
        </div>
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4">
            <p class="text-xs text-gray-500">Mulai</p>
            <p class="text-sm font-semibold text-gray-800 mt-1">{{ ($incident->started_at ?? $incident->created_at)?->isoFormat('D MMM YYYY, HH:mm') }}</p>
        </div>
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4">
            <p class="text-xs text-gray-500">{{ $incident->resolved_at ? 'Selesai' : 'Estimasi selesai' }}</p>
            <p class="text-sm font-semibold text-gray-800 mt-1">{{ ($incident->resolved_at ?? $incident->eta_at)?->isoFormat('D MMM YYYY, HH:mm') ?? '-' }}</p>
        </div>
    </div>

    <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4 text-sm flex flex-wrap items-center justify-between gap-2">
        <div><i class="fas fa-map-location-dot text-orange-500 mr-1"></i> <span class="font-semibold text-gray-700">Area:</span> <span class="text-gray-600">{{ $incident->areaSummary(10) }}</span></div>
        @if($canEdit)
        <form method="POST" action="{{ route('incidents.resync.update', $incident) }}">
            @csrf
            <button class="text-xs text-blue-600 hover:underline"><i class="fas fa-rotate mr-1"></i>Hitung ulang terdampak</button>
        </form>
        @endif
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
        {{-- Timeline --}}
        <div class="lg:col-span-2 space-y-5">
            @if($canEdit)
            <form method="POST" action="{{ route('incidents.updates.store', $incident) }}" class="bg-white rounded-xl shadow-sm border border-gray-100 p-5 space-y-3">
                @csrf
                <h2 class="font-semibold text-gray-800"><i class="fas fa-pen-to-square text-blue-500 mr-1"></i> Tambah Update</h2>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <select name="status" class="border border-gray-200 rounded-lg px-3 py-2 text-sm">
                        @foreach(\App\Models\Incident::STATUSES as $k => $s)
                            <option value="{{ $k }}" @selected($incident->status === $k)>{{ $s['label'] }}</option>
                        @endforeach
                    </select>
                    <input type="datetime-local" name="eta_at" value="{{ $fmtLocal($incident->eta_at) }}" title="Estimasi selesai"
                           class="border border-gray-200 rounded-lg px-3 py-2 text-sm">
                </div>
                <textarea name="message" rows="3" required maxlength="2000" placeholder="Perkembangan terbaru untuk pelanggan…"
                          class="w-full border border-gray-200 rounded-lg px-3 py-2 text-sm">{{ old('message') }}</textarea>
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <label class="inline-flex items-center gap-2 text-sm text-gray-700">
                        <input type="checkbox" name="notify_wa" value="1" class="rounded">
                        Kirim WA ke {{ number_format($incident->affected_count, 0, ',', '.') }} pelanggan terdampak
                    </label>
                    <button class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold rounded-lg"><i class="fas fa-paper-plane mr-1"></i> Simpan Update</button>
                </div>
            </form>
            @endif

            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5">
                <h2 class="font-semibold text-gray-800 mb-4"><i class="fas fa-timeline text-gray-500 mr-1"></i> Timeline</h2>
                <ol class="relative border-l-2 border-gray-100 ml-2 space-y-5">
                    @forelse($incident->updates as $u)
                    <li class="ml-5">
                        <span class="absolute -left-[9px] w-4 h-4 rounded-full border-2 border-white {{ $u->status === 'resolved' ? 'bg-green-500' : 'bg-orange-400' }}"></span>
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="text-xs font-semibold px-2 py-0.5 rounded-full {{ $u->statusBadge() }}">{{ $u->statusLabel() }}</span>
                            <span class="text-xs text-gray-400">{{ $u->created_at?->isoFormat('D MMM YYYY, HH:mm') }} · {{ $u->createdBy?->name ?? 'Sistem' }}</span>
                        </div>
                        @if($u->message)<p class="text-sm text-gray-700 mt-1 whitespace-pre-line">{{ $u->message }}</p>@endif
                        @if($u->notify_wa)
                        <p class="text-xs mt-1 {{ $u->wa_state === 'failed' ? 'text-red-600' : 'text-green-700' }}">
                            <i class="fab fa-whatsapp mr-1"></i>
                            @switch($u->wa_state)
                                @case('queued') WA diantrekan… @break
                                @case('safe_queue') WA masuk antrian Mode Aman ({{ $u->wa_total }} penerima) — <a href="{{ route('whatsapp.safe.queue') }}" class="underline">pantau di Antrian Broadcast</a> @break
                                @case('running') WA terkirim {{ $u->wa_sent }} / gagal {{ $u->wa_failed }} (berjalan…) @break
                                @case('failed') WA berhenti: terkirim {{ $u->wa_sent }}, gagal {{ $u->wa_failed }} @break
                                @default WA terkirim {{ $u->wa_sent }} dari {{ $u->wa_total }}{{ $u->wa_failed ? ', gagal ' . $u->wa_failed : '' }}
                            @endswitch
                        </p>
                        @endif
                    </li>
                    @empty
                    <li class="ml-5 text-sm text-gray-400">Belum ada update.</li>
                    @endforelse
                </ol>
            </div>

            {{-- Pelanggan terdampak --}}
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
                <div class="p-4 flex flex-wrap items-center justify-between gap-2 border-b border-gray-100">
                    <h2 class="font-semibold text-gray-800"><i class="fas fa-users text-orange-500 mr-1"></i> Pelanggan Terdampak</h2>
                    <form method="GET" class="flex items-center gap-2">
                        <input type="text" name="cq" value="{{ request('cq') }}" placeholder="Cari nama / ID…" class="border border-gray-200 rounded-lg px-3 py-1.5 text-sm">
                        <button class="px-3 py-1.5 bg-gray-100 hover:bg-gray-200 text-sm rounded-lg"><i class="fas fa-search"></i></button>
                        @unless(auth()->user()?->hidesNominal())
                        <a href="{{ route('incidents.export-terdampak', [$incident] + array_filter(['cq' => request('cq')])) }}" title="Pelanggan terdampak + kompensasi"
                           class="inline-flex items-center gap-1 px-3 py-1.5 bg-green-600 hover:bg-green-700 text-white text-sm font-semibold rounded-lg">
                            <i class="fas fa-file-excel"></i> Ekspor Excel
                        </a>
                        @endunless
                    </form>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="bg-gray-50 text-gray-500 text-xs uppercase">
                            <tr><th class="px-4 py-2 text-left">Pelanggan</th><th class="px-4 py-2 text-left">Zona / ODP</th><th class="px-4 py-2 text-left">Paket</th><th class="px-4 py-2 text-left">WA</th></tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @forelse($customers as $c)
                            <tr>
                                <td class="px-4 py-2"><a href="{{ route('customers.show', $c) }}" class="font-medium text-blue-600 hover:underline">{{ $c->name }}</a><p class="text-xs text-gray-400">{{ $c->customer_id }}</p></td>
                                <td class="px-4 py-2 text-xs text-gray-600">{{ $c->zone?->name ?? '-' }} / {{ $c->odp?->name ?? '-' }}</td>
                                <td class="px-4 py-2 text-xs text-gray-600">{{ $c->package?->name ?? '-' }}</td>
                                <td class="px-4 py-2 text-xs text-gray-600">{{ $c->whatsapp ?: '-' }}</td>
                            </tr>
                            @empty
                            <tr><td colspan="4" class="px-4 py-6 text-center text-gray-400 text-sm">Tidak ada pelanggan terdampak.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if($customers->hasPages())<div class="px-4 py-3 border-t border-gray-100">{{ $customers->links() }}</div>@endif
            </div>
        </div>

        {{-- Sidebar: tiket & kompensasi --}}
        <div class="space-y-5">
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5">
                <h2 class="font-semibold text-gray-800 mb-3"><i class="fas fa-ticket text-blue-500 mr-1"></i> Tiket Tertaut <span class="text-gray-400 font-normal">({{ $tickets->count() }})</span></h2>
                <p class="text-xs text-gray-400 mb-3">Tiket gangguan baru dari pelanggan terdampak otomatis ditautkan selama insiden aktif.</p>
                <div class="space-y-2 max-h-80 overflow-y-auto">
                    @forelse($tickets as $t)
                    <div class="flex items-start justify-between gap-2 text-sm border border-gray-100 rounded-lg px-3 py-2">
                        <div class="min-w-0">
                            <a href="{{ \Illuminate\Support\Facades\Route::has('tickets.detail') && $t->type === 'gangguan' ? route('tickets.detail', $t) : '#' }}" class="font-semibold text-blue-600 hover:underline">{{ $t->ticket_number }}</a>
                            <p class="text-xs text-gray-500 truncate">{{ $t->customer?->name ?? '-' }} · {{ \App\Services\GroupNotifier::STATUS_LABELS[$t->status] ?? $t->status }}</p>
                            <p class="text-[10px] text-gray-400">{{ $t->pivot->linked_by === 'manual' ? 'Manual' : 'Otomatis' }}</p>
                        </div>
                        @if($canEdit)
                        <form method="POST" action="{{ route('incidents.tickets.destroy', [$incident, $t->id]) }}" onsubmit="return confirm('Lepas tautan tiket ini?')">
                            @csrf @method('DELETE')
                            <button class="text-gray-300 hover:text-red-500" title="Lepas"><i class="fas fa-link-slash"></i></button>
                        </form>
                        @endif
                    </div>
                    @empty
                    <p class="text-sm text-gray-400">Belum ada tiket tertaut.</p>
                    @endforelse
                </div>
                @if($canEdit)
                <form method="POST" action="{{ route('incidents.tickets.store', $incident) }}" class="flex items-center gap-2 mt-3">
                    @csrf
                    <input type="text" name="ticket_number" placeholder="No. tiket" required class="flex-1 border border-gray-200 rounded-lg px-3 py-1.5 text-sm">
                    <button class="px-3 py-1.5 bg-gray-800 text-white text-sm rounded-lg"><i class="fas fa-link"></i></button>
                </form>
                @endif
            </div>

            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5">
                <h2 class="font-semibold text-gray-800 mb-1"><i class="fas fa-gift text-purple-500 mr-1"></i> Kompensasi</h2>
                <p class="text-xs text-gray-400 mb-3">Nominal = harga paket ÷ 30 × jumlah hari. Pelanggan yang sudah diberi kompensasi insiden ini dilewati.</p>
                @foreach($credits as $cr)
                    <div class="flex items-center justify-between text-xs text-gray-600 py-1">
                        <span>{{ \App\Models\CreditNote::STATUS_LABELS[$cr->status] ?? $cr->status }} ({{ $cr->method === 'wallet' ? 'saldo' : 'invoice' }}) · {{ $cr->n }} plg</span>
                        <span class="font-semibold">{{ $rp($cr->total) }}</span>
                    </div>
                @endforeach
                @if($canEdit)
                <form method="POST" action="{{ route('incidents.compensation.store', $incident) }}" class="space-y-2 mt-3"
                      onsubmit="return confirm('Berikan kompensasi ke semua pelanggan terdampak?')">
                    @csrf
                    <div class="flex items-center gap-2">
                        <input type="number" name="days" min="1" max="31" value="1" required class="w-20 border border-gray-200 rounded-lg px-3 py-1.5 text-sm">
                        <span class="text-sm text-gray-600">hari</span>
                        <select name="method" class="flex-1 border border-gray-200 rounded-lg px-2 py-1.5 text-sm">
                            <option value="invoice">Potong invoice berikutnya</option>
                            @if($walletOk)<option value="wallet">Masuk saldo pelanggan</option>@endif
                        </select>
                    </div>
                    <button class="w-full px-4 py-2 bg-purple-600 hover:bg-purple-700 text-white text-sm font-semibold rounded-lg"><i class="fas fa-gift mr-1"></i> Berikan Kompensasi</button>
                </form>
                @endif
                <a href="{{ route('incidents.credits') }}" class="block text-xs text-blue-600 hover:underline mt-3">Lihat semua kredit kompensasi →</a>
            </div>
        </div>
    </div>
</div>
@endsection
