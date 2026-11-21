@extends('layouts.app')
@section('title', 'Manajemen User')
@section('breadcrumb')
<span class="text-gray-400"><i class="fas fa-user-gear mr-1"></i> Manajemen User</span>
@endsection

@section('content')
@php
    $userImpersonation = app(\App\Services\UserImpersonationService::class);
    $canImpersonateUsers = $userImpersonation->canStartFrom(auth()->user());
@endphp
<div class="space-y-5">

    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Manajemen User</h1>
            <p class="text-gray-500 text-sm mt-1">Kelola akun dan hak akses pengguna sistem</p>
        </div>
        <a href="{{ route('users.create') }}" class="inline-flex items-center gap-2 px-4 py-2.5 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700 transition-colors">
            <i class="fas fa-user-plus"></i> Tambah User
        </a>
    </div>

    @if(session('success'))
    <div class="px-4 py-2.5 bg-green-50 border border-green-200 text-green-700 text-sm rounded-xl">{{ session('success') }}</div>
    @endif

    {{-- Filter bar --}}
    <form method="GET" action="{{ route('users.index') }}" class="flex flex-wrap gap-2">
        <div class="relative flex-1 min-w-[200px]">
            <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-sm pointer-events-none"></i>
            <input type="text" name="q" value="{{ request('q') }}"
                   placeholder="Cari nama, username, email, no. HP..."
                   autocomplete="off"
                   class="w-full pl-9 pr-3 py-2 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
        </div>
        <select name="role"
                class="px-3 py-2 border border-gray-200 rounded-xl text-sm bg-white focus:outline-none focus:ring-2 focus:ring-blue-500">
            <option value="">Semua Role</option>
            @foreach($roles as $r)
            <option value="{{ $r }}" {{ request('role') === $r ? 'selected' : '' }}>
                {{ \App\Models\User::isDeveloperRoleName($r) ? \App\Models\User::DEVELOPER_ROLE : $r }}
            </option>
            @endforeach
        </select>
        <select name="status"
                class="px-3 py-2 border border-gray-200 rounded-xl text-sm bg-white focus:outline-none focus:ring-2 focus:ring-blue-500">
            <option value="">Semua Status</option>
            <option value="1" {{ request('status') === '1' ? 'selected' : '' }}>Aktif</option>
            <option value="0" {{ request('status') === '0' ? 'selected' : '' }}>Nonaktif</option>
        </select>
        <button type="submit"
                class="px-4 py-2 bg-blue-600 text-white text-sm rounded-xl hover:bg-blue-700 transition-colors">
            <i class="fas fa-filter mr-1"></i> Filter
        </button>
        @if(request('q') || request('role') || request('status') !== null && request('status') !== '')
        <a href="{{ route('users.index', ['per_page' => request('per_page')]) }}"
           class="px-4 py-2 border border-gray-200 text-sm rounded-xl hover:bg-gray-50 text-gray-600 transition-colors">
            <i class="fas fa-xmark mr-1"></i> Reset
        </a>
        @endif
    </form>

    <form id="bulk-form" method="POST" action="{{ route('users.bulk-action') }}">
        @csrf
        <input type="hidden" name="action" id="bulk-action-input">
    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <div class="flex items-center justify-between px-5 py-3 border-b border-gray-100 gap-3 flex-wrap">
            <div class="flex items-center gap-3">
                <p class="text-sm text-gray-500">{{ $users->total() }} user ditemukan</p>
                <div id="bulk-actions" class="hidden items-center gap-2">
                    <span class="text-xs text-gray-500 font-medium"><span id="selected-count">0</span> dipilih</span>
                    <select id="bulk-action-select" class="px-2.5 py-1.5 border border-gray-200 rounded-lg text-xs focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                        <option value="">Pilih Aksi</option>
                        <option value="enable">Aktifkan</option>
                        <option value="disable">Nonaktifkan</option>
                        <option value="delete">Hapus</option>
                    </select>
                    <button type="button" id="bulk-apply-btn" class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-gray-800 text-white text-xs font-medium rounded-lg hover:bg-gray-700">
                        Terapkan
                    </button>
                </div>
            </div>
            <div class="flex items-center gap-2">
                <span class="text-sm text-gray-500">Tampilkan:</span>
                <select onchange="changePerPage(this.value)" class="px-3 py-1.5 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                    @foreach([10, 25, 50, 100] as $n)
                    <option value="{{ $n }}" {{ request('per_page', 10) == $n ? 'selected' : '' }}>{{ $n }}</option>
                    @endforeach
                </select>
            </div>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead>
                    <tr class="border-b border-gray-100 bg-gray-50">
                        <th class="px-4 py-3 w-10"><input type="checkbox" id="check-all" class="w-4 h-4 text-blue-600 rounded border-gray-300"></th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase w-10">No</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Nama</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Username</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Email</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Role</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Status</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Dibuat</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Terakhir Login</th>
                        <th class="px-4 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                    @forelse($users as $i => $user)
                    <tr class="hover:bg-gray-50 transition-colors">
                        <td class="px-4 py-3">
                            @if($user->id !== auth()->id())
                            <input type="checkbox" name="ids[]" value="{{ $user->id }}" class="row-check w-4 h-4 text-blue-600 rounded border-gray-300">
                            @endif
                        </td>
                        <td class="px-4 py-3 text-sm text-gray-400">{{ $users->firstItem() + $i }}</td>
                        <td class="px-4 py-3">
                            <div class="flex items-center gap-3">
                                <div class="w-8 h-8 bg-blue-100 rounded-full flex items-center justify-center text-blue-600 font-bold text-xs flex-shrink-0">
                                    {{ strtoupper(substr($user->name, 0, 1)) }}
                                </div>
                                <div class="text-sm font-medium text-gray-800">{{ $user->name }}</div>
                            </div>
                        </td>
                        <td class="px-4 py-3 text-sm font-mono text-gray-600">{{ $user->username }}</td>
                        <td class="px-4 py-3 text-sm text-gray-600">{{ $user->email }}</td>
                        <td class="px-4 py-3">
                            @foreach($user->roles as $role)
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-blue-100 text-blue-800">
                                {{ \App\Models\User::isDeveloperRoleName($role->name) ? \App\Models\User::DEVELOPER_ROLE : $role->name }}
                            </span>
                            @endforeach
                        </td>
                        <td class="px-4 py-3">
                            @if($user->is_active)
                            <span class="badge-active">Aktif</span>
                            @else
                            <span class="badge-suspended">Nonaktif</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-sm text-gray-500">{{ $user->created_at->format('d M Y') }}</td>
                        <td class="px-4 py-3 text-sm whitespace-nowrap">
                            @if($user->last_login)
                                <div class="text-gray-700" title="{{ $user->last_login->format('d M Y H:i:s') }}">{{ $user->last_login->format('d M Y H:i') }}</div>
                                <div class="text-xs text-gray-400">{{ $user->last_login->diffForHumans() }}</div>
                                <div class="text-xs font-mono text-gray-500"><i class="fas fa-network-wired text-[10px] mr-1"></i>{{ $user->last_login_ip ?: '-' }}</div>
                            @else
                                <span class="text-xs text-gray-400">Belum pernah</span>
                            @endif
                        </td>
                        <td class="px-4 py-3">
                            @php
                                // Sembunyikan tombol modif kalau target user adalah Developer dan current user bukan Developer.
                                $isProtectedTarget = $user->isDeveloper() && !auth()->user()->isDeveloper();
                            @endphp
                            <div class="flex items-center gap-1">
                                @if($isProtectedTarget)
                                    <span class="text-xs text-gray-400 italic px-2">
                                        <i class="fas fa-shield-halved text-gray-300 mr-1"></i> Dilindungi
                                    </span>
                                @else
                                <a href="{{ route('users.access', $user) }}" class="p-1.5 text-gray-400 hover:text-green-600 rounded-lg hover:bg-green-50" title="Akses Tambahan">
                                    <i class="fas fa-user-lock text-sm"></i>
                                </a>
                                <a href="{{ route('users.edit', $user) }}" class="p-1.5 text-gray-400 hover:text-yellow-600 rounded-lg hover:bg-yellow-50" title="Edit">
                                    <i class="fas fa-edit text-sm"></i>
                                </a>
                                @if($user->id !== auth()->id())
                                @if($canImpersonateUsers && $user->is_active)
                                <button type="button"
                                    class="x-impersonate p-1.5 text-gray-400 hover:text-indigo-600 rounded-lg hover:bg-indigo-50"
                                    title="Login sebagai user ini"
                                    data-url="{{ route('users.impersonate', $user) }}"
                                    data-message="Masuk sebagai user {{ $user->name }}?">
                                    <i class="fas fa-user-secret text-sm"></i>
                                </button>
                                @endif
                                <form method="POST" action="{{ route('users.toggle', $user) }}">@csrf
                                    <button type="submit" class="p-1.5 text-gray-400 hover:text-blue-600 rounded-lg hover:bg-blue-50" title="{{ $user->is_active ? 'Nonaktifkan' : 'Aktifkan' }}">
                                        <i class="fas {{ $user->is_active ? 'fa-toggle-on' : 'fa-toggle-off' }} text-sm"></i>
                                    </button>
                                </form>
                                <button type="button" class="x-delete p-1.5 text-gray-400 hover:text-red-600 rounded-lg hover:bg-red-50" title="Hapus"
                                    data-url="{{ route('users.destroy', $user) }}"
                                    data-confirm="Hapus user {{ $user->name }}?">
                                    <i class="fas fa-trash text-sm"></i>
                                </button>
                                @endif
                                @endif
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="10" class="px-5 py-12 text-center">
                            <i class="fas fa-users text-gray-300 text-4xl mb-3 block"></i>
                            <p class="text-gray-500 text-sm">Belum ada user</p>
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($users->hasPages())
        <div class="px-5 py-4 border-t border-gray-100">{{ $users->links() }}</div>
        @endif
    </div>
    </form>

</div>

@push('scripts')
<script>
function changePerPage(val) {
    const url = new URL(window.location);
    url.searchParams.set('per_page', val);
    url.searchParams.delete('page');
    window.location = url;
}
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
    const labels = { enable: 'Aktifkan', disable: 'Nonaktifkan', delete: 'Hapus' };
    confirmDialog(labels[action] + ' user yang dipilih?', function() {
        bulkActionInput.value = action;
        bulkForm.submit();
    });
});

document.querySelectorAll('.x-impersonate').forEach(btn => {
    btn.addEventListener('click', function () {
        const url = this.dataset.url;
        confirmDialog(this.dataset.message || 'Masuk sebagai user ini?', function() {
            const form = document.getElementById('x-impersonate-form');
            form.action = url;
            form.submit();
        });
    });
});
</script>
@endpush
@endsection
