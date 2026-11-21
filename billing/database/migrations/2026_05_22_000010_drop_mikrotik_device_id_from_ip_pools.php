<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * IP Pool reseller sekarang selalu disinkronkan ke semua MikroTik milik reseller.
     * Kolom mikrotik_device_id pada ip_pools tidak diperlukan lagi.
     */
    public function up(): void
    {
        if (!Schema::hasTable('ip_pools') || !Schema::hasColumn('ip_pools', 'mikrotik_device_id')) {
            return;
        }

        Schema::table('ip_pools', function (Blueprint $table) {
            try { $table->dropForeign(['mikrotik_device_id']); } catch (\Throwable) {}
            $table->dropColumn('mikrotik_device_id');
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('ip_pools') || Schema::hasColumn('ip_pools', 'mikrotik_device_id')) {
            return;
        }
        Schema::table('ip_pools', function (Blueprint $table) {
            $table->foreignId('mikrotik_device_id')->nullable()->constrained('mikrotik_devices')->nullOnDelete();
        });
    }
};
