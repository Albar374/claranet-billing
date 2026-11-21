<?php

namespace App\Console\Commands;

use App\Models\Invoice;
use App\Services\CompanyContext;
use App\Services\DokuService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Diagnostic: query DOKU API untuk MULTIPLE varian order_id sekaligus.
 * Berguna untuk cek apakah variant lama (R1, R2, R3, dst.) sebenarnya sudah paid
 * tapi tidak ke-scan oleh scheduler karena history terlanjur tidak lengkap.
 *
 * Usage:
 *   php artisan doku:diag-variants INV-202606-00052
 *   php artisan doku:diag-variants INV-202606-00052 --max=8
 */
class DokuDiagVariants extends Command
{
    protected $signature   = 'doku:diag-variants {invoice_number} {--max=10 : Berapa varian R{n} maksimum yang dicek}';
    protected $description = 'Diagnostic: query DOKU API untuk semua varian order_id (base + R1..R{max}) sekaligus';

    public function handle(): int
    {
        $invoiceNumber = $this->argument('invoice_number');
        $max = (int) $this->option('max');

        // Cari invoice di kedua DB
        $invoice = null;
        $foundConn = null;
        foreach ([CompanyContext::CONNECTION_A, CompanyContext::CONNECTION_B] as $conn) {
            $found = Invoice::on($conn)->where('invoice_number', $invoiceNumber)->first();
            if ($found) {
                $invoice = $found;
                $foundConn = $conn;
                break;
            }
        }

        if (!$invoice) {
            $this->error("Invoice {$invoiceNumber} tidak ditemukan di kedua DB.");
            return Command::FAILURE;
        }

        $this->info("Invoice ditemukan di: <fg=yellow>{$foundConn}</>");
        $this->line("  gateway_order_id         : " . ($invoice->gateway_order_id ?: '(kosong)'));
        $this->line("  gateway_order_id_history : " . json_encode($invoice->gateway_order_id_history));
        $this->line("  status                   : " . $invoice->status);
        $this->newLine();

        // Switch default DB ke connection invoice supaya credential DOKU benar
        DB::setDefaultConnection($foundConn);
        config(['database.default' => $foundConn]);

        $doku = app(DokuService::class);
        $doku->loadConfig();

        if (!$doku->isEnabled()) {
            $this->error('DOKU tidak aktif / credential kosong.');
            return Command::FAILURE;
        }

        // Bangun list variant: base + R1..Rmax
        $variants = [$invoice->invoice_number];
        for ($i = 1; $i <= $max; $i++) {
            $variants[] = $invoice->invoice_number . '-R' . $i;
        }

        $this->info("Query DOKU API untuk " . count($variants) . " varian:");
        $this->newLine();

        $ref = new \ReflectionMethod($doku, 'queryStatusByOrderId');
        $ref->setAccessible(true);

        $rows = [];
        $foundPaid = null;
        foreach ($variants as $variant) {
            $result = $ref->invoke($doku, $variant, $invoice);
            if (!$result) {
                $rows[] = [$variant, '404/NULL', '-', '-', '-'];
                continue;
            }
            $orderStatus = strtoupper($result['order']['status'] ?? '-');
            $txnStatus   = strtoupper($result['transaction']['status'] ?? '-');
            $amount      = $result['order']['amount'] ?? '-';
            $txnDate     = $result['transaction']['date'] ?? '-';

            $isPaid = $txnStatus === 'SUCCESS' || $orderStatus === 'ORDER_PAID';
            $rows[] = [
                $variant,
                $orderStatus,
                $txnStatus,
                $amount,
                $txnDate . ($isPaid ? ' ← PAID!' : ''),
            ];
            if ($isPaid && !$foundPaid) {
                $foundPaid = $variant;
            }
        }

        $this->table(['Variant', 'order.status', 'transaction.status', 'amount', 'txn_date'], $rows);

        $this->newLine();
        if ($foundPaid) {
            $this->info("✓ FOUND PAID variant: <fg=green>{$foundPaid}</>");
            $this->line("  → Invoice ini bisa di-mark paid via: php artisan doku:check-invoice {$invoiceNumber}");
            $this->line("  → Atau tunggu scheduler setelah backfill history.");
        } else {
            $this->warn("✗ Tidak ada variant yang return PAID dari DOKU API.");
            $this->line("  → Kemungkinan: pelanggan belum bayar via DOKU, atau DOKU API belum reconcile.");
            $this->line("  → Verify manual di dashboard DOKU.");
        }

        return Command::SUCCESS;
    }
}
