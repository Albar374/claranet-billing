<?php

namespace App\Console\Commands;

use App\Models\Customer;
use App\Models\MikrotikDevice;
use App\Services\MikrotikService;
use Illuminate\Console\Command;

/**
 * Samakan comment /ppp/secret semua pelanggan ke format terbaru "ID - Nama - Zona".
 * Hanya menyentuh secret yang commentnya BELUM sesuai (hemat write & kick). Grup per
 * MikroTik supaya connect sekali per device.
 *
 *   php artisan pppoe:resync-comments [--db=mysql|mysql_b] [--dry-run]
 */
class ResyncPppoeCommentsCommand extends Command
{
    protected $signature = 'pppoe:resync-comments {--db= : Koneksi DB (mysql / mysql_b). Default: koneksi aktif} {--dry-run : Tampilkan rencana tanpa menulis}';
    protected $description = 'Samakan comment PPPoE secret ke format "ID - Nama - Zona" untuk semua pelanggan';

    public function handle(): int
    {
        $conn = $this->option('db');
        $dry  = (bool) $this->option('dry-run');

        $query = Customer::query()->with('zone')
            ->whereNotNull('pppoe_username')->where('pppoe_username', '!=', '')
            ->whereNotNull('mikrotik_device_id');
        if ($conn) $query->setConnection($conn);

        $customers = $query->get();
        if ($customers->isEmpty()) {
            $this->info('Tidak ada pelanggan PPPoE dengan MikroTik untuk diperiksa.');
            return self::SUCCESS;
        }

        $byDevice = $customers->groupBy('mikrotik_device_id');
        $svc = new MikrotikService();

        $updated = 0; $already = 0; $missing = 0; $failed = 0; $devFail = 0;

        foreach ($byDevice as $deviceId => $group) {
            $deviceQuery = MikrotikDevice::query();
            if ($conn) $deviceQuery->setConnection($conn);
            $device = $deviceQuery->find($deviceId);

            if (!$device || !$device->is_active) {
                $this->warn("Device #{$deviceId} tidak ada / nonaktif — {$group->count()} pelanggan dilewati.");
                continue;
            }
            if (!$svc->connect($device)) {
                $devFail++;
                $this->error("Gagal konek ke {$device->name}: " . ($svc->getLastError() ?? '-') . " — {$group->count()} pelanggan dilewati.");
                continue;
            }

            $this->line("== {$device->name} ({$group->count()} pelanggan) ==");
            foreach ($group as $c) {
                $expected = $svc->taggedComment($c->pppoeComment());
                $current  = $svc->getPppoeSecretComment($c->pppoe_username);

                if ($current === null) {
                    $missing++;
                    $this->line("  [-] {$c->pppoe_username}: secret tidak ada di MikroTik");
                    continue;
                }
                if ($current === $expected) { $already++; continue; }

                $this->line("  [~] {$c->pppoe_username}: '{$current}' → '{$expected}'" . ($dry ? ' (dry-run)' : ''));
                if ($dry) { $updated++; continue; }

                if ($svc->updatePppoeSecretComment($c->pppoe_username, $c->pppoeComment())) {
                    $updated++;
                } else {
                    $failed++;
                    $this->warn("      gagal: " . ($svc->getLastError() ?? '-'));
                }
            }
            $svc->disconnect();
        }

        $this->newLine();
        $this->info(($dry ? '[DRY-RUN] ' : '') . "Selesai. Diperbarui: {$updated}, sudah sesuai: {$already}, secret tak ada: {$missing}, gagal: {$failed}, device gagal konek: {$devFail}.");
        return self::SUCCESS;
    }
}
