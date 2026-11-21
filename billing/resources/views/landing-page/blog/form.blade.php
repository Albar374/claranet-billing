@extends('layouts.app')
@section('title', $blog->exists ? 'Edit Artikel' : 'Tulis Artikel')
@section('breadcrumb')
<span class="text-gray-400"><i class="fas fa-globe mr-1"></i> Landing Page</span>
<i class="fas fa-chevron-right text-xs mx-1 text-gray-400"></i>
<a href="{{ route('lp.blog.index') }}" class="text-gray-400 hover:text-gray-600">Blog</a>
<i class="fas fa-chevron-right text-xs mx-1 text-gray-400"></i>
<span class="text-gray-600">{{ $blog->exists ? 'Edit' : 'Tulis Baru' }}</span>
@endsection

@section('content')
<div class="max-w-3xl">
    <form method="POST"
          action="{{ $blog->exists ? route('lp.blog.update', $blog) : route('lp.blog.store') }}"
          enctype="multipart/form-data"
          class="space-y-5">
        @csrf
        @if($blog->exists) @method('PUT') @endif

        @if($errors->any())
        <div class="px-4 py-3 bg-red-50 border border-red-200 rounded-xl text-red-700 text-sm">
            <ul class="list-disc list-inside space-y-1">
                @foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach
            </ul>
        </div>
        @endif

        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-6 space-y-4">
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Judul Artikel <span class="text-red-500">*</span></label>
                <input type="text" name="title" value="{{ old('title', $blog->title) }}" required
                       class="w-full px-3 py-2.5 text-sm border border-gray-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>
            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Kategori</label>
                    <input type="text" name="category" value="{{ old('category', $blog->category) }}"
                           placeholder="Tips, Berita, dll."
                           class="w-full px-3 py-2.5 text-sm border border-gray-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Penulis</label>
                    <input type="text" name="author" value="{{ old('author', $blog->author) }}"
                           class="w-full px-3 py-2.5 text-sm border border-gray-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Ringkasan / Excerpt</label>
                <textarea name="excerpt" rows="2"
                          placeholder="Deskripsi singkat artikel (tampil di landing page)..."
                          class="w-full px-3 py-2.5 text-sm border border-gray-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 resize-none">{{ old('excerpt', $blog->excerpt) }}</textarea>
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Konten Artikel</label>
                <textarea name="content" rows="12"
                          placeholder="Tulis konten artikel di sini..."
                          class="w-full px-3 py-2.5 text-sm border border-gray-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 font-mono resize-y">{{ old('content', $blog->content) }}</textarea>
            </div>
            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Tanggal Publish</label>
                    <input type="datetime-local" name="published_at"
                           value="{{ old('published_at', $blog->published_at?->format('Y-m-d\TH:i')) }}"
                           class="w-full px-3 py-2.5 text-sm border border-gray-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div class="flex items-end pb-1">
                    <label class="flex items-center gap-2 cursor-pointer">
                        <input type="checkbox" name="is_published" value="1" {{ old('is_published', $blog->is_published) ? 'checked' : '' }}
                               class="w-4 h-4 rounded text-blue-600">
                        <span class="text-sm font-medium text-gray-700">Publikasikan</span>
                    </label>
                </div>
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Gambar Featured</label>
                @if($blog->image)
                <div class="mb-2">
                    <img src="{{ storage_url($blog->image) }}" class="h-32 rounded-lg object-cover border border-gray-200">
                </div>
                @endif
                <input type="file" name="image" accept="image/*"
                       class="w-full text-sm text-gray-500 file:mr-3 file:py-2 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-medium file:bg-blue-50 file:text-blue-700 hover:file:bg-blue-100">
            </div>
        </div>

        <div class="flex gap-3">
            <button type="submit" class="px-5 py-2.5 bg-blue-600 text-white text-sm font-semibold rounded-xl hover:bg-blue-700 transition-colors">
                <i class="fas fa-save mr-1.5"></i> {{ $blog->exists ? 'Perbarui' : 'Simpan' }} Artikel
            </button>
            <a href="{{ route('lp.blog.index') }}"
               class="px-5 py-2.5 bg-gray-100 text-gray-700 text-sm font-medium rounded-xl hover:bg-gray-200 transition-colors">
                Batal
            </a>
        </div>
    </form>
</div>
@endsection
