@extends('layouts.app')
@php $kemitraanMode = $kemitraanMode ?? false; @endphp
@section('title', $kemitraanMode ? 'Tagihan Reseller' : 'Invoice / Tagihan')
@section('breadcrumb')
@if($kemitraanMode)
<span class="text-gray-400"><i class="fas fa-handshake mr-1"></i> Kemitraan</span>
<span class="mx-1 text-gray-300">/</span>
<span class="text-gray-700">Tagihan</span>
@else
<span class="text-gray-400"><i class="fas fa-receipt mr-1"></i> Invoice</span>
@endif
@endsection

@section('content')
<div class="space-y-5">

    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">{{ $kemitraanMode ? 'Tagihan Reseller' : 'Invoice / Tagihan' }}</h1>
            <p class="text-gray-500 text-sm mt-1">{{ $kemitraanMode ? 'Tagihan dari pelanggan-pelanggan reseller' : 'Kelola semua tagihan pelanggan' }}</p>
        </div>
        <div class="flex gap-2 flex-wrap">
            {{-- Export Excel sesuai filter aktif (bawa query string saat ini) --}}
            @unless($hideMitraRevenue ?? false)
            <a href="{{ ($kemitraanMode ? route('kemitraan.invoices.export') : route('invoices.export')) . (request()->getQueryString() ? '?'.request()->getQueryString() : '') }}"
               class="inline-flex items-center gap-2 px-4 py-2.5 bg-green-600 text-white text-sm font-medium rounded-xl hover:bg-green-700 transition-colors">
                <i class="fas fa-file-excel"></i> Export Excel
            </a>
            @endunless
            <template x-if="$store.display.appMode === 'advance'">
                <div class="flex gap-2">
                    <a href="{{ $kemitraanMode ? route('kemitraan.invoices.create') : route('invoices.create') }}" class="inline-flex items-center gap-2 px-4 py-2.5 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700 transition-colors">
                        <i class="fas fa-plus"></i> Buat Invoice
                    </a>
                    <button onclick="openBulkGenerateModal()"
                            class="inline-flex items-center gap-2 px-4 py-2.5 bg-white text-gray-700 text-sm font-medium rounded-xl border border-gray-200 hover:bg-gray-50 transition-colors">
                        <i class="fas fa-magic text-blue-500"></i> Bulk Generate
                    </button>
                </div>
            </template>
        </div>
    </div>

    @if(session('success'))
    <div class="px-4 py-2.5 bg-green-50 border border-green-200 text-green-700 text-sm rounded-xl">{{ session('success') }}</div>
    @endif
    @if(session('error'))
    <div class="px-4 py-2.5 bg-red-50 border border-red-200 text-red-700 text-sm rounded-xl">{{ session('error') }}</div>
    @endif

    {{-- WA Bulk Progress Banner --}}
    <div id="wa-progress-banner" class="hidden bg-white border border-gray-200 rounded-xl shadow-sm px-5 py-4">
        <div class="flex items-center gap-4">
            <div class="w-9 h-9 rounded-xl flex items-center justify-center shrink-0" id="wa-prog-icon-wrap" style="background:#dcfce7">
                <i id="wa-prog-icon" class="fab fa-whatsapp text-green-600"></i>
            </div>
            <div class="flex-1 min-w-0">
                <div class="flex items-center justify-between gap-3 mb-1.5">
                    <span class="text-sm font-semibold text-gray-800" id="wa-prog-label">Mengirim notifikasi WA invoice...</span>
                    <span class="text-xs font-mono text-gray-500 shrink-0" id="wa-prog-count"></span>
                </div>
                <div class="w-full bg-gray-100 rounded-full h-2 overflow-hidden">
                    <div id="wa-prog-bar" class="h-2 rounded-full transition-all duration-700" style="width:0%;background:#16a34a"></div>
                </div>
                <div id="wa-prog-badges" class="hidden flex items-center gap-2 mt-1.5 flex-wrap">
                    <span id="wa-prog-sent-badge" class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-700">
                        <i class="fab fa-whatsapp text-[10px]"></i> <span id="wa-prog-sent-num">0</span> terkirim
                    </span>
                    <span id="wa-prog-failed-badge" class="hidden inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs font-medium bg-red-100 text-red-700">
                        <i class="fas fa-times-circle text-[10px]"></i> <span id="wa-prog-failed-num">0</span> gagal
                    </span>
                    <span id="wa-prog-nophone-badge" class="hidden inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs font-medium bg-gray-100 text-gray-500">
                        <i class="fas fa-phone-slash text-[10px]"></i> <span id="wa-prog-nophone-num">0</span> no WA kosong
                    </span>
                    <span id="wa-prog-queue-badge" class="hidden inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs font-medium bg-blue-100 text-blue-700">
                        <i class="fas fa-layer-group text-[10px]"></i> <span id="wa-prog-queue-num">0</span> antrian
                    </span>
                </div>
                <p class="text-xs text-gray-400 mt-1" id="wa-prog-sub"></p>
            </div>
            <button onclick="dismissWaProgress()" id="wa-prog-dismiss" class="hidden text-gray-300 hover:text-gray-500 ml-1 shrink-0">
                <i class="fas fa-times"></i>
            </button>
        </div>
    </div>

    <!-- Stats — disembunyikan saat Mode Basic -->
    <div class="grid grid-cols-3 gap-3"
         x-show="$store.display.appMode === 'advance'" x-cloak>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4 flex items-center gap-3">
            <div class="w-10 h-10 bg-sky-100 rounded-xl flex items-center justify-center shrink-0"><i class="fas fa-file-invoice-dollar text-sky-600"></i></div>
            <div class="min-w-0">
                <p class="text-xs text-gray-500 truncate">Total Invoice</p>
                <p class="text-xl font-bold text-gray-800">{{ number_format($stats['total']) }}</p>
                @if($hideMitraRevenue ?? false)
                <p class="text-xs mt-0.5">@include('kemitraan._hidden-revenue')</p>
                @else
                <p class="text-xs font-medium text-sky-600 truncate nominal">Rp {{ number_format($stats['total_amount'], 0, ',', '.') }}</p>
                @endif
            </div>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4 flex items-center gap-3">
            <div class="w-10 h-10 bg-green-100 rounded-xl flex items-center justify-center shrink-0"><i class="fas fa-check-circle text-green-600"></i></div>
            <div class="min-w-0">
                <p class="text-xs text-gray-500 truncate">Lunas Bulan Ini</p>
                <p class="text-xl font-bold text-green-600">{{ $stats['paid'] }}</p>
                @if($hideMitraRevenue ?? false)
                <p class="text-xs mt-0.5">@include('kemitraan._hidden-revenue')</p>
                @else
                <p class="text-xs font-medium text-green-500 truncate nominal">Rp {{ number_format($stats['paid_amount'], 0, ',', '.') }}</p>
                @endif
            </div>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4 flex items-center gap-3">
            <div class="w-10 h-10 bg-yellow-100 rounded-xl flex items-center justify-center shrink-0"><i class="fas fa-clock text-yellow-600"></i></div>
            <div class="min-w-0">
                <p class="text-xs text-gray-500 truncate">Belum Bayar</p>
                <p class="text-xl font-bold text-yellow-600">{{ $stats['unpaid'] }}</p>
                <p class="text-xs font-medium text-yellow-500 truncate nominal">Rp {{ number_format($stats['unpaid_amount'], 0, ',', '.') }}</p>
            </div>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4 flex items-center gap-3">
            <div class="w-10 h-10 bg-red-100 rounded-xl flex items-center justify-center shrink-0"><i class="fas fa-exclamation-triangle text-red-600"></i></div>
            <div class="min-w-0">
                <p class="text-xs text-gray-500 truncate">Jatuh Tempo</p>
                <p class="text-xl font-bold text-red-600">{{ $stats['overdue'] }}</p>
                <p class="text-xs font-medium text-red-500 truncate nominal">Rp {{ number_format($stats['overdue_amount'], 0, ',', '.') }}</p>
            </div>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4 flex items-center gap-3">
            <div class="w-10 h-10 bg-blue-100 rounded-xl flex items-center justify-center shrink-0"><i class="fas fa-hourglass-half text-blue-600"></i></div>
            <div class="min-w-0">
                <p class="text-xs text-gray-500 truncate">Dipending</p>
                <p class="text-xl font-bold text-blue-600">{{ $stats['pending_due'] }}</p>
                <p class="text-xs font-medium text-blue-500 truncate nominal">Rp {{ number_format($stats['pending_due_amount'], 0, ',', '.') }}</p>
            </div>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4 flex items-center gap-3">
            <div class="w-10 h-10 bg-purple-100 rounded-xl flex items-center justify-center shrink-0"><i class="fas fa-pause-circle text-purple-600"></i></div>
            <div class="min-w-0">
                <p class="text-xs text-gray-500 truncate">Temporarily Off</p>
                <p class="text-xl font-bold text-purple-600">{{ $stats['temporarily_off'] }}</p>
                <p class="text-xs font-medium text-purple-500 truncate nominal">Rp {{ number_format($stats['temporarily_off_amount'], 0, ',', '.') }}</p>
            </div>
        </div>
    </div>

    <!-- Filter -->
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm px-4 py-3">
        <form method="GET" action="{{ $kemitraanMode ? route('kemitraan.invoices') : route('invoices.index') }}" class="flex items-center gap-2 overflow-x-auto">
            <input type="hidden" name="per_page" value="{{ request('per_page', 10) }}">
            @if($kemitraanMode && in_array((string) request('manual'), ['0', '1'], true))
            <input type="hidden" name="manual" value="{{ request('manual') }}">
            @endif
            <input type="text" name="search" value="{{ request('search') }}" placeholder="Cari no. invoice, nama, ID, atau no. WA..."
                   class="flex-1 min-w-[160px] px-3 py-1.5 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            @if($kemitraanMode)
            <select name="reseller_id" class="shrink-0 px-3 py-1.5 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                <option value="">Semua Reseller</option>
                @foreach(($resellers ?? []) as $r)
                <option value="{{ $r->id }}" {{ request('reseller_id') == $r->id ? 'selected' : '' }}>{{ $r->name }}</option>
                @endforeach
            </select>
            @endif
            <select name="status" class="shrink-0 px-3 py-1.5 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                <option value="">Semua Status</option>
                @foreach(['unpaid'=>'Unpaid','partial'=>'Partial','paid'=>'Paid','overdue'=>'Overdue','open'=>'Belum Lunas (semua)','past_due'=>'Jatuh Tempo','pending_due'=>'Dipending','cancelled'=>'Cancelled','temporarily_off'=>'Temporarily Off'] as $val=>$label)
                <option value="{{ $val }}" {{ (['outstanding'=>'open','jatuh_tempo'=>'past_due'][request('status')] ?? request('status'))===$val ? 'selected' : '' }}>{{ $label }}</option>
                @endforeach
            </select>
            <select name="month" class="shrink-0 px-3 py-1.5 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                <option value="" {{ $month === null ? 'selected' : '' }}>Semua Bulan</option>
                @foreach(['1'=>'Januari','2'=>'Februari','3'=>'Maret','4'=>'April','5'=>'Mei','6'=>'Juni','7'=>'Juli','8'=>'Agustus','9'=>'September','10'=>'Oktober','11'=>'November','12'=>'Desember'] as $num=>$name)
                <option value="{{ $num }}" {{ $month == $num ? 'selected' : '' }}>{{ $name }}</option>
                @endforeach
            </select>
            <select name="year" class="shrink-0 px-3 py-1.5 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                <option value="" {{ $year === null ? 'selected' : '' }}>Semua Tahun</option>
                @for($y = now()->year; $y >= now()->year - 4; $y--)
                <option value="{{ $y }}" {{ $year == $y ? 'selected' : '' }}>{{ $y }}</option>
                @endfor
            </select>
            <select name="zone_id" class="shrink-0 px-3 py-1.5 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                <option value="">Semua Zona</option>
                @foreach($zones as $zone)
                <option value="{{ $zone->id }}" {{ request('zone_id') == $zone->id ? 'selected' : '' }}>{{ $zone->name }}</option>
                @endforeach
            </select>
            <select name="payment_method" class="shrink-0 px-3 py-1.5 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                <option value="">Semua Metode</option>
                @foreach(($paymentMethods ?? []) as $pm)
                    <option value="{{ $pm['value'] }}" {{ request('payment_method') === $pm['value'] ? 'selected' : '' }}>{{ $pm['label'] }}</option>
                @endforeach
                <option value="_none" {{ request('payment_method') === '_none' ? 'selected' : '' }}>Belum ada metode</option>
            </select>
            <button type="submit" class="shrink-0 inline-flex items-center gap-1.5 px-3 py-1.5 bg-gray-800 text-white text-sm font-medium rounded-lg hover:bg-gray-700">
                <i class="fas fa-search text-xs"></i> Filter
            </button>
            @if(request()->anyFilled(['search','status','month','year','zone_id','payment_method','reseller_id']))
            <a href="{{ $kemitraanMode ? route('kemitraan.invoices') : route('invoices.index') }}" class="shrink-0 inline-flex items-center gap-1.5 px-3 py-1.5 bg-gray-100 text-gray-600 text-sm font-medium rounded-lg hover:bg-gray-200">
                <i class="fas fa-times text-xs"></i> Reset
            </a>
            @endif
        </form>
    </div>

    <!-- Table -->
    <form id="bulk-form" method="POST" action="{{ route('invoices.bulk-action') }}">
        @csrf
        <input type="hidden" name="action" id="bulk-action-input">
    <div class="bg-white rounded-xl shadow-sm border border-gray-100" x-data>
        <div class="flex items-center justify-between px-5 py-3 border-b border-gray-100 gap-3 flex-wrap">
            <div class="flex items-center gap-3">
                <p class="text-sm text-gray-500">{{ $invoices->total() }} invoice ditemukan</p>
                <div id="bulk-actions" class="hidden items-center gap-2">
                    <span class="text-xs text-gray-500 font-medium"><span id="selected-count">0</span> dipilih</span>
                    <select id="bulk-action-select" class="px-2.5 py-1.5 border border-gray-200 rounded-lg text-xs focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                        <option value="">Pilih Aksi</option>
                        <option value="cancel">Batalkan</option>
                        <option value="delete">Hapus</option>
                    </select>
                    <button type="button" id="bulk-apply-btn" class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-gray-800 text-white text-xs font-medium rounded-lg hover:bg-gray-700">
                        Terapkan
                    </button>
                </div>
            </div>
            <div class="flex items-center gap-3">
                <span class="text-sm text-gray-500">Tampilkan:</span>
                <select onchange="changePerPage(this.value)" class="px-3 py-1.5 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                    @foreach([10, 25, 50, 100, 500, 1000] as $n)
                    <option value="{{ $n }}" {{ request('per_page', 10) == $n ? 'selected' : '' }}>{{ $n }}</option>
                    @endforeach
                </select>
            </div>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead>
                    <tr class="border-b border-gray-200 bg-gray-50">
                        <th class="px-4 py-1 w-10"><input type="checkbox" id="check-all" class="w-4 h-4 text-blue-600 rounded border-gray-300"></th>
                        <th class="px-4 py-1 text-left text-xs font-semibold text-gray-500 uppercase w-10">No</th>
                        <th class="px-4 py-1 text-left text-xs font-semibold text-gray-500 uppercase">No. Invoice</th>
                        <th class="px-4 py-1 text-left text-xs font-semibold text-gray-500 uppercase">Pelanggan</th>
                        @if($kemitraanMode)
                        <th class="px-4 py-1 text-left text-xs font-semibold text-gray-500 uppercase">Reseller</th>
                        @endif
                        <th class="px-4 py-1 text-left text-xs font-semibold text-gray-500 uppercase">Paket</th>
                        <th class="px-4 py-1 text-left text-xs font-semibold text-gray-500 uppercase">Periode</th>
                        <th x-show="$store.display.showTax" x-cloak class="px-4 py-1 text-left text-xs font-semibold text-gray-500 uppercase whitespace-nowrap">Harga Paket</th>
                        <th x-show="$store.display.showTax" x-cloak class="px-4 py-1 text-left text-xs font-semibold text-gray-500 uppercase whitespace-nowrap">PPN 11%</th>
                        <th x-show="$store.display.showTax" x-cloak class="px-4 py-1 text-left text-xs font-semibold text-gray-500 uppercase whitespace-nowrap">Biaya Admin</th>
                        <th class="px-4 py-1 text-left text-xs font-semibold text-gray-500 uppercase">Total</th>
                        <th class="px-4 py-1 text-left text-xs font-semibold text-gray-500 uppercase">Jatuh Tempo</th>
                        <th class="px-4 py-1 text-left text-xs font-semibold text-gray-500 uppercase">Status</th>
                        <th class="px-4 py-1 text-left text-xs font-semibold text-gray-500 uppercase">Metode</th>
                        <th class="px-4 py-1 text-center text-xs font-semibold text-gray-500 uppercase" title="Status notifikasi WhatsApp"><i class="fab fa-whatsapp text-green-500"></i></th>
                        <th class="px-4 py-1"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @forelse($invoices as $i => $inv)
                    <tr class="hover:bg-gray-50 transition-colors">
                        <td class="px-4 py-1"><input type="checkbox" name="ids[]" value="{{ $inv->id }}" class="row-check w-4 h-4 text-blue-600 rounded border-gray-300"></td>
                        <td class="px-4 py-1 text-sm text-gray-400">{{ $invoices->firstItem() + $i }}</td>
                        <td class="px-4 py-1">
                            <div class="text-xs font-medium text-blue-600 font-mono">
                                {{ $inv->invoice_number }}
                                @if($inv->is_new_customer)
                                <span class="ml-1 inline-flex items-center gap-1 px-2 py-0.5 text-[10px] font-bold bg-green-500 text-white rounded-full leading-none tracking-wide"
                                      title="Invoice pertama pelanggan baru (jatuh tempo dalam hitungan jam sejak aktivasi)">
                                    <i class="fas fa-user-plus text-[8px]"></i> PELANGGAN BARU
                                </span>
                                @endif
                            </div>
                            <div class="text-[11px] text-gray-400">{{ \Carbon\Carbon::parse($inv->invoice_date)->format('d M Y') }}</div>
                        </td>
                        <td class="px-4 py-1">
                            <div class="text-sm font-medium text-gray-800">{{ $inv->customer->name }}</div>
                            <div class="text-xs text-gray-400">{{ $inv->customer->customer_id }}</div>
                            @php $__addr = $inv->customer->installation_address ?: $inv->customer->address; @endphp
                            @if($__addr)
                            <div class="text-xs text-gray-400 truncate max-w-[220px]" title="{{ $__addr }}"><i class="fas fa-location-dot text-gray-300 mr-1"></i>{{ $__addr }}</div>
                            @endif
                            <div x-show="$store.display.appMode === 'basic'" x-cloak class="text-xs text-gray-400">{{ $inv->customer->whatsapp ?? '-' }}</div>
                        </td>
                        @if($kemitraanMode)
                        <td class="px-4 py-1">
                            @if ($inv->customer?->reseller)
                                <span class="inline-flex items-center px-2 py-0.5 text-[11px] font-medium rounded-full bg-purple-100 text-purple-700">
                                    <i class="fas fa-handshake text-[9px] mr-1"></i>{{ $inv->customer->reseller->name }}
                                </span>
                            @else
                                <span class="text-xs text-gray-300">—</span>
                            @endif
                        </td>
                        @endif
                        <td class="px-4 py-1">
                            @if ($inv->package)
                            @php
                                $rowAddons   = isset($allAddons) ? $allAddons->only($inv->customer->addon_ids ?? []) : collect();
                                $addonsTotal = $rowAddons->sum(fn($a) => (float) $a->price);
                                $grandTotal  = (float) $inv->package->price + $addonsTotal;
                            @endphp
                            <div class="text-xs font-medium text-gray-700">
                                {{ $inv->package->name }}
                                @if($rowAddons->isNotEmpty())
                                    <span class="text-gray-400">+ {{ $rowAddons->pluck('name')->join(' + ') }}</span>
                                @endif
                            </div>
                            @if($rowAddons->isNotEmpty())
                            <div class="text-[11px] text-gray-400">
                                Rp {{ number_format((float)$inv->package->price, 0, ',', '.') }}
                                @foreach($rowAddons as $a)
                                    + {{ number_format((float)$a->price, 0, ',', '.') }}
                                @endforeach
                            </div>
                            @endif
                            <div class="text-[11px] text-gray-400">= Rp {{ number_format($grandTotal, 0, ',', '.') }}</div>
                            @else
                                <span class="text-xs text-gray-300">—</span>
                            @endif
                        </td>
                        <td class="px-4 py-1 text-xs text-gray-500">
                            <span>{{ \Carbon\Carbon::parse($inv->period_start)->format('d M') }} - {{ \Carbon\Carbon::parse($inv->period_end)->format('d M Y') }}</span>
                            <span x-show="$store.display.appMode === 'basic'" x-cloak class="font-medium">{{ \Carbon\Carbon::parse($inv->period_start)->isoFormat('MMMM YYYY') }}</span>
                        </td>
                        @php
                            // Selalu tampilkan breakdown PPN. Kalau tax_amount > 0 (PPN aktif) → pakai aktual.
                            // Kalau tax_amount = 0 → derive mundur dari subtotal (anggap subtotal sudah inklusif).
                            $taxPctCell = (float) ($inv->tax_percent ?? 0) > 0 ? (float) $inv->tax_percent : 11.0;
                            if ((float) ($inv->tax_amount ?? 0) > 0) {
                                $hargaPaketCell = (float) $inv->subtotal;
                                $ppnCell        = (float) $inv->tax_amount;
                            } else {
                                $ppnCell        = round(((float) ($inv->subtotal ?? 0)) * $taxPctCell / (100 + $taxPctCell), 2);
                                $hargaPaketCell = (float) ($inv->subtotal ?? 0) - $ppnCell;
                            }
                        @endphp
                        <td x-show="$store.display.showTax" x-cloak class="px-4 py-1 text-sm font-mono text-gray-600 whitespace-nowrap">Rp {{ number_format($hargaPaketCell, 0, ',', '.') }}</td>
                        <td x-show="$store.display.showTax" x-cloak class="px-4 py-1 text-sm font-mono text-orange-600 whitespace-nowrap">Rp {{ number_format($ppnCell, 0, ',', '.') }}</td>
                        <td x-show="$store.display.showTax" x-cloak class="px-4 py-1 text-sm font-mono text-blue-600 whitespace-nowrap">Rp {{ number_format($inv->admin_fee ?? 0, 0, ',', '.') }}</td>
                        <td class="px-4 py-1 text-sm font-mono">
                            @if($inv->discount_amount > 0)
                                @php $beforeDisc = (float) $inv->total_amount + (float) $inv->discount_amount; @endphp
                                <div class="text-[11px] text-gray-400 line-through leading-tight" title="Sebelum diskon">Rp {{ number_format($beforeDisc, 0, ',', '.') }}</div>
                                <div class="text-[11px] text-pink-600 leading-tight" title="{{ $inv->discount_note ?: 'Diskon' }}">- Rp {{ number_format($inv->discount_amount, 0, ',', '.') }}</div>
                                <div class="font-semibold">Rp {{ number_format($inv->total_amount, 0, ',', '.') }}</div>
                            @else
                                <span class="font-semibold">Rp {{ number_format($inv->total_amount, 0, ',', '.') }}</span>
                            @endif
                        </td>
                        <td class="px-4 py-1 text-sm">
                            @if($inv->pending_due_date && $inv->status !== 'paid')
                            <div class="inline-flex items-center gap-1 px-2 py-0.5 bg-blue-50 border border-blue-200 rounded-lg text-xs text-blue-700 font-medium mb-0.5">
                                <i class="fas fa-clock text-[10px]"></i> Dipending
                            </div>
                            <div class="text-gray-700 font-medium">{{ \Carbon\Carbon::parse($inv->pending_due_date)->format('d M Y') }}</div>
                            @elseif ($inv->due_at && !in_array($inv->status, ['paid','cancelled','temporarily_off']))
                                @php
                                    $isOverdue = $inv->due_at < now();
                                    $diff      = $inv->due_at->diffInHours(now(), false);
                                @endphp
                                <div class="{{ $isOverdue ? 'text-red-600 font-medium' : 'text-orange-600 font-medium' }}">
                                    <i class="fas fa-hourglass-half text-[10px] mr-1"></i>{{ $inv->due_at->format('d M H:i') }}
                                </div>
                                <div class="text-[11px] text-gray-400">
                                    @if ($isOverdue) lewat {{ abs($diff) }} jam yg lalu
                                    @else dalam {{ $inv->due_at->diffForHumans(['parts'=>1]) }}
                                    @endif
                                </div>
                            @else
                            @php $displayDue = $inv->pending_due_date ?? $inv->due_date; @endphp
                            <span class="{{ $inv->due_date < now() && !in_array($inv->status, ['paid','cancelled','temporarily_off']) ? 'text-red-600 font-medium' : 'text-gray-500' }}">
                                {{ \Carbon\Carbon::parse($displayDue)->format('d M Y') }}
                            </span>
                            @endif
                        </td>
                        <td class="px-4 py-1">
                            @if($inv->status === 'temporarily_off')
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-purple-100 text-purple-700">Temporarily Off</span>
                            @else
                            <span class="badge-{{ $inv->status }}">{{ ucfirst($inv->status) }}</span>
                            @endif
                            @if($inv->has_titip)
                                @php $titipUnsettled = $inv->unsettled_titip_payment; $titipSettled = $inv->settled_titip_payment; @endphp
                                <div class="mt-1 flex flex-col items-start gap-1">
                                    {{-- Tombol Terima/Batalkan dipindah ke menu titik tiga; di sini cukup badge status. --}}
                                    @if($titipUnsettled)
                                    <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded-full text-[10px] font-semibold bg-amber-100 text-amber-700"
                                          @if($titipUnsettled->titip_by) title="Dititipkan oleh: {{ $titipUnsettled->titip_by }} — belum disetor" @endif>
                                        <i class="fas fa-hand-holding-dollar text-[9px]"></i> Titip · Belum Disetor
                                    </span>
                                    @elseif($titipSettled)
                                    <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded-full text-[10px] font-semibold bg-emerald-100 text-emerald-700"
                                          @if($titipSettled->titip_settled_at) title="Disetor {{ $titipSettled->titip_settled_at->format('d M Y H:i') }}" @endif>
                                        <i class="fas fa-check text-[9px]"></i> Titip · Sudah Disetor
                                    </span>
                                    @endif
                                </div>
                            @endif
                        </td>
                        <td class="px-4 py-1">
                            @if($inv->payment_method)
                            @php $dokuPay = $inv->payment_method === 'doku' ? $inv->payments->where('method','doku')->first() : null; @endphp
                            <div class="text-xs font-medium text-gray-700">{{ ucfirst($inv->payment_method) }}</div>
                            @if($dokuPay?->gateway)
                            <div class="text-xs text-gray-400">{{ $dokuPay->gateway }}</div>
                            @endif
                            @if($inv->paid_at)
                            <div class="text-[11px] text-gray-400 mt-0.5">{{ $inv->paid_at->format('d M Y H:i') }}</div>
                            @endif
                            @else
                            <span class="text-xs text-gray-300">—</span>
                            @endif
                        </td>
                        <td class="px-4 py-1 text-center">
                            @if($inv->wa_notified_at)
                            <button type="button"
                                onclick="openResendWa('{{ route('invoices.send-wa', $inv) }}','{{ $inv->invoice_number }}','{{ $inv->wa_notified_at->format('d M Y H:i') }}','{{ in_array($inv->status, ['paid','verified']) ? 'confirm' : 'invoice' }}')"
                                title="WA terkirim {{ $inv->wa_notified_at->format('d M Y H:i') }} — klik untuk kirim ulang"
                                class="text-green-500 hover:text-green-700 transition-colors relative group">
                                <i class="fab fa-whatsapp text-base"></i>
                                <span class="absolute -top-1 -right-1 w-2 h-2 bg-green-400 rounded-full"></span>
                            </button>
                            @elseif($inv->customer->whatsapp_number)
                            <button type="button"
                                onclick="openResendWa('{{ route('invoices.send-wa', $inv) }}','{{ $inv->invoice_number }}',null,'{{ in_array($inv->status, ['paid','verified']) ? 'confirm' : 'invoice' }}')"
                                title="Kirim WA sekarang"
                                class="text-gray-300 hover:text-green-500 transition-colors">
                                <i class="fab fa-whatsapp text-base"></i>
                            </button>
                            @else
                            <span title="Tidak ada nomor WA">
                                <i class="fab fa-whatsapp text-gray-200 text-base"></i>
                            </span>
                            @endif
                        </td>
                        <td class="px-4 py-1">
                            <button type="button"
                                class="inv-menu-btn w-8 h-8 flex items-center justify-center rounded-full bg-blue-100 text-blue-600 hover:bg-blue-200 transition-colors"
                                data-id="{{ $inv->id }}"
                                data-detail="{{ $kemitraanMode ? route('kemitraan.invoices.show', $inv) : ($inv->is_manual ? route('invoices.manual.show', $inv) : route('invoices.show', $inv)) }}"
                                data-status="{{ $inv->status }}"
                                data-number="{{ $inv->invoice_number }}"
                                data-pay="{{ in_array($inv->status, ['unpaid','partial','overdue']) ? ($kemitraanMode ? route('kemitraan.invoices.show', $inv) : ($inv->is_manual ? route('invoices.manual.show', $inv) : route('invoices.show', $inv))) : '' }}"
                                data-print="{{ $inv->status !== 'temporarily_off' ? route('invoices.print', $inv) : '' }}"
                                data-pdf="{{ $inv->status !== 'temporarily_off' ? route('invoices.pdf', $inv) : '' }}"
                                data-pending-url="{{ in_array($inv->status, ['unpaid','overdue']) ? route('invoices.set-pending-due', $inv) : '' }}"
                                data-pending-date="{{ $inv->pending_due_date ? $inv->pending_due_date->format('Y-m-d') : '' }}"
                                data-pending-label="{{ $inv->pending_due_date ? 'Ubah Pending' : 'Set Pending' }}"
                                data-set-off="{{ !in_array($inv->status, ['temporarily_off','paid']) ? route('invoices.set-temporarily-off', $inv) : '' }}"
                                data-unset-off="{{ $inv->status === 'temporarily_off' ? route('invoices.unset-temporarily-off', $inv) : '' }}"
                                @if($inv->has_titip)
                                    @php $titipUnsettledKebab = $inv->unsettled_titip_payment; $titipSettledKebab = $inv->settled_titip_payment; @endphp
                                    @if($titipUnsettledKebab)
                                        data-titip-terima="{{ route('payments.terima-titip', $titipUnsettledKebab) }}"
                                        data-titip-by="{{ $titipUnsettledKebab->titip_by }}"
                                        data-titip-amount="{{ (float) $titipUnsettledKebab->amount }}"
                                    @elseif($titipSettledKebab)
                                        data-titip-batalkan="{{ route('payments.batalkan-titip', $titipSettledKebab) }}"
                                        data-titip-by="{{ $titipSettledKebab->titip_by }}"
                                        data-titip-amount="{{ (float) $titipSettledKebab->amount }}"
                                    @endif
                                @endif
                                data-csrf="{{ csrf_token() }}">
                                <i class="fas fa-ellipsis-v text-sm"></i>
                            </button>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td :colspan="$store.display.appMode === 'basic' ? 4 : ($store.display.showTax ? {{ $kemitraanMode ? 16 : 15 }} : {{ $kemitraanMode ? 13 : 12 }})" class="px-5 py-12 text-center">
                            <i class="fas fa-receipt text-gray-300 text-4xl mb-3 block"></i>
                            <p class="text-gray-500 text-sm">Tidak ada invoice ditemukan</p>
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($invoices->hasPages())
        <div class="px-5 py-4 border-t border-gray-100">{{ $invoices->links() }}</div>
        @endif
    </div>
    </form>

</div>

{{-- Global Invoice Row Dropdown --}}
<div id="inv-dropdown" style="display:none;position:fixed;z-index:9999;min-width:176px"
     class="bg-white rounded-xl shadow-xl border border-gray-100 py-1">
</div>

{{-- Modal Konfirmasi Kirim Ulang WA --}}
<div id="modal-resend-wa" class="hidden fixed inset-0 flex items-center justify-center p-4" style="z-index:99998;background:rgba(0,0,0,0.45)"
     onclick="if(event.target===this) closeResendWa()">
    <div id="modal-resend-wa-panel" style="background:#fff;border-radius:18px;box-shadow:0 25px 60px rgba(0,0,0,0.2);width:100%;max-width:380px;overflow:hidden;animation:dialogIn .2s ease">
        <div style="padding:28px 24px 20px;text-align:center">
            <div style="width:54px;height:54px;background:#f0fdf4;border-radius:50%;display:flex;align-items:center;justify-content:center;margin:0 auto 14px">
                <i class="fab fa-whatsapp" style="color:#16a34a;font-size:26px"></i>
            </div>
            <p id="resend-wa-title" style="font-size:15px;font-weight:700;color:#111827;margin:0 0 6px"></p>
            <p style="font-size:13px;color:#6b7280;margin:0 0 4px">Invoice <span id="resend-wa-number" style="font-weight:600;color:#111827"></span></p>
            <p id="resend-wa-time-wrap" style="font-size:12px;color:#9ca3af;margin:0 0 10px">Terakhir dikirim: <span id="resend-wa-time"></span></p>
            <div id="resend-wa-badge" style="display:inline-flex;align-items:center;gap:6px;padding:6px 14px;border-radius:999px;font-size:12px;font-weight:600;margin-bottom:4px"></div>
        </div>
        <div style="display:flex;gap:10px;padding:0 24px 24px">
            <button type="button" onclick="closeResendWa()"
                    style="flex:1;background:#f3f4f6;color:#374151;padding:10px 16px;border-radius:10px;border:none;cursor:pointer;font-size:13px;font-weight:500"
                    onmouseover="this.style.background='#e5e7eb'" onmouseout="this.style.background='#f3f4f6'">Batal</button>
            <button type="button" id="resend-wa-confirm"
                    style="flex:1;background:#16a34a;color:#fff;padding:10px 16px;border-radius:10px;border:none;cursor:pointer;font-size:13px;font-weight:600"
                    onmouseover="this.style.background='#15803d'" onmouseout="this.style.background='#16a34a'">
                <i class="fab fa-whatsapp" style="margin-right:6px"></i>Kirim Ulang
            </button>
        </div>
    </div>
</div>

{{-- Modal Pending Jatuh Tempo --}}
<div id="modal-pending-due" class="hidden fixed inset-0 flex items-center justify-center p-4" style="z-index:99998;background:rgba(0,0,0,0.45)"
     onclick="if(event.target===this) closePendingModal()">
    <div id="modal-pending-due-panel" style="background:#fff;border-radius:18px;box-shadow:0 25px 60px rgba(0,0,0,0.2);width:100%;max-width:380px;overflow:hidden;animation:dialogIn .2s ease">
        <form id="form-pending-due" method="POST">
            @csrf
            <div style="padding:28px 24px 20px;text-align:center">
                <div style="width:54px;height:54px;background:#eff6ff;border-radius:50%;display:flex;align-items:center;justify-content:center;margin:0 auto 14px">
                    <i class="fas fa-clock" style="color:#2563eb;font-size:22px"></i>
                </div>
                <p style="font-size:15px;font-weight:700;color:#111827;margin:0 0 4px">Pending Jatuh Tempo</p>
                <p style="font-size:13px;color:#6b7280;margin:0 0 20px;line-height:1.5">Pilih tanggal baru untuk menunda jatuh tempo tagihan ini.</p>
                <div style="text-align:left;margin-bottom:4px">
                    <label style="display:block;font-size:12px;font-weight:600;color:#374151;margin-bottom:6px">Dipending Hingga Tanggal</label>
                    <input type="date" name="pending_due_date" id="input-pending-due-date"
                           min="{{ now()->addDay()->format('Y-m-d') }}"
                           style="width:100%;padding:10px 14px;border:1.5px solid #d1d5db;border-radius:10px;font-size:13px;outline:none;box-sizing:border-box;color:#111827"
                           onfocus="this.style.borderColor='#2563eb'" onblur="this.style.borderColor='#d1d5db'">
                </div>
            </div>
            <div style="display:flex;gap:10px;padding:0 24px 24px">
                <button type="button" onclick="closePendingModal()"
                        style="flex:1;background:#f3f4f6;color:#374151;padding:10px 16px;border-radius:10px;border:none;cursor:pointer;font-size:13px;font-weight:500"
                        onmouseover="this.style.background='#e5e7eb'" onmouseout="this.style.background='#f3f4f6'">Batal</button>
                <button type="submit"
                        style="flex:1;background:#2563eb;color:#fff;padding:10px 16px;border-radius:10px;border:none;cursor:pointer;font-size:13px;font-weight:600"
                        onmouseover="this.style.background='#1d4ed8'" onmouseout="this.style.background='#2563eb'">
                    <i class="fas fa-save" style="margin-right:6px"></i>Simpan
                </button>
            </div>
        </form>
    </div>
</div>

{{-- Modal Terima Uang Titip --}}
<div id="modal-terima-titip" class="hidden fixed inset-0 flex items-center justify-center p-4" style="z-index:99998;background:rgba(0,0,0,0.45)"
     onclick="if(event.target===this) closeTitipModal('terima')">
    <div style="background:#fff;border-radius:18px;box-shadow:0 25px 60px rgba(0,0,0,0.2);width:100%;max-width:380px;overflow:hidden;animation:dialogIn .2s ease">
        <form id="form-terima-titip" method="POST">
            @csrf
            <div style="padding:28px 24px 20px;text-align:center">
                <div style="width:54px;height:54px;background:#ecfdf5;border-radius:50%;display:flex;align-items:center;justify-content:center;margin:0 auto 14px">
                    <i class="fas fa-hand-holding-dollar" style="color:#059669;font-size:22px"></i>
                </div>
                <p style="font-size:15px;font-weight:700;color:#111827;margin:0 0 4px">Terima Uang Titipan</p>
                <p style="font-size:13px;color:#6b7280;margin:0;line-height:1.5">Konfirmasi uang titipan untuk <span id="terima-titip-inv" style="font-weight:600;color:#111827"></span><span id="terima-titip-by"></span> sebesar <span id="terima-titip-amount" style="font-weight:600;color:#111827"></span> sudah <b>diterima/disetor ke kantor</b>.</p>
            </div>
            <div style="padding:0 24px 4px;text-align:left">
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Metode Terima</label>
                <select name="settle_method" id="settle-method" onchange="onSettleMethodChange()"
                        class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-emerald-500 bg-white">
                    <option value="cash">Cash / Tunai</option>
                    @foreach(($bankAccounts ?? collect()) as $ba)
                    <option value="transfer" data-bank="{{ $ba->bank_type }} — {{ $ba->account_number }} a/n {{ $ba->account_name }}">
                        Transfer: {{ $ba->bank_type }} — {{ $ba->account_number }} ({{ $ba->account_name }})
                    </option>
                    @endforeach
                </select>
                <input type="hidden" name="settle_bank_info" id="settle-bank-info">
            </div>
            <div style="display:flex;gap:10px;padding:16px 24px 24px">
                <button type="button" onclick="closeTitipModal('terima')"
                        style="flex:1;background:#f3f4f6;color:#374151;padding:10px 16px;border-radius:10px;border:none;cursor:pointer;font-size:13px;font-weight:500"
                        onmouseover="this.style.background='#e5e7eb'" onmouseout="this.style.background='#f3f4f6'">Batal</button>
                <button type="submit"
                        style="flex:1;background:#059669;color:#fff;padding:10px 16px;border-radius:10px;border:none;cursor:pointer;font-size:13px;font-weight:600"
                        onmouseover="this.style.background='#047857'" onmouseout="this.style.background='#059669'">
                    <i class="fas fa-check" style="margin-right:6px"></i>Terima Uang
                </button>
            </div>
        </form>
    </div>
</div>

{{-- Modal Batalkan Terima Uang Titip --}}
<div id="modal-batalkan-titip" class="hidden fixed inset-0 flex items-center justify-center p-4" style="z-index:99998;background:rgba(0,0,0,0.45)"
     onclick="if(event.target===this) closeTitipModal('batalkan')">
    <div style="background:#fff;border-radius:18px;box-shadow:0 25px 60px rgba(0,0,0,0.2);width:100%;max-width:380px;overflow:hidden;animation:dialogIn .2s ease">
        <form id="form-batalkan-titip" method="POST">
            @csrf
            <div style="padding:28px 24px 20px;text-align:center">
                <div style="width:54px;height:54px;background:#fffbeb;border-radius:50%;display:flex;align-items:center;justify-content:center;margin:0 auto 14px">
                    <i class="fas fa-rotate-left" style="color:#d97706;font-size:22px"></i>
                </div>
                <p style="font-size:15px;font-weight:700;color:#111827;margin:0 0 4px">Batalkan Terima Uang</p>
                <p style="font-size:13px;color:#6b7280;margin:0;line-height:1.5">Batalkan setoran titipan untuk <span id="batalkan-titip-inv" style="font-weight:600;color:#111827"></span><span id="batalkan-titip-by"></span> sebesar <span id="batalkan-titip-amount" style="font-weight:600;color:#111827"></span>. Status akan kembali ke <b>belum disetor</b>.</p>
            </div>
            <div style="display:flex;gap:10px;padding:0 24px 24px">
                <button type="button" onclick="closeTitipModal('batalkan')"
                        style="flex:1;background:#f3f4f6;color:#374151;padding:10px 16px;border-radius:10px;border:none;cursor:pointer;font-size:13px;font-weight:500"
                        onmouseover="this.style.background='#e5e7eb'" onmouseout="this.style.background='#f3f4f6'">Batal</button>
                <button type="submit"
                        style="flex:1;background:#d97706;color:#fff;padding:10px 16px;border-radius:10px;border:none;cursor:pointer;font-size:13px;font-weight:600"
                        onmouseover="this.style.background='#b45309'" onmouseout="this.style.background='#d97706'">
                    <i class="fas fa-rotate-left" style="margin-right:6px"></i>Ya, Batalkan
                </button>
            </div>
        </form>
    </div>
</div>

{{-- Modal Bulk Generate --}}
<div id="modal-bulk-generate" class="hidden fixed inset-0 flex items-center justify-center p-4" style="z-index:99998;background:rgba(0,0,0,0.5)"
     onclick="if(event.target===this) closeBulkGenerateModal()">
    <div id="modal-bulk-generate-panel" style="background:#fff;border-radius:20px;box-shadow:0 25px 60px rgba(0,0,0,0.2);width:100%;max-width:460px;overflow:hidden;animation:dialogIn .2s ease">

        {{-- Header --}}
        <div style="padding:24px 24px 0;display:flex;align-items:center;justify-content:space-between">
            <div style="display:flex;align-items:center;gap:12px">
                <div style="width:44px;height:44px;background:#eff6ff;border-radius:12px;display:flex;align-items:center;justify-content:center;flex-shrink:0">
                    <i class="fas fa-magic" style="color:#2563eb;font-size:18px"></i>
                </div>
                <div>
                    <p style="font-size:16px;font-weight:700;color:#111827;margin:0">Bulk Generate</p>
                    <p style="font-size:12px;color:#6b7280;margin:0">Generate invoice & kirim notifikasi massal</p>
                </div>
            </div>
            <button onclick="closeBulkGenerateModal()"
                    style="width:32px;height:32px;border-radius:8px;border:none;background:#f3f4f6;color:#6b7280;cursor:pointer;display:flex;align-items:center;justify-content:center;flex-shrink:0"
                    onmouseover="this.style.background='#e5e7eb'" onmouseout="this.style.background='#f3f4f6'">
                <i class="fas fa-times text-sm"></i>
            </button>
        </div>

        <div style="padding:20px 24px 24px;display:flex;flex-direction:column;gap:16px">

            {{-- Section 1: Generate Invoice --}}
            <div style="background:#f8faff;border:1.5px solid #dbeafe;border-radius:14px;padding:18px">
                <p style="font-size:13px;font-weight:700;color:#1e40af;margin:0 0 14px;display:flex;align-items:center;gap:8px">
                    <i class="fas fa-file-invoice" style="color:#3b82f6"></i> Generate Invoice Massal
                </p>
                <form method="POST" action="{{ $kemitraanMode ? route('kemitraan.invoices.bulk-generate') : route('invoices.bulk-generate') }}">
                    @csrf
                    @if($kemitraanMode)
                    <div style="margin-bottom:10px">
                        <label style="display:block;font-size:11px;font-weight:600;color:#374151;margin-bottom:5px;text-transform:uppercase;letter-spacing:.4px">Reseller</label>
                        <select name="reseller_id" style="width:100%;padding:9px 12px;border:1.5px solid #d1d5db;border-radius:9px;font-size:13px;background:#fff;color:#111827;outline:none;box-sizing:border-box">
                            <option value="">— Semua Reseller —</option>
                            @foreach(($resellers ?? []) as $r)
                            <option value="{{ $r->id }}">{{ $r->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    @endif
                    <div style="margin-bottom:12px">
                        <label style="display:block;font-size:11px;font-weight:600;color:#374151;margin-bottom:5px;text-transform:uppercase;letter-spacing:.4px">Bulan & Tahun</label>
                        <input type="month" name="month" value="{{ now()->format('Y-m') }}"
                               style="width:100%;padding:9px 12px;border:1.5px solid #d1d5db;border-radius:9px;font-size:13px;color:#111827;outline:none;box-sizing:border-box"
                               onfocus="this.style.borderColor='#3b82f6'" onblur="this.style.borderColor='#d1d5db'">
                    </div>
                    @unless($kemitraanMode)
                    {{-- Filter wilayah: semua zona / zona tertentu / per regional --}}
                    <div style="margin-bottom:12px">
                        <label style="display:block;font-size:11px;font-weight:600;color:#374151;margin-bottom:5px;text-transform:uppercase;letter-spacing:.4px">Filter Wilayah</label>
                        <select name="area_scope" id="bulk-area-scope" onchange="bulkAreaScopeChange()" data-no-search
                                style="width:100%;padding:9px 12px;border:1.5px solid #d1d5db;border-radius:9px;font-size:13px;background:#fff;color:#111827;outline:none;box-sizing:border-box">
                            <option value="all">Semua Zona</option>
                            <option value="zone">Zona Tertentu</option>
                            <option value="regional">Per Regional</option>
                        </select>
                    </div>
                    <div id="bulk-zone-wrap" style="display:none;margin-bottom:12px">
                        <label style="display:block;font-size:11px;font-weight:600;color:#374151;margin-bottom:5px;text-transform:uppercase;letter-spacing:.4px">Pilih Zona <span style="color:#9ca3af;font-weight:500;text-transform:none">(bisa lebih dari satu)</span></label>
                        <div style="max-height:150px;overflow-y:auto;border:1.5px solid #d1d5db;border-radius:9px;padding:8px">
                            @forelse($zones as $z)
                            <label style="display:flex;align-items:center;gap:8px;font-size:13px;padding:3px 2px;cursor:pointer;color:#111827">
                                <input type="checkbox" name="zone_ids[]" value="{{ $z->id }}"> {{ $z->name }}
                            </label>
                            @empty
                            <p style="font-size:12px;color:#9ca3af;margin:0">Belum ada zona.</p>
                            @endforelse
                        </div>
                    </div>
                    <div id="bulk-regional-wrap" style="display:none;margin-bottom:12px">
                        <label style="display:block;font-size:11px;font-weight:600;color:#374151;margin-bottom:5px;text-transform:uppercase;letter-spacing:.4px">Pilih Regional</label>
                        <select name="regional_id"
                                style="width:100%;padding:9px 12px;border:1.5px solid #d1d5db;border-radius:9px;font-size:13px;background:#fff;color:#111827;outline:none;box-sizing:border-box">
                            <option value="">— Pilih Regional —</option>
                            @foreach(($regionals ?? []) as $rg)
                            <option value="{{ $rg->id }}">{{ $rg->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    @endunless
                    <div style="margin-bottom:12px">
                        <label style="display:block;font-size:11px;font-weight:600;color:#374151;margin-bottom:5px;text-transform:uppercase;letter-spacing:.4px">Mode</label>
                        <select name="send_wa" id="bulk-generate-mode" onchange="updateBulkGenerateBtn()"
                                style="width:100%;padding:9px 12px;border:1.5px solid #d1d5db;border-radius:9px;font-size:13px;background:#fff;color:#111827;outline:none;box-sizing:border-box">
                            <option value="1">Generate &amp; Kirim WA</option>
                            <option value="0">Generate saja (tanpa kirim WA)</option>
                        </select>
                    </div>
                    <p style="font-size:11px;color:#6b7280;margin:0 0 12px;line-height:1.6">
                        {{ $kemitraanMode ? 'Hanya pelanggan reseller. Harga otomatis pakai harga reseller jika ada. ' : 'Invoice dibuat untuk seluruh pelanggan aktif. ' }}Pilih "Generate saja" jika tidak ingin mengirim notifikasi WA — bisa di-resend kapan saja lewat menu di bawah.
                    </p>
                    <button type="submit" id="bulk-generate-btn"
                            style="width:100%;padding:10px 16px;background:#2563eb;color:#fff;border:none;border-radius:9px;font-size:13px;font-weight:600;cursor:pointer;display:flex;align-items:center;justify-content:center;gap:8px"
                            onmouseover="this.style.background='#1d4ed8'" onmouseout="this.style.background='#2563eb'">
                        <i class="fas fa-file-invoice"></i>
                        <span id="bulk-generate-btn-label">{{ $kemitraanMode ? 'Generate Invoice Reseller & Kirim WA' : 'Generate & Kirim WA' }}</span>
                    </button>
                </form>
            </div>

            {{-- Section 2: Resend WA --}}
            <div style="background:#f0fdf4;border:1.5px solid #bbf7d0;border-radius:14px;padding:18px">
                <p style="font-size:13px;font-weight:700;color:#14532d;margin:0 0 14px;display:flex;align-items:center;gap:8px">
                    <i class="fab fa-whatsapp" style="color:#16a34a"></i> Resend WA yang Terlewat
                </p>
                <form method="POST" action="{{ route('invoices.resend-wa-bulk') }}">
                    @csrf
                    {{-- Scope filter sesuai context halaman: invoice reseller / invoice ISP. --}}
                    <input type="hidden" name="scope" value="{{ ($kemitraanMode ?? false) ? 'reseller' : 'isp' }}">
                    <div style="margin-bottom:12px">
                        <label style="display:block;font-size:11px;font-weight:600;color:#374151;margin-bottom:5px;text-transform:uppercase;letter-spacing:.4px">Bulan & Tahun</label>
                        <input type="month" name="month" value="{{ now()->format('Y-m') }}"
                               style="width:100%;padding:9px 12px;border:1.5px solid #d1d5db;border-radius:9px;font-size:13px;color:#111827;outline:none;box-sizing:border-box"
                               onfocus="this.style.borderColor='#16a34a'" onblur="this.style.borderColor='#d1d5db'">
                    </div>
                    @if(!($kemitraanMode ?? false) && !empty($zones))
                    {{-- Filter zona (dropdown searchable, multi-pilih): kirim WA HANYA ke pelanggan
                         pada zona terpilih. Kosong = semua zona. --}}
                    <div style="margin-bottom:12px;position:relative" id="resend-wa-zone-wrap">
                        <label style="display:block;font-size:11px;font-weight:600;color:#374151;margin-bottom:5px;text-transform:uppercase;letter-spacing:.4px">Zona <span style="color:#9ca3af;font-weight:500;text-transform:none">(opsional)</span></label>
                        {{-- Trigger dropdown --}}
                        <button type="button" id="resend-wa-zone-trigger" onclick="resendWaToggleZoneDD()"
                                style="width:100%;padding:9px 12px;border:1.5px solid #d1d5db;border-radius:9px;font-size:13px;color:#111827;background:#fff;text-align:left;cursor:pointer;display:flex;align-items:center;justify-content:space-between;gap:8px;box-sizing:border-box">
                            <span id="resend-wa-zone-label" style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap">Semua zona</span>
                            <i class="fas fa-chevron-down" style="color:#9ca3af;font-size:11px;flex-shrink:0"></i>
                        </button>
                        {{-- Panel dropdown --}}
                        <div id="resend-wa-zone-dd" class="hidden"
                             style="position:absolute;left:0;right:0;top:100%;margin-top:4px;z-index:50;background:#fff;border:1.5px solid #d1d5db;border-radius:10px;box-shadow:0 12px 30px rgba(0,0,0,.12);overflow:hidden">
                            <div style="padding:8px 8px 6px;border-bottom:1px solid #f3f4f6">
                                <input type="text" placeholder="Cari zona…" oninput="resendWaFilterZones(this.value)"
                                       style="width:100%;padding:7px 10px;border:1.5px solid #e5e7eb;border-radius:8px;font-size:12px;color:#111827;outline:none;box-sizing:border-box"
                                       onfocus="this.style.borderColor='#16a34a'" onblur="this.style.borderColor='#e5e7eb'">
                                <label style="display:inline-flex;align-items:center;gap:5px;font-size:11px;font-weight:500;color:#16a34a;cursor:pointer;margin-top:7px">
                                    <input type="checkbox" id="resend-wa-zone-all" onchange="resendWaToggleAllZones(this.checked)" style="width:14px;height:14px;accent-color:#16a34a"> Pilih semua
                                </label>
                            </div>
                            <div id="resend-wa-zone-list" style="max-height:180px;overflow-y:auto;padding:4px 8px 8px">
                                @foreach($zones->whereNull('reseller_id') as $z)
                                <label class="resend-wa-zone-item" data-name="{{ strtolower($z->name) }}"
                                       style="display:flex;align-items:center;gap:8px;padding:5px 2px;font-size:13px;color:#374151;cursor:pointer">
                                    <input type="checkbox" name="zone_ids[]" value="{{ $z->id }}" class="resend-wa-zone-cb" onchange="resendWaUpdateZoneLabel()" style="width:15px;height:15px;accent-color:#16a34a">
                                    <span>{{ $z->name }}</span>
                                </label>
                                @endforeach
                            </div>
                        </div>
                        <p style="font-size:10.5px;color:#9ca3af;margin:5px 0 0">Kosongkan untuk kirim ke semua zona.</p>
                    </div>
                    @endif
                    @if(($kemitraanMode ?? false) && !empty($resellers))
                    <div style="margin-bottom:12px">
                        <label style="display:block;font-size:11px;font-weight:600;color:#374151;margin-bottom:5px;text-transform:uppercase;letter-spacing:.4px">Reseller <span style="color:#9ca3af;font-weight:500;text-transform:none">(opsional)</span></label>
                        <select name="reseller_id"
                                style="width:100%;padding:9px 12px;border:1.5px solid #d1d5db;border-radius:9px;font-size:13px;color:#111827;outline:none;box-sizing:border-box;background:#fff"
                                onfocus="this.style.borderColor='#16a34a'" onblur="this.style.borderColor='#d1d5db'">
                            <option value="">— Semua Reseller —</option>
                            @foreach($resellers as $rs)
                            <option value="{{ $rs->id }}" @selected(request('reseller_id') == $rs->id)>{{ $rs->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    @endif
                    <p style="font-size:11px;color:#6b7280;margin:0 0 12px;line-height:1.6">
                        Hanya mengirim ke invoice yang belum ternotifikasi WA bulan tersebut.
                    </p>
                    <button type="submit"
                            style="width:100%;padding:10px 16px;background:#16a34a;color:#fff;border:none;border-radius:9px;font-size:13px;font-weight:600;cursor:pointer;display:flex;align-items:center;justify-content:center;gap:8px"
                            onmouseover="this.style.background='#15803d'" onmouseout="this.style.background='#16a34a'">
                        <i class="fab fa-whatsapp"></i> Resend WhatsApp
                    </button>
                </form>
            </div>

        </div>
    </div>
</div>

{{-- ═══ Modal Bayar (iframe ke halaman detail invoice) ═════════════════════ --}}
{{-- Modal di-pin ke document.body via JS untuk hindari stacking-context parent (transform/filter) --}}
<div id="pay-modal" class="hidden"
     style="position:fixed; inset:0; z-index:2147483647; background:rgba(0,0,0,.65); backdrop-filter: blur(2px);"
     onclick="if(event.target===this) closePayModal()">
    <div style="position:fixed; inset:0; display:flex; align-items:center; justify-content:center; padding:16px;">
        <div class="bg-white rounded-xl shadow-2xl flex flex-col overflow-hidden"
             style="width:95vw; max-width:1400px; height:92vh; max-height:92vh;">
            {{-- Header --}}
            <div class="px-5 py-3 border-b border-gray-200 flex items-center justify-between bg-gradient-to-r from-blue-50 to-green-50 shrink-0">
                <div class="flex items-center gap-2.5">
                    <div class="w-8 h-8 rounded-lg bg-green-100 flex items-center justify-center">
                        <i class="fas fa-money-bill-wave text-green-600 text-sm"></i>
                    </div>
                    <div>
                        <h3 class="font-bold text-gray-800 text-sm leading-none">Bayar Invoice</h3>
                        <p id="pay-modal-invoice" class="text-xs text-gray-500 mt-0.5 font-mono"></p>
                    </div>
                </div>
                <div class="flex items-center gap-2">
                    <a id="pay-modal-open-new" href="#" target="_blank"
                       class="px-3 py-1.5 text-xs text-gray-600 hover:bg-white border border-gray-300 rounded-lg inline-flex items-center gap-1.5"
                       title="Buka di tab baru">
                        <i class="fas fa-external-link-alt"></i> Buka Tab Baru
                    </a>
                    <button type="button" onclick="closePayModal()"
                            class="w-8 h-8 rounded-lg text-gray-400 hover:bg-white hover:text-red-600 flex items-center justify-center transition-colors">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
            </div>

            {{-- Iframe body --}}
            <div class="flex-1 relative bg-gray-50 min-h-0">
                <div id="pay-modal-loading" class="absolute inset-0 flex items-center justify-center bg-white">
                    <div class="text-center">
                        <i class="fas fa-spinner fa-spin text-3xl text-gray-400 mb-2"></i>
                        <p class="text-sm text-gray-500">Memuat detail invoice…</p>
                    </div>
                </div>
                <iframe id="pay-modal-frame" src="about:blank" class="w-full h-full border-0" onload="document.getElementById('pay-modal-loading').style.display='none'"></iframe>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
// ── Resend WA: dropdown zona searchable (multi-pilih) ─────────────────
function resendWaToggleZoneDD() {
    document.getElementById('resend-wa-zone-dd')?.classList.toggle('hidden');
}
// Tutup dropdown saat klik di luar wrapper.
document.addEventListener('click', function(e) {
    const wrap = document.getElementById('resend-wa-zone-wrap');
    if (wrap && !wrap.contains(e.target)) {
        document.getElementById('resend-wa-zone-dd')?.classList.add('hidden');
    }
});
function resendWaToggleAllZones(checked) {
    document.querySelectorAll('#resend-wa-zone-list .resend-wa-zone-item').forEach(item => {
        if (item.style.display === 'none') return; // hormati hasil pencarian
        const cb = item.querySelector('.resend-wa-zone-cb');
        if (cb) cb.checked = checked;
    });
    resendWaUpdateZoneLabel();
}
function resendWaFilterZones(term) {
    const q = (term || '').toLowerCase().trim();
    document.querySelectorAll('#resend-wa-zone-list .resend-wa-zone-item').forEach(item => {
        item.style.display = (!q || (item.dataset.name || '').includes(q)) ? '' : 'none';
    });
}
// Perbarui teks trigger sesuai jumlah zona tercentang.
function resendWaUpdateZoneLabel() {
    const checked = [...document.querySelectorAll('#resend-wa-zone-list .resend-wa-zone-cb:checked')];
    const label = document.getElementById('resend-wa-zone-label');
    if (!label) return;
    if (checked.length === 0) {
        label.textContent = 'Semua zona';
    } else if (checked.length === 1) {
        label.textContent = checked[0].closest('.resend-wa-zone-item').querySelector('span').textContent.trim();
    } else {
        label.textContent = checked.length + ' zona dipilih';
    }
}

// ── Pay modal (iframe ke detail invoice) ──────────────────────────────
let _payModalOpened = false;
// Pindahkan modal ke body untuk lepas dari ancestor yg punya transform/filter
// (stacking context yang membatasi z-index walaupun sudah maksimum).
(function relocatePayModal() {
    const modal = document.getElementById('pay-modal');
    if (modal && modal.parentNode !== document.body) {
        document.body.appendChild(modal);
    }
})();

function openPayModal(url, invoiceNumber) {
    _payModalOpened = true;
    const modal  = document.getElementById('pay-modal');
    const frame  = document.getElementById('pay-modal-frame');
    const load   = document.getElementById('pay-modal-loading');
    // Tambah ?modal=1 supaya halaman detail render dalam mode minimal (tanpa sidebar/topbar)
    const modalUrl = url + (url.includes('?') ? '&' : '?') + 'modal=1';
    document.getElementById('pay-modal-invoice').textContent = invoiceNumber || '';
    document.getElementById('pay-modal-open-new').href = url; // buka tab baru pakai URL normal
    load.style.display = 'flex';
    frame.src = modalUrl;
    modal.classList.remove('hidden');
    document.body.style.overflow = 'hidden';
}
function closePayModal() {
    document.getElementById('pay-modal').classList.add('hidden');
    document.getElementById('pay-modal-frame').src = 'about:blank';
    document.body.style.overflow = '';
    // Reload halaman supaya status invoice ter-update kalau ada pembayaran masuk
    if (_payModalOpened) {
        _payModalOpened = false;
        setTimeout(() => window.location.reload(), 100);
    }
}
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape' && !document.getElementById('pay-modal').classList.contains('hidden')) {
        closePayModal();
    }
});

// ── Invoice row dropdown ──────────────────────────────────────────────
(function () {
    const dropdown = document.getElementById('inv-dropdown');
    let activeBtn = null;

    function closeMenu() {
        dropdown.style.display = 'none';
        activeBtn = null;
    }

    function openMenu(btn) {
        const d = btn.dataset;
        let html = '';

        html += `<a href="${d.detail}" class="flex items-center gap-2.5 px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">
                    <i class="fas fa-eye w-4 text-blue-500"></i> Detail</a>`;

        if (d.pay) {
            html += `<button type="button" onclick="openPayModal('${d.pay}','${d.number}');closeInvMenu()"
                        class="w-full flex items-center gap-2.5 px-4 py-2 text-sm text-green-700 hover:bg-green-50">
                        <i class="fas fa-money-bill-wave w-4 text-green-500"></i> Bayar</button>`;
        }

        if (d.print) {
            html += `<a href="${d.print}" target="_blank" class="flex items-center gap-2.5 px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">
                        <i class="fas fa-print w-4 text-green-500"></i> Cetak</a>`;
        }
        if (d.pdf) {
            html += `<a href="${d.pdf}" class="flex items-center gap-2.5 px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">
                        <i class="fas fa-file-pdf w-4 text-red-500"></i> Export PDF</a>`;
        }

        if (d.pendingUrl) {
            html += `<div class="my-1 border-t border-gray-100"></div>
                     <button type="button" onclick="openPendingModal('${d.id}','${d.pendingUrl}','${d.pendingDate}');closeInvMenu()"
                        class="w-full flex items-center gap-2.5 px-4 py-2 text-sm text-blue-600 hover:bg-blue-50">
                        <i class="fas fa-clock w-4"></i> ${d.pendingLabel}</button>`;
        }

        // Titip bayar: Terima Uang (belum disetor) / Batalkan Terima Uang (sudah disetor)
        if (d.titipTerima) {
            const by = (d.titipBy || '').replace(/'/g, "\\'");
            html += `<div class="my-1 border-t border-gray-100"></div>
                     <button type="button" onclick="openTerimaTitip('${d.titipTerima}','${by}','${d.number}',${Number(d.titipAmount) || 0});closeInvMenu()"
                        class="w-full flex items-center gap-2.5 px-4 py-2 text-sm text-emerald-700 hover:bg-emerald-50">
                        <i class="fas fa-hand-holding-dollar w-4 text-emerald-500"></i> Terima Uang</button>`;
        } else if (d.titipBatalkan) {
            const by = (d.titipBy || '').replace(/'/g, "\\'");
            html += `<div class="my-1 border-t border-gray-100"></div>
                     <button type="button" onclick="openBatalkanTitip('${d.titipBatalkan}','${by}','${d.number}',${Number(d.titipAmount) || 0});closeInvMenu()"
                        class="w-full flex items-center gap-2.5 px-4 py-2 text-sm text-amber-700 hover:bg-amber-50">
                        <i class="fas fa-rotate-left w-4 text-amber-500"></i> Batalkan Terima Uang</button>`;
        }

        html += `<div class="my-1 border-t border-gray-100"></div>`;

        if (d.unsetOff) {
            html += `<button type="button"
                        onclick="submitForm('${d.unsetOff}','${d.csrf}');closeInvMenu()"
                        class="w-full flex items-center gap-2.5 px-4 py-2 text-sm text-green-600 hover:bg-green-50">
                        <i class="fas fa-play-circle w-4"></i> Aktifkan Kembali</button>`;
        } else if (d.setOff) {
            html += `<button type="button"
                        onclick="confirmDialog('Tandai invoice ${d.number} sebagai Temporarily Off?',function(){submitForm('${d.setOff}','${d.csrf}');closeInvMenu()})"
                        class="w-full flex items-center gap-2.5 px-4 py-2 text-sm text-purple-600 hover:bg-purple-50">
                        <i class="fas fa-pause-circle w-4"></i> Temporarily Off</button>`;
        }

        dropdown.innerHTML = html;

        // Ukur tinggi dropdown sebelum ditampilkan
        dropdown.style.visibility = 'hidden';
        dropdown.style.display = 'block';
        const dh = dropdown.offsetHeight;
        dropdown.style.visibility = '';

        const r   = btn.getBoundingClientRect();
        const dw  = 176;
        const spaceBelow = window.innerHeight - r.bottom;
        const spaceAbove = r.top;
        const top = (spaceBelow >= dh + 8 || spaceBelow >= spaceAbove)
            ? r.bottom + 4
            : r.top - dh - 4;
        const left = Math.max(8, Math.min(r.left + r.width / 2 - dw / 2, window.innerWidth - dw - 8));
        dropdown.style.top  = top  + 'px';
        dropdown.style.left = left + 'px';
    }

    document.querySelectorAll('.inv-menu-btn').forEach(btn => {
        btn.addEventListener('click', function (e) {
            e.stopPropagation();
            if (activeBtn === this) { closeMenu(); return; }
            activeBtn = this;
            openMenu(this);
        });
    });

    document.addEventListener('click', closeMenu);
    window.addEventListener('scroll', closeMenu, true);

    window.closeInvMenu = closeMenu;
}());

function submitForm(action, csrf) {
    const f = document.createElement('form');
    f.method = 'POST'; f.action = action;
    const t = document.createElement('input');
    t.type = 'hidden'; t.name = '_token'; t.value = csrf;
    f.appendChild(t); document.body.appendChild(f); f.submit();
}
// ─────────────────────────────────────────────────────────────────────

let _resendWaUrl = '';
let _resendCsrf  = '{{ csrf_token() }}';
function openResendWa(url, number, sentAt, tplType) {
    _resendWaUrl = url;
    document.getElementById('resend-wa-number').textContent = number;

    // Waktu terakhir kirim
    const timeWrap = document.getElementById('resend-wa-time-wrap');
    if (sentAt) {
        document.getElementById('resend-wa-time').textContent = sentAt;
        timeWrap.style.display = '';
    } else {
        timeWrap.style.display = 'none';
    }

    // Judul & badge template
    const title = document.getElementById('resend-wa-title');
    const badge = document.getElementById('resend-wa-badge');
    if (tplType === 'confirm') {
        title.textContent = sentAt ? 'Kirim Ulang WhatsApp?' : 'Kirim WhatsApp?';
        badge.innerHTML   = '<i class="fas fa-check-circle"></i> Template: Konfirmasi Pembayaran';
        badge.style.cssText += ';background:#f0fdf4;color:#16a34a;';
    } else {
        title.textContent = sentAt ? 'Kirim Ulang WhatsApp?' : 'Kirim WhatsApp?';
        badge.innerHTML   = '<i class="fas fa-file-invoice"></i> Template: Tagihan Invoice';
        badge.style.cssText += ';background:#eff6ff;color:#2563eb;';
    }

    document.getElementById('modal-resend-wa').classList.remove('hidden');
}
function closeResendWa() {
    document.getElementById('modal-resend-wa').classList.add('hidden');
}
document.getElementById('resend-wa-confirm').addEventListener('click', function() {
    closeResendWa();
    submitForm(_resendWaUrl, _resendCsrf);
});

function openPendingModal(id, url, currentDate) {
    document.getElementById('form-pending-due').action = url;
    document.getElementById('input-pending-due-date').value = currentDate || '';
    document.getElementById('modal-pending-due').classList.remove('hidden');
}
function closePendingModal() {
    document.getElementById('modal-pending-due').classList.add('hidden');
}
document.addEventListener('keydown', e => {
    if (e.key === 'Escape') { closePendingModal(); closeResendWa(); closeBulkGenerateModal(); closeTitipModal('terima'); closeTitipModal('batalkan'); }
});

function fmtTitipRupiah(n) {
    return 'Rp ' + (Number(n) || 0).toLocaleString('id-ID');
}
function onSettleMethodChange() {
    const sel  = document.getElementById('settle-method');
    const info = document.getElementById('settle-bank-info');
    if (!sel || !info) return;
    const opt = sel.options[sel.selectedIndex];
    info.value = (sel.value === 'transfer') ? (opt.getAttribute('data-bank') ?? '') : '';
}
function openTerimaTitip(url, by, invNumber, amount) {
    document.getElementById('form-terima-titip').action = url;
    document.getElementById('terima-titip-inv').textContent = invNumber || '';
    document.getElementById('terima-titip-by').textContent = by ? ' (dititipkan oleh ' + by + ')' : '';
    document.getElementById('terima-titip-amount').textContent = fmtTitipRupiah(amount);
    const sel = document.getElementById('settle-method');
    if (sel) { sel.selectedIndex = 0; onSettleMethodChange(); }
    document.getElementById('modal-terima-titip').classList.remove('hidden');
}
function openBatalkanTitip(url, by, invNumber, amount) {
    document.getElementById('form-batalkan-titip').action = url;
    document.getElementById('batalkan-titip-inv').textContent = invNumber || '';
    document.getElementById('batalkan-titip-by').textContent = by ? ' (dititipkan oleh ' + by + ')' : '';
    document.getElementById('batalkan-titip-amount').textContent = fmtTitipRupiah(amount);
    document.getElementById('modal-batalkan-titip').classList.remove('hidden');
}
function closeTitipModal(which) {
    document.getElementById(which === 'terima' ? 'modal-terima-titip' : 'modal-batalkan-titip').classList.add('hidden');
}

function openBulkGenerateModal()  { document.getElementById('modal-bulk-generate').classList.remove('hidden'); }
function closeBulkGenerateModal() { document.getElementById('modal-bulk-generate').classList.add('hidden'); }
// Toggle field wilayah: Semua Zona / Zona Tertentu / Per Regional.
function bulkAreaScopeChange() {
    var scope = document.getElementById('bulk-area-scope');
    if (!scope) return;
    var zoneWrap = document.getElementById('bulk-zone-wrap');
    var regWrap  = document.getElementById('bulk-regional-wrap');
    if (zoneWrap) zoneWrap.style.display = scope.value === 'zone'     ? 'block' : 'none';
    if (regWrap)  regWrap.style.display  = scope.value === 'regional' ? 'block' : 'none';
}
function updateBulkGenerateBtn() {
    const mode  = document.getElementById('bulk-generate-mode').value;
    const label = document.getElementById('bulk-generate-btn-label');
    const isKemitraan = {{ ($kemitraanMode ?? false) ? 'true' : 'false' }};
    if (mode === '0') {
        label.textContent = isKemitraan ? 'Generate Invoice Reseller' : 'Generate Invoice';
    } else {
        label.textContent = isKemitraan ? 'Generate Invoice Reseller & Kirim WA' : 'Generate & Kirim WA';
    }
}

function changePerPage(val) {
    const url = new URL(window.location);
    url.searchParams.set('per_page', val);
    url.searchParams.set('page', 1);
    window.location = url;
}
const checkAll = document.getElementById('check-all');
const rowChecks = document.querySelectorAll('.row-check');
const bulkActionsBar = document.getElementById('bulk-actions');
const bulkActionSelect = document.getElementById('bulk-action-select');
const bulkActionInput = document.getElementById('bulk-action-input');
const bulkForm = document.getElementById('bulk-form');
const countEl = document.getElementById('selected-count');
function updateBulkBar() {
    const checked = document.querySelectorAll('.row-check:checked').length;
    countEl.textContent = checked;
    bulkActionsBar.classList.toggle('hidden', checked === 0);
    bulkActionsBar.classList.toggle('inline-flex', checked > 0);
}
checkAll.addEventListener('change', function() { rowChecks.forEach(c => c.checked = this.checked); updateBulkBar(); });
rowChecks.forEach(c => c.addEventListener('change', function() { checkAll.checked = [...rowChecks].every(c => c.checked); updateBulkBar(); }));
document.getElementById('bulk-apply-btn').addEventListener('click', function() {
    const action = bulkActionSelect.value;
    if (!action) { alert('Pilih aksi terlebih dahulu.'); return; }
    const labels = { cancel: 'Batalkan', delete: 'Hapus' };
    confirmDialog(labels[action] + ' invoice yang dipilih?', function() {
        bulkActionInput.value = action;
        bulkForm.submit();
    });
});

// ── WA Bulk Progress Polling ──────────────────────────────────────────
(function () {
    const POLL_URL    = '{{ route("invoices.wa-progress") }}';
    const CLEAR_URL   = '{{ route("invoices.wa-progress.clear") }}';
    const CSRF        = '{{ csrf_token() }}';
    const banner      = document.getElementById('wa-progress-banner');
    const bar         = document.getElementById('wa-prog-bar');
    const label       = document.getElementById('wa-prog-label');
    const count       = document.getElementById('wa-prog-count');
    const sub         = document.getElementById('wa-prog-sub');
    const iconWrap    = document.getElementById('wa-prog-icon-wrap');
    const icon        = document.getElementById('wa-prog-icon');
    const dismiss     = document.getElementById('wa-prog-dismiss');
    const badges      = document.getElementById('wa-prog-badges');
    const sentBadge   = document.getElementById('wa-prog-sent-badge');
    const failedBadge = document.getElementById('wa-prog-failed-badge');
    const nophoneBadge= document.getElementById('wa-prog-nophone-badge');
    const queueBadge  = document.getElementById('wa-prog-queue-badge');
    let timer = null;

    function pct(sent, total) {
        return total > 0 ? Math.min(100, Math.round(sent / total * 100)) : 0;
    }

    function updateBadges(d) {
        const sent    = d.sent     ?? 0;
        const failed  = d.failed   ?? 0;
        const noPhone = d.no_phone ?? 0;
        const queue   = d.pending_jobs ?? 0;
        const anyBadge = sent > 0 || failed > 0 || noPhone > 0 || queue > 0;

        badges.classList.toggle('hidden', !anyBadge);
        document.getElementById('wa-prog-sent-num').textContent = sent;
        sentBadge.classList.toggle('hidden', sent === 0);

        document.getElementById('wa-prog-failed-num').textContent = failed;
        failedBadge.classList.toggle('hidden', failed === 0);

        document.getElementById('wa-prog-nophone-num').textContent = noPhone;
        nophoneBadge.classList.toggle('hidden', noPhone === 0);

        document.getElementById('wa-prog-queue-num').textContent = queue;
        queueBadge.classList.toggle('hidden', queue === 0);
    }

    function render(d) {
        if (d.status === 'idle') {
            banner.classList.add('hidden');
            clearInterval(timer);
            return;
        }
        banner.classList.remove('hidden');
        const processed = (d.sent ?? 0) + (d.failed ?? 0) + (d.no_phone ?? 0);
        const p = pct(processed, d.total);
        bar.style.width = p + '%';
        count.textContent = processed + ' / ' + d.total;
        updateBadges(d);

        if (d.status === 'running') {
            bar.style.background = '#16a34a';
            iconWrap.style.background = '#dcfce7';
            icon.className = 'fab fa-whatsapp text-green-600';
            label.textContent = 'Mengirim notifikasi WA invoice...';
            label.className = 'text-sm font-semibold text-gray-800';
            const qn = d.pending_jobs ?? 0;
            sub.textContent = qn > 0 ? qn + ' job menunggu di antrian' : 'Proses berjalan di latar belakang';
            dismiss.classList.add('hidden');
        } else if (d.status === 'done') {
            bar.style.background = '#16a34a';
            bar.style.width = '100%';
            iconWrap.style.background = '#dcfce7';
            icon.className = 'fas fa-check-circle text-green-600';
            label.textContent = (d.sent ?? 0) + ' WA berhasil dikirim dari ' + d.total + ' invoice';
            label.className = 'text-sm font-semibold text-green-700';
            sub.textContent = d.finished_at ? 'Selesai: ' + d.finished_at : '';
            dismiss.classList.remove('hidden');
            clearInterval(timer);
        } else if (d.status === 'failed') {
            bar.style.background = '#dc2626';
            iconWrap.style.background = '#fee2e2';
            icon.className = 'fas fa-exclamation-circle text-red-600';
            label.textContent = 'Pengiriman WA gagal';
            label.className = 'text-sm font-semibold text-red-700';
            sub.textContent = d.error ?? '';
            dismiss.classList.remove('hidden');
            clearInterval(timer);
        }
    }

    function poll() {
        fetch(POLL_URL).then(r => r.json()).then(render).catch(() => {});
    }

    window.dismissWaProgress = function () {
        fetch(CLEAR_URL, { method: 'DELETE', headers: { 'X-CSRF-TOKEN': CSRF } });
        banner.classList.add('hidden');
        clearInterval(timer);
    };

    poll();
    timer = setInterval(poll, 3000);
}());
// ─────────────────────────────────────────────────────────────────────
</script>
@endpush
@endsection
