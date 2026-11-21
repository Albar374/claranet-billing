@extends('layouts.app')
@section('title', 'Atur Akses — ' . $role->name)
@section('breadcrumb')
<a href="{{ route('roles.index') }}" class="text-gray-400 hover:text-gray-600">Manajemen Role</a>
<span class="mx-2 text-gray-300">/</span>
<span class="text-gray-600">{{ $role->name }}</span>
@endsection

@section('content')
@php
use App\Http\Controllers\RoleController;

// Semua permission (Lihat + Edit) dari sebuah menu — dipakai untuk toggle section/subgroup.
$permEntries = function ($perm) {
    $arr = [$perm];
    if (RoleController::permissionHasEdit($perm)) $arr[] = RoleController::editPermissionName($perm);
    return $arr;
};

// Bangun sectionMap: section → array permission (read + edit, flatten subgroup children)
$sectionMap = collect($menuPermissions)->mapWithKeys(fn($g) => [
    $g['section'] => collect(RoleController::flattenItems($g['items']))
        ->flatMap(fn($it) => $permEntries($it['permission']))
        ->values()->all()
])->toArray();
@endphp

@php
// Komponen baris menu (dipakai item biasa & anak subgroup)
@endphp

<div class="max-w-3xl space-y-6" x-data="roleEditor()">

    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-xl font-bold text-gray-800">Atur Hak Akses Menu</h1>
            {{-- Inline rename form --}}
            <form method="POST" action="{{ route('roles.rename', $role) }}"
                  class="flex items-center gap-2 mt-1.5" x-data="{ editing: {{ $errors->has('name') ? 'true' : 'false' }} }">
                @csrf @method('PATCH')
                <span x-show="!editing" class="text-sm text-gray-500">
                    Role: <span class="font-semibold text-gray-700">{{ $role->name }}</span>
                    <button type="button" @click="editing = true; $nextTick(() => $refs.nameInput.focus())"
                            class="ml-1.5 text-xs text-blue-500 hover:text-blue-700">
                        <i class="fas fa-pen"></i> Ubah nama
                    </button>
                </span>
                <span x-show="editing" class="flex items-center gap-1.5">
                    <input type="text" name="name" x-ref="nameInput"
                           value="{{ $role->name }}"
                           class="px-2.5 py-1 border border-blue-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 font-semibold text-gray-800"
                           style="min-width:160px">
                    <button type="submit"
                            class="px-2.5 py-1 bg-blue-600 text-white text-xs rounded-lg hover:bg-blue-700">
                        <i class="fas fa-check"></i> Simpan
                    </button>
                    <button type="button" @click="editing = false"
                            class="px-2.5 py-1 border border-gray-200 text-xs rounded-lg hover:bg-gray-50 text-gray-600">
                        Batal
                    </button>
                </span>
            </form>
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
    <div class="flex items-center gap-4 text-xs text-gray-500">
        <span class="flex items-center gap-1.5"><i class="fas fa-eye text-blue-500"></i> <b>Lihat</b> — buka & baca menu</span>
        <span class="flex items-center gap-1.5"><i class="fas fa-pen text-amber-500"></i> <b>Edit</b> — tambah / ubah / hapus data</span>
        <span class="text-gray-400">Mencentang <b>Edit</b> otomatis mengaktifkan <b>Lihat</b>.</span>
    </div>

    @if(session('success'))
    <div class="bg-green-50 border border-green-200 text-green-700 px-4 py-3 rounded-xl text-sm">{{ session('success') }}</div>
    @endif
    @if(session('error'))
    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-sm">{{ session('error') }}</div>
    @endif
    @error('name')
    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-sm"><i class="fas fa-exclamation-circle mr-1"></i>{{ $message }}</div>
    @enderror

    {{-- Sensor Nominal per role --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
        <div class="px-5 py-3 bg-gray-50 border-b border-gray-100">
            <span class="text-xs font-semibold text-gray-500 uppercase tracking-wider">Sensor Nominal</span>
            <p class="text-xs text-gray-400 mt-0.5">Sembunyikan semua nilai Rupiah (dashboard, grafik, invoice, laporan, dll.) untuk pengguna dengan role ini. Export Excel / PDF / cetak dokumen keuangan juga diblokir.</p>
        </div>
        <form method="POST" action="{{ route('roles.hide-nominal', $role) }}" class="px-5 py-4 flex items-center justify-between gap-4 flex-wrap">
            @csrf
            <input type="hidden" name="hide_nominal" value="0">
            <label class="inline-flex items-center gap-3 cursor-pointer select-none">
                <span class="relative inline-block" style="width:44px;height:24px">
                    <input type="checkbox" name="hide_nominal" value="1" class="sr-only peer"
                           {{ $role->hide_nominal ? 'checked' : '' }} onchange="this.form.submit()">
                    <span class="absolute inset-0 rounded-full transition-colors" style="background:{{ $role->hide_nominal ? '#dc2626' : '#d1d5db' }}"></span>
                    <span class="absolute rounded-full bg-white shadow transition-all" style="top:2px;width:20px;height:20px;left:{{ $role->hide_nominal ? '22px' : '2px' }}"></span>
                </span>
                <span class="text-sm font-medium {{ $role->hide_nominal ? 'text-red-700' : 'text-gray-700' }}">
                    <i class="fas {{ $role->hide_nominal ? 'fa-eye-slash' : 'fa-eye' }} mr-1"></i>
                    {{ $role->hide_nominal ? 'Nominal disembunyikan' : 'Nominal ditampilkan' }}
                </span>
            </label>
            <span class="text-xs text-gray-400">Berlaku saat halaman berikutnya dibuka.</span>
        </form>
    </div>

    {{-- Portal selector --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
        <div class="px-5 py-3 bg-gray-50 border-b border-gray-100">
            <span class="text-xs font-semibold text-gray-500 uppercase tracking-wider">Portal Akses</span>
            <p class="text-xs text-gray-400 mt-0.5">Tentukan portal mana yang diakses pengguna dengan role ini setelah login.</p>
        </div>
        <div class="px-5 py-4">
            <form method="POST" action="{{ route('roles.set-portal', $role) }}" class="flex flex-wrap gap-3 items-center">
                @csrf
                @php
                $currentPortal = $role->portal ?? '';
                $portalOptions = [
                    ''          => ['label' => 'Portal Admin',     'icon' => 'fa-shield-halved', 'color' => 'blue'],
                    'reseller'  => ['label' => 'Portal Reseller',  'icon' => 'fa-store',          'color' => 'purple'],
                    'teknisi'   => ['label' => 'Portal Teknisi',   'icon' => 'fa-wrench',         'color' => 'green'],
                    'gudang'    => ['label' => 'Portal Gudang',    'icon' => 'fa-warehouse',      'color' => 'orange'],
                    'sales'     => ['label' => 'Portal Sales',     'icon' => 'fa-handshake',      'color' => 'pink'],
                ];
                $colorMap = [
                    'blue'   => ['ring' => 'ring-blue-500',   'bg' => 'bg-blue-50',   'text' => 'text-blue-700',   'icon' => 'text-blue-500',   'border' => 'border-blue-300'],
                    'purple' => ['ring' => 'ring-purple-500', 'bg' => 'bg-purple-50', 'text' => 'text-purple-700', 'icon' => 'text-purple-500', 'border' => 'border-purple-300'],
                    'green'  => ['ring' => 'ring-green-500',  'bg' => 'bg-green-50',  'text' => 'text-green-700',  'icon' => 'text-green-500',  'border' => 'border-green-300'],
                    'orange' => ['ring' => 'ring-orange-500', 'bg' => 'bg-orange-50', 'text' => 'text-orange-700', 'icon' => 'text-orange-500', 'border' => 'border-orange-300'],
                    'pink'   => ['ring' => 'ring-pink-500',   'bg' => 'bg-pink-50',   'text' => 'text-pink-700',   'icon' => 'text-pink-500',   'border' => 'border-pink-300'],
                ];
                @endphp
                @foreach($portalOptions as $value => $opt)
                @php $c = $colorMap[$opt['color']]; $active = ($currentPortal === $value); @endphp
                <label class="flex items-center gap-2.5 px-4 py-2.5 rounded-xl border cursor-pointer transition-all
                    {{ $active ? $c['bg'] . ' ' . $c['border'] . ' ring-2 ' . $c['ring'] : 'border-gray-200 hover:bg-gray-50' }}">
                    <input type="radio" name="portal" value="{{ $value }}"
                           {{ $active ? 'checked' : '' }}
                           class="sr-only"
                           onchange="this.form.submit()">
                    <i class="fas {{ $opt['icon'] }} {{ $active ? $c['icon'] : 'text-gray-400' }} text-sm"></i>
                    <span class="text-sm font-medium {{ $active ? $c['text'] : 'text-gray-600' }}">{{ $opt['label'] }}</span>
                    @if($active)
                    <i class="fas fa-circle-check {{ $c['icon'] }} text-xs ml-0.5"></i>
                    @endif
                </label>
                @endforeach
            </form>
        </div>
    </div>

    <form method="POST" action="{{ route('roles.update', $role) }}">
        @csrf @method('PUT')

        <div class="space-y-4">
            @foreach($menuPermissions as $group)
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
                {{-- Section header --}}
                <div class="px-5 py-3 bg-gray-50 border-b border-gray-100 flex items-center justify-between">
                    <span class="text-xs font-semibold text-gray-500 uppercase tracking-wider">{{ $group['section'] }}</span>
                    <button type="button"
                            @click="toggleSection('{{ $group['section'] }}')"
                            class="text-xs text-blue-600 hover:text-blue-800">
                        <span x-text="sectionAllSelected('{{ $group['section'] }}') ? 'Hapus Semua' : 'Pilih Semua'"></span>
                    </button>
                </div>

                {{-- Items (flat + subgroup) --}}
                <div class="divide-y divide-gray-50">
                    @foreach($group['items'] as $item)

                    @if(($item['type'] ?? null) === 'subgroup')
                    {{-- ── Subgroup header ── --}}
                    <div class="px-5 py-2 bg-blue-50/60 border-b border-blue-100 flex items-center justify-between">
                        <span class="text-xs font-semibold text-blue-600 flex items-center gap-1.5">
                            <i class="fas {{ $item['icon'] }} text-xs"></i>
                            {{ $item['label'] }}
                        </span>
                        @php
                        $sgPerms = collect($item['children'])->flatMap(fn($ch) => $permEntries($ch['permission']))->values()->toJson();
                        @endphp
                        <button type="button"
                                @click="toggleGroup({{ $sgPerms }})"
                                class="text-xs text-blue-500 hover:text-blue-700">
                            <span x-text="groupAllSelected({{ $sgPerms }}) ? 'Hapus' : 'Pilih'"></span>
                        </button>
                    </div>
                    {{-- Subgroup children --}}
                    @foreach($item['children'] as $child)
                        @include('roles.partials.menu-row', ['item' => $child, 'indent' => true])
                    @endforeach

                    @else
                    {{-- ── Item biasa ── --}}
                        @include('roles.partials.menu-row', ['item' => $item, 'indent' => false])
                    @endif

                    @endforeach
                </div>
            </div>
            @endforeach
        </div>

        <div class="mt-6 flex justify-end gap-3">
            <a href="{{ route('roles.index') }}"
               class="px-5 py-2.5 border border-gray-200 text-sm rounded-xl hover:bg-gray-50">Batal</a>
            <button type="submit"
                    class="px-5 py-2.5 bg-blue-600 text-white text-sm rounded-xl hover:bg-blue-700 font-medium">
                <i class="fas fa-save mr-1.5"></i> Simpan Hak Akses
            </button>
        </div>
    </form>

</div>
@endsection

@push('scripts')
<script>
function roleEditor() {
    const initial    = @json($rolePermissions);
    const sectionMap = @json($sectionMap);

    return {
        checked: [...initial],
        sectionMap,

        add(perm)    { if (!this.checked.includes(perm)) this.checked = [...this.checked, perm]; },
        remove(perm) { this.checked = this.checked.filter(p => p !== perm); },
        setDom(val, state) {
            document.querySelectorAll(`input[name="permissions[]"]`)
                .forEach(cb => { if (cb.value === val) cb.checked = state; });
        },

        // Dipanggil saat sebuah checkbox (Lihat/Edit) berubah. Menjaga invariant Edit⇒Lihat.
        onToggle(el) {
            const v = el.value;
            if (el.checked) {
                this.add(v);
                // Mencentang Edit → paksa Lihat aktif juga.
                if (el.dataset.kind === 'edit' && el.dataset.read) {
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

        // Section-level toggle
        sectionAllSelected(section) {
            const perms = this.sectionMap[section] ?? [];
            return perms.length > 0 && perms.every(p => this.checked.includes(p));
        },
        toggleSection(section) {
            this._applyBulk(this.sectionMap[section] ?? [], !this.sectionAllSelected(section));
        },

        // Subgroup-level toggle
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
