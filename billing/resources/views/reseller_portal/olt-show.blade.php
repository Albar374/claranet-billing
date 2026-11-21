@extends('layouts.reseller-portal')
@section('title', 'Monitor OLT — '.$olt->name)
@section('header', 'Monitor OLT')

@section('content')
<div class="space-y-5" x-data="oltMonitor()">

    {{-- Header --}}
    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <div class="flex items-center gap-2 mb-1">
                <a href="{{ route('reseller.olt.index') }}" class="text-sm text-blue-600 hover:underline">
                    <i class="fas fa-arrow-left mr-1"></i> OLT
                </a>
            </div>
            <h1 class="text-2xl font-bold text-gray-800">{{ $olt->name }}</h1>
            <p class="text-gray-500 text-sm mt-1">
                {{ $olt->brand }} {{ $olt->model }} &mdash; <span class="font-mono">{{ $olt->host }}</span>
                &mdash; <span class="uppercase text-xs font-semibold text-gray-400">{{ $olt->connection_type }}</span>
            </p>
        </div>
        <div class="flex items-center gap-3 flex-wrap">
            <span x-show="!refreshing" class="inline-flex items-center gap-1.5 px-3 py-1.5 text-sm font-medium rounded-full"
                  :class="isConnected ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700'">
                <span class="w-2 h-2 rounded-full" :class="isConnected ? 'bg-green-500 animate-pulse' : 'bg-red-500'"></span>
                <span x-text="isConnected ? 'Terhubung' : 'Tidak Terhubung'"></span>
            </span>
            <span x-show="refreshing" class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-blue-100 text-blue-700 text-sm font-medium rounded-full">
                <i class="fas fa-spinner fa-spin text-xs"></i> Memuat...
            </span>
            <span id="olt-cache-badge"
                  class="inline-flex items-center gap-1 text-xs px-2.5 py-1.5 rounded-lg font-mono {{ $fromCache ? 'bg-green-50 text-green-700' : 'bg-blue-50 text-blue-600' }}"
                  title="{{ $fromCache ? 'Data dari cache · diambil ' . $cachedAt : 'Data langsung dari OLT' }}">
                <i class="fas {{ $fromCache ? 'fa-database' : 'fa-bolt' }} text-[10px]"></i>
                {{ $fromCache ? 'cache · ' . \Carbon\Carbon::parse($cachedAt)->format('H:i:s') : 'live' }}
            </span>
            @if($connected)
            <button @click="refresh()" :disabled="refreshing"
                    class="inline-flex items-center gap-2 px-4 py-2.5 bg-white text-gray-700 text-sm font-medium rounded-xl border border-gray-200 hover:bg-gray-50 transition-colors disabled:opacity-50">
                <i class="fas fa-rotate-right" :class="refreshing && 'animate-spin'"></i> Refresh
            </button>
            <button @click="refreshLive()" :disabled="refreshing"
                    class="inline-flex items-center gap-2 px-4 py-2.5 bg-indigo-50 text-indigo-700 text-sm font-medium rounded-xl border border-indigo-100 hover:bg-indigo-100 transition-colors disabled:opacity-50">
                <i class="fas fa-bolt" :class="refreshing && 'animate-spin'"></i> Live
            </button>
            @endif
        </div>
    </div>

    @if(!$connected)
    <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-10 text-center">
        <i class="fas fa-exclamation-triangle text-red-400 text-5xl mb-4 block"></i>
        <p class="text-gray-700 font-medium text-lg">Tidak dapat terhubung ke OLT</p>
        @if($connectError)
        <p class="text-red-500 text-sm mt-2 max-w-lg mx-auto">{{ $connectError }}</p>
        @endif
    </div>
    @else

    {{-- Stat cards --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5">
            <div class="flex items-center justify-between">
                <div><p class="text-xs text-gray-500 uppercase tracking-wide">Total ONU</p>
                <p class="text-2xl font-bold text-gray-800 mt-1" x-text="onts.length || '—'"></p>
                <p class="text-xs text-gray-400 mt-1" x-show="selectedPort" x-text="'Port ' + selectedPort"></p></div>
                <div class="w-10 h-10 bg-blue-100 rounded-xl flex items-center justify-center">
                    <i class="fas fa-network-wired text-blue-600"></i></div>
            </div>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5">
            <div class="flex items-center justify-between">
                <div><p class="text-xs text-gray-500 uppercase tracking-wide">Online</p>
                <p class="text-2xl font-bold text-green-600 mt-1" x-text="onts.filter(o=>o.status==='online').length || (onts.length ? '0' : '—')"></p></div>
                <div class="w-10 h-10 bg-green-100 rounded-xl flex items-center justify-center">
                    <i class="fas fa-circle-check text-green-600"></i></div>
            </div>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5">
            <div class="flex items-center justify-between">
                <div><p class="text-xs text-gray-500 uppercase tracking-wide">Offline</p>
                <p class="text-2xl font-bold text-red-500 mt-1" x-text="onts.filter(o=>o.status!=='online').length || (onts.length ? '0' : '—')"></p></div>
                <div class="w-10 h-10 bg-red-100 rounded-xl flex items-center justify-center">
                    <i class="fas fa-circle-xmark text-red-500"></i></div>
            </div>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5">
            <div class="flex items-center justify-between">
                <div><p class="text-xs text-gray-500 uppercase tracking-wide">Unconfig</p>
                <p class="text-2xl font-bold mt-1" :class="unconfigList.length > 0 ? 'text-purple-600' : 'text-gray-400'" x-text="unconfigList.length"></p></div>
                <div class="w-10 h-10 rounded-xl flex items-center justify-center" :class="unconfigList.length > 0 ? 'bg-purple-100' : 'bg-gray-100'">
                    <i class="fas fa-question-circle" :class="unconfigList.length > 0 ? 'text-purple-500' : 'text-gray-400'"></i>
                </div>
            </div>
        </div>
    </div>

    {{-- Port grid --}}
    @if(count($gponPorts) > 0)
    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <div class="px-5 py-3 border-b border-gray-100 flex items-center justify-between flex-wrap gap-2">
            <h3 class="font-semibold text-gray-800 text-sm">Port GPON</h3>
            <button @click="loadAllPorts()" :disabled="!!portLoading"
                    class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-lg bg-indigo-50 text-indigo-700 hover:bg-indigo-100 disabled:opacity-50 transition-colors">
                <i class="fas fa-layer-group text-[10px]"></i> Muat Semua Port
            </button>
        </div>
        <div class="p-4 grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-6 gap-2">
            @foreach($gponPorts as $gp)
            <button @click="loadPortOnts('{{ $gp['port'] }}')"
                    :disabled="portLoading === '{{ $gp['port'] }}'"
                    class="relative px-3 py-2.5 rounded-xl border text-left transition-all hover:shadow-sm"
                    :class="selectedPort === '{{ $gp['port'] }}'
                        ? 'border-blue-500 bg-blue-50 shadow-sm'
                        : 'border-gray-200 bg-white hover:border-blue-300 hover:bg-blue-50/50'">
                <p class="text-xs font-mono font-semibold text-gray-800">{{ $gp['port'] }}</p>
                <template x-if="portStats['{{ $gp['port'] }}']">
                    <p class="text-xs mt-0.5"
                       :class="portStats['{{ $gp['port'] }}'].online === portStats['{{ $gp['port'] }}'].total ? 'text-green-500' : (portStats['{{ $gp['port'] }}'].online === 0 ? 'text-red-400' : 'text-orange-400')"
                       x-text="portStats['{{ $gp['port'] }}'].online + '/' + portStats['{{ $gp['port'] }}'].total + ' online'"></p>
                </template>
                <template x-if="portLoading === '{{ $gp['port'] }}'">
                    <div class="absolute inset-0 flex items-center justify-center bg-white/70 rounded-xl">
                        <i class="fas fa-circle-notch fa-spin text-blue-400 text-sm"></i>
                    </div>
                </template>
            </button>
            @endforeach
        </div>
    </div>
    @endif

    {{-- Unconfig ONU Card --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <div class="px-5 py-4 flex items-center justify-between flex-wrap gap-3">
            <div class="flex items-center gap-2">
                <div class="w-8 h-8 bg-purple-100 rounded-lg flex items-center justify-center">
                    <i class="fas fa-question-circle text-purple-500 text-sm"></i>
                </div>
                <div>
                    <h3 class="font-semibold text-gray-800">ONU Unconfig</h3>
                    <p class="text-xs text-gray-400">ONU terdeteksi namun belum dikonfigurasi / belum di-provision</p>
                </div>
            </div>
            <div class="flex items-center gap-2">
                <span class="px-3 py-1 text-sm font-semibold rounded-full"
                      :class="unconfigList.length > 0 ? 'bg-purple-100 text-purple-700' : 'bg-gray-100 text-gray-500'"
                      x-text="unconfigList.length + ' ONU'"></span>
                <span x-show="unconfigCachedAt" class="text-[10px] px-2 py-0.5 rounded font-mono"
                      :class="unconfigFromCache ? 'bg-green-50 text-green-600' : 'bg-blue-50 text-blue-600'"
                      x-text="unconfigFromCache ? '⚡ cache' : '🔄 live'"></span>
                <button @click="refreshUnconfig()" :disabled="refreshingUnconfig"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-lg border border-purple-200 bg-purple-50 text-purple-700 hover:bg-purple-100 disabled:opacity-50 transition-colors">
                    <i class="fas fa-rotate-right text-[10px]" :class="refreshingUnconfig && 'animate-spin'"></i>
                    <span x-text="refreshingUnconfig ? 'Memuat...' : 'Refresh OLT'"></span>
                </button>
            </div>
        </div>
        <div x-show="refreshingUnconfig" class="py-8 text-center">
            <i class="fas fa-spinner fa-spin text-purple-400 text-2xl mb-2 block"></i>
            <p class="text-sm text-gray-400">Mengambil data dari OLT...</p>
        </div>
        <div x-show="!refreshingUnconfig" class="overflow-x-auto">
            <template x-if="unconfigList.length > 0">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="bg-purple-50">
                            <th class="px-5 py-3 text-left text-xs font-semibold text-purple-600 uppercase tracking-wide">#</th>
                            <th class="px-5 py-3 text-left text-xs font-semibold text-purple-600 uppercase tracking-wide">Interface</th>
                            <th class="px-5 py-3 text-left text-xs font-semibold text-purple-600 uppercase tracking-wide">Serial Number</th>
                            <th class="px-5 py-3 text-left text-xs font-semibold text-purple-600 uppercase tracking-wide">State</th>
                        </tr>
                    </thead>
                    <tbody>
                        <template x-for="(ont, idx) in unconfigList" :key="ont.port+':'+ont.id">
                            <tr class="hover:bg-purple-50/40 transition-colors">
                                <td class="px-5 py-3 text-xs text-gray-400" x-text="idx + 1"></td>
                                <td class="px-5 py-3">
                                    <div class="flex flex-col gap-0.5">
                                        <span class="font-mono text-xs font-semibold text-gray-700"
                                              x-text="ont.name || ('gpon-onu_' + ont.port + ':' + ont.id)"></span>
                                        <span class="font-mono text-xs text-gray-400" x-text="'Port: ' + ont.port + '  ID: ' + ont.id"></span>
                                    </div>
                                </td>
                                <td class="px-5 py-3">
                                    <span class="font-mono text-sm font-bold tracking-widest text-gray-800"
                                          x-text="ont.sn || '—'"></span>
                                </td>
                                <td class="px-5 py-3">
                                    <div style="display:flex;align-items:center;gap:8px;">
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium"
                                              :class="(ont.state||'unknown') === 'unknown' ? 'bg-yellow-100 text-yellow-700' : 'bg-gray-100 text-gray-600'"
                                              x-text="ont.state || 'unknown'"></span>
                                        <button @click="openRegister(ont)"
                                                style="display:inline-flex;align-items:center;gap:4px;padding:4px 10px;font-size:12px;font-weight:500;border-radius:6px;background:#7c3aed;color:#fff;border:none;cursor:pointer;">
                                            <i class="fas fa-plus" style="font-size:10px;"></i> Register
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </template>
            <template x-if="unconfigList.length === 0">
                <div class="py-10 text-center">
                    <i class="fas fa-check-circle text-green-400 text-3xl mb-2 block"></i>
                    <p class="text-sm text-gray-500">Tidak ada ONU unconfig terdeteksi</p>
                    <p class="text-xs text-gray-400 mt-1">Klik Refresh OLT untuk mengambil data terbaru</p>
                </div>
            </template>
        </div>
    </div>

    {{-- Modal Register ONU --}}
    <div x-show="registerModal" style="display:none"
         class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4 overflow-y-auto"
         @keydown.escape.window="registerModal = false">
        <div class="bg-white rounded-2xl shadow-xl w-full max-w-4xl my-8 max-h-[90vh] flex flex-col" @click.stop>
            <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100 shrink-0">
                <div>
                    <h3 class="font-semibold text-gray-800">Register ONU</h3>
                    <p class="text-xs text-gray-400 font-mono mt-0.5" x-text="'SN: ' + registerData.sn"></p>
                </div>
                <button @click="registerModal = false" class="text-gray-400 hover:text-gray-600 p-1">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <div class="px-6 py-5 overflow-y-auto flex-1">
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                {{-- ── KOLOM KIRI: Identitas ONU ─────────────────────────────── --}}
                <div class="space-y-4">
                    <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide flex items-center gap-1.5">
                        <i class="fas fa-id-card text-purple-500"></i> Identitas ONU
                    </p>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-medium text-gray-600 mb-1">Port</label>
                            <input list="gpon-port-list-reg" type="text" x-model="registerData.port"
                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-purple-500">
                            <datalist id="gpon-port-list-reg">
                                @foreach($gponPorts as $gp)
                                <option value="{{ $gp['port'] }}">
                                @endforeach
                            </datalist>
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-600 mb-1">
                                ONT ID <span class="text-red-500">*</span>
                                <button type="button" @click="detectFreeOntId(registerData.port)"
                                        :disabled="!registerData.port || detectingId"
                                        class="ml-1 text-purple-500 hover:text-purple-700 disabled:opacity-40"
                                        title="Deteksi ID kosong otomatis">
                                    <i class="fas" :class="detectingId ? 'fa-circle-notch fa-spin' : 'fa-magic'" style="font-size:10px"></i>
                                </button>
                            </label>
                            <input list="free-ont-id-list" type="text" x-model="registerData.id" required placeholder="Contoh: 1"
                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-purple-500">
                            <datalist id="free-ont-id-list">
                                <template x-for="fid in getFreeOntIds(registerData.port)" :key="fid">
                                    <option :value="fid"></option>
                                </template>
                            </datalist>
                            <p class="text-xs mt-1" x-show="portUsedIds[registerData.port] !== undefined">
                                <span class="text-gray-400">ID kosong (2 pertama): </span>
                                <span class="font-mono text-green-600" x-text="getFreeOntIds(registerData.port).join(', ') || '—'"></span>
                            </p>
                        </div>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Serial Number</label>
                        <input type="text" x-model="registerData.sn"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-purple-500">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Tipe ONU <span class="text-red-500">*</span></label>
                        <input type="text" x-model="registerData.type" placeholder="Contoh: ZTE-F601, HG8310M, ..."
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-purple-500">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Nama / Deskripsi <span class="text-red-500">*</span></label>
                        <input type="text" x-model="registerData.name" placeholder="Nama pelanggan atau lokasi" required
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-purple-500">
                    </div>

                    {{-- WAN PPPoE — opsional, hanya untuk OLT GPON --}}
                    @if($olt->device_type === 'olt')
                    <div class="border-t border-dashed border-gray-200 pt-4">
                        <label class="flex items-center gap-2 cursor-pointer mb-2">
                            <input type="checkbox" x-model="registerData.use_pppoe"
                                   class="w-4 h-4 text-purple-600 border-gray-300 rounded focus:ring-purple-500">
                            <span class="text-xs font-semibold text-purple-700 uppercase tracking-wide flex items-center gap-1.5">
                                <i class="fas fa-wifi"></i> Aktifkan WAN PPPoE
                            </span>
                        </label>
                        <p class="text-[11px] text-gray-400 mb-3">Centang agar ONU otomatis dial PPPoE setelah register.</p>
                        <div x-show="registerData.use_pppoe" x-cloak class="space-y-2">
                            <div>
                                <label class="block text-xs font-medium text-gray-600 mb-1">PPPoE Username</label>
                                <input type="text" x-model="registerData.pppoe_username" placeholder="user.pppoe"
                                       class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-purple-500">
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-gray-600 mb-1">PPPoE Password</label>
                                <input type="text" x-model="registerData.pppoe_password" placeholder="******"
                                       class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-purple-500">
                            </div>
                        </div>
                    </div>
                    @endif
                </div>

                {{-- ── KOLOM KANAN: Konfigurasi Service ──────────────────────── --}}
                <div class="space-y-3">
                    <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide flex items-center gap-1.5">
                        <i class="fas fa-cogs text-purple-500"></i> Konfigurasi Service
                    </p>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-medium text-gray-600 mb-1">Gemport <span class="text-red-500">*</span></label>
                            <input type="number" min="0" x-model="registerData.gemport" required
                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-purple-500">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-600 mb-1">Tcont <span class="text-red-500">*</span></label>
                            <input type="number" min="0" x-model="registerData.tcont" required
                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-purple-500">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-600 mb-1">Service Port <span class="text-red-500">*</span></label>
                            <input type="number" min="0" x-model="registerData.service_port" required
                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-purple-500">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-600 mb-1">Vport <span class="text-red-500">*</span></label>
                            <input type="number" min="0" x-model="registerData.vport" required
                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-purple-500">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-600 mb-1">Service <span class="text-red-500">*</span></label>
                            <input type="number" min="0" x-model="registerData.service" required
                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-purple-500">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-600 mb-1">Profile <span class="text-red-500">*</span></label>
                            <input type="text" x-model="registerData.profile" placeholder="PROFILE-1G" required
                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-purple-500">
                        </div>
                        {{-- Daftar VLAN bersama untuk combobox VLAN & User VLAN (searchable + isi manual) --}}
                        <datalist id="vlan-datalist">
                            @foreach($vlans as $vlan)
                            <option value="{{ $vlan->vlan_id }}">{{ $vlan->vlan_id }} — {{ $vlan->name }}</option>
                            @endforeach
                        </datalist>
                        <div>
                            <label class="block text-xs font-medium text-gray-600 mb-1">VLAN <span class="text-red-500">*</span></label>
                            <input list="vlan-datalist" type="text" inputmode="numeric" x-model="registerData.vlan"
                                   @input="registerData.user_vlan = registerData.vlan" required
                                   placeholder="Cari / ketik VLAN ID"
                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white focus:outline-none focus:ring-2 focus:ring-purple-500">
                            <p class="text-[11px] text-gray-400 mt-1">User VLAN otomatis ikut. Bisa diketik manual bila tidak ada di daftar.</p>
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-600 mb-1">User VLAN <span class="text-red-500">*</span></label>
                            <input list="vlan-datalist" type="text" inputmode="numeric" x-model="registerData.user_vlan"
                                   @input="registerData.vlan = registerData.user_vlan" required
                                   placeholder="Cari / ketik User VLAN ID"
                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white focus:outline-none focus:ring-2 focus:ring-purple-500">
                            <p class="text-[11px] text-gray-400 mt-1">Mengikuti VLAN. Bisa diketik manual bila tidak ada di daftar.</p>
                        </div>
                    </div>
                </div>
                </div>
                <div x-show="registerResult" class="mt-4 rounded-lg px-4 py-3 text-sm"
                     :class="registerSuccess ? 'bg-green-50 text-green-700 border border-green-200' : 'bg-red-50 text-red-700 border border-red-200'">
                    <div class="flex items-center gap-1.5 mb-1">
                        <i :class="registerSuccess ? 'fas fa-check-circle' : 'fas fa-exclamation-circle'"></i>
                        <span x-text="registerResult.split('\n\n')[0]" class="font-medium"></span>
                    </div>
                    <pre x-show="registerResult.includes('--- Output OLT ---')"
                         x-text="registerResult.split('\n\n').slice(1).join('\n\n')"
                         style="font-size:11px;white-space:pre-wrap;margin-top:6px;padding:8px;background:rgba(0,0,0,0.05);border-radius:6px;font-family:monospace;max-height:160px;overflow-y:auto;"></pre>
                </div>
            </div>
            <div class="flex items-center justify-end gap-3 px-6 py-4 border-t border-gray-100 shrink-0">
                <button @click="registerModal = false" class="px-4 py-2 text-sm text-gray-600 hover:text-gray-800">Batal</button>
                <button @click="submitRegister()"
                        :disabled="registering || !registerData.id.toString().trim() || !registerData.type.trim() || !registerData.name.trim() || !registerData.profile.trim() || registerData.gemport==='' || registerData.tcont==='' || registerData.service_port==='' || registerData.vport==='' || registerData.service==='' || registerData.vlan==='' || registerData.user_vlan===''"
                        :style="{
                            display:'inline-flex', alignItems:'center', gap:'8px',
                            padding:'8px 20px', fontSize:'14px', fontWeight:'500',
                            borderRadius:'10px', border:'none', cursor: (registering || !registerData.type.trim() || !registerData.name.trim() || !registerData.profile.trim()) ? 'not-allowed' : 'pointer',
                            background:'#7c3aed', color:'#fff',
                            opacity: (registering || !registerData.type.trim() || !registerData.name.trim() || !registerData.profile.trim()) ? 0.5 : 1
                        }">
                    <i class="fas fa-spinner fa-spin" style="font-size:12px;" x-show="registering"></i>
                    <i class="fas fa-plug" style="font-size:12px;" x-show="!registering"></i>
                    <span x-text="registering ? 'Mendaftar...' : 'Register ke OLT'"></span>
                </button>
            </div>
        </div>
    </div>

    {{-- ONU List --}}
    <div id="ont-list-section" class="bg-white rounded-xl shadow-sm border border-gray-100">
        <div class="px-5 py-4 border-b border-gray-100 flex items-center justify-between flex-wrap gap-3">
            <div class="flex items-center gap-3 flex-wrap">
                <h3 class="font-semibold text-gray-800">Daftar ONU
                    <span x-show="onts.length" class="text-gray-400 font-normal text-sm" x-text="'('+filteredOnts().length+')'"></span>
                </h3>
                <span x-show="portLoading"
                      class="inline-flex items-center gap-1.5 px-2.5 py-0.5 bg-yellow-50 text-yellow-700 text-xs font-medium rounded-full animate-pulse">
                    <i class="fas fa-circle-notch fa-spin text-[10px]"></i>
                    Memuat port <span class="font-mono" x-text="portLoading"></span>...
                </span>
                <span x-show="selectedPort && !portLoading"
                      class="inline-flex items-center gap-1.5 px-2.5 py-0.5 bg-blue-100 text-blue-700 text-xs font-medium rounded-full">
                    <i class="fas fa-plug text-[10px]"></i>
                    Port <span class="font-mono" x-text="selectedPort"></span>
                    <template x-if="loadDuration">
                        <span class="text-blue-400 font-mono text-[10px]" x-text="loadDuration+'s'"></span>
                    </template>
                    <button @click="loadPortOnts(selectedPort, true)" class="ml-1 hover:text-blue-900" title="Refresh live dari OLT">
                        <i class="fas fa-bolt text-[10px]"></i>
                    </button>
                    <button @click="selectedPort = null; portInput = ''; onts = []; loadDuration = null" class="hover:text-blue-900"><i class="fas fa-times text-[10px]"></i></button>
                </span>
                <span x-show="!selectedPort && !portLoading && !onts.length" class="text-xs text-gray-400 italic">← Pilih port di atas</span>
                <span class="text-xs text-gray-400" x-show="totalPages() > 1" x-text="'Hal. '+page+' / '+totalPages()"></span>
            </div>
            <div class="flex items-center gap-2 flex-wrap">
                <div class="flex gap-1 bg-gray-100 rounded-lg p-0.5">
                    <button @click="filter='all'; page=1" :class="filter==='all'?'bg-white shadow text-gray-800':'text-gray-500 hover:text-gray-700'"
                            class="px-3 py-1 rounded-md text-xs font-medium transition-all">Semua</button>
                    <button @click="filter='online'; page=1" :class="filter==='online'?'bg-white shadow text-green-700':'text-gray-500 hover:text-gray-700'"
                            class="px-3 py-1 rounded-md text-xs font-medium transition-all">Online</button>
                    <button @click="filter='offline'; page=1" :class="filter==='offline'?'bg-white shadow text-red-700':'text-gray-500 hover:text-gray-700'"
                            class="px-3 py-1 rounded-md text-xs font-medium transition-all">Offline</button>
                </div>
                <div class="flex items-center gap-1">
                    <select @change="const v=$event.target.value; if(v){ portInput=v; loadPortOnts(v) } else { portInput=''; selectedPort=null; onts=[]; page=1; }"
                            :value="selectedPort || ''"
                            class="px-2 py-1.5 border border-gray-200 rounded-lg text-xs focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white max-w-[130px]">
                        <option value="">-- Port --</option>
                        @foreach($gponPorts as $gp)
                        <option value="{{ $gp['port'] }}">{{ $gp['port'] }}</option>
                        @endforeach
                    </select>
                    <input type="text" x-model="portInput"
                           @keydown.enter.prevent="const v=portInput.trim(); if(v) loadPortOnts(v)"
                           placeholder="manual..." title="Ketik port manual lalu Enter"
                           class="px-2 py-1.5 border border-gray-200 rounded-lg text-xs focus:outline-none focus:ring-2 focus:ring-blue-500 w-24">
                </div>
                <input type="text" x-model="search" @input="page=1" placeholder="Cari SN / nama..."
                       class="px-3 py-1.5 border border-gray-200 rounded-lg text-xs focus:outline-none focus:ring-2 focus:ring-blue-500 w-40">
                <select x-model.number="perPage" @change="page=1"
                        class="px-2 py-1.5 border border-gray-200 rounded-lg text-xs focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                    <option value="12">12 / hal</option>
                    <option value="24" selected>24 / hal</option>
                    <option value="48">48 / hal</option>
                    <option value="96">96 / hal</option>
                    <option value="99999">Semua</option>
                </select>
                <div class="flex gap-1 bg-gray-100 rounded-lg p-0.5">
                    <button @click="view='card'; page=1" :class="view==='card'?'bg-white shadow':''" class="px-2 py-1 rounded-md transition-all" title="Grid">
                        <i class="fas fa-th-large text-xs text-gray-500"></i>
                    </button>
                    <button @click="view='table'; page=1" :class="view==='table'?'bg-white shadow':''" class="px-2 py-1 rounded-md transition-all" title="Tabel">
                        <i class="fas fa-list text-xs text-gray-500"></i>
                    </button>
                    <button @click="view='bycard'; selectedSlot=null; page=1" :class="view==='bycard'?'bg-white shadow':''" class="px-2 py-1 rounded-md transition-all" title="Per Card">
                        <i class="fas fa-layer-group text-xs text-gray-500"></i>
                    </button>
                </div>
            </div>
        </div>

        <script>
        window._onts = [];
        window._customers = @json($customersJs);
        </script>

        {{-- Loading skeleton --}}
        <div x-show="portLoading" class="p-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-3">
            <template x-for="i in 8" :key="i">
                <div class="rounded-xl border border-gray-100 bg-gray-50 p-3 animate-pulse">
                    <div class="h-3 bg-gray-200 rounded w-3/4 mb-2"></div>
                    <div class="h-2 bg-gray-200 rounded w-1/2 mb-3"></div>
                    <div class="h-2 bg-gray-200 rounded w-full mb-1"></div>
                    <div class="h-2 bg-gray-200 rounded w-2/3"></div>
                </div>
            </template>
        </div>

        <div x-show="!portLoading && !selectedPort && !onts.length" class="py-16 text-center text-gray-400">
            <i class="fas fa-plug text-4xl mb-3 block opacity-30"></i>
            <p class="text-sm font-medium">Pilih port dari dropdown di atas</p>
            <p class="text-xs mt-1 opacity-70">Data ONU akan dimuat secara otomatis</p>
        </div>

        {{-- CARD VIEW --}}
        <div x-show="!portLoading && view==='card'" class="p-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-3">
            <template x-for="ont in pagedOnts()" :key="ont.port+':'+ont.id">
                <div @click="openDetail(ont)"
                     class="rounded-xl border cursor-pointer transition-all hover:shadow-md"
                     :class="ont.status==='online' ? 'border-green-200 bg-green-50 hover:border-green-300' : 'border-red-100 bg-red-50 hover:border-red-200'">
                    <div class="px-4 pt-3 pb-2 flex items-center justify-between">
                        <div class="flex items-center gap-2">
                            <span class="w-2.5 h-2.5 rounded-full flex-shrink-0"
                                  :class="ont.status==='online' ? 'bg-green-500 animate-pulse' : 'bg-red-400'"></span>
                            <span class="text-xs font-semibold uppercase"
                                  :class="ont.status==='online' ? 'text-green-700' : 'text-red-600'"
                                  x-text="phaseLabel(ont.phase)"></span>
                        </div>
                        <span class="text-xs font-mono bg-white px-2 py-0.5 rounded-lg border border-gray-200 text-gray-500"
                              x-text="ont.port+' / '+ont.id"></span>
                    </div>
                    <div class="px-4 pb-2">
                        <p class="text-xs text-gray-400 uppercase tracking-wide">Serial Number</p>
                        <p class="text-sm font-mono font-semibold text-gray-800 truncate" x-text="ont.sn || ont.name || '-'"></p>
                        <p class="text-xs text-gray-400 mt-0.5" x-text="ont.type || 'ONU'"></p>
                    </div>
                    <div class="px-4 pb-2">
                        <template x-if="getCustomer(ont)">
                            <div class="bg-white rounded-lg px-3 py-2 border border-gray-200 flex items-center gap-2">
                                <i class="fas fa-user text-blue-400 text-xs"></i>
                                <div class="overflow-hidden">
                                    <p class="text-xs font-medium text-blue-700 truncate" x-text="getCustomer(ont).name"></p>
                                    <p class="text-xs text-gray-400" x-text="getCustomer(ont).package"></p>
                                </div>
                            </div>
                        </template>
                        <template x-if="!getCustomer(ont)">
                            <div class="bg-white rounded-lg px-3 py-1.5 border border-dashed border-gray-200">
                                <p class="text-xs text-gray-400 italic">Belum terdaftar</p>
                            </div>
                        </template>
                    </div>
                    <div class="px-4 pb-3 pt-1 border-t mt-1" :class="ont.status==='online'?'border-green-200':'border-red-100'">
                        <div class="flex items-center justify-between mb-1">
                            <span class="text-xs text-gray-400">Rx Power (ONU)</span>
                            <span class="text-xs font-mono font-semibold" :class="signalColor(ont.rx_power)"
                                  x-text="ont.rx_power !== null ? ont.rx_power+' dBm' : '—'"></span>
                        </div>
                        <template x-if="ont.rx_power !== null">
                            <div class="w-full bg-gray-200 rounded-full h-1.5">
                                <div class="h-1.5 rounded-full transition-all" :class="signalBarColor(ont.rx_power)"
                                     :style="'width:'+signalPct(ont.rx_power)+'%'"></div>
                            </div>
                        </template>
                    </div>
                </div>
            </template>
            <template x-if="filteredOnts().length === 0">
                <div class="col-span-4 py-10 text-center text-gray-400 text-sm">Tidak ada ONU ditemukan</div>
            </template>
        </div>
        <div x-show="view==='card' && totalPages() > 1" class="px-4 pb-4">
            <template x-if="totalPages() > 1">
                <div x-html="paginationHtml()" @click="handlePageClick($event)"></div>
            </template>
        </div>

        {{-- TABLE VIEW --}}
        <div x-show="!portLoading && view==='table'" class="overflow-x-auto">
            <table class="w-full">
                <thead>
                    <tr class="border-b border-gray-100 bg-gray-50">
                        <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Port / ID</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">SN / Name</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Tipe</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Status</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Pelanggan</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Rx</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                    <template x-for="ont in pagedOnts()" :key="ont.port+':'+ont.id">
                        <tr @click="openDetail(ont)" class="hover:bg-gray-50 cursor-pointer">
                            <td class="px-4 py-3 text-sm font-mono text-gray-600">
                                <span x-text="ont.port"></span><span class="text-gray-300"> / </span><span x-text="ont.id"></span>
                            </td>
                            <td class="px-4 py-3 text-sm font-mono text-gray-800" x-text="ont.sn || ont.name || '-'"></td>
                            <td class="px-4 py-3 text-sm text-gray-500" x-text="ont.type || '-'"></td>
                            <td class="px-4 py-3">
                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs font-medium"
                                      :class="ont.status==='online'?'bg-green-100 text-green-700':'bg-red-100 text-red-600'">
                                    <span class="w-1.5 h-1.5 rounded-full"
                                          :class="ont.status==='online'?'bg-green-500 animate-pulse':'bg-red-400'"></span>
                                    <span x-text="phaseLabel(ont.phase)"></span>
                                </span>
                            </td>
                            <td class="px-4 py-3 text-sm">
                                <template x-if="getCustomer(ont)">
                                    <span class="text-blue-600" x-text="getCustomer(ont).name"></span>
                                </template>
                                <template x-if="!getCustomer(ont)">
                                    <span class="text-gray-300 italic text-xs">—</span>
                                </template>
                            </td>
                            <td class="px-4 py-3 text-xs font-mono" :class="signalColor(ont.rx_power)"
                                x-text="ont.rx_power !== null && ont.rx_power !== undefined ? ont.rx_power+' dBm' : '—'"></td>
                        </tr>
                    </template>
                </tbody>
            </table>
        </div>
        <div x-show="view==='table' && totalPages() > 1" class="px-4 py-3 border-t border-gray-100">
            <template x-if="totalPages() > 1">
                <div x-html="paginationHtml()" @click="handlePageClick($event)"></div>
            </template>
        </div>

        {{-- BY CARD VIEW --}}
        <div x-show="!portLoading && view==='bycard'">
            @php $gponCards = array_values(array_filter($cards, fn($c) => preg_match('/^(GT|ET|HU)/i', $c['type']))); @endphp
            @if(count($gponCards) > 0)
                @foreach($gponCards as $card)
                @php $slot = $card['slot']; $isOk = $card['status'] === 'INSERVICE'; @endphp
                <div class="border-b border-gray-100 last:border-0">
                    <button @click="toggleSlot({{ $slot }})"
                            class="w-full px-5 py-3 flex items-center justify-between hover:bg-gray-50 transition-colors">
                        <div class="flex items-center gap-3">
                            <span class="w-2.5 h-2.5 rounded-full {{ $isOk ? 'bg-green-500' : 'bg-red-400' }}"></span>
                            <span class="font-semibold text-sm text-gray-800">Slot {{ $slot }} — {{ $card['type'] }}</span>
                            @if($card['ports'] > 0)
                            <span class="text-xs text-gray-400">{{ $card['ports'] }} port</span>
                            @endif
                        </div>
                        <div class="flex items-center gap-2">
                            <span class="text-xs text-gray-400" x-text="ontsForSlot({{ $slot }}).length + ' ONU'"></span>
                            <i class="fas fa-chevron-down text-xs text-gray-400 transition-transform"
                               :class="openSlots.includes({{ $slot }}) ? 'rotate-180' : ''"></i>
                        </div>
                    </button>
                    <div x-show="openSlots.includes({{ $slot }})" x-transition
                         class="px-4 pb-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-3">
                        <template x-for="ont in ontsForSlot({{ $slot }})" :key="ont.port+':'+ont.id">
                            <div @click="openDetail(ont)"
                                 class="rounded-xl border cursor-pointer transition-all hover:shadow-md"
                                 :class="ont.status==='online' ? 'border-green-200 bg-green-50' : 'border-red-100 bg-red-50'">
                                <div class="px-3 pt-3 pb-2 flex items-center justify-between">
                                    <div class="flex items-center gap-2">
                                        <span class="w-2 h-2 rounded-full"
                                              :class="ont.status==='online' ? 'bg-green-500 animate-pulse' : 'bg-red-400'"></span>
                                        <span class="text-xs font-semibold"
                                              :class="ont.status==='online' ? 'text-green-700' : 'text-red-600'"
                                              x-text="phaseLabel(ont.phase)"></span>
                                    </div>
                                    <span class="text-xs font-mono text-gray-400" x-text="ont.port+':'+ont.id"></span>
                                </div>
                                <div class="px-3 pb-2">
                                    <p class="text-xs font-mono font-semibold text-gray-800 truncate" x-text="ont.sn || ont.name || '-'"></p>
                                    <p class="text-xs text-gray-400" x-text="ont.type || 'ONU'"></p>
                                </div>
                                <template x-if="getCustomer(ont)">
                                    <div class="mx-3 mb-2 bg-white rounded-lg px-2 py-1 border border-gray-200 flex items-center gap-1.5">
                                        <i class="fas fa-user text-blue-400 text-xs"></i>
                                        <span class="text-xs font-medium text-blue-700 truncate" x-text="getCustomer(ont).name"></span>
                                    </div>
                                </template>
                                <div class="px-3 pb-3 flex items-center justify-between border-t mt-1"
                                     :class="ont.status==='online'?'border-green-200':'border-red-100'">
                                    <span class="text-xs text-gray-400 pt-1">Rx</span>
                                    <span class="text-xs font-mono font-semibold pt-1" :class="signalColor(ont.rx_power)"
                                          x-text="ont.rx_power !== null ? ont.rx_power+' dBm' : '—'"></span>
                                </div>
                            </div>
                        </template>
                        <template x-if="ontsForSlot({{ $slot }}).length === 0">
                            <div class="col-span-4 py-6 text-center text-xs text-gray-400">Tidak ada ONU di slot ini</div>
                        </template>
                    </div>
                </div>
                @endforeach
            @else
            <div class="p-8 text-center text-sm text-gray-400">Tidak ada data board card GPON</div>
            @endif
        </div>
    </div>

    {{-- Detail Modal --}}
    <div x-show="modalOpen" x-transition.opacity style="display:none" class="fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4" @click.self="modalOpen=false">
        <div class="bg-white rounded-2xl shadow-2xl w-full max-w-lg" @click.stop>
            <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100">
                <div>
                    <h3 class="font-bold text-gray-800" x-text="'ONU '+selected?.port+' / '+selected?.id"></h3>
                    <p class="text-xs text-gray-400 mt-0.5" x-text="selected?.name"></p>
                </div>
                <button @click="modalOpen=false" class="text-gray-400 hover:text-gray-600 p-1">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <div class="p-6 space-y-4">
                <div class="flex items-center gap-3 p-3 rounded-xl"
                     :class="selected?.status==='online'?'bg-green-50 border border-green-200':'bg-red-50 border border-red-200'">
                    <span class="w-3 h-3 rounded-full flex-shrink-0"
                          :class="selected?.status==='online'?'bg-green-500 animate-pulse':'bg-red-400'"></span>
                    <div>
                        <p class="text-sm font-semibold" :class="selected?.status==='online'?'text-green-700':'text-red-600'"
                           x-text="phaseLabel(selected?.phase)"></p>
                        <p class="text-xs text-gray-400" x-text="'Phase: '+(selected?.phase||'-')"></p>
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div class="bg-gray-50 rounded-xl p-3">
                        <p class="text-xs text-gray-400 uppercase tracking-wide mb-1">Serial Number</p>
                        <p class="text-sm font-mono font-semibold text-gray-800 break-all" x-text="selected?.sn || selected?.name || '-'"></p>
                    </div>
                    <div class="bg-gray-50 rounded-xl p-3">
                        <p class="text-xs text-gray-400 uppercase tracking-wide mb-1">Tipe ONU</p>
                        <p class="text-sm font-semibold text-gray-800" x-text="selected?.type || '-'"></p>
                    </div>
                    <div class="bg-gray-50 rounded-xl p-3">
                        <p class="text-xs text-gray-400 uppercase tracking-wide mb-1">Port / ONT ID</p>
                        <p class="text-sm font-mono font-semibold text-gray-800">
                            <span x-text="selected?.port"></span><span class="text-gray-400"> : </span><span x-text="selected?.id"></span>
                        </p>
                    </div>
                    <div class="bg-gray-50 rounded-xl p-3">
                        <p class="text-xs text-gray-400 uppercase tracking-wide mb-1">Auth Mode</p>
                        <p class="text-sm font-semibold text-gray-800" x-text="authLabel(selected?.auth_mode)"></p>
                    </div>
                </div>
                <div class="bg-gray-50 rounded-xl p-4 space-y-3">
                    <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide">Sinyal Optik</p>
                    <div class="grid grid-cols-3 gap-3 text-center">
                        <div>
                            <p class="text-xs text-gray-400 mb-1">ONU Rx</p>
                            <p class="text-lg font-mono font-bold" :class="signalColor(selected?.rx_power)"
                               x-text="selected?.rx_power !== null && selected?.rx_power !== undefined ? selected.rx_power+' dBm' : '—'"></p>
                        </div>
                        <div>
                            <p class="text-xs text-gray-400 mb-1">ONU Tx</p>
                            <p class="text-lg font-mono font-bold text-blue-600"
                               x-text="selected?.tx_power !== null && selected?.tx_power !== undefined ? selected.tx_power+' dBm' : '—'"></p>
                        </div>
                        <div>
                            <p class="text-xs text-gray-400 mb-1">OLT Rx</p>
                            <p class="text-lg font-mono font-bold" :class="signalColor(selected?.olt_rx)"
                               x-text="selected?.olt_rx !== null && selected?.olt_rx !== undefined ? selected.olt_rx+' dBm' : '—'"></p>
                        </div>
                    </div>
                    <template x-if="selected?.rx_power !== null && selected?.rx_power !== undefined">
                        <div>
                            <div class="flex justify-between text-xs text-gray-400 mb-1">
                                <span>-40 dBm</span><span>Batas -27</span><span>Batas -8</span>
                            </div>
                            <div class="w-full bg-gray-200 rounded-full h-2 relative">
                                <div class="absolute left-0 top-0 h-2 rounded-full transition-all"
                                     :class="signalBarColor(selected?.rx_power)"
                                     :style="'width:'+signalPct(selected?.rx_power)+'%'"></div>
                                <div class="absolute top-0 h-2 border-l-2 border-orange-400" style="left:40.6%"></div>
                                <div class="absolute top-0 h-2 border-l-2 border-red-500" style="left:20.3%"></div>
                            </div>
                            <div class="mt-1 text-xs text-center" :class="signalColor(selected?.rx_power)"
                                 x-text="signalDesc(selected?.rx_power)"></div>
                        </div>
                    </template>
                </div>
                <template x-if="selected?.description">
                    <div class="bg-gray-50 rounded-xl p-3">
                        <p class="text-xs text-gray-400 uppercase tracking-wide mb-1">Deskripsi</p>
                        <p class="text-sm text-gray-700" x-text="selected.description"></p>
                    </div>
                </template>
                <template x-if="getCustomer(selected)">
                    <div class="bg-blue-50 rounded-xl p-4 border border-blue-100">
                        <p class="text-xs text-blue-400 uppercase tracking-wide mb-2">Pelanggan Terdaftar</p>
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm font-semibold text-blue-800" x-text="getCustomer(selected).name"></p>
                                <p class="text-xs text-blue-500" x-text="getCustomer(selected).package"></p>
                            </div>
                            <a :href="'/reseller/pelanggan/'+getCustomer(selected).id"
                               class="text-xs text-blue-600 hover:text-blue-800 border border-blue-300 px-3 py-1.5 rounded-lg hover:bg-blue-100 transition-colors">
                                Lihat <i class="fas fa-arrow-right ml-1"></i>
                            </a>
                        </div>
                    </div>
                </template>
                @if($olt->connection_type === 'telnet')
                <div>
                    <div class="flex gap-2">
                        <button @click="loadDetail()" :disabled="detailLoading"
                                class="flex-1 py-2 text-xs text-gray-500 border border-dashed border-gray-300 rounded-xl hover:bg-gray-50 transition-colors disabled:opacity-50">
                            <i class="fas fa-database mr-1" :class="detailLoading && 'animate-pulse'"></i>
                            <span x-text="detailLoading ? 'Memuat...' : 'Muat Detail'"></span>
                        </button>
                        <button @click="loadDetail(true)" :disabled="detailLoading"
                                class="px-3 py-2 text-xs text-indigo-600 border border-indigo-200 rounded-xl hover:bg-indigo-50 transition-colors disabled:opacity-50"
                                title="Ambil data terbaru langsung dari perangkat">
                            <i class="fas fa-bolt" :class="detailLoading && 'animate-spin'"></i>
                        </button>
                    </div>
                    <template x-if="rawDetail">
                        <div class="mt-2 bg-gray-900 rounded-xl p-4 overflow-auto max-h-48">
                            <pre class="text-xs text-green-400 font-mono whitespace-pre-wrap" x-text="rawDetail"></pre>
                        </div>
                    </template>
                </div>
                @endif
            </div>
        </div>
    </div>

    @endif {{-- end connected --}}

    <script>window._gponPorts = @json(collect($gponPorts)->pluck('port'));</script>

</div>
@endsection

@push('scripts')
<script>
function oltMonitor() {
    return {
        filter: 'all',
        filterPort: '',
        gponPorts: window._gponPorts || [],
        search: '',
        view: 'table',
        page: 1,
        perPage: 24,
        modalOpen: false,
        selected: null,
        refreshing: false,
        refreshingUnconfig: false,
        unconfigList: [],
        unconfigFromCache: false,
        unconfigCachedAt: null,
        detailLoading: false,
        rawDetail: null,
        detailCached: false,
        loadingRx: {},
        isConnected: {{ $connected ? 'true' : 'false' }},
        selectedSlot: null,
        openSlots: [],
        selectedPort: null,
        portInput: '',
        portUsedIds: {},
        portLoading: null,
        loadDuration: null,
        portStats: {},
        registerModal: false,
        registering: false,
        registerResult: '',
        registerSuccess: false,
        registerData: { port: '', id: '', sn: '', type: '', name: '', gemport: 1, tcont: 1, service_port: 1, vport: 1, service: 1, vlan: '', user_vlan: '', profile: '', use_pppoe: false, pppoe_username: '', pppoe_password: '' },
        detectingId: false,

        onts: window._onts || [],
        customers: window._customers || [],

        async init() {
            await this.loadUnconfigOnts();
        },

        filteredOnts() {
            const cmpPort = (a, b) => {
                const pa = (a.port||'0').split('/').map(Number);
                const pb = (b.port||'0').split('/').map(Number);
                for (let i = 0; i < Math.max(pa.length, pb.length); i++) {
                    if ((pa[i]||0) !== (pb[i]||0)) return (pa[i]||0) - (pb[i]||0);
                }
                return Number(b.id||0) - Number(a.id||0);
            };
            return this.onts.filter(o => {
                if (this.filter === 'online'  && o.status !== 'online')  return false;
                if (this.filter === 'offline' && o.status !== 'offline') return false;
                if (this.selectedSlot !== null) {
                    const slot = parseInt((o.port||'0').split('/')[0]);
                    if (slot !== this.selectedSlot) return false;
                }
                if (this.search) {
                    const q = this.search.toLowerCase();
                    return (o.sn||'').toLowerCase().includes(q)
                        || (o.name||'').toLowerCase().includes(q)
                        || (o.port||'').toLowerCase().includes(q)
                        || String(o.id||'').includes(q);
                }
                return true;
            }).sort(cmpPort);
        },

        ontsForSlot(slot) {
            return this.onts.filter(o => {
                const s = parseInt((o.port||'0').split('/')[0]);
                if (s !== slot) return false;
                if (this.filter === 'online'  && o.status !== 'online')  return false;
                if (this.filter === 'offline' && o.status !== 'offline') return false;
                if (this.search) {
                    const q = this.search.toLowerCase();
                    return (o.sn||'').toLowerCase().includes(q) || (o.name||'').toLowerCase().includes(q) || String(o.id||'').includes(q);
                }
                return true;
            });
        },

        pagedOnts() {
            const all = this.filteredOnts();
            if (this.perPage >= 99999) return all;
            const start = (this.page - 1) * this.perPage;
            return all.slice(start, start + this.perPage);
        },

        totalPages() {
            if (this.perPage >= 99999) return 1;
            return Math.max(1, Math.ceil(this.filteredOnts().length / this.perPage));
        },

        paginationHtml() {
            const total = this.totalPages(), cur = this.page;
            let html = '<div class="flex items-center justify-center gap-1 flex-wrap">';
            html += `<button data-pg="${cur-1}" ${cur===1?'disabled':''} class="px-3 py-1.5 text-xs rounded-lg border ${cur===1?'border-gray-100 text-gray-300 cursor-not-allowed':'border-gray-200 text-gray-600 hover:bg-gray-50'}"><i class="fas fa-chevron-left text-[10px]"></i></button>`;
            const pages = [];
            for (let i = 1; i <= total; i++) {
                if (i === 1 || i === total || (i >= cur - 2 && i <= cur + 2)) pages.push(i);
                else if (pages[pages.length - 1] !== '…') pages.push('…');
            }
            pages.forEach(p => {
                if (p === '…') html += `<span class="px-2 py-1.5 text-xs text-gray-400">…</span>`;
                else html += `<button data-pg="${p}" class="px-3 py-1.5 text-xs rounded-lg border ${p===cur?'bg-blue-600 border-blue-600 text-white font-semibold':'border-gray-200 text-gray-600 hover:bg-gray-50'}">${p}</button>`;
            });
            html += `<button data-pg="${cur+1}" ${cur===total?'disabled':''} class="px-3 py-1.5 text-xs rounded-lg border ${cur===total?'border-gray-100 text-gray-300 cursor-not-allowed':'border-gray-200 text-gray-600 hover:bg-gray-50'}"><i class="fas fa-chevron-right text-[10px]"></i></button>`;
            html += '</div>';
            return html;
        },

        handlePageClick(e) {
            const btn = e.target.closest('[data-pg]');
            if (!btn || btn.disabled) return;
            const pg = parseInt(btn.dataset.pg);
            if (isNaN(pg) || pg < 1 || pg > this.totalPages()) return;
            this.page = pg;
            window.scrollTo({ top: 0, behavior: 'smooth' });
        },

        async loadPortOnts(port, forceRefresh = false) {
            if (this.portLoading) return;
            this.portLoading = port; this.loadDuration = null;
            this.filter = 'all'; this.search = ''; this.page = 1;
            const t0 = performance.now();
            try {
                let url = '{{ route('olt.port-onts', $olt) }}?port=' + encodeURIComponent(port);
                if (forceRefresh) url += '&refresh=1';
                const data = await this.fetchJson(url);
                if (data.success) {
                    this.onts = data.onts;
                    this.selectedPort = port; this.portInput = port;
                    this.portUsedIds = { ...this.portUsedIds, [port]: data.onts.map(o => parseInt(o.id)).filter(n => !isNaN(n)) };
                    this.loadDuration = ((performance.now() - t0) / 1000).toFixed(1);
                    this.portStats = { ...this.portStats, [port]: { total: data.onts.length, online: data.onts.filter(o => o.status==='online').length, cached: data.cached ?? false } };
                    this.$nextTick(() => { const el = document.getElementById('ont-list-section'); if (el) el.scrollIntoView({ behavior: 'smooth', block: 'start' }); });
                } else {
                    alert('Gagal memuat ONT: ' + (data.message || 'error'));
                }
            } catch(e) { alert('Error: ' + e.message); }
            finally { this.portLoading = null; }
        },

        async loadAllPorts() {
            const ports = @json(collect($gponPorts)->pluck('port'));
            if (!ports.length) { alert('Tidak ada port yang terbaca.'); return; }
            this.portLoading = 'all'; this.selectedPort = null; this.onts = [];
            this.filter = 'all'; this.search = ''; this.page = 1; this.loadDuration = null;
            const t0 = performance.now();
            let allOnts = [];
            for (const port of ports) {
                this.portLoading = port;
                try {
                    const data = await this.fetchJson('{{ route('olt.port-onts', $olt) }}?port=' + encodeURIComponent(port));
                    if (data.success && data.onts.length) {
                        allOnts = allOnts.concat(data.onts);
                        this.portStats = { ...this.portStats, [port]: { total: data.onts.length, online: data.onts.filter(o => o.status==='online').length, cached: data.cached ?? false } };
                    }
                } catch(e) { /* continue */ }
            }
            this.onts = allOnts; this.selectedPort = '__all__';
            this.loadDuration = ((performance.now() - t0) / 1000).toFixed(1);
            this.portLoading = null;
            this.$nextTick(() => { const el = document.getElementById('ont-list-section'); if (el) el.scrollIntoView({ behavior: 'smooth', block: 'start' }); });
        },

        toggleSlot(slot) {
            const idx = this.openSlots.indexOf(slot);
            if (idx >= 0) this.openSlots.splice(idx, 1);
            else this.openSlots.push(slot);
        },

        getCustomer(ont) {
            if (!ont) return null;
            return this.customers.find(c =>
                (c.olt_sn && c.olt_sn === ont.sn) ||
                (c.olt_ont_id && c.olt_ont_id == ont.id && c.olt_port === ont.port)
            ) || null;
        },

        async loadDetail(forceRefresh = false) {
            if (!this.selected || this.detailLoading) return;
            this.detailLoading = true; this.rawDetail = null;
            try {
                const body = { port: this.selected.port, ont_id: this.selected.id };
                if (forceRefresh) body.refresh = 1;
                const data = await this.fetchJson('{{ route('olt.ont-detail', $olt) }}', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': window.csrfToken },
                    body: JSON.stringify(body),
                });
                if (data.success && data.detail?.raw) {
                    this.rawDetail = data.detail.raw;
                    if (data.detail.rx_power !== null) this.selected.rx_power = data.detail.rx_power;
                    if (data.detail.tx_power !== null) this.selected.tx_power = data.detail.tx_power;
                } else {
                    this.rawDetail = data.message || 'Tidak ada data';
                }
            } catch(e) { this.rawDetail = 'Error: '+e.message; }
            finally { this.detailLoading = false; }
        },

        openDetail(ont) { this.selected = ont; this.rawDetail = null; this.modalOpen = true; },

        async loadUnconfigOnts(forceRefresh = false) {
            if (this.refreshingUnconfig) return;
            this.refreshingUnconfig = true;
            try {
                const url = '{{ route('olt.unconfig-onts', $olt) }}' + (forceRefresh ? '?refresh=1' : '');
                const data = await this.fetchJson(url);
                if (data.success !== false) {
                    this.unconfigList = data.onts && data.onts.length > 0 ? data.onts : [];
                    this.unconfigFromCache = data.cached ?? false;
                    this.unconfigCachedAt  = data.cached_at ?? null;
                }
            } catch(e) { console.error('loadUnconfigOnts:', e.message); }
            finally { this.refreshingUnconfig = false; }
        },

        async refresh() { location.reload(); },

        async refreshLive() {
            if (this.selectedPort) { await this.loadPortOnts(this.selectedPort, true); return; }
            location.reload();
        },

        async fetchJson(url, options = {}) {
            const res = await fetch(url, options);
            const text = await res.text();
            try { return JSON.parse(text); }
            catch(e) { throw new Error('HTTP ' + res.status + ': server tidak merespons JSON'); }
        },

        updateCacheBadge(cached, cachedAt) {
            const badge = document.getElementById('olt-cache-badge');
            if (!badge) return;
            if (cached) {
                badge.className = 'inline-flex items-center gap-1 text-xs px-2.5 py-1.5 rounded-lg font-mono bg-green-50 text-green-700';
                badge.title = 'Data dari cache · ' + cachedAt;
                badge.innerHTML = '<i class="fas fa-database text-[10px]"></i> cache · ' + cachedAt.slice(11, 19);
            } else {
                badge.className = 'inline-flex items-center gap-1 text-xs px-2.5 py-1.5 rounded-lg font-mono bg-blue-50 text-blue-600';
                badge.title = 'Data langsung dari OLT';
                badge.innerHTML = '<i class="fas fa-bolt text-[10px]"></i> live';
            }
        },

        phaseLabel(phase) {
            const map = { working:'Working',los:'LOS',logging:'Logging',syncMib:'Sync MIB',dyingGasp:'Dying Gasp',authFailed:'Auth Failed',offline:'Offline',unknown:'Unknown' };
            return map[phase] || (phase ? phase.charAt(0).toUpperCase()+phase.slice(1) : 'Unknown');
        },

        authLabel(mode) {
            const map = ['Unknown','SN','Password','SN+PWD','Reg ID','Reg+802.1x','Reg+Mutual','Hex PWD','SN+HexPWD','LOID','LOID+PWD'];
            return map[mode] || 'Unknown';
        },

        signalColor(dbm) {
            if (dbm === null || dbm === undefined) return 'text-gray-300';
            if (dbm >= -20) return 'text-green-600 font-semibold';
            if (dbm >= -25) return 'text-green-500';
            if (dbm >= -27) return 'text-orange-500 font-semibold';
            return 'text-red-600 font-bold';
        },

        signalBarColor(dbm) {
            if (dbm === null || dbm === undefined) return 'bg-gray-300';
            if (dbm >= -20) return 'bg-green-500';
            if (dbm >= -25) return 'bg-green-400';
            if (dbm >= -27) return 'bg-orange-400';
            return 'bg-red-500';
        },

        signalPct(dbm) {
            if (dbm === null || dbm === undefined) return 0;
            return Math.max(0, Math.min(100, ((dbm + 40) / 32) * 100));
        },

        signalDesc(dbm) {
            if (dbm === null || dbm === undefined) return '';
            if (dbm >= -20) return 'Sinyal Sangat Baik';
            if (dbm >= -25) return 'Sinyal Baik';
            if (dbm >= -27) return 'Sinyal Lemah - perlu perhatian';
            return 'Sinyal Kritis - risiko putus';
        },

        async refreshUnconfig() {
            await this.loadUnconfigOnts(true);
        },

        getFreeOntIds(port, limit = 2) {
            if (!port || this.portUsedIds[port] === undefined) return [];
            const used = this.portUsedIds[port];
            const free = [];
            // Berhenti begitu sudah menemukan `limit` ID kosong pertama (default 2)
            // supaya saran tampil cepat tanpa men-scan seluruh 1..128.
            for (let i = 1; i <= 128 && free.length < limit; i++) {
                if (!used.includes(i)) free.push(i);
            }
            return free;
        },

        async detectFreeOntId(port) {
            if (!port || this.detectingId) return;
            if (this.portUsedIds[port] !== undefined) {
                const free = this.getFreeOntIds(port);
                if (free.length) this.registerData.id = String(free[0]);
                return;
            }
            this.detectingId = true;
            try {
                const url  = '{{ route('olt.port-onts', $olt) }}?port=' + encodeURIComponent(port);
                const data = await this.fetchJson(url);
                if (data.success) {
                    const usedIds = data.onts.map(o => parseInt(o.id)).filter(n => !isNaN(n));
                    this.portUsedIds = { ...this.portUsedIds, [port]: usedIds };
                    const free = this.getFreeOntIds(port);
                    if (free.length) this.registerData.id = String(free[0]);
                }
            } catch(e) {}
            this.detectingId = false;
        },

        openRegister(ont) {
            const firstFree = this.getFreeOntIds(ont.port)[0] ?? '';
            this.registerData   = { port: ont.port, id: String(firstFree), sn: ont.sn, type: '', name: '', gemport: 1, tcont: 1, service_port: 1, vport: 1, service: 1, vlan: '', user_vlan: '', profile: '', use_pppoe: false, pppoe_username: '', pppoe_password: '' };
            this.registerResult = '';
            this.registerSuccess = false;
            this.registerModal  = true;
            // Prefetch ID kosong di latar belakang begitu modal dibuka — selesai
            // memuat sambil user mengisi field lain, jadi tidak menunggu saat sampai ke ONT ID.
            this.detectFreeOntId(ont.port);
        },

        async submitRegister() {
            if (this.registering || !this.registerData.type.trim()) return;
            this.registering    = true;
            this.registerResult = '';
            // Kalau checkbox WAN PPPoE tidak dicentang, kirim kredensial kosong agar backend skip dial PPPoE.
            const payload = { ...this.registerData };
            if (!payload.use_pppoe) { payload.pppoe_username = ''; payload.pppoe_password = ''; }
            try {
                const res  = await fetch('{{ route('olt.register-ont', $olt) }}', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
                    body: JSON.stringify(payload),
                });
                const data = await res.json();
                this.registerSuccess = data.success;
                this.registerResult  = (data.message || (data.success ? 'ONU berhasil didaftarkan.' : 'Gagal mendaftarkan ONU.'))
                                     + (data.output ? '\n\n--- Output OLT ---\n' + data.output : '');
                if (data.success) {
                    this.unconfigList = this.unconfigList.filter(
                        o => !(o.port === this.registerData.port && o.id == this.registerData.id)
                    );
                    setTimeout(() => { this.registerModal = false; }, 3000);
                }
            } catch(e) {
                this.registerSuccess = false;
                this.registerResult  = 'Error: ' + e.message;
            } finally {
                this.registering = false;
            }
        },
    }
}
</script>
@endpush
