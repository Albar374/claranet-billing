<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Skema untuk gateway Qiscus (QiscusController::saveGateway):
 *  - whatsapp_gateways.provider ENUM belum berisi 'qiscus' → "Data truncated".
 *  - whatsapp_gateways.api_url NOT NULL, padahal Qiscus menyimpan NULL.
 *
 * Defensif & idempoten: baca definisi kolom dari information_schema, hanya ALTER bila
 * perlu; nilai enum lama, NULL/NOT NULL dan DEFAULT dipertahankan. Tidak mengubah data.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) return;
        if (!Schema::hasTable('whatsapp_gateways')) return;

        // ── provider: tambah 'qiscus' ────────────────────────────────────────
        $prov = $this->column('whatsapp_gateways', 'provider');
        if ($prov && stripos($prov->COLUMN_TYPE, 'enum(') === 0) {
            preg_match_all("/'((?:[^']|'')*)'/", $prov->COLUMN_TYPE, $m);
            $current = array_map(fn ($v) => str_replace("''", "'", $v), $m[1]);
            if (!in_array('qiscus', $current, true)) {
                $current[] = 'qiscus';
                $enum = implode(',', array_map(fn ($v) => DB::getPdo()->quote($v), $current));
                DB::statement("ALTER TABLE `whatsapp_gateways` MODIFY `provider` ENUM({$enum}) "
                    . $this->nullAndDefault($prov));
            }
        }

        // ── api_url: jadikan nullable (tipe & panjang dipertahankan) ─────────
        $url = $this->column('whatsapp_gateways', 'api_url');
        if ($url && $url->IS_NULLABLE === 'NO') {
            DB::statement("ALTER TABLE `whatsapp_gateways` MODIFY `api_url` {$url->COLUMN_TYPE} NULL DEFAULT NULL");
        }
    }

    public function down(): void
    {
        // Sengaja tidak dikembalikan: baris Qiscus (provider='qiscus', api_url NULL) akan rusak.
    }

    private function column(string $table, string $column): ?object
    {
        return DB::selectOne(
            "SELECT COLUMN_TYPE, COLUMN_DEFAULT, IS_NULLABLE FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?",
            [$table, $column]
        );
    }

    /** "NULL DEFAULT 'x'" / "NOT NULL DEFAULT 'x'" sesuai definisi kolom saat ini. */
    private function nullAndDefault(object $col): string
    {
        $null    = $col->IS_NULLABLE === 'YES' ? 'NULL' : 'NOT NULL';
        $default = $col->COLUMN_DEFAULT;
        if ($default !== null && strtoupper($default) !== 'NULL') {
            // MariaDB mengembalikan default ter-quote ('fonnte'), MySQL tidak.
            return $null . ' DEFAULT ' . DB::getPdo()->quote(preg_replace("/^'(.*)'$/s", '$1', $default));
        }

        return $col->IS_NULLABLE === 'YES' ? $null . ' DEFAULT NULL' : $null;
    }
};
