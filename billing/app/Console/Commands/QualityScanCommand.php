<?php

namespace App\Console\Commands;

use App\Services\CompanyContext;
use App\Support\Features\Quality\ConnectionQuality;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * KUALITAS KONEKSI: deteksi pelanggan flapping (sering putus) / offline lama per perusahaan →
 * catat quality_alerts, notifikasi staf, opsional tiket otomatis & notifikasi pelanggan.
 * Dijadwalkan tiap 15 menit (routes/console.php). Master: setting quality_enabled.
 */
class QualityScanCommand extends Command
{
    protected $signature = 'quality:scan';
    protected $description = 'Deteksi koneksi pelanggan tidak stabil (flapping) / offline lama dari RADIUS accounting (semua perusahaan)';

    public function handle(): int
    {
        if (!ConnectionQuality::enabled()) {
            $this->warn('Kualitas Koneksi nonaktif (setting quality_enabled).');
            return self::SUCCESS;
        }

        $conns = CompanyContext::singleCompany()
            ? [CompanyContext::CONNECTION_A]
            : [CompanyContext::CONNECTION_A, CompanyContext::CONNECTION_B];
        $original = DB::getDefaultConnection();
        $ctx = app(CompanyContext::class);
        $originalCompany = $ctx->id();

        foreach ($conns as $conn) {
            if (!config("database.connections.{$conn}")) continue;
            try {
                DB::setDefaultConnection($conn);
                config(['database.default' => $conn]);
                $ctx->set($conn === CompanyContext::CONNECTION_B ? CompanyContext::COMPANY_B : CompanyContext::COMPANY_A);
                if (!ConnectionQuality::ready($conn)) {
                    $this->warn("[{$conn}] tabel quality_alerts belum ada — dilewati.");
                    continue;
                }
                $r = ConnectionQuality::scan(fn ($m) => $this->line("[{$conn}] {$m}"));
                if ($r['unavailable']) {
                    $this->warn("[{$conn}] sumber data RADIUS tidak tersedia — dilewati.");
                    continue;
                }
                $this->info(sprintf('[%s] flapping %d · offline lama %d · tiket %d · sudah tercatat %d · dalam tiket %d · dalam insiden %d',
                    $conn, $r['flapping'], $r['long_offline'], $r['tickets'], $r['duplicate'], $r['in_ticket'], $r['in_incident']));
            } catch (\Throwable $e) {
                $this->error("[{$conn}] gagal: " . $e->getMessage());
                report($e);
            } finally {
                DB::setDefaultConnection($original);
                config(['database.default' => $original]);
                $ctx->set($originalCompany);
            }
        }
        return self::SUCCESS;
    }
}
