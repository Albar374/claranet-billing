<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * settings.type ENUM belum berisi 'color', padahal Template Isolir (MikrotikController::isolirTemplateSave)
 * menyimpan warna header bertipe 'color' → "Data truncated" (500) di MySQL/MariaDB strict.
 *
 * Defensif & idempoten: baca definisi kolom dari information_schema, hanya ALTER bila perlu;
 * nilai enum lama, NULL/NOT NULL dan DEFAULT dipertahankan. Tidak mengubah data.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) return;
        if (!Schema::hasTable('settings')) return;

        $col = DB::selectOne(
            "SELECT COLUMN_TYPE, COLUMN_DEFAULT, IS_NULLABLE FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'settings' AND COLUMN_NAME = 'type'"
        );
        if (!$col || stripos($col->COLUMN_TYPE, 'enum(') !== 0) return;

        preg_match_all("/'((?:[^']|'')*)'/", $col->COLUMN_TYPE, $m);
        $current = array_map(fn ($v) => str_replace("''", "'", $v), $m[1]);
        if (in_array('color', $current, true)) return;

        $current[] = 'color';
        $enum = implode(',', array_map(fn ($v) => DB::getPdo()->quote($v), $current));
        $null = $col->IS_NULLABLE === 'YES' ? 'NULL' : 'NOT NULL';
        $default = $col->COLUMN_DEFAULT;
        $def = ($default !== null && strtoupper($default) !== 'NULL')
            ? ' DEFAULT ' . DB::getPdo()->quote(preg_replace("/^'(.*)'$/s", '$1', $default))
            : ($col->IS_NULLABLE === 'YES' ? ' DEFAULT NULL' : '');

        DB::statement("ALTER TABLE `settings` MODIFY `type` ENUM({$enum}) {$null}{$def}");
    }

    public function down(): void
    {
        // Sengaja tidak dikembalikan: baris bertipe 'color' akan rusak.
    }
};
