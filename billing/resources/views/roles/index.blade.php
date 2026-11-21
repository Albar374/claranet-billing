@extends('layouts.app')
@section('title', 'Manajemen Role')
@section('breadcrumb')
<span class="text-gray-400"><i class="fas fa-shield-halved mr-1"></i> Manajemen Role</span>
@endsection

@section('content')
<div class="space-y-5">

    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Manajemen Role</h1>
            <p class="text-gray-500 text-sm mt-1">Kelola role dan hak akses menu sistem</p>
        </div>
        <button id="btn-create-modal"
                class="inline-flex items-center gap-2 px-4 py-2.5 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700 transition-colors">
            <i class="fas fa-plus"></i> Tambah Role
        </button>
    </div>

    @if(session('success'))
    <div class="px-4 py-2.5 bg-green-50 border border-green-200 text-green-700 text-sm rounded-xl">{{ session('success') }}</div>
    @endif
    @if(session('error'))
    <div class="px-4 py-2.5 bg-red-50 border border-red-200 text-red-700 text-sm rounded-xl">{{ session('error') }}</div>
    @endif

    <form id="bulk-form" method="POST" action="{{ route('roles.bulk-action') }}">
        @csrf
        <input type="hidden" name="action" id="bulk-action-input">
    <div class="bg-white rounded-xl shadow-sm border border-gray-100">

        {{-- Toolbar --}}
        <div class="flex items-center justify-between px-5 py-3 border-b border-gray-100 gap-3 flex-wrap">
            <div class="flex items-center gap-3">
                <p class="text-sm text-gray-500">{{ $roles->total() }} role terdaftar</p>
                <div id="bulk-actions" class="hidden items-center gap-2">
                    <span class="text-xs text-gray-500 font-medium"><span id="selected-count">0</span> dipilih</span>
                    <select id="bulk-action-select" class="px-2.5 py-1.5 border border-gray-200 rounded-lg text-xs focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                        <option value="">Pilih Aksi</option>
                        <option value="delete">Hapus</option>
                    </select>
                    <button type="button" id="bulk-apply-btn" class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-gray-800 text-white text-xs font-medium rounded-lg hover:bg-gray-700">
                        Terapkan
                    </button>
                </div>
            </div>
            <div class="flex items-center gap-2">
                <form method="GET" action="{{ route('roles.index') }}" class="flex items-center gap-2">
                    <input type="text" name="search" value="{{ request('search') }}"
                           placeholder="Cari nama role..."
                           class="px-3 py-1.5 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 w-48">
                    @if(request('per_page'))
                    <input type="hidden" name="per_page" value="{{ request('per_page') }}">
                    @endif
                </form>
                <span class="text-sm text-gray-500">Tampilkan:</span>
                <select onchange="changePerPage(this.value)" class="px-3 py-1.5 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                    @foreach([10, 25, 50, 100] as $n)
                    <option value="{{ $n }}" {{ request('per_page', 10) == $n ? 'selected' : '' }}>{{ $n }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        {{-- Table --}}
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead>
                    <tr class="border-b border-gray-100 bg-gray-50">
                        <th class="px-4 py-3 w-10"><input type="checkbox" id="check-all" class="w-4 h-4 text-blue-600 rounded border-gray-300"></th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase w-10">No</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Nama Role</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Portal Akses</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Jumlah User</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Hak Akses</th>
                        <th class="px-4 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                    @forelse($roles as $i => $role)
                    @php
                        $isDeveloperRole  = \App\Models\User::isDeveloperRoleName($role->name);
                        $displayRoleName  = $isDeveloperRole ? \App\Models\User::DEVELOPER_ROLE : $role->name;
                        $protectedNames   = ['Admin Keuangan','Administrator','Developer','Gudang','Helpdesk','Sales/Marketing','Teknisi'];
                        $isProtectedRole  = $isDeveloperRole || in_array($role->name, $protectedNames, true);
                    @endphp
                    <tr class="hover:bg-gray-50 transition-colors">
                        <td class="px-4 py-3">
                            @if(!$isProtectedRole)
                            <input type="checkbox" name="ids[]" value="{{ $role->id }}" class="row-check w-4 h-4 text-blue-600 rounded border-gray-300">
                            @endif
                        </td>
                        <td class="px-4 py-3 text-sm text-gray-400">{{ $roles->firstItem() + $i }}</td>
                        <td class="px-4 py-3">
                            <div class="flex items-center gap-2">
                                <div class="w-8 h-8 bg-blue-100 rounded-full flex items-center justify-center text-blue-600 flex-shrink-0">
                                    <i class="fas fa-shield-halved text-xs"></i>
                                </div>
                                <span class="text-sm font-medium text-gray-800">{{ $displayRoleName }}</span>
                                @if($isDeveloperRole)
                                <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-yellow-100 text-yellow-700">
                                    <i class="fas fa-crown mr-1"></i> Developer
                                </span>
                                @elseif($isProtectedRole)
                                <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-gray-100 text-gray-500">
                                    <i class="fas fa-lock mr-1" style="font-size:9px"></i> Bawaan
                                </span>
                                @endif
                                @if($role->hide_nominal)
                                <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-red-100 text-red-700" title="Nilai Rupiah disamarkan untuk role ini">
                                    <i class="fas fa-eye-slash mr-1" style="font-size:9px"></i> Nominal Disembunyikan
                                </span>
                                @endif
                            </div>
                        </td>
                        <td class="px-4 py-3">
                            @php
                            $portalOptions = [
                                ''         => ['label' => 'Portal Admin',    'icon' => 'fa-gauge-high',  'color' => 'bg-blue-100 text-blue-700'],
                                'reseller' => ['label' => 'Portal Reseller', 'icon' => 'fa-store',       'color' => 'bg-purple-100 text-purple-700'],
                                'teknisi'  => ['label' => 'Portal Teknisi',  'icon' => 'fa-wrench',      'color' => 'bg-green-100 text-green-700'],
                                'gudang'   => ['label' => 'Portal Gudang',   'icon' => 'fa-warehouse',   'color' => 'bg-orange-100 text-orange-700'],
                                'sales'    => ['label' => 'Portal Sales',    'icon' => 'fa-handshake',   'color' => 'bg-pink-100 text-pink-700'],
                            ];
                            $currentPortal = $role->portal ?? '';
                            $cur = $portalOptions[$currentPortal] ?? $portalOptions[''];
                            @endphp
                            @if($isDeveloperRole)
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-medium bg-blue-100 text-blue-700">
                                <i class="fas fa-gauge-high text-xs"></i> Portal Admin
                            </span>
                            @else
                            <div x-data="{ open: false }" class="relative inline-block">
                                <button @click="open = !open" type="button"
                                        class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-medium {{ $cur['color'] }} hover:opacity-80 transition-opacity">
                                    <i class="fas {{ $cur['icon'] }} text-xs"></i>
                                    {{ $cur['label'] }}
                                    <i class="fas fa-chevron-down text-xs opacity-60"></i>
                                </button>
                                <div x-show="open" @click.outside="open = false" x-cloak
                                     class="absolute left-0 top-full mt-1 w-44 bg-white border border-gray-200 rounded-xl shadow-lg z-20 overflow-hidden">
                                    @foreach($portalOptions as $val => $opt)
                                    <form method="POST" action="{{ route('roles.set-portal', $role) }}">
                                        @csrf
                                        <input type="hidden" name="portal" value="{{ $val ?: 'admin' }}">
                                        <button type="submit"
                                                class="w-full flex items-center gap-2.5 px-4 py-2.5 text-xs hover:bg-gray-50 transition-colors text-left
                                                       {{ $currentPortal === $val ? 'font-semibold text-blue-600 bg-blue-50' : 'text-gray-700' }}">
                                            <i class="fas {{ $opt['icon'] }} w-4 text-center opacity-70"></i>
                                            {{ $opt['label'] }}
                                            @if($currentPortal === $val)
                                            <i class="fas fa-check ml-auto text-blue-500"></i>
                                            @endif
                                        </button>
                                    </form>
                                    @endforeach
                                </div>
                            </div>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-sm text-gray-600">
                            {{ $role->users_count }}
                            <span class="text-gray-400 text-xs ml-0.5">user</span>
                        </td>
                        <td class="px-4 py-3 text-sm">
                            @if($isDeveloperRole)
                            <span class="text-xs text-yellow-600 font-medium">Semua akses</span>
                            @else
                            <span class="text-gray-700 font-medium">{{ $role->permissions->count() }}</span>
                            <span class="text-gray-400 text-xs ml-0.5">menu</span>
                            @endif
                        </td>
                        <td class="px-4 py-3">
                            <div class="flex items-center justify-end gap-1">
                                @if(!$isDeveloperRole)
                                <a href="{{ route('roles.edit', $role) }}"
                                   class="p-1.5 text-gray-400 hover:text-blue-600 rounded-lg hover:bg-blue-50" title="Atur Akses">
                                    <i class="fas fa-key text-sm"></i>
                                </a>
                                @endif
                                @if(!$isProtectedRole)
                                <button type="button" class="x-delete p-1.5 text-gray-400 hover:text-red-600 rounded-lg hover:bg-red-50" title="Hapus"
                                        data-url="{{ route('roles.destroy', $role) }}"
                                        data-confirm="Hapus role {{ $displayRoleName }}?">
                                    <i class="fas fa-trash text-sm"></i>
                                </button>
                                @else
                                <span class="p-1.5 text-gray-200" title="Role bawaan tidak dapat dihapus">
                                    <i class="fas fa-lock text-sm"></i>
                                </span>
                                @endif
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="6" class="px-5 py-12 text-center">
                            <i class="fas fa-shield-halved text-gray-300 text-4xl mb-3 block"></i>
                            <p class="text-gray-500 text-sm">Belum ada role</p>
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($roles->hasPages())
        <div class="px-5 py-4 border-t border-gray-100">{{ $roles->links() }}</div>
        @endif
    </div>
    </form>

</div>

{{-- Create Role Modal --}}
<div id="create-modal" class="hidden fixed inset-0 z-50 flex items-center justify-center" style="background:rgba(0,0,0,0.5)">
    <div class="bg-white rounded-2xl shadow-xl w-full max-w-md mx-4">
        <div class="flex items-center justify-between p-5 border-b border-gray-100">
            <h3 class="font-bold text-gray-900">Tambah Role Baru</h3>
            <button id="btn-cancel-modal" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
        </div>
        <form method="POST" action="{{ route('roles.store') }}" class="p-5 space-y-4">
            @csrf
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Nama Role <span class="text-red-500">*</span></label>
                <input type="text" name="name" required autofocus
                       placeholder="Contoh: teknisi, kasir, admin"
                       class="w-full px-3 py-2 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                <p class="text-xs text-gray-400 mt-1">Gunakan huruf kecil dan tanda hubung (-).</p>
            </div>
            <div class="flex gap-3 pt-1">
                <button type="submit"
                        class="flex-1 bg-blue-600 text-white py-2.5 rounded-xl text-sm font-semibold hover:bg-blue-700">Buat Role</button>
                <button type="button" id="btn-cancel-modal-2"
                        class="flex-1 bg-gray-100 text-gray-700 py-2.5 rounded-xl text-sm font-semibold hover:bg-gray-200">Batal</button>
            </div>
        </form>
    </div>
</div>

@push('scripts')
<script>
function changePerPage(val) {
    const url = new URL(window.location);
    url.searchParams.set('per_page', val);
    url.searchParams.set('page', 1);
    window.location = url;
}

// Create modal
const createModal = document.getElementById('create-modal');
document.getElementById('btn-create-modal').addEventListener('click', () => createModal.classList.remove('hidden'));
document.getElementById('btn-cancel-modal').addEventListener('click', () => createModal.classList.add('hidden'));
document.getElementById('btn-cancel-modal-2').addEventListener('click', () => createModal.classList.add('hidden'));
createModal.addEventListener('click', function(e) { if (e.target === this) this.classList.add('hidden'); });

// Bulk select
const checkAll = document.getElementById('check-all');
const rowChecks = document.querySelectorAll('.row-check');
const bulkActionsBar = document.getElementById('bulk-actions');
const bulkActionSelect = document.getElementById('bulk-action-select');
const bulkActionInput = document.getElementById('bulk-action-input');
const bulkForm = document.getElementById('bulk-form');
const countEl = document.getElementById('selected-count');

function updateBulkBar() {
    const checked = document.querySelectorAll('.row-check:checked').length;
    countEl.textContent = checked;
    bulkActionsBar.classList.toggle('hidden', checked === 0);
    bulkActionsBar.classList.toggle('inline-flex', checked > 0);
}
checkAll.addEventListener('change', function() { rowChecks.forEach(c => c.checked = this.checked); updateBulkBar(); });
rowChecks.forEach(c => c.addEventListener('change', function() { checkAll.checked = [...rowChecks].every(c => c.checked); updateBulkBar(); }));
document.getElementById('bulk-apply-btn').addEventListener('click', function() {
    const action = bulkActionSelect.value;
    if (!action) { alert('Pilih aksi terlebih dahulu.'); return; }
    confirmDialog('Hapus role yang dipilih?', () => {
        bulkActionInput.value = action;
        bulkForm.submit();
    }, 'Ya, Hapus');
    return; // stop synchronous execution
});

// x-delete inline
document.querySelectorAll('.x-delete').forEach(btn => {
    btn.addEventListener('click', function() {
        const url = this.dataset.url;
        const msg = this.dataset.confirm;
        confirmDialog(msg, function() {
            const form = document.createElement('form');
            form.method = 'POST';
            form.action = url;
            const csrf = document.createElement('input');
            csrf.type = 'hidden'; csrf.name = '_token'; csrf.value = '{{ csrf_token() }}';
            const method = document.createElement('input');
            method.type = 'hidden'; method.name = '_method'; method.value = 'DELETE';
            form.appendChild(csrf); form.appendChild(method);
            document.body.appendChild(form);
            form.submit();
        });
    });
});
</script>
@endpush
@endsection
