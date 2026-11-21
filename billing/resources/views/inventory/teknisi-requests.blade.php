@extends('layouts.app')
@section('title', 'Permintaan Teknisi')
@section('breadcrumb')
<span class="text-gray-600">Permintaan Teknisi</span>
@endsection

@section('content')
<div class="space-y-6" x-data="teknisiRequests()">

    <div class="flex items-center justify-between flex-wrap gap-3">
        <h1 class="text-xl font-bold text-gray-800">Permintaan Teknisi</h1>
    </div>

    @if(session('success'))
    <div class="bg-green-50 border border-green-200 text-green-700 px-4 py-3 rounded-xl text-sm">{{ session('success') }}</div>
    @endif
    @if(session('error'))
    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-sm">{{ session('error') }}</div>
    @endif

    {{-- Filter --}}
    <form method="GET" class="flex flex-wrap gap-3">
        <input type="text" name="search" value="{{ request('search') }}" placeholder="Cari no. permintaan / nama teknisi..."
               class="px-3 py-2 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 w-64">
        <select name="status" onchange="this.form.submit()" class="px-3 py-2 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            <option value="">Semua Status</option>
            @foreach(['pending'=>'Menunggu','approved'=>'Disetujui','rejected'=>'Ditolak','delivered'=>'Terkirim'] as $val=>$lbl)
            <option value="{{ $val }}" @selected(request('status')===$val)>{{ $lbl }}</option>
            @endforeach
        </select>
        <select name="per_page" onchange="this.form.submit()" class="px-3 py-2 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            @foreach([10,25,50,100] as $pp)
            <option value="{{ $pp }}" @selected((int) request('per_page',15)===$pp)>{{ $pp }} / halaman</option>
            @endforeach
        </select>
        <button type="submit" class="px-4 py-2 bg-blue-600 text-white rounded-xl text-sm hover:bg-blue-700"><i class="fas fa-search mr-1"></i> Cari</button>
        @if(request('search') || request('status') || request('per_page'))
        <a href="{{ route('inventory.teknisi-requests') }}" class="px-4 py-2 border border-gray-200 rounded-xl text-sm hover:bg-gray-50">Reset</a>
        @endif
    </form>

    {{-- Bulk action bar --}}
    <div x-show="selected.length" x-cloak
         class="bg-blue-50 border border-blue-200 rounded-xl px-4 py-2.5 flex items-center justify-between gap-3">
        <span class="text-sm text-blue-700"><span x-text="selected.length"></span> permintaan terpilih</span>
        <button type="button" @click="bulkDelete()"
                class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-red-600 text-white text-xs font-medium rounded-lg hover:bg-red-700">
            <i class="fas fa-trash text-xs"></i> Hapus Terpilih
        </button>
    </div>

    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 text-gray-500 text-xs uppercase tracking-wide">
                <tr>
                    <th class="px-4 py-3 text-center w-10">
                        <input type="checkbox" @change="toggleAll($event)" :checked="allChecked" :disabled="pageIds.length === 0"
                               class="rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                    </th>
                    <th class="px-4 py-3 text-left">No. Permintaan</th>
                    <th class="px-4 py-3 text-left">Teknisi</th>
                    <th class="px-4 py-3 text-left">Barang Diminta</th>
                    <th class="px-4 py-3 text-center">Status</th>
                    <th class="px-4 py-3 text-left">Tanggal</th>
                    <th class="px-4 py-3 text-center">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-50">
                @forelse($requests as $req)
                <tr class="hover:bg-gray-50 transition-colors">
                    <td class="px-4 py-3 text-center">
                        <input type="checkbox" value="{{ $req->id }}" x-model="selected"
                               class="rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                    </td>
                    <td class="px-4 py-3 font-mono text-xs text-gray-700">{{ $req->reference_number }}</td>
                    <td class="px-4 py-3">
                        <div class="font-medium text-gray-800">{{ $req->requester?->name ?? '—' }}</div>
                        @if($req->requester?->phone)<div class="text-[11px] text-gray-400">{{ $req->requester->phone }}</div>@endif
                    </td>
                    <td class="px-4 py-3 text-gray-600">
                        @php $its = $req->items; @endphp
                        @if($its->isEmpty())
                            <span class="text-gray-300">—</span>
                        @else
                            <div class="text-xs">
                                {{ $its->take(2)->map(fn($it) => ($it->item?->name ?? 'Barang') . ' ×' . ($it->qty_approved ?? $it->qty_requested))->join(', ') }}@if($its->count() > 2) <span class="text-gray-400">+{{ $its->count() - 2 }} lainnya</span>@endif
                            </div>
                            <div class="text-[11px] text-gray-400">{{ $its->count() }} jenis · {{ $its->sum(fn($it) => $it->qty_approved ?? $it->qty_requested) }} unit</div>
                        @endif
                    </td>
                    <td class="px-4 py-3 text-center">
                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-medium {{ $req->status_color }}">{{ $req->status_label }}</span>
                    </td>
                    <td class="px-4 py-3 text-xs text-gray-500">{{ $req->created_at->format('d M Y H:i') }}</td>
                    <td class="px-4 py-3 text-center">
                        <form method="POST" action="{{ route('inventory.teknisi-requests.destroy', $req) }}"
                              onsubmit="return confirm('Hapus permintaan {{ $req->reference_number }}? Tindakan ini tidak dapat dibatalkan.')">
                            @csrf @method('DELETE')
                            <button type="submit" title="Hapus permintaan" class="px-2 py-1 text-xs rounded-lg bg-red-50 text-red-600 hover:bg-red-100"><i class="fas fa-trash"></i></button>
                        </form>
                    </td>
                </tr>
                @empty
                <tr><td colspan="7" class="px-4 py-12 text-center text-gray-400">
                    <i class="fas fa-clipboard-list text-3xl text-gray-200 mb-2 block"></i>Belum ada permintaan teknisi.
                </td></tr>
                @endforelse
            </tbody>
        </table>
        @if($requests->hasPages())
        <div class="px-4 py-3 border-t border-gray-100">{{ $requests->links() }}</div>
        @endif
    </div>
</div>

@push('scripts')
<script>
function teknisiRequests() {
    return {
        selected: [],
        pageIds: {{ Illuminate\Support\Js::from($requests->getCollection()->pluck('id')->map(fn($i)=>(string)$i)->values()) }},
        get allChecked() { return this.pageIds.length > 0 && this.selected.length === this.pageIds.length; },
        toggleAll(e) { this.selected = e.target.checked ? [...this.pageIds] : []; },
        bulkDelete() {
            if (!this.selected.length) return;
            const ids = [...this.selected];
            // window.confirm di-override app (selalu false) → pakai confirmDialog async, submit di callback.
            const doDelete = () => {
                const f = document.createElement('form');
                f.method = 'POST';
                f.action = '{{ route('inventory.teknisi-requests.bulk-delete') }}';
                f.style.display = 'none';
                f.innerHTML = '<input type="hidden" name="_token" value="{{ csrf_token() }}">';
                ids.forEach(id => {
                    const i = document.createElement('input');
                    i.type = 'hidden'; i.name = 'ids[]'; i.value = id;
                    f.appendChild(i);
                });
                document.body.appendChild(f);
                f.submit();
            };
            if (typeof confirmDialog === 'function') {
                confirmDialog('Hapus ' + ids.length + ' permintaan teknisi terpilih? Tindakan ini tidak dapat dibatalkan.', doDelete);
            } else {
                doDelete();
            }
        },
    };
}
</script>
@endpush
@endsection
