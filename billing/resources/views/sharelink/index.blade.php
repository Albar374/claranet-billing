@extends('layouts.app')

@section('content')
<div class="space-y-5">
    {{-- Header --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <h1 class="text-xl font-bold text-gray-800 flex items-center gap-2">
                    <i class="fas fa-link text-blue-500"></i> Sharelink
                </h1>
                <p class="text-sm text-gray-500 mt-1">Kumpulan tombol custom yang bisa di-share publik (style "linktree").</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <button type="button" onclick="openAddModal()" class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white text-sm font-medium rounded-lg">
                    <i class="fas fa-plus"></i> Tambah Tombol
                </button>
                <a href="{{ $publicUrl }}" target="_blank" class="inline-flex items-center gap-2 px-4 py-2 bg-white border border-gray-300 hover:bg-gray-50 text-gray-700 text-sm font-medium rounded-lg">
                    <i class="fas fa-eye"></i> Preview
                </a>
            </div>
        </div>
    </div>

    {{-- Link Public + Copy --}}
    <div class="bg-gradient-to-br from-blue-50 to-indigo-50 border border-blue-200 rounded-xl p-4">
        <p class="text-xs font-semibold text-blue-700 uppercase mb-2"><i class="fas fa-share-alt mr-1"></i> Link Publik (bagikan ke mana saja)</p>
        <div class="flex items-center gap-2">
            <input type="text" id="public-url" readonly value="{{ $publicUrl }}"
                   class="flex-1 px-3 py-2 bg-white border border-blue-200 rounded-lg text-sm font-mono text-blue-700 focus:outline-none focus:ring-2 focus:ring-blue-300">
            <button type="button" onclick="copyPublicUrl()" id="copy-btn"
                    class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white text-sm font-medium rounded-lg whitespace-nowrap inline-flex items-center gap-2">
                <i class="fas fa-copy"></i> <span id="copy-text">Salin</span>
            </button>
        </div>
    </div>

    {{-- Pengaturan Halaman --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5">
        <h3 class="text-sm font-semibold text-gray-800 mb-3 flex items-center gap-2">
            <i class="fas fa-sliders text-gray-400"></i> Pengaturan Halaman Publik
        </h3>
        <form method="POST" action="{{ route('lp.sharelink.settings') }}" enctype="multipart/form-data" class="space-y-4">
            @csrf
            <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs text-gray-600 mb-1.5">Judul Halaman</label>
                    <input type="text" name="sharelink_title" value="{{ $pageTitle }}" maxlength="150"
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm">
                </div>
                <div>
                    <label class="block text-xs text-gray-600 mb-1.5">Sub-judul / Deskripsi</label>
                    <input type="text" name="sharelink_subtitle" value="{{ $pageSubtitle }}" maxlength="300"
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm">
                </div>
            </div>

            {{-- Logo Upload --}}
            <div>
                <label class="block text-xs text-gray-600 mb-1.5">Logo Halaman <span class="text-gray-400">(opsional, max 2MB, format JPG/PNG/WEBP/SVG)</span></label>
                <div class="flex items-start gap-4">
                    <div class="shrink-0">
                        @if($pageLogo)
                            <div class="relative w-24 h-24 rounded-full overflow-hidden border-2 border-gray-200 bg-gray-50">
                                <img src="{{ asset('storage/' . $pageLogo) }}" alt="Logo" class="w-full h-full object-cover">
                            </div>
                        @else
                            <div class="w-24 h-24 rounded-full border-2 border-dashed border-gray-300 bg-gray-50 flex items-center justify-center text-gray-300">
                                <i class="fas fa-image text-2xl"></i>
                            </div>
                        @endif
                    </div>
                    <div class="flex-1 space-y-2">
                        <input type="file" name="logo" accept="image/*"
                               class="block w-full text-sm text-gray-600 file:mr-3 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-sm file:font-medium file:bg-blue-50 file:text-blue-700 hover:file:bg-blue-100">
                        @if($pageLogo)
                            <label class="flex items-center gap-2 cursor-pointer">
                                <input type="checkbox" name="remove_logo" value="1" class="rounded">
                                <span class="text-xs text-red-600">Hapus logo saat ini</span>
                            </label>
                        @endif
                        <p class="text-[11px] text-gray-400">Logo bulat (akan di-crop circular). Rekomendasi: gambar persegi 256×256px atau lebih besar.</p>
                    </div>
                </div>
            </div>

            <div class="flex justify-end">
                <button type="submit" class="px-4 py-2 bg-gray-800 hover:bg-gray-900 text-white text-sm font-medium rounded-lg">
                    <i class="fas fa-save mr-1"></i> Simpan
                </button>
            </div>
        </form>
    </div>

    {{-- Daftar Tombol --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
        <div class="px-5 py-3 border-b border-gray-100 flex items-center justify-between">
            <h3 class="text-sm font-semibold text-gray-800">Daftar Tombol ({{ $links->count() }})</h3>
            <span class="text-xs text-gray-400">Drag & drop untuk ubah urutan</span>
        </div>
        @if($links->isEmpty())
            <div class="px-5 py-16 text-center text-gray-400">
                <i class="fas fa-link-slash text-4xl mb-3 opacity-30"></i>
                <p class="text-sm">Belum ada tombol. Klik "Tambah Tombol" untuk mulai.</p>
            </div>
        @else
            <div id="sharelink-list" class="divide-y divide-gray-100">
                @foreach($links as $link)
                    @php
                        $colorMap = [
                            'blue' => 'bg-blue-100 text-blue-600', 'green' => 'bg-green-100 text-green-600',
                            'red' => 'bg-red-100 text-red-600', 'yellow' => 'bg-yellow-100 text-yellow-600',
                            'purple' => 'bg-purple-100 text-purple-600', 'pink' => 'bg-pink-100 text-pink-600',
                            'indigo' => 'bg-indigo-100 text-indigo-600', 'sky' => 'bg-sky-100 text-sky-600',
                            'emerald' => 'bg-emerald-100 text-emerald-600', 'amber' => 'bg-amber-100 text-amber-600',
                            'rose' => 'bg-rose-100 text-rose-600', 'teal' => 'bg-teal-100 text-teal-600',
                            'gray' => 'bg-gray-100 text-gray-600',
                        ];
                        $colorClass = $colorMap[$link->color] ?? 'bg-gray-100 text-gray-500';
                    @endphp
                    <div class="px-5 py-3 flex items-center gap-3 hover:bg-gray-50 cursor-move" data-id="{{ $link->id }}">
                        <i class="fas fa-grip-vertical text-gray-300 text-sm"></i>
                        <div class="w-10 h-10 {{ $colorClass }} rounded-lg flex items-center justify-center shrink-0">
                            <i class="{{ $link->icon ?: 'fas fa-link' }}"></i>
                        </div>
                        <div class="flex-1 min-w-0">
                            <p class="text-sm font-medium text-gray-800 truncate">{{ $link->label }}</p>
                            <p class="text-xs text-gray-500 truncate">{{ $link->url }}</p>
                        </div>
                        <div class="flex items-center gap-2 shrink-0">
                            @if(!$link->is_active)
                                <span class="px-2 py-0.5 bg-gray-100 text-gray-500 rounded-full text-[10px] uppercase">Nonaktif</span>
                            @endif
                            @if($link->target_blank)
                                <span class="text-gray-400" title="Buka di tab baru"><i class="fas fa-external-link-alt text-xs"></i></span>
                            @endif
                            <button type="button"
                                onclick='openEditModal(@json($link))'
                                class="p-1.5 text-gray-400 hover:text-blue-600 rounded-lg hover:bg-blue-50">
                                <i class="fas fa-edit text-xs"></i>
                            </button>
                            <form method="POST" action="{{ route('lp.sharelink.destroy', $link) }}"
                                  onsubmit="return confirm('Hapus tombol &quot;{{ $link->label }}&quot;?')">
                                @csrf @method('DELETE')
                                <button type="submit" class="p-1.5 text-gray-400 hover:text-red-600 rounded-lg hover:bg-red-50">
                                    <i class="fas fa-trash text-xs"></i>
                                </button>
                            </form>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</div>

{{-- Modal Add/Edit --}}
<div id="link-modal" class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-xl shadow-xl w-full max-w-md">
        <div class="p-5 border-b flex items-center justify-between">
            <h3 id="modal-title" class="font-bold text-gray-800">Tambah Tombol</h3>
            <button onclick="closeModal()" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
        </div>
        <form id="link-form" method="POST" action="{{ route('lp.sharelink.store') }}" class="p-5 space-y-4">
            @csrf
            <input type="hidden" name="_method" id="form-method" value="">
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1.5">Nama Tombol <span class="text-red-500">*</span></label>
                <input type="text" name="label" id="f-label" required maxlength="100" placeholder="Contoh: WhatsApp CS"
                       class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm">
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1.5">URL Tujuan <span class="text-red-500">*</span></label>
                <input type="text" name="url" id="f-url" required maxlength="500" placeholder="https://wa.me/628xxx atau https://..."
                       class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm">
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1.5">Icon (Font Awesome class)</label>
                <input type="text" name="icon" id="f-icon" maxlength="80" placeholder="Contoh: fa-brands fa-whatsapp"
                       class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono">
                <p class="text-[11px] text-gray-400 mt-1">Lihat: <a href="https://fontawesome.com/icons" target="_blank" class="text-blue-500 hover:underline">fontawesome.com/icons</a></p>
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1.5">Warna</label>
                <select name="color" id="f-color" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white">
                    <option value="">Default (abu-abu)</option>
                    @foreach(['blue'=>'Biru','green'=>'Hijau','red'=>'Merah','yellow'=>'Kuning','purple'=>'Ungu','pink'=>'Pink','indigo'=>'Indigo','sky'=>'Sky','emerald'=>'Emerald','amber'=>'Amber','rose'=>'Rose','teal'=>'Teal','gray'=>'Abu'] as $v=>$lbl)
                        <option value="{{ $v }}">{{ $lbl }}</option>
                    @endforeach
                </select>
            </div>
            <div class="flex items-center gap-4">
                <label class="flex items-center gap-2">
                    <input type="hidden" name="target_blank" value="0">
                    <input type="checkbox" name="target_blank" id="f-target" value="1" checked class="rounded">
                    <span class="text-sm text-gray-700">Buka di tab baru</span>
                </label>
                <label class="flex items-center gap-2">
                    <input type="hidden" name="is_active" value="0">
                    <input type="checkbox" name="is_active" id="f-active" value="1" checked class="rounded">
                    <span class="text-sm text-gray-700">Aktif</span>
                </label>
            </div>
            <div class="flex gap-3 pt-2">
                <button type="button" onclick="closeModal()" class="flex-1 px-4 py-2 border border-gray-300 rounded-lg text-sm font-medium">Batal</button>
                <button type="submit" class="flex-1 bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-lg text-sm font-medium">
                    <i class="fas fa-save mr-1"></i> Simpan
                </button>
            </div>
        </form>
    </div>
</div>

<script>
function openAddModal() {
    document.getElementById('modal-title').textContent = 'Tambah Tombol';
    document.getElementById('link-form').action = '{{ route('lp.sharelink.store') }}';
    document.getElementById('form-method').value = '';
    document.getElementById('f-label').value = '';
    document.getElementById('f-url').value = '';
    document.getElementById('f-icon').value = '';
    document.getElementById('f-color').value = '';
    document.getElementById('f-target').checked = true;
    document.getElementById('f-active').checked = true;
    document.getElementById('link-modal').classList.remove('hidden');
}
function openEditModal(link) {
    document.getElementById('modal-title').textContent = 'Edit Tombol';
    document.getElementById('link-form').action = '{{ url('lp/sharelink') }}/' + link.id;
    document.getElementById('form-method').value = 'PUT';
    document.getElementById('f-label').value = link.label || '';
    document.getElementById('f-url').value   = link.url   || '';
    document.getElementById('f-icon').value  = link.icon  || '';
    document.getElementById('f-color').value = link.color || '';
    document.getElementById('f-target').checked = !!link.target_blank;
    document.getElementById('f-active').checked = !!link.is_active;
    document.getElementById('link-modal').classList.remove('hidden');
}
function closeModal() {
    document.getElementById('link-modal').classList.add('hidden');
}

function copyPublicUrl() {
    const inp = document.getElementById('public-url');
    inp.select();
    inp.setSelectionRange(0, 99999);
    navigator.clipboard.writeText(inp.value).then(() => {
        const txt = document.getElementById('copy-text');
        txt.textContent = 'Tersalin!';
        setTimeout(() => { txt.textContent = 'Salin'; }, 2000);
    });
}

// Drag & drop reorder pakai SortableJS (CDN). Load on demand.
(function () {
    const list = document.getElementById('sharelink-list');
    if (!list) return;
    const script = document.createElement('script');
    script.src = 'https://cdn.jsdelivr.net/npm/sortablejs@1.15.2/Sortable.min.js';
    script.onload = function () {
        Sortable.create(list, {
            handle: '.fa-grip-vertical',
            animation: 150,
            onEnd: function () {
                const ids = Array.from(list.querySelectorAll('[data-id]')).map(el => el.dataset.id);
                fetch('{{ route('lp.sharelink.reorder') }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    },
                    body: JSON.stringify({ ids: ids })
                }).catch(() => {});
            }
        });
    };
    document.body.appendChild(script);
})();
</script>
@endsection
