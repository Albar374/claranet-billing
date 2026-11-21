@extends('layouts.app')
@section('title', 'GenieACS — ACS Server')
@section('breadcrumb')
<span class="text-gray-400"><i class="fas fa-server mr-1"></i> GenieACS</span>
@endsection

@section('content')
<div class="space-y-5" x-data="genieacs()">

    {{-- Header --}}
    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">ACS Server — GenieACS</h1>
            <p class="text-gray-500 text-sm mt-1">Manajemen perangkat CPE via TR-069</p>
        </div>
        <div class="flex items-center gap-2">
            {{-- Status badge --}}
            <span x-show="status === 'checking'" class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-gray-100 text-gray-500 text-xs font-medium rounded-full">
                <i class="fas fa-spinner fa-spin text-xs"></i> Memeriksa...
            </span>
            <span x-show="status === 'online'" class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-green-100 text-green-700 text-xs font-medium rounded-full">
                <span class="w-2 h-2 bg-green-500 rounded-full animate-pulse"></span> Terhubung
            </span>
            <span x-show="status === 'offline'" class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-red-100 text-red-600 text-xs font-medium rounded-full">
                <span class="w-2 h-2 bg-red-500 rounded-full"></span> Tidak Terhubung
            </span>
            <a href="{{ route('genieacs.settings') }}" class="inline-flex items-center gap-2 px-4 py-2 bg-white text-gray-700 text-sm font-medium rounded-xl border border-gray-200 hover:bg-gray-50 transition-colors">
                <i class="fas fa-gear"></i> Konfigurasi
            </a>
            <a href="{{ $url }}" target="_blank" class="inline-flex items-center gap-2 px-4 py-2 bg-indigo-600 text-white text-sm font-medium rounded-xl hover:bg-indigo-700 transition-colors">
                <i class="fas fa-external-link-alt text-xs"></i> Buka UI
            </a>
        </div>
    </div>

    {{-- Toolbar --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100 px-5 py-3 flex items-center gap-3 flex-wrap">
        <div class="flex-1 relative">
            <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-xs"></i>
            <input type="text" x-model="search" @input.debounce.200ms="onSearch()"
                   placeholder="Cari ID, serial, ID PPPoE, IP, pelanggan..."
                   class="w-full pl-8 pr-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500">
        </div>
        {{-- Cache badge --}}
        <span x-show="cacheInfo.show" x-transition
              class="hidden sm:inline-flex items-center gap-1 text-xs px-2 py-1 rounded-lg font-mono"
              :class="cacheInfo.live ? 'bg-blue-50 text-blue-600' : 'bg-green-50 text-green-700'"
              :title="cacheInfo.live ? 'Data langsung dari GenieACS' : 'Data dari cache · ' + cacheInfo.at">
            <i :class="cacheInfo.live ? 'fas fa-bolt' : 'fas fa-database'" class="text-[10px]"></i>
            <span x-text="cacheInfo.live ? 'live' : 'cache'"></span>
        </span>
        {{-- Refresh dari cache --}}
        <button @click="loadDevices()" :disabled="loading"
                class="inline-flex items-center gap-2 px-3 py-2 bg-gray-100 text-gray-700 text-sm font-medium rounded-lg hover:bg-gray-200 transition-colors disabled:opacity-50"
                title="Muat ulang (dari cache jika tersedia)">
            <i class="fas fa-rotate-right text-xs" :class="loading && 'animate-spin'"></i> Refresh
        </button>
        {{-- Force live --}}
        <button @click="loadDevices(true)" :disabled="loading"
                class="inline-flex items-center gap-2 px-3 py-2 bg-indigo-50 text-indigo-700 text-sm font-medium rounded-lg hover:bg-indigo-100 transition-colors disabled:opacity-50"
                title="Ambil data terbaru langsung dari GenieACS">
            <i class="fas fa-bolt text-xs" :class="loading && 'animate-spin'"></i> Live
        </button>
        {{-- Sync PPPoE --}}
        <button @click="syncPppoe()" :disabled="syncing"
                class="inline-flex items-center gap-2 px-3 py-2 bg-emerald-50 text-emerald-700 text-sm font-medium rounded-lg hover:bg-emerald-100 transition-colors disabled:opacity-50"
                title="Tautkan otomatis semua pelanggan yang memiliki PPPoE username ke perangkat GenieACS yang cocok">
            <i class="fas fa-wand-magic-sparkles text-xs" :class="syncing && 'animate-spin'"></i> Sync TR-069
        </button>
        <span class="text-sm text-gray-400" x-show="devices.length > 0" x-text="devices.length + ' perangkat'"></span>
    </div>

    {{-- Bulk action bar --}}
    <div x-show="selected.length > 0" x-transition
         class="bg-indigo-50 border border-indigo-200 rounded-xl px-5 py-3 flex items-center justify-between gap-3 flex-wrap">
        <span class="text-sm font-medium text-indigo-700">
            <i class="fas fa-check-square mr-1"></i>
            <span x-text="selected.length"></span> perangkat dipilih
        </span>
        <div class="flex items-center gap-2">
            <button @click="selected = []"
                    class="px-3 py-1.5 bg-white text-gray-600 text-sm font-medium rounded-lg border border-gray-200 hover:bg-gray-50 transition-colors">
                Batal Pilih
            </button>
            <button @click="bulkDelete()" :disabled="bulkDeleting"
                    class="inline-flex items-center gap-2 px-3 py-1.5 bg-red-600 text-white text-sm font-medium rounded-lg hover:bg-red-700 transition-colors disabled:opacity-50">
                <i class="fas fa-trash text-xs" :class="bulkDeleting && 'fa-spin fa-spinner'"></i>
                Hapus Terpilih
            </button>
        </div>
    </div>

    {{-- Table --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
        <div x-show="loading" class="p-12 text-center text-gray-400">
            <i class="fas fa-spinner fa-spin text-3xl mb-3 block"></i>
            <p class="text-sm">Memuat data perangkat...</p>
        </div>

        <div x-show="!loading && status === 'offline'" class="p-12 text-center">
            <i class="fas fa-plug text-red-300 text-4xl mb-3 block"></i>
            <p class="text-gray-600 font-medium">Tidak dapat terhubung ke GenieACS</p>
            <p class="text-gray-400 text-sm mt-1">URL: <span class="font-mono">{{ $url }}</span></p>
            <a href="{{ route('genieacs.settings') }}" class="mt-4 inline-flex items-center gap-2 px-4 py-2 bg-indigo-600 text-white text-sm rounded-xl hover:bg-indigo-700 transition-colors">
                <i class="fas fa-gear"></i> Periksa Konfigurasi
            </a>
        </div>

        <div x-show="!loading && status === 'online' && devices.length === 0" class="p-12 text-center text-gray-400">
            <i class="fas fa-satellite-dish text-4xl mb-3 block"></i>
            <p class="text-sm">Belum ada perangkat terdaftar</p>
        </div>

        <div x-show="!loading && devices.length > 0" class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="border-b border-gray-100 bg-gray-50">
                        <th class="px-4 py-3 text-center w-10">
                            <input type="checkbox" @change="toggleSelectAllPage($event.target.checked)"
                                   :checked="pageAllSelected()"
                                   class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500 cursor-pointer"
                                   title="Pilih semua di halaman ini">
                        </th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wide">Device ID</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wide">SN / Model</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wide">Jenis</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wide">RX Power</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wide">Temp</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wide">SSID</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wide">ID PPPoE</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wide">IP PPPoE</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wide">Last Inform</th>
                        <th class="px-4 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                    <template x-for="d in pagedDevices()" :key="d.id">
                        <tr class="hover:bg-gray-50" :class="selected.includes(d.id) && 'bg-indigo-50/50'">
                            <td class="px-4 py-3 text-center">
                                <input type="checkbox" :value="d.id" :checked="selected.includes(d.id)"
                                       @change="toggleSelect(d.id)"
                                       class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500 cursor-pointer">
                            </td>
                            <td class="px-4 py-3 max-w-[180px]">
                                <div class="font-mono text-xs text-gray-600 truncate" x-text="d.id" :title="d.id"></div>
                                <template x-if="d.customer_name">
                                    <a :href="'/customers/' + d.customer_db_id"
                                       class="inline-flex items-center gap-1 mt-1 px-1.5 py-0.5 bg-blue-50 text-blue-700 rounded text-xs font-medium hover:bg-blue-100 transition-colors"
                                       @click.stop>
                                        <i class="fas fa-user text-[10px]"></i>
                                        <span x-text="d.customer_name" class="max-w-[120px] truncate"></span>
                                    </a>
                                </template>
                                <template x-if="!d.customer_name">
                                    <span class="inline-flex items-center gap-1 mt-1 px-1.5 py-0.5 bg-gray-100 text-gray-400 rounded text-xs">
                                        <i class="fas fa-user-slash text-[10px]"></i> Belum terhubung
                                    </span>
                                </template>
                            </td>
                            <td class="px-4 py-3">
                                <div class="font-mono text-xs font-medium text-gray-800" x-text="d.serial"></div>
                                <div class="text-gray-400 text-xs" x-text="d.model_class"></div>
                            </td>
                            <td class="px-4 py-3">
                                <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium"
                                      :class="d.pon_type === 'GPON' ? 'bg-purple-100 text-purple-700' :
                                              d.pon_type === 'EPON' ? 'bg-blue-100 text-blue-700' :
                                              d.pon_type === 'Ethernet' ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-500'"
                                      x-text="d.pon_type"></span>
                            </td>
                            <td class="px-4 py-3">
                                <span class="font-mono text-xs font-semibold"
                                      :class="d.rx_power === '-' ? 'text-gray-400' :
                                              parseFloat(d.rx_power) >= -25 ? 'text-green-600' :
                                              parseFloat(d.rx_power) >= -28 ? 'text-yellow-600' : 'text-red-600'"
                                      x-text="d.rx_power"></span>
                            </td>
                            <td class="px-4 py-3">
                                <span class="text-xs font-mono"
                                      :class="d.temperature === '-' ? 'text-gray-400' : parseInt(d.temperature) > 70 ? 'text-red-600' : parseInt(d.temperature) > 55 ? 'text-yellow-600' : 'text-gray-700'"
                                      x-text="d.temperature"></span>
                            </td>
                            <td class="px-4 py-3 text-xs text-gray-700 max-w-[140px] truncate" x-text="d.ssid" :title="d.ssid"></td>
                            <td class="px-4 py-3 text-xs text-gray-700 max-w-[160px] truncate" x-text="d.pppoe_user" :title="d.pppoe_user"></td>
                            <td class="px-4 py-3 font-mono text-xs text-gray-600" x-text="d.pppoe_ip"></td>
                            <td class="px-4 py-3 text-xs text-gray-400" x-text="d.last_inform"></td>
                            <td class="px-4 py-3">
                                <div class="flex items-center gap-1 justify-end">
                                    <button @click="openEdit(d)"
                                            class="px-2 py-1.5 bg-yellow-50 text-yellow-700 text-xs font-medium rounded-lg hover:bg-yellow-100 transition-colors" title="Edit">
                                        <i class="fas fa-pen"></i>
                                    </button>
                                    <button @click="openDetail(d)"
                                            class="px-2 py-1.5 bg-indigo-50 text-indigo-700 text-xs font-medium rounded-lg hover:bg-indigo-100 transition-colors" title="Detail">
                                        <i class="fas fa-eye"></i>
                                    </button>
                                    <button @click="doRefresh(d.id)"
                                            class="px-2 py-1.5 bg-blue-50 text-blue-700 text-xs font-medium rounded-lg hover:bg-blue-100 transition-colors" title="Refresh Parameter">
                                        <i class="fas fa-rotate-right" :class="refreshing[d.id] && 'animate-spin'"></i>
                                    </button>
                                    <button @click="doReboot(d.id)"
                                            class="px-2 py-1.5 bg-orange-50 text-orange-700 text-xs font-medium rounded-lg hover:bg-orange-100 transition-colors" title="Reboot">
                                        <i class="fas fa-power-off"></i>
                                    </button>
                                    <button @click="doDelete(d.id)"
                                            class="px-2 py-1.5 bg-red-50 text-red-700 text-xs font-medium rounded-lg hover:bg-red-100 transition-colors" title="Hapus">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                </div>
                            </td>
                        </tr>
                    </template>
                    <tr x-show="filteredDevices().length === 0">
                        <td colspan="99" class="px-4 py-10 text-center text-sm text-gray-400">
                            Tidak ada perangkat yang cocok dengan pencarian "<span x-text="search" class="font-medium"></span>".
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        {{-- Pagination footer --}}
        <div x-show="!loading && devices.length > 0" class="flex items-center justify-between gap-3 flex-wrap px-5 py-3 border-t border-gray-100 bg-gray-50/50">
            <p class="text-xs text-gray-500">
                Menampilkan
                <span class="font-medium text-gray-700" x-text="filteredDevices().length === 0 ? 0 : ((page - 1) * perPage + 1)"></span>
                –
                <span class="font-medium text-gray-700" x-text="Math.min(page * perPage, filteredDevices().length)"></span>
                dari <span class="font-medium text-gray-700" x-text="filteredDevices().length"></span> perangkat
            </p>
            <div class="flex items-center gap-1" x-show="totalPages() > 1">
                <button @click="page = Math.max(1, page - 1)" :disabled="page === 1"
                        class="px-2.5 py-1.5 text-xs font-medium rounded-lg border border-gray-200 bg-white text-gray-600 hover:bg-gray-50 disabled:opacity-40 disabled:cursor-not-allowed transition-colors">
                    <i class="fas fa-chevron-left text-[10px]"></i>
                </button>
                <span class="px-3 py-1.5 text-xs text-gray-600">
                    Hal <span class="font-semibold" x-text="page"></span> / <span x-text="totalPages()"></span>
                </span>
                <button @click="page = Math.min(totalPages(), page + 1)" :disabled="page === totalPages()"
                        class="px-2.5 py-1.5 text-xs font-medium rounded-lg border border-gray-200 bg-white text-gray-600 hover:bg-gray-50 disabled:opacity-40 disabled:cursor-not-allowed transition-colors">
                    <i class="fas fa-chevron-right text-[10px]"></i>
                </button>
            </div>
        </div>
    </div>

    {{-- Detail Modal --}}
    <div x-show="detailOpen" x-transition.opacity class="fixed inset-0 z-50 bg-black/40 flex items-center justify-center p-4" @click.self="detailOpen=false">
        <div class="bg-white rounded-2xl shadow-2xl w-full max-w-2xl max-h-[80vh] flex flex-col">
            <div class="flex items-center justify-between px-5 py-4 border-b border-gray-100">
                <h3 class="font-semibold text-gray-800 flex items-center gap-2">
                    <i class="fas fa-satellite-dish text-indigo-500"></i>
                    Detail Perangkat
                </h3>
                <button @click="detailOpen=false" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
            </div>
            <div class="p-5 overflow-y-auto flex-1">
                <div x-show="detailLoading" class="text-center py-8 text-gray-400">
                    <i class="fas fa-spinner fa-spin text-2xl"></i>
                </div>
                <div x-show="!detailLoading && selectedDevice">
                    {{-- Info rows --}}
                    <div class="grid grid-cols-2 gap-3 mb-4">
                        <template x-if="selectedDevice">
                            <template x-for="row in deviceRows()" :key="row.label">
                                <div class="bg-gray-50 rounded-lg p-3">
                                    <p class="text-xs text-gray-400 mb-0.5" x-text="row.label"></p>
                                    <p class="text-sm font-medium text-gray-800 font-mono break-all" x-text="row.value || '—'"></p>
                                </div>
                            </template>
                        </template>
                    </div>
                    {{-- Actions --}}
                    <div class="flex gap-2 pt-3 border-t border-gray-100">
                        <button @click="doReboot(selectedDevice.id); detailOpen=false"
                                class="flex-1 py-2 bg-orange-50 text-orange-700 text-sm font-medium rounded-xl hover:bg-orange-100 transition-colors">
                            <i class="fas fa-power-off mr-1"></i> Reboot
                        </button>
                        <button @click="doRefresh(selectedDevice.id); detailOpen=false"
                                class="flex-1 py-2 bg-blue-50 text-blue-700 text-sm font-medium rounded-xl hover:bg-blue-100 transition-colors">
                            <i class="fas fa-rotate-right mr-1"></i> Refresh
                        </button>
                        <button @click="doFactoryReset(selectedDevice.id); detailOpen=false"
                                class="flex-1 py-2 bg-red-50 text-red-700 text-sm font-medium rounded-xl hover:bg-red-100 transition-colors">
                            <i class="fas fa-triangle-exclamation mr-1"></i> Factory Reset
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Edit Modal --}}
    <div x-show="editOpen" x-transition.opacity class="fixed inset-0 z-50 bg-black/40 flex items-center justify-center p-4" @click.self="editOpen=false">
        <div class="bg-white rounded-2xl shadow-2xl w-full max-w-2xl">
            <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100">
                <h3 class="font-semibold text-gray-800 flex items-center gap-2">
                    <i class="fas fa-pen text-yellow-500"></i>
                    Edit Perangkat
                    <span class="text-xs font-normal text-gray-400 font-mono" x-text="editDevice && editDevice.serial"></span>
                </h3>
                <button @click="editOpen=false" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
            </div>
            <div class="p-6 space-y-5" x-show="editDevice">
                {{-- Info readonly --}}
                <div class="grid grid-cols-3 gap-3 bg-gray-50 rounded-xl p-4 text-xs">
                    <div class="space-y-0.5">
                        <p class="text-gray-400 uppercase tracking-wide" style="font-size:10px">Serial Number</p>
                        <p class="font-mono font-semibold text-gray-700" x-text="editDevice && editDevice.serial"></p>
                    </div>
                    <div class="space-y-0.5">
                        <p class="text-gray-400 uppercase tracking-wide" style="font-size:10px">Model</p>
                        <p class="font-semibold text-gray-700" x-text="editDevice && editDevice.model_class"></p>
                    </div>
                    <div class="space-y-0.5">
                        <p class="text-gray-400 uppercase tracking-wide" style="font-size:10px">Jenis PON</p>
                        <p class="font-semibold text-gray-700" x-text="editDevice && editDevice.pon_type"></p>
                    </div>
                    <div class="space-y-0.5">
                        <p class="text-gray-400 uppercase tracking-wide" style="font-size:10px">RX Power</p>
                        <p class="font-mono font-semibold"
                           :class="editDevice && editDevice.rx_power === '-' ? 'text-gray-400' :
                                   parseFloat(editDevice && editDevice.rx_power) >= -25 ? 'text-green-600' :
                                   parseFloat(editDevice && editDevice.rx_power) >= -28 ? 'text-yellow-600' : 'text-red-600'"
                           x-text="editDevice && editDevice.rx_power"></p>
                    </div>
                    <div class="space-y-0.5">
                        <p class="text-gray-400 uppercase tracking-wide" style="font-size:10px">Temperatur</p>
                        <p class="font-semibold"
                           :class="editDevice && editDevice.temperature === '-' ? 'text-gray-400' :
                                   parseInt(editDevice && editDevice.temperature) > 70 ? 'text-red-600' :
                                   parseInt(editDevice && editDevice.temperature) > 55 ? 'text-yellow-600' : 'text-gray-700'"
                           x-text="editDevice && editDevice.temperature"></p>
                    </div>
                    <div class="space-y-0.5">
                        <p class="text-gray-400 uppercase tracking-wide" style="font-size:10px">IP PPPoE</p>
                        <p class="font-mono font-semibold text-gray-700" x-text="editDevice && editDevice.pppoe_ip"></p>
                    </div>
                </div>

                {{-- Editable fields: 2 columns --}}
                {{-- Customer Picker --}}
                <div class="border border-blue-100 rounded-xl p-4 bg-blue-50/40">
                    <div class="flex items-center justify-between mb-3">
                        <p class="text-xs font-semibold text-blue-700 uppercase tracking-wide flex items-center gap-1.5">
                            <i class="fas fa-user text-blue-500"></i> Pelanggan
                        </p>
                        <button type="button" @click="saveCustomerLink()" :disabled="linkSaving"
                                class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-blue-600 text-white text-xs font-semibold rounded-lg hover:bg-blue-700 transition-colors disabled:opacity-50">
                            <i class="fas fa-link text-[10px]" :class="linkSaving && 'fa-spin fa-spinner'"></i>
                            <span x-text="linkSaving ? 'Menyimpan...' : 'Simpan Pelanggan'"></span>
                        </button>
                    </div>
                    <div class="relative">
                        <div class="flex items-center gap-2 mb-2">
                            <template x-if="editForm.customer_name">
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 bg-blue-100 text-blue-700 rounded-lg text-xs font-semibold">
                                    <i class="fas fa-user text-[10px]"></i>
                                    <span x-text="editForm.customer_name"></span>
                                    <button type="button" @click="editForm.customer_id=null; editForm.customer_name=null; editForm.customer_uid=null; customerSearch=''"
                                            class="ml-1 text-blue-400 hover:text-blue-700"><i class="fas fa-times text-[10px]"></i></button>
                                </span>
                            </template>
                            <template x-if="!editForm.customer_name">
                                <span class="text-xs text-gray-400 italic">Belum terhubung ke pelanggan</span>
                            </template>
                        </div>
                        <div class="relative">
                            <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-xs"></i>
                            <input type="text" x-model="customerSearch" @input.debounce.300ms="searchCustomers()"
                                   @focus="searchCustomers()"
                                   placeholder="Cari nama / ID / PPPoE pelanggan..."
                                   class="w-full pl-8 pr-3 py-2 border border-blue-200 bg-white rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-400">
                        </div>
                        <div x-show="customerResults.length > 0"
                             class="absolute z-10 w-full mt-1 bg-white border border-gray-200 rounded-xl shadow-lg max-h-48 overflow-y-auto">
                            <template x-for="c in customerResults" :key="c.id">
                                <button type="button" @click="pickCustomer(c)"
                                        class="w-full flex items-center justify-between px-3 py-2.5 hover:bg-blue-50 text-left border-b border-gray-50 last:border-0 transition-colors">
                                    <div>
                                        <span class="text-sm font-medium text-gray-800" x-text="c.name"></span>
                                        <span class="text-xs text-gray-400 ml-1.5 font-mono" x-text="c.customer_id"></span>
                                    </div>
                                    <div class="text-right">
                                        <span class="text-xs text-gray-500 font-mono" x-text="c.pppoe_username"></span>
                                        <template x-if="c.genieacs_device_id && c.genieacs_device_id !== (editDevice && editDevice.id)">
                                            <span class="ml-1 text-xs text-orange-500"><i class="fas fa-link"></i> Sudah terhubung</span>
                                        </template>
                                    </div>
                                </button>
                            </template>
                        </div>
                    </div>
                </div>

                <div>
                    <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide mb-3">WiFi</p>
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-medium text-gray-600 mb-1">SSID</label>
                            <input type="text" x-model="editForm.ssid" placeholder="Nama WiFi"
                                   class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-yellow-400">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-600 mb-1">Password WiFi</label>
                            <input type="text" x-model="editForm.ssid_pass" placeholder="Password WiFi"
                                   class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-yellow-400">
                        </div>
                    </div>
                </div>

                <div>
                    <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide mb-3">PPPoE</p>
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-medium text-gray-600 mb-1">Username PPPoE</label>
                            <input type="text" x-model="editForm.pppoe_user" placeholder="user@isp.net"
                                   class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-yellow-400">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-600 mb-1">Password PPPoE</label>
                            <input type="text" x-model="editForm.pppoe_pass" placeholder="Password PPPoE"
                                   class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-yellow-400">
                        </div>
                    </div>
                </div>

                <div class="flex gap-3 pt-1 border-t border-gray-100">
                    <button @click="saveEdit()" :disabled="editSaving"
                            class="flex-1 py-2.5 bg-yellow-500 text-white text-sm font-semibold rounded-xl hover:bg-yellow-600 transition-colors disabled:opacity-50">
                        <i class="fas fa-save mr-1.5" :class="editSaving && 'fa-spin fa-spinner'"></i>
                        <span x-text="editSaving ? 'Menyimpan...' : 'Simpan & Sinkron ke Perangkat'"></span>
                    </button>
                    <button @click="editOpen=false" class="px-5 py-2.5 bg-gray-100 text-gray-600 text-sm font-medium rounded-xl hover:bg-gray-200 transition-colors">
                        Batal
                    </button>
                </div>
            </div>
        </div>
    </div>

    {{-- Toast --}}
    <div x-show="toast.show" x-transition.opacity
         class="fixed bottom-5 right-5 z-50 px-4 py-3 rounded-xl shadow-lg text-sm font-medium flex items-center gap-2"
         :class="toast.ok ? 'bg-green-600 text-white' : 'bg-red-600 text-white'">
        <i :class="toast.ok ? 'fas fa-check' : 'fas fa-times'"></i>
        <span x-text="toast.msg"></span>
    </div>

</div>
@endsection

@push('scripts')
<script>
const CSRF = '{{ csrf_token() }}';
function genieacs() {
    return {
        status: 'checking',
        loading: false,
        devices: [],
        search: '',
        refreshing: {},
        selected: [],
        page: 1,
        perPage: 15,
        bulkDeleting: false,
        cacheInfo: { show: false, live: false, at: null },
        detailOpen: false,
        detailLoading: false,
        selectedDevice: null,
        toast: { show: false, ok: true, msg: '' },
        editOpen: false,
        editDevice: null,
        editForm: {},
        editSaving: false,
        linkSaving: false,
        syncing: false,
        customerSearch: '',
        customerResults: [],

        async syncPppoe() {
            if (this.syncing) return;
            this.syncing = true;
            try {
                const r = await fetch('{{ route("genieacs.sync-pppoe") }}', {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': CSRF, 'Accept': 'application/json' },
                });
                const d = await r.json();
                this.showToast(d.ok, d.message ?? 'Selesai');
                if (d.ok && d.linked > 0) this.loadDevices();
            } catch { this.showToast(false, 'Koneksi gagal'); }
            finally { this.syncing = false; }
        },

        async init() {
            await this.checkStatus();
            if (this.status === 'online') this.loadDevices();
        },

        async checkStatus() {
            try {
                const r = await fetch('{{ route("genieacs.test") }}');
                const d = await r.json();
                this.status = d.ok ? 'online' : 'offline';
            } catch { this.status = 'offline'; }
        },

        async loadDevices(forceRefresh = false) {
            this.loading = true;
            try {
                // Muat SELURUH device (di-cache server); pencarian dilakukan client-side
                // agar bisa cari lintas field (ID, serial, ID PPPoE, IP) secara instan.
                let url = '{{ route("genieacs.devices") }}?limit=100';
                if (forceRefresh) url += '&refresh=1';
                const r = await fetch(url);
                const d = await r.json();
                this.devices   = d.devices || [];
                this.selected  = [];
                this.page      = 1;
                this.cacheInfo = { show: true, live: !d.cached, at: d.cached_at };
                setTimeout(() => { this.cacheInfo.show = false; }, 5000);
            } catch { this.devices = []; }
            this.loading = false;
        },

        // Reset ke halaman 1 saat kata kunci berubah (filter client-side).
        onSearch() { this.page = 1; },

        // ── Filter + Pagination ─────────────────────────────────────
        filteredDevices() {
            const q = (this.search || '').toLowerCase().trim();
            if (!q) return this.devices;
            return this.devices.filter(d =>
                (d.id && d.id.toLowerCase().includes(q)) ||
                (d.serial && d.serial.toLowerCase().includes(q)) ||
                (d.pppoe_user && d.pppoe_user.toLowerCase().includes(q)) ||
                (d.pppoe_ip && d.pppoe_ip.toLowerCase().includes(q)) ||
                (d.ip_wan && d.ip_wan.toLowerCase().includes(q)) ||
                (d.customer_name && d.customer_name.toLowerCase().includes(q)) ||
                (d.customer_uid && String(d.customer_uid).toLowerCase().includes(q))
            );
        },
        totalPages() {
            return Math.max(1, Math.ceil(this.filteredDevices().length / this.perPage));
        },
        pagedDevices() {
            // Jaga agar page tidak melebihi total halaman setelah data berubah
            if (this.page > this.totalPages()) this.page = this.totalPages();
            const start = (this.page - 1) * this.perPage;
            return this.filteredDevices().slice(start, start + this.perPage);
        },

        // ── Selection / bulk delete ─────────────────────────────────
        toggleSelect(id) {
            const i = this.selected.indexOf(id);
            if (i === -1) this.selected.push(id);
            else this.selected.splice(i, 1);
        },
        pageAllSelected() {
            const ids = this.pagedDevices().map(d => d.id);
            return ids.length > 0 && ids.every(id => this.selected.includes(id));
        },
        toggleSelectAllPage(checked) {
            const ids = this.pagedDevices().map(d => d.id);
            if (checked) {
                ids.forEach(id => { if (!this.selected.includes(id)) this.selected.push(id); });
            } else {
                this.selected = this.selected.filter(id => !ids.includes(id));
            }
        },
        bulkDelete() {
            const n = this.selected.length;
            if (n === 0) return;
            confirmDialog('Hapus ' + n + ' perangkat terpilih dari GenieACS?', async () => {
                this.bulkDeleting = true;
                try {
                    const r = await fetch('{{ route("genieacs.delete-bulk") }}', {
                        method: 'DELETE',
                        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF, 'Accept': 'application/json' },
                        body: JSON.stringify({ ids: this.selected }),
                    });
                    const d = await r.json();
                    this.showToast(d.ok, d.message || (d.ok ? 'Perangkat dihapus' : 'Gagal hapus'));
                    this.selected = [];
                    if (d.ok) this.loadDevices(true);
                } catch (e) {
                    this.showToast(false, 'Error: ' + e.message);
                } finally {
                    this.bulkDeleting = false;
                }
            });
        },

        async openDetail(d) {
            this.selectedDevice = d;
            this.detailOpen = true;
            this.detailLoading = true;
            try {
                const r = await fetch('{{ url("genieacs/device") }}/' + encodeURIComponent(d.id));
                const raw = await r.json();
                this.selectedDevice = { ...d, _raw: raw };
            } catch {}
            this.detailLoading = false;
        },

        deviceRows() {
            if (!this.selectedDevice) return [];
            return [
                { label: 'Device ID',     value: this.selectedDevice.id },
                { label: 'Serial Number', value: this.selectedDevice.serial },
                { label: 'Model',         value: this.selectedDevice.model_class },
                { label: 'Jenis PON',     value: this.selectedDevice.pon_type },
                { label: 'Firmware',      value: this.selectedDevice.firmware },
                { label: 'RX Power',      value: this.selectedDevice.rx_power },
                { label: 'Temperature',   value: this.selectedDevice.temperature },
                { label: 'SSID WiFi',     value: this.selectedDevice.ssid },
                { label: 'ID PPPoE',      value: this.selectedDevice.pppoe_user },
                { label: 'IP PPPoE',      value: this.selectedDevice.pppoe_ip },
                { label: 'IP WAN',        value: this.selectedDevice.ip_wan },
                { label: 'Last Inform',   value: this.selectedDevice.last_inform },
                { label: 'Registered',    value: this.selectedDevice.registered },
            ];
        },

        doReboot(id) {
            confirmDialog('Reboot perangkat ' + id + '?', async () => {
                const r = await fetch('{{ route("genieacs.reboot") }}', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF },
                    body: JSON.stringify({ id }),
                });
                const d = await r.json();
                this.showToast(d.ok, d.ok ? 'Perintah reboot dikirim' : 'Gagal reboot');
            });
        },

        async doRefresh(id) {
            this.refreshing = { ...this.refreshing, [id]: true };
            const r = await fetch('{{ route("genieacs.refresh") }}', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF },
                body: JSON.stringify({ id }),
            });
            const d = await r.json();
            this.refreshing = { ...this.refreshing, [id]: false };
            this.showToast(d.ok, d.ok ? 'Refresh berhasil dikirim' : 'Gagal refresh');
            if (d.ok) setTimeout(() => this.loadDevices(), 3000);
        },

        doFactoryReset(id) {
            confirmDialog('FACTORY RESET perangkat ' + id + '? Semua konfigurasi akan terhapus!', async () => {
                const r = await fetch('{{ route("genieacs.factory-reset") }}', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF },
                    body: JSON.stringify({ id }),
                });
                const d = await r.json();
                this.showToast(d.ok, d.ok ? 'Factory reset dikirim' : 'Gagal factory reset');
            });
        },

        doDelete(id) {
            confirmDialog('Hapus perangkat ' + id + ' dari GenieACS?', async () => {
                const r = await fetch('{{ route("genieacs.delete") }}', {
                    method: 'DELETE',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF },
                    body: JSON.stringify({ id }),
                });
                const d = await r.json();
                this.showToast(d.ok, d.ok ? 'Perangkat dihapus' : 'Gagal hapus');
                if (d.ok) this.loadDevices();
            });
        },

        openEdit(d) {
            this.editDevice = d;
            this.editForm = {
                ssid:          d.ssid       !== '-' ? d.ssid       : '',
                ssid_pass:     d.ssid_pass  || '',
                pppoe_user:    d.pppoe_user !== '-' ? d.pppoe_user : '',
                pppoe_pass:    d.pppoe_pass || '',
                customer_id:   d.customer_db_id  || null,
                customer_name: d.customer_name   || null,
                customer_uid:  d.customer_uid    || null,
            };
            this.customerSearch  = '';
            this.customerResults = [];
            this.editOpen = true;
        },

        async searchCustomers() {
            const q = this.customerSearch.trim();
            if (!q && !document.activeElement?.matches('[placeholder*="Cari"]')) {
                this.customerResults = [];
                return;
            }
            try {
                const r = await fetch('{{ route("genieacs.customer-search") }}?q=' + encodeURIComponent(q));
                this.customerResults = await r.json();
            } catch { this.customerResults = []; }
        },

        pickCustomer(c) {
            this.editForm.customer_id   = c.id;
            this.editForm.customer_name = c.name;
            this.editForm.customer_uid  = c.customer_id;
            this.customerSearch  = '';
            this.customerResults = [];
        },

        async saveEdit() {
            if (!this.editDevice) return;
            this.editSaving = true;
            const params = [];
            if (this.editForm.ssid)
                params.push(['InternetGatewayDevice.LANDevice.1.WLANConfiguration.1.SSID', this.editForm.ssid, 'xsd:string']);
            if (this.editForm.ssid_pass)
                params.push(['InternetGatewayDevice.LANDevice.1.WLANConfiguration.1.PreSharedKey.1.KeyPassphrase', this.editForm.ssid_pass, 'xsd:string'],
                            ['InternetGatewayDevice.LANDevice.1.WLANConfiguration.1.KeyPassphrase', this.editForm.ssid_pass, 'xsd:string']);
            if (this.editForm.pppoe_user)
                params.push(['InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1.WANPPPConnection.1.Username', this.editForm.pppoe_user, 'xsd:string']);
            if (this.editForm.pppoe_pass)
                params.push(['InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1.WANPPPConnection.1.Password', this.editForm.pppoe_pass, 'xsd:string']);

            if (params.length === 0) {
                this.showToast(false, 'Tidak ada perubahan WiFi / PPPoE');
                this.editSaving = false;
                return;
            }
            try {
                const r = await fetch('{{ route("genieacs.setparam") }}', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF },
                    body: JSON.stringify({ id: this.editDevice.id, params }),
                });
                const d = await r.json();
                this.showToast(d.ok, d.ok ? 'Berhasil dikirim ke perangkat' : d.message);
                if (d.ok) { this.editOpen = false; setTimeout(() => this.loadDevices(), 3000); }
            } catch (e) {
                this.showToast(false, 'Error: ' + e.message);
            }
            this.editSaving = false;
        },

        async saveCustomerLink() {
            if (!this.editDevice) return;
            this.linkSaving = true;
            const prevId = this.editDevice.customer_db_id || null;
            const newId  = this.editForm.customer_id      || null;
            if (prevId === newId) {
                this.showToast(false, 'Tidak ada perubahan pelanggan');
                this.linkSaving = false;
                return;
            }
            try {
                const r = await fetch('{{ route("genieacs.link-customer") }}', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF },
                    body: JSON.stringify({ device_id: this.editDevice.id, customer_id: newId }),
                });
                const d = await r.json();
                this.showToast(d.ok, d.ok
                    ? (newId ? 'Terhubung ke ' + (d.customer_name || 'pelanggan') : 'Perangkat berhasil dilepas dari pelanggan')
                    : (d.message || 'Gagal menyimpan'));
                if (d.ok) {
                    this.editDevice = { ...this.editDevice, customer_db_id: newId, customer_name: this.editForm.customer_name };
                    setTimeout(() => this.loadDevices(), 500);
                }
            } catch (e) {
                this.showToast(false, 'Error: ' + e.message);
            }
            this.linkSaving = false;
        },

        showToast(ok, msg) {
            this.toast = { show: true, ok, msg };
            setTimeout(() => this.toast.show = false, 3000);
        },
    };
}
</script>
@endpush
