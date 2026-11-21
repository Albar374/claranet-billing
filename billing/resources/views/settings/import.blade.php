@extends('layouts.app')
@section('title', 'Import Data')
@section('breadcrumb')
<a href="{{ route('settings.index') }}" class="hover:text-gray-700">Pengaturan</a>
<i class="fas fa-chevron-right text-[10px] mx-1.5 text-gray-400"></i>
<span>Import Data</span>
@endsection

@section('content')
<div class="space-y-6">

    <div>
        <h1 class="text-2xl font-bold text-gray-900">Import Data</h1>
        <p class="text-sm text-gray-500 mt-1">Import massal data melalui file CSV. Unduh template, isi data, lalu upload.</p>
    </div>

    @if(session('import_success'))
    <div class="p-4 bg-emerald-50 border border-emerald-200 rounded-xl text-emerald-800 text-sm flex items-start gap-3">
        <i class="fas fa-check-circle mt-0.5 text-emerald-500"></i>
        <div>
            <p class="font-semibold">{{ session('import_success') }}</p>
            @if(session('import_errors') && count(session('import_errors')) > 0)
            <ul class="mt-2 space-y-0.5 text-xs text-emerald-700 list-disc list-inside">
                @foreach(session('import_errors') as $err)<li>{{ $err }}</li>@endforeach
            </ul>
            @endif
        </div>
    </div>
    @endif

    @php
    $sections = [
        ['type' => 'vlan',            'icon' => 'fa-diagram-project', 'color' => 'blue',   'title' => 'Import VLAN',           'desc' => 'Import data VLAN jaringan.', 'cols' => 'vlan_id*, nama*, deskripsi, aktif'],
        ['type' => 'zona',            'icon' => 'fa-map-marker-alt',  'color' => 'green',  'title' => 'Import Zona',           'desc' => 'Import zona layanan/coverage area.', 'cols' => 'nama*, deskripsi, aktif'],
        ['type' => 'addon',           'icon' => 'fa-puzzle-piece',    'color' => 'purple', 'title' => 'Import Addon',          'desc' => 'Import layanan tambahan/add-on paket.', 'cols' => 'nama*, deskripsi, harga, urutan, aktif'],
        ['type' => 'jenis-gangguan',  'icon' => 'fa-triangle-exclamation', 'color' => 'red', 'title' => 'Import Jenis Gangguan', 'desc' => 'Import kategori jenis tiket gangguan.', 'cols' => 'nama*, deskripsi, warna, aktif, tampil_di_app'],
        ['type' => 'jenis-perbaikan', 'icon' => 'fa-wrench',          'color' => 'amber',  'title' => 'Import Jenis Perbaikan','desc' => 'Import jenis perbaikan untuk tiket teknisi.', 'cols' => 'nama*, deskripsi, poin, ganti_perangkat, aktif'],
    ];
    $colorMap = [
        'blue'   => ['bg' => 'bg-blue-50',   'icon' => 'text-blue-600',   'btn' => 'bg-blue-600 hover:bg-blue-700',   'border' => 'border-blue-200'],
        'green'  => ['bg' => 'bg-green-50',  'icon' => 'text-green-600',  'btn' => 'bg-green-600 hover:bg-green-700', 'border' => 'border-green-200'],
        'purple' => ['bg' => 'bg-purple-50', 'icon' => 'text-purple-600', 'btn' => 'bg-purple-600 hover:bg-purple-700','border' => 'border-purple-200'],
        'red'    => ['bg' => 'bg-red-50',    'icon' => 'text-red-600',    'btn' => 'bg-red-600 hover:bg-red-700',     'border' => 'border-red-200'],
        'amber'  => ['bg' => 'bg-amber-50',  'icon' => 'text-amber-600',  'btn' => 'bg-amber-600 hover:bg-amber-700', 'border' => 'border-amber-200'],
    ];
    @endphp

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
        @foreach($sections as $s)
        @php $c = $colorMap[$s['color']]; @endphp
        <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
            <div class="flex items-center gap-4 px-5 py-4 border-b border-gray-100">
                <div class="w-10 h-10 rounded-xl {{ $c['bg'] }} flex items-center justify-center shrink-0">
                    <i class="fas {{ $s['icon'] }} {{ $c['icon'] }}"></i>
                </div>
                <div class="flex-1 min-w-0">
                    <h3 class="font-semibold text-gray-800 text-sm">{{ $s['title'] }}</h3>
                    <p class="text-xs text-gray-400 mt-0.5">{{ $s['desc'] }}</p>
                </div>
                <a href="{{ route('settings.import.template', $s['type']) }}"
                   class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-lg border {{ $c['border'] }} {{ $c['icon'] }} bg-white hover:{{ $c['bg'] }} transition-colors shrink-0">
                    <i class="fas fa-download text-[10px]"></i> Template
                </a>
            </div>
            <div class="px-5 py-4">
                <p class="text-[11px] text-gray-400 mb-3 font-mono">Kolom: {{ $s['cols'] }} &nbsp;<span class="text-red-400">*wajib</span></p>
                <form method="POST" action="{{ route('settings.import.do', $s['type']) }}"
                      enctype="multipart/form-data" id="form-{{ $s['type'] }}">
                    @csrf
                    <div class="flex items-center gap-2">
                        <label class="flex-1 flex items-center gap-2 px-3 py-2 border border-gray-200 rounded-lg cursor-pointer hover:border-gray-300 transition-colors bg-gray-50"
                               for="file-{{ $s['type'] }}">
                            <i class="fas fa-paperclip text-gray-400 text-xs"></i>
                            <span class="text-xs text-gray-500 truncate" id="label-{{ $s['type'] }}">Pilih file CSV / Excel...</span>
                        </label>
                        <input type="file" name="file" id="file-{{ $s['type'] }}" accept=".csv,.xlsx,.xls" class="hidden"
                               onchange="document.getElementById('label-{{ $s['type'] }}').textContent = this.files[0]?.name || 'Pilih file...'">
                        <button type="submit"
                                class="px-4 py-2 {{ $c['btn'] }} text-white text-xs font-medium rounded-lg transition-colors shrink-0">
                            <i class="fas fa-upload mr-1"></i> Upload
                        </button>
                    </div>
                </form>
            </div>
        </div>
        @endforeach
    </div>

    {{-- Customer Import --}}
    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="flex items-center gap-4 px-5 py-4 border-b border-gray-100">
            <div class="w-10 h-10 rounded-xl bg-indigo-50 flex items-center justify-center shrink-0">
                <i class="fas fa-users text-indigo-600"></i>
            </div>
            <div class="flex-1 min-w-0">
                <h3 class="font-semibold text-gray-800 text-sm">Import Pelanggan</h3>
                <p class="text-xs text-gray-400 mt-0.5">Import data pelanggan massal. Template berisi petunjuk lengkap dan referensi zona, paket, reseller.</p>
            </div>
            <a href="{{ route('customers.import-template') }}"
               class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-lg border border-indigo-200 text-indigo-600 bg-white hover:bg-indigo-50 transition-colors shrink-0">
                <i class="fas fa-download text-[10px]"></i> Template
            </a>
        </div>
        <div class="px-5 py-4">
            <p class="text-[11px] text-gray-400 mb-3 font-mono">Kolom: nama*, alamat*, whatsapp, zona, paket, reseller, mikrotik, status (active/inactive/off_sementara), pppoe_username, olt_port, olt_sn, ... &nbsp;<span class="text-red-400">*wajib</span></p>
            <form method="POST" action="{{ route('customers.import') }}" enctype="multipart/form-data">
                @csrf
                <div class="flex items-center gap-2">
                    <label class="flex-1 flex items-center gap-2 px-3 py-2 border border-gray-200 rounded-lg cursor-pointer hover:border-gray-300 transition-colors bg-gray-50"
                           for="file-pelanggan">
                        <i class="fas fa-paperclip text-gray-400 text-xs"></i>
                        <span class="text-xs text-gray-500 truncate" id="label-pelanggan">Pilih file CSV / Excel...</span>
                    </label>
                    <input type="file" name="file" id="file-pelanggan" accept=".csv,.xlsx,.xls" class="hidden"
                           onchange="document.getElementById('label-pelanggan').textContent = this.files[0]?.name || 'Pilih file...'">
                    <button type="submit" class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-medium rounded-lg transition-colors shrink-0">
                        <i class="fas fa-upload mr-1"></i> Upload
                    </button>
                </div>
            </form>
        </div>
    </div>

</div>
@endsection
