<?php

namespace App\Console\Commands;

use App\Services\CompanyContext;
use App\Support\Features\Approval\Approval;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * PERSETUJUAN BERJENJANG: permintaan pending yang lebih tua dari approval_expire_hours (default 72) → expired,
 * pembuat diberi notifikasi lonceng. Semua perusahaan, idempoten. Dijadwalkan tiap jam (routes/console.php).
 * Tetap berjalan walau approval_enabled mati (permintaan lama tidak boleh menggantung selamanya).
 */
class ApprovalExpire extends Command
{
    protected $signature = 'approval:expire';
    protected $description = 'Persetujuan Berjenjang: tandai kedaluwarsa permintaan yang tidak diputuskan (semua perusahaan)';

    public function handle(): int
    {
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
                if (!Approval::ready($conn)) continue;
                $n = Approval::expirePending(fn ($m) => $this->line("[{$conn}] {$m}"));
                if ($n > 0) $this->info("[{$conn}] {$n} permintaan kedaluwarsa.");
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
