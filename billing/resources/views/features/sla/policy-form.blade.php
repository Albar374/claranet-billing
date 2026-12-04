@extends('layouts.app')
@section('title', $policy->exists ? 'Ubah Kebijakan SLA' : 'Kebijakan SLA Baru')
@section('breadcrumb')
<a href="{{ route('sla.policies') }}" class="text-gray-400 hover:text-gray-600"><i class="fas fa-stopwatch mr-1"></i> Kebijakan SLA</a>
<span class="text-gray-300 mx-1">/</span>
<span class="text-gray-500">{{ $policy->exists ? 'Ubah' : 'Baru' }}</span>
@endsection

@use('App\Support\Features\Sla\Sla')
@section('content')
@php
    $inp = 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500';
@endphp
<div class="max-w-3xl space-y-5">
    <h1 class="text-2xl font-bold text-gray-800">{{ $policy->exists ? 'Ubah Kebijakan SLA' : 'Kebijakan SLA Baru' }}</h1>

    @if($errors->any())
    <div class="bg-red-50 border border-red-200 text-red-700 text-sm px-4 py-3 rounded-xl">
        <ul class="list-disc pl-5">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
    </div>
    @endif

    <form method="POST" action="{{ $policy->exists ? route('sla.policies.update', $policy->id) : route('sla.policies.store') }}"
          class="bg-white rounded-xl shadow-sm border border-gray-100 p-5 space-y-4">
        @csrf
        @if($policy->exists) @method('PUT') @endif

        <div>
            <label class="text-xs text-gray-500">Nama kebijakan</label>
            <input type="text" name="name" value="{{ old('name', $policy->name) }}" required maxlength="120" class="{{ $inp }}" placeholder="mis. Gangguan Kritis">
        </div>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div>
                <label class="text-xs text-gray-500">Jenis tiket</label>
                <select name="ticket_type" class="{{ $inp }}">
                    <option value="">Semua jenis</option>
                    @foreach(Sla::TICKET_TYPES as $k => $l)<option value="{{ $k }}" @selected(old('ticket_type', $policy->ticket_type) === $k)>{{ $l }}</option>@endforeach
                </select>
            </div>
            <div>
                <label class="text-xs text-gray-500">Prioritas</label>
                <select name="priority" class="{{ $inp }}">
                    <option value="">Semua prioritas</option>
                    @foreach(Sla::PRIORITIES as $k => $l)<option value="{{ $k }}" @selected(old('priority', $policy->priority) === $k)>{{ $l }}</option>@endforeach
                </select>
            </div>
            <div>
                <label class="text-xs text-gray-500">Target respons (jam) — aksi pertama teknisi/staf</label>
                <input type="number" step="0.05" min="0.05" name="response_hours" value="{{ old('response_hours', $policy->response_hours) }}" required class="{{ $inp }}">
            </div>
            <div>
                <label class="text-xs text-gray-500">Target penyelesaian (jam)</label>
                <input type="number" step="0.05" min="0.05" name="resolve_hours" value="{{ old('resolve_hours', $policy->resolve_hours) }}" required class="{{ $inp }}">
            </div>
        </div>

        <label class="flex items-center gap-2 text-sm">
            <input type="hidden" name="business_hours" value="0">
            <input type="checkbox" name="business_hours" value="1" @checked(old('business_hours', $policy->business_hours)) class="rounded">
            Hitung hanya pada jam kerja (jam &amp; hari kerja + hari libur di Pengaturan SLA). Tanpa centang = 24/7.
        </label>

        <div class="border-t border-gray-100 pt-4">
            <h3 class="font-semibold text-gray-800 text-sm mb-3"><i class="fas fa-arrow-up-right-dots text-gray-400 mr-1"></i> Tangga Eskalasi</h3>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div>
                    <label class="text-xs text-gray-500">Level 1 → teknisi, saat target terpakai (%)</label>
                    <input type="number" min="10" max="99" name="warn_percent" value="{{ old('warn_percent', $policy->warn_percent) }}" required class="{{ $inp }}">
                </div>
                <div>
                    <label class="text-xs text-gray-500">Level 2 → role koordinator (saat lewat target)</label>
                    <select name="l2_role" class="{{ $inp }}">
                        <option value="">Ikuti pengaturan SLA</option>
                        @foreach($roles as $role)<option value="{{ $role }}" @selected(old('l2_role', $policy->l2_role) === $role)>{{ $role }}</option>@endforeach
                    </select>
                </div>
                <div>
                    <label class="text-xs text-gray-500">Level 3 → owner/admin + WA, jam setelah lewat target</label>
                    <input type="number" step="0.25" min="0" name="l3_after_hours" value="{{ old('l3_after_hours', $policy->l3_after_hours) }}" required class="{{ $inp }}">
                </div>
            </div>
        </div>

        <label class="flex items-center gap-2 text-sm">
            <input type="hidden" name="is_active" value="0">
            <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $policy->is_active)) class="rounded"> Aktif
        </label>

        <div class="flex gap-2">
            <button class="px-4 py-2 bg-blue-600 text-white text-sm rounded-lg hover:bg-blue-700"><i class="fas fa-save mr-1"></i> Simpan</button>
            <a href="{{ route('sla.policies') }}" class="px-4 py-2 border border-gray-200 text-gray-600 text-sm rounded-lg hover:bg-gray-50">Batal</a>
        </div>
    </form>
</div>
@endsection
