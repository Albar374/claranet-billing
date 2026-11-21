@extends('layouts.app')
@section('title', 'RADIUS — Profile')
@section('breadcrumb')
<span class="text-gray-600">RADIUS</span>
<span class="mx-2 text-gray-300">/</span>
<span class="text-gray-600">Profile</span>
@endsection

@section('content')
<div class="space-y-5">

    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Profile RADIUS</h1>
            <p class="text-gray-500 text-sm mt-1">Group RADIUS = padanan Profile PPPoE (rate limit &amp; IP pool per paket).</p>
        </div>
        <button onclick="openProfile()" class="inline-flex items-center gap-2 px-4 py-2.5 bg-blue-600 text-white text-sm font-semibold rounded-xl hover:bg-blue-700">
            <i class="fas fa-plus"></i> Tambah Profile
        </button>
    </div>

    @include('radius._nav')

    {{-- Toolbar: search + filter pool + per halaman --}}
    <form method="GET" class="bg-white rounded-xl shadow-sm border border-gray-100 p-3 flex flex-wrap items-center gap-2">
        <div class="relative flex-1 min-w-[180px] max-w-xs">
            <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-xs"></i>
            <input type="text" name="search" value="{{ $search }}" placeholder="Cari nama profile…"
                   class="w-full pl-8 pr-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
        </div>
        <select name="pool" onchange="this.form.submit()" class="border border-gray-200 rounded-lg text-sm px-2 py-2 bg-white focus:outline-none focus:ring-2 focus:ring-blue-500">
            <option value="">Semua Pool</option>
            @foreach($pools as $pn)
            <option value="{{ $pn }}" @selected($poolFilter === $pn)>{{ $pn }}</option>
            @endforeach
        </select>
        <select name="per_page" onchange="this.form.submit()" class="border border-gray-200 rounded-lg text-sm px-2 py-2 bg-white focus:outline-none focus:ring-2 focus:ring-blue-500">
            @foreach([10,25,50,100] as $n)<option value="{{ $n }}" {{ $perPage==$n ? 'selected' : '' }}>{{ $n }} / hal</option>@endforeach
        </select>
        <button class="px-3 py-2 bg-blue-600 text-white rounded-lg text-sm hover:bg-blue-700"><i class="fas fa-search"></i></button>
        @if($search !== '' || $poolFilter !== '')
        <a href="{{ route('radius.profiles.index') }}" class="text-xs text-gray-500 hover:text-gray-700">Reset</a>
        @endif
    </form>

    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
        {{-- Bar aksi massal --}}
        <div id="rad-bulk-bar" class="hidden items-center gap-2 px-4 py-2.5 border-b border-gray-100 bg-red-50">
            <span class="text-xs text-gray-600"><span id="rad-bulk-count">0</span> dipilih</span>
            <button type="button" id="rad-bulk-delete-btn" class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-lg bg-red-600 text-white hover:bg-red-700">
                <i class="fas fa-trash"></i> Hapus Terpilih
            </button>
        </div>
        <form id="rad-bulk-form" method="POST" action="{{ route('radius.profiles.bulk-delete') }}">
            @csrf
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 text-gray-500 text-xs uppercase">
                        <tr>
                            <th class="px-4 py-3 w-10"><input type="checkbox" id="rad-check-all" class="w-4 h-4 rounded border-gray-300 text-blue-600"></th>
                            <th class="text-left px-4 py-3 font-semibold">Nama Profile (group)</th>
                            <th class="text-left px-4 py-3 font-semibold">Limit (Up / Down)</th>
                            <th class="text-left px-4 py-3 font-semibold">Tipe</th>
                            <th class="text-left px-4 py-3 font-semibold">IP Pool</th>
                            <th class="text-left px-4 py-3 font-semibold">User</th>
                            <th class="text-right px-4 py-3 font-semibold">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse($profiles ?? [] as $p)
                        <tr class="hover:bg-gray-50">
                            <td class="px-4 py-3"><input type="checkbox" name="groupnames[]" value="{{ $p['groupname'] }}" class="rad-check w-4 h-4 rounded border-gray-300 text-blue-600"></td>
                            <td class="px-4 py-3 font-semibold text-gray-800">{{ $p['groupname'] }}</td>
                            <td class="px-4 py-3">
                                @if(($p['limit_up'] ?? '') !== '' || ($p['limit_down'] ?? '') !== '')
                                    <span class="font-mono">{{ $p['limit_up'] ?: '?' }} / {{ $p['limit_down'] ?: '?' }}</span>
                                @else
                                    <span class="text-gray-400">Unlimited</span>
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                @if(($p['limit_mode'] ?? 'upto') === 'burst')
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full bg-orange-100 text-orange-700 text-xs">Burst</span>
                                @elseif(($p['limit_up'] ?? '') !== '')
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full bg-blue-100 text-blue-700 text-xs">Up To</span>
                                @else
                                    <span class="text-gray-400 text-xs">—</span>
                                @endif
                            </td>
                            <td class="px-4 py-3">{{ $p['pool'] ?: '—' }}</td>
                            <td class="px-4 py-3"><span class="inline-flex items-center px-2 py-0.5 rounded-full bg-gray-100 text-gray-600 text-xs">{{ $p['users'] }}</span></td>
                            <td class="px-4 py-3 text-right whitespace-nowrap">
                                <button type="button" class="text-blue-600 hover:text-blue-800 px-2" onclick='openProfile(@json($p))'><i class="fas fa-pen"></i></button>
                                <button type="button" class="text-red-500 hover:text-red-700 px-2" onclick="delProfile('{{ addslashes($p['groupname']) }}')"><i class="fas fa-trash"></i></button>
                            </td>
                        </tr>
                        @empty
                        <tr><td colspan="7" class="px-4 py-10 text-center text-gray-400">{{ $error ? 'Data tidak tersedia.' : (($search !== '' || $poolFilter !== '') ? 'Tidak ada hasil.' : 'Belum ada profile. Klik “Tambah Profile”.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </form>
        @if(!$error && $profiles && $profiles->hasPages())
        <div class="px-4 py-3 border-t border-gray-100">{{ $profiles->withQueryString()->links() }}</div>
        @endif
    </div>
</div>

@include('radius._bulk-scripts')

{{-- Modal --}}
<div id="profile-modal" class="fixed inset-0 bg-black/40 z-50 hidden items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-xl w-full max-w-md">
        <form method="POST" action="{{ route('radius.profiles.save') }}">
            @csrf
            <input type="hidden" name="old_name" id="pf_old">
            <div class="px-6 py-4 border-b border-gray-100 flex items-center justify-between">
                <h3 class="font-bold text-gray-800" id="pf_title">Tambah Profile</h3>
                <button type="button" onclick="closeProfile()" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
            </div>
            <div class="p-6 space-y-4 max-h-[70vh] overflow-y-auto">
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1.5">Nama Profile (group) <span class="text-red-500">*</span></label>
                    <input type="text" name="groupname" id="pf_name" required placeholder="mis. 10MB"
                           class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>

                {{-- Limit maksimum (Up To) --}}
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1.5">Limit Maksimum</label>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <input type="text" name="limit_up" id="pf_lup" placeholder="Up (rx) mis. 10M"
                                   class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                        </div>
                        <div>
                            <input type="text" name="limit_down" id="pf_ldown" placeholder="Down (tx) mis. 10M"
                                   class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                        </div>
                    </div>
                    <p class="text-xs text-gray-400 mt-1">Kosongkan keduanya = <b>Unlimited</b>. Satuan MikroTik: <code>k</code>/<code>M</code> (mis. <code>10M</code>).</p>
                </div>

                {{-- Mode limit --}}
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1.5">Mode</label>
                    <div class="flex gap-2">
                        <label class="flex-1 flex items-center gap-2 px-3 py-2.5 border rounded-xl cursor-pointer text-sm" id="pf_mode_upto_box">
                            <input type="radio" name="limit_mode" value="upto" id="pf_mode_upto" onchange="pfToggleBurst()" checked>
                            <span>Up To <span class="text-gray-400 text-xs">(limit biasa)</span></span>
                        </label>
                        <label class="flex-1 flex items-center gap-2 px-3 py-2.5 border rounded-xl cursor-pointer text-sm" id="pf_mode_burst_box">
                            <input type="radio" name="limit_mode" value="burst" id="pf_mode_burst" onchange="pfToggleBurst()">
                            <span>Burst</span>
                        </label>
                    </div>
                </div>

                {{-- Field burst (muncul saat mode Burst) --}}
                <div id="pf_burst" class="space-y-3 bg-orange-50 border border-orange-100 rounded-xl p-3 hidden">
                    <p class="text-xs text-orange-600">Burst = kecepatan ekstra sementara. Semua wajib diisi (Up &amp; Down).</p>
                    <div>
                        <label class="block text-xs font-semibold text-gray-600 mb-1">Burst Limit (Up / Down)</label>
                        <div class="grid grid-cols-2 gap-3">
                            <input type="text" name="burst_up" id="pf_bup" placeholder="mis. 15M" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm">
                            <input type="text" name="burst_down" id="pf_bdown" placeholder="mis. 15M" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm">
                        </div>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-600 mb-1">Burst Threshold (Up / Down)</label>
                        <div class="grid grid-cols-2 gap-3">
                            <input type="text" name="thresh_up" id="pf_tup" placeholder="mis. 8M" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm">
                            <input type="text" name="thresh_down" id="pf_tdown" placeholder="mis. 8M" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm">
                        </div>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-600 mb-1">Burst Time — detik (Up / Down)</label>
                        <div class="grid grid-cols-2 gap-3">
                            <input type="text" name="time_up" id="pf_wup" placeholder="mis. 8" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm">
                            <input type="text" name="time_down" id="pf_wdown" placeholder="mis. 8" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm">
                        </div>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-600 mb-1">Priority (1–8, opsional)</label>
                        <input type="text" name="priority" id="pf_prio" placeholder="mis. 8" class="w-32 px-3 py-2 border border-gray-300 rounded-lg text-sm">
                    </div>
                </div>

                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1.5">IP Pool (Framed-Pool)</label>
                    <select name="pool" id="pf_pool" class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm bg-white focus:outline-none focus:ring-2 focus:ring-blue-500">
                        <option value="">— Tidak Diset —</option>
                        @foreach($pools as $pn)<option value="{{ $pn }}">{{ $pn }}</option>@endforeach
                    </select>
                </div>
            </div>
            <div class="px-6 py-4 border-t border-gray-100 flex justify-end gap-3">
                <button type="button" onclick="closeProfile()" class="px-5 py-2.5 bg-white text-gray-700 text-sm font-medium rounded-xl border border-gray-200 hover:bg-gray-50">Batal</button>
                <button type="submit" class="px-6 py-2.5 bg-blue-600 text-white text-sm font-semibold rounded-xl hover:bg-blue-700"><i class="fas fa-save mr-1"></i> Simpan</button>
            </div>
        </form>
    </div>
</div>

<form id="pf-del-form" method="POST" action="{{ route('radius.profiles.delete') }}" class="hidden">
    @csrf @method('DELETE')
    <input type="hidden" name="groupname" id="pf_del_name">
</form>

@push('scripts')
<script>
const pfModal = document.getElementById('profile-modal');
function pfSet(id, v) { document.getElementById(id).value = v || ''; }
function pfToggleBurst() {
    const burst = document.getElementById('pf_mode_burst').checked;
    document.getElementById('pf_burst').classList.toggle('hidden', !burst);
    // Sorot pilihan mode yang aktif.
    document.getElementById('pf_mode_upto_box').classList.toggle('border-blue-400', !burst);
    document.getElementById('pf_mode_burst_box').classList.toggle('border-orange-400', burst);
}
function openProfile(p) {
    document.getElementById('pf_title').textContent = p ? 'Edit Profile' : 'Tambah Profile';
    pfSet('pf_old',  p ? p.groupname : '');
    pfSet('pf_name', p ? p.groupname : '');
    pfSet('pf_lup',   p ? p.limit_up   : '');
    pfSet('pf_ldown', p ? p.limit_down : '');
    pfSet('pf_bup',   p ? p.burst_up   : '');
    pfSet('pf_bdown', p ? p.burst_down : '');
    pfSet('pf_tup',   p ? p.thresh_up  : '');
    pfSet('pf_tdown', p ? p.thresh_down: '');
    pfSet('pf_wup',   p ? p.time_up    : '');
    pfSet('pf_wdown', p ? p.time_down  : '');
    pfSet('pf_prio',  p ? p.priority   : '');
    // Mode
    const burst = p && p.limit_mode === 'burst';
    document.getElementById('pf_mode_burst').checked = burst;
    document.getElementById('pf_mode_upto').checked  = !burst;
    pfToggleBurst();
    // Pool
    const pool = document.getElementById('pf_pool');
    const val = p ? (p.pool || '') : '';
    if (val && ![...pool.options].some(o => o.value === val)) pool.add(new Option(val + ' (tersimpan)', val));
    pool.value = val;
    pfModal.classList.remove('hidden'); pfModal.classList.add('flex');
}
function closeProfile() { pfModal.classList.add('hidden'); pfModal.classList.remove('flex'); }
function delProfile(name) {
    confirmDialog('Hapus profile "' + name + '"? Atribut group & pemetaan user ke group ini akan dihapus.', function () {
        document.getElementById('pf_del_name').value = name;
        document.getElementById('pf-del-form').submit();
    }, 'Ya, Hapus');
}
</script>
@endpush
@endsection
