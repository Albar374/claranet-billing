@extends('layouts.app')
@section('title', 'Blog')
@section('breadcrumb')
<span class="text-gray-400"><i class="fas fa-globe mr-1"></i> Landing Page</span>
<i class="fas fa-chevron-right text-xs mx-1 text-gray-400"></i>
<span class="text-gray-600">Blog</span>
@endsection

@section('content')
<div class="space-y-4">
    <div class="flex items-center justify-between">
        <div>
            <h1 class="text-xl font-bold text-gray-800">Manajemen Blog</h1>
            <p class="text-xs text-gray-500 mt-0.5">Artikel yang ditampilkan di landing page</p>
        </div>
        <a href="{{ route('lp.blog.create') }}"
           class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-semibold rounded-xl hover:bg-blue-700 transition-colors">
            <i class="fas fa-plus"></i> Tulis Artikel
        </a>
    </div>

    @if(session('success'))
    <div class="flex items-center gap-3 px-4 py-3 bg-green-50 border border-green-200 rounded-xl text-green-700 text-sm">
        <i class="fas fa-check-circle"></i> {{ session('success') }}
    </div>
    @endif

    <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
        <table class="w-full text-sm">
            <thead>
                <tr class="bg-gray-50 border-b border-gray-100">
                    <th class="px-4 py-3 text-left font-semibold text-gray-600 text-xs">Judul</th>
                    <th class="px-4 py-3 text-left font-semibold text-gray-600 text-xs">Kategori</th>
                    <th class="px-4 py-3 text-left font-semibold text-gray-600 text-xs">Penulis</th>
                    <th class="px-4 py-3 text-center font-semibold text-gray-600 text-xs">Status</th>
                    <th class="px-4 py-3 text-center font-semibold text-gray-600 text-xs">Tanggal</th>
                    <th class="px-4 py-3 text-center font-semibold text-gray-600 text-xs w-24">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-50">
                @forelse($blogs as $b)
                <tr class="hover:bg-gray-50 transition-colors">
                    <td class="px-4 py-3">
                        <div class="flex items-center gap-3">
                            @if($b->image)
                            <img src="{{ storage_url($b->image) }}" class="w-10 h-10 rounded-lg object-cover shrink-0">
                            @else
                            <div class="w-10 h-10 rounded-lg bg-gray-100 flex items-center justify-center shrink-0">
                                <i class="fas fa-image text-gray-300"></i>
                            </div>
                            @endif
                            <span class="font-medium text-gray-800">{{ $b->title }}</span>
                        </div>
                    </td>
                    <td class="px-4 py-3 text-gray-500 text-xs">{{ $b->category ?? '—' }}</td>
                    <td class="px-4 py-3 text-gray-500 text-xs">{{ $b->author ?? '—' }}</td>
                    <td class="px-4 py-3 text-center">
                        @if($b->is_published)
                        <span class="inline-flex items-center px-2 py-0.5 bg-green-100 text-green-700 text-xs rounded-full">Dipublikasi</span>
                        @else
                        <span class="inline-flex items-center px-2 py-0.5 bg-gray-100 text-gray-500 text-xs rounded-full">Draft</span>
                        @endif
                    </td>
                    <td class="px-4 py-3 text-center text-xs text-gray-400">
                        {{ $b->published_at?->format('d M Y') ?? '—' }}
                    </td>
                    <td class="px-4 py-3 text-center">
                        <div class="flex items-center justify-center gap-2">
                            <a href="{{ route('lp.blog.edit', $b) }}"
                               class="p-1.5 text-blue-500 hover:bg-blue-50 rounded-lg transition-colors" title="Edit">
                                <i class="fas fa-pen text-xs"></i>
                            </a>
                            <form method="POST" action="{{ route('lp.blog.destroy', $b) }}"
                                  onsubmit="return confirm('Hapus artikel ini?')">
                                @csrf @method('DELETE')
                                <button type="submit" class="p-1.5 text-red-500 hover:bg-red-50 rounded-lg transition-colors" title="Hapus">
                                    <i class="fas fa-trash text-xs"></i>
                                </button>
                            </form>
                        </div>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="6" class="px-4 py-12 text-center text-gray-400">
                        <i class="fas fa-rss text-3xl mb-2 block"></i>
                        <p>Belum ada artikel</p>
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
        @if($blogs->hasPages())
        <div class="px-4 py-3 border-t border-gray-100">{{ $blogs->links() }}</div>
        @endif
    </div>
</div>
@endsection
