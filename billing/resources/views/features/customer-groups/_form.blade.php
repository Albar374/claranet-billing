{{-- AKUN INDUK: field form buat/ubah. Butuh $group (null = baru). --}}
@php
    $inp = 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500';
    $v = fn (string $f, $d = '') => old($f, $group?->{$f} ?? $d);
    $mode = $v('billing_mode', 'consolidated');
    $notify = (bool) old('notify_members', $group ? $group->notify_members : true);
@endphp
<div class="grid grid-cols-1 md:grid-cols-2 gap-4">
    <div>
        <label class="block text-sm font-medium text-gray-700 mb-1">Nama akun induk <span class="text-red-500">*</span></label>
        <input type="text" name="name" value="{{ $v('name') }}" required maxlength="150" class="{{ $inp }}" placeholder="mis. Kos Melati / PT Contoh">
    </div>
    <div>
        <label class="block text-sm font-medium text-gray-700 mb-1">NPWP (opsional)</label>
        <input type="text" name="npwp" value="{{ $v('npwp') }}" maxlength="30" class="{{ $inp }}">
    </div>
    <div>
        <label class="block text-sm font-medium text-gray-700 mb-1">Nama PIC</label>
        <input type="text" name="pic_name" value="{{ $v('pic_name') }}" maxlength="150" class="{{ $inp }}">
    </div>
    <div>
        <label class="block text-sm font-medium text-gray-700 mb-1">WhatsApp PIC</label>
        <input type="text" name="pic_phone" value="{{ $v('pic_phone') }}" maxlength="30" class="{{ $inp }}" placeholder="08xxxxxxxxxx">
    </div>
    <div>
        <label class="block text-sm font-medium text-gray-700 mb-1">Email PIC</label>
        <input type="email" name="pic_email" value="{{ $v('pic_email') }}" maxlength="150" class="{{ $inp }}">
    </div>
    <div>
        <label class="block text-sm font-medium text-gray-700 mb-1">Mode tagihan</label>
        <select name="billing_mode" class="{{ $inp }} bg-white">
            <option value="consolidated" @selected($mode === 'consolidated')>Tagihan gabungan ke PIC</option>
            <option value="separate" @selected($mode === 'separate')>Tagihan terpisah per layanan</option>
        </select>
    </div>
    <div class="md:col-span-2">
        <label class="block text-sm font-medium text-gray-700 mb-1">Alamat</label>
        <textarea name="address" rows="2" maxlength="1000" class="{{ $inp }}">{{ $v('address') }}</textarea>
    </div>
    <div class="md:col-span-2">
        <label class="block text-sm font-medium text-gray-700 mb-1">Catatan</label>
        <textarea name="notes" rows="2" maxlength="1000" class="{{ $inp }}">{{ $v('notes') }}</textarea>
    </div>
    <div class="md:col-span-2">
        <input type="hidden" name="notify_members" value="0">
        <label class="inline-flex items-start gap-2 text-sm text-gray-700">
            <input type="checkbox" name="notify_members" value="1" @checked($notify) class="rounded mt-0.5">
            <span>Tetap kirim WA invoice ke masing-masing pelanggan anggota
                <span class="block text-xs text-gray-400">Bila tidak dicentang dan mode = tagihan gabungan, WA invoice per layanan tidak dikirim (cukup tagihan gabungan ke PIC).</span>
            </span>
        </label>
    </div>
</div>
