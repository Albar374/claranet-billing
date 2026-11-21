@extends('layouts.app')
@section('title', 'Pelanggan Vendor')
@section('breadcrumb')
<a href="{{ route('vendor.index') }}" class="text-gray-400 hover:text-gray-600"><i class="fas fa-screwdriver-wrench mr-1"></i> Vendor</a>
<span class="mx-1 text-gray-300">/</span>
<span class="text-gray-700">Pelanggan</span>
@endsection

@section('content')
<div class="space-y-4">
    <div>
        <h1 class="text-2xl font-bold text-gray-800">Pelanggan Vendor</h1>
        <p class="text-gray-500 text-sm mt-1">Semua pelanggan yang sudah dimasukkan ke suatu vendor. Melepas pelanggan tidak menghapus data pelanggan.</p>
    </div>

    <form id="vendor-bulk-form" method="POST" action="{{ route('vendor.customers.bulk-remove') }}" class="hidden">@csrf</form>

    <div class="bg-white rounded-xl border border-gray-200 shadow-sm" x-data="vendorBulkSelect({{ collect($customers->items())->pluck('id')->toJson() }})">
        <form method="GET" action="{{ route('vendor.customers') }}" class="p-3 border-b border-gray-200 flex gap-2 flex-wrap items-center">
            <div class="flex items-center gap-2 flex-1 min-w-[240px]">
                <i class="fas fa-search text-gray-400 text-xs"></i>
                <input type="text" name="search" value="{{ $search ?? '' }}" placeholder="Cari nama / ID pelanggan / username PPPoE…"
                       class="flex-1 border border-gray-300 rounded-lg px-3 py-1.5 text-sm focus:outline-none focus:ring-2 focus:ring-blue-400">
            </div>
            <select name="vendor_id" onchange="this.form.submit()" class="px-3 py-1.5 border border-gray-300 rounded-lg text-sm bg-white">
                <option value="">— Semua Vendor —</option>
                @foreach($vendors as $v)
                    <option value="{{ $v->id }}" @selected(request('vendor_id') == $v->id)>{{ $v->name }}</option>
                @endforeach
            </select>
            <select name="per_page" onchange="this.form.submit()" class="px-3 py-1.5 border border-gray-300 rounded-lg text-sm bg-white">
                @foreach([10, 15, 25, 50] as $n)<option value="{{ $n }}" @selected(($perPage ?? 15) == $n)>{{ $n }} / hal</option>@endforeach
            </select>
            <button type="submit" class="px-3 py-1.5 rounded-lg bg-blue-600 text-white text-sm hover:bg-blue-700"><i class="fas fa-filter"></i> Filter</button>
            @if(request()->hasAny(['search','vendor_id']))
            <a href="{{ route('vendor.customers') }}" class="px-3 py-1.5 rounded-lg border border-gray-300 text-sm hover:bg-gray-50">Reset</a>
            @endif
            <span class="text-xs text-gray-400 ml-auto">{{ $customers->total() }} pelanggan</span>
        </form>

        <div x-show="selected.length > 0" x-cloak x-transition
             class="flex items-center justify-between gap-3 px-4 py-2.5 bg-blue-50 border-b border-blue-100 flex-wrap">
            <div class="flex items-center gap-3">
                <span class="text-sm font-medium text-blue-700"><span x-text="selected.length"></span> pelanggan dipilih</span>
                <button type="button" @click="selected = []" class="text-xs text-blue-500 hover:text-blue-700 underline">Batal pilih</button>
            </div>
            <button type="button" @click="submitBulk()"
                    class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-red-600 text-white text-xs font-medium rounded-lg hover:bg-red-700">
                <i class="fas fa-link-slash text-[10px]"></i> Lepas dari Vendor
            </button>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 border-b border-gray-200">
                    <tr>
                        <th class="px-3 py-1.5 text-center w-10">
                            <input type="checkbox" :checked="selectAll" @change="toggleAll($event.target.checked)"
                                   class="w-4 h-4 rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                        </th>
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Pelanggan</th>
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Vendor</th>
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Paket</th>
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Zona</th>
                        <th class="px-4 py-1.5 text-center text-xs font-semibold text-gray-500 uppercase">Status</th>
                        <th class="px-4 py-1.5 text-center text-xs font-semibold text-gray-500 uppercase w-20">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @forelse($customers as $c)
                    <tr class="hover:bg-gray-50">
                        <td class="px-3 py-1.5 text-center">
                            <input type="checkbox" :checked="isSelected({{ $c->id }})" @change="toggle({{ $c->id }})"
                                   class="w-4 h-4 rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                        </td>
                        <td class="px-4 py-1.5">
                            <a href="{{ route('vendor.customer.show', $c) }}" class="font-medium text-gray-800 hover:text-blue-600">{{ $c->name }}</a>
                            <div class="text-[11px] text-gray-400 font-mono">{{ $c->customer_id }}@if($c->pppoe_username) · {{ $c->pppoe_username }}@endif</div>
                        </td>
                        <td class="px-4 py-1.5">
                            @if($c->vendor)
                            <a href="{{ route('vendor.show', $c->vendor) }}" class="inline-flex items-center px-2 py-0.5 text-[11px] font-medium rounded-full bg-orange-100 text-orange-700 hover:bg-orange-200">{{ $c->vendor->name }}</a>
                            @else <span class="text-xs text-gray-300">—</span> @endif
                        </td>
                        <td class="px-4 py-1.5 text-xs text-gray-700">{{ $c->package?->name ?? '—' }}</td>
                        <td class="px-4 py-1.5 text-xs text-gray-700">{{ $c->zone?->name ?? '—' }}</td>
                        <td class="px-4 py-1.5 text-center">
                            <span class="inline-flex items-center px-2 py-0.5 text-xs rounded-full {{ $c->status === 'active' ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-500' }}">{{ ucfirst((string) $c->status) }}</span>
                        </td>
                        <td class="px-4 py-1.5 text-center">
                            <a href="{{ route('vendor.customer.show', $c) }}" title="Detail"
                               class="px-2 py-1 text-xs rounded-lg bg-gray-100 text-gray-700 hover:bg-blue-50 hover:text-blue-600"><i class="fas fa-eye"></i></a>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="7" class="text-center py-12 text-gray-400">
                        <i class="fas fa-users text-4xl mb-2 block"></i>{{ request()->hasAny(['search','vendor_id']) ? 'Tidak ada pelanggan yang cocok dengan filter.' : 'Belum ada pelanggan yang dimasukkan ke vendor.' }}
                    </td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($customers->hasPages())
        <div class="p-4 border-t border-gray-200">{{ $customers->links() }}</div>
        @endif
    </div>
</div>

@push('scripts')
<script>
function vendorBulkSelect(allIds) {
    return {
        allIds: allIds.map(Number),
        selected: [],
        get selectAll() { return this.selected.length > 0 && this.selected.length === this.allIds.length; },
        toggleAll(checked) { this.selected = checked ? [...this.allIds] : []; },
        toggle(id) {
            id = Number(id);
            const idx = this.selected.indexOf(id);
            idx === -1 ? this.selected.push(id) : this.selected.splice(idx, 1);
        },
        isSelected(id) { return this.selected.includes(Number(id)); },
        submitBulk() {
            if (!this.selected.length) return;
            const self = this;
            confirmDialog('Lepas ' + this.selected.length + ' pelanggan terpilih dari vendor? Data pelanggan tetap utuh.', function () {
                const form = document.getElementById('vendor-bulk-form');
                form.querySelectorAll('input[name="ids[]"]').forEach(el => el.remove());
                self.selected.forEach(id => {
                    const inp = document.createElement('input');
                    inp.type = 'hidden'; inp.name = 'ids[]'; inp.value = String(id);
                    form.appendChild(inp);
                });
                form.submit();
            }, 'Ya, Lepas');
        }
    };
}
</script>
@endpush
@endsection
