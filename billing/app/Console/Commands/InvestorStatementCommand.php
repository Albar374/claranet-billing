<?php

namespace App\Console\Commands;

use App\Services\CompanyContext;
use App\Support\Features\Investor\InvestorException;
use App\Support\Features\Investor\InvestorService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * BAGI HASIL INVESTOR — buat laporan bagi hasil bulanan (draft) untuk semua kontrak aktif.
 * Default periode = bulan lalu (dijadwalkan tanggal 1). Semua DB perusahaan (A & B). Idempoten: laporan
 * (kontrak, periode) yang sudah ada dilewati — hitung ulang draft dilakukan manual dari halaman admin.
 */
class InvestorStatementCommand extends Command
{
    protected $signature = 'investor:statement {--period= : Periode YYYY-MM (default bulan lalu)} {--force : Jalankan walau saklar investor_enabled mati}';

    protected $description = 'Buat laporan bagi hasil investor (draft) untuk periode bulan lalu — multi-DB, idempoten';

    public function handle(): int
    {
        try {
            $period = InvestorService::normalizePeriod($this->option('period') ?: InvestorService::previousPeriod());
        } catch (InvestorException $e) {
            $this->error($e->getMessage());
            return self::FAILURE;
        }

        $original = DB::getDefaultConnection();
        $total = 0;
        try {
            foreach (app(CompanyContext::class)->allConnections() as $conn) {
                try {
                    if (!config("database.connections.{$conn}")) continue;
                    DB::connection($conn)->getPdo();
                    DB::setDefaultConnection($conn);
                    config(['database.default' => $conn]);

                    if (!InvestorService::ready($conn)) {
                        $this->warn("[{$conn}] Tabel Bagi Hasil Investor belum ada — dilewati.");
                        continue;
                    }
                    if (!$this->option('force') && !InvestorService::enabled()) {
                        $this->warn("[{$conn}] Fitur Bagi Hasil Investor nonaktif (setting investor_enabled).");
                        continue;
                    }

                    $r = InvestorService::generatePeriod($period, null, fn ($m) => $this->line("[{$conn}] {$m}"));
                    $total += $r['created'];
                    $this->info("[{$conn}] {$period}: dibuat {$r['created']} · dilewati {$r['skipped']} · gagal {$r['failed']}");
                } catch (\Throwable $e) {
                    $this->warn("[{$conn}] Skip: {$e->getMessage()}");
                }
            }
        } finally {
            DB::setDefaultConnection($original);
            config(['database.default' => $original]);
        }

        $this->info("Selesai. Total {$total} laporan bagi hasil dibuat untuk periode {$period}.");
        return self::SUCCESS;
    }
}
