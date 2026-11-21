@extends('layouts.app')
@section('title', 'Edit OLT')
@section('breadcrumb')
<a href="{{ route('olt.index') }}" class="text-gray-400 hover:text-gray-600">OLT</a>
<span class="mx-2 text-gray-300">/</span>
<span class="text-gray-600">Edit</span>
@endsection

@section('content')
<div class="max-w-2xl mx-auto space-y-5">

    <div>
        <h1 class="text-2xl font-bold text-gray-800">Edit Perangkat OLT</h1>
        <p class="text-gray-500 text-sm mt-1">{{ $device->name }}</p>
    </div>

    <form method="POST" action="{{ route('olt.update', $device) }}" class="space-y-5"
          x-data="{
            connType: '{{ old('connection_type', $device->connection_type ?? 'telnet') }}',
            deviceType: '{{ old('device_type', $device->device_type ?? 'olt') }}',
            brand: '{{ old('brand', $device->brand ?? '') }}',
            syncBrand() {
                this.brand = this.deviceType === 'olt' ? 'ZTE' : 'HSGQ';
                if (this.deviceType !== 'olt') this.connType = 'telnet';
            },
            init() { if (!this.brand) this.syncBrand(); }
          }">
        @csrf
        @method('PUT')

        {{-- Info Umum --}}
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-6 space-y-4">
            <h3 class="text-sm font-semibold text-gray-700 uppercase tracking-wide">Informasi Umum</h3>

            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1.5">Nama Perangkat <span class="text-red-500">*</span></label>
                <input type="text" name="name" value="{{ old('name', $device->name) }}" required
                       class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 @error('name') border-red-500 @enderror">
                @error('name')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
            </div>

            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1.5">Jenis <span class="text-red-500">*</span></label>
                    <select name="device_type" x-model="deviceType" @change="syncBrand()"
                            class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                        <option value="olt"     {{ old('device_type', $device->device_type) === 'olt'     ? 'selected' : '' }}>GPON</option>
                        <option value="lainnya" {{ old('device_type', $device->device_type) === 'lainnya' ? 'selected' : '' }}>EPON / Lainnya</option>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1.5">IP Address</label>
                    <input type="text" name="host" value="{{ old('host', $device->host) }}" placeholder="192.168.1.1"
                           class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
            </div>

            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1.5">Brand <span class="text-red-500">*</span></label>
                    <select name="brand" x-model="brand" required
                            class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                        <option value="ZTE"  x-show="deviceType === 'olt'">ZTE</option>
                        <option value="HSGQ" x-show="deviceType !== 'olt'">HSGQ</option>
                    </select>
                    <p class="text-xs text-gray-400 mt-1">
                        <span x-show="deviceType === 'olt'">GPON → ZTE</span>
                        <span x-show="deviceType !== 'olt'">EPON → HSGQ (hanya Telnet)</span>
                    </p>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1.5">Model <span class="text-red-500">*</span></label>
                    <input type="text" name="model" value="{{ old('model', $device->model) }}" required
                           class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
            </div>

            {{-- Koneksi utama — hanya untuk GPON --}}
            <div x-show="deviceType === 'olt'">
                <label class="block text-sm font-medium text-gray-700 mb-1.5">Koneksi Utama</label>
                <div class="flex gap-3">
                    <label class="flex-1 flex items-center gap-3 p-3 rounded-xl border cursor-pointer transition-colors"
                           :class="connType === 'telnet' ? 'border-blue-400 bg-blue-50' : 'border-gray-200 hover:border-gray-300'">
                        <input type="radio" name="connection_type" value="telnet" x-model="connType" class="text-blue-600">
                        <div>
                            <p class="text-sm font-semibold text-gray-700">Telnet</p>
                            <p class="text-xs text-gray-400">Akses CLI perangkat</p>
                        </div>
                    </label>
                    <label class="flex-1 flex items-center gap-3 p-3 rounded-xl border cursor-pointer transition-colors"
                           :class="connType === 'snmp' ? 'border-green-400 bg-green-50' : 'border-gray-200 hover:border-gray-300'">
                        <input type="radio" name="connection_type" value="snmp" x-model="connType" class="text-green-600">
                        <div>
                            <p class="text-sm font-semibold text-gray-700">SNMP</p>
                            <p class="text-xs text-gray-400">Polling via SNMP</p>
                        </div>
                    </label>
                </div>
                <p class="text-xs text-gray-400 mt-1.5">Koneksi utama digunakan untuk mengambil daftar ONU. Kedua konfigurasi dapat diisi.</p>
            </div>
        </div>

        {{-- Telnet Config — tampil untuk GPON & EPON (HSGQ wajib telnet) --}}
        <div class="bg-white rounded-xl shadow-sm border border-blue-100 p-6 space-y-4">
            <div class="flex items-center gap-2">
                <div class="w-7 h-7 bg-blue-100 rounded-lg flex items-center justify-center">
                    <i class="fas fa-terminal text-blue-600 text-xs"></i>
                </div>
                <h3 class="text-sm font-semibold text-blue-700">Konfigurasi Telnet</h3>
                <span class="ml-auto text-xs px-2 py-0.5 rounded-full"
                      :class="connType === 'telnet' ? 'bg-blue-100 text-blue-700 font-semibold' : 'bg-gray-100 text-gray-400'">
                    <span x-text="connType === 'telnet' ? 'Utama' : 'Sekunder'"></span>
                </span>
            </div>
            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1.5">Port Telnet</label>
                    <input type="number" name="port" value="{{ old('port', $device->port ?? 23) }}"
                           class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1.5">Username</label>
                    <input type="text" name="username" value="{{ old('username', $device->username ?? 'admin') }}"
                           class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1.5">Password <small class="text-gray-400">(kosong = tidak berubah)</small></label>
                    <input type="password" name="password"
                           class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1.5">Enable Password <span class="text-gray-400 font-normal text-xs">(opsional)</span></label>
                    <input type="password" name="enable_password"
                           class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
            </div>
        </div>

        {{-- SNMP Config — tampil jika GPON --}}
        <div x-show="deviceType === 'olt'" class="bg-white rounded-xl shadow-sm border border-green-100 p-6 space-y-4">
            <div class="flex items-center gap-2">
                <div class="w-7 h-7 bg-green-100 rounded-lg flex items-center justify-center">
                    <i class="fas fa-network-wired text-green-600 text-xs"></i>
                </div>
                <h3 class="text-sm font-semibold text-green-700">Konfigurasi SNMP</h3>
                <span class="ml-auto text-xs px-2 py-0.5 rounded-full"
                      :class="connType === 'snmp' ? 'bg-green-100 text-green-700 font-semibold' : 'bg-gray-100 text-gray-400'">
                    <span x-text="connType === 'snmp' ? 'Utama' : 'Sekunder'"></span>
                </span>
            </div>
            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1.5">Port SNMP</label>
                    <input type="number" name="snmp_port" value="{{ old('snmp_port', $device->snmp_port ?? 161) }}"
                           class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1.5">Versi SNMP</label>
                    <select name="snmp_version" class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                        <option value="v2c" {{ old('snmp_version', $device->snmp_version ?? 'v2c') === 'v2c' ? 'selected' : '' }}>v2c (Disarankan)</option>
                        <option value="v1"  {{ old('snmp_version', $device->snmp_version) === 'v1'  ? 'selected' : '' }}>v1</option>
                        <option value="v3"  {{ old('snmp_version', $device->snmp_version) === 'v3'  ? 'selected' : '' }}>v3</option>
                    </select>
                </div>
                <div class="col-span-2">
                    <label class="block text-sm font-medium text-gray-700 mb-1.5">Community String</label>
                    <input type="text" name="snmp_community" value="{{ old('snmp_community', $device->snmp_community ?? 'public') }}"
                           class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
            </div>
        </div>

        {{-- Card "Informasi Tambahan" dihilangkan — is_active dipertahankan sebagai hidden field --}}
        <input type="hidden" name="is_active" value="{{ $device->is_active ? 1 : 0 }}">

        <div class="flex items-center justify-end gap-3">
            <a href="{{ route('olt.index') }}" class="px-4 py-2.5 bg-gray-100 text-gray-700 text-sm font-medium rounded-xl hover:bg-gray-200 transition-colors">Batal</a>
            <button type="submit" class="px-6 py-2.5 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700 transition-colors">
                <i class="fas fa-save mr-1.5"></i> Simpan Perubahan
            </button>
        </div>
    </form>

</div>
@endsection
