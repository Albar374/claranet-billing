@extends('layouts.reseller-portal')
@section('title', 'Paket Internet')
@section('header', 'Paket Internet')
@section('content')
<div class="space-y-4">
    @if(session('success'))<div class="px-4 py-2.5 bg-green-50 border border-green-200 text-green-700 text-sm rounded-xl">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="px-4 py-2.5 bg-red-50 border border-red-200 text-red-700 text-sm rounded-xl">{{ session('error') }}</div>@endif

    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-xl font-bold text-gray-800">Paket Internet</h1>
            <p class="text-xs text-gray-500 mt-1">Paket milik Anda — tidak tampil di paket admin.</p>
        </div>
        <button type="button" onclick="openAddPackage()"
                class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700">
            <i class="fas fa-plus"></i> Tambah Paket
        </button>
    </div>

    <div class="px-4 py-2.5 bg-blue-50 border border-blue-200 rounded-xl text-xs text-blue-800 flex items-start gap-2">
        <i class="fas fa-info-circle mt-0.5"></i>
        <span>Tambah/edit/hapus paket akan dikirim sebagai <b>permintaan</b> ke admin. Data baru tersimpan setelah admin menyetujui.</span>
    </div>

    {{-- Paket Resmi (Official) — paket admin yang dilampirkan ke Anda --}}
    @if($officialPackages->isNotEmpty())
    <div class="bg-white rounded-xl shadow-sm border border-emerald-200 overflow-hidden">
        <div class="px-4 py-3 border-b border-emerald-100 bg-emerald-50/40 flex items-center justify-between">
            <div class="flex items-center gap-2">
                <i class="fas fa-certificate text-emerald-600"></i>
                <h3 class="text-sm font-semibold text-emerald-800">Paket Resmi (Official)</h3>
                <span class="px-1.5 py-0.5 rounded-full bg-emerald-100 text-emerald-700 text-[10px] font-bold">{{ $officialPackages->count() }}</span>
            </div>
            <p class="text-[11px] text-emerald-600 italic">Paket dari admin — hanya bisa di-edit/hapus oleh admin.</p>
        </div>
        <div class="overflow-x-auto"><table class="w-full text-sm">
            <thead class="bg-gray-50 text-gray-500 text-xs uppercase"><tr>
                <th class="px-4 py-2 text-left">Nama</th>
                <th class="px-4 py-2 text-left">Tipe</th>
                <th class="px-4 py-2 text-left">Kecepatan</th>
                <th class="px-4 py-2 text-right">Harga Jual</th>
                <th class="px-4 py-2 text-center">Pelanggan</th>
                <th class="px-4 py-2 text-center">Status</th>
                <th class="px-4 py-2 text-center">Aksi</th>
            </tr></thead>
            <tbody class="divide-y divide-gray-100">
                @foreach($officialPackages as $p)
                @php $custCnt = ($customersByPackage[$p->id] ?? collect())->count(); @endphp
                <tr class="hover:bg-emerald-50/30">
                    <td class="px-4 py-2 font-medium text-gray-800">
                        <button type="button" onclick="openPackageDetail({{ $p->id }})" class="text-left hover:text-emerald-700 hover:underline">
                            {{ $p->name }}
                        </button>
                        <span class="ml-1.5 px-1.5 py-0.5 rounded-full bg-emerald-100 text-emerald-700 text-[9px] font-bold uppercase">Official</span>
                        @if($p->description)<div class="text-xs text-gray-400 mt-0.5">{{ $p->description }}</div>@endif
                    </td>
                    <td class="px-4 py-2 text-xs"><span class="px-2 py-0.5 rounded-full bg-gray-100 text-gray-700">{{ strtoupper($p->type ?? '—') }}</span></td>
                    <td class="px-4 py-2 text-xs text-gray-600 font-mono">{{ $p->speed_limit ?: '—' }}</td>
                    <td class="px-4 py-2 text-right font-mono">
                        <span class="text-gray-700">Rp {{ number_format($p->price, 0, ',', '.') }}</span>
                        <div class="text-[10px] text-gray-400">/{{ $p->billing_cycle }} bln</div>
                    </td>
                    <td class="px-4 py-2 text-center">
                        <button type="button" onclick="openPackageDetail({{ $p->id }})"
                                class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-medium {{ $custCnt > 0 ? 'bg-blue-50 text-blue-700 hover:bg-blue-100' : 'bg-gray-50 text-gray-400' }}">
                            <i class="fas fa-users text-[9px]"></i> {{ $custCnt }}
                        </button>
                    </td>
                    <td class="px-4 py-2 text-center">@if($p->is_active)<span class="px-2 py-0.5 text-[10px] rounded-full bg-green-100 text-green-700">Aktif</span>@else<span class="px-2 py-0.5 text-[10px] rounded-full bg-gray-100 text-gray-600">Nonaktif</span>@endif</td>
                    <td class="px-4 py-2 text-center">
                        <button type="button" onclick="openPackageDetail({{ $p->id }})"
                                class="px-2 py-1 text-xs bg-slate-50 text-slate-700 rounded border border-slate-200 hover:bg-slate-100">
                            <i class="fas fa-circle-info"></i> Detail
                        </button>
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table></div>
    </div>
    @endif

    <div class="flex items-center justify-between mt-2">
        <h2 class="text-sm font-semibold text-gray-700 flex items-center gap-2"><i class="fas fa-box-open text-blue-500"></i> Paket Saya</h2>
        <p class="text-[11px] text-gray-400 italic">Paket yang Anda buat sendiri.</p>
    </div>

    @if(!empty($pendingNew) && count($pendingNew) > 0)
    <div class="bg-amber-50 border border-amber-200 rounded-xl p-3 space-y-1.5">
        <p class="text-xs font-semibold text-amber-700"><i class="fas fa-clock mr-1"></i>{{ count($pendingNew) }} permintaan tambah paket menunggu approval admin:</p>
        @foreach($pendingNew as $pn)
        <p class="text-xs text-amber-700 pl-4">• <b>{{ $pn->new_data['name'] ?? '—' }}</b> — Rp {{ number_format($pn->new_data['price'] ?? 0, 0, ',', '.') }} <span class="text-amber-500">({{ $pn->created_at->diffForHumans() }})</span></p>
        @endforeach
    </div>
    @endif

    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
        <div class="overflow-x-auto"><table class="w-full text-sm">
            <thead class="bg-gray-50 text-gray-500 text-xs uppercase"><tr>
                <th class="px-4 py-2 text-left">Nama</th>
                <th class="px-4 py-2 text-left">Tipe</th>
                <th class="px-4 py-2 text-left">Kecepatan</th>
                <th class="px-4 py-2 text-right">Harga</th>
                <th class="px-4 py-2 text-center">Pelanggan</th>
                <th class="px-4 py-2 text-center">Status</th>
                <th class="px-4 py-2 text-center">Aksi</th>
            </tr></thead>
            <tbody class="divide-y divide-gray-100">
                @forelse($packages as $p)
                @php
                    $pend    = $pendingMap[$p->id] ?? null;
                    $custCnt = ($customersByPackage[$p->id] ?? collect())->count();
                @endphp
                <tr class="hover:bg-gray-50 {{ $pend ? 'bg-amber-50/40' : '' }}">
                    <td class="px-4 py-2 font-medium text-gray-800">
                        <button type="button" onclick="openPackageDetail({{ $p->id }})" class="text-left hover:text-blue-600 hover:underline">
                            {{ $p->name }}
                        </button>
                        @if($p->description)<div class="text-xs text-gray-400">{{ $p->description }}</div>@endif
                        @if($pend)<div class="mt-1"><span class="px-1.5 py-0.5 text-[9px] rounded-full bg-amber-100 text-amber-700 font-semibold"><i class="fas fa-clock"></i> Pending {{ ucfirst($pend['action']) }}</span></div>@endif
                    </td>
                    <td class="px-4 py-2 text-xs"><span class="px-2 py-0.5 rounded-full bg-gray-100 text-gray-700">{{ strtoupper($p->type ?? '—') }}</span></td>
                    <td class="px-4 py-2 text-xs text-gray-600 font-mono">{{ $p->speed_limit ?: '—' }}</td>
                    <td class="px-4 py-2 text-right font-mono">Rp {{ number_format($p->price, 0, ',', '.') }}<div class="text-[10px] text-gray-400">/{{ $p->billing_cycle }} bln</div></td>
                    <td class="px-4 py-2 text-center">
                        <button type="button" onclick="openPackageDetail({{ $p->id }})"
                                class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-medium {{ $custCnt > 0 ? 'bg-blue-50 text-blue-700 hover:bg-blue-100' : 'bg-gray-50 text-gray-400' }}">
                            <i class="fas fa-users text-[9px]"></i> {{ $custCnt }}
                        </button>
                    </td>
                    <td class="px-4 py-2 text-center">@if($p->is_active)<span class="px-2 py-0.5 text-[10px] rounded-full bg-green-100 text-green-700">Aktif</span>@else<span class="px-2 py-0.5 text-[10px] rounded-full bg-gray-100 text-gray-600">Nonaktif</span>@endif</td>
                    <td class="px-4 py-2 text-center">
                        <div class="inline-flex items-center gap-1">
                            <button type="button" onclick="openPackageDetail({{ $p->id }})" class="px-2 py-1 text-xs bg-slate-50 text-slate-700 rounded border border-slate-200 hover:bg-slate-100" title="Detail">
                                <i class="fas fa-circle-info"></i>
                            </button>
                            @if($pend)
                            <span class="text-[10px] text-amber-600 italic">menunggu admin</span>
                            @else
                            <button type="button" onclick="openEditPackage({{ $p->id }})" class="px-2 py-1 text-xs bg-amber-50 text-amber-700 rounded" title="Edit"><i class="fas fa-edit"></i></button>
                            <form id="pkg-del-{{ $p->id }}" method="POST" action="{{ route('reseller.paket.package.destroy', $p) }}" class="inline">@csrf @method('DELETE')<button type="button" onclick="confirmDialog('Ajukan hapus paket {{ addslashes($p->name) }} ke admin?', function(){ document.getElementById('pkg-del-{{ $p->id }}').submit(); }, 'Ya, Ajukan Hapus')" class="px-2 py-1 text-xs bg-red-50 text-red-600 rounded" title="Hapus"><i class="fas fa-trash"></i></button></form>
                            @endif
                        </div>
                    </td>
                </tr>
                @empty
                <tr><td colspan="7" class="px-4 py-10 text-center text-gray-400 text-sm">Belum ada paket. Klik <b>Tambah Paket</b>.</td></tr>
                @endforelse
            </tbody>
        </table></div>
    </div>
</div>

{{-- ═══ MODAL DETAIL PAKET ═══ --}}
<div id="modal-package-detail" class="hidden fixed inset-0 z-50 flex items-start justify-center p-4 pt-12 bg-black/40"
     onclick="if(event.target===this) closePackageDetail()">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-3xl max-h-[85vh] flex flex-col">
        <div class="flex items-center justify-between px-5 py-4 border-b border-gray-100">
            <h3 class="font-semibold text-gray-800 text-sm flex items-center gap-2">
                <i class="fas fa-circle-info text-blue-500"></i>
                <span>Detail Paket Internet</span>
                <span id="pd-badge" class="hidden ml-2 px-1.5 py-0.5 rounded-full bg-emerald-100 text-emerald-700 text-[9px] font-bold uppercase"><i class="fas fa-certificate text-[8px]"></i> Official</span>
            </h3>
            <button type="button" onclick="closePackageDetail()" class="text-gray-400 hover:text-gray-700"><i class="fas fa-times"></i></button>
        </div>

        <div class="overflow-y-auto p-5 space-y-5 text-sm">
            {{-- Info paket --}}
            <div>
                <h4 class="text-[10px] uppercase tracking-wide text-gray-400 mb-2 font-semibold">Informasi Paket</h4>
                <div class="grid grid-cols-2 gap-3">
                    <div><span class="text-gray-400 block text-xs">Nama</span><span id="pd-name" class="font-semibold text-gray-800 text-base"></span></div>
                    <div><span class="text-gray-400 block text-xs">Tipe</span><span id="pd-type" class="font-medium text-gray-700"></span></div>
                    <div><span class="text-gray-400 block text-xs">Harga</span><span id="pd-price" class="font-mono text-gray-800"></span><span id="pd-cycle" class="text-xs text-gray-400"></span></div>
                    <div><span class="text-gray-400 block text-xs">Kecepatan</span><span id="pd-speed" class="font-mono text-gray-700"></span></div>
                    <div><span class="text-gray-400 block text-xs">Mikrotik Profile</span><span id="pd-mt" class="font-mono text-gray-700"></span></div>
                    <div><span class="text-gray-400 block text-xs">Status</span><span id="pd-status"></span></div>
                </div>
                <div id="pd-desc-wrap" class="hidden mt-3"><span class="text-gray-400 block text-xs">Deskripsi</span><p id="pd-desc" class="text-gray-700 text-xs mt-1"></p></div>
            </div>

            {{-- Daftar pelanggan --}}
            <div>
                <div class="flex items-center justify-between mb-2">
                    <h4 class="text-[10px] uppercase tracking-wide text-gray-400 font-semibold">Pelanggan Memakai Paket Ini</h4>
                    <span id="pd-cust-count" class="px-1.5 py-0.5 rounded-full bg-blue-100 text-blue-700 text-[10px] font-bold">0</span>
                </div>
                <div class="border border-gray-200 rounded-lg overflow-hidden">
                    <table class="w-full text-xs">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="text-left px-3 py-2 font-medium text-gray-500">Nama</th>
                                <th class="text-left px-3 py-2 font-medium text-gray-500">ID Pelanggan</th>
                                <th class="text-center px-3 py-2 font-medium text-gray-500">Status</th>
                                <th class="text-right px-3 py-2 font-medium text-gray-500">Aksi</th>
                            </tr>
                        </thead>
                        <tbody id="pd-cust-list" class="divide-y divide-gray-100"></tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="px-5 py-3 border-t border-gray-100 flex justify-end">
            <button type="button" onclick="closePackageDetail()" class="px-4 py-2 bg-gray-200 hover:bg-gray-300 text-gray-700 text-xs font-semibold rounded-lg">Tutup</button>
        </div>
    </div>
</div>

{{-- ═══ MODAL TAMBAH/EDIT PAKET (sama seperti admin) ═══ --}}
<div id="modal-package" class="hidden fixed inset-0 flex items-center justify-center p-4" style="z-index:9999;background:rgba(0,0,0,0.5)">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-2xl max-h-[92vh] flex flex-col">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100">
            <h3 id="pkg-form-title" class="font-bold text-gray-800"><i class="fas fa-box mr-2 text-blue-600"></i>Tambah Paket Internet</h3>
            <button onclick="closePackage()" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
        </div>
        <form id="package-form" method="POST" action="{{ route('reseller.paket.package.store') }}" class="overflow-y-auto p-6 space-y-5">
            @csrf
            <span id="pkg-method"></span>

            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Nama Paket <span class="text-red-500">*</span></label>
                <input type="text" name="name" id="pkg_name" required
                       class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                       placeholder="contoh: Paket Home 20Mbps">
            </div>

            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Deskripsi</label>
                <textarea name="description" id="pkg_description" rows="2"
                          class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                          placeholder="Deskripsi singkat paket (opsional)"></textarea>
            </div>

            <div class="grid grid-cols-2 gap-5">
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1.5">Tipe Koneksi <span class="text-red-500">*</span></label>
                    <select name="type" id="pkg_type" required class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                        <option value="pppoe">PPPoE</option>
                        <option value="static">Static IP</option>
                        <option value="hotspot">Hotspot</option>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1.5">Siklus Billing (bulan) <span class="text-red-500">*</span></label>
                    <input type="number" name="billing_cycle" id="pkg_billing_cycle" value="1" min="1" required
                           class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
            </div>

            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Harga (Rp) <span class="text-red-500">*</span></label>
                <div class="relative">
                    <span class="absolute left-4 top-1/2 -translate-y-1/2 text-gray-400 text-sm font-medium">Rp</span>
                    <input type="number" name="price" id="pkg_price" min="0" step="1000" required
                           class="w-full pl-10 pr-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                           placeholder="200000">
                </div>
            </div>

            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Mikrotik Profile PPPoE</label>
                <div class="flex items-center gap-1.5">
                    <select name="mikrotik_profile" id="pkg_mikrotik_profile"
                            onchange="pkgOnProfileSelectChange()"
                            class="flex-1 px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white font-mono">
                        <option value="">-- Tidak Ada / Pilih Profile --</option>
                        @foreach($pppoeProfiles as $prof)
                        <option value="{{ $prof->name }}">{{ $prof->name }} — ↑{{ $prof->rate_limit_up }} / ↓{{ $prof->rate_limit_down }}</option>
                        @endforeach
                    </select>
                    <button type="button" id="pkg_add_profile_btn" onclick="pkgOpenNewProfileSection()" title="Buat profile baru"
                            class="flex-shrink-0 w-10 h-10 flex items-center justify-center bg-purple-50 hover:bg-purple-100 text-purple-600 border border-purple-200 rounded-xl transition-colors">
                        <i class="fas fa-plus text-xs"></i>
                    </button>
                </div>
                <p class="text-xs text-gray-400 mt-1">Pilih profile yang ada, atau klik <i class="fas fa-plus text-purple-500"></i> untuk membuat profile baru sekaligus.</p>
            </div>

            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Limit / Keterangan Kecepatan <span class="text-gray-400 font-normal text-xs ml-1">(opsional)</span></label>
                <input type="text" name="speed_limit" id="pkg_speed_limit"
                       placeholder="Contoh: Up to 50 Mbps / Unlimited"
                       class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>

            {{-- ── Bundled: Buat IP Pool Baru ─────────────────────────────────── --}}
            <div id="pkg_bundle_pool_wrap" class="border border-teal-200 bg-teal-50/40 rounded-xl p-4">
                <label class="flex items-center gap-2.5 cursor-pointer select-none">
                    <input type="checkbox" id="pkg_create_pool" value="1" class="w-4 h-4 text-teal-600 rounded" onchange="pkgTogglePool(this.checked)">
                    <span class="text-sm font-semibold text-teal-800"><i class="fas fa-plus-circle mr-1.5 text-teal-600"></i>Buat IP Pool baru sekaligus</span>
                </label>
                <p class="text-xs text-teal-600 mt-1 ml-6">IP Pool baru akan otomatis ditautkan ke profile PPPoE yang dibuat.</p>
                <div id="pkg_pool_section" class="hidden mt-3 space-y-3">
                    <div>
                        <label class="block text-xs font-semibold text-gray-600 mb-1">Nama Pool <span class="text-red-500">*</span></label>
                        <input type="text" name="pool[name]" id="pkg_pool_name"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-teal-500"
                               placeholder="contoh: pool-pelanggan" oninput="pkgSyncPoolToProfile()">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-600 mb-1">Ranges IP <span class="text-red-500">*</span></label>
                        <input type="text" name="pool[ranges]" id="pkg_pool_ranges"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-teal-500"
                               placeholder="192.168.1.100-192.168.1.200">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-600 mb-1">Keterangan</label>
                        <input type="text" name="pool[comment]"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-teal-500"
                               placeholder="Opsional">
                    </div>
                </div>
            </div>

            {{-- ── Bundled: Buat Profile PPPoE Baru ──────────────────────────── --}}
            <div id="pkg_bundle_profile_wrap" class="border border-purple-200 bg-purple-50/40 rounded-xl p-4">
                <label class="flex items-center gap-2.5 cursor-pointer select-none">
                    <input type="checkbox" id="pkg_create_profile" value="1" class="w-4 h-4 text-purple-600 rounded" onchange="pkgToggleProfile(this.checked)">
                    <span class="text-sm font-semibold text-purple-800"><i class="fas fa-plus-circle mr-1.5 text-purple-600"></i>Buat Profile PPPoE baru sekaligus</span>
                </label>
                <p class="text-xs text-purple-600 mt-1 ml-6">Profile PPPoE baru akan otomatis ditautkan sebagai Mikrotik Profile paket ini.</p>
                <div id="pkg_profile_section" class="hidden mt-4 space-y-4">
                    {{-- Nama Profile --}}
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">Nama Profile <span class="text-red-500">*</span></label>
                        <input type="text" name="profile[name]" id="pkg_prof_name"
                               class="w-full px-3 py-2.5 border border-gray-300 rounded-xl text-sm font-mono focus:outline-none focus:ring-2 focus:ring-purple-500"
                               placeholder="paket-20mbps" oninput="pkgSyncProfileToPackage()">
                        <p class="text-xs text-gray-400 mt-1">Harus sama persis dengan nama profile di MikroTik.</p>
                    </div>
                    {{-- Max Limit --}}
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">Max Limit <span class="text-red-500">*</span></label>
                        <div class="grid grid-cols-2 gap-3">
                            <div><span class="text-xs text-gray-500 mb-1 block">Upload (Tx)</span>
                                <div class="flex rounded-xl overflow-hidden border border-gray-300 focus-within:ring-2 focus-within:ring-purple-500">
                                    <input type="text" name="profile[rate_limit_up]" id="pkg_prof_up"
                                           class="flex-1 px-3 py-2.5 text-sm font-mono focus:outline-none" placeholder="20M">
                                    <span class="px-3 py-2.5 bg-gray-50 text-gray-500 text-xs border-l border-gray-300">Tx</span>
                                </div>
                            </div>
                            <div><span class="text-xs text-gray-500 mb-1 block">Download (Rx)</span>
                                <div class="flex rounded-xl overflow-hidden border border-gray-300 focus-within:ring-2 focus-within:ring-purple-500">
                                    <input type="text" name="profile[rate_limit_down]" id="pkg_prof_down"
                                           class="flex-1 px-3 py-2.5 text-sm font-mono focus:outline-none" placeholder="20M">
                                    <span class="px-3 py-2.5 bg-gray-50 text-gray-500 text-xs border-l border-gray-300">Rx</span>
                                </div>
                            </div>
                        </div>
                    </div>
                    {{-- Burst --}}
                    <div class="border border-orange-100 bg-orange-50/60 rounded-xl p-4 space-y-3">
                        <p class="text-xs font-semibold text-orange-700 flex items-center gap-2"><i class="fas fa-bolt"></i> Burst <span class="font-normal text-orange-500">— kecepatan sementara saat awal koneksi</span></p>
                        <div class="grid grid-cols-2 gap-3">
                            <div><span class="text-xs text-gray-600 mb-1 block">Burst Limit Upload <span class="text-red-500">*</span></span>
                                <div class="flex rounded-xl overflow-hidden border border-orange-200 bg-white focus-within:ring-2 focus-within:ring-orange-400">
                                    <input type="text" name="profile[burst_limit_up]" id="pkg_prof_burst_up" class="flex-1 px-3 py-2 text-sm font-mono focus:outline-none" placeholder="30M">
                                    <span class="px-3 py-2 bg-orange-50 text-gray-500 text-xs border-l border-orange-200">Tx</span>
                                </div>
                            </div>
                            <div><span class="text-xs text-gray-600 mb-1 block">Burst Limit Download <span class="text-red-500">*</span></span>
                                <div class="flex rounded-xl overflow-hidden border border-orange-200 bg-white focus-within:ring-2 focus-within:ring-orange-400">
                                    <input type="text" name="profile[burst_limit_down]" id="pkg_prof_burst_down" class="flex-1 px-3 py-2 text-sm font-mono focus:outline-none" placeholder="30M">
                                    <span class="px-3 py-2 bg-orange-50 text-gray-500 text-xs border-l border-orange-200">Rx</span>
                                </div>
                            </div>
                            <div><span class="text-xs text-gray-600 mb-1 block">Burst Threshold Upload <span class="text-red-500">*</span></span>
                                <div class="flex rounded-xl overflow-hidden border border-orange-200 bg-white focus-within:ring-2 focus-within:ring-orange-400">
                                    <input type="text" name="profile[burst_threshold_up]" id="pkg_prof_thresh_up" class="flex-1 px-3 py-2 text-sm font-mono focus:outline-none" placeholder="15M">
                                    <span class="px-3 py-2 bg-orange-50 text-gray-500 text-xs border-l border-orange-200">Tx</span>
                                </div>
                            </div>
                            <div><span class="text-xs text-gray-600 mb-1 block">Burst Threshold Download <span class="text-red-500">*</span></span>
                                <div class="flex rounded-xl overflow-hidden border border-orange-200 bg-white focus-within:ring-2 focus-within:ring-orange-400">
                                    <input type="text" name="profile[burst_threshold_down]" id="pkg_prof_thresh_down" class="flex-1 px-3 py-2 text-sm font-mono focus:outline-none" placeholder="15M">
                                    <span class="px-3 py-2 bg-orange-50 text-gray-500 text-xs border-l border-orange-200">Rx</span>
                                </div>
                            </div>
                            <div class="col-span-2"><span class="text-xs text-gray-600 mb-1 block">Burst Time (detik) <span class="text-red-500">*</span></span>
                                <div class="flex rounded-xl overflow-hidden border border-orange-200 bg-white focus-within:ring-2 focus-within:ring-orange-400 max-w-[180px]">
                                    <input type="text" name="profile[burst_time]" id="pkg_prof_burst_time" class="flex-1 px-3 py-2 text-sm font-mono focus:outline-none" placeholder="8">
                                    <span class="px-3 py-2 bg-orange-50 text-gray-500 text-xs border-l border-orange-200">detik</span>
                                </div>
                            </div>
                        </div>
                    </div>
                    {{-- Priority & Limit At --}}
                    <div class="border border-indigo-100 bg-indigo-50/50 rounded-xl p-4 space-y-3">
                        <p class="text-xs font-semibold text-indigo-700 flex items-center gap-2"><i class="fas fa-layer-group"></i> Priority & Limit At</p>
                        <div class="grid grid-cols-2 gap-3">
                            <div><span class="text-xs text-gray-600 mb-1 block">Priority <span class="text-red-500">*</span> <span class="text-gray-400 font-normal ml-1">1=tertinggi, 8=terendah</span></span>
                                <select name="profile[priority]" id="pkg_prof_priority" class="w-full px-3 py-2.5 border border-indigo-200 rounded-xl text-sm font-mono focus:outline-none focus:ring-2 focus:ring-indigo-400 bg-white">
                                    @for($i=1; $i<=8; $i++)<option value="{{ $i }}" @if($i===8) selected @endif>{{ $i }}@if($i===1) — Tertinggi @elseif($i===8) — Terendah @endif</option>@endfor
                                </select>
                            </div>
                            <div></div>
                            <div><span class="text-xs text-gray-600 mb-1 block">Limit At Upload <span class="text-red-500">*</span></span>
                                <div class="flex rounded-xl overflow-hidden border border-indigo-200 bg-white focus-within:ring-2 focus-within:ring-indigo-400">
                                    <input type="text" name="profile[limit_at_up]" id="pkg_prof_limit_at_up" class="flex-1 px-3 py-2 text-sm font-mono focus:outline-none" placeholder="1M">
                                    <span class="px-3 py-2 bg-indigo-50 text-gray-500 text-xs border-l border-indigo-200">Tx</span>
                                </div>
                            </div>
                            <div><span class="text-xs text-gray-600 mb-1 block">Limit At Download <span class="text-red-500">*</span></span>
                                <div class="flex rounded-xl overflow-hidden border border-indigo-200 bg-white focus-within:ring-2 focus-within:ring-indigo-400">
                                    <input type="text" name="profile[limit_at_down]" id="pkg_prof_limit_at_down" class="flex-1 px-3 py-2 text-sm font-mono focus:outline-none" placeholder="1M">
                                    <span class="px-3 py-2 bg-indigo-50 text-gray-500 text-xs border-l border-indigo-200">Rx</span>
                                </div>
                            </div>
                        </div>
                    </div>
                    {{-- Alamat & Pool --}}
                    <div class="grid grid-cols-2 gap-3">
                        <div><label class="block text-sm font-semibold text-gray-700 mb-1.5">Local Address <span class="text-red-500">*</span></label>
                            <input type="text" name="profile[local_address]" id="pkg_prof_local"
                                   class="w-full px-3 py-2.5 border border-gray-300 rounded-xl text-sm font-mono focus:outline-none focus:ring-2 focus:ring-purple-500"
                                   placeholder="e.g. 10.10.0.1">
                        </div>
                        <div><label class="block text-sm font-semibold text-gray-700 mb-1.5">Remote Address / Pool <span class="text-red-500">*</span></label>
                            <input type="text" name="profile[remote_address]" id="pkg_prof_remote"
                                   class="w-full px-3 py-2.5 border border-gray-300 rounded-xl text-sm font-mono focus:outline-none focus:ring-2 focus:ring-purple-500"
                                   placeholder="nama-pool (auto dari Pool di atas)">
                        </div>
                        <div><label class="block text-sm font-semibold text-gray-700 mb-1.5">Session Timeout <span class="text-red-500">*</span></label>
                            <input type="text" name="profile[session_timeout]" id="pkg_prof_session"
                                   class="w-full px-3 py-2.5 border border-gray-300 rounded-xl text-sm font-mono focus:outline-none focus:ring-2 focus:ring-purple-500"
                                   placeholder="0 = unlimited, e.g. 1d">
                        </div>
                        <div><label class="block text-sm font-semibold text-gray-700 mb-1.5">Idle Timeout <span class="text-red-500">*</span></label>
                            <input type="text" name="profile[idle_timeout]" id="pkg_prof_idle"
                                   class="w-full px-3 py-2.5 border border-gray-300 rounded-xl text-sm font-mono focus:outline-none focus:ring-2 focus:ring-purple-500"
                                   placeholder="0 = unlimited">
                        </div>
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">Deskripsi Profile</label>
                        <input type="text" name="profile[description]" id="pkg_prof_desc"
                               class="w-full px-3 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-purple-500"
                               placeholder="Keterangan opsional">
                    </div>
                </div>
            </div>

            <div class="flex items-center gap-3 p-3 bg-gray-50 rounded-xl">
                <input type="checkbox" name="is_active" id="pkg_is_active" value="1" class="w-4 h-4 text-blue-600 rounded" checked>
                <label for="pkg_is_active" class="text-sm font-medium text-gray-700">Paket Aktif (dapat dipilih saat tambah pelanggan)</label>
            </div>

            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="closePackage()" class="px-4 py-2 text-sm text-gray-600 border border-gray-200 rounded-xl hover:bg-gray-50">Batal</button>
                <button type="submit" class="px-5 py-2 text-sm rounded-xl font-semibold text-white bg-blue-600 hover:opacity-90">
                    <i class="fas fa-save mr-1"></i><span id="pkg-submit-label">Simpan Paket</span>
                </button>
            </div>
        </form>
    </div>
</div>

@push('scripts')
<script>
const PACKAGES = @json($packages->keyBy('id'));
// Gabungan semua paket (own + official) untuk modal Detail
const ALL_PACKAGES = @json($packages->concat($officialPackages)->keyBy('id'));
const PKG_CUSTOMERS = @json($customersByPackage);
const PKG_ROUTES = {
    store: '{{ route('reseller.paket.package.store') }}',
    @foreach($packages as $p){{ $p->id }}: '{{ route('reseller.paket.package.update', $p) }}',@endforeach
};

// ── Modal Detail Paket ────────────────────────────────────────────────────
function openPackageDetail(id) {
    const p = ALL_PACKAGES[id]; if (!p) return;
    const isOfficial = p.reseller_id === null;

    document.getElementById('pd-badge').classList.toggle('hidden', !isOfficial);
    document.getElementById('pd-name').textContent  = p.name || '—';
    document.getElementById('pd-type').textContent  = (p.type || '—').toUpperCase();
    document.getElementById('pd-price').textContent = 'Rp ' + Number(p.price || 0).toLocaleString('id-ID');
    document.getElementById('pd-cycle').textContent = ' / ' + (p.billing_cycle || 1) + ' bln';
    document.getElementById('pd-speed').textContent = p.speed_limit || '—';
    document.getElementById('pd-mt').textContent    = p.mikrotik_profile || '—';
    document.getElementById('pd-status').innerHTML  = p.is_active
        ? '<span class="px-2 py-0.5 text-[10px] rounded-full bg-green-100 text-green-700">Aktif</span>'
        : '<span class="px-2 py-0.5 text-[10px] rounded-full bg-gray-100 text-gray-600">Nonaktif</span>';

    const descWrap = document.getElementById('pd-desc-wrap');
    if (p.description && p.description.trim()) {
        document.getElementById('pd-desc').textContent = p.description;
        descWrap.classList.remove('hidden');
    } else {
        descWrap.classList.add('hidden');
    }

    // Daftar pelanggan
    const custs = PKG_CUSTOMERS[id] || [];
    document.getElementById('pd-cust-count').textContent = custs.length;
    const tbody = document.getElementById('pd-cust-list');
    if (!custs.length) {
        tbody.innerHTML = '<tr><td colspan="4" class="px-3 py-6 text-center text-gray-400 italic text-xs">Belum ada pelanggan yang memakai paket ini.</td></tr>';
    } else {
        const showUrlBase = '{{ url('/reseller/pelanggan') }}/';
        tbody.innerHTML = custs.map(c => {
            const statusBadge = c.status === 'active' && c.service_status === 'isolir'
                ? '<span class="px-2 py-0.5 rounded-full bg-rose-100 text-rose-700 text-[10px] font-medium">Isolir</span>'
                : c.status === 'active'
                    ? '<span class="px-2 py-0.5 rounded-full bg-green-100 text-green-700 text-[10px] font-medium">Aktif</span>'
                    : c.status === 'off_sementara'
                        ? '<span class="px-2 py-0.5 rounded-full bg-amber-100 text-amber-700 text-[10px] font-medium">Off Sementara</span>'
                        : '<span class="px-2 py-0.5 rounded-full bg-gray-100 text-gray-600 text-[10px] font-medium">Nonaktif</span>';
            return '<tr class="hover:bg-gray-50">'
                + '<td class="px-3 py-2 font-medium text-gray-800">' + escHtml(c.name) + '</td>'
                + '<td class="px-3 py-2 font-mono text-gray-500">' + escHtml(c.customer_id || '') + '</td>'
                + '<td class="px-3 py-2 text-center">' + statusBadge + '</td>'
                + '<td class="px-3 py-2 text-right"><a href="' + showUrlBase + c.id + '" class="inline-flex items-center gap-1 px-2 py-0.5 text-[10px] font-medium rounded-lg bg-blue-50 text-blue-700 border border-blue-200 hover:bg-blue-100"><i class="fas fa-arrow-right text-[9px]"></i> Buka</a></td>'
                + '</tr>';
        }).join('');
    }
    document.getElementById('modal-package-detail').classList.remove('hidden');
}
function closePackageDetail() { document.getElementById('modal-package-detail').classList.add('hidden'); }
function escHtml(s) {
    return String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'})[c]);
}
document.addEventListener('keydown', e => { if (e.key === 'Escape') closePackageDetail(); });
</script>
<script>
// ── Form Tambah / Edit ────────────────────────────────────────────────────
function setVal(id, v) { const el = document.getElementById(id); if (el) el.value = v ?? ''; }
function setChk(id, v) { const el = document.getElementById(id); if (el) el.checked = !!v; }
// ── Bundled: toggle pool & profile sections ─────────────────────────────

function pkgTogglePool(on) {
    const sec = document.getElementById('pkg_pool_section');
    sec.classList.toggle('hidden', !on);
    sec.querySelectorAll('input[name="pool[name]"],input[name="pool[ranges]"]').forEach(el => {
        on ? el.setAttribute('required','') : el.removeAttribute('required');
        if (!on) el.value = '';
    });
    if (!on) {
        const c = document.querySelector('input[name="pool[comment]"]');
        if (c) c.value = '';
        pkgSyncPoolToProfile();
    }
}

function pkgToggleProfile(on) {
    const sec = document.getElementById('pkg_profile_section');
    sec.classList.toggle('hidden', !on);
    const reqIds = ['pkg_prof_name','pkg_prof_up','pkg_prof_down',
        'pkg_prof_burst_up','pkg_prof_burst_down','pkg_prof_thresh_up','pkg_prof_thresh_down',
        'pkg_prof_burst_time','pkg_prof_local','pkg_prof_remote','pkg_prof_session','pkg_prof_idle'];
    reqIds.forEach(id => {
        const el = document.getElementById(id);
        if (!el) return;
        on ? el.setAttribute('required','') : el.removeAttribute('required');
        if (!on) el.value = '';
    });
    if (!on) {
        const d = document.getElementById('pkg_prof_desc');
        if (d) d.value = '';
    }
    if (!on) pkgClearBundledProfileOption();
}

function pkgSyncPoolToProfile() {
    const poolName = document.getElementById('pkg_pool_name')?.value || '';
    const el = document.getElementById('pkg_prof_remote');
    if (el) el.value = poolName;
}

function pkgSyncProfileToPackage() {
    const profName = document.getElementById('pkg_prof_name')?.value || '';
    const isChecked = document.getElementById('pkg_create_profile')?.checked;
    const sel = document.getElementById('pkg_mikrotik_profile');
    if (!sel) return;
    if (isChecked && profName) {
        let opt = [...sel.options].find(o => o.value === profName);
        if (!opt) {
            opt = new Option(profName + ' (baru)', profName);
            opt.id = '_pkg_bundled_prof_opt';
            sel.add(opt);
        }
        sel.value = profName;
    } else {
        pkgClearBundledProfileOption();
    }
}

// Remove the temporary bundled option only if it was the one selected.
function pkgClearBundledProfileOption() {
    const old = document.getElementById('_pkg_bundled_prof_opt');
    const sel = document.getElementById('pkg_mikrotik_profile');
    if (old) {
        if (sel && sel.value === old.value) sel.value = '';
        old.remove();
    }
}

// Show/hide bundled wrap divs.
function pkgShowBundledSections() {
    document.getElementById('pkg_bundle_pool_wrap').classList.remove('hidden');
    document.getElementById('pkg_bundle_profile_wrap').classList.remove('hidden');
}
function pkgHideBundledSections() {
    document.getElementById('pkg_bundle_pool_wrap').classList.add('hidden');
    document.getElementById('pkg_bundle_profile_wrap').classList.add('hidden');
}

// Full reset: uncheck + collapse + clear both bundled sections.
function pkgResetBundled() {
    const cbPool = document.getElementById('pkg_create_pool');
    if (cbPool) cbPool.checked = false;
    pkgTogglePool(false);

    const cbProf = document.getElementById('pkg_create_profile');
    if (cbProf) cbProf.checked = false;
    pkgToggleProfile(false);
}

// Called when user selects an existing profile from the dropdown.
function pkgOnProfileSelectChange() {
    const val = document.getElementById('pkg_mikrotik_profile').value;
    const isBundledChecked = document.getElementById('pkg_create_profile')?.checked;
    if (val && !isBundledChecked) {
        // Existing profile chosen → collapse & hide bundled sections
        pkgResetBundled();
        pkgHideBundledSections();
    } else if (!val) {
        // Cleared → restore bundled sections
        pkgShowBundledSections();
    }
}

// Called by the "+" button next to the profile select.
function pkgOpenNewProfileSection() {
    // Clear any existing profile selection
    const sel = document.getElementById('pkg_mikrotik_profile');
    if (sel) sel.value = '';
    // Show bundled sections in case they were hidden
    pkgShowBundledSections();
    // Expand profile section
    const cb = document.getElementById('pkg_create_profile');
    if (cb && !cb.checked) { cb.checked = true; pkgToggleProfile(true); }
    // Scroll to profile section
    document.getElementById('pkg_bundle_profile_wrap').scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    setTimeout(() => document.getElementById('pkg_prof_name')?.focus(), 300);
}

function openAddPackage() {
    document.getElementById('pkg-form-title').innerHTML = '<i class="fas fa-box mr-2 text-blue-600"></i>Tambah Paket Internet';
    document.getElementById('pkg-submit-label').textContent = 'Simpan Paket';
    document.getElementById('package-form').action = PKG_ROUTES.store;
    document.getElementById('pkg-method').innerHTML = '';
    ['pkg_name','pkg_description','pkg_price','pkg_mikrotik_profile','pkg_speed_limit'].forEach(id => setVal(id, ''));
    setVal('pkg_billing_cycle', '1');
    document.getElementById('pkg_type').value = 'pppoe';
    setChk('pkg_is_active', true);
    pkgResetBundled();
    pkgShowBundledSections();
    document.getElementById('modal-package').classList.remove('hidden');
}
function openEditPackage(id) {
    const p = PACKAGES[id]; if (!p) return;
    document.getElementById('pkg-form-title').innerHTML = '<i class="fas fa-edit mr-2 text-blue-600"></i>Edit Paket';
    document.getElementById('pkg-submit-label').textContent = 'Simpan Perubahan';
    document.getElementById('package-form').action = PKG_ROUTES[id];
    document.getElementById('pkg-method').innerHTML = '<input type="hidden" name="_method" value="PUT">';
    setVal('pkg_name', p.name);
    setVal('pkg_description', p.description);
    document.getElementById('pkg_type').value = p.type || 'pppoe';
    setVal('pkg_billing_cycle', p.billing_cycle || 1);
    setVal('pkg_price', p.price);
    setVal('pkg_mikrotik_profile', p.mikrotik_profile || '');
    setVal('pkg_speed_limit', p.speed_limit || '');
    setChk('pkg_is_active', !!p.is_active);
    pkgResetBundled();
    pkgHideBundledSections(); // bundled tidak relevan saat edit
    document.getElementById('modal-package').classList.remove('hidden');
}
function closePackage() { document.getElementById('modal-package').classList.add('hidden'); }
</script>
@endpush
@endsection
