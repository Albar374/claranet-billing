<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'hide_nominal')) {
                // Sensor nominal: bila true, semua nilai Rupiah disamarkan untuk user ini
                // (dashboard, invoice, dsb). Default false = tetap bisa lihat nominal.
                $table->boolean('hide_nominal')->default(false)->after('admin_theme');
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'hide_nominal')) {
                $table->dropColumn('hide_nominal');
            }
        });
    }
};
