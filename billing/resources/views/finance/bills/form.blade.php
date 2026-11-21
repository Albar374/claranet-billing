@extends('layouts.app')

@section('title', $bill->exists ? 'Edit Tagihan Vendor' : 'Tambah Tagihan Vendor')

@section('content')
@php $isEdit = $bill->exists; @endphp
<div class="max-w-2xl mx-auto space-y-6">

    <div>
        <a href="{{ $isEdit ? route('finance.bills.show', $bill) : route('finance.bills.index') }}" class="text-sm text-gray-400 hover:text-gray-600"><i class="fas fa-arrow-left"></i> Kembali</a>
        <h1 class="text-2xl font-bold text-gray-800 mt-1">{{ $isEdit ? 'Edit Tagihan ' . $bill->bill_number : 'Tambah Tagihan Vendor' }}</h1>
    </div>

    @if(session('error'))<div class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-700 text-sm">&#9888; {{ session('error') }}</div>@endif
    @if($errors->any())
    <div class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-700 text-sm">
        <ul class="list-disc list-inside">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
    </div>
    @endif

    <form method="POST" action="{{ $isEdit ? route('finance.bills.update', $bill) : route('finance.bills.store') }}"
          enctype="multipart/form-data" class="bg-white rounded-xl border border-gray-100 shadow-sm p-6 space-y-5">
        @csrf
        @if($isEdit) @method('PUT') @endif

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Nama Supplier / Vendor *</label>
                <input type="text" name="supplier_name" value="{{ old('supplier_name', $bill->supplier_name) }}" required maxlength="150"
                       class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm" placeholder="mis. PT Upstream Net">
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Kategori Pengeluaran</label>
                <select name="category_id" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                    <option value="">— tanpa kategori —</option>
                    @foreach($categories as $c)
                    <option value="{{ $c->id }}" @selected(old('category_id', $bill->category_id) == $c->id)>{{ $c->name }}</option>
                    @endforeach
                </select>
                <p class="text-[11px] text-gray-400 mt-1">Dipakai sebagai kategori transaksi pengeluaran saat dibayar.</p>
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Nominal Tagihan (Rp) *</label>
                <input type="number" step="0.01" min="0.01" name="amount" value="{{ old('amount', $bill->amount) }}" required class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                @if($isEdit && (float) $bill->paid_amount > 0)
                <p class="text-[11px] text-gray-400 mt-1">Sudah dibayar {{ format_currency($bill->paid_amount) }} — nominal tidak boleh lebih kecil.</p>
                @endif
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Tanggal Tagihan *</label>
                <input type="date" name="bill_date" value="{{ old('bill_date', optional($bill->bill_date)->format('Y-m-d')) }}" required class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Jatuh Tempo *</label>
                <input type="date" name="due_date" value="{{ old('due_date', optional($bill->due_date)->format('Y-m-d')) }}" required class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
            </div>
        </div>

        <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Keterangan</label>
            <textarea name="description" rows="3" maxlength="1000" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm" placeholder="mis. Tagihan bandwidth upstream November, No. invoice supplier INV-123">{{ old('description', $bill->description) }}</textarea>
        </div>

        <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Lampiran (jpg/png/pdf)</label>
            <input type="file" name="attachment" accept=".jpg,.jpeg,.png,.pdf" class="w-full text-sm">
            @if($isEdit && $bill->attachment)<a href="{{ asset('storage/'.$bill->attachment) }}" target="_blank" class="text-xs text-blue-600">Lihat lampiran saat ini</a>@endif
        </div>

        <div class="flex justify-end gap-2 pt-2">
            <a href="{{ $isEdit ? route('finance.bills.show', $bill) : route('finance.bills.index') }}" class="px-4 py-2 rounded-lg text-sm border border-gray-300 text-gray-600">Batal</a>
            <button type="submit" class="px-5 py-2 rounded-lg text-sm text-white" style="background:#1d4ed8">Simpan</button>
        </div>
    </form>
</div>

{{-- Dropdown kategori bisa dicari --}}
@include('partials.searchable-select')
@endsection
