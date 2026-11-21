@extends('layouts.app')
@php $kemitraanMode = $kemitraanMode ?? false; $hideMitraRevenue = $hideMitraRevenue ?? false; @endphp
@section('title', $kemitraanMode ? 'Dashboard Kemitraan' : 'Dashboard')
@section('breadcrumb')
@if($kemitraanMode)
<span class="text-gray-400"><i class="fas fa-handshake mr-1"></i> Kemitraan</span>
<span class="mx-2 text-gray-300">/</span>
<span class="text-gray-600">Dashboard</span>
@else
<span class="text-gray-400"><i class="fas fa-gauge-high mr-1"></i> Dashboard</span>
@endif
@endsection

@section('content')
@php
    $developerRoleContext = app(\App\Services\DeveloperRoleContextService::class);
    $actingRole = $developerRoleContext->activeRoleFor(auth()->user());

    // Link widget → halaman daftar yang sudah terfilter. Cek akses sama seperti sidebar
    // (bypass Developer/Administrator ATAU punya permission route-nya); tanpa akses → null
    // (widget dirender non-klik seperti sebelumnya).
    $dashUser   = auth()->user();
    $menuBypass = $developerRoleContext->canUseDeveloperBypass($dashUser) || $dashUser->hasRole('Administrator');
    $canSee     = fn (string $r) => \Illuminate\Support\Facades\Route::has($r)
        && ($menuBypass || $developerRoleContext->canAccessPermission($dashUser, $r));
    $ym         = now()->format('Y-m');
    $custRoute  = $kemitraanMode ? 'kemitraan.customers' : 'customers.index';
    $invRoute   = $kemitraanMode ? 'kemitraan.invoices'  : 'invoices.index';
    $custUrl    = fn (array $p = []) => $canSee($custRoute) ? route($custRoute, $p) : null;
    // Invoice: periode = bulan berjalan (period_start), sama dgn angka di kartu.
    // Kemitraan: halaman tagihan reseller ikut invoice manual → kecualikan (manual=0) spt angka dashboard.
    $invUrl     = fn (array $p = []) => $canSee($invRoute)
        ? route($invRoute, ['month' => now()->month, 'year' => now()->year] + ($kemitraanMode ? ['manual' => 0] : []) + $p)
        : null;
    // Total Revenue = semua pembayaran (tanpa filter bulan) milik scope dashboard.
    $payUrl     = $canSee('payments.index') ? route('payments.index', ['owner' => $kemitraanMode ? 'reseller' : 'isp', 'month' => '']) : null;
    $lnk        = 'hover:shadow-md hover:-translate-y-0.5 transition cursor-pointer';
    $subLnk     = 'rounded hover:bg-gray-50 transition cursor-pointer';
@endphp
<div class="space-y-4">

    <!-- Page Header -->
    <div class="flex items-center justify-between flex-wrap gap-2">
        <div>
            <h1 class="text-xl font-bold text-gray-800">Dashboard</h1>
            <p class="text-gray-500 text-xs mt-0.5">Selamat datang, {{ auth()->user()->name }}</p>
        </div>
    </div>

    @if($actingRole)
    <div class="bg-blue-50 border border-blue-200 rounded-xl px-4 py-2.5 text-xs text-blue-800 flex items-center gap-2">
        <i class="fas fa-user-shield flex-shrink-0"></i>
        <span><span class="font-semibold">Mode role aktif: {{ $actingRole->name }}</span> — Gunakan switcher di header untuk kembali ke mode Developer penuh.</span>
    </div>
    @endif

    <!-- Stats Row 1 -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
        <div class="stat-card !p-3.5">
            <div class="flex items-center justify-between mb-2">
                @php $u = $custUrl(); @endphp
                <{{ $u ? 'a' : 'div' }} @if($u) href="{{ $u }}" title="Lihat semua pelanggan" @endif class="block {{ $u ? 'cursor-pointer hover:opacity-80 transition' : '' }}">
                    <p class="text-xs text-gray-500 mb-0.5">Total Pelanggan</p>
                    <p class="text-2xl font-bold text-gray-800">{{ number_format($stats['total_customers']) }}</p>
                </{{ $u ? 'a' : 'div' }}>
                <div class="flex items-center gap-1.5">
                    <button onclick="document.getElementById('modal-customer-pie').classList.remove('hidden')"
                            class="w-6 h-6 rounded-full bg-blue-50 text-blue-400 hover:bg-blue-100 hover:text-blue-600 transition-colors flex items-center justify-center"
                            title="Lihat grafik distribusi pelanggan">
                        <i class="fas fa-info text-[10px]"></i>
                    </button>
                    <div class="w-10 h-10 bg-blue-100 rounded-xl flex items-center justify-center shrink-0">
                        <i class="fas fa-users text-blue-600"></i>
                    </div>
                </div>
            </div>
            <div class="grid grid-cols-2 gap-x-4 gap-y-2 pt-2 border-t border-gray-100 text-xs">
                @foreach([
                    ['Aktif',         'bg-green-500',  'text-green-600',  $stats['active_customers'],     ['status' => 'active']],
                    ['Off Sementara', 'bg-purple-500', 'text-purple-600', $stats['off_sementara'],        ['status' => 'off_sementara']],
                    ['Off Permanen',  'bg-red-500',    'text-red-600',    $stats['disconnected'],         ['status' => 'inactive']],
                    ['Free',          'bg-sky-500',    'text-sky-600',    $stats['free_customers'] ?? 0,  ['free' => 1]],
                ] as [$lbl, $dot, $clr, $num, $prm])
                @php $u = $custUrl($prm); @endphp
                <{{ $u ? 'a' : 'span' }} @if($u) href="{{ $u }}" title="Lihat pelanggan {{ $lbl }}" @endif class="inline-flex items-center gap-1.5 {{ $u ? $subLnk : '' }}">
                    <span class="w-2 h-2 rounded-full {{ $dot }}"></span>
                    <span class="text-gray-500">{{ $lbl }}</span>
                    <span class="font-bold {{ $clr }} ml-auto">{{ number_format($num) }}</span>
                </{{ $u ? 'a' : 'span' }}>
                @endforeach
            </div>
        </div>

        {{-- Modal Pie Chart Pelanggan --}}
        <div id="modal-customer-pie" class="hidden fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4"
             onclick="if(event.target===this) this.classList.add('hidden')">
            <div class="bg-white rounded-2xl shadow-xl w-full max-w-sm">
                <div class="flex items-center justify-between px-5 py-4 border-b border-gray-100">
                    <h3 class="font-semibold text-gray-800"><i class="fas fa-users mr-2 text-blue-500"></i>Distribusi Pelanggan</h3>
                    <button onclick="document.getElementById('modal-customer-pie').classList.add('hidden')"
                            class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
                </div>
                <div class="px-5 py-4">
                    <div class="flex items-center justify-center">
                        <canvas id="customerPieChart" height="240"></canvas>
                    </div>
                    <div class="mt-4 space-y-2">
                        @php
                            $pieTotal = $stats['active_customers'] + $stats['off_sementara'] + $stats['disconnected'];
                            $piePct   = fn($n) => $pieTotal > 0 ? round($n / $pieTotal * 100, 1) : 0;
                        @endphp
                        <div class="flex items-center justify-between text-sm">
                            <span class="flex items-center gap-2"><span class="w-3 h-3 rounded-full bg-green-500 inline-block"></span> Aktif</span>
                            <span class="font-semibold text-green-600">{{ number_format($stats['active_customers']) }} <span class="text-xs text-gray-400">({{ $piePct($stats['active_customers']) }}%)</span></span>
                        </div>
                        <div class="flex items-center justify-between text-sm">
                            <span class="flex items-center gap-2"><span class="w-3 h-3 rounded-full bg-purple-500 inline-block"></span> Off Sementara</span>
                            <span class="font-semibold text-purple-600">{{ number_format($stats['off_sementara']) }} <span class="text-xs text-gray-400">({{ $piePct($stats['off_sementara']) }}%)</span></span>
                        </div>
                        <div class="flex items-center justify-between text-sm">
                            <span class="flex items-center gap-2"><span class="w-3 h-3 rounded-full bg-red-500 inline-block"></span> Off Permanen</span>
                            <span class="font-semibold text-red-600">{{ number_format($stats['disconnected']) }} <span class="text-xs text-gray-400">({{ $piePct($stats['disconnected']) }}%)</span></span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- Card 2: Total Invoice Bulan Ini --}}
        @php $u = $invUrl(); @endphp
        <{{ $u ? 'a' : 'div' }} @if($u) href="{{ $u }}" title="Lihat invoice {{ now()->locale('id')->isoFormat('MMMM YYYY') }}" @endif class="stat-card !p-3.5 block {{ $u ? $lnk : '' }}">
            <div class="flex items-center justify-between mb-2">
                <div>
                    <p class="text-xs text-gray-500 mb-0.5">Total Invoice</p>
                    @if($hideMitraRevenue)
                    <p class="text-lg leading-tight">@include('kemitraan._hidden-revenue')</p>
                    @else
                    <p class="text-lg font-bold text-gray-800 nominal">Rp {{ number_format($stats['invoice_total_amount'], 0, ',', '.') }}</p>
                    @endif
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
        </{{ $u ? 'a' : 'div' }}>

        {{-- Card 3: Invoice Lunas Bulan Ini --}}
        @php $u = $invUrl(['status' => 'paid']); @endphp
        <{{ $u ? 'a' : 'div' }} @if($u) href="{{ $u }}" title="Lihat invoice lunas {{ now()->locale('id')->isoFormat('MMMM YYYY') }}" @endif class="stat-card !p-3.5 block {{ $u ? $lnk : '' }}">
            <div class="flex items-center justify-between mb-2">
                <div>
                    <p class="text-xs text-gray-500 mb-0.5">Invoice Lunas</p>
                    @if($hideMitraRevenue)
                    <p class="text-lg leading-tight">@include('kemitraan._hidden-revenue')</p>
                    @else
                    <p class="text-lg font-bold text-green-600 nominal">Rp {{ number_format($stats['invoice_paid_amount'], 0, ',', '.') }}</p>
                    @endif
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
                        @if($hideMitraRevenue)
                        {{ $stats['invoice_total'] > 0 ? number_format($stats['invoice_paid_total'] / $stats['invoice_total'] * 100, 1) : 0 }}%
                        @else
                        {{ $stats['invoice_total_amount'] > 0 ? number_format($stats['invoice_paid_amount'] / $stats['invoice_total_amount'] * 100, 1) : 0 }}%
                        @endif
                    </p>
                    <p class="text-[10px] text-gray-400 leading-tight">Dari total</p>
                </div>
            </div>
        </{{ $u ? 'a' : 'div' }}>

        {{-- Card 4: Invoice Belum Lunas Bulan Ini --}}
        <div class="stat-card !p-3.5">
            @php
                $uOut  = $invUrl(['status' => 'open']);
                $uDue  = $invUrl(['status' => 'past_due']);
                $uOff  = $invUrl(['status' => 'temporarily_off']);
                $tagO  = $uOut ? 'a' : 'div';
            @endphp
            <{{ $tagO }} @if($uOut) href="{{ $uOut }}" title="Lihat invoice belum lunas {{ now()->locale('id')->isoFormat('MMMM YYYY') }}" @endif class="flex items-center justify-between mb-2 {{ $uOut ? 'cursor-pointer hover:opacity-80 transition' : '' }}">
                <div>
                    <p class="text-xs text-gray-500 mb-0.5">Belum Lunas</p>
                    <p class="text-lg font-bold text-red-600 nominal">Rp {{ number_format($stats['invoice_unpaid_amount'], 0, ',', '.') }}</p>
                    <p class="text-[10px] text-gray-400">{{ now()->locale('id')->isoFormat('MMMM YYYY') }}</p>
                </div>
                <div class="w-10 h-10 bg-red-100 rounded-xl flex items-center justify-center shrink-0">
                    <i class="fas fa-clock text-red-600"></i>
                </div>
            </{{ $tagO }}>
            <div class="grid grid-cols-2 gap-x-2 gap-y-1.5 pt-2 border-t border-gray-100">
                <{{ $tagO }} @if($uOut) href="{{ $uOut }}" title="Lihat invoice belum lunas" @endif class="text-center block {{ $uOut ? $subLnk : '' }}">
                    <p class="text-xs font-bold text-red-600">{{ number_format($stats['invoice_unpaid_total']) }}</p>
                    <p class="text-[10px] text-gray-400 leading-tight">Jumlah</p>
                </{{ $tagO }}>
                <{{ $uDue ? 'a' : 'div' }} @if($uDue) href="{{ $uDue }}" title="Lihat invoice jatuh tempo" @endif class="text-center block {{ $uDue ? $subLnk : '' }}">
                    <p class="text-xs font-bold text-orange-500">{{ number_format($stats['invoices_overdue']) }}</p>
                    <p class="text-[10px] text-gray-400 leading-tight">Jatuh tempo</p>
                </{{ $uDue ? 'a' : 'div' }}>
                <{{ $uOff ? 'a' : 'div' }} @if($uOff) href="{{ $uOff }}" title="Lihat invoice off sementara" @endif class="text-center block {{ $uOff ? $subLnk : '' }}">
                    <p class="text-xs font-bold text-purple-600">{{ number_format($stats['invoices_temp_off'] ?? 0) }}</p>
                    <p class="text-[10px] text-gray-400 leading-tight">Off Sementara</p>
                </{{ $uOff ? 'a' : 'div' }}>
                <{{ $tagO }} @if($uOut) href="{{ $uOut }}" title="Lihat invoice belum lunas" @endif class="text-center block {{ $uOut ? $subLnk : '' }}">
                    <p class="text-xs font-bold text-gray-600">
                        {{ $stats['invoice_total'] > 0 ? number_format($stats['invoice_unpaid_total'] / $stats['invoice_total'] * 100, 1) : 0 }}%
                    </p>
                    <p class="text-[10px] text-gray-400 leading-tight">Dari total</p>
                </{{ $tagO }}>
            </div>
        </div>
    </div>

    <!-- Stats Row 2 -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">

        {{-- Card Suspend / Isolir --}}
        @php $u = $custUrl(['isolir_month' => $ym]); $tg = $u ? 'a' : 'div'; @endphp
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm px-4 py-3 flex items-center gap-3 relative {{ $u ? $lnk : '' }}">
            <{{ $tg }} @if($u) href="{{ $u }}" title="Lihat pelanggan isolir {{ now()->translatedFormat('F Y') }}" @endif class="flex items-center gap-3 flex-1 min-w-0">
            <div class="w-9 h-9 bg-orange-100 rounded-lg flex items-center justify-center shrink-0">
                <i class="fas fa-ban text-orange-600 text-sm"></i>
            </div>
            <div class="flex-1 min-w-0">
                <p class="text-[11px] text-gray-500">Suspend / Isolir</p>
                <p class="text-xl font-bold text-orange-600 leading-tight">{{ number_format($stats['suspended_current_month'] ?? 0) }}</p>
                <p class="text-[10px] text-gray-400">Isolir {{ now()->translatedFormat('F Y') }} · Total {{ number_format($stats['suspended']) }}</p>
            </div>
            </{{ $tg }}>
            <button onclick="document.getElementById('modal-suspended').classList.remove('hidden')"
                    class="shrink-0 text-[10px] text-orange-500 hover:text-orange-700 font-medium underline self-start">
                Detail
            </button>
        </div>

        {{-- Card Pelanggan Baru --}}
        @php $u = $custUrl(['join_month' => $ym]); $tg = $u ? 'a' : 'div'; @endphp
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm px-4 py-3 flex items-center gap-3 {{ $u ? $lnk : '' }}">
            <{{ $tg }} @if($u) href="{{ $u }}" title="Lihat pelanggan baru {{ now()->translatedFormat('F Y') }}" @endif class="flex items-center gap-3 flex-1 min-w-0">
            <div class="w-9 h-9 bg-green-100 rounded-lg flex items-center justify-center shrink-0">
                <i class="fas fa-user-plus text-green-600 text-sm"></i>
            </div>
            <div class="flex-1 min-w-0">
                <p class="text-[11px] text-gray-500">PSB/Pelanggan Baru</p>
                <p class="text-xl font-bold text-green-600 leading-tight">{{ number_format($stats['new_customers_month']) }}</p>
                <p class="text-[10px] text-gray-400">{{ now()->translatedFormat('F Y') }}</p>
            </div>
            </{{ $tg }}>
            <button onclick="document.getElementById('modal-new-customers').classList.remove('hidden')"
                    class="shrink-0 text-[10px] text-green-600 hover:text-green-800 font-medium underline">
                Detail
            </button>
        </div>

        {{-- Card Pelanggan Off --}}
        @php $u = $custUrl(['off_month' => $ym]); $tg = $u ? 'a' : 'div'; @endphp
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm px-4 py-3 flex items-center gap-3 {{ $u ? $lnk : '' }}">
            <{{ $tg }} @if($u) href="{{ $u }}" title="Lihat pelanggan off {{ now()->translatedFormat('F Y') }}" @endif class="flex items-center gap-3 flex-1 min-w-0">
            <div class="w-9 h-9 bg-red-100 rounded-lg flex items-center justify-center shrink-0">
                <i class="fas fa-user-slash text-red-600 text-sm"></i>
            </div>
            <div class="flex-1 min-w-0">
                <p class="text-[11px] text-gray-500">Pelanggan Off</p>
                <p class="text-xl font-bold text-red-600 leading-tight">{{ number_format($stats['off_customers_month']) }}</p>
                <p class="text-[10px] text-gray-400">{{ now()->translatedFormat('F Y') }}</p>
            </div>
            </{{ $tg }}>
            <button onclick="document.getElementById('modal-off-customers').classList.remove('hidden')"
                    class="shrink-0 text-[10px] text-red-500 hover:text-red-700 font-medium underline">
                Detail
            </button>
        </div>

        {{-- Modal: Suspend / Isolir --}}
        <div id="modal-suspended" class="{{ ($openIsolirModal ?? false) ? '' : 'hidden' }} fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4"
             onclick="if(event.target===this) this.classList.add('hidden')">
            <div class="bg-white rounded-2xl shadow-xl w-full max-w-2xl max-h-[80vh] flex flex-col">
                <div class="flex items-center justify-between px-5 py-4 border-b border-gray-100 shrink-0">
                    <h3 class="font-semibold text-gray-800"><i class="fas fa-ban mr-2 text-orange-500"></i>Pelanggan Suspend / Isolir</h3>
                    <button onclick="document.getElementById('modal-suspended').classList.add('hidden')"
                            class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
                </div>
                @php
                    $currentKey = now()->format('Y-m');
                    $hasCurrent = collect($suspendedMonths ?? [])->contains('key', $currentKey);
                    $selMonth   = $selectedMonth ?? $currentKey;
                @endphp
                <div class="px-5 py-3 border-b border-gray-100 shrink-0 flex items-center gap-3 flex-wrap">
                    <label class="text-[11px] font-semibold text-gray-500 uppercase tracking-wide">Bulan Tagihan</label>
                    <select onchange="location.href='{{ url()->current() }}?isolir_month=' + encodeURIComponent(this.value)"
                            class="text-xs border border-gray-200 rounded-lg px-2.5 py-1.5 bg-white focus:ring-1 focus:ring-orange-400 focus:border-orange-400">
                        @unless($hasCurrent)
                            <option value="{{ $currentKey }}" @selected($selMonth === $currentKey)>
                                {{ now()->translatedFormat('F Y') }} (0)
                            </option>
                        @endunless
                        @foreach($suspendedMonths as $m)
                            <option value="{{ $m['key'] }}" @selected($selMonth === $m['key'])>
                                {{ $m['label'] }} ({{ $m['count'] }})
                            </option>
                        @endforeach
                        @if(($suspendedNoInvoice ?? 0) > 0)
                            <option value="none" @selected($selMonth === 'none')>Tanpa Tagihan Bulanan ({{ $suspendedNoInvoice }})</option>
                        @endif
                        <option value="all" @selected($selMonth === 'all')>Semua Bulan ({{ number_format($stats['suspended']) }})</option>
                    </select>
                    <span class="text-[11px] text-gray-400">Menampilkan maks. 50 pelanggan</span>
                </div>
                <div class="overflow-y-auto flex-1">
                    <table class="w-full text-xs">
                        <thead class="sticky top-0 bg-gray-50">
                            <tr class="border-b border-gray-100">
                                <th class="text-left font-semibold text-gray-500 uppercase tracking-wide px-4 py-2.5">ID</th>
                                <th class="text-left font-semibold text-gray-500 uppercase tracking-wide px-4 py-2.5">Nama</th>
                                <th class="text-left font-semibold text-gray-500 uppercase tracking-wide px-4 py-2.5">Zona</th>
                                <th class="text-left font-semibold text-gray-500 uppercase tracking-wide px-4 py-2.5">Paket</th>
                                <th class="text-left font-semibold text-gray-500 uppercase tracking-wide px-4 py-2.5">Sejak</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-50">
                            @forelse($suspendedList as $c)
                            <tr class="hover:bg-gray-50">
                                <td class="px-4 py-2.5 font-mono text-gray-500">{{ $c->customer_id ?? '-' }}</td>
                                <td class="px-4 py-2.5 font-medium text-gray-800">
                                    <a href="{{ route('customers.show', $c->id) }}" class="hover:text-blue-600 hover:underline">{{ $c->name }}</a>
                                </td>
                                <td class="px-4 py-2.5 text-gray-600">{{ $c->zone?->name ?? '-' }}</td>
                                <td class="px-4 py-2.5 text-gray-600">{{ $c->package?->name ?? '-' }}</td>
                                <td class="px-4 py-2.5 text-gray-400">{{ $c->updated_at?->diffForHumans() ?? '-' }}</td>
                            </tr>
                            @empty
                            <tr><td colspan="5" class="px-4 py-8 text-center text-gray-400">Tidak ada pelanggan suspend</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="px-5 py-3 border-t border-gray-100 shrink-0 flex items-center justify-between gap-3 flex-wrap">
                    @if($uIso = $custUrl(['isolir_month' => $selMonth]))
                    <a href="{{ $uIso }}" class="text-xs text-blue-600 hover:underline">
                        Lihat semua di halaman Pelanggan →
                    </a>
                    @else <span></span> @endif
                    <form id="broadcast-isolir-form" method="POST" action="{{ route('dashboard.broadcast-isolir') }}">
                        @csrf
                        <input type="hidden" name="scope" value="{{ ($kemitraanMode ?? false) ? 'kemitraan' : 'admin' }}">
                        <button type="button" onclick="confirmBroadcastIsolir()"
                                class="inline-flex items-center gap-2 px-3.5 py-2 bg-green-600 text-white text-xs font-semibold rounded-lg hover:bg-green-700 transition-colors">
                            <i class="fab fa-whatsapp"></i> Broadcast WA ke Semua Isolir
                        </button>
                    </form>
                </div>
            </div>
        </div>

        {{-- Modal: Pelanggan Baru --}}
        <div id="modal-new-customers" class="hidden fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4"
             onclick="if(event.target===this) this.classList.add('hidden')">
            <div class="bg-white rounded-2xl shadow-xl w-full max-w-2xl max-h-[80vh] flex flex-col">
                <div class="flex items-center justify-between px-5 py-4 border-b border-gray-100 shrink-0">
                    <h3 class="font-semibold text-gray-800"><i class="fas fa-user-plus mr-2 text-green-500"></i>PSB/Pelanggan Baru — {{ now()->translatedFormat('F Y') }}</h3>
                    <button onclick="document.getElementById('modal-new-customers').classList.add('hidden')"
                            class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
                </div>
                <div class="overflow-y-auto flex-1">
                    <table class="w-full text-xs">
                        <thead class="sticky top-0 bg-gray-50">
                            <tr class="border-b border-gray-100">
                                <th class="text-left font-semibold text-gray-500 uppercase tracking-wide px-4 py-2.5">ID</th>
                                <th class="text-left font-semibold text-gray-500 uppercase tracking-wide px-4 py-2.5">Nama</th>
                                <th class="text-left font-semibold text-gray-500 uppercase tracking-wide px-4 py-2.5">Zona</th>
                                <th class="text-left font-semibold text-gray-500 uppercase tracking-wide px-4 py-2.5">Paket</th>
                                <th class="text-left font-semibold text-gray-500 uppercase tracking-wide px-4 py-2.5">Tgl Aktif</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-50">
                            @forelse($newCustomersList as $c)
                            <tr class="hover:bg-gray-50">
                                <td class="px-4 py-2.5 font-mono text-gray-500">{{ $c->customer_id ?? '-' }}</td>
                                <td class="px-4 py-2.5 font-medium text-gray-800">
                                    <a href="{{ route('customers.show', $c->id) }}" class="hover:text-blue-600 hover:underline">{{ $c->name }}</a>
                                </td>
                                <td class="px-4 py-2.5 text-gray-600">{{ $c->zone?->name ?? '-' }}</td>
                                <td class="px-4 py-2.5 text-gray-600">{{ $c->package?->name ?? '-' }}</td>
                                <td class="px-4 py-2.5 text-gray-400">{{ $c->join_date?->format('d M Y') ?? '-' }}</td>
                            </tr>
                            @empty
                            <tr><td colspan="5" class="px-4 py-8 text-center text-gray-400">Belum ada pelanggan baru bulan ini</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="px-5 py-3 border-t border-gray-100 shrink-0">
                    @if($uNew = $custUrl(['join_month' => $ym]))
                    <a href="{{ $uNew }}" class="text-xs text-blue-600 hover:underline">
                        Lihat semua di halaman Pelanggan →
                    </a>
                    @endif
                </div>
            </div>
        </div>

        {{-- Modal: Pelanggan Off --}}
        <div id="modal-off-customers" class="hidden fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4"
             onclick="if(event.target===this) this.classList.add('hidden')">
            <div class="bg-white rounded-2xl shadow-xl w-full max-w-2xl max-h-[80vh] flex flex-col">
                <div class="flex items-center justify-between px-5 py-4 border-b border-gray-100 shrink-0">
                    <h3 class="font-semibold text-gray-800"><i class="fas fa-user-slash mr-2 text-red-500"></i>Pelanggan Off — {{ now()->translatedFormat('F Y') }}</h3>
                    <button onclick="document.getElementById('modal-off-customers').classList.add('hidden')"
                            class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
                </div>
                <div class="overflow-y-auto flex-1">
                    <table class="w-full text-xs">
                        <thead class="sticky top-0 bg-gray-50">
                            <tr class="border-b border-gray-100">
                                <th class="text-left font-semibold text-gray-500 uppercase tracking-wide px-4 py-2.5">ID</th>
                                <th class="text-left font-semibold text-gray-500 uppercase tracking-wide px-4 py-2.5">Nama</th>
                                <th class="text-left font-semibold text-gray-500 uppercase tracking-wide px-4 py-2.5">Zona</th>
                                <th class="text-left font-semibold text-gray-500 uppercase tracking-wide px-4 py-2.5">Paket</th>
                                <th class="text-left font-semibold text-gray-500 uppercase tracking-wide px-4 py-2.5">Status</th>
                                <th class="text-left font-semibold text-gray-500 uppercase tracking-wide px-4 py-2.5">Sejak</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-50">
                            @forelse($offCustomersList as $c)
                            <tr class="hover:bg-gray-50">
                                <td class="px-4 py-2.5 font-mono text-gray-500">{{ $c->customer_id ?? '-' }}</td>
                                <td class="px-4 py-2.5 font-medium text-gray-800">
                                    <a href="{{ route('customers.show', $c->id) }}" class="hover:text-blue-600 hover:underline">{{ $c->name }}</a>
                                </td>
                                <td class="px-4 py-2.5 text-gray-600">{{ $c->zone?->name ?? '-' }}</td>
                                <td class="px-4 py-2.5 text-gray-600">{{ $c->package?->name ?? '-' }}</td>
                                <td class="px-4 py-2.5">
                                    @if($c->status === 'inactive')
                                        <span class="px-1.5 py-0.5 rounded bg-red-100 text-red-700 text-[10px] font-medium">Off Permanen</span>
                                    @else
                                        <span class="px-1.5 py-0.5 rounded bg-purple-100 text-purple-700 text-[10px] font-medium">Off Sementara</span>
                                    @endif
                                </td>
                                <td class="px-4 py-2.5 text-gray-400">{{ $c->updated_at?->diffForHumans() ?? '-' }}</td>
                            </tr>
                            @empty
                            <tr><td colspan="6" class="px-4 py-8 text-center text-gray-400">Tidak ada pelanggan off bulan ini</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="px-5 py-3 border-t border-gray-100 shrink-0">
                    @if($uOffM = $custUrl(['off_month' => $ym]))
                    <a href="{{ $uOffM }}" class="text-xs text-blue-600 hover:underline">
                        Lihat semua di halaman Pelanggan →
                    </a>
                    @endif
                </div>
            </div>
        </div>
        <{{ $payUrl ? 'a' : 'div' }} @if($payUrl) href="{{ $payUrl }}" title="Lihat semua pembayaran" @endif class="bg-white rounded-xl border border-gray-100 shadow-sm px-4 py-3 flex items-center gap-3 {{ $payUrl ? $lnk : '' }}">
            <div class="w-9 h-9 bg-indigo-100 rounded-lg flex items-center justify-center shrink-0">
                <i class="fas fa-coins text-indigo-600 text-sm"></i>
            </div>
            <div>
                <p class="text-[11px] text-gray-500">Total Revenue</p>
                @if($hideMitraRevenue)
                <p class="text-lg leading-tight">@include('kemitraan._hidden-revenue')</p>
                @else
                <p class="text-lg font-bold text-gray-800 leading-tight nominal">Rp {{ number_format($stats['revenue_total']/1000000, 1) }}jt</p>
                @endif
            </div>
        </{{ $payUrl ? 'a' : 'div' }}>

    </div>

    {{-- Setoran Mitra (hanya kemitraan & bila ada reseller mode "Setoran ke ISP") --}}
    @php $setoranDash = $kemitraanMode && class_exists(\App\Support\ResellerSetoranDashboard::class)
        ? \App\Support\ResellerSetoranDashboard::summary(safe_reseller_ids()) : null; @endphp
    @if($setoranDash)
    @php
        $uSetPending = $canSee('kemitraan.setoran.index') ? route('kemitraan.setoran.index', ['status' => 'pending']) : null;
        $uSetAll     = $canSee('kemitraan.setoran.index') ? route('kemitraan.setoran.index') : null;
    @endphp
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
        <{{ $uSetPending ? 'a' : 'div' }} @if($uSetPending) href="{{ $uSetPending }}" title="Lihat setoran menunggu verifikasi" @endif class="bg-white rounded-xl border border-gray-100 shadow-sm px-4 py-3 flex items-center gap-3 {{ $uSetPending ? $lnk : '' }}">
            <div class="w-9 h-9 bg-amber-100 rounded-lg flex items-center justify-center shrink-0">
                <i class="fas fa-hand-holding-dollar text-amber-600 text-sm"></i>
            </div>
            <div class="flex-1 min-w-0">
                <p class="text-[11px] text-gray-500">Setoran Mitra — Menunggu Verifikasi</p>
                <p class="text-xl font-bold text-amber-600 leading-tight">{{ number_format($setoranDash['pending']) }}</p>
                <p class="text-[10px] text-gray-400 nominal">Rp {{ number_format($setoranDash['pending_amount'], 0, ',', '.') }} · {{ number_format($setoranDash['resellers']) }} mitra mode setoran</p>
            </div>
        </{{ $uSetPending ? 'a' : 'div' }}>
        <{{ $uSetAll ? 'a' : 'div' }} @if($uSetAll) href="{{ $uSetAll }}" title="Lihat semua setoran mitra" @endif class="bg-white rounded-xl border border-gray-100 shadow-sm px-4 py-3 flex items-center gap-3 {{ $uSetAll ? $lnk : '' }}">
            <div class="w-9 h-9 bg-rose-100 rounded-lg flex items-center justify-center shrink-0">
                <i class="fas fa-file-invoice-dollar text-rose-600 text-sm"></i>
            </div>
            <div class="flex-1 min-w-0">
                <p class="text-[11px] text-gray-500">Total Sisa Setoran Mitra</p>
                <p class="text-lg font-bold {{ $setoranDash['outstanding'] > 0 ? 'text-rose-600' : 'text-green-600' }} leading-tight nominal">Rp {{ number_format($setoranDash['outstanding'], 0, ',', '.') }}</p>
                <p class="text-[10px] text-gray-400">Kewajiban setor ke ISP yang belum disetujui</p>
            </div>
        </{{ $uSetAll ? 'a' : 'div' }}>
    </div>
    @endif

    <!-- Charts: Revenue + Total Aktif + Pertumbuhan&Churn (3 kolom di lg) -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-3">

        <!-- Revenue -->
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4">
            <div class="flex items-center justify-between mb-2">
                <div>
                    <h3 class="text-sm font-semibold text-gray-800">Pendapatan</h3>
                    <p class="text-[10px] text-gray-400">12 bulan terakhir</p>
                </div>
                <a href="{{ route('reports.index') }}" class="text-[10px] text-blue-600 hover:underline">Lihat Detail</a>
            </div>
            <div class="flex flex-wrap gap-x-3 gap-y-1 mb-2">
                <span class="flex items-center gap-1 text-[10px] text-gray-500"><span class="inline-block w-5 h-0.5 rounded" style="background:#6366f1"></span>Total</span>
                <span class="flex items-center gap-1 text-[10px] text-gray-500"><span class="inline-block w-5 h-0.5 rounded" style="background:#10b981"></span>Cash</span>
                <span class="flex items-center gap-1 text-[10px] text-gray-500"><span class="inline-block w-5 h-0.5 rounded" style="background:#3b82f6"></span>Transfer</span>
                <span class="flex items-center gap-1 text-[10px] text-gray-500"><span class="inline-block w-5 h-0.5 rounded" style="background:#f59e0b"></span>Doku</span>
            </div>
            @if($hideMitraRevenue)
            <div class="h-[148px] flex flex-col items-center justify-center text-center text-xs text-gray-400">
                <i class="fas fa-lock text-gray-300 text-2xl mb-2"></i>
                Pemasukan mitra hanya dapat dilihat oleh Developer.
            </div>
            @else
            <canvas id="revenueChart" height="148"></canvas>
            @endif
        </div>

        <!-- Total Aktif -->
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4">
            <div class="flex items-center justify-between mb-3">
                <div>
                    <h3 class="text-sm font-semibold text-gray-800">Total Pelanggan Aktif</h3>
                    <p class="text-[10px] text-gray-400">Kumulatif 12 bulan terakhir</p>
                </div>
                <span class="flex items-center gap-1 text-[10px] text-gray-400">
                    <span class="inline-block w-5 h-0.5 rounded" style="background:#3b82f6"></span> Aktif
                </span>
            </div>
            <canvas id="totalActiveChart" height="160"></canvas>
        </div>

        <!-- Pertumbuhan & Churn -->
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4">
            <div class="flex items-center justify-between mb-3">
                <div>
                    <h3 class="text-sm font-semibold text-gray-800">Pertumbuhan & Churn</h3>
                    <p class="text-[10px] text-gray-400">Per bulan, 12 bulan terakhir</p>
                </div>
            </div>
            <div class="flex flex-wrap gap-x-3 gap-y-1 mb-2">
                <span class="flex items-center gap-1 text-[10px] text-gray-500"><span class="inline-block w-5 h-0.5 rounded" style="background:#22c55e"></span>Aktif Baru</span>
                <span class="flex items-center gap-1 text-[10px] text-gray-500"><span class="inline-block w-5 h-0.5 rounded" style="background:#ef4444;opacity:.8"></span>Off Permanen</span>
                <span class="flex items-center gap-1 text-[10px] text-gray-500"><span class="inline-block w-5 h-0.5 rounded" style="background:#a855f7;opacity:.8"></span>Off Sementara</span>
            </div>
            <canvas id="growthChart" height="148"></canvas>
        </div>

    </div>

    <!-- Quick Actions -->
    <div class="bg-white rounded-xl shadow-sm border border-gray-100 px-4 py-3">
        <div class="flex flex-wrap items-center gap-2">
            <span class="text-xs font-semibold text-gray-500 mr-1">Aksi Cepat:</span>
            @if($developerRoleContext->canAccessPermission(auth()->user(), 'invoices.index'))
            <form method="POST" action="{{ route('invoices.bulk-generate') }}" onsubmit="return confirm('Generate invoice untuk bulan ini?')">
                @csrf
                <input type="hidden" name="month" value="{{ now()->format('Y-m') }}">
                <button type="submit" class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-blue-50 text-blue-700 text-xs font-medium rounded-lg hover:bg-blue-100 transition-colors">
                    <i class="fas fa-magic"></i> Generate Invoice Bulan Ini
                </button>
            </form>
            <a href="{{ route('invoices.index', ['status' => 'overdue']) }}" class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-red-50 text-red-700 text-xs font-medium rounded-lg hover:bg-red-100 transition-colors">
                <i class="fas fa-exclamation-triangle"></i> Invoice Overdue
            </a>
            @endif
            @if($developerRoleContext->canAccessPermission(auth()->user(), 'customers.index'))
            <a href="{{ route('customers.index', ['status' => 'isolir']) }}" class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-orange-50 text-orange-700 text-xs font-medium rounded-lg hover:bg-orange-100 transition-colors">
                <i class="fas fa-ban"></i> Pelanggan Suspended
            </a>
            @endif
            @if($developerRoleContext->canAccessPermission(auth()->user(), 'reports.index'))
            <a href="{{ route('reports.index') }}" class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-green-50 text-green-700 text-xs font-medium rounded-lg hover:bg-green-100 transition-colors">
                <i class="fas fa-chart-bar"></i> Lihat Laporan
            </a>
            @endif
        </div>
    </div>

</div>
@endsection

@push('scripts')
<script>
// Broadcast WA ke semua pelanggan isolir (konfirmasi dulu — window.confirm di-override).
function confirmBroadcastIsolir() {
    confirmDialog(
        'Kirim pesan WhatsApp (template Broadcast Isolir) ke SEMUA pelanggan yang sedang isolir? Pastikan template Qiscus sudah dikonfigurasi.',
        function () { document.getElementById('broadcast-isolir-form').submit(); },
        'Ya, Kirim'
    );
}

// Pie chart distribusi pelanggan
new Chart(document.getElementById('customerPieChart'), {
    type: 'pie',
    data: {
        labels: ['Aktif', 'Off Sementara', 'Off Permanen'],
        datasets: [{
            data: [{{ $stats['active_customers'] }}, {{ $stats['off_sementara'] }}, {{ $stats['disconnected'] }}],
            backgroundColor: ['rgba(34,197,94,0.85)', 'rgba(168,85,247,0.85)', 'rgba(239,68,68,0.85)'],
            borderColor:     ['rgba(34,197,94,1)',    'rgba(168,85,247,1)',    'rgba(239,68,68,1)'],
            borderWidth: 2,
        }]
    },
    options: {
        responsive: true,
        plugins: {
            legend: { display: false },
            tooltip: {
                callbacks: {
                    label: ctx => {
                        const total = ctx.dataset.data.reduce((a, b) => a + b, 0);
                        const pct   = total > 0 ? (ctx.parsed / total * 100).toFixed(1) : 0;
                        return ` ${ctx.label}: ${ctx.parsed.toLocaleString('id')} (${pct}%)`;
                    }
                }
            }
        }
    }
});

const growthData = {!! json_encode($customerGrowth) !!};
const gLabels    = growthData.map(d => d.label);

const lineOpts = (color, dashed = false) => ({
    borderColor: color,
    backgroundColor: 'transparent',
    borderWidth: 2,
    borderDash: dashed ? [4, 3] : [],
    pointRadius: 2.5,
    pointBackgroundColor: '#fff',
    pointBorderColor: color,
    pointBorderWidth: 1.5,
    tension: 0.35,
    fill: false,
});

const tooltipLabel = ctx => ctx.dataset.label + ': ' + ctx.raw.toLocaleString('id-ID') + ' pelanggan';

const chartOpts = (beginAtZero, yFmt) => ({
    responsive: true,
    maintainAspectRatio: true,
    interaction: { mode: 'index', intersect: false },
    plugins: { legend: { display: false }, tooltip: { callbacks: { label: tooltipLabel } } },
    scales: {
        y: {
            beginAtZero,
            grid: { color: 'rgba(0,0,0,0.04)' },
            ticks: { font: { size: 10 }, callback: yFmt },
        },
        x: { grid: { display: false }, ticks: { font: { size: 10 } } }
    }
});

// Total Aktif
new Chart(document.getElementById('totalActiveChart'), {
    type: 'line',
    data: {
        labels: gLabels,
        datasets: [{
            ...lineOpts('rgba(59,130,246,0.9)'),
            label: 'Total Aktif',
            data: growthData.map(d => d.cumulative),
            borderWidth: 2.5,
            backgroundColor: 'rgba(59,130,246,0.07)',
            fill: true,
        }]
    },
    options: chartOpts(false, v => v.toLocaleString('id-ID')),
});

// Pertumbuhan & Churn
new Chart(document.getElementById('growthChart'), {
    type: 'line',
    data: {
        labels: gLabels,
        datasets: [
            { ...lineOpts('rgba(34,197,94,0.9)'),        label: 'Aktif Baru',    data: growthData.map(d => d.new) },
            { ...lineOpts('rgba(239,68,68,0.85)',  true), label: 'Off Permanen',  data: growthData.map(d => d.inactive) },
            { ...lineOpts('rgba(168,85,247,0.85)', true), label: 'Off Sementara', data: growthData.map(d => d.temp_off) },
        ]
    },
    options: chartOpts(true, v => Number.isInteger(v) ? v : null),
});

// Revenue (per metode)
const revData = {!! json_encode($monthlyRevenue) !!};
if (document.getElementById('revenueChart')) new Chart(document.getElementById('revenueChart'), {
    type: 'line',
    data: {
        labels: revData.map(d => d.label),
        datasets: [
            {
                ...lineOpts('rgba(99,102,241,0.9)'),
                label: 'Total',
                data: revData.map(d => d.cash + d.transfer + d.doku),
                borderWidth: 2.5,
                backgroundColor: 'rgba(99,102,241,0.06)',
                fill: true,
            },
            {
                ...lineOpts('rgba(16,185,129,0.9)'),
                label: 'Cash',
                data: revData.map(d => d.cash),
            },
            {
                ...lineOpts('rgba(59,130,246,0.9)'),
                label: 'Transfer',
                data: revData.map(d => d.transfer),
            },
            {
                ...lineOpts('rgba(245,158,11,0.9)'),
                label: 'Doku',
                data: revData.map(d => d.doku),
                borderDash: [4, 3],
            },
        ]
    },
    options: {
        responsive: true,
        maintainAspectRatio: true,
        interaction: { mode: 'index', intersect: false },
        plugins: {
            legend: { display: false },
            tooltip: { callbacks: { label: c => c.dataset.label + ': Rp ' + c.raw.toLocaleString('id-ID') } }
        },
        scales: {
            y: {
                beginAtZero: true,
                grid: { color: 'rgba(0,0,0,0.04)' },
                ticks: { font: { size: 10 }, callback: v => 'Rp ' + (v / 1000000).toFixed(0) + 'jt' }
            },
            x: { grid: { display: false }, ticks: { font: { size: 10 } } }
        }
    }
});
</script>

@endpush
