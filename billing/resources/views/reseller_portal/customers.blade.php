@extends('layouts.reseller-portal')
@section('title', 'Data Pelanggan')
@section('header', 'Data Pelanggan')

@section('content')
<div class="space-y-5">

    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Data Pelanggan</h1>
            <p class="text-gray-500 text-sm mt-1">Pelanggan di bawah {{ $r->name }}</p>
        </div>
        <div class="flex items-center gap-2 flex-wrap">
            <button type="button" id="btn-cek-online" onclick="refreshPppoe()"
                    class="inline-flex items-center gap-2 px-4 py-2 bg-white border border-gray-200 text-gray-700 text-sm font-medium rounded-xl hover:bg-green-50 hover:border-green-300 hover:text-green-700 transition-colors">
                <i id="icon-pppoe" class="fas fa-wifi"></i>
                <span id="label-pppoe">Cek Online</span>
            </button>
            <button type="button" onclick="document.getElementById('modal-import').classList.remove('hidden')"
                    class="inline-flex items-center gap-2 px-4 py-2 bg-white border border-gray-200 text-gray-700 text-sm font-medium rounded-xl hover:bg-blue-50 hover:border-blue-300 hover:text-blue-700 transition-colors">
                <i class="fas fa-file-import"></i> Import
            </button>
            <a href="{{ route('reseller.customers.create') }}"
               class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700 transition-colors">
                <i class="fas fa-plus"></i> Request Tambah Pelanggan
            </a>
        </div>
    </div>

    @if(session('success'))<div class="bg-green-50 border border-green-200 text-green-700 px-4 py-2.5 rounded-xl text-sm">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="bg-red-50 border border-red-200 text-red-700 px-4 py-2.5 rounded-xl text-sm">{{ session('error') }}</div>@endif
    @if(session('import_errors') && count(session('import_errors')))
    <div class="bg-yellow-50 border border-yellow-200 text-yellow-800 px-4 py-3 rounded-xl text-sm">
        <p class="font-semibold mb-1"><i class="fas fa-exclamation-triangle mr-1"></i>Detail baris yang dilewati ({{ count(session('import_errors')) }}):</p>
        <ul class="list-disc list-inside space-y-0.5 text-xs">
            @foreach(session('import_errors') as $err)<li>{{ $err }}</li>@endforeach
        </ul>
    </div>
    @endif

    {{-- Stats --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-3 flex items-center gap-3 min-w-0">
            <div class="w-10 h-10 bg-green-100 rounded-xl flex items-center justify-center flex-shrink-0">
                <i class="fas fa-circle-check text-green-600"></i>
            </div>
            <div class="min-w-0 flex-1">
                <p class="text-xs text-gray-500 truncate">Aktif</p>
                <p class="text-xl font-bold text-green-600 leading-tight truncate" title="{{ number_format($stats['active']) }} pelanggan">
                    {{ number_format($stats['active']) }}
                </p>
                <p class="text-[10px] text-gray-400 truncate">pelanggan</p>
            </div>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-3 flex items-center gap-3 min-w-0">
            <div class="w-10 h-10 bg-red-100 rounded-xl flex items-center justify-center flex-shrink-0">
                <i class="fas fa-ban text-red-600"></i>
            </div>
            <div class="min-w-0 flex-1">
                <p class="text-xs text-gray-500 truncate">Diisolir</p>
                <p class="text-xl font-bold text-red-600 leading-tight truncate" title="{{ number_format($stats['suspended']) }} pelanggan">
                    {{ number_format($stats['suspended']) }}
                </p>
                <p class="text-[10px] text-gray-400 truncate">pelanggan</p>
            </div>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-3 flex items-center gap-3 min-w-0">
            <div class="w-10 h-10 bg-purple-100 rounded-xl flex items-center justify-center flex-shrink-0">
                <i class="fas fa-pause text-purple-600"></i>
            </div>
            <div class="min-w-0 flex-1">
                <p class="text-xs text-gray-500 truncate">Off Sementara</p>
                <p class="text-xl font-bold text-purple-600 leading-tight truncate" title="{{ number_format($stats['off_sementara']) }} pelanggan">
                    {{ number_format($stats['off_sementara']) }}
                </p>
                <p class="text-[10px] text-gray-400 truncate">pelanggan</p>
            </div>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-3 flex items-center gap-3 min-w-0">
            <div class="w-10 h-10 bg-gray-100 rounded-xl flex items-center justify-center flex-shrink-0">
                <i class="fas fa-circle-xmark text-gray-600"></i>
            </div>
            <div class="min-w-0 flex-1">
                <p class="text-xs text-gray-500 truncate">Off Permanen</p>
                <p class="text-xl font-bold text-gray-600 leading-tight truncate" title="{{ number_format($stats['inactive']) }} pelanggan">
                    {{ number_format($stats['inactive']) }}
                </p>
                <p class="text-[10px] text-gray-400 truncate">pelanggan</p>
            </div>
        </div>
    </div>

    {{-- Filter --}}
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm px-4 py-3">
        <form method="GET" action="{{ route('reseller.customers') }}" class="flex items-center gap-2 overflow-x-auto">
            <input type="text" name="search" value="{{ request('search') }}" placeholder="Cari nama, ID, WA, PPPoE..."
                   class="flex-1 min-w-[160px] px-3 py-1.5 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            <select name="status" class="shrink-0 px-3 py-1.5 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                <option value="">Semua Status</option>
                <option value="active"        @selected(request('status')==='active')>Aktif</option>
                <option value="isolir"        @selected(request('status')==='isolir')>Isolir</option>
                <option value="off_sementara" @selected(request('status')==='off_sementara')>Off Sementara</option>
                <option value="inactive"      @selected(request('status')==='inactive')>Off Permanen</option>
                <option value="off"           @selected(request('status')==='off')>Off (Sementara + Permanen)</option>
            </select>
            <select name="incomplete" onchange="this.form.submit()"
                    class="shrink-0 px-3 py-1.5 border rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-amber-400 bg-white {{ request('incomplete') ? 'border-amber-300 text-amber-700 bg-amber-50' : 'border-gray-300 text-gray-600' }}"
                    title="Tampilkan pelanggan yang field tertentu belum diisi">
                <option value="">— Data Belum Lengkap —</option>
                <option value="any" @selected(request('incomplete')==='any')>Semua (NIK/WA/Alamat) @if(($stats['incomplete'] ?? 0) > 0)· {{ $stats['incomplete'] }}@endif</option>
                @foreach(\App\Models\Customer::CHECKABLE_FIELDS as $fkey => $flabel)
                <option value="{{ $fkey }}" @selected(request('incomplete')===$fkey)>{{ $flabel }} kosong</option>
                @endforeach
            </select>
            @if(($zones ?? collect())->isNotEmpty())
            <select name="zone_id" class="shrink-0 px-3 py-1.5 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                <option value="">Semua Zona</option>
                @foreach($zones as $z)
                <option value="{{ $z->id }}" @selected(request('zone_id') == $z->id)>{{ $z->name }}</option>
                @endforeach
            </select>
            @endif
            @if(($packages ?? collect())->isNotEmpty())
            <select name="package_id" class="shrink-0 px-3 py-1.5 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                <option value="">Semua Paket</option>
                @foreach($packages as $p)
                <option value="{{ $p->id }}" @selected(request('package_id') == $p->id)>{{ $p->name }}@if(is_null($p->reseller_id)) (Official)@endif</option>
                @endforeach
            </select>
            @endif
            <select name="per_page" onchange="this.form.submit()"
                    class="shrink-0 px-3 py-1.5 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white"
                    title="Jumlah per halaman">
                @foreach([15, 30, 50, 100] as $opt)
                <option value="{{ $opt }}" @selected(($perPage ?? 15) == $opt)>{{ $opt }}/halaman</option>
                @endforeach
            </select>
            @php $__v = (string) request('joined', ''); @endphp
            @if(preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $__v))
            <input type="hidden" name="joined" value="{{ $__v }}">
            <a href="{{ request()->fullUrlWithoutQuery(['joined', 'page']) }}" title="Hapus filter bergabung"
               class="shrink-0 inline-flex items-center gap-1.5 px-3 py-1.5 bg-blue-50 border border-blue-200 text-blue-700 text-sm font-medium rounded-lg hover:bg-blue-100">
                Bergabung: {{ \Carbon\Carbon::parse($__v . '-01')->locale('id')->isoFormat('MMMM YYYY') }} <i class="fas fa-times text-xs"></i>
            </a>
            @endif
            @php $__v = (string) request('updated', ''); @endphp
            @if(preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $__v))
            <input type="hidden" name="updated" value="{{ $__v }}">
            <a href="{{ request()->fullUrlWithoutQuery(['updated', 'page']) }}" title="Hapus filter berubah"
               class="shrink-0 inline-flex items-center gap-1.5 px-3 py-1.5 bg-blue-50 border border-blue-200 text-blue-700 text-sm font-medium rounded-lg hover:bg-blue-100">
                Berubah: {{ \Carbon\Carbon::parse($__v . '-01')->locale('id')->isoFormat('MMMM YYYY') }} <i class="fas fa-times text-xs"></i>
            </a>
            @endif
            <button class="shrink-0 inline-flex items-center gap-1.5 px-3 py-1.5 bg-gray-800 text-white text-sm font-medium rounded-lg hover:bg-gray-700">
                <i class="fas fa-search text-xs"></i> Filter
            </button>
            @if(request()->hasAny(['search','status','incomplete','zone_id','package_id','per_page','joined','updated']))
            <a href="{{ route('reseller.customers') }}" class="shrink-0 inline-flex items-center gap-1.5 px-3 py-1.5 bg-gray-100 text-gray-600 text-sm font-medium rounded-lg hover:bg-gray-200">Reset</a>
            @endif
        </form>
    </div>

    {{-- Table --}}
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
        <div class="px-5 py-3 border-b border-gray-100">
            <p class="text-xs text-gray-500">
                Menampilkan <span class="font-semibold text-gray-800">{{ $customers->firstItem() ?? 0 }}-{{ $customers->lastItem() ?? 0 }}</span>
                dari <span class="font-semibold text-gray-800">{{ $customers->total() }}</span> pelanggan
            </p>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead>
                    <tr class="border-b border-gray-200 bg-gray-50">
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase w-10">No</th>
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">ID Pelanggan</th>
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Nama</th>
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Zona</th>
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Paket</th>
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Koneksi</th>
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">WhatsApp</th>
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Status</th>
                        <th class="px-4 py-1.5 text-right text-xs font-semibold text-gray-500 uppercase w-12">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @forelse($customers as $i => $c)
                    <tr class="hover:bg-gray-50 transition-colors">
                        <td class="px-4 py-1.5 text-sm text-gray-400">{{ $customers->firstItem() + $i }}</td>
                        <td class="px-4 py-1.5">
                            <span class="text-sm font-mono font-medium text-blue-600">{{ $c->customer_id }}</span>
                        </td>
                        <td class="px-4 py-1.5">
                            <div class="text-sm font-medium text-gray-800">{{ $c->name }}</div>
                            @if($c->address)
                            <div class="text-xs text-gray-400 truncate max-w-[160px]">{{ $c->address }}</div>
                            @endif
                        </td>
                        <td class="px-4 py-1.5 text-sm text-gray-600">{{ $c->zone?->name ?? '—' }}</td>
                        <td class="px-4 py-1.5">
                            @if($c->package)
                            @php
                                $rowAddons   = isset($allAddons) ? $allAddons->only($c->addon_ids ?? []) : collect();
                                $addonsTotal = $rowAddons->sum(fn($a) => (float) $a->price);
                                $grandTotal  = (float) $c->package->price + $addonsTotal;
                            @endphp
                            <div class="text-sm text-gray-700">
                                {{ $c->package->name }}
                                @if($rowAddons->isNotEmpty())
                                    <span class="text-gray-400">+ {{ $rowAddons->pluck('name')->join(' + ') }}</span>
                                @endif
                            </div>
                            @if($rowAddons->isNotEmpty())
                            <div class="text-[11px] text-gray-400">
                                Rp {{ number_format((float)$c->package->price, 0, ',', '.') }}
                                @foreach($rowAddons as $a)
                                    + {{ number_format((float)$a->price, 0, ',', '.') }}
                                @endforeach
                            </div>
                            @endif
                            <div class="text-xs text-gray-400">Rp {{ number_format($grandTotal, 0, ',', '.') }}/bln</div>
                            @else <span class="text-gray-400 text-sm">-</span> @endif
                        </td>
                        <td class="px-4 py-1.5">
                            @if($c->pppoe_username)
                                <span class="inline-flex items-center px-2 py-0.5 text-[11px] font-medium rounded-full bg-blue-100 text-blue-700">PPPoE</span>
                                <div class="flex items-center gap-1 mt-0.5">
                                    <span class="pppoe-dot hidden w-2 h-2 rounded-full bg-gray-300 flex-shrink-0"
                                          data-pppoe="{{ $c->pppoe_username }}"></span>
                                    <span class="text-xs font-mono pppoe-badge text-gray-400"
                                          data-pppoe="{{ $c->pppoe_username }}">{{ $c->pppoe_username }}</span>
                                </div>
                            @elseif($c->ip_address)
                                <span class="inline-flex items-center px-2 py-0.5 text-[11px] font-medium rounded-full bg-purple-100 text-purple-700">Static IP</span>
                                <div class="text-xs font-mono text-gray-400 mt-0.5">{{ $c->ip_address }}</div>
                            @else
                                <span class="text-xs text-gray-300">—</span>
                            @endif
                        </td>
                        <td class="px-4 py-1.5 text-sm text-gray-600">{{ $c->whatsapp ?: '—' }}</td>
                        <td class="px-4 py-1.5">
                            @if($c->status === 'inactive')
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-gray-200 text-gray-700">Off Permanen</span>
                            @elseif($c->status === 'off_sementara')
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-purple-100 text-purple-700">Off Sementara</span>
                            @else
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-700">Aktif</span>
                            @endif
                            @if($c->service_status === 'isolir')
                                <br><span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold bg-red-100 text-red-700 mt-0.5">Isolir</span>
                            @endif
                            @if($c->inactive_scheduled_at)
                                <div class="flex items-center gap-1 mt-0.5 text-[10px] font-medium text-orange-600">
                                    <i class="fas fa-clock text-[9px]"></i> Inactive per {{ \Carbon\Carbon::parse($c->inactive_scheduled_at)->format('d M Y') }}
                                </div>
                            @endif
                        </td>
                        <td class="px-4 py-1.5 text-right">
                            <button type="button"
                                    class="rs-cust-btn w-8 h-8 flex items-center justify-center rounded-lg bg-gray-100 text-gray-500 hover:bg-gray-200 transition-colors"
                                    data-detail="{{ route('reseller.customers.show', $c) }}"
                                    data-status="{{ $c->status }}"
                                    data-service-status="{{ $c->service_status }}"
                                    data-name="{{ addslashes($c->name) }}"
                                    data-edit="{{ route('reseller.customers.edit', $c) }}"
                                    data-set-off="{{ $c->status === 'active' ? route('reseller.customers.set-temporarily-off', $c) : '' }}"
                                    data-unset-off="{{ $c->status === 'off_sementara' ? route('reseller.customers.unset-temporarily-off', $c) : '' }}"
                                    data-set-inactive="{{ in_array($c->status, ['active','off_sementara']) ? route('reseller.customers.set-inactive', $c) : '' }}"
                                    data-set-active="{{ $c->status === 'inactive' ? route('reseller.customers.set-active', $c) : '' }}"
                                    data-notify-suspension="{{ $c->service_status === 'isolir' && $c->whatsapp ? route('reseller.customers.notify-suspension', $c) : '' }}"
                                    data-csrf="{{ csrf_token() }}">
                                <i class="fas fa-ellipsis-v text-xs"></i>
                            </button>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="9" class="px-4 py-12 text-center text-gray-400">
                        <i class="fas fa-users text-4xl mb-2 block"></i>Belum ada pelanggan.
                    </td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="px-5 py-4 border-t border-gray-100">{{ $customers->links() }}</div>
    </div>

</div>

{{-- Dropdown konteks (⋮) --}}
<div id="rs-cust-dropdown" class="hidden fixed z-[9999] bg-white border border-gray-200 rounded-2xl shadow-xl min-w-[210px] py-1.5 overflow-hidden"></div>

{{-- Modal Import --}}
<div id="modal-import" class="hidden fixed inset-0 z-[9998] flex items-center justify-center p-4 bg-black/40"
     onclick="if(event.target===this)closeImport()">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-md overflow-hidden" onclick="event.stopPropagation()">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100">
            <div class="flex items-center gap-3">
                <span class="w-9 h-9 rounded-xl bg-blue-50 flex items-center justify-center">
                    <i class="fas fa-file-import text-blue-600"></i>
                </span>
                <div>
                    <p class="text-sm font-semibold text-gray-800">Import Data Pelanggan</p>
                    <p class="text-xs text-gray-400">Upload file Excel (.xlsx/.xls) atau CSV</p>
                </div>
            </div>
            <button type="button" onclick="closeImport()" class="w-7 h-7 flex items-center justify-center rounded-lg text-gray-400 hover:bg-gray-100 hover:text-gray-600">
                <i class="fas fa-times text-sm"></i>
            </button>
        </div>
        <div class="px-6 py-5 space-y-4">
            <form id="form-import" method="POST" action="{{ route('reseller.customers.import') }}" enctype="multipart/form-data">
                @csrf
                {{-- Drop zone --}}
                <div id="drop-zone"
                     class="border-2 border-dashed border-gray-200 rounded-xl p-7 text-center cursor-pointer transition-colors hover:border-blue-400 hover:bg-blue-50"
                     onclick="document.getElementById('import-file-input').click()"
                     ondragover="event.preventDefault();this.classList.add('border-blue-400','bg-blue-50')"
                     ondragleave="this.classList.remove('border-blue-400','bg-blue-50')"
                     ondrop="handleImportDrop(event)">
                    <i id="drop-icon" class="fas fa-cloud-upload-alt text-3xl text-gray-300 block mb-2"></i>
                    <p id="drop-label" class="text-sm text-gray-600 mb-1">Klik atau drag file ke sini</p>
                    <p class="text-xs text-gray-400">Format: .xlsx, .xls, .csv — Maks 10MB</p>
                    <input type="file" id="import-file-input" name="file" accept=".xlsx,.xls,.csv"
                           class="hidden" onchange="handleImportFile(this)">
                </div>

                {{-- Template --}}
                <div class="flex items-center justify-between gap-3 bg-gray-50 rounded-xl px-4 py-3 border border-gray-100">
                    <div>
                        <p class="text-xs font-semibold text-gray-700">Belum punya template?</p>
                        <p class="text-[11px] text-gray-400 mt-0.5">Download template Excel beserta contoh data</p>
                    </div>
                    <a href="{{ route('reseller.customers.import-template') }}"
                       class="flex-shrink-0 inline-flex items-center gap-1.5 px-3 py-2 bg-blue-600 text-white text-xs font-semibold rounded-lg hover:bg-blue-700 transition-colors">
                        <i class="fas fa-download"></i> Download
                    </a>
                </div>

                {{-- Actions --}}
                <div class="flex gap-3 pt-1">
                    <button type="button" onclick="closeImport()"
                            class="flex-1 px-4 py-2.5 bg-gray-100 text-gray-700 text-sm font-medium rounded-xl hover:bg-gray-200 transition-colors">
                        Batal
                    </button>
                    <button type="submit" id="btn-import-submit" disabled
                            class="flex-[2] px-4 py-2.5 bg-blue-600 text-white text-sm font-semibold rounded-xl opacity-40 transition-colors">
                        <i class="fas fa-file-import mr-1.5"></i> Mulai Import
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- Modal Konfirmasi (pengganti confirm()) --}}
<div id="modal-confirm" class="hidden fixed inset-0 z-[9999] flex items-center justify-center p-4 bg-black/40"
     onclick="if(event.target===this)closeConfirm()">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-sm overflow-hidden" onclick="event.stopPropagation()">
        <div class="px-6 pt-6 pb-2 flex items-start gap-4">
            <span id="confirm-icon-wrap" class="w-10 h-10 rounded-xl flex items-center justify-center flex-shrink-0">
                <i id="confirm-icon" class="fas fa-question text-sm"></i>
            </span>
            <div>
                <p id="confirm-title" class="text-sm font-semibold text-gray-800 mb-1"></p>
                <p id="confirm-desc"  class="text-xs text-gray-500"></p>
            </div>
        </div>
        <div class="flex gap-3 px-6 py-5">
            <button type="button" onclick="closeConfirm()"
                    class="flex-1 px-4 py-2.5 bg-gray-100 text-gray-700 text-sm font-medium rounded-xl hover:bg-gray-200 transition-colors">
                Batal
            </button>
            <button type="button" id="confirm-ok"
                    class="flex-1 px-4 py-2.5 text-white text-sm font-semibold rounded-xl transition-colors">
                Ya, Lanjutkan
            </button>
        </div>
    </div>
</div>

{{-- Modal Catatan Request --}}
<div id="modal-notes" class="hidden fixed inset-0 z-[9999] flex items-center justify-center p-4 bg-black/40"
     onclick="if(event.target===this)closeNotes()">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-sm overflow-hidden" onclick="event.stopPropagation()">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100">
            <div class="flex items-center gap-3">
                <span class="w-8 h-8 rounded-xl bg-amber-50 flex items-center justify-center">
                    <i class="fas fa-clipboard-list text-amber-500 text-sm"></i>
                </span>
                <p id="notes-title" class="text-sm font-semibold text-gray-800"></p>
            </div>
            <button onclick="closeNotes()" class="w-7 h-7 flex items-center justify-center rounded-lg text-gray-400 hover:bg-gray-100">
                <i class="fas fa-times text-sm"></i>
            </button>
        </div>
        <div class="px-6 py-5 space-y-3">
            <div>
                <label class="block text-xs font-semibold text-gray-600 mb-1.5">Catatan untuk admin <span class="font-normal text-gray-400">(opsional)</span></label>
                <textarea id="notes-input" rows="3"
                          class="w-full px-3 py-2.5 border border-gray-200 rounded-xl text-sm resize-none focus:outline-none focus:ring-2 focus:ring-amber-400"
                          placeholder="Tuliskan keterangan tambahan jika ada..."></textarea>
            </div>
            <div class="flex gap-3 pt-1">
                <button type="button" onclick="closeNotes()"
                        class="flex-1 px-4 py-2.5 bg-gray-100 text-gray-700 text-sm font-medium rounded-xl hover:bg-gray-200 transition-colors">
                    Batal
                </button>
                <button type="button" id="notes-ok"
                        class="flex-1 px-4 py-2.5 bg-amber-500 text-white text-sm font-semibold rounded-xl hover:bg-amber-600 transition-colors">
                    Kirim Request
                </button>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
// ── Cek Online ────────────────────────────────────────────────────────
const PPPOE_URL = '{{ route('reseller.customers.cek-online') }}';

function applyPppoeStatus(activeSet) {
    document.querySelectorAll('.pppoe-badge').forEach(el => {
        const u = el.dataset.pppoe; if (!u) return;
        el.className = activeSet.has(u)
            ? 'text-xs font-mono pppoe-badge font-semibold text-green-600'
            : 'text-xs font-mono pppoe-badge font-semibold text-red-500';
        el.title = activeSet.has(u) ? 'Online' : 'Offline';
    });
    document.querySelectorAll('.pppoe-dot').forEach(el => {
        const u = el.dataset.pppoe; if (!u) return;
        el.classList.remove('hidden');
        el.className = 'pppoe-dot w-2 h-2 rounded-full flex-shrink-0 '
            + (activeSet.has(u) ? 'bg-green-400' : 'bg-red-400');
        el.title = activeSet.has(u) ? 'Online' : 'Offline';
    });
}

async function refreshPppoe() {
    const btn  = document.getElementById('btn-cek-online');
    const icon = document.getElementById('icon-pppoe');
    const lbl  = document.getElementById('label-pppoe');
    btn.disabled = true;
    icon.className = 'fas fa-spinner animate-spin';
    lbl.textContent = 'Memuat…';
    try {
        const data = await fetch(PPPOE_URL).then(r => r.json());
        const activeSet = new Set(data.online || []);
        applyPppoeStatus(activeSet);
        const dots   = document.querySelectorAll('.pppoe-dot');
        const online = [...dots].filter(el => activeSet.has(el.dataset.pppoe)).length;
        icon.className = 'fas fa-wifi text-green-600';
        lbl.innerHTML  = `<span class="text-green-600 font-semibold">${online} online</span>`
                       + ` <span class="text-gray-300">|</span> `
                       + `<span class="text-red-500 font-semibold">${dots.length - online} offline</span>`;
    } catch {
        icon.className  = 'fas fa-wifi text-red-500';
        lbl.textContent = 'Gagal';
    } finally {
        btn.disabled = false;
    }
}

// ── Import ────────────────────────────────────────────────────────────
function closeImport() { document.getElementById('modal-import').classList.add('hidden'); }

function handleImportFile(input) {
    if (!input.files || !input.files[0]) return;
    const zone = document.getElementById('drop-zone');
    document.getElementById('drop-label').textContent = input.files[0].name;
    document.getElementById('drop-icon').className    = 'fas fa-file-excel text-3xl text-blue-500 block mb-2';
    zone.classList.remove('border-gray-200');
    zone.classList.add('border-blue-400', 'bg-blue-50');
    const btn = document.getElementById('btn-import-submit');
    btn.disabled = false; btn.classList.remove('opacity-40');
}
function handleImportDrop(event) {
    event.preventDefault();
    const zone = document.getElementById('drop-zone');
    zone.classList.remove('border-blue-400', 'bg-blue-50');
    const file = event.dataTransfer.files[0];
    if (!file || !file.name.match(/\.(xlsx|xls|csv)$/i)) { showConfirm('Format Tidak Didukung', 'Gunakan file .xlsx, .xls, atau .csv', 'error', null, null); return; }
    const dt = new DataTransfer(); dt.items.add(file);
    document.getElementById('import-file-input').files = dt.files;
    handleImportFile(document.getElementById('import-file-input'));
}
document.getElementById('form-import').addEventListener('submit', function() {
    const btn = document.getElementById('btn-import-submit');
    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin mr-1.5"></i> Memproses...';
});

// ── Modal Konfirmasi ──────────────────────────────────────────────────
let _confirmCb = null;
function showConfirm(title, desc, type, okLabel, cb) {
    const colors = {
        danger : { wrap: 'bg-red-50',    icon: 'text-red-500',    btn: 'bg-red-500 hover:bg-red-600',    fa: 'fa-triangle-exclamation' },
        warning: { wrap: 'bg-amber-50',  icon: 'text-amber-500',  btn: 'bg-amber-500 hover:bg-amber-600', fa: 'fa-exclamation-circle' },
        info   : { wrap: 'bg-blue-50',   icon: 'text-blue-500',   btn: 'bg-blue-500 hover:bg-blue-600',   fa: 'fa-circle-info' },
        error  : { wrap: 'bg-gray-50',   icon: 'text-gray-500',   btn: 'bg-gray-600 hover:bg-gray-700',   fa: 'fa-circle-xmark' },
    };
    const c = colors[type] || colors.info;
    document.getElementById('confirm-icon-wrap').className = `w-10 h-10 rounded-xl ${c.wrap} flex items-center justify-center flex-shrink-0`;
    document.getElementById('confirm-icon').className = `fas ${c.fa} text-sm ${c.icon}`;
    document.getElementById('confirm-title').textContent = title;
    document.getElementById('confirm-desc').textContent  = desc || '';
    const okBtn = document.getElementById('confirm-ok');
    okBtn.className = `flex-1 px-4 py-2.5 ${c.btn} text-white text-sm font-semibold rounded-xl transition-colors`;
    okBtn.textContent = okLabel || 'Ya, Lanjutkan';
    if (!cb) { okBtn.classList.add('hidden'); } else { okBtn.classList.remove('hidden'); }
    _confirmCb = cb;
    document.getElementById('modal-confirm').classList.remove('hidden');
}
function closeConfirm() { document.getElementById('modal-confirm').classList.add('hidden'); _confirmCb = null; }
document.getElementById('confirm-ok').addEventListener('click', () => { if (_confirmCb) _confirmCb(); closeConfirm(); });

// ── Modal Catatan Request ─────────────────────────────────────────────
let _notesCb = null;
function showNotes(title, cb) {
    document.getElementById('notes-title').textContent = title;
    document.getElementById('notes-input').value = '';
    _notesCb = cb;
    document.getElementById('modal-notes').classList.remove('hidden');
    setTimeout(() => document.getElementById('notes-input').focus(), 100);
}
function closeNotes() { document.getElementById('modal-notes').classList.add('hidden'); _notesCb = null; }
document.getElementById('notes-ok').addEventListener('click', () => {
    const notes = document.getElementById('notes-input').value;
    if (_notesCb) _notesCb(notes);
    closeNotes();
});

function submitWithNotes(action, csrf, notes) {
    const f = document.createElement('form');
    f.method = 'POST'; f.action = action;
    f.innerHTML = `<input type="hidden" name="_token" value="${csrf}"><input type="hidden" name="notes" value="${notes.replace(/"/g,'&quot;')}">`;
    document.body.appendChild(f); f.submit();
}
function submitInstant(action, csrf) {
    const f = document.createElement('form');
    f.method = 'POST'; f.action = action;
    f.innerHTML = `<input type="hidden" name="_token" value="${csrf}">`;
    document.body.appendChild(f); f.submit();
}

// ── Dropdown ⋮ ────────────────────────────────────────────────────────
(function () {
    const dropdown = document.getElementById('rs-cust-dropdown');
    let activeBtn = null;

    function close() { dropdown.classList.add('hidden'); activeBtn = null; }

    function mkA(href, icon, label, color) {
        const a = document.createElement('a');
        a.href = href;
        a.className = `flex items-center gap-3 px-4 py-2.5 text-sm ${color || 'text-gray-700'} hover:bg-gray-50 transition-colors`;
        a.innerHTML = `<i class="${icon} w-4 text-center text-xs"></i><span>${label}</span>`;
        return a;
    }
    function mkBtn(icon, label, badge, badgeCls, onclick) {
        const b = document.createElement('button');
        b.type = 'button';
        b.className = 'flex items-center gap-3 px-4 py-2.5 text-sm text-gray-700 hover:bg-gray-50 w-full text-left transition-colors';
        b.innerHTML = `<i class="${icon} w-4 text-center text-xs"></i><span class="flex-1">${label}</span>`
                    + `<span class="text-[10px] font-medium px-1.5 py-0.5 rounded-full ${badgeCls}">${badge}</span>`;
        b.onclick = onclick;
        return b;
    }
    function mkDivider() {
        const d = document.createElement('div'); d.className = 'my-1 border-t border-gray-100'; return d;
    }

    function open(btn) {
        const d = btn.dataset;
        dropdown.innerHTML = '';

        dropdown.appendChild(mkA(d.detail, 'fas fa-eye', 'Detail Pelanggan', 'text-gray-700'));
        dropdown.appendChild(mkDivider());
        dropdown.appendChild(mkA(d.edit, 'fas fa-pen', 'Request Edit Data', 'text-gray-700'));

        const hasActions = (d.status === 'active' && d.setOff)
            || (d.status === 'active' && d.setInactive)
            || (d.status === 'off_sementara' && d.unsetOff)
            || (d.status === 'off_sementara' && d.setInactive)
            || (d.status === 'inactive' && d.setActive);

        if (hasActions) dropdown.appendChild(mkDivider());

        if (d.status === 'active' && d.setOff) {
            dropdown.appendChild(mkBtn('fas fa-pause-circle', 'Off Sementara', 'request', 'bg-amber-50 text-amber-600',
                () => showNotes(`Request Off Sementara — ${d.name}`,
                    notes => submitWithNotes(d.setOff, d.csrf, notes))));
        }
        if (d.status === 'active' && d.setInactive) {
            dropdown.appendChild(mkBtn('fas fa-user-slash', 'Off Permanen', 'request', 'bg-amber-50 text-amber-600',
                () => showNotes(`Request Off Permanen — ${d.name}`,
                    notes => submitWithNotes(d.setInactive, d.csrf, notes))));
        }
        if (d.status === 'off_sementara' && d.unsetOff) {
            dropdown.appendChild(mkBtn('fas fa-play-circle', 'Aktifkan Kembali', 'request', 'bg-amber-50 text-amber-600',
                () => showNotes(`Request Aktifkan Kembali — ${d.name}`,
                    notes => submitWithNotes(d.unsetOff, d.csrf, notes))));
        }
        // Pelanggan Off Sementara juga bisa di-request jadi Off Permanen ke admin.
        if (d.status === 'off_sementara' && d.setInactive) {
            dropdown.appendChild(mkBtn('fas fa-user-slash', 'Request Off Permanen', 'request', 'bg-amber-50 text-amber-600',
                () => showNotes(`Request Off Permanen — ${d.name}`,
                    notes => submitWithNotes(d.setInactive, d.csrf, notes))));
        }
        if (d.status === 'inactive' && d.setActive) {
            dropdown.appendChild(mkBtn('fas fa-user-check', 'Aktifkan Kembali', 'request', 'bg-amber-50 text-amber-600',
                () => showNotes(`Request Aktifkan — ${d.name}`,
                    notes => submitWithNotes(d.setActive, d.csrf, notes))));
        }

        // Tombol kirim notifikasi WA isolir — pelanggan isolir & punya WA.
        // Tidak request approval (langsung submit) karena hanya kirim WA, tidak mengubah data.
        if (d.notifySuspension) {
            dropdown.appendChild(mkDivider());
            const btn = mkBtn('fab fa-whatsapp', 'Kirim WA Isolir', 'kirim', 'bg-emerald-50 text-emerald-600',
                () => showConfirm(
                    `Kirim notifikasi isolir ke WA ${d.name}?`,
                    'Pelanggan akan menerima pesan WhatsApp berisi info tagihan tertunggak.',
                    'info',
                    'Kirim',
                    () => submitInstant(d.notifySuspension, d.csrf)
                ));
            dropdown.appendChild(btn);
        }

        dropdown.classList.remove('hidden');
        dropdown.style.visibility = 'hidden';
        const dh = dropdown.offsetHeight, dw = 210;
        dropdown.style.visibility = '';
        const r   = btn.getBoundingClientRect();
        const top = (window.innerHeight - r.bottom >= dh + 8) ? r.bottom + 4 : r.top - dh - 4;
        const left = Math.max(8, Math.min(r.right - dw, window.innerWidth - dw - 8));
        dropdown.style.top  = top  + 'px';
        dropdown.style.left = left + 'px';
    }

    document.querySelectorAll('.rs-cust-btn').forEach(btn => {
        btn.addEventListener('click', e => {
            e.stopPropagation();
            if (activeBtn === btn) { close(); return; }
            activeBtn = btn; open(btn);
        });
    });
    document.addEventListener('click', close);
    window.addEventListener('scroll', close, true);

    document.addEventListener('keydown', e => {
        if (e.key === 'Escape') {
            close();
            closeImport();
            closeConfirm();
            closeNotes();
        }
    });
}());
</script>
@endpush
@endsection
