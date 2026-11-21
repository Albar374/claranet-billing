@extends('layouts.app')

@section('title', 'Akses Kamera CCTV')

@section('content')
@include('cctv._bootstrap')
@php
    $in = 'w-full min-w-0 border border-gray-300 rounded-lg px-3 py-2 text-sm bg-white text-gray-800';
    $roleStyle = [
        'admin'   => ['bg-purple-100 text-purple-700', 'Admin', 'Kelola semua kamera, pengaturan mesin; selalu melihat semua grup.'],
        'teknisi' => ['bg-blue-100 text-blue-700', 'Teknisi', 'Tambah/ubah kamera, restart stream, PTZ — dalam grup yang diizinkan.'],
        'guest'   => ['bg-gray-100 text-gray-600', 'Guest', 'Hanya melihat live/playback/event dalam grup yang diizinkan.'],
    ];
    $allGroupNames = $groups->pluck('name')->merge($orphanGroups)->unique()->values();
    $groupCounts   = (object) $groups->mapWithKeys(fn ($g) => [$g['name'] => $g['cameraCount']])->all();
@endphp

<div class="space-y-5" x-data="cctvAccessPage()">
    @include('cctv._nav')

    <div class="flex flex-col md:flex-row md:items-end justify-between gap-3">
        <div class="min-w-0">
            <h1 class="text-2xl font-bold text-gray-800 flex items-center gap-2"><i class="fas fa-user-shield text-blue-600 text-xl"></i> Akses Kamera</h1>
            <p class="text-sm text-gray-500 mt-1">Atur grup kamera yang boleh dilihat tiap user billing. Role CCTV mengikuti permission menu CCTV di <span class="font-medium">Role & Permission</span>.</p>
        </div>
        <form method="GET" class="flex gap-2 w-full md:w-auto">
            <input type="text" name="q" value="{{ $q }}" placeholder="Cari nama / username / email…" class="{{ $in }} md:w-72">
            <button class="shrink-0 px-4 py-2 rounded-lg text-sm text-white" style="background:#1d4ed8"><i class="fas fa-magnifying-glass"></i></button>
        </form>
    </div>

    @if (session('success'))<div class="p-4 bg-green-50 border border-green-200 rounded-xl text-green-700 text-sm">&#10004; {{ session('success') }}</div>@endif
    @if (session('error'))<div class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-700 text-sm">&#9888; {{ session('error') }}</div>@endif
    @if ($errors->any())<div class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-700 text-sm">&#9888; {{ $errors->first() }}</div>@endif

    @unless ($tableReady)
        <div class="p-4 bg-amber-50 border border-amber-200 rounded-xl text-amber-800 text-sm">Tabel <code>cctv_user_groups</code> belum ada. Jalankan <code>php artisan migrate</code> agar akses per grup bisa disimpan.</div>
    @endunless

    @if ($groupsError)
        <div class="p-4 bg-amber-50 border border-amber-200 rounded-xl text-amber-800 text-sm flex items-start gap-3">
            <i class="fas fa-plug-circle-xmark mt-0.5"></i>
            <div class="min-w-0">
                <p class="font-semibold">Daftar grup kamera tidak bisa diambil dari server CCTV</p>
                <p class="mt-0.5">{{ $groupsError }}</p>
                <p class="mt-1 text-xs">Akses yang sudah tersimpan tetap ditampilkan. Nama grup juga bisa diketik manual (harus sama persis dengan nama site/grup kamera).</p>
            </div>
        </div>
    @endif

    {{-- Keterangan role --}}
    <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
        @foreach ($roleStyle as $rKey => [$rCls, $rLabel, $rDesc])
            <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
                <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold {{ $rCls }}">{{ $rLabel }}</span>
                <p class="text-xs text-gray-500 mt-2">{{ $rDesc }}</p>
                <p class="text-[11px] text-gray-400 mt-1">
                    @if ($rKey === 'admin') Permission: Pengaturan CCTV (Edit), atau Administrator.
                    @elseif ($rKey === 'teknisi') Permission: Kamera & Grup (Edit).
                    @else Permission CCTV lain (Lihat). @endif
                </p>
            </div>
        @endforeach
    </div>

    <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
        <div class="px-4 py-3 border-b border-gray-100 flex flex-wrap items-center justify-between gap-2">
            <p class="text-sm font-semibold text-gray-800">{{ $users->count() }} user dengan akses CCTV</p>
            <p class="text-xs text-gray-500">Grup tersedia: {{ $groups->count() }} @if ($orphanGroups->isNotEmpty()) · {{ $orphanGroups->count() }} grup tersimpan tidak ditemukan di mesin @endif</p>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs text-gray-500 uppercase">
                    <tr>
                        <th class="px-4 py-3 text-left">User</th>
                        <th class="px-4 py-3 text-left">Role billing</th>
                        <th class="px-4 py-3 text-left">Role CCTV</th>
                        <th class="px-4 py-3 text-left">Grup kamera yang boleh dilihat</th>
                        <th class="px-4 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($users as $u)
                        @php [$rc, $rl] = $roleStyle[$u['cctvRole']] ?? $roleStyle['guest']; @endphp
                        <tr class="hover:bg-gray-50">
                            <td class="px-4 py-3">
                                <p class="font-medium text-gray-800">{{ $u['name'] }}</p>
                                <p class="text-[11px] text-gray-400">{{ $u['username'] ?: $u['email'] }}</p>
                            </td>
                            <td class="px-4 py-3">
                                <div class="flex flex-wrap gap-1">
                                    @foreach ($u['roles'] as $rn)<span class="px-2 py-0.5 rounded bg-gray-100 text-gray-600 text-[11px]">{{ $rn }}</span>@endforeach
                                </div>
                            </td>
                            <td class="px-4 py-3"><span class="px-2 py-0.5 rounded-full text-[11px] font-semibold {{ $rc }}">{{ $rl }}</span></td>
                            <td class="px-4 py-3">
                                @if ($u['cctvRole'] === 'admin')
                                    <span class="text-xs text-purple-700"><i class="fas fa-infinity mr-1"></i> Semua grup (admin)</span>
                                @elseif (empty($u['groups']))
                                    <span class="text-xs text-green-700"><i class="fas fa-globe mr-1"></i> Semua grup</span>
                                @else
                                    <div class="flex flex-wrap gap-1">
                                        @foreach ($u['groups'] as $g)
                                            <span class="px-2 py-0.5 rounded text-[11px] {{ in_array($g, $groups->pluck('name')->all(), true) || $groupsError ? 'bg-blue-50 text-blue-700' : 'bg-red-50 text-red-600 line-through' }}" @unless (in_array($g, $groups->pluck('name')->all(), true) || $groupsError) title="Grup tidak ditemukan di mesin" @endunless>{{ $g }}</span>
                                        @endforeach
                                    </div>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right whitespace-nowrap">
                                @if ($canEdit && $tableReady)
                                    <button type="button" @click='openEdit(@json($u))' class="p-1.5 text-gray-400 hover:text-blue-600 rounded-lg hover:bg-blue-50" title="Atur grup"><i class="fas fa-pen text-xs"></i></button>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-4 py-10 text-center text-gray-400">
                            {{ $q !== '' ? 'Tidak ada user yang cocok.' : 'Belum ada user yang punya permission CCTV. Beri permission menu CCTV di Role & Permission.' }}
                        </td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Modal atur grup --}}
    <div x-show="open" x-cloak class="fixed inset-0 z-[9999] flex items-center justify-center p-4" style="background:rgba(0,0,0,.45)" @click.self="open = false" @keydown.escape.window="open = false">
        <div class="bg-white rounded-2xl shadow-xl w-full max-w-lg flex flex-col overflow-hidden" style="max-height:90vh">
            <form :action="action" method="POST" class="flex flex-col min-h-0">
                @csrf
                <input type="hidden" name="_method" value="PUT">
                <div class="px-6 pt-5 pb-3 border-b border-gray-100">
                    <h3 class="text-lg font-bold text-gray-800">Akses Kamera</h3>
                    <p class="text-xs text-gray-500 mt-0.5"><span class="font-medium text-gray-700" x-text="user.name"></span> · role CCTV <span class="font-semibold" x-text="user.cctvRole"></span></p>
                </div>
                <div class="min-h-0 flex-1 overflow-y-auto px-6 py-4 space-y-4">
                    <template x-if="user.cctvRole === 'admin'">
                        <p class="p-3 rounded-lg bg-purple-50 border border-purple-100 text-xs text-purple-700">User ini admin CCTV — selalu melihat semua grup. Pilihan di bawah baru berlaku bila role-nya turun.</p>
                    </template>
                    <label class="flex items-center gap-2 text-sm text-gray-700 cursor-pointer">
                        <input type="radio" class="text-blue-600" :checked="mode === 'all'" @change="mode = 'all'"> Semua grup kamera
                    </label>
                    <label class="flex items-center gap-2 text-sm text-gray-700 cursor-pointer">
                        <input type="radio" class="text-blue-600" :checked="mode === 'selected'" @change="mode = 'selected'"> Hanya grup terpilih
                    </label>

                    <div x-show="mode === 'selected'" class="space-y-3">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-medium text-gray-600">Grup (site) kamera</span>
                            <button type="button" @click="selected = selected.length === available.length ? [] : available.slice()" class="text-[11px] text-blue-700 hover:underline" x-text="selected.length === available.length && available.length ? 'Batal semua' : 'Pilih semua'"></button>
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-1.5">
                            <template x-for="g in available" :key="g">
                                <label class="flex items-center gap-2 rounded-lg border p-2 cursor-pointer" :class="selected.includes(g) ? 'border-blue-300 bg-blue-50' : 'border-gray-200 hover:bg-gray-50'">
                                    <input type="checkbox" class="rounded text-blue-600" :value="g" x-model="selected">
                                    <span class="min-w-0 flex-1">
                                        <span class="block truncate text-xs font-medium text-gray-800" x-text="g"></span>
                                        <span class="block text-[10px]" :class="counts[g] === undefined ? 'text-red-500' : 'text-gray-400'" x-text="counts[g] === undefined ? (online ? 'tidak ada di mesin' : 'tersimpan') : (counts[g] + ' kamera')"></span>
                                    </span>
                                </label>
                            </template>
                            <p x-show="!available.length" class="text-xs text-gray-400 sm:col-span-2">Belum ada grup. Ketik nama grup di bawah.</p>
                        </div>
                        <div class="flex gap-2">
                            <input type="text" x-model="manual" @keydown.enter.prevent="addManual()" maxlength="64" placeholder="Tambah nama grup manual" class="{{ $in }}">
                            <button type="button" @click="addManual()" class="shrink-0 px-3 rounded-lg border border-gray-300 text-xs text-blue-700 hover:bg-blue-50"><i class="fas fa-plus"></i></button>
                        </div>
                        <p class="text-[11px] text-gray-400">Nama harus sama persis dengan field site/grup kamera di halaman Kamera & Grup.</p>
                        <p x-show="mode === 'selected' && !selected.length" class="text-[11px] text-amber-600">Tidak ada grup dipilih = sama dengan semua grup.</p>
                    </div>

                    <template x-for="g in (mode === 'selected' ? selected : [])" :key="'h-' + g">
                        <input type="hidden" name="groups[]" :value="g">
                    </template>
                </div>
                <div class="px-6 py-3 border-t border-gray-100 flex justify-end gap-2">
                    <button type="button" @click="open = false" class="px-4 py-2 rounded-lg text-sm border border-gray-300 text-gray-600">Batal</button>
                    <button type="submit" class="px-4 py-2 rounded-lg text-sm text-white" style="background:#1d4ed8">Simpan</button>
                </div>
            </form>
        </div>
    </div>
</div>

@push('scripts')
<script>
function cctvAccessPage() {
    const baseGroups = @json($allGroupNames);
    const counts = @json($groupCounts);
    const updateUrl = @json(url('cctv/akses')) + '/';
    return {
        open: false, action: '', user: {}, mode: 'all', selected: [], manual: '',
        available: baseGroups.slice(), counts: counts || {}, online: @json(!$groupsError),
        openEdit(u) {
            this.user = u;
            this.action = updateUrl + u.id;
            this.selected = (u.groups || []).slice();
            this.mode = this.selected.length ? 'selected' : 'all';
            this.available = Array.from(new Set(baseGroups.concat(this.selected)));
            this.manual = '';
            this.open = true;
        },
        addManual() {
            const g = this.manual.trim().slice(0, 64);
            if (!g) return;
            if (!this.available.includes(g)) this.available.push(g);
            if (!this.selected.includes(g)) this.selected.push(g);
            this.manual = '';
        },
    };
}
</script>
@endpush
@endsection
