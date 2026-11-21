@extends('layouts.app')
@section('title', 'Mikrotik')
@section('breadcrumb')
<span class="text-gray-400"><i class="fas fa-server mr-1"></i> Mikrotik</span>
@endsection

@section('content')
<div class="space-y-5">

    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Perangkat Mikrotik</h1>
            <p class="text-gray-500 text-sm mt-1">Kelola router Mikrotik yang terhubung</p>
        </div>
        <a href="{{ route('mikrotik.create') }}" class="inline-flex items-center gap-2 px-4 py-2.5 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700 transition-colors">
            <i class="fas fa-plus"></i> Tambah Perangkat
        </a>
    </div>

    @if(session('success'))
    <div class="bg-green-50 border border-green-200 text-green-700 px-4 py-3 rounded-xl text-sm">{{ session('success') }}</div>
    @endif
    @if(session('error'))
    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-sm">{{ session('error') }}</div>
    @endif

    {{-- Filter --}}
    <form method="GET" class="flex flex-wrap gap-2 items-center">
        <input type="text" name="q" value="{{ request('q') }}"
               placeholder="Cari nama / host / username…"
               class="flex-1 min-w-[200px] px-3 py-2 text-sm border border-gray-300 rounded-xl focus:outline-none focus:ring-2 focus:ring-blue-400">
        <select name="status"
                class="px-3 py-2 text-sm border border-gray-300 rounded-xl focus:outline-none focus:ring-2 focus:ring-blue-400 bg-white">
            <option value="">— Semua Status —</option>
            <option value="active"   @selected(request('status')==='active')>Aktif</option>
            <option value="inactive" @selected(request('status')==='inactive')>Nonaktif</option>
        </select>
        <select name="tipe"
                class="px-3 py-2 text-sm border border-gray-300 rounded-xl focus:outline-none focus:ring-2 focus:ring-blue-400 bg-white">
            <option value="">— Semua Tipe —</option>
            <option value="admin"    @selected(request('tipe')==='admin')>Admin</option>
            <option value="reseller" @selected(request('tipe')==='reseller')>Reseller</option>
        </select>
        <button type="submit"
                class="inline-flex items-center gap-1.5 px-4 py-2 text-sm font-semibold text-white bg-blue-600 hover:bg-blue-700 rounded-xl transition-colors">
            <i class="fas fa-filter"></i> Filter
        </button>
        @if(request()->hasAny(['q','status','tipe']))
        <a href="{{ route('mikrotik.index') }}"
           class="inline-flex items-center gap-1.5 px-4 py-2 text-sm font-semibold text-gray-600 bg-gray-100 hover:bg-gray-200 rounded-xl transition-colors">
            <i class="fas fa-times"></i> Reset
        </a>
        @endif
        <span class="text-xs text-gray-400 ml-auto">{{ $devices->total() }} perangkat</span>
    </form>

    <form id="bulk-form" method="POST" action="{{ route('mikrotik.bulk-action') }}">
    @csrf
    <input type="hidden" name="action" id="bulk-action-input">
    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
        <div class="flex items-center justify-between px-4 py-3 border-b border-gray-100 gap-3 flex-wrap">
            <div class="flex items-center gap-3">
                <h2 class="font-semibold text-gray-700 flex items-center gap-2">
                    <i class="fas fa-server text-blue-500"></i> Daftar Perangkat
                </h2>
                <div id="bulk-actions" class="hidden items-center gap-2">
                    <span class="text-xs text-gray-500 font-medium"><span id="selected-count">0</span> dipilih</span>
                    <select id="bulk-action-select" class="px-2.5 py-1.5 border border-gray-200 rounded-lg text-xs focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                        <option value="">Pilih Aksi</option>
                        <option value="enable">Aktifkan</option>
                        <option value="disable">Nonaktifkan</option>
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
                    <option value="{{ $n }}" {{ (int) request('per_page', 10) === $n ? 'selected' : '' }}>{{ $n }}</option>
                    @endforeach
                </select>
            </div>
        </div>
        <table class="w-full text-sm">
            <thead class="bg-gray-50 text-gray-500 text-xs uppercase tracking-wide">
                <tr>
                    <th class="px-4 py-3 w-10"><input type="checkbox" id="check-all" class="w-4 h-4 text-blue-600 rounded border-gray-300"></th>
                    <th class="px-4 py-3 text-left">Nama</th>
                    <th class="px-4 py-3 text-left">Host : Port</th>
                    <th class="px-4 py-3 text-left">Username</th>
                    <th class="px-4 py-3 text-left">Reseller</th>
                    <th class="px-4 py-3 text-left">Keterangan</th>
                    <th class="px-4 py-3 text-center">Status</th>
                    <th class="px-4 py-3 text-center">Aksi</th>
                </tr>
            </thead>
            <tbody>
                @forelse($devices as $device)
                <tr class="border-t border-gray-100 hover:bg-gray-50 transition-colors">
                    <td class="px-4 py-3"><input type="checkbox" name="ids[]" value="{{ $device->id }}" class="row-check w-4 h-4 text-blue-600 rounded border-gray-300"></td>
                    <td class="px-4 py-3">
                        <div class="flex items-center gap-2">
                            <div class="w-8 h-8 bg-blue-100 rounded-lg flex items-center justify-center flex-shrink-0">
                                <i class="fas fa-server text-blue-600 text-xs"></i>
                            </div>
                            <span class="font-medium text-gray-800">{{ $device->name }}</span>
                        </div>
                    </td>
                    <td class="px-4 py-3 font-mono text-gray-700">{{ $device->host }}:{{ $device->port }}</td>
                    <td class="px-4 py-3 text-gray-600">{{ $device->username }}</td>
                    <td class="px-4 py-3 text-gray-500">{{ $device->reseller->name ?? '— Umum —' }}</td>
                    <td class="px-4 py-3 text-gray-400 text-xs">{{ Str::limit($device->description, 40) ?: '—' }}</td>
                    <td class="px-4 py-3 text-center">
                        @if($device->is_active)
                        <span class="badge-active">Aktif</span>
                        @else
                        <span class="badge-suspended">Nonaktif</span>
                        @endif
                    </td>
                    <td class="px-4 py-3">
                        <div class="flex items-center justify-center gap-1.5">
                            <a href="{{ route('mikrotik.show', $device) }}"
                               class="px-2.5 py-1 bg-blue-50 text-blue-700 text-xs font-medium rounded-lg hover:bg-blue-100 transition-colors">
                                <i class="fas fa-eye mr-1"></i> Monitor
                            </a>
                            <a href="{{ route('mikrotik.edit', $device) }}"
                               class="px-2.5 py-1 bg-gray-50 text-gray-700 text-xs font-medium rounded-lg hover:bg-gray-100 transition-colors">
                                <i class="fas fa-edit"></i>
                            </a>
                            <form method="POST" action="{{ route('mikrotik.test', $device) }}">
                                @csrf
                                <button type="submit"
                                        class="px-2.5 py-1 bg-green-50 text-green-700 text-xs font-medium rounded-lg hover:bg-green-100 transition-colors"
                                        title="Test Koneksi">
                                    <i class="fas fa-plug"></i>
                                </button>
                            </form>
                            <form method="POST" action="{{ route('mikrotik.destroy', $device) }}"
                                  onsubmit="return confirm('Hapus perangkat {{ $device->name }}?')">
                                @csrf @method('DELETE')
                                <button type="submit"
                                        class="px-2.5 py-1 bg-red-50 text-red-700 text-xs font-medium rounded-lg hover:bg-red-100 transition-colors"
                                        title="Hapus">
                                    <i class="fas fa-trash"></i>
                                </button>
                            </form>
                        </div>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="8" class="px-4 py-12 text-center text-gray-400">
                        <i class="fas fa-server text-4xl mb-3 block"></i>
                        Belum ada perangkat Mikrotik.
                        <a href="{{ route('mikrotik.create') }}" class="ml-2 text-blue-600 hover:underline">Tambah Perangkat</a>
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
        @if($devices->hasPages())
        <div class="px-4 py-3 border-t border-gray-100">
            {{ $devices->links() }}
        </div>
        @endif
    </div>
    </form>

</div>

@push('scripts')
<script>
function changePerPage(val) {
    const url = new URL(window.location);
    url.searchParams.set('per_page', val);
    url.searchParams.set('page', 1);
    window.location = url;
}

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
    rowChecks.forEach(c => c.checked = this.checked);
    updateBulkBar();
});
rowChecks.forEach(c => c.addEventListener('change', function () {
    checkAll.checked = [...rowChecks].every(c => c.checked);
    updateBulkBar();
}));
document.getElementById('bulk-apply-btn').addEventListener('click', function () {
    const action = bulkSelect.value;
    if (!action) { alert('Pilih aksi terlebih dahulu.'); return; }
    const labels = { enable: 'Aktifkan', disable: 'Nonaktifkan', delete: 'Hapus' };
    confirmDialog(labels[action] + ' perangkat yang dipilih?', function () {
        bulkInput.value = action;
        bulkForm.submit();
    });
});
</script>
@endpush
@endsection
