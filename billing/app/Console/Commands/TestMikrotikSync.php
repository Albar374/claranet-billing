<?php

namespace App\Console\Commands;

use App\Models\IpPool;
use App\Models\MikrotikDevice;
use App\Models\PppoeProfile;
use App\Models\Reseller;
use App\Services\CompanyContext;
use App\Services\MikrotikService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Diagnostic: cek konektivitas Mikrotik + status sync IP Pool & PPPoE Profile
 * untuk reseller tertentu, dari CLI. Berguna untuk diagnose masalah sync
 * di kemitraan yang tidak jalan.
 *
 *   php artisan mikrotik:test-sync                       # interaktif, scan kedua DB
 *   php artisan mikrotik:test-sync --reseller-id=3       # spesifik reseller
 *   php artisan mikrotik:test-sync --reseller-id=3 --company=b
 *   php artisan mikrotik:test-sync --connect-only        # hanya tes konek, jangan push
 */
class TestMikrotikSync extends Command
{
    protected $signature = 'mikrotik:test-sync
        {--reseller-id= : ID reseller spesifik (kalau tidak diisi, list semua reseller di kedua DB)}
        {--company= : "a" / "b" — paksa pakai koneksi tertentu (default: scan keduanya)}
        {--connect-only : Hanya test konek, jangan eksekusi addIpPool / updateProfile}';

    protected $description = 'Diagnose sync Mikrotik kemitraan: cek device, profile, pool, koneksi & operasi push.';

    public function handle(): int
    {
        $resellerId = $this->option('reseller-id') ? (int) $this->option('reseller-id') : null;
        $companyOpt = strtolower((string) $this->option('company'));
        $connectOnly = (bool) $this->option('connect-only');

        $connections = match ($companyOpt) {
            'a'     => [CompanyContext::CONNECTION_A],
            'b'     => [CompanyContext::CONNECTION_B],
            default => [CompanyContext::CONNECTION_A, CompanyContext::CONNECTION_B],
        };

        foreach ($connections as $conn) {
            $this->newLine();
            $this->info("════════ KONEKSI {$conn} (" . config("database.connections.{$conn}.database") . ') ════════');

            // List resellers di koneksi ini
            try {
                $allResellers = Reseller::on($conn)->orderBy('name')->get(['id', 'name', 'is_active']);
            } catch (\Throwable $e) {
                $this->error("  Tidak bisa query resellers: " . $e->getMessage());
                continue;
            }

            if ($allResellers->isEmpty()) {
                $this->warn("  Tidak ada reseller di koneksi ini.");
                continue;
            }

            $this->line("  Resellers ({$allResellers->count()}):");
            foreach ($allResellers as $r) {
                $tag = $r->is_active ? '<info>aktif</info>' : '<comment>nonaktif</comment>';
                $this->line("    #{$r->id} — {$r->name} [{$tag}]");
            }

            // Filter per reseller_id
            $targets = $resellerId
                ? $allResellers->where('id', $resellerId)
                : $allResellers;

            foreach ($targets as $r) {
                $this->newLine();
                $this->info("  ── Reseller #{$r->id} ({$r->name}) ──");

                $devices = MikrotikDevice::on($conn)->where('reseller_id', $r->id)->get();
                $profiles = PppoeProfile::on($conn)->where('reseller_id', $r->id)->where('is_active', true)->get();
                $pools = IpPool::on($conn)->where('reseller_id', $r->id)->get();

                $this->line("    MikroTik devices: {$devices->count()} (aktif: " . $devices->where('is_active', true)->count() . ')');
                $this->line("    PPPoE profiles  : {$profiles->count()} aktif");
                $this->line("    IP pools        : {$pools->count()}");

                if ($devices->isEmpty()) {
                    $this->warn('    ⚠ Tidak ada MikroTik device untuk reseller ini. Sync akan langsung skip.');
                    continue;
                }

                foreach ($devices as $dev) {
                    $statusTag = $dev->is_active ? 'aktif' : 'NONAKTIF';
                    $this->newLine();
                    $this->line("    ── Device #{$dev->id} — {$dev->name} ({$statusTag}) ──");
                    $this->line("      Host : {$dev->host}:" . ($dev->port ?: 8728));
                    $this->line("      User : " . ($dev->username ?: '(kosong)'));
                    $this->line("      Pass : " . ($dev->password ? '••• ('.strlen($dev->password).' karakter)' : '(kosong)'));

                    if (!$dev->is_active) {
                        $this->warn('      → Skip: device nonaktif (is_active=false).');
                        continue;
                    }

                    $this->line('      → Mencoba connect…');
                    $svc = new MikrotikService();
                    $start = microtime(true);
                    try {
                        $ok = $svc->connect($dev);
                        $elapsed = round((microtime(true) - $start) * 1000);
                        if (!$ok) {
                            $this->error("      ✗ Gagal konek setelah {$elapsed}ms. Cek host/port/credentials/firewall/API service.");
                            continue;
                        }
                        $this->info("      ✓ Connected ({$elapsed}ms)");

                        if (!$connectOnly) {
                            foreach ($pools->take(2) as $p) {
                                try {
                                    $res = $svc->addIpPool($p->name, $p->ranges, $p->comment ?? '');
                                    $this->line("        addIpPool({$p->name}): " . ($res ? '<info>OK</info>' : 'fail'));
                                } catch (\Throwable $e) {
                                    $this->warn("        addIpPool({$p->name}) error: " . $e->getMessage());
                                }
                            }
                            foreach ($profiles->take(2) as $pf) {
                                try {
                                    $res = $svc->updateProfile($pf->name, $pf->rate_limit, array_filter([
                                        'session-timeout' => $pf->session_timeout,
                                        'idle-timeout'    => $pf->idle_timeout,
                                        'comment'         => $pf->description,
                                    ]));
                                    $this->line("        updateProfile({$pf->name}): " . ($res ? '<info>OK</info>' : 'fail'));
                                } catch (\Throwable $e) {
                                    $this->warn("        updateProfile({$pf->name}) error: " . $e->getMessage());
                                }
                            }
                        }

                        $svc->disconnect();
                    } catch (\Throwable $e) {
                        $this->error("      ✗ Exception: " . $e->getMessage());
                    }
                }
            }
        }

        $this->newLine();
        $this->info('Diagnostic selesai.');
        return self::SUCCESS;
    }
}
