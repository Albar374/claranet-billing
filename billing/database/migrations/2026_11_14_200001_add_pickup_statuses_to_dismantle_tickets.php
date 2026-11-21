<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * dismantle_tickets.status dibuat ENUM('pending','in_progress','done','cancelled'),
 * padahal alur ambil perangkat (portal teknisi/gudang) memakai 'taking' & 'pending_return'
 * → 500 "Data truncated" di DB baru. Tambahkan nilai yang belum ada.
 *
 * Defensif: baca definisi enum saat ini dari information_schema, hanya ALTER bila ada
 * nilai yang kurang; semua nilai lama, NULL/NOT NULL dan DEFAULT dipertahankan.
 * Aman dijalankan berulang & aman untuk DB produksi (tidak ada data yang diubah).
 */
return new class extends Migration
{
    private array $required = ['pending', 'in_progress', 'taking', 'pending_return', 'done', 'cancelled'];

    public function up(): void
    {
        if (!in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) return;
        if (!Schema::hasTable('dismantle_tickets') || !Schema::hasColumn('dismantle_tickets', 'status')) return;

        $col = DB::selectOne(
            "SELECT COLUMN_TYPE, COLUMN_DEFAULT, IS_NULLABLE FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'dismantle_tickets' AND COLUMN_NAME = 'status'"
        );
        if (!$col || stripos($col->COLUMN_TYPE, 'enum(') !== 0) return; // bukan enum (mis. varchar) → tak perlu

        preg_match_all("/'((?:[^']|'')*)'/", $col->COLUMN_TYPE, $m);
        $current = array_map(fn ($v) => str_replace("''", "'", $v), $m[1]);

        $missing = array_values(array_diff($this->required, $current));
        if (!$missing) return;

        // Nilai wajib (urutan alur) + nilai lama lain yang mungkin ada di produksi (mis. pending_stok).
        $ordered = array_values(array_merge($this->required, array_diff($current, $this->required)));

        $enum = implode(',', array_map(fn ($v) => DB::getPdo()->quote($v), $ordered));
        $null = $col->IS_NULLABLE === 'YES' ? 'NULL' : 'NOT NULL';

        // MariaDB mengembalikan default ter-quote ('pending'), MySQL tidak.
        $default = $col->COLUMN_DEFAULT;
        if ($default !== null && strtoupper($default) !== 'NULL') {
            $default = preg_replace("/^'(.*)'$/s", '$1', $default);
            $defSql  = ' DEFAULT ' . DB::getPdo()->quote($default);
        } else {
            $defSql = $col->IS_NULLABLE === 'YES' ? ' DEFAULT NULL' : '';
        }

        DB::statement("ALTER TABLE `dismantle_tickets` MODIFY `status` ENUM({$enum}) {$null}{$defSql}");
    }

    public function down(): void
    {
        // Sengaja tidak menghapus nilai enum: data 'taking'/'pending_return' bisa hilang.
    }
};
