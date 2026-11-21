@extends('layouts.reseller-portal')
@section('title', 'Import Data')
@section('header', 'Import Data')

@section('content')
<div class="space-y-6">

    <div>
        <h1 class="text-2xl font-bold text-gray-800">Import Data</h1>
        <p class="text-sm text-gray-500 mt-1">Import massal data melalui file CSV/Excel. Unduh template, isi data, lalu upload. Permintaan import akan diproses setelah mendapat persetujuan admin.</p>
    </div>

    @if(session('import_success'))
    <div class="p-4 bg-emerald-50 border border-emerald-200 rounded-xl text-emerald-800 text-sm flex items-start gap-3">
        <i class="fas fa-check-circle mt-0.5 text-emerald-500"></i>
        <div class="flex-1">
            <p class="font-semibold">{{ session('import_success') }}</p>
            @if(session('import_errors') && count(session('import_errors')) > 0)
            <ul class="mt-2 space-y-0.5 text-xs text-emerald-700 list-disc list-inside max-h-40 overflow-y-auto">
                @foreach(session('import_errors') as $err)<li>{{ $err }}</li>@endforeach
            </ul>
            @endif
        </div>
    </div>
    @endif

    @if(session('error'))
    <div class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-800 text-sm flex items-start gap-3">
        <i class="fas fa-circle-exclamation mt-0.5 text-red-500"></i>
        <p>{{ session('error') }}</p>
    </div>
    @endif

    {{-- Info approval banner --}}
    <div class="p-4 bg-blue-50 border border-blue-200 rounded-xl text-blue-800 text-sm flex items-start gap-3">
        <i class="fas fa-info-circle mt-0.5 text-blue-500 shrink-0"></i>
        <p>Semua permintaan import memerlukan <strong>persetujuan admin</strong> sebelum data dimasukkan ke sistem. Anda akan mendapat notifikasi setelah diproses.</p>
    </div>

    {{-- Riwayat permintaan --}}
    @if($pendingRequests->isNotEmpty())
    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="px-5 py-3 border-b border-gray-100 flex items-center gap-2">
            <i class="fas fa-clock-rotate-left text-gray-400 text-sm"></i>
            <h3 class="font-semibold text-gray-700 text-sm">Riwayat Permintaan Import</h3>
        </div>
        <div class="divide-y divide-gray-50">
            @foreach($pendingRequests as $req)
            @php
                $statusCfg = match($req->status) {
                    'pending'  => ['bg' => 'bg-amber-50',   'text' => 'text-amber-700',  'dot' => 'bg-amber-400',  'label' => 'Menunggu'],
                    'approved' => ['bg' => 'bg-emerald-50', 'text' => 'text-emerald-700','dot' => 'bg-emerald-400','label' => 'Disetujui'],
                    'rejected' => ['bg' => 'bg-red-50',     'text' => 'text-red-700',    'dot' => 'bg-red-400',    'label' => 'Ditolak'],
                    default    => ['bg' => 'bg-gray-50',    'text' => 'text-gray-700',   'dot' => 'bg-gray-400',   'label' => $req->status],
                };
            @endphp
            <div class="px-5 py-3 flex items-center justify-between gap-3">
                <div class="flex items-center gap-3 min-w-0">
                    <div class="w-2 h-2 rounded-full {{ $statusCfg['dot'] }} shrink-0"></div>
                    <div class="min-w-0">
                        <p class="text-sm font-medium text-gray-800">{{ $req->typeLabel() }}</p>
                        <p class="text-xs text-gray-400">{{ $req->filename }} &bull; {{ $req->total_rows }} baris &bull; {{ $req->created_at->locale('id')->diffForHumans() }}</p>
                        @if($req->admin_notes)
                        <p class="text-xs text-gray-500 mt-0.5 italic">Catatan: {{ $req->admin_notes }}</p>
                        @endif
                    </div>
                </div>
                <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold {{ $statusCfg['bg'] }} {{ $statusCfg['text'] }} shrink-0">
                    {{ $statusCfg['label'] }}
                </span>
            </div>
            @endforeach
        </div>
    </div>
    @endif

    @php
    $sections = [
        ['type' => 'vlan',           'icon' => 'fa-diagram-project',     'color' => 'blue',  'title' => 'Import VLAN',           'desc' => 'Import data VLAN jaringan.',           'cols' => 'vlan_id*, nama*, deskripsi, aktif'],
        ['type' => 'zona',           'icon' => 'fa-map-marker-alt',      'color' => 'green', 'title' => 'Import Zona',           'desc' => 'Import zona layanan/coverage area.',  'cols' => 'nama*, deskripsi, aktif'],
        ['type' => 'jenis-gangguan', 'icon' => 'fa-triangle-exclamation','color' => 'red',   'title' => 'Import Jenis Gangguan', 'desc' => 'Import kategori jenis tiket gangguan.','cols' => 'nama*, deskripsi, warna, aktif, tampil_di_app'],
    ];
    $colorMap = [
        'blue'  => ['bg' => 'bg-blue-50',  'icon' => 'text-blue-600',  'btn' => 'bg-blue-600 hover:bg-blue-700',  'border' => 'border-blue-200'],
        'green' => ['bg' => 'bg-green-50', 'icon' => 'text-green-600', 'btn' => 'bg-green-600 hover:bg-green-700','border' => 'border-green-200'],
        'red'   => ['bg' => 'bg-red-50',   'icon' => 'text-red-600',   'btn' => 'bg-red-600 hover:bg-red-700',    'border' => 'border-red-200'],
    ];
    $pendingByType = $pendingRequests->where('status', 'pending')->pluck('id', 'type');
    @endphp

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
        @foreach($sections as $s)
        @php
            $c = $colorMap[$s['color']];
            $hasPending = isset($pendingByType[$s['type']]);
        @endphp
        <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden {{ $hasPending ? 'opacity-75' : '' }}">
            <div class="flex items-center gap-4 px-5 py-4 border-b border-gray-100">
                <div class="w-10 h-10 rounded-xl {{ $c['bg'] }} flex items-center justify-center shrink-0">
                    <i class="fas {{ $s['icon'] }} {{ $c['icon'] }}"></i>
                </div>
                <div class="flex-1 min-w-0">
                    <h3 class="font-semibold text-gray-800 text-sm">{{ $s['title'] }}</h3>
                    <p class="text-xs text-gray-400 mt-0.5">{{ $hasPending ? 'Ada permintaan yang menunggu persetujuan admin' : $s['desc'] }}</p>
                </div>
                <a href="{{ route('reseller.import.template', $s['type']) }}"
                   class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-lg border {{ $c['border'] }} {{ $c['icon'] }} bg-white hover:{{ $c['bg'] }} transition-colors shrink-0">
                    <i class="fas fa-download text-[10px]"></i> Template
                </a>
            </div>
            <div class="px-5 py-4">
                <p class="text-[11px] text-gray-400 mb-3 font-mono">Kolom: {{ $s['cols'] }} &nbsp;<span class="text-red-400">*wajib</span></p>
                @if($hasPending)
                <div class="flex items-center gap-2 px-3 py-2 bg-amber-50 border border-amber-200 rounded-lg text-amber-700 text-xs">
                    <i class="fas fa-clock"></i>
                    <span>Menunggu persetujuan admin untuk permintaan sebelumnya.</span>
                </div>
                @else
                <form method="POST" action="{{ route('reseller.import.do', $s['type']) }}"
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
                @endif
            </div>
        </div>
        @endforeach
    </div>

    {{-- Import Pelanggan reseller --}}
    @php $hasPendingCustomer = isset($pendingByType['customer']); @endphp
    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden {{ $hasPendingCustomer ? 'opacity-75' : '' }}">
        <div class="flex items-center gap-4 px-5 py-4 border-b border-gray-100">
            <div class="w-10 h-10 rounded-xl bg-indigo-50 flex items-center justify-center shrink-0">
                <i class="fas fa-users text-indigo-600"></i>
            </div>
            <div class="flex-1 min-w-0">
                <h3 class="font-semibold text-gray-800 text-sm">Import Pelanggan</h3>
                <p class="text-xs text-gray-400 mt-0.5">{{ $hasPendingCustomer ? 'Ada permintaan yang menunggu persetujuan admin' : 'Import data pelanggan massal. Template berisi petunjuk lengkap dan referensi zona, paket.' }}</p>
            </div>
            <a href="{{ route('reseller.customers.import-template') }}"
               class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-lg border border-indigo-200 text-indigo-600 bg-white hover:bg-indigo-50 transition-colors shrink-0">
                <i class="fas fa-download text-[10px]"></i> Template
            </a>
        </div>
        <div class="px-5 py-4">
            <p class="text-[11px] text-gray-400 mb-3 font-mono">Kolom: nama*, alamat*, whatsapp, zona, paket, mikrotik, status (active/inactive/off_sementara), pppoe_username, olt_port, olt_sn, ... &nbsp;<span class="text-red-400">*wajib</span></p>
            <p class="text-[11px] text-pink-500 mb-2"><i class="fas fa-info-circle"></i> Kolom <b>reseller</b> diabaikan — pelanggan otomatis ter-assign ke akun Anda.</p>
            @if($hasPendingCustomer)
            <div class="flex items-center gap-2 px-3 py-2 bg-amber-50 border border-amber-200 rounded-lg text-amber-700 text-xs">
                <i class="fas fa-clock"></i>
                <span>Menunggu persetujuan admin untuk permintaan sebelumnya.</span>
            </div>
            @else
            <form method="POST" action="{{ route('reseller.customers.import') }}" enctype="multipart/form-data">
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
            @endif
        </div>
    </div>

</div>
@endsection
