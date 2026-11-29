@extends('layouts.app')
@section('title', $plan->exists ? 'Ubah Rencana Perawatan' : 'Rencana Perawatan Baru')
@section('breadcrumb')
<a href="{{ route('maintenance.plans') }}" class="text-gray-400 hover:text-gray-600"><i class="fas fa-calendar-check mr-1"></i> Rencana Perawatan</a>
<span class="text-gray-300 mx-1">/</span><span class="text-gray-600">{{ $plan->exists ? 'Ubah' : 'Baru' }}</span>
@endsection

@use('App\Support\Features\Maintenance\Maintenance')
@section('content')
@php
    $inp = 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500';
    $checklist = old('checklist', $plan->checklistItems());
    $checklist = array_values(array_map(fn ($r) => [
        'label' => (string) ($r['label'] ?? ''),
        'require_photo' => filter_var($r['require_photo'] ?? false, FILTER_VALIDATE_BOOLEAN),
        'require_value' => filter_var($r['require_value'] ?? false, FILTER_VALIDATE_BOOLEAN),
        'unit' => (string) ($r['unit'] ?? ''),
    ], is_array($checklist) ? $checklist : []));
    $assetType = old('asset_type', $plan->asset_type ?: 'odp');
    $assetId = (string) old('asset_id', $plan->asset_id);
@endphp
<div class="max-w-4xl space-y-5">
    <div>
        <h1 class="text-2xl font-bold text-gray-800">{{ $plan->exists ? 'Ubah Rencana Perawatan' : 'Rencana Perawatan Baru' }}</h1>
        <p class="text-gray-500 text-sm mt-1">Checklist disalin ke setiap tugas saat tugas dibuat — perubahan checklist berlaku untuk tugas berikutnya.</p>
    </div>

    @if($errors->any())
    <div class="px-4 py-3 bg-red-50 border border-red-200 text-red-700 text-sm rounded-xl">
        <ul class="list-disc pl-5">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
    </div>
    @endif

    <form method="POST" action="{{ $plan->exists ? route('maintenance.plans.update', $plan->id) : route('maintenance.plans.store') }}"
          class="bg-white rounded-xl border border-gray-100 shadow-sm p-5 space-y-5"
          x-data="{ type: @js($assetType), items: @js($checklist ?: [['label' => '', 'require_photo' => false, 'require_value' => false, 'unit' => '']]),
                    add() { this.items.push({ label: '', require_photo: false, require_value: false, unit: '' }); },
                    remove(i) { this.items.splice(i, 1); if (!this.items.length) this.add(); },
                    move(i, d) { const j = i + d; if (j < 0 || j >= this.items.length) return; const t = this.items[i]; this.items[i] = this.items[j]; this.items[j] = t; } }">
        @csrf
        @if($plan->exists) @method('PUT') @endif

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div class="md:col-span-2">
                <label class="block text-sm font-medium text-gray-700 mb-1">Nama Rencana</label>
                <input type="text" name="name" value="{{ old('name', $plan->name) }}" required maxlength="150" placeholder="mis. Pembersihan & cek redaman ODP bulanan" class="{{ $inp }}">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Tipe Aset</label>
                <select name="asset_type" x-model="type" class="{{ $inp }} bg-white">
                    @foreach(Maintenance::ASSET_TYPES as $k => $v)
                    <option value="{{ $k }}">{{ $v }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Aset</label>
                @foreach(Maintenance::ASSET_MODELS as $k => $cls)
                <template x-if="type === '{{ $k }}'">
                    <select name="asset_id" class="{{ $inp }} bg-white">
                        <option value="">— pilih {{ Maintenance::ASSET_TYPES[$k] }} —</option>
                        @foreach($assets[$k] ?? [] as $id => $name)
                        <option value="{{ $id }}" @selected($assetType === $k && $assetId === (string) $id)>{{ $name }}</option>
                        @endforeach
                    </select>
                </template>
                @endforeach
                <template x-if="type === 'other'">
                    <input type="text" name="asset_label" value="{{ old('asset_label', $plan->asset_type === 'other' ? $plan->asset_label : '') }}" maxlength="150" placeholder="mis. Genset POP Utama / UPS Server / Tower Desa A" class="{{ $inp }}">
                </template>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Interval</label>
                <div class="flex gap-2">
                    <input type="number" name="interval_value" min="1" max="3650" value="{{ old('interval_value', $plan->interval_value ?: 1) }}" required class="{{ $inp }} max-w-[7rem]">
                    <select name="interval_unit" class="{{ $inp }} bg-white">
                        @foreach(Maintenance::UNITS as $k => $v)
                        <option value="{{ $k }}" @selected(old('interval_unit', $plan->interval_unit) === $k)>{{ $v }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Jatuh Tempo {{ $plan->exists ? 'Berikutnya' : 'Pertama' }}</label>
                <input type="date" name="next_due_at" value="{{ old('next_due_at', $plan->next_due_at?->toDateString()) }}" required class="{{ $inp }}">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Teknisi Penanggung Jawab</label>
                <select name="assigned_user_id" class="{{ $inp }} bg-white">
                    <option value="">— tidak ada (pakai tim / semua teknisi) —</option>
                    @foreach($users as $u)
                    <option value="{{ $u->id }}" @selected((string) old('assigned_user_id', $plan->assigned_user_id) === (string) $u->id)>{{ $u->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Atau Tim (role)</label>
                <select name="assigned_role" class="{{ $inp }} bg-white">
                    <option value="">— semua teknisi —</option>
                    @foreach($roles as $r)
                    <option value="{{ $r }}" @selected(old('assigned_role', $plan->assigned_role) === $r)>{{ $r }}</option>
                    @endforeach
                </select>
                <p class="text-xs text-gray-400 mt-1">Dipakai bila teknisi tidak dipilih: semua anggota role ini melihat &amp; boleh mengerjakan tugas.</p>
            </div>
            <div class="md:col-span-2">
                <label class="block text-sm font-medium text-gray-700 mb-1">Catatan / Instruksi</label>
                <textarea name="notes" rows="2" maxlength="2000" class="{{ $inp }}">{{ old('notes', $plan->notes) }}</textarea>
            </div>
            <label class="flex items-center gap-2 text-sm text-gray-700">
                <input type="hidden" name="is_active" value="0">
                <input type="checkbox" name="is_active" value="1" class="rounded" @checked(old('is_active', $plan->is_active ?? true))> Rencana aktif
            </label>
        </div>

        <div class="border-t border-gray-100 pt-4 space-y-3">
            <div class="flex items-center justify-between">
                <h2 class="font-semibold text-gray-800"><i class="fas fa-list-check text-blue-500 mr-1"></i> Checklist</h2>
                <button type="button" @click="add()" class="inline-flex items-center gap-1 px-3 py-1.5 text-sm bg-gray-100 rounded-lg hover:bg-gray-200"><i class="fas fa-plus"></i> Butir</button>
            </div>
            <template x-for="(it, i) in items" :key="i">
                <div class="flex flex-wrap items-center gap-2 p-3 border border-gray-200 rounded-xl">
                    <span class="text-xs text-gray-400 w-5" x-text="i + 1"></span>
                    <input type="text" :name="`checklist[${i}][label]`" x-model="it.label" maxlength="200" placeholder="mis. Tegangan baterai UPS" class="{{ $inp }} flex-1 min-w-[200px]">
                    <label class="flex items-center gap-1 text-xs text-gray-600">
                        <input type="hidden" :name="`checklist[${i}][require_photo]`" :value="it.require_photo ? 1 : 0">
                        <input type="checkbox" x-model="it.require_photo" class="rounded"> Wajib foto
                    </label>
                    <label class="flex items-center gap-1 text-xs text-gray-600">
                        <input type="hidden" :name="`checklist[${i}][require_value]`" :value="it.require_value ? 1 : 0">
                        <input type="checkbox" x-model="it.require_value" class="rounded"> Wajib angka
                    </label>
                    <input type="text" :name="`checklist[${i}][unit]`" x-model="it.unit" x-show="it.require_value" maxlength="20" placeholder="satuan (V, dBm, °C)" class="{{ $inp }} w-32">
                    <div class="flex gap-1">
                        <button type="button" @click="move(i, -1)" class="px-2 py-1 text-xs text-gray-500 hover:bg-gray-100 rounded"><i class="fas fa-arrow-up"></i></button>
                        <button type="button" @click="move(i, 1)" class="px-2 py-1 text-xs text-gray-500 hover:bg-gray-100 rounded"><i class="fas fa-arrow-down"></i></button>
                        <button type="button" @click="remove(i)" class="px-2 py-1 text-xs text-red-600 hover:bg-red-50 rounded"><i class="fas fa-trash"></i></button>
                    </div>
                </div>
            </template>
        </div>

        <div class="flex gap-2">
            <button type="submit" class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700"><i class="fas fa-floppy-disk"></i> Simpan</button>
            <a href="{{ route('maintenance.plans') }}" class="px-4 py-2 text-sm text-gray-600 rounded-xl hover:bg-gray-100">Batal</a>
        </div>
    </form>
</div>
@endsection
