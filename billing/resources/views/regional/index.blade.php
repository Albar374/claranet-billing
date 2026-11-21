@extends('layouts.app')
@section('title', 'Regional Paket')
@section('breadcrumb')
<a href="#" class="text-gray-400 hover:text-gray-600"><i class="fas fa-map mr-1"></i> Mikrotik</a>
<span class="mx-1 text-gray-300">/</span>
<span class="text-gray-700">Regional Paket</span>
@endsection

@section('content')
<div class="space-y-4">
    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Regional Paket</h1>
            <p class="text-gray-500 text-sm mt-1">Kelompok wilayah/regional untuk paket internet dan pelanggan.</p>
        </div>
        <button type="button" onclick="openRegionalModal()"
           class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700">
            <i class="fas fa-plus"></i> Tambah Regional
        </button>
    </div>

    @if(session('success'))<div class="bg-green-50 border border-green-200 text-green-700 px-4 py-2.5 rounded-xl text-sm">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="bg-red-50 border border-red-200 text-red-700 px-4 py-2.5 rounded-xl text-sm">{{ session('error') }}</div>@endif

    <div class="bg-white rounded-xl border border-gray-200 shadow-sm">
        <form method="GET" action="{{ route('regionals.index') }}" class="p-3 border-b border-gray-200 flex gap-2 flex-wrap items-center">
            <div class="flex items-center gap-2 flex-1 min-w-[240px]">
                <i class="fas fa-search text-gray-400 text-xs"></i>
                <input type="text" name="q" value="{{ $search ?? '' }}" placeholder="Cari nama / kode / deskripsi…"
                       class="flex-1 border border-gray-300 rounded-lg px-3 py-1.5 text-sm focus:outline-none focus:ring-2 focus:ring-blue-400">
            </div>
            <select name="status" onchange="this.form.submit()" class="px-3 py-1.5 border border-gray-300 rounded-lg text-sm bg-white">
                <option value="">— Semua Status —</option>
                <option value="active"   @selected(request('status')==='active')>Aktif</option>
                <option value="inactive" @selected(request('status')==='inactive')>Nonaktif</option>
            </select>
            <select name="per_page" onchange="this.form.submit()" class="px-3 py-1.5 border border-gray-300 rounded-lg text-sm bg-white">
                @foreach([10, 15, 25, 50, 100] as $n)<option value="{{ $n }}" @selected(($perPage ?? 15) == $n)>{{ $n }} / hal</option>@endforeach
            </select>
            <button type="submit" class="px-3 py-1.5 rounded-lg bg-blue-600 text-white text-sm hover:bg-blue-700"><i class="fas fa-filter"></i> Filter</button>
            @if(request()->hasAny(['q','status']))
            <a href="{{ route('regionals.index') }}" class="px-3 py-1.5 rounded-lg border border-gray-300 text-sm hover:bg-gray-50">Reset</a>
            @endif
            <span class="text-xs text-gray-400 ml-auto">{{ $regionals->total() }} regional</span>
        </form>

        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 border-b border-gray-200">
                    <tr>
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase w-12">No</th>
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Nama Regional</th>
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Kode</th>
                        <th class="px-4 py-1.5 text-right text-xs font-semibold text-gray-500 uppercase">Total Paket</th>
                        <th class="px-4 py-1.5 text-right text-xs font-semibold text-gray-500 uppercase">Total Pelanggan</th>
                        <th class="px-4 py-1.5 text-center text-xs font-semibold text-gray-500 uppercase">Status</th>
                        <th class="px-4 py-1.5 text-center text-xs font-semibold text-gray-500 uppercase w-28">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @forelse ($regionals as $i => $r)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-1.5 text-gray-400">{{ $regionals->firstItem() + $i }}</td>
                        <td class="px-4 py-1.5">
                            <div class="text-sm font-medium text-gray-800">{{ $r->name }}</div>
                            @if($r->description)<div class="text-[11px] text-gray-400">{{ $r->description }}</div>@endif
                        </td>
                        <td class="px-4 py-1.5 text-xs text-gray-600">{{ $r->code ?: '—' }}</td>
                        <td class="px-4 py-1.5 text-right">
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium {{ $r->packages_count > 0 ? 'bg-indigo-50 text-indigo-700' : 'bg-gray-100 text-gray-500' }}">{{ $r->packages_count }} paket</span>
                        </td>
                        <td class="px-4 py-1.5 text-right">
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium {{ $r->customers_count > 0 ? 'bg-blue-50 text-blue-700' : 'bg-gray-100 text-gray-500' }}">{{ $r->customers_count }} pelanggan</span>
                        </td>
                        <td class="px-4 py-1.5 text-center">
                            @if ($r->is_active)
                                <span class="inline-flex items-center px-2 py-0.5 text-xs rounded-full bg-green-100 text-green-700">Aktif</span>
                            @else
                                <span class="inline-flex items-center px-2 py-0.5 text-xs rounded-full bg-gray-100 text-gray-500">Nonaktif</span>
                            @endif
                        </td>
                        <td class="px-4 py-1.5 text-right">
                            <div class="inline-flex items-center gap-1">
                                <button type="button"
                                        onclick='editRegional(@json($r))' title="Edit"
                                        class="px-2 py-1 text-xs rounded-lg bg-gray-100 text-gray-700 hover:bg-amber-50 hover:text-amber-600"><i class="fas fa-edit"></i></button>
                                <button type="button"
                                        onclick="destroyRegional({{ $r->id }}, '{{ addslashes($r->name) }}', {{ $r->packages_count }}, {{ $r->customers_count }})"
                                        title="Hapus"
                                        class="px-2 py-1 text-xs rounded-lg bg-red-50 text-red-500 hover:bg-red-100"><i class="fas fa-trash"></i></button>
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="7" class="text-center py-12 text-gray-400">
                        <i class="fas fa-map text-4xl mb-2 block"></i>Belum ada regional terdaftar.
                    </td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($regionals->hasPages())
        <div class="p-4 border-t border-gray-200">{{ $regionals->links() }}</div>
        @endif
    </div>
</div>

{{-- Modal Tambah / Edit Regional --}}
<div id="regional-modal" class="hidden fixed inset-0 flex items-center justify-center p-4" style="z-index:9999;background:rgba(0,0,0,0.5)">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-md">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100">
            <h3 id="regional-modal-title" class="font-bold text-gray-800"><i class="fas fa-map mr-2 text-blue-600"></i>Tambah Regional</h3>
            <button type="button" onclick="closeRegionalModal()" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
        </div>
        <form id="regional-form" method="POST" action="{{ route('regionals.store') }}" class="p-6 space-y-4">
            @csrf
            <span id="regional-method"></span>
            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Nama Regional <span class="text-red-500">*</span></label>
                <input type="text" name="name" id="rg_name" required
                       class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                       placeholder="Contoh: Jakarta Selatan">
            </div>
            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Kode <span class="text-gray-400 text-xs font-normal">(opsional)</span></label>
                <input type="text" name="code" id="rg_code"
                       class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-500"
                       placeholder="Contoh: JKT-SEL">
            </div>
            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Deskripsi <span class="text-gray-400 text-xs font-normal">(opsional)</span></label>
                <textarea name="description" id="rg_description" rows="2"
                       class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                       placeholder="Keterangan regional"></textarea>
            </div>
            <label class="flex items-center gap-2 cursor-pointer">
                <input type="checkbox" name="is_active" id="rg_is_active" value="1" checked class="w-4 h-4 text-blue-600 rounded border-gray-300">
                <span class="text-sm text-gray-700">Aktif</span>
            </label>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="closeRegionalModal()" class="px-4 py-2 text-sm text-gray-600 border border-gray-200 rounded-xl hover:bg-gray-50">Batal</button>
                <button type="submit" class="px-5 py-2 text-sm rounded-xl font-semibold text-white bg-blue-600 hover:bg-blue-700"><i class="fas fa-save mr-1"></i> Simpan</button>
            </div>
        </form>
    </div>
</div>

@push('scripts')
<script>
const REGIONAL_CSRF        = '{{ csrf_token() }}';
const REGIONAL_STORE_URL   = '{{ route('regionals.store') }}';
const REGIONAL_UPDATE_BASE = '{{ url('regionals') }}';

function openRegionalModal() {
    document.getElementById('regional-modal-title').innerHTML = '<i class="fas fa-map mr-2 text-blue-600"></i>Tambah Regional';
    document.getElementById('regional-form').action = REGIONAL_STORE_URL;
    document.getElementById('regional-method').innerHTML = '';
    document.getElementById('rg_name').value = '';
    document.getElementById('rg_code').value = '';
    document.getElementById('rg_description').value = '';
    document.getElementById('rg_is_active').checked = true;
    document.getElementById('regional-modal').classList.remove('hidden');
    setTimeout(() => document.getElementById('rg_name').focus(), 50);
}

function editRegional(r) {
    document.getElementById('regional-modal-title').innerHTML = '<i class="fas fa-edit mr-2 text-blue-600"></i>Edit Regional';
    document.getElementById('regional-form').action = REGIONAL_UPDATE_BASE + '/' + r.id;
    document.getElementById('regional-method').innerHTML = '<input type="hidden" name="_method" value="PUT">';
    document.getElementById('rg_name').value = r.name || '';
    document.getElementById('rg_code').value = r.code || '';
    document.getElementById('rg_description').value = r.description || '';
    document.getElementById('rg_is_active').checked = !!r.is_active;
    document.getElementById('regional-modal').classList.remove('hidden');
    setTimeout(() => document.getElementById('rg_name').focus(), 50);
}

function closeRegionalModal() {
    document.getElementById('regional-modal').classList.add('hidden');
}
document.addEventListener('keydown', e => { if (e.key === 'Escape') closeRegionalModal(); });

function destroyRegional(id, name, packageCount, customerCount) {
    let msg = 'Hapus regional "' + name + '"?';
    if (packageCount > 0 || customerCount > 0) {
        msg = 'Regional "' + name + '" masih dipakai ' + packageCount + ' paket & ' + customerCount + ' pelanggan.\n\nHapus regional? Paket & pelanggan akan dilepas dari regional ini.';
    }
    confirmDialog(msg, function () {
        const f = document.createElement('form');
        f.method = 'POST';
        f.action = REGIONAL_UPDATE_BASE + '/' + id;
        [['_token', REGIONAL_CSRF], ['_method', 'DELETE']].forEach(([n, v]) => {
            const i = document.createElement('input');
            i.type = 'hidden'; i.name = n; i.value = v;
            f.appendChild(i);
        });
        document.body.appendChild(f);
        f.submit();
    }, 'Ya, Hapus');
}

@if($errors->any())
document.addEventListener('DOMContentLoaded', openRegionalModal);
@endif
</script>
@endpush
@endsection
