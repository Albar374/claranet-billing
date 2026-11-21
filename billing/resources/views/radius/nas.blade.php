@extends('layouts.app')
@section('title', 'RADIUS — NAS / Router')
@section('breadcrumb')
<span class="text-gray-600">RADIUS</span>
<span class="mx-2 text-gray-300">/</span>
<span class="text-gray-600">NAS / Router</span>
@endsection

@section('content')
<div class="space-y-5">

    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">NAS / Router</h1>
            <p class="text-gray-500 text-sm mt-1">Daftar router (MikroTik) yang boleh autentikasi ke server RADIUS + shared secret-nya.</p>
        </div>
        <button onclick="openNas()" class="inline-flex items-center gap-2 px-4 py-2.5 bg-blue-600 text-white text-sm font-semibold rounded-xl hover:bg-blue-700">
            <i class="fas fa-plus"></i> Tambah NAS
        </button>
    </div>

    @include('radius._nav')

    {{-- Toolbar: search + filter tipe + per halaman --}}
    <form method="GET" class="bg-white rounded-xl shadow-sm border border-gray-100 p-3 flex flex-wrap items-center gap-2">
        <div class="relative flex-1 min-w-[180px] max-w-xs">
            <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-xs"></i>
            <input type="text" name="search" value="{{ $search }}" placeholder="Cari IP / nama…"
                   class="w-full pl-8 pr-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
        </div>
        <select name="type" onchange="this.form.submit()" class="border border-gray-200 rounded-lg text-sm px-2 py-2 bg-white focus:outline-none focus:ring-2 focus:ring-blue-500">
            <option value="">Semua Tipe</option>
            @foreach($types as $t)
            <option value="{{ $t }}" @selected($typeFilter === $t)>{{ $t }}</option>
            @endforeach
        </select>
        <select name="per_page" onchange="this.form.submit()" class="border border-gray-200 rounded-lg text-sm px-2 py-2 bg-white focus:outline-none focus:ring-2 focus:ring-blue-500">
            @foreach([10,25,50,100] as $n)<option value="{{ $n }}" {{ $perPage==$n ? 'selected' : '' }}>{{ $n }} / hal</option>@endforeach
        </select>
        <button class="px-3 py-2 bg-blue-600 text-white rounded-lg text-sm hover:bg-blue-700"><i class="fas fa-search"></i></button>
        @if($search !== '' || $typeFilter !== '')
        <a href="{{ route('radius.nas.index') }}" class="text-xs text-gray-500 hover:text-gray-700">Reset</a>
        @endif
    </form>

    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
        <div id="rad-bulk-bar" class="hidden items-center gap-2 px-4 py-2.5 border-b border-gray-100 bg-red-50">
            <span class="text-xs text-gray-600"><span id="rad-bulk-count">0</span> dipilih</span>
            <button type="button" id="rad-bulk-delete-btn" class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-lg bg-red-600 text-white hover:bg-red-700">
                <i class="fas fa-trash"></i> Hapus Terpilih
            </button>
        </div>
        <form id="rad-bulk-form" method="POST" action="{{ route('radius.nas.bulk-delete') }}">
            @csrf
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 text-gray-500 text-xs uppercase">
                        <tr>
                            <th class="px-4 py-3 w-10"><input type="checkbox" id="rad-check-all" class="w-4 h-4 rounded border-gray-300 text-blue-600"></th>
                            <th class="text-left px-4 py-3 font-semibold">IP / Host (nasname)</th>
                            <th class="text-left px-4 py-3 font-semibold">Nama</th>
                            <th class="text-left px-4 py-3 font-semibold">Tipe</th>
                            <th class="text-left px-4 py-3 font-semibold">Ports</th>
                            <th class="text-left px-4 py-3 font-semibold">Secret</th>
                            <th class="text-left px-4 py-3 font-semibold">Server</th>
                            <th class="text-left px-4 py-3 font-semibold">Community</th>
                            <th class="text-left px-4 py-3 font-semibold">Komentar</th>
                            <th class="text-right px-4 py-3 font-semibold">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse($devices ?? [] as $d)
                        <tr class="hover:bg-gray-50">
                            <td class="px-4 py-3"><input type="checkbox" name="ids[]" value="{{ $d->id }}" class="rad-check w-4 h-4 rounded border-gray-300 text-blue-600"></td>
                            <td class="px-4 py-3 font-semibold text-gray-800">{{ $d->nasname }}</td>
                            <td class="px-4 py-3">{{ $d->shortname ?: '—' }}</td>
                            <td class="px-4 py-3">{{ $d->type ?: '—' }}</td>
                            <td class="px-4 py-3">{{ $d->ports ?? '—' }}</td>
                            <td class="px-4 py-3 font-mono text-gray-400">••••••</td>
                            <td class="px-4 py-3">{{ $d->server ?: '—' }}</td>
                            <td class="px-4 py-3">{{ $d->community ?: '—' }}</td>
                            <td class="px-4 py-3 text-gray-500">{{ $d->description ?: '—' }}</td>
                            <td class="px-4 py-3 text-right whitespace-nowrap">
                                <button type="button" class="text-blue-600 hover:text-blue-800 px-2" onclick='openNas(@json($d))'><i class="fas fa-pen"></i></button>
                                <button type="button" class="text-red-500 hover:text-red-700 px-2" onclick="delNas('{{ $d->id }}', '{{ addslashes($d->nasname) }}')"><i class="fas fa-trash"></i></button>
                            </td>
                        </tr>
                        @empty
                        <tr><td colspan="10" class="px-4 py-10 text-center text-gray-400">{{ $error ? 'Data tidak tersedia.' : (($search !== '' || $typeFilter !== '') ? 'Tidak ada hasil.' : 'Belum ada NAS. Tambahkan router MikroTik Anda.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </form>
        @if(!$error && $devices && $devices->hasPages())
        <div class="px-4 py-3 border-t border-gray-100">{{ $devices->withQueryString()->links() }}</div>
        @endif
    </div>
</div>

@include('radius._bulk-scripts')

{{-- Modal --}}
<div id="nas-modal" class="fixed inset-0 bg-black/40 z-50 hidden items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-xl w-full max-w-md">
        <form method="POST" action="{{ route('radius.nas.save') }}">
            @csrf
            <input type="hidden" name="id" id="ns_id">
            <div class="px-6 py-4 border-b border-gray-100 flex items-center justify-between">
                <h3 class="font-bold text-gray-800" id="ns_title">Tambah NAS</h3>
                <button type="button" onclick="closeNas()" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
            </div>
            <div class="p-6 space-y-4 max-h-[70vh] overflow-y-auto">
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1.5">IP / Host (nasname) <span class="text-red-500">*</span></label>
                    <input type="text" name="nasname" id="ns_name" required placeholder="mis. 192.168.88.1"
                           class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">Nama</label>
                        <input type="text" name="shortname" id="ns_short" placeholder="mis. RB-Pusat"
                               class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">Tipe</label>
                        <input type="text" name="type" id="ns_type" placeholder="mis. mikrotik / other"
                               class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">Ports</label>
                        <input type="number" name="ports" id="ns_ports" placeholder="mis. 1812"
                               class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">Server</label>
                        <input type="text" name="server" id="ns_server" placeholder="opsional"
                               class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                </div>
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1.5">Shared Secret <span class="text-red-500">*</span></label>
                    <input type="text" name="secret" id="ns_secret" required
                           class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                    <p class="text-xs text-gray-400 mt-1">Harus sama dengan <code>secret</code> di <code>/radius</code> MikroTik.</p>
                </div>
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1.5">Community (SNMP)</label>
                    <input type="text" name="community" id="ns_community" placeholder="opsional, mis. public"
                           class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1.5">Komentar</label>
                    <input type="text" name="description" id="ns_desc" placeholder="opsional"
                           class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
            </div>

            {{-- Login API MikroTik — dipakai sistem untuk MEMUTUS sesi pelanggan di NAS ini
                 saat ganti paket/isolir/buka isolir/bayar, agar profil baru langsung berlaku. --}}
            <div class="px-6 pb-2">
                <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide mb-2 mt-1">Login API MikroTik (untuk putus sesi)</p>
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">API Port</label>
                        <input type="number" name="api_port" id="ns_api_port" placeholder="8728"
                               class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">API User</label>
                        <input type="text" name="api_user" id="ns_api_user" placeholder="mis. admin" autocomplete="off"
                               class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">API Password</label>
                        <input type="text" name="api_pass" id="ns_api_pass" placeholder="opsional" autocomplete="off"
                               class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                </div>
                <p class="text-xs text-gray-400 mt-1.5">Kosongkan bila router NAS ini sudah terdaftar di menu MikroTik (sistem akan memakai kredensial dari sana).</p>
            </div>
            <div class="px-6 py-4 border-t border-gray-100 flex justify-end gap-3">
                <button type="button" onclick="closeNas()" class="px-5 py-2.5 bg-white text-gray-700 text-sm font-medium rounded-xl border border-gray-200 hover:bg-gray-50">Batal</button>
                <button type="submit" class="px-6 py-2.5 bg-blue-600 text-white text-sm font-semibold rounded-xl hover:bg-blue-700"><i class="fas fa-save mr-1"></i> Simpan</button>
            </div>
        </form>
    </div>
</div>

<form id="ns-del-form" method="POST" action="{{ route('radius.nas.delete') }}" class="hidden">
    @csrf @method('DELETE')
    <input type="hidden" name="id" id="ns_del_id">
</form>

@push('scripts')
<script>
const nsModal = document.getElementById('nas-modal');
function openNas(d) {
    document.getElementById('ns_title').textContent = d ? 'Edit NAS' : 'Tambah NAS';
    document.getElementById('ns_id').value        = d ? d.id : '';
    document.getElementById('ns_name').value      = d ? d.nasname : '';
    document.getElementById('ns_short').value     = d ? (d.shortname || '') : '';
    document.getElementById('ns_type').value      = d ? (d.type || '') : '';
    document.getElementById('ns_ports').value     = d ? (d.ports ?? '') : '';
    document.getElementById('ns_secret').value    = d ? (d.secret || '') : '';
    document.getElementById('ns_server').value    = d ? (d.server || '') : '';
    document.getElementById('ns_community').value = d ? (d.community || '') : '';
    document.getElementById('ns_desc').value      = d ? (d.description || '') : '';
    document.getElementById('ns_api_port').value  = d ? (d.api_port ?? '') : '';
    document.getElementById('ns_api_user').value  = d ? (d.api_user || '') : '';
    document.getElementById('ns_api_pass').value  = d ? (d.api_pass || '') : '';
    nsModal.classList.remove('hidden'); nsModal.classList.add('flex');
}
function closeNas() { nsModal.classList.add('hidden'); nsModal.classList.remove('flex'); }
function delNas(id, name) {
    confirmDialog('Hapus NAS "' + name + '"?', function () {
        document.getElementById('ns_del_id').value = id;
        document.getElementById('ns-del-form').submit();
    }, 'Ya, Hapus');
}
</script>
@endpush
@endsection
