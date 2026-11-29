@extends('layouts.app')
@section('title', 'Tugas Perawatan — ' . $t->title)
@section('breadcrumb')
<a href="{{ route('maintenance.tasks') }}" class="text-gray-400 hover:text-gray-600"><i class="fas fa-calendar-check mr-1"></i> Tugas Perawatan</a>
<span class="text-gray-300 mx-1">/</span><span class="text-gray-600">#{{ $t->id }}</span>
@endsection

@section('content')
@php $inp = 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500'; @endphp
<div class="max-w-5xl space-y-5">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <div class="flex items-center gap-2">
                <h1 class="text-2xl font-bold text-gray-800">{{ $t->title }}</h1>
                @include('features.maintenance.partials.status-badge', ['task' => $t])
            </div>
            <p class="text-gray-500 text-sm mt-1">
                {{ $t->assetTypeLabel() }} ·
                <a href="{{ route('maintenance.history', ['asset_type' => $t->asset_type, 'asset_id' => $t->asset_id, 'asset_label' => $t->asset_label]) }}" class="text-blue-600 hover:underline">{{ $t->asset_label ?: '-' }}</a>
                · jatuh tempo <b class="{{ $t->isLate() ? 'text-red-600' : '' }}">{{ $t->due_date->format('d/m/Y') }}</b>
                · {{ $t->assigneeLabel() }}
            </p>
        </div>
        @if($t->plan)
        <a href="{{ $canManage ? route('maintenance.plans.edit', $t->plan->id) : route('maintenance.plans') }}" class="text-sm text-blue-600 hover:underline"><i class="fas fa-list-check mr-1"></i> Rencana: {{ $t->plan->intervalLabel() }}</a>
        @endif
    </div>

    @if($errors->any())
    <div class="px-4 py-3 bg-red-50 border border-red-200 text-red-700 text-sm rounded-xl">
        <ul class="list-disc pl-5">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
    </div>
    @endif

    @if($t->plan?->notes)
    <div class="px-4 py-3 bg-blue-50 border border-blue-100 text-blue-800 text-sm rounded-xl whitespace-pre-line"><i class="fas fa-circle-info mr-1"></i> {{ $t->plan->notes }}</div>
    @endif

    @if($t->status === 'done')
    <div class="px-4 py-3 bg-green-50 border border-green-100 text-green-800 text-sm rounded-xl">
        Selesai {{ $t->completed_at?->format('d/m/Y H:i') }} oleh {{ $t->completer?->name ?? '-' }} — {{ $t->items_ok }} OK, {{ $t->items_not_ok }} tidak OK{{ $t->onTime() ? ' (tepat waktu)' : ' (terlambat)' }}.
        @if($t->notes)<br><span class="whitespace-pre-line">{{ $t->notes }}</span>@endif
    </div>
    @elseif($t->status === 'cancelled')
    <div class="px-4 py-3 bg-gray-50 border border-gray-200 text-gray-600 text-sm rounded-xl">{{ $t->notes ?: 'Dibatalkan.' }}</div>
    @elseif($canManage && !$canFill)
    <div class="px-4 py-2.5 bg-yellow-50 border border-yellow-200 text-yellow-800 text-sm rounded-xl"><i class="fas fa-circle-info mr-1"></i> Fitur Perawatan Berkala nonaktif — checklist belum bisa diisi.</div>
    @endif

    @include('features.maintenance.partials.checklist', [
        't' => $t, 'canFill' => $canFill, 'ticketEnabled' => $ticketEnabled,
        'itemRoute' => 'maintenance.items.update', 'completeRoute' => 'maintenance.tasks.complete.update',
    ])

    @if($canManage && $t->isOpen())
    <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
        <form method="POST" action="{{ route('maintenance.tasks.update', $t->id) }}" class="bg-white rounded-xl border border-gray-100 shadow-sm p-5 space-y-3">
            @csrf @method('PUT')
            <h2 class="font-semibold text-gray-800"><i class="fas fa-user-gear text-blue-500 mr-1"></i> Alihkan Penanggung Jawab</h2>
            <select name="assigned_user_id" class="{{ $inp }} bg-white">
                <option value="">— tidak ada (pakai tim / semua teknisi) —</option>
                @foreach($users as $u)
                <option value="{{ $u->id }}" @selected((int) $t->assigned_user_id === (int) $u->id)>{{ $u->name }}</option>
                @endforeach
            </select>
            <select name="assigned_role" class="{{ $inp }} bg-white">
                <option value="">— semua teknisi —</option>
                @foreach($roles as $r)
                <option value="{{ $r }}" @selected($t->assigned_role === $r)>{{ $r }}</option>
                @endforeach
            </select>
            <button type="submit" class="px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700">Simpan</button>
        </form>
        <form method="POST" action="{{ route('maintenance.tasks.cancel.update', $t->id) }}" class="bg-white rounded-xl border border-gray-100 shadow-sm p-5 space-y-3">
            @csrf
            <h2 class="font-semibold text-gray-800"><i class="fas fa-ban text-red-500 mr-1"></i> Batalkan Tugas</h2>
            <p class="text-xs text-gray-500">Lewati siklus ini; rencana lanjut ke jatuh tempo berikutnya. Tidak dihitung dalam kepatuhan.</p>
            <input type="text" name="reason" required maxlength="255" placeholder="Alasan pembatalan" class="{{ $inp }}">
            <button type="submit" data-confirm="Batalkan tugas perawatan ini?" class="px-4 py-2 bg-red-600 text-white text-sm font-medium rounded-xl hover:bg-red-700">Batalkan</button>
        </form>
    </div>
    @endif
</div>
@endsection
