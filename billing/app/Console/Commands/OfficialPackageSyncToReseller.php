<?php

namespace App\Console\Commands;

use App\Services\OfficialPackageSyncService;
use Illuminate\Console\Command;

/**
 * Force push semua profile & pool admin yang dipakai paket Official ke
 * SEMUA MikroTik reseller aktif. Berguna setelah edit profile official
 * atau saat ingin re-sync setelah tambah reseller baru.
 */
class OfficialPackageSyncToReseller extends Command
{
    protected $signature   = 'official:sync-to-reseller {--dry-run : Tampilkan rencana sync tanpa eksekusi}';
    protected $description = 'Push semua profile & pool admin yang dipakai paket Official ke MikroTik reseller';

    public function handle(OfficialPackageSyncService $svc): int
    {
        $profiles = $svc->officialProfiles();
        $pools    = $svc->officialPools();

        $this->info("Profile official: {$profiles->count()}");
        foreach ($profiles as $p) {
            $this->line("  - {$p->name} (rate-limit: {$p->rate_limit}, local: " . ($p->local_address ?: '-') . ", remote: " . ($p->remote_address ?: '-') . ", dns: " . trim(($p->dns_1 ?: '') . ',' . ($p->dns_2 ?: ''), ',') . ")");
        }

        $this->newLine();
        $this->info("Pool official: {$pools->count()}");
        foreach ($pools as $p) {
            $this->line("  - {$p->name}: {$p->ranges}");
        }

        if ($this->option('dry-run')) {
            $this->newLine();
            $this->warn('DRY RUN — tidak ada yang di-push. Hapus --dry-run untuk eksekusi.');
            return Command::SUCCESS;
        }

        $this->newLine();
        $this->info("Mulai push ke MikroTik reseller...");
        $totalOk = 0; $totalFail = 0;

        foreach ($profiles as $profile) {
            $this->line("Push profile '{$profile->name}'...");
            [$ok, $fail] = $svc->syncProfileToAllResellerMikrotiks($profile);
            $this->line("  → OK: {$ok}, Fail: {$fail}");
            $totalOk   += $ok;
            $totalFail += $fail;
        }

        // Push pool yang belum di-cover oleh profile (mis. pool referenced tapi profile inactive)
        foreach ($pools as $pool) {
            $this->line("Push pool '{$pool->name}'...");
            $svc->syncPoolToAllResellerMikrotiks($pool);
        }

        $this->newLine();
        $this->info("SELESAI. Total operasi profile sukses: {$totalOk}, gagal: {$totalFail}");
        $this->line("Detail per device & field ada di storage/logs/laravel.log (cari '[OfficialPackageSync]').");

        return Command::SUCCESS;
    }
}
