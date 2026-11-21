<?php

namespace App\Console\Commands;

use App\Models\Invoice;
use App\Models\Payment;
use App\Services\CompanyContext;
use App\Services\DokuService;
use App\Services\InvoiceService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Sync paksa status pembayaran DOKU untuk semua invoice unpaid.
 * Berguna saat scheduler tidak jalan, atau ingin sync invoice yang sudah lama (di luar
 * window cron default). Cek tiap invoice DOKU di KEDUA DB (Perusahaan A + B).
 */
class DokuSyncAll extends Command
{
    protected $signature   = 'doku:sync-all {--days=0 : Berapa hari mundur scan invoice unpaid (0 = SEMUA, tanpa batas waktu)}';
    protected $description = 'Sync paksa status pembayaran DOKU untuk semua invoice unpaid (lintas DB)';

    public function handle(InvoiceService $invoiceService): int
    {
        $doku = app(DokuService::class);
        if (!$doku->isEnabled()) {
            $this->error('DOKU tidak aktif di setting.');
            return Command::FAILURE;
        }

        $days = (int) $this->option('days');
        if ($days <= 0) {
            $this->info("Scan SEMUA invoice DOKU unpaid (tanpa batas waktu) di kedua DB...");
        } else {
            $this->info("Scan invoice DOKU unpaid {$days} hari terakhir di kedua DB...");
        }

        $totalPaid = 0;
        $totalScan = 0;

        foreach ([CompanyContext::CONNECTION_A, CompanyContext::CONNECTION_B] as $conn) {
            // Breakdown agar user tahu data yg ada
            $totalUnpaid = Invoice::on($conn)
                ->whereIn('status', ['unpaid', 'overdue', 'partial'])
                ->count();
            $withOrderId = Invoice::on($conn)
                ->whereIn('status', ['unpaid', 'overdue', 'partial'])
                ->whereNotNull('gateway_order_id')
                ->count();

            $this->newLine();
            $this->line("[{$conn}] total unpaid={$totalUnpaid}, dengan gateway_order_id={$withOrderId}");

            // Cukup filter gateway_order_id ada — beberapa invoice lama tidak set
            // payment_gateway walau order DOKU sudah dibuat.
            $invoices = Invoice::on($conn)
                ->whereIn('status', ['unpaid', 'overdue', 'partial'])
                ->whereNotNull('gateway_order_id')
                ->when($days > 0, fn($q) => $q->where('created_at', '>=', now()->subDays($days)))
                ->with('customer')
                ->get();

            $totalScan += $invoices->count();
            $this->line("[{$conn}] {$invoices->count()} invoice di-scan");

            if ($invoices->isEmpty()) continue;

            DB::setDefaultConnection($conn);
            config(['database.default' => $conn]);

            $paid = 0;
            $bar  = $this->output->createProgressBar($invoices->count());
            $bar->start();

            foreach ($invoices as $invoice) {
                $bar->advance();
                try {
                    $status = $doku->checkStatus($invoice);
                    if (!$status) continue;
                    if (!$doku->isPaidStatus($status)) continue;

                    $extracted = $doku->extractTransactionData($status);
                    $txnId     = $extracted['txn_id'];
                    $amount    = $extracted['amount'];
                    $acquirer  = $extracted['acquirer'];

                    // Cek duplikat lintas DB
                    $isDup = false;
                    if ($txnId) {
                        foreach ([CompanyContext::CONNECTION_A, CompanyContext::CONNECTION_B] as $c) {
                            try {
                                if (Payment::on($c)->where('gateway_transaction_id', $txnId)->exists()) {
                                    $isDup = true;
                                    break;
                                }
                            } catch (\Throwable) {}
                        }
                    }
                    if ($isDup) {
                        if ($invoice->status !== 'paid') {
                            $invoice->update(['status' => 'paid', 'paid_at' => now()]);
                        }
                        $paid++;
                        continue;
                    }

                    $payAmount = $amount > 0 ? $amount : (float) $invoice->total_amount;
                    $notes     = $doku->formatPaymentNotes($extracted, '(manual sync command)');
                    $payerRef  = trim(trim(($extracted['payer_name'] ?? '') . ' / ' . ($extracted['payer_account'] ?? ''), ' /'));
                    $invoiceService->pay(
                        $invoice,
                        $payAmount,
                        'doku',
                        $notes,
                        $acquirer,
                        $txnId,
                        $payerRef,
                        $status
                    );
                    $paid++;
                } catch (\Throwable $e) {
                    $this->newLine();
                    $this->warn("  [{$conn}] error pada {$invoice->invoice_number}: " . $e->getMessage());
                }
            }
            $bar->finish();
            $this->newLine();
            $this->info("[{$conn}] {$paid} invoice di-mark paid");
            $totalPaid += $paid;
        }

        DB::setDefaultConnection(CompanyContext::CONNECTION_A);
        config(['database.default' => CompanyContext::CONNECTION_A]);

        $this->newLine();
        $this->info("SELESAI: total scan={$totalScan}, total dilunasi={$totalPaid}");

        return Command::SUCCESS;
    }
}
