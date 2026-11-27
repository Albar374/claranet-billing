<?php

namespace App\Console\Commands;

use App\Services\CompanyContext;
use App\Support\Features\Churn\ChurnRisk;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * RETENSI: hitung ulang skor risiko berhenti (snapshot churn_scores) untuk tiap perusahaan.
 * Dijadwalkan tiap malam 02:30. Master churn_enabled (default 1).
 */
class ChurnScoreCommand extends Command
{
    protected $signature = 'churn:score {--connection= : Hanya koneksi tertentu (mysql / mysql_b)}';

    protected $description = 'Hitung ulang skor Pelanggan Berisiko (churn) untuk tiap perusahaan';

    public function handle(): int
    {
        if (!ChurnRisk::enabled()) {
            $this->line('Fitur Pelanggan Berisiko nonaktif (churn_enabled=0).');
            return self::SUCCESS;
        }

        $conns = CompanyContext::singleCompany()
            ? [CompanyContext::CONNECTION_A]
            : [CompanyContext::CONNECTION_A, CompanyContext::CONNECTION_B];
        if ($only = $this->option('connection')) $conns = array_values(array_intersect($conns, [$only])) ?: [$only];

        $original = DB::getDefaultConnection();
        foreach ($conns as $conn) {
            if (!config("database.connections.{$conn}")) continue;
            try {
                DB::connection($conn)->getPdo();
                if (!ChurnRisk::ready($conn)) {
                    $this->warn("[{$conn}] tabel churn_scores belum ada — dilewati.");
                    continue;
                }
                DB::setDefaultConnection($conn);
                $s = ChurnRisk::snapshot($conn);
                $this->info("[{$conn}] {$s['total']} pelanggan dinilai: {$s['tinggi']} tinggi, {$s['sedang']} sedang, {$s['rendah']} rendah.");
            } catch (\Throwable $e) {
                $this->error("[{$conn}] gagal: " . $e->getMessage());
                report($e);
            } finally {
                DB::setDefaultConnection($original);
            }
        }
        return self::SUCCESS;
    }
}
