@extends('layouts.staff-portal')
@section('title', 'Tarik Perangkat ' . $t->ticket_number)
@section('header', 'Tarik Perangkat')

@section('content')
@php $c = $t->dismantle?->customer; @endphp
<div class="space-y-4">
    <a href="{{ route('teknisi.device-retrieval.index') }}" class="inline-flex items-center gap-1 text-sm text-gray-500 hover:text-gray-700"><i class="fas fa-arrow-left"></i> Kembali</a>

    <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4 space-y-1 text-sm">
        <div class="flex items-center justify-between gap-2">
            <p class="font-semibold text-gray-800">{{ $c?->name ?? '-' }}</p>
            @include('features.device-retrieval.partials.ticket-badge', ['ticket' => $t])
        </div>
        <p class="text-xs text-gray-500">{{ $t->ticket_number }} · {{ $c?->customer_id }}</p>
        <p class="text-gray-600">{{ $c?->address ?: '-' }}</p>
        @if($c?->whatsapp)
        <p><a href="https://wa.me/{{ \App\Models\Customer::normalizePhoneNumber($c->whatsapp) }}" target="_blank" rel="noopener" class="text-green-600"><i class="fab fa-whatsapp mr-1"></i>{{ $c->whatsapp }}</a></p>
        @endif
        @if($c?->maps_share_url)
        <p><a href="{{ $c->maps_share_url }}" target="_blank" rel="noopener" class="text-blue-600"><i class="fas fa-location-dot mr-1"></i>Buka lokasi</a></p>
        @endif
        @if($t->notes)<p class="text-gray-500 pt-2 border-t border-gray-100">{{ $t->notes }}</p>@endif
    </div>

    @include('features.device-retrieval.partials.items', [
        'items' => $items,
        'canFill' => $canFill,
        'itemRoute' => 'teknisi.device-retrieval.items.update',
        'showValue' => false,
    ])
</div>
@endsection
