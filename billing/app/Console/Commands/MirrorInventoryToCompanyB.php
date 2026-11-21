<?php

namespace App\Console\Commands;

use App\Services\CompanyContext;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Backfill SEMUA data SHARED dari DB A ke DB B:
 *   - Inventory (barang & gudang)
 *   - Complaint types & repair types (kategori tiket)
 *   - WhatsApp gateway / template / notification channel / role setting
 *
 * Strategi: TRUNCATE DB B → copy semua row dari DB A. Foreign-key check
 * sementara dimatikan agar urutan tabel tidak masalah.
 *
 *   php artisan app:mirror-inventory-to-b
 *
 * Jalankan setelah:
 *   - Setup pertama kali setelah model di-pin ke mysql
 *   - Data tidak sinkron (mis. karena bug atau restore backup salah satu DB)
 */
class MirrorInventoryToCompanyB extends Command
{
    protected $signature   = 'app:mirror-inventory-to-b {--dry-run : Hanya tampilkan jumlah row yang akan di-copy}';
    protected $description = 'Mirror seluruh data SHARED (inventory, complaint/repair types, WA gateway/template, notification channels) dari DB A ke DB B.';

    /** Urutan WAJIB: parent → child supaya FK tidak kena pas re-insert */
    private const TABLES = [
        // Inventory
        'inventory_categories',
        'inventory_units',
        'inventory_items',
        'item_requests',
        'item_request_items',
        'inventory_transactions',
        'user_item_holdings',
        // Shared kategori
        'complaint_types',
        'repair_types',
        // WhatsApp / Notification (gateway dulu, baru channel + log + role)
        'whatsapp_gateways',
        'whatsapp_templates',
        'notification_channels',
        'notification_role_settings',
        'whatsapp_logs',
    ];

    public function handle(): int
    {
        $dry  = (bool) $this->option('dry-run');
        $dbB  = CompanyContext::CONNECTION_B;
        $dbA  = CompanyContext::CONNECTION_A;

        $this->info("Mirror inventory: {$dbA} → {$dbB}" . ($dry ? ' (DRY RUN)' : ''));
        $this->newLine();

        foreach (self::TABLES as $t) {
            if (!Schema::connection($dbA)->hasTable($t)) {
                $this->warn("  - {$t}: tabel tidak ada di {$dbA}, dilewati.");
                continue;
            }
            if (!Schema::connection($dbB)->hasTable($t)) {
                $this->warn("  - {$t}: tabel tidak ada di {$dbB}, dilewati.");
                continue;
            }

            $countA = DB::connection($dbA)->table($t)->count();
            $countB = DB::connection($dbB)->table($t)->count();
            $this->line("  - {$t}: A={$countA} → B={$countB}");
        }

        if ($dry) {
            $this->newLine();
            $this->info('Dry-run selesai. Tidak ada perubahan dilakukan.');
            return self::SUCCESS;
        }

        if (!$this->confirm('Lanjut overwrite seluruh tabel inventory di DB B?', true)) {
            $this->warn('Dibatalkan.');
            return self::SUCCESS;
        }

        $this->newLine();
        $this->info('Menjalankan mirror...');

        DB::connection($dbB)->statement('SET FOREIGN_KEY_CHECKS=0;');

        try {
            // Truncate child → parent
            foreach (array_reverse(self::TABLES) as $t) {
                if (!Schema::connection($dbB)->hasTable($t)) continue;
                DB::connection($dbB)->table($t)->truncate();
            }

            // Re-insert parent → child
            foreach (self::TABLES as $t) {
                if (!Schema::connection($dbA)->hasTable($t)) continue;
                if (!Schema::connection($dbB)->hasTable($t)) continue;

                $copied = 0;
                DB::connection($dbA)->table($t)->orderBy('id')->chunk(500, function ($rows) use ($t, $dbB, &$copied) {
                    $batch = array_map(fn ($r) => (array) $r, $rows->all());
                    if (!empty($batch)) {
                        DB::connection($dbB)->table($t)->insert($batch);
                        $copied += count($batch);
                    }
                });
                $this->line("   <info>✓</info> {$t}: {$copied} row.");
            }
        } finally {
            DB::connection($dbB)->statement('SET FOREIGN_KEY_CHECKS=1;');
        }

        $this->newLine();
        $this->info('Mirror selesai.');
        return self::SUCCESS;
    }
}
