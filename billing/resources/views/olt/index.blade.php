@extends('layouts.app')
@section('title', 'OLT ZTE')
@section('breadcrumb')
<span class="text-gray-400"><i class="fas fa-network-wired mr-1"></i> OLT ZTE</span>
@endsection

@section('content')
<div class="space-y-5">

    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Perangkat OLT</h1>
            <p class="text-gray-500 text-sm mt-1">Kelola perangkat OLT ZTE untuk jaringan fiber optik</p>
        </div>
        <a href="{{ route('olt.create') }}" class="inline-flex items-center gap-2 px-4 py-2.5 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700 transition-colors">
            <i class="fas fa-plus"></i> Tambah OLT
        </a>
    </div>

    @if(session('success'))
    <div class="bg-green-50 border border-green-200 text-green-700 px-4 py-3 rounded-xl text-sm">{{ session('success') }}</div>
    @endif
    @if(session('error'))
    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-sm">{{ session('error') }}</div>
    @endif

    {{-- Filter --}}
    <form method="GET" action="{{ route('olt.index') }}" class="flex flex-wrap gap-3 items-end">
        <div class="flex-1 min-w-[180px]">
            <label class="block text-xs font-medium text-gray-500 mb-1">Cari</label>
            <input type="text" name="search" value="{{ request('search') }}" placeholder="Nama, host, brand, model..."
                   class="w-full px-3 py-2 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-300 bg-white">
        </div>
        <div>
            <label class="block text-xs font-medium text-gray-500 mb-1">Tipe</label>
            <select name="device_type" class="px-3 py-2 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-300 bg-white">
                <option value="">Semua Tipe</option>
                <option value="gpon"    @selected(request('device_type') === 'gpon')>GPON</option>
                <option value="lainnya" @selected(request('device_type') === 'lainnya')>EPON</option>
            </select>
        </div>
        <div>
            <label class="block text-xs font-medium text-gray-500 mb-1">Status</label>
            <select name="status" class="px-3 py-2 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-300 bg-white">
                <option value="">Semua Status</option>
                <option value="active"   @selected(request('status') === 'active')>Aktif</option>
                <option value="inactive" @selected(request('status') === 'inactive')>Nonaktif</option>
            </select>
        </div>
        <div>
            <label class="block text-xs font-medium text-gray-500 mb-1">Pemilik</label>
            <select name="owner" class="px-3 py-2 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-300 bg-white">
                <option value="">Semua</option>
                <option value="isp"      @selected(request('owner') === 'isp')>ISP</option>
                <option value="reseller" @selected(request('owner') === 'reseller')>Reseller</option>
            </select>
        </div>
        <div>
            <label class="block text-xs font-medium text-gray-500 mb-1">Tampilkan</label>
            <select name="per_page" class="px-3 py-2 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-300 bg-white">
                @foreach([10, 20, 30, 50] as $opt)
                    <option value="{{ $opt }}" @selected($perPage === $opt)>{{ $opt }} data</option>
                @endforeach
            </select>
        </div>
        <button type="submit"
                class="px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700 transition-colors">
            <i class="fas fa-filter mr-1"></i> Filter
        </button>
        @if(request()->hasAny(['search','device_type','status','owner']))
        <a href="{{ route('olt.index') }}"
           class="px-4 py-2 bg-gray-100 text-gray-600 text-sm font-medium rounded-xl hover:bg-gray-200 transition-colors">
            <i class="fas fa-xmark mr-1"></i> Reset
        </a>
        @endif
    </form>

    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
        <div class="px-5 py-3 border-b border-gray-100 flex items-center justify-between">
            <span class="font-semibold text-gray-700 text-sm">Daftar Perangkat OLT</span>
            <span class="text-xs text-gray-400">{{ $devices->total() }} perangkat</span>
        </div>
        <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 text-gray-500 text-xs uppercase tracking-wide">
                <tr>
                    <th class="px-4 py-3 text-left">Nama</th>
                    <th class="px-4 py-3 text-left">Brand / Model</th>
                    <th class="px-4 py-3 text-left">Host</th>
                    <th class="px-4 py-3 text-left">Tipe</th>
                    <th class="px-4 py-3 text-center">Status</th>
                    <th class="px-4 py-3 text-center">Aksi</th>
                </tr>
            </thead>
            <tbody>
                @forelse($devices as $device)
                <tr class="border-t border-gray-100 hover:bg-gray-50 transition-colors">
                    <td class="px-4 py-3">
                        <div class="flex items-center gap-2">
                            <div class="w-8 h-8 {{ $device->reseller_id ? 'bg-purple-100' : 'bg-indigo-100' }} rounded-lg flex items-center justify-center flex-shrink-0">
                                <i class="fas fa-network-wired {{ $device->reseller_id ? 'text-purple-600' : 'text-indigo-600' }} text-xs"></i>
                            </div>
                            <div class="min-w-0 flex items-center gap-2 flex-wrap">
                                <span class="font-medium text-gray-800">{{ $device->name }}</span>
                                @if($device->reseller_id)
                                <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-full text-[10px] font-semibold bg-purple-100 text-purple-700 max-w-[180px]"
                                      title="Perangkat ini milik reseller — bukan admin/ISP utama.">
                                    <i class="fas fa-handshake text-[9px] shrink-0"></i>
                                    <span class="truncate">Reseller: {{ $device->reseller?->name ?? '?' }}</span>
                                </span>
                                @else
                                <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-full text-[10px] font-semibold bg-blue-50 text-blue-700"
                                      title="Perangkat milik admin/ISP utama.">
                                    <i class="fas fa-shield-halved text-[9px]"></i>
                                    ISP
                                </span>
                                @endif
                            </div>
                        </div>
                    </td>
                    <td class="px-4 py-3 text-gray-600">{{ $device->brand }} {{ $device->model }}</td>
                    <td class="px-4 py-3 font-mono text-gray-700">{{ $device->host }}</td>
                    <td class="px-4 py-3">
                        @if($device->device_type === 'lainnya')
                        <span class="px-2 py-0.5 rounded-full text-xs font-medium bg-gray-100 text-gray-600">EPON</span>
                        @else
                        <span class="px-2 py-0.5 rounded-full text-xs font-medium bg-indigo-50 text-indigo-600">GPON</span>
                        @endif
                    </td>
                    <td class="px-4 py-3 text-center">
                        @if($device->is_active)
                        <span class="badge-active">Aktif</span>
                        @else
                        <span class="badge-suspended">Nonaktif</span>
                        @endif
                    </td>
                    <td class="px-4 py-3">
                        <div class="flex items-center justify-center gap-1.5">
                            <a href="{{ route('olt.show', $device) }}"
                               class="px-2.5 py-1 bg-indigo-50 text-indigo-700 text-xs font-medium rounded-lg hover:bg-indigo-100 transition-colors">
                                <i class="fas fa-eye mr-1"></i> Monitor
                            </a>
                            <a href="{{ route('olt.edit', $device) }}"
                               class="px-2.5 py-1 bg-gray-50 text-gray-700 text-xs font-medium rounded-lg hover:bg-gray-100 transition-colors">
                                <i class="fas fa-edit"></i>
                            </a>
                            <button type="button"
                                    onclick="testKoneksi({{ $device->id }}, '{{ addslashes($device->name) }}', '{{ $device->host }}')"
                                    class="px-2.5 py-1 bg-green-50 text-green-700 text-xs font-medium rounded-lg hover:bg-green-100 transition-colors"
                                    title="Test Koneksi">
                                <i class="fas fa-plug"></i>
                            </button>
                            <form method="POST" action="{{ route('olt.destroy', $device) }}"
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
                    <td colspan="6" class="px-4 py-12 text-center text-gray-400">
                        <i class="fas fa-network-wired text-4xl mb-3 block"></i>
                        Belum ada perangkat OLT yang sesuai filter.
                        <a href="{{ route('olt.create') }}" class="ml-2 text-blue-600 hover:underline">Tambah OLT</a>
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
        </div>
        @if($devices->hasPages())
        <div class="px-5 py-3 border-t border-gray-100">
            {{ $devices->links() }}
        </div>
        @endif
    </div>

</div>

{{-- Modal Test Koneksi --}}
<div id="olt-test-modal" class="hidden fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/50">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-sm">
        <div class="flex items-center gap-3 px-6 py-4 border-b border-gray-100">
            <div id="olt-modal-icon" class="w-9 h-9 rounded-full bg-blue-100 flex items-center justify-center flex-shrink-0">
                <i class="fas fa-plug text-blue-600 text-sm"></i>
            </div>
            <div>
                <h3 class="font-semibold text-gray-800 text-sm">Test Koneksi OLT</h3>
                <p id="olt-modal-device" class="text-xs text-gray-500 mt-0.5"></p>
            </div>
        </div>
        <div class="px-6 py-5 text-center">
            <div id="olt-modal-loading" class="hidden flex-col items-center gap-3">
                <svg class="animate-spin h-8 w-8 text-blue-500 mx-auto" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                </svg>
                <p class="text-sm text-gray-500">Menguji koneksi ke <span id="olt-modal-host" class="font-mono font-medium"></span>…</p>
            </div>
            <div id="olt-modal-result" class="hidden flex-col items-center gap-3">
                <div id="olt-result-icon" class="w-12 h-12 rounded-full flex items-center justify-center mx-auto"></div>
                <p id="olt-result-msg" class="text-sm font-medium"></p>
            </div>
        </div>
        <div class="flex justify-end px-6 py-4 border-t border-gray-100">
            <button type="button" onclick="closeOltModal()"
                    class="px-4 py-2 text-sm text-gray-600 border border-gray-200 rounded-lg hover:bg-gray-50">
                Tutup
            </button>
        </div>
    </div>
</div>

@push('scripts')
<script>
function testKoneksi(id, name, host) {
    const modal   = document.getElementById('olt-test-modal');
    const loading = document.getElementById('olt-modal-loading');
    const result  = document.getElementById('olt-modal-result');

    document.getElementById('olt-modal-device').textContent = name;
    document.getElementById('olt-modal-host').textContent   = host;
    document.getElementById('olt-modal-icon').className     = 'w-9 h-9 rounded-full bg-blue-100 flex items-center justify-center flex-shrink-0';
    document.getElementById('olt-modal-icon').innerHTML     = '<i class="fas fa-plug text-blue-600 text-sm"></i>';

    loading.classList.remove('hidden'); loading.classList.add('flex');
    result.classList.add('hidden');     result.classList.remove('flex');
    modal.classList.remove('hidden');

    fetch(`/olt/${id}/test`, {
        method: 'POST',
        headers: {
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
            'Accept':       'application/json',
        },
    })
    .then(r => r.json())
    .then(data => {
        loading.classList.add('hidden');    loading.classList.remove('flex');
        result.classList.remove('hidden');  result.classList.add('flex');

        const iconEl = document.getElementById('olt-result-icon');
        const msgEl  = document.getElementById('olt-result-msg');
        const hdrIcon = document.getElementById('olt-modal-icon');

        if (data.success) {
            iconEl.className  = 'w-12 h-12 rounded-full flex items-center justify-center mx-auto bg-green-100';
            iconEl.innerHTML  = '<i class="fas fa-check-circle text-green-600 text-2xl"></i>';
            msgEl.className   = 'text-sm font-medium text-green-700';
            msgEl.textContent = data.message || 'Koneksi berhasil!';
            hdrIcon.className = 'w-9 h-9 rounded-full bg-green-100 flex items-center justify-center flex-shrink-0';
            hdrIcon.innerHTML = '<i class="fas fa-plug text-green-600 text-sm"></i>';
        } else {
            iconEl.className  = 'w-12 h-12 rounded-full flex items-center justify-center mx-auto bg-red-100';
            iconEl.innerHTML  = '<i class="fas fa-times-circle text-red-500 text-2xl"></i>';
            msgEl.className   = 'text-sm font-medium text-red-600';
            msgEl.textContent = data.message || 'Koneksi gagal!';
            hdrIcon.className = 'w-9 h-9 rounded-full bg-red-100 flex items-center justify-center flex-shrink-0';
            hdrIcon.innerHTML = '<i class="fas fa-plug text-red-500 text-sm"></i>';
        }
    })
    .catch(() => {
        loading.classList.add('hidden');    loading.classList.remove('flex');
        result.classList.remove('hidden');  result.classList.add('flex');
        document.getElementById('olt-result-icon').className  = 'w-12 h-12 rounded-full flex items-center justify-center mx-auto bg-red-100';
        document.getElementById('olt-result-icon').innerHTML  = '<i class="fas fa-times-circle text-red-500 text-2xl"></i>';
        document.getElementById('olt-result-msg').className   = 'text-sm font-medium text-red-600';
        document.getElementById('olt-result-msg').textContent = 'Gagal menghubungi server.';
    });
}

function closeOltModal() {
    document.getElementById('olt-test-modal').classList.add('hidden');
}
document.addEventListener('keydown', e => { if (e.key === 'Escape') closeOltModal(); });
</script>
@endpush

@endsection
