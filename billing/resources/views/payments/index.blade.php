@extends('layouts.app')
@section('title', 'Pembayaran')
@section('breadcrumb')
<span class="text-gray-400"><i class="fas fa-money-bill-wave mr-1"></i> Pembayaran</span>
@endsection

@section('content')
<div class="space-y-5">

    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Riwayat Pembayaran</h1>
            <p class="text-gray-500 text-sm mt-1">Semua transaksi pembayaran tercatat di sini</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm px-5 py-3">
            <p class="text-xs text-gray-500">Total Bulan Ini{{ ($totalScope ?? 'all') === 'isp' ? ' (Pelanggan ISP)' : '' }}</p>
            @if(($totalScope ?? 'all') === 'hidden')
            <p class="text-xl">@include('kemitraan._hidden-revenue')</p>
            @else
            <p class="text-xl font-bold text-green-600">Rp {{ number_format($totalMonth, 0, ',', '.') }}</p>
            @endif
        </div>
    </div>

    @if(session('success'))
    <div class="px-4 py-2.5 bg-green-50 border border-green-200 text-green-700 text-sm rounded-xl">{{ session('success') }}</div>
    @endif

    <!-- Filter -->
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5">
        <form method="GET" class="flex flex-wrap gap-3">
            <input type="hidden" name="per_page" value="{{ request('per_page', 10) }}">
            @if(in_array(request('owner'), ['isp', 'reseller'], true))
            <input type="hidden" name="owner" value="{{ request('owner') }}">
            @endif
            <div class="flex-1 min-w-[200px]">
                <input type="text" name="search" value="{{ request('search') }}" placeholder="Cari nomor atau nama pelanggan..."
                       class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>
            <select name="method" class="w-full sm:w-auto px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                <option value="">Semua Metode</option>
                @foreach(['cash'=>'Cash','transfer'=>'Transfer','midtrans'=>'Midtrans','xendit'=>'Xendit','doku'=>'DOKU'] as $val=>$label)
                <option value="{{ $val }}" {{ request('method')===$val ? 'selected' : '' }}>{{ $label }}</option>
                @endforeach
            </select>
            <input type="month" name="month" value="{{ request('month', now()->format('Y-m')) }}"
                   class="w-full sm:w-auto px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            <select name="titip" class="w-full sm:w-auto px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                <option value="">Semua Pembayaran</option>
                <option value="1" {{ request('titip')==='1' ? 'selected' : '' }}>Titip Bayar</option>
                <option value="0" {{ request('titip')==='0' ? 'selected' : '' }}>Bukan Titip</option>
            </select>
            <button type="submit" class="inline-flex items-center gap-2 px-4 py-2.5 bg-gray-800 text-white text-sm font-medium rounded-xl hover:bg-gray-700">
                <i class="fas fa-search"></i> Filter
            </button>
            @if(request()->anyFilled(['search','method','month','titip','owner']))
            <a href="{{ route('payments.index') }}" class="inline-flex items-center gap-2 px-4 py-2.5 bg-gray-100 text-gray-600 text-sm font-medium rounded-xl hover:bg-gray-200">
                <i class="fas fa-times"></i> Reset
            </a>
            @endif
        </form>
    </div>

    <!-- Table -->
    <div class="bg-white rounded-xl shadow-sm border border-gray-100" x-data>
        <div class="flex items-center justify-between px-5 py-3 border-b border-gray-100 gap-3 flex-wrap">
            <div class="flex items-center gap-3">
                <p class="text-sm text-gray-500">{{ $payments->total() }} data pembayaran</p>
            </div>
            <div class="flex items-center gap-2">
                <span class="text-sm text-gray-500">Tampilkan:</span>
                <select onchange="changePerPage(this.value)" class="px-3 py-1.5 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                    @foreach([10, 25, 50, 100] as $n)
                    <option value="{{ $n }}" {{ request('per_page', 10) == $n ? 'selected' : '' }}>{{ $n }}</option>
                    @endforeach
                </select>
            </div>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead>
                    <tr class="border-b border-gray-100 bg-gray-50">
                        <th class="px-3 py-2 w-10 hidden sm:table-cell text-left text-xs font-semibold text-gray-500 uppercase">No</th>
                        <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 uppercase hidden md:table-cell">No. Bayar</th>
                        <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Pelanggan</th>
                        <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 uppercase hidden sm:table-cell">Invoice</th>
                        <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 uppercase hidden lg:table-cell">Periode Invoice</th>
                        <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 uppercase hidden lg:table-cell">Tgl Invoice</th>
                        <th x-show="$store.display.showTax" x-cloak class="px-3 py-2 text-left text-xs font-semibold text-gray-500 uppercase whitespace-nowrap">Harga Paket</th>
                        <th x-show="$store.display.showTax" x-cloak class="px-3 py-2 text-left text-xs font-semibold text-gray-500 uppercase whitespace-nowrap">PPN 11%</th>
                        <th x-show="$store.display.showTax" x-cloak class="px-3 py-2 text-left text-xs font-semibold text-gray-500 uppercase whitespace-nowrap">Biaya Admin</th>
                        <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Jumlah</th>
                        <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 uppercase hidden md:table-cell">Metode</th>
                        <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 uppercase hidden md:table-cell">Tgl Bayar</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                    @forelse($payments as $i => $pay)
                    <tr class="hover:bg-gray-50 transition-colors">
                        <td class="px-3 py-1.5 text-sm text-gray-400 hidden sm:table-cell">{{ $payments->firstItem() + $i }}</td>
                        <td class="px-3 py-1.5 text-sm font-mono text-gray-700 hidden md:table-cell">{{ $pay->payment_number }}</td>
                        <td class="px-3 py-1.5">
                            <div class="text-sm font-medium text-gray-800 leading-tight flex items-center gap-1.5">
                                {{ $pay->customer->name }}
                                @if($pay->is_titip)
                                <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded-full text-[10px] font-semibold bg-amber-100 text-amber-700"
                                      @if($pay->titip_by) title="Dititipkan oleh: {{ $pay->titip_by }}" @endif>
                                    <i class="fas fa-hand-holding-dollar text-[9px]"></i> Titip
                                </span>
                                @endif
                            </div>
                            <div class="text-xs text-gray-400">{{ $pay->customer->customer_id }}</div>
                        </td>
                        <td class="px-3 py-1.5 hidden sm:table-cell">
                            @if($pay->invoice)
                            <a href="{{ $pay->invoice->is_manual ? route('invoices.manual.show', $pay->invoice) : route('invoices.show', $pay->invoice) }}" class="text-sm text-blue-600 hover:underline font-mono">{{ $pay->invoice->invoice_number }}</a>
                            @else <span class="text-gray-400 text-sm">-</span> @endif
                        </td>
                        <td class="px-3 py-1.5 text-sm text-gray-600 hidden lg:table-cell">
                            {{ $pay->invoice ? $pay->invoice->periodLabel() : '-' }}
                        </td>
                        <td class="px-3 py-1.5 text-sm text-gray-500 hidden lg:table-cell">
                            {{ $pay->invoice?->invoice_date ? \Carbon\Carbon::parse($pay->invoice->invoice_date)->format('d M Y') : '-' }}
                        </td>
                        @php $pHargaPaket = ($pay->invoice?->subtotal ?? 0) / 111 * 100; @endphp
                        <td x-show="$store.display.showTax" x-cloak class="px-3 py-1.5 text-sm font-mono text-gray-600 whitespace-nowrap">{{ $pHargaPaket > 0 ? 'Rp '.number_format($pHargaPaket, 0, ',', '.') : '—' }}</td>
                        <td x-show="$store.display.showTax" x-cloak class="px-3 py-1.5 text-sm font-mono text-orange-600 whitespace-nowrap">{{ $pHargaPaket > 0 ? 'Rp '.number_format($pHargaPaket * 0.11, 0, ',', '.') : '—' }}</td>
                        <td x-show="$store.display.showTax" x-cloak class="px-3 py-1.5 text-sm font-mono text-blue-600 whitespace-nowrap">{{ ($pay->invoice?->admin_fee ?? 0) > 0 ? 'Rp '.number_format($pay->invoice->admin_fee, 0, ',', '.') : '—' }}</td>
                        <td class="px-3 py-1.5 text-sm font-bold text-green-600 font-mono">Rp {{ number_format($pay->amount, 0, ',', '.') }}</td>
                        <td class="px-3 py-1.5 hidden md:table-cell">
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium {{ $pay->method === 'cash' ? 'bg-green-100 text-green-800' : 'bg-blue-100 text-blue-800' }}">
                                {{ ucfirst($pay->method) }}
                            </span>
                        </td>
                        <td class="px-3 py-1.5 text-sm text-gray-500 hidden md:table-cell">{{ \Carbon\Carbon::parse($pay->paid_at)->format('d M Y, H:i') }}</td>
                    </tr>
                    @empty
                    <tr>
                        <td :colspan="$store.display.showTax ? 12 : 9" class="px-5 py-12 text-center">
                            <i class="fas fa-money-bill text-gray-300 text-4xl mb-3 block"></i>
                            <p class="text-gray-500 text-sm">Tidak ada data pembayaran</p>
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($payments->hasPages())
        <div class="px-5 py-4 border-t border-gray-100">{{ $payments->links() }}</div>
        @endif
    </div>

</div>

@push('scripts')
<script>
function changePerPage(val) {
    const url = new URL(window.location);
    url.searchParams.set('per_page', val);
    url.searchParams.set('page', 1);
    window.location = url;
}
</script>
@endpush
@endsection
