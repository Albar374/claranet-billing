@extends('layouts.staff-portal', ['portal' => 'gudang'])
@section('title', 'Permintaan Teknisi')
@section('header', 'Permintaan Barang Teknisi')

@section('content')
<div class="bg-white rounded-xl border border-slate-200">
    <form method="GET" class="p-4 flex gap-2">
        <select name="status" class="border border-slate-300 rounded-lg px-3 py-1.5 text-sm">
            <option value="">— Pending (default) —</option>
            @foreach (['pending','approved','rejected'] as $s)
                <option value="{{ $s }}" @selected(request('status')===$s)>{{ ucfirst($s) }}</option>
            @endforeach
        </select>
        <button class="px-3 py-1.5 rounded-lg bg-indigo-600 text-white text-sm">Filter</button>
    </form>

    <div class="overflow-x-auto">
        <table class="w-full text-xs whitespace-nowrap">
            <thead class="bg-slate-50 text-[10px] uppercase text-slate-500">
                <tr>
                    <th class="text-left px-3 py-1">No. Request</th>
                    <th class="text-left px-3 py-1">Teknisi</th>
                    <th class="text-left px-3 py-1">Item</th>
                    <th class="text-left px-3 py-1">Status</th>
                    <th class="text-left px-3 py-1">Tanggal</th>
                    <th class="text-right px-3 py-1">Aksi</th>
                </tr>
            </thead>
            <tbody class="">
                @forelse ($requests as $r)
                @php $cParam = ($r->_company ?? 1) == 2 ? '?c=b' : ''; @endphp
                    <tr class="hover:bg-slate-50">
                        <td class="px-3 py-1 font-mono text-xs">
                            @if (($r->_company ?? 1) == 2)
                                <span class="inline-flex items-center px-1 py-0.5 bg-amber-50 text-amber-700 rounded text-[10px] font-medium border border-amber-200 mr-0.5">B</span>
                            @endif
                            {{ $r->reference_number }}
                        </td>
                        <td class="px-3 py-1">{{ $r->requester->name }}</td>
                        <td class="px-3 py-1 text-xs">{{ $r->items->count() }} item</td>
                        <td class="px-3 py-1"><span class="px-2 py-0.5 text-xs rounded {{ $r->status_color }}">{{ $r->status_label }}</span></td>
                        <td class="px-3 py-1 text-xs text-slate-500">{{ $r->created_at->format('d M Y H:i') }}</td>
                        <td class="px-3 py-1 text-right">
                            <a href="{{ route('gudang.requests.show', $r->id) . $cParam }}"
                               class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-medium rounded-lg bg-blue-50 text-blue-700 border border-blue-200 hover:bg-blue-100">
                                <i class="fas fa-eye"></i> Detail
                            </a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center py-8 text-slate-400">Tidak ada permintaan.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="p-4">{{ $requests->links() }}</div>
</div>
@endsection
