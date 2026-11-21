@extends('layouts.app')
@section('title', 'Jenis Gangguan')
@section('breadcrumb')
<span class="text-gray-600">Jenis Gangguan</span>
@endsection

@section('content')
<div class="space-y-5">

    <div class="flex items-center justify-between">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Jenis Gangguan</h1>
            <p class="text-gray-500 text-sm mt-1">Kelola kategori jenis gangguan untuk tiket</p>
        </div>
        <button onclick="openAdd()"
                style="background-color:#2563eb;color:#fff;"
                class="inline-flex items-center gap-2 px-4 py-2.5 text-sm font-semibold rounded-xl hover:opacity-90 transition-opacity">
            <i class="fas fa-plus"></i> Tambah Jenis Gangguan
        </button>
    </div>

    @if(session('success'))
    <div class="bg-green-50 border border-green-200 text-green-700 px-4 py-3 rounded-xl text-sm flex items-center gap-2">
        <i class="fas fa-check-circle"></i> {{ session('success') }}
    </div>
    @endif
    @if(session('error'))
    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-sm flex items-center gap-2">
        <i class="fas fa-exclamation-circle"></i> {{ session('error') }}
    </div>
    @endif

    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 text-gray-500 text-xs uppercase tracking-wide border-b border-gray-100">
                <tr>
                    <th class="px-5 py-3 text-left">Nama</th>
                    <th class="px-5 py-3 text-left">Warna / Label</th>
                    <th class="px-5 py-3 text-left">Deskripsi</th>
                    <th class="px-5 py-3 text-left">Status</th>
                    <th class="px-5 py-3 text-left">Tampil di App</th>
                    <th class="px-5 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-50">
                @forelse($types as $type)
                <tr class="hover:bg-gray-50 transition-colors {{ $type->is_active ? '' : 'opacity-60' }}">
                    <td class="px-5 py-3 font-semibold text-gray-800">{{ $type->name }}</td>
                    <td class="px-5 py-3">
                        <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-medium {{ $type->color }}">
                            {{ $type->name }}
                        </span>
                    </td>
                    <td class="px-5 py-3 text-gray-500 max-w-xs truncate">{{ $type->description ?: '—' }}</td>
                    <td class="px-5 py-3">
                        @if($type->is_active)
                        <span class="badge-active">Aktif</span>
                        @else
                        <span class="badge-suspended">Nonaktif</span>
                        @endif
                    </td>
                    <td class="px-5 py-3">
                        <form method="POST" action="{{ route('complaint-types.toggle-app', $type) }}">
                            @csrf
                            <button type="submit"
                                    title="{{ $type->show_in_app ? 'Sembunyikan dari App' : 'Tampilkan di App' }}"
                                    class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-medium transition-colors
                                           {{ $type->show_in_app ? 'bg-blue-100 text-blue-700 hover:bg-blue-200' : 'bg-gray-100 text-gray-500 hover:bg-gray-200' }}">
                                <i class="fas {{ $type->show_in_app ? 'fa-mobile-alt' : 'fa-eye-slash' }} text-xs"></i>
                                {{ $type->show_in_app ? 'Tampil' : 'Disembunyikan' }}
                            </button>
                        </form>
                    </td>
                    <td class="px-5 py-3">
                        <div class="flex items-center gap-1 justify-end">
                            <form method="POST" action="{{ route('complaint-types.toggle', $type) }}">
                                @csrf
                                <button type="submit" title="{{ $type->is_active ? 'Nonaktifkan' : 'Aktifkan' }}"
                                        class="p-1.5 rounded-lg text-sm transition-colors {{ $type->is_active ? 'text-orange-400 hover:bg-orange-50' : 'text-green-500 hover:bg-green-50' }}">
                                    <i class="fas {{ $type->is_active ? 'fa-toggle-on' : 'fa-toggle-off' }}"></i>
                                </button>
                            </form>
                            <button onclick="openEdit({{ $type->id }})" title="Edit"
                                    class="p-1.5 text-gray-400 hover:text-blue-600 hover:bg-blue-50 rounded-lg transition-colors">
                                <i class="fas fa-edit text-sm"></i>
                            </button>
                            <button class="x-delete p-1.5 text-gray-400 hover:text-red-600 hover:bg-red-50 rounded-lg transition-colors"
                                    data-url="{{ route('complaint-types.destroy', $type) }}"
                                    data-confirm="Hapus jenis gangguan &quot;{{ $type->name }}&quot;?"
                                    title="Hapus">
                                <i class="fas fa-trash text-sm"></i>
                            </button>
                        </div>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="5" class="px-5 py-14 text-center text-gray-400">
                        <i class="fas fa-tags text-gray-200 text-5xl mb-3 block"></i>
                        Belum ada jenis gangguan. Klik <strong>Tambah Jenis Gangguan</strong> untuk memulai.
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>

</div>

{{-- MODAL --}}
<div id="modal-type" class="hidden fixed inset-0 flex items-center justify-center p-4" style="z-index:9999;background:rgba(0,0,0,0.5)">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-md">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100">
            <h3 id="type-modal-title" class="font-bold text-gray-800">
                <i class="fas fa-tags mr-2 text-blue-600"></i>Tambah Jenis Gangguan
            </h3>
            <button onclick="closeModal()" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
        </div>
        <form id="type-form" method="POST" action="{{ route('complaint-types.store') }}" class="p-6 space-y-4">
            @csrf
            <span id="type-method"></span>
            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Nama Jenis Gangguan <span class="text-red-500">*</span></label>
                <input type="text" name="name" id="ct_name" required
                       class="w-full px-3 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                       placeholder="Contoh: Gangguan Sinyal, Perangkat Rusak">
            </div>
            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Warna Label <span class="text-red-500">*</span></label>
                <div class="grid grid-cols-3 gap-2" id="color-options">
                    @php
                    $colors = [
                        'bg-gray-100 text-gray-700'    => 'Abu-abu',
                        'bg-blue-100 text-blue-700'    => 'Biru',
                        'bg-green-100 text-green-700'  => 'Hijau',
                        'bg-yellow-100 text-yellow-700'=> 'Kuning',
                        'bg-orange-100 text-orange-700'=> 'Oranye',
                        'bg-red-100 text-red-700'      => 'Merah',
                        'bg-purple-100 text-purple-700'=> 'Ungu',
                        'bg-pink-100 text-pink-700'    => 'Pink',
                        'bg-teal-100 text-teal-700'    => 'Teal',
                    ];
                    @endphp
                    @foreach($colors as $cls => $label)
                    <label class="cursor-pointer">
                        <input type="radio" name="color" value="{{ $cls }}" class="sr-only color-radio">
                        <span class="flex items-center justify-center px-3 py-2 rounded-lg text-xs font-medium border-2 border-transparent transition-all {{ $cls }}"
                              data-color="{{ $cls }}">
                            {{ $label }}
                        </span>
                    </label>
                    @endforeach
                </div>
            </div>
            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Deskripsi</label>
                <textarea name="description" id="ct_desc" rows="2"
                          class="w-full px-3 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 resize-none"
                          placeholder="Keterangan opsional..."></textarea>
            </div>
            <div class="flex items-center justify-between p-3 bg-gray-50 rounded-xl">
                <div>
                    <p class="text-sm font-semibold text-gray-700">Tampilkan di Aplikasi Pelanggan</p>
                    <p class="text-xs text-gray-400 mt-0.5">Jika dimatikan, jenis ini tidak muncul saat pelanggan buat tiket</p>
                </div>
                <label class="relative inline-flex items-center cursor-pointer ml-4">
                    {{-- Checkbox tak dicentang tidak ikut terkirim → controller default true. Hidden 0 agar "mati" tersimpan. --}}
                    <input type="hidden" name="show_in_app" value="0">
                    <input type="checkbox" name="show_in_app" id="ct_show_in_app" value="1" checked class="sr-only peer">
                    <div class="w-10 h-5 bg-gray-200 peer-focus:outline-none peer-focus:ring-2 peer-focus:ring-blue-300 rounded-full peer peer-checked:after:translate-x-5 peer-checked:bg-blue-600 after:content-[''] after:absolute after:top-0.5 after:left-0.5 after:bg-white after:rounded-full after:h-4 after:w-4 after:transition-all"></div>
                </label>
            </div>
            <div class="flex justify-end gap-2 pt-1">
                <button type="button" onclick="closeModal()"
                        class="px-4 py-2 text-sm text-gray-600 border border-gray-200 rounded-xl hover:bg-gray-50">Batal</button>
                <button type="submit" style="background-color:#2563eb;color:#fff;"
                        class="px-5 py-2 text-sm rounded-xl font-semibold hover:opacity-90">
                    <i class="fas fa-save mr-1"></i><span id="type-submit">Simpan</span>
                </button>
            </div>
        </form>
    </div>
</div>

@push('scripts')
<script>
const TYPES = @json($types->keyBy('id'));
const TYPE_UPDATE_ROUTES = {
    @foreach($types as $t)
    {{ $t->id }}: '{{ route('complaint-types.update', $t) }}',
    @endforeach
};

function selectColor(val) {
    document.querySelectorAll('.color-radio').forEach(r => {
        const span = r.nextElementSibling;
        if (r.value === val) {
            r.checked = true;
            span.classList.add('border-gray-800', 'ring-2', 'ring-offset-1', 'ring-gray-400');
        } else {
            span.classList.remove('border-gray-800', 'ring-2', 'ring-offset-1', 'ring-gray-400');
        }
    });
}

document.querySelectorAll('.color-radio').forEach(r => {
    r.addEventListener('change', () => selectColor(r.value));
    r.nextElementSibling.addEventListener('click', () => selectColor(r.value));
});

function openAdd() {
    document.getElementById('type-modal-title').innerHTML = '<i class="fas fa-tags mr-2 text-blue-600"></i>Tambah Jenis Gangguan';
    document.getElementById('type-form').action = '{{ route('complaint-types.store') }}';
    document.getElementById('type-method').innerHTML = '';
    document.getElementById('type-submit').textContent = 'Simpan';
    document.getElementById('ct_name').value = '';
    document.getElementById('ct_desc').value = '';
    document.getElementById('ct_show_in_app').checked = true;
    selectColor('bg-gray-100 text-gray-700');
    document.getElementById('modal-type').classList.remove('hidden');
}

function openEdit(id) {
    const t = TYPES[id];
    if (!t) return;
    document.getElementById('type-modal-title').innerHTML = '<i class="fas fa-edit mr-2 text-blue-600"></i>Edit Jenis Gangguan';
    document.getElementById('type-form').action = TYPE_UPDATE_ROUTES[id];
    document.getElementById('type-method').innerHTML = '<input type="hidden" name="_method" value="PUT">';
    document.getElementById('type-submit').textContent = 'Simpan Perubahan';
    document.getElementById('ct_name').value = t.name;
    document.getElementById('ct_desc').value = t.description || '';
    document.getElementById('ct_show_in_app').checked = !!t.show_in_app;
    selectColor(t.color);
    document.getElementById('modal-type').classList.remove('hidden');
}

function closeModal() {
    document.getElementById('modal-type').classList.add('hidden');
}

document.addEventListener('keydown', e => { if (e.key === 'Escape') closeModal(); });
</script>
@endpush
@endsection
