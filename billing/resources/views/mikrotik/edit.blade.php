@extends('layouts.app')
@section('title', 'Edit Mikrotik')
@section('breadcrumb')
<a href="{{ route('mikrotik.index') }}" class="text-gray-400 hover:text-gray-600">Mikrotik</a>
<span class="mx-2 text-gray-300">/</span>
<span class="text-gray-600">Edit</span>
@endsection

@section('content')
<div class="max-w-2xl mx-auto space-y-5">

    <div>
        <h1 class="text-2xl font-bold text-gray-800">Edit Perangkat Mikrotik</h1>
        <p class="text-gray-500 text-sm mt-1">{{ $mikrotik->name }}</p>
    </div>

    <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-6">
        <form method="POST" action="{{ route('mikrotik.update', $mikrotik) }}" class="space-y-5">
            @csrf
            @method('PUT')

            <div class="grid grid-cols-2 gap-4">
                <div class="col-span-2">
                    <label class="block text-sm font-medium text-gray-700 mb-1.5">Nama Perangkat <span class="text-red-500">*</span></label>
                    <input type="text" name="name" value="{{ old('name', $mikrotik->name) }}" required
                           class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1.5">IP Address / Host <span class="text-red-500">*</span></label>
                    <input type="text" name="host" value="{{ old('host', $mikrotik->host) }}" required
                           class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1.5">Port API <span class="text-red-500">*</span></label>
                    <input type="number" name="port" value="{{ old('port', $mikrotik->port) }}" required
                           class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1.5">Port SSH</label>
                    <input type="number" name="ssh_port" value="{{ old('ssh_port', $mikrotik->ssh_port ?? 22) }}" min="1" max="65535" placeholder="22"
                           class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                    <p class="mt-1 text-xs text-gray-500">Untuk fitur Terminal SSH (xterm.js). Default 22.</p>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1.5">Username <span class="text-red-500">*</span></label>
                    <input type="text" name="username" value="{{ old('username', $mikrotik->username) }}" required
                           class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1.5">Password <small class="text-gray-400">(kosong = tidak berubah)</small></label>
                    <input type="password" name="password"
                           class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1.5">Reseller (Pemilik)</label>
                    <select name="reseller_id" class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                        <option value="">— Router Umum (Admin) —</option>
                        @foreach($resellers as $r)
                        <option value="{{ $r->id }}" {{ old('reseller_id', $mikrotik->reseller_id) == $r->id ? 'selected' : '' }}>{{ $r->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-span-2">
                    <label class="block text-sm font-medium text-gray-700 mb-1.5">Deskripsi</label>
                    <textarea name="description" rows="2"
                              class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">{{ old('description', $mikrotik->description) }}</textarea>
                </div>
                <div class="col-span-2 flex items-center gap-2">
                    <input type="checkbox" name="is_active" id="is_active" value="1" {{ old('is_active', $mikrotik->is_active) ? 'checked' : '' }}
                           class="w-4 h-4 text-blue-600 border-gray-300 rounded">
                    <label for="is_active" class="text-sm text-gray-700">Aktif</label>
                </div>
                <div class="col-span-2 flex items-start gap-2 bg-emerald-50 border border-emerald-200 rounded-xl p-3">
                    <input type="checkbox" name="use_radius" id="use_radius" value="1" {{ old('use_radius', $mikrotik->use_radius) ? 'checked' : '' }}
                           class="w-4 h-4 mt-0.5 text-emerald-600 border-gray-300 rounded">
                    <label for="use_radius" class="text-sm text-gray-700">
                        <span class="font-semibold text-emerald-700">Gunakan RADIUS</span>
                        <span class="block text-xs text-gray-500 mt-0.5">MikroTik ini autentikasi PPPoE lewat RADIUS. Billing TIDAK push secret/profile ke MikroTik ini — cukup sinkron RADIUS, dan putus sesi memakai login API dari tabel NAS RADIUS (IP MikroTik ini harus terdaftar sebagai NAS + API user/pass terisi).</span>
                    </label>
                </div>
            </div>

            <div class="flex items-center justify-end gap-3 pt-2">
                <a href="{{ route('mikrotik.index') }}" class="px-4 py-2.5 bg-gray-100 text-gray-700 text-sm font-medium rounded-xl hover:bg-gray-200 transition-colors">Batal</a>
                <button type="submit" class="px-6 py-2.5 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700 transition-colors">
                    <i class="fas fa-save mr-1.5"></i> Simpan Perubahan
                </button>
            </div>
        </form>
    </div>

</div>
@endsection
