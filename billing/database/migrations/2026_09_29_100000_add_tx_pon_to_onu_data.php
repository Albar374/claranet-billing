<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('onu_data', function (Blueprint $table) {
            // TX power OLT PON port (dBm) — nilai per-port dari
            // "show interface optical-module-info gpon-olt_{port}". Hanya ZTE GPON.
            // Sama untuk semua ONU di port yang sama; di-sync sekali sehari (full sync).
            if (!Schema::hasColumn('onu_data', 'tx_pon')) {
                $table->decimal('tx_pon', 6, 3)->nullable()->after('olt_rx');
            }
        });
    }

    public function down(): void
    {
        Schema::table('onu_data', function (Blueprint $table) {
            if (Schema::hasColumn('onu_data', 'tx_pon')) {
                $table->dropColumn('tx_pon');
            }
        });
    }
};
