@extends('layouts.app')
@section('title', $contract->exists ? 'Edit Kontrak Investor' : 'Kontrak Investor Baru')
@section('breadcrumb')
<a href="{{ route('investor.index') }}" class="text-gray-400 hover:text-gray-600"><i class="fas fa-handshake-angle mr-1"></i> Bagi Hasil Investor</a>
<span class="text-gray-300 mx-1">/</span>
<span class="text-gray-600">{{ $contract->exists ? 'Edit Kontrak' : 'Kontrak Baru' }}</span>
@endsection

@use('App\Support\Features\Investor\InvestorService')
@use('App\Support\Features\Investor\InvestorContract')
@section('content')
@php
    $inp = 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500';
    $oldScopes = old('scopes', $selected);
@endphp
<div class="max-w-3xl">
    <form method="POST" action="{{ $contract->exists ? route('investor.contracts.update', $contract->id) : route('investor.contracts.store') }}"
          class="bg-white rounded-xl border border-gray-100 shadow-sm p-5 space-y-4">
        @csrf
        @if($contract->exists) @method('PUT') @endif
        <h1 class="text-lg font-bold text-gray-800">{{ $contract->exists ? 'Edit Kontrak Investasi' : 'Kontrak Investasi Baru' }}</h1>

        @if($errors->any())
        <div class="px-4 py-2.5 bg-red-50 border border-red-200 text-red-700 text-sm rounded-xl">
            <ul class="list-disc ml-4">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
        </div>
        @endif

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Investor <span class="text-red-500">*</span></label>
                <select name="investor_id" required class="{{ $inp }} bg-white">
                    <option value="">— pilih investor —</option>
                    @foreach($investors as $i)
                    <option value="{{ $i->id }}" @selected((int) old('investor_id', $contract->investor_id) === $i->id)>{{ $i->name }}{{ $i->is_active ? '' : ' (nonaktif)' }}</option>
                    @endforeach
                </select>
                @if($investors->isEmpty())<p class="text-xs text-yellow-700 mt-1">Tambahkan investor terlebih dahulu.</p>@endif
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Nama Kontrak <span class="text-red-500">*</span></label>
                <input type="text" name="name" value="{{ old('name', $contract->name) }}" required maxlength="150" placeholder="mis. ODP Perumahan Blok A" class="{{ $inp }}">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Modal (Rp) <span class="text-red-500">*</span></label>
                <input type="number" name="capital_amount" value="{{ old('capital_amount', (float) $contract->capital_amount) }}" min="0" step="1" required class="{{ $inp }}">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Bagi Hasil (% pendapatan) <span class="text-red-500">*</span></label>
                <input type="number" name="share_percent" value="{{ old('share_percent', (float) $contract->share_percent) }}" min="0" max="100" step="0.01" required class="{{ $inp }}">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Tanggal Mulai <span class="text-red-500">*</span></label>
                <input type="date" name="start_date" value="{{ old('start_date', $contract->start_date?->toDateString()) }}" required class="{{ $inp }}">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Tanggal Berakhir (opsional)</label>
                <input type="date" name="end_date" value="{{ old('end_date', $contract->end_date?->toDateString()) }}" class="{{ $inp }}">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Dasar Perhitungan</label>
                <select name="basis" class="{{ $inp }} bg-white">
                    @foreach(InvestorContract::BASIS as $k => $v)<option value="{{ $k }}" @selected(old('basis', $contract->basis) === $k)>{{ $v }}</option>@endforeach
                </select>
                <p class="text-xs text-gray-400 mt-1">Pembayaran diterima = uang masuk di bulan tsb · Tagihan terbit = invoice periode bulan tsb.</p>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Status</label>
                <select name="status" class="{{ $inp }} bg-white">
                    @foreach(InvestorContract::STATUSES as $k => $v)<option value="{{ $k }}" @selected(old('status', $contract->status) === $k)>{{ $v }}</option>@endforeach
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Potongan Biaya Tetap / Bulan (Rp)</label>
                <input type="number" name="monthly_cost" value="{{ old('monthly_cost', (float) $contract->monthly_cost) }}" min="0" step="1" class="{{ $inp }}">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Keterangan Potongan</label>
                <input type="text" name="cost_note" value="{{ old('cost_note', $contract->cost_note) }}" maxlength="150" placeholder="mis. listrik & sewa tiang" class="{{ $inp }}">
            </div>
        </div>

        <div class="space-y-2">
            <label class="flex items-center gap-2 text-sm"><input type="hidden" name="exclude_tax" value="0"><input type="checkbox" name="exclude_tax" value="1" @checked(old('exclude_tax', $contract->exclude_tax ?? true)) class="rounded"> Hitung tanpa PPN (PPN pelanggan kena pajak dikeluarkan dari dasar)</label>
            <label class="flex items-center gap-2 text-sm"><input type="hidden" name="stop_at_payback" value="0"><input type="checkbox" name="stop_at_payback" value="1" @checked(old('stop_at_payback', $contract->stop_at_payback)) class="rounded"> Berhenti saat balik modal (total dibayar ≥ modal → kontrak selesai, laporan terakhir dibatasi sisa modal)</label>
        </div>

        <div>
            <h2 class="text-sm font-semibold text-gray-800 mb-1">Cakupan Area <span class="text-red-500">*</span></h2>
            <p class="text-xs text-gray-400 mb-2">Pilih satu atau lebih (Ctrl/Cmd + klik). ODC mencakup semua ODP-nya; POP mencakup OLT/ODC/ODP di bawahnya. Pelanggan dihitung menurut lokasinya saat laporan dibuat.</p>
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
                @foreach(InvestorService::SCOPE_TYPES as $type => $label)
                @if(!empty($scopeOptions[$type]))
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">{{ $label }}</label>
                    <select name="scopes[{{ $type }}][]" multiple size="6" class="{{ $inp }} bg-white">
                        @foreach($scopeOptions[$type] as $id => $name)
                        <option value="{{ $id }}" @selected(in_array((int) $id, array_map('intval', (array) ($oldScopes[$type] ?? [])), true))>{{ $name }}</option>
                        @endforeach
                    </select>
                </div>
                @endif
                @endforeach
            </div>
        </div>

        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Catatan</label>
            <textarea name="notes" rows="3" maxlength="2000" class="{{ $inp }}">{{ old('notes', $contract->notes) }}</textarea>
        </div>

        <div class="flex items-center gap-2 pt-2">
            <button type="submit" class="px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700"><i class="fas fa-save mr-1"></i> Simpan</button>
            <a href="{{ $contract->exists ? route('investor.contracts.show', $contract->id) : route('investor.index') }}" class="px-4 py-2 text-sm text-gray-600 hover:text-gray-800">Batal</a>
        </div>
    </form>
</div>
@endsection
