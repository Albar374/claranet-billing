@extends('layouts.app')
@php $kemitraanMode = $kemitraanMode ?? false; @endphp
@section('title', $kemitraanMode ? 'Pelanggan Reseller' : 'Data Pelanggan')
@section('breadcrumb')
@if($kemitraanMode)
<span class="text-gray-400"><i class="fas fa-handshake mr-1"></i> Kemitraan</span>
<span class="mx-1 text-gray-300">/</span>
<span class="text-gray-700">Pelanggan</span>
@else
<span class="text-gray-400"><i class="fas fa-users mr-1"></i> Pelanggan</span>
@endif
@endsection

@section('content')
@push('styles')
<style>
    /* Filter pelanggan 1 baris: perkecil tombol combobox (status/regional/zona/paket)
       agar tinggi seragam dgn kotak search & muat satu baris. */
    #flt_st_trigger, #flt_rg_trigger, #flt_zn_trigger, #flt_pk_trigger {
        padding: 0.375rem 0.5rem !important;
    }
</style>
@endpush
<div class="space-y-5">

    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">{{ $kemitraanMode ? 'Pelanggan Reseller' : 'Data Pelanggan' }}</h1>
            <p class="text-gray-500 text-sm mt-1">{{ $kemitraanMode ? 'Pelanggan yang terdaftar di bawah salah satu reseller' : 'Kelola data pelanggan ISP Anda' }}</p>
        </div>
        {{-- Semua aksi atas dikonsolidasi ke satu tombol titik-tiga. --}}
        <div class="flex items-center gap-2"
             x-data="{open:false}"
             x-show="$store.display.appMode === 'advance'" x-cloak>
            <div class="relative">
                <button @click="open=!open" type="button"
                        class="inline-flex items-center gap-2 px-4 py-2.5 bg-white border border-gray-200 text-gray-700 text-sm font-medium rounded-xl hover:bg-gray-50 transition-colors">
                    <i class="fas fa-ellipsis-vertical"></i> <span class="hidden sm:inline">Aksi</span>
                </button>
                <div x-show="open" @click.away="open=false" x-cloak
                     class="absolute right-0 mt-1 bg-white border border-gray-200 rounded-xl shadow-lg py-1 w-64 z-30 max-h-[70vh] overflow-y-auto">
                    <button type="button" @click="open=false" onclick="refreshPppoe()"
                            class="w-full flex items-center gap-2.5 px-4 py-2.5 text-sm text-gray-700 hover:bg-green-50 hover:text-green-700">
                        <i class="fas fa-wifi w-4"></i> Cek Online
                    </button>
                    <button type="button" @click="open=false" onclick="document.getElementById('modal-sync-isolir').classList.remove('hidden')"
                            class="w-full flex items-center gap-2.5 px-4 py-2.5 text-sm text-amber-600 hover:bg-amber-50">
                        <i class="fas fa-power-off w-4"></i> Sinkron Isolir
                    </button>
                    <button type="button" @click="open=false" onclick="document.getElementById('modal-import').classList.remove('hidden')"
                            class="w-full flex items-center gap-2.5 px-4 py-2.5 text-sm text-green-700 hover:bg-green-50">
                        <i class="fas fa-file-import w-4"></i> Import
                    </button>
                    <a href="{{ ($kemitraanMode ? route('kemitraan.customers.export') : route('customers.export')) . (request()->getQueryString() ? '?'.request()->getQueryString() : '') }}"
                       class="w-full flex items-center gap-2.5 px-4 py-2.5 text-sm text-emerald-700 hover:bg-emerald-50">
                        <i class="fas fa-file-excel w-4"></i> Export
                    </a>
                    <div class="border-t border-gray-100 my-1"></div>
                    @if($kemitraanMode)
                    <div class="px-4 py-2 text-[11px] font-semibold text-gray-500 uppercase">Tambah — Pilih Reseller</div>
                    @forelse(($resellers ?? []) as $r)
                    <a href="{{ route('customers_reseller.create', ['reseller_id' => $r->id]) }}"
                       class="block px-4 py-2 text-sm text-gray-700 hover:bg-blue-50 hover:text-blue-700">
                        <i class="fas fa-handshake mr-1.5 text-purple-500 text-xs"></i>{{ $r->name }}
                    </a>
                    @empty
                    <p class="px-4 py-3 text-xs text-gray-400">Belum ada reseller. <a href="{{ route('kemitraan.reseller.create') }}" class="text-blue-600 hover:underline">Buat reseller dulu</a>.</p>
                    @endforelse
                    @else
                    <a href="{{ route('customers.create') }}"
                       class="w-full flex items-center gap-2.5 px-4 py-2.5 text-sm font-medium text-blue-600 hover:bg-blue-50">
                        <i class="fas fa-plus w-4"></i> Tambah Pelanggan
                    </a>
                    @endif
                </div>
            </div>
        </div>
    </div>

    @if(session('success'))
    <div class="px-4 py-2.5 bg-green-50 border border-green-200 text-green-700 text-sm rounded-xl"><i class="fas fa-check-circle mr-2"></i>{{ session('success') }}</div>
    @endif
    @if(session('error'))
    <div class="px-4 py-2.5 bg-red-50 border border-red-200 text-red-700 text-sm rounded-xl"><i class="fas fa-exclamation-circle mr-2"></i>{{ session('error') }}</div>
    @endif
    {{-- Ringkasan hasil Pindah Router massal (dari reload chunked, diisi via JS) --}}
    <div id="move-router-result" class="hidden px-4 py-2.5 text-sm rounded-xl border"></div>

    @include('partials.mikrotik-sync-status')
    @include('partials.isolir-sync-status')
    @if(session('import_updated') && count(session('import_updated')))
    <div class="bg-emerald-50 border border-emerald-200 rounded-xl p-4">
        <p class="text-sm font-semibold text-emerald-800 mb-2"><i class="fas fa-pen-to-square mr-2"></i>Pelanggan diperbarui (ID sudah ada) — {{ count(session('import_updated')) }}:</p>
        <ul class="space-y-1 max-h-56 overflow-y-auto text-xs text-emerald-700">
            @foreach(session('import_updated') as $upd)
            <li class="flex items-start gap-2"><i class="fas fa-circle-check mt-0.5 shrink-0"></i><span class="min-w-0">{{ $upd }}</span></li>
            @endforeach
        </ul>
    </div>
    @endif
    @if(session('import_errors') && count(session('import_errors')))
    @php
        // Klasifikasi tiap pesan import → warna & ikon berbeda per jenis masalah.
        $classifyImport = function ($msg) {
            $m = mb_strtolower($msg);
            if (str_contains($m, 'pppoe') && str_contains($m, 'sudah dipakai'))
                return ['label' => 'PPPoE Ganda', 'bg' => 'bg-red-50', 'border' => 'border-red-200', 'text' => 'text-red-700', 'badge' => 'bg-red-100 text-red-700', 'icon' => 'fa-user-lock'];
            if (str_contains($m, 'id pelanggan'))
                return ['label' => 'ID Ganda', 'bg' => 'bg-orange-50', 'border' => 'border-orange-200', 'text' => 'text-orange-700', 'badge' => 'bg-orange-100 text-orange-700', 'icon' => 'fa-id-card'];
            if (str_contains($m, 'sales'))
                return ['label' => 'Sales', 'bg' => 'bg-blue-50', 'border' => 'border-blue-200', 'text' => 'text-blue-700', 'badge' => 'bg-blue-100 text-blue-700', 'icon' => 'fa-user-tie'];
            if (str_contains($m, 'alamat yang sama sudah ada'))
                return ['label' => 'Duplikat', 'bg' => 'bg-amber-50', 'border' => 'border-amber-200', 'text' => 'text-amber-700', 'badge' => 'bg-amber-100 text-amber-700', 'icon' => 'fa-clone'];
            if (str_contains($m, 'tidak ditemukan') || str_contains($m, 'beberapa regional'))
                return ['label' => 'Referensi', 'bg' => 'bg-purple-50', 'border' => 'border-purple-200', 'text' => 'text-purple-700', 'badge' => 'bg-purple-100 text-purple-700', 'icon' => 'fa-link-slash'];
            if (str_contains($m, 'ip_address kosong') || str_contains($m, 'static'))
                return ['label' => 'Koneksi', 'bg' => 'bg-cyan-50', 'border' => 'border-cyan-200', 'text' => 'text-cyan-700', 'badge' => 'bg-cyan-100 text-cyan-700', 'icon' => 'fa-ethernet'];
            if (str_contains($m, 'gagal disimpan'))
                return ['label' => 'Gagal Simpan', 'bg' => 'bg-rose-50', 'border' => 'border-rose-200', 'text' => 'text-rose-700', 'badge' => 'bg-rose-100 text-rose-700', 'icon' => 'fa-triangle-exclamation'];
            return ['label' => 'Lainnya', 'bg' => 'bg-gray-50', 'border' => 'border-gray-200', 'text' => 'text-gray-700', 'badge' => 'bg-gray-100 text-gray-700', 'icon' => 'fa-circle-info'];
        };
    @endphp
    <div class="bg-white border border-gray-200 rounded-xl p-4">
        <p class="text-sm font-semibold text-gray-800 mb-2"><i class="fas fa-triangle-exclamation mr-2 text-amber-500"></i>Detail baris yang dilewati / peringatan ({{ count(session('import_errors')) }}):</p>
        <ul class="space-y-1.5 max-h-56 overflow-y-auto">
            @foreach(session('import_errors') as $err)
            @php $c = $classifyImport($err); @endphp
            <li class="flex items-start gap-2 text-xs {{ $c['bg'] }} {{ $c['border'] }} border rounded-lg px-3 py-2 {{ $c['text'] }}">
                <i class="fas {{ $c['icon'] }} mt-0.5 shrink-0"></i>
                <span class="inline-flex items-center px-1.5 py-0.5 rounded {{ $c['badge'] }} text-[10px] font-semibold shrink-0">{{ $c['label'] }}</span>
                <span class="min-w-0">{{ $err }}</span>
            </li>
            @endforeach
        </ul>
    </div>
    @endif

    <!-- Stats — disembunyikan saat Mode Basic -->
    <div class="flex gap-4 overflow-x-auto pb-1"
         x-show="$store.display.appMode === 'advance'" x-cloak>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4 flex items-center gap-3 flex-1 min-w-0 shrink-0">
            <div class="w-10 h-10 bg-green-100 rounded-xl flex items-center justify-center shrink-0"><i class="fas fa-user-check text-green-600"></i></div>
            <div class="min-w-0">
                <p class="text-xs text-gray-500 truncate">Aktif</p>
                <p class="text-xl font-bold text-green-600">{{ $stats['active'] }}</p>
                <p class="text-xs text-gray-400 truncate">pelanggan</p>
            </div>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4 flex items-center gap-3 flex-1 min-w-0 shrink-0">
            <div class="w-10 h-10 bg-orange-100 rounded-xl flex items-center justify-center shrink-0"><i class="fas fa-ban text-orange-600"></i></div>
            <div class="min-w-0">
                <p class="text-xs text-gray-500 truncate">Diisolir</p>
                <p class="text-xl font-bold text-orange-600">{{ $stats['suspended'] }}</p>
                <p class="text-xs text-gray-400 truncate">pelanggan</p>
            </div>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4 flex items-center gap-3 flex-1 min-w-0 shrink-0">
            <div class="w-10 h-10 bg-purple-100 rounded-xl flex items-center justify-center shrink-0"><i class="fas fa-pause-circle text-purple-600"></i></div>
            <div class="min-w-0">
                <p class="text-xs text-gray-500 truncate">Off Sementara</p>
                <p class="text-xl font-bold text-purple-600">{{ $stats['off_sementara'] ?? 0 }}</p>
                <p class="text-xs text-gray-400 truncate">pelanggan</p>
            </div>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4 flex items-center gap-3 flex-1 min-w-0 shrink-0">
            <div class="w-10 h-10 bg-gray-100 rounded-xl flex items-center justify-center shrink-0"><i class="fas fa-user-slash text-gray-500"></i></div>
            <div class="min-w-0">
                <p class="text-xs text-gray-500 truncate">Off Permanen</p>
                <p class="text-xl font-bold text-gray-600">{{ $stats['inactive'] }}</p>
                <p class="text-xs text-gray-400 truncate">pelanggan</p>
            </div>
        </div>
    </div>

    <!-- Filter Form -->
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm px-4 py-3">
        @php
            // Data combobox filter (searchable). Status fixed; regional/zona/paket dari DB.
            $fltStatus = collect([
                ['value' => 'active',        'label' => 'Aktif'],
                ['value' => 'inactive',      'label' => 'Off Permanen'],
                ['value' => 'off_sementara', 'label' => 'Off Sementara'],
                ['value' => 'isolir',        'label' => 'Diisolir'],
            ]);
            $fltRegionals = ($regionals ?? collect())->map(fn($r) => ['value' => $r->id, 'label' => $r->name . ($r->code ? ' (' . $r->code . ')' : '')])->values();
            $fltZones = $zones->map(fn($z) => ['value' => $z->id, 'label' => $z->name, 'regional_id' => $z->regional_id])->values();
            $fltPackages = $packages->map(fn($p) => ['value' => $p->id, 'label' => $p->name, 'regional_id' => $p->regional_id])->values();
        @endphp
        @php
            // Filter tambahan dari widget dashboard (lihat CustomerController::applyDashboardFilters).
            $dashFilterLabels = [];
            $fmtYm = fn($v) => preg_match('/^\d{4}-\d{2}$/', (string) $v) ? \Carbon\Carbon::createFromFormat('!Y-m-d', $v . '-01')->locale('id')->isoFormat('MMMM YYYY') : null;
            if (request()->boolean('free')) $dashFilterLabels['free'] = 'Pelanggan Free';
            if ($l = $fmtYm(request('join_month'))) $dashFilterLabels['join_month'] = 'Pelanggan baru ' . $l;
            if ($l = $fmtYm(request('off_month')))  $dashFilterLabels['off_month']  = 'Pelanggan off ' . $l;
            $imv = (string) request('isolir_month');
            if ($imv === 'all') $dashFilterLabels['isolir_month'] = 'Isolir semua bulan';
            elseif ($imv === 'none') $dashFilterLabels['isolir_month'] = 'Isolir tanpa tagihan bulanan';
            elseif ($l = $fmtYm($imv)) $dashFilterLabels['isolir_month'] = 'Isolir tagihan ' . $l;
        @endphp
        <form method="GET" action="{{ $kemitraanMode ? route('kemitraan.customers') : route('customers.index') }}" class="flex items-center gap-1.5 flex-nowrap">
            <input type="hidden" name="per_page" value="{{ request('per_page', 10) }}">
            @foreach($dashFilterLabels as $dfKey => $dfLabel)
            <input type="hidden" name="{{ $dfKey }}" value="{{ request($dfKey) }}">
            @endforeach
            <input type="text" name="search" value="{{ request('search') }}" placeholder="Cari nama, ID, WA, PPPoE..."
                   class="flex-1 min-w-[150px] px-3 py-1.5 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            @if($kemitraanMode)
            <select data-no-search name="reseller_id" class="shrink-0 w-32 px-2 py-1.5 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white truncate">
                <option value="">Reseller</option>
                @foreach(($resellers ?? []) as $r)
                <option value="{{ $r->id }}" {{ request('reseller_id') == $r->id ? 'selected' : '' }}>{{ $r->name }}</option>
                @endforeach
            </select>
            @else
            <label class="shrink-0 flex items-center gap-1.5 text-sm text-gray-600 cursor-pointer select-none whitespace-nowrap" title="Tampilkan pelanggan reseller">
                <input type="checkbox" name="include_reseller" value="1"
                       {{ ($includeReseller ?? false) ? 'checked' : '' }}
                       class="w-4 h-4 text-blue-600 border-gray-300 rounded focus:ring-blue-500">
                Reseller
            </label>
            @endif
            <div class="shrink-0 w-28">
                @include('partials.combobox', ['prefix' => 'flt_st', 'name' => 'status', 'placeholder' => 'Status', 'searchPlaceholder' => 'Cari status…', 'value' => request('status')])
            </div>
            @if(!$kemitraanMode)
            <div class="shrink-0 w-28">
                @include('partials.combobox', ['prefix' => 'flt_rg', 'name' => 'regional_id', 'placeholder' => 'Regional', 'searchPlaceholder' => 'Cari regional…', 'value' => request('regional_id')])
            </div>
            @endif
            <div class="shrink-0 w-28">
                @include('partials.combobox', ['prefix' => 'flt_zn', 'name' => 'zone_id', 'placeholder' => 'Zona', 'searchPlaceholder' => 'Cari zona…', 'value' => request('zone_id')])
            </div>
            <div class="shrink-0 w-28">
                @include('partials.combobox', ['prefix' => 'flt_pk', 'name' => 'package_id', 'placeholder' => 'Paket', 'searchPlaceholder' => 'Cari paket…', 'value' => request('package_id')])
            </div>
            <select data-no-search name="incomplete" onchange="this.form.submit()"
                    class="shrink-0 w-28 px-2 py-1.5 border rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-amber-400 bg-white truncate {{ request('incomplete') ? 'border-amber-300 text-amber-700 bg-amber-50' : 'border-gray-300 text-gray-600' }}"
                    title="Tampilkan pelanggan yang field tertentu belum diisi">
                <option value="">Data Kurang</option>
                <option value="any" @selected(request('incomplete')==='any')>Semua (NIK/WA/Alamat) @if(($stats['incomplete'] ?? 0) > 0)· {{ $stats['incomplete'] }}@endif</option>
                @foreach(\App\Models\Customer::CHECKABLE_FIELDS as $fkey => $flabel)
                <option value="{{ $fkey }}" @selected(request('incomplete')===$fkey)>{{ $flabel }} kosong</option>
                @endforeach
            </select>
            <button type="submit" class="shrink-0 inline-flex items-center gap-1.5 px-3 py-1.5 bg-gray-800 text-white text-sm font-medium rounded-lg hover:bg-gray-700 transition-colors">
                <i class="fas fa-search text-xs"></i> Filter
            </button>
            @if(request()->anyFilled(['search','status','regional_id','zone_id','package_id','incomplete','free','join_month','off_month','isolir_month']))
            <a href="{{ $kemitraanMode ? route('kemitraan.customers') : route('customers.index') }}" class="shrink-0 inline-flex items-center gap-1.5 px-3 py-1.5 bg-gray-100 text-gray-600 text-sm font-medium rounded-lg hover:bg-gray-200 transition-colors">
                <i class="fas fa-times text-xs"></i> Reset
            </a>
            @endif
        </form>
        @if($dashFilterLabels)
        <div class="flex flex-wrap items-center gap-1.5 mt-2">
            @foreach($dashFilterLabels as $dfKey => $dfLabel)
            <a href="{{ request()->fullUrlWithoutQuery([$dfKey, 'page']) }}" title="Hapus filter"
               class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-full bg-blue-50 text-blue-700 text-xs font-medium hover:bg-blue-100 transition-colors">
                <i class="fas fa-filter text-[10px]"></i> {{ $dfLabel }} <i class="fas fa-times text-[10px]"></i>
            </a>
            @endforeach
        </div>
        @endif
    </div>

    <!-- Customers Table -->
    <form id="bulk-form" method="POST" action="{{ route('customers.bulk-action') }}">
        @csrf
        <input type="hidden" name="action" id="bulk-action-input">
    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <!-- Toolbar -->
        <div class="flex items-center justify-between px-5 py-3 border-b border-gray-100 gap-3 flex-wrap">
            <div class="flex items-center gap-3">
                <p class="text-sm text-gray-500">
                    Menampilkan <span class="font-semibold text-gray-800">{{ $customers->firstItem() }}-{{ $customers->lastItem() }}</span>
                    dari <span class="font-semibold text-gray-800">{{ $customers->total() }}</span> pelanggan
                </p>
                @php
                    $__tsvc = app(\App\Services\CustomerTransferService::class);
                    $__u    = auth()->user();
                    $__canTransfer = !($kemitraanMode ?? false) && $__tsvc->isEnabled()
                        && $__u && ($__u->hasRole('Administrator') || $__u->isDeveloper());
                    $__transferLabel = $__canTransfer ? ($app_company_active_label ?? '') : '';
                @endphp
                <div id="bulk-actions" class="hidden items-center gap-2">
                    <span class="text-xs text-gray-500 font-medium"><span id="selected-count">0</span> dipilih</span>
                    <select data-no-search id="bulk-action-select" class="px-2.5 py-1.5 border border-gray-200 rounded-lg text-xs focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                        <option value="">Pilih Aksi</option>
                        <option value="activate">Aktifkan</option>
                        <option value="suspend">Isolir</option>
                        <option value="suspend_wa">Isolir &amp; Kirim Notifikasi WA</option>
                        <option value="set_inactive">Set Inactive</option>
                        <option value="delete">Hapus</option>
                        @if(!($kemitraanMode ?? false))
                        <option value="move_router">Pindah Router MikroTik</option>
                        @endif
                        @if($__canTransfer)
                        <option value="transfer">Pindah ke Perusahaan Lain</option>
                        @endif
                    </select>
                    <button type="button" id="bulk-apply-btn" class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-gray-800 text-white text-xs font-medium rounded-lg hover:bg-gray-700">
                        Terapkan
                    </button>
                    <button type="button" id="bulk-edit-btn" onclick="openBulkEditModal()" class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-blue-600 text-white text-xs font-medium rounded-lg hover:bg-blue-700">
                        <i class="fas fa-pen-to-square"></i> Edit Massal
                    </button>
                </div>
            </div>
            <div class="flex items-center gap-3">
                <div class="relative">
                    <button type="button" id="btn-pppoe-refresh" onclick="refreshPppoe()"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-gray-50 border border-gray-200 text-gray-600 text-xs font-medium rounded-lg hover:bg-gray-100 transition-colors">
                        <i id="icon-pppoe" class="fas fa-wifi"></i>
                        <span id="label-pppoe">Cek Online</span>
                    </button>
                    <span id="pppoe-cache-badge" title="Data dari cache, klik untuk refresh"
                          style="display:none;position:absolute;top:-7px;right:-8px;align-items:center;gap:3px;padding:2px 6px;border-radius:999px;font-size:9px;font-weight:700;line-height:1.4;letter-spacing:0.03em;background:linear-gradient(135deg,#f59e0b,#d97706);color:#fff;box-shadow:0 1px 4px rgba(217,119,6,0.4);border:1.5px solid #fcd34d;white-space:nowrap">
                        <i class="fas fa-bolt" style="font-size:8px"></i> cache
                    </span>
                </div>
                <span class="text-sm text-gray-500">Tampilkan:</span>
                <select data-no-search onchange="changePerPage(this.value)" class="px-3 py-1.5 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                    @foreach([10, 25, 50, 100, 500, 1000] as $n)
                    <option value="{{ $n }}" {{ request('per_page', 10) == $n ? 'selected' : '' }}>{{ $n }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full">
                <thead>
                    <tr class="border-b border-gray-200 bg-gray-50">
                        <th class="px-4 py-1.5 w-10">
                            <input type="checkbox" id="check-all" class="w-4 h-4 text-blue-600 rounded border-gray-300">
                        </th>
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase w-10 hidden sm:table-cell">No</th>
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">ID Pelanggan</th>
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Nama</th>
                        @if($kemitraanMode || ($includeReseller ?? false))
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Reseller</th>
                        @endif
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Zona</th>
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Paket</th>
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Koneksi</th>
                        @if(!$kemitraanMode && !($includeReseller ?? false))
                        <th x-show="$store.display.appMode === 'technical'" x-cloak class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">OLT</th>
                        <th x-show="$store.display.appMode === 'technical'" x-cloak class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">VLAN</th>
                        <th x-show="$store.display.appMode === 'technical'" x-cloak class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Signal</th>
                        <th x-show="$store.display.appMode === 'technical'" x-cloak class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">NAS</th>
                        @endif
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Status</th>
                        <th class="px-4 py-1.5"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @forelse($customers as $i => $customer)
                    <tr class="hover:bg-gray-50 transition-colors">
                        <td class="px-4 py-1.5">
                            <input type="checkbox" name="ids[]" value="{{ $customer->id }}" class="row-check w-4 h-4 text-blue-600 rounded border-gray-300">
                        </td>
                        <td class="px-4 py-1.5 text-sm text-gray-400 hidden sm:table-cell">{{ $customers->firstItem() + $i }}</td>
                        <td class="px-4 py-1.5">
                            <span class="text-sm font-mono font-medium text-blue-600">{{ $customer->customer_id }}</span>
                        </td>
                        <td class="px-4 py-1.5">
                            <div class="text-sm font-medium text-gray-800">{{ $customer->name }}</div>
                            @if(!empty($customer->whatsapp))
                            <div x-show="$store.display.appMode === 'advance'" x-cloak
                                 class="text-xs text-gray-500 mt-0.5 font-mono">
                                <i class="fab fa-whatsapp text-[10px] mr-1 text-green-500"></i>{{ $customer->whatsapp }}
                            </div>
                            @endif
                            @if(!empty($customer->address))
                            <div x-show="$store.display.appMode === 'advance'" x-cloak
                                 class="text-xs text-gray-400 mt-0.5 max-w-xs truncate"
                                 title="{{ $customer->address }}">
                                <i class="fas fa-location-dot text-[10px] mr-1 text-gray-300"></i>{{ $customer->address }}
                            </div>
                            @endif
                        </td>
                        @if($kemitraanMode || ($includeReseller ?? false))
                        <td class="px-4 py-1.5">
                            @if($customer->reseller)
                                <span class="inline-flex items-center px-2 py-0.5 text-[11px] font-medium rounded-full bg-purple-100 text-purple-700">
                                    <i class="fas fa-handshake text-[9px] mr-1"></i>{{ $customer->reseller->name }}
                                </span>
                            @else
                                <span class="text-xs text-gray-400">Pandawa</span>
                            @endif
                        </td>
                        @endif
                        <td class="px-4 py-1.5 text-sm text-gray-600">{{ $customer->zone->name ?? '-' }}</td>
                        <td class="px-4 py-1.5">
                            @if($customer->package)
                            @php
                                $rowAddons    = isset($allAddons) ? $allAddons->only($customer->addon_ids ?? []) : collect();
                                $addonsTotal  = $rowAddons->sum(fn($a) => (float) $a->price);
                                $grandTotal   = (float) $customer->package->price + $addonsTotal;
                            @endphp
                            <div class="text-sm text-gray-700">
                                {{ $customer->package->name }}
                                @if($rowAddons->isNotEmpty())
                                    <span class="text-gray-400">+ {{ $rowAddons->pluck('name')->join(' + ') }}</span>
                                @endif
                            </div>
                            @if($rowAddons->isNotEmpty())
                            <div class="text-[11px] text-gray-400">
                                Rp {{ number_format((float)$customer->package->price, 0, ',', '.') }}
                                @foreach($rowAddons as $a)
                                    + {{ number_format((float)$a->price, 0, ',', '.') }}
                                @endforeach
                            </div>
                            @endif
                            <div class="text-xs text-gray-400">Rp {{ number_format($grandTotal, 0, ',', '.') }}/bln</div>
                            @php $discStatus = $customer->discountStatus(); @endphp
                            @if(in_array($discStatus, ['active', 'scheduled']))
                                @php
                                    $discLabel = $customer->discount_type === 'percentage'
                                        ? rtrim(rtrim(number_format((float) $customer->discount_value, 2, ',', '.'), '0'), ',') . '%'
                                        : 'Rp ' . number_format((float) $customer->discount_value, 0, ',', '.');
                                    $discTip = ($discStatus === 'scheduled' ? 'Diskon terjadwal' : 'Diskon aktif') . ': ' . $discLabel
                                        . ($customer->discount_note ? ' — ' . $customer->discount_note : '');
                                @endphp
                                <div class="mt-0.5">
                                    <span title="{{ $discTip }}"
                                          class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded-full text-[10px] font-semibold {{ $discStatus === 'active' ? 'bg-rose-50 text-rose-600' : 'bg-amber-50 text-amber-600' }}">
                                        <i class="fas fa-tag text-[8px]"></i> Diskon {{ $discLabel }}
                                    </span>
                                </div>
                            @endif
                            @else <span class="text-gray-400 text-sm">-</span> @endif
                        </td>
                        <td class="px-4 py-1.5">
                            @if($customer->pppoe_username)
                                <span class="inline-flex items-center px-2 py-0.5 text-[11px] font-medium rounded-full bg-blue-100 text-blue-700">PPPoE</span>
                                <div class="flex items-center gap-1 mt-0.5">
                                    <span class="pppoe-dot hidden w-2 h-2 rounded-full bg-green-400 flex-shrink-0"
                                          data-pppoe="{{ $customer->pppoe_username }}" data-mt="{{ $customer->mikrotik_device_id }}" title="Online"></span>
                                    <span class="text-xs font-mono pppoe-badge text-gray-400"
                                          data-pppoe="{{ $customer->pppoe_username }}">{{ $customer->pppoe_username }}</span>
                                </div>
                            @elseif($customer->ip_address)
                                <span class="inline-flex items-center px-2 py-0.5 text-[11px] font-medium rounded-full bg-purple-100 text-purple-700">Static IP</span>
                                <div class="text-xs font-mono text-gray-400 mt-0.5">{{ $customer->ip_address }}</div>
                            @else
                                <span class="text-xs text-gray-300">—</span>
                            @endif
                        </td>
                        @if(!$kemitraanMode && !($includeReseller ?? false))
                        @php
                            $tech = $onuTech[$customer->id] ?? null;
                            $rx   = $tech['rx'] ?? null;
                            if ($rx === null)   { $sigCls = 'bg-gray-100 text-gray-400'; $sigTxt = '—'; }
                            elseif ($rx >= -24) { $sigCls = 'bg-green-100 text-green-700';  $sigTxt = number_format($rx, 1) . ' dBm'; }
                            elseif ($rx >= -26) { $sigCls = 'bg-amber-100 text-amber-700';  $sigTxt = number_format($rx, 1) . ' dBm'; }
                            elseif ($rx >= -28) { $sigCls = 'bg-orange-100 text-orange-700'; $sigTxt = number_format($rx, 1) . ' dBm'; }
                            else                { $sigCls = 'bg-red-100 text-red-700';      $sigTxt = number_format($rx, 1) . ' dBm'; }
                        @endphp
                        <td x-show="$store.display.appMode === 'technical'" x-cloak class="px-4 py-1.5">
                            @if($tech)
                                <div class="text-sm text-gray-700">{{ $tech['olt'] }}</div>
                                <div class="text-[11px] font-mono text-gray-400">Port {{ $tech['port'] }}</div>
                            @else
                                <span class="text-xs text-gray-300">—</span>
                            @endif
                        </td>
                        <td x-show="$store.display.appMode === 'technical'" x-cloak class="px-4 py-1.5">
                            @if(!is_null($customer->vlan) && $customer->vlan !== '')
                                <span class="inline-flex items-center px-2 py-0.5 text-[11px] font-semibold rounded-full font-mono bg-indigo-100 text-indigo-700">{{ $customer->vlan }}</span>
                            @else
                                <span class="text-xs text-gray-300">—</span>
                            @endif
                        </td>
                        <td x-show="$store.display.appMode === 'technical'" x-cloak class="px-4 py-1.5">
                            <span class="inline-flex items-center px-2 py-0.5 text-[11px] font-semibold rounded-full font-mono {{ $sigCls }}">{{ $sigTxt }}</span>
                        </td>
                        <td x-show="$store.display.appMode === 'technical'" x-cloak class="px-4 py-1.5">
                            {{-- Diisi oleh tombol "Cek Online" (lihat applyNasInfo()); tidak lagi
                                 dihitung server-side tiap load supaya halaman tak menunggu RADIUS. --}}
                            @php $nas = $nasInfo[$customer->id] ?? null; @endphp
                            <span class="nas-badge" data-nas-user="{{ $customer->pppoe_username }}">
                                @if($nas)
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 text-[11px] font-semibold rounded-full bg-sky-100 text-sky-700"><i class="fas fa-server text-[9px]"></i>{{ $nas }}</span>
                                @else
                                    <span class="text-xs text-gray-300">—</span>
                                @endif
                            </span>
                        </td>
                        @endif
                        <td class="px-4 py-1.5">
                            @if($customer->status === 'inactive')
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-gray-200 text-gray-700">Off Permanen</span>
                            @elseif($customer->status === 'off_sementara')
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-purple-100 text-purple-700">Off Sementara</span>
                            @else
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-700">Aktif</span>
                            @endif
                            @if($customer->service_status === 'isolir')
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold bg-red-100 text-red-700 mt-0.5">Isolir</span>
                            @endif
                            @if($customer->inactive_scheduled_at)
                            <div class="flex items-center gap-1 mt-0.5 text-[10px] font-medium text-orange-600">
                                <i class="fas fa-clock text-[9px]"></i>
                                Inactive per {{ $customer->inactive_scheduled_at->format('d M Y') }}
                            </div>
                            @endif
                        </td>
                        <td class="px-4 py-1.5">
                            <button type="button"
                                class="cust-menu-btn w-8 h-8 flex items-center justify-center rounded-full bg-blue-100 text-blue-600 hover:bg-blue-200 transition-colors"
                                data-detail="{{ $kemitraanMode ? route('customers_reseller.show', $customer) : route('customers.show', $customer) }}"
                                data-edit="{{ route(($kemitraanMode ?? $customer->reseller_id) ? 'customers_reseller.edit' : 'customers.edit', $customer) }}{{ app(\App\Services\CompanyContext::class)->isCompanyB() ? '?c=b' : '' }}"
                                data-invoice="{{ $kemitraanMode ? route('kemitraan.invoices', ['search' => $customer->name]) : route('invoices.create', ['customer_id' => $customer->id]) }}"
                                data-status="{{ $customer->status }}"
                                data-name="{{ addslashes($customer->name) }}"
                                data-customer-id="{{ $customer->customer_id }}"
                                data-whatsapp="{{ $customer->whatsapp ?? '' }}"
                                data-zone="{{ $customer->zone->name ?? '' }}"
                                data-pppoe="{{ $customer->pppoe_username ?? '' }}"
                                data-address="{{ $customer->address ?? '' }}"
                                data-location="{{ $customer->latitude && $customer->longitude ? 'https://maps.google.com/?q='.$customer->latitude.','.$customer->longitude : '' }}"
                                data-suspend="{{ $customer->status === 'active' && $customer->service_status === 'aktif' ? route('customers.suspend', $customer) : '' }}"
                                data-set-off="{{ in_array($customer->status, ['active']) ? route('customers.set-temporarily-off', $customer) : '' }}"
                                data-set-inactive="{{ in_array($customer->status, ['active','off_sementara']) ? route('customers.set-inactive', $customer) : '' }}"
                                data-cancel-inactive="{{ $customer->inactive_scheduled_at ? route('customers.cancel-scheduled-inactive', $customer) : '' }}"
                                data-inactive-scheduled="{{ $customer->inactive_scheduled_at?->format('d M Y') ?? '' }}"
                                data-unset-off="{{ $customer->status === 'off_sementara' ? route('customers.unset-temporarily-off', $customer) : '' }}"
                                data-set-active="{{ $customer->status === 'inactive' ? route('customers.set-active', $customer) : '' }}"
                                data-activate="{{ $customer->service_status === 'isolir' ? route('customers.activate', $customer) : '' }}"
                                data-reconnect-isolir="{{ $customer->service_status === 'isolir' && $customer->pppoe_username ? route('customers.reconnect-isolir', $customer) : '' }}"
                                data-notify-suspension="{{ $customer->service_status === 'isolir' && $customer->whatsapp ? route('customers.notify-suspension', $customer) : '' }}"
                                data-delete="{{ route('customers.destroy', $customer) }}"
                                data-csrf="{{ csrf_token() }}">
                                <i class="fas fa-ellipsis-v text-sm"></i>
                            </button>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="{{ ($kemitraanMode || ($includeReseller ?? false)) ? 11 : 10 }}" class="px-5 py-12 text-center">
                            <i class="fas fa-users text-gray-300 text-4xl mb-3 block"></i>
                            <p class="text-gray-500 text-sm">Tidak ada pelanggan ditemukan</p>
                            <a href="{{ route('prospects.create') }}" class="mt-3 inline-flex items-center gap-2 text-blue-600 text-sm hover:underline">
                                <i class="fas fa-plus"></i> Tambah Pelanggan Pertama
                            </a>
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($customers->hasPages())
        <div class="px-5 py-4 border-t border-gray-100">{{ $customers->links() }}</div>
        @endif
    </div>
    </form>

</div>

{{-- Modal Import Excel --}}
{{-- Modal Sinkronkan ke MikroTik --}}
<div id="modal-sync-mikrotik" class="hidden fixed inset-0 flex items-center justify-center p-4" style="z-index:99998;background:rgba(0,0,0,0.45)"
     onclick="if(event.target===this)this.classList.add('hidden')">
    <div class="bg-white rounded-2xl shadow-xl w-full max-w-sm overflow-hidden">
        <div class="flex items-center gap-3 px-6 py-5 border-b border-gray-100">
            <div class="w-10 h-10 rounded-xl bg-red-50 flex items-center justify-center shrink-0">
                <i class="fas fa-network-wired text-red-500"></i>
            </div>
            <div>
                <p class="font-bold text-gray-800 text-sm">Sinkronkan ke MikroTik</p>
                <p class="text-xs text-gray-500 mt-0.5">Pilih router tujuan sinkronisasi</p>
            </div>
        </div>
        <form method="POST" action="{{ route('customers.sync-mikrotik') }}" id="form-sync-mikrotik">
            @csrf
            {{-- Scope: halaman /customers (ISP) kirim isp_only=1; halaman /kemitraan/pelanggan tidak --}}
            @if(!($kemitraanMode ?? false))
            <input type="hidden" name="isp_only" value="1">
            @endif
            <div class="px-6 py-5 space-y-4">
                @if(($kemitraanMode ?? false) && isset($resellers))
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1.5">Reseller <span class="text-gray-400 font-normal text-xs">(opsional)</span></label>
                    <select data-no-search name="reseller_id"
                            class="w-full text-sm border border-gray-200 rounded-xl px-3 py-2.5 focus:outline-none focus:ring-2 focus:ring-red-300 bg-white">
                        <option value="">Semua Reseller</option>
                        @foreach($resellers as $rs)
                        <option value="{{ $rs->id }}" @selected(request('reseller_id') == $rs->id)>{{ $rs->name }}</option>
                        @endforeach
                    </select>
                </div>
                @endif
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1.5">MikroTik</label>
                    <select data-no-search name="mikrotik_device_id" id="sync-mt-select"
                            class="w-full text-sm border border-gray-200 rounded-xl px-3 py-2.5 focus:outline-none focus:ring-2 focus:ring-red-300 bg-white"
                            onchange="updateSyncConfirm()">
                        <option value="">Semua MikroTik Aktif</option>
                        @foreach($mikrotikDevices as $mt)
                        <option value="{{ $mt->id }}">{{ $mt->name }} — {{ $mt->host }}</option>
                        @endforeach
                    </select>
                </div>
                <div id="sync-mt-info" class="px-3 py-2.5 bg-amber-50 border border-amber-200 rounded-xl text-amber-700 text-xs leading-relaxed">
                    <i class="fas fa-triangle-exclamation mr-1"></i>
                    Akan menyinkronkan <strong>{{ ($kemitraanMode ?? false) ? 'pelanggan reseller' : 'pelanggan ISP' }}</strong> ke MikroTik. Status progress akan tampil di atas tabel.
                </div>
            </div>
            <div class="px-6 py-4 border-t border-gray-100 flex gap-3 justify-end">
                <button type="button" onclick="document.getElementById('modal-sync-mikrotik').classList.add('hidden')"
                        class="px-4 py-2 border border-gray-200 text-gray-600 text-sm rounded-xl hover:bg-gray-50 transition-colors">
                    Batal
                </button>
                <button type="submit" id="sync-mt-btn"
                        class="inline-flex items-center gap-2 px-5 py-2 bg-red-600 hover:bg-red-700 text-white text-sm font-semibold rounded-xl transition-colors">
                    <i class="fas fa-rotate"></i> Sinkronkan
                </button>
            </div>
        </form>
    </div>
</div>

{{-- Modal Sinkron Isolir — pilih cakupan Area (Zona) / Regional / Router --}}
<div id="modal-sync-isolir" class="hidden fixed inset-0 flex items-center justify-center p-4" style="z-index:99998;background:rgba(0,0,0,0.45)"
     onclick="if(event.target===this)this.classList.add('hidden')">
    <div class="bg-white rounded-2xl shadow-xl w-full max-w-sm overflow-hidden">
        <div class="flex items-center gap-3 px-6 py-5 border-b border-gray-100">
            <div class="w-10 h-10 rounded-xl bg-amber-50 flex items-center justify-center shrink-0">
                <i class="fas fa-power-off text-amber-500"></i>
            </div>
            <div>
                <p class="font-bold text-gray-800 text-sm">Sinkron Isolir</p>
                <p class="text-xs text-gray-500 mt-0.5">Pilih cakupan pelanggan isolir yang akan disinkronkan</p>
            </div>
        </div>
        <form method="POST" action="{{ route('customers.sync-isolir') }}" id="form-sync-isolir">
            @csrf
            <div class="px-6 py-5 space-y-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1.5">Regional <span class="text-gray-400 font-normal text-xs">(opsional)</span></label>
                    <select data-no-search name="regional_id"
                            class="w-full text-sm border border-gray-200 rounded-xl px-3 py-2.5 focus:outline-none focus:ring-2 focus:ring-amber-300 bg-white">
                        <option value="">Semua Regional</option>
                        @foreach($regionals as $rg)
                        <option value="{{ $rg->id }}">{{ $rg->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1.5">Area / Zona <span class="text-gray-400 font-normal text-xs">(opsional)</span></label>
                    <select data-no-search name="zone_id"
                            class="w-full text-sm border border-gray-200 rounded-xl px-3 py-2.5 focus:outline-none focus:ring-2 focus:ring-amber-300 bg-white">
                        <option value="">Semua Area / Zona</option>
                        @foreach($zones as $z)
                        <option value="{{ $z->id }}" data-regional="{{ $z->regional_id }}">{{ $z->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1.5">Router (MikroTik) <span class="text-gray-400 font-normal text-xs">(opsional)</span></label>
                    <select data-no-search name="mikrotik_device_id"
                            class="w-full text-sm border border-gray-200 rounded-xl px-3 py-2.5 focus:outline-none focus:ring-2 focus:ring-amber-300 bg-white">
                        <option value="">Semua Router</option>
                        @foreach($mikrotikDevices as $mt)
                        <option value="{{ $mt->id }}">{{ $mt->name }} — {{ $mt->host }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="px-3 py-2.5 bg-amber-50 border border-amber-200 rounded-xl text-amber-700 text-xs leading-relaxed">
                    <i class="fas fa-triangle-exclamation mr-1"></i>
                    Pelanggan berstatus <strong>isolir</strong> pada cakupan terpilih akan di-kick & profil <strong>ISOLIR</strong> diterapkan ulang. Kosongkan filter = semua pelanggan isolir. Proses berjalan di background (butuh queue worker).
                </div>
            </div>
            <div class="px-6 py-4 border-t border-gray-100 flex gap-3 justify-end">
                <button type="button" onclick="document.getElementById('modal-sync-isolir').classList.add('hidden')"
                        class="px-4 py-2 border border-gray-200 text-gray-600 text-sm rounded-xl hover:bg-gray-50 transition-colors">
                    Batal
                </button>
                <button type="submit"
                        class="inline-flex items-center gap-2 px-5 py-2 bg-amber-500 hover:bg-amber-600 text-white text-sm font-semibold rounded-xl transition-colors">
                    <i class="fas fa-power-off"></i> Sinkron Isolir
                </button>
            </div>
        </form>
    </div>
</div>

<div id="modal-import" class="hidden fixed inset-0 flex items-center justify-center p-4" style="z-index:99998;background:rgba(0,0,0,0.45)"
     onclick="if(event.target===this)document.getElementById('modal-import').classList.add('hidden')">
    <div style="background:#fff;border-radius:18px;box-shadow:0 25px 60px rgba(0,0,0,0.2);width:100%;max-width:460px;overflow:hidden;animation:dialogIn .2s ease">
        <div style="padding:24px 24px 0">
            <div style="display:flex;align-items:center;gap:14px;margin-bottom:16px">
                <div style="width:46px;height:46px;background:#f0fdf4;border-radius:12px;display:flex;align-items:center;justify-content:center;shrink:0">
                    <i class="fas fa-file-import" style="color:#16a34a;font-size:20px"></i>
                </div>
                <div>
                    <p style="font-size:15px;font-weight:700;color:#111827;margin:0">Import Data Pelanggan</p>
                    <p style="font-size:12px;color:#6b7280;margin:0">Upload file Excel (.xlsx/.xls) atau CSV</p>
                </div>
            </div>

            <form id="form-import" method="POST" action="{{ route('customers.import') }}" enctype="multipart/form-data">
                @csrf
                {{-- Drop zone --}}
                <div id="drop-zone"
                     style="border:2px dashed #d1d5db;border-radius:12px;padding:28px 20px;text-align:center;cursor:pointer;transition:all .2s;margin-bottom:14px"
                     onclick="document.getElementById('import-file-input').click()"
                     ondragover="event.preventDefault();this.style.borderColor='#2563eb';this.style.background='#eff6ff'"
                     ondragleave="this.style.borderColor='#d1d5db';this.style.background=''"
                     ondrop="handleImportDrop(event)">
                    <i class="fas fa-cloud-upload-alt" style="font-size:32px;color:#9ca3af;display:block;margin-bottom:10px" id="drop-icon"></i>
                    <p style="font-size:13px;color:#374151;margin:0 0 4px" id="drop-label">Klik atau drag file ke sini</p>
                    <p style="font-size:11px;color:#9ca3af;margin:0">Format: .xlsx, .xls, .csv — Maks 10MB</p>
                    <input type="file" id="import-file-input" name="file" accept=".xlsx,.xls,.csv"
                           class="hidden" onchange="handleImportFile(this)">
                </div>

                {{-- Template download --}}
                <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;padding:12px 14px;margin-bottom:16px;display:flex;align-items:center;justify-content:space-between;gap:10px">
                    <div>
                        <p style="font-size:12px;font-weight:600;color:#374151;margin:0 0 2px">Belum punya template?</p>
                        <p style="font-size:11px;color:#6b7280;margin:0">Download template Excel beserta contoh data dan referensi</p>
                    </div>
                    <a href="{{ route('customers.import-template') }}"
                       style="flex-shrink:0;display:inline-flex;align-items:center;gap:6px;padding:8px 14px;background:#2563eb;color:#fff;border-radius:8px;font-size:12px;font-weight:600;text-decoration:none"
                       onmouseover="this.style.background='#1d4ed8'" onmouseout="this.style.background='#2563eb'">
                        <i class="fas fa-download"></i> Download
                    </a>
                </div>

                <div style="display:flex;gap:10px;padding-bottom:24px">
                    <button type="button" onclick="document.getElementById('modal-import').classList.add('hidden')"
                            style="flex:1;background:#f3f4f6;color:#374151;padding:10px;border-radius:10px;border:none;cursor:pointer;font-size:13px;font-weight:500"
                            onmouseover="this.style.background='#e5e7eb'" onmouseout="this.style.background='#f3f4f6'">
                        Batal
                    </button>
                    <button type="submit" id="btn-import-submit" disabled
                            style="flex:2;background:#16a34a;color:#fff;padding:10px;border-radius:10px;border:none;cursor:pointer;font-size:13px;font-weight:600;opacity:.4"
                            onmouseover="if(!this.disabled)this.style.background='#15803d'" onmouseout="if(!this.disabled)this.style.background='#16a34a'">
                        <i class="fas fa-file-import" style="margin-right:6px"></i> Mulai Import
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- Modal: Set Inactive Terjadwal --}}
<div id="modal-scheduled-inactive" class="hidden fixed inset-0 z-[99999] flex items-center justify-center p-4"
     style="background:rgba(0,0,0,0.5)"
     onclick="if(event.target===this)closeInactiveModal()">
    <div class="bg-white rounded-2xl shadow-xl w-full max-w-sm p-6" onclick="event.stopPropagation()">
        <div class="flex items-center gap-3 mb-4">
            <div class="w-10 h-10 rounded-full bg-gray-100 flex items-center justify-center">
                <i class="fas fa-user-slash text-gray-500"></i>
            </div>
            <div>
                <h3 class="font-semibold text-gray-800 text-sm">Set Inactive</h3>
                <p id="inactive-modal-name" class="text-xs text-gray-500"></p>
            </div>
        </div>
        <form id="form-set-inactive" method="POST">
            @csrf
            <div class="mb-4">
                <label class="block text-xs font-semibold text-gray-600 mb-1.5">Tanggal Mulai Inactive</label>
                <input type="date" name="inactive_date" id="inactive-date-input"
                       class="w-full border border-gray-300 rounded-xl px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-gray-400"
                       required>
                <p class="text-[11px] text-gray-400 mt-1.5">
                    Jika hari ini → langsung dinonaktifkan. Jika tanggal mendatang → status akan berubah otomatis pada tanggal tersebut.
                </p>
            </div>
            <div class="flex gap-2">
                <button type="button" onclick="closeInactiveModal()"
                        class="flex-1 px-4 py-2 rounded-xl text-sm font-medium border border-gray-200 text-gray-600 hover:bg-gray-50">
                    Batal
                </button>
                <button type="submit"
                        class="flex-1 px-4 py-2 rounded-xl text-sm font-medium bg-gray-700 text-white hover:bg-gray-800">
                    Konfirmasi
                </button>
            </div>
        </form>
    </div>
</div>

{{-- Modal: Set Off Sementara Terjadwal --}}
<div id="modal-temp-off" class="hidden fixed inset-0 z-[99999] flex items-center justify-center p-4"
     style="background:rgba(0,0,0,0.5)"
     onclick="if(event.target===this)closeTempOffModal()">
    <div class="bg-white rounded-2xl shadow-xl w-full max-w-sm p-6" onclick="event.stopPropagation()">
        <div class="flex items-center gap-3 mb-4">
            <div class="w-10 h-10 rounded-full bg-purple-100 flex items-center justify-center">
                <i class="fas fa-pause-circle text-purple-500"></i>
            </div>
            <div>
                <h3 class="font-semibold text-gray-800 text-sm">Set Off Sementara</h3>
                <p id="temp-off-modal-name" class="text-xs text-gray-500"></p>
            </div>
        </div>
        <form id="form-set-temp-off" method="POST">
            @csrf
            <div class="mb-4">
                <label class="block text-xs font-semibold text-gray-600 mb-1.5">Tanggal Mulai Off Sementara</label>
                <input type="date" name="off_date" id="temp-off-date-input"
                       class="w-full border border-gray-300 rounded-xl px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-purple-400"
                       required>
                <p class="text-[11px] text-gray-400 mt-1.5">
                    Jika hari ini → profile Mikrotik langsung diubah ke ISOLIR. Jika tanggal mendatang → ISOLIR diterapkan otomatis pada tanggal tersebut.
                </p>
            </div>
            <div class="flex gap-2">
                <button type="button" onclick="closeTempOffModal()"
                        class="flex-1 px-4 py-2 rounded-xl text-sm font-medium border border-gray-200 text-gray-600 hover:bg-gray-50">
                    Batal
                </button>
                <button type="submit"
                        class="flex-1 px-4 py-2 rounded-xl text-sm font-medium bg-purple-600 text-white hover:bg-purple-700">
                    Konfirmasi
                </button>
            </div>
        </form>
    </div>
</div>

{{-- Global Customer Row Dropdown --}}
<div id="cust-dropdown" style="display:none;position:fixed;z-index:9999;min-width:176px"
     class="bg-white rounded-xl shadow-xl border border-gray-100 py-1">
</div>

@if(!($kemitraanMode ?? false))
{{-- Modal: Pindah Router MikroTik massal --}}
<div id="move-router-modal" class="hidden fixed inset-0 z-[9999] items-center justify-center p-4" style="background:rgba(0,0,0,.55)"
     onclick="if(event.target===this)closeMoveRouterModal()">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-md">
        <div class="flex items-center justify-between px-5 py-4 border-b border-gray-100">
            <div class="flex items-center gap-3">
                <div class="w-9 h-9 rounded-xl bg-indigo-100 flex items-center justify-center shrink-0">
                    <i class="fas fa-network-wired text-indigo-600"></i>
                </div>
                <div>
                    <h3 class="font-semibold text-gray-800">Pindah Router MikroTik</h3>
                    <p class="text-xs text-gray-400"><span id="move-router-count">0</span> pelanggan dipilih</p>
                </div>
            </div>
            <button type="button" onclick="closeMoveRouterModal()" class="w-8 h-8 flex items-center justify-center rounded-full hover:bg-gray-100 text-gray-400 hover:text-gray-600">
                <i class="fas fa-times"></i>
            </button>
        </div>
        <div class="p-5 space-y-3">
            <div class="text-[12px] text-indigo-700 bg-indigo-50 border border-indigo-100 rounded-lg p-3 space-y-1">
                <p class="font-semibold"><i class="fas fa-circle-info mr-1"></i> Yang terjadi saat dipindah:</p>
                <ul class="list-disc list-inside space-y-0.5 text-indigo-600">
                    <li>Secret PPPoE ditulis di router <strong>tujuan</strong> lebih dulu (layanan tetap jalan).</li>
                    <li>Secret PPPoE di router <strong>lama</strong> dihapus.</li>
                    <li>Pelanggan <strong>isolir</strong> tetap memakai profile ISOLIR di router baru.</li>
                    <li>Profile paket harus tersedia di router tujuan; bila tidak, pelanggan itu dilewati (tidak dipindah).</li>
                    <li>Pelanggan reseller yang ikut tercentang akan dilewati.</li>
                </ul>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Router MikroTik Tujuan <span class="text-red-500">*</span></label>
                <select data-no-search id="move-router-target" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500">
                    <option value="">— Pilih Router —</option>
                    @foreach($mikrotikDevices->whereNull('reseller_id') as $mt)
                    <option value="{{ $mt->id }}">{{ $mt->name }}{{ $mt->host ? ' — ' . $mt->host : '' }}</option>
                    @endforeach
                </select>
            </div>
        </div>
        <div class="flex gap-2 px-5 py-4 border-t border-gray-100">
            <button type="button" onclick="closeMoveRouterModal()" class="flex-1 px-4 py-2 border border-gray-300 rounded-lg text-sm font-medium">Batal</button>
            <button type="button" onclick="submitMoveRouter()" class="flex-1 bg-indigo-600 hover:bg-indigo-700 text-white px-4 py-2 rounded-lg text-sm font-medium">
                <i class="fas fa-network-wired mr-1"></i> Pindahkan
            </button>
        </div>
    </div>
</div>
<script>
function closeMoveRouterModal() {
    const m = document.getElementById('move-router-modal');
    m.classList.add('hidden'); m.classList.remove('flex');
}
// Pindah router massal dijalankan PER-CHUNK dari browser: tiap request hanya
// memindah beberapa pelanggan (di bawah timeout web server), lalu JS mengulang
// chunk berikutnya sampai selesai. Ini mencegah 1 request panjang mati di tengah
// (timeout) yang menyisakan pindah separuh tanpa ringkasan.
const MOVE_ROUTER_CHUNK = 15;
async function submitMoveRouter() {
    const target = document.getElementById('move-router-target').value;
    if (!target) { alertDialog('Pilih router MikroTik tujuan.'); return; }
    const checkedBoxes = [...document.querySelectorAll('.row-check:checked')];
    if (!checkedBoxes.length) { alertDialog('Pilih minimal satu pelanggan.'); return; }

    const ids = checkedBoxes.map(cb => cb.value);
    const chunks = [];
    for (let i = 0; i < ids.length; i += MOVE_ROUTER_CHUNK) chunks.push(ids.slice(i, i + MOVE_ROUTER_CHUNK));

    const btn = document.querySelector('#move-router-modal button[onclick="submitMoveRouter()"]');
    const cancelBtn = document.querySelector('#move-router-modal button[onclick="closeMoveRouterModal()"]');
    const origBtn = btn ? btn.innerHTML : '';
    if (btn) btn.disabled = true;
    if (cancelBtn) cancelBtn.disabled = true;

    const url = '{{ route("customers.bulk-move-router") }}';
    const csrf = '{{ csrf_token() }}';
    const total = { moved: 0, skipped: 0, skippedNonIsp: 0, failed: 0, isolirKept: 0, errors: [] };
    let targetName = '';
    let isolirSynced = false;
    let done = 0;
    let hardError = null;

    for (const chunk of chunks) {
        if (btn) btn.innerHTML = `<i class="fas fa-spinner fa-spin mr-1"></i> Memindahkan ${done}/${ids.length}…`;
        const body = new URLSearchParams();
        body.append('_token', csrf);
        body.append('target_mikrotik_id', target);
        body.append('chunk', '1');
        body.append('isolir_synced', isolirSynced ? '1' : '0');
        chunk.forEach(id => body.append('ids[]', id));

        let res, json;
        try {
            res = await fetch(url, {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json',
                           'Content-Type': 'application/x-www-form-urlencoded' },
                body: body.toString(),
            });
            json = await res.json();
        } catch (e) {
            hardError = 'Koneksi terputus saat memindah. ' + total.moved + ' pelanggan sudah dipindah. Coba ulangi sisanya.';
            break;
        }
        if (!res.ok || !json || json.ok === false) {
            hardError = (json && json.message) ? json.message : 'Gagal memindah (HTTP ' + res.status + ').';
            break;
        }
        targetName = json.target || targetName;
        total.moved         += json.moved || 0;
        total.skipped       += json.skipped || 0;
        total.skippedNonIsp += json.skippedNonIsp || 0;
        total.failed        += json.failed || 0;
        total.isolirKept    += json.isolirKept || 0;
        if (Array.isArray(json.errors)) total.errors.push(...json.errors);
        // Hanya tandai "sudah sync" bila server memastikan skema ISOLIR terpasang;
        // kalau belum (chunk ini tak ada isolir / sync gagal), chunk berikut coba lagi.
        isolirSynced = isolirSynced || !!json.ensuredIsolir;
        done += chunk.length;
    }

    if (btn) { btn.disabled = false; btn.innerHTML = origBtn; }
    if (cancelBtn) cancelBtn.disabled = false;

    let msg = `${total.moved} pelanggan dipindah ke router "${targetName}".`;
    if (total.isolirKept)    msg += ` ${total.isolirKept} tetap isolir (profile ISOLIR).`;
    if (total.skipped)       msg += ` ${total.skipped} sudah di router itu.`;
    if (total.skippedNonIsp) msg += ` ${total.skippedNonIsp} dilewati (pelanggan reseller).`;
    if (total.failed)        msg += ` ${total.failed} gagal.`;
    if (total.errors.length) msg += ' — ' + total.errors.slice(0, 8).join('; ') + (total.errors.length > 8 ? '…' : '');
    if (hardError)           msg = hardError + (total.errors.length ? ' — ' + total.errors.slice(0, 8).join('; ') : '');

    // Reload agar tabel menampilkan router terbaru; sematkan ringkasan via query.
    const u = new URL(window.location.href);
    u.searchParams.set('move_router_msg', msg);
    u.searchParams.set('move_router_ok', (!hardError && !total.failed) ? '1' : '0');
    window.location.href = u.toString();
}
// Tampilkan ringkasan hasil pindah router setelah reload, lalu bersihkan URL
// agar tidak muncul lagi saat halaman di-refresh.
(function() {
    const p = new URLSearchParams(window.location.search);
    const msg = p.get('move_router_msg');
    if (!msg) return;
    const ok = p.get('move_router_ok') === '1';
    const el = document.getElementById('move-router-result');
    if (el) {
        el.className = 'px-4 py-2.5 text-sm rounded-xl border ' +
            (ok ? 'bg-green-50 border-green-200 text-green-700' : 'bg-red-50 border-red-200 text-red-700');
        el.innerHTML = '<i class="fas ' + (ok ? 'fa-check-circle' : 'fa-exclamation-circle') + ' mr-2"></i>' +
            msg.replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    }
    p.delete('move_router_msg'); p.delete('move_router_ok');
    const clean = window.location.pathname + (p.toString() ? '?' + p.toString() : '');
    window.history.replaceState({}, '', clean);
})();

</script>
@endif

{{-- Modal: Edit Massal (Email / Zona / Paket) --}}
<div id="modal-bulk-edit" class="hidden fixed inset-0 z-[9999] flex items-center justify-center p-4" style="background:rgba(0,0,0,.55)"
     onclick="if(event.target===this)closeBulkEditModal()">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-md">
        <div class="flex items-center justify-between px-5 py-4 border-b border-gray-100">
            <div class="flex items-center gap-3">
                <div class="w-9 h-9 rounded-xl bg-blue-100 flex items-center justify-center shrink-0">
                    <i class="fas fa-pen-to-square text-blue-600"></i>
                </div>
                <div>
                    <h3 class="font-semibold text-gray-800">Edit Massal Pelanggan</h3>
                    <p class="text-xs text-gray-400"><span id="bulk-edit-count">0</span> pelanggan dipilih · centang field yang ingin diubah</p>
                </div>
            </div>
            <button type="button" onclick="closeBulkEditModal()" class="w-8 h-8 flex items-center justify-center rounded-full hover:bg-gray-100 text-gray-400 hover:text-gray-600">
                <i class="fas fa-times text-sm"></i>
            </button>
        </div>
        <form id="form-bulk-edit" method="POST" action="{{ route('customers.bulk-edit') }}">
            @csrf
            <div id="bulk-edit-ids"></div>
            <div class="px-5 py-5 space-y-4">
                {{-- Email --}}
                <div>
                    <label class="flex items-center gap-2 text-sm font-medium text-gray-700 mb-1.5">
                        <input type="checkbox" name="fields[]" value="email" class="bulk-field-toggle w-4 h-4 text-blue-600 rounded border-gray-300" data-target="be-email">
                        Email
                    </label>
                    <input type="email" name="email" id="be-email" disabled placeholder="Email baru"
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 disabled:bg-gray-50 disabled:text-gray-400">
                </div>
                {{-- Regional --}}
                <div>
                    <label class="flex items-center gap-2 text-sm font-medium text-gray-700 mb-1.5">
                        <input type="checkbox" name="fields[]" value="regional_id" class="bulk-field-toggle w-4 h-4 text-blue-600 rounded border-gray-300" data-target="be-regional">
                        Regional
                    </label>
                    <select name="regional_id" id="be-regional" disabled onchange="bulkFilterByRegional()"
                            class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 disabled:bg-gray-50 disabled:text-gray-400 bg-white">
                        <option value="">— Pilih Regional —</option>
                        @foreach($regionals as $rg)
                        <option value="{{ $rg->id }}">{{ $rg->name }}</option>
                        @endforeach
                    </select>
                </div>
                {{-- Zona --}}
                <div>
                    <label class="flex items-center gap-2 text-sm font-medium text-gray-700 mb-1.5">
                        <input type="checkbox" name="fields[]" value="zone_id" class="bulk-field-toggle w-4 h-4 text-blue-600 rounded border-gray-300" data-target="be-zone">
                        Zona
                    </label>
                    <select name="zone_id" id="be-zone" disabled
                            class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 disabled:bg-gray-50 disabled:text-gray-400 bg-white">
                        <option value="">— Pilih Zona —</option>
                        @foreach($zones as $z)
                        <option value="{{ $z->id }}" data-regional="{{ $z->regional_id }}">{{ $z->name }}</option>
                        @endforeach
                    </select>
                </div>
                {{-- Paket --}}
                <div>
                    <label class="flex items-center gap-2 text-sm font-medium text-gray-700 mb-1.5">
                        <input type="checkbox" name="fields[]" value="package_id" class="bulk-field-toggle w-4 h-4 text-blue-600 rounded border-gray-300" data-target="be-package">
                        Paket
                    </label>
                    <select name="package_id" id="be-package" disabled
                            class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 disabled:bg-gray-50 disabled:text-gray-400 bg-white">
                        <option value="">— Pilih Paket —</option>
                        @foreach($packages as $p)
                        <option value="{{ $p->id }}" data-regional="{{ $p->regional_id }}">{{ $p->name }}</option>
                        @endforeach
                    </select>
                </div>
                {{-- VLAN (searchable; opsi dari tabel vlans) --}}
                <div>
                    <label class="flex items-center gap-2 text-sm font-medium text-gray-700 mb-1.5">
                        <input type="checkbox" name="fields[]" value="vlan" class="bulk-field-toggle w-4 h-4 text-blue-600 rounded border-gray-300" data-target="be-vlan">
                        VLAN
                    </label>
                    <select name="vlan" id="be-vlan" disabled
                            class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 disabled:bg-gray-50 disabled:text-gray-400 bg-white">
                        <option value="">— Pilih VLAN —</option>
                        @foreach($vlans as $v)
                        <option value="{{ $v->vlan_id }}">{{ $v->vlan_id }} — {{ $v->name }}</option>
                        @endforeach
                    </select>
                </div>
                {{-- MikroTik --}}
                <div>
                    <label class="flex items-center gap-2 text-sm font-medium text-gray-700 mb-1.5">
                        <input type="checkbox" name="fields[]" value="mikrotik_device_id" class="bulk-field-toggle w-4 h-4 text-blue-600 rounded border-gray-300" data-target="be-mikrotik">
                        Router MikroTik
                    </label>
                    <select name="mikrotik_device_id" id="be-mikrotik" disabled
                            class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 disabled:bg-gray-50 disabled:text-gray-400 bg-white">
                        <option value="">— Pilih MikroTik —</option>
                        @foreach($mikrotikDevices as $mt)
                        <option value="{{ $mt->id }}">{{ $mt->name }} ({{ $mt->host }})</option>
                        @endforeach
                    </select>
                    <p class="text-[11px] text-amber-600 mt-1"><i class="fas fa-triangle-exclamation mr-1"></i>Secret otomatis dibuat di MikroTik baru untuk tiap pelanggan (sesuai status). Secret di MikroTik lama tidak dihapus. Bisa lebih lambat bila banyak pelanggan.</p>
                </div>
                <p class="text-[11px] text-gray-400"><i class="fas fa-info-circle mr-1"></i>Pilih Regional untuk menyaring Zona &amp; Paket. Hanya field yang dicentang yang akan diubah pada semua pelanggan terpilih.</p>
            </div>
            <div class="flex justify-end gap-2 px-5 py-4 border-t border-gray-100">
                <button type="button" onclick="closeBulkEditModal()" class="px-4 py-2 border border-gray-200 rounded-lg text-sm hover:bg-gray-50">Batal</button>
                <button type="submit" class="px-4 py-2 bg-blue-600 text-white rounded-lg text-sm font-semibold hover:bg-blue-700">Simpan Perubahan</button>
            </div>
        </form>
    </div>
</div>

{{-- Enhancer searchable untuk dropdown Edit Massal (Regional/Zona/Paket/MikroTik).
     Select lain di halaman ini ditandai data-no-search agar tetap polos. --}}
@include('partials.searchable-select')

@push('scripts')
@include('partials.combobox-core')
<script>
// ── Filter dropdown searchable (status, regional, zona, paket) ─────────────
const FLT_STATUS    = @json($fltStatus);
const FLT_REGIONALS = @json($fltRegionals);
const FLT_ZONES     = @json($fltZones);
const FLT_PACKAGES  = @json($fltPackages);
function fltRegionalValue() { return String(document.getElementById('flt_rg_value')?.value || ''); }
// Zona: hanya zona se-regional (strict). Paket: regional terpilih ATAU tanpa regional (free/official).
function fltZoneFilter(z) {
    const reg = fltRegionalValue();
    if (reg === '') return true;
    return String(z.regional_id || '') === reg;
}
function fltPackageFilter(p) {
    const reg = fltRegionalValue();
    if (reg === '') return true;
    const pr = String(p.regional_id || '');
    return pr === reg || pr === '';
}
document.addEventListener('DOMContentLoaded', () => {
    makeCombobox({ prefix: 'flt_st', placeholder: 'Semua Status',   data: FLT_STATUS });
    if (document.getElementById('flt_rg_value')) {
        makeCombobox({ prefix: 'flt_rg', placeholder: 'Semua Regional', data: FLT_REGIONALS,
            onSelect: () => { window.flt_znCombo && window.flt_znCombo.refresh(); window.flt_pkCombo && window.flt_pkCombo.refresh(); } });
    }
    makeCombobox({ prefix: 'flt_zn', placeholder: 'Semua Zona',  data: FLT_ZONES,    filterFn: fltZoneFilter });
    makeCombobox({ prefix: 'flt_pk', placeholder: 'Semua Paket', data: FLT_PACKAGES, filterFn: fltPackageFilter });
});
</script>
<script>
// ── Sync MikroTik modal ───────────────────────────────────────────────
function updateSyncConfirm() {
    var sel  = document.getElementById('sync-mt-select');
    var info = document.getElementById('sync-mt-info');
    var btn  = document.getElementById('sync-mt-btn');
    if (sel.value) {
        var name = sel.options[sel.selectedIndex].text;
        info.innerHTML = '<i class="fas fa-info-circle mr-1"></i>Hanya menyinkronkan pelanggan yang terhubung ke <strong>' + name + '</strong>.';
        info.className = 'px-3 py-2.5 bg-blue-50 border border-blue-200 rounded-xl text-blue-700 text-xs leading-relaxed';
        btn.textContent = '';
        btn.innerHTML   = '<i class="fas fa-rotate mr-1.5"></i>Sinkronkan ke ' + sel.options[sel.selectedIndex].text.split(' —')[0];
    } else {
        info.innerHTML  = '<i class="fas fa-triangle-exclamation mr-1"></i>Akan menyinkronkan <strong>semua pelanggan</strong> ke semua MikroTik aktif. Proses berjalan di background.';
        info.className  = 'px-3 py-2.5 bg-amber-50 border border-amber-200 rounded-xl text-amber-700 text-xs leading-relaxed';
        btn.innerHTML   = '<i class="fas fa-rotate mr-1.5"></i>Sinkronkan';
    }
}

document.getElementById('form-sync-mikrotik').addEventListener('submit', function(e) {
    var sel  = document.getElementById('sync-mt-select');
    var name = sel.value ? sel.options[sel.selectedIndex].text.split(' —')[0] : 'SEMUA MikroTik aktif';
    if (!confirm('Sinkronkan ke ' + name + '?\n\nProses ini akan:\n• Memastikan PPPoE ada di router yang benar\n• Menyesuaikan profile sesuai paket atau status isolir\n• Memperbaiki simple queue untuk IP statis\n\nProses berjalan di background (queue worker).')) {
        e.preventDefault();
    }
});

// ── Customer row dropdown ─────────────────────────────────────────────
(function () {
    const dropdown = document.getElementById('cust-dropdown');
    let activeBtn = null;

    function closeMenu() {
        dropdown.style.display = 'none';
        activeBtn = null;
    }

    function submitForm(action, csrf) {
        const f = document.createElement('form');
        f.method = 'POST'; f.action = action;
        const t = document.createElement('input');
        t.type = 'hidden'; t.name = '_token'; t.value = csrf;
        f.appendChild(t); document.body.appendChild(f); f.submit();
    }

    function openMenu(btn) {
        const d = btn.dataset;
        let html = '';

        html += `<a href="${d.detail}" class="flex items-center gap-2.5 px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">
                    <i class="fas fa-eye w-4 text-blue-500"></i> Detail</a>`;
        html += `<a href="${d.edit}" class="flex items-center gap-2.5 px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">
                    <i class="fas fa-edit w-4 text-yellow-500"></i> Edit</a>`;
        // Simpan data di variabel global — paling robust, bebas dari masalah escape HTML/JS.
        window._custCopyData = {
            customer_id: d.customerId || '',
            name:        d.name        || '',
            whatsapp:    d.whatsapp    || '',
            zone:        d.zone        || '',
            pppoe:       d.pppoe       || '',
            address:     d.address     || '',
            location:    d.location    || '',
        };
        // event.stopPropagation supaya tidak ikut menutup modal lain via document click handler.
        html += `<button type="button" onclick="event.stopPropagation();custCopy();"
                    class="w-full flex items-center gap-2.5 px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">
                    <i class="fas fa-copy w-4 text-emerald-500"></i> Salin Data</button>`;
        html += `<div class="my-1 border-t border-gray-100"></div>`;
        html += `<a href="${d.invoice}" class="flex items-center gap-2.5 px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">
                    <i class="fas fa-receipt w-4 text-gray-400"></i> Buat Invoice</a>`;

        if (d.suspend) {
            html += `<button type="button" onclick="confirmDialog('Isolir ${d.name}? (TANPA kirim notifikasi WhatsApp)',function(){custSubmit('${d.suspend}','${d.csrf}','POST',{send_wa:'0'})})"
                        class="w-full flex items-center gap-2.5 px-4 py-2 text-sm text-orange-600 hover:bg-orange-50">
                        <i class="fas fa-ban w-4"></i> Isolir</button>`;
            html += `<button type="button" onclick="confirmDialog('Isolir ${d.name} DAN kirim notifikasi WhatsApp penangguhan?',function(){custSubmit('${d.suspend}','${d.csrf}','POST',{send_wa:'1'})})"
                        class="w-full flex items-center gap-2.5 px-4 py-2 text-sm text-orange-700 hover:bg-orange-50">
                        <i class="fab fa-whatsapp w-4"></i> Isolir &amp; Kirim Notifikasi</button>`;
            html += `<button type="button" onclick="openTempOffModal('${d.name.replace(/'/g,"\\'")}','${d.setOff}','${d.csrf}')"
                        class="w-full flex items-center gap-2.5 px-4 py-2 text-sm text-purple-600 hover:bg-purple-50">
                        <i class="fas fa-pause-circle w-4"></i> Off Sementara</button>`;
            if (d.inactiveScheduled) {
                html += `<button type="button" onclick="confirmDialog('Batalkan jadwal inactive ${d.name}?',function(){custSubmit('${d.cancelInactive}','${d.csrf}')})"
                            class="w-full flex items-center gap-2.5 px-4 py-2 text-sm text-orange-500 hover:bg-orange-50">
                            <i class="fas fa-calendar-times w-4"></i> Batalkan Jadwal Inactive</button>`;
            }
            html += `<button type="button" onclick="openInactiveModal('${d.name.replace(/'/g,"\\'")}','${d.setInactive}','${d.csrf}')"
                        class="w-full flex items-center gap-2.5 px-4 py-2 text-sm text-gray-500 hover:bg-gray-50">
                        <i class="fas fa-user-slash w-4"></i> Set Inactive</button>`;
        } else if (d.unsetOff) {
            html += `<button type="button" onclick="custSubmit('${d.unsetOff}','${d.csrf}')"
                        class="w-full flex items-center gap-2.5 px-4 py-2 text-sm text-green-600 hover:bg-green-50">
                        <i class="fas fa-play-circle w-4"></i> Aktifkan Kembali</button>`;
            // Pelanggan Off Sementara juga bisa langsung dijadikan Off Permanen.
            if (d.setInactive) {
                html += `<button type="button" onclick="openInactiveModal('${d.name.replace(/'/g,"\\'")}','${d.setInactive}','${d.csrf}')"
                            class="w-full flex items-center gap-2.5 px-4 py-2 text-sm text-gray-500 hover:bg-gray-50">
                            <i class="fas fa-user-slash w-4"></i> Set Off Permanen</button>`;
            }
        } else if (d.setActive) {
            html += `<button type="button" onclick="custSubmit('${d.setActive}','${d.csrf}')"
                        class="w-full flex items-center gap-2.5 px-4 py-2 text-sm text-green-600 hover:bg-green-50">
                        <i class="fas fa-user-check w-4"></i> Aktifkan Kembali</button>`;
        } else if (d.activate) {
            html += `<button type="button" onclick="custSubmit('${d.activate}','${d.csrf}')"
                        class="w-full flex items-center gap-2.5 px-4 py-2 text-sm text-green-600 hover:bg-green-50">
                        <i class="fas fa-check w-4"></i> Aktifkan</button>`;
            // Reconnect isolir: kick sesi agar benar-benar masuk profil ISOLIR (kalau terlewat).
            if (d.reconnectIsolir) {
                html += `<button type="button" onclick="confirmDialog('Reconnect (kick) ${d.name.replace(/'/g,"\\'")} agar masuk profil ISOLIR?',function(){custSubmit('${d.reconnectIsolir}','${d.csrf}')})"
                            class="w-full flex items-center gap-2.5 px-4 py-2 text-sm text-amber-600 hover:bg-amber-50">
                            <i class="fas fa-power-off w-4"></i> Reconnect (Isolir)</button>`;
            }
            // Pelanggan isolir tetap boleh langsung di-Off Sementara / Set Inactive.
            if (d.setOff) {
                html += `<button type="button" onclick="openTempOffModal('${d.name.replace(/'/g,"\\'")}','${d.setOff}','${d.csrf}')"
                            class="w-full flex items-center gap-2.5 px-4 py-2 text-sm text-purple-600 hover:bg-purple-50">
                            <i class="fas fa-pause-circle w-4"></i> Off Sementara</button>`;
            }
            if (d.setInactive) {
                html += `<button type="button" onclick="openInactiveModal('${d.name.replace(/'/g,"\\'")}','${d.setInactive}','${d.csrf}')"
                            class="w-full flex items-center gap-2.5 px-4 py-2 text-sm text-gray-500 hover:bg-gray-50">
                            <i class="fas fa-user-slash w-4"></i> Set Inactive</button>`;
            }
        }

        // Tombol kirim notifikasi WA isolir — hanya muncul kalau pelanggan dalam status isolir & punya nomor WA
        if (d.notifySuspension) {
            html += `<button type="button" onclick="confirmDialog('Kirim notifikasi isolir ke WA ${d.name}?',function(){custSubmit('${d.notifySuspension}','${d.csrf}')})"
                        class="w-full flex items-center gap-2.5 px-4 py-2 text-sm text-emerald-600 hover:bg-emerald-50">
                        <i class="fab fa-whatsapp w-4"></i> Kirim WA Isolir</button>`;
        }

        html += `<div class="my-1 border-t border-gray-100"></div>`;
        html += `<button type="button" onclick="confirmDialog('Hapus pelanggan ${d.name}?',function(){custSubmit('${d.delete}','${d.csrf}','DELETE')})"
                    class="w-full flex items-center gap-2.5 px-4 py-2 text-sm text-red-600 hover:bg-red-50">
                    <i class="fas fa-trash w-4"></i> Hapus</button>`;

        dropdown.innerHTML = html;

        // Ukur tinggi dropdown sebelum ditampilkan
        dropdown.style.visibility = 'hidden';
        dropdown.style.display = 'block';
        const dh = dropdown.offsetHeight;
        dropdown.style.visibility = '';

        const r   = btn.getBoundingClientRect();
        const dw  = 176;
        const spaceBelow = window.innerHeight - r.bottom;
        const spaceAbove = r.top;
        const top = (spaceBelow >= dh + 8 || spaceBelow >= spaceAbove)
            ? r.bottom + 4
            : r.top - dh - 4;
        const left = Math.max(8, Math.min(r.left + r.width / 2 - dw / 2, window.innerWidth - dw - 8));
        dropdown.style.top  = top  + 'px';
        dropdown.style.left = left + 'px';
    }

    // Salin data pelanggan ke clipboard. Data dibaca dari window._custCopyData (di-set saat menu dibuka).
    // PENTING: harus di-expose ke window agar dapat dipanggil dari atribut onclick HTML (scope IIFE).
    window.custCopy = function () {
        const data = window._custCopyData || {};
        const text =
            'ID Pelanggan : ' + (data.customer_id || '-') + '\n' +
            'Nama         : ' + (data.name        || '-') + '\n' +
            'No. WhatsApp : ' + (data.whatsapp    || '-') + '\n' +
            'Zona         : ' + (data.zone        || '-') + '\n' +
            'ID PPPoE     : ' + (data.pppoe       || '-') + '\n' +
            'Alamat       : ' + (data.address     || '-') + '\n' +
            'Lokasi       : ' + (data.location    || '-');

        // Sinkron: pakai execCommand (jaminan dapat user gesture context).
        const execCopy = (str) => {
            const ta = document.createElement('textarea');
            ta.value = str;
            ta.setAttribute('readonly', '');
            ta.style.cssText = 'position:fixed;top:0;left:0;width:2em;height:2em;padding:0;border:0;outline:0;background:transparent';
            document.body.appendChild(ta);
            ta.focus();
            ta.select();
            ta.setSelectionRange(0, str.length);
            let ok = false;
            try { ok = document.execCommand('copy'); } catch (e) {}
            ta.remove();
            return ok;
        };

        // Modal sukses minimalis — tutup otomatis 1 detik, tanpa preview data.
        const showSuccessModal = () => {
            const old = document.getElementById('cust-copy-modal'); if (old) old.remove();
            const m = document.createElement('div');
            m.id = 'cust-copy-modal';
            m.style.cssText = 'position:fixed;inset:0;z-index:100002;display:flex;align-items:center;justify-content:center;background:rgba(0,0,0,0.45);backdrop-filter:blur(2px);pointer-events:none';
            m.innerHTML =
                '<div style="background:#fff;border-radius:16px;padding:20px 28px;box-shadow:0 25px 50px -12px rgba(0,0,0,0.25);display:flex;align-items:center;gap:14px">'
              + '  <div style="width:42px;height:42px;border-radius:9999px;background:#dcfce7;color:#16a34a;display:inline-flex;align-items:center;justify-content:center;font-size:20px;flex:0 0 auto"><i class="fas fa-check"></i></div>'
              + '  <div><h4 style="margin:0;font-weight:700;color:#1f2937;font-size:15px">Data berhasil disalin</h4>'
              + '  <p style="margin:2px 0 0;font-size:12.5px;color:#6b7280">Tempelkan dengan Ctrl/Cmd+V</p></div>'
              + '</div>';
            document.body.appendChild(m);
            // Tutup otomatis setelah 1 detik
            setTimeout(() => m.remove(), 1000);
        };

        // Modal gagal — beri prompt teks ter-pilih supaya user manual Ctrl+C.
        const showFailureModal = () => {
            const old = document.getElementById('cust-copy-modal'); if (old) old.remove();
            const m = document.createElement('div');
            m.id = 'cust-copy-modal';
            m.style.cssText = 'position:fixed;inset:0;z-index:100002;display:flex;align-items:center;justify-content:center;background:rgba(0,0,0,0.55);padding:1rem';
            m.innerHTML =
                '<div style="background:#fff;border-radius:16px;max-width:460px;width:100%;box-shadow:0 25px 50px -12px rgba(0,0,0,0.25);overflow:hidden">'
              + '<div style="padding:22px 22px 14px"><h4 style="margin:0 0 6px;font-weight:700;color:#1f2937;font-size:16px"><i class="fas fa-triangle-exclamation" style="color:#f59e0b;margin-right:8px"></i>Salin otomatis tidak dapat dilakukan</h4>'
              + '<p style="margin:0;font-size:13px;color:#6b7280">Browser memblokir clipboard. Pilih teks di bawah lalu tekan <strong>Ctrl/Cmd+C</strong>.</p></div>'
              + '<textarea readonly id="cust-copy-textarea" style="margin:0 22px;width:calc(100% - 44px);height:130px;padding:12px 14px;border:1px solid #e5e7eb;border-radius:10px;font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-size:12px;color:#374151;line-height:1.5;resize:none">'+text.replace(/&/g,'&amp;').replace(/</g,'&lt;')+'</textarea>'
              + '<div style="padding:14px 22px 18px;display:flex;justify-content:flex-end"><button type="button" id="cust-copy-close" style="padding:9px 22px;border:0;border-radius:10px;background:#374151;color:#fff;font-size:13.5px;font-weight:600;cursor:pointer">Tutup</button></div></div>';
            document.body.appendChild(m);
            m.addEventListener('click', e => { if (e.target === m) m.remove(); });
            document.getElementById('cust-copy-close').onclick = () => m.remove();
            const ta = document.getElementById('cust-copy-textarea');
            setTimeout(() => { ta.focus(); ta.select(); ta.setSelectionRange(0, text.length); }, 100);
        };

        // Coba modern API DAN execCommand bersamaan. Sukses kalau salah satu OK.
        let modernOk = false, legacyOk = false;
        const finish = () => {
            closeMenu();
            (modernOk || legacyOk) ? showSuccessModal() : showFailureModal();
        };

        // execCommand dijalankan sinkron (pasti dapat user gesture context)
        legacyOk = execCopy(text);

        if (navigator.clipboard?.writeText) {
            navigator.clipboard.writeText(text)
                .then(() => { modernOk = true; finish(); })
                .catch(() => finish());
        } else {
            finish();
        }
    };

    document.querySelectorAll('.cust-menu-btn').forEach(btn => {
        btn.addEventListener('click', function (e) {
            e.stopPropagation();
            if (activeBtn === this) { closeMenu(); return; }
            activeBtn = this;
            openMenu(this);
        });
    });

    document.addEventListener('click', closeMenu);
    window.addEventListener('scroll', closeMenu, true);
}());

function custSubmit(action, csrf, method, extra) {
    const f = document.createElement('form');
    f.method = 'POST'; f.action = action;
    const t = document.createElement('input');
    t.type = 'hidden'; t.name = '_token'; t.value = csrf;
    f.appendChild(t);
    if (method === 'DELETE') {
        const m = document.createElement('input');
        m.type = 'hidden'; m.name = '_method'; m.value = 'DELETE';
        f.appendChild(m);
    }
    // Field tambahan (mis. send_wa untuk isolir dengan/ tanpa notifikasi WA).
    if (extra && typeof extra === 'object') {
        Object.keys(extra).forEach(function (k) {
            const i = document.createElement('input');
            i.type = 'hidden'; i.name = k; i.value = extra[k];
            f.appendChild(i);
        });
    }
    document.body.appendChild(f); f.submit();
}
// ─────────────────────────────────────────────────────────────────────

// ── Import file handler ───────────────────────────────────────────────
function handleImportFile(input) {
    if (!input.files || !input.files[0]) return;
    const file = input.files[0];
    const zone = document.getElementById('drop-zone');
    document.getElementById('drop-label').textContent = file.name;
    document.getElementById('drop-icon').style.color = '#16a34a';
    zone.style.borderColor = '#16a34a';
    zone.style.background  = '#f0fdf4';
    const btn = document.getElementById('btn-import-submit');
    btn.disabled = false;
    btn.style.opacity = '1';
}
function handleImportDrop(event) {
    event.preventDefault();
    const zone = document.getElementById('drop-zone');
    zone.style.borderColor = '#d1d5db';
    zone.style.background  = '';
    const file = event.dataTransfer.files[0];
    if (!file) return;
    const allowed = ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                     'application/vnd.ms-excel', 'text/csv', 'application/csv'];
    if (!allowed.includes(file.type) && !file.name.match(/\.(xlsx|xls|csv)$/i)) {
        alert('Format file tidak didukung. Gunakan .xlsx, .xls, atau .csv');
        return;
    }
    const dt = new DataTransfer();
    dt.items.add(file);
    document.getElementById('import-file-input').files = dt.files;
    handleImportFile(document.getElementById('import-file-input'));
}
document.getElementById('form-import').addEventListener('submit', function() {
    const btn = document.getElementById('btn-import-submit');
    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin" style="margin-right:6px"></i> Memproses...';
});
document.addEventListener('keydown', e => {
    if (e.key === 'Escape') {
        document.getElementById('modal-import').classList.add('hidden');
        closeInactiveModal();
        closeTempOffModal();
    }
});
// ─────────────────────────────────────────────────────────────────────

// ── Set Inactive Modal ────────────────────────────────────────────────
function openInactiveModal(name, url, csrf) {
    document.getElementById('inactive-modal-name').textContent = name;
    document.getElementById('form-set-inactive').action = url;
    document.querySelector('#form-set-inactive input[name="_token"]').value = csrf;
    // Default ke hari ini
    const today = new Date().toISOString().split('T')[0];
    document.getElementById('inactive-date-input').value = today;
    document.getElementById('inactive-date-input').min   = today;
    document.getElementById('modal-scheduled-inactive').classList.remove('hidden');
}
function closeInactiveModal() {
    document.getElementById('modal-scheduled-inactive').classList.add('hidden');
}
// ─────────────────────────────────────────────────────────────────────

// ── Set Off Sementara Modal ────────────────────────────────────────────
function openTempOffModal(name, url, csrf) {
    document.getElementById('temp-off-modal-name').textContent = name;
    document.getElementById('form-set-temp-off').action = url;
    document.querySelector('#form-set-temp-off input[name="_token"]').value = csrf;
    const today = new Date().toISOString().split('T')[0];
    document.getElementById('temp-off-date-input').value = today;
    document.getElementById('temp-off-date-input').min   = today;
    document.getElementById('modal-temp-off').classList.remove('hidden');
}
function closeTempOffModal() {
    document.getElementById('modal-temp-off').classList.add('hidden');
}
// ─────────────────────────────────────────────────────────────────────

const PPPOE_ACTIVE_URL = '{{ route('customers.active-pppoe') }}';
const PPPOE_CACHE_KEY  = 'pppoe_active_cache';
const PPPOE_TTL_MS     = 5 * 60 * 1000; // 5 menit

function applyPppoeStatus(activeSet) {
    document.querySelectorAll('.pppoe-badge').forEach(el => {
        const uname = el.dataset.pppoe;
        if (!uname) return;
        if (activeSet.has(uname)) {
            el.className = 'text-xs font-mono pppoe-badge font-semibold text-green-600';
            el.title = 'Online';
        } else {
            el.className = 'text-xs font-mono pppoe-badge font-semibold text-red-500';
            el.title = 'Offline';
        }
    });
    document.querySelectorAll('.pppoe-dot').forEach(el => {
        const uname = el.dataset.pppoe;
        if (!uname) return;
        if (activeSet.has(uname)) {
            el.classList.remove('hidden');
            el.className = el.className.replace('bg-red-400', 'bg-green-400');
            el.title = 'Online';
        } else {
            el.classList.remove('hidden');
            el.className = el.className.replace('bg-green-400', 'bg-red-400');
            el.title = 'Offline';
        }
    });
}

// Isi kolom NAS (mode Technical) dari hasil "Cek Online". Nama NAS berasal dari
// tabel `nas` di DB RADIUS, jadi disisipkan sebagai TEXT (append), bukan innerHTML,
// supaya shortname/description yang berisi karakter HTML tidak ikut dieksekusi.
function applyNasInfo(nasMap) {
    document.querySelectorAll('.nas-badge').forEach(el => {
        const uname = el.dataset.nasUser;
        const nas   = uname ? (nasMap[uname] || null) : null;
        el.textContent = '';
        if (nas) {
            const badge = document.createElement('span');
            badge.className = 'inline-flex items-center gap-1 px-2 py-0.5 text-[11px] font-semibold rounded-full bg-sky-100 text-sky-700';
            const icon = document.createElement('i');
            icon.className = 'fas fa-server text-[9px]';
            badge.appendChild(icon);
            badge.append(nas);
            el.appendChild(badge);
        } else {
            const dash = document.createElement('span');
            dash.className = 'text-xs text-gray-300';
            dash.textContent = '—';
            el.appendChild(dash);
        }
    });
}

function updatePppoeLabel(activeSet) {
    const allDots  = document.querySelectorAll('.pppoe-dot');
    const online   = [...allDots].filter(el => activeSet.has(el.dataset.pppoe)).length;
    const offline  = allDots.length - online;
    document.getElementById('label-pppoe').innerHTML =
        `<span class="text-green-600 font-semibold">${online} online</span>`
        + ` <span class="text-gray-300">|</span> `
        + `<span class="text-red-500 font-semibold">${offline} offline</span>`;
    document.getElementById('icon-pppoe').className = 'fas fa-wifi text-green-600';
}

async function refreshPppoe() {
    const btn  = document.getElementById('btn-pppoe-refresh');
    const icon = document.getElementById('icon-pppoe');
    btn.disabled = true;
    icon.className = 'fas fa-spinner animate-spin';
    document.getElementById('label-pppoe').textContent = 'Memuat…';

    try {
        // Hanya cek MikroTik & username yang ADA di halaman/filter ini (lebih cepat:
        // tidak konek ke semua MikroTik, cukup yang dipakai pelanggan yang tampil).
        const dots     = document.querySelectorAll('.pppoe-dot');
        const mtIds    = [...new Set([...dots].map(d => d.dataset.mt).filter(Boolean))];
        const usernames = [...new Set([...dots].map(d => d.dataset.pppoe).filter(Boolean))];
        const params = new URLSearchParams();
        mtIds.forEach(id => params.append('device_ids[]', id));
        usernames.forEach(u => params.append('usernames[]', u));
        const url  = PPPOE_ACTIVE_URL + (params.toString() ? ('?' + params.toString()) : '');
        const res  = await fetch(url);
        const data = await res.json();
        const activeSet = new Set(data.online || []);
        sessionStorage.setItem(PPPOE_CACHE_KEY, JSON.stringify({ online: data.online, nas: data.nas || {}, ts: Date.now() }));
        applyPppoeStatus(activeSet);
        applyNasInfo(data.nas || {});
        updatePppoeLabel(activeSet);
        const cb = document.getElementById('pppoe-cache-badge');
        if (cb) cb.style.display = 'none';
    } catch (e) {
        icon.className = 'fas fa-exclamation-triangle text-red-500';
        document.getElementById('label-pppoe').textContent = 'Gagal';
    } finally {
        btn.disabled = false;
    }
}

// Saat halaman load: pakai cache sessionStorage jika masih valid, jangan auto-fetch
(function () {
    try {
        const raw = sessionStorage.getItem(PPPOE_CACHE_KEY);
        if (raw) {
            const cache = JSON.parse(raw);
            if (Date.now() - cache.ts <= PPPOE_TTL_MS) {
                const activeSet = new Set(cache.online || []);
                applyPppoeStatus(activeSet);
                applyNasInfo(cache.nas || {});
                updatePppoeLabel(activeSet);
                const cb = document.getElementById('pppoe-cache-badge');
                if (cb) { cb.style.display = 'inline-flex'; }
                return;
            }
        }
    } catch {}
    // Belum ada cache — tampilkan abu-abu, tunggu user klik
})();

function changePerPage(val) {
    const url = new URL(window.location);
    url.searchParams.set('per_page', val);
    url.searchParams.set('page', 1);
    window.location = url;
}

const checkAll = document.getElementById('check-all');
const rowChecks = document.querySelectorAll('.row-check');
const bulkActionsBar = document.getElementById('bulk-actions');
const bulkActionSelect = document.getElementById('bulk-action-select');
const bulkActionInput = document.getElementById('bulk-action-input');
const bulkForm = document.getElementById('bulk-form');
const countEl = document.getElementById('selected-count');

function updateBulkBar() {
    const checked = document.querySelectorAll('.row-check:checked').length;
    countEl.textContent = checked;
    bulkActionsBar.classList.toggle('hidden', checked === 0);
    bulkActionsBar.classList.toggle('inline-flex', checked > 0);
}

checkAll.addEventListener('change', function() { rowChecks.forEach(c => c.checked = this.checked); updateBulkBar(); });
rowChecks.forEach(c => c.addEventListener('change', function() { checkAll.checked = [...rowChecks].every(c => c.checked); updateBulkBar(); }));

document.getElementById('bulk-apply-btn').addEventListener('click', function() {
    const action = bulkActionSelect.value;
    if (!action) { alertDialog('Pilih aksi terlebih dahulu.'); return; }
    const checkedBoxes = [...document.querySelectorAll('.row-check:checked')];
    if (!checkedBoxes.length) { alertDialog('Pilih minimal satu pelanggan.'); return; }

    // Pindah router MikroTik → buka modal pilih router tujuan.
    if (action === 'move_router') {
        document.getElementById('move-router-count').textContent = checkedBoxes.length;
        document.getElementById('move-router-target').value = '';
        document.getElementById('move-router-modal').classList.remove('hidden');
        document.getElementById('move-router-modal').classList.add('flex');
        return;
    }

    // Pindah antar perusahaan → endpoint & konfirmasi khusus (lintas-DB, sulit dibatalkan).
    if (action === 'transfer') {
        confirmDialog('Pindahkan ' + checkedBoxes.length + ' pelanggan ISP terpilih ke perusahaan lain beserta SELURUH riwayatnya? Tindakan lintas-perusahaan ini sulit dibatalkan. Pelanggan reseller (jika ikut tercentang) akan dilewati.', function() {
            const f = document.createElement('form');
            f.method = 'POST';
            f.action = '{{ route("customers.bulk-transfer") }}';
            const csrf = document.createElement('input');
            csrf.type = 'hidden'; csrf.name = '_token'; csrf.value = '{{ csrf_token() }}';
            f.appendChild(csrf);
            checkedBoxes.forEach(cb => {
                const inp = document.createElement('input');
                inp.type = 'hidden'; inp.name = 'ids[]'; inp.value = cb.value;
                f.appendChild(inp);
            });
            document.body.appendChild(f);
            f.submit();
        }, 'Ya, Pindahkan');
        return;
    }

    const labels = { activate: 'Aktifkan', suspend: 'Isolir', suspend_wa: 'Isolir & Kirim Notifikasi WA', set_inactive: 'Set Inactive', delete: 'Hapus' };
    confirmDialog((labels[action] || action) + ' ' + checkedBoxes.length + ' pelanggan yang dipilih?', function() {
        const f = document.createElement('form');
        f.method = 'POST';
        f.action = '{{ route("customers.bulk-action") }}';

        const csrf = document.createElement('input');
        csrf.type = 'hidden'; csrf.name = '_token'; csrf.value = '{{ csrf_token() }}';
        f.appendChild(csrf);

        const act = document.createElement('input');
        act.type = 'hidden'; act.name = 'action'; act.value = action;
        f.appendChild(act);

        checkedBoxes.forEach(cb => {
            const inp = document.createElement('input');
            inp.type = 'hidden'; inp.name = 'ids[]'; inp.value = cb.value;
            f.appendChild(inp);
        });

        document.body.appendChild(f);
        f.submit();
    }, action === 'delete' ? 'Ya, Hapus' : 'Ya, Lanjutkan');
});

// ── Edit Massal (Email / Zona / Paket) ──────────────────────────────────
function openBulkEditModal() {
    const checkedBoxes = [...document.querySelectorAll('.row-check:checked')];
    if (!checkedBoxes.length) { alertDialog('Pilih minimal satu pelanggan.'); return; }

    const idsWrap = document.getElementById('bulk-edit-ids');
    idsWrap.innerHTML = '';
    checkedBoxes.forEach(cb => {
        const inp = document.createElement('input');
        inp.type = 'hidden'; inp.name = 'ids[]'; inp.value = cb.value;
        idsWrap.appendChild(inp);
    });
    document.getElementById('bulk-edit-count').textContent = checkedBoxes.length;

    // Reset field
    document.querySelectorAll('.bulk-field-toggle').forEach(t => {
        t.checked = false;
        const tgt = document.getElementById(t.dataset.target);
        if (tgt) { tgt.disabled = true; tgt.value = ''; }
        if (typeof syncBulkTrigger === 'function') syncBulkTrigger(t.dataset.target, false);
    });
    bulkFilterByRegional();

    document.getElementById('modal-bulk-edit').classList.remove('hidden');
}
function closeBulkEditModal() {
    document.getElementById('modal-bulk-edit').classList.add('hidden');
}
// Saring opsi Zona & Paket berdasarkan Regional yang dipilih
function bulkFilterByRegional() {
    const regToggle = document.querySelector('.bulk-field-toggle[value="regional_id"]');
    const regSelect = document.getElementById('be-regional');
    const active    = regToggle && regToggle.checked && regSelect.value;
    const regId     = regSelect.value;

    ['be-zone', 'be-package'].forEach(id => {
        const sel = document.getElementById(id);
        [...sel.options].forEach(opt => {
            if (!opt.value) return; // placeholder selalu tampil
            const match = !active || opt.dataset.regional === regId;
            opt.hidden   = !match;
            opt.disabled = !match;
        });
        // Bersihkan pilihan yang tidak lagi cocok dengan regional
        if (sel.selectedOptions[0] && sel.selectedOptions[0].hidden) sel.value = '';
    });
}
// Selaraskan tampilan trigger searchable (bila select sudah di-enhance) dgn status
// aktif/nonaktif field — supaya jelas mana yang akan diubah. Aman utk field non-select
// (mis. Email input: closest('.sse') null → dilewati).
function syncBulkTrigger(id, enabled) {
    const trig = document.getElementById(id)?.closest('.sse')?.querySelector('.sse-trigger');
    if (!trig) return;
    trig.style.opacity       = enabled ? '' : '0.5';
    trig.style.pointerEvents = enabled ? '' : 'none';
    trig.style.background     = enabled ? '' : '#f9fafb';
}
document.querySelectorAll('.bulk-field-toggle').forEach(t => {
    t.addEventListener('change', function() {
        const tgt = document.getElementById(this.dataset.target);
        if (tgt) { tgt.disabled = !this.checked; if (this.checked) tgt.focus(); else tgt.value = ''; }
        syncBulkTrigger(this.dataset.target, this.checked);
        if (this.value === 'regional_id') bulkFilterByRegional();
    });
});
document.getElementById('form-bulk-edit').addEventListener('submit', function(e) {
    const toggles = [...document.querySelectorAll('.bulk-field-toggle:checked')];
    if (!toggles.length) { e.preventDefault(); alertDialog('Centang minimal satu field untuk diubah.'); return; }
    for (const t of toggles) {
        const tgt = document.getElementById(t.dataset.target);
        if (tgt && !String(tgt.value).trim()) {
            e.preventDefault();
            alertDialog('Isi nilai untuk field "' + t.parentElement.textContent.trim() + '".');
            tgt.focus();
            return;
        }
    }
});
</script>
@endpush
@endsection
