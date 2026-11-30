@extends('layouts.app')
@section('title', $item->exists ? 'Edit Item Biaya' : 'Tambah Item Biaya')
@section('breadcrumb')
<a href="{{ route('profit.index', ['dimension' => $item->scope_type]) }}" class="text-gray-400 hover:text-gray-600"><i class="fas fa-chart-column mr-1"></i> Laba per POP/Area</a>
<span class="text-gray-300 mx-1">/</span>
<span class="text-gray-600">{{ $item->exists ? 'Edit Item Biaya' : 'Tambah Item Biaya' }}</span>
@endsection

@use('App\Support\Features\Profit\Profit')
@use('App\Support\Features\Profit\ProfitCostItem')
@section('content')
@php
    $inp = 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500';
    $scopeType = old('scope_type', $item->scope_type ?: 'pop');
    $scopeId = (int) old('scope_id', $item->scope_id);
    $source = old('source', $item->source ?: 'fixed');
@endphp
<div class="max-w-2xl">
    <form method="POST" action="{{ $item->exists ? route('profit.items.update', $item->id) : route('profit.items.store') }}"
          class="bg-white rounded-xl border border-gray-100 shadow-sm p-5 space-y-4" id="profitItemForm">
        @csrf
        @if($item->exists) @method('PUT') @endif
        <h1 class="text-lg font-bold text-gray-800">{{ $item->exists ? 'Edit Item Biaya' : 'Tambah Item Biaya' }}</h1>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Jenis <span class="text-red-500">*</span></label>
                <select name="scope_type" id="profitScopeType" class="{{ $inp }} bg-white">
                    @foreach(Profit::DIMENSIONS as $k => $v)<option value="{{ $k }}" @selected($scopeType === $k)>{{ $v }}</option>@endforeach
                </select>
            </div>
            <div class="sm:col-span-2">
                <label class="block text-sm font-medium text-gray-700 mb-1">POP / Area <span class="text-red-500">*</span></label>
                @foreach(Profit::DIMENSIONS as $k => $v)
                <select name="scope_id" data-scope="{{ $k }}" class="profit-scope {{ $inp }} bg-white {{ $scopeType === $k ? '' : 'hidden' }}" @disabled($scopeType !== $k)>
                    <option value="">— pilih {{ $v }} —</option>
                    @foreach($entities[$k] ?? [] as $id => $name)<option value="{{ $id }}" @selected($scopeType === $k && $scopeId === (int) $id)>{{ $name }}</option>@endforeach
                </select>
                @endforeach
                @error('scope_id')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Kategori <span class="text-red-500">*</span></label>
                <select name="category" class="{{ $inp }} bg-white">
                    @foreach(ProfitCostItem::CATEGORIES as $k => $v)<option value="{{ $k }}" @selected(old('category', $item->category) === $k)>{{ $v }}</option>@endforeach
                </select>
            </div>
            <div class="sm:col-span-2">
                <label class="block text-sm font-medium text-gray-700 mb-1">Nama biaya <span class="text-red-500">*</span></label>
                <input type="text" name="name" value="{{ old('name', $item->name) }}" required maxlength="150" placeholder="mis. Upstream 1 Gbps, PLN POP A" class="{{ $inp }}">
                @error('name')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
            </div>
        </div>

        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Sumber nominal <span class="text-red-500">*</span></label>
            <select name="source" id="profitSource" class="{{ $inp }} bg-white">
                @foreach(ProfitCostItem::SOURCES as $k => $v)<option value="{{ $k }}" @selected($source === $k)>{{ $v }}</option>@endforeach
            </select>
        </div>

        <div data-source="fixed" class="profit-source {{ $source === 'fixed' ? '' : 'hidden' }}">
            <label class="block text-sm font-medium text-gray-700 mb-1">Nominal / bulan (Rp)</label>
            <input type="number" name="amount" min="0" step="1" value="{{ old('amount', (float) $item->amount) }}" class="{{ $inp }}">
            @error('amount')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
        </div>
        <div data-source="finance_recurring" class="profit-source {{ $source === 'finance_recurring' ? '' : 'hidden' }}">
            <label class="block text-sm font-medium text-gray-700 mb-1">Biaya Rutin</label>
            <select name="source_recurring" class="{{ $inp }} bg-white">
                <option value="">— pilih —</option>
                @foreach($sources['recurrings'] as $id => $label)<option value="{{ $id }}" @selected((int) old('source_recurring', $item->source === 'finance_recurring' ? $item->source_id : 0) === (int) $id)>{{ $label }}</option>@endforeach
            </select>
            <p class="text-xs text-gray-400 mt-1">Memakai transaksi Biaya Rutin yang tercatat bulan itu; bila belum tercatat, nominal Biaya Rutin (bila aktif).</p>
            @error('source_recurring')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
        </div>
        <div data-source="finance_category" class="profit-source {{ $source === 'finance_category' ? '' : 'hidden' }}">
            <label class="block text-sm font-medium text-gray-700 mb-1">Kategori pengeluaran (Transaksi Kas)</label>
            <select name="source_category" class="{{ $inp }} bg-white">
                <option value="">— pilih —</option>
                @foreach($sources['categories'] as $id => $label)<option value="{{ $id }}" @selected((int) old('source_category', $item->source === 'finance_category' ? $item->source_id : 0) === (int) $id)>{{ $label }}</option>@endforeach
            </select>
            <p class="text-xs text-gray-400 mt-1">Total pengeluaran kategori ini di bulan laporan. Pakai kategori khusus POP/area agar tidak terhitung ganda.</p>
            @error('source_category')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
        </div>
        <div data-source="finance_bill" class="profit-source {{ $source === 'finance_bill' ? '' : 'hidden' }}">
            <label class="block text-sm font-medium text-gray-700 mb-1">Supplier Hutang Vendor</label>
            <input type="text" name="source_text" list="profitSuppliers" value="{{ old('source_text', $item->source_text) }}" maxlength="191" class="{{ $inp }}">
            <datalist id="profitSuppliers">@foreach($sources['suppliers'] as $s)<option value="{{ $s }}">@endforeach</datalist>
            <p class="text-xs text-gray-400 mt-1">Total tagihan supplier ini (tanggal tagihan di bulan laporan, kecuali void).</p>
            @error('source_text')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Porsi alokasi (%)</label>
                <input type="number" name="allocation_percent" min="0" max="100" step="0.01" value="{{ old('allocation_percent', (float) ($item->allocation_percent ?? 100)) }}" class="{{ $inp }}">
                @error('allocation_percent')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Berlaku mulai</label>
                <input type="month" name="start_period" value="{{ old('start_period', $item->start_period) }}" class="{{ $inp }}">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Sampai</label>
                <input type="month" name="end_period" value="{{ old('end_period', $item->end_period) }}" class="{{ $inp }}">
                @error('end_period')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
            </div>
        </div>
        <p class="text-xs text-gray-400 -mt-2">Porsi alokasi untuk biaya bersama, mis. satu tagihan bandwidth dibagi dua POP (50% / 50%).</p>

        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Catatan</label>
            <textarea name="notes" rows="2" maxlength="2000" class="{{ $inp }}">{{ old('notes', $item->notes) }}</textarea>
        </div>
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $item->is_active ?? true)) class="rounded"> Aktif</label>

        <div class="flex gap-2">
            <button type="submit" class="px-4 py-2 bg-blue-600 text-white text-sm rounded-lg hover:bg-blue-700"><i class="fas fa-save mr-1"></i> Simpan</button>
            <a href="{{ route('profit.index', ['dimension' => $item->scope_type]) }}" class="px-4 py-2 bg-white border border-gray-300 text-gray-700 text-sm rounded-lg hover:bg-gray-50">Batal</a>
        </div>
    </form>
</div>
@endsection

@push('scripts')
<script>
(function () {
    const type = document.getElementById('profitScopeType');
    const source = document.getElementById('profitSource');
    const sync = () => {
        document.querySelectorAll('.profit-scope').forEach(el => {
            const on = el.dataset.scope === type.value;
            el.classList.toggle('hidden', !on);
            el.disabled = !on;
        });
        document.querySelectorAll('.profit-source').forEach(el => el.classList.toggle('hidden', el.dataset.source !== source.value));
    };
    type && type.addEventListener('change', sync);
    source && source.addEventListener('change', sync);
})();
</script>
@endpush
