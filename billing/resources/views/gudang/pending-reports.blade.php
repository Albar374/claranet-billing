@extends('layouts.staff-portal', ['portal' => 'gudang'])
@section('title', 'Laporan Pending')
@section('header', 'Laporan Pending dari Teknisi')

@section('content')
<div class="bg-white rounded-xl border border-gray-200 shadow-sm">
    <div class="px-5 py-3">
        <h2 class="font-semibold">Menunggu Persetujuan</h2>
        <p class="text-xs text-gray-500 mt-0.5">{{ $pending->total() }} laporan dari teknisi. Approve agar masuk ke daftar barang rusak / perlu dicek.</p>
    </div>

    <form method="GET" class="p-4 flex gap-2">
        <input type="text" name="q" value="{{ request('q') }}" placeholder="Cari ref / barang / SN…"
               class="border border-gray-300 rounded-lg px-3 py-1.5 text-sm flex-1 min-w-[240px]">
        <button class="px-3 py-1.5 rounded-lg bg-gray-700 text-white text-sm hover:bg-gray-800">Filter</button>
        @if (request('q'))
            <a href="{{ route('gudang.reports.pending') }}" class="px-3 py-1.5 rounded-lg border border-gray-300 text-sm hover:bg-gray-50">Reset</a>
        @endif
    </form>

    <div class="overflow-x-auto">
        <table class="w-full text-xs whitespace-nowrap">
            <thead class="bg-gray-50 text-[10px] uppercase text-gray-500">
                <tr>
                    <th class="text-left px-3 py-1">Tanggal</th>
                    <th class="text-left px-3 py-1">Ref</th>
                    <th class="text-left px-3 py-1">Teknisi</th>
                    <th class="text-left px-3 py-1">Barang</th>
                    <th class="text-right px-3 py-1">Qty</th>
                    <th class="text-left px-3 py-1">SN</th>
                    <th class="text-left px-3 py-1">Jenis</th>
                    <th class="text-left px-3 py-1">Catatan</th>
                    <th class="text-right px-3 py-1 w-56">Aksi</th>
                </tr>
            </thead>
            <tbody class="">
                @forelse ($pending as $t)
                @php $cParam = ($t->_company ?? 1) == 2 ? '?c=b' : ''; @endphp
                    <tr class="hover:bg-gray-50">
                        <td class="px-3 py-1 text-xs text-gray-500 whitespace-nowrap">{{ $t->created_at->format('d M Y H:i') }}</td>
                        <td class="px-3 py-1 font-mono text-xs">
                            @if (($t->_company ?? 1) == 2)
                                <span class="inline-flex items-center px-1 py-0.5 bg-amber-50 text-amber-700 rounded text-[10px] font-medium border border-amber-200 mr-0.5">B</span>
                            @endif
                            {{ $t->reference_number }}
                        </td>
                        <td class="px-3 py-1">{{ $t->creator?->name ?? '—' }}</td>
                        <td class="px-3 py-1">
                            <div class="font-medium">{{ $t->item->name ?? '-' }}</div>
                            <div class="text-xs text-gray-500 font-mono">{{ $t->item->code ?? '' }}</div>
                        </td>
                        <td class="px-3 py-1 text-right font-semibold">{{ $t->quantity }}</td>
                        <td class="px-3 py-1 font-mono text-[11px] max-w-[180px] truncate" title="{{ $t->sn }}">{{ $t->sn ?: '—' }}</td>
                        <td class="px-3 py-1">
                            @if ($t->type === 'damaged')
                                <span class="inline-flex items-center gap-1 px-2 py-0.5 text-xs rounded bg-red-100 text-red-700"><i class="fas fa-triangle-exclamation"></i> Rusak</span>
                            @elseif ($t->type === 'check')
                                <span class="inline-flex items-center gap-1 px-2 py-0.5 text-xs rounded bg-amber-100 text-amber-700"><i class="fas fa-magnifying-glass"></i> Perlu Cek</span>
                            @else
                                <span class="inline-flex items-center gap-1 px-2 py-0.5 text-xs rounded bg-emerald-100 text-emerald-700"><i class="fas fa-rotate-left"></i> Kembalikan</span>
                            @endif
                        </td>
                        <td class="px-3 py-1 text-xs">
                            @php
                                $destLoc = null; $userNotes = $t->notes;
                                if (preg_match('/\[Tujuan Gudang:\s*(.+?)\](.*)$/us', (string) $t->notes, $m)) {
                                    $destLoc = trim($m[1]);
                                    $userNotes = trim($m[2]);
                                }
                                $ticketRef = null;
                                $relatedCustomer = null;
                                if (preg_match('/Ref tiket:\s*(TKT-[\w-]+)/i', (string) $t->notes, $mr)) {
                                    $ticketRef = $mr[1];
                                    $relatedCustomer = $customerByTicket[$ticketRef]?->customer ?? null;
                                }
                            @endphp
                            @if ($relatedCustomer)
                                <div class="mb-1 flex items-center gap-1">
                                    <i class="fas fa-user text-blue-500"></i>
                                    <span class="font-medium text-blue-700">{{ $relatedCustomer->name }}</span>
                                    @if ($relatedCustomer->customer_id)
                                        <span class="text-gray-400">({{ $relatedCustomer->customer_id }})</span>
                                    @endif
                                </div>
                            @endif
                            @if ($destLoc)
                                <div class="mb-1"><i class="fas fa-warehouse text-emerald-600"></i> <span class="font-medium">Tujuan:</span> {{ $destLoc }}</div>
                            @endif
                            {{ $userNotes ?: '-' }}
                        </td>
                        <td class="px-3 py-1 text-right whitespace-nowrap space-x-1">
                            <form method="POST" action="{{ route('gudang.reports.approve', $t->id) . $cParam }}" class="inline"
                                  onsubmit="return confirm('Setujui laporan ini?');">
                                @csrf
                                <button class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-medium rounded-lg bg-emerald-50 text-emerald-700 border border-emerald-200 hover:bg-emerald-100">
                                    <i class="fas fa-check"></i> Setujui
                                </button>
                            </form>
                            <button type="button"
                                    onclick="const r = prompt('Alasan penolakan:'); if(r){ const f=document.getElementById('reject-{{ $t->id }}'); f.querySelector('[name=rejected_reason]').value=r; f.submit(); }"
                                    class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-medium rounded-lg bg-red-50 text-red-700 border border-red-200 hover:bg-red-100">
                                <i class="fas fa-times"></i> Tolak
                            </button>
                            <form method="POST" action="{{ route('gudang.reports.reject', $t->id) . $cParam }}" class="hidden" id="reject-{{ $t->id }}">
                                @csrf
                                <input type="hidden" name="rejected_reason" value="">
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="text-center py-8 text-gray-400">Tidak ada laporan menunggu persetujuan.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="p-4 border-t border-gray-200">{{ $pending->links() }}</div>
</div>
@endsection
