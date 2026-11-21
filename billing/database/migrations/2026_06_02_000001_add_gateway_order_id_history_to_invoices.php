<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Track semua DOKU order_id yang pernah dipakai per invoice (polos, -R1, -R2, ...).
 * Tujuan: saat sync ke DOKU, scan hanya order_id yang benar-benar exist (bukan blind R1-R10).
 * Auto-replicated ke mysql_b lewat AppServiceProvider::autoMigrate().
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('invoices') && !Schema::hasColumn('invoices', 'gateway_order_id_history')) {
            Schema::table('invoices', function (Blueprint $table) {
                $table->json('gateway_order_id_history')->nullable()->after('gateway_order_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('invoices') && Schema::hasColumn('invoices', 'gateway_order_id_history')) {
            Schema::table('invoices', function (Blueprint $table) {
                $table->dropColumn('gateway_order_id_history');
            });
        }
    }
};
