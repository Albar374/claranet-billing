@extends('layouts.app')
@php $isEdit = $incident->exists; @endphp
@section('title', $isEdit ? 'Edit Insiden' : 'Buat Insiden')
@section('breadcrumb')
<span class="text-gray-400">Tiket</span>
<i class="fas fa-chevron-right text-gray-300 text-xs"></i>
<a href="{{ route('incidents.index') }}" class="text-gray-400 hover:text-gray-600">Insiden Gangguan</a>
<i class="fas fa-chevron-right text-gray-300 text-xs"></i>
<span class="text-gray-600">{{ $isEdit ? 'Edit' : 'Buat' }}</span>
@endsection

@php
    $sel = [];
    foreach (array_keys(\App\Models\Incident::AREA_TYPES) as $t) {
        $sel[$t] = array_values(array_map('intval', (array) old("areas.$t", $selected[$t] ?? [])));
    }
    $fmt = fn ($d) => $d ? \Illuminate\Support\Carbon::parse($d)->format('Y-m-d\TH:i') : '';
@endphp

@section('content')
<div class="max-w-4xl space-y-5" x-data="incidentForm(@js($options), @js($sel), {{ old('is_global', $incident->is_global) ? 'true' : 'false' }})">

    <div>
        <h1 class="text-2xl font-bold text-gray-800">{{ $isEdit ? 'Edit Insiden ' . $incident->code : 'Buat Insiden Gangguan' }}</h1>
        <p class="text-gray-500 text-sm mt-1">Pilih area terdampak — pelanggan aktif di area tersebut dihitung otomatis dari zona / POP / OLT / ODC / ODP.</p>
    </div>

    @if($errors->any())
    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-sm">
        <ul class="list-disc pl-5 space-y-0.5">@foreach($errors->all() as $err)<li>{{ $err }}</li>@endforeach</ul>
    </div>
    @endif

    <form method="POST" action="{{ $isEdit ? route('incidents.update', $incident) : route('incidents.store') }}" class="space-y-5">
        @csrf
        @if($isEdit) @method('PUT') @endif

        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5 space-y-4">
            <h2 class="font-semibold text-gray-800"><i class="fas fa-circle-info text-blue-500 mr-1"></i> Informasi Insiden</h2>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Judul <span class="text-red-500">*</span></label>
                <input type="text" name="title" required maxlength="200" value="{{ old('title', $incident->title) }}"
                       placeholder="cth. Putus kabel feeder di jalur Desa Sukamaju"
                       class="w-full border border-gray-200 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Deskripsi</label>
                <textarea name="description" rows="3" class="w-full border border-gray-200 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                          placeholder="Detail teknis / penyebab (opsional)">{{ old('description', $incident->description) }}</textarea>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Tingkat</label>
                    <select name="severity" class="w-full border border-gray-200 rounded-lg px-3 py-2 text-sm">
                        @foreach(\App\Models\Incident::SEVERITIES as $k => $s)
                            <option value="{{ $k }}" @selected(old('severity', $incident->severity) === $k)>{{ $s['label'] }}</option>
                        @endforeach
                    </select>
                </div>
                @unless($isEdit)
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Status awal</label>
                    <select name="status" class="w-full border border-gray-200 rounded-lg px-3 py-2 text-sm">
                        @foreach(\App\Models\Incident::STATUSES as $k => $s)
                            <option value="{{ $k }}" @selected(old('status', $incident->status) === $k)>{{ $s['label'] }}</option>
                        @endforeach
                    </select>
                </div>
                @endunless
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Mulai terjadi</label>
                    <input type="datetime-local" name="started_at" value="{{ old('started_at', $fmt($incident->started_at)) }}"
                           class="w-full border border-gray-200 rounded-lg px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Estimasi selesai</label>
                    <input type="datetime-local" name="eta_at" value="{{ old('eta_at', $fmt($incident->eta_at)) }}"
                           class="w-full border border-gray-200 rounded-lg px-3 py-2 text-sm">
                </div>
            </div>
            <label class="inline-flex items-center gap-2 text-sm text-gray-700">
                <input type="hidden" name="is_public" value="0">
                <input type="checkbox" name="is_public" value="1" class="rounded" @checked(old('is_public', $incident->is_public))>
                Tampilkan di halaman status publik <span class="text-gray-400">(/status)</span>
            </label>
        </div>

        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5 space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="font-semibold text-gray-800"><i class="fas fa-map-location-dot text-orange-500 mr-1"></i> Area Terdampak</h2>
                <label class="inline-flex items-center gap-2 text-sm font-medium text-red-600">
                    <input type="hidden" name="is_global" value="0">
                    <input type="checkbox" name="is_global" value="1" class="rounded" x-model="global" @change="preview()">
                    Seluruh jaringan
                </label>
            </div>

            <template x-for="c in chips()" :key="'h' + c.type + c.id">
                <input type="hidden" :name="'areas[' + c.type + '][]'" :value="c.id">
            </template>

            <div x-show="!global" class="space-y-3">
                <div class="flex flex-wrap gap-1.5">
                    <template x-for="(label, type) in labels" :key="type">
                        <button type="button" @click="tab = type; q = ''"
                                :class="tab === type ? 'bg-blue-600 text-white' : 'bg-gray-100 text-gray-600 hover:bg-gray-200'"
                                class="px-3 py-1.5 rounded-lg text-xs font-semibold transition-colors">
                            <span x-text="label"></span>
                            <span x-show="selected[type].length" class="ml-1 px-1.5 rounded-full bg-white/30" x-text="selected[type].length"></span>
                        </button>
                    </template>
                </div>
                <input type="text" x-model="q" :placeholder="'Cari ' + labels[tab] + '…'"
                       class="w-full border border-gray-200 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                <div class="border border-gray-100 rounded-lg max-h-64 overflow-y-auto divide-y divide-gray-50">
                    <template x-for="o in filtered()" :key="tab + o.id">
                        <label class="flex items-center gap-2 px-3 py-2 text-sm hover:bg-gray-50 cursor-pointer">
                            <input type="checkbox" class="rounded" :checked="selected[tab].includes(o.id)" @change="toggle(tab, o.id)">
                            <span class="text-gray-800" x-text="o.name"></span>
                            <span class="text-xs text-gray-400" x-text="o.sub"></span>
                        </label>
                    </template>
                    <p x-show="filtered().length === 0" class="px-3 py-4 text-center text-xs text-gray-400">Tidak ada data.</p>
                </div>
                <p class="text-xs text-gray-400" x-show="moreCount() > 0">Menampilkan 200 pertama — persempit pencarian (<span x-text="moreCount()"></span> lainnya).</p>

                <div class="flex flex-wrap gap-1.5" x-show="chips().length">
                    <template x-for="c in chips()" :key="c.type + c.id">
                        <span class="inline-flex items-center gap-1 bg-orange-50 text-orange-700 border border-orange-200 rounded-full px-2.5 py-0.5 text-xs">
                            <span x-text="labels[c.type] + ': ' + c.name"></span>
                            <button type="button" @click="toggle(c.type, c.id)" class="hover:text-red-600"><i class="fas fa-xmark"></i></button>
                        </span>
                    </template>
                </div>
            </div>

            <div class="bg-orange-50 border border-orange-200 rounded-lg px-4 py-3 text-sm text-orange-800 flex flex-wrap items-center gap-2">
                <i class="fas fa-users"></i>
                <template x-if="loading"><span>Menghitung…</span></template>
                <template x-if="!loading && count !== null">
                    <span><strong x-text="count.toLocaleString('id-ID')"></strong> pelanggan terdampak
                        (<span x-text="withWa.toLocaleString('id-ID')"></span> punya nomor WA)<span x-show="sample.length" class="text-orange-600" x-text="' — ' + sample.join(', ') + (count > sample.length ? ', …' : '')"></span></span>
                </template>
                <template x-if="!loading && count === null"><span>Pilih area untuk melihat jumlah pelanggan terdampak.</span></template>
            </div>
        </div>

        @unless($isEdit)
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5 space-y-3">
            <h2 class="font-semibold text-gray-800"><i class="fas fa-bullhorn text-green-600 mr-1"></i> Pemberitahuan</h2>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Pesan untuk pelanggan</label>
                <textarea name="message" rows="3" maxlength="2000" class="w-full border border-gray-200 rounded-lg px-3 py-2 text-sm"
                          placeholder="cth. Tim teknisi sedang menuju lokasi untuk perbaikan kabel.">{{ old('message') }}</textarea>
            </div>
            <label class="inline-flex items-start gap-2 text-sm text-gray-700">
                <input type="hidden" name="notify_wa" value="0">
                <input type="checkbox" name="notify_wa" value="1" class="rounded mt-0.5" @checked(old('notify_wa'))>
                <span>Kirim WhatsApp ke pelanggan terdampak
                    <span class="block text-xs text-gray-400">Dikirim bertahap di latar belakang (jeda {{ (int) setting('incident_wa_delay_ms', 1500) }} ms per pesan). Notifikasi portal &amp; Notifikasi Grup selalu dikirim.</span></span>
            </label>
        </div>
        @endunless

        <div class="flex items-center gap-2">
            <button type="submit" class="px-5 py-2.5 bg-red-600 hover:bg-red-700 text-white text-sm font-semibold rounded-xl">
                <i class="fas fa-save mr-1"></i> {{ $isEdit ? 'Simpan Perubahan' : 'Buat Insiden' }}
            </button>
            <a href="{{ $isEdit ? route('incidents.show', $incident) : route('incidents.index') }}" class="px-5 py-2.5 bg-gray-100 hover:bg-gray-200 text-gray-700 text-sm font-semibold rounded-xl">Batal</a>
        </div>
    </form>
</div>

<script>
function incidentForm(options, selected, global) {
    return {
        options, selected, global,
        labels: @js(\App\Models\Incident::AREA_TYPES),
        tab: 'zone', q: '', count: null, withWa: 0, sample: [], loading: false, timer: null,
        init() { if (this.global || this.chips().length) this.preview(); },
        matches() {
            const q = this.q.trim().toLowerCase();
            return (this.options[this.tab] || []).filter(o => !q || o.name.toLowerCase().includes(q) || (o.sub || '').toLowerCase().includes(q));
        },
        filtered() { return this.matches().slice(0, 200); },
        moreCount() { return Math.max(0, this.matches().length - 200); },
        toggle(type, id) {
            const i = this.selected[type].indexOf(id);
            i >= 0 ? this.selected[type].splice(i, 1) : this.selected[type].push(id);
            clearTimeout(this.timer); this.timer = setTimeout(() => this.preview(), 400);
        },
        chips() {
            const out = [];
            for (const type in this.selected) {
                for (const id of this.selected[type]) {
                    const o = (this.options[type] || []).find(x => x.id === id);
                    out.push({ type, id, name: o ? o.name : ('#' + id) });
                }
            }
            return out;
        },
        async preview() {
            const p = new URLSearchParams();
            if (this.global) p.append('is_global', '1');
            for (const type in this.selected) this.selected[type].forEach(id => p.append(`areas[${type}][]`, id));
            if (!this.global && !this.chips().length) { this.count = null; return; }
            this.loading = true;
            try {
                const r = await fetch(@js(route('incidents.preview')) + '?' + p.toString(), { headers: { 'Accept': 'application/json' } });
                const j = await r.json();
                this.count = j.count ?? 0; this.withWa = j.with_wa ?? 0; this.sample = j.sample ?? [];
            } catch (e) { this.count = null; }
            this.loading = false;
        },
    };
}
</script>
@endsection
