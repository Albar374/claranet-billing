@extends('layouts.app')
@section('title', 'Template Isolir')
@section('breadcrumb')
<a href="{{ route('mikrotik.index') }}" class="text-gray-400 hover:text-gray-600"><i class="fas fa-server mr-1"></i> Mikrotik</a>
<span class="mx-1 text-gray-300">/</span>
<span class="text-gray-700"><i class="fas fa-paint-brush mr-1"></i> Template Isolir</span>
@endsection

@section('content')
@php
    $g = fn(string $key, string $def = '') => old($key, $s->get($key)?->value ?? $def);
@endphp

<div class="space-y-5">

    <div>
        <h1 class="text-2xl font-bold text-gray-800">Template Halaman Isolir</h1>
        <p class="text-gray-500 text-sm mt-1">Kustomisasi teks, warna, dan gambar yang tampil di halaman isolir pelanggan.</p>
    </div>

    @if(session('success'))
    <div class="bg-green-50 border border-green-200 text-green-700 px-4 py-2.5 rounded-xl text-sm flex items-center gap-2">
        <i class="fas fa-check-circle text-green-500"></i> {{ session('success') }}
    </div>
    @endif

    <div class="grid grid-cols-1 xl:grid-cols-2 gap-5">

        {{-- ── Form ─────────────────────────────────────────────────── --}}
        <form method="POST" action="{{ route('mikrotik.isolir-template.save') }}" enctype="multipart/form-data" class="space-y-4" id="isolir-form">
            @csrf

            {{-- Header --}}
            <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5 space-y-4">
                <h3 class="text-sm font-bold text-gray-700 flex items-center gap-2">
                    <span class="w-6 h-6 rounded-lg bg-red-100 flex items-center justify-center"><i class="fas fa-heading text-red-500 text-xs"></i></span>
                    Header Halaman
                </h3>

                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1.5">Judul Utama</label>
                    <input type="text" name="isolir_header_title"
                           value="{{ $g('isolir_header_title', 'Layanan Internet Diisolir') }}"
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                           placeholder="Layanan Internet Diisolir">
                    @error('isolir_header_title')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                </div>

                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1.5">Subjudul / Deskripsi</label>
                    <textarea name="isolir_header_subtitle" rows="3"
                              class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 resize-none"
                              placeholder="Akses internet Anda dibatasi sementara...">{{ $g('isolir_header_subtitle', 'Akses internet Anda dibatasi sementara. Selesaikan tagihan untuk memulihkan layanan.') }}</textarea>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1.5">Warna Header (Awal)</label>
                        <div class="flex items-center gap-2">
                            <input type="color" name="isolir_color_from"
                                   value="{{ $g('isolir_color_from', '#dc2626') }}"
                                   class="w-10 h-9 rounded border border-gray-300 cursor-pointer p-0.5"
                                   oninput="updatePreview()">
                            <input type="text" id="color_from_hex"
                                   value="{{ $g('isolir_color_from', '#dc2626') }}"
                                   class="flex-1 px-2 py-2 border border-gray-300 rounded-lg text-xs font-mono focus:outline-none focus:ring-1 focus:ring-blue-500"
                                   readonly>
                        </div>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1.5">Warna Header (Akhir)</label>
                        <div class="flex items-center gap-2">
                            <input type="color" name="isolir_color_to"
                                   value="{{ $g('isolir_color_to', '#991b1b') }}"
                                   class="w-10 h-9 rounded border border-gray-300 cursor-pointer p-0.5"
                                   oninput="updatePreview()">
                            <input type="text" id="color_to_hex"
                                   value="{{ $g('isolir_color_to', '#991b1b') }}"
                                   class="flex-1 px-2 py-2 border border-gray-300 rounded-lg text-xs font-mono focus:outline-none focus:ring-1 focus:ring-blue-500"
                                   readonly>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Banner Image --}}
            <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5 space-y-3">
                <h3 class="text-sm font-bold text-gray-700 flex items-center gap-2">
                    <span class="w-6 h-6 rounded-lg bg-blue-100 flex items-center justify-center"><i class="fas fa-image text-blue-500 text-xs"></i></span>
                    Gambar Banner / Logo
                </h3>
                <p class="text-xs text-gray-500">Gambar ini ditampilkan di atas header sebagai pengganti logo perusahaan. Format: JPG, PNG, WebP. Maks 2MB.</p>

                @php $bannerPath = $s->get('isolir_banner_image')?->value; @endphp
                @if($bannerPath)
                <div class="flex items-center gap-3 p-3 bg-gray-50 rounded-lg border border-gray-200">
                    <img src="{{ storage_url($bannerPath) }}" alt="Banner" class="w-16 h-16 object-contain rounded-lg bg-white border border-gray-200">
                    <div class="flex-1 min-w-0">
                        <p class="text-xs font-medium text-gray-700 truncate">{{ basename($bannerPath) }}</p>
                        <p class="text-[11px] text-gray-400 mt-0.5">Gambar aktif</p>
                    </div>
                    <label class="flex items-center gap-1.5 text-xs text-red-600 cursor-pointer">
                        <input type="checkbox" name="remove_banner_image" value="1" class="w-3.5 h-3.5">
                        Hapus
                    </label>
                </div>
                @endif

                <div class="relative">
                    <input type="file" name="isolir_banner_image" id="isolir_banner_image" accept="image/*"
                           class="absolute inset-0 w-full h-full opacity-0 cursor-pointer z-10"
                           onchange="previewBanner(this)">
                    <div class="flex items-center gap-3 px-4 py-3 border-2 border-dashed border-gray-300 rounded-lg hover:border-blue-400 transition-colors">
                        <i class="fas fa-cloud-upload-alt text-gray-400 text-xl"></i>
                        <div>
                            <p class="text-sm font-medium text-gray-600">Klik atau seret gambar ke sini</p>
                            <p class="text-xs text-gray-400" id="banner-filename">{{ $bannerPath ? 'Ganti gambar baru' : 'Belum ada gambar' }}</p>
                        </div>
                    </div>
                </div>
                <img id="banner-preview" src="" alt="" class="hidden w-full max-h-32 object-contain rounded-lg border border-gray-200 bg-gray-50">
            </div>

            {{-- Langkah Pemulihan --}}
            <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5 space-y-4">
                <h3 class="text-sm font-bold text-gray-700 flex items-center gap-2">
                    <span class="w-6 h-6 rounded-lg bg-purple-100 flex items-center justify-center"><i class="fas fa-list-ol text-purple-500 text-xs"></i></span>
                    Langkah Pemulihan Layanan
                    <span class="text-xs font-normal text-gray-400">— HTML diizinkan (&lt;strong&gt;, &lt;em&gt;, dll)</span>
                </h3>

                @foreach([
                    ['isolir_step1', 'Langkah 1', '<strong>Bayar tagihan</strong> yang tertunggak melalui tombol <em>Bayar Sekarang</em> di atas, atau konfirmasi langsung ke CS.'],
                    ['isolir_step2', 'Langkah 2', '<strong>Kirim bukti pembayaran</strong> ke nomor WhatsApp CS di bawah agar dapat diproses lebih cepat.'],
                    ['isolir_step3', 'Langkah 3', 'Layanan internet Anda akan <strong>dipulihkan otomatis</strong> setelah pembayaran dikonfirmasi oleh tim kami.'],
                ] as [$key, $label, $default])
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1.5">{{ $label }}</label>
                    <textarea name="{{ $key }}" rows="2"
                              class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 resize-none font-mono text-xs"
                              placeholder="{{ strip_tags($default) }}">{{ $g($key, $default) }}</textarea>
                </div>
                @endforeach
            </div>

            {{-- Footer --}}
            <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5">
                <h3 class="text-sm font-bold text-gray-700 flex items-center gap-2 mb-3">
                    <span class="w-6 h-6 rounded-lg bg-gray-100 flex items-center justify-center"><i class="fas fa-align-center text-gray-500 text-xs"></i></span>
                    Teks Footer
                </h3>
                <input type="text" name="isolir_footer_text"
                       value="{{ $g('isolir_footer_text') }}"
                       class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                       placeholder="Kosongkan untuk menggunakan teks default (© Tahun NamaPerusahaan)">
                <p class="mt-1.5 text-xs text-gray-400">Jika kosong: <em>&copy; {{ date('Y') }} {{ setting('company_name', config('app.name')) }}. Semua hak dilindungi.</em></p>
            </div>

            <div class="flex items-center justify-between gap-3 pt-1">
                <a href="{{ route('isolasi.index') }}" target="_blank"
                   class="inline-flex items-center gap-2 text-sm text-blue-600 hover:text-blue-800 font-medium">
                    <i class="fas fa-external-link-alt text-xs"></i> Lihat Halaman Isolir
                </a>
                <button type="submit"
                        class="inline-flex items-center gap-2 px-6 py-2.5 bg-blue-600 text-white text-sm font-semibold rounded-xl hover:bg-blue-700 transition-colors">
                    <i class="fas fa-save"></i> Simpan Template
                </button>
            </div>
        </form>

        {{-- ── Live Preview ──────────────────────────────────────────── --}}
        <div class="space-y-3">
            <div class="flex items-center justify-between">
                <h3 class="text-sm font-bold text-gray-700">Preview Halaman</h3>
                <span class="text-xs text-gray-400">Update otomatis saat mengetik</span>
            </div>

            <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden" style="height:680px">
                <div id="preview-header" class="px-5 py-7 text-center text-white flex flex-col items-center"
                     style="background: linear-gradient(135deg, {{ $g('isolir_color_from','#dc2626') }} 0%, {{ $g('isolir_color_to','#991b1b') }} 100%)">

                    <img id="preview-banner" src="{{ $bannerPath ? storage_url($bannerPath) : '' }}"
                         class="{{ $bannerPath ? '' : 'hidden' }} w-16 h-16 object-contain rounded-2xl bg-white/20 p-2 mb-3 shadow-lg">

                    <div class="w-16 h-16 rounded-full bg-white/20 border-2 border-white/30 flex items-center justify-center mb-3">
                        <i class="fas fa-wifi text-3xl text-white/90"></i>
                    </div>
                    <h2 id="preview-title" class="text-xl font-bold mb-1">{{ $g('isolir_header_title', 'Layanan Internet Diisolir') }}</h2>
                    <p id="preview-subtitle" class="text-sm text-white/80 leading-relaxed max-w-xs">{{ $g('isolir_header_subtitle', 'Akses internet Anda dibatasi sementara. Selesaikan tagihan untuk memulihkan layanan.') }}</p>
                </div>

                <div class="px-5 py-4 overflow-y-auto" style="height:calc(680px - 220px)">
                    {{-- Simulasi info pelanggan --}}
                    <div class="bg-gray-50 rounded-xl border border-gray-200 p-4 mb-3">
                        <p class="text-[10px] font-bold text-gray-400 uppercase tracking-wider mb-2"><i class="fas fa-user mr-1"></i> Informasi Pelanggan</p>
                        <div class="space-y-1.5">
                            <div class="flex justify-between text-xs"><span class="text-gray-400">Nama</span><span class="font-semibold text-gray-700">Budi Santoso</span></div>
                            <div class="flex justify-between text-xs"><span class="text-gray-400">ID Pelanggan</span><span class="font-mono font-semibold text-gray-700">PLG-001</span></div>
                            <div class="flex justify-between text-xs"><span class="text-gray-400">Paket</span><span class="font-semibold text-gray-700">Paket 20 Mbps</span></div>
                            <div class="flex justify-between text-xs"><span class="text-gray-400">Status</span>
                                <span id="preview-badge" class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold text-white" style="background:{{ $g('isolir_color_from','#dc2626') }}">
                                    <i class="fas fa-ban text-[9px]"></i> Diisolir
                                </span>
                            </div>
                        </div>
                    </div>

                    {{-- Simulasi tagihan --}}
                    <div class="bg-red-50 border border-red-200 rounded-xl p-4 mb-3">
                        <p class="text-[10px] font-bold text-gray-400 uppercase tracking-wider mb-2"><i class="fas fa-file-invoice-dollar mr-1"></i> Tagihan Belum Lunas</p>
                        <div class="flex justify-between items-center mb-2">
                            <div>
                                <p class="text-xs font-bold text-red-600 font-mono">INV-2025-0001</p>
                                <p class="text-[10px] text-gray-400">01 Mei – 31 Mei 2025</p>
                            </div>
                            <p class="text-base font-bold text-red-600">Rp 150.000</p>
                        </div>
                        <div id="preview-btn-pay" class="text-center text-xs font-bold text-white py-2.5 rounded-lg" style="background:{{ $g('isolir_color_from','#dc2626') }}">
                            <i class="fas fa-credit-card mr-1"></i> Bayar Sekarang
                        </div>
                    </div>

                    {{-- Langkah --}}
                    <div class="bg-white border border-gray-100 rounded-xl p-4 mb-3">
                        <p class="text-[10px] font-bold text-gray-400 uppercase tracking-wider mb-3"><i class="fas fa-list-check mr-1"></i> Cara Memulihkan Layanan</p>
                        <div class="space-y-2.5">
                            @foreach([
                                ['isolir_step1', '<strong>Bayar tagihan</strong> yang tertunggak melalui tombol <em>Bayar Sekarang</em> di atas, atau konfirmasi langsung ke CS.'],
                                ['isolir_step2', '<strong>Kirim bukti pembayaran</strong> ke nomor WhatsApp CS di bawah agar dapat diproses lebih cepat.'],
                                ['isolir_step3', 'Layanan internet Anda akan <strong>dipulihkan otomatis</strong> setelah pembayaran dikonfirmasi oleh tim kami.'],
                            ] as $i => [$key, $default])
                            <div class="flex gap-2.5 items-start">
                                <div class="w-5 h-5 rounded-full flex items-center justify-center text-white text-[10px] font-bold shrink-0 mt-0.5"
                                     id="preview-step-num-{{ $i }}"
                                     style="background:{{ $g('isolir_color_from','#dc2626') }}">{{ $i + 1 }}</div>
                                <p class="text-xs text-gray-600 leading-relaxed" id="preview-step-{{ $i }}">{!! $g($key, $default) !!}</p>
                            </div>
                            @endforeach
                        </div>
                    </div>

                    {{-- Footer --}}
                    <p id="preview-footer" class="text-center text-[11px] text-gray-400 py-2">
                        {{ $g('isolir_footer_text') ?: '© ' . date('Y') . ' ' . setting('company_name', config('app.name')) . '. Semua hak dilindungi.' }}
                    </p>
                </div>
            </div>
        </div>
    </div>

</div>

@push('scripts')
<script>
(function () {
    var form = document.getElementById('isolir-form');

    function val(name) {
        var el = form.querySelector('[name="' + name + '"]');
        return el ? el.value : '';
    }

    function updatePreview() {
        var colorFrom = val('isolir_color_from') || '#dc2626';
        var colorTo   = val('isolir_color_to')   || '#991b1b';
        var grad      = 'linear-gradient(135deg, ' + colorFrom + ' 0%, ' + colorTo + ' 100%)';

        // Header
        document.getElementById('preview-header').style.background = grad;
        document.getElementById('preview-title').textContent    = val('isolir_header_title')    || 'Layanan Internet Diisolir';
        document.getElementById('preview-subtitle').textContent = val('isolir_header_subtitle') || '';

        // Color accents
        document.getElementById('preview-badge').style.background    = colorFrom;
        document.getElementById('preview-btn-pay').style.background  = colorFrom;
        ['0','1','2'].forEach(function(i) {
            var el = document.getElementById('preview-step-num-' + i);
            if (el) el.style.background = colorFrom;
        });

        // Steps (HTML allowed)
        [['isolir_step1','0'],['isolir_step2','1'],['isolir_step3','2']].forEach(function(p) {
            var el = document.getElementById('preview-step-' + p[1]);
            if (el) el.innerHTML = val(p[0]) || '';
        });

        // Footer
        var footer = val('isolir_footer_text');
        document.getElementById('preview-footer').textContent = footer
            || '© {{ date('Y') }} {{ setting('company_name', config('app.name')) }}. Semua hak dilindungi.';

        // Hex text inputs
        document.getElementById('color_from_hex').value = colorFrom;
        document.getElementById('color_to_hex').value   = colorTo;
    }

    window.updatePreview = updatePreview;

    // Live update on input
    form.querySelectorAll('input, textarea').forEach(function(el) {
        el.addEventListener('input', updatePreview);
    });

    // Banner preview
    window.previewBanner = function(input) {
        var file = input.files[0];
        if (!file) return;
        document.getElementById('banner-filename').textContent = file.name;
        var reader = new FileReader();
        reader.onload = function(e) {
            var img = document.getElementById('banner-preview');
            img.src = e.target.result;
            img.classList.remove('hidden');

            // Update preview header
            var pBanner = document.getElementById('preview-banner');
            pBanner.src = e.target.result;
            pBanner.classList.remove('hidden');
        };
        reader.readAsDataURL(file);
    };
})();
</script>
@endpush
@endsection
