@extends('layouts.app')
@section('title', 'Saldo Pelanggan')
@section('breadcrumb')
<span class="text-gray-400"><i class="fas fa-wallet mr-1"></i> Saldo Pelanggan</span>
@endsection

@section('content')
<div class="space-y-5">

    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Saldo / Deposit Pelanggan</h1>
            <p class="text-gray-500 text-sm mt-1">Dompet prabayar pelanggan: top up, auto-bayar tagihan, mutasi</p>
        </div>
        {{-- Cari pelanggan utk top up (termasuk yang belum punya dompet) --}}
        <div class="relative w-full sm:w-80" x-data="{ q: '', items: [], open: false,
                async find() { if (this.q.length < 2) { this.items = []; return; }
                    const r = await fetch('{{ route('saldo.search') }}?q=' + encodeURIComponent(this.q), { headers: { 'Accept': 'application/json' } });
                    this.items = await r.json(); this.open = true; } }">
            <input type="text" x-model="q" @input.debounce.300ms="find()" @focus="open = true" @click.outside="open = false"
                   placeholder="Top up pelanggan: cari nama / ID / WA..."
                   class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            <div x-show="open && items.length" x-cloak class="absolute z-30 mt-1 w-full bg-white border border-gray-200 rounded-xl shadow-lg max-h-72 overflow-y-auto">
                <template x-for="it in items" :key="it.id">
                    <a :href="it.url" class="block px-4 py-2 text-sm text-gray-700 hover:bg-blue-50" x-text="it.label"></a>
                </template>
            </div>
        </div>
    </div>

    @include('features.wallet.admin._tabs')

    <div class="grid grid-cols-2 lg:grid-cols-5 gap-3">
        @foreach([
            ['Total Saldo Tersimpan', 'Rp ' . number_format($summary['total_balance'], 0, ',', '.'), 'text-blue-600'],
            ['Pelanggan Bersaldo', number_format($summary['holders']), 'text-gray-800'],
            ['Auto-bayar Aktif', number_format($summary['autopay']), 'text-purple-600'],
            ['Top Up Bulan Ini', 'Rp ' . number_format($summary['topup_month'], 0, ',', '.'), 'text-green-600'],
            ['Bayar Tagihan Bulan Ini', 'Rp ' . number_format($summary['paid_month'], 0, ',', '.'), 'text-orange-600'],
        ] as [$label, $val, $cls])
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm px-4 py-3">
            <p class="text-xs text-gray-500">{{ $label }}</p>
            <p class="text-lg font-bold {{ $cls }}">{{ $val }}</p>
        </div>
        @endforeach
    </div>

    {{-- Bayar Otomatis (auto-debit saldo) --}}
    @if(!empty($autopay))
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm">
        <div class="px-5 py-3 border-b border-gray-100 flex items-center justify-between flex-wrap gap-2">
            <h3 class="text-sm font-semibold text-gray-700"><i class="fas fa-rotate text-purple-500 mr-1"></i> Bayar Otomatis</h3>
            <div class="flex items-center gap-3">
                @unless(auth()->user()?->hidesNominal())
                <a href="{{ route('saldo.export-autopay') }}" class="text-xs text-green-700 hover:underline" title="Semua pelanggan auto-bayar: saldo vs tagihan belum lunas"><i class="fas fa-file-excel mr-1"></i>Ekspor Excel</a>
                @endunless
                <a href="{{ route('saldo.laporan') }}#pengaturan" class="text-xs text-blue-600 hover:underline"><i class="fas fa-gear mr-1"></i>Pengaturan pengingat</a>
            </div>
        </div>
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 p-5">
            <div class="rounded-xl bg-purple-50 px-4 py-3">
                <p class="text-xs text-gray-500">Pelanggan auto-bayar aktif</p>
                <p class="text-lg font-bold text-purple-700">{{ number_format($autopay['active']) }}</p>
            </div>
            <div class="rounded-xl bg-green-50 px-4 py-3">
                <p class="text-xs text-gray-500">Terbayar otomatis bulan ini</p>
                <p class="text-lg font-bold text-green-700">{{ number_format($autopay['paid_count']) }} tagihan</p>
                <p class="text-xs text-gray-500">Rp {{ number_format($autopay['paid_amount'], 0, ',', '.') }}</p>
            </div>
            <div class="rounded-xl bg-red-50 px-4 py-3">
                <p class="text-xs text-gray-500">Gagal (saldo kurang, lewat jatuh tempo)</p>
                <p class="text-lg font-bold text-red-600">{{ number_format($autopay['failed_count']) }} tagihan</p>
                <p class="text-xs text-gray-500">Rp {{ number_format($autopay['failed_amount'], 0, ',', '.') }}</p>
            </div>
            <div class="rounded-xl bg-orange-50 px-4 py-3">
                <p class="text-xs text-gray-500">Pelanggan saldo kurang</p>
                <p class="text-lg font-bold text-orange-600">{{ number_format($autopay['low_count']) }}</p>
                <p class="text-xs text-gray-500">Saldo &lt; total tagihan belum lunas</p>
            </div>
        </div>
        @if(!empty($autopay['low']))
        <div class="overflow-x-auto border-t border-gray-100">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                    <tr>
                        <th class="px-5 py-2 text-left">Pelanggan saldo kurang</th>
                        <th class="px-5 py-2 text-left">Jatuh tempo</th>
                        <th class="px-5 py-2 text-right">Tagihan</th>
                        <th class="px-5 py-2 text-right">Saldo</th>
                        <th class="px-5 py-2 text-right">Kurang</th>
                        <th class="px-5 py-2"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach($autopay['low'] as $row)
                    <tr class="hover:bg-gray-50">
                        <td class="px-5 py-2">
                            <p class="font-medium text-gray-800">{{ $row['name'] }}</p>
                            <p class="text-xs text-gray-400">{{ $row['code'] }}</p>
                        </td>
                        <td class="px-5 py-2 text-gray-600">{{ $row['next_due'] ?? '-' }}</td>
                        <td class="px-5 py-2 text-right text-gray-700">Rp {{ number_format($row['due_total'], 0, ',', '.') }}</td>
                        <td class="px-5 py-2 text-right text-gray-700">Rp {{ number_format($row['balance'], 0, ',', '.') }}</td>
                        <td class="px-5 py-2 text-right font-bold text-red-600">Rp {{ number_format($row['shortfall'], 0, ',', '.') }}</td>
                        <td class="px-5 py-2 text-right">
                            <a href="{{ route('saldo.show', $row['customer_id']) }}" class="inline-flex items-center gap-1 px-3 py-1.5 bg-blue-50 text-blue-600 text-xs font-medium rounded-lg hover:bg-blue-100">
                                <i class="fas fa-eye"></i> Detail
                            </a>
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @else
        <p class="px-5 pb-4 text-xs text-gray-400">Semua pelanggan auto-bayar punya saldo cukup untuk tagihan belum lunas.</p>
        @endif
    </div>
    @endif

    <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5">
        <form method="GET" class="flex flex-wrap gap-3">
            <div class="flex-1 min-w-[200px]">
                <input type="text" name="search" value="{{ request('search') }}" placeholder="Cari nama / ID pelanggan / WA..."
                       class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>
            <select name="filter" class="w-full sm:w-auto px-4 py-2.5 border border-gray-300 rounded-xl text-sm bg-white focus:outline-none focus:ring-2 focus:ring-blue-500">
                <option value="">Semua dompet</option>
                <option value="positive" @selected(request('filter') === 'positive')>Saldo &gt; 0</option>
                <option value="autopay" @selected(request('filter') === 'autopay')>Auto-bayar aktif</option>
            </select>
            <button type="submit" class="inline-flex items-center gap-2 px-4 py-2.5 bg-gray-800 text-white text-sm font-medium rounded-xl hover:bg-gray-700">
                <i class="fas fa-search"></i> Filter
            </button>
            @unless(auth()->user()?->hidesNominal())
            <a href="{{ route('saldo.export', array_filter(['search' => request('search'), 'filter' => request('filter')], fn ($v) => $v !== null && $v !== '')) }}"
               class="inline-flex items-center gap-2 px-4 py-2.5 bg-green-600 text-white text-sm font-medium rounded-xl hover:bg-green-700" title="Ekspor daftar dompet sesuai filter">
                <i class="fas fa-file-excel"></i> Ekspor Excel
            </a>
            @endunless
            @if(($canManage ?? false) && \Illuminate\Support\Facades\Route::has('settings.import'))
            <a href="{{ route('settings.import') }}#form-imp-saldo-pelanggan"
               class="inline-flex items-center gap-2 px-4 py-2.5 bg-white border border-gray-300 text-gray-700 text-sm font-medium rounded-xl hover:bg-gray-50" title="Saldo awal / penyesuaian massal dari Excel (Pengaturan › Import Data)">
                <i class="fas fa-file-import"></i> Impor
            </a>
            @endif
        </form>
    </div>

    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <div class="px-5 py-3 border-b border-gray-100 text-sm text-gray-500">{{ $wallets->total() }} dompet</div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                    <tr>
                        <th class="px-5 py-3 text-left">Pelanggan</th>
                        <th class="px-5 py-3 text-left">WhatsApp</th>
                        <th class="px-5 py-3 text-right">Saldo</th>
                        <th class="px-5 py-3 text-center">Auto-bayar</th>
                        <th class="px-5 py-3 text-left">Update</th>
                        <th class="px-5 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($wallets as $w)
                    <tr class="hover:bg-gray-50">
                        <td class="px-5 py-3">
                            <p class="font-medium text-gray-800">{{ $w->customer_name }}</p>
                            <p class="text-xs text-gray-400">{{ $w->customer_code }}</p>
                        </td>
                        <td class="px-5 py-3 text-gray-600">{{ $w->customer_wa }}</td>
                        <td class="px-5 py-3 text-right font-bold {{ (float) $w->balance > 0 ? 'text-green-600' : 'text-gray-400' }}">Rp {{ number_format((float) $w->balance, 0, ',', '.') }}</td>
                        <td class="px-5 py-3 text-center">
                            @if($w->auto_pay)
                            <span class="inline-flex px-2 py-0.5 rounded-full text-xs font-medium bg-purple-100 text-purple-700">Aktif</span>
                            @else
                            <span class="inline-flex px-2 py-0.5 rounded-full text-xs font-medium bg-gray-100 text-gray-500">Tidak</span>
                            @endif
                        </td>
                        <td class="px-5 py-3 text-xs text-gray-500">{{ $w->updated_at?->format('d/m/Y H:i') }}</td>
                        <td class="px-5 py-3 text-right">
                            <a href="{{ route('saldo.show', $w->customer_id) }}" class="inline-flex items-center gap-1 px-3 py-1.5 bg-blue-50 text-blue-600 text-xs font-medium rounded-lg hover:bg-blue-100">
                                <i class="fas fa-eye"></i> Detail
                            </a>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="6" class="px-5 py-10 text-center text-gray-400">Belum ada dompet saldo. Cari pelanggan di kanan atas untuk top up.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($wallets->hasPages())
        <div class="px-5 py-3 border-t border-gray-100">{{ $wallets->links() }}</div>
        @endif
    </div>
</div>
@endsection
