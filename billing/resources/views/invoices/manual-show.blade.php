@php
    // Mode modal: render minimal tanpa sidebar/topbar (dipakai saat di-iframe dari list).
    $modalMode = request()->boolean('modal');
@endphp
@extends($modalMode ? 'layouts.modal' : 'layouts.app')
@section('title', 'Invoice Manual ' . $invoice->invoice_number)
@unless($modalMode)
@section('breadcrumb')
<a href="{{ route('invoices.manual.index') }}" class="text-gray-400 hover:text-gray-600">Invoice Manual</a>
<span class="mx-2 text-gray-300">/</span>
<span class="text-gray-600">{{ $invoice->invoice_number }}</span>
@endsection
@endunless

@section('content')
<div class="max-w-4xl mx-auto space-y-5">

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

    {{-- Header --}}
    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <div class="flex items-center gap-2 mb-1">
                <h1 class="text-2xl font-bold text-gray-800">{{ $invoice->invoice_number }}</h1>
                @php
                    $typeMap = ['pemasangan_baru'=>['label'=>'Pemasangan Baru','color'=>'purple'],'aktivasi_ulang'=>['label'=>'Aktivasi Ulang','color'=>'blue'],'lainnya'=>['label'=>'Lainnya','color'=>'gray']];
                    $t = $typeMap[$invoice->manual_type] ?? ['label'=>'Manual','color'=>'gray'];
                @endphp
                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-{{ $t['color'] }}-100 text-{{ $t['color'] }}-700">{{ $t['label'] }}</span>
            </div>
            <p class="text-gray-500 text-sm">Dibuat: {{ $invoice->created_at->isoFormat('D MMMM YYYY, HH:mm') }}</p>
        </div>
        <div class="flex gap-2 flex-wrap">
            <a href="{{ route('invoices.manual.index') }}"
               class="inline-flex items-center gap-2 px-4 py-2 bg-white text-gray-700 text-sm font-medium rounded-xl border border-gray-200 hover:bg-gray-50">
                <i class="fas fa-arrow-left"></i> Kembali
            </a>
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
            @if(!in_array($invoice->status, ['paid','cancelled']))
            <button type="button" onclick="document.getElementById('edit-modal').classList.remove('hidden')"
                    class="inline-flex items-center gap-2 px-4 py-2 bg-yellow-500 text-white text-sm font-medium rounded-xl hover:bg-yellow-600">
                <i class="fas fa-edit"></i> Edit
            </button>
            @endif
            @if($invoice->status === 'paid')
            {{-- Invoice lunas: hanya tanggal yang boleh diedit --}}
            <button type="button" onclick="document.getElementById('edit-dates-modal').classList.remove('hidden')"
                    class="inline-flex items-center gap-2 px-4 py-2 bg-yellow-500 text-white text-sm font-medium rounded-xl hover:bg-yellow-600">
                <i class="fas fa-calendar-day"></i> Edit Tanggal
            </button>
            @endif
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">

        {{-- Invoice Card --}}
        <div class="lg:col-span-2 space-y-5">
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-6">
                <div class="flex justify-between items-start mb-6">
                    <div>
                        <h2 class="text-lg font-bold text-gray-800">INVOICE MANUAL</h2>
                        <p class="text-2xl font-mono font-bold text-blue-600 mt-1">{{ $invoice->invoice_number }}</p>
                    </div>
                    <span class="badge-{{ $invoice->status }} text-base px-4 py-1.5">{{ strtoupper($invoice->status) }}</span>
                </div>

                <div class="grid grid-cols-2 gap-6 mb-6">
                    <div>
                        <p class="text-xs text-gray-400 uppercase font-semibold mb-2">Tagihan Untuk</p>
                        <p class="font-semibold text-gray-800">{{ $invoice->customer->name }}</p>
                        <p class="text-sm text-gray-500">{{ $invoice->customer->customer_id }}</p>
                        @if($invoice->customer->whatsapp)
                        <p class="text-sm text-gray-500">{{ $invoice->customer->whatsapp }}</p>
                        @endif
                        <p class="text-sm text-gray-500 mt-1">{{ $invoice->customer->address }}</p>
                    </div>
                    <div>
                        <p class="text-xs text-gray-400 uppercase font-semibold mb-2">Detail Invoice</p>
                        <div class="space-y-1.5 text-sm">
                            <div class="flex justify-between">
                                <span class="text-gray-500">Jenis</span>
                                <span class="font-medium text-{{ $t['color'] }}-700">{{ $t['label'] }}</span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-gray-500">Tanggal</span>
                                <span>{{ $invoice->invoice_date?->format('d/m/Y') }}</span>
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
                            @if($invoice->wa_notified_at)
                            <div class="flex justify-between">
                                <span class="text-gray-500">WA Terkirim</span>
                                <span class="text-green-600 text-xs">{{ $invoice->wa_notified_at->format('d M H:i') }}</span>
                            </div>
                            @endif
                        </div>
                    </div>
                </div>

                {{-- Items --}}
                @php $mHargaPaketShow = ($invoice->subtotal ?? 0) / 111 * 100; @endphp
                <table class="w-full mb-6" x-data>
                    <thead>
                        <tr class="border-b border-gray-200">
                            <th class="py-2 text-left text-xs font-semibold text-gray-500 uppercase">Deskripsi</th>
                            <th class="py-2 text-center text-xs font-semibold text-gray-500 uppercase w-16">Qty</th>
                            <th class="py-2 text-right text-xs font-semibold text-gray-500 uppercase">Harga</th>
                            <th class="py-2 text-right text-xs font-semibold text-gray-500 uppercase">Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($invoice->items as $item)
                        <tr class="border-b border-gray-50">
                            <td class="py-3 text-sm text-gray-800">{{ $item->description }}</td>
                            <td class="py-3 text-sm text-center text-gray-600">{{ $item->quantity }}</td>
                            <td class="py-3 text-sm text-right font-mono">
                                <span x-show="!$store.display.showTax">Rp {{ number_format($item->unit_price, 0, ',', '.') }}</span>
                                <span x-show="$store.display.showTax" x-cloak>Rp {{ number_format($item->unit_price / 111 * 100, 0, ',', '.') }}</span>
                            </td>
                            <td class="py-3 text-sm text-right font-mono font-semibold">
                                <span x-show="!$store.display.showTax">Rp {{ number_format($item->total_price, 0, ',', '.') }}</span>
                                <span x-show="$store.display.showTax" x-cloak>Rp {{ number_format($item->total_price / 111 * 100, 0, ',', '.') }}</span>
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>

                {{-- Totals --}}
                <div class="ml-auto w-72 space-y-2" x-data>

                    {{-- Mode Harga Real & PPN --}}
                    <template x-if="$store.display.showTax">
                        <div class="space-y-2">
                            <div class="flex justify-between text-sm">
                                <span class="text-gray-500">Harga Paket</span>
                                <span class="font-mono">Rp {{ number_format($mHargaPaketShow, 0, ',', '.') }}</span>
                            </div>
                            <div class="flex justify-between text-sm">
                                <span class="text-orange-500">PPN 11%</span>
                                <span class="font-mono text-orange-600">Rp {{ number_format($mHargaPaketShow * 0.11, 0, ',', '.') }}</span>
                            </div>
                            @if($invoice->admin_fee > 0)
                            <div class="flex justify-between text-sm">
                                <span class="text-blue-500">Biaya Admin</span>
                                <span class="font-mono text-blue-600">Rp {{ number_format($invoice->admin_fee, 0, ',', '.') }}</span>
                            </div>
                            @endif
                        </div>
                    </template>

                    {{-- Mode Normal --}}
                    <template x-if="!$store.display.showTax">
                        <div class="space-y-2">
                            <div class="flex justify-between text-sm">
                                <span class="text-gray-500">Subtotal</span>
                                <span class="font-mono">Rp {{ number_format($invoice->subtotal, 0, ',', '.') }}</span>
                            </div>
                            @if($invoice->tax_amount > 0)
                            <div class="flex justify-between text-sm">
                                <span class="text-gray-500">PPN ({{ $invoice->tax_percent }}%)</span>
                                <span class="font-mono">Rp {{ number_format($invoice->tax_amount, 0, ',', '.') }}</span>
                            </div>
                            @endif
                            @if($invoice->admin_fee > 0)
                            <div class="flex justify-between text-sm">
                                <span class="text-gray-500">Biaya Admin</span>
                                <span class="font-mono">Rp {{ number_format($invoice->admin_fee, 0, ',', '.') }}</span>
                            </div>
                            @endif
                        </div>
                    </template>

                    <div class="flex justify-between font-bold text-base border-t border-gray-200 pt-2 mt-2">
                        <span>Total</span>
                        <span class="font-mono text-blue-600">Rp {{ number_format($invoice->total_amount, 0, ',', '.') }}</span>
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

            {{-- Payment History --}}
            @if($invoice->payments->count() > 0)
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
                        <div class="flex items-center gap-3">
                            <div class="w-8 h-8 bg-green-100 rounded-full flex items-center justify-center">
                                <i class="fas fa-check text-green-600 text-xs"></i>
                            </div>
                            <div>
                                <p class="text-sm font-medium text-gray-800">
                                    {{ $pay->payment_number }}
                                    @if($pay->is_titip)
                                        <span class="ml-1 inline-flex items-center gap-1 px-1.5 py-0.5 rounded-full text-[10px] font-semibold {{ $pay->titip_settled_at ? 'bg-emerald-50 text-emerald-600' : 'bg-amber-50 text-amber-600' }}"
                                              @if($pay->titip_by) title="Dititipkan oleh: {{ $pay->titip_by }}" @endif>
                                            <i class="fas fa-hand-holding-dollar text-[8px]"></i>
                                            {{ $pay->titip_settled_at ? 'Titip · disetor' : 'Titip' }}
                                        </span>
                                    @endif
                                </p>
                                <p class="text-xs text-gray-500">
                                    {{ ucfirst($pay->method) }}
                                    &bull; {{ \Carbon\Carbon::parse($pay->paid_at)->format('d M Y, H:i') }}
                                    @if($pay->receivedBy) &bull; {{ $pay->receivedBy->name }} @endif
                                </p>
                                @if($pay->is_titip && $pay->titip_by)<p class="text-[11px] text-amber-600">Dititipkan oleh: <strong>{{ $pay->titip_by }}</strong></p>@endif
                                @if($pay->notes)<p class="text-xs text-gray-400">{{ $pay->notes }}</p>@endif
                                @if($pay->is_titip && !$pay->titip_settled_at)
                                <button type="button" class="mt-1 inline-flex items-center gap-1 px-2 py-1 text-[10px] font-semibold bg-emerald-600 text-white rounded-lg hover:bg-emerald-700 transition-colors"
                                        onclick="openTerimaTitip('{{ route('payments.terima-titip', $pay) }}', @js($pay->titip_by), @js($invoice->invoice_number), {{ (float) $pay->amount }})">
                                    <i class="fas fa-hand-holding-dollar text-[9px]"></i> Terima Uang
                                </button>
                                @endif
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
                                    title="Edit pembayaran (metode, nominal, tanggal)">
                                <i class="fas fa-edit text-xs"></i>
                            </button>
                            {{-- Batalkan SATU pembayaran (mis. hapus pembayaran dobel) --}}
                            <form id="delpay-{{ $pay->id }}" method="POST" action="{{ route('payments.destroy', $pay) }}" class="inline">
                                @csrf @method('DELETE')
                            </form>
                            <button type="button"
                                    onclick="confirmDialog('Batalkan pembayaran {{ $pay->payment_number }} (Rp {{ number_format($pay->amount, 0, ',', '.') }})? Gunakan untuk menghapus pembayaran dobel — status & nominal invoice dihitung ulang.', function(){ document.getElementById('delpay-{{ $pay->id }}').submit(); }, 'Ya, Batalkan')"
                                    class="p-1.5 text-red-600 hover:bg-red-100 rounded-lg transition-colors"
                                    title="Batalkan pembayaran (hapus dobel)">
                                <i class="fas fa-trash text-xs"></i>
                            </button>
                        </div>
                    </div>
                    @endforeach
                </div>
            </div>

            {{-- Modal Batalkan Pembayaran (hapus semua pembayaran + reset status) --}}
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
                            </ul>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Alasan pembatalan <span class="text-gray-400">(opsional)</span></label>
                            <textarea name="reason" rows="2" maxlength="500" placeholder="mis. dana transfer batal / salah input / dobel bayar"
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

            {{-- Modal Edit Pembayaran (bisa ubah metode walau invoice sudah lunas) --}}
            <div id="editPaymentModal" class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
                <div class="bg-white rounded-xl shadow-xl w-full max-w-md">
                    <div class="p-5 border-b flex items-center justify-between">
                        <div>
                            <h3 class="font-bold text-gray-800">Edit Pembayaran</h3>
                            <p class="text-xs text-gray-500 mt-0.5" id="editPaymentNumber"></p>
                        </div>
                        <button type="button" onclick="closeEditPayment()" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
                    </div>
                    <form id="editPaymentForm" method="POST" class="p-5 space-y-4">
                        @csrf @method('PUT')
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Nominal (Rp) <span class="text-red-500">*</span></label>
                            <input type="number" name="amount" id="editPayAmount" required min="1" step="any"
                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-500">
                            <p class="text-[11px] text-gray-400 mt-1">Total invoice: Rp {{ number_format($invoice->total_amount, 0, ',', '.') }}</p>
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
                            Status invoice ikut ter-update otomatis sesuai total pembayaran setelah perubahan.
                        </div>
                        <div class="flex gap-3 pt-2">
                            <button type="button" onclick="closeEditPayment()" class="flex-1 px-4 py-2 border border-gray-300 rounded-lg text-sm font-medium">Batal</button>
                            <button type="submit" class="flex-1 bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-lg text-sm font-medium">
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
                document.getElementById('editPayAmount').value = data.amount;
                document.getElementById('editPayPaidAt').value = data.paid_at;
                document.getElementById('editPayNotes').value  = data.notes || '';
                const sel = document.getElementById('editPayMethod');
                Array.from(sel.querySelectorAll('option[data-legacy]')).forEach(o => o.remove());
                let matched = false;
                if (data.method === 'transfer') {
                    const opts = Array.from(sel.options).filter(o => o.value === 'transfer');
                    const byNote = opts.find(o => o.dataset.bank && (data.notes || '').includes(o.dataset.bank));
                    const pick = byNote || opts[0];
                    if (pick) { pick.selected = true; matched = true; }
                } else {
                    const pick = Array.from(sel.options).find(o => o.value === data.method && !o.dataset.bank);
                    if (pick) { pick.selected = true; matched = true; }
                }
                if (!matched) {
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
            function closeEditPayment() { document.getElementById('editPaymentModal').classList.add('hidden'); }
            </script>
            @endif
        </div>

        {{-- Sidebar --}}
        <div class="space-y-5">

            {{-- Catat Pembayaran --}}
            @if(in_array($invoice->status, ['unpaid','partial','overdue']))
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5">
                <h3 class="font-semibold text-gray-800 mb-4 flex items-center gap-2">
                    <i class="fas fa-money-bill-wave text-green-500"></i> Catat Pembayaran
                </h3>

                {{-- Payment Gateway --}}
                @if(setting('doku_enabled'))
                <form method="POST" action="{{ route('invoices.manual.pay-doku', $invoice) }}" class="mb-4">
                    @csrf
                    <button type="submit"
                            class="w-full inline-flex items-center justify-center gap-2 px-4 py-2.5 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700 transition-colors">
                        <i class="fas fa-credit-card"></i> Bayar via Payment Gateway
                    </button>
                </form>
                <div class="relative mb-4">
                    <div class="absolute inset-0 flex items-center"><div class="w-full border-t border-gray-200"></div></div>
                    <div class="relative flex justify-center"><span class="bg-white px-2 text-xs text-gray-400">atau catat manual</span></div>
                </div>
                @endif

                <form id="pay-form" method="POST" action="{{ route('invoices.pay', $invoice) }}" class="space-y-4">
                    @csrf
                    {{-- Hidden input untuk paid_at — diisi dari modal Konfirmasi sebelum submit --}}
                    <input type="hidden" name="paid_at" id="pay-paid-at-hidden">
                    {{-- Titip Bayar — diisi dari modal konfirmasi sebelum submit --}}
                    <input type="hidden" name="is_titip" id="pay-is-titip" value="0">
                    <input type="hidden" name="titip_by" id="pay-titip-by" value="">
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">Metode</label>
                        <select name="method" id="pay-method" onchange="onPayMethodChange()"
                                class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                            <option value="cash">Cash / Tunai</option>
                            @foreach($bankAccounts as $ba)
                            <option value="transfer" data-bank="{{ $ba->bank_type }} — {{ $ba->account_number }} a/n {{ $ba->account_name }}">
                                Transfer: {{ $ba->bank_type }} — {{ $ba->account_number }} ({{ $ba->account_name }})
                            </option>
                            @endforeach
                        </select>
                        {{-- Info rekening tujuan transfer (terpilih) — dikirim ke backend untuk dicatat di notes. --}}
                        <input type="hidden" name="bank_account_info" id="bank-account-info">
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">Jumlah</label>
                        <input type="number" name="amount" id="pay-amount" value="{{ $invoice->total_amount - $invoice->paid_amount }}" min="1"
                               class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 font-mono">
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">Catatan</label>
                        <input type="text" name="notes" id="pay-notes" placeholder="Opsional"
                               class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                    <label class="flex items-center gap-2.5 p-3 rounded-xl border border-gray-200 bg-gray-50 cursor-pointer hover:bg-gray-100 transition-colors">
                        <input type="checkbox" name="admin_fee_enabled" value="1"
                               form="admin-fee-form"
                               {{ $invoice->admin_fee > 0 ? 'checked' : '' }}
                               onchange="document.getElementById('admin-fee-form').submit()"
                               class="w-4 h-4 text-blue-600 border-gray-300 rounded focus:ring-blue-500">
                        <div class="flex items-center justify-between flex-1 text-sm">
                            <span class="text-gray-700 font-medium">Biaya Admin</span>
                            <span class="font-mono text-gray-500">Rp {{ number_format((float) setting('admin_fee', 5000), 0, ',', '.') }}</span>
                        </div>
                    </label>
                    <button type="button" onclick="showPayConfirm()"
                            class="w-full inline-flex items-center justify-center gap-2 px-4 py-2.5 bg-green-600 text-white text-sm font-medium rounded-xl hover:bg-green-700 transition-colors">
                        <i class="fas fa-check"></i> Bayar
                    </button>
                </form>
            </div>
            @endif

            {{-- Ringkasan --}}
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5">
                <h3 class="font-semibold text-gray-800 mb-4">Ringkasan</h3>
                <div class="space-y-3">
                    <div class="flex justify-between text-sm">
                        <span class="text-gray-500">Status</span>
                        <span class="badge-{{ $invoice->status }}">{{ ucfirst($invoice->status) }}</span>
                    </div>
                    <div class="flex justify-between text-sm">
                        <span class="text-gray-500">Total Tagihan</span>
                        <span class="font-semibold font-mono">Rp {{ number_format($invoice->total_amount, 0, ',', '.') }}</span>
                    </div>
                    <div class="flex justify-between text-sm">
                        <span class="text-gray-500">Sudah Dibayar</span>
                        <span class="font-semibold font-mono text-green-600">Rp {{ number_format($invoice->paid_amount, 0, ',', '.') }}</span>
                    </div>
                    <div class="flex justify-between text-sm border-t border-gray-100 pt-3 font-bold">
                        <span>Sisa</span>
                        <span class="font-mono {{ ($invoice->total_amount - $invoice->paid_amount) > 0 ? 'text-red-600' : 'text-green-600' }}">
                            Rp {{ number_format($invoice->total_amount - $invoice->paid_amount, 0, ',', '.') }}
                        </span>
                    </div>
                </div>
            </div>

            {{-- Pelanggan --}}
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5">
                <h3 class="font-semibold text-gray-800 mb-3">Pelanggan</h3>
                <a href="{{ route('customers.show', $invoice->customer) }}"
                   class="flex items-center gap-3 p-3 rounded-xl bg-gray-50 hover:bg-blue-50 transition-colors">
                    <div class="w-9 h-9 bg-blue-100 rounded-full flex items-center justify-center shrink-0">
                        <i class="fas fa-user text-blue-600 text-sm"></i>
                    </div>
                    <div class="min-w-0">
                        <p class="text-sm font-semibold text-gray-800 truncate">{{ $invoice->customer->name }}</p>
                        <p class="text-xs text-gray-400">{{ $invoice->customer->customer_id }}</p>
                    </div>
                    <i class="fas fa-chevron-right text-gray-300 text-xs ml-auto"></i>
                </a>
                @if($invoice->customer->zone)
                <div class="mt-2 px-3 py-1.5 text-xs text-gray-500">
                    <i class="fas fa-map-marker-alt text-gray-300 mr-1"></i> {{ $invoice->customer->zone->name }}
                </div>
                @endif
            </div>

        </div>
    </div>

</div>

{{-- Admin Fee Form (di luar semua card, dihubungkan via form= attribute) --}}
@if(!in_array($invoice->status, ['paid','cancelled']))
<form method="POST" action="{{ route('invoices.manual.update', $invoice) }}" id="admin-fee-form" style="display:none">
    @csrf @method('PUT')
    <input type="hidden" name="invoice_date" value="{{ $invoice->invoice_date?->format('Y-m-d') }}">
    <input type="hidden" name="due_date"     value="{{ $invoice->due_date?->format('Y-m-d') }}">
    <input type="hidden" name="manual_type"  value="{{ $invoice->manual_type }}">
    <input type="hidden" name="status"       value="{{ $invoice->status }}">
    <input type="hidden" name="notes"        value="{{ $invoice->notes }}">
</form>
@endif

{{-- Edit Modal --}}
@if(!in_array($invoice->status, ['paid','cancelled']))
<div id="edit-modal" class="hidden fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/40">
    <div class="bg-white rounded-2xl shadow-xl w-full max-w-md">
        <div class="flex items-center justify-between px-5 py-3 border-b border-gray-100">
            <h3 class="font-semibold text-gray-800 text-sm">Edit Invoice {{ $invoice->invoice_number }}</h3>
            <button type="button" onclick="document.getElementById('edit-modal').classList.add('hidden')"
                    class="text-gray-400 hover:text-gray-600 text-xl leading-none">&times;</button>
        </div>
        <form method="POST" action="{{ route('invoices.manual.update', $invoice) }}" class="p-5 space-y-4">
            @csrf @method('PUT')
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-gray-700 mb-1">Tanggal Invoice</label>
                    <input type="date" name="invoice_date" value="{{ $invoice->invoice_date?->format('Y-m-d') }}" required
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-700 mb-1">Jatuh Tempo</label>
                    <input type="date" name="due_date" value="{{ $invoice->due_date?->format('Y-m-d') }}" required
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
            </div>
            <div>
                <label class="block text-xs font-semibold text-gray-700 mb-1">Jenis Invoice</label>
                <select name="manual_type" required
                        class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                    <option value="pemasangan_baru" {{ $invoice->manual_type === 'pemasangan_baru' ? 'selected' : '' }}>Pemasangan Baru</option>
                    <option value="aktivasi_ulang"  {{ $invoice->manual_type === 'aktivasi_ulang'  ? 'selected' : '' }}>Aktivasi Ulang</option>
                    <option value="lainnya"         {{ $invoice->manual_type === 'lainnya'         ? 'selected' : '' }}>Lainnya</option>
                </select>
            </div>
            <div>
                <label class="block text-xs font-semibold text-gray-700 mb-1">Bulan Tagihan <span class="text-gray-400 font-normal">(opsional)</span></label>
                <input type="month" name="billing_month" value="{{ $invoice->period_start?->format('Y-m') }}"
                       class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                <p class="text-[11px] text-gray-400 mt-1">Menentukan periode tagihan (awal–akhir bulan). Kosongkan bila tak berperiode.</p>
            </div>
            <input type="hidden" name="status" value="{{ $invoice->status }}">
            <div>
                <label class="block text-xs font-semibold text-gray-700 mb-1">Catatan</label>
                <textarea name="notes" rows="2"
                          class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">{{ $invoice->notes }}</textarea>
            </div>
            <label class="flex items-center gap-2.5 p-3 rounded-xl border border-gray-200 bg-gray-50 cursor-pointer hover:bg-gray-100 transition-colors">
                <input type="checkbox" name="admin_fee_enabled" value="1"
                       {{ $invoice->admin_fee > 0 ? 'checked' : '' }}
                       class="w-4 h-4 text-blue-600 border-gray-300 rounded focus:ring-blue-500">
                <div>
                    <span class="text-xs font-semibold text-gray-700">Biaya Admin</span>
                    <span class="text-xs text-gray-400 ml-1">(Rp {{ number_format((float) setting('admin_fee', 5000), 0, ',', '.') }})</span>
                </div>
            </label>
            <div class="flex justify-end gap-2 pt-1">
                <button type="button" onclick="document.getElementById('edit-modal').classList.add('hidden')"
                        class="px-4 py-2 text-sm text-gray-600 border border-gray-200 rounded-xl hover:bg-gray-50">Batal</button>
                <button type="submit" class="px-5 py-2 bg-yellow-500 text-white text-sm rounded-xl hover:bg-yellow-600">Simpan</button>
            </div>
        </form>
    </div>
</div>
@endif

{{-- Modal Konfirmasi Pembayaran (sama dengan invoice bulanan) --}}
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
                    <span class="font-medium text-gray-800">{{ $invoice->customer->name ?? '—' }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-gray-500">Metode</span>
                    <span id="confirm-method" class="font-medium text-gray-800 capitalize">—</span>
                </div>
            </div>

            {{-- Tanggal Bayar — default "Sekarang" + tombol edit --}}
            <div class="mb-5">
                <label class="block text-xs font-medium text-gray-600 mb-1.5">
                    Tanggal Bayar
                </label>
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
                <div id="paid-at-edit" class="hidden items-center gap-2">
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
            <div>
                <label class="block text-xs font-semibold text-gray-700 mb-1">Bulan Tagihan</label>
                <input type="month" name="billing_month" value="{{ $invoice->period_start?->format('Y-m') }}"
                       class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                <p class="text-[11px] text-gray-400 mt-1">Periode diset 1 bulan penuh (tgl 1 s/d akhir bulan). Kosongkan bila tak berperiode.</p>
            </div>
            <div class="grid grid-cols-2 gap-3">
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
                <i class="fas fa-info-circle mr-1"></i> Hanya periode & tanggal yang diubah. Nominal & status lunas tidak terpengaruh.
            </div>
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

@push('scripts')
<script>
// ── Modal Konfirmasi Pembayaran ───────────────────────────────────────────
function _fmtRp(n) { return 'Rp ' + (Math.round(n)||0).toLocaleString('id-ID'); }
function _nowLocal() {
    const now = new Date();
    const pad = n => String(n).padStart(2, '0');
    return `${now.getFullYear()}-${pad(now.getMonth()+1)}-${pad(now.getDate())}T${pad(now.getHours())}:${pad(now.getMinutes())}`;
}
let _paidAtOverride = null;

function openPaidAtEdit() {
    const editEl = document.getElementById('paid-at-edit');
    const viewEl = document.getElementById('paid-at-view');
    const input  = document.getElementById('confirm-paid-at');
    if (!input.value) input.value = _nowLocal();
    editEl.classList.remove('hidden');
    editEl.classList.add('flex');
    viewEl.classList.add('hidden');
}

function resetPaidAt() {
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

// Sinkronkan rekening tujuan transfer ke hidden input bank_account_info.
function onPayMethodChange() {
    const sel      = document.getElementById('pay-method');
    const bankInfo = document.getElementById('bank-account-info');
    if (!sel || !bankInfo) return;
    const opt = sel.options[sel.selectedIndex];
    bankInfo.value = (sel.value === 'transfer') ? (opt.getAttribute('data-bank') ?? '') : '';
}

function showPayConfirm() {
    const sel    = document.getElementById('pay-method');
    const amount = parseFloat(document.getElementById('pay-amount').value) || 0;
    const notes  = document.getElementById('pay-notes')?.value.trim() ?? '';
    const method = sel.options[sel.selectedIndex].text;

    onPayMethodChange(); // pastikan bank_account_info terisi sebelum konfirmasi
    resetPaidAt();

    // Reset Titip Bayar tiap kali modal dibuka
    document.getElementById('confirm-is-titip').checked = false;
    document.getElementById('confirm-titip-by').value = '';
    document.getElementById('confirm-titip-by-wrap').classList.add('hidden');

    document.getElementById('confirm-method').textContent = method;
    document.getElementById('confirm-amount').textContent = _fmtRp(amount);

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

// ── Countdown DOKU (existing) ────────────────────────────────────────────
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
</script>
@endpush
