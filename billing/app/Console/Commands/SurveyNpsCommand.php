<?php

namespace App\Console\Commands;

use App\Models\CustomerSurvey;
use App\Services\CompanyContext;
use App\Support\Features\Csat;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Survei NPS periodik: kirim link NPS (0-10) ke sampel acak pelanggan aktif yang punya WA
 * dan belum disurvei NPS 90 hari terakhir. Satu putaran per periode (Y-m) per DB perusahaan.
 */
class SurveyNpsCommand extends Command
{
    protected $signature = 'survey:nps
        {--dry-run : Hanya tampilkan sampel, tidak membuat survei / mengirim WA}
        {--sample= : Jumlah sampel per perusahaan (default: pengaturan nps_sample_size)}
        {--force : Jalankan walau NPS nonaktif / periode ini sudah pernah dikirim}';

    protected $description = 'Kirim survei NPS bulanan ke sampel pelanggan aktif (multi-DB)';

    public function handle(): int
    {
        $cfg = Csat::settings();
        $dry = (bool) $this->option('dry-run');
        if (!$cfg['nps_enabled'] && !$this->option('force')) {
            $this->info('NPS nonaktif (pengaturan) — dilewati. Pakai --force untuk memaksa.');
            return self::SUCCESS;
        }
        $limit  = max(1, (int) ($this->option('sample') ?: $cfg['nps_sample_size']));
        $period = now()->format('Y-m');
        $orig   = DB::getDefaultConnection();
        $total  = 0;

        try {
            foreach (app(CompanyContext::class)->allConnections() as $conn) {
                try {
                    if (!config("database.connections.{$conn}")) continue;
                    DB::connection($conn)->getPdo();
                    DB::setDefaultConnection($conn);
                    config(['database.default' => $conn]);

                    if (!Csat::ready($conn)) {
                        $this->warn("[{$conn}] Tabel customer_surveys belum ada — dilewati.");
                        continue;
                    }
                    if (!$this->option('force') && CustomerSurvey::query()->where('kind', 'nps')->where('period', $period)->exists()) {
                        $this->info("[{$conn}] NPS periode {$period} sudah dikirim — dilewati.");
                        continue;
                    }

                    $cands = Csat::npsCandidates($limit);
                    $this->info("[{$conn}] {$cands->count()} pelanggan terpilih" . ($dry ? ' (dry-run)' : '') . '.');
                    foreach ($cands as $c) {
                        if ($dry) {
                            $this->line("  - {$c->customer_id} {$c->name} ({$c->whatsapp})");
                            continue;
                        }
                        try {
                            $s = Csat::createNps($c, $period);
                            Csat::deliver($s);
                            $total++;
                            usleep(300_000); // throttle gateway WA
                        } catch (\Throwable $e) {
                            $this->warn("  ! {$c->name}: {$e->getMessage()}");
                        }
                    }
                } catch (\Throwable $e) {
                    $this->warn("[{$conn}] Skip: {$e->getMessage()}");
                }
            }
        } finally {
            DB::setDefaultConnection($orig);
            config(['database.default' => $orig]);
        }

        $this->info($dry ? 'Dry-run selesai — tidak ada yang dikirim.' : "Selesai. {$total} survei NPS dikirim.");
        return self::SUCCESS;
    }
}
