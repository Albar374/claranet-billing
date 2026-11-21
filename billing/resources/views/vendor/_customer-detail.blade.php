{{-- Detail pelanggan vendor (dipakai admin vendor.customer-show & portal teknisi.vendor.customer-show).
     Variabel: $customer, $invoices, $invoiceStats, $showVendor (bool) --}}
@php
    $rp = fn ($n) => 'Rp ' . number_format((float) $n, 0, ',', '.');
    $d = fn ($v, $fmt = 'd M Y') => $v ? \Carbon\Carbon::parse($v)->format($fmt) : '—';
    $invBadge = [
        'paid' => 'bg-green-100 text-green-800', 'unpaid' => 'bg-yellow-100 text-yellow-800', 'partial' => 'bg-blue-100 text-blue-800',
        'overdue' => 'bg-red-100 text-red-800', 'cancelled' => 'bg-gray-100 text-gray-500', 'temporarily_off' => 'bg-purple-100 text-purple-700',
    ];
    $row = function ($label, $value) { return '<div class="flex justify-between gap-3 py-1"><span class="text-gray-500">' . e($label) . '</span><span class="text-gray-800 text-right break-all">' . e($value === null || $value === '' ? '—' : $value) . '</span></div>'; };
@endphp

<div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-4">
        <p class="text-xs text-gray-500 uppercase font-semibold">Total Invoice</p>
        <p class="text-2xl font-bold text-gray-800 mt-1">{{ number_format($invoiceStats['total'], 0, ',', '.') }}</p>
    </div>
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-4">
        <p class="text-xs text-gray-500 uppercase font-semibold">Lunas</p>
        <p class="text-2xl font-bold text-green-700 mt-1">{{ number_format($invoiceStats['paid'], 0, ',', '.') }}</p>
    </div>
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-4">
        <p class="text-xs text-gray-500 uppercase font-semibold">Belum Lunas</p>
        <p class="text-2xl font-bold text-amber-600 mt-1">{{ number_format($invoiceStats['unpaid'], 0, ',', '.') }}</p>
    </div>
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-4">
        <p class="text-xs text-gray-500 uppercase font-semibold">Sisa Tagihan</p>
        <p class="text-xl font-bold text-red-600 mt-1">{{ $rp($invoiceStats['unpaid_total']) }}</p>
    </div>
</div>

<div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-4 text-sm">
        <h2 class="font-semibold text-gray-700 mb-2"><i class="fas fa-user text-gray-400 mr-1"></i> Data Pelanggan</h2>
        {!! $row('ID Pelanggan', $customer->customer_id) !!}
        {!! $row('Nama', $customer->name) !!}
        {!! $row('WhatsApp', $customer->whatsapp) !!}
        {!! $row('Email', $customer->email) !!}
        {!! $row('Alamat', $customer->installation_address ?: $customer->address) !!}
        {!! $row('Zona', $customer->zone?->name) !!}
        @if(!empty($showVendor))
            {!! $row('Vendor', $customer->vendor?->name) !!}
            {!! $row('Reseller', $customer->reseller?->name) !!}
        @endif
        {!! $row('Tanggal Bergabung', $d($customer->join_date)) !!}
        {!! $row('Tanggal Tagihan', $customer->billing_date ? 'Tanggal ' . $customer->billing_date : null) !!}
        {!! $row('Status', ucfirst((string) $customer->status) . ($customer->service_status ? ' · ' . $customer->service_status : '')) !!}
    </div>
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-4 text-sm">
        <h2 class="font-semibold text-gray-700 mb-2"><i class="fas fa-network-wired text-gray-400 mr-1"></i> Data Teknis</h2>
        {!! $row('Paket', $customer->package?->name) !!}
        {!! $row('Harga Paket', $customer->package ? $rp($customer->package->price) : null) !!}
        {!! $row('Tipe Koneksi', $customer->connection_type ? strtoupper($customer->connection_type) : null) !!}
        {!! $row('Username PPPoE', $customer->pppoe_username) !!}
        {!! $row('IP Address', $customer->ip_address) !!}
        {!! $row('Router', $customer->mikrotikDevice?->name) !!}
        {!! $row('OLT', $customer->oltDevice?->name) !!}
        {!! $row('Port / ONT', trim(($customer->olt_port ?? '') . ($customer->olt_ont_id !== null && $customer->olt_ont_id !== '' ? ' : ' . $customer->olt_ont_id : ''))) !!}
        {!! $row('SN ONT', $customer->olt_sn ?: $customer->modem_sn) !!}
        {!! $row('ODP', $customer->odp?->name) !!}
    </div>
</div>

<div class="bg-white rounded-xl border border-gray-200 shadow-sm">
    <div class="px-4 py-3 border-b border-gray-200 flex items-center justify-between">
        <h2 class="font-semibold text-gray-700">Invoice Terakhir</h2>
        <span class="text-xs text-gray-400">{{ $invoices->count() }} dari {{ $invoiceStats['total'] }}</span>
    </div>
    <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 border-b border-gray-200">
                <tr>
                    <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">No. Invoice</th>
                    <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Periode</th>
                    <th class="px-4 py-1.5 text-right text-xs font-semibold text-gray-500 uppercase">Total</th>
                    <th class="px-4 py-1.5 text-right text-xs font-semibold text-gray-500 uppercase">Dibayar</th>
                    <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Jatuh Tempo</th>
                    <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Status</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200">
                @forelse($invoices as $inv)
                <tr class="hover:bg-gray-50">
                    <td class="px-4 py-1.5">
                        <div class="font-mono text-sm font-medium text-blue-600">{{ $inv->invoice_number }}</div>
                        <div class="text-[11px] text-gray-400">{{ $d($inv->invoice_date) }}</div>
                    </td>
                    <td class="px-4 py-1.5 text-xs text-gray-500">{{ $d($inv->period_start, 'd M') }} - {{ $d($inv->period_end) }}</td>
                    <td class="px-4 py-1.5 text-right font-mono">{{ $rp($inv->total_amount) }}</td>
                    <td class="px-4 py-1.5 text-right font-mono">{{ $rp($inv->paid_amount) }}</td>
                    <td class="px-4 py-1.5 text-xs text-gray-500">{{ $d($inv->due_date) }}</td>
                    <td class="px-4 py-1.5">
                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium {{ $invBadge[$inv->status] ?? 'bg-gray-100 text-gray-600' }}">{{ ucfirst(str_replace('_', ' ', (string) $inv->status)) }}</span>
                        @if($inv->status === 'paid' && $inv->paid_at)<div class="text-[11px] text-gray-400">{{ $d($inv->paid_at, 'd M Y H:i') }}</div>@endif
                    </td>
                </tr>
                @empty
                <tr><td colspan="6" class="text-center py-10 text-gray-400">
                    <i class="fas fa-file-invoice text-3xl mb-2 block"></i>Belum ada invoice.
                </td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
