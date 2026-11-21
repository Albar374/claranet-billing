@extends('layouts.app')
@section('title', 'Client / Partner')
@section('breadcrumb')
<span class="text-gray-400"><i class="fas fa-globe mr-1"></i> Landing Page</span>
<i class="fas fa-chevron-right text-xs mx-1 text-gray-400"></i>
<span class="text-gray-600">Client / Partner</span>
@endsection

@section('content')
<div class="space-y-4">
    <div class="flex items-center justify-between">
        <div>
            <h1 class="text-xl font-bold text-gray-800">Client / Partner</h1>
            <p class="text-xs text-gray-500 mt-0.5">Logo partner yang ditampilkan di landing page</p>
        </div>
    </div>

    @if(session('success'))
    <div class="flex items-center gap-3 px-4 py-3 bg-green-50 border border-green-200 rounded-xl text-green-700 text-sm">
        <i class="fas fa-check-circle"></i> {{ session('success') }}
    </div>
    @endif

    {{-- Add form --}}
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5">
        <h3 class="font-semibold text-gray-800 text-sm mb-4 flex items-center gap-2">
            <i class="fas fa-plus-circle text-blue-500"></i> Tambah Client
        </h3>
        <form method="POST" action="{{ route('lp.clients.store') }}" enctype="multipart/form-data"
              class="grid grid-cols-1 md:grid-cols-4 gap-3 items-end">
            @csrf
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Nama <span class="text-red-500">*</span></label>
                <input type="text" name="name" required
                       class="w-full px-3 py-2 text-sm border border-gray-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">URL (opsional)</label>
                <input type="url" name="url" placeholder="https://"
                       class="w-full px-3 py-2 text-sm border border-gray-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Logo</label>
                <input type="file" name="logo" accept="image/*"
                       class="w-full text-xs text-gray-500 file:mr-2 file:py-1.5 file:px-2 file:rounded-lg file:border-0 file:text-xs file:bg-blue-50 file:text-blue-700">
            </div>
            <div>
                <button type="submit" class="w-full py-2 bg-blue-600 text-white text-sm font-semibold rounded-lg hover:bg-blue-700 transition-colors">
                    <i class="fas fa-plus mr-1"></i> Tambah
                </button>
            </div>
        </form>
    </div>

    {{-- List --}}
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
        <table class="w-full text-sm">
            <thead>
                <tr class="bg-gray-50 border-b border-gray-100">
                    <th class="px-4 py-3 text-left font-semibold text-gray-600 text-xs">Logo</th>
                    <th class="px-4 py-3 text-left font-semibold text-gray-600 text-xs">Nama</th>
                    <th class="px-4 py-3 text-left font-semibold text-gray-600 text-xs">URL</th>
                    <th class="px-4 py-3 text-center font-semibold text-gray-600 text-xs">Urutan</th>
                    <th class="px-4 py-3 text-center font-semibold text-gray-600 text-xs">Aktif</th>
                    <th class="px-4 py-3 text-center font-semibold text-gray-600 text-xs w-20">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-50">
                @forelse($clients as $c)
                <tr class="hover:bg-gray-50 transition-colors">
                    <td class="px-4 py-3">
                        @if($c->logo)
                        <img src="{{ storage_url($c->logo) }}" alt="{{ $c->name }}" class="h-8 object-contain">
                        @else
                        <span class="text-xs text-gray-400 italic">—</span>
                        @endif
                    </td>
                    <td class="px-4 py-3 font-medium text-gray-800">{{ $c->name }}</td>
                    <td class="px-4 py-3 text-xs text-gray-400 truncate max-w-xs">{{ $c->url ?? '—' }}</td>
                    <td class="px-4 py-3 text-center text-gray-500 text-xs">{{ $c->sort_order }}</td>
                    <td class="px-4 py-3 text-center">
                        @if($c->is_active)
                        <span class="inline-flex items-center px-2 py-0.5 bg-green-100 text-green-700 text-xs rounded-full">Aktif</span>
                        @else
                        <span class="inline-flex items-center px-2 py-0.5 bg-gray-100 text-gray-500 text-xs rounded-full">Nonaktif</span>
                        @endif
                    </td>
                    <td class="px-4 py-3 text-center">
                        <div class="flex items-center justify-center gap-1">
                            <button onclick="openClientEdit({{ $c->id }}, '{{ addslashes($c->name) }}', '{{ $c->url }}', {{ $c->sort_order }}, {{ $c->is_active ? 1 : 0 }})"
                                    class="p-1.5 text-blue-500 hover:bg-blue-50 rounded-lg" title="Edit">
                                <i class="fas fa-pen text-xs"></i>
                            </button>
                            <form method="POST" action="{{ route('lp.clients.destroy', $c) }}"
                                  onsubmit="return confirm('Hapus client ini?')">
                                @csrf @method('DELETE')
                                <button type="submit" class="p-1.5 text-red-500 hover:bg-red-50 rounded-lg" title="Hapus">
                                    <i class="fas fa-trash text-xs"></i>
                                </button>
                            </form>
                        </div>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="6" class="px-4 py-12 text-center text-gray-400">
                        <i class="fas fa-building text-3xl mb-2 block"></i>
                        <p>Belum ada client</p>
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

{{-- Edit Modal --}}
<div id="modal-client-edit" class="hidden fixed inset-0 flex items-center justify-center p-4" style="z-index:99998;background:rgba(0,0,0,0.45)"
     onclick="if(event.target===this) this.classList.add('hidden')">
    <div style="background:#fff;border-radius:18px;box-shadow:0 25px 60px rgba(0,0,0,0.2);width:100%;max-width:420px;overflow:hidden">
        <div style="padding:20px 24px 0">
            <p style="font-size:15px;font-weight:700;color:#111827;margin:0 0 16px">Edit Client</p>
        </div>
        <form id="form-client-edit" method="POST" enctype="multipart/form-data">
            @csrf @method('PUT')
            <div style="padding:0 24px 24px;display:flex;flex-direction:column;gap:12px">
                <div>
                    <label style="display:block;font-size:12px;font-weight:600;color:#374151;margin-bottom:4px">Nama</label>
                    <input type="text" id="edit-client-name" name="name" required
                           style="width:100%;padding:8px 12px;border:1.5px solid #d1d5db;border-radius:8px;font-size:13px;box-sizing:border-box">
                </div>
                <div>
                    <label style="display:block;font-size:12px;font-weight:600;color:#374151;margin-bottom:4px">URL</label>
                    <input type="url" id="edit-client-url" name="url"
                           style="width:100%;padding:8px 12px;border:1.5px solid #d1d5db;border-radius:8px;font-size:13px;box-sizing:border-box">
                </div>
                <div class="flex gap-3">
                    <div style="flex:1">
                        <label style="display:block;font-size:12px;font-weight:600;color:#374151;margin-bottom:4px">Urutan</label>
                        <input type="number" id="edit-client-order" name="sort_order" min="0"
                               style="width:100%;padding:8px 12px;border:1.5px solid #d1d5db;border-radius:8px;font-size:13px;box-sizing:border-box">
                    </div>
                    <div style="flex:1;display:flex;align-items:flex-end;padding-bottom:4px">
                        <label style="display:flex;align-items:center;gap:8px;cursor:pointer">
                            <input type="checkbox" id="edit-client-active" name="is_active" value="1" style="width:16px;height:16px">
                            <span style="font-size:13px;font-weight:500;color:#374151">Aktif</span>
                        </label>
                    </div>
                </div>
                <div>
                    <label style="display:block;font-size:12px;font-weight:600;color:#374151;margin-bottom:4px">Logo baru (opsional)</label>
                    <input type="file" name="logo" accept="image/*" style="font-size:12px">
                </div>
                <div style="display:flex;gap:10px;margin-top:4px">
                    <button type="button" onclick="document.getElementById('modal-client-edit').classList.add('hidden')"
                            style="flex:1;background:#f3f4f6;color:#374151;padding:10px;border-radius:10px;border:none;cursor:pointer;font-size:13px">Batal</button>
                    <button type="submit"
                            style="flex:1;background:#2563eb;color:#fff;padding:10px;border-radius:10px;border:none;cursor:pointer;font-size:13px;font-weight:600">Simpan</button>
                </div>
            </div>
        </form>
    </div>
</div>

@push('scripts')
<script>
function openClientEdit(id, name, url, order, active) {
    document.getElementById('edit-client-name').value = name;
    document.getElementById('edit-client-url').value = url || '';
    document.getElementById('edit-client-order').value = order;
    document.getElementById('edit-client-active').checked = !!active;
    document.getElementById('form-client-edit').action = '/lp/clients/' + id;
    document.getElementById('modal-client-edit').classList.remove('hidden');
}
</script>
@endpush
@endsection
