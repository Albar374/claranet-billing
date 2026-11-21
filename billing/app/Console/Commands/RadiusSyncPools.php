<?php

namespace App\Console\Commands;

use App\Models\IpPool;
use App\Services\CompanyContext;
use App\Services\RadiusService;
use Illuminate\Console\Command;

/**
 * Samakan isi IP Pool RADIUS (radippool) dengan IpPool billing (sumber yang sama
 * dengan pool MikroTik). Backfill/rekonsiliasi SEKALI untuk pool yang sudah ada —
 * dual-write live-nya ditangani IpPoolRadiusObserver untuk perubahan berikutnya.
 *
 * Diff-based: insert IP yang kurang, hapus IP yang tak lagi ada di ranges.
 * Loop DB A & B (pool shared identik → idempotent). SILENT-FAIL per pool.
 */
class RadiusSyncPools extends Command
{
    protected $signature   = 'radius:sync-pools {--dry-run : Tampilkan rencana tanpa menulis}';
    protected $description = 'Samakan IP Pool RADIUS (radippool) dengan IpPool billing/MikroTik.';

    public function handle(RadiusService $radius): int
    {
        if (!$radius->enabled()) {
            $this->error('Integrasi RADIUS belum diaktifkan (menu RADIUS › Koneksi Server).');
            return self::FAILURE;
        }

        try {
            $conn = $radius->connection();
            $conn->getPdo();
        } catch (\Throwable $e) {
            $this->error('Gagal konek server RADIUS: ' . $e->getMessage());
            return self::FAILURE;
        }

        $cfg = $radius->config();
        $this->info("Server RADIUS: {$cfg['host']}:{$cfg['port']} / {$cfg['database']}");
        $dryRun = (bool) $this->option('dry-run');

        $seen = [];
        foreach ([CompanyContext::CONNECTION_A, CompanyContext::CONNECTION_B] as $dbConn) {
            foreach (IpPool::on($dbConn)->get() as $pool) {
                $name = trim((string) $pool->name);
                if ($name === '' || isset($seen[$name])) continue; // shared → sekali saja
                $seen[$name] = true;

                $want = RadiusService::expandPoolRanges((string) $pool->ranges);
                $have = $conn->table('radippool')->where('pool_name', $name)
                    ->pluck('framedipaddress')->all();
                $ins  = count(array_diff($want, $have));
                $del  = count(array_diff($have, $want));

                if ($ins === 0 && $del === 0) {
                    $this->line("  • {$name}: sudah sama (" . count($want) . " IP)");
                    continue;
                }
                $this->warn("  • {$name}: +{$ins} / -{$del}" . ($dryRun ? ' (dry-run)' : ''));
                if (!$dryRun) $radius->syncPool($pool);
            }
        }

        $this->newLine();
        $this->info($dryRun ? 'DRY-RUN selesai (tidak ada perubahan ditulis).' : 'Selesai — radippool disamakan dengan IpPool.');
        return self::SUCCESS;
    }
}
