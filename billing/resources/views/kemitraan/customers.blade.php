@extends('layouts.app')
@section('title', 'Pelanggan Reseller')
@section('breadcrumb')
<a href="#" class="text-gray-400 hover:text-gray-600"><i class="fas fa-handshake mr-1"></i> Kemitraan</a>
<span class="mx-1 text-gray-300">/</span>
<span class="text-gray-700">Pelanggan</span>
@endsection

@section('content')
<div class="space-y-4">
    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Pelanggan Reseller</h1>
            <p class="text-gray-500 text-sm mt-1">Pelanggan yang terdaftar di bawah salah satu reseller.</p>
        </div>
        <div class="flex items-center gap-2 flex-wrap">
            <button type="button" onclick="document.getElementById('modal-sync-mikrotik').classList.remove('hidden')"
                    class="inline-flex items-center gap-2 px-4 py-2 bg-white border border-red-200 text-red-600 text-sm font-medium rounded-xl hover:bg-red-50 hover:border-red-300 transition-colors">
                <i class="fas fa-network-wired"></i> <span class="hidden md:inline">Sinkronkan ke MikroTik</span>
            </button>
            <div x-data="{open:false}" class="relative">
                <button @click="open=!open" class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700">
                    <i class="fas fa-plus"></i> Tambah Pelanggan <i class="fas fa-chevron-down text-xs"></i>
                </button>
                <div x-show="open" @click.away="open=false" x-cloak class="absolute right-0 mt-1 bg-white border border-gray-200 rounded-xl shadow-lg py-1 w-64 z-30 max-h-72 overflow-y-auto">
                    <div class="px-4 py-2 text-[11px] font-semibold text-gray-500 uppercase border-b border-gray-100">Pilih Reseller</div>
                    @forelse ($resellers as $r)
                    <a href="{{ route('customers_reseller.create', ['reseller_id' => $r->id]) }}"
                       class="block px-4 py-2 text-sm text-gray-700 hover:bg-blue-50 hover:text-blue-700">
                        <i class="fas fa-handshake mr-1.5 text-purple-500 text-xs"></i>{{ $r->name }}
                    </a>
                    @empty
                    <p class="px-4 py-3 text-xs text-gray-400">Belum ada reseller. <a href="{{ route('kemitraan.reseller.create') }}" class="text-blue-600 hover:underline">Buat reseller dulu</a>.</p>
                    @endforelse
                </div>
            </div>
        </div>
    </div>

    @if(session('success'))<div class="bg-green-50 border border-green-200 text-green-700 px-4 py-2.5 rounded-xl text-sm">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="bg-red-50 border border-red-200 text-red-700 px-4 py-2.5 rounded-xl text-sm">{{ session('error') }}</div>@endif

    @include('partials.mikrotik-sync-status')
    @include('partials.isolir-sync-status')

    <div class="bg-white rounded-xl border border-gray-200 shadow-sm">
        <form method="GET" class="p-4 border-b border-gray-200 flex flex-wrap gap-2">
            <input type="text" name="search" value="{{ request('search') }}" placeholder="Cari nama / ID / WhatsApp…"
                   class="flex-1 min-w-[240px] border border-gray-300 rounded-lg px-3 py-1.5 text-sm">
            <select name="reseller_id" class="border border-gray-300 rounded-lg px-3 py-1.5 text-sm">
                <option value="">— Semua Reseller —</option>
                @foreach ($resellers as $r)
                <option value="{{ $r->id }}" @selected(request('reseller_id') == $r->id)>{{ $r->name }}</option>
                @endforeach
            </select>
            <select name="status" class="border border-gray-300 rounded-lg px-3 py-1.5 text-sm">
                <option value="">— Semua Status —</option>
                <option value="active"        @selected(request('status')==='active')>Aktif</option>
                <option value="isolir"        @selected(request('status')==='isolir')>Isolir</option>
                <option value="off_sementara" @selected(request('status')==='off_sementara')>Off Sementara</option>
                <option value="inactive"      @selected(request('status')==='inactive')>Off Permanen</option>
            </select>
            <button class="px-3 py-1.5 rounded-lg bg-gray-700 text-white text-sm hover:bg-gray-800"><i class="fas fa-filter"></i></button>
            @if(request()->hasAny(['search','reseller_id','status']))
            <a href="{{ route('kemitraan.customers') }}" class="px-3 py-1.5 rounded-lg border border-gray-300 text-sm hover:bg-gray-50">Reset</a>
            @endif
        </form>

        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 border-b border-gray-200">
                    <tr>
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">ID</th>
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Nama</th>
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Reseller</th>
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Paket</th>
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">WhatsApp</th>
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @forelse ($customers as $c)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-1.5"><span class="font-mono text-xs font-medium text-blue-600">{{ $c->customer_id }}</span></td>
                        <td class="px-4 py-1.5"><a href="{{ route('customers_reseller.show', $c) }}" class="text-sm font-medium text-gray-800 hover:text-blue-600">{{ $c->name }}</a></td>
                        <td class="px-4 py-1.5">
                            @if($c->reseller)
                            <span class="inline-flex items-center px-2 py-0.5 text-[11px] font-medium rounded-full bg-purple-100 text-purple-700">
                                <i class="fas fa-handshake text-[9px] mr-1"></i>{{ $c->reseller->name }}
                            </span>
                            @else
                            <span class="text-xs text-gray-300">—</span>
                            @endif
                        </td>
                        <td class="px-4 py-1.5">
                            @if($c->package)
                            @php
                                $rowAddons   = isset($allAddons) ? $allAddons->only($c->addon_ids ?? []) : collect();
                                $addonsTotal = $rowAddons->sum(fn($a) => (float) $a->price);
                                $grandTotal  = (float) $c->package->price + $addonsTotal;
                            @endphp
                            <div class="text-xs text-gray-700">
                                {{ $c->package->name }}
                                @if($rowAddons->isNotEmpty())
                                    <span class="text-gray-400">+ {{ $rowAddons->pluck('name')->join(' + ') }}</span>
                                @endif
                            </div>
                            @if($rowAddons->isNotEmpty())
                            <div class="text-[10px] text-gray-400">
                                Rp {{ number_format((float)$c->package->price, 0, ',', '.') }}
                                @foreach($rowAddons as $a)
                                    + {{ number_format((float)$a->price, 0, ',', '.') }}
                                @endforeach
                            </div>
                            @endif
                            <div class="text-[11px] text-gray-400">Rp {{ number_format($grandTotal, 0, ',', '.') }}/bln</div>
                            @else <span class="text-xs text-gray-300">—</span>
                            @endif
                        </td>
                        <td class="px-4 py-1.5 text-xs text-gray-600">{{ $c->whatsapp }}</td>
                        <td class="px-4 py-1.5">
                            @if($c->status === 'off_sementara')
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-purple-100 text-purple-700">Off Sementara</span>
                            @elseif($c->status === 'inactive')
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-gray-100 text-gray-600">Off Permanen</span>
                            @else
                                <span class="badge-{{ $c->status }}">{{ ucfirst($c->status) }}</span>
                            @endif
                            @if($c->service_status === 'isolir')
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-medium bg-red-100 text-red-700 ml-1">Isolir</span>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="6" class="text-center py-12 text-gray-400">
                        <i class="fas fa-users text-4xl mb-2 block"></i>Belum ada pelanggan reseller.
                    </td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-4 border-t border-gray-200">{{ $customers->links() }}</div>
    </div>
</div>
@endsection
