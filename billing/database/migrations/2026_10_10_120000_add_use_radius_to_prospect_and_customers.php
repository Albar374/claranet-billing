<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tandai pelanggan/calon-pelanggan "Pakai RADIUS" (auth ke server RADIUS pusat, tanpa
 * perlu memilih MikroTik). Flag dibawa dari modal Buat Tiket Pemasangan → prospect →
 * pop-up Aktivasi Layanan → customer. Dual-DB (A & B).
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['mysql', 'mysql_b'] as $conn) {
            foreach (['prospect_customers', 'customers'] as $table) {
                if (Schema::connection($conn)->hasTable($table)
                    && !Schema::connection($conn)->hasColumn($table, 'use_radius')) {
                    Schema::connection($conn)->table($table, function (Blueprint $t) {
                        $t->boolean('use_radius')->default(false)->after('mikrotik_device_id');
                    });
                }
            }
        }
    }

    public function down(): void
    {
        foreach (['mysql', 'mysql_b'] as $conn) {
            foreach (['prospect_customers', 'customers'] as $table) {
                if (Schema::connection($conn)->hasColumn($table, 'use_radius')) {
                    Schema::connection($conn)->table($table, fn (Blueprint $t) => $t->dropColumn('use_radius'));
                }
            }
        }
    }
};
