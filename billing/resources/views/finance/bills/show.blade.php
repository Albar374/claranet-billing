@extends('layouts.app')

@section('title', 'Tagihan ' . $bill->bill_number)

@section('content')
@php
    $canEdit = auth()->user()->canEditMenu('finance.bills.index');
    $isOpen  = in_array($bill->status, \App\Models\FinanceBill::OPEN_STATUSES, true);
    // Kelas literal (bukan interpolasi) agar terdeteksi Tailwind saat build.
    $badge = ['unpaid' => 'bg-red-100 text-red-700', 'partial' => 'bg-amber-100 text-amber-700', 'paid' => 'bg-green-100 text-green-700', 'void' => 'bg-gray-100 text-gray-500'];
@endphp
<div class="max-w-5xl mx-auto space-y-6">

    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <a href="{{ route('finance.bills.index') }}" class="text-sm text-gray-400 hover:text-gray-600"><i class="fas fa-arrow-left"></i> Kembali</a>
            <h1 class="text-2xl font-bold text-gray-800 mt-1 flex flex-wrap items-center gap-2">
                {{ $bill->supplier_name }}
                <span class="px-2 py-0.5 rounded-full text-xs font-medium {{ $badge[$bill->status] ?? 'bg-gray-100 text-gray-500' }}">{{ $bill->status_label }}</span>
                @if($bill->is_overdue)<span class="px-2 py-0.5 rounded-full text-xs font-medium bg-red-600 text-white">Lewat jatuh tempo</span>@endif
            </h1>
            <p class="text-sm text-gray-500 mt-1 font-mono">{{ $bill->bill_number }}</p>
        </div>
        @if($canEdit && $bill->status !== 'void')
        <div class="flex gap-2">
            <a href="{{ route('finance.bills.edit', $bill) }}" class="inline-flex items-center gap-2 px-3 py-2 rounded-xl text-sm font-medium border border-gray-300 text-gray-700 hover:bg-gray-50"><i class="fas fa-pen"></i> Edit</a>
            @if($bill->payments->isEmpty())
            <form method="POST" action="{{ route('finance.bills.void.update', $bill) }}" onsubmit="return confirm('Batalkan (void) tagihan ini? Tagihan tidak lagi dihitung sebagai hutang.')">
                @csrf @method('PATCH')
                <button class="inline-flex items-center gap-2 px-3 py-2 rounded-xl text-sm font-medium border border-red-200 text-red-600 hover:bg-red-50"><i class="fas fa-ban"></i> Void</button>
            </form>
            @endif
        </div>
        @endif
    </div>

    @if(session('success'))<div class="p-4 bg-green-50 border border-green-200 rounded-xl text-green-700 text-sm">&#10004; {{ session('success') }}</div>@endif
    @if(session('error'))<div class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-700 text-sm">&#9888; {{ session('error') }}</div>@endif
    @if($errors->any())
    <div class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-700 text-sm">
        <ul class="list-disc list-inside">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
    </div>
    @endif

    {{-- Ringkasan nominal --}}
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
            <p class="text-xs text-gray-500">Nominal Tagihan</p>
            <p class="text-xl font-bold text-gray-800">{{ format_currency($bill->amount) }}</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
            <p class="text-xs text-gray-500">Sudah Dibayar</p>
            <p class="text-xl font-bold text-green-600">{{ format_currency($bill->paid_amount) }}</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
            <p class="text-xs text-gray-500">Sisa Hutang</p>
            <p class="text-xl font-bold {{ $bill->remaining > 0 ? 'text-red-600' : 'text-gray-400' }}">{{ format_currency($bill->remaining) }}</p>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        {{-- Info tagihan --}}
        <div class="lg:col-span-2 bg-white rounded-xl border border-gray-100 shadow-sm p-5">
            <h2 class="text-sm font-semibold text-gray-700 mb-4">Detail Tagihan</h2>
            <dl class="grid grid-cols-1 sm:grid-cols-2 gap-x-6 gap-y-3 text-sm">
                <div><dt class="text-xs text-gray-400">Supplier / Vendor</dt><dd class="text-gray-800">{{ $bill->supplier_name }}</dd></div>
                <div><dt class="text-xs text-gray-400">Kategori</dt><dd class="text-gray-800">{{ $bill->category->name ?? '—' }}</dd></div>
                <div><dt class="text-xs text-gray-400">Tanggal Tagihan</dt><dd class="text-gray-800">{{ $bill->bill_date->format('d/m/Y') }}</dd></div>
                <div><dt class="text-xs text-gray-400">Jatuh Tempo</dt><dd class="{{ $bill->is_overdue ? 'text-red-600 font-semibold' : 'text-gray-800' }}">{{ $bill->due_date->format('d/m/Y') }}</dd></div>
                <div class="sm:col-span-2"><dt class="text-xs text-gray-400">Keterangan</dt><dd class="text-gray-800 whitespace-pre-line">{{ $bill->description ?: '—' }}</dd></div>
                <div><dt class="text-xs text-gray-400">Lampiran</dt><dd>@if($bill->attachment)<a href="{{ asset('storage/'.$bill->attachment) }}" target="_blank" class="text-blue-600 hover:underline"><i class="fas fa-paperclip"></i> Lihat lampiran</a>@else <span class="text-gray-800">—</span> @endif</dd></div>
                <div><dt class="text-xs text-gray-400">Dibuat oleh</dt><dd class="text-gray-800">{{ $bill->createdBy->name ?? '—' }} · {{ $bill->created_at?->format('d/m/Y H:i') }}</dd></div>
            </dl>
        </div>

        {{-- Form bayar --}}
        <div id="bayar" class="bg-white rounded-xl border border-gray-100 shadow-sm p-5">
            <h2 class="text-sm font-semibold text-gray-700 mb-4">Bayar Hutang</h2>
            @if(!$isOpen)
                <p class="text-sm text-gray-400">{{ $bill->status === 'paid' ? 'Tagihan sudah lunas.' : 'Tagihan dibatalkan.' }}</p>
            @elseif(!$canEdit)
                <p class="text-sm text-gray-400">Anda hanya memiliki akses lihat.</p>
            @else
            <form method="POST" action="{{ route('finance.bills.payments.store', $bill) }}" class="space-y-3"
                  onsubmit="return confirm('Catat pembayaran ini? Akan dibuat transaksi pengeluaran pada akun yang dipilih.')">
                @csrf
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Bayar dari Akun *</label>
                    <select name="account_id" required class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                        <option value="">— pilih —</option>
                        @foreach($accounts as $a)
                        <option value="{{ $a->id }}" @selected(old('account_id') == $a->id)>{{ $a->name }} — saldo {{ format_currency($a->current_balance) }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Jumlah (Rp) *</label>
                    <input type="number" step="0.01" min="0.01" max="{{ $bill->remaining }}" name="amount" value="{{ old('amount', $bill->remaining) }}" required class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                    <p class="text-[11px] text-gray-400 mt-1">Isi kurang dari sisa untuk pembayaran sebagian.</p>
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Tanggal Bayar *</label>
                    <input type="date" name="paid_at" value="{{ old('paid_at', now()->toDateString()) }}" required class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Catatan</label>
                    <input type="text" name="notes" value="{{ old('notes') }}" maxlength="255" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm" placeholder="mis. Transfer BCA ref 123">
                </div>
                <button type="submit" class="w-full px-4 py-2 rounded-lg text-sm font-medium text-white bg-green-600 hover:bg-green-700"><i class="fas fa-money-bill-wave"></i> Bayar</button>
            </form>
            @endif
        </div>
    </div>

    {{-- Riwayat pembayaran --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
        <div class="px-5 py-4 border-b border-gray-100">
            <h2 class="text-sm font-semibold text-gray-700">Riwayat Pembayaran</h2>
            <p class="text-xs text-gray-400 mt-0.5">Membatalkan pembayaran juga menghapus transaksi pengeluaran kas terkait.</p>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead>
                    <tr class="border-b border-gray-200 bg-gray-50">
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Tanggal</th>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Akun</th>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">No. Transaksi Kas</th>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Catatan</th>
                        <th class="px-4 py-2 text-right text-xs font-semibold text-gray-500 uppercase">Jumlah</th>
                        <th class="px-4 py-2"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @forelse($bill->payments as $p)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-2 text-sm text-gray-500 whitespace-nowrap">{{ $p->paid_at->format('d/m/Y') }}</td>
                        <td class="px-4 py-2 text-sm text-gray-700">{{ $p->account->name ?? '—' }}</td>
                        <td class="px-4 py-2 text-xs font-mono text-gray-400">{{ $p->transaction->trx_number ?? '—' }}</td>
                        <td class="px-4 py-2 text-sm text-gray-500">
                            {{ $p->notes ?: '—' }}
                            <span class="block text-[11px] text-gray-400">{{ $p->createdBy->name ?? '' }}</span>
                        </td>
                        <td class="px-4 py-2 text-sm text-right font-semibold text-red-600 whitespace-nowrap">−{{ format_currency($p->amount) }}</td>
                        <td class="px-4 py-2 text-right">
                            @if($canEdit)
                            <form method="POST" action="{{ route('finance.bills.payments.destroy', [$bill, $p]) }}" onsubmit="return confirm('Batalkan pembayaran ini? Transaksi pengeluaran kas terkait akan dihapus dan sisa hutang bertambah kembali.')">
                                @csrf @method('DELETE')
                                <button class="p-1.5 text-gray-400 hover:text-red-600 rounded-lg hover:bg-red-50" title="Batalkan pembayaran"><i class="fas fa-rotate-left text-xs"></i></button>
                            </form>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="6" class="px-4 py-8 text-center text-gray-400">Belum ada pembayaran.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

{{-- Dropdown akun bisa dicari --}}
@include('partials.searchable-select')
@endsection
