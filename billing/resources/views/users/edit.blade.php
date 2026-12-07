@extends('layouts.app')
@section('title', 'Edit User')
@section('breadcrumb')
<a href="{{ route('users.index') }}" class="text-gray-400 hover:text-gray-600">User</a>
<span class="mx-2 text-gray-300">/</span>
<span class="text-gray-600">Edit</span>
@endsection

@section('content')
<div class="max-w-2xl mx-auto space-y-5">

    <div>
        <h1 class="text-2xl font-bold text-gray-800">Edit User</h1>
        <p class="text-gray-500 text-sm mt-1">{{ $user->name }}</p>
    </div>

    <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-6">
        <form method="POST" action="{{ route('users.update', $user) }}" class="space-y-5">
            @csrf
            @method('PUT')

            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1.5">Nama Lengkap <span class="text-red-500">*</span></label>
                    <input type="text" name="name" value="{{ old('name', $user->name) }}" required
                           class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 @error('name') border-red-500 @enderror">
                    @error('name')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1.5">Username <span class="text-red-500">*</span></label>
                    <input type="text" name="username" value="{{ old('username', $user->username) }}" required autocomplete="off"
                           class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-500 @error('username') border-red-500 @enderror">
                    @error('username')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                </div>
            </div>

            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1.5">Email <span class="text-red-500">*</span></label>
                    <input type="email" name="email" value="{{ old('email', $user->email) }}" required
                           class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 @error('email') border-red-500 @enderror">
                    @error('email')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                </div>
                <div></div>
            </div>

            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1.5">No. HP</label>
                    <input type="text" name="phone" value="{{ old('phone', $user->phone) }}"
                           class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1.5">Role <span class="text-red-500">*</span></label>
                    <select name="role" required class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                        @foreach($roles as $role)
                        <option value="{{ $role->name }}" {{ $user->hasRole($role->name) ? 'selected' : '' }}>
                            {{ \App\Models\User::isDeveloperRoleName($role->name) ? \App\Models\User::DEVELOPER_ROLE : ucfirst($role->name) }}
                        </option>
                        @endforeach
                    </select>
                </div>
                {{-- Vendor: hanya relevan utk teknisi. Dicentang → user masuk daftar Vendor. --}}
                <div id="vendor-wrap" class="md:col-span-2 {{ $user->hasRole('teknisi') ? '' : 'hidden' }}">
                    <label class="flex items-start gap-2.5 px-3 py-2.5 border border-gray-200 rounded-xl cursor-pointer hover:bg-gray-50">
                        <input type="checkbox" name="is_vendor" value="1" {{ old('is_vendor', $isVendor ?? false) ? 'checked' : '' }} class="mt-0.5 w-4 h-4 rounded border-gray-300 text-blue-600">
                        <span>
                            <span class="block text-sm font-medium text-gray-700"><i class="fas fa-screwdriver-wrench text-blue-500 mr-1"></i> Vendor</span>
                            <span class="block text-xs text-gray-400">Teknisi ini juga jadi Vendor (bagi hasil dari invoice lunas pelanggannya). Portal tetap teknisi + menu Vendor.</span>
                        </span>
                    </label>
                </div>
            </div>

            @if (auth()->user()->isDeveloper())
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1.5">Perusahaan</label>
                <select name="company_id" class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                    <option value="">-- Shared (semua perusahaan) --</option>
                    <option value="1" {{ old('company_id', $user->company_id) == '1' ? 'selected' : '' }}>Pandawa NET</option>
                    <option value="2" {{ old('company_id', $user->company_id) == '2' ? 'selected' : '' }}>PT. Pandawa Global Telematika</option>
                </select>
                <p class="mt-1 text-xs text-gray-400">Shared = staff lintas perusahaan (teknisi/gudang/sales). Admin diset ke perusahaan tertentu.</p>
            </div>
            <div>
                <label class="flex items-start gap-2.5 cursor-pointer">
                    <input type="checkbox" name="can_switch_company" value="1" @checked(old('can_switch_company', $user->can_switch_company))
                           class="mt-0.5 h-4 w-4 rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                    <span class="text-sm text-gray-700">
                        Boleh berpindah perusahaan (A/B)
                        <span class="block text-xs text-gray-400">Tampilkan tombol switch A/B di navbar. Hanya berlaku utk user dashboard admin (bukan portal teknisi/gudang).</span>
                    </span>
                </label>
            </div>
            @endif

            <div class="border-t border-gray-100 pt-4">
                <p class="text-sm font-medium text-gray-700 mb-3">Ubah Password <span class="text-gray-400 font-normal">(kosongkan jika tidak ingin mengubah)</span></p>
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <input type="password" name="password" placeholder="Password baru"
                               class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 @error('password') border-red-500 @enderror">
                        @error('password')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <input type="password" name="password_confirmation" placeholder="Konfirmasi password"
                               class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                </div>
            </div>

            <div class="flex items-center justify-end gap-3 pt-2">
                <a href="{{ route('users.index') }}" class="px-4 py-2.5 bg-gray-100 text-gray-700 text-sm font-medium rounded-xl hover:bg-gray-200 transition-colors">Batal</a>
                <button type="submit" class="px-6 py-2.5 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700 transition-colors">
                    <i class="fas fa-save mr-1.5"></i> Simpan Perubahan
                </button>
            </div>
        </form>
    </div>

    @include('features.branch._user_branches', ['user' => $user]) {{-- MULTI CABANG --}}

</div>
<script>
(function () {
    const sel = document.querySelector('select[name="role"]');
    const wrap = document.getElementById('vendor-wrap');
    if (!sel || !wrap) return;
    const sync = () => {
        const on = (sel.value || '').toLowerCase() === 'teknisi';
        wrap.classList.toggle('hidden', !on);
        if (!on) { const cb = wrap.querySelector('input[name="is_vendor"]'); if (cb) cb.checked = false; }
    };
    sel.addEventListener('change', sync);
    sync();
})();
</script>
@endsection
