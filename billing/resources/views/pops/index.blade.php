@extends('layouts.app')
@section('title', 'POP (Point of Presence)')
@section('breadcrumb')
    <span class="text-gray-400">Infrastruktur</span>
    <i class="fas fa-chevron-right text-xs mx-1"></i>
    <span class="font-medium text-gray-700">POP</span>
@endsection

@section('content')
<div class="flex items-center justify-between mb-6">
    <div>
        <h1 class="text-2xl font-bold text-gray-900">POP (Point of Presence)</h1>
        <p class="text-sm text-gray-500 mt-1">Manajemen titik kehadiran jaringan</p>
    </div>
    <button onclick="document.getElementById('modal-create').classList.remove('hidden')"
            class="flex items-center gap-2 bg-blue-600 text-white px-4 py-2.5 rounded-xl text-sm font-semibold hover:bg-blue-700">
        <i class="fas fa-plus"></i> Tambah POP
    </button>
</div>

<div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
    <table class="w-full text-sm">
        <thead class="bg-gray-50 border-b">
            <tr>
                <th class="px-4 py-3 text-left font-semibold text-gray-600">Nama</th>
                <th class="px-4 py-3 text-left font-semibold text-gray-600">Alamat</th>
                <th class="px-4 py-3 text-left font-semibold text-gray-600">Koordinat</th>
                <th class="px-4 py-3 text-center font-semibold text-gray-600">Router</th>
                <th class="px-4 py-3 text-center font-semibold text-gray-600">Status</th>
                <th class="px-4 py-3 text-center font-semibold text-gray-600">Aksi</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-100">
            @forelse($pops as $pop)
            <tr class="hover:bg-gray-50">
                <td class="px-4 py-3 font-semibold text-gray-900">
                    <i class="fas fa-building text-purple-500 mr-2"></i>{{ $pop->name }}
                </td>
                <td class="px-4 py-3 text-gray-600">{{ $pop->address ?: '-' }}</td>
                <td class="px-4 py-3 font-mono text-xs text-gray-500">
                    @if($pop->latitude){{ number_format($pop->latitude,6) }}, {{ number_format($pop->longitude,6) }}@else-@endif
                </td>
                <td class="px-4 py-3 text-center">
                    <span class="font-semibold">{{ $pop->routers_count }}</span>
                </td>
                <td class="px-4 py-3 text-center">
                    @if($pop->is_active)
                        <span class="badge-active">Aktif</span>
                    @else
                        <span class="badge-disconnected">Nonaktif</span>
                    @endif
                </td>
                <td class="px-4 py-3 text-center">
                    <button onclick="openEditPop({{ $pop->id }}, {{ json_encode(['name'=>$pop->name,'address'=>$pop->address,'latitude'=>$pop->latitude,'longitude'=>$pop->longitude,'notes'=>$pop->notes,'is_active'=>$pop->is_active]) }})"
                            class="text-blue-600 hover:text-blue-800 mr-3 text-xs font-medium">
                        <i class="fas fa-edit"></i> Edit
                    </button>
                    <form method="POST" action="{{ route('pops.destroy', $pop) }}" class="inline"
                          onsubmit="return confirm('Hapus POP {{ $pop->name }}?')">
                        @csrf @method('DELETE')
                        <button class="text-red-500 hover:text-red-700 text-xs font-medium">
                            <i class="fas fa-trash"></i> Hapus
                        </button>
                    </form>
                </td>
            </tr>
            @empty
            <tr><td colspan="6" class="px-4 py-10 text-center text-gray-400">Belum ada data POP</td></tr>
            @endforelse
        </tbody>
    </table>
</div>

{{-- Create Modal --}}
<div id="modal-create" class="hidden fixed inset-0 z-50 flex items-center justify-center" style="background:rgba(0,0,0,0.5)">
    <div class="bg-white rounded-2xl shadow-xl w-full max-w-md mx-4">
        <div class="flex items-center justify-between p-5 border-b">
            <h3 class="font-bold text-gray-900">Tambah POP</h3>
            <button onclick="document.getElementById('modal-create').classList.add('hidden')" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
        </div>
        <form method="POST" action="{{ route('pops.store') }}" class="p-5 space-y-4">
            @csrf
            @include('pops._form')
            <div class="flex gap-3 pt-2">
                <button type="submit" class="flex-1 bg-blue-600 text-white py-2.5 rounded-xl text-sm font-semibold hover:bg-blue-700">Simpan</button>
                <button type="button" onclick="document.getElementById('modal-create').classList.add('hidden')" class="flex-1 bg-gray-100 text-gray-700 py-2.5 rounded-xl text-sm font-semibold hover:bg-gray-200">Batal</button>
            </div>
        </form>
    </div>
</div>

{{-- Edit Modal --}}
<div id="modal-edit" class="hidden fixed inset-0 z-50 flex items-center justify-center" style="background:rgba(0,0,0,0.5)">
    <div class="bg-white rounded-2xl shadow-xl w-full max-w-md mx-4">
        <div class="flex items-center justify-between p-5 border-b">
            <h3 class="font-bold text-gray-900">Edit POP</h3>
            <button onclick="document.getElementById('modal-edit').classList.add('hidden')" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
        </div>
        <form id="form-edit" method="POST" class="p-5 space-y-4">
            @csrf @method('PUT')
            @include('pops._form', ['editMode' => true])
            <div class="flex gap-3 pt-2">
                <button type="submit" class="flex-1 bg-blue-600 text-white py-2.5 rounded-xl text-sm font-semibold hover:bg-blue-700">Simpan</button>
                <button type="button" onclick="document.getElementById('modal-edit').classList.add('hidden')" class="flex-1 bg-gray-100 text-gray-700 py-2.5 rounded-xl text-sm font-semibold hover:bg-gray-200">Batal</button>
            </div>
        </form>
    </div>
</div>

@push('scripts')
<script>
function openEditPop(id, data) {
    const form = document.getElementById('form-edit');
    form.action = '/pops/' + id;
    form.querySelector('[name=name]').value = data.name || '';
    form.querySelector('[name=address]').value = data.address || '';
    form.querySelector('[name=latitude]').value = data.latitude || '';
    form.querySelector('[name=longitude]').value = data.longitude || '';
    form.querySelector('[name=notes]').value = data.notes || '';
    form.querySelector('[name=is_active]').checked = data.is_active;
    document.getElementById('modal-edit').classList.remove('hidden');
}
</script>
@endpush
@endsection
