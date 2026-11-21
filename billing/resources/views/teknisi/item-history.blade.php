@extends('layouts.staff-portal', ['portal' => 'teknisi'])
@section('title', 'Riwayat Barang')
@section('header', 'Riwayat Barang')

@section('content')
{{-- Stat Cards --}}
<div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-6 gap-3 mb-4">
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-4 flex items-center gap-3">
        <div class="w-10 h-10 rounded-xl bg-sky-100 text-sky-600 flex items-center justify-center shrink-0">
            <i class="fas fa-box"></i>
        </div>
        <div class="min-w-0">
            <p class="text-xs text-gray-500 truncate">Barang Dipegang</p>
            <p class="text-xl font-bold text-sky-600">{{ number_format($stats['holding']) }}</p>
        </div>
    </div>
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-4 flex items-center gap-3">
        <div class="w-10 h-10 rounded-xl bg-indigo-100 text-indigo-600 flex items-center justify-center shrink-0">
            <i class="fas fa-arrow-down"></i>
        </div>
        <div class="min-w-0">
            <p class="text-xs text-gray-500 truncate">Dari Gudang</p>
            <p class="text-xl font-bold text-indigo-600">{{ number_format($stats['from_gudang']) }}</p>
        </div>
    </div>
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-4 flex items-center gap-3">
        <div class="w-10 h-10 rounded-xl bg-emerald-100 text-emerald-600 flex items-center justify-center shrink-0">
            <i class="fas fa-rotate-left"></i>
        </div>
        <div class="min-w-0">
            <p class="text-xs text-gray-500 truncate">Dikembalikan</p>
            <p class="text-xl font-bold text-emerald-600">{{ number_format($stats['to_gudang']) }}</p>
        </div>
    </div>
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-4 flex items-center gap-3">
        <div class="w-10 h-10 rounded-xl bg-blue-100 text-blue-600 flex items-center justify-center shrink-0">
            <i class="fas fa-user"></i>
        </div>
        <div class="min-w-0">
            <p class="text-xs text-gray-500 truncate">Ke Pelanggan</p>
            <p class="text-xl font-bold text-blue-600">{{ number_format($stats['to_customer']) }}</p>
        </div>
    </div>
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-4 flex items-center gap-3">
        <div class="w-10 h-10 rounded-xl bg-red-100 text-red-600 flex items-center justify-center shrink-0">
            <i class="fas fa-triangle-exclamation"></i>
        </div>
        <div class="min-w-0">
            <p class="text-xs text-gray-500 truncate">Rusak</p>
            <p class="text-xl font-bold text-red-600">{{ number_format($stats['damaged']) }}</p>
        </div>
    </div>
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-4 flex items-center gap-3">
        <div class="w-10 h-10 rounded-xl bg-amber-100 text-amber-600 flex items-center justify-center shrink-0">
            <i class="fas fa-magnifying-glass"></i>
        </div>
        <div class="min-w-0">
            <p class="text-xs text-gray-500 truncate">Perlu Cek</p>
            <p class="text-xl font-bold text-amber-600">{{ number_format($stats['check']) }}</p>
        </div>
    </div>
</div>

<div class="bg-white rounded-xl border border-gray-200 shadow-sm">
    <div class="px-5 py-3 flex items-center justify-between flex-wrap gap-2">
        <div>
            <h2 class="font-semibold">Riwayat Barang</h2>
            <p class="text-xs text-gray-500 mt-0.5">Transaksi barang Anda yang sudah disetujui — <span class="font-medium text-gray-700">{{ $monthLabel }}</span> · {{ $history->total() }} entri.</p>
        </div>
    </div>

    <form method="GET" class="p-4 flex flex-wrap gap-2 border-t border-gray-100">
        <input type="text" name="q" value="{{ $search }}" placeholder="Cari nama barang / kode / SN / ref…"
               class="border border-gray-300 rounded-lg px-3 py-1.5 text-sm flex-1 min-w-[240px]">
        <input type="month" name="month" value="{{ $month }}"
               class="border border-gray-300 rounded-lg px-3 py-1.5 text-sm">
        <select name="kind" class="border border-gray-300 rounded-lg px-3 py-1.5 text-sm">
            <option value="all"      @selected($kind === 'all')>— Semua Jenis —</option>
            <option value="request"  @selected($kind === 'request')>Dari Gudang (Permintaan)</option>
            <option value="return"   @selected($kind === 'return')>Dikembalikan</option>
            <option value="customer" @selected($kind === 'customer')>Ke Pelanggan</option>
            <option value="damaged"  @selected($kind === 'damaged')>Rusak</option>
            <option value="check"    @selected($kind === 'check')>Perlu Cek</option>
        </select>
        <select name="per_page" class="border border-gray-300 rounded-lg px-3 py-1.5 text-sm">
            @foreach ([10, 25, 50] as $pp)
            <option value="{{ $pp }}" @selected((int) request('per_page', 10) === $pp)>{{ $pp }}/hal</option>
            @endforeach
        </select>
        <button class="px-3 py-1.5 rounded-lg bg-gray-700 text-white text-sm hover:bg-gray-800">
            <i class="fas fa-filter"></i> Filter
        </button>
        @if ($kind !== 'all' || $search !== '' || $month !== now()->format('Y-m'))
            <a href="{{ route('teknisi.reports.item-history') }}" class="px-3 py-1.5 rounded-lg border border-gray-300 text-sm hover:bg-gray-50">Reset</a>
        @endif
    </form>

    <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                <tr>
                    <th class="text-left px-4 py-1 hidden lg:table-cell">Tanggal Approve</th>
                    <th class="text-left px-4 py-1 hidden md:table-cell">Ref</th>
                    <th class="text-left px-4 py-1 hidden md:table-cell">Jenis</th>
                    <th class="text-left px-4 py-1">Barang</th>
                    <th class="text-right px-4 py-1">Qty</th>
                    <th class="text-left px-4 py-1 hidden lg:table-cell">SN</th>
                    <th class="text-left px-4 py-1 hidden lg:table-cell">Catatan</th>
                    <th class="text-left px-4 py-1 hidden lg:table-cell">Approver</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($history as $h)
                    @php
                        // If note has "[Tujuan Gudang: X]" prefix for return, extract it
                        $destLoc = null; $userNotes = $h->notes;
                        if (preg_match('/\[Tujuan Gudang:\s*(.+?)\](.*)$/us', (string) $h->notes, $m)) {
                            $destLoc = trim($m[1]);
                            $userNotes = trim($m[2]);
                        }
                    @endphp
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-1.5 text-xs text-gray-500 whitespace-nowrap hidden lg:table-cell">
                            {{ $h->date ? \Carbon\Carbon::parse($h->date)->format('d M Y H:i') : '—' }}
                        </td>
                        <td class="px-4 py-1.5 font-mono text-[11px] text-gray-700 hidden md:table-cell">{{ $h->ref }}</td>
                        <td class="px-4 py-1.5 hidden md:table-cell">
                            <span class="inline-flex items-center gap-1 px-2 py-0.5 text-[11px] font-medium rounded-full {{ $h->type_class }}">
                                <i class="fas {{ $h->type_icon }}"></i> {{ $h->type_label }}
                            </span>
                        </td>
                        <td class="px-4 py-1.5 align-top">
                            <div class="text-xs font-medium text-gray-800">{{ $h->item?->name ?? '—' }}</div>
                            <div class="text-[11px] text-gray-500 font-mono">{{ $h->item?->code ?? '' }}</div>
                            {{-- Info sekunder ditumpuk saat layar kecil --}}
                            <div class="md:hidden mt-1 space-y-1">
                                <div class="flex items-center gap-2 flex-wrap">
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 text-[11px] font-medium rounded-full {{ $h->type_class }}">
                                        <i class="fas {{ $h->type_icon }}"></i> {{ $h->type_label }}
                                    </span>
                                    <span class="text-[11px] text-gray-400 font-mono">{{ $h->ref }}</span>
                                </div>
                                @if ($h->sn)
                                    <div class="text-[11px] text-gray-500 font-mono truncate" title="{{ $h->sn }}">SN: {{ $h->sn }}</div>
                                @endif
                                <div class="text-[11px] text-gray-400">{{ $h->date ? \Carbon\Carbon::parse($h->date)->format('d M Y H:i') : '—' }}</div>
                            </div>
                        </td>
                        <td class="px-4 py-1.5 text-right font-semibold align-top md:align-middle">{{ number_format($h->qty) }}</td>
                        <td class="px-4 py-1.5 font-mono text-[11px] text-gray-600 max-w-[180px] truncate hidden lg:table-cell" title="{{ $h->sn }}">
                            {{ $h->sn ?: '—' }}
                        </td>
                        <td class="px-4 py-1.5 text-xs hidden lg:table-cell">
                            @if ($destLoc)
                                <div class="text-[11px] text-emerald-700 mb-0.5"><i class="fas fa-warehouse"></i> {{ $destLoc }}</div>
                            @endif
                            {{ $userNotes ?: '—' }}
                        </td>
                        <td class="px-4 py-1.5 text-xs text-gray-500 hidden lg:table-cell">{{ $h->approver ?: '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="text-center py-10 text-gray-400">
                        <i class="fas fa-box-open text-3xl mb-2 block"></i>
                        Belum ada riwayat barang yang disetujui.
                    </td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="p-4 border-t border-gray-200">{{ $history->links() }}</div>
</div>
@endsection
