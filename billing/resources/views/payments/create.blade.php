@extends('layouts.app')
@section('title', 'Catat Pembayaran')
@section('breadcrumb')
<a href="{{ route('payments.index') }}" class="text-gray-400 hover:text-gray-600">Pembayaran</a>
<span class="mx-2 text-gray-300">/</span>
<span class="text-gray-600">Catat Pembayaran</span>
@endsection

@section('content')
<div class="max-w-xl mx-auto">
    <div class="flex items-center justify-between mb-6">
        <h1 class="text-2xl font-bold text-gray-800">Catat Pembayaran</h1>
        <a href="{{ $invoice->is_manual ? route('invoices.manual.show', $invoice) : route('invoices.show', $invoice) }}" class="inline-flex items-center gap-2 px-4 py-2 bg-white text-gray-700 text-sm font-medium rounded-xl border border-gray-200 hover:bg-gray-50">
            <i class="fas fa-arrow-left"></i> Kembali ke Invoice
        </a>
    </div>

    <!-- Invoice Info -->
    <div class="bg-blue-50 border border-blue-200 rounded-xl p-5 mb-6">
        <div class="flex items-center justify-between">
            <div>
                <p class="text-sm font-semibold text-blue-800">{{ $invoice->invoice_number }}</p>
                <p class="text-base font-bold text-blue-900 mt-1">{{ $invoice->customer->name }}</p>
                <p class="text-sm text-blue-600 mt-1">
                    Total: Rp {{ number_format($invoice->total_amount, 0, ',', '.') }} &bull;
                    Sisa: <strong>Rp {{ number_format($invoice->total_amount - $invoice->paid_amount, 0, ',', '.') }}</strong>
                </p>
            </div>
            <div class="text-right">
                <span class="badge-{{ $invoice->status }}">{{ ucfirst($invoice->status) }}</span>
            </div>
        </div>
    </div>

    <form method="POST" action="{{ route('payments.store', $invoice) }}" class="space-y-5">
        @csrf

        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-6 space-y-5">
            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Jumlah Bayar (Rp) <span class="text-red-500">*</span></label>
                <div class="relative">
                    <span class="absolute left-4 top-1/2 -translate-y-1/2 text-gray-400 text-sm font-medium">Rp</span>
                    <input type="number" name="amount" value="{{ old('amount', $invoice->total_amount - $invoice->paid_amount) }}"
                           min="1" max="{{ $invoice->total_amount - $invoice->paid_amount }}" required
                           class="w-full pl-10 pr-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 font-mono">
                </div>
                @error('amount')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
                <p class="text-xs text-gray-400 mt-1">Maksimal: Rp {{ number_format($invoice->total_amount - $invoice->paid_amount, 0, ',', '.') }}</p>
            </div>

            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Metode Pembayaran <span class="text-red-500">*</span></label>
                <div class="grid grid-cols-3 gap-3">
                    @foreach(['cash' => ['label' => 'Cash', 'icon' => 'fa-money-bill'], 'transfer' => ['label' => 'Transfer', 'icon' => 'fa-university'], 'midtrans' => ['label' => 'Midtrans', 'icon' => 'fa-credit-card'], 'xendit' => ['label' => 'Xendit', 'icon' => 'fa-credit-card'], 'doku' => ['label' => 'DOKU', 'icon' => 'fa-wallet']] as $val => $opt)
                    <label class="relative cursor-pointer">
                        <input type="radio" name="method" value="{{ $val }}" class="peer sr-only" {{ old('method', 'cash') === $val ? 'checked' : '' }}>
                        <div class="p-3 border-2 border-gray-200 rounded-xl text-center peer-checked:border-blue-500 peer-checked:bg-blue-50 hover:bg-gray-50 transition-colors">
                            <i class="fas {{ $opt['icon'] }} text-gray-400 peer-checked:text-blue-500 mb-1 block"></i>
                            <span class="text-xs font-medium text-gray-700">{{ $opt['label'] }}</span>
                        </div>
                    </label>
                    @endforeach
                </div>
                @error('method')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
            </div>

            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Catatan</label>
                <input type="text" name="notes" value="{{ old('notes') }}"
                       class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                       placeholder="No. referensi, bukti transfer, dll (opsional)">
            </div>
        </div>

        <div class="flex items-center justify-end gap-3">
            <a href="{{ route('invoices.show', $invoice) }}" class="px-6 py-2.5 bg-white text-gray-700 text-sm font-medium rounded-xl border border-gray-200 hover:bg-gray-50">Batal</a>
            <button type="submit" class="inline-flex items-center gap-2 px-6 py-2.5 bg-green-600 text-white text-sm font-medium rounded-xl hover:bg-green-700 transition-colors">
                <i class="fas fa-check"></i> Konfirmasi Pembayaran
            </button>
        </div>
    </form>
</div>
@endsection
