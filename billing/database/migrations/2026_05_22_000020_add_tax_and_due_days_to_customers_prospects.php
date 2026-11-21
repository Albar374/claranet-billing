<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Re-introduce per-customer tax_enabled + tambah invoice_due_days override
     * untuk pelanggan & calon pelanggan.
     *
     * - tax_enabled: default false, jika true invoice tambahkan PPN sesuai tax_percent global.
     * - invoice_due_days: NULL = pakai default `setting('invoice_due_days')`. Integer = jumlah hari
     *   dari period_start untuk jatuh tempo invoice pelanggan ini.
     */
    public function up(): void
    {
        foreach (['customers', 'prospect_customers'] as $table) {
            if (!Schema::hasTable($table)) continue;
            Schema::table($table, function (Blueprint $t) use ($table) {
                if (!Schema::hasColumn($table, 'tax_enabled')) {
                    $t->boolean('tax_enabled')->default(false)->after('addon_ids');
                }
                if (!Schema::hasColumn($table, 'invoice_due_days')) {
                    $t->unsignedSmallInteger('invoice_due_days')->nullable()->after('tax_enabled');
                }
            });
        }
    }

    public function down(): void
    {
        foreach (['customers', 'prospect_customers'] as $table) {
            if (!Schema::hasTable($table)) continue;
            Schema::table($table, function (Blueprint $t) use ($table) {
                if (Schema::hasColumn($table, 'invoice_due_days')) $t->dropColumn('invoice_due_days');
                if (Schema::hasColumn($table, 'tax_enabled'))      $t->dropColumn('tax_enabled');
            });
        }
    }
};
