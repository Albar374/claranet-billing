<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fix unique constraint pada `pppoe_profiles.name`.
 *
 * Sebelumnya: UNIQUE(name) — global → 1 reseller tidak bisa pakai nama profile
 * yang sama dengan reseller lain atau dengan admin. Saat import profile reseller
 * dengan nama yang sama dengan profile lain (mis. "Upto 2Mbps"), error 1062
 * Duplicate entry.
 *
 * Sesudah: UNIQUE(reseller_id, name) — scoped per reseller. Profile "Upto 2Mbps"
 * boleh ada di Admin (reseller_id=NULL), Reseller A (id=1), Reseller B (id=2),
 * dst. tanpa konflik.
 *
 * Sama untuk ip_pools (preventive fix, walaupun sekarang belum punya constraint).
 */
return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('pppoe_profiles')) {
            // Drop unique global di kolom name (kalau ada)
            $this->dropIndexIfExists('pppoe_profiles', 'pppoe_profiles_name_unique');

            // Tambah composite unique (reseller_id, name)
            if (!$this->indexExists('pppoe_profiles', 'pppoe_profiles_reseller_id_name_unique')) {
                Schema::table('pppoe_profiles', function ($table) {
                    $table->unique(['reseller_id', 'name'], 'pppoe_profiles_reseller_id_name_unique');
                });
            }
        }

        if (Schema::hasTable('ip_pools')) {
            $this->dropIndexIfExists('ip_pools', 'ip_pools_name_unique');

            if (!$this->indexExists('ip_pools', 'ip_pools_reseller_id_name_unique')) {
                Schema::table('ip_pools', function ($table) {
                    $table->unique(['reseller_id', 'name'], 'ip_pools_reseller_id_name_unique');
                });
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('pppoe_profiles')) {
            $this->dropIndexIfExists('pppoe_profiles', 'pppoe_profiles_reseller_id_name_unique');
            // Tidak otomatis restore unique(name) — kembalikan manual kalau perlu
            // (data existing mungkin sudah ada duplikat sah).
        }
        if (Schema::hasTable('ip_pools')) {
            $this->dropIndexIfExists('ip_pools', 'ip_pools_reseller_id_name_unique');
        }
    }

    private function indexExists(string $table, string $index): bool
    {
        try {
            $rows = DB::select("SHOW INDEX FROM `{$table}` WHERE Key_name = ?", [$index]);
            return !empty($rows);
        } catch (\Throwable) {
            return false;
        }
    }

    private function dropIndexIfExists(string $table, string $index): void
    {
        if ($this->indexExists($table, $index)) {
            try {
                DB::statement("ALTER TABLE `{$table}` DROP INDEX `{$index}`");
            } catch (\Throwable $e) {
                \Log::warning("Gagal drop index {$table}.{$index}: " . $e->getMessage());
            }
        }
    }
};
