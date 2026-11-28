@php
    $kemitraanMode = $kemitraanMode ?? false;
    // Mode modal: render minimal tanpa sidebar/topbar (dipakai saat di-iframe dari list invoice).
    $modalMode = request()->boolean('modal');
@endphp
@extends($modalMode ? 'layouts.modal' : 'layouts.app')
@section('title', 'Invoice ' . $invoice->invoice_number)
@unless($modalMode)
@section('breadcrumb')
@if($kemitraanMode)
<span class="text-gray-400"><i class="fas fa-handshake mr-1"></i> Kemitraan</span>
<span class="mx-2 text-gray-300">/</span>
<a href="{{ route('kemitraan.invoices') }}" class="text-gray-400 hover:text-gray-600">Tagihan Reseller</a>
@else
<a href="{{ route('invoices.index') }}" class="text-gray-400 hover:text-gray-600">Invoice</a>
@endif
<span class="mx-2 text-gray-300">/</span>
<span class="text-gray-600">{{ $invoice->invoice_number }}</span>
@endsection
@endunless

@section('content')
<div class="max-w-4xl mx-auto space-y-5">

    <!-- Header -->
    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <div class="flex items-center gap-2 flex-wrap">
                <h1 class="text-2xl font-bold text-gray-800">{{ $invoice->invoice_number }}</h1>
                @if($invoice->is_new_customer)
                <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-semibold bg-green-100 text-green-700"
                      title="Invoice pertama pelanggan baru">
                    <i class="fas fa-user-plus text-[10px]"></i> Pelanggan Baru
                </span>
                @endif
            </div>
            <p class="text-gray-500 text-sm mt-1">Dibuat: {{ \Carbon\Carbon::parse($invoice->created_at)->isoFormat('D MMMM YYYY, HH:mm') }}
                @if($invoice->is_new_customer && $invoice->due_at)
                    <span class="text-green-700">· Jatuh tempo pelanggan baru: {{ $invoice->due_at->isoFormat('D MMM YYYY, HH:mm') }}</span>
                @endif
            </p>
        </div>
        @unless($modalMode)
        <div class="flex gap-2 flex-wrap">
            <a href="{{ route('invoices.print', $invoice) }}" target="_blank"
               class="inline-flex items-center gap-2 px-4 py-2 bg-white text-gray-700 text-sm font-medium rounded-xl border border-gray-200 hover:bg-gray-50">
                <i class="fas fa-print"></i> Print
            </a>
            <a href="{{ route('invoices.pdf', $invoice) }}"
               class="inline-flex items-center gap-2 px-4 py-2 bg-white text-gray-700 text-sm font-medium rounded-xl border border-gray-200 hover:bg-gray-50">
                <i class="fas fa-file-pdf text-red-500"></i> PDF
            </a>
            @if($invoice->customer->whatsapp)
            <form method="POST" action="{{ route('invoices.send-wa', $invoice) }}">
                @csrf
                <button type="submit" class="inline-flex items-center gap-2 px-4 py-2 bg-green-500 text-white text-sm font-medium rounded-xl hover:bg-green-600">
                    <i class="fab fa-whatsapp"></i> Kirim WA
                </button>
            </form>
            @endif
            @if($invoice->status !== 'paid' && $invoice->status !== 'cancelled')
            <button type="button" onclick="document.getElementById('edit-modal').classList.remove('hidden')"
               class="inline-flex items-center gap-2 px-4 py-2 bg-yellow-500 text-white text-sm font-medium rounded-xl hover:bg-yellow-600">
                <i class="fas fa-edit"></i> Edit
            </button>
            @endif
            @if($invoice->status === 'paid')
            {{-- Invoice lunas: hanya tanggal yang boleh diedit (periode, tagihan, jatuh tempo) --}}
            <button type="button" onclick="document.getElementById('edit-dates-modal').classList.remove('hidden')"
               class="inline-flex items-center gap-2 px-4 py-2 bg-yellow-500 text-white text-sm font-medium rounded-xl hover:bg-yellow-600">
                <i class="fas fa-calendar-day"></i> Edit Tanggal
            </button>
            @endif
        </div>
        @endunless
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">

        <!-- Invoice Detail -->
        <div class="lg:col-span-2 space-y-5">

            <!-- Invoice Card -->
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-6">
                <div class="flex justify-between items-start mb-6">
                    <div>
                        <h2 class="text-lg font-bold text-gray-800">INVOICE</h2>
                        <p class="text-2xl font-mono font-bold text-blue-600 mt-1">{{ $invoice->invoice_number }}</p>
                    </div>
                    <span class="badge-{{ $invoice->status }} text-base px-4 py-1.5">
                        {{ $invoice->status === 'temporarily_off' ? 'TEMPORARILY OFF' : strtoupper($invoice->status) }}
                    </span>
                </div>

                <div class="grid grid-cols-2 gap-6 mb-6">
                    <div>
                        <p class="text-xs text-gray-400 uppercase font-semibold mb-2">Tagihan Untuk</p>
                        <p class="font-semibold text-gray-800">{{ $invoice->customer->name }}</p>
                        <p class="text-sm text-gray-500">{{ $invoice->customer->customer_id }}</p>
                        <p class="text-sm text-gray-500">{{ $invoice->customer->phone }}</p>
                        <p class="text-sm text-gray-500 mt-1">{{ $invoice->customer->address }}</p>
                    </div>
                    <div>
                        <p class="text-xs text-gray-400 uppercase font-semibold mb-2">Detail Invoice</p>
                        <div class="space-y-1.5 text-sm">
                            <div class="flex justify-between">
                                <span class="text-gray-500">Tanggal</span>
                                <span>{{ \Carbon\Carbon::parse($invoice->invoice_date ?? $invoice->created_at)->format('d/m/Y') }}</span>
                            </div>
                            <div class="flex justify-between items-start">
                                <span class="text-gray-500">Jatuh Tempo</span>
                                <div class="text-right">
                                    <span class="{{ ($invoice->pending_due_date ?? $invoice->due_date) < now() && $invoice->status !== 'paid' ? 'text-red-600 font-semibold' : '' }}">
                                        {{ \Carbon\Carbon::parse($invoice->pending_due_date ?? $invoice->due_date)->format('d/m/Y') }}
                                    </span>
                                    @if($invoice->pending_due_date)
                                    <div class="text-[11px] text-blue-600 mt-0.5"><i class="fas fa-clock text-[10px] mr-0.5"></i>Dipending</div>
                                    @elseif($invoice->due_at && $invoice->status === 'unpaid')
                                    <div class="flex items-center justify-end gap-1 mt-0.5">
                                        <i class="fas fa-clock text-amber-500 text-xs"></i>
                                        <span class="text-sm font-mono font-bold text-amber-600"
                                              data-countdown="{{ $invoice->due_at->timestamp }}">--:--:--</span>
                                    </div>
                                    @elseif($invoice->due_at && $invoice->status === 'overdue')
                                    <div class="flex items-center justify-end gap-1 mt-0.5">
                                        <i class="fas fa-clock text-red-500 text-xs"></i>
                                        <span class="text-sm font-mono font-bold text-red-600">Waktu Habis</span>
                                    </div>
                                    @endif
                                </div>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-gray-500">Periode</span>
                                <span class="text-xs">{{ $invoice->periodLabel() }}</span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Items -->
                @php
                    // Items: konvensi sistem = item pertama = paket, sisanya = addons.
                    $invItems   = $invoice->items;
                    $pkgItem    = $invItems->first();
                    $addonItems = $invItems->skip(1);
                    $hasAddons  = $addonItems->isNotEmpty();
                @endphp
                <table class="w-full mb-6">
                    <thead>
                        <tr class="border-b border-gray-200">
                            <th class="py-2 text-left text-xs font-semibold text-gray-500 uppercase">Deskripsi</th>
                            <th class="py-2 text-center text-xs font-semibold text-gray-500 uppercase">Qty</th>
                            <th class="py-2 text-right text-xs font-semibold text-gray-500 uppercase">Harga</th>
                            <th class="py-2 text-right text-xs font-semibold text-gray-500 uppercase">Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($invItems as $idx => $item)
                        <tr class="border-b border-gray-50">
                            <td class="py-3 text-sm text-gray-800">
                                {{ $item->description }}
                                @if($idx === 0)
                                    <span class="ml-1.5 px-1.5 py-0.5 text-[9px] rounded-full bg-blue-100 text-blue-700 font-semibold uppercase">Paket</span>
                                @else
                                    <span class="ml-1.5 px-1.5 py-0.5 text-[9px] rounded-full bg-indigo-100 text-indigo-700 font-semibold uppercase">Addon</span>
                                @endif
                            </td>
                            <td class="py-3 text-sm text-center text-gray-600">{{ $item->quantity }}</td>
                            <td class="py-3 text-sm text-right font-mono">Rp {{ number_format($item->unit_price, 0, ',', '.') }}</td>
                            <td class="py-3 text-sm text-right font-mono font-semibold">Rp {{ number_format($item->total_price, 0, ',', '.') }}</td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>

                @php
                    // Breakdown PPN selalu ditampilkan:
                    //  - tax_amount > 0  → forward (subtotal pre-tax, tax_amount on top).
                    //  - tax_amount = 0  → mundur (subtotal already includes PPN).
                    $taxPct       = (float) ($invoice->tax_percent ?? 0) > 0 ? (float) $invoice->tax_percent : 11.0;
                    $taxAmtActual = (float) ($invoice->tax_amount ?? 0);
                    if ($taxAmtActual > 0) {
                        $pkgPriceDisp   = $pkgItem ? (float) $pkgItem->total_price : 0;
                        $addonsTotalDisp= $addonItems->sum(fn($a) => (float) $a->total_price);
                        $ppnAmount      = $taxAmtActual;
                    } else {
                        // Mundur: tampilkan harga paket & addon di nilai pre-PPN (estimasi proporsional).
                        $ratio          = (1 - ($taxPct / (100 + $taxPct)));
                        $pkgPriceDisp   = $pkgItem ? round((float) $pkgItem->total_price * $ratio, 2) : 0;
                        $addonsTotalDisp= round($addonItems->sum(fn($a) => (float) $a->total_price) * $ratio, 2);
                        $ppnAmount      = round(((float) $invoice->subtotal) * $taxPct / (100 + $taxPct), 2);
                    }
                @endphp
                <!-- Totals -->
                <div class="ml-auto w-72 space-y-2" x-data>
                    <div class="space-y-2">
                        <div class="flex justify-between text-sm">
                            <span class="text-gray-500">Harga Paket</span>
                            <span class="font-mono">Rp {{ number_format($pkgPriceDisp, 0, ',', '.') }}</span>
                        </div>
                        @if($hasAddons)
                            @foreach($addonItems as $a)
                            @php
                                $addonPriceDisp = $taxAmtActual > 0
                                    ? (float) $a->total_price
                                    : round((float) $a->total_price * (1 - ($taxPct / (100 + $taxPct))), 2);
                            @endphp
                            <div class="flex justify-between text-sm">
                                <span class="text-indigo-500 pl-3">+ {{ $a->description }}</span>
                                <span class="font-mono text-indigo-600">Rp {{ number_format($addonPriceDisp, 0, ',', '.') }}</span>
                            </div>
                            @endforeach
                            <div class="flex justify-between text-xs pt-1 border-t border-dashed border-gray-200">
                                <span class="text-gray-400">Subtotal item</span>
                                <span class="font-mono text-gray-500">Rp {{ number_format($pkgPriceDisp + $addonsTotalDisp, 0, ',', '.') }}</span>
                            </div>
                        @endif
                        <div class="flex justify-between text-sm">
                            <span class="text-orange-500">PPN {{ rtrim(rtrim(number_format($taxPct, 2, '.', ''), '0'), '.') }}%</span>
                            <span class="font-mono text-orange-600">Rp {{ number_format($ppnAmount, 0, ',', '.') }}</span>
                        </div>
                        <div class="flex justify-between text-sm" id="display-admin-fee-row">
                            <span class="text-blue-500">Biaya Admin</span>
                            <span class="font-mono text-blue-600" id="display-admin-fee">Rp {{ number_format($invoice->admin_fee, 0, ',', '.') }}</span>
                        </div>
                        @if($invoice->discount_amount > 0)
                        <div class="flex justify-between text-sm">
                            <span class="text-gray-500">
                                {{ $invoice->discount_note ?: 'Diskon' }}
                            </span>
                            <span class="font-mono text-green-600">- Rp {{ number_format($invoice->discount_amount, 0, ',', '.') }}</span>
                        </div>
                        @endif
                    </div>

                    <div class="flex justify-between font-bold text-base border-t border-gray-200 pt-2 mt-2">
                        <span>Total</span>
                        <span class="font-mono text-blue-600" id="display-total">Rp {{ number_format($invoice->total_amount, 0, ',', '.') }}</span>
                    </div>
                    @if($invoice->paid_amount > 0)
                    <div class="flex justify-between text-sm">
                        <span class="text-gray-500">Sudah Dibayar</span>
                        <span class="font-mono text-green-600">Rp {{ number_format($invoice->paid_amount, 0, ',', '.') }}</span>
                    </div>
                    <div class="flex justify-between font-bold text-sm border-t border-gray-200 pt-2">
                        <span>Sisa Tagihan</span>
                        <span class="font-mono text-red-600">Rp {{ number_format($invoice->total_amount - $invoice->paid_amount, 0, ',', '.') }}</span>
                    </div>
                    @endif
                </div>

                @if($invoice->notes)
                <div class="mt-6 pt-4 border-t border-gray-100">
                    <p class="text-xs text-gray-400 font-semibold uppercase mb-1">Catatan</p>
                    <p class="text-sm text-gray-600">{{ $invoice->notes }}</p>
                </div>
                @endif
            </div>

            <!-- Payment History -->
            @if(!$modalMode && $invoice->payments->count() > 0)
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5">
                <div class="flex items-center justify-between mb-4">
                    <h3 class="font-semibold text-gray-800">Riwayat Pembayaran</h3>
                    @if($invoice->customer)
                    <button type="button" onclick="openCancelPayment()"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-red-600 border border-red-200 bg-red-50 rounded-lg hover:bg-red-100 transition-colors">
                        <i class="fas fa-rotate-left text-[11px]"></i> Batalkan Pembayaran
                    </button>
                    @endif
                </div>
                <div class="space-y-3">
                    @foreach($invoice->payments as $pay)
                    <div class="flex items-center justify-between p-3 bg-green-50 rounded-xl">
                        <div class="flex items-center gap-3 min-w-0 flex-1">
                            <div class="w-8 h-8 bg-green-100 rounded-full flex items-center justify-center shrink-0">
                                <i class="fas fa-check text-green-600 text-xs"></i>
                            </div>
                            <div class="min-w-0">
                                <p class="text-sm font-medium text-gray-800 flex items-center gap-1.5">
                                    {{ $pay->payment_number }}
                                    @if($pay->is_titip)
                                    <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded-full text-[10px] font-semibold bg-amber-100 text-amber-700"
                                          @if($pay->titip_by) title="Dititipkan oleh: {{ $pay->titip_by }}" @endif>
                                        <i class="fas fa-hand-holding-dollar text-[9px]"></i> Titip
                                    </span>
                                        @if($pay->titip_settled_at)
                                        <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded-full text-[10px] font-semibold bg-emerald-100 text-emerald-700"
                                              title="Disetor {{ $pay->titip_settled_at->format('d M Y, H:i') }}">
                                            <i class="fas fa-check text-[9px]"></i> Disetor
                                        </span>
                                        @endif
                                    @endif
                                </p>
                                <p class="text-xs text-gray-500">
                                    {{ ucfirst($pay->method) }}
                                    @if($pay->gateway) via <strong>{{ $pay->gateway }}</strong>@endif
                                    &bull; {{ \Carbon\Carbon::parse($pay->paid_at)->format('d M Y, H:i') }}
                                </p>
                                @if($pay->is_titip && $pay->titip_by)<p class="text-[11px] text-amber-600">Dititipkan oleh: <strong>{{ $pay->titip_by }}</strong></p>@endif
                                @if($pay->is_titip && !$pay->titip_settled_at)
                                <button type="button" class="mt-1 inline-flex items-center gap-1 px-2 py-1 text-[10px] font-semibold bg-emerald-600 text-white rounded-lg hover:bg-emerald-700 transition-colors"
                                        onclick="openTerimaTitip('{{ route('payments.terima-titip', $pay) }}', @js($pay->titip_by), @js($invoice->invoice_number), {{ (float) $pay->amount }})">
                                    <i class="fas fa-hand-holding-dollar text-[9px]"></i> Terima Uang
                                </button>
                                @endif
                                @if($pay->notes)<p class="text-xs text-gray-400 truncate" title="{{ $pay->notes }}">{{ $pay->notes }}</p>@endif
                            </div>
                        </div>
                        <div class="flex items-center gap-2 shrink-0">
                            <span class="text-green-700 font-bold font-mono">Rp {{ number_format($pay->amount, 0, ',', '.') }}</span>
                            <button type="button"
                                    onclick="openEditPayment({{ $pay->id }}, {{ json_encode([
                                        'amount'  => (float) $pay->amount,
                                        'method'  => $pay->method,
                                        'paid_at' => \Carbon\Carbon::parse($pay->paid_at)->format('Y-m-d\TH:i'),
                                        'notes'   => $pay->notes,
                                        'number'  => $pay->payment_number,
                                    ]) }})"
                                    class="p-1.5 text-blue-600 hover:bg-blue-100 rounded-lg transition-colors"
                                    title="Edit pembayaran">
                                <i class="fas fa-edit text-xs"></i>
                            </button>
                            {{-- Batalkan SATU pembayaran (mis. menghapus pembayaran dobel dari webhook + auto-sync) --}}
                            <form id="delpay-{{ $pay->id }}" method="POST" action="{{ route('payments.destroy', $pay) }}" class="inline">
                                @csrf @method('DELETE')
                            </form>
                            <button type="button"
                                    onclick="confirmDialog('Batalkan pembayaran {{ $pay->payment_number }} (Rp {{ number_format($pay->amount, 0, ',', '.') }})? Gunakan untuk menghapus pembayaran dobel — status & nominal invoice akan dihitung ulang.', function(){ document.getElementById('delpay-{{ $pay->id }}').submit(); }, 'Ya, Batalkan')"
                                    class="p-1.5 text-red-600 hover:bg-red-100 rounded-lg transition-colors"
                                    title="Batalkan pembayaran (hapus dobel)">
                                <i class="fas fa-trash text-xs"></i>
                            </button>
                        </div>
                    </div>
                    @endforeach
                </div>
            </div>

            {{-- Modal Edit Pembayaran --}}
            <div id="editPaymentModal" class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
                <div class="bg-white rounded-xl shadow-xl w-full max-w-md">
                    <div class="p-5 border-b flex items-center justify-between">
                        <div>
                            <h3 class="font-bold text-gray-800">Edit Pembayaran</h3>
                            <p class="text-xs text-gray-500 mt-0.5" id="editPaymentNumber"></p>
                        </div>
                        <button type="button" onclick="closeEditPayment()" class="text-gray-400 hover:text-gray-600">
                            <i class="fas fa-times"></i>
                        </button>
                    </div>
                    <form id="editPaymentForm" method="POST" class="p-5 space-y-4">
                        @csrf @method('PUT')
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Nominal (Rp) <span class="text-red-500">*</span></label>
                            <input type="number" name="amount" id="editPayAmount" required min="1" step="any"
                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-500">
                            <p class="text-[11px] text-gray-400 mt-1">
                                Total invoice: Rp {{ number_format($invoice->total_amount, 0, ',', '.') }}
                            </p>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Metode Pembayaran <span class="text-red-500">*</span></label>
                            <select name="method" id="editPayMethod" required onchange="onEditPayMethodChange()"
                                    class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                                <option value="cash">Cash / Tunai</option>
                                @foreach($bankAccounts as $ba)
                                <option value="transfer" data-bank="{{ $ba->bank_type }} — {{ $ba->account_number }} a/n {{ $ba->account_name }}">
                                    {{ $ba->bank_type }} — {{ $ba->account_number }} ({{ $ba->account_name }})
                                </option>
                                @endforeach
                                <option value="doku">DOKU</option>
                            </select>
                            <input type="hidden" name="bank_account_info" id="editBankAccountInfo">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Tanggal Bayar</label>
                            <input type="datetime-local" name="paid_at" id="editPayPaidAt"
                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Catatan</label>
                            <textarea name="notes" id="editPayNotes" rows="2"
                                      class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"></textarea>
                        </div>
                        <div class="text-[11px] text-amber-700 bg-amber-50 border border-amber-100 rounded-lg p-2">
                            <i class="fas fa-info-circle mr-1"></i>
                            Status invoice (paid / partial / unpaid) akan otomatis ter-update sesuai total pembayaran setelah perubahan ini.
                        </div>
                        <div class="flex gap-3 pt-2">
                            <button type="button" onclick="closeEditPayment()"
                                    class="flex-1 px-4 py-2 border border-gray-300 rounded-lg text-sm font-medium">Batal</button>
                            <button type="submit"
                                    class="flex-1 bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-lg text-sm font-medium">
                                <i class="fas fa-save mr-1"></i> Simpan
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <script>
            function onEditPayMethodChange() {
                const sel  = document.getElementById('editPayMethod');
                const bank = document.getElementById('editBankAccountInfo');
                const opt  = sel.options[sel.selectedIndex];
                bank.value = (sel.value === 'transfer') ? (opt.getAttribute('data-bank') ?? '') : '';
            }
            function openEditPayment(id, data) {
                document.getElementById('editPaymentForm').action = '{{ url('/payments') }}/' + id;
                document.getElementById('editPaymentNumber').textContent = data.number || '';
                document.getElementById('editPayAmount').value  = data.amount;
                document.getElementById('editPayPaidAt').value  = data.paid_at;
                document.getElementById('editPayNotes').value   = data.notes || '';

                const sel = document.getElementById('editPayMethod');
                // Bersihkan opsi "lama" (legacy) yang mungkin disisipkan sebelumnya
                Array.from(sel.querySelectorAll('option[data-legacy]')).forEach(o => o.remove());

                let matched = false;
                if (data.method === 'transfer') {
                    // Cari rekening yang cocok dari catatan pembayaran; kalau tidak, ambil rekening pertama
                    const opts = Array.from(sel.options).filter(o => o.value === 'transfer');
                    const byNote = opts.find(o => o.dataset.bank && (data.notes || '').includes(o.dataset.bank));
                    const pick = byNote || opts[0];
                    if (pick) { pick.selected = true; matched = true; }
                } else {
                    const pick = Array.from(sel.options).find(o => o.value === data.method && !o.dataset.bank);
                    if (pick) { pick.selected = true; matched = true; }
                }
                if (!matched) {
                    // Metode lama (mis. midtrans/xendit) yang tidak lagi tersedia — tampilkan sebagai opsi sekali pakai
                    const o = document.createElement('option');
                    o.value = data.method || 'cash';
                    o.textContent = (data.method ? data.method.toUpperCase() : 'CASH') + ' (lama)';
                    o.dataset.legacy = '1';
                    sel.insertBefore(o, sel.firstChild);
                    o.selected = true;
                }
                onEditPayMethodChange();
                document.getElementById('editPaymentModal').classList.remove('hidden');
            }
            function closeEditPayment() {
                document.getElementById('editPaymentModal').classList.add('hidden');
            }
            </script>

            {{-- Modal Batalkan Pembayaran --}}
            @if($invoice->customer)
            <div id="cancelPaymentModal" class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
                <div class="bg-white rounded-xl shadow-xl w-full max-w-md">
                    <div class="p-5 border-b flex items-center justify-between">
                        <div>
                            <h3 class="font-bold text-gray-800">Batalkan Pembayaran</h3>
                            <p class="text-xs text-gray-500 mt-0.5">Invoice {{ $invoice->invoice_number }}</p>
                        </div>
                        <button type="button" onclick="closeCancelPayment()" class="text-gray-400 hover:text-gray-600">
                            <i class="fas fa-times"></i>
                        </button>
                    </div>
                    <form method="POST" action="{{ route('invoices.cancel-payment', $invoice) }}" class="p-5 space-y-4">
                        @csrf
                        <div class="text-[12px] text-red-700 bg-red-50 border border-red-100 rounded-lg p-3 space-y-1">
                            <p class="font-semibold"><i class="fas fa-triangle-exclamation mr-1"></i> Tindakan ini akan:</p>
                            <ul class="list-disc list-inside space-y-0.5 text-red-600">
                                <li>Menghapus <strong>seluruh pembayaran</strong> ({{ $invoice->payments->count() }} transaksi) invoice ini.</li>
                                <li>Mengembalikan status invoice ke <strong>belum dibayar</strong>.</li>
                                <li>Mengembalikan poin loyalti yang sempat diberikan.</li>
                                <li>Meng-<strong>isolir ulang</strong> pelanggan bila masih ada tunggakan.</li>
                                @if($invoice->customer->reseller_id)
                                <li><strong>Mengurangi saldo/komisi reseller</strong> (invoice tak lagi dihitung sebagai pendapatan).</li>
                                @endif
                            </ul>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Alasan pembatalan <span class="text-gray-400">(opsional)</span></label>
                            <textarea name="reason" rows="2" maxlength="500" placeholder="mis. dana transfer batal / salah input"
                                      class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-red-500"></textarea>
                        </div>
                        <div class="flex gap-3 pt-1">
                            <button type="button" onclick="closeCancelPayment()"
                                    class="flex-1 px-4 py-2 border border-gray-300 rounded-lg text-sm font-medium">Batal</button>
                            <button type="submit"
                                    class="flex-1 bg-red-600 hover:bg-red-700 text-white px-4 py-2 rounded-lg text-sm font-medium">
                                <i class="fas fa-rotate-left mr-1"></i> Ya, Batalkan Pembayaran
                            </button>
                        </div>
                    </form>
                </div>
            </div>
            <script>
            function openCancelPayment()  { document.getElementById('cancelPaymentModal').classList.remove('hidden'); }
            function closeCancelPayment() { document.getElementById('cancelPaymentModal').classList.add('hidden'); }
            </script>
            @endif
            @endif
        </div>

        <!-- Right Sidebar -->
        <div class="space-y-5">
            @include('features.bank-mutation.partials.admin-invoice', ['invoice' => $invoice]) {{-- MUTASI BANK --}}

            <!-- Pay Now -->
            @if(in_array($invoice->status, ['unpaid', 'partial', 'overdue']))

            {{-- DOKU Checkout Button --}}
            @if(setting('doku_enabled') && setting('doku_client_id') && setting('doku_secret_key'))
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5">
                <h3 class="font-semibold text-gray-800 mb-3 flex items-center gap-2">
                    <i class="fas fa-credit-card text-blue-500"></i> Bayar Online
                </h3>
                <p class="text-xs text-gray-400 mb-3">Bayar menggunakan DOKU Checkout — transfer, kartu kredit, e-wallet, dan lainnya.</p>
                @if($invoice->gateway_payment_url && $invoice->payment_method === 'doku')
                <div class="mb-3 p-3 bg-blue-50 border border-blue-100 rounded-xl space-y-2">
                    {{-- URL display (read-only, full width) --}}
                    <input type="text" readonly id="doku-link-input" value="{{ $invoice->gateway_payment_url }}"
                           class="w-full text-xs text-blue-700 bg-white border border-blue-200 rounded-lg px-2 py-1.5 outline-none truncate font-mono">

                    {{-- Tombol terpisah: Salin & Buka --}}
                    <div class="grid grid-cols-2 gap-2">
                        <button type="button" onclick="copyDokuLink()"
                                class="inline-flex items-center justify-center gap-1.5 px-3 py-1.5 text-xs font-medium bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-colors">
                            <i class="fas fa-copy"></i><span id="copy-btn-text">Salin Link</span>
                        </button>
                        <a href="{{ $invoice->gateway_payment_url }}" target="_blank"
                           class="inline-flex items-center justify-center gap-1.5 px-3 py-1.5 text-xs font-medium bg-white text-gray-700 border border-gray-300 rounded-lg hover:bg-gray-50 transition-colors">
                            <i class="fas fa-external-link-alt"></i> Buka Link
                        </a>
                    </div>

                    {{-- Countdown expired --}}
                    @if($invoice->gateway_expires_at)
                    <div class="flex items-center justify-between text-xs text-gray-500 pt-1.5 border-t border-blue-100">
                        <span class="flex items-center gap-1.5">
                            <i class="fas fa-clock text-amber-500"></i>
                            <span>Link berakhir:</span>
                        </span>
                        <span id="doku-expiry-countdown" class="font-mono font-semibold text-gray-700" data-expires="{{ $invoice->gateway_expires_at->timestamp }}">
                            menghitung...
                        </span>
                    </div>
                    @endif
                </div>
                @endif
                <form method="POST" action="{{ route('invoices.pay-doku', $invoice) }}">
                    @csrf
                    <button type="submit"
                            class="w-full inline-flex items-center justify-center gap-2 px-4 py-2.5 text-sm font-medium rounded-xl transition-colors
                            {{ $invoice->gateway_payment_url && $invoice->payment_method === 'doku'
                                ? 'bg-gray-100 text-gray-600 hover:bg-gray-200 border border-gray-200'
                                : 'bg-blue-600 text-white hover:bg-blue-700' }}">
                        <i class="fas fa-{{ $invoice->gateway_payment_url && $invoice->payment_method === 'doku' ? 'rotate' : 'bolt' }}"></i>
                        {{ $invoice->gateway_payment_url && $invoice->payment_method === 'doku' ? 'Buat Link Baru' : 'Bayar dengan DOKU' }}
                    </button>
                </form>
            </div>
            @endif

            {{-- Catat Pembayaran Manual --}}
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5">
                <h3 class="font-semibold text-gray-800 mb-4 flex items-center gap-2">
                    <i class="fas fa-money-bill-wave text-green-500"></i> Catat Pembayaran
                </h3>
                <form id="pay-form" method="POST" action="{{ route('invoices.pay', $invoice) }}" class="space-y-4">
                    @csrf
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">Metode Pembayaran</label>
                        <select name="method" id="pay-method" onchange="onPayMethodChange()"
                                class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                            <option value="cash">Cash / Tunai</option>
                            @foreach($bankAccounts as $ba)
                            <option value="transfer" data-bank="{{ $ba->bank_type }} — {{ $ba->account_number }} a/n {{ $ba->account_name }}">
                                {{ $ba->bank_type }} — {{ $ba->account_number }} ({{ $ba->account_name }})
                            </option>
                            @endforeach
                        </select>
                        <input type="hidden" name="bank_account_info" id="bank-account-info">
                    </div>
                    <label class="flex items-center gap-2.5 cursor-pointer select-none px-3 py-2.5 bg-gray-50 border border-gray-200 rounded-xl">
                        <input type="checkbox" name="apply_admin_fee" id="apply-admin-fee"
                               onchange="syncAdminFee('pay')"
                               {{ $invoice->admin_fee > 0 ? 'checked' : '' }}
                               class="w-4 h-4 accent-blue-600 cursor-pointer">
                        <span class="text-sm text-gray-700">Biaya Admin
                            <span id="admin-fee-label" class="font-semibold text-blue-600">Rp {{ number_format((int) setting('admin_fee', 5000), 0, ',', '.') }}</span>
                        </span>
                    </label>
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">Jumlah Bayar</label>
                        <input type="number" name="amount" id="pay-amount"
                               value="{{ $invoice->total_amount - $invoice->paid_amount }}" min="1"
                               class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 font-mono">
                    </div>
                    {{-- Tanggal Bayar dipindah ke modal Konfirmasi (di bawah) supaya bisa diatur tepat sebelum konfirmasi --}}
                    <input type="hidden" name="paid_at" id="pay-paid-at-hidden">
                    {{-- Titip Bayar — diisi dari modal konfirmasi sebelum submit --}}
                    <input type="hidden" name="is_titip" id="pay-is-titip" value="0">
                    <input type="hidden" name="titip_by" id="pay-titip-by" value="">
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">Catatan</label>
                        <input type="text" name="notes" id="pay-notes" class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                               placeholder="Opsional">
                    </div>
                    <button type="button" onclick="showPayConfirm()"
                            class="w-full inline-flex items-center justify-center gap-2 px-4 py-2.5 bg-green-600 text-white text-sm font-medium rounded-xl hover:bg-green-700 transition-colors">
                        <i class="fas fa-check"></i> Bayar
                    </button>
                </form>
            </div>

            @endif

            <!-- Invoice Summary -->
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5">
                <h3 class="font-semibold text-gray-800 mb-4">Ringkasan</h3>
                <div class="space-y-3">
                    <div class="flex justify-between text-sm">
                        <span class="text-gray-500">Status</span>
                        <span class="badge-{{ $invoice->status }}">{{ $invoice->status === 'temporarily_off' ? 'Temporarily Off' : ucfirst($invoice->status) }}</span>
                    </div>
                    <div class="flex justify-between text-sm">
                        <span class="text-gray-500">Total Tagihan</span>
                        <span id="summary-total" class="font-semibold font-mono">Rp {{ number_format($invoice->total_amount, 0, ',', '.') }}</span>
                    </div>
                    <div id="summary-admin-fee-row" class="flex justify-between text-sm {{ $invoice->admin_fee > 0 ? '' : 'hidden' }}">
                        <span class="text-gray-500">Biaya Admin</span>
                        <span id="summary-admin-fee" class="font-mono text-blue-600">Rp {{ number_format($invoice->admin_fee, 0, ',', '.') }}</span>
                    </div>
                    <div class="flex justify-between text-sm">
                        <span class="text-gray-500">Sudah Dibayar</span>
                        <span class="font-semibold font-mono text-green-600">Rp {{ number_format($invoice->paid_amount, 0, ',', '.') }}</span>
                    </div>
                    <div class="flex justify-between text-sm border-t border-gray-100 pt-3 font-bold">
                        <span>Sisa Tagihan</span>
                        <span id="summary-remaining" class="font-mono {{ ($invoice->total_amount - $invoice->paid_amount) > 0 ? 'text-red-600' : 'text-green-600' }}">
                            Rp {{ number_format($invoice->total_amount - $invoice->paid_amount, 0, ',', '.') }}
                        </span>
                    </div>
                </div>
            </div>

            @unless($modalMode)
            <!-- Customer Link -->
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5">
                <h3 class="font-semibold text-gray-800 mb-3">Pelanggan</h3>
                <a href="{{ route('customers.show', $invoice->customer) }}" class="flex items-center gap-3 hover:bg-gray-50 p-2 rounded-xl transition-colors">
                    <div class="w-10 h-10 bg-blue-100 rounded-full flex items-center justify-center text-blue-600 font-bold">
                        {{ strtoupper(substr($invoice->customer->name, 0, 1)) }}
                    </div>
                    <div>
                        <p class="text-sm font-medium text-gray-800">{{ $invoice->customer->name }}</p>
                        <p class="text-xs text-gray-400">{{ $invoice->customer->customer_id }}</p>
                    </div>
                    <i class="fas fa-chevron-right text-gray-300 ml-auto"></i>
                </a>
            </div>
            @endunless
        </div>

    </div>
</div>

{{-- Konfirmasi Pembayaran Modal --}}
@if(in_array($invoice->status, ['unpaid', 'partial', 'overdue']))
<div id="pay-confirm-modal" class="hidden fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/40">
    <div class="bg-white rounded-2xl shadow-xl w-full max-w-sm">
        <div class="p-6">
            <div class="flex items-center justify-center w-14 h-14 bg-green-100 rounded-full mx-auto mb-4">
                <i class="fas fa-money-bill-wave text-green-600 text-xl"></i>
            </div>
            <h3 class="text-center text-lg font-bold text-gray-800 mb-1">Konfirmasi Pembayaran</h3>
            <p class="text-center text-sm text-gray-500 mb-5">Pastikan detail pembayaran sudah benar sebelum menyimpan.</p>

            <div class="bg-gray-50 rounded-xl p-4 space-y-2.5 mb-5 text-sm">
                <div class="flex justify-between">
                    <span class="text-gray-500">Invoice</span>
                    <span class="font-mono font-medium text-blue-600">{{ $invoice->invoice_number }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-gray-500">Pelanggan</span>
                    <span class="font-medium text-gray-800">{{ $invoice->customer->name }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-gray-500">Metode</span>
                    <span id="confirm-method" class="font-medium text-gray-800 capitalize">—</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-gray-500">Biaya Admin</span>
                    <span id="confirm-admin-fee" class="font-mono text-gray-800">—</span>
                </div>
            </div>

            {{-- Tanggal Bayar — default "Sekarang" + tombol edit kecil di samping --}}
            <div class="mb-5">
                <label class="block text-xs font-medium text-gray-600 mb-1.5">
                    Tanggal Bayar
                </label>

                {{-- View mode: text "Sekarang" + tombol edit --}}
                <div id="paid-at-view" class="flex items-center justify-between gap-2 px-3 py-2 border border-gray-200 rounded-xl bg-gray-50">
                    <div class="flex items-center gap-2 min-w-0 flex-1">
                        <i class="fas fa-clock text-green-500 text-xs"></i>
                        <span id="paid-at-label" class="text-sm font-medium text-gray-700">Sekarang</span>
                    </div>
                    <button type="button" onclick="openPaidAtEdit()"
                            title="Ubah tanggal bayar"
                            class="shrink-0 w-7 h-7 rounded-lg bg-white text-gray-400 hover:text-blue-600 hover:bg-blue-50 border border-gray-200 inline-flex items-center justify-center transition-colors">
                        <i class="fas fa-pen text-[11px]"></i>
                    </button>
                </div>

                {{-- Edit mode (hidden by default): input datetime-local + tombol reset --}}
                <div id="paid-at-edit" class="hidden flex items-center gap-2">
                    <input type="datetime-local" id="confirm-paid-at"
                           onchange="syncPaidAtLabel()"
                           class="flex-1 px-3 py-2 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-green-500 bg-white">
                    <button type="button" onclick="resetPaidAt()"
                            title="Reset ke sekarang"
                            class="shrink-0 px-3 py-2 rounded-xl bg-gray-100 hover:bg-gray-200 text-gray-600 text-xs inline-flex items-center gap-1.5">
                        <i class="fas fa-rotate-left"></i> Reset
                    </button>
                </div>
            </div>

            <div class="bg-gray-50 rounded-xl p-4 mb-5 text-sm space-y-2.5">
                <div class="flex justify-between font-bold">
                    <span class="text-gray-700">Jumlah Bayar</span>
                    <span id="confirm-amount" class="font-mono text-green-700 text-base">—</span>
                </div>
                <div id="confirm-notes-row" class="flex justify-between hidden">
                    <span class="text-gray-500">Catatan</span>
                    <span id="confirm-notes" class="text-gray-700 text-right max-w-[60%]">—</span>
                </div>
            </div>

            {{-- Titip Bayar --}}
            <div class="mb-5">
                <label class="flex items-center gap-2.5 cursor-pointer select-none px-3 py-2.5 bg-amber-50 border border-amber-200 rounded-xl">
                    <input type="checkbox" id="confirm-is-titip" onchange="onTitipToggle()"
                           class="w-4 h-4 accent-amber-600 cursor-pointer">
                    <span class="text-sm text-gray-700 flex items-center gap-1.5">
                        <i class="fas fa-hand-holding-dollar text-amber-500"></i> Titip Bayar
                    </span>
                </label>
                <div id="confirm-titip-by-wrap" class="hidden mt-2">
                    <label class="block text-xs font-medium text-gray-600 mb-1.5">Dititipkan oleh <span class="text-red-500">*</span></label>
                    <input type="text" id="confirm-titip-by" maxlength="150"
                           placeholder="Nama yang menitipkan pembayaran"
                           class="w-full px-3 py-2 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-amber-500 bg-white">
                </div>
            </div>

            <div class="flex gap-3">
                <button type="button" onclick="document.getElementById('pay-confirm-modal').classList.add('hidden')"
                        class="flex-1 px-4 py-2.5 text-sm font-medium text-gray-700 bg-white border border-gray-200 rounded-xl hover:bg-gray-50 transition-colors">
                    Batal
                </button>
                <button type="button" onclick="submitPayConfirm()"
                        class="flex-1 inline-flex items-center justify-center gap-2 px-4 py-2.5 bg-green-600 text-white text-sm font-medium rounded-xl hover:bg-green-700 transition-colors">
                    <i class="fas fa-check"></i> Ya, Bayar
                </button>
            </div>
        </div>
    </div>
</div>
@endif

{{-- Edit Invoice Modal --}}
@if($invoice->status !== 'paid' && $invoice->status !== 'cancelled')
<div id="edit-modal" class="hidden fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/40">
    <div class="bg-white rounded-2xl shadow-xl w-full max-w-xl max-h-[92vh] overflow-y-auto">
        <div class="flex items-center justify-between px-5 py-3 border-b border-gray-100">
            <h3 class="font-semibold text-gray-800 text-sm">Edit Invoice {{ $invoice->invoice_number }}</h3>
            <button type="button" onclick="document.getElementById('edit-modal').classList.add('hidden')"
                    class="text-gray-400 hover:text-gray-600 text-xl leading-none">&times;</button>
        </div>

        <form method="POST" action="{{ route('invoices.update', $invoice) }}" class="p-5 space-y-3">
            @csrf
            @method('PUT')
            @if($kemitraanMode)<input type="hidden" name="kemitraan_mode" value="1">@endif

            <div>
                <label class="block text-xs font-semibold text-gray-700 mb-1">Nomor Invoice <span class="text-red-500">*</span></label>
                <input type="text" name="invoice_number" value="{{ old('invoice_number', $invoice->invoice_number) }}" required maxlength="50"
                       class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-500 @error('invoice_number') border-red-400 @enderror">
                @error('invoice_number')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
                <p class="text-[11px] text-gray-400 mt-1">Harus unik di Perusahaan A &amp; B.</p>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-gray-700 mb-1">Tanggal Invoice <span class="text-red-500">*</span></label>
                    <input type="date" name="invoice_date" id="edit_invoice_date"
                           value="{{ old('invoice_date', \Carbon\Carbon::parse($invoice->invoice_date ?? $invoice->created_at)->format('Y-m-d')) }}" required
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-700 mb-1">Jatuh Tempo <span class="text-red-500">*</span></label>
                    <input type="date" name="due_date" id="edit_due_date"
                           value="{{ old('due_date', \Carbon\Carbon::parse($invoice->due_date)->format('Y-m-d')) }}" required
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
            </div>

            @if(!$invoice->is_manual)
            <div>
                <label class="block text-xs font-semibold text-gray-700 mb-1">Periode Tagihan <span class="text-red-500">*</span></label>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="text-xs text-gray-400 mb-1 block">Mulai</label>
                        <input type="date" name="period_start" id="edit_period_start"
                               value="{{ old('period_start', \Carbon\Carbon::parse($invoice->period_start)->format('Y-m-d')) }}" required
                               oninput="calcProrate()"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                    <div>
                        <label class="text-xs text-gray-400 mb-1 block">Akhir</label>
                        <input type="date" name="period_end" id="edit_period_end"
                               value="{{ old('period_end', \Carbon\Carbon::parse($invoice->period_end)->format('Y-m-d')) }}" required
                               oninput="calcProrate()"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                </div>
            </div>

            {{-- Prorate Preview (hanya untuk invoice bulanan dengan paket) --}}
            <div id="prorate-preview" class="rounded-lg border border-blue-100 bg-blue-50 px-4 py-3 text-sm space-y-1">
                <div class="flex justify-between items-center">
                    <span class="text-gray-500 text-xs">Harga Paket</span>
                    <span class="font-mono text-xs">Rp {{ number_format($invoice->package->price ?? 0, 0, ',', '.') }}</span>
                </div>
                <div class="flex justify-between items-center">
                    <span class="text-gray-500 text-xs" id="prorate_days_label">Periode</span>
                    <span id="prorate_days_val" class="font-mono text-xs">—</span>
                </div>
                @if($invoice->tax_percent > 0)
                <div class="flex justify-between items-center">
                    <span class="text-gray-500 text-xs">PPN ({{ $invoice->tax_percent }}%, termasuk)</span>
                    <span id="prorate_tax_val" class="font-mono text-xs">—</span>
                </div>
                @endif
                <div class="flex justify-between items-center">
                    <span class="text-gray-500 text-xs">Biaya Admin</span>
                    <span id="prorate_admin_val" class="font-mono text-xs">—</span>
                </div>
                <div class="flex justify-between items-center border-t border-blue-200 pt-1.5">
                    <span class="font-semibold text-gray-700 text-xs">Total</span>
                    <span id="prorate_total_val" class="font-mono font-bold text-blue-700 text-sm">—</span>
                </div>
            </div>
            @else
            <input type="hidden" name="period_start" value="{{ $invoice->period_start?->format('Y-m-d') ?? $invoice->invoice_date?->format('Y-m-d') }}">
            <input type="hidden" name="period_end" value="{{ $invoice->period_end?->format('Y-m-d') ?? $invoice->invoice_date?->format('Y-m-d') }}">
            @endif

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-gray-700 mb-1">Diskon (Rp)</label>
                    <input type="number" name="discount_amount" id="edit_discount"
                           value="{{ old('discount_amount', $invoice->discount_amount) }}" min="0"
                           oninput="calcProrate()"
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-700 mb-1">Status</label>
                    <select name="status" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                        @foreach(['unpaid' => 'Unpaid', 'partial' => 'Partial', 'overdue' => 'Overdue', 'cancelled' => 'Cancelled'] as $val => $lbl)
                        <option value="{{ $val }}" {{ $invoice->status === $val ? 'selected' : '' }}>{{ $lbl }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <label class="flex items-center gap-3 px-3 py-2.5 bg-gray-50 border border-gray-200 rounded-lg cursor-pointer select-none">
                <input type="checkbox" name="use_admin_fee" id="edit_use_admin_fee" value="1"
                       {{ $invoice->admin_fee > 0 ? 'checked' : '' }}
                       onchange="syncAdminFee('edit')"
                       class="w-4 h-4 accent-blue-600 cursor-pointer">
                <span class="text-sm text-gray-700 flex-1">Gunakan Biaya Admin
                    <span class="font-semibold text-blue-600">Rp {{ number_format((int) setting('admin_fee', $invoice->admin_fee), 0, ',', '.') }}</span>
                </span>
                @if($invoice->admin_fee == 0)
                <span class="text-xs text-gray-400 italic">Saat ini tidak dikenakan</span>
                @endif
            </label>

            <div>
                <label class="block text-xs font-semibold text-gray-700 mb-1">Catatan</label>
                <textarea name="notes" rows="2"
                          class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">{{ old('notes', $invoice->notes) }}</textarea>
            </div>

            @unless($invoice->is_manual && $invoice->manual_type === 'pemasangan_baru')
            <label class="flex items-start gap-2 text-sm text-gray-700 bg-blue-50 border border-blue-100 rounded-lg p-2.5 cursor-pointer">
                <input type="checkbox" name="mark_new_install" value="1" class="mt-0.5 rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                <span><strong>Tandai sebagai Pemasangan Baru</strong><br>
                    <span class="text-[11px] text-gray-500">Invoice akan dipindah ke <strong>Invoice Manual</strong> &amp; ditandai <strong>invoice pemasangan baru</strong>.</span>
                </span>
            </label>
            @endunless

            <div class="flex items-center justify-end gap-2 pt-1">
                <button type="button" onclick="document.getElementById('edit-modal').classList.add('hidden')"
                        class="px-4 py-2 text-sm text-gray-700 bg-white border border-gray-200 rounded-lg hover:bg-gray-50">Batal</button>
                <button type="submit"
                        class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-lg hover:bg-blue-700">
                    <i class="fas fa-save"></i> Simpan
                </button>
            </div>
        </form>
    </div>
</div>
@push('scripts')
<script>
@if($errors->has('invoice_number') || $errors->has('invoice_date') || $errors->has('due_date') || $errors->has('period_start') || $errors->has('period_end'))
// Buka kembali modal Edit Invoice bila simpan gagal (mis. nomor invoice bentrok) agar error terlihat.
document.addEventListener('DOMContentLoaded', function () {
    var m = document.getElementById('edit-modal');
    if (m) m.classList.remove('hidden');
});
@endif
function copyDokuLink() {
    const input = document.getElementById('doku-link-input');
    const btn   = document.getElementById('copy-btn-text');
    if (!input) return;
    const reset = () => { if (btn) btn.textContent = 'Salin Link'; };
    navigator.clipboard.writeText(input.value).then(() => {
        if (btn) btn.textContent = 'Tersalin!';
        setTimeout(reset, 2000);
    }).catch(() => {
        input.select();
        document.execCommand('copy');
        if (btn) btn.textContent = 'Tersalin!';
        setTimeout(reset, 2000);
    });
}

// Countdown expired link DOKU. Hitung mundur dari sekarang ke data-expires (unix timestamp).
(function () {
    const el = document.getElementById('doku-expiry-countdown');
    if (!el) return;
    const target = parseInt(el.dataset.expires, 10);
    if (!target) return;

    const fmt = (sec) => {
        if (sec <= 0) return null;
        const h = Math.floor(sec / 3600);
        const m = Math.floor((sec % 3600) / 60);
        const s = sec % 60;
        const pad = (n) => String(n).padStart(2, '0');
        return (h > 0 ? pad(h) + ':' : '') + pad(m) + ':' + pad(s);
    };

    const tick = () => {
        const diff = target - Math.floor(Date.now() / 1000);
        const text = fmt(diff);
        if (text === null) {
            el.textContent = 'EXPIRED';
            el.classList.remove('text-gray-700');
            el.classList.add('text-red-500');
            return;
        }
        el.textContent = text;
        if (diff < 300) {                     // < 5 menit → warning kuning
            el.classList.remove('text-gray-700');
            el.classList.add('text-amber-600');
        }
        setTimeout(tick, 1000);
    };
    tick();
})();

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

const _packagePrice = {{ (float) ($invoice->package?->price ?? $invoice->total_amount) }};
const _taxPercent   = {{ (float) $invoice->tax_percent }};

function syncAdminFee(source) {
    const editCb = document.getElementById('edit_use_admin_fee');
    const payCb  = document.getElementById('apply-admin-fee');
    if (!editCb || !payCb) return;
    if (source === 'edit') {
        payCb.checked = editCb.checked;
    } else {
        editCb.checked = payCb.checked;
    }
    calcProrate();
    updatePayAmount();
}

function calcProrate() {
    const startVal   = document.getElementById('edit_period_start').value;
    const endVal     = document.getElementById('edit_period_end').value;
    const discount   = parseFloat(document.getElementById('edit_discount').value) || 0;
    const useAdminFee = document.getElementById('edit_use_admin_fee')?.checked ?? false;

    if (!startVal || !endVal) return;

    const start = new Date(startVal);
    const end   = new Date(endVal);
    if (end < start) return;

    const periodDays = Math.round((end - start) / 86400000) + 1;
    const daysInMonth = new Date(start.getFullYear(), start.getMonth() + 1, 0).getDate();
    const isProrate   = periodDays < daysInMonth;

    // PPN INKLUSIF: subtotal (hasil prorate) sudah termasuk PPN. PPN diturunkan dari dalamnya
    // (rumus mundur), TIDAK ditambah di atas. total = hasil prorate + admin − diskon.
    const subtotal  = isProrate ? Math.round(_packagePrice * periodDays / daysInMonth) : _packagePrice;
    const taxAmount = _taxPercent > 0 ? Math.round(subtotal * _taxPercent / (100 + _taxPercent)) : 0;
    const adminFee  = useAdminFee ? {{ (int) setting('admin_fee', $invoice->admin_fee ?? 0) }} : 0;
    const total     = subtotal + adminFee - discount;

    const fmt = n => 'Rp ' + Math.max(0, n).toLocaleString('id-ID');

    document.getElementById('prorate_days_label').textContent =
        isProrate ? `Prorate (${periodDays}/${daysInMonth} hari)` : `Periode (${periodDays} hari)`;
    document.getElementById('prorate_days_val').innerHTML =
        isProrate
            ? `<span class="text-orange-600 font-semibold">${fmt(subtotal)}</span>`
            : `<span class="text-gray-600">${fmt(subtotal)}</span>`;
    const taxEl = document.getElementById('prorate_tax_val');
    if (taxEl) taxEl.textContent = fmt(taxAmount);
    const adminEl = document.getElementById('prorate_admin_val');
    if (adminEl) adminEl.innerHTML = adminFee > 0
        ? `<span class="text-gray-700">${fmt(adminFee)}</span>`
        : `<span class="text-gray-400 italic">tidak dikenakan</span>`;
    document.getElementById('prorate_total_val').textContent = fmt(total);
}

// Hitung saat modal dibuka
document.addEventListener('DOMContentLoaded', calcProrate);

const _adminFee  = {{ (int) setting('admin_fee', 5000) }};
const _remaining = {{ (int) ($invoice->total_amount - $invoice->paid_amount) }};
const _subtotal  = {{ (int) ($invoice->total_amount - $invoice->admin_fee - $invoice->tax_amount + $invoice->discount_amount) }};
const _taxAmount = {{ (int) $invoice->tax_amount }};
const _discount  = {{ (int) $invoice->discount_amount }};
const fmt = n => 'Rp ' + Math.max(0, n).toLocaleString('id-ID');

function updatePayAmount() {
    const applyFee = document.getElementById('apply-admin-fee')?.checked ?? false;
    const fee      = applyFee ? _adminFee : 0;
    const total    = _subtotal + _taxAmount + fee - _discount;
    const remaining = Math.max(0, total - {{ (int) $invoice->paid_amount }});

    // Update form amount
    const amount = document.getElementById('pay-amount');
    if (amount) amount.value = remaining;

    // Update tampilan Biaya Admin & Total di kartu invoice
    const feeEl   = document.getElementById('display-admin-fee');
    const totalEl = document.getElementById('display-total');
    if (feeEl)   feeEl.textContent   = fmt(fee);
    if (totalEl) totalEl.textContent = fmt(total);

    // Update card Ringkasan
    const summaryTotal     = document.getElementById('summary-total');
    const summaryFeeRow    = document.getElementById('summary-admin-fee-row');
    const summaryFee       = document.getElementById('summary-admin-fee');
    const summaryRemaining = document.getElementById('summary-remaining');
    if (summaryTotal)     summaryTotal.textContent     = fmt(total);
    if (summaryFeeRow)    summaryFeeRow.classList.toggle('hidden', fee === 0);
    if (summaryFee)       summaryFee.textContent       = fmt(fee);
    if (summaryRemaining) {
        summaryRemaining.textContent = fmt(remaining);
        summaryRemaining.className   = 'font-mono ' + (remaining > 0 ? 'text-red-600' : 'text-green-600');
    }
}

function onPayMethodChange() {
    const sel      = document.getElementById('pay-method');
    const bankInfo = document.getElementById('bank-account-info');
    if (sel.value === 'transfer') {
        const opt = sel.options[sel.selectedIndex];
        if (bankInfo) bankInfo.value = opt.getAttribute('data-bank') ?? '';
    } else {
        if (bankInfo) bankInfo.value = '';
    }
}

// Generate datetime-local string untuk "now" (local timezone)
function _nowLocal() {
    const now = new Date();
    const pad = n => String(n).padStart(2, '0');
    return `${now.getFullYear()}-${pad(now.getMonth()+1)}-${pad(now.getDate())}T${pad(now.getHours())}:${pad(now.getMinutes())}`;
}

// State Tanggal Bayar — null artinya "Sekarang" (default), backend akan pakai NOW().
// String datetime-local artinya user sudah override.
let _paidAtOverride = null;

function openPaidAtEdit() {
    // Switch ke mode edit, pre-fill dengan now
    const editEl = document.getElementById('paid-at-edit');
    const viewEl = document.getElementById('paid-at-view');
    const input  = document.getElementById('confirm-paid-at');
    if (!input.value) input.value = _nowLocal();
    editEl.classList.remove('hidden');
    editEl.classList.add('flex');
    viewEl.classList.add('hidden');
}

function resetPaidAt() {
    // Kembali ke mode "Sekarang"
    _paidAtOverride = null;
    document.getElementById('confirm-paid-at').value = '';
    document.getElementById('paid-at-label').textContent = 'Sekarang';
    document.getElementById('paid-at-view').classList.remove('hidden');
    const editEl = document.getElementById('paid-at-edit');
    editEl.classList.add('hidden');
    editEl.classList.remove('flex');
}

function syncPaidAtLabel() {
    const val = document.getElementById('confirm-paid-at').value;
    if (!val) {
        _paidAtOverride = null;
        document.getElementById('paid-at-label').textContent = 'Sekarang';
        return;
    }
    _paidAtOverride = val;
    document.getElementById('paid-at-label').textContent =
        new Date(val).toLocaleString('id-ID', {
            day: '2-digit', month: 'short', year: 'numeric',
            hour: '2-digit', minute: '2-digit'
        });
}

function showPayConfirm() {
    const sel      = document.getElementById('pay-method');
    const amount   = parseFloat(document.getElementById('pay-amount').value) || 0;
    const applyFee = document.getElementById('apply-admin-fee')?.checked ?? false;
    const fee      = applyFee ? _adminFee : 0;
    const notes    = document.getElementById('pay-notes')?.value.trim() ?? '';
    const method   = sel.options[sel.selectedIndex].text;

    // Reset Tanggal Bayar ke "Sekarang" tiap kali modal dibuka
    resetPaidAt();

    // Reset Titip Bayar tiap kali modal dibuka
    document.getElementById('confirm-is-titip').checked = false;
    document.getElementById('confirm-titip-by').value = '';
    document.getElementById('confirm-titip-by-wrap').classList.add('hidden');

    document.getElementById('confirm-method').textContent   = method;
    document.getElementById('confirm-admin-fee').textContent = fee > 0 ? fmt(fee) : 'Tidak dikenakan';
    document.getElementById('confirm-amount').textContent   = fmt(amount);

    const notesRow = document.getElementById('confirm-notes-row');
    const notesEl  = document.getElementById('confirm-notes');
    if (notes) {
        notesEl.textContent = notes;
        notesRow.classList.remove('hidden');
    } else {
        notesRow.classList.add('hidden');
    }

    document.getElementById('pay-confirm-modal').classList.remove('hidden');
}

// Saat user klik "Ya, Bayar" di modal konfirmasi:
// - Kalau ada override (_paidAtOverride !== null) → kirim ke server
// - Kalau "Sekarang" → kirim string kosong, backend fallback ke NOW()
function onTitipToggle() {
    const on = document.getElementById('confirm-is-titip').checked;
    document.getElementById('confirm-titip-by-wrap').classList.toggle('hidden', !on);
    if (on) document.getElementById('confirm-titip-by').focus();
}

function submitPayConfirm() {
    document.getElementById('pay-paid-at-hidden').value = _paidAtOverride || '';

    const isTitip = document.getElementById('confirm-is-titip').checked;
    const titipBy = document.getElementById('confirm-titip-by').value.trim();
    if (isTitip && !titipBy) {
        alert('Mohon isi nama yang menitipkan pembayaran.');
        document.getElementById('confirm-titip-by').focus();
        return;
    }
    document.getElementById('pay-is-titip').value = isTitip ? '1' : '0';
    document.getElementById('pay-titip-by').value = isTitip ? titipBy : '';

    document.getElementById('pay-form').submit();
}

document.addEventListener('DOMContentLoaded', () => {
    updatePayAmount();
    onPayMethodChange();
});
</script>
@endpush
@endif

{{-- Edit Tanggal Modal — khusus invoice LUNAS (hanya tanggal yang bisa diubah) --}}
@if($invoice->status === 'paid')
<div id="edit-dates-modal" class="hidden fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/40">
    <div class="bg-white rounded-2xl shadow-xl w-full max-w-md">
        <div class="flex items-center justify-between px-5 py-3 border-b border-gray-100">
            <h3 class="font-semibold text-gray-800 text-sm">Edit Tanggal — {{ $invoice->invoice_number }}</h3>
            <button type="button" onclick="document.getElementById('edit-dates-modal').classList.add('hidden')"
                    class="text-gray-400 hover:text-gray-600 text-xl leading-none">&times;</button>
        </div>
        <form method="POST" action="{{ route('invoices.update-dates', $invoice) }}" class="p-5 space-y-3">
            @csrf @method('PUT')
            @if($kemitraanMode)<input type="hidden" name="kemitraan_mode" value="1">@endif
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-gray-700 mb-1">Periode Mulai</label>
                    <input type="date" name="period_start" value="{{ $invoice->period_start?->format('Y-m-d') }}"
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-700 mb-1">Periode Selesai</label>
                    <input type="date" name="period_end" value="{{ $invoice->period_end?->format('Y-m-d') }}"
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-700 mb-1">Tanggal Tagihan <span class="text-red-500">*</span></label>
                    <input type="date" name="invoice_date" required value="{{ $invoice->invoice_date?->format('Y-m-d') }}"
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-700 mb-1">Jatuh Tempo <span class="text-red-500">*</span></label>
                    <input type="date" name="due_date" required value="{{ $invoice->due_date?->format('Y-m-d') }}"
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
            </div>
            <div class="text-[11px] text-amber-700 bg-amber-50 border border-amber-100 rounded-lg p-2">
                <i class="fas fa-info-circle mr-1"></i> Tarif prorate menyesuaikan tanggal periode mulai: <strong>tgl 1–5 penuh, 6–25 prorate, 26–akhir gratis</strong>. Periode selesai otomatis ke akhir bulan; nominal &amp; status ikut menyesuaikan.
            </div>
            @unless($invoice->is_manual && $invoice->manual_type === 'pemasangan_baru')
            <label class="flex items-start gap-2 text-sm text-gray-700 bg-blue-50 border border-blue-100 rounded-lg p-2.5 cursor-pointer">
                <input type="checkbox" name="mark_new_install" value="1" class="mt-0.5 rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                <span><strong>Tandai sebagai Pemasangan Baru</strong><br>
                    <span class="text-[11px] text-gray-500">Invoice akan dipindah ke <strong>Invoice Manual</strong> &amp; ditandai <strong>invoice pemasangan baru</strong>.</span>
                </span>
            </label>
            @endunless
            <div class="flex items-center justify-end gap-2 pt-1">
                <button type="button" onclick="document.getElementById('edit-dates-modal').classList.add('hidden')"
                        class="px-4 py-2 text-sm text-gray-700 bg-white border border-gray-200 rounded-lg hover:bg-gray-50">Batal</button>
                <button type="submit"
                        class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-lg hover:bg-blue-700">
                    <i class="fas fa-save"></i> Simpan
                </button>
            </div>
        </form>
    </div>
</div>
@endif

@include('partials.terima-titip-modal')
@endsection
