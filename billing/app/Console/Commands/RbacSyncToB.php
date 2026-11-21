<?php

namespace App\Console\Commands;

use App\Services\CompanyContext;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Sinkronisasi data RBAC (Spatie Permission) dari mysql ke mysql_b.
 *
 * Konteks: User model di-pin ke `mysql`, tapi Spatie internal sering ambil
 * pivot `model_has_roles` dari default connection. Di context admin Co. B,
 * default = mysql_b → query role/permission gagal kalau mysql_b kosong.
 *
 * Workaround sementara di code: pakai `User::withRoleScoped()` (sudah ada di model).
 * Backfill ini untuk konsistensi data agar query direct ke mysql_b juga jalan.
 *
 * Idempotent: pakai TRUNCATE + INSERT supaya tidak ada duplikat / FK conflict.
 */
class RbacSyncToB extends Command
{
    protected $signature   = 'rbac:sync-to-b {--apply : Eksekusi sync (tanpa flag = dry-run preview)}';
    protected $description = 'Sync RBAC tables (roles, permissions, model_has_roles, role_has_permissions) dari mysql ke mysql_b';

    public function handle(): int
    {
        $apply = (bool) $this->option('apply');
        $tables = [
            'roles',
            'permissions',
            'role_has_permissions',
            'model_has_roles',
            'model_has_permissions',
        ];

        $this->info('Mode: ' . ($apply ? '<fg=yellow>APPLY</>' : '<fg=cyan>DRY-RUN</>'));
        $this->newLine();

        foreach ($tables as $tbl) {
            $srcExists = \Schema::connection(CompanyContext::CONNECTION_A)->hasTable($tbl);
            $dstExists = \Schema::connection(CompanyContext::CONNECTION_B)->hasTable($tbl);

            if (!$srcExists || !$dstExists) {
                $this->warn("  [SKIP] {$tbl} — tidak ada di salah satu DB (src={$srcExists}, dst={$dstExists})");
                continue;
            }

            $srcRows = DB::connection(CompanyContext::CONNECTION_A)->table($tbl)->count();
            $dstRows = DB::connection(CompanyContext::CONNECTION_B)->table($tbl)->count();

            $this->line("  [{$tbl}] src={$srcRows} rows | dst={$dstRows} rows" . ($apply ? ' → akan disinkron' : ''));

            if (!$apply) continue;

            try {
                DB::connection(CompanyContext::CONNECTION_B)->statement('SET FOREIGN_KEY_CHECKS=0');
                DB::connection(CompanyContext::CONNECTION_B)->table($tbl)->truncate();

                DB::connection(CompanyContext::CONNECTION_A)
                    ->table($tbl)
                    ->orderBy(in_array($tbl, ['model_has_roles', 'model_has_permissions', 'role_has_permissions']) ? 'role_id' : 'id')
                    ->chunk(500, function ($rows) use ($tbl) {
                        $data = $rows->map(fn($r) => (array) $r)->all();
                        if (!empty($data)) {
                            DB::connection(CompanyContext::CONNECTION_B)->table($tbl)->insert($data);
                        }
                    });

                DB::connection(CompanyContext::CONNECTION_B)->statement('SET FOREIGN_KEY_CHECKS=1');

                $newCount = DB::connection(CompanyContext::CONNECTION_B)->table($tbl)->count();
                $this->info("    ✓ {$tbl} → {$newCount} rows tersinkron");
            } catch (\Throwable $e) {
                DB::connection(CompanyContext::CONNECTION_B)->statement('SET FOREIGN_KEY_CHECKS=1');
                $this->error("    ✗ {$tbl} GAGAL: " . $e->getMessage());
            }
        }

        $this->newLine();
        if (!$apply) {
            $this->warn('Ini DRY-RUN. Untuk eksekusi: php artisan rbac:sync-to-b --apply');
        } else {
            $this->info('Sync selesai. Test ulang di portal admin Co. B.');
        }

        return Command::SUCCESS;
    }
}
