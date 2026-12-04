@extends('layouts.app')
@section('title', 'Detail Pengiriman Webhook')
@section('breadcrumb')
<a href="{{ route('partner-api.index', ['tab' => 'deliveries']) }}" class="text-gray-400 hover:text-gray-600"><i class="fas fa-key mr-1"></i> Integrasi Mitra</a>
<span class="text-gray-300 mx-1">/</span><span class="text-gray-400">Pengiriman #{{ $d->id }}</span>
@endsection

@section('content')
@php
    $st = \App\Support\Features\PartnerApi\WebhookDelivery::STATUSES[$d->status] ?? ['label' => $d->status, 'cls' => 'bg-gray-100 text-gray-600'];
    $pretty = json_encode(json_decode((string) $d->payload, true), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
@endphp
<div class="space-y-5">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Pengiriman #{{ $d->id }} <span class="font-mono text-base text-gray-500">{{ $d->event }}</span></h1>
            <p class="text-gray-500 text-sm mt-1">Webhook: {{ $d->webhook?->name ?? '(dihapus)' }} @if($d->webhook)<span class="font-mono text-xs">{{ $d->webhook->url }}</span>@endif</p>
        </div>
        <div class="flex gap-2">
            @if($canManage && $d->status !== 'sent')
            <form method="POST" action="{{ route('partner-api.deliveries.retry.update', $d->id) }}">@csrf
                <button class="px-4 py-2 bg-amber-500 text-white text-sm rounded-xl hover:bg-amber-600"><i class="fas fa-rotate mr-1"></i> Kirim Ulang</button>
            </form>
            @endif
            <a href="{{ route('partner-api.index', ['tab' => 'deliveries']) }}" class="px-4 py-2 bg-white border border-gray-200 text-gray-700 text-sm rounded-xl hover:bg-gray-50">Kembali</a>
        </div>
    </div>
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5 grid grid-cols-2 md:grid-cols-4 gap-4 text-sm">
        <div><p class="text-xs text-gray-500">Status</p><span class="text-xs px-2 py-0.5 rounded-full {{ $st['cls'] }}">{{ $st['label'] }}</span></div>
        <div><p class="text-xs text-gray-500">Percobaan</p><p>{{ $d->attempts }}</p></div>
        <div><p class="text-xs text-gray-500">Respons</p><p>{{ $d->response_status ? 'HTTP ' . $d->response_status : '—' }} @if($d->duration_ms !== null)· {{ $d->duration_ms }} ms @endif</p></div>
        <div><p class="text-xs text-gray-500">Percobaan berikut</p><p>{{ $d->status === 'pending' ? ($d->next_attempt_at?->format('d/m/Y H:i') ?? 'segera') : '—' }}</p></div>
        <div class="col-span-2"><p class="text-xs text-gray-500">ID Event</p><p class="font-mono text-xs">{{ $d->event_id }}</p></div>
        <div class="col-span-2"><p class="text-xs text-gray-500">Galat</p><p class="text-red-600 text-xs">{{ $d->error ?: '—' }}</p></div>
    </div>
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5">
        <p class="text-sm font-semibold text-gray-700 mb-2">Payload</p>
        <pre class="text-xs bg-gray-50 rounded-lg p-3 overflow-x-auto">{{ $pretty }}</pre>
    </div>
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5">
        <p class="text-sm font-semibold text-gray-700 mb-2">Isi respons (maks. 1000 karakter)</p>
        <pre class="text-xs bg-gray-50 rounded-lg p-3 overflow-x-auto whitespace-pre-wrap">{{ $d->response_body ?: '—' }}</pre>
    </div>
</div>
@endsection
