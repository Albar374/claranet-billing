@extends('layouts.reseller-portal')
@section('title', 'OLT')
@section('header', 'Perangkat OLT')

@section('content')
@php
$emptyForm = ['id'=>'','name'=>'','device_type'=>'olt','brand'=>'','model'=>'','host'=>'','connection_type'=>'telnet','port'=>23,'username'=>'admin','password'=>'','enable_password'=>'','snmp_port'=>161,'snmp_version'=>'v2c','snmp_community'=>'public','zone_id'=>'','description'=>'','is_active'=>true];
@endphp
<div class="space-y-5" x-data="oltManager()">

    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Perangkat OLT</h1>
            <p class="text-gray-500 text-sm mt-1">OLT milik {{ $r->name }}.</p>
        </div>
        <button type="button" @click="openAdd()"
                class="inline-flex items-center gap-2 px-4 py-2 bg-indigo-600 text-white text-sm font-medium rounded-xl hover:bg-indigo-700">
            <i class="fas fa-plus"></i> Tambah OLT
        </button>
    </div>

    @if(session('success'))
    <div class="bg-green-50 border border-green-200 text-green-700 px-4 py-3 rounded-xl text-sm">{{ session('success') }}</div>
    @endif
    @if(session('error'))
    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-sm">{{ session('error') }}</div>
    @endif

    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 text-gray-500 text-xs uppercase tracking-wide">
                <tr>
                    <th class="px-4 py-3 text-left">Nama</th>
                    <th class="px-4 py-3 text-left">Brand / Model</th>
                    <th class="px-4 py-3 text-left">Host</th>
                    <th class="px-4 py-3 text-left">Koneksi</th>
                    <th class="px-4 py-3 text-left">Zona</th>
                    <th class="px-4 py-3 text-left">Tipe</th>
                    <th class="px-4 py-3 text-center">Status</th>
                    <th class="px-4 py-3 text-center">Aksi</th>
                </tr>
            </thead>
            <tbody>
                @forelse($devices as $device)
                @php
                $editData = [
                    'id'             => $device->id,
                    'name'           => $device->name,
                    'device_type'    => $device->device_type,
                    'brand'          => $device->brand,
                    'model'          => $device->model,
                    'host'           => $device->host,
                    'connection_type'=> $device->connection_type ?? 'telnet',
                    'port'           => $device->port ?? 23,
                    'username'       => $device->username,
                    'password'       => '',
                    'enable_password'=> '',
                    'snmp_port'      => $device->snmp_port ?? 161,
                    'snmp_version'   => $device->snmp_version ?? 'v2c',
                    'snmp_community' => $device->snmp_community ?? 'public',
                    'zone_id'        => $device->zone_id ?? '',
                    'description'    => $device->description ?? '',
                    'is_active'      => (bool) $device->is_active,
                ];
                @endphp
                <tr class="border-t border-gray-100 hover:bg-gray-50 transition-colors">
                    <td class="px-4 py-3">
                        <div class="flex items-center gap-2">
                            <div class="w-8 h-8 bg-indigo-100 rounded-lg flex items-center justify-center flex-shrink-0">
                                <i class="fas fa-network-wired text-indigo-600 text-xs"></i>
                            </div>
                            <span class="font-medium text-gray-800">{{ $device->name }}</span>
                        </div>
                    </td>
                    <td class="px-4 py-3 text-gray-600">{{ $device->brand }} {{ $device->model }}</td>
                    <td class="px-4 py-3 font-mono text-gray-700 text-xs">{{ $device->host ?: '—' }}</td>
                    <td class="px-4 py-3">
                        <span class="px-2 py-0.5 rounded-full text-xs font-medium {{ $device->connection_type === 'snmp' ? 'bg-green-50 text-green-700' : 'bg-blue-50 text-blue-700' }}">
                            {{ strtoupper($device->connection_type ?? 'Telnet') }}
                        </span>
                    </td>
                    <td class="px-4 py-3 text-gray-500 text-xs">{{ $device->zone->name ?? '—' }}</td>
                    <td class="px-4 py-3">
                        @if($device->device_type === 'lainnya')
                        <span class="px-2 py-0.5 rounded-full text-xs font-medium bg-gray-100 text-gray-600">EPON</span>
                        @else
                        <span class="px-2 py-0.5 rounded-full text-xs font-medium bg-indigo-50 text-indigo-600">GPON</span>
                        @endif
                    </td>
                    <td class="px-4 py-3 text-center">
                        @if($device->is_active)
                        <span class="badge-active">Aktif</span>
                        @else
                        <span class="badge-suspended">Nonaktif</span>
                        @endif
                    </td>
                    <td class="px-4 py-3">
                        <div class="flex items-center justify-center gap-1.5">
                            <a href="{{ route('reseller.olt.show', $device) }}"
                               class="px-2.5 py-1 bg-indigo-50 text-indigo-700 text-xs font-medium rounded-lg hover:bg-indigo-100 transition-colors inline-flex items-center gap-1">
                                <i class="fas fa-eye"></i> Monitor
                            </a>
                            <button type="button"
                                    data-olt-id="{{ $device->id }}"
                                    data-olt-json="{{ htmlspecialchars(json_encode($editData), ENT_QUOTES, 'UTF-8') }}"
                                    @click="openEdit(Number($el.dataset.oltId), JSON.parse($el.dataset.oltJson))"
                                    class="px-2.5 py-1 bg-gray-50 text-gray-700 text-xs font-medium rounded-lg hover:bg-amber-50 hover:text-amber-600 transition-colors">
                                <i class="fas fa-edit"></i>
                            </button>
                            <form method="POST" action="{{ route('reseller.olt.destroy', $device) }}"
                                  onsubmit="return confirm('Hapus OLT {{ addslashes($device->name) }}?')">
                                @csrf @method('DELETE')
                                <button type="submit"
                                        class="px-2.5 py-1 bg-red-50 text-red-600 text-xs font-medium rounded-lg hover:bg-red-100 transition-colors">
                                    <i class="fas fa-trash"></i>
                                </button>
                            </form>
                        </div>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="8" class="px-4 py-16 text-center text-gray-400">
                        <i class="fas fa-network-wired text-4xl mb-3 block opacity-30"></i>
                        <p class="text-sm">Belum ada perangkat OLT.</p>
                        <button type="button" @click="openAdd()"
                                class="mt-3 text-sm text-indigo-600 hover:underline">
                            <i class="fas fa-plus mr-1"></i> Tambah OLT sekarang
                        </button>
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{-- Modal Tambah / Edit --}}
    <div x-show="showModal" style="display:none"
         class="fixed inset-0 z-50 bg-black/60 flex items-center justify-center p-4"
         @click.self="showModal=false">
        <div class="bg-white rounded-2xl w-full max-w-2xl shadow-2xl flex flex-col max-h-[90vh]">
            {{-- Header --}}
            <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100 flex-shrink-0">
                <h3 class="font-semibold text-gray-800">
                    <i class="fas fa-network-wired mr-2 text-indigo-600"></i>
                    <span x-text="edit !== null ? 'Edit OLT' : 'Tambah OLT'"></span>
                </h3>
                <button @click="showModal=false" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
            </div>

            {{-- Body --}}
            <div class="overflow-y-auto flex-1 p-6 space-y-5">

                {{-- Info Umum --}}
                <div class="space-y-4">
                    <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide">Informasi Umum</p>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Nama Perangkat <span class="text-red-500">*</span></label>
                        <input type="text" x-model="form.name" placeholder="cth: OLT-Zona-Utara"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500">
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-medium text-gray-600 mb-1">Jenis <span class="text-red-500">*</span></label>
                            <select x-model="form.device_type" @change="deviceType=form.device_type"
                                    class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 bg-white">
                                <option value="olt">GPON</option>
                                <option value="lainnya">EPON / Lainnya</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-600 mb-1">IP Address / Host</label>
                            <input type="text" x-model="form.host" placeholder="192.168.1.1"
                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-indigo-500">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-600 mb-1">Brand <span class="text-red-500">*</span></label>
                            <input type="text" x-model="form.brand" placeholder="ZTE, Huawei..."
                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-600 mb-1">Model <span class="text-red-500">*</span></label>
                            <input type="text" x-model="form.model" placeholder="C320, C300..."
                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500">
                        </div>
                    </div>
                </div>

                {{-- Koneksi — hanya GPON --}}
                <div x-show="deviceType === 'olt'" class="space-y-3">
                    <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide">Koneksi Utama</p>
                    <div class="flex gap-3">
                        <label class="flex-1 flex items-center gap-3 p-3 rounded-xl border cursor-pointer transition-colors"
                               :class="form.connection_type === 'telnet' ? 'border-blue-400 bg-blue-50' : 'border-gray-200 hover:border-gray-300'">
                            <input type="radio" x-model="form.connection_type" value="telnet" @change="connType='telnet'" class="text-blue-600">
                            <div>
                                <p class="text-sm font-semibold text-gray-700">Telnet</p>
                                <p class="text-xs text-gray-400">Akses CLI perangkat</p>
                            </div>
                        </label>
                        <label class="flex-1 flex items-center gap-3 p-3 rounded-xl border cursor-pointer transition-colors"
                               :class="form.connection_type === 'snmp' ? 'border-green-400 bg-green-50' : 'border-gray-200 hover:border-gray-300'">
                            <input type="radio" x-model="form.connection_type" value="snmp" @change="connType='snmp'" class="text-green-600">
                            <div>
                                <p class="text-sm font-semibold text-gray-700">SNMP</p>
                                <p class="text-xs text-gray-400">Polling via SNMP</p>
                            </div>
                        </label>
                    </div>
                </div>

                {{-- Telnet Config --}}
                <div x-show="deviceType === 'olt'" class="bg-blue-50 border border-blue-100 rounded-xl p-4 space-y-3">
                    <div class="flex items-center gap-2">
                        <i class="fas fa-terminal text-blue-600 text-xs"></i>
                        <p class="text-xs font-semibold text-blue-700">Konfigurasi Telnet</p>
                        <span class="ml-auto text-xs px-2 py-0.5 rounded-full"
                              :class="form.connection_type === 'telnet' ? 'bg-blue-200 text-blue-800 font-semibold' : 'bg-gray-100 text-gray-400'"
                              x-text="form.connection_type === 'telnet' ? 'Utama' : 'Sekunder'"></span>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-medium text-gray-600 mb-1">Port Telnet</label>
                            <input type="number" x-model="form.port"
                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono bg-white focus:outline-none focus:ring-2 focus:ring-blue-500">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-600 mb-1">Username</label>
                            <input type="text" x-model="form.username"
                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white focus:outline-none focus:ring-2 focus:ring-blue-500">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-600 mb-1">Password</label>
                            <input type="password" x-model="form.password" placeholder="{{ '•••••• (kosong = tidak diubah)' }}"
                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white focus:outline-none focus:ring-2 focus:ring-blue-500">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-600 mb-1">Enable Password <span class="text-gray-400">(opsional)</span></label>
                            <input type="password" x-model="form.enable_password"
                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white focus:outline-none focus:ring-2 focus:ring-blue-500">
                        </div>
                    </div>
                </div>

                {{-- SNMP Config --}}
                <div x-show="deviceType === 'olt'" class="bg-green-50 border border-green-100 rounded-xl p-4 space-y-3">
                    <div class="flex items-center gap-2">
                        <i class="fas fa-network-wired text-green-600 text-xs"></i>
                        <p class="text-xs font-semibold text-green-700">Konfigurasi SNMP</p>
                        <span class="ml-auto text-xs px-2 py-0.5 rounded-full"
                              :class="form.connection_type === 'snmp' ? 'bg-green-200 text-green-800 font-semibold' : 'bg-gray-100 text-gray-400'"
                              x-text="form.connection_type === 'snmp' ? 'Utama' : 'Sekunder'"></span>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-medium text-gray-600 mb-1">Port SNMP</label>
                            <input type="number" x-model="form.snmp_port"
                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono bg-white focus:outline-none focus:ring-2 focus:ring-green-500">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-600 mb-1">Versi SNMP</label>
                            <select x-model="form.snmp_version"
                                    class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white focus:outline-none focus:ring-2 focus:ring-green-500">
                                <option value="v2c">v2c (Disarankan)</option>
                                <option value="v1">v1</option>
                                <option value="v3">v3</option>
                            </select>
                        </div>
                        <div class="col-span-2">
                            <label class="block text-xs font-medium text-gray-600 mb-1">Community String</label>
                            <input type="text" x-model="form.snmp_community"
                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white focus:outline-none focus:ring-2 focus:ring-green-500">
                        </div>
                    </div>
                </div>

                {{-- Info Tambahan --}}
                <div class="space-y-3">
                    <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide">Informasi Tambahan</p>
                    <div class="grid grid-cols-2 gap-3">
                        <div class="col-span-2">
                            <label class="block text-xs font-medium text-gray-600 mb-1">Zona</label>
                            <select x-model="form.zone_id"
                                    class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500">
                                <option value="">— Tanpa Zona —</option>
                                @foreach($zones as $zone)
                                <option value="{{ $zone->id }}">{{ $zone->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-span-2">
                            <label class="block text-xs font-medium text-gray-600 mb-1">Deskripsi</label>
                            <textarea x-model="form.description" rows="2"
                                      class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500"></textarea>
                        </div>
                        <div class="flex items-center gap-2">
                            <input type="checkbox" x-model="form.is_active" id="modal-is-active" class="w-4 h-4 text-indigo-600 border-gray-300 rounded">
                            <label for="modal-is-active" class="text-sm text-gray-700">Aktif</label>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Footer --}}
            <div class="flex items-center justify-end gap-2 px-6 py-4 border-t border-gray-100 flex-shrink-0">
                <button type="button" @click="showModal=false" class="px-4 py-2 text-sm text-gray-600 bg-gray-100 rounded-lg hover:bg-gray-200">Batal</button>

                <form method="POST"
                      :action="edit ? '{{ url('reseller/olt') }}/' + edit : '{{ route('reseller.olt.store') }}'">
                    @csrf
                    <input type="hidden" name="_method" :value="edit ? 'PUT' : 'POST'">
                    <input type="hidden" name="name"            :value="form.name">
                    <input type="hidden" name="device_type"     :value="form.device_type">
                    <input type="hidden" name="brand"           :value="form.brand">
                    <input type="hidden" name="model"           :value="form.model">
                    <input type="hidden" name="host"            :value="form.host">
                    <input type="hidden" name="connection_type" :value="form.connection_type">
                    <input type="hidden" name="port"            :value="form.port">
                    <input type="hidden" name="username"        :value="form.username">
                    <input type="hidden" name="password"        :value="form.password">
                    <input type="hidden" name="enable_password" :value="form.enable_password">
                    <input type="hidden" name="snmp_port"       :value="form.snmp_port">
                    <input type="hidden" name="snmp_version"    :value="form.snmp_version">
                    <input type="hidden" name="snmp_community"  :value="form.snmp_community">
                    <input type="hidden" name="zone_id"         :value="form.zone_id">
                    <input type="hidden" name="description"     :value="form.description">
                    <input type="hidden" name="is_active"       :value="form.is_active ? 1 : 0">
                    <button type="submit" class="px-4 py-2 bg-indigo-600 text-white text-sm font-medium rounded-lg hover:bg-indigo-700">
                        <i class="fas fa-save mr-1"></i> Simpan
                    </button>
                </form>
            </div>
        </div>
    </div>

</div>
@endsection

@push('scripts')
<script>
document.addEventListener('alpine:init', () => {
    Alpine.data('oltManager', () => ({
        showModal: false,
        edit: null,
        connType: 'telnet',
        deviceType: 'olt',
        emptyForm: @json($emptyForm),
        form: {},
        init() {
            this.form = Object.assign({}, this.emptyForm);
        },
        openAdd() {
            this.edit = null;
            this.connType = 'telnet';
            this.deviceType = 'olt';
            this.form = Object.assign({}, this.emptyForm);
            this.showModal = true;
        },
        openEdit(id, data) {
            this.edit = id;
            this.form = Object.assign({}, data);
            this.connType = data.connection_type;
            this.deviceType = data.device_type;
            this.showModal = true;
        }
    }));
});
</script>
@endpush
