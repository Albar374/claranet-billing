@extends('layouts.app')
@section('title', 'Vendor')
@section('breadcrumb')
<a href="#" class="text-gray-400 hover:text-gray-600"><i class="fas fa-screwdriver-wrench mr-1"></i> Vendor</a>
<span class="mx-1 text-gray-300">/</span>
<span class="text-gray-700">Daftar Vendor</span>
@endsection

@section('content')
<div class="space-y-4">
    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Daftar Vendor</h1>
            <p class="text-gray-500 text-sm mt-1">Vendor maintenance pelanggan. Bagi hasil dihitung dari invoice terbayar pelanggan yang terikat ke vendor.</p>
        </div>
        <a href="{{ route('vendor.create') }}"
           class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700">
            <i class="fas fa-plus"></i> Tambah Vendor
        </a>
    </div>

    <div class="bg-white rounded-xl border border-gray-200 shadow-sm">
        <form method="GET" action="{{ route('vendor.index') }}" class="p-3 border-b border-gray-200 flex gap-2 flex-wrap items-center">
            <div class="flex items-center gap-2 flex-1 min-w-[240px]">
                <i class="fas fa-search text-gray-400 text-xs"></i>
                <input type="text" name="q" value="{{ $search ?? '' }}" placeholder="Cari nama / pemilik / telepon / email…"
                       class="flex-1 border border-gray-300 rounded-lg px-3 py-1.5 text-sm focus:outline-none focus:ring-2 focus:ring-blue-400">
            </div>
            <select name="status" onchange="this.form.submit()" class="px-3 py-1.5 border border-gray-300 rounded-lg text-sm bg-white">
                <option value="">— Semua Status —</option>
                <option value="active"   @selected(request('status')==='active')>Aktif</option>
                <option value="inactive" @selected(request('status')==='inactive')>Nonaktif</option>
            </select>
            <select name="per_page" onchange="this.form.submit()" class="px-3 py-1.5 border border-gray-300 rounded-lg text-sm bg-white">
                @foreach([10, 15, 25, 50, 100] as $n)<option value="{{ $n }}" @selected(($perPage ?? 15) == $n)>{{ $n }} / hal</option>@endforeach
            </select>
            <button type="submit" class="px-3 py-1.5 rounded-lg bg-blue-600 text-white text-sm hover:bg-blue-700"><i class="fas fa-filter"></i> Filter</button>
            @if(request()->hasAny(['q','status']))
            <a href="{{ route('vendor.index') }}" class="px-3 py-1.5 rounded-lg border border-gray-300 text-sm hover:bg-gray-50">Reset</a>
            @endif
            <span class="text-xs text-gray-400 ml-auto">{{ $vendors->total() }} vendor</span>
        </form>

        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 border-b border-gray-200">
                    <tr>
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase w-12">No</th>
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Nama</th>
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Kontak</th>
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Rekening</th>
                        <th class="px-4 py-1.5 text-right text-xs font-semibold text-gray-500 uppercase">Bagi Hasil</th>
                        <th class="px-4 py-1.5 text-right text-xs font-semibold text-gray-500 uppercase">Pelanggan</th>
                        <th class="px-4 py-1.5 text-center text-xs font-semibold text-gray-500 uppercase">Status</th>
                        <th class="px-4 py-1.5 text-center text-xs font-semibold text-gray-500 uppercase w-32">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @forelse ($vendors as $i => $v)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-1.5 text-gray-400">{{ $vendors->firstItem() + $i }}</td>
                        <td class="px-4 py-1.5">
                            <a href="{{ route('vendor.show', $v) }}" class="text-sm font-medium text-gray-800 hover:text-blue-600">{{ $v->name }}</a>
                            @if($v->owner_name)<div class="text-[11px] text-gray-400">{{ $v->owner_name }}</div>@endif
                        </td>
                        <td class="px-4 py-1.5 text-xs text-gray-600">
                            @if($v->phone)<div><i class="fab fa-whatsapp text-green-500 mr-1"></i>{{ $v->phone }}</div>@endif
                            @if($v->email)<div class="text-gray-400"><i class="fas fa-envelope mr-1"></i>{{ $v->email }}</div>@endif
                            @if(!$v->phone && !$v->email)<span class="text-gray-300">—</span>@endif
                        </td>
                        <td class="px-4 py-1.5 text-xs text-gray-600">
                            @if($v->bank_name || $v->bank_account)
                                <div class="font-medium">{{ $v->bank_name }}</div>
                                <div class="font-mono text-gray-500">{{ $v->bank_account }}</div>
                                @if($v->bank_holder)<div class="text-gray-400">a.n. {{ $v->bank_holder }}</div>@endif
                            @else <span class="text-gray-300">—</span> @endif
                        </td>
                        <td class="px-4 py-1.5 text-right font-semibold text-gray-700">{{ rtrim(rtrim(number_format((float) $v->profit_share_percent, 2, ',', '.'), '0'), ',') }}%</td>
                        <td class="px-4 py-1.5 text-right">
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium {{ $v->customers_count > 0 ? 'bg-blue-50 text-blue-700' : 'bg-gray-100 text-gray-500' }}">{{ $v->customers_count }} pelanggan</span>
                        </td>
                        <td class="px-4 py-1.5 text-center">
                            @if ($v->is_active)
                                <span class="inline-flex items-center px-2 py-0.5 text-xs rounded-full bg-green-100 text-green-700">Aktif</span>
                            @else
                                <span class="inline-flex items-center px-2 py-0.5 text-xs rounded-full bg-gray-100 text-gray-500">Nonaktif</span>
                            @endif
                        </td>
                        <td class="px-4 py-1.5 text-center">
                            <div class="inline-flex items-center gap-1">
                                <a href="{{ route('vendor.show', $v) }}" title="Detail"
                                   class="px-2 py-1 text-xs rounded-lg bg-gray-100 text-gray-700 hover:bg-blue-50 hover:text-blue-600"><i class="fas fa-eye"></i></a>
                                <a href="{{ route('vendor.edit', $v) }}" title="Edit"
                                   class="px-2 py-1 text-xs rounded-lg bg-gray-100 text-gray-700 hover:bg-amber-50 hover:text-amber-600"><i class="fas fa-edit"></i></a>
                                <form method="POST" action="{{ route('vendor.destroy', $v) }}" class="inline"
                                      onsubmit="event.preventDefault(); const f=this; confirmDialog(@js('Hapus vendor "' . $v->name . '"?' . ($v->customers_count > 0 ? "\n\n{$v->customers_count} pelanggan akan dilepas dari vendor ini." : '')), () => f.submit(), 'Ya, Hapus');">
                                    @csrf @method('DELETE')
                                    <button type="submit" title="Hapus" class="px-2 py-1 text-xs rounded-lg bg-red-50 text-red-500 hover:bg-red-100"><i class="fas fa-trash"></i></button>
                                </form>
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="8" class="text-center py-12 text-gray-400">
                        <i class="fas fa-screwdriver-wrench text-4xl mb-2 block"></i>{{ ($search ?? '') !== '' || request('status') ? 'Tidak ada vendor yang cocok dengan filter.' : 'Belum ada vendor terdaftar.' }}
                    </td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($vendors->hasPages())
        <div class="p-4 border-t border-gray-200">{{ $vendors->links() }}</div>
        @endif
    </div>
</div>
@endsection
