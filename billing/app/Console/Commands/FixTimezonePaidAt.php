<?php

namespace App\Console\Commands;

use App\Services\CompanyContext;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Fix timestamp legacy yang tersimpan dengan timezone UTC tapi user expect WIB.
 * Geser maju 7 jam (UTC → WIB) untuk paid_at, wa_notified_at, dst.
 *
 * GUNAKAN HANYA SEKALI — kalau diulang akan geser lagi.
 * Pakai --dry-run untuk preview.
 */
class FixTimezonePaidAt extends Command
{
    protected $signature   = 'timezone:fix-paid-at {--dry-run : Preview tanpa update} {--hours=7 : Offset jam yang dikoreksi}';
    protected $description = 'Geser timestamp paid_at, wa_notified_at, dll yang tersimpan dalam UTC ke WIB (+7 jam)';

    public function handle(): int
    {
        $hours = (int) $this->option('hours');
        $dry   = (bool) $this->option('dry-run');

        if (!$this->option('dry-run') && !$this->confirm("ATTENTION: Operasi ini akan menggeser timestamp +{$hours} jam di tabel invoices & payments. Lanjut?", false)) {
            $this->warn('Dibatalkan.');
            return Command::SUCCESS;
        }

        $tables = [
            'invoices'         => ['paid_at', 'wa_notified_at'],
            'payments'         => ['paid_at'],
        ];

        foreach ([CompanyContext::CONNECTION_A, CompanyContext::CONNECTION_B] as $conn) {
            $this->info("=== Connection: {$conn} ===");
            foreach ($tables as $table => $cols) {
                foreach ($cols as $col) {
                    $count = DB::connection($conn)->table($table)->whereNotNull($col)->count();
                    $this->line("  {$table}.{$col}: {$count} baris");
                    if (!$dry && $count > 0) {
                        DB::connection($conn)
                            ->table($table)
                            ->whereNotNull($col)
                            ->update([$col => DB::raw("DATE_ADD({$col}, INTERVAL {$hours} HOUR)")]);
                        $this->info("    ✓ digeser +{$hours} jam");
                    }
                }
            }
        }

        $this->newLine();
        if ($dry) {
            $this->warn('DRY RUN — tidak ada yang diupdate.');
        } else {
            $this->info('SELESAI. Pastikan APP_TIMEZONE=Asia/Jakarta di .env lalu php artisan config:clear.');
        }
        return Command::SUCCESS;
    }
}
