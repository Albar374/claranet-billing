<?php

namespace App\Console\Commands;

use App\Services\CompanyContext;
use App\Support\Features\Upgrade\SubscriptionHolds;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cuti berlangganan (fitur UPGRADE): mulai cuti terjadwal yang tanggalnya tiba &
 * aktifkan kembali pelanggan yang masa cutinya selesai. Multi-DB (perusahaan A & B).
 */
class ResumeSubscriptionHolds extends Command
{
    protected $signature   = 'subscription:resume-holds {--dry-run : Tampilkan saja tanpa mengubah data}';
    protected $description = 'Mulai cuti berlangganan terjadwal & aktifkan kembali pelanggan yang masa cutinya selesai (multi-DB)';

    public function handle(): int
    {
        $dry      = (bool) $this->option('dry-run');
        $original = DB::getDefaultConnection();
        $started = $resumed = 0;

        try {
            foreach ([CompanyContext::CONNECTION_A, CompanyContext::CONNECTION_B] as $conn) {
                try {
                    if (!config("database.connections.{$conn}")) continue;
                    DB::connection($conn)->getPdo();
                    DB::setDefaultConnection($conn);
                    config(['database.default' => $conn]);
                    if (!Schema::hasTable('subscription_holds')) { $this->warn("[{$conn}] tabel subscription_holds belum ada."); continue; }

                    $this->info("=== [{$conn}]" . ($dry ? ' (dry-run)' : '') . ' ===');
                    $r = SubscriptionHolds::processDue($dry);
                    foreach ($r['lines'] as $l) $this->line('  ' . $l);
                    $started += $r['started'];
                    $resumed += $r['resumed'];
                } catch (\Throwable $e) {
                    $this->warn("[{$conn}] Skip: {$e->getMessage()}");
                }
            }
        } finally {
            DB::setDefaultConnection($original);
            config(['database.default' => $original]);
        }

        $this->info("Selesai. Mulai cuti: {$started}, aktif kembali: {$resumed}" . ($dry ? ' (dry-run, tidak ada perubahan)' : '') . '.');
        return self::SUCCESS;
    }
}
