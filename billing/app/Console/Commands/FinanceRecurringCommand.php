<?php

namespace App\Console\Commands;

use App\Services\CompanyContext;
use App\Services\FinanceRecurringService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Catat Biaya Rutin yang jatuh tempo ke buku transaksi finance (dijalankan harian
 * oleh scheduler). Idempoten: item yang sudah dicatat bulan ini dilewati.
 * Memproses semua DB perusahaan (A & B) seperti perintah terjadwal lain.
 */
class FinanceRecurringCommand extends Command
{
    protected $signature = 'finance:recurring';

    protected $description = 'Catat transaksi Biaya Rutin finance yang jatuh tempo bulan ini (multi-DB, idempoten)';

    public function handle(FinanceRecurringService $service): int
    {
        $original = DB::getDefaultConnection();
        $total = 0;

        try {
            foreach (app(CompanyContext::class)->allConnections() as $conn) {
                try {
                    if (!config("database.connections.{$conn}")) {
                        continue;
                    }
                    DB::connection($conn)->getPdo();

                    DB::setDefaultConnection($conn);
                    config(['database.default' => $conn]);

                    if (!Schema::hasTable('finance_recurrings')) {
                        $this->warn("[{$conn}] Tabel finance_recurrings belum ada — dilewati.");
                        continue;
                    }

                    $n = $service->runDue();
                    $total += $n;
                    $this->info("[{$conn}] {$n} transaksi biaya rutin dicatat.");
                } catch (\Throwable $e) {
                    $this->warn("[{$conn}] Skip: {$e->getMessage()}");
                }
            }
        } finally {
            DB::setDefaultConnection($original);
            config(['database.default' => $original]);
        }

        $this->info("Selesai. Total {$total} transaksi biaya rutin dicatat.");
        return self::SUCCESS;
    }
}
