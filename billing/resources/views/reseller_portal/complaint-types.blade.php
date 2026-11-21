@extends('layouts.reseller-portal')
@section('title', 'Jenis Gangguan')
@section('header', 'Jenis Gangguan')

@section('content')
<div class="space-y-5" x-data="{
    showAdd: false,
    editId: null,
    editName: '',
    editColor: '#6b7280',
    editDescription: '',
    editIsActive: true,
    editShowInApp: true,
    openEdit(id, name, color, description, isActive, showInApp) {
        this.editId = id;
        this.editName = name;
        this.editColor = color || '#6b7280';
        this.editDescription = description || '';
        this.editIsActive = isActive;
        this.editShowInApp = showInApp;
    },
    closeEdit() { this.editId = null; },
    colors: [
        { value: '#ef4444', label: 'Merah' },
        { value: '#f97316', label: 'Oranye' },
        { value: '#eab308', label: 'Kuning' },
        { value: '#22c55e', label: 'Hijau' },
        { value: '#3b82f6', label: 'Biru' },
        { value: '#8b5cf6', label: 'Ungu' },
        { value: '#ec4899', label: 'Pink' },
        { value: '#6b7280', label: 'Abu-abu' },
    ]
}">

    {{-- Header --}}
    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Jenis Gangguan</h1>
            <p class="text-gray-500 text-sm mt-1">Kelola kategori jenis gangguan untuk tiket reseller Anda.</p>
        </div>
        <button @click="showAdd = !showAdd"
                class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700 transition-colors">
            <i class="fas fa-plus"></i> Tambah Jenis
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

    {{-- Add Form --}}
    <div x-show="showAdd" x-cloak
         x-transition:enter="transition ease-out duration-150"
         x-transition:enter-start="opacity-0 -translate-y-2"
         x-transition:enter-end="opacity-100 translate-y-0"
         class="bg-white rounded-xl border border-blue-200 shadow-sm p-5">
        <h2 class="font-semibold text-gray-800 mb-4 text-sm uppercase tracking-wide flex items-center gap-2">
            <i class="fas fa-plus-circle text-blue-500"></i> Tambah Jenis Gangguan
        </h2>
        <form method="POST" action="{{ route('reseller.complaint-types.store') }}" class="space-y-4">
            @csrf
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Nama Jenis <span class="text-red-500">*</span></label>
                    <input type="text" name="name" value="{{ old('name') }}" required maxlength="100" placeholder="Contoh: No Signal, Koneksi Lambat..."
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                    @error('name')<p class="text-xs text-red-500 mt-1">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Warna</label>
                    <div class="flex flex-wrap gap-2 mt-1" x-data="{ addColor: '{{ old('color', '#6b7280') }}' }">
                        <template x-for="c in colors" :key="c.value">
                            <button type="button"
                                    @click="addColor = c.value; $el.closest('.flex').querySelector('input[name=color]').value = c.value"
                                    :title="c.label"
                                    :style="'background:' + c.value"
                                    :class="addColor === c.value ? 'ring-2 ring-offset-1 ring-gray-600 scale-110' : ''"
                                    class="w-6 h-6 rounded-full border border-white shadow transition-transform">
                            </button>
                        </template>
                        <input type="hidden" name="color" :value="addColor">
                    </div>
                </div>
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Deskripsi</label>
                <input type="text" name="description" value="{{ old('description') }}" maxlength="255" placeholder="Opsional..."
                       class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>
            <label class="flex items-center gap-2 cursor-pointer">
                <input type="hidden" name="show_in_app" value="0">
                <input type="checkbox" name="show_in_app" value="1" {{ old('show_in_app', '1') ? 'checked' : '' }}
                       class="w-4 h-4 rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                <span class="text-sm text-gray-700">Tampilkan di aplikasi pelanggan</span>
            </label>
            <p class="text-xs text-gray-400 -mt-2">Jika dimatikan, jenis gangguan ini tidak muncul saat pelanggan membuat tiket dari aplikasi.</p>
            <div class="flex items-center justify-end gap-3 pt-2 border-t border-gray-100">
                <button type="button" @click="showAdd = false"
                        class="px-4 py-2 text-sm text-gray-600 hover:text-gray-800 rounded-lg hover:bg-gray-100 transition-colors">
                    Batal
                </button>
                <button type="submit"
                        class="px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-lg hover:bg-blue-700 transition-colors">
                    <i class="fas fa-save mr-1"></i> Simpan
                </button>
            </div>
        </form>
    </div>

    {{-- Table --}}
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
        @if($types->isEmpty())
        <div class="py-16 text-center text-gray-400">
            <i class="fas fa-triangle-exclamation text-4xl mb-3 opacity-30"></i>
            <p class="text-sm">Belum ada jenis gangguan.</p>
            <p class="text-xs mt-1">Klik "Tambah Jenis" untuk menambahkan.</p>
        </div>
        @else
        <table class="w-full text-sm">
            <thead class="bg-gray-50 border-b border-gray-200">
                <tr>
                    <th class="text-left px-4 py-3 text-xs font-semibold text-gray-500 uppercase tracking-wide">Nama</th>
                    <th class="text-left px-4 py-3 text-xs font-semibold text-gray-500 uppercase tracking-wide hidden md:table-cell">Deskripsi</th>
                    <th class="text-center px-4 py-3 text-xs font-semibold text-gray-500 uppercase tracking-wide">Status</th>
                    <th class="text-right px-4 py-3 text-xs font-semibold text-gray-500 uppercase tracking-wide">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @foreach($types as $ct)
                <tr class="hover:bg-gray-50 transition-colors">
                    <td class="px-4 py-3">
                        <div class="flex items-center gap-2">
                            <span class="w-3 h-3 rounded-full flex-shrink-0" style="background: {{ $ct->color ?: '#6b7280' }}"></span>
                            <span class="font-medium text-gray-800">{{ $ct->name }}</span>
                        </div>
                    </td>
                    <td class="px-4 py-3 text-gray-500 hidden md:table-cell">{{ $ct->description ?: '—' }}</td>
                    <td class="px-4 py-3 text-center">
                        <div class="flex flex-col items-center gap-1">
                            @if($ct->is_active)
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-700">Aktif</span>
                            @else
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-gray-100 text-gray-500">Nonaktif</span>
                            @endif
                            @if($ct->show_in_app)
                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-medium bg-blue-50 text-blue-600"><i class="fas fa-mobile-screen"></i> Tampil di App</span>
                            @else
                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-medium bg-amber-50 text-amber-600"><i class="fas fa-eye-slash"></i> Disembunyikan</span>
                            @endif
                        </div>
                    </td>
                    <td class="px-4 py-3 text-right">
                        <div class="flex items-center justify-end gap-2">
                            <button @click="openEdit({{ $ct->id }}, {{ Js::from($ct->name) }}, {{ Js::from($ct->color) }}, {{ Js::from($ct->description) }}, {{ $ct->is_active ? 'true' : 'false' }}, {{ $ct->show_in_app ? 'true' : 'false' }})"
                                    class="p-1.5 text-blue-600 hover:bg-blue-50 rounded-lg transition-colors" title="Edit">
                                <i class="fas fa-pen text-xs"></i>
                            </button>
                            <form method="POST" action="{{ route('reseller.complaint-types.destroy', $ct) }}"
                                  onsubmit="return confirm('Hapus jenis gangguan ini?')">
                                @csrf @method('DELETE')
                                <button type="submit" class="p-1.5 text-red-500 hover:bg-red-50 rounded-lg transition-colors" title="Hapus">
                                    <i class="fas fa-trash text-xs"></i>
                                </button>
                            </form>
                        </div>
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
        @endif
    </div>

    {{-- Edit Modal --}}
    <div x-show="editId !== null" x-cloak
         class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4"
         @keydown.escape.window="closeEdit()">
        <div @click.outside="closeEdit()"
             x-transition:enter="transition ease-out duration-150"
             x-transition:enter-start="opacity-0 scale-95"
             x-transition:enter-end="opacity-100 scale-100"
             class="bg-white rounded-2xl shadow-xl w-full max-w-md">
            <div class="flex items-center justify-between px-5 py-4 border-b border-gray-100">
                <h3 class="font-semibold text-gray-800 text-sm">Edit Jenis Gangguan</h3>
                <button @click="closeEdit()" class="text-gray-400 hover:text-gray-600 p-1 rounded-lg hover:bg-gray-100">
                    <i class="fas fa-times text-sm"></i>
                </button>
            </div>

            <template x-if="editId !== null">
                <form :action="'{{ url('/reseller/jenis-gangguan') }}/' + editId" method="POST" class="px-5 py-4 space-y-4">
                    @csrf
                    @method('PUT')

                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Nama Jenis <span class="text-red-500">*</span></label>
                        <input type="text" name="name" x-model="editName" required maxlength="100"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>

                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Warna</label>
                        <div class="flex flex-wrap gap-2 mt-1">
                            <template x-for="c in colors" :key="c.value">
                                <button type="button"
                                        @click="editColor = c.value"
                                        :title="c.label"
                                        :style="'background:' + c.value"
                                        :class="editColor === c.value ? 'ring-2 ring-offset-1 ring-gray-600 scale-110' : ''"
                                        class="w-6 h-6 rounded-full border border-white shadow transition-transform">
                                </button>
                            </template>
                            <input type="hidden" name="color" :value="editColor">
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Deskripsi</label>
                        <input type="text" name="description" x-model="editDescription" maxlength="255"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>

                    <div class="space-y-2.5 pt-1 border-t border-gray-100">
                        <label class="flex items-center gap-2 cursor-pointer pt-2">
                            <input type="hidden" name="is_active" value="0">
                            <input type="checkbox" name="is_active" value="1" x-model="editIsActive"
                                   class="w-4 h-4 rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                            <span class="text-sm text-gray-700">Aktif</span>
                            <span class="text-xs text-gray-400">— jika dimatikan, jenis gangguan dinonaktifkan total</span>
                        </label>
                        <label class="flex items-center gap-2 cursor-pointer">
                            <input type="hidden" name="show_in_app" value="0">
                            <input type="checkbox" name="show_in_app" value="1" x-model="editShowInApp"
                                   class="w-4 h-4 rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                            <span class="text-sm text-gray-700">Tampilkan di aplikasi pelanggan</span>
                        </label>
                        <p class="text-xs text-gray-400">Matikan "Tampilkan di aplikasi pelanggan" agar jenis ini tidak muncul saat pelanggan membuat tiket dari aplikasi.</p>
                    </div>

                    <div class="flex items-center justify-end gap-3 pt-2 border-t border-gray-100">
                        <button type="button" @click="closeEdit()"
                                class="px-4 py-2 text-sm text-gray-600 hover:text-gray-800 rounded-lg hover:bg-gray-100 transition-colors">
                            Batal
                        </button>
                        <button type="submit"
                                class="px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-lg hover:bg-blue-700 transition-colors">
                            <i class="fas fa-save mr-1"></i> Simpan
                        </button>
                    </div>
                </form>
            </template>
        </div>
    </div>

</div>
@endsection
