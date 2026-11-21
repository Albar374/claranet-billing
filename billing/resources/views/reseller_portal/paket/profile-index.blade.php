@extends('layouts.reseller-portal')
@section('title', 'Profile Mikrotik')
@section('header', 'Profile Mikrotik')
@section('content')
<div class="space-y-4">
    @if(session('success'))<div class="px-4 py-2.5 bg-green-50 border border-green-200 text-green-700 text-sm rounded-xl">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="px-4 py-2.5 bg-red-50 border border-red-200 text-red-700 text-sm rounded-xl">{{ session('error') }}</div>@endif

    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-xl font-bold text-gray-800">Profile Mikrotik (PPPoE)</h1>
            <p class="text-xs text-gray-500 mt-1">Profile rate-limit untuk PPPoE pelanggan Anda.</p>
        </div>
        <div class="flex gap-2">
            <form method="POST" action="{{ route('reseller.paket.profile.sync') }}" onsubmit="return confirm('Sync semua profile aktif ke MikroTik Anda?')">@csrf
                <button class="inline-flex items-center gap-2 px-4 py-2 bg-purple-600 text-white text-sm font-medium rounded-xl hover:bg-purple-700"><i class="fas fa-arrows-rotate"></i> Sync ke MikroTik</button>
            </form>
            <button type="button" onclick="openAddProfile()" class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700"><i class="fas fa-plus"></i> Tambah</button>
        </div>
    </div>

    <div class="px-4 py-2.5 bg-blue-50 border border-blue-200 rounded-xl text-xs text-blue-800 flex items-start gap-2">
        <i class="fas fa-info-circle mt-0.5"></i>
        <span>Tambah/edit/hapus profile akan dikirim sebagai <b>permintaan</b> ke admin. Data baru tersimpan setelah admin menyetujui.</span>
    </div>

    @if(!empty($pendingNew) && count($pendingNew) > 0)
    <div class="bg-amber-50 border border-amber-200 rounded-xl p-3 space-y-1.5">
        <p class="text-xs font-semibold text-amber-700"><i class="fas fa-clock mr-1"></i>{{ count($pendingNew) }} permintaan tambah profile menunggu approval admin:</p>
        @foreach($pendingNew as $pn)
        <p class="text-xs text-amber-700 pl-4">• <b>{{ $pn->new_data['name'] ?? '—' }}</b> — {{ $pn->new_data['rate_limit_up'] ?? '—' }}/{{ $pn->new_data['rate_limit_down'] ?? '—' }} <span class="text-amber-500">({{ $pn->created_at->diffForHumans() }})</span></p>
        @endforeach
    </div>
    @endif

    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
        <div class="overflow-x-auto"><table class="w-full text-sm">
            <thead class="bg-gray-50 text-gray-500 text-xs uppercase"><tr>
                <th class="px-4 py-2 text-left">Nama</th><th class="px-4 py-2 text-left">Rate Up/Down</th>
                <th class="px-4 py-2 text-left">Burst</th><th class="px-4 py-2 text-left">Pool (Remote)</th>
                <th class="px-4 py-2 text-center">Status</th><th class="px-4 py-2 text-center">Aksi</th>
            </tr></thead>
            <tbody class="divide-y divide-gray-100">
                @forelse($profiles as $p)
                @php
                    $isIsolir   = is_null($p->reseller_id) && \App\Services\IsolirSyncService::isIsolirName((string) $p->name);
                    $isOfficial = is_null($p->reseller_id) && !$isIsolir;   // admin-owned, dipakai paket official
                    $isSystem   = $isIsolir || $isOfficial;
                    $pend       = $isSystem ? null : ($pendingMap[$p->id] ?? null);
                @endphp
                <tr class="hover:bg-gray-50 {{ $pend ? 'bg-amber-50/40' : '' }} {{ $isIsolir ? 'bg-rose-50/40' : '' }} {{ $isOfficial ? 'bg-emerald-50/30' : '' }}">
                    <td class="px-4 py-2 font-mono font-medium">
                        {{ $p->name }}
                        @if($isIsolir)<span class="ml-1.5 px-1.5 py-0.5 text-[9px] rounded-full bg-rose-100 text-rose-700 font-bold uppercase normal-case"><i class="fas fa-lock"></i> Sistem</span>@endif
                        @if($isOfficial)<span class="ml-1.5 px-1.5 py-0.5 text-[9px] rounded-full bg-emerald-100 text-emerald-700 font-bold uppercase normal-case"><i class="fas fa-certificate"></i> Official</span>@endif
                        @if($p->description)<div class="text-[10px] text-gray-400 normal-case">{{ $p->description }}</div>@endif
                        @if($isIsolir)<div class="text-[10px] text-rose-600 mt-0.5 normal-case italic">Profile sistem dari admin — auto-sync ke MikroTik Anda untuk skema isolir pelanggan.</div>@endif
                        @if($isOfficial)<div class="text-[10px] text-emerald-700 mt-0.5 normal-case italic">Profile dari Paket Official admin — auto-sync ke MikroTik Anda.</div>@endif
                        @if($pend)<div class="mt-1"><span class="px-1.5 py-0.5 text-[9px] rounded-full bg-amber-100 text-amber-700 font-semibold normal-case"><i class="fas fa-clock"></i> Pending {{ ucfirst($pend['action']) }}</span></div>@endif
                    </td>
                    <td class="px-4 py-2 font-mono text-xs">{{ $p->rate_limit_up }} / {{ $p->rate_limit_down }}</td>
                    <td class="px-4 py-2 font-mono text-xs">@if($p->burst_limit_up || $p->burst_limit_down){{ $p->burst_limit_up ?: '0' }}/{{ $p->burst_limit_down ?: '0' }}@else<span class="text-gray-400">—</span>@endif</td>
                    <td class="px-4 py-2 font-mono text-xs">{{ $p->remote_address ?? '—' }}</td>
                    <td class="px-4 py-2 text-center">@if($p->is_active)<span class="px-2 py-0.5 text-[10px] rounded-full bg-green-100 text-green-700">Aktif</span>@else<span class="px-2 py-0.5 text-[10px] rounded-full bg-gray-100 text-gray-600">Nonaktif</span>@endif</td>
                    <td class="px-4 py-2 text-center">
                        @if($isIsolir)
                        <span class="inline-flex items-center gap-1 text-[10px] text-rose-600 italic"><i class="fas fa-lock"></i> read-only</span>
                        @elseif($isOfficial)
                        <span class="inline-flex items-center gap-1 text-[10px] text-emerald-700 italic"><i class="fas fa-lock"></i> read-only</span>
                        @elseif($pend)
                        <span class="text-[10px] text-amber-600 italic">menunggu admin</span>
                        @else
                        <button type="button" onclick="openEditProfile({{ $p->id }})" class="px-2 py-1 text-xs bg-amber-50 text-amber-700 rounded"><i class="fas fa-edit"></i></button>
                        <form method="POST" action="{{ route('reseller.paket.profile.destroy', $p) }}" class="inline" onsubmit="return confirm('Ajukan hapus profile {{ $p->name }} ke admin?')">@csrf @method('DELETE')<button class="px-2 py-1 text-xs bg-red-50 text-red-600 rounded"><i class="fas fa-trash"></i></button></form>
                        @endif
                    </td>
                </tr>
                @empty
                <tr><td colspan="6" class="px-4 py-10 text-center text-gray-400 text-sm">Belum ada profile.</td></tr>
                @endforelse
            </tbody>
        </table></div>
    </div>
</div>

{{-- ═══ MODAL TAMBAH/EDIT PROFILE ═══ --}}
<div id="modal-profile" class="hidden fixed inset-0 flex items-center justify-center p-4" style="z-index:9999;background:rgba(0,0,0,0.5)">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-3xl max-h-[92vh] flex flex-col">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100">
            <h3 id="prof-form-title" class="font-bold text-gray-800"><i class="fas fa-sliders mr-2 text-blue-600"></i>Tambah Profile PPPoE</h3>
            <button onclick="closeProfile()" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
        </div>
        <div class="overflow-y-auto flex-1">
        <form id="profile-form" method="POST" action="{{ route('reseller.paket.profile.store') }}" class="p-6 space-y-5">
            @csrf
            <span id="prof-method"></span>

            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Nama Profile <span class="text-red-500">*</span></label>
                <input type="text" name="name" id="f_name" required class="w-full px-3 py-2.5 border border-gray-300 rounded-xl text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-500" placeholder="paket-10mbps">
                <p class="text-xs text-gray-400 mt-1">Harus sama persis dengan nama profile di MikroTik Anda.</p>
            </div>

            {{-- Max Limit --}}
            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Max Limit <span class="text-red-500">*</span><span class="ml-1 text-xs font-normal text-gray-400">— kecepatan maksimal</span></label>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <span class="text-xs text-gray-500 mb-1 block">Upload (Tx)</span>
                        <div class="flex rounded-xl overflow-hidden border border-gray-300 focus-within:ring-2 focus-within:ring-blue-500">
                            <input type="text" name="rate_limit_up" id="f_up" required class="flex-1 px-3 py-2.5 text-sm font-mono focus:outline-none" placeholder="10M">
                            <span class="px-3 py-2.5 bg-gray-50 text-gray-500 text-xs border-l border-gray-300">Tx</span>
                        </div>
                    </div>
                    <div>
                        <span class="text-xs text-gray-500 mb-1 block">Download (Rx)</span>
                        <div class="flex rounded-xl overflow-hidden border border-gray-300 focus-within:ring-2 focus-within:ring-blue-500">
                            <input type="text" name="rate_limit_down" id="f_down" required class="flex-1 px-3 py-2.5 text-sm font-mono focus:outline-none" placeholder="10M">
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
                            <input type="text" name="burst_limit_up" id="f_burst_up" required class="flex-1 px-3 py-2 text-sm font-mono focus:outline-none" placeholder="20M">
                            <span class="px-3 py-2 bg-orange-50 text-gray-500 text-xs border-l border-orange-200">Tx</span>
                        </div>
                    </div>
                    <div><span class="text-xs text-gray-600 mb-1 block">Burst Limit Download <span class="text-red-500">*</span></span>
                        <div class="flex rounded-xl overflow-hidden border border-orange-200 bg-white focus-within:ring-2 focus-within:ring-orange-400">
                            <input type="text" name="burst_limit_down" id="f_burst_down" required class="flex-1 px-3 py-2 text-sm font-mono focus:outline-none" placeholder="20M">
                            <span class="px-3 py-2 bg-orange-50 text-gray-500 text-xs border-l border-orange-200">Rx</span>
                        </div>
                    </div>
                    <div><span class="text-xs text-gray-600 mb-1 block">Burst Threshold Upload <span class="text-red-500">*</span></span>
                        <div class="flex rounded-xl overflow-hidden border border-orange-200 bg-white focus-within:ring-2 focus-within:ring-orange-400">
                            <input type="text" name="burst_threshold_up" id="f_thresh_up" required class="flex-1 px-3 py-2 text-sm font-mono focus:outline-none" placeholder="8M">
                            <span class="px-3 py-2 bg-orange-50 text-gray-500 text-xs border-l border-orange-200">Tx</span>
                        </div>
                    </div>
                    <div><span class="text-xs text-gray-600 mb-1 block">Burst Threshold Download <span class="text-red-500">*</span></span>
                        <div class="flex rounded-xl overflow-hidden border border-orange-200 bg-white focus-within:ring-2 focus-within:ring-orange-400">
                            <input type="text" name="burst_threshold_down" id="f_thresh_down" required class="flex-1 px-3 py-2 text-sm font-mono focus:outline-none" placeholder="8M">
                            <span class="px-3 py-2 bg-orange-50 text-gray-500 text-xs border-l border-orange-200">Rx</span>
                        </div>
                    </div>
                    <div class="col-span-2"><span class="text-xs text-gray-600 mb-1 block">Burst Time (detik) <span class="text-red-500">*</span></span>
                        <div class="flex rounded-xl overflow-hidden border border-orange-200 bg-white focus-within:ring-2 focus-within:ring-orange-400 max-w-[180px]">
                            <input type="text" name="burst_time" id="f_burst_time" required class="flex-1 px-3 py-2 text-sm font-mono focus:outline-none" placeholder="8">
                            <span class="px-3 py-2 bg-orange-50 text-gray-500 text-xs border-l border-orange-200">detik</span>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Priority & Limit At --}}
            <div class="border border-indigo-100 bg-indigo-50/50 rounded-xl p-4 space-y-3">
                <p class="text-xs font-semibold text-indigo-700 flex items-center gap-2"><i class="fas fa-layer-group"></i> Priority & Limit At <span class="font-normal text-indigo-500">— antrian dan bandwidth minimum</span></p>
                <div class="grid grid-cols-2 gap-3">
                    <div><span class="text-xs text-gray-600 mb-1 block">Priority <span class="text-red-500">*</span> <span class="text-gray-400 font-normal ml-1">1 = tertinggi, 8 = terendah</span></span>
                        <select name="priority" id="f_priority" required class="w-full px-3 py-2.5 border border-indigo-200 rounded-xl text-sm font-mono focus:outline-none focus:ring-2 focus:ring-indigo-400 bg-white">
                            @for($i=1; $i<=8; $i++)<option value="{{ $i }}" @if($i===8) selected @endif>{{ $i }}@if($i===1) — Tertinggi @elseif($i===8) — Terendah (default) @endif</option>@endfor
                        </select>
                    </div>
                    <div></div>
                    <div><span class="text-xs text-gray-600 mb-1 block">Limit At Upload <span class="text-red-500">*</span> <span class="text-gray-400 font-normal">(min)</span></span>
                        <div class="flex rounded-xl overflow-hidden border border-indigo-200 bg-white focus-within:ring-2 focus-within:ring-indigo-400">
                            <input type="text" name="limit_at_up" id="f_limit_at_up" required class="flex-1 px-3 py-2 text-sm font-mono focus:outline-none" placeholder="1M">
                            <span class="px-3 py-2 bg-indigo-50 text-gray-500 text-xs border-l border-indigo-200">Tx</span>
                        </div>
                    </div>
                    <div><span class="text-xs text-gray-600 mb-1 block">Limit At Download <span class="text-red-500">*</span> <span class="text-gray-400 font-normal">(min)</span></span>
                        <div class="flex rounded-xl overflow-hidden border border-indigo-200 bg-white focus-within:ring-2 focus-within:ring-indigo-400">
                            <input type="text" name="limit_at_down" id="f_limit_at_down" required class="flex-1 px-3 py-2 text-sm font-mono focus:outline-none" placeholder="1M">
                            <span class="px-3 py-2 bg-indigo-50 text-gray-500 text-xs border-l border-indigo-200">Rx</span>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Alamat & Pool --}}
            <div class="grid grid-cols-2 gap-3">
                <div><label class="block text-sm font-semibold text-gray-700 mb-1.5">Local Address <span class="text-red-500">*</span></label>
                    <input type="text" name="local_address" id="f_local" required class="w-full px-3 py-2.5 border border-gray-300 rounded-xl text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-500" placeholder="Kosongkan jika default">
                </div>
                <div><label class="block text-sm font-semibold text-gray-700 mb-1.5">Remote Address / Pool <span class="text-red-500">*</span></label>
                    @php $poolNames = ($ipPools ?? collect())->pluck('name')->unique()->values(); @endphp
                    <div class="flex items-center gap-1.5">
                        <select name="remote_address" id="f_remote" required class="flex-1 px-3 py-2.5 border border-gray-300 rounded-xl text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                            <option value="">— Pilih Pool —</option>
                            @foreach($poolNames as $pn)<option value="{{ $pn }}">{{ $pn }}</option>@endforeach
                        </select>
                        <button type="button" onclick="openPoolQuickModal()" title="Tambah IP Pool baru"
                                class="flex-shrink-0 w-9 h-9 flex items-center justify-center bg-blue-50 hover:bg-blue-100 text-blue-600 border border-blue-200 rounded-xl transition-colors">
                            <i class="fas fa-plus text-xs"></i>
                        </button>
                    </div>
                </div>
                <div><label class="block text-sm font-semibold text-gray-700 mb-1.5">DNS 1</label>
                    <input type="text" name="dns_1" id="f_dns_1" value="103.250.14.251" class="w-full px-3 py-2.5 border border-gray-300 rounded-xl text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-500" placeholder="103.250.14.251">
                </div>
                <div><label class="block text-sm font-semibold text-gray-700 mb-1.5">DNS 2 <span class="text-gray-400 text-xs font-normal">(opsional)</span></label>
                    <input type="text" name="dns_2" id="f_dns_2" value="103.250.14.252" class="w-full px-3 py-2.5 border border-gray-300 rounded-xl text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-500" placeholder="103.250.14.252">
                </div>
                <div><label class="block text-sm font-semibold text-gray-700 mb-1.5">Session Timeout <span class="text-red-500">*</span></label>
                    <input type="text" name="session_timeout" id="f_session" required class="w-full px-3 py-2.5 border border-gray-300 rounded-xl text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-500" placeholder="0 = unlimited, e.g. 1d">
                </div>
                <div><label class="block text-sm font-semibold text-gray-700 mb-1.5">Idle Timeout <span class="text-red-500">*</span></label>
                    <input type="text" name="idle_timeout" id="f_idle" required class="w-full px-3 py-2.5 border border-gray-300 rounded-xl text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-500" placeholder="0 = unlimited">
                </div>
            </div>

            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Deskripsi</label>
                <input type="text" name="description" id="f_desc" class="w-full px-3 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500" placeholder="Keterangan opsional">
            </div>

            {{-- Rate-limit preview --}}
            <div class="bg-gray-900 rounded-xl px-4 py-3">
                <p class="text-xs text-gray-400 mb-1 font-mono uppercase tracking-wider">MikroTik rate-limit preview</p>
                <p id="rl-preview" class="text-sm text-green-400 font-mono break-all">—</p>
            </div>

            <div class="flex items-center gap-3 p-3 bg-gray-50 rounded-xl">
                <input type="checkbox" name="is_active" id="f_active" value="1" class="w-4 h-4 text-blue-600 rounded" checked>
                <label for="f_active" class="text-sm font-medium text-gray-700">Profile Aktif</label>
            </div>

            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="closeProfile()" class="px-4 py-2 text-sm text-gray-600 border border-gray-200 rounded-xl hover:bg-gray-50">Batal</button>
                <button type="submit" class="px-5 py-2 text-sm rounded-xl font-semibold text-white bg-blue-600 hover:opacity-90">
                    <i class="fas fa-save mr-1"></i><span id="prof-submit-label">Simpan Profile</span>
                </button>
            </div>
        </form>
        </div>
    </div>
</div>

@push('scripts')
<script>
const PROFILES = @json($profiles->keyBy('id'));
const PROF_ROUTES = {
    store: '{{ route('reseller.paket.profile.store') }}',
    @foreach($profiles as $p){{ $p->id }}: '{{ route('reseller.paket.profile.update', $p) }}',@endforeach
};
const PROFILE_FIELDS = ['name','rate_limit_up','rate_limit_down','burst_limit_up','burst_limit_down','burst_threshold_up','burst_threshold_down','burst_time','priority','limit_at_up','limit_at_down','local_address','remote_address','dns_1','dns_2','session_timeout','idle_timeout','description'];
const PROFILE_FIELD_IDS = {
    name:'f_name', rate_limit_up:'f_up', rate_limit_down:'f_down',
    burst_limit_up:'f_burst_up', burst_limit_down:'f_burst_down',
    burst_threshold_up:'f_thresh_up', burst_threshold_down:'f_thresh_down',
    burst_time:'f_burst_time', priority:'f_priority',
    limit_at_up:'f_limit_at_up', limit_at_down:'f_limit_at_down',
    local_address:'f_local', remote_address:'f_remote',
    dns_1:'f_dns_1', dns_2:'f_dns_2',
    session_timeout:'f_session', idle_timeout:'f_idle', description:'f_desc',
};

function buildRateLimit() {
    const v = id => document.getElementById(PROFILE_FIELD_IDS[id])?.value?.trim() || '';
    const up = v('rate_limit_up'), dn = v('rate_limit_down');
    if (!up && !dn) { document.getElementById('rl-preview').textContent = '—'; return; }
    let s = `${up}/${dn}`;
    const hasBurst = v('burst_limit_up') || v('burst_limit_down');
    const hasPrio  = v('priority');
    const hasLA    = v('limit_at_up') || v('limit_at_down');
    if (hasBurst || hasPrio || hasLA) {
        const bUp = v('burst_limit_up') || '0', bDn = v('burst_limit_down') || '0';
        const tUp = v('burst_threshold_up') || '0', tDn = v('burst_threshold_down') || '0';
        const bt  = v('burst_time') || '0';
        s += ` ${bUp}/${bDn} ${tUp}/${tDn} ${bt}/${bt}`;
    }
    if (hasPrio || hasLA) s += ' ' + (v('priority') || '8');
    if (hasLA) s += ` ${v('limit_at_up') || '0'}/${v('limit_at_down') || '0'}`;
    document.getElementById('rl-preview').textContent = s;
}
['f_up','f_down','f_burst_up','f_burst_down','f_thresh_up','f_thresh_down','f_burst_time','f_priority','f_limit_at_up','f_limit_at_down'].forEach(id => {
    const el = document.getElementById(id); if (el) el.addEventListener('input', buildRateLimit);
});

function openAddProfile() {
    document.getElementById('prof-form-title').innerHTML = '<i class="fas fa-sliders mr-2 text-blue-600"></i>Tambah Profile PPPoE';
    document.getElementById('prof-submit-label').textContent = 'Simpan Profile';
    document.getElementById('profile-form').action = PROF_ROUTES.store;
    document.getElementById('prof-method').innerHTML = '';
    PROFILE_FIELDS.forEach(f => { const el = document.getElementById(PROFILE_FIELD_IDS[f]); if (el) el.value = ''; });
    document.getElementById('f_active').checked = true;
    buildRateLimit();
    document.getElementById('modal-profile').classList.remove('hidden');
}
function openEditProfile(id) {
    const p = PROFILES[id]; if (!p) return;
    document.getElementById('prof-form-title').innerHTML = '<i class="fas fa-edit mr-2 text-blue-600"></i>Edit Profile';
    document.getElementById('prof-submit-label').textContent = 'Simpan Perubahan';
    document.getElementById('profile-form').action = PROF_ROUTES[id];
    document.getElementById('prof-method').innerHTML = '<input type="hidden" name="_method" value="PUT">';
    PROFILE_FIELDS.forEach(f => { const el = document.getElementById(PROFILE_FIELD_IDS[f]); if (el) el.value = p[f] ?? ''; });
    document.getElementById('f_active').checked = !!p.is_active;
    buildRateLimit();
    document.getElementById('modal-profile').classList.remove('hidden');
}
function closeProfile() { document.getElementById('modal-profile').classList.add('hidden'); }

// ── Quick Add IP Pool ────────────────────────────────────────────────────────
function openPoolQuickModal() {
    ['qp_name','qp_ranges','qp_comment'].forEach(id => document.getElementById(id).value = '');
    document.getElementById('qp_error').classList.add('hidden');
    document.getElementById('modal-pool-quick').classList.remove('hidden');
    setTimeout(() => document.getElementById('qp_name').focus(), 50);
}
function closePoolQuickModal() { document.getElementById('modal-pool-quick').classList.add('hidden'); }
async function submitPoolQuick(e) {
    e.preventDefault();
    const btn = document.getElementById('qp_submit');
    const errEl = document.getElementById('qp_error');
    const label = btn.querySelector('span');
    btn.disabled = true; label.textContent = 'Mengirim...';
    errEl.classList.add('hidden');
    const fd = new FormData(e.target);
    try {
        const res = await fetch('{{ route("reseller.paket.pool.store") }}', {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json' },
            body: fd,
        });
        const json = await res.json();
        if (res.ok && json.success) {
            const sel = document.getElementById('f_remote');
            if (![...sel.options].some(o => o.value === json.name)) {
                sel.add(new Option(json.name, json.name));
            }
            sel.value = json.name;
            closePoolQuickModal();
            if (json.pending) alert('Permintaan IP Pool dikirim ke admin untuk persetujuan. Pool akan tersedia setelah disetujui.');
        } else {
            const msg = json.errors ? Object.values(json.errors).flat().join(' ') : (json.message || 'Terjadi kesalahan.');
            errEl.textContent = msg; errEl.classList.remove('hidden');
        }
    } catch {
        errEl.textContent = 'Terjadi kesalahan jaringan.'; errEl.classList.remove('hidden');
    } finally {
        btn.disabled = false; label.textContent = 'Kirim';
    }
}
</script>

{{-- Mini Modal: Tambah IP Pool --}}
<div id="modal-pool-quick" class="hidden fixed inset-0 flex items-center justify-center p-4" style="z-index:10002;background:rgba(0,0,0,0.45)">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-sm">
        <div class="flex items-center justify-between px-5 py-3.5 border-b border-gray-100">
            <h3 class="font-bold text-gray-800 text-sm"><i class="fas fa-network-wired mr-2 text-blue-600"></i>Tambah IP Pool</h3>
            <button type="button" onclick="closePoolQuickModal()" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
        </div>
        <form onsubmit="submitPoolQuick(event)" class="p-5 space-y-3">
            <p class="text-xs text-amber-600 bg-amber-50 border border-amber-200 px-3 py-2 rounded-lg">
                <i class="fas fa-info-circle mr-1"></i>Permintaan pool akan dikirim ke admin untuk persetujuan.
            </p>
            <div>
                <label class="block text-xs font-semibold text-gray-600 mb-1">Nama Pool <span class="text-red-500">*</span></label>
                <input type="text" id="qp_name" name="name" required
                       class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-500"
                       placeholder="contoh: pool-pelanggan">
            </div>
            <div>
                <label class="block text-xs font-semibold text-gray-600 mb-1">Ranges <span class="text-red-500">*</span></label>
                <input type="text" id="qp_ranges" name="ranges" required
                       class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-500"
                       placeholder="192.168.1.100-192.168.1.200">
            </div>
            <div>
                <label class="block text-xs font-semibold text-gray-600 mb-1">Keterangan</label>
                <input type="text" id="qp_comment" name="comment"
                       class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                       placeholder="Opsional">
            </div>
            <div id="qp_error" class="hidden text-xs text-red-600 bg-red-50 border border-red-200 px-3 py-2 rounded-lg"></div>
            <div class="flex justify-end gap-2 pt-1">
                <button type="button" onclick="closePoolQuickModal()"
                        class="px-3 py-1.5 text-sm text-gray-600 bg-gray-100 hover:bg-gray-200 rounded-lg">Batal</button>
                <button type="submit" id="qp_submit"
                        class="px-4 py-1.5 text-sm font-medium text-white bg-blue-600 hover:bg-blue-700 rounded-lg flex items-center gap-1.5">
                    <i class="fas fa-paper-plane text-xs"></i><span>Kirim</span>
                </button>
            </div>
        </form>
    </div>
</div>
@endpush
@endsection
