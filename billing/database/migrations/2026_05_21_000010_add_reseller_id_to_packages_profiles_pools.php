<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['packages', 'pppoe_profiles', 'ip_pools'] as $table) {
            if (!Schema::hasTable($table)) continue;
            if (!Schema::hasColumn($table, 'reseller_id')) {
                Schema::table($table, function (Blueprint $tbl) {
                    $tbl->foreignId('reseller_id')->nullable()->after('id')
                        ->constrained('resellers')->nullOnDelete();
                    $tbl->index('reseller_id');
                });
            }
        }
    }

    public function down(): void
    {
        foreach (['packages', 'pppoe_profiles', 'ip_pools'] as $table) {
            if (!Schema::hasTable($table)) continue;
            if (Schema::hasColumn($table, 'reseller_id')) {
                Schema::table($table, function (Blueprint $tbl) {
                    try { $tbl->dropForeign(['reseller_id']); } catch (\Throwable) {}
                    try { $tbl->dropIndex([$tbl->getTable() . '_reseller_id_index']); } catch (\Throwable) {}
                    $tbl->dropColumn('reseller_id');
                });
            }
        }
    }
};
