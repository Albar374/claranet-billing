@extends('layouts.app')
@section('title', 'Router Jaringan')
@section('breadcrumb')
    <span class="text-gray-400">Infrastruktur</span>
    <i class="fas fa-chevron-right text-xs mx-1"></i>
    <span class="font-medium text-gray-700">Router</span>
@endsection

@section('content')
<div class="flex items-center justify-between mb-6">
    <div>
        <h1 class="text-2xl font-bold text-gray-900">Router Jaringan</h1>
        <p class="text-sm text-gray-500 mt-1">Manajemen router distribusi jaringan</p>
    </div>
    <button onclick="document.getElementById('modal-create').classList.remove('hidden')"
            class="flex items-center gap-2 bg-blue-600 text-white px-4 py-2.5 rounded-xl text-sm font-semibold hover:bg-blue-700">
        <i class="fas fa-plus"></i> Tambah Router
    </button>
</div>

<div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
    <table class="w-full text-sm">
        <thead class="bg-gray-50 border-b">
            <tr>
                <th class="px-4 py-3 text-left font-semibold text-gray-600">Nama</th>
                <th class="px-4 py-3 text-left font-semibold text-gray-600">Host / IP</th>
                <th class="px-4 py-3 text-left font-semibold text-gray-600">POP Induk</th>
                <th class="px-4 py-3 text-left font-semibold text-gray-600">Koordinat</th>
                <th class="px-4 py-3 text-center font-semibold text-gray-600">OLT</th>
                <th class="px-4 py-3 text-center font-semibold text-gray-600">Status</th>
                <th class="px-4 py-3 text-center font-semibold text-gray-600">Aksi</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-100">
            @forelse($routers as $router)
            <tr class="hover:bg-gray-50">
                <td class="px-4 py-3 font-semibold text-gray-900">
                    <i class="fas fa-route text-orange-500 mr-2"></i>{{ $router->name }}
                </td>
                <td class="px-4 py-3 font-mono text-xs text-gray-600">{{ $router->host ?: '-' }}</td>
                <td class="px-4 py-3 text-gray-600">{{ $router->pop?->name ?: '-' }}</td>
                <td class="px-4 py-3 font-mono text-xs text-gray-500">
                    @if($router->latitude){{ number_format($router->latitude,6) }}, {{ number_format($router->longitude,6) }}@else-@endif
                </td>
                <td class="px-4 py-3 text-center font-semibold">{{ $router->olt_devices_count }}</td>
                <td class="px-4 py-3 text-center">
                    @if($router->is_active)<span class="badge-active">Aktif</span>@else<span class="badge-disconnected">Nonaktif</span>@endif
                </td>
                <td class="px-4 py-3 text-center">
                    <button onclick="openEditRouter({{ $router->id }}, {{ json_encode(['name'=>$router->name,'host'=>$router->host,'pop_id'=>$router->pop_id,'latitude'=>$router->latitude,'longitude'=>$router->longitude,'notes'=>$router->notes,'is_active'=>$router->is_active]) }})"
                            class="text-blue-600 hover:text-blue-800 mr-3 text-xs font-medium">
                        <i class="fas fa-edit"></i> Edit
                    </button>
                    <form method="POST" action="{{ route('network-routers.destroy', $router) }}" class="inline"
                          onsubmit="return confirm('Hapus router {{ $router->name }}?')">
                        @csrf @method('DELETE')
                        <button class="text-red-500 hover:text-red-700 text-xs font-medium">
                            <i class="fas fa-trash"></i> Hapus
                        </button>
                    </form>
                </td>
            </tr>
            @empty
            <tr><td colspan="7" class="px-4 py-10 text-center text-gray-400">Belum ada data router</td></tr>
            @endforelse
        </tbody>
    </table>
</div>

{{-- Create Modal --}}
<div id="modal-create" class="hidden fixed inset-0 z-50 flex items-center justify-center" style="background:rgba(0,0,0,0.5)">
    <div class="bg-white rounded-2xl shadow-xl w-full max-w-md mx-4">
        <div class="flex items-center justify-between p-5 border-b">
            <h3 class="font-bold text-gray-900">Tambah Router</h3>
            <button onclick="document.getElementById('modal-create').classList.add('hidden')" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
        </div>
        <form method="POST" action="{{ route('network-routers.store') }}" class="p-5 space-y-4">
            @csrf
            @include('network_routers._form')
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
            <h3 class="font-bold text-gray-900">Edit Router</h3>
            <button onclick="document.getElementById('modal-edit').classList.add('hidden')" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
        </div>
        <form id="form-edit" method="POST" class="p-5 space-y-4">
            @csrf @method('PUT')
            @include('network_routers._form', ['editMode' => true])
            <div class="flex gap-3 pt-2">
                <button type="submit" class="flex-1 bg-blue-600 text-white py-2.5 rounded-xl text-sm font-semibold hover:bg-blue-700">Simpan</button>
                <button type="button" onclick="document.getElementById('modal-edit').classList.add('hidden')" class="flex-1 bg-gray-100 text-gray-700 py-2.5 rounded-xl text-sm font-semibold hover:bg-gray-200">Batal</button>
            </div>
        </form>
    </div>
</div>

@push('scripts')
<script>
function openEditRouter(id, data) {
    const form = document.getElementById('form-edit');
    form.action = '/network-routers/' + id;
    form.querySelector('[name=name]').value = data.name || '';
    form.querySelector('[name=host]').value = data.host || '';
    form.querySelector('[name=latitude]').value = data.latitude || '';
    form.querySelector('[name=longitude]').value = data.longitude || '';
    form.querySelector('[name=notes]').value = data.notes || '';
    form.querySelector('[name=is_active]').checked = data.is_active;
    const popSel = form.querySelector('[name=pop_id]');
    if (popSel) popSel.value = data.pop_id || '';
    document.getElementById('modal-edit').classList.remove('hidden');
}
</script>
@endpush
@endsection
