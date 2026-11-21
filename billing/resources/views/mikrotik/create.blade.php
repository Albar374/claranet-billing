@extends('layouts.app')
@section('title', 'Tambah Mikrotik')
@section('breadcrumb')
<a href="{{ route('mikrotik.index') }}" class="text-gray-400 hover:text-gray-600">Mikrotik</a>
<span class="mx-2 text-gray-300">/</span>
<span class="text-gray-600">Tambah</span>
@endsection

@section('content')
<div class="max-w-2xl mx-auto space-y-5">

    <div>
        <h1 class="text-2xl font-bold text-gray-800">Tambah Perangkat Mikrotik</h1>
        <p class="text-gray-500 text-sm mt-1">Hubungkan router Mikrotik ke sistem</p>
    </div>

    <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-6">
        <form method="POST" action="{{ route('mikrotik.store') }}" class="space-y-5">
            @csrf

            <div class="grid grid-cols-2 gap-4">
                <div class="col-span-2">
                    <label class="block text-sm font-medium text-gray-700 mb-1.5">Nama Perangkat <span class="text-red-500">*</span></label>
                    <input type="text" name="name" value="{{ old('name') }}" required placeholder="cth: MK-Kantor-01"
                           class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 @error('name') border-red-500 @enderror">
                    @error('name')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1.5">IP Address / Host <span class="text-red-500">*</span></label>
                    <input type="text" name="host" value="{{ old('host') }}" required placeholder="192.168.1.1"
                           class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 @error('host') border-red-500 @enderror">
                    @error('host')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1.5">Port API <span class="text-red-500">*</span></label>
                    <input type="number" name="port" value="{{ old('port', 8728) }}" required
                           class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 @error('port') border-red-500 @enderror">
                    @error('port')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1.5">Port SSH</label>
                    <input type="number" name="ssh_port" value="{{ old('ssh_port', 22) }}" min="1" max="65535" placeholder="22"
                           class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 @error('ssh_port') border-red-500 @enderror">
                    <p class="mt-1 text-xs text-gray-500">Untuk fitur Terminal SSH (xterm.js). Default 22.</p>
                    @error('ssh_port')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1.5">Username <span class="text-red-500">*</span></label>
                    <input type="text" name="username" value="{{ old('username', 'admin') }}" required
                           class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 @error('username') border-red-500 @enderror">
                    @error('username')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1.5">Password <span class="text-red-500">*</span></label>
                    <input type="password" name="password" required
                           class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 @error('password') border-red-500 @enderror">
                    @error('password')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1.5">Reseller (Pemilik)</label>
                    <select name="reseller_id" class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                        <option value="">— Router Umum (Admin) —</option>
                        @foreach($resellers as $r)
                        <option value="{{ $r->id }}" {{ old('reseller_id', request('reseller_id')) == $r->id ? 'selected' : '' }}>{{ $r->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-span-2">
                    <label class="block text-sm font-medium text-gray-700 mb-1.5">Deskripsi</label>
                    <textarea name="description" rows="2"
                              class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">{{ old('description') }}</textarea>
                </div>
                <div class="col-span-2 flex items-center gap-2">
                    <input type="checkbox" name="is_active" id="is_active" value="1" {{ old('is_active', true) ? 'checked' : '' }}
                           class="w-4 h-4 text-blue-600 border-gray-300 rounded">
                    <label for="is_active" class="text-sm text-gray-700">Aktif</label>
                </div>
                <div class="col-span-2 flex items-start gap-2 bg-emerald-50 border border-emerald-200 rounded-xl p-3">
                    <input type="checkbox" name="use_radius" id="use_radius" value="1" {{ old('use_radius') ? 'checked' : '' }}
                           class="w-4 h-4 mt-0.5 text-emerald-600 border-gray-300 rounded">
                    <label for="use_radius" class="text-sm text-gray-700">
                        <span class="font-semibold text-emerald-700">Gunakan RADIUS</span>
                        <span class="block text-xs text-gray-500 mt-0.5">MikroTik ini autentikasi PPPoE lewat RADIUS. Billing tidak push ke MikroTik ini — cukup RADIUS + putus sesi via API NAS.</span>
                    </label>
                </div>
            </div>

            <div class="flex items-center justify-end gap-3 pt-2">
                <a href="{{ route('mikrotik.index') }}" class="px-4 py-2.5 bg-gray-100 text-gray-700 text-sm font-medium rounded-xl hover:bg-gray-200 transition-colors">Batal</a>
                <button type="submit" class="px-6 py-2.5 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700 transition-colors">
                    <i class="fas fa-save mr-1.5"></i> Simpan
                </button>
            </div>
        </form>
    </div>

</div>
@endsection
