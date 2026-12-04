@extends('layouts.app')
@section('title', 'Tugas Tarik ' . $t->ticket_number)
@section('breadcrumb')
<a href="{{ route('device-retrieval.index') }}" class="text-gray-400 hover:text-gray-600"><i class="fas fa-truck-ramp-box mr-1"></i> Penarikan Perangkat</a>
<span class="text-gray-300 mx-1">/</span><span class="text-gray-600">{{ $t->ticket_number }}</span>
@endsection

@section('content')
@php
    $inp = 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500';
    $c = $t->dismantle?->customer;
    $open = in_array($t->status, \App\Support\Features\DeviceRetrieval\DeviceRetrieval::OPEN_TICKET, true);
    $assigned = array_map('intval', (array) ($t->technician_ids ?? ($t->technician_id ? [$t->technician_id] : [])));
@endphp
<div class="space-y-5">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Tugas Tarik {{ $t->ticket_number }}</h1>
            <p class="text-gray-500 text-sm mt-1">Dibuat {{ $t->created_at?->format('d/m/Y H:i') }} · @include('features.device-retrieval.partials.ticket-badge', ['ticket' => $t])</p>
        </div>
        <a href="{{ route('device-retrieval.index') }}" class="inline-flex items-center gap-1 text-sm text-gray-500 hover:text-gray-700"><i class="fas fa-arrow-left"></i> Kembali</a>
    </div>

    @unless($enabled)
    <div class="px-4 py-2.5 bg-yellow-50 border border-yellow-200 text-yellow-800 text-sm rounded-xl">
        <i class="fas fa-circle-info mr-1"></i> Fitur Penarikan Perangkat sedang nonaktif — hasil perangkat belum bisa dicatat.
    </div>
    @endunless

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
        <div class="space-y-5">
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5 space-y-2 text-sm">
                <h2 class="font-semibold text-gray-800 mb-1"><i class="fas fa-user text-gray-400 mr-1"></i> Pelanggan</h2>
                @if($c)
                <p><a href="{{ route('customers.show', $c->id) }}" class="text-blue-600 font-medium hover:underline">{{ $c->name }}</a> <span class="text-gray-400">({{ $c->customer_id }})</span></p>
                <p class="text-gray-600">{{ $c->address }}</p>
                <p class="text-gray-600"><i class="fab fa-whatsapp text-green-500 mr-1"></i>{{ $c->whatsapp ?: '-' }}</p>
                <p class="text-gray-600">Paket: {{ $c->package?->name ?? '-' }} · Status: {{ $c->status }}</p>
                @if($c->maps_share_url)<p><a href="{{ $c->maps_share_url }}" target="_blank" rel="noopener" class="text-blue-600 hover:underline"><i class="fas fa-location-dot mr-1"></i>Lokasi</a></p>@endif
                @else
                <p class="text-gray-400">Pelanggan tidak ditemukan.</p>
                @endif
                @if($t->notes)<p class="text-gray-500 pt-2 border-t border-gray-100">{{ $t->notes }}</p>@endif
                @if($t->pickup_notes)<p class="text-gray-500">{{ $t->pickup_notes }}</p>@endif
            </div>

            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5 text-sm">
                <h2 class="font-semibold text-gray-800 mb-2"><i class="fas fa-user-gear text-gray-400 mr-1"></i> Teknisi</h2>
                <p class="text-gray-700 mb-3">{{ $t->technicians_list->pluck('name')->implode(', ') ?: 'Belum ditugaskan' }}</p>
                @if($canManage && $open)
                <form method="POST" action="{{ route('device-retrieval.tasks.update', $t->id) }}" class="space-y-2">
                    @csrf
                    <select name="technician_ids[]" multiple size="5" class="{{ $inp }}">
                        @foreach($technicians as $tech)
                        <option value="{{ $tech->id }}" @selected(in_array($tech->id, $assigned, true))>{{ $tech->name }}</option>
                        @endforeach
                    </select>
                    <p class="text-[11px] text-gray-400">Ctrl/Cmd + klik untuk memilih lebih dari satu teknisi.</p>
                    <button class="px-3 py-1.5 bg-gray-800 text-white text-xs rounded-lg"><i class="fas fa-user-check mr-1"></i> Simpan Teknisi</button>
                </form>
                @endif
            </div>

            @if($canManage && $enabled && $t->status !== 'cancelled')
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5 text-sm">
                <h2 class="font-semibold text-gray-800 mb-2"><i class="fas fa-plus text-gray-400 mr-1"></i> Tambah Perangkat</h2>
                @if($items->isEmpty())
                <form method="POST" action="{{ route('device-retrieval.tasks.prepare.store', $t->id) }}" class="mb-3">
                    @csrf
                    <button class="w-full px-3 py-2 bg-blue-50 text-blue-700 text-sm rounded-lg hover:bg-blue-100"><i class="fas fa-wand-magic-sparkles mr-1"></i> Ambil daftar perangkat dari inventaris / data pelanggan</button>
                </form>
                @endif
                <form method="POST" action="{{ route('device-retrieval.items.store', $t->id) }}" class="space-y-2">
                    @csrf
                    <input type="text" name="name" required maxlength="150" class="{{ $inp }}" placeholder="Nama perangkat (mis. Router WiFi)">
                    <input type="text" name="sn" maxlength="500" class="{{ $inp }}" placeholder="SN (opsional)">
                    <div class="grid grid-cols-2 gap-2">
                        <input type="number" name="qty" min="1" max="1000" value="1" class="{{ $inp }}" placeholder="Qty">
                        <input type="number" name="unit_value" min="0" step="1" class="{{ $inp }}" placeholder="Nilai/unit (Rp)">
                    </div>
                    <button class="px-3 py-1.5 bg-gray-800 text-white text-xs rounded-lg"><i class="fas fa-plus mr-1"></i> Tambah</button>
                </form>
            </div>
            @endif
        </div>

        <div class="lg:col-span-2 space-y-5">
            @include('features.device-retrieval.partials.items', [
                'items' => $items,
                'canFill' => $canManage && $enabled && $t->status !== 'cancelled',
                'itemRoute' => 'device-retrieval.items.update',
                'inventoryItems' => $inventoryItems,
            ])

            @php $toCharge = $items->filter(fn ($i) => $i->outcome === 'lost' && $i->charge_flag && !$i->charged_at); @endphp
            @if($canManage && $toCharge->isNotEmpty())
            <div class="bg-red-50 rounded-xl border border-red-200 p-5 text-sm space-y-3">
                <h2 class="font-semibold text-red-800"><i class="fas fa-file-invoice mr-1"></i> Perangkat Hilang Perlu Ditagih</h2>
                <p class="text-red-700">Buat tagihan lewat
                    @if(\Illuminate\Support\Facades\Route::has('invoices.manual.create'))<a href="{{ route('invoices.manual.create') }}" class="underline font-medium">Invoice Manual</a>@else Invoice Manual @endif,
                    lalu tandai sudah ditagih di bawah.</p>
                @foreach($toCharge as $it)
                <form method="POST" action="{{ route('device-retrieval.items.charge.update', $it->id) }}" class="flex flex-wrap items-center gap-2">
                    @csrf
                    <span class="font-medium text-gray-800">{{ $it->name }} — {{ \App\Support\Features\DeviceRetrieval\DeviceRetrieval::rp($it->totalValue()) }}</span>
                    <input type="text" name="charge_note" maxlength="255" class="flex-1 min-w-[160px] px-3 py-1.5 border border-gray-300 rounded-lg text-sm" placeholder="No. invoice / catatan">
                    <button class="px-3 py-1.5 bg-red-600 text-white text-xs rounded-lg">Tandai Sudah Ditagih</button>
                </form>
                @endforeach
            </div>
            @endif
        </div>
    </div>
</div>
@endsection
