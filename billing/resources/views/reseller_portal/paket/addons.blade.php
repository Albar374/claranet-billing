@extends('layouts.reseller-portal')
@section('title', 'Addons')
@section('header', 'Addons')

@section('content')
<div class="space-y-4">
    @if(session('success'))<div class="px-4 py-2.5 bg-green-50 border border-green-200 text-green-700 text-sm rounded-xl">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="px-4 py-2.5 bg-red-50 border border-red-200 text-red-700 text-sm rounded-xl">{{ session('error') }}</div>@endif

    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-xl font-bold text-gray-800">Addons</h1>
            <p class="text-xs text-gray-500 mt-1">Biaya tambahan / item opsional yang muncul saat menambah pelanggan & calon pelanggan Anda.</p>
        </div>
        <button type="button" onclick="openAddAddon()" class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700">
            <i class="fas fa-plus"></i> Tambah Addon
        </button>
    </div>

    <div class="px-4 py-2.5 bg-blue-50 border border-blue-200 rounded-xl text-xs text-blue-800 flex items-start gap-2">
        <i class="fas fa-info-circle mt-0.5"></i>
        <span>Addons yang Anda buat di sini hanya tampil di form pelanggan & calon pelanggan milik Anda — tidak akan terlihat oleh reseller lain atau admin.</span>
    </div>

    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
        <div class="overflow-x-auto"><table class="w-full text-sm">
            <thead class="bg-gray-50 text-gray-500 text-xs uppercase tracking-wide">
                <tr>
                    <th class="px-4 py-2 text-left w-10">#</th>
                    <th class="px-4 py-2 text-left">Nama</th>
                    <th class="px-4 py-2 text-left">Deskripsi</th>
                    <th class="px-4 py-2 text-right">Harga</th>
                    <th class="px-4 py-2 text-center">Urutan</th>
                    <th class="px-4 py-2 text-center">Status</th>
                    <th class="px-4 py-2 text-center">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse($addons as $i => $a)
                <tr class="hover:bg-gray-50">
                    <td class="px-4 py-2 text-xs text-gray-400">{{ $i + 1 }}</td>
                    <td class="px-4 py-2 font-medium text-gray-800">{{ $a->name }}</td>
                    <td class="px-4 py-2 text-xs text-gray-500 max-w-xs truncate">{{ $a->description ?: '—' }}</td>
                    <td class="px-4 py-2 text-right font-mono text-gray-800">Rp {{ number_format($a->price, 0, ',', '.') }}</td>
                    <td class="px-4 py-2 text-center text-xs text-gray-500">{{ $a->sort_order }}</td>
                    <td class="px-4 py-2 text-center">
                        @if($a->is_active)
                        <span class="px-2 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-700">Aktif</span>
                        @else
                        <span class="px-2 py-0.5 rounded-full text-xs font-medium bg-gray-100 text-gray-500">Nonaktif</span>
                        @endif
                    </td>
                    <td class="px-4 py-2 text-center whitespace-nowrap">
                        <button type="button"
                                onclick="openEditAddon({{ $a->id }}, '{{ addslashes($a->name) }}', '{{ addslashes($a->description ?? '') }}', {{ $a->price }}, {{ $a->is_active ? 'true' : 'false' }}, {{ $a->sort_order }})"
                                class="px-2 py-1 text-xs bg-amber-50 text-amber-700 rounded hover:bg-amber-100" title="Edit">
                            <i class="fas fa-edit"></i>
                        </button>
                        <form method="POST" action="{{ route('reseller.paket.addon.destroy', $a) }}" class="inline" onsubmit="return confirm('Hapus addon {{ $a->name }}?')">
                            @csrf @method('DELETE')
                            <button class="px-2 py-1 text-xs bg-red-50 text-red-600 rounded hover:bg-red-100" title="Hapus">
                                <i class="fas fa-trash"></i>
                            </button>
                        </form>
                    </td>
                </tr>
                @empty
                <tr><td colspan="7" class="px-4 py-10 text-center text-gray-400 text-sm">
                    <i class="fas fa-puzzle-piece text-2xl mb-2 block opacity-40"></i>
                    Belum ada addon. Klik <b>Tambah Addon</b> untuk membuat yang pertama.
                </td></tr>
                @endforelse
            </tbody>
        </table></div>
    </div>
</div>

{{-- ═══ MODAL TAMBAH/EDIT ADDON ═══ --}}
<div id="modal-addon" class="hidden fixed inset-0 flex items-center justify-center p-4" style="z-index:9999;background:rgba(0,0,0,0.5)">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-md">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100">
            <h3 id="addon-form-title" class="font-bold text-gray-800"><i class="fas fa-puzzle-piece mr-2 text-blue-600"></i>Tambah Addon</h3>
            <button onclick="closeAddon()" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
        </div>
        <form id="addon-form" method="POST" action="{{ route('reseller.paket.addon.store') }}" class="p-6 space-y-4">
            @csrf
            <span id="addon-method"></span>

            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Nama Addon <span class="text-red-500">*</span></label>
                <input type="text" name="name" id="fa_name" required maxlength="255"
                       class="w-full px-3 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                       placeholder="cth: Biaya Instalasi, Sewa Router">
            </div>
            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Deskripsi</label>
                <input type="text" name="description" id="fa_description" maxlength="500"
                       class="w-full px-3 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                       placeholder="Keterangan singkat (opsional)">
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1.5">Harga (Rp) <span class="text-red-500">*</span></label>
                    <input type="number" name="price" id="fa_price" min="0" step="1" required
                           class="w-full px-3 py-2.5 border border-gray-300 rounded-xl text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-500"
                           placeholder="0">
                </div>
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1.5">Urutan</label>
                    <input type="number" name="sort_order" id="fa_sort" min="0" value="0"
                           class="w-full px-3 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
            </div>
            <label class="flex items-center gap-2 cursor-pointer p-3 bg-blue-50 border border-blue-200 rounded-xl">
                <input type="hidden" name="is_active" value="0">
                <input type="checkbox" name="is_active" id="fa_active" value="1" checked
                       class="w-4 h-4 text-blue-600 border-gray-300 rounded focus:ring-blue-500">
                <span class="text-sm text-gray-700">Aktif <span class="text-xs text-gray-500 font-normal">(tampil saat input pelanggan)</span></span>
            </label>

            <div class="flex justify-end gap-2 pt-1">
                <button type="button" onclick="closeAddon()" class="px-4 py-2 text-sm text-gray-600 border border-gray-200 rounded-xl hover:bg-gray-50">Batal</button>
                <button type="submit" class="px-5 py-2 text-sm rounded-xl font-semibold text-white bg-blue-600 hover:bg-blue-700">
                    <i class="fas fa-save mr-1"></i><span id="addon-submit-label">Simpan</span>
                </button>
            </div>
        </form>
    </div>
</div>

@push('scripts')
<script>
const ADDON_STORE_URL = '{{ route('reseller.paket.addon.store') }}';
const ADDON_UPDATE_URL = (id) => '{{ url('reseller/paket/addons') }}/' + id;

function openAddAddon() {
    document.getElementById('addon-form-title').innerHTML = '<i class="fas fa-puzzle-piece mr-2 text-blue-600"></i>Tambah Addon';
    document.getElementById('addon-submit-label').textContent = 'Simpan';
    document.getElementById('addon-form').action = ADDON_STORE_URL;
    document.getElementById('addon-method').innerHTML = '';
    document.getElementById('fa_name').value        = '';
    document.getElementById('fa_description').value = '';
    document.getElementById('fa_price').value       = '';
    document.getElementById('fa_sort').value        = '0';
    document.getElementById('fa_active').checked    = true;
    document.getElementById('modal-addon').classList.remove('hidden');
}
function openEditAddon(id, name, description, price, isActive, sortOrder) {
    document.getElementById('addon-form-title').innerHTML = '<i class="fas fa-edit mr-2 text-blue-600"></i>Edit Addon';
    document.getElementById('addon-submit-label').textContent = 'Simpan Perubahan';
    document.getElementById('addon-form').action = ADDON_UPDATE_URL(id);
    document.getElementById('addon-method').innerHTML = '<input type="hidden" name="_method" value="PUT">';
    document.getElementById('fa_name').value        = name;
    document.getElementById('fa_description').value = description;
    document.getElementById('fa_price').value       = price;
    document.getElementById('fa_sort').value        = sortOrder;
    document.getElementById('fa_active').checked    = !!isActive;
    document.getElementById('modal-addon').classList.remove('hidden');
}
function closeAddon() { document.getElementById('modal-addon').classList.add('hidden'); }
</script>
@endpush
@endsection
