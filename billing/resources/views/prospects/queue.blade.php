@extends('layouts.app')
@section('title', 'Antrian Pelanggan Baru')
@section('breadcrumb')
<span class="text-gray-400"><i class="fas fa-clock mr-1"></i> Antrian Pelanggan Baru</span>
@endsection

@section('content')
@php
    $oldPppoeCode = old('pppoe_username') ? \Illuminate\Support\Str::before(old('pppoe_username'), '@') : '';
    $activateOltDevices = $oltDevices->map(fn($o) => ['id' => $o->id, 'name' => $o->name, 'type' => $o->device_type])->values();
@endphp
<div class="space-y-4">

    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-xl font-bold text-gray-800">Antrian Pelanggan Baru</h1>
            <p class="text-gray-500 text-sm mt-1">Calon pelanggan yang sudah di-approve, siap untuk diaktivasi</p>
        </div>
        <a href="{{ route('prospects.index') }}"
           class="inline-flex items-center gap-2 px-4 py-2 bg-white text-gray-700 text-sm font-medium rounded-xl border border-gray-200 hover:bg-gray-50">
            <i class="fas fa-user-plus"></i> Calon Pelanggan
        </a>
    </div>

    @if(session('success'))
    <div class="bg-green-50 border border-green-200 text-green-700 px-4 py-3 rounded-xl text-sm">{{ session('success') }}</div>
    @endif
    @if(session('error'))
    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-sm">{{ session('error') }}</div>
    @endif
    @if($errors->any())
    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-sm">
        <div class="font-semibold mb-1">Data teknis belum lengkap atau belum valid.</div>
        <ul class="list-disc pl-5 space-y-1">
            @foreach($errors->all() as $error)
            <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
    @endif
    @if(session('info'))
    <div class="bg-blue-50 border border-blue-200 text-blue-700 px-4 py-3 rounded-xl text-sm flex items-start gap-2">
        <i class="fas fa-circle-info mt-0.5 flex-shrink-0"></i> {{ session('info') }}
    </div>
    @endif

    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">

        {{-- Toolbar --}}
        <div class="px-4 py-3 border-b border-gray-100 flex flex-wrap items-center gap-3">
            <form method="GET" action="{{ route('customer-queue.index') }}" class="flex items-center gap-2 flex-1 min-w-0">
                <div class="relative flex-1 max-w-xs">
                    <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-xs"></i>
                    <input type="text" name="search" value="{{ request('search') }}" placeholder="Cari nama / WhatsApp..."
                           class="w-full pl-8 pr-3 py-1.5 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <select name="reseller_id" onchange="this.form.submit()"
                        class="border border-gray-200 rounded-lg text-sm px-2 py-1.5 focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                    <option value="">Semua asal</option>
                    <option value="isp" @selected(request('reseller_id') === 'isp')>Pelanggan ISP</option>
                    @foreach($resellers ?? [] as $r)
                    <option value="{{ $r->id }}" @selected(request('reseller_id') == $r->id)>{{ $r->name }}</option>
                    @endforeach
                </select>
                <select name="per_page" onchange="this.form.submit()"
                        class="border border-gray-200 rounded-lg text-sm px-2 py-1.5 focus:outline-none focus:ring-2 focus:ring-blue-500">
                    @foreach([10,25,50,100] as $n)
                    <option value="{{ $n }}" {{ request('per_page',10)==$n ? 'selected' : '' }}>{{ $n }} / hal</option>
                    @endforeach
                </select>
                @if(request()->hasAny(['search', 'reseller_id']))
                <a href="{{ route('customer-queue.index') }}" class="text-xs text-gray-500 hover:text-gray-700">Reset</a>
                @endif
            </form>
            {{-- Bulk actions bar --}}
            <div id="bulk-bar" class="hidden items-center gap-2">
                <span class="text-xs text-gray-500"><span id="bulk-count">0</span> dipilih</span>
                <button type="button" id="bulk-delete-btn"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-lg"
                        style="background:#dc2626;color:#fff">
                    <i class="fas fa-trash"></i> Hapus
                </button>
            </div>
        </div>

        {{-- Table — bulk-form HANYA membungkus tabel + pagination, TIDAK menaungi form
             filter GET di toolbar (nested form = invalid HTML, bikin search/filter mati). --}}
        <form id="bulk-form" method="POST" action="{{ route('customer-queue.bulk-delete') }}">
        @csrf
        <table class="w-full text-sm">
            <thead class="bg-gray-50 border-b border-gray-200">
                <tr>
                    <th class="px-4 py-1.5 w-10"><input type="checkbox" id="check-all" class="w-4 h-4 rounded border-gray-300 text-blue-600"></th>
                    <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Nama</th>
                    <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Asal</th>
                    <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Kontak</th>
                    <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Alamat</th>
                    <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Zona</th>
                    <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Paket</th>
                    <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Koneksi</th>
                    <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Di-approve</th>
                    <th class="px-4 py-1.5 text-center text-xs font-semibold text-gray-500 uppercase">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200">
                @forelse($queue as $p)
                <tr class="hover:bg-gray-50 transition-colors">
                    <td class="px-4 py-1.5"><input type="checkbox" name="ids[]" value="{{ $p->id }}" class="row-check w-4 h-4 rounded border-gray-300 text-blue-600"></td>
                    <td class="px-4 py-1.5">
                        <div class="text-sm font-medium text-gray-800">{{ $p->name }}</div>
                        @if($p->id_card)
                        <div class="text-xs text-gray-400">KTP: {{ $p->id_card }}</div>
                        @endif
                    </td>
                    <td class="px-4 py-1.5">
                        @if($p->reseller)
                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-medium bg-purple-100 text-purple-700" title="Reseller: {{ $p->reseller->name }}">
                            <i class="fas fa-handshake text-[9px] mr-1"></i>{{ Str::limit($p->reseller->name, 12) }}
                        </span>
                        @else
                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-medium bg-blue-50 text-blue-600">
                            <i class="fas fa-building text-[9px] mr-1"></i>ISP
                        </span>
                        @endif
                    </td>
                    <td class="px-4 py-1.5">
                        @if($p->whatsapp)
                        <div class="text-gray-700 text-xs"><i class="fab fa-whatsapp text-green-500 mr-1"></i>{{ $p->whatsapp }}</div>
                        @endif
                        @if($p->email)
                        <div class="text-gray-400 text-xs"><i class="fas fa-envelope mr-1"></i>{{ $p->email }}</div>
                        @endif
                    </td>
                    <td class="px-4 py-1.5 text-gray-500 text-xs max-w-[180px]">{{ Str::limit($p->address, 50) }}</td>
                    <td class="px-4 py-1.5 text-gray-600 text-xs">{{ $p->zone->name ?? '—' }}</td>
                    <td class="px-4 py-1.5">
                        @if($p->package)
                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-blue-50 text-blue-700">
                            {{ $p->package->name }}
                        </span>
                        @else
                        <span class="text-gray-400 text-xs">—</span>
                        @endif
                    </td>
                    <td class="px-4 py-1.5">
                        @if(($p->connection_type ?? 'pppoe') === 'pppoe')
                            <span class="inline-flex items-center px-2 py-0.5 text-[11px] font-medium rounded-full bg-blue-100 text-blue-700">PPPoE</span>
                        @else
                            <span class="inline-flex items-center px-2 py-0.5 text-[11px] font-medium rounded-full bg-purple-100 text-purple-700">Static IP</span>
                        @endif
                    </td>
                    <td class="px-4 py-1.5">
                        <div class="text-xs text-gray-600">{{ optional($p->approved_at)->format('d M Y') }}</div>
                        @if($p->approvedBy)
                        <div class="text-xs text-gray-400">oleh {{ $p->approvedBy->name }}</div>
                        @endif
                        @if($p->suggested_customer_id)
                        <div class="mt-1 font-mono text-xs text-green-700 bg-green-50 px-1.5 py-0.5 rounded inline-block">
                            ID: {{ $p->suggested_customer_id }}
                        </div>
                        @endif
                    </td>
                    <td class="px-4 py-1.5 text-center">
                        <div class="flex items-center justify-center gap-1">
                            <a href="{{ route('customer-queue.show', $p) }}"
                               class="px-2.5 py-1.5 text-xs bg-blue-50 text-blue-600 rounded-lg hover:bg-blue-100 transition-colors"
                               title="Detail">
                                <i class="fas fa-eye"></i>
                            </a>
                            <a href="{{ route('customer-queue.edit', $p) }}"
                               class="px-2.5 py-1.5 text-xs bg-gray-50 text-gray-600 rounded-lg hover:bg-gray-100 transition-colors"
                               title="Edit">
                                <i class="fas fa-edit"></i>
                            </a>
                            <button type="button"
                                    onclick="openPendingModal('{{ route('prospects.set-pending', $p) }}', '{{ addslashes($p->name) }}')"
                                    class="px-2.5 py-1.5 text-xs bg-amber-50 text-amber-700 rounded-lg hover:bg-amber-100 transition-colors"
                                    title="Pindahkan ke Pelanggan Pending">
                                <i class="fas fa-user-clock"></i>
                            </button>
                            <button type="button"
                                    onclick="openInstallTicketModal({{ $p->id }}, '{{ addslashes($p->name) }}', '{{ $p->suggested_customer_id }}', '{{ addslashes($p->pppoe_username) }}', '{{ addslashes($p->pppoe_password) }}', '{{ $p->vlan }}', '{{ $p->connection_type ?? 'pppoe' }}')"
                                    class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-green-600 text-white text-xs font-medium rounded-lg hover:bg-green-700 transition-colors">
                                <i class="fas fa-screwdriver-wrench"></i> Buat Tiket
                            </button>
                        </div>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="9" class="px-4 py-12 text-center text-gray-400">
                        <i class="fas fa-clock text-4xl mb-3 block"></i>
                        {{ request('search') ? 'Tidak ada hasil pencarian.' : 'Antrian kosong. Belum ada calon pelanggan yang di-approve.' }}
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>

        @if($queue->hasPages())
        <div class="px-4 py-3 border-t border-gray-100">{{ $queue->links() }}</div>
        @endif
        </form>
    </div>

{{-- Form tunggal untuk aksi Pending. SENGAJA ditaruh di luar #bulk-form: tabel
     di atas dibungkus form bulk-delete, dan form bersarang itu tidak valid HTML —
     parser browser akan membuang yang di dalam sehingga tombolnya tidak jalan.
     Action diisi JS saat tombol diklik (pola sama dgn modal approve). --}}
<form id="pending-form" method="POST" class="hidden">
    @csrf
    <input type="hidden" name="notes" id="pending-form-notes">
</form>

{{-- Modal konfirmasi Pending --}}
<div id="pending-modal" class="hidden fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/50">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-md">
        <div class="flex items-center gap-3 px-6 py-4 border-b border-gray-100">
            <div class="w-9 h-9 rounded-full bg-amber-100 flex items-center justify-center flex-shrink-0">
                <i class="fas fa-user-clock text-amber-600"></i>
            </div>
            <div>
                <h3 class="font-semibold text-gray-800 text-sm">Pindahkan ke Pelanggan Pending</h3>
                <p id="pending-modal-name" class="text-xs text-gray-500 mt-0.5"></p>
            </div>
        </div>
        <div class="px-6 py-4 space-y-3">
            <p class="text-sm text-gray-600">Pelanggan akan keluar dari <strong>Antrian Pelanggan Baru</strong> dan masuk daftar <strong>Pelanggan Pending</strong> untuk ditindaklanjuti nanti.</p>
            <div>
                <label class="block text-xs font-medium text-gray-700 mb-1">Catatan <span class="text-gray-400 font-normal">(opsional)</span></label>
                <textarea id="pending-modal-notes" rows="3" maxlength="500"
                          placeholder="Alasan pending, info tambahan, dll."
                          class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-amber-400 resize-none"></textarea>
                <p class="text-[11px] text-gray-400 mt-1">Catatan akan ditambahkan ke data calon pelanggan.</p>
            </div>
        </div>
        <div class="flex justify-end gap-2 px-6 py-4 border-t border-gray-100">
            <button type="button" onclick="closePendingModal()"
                    class="px-4 py-2 text-sm text-gray-600 border border-gray-200 rounded-lg hover:bg-gray-50">Batal</button>
            <button type="button" onclick="submitPending()"
                    class="px-4 py-2 text-sm font-medium bg-amber-600 text-white rounded-lg hover:bg-amber-700">
                <i class="fas fa-user-clock mr-1"></i> Ya, Pending
            </button>
        </div>
    </div>
</div>

<div id="activate-modal" class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-xl w-full max-w-4xl max-h-[90vh] overflow-y-auto">
        <div class="flex items-center justify-between px-5 py-4 border-b border-gray-100">
            <div>
                <h3 class="font-semibold text-gray-800 text-sm">Lengkapi Data Teknis</h3>
                <p id="activate-name" class="text-xs text-gray-500 mt-0.5"></p>
            </div>
            <button type="button" onclick="closeActivateModal()"
                    class="text-gray-400 hover:text-gray-600 text-xl leading-none">&times;</button>
        </div>
        <form id="activate-form" method="POST">
            @csrf
            <input type="hidden" name="activate_prospect_id" id="activate_prospect_id" value="{{ old('activate_prospect_id') }}">
            <input type="hidden" name="pppoe_username" id="activate_pppoe_username" value="{{ old('pppoe_username') }}">

            <div class="px-5 py-5 space-y-6">
                <div class="rounded-xl border border-blue-100 bg-blue-50 px-4 py-3 text-sm text-blue-700">
                    Data teknis diisi di tahap ini sebelum data calon pelanggan diteruskan ke form tambah pelanggan.
                </div>

                {{-- ID Pelanggan & PPPoE (readonly, sudah di-generate saat approve) --}}
                <div class="rounded-xl border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800 flex items-start gap-3">
                    <i class="fas fa-id-badge mt-0.5 flex-shrink-0"></i>
                    <div>
                        <span class="font-semibold">ID Pelanggan & PPPoE sudah ter-generate:</span>
                        <span class="font-mono ml-1" id="activate-customer-id-display">—</span>
                        <span class="text-green-600 ml-1">→</span>
                        <span class="font-mono ml-1" id="activate-pppoe-display">—</span>
                    </div>
                </div>
                <input type="hidden" id="activate_suggested_customer_id" name="suggested_customer_id" value="">

                <div class="bg-white rounded-xl border border-gray-100 p-5">
                    <h4 class="text-sm font-semibold text-gray-800 mb-4 flex items-center gap-2">
                        <i class="fas fa-network-wired text-purple-500"></i> Data Koneksi
                    </h4>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-sm font-semibold text-gray-700 mb-1.5">PPPoE Username</label>
                            <div class="flex rounded-xl overflow-hidden border border-gray-200 bg-gray-50">
                                <input type="text" id="activate_pppoe_code" value="{{ $oldPppoeCode }}" readonly
                                       class="flex-1 px-4 py-2.5 text-sm font-mono bg-gray-50 text-gray-600 cursor-not-allowed focus:outline-none min-w-0"
                                       placeholder="(dari ID Pelanggan)">
                                <span class="px-3 py-2.5 bg-gray-100 text-gray-500 text-sm font-mono border-l border-gray-200 whitespace-nowrap">@{{ $pppoeDomain }}</span>
                            </div>
                            <p class="text-xs text-gray-400 mt-1">Otomatis sinkron dengan ID Pelanggan</p>
                        </div>
                        <div>
                            <label class="block text-sm font-semibold text-gray-700 mb-1.5">PPPoE Password</label>
                            <input type="text" name="pppoe_password" id="activate_pppoe_password" value="{{ old('pppoe_password') }}"
                                   class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 font-mono"
                                   placeholder="password">
                        </div>
                        <div class="md:col-span-2">
                            <label class="flex items-center gap-2.5 p-2.5 bg-emerald-50 border border-emerald-200 rounded-xl cursor-pointer">
                                <input type="checkbox" name="use_radius" id="activate_use_radius" value="1"
                                       class="w-4 h-4 text-emerald-600 rounded" {{ old('use_radius') ? 'checked' : '' }}>
                                <span class="text-sm text-gray-700">
                                    <span class="font-semibold">Pakai RADIUS</span> — pelanggan auth ke server RADIUS pusat.
                                    <span class="block text-[11px] text-gray-500">Jika dicentang, tidak perlu memilih MikroTik (secret dikelola RADIUS, kick via NAS otomatis).</span>
                                </span>
                            </label>
                        </div>
                        <div id="activate_mikrotik_wrap">
                            <label class="block text-sm font-semibold text-gray-700 mb-1.5">Pilih Mikrotik</label>
                            <select name="mikrotik_device_id" id="activate_mikrotik_device_id"
                                    class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                                <option value="">— Pilih Mikrotik —</option>
                                @foreach($mikrotikDevices as $mt)
                                <option value="{{ $mt->id }}" {{ old('mikrotik_device_id') == $mt->id ? 'selected' : '' }}>{{ $mt->name }} ({{ $mt->host }})</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block text-sm font-semibold text-gray-700 mb-1.5">IP Address</label>
                            <input type="text" name="ip_address" id="activate_ip_address" value="{{ old('ip_address') }}"
                                   class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 font-mono"
                                   placeholder="192.168.x.x">
                        </div>
                        <div>
                            <label class="block text-sm font-semibold text-gray-700 mb-1.5">Tanggal Bergabung</label>
                            <input type="date" name="join_date" id="activate_join_date" value="{{ old('join_date') }}"
                                   class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                        </div>
                    </div>
                </div>

                <div class="bg-white rounded-xl border border-gray-100 p-5">
                    <h4 class="text-sm font-semibold text-gray-800 mb-4 flex items-center gap-2">
                        <i class="fas fa-server text-orange-500"></i> Data OLT & Modem
                    </h4>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-sm font-semibold text-gray-700 mb-1.5">ODP</label>
                            <select name="odp_id" id="activate_odp_id"
                                    class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                                <option value="">— Pilih ODP —</option>
                                @foreach($odps as $odp)
                                <option value="{{ $odp->id }}" {{ old('odp_id') == $odp->id ? 'selected' : '' }}>
                                    {{ $odp->name }}{{ $odp->zone ? ' - ' . $odp->zone->name : '' }}
                                </option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block text-sm font-semibold text-gray-700 mb-1.5">Jenis OLT</label>
                            <select name="olt_type" id="activate_olt_type"
                                    class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                                <option value="gpon" {{ old('olt_type', 'gpon') === 'gpon' ? 'selected' : '' }}>GPON</option>
                                <option value="epon" {{ old('olt_type') === 'epon' ? 'selected' : '' }}>EPON</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-sm font-semibold text-gray-700 mb-1.5">Perangkat OLT</label>
                            <select name="olt_device_id" id="activate_olt_device_id"
                                    class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                                <option value="">— Tidak Ada / Pilih OLT —</option>
                            </select>
                        </div>
                        <div data-activate-gpon>
                            <label class="block text-sm font-semibold text-gray-700 mb-1.5">Port</label>
                            <input type="text" name="olt_port" id="activate_olt_port" value="{{ old('olt_port') }}"
                                   class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 font-mono"
                                   placeholder="1/1/1">
                        </div>
                        <div data-activate-gpon>
                            <label class="block text-sm font-semibold text-gray-700 mb-1.5">ONU ID</label>
                            <input type="text" name="olt_ont_id" id="activate_olt_ont_id" value="{{ old('olt_ont_id') }}"
                                   class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 font-mono"
                                   placeholder="1">
                        </div>
                        <div>
                            <label class="block text-sm font-semibold text-gray-700 mb-1.5">S/N Modem</label>
                            <input type="text" name="modem_sn" id="activate_modem_sn" value="{{ old('modem_sn') }}"
                                   class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 font-mono"
                                   placeholder="Serial number modem">
                        </div>
                    </div>
                </div>
            </div>

            <div class="flex justify-end gap-3 px-5 py-4 border-t border-gray-100">
                <button type="button" onclick="closeActivateModal()"
                        class="px-4 py-2 border border-gray-200 rounded-xl text-sm hover:bg-gray-50">
                    Batal
                </button>
                <button type="submit"
                        class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700">
                    <i class="fas fa-bolt"></i> Simpan Data Teknis & Aktivasi
                </button>
            </div>
        </form>
    </div>
</div>

{{-- Modal Tiket Pemasangan --}}
<div id="modal-install-ticket" class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-xl shadow-xl w-full max-w-md max-h-[90vh] flex flex-col">
        <div class="flex items-center justify-between px-4 py-3 border-b border-gray-100">
            <div>
                <h3 class="font-semibold text-gray-800 text-sm"><i class="fas fa-screwdriver-wrench mr-1.5 text-green-600"></i>Buat Tiket Pemasangan</h3>
                <p id="install-ticket-name" class="text-xs text-gray-500 mt-0.5"></p>
            </div>
            <button onclick="closeInstallTicketModal()" class="text-gray-400 hover:text-gray-600 text-lg leading-none">&times;</button>
        </div>
        <form id="form-install-ticket" method="POST" class="flex flex-col flex-1 min-h-0 overflow-hidden">
            @csrf
            <div class="flex-1 min-h-0 overflow-y-auto">
            <div class="px-5 py-4" x-data="technicianPicker()" @install-modal-open.window="reset()">
                <div id="install-ticket-id-info" class="mb-3 rounded-lg border border-green-200 bg-green-50 px-3 py-2 text-xs text-green-800 hidden">
                    <i class="fas fa-id-badge mr-1"></i>
                    ID Pelanggan: <span id="install-ticket-customer-id" class="font-mono font-semibold"></span>
                    &rarr; PPPoE: <span id="install-ticket-pppoe" class="font-mono"></span>
                </div>
                <label class="block text-xs font-semibold text-gray-700 mb-1.5">
                    Pilih Teknisi <span class="text-red-500">*</span>
                </label>

                {{-- Hidden inputs --}}
                <template x-for="id in selected" :key="id">
                    <input type="hidden" name="technician_ids[]" :value="id">
                </template>

                {{-- Trigger --}}
                <div class="relative">
                    <button type="button" @click="open = !open" @click.outside="open = false"
                            class="w-full flex items-center justify-between px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white focus:outline-none focus:ring-2 focus:ring-green-500 text-left">
                        <span class="truncate" :class="selected.length ? 'text-gray-800' : 'text-gray-400'" x-text="label()"></span>
                        <i class="fas fa-chevron-down text-gray-400 text-xs ml-2 shrink-0" :class="open ? 'rotate-180' : ''" style="transition:transform .2s"></i>
                    </button>

                    {{-- Dropdown --}}
                    <div x-show="open" x-transition
                         class="absolute left-0 right-0 mt-1 bg-white border border-gray-200 rounded-lg shadow-lg z-20 overflow-hidden">
                        {{-- Search --}}
                        <div class="p-2 border-b border-gray-100">
                            <div class="flex items-center gap-2 px-2.5 py-1.5 bg-gray-50 rounded-lg border border-gray-200">
                                <i class="fas fa-search text-gray-400 text-xs"></i>
                                <input type="text" x-model="search" @click.stop
                                       x-init="$watch('open', v => v && $nextTick(() => $refs.techSearch && $refs.techSearch.focus()))"
                                       x-ref="techSearch"
                                       placeholder="Cari nama teknisi…"
                                       class="flex-1 bg-transparent text-sm text-gray-700 placeholder-gray-400 focus:outline-none min-w-0">
                                <span x-show="search" @click.stop="search=''" class="text-gray-400 hover:text-gray-600 cursor-pointer leading-none">
                                    <i class="fas fa-times text-xs"></i>
                                </span>
                            </div>
                        </div>
                        {{-- List (scrollable) --}}
                        <div class="max-h-56 overflow-y-auto">
                            <template x-for="tech in filtered()" :key="tech.id">
                                <label @click="toggle(tech.id)"
                                       class="flex items-center gap-2.5 px-3 py-2 hover:bg-gray-50 cursor-pointer text-sm text-gray-700 border-b border-gray-100 last:border-0">
                                    <div class="w-4 h-4 rounded border-2 flex items-center justify-center shrink-0"
                                         :class="isSelected(tech.id) ? 'bg-green-600 border-green-600' : 'border-gray-300'">
                                        <i class="fas fa-check text-white" style="font-size:9px" x-show="isSelected(tech.id)"></i>
                                    </div>
                                    <span x-text="tech.name"></span>
                                </label>
                            </template>
                            <p x-show="filtered().length === 0" class="px-3 py-2 text-xs text-gray-400 text-center italic">
                                @if($technicians->isEmpty()) Tidak ada teknisi tersedia. @else Tidak ada hasil. @endif
                            </p>
                        </div>
                    </div>
                </div>

                {{-- Selected badges --}}
                <div x-show="selected.length > 0" class="flex flex-wrap gap-1.5 mt-2">
                    <template x-for="id in selected" :key="id">
                        <span class="inline-flex items-center gap-1 px-2 py-0.5 bg-green-50 text-green-700 border border-green-200 rounded-full text-xs">
                            <span x-text="getName(id)"></span>
                            <button type="button" @click="toggle(id)" class="hover:text-green-900 leading-none">&times;</button>
                        </span>
                    </template>
                </div>
            </div>

            {{-- Data Teknis (PPPoE + VLAN) — auto-terisi dari calon pelanggan, bisa diedit --}}
            <div class="px-5 pb-4">
                <div class="border border-blue-100 bg-blue-50/40 rounded-xl p-3.5">
                    <p class="text-xs font-semibold text-gray-700 mb-2.5"><i class="fas fa-network-wired mr-1.5 text-blue-500"></i> Data Teknis</p>
                    <div class="grid grid-cols-1 gap-3">
                        <div>
                            <label class="block text-xs font-medium text-gray-600 mb-1">PPPoE Username</label>
                            <input type="text" name="pppoe_username" id="it_pppoe_username"
                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-500"
                                   placeholder="otomatis dari ID pelanggan">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-600 mb-1">PPPoE Password</label>
                            <input type="text" name="pppoe_password" id="it_pppoe_password"
                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-500"
                                   placeholder="pandawa51617">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-600 mb-1">VLAN</label>
                            <select name="vlan" id="it_vlan" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white focus:outline-none focus:ring-2 focus:ring-blue-500">
                                <option value="">— Tanpa VLAN —</option>
                                @foreach($vlans as $vl)
                                <option value="{{ $vl->vlan_id }}">{{ $vl->vlan_id }}{{ $vl->name ? ' — ' . $vl->name : '' }}</option>
                                @endforeach
                            </select>
                        </div>
                        {{-- Pakai RADIUS → tak perlu pilih MikroTik; status ikut ke Aktivasi Layanan --}}
                        <div class="md:col-span-2">
                            <label class="flex items-start gap-2 p-2.5 bg-emerald-50 border border-emerald-200 rounded-xl cursor-pointer">
                                <input type="checkbox" name="use_radius" value="1" id="it_use_radius"
                                       class="w-4 h-4 mt-0.5 text-emerald-600 rounded focus:ring-emerald-500">
                                <div>
                                    <p class="text-xs font-bold text-emerald-700 uppercase tracking-wide">Pakai RADIUS</p>
                                    <p class="text-[11px] text-emerald-600/80 mt-0.5">Centang jika pelanggan auth ke server RADIUS pusat. Tidak perlu pilih MikroTik — status ini otomatis terbawa ke pop-up Aktivasi Layanan.</p>
                                </div>
                            </label>
                        </div>
                    </div>
                </div>
            </div>
            </div>{{-- /scroll wrapper --}}

            <div class="flex justify-end gap-2 px-5 pb-5 pt-2 border-t border-gray-100">
                <button type="button" onclick="closeInstallTicketModal()"
                        class="px-4 py-2 border border-gray-200 rounded-lg text-xs hover:bg-gray-50">Batal</button>
                <button type="submit"
                        class="px-4 py-2 bg-green-600 text-white rounded-lg text-xs font-semibold hover:bg-green-700">
                    <i class="fas fa-ticket mr-1"></i> Buat Tiket
                </button>
            </div>
        </form>
    </div>
</div>

{{-- Aktifkan dropdown searchable (VLAN pada modal Buat Tiket Pemasangan bisa dicari) --}}
@include('partials.searchable-select')

@push('scripts')
<script>
/* ── Pending: pindahkan dari Antrian Pelanggan Baru ke Pelanggan Pending ──
   Satu form dipakai bersama; action-nya diisi per klik. */
let _pendingUrl = null;

function openPendingModal(actionUrl, name) {
    _pendingUrl = actionUrl;
    document.getElementById('pending-modal-name').textContent = name;
    document.getElementById('pending-modal-notes').value = '';
    document.getElementById('pending-modal').classList.remove('hidden');
    setTimeout(() => document.getElementById('pending-modal-notes').focus(), 100);
}
function closePendingModal() {
    document.getElementById('pending-modal').classList.add('hidden');
    _pendingUrl = null;
}
function submitPending() {
    if (!_pendingUrl) return;
    const form = document.getElementById('pending-form');
    form.action = _pendingUrl;
    document.getElementById('pending-form-notes').value = document.getElementById('pending-modal-notes').value.trim();
    form.submit();
}
document.addEventListener('keydown', e => {
    if (e.key === 'Escape') closePendingModal();
});

const technicianOptions = @json($technicians->map(fn($t) => ['id' => $t->id, 'name' => $t->name])->values());

document.addEventListener('alpine:init', () => {
    Alpine.data('technicianPicker', () => ({
        open: false,
        search: '',
        selected: [],
        options: technicianOptions,
        filtered() {
            const q = this.search.trim().toLowerCase();
            if (!q) return this.options;
            return this.options.filter(o => o.name.toLowerCase().includes(q));
        },
        reset() {
            this.selected = [];
            this.search   = '';
            this.open     = false;
        },
        toggle(id) {
            const idx = this.selected.indexOf(id);
            if (idx > -1) this.selected.splice(idx, 1);
            else this.selected.push(id);
        },
        isSelected(id) {
            return this.selected.indexOf(id) > -1;
        },
        label() {
            if (!this.selected.length) return '— Pilih Teknisi —';
            return this.options.filter(o => this.selected.indexOf(o.id) > -1).map(o => o.name).join(', ');
        },
        getName(id) {
            const o = this.options.find(o => o.id === id);
            return o ? o.name : '';
        }
    }));
});

// Bulk select
const checkAll  = document.getElementById('check-all');
const rowChecks = document.querySelectorAll('.row-check');
const bulkBar   = document.getElementById('bulk-bar');
const bulkCount = document.getElementById('bulk-count');

function updateBulkBar() {
    const n = document.querySelectorAll('.row-check:checked').length;
    bulkCount.textContent = n;
    bulkBar.classList.toggle('hidden', n === 0);
    bulkBar.classList.toggle('flex', n > 0);
}

checkAll.addEventListener('change', function () {
    rowChecks.forEach(c => c.checked = this.checked);
    updateBulkBar();
});
rowChecks.forEach(c => c.addEventListener('change', function () {
    checkAll.checked = [...rowChecks].every(c => c.checked);
    updateBulkBar();
}));

document.getElementById('bulk-delete-btn').addEventListener('click', function () {
    confirmDialog('Hapus data antrian yang dipilih?', () => {
        document.getElementById('bulk-form').submit();
    }, 'Ya, Hapus');
});

// Password PPPoE default untuk tiket pemasangan.
const DEFAULT_PPPOE_PASSWORD = 'pandawa51617';

function openInstallTicketModal(id, name, customerId, pppoeUsername, pppoePassword, vlan, connType) {
    document.getElementById('install-ticket-name').textContent = name;
    document.getElementById('form-install-ticket').action = '/prospects/' + id + '/installation-ticket';

    const idInfo = document.getElementById('install-ticket-id-info');
    if (customerId) {
        document.getElementById('install-ticket-customer-id').textContent = customerId;
        document.getElementById('install-ticket-pppoe').textContent = pppoeUsername || customerId;
        idInfo.classList.remove('hidden');
    } else {
        idInfo.classList.add('hidden');
    }

    // Auto-isi data teknis (bisa diedit admin sebelum buat tiket).
    const uEl = document.getElementById('it_pppoe_username');
    const pEl = document.getElementById('it_pppoe_password');
    const vEl = document.getElementById('it_vlan');
    uEl.value = pppoeUsername || customerId || '';
    pEl.value = DEFAULT_PPPOE_PASSWORD;
    vEl.value = vlan || '';
    vEl.dispatchEvent(new Event('change', { bubbles: true })); // sinkron dropdown searchable

    // Reset pilihan teknisi (komponen Alpine tidak ter-destroy antar buka modal)
    window.dispatchEvent(new CustomEvent('install-modal-open'));

    document.getElementById('modal-install-ticket').classList.remove('hidden');
}
function closeInstallTicketModal() {
    document.getElementById('modal-install-ticket').classList.add('hidden');
}
</script>
<script>
const activateModal = document.getElementById('activate-modal');
const activateForm = document.getElementById('activate-form');
const activateName = document.getElementById('activate-name');
const activateProspectId = document.getElementById('activate_prospect_id');
const activatePppoeCode = document.getElementById('activate_pppoe_code');
const activatePppoeUsername = document.getElementById('activate_pppoe_username');
const activatePppoePassword = document.getElementById('activate_pppoe_password');
const activateIpAddress = document.getElementById('activate_ip_address');
const activateMikrotik = document.getElementById('activate_mikrotik_device_id');
const activateJoinDate = document.getElementById('activate_join_date');
const activateOdp = document.getElementById('activate_odp_id');
const activateOltType = document.getElementById('activate_olt_type');
const activateOltDevice = document.getElementById('activate_olt_device_id');
const activateOltPort = document.getElementById('activate_olt_port');
const activateOltOntId = document.getElementById('activate_olt_ont_id');
const activateModemSn = document.getElementById('activate_modem_sn');
const activateOltDevices = @json($activateOltDevices);
const activatePppoeDomain = @json($pppoeDomain);

// Checkbox "Pakai RADIUS" → sembunyikan & kosongkan pilihan MikroTik.
const activateUseRadius = document.getElementById('activate_use_radius');
const activateMikrotikWrap = document.getElementById('activate_mikrotik_wrap');
function syncActivateRadiusToggle() {
    if (!activateUseRadius || !activateMikrotikWrap) return;
    const on = activateUseRadius.checked;
    activateMikrotikWrap.style.display = on ? 'none' : '';
    if (on && activateMikrotik) activateMikrotik.value = ''; // kosongkan device → RADIUS murni
}
activateUseRadius?.addEventListener('change', syncActivateRadiusToggle);

function closeActivateModal() {
    activateModal.classList.add('hidden');
}

function syncActivatePppoeUsername() {
    const code = activatePppoeCode.value.trim();
    activatePppoeUsername.value = code ? `${code}@${activatePppoeDomain}` : '';
}

function syncActivateOltOptions(preserveSelected = true) {
    const selectedValue = preserveSelected ? activateOltDevice.value : '';
    const isEpon = activateOltType.value === 'epon';
    const filtered = activateOltDevices.filter(device => isEpon ? device.type === 'lainnya' : device.type === 'olt');

    activateOltDevice.innerHTML = '<option value="">— Tidak Ada / Pilih OLT —</option>';

    filtered.forEach(device => {
        const option = document.createElement('option');
        option.value = device.id;
        option.textContent = device.name;
        activateOltDevice.appendChild(option);
    });

    if (selectedValue) {
        activateOltDevice.value = selectedValue;
    }

    document.querySelectorAll('[data-activate-gpon]').forEach(element => {
        element.classList.toggle('hidden', isEpon);
    });
}

function openActivateModal(button, preserveExisting = false) {
    const prospectId = button.dataset.prospectId;

    activateName.textContent = button.dataset.name;
    activateForm.action = `/customer-queue/${prospectId}/activate`;
    activateProspectId.value = prospectId;

    if (!preserveExisting) {
        const customerId = button.dataset.suggestedCustomerId || '';
        const pppoeCode  = button.dataset.pppoeCode || customerId;

        activatePppoeCode.value     = pppoeCode;
        activatePppoePassword.value = button.dataset.pppoePassword || customerId;
        activateIpAddress.value     = button.dataset.ipAddress || '';
        activateMikrotik.value      = button.dataset.mikrotikDeviceId || '';
        activateJoinDate.value      = button.dataset.joinDate || '';
        activateOdp.value           = button.dataset.odpId || '';
        activateOltType.value       = button.dataset.oltType || 'gpon';
        activateOltDevice.value     = button.dataset.oltDeviceId || '';
        activateOltPort.value       = button.dataset.oltPort || '';
        activateOltOntId.value      = button.dataset.oltOntId || '';
        activateModemSn.value       = button.dataset.modemSn || '';

        // Tampilkan info ID + PPPoE
        document.getElementById('activate_suggested_customer_id').value = customerId;
        document.getElementById('activate-customer-id-display').textContent = customerId || '—';
        document.getElementById('activate-pppoe-display').textContent  = pppoeCode ? `${pppoeCode}@${activatePppoeDomain}` : '—';
    }

    syncActivatePppoeUsername();
    syncActivateOltOptions(true);
    syncActivateRadiusToggle();
    activateModal.classList.remove('hidden');
}

activateOltType.addEventListener('change', () => syncActivateOltOptions(false));

document.addEventListener('DOMContentLoaded', function () {
    const oldProspectId = @json(old('activate_prospect_id'));

    syncActivatePppoeUsername();
    syncActivateOltOptions(true);

    if (oldProspectId) {
        const trigger = document.querySelector(`[data-activate-button][data-prospect-id="${oldProspectId}"]`);
        if (trigger) {
            openActivateModal(trigger, true);
        }
    }
});
</script>
@endpush
@endsection
