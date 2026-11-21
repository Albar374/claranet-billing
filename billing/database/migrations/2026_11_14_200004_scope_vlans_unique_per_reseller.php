<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * vlans.vlan_id punya UNIQUE global (vlans_vlan_id_unique) sejak sebelum ada reseller_id,
 * sementara validasi portal reseller unik PER reseller → reseller B memakai VLAN yang
 * sudah dipakai reseller A lolos validasi lalu 500 "Duplicate entry".
 *
 * Ganti dengan UNIQUE (reseller_id, vlan_id). Catatan VLAN ISP (reseller_id NULL):
 * MySQL/MariaDB menganggap NULL berbeda satu sama lain, jadi DB tidak lagi memblok VLAN
 * ISP ganda — keunikan VLAN ISP tetap dijaga validasi admin (VlanController:
 * unique:vlans,vlan_id, global), sama seperti perilaku web saat ini.
 *
 * Defensif & idempoten: cek index lewat information_schema; tambah komposit dulu
 * (data lama pasti lolos karena sebelumnya unik global), baru hapus unique global.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) return;
        if (!Schema::hasTable('vlans') || !Schema::hasColumn('vlans', 'reseller_id') || !Schema::hasColumn('vlans', 'vlan_id')) return;

        $indexes = $this->uniqueIndexes();

        if (!in_array(['reseller_id', 'vlan_id'], $indexes, true)) {
            DB::statement('ALTER TABLE `vlans` ADD UNIQUE `vlans_reseller_id_vlan_id_unique` (`reseller_id`, `vlan_id`)');
        }

        // Hapus semua UNIQUE yang hanya berisi vlan_id (nama default: vlans_vlan_id_unique).
        foreach ($indexes as $name => $cols) {
            if ($cols === ['vlan_id']) {
                DB::statement("ALTER TABLE `vlans` DROP INDEX `{$name}`");
            }
        }
    }

    public function down(): void
    {
        // Sengaja tidak mengembalikan UNIQUE global: data VLAN sama antar reseller akan gagal.
    }

    /** @return array<string, string[]> nama index unik → kolom berurutan */
    private function uniqueIndexes(): array
    {
        $rows = DB::select(
            "SELECT INDEX_NAME, COLUMN_NAME FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'vlans' AND NON_UNIQUE = 0 AND INDEX_NAME <> 'PRIMARY'
             ORDER BY INDEX_NAME, SEQ_IN_INDEX"
        );
        $out = [];
        foreach ($rows as $r) $out[$r->INDEX_NAME][] = $r->COLUMN_NAME;

        return $out;
    }
};
