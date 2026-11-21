<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sensor nominal per ROLE: bila aktif, semua user ber-role ini tidak melihat nilai
 * Rupiah (dashboard, grafik, invoice, laporan) dan tidak bisa export/cetak dokumen
 * keuangan. Melengkapi users.hide_nominal (per user).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('roles') && !Schema::hasColumn('roles', 'hide_nominal')) {
            Schema::table('roles', function (Blueprint $table) {
                $table->boolean('hide_nominal')->default(false);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('roles') && Schema::hasColumn('roles', 'hide_nominal')) {
            Schema::table('roles', fn (Blueprint $t) => $t->dropColumn('hide_nominal'));
        }
    }
};
