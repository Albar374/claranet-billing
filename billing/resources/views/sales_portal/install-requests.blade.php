@extends('layouts.staff-portal', ['portal' => 'sales'])
@section('title', 'Request Pemasangan')
@section('header', 'Request Pemasangan')

@section('content')
<div class="space-y-4"
     x-data="{
        selected: [],
        allIds: @js($requests->getCollection()->where('status','pending')->pluck('id')->map(fn($i)=>(string)$i)->values()),
        get allChecked() { return this.allIds.length > 0 && this.selected.length === this.allIds.length; },
        toggleAll(e) { this.selected = e.target.checked ? [...this.allIds] : []; },
        bulkDelete() {
            if (!this.selected.length) return;
            if (!confirm('Batalkan ' + this.selected.length + ' request terpilih?')) return;
            this.$refs.bulkForm.submit();
        }
     }">

    {{-- Link form registrasi publik khusus sales ini --}}
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm px-4 py-3"
         x-data="{
            url: @js($publicFormUrl),
            copied: false,
            copy() {
                const done = () => { this.copied = true; setTimeout(() => this.copied = false, 2000); };
                if (navigator.clipboard && window.isSecureContext) {
                    navigator.clipboard.writeText(this.url).then(done).catch(() => this.fallback(done));
                } else { this.fallback(done); }
            },
            fallback(done) {
                const el = this.$refs.urlInput;
                el.removeAttribute('readonly'); el.select();
                try { document.execCommand('copy'); done(); } catch (e) {}
                el.setAttribute('readonly', 'readonly'); window.getSelection().removeAllRanges();
            }
         }">
        <div class="flex items-start gap-2 mb-2">
            <i class="fas fa-link text-blue-500 mt-1"></i>
            <div>
                <p class="text-sm font-semibold text-gray-800">Link Form Registrasi Anda</p>
                <p class="text-xs text-gray-500">Bagikan link ini ke calon pelanggan. Setiap pendaftaran lewat link ini otomatis tercatat atas nama Anda.</p>
            </div>
        </div>
        <div class="flex items-center gap-2 flex-wrap">
            <input type="text" readonly :value="url" x-ref="urlInput" @focus="$event.target.select()"
                   class="flex-1 min-w-[200px] px-3 py-1.5 border border-gray-300 rounded-lg text-sm bg-gray-50 text-gray-600 focus:outline-none focus:ring-2 focus:ring-blue-500">
            <button type="button" @click="copy()"
                    class="shrink-0 inline-flex items-center gap-1.5 px-3 py-1.5 bg-blue-600 text-white text-sm font-medium rounded-lg hover:bg-blue-700 transition-colors">
                <i class="fas" :class="copied ? 'fa-check' : 'fa-copy'"></i>
                <span x-text="copied ? 'Tersalin!' : 'Salin Link'"></span>
            </button>
            <a :href="url" target="_blank" rel="noopener"
               class="shrink-0 inline-flex items-center gap-1.5 px-3 py-1.5 bg-gray-100 text-gray-600 text-sm font-medium rounded-lg hover:bg-gray-200 transition-colors">
                <i class="fas fa-external-link-alt text-xs"></i> Buka
            </a>
        </div>
    </div>

    {{-- Filter --}}
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm px-4 py-3">
        <form method="GET" action="{{ route('salesportal.install-requests.index') }}"
              class="flex items-center gap-2 flex-wrap">
            <input type="hidden" name="per_page" value="{{ request('per_page', 10) }}">
            @if(request('activated_month'))
            <input type="hidden" name="activated_month" value="{{ request('activated_month') }}">
            @endif
            <input type="text" name="q" value="{{ request('q') }}"
                   placeholder="Cari nama, WA, alamat..."
                   autocomplete="off"
                   class="flex-1 min-w-[180px] px-3 py-1.5 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            <select name="status"
                    class="shrink-0 px-3 py-1.5 border border-gray-300 rounded-lg text-sm bg-white focus:outline-none focus:ring-2 focus:ring-blue-500">
                <option value="">Semua Status</option>
                <option value="menunggu"  {{ request('status') === 'menunggu'  ? 'selected' : '' }}>Belum Terpasang</option>
                <option value="pending"   {{ request('status') === 'pending'   ? 'selected' : '' }}>Menunggu</option>
                <option value="processed" {{ request('status') === 'processed' ? 'selected' : '' }}>Diproses</option>
                <option value="rejected"  {{ request('status') === 'rejected'  ? 'selected' : '' }}>Ditolak</option>
                <option value="activated" {{ request('status') === 'activated' ? 'selected' : '' }}>Terpasang</option>
            </select>
            <input type="month" name="month" value="{{ request('month') }}" data-no-search
                   class="shrink-0 px-3 py-1.5 border border-gray-300 rounded-lg text-sm bg-white focus:outline-none focus:ring-2 focus:ring-blue-500">
            <button type="submit"
                    class="shrink-0 inline-flex items-center gap-1.5 px-3 py-1.5 bg-gray-800 text-white text-sm font-medium rounded-lg hover:bg-gray-700 transition-colors">
                <i class="fas fa-search text-xs"></i> Filter
            </button>
            @if(request('q') || request('status') || request('month') || request('activated_month'))
            <a href="{{ route('salesportal.install-requests.index') }}"
               class="shrink-0 inline-flex items-center gap-1.5 px-3 py-1.5 bg-gray-100 text-gray-600 text-sm font-medium rounded-lg hover:bg-gray-200 transition-colors">
                <i class="fas fa-times text-xs"></i> Reset
            </a>
            @endif
            <a href="{{ route('salesportal.install-requests.create') }}"
               class="shrink-0 inline-flex items-center gap-1.5 px-3 py-1.5 bg-blue-600 text-white text-sm font-medium rounded-lg hover:bg-blue-700 transition-colors ml-auto">
                <i class="fas fa-plus text-xs"></i> Tambah Request
            </a>
        </form>
    </div>

    @if(session('success'))
    <div class="bg-green-50 border border-green-200 text-green-700 text-sm px-4 py-3 rounded-xl flex items-center gap-2">
        <i class="fas fa-circle-check"></i> {{ session('success') }}
    </div>
    @endif
    @if(session('error') || $errors->any())
    <div class="bg-red-50 border border-red-200 text-red-700 text-sm px-4 py-3 rounded-xl flex items-center gap-2">
        <i class="fas fa-circle-exclamation"></i> {{ session('error') ?? $errors->first() }}
    </div>
    @endif

    {{-- Bulk action bar (hanya request pending yang bisa dibatalkan massal) --}}
    <div x-show="selected.length" x-cloak
         class="bg-blue-50 border border-blue-200 rounded-xl px-4 py-2.5 flex items-center justify-between gap-3">
        <span class="text-sm text-blue-700"><span x-text="selected.length"></span> request pending terpilih</span>
        <button type="button" @click="bulkDelete()"
                class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-red-600 text-white text-xs font-medium rounded-lg hover:bg-red-700">
            <i class="fas fa-trash text-xs"></i> Batalkan Terpilih
        </button>
    </div>
    <form method="POST" action="{{ route('salesportal.install-requests.bulk-destroy') }}" x-ref="bulkForm" class="hidden">
        @csrf
        <template x-for="id in selected" :key="id"><input type="hidden" name="ids[]" :value="id"></template>
    </form>

    {{-- Table --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <div class="flex items-center justify-between px-5 py-3 border-b border-gray-100 gap-3 flex-wrap">
            <p class="text-sm text-gray-500">
                @if($requests->total())
                Menampilkan <span class="font-semibold text-gray-800">{{ $requests->firstItem() }}–{{ $requests->lastItem() }}</span>
                dari <span class="font-semibold text-gray-800">{{ $requests->total() }}</span> request
                @else
                <span class="font-semibold text-gray-800">0</span> request ditemukan
                @endif
            </p>
            <div class="flex items-center gap-2">
                <span class="text-sm text-gray-500">Tampilkan:</span>
                <select onchange="changePerPage(this.value)"
                        class="px-3 py-1.5 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                    @foreach([10, 25, 50] as $n)
                    <option value="{{ $n }}" {{ request('per_page', 10) == $n ? 'selected' : '' }}>{{ $n }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full">
                <thead>
                    <tr class="border-b border-gray-200 bg-gray-50">
                        <th class="px-4 py-2 text-left w-10">
                            <input type="checkbox" @change="toggleAll($event)" :checked="allChecked"
                                   :disabled="allIds.length === 0"
                                   class="rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                        </th>
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase w-10 hidden sm:table-cell">No</th>
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Nama / Kontak</th>
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase hidden md:table-cell">Paket</th>
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase hidden lg:table-cell">Alamat</th>
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Status</th>
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase hidden md:table-cell">Tgl Request</th>
                        <th class="px-4 py-1.5 text-right text-xs font-semibold text-gray-500 uppercase">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @forelse($requests as $i => $req)
                    @php $isPending = $req->status === 'pending'; @endphp
                    <tr class="hover:bg-gray-50 transition-colors">
                        <td class="px-4 py-1.5">
                            @if($isPending)
                            <input type="checkbox" value="{{ $req->id }}" x-model="selected"
                                   class="rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                            @else
                            <i class="fas fa-lock text-gray-300 text-xs" title="Sudah diproses"></i>
                            @endif
                        </td>
                        <td class="px-4 py-1.5 text-sm text-gray-400 hidden sm:table-cell">{{ $requests->firstItem() + $i }}</td>
                        <td class="px-4 py-1.5">
                            <div class="text-sm font-medium text-gray-800">{{ $req->name }}</div>
                            <div class="text-xs text-gray-400">{{ $req->whatsapp ?? '-' }}</div>
                        </td>
                        <td class="px-4 py-1.5 text-sm text-gray-600 hidden md:table-cell">
                            {{ $req->package?->name ?? '-' }}
                        </td>
                        <td class="px-4 py-1.5 text-sm text-gray-500 hidden lg:table-cell max-w-[200px] truncate">
                            {{ $req->address ?? '-' }}
                        </td>
                        <td class="px-4 py-1.5">
                            @php [$statusLabel, $bg, $txt] = $req->status_view ?? ['—', 'bg-gray-100', 'text-gray-500']; @endphp
                            <span class="inline-flex items-center px-2 py-0.5 text-[11px] font-medium rounded-full {{ $bg }} {{ $txt }}">
                                {{ $statusLabel }}
                            </span>
                        </td>
                        <td class="px-4 py-1.5 text-sm text-gray-500 hidden md:table-cell">
                            {{ $req->created_at->format('d M Y') }}
                        </td>
                        <td class="px-4 py-1.5">
                            <div class="flex items-center justify-end gap-1">
                                <a href="{{ route('salesportal.install-requests.show', $req) }}" title="Detail"
                                   class="inline-flex items-center px-2 py-1 bg-blue-50 text-blue-600 text-xs rounded-lg hover:bg-blue-100">
                                    <i class="fas fa-eye text-xs"></i>
                                </a>
                                @if($isPending)
                                <a href="{{ route('salesportal.install-requests.edit', $req) }}" title="Edit"
                                   class="inline-flex items-center px-2 py-1 bg-gray-50 text-gray-600 text-xs rounded-lg hover:bg-gray-100">
                                    <i class="fas fa-pen text-xs"></i>
                                </a>
                                <form method="POST" action="{{ route('salesportal.install-requests.destroy', $req) }}"
                                      onsubmit="return confirm('Batalkan request pemasangan {{ addslashes($req->name) }}?')">
                                    @csrf @method('DELETE')
                                    <button type="submit" title="Batalkan"
                                            class="inline-flex items-center px-2 py-1 bg-red-50 text-red-600 text-xs rounded-lg hover:bg-red-100">
                                        <i class="fas fa-trash text-xs"></i>
                                    </button>
                                </form>
                                @else
                                <span class="inline-flex items-center px-1.5 text-gray-300" title="Sudah diproses"><i class="fas fa-lock text-xs"></i></span>
                                @endif
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="8" class="px-5 py-12 text-center">
                            <i class="fas fa-inbox text-gray-300 text-4xl mb-3 block"></i>
                            <p class="text-gray-500 text-sm">Belum ada request pemasangan</p>
                            <a href="{{ route('salesportal.install-requests.create') }}"
                               class="mt-3 inline-flex items-center gap-1.5 px-3 py-1.5 bg-blue-600 text-white text-sm font-medium rounded-lg hover:bg-blue-700">
                                <i class="fas fa-plus text-xs"></i> Tambah Request
                            </a>
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($requests->hasPages())
        <div class="px-5 py-4 border-t border-gray-100">{{ $requests->links() }}</div>
        @endif
    </div>

</div>

@push('scripts')
<script>
function changePerPage(val) {
    const url = new URL(window.location);
    url.searchParams.set('per_page', val);
    url.searchParams.delete('page');
    window.location = url;
}
</script>
@endpush
@endsection
