@extends('layouts.app')
@section('title', 'Pengaturan Landing Page')
@section('breadcrumb')
<span class="text-gray-400"><i class="fas fa-globe mr-1"></i> Landing Page</span>
<i class="fas fa-chevron-right text-xs mx-1 text-gray-400"></i>
<span class="text-gray-600">Pengaturan</span>
@endsection

@section('content')
<div class="max-w-3xl space-y-5">

    @if(session('success'))
    <div class="flex items-center gap-3 px-4 py-3 bg-green-50 border border-green-200 rounded-xl text-green-700 text-sm">
        <i class="fas fa-check-circle"></i> {{ session('success') }}
    </div>
    @endif

    <form method="POST" action="{{ route('lp.settings.save') }}" enctype="multipart/form-data" class="space-y-5">
        @csrf

        {{-- Hero --}}
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-6 space-y-4">
            <h2 class="font-bold text-gray-800 text-base flex items-center gap-2">
                <i class="fas fa-image text-blue-500"></i> Seksi Hero
            </h2>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div class="md:col-span-2">
                    <label class="block text-xs font-medium text-gray-600 mb-1">Tema Warna (Landing Page &amp; Portal Pelanggan)</label>
                    <select name="lp_theme_color" class="w-full px-3 py-2 text-sm border border-gray-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                        <option value="ungu" @selected(setting('lp_theme_color', 'ungu') === 'ungu')>Ungu</option>
                        <option value="biru" @selected(setting('lp_theme_color', 'ungu') === 'biru')>Biru</option>
                    </select>
                </div>
                <div class="md:col-span-2">
                    <label class="block text-xs font-medium text-gray-600 mb-1">Badge / Label Kecil</label>
                    <input type="text" name="lp_hero_badge" value="{{ setting('lp_hero_badge') }}"
                           placeholder="Contoh: Layanan Internet Terpercaya"
                           class="w-full px-3 py-2 text-sm border border-gray-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div class="md:col-span-2">
                    <label class="block text-xs font-medium text-gray-600 mb-1">Judul Utama (Hero Title)</label>
                    <input type="text" name="lp_hero_title" value="{{ setting('lp_hero_title') }}"
                           placeholder="Contoh: Internet Cepat & Stabil untuk Rumah Anda"
                           class="w-full px-3 py-2 text-sm border border-gray-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div class="md:col-span-2">
                    <label class="block text-xs font-medium text-gray-600 mb-1">Subjudul Hero</label>
                    <textarea name="lp_hero_subtitle" rows="2"
                              placeholder="Deskripsi singkat layanan..."
                              class="w-full px-3 py-2 text-sm border border-gray-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 resize-none">{{ setting('lp_hero_subtitle') }}</textarea>
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Teks Tombol CTA Utama</label>
                    <input type="text" name="lp_cta_text" value="{{ setting('lp_cta_text', 'Coba Gratis') }}"
                           class="w-full px-3 py-2 text-sm border border-gray-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">URL Tombol CTA Utama</label>
                    <input type="text" name="lp_cta_url" value="{{ setting('lp_cta_url') }}"
                           placeholder="#paket"
                           class="w-full px-3 py-2 text-sm border border-gray-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Teks Tombol CTA Kedua</label>
                    <input type="text" name="lp_cta2_text" value="{{ setting('lp_cta2_text') }}"
                           placeholder="Hubungi Kami"
                           class="w-full px-3 py-2 text-sm border border-gray-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">URL Tombol CTA Kedua</label>
                    <input type="text" name="lp_cta2_url" value="{{ setting('lp_cta2_url') }}"
                           placeholder="https://wa.me/..."
                           class="w-full px-3 py-2 text-sm border border-gray-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div class="md:col-span-2">
                    <label class="block text-xs font-medium text-gray-600 mb-1">Gambar Hero (opsional)</label>
                    @if(setting('lp_hero_image'))
                    <div class="mb-2">
                        <img src="{{ storage_url(setting('lp_hero_image')) }}" class="h-28 rounded-lg object-cover border border-gray-200">
                    </div>
                    @endif
                    <input type="file" name="lp_hero_image" accept="image/*"
                           class="w-full text-sm text-gray-500 file:mr-3 file:py-2 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-medium file:bg-blue-50 file:text-blue-700 hover:file:bg-blue-100">
                    <p class="text-xs text-gray-400 mt-1">JPG/PNG/WebP, maks. 2 MB. Digunakan jika tidak ada slide aktif.</p>
                </div>
            </div>
        </div>

        {{-- Section Titles --}}
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-6 space-y-4">
            <h2 class="font-bold text-gray-800 text-base flex items-center gap-2">
                <i class="fas fa-heading text-purple-500"></i> Judul Seksi
            </h2>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Judul Seksi Fitur</label>
                    <input type="text" name="lp_features_title" value="{{ setting('lp_features_title', 'Mengapa Pilih Kami?') }}"
                           class="w-full px-3 py-2 text-sm border border-gray-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Subjudul Seksi Fitur</label>
                    <input type="text" name="lp_features_subtitle" value="{{ setting('lp_features_subtitle') }}"
                           placeholder="Kami hadir dengan infrastruktur andal..."
                           class="w-full px-3 py-2 text-sm border border-gray-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Judul Seksi Testimoni</label>
                    <input type="text" name="lp_testimonials_title" value="{{ setting('lp_testimonials_title', 'Apa Kata Pelanggan Kami') }}"
                           class="w-full px-3 py-2 text-sm border border-gray-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Judul Seksi Client/Partner</label>
                    <input type="text" name="lp_clients_title" value="{{ setting('lp_clients_title', 'Dipercaya Oleh') }}"
                           class="w-full px-3 py-2 text-sm border border-gray-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Judul Seksi Blog</label>
                    <input type="text" name="lp_blog_title" value="{{ setting('lp_blog_title', 'Artikel Terbaru') }}"
                           class="w-full px-3 py-2 text-sm border border-gray-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
            </div>
        </div>

        {{-- Seksi CTA / Ajakan (bagian "Siap Bergabung") --}}
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-6 space-y-4">
            <h2 class="font-bold text-gray-800 text-base flex items-center gap-2">
                <i class="fas fa-bullhorn text-purple-500"></i> Seksi Ajakan (CTA Bawah)
            </h2>
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Judul Ajakan</label>
                <input type="text" name="lp_about_title" value="{{ setting('lp_about_title') }}"
                       placeholder="Siap Bergabung Bersama Kami?"
                       class="w-full px-3 py-2 text-sm border border-gray-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Teks Ajakan</label>
                <textarea name="lp_about_text" rows="2"
                          placeholder="Daftar sekarang dan nikmati internet cepat, stabil, dan terpercaya..."
                          class="w-full px-3 py-2 text-sm border border-gray-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">{{ setting('lp_about_text') }}</textarea>
            </div>
        </div>

        {{-- Footer --}}
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-6 space-y-4">
            <h2 class="font-bold text-gray-800 text-base flex items-center gap-2">
                <i class="fas fa-copyright text-gray-500"></i> Footer
            </h2>
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Teks Footer</label>
                <input type="text" name="lp_footer_text" value="{{ setting('lp_footer_text') }}"
                       placeholder="Hak cipta © {{ date('Y') }} {{ setting('company_name') }}"
                       class="w-full px-3 py-2 text-sm border border-gray-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>
        </div>

        <div class="flex gap-3">
            <button type="submit" class="px-5 py-2.5 bg-blue-600 text-white text-sm font-semibold rounded-xl hover:bg-blue-700 transition-colors">
                <i class="fas fa-save mr-1.5"></i> Simpan Pengaturan
            </button>
            <a href="{{ route('landing') }}" target="_blank"
               class="px-5 py-2.5 bg-gray-100 text-gray-700 text-sm font-medium rounded-xl hover:bg-gray-200 transition-colors">
                <i class="fas fa-external-link-alt mr-1.5"></i> Lihat Landing Page
            </a>
        </div>
    </form>
</div>
@endsection
