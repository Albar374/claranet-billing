@extends('layouts.app')
@section('title', 'Addons Reseller')
@section('breadcrumb')<span class="text-gray-400">Kemitraan / Paket / Addons</span>@endsection
@section('content')
<div class="space-y-4">
    @if(session('success'))<div class="px-4 py-2.5 bg-green-50 border border-green-200 text-green-700 text-sm rounded-xl">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="px-4 py-2.5 bg-red-50 border border-red-200 text-red-700 text-sm rounded-xl">{{ session('error') }}</div>@endif

    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-xl font-bold text-gray-800">Addons Reseller</h1>
            <p class="text-xs text-gray-500 mt-1">Daftar addons milik semua reseller. Reseller mengelola sendiri addon-nya dari portal mereka.</p>
        </div>
    </div>

    {{-- Filter --}}
    <form method="GET" class="bg-white rounded-xl shadow-sm border border-gray-100 p-4 flex flex-wrap gap-2 items-center">
        <label class="text-xs font-medium text-gray-600">Filter Reseller:</label>
        <select name="reseller_id" onchange="this.form.submit()"
                class="px-3 py-1.5 border rounded-lg text-sm bg-white">
            <option value="">— Semua Reseller —</option>
            @foreach($resellers as $r)
            <option value="{{ $r->id }}" @selected($resellerId == $r->id)>{{ $r->name }}</option>
            @endforeach
        </select>
        @if($resellerId)
        <a href="{{ route('kemitraan.paket.addon.index') }}" class="text-xs text-gray-500 hover:text-gray-700 underline">Reset</a>
        @endif
        <span class="ml-auto text-xs text-gray-400">
            <i class="fas fa-info-circle"></i> Total: <b class="text-gray-700">{{ $addons->count() }}</b> addon
        </span>
    </form>

    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
        <div class="overflow-x-auto"><table class="w-full text-sm">
            <thead class="bg-gray-50 text-gray-500 text-xs uppercase tracking-wide">
                <tr>
                    <th class="px-4 py-2 text-left w-10">#</th>
                    <th class="px-4 py-2 text-left">Reseller Pemilik</th>
                    <th class="px-4 py-2 text-left">Nama Addon</th>
                    <th class="px-4 py-2 text-left">Deskripsi</th>
                    <th class="px-4 py-2 text-right">Harga</th>
                    <th class="px-4 py-2 text-center">Urutan</th>
                    <th class="px-4 py-2 text-center">Status</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse($addons as $i => $a)
                <tr class="hover:bg-gray-50">
                    <td class="px-4 py-2 text-xs text-gray-400">{{ $i + 1 }}</td>
                    <td class="px-4 py-2">
                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs font-medium bg-purple-100 text-purple-700">
                            <i class="fas fa-handshake text-[10px]"></i>
                            {{ $a->reseller?->name ?? '—' }}
                        </span>
                    </td>
                    <td class="px-4 py-2 font-medium text-gray-800">{{ $a->name }}</td>
                    <td class="px-4 py-2 text-xs text-gray-500 max-w-xs truncate">{{ $a->description ?: '—' }}</td>
                    <td class="px-4 py-2 text-right font-mono text-gray-800">Rp {{ number_format($a->price, 0, ',', '.') }}</td>
                    <td class="px-4 py-2 text-center text-xs text-gray-500">{{ $a->sort_order }}</td>
                    <td class="px-4 py-2 text-center">
                        @if($a->is_active)
                        <span class="px-2 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-700">Aktif</span>
                        @else
                        <span class="px-2 py-0.5 rounded-full text-xs font-medium bg-gray-100 text-gray-500">Nonaktif</span>
                        @endif
                    </td>
                </tr>
                @empty
                <tr><td colspan="7" class="px-4 py-12 text-center text-gray-400">
                    <i class="fas fa-puzzle-piece text-3xl mb-2 block opacity-40"></i>
                    {{ $resellerId ? 'Reseller terpilih belum punya addon.' : 'Belum ada reseller yang membuat addon.' }}
                </td></tr>
                @endforelse
            </tbody>
        </table></div>
    </div>

    <div class="bg-blue-50 border border-blue-200 rounded-xl px-4 py-3 text-xs text-blue-700 flex items-start gap-2">
        <i class="fas fa-info-circle mt-0.5"></i>
        <div>
            <p class="font-semibold mb-0.5">Read-only — Addons reseller dikelola dari portal mereka</p>
            <p>Setiap reseller punya addons sendiri yang dipakai untuk pelanggan mereka. Admin hanya bisa melihat (tidak edit/hapus). Untuk mengelola addons admin (untuk pelanggan utama non-reseller), buka <a href="{{ route('addons.index') }}" class="underline font-medium">Pengaturan / Addons</a>.</p>
        </div>
    </div>
</div>
@endsection
