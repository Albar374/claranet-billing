@extends('layouts.reseller-portal')
@section('title', 'Dashboard Reseller')
@section('header')
    Dashboard
    @if($r->isSetoran())
    <span class="ml-2 align-middle inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-medium bg-indigo-50 text-indigo-600 border border-indigo-100" title="Mode kemitraan: Setoran ke ISP">
        <i class="fas fa-building-columns text-[9px]"></i> Mode Setoran
    </span>
    @else
    <span class="ml-2 align-middle inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-medium bg-emerald-50 text-emerald-600 border border-emerald-100" title="Mode kemitraan: Bagi Hasil">
        <i class="fas fa-handshake text-[9px]"></i> Bagi Hasil
    </span>
    @endif
@endsection

@section('content')
<div class="space-y-5">
    @php
        // Periode widget = bulan berjalan (sama dengan query angka di controller)
        $wPeriod = now()->format('Y-m');
    @endphp

    {{-- Stats Baris 1 --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">

        {{-- Total Pelanggan --}}
        <div class="stat-card !p-3.5 hover:shadow-md transition">
            <a href="{{ route('reseller.customers') }}" title="Lihat semua pelanggan" class="flex items-center justify-between mb-2 cursor-pointer">
                <div>
                    <p class="text-xs text-gray-500 mb-0.5">Total Pelanggan</p>
                    <p class="text-2xl font-bold text-gray-800">{{ number_format($stats['total_customers']) }}</p>
                </div>
                <div class="w-10 h-10 bg-blue-100 rounded-xl flex items-center justify-center shrink-0">
                    <i class="fas fa-users text-blue-600"></i>
                </div>
            </a>
            <div class="grid grid-cols-3 gap-1 pt-2 border-t border-gray-100">
                <a href="{{ route('reseller.customers', ['status' => 'active']) }}" title="Lihat pelanggan aktif" class="text-center block rounded hover:bg-gray-50 transition">
                    <p class="text-sm font-bold text-green-600">{{ number_format($stats['active_customers']) }}</p>
                    <p class="text-[10px] text-gray-400 leading-tight">Aktif</p>
                </a>
                <a href="{{ route('reseller.customers', ['status' => 'off_sementara']) }}" title="Lihat pelanggan off sementara" class="text-center block rounded hover:bg-gray-50 transition">
                    <p class="text-xs font-bold text-purple-600">{{ number_format($stats['off_sementara']) }}</p>
                    <p class="text-[10px] text-gray-400 leading-tight">Off Sementara</p>
                </a>
                <a href="{{ route('reseller.customers', ['status' => 'inactive']) }}" title="Lihat pelanggan off permanen" class="text-center block rounded hover:bg-gray-50 transition">
                    <p class="text-xs font-bold text-red-600">{{ number_format($stats['disconnected']) }}</p>
                    <p class="text-[10px] text-gray-400 leading-tight">Off Permanen</p>
                </a>
            </div>
        </div>

        {{-- Total Invoice Bulan Ini --}}
        <a href="{{ route('reseller.invoices', ['period' => $wPeriod]) }}" title="Lihat invoice bulan ini" class="stat-card !p-3.5 block hover:shadow-md hover:-translate-y-0.5 transition cursor-pointer">
            <div class="flex items-center justify-between mb-2">
                <div>
                    <p class="text-xs text-gray-500 mb-0.5">Total Invoice</p>
                    <p class="text-lg font-bold text-gray-800">Rp {{ number_format($stats['invoice_total_amount'], 0, ',', '.') }}</p>
                    <p class="text-[10px] text-gray-400">{{ now()->locale('id')->isoFormat('MMMM YYYY') }}</p>
                </div>
                <div class="w-10 h-10 bg-sky-100 rounded-xl flex items-center justify-center shrink-0">
                    <i class="fas fa-file-invoice-dollar text-sky-600"></i>
                </div>
            </div>
            <div class="pt-2 border-t border-gray-100 text-center">
                <p class="text-xs font-bold text-gray-700">{{ number_format($stats['invoice_total']) }}</p>
                <p class="text-[10px] text-gray-400 leading-tight">Invoice dibuat</p>
            </div>
        </a>

        {{-- Invoice Lunas Bulan Ini --}}
        <a href="{{ route('reseller.invoices', ['status' => 'paid', 'period' => $wPeriod]) }}" title="Lihat invoice lunas bulan ini" class="stat-card !p-3.5 block hover:shadow-md hover:-translate-y-0.5 transition cursor-pointer">
            <div class="flex items-center justify-between mb-2">
                <div>
                    <p class="text-xs text-gray-500 mb-0.5">Invoice Lunas</p>
                    <p class="text-lg font-bold text-green-600">Rp {{ number_format($stats['invoice_paid_amount'], 0, ',', '.') }}</p>
                    <p class="text-[10px] text-gray-400">{{ now()->locale('id')->isoFormat('MMMM YYYY') }}</p>
                </div>
                <div class="w-10 h-10 bg-green-100 rounded-xl flex items-center justify-center shrink-0">
                    <i class="fas fa-circle-check text-green-600"></i>
                </div>
            </div>
            <div class="grid grid-cols-2 gap-1 pt-2 border-t border-gray-100">
                <div class="text-center">
                    <p class="text-xs font-bold text-green-600">{{ number_format($stats['invoice_paid_total']) }}</p>
                    <p class="text-[10px] text-gray-400 leading-tight">Jumlah invoice</p>
                </div>
                <div class="text-center">
                    <p class="text-xs font-bold text-gray-500">
                        {{ $stats['invoice_total_amount'] > 0 ? number_format($stats['invoice_paid_amount'] / $stats['invoice_total_amount'] * 100, 1) : 0 }}%
                    </p>
                    <p class="text-[10px] text-gray-400 leading-tight">Dari total</p>
                </div>
            </div>
        </a>

        {{-- Invoice Belum Lunas Bulan Ini --}}
        <div class="stat-card !p-3.5 hover:shadow-md transition">
            <a href="{{ route('reseller.invoices', ['status' => 'belum_lunas', 'period' => $wPeriod]) }}" title="Lihat invoice belum lunas bulan ini" class="flex items-center justify-between mb-2 cursor-pointer">
                <div>
                    <p class="text-xs text-gray-500 mb-0.5">Belum Lunas</p>
                    <p class="text-lg font-bold text-red-600">Rp {{ number_format($stats['invoice_unpaid_amount'], 0, ',', '.') }}</p>
                    <p class="text-[10px] text-gray-400">{{ now()->locale('id')->isoFormat('MMMM YYYY') }}</p>
                </div>
                <div class="w-10 h-10 bg-red-100 rounded-xl flex items-center justify-center shrink-0">
                    <i class="fas fa-clock text-red-600"></i>
                </div>
            </a>
            <div class="grid grid-cols-3 gap-1 pt-2 border-t border-gray-100">
                <a href="{{ route('reseller.invoices', ['status' => 'belum_lunas', 'period' => $wPeriod]) }}" title="Lihat invoice belum lunas bulan ini" class="text-center block rounded hover:bg-gray-50 transition">
                    <p class="text-xs font-bold text-red-600">{{ number_format($stats['invoice_unpaid_total']) }}</p>
                    <p class="text-[10px] text-gray-400 leading-tight">Jumlah</p>
                </a>
                <a href="{{ route('reseller.invoices', ['status' => 'jatuh_tempo', 'period' => $wPeriod]) }}" title="Lihat invoice lewat jatuh tempo" class="text-center block rounded hover:bg-gray-50 transition">
                    <p class="text-xs font-bold text-orange-500">{{ number_format($stats['invoices_overdue']) }}</p>
                    <p class="text-[10px] text-gray-400 leading-tight">Jatuh tempo</p>
                </a>
                <div class="text-center">
                    <p class="text-xs font-bold text-gray-600">
                        {{ $stats['invoice_total'] > 0 ? number_format($stats['invoice_unpaid_total'] / $stats['invoice_total'] * 100, 1) : 0 }}%
                    </p>
                    <p class="text-[10px] text-gray-400 leading-tight">Dari total</p>
                </div>
            </div>
        </div>

    </div>

    {{-- Stats Baris 2 --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">

        {{-- Suspend / Isolir --}}
        <a href="{{ route('reseller.customers', ['status' => 'isolir']) }}" title="Lihat pelanggan suspend / isolir" class="bg-white rounded-xl border border-gray-100 shadow-sm px-4 py-3 flex items-center gap-3 hover:shadow-md hover:-translate-y-0.5 transition cursor-pointer">
            <div class="w-9 h-9 bg-orange-100 rounded-lg flex items-center justify-center shrink-0">
                <i class="fas fa-ban text-orange-600 text-sm"></i>
            </div>
            <div class="flex-1 min-w-0">
                <p class="text-[11px] text-gray-500">Suspend / Isolir</p>
                <p class="text-xl font-bold text-orange-600 leading-tight">{{ number_format($stats['suspended']) }}</p>
                <p class="text-[10px] text-gray-400">Pelanggan disuspend</p>
            </div>
            <span role="button" tabindex="0" onclick="event.preventDefault(); event.stopPropagation(); document.getElementById('modal-suspended').classList.remove('hidden')"
                    class="shrink-0 text-[10px] text-orange-500 hover:text-orange-700 font-medium underline">Detail</span>
        </a>

        {{-- Pelanggan Baru --}}
        <a href="{{ route('reseller.customers', ['joined' => $wPeriod]) }}" title="Lihat pelanggan baru bulan ini" class="bg-white rounded-xl border border-gray-100 shadow-sm px-4 py-3 flex items-center gap-3 hover:shadow-md hover:-translate-y-0.5 transition cursor-pointer">
            <div class="w-9 h-9 bg-green-100 rounded-lg flex items-center justify-center shrink-0">
                <i class="fas fa-user-plus text-green-600 text-sm"></i>
            </div>
            <div class="flex-1 min-w-0">
                <p class="text-[11px] text-gray-500">PSB/Pelanggan Baru</p>
                <p class="text-xl font-bold text-green-600 leading-tight">{{ number_format($stats['new_customers_month']) }}</p>
                <p class="text-[10px] text-gray-400">{{ now()->locale('id')->isoFormat('MMMM YYYY') }}</p>
            </div>
            <span role="button" tabindex="0" onclick="event.preventDefault(); event.stopPropagation(); document.getElementById('modal-new-customers').classList.remove('hidden')"
                    class="shrink-0 text-[10px] text-green-600 hover:text-green-800 font-medium underline">Detail</span>
        </a>

        {{-- Pelanggan Off --}}
        <a href="{{ route('reseller.customers', ['status' => 'off', 'updated' => $wPeriod]) }}" title="Lihat pelanggan off bulan ini" class="bg-white rounded-xl border border-gray-100 shadow-sm px-4 py-3 flex items-center gap-3 hover:shadow-md hover:-translate-y-0.5 transition cursor-pointer">
            <div class="w-9 h-9 bg-red-100 rounded-lg flex items-center justify-center shrink-0">
                <i class="fas fa-user-slash text-red-600 text-sm"></i>
            </div>
            <div class="flex-1 min-w-0">
                <p class="text-[11px] text-gray-500">Pelanggan Off</p>
                <p class="text-xl font-bold text-red-600 leading-tight">{{ number_format($stats['off_customers_month']) }}</p>
                <p class="text-[10px] text-gray-400">{{ now()->locale('id')->isoFormat('MMMM YYYY') }}</p>
            </div>
            <span role="button" tabindex="0" onclick="event.preventDefault(); event.stopPropagation(); document.getElementById('modal-off-customers').classList.remove('hidden')"
                    class="shrink-0 text-[10px] text-red-500 hover:text-red-700 font-medium underline">Detail</span>
        </a>

        {{-- Total Revenue --}}
        <a href="{{ route('reseller.invoices', ['status' => 'paid']) }}" title="Lihat invoice lunas" class="bg-white rounded-xl border border-gray-100 shadow-sm px-4 py-3 flex items-center gap-3 hover:shadow-md hover:-translate-y-0.5 transition cursor-pointer">
            <div class="w-9 h-9 bg-indigo-100 rounded-lg flex items-center justify-center shrink-0">
                <i class="fas fa-wallet text-indigo-600 text-sm"></i>
            </div>
            <div class="flex-1 min-w-0">
                <p class="text-[11px] text-gray-500">Total Revenue</p>
                <p class="text-lg font-bold text-gray-800 leading-tight">Rp {{ number_format($stats['revenue_total'] / 1000000, 1) }}jt</p>
                <p class="text-[10px] text-gray-400">Bln ini: Rp {{ number_format($stats['revenue_month'] / 1000, 0) }}rb</p>
            </div>
        </a>

    </div>

    {{-- Modal: Suspend / Isolir --}}
    <div id="modal-suspended" class="hidden fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4"
         onclick="if(event.target===this) this.classList.add('hidden')">
        <div class="bg-white rounded-2xl shadow-xl w-full max-w-2xl max-h-[80vh] flex flex-col">
            <div class="flex items-center justify-between px-5 py-4 border-b border-gray-100 shrink-0">
                <h3 class="font-semibold text-gray-800"><i class="fas fa-ban mr-2 text-orange-500"></i>Pelanggan Suspend / Isolir</h3>
                <button onclick="document.getElementById('modal-suspended').classList.add('hidden')"
                        class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
            </div>
            <div class="overflow-y-auto flex-1">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 sticky top-0">
                        <tr>
                            <th class="text-left font-semibold text-gray-500 uppercase tracking-wide px-4 py-2.5 text-xs">Pelanggan</th>
                            <th class="text-left font-semibold text-gray-500 uppercase tracking-wide px-4 py-2.5 text-xs">Paket</th>
                            <th class="text-left font-semibold text-gray-500 uppercase tracking-wide px-4 py-2.5 text-xs">Zona</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse($suspendedList as $c)
                        <tr class="hover:bg-gray-50">
                            <td class="px-4 py-2.5">
                                <p class="font-medium text-gray-800">{{ $c->name }}</p>
                                <p class="text-xs text-gray-400 font-mono">{{ $c->customer_id }}</p>
                            </td>
                            <td class="px-4 py-2.5 text-gray-600 text-xs">{{ $c->package?->name ?? '—' }}</td>
                            <td class="px-4 py-2.5 text-gray-600 text-xs">{{ $c->zone?->name ?? '—' }}</td>
                        </tr>
                        @empty
                        <tr><td colspan="3" class="px-4 py-8 text-center text-gray-400 text-sm">Tidak ada pelanggan suspend.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    {{-- Modal: Pelanggan Baru --}}
    <div id="modal-new-customers" class="hidden fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4"
         onclick="if(event.target===this) this.classList.add('hidden')">
        <div class="bg-white rounded-2xl shadow-xl w-full max-w-2xl max-h-[80vh] flex flex-col">
            <div class="flex items-center justify-between px-5 py-4 border-b border-gray-100 shrink-0">
                <h3 class="font-semibold text-gray-800"><i class="fas fa-user-plus mr-2 text-green-500"></i>PSB / Pelanggan Baru — {{ now()->locale('id')->isoFormat('MMMM YYYY') }}</h3>
                <button onclick="document.getElementById('modal-new-customers').classList.add('hidden')"
                        class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
            </div>
            <div class="overflow-y-auto flex-1">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 sticky top-0">
                        <tr>
                            <th class="text-left font-semibold text-gray-500 uppercase tracking-wide px-4 py-2.5 text-xs">Pelanggan</th>
                            <th class="text-left font-semibold text-gray-500 uppercase tracking-wide px-4 py-2.5 text-xs">Tgl Aktif</th>
                            <th class="text-left font-semibold text-gray-500 uppercase tracking-wide px-4 py-2.5 text-xs">Paket</th>
                            <th class="text-left font-semibold text-gray-500 uppercase tracking-wide px-4 py-2.5 text-xs">Zona</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse($newCustomersList as $c)
                        <tr class="hover:bg-gray-50">
                            <td class="px-4 py-2.5">
                                <p class="font-medium text-gray-800">{{ $c->name }}</p>
                                <p class="text-xs text-gray-400 font-mono">{{ $c->customer_id }}</p>
                            </td>
                            <td class="px-4 py-2.5 text-xs text-gray-600">{{ $c->join_date ? \Carbon\Carbon::parse($c->join_date)->format('d M Y') : '—' }}</td>
                            <td class="px-4 py-2.5 text-gray-600 text-xs">{{ $c->package?->name ?? '—' }}</td>
                            <td class="px-4 py-2.5 text-gray-600 text-xs">{{ $c->zone?->name ?? '—' }}</td>
                        </tr>
                        @empty
                        <tr><td colspan="4" class="px-4 py-8 text-center text-gray-400 text-sm">Belum ada pelanggan baru bulan ini.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    {{-- Modal: Pelanggan Off --}}
    <div id="modal-off-customers" class="hidden fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4"
         onclick="if(event.target===this) this.classList.add('hidden')">
        <div class="bg-white rounded-2xl shadow-xl w-full max-w-2xl max-h-[80vh] flex flex-col">
            <div class="flex items-center justify-between px-5 py-4 border-b border-gray-100 shrink-0">
                <h3 class="font-semibold text-gray-800"><i class="fas fa-user-slash mr-2 text-red-500"></i>Pelanggan Off — {{ now()->locale('id')->isoFormat('MMMM YYYY') }}</h3>
                <button onclick="document.getElementById('modal-off-customers').classList.add('hidden')"
                        class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
            </div>
            <div class="overflow-y-auto flex-1">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 sticky top-0">
                        <tr>
                            <th class="text-left font-semibold text-gray-500 uppercase tracking-wide px-4 py-2.5 text-xs">Pelanggan</th>
                            <th class="text-left font-semibold text-gray-500 uppercase tracking-wide px-4 py-2.5 text-xs">Status</th>
                            <th class="text-left font-semibold text-gray-500 uppercase tracking-wide px-4 py-2.5 text-xs">Paket</th>
                            <th class="text-left font-semibold text-gray-500 uppercase tracking-wide px-4 py-2.5 text-xs">Zona</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse($offCustomersList as $c)
                        <tr class="hover:bg-gray-50">
                            <td class="px-4 py-2.5">
                                <p class="font-medium text-gray-800">{{ $c->name }}</p>
                                <p class="text-xs text-gray-400 font-mono">{{ $c->customer_id }}</p>
                            </td>
                            <td class="px-4 py-2.5">
                                @if($c->status === 'inactive')
                                    <span class="inline-block px-2 py-0.5 rounded-full text-[10px] font-medium bg-gray-100 text-gray-600">Off Permanen</span>
                                @else
                                    <span class="inline-block px-2 py-0.5 rounded-full text-[10px] font-medium bg-purple-100 text-purple-700">Off Sementara</span>
                                @endif
                            </td>
                            <td class="px-4 py-2.5 text-gray-600 text-xs">{{ $c->package?->name ?? '—' }}</td>
                            <td class="px-4 py-2.5 text-gray-600 text-xs">{{ $c->zone?->name ?? '—' }}</td>
                        </tr>
                        @empty
                        <tr><td colspan="4" class="px-4 py-8 text-center text-gray-400 text-sm">Tidak ada pelanggan off bulan ini.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    {{-- Charts Baris 1: Saldo + Pertumbuhan Pelanggan + Pencairan Dana --}}
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">

        @if($setoranCard)
        {{-- Setoran Bulan Ini (mode Setoran ke ISP) --}}
        @php
            $sc = $setoranCard;
            $scPct = $sc['obligation'] > 0 ? min(100, round($sc['approved'] / $sc['obligation'] * 100)) : 0;
            $scBadge = [
                'lunas'     => ['bg-emerald-100 text-emerald-700', 'Lunas'],
                'belum'     => ['bg-amber-100 text-amber-700', 'Belum Lunas'],
                'terlambat' => ['bg-red-100 text-red-700', 'Terlambat'],
                'nihil'     => ['bg-gray-100 text-gray-500', 'Nihil'],
            ][$sc['status']] ?? ['bg-gray-100 text-gray-500', '-'];
        @endphp
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5">
            <a href="{{ route('reseller.setoran') }}" title="Lihat setoran ke ISP" class="flex items-center justify-between mb-3 cursor-pointer hover:opacity-80 transition">
                <div>
                    <p class="text-sm font-semibold text-gray-700">Setoran Bulan Ini</p>
                    <p class="text-xs text-gray-400">{{ now()->locale('id')->isoFormat('MMMM YYYY') }}</p>
                </div>
                <span class="w-8 h-8 rounded-lg bg-indigo-50 flex items-center justify-center shrink-0">
                    <i class="fas fa-building-columns text-indigo-500 text-xs"></i>
                </span>
            </a>
            <div class="flex items-end justify-between gap-2 mb-3">
                <div>
                    <p class="text-[10px] uppercase tracking-wider text-gray-400">Sisa Setoran</p>
                    <p class="text-lg font-bold {{ $sc['outstanding'] > 0 ? 'text-red-600' : 'text-emerald-600' }}">Rp {{ number_format($sc['outstanding'], 0, ',', '.') }}</p>
                </div>
                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold {{ $scBadge[0] }}">{{ $scBadge[1] }}</span>
            </div>
            <div class="space-y-1.5 text-sm">
                <div class="flex items-center justify-between py-1 border-b border-gray-100">
                    <span class="text-gray-500 text-xs">Kewajiban</span>
                    <span class="font-mono text-gray-800 text-xs font-semibold">Rp {{ number_format($sc['obligation'], 0, ',', '.') }}</span>
                </div>
                <div class="flex items-center justify-between py-1 border-b border-gray-100">
                    <span class="text-gray-500 text-xs">Sudah Disetor</span>
                    <span class="font-mono text-emerald-600 text-xs">Rp {{ number_format($sc['approved'], 0, ',', '.') }}</span>
                </div>
                @if($sc['pending'] > 0)
                <div class="flex items-center justify-between py-1 border-b border-gray-100">
                    <span class="text-gray-500 text-xs">Menunggu Verifikasi</span>
                    <span class="font-mono text-amber-600 text-xs">Rp {{ number_format($sc['pending'], 0, ',', '.') }}</span>
                </div>
                @endif
                <div class="flex items-center justify-between py-1">
                    <span class="text-gray-500 text-xs">Jatuh Tempo</span>
                    <span class="text-gray-700 text-xs">{{ \Carbon\Carbon::parse($sc['due_date'])->locale('id')->isoFormat('D MMM YYYY') }}</span>
                </div>
            </div>
            <div class="mt-3 w-full bg-indigo-100 rounded-full h-1.5">
                <div class="bg-indigo-500 h-1.5 rounded-full transition-all" style="width: {{ $scPct }}%"></div>
            </div>
            @if($sc['outstanding_total'] > $sc['outstanding'])
            <p class="text-[10px] text-red-500 mt-2">Total sisa semua periode: Rp {{ number_format($sc['outstanding_total'], 0, ',', '.') }}</p>
            @endif
        </div>
        @else
        {{-- Saldo Komisi Bulan Ini --}}
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5">
            <a href="{{ route('reseller.saldo') }}" title="Lihat saldo & pencairan" class="flex items-center justify-between mb-3 cursor-pointer hover:opacity-80 transition">
                <div>
                    <p class="text-sm font-semibold text-gray-700">Saldo Bulan Ini</p>
                    <p class="text-xs text-gray-400">{{ now()->locale('id')->isoFormat('MMMM YYYY') }}</p>
                </div>
                <span class="w-8 h-8 rounded-lg bg-emerald-50 flex items-center justify-center shrink-0">
                    <i class="fas fa-wallet text-emerald-500 text-xs"></i>
                </span>
            </a>
            @if(!empty($saldoChartData))
            <p class="text-lg font-bold text-emerald-600 mb-3">Rp {{ number_format(end($saldoChartData), 0, ',', '.') }}</p>
            @endif
            <canvas id="chartSaldo" height="120"></canvas>
        </div>

        @endif

        {{-- Pertumbuhan Pelanggan --}}
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5">
            <a href="{{ route('reseller.customers') }}" title="Lihat pelanggan" class="flex items-center justify-between mb-4 cursor-pointer hover:opacity-80 transition">
                <div>
                    <p class="text-sm font-semibold text-gray-700">Pertumbuhan Pelanggan</p>
                    <p class="text-xs text-gray-400">Pelanggan baru 12 bulan terakhir</p>
                </div>
                <span class="w-8 h-8 rounded-lg bg-blue-50 flex items-center justify-center">
                    <i class="fas fa-users text-blue-500 text-xs"></i>
                </span>
            </a>
            <canvas id="chartCustomerGrowth" height="120"></canvas>
        </div>

        {{-- Pencairan Dana --}}
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5">
            <a href="{{ route('reseller.withdrawals', ['status' => 'completed']) }}" title="Lihat riwayat pencairan selesai" class="flex items-center justify-between mb-3 cursor-pointer hover:opacity-80 transition">
                <div>
                    <p class="text-sm font-semibold text-gray-700">Pencairan Dana</p>
                    <p class="text-xs text-gray-400">Dana disetujui 12 bulan terakhir</p>
                </div>
                <span class="w-8 h-8 rounded-lg bg-violet-50 flex items-center justify-center">
                    <i class="fas fa-money-bill-wave text-violet-500 text-xs"></i>
                </span>
            </a>
            <p class="text-lg font-bold text-violet-600 mb-3">Rp {{ number_format(array_sum($withdrawalData), 0, ',', '.') }}</p>
            <canvas id="chartWithdrawal" height="120"></canvas>
        </div>

    </div>

    {{-- Charts Baris 2: Pendapatan Invoice + Status Invoice --}}
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">

        {{-- Pendapatan Invoice --}}
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5">
            <a href="{{ route('reseller.invoices', ['status' => 'paid']) }}" title="Lihat invoice lunas" class="flex items-center justify-between mb-4 cursor-pointer hover:opacity-80 transition">
                <div>
                    <p class="text-sm font-semibold text-gray-700">Pendapatan Invoice</p>
                    <p class="text-xs text-gray-400">Invoice lunas 12 bulan terakhir</p>
                </div>
                <span class="w-8 h-8 rounded-lg bg-emerald-50 flex items-center justify-center">
                    <i class="fas fa-chart-line text-emerald-500 text-xs"></i>
                </span>
            </a>
            <canvas id="chartRevenue" height="120"></canvas>
        </div>

        {{-- Status Invoice (Pie) --}}
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5">
            <a href="{{ route('reseller.invoices', ['period' => $wPeriod]) }}" title="Lihat invoice bulan ini" class="flex items-center justify-between mb-4 cursor-pointer hover:opacity-80 transition">
                <div>
                    <p class="text-sm font-semibold text-gray-700">Status Invoice</p>
                    <p class="text-xs text-gray-400">Lunas vs Belum Lunas</p>
                </div>
                <span class="w-8 h-8 rounded-lg bg-indigo-50 flex items-center justify-center">
                    <i class="fas fa-chart-pie text-indigo-500 text-xs"></i>
                </span>
            </a>
            <div class="flex items-center gap-6 h-[140px]">
                <div class="relative flex-shrink-0 w-32 h-32">
                    <canvas id="chartInvoicePie"></canvas>
                    <div class="absolute inset-0 flex flex-col items-center justify-center pointer-events-none">
                        <span class="text-lg font-bold text-gray-700">{{ number_format($stats['invoice_total']) }}</span>
                        <span class="text-[10px] text-gray-400">Total</span>
                    </div>
                </div>
                <div class="flex-1 space-y-3">
                    @php $invTotal = $stats['invoice_total']; @endphp
                    <a href="{{ route('reseller.invoices', ['status' => 'paid', 'period' => $wPeriod]) }}" title="Lihat invoice lunas bulan ini" class="block rounded hover:bg-gray-50 transition">
                        <div class="flex items-center justify-between text-xs mb-1">
                            <div class="flex items-center gap-1.5">
                                <span class="w-2 h-2 rounded-full bg-emerald-400 flex-shrink-0"></span>
                                <span class="text-gray-600">Lunas</span>
                            </div>
                            <span class="font-semibold text-emerald-600">{{ number_format($stats['invoice_paid_total']) }}
                                <span class="text-gray-400 font-normal">({{ $invTotal > 0 ? round($stats['invoice_paid_total'] / $invTotal * 100) : 0 }}%)</span>
                            </span>
                        </div>
                        <div class="w-full h-1.5 bg-gray-100 rounded-full">
                            <div class="h-1.5 bg-emerald-400 rounded-full" style="width:{{ $invTotal > 0 ? round($stats['invoice_paid_total'] / $invTotal * 100) : 0 }}%"></div>
                        </div>
                    </a>
                    <a href="{{ route('reseller.invoices', ['status' => 'belum_lunas', 'period' => $wPeriod]) }}" title="Lihat invoice belum lunas bulan ini" class="block rounded hover:bg-gray-50 transition">
                        <div class="flex items-center justify-between text-xs mb-1">
                            <div class="flex items-center gap-1.5">
                                <span class="w-2 h-2 rounded-full bg-amber-400 flex-shrink-0"></span>
                                <span class="text-gray-600">Belum Lunas</span>
                            </div>
                            <span class="font-semibold text-amber-600">{{ number_format($stats['invoice_unpaid_total']) }}
                                <span class="text-gray-400 font-normal">({{ $invTotal > 0 ? round($stats['invoice_unpaid_total'] / $invTotal * 100) : 0 }}%)</span>
                            </span>
                        </div>
                        <div class="w-full h-1.5 bg-gray-100 rounded-full">
                            <div class="h-1.5 bg-amber-400 rounded-full" style="width:{{ $invTotal > 0 ? round($stats['invoice_unpaid_total'] / $invTotal * 100) : 0 }}%"></div>
                        </div>
                    </a>
                    <div class="pt-1 border-t border-gray-100">
                        <p class="text-[10px] text-gray-400">Total nominal lunas</p>
                        <p class="text-sm font-bold text-emerald-600">Rp {{ number_format($stats['invoice_paid_amount'], 0, ',', '.') }}</p>
                    </div>
                </div>
            </div>
        </div>

    </div>

</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<script>
const noBorder = { display: false };
const sharedScales = {
    x: {
        grid: { display: false },
        border: noBorder,
        ticks: { font: { size: 10 }, maxRotation: 45 },
    },
    y: {
        beginAtZero: true,
        border: noBorder,
        grid: { display: false },
        ticks: { font: { size: 10 } },
    },
};

new Chart(document.getElementById('chartCustomerGrowth'), {
    type: 'line',
    data: {
        labels: @json($customerGrowthLabels),
        datasets: [{
            data: @json($customerGrowthData),
            borderColor: '#3b82f6',
            backgroundColor: 'rgba(59,130,246,0.08)',
            borderWidth: 2,
            pointRadius: 3,
            pointBackgroundColor: '#3b82f6',
            pointBorderWidth: 0,
            fill: true,
            tension: 0.4,
        }],
    },
    options: {
        responsive: true,
        maintainAspectRatio: true,
        plugins: {
            legend: { display: false },
            tooltip: { callbacks: { label: ctx => ' ' + ctx.formattedValue + ' pelanggan' } },
        },
        scales: {
            ...sharedScales,
            y: { ...sharedScales.y, ticks: { ...sharedScales.y.ticks, stepSize: 1 } },
        },
    },
});

new Chart(document.getElementById('chartRevenue'), {
    type: 'line',
    data: {
        labels: @json($revenueLabels),
        datasets: [{
            data: @json($revenueData),
            borderColor: '#10b981',
            backgroundColor: 'rgba(16,185,129,0.08)',
            borderWidth: 2,
            pointRadius: 3,
            pointBackgroundColor: '#10b981',
            pointBorderWidth: 0,
            fill: true,
            tension: 0.4,
        }],
    },
    options: {
        responsive: true,
        maintainAspectRatio: true,
        plugins: {
            legend: { display: false },
            tooltip: { callbacks: { label: ctx => ' Rp ' + Number(ctx.raw).toLocaleString('id-ID') } },
        },
        scales: {
            ...sharedScales,
            y: {
                ...sharedScales.y,
                ticks: {
                    font: { size: 10 },
                    callback: v => v >= 1000000 ? 'Rp ' + (v/1000000).toFixed(1) + 'jt'
                                 : v >= 1000    ? 'Rp ' + (v/1000).toFixed(0) + 'rb'
                                 : 'Rp ' + v,
                },
            },
        },
    },
});

new Chart(document.getElementById('chartWithdrawal'), {
    type: 'line',
    data: {
        labels: @json($customerGrowthLabels),
        datasets: [{
            data: @json($withdrawalData),
            borderColor: '#8b5cf6',
            backgroundColor: 'rgba(139,92,246,0.08)',
            borderWidth: 2,
            pointRadius: 3,
            pointBackgroundColor: '#8b5cf6',
            pointBorderWidth: 0,
            fill: true,
            tension: 0.4,
        }],
    },
    options: {
        responsive: true,
        maintainAspectRatio: true,
        plugins: {
            legend: { display: false },
            tooltip: { callbacks: { label: ctx => ' Rp ' + Number(ctx.raw).toLocaleString('id-ID') } },
        },
        scales: {
            ...sharedScales,
            y: {
                ...sharedScales.y,
                ticks: {
                    font: { size: 10 },
                    callback: v => v >= 1000000 ? 'Rp ' + (v/1000000).toFixed(1) + 'jt'
                                 : v >= 1000    ? 'Rp ' + (v/1000).toFixed(0) + 'rb'
                                 : 'Rp ' + v,
                },
            },
        },
    },
});

new Chart(document.getElementById('chartInvoicePie'), {
    type: 'doughnut',
    data: {
        labels: ['Lunas', 'Belum Lunas'],
        datasets: [{
            data: [{{ $stats['invoice_paid_total'] }}, {{ $stats['invoice_unpaid_total'] }}],
            backgroundColor: ['#34d399', '#fbbf24'],
            borderColor: ['#ffffff', '#ffffff'],
            borderWidth: 3,
            hoverOffset: 4,
        }],
    },
    options: {
        responsive: true,
        maintainAspectRatio: true,
        cutout: '70%',
        plugins: {
            legend: { display: false },
            tooltip: {
                callbacks: {
                    label: ctx => ' ' + ctx.label + ': ' + ctx.formattedValue + ' invoice',
                },
            },
        },
    },
});

// ── Grafik Saldo Bulan Ini ─────────────────────────────────────────────────
if (document.getElementById('chartSaldo')) new Chart(document.getElementById('chartSaldo'), {
    type: 'line',
    data: {
        labels: @json($saldoLabels),
        datasets: [{
            label: 'Saldo Komisi',
            data: @json($saldoChartData),
            borderColor: '#10b981',
            backgroundColor: 'rgba(16,185,129,0.08)',
            borderWidth: 2.5,
            pointRadius: 3,
            pointBackgroundColor: '#10b981',
            pointHoverRadius: 5,
            fill: true,
            tension: 0.35,
        }],
    },
    options: {
        responsive: true,
        maintainAspectRatio: true,
        plugins: {
            legend: { display: false },
            tooltip: {
                callbacks: {
                    label: ctx => 'Rp ' + ctx.parsed.y.toLocaleString('id-ID'),
                },
            },
        },
        scales: {
            x: {
                grid: { display: false },
                ticks: { font: { size: 10 }, color: '#9ca3af', maxTicksLimit: 15 },
            },
            y: {
                grid: { color: 'rgba(0,0,0,0.05)' },
                ticks: {
                    font: { size: 10 },
                    color: '#9ca3af',
                    callback: v => v >= 1000000 ? 'Rp ' + (v/1000000).toFixed(1) + 'jt'
                                 : v >= 1000    ? 'Rp ' + (v/1000).toFixed(0) + 'rb'
                                 : 'Rp ' + v,
                },
            },
        },
    },
});
</script>
@endpush
