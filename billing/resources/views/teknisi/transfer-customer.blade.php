@extends('layouts.staff-portal', ['portal' => 'teknisi'])
@section('title', 'Serahkan ke Pelanggan')
@section('header', 'Serahkan Barang ke Pelanggan')

@section('content')
<form method="POST" action="{{ route('teknisi.transfer-customer.store', $item->id) }}" class="bg-white rounded-xl border border-slate-200 p-5 max-w-xl">
    @csrf

    <div class="mb-4 p-3 rounded-lg bg-slate-50 border border-slate-100 text-sm">
        <div><span class="text-slate-500">Barang:</span> <b>{{ $item->name }}</b> ({{ $item->code }})</div>
        <div><span class="text-slate-500">Stok Anda:</span> <b>{{ $holding->qty }} {{ $item->unit }}</b></div>
    </div>

    <div class="mb-4">
        <label class="block text-sm font-medium mb-1">Pelanggan</label>
        <select name="customer_id" class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm" required>
            <option value="">— Pilih Pelanggan —</option>
            @foreach ($customers as $c)
                <option value="{{ $c->id }}">{{ $c->name }} ({{ $c->customer_id }})</option>
            @endforeach
        </select>
    </div>

    <div class="mb-4">
        <label class="block text-sm font-medium mb-1">Jumlah</label>
        <input type="number" name="qty" min="1" max="{{ $holding->qty }}" value="1"
               class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm" required>
    </div>

    <div class="mb-4">
        <label class="block text-sm font-medium mb-1">Catatan</label>
        <textarea name="notes" rows="2" class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm"></textarea>
    </div>

    <div class="flex justify-end gap-2">
        <a href="{{ route('teknisi.my-items') }}" class="px-4 py-2 rounded-lg border border-slate-300 text-sm">Batal</a>
        <button class="px-4 py-2 rounded-lg bg-emerald-600 text-white text-sm">Serahkan</button>
    </div>
</form>
@endsection
