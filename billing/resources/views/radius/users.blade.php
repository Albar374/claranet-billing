@extends('layouts.app')
@section('title', 'RADIUS — Secret / User')
@section('breadcrumb')
<span class="text-gray-600">RADIUS</span>
<span class="mx-2 text-gray-300">/</span>
<span class="text-gray-600">Secret / User</span>
@endsection

@section('content')
<div class="space-y-5">

    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Secret / User RADIUS</h1>
            <p class="text-gray-500 text-sm mt-1">Kredensial PPPoE (radcheck) &amp; profile yang dipakai tiap user.</p>
        </div>
        <div class="flex items-center gap-2 flex-wrap">
            <button type="button" onclick="syncCustomers()" class="inline-flex items-center gap-2 px-4 py-2.5 bg-emerald-600 text-white text-sm font-semibold rounded-xl hover:bg-emerald-700" title="Sinkronkan semua secret dari data pelanggan: paket, profile, pool, & status isolir terkini">
                <i class="fas fa-rotate"></i> Sinkron dari Pelanggan
            </button>
            <button type="button" onclick="dedupeSecrets()" class="inline-flex items-center gap-2 px-4 py-2.5 bg-amber-500 text-white text-sm font-semibold rounded-xl hover:bg-amber-600" title="Hapus baris secret/user yang kembar (sisakan 1 per username)">
                <i class="fas fa-broom"></i> Bersihkan Duplikat
            </button>
            <button onclick="openUser()" class="inline-flex items-center gap-2 px-4 py-2.5 bg-blue-600 text-white text-sm font-semibold rounded-xl hover:bg-blue-700">
                <i class="fas fa-plus"></i> Tambah User
            </button>
        </div>
    </div>

    <form id="rad-dedupe-form" method="POST" action="{{ route('radius.users.dedupe') }}" class="hidden">@csrf</form>
    <form id="rad-sync-form" method="POST" action="{{ route('radius.users.sync') }}" class="hidden">@csrf</form>

    @include('radius._nav')

    {{-- Toolbar: search + filter profile + per halaman --}}
    <form method="GET" class="bg-white rounded-xl shadow-sm border border-gray-100 p-3 flex flex-wrap items-center gap-2">
        <div class="relative flex-1 min-w-[180px] max-w-xs">
            <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-xs"></i>
            <input type="text" name="search" value="{{ $search }}" placeholder="Cari username…"
                   class="w-full pl-8 pr-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
        </div>
        <select name="group" onchange="this.form.submit()" class="border border-gray-200 rounded-lg text-sm px-2 py-2 bg-white focus:outline-none focus:ring-2 focus:ring-blue-500">
            <option value="">Semua Profile</option>
            @foreach($profiles as $pn)
            <option value="{{ $pn }}" @selected($groupFilter === $pn)>{{ $pn }}</option>
            @endforeach
        </select>
        <select name="per_page" onchange="this.form.submit()" class="border border-gray-200 rounded-lg text-sm px-2 py-2 bg-white focus:outline-none focus:ring-2 focus:ring-blue-500">
            @foreach([10,25,50,100] as $n)<option value="{{ $n }}" {{ $perPage==$n ? 'selected' : '' }}>{{ $n }} / hal</option>@endforeach
        </select>
        <button class="px-3 py-2 bg-blue-600 text-white rounded-lg text-sm hover:bg-blue-700"><i class="fas fa-search"></i></button>
        @if($search !== '' || $groupFilter !== '')
        <a href="{{ route('radius.users.index') }}" class="text-xs text-gray-500 hover:text-gray-700">Reset</a>
        @endif
    </form>

    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
        <div id="rad-bulk-bar" class="hidden items-center gap-2 px-4 py-2.5 border-b border-gray-100 bg-red-50">
            <span class="text-xs text-gray-600"><span id="rad-bulk-count">0</span> dipilih</span>
            <button type="button" id="rad-bulk-delete-btn" class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-lg bg-red-600 text-white hover:bg-red-700">
                <i class="fas fa-trash"></i> Hapus Terpilih
            </button>
        </div>
        <form id="rad-bulk-form" method="POST" action="{{ route('radius.users.bulk-delete') }}">
            @csrf
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 text-gray-500 text-xs uppercase">
                        <tr>
                            <th class="px-4 py-3 w-10"><input type="checkbox" id="rad-check-all" class="w-4 h-4 rounded border-gray-300 text-blue-600"></th>
                            <th class="text-left px-4 py-3 font-semibold">Username</th>
                            <th class="text-left px-4 py-3 font-semibold">Password</th>
                            <th class="text-left px-4 py-3 font-semibold">Profile (group)</th>
                            <th class="text-right px-4 py-3 font-semibold">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse($users ?? [] as $u)
                        <tr class="hover:bg-gray-50">
                            <td class="px-4 py-3"><input type="checkbox" name="usernames[]" value="{{ $u['username'] }}" class="rad-check w-4 h-4 rounded border-gray-300 text-blue-600"></td>
                            <td class="px-4 py-3 font-semibold text-gray-800">{{ $u['username'] }}</td>
                            <td class="px-4 py-3 font-mono text-gray-500">{{ $u['password'] }}</td>
                            <td class="px-4 py-3">{{ $u['group'] ?: '—' }}</td>
                            <td class="px-4 py-3 text-right whitespace-nowrap">
                                <button type="button" class="text-blue-600 hover:text-blue-800 px-2" onclick='openUser(@json($u))'><i class="fas fa-pen"></i></button>
                                <button type="button" class="text-red-500 hover:text-red-700 px-2" onclick="delUser('{{ addslashes($u['username']) }}')"><i class="fas fa-trash"></i></button>
                            </td>
                        </tr>
                        @empty
                        <tr><td colspan="5" class="px-4 py-10 text-center text-gray-400">{{ $error ? 'Data tidak tersedia.' : (($search !== '' || $groupFilter !== '') ? 'Tidak ada hasil.' : 'Belum ada user.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </form>
        @if(!$error && $users && $users->hasPages())
        <div class="px-4 py-3 border-t border-gray-100">{{ $users->withQueryString()->links() }}</div>
        @endif
    </div>
</div>

@include('radius._bulk-scripts')

{{-- Modal --}}
<div id="user-modal" class="fixed inset-0 bg-black/40 z-50 hidden items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-xl w-full max-w-md">
        <form method="POST" action="{{ route('radius.users.save') }}">
            @csrf
            <input type="hidden" name="old_name" id="us_old">
            <div class="px-6 py-4 border-b border-gray-100 flex items-center justify-between">
                <h3 class="font-bold text-gray-800" id="us_title">Tambah User</h3>
                <button type="button" onclick="closeUser()" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
            </div>
            <div class="p-6 space-y-4">
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1.5">Username <span class="text-red-500">*</span></label>
                    <input type="text" name="username" id="us_name" required
                           class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1.5">Password <span class="text-red-500">*</span></label>
                    <input type="text" name="password" id="us_pass" required
                           class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1.5">Profile (group)</label>
                    <select name="group" id="us_group" class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm bg-white focus:outline-none focus:ring-2 focus:ring-blue-500">
                        <option value="">— Tanpa Profile —</option>
                        @foreach($profiles as $pn)<option value="{{ $pn }}">{{ $pn }}</option>@endforeach
                    </select>
                </div>
            </div>
            <div class="px-6 py-4 border-t border-gray-100 flex justify-end gap-3">
                <button type="button" onclick="closeUser()" class="px-5 py-2.5 bg-white text-gray-700 text-sm font-medium rounded-xl border border-gray-200 hover:bg-gray-50">Batal</button>
                <button type="submit" class="px-6 py-2.5 bg-blue-600 text-white text-sm font-semibold rounded-xl hover:bg-blue-700"><i class="fas fa-save mr-1"></i> Simpan</button>
            </div>
        </form>
    </div>
</div>

<form id="us-del-form" method="POST" action="{{ route('radius.users.delete') }}" class="hidden">
    @csrf @method('DELETE')
    <input type="hidden" name="username" id="us_del_name">
</form>

@push('scripts')
<script>
const usModal = document.getElementById('user-modal');
function openUser(u) {
    document.getElementById('us_title').textContent = u ? 'Edit User' : 'Tambah User';
    document.getElementById('us_old').value  = u ? u.username : '';
    document.getElementById('us_name').value = u ? u.username : '';
    document.getElementById('us_pass').value = u ? (u.password || '') : '';
    const g = document.getElementById('us_group');
    const val = u ? (u.group || '') : '';
    if (val && ![...g.options].some(o => o.value === val)) g.add(new Option(val + ' (tersimpan)', val));
    g.value = val;
    usModal.classList.remove('hidden'); usModal.classList.add('flex');
}
function closeUser() { usModal.classList.add('hidden'); usModal.classList.remove('flex'); }
function delUser(name) {
    confirmDialog('Hapus user "' + name + '"? Semua atribut (radcheck/radreply) & pemetaan group user ini akan dihapus.', function () {
        document.getElementById('us_del_name').value = name;
        document.getElementById('us-del-form').submit();
    }, 'Ya, Hapus');
}
function dedupeSecrets() {
    confirmDialog('Bersihkan baris kembar? Untuk tiap username yang punya lebih dari satu baris (radcheck/radreply/radusergroup/userinfo), hanya disisakan SATU dan sisanya dihapus. Data yang unik tidak diubah.', function () {
        document.getElementById('rad-dedupe-form').submit();
    }, 'Ya, Bersihkan');
}
function syncCustomers() {
    confirmDialog('Sinkronkan SEMUA secret dari data pelanggan terkini?\n\n• Password, profile/group, rate-limit & IP Pool disesuaikan dengan paket (group di-scope per reseller agar pool tidak bentrok).\n• Pelanggan berstatus isolir dipindah ke group ISOLIR.\n• Lease IP dari pool yang salah dibebaskan (pelanggan dapat IP pool yang benar saat reconnect).\n\nProses ini bisa makan waktu untuk pelanggan banyak.', function () {
        document.getElementById('rad-sync-form').submit();
    }, 'Ya, Sinkronkan');
}
</script>
@endpush
@endsection
