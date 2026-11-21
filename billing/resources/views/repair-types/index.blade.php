@extends('layouts.app')
@section('title', 'Jenis Perbaikan')

@section('content')
<div class="p-4 md:p-6">
    <div class="flex items-center justify-between mb-4">
        <div>
            <h1 class="text-xl font-bold">Jenis Perbaikan</h1>
            <p class="text-sm text-gray-500">Kelola daftar jenis perbaikan untuk tiket gangguan.</p>
        </div>
        <button type="button" onclick="openForm()" class="px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-lg hover:bg-blue-700">
            <i class="fas fa-plus mr-1"></i> Tambah
        </button>
    </div>

    <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                <tr>
                    <th class="text-left px-4 py-2">Nama</th>
                    <th class="text-left px-4 py-2">Deskripsi</th>
                    <th class="text-center px-4 py-2">Poin</th>
                    <th class="text-center px-4 py-2">Ganti Perangkat?</th>
                    <th class="text-center px-4 py-2">Status</th>
                    <th class="text-right px-4 py-2 w-40">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse ($items as $r)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-2 font-medium">{{ $r->name }}</td>
                        <td class="px-4 py-2 text-xs text-gray-500">{{ $r->description ?: '-' }}</td>
                        <td class="px-4 py-2 text-center">
                            @if($r->points > 0)
                            <span class="inline-flex items-center gap-1 px-2 py-0.5 text-xs rounded bg-yellow-100 text-yellow-700 font-semibold">
                                <i class="fas fa-star text-[9px]"></i> {{ $r->points }}
                            </span>
                            @else
                            <span class="text-xs text-gray-400">0</span>
                            @endif
                        </td>
                        <td class="px-4 py-2 text-center">
                            @if ($r->is_device_swap)
                                <span class="inline-block px-2 py-0.5 text-xs rounded bg-amber-100 text-amber-700">Ya</span>
                            @else
                                <span class="inline-block px-2 py-0.5 text-xs rounded bg-gray-100 text-gray-500">Tidak</span>
                            @endif
                        </td>
                        <td class="px-4 py-2 text-center">
                            @if ($r->is_active)
                                <span class="inline-block px-2 py-0.5 text-xs rounded bg-emerald-100 text-emerald-700">Aktif</span>
                            @else
                                <span class="inline-block px-2 py-0.5 text-xs rounded bg-gray-100 text-gray-500">Nonaktif</span>
                            @endif
                        </td>
                        <td class="px-4 py-2 text-right whitespace-nowrap space-x-1">
                            <button type="button"
                                    data-id="{{ $r->id }}"
                                    data-name="{{ $r->name }}"
                                    data-description="{{ $r->description }}"
                                    data-swap="{{ $r->is_device_swap ? 1 : 0 }}"
                                    data-active="{{ $r->is_active ? 1 : 0 }}"
                                    data-points="{{ $r->points }}"
                                    onclick="openForm(this)"
                                    class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-medium rounded-lg bg-blue-50 text-blue-700 border border-blue-200 hover:bg-blue-100">
                                <i class="fas fa-pen"></i> Edit
                            </button>
                            <form method="POST" action="{{ route('repair-types.destroy', $r->id) }}" class="inline"
                                  onsubmit="return confirm('Hapus jenis perbaikan {{ $r->name }}?');">
                                @csrf @method('DELETE')
                                <button class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-medium rounded-lg bg-red-50 text-red-700 border border-red-200 hover:bg-red-100">
                                    <i class="fas fa-trash"></i> Hapus
                                </button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center py-8 text-gray-400">Belum ada jenis perbaikan.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<div id="formModal" class="fixed inset-0 z-50 hidden bg-black/50 flex items-center justify-center p-4">
    <div class="bg-white rounded-xl w-full max-w-md">
        <form id="rtForm" method="POST" action="{{ route('repair-types.store') }}">
            @csrf
            <input type="hidden" name="_method" id="rtMethod" value="POST">
            <div class="px-5 py-3 border-b border-gray-200 flex items-center justify-between">
                <h3 class="font-semibold" id="formTitle">Tambah Jenis Perbaikan</h3>
                <button type="button" onclick="closeForm()" class="text-gray-400 hover:text-gray-700"><i class="fas fa-times"></i></button>
            </div>
            <div class="p-5 space-y-3">
                <div>
                    <label class="block text-sm font-medium mb-1">Nama <span class="text-red-500">*</span></label>
                    <input type="text" name="name" id="rtName" required class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="block text-sm font-medium mb-1">Deskripsi</label>
                    <textarea name="description" id="rtDesc" rows="2" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm"></textarea>
                </div>
                <div>
                    <label class="block text-sm font-medium mb-1">
                        Poin Teknisi <span class="text-xs text-gray-400">(diberikan saat tiket selesai)</span>
                    </label>
                    <input type="number" name="points" id="rtPoints" min="0" max="999" value="0"
                           class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                </div>
                <label class="flex items-center gap-2 text-sm">
                    <input type="hidden" name="is_device_swap" value="0">
                    <input type="checkbox" name="is_device_swap" id="rtSwap" value="1">
                    <span>Memerlukan ganti perangkat (tampilkan pilihan perangkat lama & baru)</span>
                </label>
                <label class="flex items-center gap-2 text-sm">
                    <input type="hidden" name="is_active" value="0">
                    <input type="checkbox" name="is_active" id="rtActive" value="1" checked>
                    <span>Aktif</span>
                </label>
            </div>
            <div class="px-5 py-3 border-t border-gray-200 flex justify-end gap-2">
                <button type="button" onclick="closeForm()" class="px-4 py-2 rounded-lg border border-gray-300 text-sm">Batal</button>
                <button type="submit" class="px-4 py-2 rounded-lg bg-blue-600 text-white text-sm">Simpan</button>
            </div>
        </form>
    </div>
</div>

<script>
    const modal = document.getElementById('formModal');
    const storeUrl = "{{ route('repair-types.store') }}";
    const baseUrl  = "{{ url('repair-types') }}";
    function openForm(btn) {
        document.getElementById('rtName').value   = btn?.dataset?.name ?? '';
        document.getElementById('rtDesc').value   = btn?.dataset?.description ?? '';
        document.getElementById('rtPoints').value = btn?.dataset?.points ?? '0';
        document.getElementById('rtSwap').checked = btn?.dataset?.swap === '1';
        document.getElementById('rtActive').checked = btn ? btn.dataset.active === '1' : true;
        if (btn?.dataset?.id) {
            document.getElementById('formTitle').textContent = 'Edit Jenis Perbaikan';
            document.getElementById('rtMethod').value = 'PUT';
            document.getElementById('rtForm').action = baseUrl + '/' + btn.dataset.id;
        } else {
            document.getElementById('formTitle').textContent = 'Tambah Jenis Perbaikan';
            document.getElementById('rtMethod').value = 'POST';
            document.getElementById('rtForm').action = storeUrl;
        }
        modal.classList.remove('hidden');
    }
    function closeForm() { modal.classList.add('hidden'); }
    modal.addEventListener('click', e => { if (e.target === modal) closeForm(); });
</script>
@endsection
