@extends('layouts.app')
@section('title', 'Vendor ' . $vendor->name)
@section('breadcrumb')
<a href="{{ route('vendor.index') }}" class="text-gray-400 hover:text-gray-600"><i class="fas fa-screwdriver-wrench mr-1"></i> Vendor</a>
<span class="mx-1 text-gray-300">/</span>
<span class="text-gray-700">{{ $vendor->name }}</span>
@endsection

@php
    $rp = fn ($n) => 'Rp ' . number_format((float) $n, 0, ',', '.');
    $pct = rtrim(rtrim(number_format((float) $vendor->profit_share_percent, 2, ',', '.'), '0'), ',');
    $periodLabel = \Carbon\Carbon::createFromFormat('Y-m', $month)->locale('id')->isoFormat('MMMM YYYY');
@endphp

@section('content')
<div class="space-y-4">
    <div class="flex items-start justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800 flex items-center gap-2">
                {{ $vendor->name }}
                @if($vendor->is_active)
                    <span class="inline-flex items-center px-2 py-0.5 text-xs rounded-full bg-green-100 text-green-700">Aktif</span>
                @else
                    <span class="inline-flex items-center px-2 py-0.5 text-xs rounded-full bg-gray-100 text-gray-500">Nonaktif</span>
                @endif
            </h1>
            <p class="text-gray-500 text-sm mt-1">
                @if($vendor->owner_name){{ $vendor->owner_name }} · @endif
                Bagi hasil {{ $pct }}% dari invoice terbayar
            </p>
        </div>
        <div class="flex items-center gap-2 flex-wrap">
            <a href="{{ route('vendor.report.commission.detail', ['vendor' => $vendor, 'month' => $month]) }}"
               class="inline-flex items-center gap-2 px-3 py-2 border border-gray-300 text-sm rounded-xl hover:bg-gray-50"><i class="fas fa-percent text-gray-500"></i> Rincian Bagi Hasil</a>
            <a href="{{ route('vendor.edit', $vendor) }}"
               class="inline-flex items-center gap-2 px-3 py-2 bg-amber-500 text-white text-sm rounded-xl hover:bg-amber-600"><i class="fas fa-edit"></i> Edit</a>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
        {{-- Profil --}}
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-4 space-y-2 text-sm">
            <h2 class="font-semibold text-gray-700 mb-1"><i class="fas fa-id-card text-gray-400 mr-1"></i> Profil Vendor</h2>
            <div class="flex justify-between gap-3"><span class="text-gray-500">Telepon</span><span class="text-gray-800">{{ $vendor->phone ?: '—' }}</span></div>
            <div class="flex justify-between gap-3"><span class="text-gray-500">Email</span><span class="text-gray-800 break-all">{{ $vendor->email ?: '—' }}</span></div>
            <div class="flex justify-between gap-3"><span class="text-gray-500">Alamat</span><span class="text-gray-800 text-right">{{ $vendor->address ?: '—' }}</span></div>
            <div class="flex justify-between gap-3"><span class="text-gray-500">Bank</span><span class="text-gray-800">{{ $vendor->bank_name ?: '—' }}</span></div>
            <div class="flex justify-between gap-3"><span class="text-gray-500">No. Rekening</span><span class="text-gray-800 font-mono">{{ $vendor->bank_account ?: '—' }}</span></div>
            <div class="flex justify-between gap-3"><span class="text-gray-500">Atas Nama</span><span class="text-gray-800">{{ $vendor->bank_holder ?: '—' }}</span></div>
            <div class="flex justify-between gap-3"><span class="text-gray-500">Akun Portal</span><span class="text-gray-800">{{ $vendor->user?->name ?? 'Belum ditautkan' }}</span></div>
            @if($vendor->notes)<div class="pt-2 border-t border-gray-100 text-xs text-gray-500">{{ $vendor->notes }}</div>@endif
        </div>

        {{-- Ringkasan periode --}}
        <div class="lg:col-span-2 space-y-4">
            <form method="GET" class="bg-white rounded-xl border border-gray-200 shadow-sm p-3 flex items-center gap-2 flex-wrap">
                <label class="text-sm text-gray-600">Periode</label>
                <input type="month" name="month" value="{{ $month }}" onchange="this.form.submit()"
                       class="px-3 py-1.5 border border-gray-300 rounded-lg text-sm">
                <span class="text-xs text-gray-400 ml-auto">Invoice terbayar (paid_at) pada {{ $periodLabel }}</span>
            </form>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-4">
                    <p class="text-xs text-gray-500 uppercase font-semibold">Pelanggan</p>
                    <p class="text-2xl font-bold text-gray-800 mt-1">{{ number_format($vendor->customers_count, 0, ',', '.') }}</p>
                </div>
                <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-4">
                    <p class="text-xs text-gray-500 uppercase font-semibold">Total Terbayar</p>
                    <p class="text-2xl font-bold text-blue-700 mt-1">{{ $rp($totalPaid) }}</p>
                </div>
                <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-4">
                    <p class="text-xs text-gray-500 uppercase font-semibold">Bagi Hasil ({{ $pct }}%)</p>
                    <p class="text-2xl font-bold text-green-700 mt-1">{{ $rp($profitShare) }}</p>
                </div>
            </div>

            {{-- Tambah pelanggan / zona --}}
            <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-4" x-data="vendorCustomerSearch()">
                    <h3 class="text-sm font-semibold text-gray-700 mb-2"><i class="fas fa-user-plus text-gray-400 mr-1"></i> Tambah Pelanggan</h3>
                    <form method="POST" action="{{ route('vendor.customer.attach', $vendor) }}" class="space-y-2">
                        @csrf
                        <input type="hidden" name="customer_id" :value="picked ? picked.id : ''">
                        <div class="relative">
                            <input type="text" x-model="q" @input.debounce.300ms="search()" placeholder="Cari nama / ID pelanggan…"
                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm">
                            <div x-show="results.length" x-cloak @click.outside="results=[]"
                                 class="absolute z-20 mt-1 w-full bg-white border border-gray-200 rounded-lg shadow-lg max-h-60 overflow-y-auto">
                                <template x-for="r in results" :key="r.id">
                                    <button type="button" @click="pick(r)" class="w-full text-left px-3 py-2 text-sm hover:bg-blue-50">
                                        <div class="font-medium text-gray-800" x-text="r.name"></div>
                                        <div class="text-[11px] text-gray-400">
                                            <span x-text="r.sub"></span>
                                            <span x-show="r.vendor_id" class="text-amber-600"> · sudah terikat vendor</span>
                                        </div>
                                    </button>
                                </template>
                            </div>
                        </div>
                        <div x-show="picked" x-cloak class="text-xs text-gray-600">Dipilih: <strong x-text="picked ? picked.name : ''"></strong></div>
                        <button type="submit" :disabled="!picked"
                                class="w-full px-3 py-2 bg-blue-600 text-white text-sm rounded-lg hover:bg-blue-700 disabled:opacity-50">Tambahkan</button>
                    </form>
                </div>
                <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-4">
                    <h3 class="text-sm font-semibold text-gray-700 mb-2"><i class="fas fa-map-location-dot text-gray-400 mr-1"></i> Masukkan Semua Pelanggan Zona</h3>
                    <form method="POST" action="{{ route('vendor.zone.attach', $vendor) }}" class="space-y-2"
                          onsubmit="event.preventDefault(); const f=this; confirmDialog('Semua pelanggan pada zona terpilih akan dipindahkan ke vendor ini (termasuk yang terikat vendor lain). Lanjutkan?', () => f.submit(), 'Ya, Masukkan');">
                        @csrf
                        <select name="zone_id" required class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white">
                            <option value="">— Pilih Zona —</option>
                            @foreach($zones as $z)
                                <option value="{{ $z->id }}">{{ $z->name }} ({{ $z->customers_count }} pelanggan)</option>
                            @endforeach
                        </select>
                        <button type="submit" class="w-full px-3 py-2 bg-indigo-600 text-white text-sm rounded-lg hover:bg-indigo-700">Masukkan ke Vendor</button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    {{-- Pelanggan vendor --}}
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm">
        <div class="px-4 py-3 border-b border-gray-200 flex items-center justify-between">
            <h2 class="font-semibold text-gray-700">Pelanggan Vendor</h2>
            <span class="text-xs text-gray-400">{{ $customers->count() }} pelanggan</span>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 border-b border-gray-200">
                    <tr>
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase w-12">No</th>
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Pelanggan</th>
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Paket</th>
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Zona</th>
                        <th class="px-4 py-1.5 text-center text-xs font-semibold text-gray-500 uppercase">Status</th>
                        <th class="px-4 py-1.5 text-right text-xs font-semibold text-gray-500 uppercase">Terbayar {{ $periodLabel }}</th>
                        <th class="px-4 py-1.5 text-right text-xs font-semibold text-gray-500 uppercase">Bagi Hasil</th>
                        <th class="px-4 py-1.5 text-center text-xs font-semibold text-gray-500 uppercase w-24">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @forelse($customers as $i => $c)
                    @php $paid = (float) ($paidByCustomer[$c->id] ?? 0); @endphp
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-1.5 text-gray-400">{{ $i + 1 }}</td>
                        <td class="px-4 py-1.5">
                            <a href="{{ route('vendor.customer.show', $c) }}" class="font-medium text-gray-800 hover:text-blue-600">{{ $c->name }}</a>
                            <div class="text-[11px] text-gray-400 font-mono">{{ $c->customer_id }}</div>
                        </td>
                        <td class="px-4 py-1.5 text-xs text-gray-700">{{ $c->package?->name ?? '—' }}</td>
                        <td class="px-4 py-1.5 text-xs text-gray-700">{{ $c->zone?->name ?? '—' }}</td>
                        <td class="px-4 py-1.5 text-center">
                            <span class="inline-flex items-center px-2 py-0.5 text-xs rounded-full {{ $c->status === 'active' ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-500' }}">{{ ucfirst((string) $c->status) }}</span>
                        </td>
                        <td class="px-4 py-1.5 text-right font-mono">{{ $paid > 0 ? $rp($paid) : '—' }}</td>
                        <td class="px-4 py-1.5 text-right font-mono text-green-700">{{ $paid > 0 ? $rp(round($paid * (float) $vendor->profit_share_percent / 100, 2)) : '—' }}</td>
                        <td class="px-4 py-1.5 text-center">
                            <form method="POST" action="{{ route('vendor.customer.detach', [$vendor, $c]) }}"
                                  onsubmit="event.preventDefault(); const f=this; confirmDialog(@js('Lepas ' . $c->name . ' dari vendor?'), () => f.submit(), 'Ya, Lepas');">
                                @csrf @method('DELETE')
                                <button type="submit" title="Lepas dari vendor" class="px-2 py-1 text-xs rounded-lg bg-red-50 text-red-500 hover:bg-red-100"><i class="fas fa-link-slash"></i></button>
                            </form>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="8" class="text-center py-12 text-gray-400">
                        <i class="fas fa-users text-4xl mb-2 block"></i>Belum ada pelanggan pada vendor ini.
                    </td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

@push('scripts')
<script>
function vendorCustomerSearch() {
    return {
        q: '', results: [], picked: null,
        async search() {
            this.picked = null;
            if (!this.q.trim()) { this.results = []; return; }
            try {
                const r = await fetch(@js(route('vendor.search-customers')) + '?q=' + encodeURIComponent(this.q), { headers: { 'Accept': 'application/json' } });
                this.results = r.ok ? await r.json() : [];
            } catch (e) { this.results = []; }
        },
        pick(r) { this.picked = r; this.q = r.name; this.results = []; },
    };
}
</script>
@endpush
@endsection
