@extends('layouts.staff-portal', ['portal' => 'sales'])
@section('title', 'Lead Management')
@section('header', 'Lead Management')

@section('content')
<div class="space-y-4"
     x-data="{
        selected: [],
        allIds: @js($leads->getCollection()->pluck('id')->map(fn($i)=>(string)$i)->values()),
        get allChecked() { return this.allIds.length > 0 && this.selected.length === this.allIds.length; },
        toggleAll(e) { this.selected = e.target.checked ? [...this.allIds] : []; },
        bulkDelete() {
            if (!this.selected.length) return;
            if (!confirm('Hapus ' + this.selected.length + ' lead terpilih?')) return;
            const f = this.$refs.bulkForm; f.submit();
        }
     }">

    {{-- Filter --}}
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm px-4 py-3">
        <form method="GET" action="{{ route('salesportal.leads.index') }}" class="flex items-center gap-2 flex-wrap">
            <input type="hidden" name="per_page" value="{{ request('per_page', 10) }}">
            <input type="text" name="q" value="{{ request('q') }}" placeholder="Cari nama, WA, alamat..." autocomplete="off"
                   class="flex-1 min-w-[180px] px-3 py-1.5 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            <select name="status" class="shrink-0 px-3 py-1.5 border border-gray-300 rounded-lg text-sm bg-white focus:outline-none focus:ring-2 focus:ring-blue-500">
                <option value="">Semua Status</option>
                <option value="aktif" {{ request('status') === 'aktif' ? 'selected' : '' }}>Aktif (Baru/Dihubungi/Tertarik)</option>
                @foreach(['baru' => 'Baru', 'dihubungi' => 'Dihubungi', 'tertarik' => 'Tertarik', 'konversi' => 'Konversi', 'batal' => 'Batal'] as $val => $lbl)
                <option value="{{ $val }}" {{ request('status') === $val ? 'selected' : '' }}>{{ $lbl }}</option>
                @endforeach
            </select>
            <button type="submit" class="shrink-0 inline-flex items-center gap-1.5 px-3 py-1.5 bg-gray-800 text-white text-sm font-medium rounded-lg hover:bg-gray-700">
                <i class="fas fa-search text-xs"></i> Filter
            </button>
            @if(request('q') || request('status'))
            <a href="{{ route('salesportal.leads.index') }}" class="shrink-0 inline-flex items-center gap-1.5 px-3 py-1.5 bg-gray-100 text-gray-600 text-sm font-medium rounded-lg hover:bg-gray-200">
                <i class="fas fa-times text-xs"></i> Reset
            </a>
            @endif
            <a href="{{ route('salesportal.leads.create') }}" class="shrink-0 inline-flex items-center gap-1.5 px-3 py-1.5 bg-blue-600 text-white text-sm font-medium rounded-lg hover:bg-blue-700 ml-auto">
                <i class="fas fa-plus text-xs"></i> Tambah Lead
            </a>
        </form>
    </div>

    @if(session('success'))
    <div class="bg-green-50 border border-green-200 text-green-700 text-sm px-4 py-3 rounded-xl flex items-center gap-2">
        <i class="fas fa-circle-check"></i> {{ session('success') }}
    </div>
    @endif
    @if(session('error'))
    <div class="bg-red-50 border border-red-200 text-red-700 text-sm px-4 py-3 rounded-xl flex items-center gap-2">
        <i class="fas fa-circle-exclamation"></i> {{ session('error') }}
    </div>
    @endif

    {{-- Bulk action bar --}}
    <div x-show="selected.length" x-cloak
         class="bg-blue-50 border border-blue-200 rounded-xl px-4 py-2.5 flex items-center justify-between gap-3">
        <span class="text-sm text-blue-700"><span x-text="selected.length"></span> lead terpilih</span>
        <button type="button" @click="bulkDelete()"
                class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-red-600 text-white text-xs font-medium rounded-lg hover:bg-red-700">
            <i class="fas fa-trash text-xs"></i> Hapus Terpilih
        </button>
    </div>
    <form method="POST" action="{{ route('salesportal.leads.bulk-destroy') }}" x-ref="bulkForm" class="hidden">
        @csrf
        <template x-for="id in selected" :key="id"><input type="hidden" name="ids[]" :value="id"></template>
    </form>

    {{-- Table --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <div class="flex items-center justify-between px-5 py-3 border-b border-gray-100 gap-3 flex-wrap">
            <p class="text-sm text-gray-500">
                @if($leads->total())
                Menampilkan <span class="font-semibold text-gray-800">{{ $leads->firstItem() }}–{{ $leads->lastItem() }}</span>
                dari <span class="font-semibold text-gray-800">{{ $leads->total() }}</span> lead
                @else
                <span class="font-semibold text-gray-800">0</span> lead ditemukan
                @endif
            </p>
            <div class="flex items-center gap-2">
                <span class="text-sm text-gray-500">Tampilkan:</span>
                <select onchange="leadPerPage(this.value)"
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
                                   class="rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                        </th>
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Nama / Kontak</th>
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase hidden md:table-cell">Layanan / Paket</th>
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase hidden lg:table-cell">Alamat</th>
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Status</th>
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase hidden md:table-cell">Dibuat</th>
                        <th class="px-4 py-1.5 text-right text-xs font-semibold text-gray-500 uppercase">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @forelse($leads as $lead)
                    @php
                    [$bg, $txt, $lbl] = match($lead->status) {
                        'baru'      => ['bg-sky-100',    'text-sky-700',    'Baru'],
                        'dihubungi' => ['bg-amber-100',  'text-amber-700',  'Dihubungi'],
                        'tertarik'  => ['bg-indigo-100', 'text-indigo-700', 'Tertarik'],
                        'konversi'  => ['bg-green-100',  'text-green-700',  'Konversi'],
                        'batal'     => ['bg-red-100',    'text-red-600',    'Batal'],
                        default     => ['bg-gray-100',   'text-gray-500',   ucfirst($lead->status)],
                    };
                    @endphp
                    <tr class="hover:bg-gray-50 transition-colors">
                        <td class="px-4 py-1.5">
                            <input type="checkbox" value="{{ $lead->id }}" x-model="selected"
                                   class="rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                        </td>
                        <td class="px-4 py-1.5">
                            <a href="{{ route('salesportal.leads.show', $lead) }}" class="text-sm font-medium text-gray-800 hover:text-blue-600">{{ $lead->name }}</a>
                            <div class="text-xs text-gray-400">{{ $lead->whatsapp ?? '-' }}</div>
                        </td>
                        <td class="px-4 py-1.5 text-sm text-gray-600 hidden md:table-cell">
                            @if($lead->lead_type === 'dedicated')
                            <span class="inline-flex items-center px-1.5 py-0.5 text-[10px] font-medium rounded bg-purple-100 text-purple-700 mr-1">Dedicated</span>
                            {{ $lead->service ?: '—' }}
                            @else
                            <span class="inline-flex items-center px-1.5 py-0.5 text-[10px] font-medium rounded bg-blue-100 text-blue-700 mr-1">Home</span>
                            {{ $lead->package?->name ?? '—' }}
                            @endif
                        </td>
                        <td class="px-4 py-1.5 text-sm text-gray-500 hidden lg:table-cell max-w-[200px] truncate">{{ $lead->address ?? '-' }}</td>
                        <td class="px-4 py-1.5">
                            <span class="inline-flex items-center px-2 py-0.5 text-[11px] font-medium rounded-full {{ $bg }} {{ $txt }}">{{ $lbl }}</span>
                        </td>
                        <td class="px-4 py-1.5 text-sm text-gray-500 hidden md:table-cell">{{ $lead->created_at->format('d M Y') }}</td>
                        <td class="px-4 py-1.5">
                            <div class="flex items-center justify-end gap-1">
                                <a href="{{ route('salesportal.leads.show', $lead) }}" title="Detail"
                                   class="inline-flex items-center px-2 py-1 bg-blue-50 text-blue-600 text-xs rounded-lg hover:bg-blue-100">
                                    <i class="fas fa-eye text-xs"></i>
                                </a>
                                @if($lead->isConverted())
                                <span class="text-xs text-gray-400 italic px-2">Terkonversi</span>
                                @else
                                <a href="{{ route('salesportal.leads.convert', $lead) }}"
                                   title="Jadikan Request Pemasangan"
                                   class="inline-flex items-center gap-1 px-2 py-1 bg-green-50 text-green-700 text-xs font-medium rounded-lg hover:bg-green-100">
                                    <i class="fas fa-arrow-right-to-bracket text-xs"></i><span class="hidden sm:inline">Request</span>
                                </a>
                                <a href="{{ route('salesportal.leads.edit', $lead) }}" title="Edit"
                                   class="inline-flex items-center px-2 py-1 bg-gray-50 text-gray-600 text-xs rounded-lg hover:bg-gray-100">
                                    <i class="fas fa-pen text-xs"></i>
                                </a>
                                @endif
                                <form method="POST" action="{{ route('salesportal.leads.destroy', $lead) }}"
                                      onsubmit="return confirm('Hapus lead {{ addslashes($lead->name) }}?')">
                                    @csrf @method('DELETE')
                                    <button type="submit" title="Hapus"
                                            class="inline-flex items-center px-2 py-1 bg-red-50 text-red-600 text-xs rounded-lg hover:bg-red-100">
                                        <i class="fas fa-trash text-xs"></i>
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="7" class="px-5 py-12 text-center">
                            <i class="fas fa-user-plus text-gray-300 text-4xl mb-3 block"></i>
                            <p class="text-gray-500 text-sm">Belum ada lead</p>
                            <a href="{{ route('salesportal.leads.create') }}"
                               class="mt-3 inline-flex items-center gap-1.5 px-3 py-1.5 bg-blue-600 text-white text-sm font-medium rounded-lg hover:bg-blue-700">
                                <i class="fas fa-plus text-xs"></i> Tambah Lead
                            </a>
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($leads->hasPages())
        <div class="px-5 py-4 border-t border-gray-100">{{ $leads->links() }}</div>
        @endif
    </div>
</div>

@push('scripts')
<script>
function leadPerPage(val) {
    const url = new URL(window.location);
    url.searchParams.set('per_page', val);
    url.searchParams.delete('page');
    window.location = url;
}
</script>
@endpush
@endsection
