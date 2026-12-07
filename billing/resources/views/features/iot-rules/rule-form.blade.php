@extends('layouts.app')
@section('title', $rule->exists ? 'Ubah Aturan IoT' : 'Aturan IoT Baru')
@section('breadcrumb')
<a href="{{ route('iot.rules.index') }}" class="text-gray-400 hover:text-gray-600"><i class="fas fa-list-check mr-1"></i> Aturan IoT</a>
<span class="text-gray-300 mx-1">/</span>
<span class="text-gray-500">{{ $rule->exists ? 'Ubah' : 'Baru' }}</span>
@endsection

@use('App\Support\Features\Iot\Rules\IotRules')
@section('content')
@php
    $inp = 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500';
    $act = $rule->actions ?? [];
    $sched = $rule->schedule ?? [];
    $schedOn = (bool) old('schedule_enabled', !empty($sched['from']));
    $schedDays = array_map('intval', (array) old('schedule_days', $sched['days'] ?? [1, 2, 3, 4, 5, 6]));
    $staffRoles = (array) old('staff_roles', $act['staff_roles'] ?? []);
    $staffUsers = array_map('intval', (array) old('staff_users', $act['staff_users'] ?? []));
@endphp
<div class="max-w-4xl space-y-5"
     x-data="{ op: @js(old('operator', $rule->operator ?: '>')), loc: @js(old('location_type', $rule->location_type ?? '')), sched: @js($schedOn) }">
    <h1 class="text-2xl font-bold text-gray-800">{{ $rule->exists ? 'Ubah Aturan IoT' : 'Aturan IoT Baru' }}</h1>

    @if($errors->any())
    <div class="bg-red-50 border border-red-200 text-red-700 text-sm px-4 py-3 rounded-xl">
        <ul class="list-disc pl-5">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
    </div>
    @endif

    <form method="POST" action="{{ $rule->exists ? route('iot.rules.update', $rule->id) : route('iot.rules.store') }}" class="space-y-5">
        @csrf
        @if($rule->exists) @method('PUT') @endif

        {{-- Umum --}}
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5 space-y-4">
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div class="md:col-span-2">
                    <label class="text-xs text-gray-500">Nama aturan</label>
                    <input type="text" name="name" value="{{ old('name', $rule->name) }}" required maxlength="150" class="{{ $inp }}" placeholder="mis. PLN padam di POP Utama">
                </div>
                <div>
                    <label class="text-xs text-gray-500">Tingkat</label>
                    <select name="severity" class="{{ $inp }}">
                        @foreach(IotRules::SEVERITIES as $k => $s)<option value="{{ $k }}" @selected(old('severity', $rule->severity) === $k)>{{ $s['label'] }}</option>@endforeach
                    </select>
                </div>
            </div>
        </div>

        {{-- Cakupan --}}
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5 space-y-4">
            <h3 class="font-semibold text-gray-800 text-sm"><i class="fas fa-crosshairs text-gray-400 mr-1"></i> Cakupan perangkat <span class="font-normal text-gray-400">(kosongkan semua = seluruh perangkat aktif)</span></h3>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="text-xs text-gray-500">Perangkat tertentu</label>
                    <select name="device_id" class="{{ $inp }}">
                        <option value="">— Semua perangkat sesuai filter —</option>
                        @foreach($devices as $d)<option value="{{ $d->id }}" @selected((int) old('device_id', $rule->device_id) === (int) $d->id)>{{ $d->name }} ({{ IotRules::DEVICE_TYPES[$d->type] ?? $d->type }})</option>@endforeach
                    </select>
                </div>
                <div>
                    <label class="text-xs text-gray-500">Jenis perangkat</label>
                    <select name="device_type" class="{{ $inp }}">
                        <option value="">Semua jenis</option>
                        @foreach(IotRules::DEVICE_TYPES as $k => $l)<option value="{{ $k }}" @selected(old('device_type', $rule->device_type) === $k)>{{ $l }}</option>@endforeach
                    </select>
                </div>
                <div>
                    <label class="text-xs text-gray-500">Jenis lokasi</label>
                    <select name="location_type" x-model="loc" class="{{ $inp }}">
                        <option value="">Semua lokasi</option>
                        @foreach(IotRules::LOCATION_TYPES as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach
                    </select>
                </div>
                <div>
                    <label class="text-xs text-gray-500">Lokasi tertentu</label>
                    @foreach($locations as $type => $list)
                    <select name="location_id" x-show="loc === '{{ $type }}'" x-bind:disabled="loc !== '{{ $type }}'" class="{{ $inp }}">
                        <option value="">Semua {{ IotRules::LOCATION_TYPES[$type] }}</option>
                        @foreach($list as $id => $name)<option value="{{ $id }}" @selected((int) old('location_id', $rule->location_id) === (int) $id && old('location_type', $rule->location_type) === $type)>{{ $name }}</option>@endforeach
                    </select>
                    @endforeach
                    <input type="number" min="1" name="location_id" x-show="loc !== '' && !@js(array_keys($locations)).includes(loc)" x-bind:disabled="loc === '' || @js(array_keys($locations)).includes(loc)"
                           value="{{ !array_key_exists((string) $rule->location_type, $locations) ? old('location_id', $rule->location_id) : '' }}" class="{{ $inp }}" placeholder="ID lokasi (kosong = semua)">
                    <p x-show="loc === ''" class="text-xs text-gray-400 mt-2">Pilih jenis lokasi dulu.</p>
                </div>
            </div>
        </div>

        {{-- Kondisi --}}
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5 space-y-4">
            <h3 class="font-semibold text-gray-800 text-sm"><i class="fas fa-sliders text-gray-400 mr-1"></i> Kondisi</h3>
            <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                <div>
                    <label class="text-xs text-gray-500">Operator</label>
                    <select name="operator" x-model="op" class="{{ $inp }}">
                        @foreach(IotRules::OPERATORS as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach
                    </select>
                </div>
                <div class="md:col-span-2" x-show="op !== 'offline'">
                    <label class="text-xs text-gray-500">Metrik</label>
                    <select name="metric" class="{{ $inp }}" x-bind:disabled="op === 'offline'">
                        <option value="">— pilih —</option>
                        @foreach(IotRules::METRICS as $k => [$l, $u])<option value="{{ $k }}" @selected(old('metric', $rule->metric) === $k)>{{ $l }}{{ $u ? " ({$u})" : '' }}</option>@endforeach
                    </select>
                </div>
                <div x-show="op !== 'offline'">
                    <label class="text-xs text-gray-500">Ambang</label>
                    <input type="number" step="any" name="threshold" value="{{ old('threshold', $rule->threshold) }}" class="{{ $inp }}" x-bind:disabled="op === 'offline'" placeholder="mis. 40">
                </div>
                <div>
                    <label class="text-xs text-gray-500">Bertahan minimal (menit)</label>
                    <input type="number" min="0" max="10080" name="duration_minutes" value="{{ old('duration_minutes', $rule->duration_minutes ?? 0) }}" required class="{{ $inp }}">
                </div>
            </div>
            <p class="text-xs text-gray-400">Metrik biner memakai 1/0 — mis. PLN padam = <b>Listrik PLN = 0</b>, pintu terbuka = <b>Pintu terbuka = 1</b>. Nilai perangkat yang sedang offline tidak dievaluasi (status peringatan tidak berubah).</p>

            <div class="border-t border-gray-100 pt-4 space-y-3">
                <label class="flex items-center gap-2 text-sm">
                    <input type="hidden" name="schedule_enabled" value="0">
                    <input type="checkbox" name="schedule_enabled" value="1" x-model="sched" class="rounded"> Batasi dengan jendela jadwal
                </label>
                <div x-show="sched" class="grid grid-cols-1 md:grid-cols-4 gap-4">
                    <div>
                        <label class="text-xs text-gray-500">Aturan berlaku</label>
                        <select name="schedule_mode" class="{{ $inp }}">
                            <option value="outside" @selected(old('schedule_mode', $sched['mode'] ?? 'outside') === 'outside')>Di luar jendela (mis. di luar jam kerja)</option>
                            <option value="inside" @selected(old('schedule_mode', $sched['mode'] ?? '') === 'inside')>Hanya di dalam jendela</option>
                        </select>
                    </div>
                    <div>
                        <label class="text-xs text-gray-500">Dari jam</label>
                        <input type="time" name="schedule_from" value="{{ old('schedule_from', $sched['from'] ?? '08:00') }}" class="{{ $inp }}">
                    </div>
                    <div>
                        <label class="text-xs text-gray-500">Sampai jam</label>
                        <input type="time" name="schedule_to" value="{{ old('schedule_to', $sched['to'] ?? '17:00') }}" class="{{ $inp }}">
                    </div>
                    <div>
                        <label class="text-xs text-gray-500">Hari</label>
                        <div class="flex flex-wrap gap-2 mt-1">
                            @foreach(IotRules::DAYS as $n => $l)
                            <label class="inline-flex items-center gap-1 text-xs"><input type="checkbox" name="schedule_days[]" value="{{ $n }}" @checked(in_array($n, $schedDays, true)) class="rounded"> {{ $l }}</label>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- Aksi --}}
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5 space-y-4">
            <h3 class="font-semibold text-gray-800 text-sm"><i class="fas fa-paper-plane text-gray-400 mr-1"></i> Aksi saat peringatan</h3>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="text-xs text-gray-500">Nomor WhatsApp (pisahkan koma / baris baru)</label>
                    <textarea name="wa_numbers" rows="2" class="{{ $inp }}" placeholder="0812xxxx, 62813xxxx">{{ old('wa_numbers', implode("\n", $act['wa_numbers'] ?? [])) }}</textarea>
                </div>
                <div>
                    <label class="text-xs text-gray-500">ID grup WhatsApp (…@g.us)</label>
                    <textarea name="wa_groups" rows="2" class="{{ $inp }}" placeholder="120363xxxxxxxx@g.us">{{ old('wa_groups', implode("\n", $act['wa_groups'] ?? [])) }}</textarea>
                </div>
            </div>
            <label class="flex items-center gap-2 text-sm">
                <input type="hidden" name="branch_targets" value="0">
                <input type="checkbox" name="branch_targets" value="1" @checked(old('branch_targets', $act['branch_targets'] ?? false)) class="rounded">
                Kirim ke target notifikasi cabang perangkat (grup/nomor WA aktif di Cabang → Notifikasi, sesuai cabang perangkat)
            </label>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="text-xs text-gray-500">Notifikasi staf — role</label>
                    <div class="max-h-40 overflow-y-auto border border-gray-200 rounded-lg p-2 space-y-1">
                        @forelse($roles as $role)
                        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="staff_roles[]" value="{{ $role }}" @checked(in_array($role, $staffRoles, true)) class="rounded"> {{ $role }}</label>
                        @empty <span class="text-xs text-gray-400">Tidak ada role.</span> @endforelse
                    </div>
                </div>
                <div>
                    <label class="text-xs text-gray-500">Notifikasi staf — pengguna tertentu</label>
                    <select name="staff_users[]" multiple size="6" class="{{ $inp }}">
                        @foreach($users as $u)<option value="{{ $u->id }}" @selected(in_array((int) $u->id, $staffUsers, true))>{{ $u->name }}</option>@endforeach
                    </select>
                </div>
            </div>
            <label class="flex items-center gap-2 text-sm">
                <input type="hidden" name="create_ticket" value="0">
                <input type="checkbox" name="create_ticket" value="1" @checked(old('create_ticket', $act['create_ticket'] ?? false)) class="rounded">
                Buat tiket gangguan otomatis (tanpa pelanggan; diisi pelanggan bila lokasi perangkat = pelanggan)
            </label>
            <label class="flex items-start gap-2 text-sm" x-show="loc === 'pop' || loc === 'odc'">
                <input type="hidden" name="create_incident" value="0">
                <input type="checkbox" name="create_incident" value="1" @checked(old('create_incident', $act['create_incident'] ?? false)) class="rounded mt-0.5">
                <span>Buat insiden gangguan massal untuk POP/ODC lokasi perangkat (internal, tidak dipublikasikan &amp; tanpa broadcast WA pelanggan — cocok untuk aturan PLN padam / UPS pakai baterai)</span>
            </label>
        </div>

        {{-- Lain-lain --}}
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5 space-y-4">
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div>
                    <label class="text-xs text-gray-500">Jeda ulang notifikasi / cooldown (menit)</label>
                    <input type="number" min="0" max="10080" name="cooldown_minutes" value="{{ old('cooldown_minutes', $rule->cooldown_minutes ?? 30) }}" required class="{{ $inp }}">
                    <p class="text-xs text-gray-400 mt-1">Peringatan berulang dalam jeda ini tetap dicatat, tanpa notifikasi/tiket/insiden baru.</p>
                </div>
            </div>
            <label class="flex items-center gap-2 text-sm">
                <input type="hidden" name="auto_resolve" value="0">
                <input type="checkbox" name="auto_resolve" value="1" @checked(old('auto_resolve', $rule->auto_resolve)) class="rounded">
                Selesaikan otomatis saat kondisi normal kembali (+ kirim pesan "pulih")
            </label>
            <label class="flex items-center gap-2 text-sm">
                <input type="hidden" name="is_active" value="0">
                <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $rule->is_active)) class="rounded"> Aktif
            </label>
        </div>

        <div class="flex gap-2">
            <button class="px-4 py-2 bg-blue-600 text-white text-sm rounded-lg hover:bg-blue-700"><i class="fas fa-save mr-1"></i> Simpan</button>
            <a href="{{ route('iot.rules.index') }}" class="px-4 py-2 border border-gray-200 text-gray-600 text-sm rounded-lg hover:bg-gray-50">Batal</a>
        </div>
    </form>
</div>
@endsection
