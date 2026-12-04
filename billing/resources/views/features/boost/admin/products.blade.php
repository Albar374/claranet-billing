@extends('layouts.app')
@section('title', 'Produk Speed Boost')
@section('breadcrumb')
<a href="{{ route('boosts.index') }}" class="text-gray-400 hover:text-gray-600"><i class="fas fa-bolt mr-1"></i> Speed Boost</a>
<i class="fas fa-chevron-right text-gray-300 text-xs"></i>
<span class="text-gray-600">Produk</span>
@endsection

@section('content')
<div class="space-y-5">
    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Produk Speed Boost</h1>
            <p class="text-gray-500 text-sm mt-1">Pilihan tambahan kecepatan sementara yang bisa dibeli pelanggan dari saldo.</p>
        </div>
        @if($canManage)
        <div class="flex items-center gap-2">
            @if(\Illuminate\Support\Facades\Route::has('settings.import'))
            <a href="{{ route('settings.import') }}#form-imp-boost-produk" title="Impor / ekspor massal lewat Pengaturan › Import Data"
               class="inline-flex items-center gap-2 px-4 py-2.5 bg-white border border-emerald-300 text-emerald-700 text-sm font-medium rounded-xl hover:bg-emerald-50">
                <i class="fas fa-file-import"></i> Impor
            </a>
            @endif
            <a href="{{ route('boosts.products.create') }}" class="inline-flex items-center gap-2 px-4 py-2.5 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700">
                <i class="fas fa-plus"></i> Tambah Produk
            </a>
        </div>
        @endif
    </div>

    @include('features.boost.admin._tabs')

    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                    <tr>
                        <th class="px-5 py-3 text-left">Produk</th>
                        <th class="px-5 py-3 text-left">Kecepatan</th>
                        <th class="px-5 py-3 text-left">Profil MikroTik</th>
                        <th class="px-5 py-3 text-left">Durasi</th>
                        <th class="px-5 py-3 text-right">Harga</th>
                        <th class="px-5 py-3 text-center">Terjual / Aktif</th>
                        <th class="px-5 py-3 text-center">Status</th>
                        <th class="px-5 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($products as $p)
                    <tr class="hover:bg-gray-50">
                        <td class="px-5 py-3">
                            <p class="font-medium text-gray-800">{{ $p->name }}</p>
                            @if($p->description)<p class="text-xs text-gray-400">{{ \Illuminate\Support\Str::limit($p->description, 80) }}</p>@endif
                        </td>
                        <td class="px-5 py-3 text-gray-700">{{ \App\Support\Features\Boost::speedLabel($p) }}
                            @if($p->rateLimit())<p class="text-xs text-gray-400 font-mono">{{ $p->rateLimit() }}</p>@endif
                        </td>
                        <td class="px-5 py-3 text-xs text-gray-500 font-mono">{{ $p->mikrotik_profile ?: 'otomatis' }}</td>
                        <td class="px-5 py-3 text-gray-700">{{ \App\Support\Features\Boost::durationLabel((int) $p->duration_hours) }}</td>
                        <td class="px-5 py-3 text-right font-bold text-gray-800">{{ \App\Support\Features\Boost::rp($p->price) }}</td>
                        <td class="px-5 py-3 text-center text-gray-600">{{ $p->sold_count }} / <span class="text-green-600 font-medium">{{ $p->active_count }}</span></td>
                        <td class="px-5 py-3 text-center">
                            @if($p->is_active)
                            <span class="inline-flex px-2 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-700">Aktif</span>
                            @else
                            <span class="inline-flex px-2 py-0.5 rounded-full text-xs font-medium bg-gray-100 text-gray-500">Nonaktif</span>
                            @endif
                        </td>
                        <td class="px-5 py-3 text-right whitespace-nowrap">
                            @if($canManage)
                            <a href="{{ route('boosts.products.edit', $p) }}" class="inline-flex items-center gap-1 px-3 py-1.5 bg-blue-50 text-blue-600 text-xs font-medium rounded-lg hover:bg-blue-100">
                                <i class="fas fa-pen"></i> Edit
                            </a>
                            <form method="POST" action="{{ route('boosts.products.destroy', $p) }}" class="inline" onsubmit="return confirm('Hapus produk {{ addslashes($p->name) }}? Produk yang pernah dibeli hanya dinonaktifkan.')">
                                @csrf @method('DELETE')
                                <button type="submit" class="inline-flex items-center gap-1 px-3 py-1.5 bg-red-50 text-red-600 text-xs font-medium rounded-lg hover:bg-red-100">
                                    <i class="fas fa-trash"></i>
                                </button>
                            </form>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="8" class="px-5 py-10 text-center text-gray-400">Belum ada produk Speed Boost.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="bg-blue-50 border border-blue-100 rounded-xl p-4 text-xs text-blue-800 space-y-1">
        <p class="font-semibold"><i class="fas fa-circle-info mr-1"></i> Cara boost diterapkan</p>
        <p><b>RADIUS</b>: pelanggan dipindah ke group <code>&lt;group paket&gt;-BOOST&lt;id&gt;</code> (pool sama dengan paket, rate limit boost), lalu sesi diputus agar modem redial.</p>
        <p><b>MikroTik lokal (PPPoE)</b>: profil PPPoE diganti ke profil boost — isi "Profil MikroTik" untuk memakai profil yang sudah ada, atau kosongkan agar dibuat otomatis <code>&lt;profil paket&gt;-BOOST&lt;id&gt;</code>.</p>
        <p><b>IP statis</b>: max-limit Simple Queue pelanggan diganti sementara.</p>
        <p>Saat habis, kecepatan kembali ke paket pelanggan <b>saat itu</b>. Pelanggan yang diisolir selama boost tetap terisolir.</p>
    </div>
</div>
@endsection
