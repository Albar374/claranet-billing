@extends('layouts.app')
@section('title', 'Akun Induk — ' . $group->name)
@section('breadcrumb')
<a href="{{ route('customer-groups.index') }}" class="text-gray-400 hover:text-gray-600"><i class="fas fa-sitemap mr-1"></i> Akun Induk</a>
<span class="text-gray-300 mx-1">/</span>
<span class="text-gray-600">{{ $group->name }}</span>
@endsection

@section('content')
@php
    $inp = 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500';
    $rp = fn ($v) => 'Rp ' . number_format((float) $v, 0, ',', '.');
    $t = $statement['totals'];
    $statusBadge = [
        'paid' => 'bg-green-100 text-green-700', 'partial' => 'bg-yellow-100 text-yellow-700',
        'unpaid' => 'bg-red-100 text-red-700', 'overdue' => 'bg-red-100 text-red-700',
    ];
    $statusLabel = ['paid' => 'Lunas', 'partial' => 'Sebagian', 'unpaid' => 'Belum bayar', 'overdue' => 'Terlambat', 'temporarily_off' => 'Cuti'];
@endphp
<div class="space-y-5" x-data="{ edit: {{ $errors->any() ? 'true' : 'false' }} }">

    <div class="flex flex-col lg:flex-row lg:items-start lg:justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">{{ $group->name }}</h1>
            <p class="text-sm text-gray-500 mt-1">
                PIC: <b>{{ $group->pic_name ?: '-' }}</b>
                @if($group->pic_phone) · <i class="fab fa-whatsapp text-green-600"></i> {{ $group->pic_phone }} @endif
                @if($group->pic_email) · {{ $group->pic_email }} @endif
            </p>
            <p class="text-xs text-gray-400 mt-1">
                <span class="inline-flex px-2 py-0.5 rounded-full font-medium {{ $group->isConsolidated() ? 'bg-blue-100 text-blue-700' : 'bg-gray-100 text-gray-600' }}">{{ $group->modeLabel() }}</span>
                @if($group->isConsolidated() && !$group->notify_members)
                <span class="ml-1 text-orange-600"><i class="fas fa-bell-slash"></i> WA invoice anggota tidak dikirim</span>
                @endif
                @if($group->npwp) · NPWP {{ $group->npwp }} @endif
                @if($group->last_sent_at) · Tagihan gabungan terakhir dikirim {{ $group->last_sent_at->format('d/m/Y H:i') }} @endif
            </p>
        </div>
        @if($canManage)
        <div class="flex gap-2">
            <button type="button" @click="edit = !edit" class="px-3 py-2 bg-gray-100 text-gray-700 text-sm rounded-lg hover:bg-gray-200"><i class="fas fa-pen mr-1"></i> Ubah</button>
            <form method="POST" action="{{ route('customer-groups.destroy', $group) }}" onsubmit="return confirm('Hapus akun induk ini? Pelanggan & invoice tidak ikut terhapus.')">
                @csrf @method('DELETE')
                <button class="px-3 py-2 bg-red-50 text-red-600 text-sm rounded-lg hover:bg-red-100"><i class="fas fa-trash mr-1"></i> Hapus</button>
            </form>
        </div>
        @endif
    </div>

    @if($errors->any())
    <div class="px-4 py-3 bg-red-50 border border-red-200 text-red-700 text-sm rounded-xl">
        <ul class="list-disc pl-5 space-y-0.5">@foreach($errors->all() as $err)<li>{{ $err }}</li>@endforeach</ul>
    </div>
    @endif

    @if($canManage)
    <form method="POST" action="{{ route('customer-groups.update', $group) }}" x-show="edit" x-cloak class="bg-white rounded-xl border border-gray-100 shadow-sm p-5 space-y-4">
        @csrf @method('PUT')
        <h2 class="font-semibold text-gray-800"><i class="fas fa-pen text-blue-500 mr-1"></i> Ubah Akun Induk</h2>
        @include('features.customer-groups._form', ['group' => $group])
        <div class="flex justify-end gap-2">
            <button type="button" @click="edit = false" class="px-4 py-2 text-sm text-gray-600 hover:bg-gray-100 rounded-lg">Batal</button>
            <button type="submit" class="px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-lg hover:bg-blue-700"><i class="fas fa-save mr-1"></i> Simpan</button>
        </div>
    </form>
    @endif

    <div class="grid grid-cols-1 xl:grid-cols-3 gap-5">
        {{-- Anggota --}}
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5 space-y-4 xl:col-span-1"
             x-data="cgMemberSearch(@js(route('customer-groups.search-customers')))">
            <h2 class="font-semibold text-gray-800"><i class="fas fa-users text-blue-500 mr-1"></i> Layanan Anggota ({{ $members->count() }})</h2>

            @if($canManage)
            <form method="POST" action="{{ route('customer-groups.members.store', $group) }}" class="space-y-2">
                @csrf
                <div class="relative">
                    <input type="text" x-model="q" @input.debounce.350ms="search()" placeholder="Cari pelanggan (nama / ID / WA)…" class="{{ $inp }}">
                    <div x-show="results.length" x-cloak @click.away="results = []" class="absolute z-20 mt-1 w-full bg-white border border-gray-200 rounded-lg shadow-lg max-h-64 overflow-y-auto">
                        <template x-for="r in results" :key="r.id">
                            <button type="button" @click="pick(r)" :disabled="!!r.group"
                                    class="w-full text-left px-3 py-2 text-sm hover:bg-blue-50 disabled:opacity-50 disabled:cursor-not-allowed">
                                <span class="font-medium" x-text="r.name"></span>
                                <span class="text-xs text-gray-400" x-text="' · ' + r.customer_id"></span>
                                <span class="block text-xs text-gray-400" x-text="r.group ? ('Sudah anggota: ' + r.group) : r.address"></span>
                            </button>
                        </template>
                    </div>
                </div>
                <template x-for="p in picked" :key="p.id">
                    <div class="flex items-center justify-between text-sm bg-blue-50 rounded-lg px-3 py-1.5">
                        <input type="hidden" name="customer_ids[]" :value="p.id">
                        <span x-text="p.name + ' (' + p.customer_id + ')'"></span>
                        <button type="button" @click="unpick(p.id)" class="text-gray-400 hover:text-red-600"><i class="fas fa-xmark"></i></button>
                    </div>
                </template>
                <button type="submit" x-show="picked.length" x-cloak class="w-full px-3 py-2 bg-blue-600 text-white text-sm font-medium rounded-lg hover:bg-blue-700">
                    <i class="fas fa-plus mr-1"></i> Tambahkan <span x-text="picked.length"></span> pelanggan
                </button>
            </form>
            @endif

            <ul class="divide-y divide-gray-100 text-sm">
                @forelse($members as $m)
                <li class="py-2 flex items-start justify-between gap-2">
                    <div class="min-w-0">
                        <a href="{{ route('customers.show', $m) }}" class="font-medium text-gray-800 hover:text-blue-700">{{ $m->name }}</a>
                        <p class="text-xs text-gray-400 truncate">{{ $m->customer_id }} · {{ $m->package?->name ?? '-' }} · {{ $m->service_status === 'isolir' ? 'Isolir' : 'Aktif' }}</p>
                    </div>
                    @if($canManage)
                    <form method="POST" action="{{ route('customer-groups.members.destroy', [$group, $m->id]) }}" onsubmit="return confirm('Keluarkan {{ addslashes($m->name) }} dari akun induk?')">
                        @csrf @method('DELETE')
                        <button class="text-gray-400 hover:text-red-600 text-xs" title="Keluarkan"><i class="fas fa-user-minus"></i></button>
                    </form>
                    @endif
                </li>
                @empty
                <li class="py-6 text-center text-gray-400">Belum ada pelanggan anggota.</li>
                @endforelse
            </ul>
        </div>

        {{-- Tagihan gabungan --}}
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5 space-y-4 xl:col-span-2">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <h2 class="font-semibold text-gray-800"><i class="fas fa-file-invoice-dollar text-blue-500 mr-1"></i> Tagihan Gabungan — {{ $statement['period_label'] }}</h2>
                <form method="GET" class="flex gap-2">
                    <input type="month" name="period" value="{{ $period }}" class="{{ $inp }} w-44">
                    <button class="px-3 py-2 bg-gray-100 text-gray-700 text-sm rounded-lg hover:bg-gray-200">Tampilkan</button>
                </form>
            </div>

            <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
                <div class="rounded-lg bg-gray-50 px-3 py-2"><p class="text-xs text-gray-500">Invoice</p><p class="font-bold text-gray-800">{{ $t['invoices'] }} <span class="text-xs font-normal text-gray-400">/ {{ $t['members'] }} layanan</span></p></div>
                <div class="rounded-lg bg-gray-50 px-3 py-2"><p class="text-xs text-gray-500">Total tagihan</p><p class="font-bold text-gray-800 nominal">{{ $rp($t['total']) }}</p></div>
                <div class="rounded-lg bg-green-50 px-3 py-2"><p class="text-xs text-green-700">Sudah dibayar ({{ $t['paid_count'] }})</p><p class="font-bold text-green-700 nominal">{{ $rp($t['paid']) }}</p></div>
                <div class="rounded-lg bg-red-50 px-3 py-2"><p class="text-xs text-red-700">Belum dibayar ({{ $t['unpaid_count'] }})</p><p class="font-bold text-red-700 nominal">{{ $rp($t['remaining']) }}</p></div>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 text-gray-500 text-xs uppercase">
                        <tr>
                            <th class="text-left px-3 py-2">Layanan</th>
                            <th class="text-left px-3 py-2">Invoice</th>
                            <th class="text-right px-3 py-2">Total</th>
                            <th class="text-right px-3 py-2">Sisa</th>
                            <th class="text-left px-3 py-2">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse($statement['rows'] as $r)
                        <tr>
                            <td class="px-3 py-2">
                                <p class="font-medium text-gray-800">{{ $r['customer']->name }}</p>
                                <p class="text-xs text-gray-400">{{ $r['customer']->customer_id }}</p>
                            </td>
                            @if($r['invoice'])
                            <td class="px-3 py-2">
                                <a href="{{ route('invoices.show', $r['invoice']) }}" class="text-blue-700 hover:underline font-mono text-xs">{{ $r['invoice']->invoice_number }}</a>
                                <p class="text-xs text-gray-400">{{ $r['invoice']->periodLabel() }} · JT {{ $r['invoice']->due_date?->format('d/m/Y') }}</p>
                            </td>
                            <td class="px-3 py-2 text-right font-mono nominal">{{ $rp($r['total']) }}</td>
                            <td class="px-3 py-2 text-right font-mono nominal">{{ $rp($r['remaining']) }}</td>
                            <td class="px-3 py-2">
                                <span class="inline-flex px-2 py-0.5 rounded-full text-xs font-medium {{ $statusBadge[$r['invoice']->status] ?? 'bg-gray-100 text-gray-600' }}">{{ $statusLabel[$r['invoice']->status] ?? $r['invoice']->status }}</span>
                            </td>
                            @else
                            <td class="px-3 py-2 text-xs text-gray-400 italic" colspan="4">Belum ada invoice periode ini</td>
                            @endif
                        </tr>
                        @empty
                        <tr><td colspan="5" class="px-3 py-8 text-center text-gray-400">Belum ada anggota.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="flex flex-wrap gap-2 pt-2 border-t border-gray-100">
                <a href="{{ route('customer-groups.print', [$group, 'period' => $period]) }}" target="_blank" class="inline-flex items-center gap-1 px-3 py-2 bg-gray-100 text-gray-700 text-sm rounded-lg hover:bg-gray-200">
                    <i class="fas fa-print"></i> Cetak tagihan gabungan
                </a>
                @unless(auth()->user()?->hidesNominal())
                <a href="{{ route('customer-groups.export-statement', [$group, 'period' => $period]) }}" class="inline-flex items-center gap-1 px-3 py-2 bg-green-600 text-white text-sm rounded-lg hover:bg-green-700">
                    <i class="fas fa-file-excel"></i> Ekspor Excel
                </a>
                @endunless
                @if($canManage)
                <form method="POST" action="{{ route('customer-groups.send', $group) }}" onsubmit="return confirm('Kirim tagihan gabungan {{ $statement['period_label'] }} ke WA PIC?')">
                    @csrf
                    <input type="hidden" name="period" value="{{ $period }}">
                    <button class="inline-flex items-center gap-1 px-3 py-2 bg-green-600 text-white text-sm rounded-lg hover:bg-green-700 disabled:opacity-50" @disabled(!$group->pic_phone || $t['invoices'] === 0)>
                        <i class="fab fa-whatsapp"></i> Kirim tagihan gabungan
                    </button>
                </form>
                @endif
            </div>
            @if(!$group->pic_phone)
            <p class="text-xs text-yellow-700"><i class="fas fa-triangle-exclamation mr-1"></i> Nomor WhatsApp PIC belum diisi — tagihan gabungan tidak bisa dikirim.</p>
            @endif

            @if($canManage && $t['remaining'] > 0)
            <form method="POST" action="{{ route('customer-groups.pay', $group) }}" class="rounded-xl border border-blue-100 bg-blue-50/50 p-4 space-y-3"
                  onsubmit="return confirm('Catat pembayaran gabungan {{ $rp($t['remaining']) }} untuk {{ $t['unpaid_count'] }} invoice?')">
                @csrf
                <input type="hidden" name="period" value="{{ $period }}">
                <h3 class="text-sm font-semibold text-gray-800"><i class="fas fa-money-bill-wave text-blue-500 mr-1"></i> Catat pembayaran gabungan — <span class="nominal">{{ $rp($t['remaining']) }}</span></h3>
                <p class="text-xs text-gray-500">Semua invoice anggota periode ini yang belum lunas dibayar sisanya lewat jalur pembayaran invoice biasa (status lunas, poin, buka isolir, konfirmasi WA tetap berjalan). Gagal satu, batal semua.</p>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <select name="method" class="{{ $inp }} bg-white">
                        <option value="transfer">Transfer</option>
                        <option value="cash">Tunai</option>
                    </select>
                    <input type="datetime-local" name="paid_at" class="{{ $inp }}" title="Tanggal bayar (kosong = sekarang)">
                    <input type="text" name="notes" maxlength="255" placeholder="Catatan (mis. ref transfer)" class="{{ $inp }}">
                </div>
                <div class="flex justify-end">
                    <button class="px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-lg hover:bg-blue-700"><i class="fas fa-check mr-1"></i> Catat pembayaran</button>
                </div>
            </form>
            @endif
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
function cgMemberSearch(url) {
    return {
        q: '', results: [], picked: [],
        async search() {
            if (this.q.trim().length < 2) { this.results = []; return; }
            try {
                const res = await fetch(url + '?q=' + encodeURIComponent(this.q.trim()), { headers: { 'Accept': 'application/json' } });
                const j = await res.json();
                this.results = (j.data || []).filter(r => !this.picked.some(p => p.id === r.id));
            } catch (e) { this.results = []; }
        },
        pick(r) { if (r.group) return; this.picked.push(r); this.results = []; this.q = ''; },
        unpick(id) { this.picked = this.picked.filter(p => p.id !== id); },
    };
}
</script>
@endpush
