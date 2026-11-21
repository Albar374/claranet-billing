@php
    $vtabs = [
        ['vouchers.index',          'vouchers.index|vouchers.batches.*', 'fa-ticket',        'Ringkasan & Batch'],
        ['vouchers.codes',          'vouchers.codes',                    'fa-barcode',       'Kode Voucher'],
        ['vouchers.profiles.index', 'vouchers.profiles.*',               'fa-sliders',       'Profil Voucher'],
        ['vouchers.sales.index',    'vouchers.sales.*',                  'fa-cash-register', 'Penjualan'],
        ['vouchers.report',         'vouchers.report',                   'fa-chart-line',    'Laporan'],
    ];
@endphp
<div class="flex gap-1 overflow-x-auto border-b border-gray-200 -mb-px">
    @foreach ($vtabs as [$rt, $match, $icon, $label])
        @php $on = collect(explode('|', $match))->contains(fn ($m) => request()->routeIs($m)); @endphp
        <a href="{{ route($rt) }}"
           class="whitespace-nowrap px-4 py-2 text-sm font-medium border-b-2 {{ $on ? 'border-blue-600 text-blue-700' : 'border-transparent text-gray-500 hover:text-gray-700' }}">
            <i class="fas {{ $icon }} mr-1"></i> {{ $label }}
        </a>
    @endforeach
</div>
