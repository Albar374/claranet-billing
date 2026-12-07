<?php

namespace App\Http\Controllers;

use App\Models\Addon;
use App\Models\BankAccount;
use App\Models\Customer;
use App\Models\InventoryItem;
use App\Models\InventoryTransaction;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Services\DokuService;
use App\Services\WhatsappService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ManualInvoiceController extends Controller
{
    /** Export Excel Invoice Manual sesuai filter aktif (search/status/type/bulan/tahun). */
    public function export(Request $request)
    {
        @ini_set('memory_limit', '512M');
        @set_time_limit(300);

        $month = $request->has('month') ? ($request->month ?: null) : now()->month;
        $year  = $request->has('year')  ? ($request->year  ?: null) : now()->year;

        $q = Invoice::with('customer')->where('is_manual', true)->latest();
        \App\Support\Features\Branch\BranchAccess::applyViaCustomer($q); // MULTI CABANG

        if ($search = $request->search) {
            $q->where(function ($q) use ($search) {
                $q->where('invoice_number', 'like', "%{$search}%")
                  ->orWhereHas('customer', fn($c) => $c->where('name', 'like', "%{$search}%")
                      ->orWhere('customer_id', 'like', "%{$search}%"));
            });
        }
        if ($status = $request->status) $q->where('status', $status);
        if ($type = $request->type)     $q->where('manual_type', $type);
        if ($month) $q->whereMonth('invoice_date', $month);
        if ($year)  $q->whereYear('invoice_date', $year);

        $total = (clone $q)->count();
        if ($month && $year)  $periodLabel = \Carbon\Carbon::create($year, $month, 1)->locale('id')->isoFormat('MMMM YYYY');
        elseif ($year)        $periodLabel = 'Tahun ' . $year;
        elseif ($month)       $periodLabel = \Carbon\Carbon::create(now()->year, $month, 1)->locale('id')->isoFormat('MMMM');
        else                  $periodLabel = 'Semua Periode';

        $fileName = 'invoice-manual-' . str_replace([' ', '/'], '-', strtolower($periodLabel)) . '.xlsx';
        return \Maatwebsite\Excel\Facades\Excel::download(
            new \App\Exports\ManualInvoiceExport($q, $periodLabel, $total),
            $fileName
        );
    }

    public function index(Request $request)
    {
        // Ada param di URL (termasuk kosong = "Semua") → pakai; kunjungan pertama → bulan ini.
        // Invoice manual tidak punya period_start (null), jadi filter pakai invoice_date.
        $month = $request->has('month') ? ($request->month ?: null) : now()->month;
        $year  = $request->has('year')  ? ($request->year  ?: null) : now()->year;

        $q = Invoice::with(['customer', 'items', 'payments'])
            ->where('is_manual', true)
            ->latest();
        \App\Support\Features\Branch\BranchAccess::applyViaCustomer($q); // MULTI CABANG

        if ($search = $request->search) {
            $q->where(function ($q) use ($search) {
                $q->where('invoice_number', 'like', "%{$search}%")
                  ->orWhereHas('customer', fn($c) => $c->where('name', 'like', "%{$search}%")
                      ->orWhere('customer_id', 'like', "%{$search}%"));
            });
        }
        if ($status = $request->status) {
            $q->where('status', $status);
        }
        if ($type = $request->type) {
            $q->where('manual_type', $type);
        }
        if ($month) $q->whereMonth('invoice_date', $month);
        if ($year)  $q->whereYear('invoice_date', $year);

        // Stats ikut filter bulan/tahun agar cocok dengan daftar yang ditampilkan.
        $base = Invoice::where('is_manual', true);
        \App\Support\Features\Branch\BranchAccess::applyViaCustomer($base); // MULTI CABANG
        if ($month) $base->whereMonth('invoice_date', $month);
        if ($year)  $base->whereYear('invoice_date', $year);
        $stats = [
            'total'                => (clone $base)->count(),
            'total_amount'         => (clone $base)->sum('total_amount'),
            'paid'                 => (clone $base)->where('status', 'paid')->count(),
            'paid_amount'          => (clone $base)->where('status', 'paid')->sum('total_amount'),
            'unpaid'               => (clone $base)->whereIn('status', ['unpaid', 'overdue'])->count(),
            'unpaid_amount'        => (clone $base)->whereIn('status', ['unpaid', 'overdue'])->sum('total_amount'),
            'psb_count'            => (clone $base)->where('manual_type', 'pemasangan_baru')->count(),
            'psb_amount'           => (clone $base)->where('manual_type', 'pemasangan_baru')->sum('total_amount'),
            // Pelanggan unik — satu pelanggan bisa punya >1 invoice pemasangan.
            'psb_customers'        => (clone $base)->where('manual_type', 'pemasangan_baru')->whereNotNull('customer_id')->distinct()->count('customer_id'),
            'reaktivasi_count'     => (clone $base)->where('manual_type', 'aktivasi_ulang')->count(),
            'reaktivasi_amount'    => (clone $base)->where('manual_type', 'aktivasi_ulang')->sum('total_amount'),
            'lainnya_count'        => (clone $base)->where('manual_type', 'lainnya')->count(),
            'lainnya_amount'       => (clone $base)->where('manual_type', 'lainnya')->sum('total_amount'),
        ];

        $perPage  = in_array((int) $request->per_page, [10, 25, 50, 100]) ? (int) $request->per_page : 25;
        $invoices = $q->paginate($perPage)->appends(array_merge(
            $request->only(['search', 'status', 'type', 'per_page', 'c']),
            ['month' => $month ?? '', 'year' => $year ?? '']
        ));

        return view('invoices.manual-index', compact('invoices', 'stats', 'month', 'year'));
    }

    public function create(Request $request)
    {
        $preselected = $request->customer_id
            ? Customer::with('package', 'zone')->find($request->customer_id)
            : null;

        $addons = Addon::active()->orderBy('sort_order')->orderBy('name')->get();

        $inventoryItems = InventoryItem::with('category')
            ->active()
            ->orderBy('name')
            ->get(['id', 'inventory_category_id', 'code', 'name', 'unit', 'sell_price', 'stock_current'])
            ->map(fn($i) => [
                'id'    => $i->id,
                'code'  => $i->code,
                'name'  => $i->name,
                'unit'  => $i->unit,
                'price' => (float) $i->sell_price,
                'stock' => $i->stock_current,
                'cat'   => $i->category?->name ?? '',
            ])->values();

        return view('invoices.manual-create', compact('preselected', 'addons', 'inventoryItems'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'customer_id'         => 'required|exists:customers,id',
            'invoice_date'        => 'required|date',
            'due_date'            => 'required|date',
            'manual_type'         => 'required|in:pemasangan_baru,aktivasi_ulang,lainnya',
            'notes'               => 'nullable|string|max:1000',
            'send_wa'             => 'nullable|boolean',
            'tax_enabled'         => 'nullable|boolean',
            'admin_fee_enabled'   => 'nullable|boolean',
            'items'                        => 'required|array|min:1',
            'items.*.description'          => 'required|string|max:255',
            'items.*.quantity'             => 'required|numeric|min:0.01',
            'items.*.unit_price'           => 'required|numeric|min:0',
            'items.*.inventory_item_id'    => 'nullable|exists:mysql.inventory_items,id',
        ]);

        $customer        = Customer::with('zone')->findOrFail($data['customer_id']);
        $taxPercent      = !empty($data['tax_enabled']) ? (float) setting('tax_percent', 0) : 0;
        $adminFeeAmount  = !empty($data['admin_fee_enabled']) ? (float) setting('admin_fee', 5000) : 0;

        $subtotal = collect($data['items'])->sum(
            fn($item) => (float) $item['quantity'] * (float) $item['unit_price']
        );
        $taxAmount = round($subtotal * $taxPercent / 100, 2);
        $total     = $subtotal + $taxAmount + $adminFeeAmount;

        $invoice = DB::transaction(function () use ($data, $customer, $subtotal, $taxPercent, $taxAmount, $adminFeeAmount, $total) {
            $invoice = Invoice::create([
                'invoice_number' => Invoice::generateNumber((bool) $customer->reseller_id),
                'public_token'   => bin2hex(random_bytes(16)),
                'customer_id'    => $customer->id,
                'package_id'     => null,
                'period_start'   => null,
                'period_end'     => null,
                'invoice_date'   => $data['invoice_date'],
                'due_date'       => $data['due_date'],
                'subtotal'       => $subtotal,
                'tax_percent'    => $taxPercent,
                'tax_amount'     => $taxAmount,
                'discount_amount'=> 0,
                'admin_fee'      => $adminFeeAmount,
                'total_amount'   => $total,
                'paid_amount'    => 0,
                'status'         => 'unpaid',
                'notes'          => $data['notes'] ?? null,
                'is_manual'      => true,
                'manual_type'    => $data['manual_type'],
                'created_by'     => auth()->id(),
            ]);

            foreach ($data['items'] as $row) {
                $lineTotal       = (float) $row['quantity'] * (float) $row['unit_price'];
                $invItemId       = !empty($row['inventory_item_id']) ? (int) $row['inventory_item_id'] : null;

                InvoiceItem::create([
                    'invoice_id'          => $invoice->id,
                    'inventory_item_id'   => $invItemId,
                    'description'         => $row['description'],
                    'quantity'            => $row['quantity'],
                    'unit_price'          => $row['unit_price'],
                    'total_price'         => $lineTotal,
                ]);

                if ($invItemId) {
                    $invItem = InventoryItem::lockForUpdate()->find($invItemId);
                    if ($invItem) {
                        $qty          = (int) $row['quantity'];
                        $stockBefore  = $invItem->stock_current;
                        $stockAfter   = max(0, $stockBefore - $qty);
                        $invItem->update(['stock_current' => $stockAfter]);

                        InventoryTransaction::create([
                            'reference_number'  => InventoryTransaction::generateRef(),
                            'inventory_item_id' => $invItem->id,
                            'type'              => 'out',
                            'quantity'          => $qty,
                            'stock_before'      => $stockBefore,
                            'stock_after'       => $stockAfter,
                            'unit_price'        => $row['unit_price'],
                            'reason'            => 'Penjualan via Invoice Manual #' . $invoice->invoice_number,
                            'related_type'      => Invoice::class,
                            'related_id'        => $invoice->id,
                            'created_by'        => auth()->id(),
                        ]);
                    }
                }
            }

            return $invoice;
        });

        // Kirim notifikasi WA jika diminta
        if (!empty($data['send_wa'])) {
            try {
                $invoice->load(['customer.zone', 'items']);
                app(WhatsappService::class)->sendManualInvoiceNotification($invoice);
            } catch (\Throwable $e) {
                return redirect()->route('invoices.manual.show', $invoice)
                    ->with('success', "Invoice {$invoice->invoice_number} berhasil dibuat.")
                    ->with('warning', 'Notifikasi WA gagal: ' . $e->getMessage());
            }
        }

        return redirect()->route('invoices.manual.show', $invoice)
            ->with('success', "Invoice manual {$invoice->invoice_number} berhasil dibuat" . (!empty($data['send_wa']) ? ' dan notifikasi WA terkirim.' : '.'));
    }

    public function show(Invoice $invoice)
    {
        abort_if(!$invoice->is_manual, 404);
        $invoice->load(['customer.zone', 'items', 'payments.receivedBy']);
        // Hanya rekening aktif yang terdaftar (konsisten dengan invoice bulanan).
        $bankAccounts = BankAccount::active()->orderBy('bank_type')->get();
        return view('invoices.manual-show', compact('invoice', 'bankAccounts'));
    }

    public function setPendingDue(Request $request, Invoice $invoice)
    {
        abort_if(!$invoice->is_manual, 404);
        $request->validate([
            'pending_due_date' => 'required|date|after:today',
        ]);

        $update = [
            'pending_due_date' => $request->pending_due_date,
            // Undur ke tanggal tertentu → jatuh tempo jadi TANGGAL itu (tanpa jam).
            // Hilangkan due_at agar countdown "24 jam" hilang & jatuh tempo pakai tanggal.
            'due_date'         => $request->pending_due_date,
            'due_at'           => null,
        ];

        // Jika overdue, kembalikan ke unpaid karena jatuh tempo sudah diundur
        if ($invoice->status === 'overdue') {
            $update['status'] = 'unpaid';
        }

        $invoice->update($update);

        return back()->with('success', "Jatuh tempo invoice {$invoice->invoice_number} dipending hingga " . \Carbon\Carbon::parse($request->pending_due_date)->format('d M Y') . '.');
    }

    public function bulkDestroy(Request $request)
    {
        \Log::info('[bulkDestroy manual] start', [
            'user_id'    => auth()->id(),
            'company_id' => auth()->user()->company_id ?? null,
            'c_flag'     => $request->input('c') ?? $request->query('c'),
            'default_db' => \DB::getDefaultConnection(),
            'ids'        => $request->input('ids'),
        ]);

        $ids = $request->validate(['ids' => 'required|array|min:1', 'ids.*' => 'numeric'])['ids'];
        $ids = array_map('intval', $ids);

        // Persetujuan Berjenjang (mati = tanpa efek): hapus massal ditahan, diputar ulang saat disetujui.
        if (\App\Support\Features\Approval\ActionRegistry::needs('invoice_delete')) {
            return \App\Support\Features\Approval\ActionRegistry::hold('invoice_delete', null, 'Hapus ' . count($ids) . ' invoice manual',
                ['replay' => \App\Support\Features\Approval\Handlers\BaseHandler::replayPayload($request, self::class, 'bulkDestroy'),
                 'details' => ['Jumlah invoice' => count($ids), 'Invoice' => Invoice::whereIn('id', $ids)->limit(20)->pluck('invoice_number')->implode(', ')]]);
        }

        // Cari invoice manual yang match di KEDUA DB (multi-company aware).
        // Tidak tergantung middleware default connection — robust di semua context.
        $allMatched = collect();
        foreach ([\App\Services\CompanyContext::CONNECTION_A, \App\Services\CompanyContext::CONNECTION_B] as $conn) {
            try {
                $found = Invoice::on($conn)->where('is_manual', true)->whereIn('id', $ids)->get();
                $allMatched = $allMatched->merge($found);
            } catch (\Throwable) {}
        }

        if ($allMatched->isEmpty()) {
            return redirect()->route('invoices.manual.index')
                ->with('error', 'Tidak ada invoice manual yang cocok untuk dihapus. Pastikan invoice yang dipilih adalah invoice manual.');
        }

        $deletedCount  = 0;
        $blockedCount  = 0;
        $errorCount    = 0;
        $blockedNumbers = [];
        $errorMessages = [];

        foreach ($allMatched as $inv) {
            // Tolak invoice yang sudah ada pembayaran — payment record tidak boleh hilang
            if ((float) $inv->paid_amount > 0) {
                $blockedCount++;
                $blockedNumbers[] = $inv->invoice_number;
                continue;
            }

            try {
                // Items & payments di-cascade via FK; explicit delete biar bersih.
                // Bungkus transaction supaya kalau salah satu fail, rollback otomatis.
                \Illuminate\Support\Facades\DB::connection($inv->getConnectionName())->transaction(function () use ($inv) {
                    $inv->items()->delete();
                    $inv->delete();
                });
                $deletedCount++;
            } catch (\Throwable $e) {
                $errorCount++;
                $errorMessages[] = "{$inv->invoice_number}: " . $e->getMessage();
                \Log::warning('Bulk delete manual invoice failed', [
                    'invoice_id'     => $inv->id,
                    'invoice_number' => $inv->invoice_number,
                    'connection'     => $inv->getConnectionName(),
                    'error'          => $e->getMessage(),
                ]);
            }
        }

        $msg = "{$deletedCount} invoice berhasil dihapus.";
        if ($blockedCount > 0) {
            $msg .= " {$blockedCount} dilewati (sudah ada pembayaran): " . implode(', ', array_slice($blockedNumbers, 0, 5));
            if ($blockedCount > 5) $msg .= ", dan " . ($blockedCount - 5) . " lainnya";
            $msg .= '.';
        }
        if ($errorCount > 0) {
            $msg .= " {$errorCount} gagal dihapus.";
            \Log::warning('Bulk delete manual invoice errors: ' . implode(' | ', $errorMessages));
        }

        $flashKey = $deletedCount > 0 ? 'success' : 'error';
        return redirect()->route('invoices.manual.index')->with($flashKey, $msg);
    }

    public function payWithDoku(Invoice $invoice)
    {
        abort_if(!$invoice->is_manual, 404);

        if (!in_array($invoice->status, ['unpaid', 'partial', 'overdue'])) {
            return back()->with('error', 'Invoice ini sudah lunas atau dibatalkan.');
        }

        $doku = app(DokuService::class);

        if (!$doku->isEnabled()) {
            return back()->with('error', 'DOKU payment gateway belum dikonfigurasi.');
        }

        if ($invoice->gateway_payment_url && $invoice->payment_method === 'doku') {
            return redirect($invoice->gateway_payment_url);
        }

        try {
            $invoice->load('customer');
            $response   = $doku->createPayment($invoice);
            $paymentUrl = $response['response']['payment']['url'] ?? null;
            $tokenId    = $response['response']['payment']['token_id'] ?? null;
            $sessionId  = $response['response']['order']['session_id'] ?? null;

            if (!$paymentUrl) {
                throw new \RuntimeException('URL pembayaran tidak ditemukan dalam respons DOKU.');
            }

            $updates = [
                'payment_method'         => 'doku',
                'gateway_payment_url'    => $paymentUrl,
                'gateway_transaction_id' => $tokenId ?? $sessionId,
            ];
            if (empty($response['_reused'])) {
                $updates['gateway_expires_at'] = now()->addMinutes($doku->expiryMinutes());
            }
            $invoice->update($updates);

            return redirect($paymentUrl);

        } catch (\Throwable $e) {
            return back()->with('error', 'Gagal membuat pembayaran DOKU: ' . $e->getMessage());
        }
    }

    public function dokuCallback(Invoice $invoice)
    {
        abort_if(!$invoice->is_manual, 404);

        if ($invoice->status === 'paid') {
            return redirect()->route('invoices.manual.show', $invoice)->with('success', 'Invoice sudah lunas.');
        }

        $doku = app(DokuService::class);
        try {
            $result = $doku->checkStatus($invoice);
            $status = $result['transaction']['status'] ?? $result['response']['transaction']['status'] ?? null;

            if ($status === 'SUCCESS') {
                $extracted     = $doku->extractTransactionData($result);
                $amount        = $extracted['amount'] ?: (float) $invoice->total_amount;
                $transactionId = $extracted['txn_id'] ?? '';
                $acquirer      = $extracted['acquirer'] ?? '';

                if ($transactionId && !$invoice->payments()->where('gateway_transaction_id', $transactionId)->exists()) {
                    $notes    = $doku->formatPaymentNotes($extracted, '(callback)');
                    $payerRef = trim(trim(($extracted['payer_name'] ?? '') . ' / ' . ($extracted['payer_account'] ?? ''), ' /'));
                    app(\App\Services\InvoiceService::class)->pay($invoice, $amount, 'doku', $notes, $acquirer, $transactionId, $payerRef, $result);
                }
                $invoice->update(['gateway_transaction_id' => $transactionId]);

                return redirect()->route('invoices.manual.show', $invoice)->with('success', 'Pembayaran berhasil! Invoice telah lunas.');
            }

            return redirect()->route('invoices.manual.show', $invoice)->with('info', 'Pembayaran sedang diproses. Silakan tunggu konfirmasi.');

        } catch (\Throwable $e) {
            return redirect()->route('invoices.manual.show', $invoice)->with('error', 'Tidak dapat memverifikasi status pembayaran: ' . $e->getMessage());
        }
    }

    public function destroy(Request $request, $invoiceId)
    {
        // Lookup di KEDUA DB — agar tidak tergantung default connection saat request masuk.
        // Route model binding default-nya hanya scan default DB → 404 untuk invoice di mysql_b
        // saat context user di mysql.
        //
        // PENTING:
        //  - Filter `is_manual` di QUERY (bukan setelah fetch). ID invoice bisa bentrok
        //    antar-DB; tanpa filter ini, invoice NON-manual ber-id sama di DB lain bisa
        //    ketemu duluan → salah ditolak "bukan invoice manual".
        //  - Hormati flag `c` (perusahaan) yang dikirim frontend supaya koneksi yang
        //    benar dicek lebih dulu saat id bentrok antar-DB.
        $cFlag = $request->input('c') ?? $request->query('c');
        $order = strtolower((string) $cFlag) === 'b'
            ? [\App\Services\CompanyContext::CONNECTION_B, \App\Services\CompanyContext::CONNECTION_A]
            : [\App\Services\CompanyContext::CONNECTION_A, \App\Services\CompanyContext::CONNECTION_B];

        $invoice = null;
        foreach ($order as $conn) {
            try {
                $found = Invoice::on($conn)->where('id', (int) $invoiceId)->where('is_manual', true)->first();
                if ($found) { $invoice = $found; break; }
            } catch (\Throwable) {}
        }

        if (!$invoice) {
            return redirect()->route('invoices.manual.index')
                ->with('error', "Invoice manual ID #{$invoiceId} tidak ditemukan.");
        }

        \Log::info('[destroy manual] start', [
            'user_id'        => auth()->id(),
            'company_id'     => auth()->user()->company_id ?? null,
            'default_db'     => \DB::getDefaultConnection(),
            'invoice_id'     => $invoice->id,
            'invoice_number' => $invoice->invoice_number,
            'invoice_conn'   => $invoice->getConnectionName(),
            'is_manual'      => $invoice->is_manual,
            'paid_amount'    => $invoice->paid_amount,
        ]);

        // Tolak invoice non-manual dengan pesan, bukan 404 yang silent
        if (!$invoice->is_manual) {
            return redirect()->route('invoices.manual.index')
                ->with('error', "Invoice {$invoice->invoice_number} bukan invoice manual.");
        }

        // Tolak invoice yang sudah ada pembayaran — pesan ditampilkan jelas
        if ((float) $invoice->paid_amount > 0) {
            return redirect()->route('invoices.manual.index')
                ->with('error', "Invoice {$invoice->invoice_number} tidak dapat dihapus karena sudah ada pembayaran (Rp " . number_format($invoice->paid_amount, 0, ',', '.') . ").");
        }

        // Persetujuan Berjenjang (mati = tanpa efek).
        if (\App\Support\Features\Approval\ActionRegistry::needs('invoice_delete')) {
            return \App\Support\Features\Approval\ActionRegistry::hold('invoice_delete', $invoice, 'Hapus invoice manual ' . $invoice->invoice_number,
                ['replay' => \App\Support\Features\Approval\Handlers\BaseHandler::replayPayload($request, self::class, 'destroy', ['request', (int) $invoice->id]),
                 'details' => ['Invoice' => $invoice->invoice_number, 'Pelanggan' => $invoice->customer?->name, 'Status' => $invoice->status,
                     'Total' => \App\Support\Features\Approval\ActionRegistry::rp((float) $invoice->total_amount)]],
                (float) $invoice->total_amount);
        }

        try {
            $number = $invoice->invoice_number;
            // FK CASCADE sebenarnya sudah handle items + payments, tapi explicit
            // delete biar bersih dan transparent
            \Illuminate\Support\Facades\DB::connection($invoice->getConnectionName())->transaction(function () use ($invoice) {
                $invoice->items()->delete();
                $invoice->delete();
            });

            return redirect()->route('invoices.manual.index')
                ->with('success', "Invoice {$number} berhasil dihapus.");
        } catch (\Throwable $e) {
            \Log::error('Manual invoice destroy failed', [
                'invoice_id'     => $invoice->id,
                'invoice_number' => $invoice->invoice_number,
                'connection'     => $invoice->getConnectionName(),
                'error'          => $e->getMessage(),
            ]);
            return redirect()->route('invoices.manual.index')
                ->with('error', "Gagal menghapus invoice: " . $e->getMessage());
        }
    }

    public function update(Request $request, Invoice $invoice)
    {
        abort_if(!$invoice->is_manual, 404);

        $data = $request->validate([
            'invoice_date'      => 'required|date',
            'due_date'          => 'required|date',
            'manual_type'       => 'required|in:pemasangan_baru,aktivasi_ulang,lainnya',
            'status'            => 'required|in:unpaid,partial,overdue,cancelled',
            'notes'             => 'nullable|string|max:1000',
            'admin_fee_enabled' => 'nullable|boolean',
            // Bulan tagihan (opsional): "YYYY-MM". Kosong → periode dikosongkan.
            // WAJIB array (bukan string "|") karena regex mengandung "|" yang akan
            // dipecah Laravel sebagai pemisah rule → regex rusak.
            'billing_month'     => ['nullable', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
        ]);

        // Persetujuan Berjenjang (mati = tanpa efek): ubah status → dibatalkan ditahan (isian edit diputar ulang).
        if ($data['status'] === 'cancelled' && $invoice->status !== 'cancelled' && \App\Support\Features\Approval\ActionRegistry::needs('invoice_cancel')) {
            return \App\Support\Features\Approval\ActionRegistry::hold('invoice_cancel', $invoice, 'Batalkan invoice manual ' . $invoice->invoice_number,
                ['replay' => \App\Support\Features\Approval\Handlers\BaseHandler::replayPayload($request, self::class, 'update',
                    ['request', \App\Support\Features\Approval\Handlers\BaseHandler::modelArg($invoice)]),
                 'details' => ['Invoice' => $invoice->invoice_number, 'Pelanggan' => $invoice->customer?->name, 'Status' => $invoice->status . ' → cancelled',
                     'Total' => \App\Support\Features\Approval\ActionRegistry::rp((float) $invoice->total_amount), 'Catatan' => $data['notes'] ?? null]],
                (float) $invoice->total_amount);
        }

        $adminFee = !empty($data['admin_fee_enabled'])
            ? (float) setting('admin_fee', 5000)
            : 0;

        $update = [
            'invoice_date' => $data['invoice_date'],
            'due_date'     => $data['due_date'],
            'manual_type'  => $data['manual_type'],
            'status'       => $data['status'],
            'notes'        => $data['notes'] ?? null,
            'admin_fee'    => $adminFee,
            'total_amount' => $invoice->subtotal + $invoice->tax_amount + $adminFee,
        ];

        // Bulan tagihan (hanya bila field dikirim, mis. dari modal Edit — bukan form
        // toggle biaya admin yang tak menyertakan field ini, agar periode tak terhapus).
        if ($request->has('billing_month')) {
            if (!empty($data['billing_month'])) {
                // startOfMonth() dulu supaya bebas dari month-overflow Carbon.
                $start = \Carbon\Carbon::createFromFormat('Y-m', $data['billing_month'])->startOfMonth();
                $end   = $start->copy()->endOfMonth();
                $update['period_start'] = $start->toDateString();
                $update['period_end']   = $end->toDateString();

                // Selaraskan label item yang berpola "... - <Bulan> <Tahun>" (item paket
                // auto-generate) ke bulan baru; item bebas (tanpa pola) dibiarkan.
                $newLabel = $start->locale('id')->isoFormat('MMMM YYYY');
                $bulan = 'Januari|Februari|Maret|April|Mei|Juni|Juli|Agustus|September|Oktober|November|Desember';
                foreach ($invoice->items as $item) {
                    $newDesc = preg_replace(
                        '/\s*-\s*(?:' . $bulan . ')\s+\d{4}\s*$/u',
                        ' - ' . $newLabel,
                        $item->description
                    );
                    if ($newDesc !== null && $newDesc !== $item->description) {
                        $item->update(['description' => $newDesc]);
                    }
                }
            } else {
                $update['period_start'] = null;
                $update['period_end']   = null;
            }
        }

        $invoice->update($update);

        return back()->with('success', 'Invoice berhasil diperbarui.');
    }
}
