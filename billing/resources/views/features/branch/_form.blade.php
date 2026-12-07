{{-- Form tambah / ubah cabang. Variabel: $branch (null = baru), $staff, $inp --}}
@php
    $isNew = !$branch;
    $banks = old('bank_accounts', $branch?->bank_accounts ?: []);
    $banks = array_values(array_filter((array) $banks, 'is_array'));
    if (!$banks) $banks = [['bank' => '', 'number' => '', 'holder' => '']];
    $logoUrl = $branch ? \App\Support\Features\Branch\BranchAdmin::logoUrl($branch->logo_path) : null;
@endphp
<form method="POST" enctype="multipart/form-data"
      action="{{ $isNew ? route('branches.store') : route('branches.update', $branch->id) }}"
      x-data="{ banks: @js($banks) }" class="space-y-4">
    @csrf
    @unless($isNew) @method('PUT') @endunless
    <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
        <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Kode <span class="text-red-500">*</span></label>
            <input type="text" name="code" value="{{ $isNew ? old('code') : $branch->code }}" required maxlength="30" placeholder="mis. CBG-UTARA" class="{{ $inp }} uppercase">
        </div>
        <div class="md:col-span-2">
            <label class="block text-xs font-medium text-gray-600 mb-1">Nama Cabang <span class="text-red-500">*</span></label>
            <input type="text" name="name" value="{{ $isNew ? old('name') : $branch->name }}" required maxlength="120" class="{{ $inp }}">
        </div>
        <div class="md:col-span-3">
            <label class="block text-xs font-medium text-gray-600 mb-1">Alamat</label>
            <input type="text" name="address" value="{{ $isNew ? old('address') : $branch->address }}" maxlength="255" class="{{ $inp }}">
        </div>
        <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Telepon</label>
            <input type="text" name="phone" value="{{ $isNew ? old('phone') : $branch->phone }}" maxlength="30" class="{{ $inp }}">
        </div>
        <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">WhatsApp</label>
            <input type="text" name="whatsapp" value="{{ $isNew ? old('whatsapp') : $branch->whatsapp }}" maxlength="30" placeholder="08xx / 628xx" class="{{ $inp }}">
        </div>
        <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Email</label>
            <input type="email" name="email" value="{{ $isNew ? old('email') : $branch->email }}" maxlength="120" class="{{ $inp }}">
        </div>
        <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Kepala Cabang</label>
            <select name="head_user_id" class="{{ $inp }} bg-white">
                <option value="">— Tidak ada —</option>
                @foreach($staff as $s)
                <option value="{{ $s->id }}" @selected((int) ($isNew ? old('head_user_id') : $branch->head_user_id) === (int) $s->id)>{{ $s->name }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Logo (PNG/JPG/WEBP, maks 1 MB)</label>
            <input type="file" name="logo" accept="image/png,image/jpeg,image/webp" class="block w-full text-xs text-gray-600 file:mr-2 file:px-3 file:py-1.5 file:rounded-lg file:border-0 file:bg-gray-100 file:text-gray-700">
            @if($logoUrl)
            <div class="flex items-center gap-2 mt-2">
                <img src="{{ $logoUrl }}" alt="Logo {{ $branch->name }}" class="h-8 w-auto rounded border border-gray-200 bg-white">
                <label class="inline-flex items-center gap-1 text-xs text-gray-600"><input type="checkbox" name="remove_logo" value="1" class="rounded border-gray-300"> Hapus logo</label>
            </div>
            @endif
        </div>
        <div class="flex items-end">
            <label class="inline-flex items-center gap-2 text-sm text-gray-700">
                <input type="hidden" name="is_active" value="0">
                <input type="checkbox" name="is_active" value="1" @checked($isNew ? old('is_active', true) : $branch->is_active) class="rounded border-gray-300 text-blue-600">
                Cabang aktif
            </label>
        </div>
    </div>

    <div>
        <div class="flex items-center justify-between mb-1">
            <label class="block text-xs font-medium text-gray-600">Rekening Bank (tampil di tagihan bila identitas cabang aktif)</label>
            <button type="button" x-show="banks.length < {{ \App\Support\Features\Branch\BranchAdmin::MAX_BANK_ACCOUNTS }}" @click="banks.push({bank:'', number:'', holder:''})"
                    class="text-xs text-blue-600 hover:underline"><i class="fas fa-plus mr-1"></i>Tambah rekening</button>
        </div>
        <template x-for="(b, i) in banks" :key="i">
            <div class="grid grid-cols-12 gap-2 mb-2">
                <input type="text" :name="`bank_accounts[${i}][bank]`" x-model="b.bank" placeholder="Bank (mis. BCA)" maxlength="60" class="{{ $inp }} col-span-3">
                <input type="text" :name="`bank_accounts[${i}][number]`" x-model="b.number" placeholder="No. rekening" maxlength="60" class="{{ $inp }} col-span-4">
                <input type="text" :name="`bank_accounts[${i}][holder]`" x-model="b.holder" placeholder="Atas nama" maxlength="120" class="{{ $inp }} col-span-4">
                <button type="button" @click="banks.splice(i, 1)" class="col-span-1 text-red-500 hover:text-red-700" title="Hapus baris"><i class="fas fa-trash"></i></button>
            </div>
        </template>
    </div>

    <div>
        <label class="block text-xs font-medium text-gray-600 mb-1">Catatan di Tagihan</label>
        <textarea name="invoice_note" rows="2" maxlength="1000" class="{{ $inp }}" placeholder="mis. Pembayaran di loket cabang buka 08.00–16.00">{{ $isNew ? old('invoice_note') : $branch->invoice_note }}</textarea>
    </div>

    <div class="flex justify-end">
        <button type="submit" class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-lg hover:bg-blue-700">
            <i class="fas fa-save"></i> {{ $isNew ? 'Tambah Cabang' : 'Simpan Perubahan' }}
        </button>
    </div>
</form>
