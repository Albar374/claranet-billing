<?php

namespace App\Console\Commands;

use App\Models\Invoice;
use App\Services\CompanyContext;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Backfill field `payment_gateway` = 'doku' untuk invoice lama yang punya
 * `gateway_order_id` tapi `payment_gateway` kosong. Diperlukan agar sync DOKU
 * scheduler bisa scan invoice tersebut.
 */
class DokuBackfillPaymentGateway extends Command
{
    protected $signature   = 'doku:backfill-payment-gateway {--dry-run : Hanya tampilkan count, tidak update}';
    protected $description = 'Backfill payment_gateway=doku untuk invoice lama yang punya gateway_order_id tapi field kosong';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $total  = 0;

        foreach ([CompanyContext::CONNECTION_A, CompanyContext::CONNECTION_B] as $conn) {
            $count = Invoice::on($conn)
                ->whereNotNull('gateway_order_id')
                ->where(function ($q) {
                    $q->whereNull('payment_gateway')->orWhere('payment_gateway', '');
                })
                ->count();

            $this->line("[{$conn}] {$count} invoice perlu di-backfill");

            if ($count > 0 && !$dryRun) {
                DB::setDefaultConnection($conn);
                config(['database.default' => $conn]);

                $updated = Invoice::on($conn)
                    ->whereNotNull('gateway_order_id')
                    ->where(function ($q) {
                        $q->whereNull('payment_gateway')->orWhere('payment_gateway', '');
                    })
                    ->update(['payment_gateway' => 'doku']);

                $this->info("[{$conn}] {$updated} invoice di-update");
            }
            $total += $count;
        }

        DB::setDefaultConnection(CompanyContext::CONNECTION_A);
        config(['database.default' => CompanyContext::CONNECTION_A]);

        $this->newLine();
        if ($dryRun) {
            $this->warn("DRY RUN — total {$total} invoice ditemukan tapi tidak di-update. Jalankan tanpa --dry-run untuk apply.");
        } else {
            $this->info("Total {$total} invoice di-backfill payment_gateway='doku'.");
        }
        return Command::SUCCESS;
    }
}
