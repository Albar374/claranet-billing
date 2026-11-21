@extends('layouts.staff-portal', ['portal' => 'teknisi'])
@section('title', 'Detail Tiket Survei')
@section('header', $ticket->ticket_number)

@section('content')
@php
    $p = $ticket->prospect;
    $ktpUrl   = $p?->id_card_photo_url;   // accessor → /secure-file/...
    $houseUrl = $p?->house_photo_url;
    $surveyFields = [
        'survey_photo_odp'        => ['label' => 'Foto ODP',        'icon' => 'fa-code-branch', 'bg' => '#eef2ff', 'color' => '#4f46e5'],
        'survey_photo_jalur'      => ['label' => 'Foto Jalur',      'icon' => 'fa-route',       'bg' => '#eff6ff', 'color' => '#2563eb'],
        'survey_photo_rumah'      => ['label' => 'Foto Rumah',      'icon' => 'fa-house',       'bg' => '#fff7ed', 'color' => '#ea580c'],
        'survey_photo_output_odp' => ['label' => 'Foto Output ODP', 'icon' => 'fa-bolt',        'bg' => '#fefce8', 'color' => '#ca8a04'],
    ];
    $resultAction = route('teknisi.tickets.survey.result', $ticket->id) . $companyQuery;
@endphp

<div class="space-y-4 max-w-3xl mx-auto" x-data="surveyPhoto()">

    <div class="flex items-center justify-between gap-2">
        <a href="{{ route('teknisi.tickets.survey') }}" class="inline-flex items-center gap-1.5 px-3 py-2 bg-white border border-gray-200 text-gray-600 text-xs font-medium rounded-lg hover:bg-gray-50">
            <i class="fas fa-arrow-left"></i> Kembali
        </a>
        @if($ticket->surveyed_at)
            <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-green-100 text-green-700"><i class="fas fa-check-circle"></i> Selesai Survei</span>
        @else
            <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-yellow-100 text-yellow-700"><i class="fas fa-clock"></i> Belum Diisi</span>
        @endif
    </div>

    @if(session('success'))
    <div class="bg-green-50 border border-green-200 text-green-700 px-4 py-3 rounded-xl text-sm">{{ session('success') }}</div>
    @endif
    @if(session('error'))
    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-sm">{{ session('error') }}</div>
    @endif
    @if($errors->any())
    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-sm">
        @foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach
    </div>
    @endif

    {{-- Data calon pelanggan --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4">
        <h3 class="text-sm font-semibold text-gray-800 mb-3"><i class="fas fa-user mr-2 text-indigo-500"></i>Data Calon Pelanggan</h3>
        @if($p)
        <dl class="text-sm divide-y divide-gray-100">
            <div class="flex justify-between py-1.5"><dt class="text-gray-500">Nama</dt><dd class="text-gray-800 font-medium text-right">{{ $p->name }}</dd></div>
            <div class="flex justify-between py-1.5"><dt class="text-gray-500">WhatsApp</dt><dd class="text-gray-800 text-right">{{ $p->whatsapp ?? '—' }}</dd></div>
            <div class="flex justify-between py-1.5"><dt class="text-gray-500">Paket</dt><dd class="text-gray-800 text-right">{{ $p->package->name ?? '—' }}</dd></div>
            <div class="flex justify-between py-1.5"><dt class="text-gray-500">ODP</dt><dd class="text-gray-800 text-right">{{ $p->odp->name ?? '—' }}</dd></div>
            <div class="py-1.5"><dt class="text-gray-500 mb-1">Alamat</dt><dd class="text-gray-800">{{ $p->address ?? '—' }}</dd></div>
        </dl>

        {{-- Foto Pendaftaran (dari admin): KTP + Rumah --}}
        @if($ktpUrl || $houseUrl)
        <div class="pt-3 mt-2 border-t border-gray-100">
            <p class="text-xs text-gray-400 mb-2">Foto Pendaftaran (dari admin)</p>
            <div class="flex flex-wrap gap-2">
                @if($ktpUrl)
                <button type="button" @click="open('{{ $ktpUrl }}', 'Foto KTP', null, null)"
                        class="inline-flex items-center gap-1.5 px-3 py-2 bg-blue-50 text-blue-700 text-xs font-medium rounded-lg border border-blue-200 hover:bg-blue-100">
                    <i class="fas fa-id-card text-[11px]"></i> Foto KTP
                </button>
                @endif
                @if($houseUrl)
                <button type="button" @click="open('{{ $houseUrl }}', 'Foto Rumah', null, null)"
                        class="inline-flex items-center gap-1.5 px-3 py-2 bg-orange-50 text-orange-700 text-xs font-medium rounded-lg border border-orange-200 hover:bg-orange-100">
                    <i class="fas fa-house text-[11px]"></i> Foto Rumah
                </button>
                @endif
            </div>
        </div>
        @endif
        @else
        <p class="text-sm text-gray-400 italic">Data calon pelanggan tidak tersedia.</p>
        @endif
    </div>

    {{-- Preview Maps --}}
    @if($p && $p->latitude && $p->longitude)
    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
        <div class="px-4 py-3 border-b border-gray-100 flex items-center justify-between">
            <h3 class="text-sm font-semibold text-gray-800"><i class="fas fa-map-marked-alt mr-2 text-red-500"></i>Lokasi di Peta</h3>
            <a href="{{ $p->google_maps_link }}" target="_blank" class="text-xs text-indigo-600 hover:underline"><i class="fas fa-up-right-from-square mr-1"></i>Buka di Google Maps</a>
        </div>
        <iframe
            src="https://maps.google.com/maps?q={{ $p->latitude }},{{ $p->longitude }}&z=16&output=embed"
            class="w-full h-64 border-0" loading="lazy" referrerpolicy="no-referrer-when-downgrade"></iframe>
        <div class="px-4 py-2 text-xs text-gray-400"><i class="fas fa-map-pin mr-1"></i>{{ number_format($p->latitude, 6) }}, {{ number_format($p->longitude, 6) }}</div>
    </div>
    @endif

    {{-- Foto hasil survei --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4">
        <h3 class="text-sm font-semibold text-gray-800 mb-1"><i class="fas fa-clipboard-check mr-2 text-green-500"></i>Foto Hasil Survei</h3>
        <p class="text-xs text-gray-500 mb-3">Klik kotak untuk upload / ganti foto. Foto <span class="font-medium text-gray-700">otomatis tersimpan</span> setelah dipilih.</p>
        <div class="grid grid-cols-2 gap-3">
            @foreach($surveyFields as $field => $meta)
            @php $hasPhoto = (bool) $ticket->$field; @endphp
            <div class="border border-gray-200 rounded-xl p-2.5">
                <div class="text-xs font-medium text-gray-600 mb-1.5"><i class="fas {{ $meta['icon'] }} mr-1" style="color:{{ $meta['color'] }}"></i>{{ $meta['label'] }}</div>
                @if($hasPhoto)
                <button type="button"
                        @click="open('{{ Storage::url($ticket->$field) }}', '{{ $meta['label'] }}', '{{ $field }}', '{{ $resultAction }}')"
                        class="group relative block w-full h-28 rounded-lg overflow-hidden border border-gray-100">
                    <img src="{{ Storage::url($ticket->$field) }}" alt="{{ $meta['label'] }}" class="w-full h-full object-cover">
                    <span class="absolute inset-0 bg-black/0 group-hover:bg-black/40 transition-colors flex items-center justify-center text-white opacity-0 group-hover:opacity-100 text-xs font-medium">
                        <i class="fas fa-eye mr-1"></i> Lihat / Ganti
                    </span>
                </button>
                @else
                <button type="button"
                        @click="open('', '{{ $meta['label'] }}', '{{ $field }}', '{{ $resultAction }}')"
                        class="w-full h-28 rounded-lg border border-dashed border-gray-300 hover:border-indigo-300 hover:bg-indigo-50 flex flex-col items-center justify-center text-gray-400 transition-colors">
                    <i class="fas fa-camera text-2xl mb-1"></i>
                    <span class="text-[11px]">Upload foto</span>
                </button>
                @endif
            </div>
            @endforeach
        </div>
    </div>

    {{-- Kendala di lapangan --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4">
        <form method="POST" action="{{ $resultAction }}">
            @csrf
            <label class="block text-sm font-semibold text-gray-800 mb-2"><i class="fas fa-triangle-exclamation mr-2 text-amber-400"></i>Kendala di Lapangan</label>
            <textarea name="survey_notes" rows="4" placeholder="Tuliskan kendala / temuan saat survei…"
                      class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500">{{ old('survey_notes', $ticket->survey_notes) }}</textarea>
            <button type="submit" class="mt-3 w-full px-4 py-2.5 bg-indigo-600 text-white text-sm font-semibold rounded-lg hover:bg-indigo-700">
                <i class="fas fa-save mr-1.5"></i> Simpan Kendala
            </button>
        </form>
        <p class="text-xs text-gray-400 mt-3"><i class="fas fa-info-circle mr-1"></i>Setelah hasil survei diisi, admin akan memindahkan calon pelanggan ke Antrian Pelanggan Baru bila lokasi layak dipasang.</p>
    </div>

    {{-- ============ MODAL FOTO (lightbox + ganti + paste) ============ --}}
    <div x-show="show" x-cloak
         class="fixed inset-0 z-50 bg-black/70 flex items-center justify-center p-4"
         @click.self="show=false" @keydown.escape.window="show=false" @paste.window="onPaste($event)">
        <div class="bg-white rounded-2xl w-full max-w-md max-h-[90vh] flex flex-col shadow-2xl overflow-hidden" @click.stop>
            <div class="flex items-center justify-between px-4 py-3 border-b border-gray-100 shrink-0">
                <h3 class="font-semibold text-sm truncate pr-2" x-text="label"></h3>
                <button type="button" @click="show=false"
                        class="shrink-0 w-9 h-9 rounded-full bg-gray-100 text-gray-500 hover:bg-gray-200 hover:text-gray-800 flex items-center justify-center" title="Tutup">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <div class="bg-gray-50 flex-1 overflow-y-auto flex items-center justify-center">
                <template x-if="src">
                    <img :src="src" :alt="label" class="w-full max-h-[60vh] object-contain">
                </template>
                <template x-if="!src">
                    <div class="flex flex-col items-center justify-center py-12 text-gray-400">
                        <i class="fas fa-image text-4xl mb-2"></i>
                        <div class="text-xs">Belum ada foto</div>
                    </div>
                </template>
            </div>
            {{-- Kontrol ganti foto (hanya untuk foto hasil survei; field != null) --}}
            <div x-show="field" class="px-4 py-3 border-t border-gray-100 shrink-0 space-y-2">
                <form :action="formAction" method="POST" enctype="multipart/form-data">
                    @csrf
                    <input type="file" x-ref="fotoInput" :name="field" accept="image/*" class="sr-only" @change="$el.closest('form').submit()">
                    <div class="grid grid-cols-3 gap-2">
                        <button type="button"
                                @click="$refs.fotoInput.setAttribute('capture','environment'); $refs.fotoInput.click()"
                                class="flex items-center justify-center gap-1.5 px-2 py-2 rounded-lg bg-emerald-600 text-white hover:bg-emerald-700 text-xs font-medium">
                            <i class="fas fa-camera"></i> Kamera
                        </button>
                        <button type="button"
                                @click="$refs.fotoInput.removeAttribute('capture'); $refs.fotoInput.click()"
                                class="flex items-center justify-center gap-1.5 px-2 py-2 rounded-lg border border-blue-300 text-blue-600 hover:bg-blue-50 text-xs font-medium">
                            <i class="fas fa-folder-open"></i> Galeri
                        </button>
                        <button type="button" @click="pasteFromClipboard()"
                                class="flex items-center justify-center gap-1.5 px-2 py-2 rounded-lg border border-indigo-300 text-indigo-600 hover:bg-indigo-50 text-xs font-medium">
                            <i class="fas fa-paste"></i> Tempel
                        </button>
                    </div>
                </form>
                <p class="text-[11px] text-gray-400 text-center"><i class="fas fa-keyboard mr-1"></i>Bisa juga tekan <strong>Ctrl+V</strong> / ⌘V untuk tempel gambar dari clipboard.</p>
            </div>
            <div x-show="!field" class="px-4 py-3 border-t border-gray-100 shrink-0">
                <button type="button" @click="show=false" class="w-full px-4 py-2 rounded-lg bg-gray-100 text-gray-700 text-sm font-medium hover:bg-gray-200">Tutup</button>
            </div>
        </div>
    </div>

</div>

<script>
function surveyPhoto() {
    return {
        show: false, src: '', label: '', field: '', formAction: '',
        open(src, label, field, formAction) {
            this.src = src; this.label = label; this.field = field; this.formAction = formAction; this.show = true;
        },
        // Masukkan File ke input lalu submit (auto-save).
        submitFile(file) {
            if (!this.field || !this.formAction || !file) return;
            const input = this.$refs.fotoInput;
            const dt = new DataTransfer(); dt.items.add(file);
            input.files = dt.files;
            input.closest('form').submit();
        },
        // Paste via event (Ctrl+V) saat modal foto hasil survei terbuka.
        onPaste(e) {
            if (!this.show || !this.field) return;
            const items = (e.clipboardData || window.clipboardData)?.items || [];
            for (const it of items) {
                if (it.type && it.type.startsWith('image/')) {
                    const blob = it.getAsFile();
                    if (blob) {
                        const ext = (it.type.split('/')[1] || 'png');
                        this.submitFile(new File([blob], 'paste-' + Date.now() + '.' + ext, { type: it.type }));
                        e.preventDefault();
                        return;
                    }
                }
            }
        },
        // Paste via tombol (Clipboard API).
        async pasteFromClipboard() {
            if (!navigator.clipboard || !navigator.clipboard.read) {
                alert('Browser tidak mendukung tombol tempel. Gunakan Ctrl+V.');
                return;
            }
            try {
                const items = await navigator.clipboard.read();
                for (const it of items) {
                    const type = it.types.find(t => t.startsWith('image/'));
                    if (type) {
                        const blob = await it.getType(type);
                        const ext = (type.split('/')[1] || 'png');
                        this.submitFile(new File([blob], 'paste-' + Date.now() + '.' + ext, { type }));
                        return;
                    }
                }
                alert('Tidak ada gambar di clipboard.');
            } catch (err) {
                alert('Tidak bisa membaca clipboard. Coba tekan Ctrl+V di dalam popup.');
            }
        },
    };
}
</script>
@endsection
