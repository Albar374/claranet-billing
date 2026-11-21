@extends('layouts.app')
@section('title', 'Barang Perlu Dicek')
@section('breadcrumb')
<span class="text-gray-400"><i class="fas fa-boxes-stacked mr-1"></i> Inventaris</span>
<span class="text-gray-400 mx-1">/</span>
<span class="text-gray-600">Barang Perlu Dicek</span>
@endsection

@section('content')
<div class="space-y-6">

    <div class="flex items-center justify-between flex-wrap gap-3">
        <h1 class="text-xl font-bold text-gray-800">Barang Perlu Dicek</h1>
    </div>

    @if(session('success'))
    <div class="bg-green-50 border border-green-200 text-green-700 px-4 py-3 rounded-xl text-sm">{{ session('success') }}</div>
    @endif
    @if(session('error'))
    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-sm">{{ session('error') }}</div>
    @endif

    {{-- Filter --}}
    <form method="GET" class="flex flex-wrap gap-3">
        <input type="text" name="search" value="{{ request('search') }}" placeholder="Cari nama / kode..."
               class="px-3 py-2 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 w-56">
        <button type="submit" class="px-4 py-2 bg-blue-600 text-white rounded-xl text-sm hover:bg-blue-700">Filter</button>
        @if(request('search'))
        <a href="{{ route('inventory.checks') }}" class="px-4 py-2 border border-gray-200 rounded-xl text-sm hover:bg-gray-50">Reset</a>
        @endif
    </form>

    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 text-gray-500 text-xs uppercase tracking-wide">
                <tr>
                    <th class="px-4 py-3 text-left">Ref</th>
                    <th class="px-4 py-3 text-left">Kode</th>
                    <th class="px-4 py-3 text-left">Nama Barang</th>
                    <th class="px-4 py-3 text-center">Qty</th>
                    <th class="px-4 py-3 text-left">SN</th>
                    <th class="px-4 py-3 text-left">Pelanggan</th>
                    <th class="px-4 py-3 text-left">Keterangan</th>
                    <th class="px-4 py-3 text-left">Tanggal</th>
                    <th class="px-4 py-3 text-center">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse($transactions as $t)
                <tr class="hover:bg-gray-50 transition-colors" id="check-row-{{ $t->id }}">
                    <td class="px-4 py-3 font-mono text-xs text-gray-500">{{ $t->reference_number }}</td>
                    <td class="px-4 py-3 font-mono text-xs text-gray-600">{{ $t->item->code ?? '-' }}</td>
                    <td class="px-4 py-3 font-medium text-gray-800">{{ $t->item->name ?? '-' }}</td>
                    <td class="px-4 py-3 text-center text-gray-700">{{ $t->quantity }} {{ $t->item->unit ?? '' }}</td>
                    <td class="px-4 py-3 font-mono text-xs text-gray-600">{{ $t->sn ?? '-' }}</td>
                    <td class="px-4 py-3 text-gray-700">
                        @if($t->relatedCustomer)
                        <a href="{{ route('customers.show', $t->relatedCustomer) }}" class="text-blue-600 hover:underline">
                            {{ $t->relatedCustomer->name }}
                        </a>
                        @else
                        <span class="text-gray-400">-</span>
                        @endif
                    </td>
                    <td class="px-4 py-3 text-gray-500 text-xs">{{ $t->notes ?? $t->reason ?? '-' }}</td>
                    <td class="px-4 py-3 text-gray-400 text-xs">{{ $t->created_at->format('d M Y') }}</td>
                    <td class="px-4 py-3 text-center">
                        <div class="inline-block">
                            <button onclick="toggleCheckMenu(event, {{ $t->id }})"
                                    class="w-8 h-8 flex items-center justify-center rounded-lg text-gray-400 hover:bg-gray-100 hover:text-gray-700 transition-colors">
                                <i class="fas fa-ellipsis-vertical"></i>
                            </button>
                        </div>
                    </td>
                </tr>
                @empty
                <tr><td colspan="9" class="px-4 py-8 text-center text-gray-400">Tidak ada data barang yang perlu dicek.</td></tr>
                @endforelse
            </tbody>
        </table>
        @if($transactions->hasPages())
        <div class="px-4 py-3 border-t border-gray-100">{{ $transactions->links() }}</div>
        @endif
    </div>

</div>
@endsection
@push('scripts')
<script>
// Shared floating dropdown for checks page
(function() {
    const dropdown = document.createElement('div');
    dropdown.id = 'check-action-dropdown';
    dropdown.className = 'hidden fixed z-[9999] w-52 bg-white rounded-xl shadow-xl border border-gray-100 py-1 text-left';
    dropdown.innerHTML = `
        <button data-action="return"
                class="w-full px-4 py-2.5 text-sm text-green-700 hover:bg-green-50 flex items-center gap-2">
            <i class="fas fa-undo w-4 text-center"></i> Kembalikan ke stok
        </button>
        <button data-action="damaged"
                class="w-full px-4 py-2.5 text-sm text-red-700 hover:bg-red-50 flex items-center gap-2">
            <i class="fas fa-tools w-4 text-center"></i> Barang rusak
        </button>
    `;
    document.body.appendChild(dropdown);

    dropdown.addEventListener('click', function(e) {
        const btn = e.target.closest('[data-action]');
        if (btn) {
            const action = btn.dataset.action;
            const tid    = parseInt(dropdown.dataset.tid);
            dropdown.classList.add('hidden');
            checkAction(tid, action);
        }
    });

    document.addEventListener('click', function(e) {
        if (!e.target.closest('.check-menu-trigger') && !dropdown.contains(e.target)) {
            dropdown.classList.add('hidden');
        }
    });
})();

function toggleCheckMenu(event, id) {
    event.stopPropagation();
    const dropdown = document.getElementById('check-action-dropdown');
    const btn      = event.currentTarget;
    const rect     = btn.getBoundingClientRect();
    const isOpen   = !dropdown.classList.contains('hidden') && dropdown.dataset.tid == id;

    dropdown.classList.add('hidden');
    if (isOpen) return;

    dropdown.dataset.tid = id;
    const top  = rect.bottom + window.scrollY + 4;
    const left = rect.right + window.scrollX - 208;
    dropdown.style.top  = top + 'px';
    dropdown.style.left = Math.max(8, left) + 'px';
    dropdown.classList.remove('hidden');
}

function checkAction(transactionId, action) {
    const labels = { return: 'dikembalikan ke stok', damaged: 'ditandai rusak' };
    confirmDialog('Barang akan ' + labels[action] + '. Lanjutkan?', async function() {
        const urls = {
            return:  `/inventory/transactions/${transactionId}/return-to-stock`,
            damaged: `/inventory/transactions/${transactionId}/mark-damaged`,
        };
        try {
            const res  = await fetch(urls[action], {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json' },
            });
            const json = await res.json();
            if (json.success) {
                const row = document.getElementById('check-row-' + transactionId);
                if (row) row.remove();
            } else {
                alert(json.message ?? 'Gagal.');
            }
        } catch(e) {
            alert('Koneksi gagal.');
        }
    });
}
</script>
@endpush
