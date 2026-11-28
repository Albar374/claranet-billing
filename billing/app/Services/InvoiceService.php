<?php
namespace App\Services;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\MikrotikDevice;
use App\Models\Payment;
use App\Services\AppNotificationService;
use App\Services\WhatsappService;

class InvoiceService
{
    /**
     * Jumlah pelanggan yang dilewati pada bulkGenerate terakhir karena masih
     * punya tagihan yang sudah jatuh tempo (belum lunas & due_date terlewati).
     * Dibaca controller untuk ditampilkan di pesan hasil generate.
     */
    public int $skippedOverdueCount = 0;

    /**
     * Jumlah pelanggan RESELLER yang dilewati saat bulkGenerate karena BARU bergabung
     * di bulan yang di-generate (join_date pada bulan tsb) — bulan pertama tidak ditagih
     * bulanan (sudah ditangani saat aktivasi/pemasangan).
     */
    public int $skippedNewJoinCount = 0;

    public function create(
        int $customerId,
        string $periodStart,
        string $periodEnd,
        string $dueDate,
        float $discount = 0,
        string $notes = '',
        ?string $invoiceDate = null,
        bool $useAdminFee = true,
        bool $isNewCustomer = false,
        bool $sendWa = true
    ): Invoice {
        $customer     = Customer::with('package')->findOrFail($customerId);
        $packagePrice = (float) $customer->package->price;
        $start        = \Carbon\Carbon::parse($periodStart);

        $customerAddons = !empty($customer->addon_ids)
            ? \App\Models\Addon::whereIn('id', $customer->addon_ids)->orderBy('sort_order')->orderBy('name')->get()
            : collect();
        $addonsTotal = $customerAddons->sum(fn($a) => (float) $a->price);

        // Resolver diskon: kalau caller pass $discount eksplisit > 0 → override manual.
        // Kalau $discount == 0 (default) → auto-resolve dari profile diskon pelanggan
        // (rentang bulan + tipe nominal/persentase + prorate proporsional).
        $resolveDisc = function (\Carbon\Carbon $period, float $subtotal, ?int $prorateDays = null, ?int $prorateMonth = null) use ($customer, $discount) {
            if ($discount > 0) {
                return ['amount' => $discount, 'note' => 'Diskon manual'];
            }
            return $customer->resolveDiscount($period, $subtotal, $prorateDays, $prorateMonth);
        };

        // PPN per-pelanggan: aktif jika customer.tax_enabled = true.
        // tax_enabled artinya HARGA PAKET BELUM TERMASUK PPN — PPN ditambahkan di ATAS
        // subtotal. Rumus FORWARD: ppn = subtotal × pct / 100. Total invoice naik
        // sebesar nilai PPN-nya.
        $globalTaxPct  = (float) setting('tax_percent', \App\Support\ResellerRevenue::PPN_PERCENT);
        $custTaxPct    = $customer->tax_enabled ? $globalTaxPct : 0;

        if ($start->day >= 26) {
            // Aktif tanggal 26–31: buat DUA invoice terpisah
            // 1. Invoice gratis (sisa bulan ini, Rp 0) — tidak kirim WA
            // 2. Invoice bulan depan (harga penuh) — kirim WA
            $freeStart  = $start->copy();
            $freeEnd    = $start->copy()->endOfMonth();
            // startOfMonth() DULU baru addMonth() → cegah month-overflow Carbon.
            // Mis. aktif 31 Agustus: addMonth() pada tgl 31 → "31 Sep" tak ada →
            // melimpah ke 1 Oktober. Dengan startOfMonth dulu (1 Agu → 1 Sep) aman.
            $nextStart  = $start->copy()->startOfMonth()->addMonth();
            $nextEnd    = $nextStart->copy()->endOfMonth();
            $taxPercent  = $custTaxPct;
            $adminFeeAmt = $useAdminFee ? (float) setting('admin_fee', 5000) : 0;

            // — Invoice 1: Gratis —
            $freeInvoice = Invoice::create([
                'invoice_number'  => Invoice::generateNumber((bool) $customer->reseller_id),
                'customer_id'     => $customerId,
                'package_id'      => $customer->package_id,
                'period_start'    => $freeStart->toDateString(),
                'period_end'      => $freeEnd->toDateString(),
                'invoice_date'    => $invoiceDate ?? now()->toDateString(),
                'due_date'        => $freeEnd->toDateString(),
                'subtotal'        => 0,
                'tax_percent'     => 0,
                'tax_amount'      => 0,
                'discount_amount' => 0,
                'admin_fee'       => 0,
                'total_amount'    => 0,
                'paid_amount'     => 0,
                'status'          => 'paid',
                'paid_at'         => now(),
                'notes'           => 'Bulan perdana – gratis',
                'is_manual'       => $isNewCustomer,
                'manual_type'     => $isNewCustomer ? 'pemasangan_baru' : null,
                'is_new_customer' => $isNewCustomer,
                'created_by'      => auth()->id(),
            ]);
            $freeInvoice->update(['wa_notified_at' => now()]); // skip WA

            InvoiceItem::create([
                'invoice_id'  => $freeInvoice->id,
                'description' => 'Gratis - ' . $customer->package->name
                               . ' (' . $freeStart->isoFormat('D MMM') . ' s/d ' . $freeEnd->isoFormat('D MMM YYYY') . ')',
                'quantity'    => 1,
                'unit_price'  => 0,
                'total_price' => 0,
            ]);
            foreach ($customerAddons as $addon) {
                InvoiceItem::create([
                    'invoice_id'  => $freeInvoice->id,
                    'description' => 'Gratis - ' . $addon->name
                                   . ' (' . $freeStart->isoFormat('D MMM') . ' s/d ' . $freeEnd->isoFormat('D MMM YYYY') . ')',
                    'quantity'    => 1,
                    'unit_price'  => 0,
                    'total_price' => 0,
                ]);
            }

            // — Invoice 2: Bulan depan —
            $dueHours     = max(1, (int) setting('new_customer_due_hours', 3));
            $dueAt        = now()->addHours($dueHours);
            $nextSubtotal = $packagePrice + $addonsTotal;
            // PPN INKLUSIF: harga sudah termasuk PPN → tax_amount=0, PPN diturunkan saat tampil.
            $nextTax      = 0;
            // Resolve diskon pelanggan untuk bulan depan (kalau aktif & match periode)
            $nextDisc     = $resolveDisc($nextStart, $nextSubtotal);
            $nextDiscAmt  = $nextDisc['amount'];
            $nextDiscNote = $nextDisc['note'];
            $nextTotal    = $nextSubtotal + $adminFeeAmt - $nextDiscAmt;

            $nextInvoice = Invoice::create([
                'invoice_number'  => Invoice::generateNumber((bool) $customer->reseller_id),
                'customer_id'     => $customerId,
                'package_id'      => $customer->package_id,
                'period_start'    => $nextStart->toDateString(),
                'period_end'      => $nextEnd->toDateString(),
                'invoice_date'    => $invoiceDate ?? now()->toDateString(),
                'due_date'        => $dueAt->toDateString(),
                'due_at'          => $dueAt,
                'subtotal'        => $nextSubtotal,
                'tax_percent'     => $taxPercent,
                'tax_amount'      => $nextTax,
                'discount_amount' => $nextDiscAmt,
                'discount_note'   => $nextDiscNote,
                'admin_fee'       => $adminFeeAmt,
                'total_amount'    => $nextTotal,
                'paid_amount'     => 0,
                'status'          => 'unpaid',
                'paid_at'         => null,
                'notes'           => $notes,
                // Invoice bulan depan = tagihan RUTIN → masuk Invoice BULANAN (bukan
                // Manual). Invoice gratis sisa bulan ini (di atas) tetap jadi penanda
                // pemasangan baru. is_new_customer TETAP true: countdown jatuh tempo
                // 3 jam & isolirnya ditangani markNewCustomerOverdue(), sedangkan
                // markOverdue() bulanan sengaja melewati invoice is_new_customer.
                'is_manual'       => false,
                'manual_type'     => null,
                'is_new_customer' => true,
                'created_by'      => auth()->id(),
            ]);

            InvoiceItem::create([
                'invoice_id'  => $nextInvoice->id,
                'description' => $customer->package->name . ' - ' . $nextStart->isoFormat('MMMM YYYY'),
                'quantity'    => 1,
                'unit_price'  => $packagePrice,
                'total_price' => $packagePrice,
            ]);
            foreach ($customerAddons as $addon) {
                InvoiceItem::create([
                    'invoice_id'  => $nextInvoice->id,
                    'description' => $addon->name,
                    'quantity'    => 1,
                    'unit_price'  => (float) $addon->price,
                    'total_price' => (float) $addon->price,
                ]);
            }

            // Kirim WA hanya untuk invoice bulan depan (hormati flag $sendWa)
            if ($sendWa && setting('whatsapp_enabled') && setting('whatsapp_send_invoice')) {
                try {
                    $ok = app(WhatsappService::class)->sendInvoiceNotification($nextInvoice, $customer->reseller ?? null);
                    if ($ok !== false) {
                        $nextInvoice->update(['wa_notified_at' => now()]);
                    }
                } catch (\Throwable) {}
            }

            // Notifikasi in-app untuk invoice bulan depan
            try {
                $url = route('pelanggan.invoices');
                app(AppNotificationService::class)->notifyCustomerInvoice(
                    $customerId, $nextInvoice->invoice_number, $url, $nextInvoice->id
                );
            } catch (\Throwable) {}

            return $nextInvoice;
        } elseif ($start->day <= 7) {
            // Bulan penuh: normalisasi ke hari 1 s/d hari terakhir bulan
            $periodStart  = $start->copy()->startOfMonth()->toDateString();
            $periodEnd    = $start->copy()->endOfMonth()->toDateString();
            $pkgItemPrice = $packagePrice;
            $subtotal     = $packagePrice + $addonsTotal;
            $taxPercent   = $custTaxPct;
            // PPN INKLUSIF: harga paket sudah termasuk PPN → tax_amount=0, PPN diturunkan saat tampil.
            $taxAmount    = 0;
            $adminFee     = $useAdminFee ? (float) setting('admin_fee', 5000) : 0;
            $disc         = $resolveDisc($start->copy()->startOfMonth(), $subtotal);
            $discount     = $disc['amount'];
            $discountNote = $disc['note'];
            $total        = $subtotal + $adminFee - $discount;
            $paidAmount   = 0;
            $status       = 'unpaid';
            $paidAt       = null;
            $itemDesc     = $customer->package->name . ' - ' . $start->isoFormat('MMMM YYYY');
            $prorateDays  = null;
            $prorateMonth = null;
        } else {
            // Prorate: dari tanggal mulai s/d akhir bulan (paket + addon ikut prorate)
            $end          = $start->copy()->endOfMonth();
            $periodEnd    = $end->toDateString();
            $daysInMonth  = $start->daysInMonth;
            // Hitung hari inklusif dari tanggal saja. JANGAN pakai diffInDays($end) karena
            // endOfMonth() berisi jam 23:59:59 → diffInDays jadi pecahan & round() bikin lebih 1 hari.
            $periodDays   = $daysInMonth - $start->day + 1;
            $pkgItemPrice = round($packagePrice * $periodDays / $daysInMonth);
            $addonsTotal  = $customerAddons->sum(fn($a) => round((float) $a->price * $periodDays / $daysInMonth));
            $subtotal     = $pkgItemPrice + $addonsTotal;
            $taxPercent   = $custTaxPct;
            // PPN INKLUSIF: hasil prorate sudah termasuk PPN → tax_amount=0, PPN diturunkan saat tampil.
            $taxAmount    = 0;
            $adminFee     = $useAdminFee ? (float) setting('admin_fee', 5000) : 0;
            // Diskon prorate proporsional dengan jumlah hari
            $disc         = $resolveDisc($start->copy()->startOfMonth(), $subtotal, $periodDays, $daysInMonth);
            $discount     = $disc['amount'];
            $discountNote = $disc['note'];
            $total        = $subtotal + $adminFee - $discount;
            $paidAmount   = 0;
            $status       = 'unpaid';
            $paidAt       = null;
            $itemDesc     = $customer->package->name
                          . ' (' . $start->isoFormat('D MMM') . ' s/d ' . $end->isoFormat('D MMM YYYY') . ')'
                          . " [{$periodDays}/{$daysInMonth} hari - Prorate]";
            $prorateDays  = $periodDays;
            $prorateMonth = $daysInMonth;
        }

        $newCustDueAt = $isNewCustomer
            ? now()->addHours(max(1, (int) setting('new_customer_due_hours', 3)))
            : null;

        $invoice = Invoice::create([
            'invoice_number'  => Invoice::generateNumber(),
            'customer_id'     => $customerId,
            'package_id'      => $customer->package_id,
            'period_start'    => $periodStart,
            'period_end'      => $periodEnd,
            'invoice_date'    => $invoiceDate ?? now()->toDateString(),
            'due_date'        => $dueDate,
            'due_at'          => $newCustDueAt,
            'subtotal'        => $subtotal,
            'tax_percent'     => $taxPercent,
            'tax_amount'      => $taxAmount,
            'discount_amount' => $discount,
            'discount_note'   => $discountNote ?? null,
            'admin_fee'       => $adminFee,
            'total_amount'    => $total,
            'paid_amount'     => $paidAmount,
            'status'          => $status,
            'paid_at'         => $paidAt,
            'notes'           => $notes,
            'is_manual'       => $isNewCustomer,
            'manual_type'     => $isNewCustomer ? 'pemasangan_baru' : null,
            'is_new_customer' => $isNewCustomer,
            'created_by'      => auth()->id(),
        ]);

        InvoiceItem::create([
            'invoice_id'  => $invoice->id,
            'description' => $itemDesc,
            'quantity'    => 1,
            'unit_price'  => $pkgItemPrice,
            'total_price' => $pkgItemPrice,
        ]);
        foreach ($customerAddons as $addon) {
            $addonPrice = $prorateDays !== null
                ? round((float) $addon->price * $prorateDays / $prorateMonth)
                : (float) $addon->price;
            $addonDesc  = $prorateDays !== null
                ? $addon->name . " [{$prorateDays}/{$prorateMonth} hari - Prorate]"
                : $addon->name;
            InvoiceItem::create([
                'invoice_id'  => $invoice->id,
                'description' => $addonDesc,
                'quantity'    => 1,
                'unit_price'  => $addonPrice,
                'total_price' => $addonPrice,
            ]);
        }

        if ($sendWa && setting('whatsapp_enabled') && setting('whatsapp_send_invoice')) {
            try {
                $ok = app(WhatsappService::class)->sendInvoiceNotification($invoice, $customer->reseller ?? null);
                if ($ok !== false) {
                    $invoice->update(['wa_notified_at' => now()]);
                }
            } catch (\Throwable) {
                // wa_notified_at tetap null — bisa di-resend manual
            }
        }

        // Notifikasi in-app ke pelanggan
        try {
            $url = route('pelanggan.invoices');
            app(AppNotificationService::class)->notifyCustomerInvoice(
                $customerId, $invoice->invoice_number, $url, $invoice->id
            );
        } catch (\Throwable) {}

        return $invoice;
    }

    public function pay(Invoice $invoice, float $amount, string $method, string $notes = '', string $gateway = '', string $gatewayTransactionId = '', string $gatewayReference = '', ?array $gatewayRaw = null, ?\Carbon\Carbon $paidAt = null, bool $isTitip = false, ?string $titipBy = null): Payment
    {
        // Titip bayar: tandai pembayaran + sisipkan keterangan ke notes supaya
        // tetap terbaca di mana pun notes ditampilkan (struk, riwayat, dll).
        $titipBy = $isTitip ? trim((string) $titipBy) : null;
        if ($isTitip) {
            $label = 'TITIP BAYAR' . ($titipBy !== '' && $titipBy !== null ? ' — dititipkan oleh: ' . $titipBy : '');
            $notes = $notes !== '' ? "[{$label}] {$notes}" : "[{$label}]";
        }

        // ── Anti double-bayar gateway (DOKU): webhook & auto-sync bisa memproses
        // pembayaran yang SAMA dan kadang menurunkan gateway_transaction_id berbeda
        // (payload notifikasi vs check-status) atau berjalan konkuren → dedupe
        // per-invoice gagal → invoice terbayar 2×. Guard: sebuah invoice hanya boleh
        // punya SATU pembayaran DOKU non-titip. Serialisasi via Cache::lock supaya
        // webhook vs auto-sync tak lolos bersamaan. Idempoten: kembalikan payment lama.
        $gwLock = null;
        if ($method === 'doku' && !$isTitip) {
            $conn   = $invoice->getConnectionName();
            $gwLock = \Illuminate\Support\Facades\Cache::lock('inv-doku-pay:' . $conn . ':' . $invoice->id, 15);
            try { $gwLock->block(8); } catch (\Throwable) { $gwLock = null; }

            $existing = Payment::on($conn)->where('invoice_id', $invoice->id)
                ->where('method', 'doku')->where('is_titip', false)
                ->when($gatewayTransactionId !== '', fn($q) => $q->orWhere('gateway_transaction_id', $gatewayTransactionId))
                ->first();
            if ($existing) {
                optional($gwLock)->release();
                \Illuminate\Support\Facades\Log::info('[InvoiceService::pay] Double pembayaran DOKU dicegah', [
                    'invoice' => $invoice->invoice_number,
                    'existing_payment' => $existing->payment_number,
                    'existing_txn' => $existing->gateway_transaction_id,
                    'incoming_txn' => $gatewayTransactionId,
                ]);
                // Pastikan status invoice konsisten (sudah lunas) tanpa menambah payment.
                if ($invoice->status !== 'paid' && (float) $invoice->paid_amount >= (float) $invoice->total_amount && (float) $invoice->total_amount > 0) {
                    $invoice->update(['status' => 'paid', 'paid_at' => $invoice->paid_at ?? now()]);
                }
                return $existing;
            }
        }

        try {
        $payment = Payment::create([
            'payment_number'         => Payment::generateNumber(),
            'invoice_id'             => $invoice->id,
            'customer_id'            => $invoice->customer_id,
            'amount'                 => $amount,
            'method'                 => $method,
            'gateway'                => $gateway ?: null,
            'gateway_transaction_id' => $gatewayTransactionId ?: null,
            'gateway_reference'      => $gatewayReference ?: null,
            'gateway_raw'            => $gatewayRaw ? json_encode($gatewayRaw, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
            'notes'                  => $notes,
            'is_titip'               => $isTitip,
            'titip_by'               => $titipBy ?: null,
            'received_by'            => auth()->id(),
            'paid_at'                => $paidAt ?? now(),
        ]);

        $invoice->increment('paid_amount', $amount);
        $invoice->refresh();

        if ($invoice->paid_amount >= $invoice->total_amount) {
            $invoice->update(['status' => 'paid', 'paid_at' => now(), 'payment_method' => $method]);

            // Award poin pelanggan: 1 poin tiap kelipatan setting('points_per_amount', 10000) — floor
            $customer = $invoice->customer;
            if ($customer) {
                $perAmount = (int) setting('points_per_amount', 10000);
                $perAmount = $perAmount > 0 ? $perAmount : 10000;
                $earned    = (int) floor(((float) $invoice->total_amount) / $perAmount);
                if ($earned > 0) {
                    \App\Models\CustomerPoint::create([
                        'customer_id' => $customer->id,
                        'invoice_id'  => $invoice->id,
                        'points'      => $earned,
                        'amount'      => $invoice->total_amount,
                        'source'      => 'payment',
                        'notes'       => "Invoice {$invoice->invoice_number} lunas",
                        'created_by'  => auth()->id(),
                    ]);
                    $customer->increment('total_points', $earned);
                }
            }
            try { \App\Support\Features\Loyalty\Loyalty::onInvoicePaid($invoice, $payment); } catch (\Throwable) {} // POIN LOYALITAS (setelah commit, idempoten)

            // Auto-pulihkan layanan HANYA bila sudah lunas sampai bulan berjalan (Cara 1):
            // tak ada tunggakan lewat tempo & tertagih sampai bulan ini. Membayar bulan lalu
            // saja tidak mengaktifkan.
            if ($customer?->service_status === 'isolir') {
                $status = $this->reactivateIfCleared($customer);

                // Tunggakan sudah bersih tapi invoice bulan berjalan belum ada (di-skip generate)
                // → terbitkan otomatis supaya pelanggan punya tagihan bulan ini untuk dibayar → aktif.
                if ($status === 'blocked_current_month') {
                    try {
                        $this->generateCurrentMonthFor($customer);
                        // LANGSUNG cek ulang (jangan tunggu poll 30 dtk): invoice bulan berjalan
                        // kini ada → gerbang (b) lolos → pelanggan langsung aktif & profil paket.
                        $customer->refresh();
                        $this->reactivateIfCleared($customer);
                    } catch (\Throwable $e) {
                        \Illuminate\Support\Facades\Log::warning('[InvoiceService] auto-generate invoice bulan berjalan gagal: ' . $e->getMessage());
                    }
                }
            }
        } else {
            $invoice->update(['status' => 'partial']);
        }

        // Send WA confirmation — jangan sampai gagal kirim WA membatalkan pembayaran.
        // RISK-1 FIX: bila pay() dipanggil DI DALAM transaksi DB (mis. webhook DOKU yang
        // membungkus pay() dalam DB::transaction + lock baris invoice), panggilan HTTP ke
        // gateway WA (timeout s/d 15 dtk) TIDAK boleh berjalan di dalam transaksi — itu
        // menahan lock & koneksi selama HTTP eksternal. Jadi: bila ada transaksi aktif,
        // tunda kirim ke afterCommit (lock sudah lepas); bila tidak, kirim langsung.
        if (setting('whatsapp_enabled') && setting('whatsapp_send_invoice')) {
            $sendConfirmation = function () use ($invoice, $payment) {
                try {
                    app(WhatsappService::class)->sendPaymentConfirmation($invoice, $payment);
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('[InvoiceService] WA payment confirmation failed: ' . $e->getMessage());
                }
            };
            $conn = \Illuminate\Support\Facades\DB::connection($invoice->getConnectionName());
            if ($conn->transactionLevel() > 0) {
                $conn->afterCommit($sendConfirmation);
            } else {
                $sendConfirmation();
            }
        }

        // Push/in-app notification jika lunas
        if ($invoice->status === 'paid') {
            try {
                $url = route('pelanggan.invoices');
                app(AppNotificationService::class)->notifyCustomerInvoicePaid(
                    $invoice->customer_id,
                    $invoice->invoice_number,
                    $url,
                    $invoice->id
                );
            } catch (\Throwable) {}
        }

        return $payment;
        } finally {
            optional($gwLock)->release();
        }
    }

    /**
     * Batalkan SELURUH pembayaran sebuah invoice (kebalikan dari pay()):
     *  - hapus semua record Payment invoice ini,
     *  - kembalikan poin loyalti yang sempat diberikan saat invoice lunas,
     *  - reset status invoice ke unpaid/overdue (paid_amount 0, paid_at & payment_method dikosongkan),
     *  - isolir ULANG pelanggan bila kini punya tunggakan yang melewati toleransi.
     *
     * Dipakai untuk koreksi pembayaran keliru/dana batal pada invoice ISP (bulanan & manual).
     * Mengembalikan info hasil untuk pesan (poin yang dikembalikan & apakah pelanggan diisolir lagi).
     */
    public function cancelPayment(Invoice $invoice, string $reason = ''): array
    {
        $customer = $invoice->customer;
        $admin    = auth()->user()?->name ?? 'admin';

        return \Illuminate\Support\Facades\DB::transaction(function () use ($invoice, $customer, $reason, $admin) {
            // 1. Kembalikan poin loyalti yang diberikan dari invoice ini (saat lunas).
            $pointsReversed = (int) \App\Models\CustomerPoint::where('invoice_id', $invoice->id)
                ->where('source', 'payment')->sum('points');
            if ($customer && $pointsReversed > 0) {
                $dec = min($pointsReversed, (int) $customer->total_points); // jangan sampai minus
                if ($dec > 0) $customer->decrement('total_points', $dec);
            }
            \App\Models\CustomerPoint::where('invoice_id', $invoice->id)
                ->where('source', 'payment')->delete();
            try { $pointsReversed += \App\Support\Features\Loyalty\Loyalty::onPaymentCancelled($invoice); } catch (\Throwable) {} // POIN LOYALITAS

            // 2. Hapus semua pembayaran invoice.
            $invoice->payments()->delete();

            // 3. Reset invoice ke belum dibayar (overdue jika sudah lewat jatuh tempo).
            $isOverdue = ($invoice->due_at && $invoice->due_at->isPast())
                      || (!$invoice->due_at && $invoice->due_date
                          && \Carbon\Carbon::parse($invoice->due_date)->endOfDay()->isPast());
            $note = 'Pembayaran dibatalkan' . ($reason !== '' ? ' — ' . $reason : '')
                  . ' (oleh ' . $admin . ', ' . now()->format('d/m/Y H:i') . ')';
            $invoice->update([
                'paid_amount'    => 0,
                'status'         => $isOverdue ? 'overdue' : 'unpaid',
                'paid_at'        => null,
                'payment_method' => null,
                'notes'          => $invoice->notes ? $invoice->notes . "\n" . $note : $note,
            ]);

            // 4. Isolir ulang bila pelanggan kini punya tunggakan yang melewati toleransi
            //    (kondisi sama dgn auto-isolir markOverdue supaya konsisten).
            $reisolir = false;
            if ($customer
                && in_array($customer->status, ['active', 'off_sementara'])
                && $customer->service_status !== 'isolir'
                && $this->customerHasSuspendableArrears($customer)
                && !\App\Support\Features\Prepaid\Prepaid::shieldsFromArrears($customer)) { // PAKET PRABAYAR
                $this->isolirCustomer($customer);
                $reisolir = true;
            }

            return ['points_reversed' => $pointsReversed, 'reisolir' => $reisolir];
        });
    }

    /**
     * Apakah pelanggan punya tagihan menunggak yang sudah melewati toleransi isolir
     * (due_date + auto_suspend_days)? Kondisi disamakan dengan gate auto-isolir markOverdue.
     */
    private function customerHasSuspendableArrears(Customer $customer): bool
    {
        $autoSuspendDays = (int) setting('auto_suspend_days', 3);
        return Invoice::where('customer_id', $customer->id)
            ->whereIn('status', ['unpaid', 'overdue'])
            ->where(fn($q) => $q->whereNull('pending_due_date')->orWhere('pending_due_date', '<', today()))
            ->whereDate('due_date', '<=', today()->subDays($autoSuspendDays))
            ->exists();
    }

    /** Set pelanggan ke isolir + terapkan ke MikroTik (PPPoE profile ISOLIR / Static address-list ISOLIR). */
    private function isolirCustomer(Customer $customer): void
    {
        $customer->loadMissing(['package', 'mikrotikDevice']);
        $customer->update(['service_status' => 'isolir']);

        try {
            $mikrotik = new MikrotikService();
            $device   = $customer->mikrotikDevice;
            $cIsStatic = $customer->connection_type === 'static'
                      || (empty($customer->pppoe_username) && !empty($customer->ip_address));
            // MikroTik use_radius → PPPoE ditangani RADIUS, JANGAN push ke MikroTik ini
            // (static tetap lewat MikroTik via address-list).
            $pushMikrotik = $device && ($cIsStatic || !$device->use_radius);
            if ($pushMikrotik && $mikrotik->connect($device)) {
                if ($cIsStatic && $customer->ip_address) {
                    $mikrotik->applyStaticAddressList($customer->ip_address, false, $customer->name);
                } elseif ($customer->pppoe_username) {
                    $mikrotik->setUserProfile($customer->pppoe_username, 'ISOLIR');
                }
                $mikrotik->disconnect();
            }
        } catch (\Throwable) {}

        // Skema isolir RADIUS (ADMIN only; reseller pakai MikroTik). Pindah group ke
        // ISOLIR + putus sesi — jalan walau device tak terjangkau / NAS RADIUS-only.
        app(\App\Services\RadiusService::class)->isolir($customer);
    }

    public function bulkGenerate(string $yearMonth, ?string $invoiceDate = null, ?int $resellerId = null, bool $adminOnly = false, bool $sendWa = true, ?array $zoneIds = null, ?int $regionalId = null, ?int $customerId = null): int
    {
        // Naikkan limit untuk proses besar
        set_time_limit(0);
        ini_set('memory_limit', '512M');

        $year        = substr($yearMonth, 0, 4);
        $month       = substr($yearMonth, 5, 2);
        $periodStart = "$year-$month-01";
        $periodEnd   = date('Y-m-t', strtotime($periodStart));
        $defaultDueDays  = (int) setting('invoice_due_days', 5);
        $defaultDueDate  = date('Y-m-d', strtotime('+' . ($defaultDueDays - 1) . ' days', strtotime($periodStart)));
        $invoiceDateVal = $invoiceDate ?? now()->toDateString();
        $taxPercent      = (float) setting('tax_percent', \App\Support\ResellerRevenue::PPN_PERCENT);
        $useAdminFeeDefault = (bool)(int) setting('default_use_admin_fee', '1');
        $adminFee    = $useAdminFeeDefault ? (float) setting('admin_fee', 5000) : 0;
        $createdBy   = auth()->id();
        // Prefix ber-kode perusahaan: ISP (INV-PDW/INV-PGT) & RESELLER (…-RES) DIPISAH
        // supaya nomor reseller tak mungkin bentrok dengan ISP walau seri sekuensial per-DB.
        $prefixIsp = \App\Models\Invoice::companyPrefix(false);
        $prefixRes = \App\Models\Invoice::companyPrefix(true);

        // Nomor invoice pakai bulan invoice_date (bisa bulan depan)
        $dateStr = \Carbon\Carbon::parse($invoiceDateVal)->format('Ym');

        // 1 query: customer_id yang sudah punya invoice aktif yang periodenya bertampalan
        $existingIds = \Illuminate\Support\Facades\DB::table('invoices')
            ->whereNotIn('status', ['cancelled'])
            ->where('period_start', '<=', $periodEnd)
            ->where('period_end', '>=', $periodStart)
            ->pluck('customer_id')
            ->flip()
            ->all();

        // 1 query: customer_id yang masih punya tagihan JATUH TEMPO (belum lunas &
        // due_date sudah lewat). Pelanggan ini di-skip — invoice periode berikutnya
        // tidak digenerate sampai tunggakannya dibereskan.
        $today = now()->toDateString();
        $overdueIds = \Illuminate\Support\Facades\DB::table('invoices')
            ->whereNotIn('status', ['paid', 'verified', 'cancelled'])
            ->whereDate('due_date', '<', $today)
            ->pluck('customer_id')
            ->flip()
            ->all();
        $this->skippedOverdueCount = 0;

        // Sequence terakhir per prefix+bulan (ISP & reseller terpisah).
        // Catatan: pattern ISP "INV-PDW-Ym-%" tidak match "INV-PDW-RES-Ym-%" (segmen berbeda posisi).
        $seqFor = function (string $pfx) use ($dateStr) {
            $last = \Illuminate\Support\Facades\DB::table('invoices')
                ->where('invoice_number', 'like', "{$pfx}-{$dateStr}-%")
                ->orderByDesc('invoice_number')
                ->value('invoice_number');
            return $last ? (int) substr($last, strrpos($last, '-') + 1) : 0;
        };
        $seqIsp = $seqFor($prefixIsp);
        $seqRes = $seqFor($prefixRes);

        $count      = 0;
        $newIds     = [];

        // Pre-load harga reseller per (reseller_id, package_id)
        $resellerPrices = \Illuminate\Support\Facades\DB::table('reseller_packages')
            ->whereNotNull('price')
            ->get()->keyBy(fn($r) => $r->reseller_id . '-' . $r->package_id);

        // Pre-load semua addon (untuk kalkulasi subtotal + item rows bulk)
        $allAddons = \App\Models\Addon::orderBy('sort_order')->orderBy('name')->get()->keyBy('id');

        // Chunk 500 customer per iterasi, paket di-eager load.
        // KETAT: HANYA pelanggan dengan status='active'. Inactive/off_sementara/suspended
        // di-skip dari bulk invoice generate (tidak ditagih).
        $custQuery = Customer::where('status', 'active')->with('package');
        // PAKET PRABAYAR: pelanggan prabayar membayar masa aktif dari saldo → tidak ditagih bulanan (hanya bila fitur aktif).
        if (\App\Support\Features\Prepaid\Prepaid::excludeFromMonthlyInvoices()) {
            $custQuery->where(fn ($q) => $q->whereNull('billing_type')->orWhere('billing_type', '!=', 'prepaid'));
        }
        if ($customerId !== null) {
            // Scope SATU pelanggan (auto-generate bulan berjalan saat bayar tunggakan) —
            // abaikan filter scope lain; harga reseller & prefix RES tetap ditangani per-pelanggan.
            $custQuery->where('id', $customerId);
        } else {
            if ($resellerId !== null) {
                $custQuery->where('reseller_id', $resellerId);
            } elseif ($adminOnly) {
                $custQuery->whereNull('reseller_id');
            }
            // Filter wilayah opsional: zona tertentu &/atau per regional.
            if (!empty($zoneIds)) {
                $custQuery->whereIn('zone_id', $zoneIds);
            }
            if ($regionalId !== null) {
                $custQuery->where('regional_id', $regionalId);
            }
        }

        // Log scope agar bisa di-audit
        $currentConn   = \DB::getDefaultConnection();
        $areaLabel     = !empty($zoneIds) ? (' zones=' . implode(',', $zoneIds)) : '';
        $areaLabel    .= $regionalId !== null ? " regional={$regionalId}" : '';
        $scopeLabel    = ($resellerId !== null ? "reseller_id={$resellerId}" : ($adminOnly ? 'admin (ISP only)' : 'all')) . $areaLabel;
        $eligibleCount = (clone $custQuery)->count();
        \Illuminate\Support\Facades\Log::info("InvoiceService::bulkGenerate [{$currentConn}]: scope={$scopeLabel}, status=active match={$eligibleCount} pelanggan untuk periode {$yearMonth}.");

        $skippedOverdue = 0;
        $skippedNewJoin = 0;
        $custQuery->chunkById(500, function ($customers) use (
                &$count, &$seqIsp, &$seqRes, &$newIds, &$skippedOverdue, &$skippedNewJoin,
                $existingIds, $overdueIds, $periodStart, $periodEnd, $defaultDueDate, $defaultDueDays,
                $invoiceDateVal, $taxPercent, $adminFee, $createdBy,
                $prefixIsp, $prefixRes, $dateStr, $resellerPrices, $allAddons, $yearMonth
            ) {
                $nowStr      = now()->toDateTimeString();
                $invoiceRows = [];
                $numbers     = [];
                $invoiceMeta = []; // invoice_number → [package_price, addon_ids]

                foreach ($customers as $customer) {
                    if (isset($existingIds[$customer->id])) continue;
                    // Skip pelanggan RESELLER yang BARU bergabung di bulan yang di-generate
                    // (join_date pada bulan tsb) → invoice bulanan pertama tidak dibuat.
                    if ($customer->reseller_id && $customer->join_date
                        && $customer->join_date->format('Y-m') === $yearMonth) {
                        $skippedNewJoin++; continue;
                    }
                    // Skip pelanggan yang masih punya tagihan jatuh tempo (nunggak)
                    if (isset($overdueIds[$customer->id])) { $skippedOverdue++; continue; }
                    if (!$customer->package) continue;

                    // Cek apakah ada harga reseller khusus
                    $packagePrice = (float) $customer->package->price;
                    if ($customer->reseller_id) {
                        $key = $customer->reseller_id . '-' . $customer->package_id;
                        if (isset($resellerPrices[$key])) {
                            $packagePrice = (float) $resellerPrices[$key]->price;
                        }
                    }

                    // SKIP paket GRATIS (harga 0): tidak perlu invoice bulanan.
                    // Kalau ada addon berbayar tetap perlu tagihan, jadi cek setelah addon dihitung.
                    if ($packagePrice <= 0) {
                        $addonsTotalCheck = collect($customer->addon_ids ?? [])
                            ->sum(fn($id) => (float) ($allAddons[$id]->price ?? 0));
                        if ($addonsTotalCheck <= 0) continue; // gratis murni → skip
                    }

                    // Hitung addon total pelanggan
                    $addonIds    = $customer->addon_ids ?? [];
                    $addonsTotal = collect($addonIds)->sum(fn($id) => (float) ($allAddons[$id]->price ?? 0));
                    $subtotal    = $packagePrice + $addonsTotal;

                    // PPN per-pelanggan INKLUSIF: harga paket sudah termasuk PPN.
                    // tax_amount=0; PPN diturunkan saat tampil. Total TIDAK naik karena PPN.
                    $custTax      = $customer->tax_enabled ? $taxPercent : 0;
                    $taxAmt       = 0;

                    // Auto-apply diskon pelanggan (kalau aktif & match periode bulan)
                    $disc      = $customer->resolveDiscount(\Carbon\Carbon::parse($periodStart), $subtotal);
                    $discAmt   = $disc['amount'];
                    $discNote  = $disc['note'];

                    $total        = $subtotal + $adminFee - $discAmt;

                    // Due date per-pelanggan: invoice_due_days override → default global.
                    $custDueDays  = (int) ($customer->invoice_due_days ?? 0);
                    $custDueDate  = $custDueDays > 0
                        ? date('Y-m-d', strtotime('+' . ($custDueDays - 1) . ' days', strtotime($periodStart)))
                        : $defaultDueDate;

                    // Nomor: reseller pakai prefix …-RES dgn seri sendiri, ISP pakai seri sendiri.
                    if ($customer->reseller_id) {
                        $seqRes++;
                        $num = $prefixRes . '-' . $dateStr . '-' . str_pad($seqRes, 5, '0', STR_PAD_LEFT);
                    } else {
                        $seqIsp++;
                        $num = $prefixIsp . '-' . $dateStr . '-' . str_pad($seqIsp, 5, '0', STR_PAD_LEFT);
                    }
                    $numbers[] = $num;
                    $invoiceMeta[$num] = ['package_price' => $packagePrice, 'addon_ids' => $addonIds];

                    $invoiceRows[] = [
                        'invoice_number'  => $num,
                        'customer_id'     => $customer->id,
                        'package_id'      => $customer->package_id,
                        'period_start'    => $periodStart,
                        'period_end'      => $periodEnd,
                        'invoice_date'    => $invoiceDateVal,
                        'due_date'        => $custDueDate,
                        'subtotal'        => $subtotal,
                        'tax_percent'     => $custTax,
                        'tax_amount'      => $taxAmt,
                        'discount_amount' => $discAmt,
                        'discount_note'   => $discNote,
                        'admin_fee'       => $adminFee,
                        'total_amount'    => $total,
                        // Auto-lunas bila nominal 0 (mis. diskon 100%): raw insert TIDAK lewat
                        // event model, jadi ditangani di sini (mirror hook Invoice::creating).
                        'paid_amount'     => $total <= 0 ? $total : 0,
                        'status'          => $total <= 0 ? 'paid' : 'unpaid',
                        'paid_at'         => $total <= 0 ? $nowStr : null,
                        'notes'           => '',
                        'created_by'      => $createdBy,
                        'created_at'      => $nowStr,
                        'updated_at'      => $nowStr,
                    ];
                    $count++;
                }

                if (empty($invoiceRows)) return;

                \Illuminate\Support\Facades\DB::transaction(function () use ($invoiceRows, $numbers, $nowStr, &$newIds, $invoiceMeta, $allAddons) {
                    // INSERT IGNORE: skip jika (customer_id, period_start) sudah ada (race condition / double submit)
                    // 21 kolom (tambah discount_note setelah discount_amount)
                    $cols = 21;
                    $placeholders = implode(',', array_fill(0, count($invoiceRows), '(' . implode(',', array_fill(0, $cols, '?')) . ')'));
                    $bindings = [];
                    foreach ($invoiceRows as $row) {
                        $bindings[] = $row['invoice_number'];
                        $bindings[] = $row['customer_id'];
                        $bindings[] = $row['package_id'];
                        $bindings[] = $row['period_start'];
                        $bindings[] = $row['period_end'];
                        $bindings[] = $row['invoice_date'];
                        $bindings[] = $row['due_date'];
                        $bindings[] = $row['subtotal'];
                        $bindings[] = $row['tax_percent'];
                        $bindings[] = $row['tax_amount'];
                        $bindings[] = $row['discount_amount'];
                        $bindings[] = $row['discount_note'];
                        $bindings[] = $row['admin_fee'];
                        $bindings[] = $row['total_amount'];
                        $bindings[] = $row['paid_amount'];
                        $bindings[] = $row['status'];
                        $bindings[] = $row['paid_at'];
                        $bindings[] = $row['notes'];
                        $bindings[] = $row['created_by'];
                        $bindings[] = $row['created_at'];
                        $bindings[] = $row['updated_at'];
                    }
                    \Illuminate\Support\Facades\DB::statement(
                        "INSERT IGNORE INTO invoices
                            (invoice_number,customer_id,package_id,period_start,period_end,invoice_date,due_date,
                             subtotal,tax_percent,tax_amount,discount_amount,discount_note,admin_fee,total_amount,
                             paid_amount,status,paid_at,notes,created_by,created_at,updated_at)
                         VALUES {$placeholders}",
                        $bindings
                    );

                    // Ambil hanya invoice yang baru diinsert (belum punya invoice_items) agar tidak duplikat
                    $insertedInvoiceIds = \Illuminate\Support\Facades\DB::table('invoices')
                        ->whereIn('invoice_number', $numbers)
                        ->pluck('id')
                        ->all();

                    $alreadyHasItems = \Illuminate\Support\Facades\DB::table('invoice_items')
                        ->whereIn('invoice_id', $insertedInvoiceIds)
                        ->pluck('invoice_id')
                        ->flip()
                        ->all();

                    $inserted = \Illuminate\Support\Facades\DB::table('invoices')
                        ->whereIn('id', array_diff($insertedInvoiceIds, array_keys($alreadyHasItems)))
                        ->get(['id', 'invoice_number', 'subtotal', 'package_id', 'period_start']);

                    // Kumpulkan ID untuk notifikasi WA setelah semua insert selesai
                    foreach ($inserted as $inv) {
                        $newIds[] = $inv->id;
                    }

                    if ($inserted->isEmpty()) return;

                    // Ambil nama paket (1 query)
                    $pkgIds   = $inserted->pluck('package_id')->unique()->values()->all();
                    $packages = \Illuminate\Support\Facades\DB::table('packages')
                        ->whereIn('id', $pkgIds)
                        ->pluck('name', 'id');

                    // Bangun item rows (paket + addon per invoice)
                    $itemRows = [];
                    foreach ($inserted as $inv) {
                        $meta       = $invoiceMeta[$inv->invoice_number] ?? [];
                        $pkgPrice   = $meta['package_price'] ?? $inv->subtotal;
                        $addonIds   = $meta['addon_ids'] ?? [];
                        $pkgName    = $packages[$inv->package_id] ?? 'Paket Internet';
                        $period     = \Carbon\Carbon::parse($inv->period_start)->isoFormat('MMMM YYYY');
                        $itemRows[] = [
                            'invoice_id'  => $inv->id,
                            'description' => $pkgName . ' - ' . $period,
                            'quantity'    => 1,
                            'unit_price'  => $pkgPrice,
                            'total_price' => $pkgPrice,
                            'created_at'  => $nowStr,
                            'updated_at'  => $nowStr,
                        ];
                        foreach ($addonIds as $addonId) {
                            if (!isset($allAddons[$addonId])) continue;
                            $addon      = $allAddons[$addonId];
                            $itemRows[] = [
                                'invoice_id'  => $inv->id,
                                'description' => $addon->name,
                                'quantity'    => 1,
                                'unit_price'  => (float) $addon->price,
                                'total_price' => (float) $addon->price,
                                'created_at'  => $nowStr,
                                'updated_at'  => $nowStr,
                            ];
                        }
                    }

                    // Bulk insert items sekaligus
                    \Illuminate\Support\Facades\DB::table('invoice_items')->insert($itemRows);
                });
            });

        // Simpan jumlah pelanggan yang dilewati karena masih nunggak (jatuh tempo)
        $this->skippedOverdueCount = $skippedOverdue;
        // Simpan jumlah pelanggan reseller yang dilewati karena baru bergabung bulan ini.
        $this->skippedNewJoinCount = $skippedNewJoin;

        // Kirim notifikasi WA di latar belakang setelah semua invoice selesai dibuat.
        // Pass connection saat ini agar job tahu DB mana yang harus di-query (multi-company).
        // Jika $sendWa = false (mode "generate saja"), invoice dibuat tanpa kirim WA —
        // wa_notified_at tetap null sehingga bisa di-resend manual kapan saja.
        if ($sendWa && !empty($newIds) && setting('whatsapp_enabled') && setting('whatsapp_send_invoice')) {
            \App\Jobs\SendWaInvoiceNotificationsJob::dispatch($newIds, \DB::getDefaultConnection());
        }

        return $count;
    }

    /**
     * Kirim notifikasi WA untuk daftar invoice ID.
     * Setiap invoice yang berhasil langsung ditandai wa_notified_at
     * sehingga jika proses berhenti di tengah, sisanya bisa dilanjutkan
     * dengan resendPendingWaNotifications().
     */
    public function sendWaForInvoiceIds(array $allIds): int
    {
        $wa        = app(WhatsappService::class);
        $startedAt = now()->toDateTimeString();

        // Tandai invoice lunas agar tidak dicoba ulang
        Invoice::whereIn('id', $allIds)
            ->whereNull('wa_notified_at')
            ->whereIn('status', ['paid', 'verified'])
            ->update(['wa_notified_at' => now()]);

        // Ambil hanya invoice yang belum dikirim WA dan belum lunas
        $ids = Invoice::whereIn('id', $allIds)
            ->whereNull('wa_notified_at')
            ->whereNotIn('status', ['paid', 'verified'])
            ->pluck('id')
            ->all();

        $total   = count($ids);
        $sent    = 0;
        $failed  = 0;
        $noPhone = 0;

        \Illuminate\Support\Facades\Cache::put('wa_bulk_progress', [
            'status'     => 'running',
            'total'      => $total,
            'sent'       => 0,
            'failed'     => 0,
            'no_phone'   => 0,
            'started_at' => $startedAt,
        ], 86400);

        $intervalUs = max(0, (float) setting('wa_send_interval', 2)) * 1_000_000;

        foreach (array_chunk($ids, 50) as $chunk) {
            // Double-check: skip yang sudah dikirim di tengah proses
            $invoices = Invoice::whereIn('id', $chunk)
                ->whereNull('wa_notified_at')
                ->whereNotIn('status', ['paid', 'verified'])
                ->with(['customer.package', 'customer.zone', 'customer.reseller'])
                ->get();

            foreach ($invoices as $invoice) {
                $c = $invoice->customer;
                if (!$c || !$c->whatsapp_number) {
                    $invoice->update(['wa_notified_at' => now()]);
                    $noPhone++;
                } else {
                    try {
                        $ok = $wa->sendInvoiceNotification($invoice, $c->reseller ?? null);
                        if ($ok !== false) {
                            $invoice->update(['wa_notified_at' => now()]);
                            $sent++;
                        } else {
                            $failed++;
                        }
                    } catch (\Throwable) {
                        $failed++;
                    }

                    if ($intervalUs > 0) usleep((int) $intervalUs);
                }

                \Illuminate\Support\Facades\Cache::put('wa_bulk_progress', [
                    'status'     => 'running',
                    'total'      => $total,
                    'sent'       => $sent,
                    'failed'     => $failed,
                    'no_phone'   => $noPhone,
                    'started_at' => $startedAt,
                ], 86400);
            }

            usleep(100_000);
        }

        \Illuminate\Support\Facades\Cache::put('wa_bulk_progress', [
            'status'      => 'done',
            'total'       => $total,
            'sent'        => $sent,
            'failed'      => $failed,
            'no_phone'    => $noPhone,
            'started_at'  => $startedAt,
            'finished_at' => now()->toDateTimeString(),
        ], 86400);

        return $sent;
    }

    /**
     * Resend WA untuk invoice periode tertentu yang belum terkirim (wa_notified_at null).
     * Dipanggil dari controller ketika admin ingin memastikan semua notifikasi terkirim.
     */
    public function resendPendingWaNotifications(string $periodStart): int
    {
        if (!setting('whatsapp_enabled') || !setting('whatsapp_send_invoice')) {
            return 0;
        }

        $ids = Invoice::where('period_start', $periodStart)
            ->whereNull('wa_notified_at')
            ->whereNotIn('status', ['paid', 'verified'])
            ->pluck('id')
            ->all();

        if (empty($ids)) {
            return 0;
        }

        return $this->sendWaForInvoiceIds($ids);
    }

    /**
     * Jalankan callback untuk SETIAP koneksi perusahaan (mysql + mysql_b).
     * Switch default DB per iterasi, restore di akhir.
     * Dipakai oleh scheduler yang jalan tanpa user context (default = mysql),
     * supaya operasi mass-update (mark overdue, isolir, reactivate) juga
     * berlaku ke data Perusahaan B.
     */
    private function forEachCompanyDb(callable $callback): void
    {
        $original = \DB::getDefaultConnection();
        try {
            foreach ([\App\Services\CompanyContext::CONNECTION_A, \App\Services\CompanyContext::CONNECTION_B] as $conn) {
                try {
                    // Skip kalau koneksi tidak terdaftar / tidak reachable
                    if (!config("database.connections.{$conn}")) continue;
                    \DB::connection($conn)->getPdo();

                    \DB::setDefaultConnection($conn);
                    config(['database.default' => $conn]);

                    $callback($conn);
                } catch (\Throwable $e) {
                    \Log::warning("[InvoiceService] skip {$conn}: " . $e->getMessage());
                }
            }
        } finally {
            \DB::setDefaultConnection($original);
            config(['database.default' => $original]);
        }
    }

    public function markOverdue(): void
    {
        // Kunci lintas-proses: markOverdue dipicu dari scheduler + poll api.billing-sync
        // (tiap 30 dtk per tab admin) + CustomerController@index. Tanpa kunci, proses
        // paralel bisa saling balap dengan reaktivasi/pembayaran → pelanggan di-isolir &
        // dinotifikasi lalu keburu di-reaktivasi. Non-blocking: proses lain lewati saja.
        $lock = \Illuminate\Support\Facades\Cache::lock('inv-mark-overdue', 120);
        if (!$lock->get()) return;
        try {
            $this->forEachCompanyDb(function () {
                $this->markOverdueForCurrentDb();
            });
        } finally {
            $lock->release();
        }
    }

    private function markOverdueForCurrentDb(): void
    {
        // Tandai overdue: lewat due_at (presisi jam) atau lewat due_date, status unpaid,
        // tidak ada pending aktif, bukan temporarily_off
        Invoice::where('status', 'unpaid')
            ->where(fn($q) => $q->whereNull('pending_due_date')->orWhere('pending_due_date', '<', today()))
            ->where(function ($q) {
                $q->where(fn($qq) => $qq->whereNotNull('due_at')->where('due_at', '<', now()))
                  ->orWhere(fn($qq) => $qq->whereNull('due_at')->where('due_date', '<', today()));
            })
            ->update(['status' => 'overdue']);

        // Auto-isolir: invoice overdue yang sudah melewati toleransi keterlambatan.
        // Filter toleransi (due_date + auto_suspend_days) & kelayakan pelanggan (aktif/off_sementara
        // & belum isolir) dilakukan DI QUERY, lalu diproses per-chunk — bukan memuat SEMUA invoice
        // overdue ke memori sekaligus. Penting: jumlah invoice overdue bisa puluhan ribu, dan method
        // ini dipanggil tiap 30 detik (scheduler + poll billing-sync) sehingga get() penuh meng-OOM
        // PHP-FPM (memory_limit 128M).
        $autoSuspendDays = (int) setting('auto_suspend_days', 3);

        Invoice::where('status', 'overdue')
            // Fix double-isolir (poin 2): invoice pemasangan baru ditangani KHUSUS di
            // markNewCustomerOverdue(). Tanpa filter ini, invoice is_new_customer overdue
            // memenuhi syarat di KEDUA rutin → isolir + notifikasi suspension dobel.
            ->where('is_new_customer', false)
            ->where(fn($q) => $q->whereNull('pending_due_date')->orWhere('pending_due_date', '<', today()))
            ->whereDate('due_date', '<=', today()->subDays($autoSuspendDays))
            ->whereHas('customer', fn($q) => $q
                ->whereIn('status', ['active', 'off_sementara'])
                ->where('service_status', '!=', 'isolir'))
            ->with(['customer.mikrotikDevice', 'customer.package'])
            ->chunkById(200, function ($overdueInvoices) {
                foreach ($overdueInvoices as $invoice) {
                    $customer = $invoice->customer;
                    if (!$customer || !in_array($customer->status, ['active', 'off_sementara'])) continue;
                    if ($customer->service_status === 'isolir') continue;
                    // PAKET PRABAYAR: masa aktif masih berjalan -> tunggakan invoice lama tidak mengisolir.
                    if (\App\Support\Features\Prepaid\Prepaid::shieldsFromArrears($customer)) continue;

                    // Fix double-send (poin 1): flip service_status secara ATOMIK dgn guard
                    // WHERE. Hanya proses yg benar-benar mengubah baris (affected=1) yang
                    // lanjut enforce + kirim notifikasi. Cegah dua proks konkuren (scheduler
                    // + poll billing-sync + page load) sama-sama meng-isolir & kirim 2× WA.
                    $flipped = Customer::on($customer->getConnectionName())
                        ->where('id', $customer->id)
                        ->where('service_status', '!=', 'isolir')
                        ->update(['service_status' => 'isolir']);
                    if (!$flipped) continue;
                    $customer->service_status = 'isolir';

                    // Skema isolir:
                    // - Static IP: tambahkan ke /ip firewall address-list=ISOLIR (cek dulu — diutamakan)
                    // - PPPoE: ganti profile ke ISOLIR (kick session sekalian)
                    try {
                        $mikrotik = new MikrotikService();
                        $device   = $customer->mikrotikDevice;
                        $cIsStatic = $customer->connection_type === 'static'
                                  || (empty($customer->pppoe_username) && !empty($customer->ip_address));
                        $pushMikrotik = $device && ($cIsStatic || !$device->use_radius);
                        if ($pushMikrotik && $mikrotik->connect($device)) {
                            if ($cIsStatic && $customer->ip_address) {
                                // Static isolir: masuk ISOLIR, keluar dari localnet
                                $mikrotik->applyStaticAddressList($customer->ip_address, false, $customer->name);
                            } elseif ($customer->pppoe_username) {
                                $mikrotik->setUserProfile($customer->pppoe_username, 'ISOLIR');
                            }
                            $mikrotik->disconnect();
                        }
                    } catch (\Throwable) {}

                    // Skema isolir RADIUS (ADMIN only): group ISOLIR + putus sesi.
                    app(\App\Services\RadiusService::class)->isolir($customer);

                    // Kirim notifikasi WA ke pelanggan: layanan ditangguhkan
                    if (setting('whatsapp_enabled')) {
                        try {
                            app(WhatsappService::class)->sendSuspensionNotice($customer, $invoice);
                        } catch (\Throwable $e) {
                            \Log::warning('WA suspension notice gagal: ' . $e->getMessage());
                        }
                    }
                }
            });

        // Enforce OFF SEMENTARA ke MikroTik pada interval yang sama dengan isolir (PPPoE & static).
        $this->enforceTempOffForCurrentDb();

        // Auto-pulihkan: pelanggan isolir yang sudah tidak punya tagihan overdue aktif
        // (panggil versi current-db karena kita sudah dalam loop forEachCompanyDb)
        $this->reactivateClearedForCurrentDb();
    }

    public function reactivateCleared(): void
    {
        // Kunci lintas-proses (sejajar markOverdue) — cegah balapan reaktivasi paralel.
        $lock = \Illuminate\Support\Facades\Cache::lock('inv-reactivate-cleared', 120);
        if (!$lock->get()) return;
        try {
            $this->forEachCompanyDb(function () {
                $this->reactivateClearedForCurrentDb();
            });
        } finally {
            $lock->release();
        }
    }

    private function reactivateClearedForCurrentDb(): void
    {
        // Proses per-chunk supaya tidak memuat SEMUA pelanggan isolir (bisa ribuan) ke memori;
        // method ini dipanggil tiap 30 detik dari markOverdue (scheduler + poll billing-sync).
        Customer::where('service_status', 'isolir')
            ->with(['package', 'mikrotikDevice'])
            ->chunkById(200, function ($isolatedCustomers) {
                foreach ($isolatedCustomers as $customer) {
                    // Cara 1: pulihkan hanya bila (a) tak ada tunggakan lewat tempo & (b) tertagih
                    // sampai bulan berjalan. Batch TIDAK auto-generate (gerbang reaktivasi saja;
                    // penerbitan invoice bulan berjalan hanya on-demand di pay()).
                    $this->reactivateIfCleared($customer);
                }
            });
    }

    /**
     * Cara 1 — gerbang reaktivasi pelanggan isolir. Pulihkan layanan HANYA bila:
     *   (a) tidak ada tagihan belum lunas yang sudah lewat tempo (samakan dgn markOverdue), DAN
     *   (b) sudah tertagih sampai bulan berjalan: MAX(period_end) invoice bulanan ≥ awal bulan ini.
     * Membayar bulan lalu saja (period_end < bulan berjalan) tidak mengaktifkan.
     *
     * Return: 'reactivated' | 'blocked_overdue' | 'blocked_current_month' | 'not_isolated'.
     * Dipakai bersama oleh pay() dan batch reactivateClearedForCurrentDb() agar konsisten (anti flip-flop).
     */
    public function reactivateIfCleared(Customer $customer): string
    {
        if ($customer->service_status !== 'isolir') {
            return 'not_isolated';
        }

        // Pelanggan yang memang di-OFF-kan (off sementara / off permanen) JANGAN diaktifkan
        // otomatis oleh alur pembayaran/batch — mereka isolir karena keputusan admin, bukan tagihan.
        if (in_array($customer->status, ['off_sementara', 'inactive', 'suspended', 'temporarily_off'], true)) {
            return 'blocked_off';
        }

        // PAKET PRABAYAR: pelanggan prabayar tanpa masa aktif tetap isolir — dibuka hanya oleh pembelian
        // masa aktif (Prepaid::purchase). Fitur mati → tidak berpengaruh.
        if (\App\Support\Features\Prepaid\Prepaid::blocksReactivation($customer)) {
            return 'blocked_prepaid';
        }

        // (a) Masih ada tagihan belum lunas yang lewat tempo? (kondisi identik dgn markOverdue,
        // due_at presisi jam ATAU due_date; abaikan yang sedang pending aktif).
        $hasOverdue = Invoice::where('customer_id', $customer->id)
            ->whereIn('status', ['unpaid', 'overdue'])
            ->where(function ($q) {
                $q->where(fn($qq) => $qq->whereNotNull('due_at')->where('due_at', '<', now()))
                  ->orWhere(fn($qq) => $qq->whereNull('due_at')->where('due_date', '<', today()));
            })
            ->where(fn($q) => $q->whereNull('pending_due_date')->orWhere('pending_due_date', '<', today()))
            ->exists();

        if ($hasOverdue) {
            return 'blocked_overdue';
        }

        // (b) Sudah tertagih sampai bulan berjalan? MAX(period_end) invoice bulanan (non-cancelled)
        // harus ≥ awal bulan ini. Pelanggan tanpa invoice bulanan sama sekali (mis. paket gratis)
        // → lewati (b) agar tidak terkunci selamanya (andalkan syarat (a)).
        $latestPeriodEnd = Invoice::where('customer_id', $customer->id)
            ->where('status', '!=', 'cancelled')
            ->whereNotNull('period_end')
            ->max('period_end');

        if ($latestPeriodEnd !== null
            && \Carbon\Carbon::parse($latestPeriodEnd)->lt(now()->startOfMonth())) {
            return 'blocked_current_month';
        }

        // (a)+(b) lolos → pulihkan layanan.
        $customer->loadMissing(['package', 'mikrotikDevice']);
        $customer->update(['service_status' => 'aktif']);
        $this->applyMikrotikUnisolate($customer);

        return 'reactivated';
    }

    /**
     * Lepas isolir di MikroTik: Static → keluar ISOLIR masuk localnet; PPPoE → profile paket.
     * Silent-fail bila device tak terjangkau.
     */
    private function applyMikrotikUnisolate(Customer $customer): void
    {
        try {
            $mikrotik = new MikrotikService();
            $device   = $customer->mikrotikDevice;
            $cIsStatic = $customer->connection_type === 'static'
                      || (empty($customer->pppoe_username) && !empty($customer->ip_address));
            $pushMikrotik = $device && ($cIsStatic || !$device->use_radius);
            if ($pushMikrotik && $mikrotik->connect($device)) {
                if ($cIsStatic && $customer->ip_address) {
                    $mikrotik->applyStaticAddressList($customer->ip_address, true, $customer->name);
                } elseif ($customer->pppoe_username) {
                    $profile = $customer->package?->mikrotik_profile ?? 'default';
                    $mikrotik->setUserProfile($customer->pppoe_username, $profile);
                    // PENTING: ganti profil secret TIDAK mengubah sesi yang sedang aktif
                    // (tetap pakai queue ISOLIR). Kick agar CPE redial & dapat profil paket.
                    try { $mikrotik->kickActiveSession($customer->pppoe_username); } catch (\Throwable) {}
                }
                $mikrotik->disconnect();
            }
        } catch (\Throwable) {}

        // Buka isolir di RADIUS (ADMIN only): kembalikan ke group PAKET yang benar
        // (ber-reply rate-limit/pool) + putus sesi. Reseller dilewati (pakai MikroTik).
        app(\App\Services\RadiusService::class)->openIsolir($customer);
    }

    /**
     * Terapkan ISOLIR ke MikroTik (PPPoE profile ISOLIR / static masuk address-list ISOLIR).
     * Mirror kebalikan applyMikrotikUnisolate; dipakai enforce off sementara. Silent-fail.
     */
    private function applyMikrotikIsolate(Customer $customer): void
    {
        try {
            $mikrotik = new MikrotikService();
            $device   = $customer->mikrotikDevice;
            $cIsStatic = $customer->connection_type === 'static'
                      || (empty($customer->pppoe_username) && !empty($customer->ip_address));
            $pushMikrotik = $device && ($cIsStatic || !$device->use_radius);
            if ($pushMikrotik && $mikrotik->connect($device)) {
                if ($cIsStatic && $customer->ip_address) {
                    $mikrotik->applyStaticAddressList($customer->ip_address, false, $customer->name);
                } elseif ($customer->pppoe_username) {
                    $mikrotik->setUserProfile($customer->pppoe_username, 'ISOLIR');
                }
                $mikrotik->disconnect();
            }
        } catch (\Throwable) {}

        // Skema isolir RADIUS (ADMIN only): group ISOLIR + putus sesi (enforce off sementara).
        app(\App\Services\RadiusService::class)->isolir($customer);
    }

    /**
     * Enforce OFF SEMENTARA ke MikroTik pada interval yang sama dengan isolir (dipanggil dari
     * markOverdue → poll ~30 detik). Pelanggan status='off_sementara' yang jadwalnya sudah tiba
     * (temp_off_scheduled_at null atau <= hari ini) tapi belum ter-ISOLIR di MikroTik
     * (service_status != 'isolir') → set service_status='isolir' + push ISOLIR (PPPoE & static).
     * Marker service_status='isolir' mencegah push berulang tiap siklus (tak membanjiri MikroTik).
     */
    private function enforceTempOffForCurrentDb(): void
    {
        Customer::where('status', 'off_sementara')
            ->where('service_status', '!=', 'isolir')
            ->where(fn($q) => $q->whereNull('temp_off_scheduled_at')->orWhereDate('temp_off_scheduled_at', '<=', today()))
            ->with(['mikrotikDevice'])
            ->chunkById(200, function ($customers) {
                foreach ($customers as $customer) {
                    $customer->update(['service_status' => 'isolir', 'temp_off_scheduled_at' => null]);
                    $this->applyMikrotikIsolate($customer);
                }
            });
    }

    /**
     * Terbitkan invoice bulan BERJALAN untuk SATU pelanggan (dipakai saat tunggakan sudah lunas
     * tapi bulan berjalan belum tertagih — akibat skip-generate). Reuse bulkGenerate agar harga
     * reseller/addon/pajak/diskon/nomor/due-date konsisten; existingIds mencegah duplikat.
     */
    public function generateCurrentMonthFor(Customer $customer, bool $sendWa = true): int
    {
        return $this->bulkGenerate(now()->format('Y-m'), null, null, false, $sendWa, null, null, $customer->id);
    }

    /**
     * Khusus invoice pemasangan baru: cek due_at (jam), isolir jika terlewat.
     * Berjalan setiap 30 detik tanpa batasan hari-dalam-bulan.
     */
    public function markNewCustomerOverdue(): void
    {
        // Kunci lintas-proses (lihat markOverdue) — cegah balapan isolir↔reaktivasi.
        $lock = \Illuminate\Support\Facades\Cache::lock('inv-mark-new-customer-overdue', 120);
        if (!$lock->get()) return;
        try {
            $this->forEachCompanyDb(function () {
                $this->markNewCustomerOverdueForCurrentDb();
            });
        } finally {
            $lock->release();
        }
    }

    private function markNewCustomerOverdueForCurrentDb(): void
    {
        // 1. Tandai overdue: invoice pemasangan baru yang melewati due_at
        Invoice::where('is_new_customer', true)
            ->where('status', 'unpaid')
            ->whereNotNull('due_at')
            ->where('due_at', '<', now())
            ->update(['status' => 'overdue']);

        // 2. Auto-isolir: semua invoice pemasangan baru yang sudah overdue.
        // Filter kelayakan pelanggan di query + proses per-chunk supaya hemat memori.
        Invoice::where('is_new_customer', true)
            ->where('status', 'overdue')
            ->whereHas('customer', fn($q) => $q
                ->whereIn('status', ['active', 'off_sementara'])
                ->where('service_status', '!=', 'isolir'))
            ->with(['customer.mikrotikDevice', 'customer.package'])
            ->chunkById(200, function ($overdueInvoices) {
                foreach ($overdueInvoices as $invoice) {
                    $customer = $invoice->customer;
                    if (!$customer || !in_array($customer->status, ['active', 'off_sementara'])) continue;
                    if ($customer->service_status === 'isolir') continue;
                    // PAKET PRABAYAR: masa aktif masih berjalan -> tunggakan invoice lama tidak mengisolir.
                    if (\App\Support\Features\Prepaid\Prepaid::shieldsFromArrears($customer)) continue;

                    // Fix double-send (poin 1): flip atomik + guard, hanya proses pemenang
                    // (affected=1) yang enforce + kirim notifikasi.
                    $flipped = Customer::on($customer->getConnectionName())
                        ->where('id', $customer->id)
                        ->where('service_status', '!=', 'isolir')
                        ->update(['service_status' => 'isolir']);
                    if (!$flipped) continue;
                    $customer->service_status = 'isolir';

                    try {
                        $mikrotik = new MikrotikService();
                        $device   = $customer->mikrotikDevice;
                        $cIsStatic = $customer->connection_type === 'static'
                                  || (empty($customer->pppoe_username) && !empty($customer->ip_address));
                        $pushMikrotik = $device && ($cIsStatic || !$device->use_radius);
                        if ($pushMikrotik && $mikrotik->connect($device)) {
                            if ($cIsStatic && $customer->ip_address) {
                                // Static isolir: masuk ISOLIR, keluar dari localnet
                                $mikrotik->applyStaticAddressList($customer->ip_address, false, $customer->name);
                            } elseif ($customer->pppoe_username) {
                                $mikrotik->setUserProfile($customer->pppoe_username, 'ISOLIR');
                            }
                            $mikrotik->disconnect();
                        }
                    } catch (\Throwable) {}

                    // Skema isolir RADIUS (ADMIN only): group ISOLIR + putus sesi.
                    app(\App\Services\RadiusService::class)->isolir($customer);

                    if (setting('whatsapp_enabled')) {
                        try {
                            app(WhatsappService::class)->sendSuspensionNotice($customer, $invoice);
                        } catch (\Throwable $e) {
                            \Log::warning('[PSB] WA suspension notice gagal: ' . $e->getMessage());
                        }
                    }
                }
            });
    }
}
