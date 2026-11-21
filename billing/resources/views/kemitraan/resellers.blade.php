@extends('layouts.app')
@section('title', 'Reseller')
@section('breadcrumb')
<a href="#" class="text-gray-400 hover:text-gray-600"><i class="fas fa-handshake mr-1"></i> Kemitraan</a>
<span class="mx-1 text-gray-300">/</span>
<span class="text-gray-700">Reseller</span>
@endsection

@section('content')
<div class="space-y-4">
    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Reseller</h1>
            <p class="text-gray-500 text-sm mt-1">Daftar mitra reseller yang aktif. Setiap reseller bisa punya paket & harga khusus.</p>
        </div>
        <a href="{{ route('kemitraan.reseller.create') }}"
           class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700">
            <i class="fas fa-plus"></i> Tambah Reseller
        </a>
    </div>

    @if(session('success'))<div class="bg-green-50 border border-green-200 text-green-700 px-4 py-2.5 rounded-xl text-sm">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="bg-red-50 border border-red-200 text-red-700 px-4 py-2.5 rounded-xl text-sm">{{ session('error') }}</div>@endif

    @if(session('new_reseller_credentials'))
    @php $cred = session('new_reseller_credentials'); @endphp
    <div x-data="{ open: true }" x-show="open" x-cloak
         class="bg-gradient-to-r from-blue-50 to-indigo-50 border border-blue-200 rounded-xl p-5 shadow-sm">
        <div class="flex items-start justify-between gap-4">
            <div class="flex items-start gap-3">
                <div class="w-10 h-10 rounded-xl bg-blue-600 text-white flex items-center justify-center flex-shrink-0">
                    <i class="fas fa-key"></i>
                </div>
                <div>
                    <p class="font-semibold text-blue-800 text-sm">Akun Portal Reseller Berhasil Dibuat</p>
                    <p class="text-xs text-blue-600 mt-0.5 mb-3">Reseller <strong>{{ $cred['name'] }}</strong> dapat login di portal reseller menggunakan kredensial berikut. <span class="text-red-500 font-medium">Catat sebelum halaman ditutup — password tidak bisa dilihat lagi.</span></p>
                    <div class="flex flex-wrap gap-3">
                        <div class="bg-white border border-blue-200 rounded-lg px-4 py-2.5 min-w-[180px]">
                            <p class="text-[10px] text-gray-400 uppercase font-semibold tracking-wide mb-1">Username</p>
                            <p class="font-mono font-bold text-gray-800 text-sm select-all">{{ $cred['username'] }}</p>
                        </div>
                        <div class="bg-white border border-blue-200 rounded-lg px-4 py-2.5 min-w-[180px]">
                            <p class="text-[10px] text-gray-400 uppercase font-semibold tracking-wide mb-1">Password</p>
                            <p class="font-mono font-bold text-gray-800 text-sm select-all">{{ $cred['password'] }}</p>
                        </div>
                        <div class="bg-white border border-blue-200 rounded-lg px-4 py-2.5">
                            <p class="text-[10px] text-gray-400 uppercase font-semibold tracking-wide mb-1">URL Portal Reseller</p>
                            <a href="{{ url('/reseller') }}" target="_blank" class="font-mono text-blue-600 text-sm hover:underline">{{ url('/reseller') }}</a>
                        </div>
                    </div>
                </div>
            </div>
            <button @click="open = false" class="text-blue-400 hover:text-blue-600 mt-0.5 flex-shrink-0">
                <i class="fas fa-times text-sm"></i>
            </button>
        </div>
    </div>
    @endif

    {{-- Hidden bulk form --}}
    <form id="reseller-bulk-form" method="POST" action="{{ route('kemitraan.reseller.bulk-destroy') }}" class="hidden">@csrf</form>

    <div class="bg-white rounded-xl border border-gray-200 shadow-sm" x-data="resellerBulkSelect({{ $resellers->pluck('id')->toJson() }})">
        {{-- Filter / Search --}}
        <form method="GET" action="{{ route('kemitraan.resellers') }}" class="p-3 border-b border-gray-200 flex gap-2 flex-wrap items-center">
            <div class="flex items-center gap-2 flex-1 min-w-[240px]">
                <i class="fas fa-search text-gray-400 text-xs"></i>
                <input type="text" name="q" value="{{ $search ?? '' }}" placeholder="Cari nama / telepon / email / alamat…"
                       class="flex-1 border border-gray-300 rounded-lg px-3 py-1.5 text-sm focus:outline-none focus:ring-2 focus:ring-blue-400">
            </div>
            <select name="status" onchange="this.form.submit()" class="px-3 py-1.5 border border-gray-300 rounded-lg text-sm bg-white">
                <option value="">— Semua Status —</option>
                <option value="active"   @selected(request('status')==='active')>Aktif</option>
                <option value="inactive" @selected(request('status')==='inactive')>Nonaktif</option>
            </select>
            <select name="per_page" onchange="this.form.submit()" class="px-3 py-1.5 border border-gray-300 rounded-lg text-sm bg-white">
                @foreach([10, 15, 25, 50, 100] as $n)<option value="{{ $n }}" @selected(($perPage ?? 15) == $n)>{{ $n }} / hal</option>@endforeach
            </select>
            <button type="submit" class="px-3 py-1.5 rounded-lg bg-blue-600 text-white text-sm hover:bg-blue-700"><i class="fas fa-filter"></i> Filter</button>
            @if(request()->hasAny(['q','status']))
            <a href="{{ route('kemitraan.resellers') }}" class="px-3 py-1.5 rounded-lg border border-gray-300 text-sm hover:bg-gray-50">Reset</a>
            @endif
            <span class="text-xs text-gray-400 ml-auto">{{ $resellers->total() }} reseller</span>
        </form>

        {{-- Bulk action bar --}}
        <div x-show="selected.length > 0" x-cloak x-transition
             class="flex items-center justify-between gap-3 px-4 py-2.5 bg-blue-50 border-b border-blue-100 flex-wrap">
            <div class="flex items-center gap-3">
                <span class="text-sm font-medium text-blue-700"><span x-text="selected.length"></span> reseller dipilih</span>
                <button type="button" @click="selected = []" class="text-xs text-blue-500 hover:text-blue-700 underline">Batal pilih</button>
            </div>
            <div class="flex items-center gap-2 flex-wrap">
                <label class="text-xs text-gray-600 flex items-center gap-1.5">
                    <input type="checkbox" x-model="forceDelete" class="w-3.5 h-3.5 rounded border-gray-300 text-red-600">
                    <span>Hapus paksa <span class="text-gray-400">(lepas pelanggan ke admin)</span></span>
                </label>
                <button type="button" @click="submitBulkDelete()"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-red-600 text-white text-xs font-medium rounded-lg hover:bg-red-700">
                    <i class="fas fa-trash text-[10px]"></i> Hapus Terpilih
                </button>
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 border-b border-gray-200">
                    <tr>
                        <th class="px-3 py-1.5 text-center w-10">
                            <input type="checkbox" :checked="selectAll" @change="toggleAll($event.target.checked)"
                                   class="w-4 h-4 rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                        </th>
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase w-12">No</th>
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Nama</th>
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Kontak</th>
                        <th class="px-4 py-1.5 text-right text-xs font-semibold text-gray-500 uppercase">Pelanggan</th>
                        <th class="px-4 py-1.5 text-center text-xs font-semibold text-gray-500 uppercase">Status</th>
                        <th class="px-4 py-1.5 text-center text-xs font-semibold text-gray-500 uppercase w-32">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @forelse ($resellers as $i => $r)
                    <tr class="hover:bg-gray-50">
                        <td class="px-3 py-1.5 text-center">
                            <input type="checkbox" :checked="isSelected({{ $r->id }})" @change="toggle({{ $r->id }})"
                                   class="w-4 h-4 rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                        </td>
                        <td class="px-4 py-1.5 text-gray-400">{{ $resellers->firstItem() + $i }}</td>
                        <td class="px-4 py-1.5">
                            <div class="text-sm font-medium text-gray-800 flex items-center gap-1.5 flex-wrap">
                                {{ $r->name }}
                                @if($r->isSetoran())
                                    <span class="inline-flex items-center gap-1 px-1.5 py-0.5 text-[10px] rounded-full font-semibold bg-indigo-100 text-indigo-700" title="Sistem: Setoran ke ISP"><i class="fas fa-hand-holding-dollar text-[9px]"></i> Setoran ke ISP</span>
                                @else
                                    <span class="inline-flex items-center gap-1 px-1.5 py-0.5 text-[10px] rounded-full font-semibold bg-emerald-50 text-emerald-700" title="Sistem: Bagi Hasil"><i class="fas fa-percent text-[9px]"></i> Bagi Hasil</span>
                                @endif
                            </div>
                            @if($r->address)<div class="text-[11px] text-gray-400 truncate max-w-[300px]">{{ $r->address }}</div>@endif
                        </td>
                        <td class="px-4 py-1.5 text-xs text-gray-600">
                            @if($r->phone)<div><i class="fab fa-whatsapp text-green-500 mr-1"></i>{{ $r->phone }}</div>@endif
                            @if($r->email)<div class="text-gray-400"><i class="fas fa-envelope mr-1"></i>{{ $r->email }}</div>@endif
                        </td>
                        <td class="px-4 py-1.5 text-right">
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium {{ $r->customers_count > 0 ? 'bg-blue-50 text-blue-700' : 'bg-gray-100 text-gray-500' }}">{{ $r->customers_count }} pelanggan</span>
                        </td>
                        <td class="px-4 py-1.5 text-center">
                            @if ($r->is_active)
                                <span class="inline-flex items-center px-2 py-0.5 text-xs rounded-full bg-green-100 text-green-700">Aktif</span>
                            @else
                                <span class="inline-flex items-center px-2 py-0.5 text-xs rounded-full bg-gray-100 text-gray-500">Nonaktif</span>
                            @endif
                        </td>
                        <td class="px-4 py-1.5 text-right">
                            <div class="inline-flex items-center gap-1">
                                <a href="{{ route('kemitraan.reseller.show', $r) }}" title="Detail"
                                   class="px-2 py-1 text-xs rounded-lg bg-gray-100 text-gray-700 hover:bg-blue-50 hover:text-blue-600"><i class="fas fa-eye"></i></a>
                                <a href="{{ route('kemitraan.reseller.edit', $r) }}" title="Edit"
                                   class="px-2 py-1 text-xs rounded-lg bg-gray-100 text-gray-700 hover:bg-amber-50 hover:text-amber-600"><i class="fas fa-edit"></i></a>
                                <button type="button"
                                        onclick="destroyReseller({{ $r->id }}, '{{ addslashes($r->name) }}', {{ $r->customers_count }})"
                                        title="Hapus"
                                        class="px-2 py-1 text-xs rounded-lg bg-red-50 text-red-500 hover:bg-red-100"><i class="fas fa-trash"></i></button>
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="7" class="text-center py-12 text-gray-400">
                        <i class="fas fa-handshake text-4xl mb-2 block"></i>Belum ada reseller terdaftar.
                    </td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($resellers->hasPages())
        <div class="p-4 border-t border-gray-200">{{ $resellers->links() }}</div>
        @endif
    </div>
</div>

@push('scripts')
<script>
const RESELLER_CSRF = '{{ csrf_token() }}';
const RESELLER_DESTROY_URLS = {
    @foreach($resellers as $r){{ $r->id }}: '{{ route('kemitraan.reseller.destroy', $r) }}',@endforeach
};

function destroyReseller(id, name, customerCount) {
    const url = RESELLER_DESTROY_URLS[id];
    if (!url) { alertDialog('URL hapus tidak ditemukan untuk reseller #' + id); return; }

    const force = customerCount > 0;
    const msg = force
        ? 'Reseller "' + name + '" masih punya ' + customerCount + ' pelanggan.\n\nHapus paksa? Pelanggan akan dilepas ke admin (reseller_id jadi null).'
        : 'Hapus reseller "' + name + '"?';

    confirmDialog(msg, function () {
        const f = document.createElement('form');
        f.method = 'POST';
        f.action = url;
        const fields = [['_token', RESELLER_CSRF], ['_method', 'DELETE']];
        if (force) fields.push(['force', '1']);
        fields.forEach(([n, v]) => {
            const i = document.createElement('input');
            i.type = 'hidden'; i.name = n; i.value = v;
            f.appendChild(i);
        });
        document.body.appendChild(f);
        f.submit();
    }, force ? 'Ya, Hapus Paksa' : 'Ya, Hapus');
}

function resellerBulkSelect(allIds) {
    return {
        allIds: allIds.map(Number),
        selected: [],
        forceDelete: false,
        get selectAll() { return this.selected.length > 0 && this.selected.length === this.allIds.length; },
        toggleAll(checked) { this.selected = checked ? [...this.allIds] : []; },
        toggle(id) {
            id = Number(id);
            const idx = this.selected.indexOf(id);
            idx === -1 ? this.selected.push(id) : this.selected.splice(idx, 1);
        },
        isSelected(id) { return this.selected.includes(Number(id)); },
        submitBulkDelete() {
            if (!this.selected.length) return;
            const self = this;
            const label = this.forceDelete ? ' (HAPUS PAKSA — pelanggan dilepas)' : '';
            confirmDialog('Hapus ' + this.selected.length + ' reseller terpilih' + label + '? Tindakan ini tidak dapat dibatalkan.', function () {
                const form = document.getElementById('reseller-bulk-form');
                form.querySelectorAll('input[name="ids[]"], input[name="force"]').forEach(el => el.remove());
                self.selected.forEach(id => {
                    const inp = document.createElement('input');
                    inp.type = 'hidden'; inp.name = 'ids[]'; inp.value = String(id);
                    form.appendChild(inp);
                });
                if (self.forceDelete) {
                    const fi = document.createElement('input');
                    fi.type = 'hidden'; fi.name = 'force'; fi.value = '1';
                    form.appendChild(fi);
                }
                form.submit();
            }, 'Ya, Hapus');
        }
    };
}
</script>
@endpush
@endsection
