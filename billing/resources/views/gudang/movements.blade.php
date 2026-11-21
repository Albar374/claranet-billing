@extends('layouts.staff-portal', ['portal' => 'gudang'])
@section('title', 'Riwayat Perpindahan Barang')
@section('header', 'Riwayat Perpindahan Barang')

@php
    // Tentukan "alur" setiap transaksi
    if (!function_exists('movementContext')) {
    function movementContext(\App\Models\InventoryTransaction $t, $users, $itemRequests, $customerNames, string $defaultGudang = 'Gudang Pusat'): array
    {
        // Nama pelanggan sudah di-resolve lintas-DB di controller (key: id transaksi)
        $custName = $customerNames[$t->id] ?? $t->relatedCustomer?->name ?? null;

        $from = '—';
        $to   = '—';
        $kind = 'Lainnya';
        $kindClass = 'bg-gray-100 text-gray-600';

        // Ekstrak lokasi dari notes untuk tipe adjustment pindah lokasi
        $locFromTo = null;
        if (preg_match('/Dari:\s*(.+?)\s*→\s*(.+?)(?:\n|$)/u', (string) $t->notes, $m)) {
            $locFromTo = ['from' => trim($m[1]), 'to' => trim($m[2])];
        }

        // Ekstrak gudang sumber dari notes "[Dari Gudang: X]"
        $dariGudang = null;
        if (preg_match('/\[Dari Gudang:\s*([^\]]+)\]/i', (string) $t->notes, $m)) {
            $dariGudang = trim($m[1]);
        }

        // Ekstrak gudang tujuan dari notes "[Tujuan Gudang: X]"
        $tujuanGudang = null;
        if (preg_match('/\[Tujuan Gudang:\s*([^\]]+)\]/i', (string) $t->notes, $m)) {
            $tujuanGudang = trim($m[1]);
        }

        // Approver dari ItemRequest
        $approver = null;
        if (preg_match('/REQ-[0-9\-]+/', (string) $t->notes, $rm)) {
            $approver = $itemRequests[$rm[0]] ?? null;
        }

        switch ($t->type) {
            case 'in':
                $isReturn = str_contains((string) $t->reason, 'Dikembalikan')
                         || str_contains((string) $t->reason, 'Pengembalian');
                if ($isReturn) {
                    $kind = 'Kembali ke Stok';
                    $kindClass = 'bg-teal-100 text-teal-700';
                    $from = $custName ? 'Pelanggan: ' . $custName : 'Teknisi';
                } else {
                    $kind = 'Barang Masuk';
                    $kindClass = 'bg-emerald-100 text-emerald-700';
                    $from = $t->reason ?: 'Supplier/Pihak Luar';
                }
                $to = $tujuanGudang ? 'Gudang: ' . $tujuanGudang : 'Gudang: ' . ($t->item->location ?: $defaultGudang);
                break;

            case 'adjustment':
                if ($locFromTo) {
                    $kind = 'Pindah Gudang';
                    $kindClass = 'bg-indigo-100 text-indigo-700';
                    $from = 'Gudang: ' . $locFromTo['from'];
                    $to   = 'Gudang: ' . $locFromTo['to'];
                } else {
                    $kind = 'Penyesuaian';
                    $kindClass = 'bg-blue-100 text-blue-700';
                    $from = '—';
                    $to   = $tujuanGudang ? 'Gudang: ' . $tujuanGudang : 'Gudang: ' . ($t->item->location ?: $defaultGudang);
                }
                break;

            case 'out':
                if ($t->related_type === \App\Models\User::class) {
                    $user = $users[$t->related_id] ?? null;
                    $kind = 'Ke Teknisi';
                    $kindClass = 'bg-blue-100 text-blue-700';
                    $from = $dariGudang ? 'Gudang: ' . $dariGudang : 'Gudang: ' . ($t->item->location ?: $defaultGudang);
                    $to   = 'Teknisi: ' . ($user?->name ?? '—');
                } elseif ($t->related_type && str_contains($t->related_type, 'Customer')) {
                    $kind = 'Ke Pelanggan';
                    $kindClass = 'bg-purple-100 text-purple-700';
                    $from = 'Teknisi: ' . ($t->creator?->name ?? '—');
                    $to   = 'Pelanggan: ' . ($custName ?? '—');
                } else {
                    $kind = 'Barang Keluar';
                    $kindClass = 'bg-orange-100 text-orange-700';
                    $from = $dariGudang ? 'Gudang: ' . $dariGudang : 'Gudang: ' . ($t->item->location ?: $defaultGudang);
                    $to   = $t->reason ?: 'Dipakai internal';
                }
                break;

            case 'damaged':
                $kind = 'Rusak';
                $kindClass = 'bg-red-100 text-red-700';
                $from = $dariGudang ? 'Gudang: ' . $dariGudang : 'Gudang: ' . ($t->item->location ?: $defaultGudang);
                $to   = 'Data Barang Rusak';
                break;

            case 'check':
                $kind = 'Perlu Dicek';
                $kindClass = 'bg-amber-100 text-amber-700';
                $from = $dariGudang ? 'Gudang: ' . $dariGudang : 'Gudang: ' . ($t->item->location ?: $defaultGudang);
                $to   = 'Data Pengecekan';
                break;
        }

        return compact('kind', 'kindClass', 'from', 'to', 'approver');
    }
    }
@endphp

@section('content')
<div class="bg-white rounded-xl border border-gray-200 shadow-sm">
    <div class="px-5 py-3 flex items-center justify-between">
        <div>
            <h2 class="font-semibold">Riwayat Perpindahan</h2>
            <p class="text-xs text-gray-500 mt-0.5">{{ $movements->total() }} transaksi ditemukan.</p>
        </div>
    </div>

    <form method="GET" class="p-4 grid grid-cols-1 md:grid-cols-5 gap-2">
        <input type="text" name="q" value="{{ request('q') }}" placeholder="Cari ref / barang / SN…"
               class="border border-gray-300 rounded-lg px-3 py-1.5 text-sm md:col-span-2">
        <select name="type" class="border border-gray-300 rounded-lg px-3 py-1.5 text-sm">
            <option value="">— Semua Jenis —</option>
            <option value="in"         @selected(request('type')==='in')>Barang Masuk</option>
            <option value="out"        @selected(request('type')==='out')>Barang Keluar</option>
            <option value="adjustment" @selected(request('type')==='adjustment')>Pindah / Penyesuaian</option>
            <option value="damaged"    @selected(request('type')==='damaged')>Rusak</option>
            <option value="check"      @selected(request('type')==='check')>Perlu Dicek</option>
        </select>
        <input type="date" name="date_from" value="{{ request('date_from') }}"
               class="border border-gray-300 rounded-lg px-3 py-1.5 text-sm">
        <input type="date" name="date_to" value="{{ request('date_to') }}"
               class="border border-gray-300 rounded-lg px-3 py-1.5 text-sm">
        <div class="md:col-span-5 flex gap-2">
            <button class="px-3 py-1.5 rounded-lg bg-gray-700 text-white text-sm hover:bg-gray-800">Filter</button>
            @if (request()->hasAny(['q','type','date_from','date_to']))
                <a href="{{ route('gudang.movements') }}" class="px-3 py-1.5 rounded-lg border border-gray-300 text-sm hover:bg-gray-50">Reset</a>
            @endif
        </div>
    </form>

    <div class="overflow-x-auto">
        <table class="w-full text-xs">
            <thead class="bg-gray-50 text-[10px] uppercase text-gray-500 whitespace-nowrap">
                <tr>
                    <th class="text-left px-3 py-1">Tanggal</th>
                    <th class="text-left px-3 py-1">Ref</th>
                    <th class="text-left px-3 py-1">Barang</th>
                    <th class="text-right px-3 py-1">Qty</th>
                    <th class="text-left px-3 py-1">Jenis</th>
                    <th class="text-left px-3 py-1">Status</th>
                    <th class="text-left px-3 py-1">Dari</th>
                    <th class="text-left px-3 py-1">Ke</th>
                    <th class="text-left px-3 py-1">SN</th>
                    <th class="text-left px-3 py-1">Oleh</th>
                    <th class="text-left px-3 py-1">Approver</th>
                </tr>
            </thead>
            <tbody class="">
                @forelse ($movements as $t)
                    @php $ctx = movementContext($t, $users, $itemRequests, $customerNames, $defaultGudang); @endphp
                    <tr class="hover:bg-gray-50 whitespace-nowrap">
                        <td class="px-3 py-1 text-xs text-gray-500 whitespace-nowrap">{{ $t->created_at->format('d M Y H:i') }}</td>
                        <td class="px-3 py-1 font-mono text-xs">{{ $t->reference_number }}</td>
                        <td class="px-3 py-1">
                            <div class="font-medium leading-tight">{{ $t->item->name ?? '—' }}</div>
                            <div class="text-[10px] text-gray-500 font-mono leading-tight">{{ $t->item->code ?? '' }}</div>
                        </td>
                        <td class="px-3 py-1 text-right font-semibold">{{ $t->quantity }}</td>
                        <td class="px-3 py-1">
                            <span class="inline-block px-2 py-0.5 text-xs rounded {{ $ctx['kindClass'] }}">{{ $ctx['kind'] }}</span>
                        </td>
                        <td class="px-3 py-1">@include('partials.trx-status-badge', ['trx' => $t])</td>
                        <td class="px-3 py-1 text-xs">{{ $ctx['from'] }}</td>
                        <td class="px-3 py-1 text-xs">{{ $ctx['to'] }}</td>
                        <td class="px-3 py-1">@include('gudang.partials.sn-cell', ['sn' => $t->sn])</td>
                        <td class="px-3 py-1 text-xs text-gray-500">{{ $t->creator?->name ?? '—' }}</td>
                        <td class="px-3 py-1 text-xs">
                            @if ($ctx['approver']?->approver)
                                <div class="font-medium">{{ $ctx['approver']->approver->name }}</div>
                                <div class="text-[11px] text-gray-400 font-mono">{{ $ctx['approver']->reference_number }}</div>
                            @else
                                <span class="text-gray-400">—</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="11" class="text-center py-8 text-gray-400">Belum ada riwayat perpindahan.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="p-4 border-t border-gray-200">{{ $movements->links() }}</div>
</div>
@endsection
