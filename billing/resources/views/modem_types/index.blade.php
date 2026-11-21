@extends('layouts.app')
@section('title', 'Jenis Modem')
@section('breadcrumb')
<span class="text-gray-600">Jenis Modem</span>
@endsection

@section('content')
<div class="space-y-5" x-data="{ showAdd: false, editId: null, editData: {} }">

    {{-- Header --}}
    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Jenis Modem / ONT</h1>
            <p class="text-gray-500 text-sm mt-1">Kelola daftar jenis modem dan ONT yang digunakan pelanggan</p>
        </div>
        <button @click="showAdd = !showAdd"
                class="inline-flex items-center gap-2 px-4 py-2.5 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700 transition-colors">
            <i class="fas fa-plus"></i> Tambah Jenis Modem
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
    <div x-show="showAdd" x-transition class="bg-white rounded-xl shadow-sm border border-blue-100">
        <div class="px-5 py-4 border-b border-gray-100 flex items-center justify-between">
            <h3 class="font-semibold text-gray-800"><i class="fas fa-plus mr-2 text-blue-500"></i>Tambah Jenis Modem Baru</h3>
            <button @click="showAdd = false" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
        </div>
        <form method="POST" action="{{ route('modem-types.store') }}" class="p-5">
            @csrf
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1.5">Brand / Merk <span class="text-red-500">*</span></label>
                    <input type="text" name="brand" value="{{ old('brand') }}" required
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 @error('brand') border-red-400 @enderror"
                           placeholder="ZTE, Huawei, ...">
                    @error('brand')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1.5">Model <span class="text-red-500">*</span></label>
                    <input type="text" name="model" value="{{ old('model') }}" required
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 @error('model') border-red-400 @enderror"
                           placeholder="F609, HG8245H, ...">
                    @error('model')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1.5">Kategori <span class="text-red-500">*</span></label>
                    <select name="category" required class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                        <option value="ONT" {{ old('category', 'ONT') === 'ONT' ? 'selected' : '' }}>ONT (GPON/EPON)</option>
                        <option value="CPE" {{ old('category') === 'CPE' ? 'selected' : '' }}>CPE (WiFi Router)</option>
                        <option value="Router" {{ old('category') === 'Router' ? 'selected' : '' }}>Router</option>
                        <option value="CATV" {{ old('category') === 'CATV' ? 'selected' : '' }}>CATV</option>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1.5">Deskripsi</label>
                    <input type="text" name="description" value="{{ old('description') }}"
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                           placeholder="Keterangan opsional">
                </div>
            </div>
            <div class="mt-4 flex justify-end gap-3">
                <button type="button" @click="showAdd = false" class="px-4 py-2 bg-white text-gray-600 text-sm border border-gray-300 rounded-lg hover:bg-gray-50">Batal</button>
                <button type="submit" class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-lg hover:bg-blue-700">
                    <i class="fas fa-save"></i> Simpan
                </button>
            </div>
        </form>
    </div>

    {{-- Table --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <div class="px-5 py-4 border-b border-gray-100">
            <h3 class="font-semibold text-gray-800">Daftar Jenis Modem <span class="text-gray-400 font-normal text-sm">({{ $modemTypes->count() }} item)</span></h3>
        </div>
        @if($modemTypes->isEmpty())
        <div class="p-10 text-center text-gray-400">
            <i class="fas fa-router text-4xl mb-3 block"></i>
            <p class="text-sm">Belum ada jenis modem. Klik <strong>Tambah Jenis Modem</strong> untuk menambahkan.</p>
        </div>
        @else
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead>
                    <tr class="border-b border-gray-100 bg-gray-50">
                        <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">#</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Brand</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Model</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Kategori</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Deskripsi</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Pelanggan</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Status</th>
                        <th class="px-4 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                    @foreach($modemTypes as $mt)
                    <tr class="hover:bg-gray-50" x-show="editId !== {{ $mt->id }}">
                        <td class="px-4 py-3 text-sm text-gray-400">{{ $loop->iteration }}</td>
                        <td class="px-4 py-3 text-sm font-semibold text-gray-800">{{ $mt->brand }}</td>
                        <td class="px-4 py-3 text-sm text-gray-700 font-mono">{{ $mt->model }}</td>
                        <td class="px-4 py-3">
                            @php
                                $catColor = ['ONT' => 'blue', 'CPE' => 'green', 'Router' => 'purple', 'CATV' => 'orange'][$mt->category] ?? 'gray';
                            @endphp
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-{{ $catColor }}-100 text-{{ $catColor }}-700">
                                {{ $mt->category }}
                            </span>
                        </td>
                        <td class="px-4 py-3 text-sm text-gray-500">{{ $mt->description ?: '—' }}</td>
                        <td class="px-4 py-3 text-sm text-gray-600">{{ $mt->customers()->count() }}</td>
                        <td class="px-4 py-3">
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium {{ $mt->is_active ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-500' }}">
                                {{ $mt->is_active ? 'Aktif' : 'Nonaktif' }}
                            </span>
                        </td>
                        <td class="px-4 py-3">
                            <div class="flex items-center gap-2 justify-end">
                                <button @click="editId = {{ $mt->id }}; editData = {{ json_encode(['brand' => $mt->brand, 'model' => $mt->model, 'category' => $mt->category, 'description' => $mt->description, 'is_active' => $mt->is_active]) }}"
                                        class="text-xs text-blue-500 hover:text-blue-700 px-2 py-1 rounded hover:bg-blue-50">
                                    <i class="fas fa-edit"></i>
                                </button>
                                <form method="POST" action="{{ route('modem-types.destroy', $mt) }}"
                                      onsubmit="return confirm('Hapus jenis modem {{ $mt->brand }} {{ $mt->model }}?')">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="text-xs text-red-400 hover:text-red-600 px-2 py-1 rounded hover:bg-red-50">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                    {{-- Edit row --}}
                    <tr x-show="editId === {{ $mt->id }}" class="bg-blue-50">
                        <td colspan="8" class="px-4 py-3">
                            <form method="POST" action="{{ route('modem-types.update', $mt) }}">
                                @csrf @method('PUT')
                                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 items-end">
                                    <div>
                                        <label class="block text-xs font-semibold text-gray-600 mb-1">Brand</label>
                                        <input type="text" name="brand" :value="editData.brand" required
                                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                                    </div>
                                    <div>
                                        <label class="block text-xs font-semibold text-gray-600 mb-1">Model</label>
                                        <input type="text" name="model" :value="editData.model" required
                                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                                    </div>
                                    <div>
                                        <label class="block text-xs font-semibold text-gray-600 mb-1">Kategori</label>
                                        <select name="category" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                                            <option value="ONT" :selected="editData.category==='ONT'">ONT</option>
                                            <option value="CPE" :selected="editData.category==='CPE'">CPE</option>
                                            <option value="Router" :selected="editData.category==='Router'">Router</option>
                                            <option value="CATV" :selected="editData.category==='CATV'">CATV</option>
                                        </select>
                                    </div>
                                    <div>
                                        <label class="block text-xs font-semibold text-gray-600 mb-1">Deskripsi</label>
                                        <input type="text" name="description" :value="editData.description"
                                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                                    </div>
                                    <div class="flex items-center gap-3">
                                        <label class="flex items-center gap-2 text-sm">
                                            <input type="checkbox" name="is_active" value="1" :checked="editData.is_active" class="rounded">
                                            <span class="text-gray-600">Aktif</span>
                                        </label>
                                        <button type="submit" class="px-3 py-2 bg-blue-600 text-white text-xs font-medium rounded-lg hover:bg-blue-700">
                                            <i class="fas fa-save mr-1"></i>Simpan
                                        </button>
                                        <button type="button" @click="editId = null" class="px-3 py-2 bg-white text-gray-600 text-xs border border-gray-300 rounded-lg hover:bg-gray-50">
                                            Batal
                                        </button>
                                    </div>
                                </div>
                            </form>
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @endif
    </div>

</div>
@endsection
