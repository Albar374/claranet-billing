@extends('layouts.app')
@section('title', 'Template Kontrak')
@section('breadcrumb')
<a href="{{ route('contracts.index') }}" class="text-gray-400 hover:text-gray-600"><i class="fas fa-file-signature mr-1"></i> Kontrak Digital</a>
<span class="mx-2 text-gray-300">/</span>
<span class="text-gray-600">Template</span>
@endsection

@section('content')
<div class="space-y-5">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Template Kontrak</h1>
            <p class="text-gray-500 text-sm mt-1">Isi perjanjian yang dikirim ke pelanggan. Kontrak yang sudah dikirim menyimpan salinan isinya sendiri, jadi mengubah template tidak mengubah kontrak lama.</p>
        </div>
        @if($canManage)
        <a href="{{ route('contracts.templates.create') }}" class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700">
            <i class="fas fa-plus"></i> Template Baru
        </a>
        @endif
    </div>

    @include('features.contract.admin._tabs')

    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                <tr>
                    <th class="px-5 py-3 text-left">Nama</th>
                    <th class="px-5 py-3 text-center">Status</th>
                    <th class="px-5 py-3 text-center">Dipakai</th>
                    <th class="px-5 py-3 text-left">Diperbarui</th>
                    <th class="px-5 py-3 text-right">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse($templates as $t)
                <tr class="hover:bg-gray-50">
                    <td class="px-5 py-3 font-medium text-gray-800">
                        {{ $t->name }}
                        @if($t->is_default)<span class="ml-1 inline-flex px-2 py-0.5 rounded-full text-[11px] font-medium bg-blue-100 text-blue-700">Default</span>@endif
                    </td>
                    <td class="px-5 py-3 text-center">
                        <span class="inline-flex px-2 py-0.5 rounded-full text-xs font-medium {{ $t->is_active ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-500' }}">{{ $t->is_active ? 'Aktif' : 'Nonaktif' }}</span>
                    </td>
                    <td class="px-5 py-3 text-center text-gray-600">{{ number_format($t->contracts_count) }} kontrak</td>
                    <td class="px-5 py-3 text-xs text-gray-500">{{ $t->updated_at?->format('d/m/Y H:i') }}</td>
                    <td class="px-5 py-3 text-right whitespace-nowrap">
                        <div class="inline-flex gap-1.5">
                            <a href="{{ route('contracts.templates.preview', $t) }}" class="inline-flex items-center gap-1 px-2.5 py-1.5 bg-gray-100 text-gray-700 text-xs font-medium rounded-lg hover:bg-gray-200">
                                <i class="fas fa-eye"></i> Pratinjau
                            </a>
                            @if($canManage)
                            <a href="{{ route('contracts.templates.edit', $t) }}" class="inline-flex items-center gap-1 px-2.5 py-1.5 bg-blue-50 text-blue-700 text-xs font-medium rounded-lg hover:bg-blue-100">
                                <i class="fas fa-pen"></i> Edit
                            </a>
                            @unless($t->is_default)
                            <form method="POST" action="{{ route('contracts.templates.default', $t) }}">
                                @csrf
                                <button type="submit" class="inline-flex items-center gap-1 px-2.5 py-1.5 bg-gray-100 text-gray-700 text-xs font-medium rounded-lg hover:bg-gray-200">
                                    <i class="fas fa-star"></i> Jadikan Default
                                </button>
                            </form>
                            <form method="POST" action="{{ route('contracts.templates.destroy', $t) }}" onsubmit="return confirm('Hapus template ini?')">
                                @csrf @method('DELETE')
                                <button type="submit" class="inline-flex items-center gap-1 px-2.5 py-1.5 bg-red-50 text-red-600 text-xs font-medium rounded-lg hover:bg-red-100">
                                    <i class="fas fa-trash"></i>
                                </button>
                            </form>
                            @endunless
                            @endif
                        </div>
                    </td>
                </tr>
                @empty
                <tr><td colspan="5" class="px-5 py-10 text-center text-gray-400">Belum ada template.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
