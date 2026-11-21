@extends('layouts.app')
@section('title', 'Perpindahan Barang')
@section('breadcrumb')
<span class="text-gray-400"><i class="fas fa-arrow-right-arrow-left mr-1"></i> Perpindahan Barang</span>
@endsection

@php
    // Tentukan "alur" setiap transaksi (sama seperti gudang portal).
    if (!function_exists('invMovementContext')) {
    function invMovementContext(\App\Models\InventoryTransaction $t, $users, $itemRequests, $customerNames, string $defaultGudang = 'Gudang Pusat'): array
    {
        $custName = $customerNames[$t->id] ?? $t->relatedCustomer?->name ?? null;
        $from = '—'; $to = '—'; $kind = 'Lainnya'; $kindClass = 'bg-gray-100 text-gray-600';

        $locFromTo = null;
        if (preg_match('/Dari:\s*(.+?)\s*→\s*(.+?)(?:\n|$)/u', (string) $t->notes, $m)) {
            $locFromTo = ['from' => trim($m[1]), 'to' => trim($m[2])];
        }
        $dariGudang = null;
        if (preg_match('/\[Dari Gudang:\s*([^\]]+)\]/i', (string) $t->notes, $m)) $dariGudang = trim($m[1]);
        $tujuanGudang = null;
        if (preg_match('/\[Tujuan Gudang:\s*([^\]]+)\]/i', (string) $t->notes, $m)) $tujuanGudang = trim($m[1]);
        $approver = null;
        if (preg_match('/REQ-[0-9\-]+/', (string) $t->notes, $rm)) $approver = $itemRequests[$rm[0]] ?? null;

        switch ($t->type) {
            case 'in':
                $isReturn = str_contains((string) $t->reason, 'Dikembalikan') || str_contains((string) $t->reason, 'Pengembalian');
                if ($isReturn) {
                    $kind = 'Kembali ke Stok'; $kindClass = 'bg-teal-100 text-teal-700';
                    $from = $custName ? 'Pelanggan: ' . $custName : 'Teknisi';
                } else {
                    $kind = 'Barang Masuk'; $kindClass = 'bg-emerald-100 text-emerald-700';
                    $from = $t->reason ?: 'Supplier/Pihak Luar';
                }
                $to = $tujuanGudang ? 'Gudang: ' . $tujuanGudang : 'Gudang: ' . ($t->item->location ?: $defaultGudang);
                break;
            case 'adjustment':
                if ($locFromTo) {
                    $kind = 'Pindah Gudang'; $kindClass = 'bg-indigo-100 text-indigo-700';
                    $from = 'Gudang: ' . $locFromTo['from']; $to = 'Gudang: ' . $locFromTo['to'];
                } else {
                    $kind = 'Penyesuaian'; $kindClass = 'bg-blue-100 text-blue-700';
                    $from = '—'; $to = $tujuanGudang ? 'Gudang: ' . $tujuanGudang : 'Gudang: ' . ($t->item->location ?: $defaultGudang);
                }
                break;
            case 'out':
                if ($t->related_type === \App\Models\User::class) {
                    $user = $users[$t->related_id] ?? null;
                    $kind = 'Ke Teknisi'; $kindClass = 'bg-blue-100 text-blue-700';
                    $from = $dariGudang ? 'Gudang: ' . $dariGudang : 'Gudang: ' . ($t->item->location ?: $defaultGudang);
                    $to   = 'Teknisi: ' . ($user?->name ?? '—');
                } elseif ($t->related_type && str_contains($t->related_type, 'Customer')) {
                    $kind = 'Ke Pelanggan'; $kindClass = 'bg-purple-100 text-purple-700';
                    $from = 'Teknisi: ' . ($t->creator?->name ?? '—'); $to = 'Pelanggan: ' . ($custName ?? '—');
                } else {
                    $kind = 'Barang Keluar'; $kindClass = 'bg-orange-100 text-orange-700';
                    $from = $dariGudang ? 'Gudang: ' . $dariGudang : 'Gudang: ' . ($t->item->location ?: $defaultGudang);
                    $to   = $t->reason ?: 'Dipakai internal';
                }
                break;
            case 'damaged':
                $kind = 'Rusak'; $kindClass = 'bg-red-100 text-red-700';
                $from = $dariGudang ? 'Gudang: ' . $dariGudang : 'Gudang: ' . ($t->item->location ?: $defaultGudang);
                $to   = 'Data Barang Rusak';
                break;
            case 'check':
                $kind = 'Perlu Dicek'; $kindClass = 'bg-amber-100 text-amber-700';
                $from = $dariGudang ? 'Gudang: ' . $dariGudang : 'Gudang: ' . ($t->item->location ?: $defaultGudang);
                $to   = 'Data Pengecekan';
                break;
        }
        return compact('kind', 'kindClass', 'from', 'to', 'approver');
    }
    }
@endphp

@section('content')
<div class="space-y-4">
    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-xl font-bold text-gray-800">Perpindahan Barang</h1>
            <p class="text-sm text-gray-500">Riwayat pergerakan stok: masuk, keluar, ke teknisi/pelanggan, pindah gudang, rusak, dicek.</p>
        </div>
    </div>

    <div class="bg-white rounded-xl border border-gray-100 shadow-sm">
        <form method="GET" class="p-4 grid grid-cols-1 md:grid-cols-5 gap-2 border-b border-gray-100">
            <input type="text" name="q" value="{{ request('q') }}" placeholder="Cari ref / barang / SN…"
                   class="border border-gray-300 rounded-lg px-3 py-1.5 text-sm md:col-span-2">
            <select name="type" class="border border-gray-300 rounded-lg px-3 py-1.5 text-sm bg-white">
                <option value="">— Semua Jenis —</option>
                <option value="in"         @selected(request('type')==='in')>Barang Masuk</option>
                <option value="out"        @selected(request('type')==='out')>Barang Keluar</option>
                <option value="adjustment" @selected(request('type')==='adjustment')>Pindah / Penyesuaian</option>
                <option value="damaged"    @selected(request('type')==='damaged')>Rusak</option>
                <option value="check"      @selected(request('type')==='check')>Perlu Dicek</option>
            </select>
            <input type="date" name="date_from" value="{{ request('date_from') }}" class="border border-gray-300 rounded-lg px-3 py-1.5 text-sm">
            <input type="date" name="date_to" value="{{ request('date_to') }}" class="border border-gray-300 rounded-lg px-3 py-1.5 text-sm">
            <div class="md:col-span-5 flex items-center gap-2">
                <button class="px-3 py-1.5 rounded-lg bg-gray-800 text-white text-sm hover:bg-gray-700">Filter</button>
                @if (request()->hasAny(['q','type','date_from','date_to']))
                    <a href="{{ route('inventory.movements') }}" class="px-3 py-1.5 rounded-lg border border-gray-300 text-sm hover:bg-gray-50">Reset</a>
                @endif
                <span class="text-xs text-gray-400 ml-auto">{{ $movements->total() }} transaksi</span>
            </div>
        </form>

        <div class="overflow-x-auto">
            <table class="w-full text-xs whitespace-nowrap">
                <thead class="bg-gray-50 text-[10px] uppercase text-gray-500">
                    <tr>
                        <th class="text-left px-3 py-2">Tanggal</th>
                        <th class="text-left px-3 py-2">Ref</th>
                        <th class="text-left px-3 py-2">Barang</th>
                        <th class="text-right px-3 py-2">Qty</th>
                        <th class="text-left px-3 py-2">Jenis</th>
                        <th class="text-left px-3 py-2">Status</th>
                        <th class="text-left px-3 py-2">Dari</th>
                        <th class="text-left px-3 py-2">Ke</th>
                        <th class="text-left px-3 py-2">SN</th>
                        <th class="text-left px-3 py-2">Oleh</th>
                        <th class="text-left px-3 py-2">Approver</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                    @forelse ($movements as $t)
                        @php $ctx = invMovementContext($t, $users, $itemRequests, $customerNames, $defaultGudang); @endphp
                        <tr class="hover:bg-gray-50">
                            <td class="px-3 py-1.5 text-gray-500">{{ $t->created_at->format('d M Y H:i') }}</td>
                            <td class="px-3 py-1.5 font-mono">{{ $t->reference_number }}</td>
                            <td class="px-3 py-1.5">
                                <div class="font-medium leading-tight">{{ $t->item->name ?? '—' }}</div>
                                <div class="text-[10px] text-gray-500 font-mono leading-tight">{{ $t->item->code ?? '' }}</div>
                            </td>
                            <td class="px-3 py-1.5 text-right font-semibold">{{ $t->quantity }}</td>
                            <td class="px-3 py-1.5"><span class="inline-block px-2 py-0.5 rounded {{ $ctx['kindClass'] }}">{{ $ctx['kind'] }}</span></td>
                            <td class="px-3 py-1.5">@include('partials.trx-status-badge', ['trx' => $t])</td>
                            <td class="px-3 py-1.5">{{ $ctx['from'] }}</td>
                            <td class="px-3 py-1.5">{{ $ctx['to'] }}</td>
                            <td class="px-3 py-1.5 font-mono text-gray-600 max-w-[160px] truncate" title="{{ $t->sn }}">{{ $t->sn ?: '—' }}</td>
                            <td class="px-3 py-1.5 text-gray-500">{{ $t->creator?->name ?? '—' }}</td>
                            <td class="px-3 py-1.5">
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

        @if($movements->hasPages())
        <div class="px-4 py-3 border-t border-gray-100">{{ $movements->links() }}</div>
        @endif
    </div>
</div>
@endsection
