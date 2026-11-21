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
        <p class="text-sm text-gray-500 mt-1">Import &amp; export massal data melalui file Excel / CSV. Unduh template, isi data, lalu upload. Tombol <b>Export</b> mengunduh data yang ada dengan kolom yang sama dengan template — bisa diedit lalu diimport ulang.</p>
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

    @if(session('import_error') || $errors->any())
    <div class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-800 text-sm flex items-start gap-3">
        <i class="fas fa-circle-exclamation mt-0.5 text-red-500"></i>
        <div>
            @if(session('import_error'))<p class="font-semibold">{{ session('import_error') }}</p>@endif
            @if($errors->any())
            <ul class="mt-1 space-y-0.5 text-xs text-red-700 list-disc list-inside">
                @foreach($errors->all() as $err)<li>{{ $err }}</li>@endforeach
            </ul>
            @endif
        </div>
    </div>
    @endif

    @php
    // Kelas ditulis literal agar ikut ter-scan Tailwind.
    $colorMap = [
        'blue'    => ['bg' => 'bg-blue-50',    'hover' => 'hover:bg-blue-50',    'icon' => 'text-blue-600',    'btn' => 'bg-blue-600 hover:bg-blue-700',       'border' => 'border-blue-200'],
        'green'   => ['bg' => 'bg-green-50',   'hover' => 'hover:bg-green-50',   'icon' => 'text-green-600',   'btn' => 'bg-green-600 hover:bg-green-700',     'border' => 'border-green-200'],
        'purple'  => ['bg' => 'bg-purple-50',  'hover' => 'hover:bg-purple-50',  'icon' => 'text-purple-600',  'btn' => 'bg-purple-600 hover:bg-purple-700',   'border' => 'border-purple-200'],
        'red'     => ['bg' => 'bg-red-50',     'hover' => 'hover:bg-red-50',     'icon' => 'text-red-600',     'btn' => 'bg-red-600 hover:bg-red-700',         'border' => 'border-red-200'],
        'amber'   => ['bg' => 'bg-amber-50',   'hover' => 'hover:bg-amber-50',   'icon' => 'text-amber-600',   'btn' => 'bg-amber-600 hover:bg-amber-700',     'border' => 'border-amber-200'],
        'teal'    => ['bg' => 'bg-teal-50',    'hover' => 'hover:bg-teal-50',    'icon' => 'text-teal-600',    'btn' => 'bg-teal-600 hover:bg-teal-700',       'border' => 'border-teal-200'],
        'indigo'  => ['bg' => 'bg-indigo-50',  'hover' => 'hover:bg-indigo-50',  'icon' => 'text-indigo-600',  'btn' => 'bg-indigo-600 hover:bg-indigo-700',   'border' => 'border-indigo-200'],
        'pink'    => ['bg' => 'bg-pink-50',    'hover' => 'hover:bg-pink-50',    'icon' => 'text-pink-600',    'btn' => 'bg-pink-600 hover:bg-pink-700',       'border' => 'border-pink-200'],
        'cyan'    => ['bg' => 'bg-cyan-50',    'hover' => 'hover:bg-cyan-50',    'icon' => 'text-cyan-600',    'btn' => 'bg-cyan-600 hover:bg-cyan-700',       'border' => 'border-cyan-200'],
        'orange'  => ['bg' => 'bg-orange-50',  'hover' => 'hover:bg-orange-50',  'icon' => 'text-orange-600',  'btn' => 'bg-orange-600 hover:bg-orange-700',   'border' => 'border-orange-200'],
        'emerald' => ['bg' => 'bg-emerald-50', 'hover' => 'hover:bg-emerald-50', 'icon' => 'text-emerald-600', 'btn' => 'bg-emerald-600 hover:bg-emerald-700', 'border' => 'border-emerald-200'],
    ];
    // Metode HTTP route (GET → tautan, POST → form upload) untuk kartu tautan ('link' / 'link_import').
    // Route tak ada / butuh parameter / ber-portal yang tak dimiliki user → [] (disembunyikan).
    $routeMethods = fn ($name): array => \App\Support\DataTransfer\Registry::routeMethods(is_string($name) ? $name : null, auth()->user());
    $groups = $groups ?? [];
    $counts = $counts ?? [];
    @endphp

    @foreach($groups as $groupKey => $group)
    <div class="space-y-3">
        <h2 class="text-sm font-semibold text-gray-500 uppercase tracking-wide">{{ $group['label'] }}</h2>
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
            @foreach($group['types'] as $key => $s)
            @php
                $c = $colorMap[$s['color'] ?? 'blue'] ?? $colorMap['blue'];
                $isLink = empty($s['import']);
                $count = $counts[$key] ?? null;
                $linkTplMethods = $isLink ? $routeMethods($s['link'] ?? null) : [];
                $linkImpMethods = $isLink ? $routeMethods($s['link_import'] ?? null) : [];
                $linkExpGet  = $isLink && in_array('GET', $routeMethods($s['link_export'] ?? null), true);
                $linkTplGet  = in_array('GET', $linkTplMethods, true);
                $linkImpGet  = in_array('GET', $linkImpMethods, true);
                $linkImpPost = !$linkImpGet && in_array('POST', $linkImpMethods, true);
                $fid = 'imp-' . $key;
            @endphp
            @continue($isLink && !$linkTplMethods && !$linkImpMethods && !$linkExpGet) {{-- route tujuan tidak ada --}}
            <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
                <div class="flex items-center gap-4 px-5 py-4 border-b border-gray-100">
                    <div class="w-10 h-10 rounded-xl {{ $c['bg'] }} flex items-center justify-center shrink-0">
                        <i class="fas {{ $s['icon'] ?? 'fa-file-excel' }} {{ $c['icon'] }}"></i>
                    </div>
                    <div class="flex-1 min-w-0">
                        <h3 class="font-semibold text-gray-800 text-sm">
                            {{ $s['title'] }}
                            @if($count !== null)
                            <span class="ml-1 inline-flex items-center px-1.5 py-0.5 rounded-md bg-gray-100 text-gray-500 text-[10px] font-medium align-middle">{{ number_format($count, 0, ',', '.') }} data</span>
                            @endif
                        </h3>
                        <p class="text-xs text-gray-400 mt-0.5">{{ $s['desc'] ?? '' }}</p>
                    </div>
                    <div class="flex items-center gap-1.5 shrink-0">
                        @if(!$isLink && !empty($s['template']))
                        <a href="{{ route('settings.import.template', $key) }}"
                           class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-lg border {{ $c['border'] }} {{ $c['icon'] }} bg-white {{ $c['hover'] }} transition-colors">
                            <i class="fas fa-download text-[10px]"></i> Template
                        </a>
                        @elseif($isLink && $linkTplGet)
                        <a href="{{ route($s['link']) }}"
                           class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-lg border {{ $c['border'] }} {{ $c['icon'] }} bg-white {{ $c['hover'] }} transition-colors">
                            <i class="fas fa-download text-[10px]"></i> Template
                        </a>
                        @endif
                        @if(!$isLink && !empty($s['export']))
                        <a href="{{ route('settings.import.export', $key) }}" title="Unduh data yang ada (kolom sama dengan template)"
                           class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-lg border border-gray-200 text-gray-600 bg-white hover:bg-gray-50 transition-colors">
                            <i class="fas fa-file-export text-[10px]"></i> Export
                        </a>
                        @elseif($linkExpGet)
                        <a href="{{ route($s['link_export']) }}" title="Unduh data yang ada"
                           class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-lg border border-gray-200 text-gray-600 bg-white hover:bg-gray-50 transition-colors">
                            <i class="fas fa-file-export text-[10px]"></i> Export
                        </a>
                        @endif
                    </div>
                </div>
                <div class="px-5 py-4">
                    @if(!empty($s['cols']))
                    <p class="text-[11px] text-gray-400 mb-3 font-mono">Kolom: {{ $s['cols'] }} &nbsp;<span class="text-red-400">*wajib</span></p>
                    @endif
                    @if(!$isLink || $linkImpPost)
                    <form method="POST" action="{{ $isLink ? route($s['link_import']) : route('settings.import.do', $key) }}"
                          enctype="multipart/form-data" id="form-{{ $fid }}">
                        @csrf
                        <div class="flex items-center gap-2">
                            <label class="flex-1 flex items-center gap-2 px-3 py-2 border border-gray-200 rounded-lg cursor-pointer hover:border-gray-300 transition-colors bg-gray-50"
                                   for="file-{{ $fid }}">
                                <i class="fas fa-paperclip text-gray-400 text-xs"></i>
                                <span class="text-xs text-gray-500 truncate" id="label-{{ $fid }}">Pilih file CSV / Excel...</span>
                            </label>
                            <input type="file" name="file" id="file-{{ $fid }}" accept=".csv,.xlsx,.xls" class="hidden"
                                   onchange="document.getElementById('label-{{ $fid }}').textContent = this.files[0]?.name || 'Pilih file...'">
                            <button type="submit"
                                    class="px-4 py-2 {{ $c['btn'] }} text-white text-xs font-medium rounded-lg transition-colors shrink-0">
                                <i class="fas fa-upload mr-1"></i> Upload
                            </button>
                        </div>
                    </form>
                    @elseif($linkImpGet)
                    <a href="{{ route($s['link_import']) }}"
                       class="inline-flex items-center gap-1.5 px-4 py-2 {{ $c['btn'] }} text-white text-xs font-medium rounded-lg transition-colors">
                        <i class="fas fa-arrow-up-right-from-square text-[10px]"></i> Buka Halaman Import
                    </a>
                    @else
                    <p class="text-xs text-gray-400">Import dilakukan di halaman terkait.</p>
                    @endif
                </div>
            </div>
            @endforeach
        </div>
    </div>
    @endforeach

    {{-- Customer Import --}}
    <div class="space-y-3">
        <h2 class="text-sm font-semibold text-gray-500 uppercase tracking-wide">Pelanggan</h2>
        <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
            <div class="flex items-center gap-4 px-5 py-4 border-b border-gray-100">
                <div class="w-10 h-10 rounded-xl bg-indigo-50 flex items-center justify-center shrink-0">
                    <i class="fas fa-users text-indigo-600"></i>
                </div>
                <div class="flex-1 min-w-0">
                    <h3 class="font-semibold text-gray-800 text-sm">Import Pelanggan</h3>
                    <p class="text-xs text-gray-400 mt-0.5">Import data pelanggan massal. Template berisi petunjuk lengkap dan referensi zona, paket, reseller.</p>
                </div>
                <div class="flex items-center gap-1.5 shrink-0">
                    <a href="{{ route('customers.import-template') }}"
                       class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-lg border border-indigo-200 text-indigo-600 bg-white hover:bg-indigo-50 transition-colors">
                        <i class="fas fa-download text-[10px]"></i> Template
                    </a>
                    @if(\Illuminate\Support\Facades\Route::has('customers.export'))
                    <a href="{{ route('customers.export') }}" title="Unduh daftar pelanggan ISP (Excel)"
                       class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-lg border border-gray-200 text-gray-600 bg-white hover:bg-gray-50 transition-colors">
                        <i class="fas fa-file-export text-[10px]"></i> Export
                    </a>
                    @endif
                </div>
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

</div>
@endsection
