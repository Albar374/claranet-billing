@extends('layouts.app')
@section('title', 'Target Sales — ' . $sales->name)
@section('breadcrumb')
<a href="{{ route('sales-targets.index', ['period' => $period]) }}" class="text-gray-400 hover:text-gray-600"><i class="fas fa-bullseye mr-1"></i> Target Sales</a>
<span class="text-gray-300 mx-1">/</span>
<span class="text-gray-600">{{ $sales->name }}</span>
@endsection

@use('App\Support\Features\SalesTarget\SalesPerformance')
@section('content')
@php
    $inp = 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500';
    $tg = $detail['target'];
@endphp
<div class="space-y-5">
    <div class="flex flex-col md:flex-row md:items-end md:justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">{{ $sales->name }}</h1>
            <p class="text-gray-500 text-sm mt-1">
                {{ $sales->phone ?: 'Tanpa nomor' }} ·
                {{ $sales->user_id ? 'Terhubung ke akun user' : 'Belum terhubung ke akun user (dicocokkan lewat nama sales)' }}
                @unless($sales->is_active) · <span class="text-red-500">nonaktif</span>@endunless
            </p>
        </div>
        <form method="GET" action="{{ route('sales-targets.show', $sales->id) }}" class="flex items-center gap-2">
            <select name="period" onchange="this.form.submit()" class="px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white">
                @foreach($periods as $val => $lbl)
                <option value="{{ $val }}" @selected($val === $period)>{{ $lbl }}</option>
                @endforeach
            </select>
        </form>
    </div>

    @if($errors->any())
    <div class="px-4 py-2.5 bg-red-50 border border-red-200 text-red-700 text-sm rounded-xl">
        <ul class="list-disc list-inside">@foreach($errors->all() as $err)<li>{{ $err }}</li>@endforeach</ul>
    </div>
    @endif

    @include('features.sales_target._detail', ['detail' => $detail, 'areas' => $areas])

    @if($canManage)
    <form method="POST" action="{{ route('sales-targets.targets.store') }}" class="bg-white rounded-xl border border-gray-100 shadow-sm p-5 grid grid-cols-1 sm:grid-cols-5 gap-3 items-end">
        @csrf
        <input type="hidden" name="period" value="{{ $period }}">
        <input type="hidden" name="scope" value="sales">
        <input type="hidden" name="sales_id" value="{{ $sales->id }}">
        <h3 class="sm:col-span-5 font-semibold text-gray-800"><i class="fas fa-bullseye text-red-500 mr-1"></i> Target {{ SalesPerformance::periodLabel($period) }}</h3>
        <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Pelanggan baru</label>
            <input type="number" name="target_customers" min="0" max="100000" value="{{ old('target_customers', $tg?->target_customers) }}" class="{{ $inp }}">
        </div>
        <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">MRC baru (Rp)</label>
            <input type="number" name="target_mrc" min="0" step="1" value="{{ old('target_mrc', $tg ? (int) $tg->target_mrc : null) }}" class="{{ $inp }}">
        </div>
        <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Lead (opsional)</label>
            <input type="number" name="target_leads" min="0" max="1000000" value="{{ old('target_leads', $tg?->target_leads) }}" class="{{ $inp }}">
        </div>
        <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Catatan</label>
            <input type="text" name="notes" maxlength="255" value="{{ old('notes', $tg?->notes) }}" class="{{ $inp }}">
        </div>
        <div class="flex gap-2">
            <button type="submit" class="flex-1 inline-flex justify-center items-center gap-1 px-3 py-2 bg-blue-600 text-white text-sm font-medium rounded-lg hover:bg-blue-700"><i class="fas fa-save"></i> {{ $tg ? 'Perbarui' : 'Simpan' }}</button>
        </div>
    </form>
    @if($tg)
    <form method="POST" action="{{ route('sales-targets.targets.destroy', $tg->id) }}" onsubmit="return confirm('Hapus target bulan ini?');" class="text-right">
        @csrf @method('DELETE')
        <button type="submit" class="text-xs text-red-600 hover:underline"><i class="fas fa-trash mr-1"></i> Hapus target bulan ini</button>
    </form>
    @endif
    @endif
</div>
@endsection
