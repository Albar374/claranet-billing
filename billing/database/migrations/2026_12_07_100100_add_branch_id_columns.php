<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * MULTI CABANG — kolom branch_id (nullable, ter-index) di customers, zones, regionals,
 * prospect_customers. Tiket TIDAK diberi kolom (mengikuti cabang pelanggannya).
 * Per perusahaan (dijalankan di koneksi A & B). Idempotent.
 */
return new class extends Migration
{
    private const TABLES = ['customers', 'zones', 'regionals', 'prospect_customers'];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            if (Schema::hasTable($table) && !Schema::hasColumn($table, 'branch_id')) {
                Schema::table($table, function (Blueprint $t) {
                    $t->unsignedBigInteger('branch_id')->nullable()->index();
                });
            }
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, 'branch_id')) {
                Schema::table($table, function (Blueprint $t) {
                    $t->dropIndex(['branch_id']);
                    $t->dropColumn('branch_id');
                });
            }
        }
    }
};
