@extends('layouts.staff-portal', ['portal' => 'teknisi'])
@section('title', 'Detail Barang Saya')
@section('header', $item->name)

@section('content')
<div class="mb-4 flex items-center gap-2">
    <a href="{{ route('teknisi.my-items') }}" class="inline-flex items-center gap-1 px-3 py-1.5 text-xs font-medium rounded-lg bg-gray-100 text-gray-700 border border-gray-200 hover:bg-gray-200">
        <i class="fas fa-arrow-left"></i> Kembali
    </a>
</div>

<div class="grid grid-cols-1 md:grid-cols-3 gap-5">
    <div class="md:col-span-1 bg-white rounded-xl border border-gray-200 shadow-sm p-5 text-sm space-y-2">
        <div class="flex items-center justify-between">
            <h3 class="font-semibold text-base">Barang</h3>
            @if ($isOnt) <span class="px-2 py-0.5 text-xs font-semibold rounded bg-indigo-100 text-indigo-700">ONT</span> @endif
        </div>
        <div>
            <div class="text-xs text-gray-500">Nama</div>
            <div class="font-medium">{{ $item->name }}</div>
        </div>
        <div>
            <div class="text-xs text-gray-500">Kode</div>
            <div class="font-mono">{{ $item->code }}</div>
        </div>
        <div>
            <div class="text-xs text-gray-500">Kategori</div>
            <div>{{ $item->category?->name ?? '—' }}</div>
        </div>
        <div>
            <div class="text-xs text-gray-500">Satuan</div>
            <div>{{ $item->unit }}</div>
        </div>
        <div class="pt-2 border-t border-gray-100">
            <div class="text-xs text-gray-500">Qty Dipegang</div>
            <div class="text-2xl font-bold text-blue-600">{{ $holding->qty }} <span class="text-sm text-gray-500 font-normal">{{ $item->unit }}</span></div>
        </div>
    </div>

    <div class="md:col-span-2 space-y-5">
        @if ($isOnt)
            <div class="bg-white rounded-xl border border-gray-200 shadow-sm">
                <div class="px-5 py-3 border-b border-gray-200">
                    <h3 class="font-semibold">Daftar SN yang Saya Pegang</h3>
                    <p class="text-xs text-gray-500 mt-0.5">{{ $snsHeld->count() }} SN sedang Anda pegang.</p>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                            <tr>
                                <th class="text-left px-4 py-1 w-10">#</th>
                                <th class="text-left px-4 py-1">Serial Number</th>
                                <th class="text-left px-4 py-1">Diterima</th>
                                <th class="text-left px-4 py-1">Ref Transaksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @forelse ($snsHeld as $i => $s)
                                <tr class="hover:bg-gray-50">
                                    <td class="px-4 py-1 text-xs text-gray-400">{{ $i + 1 }}</td>
                                    <td class="px-4 py-1 font-mono text-xs">{{ $s['sn'] }}</td>
                                    <td class="px-4 py-1 text-xs text-gray-500">{{ $s['trx']->created_at->format('d M Y H:i') }}</td>
                                    <td class="px-4 py-1 font-mono text-xs text-gray-500">{{ $s['trx']->reference_number }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="text-center py-8 text-gray-400">Tidak ada SN yang sedang Anda pegang.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        @endif

        <div class="bg-white rounded-xl border border-gray-200 shadow-sm">
            <div class="px-5 py-3 border-b border-gray-200">
                <h3 class="font-semibold">Riwayat Penerimaan</h3>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                        <tr>
                            <th class="text-left px-4 py-1">Tanggal</th>
                            <th class="text-left px-4 py-1">Ref</th>
                            <th class="text-right px-4 py-1">Qty</th>
                            <th class="text-left px-4 py-1">SN</th>
                            <th class="text-left px-4 py-1">Catatan</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($history as $trx)
                            <tr>
                                <td class="px-4 py-1 text-xs text-gray-500">{{ $trx->created_at->format('d M Y H:i') }}</td>
                                <td class="px-4 py-1 font-mono text-xs">{{ $trx->reference_number }}</td>
                                <td class="px-4 py-1 text-right font-semibold">{{ $trx->quantity }}</td>
                                <td class="px-4 py-1 font-mono text-xs text-gray-600">{{ $trx->sn ?: '-' }}</td>
                                <td class="px-4 py-1 text-xs">{{ $trx->notes ?: '-' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-center py-6 text-gray-400">Belum ada riwayat.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection
