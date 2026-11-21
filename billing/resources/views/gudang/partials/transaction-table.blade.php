<div class="bg-white rounded-xl border border-gray-200 shadow-sm">
    <div class="px-5 py-3 flex items-center justify-between">
        <div>
            <h2 class="font-semibold">Daftar Transaksi</h2>
            <p class="text-xs text-gray-500 mt-0.5">{{ $transactions->total() }} entri ditemukan.</p>
        </div>
    </div>

    <form method="GET" class="p-4 flex flex-wrap gap-2">
        <input type="text" name="q" value="{{ request('q') }}" placeholder="Cari nama / kode barang…"
               class="border border-gray-300 rounded-lg px-3 py-1.5 text-sm flex-1 min-w-[240px]">
        <button class="px-3 py-1.5 rounded-lg bg-gray-700 text-white text-sm hover:bg-gray-800">Filter</button>
        @if (request()->hasAny(['q']))
            <a href="{{ url()->current() }}" class="px-3 py-1.5 rounded-lg border border-gray-300 text-sm hover:bg-gray-50">Reset</a>
        @endif
    </form>

    <div class="overflow-x-auto">
        <table class="w-full text-xs whitespace-nowrap">
            <thead class="bg-gray-50 text-[10px] uppercase text-gray-500">
                <tr>
                    <th class="w-10 px-3 py-1">
                        <input type="checkbox" id="selectAll" class="rounded border-gray-300">
                    </th>
                    <th class="text-left px-3 py-1">No. Ref</th>
                    <th class="text-left px-3 py-1">Kode</th>
                    <th class="text-left px-3 py-1">Nama Barang</th>
                    <th class="text-left px-3 py-1">SN</th>
                    <th class="text-right px-3 py-1">Qty</th>
                    <th class="text-left px-3 py-1">Dari</th>
                    <th class="text-center px-3 py-1">Status</th>
                    <th class="text-left px-3 py-1">Tanggal</th>
                    <th class="text-right px-3 py-1 w-48">Aksi</th>
                </tr>
            </thead>
            <tbody class="">
                @forelse ($transactions as $trx)
                    <tr class="hover:bg-gray-50">
                        <td class="px-3 py-1">
                            <input type="checkbox" name="ids[]" value="{{ $trx->id }}" class="row-check rounded border-gray-300">
                        </td>
                        <td class="px-3 py-1 font-mono text-xs">{{ $trx->reference_number }}</td>
                        <td class="px-3 py-1 font-mono text-xs">{{ $trx->item->code ?? '-' }}</td>
                        <td class="px-3 py-1">
                            <div class="font-medium">{{ $trx->item->name ?? '-' }}</div>
                            <div class="text-xs text-gray-500">{{ $trx->item->category?->name ?? '' }}</div>
                        </td>
                        <td class="px-3 py-1">@include('gudang.partials.sn-cell', ['sn' => $trx->sn])</td>
                        <td class="px-3 py-1 text-right font-semibold">{{ $trx->quantity }}</td>
                        <td class="px-3 py-1 text-xs text-gray-500">
                            @if ($trx->relatedCustomer)
                                <i class="fas fa-user"></i> {{ $trx->relatedCustomer->name }}
                            @elseif ($trx->related_type && $trx->related_id)
                                <span class="text-gray-400">Terhubung ID {{ $trx->related_id }}</span>
                            @else
                                —
                            @endif
                        </td>
                        <td class="px-3 py-1 text-center">
                            <span class="inline-block px-2 py-0.5 text-xs rounded {{ $badgeClass }}">{{ $badgeLabel }}</span>
                        </td>
                        <td class="px-3 py-1 text-xs text-gray-500">{{ $trx->created_at->format('d M Y H:i') }}</td>
                        <td class="px-3 py-1 text-right whitespace-nowrap space-x-1">
                            <form method="POST" action="{{ route('gudang.transactions.return', $trx->id) }}" class="inline"
                                  onsubmit="return confirm('Kembalikan barang ini ke stok?');">
                                @csrf
                                <button class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-medium rounded-lg bg-emerald-50 text-emerald-700 border border-emerald-200 hover:bg-emerald-100">
                                    <i class="fas fa-rotate-left"></i> Kembalikan
                                </button>
                            </form>
                            @if ($mode === 'check')
                                <form method="POST" action="{{ route('gudang.transactions.damaged', $trx->id) }}" class="inline"
                                      onsubmit="return confirm('Tandai sebagai rusak?');">
                                    @csrf
                                    <button class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-medium rounded-lg bg-red-50 text-red-700 border border-red-200 hover:bg-red-100">
                                        <i class="fas fa-ban"></i> Rusak
                                    </button>
                                </form>
                            @else
                                <form method="POST" action="{{ route('gudang.transactions.check', $trx->id) }}" class="inline"
                                      onsubmit="return confirm('Pindahkan ke daftar pengecekan?');">
                                    @csrf
                                    <button class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-medium rounded-lg bg-amber-50 text-amber-700 border border-amber-200 hover:bg-amber-100">
                                        <i class="fas fa-magnifying-glass"></i> Cek
                                    </button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="10" class="text-center py-8 text-gray-400">{{ $emptyMessage }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="p-4 border-t border-gray-200">{{ $transactions->links() }}</div>
</div>

<script>
    document.getElementById('selectAll')?.addEventListener('change', (e) => {
        document.querySelectorAll('.row-check').forEach(cb => cb.checked = e.target.checked);
    });
</script>
