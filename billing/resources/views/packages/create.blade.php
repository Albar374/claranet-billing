@extends('layouts.app')
@section('title', 'Tambah Paket')
@section('breadcrumb')
<a href="{{ route('packages.index') }}" class="text-gray-400 hover:text-gray-600">Paket</a>
<span class="mx-2 text-gray-300">/</span>
<span class="text-gray-600">Tambah Baru</span>
@endsection

@section('content')
<div class="max-w-2xl mx-auto">
    <div class="flex items-center justify-between mb-6">
        <h1 class="text-2xl font-bold text-gray-800">Tambah Paket Internet</h1>
        <a href="{{ route('packages.index') }}" class="inline-flex items-center gap-2 px-4 py-2 bg-white text-gray-700 text-sm font-medium rounded-xl border border-gray-200 hover:bg-gray-50">
            <i class="fas fa-arrow-left"></i> Kembali
        </a>
    </div>

    <form method="POST" action="{{ route('packages.store') }}" class="space-y-5">
        @csrf
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-6 space-y-5">

            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Nama Paket <span class="text-red-500">*</span></label>
                <input type="text" name="name" value="{{ old('name') }}" required
                       class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                       placeholder="contoh: Paket Home 20Mbps">
                @error('name')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
            </div>

            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Deskripsi</label>
                <textarea name="description" rows="2"
                          class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                          placeholder="Deskripsi singkat paket (opsional)">{{ old('description') }}</textarea>
            </div>

            <div class="grid grid-cols-2 gap-5">
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1.5">Tipe Koneksi <span class="text-red-500">*</span></label>
                    <select name="type" required class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                        <option value="pppoe" {{ old('type') === 'pppoe' ? 'selected' : '' }}>PPPoE</option>
                        <option value="static" {{ old('type') === 'static' ? 'selected' : '' }}>Static IP</option>
                        <option value="hotspot" {{ old('type') === 'hotspot' ? 'selected' : '' }}>Hotspot</option>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1.5">Siklus Billing (bulan) <span class="text-red-500">*</span></label>
                    <input type="number" name="billing_cycle" value="{{ old('billing_cycle', 1) }}" min="1" required
                           class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
            </div>

            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Harga (Rp) <span class="text-red-500">*</span></label>
                <div class="relative">
                    <span class="absolute left-4 top-1/2 -translate-y-1/2 text-gray-400 text-sm font-medium">Rp</span>
                    <input type="number" name="price" value="{{ old('price') }}" min="0" step="1000" required
                           class="w-full pl-10 pr-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                           placeholder="200000">
                </div>
                @error('price')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
            </div>

            <div id="regional-field">
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Regional <span class="text-red-500">*</span></label>
                @php
                    $rgData = $regionals->map(fn($r) => [
                        'id'    => $r->id,
                        'label' => $r->name . ($r->code ? ' (' . $r->code . ')' : ''),
                    ])->values();
                @endphp
                {{-- Combobox Regional yang bisa dicari --}}
                <input type="hidden" name="regional_id" id="rgbox_value" value="{{ old('regional_id') }}">
                <div class="relative" id="rgbox_wrap">
                    <button type="button" onclick="rgboxToggle()" id="rgbox_trigger"
                            class="w-full flex items-center justify-between px-4 py-2.5 border border-gray-300 rounded-xl text-sm bg-white hover:border-blue-400 focus:outline-none focus:ring-2 focus:ring-blue-500 transition-colors @error('regional_id') border-red-400 @enderror">
                        <span id="rgbox_label" class="text-gray-500 truncate">-- Pilih Regional --</span>
                        <i class="fas fa-chevron-down text-gray-400 text-xs flex-shrink-0 ml-2 transition-transform duration-200" id="rgbox_chevron"></i>
                    </button>
                    <div id="rgbox_dropdown" class="hidden absolute z-20 top-full left-0 right-0 mt-1 bg-white border border-gray-200 rounded-xl shadow-lg overflow-hidden">
                        <div class="p-2 border-b border-gray-100">
                            <div class="relative">
                                <i class="fas fa-search text-gray-300 text-xs absolute left-3 top-1/2 -translate-y-1/2"></i>
                                <input type="text" id="rgbox_search" oninput="rgboxRender(this.value)" placeholder="Cari regional…"
                                       class="w-full pl-8 pr-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                            </div>
                        </div>
                        <div id="rgbox_list" class="max-h-56 overflow-y-auto divide-y divide-gray-50"></div>
                    </div>
                </div>
                @error('regional_id')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
            </div>

            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Mikrotik Profile PPPoE <span class="text-red-500">*</span></label>
                @php
                    $ppfData = $pppoeProfiles->map(fn($p) => [
                        'name'  => $p->name,
                        'label' => $p->name . ' — ↑' . $p->rate_limit_up . ' / ↓' . $p->rate_limit_down,
                    ])->values();
                @endphp
                <div class="flex gap-2 items-stretch">
                    {{-- Combobox profile PPPoE yang bisa dicari --}}
                    <input type="hidden" name="mikrotik_profile" id="pkg_pppoe_value" value="{{ old('mikrotik_profile') }}">
                    <div class="relative flex-1" id="ppf_wrap">
                        <button type="button" onclick="ppfToggle()" id="ppf_trigger"
                                class="w-full flex items-center justify-between px-4 py-2.5 border border-gray-300 rounded-xl text-sm bg-white hover:border-blue-400 focus:outline-none focus:ring-2 focus:ring-blue-500 transition-colors font-mono">
                            <span id="ppf_label" class="text-gray-500 truncate">-- Pilih Profile --</span>
                            <i class="fas fa-chevron-down text-gray-400 text-xs transition-transform duration-200 flex-shrink-0 ml-2" id="ppf_chevron"></i>
                        </button>
                        <div id="ppf_dropdown" class="hidden absolute z-20 top-full left-0 right-0 mt-1 bg-white border border-gray-200 rounded-xl shadow-lg overflow-hidden">
                            <div class="p-2 border-b border-gray-100">
                                <div class="relative">
                                    <i class="fas fa-search text-gray-300 text-xs absolute left-3 top-1/2 -translate-y-1/2"></i>
                                    <input type="text" id="ppf_search" oninput="ppfRender(this.value)" placeholder="Cari profile…"
                                           class="w-full pl-8 pr-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                                </div>
                            </div>
                            <div id="ppf_list" class="max-h-56 overflow-y-auto divide-y divide-gray-50"></div>
                        </div>
                    </div>
                    <button type="button" onclick="openAddProfileModal()"
                        class="flex-shrink-0 w-9 h-9 flex items-center justify-center bg-blue-50 border border-blue-200 text-blue-600 rounded-xl hover:bg-blue-100 transition-colors"
                        title="Tambah Profile PPPoE baru">
                        <i class="fas fa-plus text-xs"></i>
                    </button>
                </div>
                @if($pppoeProfiles->isEmpty())
                <p class="text-xs text-gray-400 mt-1">Belum ada profile. Klik <span class="text-blue-500 font-medium">+</span> untuk tambah profile baru.</p>
                @else
                <p class="text-xs text-gray-400 mt-1">Profile akan digunakan saat user PPPoE dibuat di Mikrotik.</p>
                @endif
            </div>

            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">
                    Limit / Keterangan Kecepatan
                    <span class="text-gray-400 font-normal text-xs ml-1">(ditampilkan di landing page)</span>
                </label>
                <input type="text" name="speed_limit" value="{{ old('speed_limit') }}"
                       placeholder="Contoh: Up to 50 Mbps / Unlimited"
                       class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>

            <div class="space-y-2">
                <div class="flex items-center gap-3 p-3 bg-gray-50 rounded-xl">
                    <input type="checkbox" name="is_active" id="is_active" value="1" class="w-4 h-4 text-blue-600 rounded" {{ old('is_active', true) ? 'checked' : '' }}>
                    <label for="is_active" class="text-sm font-medium text-gray-700">Paket Aktif (dapat dipilih pelanggan)</label>
                </div>
                <div class="flex items-start gap-3 p-3 bg-emerald-50 border border-emerald-200 rounded-xl">
                    <input type="checkbox" name="is_official" id="is_official" value="1" class="mt-0.5 w-4 h-4 text-emerald-600 rounded" {{ old('is_official') ? 'checked' : '' }}
                           onchange="toggleRegionalField()">
                    <label for="is_official" class="text-sm text-gray-700 flex-1">
                        <span class="font-medium flex items-center gap-2">
                            <i class="fas fa-certificate text-emerald-600 text-xs"></i> Paket Official (untuk semua reseller)
                        </span>
                        <span class="block text-[11px] text-gray-500 mt-0.5">
                            Saat dicentang, paket berlaku untuk SEMUA reseller & regional — <strong>tanpa perlu memilih Regional</strong> (kolom Regional disembunyikan). Profile MikroTik-nya langsung di-sync ke MikroTik reseller.
                        </span>
                    </label>
                </div>
                <div class="flex items-center gap-3 p-3 bg-purple-50 rounded-xl">
                    <input type="checkbox" name="show_on_landing" id="show_on_landing" value="1" class="w-4 h-4 text-purple-600 rounded" {{ old('show_on_landing') ? 'checked' : '' }}>
                    <label for="show_on_landing" class="text-sm font-medium text-gray-700 flex items-center gap-2">
                        <i class="fas fa-globe text-purple-500 text-xs"></i>
                        Tampilkan di Landing Page
                    </label>
                </div>
            </div>

        </div>

        <div class="flex items-center justify-end gap-3">
            <a href="{{ route('packages.index') }}" class="px-6 py-2.5 bg-white text-gray-700 text-sm font-medium rounded-xl border border-gray-200 hover:bg-gray-50">Batal</a>
            <button type="submit" class="inline-flex items-center gap-2 px-6 py-2.5 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700 transition-colors">
                <i class="fas fa-save"></i> Simpan Paket
            </button>
        </div>
    </form>
</div>

{{-- Modal Tambah Profile PPPoE --}}
<div id="add-profile-modal" class="hidden fixed inset-0 flex items-center justify-center p-4" style="z-index:9999;background:rgba(0,0,0,0.5)">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-2xl max-h-[92vh] flex flex-col">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100 flex-shrink-0">
            <h3 class="font-bold text-gray-800">
                <i class="fas fa-sliders mr-2 text-blue-600"></i>Tambah Profile PPPoE
            </h3>
            <button type="button" onclick="closeAddProfileModal()" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
        </div>
        <div class="overflow-y-auto flex-1">
        <div class="p-6 space-y-5">
            <div id="apm-error" class="hidden p-3 bg-red-50 border border-red-200 rounded-xl text-sm text-red-700"></div>

            {{-- Nama --}}
            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Nama Profile <span class="text-red-500">*</span></label>
                <input type="text" id="apm_name" required
                       class="w-full px-3 py-2.5 border border-gray-300 rounded-xl text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-500"
                       placeholder="Contoh: paket-10mbps">
                <p class="text-xs text-gray-400 mt-1">Harus sama persis dengan nama profile di Mikrotik.</p>
            </div>

            {{-- Max Limit --}}
            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">
                    Max Limit <span class="text-red-500">*</span>
                    <span class="ml-1 text-xs font-normal text-gray-400">— kecepatan maksimal</span>
                </label>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <span class="text-xs text-gray-500 mb-1 block">Upload (Tx) <span class="text-red-400">*</span></span>
                        <div class="flex rounded-xl overflow-hidden border border-gray-300 focus-within:ring-2 focus-within:ring-blue-500">
                            <input type="text" id="apm_up" required
                                   class="flex-1 px-3 py-2.5 text-sm font-mono focus:outline-none"
                                   placeholder="10M">
                            <span class="px-3 py-2.5 bg-gray-50 text-gray-500 text-xs border-l border-gray-300">Tx</span>
                        </div>
                    </div>
                    <div>
                        <span class="text-xs text-gray-500 mb-1 block">Download (Rx) <span class="text-red-400">*</span></span>
                        <div class="flex rounded-xl overflow-hidden border border-gray-300 focus-within:ring-2 focus-within:ring-blue-500">
                            <input type="text" id="apm_down" required
                                   class="flex-1 px-3 py-2.5 text-sm font-mono focus:outline-none"
                                   placeholder="10M">
                            <span class="px-3 py-2.5 bg-gray-50 text-gray-500 text-xs border-l border-gray-300">Rx</span>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Burst --}}
            <div class="border border-orange-100 bg-orange-50/60 rounded-xl p-4 space-y-3">
                <p class="text-xs font-semibold text-orange-700 flex items-center gap-2">
                    <i class="fas fa-bolt"></i> Burst
                    <span class="font-normal text-orange-500">— kecepatan sementara saat awal koneksi</span>
                </p>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <span class="text-xs text-gray-600 mb-1 block">Burst Limit Upload <span class="text-red-400">*</span></span>
                        <div class="flex rounded-xl overflow-hidden border border-orange-200 bg-white focus-within:ring-2 focus-within:ring-orange-400">
                            <input type="text" id="apm_burst_up" required
                                   class="flex-1 px-3 py-2 text-sm font-mono focus:outline-none"
                                   placeholder="20M">
                            <span class="px-3 py-2 bg-orange-50 text-gray-500 text-xs border-l border-orange-200">Tx</span>
                        </div>
                    </div>
                    <div>
                        <span class="text-xs text-gray-600 mb-1 block">Burst Limit Download <span class="text-red-400">*</span></span>
                        <div class="flex rounded-xl overflow-hidden border border-orange-200 bg-white focus-within:ring-2 focus-within:ring-orange-400">
                            <input type="text" id="apm_burst_down" required
                                   class="flex-1 px-3 py-2 text-sm font-mono focus:outline-none"
                                   placeholder="20M">
                            <span class="px-3 py-2 bg-orange-50 text-gray-500 text-xs border-l border-orange-200">Rx</span>
                        </div>
                    </div>
                    <div>
                        <span class="text-xs text-gray-600 mb-1 block">Burst Threshold Upload <span class="text-red-400">*</span></span>
                        <div class="flex rounded-xl overflow-hidden border border-orange-200 bg-white focus-within:ring-2 focus-within:ring-orange-400">
                            <input type="text" id="apm_thresh_up" required
                                   class="flex-1 px-3 py-2 text-sm font-mono focus:outline-none"
                                   placeholder="8M">
                            <span class="px-3 py-2 bg-orange-50 text-gray-500 text-xs border-l border-orange-200">Tx</span>
                        </div>
                    </div>
                    <div>
                        <span class="text-xs text-gray-600 mb-1 block">Burst Threshold Download <span class="text-red-400">*</span></span>
                        <div class="flex rounded-xl overflow-hidden border border-orange-200 bg-white focus-within:ring-2 focus-within:ring-orange-400">
                            <input type="text" id="apm_thresh_down" required
                                   class="flex-1 px-3 py-2 text-sm font-mono focus:outline-none"
                                   placeholder="8M">
                            <span class="px-3 py-2 bg-orange-50 text-gray-500 text-xs border-l border-orange-200">Rx</span>
                        </div>
                    </div>
                    <div class="col-span-2">
                        <span class="text-xs text-gray-600 mb-1 block">Burst Time (detik) <span class="text-red-400">*</span></span>
                        <div class="flex rounded-xl overflow-hidden border border-orange-200 bg-white focus-within:ring-2 focus-within:ring-orange-400 max-w-[180px]">
                            <input type="text" id="apm_burst_time" required
                                   class="flex-1 px-3 py-2 text-sm font-mono focus:outline-none"
                                   placeholder="8">
                            <span class="px-3 py-2 bg-orange-50 text-gray-500 text-xs border-l border-orange-200">detik</span>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Priority & Limit At --}}
            <div class="border border-indigo-100 bg-indigo-50/50 rounded-xl p-4 space-y-3">
                <p class="text-xs font-semibold text-indigo-700 flex items-center gap-2">
                    <i class="fas fa-layer-group"></i> Priority & Limit At
                    <span class="font-normal text-indigo-500">— antrian dan bandwidth minimum</span>
                </p>
                <div class="grid grid-cols-2 gap-3">
                    <div class="col-span-2 sm:col-span-1">
                        <span class="text-xs text-gray-600 mb-1 block">
                            Priority <span class="text-red-400">*</span>
                            <span class="text-gray-400 font-normal ml-1">1 = tertinggi, 8 = terendah</span>
                        </span>
                        <select id="apm_priority" required
                                class="w-full px-3 py-2.5 border border-indigo-200 rounded-xl text-sm font-mono focus:outline-none focus:ring-2 focus:ring-indigo-400 bg-white">
                            <option value="">— Pilih Priority —</option>
                            <option value="1">1 — Tertinggi</option>
                            <option value="2">2</option>
                            <option value="3">3</option>
                            <option value="4">4</option>
                            <option value="5">5</option>
                            <option value="6">6</option>
                            <option value="7">7</option>
                            <option value="8">8 — Terendah (default)</option>
                        </select>
                    </div>
                    <div class="col-span-2 sm:col-span-1 hidden sm:block"></div>
                    <div>
                        <span class="text-xs text-gray-600 mb-1 block">
                            Limit At Upload <span class="text-red-400">*</span>
                            <span class="text-gray-400 font-normal">(bandwidth min)</span>
                        </span>
                        <div class="flex rounded-xl overflow-hidden border border-indigo-200 bg-white focus-within:ring-2 focus-within:ring-indigo-400">
                            <input type="text" id="apm_limit_at_up" required
                                   class="flex-1 px-3 py-2 text-sm font-mono focus:outline-none"
                                   placeholder="1M">
                            <span class="px-3 py-2 bg-indigo-50 text-gray-500 text-xs border-l border-indigo-200">Tx</span>
                        </div>
                    </div>
                    <div>
                        <span class="text-xs text-gray-600 mb-1 block">
                            Limit At Download <span class="text-red-400">*</span>
                            <span class="text-gray-400 font-normal">(bandwidth min)</span>
                        </span>
                        <div class="flex rounded-xl overflow-hidden border border-indigo-200 bg-white focus-within:ring-2 focus-within:ring-indigo-400">
                            <input type="text" id="apm_limit_at_down" required
                                   class="flex-1 px-3 py-2 text-sm font-mono focus:outline-none"
                                   placeholder="1M">
                            <span class="px-3 py-2 bg-indigo-50 text-gray-500 text-xs border-l border-indigo-200">Rx</span>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Alamat & Pool --}}
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1.5">Local Address <span class="text-red-500">*</span></label>
                    <input type="text" id="apm_local" required
                           class="w-full px-3 py-2.5 border border-gray-300 rounded-xl text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-500"
                           placeholder="Kosongkan jika default">
                </div>
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1.5">Remote Address / Pool <span class="text-red-500">*</span></label>
                    <div class="flex items-center gap-1.5">
                        <select id="apm_remote" required
                                class="flex-1 px-3 py-2.5 border border-gray-300 rounded-xl text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                            <option value="">— Pilih Pool —</option>
                            @foreach($ipPools->pluck('name')->unique() as $pn)
                            <option value="{{ $pn }}">{{ $pn }}</option>
                            @endforeach
                        </select>
                        <button type="button" onclick="pkgOpenPoolModal()" title="Tambah IP Pool baru"
                                class="flex-shrink-0 w-9 h-9 flex items-center justify-center bg-blue-50 hover:bg-blue-100 text-blue-600 border border-blue-200 rounded-xl transition-colors">
                            <i class="fas fa-plus text-xs"></i>
                        </button>
                    </div>
                </div>
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1.5">Session Timeout <span class="text-red-500">*</span></label>
                    <input type="text" id="apm_session" required
                           class="w-full px-3 py-2.5 border border-gray-300 rounded-xl text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-500"
                           placeholder="0 = unlimited, e.g. 1d">
                </div>
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1.5">Idle Timeout <span class="text-red-500">*</span></label>
                    <input type="text" id="apm_idle" required
                           class="w-full px-3 py-2.5 border border-gray-300 rounded-xl text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-500"
                           placeholder="0 = unlimited">
                </div>
            </div>

            {{-- Deskripsi --}}
            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Deskripsi</label>
                <input type="text" id="apm_desc"
                       class="w-full px-3 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                       placeholder="Keterangan opsional">
            </div>

            {{-- Sinkron ke MikroTik --}}
            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Sinkron ke MikroTik</label>
                <div class="relative" id="apm_mt_wrap">
                    <button type="button" onclick="apmMtToggle()" id="apm_mt_trigger"
                            class="w-full flex items-center justify-between px-3 py-2.5 border border-gray-300 rounded-xl text-sm bg-white hover:border-blue-400 focus:outline-none focus:ring-2 focus:ring-blue-500 transition-colors">
                        <span id="apm_mt_label" class="text-gray-500 text-sm">Semua MikroTik aktif ({{ $mikrotikDevices->count() }})</span>
                        <i class="fas fa-chevron-down text-gray-400 text-xs transition-transform duration-200" id="apm_mt_chevron"></i>
                    </button>
                    <div id="apm_mt_dropdown" class="hidden absolute z-10 top-full left-0 right-0 mt-1 bg-white border border-gray-200 rounded-xl shadow-lg overflow-hidden">
                        <div class="max-h-48 overflow-y-auto divide-y divide-gray-100">
                            <label class="flex items-center gap-2.5 px-3 py-2.5 hover:bg-blue-50 cursor-pointer bg-gray-50">
                                <input type="checkbox" id="apm_mt_all" class="w-4 h-4 text-blue-600 rounded" checked
                                       onchange="apmMtToggleAll(this.checked)">
                                <span class="text-sm font-semibold text-gray-700">Semua MikroTik aktif ({{ $mikrotikDevices->count() }})</span>
                            </label>
                            @forelse($mikrotikDevices as $d)
                            <label class="flex items-center gap-2.5 px-3 py-2.5 hover:bg-blue-50 cursor-pointer">
                                <input type="checkbox" value="{{ $d->id }}"
                                       class="apm-mt-cb w-4 h-4 text-blue-600 rounded" checked onchange="apmMtUpdateLabel()">
                                <div class="min-w-0">
                                    <p class="text-sm text-gray-700 leading-tight">{{ $d->name }}</p>
                                    <p class="text-xs text-gray-400 font-mono">{{ $d->host }}</p>
                                </div>
                            </label>
                            @empty
                            <p class="text-sm text-gray-400 px-3 py-2.5 italic">Belum ada MikroTik aktif.</p>
                            @endforelse
                        </div>
                    </div>
                </div>
            </div>

            {{-- Rate-limit preview --}}
            <div class="bg-gray-900 rounded-xl px-4 py-3">
                <p class="text-xs text-gray-400 mb-1 font-mono uppercase tracking-wider">Mikrotik rate-limit preview</p>
                <p id="apm-rl-preview" class="text-sm text-green-400 font-mono break-all">—</p>
            </div>

            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="closeAddProfileModal()"
                        class="px-4 py-2 text-sm text-gray-600 border border-gray-200 rounded-xl hover:bg-gray-50">Batal</button>
                <button type="button" onclick="submitAddProfile()" id="apm_submit_btn"
                        style="background-color:#2563eb;color:#fff;"
                        class="px-5 py-2 text-sm rounded-xl font-semibold hover:opacity-90">
                    <i class="fas fa-save mr-1"></i><span id="apm_submit_text">Simpan & Sync</span>
                </button>
            </div>
        </div>
        </div>
    </div>
</div>

{{-- Mini Modal: Tambah IP Pool --}}
<div id="pkg-pool-modal" class="hidden fixed inset-0 flex items-center justify-center p-4" style="z-index:10002;background:rgba(0,0,0,0.45)">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-sm">
        <div class="flex items-center justify-between px-5 py-3.5 border-b border-gray-100">
            <h3 class="font-bold text-gray-800 text-sm"><i class="fas fa-network-wired mr-2 text-blue-600"></i>Tambah IP Pool</h3>
            <button type="button" onclick="pkgClosePoolModal()" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
        </div>
        <form onsubmit="pkgSubmitPoolQuick(event)" class="p-5 space-y-3">
            <div>
                <label class="block text-xs font-semibold text-gray-600 mb-1">Nama Pool <span class="text-red-500">*</span></label>
                <input type="text" id="pkg_qp_name" name="name" required
                       class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-500"
                       placeholder="contoh: pool-pelanggan">
            </div>
            <div>
                <label class="block text-xs font-semibold text-gray-600 mb-1">Ranges <span class="text-red-500">*</span></label>
                <input type="text" id="pkg_qp_ranges" name="ranges" required
                       class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-500"
                       placeholder="192.168.1.100-192.168.1.200">
            </div>
            <div>
                <label class="block text-xs font-semibold text-gray-600 mb-1">Keterangan</label>
                <input type="text" id="pkg_qp_comment" name="comment"
                       class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                       placeholder="Opsional">
            </div>
            @if($mikrotikDevices->isNotEmpty())
            <div>
                <label class="block text-xs font-semibold text-gray-600 mb-1.5">Sinkron ke MikroTik</label>
                <div class="relative" id="pkg_qp_mt_wrap">
                    <button type="button" onclick="pkgToggleMtDropdown()"
                            class="w-full flex items-center justify-between px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white hover:border-blue-400 focus:outline-none focus:ring-2 focus:ring-blue-500 transition-colors">
                        <span id="pkg_qp_mt_label" class="text-gray-400 text-xs">Pilih MikroTik...</span>
                        <i class="fas fa-chevron-down text-gray-400 text-xs transition-transform duration-200" id="pkg_qp_mt_chevron"></i>
                    </button>
                    <div id="pkg_qp_mt_dropdown" class="hidden absolute z-10 top-full left-0 right-0 mt-1 bg-white border border-gray-200 rounded-lg shadow-lg overflow-hidden">
                        <div class="max-h-44 overflow-y-auto divide-y divide-gray-100">
                            <label class="flex items-center gap-2.5 px-3 py-2 hover:bg-blue-50 cursor-pointer bg-gray-50">
                                <input type="checkbox" id="pkg_qp_mt_all" class="w-3.5 h-3.5 text-blue-600 rounded"
                                       onchange="pkgToggleAllMt(this.checked)">
                                <span class="text-xs font-semibold text-gray-700">Semua MikroTik ({{ $mikrotikDevices->count() }})</span>
                            </label>
                            @foreach($mikrotikDevices as $d)
                            <label class="flex items-center gap-2.5 px-3 py-2 hover:bg-blue-50 cursor-pointer">
                                <input type="checkbox" name="mikrotik_ids[]" value="{{ $d->id }}"
                                       class="pkg-qp-mt-cb w-3.5 h-3.5 text-blue-600 rounded" onchange="pkgUpdateMtLabel()">
                                <span class="text-xs text-gray-700">{{ $d->name }}</span>
                            </label>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>
            @endif
            <div id="pkg_qp_error" class="hidden text-xs text-red-600 bg-red-50 border border-red-200 px-3 py-2 rounded-lg"></div>
            <div class="flex justify-end gap-2 pt-1">
                <button type="button" onclick="pkgClosePoolModal()"
                        class="px-3 py-1.5 text-sm text-gray-600 bg-gray-100 hover:bg-gray-200 rounded-lg">Batal</button>
                <button type="submit" id="pkg_qp_submit"
                        class="px-4 py-1.5 text-sm font-medium text-white bg-blue-600 hover:bg-blue-700 rounded-lg flex items-center gap-1.5">
                    <i class="fas fa-plus text-xs"></i><span>Simpan</span>
                </button>
            </div>
        </form>
    </div>
</div>

@push('scripts')
<script>
// ── Combobox Regional (bisa dicari) ──────────────────────────────────────────
const RGBOX_DATA = @json($rgData);
function rgboxEsc(s){return String(s).replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));}
function rgboxToggle() {
    const dd = document.getElementById('rgbox_dropdown');
    const open = dd.classList.toggle('hidden') === false;
    document.getElementById('rgbox_chevron').style.transform = open ? 'rotate(180deg)' : '';
    if (open) { document.getElementById('rgbox_search').value=''; rgboxRender(''); setTimeout(()=>document.getElementById('rgbox_search').focus(),30); }
}
function rgboxClose() {
    const dd = document.getElementById('rgbox_dropdown');
    if (dd && !dd.classList.contains('hidden')) { dd.classList.add('hidden'); document.getElementById('rgbox_chevron').style.transform=''; }
}
function rgboxRender(term) {
    term = (term||'').toLowerCase().trim();
    const list = document.getElementById('rgbox_list');
    const cur  = document.getElementById('rgbox_value').value;
    const matches = RGBOX_DATA.filter(r => r.label.toLowerCase().includes(term));
    let html = `<button type="button" onclick="rgboxSelect('')" class="w-full text-left px-4 py-2.5 text-sm text-gray-400 hover:bg-blue-50 ${cur===''?'bg-blue-50':''}">-- Pilih Regional --</button>`;
    if (matches.length === 0) {
        html += `<p class="px-4 py-3 text-sm text-gray-400 italic">Tidak ada regional cocok.</p>`;
    } else {
        html += matches.map(r => `<button type="button" onclick="rgboxSelect('${r.id}')" class="w-full text-left px-4 py-2.5 text-sm hover:bg-blue-50 ${String(cur)===String(r.id)?'bg-blue-50 text-blue-700 font-semibold':'text-gray-700'}">${rgboxEsc(r.label)}</button>`).join('');
    }
    list.innerHTML = html;
}
function rgboxSelect(id) {
    document.getElementById('rgbox_value').value = id;
    const label = document.getElementById('rgbox_label');
    const found = RGBOX_DATA.find(r => String(r.id) === String(id));
    if (id && found) { label.textContent = found.label; label.className = 'text-gray-800 truncate'; }
    else { label.textContent = '-- Pilih Regional --'; label.className = 'text-gray-500 truncate'; }
    rgboxClose();
}
document.addEventListener('click', e => { const w=document.getElementById('rgbox_wrap'); if (w && !w.contains(e.target)) rgboxClose(); });
document.addEventListener('DOMContentLoaded', () => rgboxSelect(document.getElementById('rgbox_value').value));

const APM_STORE_URL = "{{ route('pppoe-profiles.store') }}";
const APM_CSRF     = "{{ csrf_token() }}";

// ── Combobox Profile PPPoE (bisa dicari) ─────────────────────────────────────
let PPPOE_PROFILES = @json($ppfData);

function ppfToggle() {
    const dd = document.getElementById('ppf_dropdown');
    const open = dd.classList.toggle('hidden') === false;
    document.getElementById('ppf_chevron').style.transform = open ? 'rotate(180deg)' : '';
    if (open) {
        ppfRender('');
        const s = document.getElementById('ppf_search');
        s.value = '';
        setTimeout(() => s.focus(), 30);
    }
}
function ppfClose() {
    const dd = document.getElementById('ppf_dropdown');
    if (dd && !dd.classList.contains('hidden')) {
        dd.classList.add('hidden');
        document.getElementById('ppf_chevron').style.transform = '';
    }
}
function ppfRender(term) {
    term = (term || '').toLowerCase().trim();
    const list    = document.getElementById('ppf_list');
    const current = document.getElementById('pkg_pppoe_value').value;
    const matches = PPPOE_PROFILES.filter(p => p.label.toLowerCase().includes(term));

    // Pakai data-name + event delegation (bukan inline onclick) supaya nama profile
    // dengan karakter kutip/khusus tidak merusak atribut HTML → item tetap bisa diklik.
    let html = `<button type="button" data-ppf="" class="ppf-item w-full text-left px-4 py-2.5 text-sm text-gray-400 hover:bg-blue-50 ${current === '' ? 'bg-blue-50' : ''}">
        -- Pilih Profile --</button>`;

    if (matches.length === 0) {
        html += `<p class="px-4 py-3 text-sm text-gray-400 italic">Tidak ada profile cocok.</p>`;
    } else {
        html += matches.map(p => `<button type="button" data-ppf="${ppfEsc(p.name)}"
            class="ppf-item w-full text-left px-4 py-2.5 text-sm font-mono hover:bg-blue-50 ${current === p.name ? 'bg-blue-50 text-blue-700 font-semibold' : 'text-gray-700'}">
            ${ppfEsc(p.label)}</button>`).join('');
    }
    list.innerHTML = html;
}
// Event delegation untuk klik item profile (robust terhadap karakter khusus di nama).
document.getElementById('ppf_list').addEventListener('click', e => {
    const b = e.target.closest('.ppf-item');
    if (b) ppfSelect(b.dataset.ppf || '');
});
function ppfSelect(name) {
    document.getElementById('pkg_pppoe_value').value = name;
    const label = document.getElementById('ppf_label');
    const found = PPPOE_PROFILES.find(p => p.name === name);
    if (name && found) {
        label.textContent = found.label;
        label.className = 'text-gray-800 truncate';
    } else {
        label.textContent = '-- Pilih Profile --';
        label.className = 'text-gray-500 truncate';
    }
    ppfClose();
}
function ppfEsc(s) {
    return String(s).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
}
document.addEventListener('click', e => {
    const wrap = document.getElementById('ppf_wrap');
    if (wrap && !wrap.contains(e.target)) ppfClose();
});
// Pulihkan pilihan lama (old input) saat halaman dimuat
document.addEventListener('DOMContentLoaded', () => ppfSelect(document.getElementById('pkg_pppoe_value').value));

function apmVal(id) {
    const el = document.getElementById(id);
    return el ? el.value.trim() : '';
}

function apmBuildRateLimit() {
    const up   = apmVal('apm_up');
    const down = apmVal('apm_down');
    if (!up || !down) return '—';

    let rl = `${up}/${down}`;

    const bUp    = apmVal('apm_burst_up');
    const bDown  = apmVal('apm_burst_down');
    const tUp    = apmVal('apm_thresh_up');
    const tDown  = apmVal('apm_thresh_down');
    const bt     = apmVal('apm_burst_time');
    const prio   = apmVal('apm_priority');
    const laUp   = apmVal('apm_limit_at_up');
    const laDown = apmVal('apm_limit_at_down');

    const hasBurst    = bUp || bDown;
    const hasPriority = prio !== '';
    const hasLimitAt  = laUp || laDown;

    if (hasBurst || hasPriority || hasLimitAt) {
        rl += ` ${bUp||'0'}/${bDown||'0'} ${tUp||'0'}/${tDown||'0'} ${bt||'0'}/${bt||'0'}`;
    }
    if (hasPriority || hasLimitAt) {
        rl += ` ${prio || '8'}`;
    }
    if (hasLimitAt) {
        rl += ` ${laUp||'0'}/${laDown||'0'}`;
    }
    return rl;
}

function apmUpdatePreview() {
    document.getElementById('apm-rl-preview').textContent = apmBuildRateLimit();
}

['apm_up','apm_down','apm_burst_up','apm_burst_down','apm_thresh_up','apm_thresh_down',
 'apm_burst_time','apm_priority','apm_limit_at_up','apm_limit_at_down'].forEach(id => {
    const el = document.getElementById(id);
    if (el) {
        el.addEventListener('input', apmUpdatePreview);
        if (el.tagName === 'SELECT') el.addEventListener('change', apmUpdatePreview);
    }
});

function openAddProfileModal() {
    document.getElementById('add-profile-modal').classList.remove('hidden');
    document.getElementById('apm_name').focus();
    apmMtUpdateLabel();
    apmUpdatePreview();
}

function closeAddProfileModal() {
    document.getElementById('add-profile-modal').classList.add('hidden');
    document.getElementById('apm-error').classList.add('hidden');
    ['apm_name','apm_up','apm_down','apm_burst_up','apm_burst_down','apm_thresh_up',
     'apm_thresh_down','apm_burst_time','apm_limit_at_up','apm_limit_at_down',
     'apm_local','apm_session','apm_idle','apm_desc'].forEach(id => {
        const el = document.getElementById(id);
        if (el) el.value = '';
    });
    const remote = document.getElementById('apm_remote');
    if (remote) remote.value = '';
    const prio = document.getElementById('apm_priority');
    if (prio) prio.value = '';
    const allCb = document.getElementById('apm_mt_all');
    if (allCb) {
        allCb.checked = true;
        document.querySelectorAll('.apm-mt-cb').forEach(cb => cb.checked = true);
        apmMtUpdateLabel();
    }
    document.getElementById('apm_mt_dropdown')?.classList.add('hidden');
    const ch = document.getElementById('apm_mt_chevron');
    if (ch) ch.style.transform = '';
    document.getElementById('apm-rl-preview').textContent = '—';
}

function apmMtToggle() {
    const dd = document.getElementById('apm_mt_dropdown');
    const ch = document.getElementById('apm_mt_chevron');
    if (!dd) return;
    const hidden = dd.classList.toggle('hidden');
    if (ch) ch.style.transform = hidden ? '' : 'rotate(180deg)';
}

function apmMtClose() {
    const dd = document.getElementById('apm_mt_dropdown');
    if (dd && !dd.classList.contains('hidden')) {
        dd.classList.add('hidden');
        const ch = document.getElementById('apm_mt_chevron');
        if (ch) ch.style.transform = '';
    }
}

function apmMtToggleAll(checked) {
    document.querySelectorAll('.apm-mt-cb').forEach(cb => cb.checked = checked);
    apmMtUpdateLabel();
}

function apmMtUpdateLabel() {
    const total   = document.querySelectorAll('.apm-mt-cb').length;
    const checked = document.querySelectorAll('.apm-mt-cb:checked').length;
    const allBox  = document.getElementById('apm_mt_all');
    const label   = document.getElementById('apm_mt_label');
    if (!label) return;
    if (allBox) allBox.checked = checked === total && total > 0;
    if (checked === 0)          label.textContent = 'Pilih MikroTik...';
    else if (checked === total) label.textContent = `Semua MikroTik aktif (${total})`;
    else                        label.textContent = `${checked} dari ${total} dipilih`;
}

document.addEventListener('click', function(e) {
    const wrap = document.getElementById('apm_mt_wrap');
    if (wrap && !wrap.contains(e.target)) apmMtClose();
});

async function submitAddProfile() {
    const errEl = document.getElementById('apm-error');
    errEl.classList.add('hidden');

    const required = [
        ['apm_name',        'Nama Profile'],
        ['apm_up',          'Rate Limit Up'],
        ['apm_down',        'Rate Limit Down'],
        ['apm_burst_up',    'Burst Limit Upload'],
        ['apm_burst_down',  'Burst Limit Download'],
        ['apm_thresh_up',   'Burst Threshold Upload'],
        ['apm_thresh_down', 'Burst Threshold Download'],
        ['apm_burst_time',  'Burst Time'],
        ['apm_priority',    'Priority'],
        ['apm_limit_at_up', 'Limit At Upload'],
        ['apm_limit_at_down','Limit At Download'],
        ['apm_local',       'Local Address'],
        ['apm_remote',      'Remote Address / Pool'],
        ['apm_session',     'Session Timeout'],
        ['apm_idle',        'Idle Timeout'],
    ];

    const missing = required.filter(([id]) => !apmVal(id)).map(([, label]) => label);
    if (missing.length) {
        errEl.textContent = 'Kolom wajib belum diisi: ' + missing.join(', ') + '.';
        errEl.classList.remove('hidden');
        return;
    }

    const btn = document.getElementById('apm_submit_btn');
    const txt = document.getElementById('apm_submit_text');
    btn.disabled = true;
    txt.textContent = 'Menyimpan...';

    const body = new FormData();
    body.append('_token', APM_CSRF);
    body.append('name',           apmVal('apm_name'));
    body.append('rate_limit_up',  apmVal('apm_up'));
    body.append('rate_limit_down',apmVal('apm_down'));

    const extras = {
        apm_burst_up:     'burst_limit_up',
        apm_burst_down:   'burst_limit_down',
        apm_thresh_up:    'burst_threshold_up',
        apm_thresh_down:  'burst_threshold_down',
        apm_burst_time:   'burst_time',
        apm_limit_at_up:  'limit_at_up',
        apm_limit_at_down:'limit_at_down',
        apm_local:        'local_address',
        apm_remote:       'remote_address',
        apm_session:      'session_timeout',
        apm_idle:         'idle_timeout',
        apm_desc:         'description',
    };
    for (const [id, key] of Object.entries(extras)) {
        const val = apmVal(id);
        if (val) body.append(key, val);
    }
    const prio = document.getElementById('apm_priority')?.value;
    if (prio) body.append('priority', prio);
    const remote = document.getElementById('apm_remote')?.value;
    if (remote) body.append('remote_address', remote);

    const checkedMt = document.querySelectorAll('.apm-mt-cb:checked');
    const totalMt   = document.querySelectorAll('.apm-mt-cb').length;
    if (checkedMt.length > 0 && checkedMt.length < totalMt) {
        checkedMt.forEach(cb => body.append('mikrotik_ids[]', cb.value));
    }

    try {
        const res  = await fetch(APM_STORE_URL, {
            method: 'POST',
            headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': APM_CSRF },
            body,
        });
        const json = await res.json();

        if (!res.ok) {
            const msgs = json.errors ? Object.values(json.errors).flat().join(' ') : (json.message || 'Terjadi kesalahan.');
            errEl.textContent = msgs;
            errEl.classList.remove('hidden');
            return;
        }

        // Masukkan profile baru ke combobox lalu pilih otomatis
        if (!PPPOE_PROFILES.some(p => p.name === json.name)) {
            PPPOE_PROFILES.push({ name: json.name, label: json.display || json.name });
        }
        ppfSelect(json.name);

        closeAddProfileModal();
    } catch (e) {
        errEl.textContent = 'Gagal menghubungi server.';
        errEl.classList.remove('hidden');
    } finally {
        btn.disabled = false;
        txt.textContent = 'Simpan & Sync';
    }
}

// ── Quick Add IP Pool ─────────────────────────────────────────────────────────
function pkgOpenPoolModal() {
    ['pkg_qp_name','pkg_qp_ranges','pkg_qp_comment'].forEach(id => {
        const el = document.getElementById(id); if (el) el.value = '';
    });
    document.querySelectorAll('.pkg-qp-mt-cb, #pkg_qp_mt_all').forEach(cb => cb.checked = false);
    pkgUpdateMtLabel();
    pkgCloseMtDropdown();
    document.getElementById('pkg_qp_error').classList.add('hidden');
    document.getElementById('pkg-pool-modal').classList.remove('hidden');
    setTimeout(() => document.getElementById('pkg_qp_name').focus(), 50);
}

function pkgClosePoolModal() {
    document.getElementById('pkg-pool-modal').classList.add('hidden');
}

function pkgToggleMtDropdown() {
    const dd = document.getElementById('pkg_qp_mt_dropdown');
    const ch = document.getElementById('pkg_qp_mt_chevron');
    if (!dd) return;
    const hidden = dd.classList.toggle('hidden');
    if (ch) ch.style.transform = hidden ? '' : 'rotate(180deg)';
}

function pkgCloseMtDropdown() {
    const dd = document.getElementById('pkg_qp_mt_dropdown');
    if (dd) {
        dd.classList.add('hidden');
        const ch = document.getElementById('pkg_qp_mt_chevron');
        if (ch) ch.style.transform = '';
    }
}

function pkgToggleAllMt(checked) {
    document.querySelectorAll('.pkg-qp-mt-cb').forEach(cb => cb.checked = checked);
    pkgUpdateMtLabel();
}

function pkgUpdateMtLabel() {
    const total   = document.querySelectorAll('.pkg-qp-mt-cb').length;
    const checked = document.querySelectorAll('.pkg-qp-mt-cb:checked').length;
    const el      = document.getElementById('pkg_qp_mt_label');
    const allCb   = document.getElementById('pkg_qp_mt_all');
    if (!el) return;
    if (allCb) allCb.checked = total > 0 && checked === total;
    if (checked === 0)        { el.textContent = 'Pilih MikroTik...';                el.className = 'text-gray-400 text-xs'; }
    else if (checked===total) { el.textContent = `Semua MikroTik (${total})`;        el.className = 'text-blue-700 text-xs font-medium'; }
    else                      { el.textContent = `${checked} dari ${total} dipilih`; el.className = 'text-blue-700 text-xs font-medium'; }
}

document.addEventListener('click', function(e) {
    const wrap = document.getElementById('pkg_qp_mt_wrap');
    if (wrap && !wrap.contains(e.target)) pkgCloseMtDropdown();
});

async function pkgSubmitPoolQuick(e) {
    e.preventDefault();
    const btn   = document.getElementById('pkg_qp_submit');
    const errEl = document.getElementById('pkg_qp_error');
    const label = btn.querySelector('span');
    btn.disabled = true; label.textContent = 'Menyimpan...';
    errEl.classList.add('hidden');

    const fd = new FormData(e.target);
    try {
        const res  = await fetch('{{ route("ip-pools.store") }}', {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': APM_CSRF, 'Accept': 'application/json' },
            body: fd,
        });
        const json = await res.json();
        if (res.ok && json.success) {
            const sel = document.getElementById('apm_remote');
            if (![...sel.options].some(o => o.value === json.name)) {
                sel.add(new Option(json.name, json.name));
            }
            sel.value = json.name;
            pkgClosePoolModal();
        } else {
            const msg = json.errors ? Object.values(json.errors).flat().join(' ') : (json.message || 'Terjadi kesalahan.');
            errEl.textContent = msg; errEl.classList.remove('hidden');
        }
    } catch {
        errEl.textContent = 'Terjadi kesalahan jaringan.'; errEl.classList.remove('hidden');
    } finally {
        btn.disabled = false; label.textContent = 'Simpan';
    }
}

// Paket Official → sembunyikan kolom Regional (paket official berlaku semua regional).
function toggleRegionalField() {
    const official = document.getElementById('is_official')?.checked;
    const field    = document.getElementById('regional-field');
    if (field) field.classList.toggle('hidden', !!official);
    // Kosongkan pilihan regional saat official agar tak ikut terkirim.
    if (official && typeof rgboxSelect === 'function') rgboxSelect('');
}
document.addEventListener('DOMContentLoaded', toggleRegionalField);
</script>
@endpush
@endsection
