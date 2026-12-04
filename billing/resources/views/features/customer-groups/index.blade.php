@extends('layouts.app')
@section('title', 'Akun Induk')
@section('breadcrumb')
<span class="text-gray-400"><i class="fas fa-sitemap mr-1"></i> Akun Induk</span>
@endsection

@section('content')
@php
    $inp = 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500';
@endphp
<div class="space-y-5" x-data="{ create: {{ $errors->any() ? 'true' : 'false' }} }">

    <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Akun Induk</h1>
            <p class="text-gray-500 text-sm mt-1">Satu pemilik / perusahaan (mis. pemilik kos, klien korporat) dengan banyak layanan. Invoice tetap per layanan, PIC menerima satu tagihan gabungan dan bisa membayar sekaligus.</p>
        </div>
        @if($canManage)
        <button type="button" @click="create = !create" class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-lg hover:bg-blue-700">
            <i class="fas fa-plus"></i> Akun Induk Baru
        </button>
        @endif
    </div>

    @if(!$enabled)
    <div class="px-4 py-3 bg-yellow-50 border border-yellow-200 text-yellow-800 text-sm rounded-xl">
        <i class="fas fa-circle-pause mr-1"></i> Fitur Akun Induk sedang <b>nonaktif</b>: WA invoice anggota tetap dikirim seperti biasa. Data akun induk tetap tersimpan.
    </div>
    @endif

    @if($errors->any())
    <div class="px-4 py-3 bg-red-50 border border-red-200 text-red-700 text-sm rounded-xl">
        <ul class="list-disc pl-5 space-y-0.5">
            @foreach($errors->all() as $err)<li>{{ $err }}</li>@endforeach
        </ul>
    </div>
    @endif

    @if($canManage)
    <form method="POST" action="{{ route('customer-groups.store') }}" x-show="create" x-cloak class="bg-white rounded-xl border border-gray-100 shadow-sm p-5 space-y-4">
        @csrf
        <h2 class="font-semibold text-gray-800"><i class="fas fa-sitemap text-blue-500 mr-1"></i> Akun Induk Baru</h2>
        @include('features.customer-groups._form', ['group' => null])
        <div class="flex justify-end gap-2">
            <button type="button" @click="create = false" class="px-4 py-2 text-sm text-gray-600 hover:bg-gray-100 rounded-lg">Batal</button>
            <button type="submit" class="px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-lg hover:bg-blue-700"><i class="fas fa-save mr-1"></i> Simpan</button>
        </div>
    </form>
    @endif

    <div class="bg-white rounded-xl border border-gray-100 shadow-sm">
        <div class="p-4 border-b border-gray-100 flex flex-col sm:flex-row gap-3 sm:items-center sm:justify-between">
            <form method="GET" class="flex gap-2 w-full sm:w-auto">
                <input type="text" name="q" value="{{ $q }}" placeholder="Cari nama / PIC / nomor…" class="{{ $inp }} sm:w-72">
                <button class="px-3 py-2 bg-gray-100 text-gray-700 text-sm rounded-lg hover:bg-gray-200"><i class="fas fa-search"></i></button>
                @unless(auth()->user()?->hidesNominal())
                <a href="{{ route('customer-groups.export', request()->query()) }}" class="inline-flex items-center gap-1.5 px-3 py-2 bg-green-600 text-white text-sm rounded-lg hover:bg-green-700 whitespace-nowrap">
                    <i class="fas fa-file-excel"></i> Ekspor Excel
                </a>
                @endunless
                @if($canManage && \Illuminate\Support\Facades\Route::has('settings.import'))
                <a href="{{ route('settings.import') }}#form-imp-akun-induk-anggota" title="Impor anggota akun induk (Pengaturan › Import Data)" class="inline-flex items-center gap-1.5 px-3 py-2 bg-white border border-gray-200 text-gray-700 text-sm rounded-lg hover:bg-gray-50 whitespace-nowrap">
                    <i class="fas fa-file-import"></i> Impor
                </a>
                @endif
            </form>
            @if($canManage)
            <form method="POST" action="{{ route('customer-groups.settings') }}" class="flex items-center gap-2 text-sm text-gray-600">
                @csrf
                <input type="hidden" name="enabled" value="0">
                <label class="inline-flex items-center gap-2">
                    <input type="checkbox" name="enabled" value="1" @checked($enabled) onchange="this.form.submit()" class="rounded">
                    Fitur Akun Induk aktif
                </label>
            </form>
            @endif
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-gray-500 text-xs uppercase">
                    <tr>
                        <th class="text-left px-4 py-3">Akun Induk</th>
                        <th class="text-left px-4 py-3">PIC</th>
                        <th class="text-center px-4 py-3">Layanan</th>
                        <th class="text-left px-4 py-3">Mode Tagihan</th>
                        <th class="text-left px-4 py-3">WA Anggota</th>
                        <th class="px-4 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($groups as $g)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-3">
                            <a href="{{ route('customer-groups.show', $g) }}" class="font-medium text-blue-700 hover:underline">{{ $g->name }}</a>
                            @if($g->npwp)<p class="text-xs text-gray-400">NPWP {{ $g->npwp }}</p>@endif
                        </td>
                        <td class="px-4 py-3">
                            <p class="text-gray-700">{{ $g->pic_name ?: '-' }}</p>
                            <p class="text-xs text-gray-400">{{ $g->pic_phone ?: '' }}</p>
                        </td>
                        <td class="px-4 py-3 text-center font-semibold">{{ $g->members_count }}</td>
                        <td class="px-4 py-3">
                            <span class="inline-flex px-2 py-0.5 rounded-full text-xs font-medium {{ $g->isConsolidated() ? 'bg-blue-100 text-blue-700' : 'bg-gray-100 text-gray-600' }}">{{ $g->modeLabel() }}</span>
                        </td>
                        <td class="px-4 py-3 text-xs">
                            @if($g->isConsolidated() && !$g->notify_members)
                            <span class="text-orange-600"><i class="fas fa-bell-slash mr-1"></i> Tidak dikirim</span>
                            @else
                            <span class="text-gray-500"><i class="fas fa-bell mr-1"></i> Dikirim</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-right">
                            <a href="{{ route('customer-groups.show', $g) }}" class="text-blue-600 hover:underline text-xs">Detail <i class="fas fa-chevron-right"></i></a>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="6" class="px-4 py-10 text-center text-gray-400">Belum ada akun induk.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($groups->hasPages())
        <div class="p-4 border-t border-gray-100">{{ $groups->links() }}</div>
        @endif
    </div>
</div>
@endsection
