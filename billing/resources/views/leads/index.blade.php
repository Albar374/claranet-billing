@extends('layouts.app')
@section('title', 'Lead Management')
@section('breadcrumb')
<span class="text-gray-400"><i class="fas fa-user-tag mr-1"></i> Lead Management</span>
@endsection

@section('content')
<div class="space-y-4">
    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-xl font-bold text-gray-800">Lead Management</h1>
            <p class="text-sm text-gray-500">Data calon pelanggan dari semua sales yang belum jadi request pemasangan.</p>
        </div>
        <a href="{{ route('leads.create') }}"
           class="inline-flex items-center gap-1.5 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700">
            <i class="fas fa-plus"></i> Tambah Lead
        </a>
    </div>

    @if(session('success'))
    <div class="bg-green-50 border border-green-200 text-green-700 text-sm px-4 py-3 rounded-xl flex items-center gap-2">
        <i class="fas fa-circle-check"></i> {{ session('success') }}
    </div>
    @endif

    {{-- Filter --}}
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm px-4 py-3">
        <form method="GET" action="{{ route('leads.index') }}" class="flex items-center gap-2 flex-wrap">
            <input type="text" name="q" value="{{ request('q') }}" placeholder="Cari nama, WA, NIK, alamat..." autocomplete="off"
                   class="flex-1 min-w-[180px] px-3 py-1.5 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            <select name="sales_id" class="shrink-0 px-3 py-1.5 border border-gray-300 rounded-lg text-sm bg-white focus:outline-none focus:ring-2 focus:ring-blue-500">
                <option value="">Semua Sales</option>
                @foreach($salesUsers as $s)
                <option value="{{ $s->id }}" {{ (string) request('sales_id') === (string) $s->id ? 'selected' : '' }}>{{ $s->name }}</option>
                @endforeach
            </select>
            <select name="status" class="shrink-0 px-3 py-1.5 border border-gray-300 rounded-lg text-sm bg-white focus:outline-none focus:ring-2 focus:ring-blue-500">
                <option value="">Belum jadi Request</option>
                @foreach(['baru' => 'Baru', 'dihubungi' => 'Dihubungi', 'tertarik' => 'Tertarik', 'batal' => 'Batal', 'konversi' => 'Sudah Konversi', 'all' => 'Semua'] as $val => $lbl)
                <option value="{{ $val }}" {{ request('status') === $val ? 'selected' : '' }}>{{ $lbl }}</option>
                @endforeach
            </select>
            <button type="submit" class="shrink-0 inline-flex items-center gap-1.5 px-3 py-1.5 bg-gray-800 text-white text-sm font-medium rounded-lg hover:bg-gray-700">
                <i class="fas fa-search text-xs"></i> Filter
            </button>
            @if(request('q') || request('status') || request('sales_id'))
            <a href="{{ route('leads.index') }}" class="shrink-0 inline-flex items-center gap-1.5 px-3 py-1.5 bg-gray-100 text-gray-600 text-sm font-medium rounded-lg hover:bg-gray-200">
                <i class="fas fa-times text-xs"></i> Reset
            </a>
            @endif
        </form>
    </div>

    {{-- Table --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <div class="px-5 py-3 border-b border-gray-100">
            <p class="text-sm text-gray-500">
                @if($leads->total())
                Menampilkan <span class="font-semibold text-gray-800">{{ $leads->firstItem() }}–{{ $leads->lastItem() }}</span>
                dari <span class="font-semibold text-gray-800">{{ $leads->total() }}</span> lead
                @else <span class="font-semibold text-gray-800">0</span> lead ditemukan @endif
            </p>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead>
                    <tr class="border-b border-gray-200 bg-gray-50">
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Nama</th>
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">WhatsApp</th>
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase hidden md:table-cell">Sales</th>
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase hidden md:table-cell">Layanan / Paket</th>
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase hidden lg:table-cell">Alamat</th>
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Status</th>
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
                            <a href="{{ route('leads.show', $lead) }}" class="text-sm font-medium text-gray-800 hover:text-blue-600">{{ $lead->name }}</a>
                        </td>
                        <td class="px-4 py-1.5 text-sm text-gray-600 whitespace-nowrap">
                            @if($lead->whatsapp)
                            <a href="https://wa.me/{{ $lead->whatsapp }}" target="_blank" rel="noopener" class="inline-flex items-center gap-1 text-green-600 hover:underline">
                                <i class="fab fa-whatsapp"></i> {{ $lead->whatsapp }}
                            </a>
                            @else — @endif
                        </td>
                        <td class="px-4 py-1.5 text-sm text-gray-600 hidden md:table-cell">{{ $lead->sales_display ?? '—' }}</td>
                        <td class="px-4 py-1.5 text-sm text-gray-600 hidden md:table-cell">
                            @if($lead->lead_type === 'dedicated')
                            <span class="inline-flex items-center px-1.5 py-0.5 text-[10px] font-medium rounded bg-purple-100 text-purple-700 mr-1">Dedicated</span>{{ $lead->service ?: '—' }}
                            @else
                            <span class="inline-flex items-center px-1.5 py-0.5 text-[10px] font-medium rounded bg-blue-100 text-blue-700 mr-1">Home</span>{{ $lead->package?->name ?? '—' }}
                            @endif
                        </td>
                        <td class="px-4 py-1.5 text-sm text-gray-500 hidden lg:table-cell max-w-[200px] truncate">{{ $lead->address ?? '-' }}</td>
                        <td class="px-4 py-1.5"><span class="inline-flex items-center px-2 py-0.5 text-[11px] font-medium rounded-full {{ $bg }} {{ $txt }}">{{ $lbl }}</span></td>
                        <td class="px-4 py-1.5 text-right">
                            <div class="inline-block relative"
                                 x-data="{ open:false, x:0, y:0,
                                           toggle(){ const r=$refs.btn.getBoundingClientRect(); this.x=r.right; this.y=r.bottom+4; this.open=!this.open; } }"
                                 @click.outside="open=false" @keydown.escape.window="open=false" @scroll.window="open=false">
                                <button type="button" x-ref="btn" @click="toggle()" title="Aksi"
                                        class="w-8 h-8 inline-flex items-center justify-center rounded-lg text-gray-500 hover:bg-gray-100">
                                    <i class="fas fa-ellipsis-v text-sm"></i>
                                </button>
                                <template x-teleport="body">
                                    <div x-show="open" x-cloak
                                         :style="`position:fixed; top:${y}px; left:${x}px; transform:translateX(-100%); z-index:9999`"
                                         x-transition:enter="transition ease-out duration-100" x-transition:enter-start="opacity-0 -translate-y-1" x-transition:enter-end="opacity-100"
                                         class="w-44 bg-white border border-gray-200 rounded-xl shadow-lg py-1 text-sm">
                                        <a href="{{ route('leads.show', $lead) }}" class="flex items-center gap-2 px-3 py-2 text-gray-700 hover:bg-gray-50"><i class="fas fa-eye w-4 text-gray-400"></i> Detail</a>
                                        @unless($lead->isConverted())
                                        <a href="{{ route('leads.edit', $lead) }}" class="flex items-center gap-2 px-3 py-2 text-gray-700 hover:bg-gray-50"><i class="fas fa-pen w-4 text-gray-400"></i> Edit</a>
                                        @endunless
                                        <form method="POST" action="{{ route('leads.destroy', $lead) }}" onsubmit="return confirm('Hapus lead {{ addslashes($lead->name) }}?')">
                                            @csrf @method('DELETE')
                                            <button type="submit" class="w-full flex items-center gap-2 px-3 py-2 text-red-600 hover:bg-red-50 text-left"><i class="fas fa-trash w-4"></i> Hapus</button>
                                        </form>
                                    </div>
                                </template>
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="7" class="px-5 py-12 text-center">
                        <i class="fas fa-user-tag text-gray-300 text-4xl mb-3 block"></i>
                        <p class="text-gray-500 text-sm">Belum ada lead</p>
                    </td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($leads->hasPages())<div class="px-5 py-4 border-t border-gray-100">{{ $leads->links() }}</div>@endif
    </div>
</div>
@endsection
