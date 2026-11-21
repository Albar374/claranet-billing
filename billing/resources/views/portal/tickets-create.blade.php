@extends('portal.layout')
@section('title', 'Buat Tiket')

@section('content')
<div class="space-y-4">

    {{-- Header --}}
    <div class="flex items-center gap-3">
        <a href="{{ route('pelanggan.tickets') }}"
           class="w-9 h-9 bg-white rounded-xl border border-gray-200 flex items-center justify-center text-gray-500 hover:bg-gray-50 transition-colors shrink-0">
            <i class="fas fa-arrow-left text-sm"></i>
        </a>
        <div>
            <h2 class="text-base font-bold text-gray-800">Buat Tiket Gangguan</h2>
            <p class="text-xs text-gray-400">Laporkan masalah koneksi Anda</p>
        </div>
    </div>

    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5">
        <form method="POST" action="{{ route('pelanggan.tickets.store') }}" class="space-y-4">
            @csrf

            {{-- Jenis Gangguan --}}
            @if($complaintTypes->isNotEmpty())
            <div>
                <label class="block text-xs font-semibold text-gray-600 mb-1.5">Jenis Gangguan</label>
                <select name="complaint_type_id"
                        class="w-full px-3 py-2.5 border border-gray-200 rounded-xl text-sm text-gray-700 focus:outline-none focus:ring-2 focus:ring-red-400 bg-white">
                    <option value="">-- Pilih Jenis Gangguan --</option>
                    @foreach($complaintTypes as $ct)
                    <option value="{{ $ct->id }}" {{ old('complaint_type_id') == $ct->id ? 'selected' : '' }}>
                        {{ $ct->name }}
                    </option>
                    @endforeach
                </select>
                @error('complaint_type_id')
                <p class="text-xs text-red-500 mt-1">{{ $message }}</p>
                @enderror
            </div>
            @endif

            {{-- Judul --}}
            <div>
                <label class="block text-xs font-semibold text-gray-600 mb-1.5">
                    Judul Masalah <span class="text-red-500">*</span>
                </label>
                <input type="text" name="title" value="{{ old('title') }}" maxlength="200" required
                       placeholder="Contoh: Internet tidak bisa konek sejak pagi"
                       class="w-full px-3 py-2.5 border {{ $errors->has('title') ? 'border-red-400' : 'border-gray-200' }} rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-red-400">
                @error('title')
                <p class="text-xs text-red-500 mt-1">{{ $message }}</p>
                @enderror
            </div>

            {{-- Deskripsi --}}
            <div>
                <label class="block text-xs font-semibold text-gray-600 mb-1.5">
                    Deskripsi <span class="text-gray-400 font-normal">(opsional)</span>
                </label>
                <textarea name="description" rows="4" maxlength="2000"
                          placeholder="Jelaskan lebih detail masalah yang Anda alami..."
                          class="w-full px-3 py-2.5 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-red-400 resize-none">{{ old('description') }}</textarea>
                @error('description')
                <p class="text-xs text-red-500 mt-1">{{ $message }}</p>
                @enderror
            </div>

            {{-- Prioritas --}}
            <div>
                <label class="block text-xs font-semibold text-gray-600 mb-1.5">
                    Prioritas <span class="text-red-500">*</span>
                </label>
                <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
                    @foreach(['low' => ['label'=>'Rendah','color'=>'gray'], 'medium' => ['label'=>'Sedang','color'=>'blue'], 'high' => ['label'=>'Tinggi','color'=>'orange'], 'critical' => ['label'=>'Kritis','color'=>'red']] as $val => $opt)
                    @php $checked = old('priority', 'medium') === $val; @endphp
                    <label class="cursor-pointer">
                        <input type="radio" name="priority" value="{{ $val }}" class="sr-only peer" {{ $checked ? 'checked' : '' }}>
                        <div class="text-center py-2.5 px-3 rounded-xl border-2 text-xs font-semibold transition-colors
                                    {{ $checked ? 'border-red-400 bg-red-50 text-red-600' : 'border-gray-200 text-gray-500' }}
                                    peer-checked:border-red-400 peer-checked:bg-red-50 peer-checked:text-red-600
                                    hover:border-gray-300">
                            {{ $opt['label'] }}
                        </div>
                    </label>
                    @endforeach
                </div>
                @error('priority')
                <p class="text-xs text-red-500 mt-1">{{ $message }}</p>
                @enderror
            </div>

            {{-- Submit --}}
            <div class="flex gap-3 pt-2">
                <a href="{{ route('pelanggan.tickets') }}"
                   class="flex-1 py-2.5 text-center bg-gray-100 text-gray-600 text-sm font-medium rounded-xl hover:bg-gray-200 transition-colors">
                    Batal
                </a>
                <button type="submit"
                        class="flex-1 py-2.5 bg-red-500 text-white text-sm font-semibold rounded-xl hover:bg-red-600 transition-colors flex items-center justify-center gap-2">
                    <i class="fas fa-paper-plane text-xs"></i> Kirim Tiket
                </button>
            </div>
        </form>
    </div>

</div>
@endsection
