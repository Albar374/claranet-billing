<?php

namespace App\Console\Commands;

use App\Services\CompanyContext;
use App\Support\Features\FixedAsset\FixedAsset;
use App\Support\Features\FixedAsset\FixedAssetException;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * ASET TETAP & PENYUSUTAN — bukukan penyusutan bulanan semua aset sampai periode (default bulan lalu; bulan yang
 * terlewat ikut disusul). Semua DB perusahaan (A & B). Idempoten per aset per bulan (unik fixed_asset_id + period).
 * Jurnal Akuntansi dibuat bila fixed_assets_journal_enabled = 1 dan akun sudah dipetakan.
 */
class AssetsDepreciateCommand extends Command
{
    protected $signature = 'assets:depreciate {--period= : Periode YYYY-MM (default bulan lalu)} {--force : Jalankan walau saklar fixed_assets_enabled mati}';

    protected $description = 'Bukukan penyusutan aset tetap sampai periode (default bulan lalu) — multi-DB, idempoten';

    public function handle(): int
    {
        try {
            $period = FixedAsset::normalizePeriod($this->option('period') ?: FixedAsset::previousPeriod());
        } catch (FixedAssetException $e) {
            $this->error($e->getMessage());
            return self::FAILURE;
        }
        if ($period > now()->format('Y-m')) {
            $this->error('Periode tidak boleh di masa depan.');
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

                    if (!FixedAsset::ready($conn)) {
                        $this->warn("[{$conn}] Tabel Aset Tetap belum ada — dilewati.");
                        continue;
                    }
                    if (!$this->option('force') && !FixedAsset::enabled()) {
                        $this->warn("[{$conn}] Fitur Aset Tetap nonaktif (setting fixed_assets_enabled).");
                        continue;
                    }

                    $r = FixedAsset::depreciateUpTo($period, fn ($m) => $this->line("[{$conn}] {$m}"));
                    $total += $r['created'];
                    $this->info("[{$conn}] s.d. {$period}: {$r['assets']} aset · {$r['created']} baris penyusutan baru ("
                        . FixedAsset::rp($r['amount']) . ") · {$r['journaled']} jurnal · gagal {$r['failed']}");
                } catch (\Throwable $e) {
                    $this->warn("[{$conn}] Skip: {$e->getMessage()}");
                }
            }
        } finally {
            DB::setDefaultConnection($original);
            config(['database.default' => $original]);
        }

        $this->info("Selesai. Total {$total} baris penyusutan dibukukan s.d. {$period}.");
        return self::SUCCESS;
    }
}
