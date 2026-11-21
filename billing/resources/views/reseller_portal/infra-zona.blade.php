@extends('layouts.reseller-portal')
@section('title', 'Zona')
@section('header', 'Infrastruktur — Zona')

@section('content')
<div class="space-y-5">

    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Data Zona</h1>
            <p class="text-gray-500 text-sm mt-1">Zona layanan jaringan yang Anda kelola.</p>
        </div>
        <div class="flex gap-2">
            <a href="{{ route('reseller.infra.odc') }}" class="inline-flex items-center gap-2 px-4 py-2 bg-white text-gray-700 text-sm font-medium rounded-xl border border-gray-200 hover:bg-gray-50 transition-colors">
                <i class="fas fa-box-open text-blue-500"></i> Lihat ODC
            </a>
            <a href="{{ route('reseller.infra.odp') }}" class="inline-flex items-center gap-2 px-4 py-2 bg-white text-gray-700 text-sm font-medium rounded-xl border border-gray-200 hover:bg-gray-50 transition-colors">
                <i class="fas fa-code-branch text-amber-500"></i> Lihat ODP
            </a>
            <button type="button" onclick="openZonaModal()"
                    class="inline-flex items-center gap-2 px-4 py-2 bg-emerald-600 text-white text-sm font-medium rounded-xl hover:bg-emerald-700 transition-colors">
                <i class="fas fa-plus"></i> Tambah Zona
            </button>
        </div>
    </div>

    @if(session('success'))<div class="bg-green-50 border border-green-200 text-green-700 px-4 py-2.5 rounded-xl text-sm">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="bg-red-50 border border-red-200 text-red-700 px-4 py-2.5 rounded-xl text-sm">{{ session('error') }}</div>@endif

    @if($zones->isEmpty())
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm flex flex-col items-center justify-center py-16 text-gray-400">
        <i class="fas fa-map-marker-alt text-4xl mb-3"></i>
        <p class="text-sm">Belum ada zona. Klik <strong>Tambah Zona</strong> untuk menambahkan.</p>
    </div>
    @else
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="px-5 py-3 border-b border-gray-100 flex items-center justify-between">
            <p class="text-sm text-gray-500">Total <span class="font-semibold text-gray-800">{{ $zones->count() }}</span> Zona</p>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 border-b border-gray-100">
                    <tr>
                        <th class="text-left px-5 py-3 font-semibold text-gray-500 text-xs uppercase">Nama Zona</th>
                        <th class="text-left px-5 py-3 font-semibold text-gray-500 text-xs uppercase">Deskripsi</th>
                        <th class="text-center px-5 py-3 font-semibold text-gray-500 text-xs uppercase">Pelanggan</th>
                        <th class="text-center px-5 py-3 font-semibold text-gray-500 text-xs uppercase">Status</th>
                        <th class="px-5 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach($zones as $zone)
                    <tr class="hover:bg-gray-50">
                        <td class="px-5 py-3 font-medium text-gray-800">
                            <div class="flex items-center gap-2">
                                <span class="w-7 h-7 rounded-lg bg-emerald-100 flex items-center justify-center flex-shrink-0">
                                    <i class="fas fa-map-marker-alt text-emerald-600 text-xs"></i>
                                </span>
                                {{ $zone->name }}
                            </div>
                        </td>
                        <td class="px-5 py-3 text-gray-500 max-w-xs truncate">{{ $zone->description ?? '—' }}</td>
                        <td class="px-5 py-3 text-center text-gray-700">{{ $zone->customers_count }}</td>
                        <td class="px-5 py-3 text-center">
                            @if($zone->is_active)
                            <span class="inline-block px-2 py-0.5 rounded-full text-xs font-semibold bg-emerald-100 text-emerald-700">Aktif</span>
                            @else
                            <span class="inline-block px-2 py-0.5 rounded-full text-xs font-semibold bg-gray-100 text-gray-500">Nonaktif</span>
                            @endif
                        </td>
                        <td class="px-5 py-3 text-right">
                            <div class="flex items-center justify-end gap-1">
                                <button type="button"
                                        onclick="openZonaModal(@json($zone))"
                                        class="inline-flex items-center gap-1 px-2 py-1 text-xs rounded-lg bg-emerald-50 text-emerald-600 hover:bg-emerald-100 transition-colors">
                                    <i class="fas fa-pen text-[10px]"></i> Edit
                                </button>
                                <form method="POST" action="{{ route('reseller.infra.zona.destroy', $zone) }}"
                                      onsubmit="return confirm('Hapus zona {{ $zone->name }}?')">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="inline-flex items-center gap-1 px-2 py-1 text-xs rounded-lg bg-red-50 text-red-600 hover:bg-red-100 transition-colors">
                                        <i class="fas fa-trash text-[10px]"></i>
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
    @endif

</div>

{{-- Modal Tambah / Edit Zona --}}
<div id="modal-zona" class="hidden fixed inset-0 z-[9999] flex items-center justify-center p-4 bg-black/40"
     onclick="if(event.target===this)closeZonaModal()">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-md overflow-hidden" onclick="event.stopPropagation()">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100">
            <div class="flex items-center gap-3">
                <span class="w-9 h-9 rounded-xl bg-emerald-50 flex items-center justify-center">
                    <i class="fas fa-map-marker-alt text-emerald-600"></i>
                </span>
                <p id="zona-modal-title" class="text-sm font-semibold text-gray-800">Tambah Zona</p>
            </div>
            <button onclick="closeZonaModal()" class="w-7 h-7 flex items-center justify-center rounded-lg text-gray-400 hover:bg-gray-100 hover:text-gray-600">
                <i class="fas fa-times text-sm"></i>
            </button>
        </div>
        <form id="form-zona" method="POST" action="{{ route('reseller.infra.zona.store') }}">
            @csrf
            <input type="hidden" name="_method" id="zona-method" value="POST">
            <div class="px-6 py-5 space-y-4">
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1.5">Nama Zona <span class="text-red-500">*</span></label>
                    <input type="text" name="name" id="zona-name" required placeholder="Zona Utara"
                           class="w-full px-3 py-2.5 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-emerald-400">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1.5">Deskripsi</label>
                    <input type="text" name="description" id="zona-description" placeholder="Opsional"
                           class="w-full px-3 py-2.5 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-emerald-400">
                </div>
                <div class="flex items-center gap-2">
                    <input type="checkbox" name="is_active" id="zona-is-active" value="1" checked class="w-4 h-4 text-emerald-600 rounded border-gray-300">
                    <label for="zona-is-active" class="text-sm text-gray-600">Zona Aktif</label>
                </div>
            </div>
            <div class="flex gap-3 px-6 pb-6">
                <button type="button" onclick="closeZonaModal()"
                        class="flex-1 px-4 py-2.5 bg-gray-100 text-gray-700 text-sm font-medium rounded-xl hover:bg-gray-200 transition-colors">
                    Batal
                </button>
                <button type="submit"
                        class="flex-[2] px-4 py-2.5 bg-emerald-600 text-white text-sm font-semibold rounded-xl hover:bg-emerald-700 transition-colors">
                    <i class="fas fa-save mr-1.5"></i> Simpan
                </button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
function openZonaModal(zona) {
    const form  = document.getElementById('form-zona');
    const title = document.getElementById('zona-modal-title');

    if (zona) {
        title.textContent = 'Edit Zona';
        form.action = '/reseller/infra/zona/' + zona.id;
        document.getElementById('zona-method').value      = 'PUT';
        document.getElementById('zona-name').value        = zona.name        || '';
        document.getElementById('zona-description').value = zona.description || '';
        document.getElementById('zona-is-active').checked = !!zona.is_active;
    } else {
        title.textContent = 'Tambah Zona';
        form.action = '{{ route('reseller.infra.zona.store') }}';
        document.getElementById('zona-method').value      = 'POST';
        document.getElementById('zona-name').value        = '';
        document.getElementById('zona-description').value = '';
        document.getElementById('zona-is-active').checked = true;
    }
    document.getElementById('modal-zona').classList.remove('hidden');
}
function closeZonaModal() { document.getElementById('modal-zona').classList.add('hidden'); }
document.addEventListener('keydown', e => { if (e.key === 'Escape') closeZonaModal(); });
</script>
@endpush
