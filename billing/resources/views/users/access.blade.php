@extends('layouts.app')
@section('title', 'Akses Tambahan — ' . $user->name)
@section('breadcrumb')
<a href="{{ route('users.index') }}" class="text-gray-400 hover:text-gray-600">Manajemen User</a>
<span class="mx-2 text-gray-300">/</span>
<span class="text-gray-600">Akses Tambahan</span>
@endsection

@section('content')
@php
use App\Http\Controllers\RoleController;

// Permission yang masih bisa dipilih (belum diwariskan role) untuk sebuah menu.
$selectablePerms = function ($perm) use ($inherited) {
    $arr = [];
    if (!in_array($perm, $inherited, true)) $arr[] = $perm;
    if (RoleController::permissionHasEdit($perm)) {
        $editPerm = RoleController::editPermissionName($perm);
        if (!in_array($editPerm, $inherited, true)) $arr[] = $editPerm;
    }
    return $arr;
};

// sectionMap: section → permission yang BISA dicentang (exclude inherited).
$sectionMap = collect($menuPermissions)->mapWithKeys(fn($g) => [
    $g['section'] => collect(RoleController::flattenItems($g['items']))
        ->flatMap(fn($it) => $selectablePerms($it['permission']))
        ->values()->all()
])->toArray();
@endphp

<div class="max-w-3xl space-y-6" x-data="accessEditor()">

    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-xl font-bold text-gray-800">Akses Tambahan per User</h1>
            <p class="text-sm text-gray-500 mt-1">
                User: <span class="font-semibold text-gray-700">{{ $user->name }}</span>
                @foreach($user->roles as $role)
                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-blue-100 text-blue-800 ml-1">
                    {{ \App\Models\User::isDeveloperRoleName($role->name) ? \App\Models\User::DEVELOPER_ROLE : $role->name }}
                </span>
                @endforeach
            </p>
        </div>
        <div class="flex gap-2">
            <button type="button" @click="selectAll()"
                    class="px-3 py-2 border border-gray-200 text-sm rounded-xl hover:bg-gray-50">
                <i class="fas fa-check-double mr-1"></i> Pilih Semua
            </button>
            <button type="button" @click="deselectAll()"
                    class="px-3 py-2 border border-gray-200 text-sm rounded-xl hover:bg-gray-50">
                <i class="fas fa-xmark mr-1"></i> Hapus Semua
            </button>
        </div>
    </div>

    {{-- Legenda --}}
    <div class="flex items-center gap-4 text-xs text-gray-500 flex-wrap">
        <span class="flex items-center gap-1.5"><i class="fas fa-eye text-blue-500"></i> <b>Lihat</b> — buka & baca menu</span>
        <span class="flex items-center gap-1.5"><i class="fas fa-pen text-amber-500"></i> <b>Edit</b> — tambah / ubah / hapus data</span>
        <span class="flex items-center gap-1.5"><i class="fas fa-lock text-green-500"></i> <b>Role</b> — sudah didapat dari role (otomatis)</span>
    </div>
    <p class="text-xs text-gray-400">
        Akses yang Anda centang di sini adalah <b>tambahan di luar role</b>. Akses bertanda
        <i class="fas fa-lock text-green-500"></i> <b>Role</b> sudah aktif dan dikelola di <a href="{{ route('roles.index') }}" class="text-blue-600 hover:underline">Manajemen Role</a>.
    </p>

    @if(session('success'))
    <div class="bg-green-50 border border-green-200 text-green-700 px-4 py-3 rounded-xl text-sm">{{ session('success') }}</div>
    @endif
    @if(session('error'))
    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-sm">{{ session('error') }}</div>
    @endif

    {{-- Kunci Layar (PIN) — reset oleh admin bila user lupa (form terpisah).
         Hanya untuk user admin (fitur PIN tak berlaku di portal reseller/teknisi/gudang/sales). --}}
    @if(empty($user->portalType()))
    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
        <div class="px-5 py-3 bg-gray-50 border-b border-gray-100">
            <span class="text-xs font-semibold text-gray-500 uppercase tracking-wider">Kunci Layar (PIN)</span>
        </div>
        <div class="px-5 py-4 flex items-start justify-between gap-4 flex-wrap">
            <div class="text-sm min-w-0">
                <span class="font-medium text-gray-800 flex items-center gap-1.5">
                    <i class="fas fa-shield-halved text-blue-500"></i> Status PIN
                    @if(!empty($user->lock_pin))
                    <span class="inline-flex items-center gap-1 text-[11px] font-medium px-2 py-0.5 rounded-full bg-green-100 text-green-700"><i class="fas fa-check-circle"></i> Aktif</span>
                    @else
                    <span class="inline-flex items-center gap-1 text-[11px] font-medium px-2 py-0.5 rounded-full bg-amber-100 text-amber-700"><i class="fas fa-triangle-exclamation"></i> Belum diset</span>
                    @endif
                </span>
                <span class="block text-gray-500 mt-0.5">
                    Reset PIN bila user <b>lupa</b>. Setelah direset, user wajib membuat PIN baru sendiri saat login
                    (admin tidak menentukan PIN). Terakhir diset:
                    {{ $user->lock_pin_set_at ? $user->lock_pin_set_at->format('d/m/Y H:i') : '—' }}.
                </span>
            </div>
            <form method="POST" action="{{ route('users.reset-lock-pin', $user) }}" id="reset-lockpin-form" class="shrink-0">
                @csrf
                <button type="button"
                        onclick="confirmDialog('Reset PIN kunci layar {{ addslashes($user->name) }}? User akan diminta membuat PIN baru saat login.', function(){ document.getElementById('reset-lockpin-form').submit(); })"
                        class="px-4 py-2 border border-rose-200 text-rose-600 text-sm rounded-xl hover:bg-rose-50 transition-colors disabled:opacity-50 disabled:cursor-not-allowed"
                        {{ empty($user->lock_pin) ? 'disabled' : '' }}>
                    <i class="fas fa-rotate-left mr-1.5"></i> Reset PIN
                </button>
            </form>
        </div>
        {{-- Admin set/ganti PIN langsung (6 digit + konfirmasi) --}}
        <div class="px-5 pb-5 pt-1 border-t border-gray-50">
            <p class="text-xs text-gray-500 mb-2">Atau setel PIN langsung untuk user ini (6 digit angka, isi dua kali).</p>
            <form method="POST" action="{{ route('users.set-lock-pin', $user) }}" class="flex items-end gap-2 flex-wrap">
                @csrf
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">PIN Baru</label>
                    <input type="password" name="pin" required inputmode="numeric" pattern="\d{6}" maxlength="6" placeholder="6 digit"
                           class="w-32 px-3 py-2 border border-gray-300 rounded-lg text-sm tracking-widest text-center focus:outline-none focus:ring-2 focus:ring-blue-400 @error('pin', 'setlockpin') border-red-400 @enderror">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">Konfirmasi</label>
                    <input type="password" name="pin_confirmation" required inputmode="numeric" pattern="\d{6}" maxlength="6" placeholder="Ulangi"
                           class="w-32 px-3 py-2 border border-gray-300 rounded-lg text-sm tracking-widest text-center focus:outline-none focus:ring-2 focus:ring-blue-400 @error('pin_confirmation', 'setlockpin') border-red-400 @enderror">
                </div>
                <button type="submit" class="px-4 py-2 bg-blue-600 text-white text-sm rounded-lg hover:bg-blue-700 transition-colors">
                    <i class="fas fa-shield-halved mr-1.5"></i> Setel PIN
                </button>
            </form>
            @error('pin', 'setlockpin')<p class="text-xs text-red-500 mt-1">{{ $message }}</p>@enderror
            @error('pin_confirmation', 'setlockpin')<p class="text-xs text-red-500 mt-1">{{ $message }}</p>@enderror
        </div>
    </div>
    @endif

    <form method="POST" action="{{ route('users.access.update', $user) }}">
        @csrf @method('PUT')

        {{-- Akses khusus (di luar grid menu) --}}
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden mb-4">
            <div class="px-5 py-3 bg-gray-50 border-b border-gray-100">
                <span class="text-xs font-semibold text-gray-500 uppercase tracking-wider">Akses Khusus</span>
            </div>
            <label class="flex items-start gap-3 px-5 py-4 cursor-pointer hover:bg-gray-50">
                <input type="hidden" name="hide_nominal" value="0">
                <input type="checkbox" name="hide_nominal" value="1" @checked($hideNominal)
                       class="mt-0.5 h-4 w-4 rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                <span class="text-sm">
                    <span class="font-medium text-gray-800 flex items-center gap-1.5">
                        <i class="fas fa-eye-slash text-rose-500"></i> Sensor Nominal
                    </span>
                    <span class="block text-gray-500 mt-0.5">
                        Sembunyikan semua nilai Rupiah untuk user ini (dashboard, invoice, laporan, dan lainnya).
                        Nominal ditampilkan sebagai <span class="font-mono">Rp •••</span>.
                    </span>
                </span>
            </label>
        </div>

        <div class="space-y-4">
            @foreach($menuPermissions as $group)
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
                {{-- Section header --}}
                <div class="px-5 py-3 bg-gray-50 border-b border-gray-100 flex items-center justify-between">
                    <span class="text-xs font-semibold text-gray-500 uppercase tracking-wider">{{ $group['section'] }}</span>
                    @if(count($sectionMap[$group['section']] ?? []) > 0)
                    <button type="button"
                            @click="toggleSection('{{ $group['section'] }}')"
                            class="text-xs text-blue-600 hover:text-blue-800">
                        <span x-text="sectionAllSelected('{{ $group['section'] }}') ? 'Hapus Semua' : 'Pilih Semua'"></span>
                    </button>
                    @endif
                </div>

                {{-- Items (flat + subgroup) --}}
                <div class="divide-y divide-gray-50">
                    @foreach($group['items'] as $item)

                    @if(($item['type'] ?? null) === 'subgroup')
                    {{-- Subgroup header --}}
                    <div class="px-5 py-2 bg-blue-50/60 border-b border-blue-100 flex items-center justify-between">
                        <span class="text-xs font-semibold text-blue-600 flex items-center gap-1.5">
                            <i class="fas {{ $item['icon'] }} text-xs"></i>
                            {{ $item['label'] }}
                        </span>
                        @php
                        $sgPerms = collect($item['children'])->flatMap(fn($ch) => $selectablePerms($ch['permission']))->values()->toJson();
                        @endphp
                        @if($sgPerms !== '[]')
                        <button type="button"
                                @click="toggleGroup({{ $sgPerms }})"
                                class="text-xs text-blue-500 hover:text-blue-700">
                            <span x-text="groupAllSelected({{ $sgPerms }}) ? 'Hapus' : 'Pilih'"></span>
                        </button>
                        @endif
                    </div>
                    @foreach($item['children'] as $child)
                        @include('users.partials.access-row', ['item' => $child, 'indent' => true])
                    @endforeach

                    @else
                        @include('users.partials.access-row', ['item' => $item, 'indent' => false])
                    @endif

                    @endforeach
                </div>
            </div>
            @endforeach
        </div>

        <div class="mt-6 flex justify-end gap-3">
            <a href="{{ route('users.index') }}"
               class="px-5 py-2.5 border border-gray-200 text-sm rounded-xl hover:bg-gray-50">Batal</a>
            <button type="submit"
                    class="px-5 py-2.5 bg-blue-600 text-white text-sm rounded-xl hover:bg-blue-700 font-medium">
                <i class="fas fa-save mr-1.5"></i> Simpan Akses Tambahan
            </button>
        </div>
    </form>

</div>
@endsection

@push('scripts')
<script>
function accessEditor() {
    const initial    = @json(array_values(array_diff($direct, $inherited)));
    const sectionMap = @json($sectionMap);

    return {
        checked: [...initial],
        sectionMap,

        add(perm)    { if (!this.checked.includes(perm)) this.checked = [...this.checked, perm]; },
        remove(perm) { this.checked = this.checked.filter(p => p !== perm); },
        setDom(val, state) {
            document.querySelectorAll('input[name="permissions[]"]')
                .forEach(cb => { if (cb.value === val) cb.checked = state; });
        },

        // Jaga invariant Edit ⇒ Lihat (kecuali Lihat sudah diwariskan role).
        onToggle(el) {
            const v = el.value;
            if (el.checked) {
                this.add(v);
                // Mencentang Edit → paksa Lihat aktif, kecuali Lihat sudah dari role.
                if (el.dataset.kind === 'edit' && el.dataset.read && el.dataset.readInherited !== '1') {
                    this.add(el.dataset.read);
                    this.setDom(el.dataset.read, true);
                }
            } else {
                this.remove(v);
                // Mematikan Lihat → matikan Edit menu yang sama.
                if (el.dataset.kind === 'read') {
                    const editV = v + '.edit';
                    this.remove(editV);
                    this.setDom(editV, false);
                }
            }
        },

        sectionAllSelected(section) {
            const perms = this.sectionMap[section] ?? [];
            return perms.length > 0 && perms.every(p => this.checked.includes(p));
        },
        toggleSection(section) {
            this._applyBulk(this.sectionMap[section] ?? [], !this.sectionAllSelected(section));
        },

        groupAllSelected(perms) {
            return perms.length > 0 && perms.every(p => this.checked.includes(p));
        },
        toggleGroup(perms) {
            this._applyBulk(perms, !this.groupAllSelected(perms));
        },

        _applyBulk(perms, state) {
            if (state) {
                this.checked = [...new Set([...this.checked, ...perms])];
            } else {
                this.checked = this.checked.filter(p => !perms.includes(p));
            }
            document.querySelectorAll('input[name="permissions[]"]')
                .forEach(cb => { if (perms.includes(cb.value)) cb.checked = state; });
        },

        selectAll() {
            const all = Object.values(this.sectionMap).flat();
            this.checked = [...new Set([...this.checked, ...all])];
            document.querySelectorAll('input[name="permissions[]"]').forEach(cb => cb.checked = true);
        },
        deselectAll() {
            this.checked = [];
            document.querySelectorAll('input[name="permissions[]"]').forEach(cb => cb.checked = false);
        },
    };
}
</script>
@endpush
