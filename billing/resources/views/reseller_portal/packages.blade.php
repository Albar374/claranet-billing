@extends('layouts.reseller-portal')
@section('title', 'Paket Internet')
@section('header', 'Paket Internet')

@section('content')
<div class="space-y-5">

    {{-- Header --}}
    <div class="flex items-start justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Paket Internet</h1>
            <p class="text-sm text-gray-500 mt-1">Daftar paket yang dapat Anda gunakan saat menambahkan pelanggan baru.</p>
        </div>
        <div class="flex items-start gap-3 flex-wrap">
            <button type="button" onclick="document.getElementById('modal-import-pkg').classList.remove('hidden')"
                    style="background-color:#d97706;color:#fff;"
                    class="inline-flex items-center gap-2 px-4 py-2 text-sm font-medium rounded-xl hover:opacity-90 transition-opacity">
                <i class="fas fa-file-csv"></i> Import / Export
            </button>
            <div class="text-right">
                <p class="text-xs text-gray-400">Total paket aktif</p>
                <p class="text-2xl font-bold text-blue-600">{{ $packages->count() + ($ownedPackages?->count() ?? 0) }}</p>
            </div>
        </div>
    </div>

    @if(session('success'))<div class="px-4 py-2.5 bg-green-50 border border-green-200 text-green-700 text-sm rounded-xl">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="px-4 py-2.5 bg-red-50 border border-red-200 text-red-700 text-sm rounded-xl">{{ session('error') }}</div>@endif

    {{-- Section: Paket milik reseller sendiri (yang dibuat via import) --}}
    @if(!empty($ownedPackages) && $ownedPackages->isNotEmpty())
    <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4">
        <h3 class="text-sm font-bold text-gray-800 mb-3 flex items-center gap-2">
            <i class="fas fa-user-tag text-blue-500"></i> Paket Milik Anda
            <span class="text-xs text-gray-400 font-normal">— dibuat via import / oleh admin kemitraan</span>
        </h3>
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-3">
            @foreach($ownedPackages as $pkg)
            <div class="border border-gray-200 rounded-lg p-3 hover:border-blue-300 transition-colors">
                <div class="flex items-start justify-between mb-1">
                    <p class="font-bold text-gray-800 text-sm">{{ $pkg->name }}</p>
                    @if($pkg->is_active)
                    <span class="px-2 py-0.5 text-[10px] rounded-full bg-green-100 text-green-700">Aktif</span>
                    @else
                    <span class="px-2 py-0.5 text-[10px] rounded-full bg-gray-100 text-gray-600">Nonaktif</span>
                    @endif
                </div>
                <p class="text-xs text-gray-500 mb-2">{{ $pkg->description ?: '—' }}</p>
                <div class="flex items-center justify-between text-xs">
                    <span class="font-mono text-gray-600">{{ $pkg->speed_limit ?? '—' }}</span>
                    <span class="font-bold text-blue-700">Rp {{ number_format($pkg->price, 0, ',', '.') }}/bln</span>
                </div>
                <p class="text-[10px] text-gray-400 mt-1.5">{{ $customerCounts[$pkg->id] ?? 0 }} pelanggan</p>
            </div>
            @endforeach
        </div>
    </div>
    @endif

    {{-- Empty state --}}
    @if($packages->isEmpty())
    <div class="bg-amber-50 border border-amber-200 rounded-xl p-6 text-center">
        <i class="fas fa-box-open text-4xl text-amber-400 mb-3 block"></i>
        <h3 class="font-semibold text-amber-800 mb-1">Belum Ada Paket Yang Di-assign</h3>
        <p class="text-sm text-amber-700">Hubungi admin untuk meminta akses ke paket internet. Anda tidak dapat menambahkan pelanggan baru sebelum paket di-assign.</p>
    </div>
    @else

    {{-- Grid Card Paket --}}
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
        @foreach($packages as $pkg)
        @php
            $count = (int) ($customerCounts[$pkg->id] ?? 0);
            $price = $pkg->pivot?->price ?: $pkg->price;
            $hasCustomPrice = $pkg->pivot?->price && $pkg->pivot->price != $pkg->price;
        @endphp
        <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden hover:shadow-md transition-shadow">
            {{-- Header dengan gradient --}}
            <div class="bg-gradient-to-br from-blue-600 to-indigo-600 px-5 py-4">
                <div class="flex items-start justify-between gap-2">
                    <div class="flex-1 min-w-0">
                        <h3 class="text-base font-bold text-white truncate">{{ $pkg->name }}</h3>
                        @if($pkg->type)
                        <p class="text-[11px] text-blue-100 mt-0.5 uppercase tracking-wide">{{ $pkg->type }}</p>
                        @endif
                    </div>
                    <div class="shrink-0 px-2 py-0.5 bg-white/20 rounded-full">
                        <span class="text-[10px] font-medium text-white">{{ $pkg->billing_cycle === 'yearly' ? 'Tahunan' : 'Bulanan' }}</span>
                    </div>
                </div>
                <div class="mt-3">
                    <p class="text-2xl font-extrabold text-white font-mono">Rp {{ number_format($price, 0, ',', '.') }}</p>
                    <p class="text-[11px] text-blue-100">/ {{ $pkg->billing_cycle === 'yearly' ? 'tahun' : 'bulan' }}</p>
                    @if($hasCustomPrice)
                    <p class="text-[10px] text-blue-200 mt-1">
                        <i class="fas fa-tag"></i> Harga khusus reseller (umum: Rp {{ number_format($pkg->price, 0, ',', '.') }})
                    </p>
                    @endif
                </div>
            </div>

            {{-- Body detail --}}
            <div class="p-5 space-y-3 text-sm">
                @if($pkg->speed_limit)
                <div class="flex items-center justify-between">
                    <span class="text-gray-500 flex items-center gap-1.5">
                        <i class="fas fa-gauge-high text-blue-500 text-xs"></i> Kecepatan
                    </span>
                    <span class="font-mono font-semibold text-gray-800">{{ $pkg->speed_limit }}</span>
                </div>
                @endif

                @if($pkg->speed_download || $pkg->speed_upload)
                <div class="flex items-center justify-between">
                    <span class="text-gray-500 flex items-center gap-1.5">
                        <i class="fas fa-arrow-down text-emerald-500 text-xs"></i>
                        <i class="fas fa-arrow-up text-orange-500 text-xs"></i>
                        Down / Up
                    </span>
                    <span class="font-mono font-medium text-gray-700 text-xs">{{ $pkg->speed_label }}</span>
                </div>
                @endif

                @if($pkg->mikrotik_profile)
                <div class="flex items-center justify-between">
                    <span class="text-gray-500 flex items-center gap-1.5">
                        <i class="fas fa-server text-purple-500 text-xs"></i> Profile MikroTik
                    </span>
                    <span class="font-mono text-xs text-gray-700">{{ $pkg->mikrotik_profile }}</span>
                </div>
                @endif

                <div class="flex items-center justify-between pt-3 border-t border-gray-100">
                    <span class="text-gray-500 flex items-center gap-1.5">
                        <i class="fas fa-users text-gray-400 text-xs"></i> Pelanggan Anda
                    </span>
                    <span class="font-bold text-blue-700">{{ number_format($count) }}</span>
                </div>

                @if($pkg->description)
                <p class="text-xs text-gray-500 italic pt-2 border-t border-gray-100 line-clamp-2">{{ $pkg->description }}</p>
                @endif
            </div>
        </div>
        @endforeach
    </div>

    {{-- Info footer --}}
    <div class="bg-blue-50 border border-blue-100 rounded-xl p-4 flex items-start gap-3 text-sm">
        <i class="fas fa-info-circle text-blue-500 mt-0.5"></i>
        <div class="text-blue-700">
            <p class="font-medium">Paket dikelola oleh admin</p>
            <p class="text-xs text-blue-600 mt-0.5">Untuk menambah/menonaktifkan paket atau mengubah harga khusus reseller, hubungi admin.</p>
        </div>
    </div>
    @endif

</div>

{{-- ═══ MODAL IMPORT / EXPORT PAKET ═══ --}}
<div id="modal-import-pkg" class="hidden fixed inset-0 flex items-center justify-center p-4" style="z-index:10000;background:rgba(0,0,0,0.5)">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-lg">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100">
            <h3 class="font-bold text-gray-800"><i class="fas fa-file-csv mr-2 text-amber-500"></i>Import / Export Paket</h3>
            <button type="button" onclick="document.getElementById('modal-import-pkg').classList.add('hidden')" class="text-gray-400 hover:text-gray-600">
                <i class="fas fa-times"></i>
            </button>
        </div>
        <div class="p-6 space-y-5">
            <div class="bg-gray-50 border border-gray-200 rounded-xl p-4 space-y-3">
                <p class="text-sm font-semibold text-gray-700"><i class="fas fa-download mr-1.5 text-gray-500"></i>Download Template / Data Paket</p>
                <a href="{{ route('reseller.packages.template') }}"
                   class="flex items-center gap-3 px-4 py-2.5 bg-white border border-gray-200 rounded-xl hover:border-blue-300 hover:bg-blue-50 transition-colors group">
                    <span class="w-8 h-8 flex items-center justify-center bg-blue-100 rounded-lg group-hover:bg-blue-200 transition-colors">
                        <i class="fas fa-file-alt text-blue-600 text-sm"></i>
                    </span>
                    <div>
                        <p class="text-sm font-semibold text-gray-700">Download Template Paket Anda</p>
                        <p class="text-xs text-gray-400">.xlsx — berisi data paket Anda + petunjuk + referensi profile MikroTik</p>
                    </div>
                    <i class="fas fa-arrow-down ml-auto text-gray-400 group-hover:text-blue-500"></i>
                </a>
            </div>
            <form method="POST" action="{{ route('reseller.packages.import') }}" enctype="multipart/form-data" class="space-y-3">
                @csrf
                <p class="text-sm font-semibold text-gray-700"><i class="fas fa-upload mr-1.5 text-gray-500"></i>Import Paket dari File</p>
                <div class="bg-amber-50 border border-amber-200 rounded-xl p-3 text-xs text-amber-800 space-y-1">
                    <ul class="list-disc list-inside space-y-0.5">
                        <li>Kolom <strong>name</strong>, <strong>type</strong>, dan <strong>price</strong> wajib diisi.</li>
                        <li>Paket otomatis tercatat sebagai milik Anda (reseller).</li>
                        <li>Paket dengan nama yang sudah ada akan dilewati (skip).</li>
                    </ul>
                </div>
                <div>
                    <input type="file" name="file" accept=".xlsx,.xls,.csv" required
                           class="w-full text-sm text-gray-600 file:mr-3 file:py-2 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-amber-50 file:text-amber-700 hover:file:bg-amber-100 border border-gray-300 rounded-xl px-3 py-2 cursor-pointer">
                </div>
                <div class="flex justify-end gap-2">
                    <button type="button" onclick="document.getElementById('modal-import-pkg').classList.add('hidden')"
                            class="px-4 py-2 text-sm text-gray-600 bg-gray-100 hover:bg-gray-200 rounded-xl">Batal</button>
                    <button type="submit" class="px-4 py-2 text-sm font-semibold text-white bg-amber-500 hover:bg-amber-600 rounded-xl flex items-center gap-2">
                        <i class="fas fa-upload text-xs"></i> Import Sekarang
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
