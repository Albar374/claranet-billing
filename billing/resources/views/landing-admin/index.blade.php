@extends('layouts.app')
@section('title', 'Landing Page')
@section('breadcrumb')
<span class="text-gray-600"><i class="fas fa-globe mr-1"></i> Landing Page</span>
@endsection

@section('content')
<div class="space-y-5">

    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Landing Page</h1>
            <p class="text-gray-500 text-sm mt-1">Kelola slider hero yang tampil di halaman utama</p>
        </div>
        <div class="flex items-center gap-2">
            <a href="{{ route('landing') }}" target="_blank"
               class="inline-flex items-center gap-2 px-4 py-2 bg-gray-100 text-gray-700 text-sm font-medium rounded-xl hover:bg-gray-200 transition-colors">
                <i class="fas fa-external-link-alt text-xs"></i> Lihat Landing Page
            </a>
            <button onclick="openAddSlide()"
                    class="inline-flex items-center gap-2 px-4 py-2.5 bg-blue-600 text-white text-sm font-semibold rounded-xl hover:bg-blue-700 transition-colors">
                <i class="fas fa-plus"></i> Tambah Slide
            </button>
        </div>
    </div>

    @if(session('success'))
    <div class="px-4 py-2.5 bg-green-50 border border-green-200 text-green-700 text-sm rounded-xl flex items-center gap-2">
        <i class="fas fa-check-circle"></i> {{ session('success') }}
    </div>
    @endif
    @if(session('error'))
    <div class="px-4 py-2.5 bg-red-50 border border-red-200 text-red-700 text-sm rounded-xl flex items-center gap-2">
        <i class="fas fa-exclamation-circle"></i> {{ session('error') }}
    </div>
    @endif

    {{-- Slide List --}}
    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
        <div class="px-5 py-3.5 border-b border-gray-100 flex items-center justify-between">
            <p class="text-sm font-semibold text-gray-700"><i class="fas fa-images mr-2 text-blue-500"></i>Daftar Slide ({{ $slides->count() }})</p>
            <p class="text-xs text-gray-400">Drag untuk mengubah urutan</p>
        </div>

        @if($slides->isEmpty())
        <div class="px-5 py-12 text-center text-gray-400">
            <i class="fas fa-photo-film text-4xl mb-3 block text-gray-200"></i>
            Belum ada slide. Tambahkan slide pertama Anda.
        </div>
        @else
        <ul id="slide-list" class="divide-y divide-gray-50">
            @foreach($slides as $slide)
            <li class="flex items-center gap-4 px-5 py-4 hover:bg-gray-50 transition-colors" data-id="{{ $slide->id }}">
                {{-- Drag handle --}}
                <span class="cursor-grab text-gray-300 hover:text-gray-500 shrink-0 drag-handle">
                    <i class="fas fa-grip-vertical"></i>
                </span>

                {{-- Preview --}}
                <div class="w-24 h-14 rounded-xl overflow-hidden shrink-0 flex items-center justify-center text-white text-xs font-bold"
                     style="background:{{ $slide->bg_color ?? '#1d4ed8' }}">
                    @if($slide->image)
                    <img src="{{ storage_url($slide->image) }}" alt="{{ $slide->title }}"
                         class="w-full h-full object-cover">
                    @else
                    <i class="fas fa-image text-2xl opacity-50"></i>
                    @endif
                </div>

                {{-- Info --}}
                <div class="flex-1 min-w-0">
                    <p class="font-semibold text-gray-800 text-sm truncate">{{ $slide->title ?: '(Tanpa judul)' }}</p>
                    <p class="text-xs text-gray-400 truncate mt-0.5">{{ $slide->subtitle }}</p>
                    @if($slide->button_text)
                    <span class="inline-block mt-1 text-[10px] bg-blue-50 text-blue-600 px-2 py-0.5 rounded-lg">
                        <i class="fas fa-arrow-right mr-1"></i>{{ $slide->button_text }}
                    </span>
                    @endif
                </div>

                {{-- Status --}}
                <div class="shrink-0 flex flex-col gap-1 items-end">
                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs font-medium {{ $slide->is_active ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-500' }}">
                        <span class="w-1.5 h-1.5 rounded-full {{ $slide->is_active ? 'bg-green-500' : 'bg-gray-400' }}"></span>
                        {{ $slide->is_active ? 'Aktif' : 'Nonaktif' }}
                    </span>
                    @if($slide->show_in_app)
                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs font-medium bg-blue-50 text-blue-600">
                        <i class="fas fa-mobile-alt"></i> App
                    </span>
                    @endif
                </div>

                {{-- Actions --}}
                <div class="flex items-center gap-1.5 shrink-0">
                    <button onclick="openEditSlide({{ $slide->id }})"
                            class="px-3 py-1.5 text-xs bg-gray-100 text-gray-600 rounded-lg hover:bg-blue-50 hover:text-blue-600 transition-colors">
                        <i class="fas fa-edit"></i>
                    </button>
                    <form method="POST" action="{{ route('landing-admin.destroy', $slide) }}"
                          onsubmit="return confirm('Hapus slide ini?')">
                        @csrf @method('DELETE')
                        <button type="submit"
                                class="px-3 py-1.5 text-xs bg-red-50 text-red-500 rounded-lg hover:bg-red-100 transition-colors">
                            <i class="fas fa-trash"></i>
                        </button>
                    </form>
                </div>
            </li>
            @endforeach
        </ul>
        @endif
    </div>

</div>

{{-- ═══ MODAL TAMBAH / EDIT SLIDE ═══ --}}
<div id="modal-slide" class="hidden fixed inset-0 flex items-center justify-center p-4" style="z-index:9999;background:rgba(0,0,0,0.55)">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-3xl max-h-[92vh] flex flex-col">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100 shrink-0">
            <h3 id="slide-modal-title" class="font-bold text-gray-800 text-base">
                <i class="fas fa-photo-film mr-2 text-blue-500"></i>Tambah Slide
            </h3>
            <button onclick="closeSlideModal()" class="text-gray-400 hover:text-gray-600 w-8 h-8 flex items-center justify-center rounded-lg hover:bg-gray-100">
                <i class="fas fa-times"></i>
            </button>
        </div>

        <div class="overflow-y-auto flex-1">
        <form id="slide-form" method="POST" enctype="multipart/form-data" class="p-6">
            @csrf
            <span id="slide-method"></span>
            <input type="hidden" name="remove_image" id="sf_remove_image" value="0">

            <div class="grid grid-cols-1 md:grid-cols-2 gap-x-6 gap-y-4">

                {{-- Kolom kiri: gambar --}}
                <div class="md:row-span-5 flex flex-col gap-3">
                    <label class="block text-xs font-semibold text-gray-600">
                        Gambar Slide <span class="text-gray-400 font-normal">(opsional, max 4MB)</span>
                    </label>

                    {{-- Drop zone --}}
                    <div class="relative rounded-xl overflow-hidden border-2 border-dashed border-gray-300 bg-gray-50 flex flex-col items-center justify-center"
                         style="min-height:220px" id="sf_dropzone">
                        <img id="sf_img_preview" class="hidden absolute inset-0 w-full h-full object-cover">
                        <div id="sf_img_placeholder" class="flex flex-col items-center gap-2 text-gray-400 py-6 px-4 text-center">
                            <i class="fas fa-image text-4xl"></i>
                            <span class="text-sm">Klik atau seret gambar ke sini</span>
                            <span class="text-xs text-gray-300">JPG / PNG / WebP</span>
                        </div>
                        <input type="file" name="image" id="sf_image" accept="image/*" class="absolute inset-0 opacity-0 cursor-pointer"
                               onchange="previewSlideImage(this)">
                    </div>

                    {{-- Aksi gambar --}}
                    <div class="flex gap-2">
                        <label class="flex-1 flex items-center justify-center gap-1.5 px-3 py-2 bg-blue-50 text-blue-700 text-xs font-medium rounded-xl cursor-pointer hover:bg-blue-100 transition-colors">
                            <i class="fas fa-upload"></i> Ganti Gambar
                            <input type="file" name="image" accept="image/*" class="hidden" onchange="previewSlideImage(this)">
                        </label>
                        <button type="button" id="sf_remove_btn"
                                onclick="removeSlideImage()"
                                class="hidden flex-1 flex items-center justify-center gap-1.5 px-3 py-2 bg-red-50 text-red-600 text-xs font-medium rounded-xl hover:bg-red-100 transition-colors">
                            <i class="fas fa-trash-alt"></i> Hapus Gambar
                        </button>
                    </div>

                    {{-- Warna latar --}}
                    <div>
                        <label class="block text-xs font-semibold text-gray-600 mb-1.5">
                            Warna Latar <span class="text-gray-400 font-normal">(dipakai jika tanpa gambar)</span>
                        </label>
                        <div class="flex items-center gap-2">
                            <input type="color" name="bg_color" id="sf_bg_color" value="#1d4ed8"
                                   class="w-10 h-10 rounded-lg border border-gray-200 cursor-pointer p-0.5 shrink-0">
                            <input type="text" id="sf_bg_color_text" value="#1d4ed8" maxlength="20"
                                   oninput="document.getElementById('sf_bg_color').value=this.value"
                                   class="flex-1 px-3 py-2.5 border border-gray-300 rounded-xl text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-500">
                        </div>
                    </div>
                </div>

                {{-- Kolom kanan: field teks --}}
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1.5">Judul Slide</label>
                    <input type="text" name="title" id="sf_title" maxlength="200"
                           placeholder="Contoh: Internet Cepat untuk Semua"
                           class="w-full px-3 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1.5">Subtitle</label>
                    <textarea name="subtitle" id="sf_subtitle" maxlength="300" rows="2"
                              placeholder="Contoh: Koneksi fiber optik terpercaya"
                              class="w-full px-3 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 resize-none"></textarea>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1.5">Teks Tombol</label>
                    <input type="text" name="button_text" id="sf_btn_text" maxlength="60"
                           placeholder="Contoh: Daftar Sekarang"
                           class="w-full px-3 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1.5">URL Tombol</label>
                    <input type="text" name="button_url" id="sf_btn_url" maxlength="300"
                           placeholder="Contoh: /portal atau https://..."
                           class="w-full px-3 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div class="flex gap-3">
                    <div class="flex-1">
                        <label class="block text-xs font-semibold text-gray-600 mb-1.5">Urutan</label>
                        <input type="number" name="order" id="sf_order" min="0" value="0"
                               class="w-full px-3 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                    <div class="flex items-end pb-0.5">
                        <div class="flex flex-col gap-2">
                            <label class="flex items-center gap-2 px-4 py-2.5 bg-gray-50 border border-gray-200 rounded-xl cursor-pointer hover:bg-gray-100">
                                <input type="checkbox" name="is_active" id="sf_active" value="1" checked class="w-4 h-4 text-blue-600 rounded">
                                <span class="text-sm font-medium text-gray-700 whitespace-nowrap">Slide Aktif</span>
                            </label>
                            <label class="flex items-center gap-2 px-4 py-2.5 bg-green-50 border border-green-200 rounded-xl cursor-pointer hover:bg-green-100">
                                <input type="checkbox" name="show_in_app" id="sf_show_in_app" value="1" checked class="w-4 h-4 text-green-600 rounded">
                                <span class="text-sm font-medium text-gray-700 whitespace-nowrap"><i class="fas fa-mobile-alt text-green-500 mr-1"></i>Tampil di App</span>
                            </label>
                        </div>
                    </div>
                </div>

            </div>{{-- /grid --}}

            <div class="flex justify-end gap-2 pt-5 mt-2 border-t border-gray-100">
                <button type="button" onclick="closeSlideModal()"
                        class="px-5 py-2.5 text-sm text-gray-600 bg-gray-100 rounded-xl hover:bg-gray-200 font-medium">Batal</button>
                <button type="submit" id="sf_submit"
                        class="px-7 py-2.5 text-sm text-white bg-blue-600 rounded-xl hover:bg-blue-700 font-semibold">
                    <i class="fas fa-save mr-1.5"></i>Simpan
                </button>
            </div>
        </form>
        </div>
    </div>
</div>

@push('scripts')
<script>
const SLIDES = @json($slides->keyBy('id')->map(fn($s) => array_merge($s->toArray(), [
    'image_url' => $s->image ? storage_url($s->image) : null,
])));
const SLIDE_UPDATE_ROUTES = {
    @foreach($slides as $s)
    {{ $s->id }}: '{{ route('landing-admin.update', $s) }}',
    @endforeach
};

function _setSlideImage(src) {
    const preview     = document.getElementById('sf_img_preview');
    const placeholder = document.getElementById('sf_img_placeholder');
    const removeBtn   = document.getElementById('sf_remove_btn');
    if (src) {
        preview.src = src;
        preview.classList.remove('hidden');
        placeholder.classList.add('hidden');
        removeBtn.classList.remove('hidden');
    } else {
        preview.src = '';
        preview.classList.add('hidden');
        placeholder.classList.remove('hidden');
        removeBtn.classList.add('hidden');
    }
}

function openAddSlide() {
    document.getElementById('slide-modal-title').innerHTML = '<i class="fas fa-photo-film mr-2 text-blue-500"></i>Tambah Slide';
    document.getElementById('slide-form').action       = '{{ route('landing-admin.store') }}';
    document.getElementById('slide-method').innerHTML  = '';
    document.getElementById('sf_title').value          = '';
    document.getElementById('sf_subtitle').value       = '';
    document.getElementById('sf_btn_text').value       = '';
    document.getElementById('sf_btn_url').value        = '';
    document.getElementById('sf_bg_color').value       = '#1d4ed8';
    document.getElementById('sf_bg_color_text').value  = '#1d4ed8';
    document.getElementById('sf_order').value          = '{{ $slides->count() }}';
    document.getElementById('sf_active').checked       = true;
    document.getElementById('sf_remove_image').value   = '0';
    document.querySelectorAll('input[name="image"]').forEach(el => el.value = '');
    _setSlideImage(null);
    document.getElementById('modal-slide').classList.remove('hidden');
}

function openEditSlide(id) {
    const s = SLIDES[id];
    if (!s) return;
    document.getElementById('slide-modal-title').innerHTML = '<i class="fas fa-edit mr-2 text-blue-500"></i>Edit Slide';
    document.getElementById('slide-form').action       = SLIDE_UPDATE_ROUTES[id];
    document.getElementById('slide-method').innerHTML  = '<input type="hidden" name="_method" value="PUT">';
    document.getElementById('sf_title').value          = s.title       || '';
    document.getElementById('sf_subtitle').value       = s.subtitle    || '';
    document.getElementById('sf_btn_text').value       = s.button_text || '';
    document.getElementById('sf_btn_url').value        = s.button_url  || '';
    document.getElementById('sf_bg_color').value       = s.bg_color    || '#1d4ed8';
    document.getElementById('sf_bg_color_text').value  = s.bg_color    || '#1d4ed8';
    document.getElementById('sf_order').value          = s.order       ?? 0;
    document.getElementById('sf_active').checked       = !!s.is_active;
    document.getElementById('sf_show_in_app').checked  = s.show_in_app !== false;
    document.getElementById('sf_remove_image').value   = '0';
    document.querySelectorAll('input[name="image"]').forEach(el => el.value = '');
    _setSlideImage(s.image_url || null);
    document.getElementById('modal-slide').classList.remove('hidden');
}

function closeSlideModal() {
    document.getElementById('modal-slide').classList.add('hidden');
}

function previewSlideImage(input) {
    const file = input.files[0];
    if (!file) return;
    // Copy file to main hidden input so form submits it
    const dt = new DataTransfer();
    dt.items.add(file);
    document.getElementById('sf_image').files = dt.files;
    document.getElementById('sf_remove_image').value = '0';
    const reader = new FileReader();
    reader.onload = e => _setSlideImage(e.target.result);
    reader.readAsDataURL(file);
}

function removeSlideImage() {
    document.getElementById('sf_remove_image').value = '1';
    document.querySelectorAll('input[name="image"]').forEach(el => el.value = '');
    _setSlideImage(null);
}

// Sync color picker ↔ text input
document.getElementById('sf_bg_color').addEventListener('input', function() {
    document.getElementById('sf_bg_color_text').value = this.value;
});

// Drag-to-reorder (SortableJS-free simple drag)
(function () {
    const list = document.getElementById('slide-list');
    if (!list) return;
    let dragging = null;

    list.querySelectorAll('li').forEach(li => {
        li.setAttribute('draggable', 'true');
        li.addEventListener('dragstart', e => { dragging = li; li.style.opacity = '0.5'; });
        li.addEventListener('dragend',   e => { dragging = null; li.style.opacity = ''; saveOrder(); });
        li.addEventListener('dragover',  e => {
            e.preventDefault();
            const rect = li.getBoundingClientRect();
            const mid  = rect.top + rect.height / 2;
            if (e.clientY < mid) list.insertBefore(dragging, li);
            else list.insertBefore(dragging, li.nextSibling);
        });
    });

    function saveOrder() {
        const ids = [...list.querySelectorAll('li')].map(li => li.dataset.id);
        fetch('{{ route('landing-admin.reorder') }}', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
            body: JSON.stringify({ ids })
        });
    }
})();
</script>
@endpush
@endsection
