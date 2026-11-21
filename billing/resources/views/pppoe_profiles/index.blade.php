@extends('layouts.app')
@section('title', 'Profile PPPoE')
@section('breadcrumb')
<span class="text-gray-600">Profile PPPoE</span>
@endsection

@section('content')
<div class="space-y-5">

    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Profile PPPoE</h1>
            <p class="text-gray-500 text-sm mt-1">Kelola profile bandwidth dan disinkronkan ke semua Mikrotik aktif</p>
        </div>
        <div class="flex items-center gap-2 flex-wrap">
            <form method="POST" action="{{ route('pppoe-profiles.sync-all') }}"
                  onsubmit="return confirm('Tulis ulang SEMUA profile PPPoE aktif ke SEMUA Mikrotik aktif?\n\nProfile yang sudah ada akan diperbarui, yang belum ada akan ditambahkan. Proses dapat memakan waktu beberapa saat.');">
                @csrf
                <button type="submit"
                        style="background-color:#0d9488;color:#fff;"
                        class="inline-flex items-center gap-2 px-4 py-2.5 text-sm font-semibold rounded-xl hover:opacity-90 transition-opacity">
                    <i class="fas fa-sync-alt"></i> Sinkronkan ke Mikrotik
                </button>
            </form>
            <button onclick="document.getElementById('modal-import-profile').classList.remove('hidden')"
                    style="background-color:#d97706;color:#fff;"
                    class="inline-flex items-center gap-2 px-4 py-2.5 text-sm font-semibold rounded-xl hover:opacity-90 transition-opacity">
                <i class="fas fa-file-csv"></i> Import / Export
            </button>
            <button onclick="openModal()"
                    style="background-color:#2563eb;color:#fff;"
                    class="inline-flex items-center gap-2 px-4 py-2.5 text-sm font-semibold rounded-xl hover:opacity-90 transition-opacity">
                <i class="fas fa-plus"></i> Tambah Profile
            </button>
        </div>
    </div>

    @if(session('success'))
    <div class="bg-green-50 border border-green-200 text-green-700 px-4 py-3 rounded-xl text-sm flex items-center gap-2">
        <i class="fas fa-check-circle flex-shrink-0"></i> {{ session('success') }}
    </div>
    @endif
    @if(session('error'))
    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-sm flex items-center gap-2">
        <i class="fas fa-exclamation-circle flex-shrink-0"></i> {{ session('error') }}
    </div>
    @endif
    {{-- Tampilkan error validasi — tanpa ini, simpan yang gagal validasi (mis. field
         wajib kosong) TIDAK memberi pesan apa pun → terkesan "tidak tersimpan". --}}
    @if($errors->any())
    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-sm">
        <div class="flex items-center gap-2 font-semibold mb-1"><i class="fas fa-triangle-exclamation"></i> Gagal menyimpan — periksa isian berikut:</div>
        <ul class="list-disc list-inside text-xs space-y-0.5">
            @foreach($errors->all() as $err)<li>{{ $err }}</li>@endforeach
        </ul>
    </div>
    @endif

    @php
        $mikrotikCount = $mikrotikDevices->count();
        $mtNameMap     = $mikrotikDevices->pluck('name', 'id');
    @endphp
    <div class="bg-blue-50 border border-blue-100 rounded-xl px-4 py-3 flex items-center gap-3 text-sm">
        <i class="fas fa-info-circle text-blue-500"></i>
        <span class="text-blue-700">Setiap perubahan profile akan otomatis disinkronkan ke
            <strong>{{ $mikrotikCount }} Mikrotik aktif</strong>.
            IP Pool dikelola di menu <a href="{{ route('ip-pools.index') }}" class="underline font-semibold">IP Pool</a>.</span>
    </div>

    {{-- Filter --}}
    <form method="GET" class="flex flex-wrap gap-2 items-center">
        <input type="text" name="q" value="{{ request('q') }}" placeholder="Cari nama / deskripsi / speed…"
               class="border border-gray-300 rounded-xl px-3 py-2 text-sm flex-1 min-w-[220px] focus:outline-none focus:ring-2 focus:ring-blue-400">
        <select name="status" class="border border-gray-300 rounded-xl px-3 py-2 text-sm bg-white focus:outline-none focus:ring-2 focus:ring-blue-400">
            <option value="">— Semua Status —</option>
            <option value="active"   @selected(request('status')==='active')>Aktif</option>
            <option value="inactive" @selected(request('status')==='inactive')>Nonaktif</option>
        </select>
        <select name="mikrotik_id" class="border border-gray-300 rounded-xl px-3 py-2 text-sm bg-white focus:outline-none focus:ring-2 focus:ring-blue-400">
            <option value="">— Semua MikroTik —</option>
            @foreach($mikrotikDevices as $d)
            <option value="{{ $d->id }}" @selected((int) request('mikrotik_id') === $d->id)>{{ $d->name }}</option>
            @endforeach
        </select>
        <button class="px-4 py-2 rounded-xl bg-gray-700 text-white text-sm hover:bg-gray-800">
            <i class="fas fa-filter mr-1"></i> Filter
        </button>
        @if(request()->hasAny(['q','status','mikrotik_id']))
        <a href="{{ route('pppoe-profiles.index') }}" class="px-4 py-2 rounded-xl border border-gray-300 text-sm hover:bg-gray-50">Reset</a>
        @endif
        <span class="text-xs text-gray-400 ml-auto">{{ $profiles->total() }} profile</span>
    </form>

    <form id="bulk-form" method="POST" action="{{ route('pppoe-profiles.bulk-action') }}">
    @csrf
    <input type="hidden" name="action" id="bulk-action-input">
    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
        <div class="flex items-center justify-between px-5 py-3 border-b border-gray-100 gap-3 flex-wrap">
            <div class="flex items-center gap-3">
                <h2 class="font-semibold text-gray-700 flex items-center gap-2">
                    <i class="fas fa-sliders text-blue-500"></i> Daftar Profile PPPoE
                </h2>
                <div id="bulk-actions" class="hidden items-center gap-2">
                    <span class="text-xs text-gray-500 font-medium"><span id="selected-count">0</span> dipilih</span>
                    <select id="bulk-action-select" class="px-2.5 py-1.5 border border-gray-200 rounded-lg text-xs focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                        <option value="">Pilih Aksi</option>
                        <option value="enable">Aktifkan</option>
                        <option value="disable">Nonaktifkan</option>
                        <option value="set-mikrotik">Atur Sinkron MikroTik</option>
                        <option value="set-remote-pool">Atur Remote Pool</option>
                        <option value="delete">Hapus</option>
                    </select>
                    <button type="button" id="bulk-apply-btn"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-gray-800 text-white text-xs font-medium rounded-lg hover:bg-gray-700">
                        Terapkan
                    </button>
                </div>
            </div>
            <div class="flex items-center gap-2 text-sm text-gray-500">
                <span>Tampilkan:</span>
                <select onchange="changePerPage(this.value)"
                        class="px-2.5 py-1.5 border border-gray-200 rounded-lg text-sm bg-white focus:outline-none focus:ring-2 focus:ring-blue-400">
                    @foreach([10, 25, 50, 100] as $n)
                    <option value="{{ $n }}" {{ (int) request('per_page', 20) === $n ? 'selected' : '' }}>{{ $n }}</option>
                    @endforeach
                </select>
            </div>
        </div>
        <div class="overflow-x-auto">
        <table class="w-full min-w-[900px]">
            <thead>
                <tr class="border-b border-gray-100 bg-gray-50">
                    <th class="px-4 py-3 w-10"><input type="checkbox" id="check-all" class="w-4 h-4 text-blue-600 rounded border-gray-300"></th>
                    <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Nama Profile</th>
                    <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Max Limit</th>
                    <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Burst Limit</th>
                    <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Threshold</th>
                    <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Burst Time</th>
                    <th class="px-4 py-3 text-center text-xs font-semibold text-gray-500 uppercase">Priority</th>
                    <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Limit At</th>
                    <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Remote Pool</th>
                    <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Sinkron ke</th>
                    <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Status</th>
                    <th class="px-4 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-50">
                @forelse($profiles as $profile)
                @php $isIsolir = strcasecmp($profile->name, 'ISOLIR') === 0; @endphp
                <tr class="hover:bg-gray-50 transition-colors {{ $profile->is_active ? '' : 'opacity-60' }}">
                    <td class="px-4 py-3">
                        <input type="checkbox" name="ids[]" value="{{ $profile->id }}"
                               class="row-check w-4 h-4 text-blue-600 rounded border-gray-300"
                               {{ $isIsolir ? 'disabled' : '' }}
                               title="{{ $isIsolir ? 'Profile sistem tidak dapat dipilih' : '' }}">
                    </td>
                    <td class="px-4 py-3">
                        <span class="font-semibold text-gray-800 font-mono text-sm">{{ $profile->name }}</span>
                        @if($profile->description)
                        <p class="text-xs text-gray-400 mt-0.5">{{ $profile->description }}</p>
                        @endif
                    </td>
                    <td class="px-4 py-3">
                        <div class="flex items-center gap-1.5">
                            <span class="inline-flex items-center gap-1 px-2 py-0.5 bg-green-50 text-green-700 rounded-lg text-xs font-mono">
                                <i class="fas fa-arrow-up text-green-400" style="font-size:9px"></i>{{ $profile->rate_limit_up }}
                            </span>
                            <span class="inline-flex items-center gap-1 px-2 py-0.5 bg-blue-50 text-blue-700 rounded-lg text-xs font-mono">
                                <i class="fas fa-arrow-down text-blue-400" style="font-size:9px"></i>{{ $profile->rate_limit_down }}
                            </span>
                        </div>
                    </td>
                    <td class="px-4 py-3">
                        @if($profile->burst_limit_up || $profile->burst_limit_down)
                        <div class="flex items-center gap-1.5">
                            <span class="inline-flex items-center gap-1 px-2 py-0.5 bg-orange-50 text-orange-700 rounded-lg text-xs font-mono">
                                <i class="fas fa-arrow-up text-orange-400" style="font-size:9px"></i>{{ $profile->burst_limit_up ?: '—' }}
                            </span>
                            <span class="inline-flex items-center gap-1 px-2 py-0.5 bg-amber-50 text-amber-700 rounded-lg text-xs font-mono">
                                <i class="fas fa-arrow-down text-amber-400" style="font-size:9px"></i>{{ $profile->burst_limit_down ?: '—' }}
                            </span>
                        </div>
                        @else
                        <span class="text-gray-300 text-xs">—</span>
                        @endif
                    </td>
                    <td class="px-4 py-3">
                        @if($profile->burst_threshold_up || $profile->burst_threshold_down)
                        <span class="text-xs font-mono text-gray-600">{{ $profile->burst_threshold_up }}/{{ $profile->burst_threshold_down }}</span>
                        @else
                        <span class="text-gray-300 text-xs">—</span>
                        @endif
                    </td>
                    <td class="px-4 py-3">
                        @if($profile->burst_time)
                        <span class="text-xs font-mono text-gray-600">{{ $profile->burst_time }}s</span>
                        @else
                        <span class="text-gray-300 text-xs">—</span>
                        @endif
                    </td>
                    <td class="px-4 py-3 text-center">
                        @if(!is_null($profile->priority))
                        <span class="inline-flex items-center justify-center w-7 h-7 rounded-lg text-xs font-bold
                            {{ $profile->priority <= 2 ? 'bg-red-50 text-red-600' : ($profile->priority <= 4 ? 'bg-orange-50 text-orange-600' : ($profile->priority <= 6 ? 'bg-yellow-50 text-yellow-600' : 'bg-gray-100 text-gray-500')) }}">
                            {{ $profile->priority }}
                        </span>
                        @else
                        <span class="text-gray-300 text-xs">—</span>
                        @endif
                    </td>
                    <td class="px-4 py-3">
                        @if($profile->limit_at_up || $profile->limit_at_down)
                        <div class="flex items-center gap-1.5">
                            <span class="inline-flex items-center gap-1 px-2 py-0.5 bg-indigo-50 text-indigo-700 rounded-lg text-xs font-mono">
                                <i class="fas fa-arrow-up text-indigo-400" style="font-size:9px"></i>{{ $profile->limit_at_up ?: '—' }}
                            </span>
                            <span class="inline-flex items-center gap-1 px-2 py-0.5 bg-violet-50 text-violet-700 rounded-lg text-xs font-mono">
                                <i class="fas fa-arrow-down text-violet-400" style="font-size:9px"></i>{{ $profile->limit_at_down ?: '—' }}
                            </span>
                        </div>
                        @else
                        <span class="text-gray-300 text-xs">—</span>
                        @endif
                    </td>
                    <td class="px-4 py-3 text-sm text-gray-600 font-mono text-xs">{{ $profile->remote_address ?: '—' }}</td>
                    <td class="px-4 py-3">
                        @php $mt = $profile->mikrotik_ids; @endphp
                        @if (strcasecmp($profile->name, 'ISOLIR') === 0)
                            <span class="inline-flex items-center gap-1 px-2 py-0.5 bg-rose-50 text-rose-600 rounded-lg text-xs font-medium" title="Profile sistem — selalu ke semua MikroTik">
                                <i class="fas fa-lock text-[9px]"></i> Semua
                            </span>
                        @elseif (empty($mt))
                            <span class="inline-flex items-center gap-1 px-2 py-0.5 bg-teal-50 text-teal-700 rounded-lg text-xs font-medium">
                                <i class="fas fa-globe text-[9px]"></i> Semua
                            </span>
                        @else
                            @php $names = collect($mt)->map(fn($id) => $mtNameMap[$id] ?? "#$id"); @endphp
                            <span class="inline-flex items-center gap-1 px-2 py-0.5 bg-indigo-50 text-indigo-700 rounded-lg text-xs font-medium"
                                  title="{{ $names->implode(', ') }}">
                                <i class="fas fa-server text-[9px]"></i> {{ count($mt) }} MikroTik
                            </span>
                        @endif
                    </td>
                    <td class="px-4 py-3">
                        @if($profile->is_active)
                        <span class="badge-active">Aktif</span>
                        @else
                        <span class="badge-suspended">Nonaktif</span>
                        @endif
                    </td>
                    <td class="px-4 py-3">
                        <div class="flex items-center gap-1 justify-end">
                            <form method="POST" action="{{ route('pppoe-profiles.toggle', $profile) }}">
                                @csrf
                                <button type="submit" title="{{ $profile->is_active ? 'Nonaktifkan' : 'Aktifkan' }}"
                                        class="p-1.5 rounded-lg text-sm transition-colors {{ $profile->is_active ? 'text-orange-400 hover:bg-orange-50' : 'text-green-500 hover:bg-green-50' }}">
                                    <i class="fas {{ $profile->is_active ? 'fa-toggle-on' : 'fa-toggle-off' }}"></i>
                                </button>
                            </form>
                            <button type="button" onclick="openEdit({{ $profile->id }})" title="Edit"
                                    class="p-1.5 text-gray-400 hover:text-blue-600 hover:bg-blue-50 rounded-lg transition-colors">
                                <i class="fas fa-edit text-sm"></i>
                            </button>
                            @if (strcasecmp($profile->name, 'ISOLIR') === 0)
                                <span class="p-1.5 text-gray-300 cursor-not-allowed" title="Profile sistem — tidak dapat dihapus">
                                    <i class="fas fa-lock text-sm"></i>
                                </span>
                            @else
                            <button type="button" class="x-delete p-1.5 text-gray-400 hover:text-red-600 hover:bg-red-50 rounded-lg transition-colors"
                                    data-url="{{ route('pppoe-profiles.destroy', $profile) }}"
                                    data-confirm="Hapus profile &quot;{{ $profile->name }}&quot;? Profile juga akan dihapus dari semua Mikrotik."
                                    title="Hapus">
                                <i class="fas fa-trash text-sm"></i>
                            </button>
                            @endif
                        </div>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="12" class="px-5 py-12 text-center text-sm text-gray-400">
                        <i class="fas fa-sliders text-gray-200 text-4xl mb-3 block"></i>
                        Belum ada profile PPPoE. Klik <strong>Tambah Profile</strong> untuk memulai.
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
        </div>
        @if($profiles->hasPages())
        <div class="px-5 py-3 border-t border-gray-100">
            {{ $profiles->links() }}
        </div>
        @endif
    </div>
    </form>

</div>

{{-- ═══ MODAL TAMBAH / EDIT PROFILE ═══ --}}
<div id="modal-profile" class="hidden fixed inset-0 flex items-center justify-center p-4" style="z-index:9999;background:rgba(0,0,0,0.5)">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-2xl max-h-[92vh] flex flex-col">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100 flex-shrink-0">
            <h3 id="modal-title" class="font-bold text-gray-800">
                <i class="fas fa-sliders mr-2 text-blue-600"></i>Tambah Profile PPPoE
            </h3>
            <button onclick="closeModal()" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
        </div>
        <div class="overflow-y-auto flex-1">
        <form id="profile-form" method="POST" action="{{ route('pppoe-profiles.store') }}" class="p-6 space-y-5">
            @csrf
            <span id="method-field"></span>

            {{-- Nama --}}
            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Nama Profile <span class="text-red-500">*</span></label>
                <input type="text" name="name" id="f_name" required
                       class="w-full px-3 py-2.5 border border-gray-300 rounded-xl text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-500"
                       placeholder="Contoh: paket-10mbps">
                <p class="text-xs text-gray-400 mt-1">Harus sama persis dengan nama profile di Mikrotik.</p>
            </div>

            {{-- Max Limit --}}
            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">
                    Max Limit <span class="text-red-500">*</span>
                    <span class="ml-1 text-xs font-normal text-gray-400">— kecepatan maksimal</span>
                </label>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <span class="text-xs text-gray-500 mb-1 block">Upload (Tx)</span>
                        <div class="flex rounded-xl overflow-hidden border border-gray-300 focus-within:ring-2 focus-within:ring-blue-500">
                            <input type="text" name="rate_limit_up" id="f_up" required
                                   class="flex-1 px-3 py-2.5 text-sm font-mono focus:outline-none"
                                   placeholder="10M">
                            <span class="px-3 py-2.5 bg-gray-50 text-gray-500 text-xs border-l border-gray-300">Tx</span>
                        </div>
                    </div>
                    <div>
                        <span class="text-xs text-gray-500 mb-1 block">Download (Rx)</span>
                        <div class="flex rounded-xl overflow-hidden border border-gray-300 focus-within:ring-2 focus-within:ring-blue-500">
                            <input type="text" name="rate_limit_down" id="f_down" required
                                   class="flex-1 px-3 py-2.5 text-sm font-mono focus:outline-none"
                                   placeholder="10M">
                            <span class="px-3 py-2.5 bg-gray-50 text-gray-500 text-xs border-l border-gray-300">Rx</span>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Burst --}}
            <div class="border border-orange-100 bg-orange-50/60 rounded-xl p-4 space-y-3">
                <p class="text-xs font-semibold text-orange-700 flex items-center gap-2">
                    <i class="fas fa-bolt"></i> Burst
                    <span class="font-normal text-orange-500">— kecepatan sementara saat awal koneksi (opsional)</span>
                </p>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <span class="text-xs text-gray-600 mb-1 block">Burst Limit Upload</span>
                        <div class="flex rounded-xl overflow-hidden border border-orange-200 bg-white focus-within:ring-2 focus-within:ring-orange-400">
                            <input type="text" name="burst_limit_up" id="f_burst_up"
                                   class="flex-1 px-3 py-2 text-sm font-mono focus:outline-none"
                                   placeholder="20M">
                            <span class="px-3 py-2 bg-orange-50 text-gray-500 text-xs border-l border-orange-200">Tx</span>
                        </div>
                    </div>
                    <div>
                        <span class="text-xs text-gray-600 mb-1 block">Burst Limit Download</span>
                        <div class="flex rounded-xl overflow-hidden border border-orange-200 bg-white focus-within:ring-2 focus-within:ring-orange-400">
                            <input type="text" name="burst_limit_down" id="f_burst_down"
                                   class="flex-1 px-3 py-2 text-sm font-mono focus:outline-none"
                                   placeholder="20M">
                            <span class="px-3 py-2 bg-orange-50 text-gray-500 text-xs border-l border-orange-200">Rx</span>
                        </div>
                    </div>
                    <div>
                        <span class="text-xs text-gray-600 mb-1 block">Burst Threshold Upload</span>
                        <div class="flex rounded-xl overflow-hidden border border-orange-200 bg-white focus-within:ring-2 focus-within:ring-orange-400">
                            <input type="text" name="burst_threshold_up" id="f_thresh_up"
                                   class="flex-1 px-3 py-2 text-sm font-mono focus:outline-none"
                                   placeholder="8M">
                            <span class="px-3 py-2 bg-orange-50 text-gray-500 text-xs border-l border-orange-200">Tx</span>
                        </div>
                    </div>
                    <div>
                        <span class="text-xs text-gray-600 mb-1 block">Burst Threshold Download</span>
                        <div class="flex rounded-xl overflow-hidden border border-orange-200 bg-white focus-within:ring-2 focus-within:ring-orange-400">
                            <input type="text" name="burst_threshold_down" id="f_thresh_down"
                                   class="flex-1 px-3 py-2 text-sm font-mono focus:outline-none"
                                   placeholder="8M">
                            <span class="px-3 py-2 bg-orange-50 text-gray-500 text-xs border-l border-orange-200">Rx</span>
                        </div>
                    </div>
                    <div class="col-span-2">
                        <span class="text-xs text-gray-600 mb-1 block">Burst Time (detik)</span>
                        <div class="flex rounded-xl overflow-hidden border border-orange-200 bg-white focus-within:ring-2 focus-within:ring-orange-400 max-w-[180px]">
                            <input type="text" name="burst_time" id="f_burst_time"
                                   class="flex-1 px-3 py-2 text-sm font-mono focus:outline-none"
                                   placeholder="8">
                            <span class="px-3 py-2 bg-orange-50 text-gray-500 text-xs border-l border-orange-200">detik</span>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Priority & Limit At --}}
            <div class="border border-indigo-100 bg-indigo-50/50 rounded-xl p-4 space-y-3">
                <p class="text-xs font-semibold text-indigo-700 flex items-center gap-2">
                    <i class="fas fa-layer-group"></i> Priority & Limit At
                    <span class="font-normal text-indigo-500">— antrian dan bandwidth minimum (opsional)</span>
                </p>
                <div class="grid grid-cols-2 gap-3">
                    <div class="col-span-2 sm:col-span-1">
                        <span class="text-xs text-gray-600 mb-1 block">
                            Priority
                            <span class="text-gray-400 font-normal ml-1">1 = tertinggi, 8 = terendah</span>
                        </span>
                        <select name="priority" id="f_priority"
                                class="w-full px-3 py-2.5 border border-indigo-200 rounded-xl text-sm font-mono focus:outline-none focus:ring-2 focus:ring-indigo-400 bg-white">
                            <option value="">— Tidak Diset —</option>
                            <option value="1">1 — Tertinggi</option>
                            <option value="2">2</option>
                            <option value="3">3</option>
                            <option value="4">4</option>
                            <option value="5">5</option>
                            <option value="6">6</option>
                            <option value="7">7</option>
                            <option value="8">8 — Terendah (default)</option>
                        </select>
                    </div>
                    <div class="col-span-2 sm:col-span-1 hidden sm:block">
                        {{-- spacer --}}
                    </div>
                    <div>
                        <span class="text-xs text-gray-600 mb-1 block">
                            Limit At Upload
                            <span class="text-gray-400 font-normal">(bandwidth min)</span>
                        </span>
                        <div class="flex rounded-xl overflow-hidden border border-indigo-200 bg-white focus-within:ring-2 focus-within:ring-indigo-400">
                            <input type="text" name="limit_at_up" id="f_limit_at_up"
                                   class="flex-1 px-3 py-2 text-sm font-mono focus:outline-none"
                                   placeholder="1M">
                            <span class="px-3 py-2 bg-indigo-50 text-gray-500 text-xs border-l border-indigo-200">Tx</span>
                        </div>
                    </div>
                    <div>
                        <span class="text-xs text-gray-600 mb-1 block">
                            Limit At Download
                            <span class="text-gray-400 font-normal">(bandwidth min)</span>
                        </span>
                        <div class="flex rounded-xl overflow-hidden border border-indigo-200 bg-white focus-within:ring-2 focus-within:ring-indigo-400">
                            <input type="text" name="limit_at_down" id="f_limit_at_down"
                                   class="flex-1 px-3 py-2 text-sm font-mono focus:outline-none"
                                   placeholder="1M">
                            <span class="px-3 py-2 bg-indigo-50 text-gray-500 text-xs border-l border-indigo-200">Rx</span>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Alamat & Pool --}}
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1.5">Local Address</label>
                    <input type="text" name="local_address" id="f_local"
                           class="w-full px-3 py-2.5 border border-gray-300 rounded-xl text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-500"
                           placeholder="Kosongkan jika default">
                </div>
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1.5">Remote Address / Pool</label>
                    @php $poolNames = $ipPools->pluck('name')->unique()->values(); @endphp
                    <div class="flex items-center gap-1.5">
                        <select name="remote_address" id="f_remote"
                                class="flex-1 px-3 py-2.5 border border-gray-300 rounded-xl text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                            <option value="">— Tidak Diset —</option>
                            @foreach($poolNames as $pn)
                            <option value="{{ $pn }}">{{ $pn }}</option>
                            @endforeach
                        </select>
                        <button type="button" onclick="openPoolQuickModal()" title="Tambah IP Pool baru"
                                class="flex-shrink-0 w-9 h-9 flex items-center justify-center bg-blue-50 hover:bg-blue-100 text-blue-600 border border-blue-200 rounded-xl transition-colors">
                            <i class="fas fa-plus text-xs"></i>
                        </button>
                    </div>
                </div>
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1.5">DNS 1</label>
                    <input type="text" name="dns_1" id="f_dns_1" value="103.250.14.251"
                           class="w-full px-3 py-2.5 border border-gray-300 rounded-xl text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-500"
                           placeholder="103.250.14.251">
                </div>
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1.5">DNS 2 <span class="text-gray-400 text-xs font-normal">(opsional)</span></label>
                    <input type="text" name="dns_2" id="f_dns_2" value="103.250.14.252"
                           class="w-full px-3 py-2.5 border border-gray-300 rounded-xl text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-500"
                           placeholder="103.250.14.252">
                </div>
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1.5">Session Timeout</label>
                    <input type="text" name="session_timeout" id="f_session"
                           class="w-full px-3 py-2.5 border border-gray-300 rounded-xl text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-500"
                           placeholder="0 = unlimited, e.g. 1d">
                </div>
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1.5">Idle Timeout</label>
                    <input type="text" name="idle_timeout" id="f_idle"
                           class="w-full px-3 py-2.5 border border-gray-300 rounded-xl text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-500"
                           placeholder="0 = unlimited">
                </div>
            </div>

            {{-- Deskripsi --}}
            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Deskripsi</label>
                <input type="text" name="description" id="f_desc"
                       class="w-full px-3 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                       placeholder="Keterangan opsional">
            </div>

            {{-- Sinkron ke MikroTik --}}
            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Sinkron ke MikroTik</label>
                <div class="relative" id="fmt_wrap">
                    <button type="button" onclick="fmtToggle()" id="fmt_trigger"
                            class="w-full flex items-center justify-between px-3 py-2.5 border border-gray-300 rounded-xl text-sm bg-white hover:border-blue-400 focus:outline-none focus:ring-2 focus:ring-blue-500 transition-colors">
                        <span id="fmt_label" class="text-gray-500 text-sm">Semua MikroTik aktif ({{ $mikrotikCount }})</span>
                        <i class="fas fa-chevron-down text-gray-400 text-xs transition-transform duration-200" id="fmt_chevron"></i>
                    </button>
                    <div id="fmt_dropdown" class="hidden absolute z-10 bottom-full left-0 right-0 mb-1 bg-white border border-gray-200 rounded-xl shadow-lg overflow-hidden">
                        <div class="max-h-48 overflow-y-auto divide-y divide-gray-100">
                            <label class="flex items-center gap-2.5 px-3 py-2.5 hover:bg-blue-50 cursor-pointer bg-gray-50">
                                <input type="checkbox" id="f_mt_all" class="w-4 h-4 text-blue-600 rounded" checked
                                       onchange="fmtToggleAll(this.checked)">
                                <span class="text-sm font-semibold text-gray-700">Semua MikroTik aktif ({{ $mikrotikCount }})</span>
                            </label>
                            @forelse($mikrotikDevices as $d)
                            <label class="flex items-center gap-2.5 px-3 py-2.5 hover:bg-blue-50 cursor-pointer">
                                <input type="checkbox" name="mikrotik_ids[]" value="{{ $d->id }}"
                                       class="f-mt-cb w-4 h-4 text-blue-600 rounded" onchange="fmtUpdateLabel()">
                                <div class="min-w-0">
                                    <p class="text-sm text-gray-700 leading-tight">{{ $d->name }}</p>
                                    <p class="text-xs text-gray-400 font-mono">{{ $d->host }}</p>
                                </div>
                            </label>
                            @empty
                            <p class="text-sm text-gray-400 px-3 py-2.5 italic">Belum ada MikroTik aktif.</p>
                            @endforelse
                        </div>
                    </div>
                </div>
                <p id="f_isolir_note" class="hidden text-xs text-rose-500 mt-1">
                    <i class="fas fa-lock"></i> ISOLIR adalah profile sistem — selalu disinkronkan ke semua MikroTik.
                </p>
            </div>

            {{-- Rate-limit preview --}}
            <div class="bg-gray-900 rounded-xl px-4 py-3">
                <p class="text-xs text-gray-400 mb-1 font-mono uppercase tracking-wider">Mikrotik rate-limit preview</p>
                <p id="rl-preview" class="text-sm text-green-400 font-mono break-all">—</p>
            </div>

            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="closeModal()"
                        class="px-4 py-2 text-sm text-gray-600 border border-gray-200 rounded-xl hover:bg-gray-50">Batal</button>
                <button type="submit"
                        style="background-color:#2563eb;color:#fff;"
                        class="px-5 py-2 text-sm rounded-xl font-semibold hover:opacity-90">
                    <i class="fas fa-save mr-1"></i><span id="submit-label">Simpan & Sync</span>
                </button>
            </div>
        </form>
        </div>
    </div>
</div>

@push('scripts')
<script>
const PROFILES = @json($profiles->getCollection()->keyBy('id'));
const ROUTES   = {
    store: '{{ route('pppoe-profiles.store') }}',
    @foreach($profiles as $p)
    {{ $p->id }}: '{{ route('pppoe-profiles.update', $p) }}',
    @endforeach
};

// ── Bulk selection ─────────────────────────────────────────────────────────
(function () {
    const checkAll   = document.getElementById('check-all');
    const rowChecks  = document.querySelectorAll('.row-check');
    const bulkBar    = document.getElementById('bulk-actions');
    const countEl    = document.getElementById('selected-count');
    const bulkSelect = document.getElementById('bulk-action-select');
    const bulkInput  = document.getElementById('bulk-action-input');
    const bulkForm   = document.getElementById('bulk-form');

    function updateBulkBar() {
        const n = document.querySelectorAll('.row-check:checked').length;
        countEl.textContent = n;
        bulkBar.classList.toggle('hidden', n === 0);
        bulkBar.classList.toggle('inline-flex', n > 0);
    }
    checkAll.addEventListener('change', function () {
        rowChecks.forEach(c => { if (!c.disabled) c.checked = this.checked; });
        updateBulkBar();
    });
    rowChecks.forEach(c => c.addEventListener('change', function () {
        checkAll.checked = [...rowChecks].filter(c => !c.disabled).every(c => c.checked);
        updateBulkBar();
    }));
    document.getElementById('bulk-apply-btn').addEventListener('click', function () {
        const action = bulkSelect.value;
        if (!action) { alert('Pilih aksi terlebih dahulu.'); return; }
        // Atur Sinkron MikroTik → buka modal pemilih MikroTik (tujuan sinkron).
        if (action === 'set-mikrotik') {
            const n = document.querySelectorAll('.row-check:checked').length;
            if (n === 0) { alert('Pilih minimal satu profile.'); return; }
            openBulkMtModal(n);
            return;
        }
        // Atur Remote Pool → buka modal pemilih pool.
        if (action === 'set-remote-pool') {
            const n = document.querySelectorAll('.row-check:checked').length;
            if (n === 0) { alert('Pilih minimal satu profile.'); return; }
            openBulkPoolModal(n);
            return;
        }
        const labels = { enable: 'Aktifkan', disable: 'Nonaktifkan', delete: 'Hapus' };
        confirmDialog(labels[action] + ' profile yang dipilih?', function () {
            bulkInput.value = action;
            bulkForm.submit();
        });
    });
})();

function changePerPage(val) {
    const url = new URL(window.location);
    url.searchParams.set('per_page', val);
    url.searchParams.set('page', 1);
    window.location = url;
}

// ── Rate-limit live preview ────────────────────────────────────────────────

function buildRateLimit() {
    const up   = v('f_up');
    const down = v('f_down');
    if (!up || !down) return '—';

    let rl = `${up}/${down}`;

    const bUp   = v('f_burst_up');
    const bDown = v('f_burst_down');
    const tUp   = v('f_thresh_up');
    const tDown = v('f_thresh_down');
    const bt    = v('f_burst_time');
    const prio  = v('f_priority');
    const laUp  = v('f_limit_at_up');
    const laDown= v('f_limit_at_down');

    const hasBurst   = bUp || bDown;
    const hasPriority= prio !== '';
    const hasLimitAt = laUp || laDown;

    if (hasBurst || hasPriority || hasLimitAt) {
        rl += ` ${bUp||'0'}/${bDown||'0'} ${tUp||'0'}/${tDown||'0'} ${bt||'0'}/${bt||'0'}`;
    }
    if (hasPriority || hasLimitAt) {
        rl += ` ${prio || '8'}`;
    }
    if (hasLimitAt) {
        rl += ` ${laUp||'0'}/${laDown||'0'}`;
    }
    return rl;
}

function v(id) {
    const el = document.getElementById(id);
    return el ? el.value.trim() : '';
}

function updatePreview() {
    document.getElementById('rl-preview').textContent = buildRateLimit();
}

// Attach input listeners
['f_up','f_down','f_burst_up','f_burst_down','f_thresh_up','f_thresh_down',
 'f_burst_time','f_priority','f_limit_at_up','f_limit_at_down'].forEach(id => {
    const el = document.getElementById(id);
    if (el) el.addEventListener('input', updatePreview);
    if (el && el.tagName === 'SELECT') el.addEventListener('change', updatePreview);
});

// ── Modal ──────────────────────────────────────────────────────────────────

function clearForm() {
    ['f_name','f_up','f_down','f_burst_up','f_burst_down','f_thresh_up','f_thresh_down',
     'f_burst_time','f_limit_at_up','f_limit_at_down','f_local','f_dns_1','f_dns_2','f_session','f_idle','f_desc']
    .forEach(id => { const el = document.getElementById(id); if (el) el.value = ''; });
    setSelect('f_priority', '');
    setSelect('f_remote', '');
    updatePreview();
}

// ── MikroTik target selector (profile form) ───────────────────────────────
function fmtToggle() {
    const dd = document.getElementById('fmt_dropdown');
    const ch = document.getElementById('fmt_chevron');
    const hidden = dd.classList.toggle('hidden');
    ch.style.transform = hidden ? '' : 'rotate(180deg)';
}
function fmtClose() {
    const dd = document.getElementById('fmt_dropdown');
    if (dd && !dd.classList.contains('hidden')) {
        dd.classList.add('hidden');
        document.getElementById('fmt_chevron').style.transform = '';
    }
}
function fmtToggleAll(checked) {
    document.querySelectorAll('.f-mt-cb').forEach(cb => cb.checked = checked);
    fmtUpdateLabel();
}
function fmtUpdateLabel() {
    const total   = document.querySelectorAll('.f-mt-cb').length;
    const checked = document.querySelectorAll('.f-mt-cb:checked').length;
    const allBox  = document.getElementById('f_mt_all');
    const label   = document.getElementById('fmt_label');
    allBox.checked = checked === total && total > 0;
    if (checked === 0) {
        label.textContent = 'Pilih MikroTik...';
        label.className = 'text-gray-400 text-sm';
    } else if (checked === total) {
        label.textContent = `Semua MikroTik aktif (${total})`;
        label.className = 'text-gray-700 text-sm';
    } else {
        label.textContent = `${checked} dari ${total} dipilih`;
        label.className = 'text-blue-700 text-sm font-medium';
    }
}
function applyMtSelection(ids, isolir) {
    const allBox  = document.getElementById('f_mt_all');
    const note    = document.getElementById('f_isolir_note');
    const trigger = document.getElementById('fmt_trigger');
    document.querySelectorAll('.f-mt-cb').forEach(cb => cb.checked = false);
    fmtClose();
    if (isolir) {
        allBox.checked  = true;
        allBox.disabled = true;
        trigger.disabled = true;
        note.classList.remove('hidden');
    } else {
        allBox.disabled  = false;
        trigger.disabled = false;
        note.classList.add('hidden');
        if (Array.isArray(ids) && ids.length) {
            ids.forEach(id => {
                const cb = document.querySelector('.f-mt-cb[value="' + id + '"]');
                if (cb) cb.checked = true;
            });
        } else {
            // Tidak ada ids spesifik → centang semua
            document.querySelectorAll('.f-mt-cb').forEach(cb => cb.checked = true);
        }
    }
    fmtUpdateLabel();
}
document.addEventListener('click', e => {
    const wrap = document.getElementById('fmt_wrap');
    if (wrap && !wrap.contains(e.target)) fmtClose();
});

function openModal() {
    document.getElementById('modal-title').innerHTML = '<i class="fas fa-sliders mr-2 text-blue-600"></i>Tambah Profile PPPoE';
    document.getElementById('submit-label').textContent = 'Simpan & Sync ke Mikrotik';
    document.getElementById('profile-form').action = ROUTES.store;
    document.getElementById('method-field').innerHTML = '';
    clearForm();
    document.getElementById('f_name').removeAttribute('readonly');
    document.getElementById('f_name').classList.remove('bg-gray-50','cursor-not-allowed');
    applyMtSelection([], false);
    document.getElementById('modal-profile').classList.remove('hidden');
}

function openEdit(id) {
    const p = PROFILES[id];
    if (!p) return;
    document.getElementById('modal-title').innerHTML = '<i class="fas fa-edit mr-2 text-blue-600"></i>Edit Profile PPPoE';
    document.getElementById('submit-label').textContent = 'Simpan & Sync ke Mikrotik';
    document.getElementById('profile-form').action = ROUTES[id];
    document.getElementById('method-field').innerHTML = '<input type="hidden" name="_method" value="PUT">';

    set('f_name',         p.name);
    set('f_up',           p.rate_limit_up);
    set('f_down',         p.rate_limit_down);
    set('f_burst_up',     p.burst_limit_up      || '');
    set('f_burst_down',   p.burst_limit_down    || '');
    set('f_thresh_up',    p.burst_threshold_up  || '');
    set('f_thresh_down',  p.burst_threshold_down|| '');
    set('f_burst_time',   p.burst_time          || '');
    set('f_limit_at_up',  p.limit_at_up         || '');
    set('f_limit_at_down',p.limit_at_down       || '');
    set('f_local',        p.local_address       || '');
    set('f_dns_1',        p.dns_1               || '');
    set('f_dns_2',        p.dns_2               || '');
    set('f_session',      p.session_timeout     || '');
    set('f_idle',         p.idle_timeout        || '');
    set('f_desc',         p.description         || '');
    setRemotePool(p.remote_address || '');
    setSelect('f_priority', p.priority !== null && p.priority !== undefined ? String(p.priority) : '');

    const isIsolir = (p.name || '').toUpperCase() === 'ISOLIR';
    if (isIsolir) {
        document.getElementById('f_name').setAttribute('readonly', 'readonly');
        document.getElementById('f_name').classList.add('bg-gray-50','cursor-not-allowed');
    } else {
        document.getElementById('f_name').removeAttribute('readonly');
        document.getElementById('f_name').classList.remove('bg-gray-50','cursor-not-allowed');
    }
    applyMtSelection(p.mikrotik_ids || [], isIsolir);

    updatePreview();
    document.getElementById('modal-profile').classList.remove('hidden');
}

function closeModal() {
    document.getElementById('modal-profile').classList.add('hidden');
}

function set(id, val)    { const el = document.getElementById(id); if (el) el.value = val; }
function setSelect(id, val) { const el = document.getElementById(id); if (el) el.value = val; }
// Set Remote Address/Pool: kalau nilai tersimpan TIDAK ada di daftar opsi (pool
// dihapus/di-rename/dari sumber lain), tambahkan sebagai opsi supaya nilai tetap
// TAMPIL & tidak hilang (ter-clear) saat profile disimpan ulang.
function setRemotePool(val) {
    const sel = document.getElementById('f_remote');
    if (!sel) return;
    if (val && ![...sel.options].some(o => o.value === val)) {
        sel.add(new Option(val + ' (tersimpan)', val));
    }
    sel.value = val;
}

document.addEventListener('keydown', e => { if (e.key === 'Escape') { closeModal(); closePoolQuickModal(); } });

// ── Quick Add IP Pool ────────────────────────────────────────────────────────
function openPoolQuickModal() {
    ['qp_name','qp_ranges','qp_comment'].forEach(id => document.getElementById(id).value = '');
    document.querySelectorAll('.qp-mt-cb, #qp_mt_all').forEach(cb => cb.checked = false);
    updateMtLabel();
    closeMtDropdown();
    document.getElementById('qp_error').classList.add('hidden');
    document.getElementById('modal-pool-quick').classList.remove('hidden');
    setTimeout(() => document.getElementById('qp_name').focus(), 50);
}
function toggleMtDropdown() {
    const dd = document.getElementById('qp_mt_dropdown');
    const ch = document.getElementById('qp_mt_chevron');
    const hidden = dd.classList.toggle('hidden');
    ch.style.transform = hidden ? '' : 'rotate(180deg)';
}
function closeMtDropdown() {
    const dd = document.getElementById('qp_mt_dropdown');
    if (dd) { dd.classList.add('hidden'); document.getElementById('qp_mt_chevron').style.transform = ''; }
}
function toggleAllMt(checked) {
    document.querySelectorAll('.qp-mt-cb').forEach(cb => cb.checked = checked);
    updateMtLabel();
}
function updateMtLabel() {
    const total   = document.querySelectorAll('.qp-mt-cb').length;
    const checked = document.querySelectorAll('.qp-mt-cb:checked').length;
    const el      = document.getElementById('qp_mt_label');
    const allCb   = document.getElementById('qp_mt_all');
    if (!el) return;
    if (allCb) allCb.checked = total > 0 && checked === total;
    if (checked === 0)       { el.textContent = 'Pilih MikroTik...';            el.className = 'text-gray-400 text-xs'; }
    else if (checked===total){ el.textContent = `Semua MikroTik (${total})`;    el.className = 'text-blue-700 text-xs font-medium'; }
    else                     { el.textContent = `${checked} dari ${total} dipilih`; el.className = 'text-blue-700 text-xs font-medium'; }
}
document.addEventListener('click', e => {
    const wrap = document.getElementById('qp_mt_wrap');
    if (wrap && !wrap.contains(e.target)) closeMtDropdown();
});
function closePoolQuickModal() {
    document.getElementById('modal-pool-quick').classList.add('hidden');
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
        const res = await fetch('{{ route("ip-pools.store") }}', {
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

// ── MikroTik target selector (import) ─────────────────────────────────────────
function impToggleMtDropdown() {
    const dd = document.getElementById('imp_mt_dropdown');
    const ch = document.getElementById('imp_mt_chevron');
    const hidden = dd.classList.toggle('hidden');
    ch.style.transform = hidden ? '' : 'rotate(180deg)';
}
function impCloseMtDropdown() {
    const dd = document.getElementById('imp_mt_dropdown');
    if (dd) { dd.classList.add('hidden'); document.getElementById('imp_mt_chevron').style.transform = ''; }
}
function impToggleAllMt(checked) {
    // "Semua" dicentang → kosongkan pilihan spesifik (tidak kirim mikrotik_ids = semua MikroTik)
    document.querySelectorAll('.imp-mt-cb').forEach(cb => cb.checked = false);
    document.getElementById('imp_mt_all').checked = true;
    impUpdateMtLabel();
}
function impUpdateMtLabel() {
    const total   = document.querySelectorAll('.imp-mt-cb').length;
    const checked = document.querySelectorAll('.imp-mt-cb:checked').length;
    const el      = document.getElementById('imp_mt_label');
    const allCb   = document.getElementById('imp_mt_all');
    if (!el) return;
    // Pilih spesifik → "Semua" otomatis off; tidak ada pilihan → "Semua" on
    allCb.checked = checked === 0;
    if (checked === 0)          { el.textContent = `Semua MikroTik aktif (${total})`;  el.className = 'text-gray-500 text-xs'; }
    else if (checked === total) { el.textContent = `Semua MikroTik aktif (${total})`;  el.className = 'text-gray-700 text-xs'; }
    else                        { el.textContent = `${checked} dari ${total} dipilih`; el.className = 'text-blue-700 text-xs font-medium'; }
}
document.addEventListener('click', e => {
    const wrap = document.getElementById('imp_mt_wrap');
    if (wrap && !wrap.contains(e.target)) impCloseMtDropdown();
});
</script>

{{-- Mini Modal: Tambah IP Pool --}}
<div id="modal-pool-quick" class="hidden fixed inset-0 flex items-center justify-center p-4" style="z-index:10002;background:rgba(0,0,0,0.45)">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-sm">
        <div class="flex items-center justify-between px-5 py-3.5 border-b border-gray-100">
            <h3 class="font-bold text-gray-800 text-sm"><i class="fas fa-network-wired mr-2 text-blue-600"></i>Tambah IP Pool</h3>
            <button type="button" onclick="closePoolQuickModal()" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
        </div>
        <form onsubmit="submitPoolQuick(event)" class="p-5 space-y-3">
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
            @if($mikrotikDevices->isNotEmpty())
            <div>
                <label class="block text-xs font-semibold text-gray-600 mb-1.5">Sinkron ke MikroTik</label>
                <div class="relative" id="qp_mt_wrap">
                    <button type="button" onclick="toggleMtDropdown()"
                            class="w-full flex items-center justify-between px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white hover:border-blue-400 focus:outline-none focus:ring-2 focus:ring-blue-500 transition-colors">
                        <span id="qp_mt_label" class="text-gray-400 text-xs">Pilih MikroTik...</span>
                        <i class="fas fa-chevron-down text-gray-400 text-xs transition-transform duration-200" id="qp_mt_chevron"></i>
                    </button>
                    <div id="qp_mt_dropdown" class="hidden absolute z-10 top-full left-0 right-0 mt-1 bg-white border border-gray-200 rounded-lg shadow-lg overflow-hidden">
                        <div class="max-h-44 overflow-y-auto divide-y divide-gray-100">
                            <label class="flex items-center gap-2.5 px-3 py-2 hover:bg-blue-50 cursor-pointer bg-gray-50">
                                <input type="checkbox" id="qp_mt_all" class="w-3.5 h-3.5 text-blue-600 rounded"
                                       onchange="toggleAllMt(this.checked)">
                                <span class="text-xs font-semibold text-gray-700">Semua MikroTik ({{ $mikrotikDevices->count() }})</span>
                            </label>
                            @foreach($mikrotikDevices as $d)
                            <label class="flex items-center gap-2.5 px-3 py-2 hover:bg-blue-50 cursor-pointer">
                                <input type="checkbox" name="mikrotik_ids[]" value="{{ $d->id }}"
                                       class="qp-mt-cb w-3.5 h-3.5 text-blue-600 rounded" onchange="updateMtLabel()">
                                <span class="text-xs text-gray-700">{{ $d->name }}</span>
                            </label>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>
            @endif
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
{{-- ═══ MODAL IMPORT / EXPORT PROFILE ═══ --}}
<div id="modal-import-profile" class="hidden fixed inset-0 flex items-center justify-center p-4" style="z-index:10000;background:rgba(0,0,0,0.5)">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-lg">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100">
            <h3 class="font-bold text-gray-800">
                <i class="fas fa-file-csv mr-2 text-amber-500"></i>Import / Export Profile PPPoE
            </h3>
            <button onclick="document.getElementById('modal-import-profile').classList.add('hidden')"
                    class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
        </div>
        <div class="p-6 space-y-5">

            {{-- Download template & export --}}
            <div class="bg-gray-50 border border-gray-200 rounded-xl p-4 space-y-3">
                <p class="text-sm font-semibold text-gray-700"><i class="fas fa-download mr-1.5 text-gray-500"></i>Unduh File</p>
                <div class="flex flex-col gap-2">
                    <a href="{{ route('pppoe-profiles.template') }}"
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
            </div>

            {{-- Upload import --}}
            <form method="POST" action="{{ route('pppoe-profiles.import') }}" enctype="multipart/form-data" class="space-y-3">
                @csrf
                <p class="text-sm font-semibold text-gray-700"><i class="fas fa-upload mr-1.5 text-gray-500"></i>Import dari CSV</p>
                <div class="bg-amber-50 border border-amber-200 rounded-xl p-3 text-xs text-amber-800 space-y-1">
                    <ul class="list-disc list-inside space-y-0.5">
                        <li>Kolom <strong>name, rate_limit_up, rate_limit_down</strong> wajib diisi.</li>
                        <li>Kolom lain kosong = tidak diset di Mikrotik.</li>
                        <li>Jika nama sudah ada, data akan <strong>diperbarui</strong>.</li>
                        <li>Profile <strong>ISOLIR</strong> otomatis dilewati.</li>
                        <li>Setelah import, data otomatis disinkronkan ke Mikrotik.</li>
                    </ul>
                </div>

                {{-- Tujuan sinkron MikroTik untuk seluruh file --}}
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1.5">Sinkron ke MikroTik</label>
                    <div class="relative" id="imp_mt_wrap">
                        <button type="button" onclick="impToggleMtDropdown()"
                                class="w-full flex items-center justify-between px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white hover:border-blue-400 focus:outline-none focus:ring-2 focus:ring-blue-500 transition-colors">
                            <span id="imp_mt_label" class="text-gray-500 text-xs">Semua MikroTik aktif ({{ $mikrotikCount }})</span>
                            <i class="fas fa-chevron-down text-gray-400 text-xs transition-transform duration-200" id="imp_mt_chevron"></i>
                        </button>
                        <div id="imp_mt_dropdown" class="hidden absolute z-10 bottom-full left-0 right-0 mb-1 bg-white border border-gray-200 rounded-lg shadow-lg overflow-hidden">
                            <div class="max-h-44 overflow-y-auto divide-y divide-gray-100">
                                <label class="flex items-center gap-2.5 px-3 py-2 hover:bg-blue-50 cursor-pointer bg-gray-50">
                                    <input type="checkbox" id="imp_mt_all" class="w-3.5 h-3.5 text-blue-600 rounded" checked
                                           onchange="impToggleAllMt(this.checked)">
                                    <span class="text-xs font-semibold text-gray-700">Semua MikroTik aktif ({{ $mikrotikCount }})</span>
                                </label>
                                @forelse($mikrotikDevices as $d)
                                <label class="flex items-center gap-2.5 px-3 py-2 hover:bg-blue-50 cursor-pointer">
                                    <input type="checkbox" name="mikrotik_ids[]" value="{{ $d->id }}"
                                           class="imp-mt-cb w-3.5 h-3.5 text-blue-600 rounded" onchange="impUpdateMtLabel()">
                                    <div class="min-w-0">
                                        <p class="text-xs text-gray-700 leading-tight">{{ $d->name }}</p>
                                        <p class="text-[11px] text-gray-400 font-mono">{{ $d->host }}</p>
                                    </div>
                                </label>
                                @empty
                                <p class="text-xs text-gray-400 px-3 py-2 italic">Belum ada MikroTik aktif.</p>
                                @endforelse
                            </div>
                        </div>
                    </div>
                    <p class="text-[11px] text-gray-400 mt-1">Berlaku untuk semua profile di file. Kosongkan (semua) jika tidak yakin.</p>
                </div>

                <div class="flex items-center gap-3">
                    <input type="file" name="file" id="profile-csv-file" accept=".xlsx,.xls,.csv" required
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

{{-- ═══ MODAL BULK: Atur Sinkron ke MikroTik ═══ --}}
<div id="bulk-mt-modal" class="hidden fixed inset-0 flex items-center justify-center p-4" style="z-index:10001;background:rgba(0,0,0,0.5)"
     onclick="if(event.target===this) closeBulkMt()">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-md">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100">
            <h3 class="font-bold text-gray-800"><i class="fas fa-server mr-2 text-blue-600"></i>Atur Sinkron ke MikroTik</h3>
            <button type="button" onclick="closeBulkMt()" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
        </div>
        <div class="p-6 space-y-4">
            <p class="text-sm text-gray-500">Atur tujuan sinkron untuk <strong id="bulk-mt-count">0</strong> profile terpilih. Pilih MikroTik tujuan, atau biarkan "Semua" agar profile disinkronkan ke semua MikroTik aktif.</p>
            <div class="relative" id="bmt_wrap">
                <button type="button" onclick="bmtToggle()" id="bmt_trigger"
                        class="w-full flex items-center justify-between px-3 py-2.5 border border-gray-300 rounded-xl text-sm bg-white hover:border-blue-400 focus:outline-none focus:ring-2 focus:ring-blue-500 transition-colors">
                    <span id="bmt_label" class="text-gray-500 text-sm">Semua MikroTik aktif ({{ $mikrotikCount }})</span>
                    <i class="fas fa-chevron-down text-gray-400 text-xs transition-transform duration-200" id="bmt_chevron"></i>
                </button>
                <div id="bmt_dropdown" class="hidden absolute z-10 top-full left-0 right-0 mt-1 bg-white border border-gray-200 rounded-xl shadow-lg overflow-hidden">
                    <div class="max-h-56 overflow-y-auto divide-y divide-gray-100">
                        <label class="flex items-center gap-2.5 px-3 py-2.5 hover:bg-blue-50 cursor-pointer bg-gray-50">
                            <input type="checkbox" id="bmt_all" class="w-4 h-4 text-blue-600 rounded" checked onchange="bmtToggleAll(this.checked)">
                            <span class="text-sm font-semibold text-gray-700">Semua MikroTik aktif ({{ $mikrotikCount }})</span>
                        </label>
                        @forelse($mikrotikDevices as $d)
                        <label class="flex items-center gap-2.5 px-3 py-2.5 hover:bg-blue-50 cursor-pointer">
                            <input type="checkbox" value="{{ $d->id }}" class="bmt-cb w-4 h-4 text-blue-600 rounded" onchange="bmtUpdateLabel()">
                            <div class="min-w-0">
                                <p class="text-sm text-gray-700 leading-tight">{{ $d->name }}</p>
                                <p class="text-xs text-gray-400 font-mono">{{ $d->host }}</p>
                            </div>
                        </label>
                        @empty
                        <p class="text-sm text-gray-400 px-3 py-2.5 italic">Belum ada MikroTik aktif.</p>
                        @endforelse
                    </div>
                </div>
            </div>
            <p class="text-[11px] text-gray-400"><i class="fas fa-info-circle"></i> Profile ISOLIR & profile reseller dilewati (selalu ke semua MikroTik). Profile akan dihapus dari MikroTik yang tidak lagi jadi tujuan.</p>
            <div class="flex justify-end gap-2 pt-1">
                <button type="button" onclick="closeBulkMt()" class="px-4 py-2 text-sm text-gray-600 border border-gray-200 rounded-xl hover:bg-gray-50">Batal</button>
                <button type="button" onclick="submitBulkMt()" class="px-5 py-2 text-sm rounded-xl font-semibold text-white bg-blue-600 hover:bg-blue-700"><i class="fas fa-save mr-1"></i> Terapkan</button>
            </div>
        </div>
    </div>
</div>
<script>
function openBulkMtModal(count) {
    document.getElementById('bulk-mt-count').textContent = count;
    // Reset ke "Semua"
    document.querySelectorAll('.bmt-cb').forEach(cb => cb.checked = false);
    bmtUpdateLabel();
    bmtClose();
    document.getElementById('bulk-mt-modal').classList.remove('hidden');
}
function closeBulkMt() { document.getElementById('bulk-mt-modal').classList.add('hidden'); }
function bmtToggle() {
    const dd = document.getElementById('bmt_dropdown');
    const open = dd.classList.toggle('hidden') === false;
    document.getElementById('bmt_chevron').style.transform = open ? 'rotate(180deg)' : '';
}
function bmtClose() {
    const dd = document.getElementById('bmt_dropdown');
    if (dd && !dd.classList.contains('hidden')) { dd.classList.add('hidden'); document.getElementById('bmt_chevron').style.transform = ''; }
}
function bmtToggleAll(checked) {
    // "Semua" dicentang → kosongkan pilihan spesifik (kirim tanpa mikrotik_ids = semua).
    document.querySelectorAll('.bmt-cb').forEach(cb => cb.checked = false);
    document.getElementById('bmt_all').checked = true;
    bmtUpdateLabel();
}
function bmtUpdateLabel() {
    const total   = document.querySelectorAll('.bmt-cb').length;
    const checked = document.querySelectorAll('.bmt-cb:checked').length;
    const allBox  = document.getElementById('bmt_all');
    const label   = document.getElementById('bmt_label');
    allBox.checked = checked === 0;
    if (checked === 0)          { label.textContent = `Semua MikroTik aktif (${total})`; label.className = 'text-gray-700 text-sm'; }
    else                        { label.textContent = `${checked} dari ${total} dipilih`; label.className = 'text-blue-700 text-sm font-medium'; }
}
document.addEventListener('click', e => { const w = document.getElementById('bmt_wrap'); if (w && !w.contains(e.target)) bmtClose(); });
function submitBulkMt() {
    const form = document.getElementById('bulk-form');
    // Bersihkan hidden mikrotik_ids lama (kalau ada sisa submit sebelumnya)
    form.querySelectorAll('input[data-bmt="1"]').forEach(el => el.remove());
    document.querySelectorAll('.bmt-cb:checked').forEach(cb => {
        const i = document.createElement('input');
        i.type = 'hidden'; i.name = 'mikrotik_ids[]'; i.value = cb.value; i.dataset.bmt = '1';
        form.appendChild(i);
    });
    document.getElementById('bulk-action-input').value = 'set-mikrotik';
    form.submit();
}
</script>

{{-- ═══ MODAL BULK: Atur Remote Pool ═══ --}}
<div id="bulk-pool-modal" class="hidden fixed inset-0 flex items-center justify-center p-4" style="z-index:10001;background:rgba(0,0,0,0.5)"
     onclick="if(event.target===this) closeBulkPool()">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-md">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100">
            <h3 class="font-bold text-gray-800"><i class="fas fa-network-wired mr-2 text-purple-600"></i>Atur Remote Pool</h3>
            <button type="button" onclick="closeBulkPool()" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
        </div>
        <div class="p-6 space-y-4">
            <p class="text-sm text-gray-500">Terapkan Remote Address / Pool ke <strong id="bulk-pool-count">0</strong> profile terpilih.</p>
            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Remote Address / Pool</label>
                <select id="bulk-pool-select"
                        class="w-full px-3 py-2.5 border border-gray-300 rounded-xl text-sm bg-white focus:outline-none focus:ring-2 focus:ring-purple-500">
                    <option value="">— Tidak Diset (kosongkan) —</option>
                    @foreach($ipPools->pluck('name')->unique()->values() as $pn)
                    <option value="{{ $pn }}">{{ $pn }}</option>
                    @endforeach
                </select>
                <p class="text-[11px] text-gray-400 mt-1"><i class="fas fa-info-circle"></i> Profile ISOLIR & reseller dilewati. Perubahan langsung di-push ke MikroTik tujuan tiap profile.</p>
            </div>
            <div class="flex justify-end gap-2 pt-1">
                <button type="button" onclick="closeBulkPool()" class="px-4 py-2 text-sm text-gray-600 border border-gray-200 rounded-xl hover:bg-gray-50">Batal</button>
                <button type="button" onclick="submitBulkPool()" class="px-5 py-2 text-sm rounded-xl font-semibold text-white bg-purple-600 hover:bg-purple-700"><i class="fas fa-save mr-1"></i> Terapkan</button>
            </div>
        </div>
    </div>
</div>
<script>
function openBulkPoolModal(count) {
    document.getElementById('bulk-pool-count').textContent = count;
    document.getElementById('bulk-pool-select').value = '';
    document.getElementById('bulk-pool-modal').classList.remove('hidden');
}
function closeBulkPool() { document.getElementById('bulk-pool-modal').classList.add('hidden'); }
function submitBulkPool() {
    const form = document.getElementById('bulk-form');
    // Bersihkan hidden remote_pool lama.
    form.querySelectorAll('input[data-bpool="1"]').forEach(el => el.remove());
    const i = document.createElement('input');
    i.type = 'hidden'; i.name = 'remote_pool'; i.value = document.getElementById('bulk-pool-select').value; i.dataset.bpool = '1';
    form.appendChild(i);
    document.getElementById('bulk-action-input').value = 'set-remote-pool';
    form.submit();
}
</script>
@endpush
@endsection
