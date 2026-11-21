@extends('layouts.app')
@section('title', 'RADIUS — Paket')
@section('breadcrumb')
<span class="text-gray-600">RADIUS</span>
<span class="mx-2 text-gray-300">/</span>
<span class="text-gray-600">Paket</span>
@endsection

@section('content')
<div class="space-y-5">

    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Paket Internet</h1>
            <p class="text-gray-500 text-sm mt-1">Buat paket internet dan pilih langsung profile dari server RADIUS.</p>
        </div>
        <button onclick="openPkg()" class="inline-flex items-center gap-2 px-4 py-2.5 bg-blue-600 text-white text-sm font-semibold rounded-xl hover:bg-blue-700">
            <i class="fas fa-plus"></i> Tambah Paket
        </button>
    </div>

    @include('radius._nav')

    {{-- Toolbar: search + per halaman --}}
    <form method="GET" class="bg-white rounded-xl shadow-sm border border-gray-100 p-3 flex flex-wrap items-center gap-2">
        <div class="relative flex-1 min-w-[180px] max-w-xs">
            <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-xs"></i>
            <input type="text" name="search" value="{{ $search }}" placeholder="Cari nama / tipe / profile…"
                   class="w-full pl-8 pr-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
        </div>
        <select name="per_page" onchange="this.form.submit()" class="border border-gray-200 rounded-lg text-sm px-2 py-2 bg-white focus:outline-none focus:ring-2 focus:ring-blue-500">
            @foreach([10,25,50,100] as $n)<option value="{{ $n }}" {{ $perPage==$n ? 'selected' : '' }}>{{ $n }} / hal</option>@endforeach
        </select>
        <button class="px-3 py-2 bg-blue-600 text-white rounded-lg text-sm hover:bg-blue-700"><i class="fas fa-search"></i></button>
        @if($search !== '')
        <a href="{{ route('radius.packages.index') }}" class="text-xs text-gray-500 hover:text-gray-700">Reset</a>
        @endif
    </form>

    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-gray-500 text-xs uppercase">
                    <tr>
                        <th class="text-left px-4 py-3 font-semibold">Nama Paket</th>
                        <th class="text-left px-4 py-3 font-semibold">Tipe</th>
                        <th class="text-left px-4 py-3 font-semibold">Harga</th>
                        <th class="text-left px-4 py-3 font-semibold">Siklus</th>
                        <th class="text-left px-4 py-3 font-semibold">Profile RADIUS</th>
                        <th class="text-left px-4 py-3 font-semibold">Regional</th>
                        <th class="text-left px-4 py-3 font-semibold">Status</th>
                        <th class="text-right px-4 py-3 font-semibold">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($packages as $p)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-3 font-semibold text-gray-800">
                            {{ $p->name }}
                            @if($p->is_official)<span class="ml-1 inline-flex items-center px-1.5 py-0.5 rounded bg-indigo-50 text-indigo-600 text-[10px] font-medium">Official</span>@endif
                        </td>
                        <td class="px-4 py-3"><span class="inline-flex items-center px-2 py-0.5 rounded-full bg-gray-100 text-gray-600 text-xs uppercase">{{ $p->type }}</span></td>
                        <td class="px-4 py-3 text-gray-700">Rp {{ number_format((float) $p->price, 0, ',', '.') }}</td>
                        <td class="px-4 py-3 text-gray-500">{{ $p->billing_cycle }} bln</td>
                        <td class="px-4 py-3">
                            @if($p->mikrotik_profile)
                            <span class="font-mono text-xs inline-flex items-center gap-1 text-blue-600"><i class="fas fa-sliders text-[10px]"></i>{{ $p->mikrotik_profile }}</span>
                            @else
                            <span class="text-xs text-gray-300 italic">—</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-gray-500">{{ $p->regional->name ?? ($p->is_official ? 'Semua' : '—') }}</td>
                        <td class="px-4 py-3">
                            @if($p->is_active)
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full bg-green-50 text-green-600 text-xs">Aktif</span>
                            @else
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full bg-gray-100 text-gray-500 text-xs">Nonaktif</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-right whitespace-nowrap">
                            <button type="button" class="text-gray-400 hover:text-blue-600 px-2" onclick='openPkg(@json($p))' title="Edit"><i class="fas fa-edit"></i></button>
                            <button type="button" class="text-red-500 hover:text-red-700 px-2" onclick="delPkg({{ $p->id }}, @json($p->name))" title="Hapus"><i class="fas fa-trash"></i></button>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="8" class="px-4 py-10 text-center text-gray-400">{{ $search !== '' ? 'Tidak ada hasil.' : 'Belum ada paket.' }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($packages->hasPages())
        <div class="px-4 py-3 border-t border-gray-100">{{ $packages->links() }}</div>
        @endif
    </div>
</div>

{{-- Modal Tambah/Edit Paket --}}
<div id="pkg-modal" class="fixed inset-0 bg-black/40 z-50 hidden items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-xl w-full max-w-lg max-h-[90vh] overflow-y-auto">
        <form method="POST" action="{{ route('radius.packages.save') }}">
            @csrf
            <input type="hidden" name="id" id="pkg_id">
            <div class="px-6 py-4 border-b border-gray-100 flex items-center justify-between">
                <h3 class="font-bold text-gray-800" id="pkg-modal-title">Tambah Paket</h3>
                <button type="button" onclick="closePkg()" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
            </div>
            <div class="p-6 space-y-4">
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1.5">Nama Paket <span class="text-red-500">*</span></label>
                    <input type="text" name="name" id="pkg_name" required placeholder="mis. Home 20 Mbps"
                           class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>

                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">Tipe <span class="text-red-500">*</span></label>
                        <select name="type" id="pkg_type" class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                            <option value="pppoe">PPPoE</option>
                            <option value="static">Static</option>
                            <option value="hotspot">Hotspot</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">Harga (Rp) <span class="text-red-500">*</span></label>
                        <input type="number" name="price" id="pkg_price" required min="0" step="1" placeholder="150000"
                               class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                </div>

                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1.5">Profile RADIUS <span class="text-red-500">*</span></label>
                    <input list="radiusGroups" name="mikrotik_profile" id="pkg_profile" required placeholder="Pilih / ketik nama group RADIUS"
                           class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                    <datalist id="radiusGroups">
                        @foreach($groups as $g)<option value="{{ $g }}">@endforeach
                    </datalist>
                    @if($error)
                    <p class="text-xs text-amber-600 mt-1"><i class="fas fa-plug-circle-exclamation mr-0.5"></i> Server RADIUS tak terbaca — Anda masih bisa mengetik nama profile manual.</p>
                    @elseif(count($groups) === 0)
                    <p class="text-xs text-gray-400 mt-1">Belum ada profile di RADIUS. Buat dulu di tab <a href="{{ route('radius.profiles.index') }}" class="text-blue-600 hover:underline">Profile</a>, atau ketik manual.</p>
                    @else
                    <p class="text-xs text-gray-400 mt-1">Diambil dari group (radgroupreply) server RADIUS.</p>
                    @endif
                </div>

                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">Siklus Tagihan (bulan) <span class="text-red-500">*</span></label>
                        <input type="number" name="billing_cycle" id="pkg_cycle" required min="1" value="1"
                               class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">Speed Limit <span class="text-gray-400 font-normal">(opsional)</span></label>
                        <input type="text" name="speed_limit" id="pkg_speed" placeholder="mis. 20M/20M"
                               class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                </div>

                <div id="pkg_regional_wrap">
                    <label class="block text-sm font-semibold text-gray-700 mb-1.5">Regional</label>
                    <select name="regional_id" id="pkg_regional" class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                        <option value="">— Pilih Regional —</option>
                        @foreach($regionals as $r)<option value="{{ $r->id }}">{{ $r->name }}</option>@endforeach
                    </select>
                    <p class="text-xs text-gray-400 mt-1">Wajib, kecuali paket ditandai <b>Official</b>.</p>
                </div>

                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1.5">Deskripsi <span class="text-gray-400 font-normal">(opsional)</span></label>
                    <textarea name="description" id="pkg_desc" rows="2" class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"></textarea>
                </div>

                <div class="flex items-center gap-6">
                    <label class="inline-flex items-center gap-2 text-sm text-gray-700 cursor-pointer">
                        <input type="hidden" name="is_active" value="0">
                        <input type="checkbox" name="is_active" id="pkg_active" value="1" checked class="w-4 h-4 rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                        Aktif
                    </label>
                    <label class="inline-flex items-center gap-2 text-sm text-gray-700 cursor-pointer">
                        <input type="hidden" name="is_official" value="0">
                        <input type="checkbox" name="is_official" id="pkg_official" value="1" onchange="pkgToggleOfficial()" class="w-4 h-4 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                        Official (berlaku semua regional)
                    </label>
                </div>
            </div>
            <div class="px-6 py-4 border-t border-gray-100 flex justify-end gap-3">
                <button type="button" onclick="closePkg()" class="px-5 py-2.5 bg-white text-gray-700 text-sm font-medium rounded-xl border border-gray-200 hover:bg-gray-50">Batal</button>
                <button type="submit" class="px-6 py-2.5 bg-blue-600 text-white text-sm font-semibold rounded-xl hover:bg-blue-700"><i class="fas fa-save mr-1"></i> Simpan</button>
            </div>
        </form>
    </div>
</div>

<form id="pkg-del-form" method="POST" action="{{ route('radius.packages.delete') }}" class="hidden">
    @csrf @method('DELETE')
    <input type="hidden" name="id" id="pkg_del_id">
</form>

@push('scripts')
<script>
const pkgModal = document.getElementById('pkg-modal');

function pkgToggleOfficial() {
    const official = document.getElementById('pkg_official').checked;
    const reg = document.getElementById('pkg_regional');
    document.getElementById('pkg_regional_wrap').style.opacity = official ? '0.5' : '1';
    reg.disabled = official;
    if (official) reg.value = '';
}

function openPkg(data = null) {
    const f = pkgModal.querySelector('form');
    f.reset();
    if (data) {
        document.getElementById('pkg-modal-title').textContent = 'Edit Paket';
        document.getElementById('pkg_id').value       = data.id ?? '';
        document.getElementById('pkg_name').value      = data.name ?? '';
        document.getElementById('pkg_type').value      = data.type ?? 'pppoe';
        document.getElementById('pkg_price').value     = data.price ?? '';
        document.getElementById('pkg_profile').value   = data.mikrotik_profile ?? '';
        document.getElementById('pkg_cycle').value     = data.billing_cycle ?? 1;
        document.getElementById('pkg_speed').value     = data.speed_limit ?? '';
        document.getElementById('pkg_regional').value  = data.regional_id ?? '';
        document.getElementById('pkg_desc').value      = data.description ?? '';
        document.getElementById('pkg_active').checked  = (data.is_active == 1 || data.is_active === true);
        document.getElementById('pkg_official').checked = (data.is_official == 1 || data.is_official === true);
    } else {
        document.getElementById('pkg-modal-title').textContent = 'Tambah Paket';
        document.getElementById('pkg_id').value = '';
        document.getElementById('pkg_active').checked = true;
    }
    pkgToggleOfficial();
    pkgModal.classList.remove('hidden'); pkgModal.classList.add('flex');
}
function closePkg() { pkgModal.classList.add('hidden'); pkgModal.classList.remove('flex'); }
function delPkg(id, name) {
    confirmDialog('Hapus paket "' + name + '"?', function () {
        document.getElementById('pkg_del_id').value = id;
        document.getElementById('pkg-del-form').submit();
    }, 'Ya, Hapus');
}
</script>
@endpush
@endsection
