@extends('layouts.reseller-portal')
@section('title', 'Calon Pelanggan')
@section('header', 'Calon Pelanggan')

@section('content')
<div class="space-y-5" x-data="{ approveModal: false, approveName: '', approveAction: '' }">

    <div class="flex items-center justify-between flex-wrap gap-3">
        <form method="GET" class="flex items-center gap-2">
            <div class="relative">
                <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-xs"></i>
                <input type="text" name="search" value="{{ request('search') }}" placeholder="Cari nama / WA..."
                       class="pl-8 pr-4 py-2 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-400 bg-white w-56">
            </div>
            <button type="submit" class="px-3 py-2 bg-gray-100 text-gray-600 rounded-xl text-sm hover:bg-gray-200 transition-colors">Cari</button>
        </form>
        <a href="{{ route('reseller.prospects.create') }}" class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700 transition-colors">
            <i class="fas fa-plus"></i> Tambah Calon Pelanggan
        </a>
    </div>

    @if(session('success'))<div class="px-4 py-2.5 bg-green-50 border border-green-200 text-green-700 text-sm rounded-xl">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="px-4 py-2.5 bg-red-50 border border-red-200 text-red-700 text-sm rounded-xl">{{ session('error') }}</div>@endif

    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead>
                    <tr class="border-b border-gray-100 bg-gray-50">
                        <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Nama</th>
                        <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase">WhatsApp</th>
                        <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Paket</th>
                        <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Zona</th>
                        <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Tgl Daftar</th>
                        <th class="px-5 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                    @forelse($prospects as $p)
                    <tr class="hover:bg-gray-50">
                        <td class="px-5 py-3">
                            <div class="flex items-center gap-3">
                                <div class="w-8 h-8 rounded-lg bg-orange-100 flex items-center justify-center text-orange-600 font-bold text-sm shrink-0">
                                    {{ strtoupper(substr($p->name, 0, 1)) }}
                                </div>
                                <div>
                                    <p class="text-sm font-medium text-gray-800">{{ $p->name }}</p>
                                    <p class="text-xs text-gray-400">{{ Str::limit($p->address, 40) }}</p>
                                </div>
                            </div>
                        </td>
                        <td class="px-5 py-3 text-sm text-gray-600">{{ $p->whatsapp ?? '-' }}</td>
                        <td class="px-5 py-3 text-sm text-gray-700">{{ $p->package?->name ?? '-' }}</td>
                        <td class="px-5 py-3 text-sm text-gray-600">{{ $p->zone?->name ?? '-' }}</td>
                        <td class="px-5 py-3 text-xs text-gray-500">{{ $p->created_at->format('d M Y') }}</td>
                        <td class="px-5 py-3">
                            <div class="flex items-center justify-end gap-1">
                                <a href="{{ route('reseller.prospects.show', $p) }}" class="px-2.5 py-1.5 text-xs bg-gray-100 text-gray-700 rounded-lg hover:bg-gray-200 transition-colors" title="Detail"><i class="fas fa-eye"></i></a>
                                <a href="{{ route('reseller.prospects.edit', $p) }}" class="px-2.5 py-1.5 text-xs bg-amber-50 text-amber-700 rounded-lg hover:bg-amber-100 transition-colors" title="Edit"><i class="fas fa-pen"></i></a>
                                <button type="button"
                                        @click="approveModal=true; approveName='{{ addslashes($p->name) }}'; approveAction='{{ route('reseller.prospects.approve', $p) }}'"
                                        class="px-2.5 py-1.5 text-xs bg-green-50 text-green-700 rounded-lg hover:bg-green-100 transition-colors" title="Setujui">
                                    <i class="fas fa-check"></i>
                                </button>
                                <form method="POST" action="{{ route('reseller.prospects.destroy', $p) }}"
                                      onsubmit="return confirm('Hapus calon pelanggan ini?')">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="px-2.5 py-1.5 text-xs bg-red-50 text-red-700 rounded-lg hover:bg-red-100 transition-colors" title="Hapus"><i class="fas fa-trash"></i></button>
                                </form>
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="6" class="px-5 py-12 text-center text-gray-400 text-sm">
                        <i class="fas fa-user-clock text-3xl text-gray-200 mb-3 block"></i>
                        Belum ada calon pelanggan.
                        <a href="{{ route('reseller.prospects.create') }}" class="text-blue-600 hover:underline ml-1">Tambah sekarang →</a>
                    </td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($prospects->hasPages())
        <div class="px-5 py-3 border-t border-gray-100">{{ $prospects->links() }}</div>
        @endif
    </div>

    {{-- Approve Modal --}}
    <div x-show="approveModal" style="display:none" class="fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4" @click.self="approveModal=false">
        <div class="bg-white rounded-xl shadow-xl w-full max-w-sm">
            <div class="flex items-center justify-between px-5 py-4 border-b border-gray-100">
                <h3 class="font-semibold text-gray-800 text-sm"><i class="fas fa-check-circle mr-2 text-green-600"></i>Setujui Calon Pelanggan</h3>
                <button @click="approveModal=false" class="text-gray-400 hover:text-gray-600 text-xl leading-none">&times;</button>
            </div>
            <form method="POST" :action="approveAction">
                @csrf
                <div class="px-5 py-5 space-y-4">
                    <p class="text-sm text-gray-600">Menyetujui: <span class="font-semibold text-gray-800" x-text="approveName"></span></p>
                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-2">Jenis Koneksi <span class="text-red-500">*</span></label>
                        <div class="grid grid-cols-2 gap-3">
                            <label class="flex items-center gap-3 p-3 border border-gray-200 rounded-xl cursor-pointer hover:bg-blue-50 hover:border-blue-300 transition-colors">
                                <input type="radio" name="connection_type" value="pppoe" checked class="accent-blue-600">
                                <div>
                                    <p class="text-sm font-semibold text-gray-800">PPPoE</p>
                                    <p class="text-xs text-gray-500">Username & password</p>
                                </div>
                            </label>
                            <label class="flex items-center gap-3 p-3 border border-gray-200 rounded-xl cursor-pointer hover:bg-purple-50 hover:border-purple-300 transition-colors">
                                <input type="radio" name="connection_type" value="static" class="accent-purple-600">
                                <div>
                                    <p class="text-sm font-semibold text-gray-700">Static IP</p>
                                    <p class="text-xs text-gray-500">IP tetap / bridge</p>
                                </div>
                            </label>
                        </div>
                    </div>
                </div>
                <div class="flex justify-end gap-2 px-5 pb-5">
                    <button type="button" @click="approveModal=false" class="px-4 py-2 bg-gray-100 text-gray-700 text-sm rounded-xl hover:bg-gray-200">Batal</button>
                    <button type="submit" class="px-5 py-2 bg-green-600 text-white text-sm font-semibold rounded-xl hover:bg-green-700">
                        <i class="fas fa-check mr-1"></i> Setujui & Masuk Antrian
                    </button>
                </div>
            </form>
        </div>
    </div>

</div>
@endsection
