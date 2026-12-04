@extends('layouts.app')
@section('title', 'Laporan ' . $statement->number)
@section('breadcrumb')
<a href="{{ route('investor.index') }}" class="text-gray-400 hover:text-gray-600"><i class="fas fa-handshake-angle mr-1"></i> Bagi Hasil Investor</a>
<span class="text-gray-300 mx-1">/</span>
<span class="text-gray-600">{{ $statement->number }}</span>
@endsection

@use('App\Support\Features\Investor\InvestorService')
@use('App\Support\Features\Investor\InvestorStatement')
@section('content')
@php
    $inp = 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500';
    $tone = ['draft' => 'bg-gray-100 text-gray-700', 'approved' => 'bg-yellow-100 text-yellow-800', 'paid' => 'bg-green-100 text-green-700'];
    $s = $statement;
    $pct = rtrim(rtrim(number_format((float) $s->share_percent, 2, ',', ''), '0'), ',');
@endphp
<div class="space-y-5">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">{{ $s->number }} <span class="ml-2 align-middle px-2 py-0.5 rounded-full text-xs font-medium {{ $tone[$s->status] ?? '' }}">{{ $s->statusLabel() }}</span></h1>
            <p class="text-gray-500 text-sm mt-1">{{ $s->investor?->name ?? '-' }} · <a href="{{ $s->contract ? route('investor.contracts.show', $s->contract_id) : '#' }}" class="text-blue-600 hover:underline">{{ $s->contract?->name ?? '-' }}</a> · {{ $s->periodLabel() }} · {{ \App\Support\Features\Investor\InvestorContract::BASIS[$s->basis] ?? $s->basis }}</p>
            <p class="text-xs text-gray-400 mt-1">Dihitung {{ $s->generated_at?->format('d/m/Y H:i') }}@if($s->approved_at) · disetujui {{ $s->approved_at->format('d/m/Y H:i') }} oleh {{ $s->approver?->name ?? '-' }}@endif @if($s->paid_at) · dibayar {{ $s->paid_at->format('d/m/Y') }} oleh {{ $s->payer?->name ?? '-' }}@endif</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('investor.statements.pdf', $s->id) }}" class="inline-flex items-center gap-2 px-4 py-2 bg-white border border-gray-300 text-gray-700 text-sm rounded-xl hover:bg-gray-50"><i class="fas fa-file-pdf text-red-500"></i> PDF</a>
            <a href="{{ route('investor.statements.lines.export', $s->id) }}" class="inline-flex items-center gap-2 px-4 py-2 bg-white border border-gray-300 text-gray-700 text-sm rounded-xl hover:bg-gray-50" title="Ekspor rincian baris laporan"><i class="fas fa-file-excel text-green-600"></i> Excel</a>
            @if($canManage && $s->isDraft())
            <form method="POST" action="{{ route('investor.statements.regenerate.update', $s->id) }}">
                @csrf @method('PUT')
                <button class="inline-flex items-center gap-2 px-4 py-2 bg-white border border-gray-300 text-gray-700 text-sm rounded-xl hover:bg-gray-50"><i class="fas fa-rotate"></i> Hitung Ulang</button>
            </form>
            @endif
            @if($canPayout && $s->status === 'draft')
            <form method="POST" action="{{ route('investor.payout.approve', $s->id) }}" onsubmit="return confirm('Setujui laporan ini? Laporan yang disetujui tidak bisa dihitung ulang.')">
                @csrf
                <button class="inline-flex items-center gap-2 px-4 py-2 bg-yellow-500 text-white text-sm font-medium rounded-xl hover:bg-yellow-600"><i class="fas fa-check"></i> Setujui</button>
            </form>
            @endif
            @if($canPayout && $s->status === 'approved')
            <form method="POST" action="{{ route('investor.payout.revert', $s->id) }}" onsubmit="return confirm('Batalkan persetujuan dan kembalikan ke draft?')">
                @csrf
                <button class="inline-flex items-center gap-2 px-4 py-2 bg-white border border-gray-300 text-gray-700 text-sm rounded-xl hover:bg-gray-50"><i class="fas fa-rotate-left"></i> Batal Setujui</button>
            </form>
            @endif
        </div>
    </div>

    <div class="grid grid-cols-2 lg:grid-cols-6 gap-3">
        @foreach([
            ['Pelanggan / Item', $s->customers_count . ' / ' . $s->items_count, 'text-gray-800'],
            ['Nominal', InvestorService::rp($s->gross_amount), 'text-gray-800'],
            ['PPN Dikeluarkan', InvestorService::rp($s->tax_amount), 'text-gray-600'],
            ['Dasar', InvestorService::rp($s->base_amount), 'text-gray-800'],
            ['Bagi Hasil ' . $pct . '%', InvestorService::rp($s->share_amount), 'text-blue-600'],
            ['Bersih (− ' . InvestorService::rp($s->cost_amount) . ')', InvestorService::rp($s->net_amount), 'text-green-600'],
        ] as [$label, $val, $cls])
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm px-4 py-3">
            <p class="text-xs text-gray-500">{{ $label }}</p>
            <p class="text-lg font-bold {{ $cls }}">{{ $val }}</p>
        </div>
        @endforeach
    </div>
    @if($s->capped)
    <div class="px-4 py-2.5 bg-blue-50 border border-blue-200 text-blue-800 text-sm rounded-xl"><i class="fas fa-flag-checkered mr-1"></i> Nilai bersih dibatasi sisa modal — kontrak mencapai balik modal pada laporan ini.</div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
        {{-- Rincian --}}
        <div class="lg:col-span-2 bg-white rounded-xl shadow-sm border border-gray-100">
            <div class="px-5 py-3 border-b border-gray-100"><h2 class="font-semibold text-gray-800"><i class="fas fa-list text-blue-500 mr-1"></i> Rincian</h2></div>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                        <tr><th class="px-4 py-3 text-left">Pelanggan</th><th class="px-4 py-3 text-left">Invoice</th><th class="px-4 py-3 text-left">Tanggal</th><th class="px-4 py-3 text-right">Nominal</th><th class="px-4 py-3 text-right">PPN</th><th class="px-4 py-3 text-right">Bagi Hasil</th></tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse($lines as $l)
                        <tr class="hover:bg-gray-50">
                            <td class="px-4 py-2">{{ $l->customer_name ?? ('#' . $l->customer_id) }}<div class="text-xs text-gray-400">{{ $l->area_name }}</div></td>
                            <td class="px-4 py-2">@if($l->invoice_id && \Illuminate\Support\Facades\Route::has('invoices.show'))<a href="{{ route('invoices.show', $l->invoice_id) }}" class="text-blue-600 hover:underline">{{ $l->invoice_number }}</a>@else {{ $l->invoice_number }} @endif</td>
                            <td class="px-4 py-2 text-gray-600">{{ $l->ref_date?->format('d/m/Y') }}</td>
                            <td class="px-4 py-2 text-right">{{ InvestorService::rp($l->amount) }}</td>
                            <td class="px-4 py-2 text-right text-gray-500">{{ InvestorService::rp($l->tax_amount) }}</td>
                            <td class="px-4 py-2 text-right">{{ InvestorService::rp($l->share_amount) }}</td>
                        </tr>
                        @empty
                        <tr><td colspan="6" class="px-4 py-6 text-center text-gray-400">Tidak ada pembayaran / tagihan pada periode ini.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($lines->hasPages())<div class="px-5 py-3 border-t border-gray-100">{{ $lines->links() }}</div>@endif
        </div>

        <div class="space-y-5">
            {{-- Investor & balik modal --}}
            <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5 text-sm space-y-1">
                <h2 class="font-semibold text-gray-800 mb-2"><i class="fas fa-user-tie text-blue-500 mr-1"></i> Investor</h2>
                <p>{{ $s->investor?->name }}</p>
                <p class="text-gray-500">{{ $s->investor?->phone ?: 'WA -' }}</p>
                <p class="text-gray-500">{{ $s->investor?->bankLabel() }}</p>
                @if($payback && $payback['capital'] > 0)
                <div class="pt-2">
                    <div class="w-full bg-gray-100 rounded-full h-2"><div class="bg-green-500 h-2 rounded-full" style="width: {{ min(100, $payback['percent']) }}%"></div></div>
                    <p class="text-xs text-gray-500 mt-1">Balik modal {{ $payback['percent'] }}% · dibayar {{ InvestorService::rp($payback['paid']) }} dari {{ InvestorService::rp($payback['capital']) }}</p>
                </div>
                @endif
                @if($shareUrl)<p class="pt-2 text-xs"><i class="fas fa-link text-green-600"></i> <a href="{{ $shareUrl }}" target="_blank" class="text-green-700 hover:underline break-all">{{ $shareUrl }}</a></p>@endif
            </div>

            {{-- Pembayaran --}}
            @if($s->status === 'paid')
            <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5 text-sm space-y-1">
                <h2 class="font-semibold text-gray-800 mb-2"><i class="fas fa-money-check-dollar text-green-600 mr-1"></i> Pembayaran</h2>
                <p>{{ $s->paid_at?->format('d/m/Y') }} · {{ InvestorStatement::PAYOUT_METHODS[$s->payout_method] ?? $s->payout_method }}</p>
                @if($s->payout_reference)<p class="text-gray-500">Ref: {{ $s->payout_reference }}</p>@endif
                @if($s->proof_path)<p><a href="{{ route('investor.statements.proof', $s->id) }}" target="_blank" class="text-blue-600 hover:underline"><i class="fas fa-paperclip"></i> Bukti pembayaran</a></p>@endif
                @if($s->finance_transaction_id)<p class="text-gray-500">Tercatat di Transaksi Kas (#{{ $s->finance_transaction_id }}).</p>@endif
                @if($s->notes)<p class="text-gray-500 whitespace-pre-line">{{ $s->notes }}</p>@endif
            </div>
            @elseif($canPayout && $s->status === 'approved')
            <form method="POST" action="{{ route('investor.payout.pay', $s->id) }}" enctype="multipart/form-data" class="bg-white rounded-xl border border-gray-100 shadow-sm p-5 space-y-3">
                @csrf
                <h2 class="font-semibold text-gray-800"><i class="fas fa-money-check-dollar text-green-600 mr-1"></i> Tandai Dibayar — {{ InvestorService::rp($s->net_amount) }}</h2>
                <div><label class="block text-xs text-gray-500">Tanggal bayar</label><input type="date" name="paid_at" value="{{ old('paid_at', now()->toDateString()) }}" required class="{{ $inp }}"></div>
                <div><label class="block text-xs text-gray-500">Metode</label>
                    <select name="payout_method" class="{{ $inp }} bg-white">@foreach(InvestorStatement::PAYOUT_METHODS as $k => $v)<option value="{{ $k }}" @selected(old('payout_method') === $k)>{{ $v }}</option>@endforeach</select>
                </div>
                <div><label class="block text-xs text-gray-500">No. referensi transfer</label><input type="text" name="payout_reference" value="{{ old('payout_reference') }}" maxlength="120" class="{{ $inp }}"></div>
                <div><label class="block text-xs text-gray-500">Bukti (JPG/PNG/PDF, maks 5 MB)</label><input type="file" name="proof" accept=".jpg,.jpeg,.png,.webp,.pdf" class="block w-full text-sm"></div>
                @if($accounts->isNotEmpty())
                <div><label class="block text-xs text-gray-500">Catat pengeluaran di Transaksi Kas (opsional)</label>
                    <select name="finance_account_id" class="{{ $inp }} bg-white"><option value="">— tidak dicatat —</option>@foreach($accounts as $a)<option value="{{ $a->id }}">{{ $a->name }}</option>@endforeach</select>
                </div>
                @if($categories->isNotEmpty())
                <div><label class="block text-xs text-gray-500">Kategori pengeluaran</label>
                    <select name="finance_category_id" class="{{ $inp }} bg-white"><option value="">— tanpa kategori —</option>@foreach($categories as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select>
                </div>
                @endif
                @endif
                <div><label class="block text-xs text-gray-500">Catatan</label><textarea name="notes" rows="2" maxlength="2000" class="{{ $inp }}">{{ old('notes') }}</textarea></div>
                <button class="w-full px-4 py-2 bg-green-600 text-white text-sm font-medium rounded-xl hover:bg-green-700" onclick="return confirm('Tandai laporan ini sudah dibayar?')"><i class="fas fa-check-double mr-1"></i> Tandai Dibayar</button>
            </form>
            @endif

            {{-- WA --}}
            @if(!$s->isDraft())
            <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5 space-y-2">
                <h2 class="font-semibold text-gray-800"><i class="fab fa-whatsapp text-green-600 mr-1"></i> Ringkasan WA</h2>
                <pre class="text-xs whitespace-pre-wrap bg-gray-50 rounded-lg p-3 text-gray-700">{{ $waPreview }}</pre>
                @if($s->wa_sent_at)<p class="text-xs text-gray-400">Terakhir dikirim {{ $s->wa_sent_at->format('d/m/Y H:i') }}</p>@endif
                @if($canManage)
                <form method="POST" action="{{ route('investor.statements.wa.store', $s->id) }}">
                    @csrf
                    <button class="px-4 py-2 bg-green-600 text-white text-sm rounded-xl hover:bg-green-700" @disabled(!$s->investor?->phone)><i class="fab fa-whatsapp mr-1"></i> Kirim ke Investor</button>
                </form>
                @endif
            </div>
            @endif
        </div>
    </div>
</div>
@endsection
