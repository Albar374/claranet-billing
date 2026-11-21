@extends('layouts.app')

@section('title', $transaction->exists ? 'Edit Transaksi' : 'Tambah Transaksi')

@section('content')
@php
    $isEdit = $transaction->exists;
    $catJson = $categories->map(fn($c) => ['id'=>$c->id,'name'=>$c->name,'type'=>$c->type])->values();
@endphp
<div class="max-w-2xl mx-auto space-y-6" x-data="trxForm(@js(old('type', $transaction->type ?? $type)), @js($catJson))">

    <div>
        <a href="{{ route('finance.transactions.index') }}" class="text-sm text-gray-400 hover:text-gray-600"><i class="fas fa-arrow-left"></i> Kembali</a>
        <h1 class="text-2xl font-bold text-gray-800 mt-1">{{ $isEdit ? 'Edit Transaksi' : 'Tambah Transaksi' }}</h1>
    </div>

    @if($errors->any())
    <div class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-700 text-sm">
        <ul class="list-disc list-inside">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
    </div>
    @endif

    <form method="POST" action="{{ $isEdit ? route('finance.transactions.update', $transaction) : route('finance.transactions.store') }}"
          enctype="multipart/form-data" class="bg-white rounded-xl border border-gray-100 shadow-sm p-6 space-y-5">
        @csrf
        @if($isEdit) @method('PUT') @endif

        {{-- Tipe --}}
        <div>
            <label class="block text-xs font-medium text-gray-600 mb-2">Tipe Transaksi *</label>
            <div class="grid grid-cols-3 gap-2">
                @foreach(['income'=>['Pemasukan','green','arrow-down'],'expense'=>['Pengeluaran','red','arrow-up'],'transfer'=>['Transfer','blue','right-left']] as $v=>$meta)
                <button type="button" @click="type='{{ $v }}'"
                    :class="type==='{{ $v }}' ? 'border-{{ $meta[1] }}-500 bg-{{ $meta[1] }}-50 text-{{ $meta[1] }}-700' : 'border-gray-200 text-gray-500'"
                    class="border-2 rounded-xl py-2.5 text-sm font-medium flex items-center justify-center gap-2">
                    <i class="fas fa-{{ $meta[2] }}"></i> {{ $meta[0] }}
                </button>
                @endforeach
            </div>
            <input type="hidden" name="type" :value="type">
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1"><span x-text="type==='transfer' ? 'Dari Akun *' : 'Akun *'"></span></label>
                <select name="account_id" required class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                    <option value="">— pilih —</option>
                    @foreach($accounts as $a)
                    <option value="{{ $a->id }}" @selected(old('account_id', $transaction->account_id)==$a->id)>{{ $a->name }} ({{ $a->type_label }})</option>
                    @endforeach
                </select>
            </div>
            <div x-show="type==='transfer'">
                <label class="block text-xs font-medium text-gray-600 mb-1">Ke Akun *</label>
                <select name="to_account_id" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                    <option value="">— pilih —</option>
                    @foreach($accounts as $a)
                    <option value="{{ $a->id }}" @selected(old('to_account_id', $transaction->to_account_id)==$a->id)>{{ $a->name }} ({{ $a->type_label }})</option>
                    @endforeach
                </select>
            </div>
            <div x-show="type!=='transfer'">
                <label class="block text-xs font-medium text-gray-600 mb-1">Kategori</label>
                <select name="category_id" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                    <option value="">— tanpa kategori —</option>
                    <template x-for="c in filteredCats" :key="c.id">
                        <option :value="c.id" x-text="c.name" :selected="c.id == {{ (int) old('category_id', $transaction->category_id ?? 0) }}"></option>
                    </template>
                </select>
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Jumlah (Rp) *</label>
                <input type="number" step="0.01" min="0.01" name="amount" value="{{ old('amount', $transaction->amount) }}" required class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Tanggal *</label>
                <input type="date" name="trx_date" value="{{ old('trx_date', optional($transaction->trx_date)->format('Y-m-d') ?? now()->toDateString()) }}" required class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
            </div>
        </div>

        <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Keterangan</label>
            <input type="text" name="description" value="{{ old('description', $transaction->description) }}" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm" placeholder="mis. Bayar listrik kantor November">
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Referensi / No. Bukti</label>
                <input type="text" name="reference" value="{{ old('reference', $transaction->reference) }}" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Lampiran (jpg/png/pdf)</label>
                <input type="file" name="attachment" accept=".jpg,.jpeg,.png,.pdf" class="w-full text-sm">
                @if($isEdit && $transaction->attachment)<a href="{{ asset('storage/'.$transaction->attachment) }}" target="_blank" class="text-xs text-blue-600">Lihat lampiran saat ini</a>@endif
            </div>
        </div>

        <div class="flex justify-end gap-2 pt-2">
            <a href="{{ route('finance.transactions.index') }}" class="px-4 py-2 rounded-lg text-sm border border-gray-300 text-gray-600">Batal</a>
            <button type="submit" class="px-5 py-2 rounded-lg text-sm text-white" style="background:#1d4ed8">Simpan</button>
        </div>
    </form>
</div>

@push('scripts')
<script>
function trxForm(initialType, cats) {
    return {
        type: initialType || 'expense',
        cats: cats || [],
        get filteredCats() { return this.cats.filter(c => c.type === (this.type === 'income' ? 'income' : 'expense')); },
    };
}
</script>
@endpush

{{-- Dropdown akun & kategori bisa dicari --}}
@include('partials.searchable-select')
@endsection
