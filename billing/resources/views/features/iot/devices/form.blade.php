@extends('layouts.app')
@section('title', $device ? 'Ubah Perangkat IoT' : 'Tambah Perangkat IoT')
@section('breadcrumb')
<span class="text-gray-400">IoT</span>
<i class="fas fa-chevron-right text-gray-300 text-xs"></i>
<a href="{{ route('iot.devices.index') }}" class="text-gray-400 hover:text-gray-600">Perangkat</a>
<i class="fas fa-chevron-right text-gray-300 text-xs"></i>
<span class="text-gray-600">{{ $device ? $device->name : 'Tambah' }}</span>
@endsection

@section('content')
@php
    $locType = old('location_type', $device?->location_type);
    $locIds = old('location_id', $device && $device->location_type ? [$device->location_type => $device->location_id] : []);
    $capsText = old('capabilities', $device ? json_encode($device->capabilities ?? [], JSON_UNESCAPED_SLASHES) : '');
@endphp
<div class="space-y-5 max-w-3xl">
    <div>
        <h1 class="text-2xl font-bold text-gray-800">{{ $device ? 'Ubah Perangkat: ' . $device->name : 'Tambah Perangkat Manual' }}</h1>
        <p class="text-gray-500 text-sm mt-1">
            @if($device)
                Akun: <b>{{ $device->account?->name ?? '-' }}</b> ({{ $device->account?->driverLabel() ?? '-' }}).
            @else
                Untuk perangkat yang tidak ditemukan lewat "Sinkronkan perangkat" (mis. webhook, SNMP UPS, topik MQTT, Shelly lokal).
            @endif
        </p>
    </div>

    @include('features.iot._tabs')

    <form method="POST" action="{{ $device ? route('iot.devices.update', $device->id) : route('iot.devices.store') }}"
          class="bg-white rounded-xl shadow-sm border border-gray-100 p-5 space-y-4 text-sm" x-data="{ loc: @js($locType ?? '') }">
        @csrf
        @if($device) @method('PUT') @endif

        @unless($device)
        <label class="block">
            <span class="text-gray-600">Akun integrasi <span class="text-red-500">*</span></span>
            <select name="account_id" required class="mt-1 w-full border border-gray-200 rounded-lg px-3 py-2">
                @foreach($accounts as $a)
                <option value="{{ $a->id }}" @selected((int) old('account_id', request('akun')) === (int) $a->id)>{{ $a->name }} — {{ $a->driverLabel() }}</option>
                @endforeach
            </select>
        </label>
        @endunless

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <label class="block">
                <span class="text-gray-600">Nama perangkat <span class="text-red-500">*</span></span>
                <input type="text" name="name" maxlength="120" required value="{{ old('name', $device?->name) }}" class="mt-1 w-full border border-gray-200 rounded-lg px-3 py-2" placeholder="mis. UPS POP Sukamaju">
            </label>
            <label class="block">
                <span class="text-gray-600">Tipe <span class="text-red-500">*</span></span>
                <select name="type" class="mt-1 w-full border border-gray-200 rounded-lg px-3 py-2">
                    @foreach(\App\Models\IotDevice::TYPES as $k => $l)
                    <option value="{{ $k }}" @selected(old('type', $device?->type ?? 'generic') === $k)>{{ $l }}</option>
                    @endforeach
                </select>
            </label>
            <label class="block sm:col-span-2">
                <span class="text-gray-600">ID perangkat di ekosistem (external ID)</span>
                <input type="text" name="external_id" maxlength="190" value="{{ old('external_id', $device?->external_id) }}" class="mt-1 w-full border border-gray-200 rounded-lg px-3 py-2 font-mono" placeholder="device id Tuya/eWeLink, IP Shelly/UPS, topik MQTT…">
                <span class="text-xs text-gray-400">Kosongkan untuk perangkat webhook (dibuat otomatis). Harus unik dalam satu akun.</span>
            </label>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <label class="block">
                <span class="text-gray-600">Jenis lokasi</span>
                <select name="location_type" x-model="loc" class="mt-1 w-full border border-gray-200 rounded-lg px-3 py-2">
                    <option value="">— Tanpa lokasi —</option>
                    @foreach(\App\Models\IotDevice::LOCATION_TYPES as $k => $l)
                    <option value="{{ $k }}">{{ $l }}</option>
                    @endforeach
                </select>
            </label>
            <div>
                @foreach(['pop' => 'POP', 'odc' => 'ODC', 'odp' => 'ODP', 'office' => 'Kantor / Cabang'] as $t => $tl)
                <label class="block" x-show="loc === '{{ $t }}'" x-cloak>
                    <span class="text-gray-600">{{ $tl }}</span>
                    <select name="location_id[{{ $t }}]" class="mt-1 w-full border border-gray-200 rounded-lg px-3 py-2">
                        <option value="">— Pilih {{ $tl }} —</option>
                        @foreach($locations[$t] ?? [] as $id => $n)
                        <option value="{{ $id }}" @selected((int) ($locIds[$t] ?? 0) === (int) $id)>{{ $n }}</option>
                        @endforeach
                    </select>
                    @if(empty($locations[$t]))<span class="text-xs text-gray-400">Belum ada data {{ $tl }}.</span>@endif
                </label>
                @endforeach
                <label class="block" x-show="loc === 'customer'" x-cloak>
                    <span class="text-gray-600">ID Pelanggan</span>
                    <input type="number" min="1" name="location_id[customer]" value="{{ $locIds['customer'] ?? '' }}" class="mt-1 w-full border border-gray-200 rounded-lg px-3 py-2">
                    @if($customerName)<span class="text-xs text-gray-500">Saat ini: {{ $customerName }}</span>@endif
                </label>
            </div>
            @if(count($branches))
            <label class="block">
                <span class="text-gray-600">Cabang</span>
                <select name="branch_id" class="mt-1 w-full border border-gray-200 rounded-lg px-3 py-2">
                    <option value="">— Tanpa cabang —</option>
                    @foreach($branches as $id => $n)
                    <option value="{{ $id }}" @selected((int) old('branch_id', $device?->branch_id) === (int) $id)>{{ $n }}</option>
                    @endforeach
                </select>
                <span class="text-xs text-gray-400">Dipakai untuk cakupan cabang & target notifikasi WA cabang.</span>
            </label>
            @endif
        </div>

        <label class="block">
            <span class="text-gray-600">Kemampuan & pengaturan driver (JSON)</span>
            <textarea name="capabilities" rows="3" maxlength="5000" class="mt-1 w-full border border-gray-200 rounded-lg px-3 py-2 font-mono text-xs" placeholder='["power_on","switch","voltage","power","energy_kwh"]'>{{ $capsText }}</textarea>
            <span class="text-xs text-gray-400">Daftar metric (+ <code>"switch"</code> bila bisa ON/OFF). Pengaturan driver boleh ditambah sebagai kunci, mis. <code>{"0":"energy_kwh","energy_divisor":1000}</code>. Kosongkan untuk tidak mengubah.</span>
        </label>

        <label class="block">
            <span class="text-gray-600">Catatan</span>
            <textarea name="notes" rows="2" maxlength="1000" class="mt-1 w-full border border-gray-200 rounded-lg px-3 py-2">{{ old('notes', $device?->notes) }}</textarea>
        </label>

        <label class="flex items-center gap-2">
            <input type="hidden" name="is_active" value="0">
            <input type="checkbox" name="is_active" value="1" class="rounded" @checked(old('is_active', $device ? $device->is_active : true))>
            <span>Perangkat aktif (dibaca & dipantau)</span>
        </label>

        <div class="flex justify-end gap-2">
            <a href="{{ $device ? route('iot.devices.show', $device->id) : route('iot.devices.index') }}" class="px-4 py-2 bg-white border border-gray-200 text-gray-700 rounded-xl">Batal</a>
            <button type="submit" class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white font-semibold rounded-xl">Simpan</button>
        </div>
    </form>

    @if($device)
    <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5 space-y-3 text-sm">
        <h3 class="font-semibold text-gray-800"><i class="fas fa-link text-blue-500 mr-1"></i> Webhook Perangkat</h3>
        <p class="text-gray-500">Perangkat/gateway bisa mengirim data dengan <code>POST</code> JSON <code>{"values":{"temperature":28.5},"online":true}</code> atau <code>{"temperature":28.5}</code> ke URL berikut. Rahasiakan URL ini.</p>
        @if($hookUrl)
        <div class="flex items-center gap-2" x-data>
            <input type="text" readonly value="{{ $hookUrl }}" x-ref="u" class="flex-1 border border-gray-200 rounded-lg px-3 py-2 font-mono text-xs bg-gray-50">
            <button type="button" @click="navigator.clipboard && navigator.clipboard.writeText($refs.u.value)" class="px-3 py-2 bg-white border border-gray-200 rounded-lg"><i class="fas fa-copy"></i></button>
        </div>
        @else
        <p class="text-gray-400">Belum ada token webhook.</p>
        @endif
        <form method="POST" action="{{ route('iot.devices.token.update', $device->id) }}" onsubmit="return confirm('Buat token baru? URL lama berhenti berlaku.')">
            @csrf @method('PUT')
            <button class="px-3 py-2 text-xs bg-white border border-gray-200 rounded-lg hover:bg-gray-50"><i class="fas fa-rotate"></i> {{ $hookUrl ? 'Buat ulang token' : 'Buat token' }}</button>
        </form>
    </div>

    <form method="POST" action="{{ route('iot.devices.destroy', $device->id) }}" onsubmit="return confirm('Hapus perangkat ini beserta seluruh riwayat pembacaan, perintah, dan peringatannya?')" class="text-right">
        @csrf @method('DELETE')
        <button class="px-4 py-2 text-sm text-red-600 bg-white border border-red-200 rounded-xl hover:bg-red-50"><i class="fas fa-trash"></i> Hapus Perangkat</button>
    </form>
    @endif
</div>
@endsection
