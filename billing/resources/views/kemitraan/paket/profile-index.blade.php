@extends('layouts.app')
@section('title', 'Profile Mikrotik Reseller')
@section('breadcrumb')<span class="text-gray-400">Kemitraan / Paket / Profile Mikrotik</span>@endsection
@section('content')
@php
    // Propagate konteks Perusahaan B di semua form action + filter
    $cParam = request()->query('c') === 'b' ? '?c=b' : '';
    $isB    = $cParam !== '';
@endphp
<div class="space-y-4">
    @if(session('success'))<div class="px-4 py-2.5 bg-green-50 border border-green-200 text-green-700 text-sm rounded-xl">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="px-4 py-2.5 bg-red-50 border border-red-200 text-red-700 text-sm rounded-xl">{{ session('error') }}</div>@endif

    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-xl font-bold text-gray-800">Profile Mikrotik Reseller</h1>
            <p class="text-xs text-gray-500 mt-1">Profile PPPoE milik reseller. Sinkronisasi push ke MikroTik milik reseller terpilih.</p>
        </div>
        <div class="flex gap-2 flex-wrap">
            <form id="profile-sync-form" method="POST" action="{{ route('kemitraan.paket.profile.sync') . $cParam }}" class="flex gap-2"
                  onsubmit="return profileSyncConfirm(this);">
                @csrf
                @if($isB)<input type="hidden" name="c" value="b">@endif
                <select id="profile-sync-reseller" name="reseller_id" class="px-3 py-2 border rounded-lg text-sm bg-white">
                    <option value="">— Semua Reseller —</option>
                    @foreach($resellers as $r)<option value="{{ $r->id }}" @selected($resellerId == $r->id)>{{ $r->name }}</option>@endforeach
                </select>
                <button type="submit" id="profile-sync-btn"
                        class="inline-flex items-center gap-2 px-4 py-2 bg-purple-600 text-white text-sm font-medium rounded-xl hover:bg-purple-700 disabled:opacity-60 disabled:cursor-not-allowed">
                    <i class="fas fa-arrows-rotate"></i> <span id="profile-sync-label">Sync ke MikroTik</span>
                </button>
            </form>
            <button type="button" onclick="document.getElementById('modal-import-profile').classList.remove('hidden')"
                    style="background-color:#d97706;color:#fff;"
                    class="inline-flex items-center gap-2 px-4 py-2 text-sm font-medium rounded-xl hover:opacity-90 transition-opacity">
                <i class="fas fa-file-csv"></i> Import / Export
            </button>
            <button type="button" onclick="openAddProfile()" class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700"><i class="fas fa-plus"></i> Tambah</button>
        </div>
    </div>

    {{-- Filter + Search --}}
    <form method="GET" action="{{ route('kemitraan.paket.profile.index') }}" class="bg-white rounded-xl shadow-sm border border-gray-100 p-3 flex flex-wrap gap-2 items-center">
        @if($isB)<input type="hidden" name="c" value="b">@endif
        <div class="flex items-center gap-2 flex-1 min-w-[240px]">
            <i class="fas fa-search text-gray-400 text-xs"></i>
            <input type="text" name="q" value="{{ $search ?? '' }}"
                   placeholder="Cari nama profile / rate / pool / deskripsi / reseller…"
                   class="flex-1 px-3 py-1.5 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-400">
        </div>
        <select name="reseller_id" onchange="this.form.submit()" class="px-3 py-1.5 border border-gray-200 rounded-lg text-sm bg-white">
            <option value="">— Semua Reseller —</option>
            @foreach($resellers as $r)<option value="{{ $r->id }}" @selected($resellerId == $r->id)>{{ $r->name }}</option>@endforeach
        </select>
        <select name="status" onchange="this.form.submit()" class="px-3 py-1.5 border border-gray-200 rounded-lg text-sm bg-white">
            <option value="">— Semua Status —</option>
            <option value="active"   @selected(($status ?? '') === 'active')>Aktif</option>
            <option value="inactive" @selected(($status ?? '') === 'inactive')>Nonaktif</option>
        </select>
        <select name="per_page" onchange="this.form.submit()" class="px-3 py-1.5 border border-gray-200 rounded-lg text-sm bg-white">
            @foreach([10, 15, 25, 50, 100] as $n)
            <option value="{{ $n }}" @selected(($perPage ?? 15) == $n)>{{ $n }} / halaman</option>
            @endforeach
        </select>
        <button type="submit" class="px-3 py-1.5 bg-blue-600 text-white text-sm rounded-lg hover:bg-blue-700"><i class="fas fa-filter"></i> Filter</button>
        @if(($search ?? '') !== '' || $resellerId || ($status ?? '') !== '')
        <a href="{{ route('kemitraan.paket.profile.index') . $cParam }}" class="px-3 py-1.5 bg-gray-100 text-gray-600 text-sm rounded-lg hover:bg-gray-200">Reset</a>
        @endif
        <span class="text-xs text-gray-400 ml-auto">{{ $profiles->total() }} profile ditemukan</span>
    </form>

    {{-- Bulk delete form (always in DOM, hidden) --}}
    <form id="profile-bulk-form" method="POST" action="{{ route('kemitraan.paket.profile.bulk-destroy') . $cParam }}" class="hidden"
          onsubmit="return confirm('Hapus ' + document.querySelectorAll('#profile-bulk-form input[name=\'ids[]\']').length + ' profile terpilih? Profile ISOLIR & milik admin akan diabaikan. Profile akan dihapus juga dari MikroTik reseller.')">
        @csrf
        @if($isB)<input type="hidden" name="c" value="b">@endif
    </form>

    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden" x-data="profileBulkSelect({{ $profiles->pluck('id')->toJson() }})">
        {{-- Bulk action bar --}}
        <div x-show="selected.length > 0" x-cloak x-transition
             class="flex items-center justify-between px-4 py-2.5 bg-blue-50 border-b border-blue-100">
            <div class="flex items-center gap-3">
                <span class="text-sm font-medium text-blue-700"><span x-text="selected.length"></span> profile dipilih</span>
                <button type="button" @click="selected = []" class="text-xs text-blue-500 hover:text-blue-700 underline">Batal pilih</button>
            </div>
            <button type="button" @click="submitBulkDelete()"
                    class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-red-600 text-white text-xs font-medium rounded-lg hover:bg-red-700">
                <i class="fas fa-trash text-[10px]"></i> Hapus Terpilih
            </button>
        </div>

        <div class="overflow-x-auto"><table class="w-full text-sm">
            <thead class="bg-gray-50 text-gray-500 text-xs uppercase"><tr>
                <th class="px-3 py-2 text-center w-10">
                    <input type="checkbox" :checked="selectAll" @change="toggleAll($event.target.checked)"
                           class="w-4 h-4 rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                </th>
                <th class="px-4 py-2 text-left">Reseller</th><th class="px-4 py-2 text-left">Nama</th>
                <th class="px-4 py-2 text-left">Rate Up/Down</th><th class="px-4 py-2 text-left">Burst</th>
                <th class="px-4 py-2 text-left">Pool (Remote)</th><th class="px-4 py-2 text-center">Status</th>
                <th class="px-4 py-2 text-center">Aksi</th>
            </tr></thead>
            <tbody class="divide-y divide-gray-100">
                {{-- ISOLIR system profile — read-only, auto push ke semua reseller --}}
                @if(isset($isolirProfile) && $isolirProfile)
                <tr style="background:#fef3c7" title="Profile ISOLIR sistem — otomatis di-sync ke semua MikroTik reseller">
                    <td class="px-3 py-2 text-center text-amber-500"><i class="fas fa-shield-halved" title="Sistem"></i></td>
                    <td class="px-4 py-2 text-xs">
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wide" style="background:#fde68a;color:#92400e">Sistem · Semua Reseller</span>
                    </td>
                    <td class="px-4 py-2 font-mono font-bold text-amber-900">{{ $isolirProfile->name }}<div class="text-[10px] text-amber-600 normal-case">Profile isolir sistem — auto-sync ke semua Mikrotik reseller</div></td>
                    <td class="px-4 py-2 font-mono text-xs text-amber-900">{{ $isolirProfile->rate_limit_up }} / {{ $isolirProfile->rate_limit_down }}</td>
                    <td class="px-4 py-2 font-mono text-xs text-amber-700">@if($isolirProfile->burst_limit_up || $isolirProfile->burst_limit_down){{ $isolirProfile->burst_limit_up ?: '0' }}/{{ $isolirProfile->burst_limit_down ?: '0' }}@else—@endif</td>
                    <td class="px-4 py-2 font-mono text-xs text-amber-900">{{ $isolirProfile->remote_address ?? '—' }}</td>
                    <td class="px-4 py-2 text-center"><span class="px-2 py-0.5 text-[10px] rounded-full" style="background:#fde68a;color:#92400e">Sistem</span></td>
                    <td class="px-4 py-2 text-center text-amber-400">
                        <i class="fas fa-lock" title="Sistem — tidak bisa diubah dari kemitraan"></i>
                    </td>
                </tr>
                @endif
                @forelse($profiles as $p)
                <tr class="hover:bg-gray-50">
                    <td class="px-3 py-2 text-center">
                        <input type="checkbox" :checked="isSelected({{ $p->id }})"
                               @change="toggle({{ $p->id }})"
                               class="w-4 h-4 rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                    </td>
                    <td class="px-4 py-2 text-xs"><span class="px-2 py-0.5 rounded-full bg-blue-100 text-blue-700">{{ $p->reseller?->name ?? '—' }}</span></td>
                    <td class="px-4 py-2 font-mono font-medium">{{ $p->name }}@if($p->description)<div class="text-[10px] text-gray-400 normal-case">{{ $p->description }}</div>@endif</td>
                    <td class="px-4 py-2 font-mono text-xs">{{ $p->rate_limit_up }} / {{ $p->rate_limit_down }}</td>
                    <td class="px-4 py-2 font-mono text-xs">@if($p->burst_limit_up || $p->burst_limit_down){{ $p->burst_limit_up ?: '0' }}/{{ $p->burst_limit_down ?: '0' }}@else<span class="text-gray-400">—</span>@endif</td>
                    <td class="px-4 py-2 font-mono text-xs">{{ $p->remote_address ?? '—' }}</td>
                    <td class="px-4 py-2 text-center">@if($p->is_active)<span class="px-2 py-0.5 text-[10px] rounded-full bg-green-100 text-green-700">Aktif</span>@else<span class="px-2 py-0.5 text-[10px] rounded-full bg-gray-100 text-gray-600">Nonaktif</span>@endif</td>
                    <td class="px-4 py-2 text-center whitespace-nowrap">
                        <button type="button" onclick="openEditProfile({{ $p->id }})" title="Edit" class="px-2 py-1 text-xs bg-amber-50 text-amber-700 rounded hover:bg-amber-100"><i class="fas fa-edit"></i></button>
                        <button type="button" onclick="destroyProfile({{ $p->id }}, '{{ addslashes($p->name) }}')" title="Hapus" class="px-2 py-1 text-xs bg-red-50 text-red-600 rounded hover:bg-red-100"><i class="fas fa-trash"></i></button>
                    </td>
                </tr>
                @empty
                <tr><td colspan="8" class="px-4 py-10 text-center text-gray-400 text-sm">Belum ada profile reseller.</td></tr>
                @endforelse
            </tbody>
        </table></div>

        @if($profiles->hasPages())
        <div class="px-4 py-3 border-t border-gray-100">
            {{ $profiles->links() }}
        </div>
        @endif
    </div>
</div>

{{-- ═══ MODAL TAMBAH/EDIT PROFILE ═══ --}}
<div id="modal-profile" class="hidden fixed inset-0 flex items-center justify-center p-4" style="z-index:9999;background:rgba(0,0,0,0.5)">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-3xl max-h-[92vh] flex flex-col">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100">
            <h3 id="prof-form-title" class="font-bold text-gray-800"><i class="fas fa-sliders mr-2 text-blue-600"></i>Tambah Profile PPPoE Reseller</h3>
            <button onclick="closeProfile()" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
        </div>
        <div class="overflow-y-auto flex-1">
        <form id="profile-form" method="POST" action="{{ route('kemitraan.paket.profile.store') . $cParam }}" class="p-6 space-y-5">
            @csrf
            @if($isB)<input type="hidden" name="c" value="b">@endif
            <span id="prof-method"></span>

            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Reseller <span class="text-red-500">*</span></label>
                <select name="reseller_id" id="f_reseller" required onchange="filterPoolsByReseller()"
                        class="w-full px-3 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                    <option value="">— Pilih Reseller —</option>
                    @foreach($resellers as $r)<option value="{{ $r->id }}">{{ $r->name }}</option>@endforeach
                </select>
            </div>

            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Nama Profile <span class="text-red-500">*</span></label>
                <input type="text" name="name" id="f_name" required class="w-full px-3 py-2.5 border border-gray-300 rounded-xl text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-500" placeholder="paket-10mbps">
                <p class="text-xs text-gray-400 mt-1">Harus sama persis dengan nama profile di MikroTik reseller.</p>
            </div>

            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Max Limit <span class="text-red-500">*</span><span class="ml-1 text-xs font-normal text-gray-400">— kecepatan maksimal</span></label>
                <div class="grid grid-cols-2 gap-3">
                    <div><span class="text-xs text-gray-500 mb-1 block">Upload (Tx)</span>
                        <div class="flex rounded-xl overflow-hidden border border-gray-300 focus-within:ring-2 focus-within:ring-blue-500">
                            <input type="text" name="rate_limit_up" id="f_up" required class="flex-1 px-3 py-2.5 text-sm font-mono focus:outline-none" placeholder="10M">
                            <span class="px-3 py-2.5 bg-gray-50 text-gray-500 text-xs border-l border-gray-300">Tx</span>
                        </div>
                    </div>
                    <div><span class="text-xs text-gray-500 mb-1 block">Download (Rx)</span>
                        <div class="flex rounded-xl overflow-hidden border border-gray-300 focus-within:ring-2 focus-within:ring-blue-500">
                            <input type="text" name="rate_limit_down" id="f_down" required class="flex-1 px-3 py-2.5 text-sm font-mono focus:outline-none" placeholder="10M">
                            <span class="px-3 py-2.5 bg-gray-50 text-gray-500 text-xs border-l border-gray-300">Rx</span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="border border-orange-100 bg-orange-50/60 rounded-xl p-4 space-y-3">
                <p class="text-xs font-semibold text-orange-700 flex items-center gap-2"><i class="fas fa-bolt"></i> Burst <span class="font-normal text-orange-500">— kecepatan sementara saat awal koneksi (opsional)</span></p>
                <div class="grid grid-cols-2 gap-3">
                    <div><span class="text-xs text-gray-600 mb-1 block">Burst Limit Upload</span>
                        <div class="flex rounded-xl overflow-hidden border border-orange-200 bg-white focus-within:ring-2 focus-within:ring-orange-400">
                            <input type="text" name="burst_limit_up" id="f_burst_up" class="flex-1 px-3 py-2 text-sm font-mono focus:outline-none" placeholder="20M">
                            <span class="px-3 py-2 bg-orange-50 text-gray-500 text-xs border-l border-orange-200">Tx</span>
                        </div>
                    </div>
                    <div><span class="text-xs text-gray-600 mb-1 block">Burst Limit Download</span>
                        <div class="flex rounded-xl overflow-hidden border border-orange-200 bg-white focus-within:ring-2 focus-within:ring-orange-400">
                            <input type="text" name="burst_limit_down" id="f_burst_down" class="flex-1 px-3 py-2 text-sm font-mono focus:outline-none" placeholder="20M">
                            <span class="px-3 py-2 bg-orange-50 text-gray-500 text-xs border-l border-orange-200">Rx</span>
                        </div>
                    </div>
                    <div><span class="text-xs text-gray-600 mb-1 block">Burst Threshold Upload</span>
                        <div class="flex rounded-xl overflow-hidden border border-orange-200 bg-white focus-within:ring-2 focus-within:ring-orange-400">
                            <input type="text" name="burst_threshold_up" id="f_thresh_up" class="flex-1 px-3 py-2 text-sm font-mono focus:outline-none" placeholder="8M">
                            <span class="px-3 py-2 bg-orange-50 text-gray-500 text-xs border-l border-orange-200">Tx</span>
                        </div>
                    </div>
                    <div><span class="text-xs text-gray-600 mb-1 block">Burst Threshold Download</span>
                        <div class="flex rounded-xl overflow-hidden border border-orange-200 bg-white focus-within:ring-2 focus-within:ring-orange-400">
                            <input type="text" name="burst_threshold_down" id="f_thresh_down" class="flex-1 px-3 py-2 text-sm font-mono focus:outline-none" placeholder="8M">
                            <span class="px-3 py-2 bg-orange-50 text-gray-500 text-xs border-l border-orange-200">Rx</span>
                        </div>
                    </div>
                    <div class="col-span-2"><span class="text-xs text-gray-600 mb-1 block">Burst Time (detik)</span>
                        <div class="flex rounded-xl overflow-hidden border border-orange-200 bg-white focus-within:ring-2 focus-within:ring-orange-400 max-w-[180px]">
                            <input type="text" name="burst_time" id="f_burst_time" class="flex-1 px-3 py-2 text-sm font-mono focus:outline-none" placeholder="8">
                            <span class="px-3 py-2 bg-orange-50 text-gray-500 text-xs border-l border-orange-200">detik</span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="border border-indigo-100 bg-indigo-50/50 rounded-xl p-4 space-y-3">
                <p class="text-xs font-semibold text-indigo-700 flex items-center gap-2"><i class="fas fa-layer-group"></i> Priority & Limit At <span class="font-normal text-indigo-500">— antrian & bandwidth min (opsional)</span></p>
                <div class="grid grid-cols-2 gap-3">
                    <div><span class="text-xs text-gray-600 mb-1 block">Priority <span class="text-gray-400 font-normal ml-1">1=tertinggi, 8=terendah</span></span>
                        <select name="priority" id="f_priority" class="w-full px-3 py-2.5 border border-indigo-200 rounded-xl text-sm font-mono focus:outline-none focus:ring-2 focus:ring-indigo-400 bg-white">
                            <option value="">— Tidak Diset —</option>
                            @for($i=1; $i<=8; $i++)<option value="{{ $i }}">{{ $i }}@if($i===1) — Tertinggi @elseif($i===8) — Terendah (default) @endif</option>@endfor
                        </select>
                    </div>
                    <div></div>
                    <div><span class="text-xs text-gray-600 mb-1 block">Limit At Upload</span>
                        <div class="flex rounded-xl overflow-hidden border border-indigo-200 bg-white focus-within:ring-2 focus-within:ring-indigo-400">
                            <input type="text" name="limit_at_up" id="f_limit_at_up" class="flex-1 px-3 py-2 text-sm font-mono focus:outline-none" placeholder="1M">
                            <span class="px-3 py-2 bg-indigo-50 text-gray-500 text-xs border-l border-indigo-200">Tx</span>
                        </div>
                    </div>
                    <div><span class="text-xs text-gray-600 mb-1 block">Limit At Download</span>
                        <div class="flex rounded-xl overflow-hidden border border-indigo-200 bg-white focus-within:ring-2 focus-within:ring-indigo-400">
                            <input type="text" name="limit_at_down" id="f_limit_at_down" class="flex-1 px-3 py-2 text-sm font-mono focus:outline-none" placeholder="1M">
                            <span class="px-3 py-2 bg-indigo-50 text-gray-500 text-xs border-l border-indigo-200">Rx</span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div><label class="block text-sm font-semibold text-gray-700 mb-1.5">Local Address</label>
                    <input type="text" name="local_address" id="f_local" class="w-full px-3 py-2.5 border border-gray-300 rounded-xl text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-500" placeholder="Kosongkan jika default">
                </div>
                <div><label class="block text-sm font-semibold text-gray-700 mb-1.5">Remote Address / Pool</label>
                    <div class="flex items-center gap-1.5">
                        <select name="remote_address" id="f_remote" class="flex-1 px-3 py-2.5 border border-gray-300 rounded-xl text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                            <option value="">— Tidak Diset —</option>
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
                <div><label class="block text-sm font-semibold text-gray-700 mb-1.5">Session Timeout</label>
                    <input type="text" name="session_timeout" id="f_session" class="w-full px-3 py-2.5 border border-gray-300 rounded-xl text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-500" placeholder="0 = unlimited">
                </div>
                <div><label class="block text-sm font-semibold text-gray-700 mb-1.5">Idle Timeout</label>
                    <input type="text" name="idle_timeout" id="f_idle" class="w-full px-3 py-2.5 border border-gray-300 rounded-xl text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-500" placeholder="0 = unlimited">
                </div>
            </div>

            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Deskripsi</label>
                <input type="text" name="description" id="f_desc" class="w-full px-3 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500" placeholder="Keterangan opsional">
            </div>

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

{{-- ═══ MODAL IMPORT / EXPORT PROFILE RESELLER ═══ --}}
<div id="modal-import-profile" class="hidden fixed inset-0 flex items-center justify-center p-4" style="z-index:10000;background:rgba(0,0,0,0.5)">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-lg">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100">
            <h3 class="font-bold text-gray-800"><i class="fas fa-file-csv mr-2 text-amber-500"></i>Import / Export Profile Reseller</h3>
            <button onclick="document.getElementById('modal-import-profile').classList.add('hidden')"
                    class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
        </div>
        <div class="p-6 space-y-5">
            {{-- Download template --}}
            <div class="bg-gray-50 border border-gray-200 rounded-xl p-4 space-y-3">
                <p class="text-sm font-semibold text-gray-700"><i class="fas fa-download mr-1.5 text-gray-500"></i>Unduh Template</p>
                <a href="{{ route('kemitraan.paket.profile.template') . $cParam }}"
                   class="flex items-center gap-3 px-4 py-2.5 bg-white border border-gray-200 rounded-xl hover:border-blue-300 hover:bg-blue-50 transition-colors group">
                    <span class="w-8 h-8 flex items-center justify-center bg-blue-100 rounded-lg group-hover:bg-blue-200 transition-colors">
                        <i class="fas fa-file-alt text-blue-600 text-sm"></i>
                    </span>
                    <div>
                        <p class="text-sm font-semibold text-gray-700">Download Template CSV</p>
                        <p class="text-xs text-gray-400">File Excel (.xlsx) dengan header + 3 baris contoh</p>
                    </div>
                    <i class="fas fa-arrow-down ml-auto text-gray-400 group-hover:text-blue-500"></i>
                </a>
            </div>
            {{-- Upload import --}}
            <form method="POST" action="{{ route('kemitraan.paket.profile.import') . $cParam }}" enctype="multipart/form-data" class="space-y-3">
                @csrf
                @if($isB)<input type="hidden" name="c" value="b">@endif
                <p class="text-sm font-semibold text-gray-700"><i class="fas fa-upload mr-1.5 text-gray-500"></i>Import dari File</p>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Reseller <span class="text-red-500">*</span></label>
                    <select name="reseller_id" required class="w-full px-3 py-2 border border-gray-300 rounded-xl text-sm bg-white focus:outline-none focus:ring-2 focus:ring-blue-400">
                        <option value="">— Pilih Reseller —</option>
                        @foreach($resellers as $r)
                        <option value="{{ $r->id }}" @selected($resellerId == $r->id)>{{ $r->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="bg-amber-50 border border-amber-200 rounded-xl p-3 text-xs text-amber-800 space-y-1">
                    <ul class="list-disc list-inside space-y-0.5">
                        <li>Kolom <strong>name</strong>, <strong>rate_limit_up</strong>, dan <strong>rate_limit_down</strong> wajib diisi.</li>
                        <li>Jika nama profile sudah ada untuk reseller ini, data akan <strong>diperbarui</strong>.</li>
                        <li>Setelah import, profile otomatis disinkronkan ke MikroTik reseller.</li>
                    </ul>
                </div>
                <div class="flex items-center gap-3">
                    <input type="file" name="file" accept=".xlsx,.xls,.csv" required
                           class="flex-1 text-sm text-gray-600 file:mr-3 file:py-2 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-amber-50 file:text-amber-700 hover:file:bg-amber-100 border border-gray-300 rounded-xl px-3 py-2 cursor-pointer">
                </div>
                <div class="flex justify-end gap-2">
                    <button type="button" onclick="document.getElementById('modal-import-profile').classList.add('hidden')"
                            class="px-4 py-2 text-sm text-gray-600 bg-gray-100 hover:bg-gray-200 rounded-xl">Batal</button>
                    <button type="submit"
                            class="px-4 py-2 text-sm font-semibold text-white bg-amber-500 hover:bg-amber-600 rounded-xl flex items-center gap-2">
                        <i class="fas fa-upload text-xs"></i> Import Sekarang
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

@push('scripts')
@php
    $allPoolsJs = $ipPools->map(fn($p) => [
        'name'        => $p->name,
        'reseller_id' => $p->reseller_id,
    ])->values();
@endphp
<script>
// Native onsubmit handler — return false batalkan submit. Disable button setelah confirm.
function profileSyncConfirm(form) {
    const sel = form.querySelector('[name="reseller_id"]');
    const target = sel && sel.value
        ? 'reseller "' + sel.options[sel.selectedIndex].text + '"'
        : 'SEMUA reseller aktif';
    if (!confirm('Push Profile PPPoE + IP Pool + ISOLIR ke MikroTik ' + target + '?\n\nProses bisa memakan beberapa detik per Mikrotik.')) {
        return false;
    }
    const btn = document.getElementById('profile-sync-btn');
    const lbl = document.getElementById('profile-sync-label');
    if (btn) btn.disabled = true;
    if (lbl) lbl.textContent = 'Sync...';
    return true;
}
const PROFILES = @json($profiles->keyBy('id'));
const ALL_POOLS = @json($allPoolsJs);
const MT_BY_RESELLER = @json($mikrotikByReseller);
const PROF_ROUTES = {
    store: '{{ route('kemitraan.paket.profile.store') . $cParam }}',
    @foreach($profiles as $p){{ $p->id }}: '{{ route('kemitraan.paket.profile.update', $p) . $cParam }}',@endforeach
};
const PROF_DESTROY_URLS = {
    @foreach($profiles as $p){{ $p->id }}: '{{ route('kemitraan.paket.profile.destroy', $p) . $cParam }}',@endforeach
};
const PROF_CSRF = '{{ csrf_token() }}';
const PROF_IS_B = {{ $isB ? 'true' : 'false' }};

function destroyProfile(id, name) {
    if (!confirm('Hapus profile "' + name + '"?\n\nProfile akan otomatis dihapus juga dari MikroTik reseller.')) return;
    const url = PROF_DESTROY_URLS[id];
    if (!url) { alert('URL hapus tidak ditemukan untuk profile #' + id); return; }
    const f = document.createElement('form');
    f.method = 'POST';
    f.action = url;
    const fields = [['_token', PROF_CSRF], ['_method', 'DELETE']];
    if (PROF_IS_B) fields.push(['c', 'b']);
    fields.forEach(([n, v]) => {
        const i = document.createElement('input');
        i.type = 'hidden'; i.name = n; i.value = v;
        f.appendChild(i);
    });
    document.body.appendChild(f);
    f.submit();
}
const PROFILE_FIELDS = ['name','rate_limit_up','rate_limit_down','burst_limit_up','burst_limit_down','burst_threshold_up','burst_threshold_down','burst_time','priority','limit_at_up','limit_at_down','local_address','remote_address','dns_1','dns_2','session_timeout','idle_timeout','description'];
const PROFILE_FIELD_IDS = { name:'f_name', rate_limit_up:'f_up', rate_limit_down:'f_down', burst_limit_up:'f_burst_up', burst_limit_down:'f_burst_down', burst_threshold_up:'f_thresh_up', burst_threshold_down:'f_thresh_down', burst_time:'f_burst_time', priority:'f_priority', limit_at_up:'f_limit_at_up', limit_at_down:'f_limit_at_down', local_address:'f_local', remote_address:'f_remote', dns_1:'f_dns_1', dns_2:'f_dns_2', session_timeout:'f_session', idle_timeout:'f_idle', description:'f_desc' };

function filterPoolsByReseller(selectedPoolName) {
    const resellerId = String(document.getElementById('f_reseller').value || '');
    const sel = document.getElementById('f_remote');
    sel.innerHTML = '<option value="">— Tidak Diset —</option>';
    const seen = new Set();
    ALL_POOLS.filter(p => String(p.reseller_id) === resellerId).forEach(p => {
        if (seen.has(p.name)) return;
        seen.add(p.name);
        const opt = document.createElement('option');
        opt.value = p.name; opt.textContent = p.name;
        if (selectedPoolName && p.name === selectedPoolName) opt.selected = true;
        sel.appendChild(opt);
    });
}
function buildRateLimit() {
    const v = id => document.getElementById(PROFILE_FIELD_IDS[id])?.value?.trim() || '';
    const up = v('rate_limit_up'), dn = v('rate_limit_down');
    if (!up && !dn) { document.getElementById('rl-preview').textContent = '—'; return; }
    let s = `${up}/${dn}`;
    const hasBurst = v('burst_limit_up') || v('burst_limit_down');
    const hasPrio  = v('priority');
    const hasLA    = v('limit_at_up') || v('limit_at_down');
    if (hasBurst || hasPrio || hasLA) {
        s += ` ${v('burst_limit_up')||'0'}/${v('burst_limit_down')||'0'} ${v('burst_threshold_up')||'0'}/${v('burst_threshold_down')||'0'} ${v('burst_time')||'0'}/${v('burst_time')||'0'}`;
    }
    if (hasPrio || hasLA) s += ' ' + (v('priority') || '8');
    if (hasLA) s += ` ${v('limit_at_up')||'0'}/${v('limit_at_down')||'0'}`;
    document.getElementById('rl-preview').textContent = s;
}
['f_up','f_down','f_burst_up','f_burst_down','f_thresh_up','f_thresh_down','f_burst_time','f_priority','f_limit_at_up','f_limit_at_down'].forEach(id => {
    const el = document.getElementById(id); if (el) el.addEventListener('input', buildRateLimit);
});

function openAddProfile() {
    document.getElementById('prof-form-title').innerHTML = '<i class="fas fa-sliders mr-2 text-blue-600"></i>Tambah Profile Reseller';
    document.getElementById('prof-submit-label').textContent = 'Simpan';
    document.getElementById('profile-form').action = PROF_ROUTES.store;
    document.getElementById('prof-method').innerHTML = '';
    document.getElementById('f_reseller').value = '';
    PROFILE_FIELDS.forEach(f => { const el = document.getElementById(PROFILE_FIELD_IDS[f]); if (el) el.value = ''; });
    document.getElementById('f_active').checked = true;
    filterPoolsByReseller();
    buildRateLimit();
    document.getElementById('modal-profile').classList.remove('hidden');
}
function openEditProfile(id) {
    const p = PROFILES[id]; if (!p) return;
    document.getElementById('prof-form-title').innerHTML = '<i class="fas fa-edit mr-2 text-blue-600"></i>Edit Profile';
    document.getElementById('prof-submit-label').textContent = 'Simpan Perubahan';
    document.getElementById('profile-form').action = PROF_ROUTES[id];
    document.getElementById('prof-method').innerHTML = '<input type="hidden" name="_method" value="PUT">';
    document.getElementById('f_reseller').value = p.reseller_id ?? '';
    PROFILE_FIELDS.forEach(f => { const el = document.getElementById(PROFILE_FIELD_IDS[f]); if (el && f !== 'remote_address') el.value = p[f] ?? ''; });
    document.getElementById('f_active').checked = !!p.is_active;
    filterPoolsByReseller(p.remote_address);
    buildRateLimit();
    document.getElementById('modal-profile').classList.remove('hidden');
}
function closeProfile() { document.getElementById('modal-profile').classList.add('hidden'); }

// ── Quick Add IP Pool ────────────────────────────────────────────────────────
function toggleMtDropdown() {
    const dd = document.getElementById('qp_mt_dropdown');
    const ch = document.getElementById('qp_mt_chevron');
    const hidden = dd.classList.toggle('hidden');
    ch.style.transform = hidden ? '' : 'rotate(180deg)';
}
function closeMtDropdown() {
    const dd = document.getElementById('qp_mt_dropdown');
    if (dd) { dd.classList.add('hidden'); const ch = document.getElementById('qp_mt_chevron'); if (ch) ch.style.transform = ''; }
}
function toggleAllMt(checked) {
    document.querySelectorAll('.qp-mt-cb').forEach(cb => cb.checked = checked);
    updateMtLabel();
}
function updateMtLabel() {
    const checked = document.querySelectorAll('.qp-mt-cb:checked');
    const total   = document.querySelectorAll('.qp-mt-cb').length;
    const el = document.getElementById('qp_mt_label');
    if (!el) return;
    if (checked.length === 0)          { el.textContent = 'Pilih MikroTik...'; el.className = 'text-gray-400 text-xs'; }
    else if (checked.length === total) { el.textContent = `Semua MikroTik (${total})`; el.className = 'text-blue-700 text-xs font-medium'; }
    else                               { el.textContent = `${checked.length} dari ${total} dipilih`; el.className = 'text-blue-700 text-xs font-medium'; }
    const allCb = document.getElementById('qp_mt_all');
    if (allCb) allCb.checked = total > 0 && checked.length === total;
}
document.addEventListener('click', e => {
    const wrap = document.getElementById('qp_mt_wrap');
    if (wrap && !wrap.contains(e.target)) closeMtDropdown();
});
function openPoolQuickModal() {
    const resId = document.getElementById('f_reseller')?.value;
    if (!resId) { alert('Pilih Reseller terlebih dahulu sebelum menambah IP Pool.'); return; }
    ['qp_name','qp_ranges','qp_comment'].forEach(id => document.getElementById(id).value = '');
    document.getElementById('qp_reseller_id').value = resId;
    document.getElementById('qp_error').classList.add('hidden');
    closeMtDropdown();
    // Render daftar MikroTik sesuai reseller
    const devices = MT_BY_RESELLER[resId] || [];
    const list = document.getElementById('qp_mt_list');
    if (devices.length === 0) {
        list.innerHTML = '<p class="text-xs text-gray-400 px-3 py-2 italic">Tidak ada MikroTik aktif untuk reseller ini.</p>';
    } else {
        list.innerHTML =
            `<label class="flex items-center gap-2.5 px-3 py-2 hover:bg-blue-50 cursor-pointer bg-gray-50">
                <input type="checkbox" id="qp_mt_all" class="w-3.5 h-3.5 text-blue-600 rounded" onchange="toggleAllMt(this.checked)">
                <span class="text-xs font-semibold text-gray-700">Semua MikroTik (${devices.length})</span>
            </label>` +
            devices.map(d =>
                `<label class="flex items-center gap-2.5 px-3 py-2 hover:bg-blue-50 cursor-pointer">
                    <input type="checkbox" name="mikrotik_ids[]" value="${d.id}" class="qp-mt-cb w-3.5 h-3.5 text-blue-600 rounded" onchange="updateMtLabel()">
                    <span class="text-xs text-gray-700">${d.name}</span>
                </label>`
            ).join('');
    }
    updateMtLabel();
    document.getElementById('modal-pool-quick').classList.remove('hidden');
    setTimeout(() => document.getElementById('qp_name').focus(), 50);
}
function closePoolQuickModal() { closeMtDropdown(); document.getElementById('modal-pool-quick').classList.add('hidden'); }
function profileBulkSelect(allIds) {
    return {
        allIds: allIds.map(Number),
        selected: [],
        get selectAll() { return this.selected.length > 0 && this.selected.length === this.allIds.length; },
        toggleAll(checked) { this.selected = checked ? [...this.allIds] : []; },
        toggle(id) {
            id = Number(id);
            const idx = this.selected.indexOf(id);
            idx === -1 ? this.selected.push(id) : this.selected.splice(idx, 1);
        },
        isSelected(id) { return this.selected.includes(Number(id)); },
        submitBulkDelete() {
            if (!this.selected.length) return;
            const form = document.getElementById('profile-bulk-form');
            form.querySelectorAll('input[name="ids[]"]').forEach(el => el.remove());
            this.selected.forEach(id => {
                const inp = document.createElement('input');
                inp.type = 'hidden';
                inp.name = 'ids[]';
                inp.value = String(id);
                form.appendChild(inp);
            });
            form.submit();
        }
    };
}

async function submitPoolQuick(e) {
    e.preventDefault();
    const btn = document.getElementById('qp_submit');
    const errEl = document.getElementById('qp_error');
    const label = btn.querySelector('span');
    btn.disabled = true; label.textContent = 'Menyimpan...';
    errEl.classList.add('hidden');
    const fd = new FormData(e.target);
    try {
        const res = await fetch('{{ route("kemitraan.paket.pool.store") }}', {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json' },
            body: fd,
        });
        const json = await res.json();
        if (res.ok && json.success) {
            const sel = document.getElementById('f_remote');
            if (![...sel.options].some(o => o.value === json.name)) {
                sel.add(new Option(json.name, json.name));
                ALL_POOLS.push({ name: json.name, reseller_id: parseInt(document.getElementById('qp_reseller_id').value) });
            }
            filterPoolsByReseller(json.name);
            closePoolQuickModal();
        } else {
            const msg = json.errors ? Object.values(json.errors).flat().join(' ') : (json.message || 'Terjadi kesalahan.');
            errEl.textContent = msg; errEl.classList.remove('hidden');
        }
    } catch {
        errEl.textContent = 'Terjadi kesalahan jaringan.'; errEl.classList.remove('hidden');
    } finally {
        btn.disabled = false; label.textContent = 'Simpan';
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
            <input type="hidden" id="qp_reseller_id" name="reseller_id">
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
            <div>
                <label class="block text-xs font-semibold text-gray-600 mb-1.5">Sinkron ke MikroTik</label>
                <div class="relative" id="qp_mt_wrap">
                    <button type="button" onclick="toggleMtDropdown()"
                            class="w-full flex items-center justify-between px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white hover:border-blue-400 focus:outline-none focus:ring-2 focus:ring-blue-500 transition-colors">
                        <span id="qp_mt_label" class="text-gray-400 text-xs">Pilih MikroTik...</span>
                        <i class="fas fa-chevron-down text-gray-400 text-xs transition-transform duration-200" id="qp_mt_chevron"></i>
                    </button>
                    <div id="qp_mt_dropdown" class="hidden absolute z-10 top-full left-0 right-0 mt-1 bg-white border border-gray-200 rounded-lg shadow-lg overflow-hidden">
                        <div id="qp_mt_list" class="max-h-44 overflow-y-auto divide-y divide-gray-100">
                            <p class="text-xs text-gray-400 px-3 py-2 italic">Pilih reseller terlebih dahulu.</p>
                        </div>
                    </div>
                </div>
            </div>
            <div id="qp_error" class="hidden text-xs text-red-600 bg-red-50 border border-red-200 px-3 py-2 rounded-lg"></div>
            <div class="flex justify-end gap-2 pt-1">
                <button type="button" onclick="closePoolQuickModal()"
                        class="px-3 py-1.5 text-sm text-gray-600 bg-gray-100 hover:bg-gray-200 rounded-lg">Batal</button>
                <button type="submit" id="qp_submit"
                        class="px-4 py-1.5 text-sm font-medium text-white bg-blue-600 hover:bg-blue-700 rounded-lg flex items-center gap-1.5">
                    <i class="fas fa-plus text-xs"></i><span>Simpan</span>
                </button>
            </div>
        </form>
    </div>
</div>
@endpush
@endsection
