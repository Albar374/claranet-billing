@extends('layouts.app')
@section('title', $lease->exists ? 'Ubah Kontrak Sewa' : 'Kontrak Sewa Baru')
@section('breadcrumb')
<a href="{{ route('poles.leases') }}" class="text-gray-400 hover:text-gray-600"><i class="fas fa-file-contract mr-1"></i> Sewa Tiang</a>
<span class="text-gray-300 mx-1">/</span><span class="text-gray-600">{{ $lease->exists ? 'Ubah' : 'Baru' }}</span>
@endsection

@use('App\Support\Features\Poles\Poles')
@section('content')
@php
    $inp = 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500';
    $v = fn ($k) => old($k, $lease->{$k});
    $d = fn ($k) => old($k, $lease->{$k} instanceof \Carbon\CarbonInterface ? $lease->{$k}->format('Y-m-d') : $lease->{$k});
    $sel = array_map('intval', (array) old('pole_ids', $selected));
@endphp
<div class="max-w-4xl space-y-5">
    <div>
        <h1 class="text-2xl font-bold text-gray-800">{{ $lease->exists ? 'Ubah Kontrak Sewa' : 'Kontrak Sewa Baru' }}</h1>
        <p class="text-gray-500 text-sm mt-1">Pilih daftar tiang yang disewa, atau cukup isi jumlah tiang bila daftar belum lengkap. Bila daftar tiang dipilih, jumlah tagihan memakai jumlah tiang di daftar.</p>
    </div>

    @include('features.poles.admin._flash')

    <form method="POST" action="{{ $lease->exists ? route('poles.leases.update', $lease->id) : route('poles.leases.store') }}" class="bg-white rounded-xl border border-gray-100 shadow-sm p-5 space-y-4">
        @csrf
        @if($lease->exists) @method('PUT') @endif
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div class="md:col-span-2">
                <label class="block text-sm font-medium text-gray-700 mb-1">Nama Kontrak <span class="text-red-500">*</span></label>
                <input type="text" name="name" value="{{ $v('name') }}" required maxlength="150" class="{{ $inp }}" placeholder="mis. Sewa Tiang PLN Kecamatan Utara">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Jenis Pemilik <span class="text-red-500">*</span></label>
                <select name="lessor_type" class="{{ $inp }} bg-white">
                    @foreach(Poles::OWNER_TYPES as $k => $lbl)<option value="{{ $k }}" @selected($v('lessor_type') === $k)>{{ $lbl }}</option>@endforeach
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Nama Pihak yang Menyewakan <span class="text-red-500">*</span></label>
                <input type="text" name="lessor_name" value="{{ $v('lessor_name') }}" required maxlength="150" class="{{ $inp }}">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Kontak</label>
                <input type="text" name="lessor_contact" value="{{ $v('lessor_contact') }}" maxlength="150" class="{{ $inp }}" placeholder="Nama / telepon">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Nomor Kontrak</label>
                <input type="text" name="contract_number" value="{{ $v('contract_number') }}" maxlength="100" class="{{ $inp }}">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Harga per Tiang per Periode (Rp) <span class="text-red-500">*</span></label>
                <input type="number" name="price_per_pole" value="{{ $v('price_per_pole') }}" min="0" step="any" required class="{{ $inp }}">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Periode Tagihan <span class="text-red-500">*</span></label>
                <select name="billing_period" class="{{ $inp }} bg-white">
                    @foreach(Poles::PERIODS as $k => $lbl)<option value="{{ $k }}" @selected($v('billing_period') === $k)>{{ $lbl }}</option>@endforeach
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Jumlah Tiang <span class="text-xs text-gray-400">(dipakai bila daftar tiang kosong)</span></label>
                <input type="number" name="pole_count" value="{{ $v('pole_count') }}" min="0" class="{{ $inp }}">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Status</label>
                <select name="status" class="{{ $inp }} bg-white">
                    @foreach(Poles::LEASE_STATUSES as $k => $lbl)<option value="{{ $k }}" @selected($v('status') === $k)>{{ $lbl }}</option>@endforeach
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Mulai Kontrak <span class="text-red-500">*</span></label>
                <input type="date" name="start_date" value="{{ $d('start_date') }}" required class="{{ $inp }}">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Akhir Kontrak</label>
                <input type="date" name="end_date" value="{{ $d('end_date') }}" class="{{ $inp }}">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Jatuh Tempo Berikutnya</label>
                <input type="date" name="next_due_date" value="{{ $d('next_due_date') }}" class="{{ $inp }}">
                <p class="text-xs text-gray-500 mt-1">Kosong = sama dengan tanggal mulai. Maju otomatis tiap pembayaran dicatat.</p>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Akun Kas Default (opsional)</label>
                <select name="finance_account_id" class="{{ $inp }} bg-white">
                    <option value="">— Tidak dicatat ke Transaksi Kas —</option>
                    @foreach($accounts as $a)<option value="{{ $a->id }}" @selected((string) $v('finance_account_id') === (string) $a->id)>{{ $a->name }}</option>@endforeach
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Kategori Pengeluaran Default</label>
                <select name="finance_category_id" class="{{ $inp }} bg-white">
                    <option value="">—</option>
                    @foreach($categories as $c)<option value="{{ $c->id }}" @selected((string) $v('finance_category_id') === (string) $c->id)>{{ $c->name }}</option>@endforeach
                </select>
            </div>
            <div class="md:col-span-2">
                <label class="block text-sm font-medium text-gray-700 mb-1">Daftar Tiang yang Disewa ({{ count($poleOpts) }} tiang tersedia)</label>
                <input type="text" id="lease-pole-filter" placeholder="Saring daftar..." class="{{ $inp }} mb-2">
                <select name="pole_ids[]" id="lease-poles" multiple size="10" class="{{ $inp }} bg-white">
                    @foreach($poleOpts as $id => $label)<option value="{{ $id }}" @selected(in_array((int) $id, $sel, true))>{{ $label }}</option>@endforeach
                </select>
                <p class="text-xs text-gray-500 mt-1">Tahan Ctrl / Cmd untuk memilih beberapa. Terpilih: <span id="lease-pole-count">{{ count($sel) }}</span>.</p>
            </div>
            <div class="md:col-span-2">
                <label class="block text-sm font-medium text-gray-700 mb-1">Catatan</label>
                <textarea name="notes" rows="2" maxlength="2000" class="{{ $inp }}">{{ $v('notes') }}</textarea>
            </div>
        </div>
        <div class="flex gap-2">
            <button type="submit" class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700"><i class="fas fa-floppy-disk"></i> Simpan</button>
            <a href="{{ $lease->exists ? route('poles.leases.show', $lease->id) : route('poles.leases') }}" class="px-4 py-2 text-sm text-gray-600 hover:bg-gray-100 rounded-xl">Batal</a>
        </div>
    </form>
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const sel = document.getElementById('lease-poles'), f = document.getElementById('lease-pole-filter'), cnt = document.getElementById('lease-pole-count');
    if (!sel) return;
    f.addEventListener('input', () => {
        const q = f.value.toLowerCase();
        Array.from(sel.options).forEach(o => { o.hidden = q !== '' && !o.text.toLowerCase().includes(q) && !o.selected; });
    });
    sel.addEventListener('change', () => { cnt.textContent = sel.selectedOptions.length; });
});
</script>
@endpush
