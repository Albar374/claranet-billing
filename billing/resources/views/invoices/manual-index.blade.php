@extends('layouts.app')
@section('title', 'Invoice Manual')
@section('breadcrumb')
<span class="text-gray-600">Invoice Manual</span>
@endsection

@section('content')
@php
    // Propagate konteks Perusahaan B (shared-staff lewat ?c=b)
    $cParam = request()->query('c') === 'b' ? '?c=b' : '';
    $isB    = $cParam !== '';
@endphp
<div class="space-y-4">

    {{-- Header --}}
    <div class="flex items-center justify-between">
        <div>
            <h1 class="text-xl font-bold text-gray-800">Invoice Manual</h1>
            <p class="text-xs text-gray-400 mt-0.5">Invoice yang dibuat secara manual dengan item kustom</p>
        </div>
        <div class="flex items-center gap-2">
            {{-- Export Excel sesuai filter aktif (bawa query string saat ini) --}}
            <a href="{{ route('invoices.manual.export') . (request()->getQueryString() ? '?'.request()->getQueryString() : '') }}"
               class="inline-flex items-center gap-2 px-4 py-2 bg-white border border-emerald-200 text-emerald-700 text-sm font-medium rounded-xl hover:bg-emerald-50 hover:border-emerald-300 transition-colors">
                <i class="fas fa-file-excel"></i> <span class="hidden sm:inline">Export</span>
            </a>
            <a href="{{ route('invoices.manual.create') . $cParam }}"
               class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700 transition-colors">
                <i class="fas fa-plus"></i> Tambah Invoice
            </a>
        </div>
    </div>

    @if(session('success'))
    <div class="bg-green-50 border border-green-200 text-green-700 text-sm rounded-xl px-4 py-3 flex items-center gap-2">
        <i class="fas fa-check-circle"></i> {{ session('success') }}
    </div>
    @endif
    @if(session('warning'))
    <div class="bg-yellow-50 border border-yellow-200 text-yellow-700 text-sm rounded-xl px-4 py-3 flex items-center gap-2">
        <i class="fas fa-exclamation-triangle"></i> {{ session('warning') }}
    </div>
    @endif
    @if(session('error'))
    <div class="bg-red-50 border border-red-200 text-red-700 text-sm rounded-xl px-4 py-3 flex items-center gap-2">
        <i class="fas fa-circle-xmark"></i> {{ session('error') }}
    </div>
    @endif
    @if($errors->any())
    <div class="bg-red-50 border border-red-200 text-red-700 text-sm rounded-xl px-4 py-3">
        <p class="flex items-center gap-2 mb-1"><i class="fas fa-circle-xmark"></i> Terjadi kesalahan:</p>
        <ul class="list-disc list-inside text-xs">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
    </div>
    @endif

    {{-- Stats Row 1: Status — disembunyikan saat Mode Basic --}}
    <div class="grid grid-cols-3 gap-3"
         x-show="$store.display.appMode === 'advance'" x-cloak>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4 flex items-center gap-3">
            <div class="w-10 h-10 bg-sky-100 rounded-xl flex items-center justify-center shrink-0"><i class="fas fa-file-invoice-dollar text-sky-600"></i></div>
            <div class="min-w-0">
                <p class="text-xs text-gray-500">Total Invoice</p>
                <p class="text-xl font-bold text-gray-800">{{ number_format($stats['total']) }}</p>
                <p class="text-xs font-medium text-sky-600">Rp {{ number_format($stats['total_amount'], 0, ',', '.') }}</p>
            </div>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4 flex items-center gap-3">
            <div class="w-10 h-10 bg-green-100 rounded-xl flex items-center justify-center shrink-0"><i class="fas fa-check-circle text-green-600"></i></div>
            <div class="min-w-0">
                <p class="text-xs text-gray-500">Lunas</p>
                <p class="text-xl font-bold text-green-600">{{ number_format($stats['paid']) }}</p>
                <p class="text-xs font-medium text-green-500">Rp {{ number_format($stats['paid_amount'], 0, ',', '.') }}</p>
            </div>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4 flex items-center gap-3">
            <div class="w-10 h-10 bg-yellow-100 rounded-xl flex items-center justify-center shrink-0"><i class="fas fa-clock text-yellow-600"></i></div>
            <div class="min-w-0">
                <p class="text-xs text-gray-500">Belum Bayar</p>
                <p class="text-xl font-bold text-yellow-600">{{ number_format($stats['unpaid']) }}</p>
                <p class="text-xs font-medium text-yellow-500">Rp {{ number_format($stats['unpaid_amount'], 0, ',', '.') }}</p>
            </div>
        </div>
    </div>

    {{-- Stats Row 2: Jenis Invoice — disembunyikan saat Mode Basic --}}
    <div class="grid grid-cols-3 gap-3"
         x-show="$store.display.appMode === 'advance'" x-cloak>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4 flex items-center gap-3">
            <div class="w-10 h-10 bg-purple-100 rounded-xl flex items-center justify-center shrink-0"><i class="fas fa-plug text-purple-600"></i></div>
            <div class="min-w-0">
                <p class="text-xs text-gray-500">Pemasangan Baru</p>
                <p class="text-lg font-bold text-purple-700">{{ number_format($stats['psb_count']) }}
                    <span class="text-xs font-medium text-purple-400">invoice · {{ number_format($stats['psb_customers'] ?? 0) }} pelanggan</span>
                </p>
                <p class="text-xs font-medium text-purple-500">Rp {{ number_format($stats['psb_amount'], 0, ',', '.') }}</p>
            </div>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4 flex items-center gap-3">
            <div class="w-10 h-10 bg-blue-100 rounded-xl flex items-center justify-center shrink-0"><i class="fas fa-rotate text-blue-600"></i></div>
            <div class="min-w-0">
                <p class="text-xs text-gray-500">Aktivasi Ulang</p>
                <p class="text-lg font-bold text-blue-700">{{ number_format($stats['reaktivasi_count']) }}</p>
                <p class="text-xs font-medium text-blue-500">Rp {{ number_format($stats['reaktivasi_amount'], 0, ',', '.') }}</p>
            </div>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4 flex items-center gap-3">
            <div class="w-10 h-10 bg-gray-100 rounded-xl flex items-center justify-center shrink-0"><i class="fas fa-ellipsis text-gray-600"></i></div>
            <div class="min-w-0">
                <p class="text-xs text-gray-500">Lainnya</p>
                <p class="text-lg font-bold text-gray-700">{{ number_format($stats['lainnya_count']) }}</p>
                <p class="text-xs font-medium text-gray-500">Rp {{ number_format($stats['lainnya_amount'], 0, ',', '.') }}</p>
            </div>
        </div>
    </div>

    {{-- Filter --}}
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm px-4 py-3">
        <form method="GET" action="{{ route('invoices.manual.index') }}" class="flex items-center gap-2 flex-wrap">
            @if($isB)<input type="hidden" name="c" value="b">@endif
            <div class="relative flex-1 min-w-[180px]">
                <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-xs"></i>
                <input type="text" name="search" value="{{ request('search') }}"
                       placeholder="Cari no. invoice / nama / ID pelanggan..."
                       class="w-full pl-8 pr-3 py-1.5 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>
            <select name="status" class="px-3 py-1.5 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                <option value="">Semua Status</option>
                @foreach(['unpaid'=>'Belum Bayar','paid'=>'Lunas','overdue'=>'Jatuh Tempo','partial'=>'Sebagian'] as $val=>$label)
                <option value="{{ $val }}" {{ request('status')===$val ? 'selected' : '' }}>{{ $label }}</option>
                @endforeach
            </select>
            <select name="type" class="px-3 py-1.5 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                <option value="">Semua Jenis</option>
                <option value="pemasangan_baru" {{ request('type')==='pemasangan_baru' ? 'selected' : '' }}>Pemasangan Baru</option>
                <option value="aktivasi_ulang" {{ request('type')==='aktivasi_ulang' ? 'selected' : '' }}>Aktivasi Ulang</option>
                <option value="lainnya" {{ request('type')==='lainnya' ? 'selected' : '' }}>Lainnya</option>
            </select>
            <select name="month" class="px-3 py-1.5 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                <option value="" {{ $month === null ? 'selected' : '' }}>Semua Bulan</option>
                @foreach(['1'=>'Januari','2'=>'Februari','3'=>'Maret','4'=>'April','5'=>'Mei','6'=>'Juni','7'=>'Juli','8'=>'Agustus','9'=>'September','10'=>'Oktober','11'=>'November','12'=>'Desember'] as $num=>$name)
                <option value="{{ $num }}" {{ $month == $num ? 'selected' : '' }}>{{ $name }}</option>
                @endforeach
            </select>
            <select name="year" class="px-3 py-1.5 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                <option value="" {{ $year === null ? 'selected' : '' }}>Semua Tahun</option>
                @for($y = now()->year; $y >= now()->year - 4; $y--)
                <option value="{{ $y }}" {{ $year == $y ? 'selected' : '' }}>{{ $y }}</option>
                @endfor
            </select>
            <button type="submit" class="px-4 py-1.5 bg-blue-600 text-white text-sm rounded-lg hover:bg-blue-700">Cari</button>
            @if(request()->anyFilled(['search','status','type']) || $month !== null || $year !== null)
            <a href="{{ route('invoices.manual.index') . ($cParam ? $cParam.'&' : '?') . 'month=&year=' }}" class="px-3 py-1.5 text-sm text-gray-500 hover:text-gray-700 border border-gray-200 rounded-lg">Reset</a>
            @endif
        </form>
    </div>

    {{-- Hidden bulk form (always in DOM) --}}
    <form id="manual-bulk-form" action="{{ route('invoices.manual.bulk-destroy') . $cParam }}" method="POST" class="hidden">
        @csrf
        @if($isB)<input type="hidden" name="c" value="b">@endif
    </form>

    {{-- Table --}}
    <div x-data="bulkTable({{ $invoices->pluck('id')->toJson() }})"
        class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">

        {{-- Bulk Action Bar --}}
        <div x-show="selected.length > 0" x-transition
             class="flex items-center justify-between px-5 py-2.5 bg-blue-50 border-b border-blue-100">
            <div class="flex items-center gap-3">
                <span class="text-sm font-medium text-blue-700">
                    <span x-text="selected.length"></span> invoice dipilih
                </span>
                <button @click="selected = []"
                    class="text-xs text-blue-500 hover:text-blue-700 underline">Batal pilih</button>
            </div>
            <div class="flex items-center gap-2">
                <button @click="submitBulk()"
                    class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-red-600 text-white text-xs font-medium rounded-lg hover:bg-red-700 transition-colors">
                    <i class="fas fa-trash text-[10px]"></i> Hapus Terpilih
                </button>
            </div>
        </div>

        {{-- Table Header --}}
        <div x-show="selected.length === 0" class="flex items-center justify-between px-5 py-3 border-b border-gray-100">
            <p class="text-sm text-gray-500">{{ $invoices->total() }} invoice ditemukan</p>
            <select onchange="window.location.href='{{ route('invoices.manual.index') }}?per_page='+this.value+'&search={{ request('search') }}&status={{ request('status') }}&type={{ request('type') }}&month={{ $month }}&year={{ $year }}{{ $isB ? '&c=b' : '' }}'"
                    class="px-3 py-1.5 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                @foreach([10,25,50,100] as $pp)
                <option value="{{ $pp }}" {{ request('per_page', 25) == $pp ? 'selected' : '' }}>{{ $pp }} / hal</option>
                @endforeach
            </select>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead>
                    <tr class="border-b border-gray-200 bg-gray-50">
                        <th class="px-4 py-2 w-8">
                            <input type="checkbox"
                                x-model="selectAll"
                                class="w-4 h-4 rounded border-gray-300 text-blue-600 focus:ring-blue-500 cursor-pointer">
                        </th>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase w-10 hidden sm:table-cell">No</th>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">No. Invoice</th>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Pelanggan</th>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Jenis</th>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Item</th>
                        <th x-show="$store.display.showTax" x-cloak class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase whitespace-nowrap">Harga Paket</th>
                        <th x-show="$store.display.showTax" x-cloak class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase whitespace-nowrap">PPN 11%</th>
                        <th x-show="$store.display.showTax" x-cloak class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase whitespace-nowrap">Biaya Admin</th>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Total</th>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Jatuh Tempo</th>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Status</th>
                        <th class="px-4 py-2 text-center text-xs font-semibold text-gray-500 uppercase" title="WhatsApp"><i class="fab fa-whatsapp text-green-500"></i></th>
                        <th class="px-4 py-2"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($invoices as $i => $inv)
                    <tr class="hover:bg-gray-50 transition-colors" :class="isSelected({{ $inv->id }}) ? 'bg-blue-50' : ''">
                        <td class="px-4 py-2">
                            <input type="checkbox"
                                @click="toggle({{ $inv->id }})"
                                :checked="isSelected({{ $inv->id }})"
                                class="w-4 h-4 rounded border-gray-300 text-blue-600 focus:ring-blue-500 cursor-pointer">
                        </td>
                        <td class="px-4 py-2 text-sm text-gray-400 hidden sm:table-cell">{{ $invoices->firstItem() + $i }}</td>
                        <td class="px-4 py-2">
                            <div class="text-sm font-medium text-blue-600 font-mono">{{ $inv->invoice_number }}</div>
                            <div class="text-[11px] text-gray-400">{{ $inv->invoice_date?->format('d M Y') }}</div>
                        </td>
                        <td class="px-4 py-2">
                            <div class="text-sm font-medium text-gray-800">{{ $inv->customer->name }}</div>
                            <div class="text-xs text-gray-400">{{ $inv->customer->customer_id }}</div>
                            @php $__addr = $inv->customer->installation_address ?: $inv->customer->address; @endphp
                            @if($__addr)
                            <div class="text-xs text-gray-400 truncate max-w-[220px]" title="{{ $__addr }}"><i class="fas fa-location-dot text-gray-300 mr-1"></i>{{ $__addr }}</div>
                            @endif
                        </td>
                        <td class="px-4 py-2">
                            @php
                                $typeMap = ['pemasangan_baru' => ['label'=>'Pemasangan Baru','color'=>'purple'], 'aktivasi_ulang' => ['label'=>'Aktivasi Ulang','color'=>'blue'], 'lainnya' => ['label'=>'Lainnya','color'=>'gray']];
                                $t = $typeMap[$inv->manual_type] ?? ['label'=>'Manual','color'=>'gray'];
                            @endphp
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-{{ $t['color'] }}-100 text-{{ $t['color'] }}-700">{{ $t['label'] }}</span>
                        </td>
                        <td class="px-4 py-2">
                            @if($inv->items->isNotEmpty())
                            <div class="text-xs text-gray-700 space-y-0.5">
                                @foreach($inv->items->take(2) as $item)
                                <div class="truncate max-w-[180px]" title="{{ $item->description }}">{{ $item->description }}</div>
                                @endforeach
                                @if($inv->items->count() > 2)
                                <div class="text-gray-400">+{{ $inv->items->count() - 2 }} item lainnya</div>
                                @endif
                            </div>
                            @else
                            <span class="text-xs text-gray-300">—</span>
                            @endif
                        </td>
                        @php $mHargaPaket = ($inv->subtotal ?? 0) / 111 * 100; @endphp
                        <td x-show="$store.display.showTax" x-cloak class="px-4 py-2 text-sm font-mono text-gray-600 whitespace-nowrap">Rp {{ number_format($mHargaPaket, 0, ',', '.') }}</td>
                        <td x-show="$store.display.showTax" x-cloak class="px-4 py-2 text-sm font-mono text-orange-600 whitespace-nowrap">Rp {{ number_format($mHargaPaket * 0.11, 0, ',', '.') }}</td>
                        <td x-show="$store.display.showTax" x-cloak class="px-4 py-2 text-sm font-mono text-blue-600 whitespace-nowrap">Rp {{ number_format($inv->admin_fee ?? 0, 0, ',', '.') }}</td>
                        <td class="px-4 py-2 text-sm font-mono text-gray-800">
                            @if($inv->discount_amount > 0)
                                @php $beforeDisc = (float) $inv->total_amount + (float) $inv->discount_amount; @endphp
                                <div class="text-[11px] text-gray-400 line-through leading-tight" title="Sebelum diskon">Rp {{ number_format($beforeDisc, 0, ',', '.') }}</div>
                                <div class="text-[11px] text-pink-600 leading-tight" title="{{ $inv->discount_note ?: 'Diskon' }}">- Rp {{ number_format($inv->discount_amount, 0, ',', '.') }}</div>
                                <div class="font-semibold">Rp {{ number_format($inv->total_amount, 0, ',', '.') }}</div>
                            @else
                                <span class="font-semibold">Rp {{ number_format($inv->total_amount, 0, ',', '.') }}</span>
                            @endif
                            @if($inv->paid_amount > 0 && $inv->status !== 'paid')
                            <div class="text-xs text-green-600 font-normal">Dibayar: Rp {{ number_format($inv->paid_amount, 0, ',', '.') }}</div>
                            @endif
                        </td>
                        <td class="px-4 py-2 text-sm">
                            @if($inv->pending_due_date && !in_array($inv->status, ['paid','cancelled']))
                            <div class="inline-flex items-center gap-1 px-1.5 py-0.5 bg-blue-50 border border-blue-200 rounded-md text-[10px] text-blue-700 font-medium mb-0.5">
                                <i class="fas fa-clock text-[9px]"></i> Dipending
                            </div>
                            <div class="text-gray-700 font-medium">{{ \Carbon\Carbon::parse($inv->pending_due_date)->format('d M Y') }}</div>
                            @else
                            <span class="{{ $inv->due_date < now() && !in_array($inv->status, ['paid','cancelled']) ? 'text-red-600 font-medium' : 'text-gray-500' }}">
                                {{ $inv->due_date?->format('d M Y') }}
                            </span>
                            @endif
                            {{-- Countdown 24 jam TIDAK ditampilkan bila jatuh tempo sudah dipending (undur ke tanggal). --}}
                            @if(!$inv->pending_due_date && $inv->due_at && $inv->status === 'unpaid')
                            <div class="flex items-center gap-1 mt-0.5">
                                <i class="fas fa-clock text-amber-500 text-[10px]"></i>
                                <span class="text-xs font-mono text-amber-600 font-semibold"
                                      data-countdown="{{ $inv->due_at->timestamp }}">--:--:--</span>
                            </div>
                            @elseif(!$inv->pending_due_date && $inv->due_at && $inv->status === 'overdue')
                            <div class="flex items-center gap-1 mt-0.5">
                                <i class="fas fa-clock text-red-500 text-[10px]"></i>
                                <span class="text-xs font-mono text-red-600 font-semibold">Waktu Habis</span>
                            </div>
                            @endif
                        </td>
                        <td class="px-4 py-2">
                            <span class="badge-{{ $inv->status }}">{{ ucfirst($inv->status) }}</span>
                        </td>
                        <td class="px-4 py-2 text-center">
                            @if($inv->wa_notified_at)
                            <button type="button"
                                    onclick="manualInvSendWa('{{ route('invoices.send-wa', $inv) }}', '{{ $inv->invoice_number }}', '{{ $inv->wa_notified_at->format('d M Y H:i') }}')"
                                    title="WA terkirim {{ $inv->wa_notified_at->format('d M H:i') }} — klik untuk kirim ulang"
                                    class="relative inline-flex items-center justify-center text-green-500 hover:text-green-700 transition-colors">
                                <i class="fab fa-whatsapp text-base"></i>
                                <span class="absolute -top-0.5 -right-0.5 w-2 h-2 bg-green-400 rounded-full"></span>
                            </button>
                            @elseif($inv->customer?->whatsapp)
                            <button type="button"
                                    onclick="manualInvSendWa('{{ route('invoices.send-wa', $inv) }}', '{{ $inv->invoice_number }}', null)"
                                    title="Belum terkirim — klik untuk kirim WA"
                                    class="text-gray-300 hover:text-green-500 transition-colors">
                                <i class="fab fa-whatsapp text-base"></i>
                            </button>
                            @else
                            <span title="Pelanggan tidak punya nomor WhatsApp">
                                <i class="fab fa-whatsapp text-gray-200 text-sm"></i>
                            </span>
                            @endif
                        </td>
                        <td class="px-4 py-2">
                            <button type="button"
                                class="manual-menu-btn inline-flex items-center justify-center w-8 h-8 text-gray-500 hover:text-gray-700 hover:bg-gray-100 rounded-lg transition-colors"
                                data-detail="{{ route('invoices.manual.show', $inv) }}"
                                data-edit="{{ route('invoices.manual.show', $inv) }}#edit"
                                data-print="{{ route('invoices.print', $inv) }}"
                                data-pay="{{ in_array($inv->status, ['unpaid','partial','overdue']) ? route('invoices.manual.show', $inv) : '' }}"
                                data-destroy="{{ route('invoices.manual.destroy', $inv) . $cParam }}"
                                data-is-b="{{ $isB ? '1' : '' }}"
                                data-number="{{ $inv->invoice_number }}"
                                data-pending-url="{{ in_array($inv->status, ['unpaid','overdue']) ? route('invoices.manual.set-pending-due', $inv) . $cParam : '' }}"
                                data-pending-date="{{ $inv->pending_due_date ? $inv->pending_due_date->format('Y-m-d') : '' }}"
                                data-pending-label="{{ $inv->pending_due_date ? 'Ubah Pending' : 'Set Pending' }}"
                                data-csrf="{{ csrf_token() }}">
                                <i class="fas fa-ellipsis-v text-sm"></i>
                            </button>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td :colspan="$store.display.showTax ? 14 : 11" class="px-5 py-12 text-center">
                            <i class="fas fa-file-invoice text-gray-300 text-4xl mb-3 block"></i>
                            <p class="text-gray-500 text-sm">Belum ada invoice manual</p>
                            <a href="{{ route('invoices.manual.create') }}"
                               class="mt-3 inline-flex items-center gap-2 text-blue-600 text-sm hover:underline">
                                <i class="fas fa-plus"></i> Buat Invoice Manual Pertama
                            </a>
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

</div>

{{-- Global Manual Invoice Row Dropdown --}}
<div id="manual-dropdown" style="display:none;position:fixed;z-index:9999;min-width:176px"
     class="bg-white rounded-xl shadow-xl border border-gray-100 py-1">
</div>

{{-- Modal Pending Jatuh Tempo --}}
<div id="modal-pending-due" class="hidden fixed inset-0 flex items-center justify-center p-4" style="z-index:99998;background:rgba(0,0,0,0.45)"
     onclick="if(event.target===this) closePendingModal()">
    <div style="background:#fff;border-radius:18px;box-shadow:0 25px 60px rgba(0,0,0,0.2);width:100%;max-width:380px;overflow:hidden;animation:dialogIn .2s ease">
        <form id="form-pending-due" method="POST">
            @csrf
            @if($isB)<input type="hidden" name="c" value="b">@endif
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

{{-- Modal Konfirmasi Hapus Invoice Manual (pengganti confirm() bawaan browser
     yang bisa diblokir/disenyapkan → tombol Hapus tampak "tidak bereaksi") --}}
<div id="modal-delete-manual" class="hidden fixed inset-0 flex items-center justify-center p-4" style="z-index:99998;background:rgba(0,0,0,0.45)"
     onclick="if(event.target===this) closeDeleteManualModal()">
    <div style="background:#fff;border-radius:18px;box-shadow:0 25px 60px rgba(0,0,0,0.2);width:100%;max-width:380px;overflow:hidden;animation:dialogIn .2s ease">
        <form id="form-delete-manual" method="POST">
            @csrf
            <input type="hidden" name="_method" value="DELETE">
            <input type="hidden" name="c" id="delete-manual-c" value="">
            <div style="padding:28px 24px 20px;text-align:center">
                <div style="width:54px;height:54px;background:#fef2f2;border-radius:50%;display:flex;align-items:center;justify-content:center;margin:0 auto 14px">
                    <i class="fas fa-trash" style="color:#dc2626;font-size:20px"></i>
                </div>
                <p style="font-size:15px;font-weight:700;color:#111827;margin:0 0 4px">Hapus Invoice Manual</p>
                <p style="font-size:13px;color:#6b7280;margin:0 0 4px;line-height:1.5">Yakin menghapus invoice <span id="delete-manual-number" style="font-weight:600;color:#111827"></span>? Tindakan ini tidak dapat dibatalkan.</p>
            </div>
            <div style="display:flex;gap:10px;padding:0 24px 24px">
                <button type="button" onclick="closeDeleteManualModal()"
                        style="flex:1;background:#f3f4f6;color:#374151;padding:10px 16px;border-radius:10px;border:none;cursor:pointer;font-size:13px;font-weight:500">Batal</button>
                <button type="submit"
                        style="flex:1;background:#dc2626;color:#fff;padding:10px 16px;border-radius:10px;border:none;cursor:pointer;font-size:13px;font-weight:600">
                    <i class="fas fa-trash" style="margin-right:6px"></i>Ya, Hapus
                </button>
            </div>
        </form>
    </div>
</div>

{{-- Modal Konfirmasi Hapus Massal (invoice terpilih) --}}
<div id="modal-bulk-delete" class="hidden fixed inset-0 flex items-center justify-center p-4" style="z-index:99998;background:rgba(0,0,0,0.45)"
     onclick="if(event.target===this) closeBulkDeleteModal()">
    <div style="background:#fff;border-radius:18px;box-shadow:0 25px 60px rgba(0,0,0,0.2);width:100%;max-width:400px;overflow:hidden;animation:dialogIn .2s ease">
        <div style="padding:28px 24px 20px;text-align:center">
            <div style="width:54px;height:54px;background:#fef2f2;border-radius:50%;display:flex;align-items:center;justify-content:center;margin:0 auto 14px">
                <i class="fas fa-trash" style="color:#dc2626;font-size:20px"></i>
            </div>
            <p style="font-size:15px;font-weight:700;color:#111827;margin:0 0 4px">Hapus Invoice Terpilih</p>
            <p style="font-size:13px;color:#6b7280;margin:0 0 4px;line-height:1.5">Yakin menghapus <span id="bulk-delete-count" style="font-weight:600;color:#111827"></span> invoice terpilih? Tindakan ini tidak dapat dibatalkan.<br>Invoice yang sudah ada pembayaran akan otomatis dilewati.</p>
        </div>
        <div style="display:flex;gap:10px;padding:0 24px 24px">
            <button type="button" onclick="closeBulkDeleteModal()"
                    style="flex:1;background:#f3f4f6;color:#374151;padding:10px 16px;border-radius:10px;border:none;cursor:pointer;font-size:13px;font-weight:500">Batal</button>
            <button type="button" onclick="document.getElementById('manual-bulk-form').submit()"
                    style="flex:1;background:#dc2626;color:#fff;padding:10px 16px;border-radius:10px;border:none;cursor:pointer;font-size:13px;font-weight:600">
                <i class="fas fa-trash" style="margin-right:6px"></i>Ya, Hapus
            </button>
        </div>
    </div>
</div>

{{-- Hidden form untuk kirim WA --}}
<form id="manual-inv-wa-form" method="POST" style="display:none">
    @csrf
</form>

{{-- ═══ Modal Bayar (iframe ke halaman detail invoice manual) ════════════ --}}
<div id="pay-modal" class="hidden"
     style="position:fixed; inset:0; z-index:2147483647; background:rgba(0,0,0,.65); backdrop-filter: blur(2px);"
     onclick="if(event.target===this) closePayModal()">
    <div style="position:fixed; inset:0; display:flex; align-items:center; justify-content:center; padding:16px;">
        <div class="bg-white rounded-xl shadow-2xl flex flex-col overflow-hidden"
             style="width:95vw; max-width:1400px; height:92vh; max-height:92vh;">
            <div class="px-5 py-3 border-b border-gray-200 flex items-center justify-between bg-gradient-to-r from-blue-50 to-green-50 shrink-0">
                <div class="flex items-center gap-2.5">
                    <div class="w-8 h-8 rounded-lg bg-green-100 flex items-center justify-center">
                        <i class="fas fa-money-bill-wave text-green-600 text-sm"></i>
                    </div>
                    <div>
                        <h3 class="font-bold text-gray-800 text-sm leading-none">Bayar Invoice Manual</h3>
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

@endsection

@push('scripts')
<script>
// ── Modal Bayar (iframe ke detail invoice manual) ──────────────────────
let _payModalOpened = false;
(function relocatePayModal() {
    const modal = document.getElementById('pay-modal');
    if (modal && modal.parentNode !== document.body) {
        document.body.appendChild(modal);
    }
})();
function openPayModal(url, invoiceNumber) {
    _payModalOpened = true;
    const modal = document.getElementById('pay-modal');
    const frame = document.getElementById('pay-modal-frame');
    const load  = document.getElementById('pay-modal-loading');
    const modalUrl = url + (url.includes('?') ? '&' : '?') + 'modal=1';
    document.getElementById('pay-modal-invoice').textContent = invoiceNumber || '';
    document.getElementById('pay-modal-open-new').href = url;
    load.style.display = 'flex';
    frame.src = modalUrl;
    modal.classList.remove('hidden');
    document.body.style.overflow = 'hidden';
}
function closePayModal() {
    document.getElementById('pay-modal').classList.add('hidden');
    document.getElementById('pay-modal-frame').src = 'about:blank';
    document.body.style.overflow = '';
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
</script>
@endpush

@push('scripts')
<script>
// Send WA dari list — konfirmasi lalu submit form tersembunyi
window.manualInvSendWa = function(url, number, sentAt) {
    var msg = sentAt
        ? 'WA sudah dikirim pada ' + sentAt + '.\nKirim ulang ke pelanggan untuk invoice ' + number + '?'
        : 'Kirim notifikasi WA untuk invoice ' + number + '?';
    if (!confirm(msg)) return;
    var form = document.getElementById('manual-inv-wa-form');
    form.action = url;
    form.submit();
};

(function() {
    function pad(n) { return String(n).padStart(2,'0'); }
    function tick(el, target) {
        var diff = target - Math.floor(Date.now() / 1000);
        if (diff <= 0) {
            el.innerHTML = '<span class="text-red-600">Waktu Habis</span>';
            return;
        }
        var h = Math.floor(diff / 3600), m = Math.floor((diff % 3600) / 60), s = diff % 60;
        el.textContent = pad(h) + ':' + pad(m) + ':' + pad(s);
        setTimeout(function() { tick(el, target); }, 1000);
    }
    document.querySelectorAll('[data-countdown]').forEach(function(el) {
        tick(el, parseInt(el.dataset.countdown));
    });
})();

function bulkTable(allIds) {
    return {
        selected: [],
        allIds: (allIds || []).map(function(id) { return Number(id); }),
        get selectAll() { return this.allIds.length > 0 && this.selected.length === this.allIds.length; },
        set selectAll(val) { this.selected = val ? [...this.allIds] : []; },
        toggle(id) {
            var nid = Number(id);
            var idx = this.selected.indexOf(nid);
            idx === -1 ? this.selected.push(nid) : this.selected.splice(idx, 1);
        },
        isSelected(id) { return this.selected.includes(Number(id)); },
        submitBulk() {
            if (!this.selected.length) {
                showCustomAlert('Tidak ada invoice yang dipilih.');
                return;
            }
            var form = document.getElementById('manual-bulk-form');
            if (!form) {
                showCustomAlert('Bulk form tidak ditemukan. Refresh halaman dan coba lagi.');
                return;
            }
            // Siapkan hidden input ids[] sesuai pilihan
            form.querySelectorAll('input[name="ids[]"]').forEach(function(el) { el.remove(); });
            this.selected.forEach(function(id) {
                var inp = document.createElement('input');
                inp.type = 'hidden';
                inp.name = 'ids[]';
                inp.value = String(id);
                form.appendChild(inp);
            });
            // Konfirmasi via modal in-page (bukan confirm() bawaan yang bisa diblokir)
            document.getElementById('bulk-delete-count').textContent = this.selected.length;
            document.getElementById('modal-bulk-delete').classList.remove('hidden');
        }
    };
}

// ── Manual invoice row dropdown ───────────────────────────────────────
(function () {
    const dropdown = document.getElementById('manual-dropdown');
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
            html += `<button type="button" onclick="openPayModal('${d.pay}','${d.number}');closeManualMenu()"
                        class="w-full flex items-center gap-2.5 px-4 py-2 text-sm text-green-700 hover:bg-green-50">
                        <i class="fas fa-money-bill-wave w-4 text-green-500"></i> Bayar</button>`;
        }

        html += `<a href="${d.print}" target="_blank" class="flex items-center gap-2.5 px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">
                    <i class="fas fa-print w-4 text-green-500"></i> Cetak</a>`;

        html += `<a href="${d.edit}" class="flex items-center gap-2.5 px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">
                    <i class="fas fa-edit w-4 text-yellow-500"></i> Edit</a>`;

        if (d.pendingUrl) {
            html += `<div class="my-1 border-t border-gray-100"></div>
                     <button type="button" onclick="openPendingModal('${d.pendingUrl}','${d.pendingDate}');closeManualMenu()"
                        class="w-full flex items-center gap-2.5 px-4 py-2 text-sm text-blue-600 hover:bg-blue-50">
                        <i class="fas fa-clock w-4"></i> ${d.pendingLabel}</button>`;
        }

        html += `<div class="my-1 border-t border-gray-100"></div>`;
        html += `<button type="button"
                    onclick="openDeleteManualModal('${d.destroy}','${d.csrf}','${d.number}','${d.isB || ''}');closeManualMenu()"
                    class="w-full flex items-center gap-2.5 px-4 py-2 text-sm text-red-600 hover:bg-red-50">
                    <i class="fas fa-trash w-4"></i> Hapus</button>`;

        dropdown.innerHTML = html;

        dropdown.style.visibility = 'hidden';
        dropdown.style.display = 'block';
        const dh = dropdown.offsetHeight;
        dropdown.style.visibility = '';

        const r  = btn.getBoundingClientRect();
        const dw = 176;
        const spaceBelow = window.innerHeight - r.bottom;
        const spaceAbove = r.top;
        const top = (spaceBelow >= dh + 8 || spaceBelow >= spaceAbove)
            ? r.bottom + 4
            : r.top - dh - 4;
        const left = Math.max(8, Math.min(r.left + r.width / 2 - dw / 2, window.innerWidth - dw - 8));
        dropdown.style.top  = top  + 'px';
        dropdown.style.left = left + 'px';
    }

    document.querySelectorAll('.manual-menu-btn').forEach(btn => {
        btn.addEventListener('click', function (e) {
            e.stopPropagation();
            if (activeBtn === this) { closeMenu(); return; }
            activeBtn = this;
            openMenu(this);
        });
    });

    document.addEventListener('click', closeMenu);
    window.addEventListener('scroll', closeMenu, true);

    window.closeManualMenu = closeMenu;
}());

// Konfirmasi hapus via modal in-page (bukan confirm() bawaan yang bisa
// diblokir browser). Form submit native → tidak bisa "gagal senyap".
function openDeleteManualModal(url, csrf, number, isB) {
    const form = document.getElementById('form-delete-manual');
    form.action = url;
    document.getElementById('delete-manual-c').value = isB ? 'b' : '';
    document.getElementById('delete-manual-number').textContent = number || '';
    document.getElementById('modal-delete-manual').classList.remove('hidden');
}
function closeDeleteManualModal() {
    document.getElementById('modal-delete-manual').classList.add('hidden');
}
function closeBulkDeleteModal() {
    document.getElementById('modal-bulk-delete').classList.add('hidden');
}
// Backward-compat: kalau masih ada pemanggil lama
function destroyManualInvoice(url, csrf, number, isB) {
    openDeleteManualModal(url, csrf, number, isB);
}

function openPendingModal(url, currentDate) {
    document.getElementById('form-pending-due').action = url;
    document.getElementById('input-pending-due-date').value = currentDate || '';
    document.getElementById('modal-pending-due').classList.remove('hidden');
}
function closePendingModal() {
    document.getElementById('modal-pending-due').classList.add('hidden');
}
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') { closePendingModal(); closeDeleteManualModal(); closeBulkDeleteModal(); }
});
</script>
@endpush
