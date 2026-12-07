@extends('layouts.app')
@section('title', 'Cabang')
@section('breadcrumb')
<span class="text-gray-400"><i class="fas fa-code-branch mr-1"></i> Cabang</span>
@endsection

@section('content')
@php
    $inp = 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500';
    $hasNotify = view()->exists('features.branch.notify._section');
    $tabs = [
        'cabang'     => ['fa-code-branch', 'Daftar Cabang'],
        'pengguna'   => ['fa-users', 'Pengguna'],
        'pemetaan'   => ['fa-map-location-dot', 'Pemetaan Zona & Regional'],
        'sinkron'    => ['fa-rotate', 'Sinkron Pelanggan'],
        'pengaturan' => ['fa-gear', 'Pengaturan'],
    ];
    if ($hasNotify) $tabs['notifikasi'] = ['fa-bell', 'Notifikasi'];
    $activeTab = isset($tabs[$tab]) ? $tab : 'cabang';
    $staffById = $staff->keyBy('id');
@endphp
<div class="space-y-5" x-data="{ tab: '{{ $activeTab }}' }">

    <div class="flex flex-col md:flex-row md:items-end md:justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Cabang</h1>
            <p class="text-gray-500 text-sm mt-1">Kelola cabang, pengguna per cabang, dan pemetaan zona/regional. Pelanggan mengikuti cabang dari zonanya (lalu regionalnya) bila belum dipilih manual.</p>
        </div>
    </div>

    @unless($settings['branch_enabled'])
    <div class="px-4 py-2.5 bg-yellow-50 border border-yellow-200 text-yellow-800 text-sm rounded-xl">
        <i class="fas fa-circle-info mr-1"></i> Fitur Multi Cabang sedang <b>nonaktif</b> — data cabang bisa disiapkan di sini, tetapi belum ada pembatasan data per cabang dan pemilih cabang belum tampil. Aktifkan di tab <b>Pengaturan</b>.
    </div>
    @endunless

    @unless($canManage)
    <div class="px-4 py-2.5 bg-gray-50 border border-gray-200 text-gray-600 text-sm rounded-xl">
        <i class="fas fa-eye mr-1"></i> Anda hanya memiliki akses <b>lihat</b> di halaman ini.
    </div>
    @endunless

    @if($errors->any())
    <div class="px-4 py-2.5 bg-red-50 border border-red-200 text-red-700 text-sm rounded-xl">
        <ul class="list-disc list-inside">@foreach($errors->all() as $err)<li>{{ $err }}</li>@endforeach</ul>
    </div>
    @endif

    {{-- Tab --}}
    <div class="flex flex-wrap gap-1 bg-white rounded-xl border border-gray-100 shadow-sm p-1">
        @foreach($tabs as $key => [$icon, $label])
        <button type="button" @click="tab = '{{ $key }}'; history.replaceState(null, '', '?tab={{ $key }}')"
                :class="tab === '{{ $key }}' ? 'bg-blue-600 text-white shadow-sm' : 'text-gray-600 hover:bg-gray-100'"
                class="px-3 py-2 rounded-lg text-sm font-medium inline-flex items-center gap-2">
            <i class="fas {{ $icon }}"></i> {{ $label }}
        </button>
        @endforeach
    </div>

    {{-- ═══ DAFTAR CABANG ═══ --}}
    <div x-show="tab === 'cabang'" x-cloak class="space-y-4" x-data="{ editing: null, adding: {{ $errors->any() && !old('_method') ? 'true' : 'false' }} }">
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
            <div class="px-4 py-3 border-b border-gray-100 flex items-center justify-between">
                <h2 class="font-semibold text-gray-800">Daftar Cabang <span class="text-gray-400 font-normal text-sm">({{ $branches->count() }})</span></h2>
                @if($canManage)
                <button type="button" @click="adding = !adding" class="inline-flex items-center gap-2 px-3 py-1.5 bg-blue-600 text-white text-sm font-medium rounded-lg hover:bg-blue-700"><i class="fas fa-plus"></i> Tambah Cabang</button>
                @endif
            </div>
            @if($canManage)
            <div x-show="adding" x-cloak class="px-4 py-4 border-b border-gray-100 bg-blue-50/40">
                @include('features.branch._form', ['branch' => null])
            </div>
            @endif
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 text-gray-600 text-xs uppercase">
                        <tr>
                            <th class="px-4 py-2 text-left">Cabang</th>
                            <th class="px-4 py-2 text-left">Kontak</th>
                            <th class="px-4 py-2 text-left">Kepala</th>
                            <th class="px-4 py-2 text-right">Pelanggan</th>
                            <th class="px-4 py-2 text-right">Zona</th>
                            <th class="px-4 py-2 text-right">Regional</th>
                            <th class="px-4 py-2 text-right">Pengguna</th>
                            <th class="px-4 py-2 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse($branches as $b)
                        <tr class="{{ $b->is_active ? '' : 'bg-gray-50 text-gray-400' }}">
                            <td class="px-4 py-2">
                                <div class="flex items-center gap-2">
                                    @if($b->logo_path)<img src="{{ \App\Support\Features\Branch\BranchAdmin::logoUrl($b->logo_path) }}" alt="" class="h-6 w-6 object-contain rounded">@endif
                                    <div>
                                        <div class="font-medium text-gray-800">{{ $b->name }}</div>
                                        <div class="text-xs text-gray-400">{{ $b->code }} @unless($b->is_active)<span class="ml-1 px-1.5 py-0.5 rounded bg-gray-200 text-gray-600">nonaktif</span>@endunless</div>
                                    </div>
                                </div>
                            </td>
                            <td class="px-4 py-2 text-xs text-gray-600">
                                @if($b->address)<div>{{ $b->address }}</div>@endif
                                @if($b->phone || $b->whatsapp)<div>{{ collect([$b->phone, $b->whatsapp ? 'WA ' . $b->whatsapp : null])->filter()->implode(' · ') }}</div>@endif
                                @if($b->email)<div>{{ $b->email }}</div>@endif
                                @if($b->bank_accounts)<div class="text-gray-400">{{ count($b->bank_accounts) }} rekening</div>@endif
                            </td>
                            <td class="px-4 py-2 text-xs">{{ $b->head_user_id ? ($staffById[$b->head_user_id]->name ?? ('User #' . $b->head_user_id)) : '—' }}</td>
                            <td class="px-4 py-2 text-right">{{ number_format($b->customers_count) }}</td>
                            <td class="px-4 py-2 text-right">{{ number_format($b->zones_count) }}</td>
                            <td class="px-4 py-2 text-right">{{ number_format($b->regionals_count) }}</td>
                            <td class="px-4 py-2 text-right">{{ number_format($b->users_count) }}</td>
                            <td class="px-4 py-2 text-right whitespace-nowrap">
                                @if($canManage)
                                <button type="button" @click="editing = editing === {{ $b->id }} ? null : {{ $b->id }}" class="text-blue-600 hover:text-blue-800 px-1" title="Ubah"><i class="fas fa-pen"></i></button>
                                <form method="POST" action="{{ route('branches.destroy', $b->id) }}" class="inline" onsubmit="return confirm('Hapus cabang {{ addslashes($b->name) }}? Zona, regional & pengguna akan dilepas dari cabang ini.')">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="text-red-500 hover:text-red-700 px-1" title="Hapus"><i class="fas fa-trash"></i></button>
                                </form>
                                @endif
                            </td>
                        </tr>
                        @if($canManage)
                        <tr x-show="editing === {{ $b->id }}" x-cloak>
                            <td colspan="8" class="px-4 py-4 bg-blue-50/40">@include('features.branch._form', ['branch' => $b])</td>
                        </tr>
                        @endif
                        @empty
                        <tr><td colspan="8" class="px-4 py-8 text-center text-gray-400">Belum ada cabang.{{ $canManage ? ' Klik "Tambah Cabang" atau impor lewat Pengaturan → Import Data.' : '' }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    {{-- ═══ PENGGUNA ═══ --}}
    <div x-show="tab === 'pengguna'" x-cloak class="space-y-4">
        <div class="px-4 py-2.5 bg-blue-50 border border-blue-100 text-blue-800 text-sm rounded-xl">
            <i class="fas fa-circle-info mr-1"></i> User yang ditugaskan ke cabang hanya melihat data cabangnya. User tanpa cabang
            {{ $settings['branch_unassigned_sees_all'] ? 'melihat semua cabang' : 'tidak melihat data pelanggan' }} (atur di tab Pengaturan).
            Administrator & Developer selalu melihat semua cabang. Penugasan juga bisa diatur dari halaman Edit User.
        </div>
        @forelse($branches as $b)
        @php $assigned = $usersByBranch[$b->id] ?? []; @endphp
        <form method="POST" action="{{ route('branches.users.update', $b->id) }}" class="bg-white rounded-xl border border-gray-100 shadow-sm"
              x-data="{ open: false, q: '' }">
            @csrf
            <button type="button" @click="open = !open" class="w-full px-4 py-3 flex items-center justify-between text-left">
                <span class="font-semibold text-gray-800">{{ $b->name }} <span class="text-xs text-gray-400 font-normal">{{ $b->code }}</span></span>
                <span class="text-sm text-gray-500">{{ count($assigned) }} pengguna <i class="fas ml-1" :class="open ? 'fa-chevron-up' : 'fa-chevron-down'"></i></span>
            </button>
            <div x-show="open" x-cloak class="px-4 pb-4 space-y-3 border-t border-gray-100 pt-3">
                <input type="text" x-model="q" placeholder="Cari nama / email…" class="{{ $inp }} max-w-sm">
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-1 max-h-80 overflow-y-auto">
                    @foreach($staff as $s)
                    @php $hay = mb_strtolower($s->name . ' ' . $s->email); @endphp
                    <label class="flex items-start gap-2 px-2 py-1.5 rounded hover:bg-gray-50 text-sm" x-show="!q || @js($hay).includes(q.toLowerCase())">
                        <input type="checkbox" name="user_ids[]" value="{{ $s->id }}" @checked(in_array((int) $s->id, $assigned, true)) @disabled(!$canManage) class="mt-0.5 rounded border-gray-300 text-blue-600">
                        <span>
                            <span class="text-gray-800">{{ $s->name }}</span>
                            <span class="block text-xs text-gray-400">{{ $s->roles->pluck('name')->implode(', ') ?: 'tanpa role' }}</span>
                        </span>
                    </label>
                    @endforeach
                </div>
                @if($canManage)
                <div class="flex justify-end">
                    <button type="submit" class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-lg hover:bg-blue-700"><i class="fas fa-save"></i> Simpan Pengguna</button>
                </div>
                @endif
            </div>
        </form>
        @empty
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm px-4 py-8 text-center text-gray-400">Belum ada cabang.</div>
        @endforelse
    </div>

    {{-- ═══ PEMETAAN ═══ --}}
    <div x-show="tab === 'pemetaan'" x-cloak class="space-y-5">
        <div class="px-4 py-2.5 bg-blue-50 border border-blue-100 text-blue-800 text-sm rounded-xl">
            <i class="fas fa-circle-info mr-1"></i> Pelanggan baru/diubah tanpa cabang otomatis mengikuti cabang <b>zona</b>-nya, lalu <b>regional</b>-nya.
            Setelah mengubah pemetaan, jalankan <b>Sinkron Pelanggan</b> agar pelanggan lama ikut.
        </div>

        @foreach([
            ['zones', 'Zona', $zones, route('branches.zones.update')],
            ['regionals', 'Regional Paket', $regionals, route('branches.regionals.update')],
        ] as [$kind, $title, $rows, $action])
        <form method="POST" action="{{ $action }}" class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden"
              x-data="{ q: '', all: false }">
            @csrf
            <div class="px-4 py-3 border-b border-gray-100 flex flex-wrap items-center gap-3 justify-between">
                <h2 class="font-semibold text-gray-800">{{ $title }} <span class="text-gray-400 font-normal text-sm">({{ $rows->count() }})</span></h2>
                <div class="flex flex-wrap items-center gap-2">
                    <input type="text" x-model="q" placeholder="Cari {{ mb_strtolower($title) }}…" class="px-3 py-1.5 border border-gray-300 rounded-lg text-sm">
                    @if($canManage)
                    <select name="bulk_branch_id" data-no-search class="px-3 py-1.5 border border-gray-300 rounded-lg text-sm bg-white">
                        <option value="">— Lepas dari cabang —</option>
                        @foreach($branchOptions as $id => $label)<option value="{{ $id }}">{{ $label }}</option>@endforeach
                    </select>
                    <button type="submit" name="mode" value="bulk" class="px-3 py-1.5 bg-white border border-gray-300 text-gray-700 text-sm rounded-lg hover:bg-gray-50"><i class="fas fa-check-double mr-1"></i> Terapkan ke yang dicentang</button>
                    @endif
                </div>
            </div>
            <div class="overflow-x-auto max-h-[32rem] overflow-y-auto">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 text-gray-600 text-xs uppercase sticky top-0">
                        <tr>
                            @if($canManage)<th class="px-3 py-2 w-8"><input type="checkbox" x-model="all" @change="$el.closest('form').querySelectorAll('input.js-row-pick').forEach(c => { if (c.closest('tr').style.display !== 'none') c.checked = all })" class="rounded border-gray-300"></th>@endif
                            <th class="px-3 py-2 text-left">{{ $title }}</th>
                            <th class="px-3 py-2 text-left">{{ $kind === 'zones' ? 'Regional' : 'Zona' }}</th>
                            <th class="px-3 py-2 text-right">Pelanggan</th>
                            <th class="px-3 py-2 text-left w-64">Cabang</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse($rows as $r)
                        @php $hay = mb_strtolower($r->name . ' ' . ($kind === 'zones' ? ($r->regional_name ?? '') : ($r->code ?? ''))); @endphp
                        <tr x-show="!q || @js($hay).includes(q.toLowerCase())" class="{{ $r->is_active ? '' : 'text-gray-400' }}">
                            @if($canManage)<td class="px-3 py-1.5"><input type="checkbox" name="ids[]" value="{{ $r->id }}" class="js-row-pick rounded border-gray-300"></td>@endif
                            <td class="px-3 py-1.5">
                                {{ $r->name }}
                                @if($kind === 'regionals' && $r->code)<span class="text-xs text-gray-400">({{ $r->code }})</span>@endif
                                @if($kind === 'zones' && $r->reseller_id)<span class="ml-1 text-[10px] px-1.5 py-0.5 rounded bg-purple-100 text-purple-700">mitra</span>@endif
                                @unless($r->is_active)<span class="ml-1 text-[10px] px-1.5 py-0.5 rounded bg-gray-200 text-gray-600">nonaktif</span>@endunless
                            </td>
                            <td class="px-3 py-1.5 text-xs text-gray-500">{{ $kind === 'zones' ? ($r->regional_name ?? '—') : number_format($r->zones) . ' zona' }}</td>
                            <td class="px-3 py-1.5 text-right">{{ number_format($r->customers) }}</td>
                            <td class="px-3 py-1.5">
                                @if($canManage)
                                <select name="map[{{ $r->id }}]" data-no-search class="w-full px-2 py-1 border border-gray-300 rounded-lg text-sm bg-white">
                                    <option value="">— Tanpa cabang —</option>
                                    @foreach($branchOptions as $id => $label)<option value="{{ $id }}" @selected((int) $r->branch_id === (int) $id)>{{ $label }}</option>@endforeach
                                </select>
                                @else
                                {{ $r->branch_id ? ($branchOptions[$r->branch_id] ?? ('#' . $r->branch_id)) : '—' }}
                                @endif
                            </td>
                        </tr>
                        @empty
                        <tr><td colspan="5" class="px-4 py-6 text-center text-gray-400">Belum ada data {{ mb_strtolower($title) }}.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($canManage && $rows->isNotEmpty())
            <div class="px-4 py-3 border-t border-gray-100 flex justify-end">
                <button type="submit" name="mode" value="rows" class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-lg hover:bg-blue-700"><i class="fas fa-save"></i> Simpan Pemetaan {{ $title }}</button>
            </div>
            @endif
        </form>
        @endforeach
    </div>

    {{-- ═══ SINKRON ═══ --}}
    <div x-show="tab === 'sinkron'" x-cloak class="space-y-4">
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
            @foreach([
                ['Total pelanggan', $preview['total'], 'text-gray-800'],
                ['Tanpa cabang', $preview['without_branch'], 'text-amber-600'],
                ['Akan diisi (sinkron)', $preview['fill'], 'text-blue-600'],
                ['Tanpa pemetaan', $preview['unmapped'], 'text-red-600'],
            ] as [$lbl, $val, $cls])
            <div class="bg-white rounded-xl border border-gray-100 shadow-sm px-4 py-3">
                <div class="text-xs text-gray-500">{{ $lbl }}</div>
                <div class="text-xl font-bold {{ $cls }}">{{ number_format($val) }}</div>
            </div>
            @endforeach
        </div>

        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4 space-y-3">
            <h2 class="font-semibold text-gray-800">Pratinjau Sinkron (dry-run)</h2>
            @if($preview['fill_by_branch'])
            <table class="text-sm">
                <tbody>
                    @foreach($preview['fill_by_branch'] as $bid => $n)
                    <tr><td class="pr-6 py-0.5 text-gray-600">{{ $branchOptions[$bid] ?? ('Cabang #' . $bid) }}</td><td class="text-right font-medium">+{{ number_format($n) }}</td></tr>
                    @endforeach
                </tbody>
            </table>
            @else
            <p class="text-sm text-gray-500">Tidak ada pelanggan tanpa cabang yang bisa dipetakan dari zona/regional saat ini.</p>
            @endif
            <p class="text-xs text-gray-500">
                {{ number_format($preview['unmapped']) }} pelanggan tanpa cabang tidak punya zona/regional yang dipetakan — petakan dulu di tab Pemetaan, atau pilih cabang manual di form pelanggan.
                Mode <b>paksa</b> akan memetakan ulang {{ number_format($preview['force_changes']) }} pelanggan yang cabangnya berbeda dari pemetaan zona/regional (termasuk pilihan manual).
            </p>
            @if($canManage)
            <form method="POST" action="{{ route('branches.sync.store') }}" class="flex flex-wrap items-center gap-3 pt-1"
                  onsubmit="return !this.force.checked || confirm('Mode paksa memetakan ulang SEMUA pelanggan sesuai zona/regional (pilihan manual ikut berubah). Lanjutkan?')">
                @csrf
                <label class="inline-flex items-center gap-2 text-sm text-gray-700"><input type="checkbox" name="force" value="1" class="rounded border-gray-300"> Paksa petakan ulang semua</label>
                <button type="submit" class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-lg hover:bg-blue-700"><i class="fas fa-rotate"></i> Sinkronkan</button>
                <span class="text-xs text-gray-400">Hanya perusahaan yang sedang aktif.</span>
            </form>
            @endif
            @if(session('branch_sync_output'))
            <pre class="text-xs bg-gray-900 text-gray-100 rounded-lg p-3 overflow-x-auto whitespace-pre-wrap">{{ session('branch_sync_output') }}</pre>
            @endif
        </div>
    </div>

    {{-- ═══ PENGATURAN ═══ --}}
    <div x-show="tab === 'pengaturan'" x-cloak>
        <form method="POST" action="{{ route('branches.settings.update') }}" class="bg-white rounded-xl border border-gray-100 shadow-sm p-4 space-y-4">
            @csrf
            @foreach([
                'branch_enabled'             => 'Membatasi daftar & laporan pelanggan, tagihan, pembayaran dan tiket sesuai cabang user, serta menampilkan pemilih cabang di header.',
                'branch_unassigned_sees_all' => 'Bila aktif, user yang belum ditugaskan ke cabang mana pun tetap melihat semua cabang. Bila nonaktif, user tersebut tidak melihat data pelanggan sama sekali sampai ditugaskan.',
                'branch_invoice_profile'     => 'Tagihan (cetak/PDF/publik), portal pelanggan dan pesan WA tagihan memakai nama, alamat, kontak, rekening & catatan cabang pelanggan bila diisi.',
            ] as $key => $hint)
            <label class="flex items-start gap-3">
                <input type="checkbox" name="{{ $key }}" value="1" @checked($settings[$key]) @disabled(!$canManage) class="mt-1 rounded border-gray-300 text-blue-600">
                <span>
                    <span class="block text-sm font-medium text-gray-800">{{ \App\Support\Features\Branch\BranchAdmin::SETTINGS[$key][0] }}</span>
                    <span class="block text-xs text-gray-500">{{ $hint }}</span>
                </span>
            </label>
            @endforeach
            @if($canManage)
            <div class="flex justify-end">
                <button type="submit" class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-lg hover:bg-blue-700"><i class="fas fa-save"></i> Simpan Pengaturan</button>
            </div>
            @endif
        </form>
    </div>

    {{-- ═══ NOTIFIKASI (Operasional per Cabang — partial modul lain) ═══ --}}
    @if($hasNotify)
    <div x-show="tab === 'notifikasi'" x-cloak>
        @includeIf('features.branch.notify._section')
    </div>
    @endif
</div>
@endsection
