@extends('layouts.app')
@section('title', 'Edit Invoice')
@section('breadcrumb')
<a href="{{ route('invoices.index') }}" class="text-gray-400 hover:text-gray-600">Invoice</a>
<span class="mx-2 text-gray-300">/</span>
<a href="{{ route('invoices.show', $invoice) }}" class="text-gray-400 hover:text-gray-600">{{ $invoice->invoice_number }}</a>
<span class="mx-2 text-gray-300">/</span>
<span class="text-gray-600">Edit</span>
@endsection

@section('content')
<div class="max-w-2xl mx-auto">
    <div class="flex items-center justify-between mb-6">
        <h1 class="text-2xl font-bold text-gray-800">Edit Invoice</h1>
        <a href="{{ route('invoices.show', $invoice) }}" class="inline-flex items-center gap-2 px-4 py-2 bg-white text-gray-700 text-sm font-medium rounded-xl border border-gray-200 hover:bg-gray-50">
            <i class="fas fa-arrow-left"></i> Kembali
        </a>
    </div>

    <form method="POST" action="{{ route('invoices.update', $invoice) }}" class="space-y-5">
        @csrf
        @method('PUT')

        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-6 space-y-5">

            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Nomor Invoice <span class="text-red-500">*</span></label>
                <input type="text" name="invoice_number"
                       value="{{ old('invoice_number', $invoice->invoice_number) }}" required maxlength="50"
                       class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-500 @error('invoice_number') border-red-400 @enderror">
                @error('invoice_number')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
                <p class="text-[11px] text-gray-400 mt-1">Harus unik di Perusahaan A &amp; B. Ubah bila perlu memperbaiki nomor yang bentrok.</p>
            </div>

            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1.5">Tanggal Invoice <span class="text-red-500">*</span></label>
                    <input type="date" name="invoice_date"
                           value="{{ old('invoice_date', \Carbon\Carbon::parse($invoice->invoice_date ?? $invoice->created_at)->format('Y-m-d')) }}" required
                           class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1.5">Jatuh Tempo <span class="text-red-500">*</span></label>
                    <input type="date" name="due_date"
                           value="{{ old('due_date', \Carbon\Carbon::parse($invoice->due_date)->format('Y-m-d')) }}" required
                           class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
            </div>

            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Periode Tagihan <span class="text-red-500">*</span></label>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="text-xs text-gray-500 mb-1 block">Mulai</label>
                        <input type="date" name="period_start" id="edit_period_start"
                               value="{{ old('period_start', \Carbon\Carbon::parse($invoice->period_start)->format('Y-m-d')) }}" required
                               oninput="calcProrate()"
                               class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                    <div>
                        <label class="text-xs text-gray-500 mb-1 block">Akhir <span class="text-gray-400">(bisa diubah)</span></label>
                        <input type="date" name="period_end" id="edit_period_end"
                               value="{{ old('period_end', \Carbon\Carbon::parse($invoice->period_end)->format('Y-m-d')) }}" required
                               oninput="calcProrate()"
                               class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                </div>
            </div>

            {{-- Prorate Preview — PPN inklusif: harga di-prorate dulu (hasil prorate sudah termasuk PPN),
                 PPN dipisah dari dalam hasil prorate, lalu ditambah biaya admin. --}}
            <div class="rounded-xl border border-blue-100 bg-blue-50 p-4 text-sm space-y-1.5">
                <div class="flex justify-between items-center">
                    <span class="text-gray-500">Harga Paket (penuh)</span>
                    <span class="font-mono text-gray-400">Rp {{ number_format($invoice->package->price, 0, ',', '.') }}</span>
                </div>
                <div class="flex justify-between items-center">
                    <span class="text-gray-500" id="prorate_days_label">Periode</span>
                    <span id="prorate_days_val" class="font-mono text-xs">—</span>
                </div>
                <div class="flex justify-between items-center">
                    <span class="text-gray-700 font-semibold">Hasil Prorate (termasuk PPN)</span>
                    <span id="prorate_gross_val" class="font-mono font-semibold">—</span>
                </div>
                @if($invoice->tax_percent > 0)
                <div class="flex justify-between items-center pl-3">
                    <span class="text-gray-400 text-xs">— DPP (di luar PPN)</span>
                    <span id="prorate_subtotal_val" class="font-mono text-xs text-gray-500">—</span>
                </div>
                <div class="flex justify-between items-center pl-3">
                    <span class="text-orange-500 text-xs">— PPN ({{ rtrim(rtrim(number_format($invoice->tax_percent, 2, '.', ''), '0'), '.') }}%)</span>
                    <span id="prorate_tax_val" class="font-mono text-xs text-orange-600">—</span>
                </div>
                @endif
                <div class="flex justify-between items-center" id="prorate_admin_row">
                    <span class="text-blue-500">Biaya Admin</span>
                    <span id="prorate_admin_val" class="font-mono text-blue-600">—</span>
                </div>
                <div class="flex justify-between items-center" id="prorate_disc_row">
                    <span class="text-green-600">Diskon</span>
                    <span id="prorate_disc_val" class="font-mono text-green-600">—</span>
                </div>
                <div class="flex justify-between items-center border-t border-blue-200 pt-2">
                    <span class="font-semibold text-gray-700">Total</span>
                    <span id="prorate_total_val" class="font-mono font-bold text-blue-700">—</span>
                </div>
            </div>

            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Diskon (Rp)</label>
                <input type="number" name="discount_amount" id="edit_discount"
                       value="{{ old('discount_amount', $invoice->discount_amount) }}" min="0"
                       oninput="calcProrate()"
                       class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>

            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Status <span class="text-red-500">*</span></label>
                <select name="status" required class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                    @foreach(['unpaid' => 'Unpaid', 'partial' => 'Partial', 'overdue' => 'Overdue', 'cancelled' => 'Cancelled'] as $val => $lbl)
                    <option value="{{ $val }}" {{ old('status', $invoice->status) === $val ? 'selected' : '' }}>{{ $lbl }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Catatan</label>
                <textarea name="notes" rows="3"
                          class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">{{ old('notes', $invoice->notes) }}</textarea>
            </div>
        </div>

        <div class="flex items-center justify-end gap-3">
            <a href="{{ route('invoices.show', $invoice) }}" class="px-6 py-2.5 bg-white text-gray-700 text-sm font-medium rounded-xl border border-gray-200 hover:bg-gray-50">Batal</a>
            <button type="submit" class="inline-flex items-center gap-2 px-6 py-2.5 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700 transition-colors">
                <i class="fas fa-save"></i> Simpan
            </button>
        </div>
    </form>
</div>
@endsection
@push('scripts')
<script>
const _packagePrice = {{ (float) $invoice->package->price }};
const _taxPercent   = {{ (float) $invoice->tax_percent }};

function calcProrate() {
    const startVal = document.getElementById('edit_period_start').value;
    const endInput = document.getElementById('edit_period_end');
    const discount = parseFloat(document.getElementById('edit_discount').value) || 0;

    if (!startVal) return;

    const start      = new Date(startVal);
    const startDay   = start.getDate();
    const daysInMonth = new Date(start.getFullYear(), start.getMonth() + 1, 0).getDate();

    const monthNames = ['Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];

    // Akhir periode HORMATI input admin. Kalau kosong / lebih kecil dari mulai,
    // default-kan ke akhir bulan periode mulai.
    let end = endInput.value ? new Date(endInput.value) : null;
    if (!end || end < start) {
        const endStr = start.getFullYear() + '-' + String(start.getMonth()+1).padStart(2,'0') + '-' + String(daysInMonth).padStart(2,'0');
        endInput.value = endStr;
        end = new Date(endStr);
    }
    const lastDay       = new Date(start.getFullYear(), start.getMonth() + 1, 0).getDate();
    const endsAtMonthEnd = end.getMonth() === start.getMonth() && end.getDate() === lastDay;
    const selectedDays  = Math.max(1, Math.round((end - start) / 86400000) + 1);

    let subtotal, periodLabel, labelClass;

    if (startDay >= 26) {
        // Gratis: nominal 0, langsung lunas
        subtotal    = 0;
        periodLabel = 'Gratis / Lunas Otomatis — Rp 0';
        labelClass  = 'text-blue-600 font-semibold';
    } else if (startDay <= 7 && endsAtMonthEnd) {
        // Bulan penuh (mulai 1–7 & berakhir akhir bulan)
        subtotal    = _packagePrice;
        periodLabel = monthNames[start.getMonth()] + ' ' + start.getFullYear();
        labelClass  = 'text-gray-600';
    } else {
        // Prorate berdasarkan jumlah hari periode terpilih
        subtotal    = Math.round(_packagePrice * selectedDays / daysInMonth);
        periodLabel = `Prorate ${selectedDays}/${daysInMonth} hari`;
        labelClass  = 'text-orange-600 font-semibold';
    }

    // PPN INKLUSIF: 'subtotal' di atas = hasil prorate yang SUDAH termasuk PPN.
    // PPN dipisah dari dalamnya (rumus mundur), bukan ditambahkan di atasnya.
    const isFree    = startDay >= 26;
    const grossPrice = subtotal; // hasil prorate, termasuk PPN
    const taxAmount = isFree ? 0 : Math.round(grossPrice * _taxPercent / (100 + _taxPercent));
    const dpp       = grossPrice - taxAmount;
    const adminFee  = isFree ? 0 : {{ (int) ($invoice->admin_fee ?? 5000) }};
    const discApplied = isFree ? 0 : discount;
    const total     = grossPrice + adminFee - discApplied; // total = hasil prorate + admin - diskon
    const fmt = n => 'Rp ' + Math.max(0, n).toLocaleString('id-ID');

    const isProrate = !isFree && !(startDay <= 7 && endsAtMonthEnd);
    document.getElementById('prorate_days_label').textContent = isProrate ? 'Prorate' : 'Periode';
    document.getElementById('prorate_days_val').innerHTML = `<span class="${labelClass}">${periodLabel}</span>`;
    document.getElementById('prorate_gross_val').textContent = fmt(grossPrice);
    const dppEl = document.getElementById('prorate_subtotal_val');
    if (dppEl) dppEl.textContent = fmt(dpp);
    const taxEl = document.getElementById('prorate_tax_val');
    if (taxEl) taxEl.textContent = fmt(taxAmount);

    const adminRow = document.getElementById('prorate_admin_row');
    const adminEl  = document.getElementById('prorate_admin_val');
    if (adminRow) adminRow.style.display = adminFee > 0 ? '' : 'none';
    if (adminEl)  adminEl.textContent = fmt(adminFee);

    const discRow = document.getElementById('prorate_disc_row');
    const discEl  = document.getElementById('prorate_disc_val');
    if (discRow) discRow.style.display = discApplied > 0 ? '' : 'none';
    if (discEl)  discEl.textContent = '- ' + fmt(discApplied);

    document.getElementById('prorate_total_val').textContent = fmt(total);
}

document.addEventListener('DOMContentLoaded', calcProrate);
</script>
@endpush
