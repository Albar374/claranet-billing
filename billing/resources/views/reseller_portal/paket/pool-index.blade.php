@extends('layouts.reseller-portal')
@section('title', 'IP Pool')
@section('header', 'IP Pool')
@section('content')
<div class="space-y-4">
    @if(session('success'))<div class="px-4 py-2.5 bg-green-50 border border-green-200 text-green-700 text-sm rounded-xl">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="px-4 py-2.5 bg-red-50 border border-red-200 text-red-700 text-sm rounded-xl">{{ session('error') }}</div>@endif

    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-xl font-bold text-gray-800">IP Pool</h1>
            <p class="text-xs text-gray-500 mt-1">Range IP untuk PPPoE / Static pelanggan Anda.</p>
        </div>
        <div class="flex gap-2">
            <form method="POST" action="{{ route('reseller.paket.pool.sync') }}" onsubmit="return confirm('Sinkronkan semua IP Pool ke MikroTik Anda?')">@csrf
                <button class="inline-flex items-center gap-2 px-4 py-2 bg-purple-600 text-white text-sm font-medium rounded-xl hover:bg-purple-700"><i class="fas fa-arrows-rotate"></i> Sync ke MikroTik</button>
            </form>
            <button type="button" onclick="openAddPool()" class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700"><i class="fas fa-plus"></i> Tambah</button>
        </div>
    </div>

    <div class="px-4 py-2.5 bg-blue-50 border border-blue-200 rounded-xl text-xs text-blue-800 flex items-start gap-2">
        <i class="fas fa-info-circle mt-0.5"></i>
        <span>Tambah/edit/hapus pool akan dikirim sebagai <b>permintaan</b> ke admin. Data baru tersimpan setelah admin menyetujui.</span>
    </div>

    @if(!empty($pendingNew) && count($pendingNew) > 0)
    <div class="bg-amber-50 border border-amber-200 rounded-xl p-3 space-y-1.5">
        <p class="text-xs font-semibold text-amber-700"><i class="fas fa-clock mr-1"></i>{{ count($pendingNew) }} permintaan tambah pool menunggu approval admin:</p>
        @foreach($pendingNew as $pn)
        <p class="text-xs text-amber-700 pl-4">• <b>{{ $pn->new_data['name'] ?? '—' }}</b> — {{ $pn->new_data['ranges'] ?? '—' }} <span class="text-amber-500">({{ $pn->created_at->diffForHumans() }})</span></p>
        @endforeach
    </div>
    @endif

    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
        <div class="overflow-x-auto"><table class="w-full text-sm">
            <thead class="bg-gray-50 text-gray-500 text-xs uppercase"><tr>
                <th class="px-4 py-2 text-left">Nama</th><th class="px-4 py-2 text-left">Ranges</th>
                <th class="px-4 py-2 text-left">Komentar</th>
                <th class="px-4 py-2 text-center">Aksi</th>
            </tr></thead>
            <tbody class="divide-y divide-gray-100">
                @forelse($pools as $p)
                @php
                    $isIsolir   = is_null($p->reseller_id) && \App\Services\IsolirSyncService::isIsolirName((string) $p->name);
                    $isOfficial = is_null($p->reseller_id) && !$isIsolir;
                    $isSystem   = $isIsolir || $isOfficial;
                    $pend       = $isSystem ? null : ($pendingMap[$p->id] ?? null);
                @endphp
                <tr class="hover:bg-gray-50 {{ $pend ? 'bg-amber-50/40' : '' }} {{ $isIsolir ? 'bg-rose-50/40' : '' }} {{ $isOfficial ? 'bg-emerald-50/30' : '' }}">
                    <td class="px-4 py-2 font-mono font-medium">
                        {{ $p->name }}
                        @if($isIsolir)<span class="ml-1.5 px-1.5 py-0.5 text-[9px] rounded-full bg-rose-100 text-rose-700 font-bold uppercase normal-case"><i class="fas fa-lock"></i> Sistem</span>@endif
                        @if($isOfficial)<span class="ml-1.5 px-1.5 py-0.5 text-[9px] rounded-full bg-emerald-100 text-emerald-700 font-bold uppercase normal-case"><i class="fas fa-certificate"></i> Official</span>@endif
                        @if($isIsolir)<div class="text-[10px] text-rose-600 mt-0.5 normal-case italic">Pool sistem dari admin — auto-sync ke MikroTik Anda untuk skema isolir pelanggan.</div>@endif
                        @if($isOfficial)<div class="text-[10px] text-emerald-700 mt-0.5 normal-case italic">Pool dari Paket Official admin — auto-sync ke MikroTik Anda.</div>@endif
                        @if($pend)<div class="mt-1"><span class="px-1.5 py-0.5 text-[9px] rounded-full bg-amber-100 text-amber-700 font-semibold normal-case"><i class="fas fa-clock"></i> Pending {{ ucfirst($pend['action']) }}</span></div>@endif
                    </td>
                    <td class="px-4 py-2 font-mono text-xs">{{ $p->ranges }}</td>
                    <td class="px-4 py-2 text-xs text-gray-500">{{ $p->comment ?? '—' }}</td>
                    <td class="px-4 py-2 text-center">
                        @if($isIsolir)
                        <span class="inline-flex items-center gap-1 text-[10px] text-rose-600 italic"><i class="fas fa-lock"></i> read-only</span>
                        @elseif($isOfficial)
                        <span class="inline-flex items-center gap-1 text-[10px] text-emerald-700 italic"><i class="fas fa-lock"></i> read-only</span>
                        @elseif($pend)
                        <span class="text-[10px] text-amber-600 italic">menunggu admin</span>
                        @else
                        <button type="button" onclick="openEditPool({{ $p->id }})" class="px-2 py-1 text-xs bg-amber-50 text-amber-700 rounded"><i class="fas fa-edit"></i></button>
                        <form method="POST" action="{{ route('reseller.paket.pool.destroy', $p) }}" class="inline" onsubmit="return confirm('Ajukan hapus pool {{ $p->name }} ke admin?')">@csrf @method('DELETE')<button class="px-2 py-1 text-xs bg-red-50 text-red-600 rounded"><i class="fas fa-trash"></i></button></form>
                        @endif
                    </td>
                </tr>
                @empty
                <tr><td colspan="4" class="px-4 py-10 text-center text-gray-400 text-sm">Belum ada IP Pool.</td></tr>
                @endforelse
            </tbody>
        </table></div>
    </div>
</div>

{{-- ═══ MODAL TAMBAH/EDIT POOL ═══ --}}
<div id="modal-pool" class="hidden fixed inset-0 flex items-center justify-center p-4" style="z-index:9999;background:rgba(0,0,0,0.5)">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-md">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100">
            <h3 id="pool-form-title" class="font-bold text-gray-800"><i class="fas fa-network-wired mr-2 text-purple-600"></i>Tambah IP Pool</h3>
            <button onclick="closePool()" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
        </div>
        <form id="pool-form" method="POST" action="{{ route('reseller.paket.pool.store') }}" class="p-6 space-y-4">
            @csrf
            <span id="pool-method"></span>
            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Nama Pool <span class="text-red-500">*</span></label>
                <input type="text" name="name" id="fp_name" required
                       class="w-full px-3 py-2.5 border border-gray-300 rounded-xl text-sm font-mono focus:outline-none focus:ring-2 focus:ring-purple-500"
                       placeholder="Contoh: pool-pppoe">
                <p class="text-xs text-gray-400 mt-1">Nama ini dipakai di kolom Remote Pool pada Profile PPPoE.</p>
            </div>
            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Ranges <span class="text-red-500">*</span></label>
                <input type="text" name="ranges" id="fp_ranges" required
                       class="w-full px-3 py-2.5 border border-gray-300 rounded-xl text-sm font-mono focus:outline-none focus:ring-2 focus:ring-purple-500"
                       placeholder="Contoh: 192.168.100.2-192.168.100.254">
                <p class="text-xs text-gray-400 mt-1">Format: <span class="font-mono">x.x.x.x-x.x.x.x</span> atau <span class="font-mono">x.x.x.x/24</span></p>
            </div>
            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Komentar</label>
                <input type="text" name="comment" id="fp_comment"
                       class="w-full px-3 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-purple-500"
                       placeholder="Keterangan opsional">
            </div>
            <p class="text-xs text-gray-400 flex items-center gap-1.5">
                <i class="fas fa-info-circle text-purple-400"></i>
                Setelah disetujui admin, pool akan otomatis disinkron ke <b>semua MikroTik aktif</b> milik Anda.
            </p>
            <div class="flex justify-end gap-2 pt-1">
                <button type="button" onclick="closePool()" class="px-4 py-2 text-sm text-gray-600 border border-gray-200 rounded-xl hover:bg-gray-50">Batal</button>
                <button type="submit" class="px-5 py-2 text-sm rounded-xl font-semibold text-white bg-purple-600 hover:opacity-90">
                    <i class="fas fa-save mr-1"></i><span id="pool-submit-label">Simpan Pool</span>
                </button>
            </div>
        </form>
    </div>
</div>

@push('scripts')
<script>
const POOLS = @json($pools->keyBy('id'));
const POOL_ROUTES = {
    store: '{{ route('reseller.paket.pool.store') }}',
    @foreach($pools as $p){{ $p->id }}: '{{ route('reseller.paket.pool.update', $p) }}',@endforeach
};
function openAddPool() {
    document.getElementById('pool-form-title').innerHTML = '<i class="fas fa-network-wired mr-2 text-purple-600"></i>Tambah IP Pool';
    document.getElementById('pool-submit-label').textContent = 'Simpan Pool';
    document.getElementById('pool-form').action = POOL_ROUTES.store;
    document.getElementById('pool-method').innerHTML = '';
    document.getElementById('fp_name').value     = '';
    document.getElementById('fp_ranges').value   = '';
    document.getElementById('fp_comment').value  = '';
    document.getElementById('modal-pool').classList.remove('hidden');
}
function openEditPool(id) {
    const p = POOLS[id]; if (!p) return;
    document.getElementById('pool-form-title').innerHTML = '<i class="fas fa-edit mr-2 text-purple-600"></i>Edit IP Pool';
    document.getElementById('pool-submit-label').textContent = 'Simpan Perubahan';
    document.getElementById('pool-form').action = POOL_ROUTES[id];
    document.getElementById('pool-method').innerHTML = '<input type="hidden" name="_method" value="PUT">';
    document.getElementById('fp_name').value     = p.name || '';
    document.getElementById('fp_ranges').value   = p.ranges || '';
    document.getElementById('fp_comment').value  = p.comment || '';
    document.getElementById('modal-pool').classList.remove('hidden');
}
function closePool() { document.getElementById('modal-pool').classList.add('hidden'); }
</script>
@endpush
@endsection
